<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Review;

use App\Extension\Helpers\NotificationSyncHelper;
use App\Listeners\NotificationHookListener;
use App\Models\ActivityLog;
use App\Seo\Contracts\SeoCacheManagerInterface;
use App\Services\NotificationDefinitionService;
use Illuminate\Support\Facades\DB;
use Mockery;
use Modules\Sirsoft\Ecommerce\Enums\ReviewStatus;
use Modules\Sirsoft\Ecommerce\Listeners\EcommerceAdminActivityLogListener;
use Modules\Sirsoft\Ecommerce\Listeners\EcommerceNotificationDataListener;
use Modules\Sirsoft\Ecommerce\Listeners\SeoProductCacheListener;
use Modules\Sirsoft\Ecommerce\Models\ProductReview;
use Modules\Sirsoft\Ecommerce\Module;

/**
 * 후기 상태가 바뀐 뒤 따라오는 일 — 활동 로그, 작성자 알림, 상품 상세의 검색봇 캐시
 */
class ReviewStatusSideEffectsTest extends ReviewApprovalTestCase
{
    /**
     * 모의 객체를 정리합니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        try {
            Mockery::close();
        } finally {
            parent::tearDown();
        }
    }

    /**
     * 알림 데이터를 뽑습니다.
     *
     * @param  string  $type  알림 종류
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
     * 승인·반려·그 밖의 전환이 저마다 다른 활동 로그로 남고 문구가 번역된다.
     *
     * @scenario step=side_effect
     *
     * @effects review_moderation_logged
     *
     * @return void 반환값 없음
     */
    public function test_activity_log_distinguishes_actions(): void
    {
        $listener = app(EcommerceAdminActivityLogListener::class);
        $review = $this->review(ReviewStatus::REJECTED);

        foreach ([['pending', 'visible', 'approve'], ['pending', 'rejected', 'reject'], ['visible', 'hidden', 'status_change'], ['hidden', 'visible', 'status_change']] as [$old, $new, $action]) {
            $listener->handleReviewAfterStatusChange($review, $old, $new, ['source' => 'admin']);

            $log = ActivityLog::query()->latest('id')->first();
            $this->assertSame('product_review.'.$action, $log->action);
            $this->assertSame([$old, $new], [$log->properties['old_status'], $log->properties['new_status']]);
            $this->assertNotSame($log->description_key, __($log->description_key));
            $this->assertNotSame($log->action, $log->action_label, '동작 이름이 코드 그대로 보인다');
        }
    }

    /**
     * 승인 알림은 승인 대기 → 노출만, 반려 알림은 반려만 나간다. 숨김 전환과 회원이 없는 후기에는 나가지 않는다.
     *
     * @scenario step=side_effect
     *
     * @effects author_notified_on_approve_and_reject_only, reject_reason_in_notification, no_notification_without_member
     *
     * @return void 반환값 없음
     */
    public function test_author_is_notified_only_on_approve_and_reject(): void
    {
        $review = $this->review(ReviewStatus::REJECTED);
        $sent = function (string $type, string $old, string $new) use ($review): bool {
            $result = $this->extract($type, [$review, $old, $new, []]);
            // 보내지 않을 때는 중단 신호가 있어야 한다 — 없으면 받는 사람을 역할로 바꾼 상점에 빈 알림이 가고 발송 이력에 건너뜀이 쌓인다
            $this->assertSame($result['data'] === [], ! empty($result['context']['skip']), "{$type}: {$old} → {$new}");

            return $result['data'] !== [];
        };

        $this->assertTrue($sent('review_approved', 'pending', 'visible'));
        $this->assertFalse($sent('review_approved', 'hidden', 'visible'));
        $this->assertFalse($sent('review_approved', 'rejected', 'visible'));
        $this->assertFalse($sent('review_approved', 'pending', 'rejected'));
        $this->assertTrue($sent('review_rejected', 'pending', 'rejected'));
        $this->assertTrue($sent('review_rejected', 'visible', 'rejected'));
        $this->assertFalse($sent('review_rejected', 'visible', 'hidden'));
        $this->assertFalse($sent('review_rejected', 'visible', 'pending'));

        $result = $this->extract('review_rejected', [$review, 'pending', 'rejected', []]);
        $this->assertSame('상품과 관계없는 내용입니다.', $result['data']['reject_reason']);
        $this->assertSame($review->user_id, $result['context']['related_users']['author']->id);

        $imported = ProductReview::factory()->create(['user_id' => null, 'author_name' => '장*맨']);
        $result = $this->extract('review_rejected', [$imported, 'visible', 'rejected', []]);
        $this->assertSame([[], true], [$result['data'], $result['context']['skip'] ?? false]);
    }

    /**
     * 관리자 화면의 승인·반려 요청이 훅을 거쳐 실제로 두 구독자에 닿는다 — 활동 로그가 한 줄씩 남고, 작성자에게 알림이 저장된다.
     * 위 두 시험은 구독 메서드를 직접 부르므로, 훅 이름이나 구독 등록이 어긋나도 초록이다.
     *
     * @scenario step=side_effect
     *
     * @effects review_status_hook_reaches_log_and_author_notification
     *
     * @return void 반환값 없음
     */
    public function test_admin_moderation_reaches_activity_log_and_author_notification(): void
    {
        $helper = app(NotificationSyncHelper::class);
        foreach (['review_approved', 'review_rejected'] as $type) {
            $data = collect((new Module)->getNotificationDefinitions())->firstWhere('type', $type)
                + ['extension_type' => 'module', 'extension_identifier' => 'sirsoft-ecommerce'];
            $definition = $helper->syncDefinition($data);
            foreach ($data['templates'] as $template) {
                $helper->syncTemplate($definition->id, $template);
            }
        }
        app(NotificationDefinitionService::class)->invalidateAllCache();
        app(NotificationHookListener::class)->registerDynamicHooks();

        $admin = $this->createAdminUser(['sirsoft-ecommerce.reviews.read', 'sirsoft-ecommerce.reviews.update']);
        $approved = $this->review(ReviewStatus::PENDING);
        $rejected = $this->review(ReviewStatus::PENDING);

        $this->actingAs($admin, 'sanctum')->patchJson(self::ADMIN_API."/{$approved->id}/status", ['status' => 'visible'])->assertOk();
        $this->actingAs($admin, 'sanctum')->patchJson(self::ADMIN_API."/{$rejected->id}/status", ['status' => 'rejected', 'reject_reason' => '광고 글입니다.'])->assertOk();

        foreach ([[$approved, 'product_review.approve', 'review_approved'], [$rejected, 'product_review.reject', 'review_rejected']] as [$review, $action, $type]) {
            $this->assertSame(1, ActivityLog::query()->where('action', $action)->where('loggable_id', $review->id)->count(), $action);
            $stored = DB::table('notifications')->where('notifiable_id', $review->user_id)->pluck('data')->implode("\n");
            $this->assertStringContainsString($type, $stored, "{$type}: 작성자 알림이 저장되지 않았다");
        }
        $this->assertSame(0, DB::table('notifications')->where('notifiable_id', $approved->user_id)->where('data', 'like', '%review_rejected%')->count());
    }

    /**
     * 반려 안내는 세 언어의 메일과 마이페이지 모두 작성 기간 안에서만 다시 쓸 수 있다고 알린다 — 기간이 지난 뒤 지우면 다시 쓰지 못한다.
     *
     * @scenario step=side_effect
     *
     * @effects reject_guide_states_write_deadline
     *
     * @return void 반환값 없음
     */
    public function test_reject_guide_states_write_deadline(): void
    {
        $packs = base_path('lang-packs/_bundled');
        $definition = collect((new Module)->getNotificationDefinitions())->firstWhere('type', 'review_rejected');
        $mail = collect($definition['templates'])->firstWhere('channel', 'mail')['body'];
        $mail['ja'] = json_decode(file_get_contents($packs.'/g7-module-sirsoft-ecommerce-ja/seed/notifications.json'), true)['review_rejected']['templates']['mail']['body'];
        $guide = fn (string $path): string => json_decode(file_get_contents($path), true)['reviews']['rejected_guide'];
        $basic = base_path('templates/_bundled/sirsoft-basic/lang/partial');
        $screen = [
            'ko' => $guide($basic.'/ko/mypage.json'), 'en' => $guide($basic.'/en/mypage.json'),
            'ja' => $guide($packs.'/g7-template-sirsoft-basic-ja/frontend/partial/mypage.json'),
        ];

        foreach (['ko' => '작성 기간 안이면', 'en' => 'within the review period', 'ja' => '作成期間内であれば'] as $locale => $condition) {
            $this->assertStringContainsString($condition, $mail[$locale], "메일 {$locale}");
            $this->assertStringContainsString($condition, $screen[$locale], "마이페이지 {$locale}");
        }
    }

    /**
     * 노출로 들어오거나 나갈 때만 그 상품의 검색봇 캐시를 비운다.
     *
     * @scenario step=side_effect
     *
     * @effects product_detail_bot_cache_flushed_when_visibility_changes
     *
     * @return void 반환값 없음
     */
    public function test_bot_cache_is_flushed_when_visibility_changes(): void
    {
        $review = $this->review(ReviewStatus::VISIBLE);
        $urls = [];
        $cache = Mockery::mock(SeoCacheManagerInterface::class);
        $cache->allows('invalidateByLayout')->andReturn(0);
        $cache->allows('invalidateByUrl')->andReturnUsing(function (string $url) use (&$urls): int {
            $urls[] = $url;

            return 1;
        });
        $this->app->instance(SeoCacheManagerInterface::class, $cache);
        $listener = new SeoProductCacheListener;

        $this->assertTrue(SeoProductCacheListener::getSubscribedHooks()['sirsoft-ecommerce.review.after_status_change']['sync']);

        $listener->onReviewStatusChange($review, 'hidden', 'rejected', []);
        $this->assertSame([], $urls);

        $listener->onReviewStatusChange($review, 'pending', 'visible', []);
        $this->assertContains("*/products/{$review->product_id}", $urls);
        $this->assertContains("*/products/{$review->product->product_code}", $urls);
    }
}
