<?php

namespace Tests\Feature\Seo;

use App\Extension\HookManager;
use App\Listeners\SeoProfileVisibilityCacheListener;
use App\Models\User;
use App\Seo\Contracts\SeoCacheManagerInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

/**
 * 회원이 프로필 공개 여부를 바꾸면 그 회원의 공개 프로필과 작성 글 모아보기 SEO 캐시를 지운다 (7.2.2).
 */
class ProfileVisibilitySeoInvalidationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 액션이 오면 `/users/{uuid}`, 쿼리 변종, `/users/{uuid}/…` 세 패턴으로 지운다. 다른 회원의 캐시는 건드리지 않는다.
     *
     * @scenario case=seo_invalidation
     *
     * @effects public_profile_seo_cache_invalidated
     *
     * @return void 반환값 없음
     */
    public function test_visibility_change_invalidates_profile_urls(): void
    {
        $user = User::factory()->create();

        $manager = Mockery::mock(SeoCacheManagerInterface::class);
        $manager->shouldReceive('invalidateByUrl')->once()->with('/users/'.$user->uuid)->andReturn(1);
        $manager->shouldReceive('invalidateByUrl')->once()->with('/users/'.$user->uuid.'?*')->andReturn(0);
        $manager->shouldReceive('invalidateByUrl')->once()->with('/users/'.$user->uuid.'/*')->andReturn(2);
        $this->app->instance(SeoCacheManagerInterface::class, $manager);

        // 코어 리스너 자동 등록으로 이미 체인에 걸려 있다 — 실제 훅 체인으로 발화한다.
        $this->assertArrayHasKey('core.user.profile_visibility_changed', SeoProfileVisibilityCacheListener::getSubscribedHooks());

        HookManager::doAction('core.user.profile_visibility_changed', $user, false);

    }
}
