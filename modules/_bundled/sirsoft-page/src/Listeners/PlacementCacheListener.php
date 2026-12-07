<?php

namespace Modules\Sirsoft\Page\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Page\Models\Page;
use Modules\Sirsoft\Page\Models\PagePlacement;
use Modules\Sirsoft\Page\Services\PagePlacementService;

/**
 * 화면 노출 공개 캐시 비우기 — 배치가 바뀌면 그 자리, 페이지가 바뀌면 그 페이지가 올라가 있는 자리의 모든 언어 캐시를 무효로 한다.
 *
 * 저장 직후 사이트 화면에 바로 반영돼야 하므로 모두 `sync` 로 돈다(큐로 미루면 그사이 옛 본문이 보인다).
 * 본문은 DB::afterCommit 으로 감싸 트랜잭션 안에서 발화하면 커밋 뒤에 비운다 — 커밋 전에 비우면 다른 요청이 옛 데이터로
 * 다시 채울 틈이 생긴다. 트랜잭션 밖이면 즉시 비운다.
 */
class PlacementCacheListener implements HookListenerInterface
{
    /**
     * 구독할 훅과 메서드 매핑 반환
     *
     * @return array<string, array<string, mixed>> 훅 이름 => 옵션
     */
    public static function getSubscribedHooks(): array
    {
        $sync = ['priority' => 5, 'sync' => true];

        return [
            'sirsoft-page.placement.after_create' => ['method' => 'onPlacementChanged'] + $sync,
            'sirsoft-page.placement.after_update' => ['method' => 'onPlacementChanged'] + $sync,
            'sirsoft-page.placement.after_delete' => ['method' => 'onPlacementChanged'] + $sync,
            'sirsoft-page.placement.after_reorder' => ['method' => 'onReorder'] + $sync,
            // 페이지 본문, 제목, 발행 상태가 바뀌면 그 페이지가 올라가 있는 자리의 응답이 달라진다
            'sirsoft-page.page.after_update' => ['method' => 'onPageChanged'] + $sync,
            'sirsoft-page.page.after_publish' => ['method' => 'onPageChanged'] + $sync,
            'sirsoft-page.page.after_restore' => ['method' => 'onPageChanged'] + $sync,
            // 지운 페이지의 배치는 이미 지워져 어느 자리였는지 알 수 없다 — 아는 자리를 모두 비운다
            'sirsoft-page.page.after_delete' => ['method' => 'onPageDeleted'] + $sync,
        ];
    }

    /**
     * PlacementCacheListener 생성자
     *
     * @param  PagePlacementService  $placements  화면 노출 서비스
     */
    public function __construct(private PagePlacementService $placements) {}

    /**
     * 인터페이스 기본 핸들러 (개별 메서드에서 처리)
     *
     * @param  mixed  ...$args  훅 인자
     * @return void 반환값 없음
     */
    public function handle(...$args): void {}

    /**
     * 배치를 올리거나 고치거나 뺀 뒤 그 자리 캐시를 비웁니다.
     *
     * @param  mixed  ...$args  훅 인자 (첫 번째: 배치)
     * @return void 반환값 없음
     */
    public function onPlacementChanged(...$args): void
    {
        $placement = $args[0] ?? null;
        if ($placement instanceof PagePlacement) {
            $position = (string) $placement->position;
            DB::afterCommit(fn () => $this->placements->invalidate($position));
        }
    }

    /**
     * 순서 변경 뒤 그 자리 캐시를 비웁니다.
     *
     * @param  mixed  ...$args  훅 인자 (첫 번째: 자리 키)
     * @return void 반환값 없음
     */
    public function onReorder(...$args): void
    {
        $position = $args[0] ?? null;
        if (is_string($position) && $position !== '') {
            DB::afterCommit(fn () => $this->placements->invalidate($position));
        }
    }

    /**
     * 페이지가 바뀐 뒤 그 페이지가 올라가 있는 자리 캐시를 비웁니다.
     *
     * @param  mixed  ...$args  훅 인자 (첫 번째: 페이지)
     * @return void 반환값 없음
     */
    public function onPageChanged(...$args): void
    {
        $page = $args[0] ?? null;
        if ($page instanceof Page) {
            $pageId = (int) $page->id;
            DB::afterCommit(fn () => $this->placements->invalidateForPage($pageId));
        }
    }

    /**
     * 페이지를 지운 뒤 아는 자리의 캐시를 모두 비웁니다.
     *
     * @param  mixed  ...$args  훅 인자
     * @return void 반환값 없음
     */
    public function onPageDeleted(...$args): void
    {
        DB::afterCommit(fn () => $this->placements->invalidate());
    }
}
