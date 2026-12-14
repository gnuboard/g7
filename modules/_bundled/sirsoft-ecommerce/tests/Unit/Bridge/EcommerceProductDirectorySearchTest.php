<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Bridge;

use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Services\Bridge\EcommerceProductDirectory;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 다른 확장(히어로 관리자 대상 고르기)이 쓰는 상품 검색은 판매중지 상품을 계속 돌려준다
 *
 * 사용자 목록에서 판매중지를 빼는 변경이 관리자 성격의 대상 고르기 결과를 바꾸면 안 된다.
 *
 * @scenario-manifest tests/scenarios/listable-scope.yaml
 */
class EcommerceProductDirectorySearchTest extends ModuleTestCase
{
    /**
     * 판매중지 상품도 검색 결과에 든다
     *
     * @scenario surface=directory_search
     *
     * @effects directory_search_keeps_suspended
     *
     * @return void 반환값 없음
     */
    public function test_directory_search_still_returns_suspended(): void
    {
        $keyword = 'directorykeepsuspended';
        $onSale = Product::factory()->onSale()->create(['name' => ['ko' => '판매', 'en' => "{$keyword} on"], 'product_code' => 'DIR-ON-1']);
        $suspended = Product::factory()->suspended()->create(['name' => ['ko' => '중지', 'en' => "{$keyword} off"], 'product_code' => 'DIR-OFF-1']);

        // FULLTEXT 색인은 커밋 뒤 반영된다 — 같은 트랜잭션에서는 상품 코드 보조 매칭으로 찾는다
        $ids = collect(app(EcommerceProductDirectory::class)->search('DIR-', 10))->map(fn ($s) => $s->id)->all();

        $this->assertContains($onSale->id, $ids);
        $this->assertContains($suspended->id, $ids);
    }
}
