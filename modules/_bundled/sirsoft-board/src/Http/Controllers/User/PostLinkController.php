<?php

namespace Modules\Sirsoft\Board\Http\Controllers\User;

use App\Http\Controllers\Api\Base\PublicBaseController;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Sirsoft\Board\Services\PostLinkService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * 글 링크 클릭 집계 컨트롤러 (사용자)
 *
 * 화면의 링크는 `<a href target="_blank">` 로 그 주소를 직접 열고, 클릭 액션이 이 API 를 불러 센다(preventDefault: false).
 * 서버 리다이렉트 주소는 두지 않는다 — Bearer 인증이라 `<a>` 이동에는 회원 신원·비밀글 열람 토큰이 실리지 않는다.
 */
class PostLinkController extends PublicBaseController
{
    /**
     * @param  PostLinkService  $postLinkService  글 링크 클릭 집계 서비스
     */
    public function __construct(private PostLinkService $postLinkService)
    {
        parent::__construct();
    }

    /**
     * 링크 클릭 한 번을 기록합니다.
     *
     * @param  Request  $request  HTTP 요청 (본문 없음 — 사람 식별은 인증·IP·브라우저)
     * @param  string  $slug  게시판 슬러그
     * @param  string|int  $id  게시글 ID
     * @param  string|int  $linkId  링크 ID
     * @return JsonResponse `{counted, click_count}`
     */
    // audit:allow controller-base-request-injection reason: 본문 없는 POST 집계 요청 — 검증할 입력이 없고 경로 파라미터만 쓴다(사람 식별용 요청 객체만 넘김)
    public function click(Request $request, string $slug, string|int $id, string|int $linkId): JsonResponse
    {
        try {
            $result = $this->postLinkService->recordClick($slug, (int) $id, (int) $linkId, $request);

            return $this->success('sirsoft-board::messages.links.click_recorded', $result);
        } catch (NotFoundHttpException|ModelNotFoundException $e) {
            return $this->notFound('sirsoft-board::messages.links.not_found');
        } catch (AccessDeniedHttpException $e) {
            return $this->forbidden('sirsoft-board::messages.links.forbidden');
        }
    }
}
