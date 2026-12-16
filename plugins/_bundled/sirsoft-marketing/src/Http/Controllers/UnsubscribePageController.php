<?php

namespace Plugins\Sirsoft\Marketing\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;
use Plugins\Sirsoft\Marketing\Http\Requests\UnsubscribePageRequest;
use Plugins\Sirsoft\Marketing\Services\UnsubscribeService;
use Plugins\Sirsoft\Marketing\Support\UnsubscribePage;

/**
 * 광고 메일 수신 거부 단독 화면 컨트롤러 — 사이트 템플릿에 `/unsubscribe` 화면이 없을 때 메일 링크가 여기로 온다.
 *
 * GET 은 확인 화면만 보이고(메일 보안 스캐너가 링크를 미리 열어도 바뀌지 않는다), POST 가 철회한다.
 * 처리 규칙은 API 와 같은 {@see UnsubscribeService} 하나다.
 *
 * @since 1.1.7
 */
class UnsubscribePageController extends Controller
{
    /**
     * @param  UnsubscribeService  $service  수신거부 서비스
     */
    public function __construct(
        private UnsubscribeService $service,
    ) {}

    /**
     * 확인 화면을 보입니다 (상태 변화 없음).
     *
     * @param  UnsubscribePageRequest  $request  검증된 요청 (u, c, sig)
     * @return Response 확인·이미 처리됨·잘못된 링크 화면
     */
    public function show(UnsubscribePageRequest $request): Response
    {
        $params = $this->params($request);
        $recipient = $this->service->recipient($params['u'], $params['c'], $params['sig']);

        if ($recipient === null) {
            return UnsubscribePage::invalid();
        }

        return $recipient['subscribed']
            ? UnsubscribePage::confirm($recipient['address'], $params, $request->url())
            : UnsubscribePage::already();
    }

    /**
     * 이메일 수신 동의를 철회하고 결과 화면을 보입니다.
     *
     * @param  UnsubscribePageRequest  $request  검증된 요청 (u, c, sig)
     * @return Response 완료·이미 처리됨·잘못된 링크 화면
     */
    public function store(UnsubscribePageRequest $request): Response
    {
        $params = $this->params($request);

        return match ($this->service->unsubscribe($params['u'], $params['c'], $params['sig'])) {
            null => UnsubscribePage::invalid(),
            true => UnsubscribePage::already(),
            false => UnsubscribePage::done(),
        };
    }

    /**
     * 검증된 값 세 개를 꺼냅니다.
     *
     * @param  UnsubscribePageRequest  $request  요청
     * @return array{u: string, c: string, sig: string} 값
     */
    private function params(UnsubscribePageRequest $request): array
    {
        $validated = $request->validated();

        return ['u' => (string) $validated['u'], 'c' => (string) $validated['c'], 'sig' => (string) $validated['sig']];
    }
}
