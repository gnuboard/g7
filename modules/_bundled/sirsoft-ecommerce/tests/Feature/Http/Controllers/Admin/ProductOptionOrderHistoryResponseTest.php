<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Admin;

use Mockery;
use Modules\Sirsoft\Ecommerce\Exceptions\OptionHasOrderHistoryException;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ProductController;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\UpdateProductRequest;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Services\ProductService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 주문 이력이 있는 옵션을 지우는 상품 수정의 응답
 */
class ProductOptionOrderHistoryResponseTest extends ModuleTestCase
{
    /**
     * 상품 수정 두 경로를 돌려줍니다.
     *
     * @return array<string, array{string}> 메서드 이름
     */
    public static function updateMethods(): array
    {
        return ['번호 경로' => ['update'], '상품코드 경로' => ['updateByCode']];
    }

    /**
     * 서버 오류가 아니라 이유가 담긴 422 로 답한다 — 전에는 500 과 「상품 수정에 실패했습니다.」만 나왔다.
     *
     * @param  string  $method  컨트롤러 메서드
     * @return void 반환값 없음
     *
     * @scenario operation=update_delete_ordered_option
     *
     * @effects ordered_option_delete_rejected_422_with_reason
     */
    #[DataProvider('updateMethods')]
    public function test_deleting_an_ordered_option_answers_422_with_the_reason(string $method): void
    {
        $product = Product::factory()->create();
        $service = $this->partialMock(ProductService::class);
        $service->shouldReceive('update')->andThrow(new OptionHasOrderHistoryException);
        $service->shouldReceive('findByCode')->andReturn($product);
        $request = Mockery::mock(UpdateProductRequest::class);
        $request->shouldReceive('validated')->andReturn([]);

        $response = app(ProductController::class)->{$method}($request, $method === 'update' ? $product : $product->product_code);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(__('sirsoft-ecommerce::messages.options.has_order_history'), $response->getData(true)['message']);
    }
}
