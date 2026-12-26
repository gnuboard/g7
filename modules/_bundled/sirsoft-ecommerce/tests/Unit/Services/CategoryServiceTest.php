<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Services;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Mockery;
use Modules\Sirsoft\Ecommerce\Models\Category;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CategoryImageRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CategoryRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\CategoryImageService;
use Modules\Sirsoft\Ecommerce\Services\CategoryService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * CategoryService 삭제 테스트
 *
 * 카테고리 삭제 시 관계 레코드 명시적 삭제, 예외 처리, 훅 실행을 검증합니다.
 */
class CategoryServiceTest extends ModuleTestCase
{
    protected CategoryService $service;

    protected $mockRepository;

    protected $mockImageRepository;

    protected $mockImageService;

    /**
     * 모의 저장소와 모의 이미지 서비스로 CategoryService 를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->mockRepository = Mockery::mock(CategoryRepositoryInterface::class);
        $this->mockImageRepository = Mockery::mock(CategoryImageRepositoryInterface::class);
        $this->mockImageService = Mockery::mock(CategoryImageService::class);
        $this->service = new CategoryService(
            $this->mockRepository,
            $this->mockImageRepository,
            $this->mockImageService,
        );
    }

    /**
     * Mockery 기대를 검증하고 닫은 뒤 부모 정리를 실행합니다.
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

    // ========================================
    // deleteCategory() - 관계 삭제 검증
    // ========================================

    /**
     * 카테고리 삭제 시 이미지가 파일까지 명시적으로 삭제되는지 확인
     *
     * 행만 지우면 물리 파일이 디스크에 영구 잔존하므로, 삭제는 파일 삭제를 포함하는
     * CategoryImageService 경로를 거쳐야 한다.
     *
     * @scenario case=delete_with_images
     *
     * @effects category_delete_removes_images_through_image_service
     *
     * @return void 반환값 없음
     */
    public function test_delete_category_deletes_images(): void
    {
        // Given: 카테고리 존재 (하위 카테고리/상품 없음)
        $category = Mockery::mock(Category::class)->makePartial();
        $category->shouldReceive('getAttribute')->with('id')->andReturn(1);

        $this->mockImageService
            ->shouldReceive('deleteByCategoryId')
            ->with(1)
            ->once()
            ->andReturn(1);

        $this->mockRepository
            ->shouldReceive('findById')
            // 쓰기 경로는 상품 수·자식 수 집계를 읽지 않으므로 withCounts=false 로 조회한다
            ->with(1, [], false)
            ->once()
            ->andReturn($category);

        $this->mockRepository
            ->shouldReceive('hasChildren')
            ->with(1)
            ->once()
            ->andReturn(false);

        $this->mockRepository
            ->shouldReceive('getProductCount')
            ->with(1)
            ->once()
            ->andReturn(0);

        // 담당 회원 연결은 분류 행보다 먼저 지운다 (DB CASCADE 에 기대지 않는다)
        $this->mockRepository
            ->shouldReceive('detachManagers')
            ->with(1)
            ->once()
            ->andReturn(0);

        $this->mockRepository
            ->shouldReceive('delete')
            ->with(1)
            ->once()
            ->andReturn(true);

        // When: deleteCategory 호출
        $result = $this->service->deleteCategory(1);

        // Then: 결과 반환 + 이미지 삭제 호출됨
        $this->assertEquals(['category_id' => 1], $result);
    }

    // ========================================
    // deleteCategory() - 예외 처리 검증
    // ========================================

    /**
     * 하위 카테고리가 있는 경우 삭제 시 예외 발생
     *
     * @scenario case=blocked_by_children
     *
     * @effects category_delete_blocked_when_children_exist
     *
     * @return void 반환값 없음
     */
    public function test_delete_category_with_children_throws_exception(): void
    {
        $category = Mockery::mock(Category::class)->makePartial();
        $category->shouldReceive('getAttribute')->with('id')->andReturn(1);

        $mockChildren = Mockery::mock(HasMany::class);
        $mockChildren->shouldReceive('count')->andReturn(2);
        $category->shouldReceive('children')->andReturn($mockChildren);

        $this->mockRepository
            ->shouldReceive('findById')
            // 쓰기 경로는 상품 수·자식 수 집계를 읽지 않으므로 withCounts=false 로 조회한다
            ->with(1, [], false)
            ->once()
            ->andReturn($category);

        $this->mockRepository
            ->shouldReceive('hasChildren')
            ->with(1)
            ->once()
            ->andReturn(true);

        $this->expectException(\Exception::class);

        $this->service->deleteCategory(1);
    }

    /**
     * 연결된 상품이 있는 경우 삭제 시 예외 발생
     *
     * @scenario case=blocked_by_products
     *
     * @effects category_delete_blocked_when_products_linked
     *
     * @return void 반환값 없음
     */
    public function test_delete_category_with_products_throws_exception(): void
    {
        $category = Mockery::mock(Category::class)->makePartial();
        $category->shouldReceive('getAttribute')->with('id')->andReturn(1);

        $this->mockRepository
            ->shouldReceive('findById')
            // 쓰기 경로는 상품 수·자식 수 집계를 읽지 않으므로 withCounts=false 로 조회한다
            ->with(1, [], false)
            ->once()
            ->andReturn($category);

        $this->mockRepository
            ->shouldReceive('hasChildren')
            ->with(1)
            ->once()
            ->andReturn(false);

        $this->mockRepository
            ->shouldReceive('getProductCount')
            ->with(1)
            ->once()
            ->andReturn(5);

        $this->expectException(\Exception::class);

        $this->service->deleteCategory(1);
    }
}
