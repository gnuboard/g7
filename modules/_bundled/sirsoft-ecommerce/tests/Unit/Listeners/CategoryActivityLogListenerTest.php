<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Listeners;

use App\Enums\ActivityLogType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Mockery;
use Modules\Sirsoft\Ecommerce\Listeners\CategoryActivityLogListener;
use Modules\Sirsoft\Ecommerce\Models\Category;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * CategoryActivityLogListener 테스트
 *
 * 카테고리 활동 로그 리스너의 모든 훅 메서드를 검증합니다.
 * - 로그 기록 (5개): create, update, delete, toggle_status, reorder
 */
/**
 * 분류 활동 로그 리스너 시험
 *
 * @scenario-manifest tests/scenarios/category-product-order.yaml
 */
class CategoryActivityLogListenerTest extends ModuleTestCase
{
    private CategoryActivityLogListener $listener;

    private $logChannel;

    /**
     * 리스너와 활동 로그 채널 목을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance('request', Request::create('/api/admin/sirsoft-ecommerce/test'));
        $this->listener = new CategoryActivityLogListener();
        $this->logChannel = Mockery::mock(\Psr\Log\LoggerInterface::class);
        Log::shouldReceive('channel')
            ->with('activity')
            ->andReturn($this->logChannel);
        Log::shouldReceive('error')->byDefault();
    }

    // ═══════════════════════════════════════════
    // getSubscribedHooks
    // ═══════════════════════════════════════════

    /**
     * 구독 훅 6종(상품 순서 저장 포함)을 선언하고 before 훅은 구독하지 않는다
     *
     * @scenario case=activity_log
     * @effects category_activity_logged
     * @return void 반환값 없음
     */
    public function test_getSubscribedHooks_returns_all_hooks(): void
    {
        $hooks = CategoryActivityLogListener::getSubscribedHooks();

        $this->assertCount(6, $hooks);
        // 분류 상품 순서 저장
        $this->assertSame('handleAfterUpdateProductOrder', $hooks['sirsoft-ecommerce.category.after_update_product_order']['method'] ?? null);
        $this->assertArrayHasKey('sirsoft-ecommerce.category.after_create', $hooks);
        $this->assertArrayNotHasKey('sirsoft-ecommerce.category.before_update', $hooks);
        $this->assertArrayHasKey('sirsoft-ecommerce.category.after_update', $hooks);
        $this->assertArrayHasKey('sirsoft-ecommerce.category.after_delete', $hooks);
        $this->assertArrayHasKey('sirsoft-ecommerce.category.after_toggle_status', $hooks);
        $this->assertArrayHasKey('sirsoft-ecommerce.category.after_reorder', $hooks);
    }

    // ═══════════════════════════════════════════
    // 이벤트 핸들러 테스트
    // ═══════════════════════════════════════════

    /**
     * 분류 생성 로그를 남긴다
     *
     * @scenario case=activity_log
     * @effects category_activity_logged
     * @return void 반환값 없음
     */
    public function test_handleAfterCreate_logs_activity(): void
    {
        $category = $this->createCategoryMock(1, 'Electronics');

        $this->logChannel->shouldReceive('info')
            ->once()
            ->withArgs(function ($action, $context) {
                return $action === 'category.create'
                    && $context['log_type'] === ActivityLogType::Admin
                    && $context['description_key'] === 'sirsoft-ecommerce::activity_log.description.category_create'
                    && $context['description_params']['category_id'] === 1
                    && isset($context['loggable'])
                    // Category.name 은 AsUnicodeJson cast — 다국어 배열로 저장됨
                    && $context['properties']['name'] === ['ko' => 'Electronics', 'en' => 'Electronics'];
            });

        $this->listener->handleAfterCreate($category, ['name' => 'Electronics']);
    }

    /**
     * 이름이 없는 분류도 생성 로그를 남긴다
     *
     * @scenario case=activity_log
     * @effects category_activity_logged
     * @return void 반환값 없음
     */
    public function test_handleAfterCreate_with_null_name(): void
    {
        $category = $this->createCategoryMock(2, null);

        $this->logChannel->shouldReceive('info')
            ->once()
            ->withArgs(function ($action, $context) {
                return $action === 'category.create'
                    && $context['properties']['name'] === null;
            });

        $this->listener->handleAfterCreate($category, []);
    }

    /**
     * 분류 수정 로그에 바뀐 칸을 싣는다
     *
     * @scenario case=activity_log
     * @effects category_activity_logged
     * @return void 반환값 없음
     */
    public function test_handleAfterUpdate_logs_activity_with_changes(): void
    {
        $category = $this->createCategoryMock(3, 'Updated Category');
        $snapshot = ['id' => 3, 'name' => 'Old Category'];

        $this->logChannel->shouldReceive('info')
            ->once()
            ->withArgs(function ($action, $context) {
                return $action === 'category.update'
                    && $context['log_type'] === ActivityLogType::Admin
                    && $context['description_key'] === 'sirsoft-ecommerce::activity_log.description.category_update'
                    && $context['description_params']['category_id'] === 3
                    && isset($context['loggable'])
                    && array_key_exists('changes', $context);
            });

        $this->listener->handleAfterUpdate($category, ['name' => 'Updated Category'], $snapshot);
    }

    /**
     * 스냅샷이 없으면 바뀐 칸 없이 수정 로그를 남긴다
     *
     * @scenario case=activity_log
     * @effects category_activity_logged
     * @return void 반환값 없음
     */
    public function test_handleAfterUpdate_without_snapshot(): void
    {
        $category = $this->createCategoryMock(99, 'No Snapshot');

        $this->logChannel->shouldReceive('info')
            ->once()
            ->withArgs(function ($action, $context) {
                return $action === 'category.update'
                    && $context['changes'] === null;
            });

        $this->listener->handleAfterUpdate($category, [], null);
    }

    /**
     * 분류 삭제 로그를 남긴다
     *
     * @scenario case=activity_log
     * @effects category_activity_logged
     * @return void 반환값 없음
     */
    public function test_handleAfterDelete_logs_activity(): void
    {
        $categoryId = 5;

        $this->logChannel->shouldReceive('info')
            ->once()
            ->withArgs(function ($action, $context) use ($categoryId) {
                return $action === 'category.delete'
                    && $context['log_type'] === ActivityLogType::Admin
                    && $context['description_key'] === 'sirsoft-ecommerce::activity_log.description.category_delete'
                    && $context['description_params']['category_id'] === $categoryId
                    && $context['properties']['category_id'] === $categoryId
                    && ! isset($context['loggable']);
            });

        $this->listener->handleAfterDelete($categoryId);
    }

    /**
     * 분류 상태 전환 로그를 남긴다
     *
     * @scenario case=activity_log
     * @effects category_activity_logged
     * @return void 반환값 없음
     */
    public function test_handleAfterToggleStatus_logs_activity(): void
    {
        $category = $this->createCategoryMock(6, 'Toggle Category');

        $this->logChannel->shouldReceive('info')
            ->once()
            ->withArgs(function ($action, $context) {
                return $action === 'category.toggle_status'
                    && $context['log_type'] === ActivityLogType::Admin
                    && $context['description_key'] === 'sirsoft-ecommerce::activity_log.description.category_toggle_status'
                    && $context['description_params']['category_id'] === 6
                    && isset($context['loggable']);
            });

        $this->listener->handleAfterToggleStatus($category);
    }

    /**
     * 분류 순서 변경 로그에 건수를 싣는다
     *
     * @scenario case=activity_log
     * @effects category_activity_logged
     * @return void 반환값 없음
     */
    public function test_handleAfterReorder_logs_activity(): void
    {
        $orders = [
            ['id' => 1, 'sort_order' => 0],
            ['id' => 2, 'sort_order' => 1],
            ['id' => 3, 'sort_order' => 2],
        ];

        $this->logChannel->shouldReceive('info')
            ->once()
            ->withArgs(function ($action, $context) {
                return $action === 'category.reorder'
                    && $context['log_type'] === ActivityLogType::Admin
                    && $context['description_key'] === 'sirsoft-ecommerce::activity_log.description.category_reorder'
                    && $context['properties']['count'] === 3
                    && ! isset($context['loggable']);
            });

        $this->listener->handleAfterReorder($orders);
    }

    /**
     * 빈 순서 변경도 로그를 남긴다
     *
     * @scenario case=activity_log
     * @effects category_activity_logged
     * @return void 반환값 없음
     */
    public function test_handleAfterReorder_with_empty_orders(): void
    {
        $this->logChannel->shouldReceive('info')
            ->once()
            ->withArgs(function ($action, $context) {
                return $action === 'category.reorder'
                    && $context['properties']['count'] === 0;
            });

        $this->listener->handleAfterReorder([]);
    }

    // ═══════════════════════════════════════════
    // 에러 핸들링 테스트
    // ═══════════════════════════════════════════

    /**
     * 로그 기록 중 예외는 삼키고 오류 로그를 남긴다
     *
     * @scenario case=activity_log
     * @effects category_activity_logged
     * @return void 반환값 없음
     */
    public function test_logActivity_catches_exception_and_logs_error(): void
    {
        $this->logChannel->shouldReceive('info')
            ->once()
            ->andThrow(new \Exception('Log channel error'));

        Log::shouldReceive('error')
            ->once()
            ->withArgs(function ($message, $context) {
                return $message === 'Failed to record activity log'
                    && $context['action'] === 'category.delete'
                    && $context['error'] === 'Log channel error';
            });

        $this->listener->handleAfterDelete(1);
    }

    // ═══════════════════════════════════════════
    // handle 기본 핸들러 테스트
    // ═══════════════════════════════════════════

    /**
     * 기본 핸들러는 아무것도 하지 않는다
     *
     * @scenario case=activity_log
     * @effects category_activity_logged
     * @return void 반환값 없음
     */
    public function test_handle_does_nothing(): void
    {
        $this->listener->handle('arg1', 'arg2');
        $this->assertTrue(true);
    }

    // ═══════════════════════════════════════════
    // 헬퍼 메서드
    // ═══════════════════════════════════════════

    /**
     * 분류 모델 목을 만듭니다.
     *
     * @param  int  $id  분류 ID
     * @param  string|null  $name  분류 이름
     * @return Category 분류 목
     */
    private function createCategoryMock(int $id, ?string $name = null): Category
    {
        $category = Mockery::mock(Category::class)->makePartial();
        // Category.name 은 AsUnicodeJson cast (다국어 JSON) — raw JSON 문자열로 세팅해야
        // getAttribute 시 배열로 올바르게 복원됨
        $nameArray = $name !== null ? ['ko' => $name, 'en' => $name] : null;
        $category->setRawAttributes([
            'id' => $id,
            'name' => $nameArray !== null ? json_encode($nameArray, JSON_UNESCAPED_UNICODE) : null,
        ], false);
        $category->shouldReceive('getKey')->andReturn($id);
        $category->shouldReceive('getMorphClass')->andReturn('category');

        return $category;
    }

}
