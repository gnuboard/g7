<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Review;

use App\Contracts\Extension\StorageInterface;
use Illuminate\Http\UploadedFile;
use Mockery;
use Modules\Sirsoft\Ecommerce\Enums\ReviewStatus;
use Modules\Sirsoft\Ecommerce\Models\ProductReview;
use Modules\Sirsoft\Ecommerce\Models\ProductReviewImage;
use Modules\Sirsoft\Ecommerce\Services\ProductReviewImageService;

/**
 * 승인된 후기에 사진을 더하면 다시 승인을 받는다 — 확인하지 않은 사진이 바로 보이지 않게 한다
 */
class ReviewImageReapprovalTest extends ReviewApprovalTestCase
{
    /**
     * 파일을 실제로 쓰지 않는 저장소를 끼웁니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $storage = Mockery::mock(StorageInterface::class);
        $storage->allows('put')->andReturn(true);
        $storage->allows('exists')->andReturn(false);
        $storage->allows('getDisk')->andReturn('local');
        $this->app->when(ProductReviewImageService::class)->needs(StorageInterface::class)->give(fn () => $storage);
        $this->spyStatusChanges();
    }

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
     * 후기에 사진을 올립니다.
     *
     * @param  ProductReview  $review  후기
     * @return ProductReviewImage 올린 사진
     */
    private function attach(ProductReview $review): ProductReviewImage
    {
        return app(ProductReviewImageService::class)->upload(UploadedFile::fake()->image('photo.jpg', 40, 30), $review);
    }

    /**
     * 켜진 상점의 노출 후기는 사진이 더해지면 승인 대기로 돌아가고, 사진을 빼는 것은 상태를 바꾸지 않는다.
     *
     * @scenario step=photo
     *
     * @effects photo_added_to_approved_review_requires_approval_again, photo_removed_keeps_status
     *
     * @return void 반환값 없음
     */
    public function test_photo_added_to_visible_review_needs_approval_again(): void
    {
        $this->requireApproval();
        $review = $this->review(ReviewStatus::VISIBLE);

        $image = $this->attach($review);
        $this->assertSame(ReviewStatus::PENDING, $review->fresh()->status);
        $this->assertSame([[$review->id, 'visible', 'pending', ['source' => 'photo_added']]], $this->statusChanges);

        $review->refresh()->update(['status' => ReviewStatus::VISIBLE->value]);
        app(ProductReviewImageService::class)->delete($image);
        $this->assertSame(ReviewStatus::VISIBLE, $review->fresh()->status);
    }

    /**
     * 꺼진 상점과, 켜졌어도 노출 중이 아닌 후기는 사진을 더해도 상태가 그대로다.
     *
     * @scenario step=photo
     *
     * @effects photo_added_keeps_status_when_off_or_not_visible
     *
     * @return void 반환값 없음
     */
    public function test_photo_keeps_status_when_off_or_not_visible(): void
    {
        $visible = $this->review(ReviewStatus::VISIBLE);
        $this->attach($visible);
        $this->assertSame(ReviewStatus::VISIBLE, $visible->fresh()->status);

        $this->requireApproval();
        foreach ([ReviewStatus::HIDDEN, ReviewStatus::PENDING, ReviewStatus::REJECTED] as $status) {
            $review = $this->review($status);
            $this->attach($review);
            $this->assertSame($status, $review->fresh()->status);
        }
        $this->assertSame([], $this->statusChanges);
    }

    /**
     * 판정은 요청이 처음 읽은 후기가 아니라 지금 DB 의 상태로 한다 — 사진을 올리는 사이 관리자가 승인하면 다시 승인 대기가 되고,
     * 같은 (낡은) 후기 객체로 사진을 두 장 올려도 상태 변경 훅은 한 번만 난다.
     *
     * @scenario step=photo
     *
     * @effects photo_reapproval_reads_current_status
     *
     * @return void 반환값 없음
     */
    public function test_photo_reapproval_uses_current_status_not_stale_copy(): void
    {
        $this->requireApproval();
        $review = $this->review(ReviewStatus::PENDING);
        $stale = $review->fresh();

        // 업로드 요청이 후기를 읽은 뒤 관리자가 승인했다
        $review->update(['status' => ReviewStatus::VISIBLE->value]);
        $this->attach($stale);
        $this->assertSame(ReviewStatus::PENDING, $review->fresh()->status);

        // 같은 낡은 객체(노출로 읽힌)로 두 장 — 두 번째는 이미 승인 대기라 훅을 다시 내지 않는다
        $review->refresh()->update(['status' => ReviewStatus::VISIBLE->value]);
        $visibleCopy = $review->fresh();
        $this->statusChanges = [];
        $this->attach($visibleCopy);
        $this->attach($visibleCopy);
        $this->assertSame(ReviewStatus::PENDING, $review->fresh()->status);
        $this->assertCount(1, $this->statusChanges);
    }
}
