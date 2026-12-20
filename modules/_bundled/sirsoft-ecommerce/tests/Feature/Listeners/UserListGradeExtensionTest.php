<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Listeners;

use App\Extension\HookListenerRegistrar;
use App\Models\User;
use Illuminate\Support\Str;
use Modules\Sirsoft\Ecommerce\Listeners\UserGradeInfoListener;
use Modules\Sirsoft\Ecommerce\Listeners\UserListGradeColumnListener;
use Modules\Sirsoft\Ecommerce\Listeners\UserListGradeFilterListener;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 코어 회원 목록 등급 열·필터와 회원 상세 등급 요약.
 */
class UserListGradeExtensionTest extends ModuleTestCase
{
    private string $marker;

    private MemberGrade $signup;

    private MemberGrade $gold;

    /**
     * 리스너 등록과 등급 두 개.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        HookListenerRegistrar::register(UserListGradeColumnListener::class, 'sirsoft-ecommerce');
        HookListenerRegistrar::register(UserListGradeFilterListener::class, 'sirsoft-ecommerce');
        HookListenerRegistrar::register(UserGradeInfoListener::class, 'sirsoft-ecommerce');
        $this->marker = '@grd'.Str::lower(Str::random(8)).'.test';
        $this->signup = MemberGrade::query()->where('is_signup_default', true)->first()
            ?? MemberGrade::create(['name' => ['ko' => '일반'], 'rank' => (int) MemberGrade::max('rank') + 1, 'is_signup_default' => true]);
        $this->gold = MemberGrade::create(['name' => ['ko' => '골드'], 'rank' => (int) MemberGrade::max('rank') + 1, 'badge_color' => '#d4a017']);
    }

    /**
     * 표식 이메일 회원.
     *
     * @return User 회원
     */
    private function member(): User
    {
        return User::factory()->create(['email' => Str::lower(Str::random(6)).$this->marker]);
    }

    /**
     * 코어 회원 목록에 등급 열(행 없는 회원은 가입 등급)과 등급 필터가 붙고, 회원 상세에 등급 요약이 실리는지 확인한다.
     *
     * @scenario case=column_filter_and_detail
     *
     * @effects column_filter_and_detail
     *
     * @return void 반환값 없음
     */
    public function test_column_filter_and_detail(): void
    {
        $plain = $this->member();
        $gold = $this->member();
        UserGrade::create(['user_id' => $gold->id, 'grade_id' => $this->gold->id, 'assigned_at' => now()]);
        $admin = $this->createAdminUser(['core.users.read', 'sirsoft-ecommerce.member-grade-assignments.read']);
        $query = fn (array $ext) => '/api/admin/users?'.http_build_query(['filters' => [['field' => 'email', 'value' => $this->marker]], 'per_page' => 100, 'ext_filters' => $ext]);

        $rows = collect($this->actingAs($admin)->getJson($query([]))->assertOk()->json('data.data'))->keyBy('uuid');
        $this->assertSame('골드', $rows[$gold->uuid]['ecommerce_grade']['name']);
        $this->assertSame($this->signup->id, $rows[$plain->uuid]['ecommerce_grade']['id'], '행 없는 회원은 가입 등급');

        $onlyGold = collect($this->actingAs($admin)->getJson($query(['sirsoft-ecommerce.grade_ids='.$this->gold->id]))->assertOk()->json('data.data'))->pluck('uuid')->all();
        $this->assertSame([$gold->uuid], $onlyGold);
        $onlySignup = collect($this->actingAs($admin)->getJson($query(['sirsoft-ecommerce.grade_ids='.$this->signup->id]))->assertOk()->json('data.data'))->pluck('uuid')->all();
        $this->assertSame([$plain->uuid], $onlySignup);

        $detail = $this->actingAs($admin)->getJson('/api/admin/users/'.$gold->uuid)->assertOk()->json('data');
        $this->assertSame('골드', $detail['ecommerce_member_grade']['name']);
    }

    /**
     * 회원 목록 등급 필터의 「고정만」(V4, `grade_locked=1`)이 지금 등급이 고정된 회원만 남기고(기한 지난 고정 제외), 등급 칩과 함께 쓰면 둘 다 맞는 회원만 남는지 확인한다.
     *
     * @scenario case=locked_only_filter
     *
     * @effects locked_only_filter
     *
     * @return void 반환값 없음
     */
    public function test_locked_only_filter(): void
    {
        $lockedGold = $this->member();
        $lockedSignup = $this->member();
        $expired = $this->member();
        $free = $this->member();
        UserGrade::create(['user_id' => $lockedGold->id, 'grade_id' => $this->gold->id, 'assigned_at' => now(), 'locked' => true, 'locked_until' => null]);
        UserGrade::create(['user_id' => $lockedSignup->id, 'grade_id' => $this->signup->id, 'assigned_at' => now(), 'locked' => true, 'locked_until' => now()->addMonth()->toDateString()]);
        UserGrade::create(['user_id' => $expired->id, 'grade_id' => $this->gold->id, 'assigned_at' => now(), 'locked' => true, 'locked_until' => now()->subMonth()->toDateString()]);
        UserGrade::create(['user_id' => $free->id, 'grade_id' => $this->gold->id, 'assigned_at' => now(), 'locked' => false]);
        $admin = $this->createAdminUser(['core.users.read', 'sirsoft-ecommerce.member-grade-assignments.read']);
        $query = fn (array $ext) => '/api/admin/users?'.http_build_query(['filters' => [['field' => 'email', 'value' => $this->marker]], 'per_page' => 100, 'ext_filters' => $ext]);

        $locked = collect($this->actingAs($admin)->getJson($query(['sirsoft-ecommerce.grade_locked=1']))->assertOk()->json('data.data'))->pluck('uuid')->sort()->values()->all();
        $this->assertSame(collect([$lockedGold->uuid, $lockedSignup->uuid])->sort()->values()->all(), $locked);

        $lockedAndGold = collect($this->actingAs($admin)->getJson($query(['sirsoft-ecommerce.grade_ids='.$this->gold->id, 'sirsoft-ecommerce.grade_locked=1']))->assertOk()->json('data.data'))->pluck('uuid')->all();
        $this->assertSame([$lockedGold->uuid], $lockedAndGold);

        $this->actingAs($admin)->getJson($query(['sirsoft-ecommerce.grade_locked=yes']))->assertStatus(422);
    }

    /**
     * 등급 조회 권한이 없는 관리자에게는 회원 목록에 등급 열이 붙지 않는지 확인한다.
     *
     * @scenario case=without_permission_nothing_is_added
     *
     * @effects without_permission_nothing_is_added
     *
     * @return void 반환값 없음
     */
    public function test_without_permission_nothing_is_added(): void
    {
        $this->member();
        $admin = $this->createAdminUser(['core.users.read']);
        $rows = $this->actingAs($admin)->getJson('/api/admin/users?'.http_build_query(['filters' => [['field' => 'email', 'value' => $this->marker]]]))->assertOk()->json('data.data');

        $this->assertArrayNotHasKey('ecommerce_grade', $rows[0]);
    }
}
