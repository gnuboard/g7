<?php

namespace Modules\Sirsoft\Ecommerce\Listeners;

use App\ActivityLog\ChangeDetector;
use App\ActivityLog\Traits\ResolvesActivityLogType;
use App\Contracts\Extension\HookListenerInterface;
use Carbon\Carbon;
use Modules\Sirsoft\Ecommerce\Models\Exhibition;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionCategory;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExhibitionRepositoryInterface;

/**
 * 기획전·기획전 분류 활동 로그 리스너
 */
class ExhibitionActivityLogListener implements HookListenerInterface
{
    use ResolvesActivityLogType;

    /**
     * 일괄 노출 로그가 바뀐 뒤의 기획전을 다시 읽을 저장소를 주입받습니다.
     *
     * @param  ExhibitionRepositoryInterface  $exhibitions  기획전 저장소
     */
    public function __construct(
        private ExhibitionRepositoryInterface $exhibitions,
    ) {}

    /**
     * 구독할 훅과 메서드 매핑 반환
     *
     * @return array<string, array<string, mixed>> 훅 매핑
     */
    public static function getSubscribedHooks(): array
    {
        return [
            'sirsoft-ecommerce.exhibition.after_create' => ['method' => 'handleAfterCreate', 'priority' => 20],
            'sirsoft-ecommerce.exhibition.after_update' => ['method' => 'handleAfterUpdate', 'priority' => 20],
            'sirsoft-ecommerce.exhibition.after_delete' => ['method' => 'handleAfterDelete', 'priority' => 20],
            'sirsoft-ecommerce.exhibition.after_bulk_update' => ['method' => 'handleAfterBulkUpdate', 'priority' => 20],
            'sirsoft-ecommerce.exhibition.after_bulk_delete' => ['method' => 'handleAfterBulkDelete', 'priority' => 20],
            'sirsoft-ecommerce.exhibition_category.after_create' => ['method' => 'handleCategoryAfterCreate', 'priority' => 20],
            'sirsoft-ecommerce.exhibition_category.after_update' => ['method' => 'handleCategoryAfterUpdate', 'priority' => 20],
            'sirsoft-ecommerce.exhibition_category.after_delete' => ['method' => 'handleCategoryAfterDelete', 'priority' => 20],
            'sirsoft-ecommerce.exhibition_category.after_reorder' => ['method' => 'handleCategoryAfterReorder', 'priority' => 20],
        ];
    }

    /**
     * 훅 이벤트 처리 (기본 핸들러)
     *
     * @param  mixed  ...$args  훅 인수
     * @return void 반환값 없음
     */
    public function handle(...$args): void
    {
        // 개별 메서드에서 처리
    }

    /**
     * 기획전 등록 로그
     *
     * @param  Exhibition  $exhibition  기획전
     * @return void 반환값 없음
     */
    public function handleAfterCreate(Exhibition $exhibition): void
    {
        $this->logActivity('exhibition.create', [
            'loggable' => $exhibition,
            'description_key' => 'sirsoft-ecommerce::activity_log.description.exhibition_create',
            'description_params' => ['exhibition_id' => $exhibition->id, 'slug' => $exhibition->slug],
            'properties' => ['slug' => $exhibition->slug],
        ]);
    }

    /**
     * 기획전 수정 로그 (바뀐 칸)
     *
     * @param  Exhibition  $exhibition  기획전
     * @param  array|null  $snapshot  수정 전 스냅샷
     * @return void 반환값 없음
     */
    public function handleAfterUpdate(Exhibition $exhibition, ?array $snapshot = null): void
    {
        $this->logActivity('exhibition.update', [
            'loggable' => $exhibition,
            'description_key' => 'sirsoft-ecommerce::activity_log.description.exhibition_update',
            'description_params' => ['exhibition_id' => $exhibition->id, 'slug' => $exhibition->slug],
            'changes' => $this->detectChanges($exhibition, $snapshot),
        ]);
    }

    /**
     * 추적 칸의 바뀐 값을 찾습니다 — 날짜는 같은 형식(UTC 초 단위)으로 맞춘 뒤 비교한다.
     *
     * 스냅샷(`toArray()`)의 날짜는 직렬화된 문자열이고 모델 값은 Carbon 이라, 그대로 비교하면 바꾸지 않은 기간도
     * 늘 바뀐 것으로 기록된다.
     *
     * @param  Exhibition  $exhibition  수정된 기획전
     * @param  array|null  $snapshot  수정 전 스냅샷
     * @return array<int, array<string, mixed>>|null 바뀐 칸 (스냅샷이 없으면 null)
     */
    private function detectChanges(Exhibition $exhibition, ?array $snapshot): ?array
    {
        if ($snapshot === null) {
            return null;
        }

        $changes = [];
        foreach (Exhibition::$activityLogFields as $field => $meta) {
            $old = $this->normalize($snapshot[$field] ?? null);
            $new = $this->normalize($exhibition->getAttribute($field));
            if ($old !== $new) {
                $changes[] = ['field' => $field, 'label_key' => $meta['label_key'], 'old' => $old, 'new' => $new, 'type' => $meta['type'] ?? 'text'];
            }
        }

        return $changes;
    }

    /**
     * 비교용 값으로 맞춥니다 (Enum → 값, 날짜 → UTC 'Y-m-d H:i:s').
     *
     * @param  mixed  $value  값
     * @return mixed 맞춘 값
     */
    private function normalize(mixed $value): mixed
    {
        if ($value instanceof \BackedEnum) {
            return $value->value;
        }
        if ($value instanceof \DateTimeInterface) {
            // audit:allow datetime-display-user-timezone reason: 비교·기록용 기계값(UTC) — 화면 표시는 활동 로그 화면이 보는 사람 시간대로 바꾼다
            return Carbon::instance($value)->utc()->format('Y-m-d H:i:s');
        }
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/', $value) === 1) {
            // audit:allow datetime-display-user-timezone reason: 비교·기록용 기계값(UTC)
            return Carbon::parse($value)->utc()->format('Y-m-d H:i:s');
        }

        return $value;
    }

    /**
     * 기획전 삭제 로그
     *
     * @param  int  $exhibitionId  기획전 ID
     * @param  array|null  $snapshot  삭제 전 스냅샷
     * @return void 반환값 없음
     */
    public function handleAfterDelete(int $exhibitionId, ?array $snapshot = null): void
    {
        $this->logActivity('exhibition.delete', [
            'description_key' => 'sirsoft-ecommerce::activity_log.description.exhibition_delete',
            'description_params' => ['exhibition_id' => $exhibitionId, 'slug' => $snapshot['slug'] ?? ''],
            'properties' => ['exhibition_id' => $exhibitionId, 'slug' => $snapshot['slug'] ?? null],
        ]);
    }

    /**
     * 기획전 일괄 노출 로그 — 실제로 바뀐 기획전마다 한 줄(바뀐 칸 포함)
     *
     * @param  array<int, int>  $changedIds  값이 바뀐 기획전 ID 목록
     * @param  array<string, mixed>  $fields  바꾼 칸과 값 (예: ['is_visible' => false])
     * @param  array<int, array<string, mixed>>  $snapshots  바꾸기 전 스냅샷 [기획전 ID => toArray()]
     * @return void 반환값 없음
     */
    public function handleAfterBulkUpdate(array $changedIds, array $fields = [], array $snapshots = []): void
    {
        foreach ($this->exhibitions->findByIds($changedIds) as $exhibition) {
            $this->logActivity('exhibition.bulk_update', [
                'loggable' => $exhibition,
                'description_key' => 'sirsoft-ecommerce::activity_log.description.exhibition_bulk_visibility',
                'description_params' => ['exhibition_id' => $exhibition->id, 'slug' => $exhibition->slug],
                'properties' => ['exhibition_id' => (int) $exhibition->id, 'fields' => $fields],
                'changes' => $this->detectChanges($exhibition, $snapshots[$exhibition->id] ?? null),
            ]);
        }
    }

    /**
     * 기획전 일괄 삭제 로그 — 지운 기획전마다 한 줄
     *
     * @param  array<int, int>  $deletedIds  지운 기획전 ID 목록
     * @param  array<int, array<string, mixed>>  $snapshots  지우기 전 스냅샷 [기획전 ID => toArray()]
     * @return void 반환값 없음
     */
    public function handleAfterBulkDelete(array $deletedIds, array $snapshots = []): void
    {
        foreach ($deletedIds as $id) {
            $slug = $snapshots[$id]['slug'] ?? null;
            $this->logActivity('exhibition.bulk_delete', [
                'description_key' => 'sirsoft-ecommerce::activity_log.description.exhibition_bulk_delete',
                'description_params' => ['exhibition_id' => $id, 'slug' => $slug ?? ''],
                'properties' => ['exhibition_id' => $id, 'slug' => $slug],
            ]);
        }
    }

    /**
     * 기획전 분류 추가 로그
     *
     * @param  ExhibitionCategory  $category  분류
     * @return void 반환값 없음
     */
    public function handleCategoryAfterCreate(ExhibitionCategory $category): void
    {
        $this->logActivity('exhibition_category.create', [
            'loggable' => $category,
            'description_key' => 'sirsoft-ecommerce::activity_log.description.exhibition_category_create',
            'description_params' => ['category_id' => $category->id],
        ]);
    }

    /**
     * 기획전 분류 수정 로그
     *
     * @param  ExhibitionCategory  $category  분류
     * @param  array|null  $snapshot  수정 전 스냅샷
     * @return void 반환값 없음
     */
    public function handleCategoryAfterUpdate(ExhibitionCategory $category, ?array $snapshot = null): void
    {
        $this->logActivity('exhibition_category.update', [
            'loggable' => $category,
            'description_key' => 'sirsoft-ecommerce::activity_log.description.exhibition_category_update',
            'description_params' => ['category_id' => $category->id],
            'changes' => ChangeDetector::detect($category, $snapshot),
        ]);
    }

    /**
     * 기획전 분류 삭제 로그
     *
     * @param  int  $categoryId  분류 ID
     * @return void 반환값 없음
     */
    public function handleCategoryAfterDelete(int $categoryId): void
    {
        $this->logActivity('exhibition_category.delete', [
            'description_key' => 'sirsoft-ecommerce::activity_log.description.exhibition_category_delete',
            'description_params' => ['category_id' => $categoryId],
            'properties' => ['category_id' => $categoryId],
        ]);
    }

    /**
     * 기획전 분류 순서 저장 로그
     *
     * @param  array<int, int>  $ids  분류 ID 순서
     * @return void 반환값 없음
     */
    public function handleCategoryAfterReorder(array $ids): void
    {
        $this->logActivity('exhibition_category.reorder', [
            'description_key' => 'sirsoft-ecommerce::activity_log.description.exhibition_category_reorder',
            'properties' => ['ids' => array_values($ids)],
        ]);
    }
}
