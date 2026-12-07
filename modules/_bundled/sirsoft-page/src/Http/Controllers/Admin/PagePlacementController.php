<?php

namespace Modules\Sirsoft\Page\Http\Controllers\Admin;

use App\Http\Controllers\Api\Base\AdminBaseController;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Modules\Sirsoft\Page\Http\Requests\Admin\BulkPagePlacementsRequest;
use Modules\Sirsoft\Page\Http\Requests\Admin\PagePlacementListRequest;
use Modules\Sirsoft\Page\Http\Requests\Admin\ReorderPagePlacementsRequest;
use Modules\Sirsoft\Page\Http\Requests\Admin\SavePagePlacementsForPageRequest;
use Modules\Sirsoft\Page\Http\Requests\Admin\StorePagePlacementRequest;
use Modules\Sirsoft\Page\Http\Requests\Admin\UpdatePagePlacementRequest;
use Modules\Sirsoft\Page\Http\Resources\PagePlacementPositionCollection;
use Modules\Sirsoft\Page\Http\Resources\PagePlacementResource;
use Modules\Sirsoft\Page\Services\PagePlacementService;
use Modules\Sirsoft\Page\Services\PageService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * 관리자용 화면 노출 컨트롤러 — 페이지를 사이트 화면의 자리에 올리고, 순서와 표시 설정을 바꾸고, 뺀다.
 */
class PagePlacementController extends AdminBaseController
{
    /**
     * PagePlacementController 생성자
     *
     * @param  PagePlacementService  $placementService  화면 노출 서비스
     * @param  PageService  $pageService  페이지 서비스
     */
    public function __construct(
        private PagePlacementService $placementService,
        private PageService $pageService,
    ) {
        parent::__construct();
    }

    /**
     * 자리 목록을 조회합니다 — 등록된 자리와, 항목이 남은 등록되지 않은 자리.
     *
     * @param  PagePlacementListRequest  $request  조회 요청
     * @return JsonResponse 자리 목록 응답
     */
    public function positions(PagePlacementListRequest $request): JsonResponse
    {
        try {
            return $this->success(
                'sirsoft-page::messages.placement.positions_success',
                (new PagePlacementPositionCollection(collect($this->placementService->positions())))->toArray($request),
            );
        } catch (\Exception $e) {
            return $this->error('sirsoft-page::messages.placement.fetch_failed', 500, $e->getMessage());
        }
    }

    /**
     * 자리에 올린 항목을 순서대로 조회합니다 — `page_id` 를 주면 그 페이지가 올라가 있는 항목을 낸다(페이지 수정 화면용).
     *
     * @param  PagePlacementListRequest  $request  조회 요청 (position 이 없으면 첫 자리)
     * @return JsonResponse 항목 목록 응답
     */
    public function index(PagePlacementListRequest $request): JsonResponse
    {
        try {
            $pageId = $request->validated('page_id');
            if ($pageId !== null) {
                $page = $this->pageService->getPage((int) $pageId);

                return $this->success('sirsoft-page::messages.placement.fetch_success', [
                    'page_id' => $page->id,
                    'items' => PagePlacementResource::collection($this->placementService->listForPage($page->id)),
                ]);
            }

            $position = (string) ($request->validated('position') ?? $this->placementService->firstPositionKey());

            return $this->success('sirsoft-page::messages.placement.fetch_success', [
                'position' => $position,
                'items' => PagePlacementResource::collection($this->placementService->listFor($position)),
            ]);
        } catch (ModelNotFoundException) {
            return $this->notFound('sirsoft-page::messages.page.not_found');
        } catch (AccessDeniedHttpException) {
            return $this->error('auth.scope_denied', 403);
        } catch (\Exception $e) {
            return $this->error('sirsoft-page::messages.placement.fetch_failed', 500, $e->getMessage());
        }
    }

    /**
     * 페이지를 자리의 맨 뒤에 올립니다.
     *
     * @param  StorePagePlacementRequest  $request  올리기 요청
     * @return JsonResponse 만든 항목 응답
     */
    public function store(StorePagePlacementRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();
            $page = $this->pageService->getPage((int) $data['page_id']);
            $placement = $this->placementService->create($page, $data);

            return $this->successWithResource(
                'sirsoft-page::messages.placement.create_success',
                new PagePlacementResource($placement),
                201
            );
        } catch (ModelNotFoundException) {
            return $this->notFound('sirsoft-page::messages.page.not_found');
        } catch (AccessDeniedHttpException) {
            return $this->error('auth.scope_denied', 403);
        } catch (\Exception $e) {
            return $this->error('sirsoft-page::messages.placement.create_failed', 500, $e->getMessage());
        }
    }

    /**
     * 항목의 표시 설정을 고칩니다.
     *
     * @param  UpdatePagePlacementRequest  $request  수정 요청
     * @param  int  $placement  배치 ID
     * @return JsonResponse 고친 항목 응답
     */
    public function update(UpdatePagePlacementRequest $request, int $placement): JsonResponse
    {
        try {
            $updated = $this->placementService->update($this->placementService->find($placement), $request->validated());

            return $this->successWithResource(
                'sirsoft-page::messages.placement.update_success',
                new PagePlacementResource($updated)
            );
        } catch (ModelNotFoundException) {
            return $this->notFound('sirsoft-page::messages.placement.not_found');
        } catch (AccessDeniedHttpException) {
            return $this->error('auth.scope_denied', 403);
        } catch (\Exception $e) {
            return $this->error('sirsoft-page::messages.placement.update_failed', 500, $e->getMessage());
        }
    }

    /**
     * 항목을 자리에서 뺍니다.
     *
     * @param  int  $placement  배치 ID
     * @return JsonResponse 결과 응답
     */
    public function destroy(int $placement): JsonResponse
    {
        try {
            $this->placementService->delete($this->placementService->find($placement));

            return $this->success('sirsoft-page::messages.placement.delete_success');
        } catch (ModelNotFoundException) {
            return $this->notFound('sirsoft-page::messages.placement.not_found');
        } catch (AccessDeniedHttpException) {
            return $this->error('auth.scope_denied', 403);
        } catch (\Exception $e) {
            return $this->error('sirsoft-page::messages.placement.delete_failed', 500, $e->getMessage());
        }
    }

    /**
     * 자리 안 순서를 바꿉니다.
     *
     * @param  ReorderPagePlacementsRequest  $request  순서 변경 요청
     * @return JsonResponse 바뀐 순서의 항목 목록 응답
     */
    public function reorder(ReorderPagePlacementsRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();
            $items = $this->placementService->reorder((string) $data['position'], $data['ids']);

            return $this->success('sirsoft-page::messages.placement.reorder_success', [
                'position' => (string) $data['position'],
                'items' => PagePlacementResource::collection($items),
            ]);
        } catch (\Exception $e) {
            return $this->error('sirsoft-page::messages.placement.reorder_failed', 500, $e->getMessage());
        }
    }

    /**
     * 고른 항목을 한 번에 켜거나 끄거나 뺍니다.
     *
     * @param  BulkPagePlacementsRequest  $request  일괄 변경 요청
     * @return JsonResponse 바꾼 건수 응답
     */
    public function bulk(BulkPagePlacementsRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();
            $count = $this->placementService->bulk($data['ids'], (string) $data['action']);

            return $this->success(
                'sirsoft-page::messages.placement.bulk_success',
                ['count' => $count, 'action' => (string) $data['action']],
                200,
                ['count' => $count],
            );
        } catch (AccessDeniedHttpException) {
            return $this->error('auth.scope_denied', 403);
        } catch (\Exception $e) {
            return $this->error('sirsoft-page::messages.placement.bulk_failed', 500, $e->getMessage());
        }
    }

    /**
     * 페이지 수정 화면이 보낸 자리 지정을 한 번에 저장합니다.
     *
     * @param  SavePagePlacementsForPageRequest  $request  일괄 저장 요청
     * @param  int  $page  페이지 ID
     * @return JsonResponse 저장한 뒤 그 페이지의 항목 목록 응답
     */
    public function syncForPage(SavePagePlacementsForPageRequest $request, int $page): JsonResponse
    {
        try {
            $model = $this->pageService->getPage($page);
            $items = $this->placementService->syncForPage($model, $request->validated('placements') ?? []);

            return $this->success('sirsoft-page::messages.placement.sync_success', [
                'page_id' => $model->id,
                'items' => PagePlacementResource::collection($items),
            ]);
        } catch (ModelNotFoundException) {
            return $this->notFound('sirsoft-page::messages.page.not_found');
        } catch (AccessDeniedHttpException) {
            return $this->error('auth.scope_denied', 403);
        } catch (\Exception $e) {
            return $this->error('sirsoft-page::messages.placement.update_failed', 500, $e->getMessage());
        }
    }
}
