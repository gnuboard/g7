<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Review;

use App\Extension\HookManager;
use App\Models\User;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\ReviewStatus;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductReview;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\ProductReviewService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 후기 승인 테스트 4종이 함께 쓰는 준비물 (승인 설정, 구매확정한 주문 옵션, 상태 변경 훅 기록)
 */
abstract class ReviewApprovalTestCase extends ModuleTestCase
{
    protected const ADMIN_API = '/api/modules/sirsoft-ecommerce/admin/reviews';

    protected const USER_API = '/api/modules/sirsoft-ecommerce/user/reviews';

    /** @var array<int, array{0: int, 1: string, 2: string, 3: array}> 상태 변경 훅이 받은 인자 (후기 ID, 이전, 이후, 문맥) */
    protected array $statusChanges = [];

    /** @var callable|null 테스트가 붙인 훅 콜백 (tearDown 에서 뗀다) */
    private $spy = null;

    /**
     * 테스트가 붙인 훅을 뗍니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        if ($this->spy !== null) {
            HookManager::removeAction('sirsoft-ecommerce.review.after_status_change', $this->spy);
        }

        parent::tearDown();
    }

    /**
     * 「관리자 승인 뒤 노출」을 켜거나 끕니다.
     *
     * @param  bool  $on  켜면 true
     * @return void 반환값 없음
     */
    protected function requireApproval(bool $on = true): void
    {
        app(EcommerceSettingsService::class)->setSetting('review_settings.require_approval', $on);
    }

    /**
     * 상태 변경 훅이 받은 인자를 기록합니다.
     *
     * @return void 반환값 없음
     */
    protected function spyStatusChanges(): void
    {
        $this->spy = function (ProductReview $review, string $old, string $new, array $context = []): void {
            $this->statusChanges[] = [$review->id, $old, $new, $context];
        };
        HookManager::addAction('sirsoft-ecommerce.review.after_status_change', $this->spy);
    }

    /**
     * 후기를 쓸 수 있는(구매확정한) 주문 옵션을 만듭니다.
     *
     * @param  User  $user  주문한 회원
     * @param  Product|null  $product  주문한 상품 (없으면 새로 만든다)
     * @return OrderOption 주문 옵션
     */
    protected function confirmedOption(User $user, ?Product $product = null): OrderOption
    {
        $product ??= Product::factory()->onSale()->create();
        $order = Order::factory()->create(['user_id' => $user->id]);

        return OrderOption::factory()->forOrder($order)->create([
            'product_id' => $product->id,
            'option_status' => OrderStatusEnum::CONFIRMED,
            'confirmed_at' => now(),
            'quantity' => 1,
        ]);
    }

    /**
     * 회원이 후기를 씁니다.
     *
     * @param  User  $user  작성자
     * @param  Product|null  $product  상품
     * @return ProductReview 작성된 후기
     */
    protected function write(User $user, ?Product $product = null): ProductReview
    {
        return app(ProductReviewService::class)->createReview($user->id, [
            'order_option_id' => $this->confirmedOption($user, $product)->id,
            'rating' => 5,
            'content' => '받아 보니 마음에 들어서 다시 주문했습니다.',
        ]);
    }

    /**
     * 주어진 상태의 후기를 회원과 주문에 연결해 만듭니다.
     *
     * @param  ReviewStatus  $status  상태
     * @param  Product|null  $product  상품
     * @param  User|null  $user  작성자
     * @return ProductReview 후기
     */
    protected function review(ReviewStatus $status, ?Product $product = null, ?User $user = null): ProductReview
    {
        $user ??= $this->createUser();
        $option = $this->confirmedOption($user, $product);

        return ProductReview::factory()->create([
            'product_id' => $option->product_id,
            'order_option_id' => $option->id,
            'user_id' => $user->id,
            'rating' => 4,
            'status' => $status->value,
            'reject_reason' => $status === ReviewStatus::REJECTED ? '상품과 관계없는 내용입니다.' : null,
        ]);
    }
}
