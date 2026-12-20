<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\MemberGrade;

use App\Models\User;
use Modules\Sirsoft\Ecommerce\Listeners\UserMileageCleanupListener;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleSubscription;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Models\UserGradeHistory;
use Modules\Sirsoft\Ecommerce\Models\UserGradeReward;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 탈퇴·삭제 때 등급 행과 타임세일 알림 신청 파기.
 */
class GradePrivacyPurgeTest extends ModuleTestCase
{
    /**
     * 등급 배정·이력·알림 신청이 있는 회원을 만든다.
     *
     * @return User 회원
     */
    private function seedMember(): User
    {
        $user = User::factory()->create();
        $grade = MemberGrade::create(['name' => ['ko' => '실버'], 'rank' => (int) MemberGrade::max('rank') + 1]);
        UserGrade::create(['user_id' => $user->id, 'grade_id' => $grade->id, 'assigned_at' => now()]);
        UserGradeHistory::create(['user_id' => $user->id, 'to_grade_id' => $grade->id, 'to_grade_name' => ['ko' => '실버'], 'reason_type' => 'manual', 'created_at' => now()]);
        $sale = TimeSale::create(['name' => ['ko' => '세일'], 'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2), 'is_visible' => true]);
        TimeSaleSubscription::create(['time_sale_id' => $sale->id, 'user_id' => $user->id, 'created_at' => now()]);

        return $user;
    }

    /**
     * 회원 탈퇴 때 그 회원의 등급 배정·등급 이력·타임세일 알림 신청이 파기되고 다른 회원 행은 남는지 확인한다.
     *
     * @scenario case=withdraw_purges_grade_rows_and_subscriptions
     *
     * @effects withdraw_purges_grade_rows_and_subscriptions
     *
     * @return void 반환값 없음
     */
    public function test_withdraw_purges_grade_rows_and_subscriptions(): void
    {
        $user = $this->seedMember();
        $other = $this->seedMember();

        app(UserMileageCleanupListener::class)->handleUserWithdraw($user);

        $this->assertSame(0, UserGrade::where('user_id', $user->id)->count());
        $this->assertSame(0, UserGradeHistory::where('user_id', $user->id)->count());
        $this->assertSame(0, TimeSaleSubscription::where('user_id', $user->id)->count());
        $this->assertSame(1, UserGradeHistory::where('user_id', $other->id)->count(), '다른 회원은 그대로');
    }

    /**
     * 회원 삭제 때 그 회원의 등급 배정과 타임세일 알림 신청이 파기되는지 확인한다.
     *
     * @scenario case=delete_purges_grade_rows_and_subscriptions
     *
     * @effects delete_purges_grade_rows_and_subscriptions
     *
     * @return void 반환값 없음
     */
    public function test_delete_purges_grade_rows_and_subscriptions(): void
    {
        $user = $this->seedMember();

        app(UserMileageCleanupListener::class)->handleUserDelete($user);

        $this->assertSame(0, UserGrade::where('user_id', $user->id)->count());
        $this->assertSame(0, TimeSaleSubscription::where('user_id', $user->id)->count());
    }

    /**
     * 파기 경로(탈퇴·삭제).
     *
     * @return array<string, array{0: string}> 리스너 메서드 이름
     */
    public static function purgePaths(): array
    {
        return [
            'withdraw' => ['handleUserWithdraw'],
            'delete' => ['handleUserDelete'],
        ];
    }

    /**
     * 탈퇴·삭제로 등급 행을 파기해도 주문에 남은 등급 스냅샷(user_grade_id·user_grade_snapshot)과 주문상품 등급 할인 칸은 그대로 남는다(계획 8절 「주문 스냅샷 유지」).
     *
     * @scenario case=purge_keeps_order_grade_snapshot
     *
     * @effects purge_keeps_order_grade_snapshot
     *
     * @param  string  $method  리스너 메서드
     * @return void 반환값 없음
     */
    #[DataProvider('purgePaths')]
    public function test_purge_keeps_order_grade_snapshot(string $method): void
    {
        $user = $this->seedMember();
        $grade = UserGrade::where('user_id', $user->id)->first()->grade;
        $snapshot = ['id' => $grade->id, 'name' => ['ko' => '실버'], 'rank' => (int) $grade->rank, 'badge_color' => '#101828', 'benefits' => ['discount_rules' => []]];
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'user_grade_id' => $grade->id,
            'user_grade_snapshot' => $snapshot,
            'total_grade_discount_amount' => 1200,
            'promotions_applied_snapshot' => [],
            'shipping_policy_applied_snapshot' => [],
        ]);
        $option = OrderOption::factory()->forOrder($order)->create(['grade_discount_amount' => 1200]);

        app(UserMileageCleanupListener::class)->{$method}($user);

        $this->assertSame(0, UserGrade::where('user_id', $user->id)->count(), '등급 배정은 파기');
        $order->refresh();
        $this->assertSame((int) $grade->id, (int) $order->user_grade_id);
        $this->assertEquals($snapshot, $order->user_grade_snapshot, '주문 등급 스냅샷은 그대로(JSON 키 순서 무관)');
        $this->assertEquals(1200, $order->total_grade_discount_amount);
        $this->assertEquals(1200, $option->fresh()->grade_discount_amount);
        $this->assertNotNull(MemberGrade::find($grade->id), '등급 정의는 남는다');
    }

    /**
     * 회원 삭제 때 계획 4-J-6 의 4표(ecommerce_user_grades·ecommerce_user_grade_histories·ecommerce_user_grade_rewards·
     * ecommerce_time_sale_subscriptions)에서 그 회원 행이 모두 지워지고, 다른 회원의 4표 행은 남는지 확인한다(계획 8절 「삭제 시 4표 삭제」).
     *
     * @scenario case=delete_purges_all_four_grade_tables
     *
     * @effects delete_purges_all_four_grade_tables
     *
     * @return void 반환값 없음
     */
    public function test_delete_purges_all_four_grade_tables(): void
    {
        $user = $this->seedMember();
        $other = $this->seedMember();
        foreach ([$user, $other] as $member) {
            $gradeId = (int) UserGrade::where('user_id', $member->id)->value('grade_id');
            UserGradeReward::create(['user_id' => $member->id, 'grade_id' => $gradeId, 'reward_type' => 'promotion_coupon', 'reward_key' => 'promotion:'.$gradeId, 'ref_id' => null, 'created_at' => now()]);
        }
        $counts = fn (int $userId) => [
            'ecommerce_user_grades' => UserGrade::where('user_id', $userId)->count(),
            'ecommerce_user_grade_histories' => UserGradeHistory::where('user_id', $userId)->count(),
            'ecommerce_user_grade_rewards' => UserGradeReward::where('user_id', $userId)->count(),
            'ecommerce_time_sale_subscriptions' => TimeSaleSubscription::where('user_id', $userId)->count(),
        ];
        $this->assertSame(array_fill_keys(array_keys($counts($user->id)), 1), $counts($user->id), '삭제 전 4표 모두 행이 있다');

        app(UserMileageCleanupListener::class)->handleUserDelete($user);

        $this->assertSame(array_fill_keys(array_keys($counts($user->id)), 0), $counts($user->id), '삭제 뒤 4표 모두 0');
        $this->assertSame(array_fill_keys(array_keys($counts($other->id)), 1), $counts($other->id), '다른 회원 행은 그대로');
    }
}
