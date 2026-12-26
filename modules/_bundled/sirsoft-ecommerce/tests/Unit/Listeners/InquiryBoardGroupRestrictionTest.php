<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Listeners;

use Modules\Sirsoft\Ecommerce\Listeners\ProductInquiryBoardListener;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductInquiryRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\ProductInquiryService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 상품 문의 게시판을 접근 제한 그룹에 넣지 못하게 막는 필터(게시판 그룹 S14).
 *
 * 상품 문의 목록은 게시판 읽기 판정 없이 글을 가져온다 — 문의 게시판이 제한 그룹에 들면 명단 밖 사람에게
 * 상품 화면으로 문의가 보인다. 게시판 모듈이 제한을 켜거나 그룹에 넣기 전에 이 필터를 묻고, 사유가 오면 422 로 막는다.
 */
class InquiryBoardGroupRestrictionTest extends ModuleTestCase
{
    /**
     * 문의 게시판 slug 를 정한 리스너를 만듭니다.
     *
     * @param  string|null  $slug  문의 게시판 slug
     * @return ProductInquiryBoardListener 리스너
     */
    private function listener(?string $slug): ProductInquiryBoardListener
    {
        $service = \Mockery::mock(ProductInquiryService::class);
        $service->shouldReceive('getInquiryBoardSlug')->andReturn($slug);

        return new ProductInquiryBoardListener(\Mockery::mock(ProductInquiryRepositoryInterface::class), $service);
    }

    /**
     * 필터를 구독한다.
     *
     * @scenario surface=group_access_save
     *
     * @effects restriction_block_reason_422
     *
     * @return void 반환값 없음
     */
    public function test_subscribes_restriction_filter(): void
    {
        $hook = ProductInquiryBoardListener::getSubscribedHooks()['sirsoft-board.group.filter_restriction_block_reason'] ?? null;

        $this->assertNotNull($hook);
        $this->assertSame('filter', $hook['type']);
        $this->assertSame('blockInquiryBoardRestriction', $hook['method']);
    }

    /**
     * 대상에 문의 게시판이 있으면 사유를 돌려준다.
     *
     * @scenario surface=group_access_save
     *
     * @effects restriction_block_reason_422
     *
     * @return void 반환값 없음
     */
    public function test_blocks_when_inquiry_board_is_included(): void
    {
        $reason = $this->listener('qna')->blockInquiryBoardRestriction(null, [(object) ['slug' => 'free'], (object) ['slug' => 'qna']]);

        $this->assertSame('ecommerce_inquiry_board', $reason['code']);
        $this->assertNotSame('', $reason['label']);
    }

    /**
     * 문의 게시판이 없거나 설정되지 않았으면 막지 않는다. 앞선 사유는 그대로 넘긴다.
     *
     * @scenario surface=group_access_save
     *
     * @effects restriction_block_reason_422
     *
     * @return void 반환값 없음
     */
    public function test_passes_otherwise(): void
    {
        $this->assertNull($this->listener('qna')->blockInquiryBoardRestriction(null, [(object) ['slug' => 'free']]));
        $this->assertNull($this->listener(null)->blockInquiryBoardRestriction(null, [(object) ['slug' => 'qna']]));

        $earlier = ['code' => 'other', 'label' => '다른 사유'];
        $this->assertSame($earlier, $this->listener('qna')->blockInquiryBoardRestriction($earlier, [(object) ['slug' => 'qna']]));
    }
}
