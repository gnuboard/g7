<?php

namespace Modules\Sirsoft\Board\Http\Controllers\Admin;

use App\Http\Controllers\Api\Base\AdminBaseController;
use App\Support\SafeExceptionMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Modules\Sirsoft\Board\Exceptions\BoardCopyInProgressException;
use Modules\Sirsoft\Board\Http\Requests\Admin\StorePostTemplateRequest;
use Modules\Sirsoft\Board\Http\Requests\Admin\UpdatePostTemplateRequest;
use Modules\Sirsoft\Board\Http\Resources\PostTemplateResource;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Services\PostTemplateService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * 게시판 글쓰기 양식 관리 (게시판 수정 화면 「양식」 탭)
 *
 * 양식은 게시판 설정의 일부라 **새 권한 키를 만들지 않고** 게시판 읽기·수정 권한
 * (`sirsoft-board.boards.read`·`boards.update`)으로 엽니다 — 썸네일 비우기와 같은 선례입니다.
 * 권한을 새로 만들면 역할 관리 화면·문서·업그레이드 백필이 함께 늘어납니다.
 *
 * 양식은 게시판 설정 저장과 **분리된 전용 API** 입니다 — 양식 20개 × 긴 본문이 게시판 설정
 * 폼 본문에 실리지 않게 합니다.
 */
class PostTemplateController extends AdminBaseController
{
    /**
     * PostTemplateController 생성자
     *
     * @param  BoardService  $boardService  게시판 서비스 (범위 판정)
     * @param  PostTemplateService  $templates  양식 서비스
     */
    public function __construct(
        private readonly BoardService $boardService,
        private readonly PostTemplateService $templates,
    ) {
        parent::__construct();
    }

    /**
     * 게시판의 양식 목록을 반환합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @return JsonResponse 양식 목록
     */
    public function index(string $slug): JsonResponse
    {
        try {
            $board = $this->boardService->getBoardBySlug($slug);

            if (! $board) {
                return $this->notFound('sirsoft-board::messages.boards.error_404', ['slug' => $slug]);
            }

            return $this->success('sirsoft-board::messages.post_templates.list_success', [
                'items' => PostTemplateResource::collection($this->templates->listFor($board))->resolve(),
                'max' => $this->templates->maxPerBoard(),
            ]);
        } catch (AccessDeniedHttpException $e) {
            return $this->error('auth.scope_denied', 403);
        } catch (\Exception $e) {
            return $this->error('common.error_occurred', 500, ['error' => SafeExceptionMessage::for($e, ['operation' => __METHOD__])]);
        }
    }

    /**
     * 양식을 등록합니다.
     *
     * @param  StorePostTemplateRequest  $request  등록 요청
     * @param  string  $slug  게시판 슬러그
     * @return JsonResponse 등록된 양식
     */
    public function store(StorePostTemplateRequest $request, string $slug): JsonResponse
    {
        try {
            // 쓰기 동작이라 읽기 범위가 아니라 그 게시판의 수정 범위를 본다(썸네일 비우기와 같은 판정)
            $board = $this->boardService->getBoardForUpdateBySlug($slug);

            if (! $board) {
                return $this->notFound('sirsoft-board::messages.boards.error_404', ['slug' => $slug]);
            }

            $template = $this->templates->create($board, $request->validated());

            return $this->successWithResource(
                'sirsoft-board::messages.post_templates.create_success',
                new PostTemplateResource($template),
                201
            );
        } catch (ValidationException $e) {
            // 게시판당 개수 상한 — 행 수를 세야 알 수 있어 서비스가 판정한다(422, 칸 아래 문구)
            throw $e;
        } catch (AccessDeniedHttpException $e) {
            return $this->error('auth.scope_denied', 403);
        } catch (BoardCopyInProgressException $e) {
            // 글 포함 복사로 채워지는 중인 게시판(S17)
            return $this->error($e->getMessageKey(), 409);
        } catch (\Exception $e) {
            return $this->error('common.error_occurred', 500, ['error' => SafeExceptionMessage::for($e, ['operation' => __METHOD__])]);
        }
    }

    /**
     * 양식을 수정합니다.
     *
     * @param  UpdatePostTemplateRequest  $request  수정 요청
     * @param  string  $slug  게시판 슬러그
     * @param  int|string  $id  양식 ID
     * @return JsonResponse 수정된 양식
     */
    public function update(UpdatePostTemplateRequest $request, string $slug, int|string $id): JsonResponse
    {
        try {
            $board = $this->boardService->getBoardForUpdateBySlug($slug);

            if (! $board) {
                return $this->notFound('sirsoft-board::messages.boards.error_404', ['slug' => $slug]);
            }

            $template = $this->templates->findFor($board, (int) $id);

            if (! $template) {
                return $this->notFound('sirsoft-board::messages.post_templates.not_found');
            }

            $template = $this->templates->update($template, $request->validated());

            return $this->successWithResource(
                'sirsoft-board::messages.post_templates.update_success',
                new PostTemplateResource($template)
            );
        } catch (AccessDeniedHttpException $e) {
            return $this->error('auth.scope_denied', 403);
        } catch (BoardCopyInProgressException $e) {
            // 글 포함 복사로 채워지는 중인 게시판(S17)
            return $this->error($e->getMessageKey(), 409);
        } catch (\Exception $e) {
            return $this->error('common.error_occurred', 500, ['error' => SafeExceptionMessage::for($e, ['operation' => __METHOD__])]);
        }
    }

    /**
     * 양식을 지웁니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int|string  $id  양식 ID
     * @return JsonResponse 삭제 결과
     */
    public function destroy(string $slug, int|string $id): JsonResponse
    {
        try {
            $board = $this->boardService->getBoardForUpdateBySlug($slug);

            if (! $board) {
                return $this->notFound('sirsoft-board::messages.boards.error_404', ['slug' => $slug]);
            }

            $template = $this->templates->findFor($board, (int) $id);

            if (! $template) {
                return $this->notFound('sirsoft-board::messages.post_templates.not_found');
            }

            $this->templates->delete($template);

            return $this->success('sirsoft-board::messages.post_templates.delete_success');
        } catch (AccessDeniedHttpException $e) {
            return $this->error('auth.scope_denied', 403);
        } catch (BoardCopyInProgressException $e) {
            // 글 포함 복사로 채워지는 중인 게시판(S17)
            return $this->error($e->getMessageKey(), 409);
        } catch (\Exception $e) {
            return $this->error('common.error_occurred', 500, ['error' => SafeExceptionMessage::for($e, ['operation' => __METHOD__])]);
        }
    }
}
