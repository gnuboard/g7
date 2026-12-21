<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\PersonalPayment;

use App\Models\User;
use Modules\Sirsoft\Ecommerce\Enums\MileageTransactionTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTransactionStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\MileageTransaction;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsPersonalPayments;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 개인결제 관리자 화면이 그리는 응답 데이터 — 목록 결제수단 칩 선택지(meta)·상세 마일리지 카드
 *
 * 시나리오 매니페스트: `tests/scenarios/admin-personal-payment.yaml`
 */
class AdminPersonalPaymentScreenDataTest extends ModuleTestCase
{
    use BuildsPersonalPayments;

    private const BASE = '/api/modules/sirsoft-ecommerce/admin/personal-payments';

    /**
     * 결제수단(가상계좌는 꺼짐)·개인결제 설정(가상계좌 뺌)을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPersonalPaymentSettings(['card', 'bank', 'dbank'], ['vbank' => false], true);
    }

    /**
     * 개인결제 조회 권한만 가진 운영자(쇼핑몰 설정 권한 없음)도 목록 응답 meta 로 결제수단 칩 선택지를 받는다 —
     * 주문 결제수단의 고객 선택 가능 수단 전부(꺼진 수단·개인결제 설정에서 뺀 수단 포함, 포인트 제외). 켜진 수단이 먼저,
     * 꺼진 수단이 뒤이고 각 묶음 안은 주문 결제수단 정렬 순서 그대로다(가상계좌는 꺼져 맨 뒤).
     *
     * @scenario screen_data=list_method_chips, permission=read_only
     *
     * @effects list_meta_carries_payment_method_chips
     *
     * @return void 반환값 없음
     */
    public function test_list_meta_payment_methods_for_read_only_operator(): void
    {
        $this->makePersonalPayment(['allowed_payment_methods' => ['card']]);
        $readOnly = $this->personalPaymentAdmin(['read']);

        // 이전 칩 출처(쇼핑몰 설정 API)는 이 운영자에게 막혀 있다 — 그래서 칩이 비었다
        $this->actingAs($readOnly)->getJson('/api/modules/sirsoft-ecommerce/admin/settings')->assertForbidden();

        $methods = $this->actingAs($readOnly)->getJson(self::BASE)->assertOk()->json('data.meta.payment_methods');

        $this->assertSame(['card', 'bank', 'dbank', 'phone', 'vbank'], array_column($methods, 'id'), '켜진 수단 먼저, 꺼진 수단 뒤');
        $byId = array_column($methods, null, 'id');
        $this->assertTrue($byId['card']['is_active']);
        $this->assertFalse($byId['vbank']['is_active'], '꺼진 수단도 지난 건을 찾을 수 있게 남고 꺼짐으로 표시된다');
        $this->assertTrue($byId['phone']['is_active'], '개인결제 설정에서 뺀 수단도 칩에 남는다');
        foreach ($methods as $row) {
            $this->assertIsString($row['name']);
            $this->assertNotSame('', $row['name']);
        }
        $this->assertNotContains('point', array_column($methods, 'id'));
        // 상태 칩 숫자는 그대로 같은 meta 에 있다
        $this->assertSame(1, $this->actingAs($readOnly)->getJson(self::BASE)->json('data.meta.status_counts.all'));
    }

    /**
     * 주문내역 결제수단 필터 선택지 — 개인결제 목록과 같은 기준. 주문 조회 권한만 가진 운영자도
     * 주문 목록 응답 `payment_methods` 로 고객 선택 가능 후보 수단 **전부**를 받고(꺼진 수단 포함), 꺼짐 판정은 공개 결제 설정과 같다 —
     * 설정에서 켰어도 쓸 입금 계좌가 없는 무통장입금은 꺼짐이다(예전 화면은 설정의 is_active 만 보고 켜진 수단만 그려 무통장입금 하나만 나왔다).
     *
     * @scenario screen_data=order_list_method_options, permission=orders_read_only
     *
     * @effects order_list_payment_methods_match_personal_payment_basis
     *
     * @return void 반환값 없음
     */
    public function test_order_list_payment_methods_follow_personal_payment_basis(): void
    {
        $ordersOnly = $this->createAdminUser(['sirsoft-ecommerce.orders.read']);
        $this->actingAs($ordersOnly)->getJson('/api/modules/sirsoft-ecommerce/admin/settings')->assertForbidden();

        $orderMethods = $this->actingAs($ordersOnly)->getJson('/api/modules/sirsoft-ecommerce/admin/orders')->assertOk()->json('data.payment_methods');
        $ppMethods = $this->actingAs($this->personalPaymentAdmin(['read']))->getJson(self::BASE)->assertOk()->json('data.meta.payment_methods');

        $this->assertSame($ppMethods, $orderMethods, '주문내역과 개인결제 목록의 선택지·꺼짐 표시가 같다');
        $this->assertSame(['card', 'bank', 'dbank', 'phone', 'vbank'], array_column($orderMethods, 'id'), '켜진 수단 먼저, 꺼진 수단 뒤');
        $byId = array_column($orderMethods, null, 'id');
        $this->assertFalse($byId['vbank']['is_active'], '꺼진 수단도 선택지에 남는다');
        $this->assertTrue($byId['dbank']['is_active']);

        // 쓸 입금 계좌가 없으면 무통장입금은 설정에서 켜져 있어도 꺼짐 (설치 기본값: 비어 있는 비활성 계좌 1건)
        $settings = app(EcommerceSettingsService::class);
        $current = $settings->getSettings('order_settings');
        $current['bank_accounts'] = [['bank_code' => '004', 'account_number' => '', 'account_holder' => '', 'is_active' => false, 'is_default' => true]];
        $settings->saveSettings(['order_settings' => $current]);

        $afterMethods = $this->actingAs($ordersOnly)->getJson('/api/modules/sirsoft-ecommerce/admin/orders')->assertOk()->json('data.payment_methods');
        // 꺼진 무통장입금은 꺼진 묶음으로 옮겨 간다 — 꺼진 묶음 안은 주문 결제수단 정렬 순서(vbank → dbank) 그대로
        $this->assertSame(['card', 'bank', 'phone', 'vbank', 'dbank'], array_column($afterMethods, 'id'));
        $this->assertSame([true, true, true, false, false], array_column($afterMethods, 'is_active'));
        $byId = array_column($afterMethods, null, 'id');
        $this->assertArrayHasKey('dbank', $byId);
        $this->assertFalse($byId['dbank']['is_active']);
        $this->assertTrue($byId['card']['is_active']);
    }

    /**
     * 상세 마일리지 카드 — 입금 대기 중 쓴 마일리지는 보류, 결제가 끝나면 확정. 거래마다 회원 마일리지 내역 화면 필터 값
     * (회원 번호·유형 분류·날짜)을 싣는다.
     *
     * @scenario screen_data=detail_mileage
     *
     * @effects detail_mileage_use_status_and_transaction_filters
     *
     * @return void 반환값 없음
     */
    public function test_detail_mileage_use_status_and_transaction_filter_values(): void
    {
        $admin = $this->personalPaymentAdmin(['read']);
        $member = User::factory()->create();
        [$payment] = $this->makePersonalPayment(['recipient_type' => 'member', 'user_uuid' => $member->uuid, 'allow_mileage_use' => true, 'mileage_earn_amount' => 50, 'allowed_payment_methods' => ['card', 'bank', 'dbank']]);

        PersonalPaymentTransaction::create([
            'personal_payment_id' => $payment->id, 'payment_method' => 'dbank', 'pg_provider' => 'manual',
            'status' => PersonalPaymentTransactionStatusEnum::WAITING_DEPOSIT, 'amount' => 5000, 'pg_amount' => 2000, 'mileage_amount' => 3000,
        ]);
        $payment->forceFill(['status' => PersonalPaymentStatusEnum::WAITING_DEPOSIT, 'mileage_used_amount' => 3000])->save();
        $use = MileageTransaction::create([
            'user_id' => $member->id, 'currency' => 'KRW', 'type' => MileageTransactionTypeEnum::PERSONAL_PAYMENT_USE->value,
            'amount' => -3000, 'balance_after' => 0, 'personal_payment_id' => $payment->id,
        ]);

        $mileage = $this->actingAs($admin)->getJson(self::BASE.'/'.$payment->payment_number)->assertOk()->json('data.mileage');

        $this->assertSame('held', $mileage['use_status']);
        $this->assertSame($member->id, $mileage['user_id']);
        $this->assertNull($mileage['earn_skipped_reason'], '결제 전에는 적립 제외를 판정하지 않는다');
        $tx = collect($mileage['transactions'])->firstWhere('id', $use->id);
        $this->assertSame('use', $tx['category']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', (string) $tx['date']);

        // 입금 확인(결제 완료) → 확정
        PersonalPaymentTransaction::where('personal_payment_id', $payment->id)->update(['status' => PersonalPaymentTransactionStatusEnum::PAID->value, 'paid_at' => now()]);
        $payment->forceFill(['status' => PersonalPaymentStatusEnum::PAID, 'paid_amount' => 5000, 'paid_at' => now()])->save();

        $this->assertSame('confirmed', $this->actingAs($admin)->getJson(self::BASE.'/'.$payment->payment_number)->json('data.mileage.use_status'));
    }

    /**
     * 상세 마일리지 카드 — 결제가 끝났는데 적립하지 않았으면 결제 완료 때와 같은 규칙으로 사유를 싣는다
     * (적립 제외 수단 → `no_earn_payment_method`, 마일리지 사용 건 적립 제외 → `points_used`). 적립됐으면 null.
     *
     * @scenario screen_data=detail_mileage
     *
     * @effects detail_mileage_earn_skipped_reason
     *
     * @return void 반환값 없음
     */
    public function test_detail_mileage_earn_skipped_reason(): void
    {
        $admin = $this->personalPaymentAdmin(['read']);
        $member = User::factory()->create();
        $settings = app(EcommerceSettingsService::class);

        $paid = function (string $method, float $mileageUsed, float $earned = 0) use ($member): PersonalPayment {
            [$payment] = $this->makePersonalPayment(['recipient_type' => 'member', 'user_uuid' => $member->uuid, 'allow_mileage_use' => true, 'mileage_earn_amount' => 50, 'allowed_payment_methods' => ['card', 'bank', 'dbank']]);
            PersonalPaymentTransaction::create([
                'personal_payment_id' => $payment->id, 'payment_method' => $method, 'pg_provider' => $this->pg,
                'status' => PersonalPaymentTransactionStatusEnum::PAID, 'amount' => 5000, 'pg_amount' => 5000 - $mileageUsed, 'mileage_amount' => $mileageUsed, 'paid_at' => now(),
            ]);
            $payment->forceFill(['status' => PersonalPaymentStatusEnum::PAID, 'paid_amount' => 5000, 'paid_at' => now(), 'mileage_used_amount' => $mileageUsed, 'mileage_earned_amount' => $earned])->save();

            return $payment;
        };
        $reason = fn (PersonalPayment $p) => $this->actingAs($admin)->getJson(self::BASE.'/'.$p->payment_number)->assertOk()->json('data.mileage.earn_skipped_reason');

        $mileage = $settings->getSettings('mileage');
        $mileage['no_earn_payment_methods'] = ['bank'];
        $mileage['no_earn_when_points_used'] = true;
        $settings->saveSettings(['mileage' => $mileage]);

        $this->assertSame('no_earn_payment_method', $reason($paid('bank', 0)));
        $this->assertSame('points_used', $reason($paid('card', 1000)));
        $this->assertNull($reason($paid('card', 0)), '제외 규칙에 걸리지 않으면 사유 없음');
        $this->assertNull($reason($paid('bank', 0, 50)), '적립됐으면 사유 없음');
    }
}
