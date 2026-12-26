<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Review;

use App\Enums\PermissionType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Modules\Sirsoft\Ecommerce\Enums\ReviewStatus;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Models\ProductReview;
use Modules\Sirsoft\Ecommerce\Models\ProductReviewImage;
use Modules\Sirsoft\Ecommerce\Models\ProductWishlist;
use Modules\Sirsoft\Ecommerce\Module;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductReviewRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\ProductReviewService;

/**
 * 승인 대기·반려 후기는 공개 화면 어디에도 나오지 않고, 관리자와 작성자 본인에게만 보인다
 *
 * 공개 쿼리는 「노출」만 고르므로 고치지 않았다. 새 상태 둘이 빠지는지를 표면마다 잠근다.
 */
class ReviewApprovalVisibilityTest extends ReviewApprovalTestCase
{
    private const API = '/api/modules/sirsoft-ecommerce';

    private Product $product;

    /**
     * 한 상품에 노출·숨김·승인 대기·반려 후기를 하나씩 만듭니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->product = Product::factory()->onSale()->create();
        foreach (ReviewStatus::cases() as $status) {
            $this->review($status, $this->product);
        }
    }

    /**
     * 상품을 볼 수 있는 회원을 만듭니다.
     *
     * @return User 회원
     */
    private function shopper(): User
    {
        $permission = Permission::firstOrCreate(
            ['identifier' => 'sirsoft-ecommerce.user-products.read'],
            ['name' => ['ko' => '상품 조회', 'en' => 'View Products'], 'type' => PermissionType::User],
        );
        Role::where('identifier', 'user')->first()->permissions()->syncWithoutDetaching([$permission->id]);

        return $this->createUser();
    }

    /**
     * 공개 목록·모아보기·통계·건수·옵션 필터·최근 후기가 노출 후기 1건만 센다.
     *
     * @scenario step=public
     *
     * @effects unapproved_reviews_absent_from_public_queries
     *
     * @return void 반환값 없음
     */
    public function test_public_queries_count_only_visible_reviews(): void
    {
        $reviews = app(ProductReviewRepositoryInterface::class);
        $visibleId = ProductReview::where('product_id', $this->product->id)->where('status', 'visible')->value('id');

        $this->assertSame([$visibleId], collect($reviews->findByProduct($this->product->id)->items())->pluck('id')->all());
        $this->assertSame(1, $reviews->getTotalCount($this->product->id));
        $this->assertSame([$visibleId], collect($reviews->paginatePublicFeed()->items())->where('product_id', $this->product->id)->pluck('id')->values()->all());
        $this->assertSame([$visibleId], $reviews->getRecentAcrossProducts(50)->where('product_id', $this->product->id)->pluck('id')->values()->all());
        $stats = $reviews->getRatingStats($this->product->id);
        $this->assertSame(4.0, (float) $stats['avg']);

        // 상품 목록 카드의 후기 수
        $row = collect(app(ProductRepositoryInterface::class)->searchByKeyword((string) $this->product->product_code)->items())->firstWhere('id', $this->product->id);
        $this->assertSame(1, (int) $row?->review_count);
    }

    /**
     * 상품 상세의 후기 응답(검색엔진용 별점의 원천)에도 노출 후기만 있고 반려 사유가 실리지 않는다.
     *
     * @scenario step=public
     *
     * @effects unapproved_reviews_absent_from_product_detail_response
     *
     * @return void 반환값 없음
     */
    public function test_product_detail_review_response_has_only_visible(): void
    {
        $response = $this->actingAs($this->shopper(), 'sanctum')->getJson(self::API."/products/{$this->product->id}/reviews")->assertOk();

        $this->assertSame(1, $response->json('data.reviews.total') ?? $response->json('data.reviews.meta.total'));
        $this->assertStringNotContainsString('reject_reason', $response->getContent());
        $this->assertStringNotContainsString('moderated_at', $response->getContent());
    }

    /**
     * 승인 대기·반려 후기의 사진은 공개 주소로 열리지 않고, 관리자 응답에는 서명 주소가 붙는다.
     *
     * @scenario step=photo
     *
     * @effects unapproved_review_photo_not_public, admin_gets_signed_photo_url_for_unapproved
     *
     * @return void 반환값 없음
     */
    public function test_photos_of_unapproved_reviews_are_private(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.reviews.read']);
        $shopper = $this->shopper();

        foreach ([ReviewStatus::PENDING, ReviewStatus::REJECTED] as $status) {
            $review = ProductReview::where('product_id', $this->product->id)->where('status', $status->value)->first();
            $image = ProductReviewImage::factory()->create(['review_id' => $review->id]);

            $this->actingAs($shopper, 'sanctum')->get(self::API."/review-image/{$image->hash}")->assertNotFound();

            $url = $this->actingAs($admin, 'sanctum')->getJson(self::ADMIN_API."/{$review->id}")->assertOk()->json('data.images.0.download_url');
            $this->assertStringContainsString('signature=', (string) $url, $status->value);
        }
    }

    /**
     * 내 리뷰에는 상태와 반려 사유가 함께 나오고, 반려된 후기를 지우면 같은 주문으로 다시 쓸 수 있다.
     *
     * @scenario step=my_reviews
     *
     * @effects my_reviews_show_status_and_reject_reason, rejected_review_can_be_rewritten_after_delete
     *
     * @return void 반환값 없음
     */
    public function test_author_sees_reason_and_can_write_again(): void
    {
        $author = $this->createUser();
        $rejected = $this->review(ReviewStatus::REJECTED, null, $author);

        $row = collect($this->actingAs($author, 'sanctum')->getJson(self::USER_API)->assertOk()->json('data.data'))->firstWhere('id', $rejected->id);
        $this->assertSame('rejected', $row['status']);
        $this->assertSame('상품과 관계없는 내용입니다.', $row['reject_reason']);
        $this->assertNotSame('', $row['status_label']);

        $service = app(ProductReviewService::class);
        $this->assertFalse($service->canWrite($author->id, $rejected->order_option_id)['can_write']);
        $this->actingAs($author, 'sanctum')->deleteJson(self::USER_API."/{$rejected->id}")->assertOk();
        $this->assertTrue($service->canWrite($author->id, $rejected->order_option_id)['can_write']);
    }

    /**
     * 옵션 필터 건수·찜 목록의 후기 수·구조화 데이터의 후기 수도 노출 후기만 센다.
     *
     * @scenario step=public
     *
     * @effects unapproved_reviews_absent_from_option_filter_wishlist_and_seo
     *
     * @return void 반환값 없음
     */
    public function test_option_filter_wishlist_and_structured_data_count_only_visible(): void
    {
        $option = ProductOption::factory()->forProduct($this->product)->create([
            'option_values' => [['key' => ['ko' => '색상'], 'value' => ['ko' => '빨강']]],
        ]);
        OrderOption::whereIn('id', ProductReview::where('product_id', $this->product->id)->pluck('order_option_id'))->update(['product_option_id' => $option->id]);
        $this->assertSame(
            [['key' => '색상', 'values' => [['value' => '빨강', 'count' => 1]]]],
            app(ProductReviewRepositoryInterface::class)->getOptionFilters($this->product->id),
        );

        $shopper = $this->shopper();
        ProductWishlist::create(['user_id' => $shopper->id, 'product_id' => $this->product->id]);
        $wish = collect($this->actingAs($shopper, 'sanctum')->getJson(self::API.'/wishlist')->assertOk()->json('data.data'))->first();
        $this->assertSame(1, data_get($wish, 'product.review_count', data_get($wish, 'review_count')));

        $reviews = $this->actingAs($shopper, 'sanctum')->getJson(self::API."/products/{$this->product->id}/reviews")->assertOk()->json();
        $schema = (new Module)->seoStructuredData('product', ['product' => ['data' => ['name' => '상품']], 'reviews' => $reviews]);
        $this->assertSame('1', $schema['aggregateRating']['reviewCount']);
        $this->assertSame(4.0, (float) $schema['aggregateRating']['ratingValue']);
    }
}
