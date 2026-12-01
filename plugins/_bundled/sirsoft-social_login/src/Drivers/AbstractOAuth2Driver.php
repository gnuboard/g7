<?php

namespace Plugins\Sirsoft\SocialLogin\Drivers;

use App\Exceptions\OutboundRedirectBlockedException;
use App\Support\LocalizedValue;
use App\Support\OutboundRedirectGuard;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Plugins\Sirsoft\SocialLogin\Contracts\ProviderDriverInterface;
use Plugins\Sirsoft\SocialLogin\DTO\AuthorizationRequest;
use Plugins\Sirsoft\SocialLogin\DTO\NormalizedProfile;
use Plugins\Sirsoft\SocialLogin\DTO\TokenSet;
use Plugins\Sirsoft\SocialLogin\Exceptions\ProviderException;
use Plugins\Sirsoft\SocialLogin\Models\SocialAccount;
use Plugins\Sirsoft\SocialLogin\Models\SocialLoginProvider;
use Plugins\Sirsoft\SocialLogin\Models\SocialLoginWebhookEvent;
use Plugins\Sirsoft\SocialLogin\Support\Jwt\Base64Url;
use Plugins\Sirsoft\SocialLogin\Support\OutboundUrl;

/**
 * OAuth 2.0 인가 코드 흐름 공통 구현.
 *
 * 제공자별 드라이버는 주소(`defaultEndpoints`)와 프로필 정규화(`normalizeProfile`)만 채우고, 다른 부분은
 * 필요할 때만 덮어쓴다. 주소는 설정 `extra.endpoint_override` 가 있으면 그 값을 먼저 쓴다 — 모의 제공자가
 * 실제 드라이버를 그대로 쓰면서 주소만 바꾸는 통로다.
 *
 * @since 1.0.0
 */
abstract class AbstractOAuth2Driver implements ProviderDriverInterface
{
    /** 외부 요청 제한 시간(초) */
    protected const HTTP_TIMEOUT_SECONDS = 10;

    /** @var array<string, mixed> 정규화한 설정 */
    protected array $config = [];

    /**
     * 기본 주소를 반환합니다.
     *
     * @return array<string, string|null> authorize·token·userinfo·revoke·jwks·issuer
     */
    abstract protected function defaultEndpoints(): array;

    /**
     * 프로필 응답을 정규화합니다.
     *
     * @param  array<string, mixed>  $body  프로필 응답 본문
     * @param  TokenSet  $tokens  토큰
     * @param  AuthorizationRequest  $req  시작 정보
     * @return NormalizedProfile 정규화 프로필
     *
     * @throws ProviderException 제공자 사용자 ID 가 없을 때
     */
    abstract protected function normalizeProfile(array $body, TokenSet $tokens, AuthorizationRequest $req): NormalizedProfile;

    /**
     * 제공자 키를 반환합니다.
     *
     * @return string 제공자 키
     */
    public function key(): string
    {
        return (string) ($this->config['key'] ?? $this->driverName());
    }

    /**
     * 드라이버 이름을 반환합니다.
     *
     * @return string 드라이버 이름 (kakao·naver·google·facebook·oidc)
     */
    abstract public function driverName(): string;

    /**
     * 표시 이름을 반환합니다.
     *
     * @param  string|null  $locale  로케일
     * @return string 표시 이름
     */
    public function label(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $label = $this->config['label'] ?? [];

        return LocalizedValue::pick($label, $locale, false) ?? $this->key();
    }

    /**
     * 지원 기능을 반환합니다.
     *
     * @return array<string, mixed> 지원 기능
     */
    public function supports(): array
    {
        return [
            'pkce' => true,
            'oidc' => false,
            'refresh' => true,
            'revoke' => false,
            'webhook' => false,
            'callback_methods' => ['GET'],
        ];
    }

    /**
     * 설정 화면 자격증명 필드 정의를 반환합니다.
     *
     * @return array<int, array<string, mixed>> 필드 정의
     */
    public function credentialSchema(): array
    {
        return [
            ['key' => 'client_id', 'type' => 'text', 'required' => true, 'label' => ['ko' => '클라이언트 ID', 'en' => 'Client ID']],
            ['key' => 'client_secret', 'type' => 'secret', 'required' => true, 'label' => ['ko' => '클라이언트 비밀값', 'en' => 'Client Secret']],
        ];
    }

    /**
     * 콜백 주소 주의사항 다국어 키를 반환합니다.
     *
     * @return array<int, string> 다국어 키
     */
    public function redirectNotes(): array
    {
        return ['sirsoft-social_login::messages.redirect_notes.exact_match'];
    }

    /**
     * 설정을 입힌 새 인스턴스를 반환합니다.
     *
     * @param  SocialLoginProvider|array<string, mixed>  $config  제공자 행 또는 설정 배열
     * @return static 설정된 드라이버
     */
    public function withConfig(SocialLoginProvider|array $config): static
    {
        $clone = clone $this;

        if ($config instanceof SocialLoginProvider) {
            $unreadable = [];
            $clientSecret = self::readSecret($config, 'client_secret', $unreadable);
            $adminKey = self::readSecret($config, 'admin_key', $unreadable);
            $config = array_merge($config->attributesToArray(), [
                'client_secret' => $clientSecret,
                'admin_key' => $adminKey,
                'unreadable_secrets' => $unreadable,
            ]);
        }

        $clone->config = $config;

        return $clone;
    }

    /**
     * 암호화된 비밀값을 풉니다 — 앱 키가 바뀌어 풀 수 없으면 null 로 두고 그 칸 이름을 `$unreadable` 에 더합니다.
     *
     * 예외를 그대로 올리면 레지스트리가 드라이버 목록을 만들다 멈춰 로그인 버튼·설정·진단 화면이 모두 500 이 된다.
     * 풀지 못한 비밀값이 필요한 순간(토큰 요청·웹훅 서명 검증)에는 {@see self::clientSecret()} 이 `credentials_unreadable` 로
     * 멈춘다 — 비밀값 없이 요청해 엉뚱한 「클라이언트 오류」로 보이지 않게.
     *
     * @param  SocialLoginProvider  $row  제공자 행
     * @param  string  $field  비밀값 컬럼
     * @param  array<int, string>  $unreadable  풀지 못한 칸 이름 (참조로 더한다)
     * @return string|null 비밀값
     */
    private static function readSecret(SocialLoginProvider $row, string $field, array &$unreadable): ?string
    {
        try {
            return $row->getAttribute($field);
        } catch (DecryptException) {
            Log::warning('[sirsoft-social_login] 제공자 비밀값을 풀 수 없습니다 — 앱 키가 바뀌었으면 비밀값을 다시 입력하세요.', ['provider' => $row->key, 'field' => $field]);
            $unreadable[] = $field;

            return null;
        }
    }

    /**
     * 저장돼 있으나 풀지 못한 비밀값 칸 이름을 반환합니다 (앱 키 교체 뒤 다시 입력하기 전).
     *
     * @return array<int, string> 칸 이름 (client_secret · admin_key)
     */
    public function unreadableSecrets(): array
    {
        return array_values($this->config['unreadable_secrets'] ?? []);
    }

    /**
     * 비밀값이 아닌 제공자 설정 값 하나를 반환합니다 (가입 허용·이메일 정책·버튼 모양 등).
     *
     * 테이블에 행이 없는 제공자(모의 제공자처럼 확장이 등록한 것)도 같은 정책 판정을 받게 한다. 자격증명은 돌려주지 않는다.
     *
     * @param  string  $name  설정 이름
     * @param  mixed  $default  없을 때 값
     * @return mixed 설정 값
     */
    public function setting(string $name, mixed $default = null): mixed
    {
        if (in_array($name, ['client_secret', 'admin_key'], true)) {
            return $default;
        }

        return $this->config[$name] ?? $default;
    }

    /**
     * 클라이언트 비밀값을 반환합니다.
     *
     * @return string 비밀값
     *
     * @throws ProviderException 저장된 비밀값을 풀 수 없음(`credentials_unreadable`)
     */
    public function clientSecret(): string
    {
        if (in_array('client_secret', $this->unreadableSecrets(), true)) {
            throw new ProviderException('credentials_unreadable');
        }

        return (string) ($this->config['client_secret'] ?? '');
    }

    /**
     * 주소 하나를 반환합니다 — 설정 덮어쓰기가 있으면 그 값.
     *
     * @param  string  $name  authorize·token·userinfo·revoke·jwks·issuer
     * @return string|null 주소
     */
    public function endpoint(string $name): ?string
    {
        $override = $this->config['extra']['endpoint_override'][$name] ?? null;
        if (is_string($override) && $override !== '') {
            return $override;
        }

        return $this->defaultEndpoints()[$name] ?? null;
    }

    /**
     * 요청 범위 목록을 반환합니다.
     *
     * @return array<int, string> 범위 목록
     */
    protected function scopes(): array
    {
        $scopes = $this->config['scopes'] ?? null;

        return is_array($scopes) && $scopes !== [] ? array_values($scopes) : $this->defaultScopes();
    }

    /**
     * 기본 요청 범위를 반환합니다.
     *
     * @return array<int, string> 범위 목록
     */
    protected function defaultScopes(): array
    {
        return [];
    }

    /**
     * 인가 화면 주소를 만듭니다.
     *
     * @param  AuthorizationRequest  $req  시작 정보
     * @return string 인가 주소
     */
    public function authorizeUrl(AuthorizationRequest $req): string
    {
        $query = [
            'response_type' => 'code',
            'client_id' => (string) ($this->config['client_id'] ?? ''),
            'redirect_uri' => $req->callbackUrl,
            'state' => $req->state,
        ];

        $scopes = $this->scopes();
        if ($scopes !== []) {
            $query['scope'] = implode(' ', $scopes);
        }

        if ($req->codeVerifier !== null && $this->supports()['pkce']) {
            $query['code_challenge'] = Base64Url::encode(hash('sha256', $req->codeVerifier, true));
            $query['code_challenge_method'] = 'S256';
        }

        if ($req->nonce !== null) {
            $query['nonce'] = $req->nonce;
        }

        $query += $this->extraAuthorizeParams($req);

        if ($req->reconsent) {
            $query = array_merge($query, $this->reconsentParams($query));
        }

        $base = (string) $this->endpoint('authorize');

        return $base.(str_contains($base, '?') ? '&' : '?').http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * 제공자별 추가 인가 파라미터를 반환합니다.
     *
     * @param  AuthorizationRequest  $req  시작 정보
     * @return array<string, string> 추가 파라미터
     */
    protected function extraAuthorizeParams(AuthorizationRequest $req): array
    {
        return [];
    }

    /**
     * 동의 화면을 다시 띄워 달라는 인가 파라미터를 반환합니다.
     *
     * 회원이 처음 동의할 때 이메일 제공을 끄면 제공자는 같은 앱의 다음 로그인에 동의 화면을 다시 보여 주지 않는다. 로그인 화면의
     * 재동의 단추로 시작한 왕복(`AuthorizationRequest::$reconsent`)에만 붙는다. 기본값은 OpenID Connect 의 `prompt=consent` 이고,
     * 다른 방식을 쓰는 제공자는 재정의한다. 돌려준 키는 기존 파라미터를 덮어쓴다.
     *
     * @param  array<string, string>  $query  지금까지 만든 인가 파라미터
     * @return array<string, string> 덧붙이거나 덮어쓸 파라미터
     */
    protected function reconsentParams(array $query): array
    {
        return ['prompt' => 'consent'];
    }

    /**
     * 인가 코드를 토큰으로 바꿉니다.
     *
     * @param  string  $code  인가 코드
     * @param  AuthorizationRequest  $req  시작 정보
     * @return TokenSet 토큰
     *
     * @throws ProviderException 교환 실패
     */
    public function exchangeCode(string $code, AuthorizationRequest $req): TokenSet
    {
        $params = [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $req->callbackUrl,
            'client_id' => (string) ($this->config['client_id'] ?? ''),
            'client_secret' => $this->clientSecret(),
        ];

        if ($req->codeVerifier !== null && $this->supports()['pkce']) {
            $params['code_verifier'] = $req->codeVerifier;
        }

        $params += $this->extraTokenParams($req);

        $this->assertOutboundUrl((string) $this->endpoint('token'), 'token_exchange_failed');

        $response = $this->send(fn () => $this->http()->asForm()->post((string) $this->endpoint('token'), $params), 'token_exchange_failed');

        return $this->tokenSetFrom($response, 'token_exchange_failed');
    }

    /**
     * 제공자가 토큰 발급 요청에 더 요구하는 값을 반환합니다 (기본 없음 — 공통 값은 덮어쓰지 않는다).
     *
     * @param  AuthorizationRequest  $req  시작 정보
     * @return array<string, string> 추가 요청 값
     */
    protected function extraTokenParams(AuthorizationRequest $req): array
    {
        return [];
    }

    /**
     * 토큰 응답을 검사해 정규화합니다.
     *
     * 오류가 200 으로 오는 제공자(네이버)도 있어 상태 코드와 본문을 함께 본다.
     *
     * @param  Response  $response  응답
     * @param  string  $fallbackCode  기본 오류 코드
     * @return TokenSet 토큰
     *
     * @throws ProviderException 오류 응답
     */
    protected function tokenSetFrom(Response $response, string $fallbackCode): TokenSet
    {
        $body = $response->json();
        if (! $response->successful() || ! is_array($body) || isset($body['error']) || empty($body['access_token'])) {
            throw $this->errorFrom($response, $fallbackCode);
        }

        return TokenSet::fromResponse($body);
    }

    /**
     * 프로필을 가져와 정규화합니다.
     *
     * @param  TokenSet  $tokens  토큰
     * @param  AuthorizationRequest  $req  시작 정보
     * @param  array<string, mixed>  $callbackInput  콜백 입력
     * @return NormalizedProfile 정규화 프로필
     *
     * @throws ProviderException 조회 실패
     */
    public function fetchProfile(TokenSet $tokens, AuthorizationRequest $req, array $callbackInput = []): NormalizedProfile
    {
        $this->assertOutboundUrl((string) $this->endpoint('userinfo'), 'profile_fetch_failed');

        $response = $this->send(
            fn () => $this->http()->withToken($tokens->accessToken)->get((string) $this->endpoint('userinfo')),
            'profile_fetch_failed',
        );

        $body = $response->json();
        if (! $response->successful() || ! is_array($body)) {
            throw $this->errorFrom($response, 'profile_fetch_failed');
        }

        return $this->normalizeProfile($body, $tokens, $req);
    }

    /**
     * 제공자 쪽 연결을 끊습니다 (기본: 지원하지 않음).
     *
     * @param  TokenSet  $tokens  토큰
     * @param  SocialAccount  $account  연결
     * @return bool 성공 여부
     */
    public function revoke(TokenSet $tokens, SocialAccount $account): bool
    {
        return false;
    }

    /**
     * 웹훅 요청을 검증합니다 (기본: 지원하지 않음).
     *
     * @param  Request  $request  웹훅 요청
     * @return SocialLoginWebhookEvent|null 이벤트
     */
    public function verifyWebhook(Request $request): ?SocialLoginWebhookEvent
    {
        return null;
    }

    /**
     * 공통 HTTP 클라이언트를 만듭니다.
     *
     * @return PendingRequest 클라이언트
     */
    protected function http(): PendingRequest
    {
        $client = Http::timeout(self::HTTP_TIMEOUT_SECONDS)->acceptJson()
            // 최초 주소만 검사하면 302 로 내부 주소를 가리키는 제공자에 뚫린다 — 매 홉 같은 판정을 다시 받는다.
            // 이 한 곳이 모든 제공자 호출(토큰 교환·프로필·discovery)의 통로다.
            ->withOptions(OutboundRedirectGuard::options(
                fn (string $hop): bool => $this->isAllowedOutboundUrl($hop),
            ));

        // 모의 제공자는 이 사이트 자신을 부른다. 개발 환경의 자체 서명 인증서에서 TLS 검증이 실패하므로 모의일 때만 끈다.
        // 실제 제공자 요청은 언제나 검증한다.
        return $this->isMock() ? $client->withoutVerifying() : $client;
    }

    /**
     * 이 제공자로 요청을 보내도 되는 주소인지 판정합니다 (최초 주소·리다이렉트 목적지 공통).
     *
     * @param  string  $url  검사할 주소
     * @return bool 보낼 수 있으면 true
     *
     * @since 1.0.2
     */
    public function isAllowedOutboundUrl(string $url): bool
    {
        return OutboundUrl::isAllowed($url, $this->isMock());
    }

    /**
     * 호출 직전에 주소를 다시 검사하고, 허용되지 않으면 제공자 오류로 끊습니다.
     *
     * 관리자 입력(`token_url`·`userinfo_url`)은 저장 검증을 거치지만 옛 데이터·DB 직접 수정이 있고,
     * `jwks_uri`·discovery 안의 주소는 **제공자가 준 값**이라 저장 검증이 아예 닿지 않는다.
     *
     * @param  string  $url  보낼 주소
     * @param  string  $code  차단 시 쓸 오류 코드
     * @return void 반환값 없음
     *
     * @throws ProviderException 허용되지 않는 주소일 때
     *
     * @since 1.0.2
     */
    protected function assertOutboundUrl(string $url, string $code): void
    {
        if (! $this->isAllowedOutboundUrl($url)) {
            throw new ProviderException($code, 'url_not_allowed');
        }
    }

    /**
     * 모의 제공자 설정인지 확인합니다 (`extra.mock` — 모의 리스너만 넣는다).
     *
     * @return bool 모의 제공자면 true
     */
    public function isMock(): bool
    {
        return ($this->config['extra']['mock'] ?? false) === true;
    }

    /**
     * 요청을 보내고 연결 실패를 제공자 오류로 바꿉니다.
     *
     * @param  callable(): Response  $call  요청
     * @param  string  $code  연결 실패 때의 오류 코드
     * @return Response 응답
     *
     * @throws ProviderException 연결 실패
     */
    protected function send(callable $call, string $code): Response
    {
        try {
            return $call();
        } catch (OutboundRedirectBlockedException $e) {
            // ConnectionException 보다 **앞에서** 잡는다 — 뒤에 두면 「연결 실패」로 뭉개져 운영자가
            // 왜 막혔는지 알 수 없다. 차단된 주소는 로그에만 남기고 응답에는 싣지 않는다.
            Log::warning('[social_login] 허용되지 않는 리다이렉트로 제공자 호출을 중단했습니다', [
                'provider' => $this->key(),
                'blocked_url' => $e->url,
            ]);

            throw new ProviderException($code, 'redirect_blocked', null, $e);
        } catch (ConnectionException $e) {
            throw new ProviderException($code, 'connection_failed', null, $e);
        }
    }

    /**
     * 오류 응답을 제공자 예외로 바꿉니다.
     *
     * 본문의 제공자 코드(카카오 `error_code`, OAuth `error`)를 우선 쓰고, 없으면 기본 코드를 쓴다.
     * 메시지는 제공자가 준 설명을 500자까지만 남긴다(비밀값은 응답 본문에 오지 않는다).
     *
     * @param  Response  $response  응답
     * @param  string  $fallbackCode  기본 오류 코드
     * @return ProviderException 예외
     */
    protected function errorFrom(Response $response, string $fallbackCode): ProviderException
    {
        $body = $response->json();
        $body = is_array($body) ? $body : [];

        $code = $body['error_code'] ?? $body['error'] ?? null;
        $code = is_scalar($code) && (string) $code !== '' ? (string) $code : $fallbackCode;
        $message = $body['error_description'] ?? $body['msg'] ?? $body['message'] ?? '';

        return new ProviderException($code, mb_substr(is_scalar($message) ? (string) $message : '', 0, 500), $response->status());
    }

    /**
     * 제공자 사용자 ID 를 문자열로 읽고, 없으면 실패시킵니다.
     *
     * @param  mixed  $value  원본 ID (정수 ID 도 문자열로)
     * @return string 제공자 사용자 ID
     *
     * @throws ProviderException ID 가 없을 때
     */
    protected function requireId(mixed $value): string
    {
        if (is_int($value)) {
            $value = (string) $value;
        } elseif (is_float($value)) {
            // PHP 정수 범위를 넘어 실수로 디코딩된 ID — 지수 표기 없이 정수 자릿수로 쓴다.
            $value = number_format($value, 0, '', '');
        }

        $id = NormalizedProfile::str($value);
        if ($id === null) {
            throw new ProviderException('profile_missing_id');
        }

        return $id;
    }
}
