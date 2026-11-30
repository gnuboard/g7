<?php

namespace App\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use App\Models\User;
use App\Seo\Contracts\SeoCacheManagerInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 회원이 프로필 공개 여부를 바꾸면 그 회원의 공개 프로필 SEO 캐시를 지우는 리스너 (7.2.2).
 *
 * 공개 프로필 화면(`/users/{uuid}`)과 작성 글 모아보기(`/users/{uuid}/posts`)는 검색 엔진용으로 미리 그려 둔다.
 * 회원이 비공개로 바꾼 뒤에도 캐시에 소개와 공개 항목이 남으면 봇이 계속 받는다. 그래서 액션
 * `core.user.profile_visibility_changed` 를 받아 두 화면(쿼리 변종 포함)의 캐시를 지운다.
 *
 * 무효화는 저장한 요청 안에서 한다(sync). 트랜잭션 안에서 발화하면 커밋 뒤에 지운다.
 */
class SeoProfileVisibilityCacheListener implements HookListenerInterface
{
    /**
     * 구독할 훅 목록 반환
     *
     * @return array 훅 이름 → 메서드/우선순위 매핑
     */
    public static function getSubscribedHooks(): array
    {
        return [
            'core.user.profile_visibility_changed' => [
                'method' => 'onProfileVisibilityChanged',
                'priority' => 20,
                'sync' => true,
            ],
        ];
    }

    /**
     * 기본 훅 핸들러 (HookListenerInterface 필수 메서드)
     *
     * @param  mixed  ...$args  훅 인자
     * @return void 반환값 없음
     */
    public function handle(...$args): void
    {
        // 개별 메서드에서 처리
    }

    /**
     * 그 회원의 공개 프로필과 작성 글 모아보기 캐시를 지웁니다.
     *
     * @param  mixed  ...$args  훅 인자 (첫 번째: 회원, 두 번째: 공개 여부)
     * @return void 반환값 없음
     */
    public function onProfileVisibilityChanged(...$args): void
    {
        $user = $args[0] ?? null;
        if (! $user instanceof User || ! is_string($user->uuid) || $user->uuid === '') {
            return;
        }

        $uuid = $user->uuid;

        DB::afterCommit(function () use ($uuid) {
            try {
                $manager = app(SeoCacheManagerInterface::class);
                // `/users/{uuid}`, 쿼리 변종 `/users/{uuid}?…`, 작성 글 `/users/{uuid}/posts…` 를 함께 지운다.
                $count = $manager->invalidateByUrl('/users/'.$uuid)
                    + $manager->invalidateByUrl('/users/'.$uuid.'?*')
                    + $manager->invalidateByUrl('/users/'.$uuid.'/*');

                Log::debug('[SEO] Public profile cache invalidated on profile visibility change', ['count' => $count]);
            } catch (\Throwable $e) {
                Log::warning('[SEO] Public profile cache invalidation on profile visibility change failed', [
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }
}
