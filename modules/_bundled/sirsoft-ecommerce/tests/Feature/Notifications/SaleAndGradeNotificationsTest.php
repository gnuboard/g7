<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Notifications;

use App\Extension\HookManager;
use App\Models\User;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Exceptions\TimeSaleException;
use Modules\Sirsoft\Ecommerce\Listeners\EcommerceNotificationDataListener;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleProduct;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleSubscription;
use Modules\Sirsoft\Ecommerce\Module;
use Modules\Sirsoft\Ecommerce\Services\TimeSaleService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 자동 구매확정·회원등급·타임세일 알림 — 정의 6종과 데이터 추출.
 */
class SaleAndGradeNotificationsTest extends ModuleTestCase
{
    /**
     * 데이터 추출.
     *
     * @param  string  $type  알림 유형
     * @param  array  $args  훅 인수
     * @return array 추출 결과
     */
    private function extract(string $type, array $args): array
    {
        return app(EcommerceNotificationDataListener::class)->extractData(
            ['notifiable' => null, 'notifiables' => null, 'data' => [], 'context' => []],
            $type,
            $args,
        );
    }

    /**
     * 자동 구매확정·회원등급·타임세일 알림 정의 6종이 각자의 훅과 메일·사이트 알림 기본 활성값으로 선언되는지 확인한다.
     *
     * @scenario case=six_definitions_are_declared_with_hooks_and_defaults
     *
     * @effects six_definitions_are_declared_with_hooks_and_defaults
     *
     * @return void 반환값 없음
     */
    public function test_six_definitions_are_declared_with_hooks_and_defaults(): void
    {
        $definitions = collect((new Module)->getNotificationDefinitions())->keyBy('type');
        $expected = [
            'order_auto_confirm_notice' => ['sirsoft-ecommerce.order.auto_confirm_notice', true],
            'order_auto_confirmed' => ['sirsoft-ecommerce.order.after_auto_confirm', true],
            'member_grade_promoted' => ['sirsoft-ecommerce.member_grade.after_change', false],
            'member_grade_demoted' => ['sirsoft-ecommerce.member_grade.after_change', false],
            'member_grade_demotion_notice' => ['sirsoft-ecommerce.member_grade.demotion_notice', false],
            'time_sale_started' => ['sirsoft-ecommerce.time_sale.notify_started', true],
        ];
        foreach ($expected as $type => [$hook, $mailOn]) {
            $this->assertTrue($definitions->has($type), $type);
            $this->assertSame([$hook], $definitions[$type]['hooks']);
            $this->assertSame($mailOn, $definitions[$type]['templates'][0]['is_active'], $type.' 메일 기본');
            $this->assertTrue($definitions[$type]['templates'][1]['is_active'], $type.' 사이트 알림 기본');
        }
    }

    /**
     * 등급 변경 알림 데이터가 승급이면 승급 알림에만 등급명·대상 회원과 함께 실리고 강등 알림은 건너뛰는지 확인한다.
     *
     * @scenario case=grade_change_goes_to_matching_direction_only
     *
     * @effects grade_change_goes_to_matching_direction_only
     *
     * @return void 반환값 없음
     */
    public function test_grade_change_goes_to_matching_direction_only(): void
    {
        $user = User::factory()->create();
        $gold = MemberGrade::create(['name' => ['ko' => '골드', 'en' => 'Gold'], 'rank' => 2, 'benefit_text' => ['ko' => '10% 할인']]);
        $args = [$user->id, null, $gold, 'promoted', ['direction' => 'up']];

        $promoted = $this->extract('member_grade_promoted', $args);
        $this->assertSame('골드', $promoted['data']['grade_name']);
        $this->assertSame($user->id, $promoted['context']['trigger_user_id']);
        $this->assertTrue($this->extract('member_grade_demoted', $args)['context']['skip'] ?? false, '승급에는 강등 알림이 나가지 않는다');
    }

    /**
     * 타임세일 시작 알림 데이터에 세일 이름·대상 상품 요약·세일 위치 경로가 담기는지 확인한다.
     *
     * @scenario case=time_sale_started_data_lists_products
     *
     * @effects time_sale_started_data_lists_products
     *
     * @return void 반환값 없음
     */
    public function test_time_sale_started_data_lists_products(): void
    {
        $user = User::factory()->create();
        $product = ProductFactory::new()->create(['name' => ['ko' => '텀블러', 'en' => 'Tumbler']]);
        $sale = TimeSale::create(['name' => ['ko' => '반짝 세일'], 'starts_at' => now(), 'ends_at' => now()->addHour(), 'is_visible' => true]);
        TimeSaleProduct::create(['time_sale_id' => $sale->id, 'product_id' => $product->id, 'sale_price' => 1000]);

        $data = $this->extract('time_sale_started', [$sale, $user])['data'];

        $this->assertSame('반짝 세일', $data['time_sale_name']);
        $this->assertSame('텀블러', $data['products_summary']);
        $this->assertStringContainsString('#time-sale-'.$sale->id, $data['time_sale_path']);
    }

    /**
     * 타임세일을 만듭니다.
     *
     * @param  array<string, mixed>  $overrides  덮을 값
     * @return TimeSale 세일
     */
    private function sale(array $overrides = []): TimeSale
    {
        return TimeSale::create(array_merge([
            'name' => ['ko' => '반짝 세일', 'en' => 'Flash Sale'],
            'starts_at' => now()->subMinute(),
            'ends_at' => now()->addHour(),
            'is_visible' => true,
            'notify_enabled' => true,
            'quota_mode' => 'none',
            'sold_out_action' => 'end_sale',
        ], $overrides));
    }

    /**
     * 신청자를 붙입니다.
     *
     * @param  TimeSale  $sale  세일
     * @param  string  $status  회원 상태
     * @return User 신청 회원
     */
    private function subscriber(TimeSale $sale, string $status = 'active'): User
    {
        $user = User::factory()->create();
        $user->forceFill(['status' => $status])->save();
        TimeSaleSubscription::create(['time_sale_id' => $sale->id, 'user_id' => $user->id, 'created_at' => now()]);

        return $user;
    }

    /**
     * 시작 알림 훅을 받은 회원 ID 를 모읍니다.
     *
     * @param  array<int, int>  $received  받은 회원 ID (참조)
     * @return void 반환값 없음
     */
    private function listenStarted(array &$received): void
    {
        HookManager::addAction('sirsoft-ecommerce.time_sale.notify_started', function ($sale, $user) use (&$received) {
            $received[] = (int) $user->id;
        }, 99);
    }

    /**
     * 규칙 1·2: 진행 중·노출 세일의 active 신청자에게만 한 번에 500명씩, 남은 신청자는 다음 실행에 보내고 notified_at 을 남긴다(500명 넘는 배치). 휴면·탈퇴 신청자는 제외된다.
     *
     * @scenario case=time_sale_rule_batch_500_active_only
     *
     * @effects time_sale_rule_batch_500_active_only
     *
     * @return void 반환값 없음
     */
    public function test_time_sale_rule_1_2_batches_of_500_active_only(): void
    {
        $sale = $this->sale();
        $users = User::factory()->count(501)->create(['status' => 'active']);
        TimeSaleSubscription::insert($users->map(fn (User $u) => ['time_sale_id' => $sale->id, 'user_id' => $u->id, 'created_at' => now()])->all());
        $dormant = $this->subscriber($sale, 'dormant');
        $withdrawn = $this->subscriber($sale, 'withdrawn');

        $received = [];
        $this->listenStarted($received);
        $service = app(TimeSaleService::class);

        $first = $service->processTransitions();
        $this->assertSame(500, $first['notified'], '첫 실행 500명');
        $this->assertNull($sale->fresh()->started_processed_at, '남은 신청자가 있어 시작 처리 기록 없음');

        $second = $service->processTransitions();
        $this->assertSame(1, $second['notified'], '다음 실행에 남은 1명');
        $this->assertNotNull($sale->fresh()->started_processed_at);

        $third = $service->processTransitions();
        $this->assertSame(0, $third['notified'], '다시 보내지 않음');

        $this->assertCount(501, array_unique($received));
        $this->assertCount(501, $received, '1인 1회');
        $this->assertNotContains((int) $dormant->id, $received, '휴면 제외');
        $this->assertNotContains((int) $withdrawn->id, $received, '탈퇴 제외');
        $this->assertSame(501, TimeSaleSubscription::query()->where('time_sale_id', $sale->id)->whereNotNull('notified_at')->count());
    }

    /**
     * 규칙 2(끝): 세일이 끝났으면 남은 신청자에게 보내지 않는다.
     *
     * @scenario case=time_sale_rule_ended_sends_nothing
     *
     * @effects time_sale_rule_ended_sends_nothing
     *
     * @return void 반환값 없음
     */
    public function test_time_sale_rule_2_ended_sale_sends_nothing(): void
    {
        $sale = $this->sale(['starts_at' => now()->subHours(2), 'ends_at' => now()->subHour()]);
        $this->subscriber($sale);
        $received = [];
        $this->listenStarted($received);

        app(TimeSaleService::class)->processTransitions();

        $this->assertSame([], $received);
    }

    /**
     * 규칙 3: 시작 전에 숨긴 세일은 보내지 않고, 진행 중에 다시 노출하면 그때 보낸다.
     *
     * @scenario case=time_sale_rule_hidden_then_visible
     *
     * @effects time_sale_rule_hidden_then_visible
     *
     * @return void 반환값 없음
     */
    public function test_time_sale_rule_3_hidden_then_visible(): void
    {
        $sale = $this->sale(['is_visible' => false]);
        $user = $this->subscriber($sale);
        $received = [];
        $this->listenStarted($received);
        $service = app(TimeSaleService::class);

        $service->processTransitions();
        $this->assertSame([], $received, '숨김 동안 0건');

        $sale->update(['is_visible' => true]);
        $service->processTransitions();
        $this->assertSame([(int) $user->id], $received, '다시 노출하면 보냄');
    }

    /**
     * 규칙 4: 시작 시각을 바꾼 세일은 바뀐 시각에 보낸다(신청 유지).
     *
     * @scenario case=time_sale_rule_rescheduled
     *
     * @effects time_sale_rule_rescheduled
     *
     * @return void 반환값 없음
     */
    public function test_time_sale_rule_4_rescheduled_start(): void
    {
        $sale = $this->sale(['starts_at' => now()->addMinutes(10), 'ends_at' => now()->addHours(2)]);
        $user = $this->subscriber($sale);
        $received = [];
        $this->listenStarted($received);
        $service = app(TimeSaleService::class);

        $service->processTransitions(now()->toImmutable());
        $this->assertSame([], $received, '바뀐 시각 전 0건');

        $service->processTransitions(now()->addMinutes(11)->toImmutable());
        $this->assertSame([(int) $user->id], $received, '바뀐 시각 뒤 발송');
    }

    /**
     * 규칙 5·6: 세일을 지우면 신청도 지워지고, 신청 취소 뒤에는 보내지 않는다.
     *
     * @scenario case=time_sale_rule_delete_and_unsubscribe
     *
     * @effects time_sale_rule_delete_and_unsubscribe
     *
     * @return void 반환값 없음
     */
    public function test_time_sale_rule_5_6_delete_and_unsubscribe(): void
    {
        $service = app(TimeSaleService::class);
        $deleted = $this->sale(['starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2)]);
        $this->subscriber($deleted);
        $service->delete((int) $deleted->id);
        $this->assertSame(0, TimeSaleSubscription::query()->where('time_sale_id', $deleted->id)->count(), '규칙 5 신청 함께 삭제');

        $sale = $this->sale(['starts_at' => now()->addMinutes(5), 'ends_at' => now()->addHours(2)]);
        $user = $this->subscriber($sale);
        $service->setSubscription((int) $sale->id, (int) $user->id, false);
        $received = [];
        $this->listenStarted($received);

        $service->processTransitions(now()->addMinutes(6)->toImmutable());

        $this->assertSame([], $received, '규칙 6 취소 뒤 0건');
    }

    /**
     * 규칙 7·8: 마케팅 수신 동의 없이도 신청자에게 가고, 신청은 「예정」 세일에만 된다(진행 중 422).
     *
     * @scenario case=time_sale_rule_consent_and_upcoming_only
     *
     * @effects time_sale_rule_consent_and_upcoming_only
     *
     * @return void 반환값 없음
     */
    public function test_time_sale_rule_7_8_consent_free_and_upcoming_only(): void
    {
        $service = app(TimeSaleService::class);
        $running = $this->sale();
        $user = User::factory()->create(['status' => 'active']);
        try {
            $service->setSubscription((int) $running->id, (int) $user->id, true);
            $this->fail('진행 중 세일 신청은 거절돼야 한다');
        } catch (TimeSaleException $e) {
            $this->assertSame(422, $e->getStatus());
            $this->assertSame('time_sale_not_upcoming', $e->getReason());
        }

        $upcoming = $this->sale(['starts_at' => now()->addMinutes(5), 'ends_at' => now()->addHours(2)]);
        $service->setSubscription((int) $upcoming->id, (int) $user->id, true);
        $received = [];
        $this->listenStarted($received);
        $service->processTransitions(now()->addMinutes(6)->toImmutable());

        $this->assertSame([(int) $user->id], $received, '마케팅 동의와 무관하게 발송');
    }

    /**
     * 받는 회원의 언어(ko·en)로 이름·문구가 나간다.
     *
     * @scenario case=notification_recipient_language
     *
     * @effects notification_recipient_language
     *
     * @return void 반환값 없음
     */
    public function test_notification_uses_recipient_language(): void
    {
        $ko = User::factory()->create(['language' => 'ko']);
        $en = User::factory()->create(['language' => 'en']);
        $sale = $this->sale();
        $gold = MemberGrade::create(['name' => ['ko' => '골드', 'en' => 'Gold'], 'rank' => 2]);

        $this->assertSame('반짝 세일', $this->extract('time_sale_started', [$sale, $ko])['data']['time_sale_name']);
        $this->assertSame('Flash Sale', $this->extract('time_sale_started', [$sale, $en])['data']['time_sale_name']);

        $args = fn (User $u) => [$u->id, null, $gold, 'promoted', ['direction' => 'up']];
        $this->assertSame('골드', $this->extract('member_grade_promoted', $args($ko))['data']['grade_name']);
        $this->assertSame('Gold', $this->extract('member_grade_promoted', $args($en))['data']['grade_name']);

        $earnWhen = [];
        foreach (['ko' => $ko, 'en' => $en] as $lang => $user) {
            $order = Order::factory()->create(['user_id' => $user->id, 'order_status' => OrderStatusEnum::CONFIRMED, 'promotions_applied_snapshot' => [], 'shipping_policy_applied_snapshot' => []]);
            $option = OrderOption::factory()->forOrder($order)->create(['product_name' => ['ko' => '텀블러', 'en' => 'Tumbler']]);
            $data = $this->extract('order_auto_confirmed', [$order, [$option], []])['data'];
            $this->assertSame($lang === 'ko' ? '텀블러' : 'Tumbler', $data['items_summary'], "{$lang} 상품명");
            $earnWhen[$lang] = $data['earn_when'];
        }
        $this->assertNotSame($earnWhen['ko'], $earnWhen['en'], '적립 시점 문구가 언어별');
    }

    /**
     * 받는 사람이 active 가 아니면(휴면·차단 — 탈퇴는 코어 정책) 자동 확정 2종·등급 3종을 보내지 않는다(4-J-1-b 공통 규칙, 타임세일은 대상 조회가 거른다).
     *
     * @scenario case=notification_skips_inactive_recipient
     *
     * @effects notification_skips_inactive_recipient
     *
     * @param  string  $status  회원 상태
     * @return void 반환값 없음
     */
    #[DataProvider('inactiveStatuses')]
    public function test_inactive_recipient_is_skipped_for_all_six(string $status): void
    {
        $user = User::factory()->create();
        $user->forceFill(['status' => $status])->save();
        $gold = MemberGrade::create(['name' => ['ko' => '골드', 'en' => 'Gold'], 'rank' => 2]);
        $basic = MemberGrade::create(['name' => ['ko' => '일반', 'en' => 'Basic'], 'rank' => 1]);
        $order = Order::factory()->create(['user_id' => $user->id, 'order_status' => OrderStatusEnum::DELIVERED, 'promotions_applied_snapshot' => [], 'shipping_policy_applied_snapshot' => []]);
        $option = OrderOption::factory()->forOrder($order)->create();

        $cases = [
            'order_auto_confirm_notice' => [$order, [$option], ['confirm_at' => now()->addDays(2)->toDateTimeString(), 'days_left' => 2]],
            'order_auto_confirmed' => [$order, [$option], []],
            'member_grade_promoted' => [$user->id, $basic, $gold, 'promoted', ['direction' => 'up']],
            'member_grade_demoted' => [$user->id, $gold, $basic, 'demoted', ['direction' => 'down']],
            'member_grade_demotion_notice' => [$user->id, $gold, $basic, ['evaluation_date' => '2027-01-01', 'remaining_amount' => 1000, 'remaining_count' => 1]],
            // time_sale_started 는 발송 대상 조회가 active 신청자만 고른다 — test_time_sale_rule_1_2_batches_of_500_active_only 가 잰다
        ];
        $sent = [];
        foreach ($cases as $type => $args) {
            $result = $this->extract($type, $args);
            $skipped = ($result['context']['skip'] ?? false) === true || ($result['data'] === [] && ($result['context']['trigger_user_id'] ?? null) === null);
            if (! $skipped) {
                $sent[] = $type;
            }
        }
        $this->assertSame([], $sent, "{$status} 회원에게 보내지 않음");
    }

    /**
     * 비활성 회원 상태(휴면·차단)를 준다.
     *
     * @return array<string, array{string}> 상태
     */
    public static function inactiveStatuses(): array
    {
        // 탈퇴는 코어 NotificationWithdrawnRecipientPolicy 가 발송 단계에서 거른다 — 여기서는 코어가 거르지 않는 휴면·차단을 잰다
        return ['dormant' => ['dormant'], 'blocked' => ['blocked']];
    }

    /**
     * 자동 구매확정 예고·완료 알림은 order_delivered 와 같은 수신 규칙을 따른다 — 비회원 주문은 주문자 연락처(guest_recipient)로 간다.
     *
     * @scenario case=auto_confirm_notice_goes_to_guest_orderer
     *
     * @effects auto_confirm_notice_goes_to_guest_orderer
     *
     * @return void 반환값 없음
     */
    public function test_auto_confirm_notices_follow_order_delivered_guest_rule(): void
    {
        $order = Order::factory()->forGuest()->create(['order_status' => OrderStatusEnum::DELIVERED]);
        $option = OrderOption::factory()->forOrder($order)->create(['option_status' => OrderStatusEnum::DELIVERED]);

        foreach (['order_auto_confirm_notice', 'order_auto_confirmed'] as $type) {
            $result = $this->extract($type, [$order, [$option], ['confirm_at' => now()->addDays(2)->toIso8601String(), 'days_left' => 2]]);
            $this->assertArrayNotHasKey('skip', $result['context'], $type.' 비회원 주문을 건너뛰면 안 된다');
            $this->assertTrue($result['context']['is_guest_order'] ?? false, $type);
            $this->assertArrayHasKey('guest_recipient', $result['context'], $type);
            $this->assertNotSame('', $result['data']['order_url'], $type);
        }
    }

    /**
     * 휴면·차단 회원에게는 자동 구매확정 예고·완료 알림을 보내지 않는다.
     *
     * @scenario case=auto_confirm_notice_skips_inactive_member
     *
     * @effects auto_confirm_notice_skips_inactive_member
     *
     * @return void 반환값 없음
     */
    public function test_auto_confirm_notices_skip_inactive_members(): void
    {
        foreach (['dormant', 'blocked'] as $status) {
            $user = User::factory()->create();
            $user->forceFill(['status' => $status])->save();
            $order = Order::factory()->create(['user_id' => $user->id, 'order_status' => OrderStatusEnum::DELIVERED]);
            $option = OrderOption::factory()->forOrder($order)->create(['option_status' => OrderStatusEnum::DELIVERED]);

            foreach (['order_auto_confirm_notice', 'order_auto_confirmed'] as $type) {
                $result = $this->extract($type, [$order, [$option], ['days_left' => 2]]);
                $this->assertTrue($result['context']['skip'] ?? false, $type.' '.$status.' 회원에게 보내면 안 된다');
            }
        }
    }

    /**
     * 자동 구매확정 예고 알림에 교환·반품 신청 주소(claim_url)가 실린다.
     *
     * @scenario case=auto_confirm_notice_has_claim_url
     *
     * @effects auto_confirm_notice_has_claim_url
     *
     * @return void 반환값 없음
     */
    public function test_auto_confirm_notice_carries_claim_url(): void
    {
        $definitions = collect((new Module)->getNotificationDefinitions())->keyBy('type');
        $keys = array_column($definitions['order_auto_confirm_notice']['variables'], 'key');
        $this->assertContains('claim_url', $keys);

        $user = User::factory()->create();
        $order = Order::factory()->create(['user_id' => $user->id, 'order_status' => OrderStatusEnum::DELIVERED]);
        $option = OrderOption::factory()->forOrder($order)->create(['option_status' => OrderStatusEnum::DELIVERED]);
        $data = $this->extract('order_auto_confirm_notice', [$order, [$option], ['days_left' => 2]])['data'];

        $this->assertStringContainsString((string) $order->order_number, $data['claim_url']);
    }

    /**
     * 운영자용 구매확정 알림은 확정 주체(고객·자동·관리자)를 변수 confirm_source 로 받고 기본 설명이 「주문이 구매확정되면」이다.
     *
     * @scenario case=order_completed_admin_has_confirm_source
     *
     * @effects order_completed_admin_has_confirm_source
     *
     * @return void 반환값 없음
     */
    public function test_order_completed_admin_carries_confirm_source(): void
    {
        $definition = collect((new Module)->getNotificationDefinitions())->keyBy('type')['order_completed_admin'];
        $this->assertContains('confirm_source', array_column($definition['variables'], 'key'));
        $this->assertStringContainsString('주문이 구매확정되면', $definition['description']['ko']);

        $user = User::factory()->create();
        $order = Order::factory()->create(['user_id' => $user->id, 'order_status' => OrderStatusEnum::CONFIRMED]);
        $option = OrderOption::factory()->forOrder($order)->create(['option_status' => OrderStatusEnum::CONFIRMED]);
        $option->forceFill(['confirm_source' => 'admin', 'confirmed_at' => now()])->save();

        $this->assertSame('자동', $this->extract('order_completed_admin', [$order, ['auto' => true, 'confirm_source' => 'auto']])['data']['confirm_source']);
        $this->assertSame('고객', $this->extract('order_completed_admin', [$order, ['auto' => false, 'confirm_source' => 'user']])['data']['confirm_source']);
        $this->assertSame('관리자', $this->extract('order_completed_admin', [$order])['data']['confirm_source'], '문맥이 없으면 확정 행의 주체를 읽는다');
    }

    /**
     * 시작 알림을 끈 예정 세일은 알림 신청을 422(time_sale_notify_disabled)로 거절하고, 이미 신청한 회원의 취소는 받는다.
     *
     * @scenario case=time_sale_subscription_requires_notify_enabled
     *
     * @effects time_sale_subscription_requires_notify_enabled
     *
     * @return void 반환값 없음
     */
    public function test_time_sale_subscription_is_rejected_when_notify_is_off(): void
    {
        $service = app(TimeSaleService::class);
        $sale = $this->sale(['starts_at' => now()->addMinutes(5), 'notify_enabled' => false]);
        $user = User::factory()->create(['status' => 'active']);
        try {
            $service->setSubscription((int) $sale->id, (int) $user->id, true);
            $this->fail('알림을 끈 세일 신청은 거절돼야 한다');
        } catch (TimeSaleException $e) {
            $this->assertSame(422, $e->getStatus());
            $this->assertSame('time_sale_notify_disabled', $e->getReason());
        }
        $this->assertSame(0, TimeSaleSubscription::count());

        $subscriber = $this->subscriber($sale);
        $service->setSubscription((int) $sale->id, (int) $subscriber->id, false);
        $this->assertSame(0, TimeSaleSubscription::count(), '취소는 받는다');
    }
}
