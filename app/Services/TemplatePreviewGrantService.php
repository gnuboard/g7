<?php

namespace App\Services;

use App\Contracts\Repositories\LayoutPreviewRepositoryInterface;
use App\Enums\ExtensionStatus;
use App\Models\Template;
use App\Models\TemplateLayoutPreview;
use App\Support\AssetUrl;
use App\Support\CoreNecessaryStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * 레이아웃 미리보기 창이 미리보는 템플릿으로 부팅하게 하는 허가
 *
 * 레이아웃 편집기의 「미리보기」 는 새 창 `/preview/{token}`(관리자 템플릿은 `/admin/preview/{token}`)을 연다. 셸은 언제나
 * **활성 템플릿**으로 짜였고, 공개 템플릿 자원 API(라우트·설정·부품 정의·언어·번들)는 비활성 템플릿을 막으므로 비활성 템플릿
 * 레이아웃의 미리보기가 번역 키를 그대로 보였다.
 *
 * - 셸: 경로가 미리보기이고 토큰이 유효하면 그 토큰의 템플릿(같은 종류, 설치된 것)으로 셸을 짠다 — `shellTemplateFor()`.
 * - 자원: 비활성 템플릿이면 셸 응답에 미리보기 토큰 쿠키를 `/api/templates` 경로로 굽는다(`attachShellCookie()` — 셸 라우트). 그 창이 부르는 템플릿 자원 요청
 *   (`<script src>`·`<link>` 포함)에 쿠키가 실리고, 쿠키 토큰이 **그 템플릿**을 가리킬 때만 비활성 차단을 풀어 준다 —
 *   `allowsInactive()`. 토큰 없는 공개 요청의 차단은 그대로다. 엔진 코드는 바꾸지 않는다(부팅 템플릿 식별자는 셸이 정한다).
 *
 * - 시각 편집기: 편집 권한이 있는 관리자가 비활성 템플릿을 편집기로 열면 자산 매니페스트 응답에 그 템플릿만의 서명 쿠키를 같은
 *   경로로 굽는다(`editorCookie()`). `<script src>` 는 인증 헤더를 실을 수 없어 쿠키가 그 자리를 대신한다 — 부품 번들뿐 아니라
 *   번들이 부르는 글꼴·이미지까지 같은 허가로 받는다.
 *
 * 토큰은 관리자가 만든 만료 있는 UUID 이고, 미리보기 레이아웃 자체가 이미 토큰만으로 공개 서빙된다 — 같은 토큰으로 그 템플릿의
 * 정의 파일을 내주는 것이 노출 범위를 넓히지 않는다. 쿠키 값은 토큰 그대로라 암호화하지 않는다(웹 라우트가 굽고 api 라우트가 읽음).
 */
class TemplatePreviewGrantService
{
    /** 미리보기 토큰 쿠키 이름 */
    public const COOKIE = CoreNecessaryStorage::TEMPLATE_PREVIEW_COOKIE;

    /** 쿠키 경로 — 템플릿 자원 API 에만 실린다 */
    public const COOKIE_PATH = '/api/templates';

    /** 편집기 허가 시간(분) — 편집기를 다시 열거나 템플릿을 바꾸면 새로 굽는다 */
    private const EDITOR_MINUTES = 240;

    /** 요청 속성 메모 키 */
    private const MEMO = 'g7.template_preview_grant';

    /**
     * 미리보기 저장소를 주입합니다.
     *
     * @param  LayoutPreviewRepositoryInterface  $previews  레이아웃 미리보기 저장소
     */
    public function __construct(private readonly LayoutPreviewRepositoryInterface $previews) {}

    /**
     * 셸 요청이 미리보기면 그 토큰의 템플릿을 돌려줍니다 (요청 안 메모 — 컴포저와 셸 라우트가 같은 답을 쓴다).
     *
     * @param  Request  $request  셸 요청
     * @param  string  $type  셸 템플릿 종류 (user|admin)
     * @return array{identifier: string, token: string, inactive: bool, expires_at: mixed}|null 미리보는 템플릿 (미리보기 셸이 아니거나 토큰이 무효면 null)
     */
    private function shellPreview(Request $request, string $type): ?array
    {
        $key = self::MEMO.'.shell.'.$type;
        if ($request->attributes->has($key)) {
            return $request->attributes->get($key);
        }

        $result = null;
        $pattern = $type === 'admin' ? '#^/admin/preview/([^/]+)$#' : '#^/preview/([^/]+)$#';
        if (preg_match($pattern, '/'.ltrim($request->getPathInfo(), '/'), $m)) {
            $preview = $this->validPreview($m[1]);
            $template = $preview?->template;
            if ($template instanceof Template && $template->type === $type && $this->isInstalledStatus($template->status)) {
                $result = [
                    'identifier' => $template->identifier,
                    'token' => $preview->token,
                    'inactive' => $template->status === ExtensionStatus::Inactive->value,
                    'expires_at' => $preview->expires_at,
                ];
            }
        }

        $request->attributes->set($key, $result);

        return $result;
    }

    /**
     * 셸 요청이 미리보기면 그 토큰의 템플릿 식별자를 돌려줍니다 — 셸 컴포저가 부팅 템플릿으로 쓴다.
     *
     * @param  Request  $request  셸 요청
     * @param  string  $type  셸 템플릿 종류 (user|admin)
     * @return string|null 미리보는 템플릿 식별자 (미리보기 셸이 아니거나 토큰이 무효면 null — 셸은 활성 템플릿)
     */
    public function shellTemplateFor(Request $request, string $type): ?string
    {
        return $this->shellPreview($request, $type)['identifier'] ?? null;
    }

    /**
     * 비활성 템플릿 미리보기 셸 응답에 자원 허가 쿠키를 붙입니다 — 셸 라우트가 응답을 만든 뒤 부른다.
     *
     * 뷰 컴포저 안에서 쿠키를 대기열에 넣으면 셸 응답에 실리지 않는 경로가 있어(실측) 응답 객체에 직접 붙인다.
     * 활성 템플릿 미리보기·일반 셸에는 아무것도 하지 않는다.
     *
     * @param  Request  $request  셸 요청
     * @param  SymfonyResponse  $response  셸 응답
     * @param  string  $type  셸 템플릿 종류 (user|admin)
     * @return SymfonyResponse 같은 응답
     */
    public function attachShellCookie(Request $request, SymfonyResponse $response, string $type): SymfonyResponse
    {
        $preview = $this->shellPreview($request, $type);
        if ($preview === null || ! $preview['inactive']) {
            return $response;
        }

        $minutes = max(1, (int) ceil(now()->diffInSeconds($preview['expires_at'], false) / 60));
        $response->headers->setCookie(Cookie::make(self::COOKIE, $preview['token'], $minutes, self::COOKIE_PATH, null, $request->isSecure(), true, false, 'lax'));

        return $response;
    }

    /**
     * 이 요청이 비활성 템플릿의 자원을 받을 수 있는지 판정합니다 — 편집기 허가나 미리보기 토큰이 유효하고 그 템플릿을 가리킬 때만.
     *
     * @param  string  $identifier  요청한 템플릿 식별자
     * @return bool 허가 여부
     */
    public function allowsInactive(string $identifier): bool
    {
        if (! app()->bound('request')) {
            return false;
        }

        $request = request();
        if ($this->hasEditorGrant($request, $identifier)) {
            return true;
        }

        $token = $request->cookies->get(self::COOKIE);
        if (! is_string($token) || $token === '') {
            return false;
        }

        $memo = $request->attributes->get(self::MEMO);
        if (! is_array($memo) || ($memo['token'] ?? null) !== $token) {
            $memo = ['token' => $token, 'identifier' => $this->validPreview($token)?->template?->identifier];
            $request->attributes->set(self::MEMO, $memo);
        }

        return $memo['identifier'] !== null && $memo['identifier'] === $identifier;
    }

    /**
     * 비활성 템플릿을 시각 편집기로 여는 관리자에게 줄 자원 허가 쿠키를 만듭니다. (호출부가 편집 권한을 확인한다)
     *
     * @param  Request  $request  편집기 자산 요청
     * @param  string  $identifier  템플릿 식별자
     * @return \Symfony\Component\HttpFoundation\Cookie 서명한 쿠키
     */
    public function editorCookie(Request $request, string $identifier): \Symfony\Component\HttpFoundation\Cookie
    {
        $expires = now()->addMinutes(self::EDITOR_MINUTES)->getTimestamp();

        return Cookie::make(
            CoreNecessaryStorage::TEMPLATE_EDITOR_COOKIE_PREFIX.$identifier,
            $expires.'.'.$this->editorSignature($identifier, $expires),
            self::EDITOR_MINUTES,
            AssetUrl::sitePath(self::COOKIE_PATH),
            null,
            $request->isSecure(),
            true,
            false,
            'lax',
        );
    }

    /**
     * 이 요청에 그 템플릿의 유효한 편집기 허가가 실렸는지 봅니다.
     *
     * @param  Request  $request  자원 요청
     * @param  string  $identifier  템플릿 식별자
     * @return bool 허가 여부
     */
    private function hasEditorGrant(Request $request, string $identifier): bool
    {
        $value = $request->cookies->get(CoreNecessaryStorage::TEMPLATE_EDITOR_COOKIE_PREFIX.$identifier);
        if (! is_string($value) || ! preg_match('/^(\d{10})\.([0-9a-f]{64})$/', $value, $m)) {
            return false;
        }

        return (int) $m[1] > now()->getTimestamp()
            && hash_equals($this->editorSignature($identifier, (int) $m[1]), $m[2]);
    }

    /**
     * 편집기 허가의 서명을 만듭니다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @param  int  $expires  만료 시각(유닉스 초)
     * @return string HMAC 서명
     */
    private function editorSignature(string $identifier, int $expires): string
    {
        return hash_hmac('sha256', "template-editor|{$identifier}|{$expires}", (string) config('app.key'));
    }

    /**
     * 유효(형식·만료)한 미리보기를 찾습니다.
     *
     * @param  string  $token  미리보기 토큰
     * @return TemplateLayoutPreview|null 미리보기 (없거나 만료면 null)
     */
    private function validPreview(string $token): ?TemplateLayoutPreview
    {
        if (! Str::isUuid($token)) {
            return null;
        }

        return $this->previews->findByToken($token);
    }

    /**
     * 설치된(활성·비활성) 템플릿 상태인지 봅니다.
     *
     * @param  string|null  $status  템플릿 상태
     * @return bool 설치 상태 여부
     */
    private function isInstalledStatus(?string $status): bool
    {
        return in_array($status, [ExtensionStatus::Active->value, ExtensionStatus::Inactive->value], true);
    }
}
