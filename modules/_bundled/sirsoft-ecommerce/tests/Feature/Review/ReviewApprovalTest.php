<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Review;

use Modules\Sirsoft\Ecommerce\Enums\ReviewStatus;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Services\ProductReviewService;

/**
 * 「관리자 승인 뒤 노출」 — 작성 상태와 관리자의 승인·반려·숨김
 */
class ReviewApprovalTest extends ReviewApprovalTestCase
{
    /**
     * 설정을 바꾸지 않은 상점은 종전처럼 쓰자마자 노출된다.
     *
     * @scenario step=write
     *
     * @effects review_visible_immediately_by_default
     *
     * @return void 반환값 없음
     */
    public function test_review_is_visible_immediately_when_approval_is_off(): void
    {
        $this->assertSame(ReviewStatus::VISIBLE, $this->write($this->createUser())->status);
    }

    /**
     * 켜면 새 후기만 승인 대기가 되고, 켜기 전 후기는 그대로다. 끄면 남은 승인 대기는 자동 승인되지 않는다.
     *
     * @scenario step=write
     *
     * @effects review_pending_when_approval_on, existing_reviews_untouched_by_switch, pending_stays_after_switch_off
     *
     * @return void 반환값 없음
     */
    public function test_switch_affects_only_new_reviews(): void
    {
        $before = $this->write($this->createUser());

        $this->requireApproval();
        $pending = $this->write($this->createUser());
        $this->assertSame(ReviewStatus::PENDING, $pending->fresh()->status);
        $this->assertSame(ReviewStatus::VISIBLE, $before->fresh()->status);

        $this->requireApproval(false);
        $this->assertSame(ReviewStatus::PENDING, $pending->fresh()->status);
        $this->assertSame(ReviewStatus::VISIBLE, $this->write($this->createUser())->status);
    }

    /**
     * 작성 응답이 상태를 실어 화면이 안내 문구를 고를 수 있다.
     *
     * @scenario step=write
     *
     * @effects create_response_carries_status
     *
     * @return void 반환값 없음
     */
    public function test_create_response_carries_pending_status(): void
    {
        $this->requireApproval();
        $user = $this->createUser();
        $option = $this->confirmedOption($user);

        $this->actingAs($user, 'sanctum')->postJson(self::USER_API, [
            'product_id' => $option->product_id,
            'order_option_id' => $option->id,
            'rating' => 5,
            'content' => '받아 보니 마음에 들어서 다시 주문했습니다.',
        ])->assertCreated()->assertJsonPath('data.status', 'pending');
    }

    /**
     * 다른 쇼핑몰에서 옮긴 후기는 승인 설정의 영향을 받지 않는다.
     *
     * @scenario step=write
     *
     * @effects imported_review_not_affected
     *
     * @return void 반환값 없음
     */
    public function test_imported_review_is_not_held(): void
    {
        $this->requireApproval();

        $review = app(ProductReviewService::class)->createImported(Product::factory()->onSale()->create()->id, [
            'rating' => 4,
            'content' => '배송이 빨라서 좋았어요.',
            'author_name' => '장*맨',
            'created_at' => '2023-05-10 14:22:00',
        ]);

        $this->assertSame(ReviewStatus::VISIBLE, $review->status);
    }

    /**
     * 승인 → 반려(사유) → 다시 노출. 사유는 반려일 때만 남고, 훅은 실제로 바뀐 때만 한 번씩 난다.
     *
     * @scenario step=moderate
     *
     * @effects admin_approves_review, reject_reason_kept_only_while_rejected, status_change_hook_fires_once_per_change
     *
     * @return void 반환값 없음
     */
    public function test_admin_approves_rejects_and_restores(): void
    {
        $this->spyStatusChanges();
        $admin = $this->createAdminUser(['sirsoft-ecommerce.reviews.read', 'sirsoft-ecommerce.reviews.update']);
        $review = $this->review(ReviewStatus::PENDING);
        $url = self::ADMIN_API."/{$review->id}/status";

        $this->actingAs($admin, 'sanctum')->patchJson($url, ['status' => 'visible'])
            ->assertOk()->assertJsonPath('data.status', 'visible');
        $this->assertNotNull($review->fresh()->moderated_at);

        $this->actingAs($admin, 'sanctum')->patchJson($url, ['status' => 'rejected', 'reject_reason' => '  광고 글입니다.  '])
            ->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.reject_reason', '광고 글입니다.');
        // 같은 상태로 다시 저장하면 사유만 바뀌고 훅은 나지 않는다
        $this->actingAs($admin, 'sanctum')->patchJson($url, ['status' => 'rejected', 'reject_reason' => '욕설이 있습니다.'])->assertOk();
        $this->assertSame('욕설이 있습니다.', $review->fresh()->reject_reason);

        $this->actingAs($admin, 'sanctum')->patchJson($url, ['status' => 'visible', 'reject_reason' => '남지 않아야 할 글'])->assertOk();
        $this->assertNull($review->fresh()->reject_reason);

        $this->assertSame([
            [$review->id, 'pending', 'visible', ['source' => 'admin']],
            [$review->id, 'visible', 'rejected', ['source' => 'admin']],
            [$review->id, 'rejected', 'visible', ['source' => 'admin']],
        ], $this->statusChanges);
    }

    /**
     * 승인 대기로 되돌리는 요청과 500자를 넘는 사유는 거절되고, 권한이 없으면 403 이다.
     *
     * @scenario step=moderate
     *
     * @effects admin_cannot_assign_pending, reject_reason_length_limited, moderation_requires_review_update_permission
     *
     * @return void 반환값 없음
     */
    public function test_invalid_moderation_requests_are_rejected(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.reviews.read', 'sirsoft-ecommerce.reviews.update']);
        $review = $this->review(ReviewStatus::VISIBLE);
        $url = self::ADMIN_API."/{$review->id}/status";

        $this->actingAs($admin, 'sanctum')->patchJson($url, ['status' => 'pending'])->assertStatus(422)->assertJsonValidationErrors(['status']);
        $this->actingAs($admin, 'sanctum')->postJson(self::ADMIN_API.'/bulk', ['ids' => [$review->id], 'action' => 'change_status', 'status' => 'pending'])
            ->assertStatus(422)->assertJsonValidationErrors(['status']);
        $this->actingAs($admin, 'sanctum')->patchJson($url, ['status' => 'rejected', 'reject_reason' => str_repeat('가', 501)])
            ->assertStatus(422)->assertJsonValidationErrors(['reject_reason']);

        $reader = $this->createAdminUser(['sirsoft-ecommerce.reviews.read']);
        $this->actingAs($reader, 'sanctum')->patchJson($url, ['status' => 'hidden'])->assertStatus(403);
        $this->assertSame(ReviewStatus::VISIBLE, $review->fresh()->status);
    }

    /**
     * 일괄 승인·반려는 바뀐 건마다 훅을 내고, 목록 응답은 필터와 관계없는 승인 대기 건수를 싣는다.
     *
     * @scenario step=bulk
     *
     * @effects bulk_moderation_updates_all, bulk_hook_fires_per_changed_review, list_meta_carries_pending_count
     *
     * @return void 반환값 없음
     */
    public function test_bulk_moderation_and_pending_count(): void
    {
        $this->spyStatusChanges();
        $admin = $this->createAdminUser(['sirsoft-ecommerce.reviews.read', 'sirsoft-ecommerce.reviews.update']);
        $a = $this->review(ReviewStatus::PENDING);
        $b = $this->review(ReviewStatus::PENDING);
        $already = $this->review(ReviewStatus::VISIBLE);

        $this->actingAs($admin, 'sanctum')->getJson(self::ADMIN_API.'?status=visible')
            ->assertOk()->assertJsonPath('data.meta.pending_count', 2)->assertJsonPath('data.meta.total', 1);

        $this->actingAs($admin, 'sanctum')->postJson(self::ADMIN_API.'/bulk', [
            'ids' => [$a->id, $b->id, $already->id], 'action' => 'change_status', 'status' => 'visible',
        ])->assertOk();

        $this->assertEqualsCanonicalizing([$a->id, $b->id], array_column($this->statusChanges, 0));
        $this->actingAs($admin, 'sanctum')->getJson(self::ADMIN_API.'?status=pending')
            ->assertOk()->assertJsonPath('data.meta.pending_count', 0)->assertJsonPath('data.meta.total', 0);

        $this->actingAs($admin, 'sanctum')->postJson(self::ADMIN_API.'/bulk', [
            'ids' => [$a->id, $b->id], 'action' => 'change_status', 'status' => 'rejected', 'reject_reason' => '도배입니다.',
        ])->assertOk();
        $this->assertSame(['도배입니다.', '도배입니다.'], [$a->fresh()->reject_reason, $b->fresh()->reject_reason]);
    }

    /**
     * 이미 반려된 후기를 사유 없이 다시 반려(한 건·일괄)해도 앞 사유가 남는다. 함께 고른 새 반려 건은 사유 없이 반려되고, 새 사유를 주면 바뀐다.
     *
     * @scenario step=bulk
     *
     * @effects rerejecting_without_reason_keeps_previous_reason
     *
     * @return void 반환값 없음
     */
    public function test_rerejecting_without_reason_keeps_previous_reason(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.reviews.read', 'sirsoft-ecommerce.reviews.update']);
        $rejected = $this->review(ReviewStatus::REJECTED);
        $pending = $this->review(ReviewStatus::PENDING);
        $previous = $rejected->reject_reason;
        $this->assertNotEmpty($previous);

        $this->actingAs($admin, 'sanctum')->postJson(self::ADMIN_API.'/bulk', [
            'ids' => [$rejected->id, $pending->id], 'action' => 'change_status', 'status' => 'rejected',
        ])->assertOk();
        $this->assertSame([$previous, 'rejected'], [$rejected->fresh()->reject_reason, $rejected->fresh()->status->value]);
        $this->assertSame([null, 'rejected'], [$pending->fresh()->reject_reason, $pending->fresh()->status->value]);

        $this->actingAs($admin, 'sanctum')->patchJson(self::ADMIN_API."/{$rejected->id}/status", ['status' => 'rejected', 'reject_reason' => '  '])->assertOk();
        $this->assertSame($previous, $rejected->fresh()->reject_reason);

        $this->actingAs($admin, 'sanctum')->patchJson(self::ADMIN_API."/{$rejected->id}/status", ['status' => 'rejected', 'reject_reason' => '새 사유'])->assertOk();
        $this->assertSame('새 사유', $rejected->fresh()->reject_reason);
        $this->actingAs($admin, 'sanctum')->patchJson(self::ADMIN_API."/{$rejected->id}/status", ['status' => 'visible'])->assertOk();
        $this->assertNull($rejected->fresh()->reject_reason, '다른 상태로 바꾸면 사유가 비워진다');
    }

    /**
     * 대시보드의 「승인 대기 N건」은 후기 조회 권한이 있는 관리자에게만 실제 건수다. 권한이 없으면 0(링크 없음).
     *
     * @scenario step=bulk
     *
     * @effects dashboard_pending_count_requires_review_permission
     *
     * @return void 반환값 없음
     */
    public function test_dashboard_pending_count_follows_review_permission(): void
    {
        $this->review(ReviewStatus::PENDING);
        $this->review(ReviewStatus::PENDING);
        $this->review(ReviewStatus::VISIBLE);
        $url = '/api/modules/sirsoft-ecommerce/admin/dashboard/overview';

        $reader = $this->createAdminUser(['sirsoft-ecommerce.dashboard.view', 'sirsoft-ecommerce.reviews.read']);
        $this->actingAs($reader, 'sanctum')->getJson($url)->assertOk()->assertJsonPath('data.pending_reviews', 2);

        $other = $this->createAdminUser(['sirsoft-ecommerce.dashboard.view']);
        $this->actingAs($other, 'sanctum')->getJson($url)->assertOk()->assertJsonPath('data.pending_reviews', 0);
    }

    /**
     * 일본어에서 후기 반려를 부르는 말은 상태 배지·필터·단추·알림·마이페이지가 모두 같다.
     *
     * @scenario step=moderate
     *
     * @effects japanese_reject_wording_is_one_word
     *
     * @return void 반환값 없음
     */
    public function test_japanese_reject_wording_is_one_word(): void
    {
        $packs = base_path('lang-packs/_bundled');
        $module = $packs.'/g7-module-sirsoft-ecommerce-ja';
        $screen = json_decode(file_get_contents($module.'/frontend/partial/admin/product_review.json'), true);
        $mypage = json_decode(file_get_contents($packs.'/g7-template-sirsoft-basic-ja/frontend/partial/mypage.json'), true);
        $notifications = json_decode(file_get_contents($module.'/seed/notifications.json'), true);
        $rejected = json_encode($notifications['review_rejected'] ?? array_values(array_filter($notifications, fn ($entry) => str_contains(json_encode($entry, JSON_UNESCAPED_UNICODE), 'レビュー却下'))), JSON_UNESCAPED_UNICODE);

        $this->assertSame('却下', (require $module.'/backend/ja/enums.php')['review_status']['rejected']);
        $this->assertStringContainsString('却下', json_encode($screen, JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString('却下', json_encode($mypage, JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString('レビュー却下', $rejected);
        foreach (['screen' => $screen, 'mypage' => $mypage, 'mail' => $rejected, 'log' => (require $module.'/backend/ja/activity_log.php')] as $surface => $texts) {
            $this->assertStringNotContainsString('差し戻', is_string($texts) ? $texts : json_encode($texts, JSON_UNESCAPED_UNICODE), $surface);
        }
    }
}
