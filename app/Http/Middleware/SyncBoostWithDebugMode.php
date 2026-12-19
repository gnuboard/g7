<?php

namespace App\Http\Middleware;

use App\Contracts\Repositories\ConfigRepositoryInterface;
use App\Support\EnvPriority;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 그누보드7 디버그 모드 설정에 따라 Laravel Boost의 browser-logs 기능을 동기화합니다.
 *
 * Laravel Boost의 InjectBoost 미들웨어는 앱 부팅 시점에 이미 등록되어 있으므로,
 * 런타임에 config 값을 변경해도 스크립트 주입을 막을 수 없습니다.
 *
 * 따라서 응답 후 처리 방식으로 디버그 모드가 false면
 * browser-logger 스크립트를 제거합니다.
 */
class SyncBoostWithDebugMode
{
    /**
     * 디버그 모드 판정에 쓸 설정 저장소를 받습니다.
     *
     * @param  ConfigRepositoryInterface  $configRepository  코어 설정 저장소
     */
    public function __construct(
        private ConfigRepositoryInterface $configRepository
    ) {}

    /**
     * 요청을 처리합니다.
     *
     * InjectBoost 미들웨어가 응답에 스크립트를 주입한 후,
     * 디버그 모드가 false면 해당 스크립트를 제거합니다.
     *
     * @param  Request  $request  HTTP 요청
     * @param  Closure  $next  다음 미들웨어
     * @return Response HTTP 응답
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        // 그누보드7 디버그 모드 설정 조회 — `.env` 우선 모드에서 APP_DEBUG 가 가져갔으면 유효값으로
        $debugMode = EnvPriority::overlayEffective('debug', [
            'mode' => $this->configRepository->get('debug.mode', false),
        ])['mode'];

        // 디버그 모드가 활성화되어 있으면 스크립트 유지
        if ($debugMode) {
            return $response;
        }

        // HTML 응답이 아니면 처리하지 않음
        $contentType = $response->headers->get('content-type', '');
        if (! str_contains($contentType, 'html')) {
            return $response;
        }

        // 응답 본문에서 browser-logger 스크립트 제거
        $content = $response->getContent();
        if ($content && str_contains($content, 'browser-logger-active')) {
            $content = $this->removeBrowserLoggerScript($content);
            $response->setContent($content);
        }

        return $response;
    }

    /**
     * 응답에서 browser-logger 스크립트를 제거합니다.
     *
     * @param  string  $content  응답 본문
     * @return string 스크립트가 제거된 응답 본문
     */
    private function removeBrowserLoggerScript(string $content): string
    {
        // <script id="browser-logger-active" ...>...</script> 패턴 제거
        // audit:allow no-inline-script-in-html-output reason: 아래는 인라인 스크립트를 「지우는」 정규식 문자열이다(출력 아님). 대상 Boost 로거는 debug 전용.
        $pattern = '/<script[^>]*id=["\']browser-logger-active["\'][^>]*>[\s\S]*?<\/script>\s*/i';

        return preg_replace($pattern, '', $content);
    }
}
