<?php

namespace Plugins\Sirsoft\Marketing\Http\Controllers;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\PublicBaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Plugins\Sirsoft\Marketing\Http\Requests\UnsubscribeRedirectRequest;
use Plugins\Sirsoft\Marketing\Http\Requests\UnsubscribeRequest;
use Plugins\Sirsoft\Marketing\Services\UnsubscribeService;

/**
 * 메일 수신거부 공개 컨트롤러.
 *
 * - `POST unsubscribe`: 철회한다. 메일 앱의 헤더 원클릭(RFC 8058)과 확인 화면의 [수신거부] 버튼이 부른다.
 * - `GET unsubscribe`: 상태를 바꾸지 않고 확인 화면으로 302. 헤더 주소를 GET 으로 여는 오래된 메일 앱과 스캐너용이다.
 *
 * 수신거부는 활동 로그에 남기지 않는다 — 법적 기록은 동의 이력 테이블(출처 `unsubscribe_link`)이다.
 *
 * @since 1.1.6
 */
class UnsubscribeController extends PublicBaseController
{
    /**
     * @param  UnsubscribeService  $service  수신거부 서비스
     */
    public function __construct(
        private UnsubscribeService $service,
    ) {
        parent::__construct();
    }

    /**
     * 이메일 수신 동의를 철회합니다.
     *
     * @param  UnsubscribeRequest  $request  검증된 요청 (u, c, sig)
     * @return JsonResponse 200 `{already: bool}` 또는 403 유효하지 않은 링크
     */
    public function store(UnsubscribeRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $already = $this->service->unsubscribe(
            (string) $validated['u'],
            (string) $validated['c'],
            (string) $validated['sig'],
        );

        if ($already === null) {
            return ResponseHelper::error('sirsoft-marketing::messages.unsubscribe_invalid', 403);
        }

        if ($already) {
            return ResponseHelper::success('sirsoft-marketing::messages.unsubscribe_already', ['already' => true]);
        }

        return ResponseHelper::success('sirsoft-marketing::messages.unsubscribe_done', ['already' => false]);
    }

    /**
     * 확인 화면으로 보냅니다 (상태 변화 없음).
     *
     * @param  UnsubscribeRedirectRequest  $request  요청
     * @return RedirectResponse 302 확인 화면
     */
    public function redirect(UnsubscribeRedirectRequest $request): RedirectResponse
    {
        return redirect()->away($this->service->pageUrlForRedirect($request->query()), 302);
    }
}
