<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\PersonalPayment;

use App\Enums\PermissionType;
use App\Extension\HookManager;
use App\Extension\UpgradeContext;
use App\Models\ActivityLog;
use App\Models\Permission;
use App\Models\Role;
use App\Support\ExtensionStoragePath;
use App\Upgrades\Data\Ext\Modules\SirsoftEcommerce\V1_4_3\Migrations\GrantPersonalPaymentPermissions;
use App\Upgrades\Data\Ext\Modules\SirsoftEcommerce\V1_4_3\Migrations\SeedPersonalPaymentMethodSetting;
use Illuminate\Support\Facades\File;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Exports\ExportTypeRegistry;
use Modules\Sirsoft\Ecommerce\Listeners\EcommerceNotificationDataListener;
use Modules\Sirsoft\Ecommerce\Models\EcommerceStat;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Module;
use Modules\Sirsoft\Ecommerce\Privacy\PersonalPaymentRetentionHandler;
use Modules\Sirsoft\Ecommerce\Services\EcommerceDashboardService;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentCheckoutService;
use Modules\Sirsoft\Ecommerce\Support\OrderPersonalPayments;
use Modules\Sirsoft\Ecommerce\Support\PersonalPaymentNotificationData;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsPersonalPayments;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 개인결제 알림·집계·내보내기·보유기간·주문 연결·활동 로그·업그레이드
 *
 * 시나리오 매니페스트: `tests/scenarios/admin-personal-payment.yaml`
 */
class PersonalPaymentReportingTest extends ModuleTestCase
{
    use BuildsPersonalPayments;

    /**
     * 설정을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPersonalPaymentSettings();
    }

    /**
     * 카드로 결제 완료합니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  string  $token  토큰
     * @return PersonalPayment 결제 완료 개인결제
     */
    private function payByCard(PersonalPayment $payment, string $token): PersonalPayment
    {
        $this->postJson('/api/modules/sirsoft-ecommerce/personal-payments/'.$token.'/pay', ['payment_method' => 'card', 'expected_amount' => (float) $payment->amount])->assertOk();
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.approve', fn (array $d, $p, PersonalPaymentTransaction $t) => array_merge($d, ['handled' => true, 'success' => true, 'status' => 'paid', 'transaction_id' => 'TX-'.$p->id, 'paid_amount' => (int) $t->pg_amount]));

        return app(PersonalPaymentCheckoutService::class)->approve($payment->fresh(), ['paymentKey' => 'TX-'.$payment->id]);
    }

    /**
     * 알림 정의 7종 — 링크 변수 범위·운영진 만료 알림 기본 꺼짐·비회원 휴대폰 컨텍스트 (S18·D5)
     *
     * @scenario notification=definitions|guest_phone_context
     *
     * @effects personal_payment_notifications_declared_and_extracted
     *
     * @return void 반환값 없음
     */
    public function test_notification_definitions_and_extraction(): void
    {
        $definitions = collect(app(Module::class)->getNotificationDefinitions())->keyBy('type');

        foreach (['personal_payment_requested', 'personal_payment_awaiting_deposit', 'personal_payment_paid', 'personal_payment_paid_admin', 'personal_payment_refunded', 'personal_payment_expired', 'personal_payment_expired_admin'] as $type) {
            $this->assertTrue($definitions->has($type), $type);
        }
        $this->assertSame([], $definitions['personal_payment_requested']['hooks'], '요청 알림은 발송 창 전용');
        foreach ($definitions['personal_payment_expired_admin']['templates'] as $template) {
            $this->assertFalse($template['is_active'], '운영진 만료 알림은 기본 꺼짐');
        }
        $this->assertStringNotContainsString('{payment_link}', json_encode($definitions['personal_payment_paid']['templates'], JSON_UNESCAPED_UNICODE), '완료 알림에는 결제 링크가 없다');

        [$payment] = $this->makePersonalPayment();
        $listener = app(EcommerceNotificationDataListener::class);
        $expired = $listener->extractData([], 'personal_payment_expired', [$payment]);
        $this->assertSame(['email' => '', 'phone' => '01012345678', 'name' => '홍길동', 'locale' => 'ko'], $expired['context']['guest_recipient']);
        $this->assertSame('', $expired['data']['payment_link']);
        $this->assertSame('01012345678', $expired['data']['_recipient_phone']);

        $requested = app(PersonalPaymentNotificationData::class)->build('personal_payment_requested', $payment, ['is_updated' => true]);
        $this->assertStringContainsString('/personal-payment/', $requested['payment_link']);
        $this->assertSame('Y', $requested['is_updated']);
        $this->assertNotSame('', $requested['updated_notice']);

        $admin = $listener->extractData([], 'personal_payment_paid_admin', [$payment, ['amount' => 5000]]);
        $this->assertSame('Y', $admin['data']['deposit_after_close']);
        $this->assertStringContainsString('/admin/ecommerce/personal-payment/', $admin['data']['admin_link']);
    }

    /**
     * 발송 창 채널 — 이메일 없는 비회원은 메일 잠금, 결과는 채널별 (S17)
     *
     * @scenario send=guest_without_email
     *
     * @effects send_channels_lock_mail_without_email
     *
     * @return void 반환값 없음
     */
    public function test_send_channels(): void
    {
        [$payment] = $this->makePersonalPayment();
        $channels = collect($this->actingAs($this->personalPaymentAdmin())->getJson('/api/modules/sirsoft-ecommerce/admin/personal-payments/'.$payment->payment_number.'/send-channels')->assertOk()->json('data.channels'))->keyBy('channel');

        $this->assertFalse($channels['mail']['available']);
        $this->assertContains($channels['mail']['reason'], ['no_recipient_mail', 'template_inactive', 'channel_unavailable']);
    }

    /**
     * 일별 집계·대시보드 계열 — 개인결제는 주문 매출과 따로 쌓인다 (D6·J)
     *
     * @scenario stats=paid_and_refunded
     *
     * @effects stats_aggregate_personal_payment_columns
     *
     * @return void 반환값 없음
     */
    public function test_stats_aggregation_and_graph(): void
    {
        [$payment, $token] = $this->makePersonalPayment(['amount' => 7000]);
        $this->payByCard($payment, $token);
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.refund', fn () => ['handled' => true, 'success' => true, 'transaction_id' => 'CN']);
        $this->actingAs($this->personalPaymentAdmin())->postJson('/api/modules/sirsoft-ecommerce/admin/personal-payments/'.$payment->payment_number.'/refunds', ['amount' => 2000])->assertStatus(201);

        $dashboard = app(EcommerceDashboardService::class);
        $rows = $dashboard->aggregateRecentDays(1);
        $this->assertSame(1, $rows[0]['personal_payment_count']);
        $this->assertSame(7000.0, (float) $rows[0]['personal_payment_amount']);
        $this->assertSame(2000.0, (float) $rows[0]['personal_payment_refund_amount']);

        $stat = EcommerceStat::query()->orderByDesc('date')->first();
        $this->assertSame(0.0, (float) $stat->sales_amount, '주문 매출에는 섞이지 않는다');

        $graph = $dashboard->getSalesGraph(7);
        $this->assertSame(7000.0, (float) end($graph['days'])['personal_payment_amount']);
        $this->assertSame(7000.0, (float) $graph['total_personal_payment_amount']);
    }

    /**
     * 내보내기 유형 「개인결제」 — 목록 필터 경로·개인정보 열 표시·조회 권한 (D6)
     *
     * @scenario export=type
     *
     * @effects export_type_personal_payments
     *
     * @return void 반환값 없음
     */
    public function test_export_type(): void
    {
        $type = app(ExportTypeRegistry::class)->find('personal_payments');
        $this->assertNotNull($type);
        $this->assertSame('sirsoft-ecommerce.personal-payments.read', $type->readPermission());

        [$a] = $this->makePersonalPayment(['title' => '[pp930] A']);
        [$b] = $this->makePersonalPayment(['title' => '[pp930] B']);
        $b->forceFill(['status' => PersonalPaymentStatusEnum::CANCELLED])->save();

        $query = $type->query(['status' => ['pending']], null, $this->personalPaymentAdmin(), null);
        $this->assertSame([$a->id], $query->pluck('id')->all());

        $fields = collect($type->fields('personal_payment'))->keyBy(fn ($f) => $f->key);
        $this->assertTrue($fields['pp.recipient_phone']->personal);
        $this->assertFalse($fields['pp.amount']->personal);
    }

    /**
     * 보유기간 — 종결 + 기간 경과분만 가린다 (S22). 처리 중 환불 보류는 PersonalPaymentRetentionTest 가 고정한다
     *
     * @scenario retention=closed_due|open
     *
     * @effects retention_masks_closed_payments
     *
     * @return void 반환값 없음
     */
    public function test_retention_masks_closed(): void
    {
        $settings = app(EcommerceSettingsService::class);
        $retention = $settings->getSettings('privacy_retention');
        $retention['enabled'] = true;
        $retention['retention_years'] = 5;
        $settings->saveSettings(['privacy_retention' => $retention]);

        [$old] = $this->makePersonalPayment(['recipient_email' => 'old@example.com']);
        $old->forceFill(['status' => PersonalPaymentStatusEnum::EXPIRED, 'expired_at_marked' => now()->subYears(6)])->save();
        PersonalPayment::whereKey($old->id)->update(['updated_at' => now()->subYears(6)]);
        [$open] = $this->makePersonalPayment();
        PersonalPayment::whereKey($open->id)->update(['updated_at' => now()->subYears(6)]);

        $handler = app(PersonalPaymentRetentionHandler::class);
        $this->assertSame(1, $handler->preview());
        $this->assertSame(1, $handler->process(false)['count']);

        $this->assertSame('***', $old->fresh()->recipient_name);
        $this->assertNull($old->fresh()->recipient_email);
        $this->assertSame('홍길동', $open->fresh()->recipient_name);
        $this->assertSame(0, $handler->preview());
    }

    /**
     * 원 주문 연결 — 주문 상세 「추가 결제」 요약, 주문 금액 불변 (D4·S23)
     *
     * @scenario order_link=linked
     *
     * @effects order_detail_lists_linked_personal_payments
     *
     * @return void 반환값 없음
     */
    public function test_order_link_summaries(): void
    {
        $order = Order::factory()->create();
        $total = (float) $order->total_amount;
        [$payment] = $this->makePersonalPayment(['order_number' => $order->order_number]);

        $rows = OrderPersonalPayments::summaries($order->fresh());
        $this->assertSame([$payment->payment_number], array_column($rows, 'payment_number'));
        $this->assertArrayNotHasKey('admin_memo', $rows[0]);
        $this->assertTrue($rows[0]['can_pay']);
        $this->assertSame($total, (float) $order->fresh()->total_amount);

        $admin = $this->personalPaymentAdmin();
        $this->actingAs($admin)->getJson('/api/modules/sirsoft-ecommerce/admin/orders/'.$order->id.'/personal-payments')
            ->assertOk()->assertJsonPath('data.data.0.payment_number', $payment->payment_number);
    }

    /**
     * 활동 로그 — 생성·수정(전→후, 휴대폰 가림)·취소 (S21)
     *
     * @scenario activity_log=create|update|cancel
     *
     * @effects activity_log_rows_for_personal_payment
     *
     * @return void 반환값 없음
     */
    public function test_activity_logs(): void
    {
        $admin = $this->personalPaymentAdmin();
        $this->actingAs($admin);
        $number = $this->postJson('/api/modules/sirsoft-ecommerce/admin/personal-payments', $this->personalPaymentInput())->assertStatus(201)->json('data.payment_number');
        $payment = PersonalPayment::where('payment_number', $number)->firstOrFail();
        $raw = $this->getJson('/api/modules/sirsoft-ecommerce/admin/personal-payments/'.$number)->json('data.updated_at_raw');
        $this->putJson('/api/modules/sirsoft-ecommerce/admin/personal-payments/'.$number, $this->personalPaymentInput(['recipient_phone' => '010-9999-8888', 'expected_updated_at' => $raw]))->assertOk();
        $this->postJson('/api/modules/sirsoft-ecommerce/admin/personal-payments/'.$number.'/cancel')->assertOk();

        $actions = ActivityLog::where('loggable_type', $payment->getMorphClass())->where('loggable_id', $payment->id)->orderBy('id')->pluck('action')->all();
        $this->assertSame(['personal_payment.create', 'personal_payment.update', 'personal_payment.cancel'], $actions);

        $update = ActivityLog::where('loggable_id', $payment->id)->where('action', 'personal_payment.update')->first();
        $this->assertStringNotContainsString('01099998888', json_encode($update->toArray()));

        $logs = $this->getJson('/api/modules/sirsoft-ecommerce/admin/personal-payments/'.$number.'/logs')->assertOk();
        $this->assertGreaterThanOrEqual(3, count($logs->json('data.data')));
    }

    /**
     * 업그레이드 1.4.3 — 권한 부여(재실행 안전·운영자 조정 존중), 결제수단 설정 채움(있으면 그대로) (D7·D11)
     *
     * @scenario upgrade=first_run|rerun|user_override
     *
     * @effects upgrade_grants_permissions_and_seeds_setting
     *
     * @return void 반환값 없음
     */
    public function test_upgrade_steps(): void
    {
        $base = base_path('modules/_bundled/sirsoft-ecommerce/upgrades/data/1.4.3/migrations/');
        require_once $base.'08_GrantPersonalPaymentPermissions.php';
        require_once $base.'09_SeedPersonalPaymentMethodSetting.php';
        $context = new UpgradeContext('1.4.2', '1.4.3', '1.4.3');

        $manager = Role::firstOrCreate(['identifier' => 'manager'], ['name' => ['ko' => '매니저']]);
        $overridden = Role::firstOrCreate(['identifier' => 'sirsoft-ecommerce.manager'], ['name' => ['ko' => '이커머스 관리자']]);
        $overridden->forceFill(['user_overrides' => ['sirsoft-ecommerce.personal-payments.update']])->save();
        foreach (['read', 'update', 'delete', 'refund'] as $action) {
            Permission::firstOrCreate(['identifier' => 'sirsoft-ecommerce.personal-payments.'.$action], ['name' => ['ko' => $action], 'type' => PermissionType::Admin]);
        }

        $grant = new GrantPersonalPaymentPermissions;
        $grant->run($context);
        $grant->run($context);

        $this->assertEqualsCanonicalizing(
            ['sirsoft-ecommerce.personal-payments.read', 'sirsoft-ecommerce.personal-payments.update', 'sirsoft-ecommerce.personal-payments.refund'],
            $manager->fresh()->permissions()->where('identifier', 'like', 'sirsoft-ecommerce.personal-payments.%')->pluck('identifier')->all(),
        );
        $this->assertSame(1, $manager->fresh()->permissions()->where('identifier', 'sirsoft-ecommerce.personal-payments.read')->count(), '재실행해도 한 번만');
        $this->assertFalse($overridden->fresh()->permissions()->where('identifier', 'sirsoft-ecommerce.personal-payments.update')->exists(), '운영자 조정 존중');

        // 설정 채움: 키가 없으면 켜진 고객 선택 수단 전부, 있으면 그대로
        $path = ExtensionStoragePath::module('sirsoft-ecommerce', 'settings').'/order_settings.json';
        $json = json_decode(File::get($path), true);
        unset($json['personal_payment']);
        File::put($path, json_encode($json));
        $seed = new SeedPersonalPaymentMethodSetting;
        $seed->run($context);
        $after = json_decode(File::get($path), true)['personal_payment'];
        $this->assertSame(['card', 'bank', 'vbank', 'dbank', 'phone'], $after['payment_methods']);
        $this->assertSame(7, $after['default_expire_days']);

        $json = json_decode(File::get($path), true);
        $json['personal_payment'] = ['payment_methods' => ['card'], 'default_expire_days' => 3];
        File::put($path, json_encode($json));
        $seed->run($context);
        $this->assertSame(['card'], json_decode(File::get($path), true)['personal_payment']['payment_methods']);
    }
}
