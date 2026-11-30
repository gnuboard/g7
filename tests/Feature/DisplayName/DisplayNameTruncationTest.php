<?php

namespace Tests\Feature\DisplayName;

use App\DisplayName\DisplayNameAreaRegistry;
use App\DisplayName\DisplayNameQuery;
use App\DisplayName\DisplayNameResolver;
use App\DisplayName\DisplayNameTruncator;
use App\Enums\UserStatus;
use App\Extension\HookManager;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 표시 이름 「최대 글자 수」 — 남에게 보이는 영역에서만 자르고, 관리자·알림·본인·검색·미리보기는 자르지 않는다 (7.2.2).
 */
class DisplayNameTruncationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 테스트가 바꾼 정적 값과 필터를 되돌린다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        DisplayNameTruncator::$useGrapheme = null;
        HookManager::clearFilter('core.display_name.filter_resolved');
        parent::tearDown();
    }

    /**
     * 최대 글자 수를 정합니다.
     *
     * @param  int  $max  최대 글자 수
     * @return void 반환값 없음
     */
    private function max(int $max): void
    {
        config(['g7_settings.core.member.display_name_max_length' => $max]);
    }

    /**
     * 계산기를 반환합니다.
     *
     * @return DisplayNameResolver 계산기
     */
    private function resolver(): DisplayNameResolver
    {
        return app(DisplayNameResolver::class);
    }

    /**
     * 0 이면 그대로, 8 이면 8 글자 뒤 말줄임표, 정확히 8 글자면 그대로다.
     *
     * @scenario case=truncate_basic
     *
     * @effects zero_keeps_name, long_name_cut_with_ellipsis, exact_length_kept
     *
     * @return void 반환값 없음
     */
    public function test_basic_truncation(): void
    {
        $long = User::factory()->create(['name' => '가나다라마바사아자차카타']);
        $exact = User::factory()->create(['name' => '가나다라마바사아']);

        $this->max(0);
        $this->assertSame('가나다라마바사아자차카타', $this->resolver()->resolve($long));

        $this->max(8);
        $this->assertSame('가나다라마바사아…', $this->resolver()->resolve($long));
        $this->assertSame('가나다라마바사아', $this->resolver()->resolve($exact));

        $this->max(1);
        $this->assertSame('가…', $this->resolver()->resolve($long));
    }

    /**
     * 이모지 묶음은 한 글자로 센다(grapheme). intl 이 없을 때는 코드 포인트로 센다.
     *
     * @scenario case=truncate_grapheme
     *
     * @effects emoji_cluster_counted_as_one, mb_fallback_without_intl
     *
     * @return void 반환값 없음
     */
    public function test_grapheme_and_mb_fallback(): void
    {
        $family = "\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}";
        $name = $family.'가나다라마바사아자';

        if (function_exists('grapheme_strlen')) {
            $this->assertSame($family.'가나다라마바사…', DisplayNameTruncator::apply($name, 8));
        }

        DisplayNameTruncator::$useGrapheme = false;
        // 코드 포인트 셈: 가족 이모지는 5 코드 포인트라 그 뒤 3 글자까지만 남는다.
        $this->assertSame($family.'가나다…', DisplayNameTruncator::apply($name, 8));
    }

    /**
     * 관리자·알림 영역과 `truncate => false` 문맥은 자르지 않는다. 비회원 이름은 자르고 탈퇴 문구는 자르지 않는다.
     *
     * @scenario case=truncate_scope
     *
     * @effects admin_and_notification_not_cut, truncate_false_not_cut, guest_name_cut, withdrawn_label_not_cut, filtered_name_cut
     *
     * @return void 반환값 없음
     */
    public function test_scope_of_truncation(): void
    {
        $this->max(2);
        $user = User::factory()->create(['name' => '가나다라마바사아자차카타']);
        $withdrawn = User::factory()->create(['name' => '탈퇴자이름길다', 'status' => UserStatus::Withdrawn->value]);

        $this->assertSame('가나다라마바사아자차카타', $this->resolver()->resolve($user, DisplayNameAreaRegistry::AREA_ADMIN));
        $this->assertSame('가나다라마바사아자차카타', $this->resolver()->resolve($user, DisplayNameAreaRegistry::AREA_NOTIFICATION));
        $this->assertSame('가나다라마바사아자차카타', $this->resolver()->resolve($user, DisplayNameAreaRegistry::AREA_SITE, ['truncate' => false]));
        $this->assertSame('비회…', $this->resolver()->resolve(null, DisplayNameAreaRegistry::AREA_SITE, ['guest_name' => '비회원가나다라마바사아']));
        $this->assertSame(__('user.withdrawn_user'), $this->resolver()->resolve($withdrawn));

        // 필터가 바꾼 이름도 마지막에 자른다.
        HookManager::addFilter('core.display_name.filter_resolved', fn ($name) => '필터가바꾼긴이름');
        $this->assertSame('필터…', $this->resolver()->resolve($user));
    }

    /**
     * 선택지 미리보기(computeAs)와 검색은 자르기 전 이름으로 한다.
     *
     * @scenario case=truncate_search
     *
     * @effects preview_not_cut, search_uses_full_name
     *
     * @return void 반환값 없음
     */
    public function test_preview_and_search_use_full_name(): void
    {
        $this->max(3);
        $user = User::factory()->create(['name' => '가나다라마바사아자차카타']);

        $this->assertSame('가나다라마바사아자차카타', $this->resolver()->computeAs($user, 'name'));

        $found = app(DisplayNameQuery::class)->constrainUsers(User::query(), '카타')->pluck('id')->all();
        $this->assertContains($user->id, $found);
    }

    /**
     * 본인과 관리자에게 나가는 회원 응답(UserResource)의 display_name 은 자르지 않는다.
     *
     * @scenario case=truncate_self
     *
     * @effects own_display_name_not_cut
     *
     * @return void 반환값 없음
     */
    public function test_own_display_name_is_not_cut(): void
    {
        $this->max(3);
        $user = User::factory()->create(['name' => '가나다라마바사아자차카타']);

        $this->withToken($user->createToken('t')->plainTextToken)->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.display_name', '가나다라마바사아자차카타');
    }
}
