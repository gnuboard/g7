<?php

namespace Modules\Sirsoft\Board\Http\Controllers\Admin;

use App\Http\Controllers\Api\Base\AdminBaseController;
use App\Services\ThumbnailAdminService;
use App\Support\SafeExceptionMessage;
use Illuminate\Http\JsonResponse;
use Modules\Sirsoft\Board\Exceptions\BoardCopyInProgressException;
use Modules\Sirsoft\Board\Http\Requests\Admin\BoardThumbnailPurgeRequest;
use Modules\Sirsoft\Board\Services\BoardService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * 게시판 하나의 썸네일 비우기 (게시판 수정 화면 「이 게시판 썸네일 삭제」)
 *
 * 코어 썸네일 비우기 API 는 환경설정 권한(`core.settings.update`)이라 게시판 관리자에게 없을 수 있다. 그래서 게시판
 * 권한(`sirsoft-board.boards.update`·`boards.read`)으로 열고, 지우는 일은 코어 썸네일 관리 서비스에 원천
 * `sirsoft-board.attachment` + 범위(게시판 slug)로 맡긴다 — 다른 게시판·다른 원천의 파일은 건드리지 않는다.
 */
class BoardThumbnailController extends AdminBaseController
{
    /** 게시판 첨부 썸네일 원천 키 */
    private const SOURCE = 'sirsoft-board.attachment';

    /**
     * BoardThumbnailController 생성자
     *
     * @param  BoardService  $boardService  게시판 서비스
     * @param  ThumbnailAdminService  $thumbnails  코어 썸네일 관리 서비스
     */
    public function __construct(
        private readonly BoardService $boardService,
        private readonly ThumbnailAdminService $thumbnails,
    ) {
        parent::__construct();
    }

    /**
     * 이 게시판의 썸네일을 한 걸음 지웁니다 — 화면은 next_cursor 가 null 이 될 때까지 다시 부른다.
     *
     * @param  BoardThumbnailPurgeRequest  $request  비우기 요청
     * @param  string  $slug  게시판 slug
     * @return JsonResponse 지운 개수와 다음 커서
     */
    public function purge(BoardThumbnailPurgeRequest $request, string $slug): JsonResponse
    {
        try {
            // 비우기는 쓰기 동작이라 읽기 범위가 아니라 그 게시판의 수정 범위를 본다
            if (! $this->boardService->getBoardForUpdateBySlug($slug)) {
                return $this->notFound('sirsoft-board::messages.boards.error_404', ['slug' => $slug]);
            }

            $result = $this->thumbnails->purge(ThumbnailAdminService::LOCATION_ALL, null, $request->validated('cursor'), null, self::SOURCE, $slug);

            return $this->success('thumbnail.messages.purged', [
                'deleted' => (int) ($result['deleted'][self::SOURCE] ?? 0),
                'next_cursor' => $result['next_cursor'],
            ]);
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
     * 이 게시판 썸네일의 예상 개수·용량 — 원격 저장소면 세지 않는다(`remote: true`).
     *
     * @param  string  $slug  게시판 slug
     * @return JsonResponse 예상 값
     */
    public function estimate(string $slug): JsonResponse
    {
        try {
            if (! $this->boardService->getBoardBySlug($slug)) {
                return $this->notFound('sirsoft-board::messages.boards.error_404', ['slug' => $slug]);
            }

            return $this->success('thumbnail.messages.estimated', $this->thumbnails->estimate(ThumbnailAdminService::LOCATION_ALL, null, self::SOURCE, $slug));
        } catch (AccessDeniedHttpException $e) {
            return $this->error('auth.scope_denied', 403);
        } catch (\Exception $e) {
            return $this->error('common.error_occurred', 500, ['error' => SafeExceptionMessage::for($e, ['operation' => __METHOD__])]);
        }
    }
}
