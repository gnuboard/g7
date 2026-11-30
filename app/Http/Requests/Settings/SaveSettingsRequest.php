<?php

// audit:allow api-doc-coverage 609 후속 — 검증 오류 문구에 쓰는 항목 이름(attributes)만 더했다. 라우트, 요청 키, 검증 규칙, 응답 모양은 그대로이고 API 문서는 오류 문구 원문을 싣지 않아 반영할 표면이 없다.

namespace App\Http\Requests\Settings;

use App\Contracts\Repositories\ConfigRepositoryInterface;
use App\Enums\PasswordExpiryAction;
use App\Enums\PasswordExpiryScope;
use App\Extension\Consent\ConsentManager;
use App\Extension\HookManager;
use App\Http\Requests\Admin\Analytics\Concerns\HasAnalyticsSettingsRules;
use App\Models\Attachment;
use App\Rules\ConnectionEndpointUrl;
use App\Rules\ConnectionHost;
use App\Rules\ContentCustomTagsRule;
use App\Rules\CspSourceHost;
use App\Rules\EmbedCustomProviderRule;
use App\Rules\IpOrCidr;
use App\Rules\MemberDisplayNameSettings;
use App\Rules\ValidOutboundProxyUrl;
use App\Search\Engines\DatabaseFulltextEngine;
use App\Services\DriverRegistryService;
use App\Services\EmailDomainPolicyService;
use App\Services\Queue\QueueWorkerRegistry;
use App\Services\RegistrationRoleResolver;
use App\Services\SettingsService;
use App\Support\AllowedExtensions;
use App\Support\Content\EmbedProviderRegistry;
use App\Support\Csp\CspPolicyBuilder;
use App\Support\EnvPriority;
use App\Support\Favicon\FaviconPolicy;
use App\Support\FileServing\FileDelegation;
use App\Support\IpAccessMatcher;
use App\Support\PhpExtensionProbe;
use App\Support\SearchScopes;
use App\Support\ThumbnailDiskOptions;
use App\Thumbnails\DTO\ThumbnailSpec;
use App\Thumbnails\ThumbnailPresetRegistry;
use App\Thumbnails\ThumbnailStore;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveSettingsRequest extends FormRequest
{
    use HasAnalyticsSettingsRules;

    /**
     * 지원되는 메일러 목록
     */
    private const SUPPORTED_MAILERS = ['smtp', 'mailgun', 'ses'];

    /**
     * 지원되는 암호화 방식 목록
     */
    private const SUPPORTED_ENCRYPTIONS = ['tls', 'ssl', ''];

    /**
     * S3 리전 형식 (AWS 리전 코드 + S3 호환 스토리지 임의값 허용 — R2 의 `auto` 등)
     */
    private const S3_REGION_FORMAT = 'regex:/^[a-z0-9-]+$/';

    /**
     * 지원되는 캐시 드라이버 목록
     */
    private const SUPPORTED_CACHE_DRIVERS = ['file', 'redis', 'memcached'];

    /**
     * 지원되는 세션 드라이버 목록
     */
    private const SUPPORTED_SESSION_DRIVERS = ['file', 'database', 'redis'];

    /**
     * 지원되는 큐 드라이버 목록
     */
    private const SUPPORTED_QUEUE_DRIVERS = ['sync', 'database', 'redis'];

    /**
     * 지원되는 웹소켓 프로토콜 목록
     */
    private const SUPPORTED_WEBSOCKET_SCHEMES = ['http', 'https'];

    /**
     * 지원되는 로그 드라이버 목록
     */
    private const SUPPORTED_LOG_DRIVERS = ['single', 'daily'];

    /**
     * 지원되는 로그 레벨 목록
     */
    private const SUPPORTED_LOG_LEVELS = ['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'];

    /**
     * IP 접근 제한 — 허용 IP 목록 하나(관리자 영역·규칙 공용)에 담을 수 있는 최대 항목 수
     */
    private const IP_LIST_MAX = 100;

    /**
     * CSP 추가 허용 호스트 최대 개수 (공개 #158).
     */
    private const CSP_HOST_LIST_MAX = 50;

    /**
     * IP 접근 제한 — 라우트별 규칙 최대 개수
     */
    private const IP_RULES_MAX = 50;

    /**
     * IP 접근 제한 — 규칙 URI 패턴·메모 최대 길이
     */
    private const IP_RULE_TEXT_MAX = 255;

    /**
     * 보안 탭의 정수 키 (정수 문자열 정규화 대상) — 로그인 보안·비밀번호 정책·활동 로그 보관
     */
    private const SECURITY_INTEGER_FIELDS = [
        // 같은 탭의 기존 숫자 칸 — 빠지면 화면에서 고친 값이 문자열 '45' 로 저장되고, 토큰 유지시간 '0'(무한대)은
        // 「0 은 허용」 조건(정수 비교)을 못 넘어 422 가 된다(전수 실측 O-2).
        'auth_token_lifetime',
        'max_login_attempts',
        'login_lockout_time',
        'password_reset_rate_limit_per_minute',
        'register_rate_limit_per_minute',
        // 실시간 중복 확인 요청 한도(7.2.2)
        'register_check_rate_limit_per_minute',
        // 기존 키지만 비밀번호 정책 카드의 같은 숫자 칸이다 — 빠지면 이 칸만 문자열 '10' 으로 저장된다.
        'password_min_length',
        'password_repeated_chars_length',
        'password_sequential_chars_length',
        'password_reuse_count',
        'password_expiry_days',
        'password_expiry_notice_days',
        'password_expiry_remind_days',
        'password_expiry_batch_size',
        'activity_log_retention_days',
    ];

    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool 권한 체크는 permission 미들웨어 체인이 담당하므로 항상 true 반환
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 검증 전 입력 데이터를 정규화합니다.
     *
     * site_logo 필드가 Attachment 객체 배열로 전송될 수 있으므로
     * 정수 ID 배열로 변환합니다.
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        // 사용자 화면 URL — 앞뒤 공백·끝 슬래시를 떼어 저장한다(주소 헬퍼가 경로를 붙일 때 `//` 가 생기지 않게)
        $userScreenUrl = $this->input('general.user_screen_url');
        if (is_string($userScreenUrl)) {
            $this->merge([
                'general' => array_merge($this->input('general', []), [
                    'user_screen_url' => rtrim(trim($userScreenUrl), '/'),
                ]),
            ]);
        }

        $siteLogo = $this->input('general.site_logo');

        if (is_array($siteLogo)) {
            $this->merge([
                'general' => array_merge($this->input('general', []), [
                    'site_logo' => array_map(
                        fn ($item) => is_array($item) ? ($item['id'] ?? $item) : $item,
                        $siteLogo
                    ),
                ]),
            ]);
        }

        // 사이트 파비콘도 동일하게 첨부 객체 배열 → 정수 ID 배열로 정규화
        $siteFavicon = $this->input('general.site_favicon');

        if (is_array($siteFavicon)) {
            $this->merge([
                'general' => array_merge($this->input('general', []), [
                    'site_favicon' => array_map(
                        fn ($item) => is_array($item) ? ($item['id'] ?? $item) : $item,
                        $siteFavicon
                    ),
                ]),
            ]);
        }

        // 사이트 기본 OG 이미지도 동일하게 첨부 객체 배열 → 정수 ID 배열로 정규화
        $ogImageDefault = $this->input('seo.og_image_default');

        if (is_array($ogImageDefault)) {
            $this->merge([
                'seo' => array_merge($this->input('seo', []), [
                    'og_image_default' => array_map(
                        fn ($item) => is_array($item) ? ($item['id'] ?? $item) : $item,
                        $ogImageDefault
                    ),
                ]),
            ]);
        }

        // GeoIP 토글 필드: 신규 필드라 초기값이 settings에 없을 수 있음.
        // Toggle 컴포넌트가 undefined → true 전환 시 비표준 타입을 보낼 수 있으므로
        // boolean으로 명시 캐스팅하여 Laravel boolean 검증 호환 보장.
        $this->castAdvancedBooleanFields([
            'advanced.geoip_enabled',
            'advanced.geoip_auto_update_enabled',
        ]);

        $this->normalizeAllowedExtensions();
        $this->normalizeSiteUrl();
        $this->normalizeNonEmptyExtensionLists();
        $this->normalizeIpRestrictionLists();
        $this->normalizeBlockedEmailDomains();
        $this->normalizeStaleRegistrationExtraRole();
        $this->normalizeCspHostList();
        $this->normalizePrivacyIntegerFields();
        $this->normalizeSecurityIntegerFields();
        $this->normalizeConsentProvider();
        $this->normalizeFileDelegationPrefix();
    }

    /**
     * 웹서버 파일 위임 접두사(`drivers.file_delegation_accel_prefix`)를 다듬습니다.
     *
     * 앞뒤 공백을 떼고 끝에 `/` 가 없으면 붙인다 — 운영자가 `/_g7_sendfile` 처럼 적어도 매핑(`X-Accel-Mapping`)과
     * nginx `location` 이 같은 모양이 되게 한다. 문자열이 아닌 값·빈 값은 검증 규칙이 판정한다.
     *
     * @return void 입력을 제자리에서 고친다
     */
    private function normalizeFileDelegationPrefix(): void
    {
        $prefix = $this->input('drivers.file_delegation_accel_prefix');

        if (! is_string($prefix)) {
            return;
        }

        $this->merge([
            'drivers' => array_merge((array) $this->input('drivers', []), [
                'file_delegation_accel_prefix' => FileDelegation::normalizeAccelPrefix($prefix),
            ]),
        ]);
    }

    /**
     * 사이트 주소(`general.site_url`)의 후행 슬래시를 저장 전에 걷어냅니다.
     *
     * 운영자가 `https://example.com/g7/` 로 적으면 그 값에 `/path` 를 잇는 소비처마다 `//` 가
     * 생긴다. 소비처에서 걷어내면 한 곳이 빠지고, 저장 경로 진입 전 한 곳에서 걷어내면 그 형태가
     * 설정 파일에 남지 않는다. 문자열이 아닌 값은 검증 규칙이 판정한다.
     *
     * @return void 입력을 제자리에서 고친다
     */
    private function normalizeSiteUrl(): void
    {
        $general = $this->input('general');

        if (! is_array($general) || ! is_string($general['site_url'] ?? null)) {
            return;
        }

        $general['site_url'] = rtrim(trim($general['site_url']), '/');

        $this->merge(['general' => $general]);
    }

    /**
     * 보안 탭 비밀번호 정책 정수 키의 숫자 문자열을 정수로 정규화합니다.
     *
     * 개인정보 탭(`normalizePrivacyIntegerFields`)과 같은 이유다 — 숫자 입력칸이 보낸 `"3"` 이
     * 그대로 저장되면 기본값(정수)과 저장값(문자열)의 타입이 갈린다. 빈 문자열·비수치는 남겨
     * 검증이 잡게 한다.
     *
     * @return void 입력을 제자리에서 고친다
     */
    private function normalizeSecurityIntegerFields(): void
    {
        $security = $this->input('security');

        if (! is_array($security)) {
            return;
        }

        $changed = false;

        foreach (self::SECURITY_INTEGER_FIELDS as $field) {
            if (! array_key_exists($field, $security)) {
                continue;
            }

            $value = $security[$field];

            if (is_string($value) && $value !== '' && ctype_digit($value)) {
                $security[$field] = (int) $value;
                $changed = true;
            }
        }

        if ($changed) {
            $this->merge(['security' => $security]);
        }
    }

    /**
     * 동의 관리 제공자 선택값의 빈 값을 빈 문자열로 되돌립니다.
     *
     * 전역 `ConvertEmptyStringsToNull` 이 「자동」(빈 문자열)을 null 로 바꾼다. 그대로 저장하면
     * `privacy.json` 에 null 이 남아 기본값("")과 타입이 갈린다(선례: `UpdateSettingRequest`).
     *
     * @return void
     */
    private function normalizeConsentProvider(): void
    {
        $privacy = $this->input('privacy');

        if (! is_array($privacy) || ! array_key_exists('consent_provider', $privacy)) {
            return;
        }

        if ($privacy['consent_provider'] === null) {
            $this->merge(['privacy' => array_merge($privacy, ['consent_provider' => ''])]);
        }
    }

    /**
     * 보안 탭 비밀번호 정책 정수 키의 검증 규칙을 반환합니다.
     *
     * 경계는 `config('core.settings_limits.security_{key}_min|_max')` 가 SSoT 다 — 화면(`_meta.limits`)과
     * 판독부 클램프도 같은 값을 읽는다.
     *
     * @param  string  $key  security 카테고리 안의 키
     * @return array<int, string> 검증 규칙
     */
    private function securityIntegerRules(string $key): array
    {
        return [
            'nullable',
            'integer',
            'min:'.config("core.settings_limits.security_{$key}_min"),
            'max:'.config("core.settings_limits.security_{$key}_max"),
        ];
    }

    /**
     * 동의 관리 제공자 선택값 규칙을 반환합니다.
     *
     * 허용: 등록된 제공자 id(수집을 꺼 둔 제공자 포함) 또는 지금 저장된 값. 빈 값은 규칙을 타지 않는다.
     *
     * @return \Closure 검증 클로저
     */
    private function consentProviderRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (! is_string($value) || $value === '') {
                return;
            }

            if (array_key_exists($value, app(ConsentManager::class)->registered())) {
                return;
            }

            if ($value === app(ConsentManager::class)->configuredProviderId()) {
                return;
            }

            $fail(__('validation.settings.privacy_consent_provider_unknown'));
        };
    }

    /**
     * 개인정보 탭의 기간 입력을 정수로 정규화합니다.
     *
     * 브라우저의 숫자 입력칸은 값을 **문자열로** 보냅니다. 그대로 저장하면
     * `storage/app/settings/privacy.json` 에 `"100"` 이 찍혀 `defaults.json` 이 선언한 정수 타입과
     * 어긋납니다 — 판독부가 `(int)` 로 캐스팅하므로 동작은 같지만, 같은 파일 안에서 기본값은
     * 숫자이고 저장값은 문자열인 상태가 남아 JSON 을 직접 읽는 소비자가 타입으로 분기할 때
     * 조용히 갈립니다. 형식 검사(`integer`)는 숫자 문자열을 통과시키므로 여기서 맞춰 둡니다.
     *
     * 빈 문자열·비수치는 건드리지 않고 남겨 검증이 잡게 합니다.
     *
     * @return void 입력을 제자리에서 고친다
     */
    private function normalizePrivacyIntegerFields(): void
    {
        $privacy = $this->input('privacy');

        if (! is_array($privacy)) {
            return;
        }

        $changed = false;

        foreach (['withdrawn_retention_days', 'dormant_days', 'dormant_notice_days', 'dormant_withdraw_days'] as $field) {
            if (! array_key_exists($field, $privacy)) {
                continue;
            }

            $value = $privacy[$field];

            if (is_string($value) && $value !== '' && ctype_digit($value)) {
                $privacy[$field] = (int) $value;
                $changed = true;
            }
        }

        // 최근 검색어 범위 행(`search_history_scopes[*].max_count|retention_days`)도 숫자 입력칸이 문자열로 보낸다 (7.1.5)
        if (is_array($privacy['search_history_scopes'] ?? null)) {
            foreach ($privacy['search_history_scopes'] as $index => $row) {
                if (! is_array($row)) {
                    continue;
                }

                foreach (['max_count', 'retention_days'] as $field) {
                    $value = $row[$field] ?? null;

                    if (is_string($value) && $value !== '' && ctype_digit($value)) {
                        $privacy['search_history_scopes'][$index][$field] = (int) $value;
                        $changed = true;
                    }
                }
            }
        }

        if ($changed) {
            $this->merge(['privacy' => $privacy]);
        }
    }

    /**
     * 쓸 수 없게 된 예전 추가 역할 값을 「없음」으로 바꿉니다.
     *
     * 설정 화면은 불러온 값을 그대로 다시 보낸다. 고른 역할이 뒤에 꺼지거나 지워지거나 관리자 권한을 얻으면 그 값은 후보에서
     * 빠지는데, 그대로 검증하면 보안 탭의 다른 설정까지 저장되지 않는다. 보낸 값이 **지금 저장된 값과 같고** 후보가 아닐 때만
     * 빈 값으로 바꾼다 — 새 회원은 이미 user 역할만 받고 있어 동작이 달라지지 않는다. 저장돼 있지 않은 후보 밖 값은
     * 그대로 두어 규칙이 거부하게 한다.
     *
     * @return void 입력을 제자리에서 고친다
     */
    private function normalizeStaleRegistrationExtraRole(): void
    {
        $value = $this->input('security.registration_extra_role');

        if (! is_string($value) || trim($value) === '') {
            return;
        }

        $resolver = app(RegistrationRoleResolver::class);
        $status = $resolver->status();

        if (trim($value) !== (string) ($status['selected'] ?? '') || ($status['usable'] ?? true)) {
            return;
        }

        $this->merge(['security' => array_merge($this->input('security', []), [
            'registration_extra_role' => '',
        ])]);
    }

    /**
     * 가입 금지 메일 도메인 목록을 저장 형태로 정리합니다.
     *
     * 앞뒤 공백·앞 `@`·앞 `*.`·끝 점을 떼고 소문자로 바꾸며, 빈 항목과 중복을 없앤다. 형식 판정은
     * 항목 규칙이 한다(문자열이 아닌 항목은 그대로 남겨 규칙이 거르게 한다).
     *
     * @return void 입력을 제자리에서 고친다
     */
    private function normalizeBlockedEmailDomains(): void
    {
        $domains = $this->input('security.registration_blocked_email_domains');

        if (! is_array($domains)) {
            return;
        }

        $normalized = [];

        foreach ($domains as $domain) {
            $domain = EmailDomainPolicyService::normalizeEntry($domain);

            if ($domain === '' || $domain === null) {
                continue;
            }

            // 중복은 조용히 합친다(대소문자·@ 차이로 같은 항목이 둘 생기지 않게)
            if (is_string($domain)) {
                $normalized[$domain] = $domain;
            } else {
                $normalized[] = $domain;
            }
        }

        $this->merge(['security' => array_merge($this->input('security', []), [
            'registration_blocked_email_domains' => array_values($normalized),
        ])]);
    }

    /**
     * IP 접근 제한 목록(허용·차단·규칙 IP)의 공백·빈 항목·중복을 정리합니다.
     *
     * 태그 입력은 붙여 넣은 값의 앞뒤 공백을 그대로 보낼 수 있다. 그대로 두면 형식 검사에서
     * 떨어져 운영자는 "올바른 IP 를 넣었는데 저장이 안 된다" 로 겪는다. 문자열이 아닌 항목은
     * 건드리지 않고 남겨 형식 검사가 잡게 한다.
     *
     * @return void 입력을 제자리에서 고친다
     */
    private function normalizeIpRestrictionLists(): void
    {
        $security = $this->input('security');

        if (! is_array($security)) {
            return;
        }

        $changed = false;

        foreach (['admin_allowed_ips', 'blocked_ips'] as $listKey) {
            if (is_array($security[$listKey] ?? null)) {
                $security[$listKey] = $this->normalizeIpList($security[$listKey]);
                $changed = true;
            }
        }

        if (is_array($security['ip_restriction_rules'] ?? null)) {
            $security['ip_restriction_rules'] = array_map(function ($rule) {
                if (! is_array($rule)) {
                    return $rule;
                }

                if (is_string($rule['pattern'] ?? null)) {
                    $rule['pattern'] = trim($rule['pattern']);
                }

                if (is_array($rule['ips'] ?? null)) {
                    $rule['ips'] = $this->normalizeIpList($rule['ips']);
                }

                return $rule;
            }, array_values($security['ip_restriction_rules']));
            $changed = true;
        }

        if ($changed) {
            $this->merge(['security' => $security]);
        }
    }

    /**
     * CSP 추가 허용 호스트 목록을 정리합니다 (공개 #158).
     *
     * 앞뒤 공백 제거·소문자화·빈 항목 제거·중복 제거(순서 유지). 형식 판정은 규칙
     * ({@see CspSourceHost})이 맡는다 — 여기서는 같은 호스트가 대소문자만 달라 두 번 저장되지 않게 한다.
     * 스크립트 호스트와 스타일 호스트(7.1.6) 두 키를 같은 방식으로 다룬다.
     *
     * @return void 입력을 제자리에서 고친다
     */
    private function normalizeCspHostList(): void
    {
        $security = $this->input('security');

        if (! is_array($security)) {
            return;
        }

        $changed = false;

        foreach (['csp_extra_script_hosts', 'csp_extra_style_hosts'] as $key) {
            if (! is_array($security[$key] ?? null)) {
                continue;
            }

            $hosts = [];

            foreach ($security[$key] as $host) {
                if ($host === null) {
                    continue;
                }

                if (is_string($host)) {
                    $host = strtolower(trim($host));

                    if ($host === '') {
                        continue;
                    }
                }

                if (! in_array($host, $hosts, true)) {
                    $hosts[] = $host;
                }
            }

            $security[$key] = $hosts;
            $changed = true;
        }

        if ($changed) {
            $this->merge(['security' => $security]);
        }
    }

    /**
     * IP 목록 하나를 정리합니다 (앞뒤 공백 제거·빈 항목 제거·중복 제거, 순서 유지).
     *
     * 빈 항목에는 `null` 도 포함한다 — 전역 ConvertEmptyStringsToNull 미들웨어가 빈 문자열을
     * 이 단계 전에 이미 `null` 로 바꿔 둔다.
     *
     * @param  array<int|string, mixed>  $list  원래 목록
     * @return array<int, mixed> 정리된 목록
     */
    private function normalizeIpList(array $list): array
    {
        $normalized = [];

        foreach ($list as $item) {
            if ($item === null) {
                continue;
            }

            if (is_string($item)) {
                $item = trim($item);

                if ($item === '') {
                    continue;
                }
            }

            if (! in_array($item, $normalized, true)) {
                $normalized[] = $item;
            }
        }

        return $normalized;
    }

    /**
     * 허용 확장자를 저장 형태(소문자 확장자 배열)로 정규화합니다.
     *
     * 화면 입력 칸은 콤마로 구분한 한 줄 텍스트라 이 값은 문자열로 들어온다. 문자열 그대로
     * 저장하면 업로드 제한을 적용하는 지점이 그 값을 쓰지 못해, 저장은 성공하는데 제한은
     * 종전 목록으로 남는다. 형태 판정은 저장 경로 진입 전 이 한 곳에서만 수행한다.
     *
     * @return void
     */
    private function normalizeAllowedExtensions(): void
    {
        $upload = $this->input('upload', []);

        if (! is_array($upload) || ! array_key_exists('allowed_extensions', $upload)) {
            return;
        }

        $upload['allowed_extensions'] = AllowedExtensions::normalize($upload['allowed_extensions']);

        $this->merge(['upload' => $upload]);
    }

    /**
     * 비울 수 없는 확장자 목록 설정 — 「카테고리.키」 목록
     *
     * 일반 허용 확장자(`upload.allowed_extensions`)와 달리 빈 목록이 "제한 없음" 을 뜻하지 않는다.
     *
     * @var array<int, string>
     */
    private const NON_EMPTY_EXTENSION_LISTS = [
        'upload.layout_attachment_extensions',
        'drivers.public_asset_extensions',
    ];

    /**
     * 비울 수 없는 확장자 목록 설정을 소문자 확장자 배열로 정규화합니다.
     *
     * 화면은 콤마로 구분한 한 줄 텍스트를, API 직접 호출은 배열을 보낸다. 키가 없으면(그 항목을 모르는
     * 화면의 저장) 건드리지 않는다. null 은 그대로 두고 사후 검사가 판정한다 — 화면에서 칸을 비우면
     * 빈 문자열이 null 로 바뀌어 들어온다.
     *
     * @return void 반환값 없음
     */
    private function normalizeNonEmptyExtensionLists(): void
    {
        foreach (self::NON_EMPTY_EXTENSION_LISTS as $dotted) {
            [$category, $key] = explode('.', $dotted, 2);
            $values = $this->input($category, []);

            if (! is_array($values) || ! array_key_exists($key, $values) || $values[$key] === null) {
                continue;
            }

            if (! is_string($values[$key]) && ! is_array($values[$key])) {
                continue;
            }

            $values[$key] = AllowedExtensions::normalize($values[$key]);

            $this->merge([$category => $values]);
        }
    }

    /**
     * 비울 수 없는 확장자 목록 설정이 빈 목록으로 저장되지 않게 검사합니다.
     *
     * 빈 배열은 `nullable` 규칙에서 검사를 건너뛰므로 사후 검사로 잡는다.
     *
     * @param  Validator  $validator  검증기 인스턴스
     * @return void 검증기에 오류를 직접 더한다
     */
    private function validateNonEmptyExtensionLists(Validator $validator): void
    {
        foreach (self::NON_EMPTY_EXTENSION_LISTS as $dotted) {
            [$category, $key] = explode('.', $dotted, 2);
            $values = $this->input($category, []);

            if (! is_array($values) || ! array_key_exists($key, $values)) {
                continue;
            }

            // 칸을 비운 저장은 빈 문자열이 null 로 바뀌어 들어온다. 그 탭을 저장할 때만 빈 값으로 보고,
            // 다른 탭 저장에 딸려 온 null 은 "그 항목을 모르는 저장" 으로 넘긴다.
            $empty = $values[$key] === [] || $values[$key] === ''
                || ($values[$key] === null && $this->input('_tab') === $category);

            if ($empty) {
                $validator->errors()->add($dotted, __('validation.settings.'.$key.'_required'));
            }
        }
    }

    /**
     * 비울 수 없는 확장자 목록 설정의 형식 규칙을 반환합니다(문자열 또는 배열, 합쳐서 500자 이하).
     *
     * @return array<int, mixed> 검증 규칙 배열
     */
    private function getExtensionListRules(): array
    {
        return [
            'nullable',
            function ($attribute, $value, $fail) {
                if (is_array($value)) {
                    $value = implode(',', array_filter($value, 'is_scalar'));
                }

                if (! is_string($value)) {
                    $fail(__('validation.settings.allowed_extensions_invalid_type'));

                    return;
                }

                if (strlen($value) > 500) {
                    $fail(__('validation.settings.allowed_extensions_max'));
                }
            },
        ];
    }

    /**
     * advanced 탭의 boolean 필드를 PHP boolean으로 캐스팅합니다.
     *
     * Toggle 컴포넌트가 초기값 미존재(undefined) 상태에서 전환 시
     * 비표준 타입(문자열 "true", null 등)을 전송할 수 있으므로
     * prepareForValidation 단계에서 명시 캐스팅합니다.
     *
     * @param  array<int, string>  $fields  dot-notation 필드 경로 배열
     * @return void 입력을 제자리에서 고친다
     */
    private function castAdvancedBooleanFields(array $fields): void
    {
        $advanced = $this->input('advanced', []);
        $changed = false;

        foreach ($fields as $dotPath) {
            $key = str_replace('advanced.', '', $dotPath);
            if (array_key_exists($key, $advanced)) {
                $advanced[$key] = filter_var($advanced[$key], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false;
                $changed = true;
            }
        }

        if ($changed) {
            $this->merge(['advanced' => $advanced]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * nested 구조로 요청됩니다:
     * { _tab: 'general', general: { site_name: '...', ... } }
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $tab = $this->input('_tab', 'general');

        $rules = [
            // 탭 식별자
            // 여기 빠진 탭 이름으로 저장하면 본문이 아무리 올바라도 422 다 — 탭을 신설하면 반드시 함께 넣는다.
            '_tab' => ['nullable', 'string', Rule::in(['general', 'mail', 'upload', 'seo', 'security', 'drivers', 'advanced', 'notifications', 'identity', 'analytics', 'privacy', 'system', 'content', 'member'])],

            // 각 탭의 컨테이너
            'general' => ['sometimes', 'array'],
            'mail' => ['sometimes', 'array'],
            'upload' => ['sometimes', 'array'],
            'seo' => ['sometimes', 'array'],
            'security' => ['sometimes', 'array'],
            'drivers' => ['sometimes', 'array'],
            'advanced' => ['sometimes', 'array'],
            'notifications' => ['sometimes', 'array'],
            'identity' => ['sometimes', 'array'],
            'analytics' => ['sometimes', 'array'],
            'privacy' => ['sometimes', 'array'],
            'system' => ['sometimes', 'array'],
            'content' => ['sometimes', 'array'],
            'member' => ['sometimes', 'array'],

            // 회원 — 닉네임 정책. 표시 이름 설정은 종류, 영역 등록소로 검증한다(MemberDisplayNameSettings).
            'member.nickname_unique' => ['nullable', 'boolean'],
            'member.nickname_banned_words' => ['nullable', 'array', 'max:500'],
            'member.nickname_banned_words.*' => ['string', 'max:50', 'distinct'],
            'member.nickname_change_interval_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'member.profile_visibility_change_interval_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'member.display_name_max_length' => ['nullable', 'integer', 'min:0', 'max:50'],
            'member.avatar_max_size_kb' => ['nullable', 'integer', 'min:64', 'max:10240'],
            'member.avatar_max_width' => ['nullable', 'integer', 'min:0', 'max:4000'],
            'member.avatar_max_height' => ['nullable', 'integer', 'min:0', 'max:4000'],
            'member.avatar_icon_enabled' => ['nullable', 'boolean'],
            'member.display_name_selectable_kinds' => ['nullable', 'array', 'min:1', 'max:50'],
            'member.display_name_selectable_kinds.*' => ['string', 'max:120', 'distinct', new MemberDisplayNameSettings(MemberDisplayNameSettings::TARGET_KIND)],
            'member.display_name_member_default_kind' => ['nullable', 'string', 'max:120', new MemberDisplayNameSettings(MemberDisplayNameSettings::TARGET_DEFAULT)],
            'member.display_name_areas' => ['nullable', 'array', new MemberDisplayNameSettings(MemberDisplayNameSettings::TARGET_AREAS)],
            'member.display_name_areas.*.mode' => ['required_with:member.display_name_areas', 'string', Rule::in(['fixed', 'member', 'inherit'])],
            'member.display_name_areas.*.kind' => ['nullable', 'string', 'max:120'],
            // 저장하지 않는 지시 값 — 켜면 닉네임 항목의 「기존 회원에게도 입력 요구」를 함께 켠다(로그인 시 닉네임 입력 요구).
            'member.nickname_require_existing_members' => ['nullable', 'boolean'],

            // 본문 콘텐츠 — 허용 후보·외부 영상 서비스·운영자 추가 태그·미디어 주소 유효 시간
            'content.allow_figure_caption' => ['nullable', 'boolean'],
            'content.allow_uploaded_video' => ['nullable', 'boolean'],
            'content.allow_uploaded_audio' => ['nullable', 'boolean'],
            'content.allow_external_embed' => ['nullable', 'boolean'],
            'content.embed_presets' => ['nullable', 'array', function (string $attribute, mixed $value, \Closure $fail): void {
                foreach (array_keys(is_array($value) ? $value : []) as $key) {
                    if (! array_key_exists($key, EmbedProviderRegistry::presets()) && ! str_starts_with((string) $key, 'ext:')) {
                        $fail(__('validation.settings.embed_preset_unknown', ['id' => $key]));
                    }
                }
            }],
            'content.embed_presets.*' => ['boolean'],
            'content.embed_custom_providers' => ['nullable', 'array', new EmbedCustomProviderRule],
            'content.custom_tags' => ['nullable', 'array', new ContentCustomTagsRule],
            'content.media_url_ttl_minutes' => ['nullable', 'integer', 'min:5', 'max:1440'],
            'notifications.channels' => ['sometimes', 'array'],
            'notifications.channels.*.id' => ['required_with:notifications.channels', 'string', 'max:50'],
            'notifications.channels.*.is_active' => ['required_with:notifications.channels', 'boolean'],
            'notifications.channels.*.sort_order' => ['nullable', 'integer', 'min:0'],

            // 일반 설정
            'general.site_name' => $this->getTabRules($tab, 'general', 'string|max:100'),
            'general.site_url' => $this->getTabRules($tab, 'general', 'url|max:255'),
            // 사용자 화면 URL — 비우면 사이트 URL. 외부 화면(Next.js 등) 주소. http·https 만(javascript:·ftp: 거부)
            'general.user_screen_url' => ['nullable', 'string', 'url:http,https', 'max:255'],
            'general.site_description' => ['nullable', 'string', 'max:500'],
            'general.admin_email' => $this->getTabRules($tab, 'general', 'email|max:255'),
            'general.timezone' => $this->getTabRules($tab, 'general', ['timezone']),
            'general.language' => $this->getTabRules($tab, 'general', [Rule::in(config('app.supported_locales', ['ko', 'en']))]),
            'general.currency' => ['nullable', 'string', 'max:10'],
            // 자산 URL 방식 — 정적 최적화 서버 대응.
            // 임의 문자열이 들어오면 AssetUrl::mode() 가 기본값으로 폴백하지만,
            // 저장 단계에서 막아 설정 파일에 뜻 모를 값이 남지 않게 한다.
            // 허용값은 단건 저장(UpdateSettingRequest)과 같은 표(EnumeratedSettingValues)를 쓴다.
            'general.asset_url_mode' => ['nullable', 'string', EnumeratedSettingValues::ruleFor('general.asset_url_mode')],
            // 운영 화면 오른쪽 아래 「레이아웃 편집」 단추 표시 여부 (7.2.0). 끄면 편집 권한이 있어도 단추가 보이지 않는다
            'general.layout_edit_button_enabled' => ['nullable', 'boolean'],

            // 실행 모드 — 웹 요청 안의 커맨드 실행 방식.
            'system.execution_mode' => ['nullable', 'string', EnumeratedSettingValues::ruleFor('system.execution_mode')],

            // 예약 작업(웹 크론) — 허용값은 단건 저장과 같은 표를 쓴다.
            // 호출 번호(토큰)는 여기에 없다 (D20) — 전용 API 로만 발급·조회한다.
            'system.cron_mode' => ['nullable', 'string', EnumeratedSettingValues::ruleFor('system.cron_mode')],
            'system.cron_allowed_ips' => array_merge(
                ['nullable', 'string', 'max:1000'],
                SettingShapeRules::rulesFor('system.cron_allowed_ips'),
            ),
            'system.cron_min_interval' => [
                'nullable',
                'integer',
                'min:'.config('core.settings_limits.system_cron_min_interval_min', 0),
                'max:'.config('core.settings_limits.system_cron_min_interval_max', 1440),
            ],
            'system.cron_visit_fallback' => ['nullable', 'boolean'],
            'general.site_logo' => ['nullable', 'array'],
            'general.site_logo.*' => ['integer', Rule::exists(Attachment::class, 'id')],
            // 사이트 파비콘 — 1개, 그 컬렉션(site_favicon)에 실재하는 첨부만(로고·템플릿 파비콘 첨부를 끌어오지 못하게)
            'general.site_favicon' => ['nullable', 'array', 'max:1'],
            'general.site_favicon.*' => ['integer', Rule::exists(Attachment::class, 'id')->where('collection', FaviconPolicy::CORE_COLLECTION)],

            // 메일 설정
            'mail.mailer' => $this->getTabRules($tab, 'mail', [Rule::in(self::SUPPORTED_MAILERS)]),
            'mail.host' => $this->getMailerRules($tab, 'smtp', ['string', 'max:255', new ConnectionHost]),
            'mail.port' => $this->getMailerRules($tab, 'smtp', 'integer|min:1|max:65535'),
            'mail.username' => ['nullable', 'string', 'max:255'],
            'mail.password' => ['nullable', 'string', 'max:255'],
            'mail.encryption' => ['nullable', Rule::in(self::SUPPORTED_ENCRYPTIONS)],
            'mail.mailgun_domain' => $this->getMailerRules($tab, 'mailgun', 'string|max:255'),
            'mail.mailgun_secret' => $this->getMailerRules($tab, 'mailgun', 'string|max:255'),
            'mail.mailgun_endpoint' => ['nullable', 'string', 'max:255', new ConnectionHost],
            'mail.ses_key' => $this->getMailerRules($tab, 'ses', 'string|max:255'),
            'mail.ses_secret' => $this->getMailerRules($tab, 'ses', 'string|max:255'),
            'mail.ses_region' => $this->getMailerRules($tab, 'ses', 'string|max:255'),
            'mail.from_address' => $this->getTabRules($tab, 'mail', 'email|max:255'),
            'mail.from_name' => $this->getTabRules($tab, 'mail', 'string|max:255'),

            // 업로드 설정
            'upload.max_file_size' => $this->getTabRules($tab, 'upload', 'integer|min:'.config('core.settings_limits.upload_max_file_size_min', 1).'|max:'.config('core.settings_limits.upload_max_file_size_max', 1024)),
            'upload.allowed_extensions' => $this->getAllowedExtensionsRules($tab),
            'upload.layout_attachment_extensions' => $this->getExtensionListRules(),
            'upload.image_max_width' => ['nullable', 'integer', 'min:'.config('core.settings_limits.upload_image_max_width_min', 100), 'max:'.config('core.settings_limits.upload_image_max_width_max', 10000)],
            'upload.image_max_height' => ['nullable', 'integer', 'min:'.config('core.settings_limits.upload_image_max_height_min', 100), 'max:'.config('core.settings_limits.upload_image_max_height_max', 10000)],
            'upload.image_quality' => ['nullable', 'integer', 'min:'.config('core.settings_limits.upload_image_quality_min', 1), 'max:'.config('core.settings_limits.upload_image_quality_max', 100)],
            // 고아 첨부 정리 — 사용자 파일을 파기하므로 보존기간 하한을 서버가 강제한다.
            'upload.orphan_cleanup_enabled' => ['nullable', 'boolean'],
            'upload.orphan_retention_days' => ['nullable', 'integer', 'min:'.config('core.settings_limits.upload_orphan_retention_days_min', 1), 'max:'.config('core.settings_limits.upload_orphan_retention_days_max', 3650)],
            // 이미지 썸네일 — 규격 표는 행마다 검증해 오류 키가 `upload.thumbnail_presets.{i}.name` 처럼
            // 칸 하나를 가리키게 한다(화면이 그 칸 아래 인라인으로 띄운다). og 행은 크기를 SEO 탭이 소유하고
            // 저장하지 않으므로(ThumbnailPresetSettings::mergeForSave) 크기 검증에서 뺀다. SEO 탭은 8000px 까지 받는다.
            // 행 수 상한은 표 전체(고정 5행, og, 확장 규격 포함) 기준이다.
            'upload.thumbnail_enabled' => ['nullable', 'boolean'],
            'upload.thumbnail_prune_enabled' => ['nullable', 'boolean'],
            'upload.thumbnail_animated_original' => ['nullable', 'boolean'],
            'upload.thumbnail_presets' => ['nullable', 'array', 'max:'.config('core.settings_limits.upload_thumbnail_presets_max', 30)],
            'upload.thumbnail_presets.*' => ['array'],
            'upload.thumbnail_presets.*.name' => ['required', 'string', 'max:100', 'distinct', $this->thumbnailPresetNameRule()],
            'upload.thumbnail_presets.*.source' => ['nullable', 'string', 'max:100'],
            'upload.thumbnail_presets.*.width' => [
                'exclude_if:upload.thumbnail_presets.*.name,'.ThumbnailPresetRegistry::OG,
                'required',
                'integer',
                'min:'.config('core.settings_limits.upload_thumbnail_width_min', 16),
                'max:'.config('core.settings_limits.upload_thumbnail_width_max', 4096),
            ],
            // 세로가 없으면 자르기와 맞추기가 성립하지 않는다. 가로 맞춤(width)이 아니면 세로를 요구한다.
            'upload.thumbnail_presets.*.height' => [
                'exclude_if:upload.thumbnail_presets.*.name,'.ThumbnailPresetRegistry::OG,
                'nullable',
                'required_unless:upload.thumbnail_presets.*.fit,'.ThumbnailSpec::FIT_WIDTH,
                'integer',
                'min:'.config('core.settings_limits.upload_thumbnail_height_min', 16),
                'max:'.config('core.settings_limits.upload_thumbnail_height_max', 4096),
            ],
            'upload.thumbnail_presets.*.fit' => ['required', Rule::in(ThumbnailSpec::FITS)],
            'upload.thumbnail_presets.*.anchor' => ['nullable', Rule::in(ThumbnailSpec::ANCHORS)],
            // 비우면 업로드 탭 이미지 품질을 쓴다
            'upload.thumbnail_presets.*.quality' => ['nullable', 'integer', 'min:'.config('core.settings_limits.upload_image_quality_min', 1), 'max:'.config('core.settings_limits.upload_image_quality_max', 100)],
            'upload.thumbnail_presets.*.format' => ['nullable', Rule::in(ThumbnailSpec::FORMATS)],
            'upload.thumbnail_presets.*.upscale' => ['nullable', 'boolean'],
            'upload.thumbnail_presets.*.pregenerate' => ['nullable', 'boolean'],
            'upload.thumbnail_presets.*.numeric' => ['nullable', 'boolean'],
            'upload.thumbnail_presets.*.enabled' => ['nullable', 'boolean'],
            'upload.thumbnail_content_preset' => ['nullable', 'string', 'max:100', $this->thumbnailContentPresetRule()],
            // 공개 원본은 비공개 thumbnails 와 공개 자산 디스크(직접 URL), 권한 원본은 thumbnails 와 s3 만(스트림).
            // 권한이 걸린 그림의 썸네일이 공개 URL 로 새면 권한 검사를 건너뛴다. 런타임(ThumbnailStore::diskFor)도 한 번 더 막는다.
            'upload.thumbnail_disk_public' => ['nullable', 'string', 'max:100', $this->thumbnailDiskRule(ThumbnailStore::KIND_PUBLIC)],
            'upload.thumbnail_disk_gated' => ['nullable', 'string', 'max:100', $this->thumbnailDiskRule(ThumbnailStore::KIND_GATED)],
            // 서버 보호 값(「고급」 칸) — 비우면 서버 기본값(.env 또는 config). 정수·범위는 단건 저장과 같은 표를 쓴다.
            'upload.thumbnail_generate_per_minute' => ['nullable', ...SettingShapeRules::rulesFor('upload.thumbnail_generate_per_minute')],
            'upload.thumbnail_lock_wait_seconds' => ['nullable', ...SettingShapeRules::rulesFor('upload.thumbnail_lock_wait_seconds')],
            'upload.thumbnail_max_source_pixels' => ['nullable', ...SettingShapeRules::rulesFor('upload.thumbnail_max_source_pixels')],
            'upload.thumbnail_pregenerate_batch' => ['nullable', ...SettingShapeRules::rulesFor('upload.thumbnail_pregenerate_batch')],
            'upload.thumbnail_pregenerate_time_budget' => ['nullable', ...SettingShapeRules::rulesFor('upload.thumbnail_pregenerate_time_budget')],
            'upload.thumbnail_purge_time_budget' => ['nullable', ...SettingShapeRules::rulesFor('upload.thumbnail_purge_time_budget')],

            // SEO 설정
            'seo.meta_title_suffix' => ['nullable', 'string', 'max:100'],
            'seo.meta_description' => ['nullable', 'string', 'max:160'],
            'seo.meta_keywords' => ['nullable', 'string', 'max:255'],
            'seo.google_analytics_id' => ['nullable', 'string', 'max:50'],
            'seo.google_site_verification' => ['nullable', 'string', 'max:100'],
            'seo.naver_site_verification' => ['nullable', 'string', 'max:100'],
            'seo.bot_user_agents' => ['nullable', 'array'],
            'seo.bot_user_agents.*' => ['string', 'max:100'],
            'seo.bot_detection_enabled' => ['nullable', 'boolean'],
            'seo.bot_detection_library_enabled' => ['nullable', 'boolean'],
            'seo.og_default_site_name' => ['nullable', 'string', 'max:200'],
            'seo.og_image_default' => ['nullable', 'array'],
            'seo.og_image_default.*' => ['integer', Rule::exists(Attachment::class, 'id')],
            'seo.og_image_default_width' => ['nullable', 'integer', 'min:'.config('core.settings_limits.seo_og_image_default_width_min', 0), 'max:'.config('core.settings_limits.seo_og_image_default_width_max', 8000)],
            'seo.og_image_default_height' => ['nullable', 'integer', 'min:'.config('core.settings_limits.seo_og_image_default_height_min', 0), 'max:'.config('core.settings_limits.seo_og_image_default_height_max', 8000)],
            'seo.twitter_default_card' => ['nullable', 'string', Rule::in(['summary', 'summary_large_image', 'app', 'player', ''])],
            'seo.twitter_default_site' => ['nullable', 'string', 'max:50'],
            'seo.cache_enabled' => ['nullable', 'boolean'],
            'seo.cache_ttl' => ['nullable', 'integer', 'min:'.config('core.settings_limits.seo_cache_ttl_min', 60), 'max:'.config('core.settings_limits.seo_cache_ttl_max', 86400)],
            'seo.sitemap_enabled' => ['nullable', 'boolean'],
            'seo.sitemap_cache_ttl' => ['nullable', 'integer', 'min:'.config('core.settings_limits.seo_sitemap_cache_ttl_min', 3600), 'max:'.config('core.settings_limits.seo_sitemap_cache_ttl_max', 604800)],
            // 분할 기준. 상한 50000 은 sitemaps.org 프로토콜 제한이며 SitemapWriter 가 동일 값으로 클램프합니다.
            'seo.sitemap_urls_per_file' => ['nullable', 'integer', 'min:'.config('core.settings_limits.seo_sitemap_urls_per_file_min', 1000), 'max:'.config('core.settings_limits.seo_sitemap_urls_per_file_max', 50000)],
            // zlib(gzencode) 없이 gzip 을 켜면 사이트맵 생성이 매번 실패한다 — 저장 시점에 막는다(공개 #151)
            'seo.sitemap_gzip' => ['nullable', 'boolean', $this->sitemapGzipRequiresZlibRule()],
            'seo.sitemap_serve_stale_on_miss' => ['nullable', 'boolean'],
            'seo.sitemap_max_urls_per_contributor' => ['nullable', 'integer', 'min:0'],
            'seo.sitemap_hreflang_enabled' => ['nullable', 'boolean'],
            'seo.generator_enabled' => ['nullable', 'boolean'],
            'seo.generator_content' => ['nullable', 'string', 'max:200'],

            // 보안 설정
            'security.force_https' => $this->getTabRules($tab, 'security', 'boolean'),
            'security.login_attempt_enabled' => $this->getTabRules($tab, 'security', 'boolean'),
            // 「일반 회원가입 받기」(7.2.0) — 탭 필수화를 타지 않는다: 이 키를 싣지 않은 보안 탭 일부 저장이 값을 지우거나 422 가 되지 않게
            'security.registration_enabled' => ['nullable', 'boolean'],
            'security.auth_token_lifetime' => $this->getSecurityTabAuthTokenRules($tab),
            'security.max_login_attempts' => ['nullable', 'integer', 'min:'.config('core.settings_limits.security_max_login_attempts_min', 0), 'max:'.config('core.settings_limits.security_max_login_attempts_max', 100)],
            'security.login_lockout_time' => ['nullable', 'integer', 'min:'.config('core.settings_limits.security_login_lockout_time_min', 0), 'max:'.config('core.settings_limits.security_login_lockout_time_max', 1440)],
            'security.password_reset_rate_limit_per_minute' => $this->securityIntegerRules('password_reset_rate_limit_per_minute'),
            'security.register_rate_limit_per_minute' => $this->securityIntegerRules('register_rate_limit_per_minute'),
            // 회원가입 카드(7.2.2) — 신규 설정이라 미전송(기존 클라이언트)을 허용한다(미전송 시 기본값 유지)
            'security.register_check_rate_limit_per_minute' => $this->securityIntegerRules('register_check_rate_limit_per_minute'),
            // 가입 시 추가로 줄 역할 — 빈 값(없음) 또는 후보(관리자 권한 없는 활성 역할) 식별자. 후보 판정은 RegistrationRoleResolver 단일 소유
            'security.registration_extra_role' => ['nullable', 'string', 'max:100', function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_string($value) && trim($value) !== '' && ! in_array(trim($value), app(RegistrationRoleResolver::class)->candidateIdentifiers(), true)) {
                    $fail(__('validation.settings.registration_extra_role_invalid'));
                }
            }],
            'security.registration_blocked_email_domains' => ['nullable', 'array', 'max:'.EmailDomainPolicyService::MAX_ENTRIES],
            'security.registration_blocked_email_domains.*' => ['string', 'max:253', 'distinct', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! EmailDomainPolicyService::isValidEntry($value)) {
                    $fail(__('validation.settings.blocked_email_domain_invalid', ['value' => is_scalar($value) ? (string) $value : '']));
                }
            }],
            // 비밀번호 정책 — 저장 규칙이 없어 whitelist 에서 탈락하던 고아 설정을 배선.
            // 경계값은 config('core.settings_limits') 가 SSoT — 설정 화면도 같은 값을 받아 쓴다.
            'security.password_min_length' => [
                'nullable',
                'integer',
                'min:'.config('core.settings_limits.security_password_min_length_min', 6),
                'max:'.config('core.settings_limits.security_password_min_length_max', 64),
            ],
            'security.require_password_special_char' => ['nullable', 'boolean'],
            // 비밀번호 작성·재사용·만료 정책. 신규 키라 미전송(기존 클라이언트)을 허용한다 —
            // getTabRules(required 화)를 쓰지 않아 다른 필드만 고친 부분 저장이 깨지지 않는다.
            // `password_expiry_started_at` 은 규칙을 두지 않는다 — 서버 전용 값이라 요청으로는 저장되지
            // 않고(validated() 에서 빠진다), 꺼짐→켜짐 전이 때 RecordPasswordExpiryStartListener 가 기록한다.
            'security.password_require_char_types' => ['nullable', 'boolean'],
            'security.password_block_identifier' => ['nullable', 'boolean'],
            'security.password_block_repeated_chars' => ['nullable', 'boolean'],
            'security.password_repeated_chars_length' => $this->securityIntegerRules('password_repeated_chars_length'),
            'security.password_block_sequential_chars' => ['nullable', 'boolean'],
            'security.password_sequential_chars_length' => $this->securityIntegerRules('password_sequential_chars_length'),
            'security.password_reuse_prevention_enabled' => ['nullable', 'boolean'],
            'security.password_reuse_count' => $this->securityIntegerRules('password_reuse_count'),
            'security.password_expiry_enabled' => ['nullable', 'boolean'],
            'security.password_expiry_days' => $this->securityIntegerRules('password_expiry_days'),
            'security.password_expiry_notice_days' => $this->securityIntegerRules('password_expiry_notice_days'),
            'security.password_expiry_scope' => ['nullable', 'string', Rule::in(PasswordExpiryScope::values())],
            'security.password_expiry_action' => ['nullable', 'string', Rule::in(PasswordExpiryAction::values())],
            'security.password_expiry_remind_days' => $this->securityIntegerRules('password_expiry_remind_days'),
            'security.password_expiry_batch_size' => $this->securityIntegerRules('password_expiry_batch_size'),
            // 활동 로그(접속기록) 보관 기간 — 하한 365 는 법정 최소. 파기 서비스도 같은 바닥을 다시 건다.
            'security.activity_log_retention_days' => $this->securityIntegerRules('activity_log_retention_days'),
            'security.two_factor_auth' => ['nullable', 'boolean'],
            // 적용 범위. 미전송(기존 클라이언트)은 기본값 'all' 유지 — 레거시 저장값
            // (two_factor_auth=true 단독)의 "전체" 의미가 그대로 보존된다.
            'security.two_factor_scope' => ['nullable', 'string', 'in:all,admin'],
            // 신규 설정이므로 미전송(기존 클라이언트)을 허용한다 — 미전송 시 기본값 false 유지
            'security.allow_internal_outbound_urls' => ['nullable', 'boolean'],
            // 미서명 패키지 차단(7.2.0) — 켜면 서명 없는 확장·코어·언어팩 설치·업데이트를 「미서명으로 계속」으로도 진행할 수 없다.
            // 신규 설정이라 미전송(기존 클라이언트)을 허용한다 — 미전송 시 기본값 false 유지
            'security.extension_block_unsigned' => ['nullable', 'boolean'],
            // IP 접근 제한. 항목 형식과 자기 잠금 판정은 IpAccessMatcher 가 단독 소유한다(이중화 금지).
            // 중첩 필드는 **전부** 선언한다 — 컨트롤러는 validated() 만 저장하므로 규칙이 없는 하위 키는
            // 저장 응답이 성공인 채로 조용히 버려진다.
            'security.ip_restriction_enabled' => ['nullable', 'boolean'],
            'security.admin_allowed_ips' => ['nullable', 'array', 'max:'.self::IP_LIST_MAX],
            // 항목 규칙은 IpOrCidr 하나 — 문자열 여부·길이도 형식 판정이 함께 거른다.
            'security.admin_allowed_ips.*' => [new IpOrCidr],
            // 접근 차단 IP(7.2.2) — 마스터 토글을 따르고 허용 목록보다 먼저 적용된다.
            // 신규 설정이라 미전송(기존 클라이언트)을 허용한다 — 미전송 시 기본값 [] 유지
            'security.blocked_ips' => ['nullable', 'array', 'max:'.self::IP_LIST_MAX],
            'security.blocked_ips.*' => [new IpOrCidr],
            'security.ip_restriction_rules' => ['nullable', 'array', 'max:'.self::IP_RULES_MAX],
            'security.ip_restriction_rules.*' => ['array'],
            'security.ip_restriction_rules.*.pattern' => ['required', 'string', 'max:'.self::IP_RULE_TEXT_MAX, 'regex:/^[^\s?#]+$/'],
            'security.ip_restriction_rules.*.ips' => ['required', 'array', 'max:'.self::IP_LIST_MAX],
            'security.ip_restriction_rules.*.ips.*' => [new IpOrCidr],
            'security.ip_restriction_rules.*.memo' => ['nullable', 'string', 'max:'.self::IP_RULE_TEXT_MAX],
            'security.ip_restriction_rules.*.enabled' => ['nullable', 'boolean'],
            // 콘텐츠 보안 정책(CSP) 헤더 (공개 #158). 미전송(기존 클라이언트)은 기본값 off 유지.
            // `.env G7_CSP_MODE` 탈출구는 저장값을 바꾸지 않고 적용 시점에만 우선한다(CspPolicyBuilder).
            'security.csp_mode' => ['nullable', 'string', Rule::in(CspPolicyBuilder::MODES)],
            'security.csp_extra_script_hosts' => ['nullable', 'array', 'max:'.self::CSP_HOST_LIST_MAX],
            'security.csp_extra_script_hosts.*' => [new CspSourceHost],
            // 스타일 정책 (7.1.6). 미전송(옛 화면)은 기본값(끔·basic·빈 목록) 유지.
            // `.env G7_CSP_STYLE_MODE` 탈출구도 저장값을 바꾸지 않고 적용 시점에만 우선한다.
            'security.csp_style_mode' => ['nullable', 'string', Rule::in(CspPolicyBuilder::MODES)],
            'security.csp_style_level' => ['nullable', 'string', Rule::in(CspPolicyBuilder::LEVELS)],
            'security.csp_extra_style_hosts' => ['nullable', 'array', 'max:'.self::CSP_HOST_LIST_MAX],
            'security.csp_extra_style_hosts.*' => [new CspSourceHost],

            // 캐시 설정 (advanced 탭)
            'advanced.cache_enabled' => $this->getTabRules($tab, 'advanced', 'boolean'),
            'advanced.layout_cache_enabled' => $this->getTabRules($tab, 'advanced', 'boolean'),
            'advanced.layout_cache_ttl' => $this->getAdvancedTabCacheTtlRules($tab),
            'advanced.stats_cache_enabled' => $this->getTabRules($tab, 'advanced', 'boolean'),
            'advanced.stats_cache_ttl' => $this->getAdvancedTabCacheTtlRules($tab),
            'advanced.seo_cache_enabled' => $this->getTabRules($tab, 'advanced', 'boolean'),
            'advanced.seo_cache_ttl' => $this->getAdvancedTabCacheTtlRules($tab),
            // 신규 설정이므로 미전송(기존 클라이언트)을 허용한다 — 미전송/미지정 시 코드 기본값 유지.
            // 범위는 SEO 탭의 오버라이드 칸(seo.sitemap_cache_ttl)과 동일하게 맞춘다.
            'advanced.seo_sitemap_cache_ttl' => ['nullable', 'integer', 'min:'.config('core.settings_limits.advanced_seo_sitemap_cache_ttl_min', 3600), 'max:'.config('core.settings_limits.advanced_seo_sitemap_cache_ttl_max', 604800)],

            // 디버그 설정 (advanced 탭)
            'advanced.debug_mode' => $this->getTabRules($tab, 'advanced', 'boolean'),
            'advanced.sql_query_log' => $this->getTabRules($tab, 'advanced', 'boolean'),

            // 아웃바운드 HTTP 프록시 (advanced 탭)
            // 디버그 모드 OFF 시 하위 필드는 collapse 되어 미전송됨 → nullable 필수
            // (geoip 하위 필드와 같은 사유 — 조건부 렌더링 내부에 있다)
            'advanced.outbound_proxy' => ['nullable', 'string', 'max:500', new ValidOutboundProxyUrl],
            'advanced.outbound_proxy_bypass' => ['nullable', 'array'],
            'advanced.outbound_proxy_bypass.*' => ['string', 'max:255'],

            // 신뢰 프록시 (advanced 탭) — 태그 배열. 빈 배열은 「신뢰하지 않음」이라 정상값이다.
            // 형태는 단건 저장(PUT settings/{key}, 저장 키 `debug.trusted_proxies`)과 한 표를 쓴다
            'advanced.trusted_proxies' => ['nullable', ...SettingShapeRules::rulesFor('debug.trusted_proxies')],
            'advanced.trusted_proxies.*' => SettingShapeRules::itemRulesFor('debug.trusted_proxies'),

            // 코어 업데이트 설정 (advanced 탭)
            'advanced.core_update_github_url' => ['nullable', 'url', 'max:500'],
            'advanced.core_update_github_token' => ['nullable', 'string', 'max:500'],

            // GeoIP 설정 (advanced 탭)
            // 마스터 토글 OFF 시 하위 필드(license_key, auto_update)는 collapse 되어 미전송됨
            // → nullable 필수 (기존 cache/debug 필드와 달리 조건부 렌더링 내부에 있음)
            'advanced.geoip_enabled' => ['nullable', 'boolean'],
            'advanced.geoip_license_key' => ['nullable', 'string', 'max:200', 'regex:/^[A-Za-z0-9_]+$/'],
            'advanced.geoip_auto_update_enabled' => ['nullable', 'boolean'],

            // 목록 한계값 (advanced 탭) — 0 은 무제한
            'advanced.pagination_result_cap' => ['nullable', 'integer', 'min:'.config('core.settings_limits.advanced_pagination_result_cap_min', 0), 'max:'.config('core.settings_limits.advanced_pagination_result_cap_max', 1000000)],
            'advanced.pagination_max_page' => ['nullable', 'integer', 'min:'.config('core.settings_limits.advanced_pagination_max_page_min', 0), 'max:'.config('core.settings_limits.advanced_pagination_max_page_max', 100000)],

            // 드라이버 설정 (drivers 탭)
            // 스토리지 드라이버 — 코어(local/s3) + 플러그인 훅 등록 드라이버. 카탈로그가 동적이라 정적 Rule::in 대신 레지스트리로 판정한다
            'drivers.storage_driver' => $this->getTabRules($tab, 'drivers', [$this->getDriverCatalogRule('storage', 'validation.settings.storage_driver_invalid'), $this->getDriverUsabilityRule('storage')]),
            'drivers.s3_bucket' => ['nullable', 'string', 'max:255'],
            'drivers.s3_region' => ['nullable', 'string', 'max:64', self::S3_REGION_FORMAT],
            'drivers.s3_access_key' => ['nullable', 'string', 'max:255'],
            'drivers.s3_secret_key' => ['nullable', 'string', 'max:255'],
            'drivers.s3_url' => ['nullable', 'url', 'max:500', new ConnectionEndpointUrl(allowPath: true)],
            'drivers.s3_endpoint' => ['nullable', 'url', 'max:500', new ConnectionEndpointUrl],
            'drivers.s3_use_path_style' => ['nullable', 'boolean'],
            'drivers.cache_driver' => $this->getTabRules($tab, 'drivers', [$this->getDriverCatalogRule('cache', 'validation.settings.cache_driver_invalid', self::SUPPORTED_CACHE_DRIVERS), $this->getDriverUsabilityRule('cache')]),
            'drivers.redis_host' => ['nullable', 'string', 'max:255', new ConnectionHost(allowSocketAndTls: true)],
            'drivers.redis_port' => ['nullable', 'integer', 'min:'.config('core.settings_limits.drivers_redis_port_min', 1), 'max:'.config('core.settings_limits.drivers_redis_port_max', 65535)],
            'drivers.redis_password' => ['nullable', 'string', 'max:255'],
            'drivers.redis_database' => ['nullable', 'integer', 'min:'.config('core.settings_limits.drivers_redis_database_min', 0), 'max:'.config('core.settings_limits.drivers_redis_database_max', 15)],
            'drivers.memcached_host' => ['nullable', 'string', 'max:255', new ConnectionHost(allowSocketAndTls: true)],
            'drivers.memcached_port' => ['nullable', 'integer', 'min:'.config('core.settings_limits.drivers_memcached_port_min', 1), 'max:'.config('core.settings_limits.drivers_memcached_port_max', 65535)],
            'drivers.session_driver' => $this->getTabRules($tab, 'drivers', [$this->getDriverCatalogRule('session', 'validation.settings.session_driver_invalid', self::SUPPORTED_SESSION_DRIVERS), $this->getDriverUsabilityRule('session')]),
            'drivers.session_lifetime' => ['nullable', 'integer', 'min:'.config('core.settings_limits.drivers_session_lifetime_min', 1), 'max:'.config('core.settings_limits.drivers_session_lifetime_max', 43200)], // 1분 ~ 30일
            'drivers.queue_driver' => $this->getTabRules($tab, 'drivers', [$this->getDriverCatalogRule('queue', 'validation.settings.queue_driver_invalid', self::SUPPORTED_QUEUE_DRIVERS), $this->getDriverUsabilityRule('queue')]),
            // 큐 워커 등록 (공개 #139) — 연결 중복(V2)·현재 드라이버 연결 누락(V3)·큐 목록 연결(V4)·빈 큐 목록(V5)·
            // 연결 안 큐 중복(V9)은 연결 이름을 문구에 넣어야 해서 withValidator 의 after 콜백이 판정한다.
            'drivers.queue_connections' => ['nullable', 'array'],
            'drivers.queue_connections.*' => ['string', Rule::in(app(QueueWorkerRegistry::class)->registrableConnectionNames())],
            'drivers.queue_names' => ['nullable', 'array'],
            'drivers.queue_names.*' => ['array', 'max:20'],
            'drivers.queue_names.*.*' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9][A-Za-z0-9_.-]*$/'],
            // 큐 작업 처리 기록 — 기록 켜기·처리 기록과 실패 작업 공통 보관 기간(일)
            'drivers.queue_job_log_enabled' => ['nullable', 'boolean'],
            'drivers.queue_record_retention_days' => ['nullable', 'integer', 'min:'.config('core.settings_limits.drivers_queue_record_retention_days_min', 1), 'max:'.config('core.settings_limits.drivers_queue_record_retention_days_max', 90)],
            'drivers.websocket_enabled' => ['nullable', 'boolean'],
            'drivers.websocket_app_id' => [Rule::requiredIf(fn () => $this->boolean('drivers.websocket_enabled')), 'nullable', 'string', 'max:255'],
            'drivers.websocket_app_key' => [Rule::requiredIf(fn () => $this->boolean('drivers.websocket_enabled')), 'nullable', 'string', 'max:255'],
            'drivers.websocket_app_secret' => [Rule::requiredIf(fn () => $this->boolean('drivers.websocket_enabled')), 'nullable', 'string', 'max:255'],
            'drivers.websocket_host' => ['nullable', 'string', 'max:255', new ConnectionHost],
            'drivers.websocket_port' => ['nullable', 'integer', 'min:'.config('core.settings_limits.drivers_websocket_port_min', 1), 'max:'.config('core.settings_limits.drivers_websocket_port_max', 65535)],
            'drivers.websocket_scheme' => ['nullable', Rule::in(self::SUPPORTED_WEBSOCKET_SCHEMES)],
            'drivers.websocket_verify_ssl' => ['nullable', 'boolean'],
            'drivers.websocket_server_host' => ['nullable', 'string', 'max:255', new ConnectionHost],
            'drivers.websocket_server_port' => ['nullable', 'integer', 'min:'.config('core.settings_limits.drivers_websocket_server_port_min', 1), 'max:'.config('core.settings_limits.drivers_websocket_server_port_max', 65535)],
            'drivers.websocket_server_scheme' => ['nullable', Rule::in(self::SUPPORTED_WEBSOCKET_SCHEMES)],
            'drivers.search_engine_driver' => ['nullable', Rule::in($this->getSupportedSearchEngineDrivers())],
            // 이미지 처리 엔진 — 코어 엔진(gd, imagick)은 이 서버에서 쓸 수 있는지, 플러그인 엔진은 카탈로그에 있는지 본다.
            // 화면 목록은 쓸 수 없는 코어 엔진을 이미 빼지만(DriverRegistryService::buildCoreDrivers) 직접 호출은 여기서 막는다.
            'drivers.image_driver' => ['nullable', 'string', 'max:100', $this->getImageDriverCatalogRule(), $this->getDriverUsabilityRule('image')],
            'drivers.log_driver' => $this->getTabRules($tab, 'drivers', [$this->getDriverCatalogRule('log', 'validation.settings.log_driver_invalid', self::SUPPORTED_LOG_DRIVERS)]),
            'drivers.log_level' => $this->getTabRules($tab, 'drivers', [Rule::in(self::SUPPORTED_LOG_LEVELS)]),
            'drivers.log_days' => ['nullable', 'integer', 'min:'.config('core.settings_limits.drivers_log_days_min', 1), 'max:'.config('core.settings_limits.drivers_log_days_max', 365)],
            // 공개 자산 디스크 — 코어 3종(none/public/s3) + 플러그인 훅 등록 디스크.
            // 카탈로그가 동적(플러그인 훅)이라 정적 Rule::in 불가 → 레지스트리 조회 closure
            'drivers.public_asset_disk' => $this->getPublicAssetDiskRules(),
            // 비공개 첨부 저장소  — 코어(default/s3) + 플러그인 훅 등록 디스크. 공개 자산과 같은 디스크도 저장은 허용하고 응답 warnings 로 알린다(D5)
            'drivers.private_attachment_disk' => ['nullable', 'string', 'max:100', $this->getDriverCatalogRule('private_attachment', 'validation.settings.private_attachment_disk_invalid'), $this->getDriverUsabilityRule('storage')],
            // 웹서버 파일 위임 — 코어 3종(none/x-sendfile/x-accel-redirect). nginx 는 internal 위치 접두사가 필요하다.
            // 접두사는 prepareForValidation 에서 앞뒤 공백을 떼고 끝 `/` 를 붙인 뒤 형식을 본다.
            'drivers.file_delegation' => ['nullable', 'string', 'max:50', $this->getFileDelegationRule()],
            'drivers.file_delegation_accel_prefix' => ['nullable', 'string', 'max:255', 'required_if:drivers.file_delegation,'.FileDelegation::MODE_X_ACCEL_REDIRECT, 'regex:'.FileDelegation::ACCEL_PREFIX_PATTERN],
            'drivers.public_asset_extensions' => $this->getExtensionListRules(),

            // 본인인증(IDV) provider 기술 파라미터 — 정책 분기는 IdentityPolicy 로 흡수됨
            'identity.default_provider' => ['nullable', 'string', 'max:100'],
            'identity.purpose_providers' => ['sometimes', 'array'],
            'identity.challenge_ttl_minutes' => $this->getTabRules($tab, 'identity', 'integer|min:'.config('core.settings_limits.identity_challenge_ttl_minutes_min', 1).'|max:'.config('core.settings_limits.identity_challenge_ttl_minutes_max', 1440)),
            'identity.max_attempts' => $this->getTabRules($tab, 'identity', 'integer|min:'.config('core.settings_limits.identity_max_attempts_min', 1).'|max:'.config('core.settings_limits.identity_max_attempts_max', 20)),

            // 개인정보 보유기간·휴면 — 전 항목 기본 꺼짐. 토글은 false 가 정상값이라 required 를 붙이지 않는다.
            // 기간 하한을 1일로 두는 것은 0 을 허용하면 "켠 즉시 전원 대상" 이 되기 때문이다.
            // 동의 관리 제공자 — 빈 값(자동), 등록된 제공자 id(수집을 꺼 둔 제공자 포함), 또는 지금 저장된 값.
            // 저장된 값을 허용하는 이유: 고른 제공자가 비활성화된(missing) 상태에서 다른 칸만 고쳐 저장할 때
            // 화면이 옛 id 를 그대로 다시 보내므로, 그것까지 막으면 개인정보 탭 저장 전체가 422 로 막힌다.
            'privacy.consent_provider' => ['nullable', 'string', 'max:100', $this->consentProviderRule()],
            'privacy.withdrawn_retention_enabled' => ['nullable', 'boolean'],
            'privacy.withdrawn_retention_days' => $this->getTabRules($tab, 'privacy', 'integer|min:'.config('core.settings_limits.privacy_retention_days_min', 1).'|max:'.config('core.settings_limits.privacy_retention_days_max', 3650)),
            'privacy.dormant_enabled' => ['nullable', 'boolean'],
            'privacy.dormant_days' => $this->getTabRules($tab, 'privacy', 'integer|min:'.config('core.settings_limits.privacy_dormant_days_min', 30).'|max:'.config('core.settings_limits.privacy_retention_days_max', 3650)),
            'privacy.dormant_notice_days' => $this->getTabRules($tab, 'privacy', 'integer|min:'.config('core.settings_limits.privacy_dormant_notice_days_min', 1).'|max:'.config('core.settings_limits.privacy_dormant_notice_days_max', 365)),
            'privacy.dormant_withdraw_enabled' => ['nullable', 'boolean'],
            'privacy.dormant_withdraw_days' => $this->getTabRules($tab, 'privacy', 'integer|min:'.config('core.settings_limits.privacy_retention_days_min', 1).'|max:'.config('core.settings_limits.privacy_retention_days_max', 3650)),
            // 최근 검색어 (7.1.5) — 범위별 행 목록. 범위 id 에 점이 있어 맵이 아니라 목록으로 받는다.
            'privacy.search_history_enabled' => ['nullable', 'boolean'],
            'privacy.search_history_scopes' => ['sometimes', 'array'],
            'privacy.search_history_scopes.*' => ['array'],
            'privacy.search_history_scopes.*.scope' => ['required', 'string', 'distinct', Rule::in(SearchScopes::keys())],
            'privacy.search_history_scopes.*.max_count' => ['required', 'integer', 'min:'.config('core.settings_limits.search_history_max_count_min', 1), 'max:'.config('core.settings_limits.search_history_max_count_max', 50)],
            'privacy.search_history_scopes.*.retention_days' => ['required', 'integer', 'min:0', 'max:'.config('core.settings_limits.privacy_retention_days_max', 3650)],
        ];

        // 방문자 통계 설정은 전용 API 와 이 경로 둘 다로 저장될 수 있다 — 규칙을 한
        // 곳(트레이트)에 두고 양쪽이 같이 써야 한쪽으로 들어온 값만 검증 없이 통과하는
        // 일이 생기지 않는다.
        $rules = array_merge($rules, $this->analyticsSettingsRules('analytics'));

        // 모듈/플러그인이 validation rules를 동적으로 추가할 수 있도록 훅 제공
        $rules = HookManager::applyFilters('core.settings.save_validation_rules', $rules, $this);

        return $this->relaxEnvLockedRules($rules);
    }

    /**
     * `.env` 로 잠긴 키의 검증 규칙을 「값 없음 허용」으로 바꿉니다.
     *
     * 잠긴 키는 값의 주인이 `.env` 이고, 저장 경로(`SettingsService::saveSettings`)가 그 키를
     * 어차피 버립니다(`EnvPriority::rejectLockedForSave`). 그런데 민감 키는 화면에 값을 싣지
     * 않으므로 폼이 빈 칸으로 보냅니다 — 여기서 필수(`required`·`requiredIf`)를 그대로 두면
     * 드라이버·메일 탭 저장이 늘 422 로 끝납니다. 잠긴 키는 요청이 공급할 값이 아니므로
     * 요청에서 요구하지 않습니다.
     *
     * 요청 키는 화면이 쓰는 프론트엔드 키(`advanced.debug_mode` 등)이므로 잠금 목록도 같은
     * 형태(`SettingsService::envLockedMeta`)로 대조합니다.
     *
     * @param  array<string, mixed>  $rules  검증 규칙
     * @return array<string, mixed> 잠긴 키의 규칙을 완화한 검증 규칙
     */
    private function relaxEnvLockedRules(array $rules): array
    {
        if (! EnvPriority::enabled()) {
            return $rules;
        }

        foreach (array_keys(app(SettingsService::class)->envLockedMeta()) as $lockedKey) {
            if (array_key_exists($lockedKey, $rules)) {
                $rules[$lockedKey] = ['nullable'];
            }
        }

        return $rules;
    }

    /**
     * 검증을 마친 값을 돌려줍니다 — 방문자 통계 절은 선언한 형으로 바꿉니다.
     *
     * 화면이 보낸 "45" 를 그대로 저장하면 전용 API 로 저장했을 때와 형이 달라집니다.
     *
     * @param  string|null  $key  뽑아 올 키 (null 이면 전부)
     * @param  mixed  $default  키가 없을 때 돌려줄 값
     * @return mixed 검증을 마친 값
     */
    public function validated($key = null, $default = null): mixed
    {
        $validated = parent::validated();

        if (is_array($validated) && isset($validated['analytics']) && is_array($validated['analytics'])) {
            $validated['analytics'] = $this->castAnalyticsSettings($validated['analytics']);
        }

        if (! is_array($validated)) {
            return $validated;
        }

        // 뽑아 오는 방식은 부모와 같게 둔다 — `data_get` 이라야 점 표기·와일드카드가 그대로 산다.
        return data_get($validated, $key, $default);
    }

    /**
     * 특정 탭의 필수 필드에 대한 규칙을 반환합니다.
     *
     * @param  string  $currentTab  현재 활성 탭
     * @param  string  $targetTab  규칙이 적용될 타겟 탭
     * @param  string|array  $additionalRules  추가 규칙
     * @return array 검증 규칙 배열
     */
    private function getTabRules(string $currentTab, string $targetTab, string|array $additionalRules): array
    {
        $baseRules = $currentTab === $targetTab ? ['required'] : ['nullable'];

        if (is_string($additionalRules)) {
            return array_merge($baseRules, explode('|', $additionalRules));
        }

        return array_merge($baseRules, $additionalRules);
    }

    /**
     * 메일러 드라이버별 조건부 필드 규칙을 반환합니다.
     *
     * mail 탭이 활성 상태이고 현재 선택된 메일러가 대상 메일러와 일치하면 필수,
     * 그렇지 않으면 nullable로 처리합니다.
     *
     * @param  string  $currentTab  현재 활성 탭
     * @param  string  $targetMailer  규칙이 적용될 대상 메일러 (smtp, mailgun, ses)
     * @param  string|array  $additionalRules  추가 규칙
     * @return array 검증 규칙 배열
     */
    private function getMailerRules(string $currentTab, string $targetMailer, string|array $additionalRules): array
    {
        $mailer = $this->input('mail.mailer', 'smtp');
        $isRequired = $currentTab === 'mail' && $mailer === $targetMailer;
        $baseRules = $isRequired ? ['required'] : ['nullable'];

        if (is_string($additionalRules)) {
            return array_merge($baseRules, explode('|', $additionalRules));
        }

        return array_merge($baseRules, $additionalRules);
    }

    /**
     * 인증 토큰 유지시간에 대한 검증 규칙을 반환합니다.
     * 0이면 무한대, 30~3600 분 사이 값만 허용
     *
     * @param  string  $currentTab  현재 탭
     * @return array 검증 규칙 배열
     */
    private function getSecurityTabAuthTokenRules(string $currentTab): array
    {
        return [
            'nullable',
            'integer',
            'min:'.config('core.settings_limits.security_auth_token_lifetime_min', 0),
            'max:'.config('core.settings_limits.security_auth_token_lifetime_max', 3600),
            function ($attribute, $value, $fail) {
                // 0은 무한대를 의미하므로 허용, 그 외에는 30 이상이어야 함
                if ($value !== null && $value !== 0 && $value < 30) {
                    $fail(__('validation.settings.auth_token_lifetime_range'));
                }
            },
        ];
    }

    /**
     * 허용 확장자에 대한 검증 규칙을 반환합니다.
     * 문자열(콤마 구분) 또는 배열 형태 모두 허용합니다.
     *
     * @param  string  $currentTab  현재 탭
     * @return array 검증 규칙 배열
     */
    private function getAllowedExtensionsRules(string $currentTab): array
    {
        $baseRules = $currentTab === 'upload' ? ['required'] : ['nullable'];

        return array_merge($baseRules, [
            function ($attribute, $value, $fail) {
                // 배열인 경우
                if (is_array($value)) {
                    $joined = implode(',', $value);
                    if (strlen($joined) > 500) {
                        $fail(__('validation.settings.allowed_extensions_max'));
                    }

                    return;
                }

                // 문자열인 경우
                if (is_string($value)) {
                    if (strlen($value) > 500) {
                        $fail(__('validation.settings.allowed_extensions_max'));
                    }

                    return;
                }

                // 그 외 타입은 에러
                $fail(__('validation.settings.allowed_extensions_invalid_type'));
            },
        ]);
    }

    /**
     * 캐시 TTL에 대한 검증 규칙을 반환합니다.
     * 0이면 무한대, 1~14400 초 사이 값만 허용
     *
     * @param  string  $currentTab  현재 탭
     * @return array 검증 규칙 배열
     */
    private function getAdvancedTabCacheTtlRules(string $currentTab): array
    {
        $baseRules = $currentTab === 'advanced' ? ['required'] : ['nullable'];

        return array_merge($baseRules, [
            'integer',
            'min:'.config('core.settings_limits.advanced_cache_ttl_min', 0),
            'max:'.config('core.settings_limits.advanced_cache_ttl_max', 14400),
        ]);
    }

    /**
     * 드라이버 가용성 검증 rule 을 반환합니다.
     *
     * 선택된 드라이버가 현재 서버에서 실제로 동작 가능한지(어댑터 클래스·PHP 확장 존재)를
     * 저장 시점에 검사합니다. 사용 불능 드라이버가 저장되면 사이트 전면 다운으로 이어질 수
     * 있으므로(예: phpredis 확장 없는 서버의 redis) 서버 게이트로 차단합니다.
     *
     * @param  string  $category  드라이버 카테고리 (storage, cache, session, queue)
     * @return \Closure 검증 클로저
     */
    private function getDriverUsabilityRule(string $category): \Closure
    {
        return function ($attribute, $value, $fail) use ($category) {
            if (empty($value)) {
                return;
            }

            $registry = app(DriverRegistryService::class);

            if (! $registry->isDriverUsable($category, $value)) {
                $fail(__('validation.settings.driver_unusable', [
                    'driver' => $value,
                    'reason' => $registry->usabilityFailureReason($category, $value),
                ]));
            }
        };
    }

    /**
     * 사이트맵 gzip 을 켤 때 서버에 zlib(gzencode)이 있는지 검사하는 규칙을 반환합니다.
     *
     * zlib 은 코어 기준 「선택」 확장이다. 확장이 로드돼 있어도 `disable_functions` 로 함수만 막힌 서버가 있어
     * 실제로 부를 함수(`gzencode`)로 판정한다.
     *
     * @return \Closure 검증 클로저
     */
    private function sitemapGzipRequiresZlibRule(): \Closure
    {
        return function ($attribute, $value, $fail) {
            if (filter_var($value, FILTER_VALIDATE_BOOLEAN) && ! app(PhpExtensionProbe::class)->functionAvailable('gzencode')) {
                $fail(__('validation.settings.sitemap_gzip_requires_zlib'));
            }
        };
    }

    /**
     * 값이 드라이버 카탈로그(코어 + 플러그인 훅 등록)에 있는지 검사하는 규칙을 반환합니다.
     *
     * 선택지의 단일 출처는 `DriverRegistryService` 다 — 화면 셀렉트가 그 목록을 그대로 그린다. 정적 목록으로 막으면
     * 플러그인이 등록한 드라이버를 화면에서 골라도 저장이 422 로 끝난다.
     *
     * `$coreValues` 는 카탈로그에 없지만 예전부터 저장을 받던 코어 값이다(캐시 `memcached` 등) — 이미 그 값을 쓰는 사이트의
     * 저장이 막히지 않게 계속 받는다.
     *
     * @param  string  $category  드라이버 카테고리
     * @param  string  $messageKey  실패 메시지 다국어 키
     * @param  array<int, string>  $coreValues  카탈로그 밖이지만 받는 코어 값
     * @return \Closure 검증 클로저
     */
    private function getDriverCatalogRule(string $category, string $messageKey, array $coreValues = []): \Closure
    {
        return function ($attribute, $value, $fail) use ($category, $messageKey, $coreValues) {
            if ($value === null || $value === '') {
                return;
            }

            if (is_string($value) && in_array($value, $coreValues, true)) {
                return;
            }

            if (! is_string($value) || ! app(DriverRegistryService::class)->isDriverAvailable($category, $value)) {
                $fail(__($messageKey));
            }
        };
    }

    /**
     * 공개 자산 디스크에 대한 검증 규칙을 반환합니다.
     *
     * 선택지가 코어 3종 + 플러그인 훅 등록 디스크로 동적이라 정적 Rule::in 을 쓸 수 없고,
     * DriverRegistryService 카탈로그 조회로 판정합니다.
     *
     * @return array 검증 규칙 배열
     */
    private function getPublicAssetDiskRules(): array
    {
        return [
            'nullable',
            'string',
            'max:100',
            function ($attribute, $value, $fail) {
                if ($value === null || $value === '') {
                    return;
                }

                if (! app(DriverRegistryService::class)->isDriverAvailable('public_asset', $value)) {
                    $fail(__('validation.settings.public_asset_disk_invalid'));
                }
            },
        ];
    }

    /**
     * 웹서버 파일 위임 방식이 카탈로그(none/x-sendfile/x-accel-redirect)에 있는지 검사하는 규칙을 반환합니다.
     *
     * 선택지의 단일 출처는 `DriverRegistryService` 다 — 화면 셀렉트가 그 목록을 그대로 그린다.
     *
     * @return \Closure 검증 클로저
     */
    private function getFileDelegationRule(): \Closure
    {
        return function ($attribute, $value, $fail) {
            if ($value === null || $value === '') {
                return;
            }

            if (! app(DriverRegistryService::class)->isDriverAvailable('file_delegation', (string) $value)) {
                $fail(__('validation.settings.file_delegation_invalid'));
            }
        };
    }

    /**
     * 이미지 처리 엔진이 카탈로그(코어 엔진 + 플러그인 등록 엔진)에 있는지 검사하는 규칙을 반환합니다.
     *
     * 코어 엔진은 카탈로그 소속을 묻지 않는다. 카탈로그는 쓸 수 없는 코어 엔진을 빼므로, 여기서 함께 거르면
     * imagick 이 없는 서버의 오류가 「올바른 엔진을 고르라」가 되어 진짜 사유(확장 없음)가 가려진다.
     * 그 판정은 뒤의 `getDriverUsabilityRule('image')` 가 사유와 함께 낸다.
     *
     * @return \Closure 검증 클로저
     */
    private function getImageDriverCatalogRule(): \Closure
    {
        return function ($attribute, $value, $fail) {
            if ($value === null || $value === '') {
                return;
            }

            $registry = app(DriverRegistryService::class);

            if (! $registry->isCoreDriver('image', $value) && ! $registry->isDriverAvailable('image', $value)) {
                $fail(__('validation.settings.image_driver_invalid'));
            }
        };
    }

    /**
     * 썸네일 규격 행 이름 규칙을 반환합니다.
     *
     * 행의 종류는 출처(`source`)와 화면이 붙인 `kind` 로 가린다. 고정 행과 og 행은 `core`, 확장 행은 확장 식별자,
     * 운영자 행은 `custom`(또는 없음)이다. 잠긴 행(고정, og, 확장)의 이름이 바뀌어 오면 막는다. 이름이 곧 `?size=` 값이라
     * 바꾸면 그 이름을 쓰던 화면과 레이아웃의 썸네일이 모두 원본으로 돌아간다.
     *
     *  - 고정 이름과 og(`xs` ~ `xl`, `og`)를 운영자 행이 쓰면 예약어 오류
     *  - `true`, `false`, `null`, `undefined`(`ThumbnailPresetRegistry::LITERAL_NAMES`)는 어느 행이든 오류 — 레이아웃
     *    `thumb('true')` 의 인자가 리터럴로 바뀌어 규격이 붙지 않는다
     *  - 확장 형식 이름(`{vendor-name}.{key}`)은 지금 켜진 확장이 등록한 이름만
     *  - 운영자 이름은 `ThumbnailPresetRegistry::CUSTOM_NAME_PATTERN`
     *
     * 중복은 같은 칸의 `distinct` 규칙이 낸다.
     *
     * @return \Closure 검증 클로저
     */
    private function thumbnailPresetNameRule(): \Closure
    {
        return function ($attribute, $value, $fail) {
            if (! is_string($value) || $value === '') {
                return;
            }

            $index = explode('.', (string) $attribute)[2] ?? null;
            $row = $index !== null ? $this->input("upload.thumbnail_presets.{$index}") : null;
            $row = is_array($row) ? $row : [];
            $source = is_string($row['source'] ?? null) ? $row['source'] : '';
            $kind = is_string($row['kind'] ?? null) ? $row['kind'] : '';
            $locked = in_array($kind, ['fixed', 'og', 'extension'], true)
                || ($source !== '' && $source !== ThumbnailSpec::SOURCE_CUSTOM);

            // 파이프 인자에서 불리언, null, undefined 로 바뀌는 낱말 — 행 종류와 무관하게 규격 이름이 될 수 없다
            if (in_array($value, ThumbnailPresetRegistry::LITERAL_NAMES, true)) {
                $fail(__('validation.settings.thumbnail_preset_name_literal', ['name' => $value]));

                return;
            }

            if (in_array($value, ThumbnailPresetRegistry::RESERVED, true)) {
                if (! $locked && ($source === ThumbnailSpec::SOURCE_CUSTOM || $kind === 'custom')) {
                    $fail(__('validation.settings.thumbnail_preset_name_reserved', ['name' => $value]));
                }

                return;
            }

            if (preg_match(ThumbnailPresetRegistry::EXTENSION_NAME_PATTERN, $value) === 1) {
                if (! array_key_exists($value, app(ThumbnailPresetRegistry::class)->extensionDefaults())) {
                    $fail(__('validation.settings.thumbnail_preset_extension_unknown', ['name' => $value]));
                }

                return;
            }

            if ($locked) {
                $fail(__('validation.settings.thumbnail_preset_name_locked'));

                return;
            }

            if (! ThumbnailPresetRegistry::isValidCustomName($value)) {
                $fail(__('validation.settings.thumbnail_preset_name_format'));
            }
        };
    }

    /**
     * 본문 이미지 규격이 「저장 뒤에 켜져 있을」 규격인지 검사하는 규칙을 반환합니다.
     *
     * 같은 저장 요청이 규격 표도 함께 보내면 그 표 기준이다. 새로 추가한 규격을 바로 고르거나, 지금 고른 규격을
     * 끄면서 그대로 두는 경우를 저장 전에 판정해야 한다. 표에 없는 고정 규격과 확장 규격은 지금 값을 그대로 쓴다
     * (저장이 기존 값을 보충한다). 운영자 규격은 표에 있는 것만 남는다.
     *
     * @return \Closure 검증 클로저
     */
    private function thumbnailContentPresetRule(): \Closure
    {
        return function ($attribute, $value, $fail) {
            if ($value === null || $value === '') {
                return;
            }

            $submitted = $this->input('upload.thumbnail_presets');
            $enabled = [];

            foreach (app(ThumbnailPresetRegistry::class)->all() as $spec) {
                if (! is_array($submitted) || $spec->source !== ThumbnailSpec::SOURCE_CUSTOM) {
                    $enabled[$spec->name] = $spec->enabled;
                }
            }

            foreach (is_array($submitted) ? $submitted : [] as $row) {
                if (is_array($row) && is_string($row['name'] ?? null) && $row['name'] !== '') {
                    $enabled[$row['name']] = filter_var($row['enabled'] ?? true, FILTER_VALIDATE_BOOLEAN);
                }
            }

            if (($enabled[$value] ?? false) !== true) {
                $fail(__('validation.settings.thumbnail_content_preset_invalid'));
            }
        };
    }

    /**
     * 썸네일 저장 디스크가 그 종류의 선택지에 있는지 검사하는 규칙을 반환합니다.
     *
     * 선택지는 화면 메타와 같은 `ThumbnailDiskOptions` 에서 읽는다.
     *
     * @param  string  $kind  `public` 또는 `gated`
     * @return \Closure 검증 클로저
     */
    private function thumbnailDiskRule(string $kind): \Closure
    {
        return function ($attribute, $value, $fail) use ($kind) {
            if ($value === null || $value === '') {
                return;
            }

            if (! in_array($value, app(ThumbnailDiskOptions::class)->ids($kind), true)) {
                $fail(__($kind === ThumbnailStore::KIND_GATED
                    ? 'validation.settings.thumbnail_disk_gated_invalid'
                    : 'validation.settings.thumbnail_disk_public_invalid'));
            }
        };
    }

    /**
     * 추가 검증을 위해 validator after 콜백을 등록합니다.
     *
     * 목적별 프로바이더(purpose_providers) 매핑은 purpose id 에 점(.)이 포함될 수
     * 있어 단일 깊이 와일드카드 룰로는 leaf 값을 검증할 수 없습니다.
     * 임의 깊이의 leaf 값을 재귀 순회하며 string|max:100 으로 검증합니다.
     *
     * @param  Validator  $validator  검증기 인스턴스
     * @return void
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $purposeProviders = $this->input('identity.purpose_providers');

            if (is_array($purposeProviders)) {
                $this->validatePurposeProviderLeaves(
                    $purposeProviders,
                    'identity.purpose_providers',
                    $validator
                );
            }

            $this->validateIpRestrictionSelfLockout($validator);
            $this->validatePrivacyDormantThresholds($validator);
            $this->validatePasswordExpiryThresholds($validator);
            $this->validateQueueWorkers($validator);
            $this->validateNonEmptyExtensionLists($validator);
        });
    }

    /**
     * 큐 워커 등록(연결·연결별 큐)의 교차 규칙을 검사합니다 (공개 #139 V2·V3·V4·V5·V9).
     *
     * - V2 같은 연결이 두 번 — 두 번째 칸에 오류
     * - V3 현재 큐 드라이버(sync 가 아닌) 연결을 목록에서 뺐다 — 목록이 비면 「현재 드라이버 연결 하나」라 통과
     * - V4 큐 목록의 키가 등록할 수 없는(정의되지 않은) 연결 — 화면 밖 직접 요청 방어
     * - V5 등록한 연결의 큐 목록이 비었다
     * - V9 한 연결 안에 같은 큐 이름이 두 번 — 와일드카드 `distinct` 는 연결을 넘어 비교하므로 쓰지 않는다
     *
     * 형식 오류(배열이 아님)는 rules() 가 먼저 보고하므로 여기서는 배열일 때만 본다.
     *
     * @param  Validator  $validator  검증기 인스턴스
     * @return void 검증기에 오류를 직접 더한다
     */
    private function validateQueueWorkers(Validator $validator): void
    {
        $drivers = $this->input('drivers');

        if (! is_array($drivers)) {
            return;
        }

        $connections = $drivers['queue_connections'] ?? null;
        $queueNames = $drivers['queue_names'] ?? null;

        if (is_array($connections)) {
            $seen = [];
            foreach (array_values($connections) as $index => $connection) {
                if (is_string($connection) && in_array($connection, $seen, true)) {
                    $validator->errors()->add("drivers.queue_connections.{$index}", __('validation.settings.queue_connection_duplicate'));
                }
                $seen[] = $connection;
            }

            $driver = (string) ($drivers['queue_driver'] ?? config('queue.default', 'sync'));
            $registrable = app(QueueWorkerRegistry::class)->registrableConnectionNames();

            if ($connections !== [] && in_array($driver, $registrable, true) && ! in_array($driver, $connections, true)) {
                $validator->errors()->add('drivers.queue_connections', __('validation.settings.queue_connection_default_required', ['driver' => $driver]));
            }
        }

        if (! is_array($queueNames)) {
            return;
        }

        $registrable = app(QueueWorkerRegistry::class)->registrableConnectionNames();
        $registered = is_array($connections) ? $connections : [];

        foreach ($queueNames as $connection => $names) {
            if (! in_array((string) $connection, $registrable, true)) {
                $validator->errors()->add('drivers.queue_names', __('validation.settings.queue_names_connection_unknown', ['connection' => (string) $connection]));

                continue;
            }

            if (! is_array($names)) {
                continue;
            }

            if ($names === [] && in_array((string) $connection, $registered, true)) {
                $validator->errors()->add("drivers.queue_names.{$connection}", __('validation.settings.queue_names_required', ['connection' => (string) $connection]));

                continue;
            }

            $seen = [];
            foreach ($names as $name) {
                if (is_string($name) && $name !== '' && in_array($name, $seen, true)) {
                    $validator->errors()->add("drivers.queue_names.{$connection}", __('validation.settings.queue_name_duplicate', ['connection' => (string) $connection, 'name' => $name]));

                    break;
                }
                $seen[] = $name;
            }
        }
    }

    /**
     * 비밀번호 만료 사전 안내일이 만료 기간보다 짧은지 검사합니다.
     *
     * 휴면(`validatePrivacyDormantThresholds`)과 같은 구조다 — 안내일이 기간과 같거나 길면 안내 창이
     * 만료 이후로 접혀 사전 안내 없이 만료와 안내가 같은 날 일어난다. 저장은 탭 몫만 보내므로
     * 저장값 위에 제출분을 얹어 "저장 후 설정" 으로 판정한다. 형식 오류가 있으면 그것만 먼저 보고한다.
     *
     * @param  Validator  $validator  검증기 인스턴스
     * @return void 검증기에 오류를 직접 더한다
     */
    private function validatePasswordExpiryThresholds(Validator $validator): void
    {
        if ($this->input('_tab') !== 'security') {
            return;
        }

        $submitted = $this->input('security');

        if (! is_array($submitted)) {
            return;
        }

        foreach (array_keys($validator->errors()->messages()) as $field) {
            if (str_starts_with($field, 'security.password_expiry_')) {
                return;
            }
        }

        $stored = app(ConfigRepositoryInterface::class)->getCategory('security');
        $effective = array_merge(is_array($stored) ? $stored : [], $submitted);

        // 만료를 켜지 않았으면 기간 순서는 아직 아무 일도 하지 않는다 — 켤 때 막는다.
        if (! filter_var($effective['password_expiry_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        $expiryDays = (int) ($effective['password_expiry_days'] ?? 0);
        $noticeDays = (int) ($effective['password_expiry_notice_days'] ?? 0);

        if ($noticeDays >= $expiryDays) {
            $validator->errors()->add(
                'security.password_expiry_notice_days',
                __('validation.settings.password_expiry_notice_days_lt_expiry_days')
            );
        }
    }

    /**
     * 휴면 기간 3필드의 순서가 성립하는지 검사합니다.
     *
     * 사전 통지는 "전환 며칠 전" 이므로 전환일보다 짧아야 뜻이 있습니다. 통지일이 전환일과
     * 같거나 길면 통지 대상 조건(`last_login_at <= now - (전환일 - 통지일)`)이 미래·현재로 접혀
     * **전환과 통지가 같은 날 한꺼번에 일어납니다** — 법이 요구하는 사전 안내가 사라지는데
     * 커맨드는 정상 종료하므로 아무 경고가 없습니다. 그래서 저장 단계에서 막습니다.
     *
     * 저장은 탭 몫만 보내므로 제출분만으로는 판정할 수 없습니다(통지일만 고친 저장). 저장 경로와
     * 같은 병합(저장값 위에 제출분)으로 "저장 후 설정" 을 재구성해 봅니다.
     *
     * @param  Validator  $validator  검증기 인스턴스
     * @return void 검증기에 오류를 직접 더한다
     */
    private function validatePrivacyDormantThresholds(Validator $validator): void
    {
        if ($this->input('_tab') !== 'privacy') {
            return;
        }

        $submitted = $this->input('privacy');

        if (! is_array($submitted)) {
            return;
        }

        // 형식 오류가 있으면 그것부터 고치게 한다 — 깨진 값으로 순서를 재면 엉뚱한 안내가 된다.
        foreach (array_keys($validator->errors()->messages()) as $field) {
            if (str_starts_with($field, 'privacy.')) {
                return;
            }
        }

        $stored = app(ConfigRepositoryInterface::class)->getCategory('privacy');
        $effective = array_merge(is_array($stored) ? $stored : [], $submitted);

        // 휴면을 켜지 않았으면 기간 순서는 아직 아무 일도 하지 않는다 — 켤 때 막는다.
        if (! filter_var($effective['dormant_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        $dormantDays = (int) ($effective['dormant_days'] ?? 0);
        $noticeDays = (int) ($effective['dormant_notice_days'] ?? 0);

        if ($noticeDays >= $dormantDays) {
            $validator->errors()->add(
                'privacy.dormant_notice_days',
                __('validation.settings.privacy_dormant_notice_days_lt_dormant_days')
            );
        }
    }

    /**
     * IP 접근 제한 저장이 저장하는 관리자 자신을 잠그는지 검사합니다.
     *
     * 저장이 끝나면 다음 요청부터 곧바로 차단이 걸린다. 현재 IP 가 빠진 목록을 저장하게 두면
     * 되돌릴 화면까지 함께 잃고 구제 수단은 셸뿐이다 — 그래서 저장 **전에** 422 로 막는다.
     *
     * 판정은 실제 차단과 같은 `IpAccessMatcher::decide()` 를 그대로 쓰고, 입력도 저장 경로와 같은
     * 병합(저장값 위에 제출분)으로 "저장 후 설정" 을 재구성한다. 관리자 영역 축뿐 아니라 규칙 축도
     * 함께 본다 — 설정 화면이나 다시 들어올 로그인 경로를 막는 규칙에서 자기 IP 를 빼도 같은 잠금이
     * 된다. 대조할 경로 목록은 판정과 같은 곳(`IpAccessMatcher::SELF_LOCKOUT_PATHS`)이 소유한다.
     *
     * @param  Validator  $validator  검증기 인스턴스
     * @return void 검증기에 오류를 직접 더한다
     */
    private function validateIpRestrictionSelfLockout(Validator $validator): void
    {
        if ($this->input('_tab') !== 'security') {
            return;
        }

        $submitted = $this->input('security');

        if (! is_array($submitted)) {
            return;
        }

        // 형식 오류가 있으면 그것부터 고치게 한다 — 깨진 목록으로 잠금을 판정하면 엉뚱한 안내가 된다.
        foreach (array_keys($validator->errors()->messages()) as $field) {
            if (str_starts_with($field, 'security.admin_allowed_ips') || str_starts_with($field, 'security.blocked_ips') || str_starts_with($field, 'security.ip_restriction')) {
                return;
            }
        }

        $stored = app(ConfigRepositoryInterface::class)->getCategory('security');
        $effective = array_merge($stored, $submitted);
        $ip = $this->ip();

        foreach ([$this->path(), ...IpAccessMatcher::SELF_LOCKOUT_PATHS] as $path) {
            try {
                $decision = IpAccessMatcher::decide($ip, $path, $effective);
            } catch (\UnexpectedValueException) {
                // 저장값 쪽 형태가 깨진 경우다 — 제출분이 그 키를 덮지 않았으면 여기서 판정할 수 없다.
                return;
            }

            if ($decision === null) {
                continue;
            }

            if ($decision['axis'] === IpAccessMatcher::AXIS_BLOCKED) {
                $validator->errors()->add('security.blocked_ips', __('validation.settings.ip_blocked_self_lockout', [
                    'ip' => (string) $ip,
                ]));
            } elseif ($decision['axis'] === IpAccessMatcher::AXIS_ADMIN) {
                $validator->errors()->add('security.admin_allowed_ips', __('validation.settings.ip_restriction_self_lockout', [
                    'ip' => (string) $ip,
                ]));
            } else {
                $validator->errors()->add('security.ip_restriction_rules', __('validation.settings.ip_restriction_self_lockout_rule', [
                    'ip' => (string) $ip,
                    'pattern' => (string) $decision['pattern'],
                ]));
            }

            return;
        }
    }

    /**
     * 목적별 프로바이더 매핑을 재귀 순회하며 leaf 값을 검증합니다.
     *
     * purpose id 에 점(.)이 포함될 수 있습니다 (예: KG이니시스 플러그인의
     * `inicis.adult_verification`). 프론트엔드 폼 자동 바인딩이 dot-notation name
     * (`identity.purpose_providers.inicis.adult_verification`) 을 중첩 객체로 풀어
     * `purpose_providers.inicis = { adult_verification: '...' }` 형태로 전송하므로,
     * 깊이에 무관하게 각 leaf 값을 검증하고 위반 시 전체 dot-path 키로 에러를 부착합니다.
     * 백엔드 조회(IdentityVerificationManager::resolveForPurpose) 가 config dot-path
     * 라 이 중첩 구조 자체는 정상입니다.
     *
     * @param  array<string, mixed>  $node  검증할 노드 (purpose_providers 또는 중첩 하위)
     * @param  string  $path  현재 노드의 dot-path (에러 키 prefix)
     * @param  Validator  $validator  검증기 인스턴스
     * @return void
     */
    private function validatePurposeProviderLeaves(array $node, string $path, $validator): void
    {
        foreach ($node as $key => $value) {
            $childPath = $path.'.'.$key;

            if (is_array($value)) {
                $this->validatePurposeProviderLeaves($value, $childPath, $validator);

                continue;
            }

            // null / '' (기본 프로바이더 사용) 은 허용
            if ($value === null || $value === '') {
                continue;
            }

            if (! is_string($value)) {
                $validator->errors()->add($childPath, __('validation.settings.identity_purpose_provider_string'));

                continue;
            }

            if (mb_strlen($value) > 100) {
                $validator->errors()->add($childPath, __('validation.settings.identity_purpose_provider_max'));
            }
        }
    }

    /**
     * 지원되는 검색엔진 드라이버 목록을 반환합니다.
     *
     * 플러그인이 `core.search.engine_drivers` 필터 훅으로 등록한 드라이버를 포함합니다.
     *
     * @return array<string>
     */
    private function getSupportedSearchEngineDrivers(): array
    {
        $drivers = HookManager::applyFilters(
            'core.search.engine_drivers',
            ['mysql-fulltext' => DatabaseFulltextEngine::class]
        );

        return array_keys($drivers);
    }

    /**
     * Get custom messages for validator errors.
     *
     * nested 구조에 맞게 'category.field.rule' 형식으로 정의합니다.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            // 일반 설정 - 필수 필드
            'general.site_name.required' => __('validation.settings.site_name_required'),
            'general.site_name.max' => __('validation.settings.site_name_max'),
            'general.site_url.required' => __('validation.settings.site_url_required'),
            'general.site_url.url' => __('validation.settings.site_url_invalid'),
            'general.site_url.max' => __('validation.settings.site_url_max'),
            'general.user_screen_url.url' => __('validation.settings.user_screen_url_invalid'),
            'general.user_screen_url.max' => __('validation.settings.user_screen_url_max'),
            'general.site_description.max' => __('validation.settings.site_description_max'),
            'general.admin_email.required' => __('validation.settings.admin_email_required'),
            'general.admin_email.email' => __('validation.settings.admin_email_invalid'),
            'general.admin_email.max' => __('validation.settings.admin_email_max'),
            'general.timezone.required' => __('validation.settings.timezone_required'),
            'general.timezone.in' => __('validation.settings.timezone_invalid'),
            'general.language.required' => __('validation.settings.language_required'),
            'general.language.in' => __('validation.settings.language_invalid'),
            'general.currency.max' => __('validation.settings.currency_max'),

            // 메일 설정
            'mail.mailer.required' => __('validation.settings.mailer_required'),
            'mail.mailer.in' => __('validation.settings.mailer_invalid'),
            'mail.host.required' => __('validation.settings.host_required'),
            'mail.host.max' => __('validation.settings.host_max'),
            'mail.port.required' => __('validation.settings.port_required'),
            'mail.port.integer' => __('validation.settings.port_integer'),
            'mail.port.min' => __('validation.settings.port_min'),
            'mail.port.max' => __('validation.settings.port_max'),
            'mail.username.max' => __('validation.settings.username_max'),
            'mail.password.max' => __('validation.settings.password_max'),
            'mail.encryption.in' => __('validation.settings.encryption_invalid'),
            'mail.from_address.required' => __('validation.settings.from_address_required'),
            'mail.from_address.email' => __('validation.settings.from_address_invalid'),
            'mail.from_address.max' => __('validation.settings.from_address_max'),
            'mail.from_name.required' => __('validation.settings.from_name_required'),
            'mail.from_name.max' => __('validation.settings.from_name_max'),

            // 업로드 설정
            'upload.max_file_size.required' => __('validation.settings.max_file_size_required'),
            'upload.max_file_size.integer' => __('validation.settings.max_file_size_integer'),
            'upload.max_file_size.min' => __('validation.settings.max_file_size_min'),
            'upload.max_file_size.max' => __('validation.settings.max_file_size_max'),
            'upload.allowed_extensions.required' => __('validation.settings.allowed_extensions_required'),
            'upload.allowed_extensions.max' => __('validation.settings.allowed_extensions_max'),
            'upload.image_max_width.integer' => __('validation.settings.image_max_width_integer'),
            'upload.image_max_width.min' => __('validation.settings.image_max_width_min'),
            'upload.image_max_width.max' => __('validation.settings.image_max_width_max'),
            'upload.image_max_height.integer' => __('validation.settings.image_max_height_integer'),
            'upload.image_max_height.min' => __('validation.settings.image_max_height_min'),
            'upload.image_max_height.max' => __('validation.settings.image_max_height_max'),
            'upload.image_quality.integer' => __('validation.settings.image_quality_integer'),
            'upload.image_quality.min' => __('validation.settings.image_quality_min'),
            'upload.image_quality.max' => __('validation.settings.image_quality_max'),
            'upload.orphan_cleanup_enabled.boolean' => __('validation.settings.orphan_cleanup_enabled_boolean'),
            'upload.orphan_retention_days.integer' => __('validation.settings.orphan_retention_days_integer'),
            'upload.orphan_retention_days.min' => __('validation.settings.orphan_retention_days_min'),
            'upload.orphan_retention_days.max' => __('validation.settings.orphan_retention_days_max'),
            'upload.thumbnail_presets.array' => __('validation.settings.thumbnail_presets_array'),
            'upload.thumbnail_presets.max' => __('validation.settings.thumbnail_presets_max', ['max' => config('core.settings_limits.upload_thumbnail_presets_max', 30)]),
            'upload.thumbnail_presets.*.name.required' => __('validation.settings.thumbnail_preset_name_required'),
            'upload.thumbnail_presets.*.name.distinct' => __('validation.settings.thumbnail_preset_name_distinct'),
            'upload.thumbnail_presets.*.width.required' => __('validation.settings.thumbnail_preset_width_required'),
            'upload.thumbnail_presets.*.width.integer' => __('validation.settings.thumbnail_preset_size_integer'),
            'upload.thumbnail_presets.*.width.min' => __('validation.settings.thumbnail_preset_size_range', ['min' => config('core.settings_limits.upload_thumbnail_width_min', 16), 'max' => config('core.settings_limits.upload_thumbnail_width_max', 4096)]),
            'upload.thumbnail_presets.*.width.max' => __('validation.settings.thumbnail_preset_size_range', ['min' => config('core.settings_limits.upload_thumbnail_width_min', 16), 'max' => config('core.settings_limits.upload_thumbnail_width_max', 4096)]),
            'upload.thumbnail_presets.*.height.required_unless' => __('validation.settings.thumbnail_preset_height_required'),
            'upload.thumbnail_presets.*.height.integer' => __('validation.settings.thumbnail_preset_size_integer'),
            'upload.thumbnail_presets.*.height.min' => __('validation.settings.thumbnail_preset_size_range', ['min' => config('core.settings_limits.upload_thumbnail_height_min', 16), 'max' => config('core.settings_limits.upload_thumbnail_height_max', 4096)]),
            'upload.thumbnail_presets.*.height.max' => __('validation.settings.thumbnail_preset_size_range', ['min' => config('core.settings_limits.upload_thumbnail_height_min', 16), 'max' => config('core.settings_limits.upload_thumbnail_height_max', 4096)]),
            'upload.thumbnail_presets.*.quality.integer' => __('validation.settings.thumbnail_preset_quality_range', ['min' => config('core.settings_limits.upload_image_quality_min', 1), 'max' => config('core.settings_limits.upload_image_quality_max', 100)]),
            'upload.thumbnail_presets.*.quality.min' => __('validation.settings.thumbnail_preset_quality_range', ['min' => config('core.settings_limits.upload_image_quality_min', 1), 'max' => config('core.settings_limits.upload_image_quality_max', 100)]),
            'upload.thumbnail_presets.*.quality.max' => __('validation.settings.thumbnail_preset_quality_range', ['min' => config('core.settings_limits.upload_image_quality_min', 1), 'max' => config('core.settings_limits.upload_image_quality_max', 100)]),
            'upload.thumbnail_presets.*.fit.required' => __('validation.settings.thumbnail_preset_fit_invalid'),
            'upload.thumbnail_presets.*.fit.in' => __('validation.settings.thumbnail_preset_fit_invalid'),
            'upload.thumbnail_presets.*.anchor.in' => __('validation.settings.thumbnail_preset_anchor_invalid'),
            'upload.thumbnail_presets.*.format.in' => __('validation.settings.thumbnail_preset_format_invalid'),

            // SEO 설정
            'seo.meta_title_suffix.max' => __('validation.settings.meta_title_suffix_max'),
            'seo.meta_description.max' => __('validation.settings.meta_description_max'),
            'seo.meta_keywords.max' => __('validation.settings.meta_keywords_max'),
            'seo.google_analytics_id.max' => __('validation.settings.google_analytics_id_max'),
            'seo.google_site_verification.max' => __('validation.settings.google_site_verification_max'),
            'seo.naver_site_verification.max' => __('validation.settings.naver_site_verification_max'),
            'seo.generator_enabled.boolean' => __('validation.settings.generator_enabled_boolean'),
            'seo.generator_content.string' => __('validation.settings.generator_content_string'),
            'seo.generator_content.max' => __('validation.settings.generator_content_max'),
            'seo.bot_user_agents.array' => __('validation.settings.bot_user_agents_array'),
            'seo.bot_user_agents.*.string' => __('validation.settings.bot_user_agents_item_string'),
            'seo.bot_user_agents.*.max' => __('validation.settings.bot_user_agents_item_max'),
            'seo.bot_detection_enabled.boolean' => __('validation.settings.bot_detection_enabled_boolean'),
            'seo.bot_detection_library_enabled.boolean' => __('validation.settings.bot_detection_library_enabled_boolean'),
            'seo.og_default_site_name.string' => __('validation.settings.og_default_site_name_string'),
            'seo.og_default_site_name.max' => __('validation.settings.og_default_site_name_max'),
            'seo.og_image_default_width.integer' => __('validation.settings.og_image_default_width_integer'),
            'seo.og_image_default_width.min' => __('validation.settings.og_image_default_width_min'),
            'seo.og_image_default_width.max' => __('validation.settings.og_image_default_width_max'),
            'seo.og_image_default_height.integer' => __('validation.settings.og_image_default_height_integer'),
            'seo.og_image_default_height.min' => __('validation.settings.og_image_default_height_min'),
            'seo.og_image_default_height.max' => __('validation.settings.og_image_default_height_max'),
            'seo.twitter_default_card.string' => __('validation.settings.twitter_default_card_string'),
            'seo.twitter_default_card.in' => __('validation.settings.twitter_default_card_in'),
            'seo.twitter_default_site.string' => __('validation.settings.twitter_default_site_string'),
            'seo.twitter_default_site.max' => __('validation.settings.twitter_default_site_max'),
            'seo.cache_enabled.boolean' => __('validation.settings.seo_cache_enabled_boolean'),
            'seo.cache_ttl.integer' => __('validation.settings.seo_cache_ttl_integer'),
            'seo.cache_ttl.min' => __('validation.settings.seo_cache_ttl_min'),
            'seo.cache_ttl.max' => __('validation.settings.seo_cache_ttl_max'),
            'seo.sitemap_enabled.boolean' => __('validation.settings.sitemap_enabled_boolean'),
            'seo.sitemap_cache_ttl.integer' => __('validation.settings.sitemap_cache_ttl_integer'),
            'seo.sitemap_cache_ttl.min' => __('validation.settings.sitemap_cache_ttl_min'),
            'seo.sitemap_cache_ttl.max' => __('validation.settings.sitemap_cache_ttl_max'),
            'seo.sitemap_urls_per_file.integer' => __('validation.settings.sitemap_urls_per_file_integer'),
            'seo.sitemap_urls_per_file.min' => __('validation.settings.sitemap_urls_per_file_min'),
            'seo.sitemap_urls_per_file.max' => __('validation.settings.sitemap_urls_per_file_max'),
            'seo.sitemap_gzip.boolean' => __('validation.settings.sitemap_gzip_boolean'),
            'seo.sitemap_serve_stale_on_miss.boolean' => __('validation.settings.sitemap_serve_stale_on_miss_boolean'),
            'seo.sitemap_max_urls_per_contributor.integer' => __('validation.settings.sitemap_max_urls_per_contributor_integer'),
            'seo.sitemap_max_urls_per_contributor.min' => __('validation.settings.sitemap_max_urls_per_contributor_min'),
            'seo.sitemap_hreflang_enabled.boolean' => __('validation.settings.sitemap_hreflang_enabled_boolean'),

            // 보안 설정
            'security.force_https.required' => __('validation.settings.force_https_required'),
            'security.force_https.boolean' => __('validation.settings.force_https_boolean'),
            'security.login_attempt_enabled.required' => __('validation.settings.login_attempt_enabled_required'),
            'security.login_attempt_enabled.boolean' => __('validation.settings.login_attempt_enabled_boolean'),
            'security.auth_token_lifetime.integer' => __('validation.settings.auth_token_lifetime_integer'),
            'security.auth_token_lifetime.min' => __('validation.settings.auth_token_lifetime_min'),
            'security.auth_token_lifetime.max' => __('validation.settings.auth_token_lifetime_max'),
            'security.allow_internal_outbound_urls.boolean' => __('validation.settings.allow_internal_outbound_urls_boolean'),
            'security.extension_block_unsigned.boolean' => __('extension_integrity.validation.block_unsigned_boolean'),
            'security.max_login_attempts.integer' => __('validation.settings.max_login_attempts_integer'),
            'security.max_login_attempts.min' => __('validation.settings.max_login_attempts_min'),
            'security.max_login_attempts.max' => __('validation.settings.max_login_attempts_max'),
            'security.login_lockout_time.integer' => __('validation.settings.login_lockout_time_integer'),
            'security.login_lockout_time.min' => __('validation.settings.login_lockout_time_min'),
            'security.login_lockout_time.max' => __('validation.settings.login_lockout_time_max'),
            // 비밀번호 정책 — 경계 숫자는 규칙의 :min/:max 가 채운다
            'security.password_require_char_types.boolean' => __('validation.settings.password_policy_boolean'),
            'security.password_block_identifier.boolean' => __('validation.settings.password_policy_boolean'),
            'security.password_block_repeated_chars.boolean' => __('validation.settings.password_policy_boolean'),
            'security.password_repeated_chars_length.integer' => __('validation.settings.password_policy_integer'),
            'security.password_repeated_chars_length.min' => __('validation.settings.password_policy_min'),
            'security.password_repeated_chars_length.max' => __('validation.settings.password_policy_max'),
            'security.password_block_sequential_chars.boolean' => __('validation.settings.password_policy_boolean'),
            'security.password_sequential_chars_length.integer' => __('validation.settings.password_policy_integer'),
            'security.password_sequential_chars_length.min' => __('validation.settings.password_policy_min'),
            'security.password_sequential_chars_length.max' => __('validation.settings.password_policy_max'),
            'security.password_reuse_prevention_enabled.boolean' => __('validation.settings.password_policy_boolean'),
            'security.password_reuse_count.integer' => __('validation.settings.password_policy_integer'),
            'security.password_reuse_count.min' => __('validation.settings.password_policy_min'),
            'security.password_reuse_count.max' => __('validation.settings.password_policy_max'),
            'security.password_expiry_enabled.boolean' => __('validation.settings.password_policy_boolean'),
            'security.password_expiry_days.integer' => __('validation.settings.password_policy_integer'),
            'security.password_expiry_days.min' => __('validation.settings.password_policy_min'),
            'security.password_expiry_days.max' => __('validation.settings.password_policy_max'),
            'security.password_expiry_notice_days.integer' => __('validation.settings.password_policy_integer'),
            'security.password_expiry_notice_days.min' => __('validation.settings.password_policy_min'),
            'security.password_expiry_notice_days.max' => __('validation.settings.password_policy_max'),
            'security.password_expiry_scope.string' => __('validation.settings.password_expiry_scope_in'),
            'security.password_expiry_scope.in' => __('validation.settings.password_expiry_scope_in'),
            'security.password_expiry_action.string' => __('validation.settings.password_expiry_action_in'),
            'security.password_expiry_action.in' => __('validation.settings.password_expiry_action_in'),
            'security.password_expiry_remind_days.integer' => __('validation.settings.password_policy_integer'),
            'security.password_expiry_remind_days.min' => __('validation.settings.password_policy_min'),
            'security.password_expiry_remind_days.max' => __('validation.settings.password_policy_max'),
            'security.password_reset_rate_limit_per_minute.integer' => __('validation.settings.rate_limit_per_minute_range'),
            'security.password_reset_rate_limit_per_minute.min' => __('validation.settings.rate_limit_per_minute_range'),
            'security.password_reset_rate_limit_per_minute.max' => __('validation.settings.rate_limit_per_minute_range'),
            'security.register_rate_limit_per_minute.integer' => __('validation.settings.rate_limit_per_minute_range'),
            'security.register_rate_limit_per_minute.min' => __('validation.settings.rate_limit_per_minute_range'),
            'security.register_rate_limit_per_minute.max' => __('validation.settings.rate_limit_per_minute_range'),
            'security.register_check_rate_limit_per_minute.integer' => __('validation.settings.rate_limit_per_minute_range'),
            'security.register_check_rate_limit_per_minute.min' => __('validation.settings.rate_limit_per_minute_range'),
            'security.register_check_rate_limit_per_minute.max' => __('validation.settings.rate_limit_per_minute_range'),
            'security.registration_blocked_email_domains.array' => __('validation.settings.blocked_email_domains_array'),
            'security.registration_blocked_email_domains.max' => __('validation.settings.blocked_email_domains_max', ['max' => EmailDomainPolicyService::MAX_ENTRIES]),
            'security.password_expiry_batch_size.integer' => __('validation.settings.password_policy_integer'),
            'security.password_expiry_batch_size.min' => __('validation.settings.password_policy_min'),
            'security.password_expiry_batch_size.max' => __('validation.settings.password_policy_max'),
            'security.activity_log_retention_days.integer' => __('validation.settings.password_policy_integer'),
            'security.activity_log_retention_days.min' => __('validation.settings.activity_log_retention_days_min'),
            'security.activity_log_retention_days.max' => __('validation.settings.password_policy_max'),
            // IP 접근 제한 (자기 잠금 문구는 withValidator() 가 현재 IP 를 넣어 직접 부착한다)
            'security.ip_restriction_enabled.boolean' => __('validation.settings.ip_restriction_enabled_boolean'),
            'security.admin_allowed_ips.array' => __('validation.settings.admin_allowed_ips_array'),
            'security.admin_allowed_ips.max' => __('validation.settings.admin_allowed_ips_max', ['max' => self::IP_LIST_MAX]),
            'security.blocked_ips.array' => __('validation.settings.blocked_ips_array'),
            'security.blocked_ips.max' => __('validation.settings.blocked_ips_max', ['max' => self::IP_LIST_MAX]),
            'security.ip_restriction_rules.array' => __('validation.settings.ip_restriction_rules_array'),
            'security.ip_restriction_rules.max' => __('validation.settings.ip_restriction_rules_max', ['max' => self::IP_RULES_MAX]),
            'security.ip_restriction_rules.*.array' => __('validation.settings.ip_restriction_rules_array'),
            'security.ip_restriction_rules.*.pattern.required' => __('validation.settings.ip_restriction_rule_pattern_required'),
            'security.ip_restriction_rules.*.pattern.string' => __('validation.settings.ip_restriction_rule_pattern_required'),
            'security.ip_restriction_rules.*.pattern.max' => __('validation.settings.ip_restriction_rule_pattern_max', ['max' => self::IP_RULE_TEXT_MAX]),
            'security.ip_restriction_rules.*.pattern.regex' => __('validation.settings.ip_restriction_rule_pattern_invalid'),
            'security.ip_restriction_rules.*.ips.required' => __('validation.settings.ip_restriction_rule_ips_required'),
            'security.ip_restriction_rules.*.ips.array' => __('validation.settings.ip_restriction_rule_ips_required'),
            'security.ip_restriction_rules.*.ips.max' => __('validation.settings.ip_restriction_rule_ips_max', ['max' => self::IP_LIST_MAX]),
            'security.ip_restriction_rules.*.memo.string' => __('validation.settings.ip_restriction_rule_memo_max', ['max' => self::IP_RULE_TEXT_MAX]),
            'security.ip_restriction_rules.*.memo.max' => __('validation.settings.ip_restriction_rule_memo_max', ['max' => self::IP_RULE_TEXT_MAX]),
            'security.ip_restriction_rules.*.enabled.boolean' => __('validation.settings.ip_restriction_rule_enabled_boolean'),
            'security.csp_mode.in' => __('validation.settings.csp_mode_in'),
            'security.csp_extra_script_hosts.array' => __('validation.settings.csp_extra_script_hosts_array'),
            'security.csp_extra_script_hosts.max' => __('validation.settings.csp_extra_script_hosts_max', ['max' => self::CSP_HOST_LIST_MAX]),
            'security.csp_style_mode.in' => __('validation.settings.csp_style_mode_in'),
            'security.csp_style_level.in' => __('validation.settings.csp_style_level_in'),
            'security.csp_extra_style_hosts.array' => __('validation.settings.csp_extra_style_hosts_array'),
            'security.csp_extra_style_hosts.max' => __('validation.settings.csp_extra_style_hosts_max', ['max' => self::CSP_HOST_LIST_MAX]),

            // 캐시 설정
            'advanced.cache_enabled.required' => __('validation.settings.cache_enabled_required'),
            'advanced.cache_enabled.boolean' => __('validation.settings.cache_enabled_boolean'),
            'advanced.layout_cache_enabled.required' => __('validation.settings.layout_cache_enabled_required'),
            'advanced.layout_cache_enabled.boolean' => __('validation.settings.layout_cache_enabled_boolean'),
            'advanced.layout_cache_ttl.required' => __('validation.settings.layout_cache_ttl_required'),
            'advanced.layout_cache_ttl.integer' => __('validation.settings.layout_cache_ttl_integer'),
            'advanced.layout_cache_ttl.min' => __('validation.settings.layout_cache_ttl_min'),
            'advanced.layout_cache_ttl.max' => __('validation.settings.layout_cache_ttl_max'),
            'advanced.stats_cache_enabled.required' => __('validation.settings.stats_cache_enabled_required'),
            'advanced.stats_cache_enabled.boolean' => __('validation.settings.stats_cache_enabled_boolean'),
            'advanced.stats_cache_ttl.required' => __('validation.settings.stats_cache_ttl_required'),
            'advanced.stats_cache_ttl.integer' => __('validation.settings.stats_cache_ttl_integer'),
            'advanced.stats_cache_ttl.min' => __('validation.settings.stats_cache_ttl_min'),
            'advanced.stats_cache_ttl.max' => __('validation.settings.stats_cache_ttl_max'),
            'advanced.seo_cache_enabled.required' => __('validation.settings.advanced_seo_cache_enabled_required'),
            'advanced.seo_cache_enabled.boolean' => __('validation.settings.advanced_seo_cache_enabled_boolean'),
            'advanced.seo_cache_ttl.required' => __('validation.settings.advanced_seo_cache_ttl_required'),
            'advanced.seo_cache_ttl.integer' => __('validation.settings.advanced_seo_cache_ttl_integer'),
            'advanced.seo_cache_ttl.min' => __('validation.settings.advanced_seo_cache_ttl_min'),
            'advanced.seo_cache_ttl.max' => __('validation.settings.advanced_seo_cache_ttl_max'),
            'advanced.seo_sitemap_cache_ttl.integer' => __('validation.settings.seo_sitemap_cache_ttl_integer'),
            'advanced.seo_sitemap_cache_ttl.min' => __('validation.settings.seo_sitemap_cache_ttl_min'),
            'advanced.seo_sitemap_cache_ttl.max' => __('validation.settings.seo_sitemap_cache_ttl_max'),

            // 디버그 설정
            'advanced.debug_mode.required' => __('validation.settings.debug_mode_required'),
            'advanced.debug_mode.boolean' => __('validation.settings.debug_mode_boolean'),
            'advanced.sql_query_log.required' => __('validation.settings.sql_query_log_required'),
            'advanced.sql_query_log.boolean' => __('validation.settings.sql_query_log_boolean'),

            // 아웃바운드 HTTP 프록시
            'advanced.outbound_proxy.string' => __('validation.settings.outbound_proxy_string'),
            'advanced.outbound_proxy.max' => __('validation.settings.outbound_proxy_max'),
            'advanced.outbound_proxy_bypass.array' => __('validation.settings.outbound_proxy_bypass_array'),
            'advanced.outbound_proxy_bypass.*.string' => __('validation.settings.outbound_proxy_bypass_item_string'),
            'advanced.outbound_proxy_bypass.*.max' => __('validation.settings.outbound_proxy_bypass_item_max'),
            'advanced.trusted_proxies.array' => __('validation.settings.trusted_proxies_array'),
            'advanced.trusted_proxies.max' => __('validation.settings.trusted_proxies_max'),
            'advanced.trusted_proxies.*.string' => __('validation.settings.trusted_proxy_address_invalid'),
            'advanced.trusted_proxies.*.max' => __('validation.settings.trusted_proxy_address_max'),

            // 목록 한계값
            'advanced.pagination_result_cap.integer' => __('validation.settings.pagination_result_cap_integer'),
            'advanced.pagination_result_cap.min' => __('validation.settings.pagination_result_cap_min'),
            'advanced.pagination_result_cap.max' => __('validation.settings.pagination_result_cap_max'),
            'advanced.pagination_max_page.integer' => __('validation.settings.pagination_max_page_integer'),
            'advanced.pagination_max_page.min' => __('validation.settings.pagination_max_page_min'),
            'advanced.pagination_max_page.max' => __('validation.settings.pagination_max_page_max'),

            // 코어 업데이트 설정
            'advanced.core_update_github_url.url' => __('validation.settings.core_update_github_url_invalid'),
            'advanced.core_update_github_url.max' => __('validation.settings.core_update_github_url_max'),
            'advanced.core_update_github_token.max' => __('validation.settings.core_update_github_token_max'),

            // 드라이버 설정
            'drivers.storage_driver.required' => __('validation.settings.storage_driver_required'),
            'drivers.storage_driver.in' => __('validation.settings.storage_driver_invalid'),
            'drivers.s3_bucket.max' => __('validation.settings.s3_bucket_max'),
            'drivers.s3_region.regex' => __('validation.settings.s3_region_invalid'),
            'drivers.s3_region.max' => __('validation.settings.s3_region_max'),
            'drivers.s3_access_key.max' => __('validation.settings.s3_access_key_max'),
            'drivers.s3_secret_key.max' => __('validation.settings.s3_secret_key_max'),
            'drivers.s3_url.url' => __('validation.settings.s3_url_invalid'),
            'drivers.s3_url.max' => __('validation.settings.s3_url_max'),
            'drivers.s3_endpoint.url' => __('validation.settings.s3_endpoint_invalid'),
            'drivers.s3_endpoint.max' => __('validation.settings.s3_endpoint_max'),
            'drivers.s3_use_path_style.boolean' => __('validation.settings.s3_use_path_style_boolean'),
            'drivers.cache_driver.required' => __('validation.settings.cache_driver_required'),
            'drivers.cache_driver.in' => __('validation.settings.cache_driver_invalid'),
            'drivers.redis_host.max' => __('validation.settings.redis_host_max'),
            'drivers.redis_port.integer' => __('validation.settings.redis_port_integer'),
            'drivers.redis_port.min' => __('validation.settings.redis_port_min'),
            'drivers.redis_port.max' => __('validation.settings.redis_port_max'),
            'drivers.redis_password.max' => __('validation.settings.redis_password_max'),
            'drivers.redis_database.integer' => __('validation.settings.redis_database_integer'),
            'drivers.redis_database.min' => __('validation.settings.redis_database_min'),
            'drivers.redis_database.max' => __('validation.settings.redis_database_max'),
            'drivers.memcached_host.max' => __('validation.settings.memcached_host_max'),
            'drivers.memcached_port.integer' => __('validation.settings.memcached_port_integer'),
            'drivers.memcached_port.min' => __('validation.settings.memcached_port_min'),
            'drivers.memcached_port.max' => __('validation.settings.memcached_port_max'),
            'drivers.session_driver.required' => __('validation.settings.session_driver_required'),
            'drivers.session_driver.in' => __('validation.settings.session_driver_invalid'),
            'drivers.session_lifetime.integer' => __('validation.settings.session_lifetime_integer'),
            'drivers.session_lifetime.min' => __('validation.settings.session_lifetime_min'),
            'drivers.session_lifetime.max' => __('validation.settings.session_lifetime_max'),
            'drivers.queue_driver.required' => __('validation.settings.queue_driver_required'),
            'drivers.queue_driver.in' => __('validation.settings.queue_driver_invalid'),
            'drivers.queue_connections.array' => __('validation.settings.queue_connection_invalid'),
            'drivers.queue_connections.*.string' => __('validation.settings.queue_connection_invalid'),
            'drivers.queue_connections.*.in' => __('validation.settings.queue_connection_invalid'),
            'drivers.queue_names.array' => __('validation.settings.queue_name_invalid'),
            'drivers.queue_names.*.array' => __('validation.settings.queue_name_invalid'),
            'drivers.queue_names.*.max' => __('validation.settings.queue_names_max'),
            'drivers.queue_names.*.*.required' => __('validation.settings.queue_name_required'),
            'drivers.queue_names.*.*.string' => __('validation.settings.queue_name_invalid'),
            'drivers.queue_names.*.*.max' => __('validation.settings.queue_name_max'),
            'drivers.queue_names.*.*.regex' => __('validation.settings.queue_name_invalid'),
            'drivers.websocket_enabled.boolean' => __('validation.settings.websocket_enabled_boolean'),
            'drivers.websocket_app_id.required' => __('validation.settings.websocket_app_id_required'),
            'drivers.websocket_app_id.max' => __('validation.settings.websocket_app_id_max'),
            'drivers.websocket_app_key.required' => __('validation.settings.websocket_app_key_required'),
            'drivers.websocket_app_key.max' => __('validation.settings.websocket_app_key_max'),
            'drivers.websocket_app_secret.required' => __('validation.settings.websocket_app_secret_required'),
            'drivers.websocket_app_secret.max' => __('validation.settings.websocket_app_secret_max'),
            'drivers.websocket_host.max' => __('validation.settings.websocket_host_max'),
            'drivers.websocket_port.integer' => __('validation.settings.websocket_port_integer'),
            'drivers.websocket_port.min' => __('validation.settings.websocket_port_min'),
            'drivers.websocket_port.max' => __('validation.settings.websocket_port_max'),
            'drivers.websocket_scheme.in' => __('validation.settings.websocket_scheme_invalid'),
            'drivers.websocket_verify_ssl.boolean' => __('validation.settings.websocket_verify_ssl_boolean'),
            'drivers.websocket_server_host.max' => __('validation.settings.websocket_server_host_max'),
            'drivers.websocket_server_port.integer' => __('validation.settings.websocket_server_port_integer'),
            'drivers.websocket_server_port.min' => __('validation.settings.websocket_server_port_min'),
            'drivers.websocket_server_port.max' => __('validation.settings.websocket_server_port_max'),
            'drivers.websocket_server_scheme.in' => __('validation.settings.websocket_server_scheme_invalid'),
            'drivers.search_engine_driver.in' => __('validation.settings.search_engine_driver_invalid'),
            'drivers.image_driver.string' => __('validation.settings.image_driver_invalid'),
            'drivers.image_driver.max' => __('validation.settings.image_driver_invalid'),
            'drivers.log_driver.required' => __('validation.settings.log_driver_required'),
            'drivers.log_driver.in' => __('validation.settings.log_driver_invalid'),
            'drivers.log_level.required' => __('validation.settings.log_level_required'),
            'drivers.log_level.in' => __('validation.settings.log_level_invalid'),
            'drivers.log_days.integer' => __('validation.settings.log_days_integer'),
            'drivers.log_days.min' => __('validation.settings.log_days_min'),
            'drivers.log_days.max' => __('validation.settings.log_days_max'),
            'drivers.queue_job_log_enabled.boolean' => __('validation.settings.queue_job_log_enabled_boolean'),
            'drivers.queue_record_retention_days.integer' => __('validation.settings.queue_record_retention_days_integer'),
            'drivers.queue_record_retention_days.min' => __('validation.settings.queue_record_retention_days_min', ['min' => config('core.settings_limits.drivers_queue_record_retention_days_min', 1)]),
            'drivers.queue_record_retention_days.max' => __('validation.settings.queue_record_retention_days_max', ['max' => config('core.settings_limits.drivers_queue_record_retention_days_max', 90)]),
            'drivers.public_asset_disk.string' => __('validation.settings.public_asset_disk_invalid'),
            'drivers.public_asset_disk.max' => __('validation.settings.public_asset_disk_invalid'),
            'drivers.private_attachment_disk.string' => __('validation.settings.private_attachment_disk_invalid'),
            'drivers.private_attachment_disk.max' => __('validation.settings.private_attachment_disk_invalid'),
            'drivers.file_delegation.string' => __('validation.settings.file_delegation_invalid'),
            'drivers.file_delegation.max' => __('validation.settings.file_delegation_invalid'),
            'drivers.file_delegation_accel_prefix.required_if' => __('validation.settings.file_delegation_accel_prefix_required'),
            'drivers.file_delegation_accel_prefix.string' => __('validation.settings.file_delegation_accel_prefix_format'),
            'drivers.file_delegation_accel_prefix.max' => __('validation.settings.file_delegation_accel_prefix_format'),
            'drivers.file_delegation_accel_prefix.regex' => __('validation.settings.file_delegation_accel_prefix_format'),

            // 본인인증(IDV) 설정
            'identity.default_provider.string' => __('validation.settings.identity_default_provider_string'),
            'identity.default_provider.max' => __('validation.settings.identity_default_provider_max'),
            'identity.purpose_providers.array' => __('validation.settings.identity_purpose_providers_array'),
            // 목적별 프로바이더 leaf 값(점 포함 purpose id 대응)은 withValidator() 에서
            // validation.settings.identity_purpose_provider_string / _max 를 직접 부착합니다.
            'identity.challenge_ttl_minutes.required' => __('validation.settings.identity_challenge_ttl_required'),
            'identity.challenge_ttl_minutes.integer' => __('validation.settings.identity_challenge_ttl_integer'),
            'identity.challenge_ttl_minutes.min' => __('validation.settings.identity_challenge_ttl_min'),
            'identity.challenge_ttl_minutes.max' => __('validation.settings.identity_challenge_ttl_max'),
            'identity.max_attempts.required' => __('validation.settings.identity_max_attempts_required'),
            'identity.max_attempts.integer' => __('validation.settings.identity_max_attempts_integer'),
            'identity.max_attempts.min' => __('validation.settings.identity_max_attempts_min'),
            'identity.max_attempts.max' => __('validation.settings.identity_max_attempts_max'),
            // 개인정보 보유기간·휴면
            'privacy.withdrawn_retention_days.integer' => __('validation.settings.privacy_days_integer'),
            'privacy.withdrawn_retention_days.min' => __('validation.settings.privacy_retention_days_min'),
            'privacy.withdrawn_retention_days.max' => __('validation.settings.privacy_retention_days_max'),
            'privacy.dormant_days.integer' => __('validation.settings.privacy_days_integer'),
            'privacy.dormant_days.min' => __('validation.settings.privacy_dormant_days_min'),
            'privacy.dormant_days.max' => __('validation.settings.privacy_retention_days_max'),
            'privacy.dormant_notice_days.integer' => __('validation.settings.privacy_days_integer'),
            'privacy.dormant_notice_days.min' => __('validation.settings.privacy_dormant_notice_days_min'),
            'privacy.dormant_notice_days.max' => __('validation.settings.privacy_dormant_notice_days_max'),
            'privacy.dormant_withdraw_days.integer' => __('validation.settings.privacy_days_integer'),
            'privacy.dormant_withdraw_days.min' => __('validation.settings.privacy_retention_days_min'),
            'privacy.dormant_withdraw_days.max' => __('validation.settings.privacy_retention_days_max'),
            // 최근 검색어 범위 행 (7.1.5)
            'privacy.search_history_scopes.*.scope.in' => __('validation.settings.privacy_search_history_scope_unknown'),
            'privacy.search_history_scopes.*.scope.distinct' => __('validation.settings.privacy_search_history_scope_distinct'),
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * nested 구조에 맞게 'category.field' 형식으로 정의합니다.
     *
     * 끝에 `core.settings.save_validation_attributes` 필터를 건다 — `rules()` 가
     * `core.settings.save_validation_rules` 로 확장의 규칙 키를 받으므로, 라벨도 같은 자리에서
     * 받지 못하면 **확장이 얹은 필드는 라벨을 줄 방법이 없다.** 그러면 오류 문구에 원시 키가
     * 그대로 나가고(`x.y 필드는 …`), 화면은 확장이 그렸는데 문구는 코어가 만들어 고칠 자리도
     * 보이지 않는다. 두 훅은 한 리스너 안에서 짝으로 쓴다.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [
            'general.site_name' => __('validation.attributes.site_name'),
            'general.site_url' => __('validation.attributes.site_url'),
            'general.user_screen_url' => __('validation.attributes.user_screen_url'),
            'general.site_description' => __('validation.attributes.site_description'),
            'general.admin_email' => __('validation.attributes.admin_email'),
            'general.timezone' => __('validation.attributes.timezone'),
            'general.language' => __('validation.attributes.default_language'),
            // 본인인증(IDV) 필드
            'identity.default_provider' => __('validation.attributes.identity_default_provider'),
            'identity.purpose_providers' => __('validation.attributes.identity_purpose_providers'),
            'identity.challenge_ttl_minutes' => __('validation.attributes.identity_challenge_ttl_minutes'),
            'identity.max_attempts' => __('validation.attributes.identity_max_attempts'),
            // 개인정보 보유기간·휴면 필드
            'privacy.consent_provider' => __('validation.attributes.privacy_consent_provider'),
            'privacy.withdrawn_retention_enabled' => __('validation.attributes.privacy_withdrawn_retention_enabled'),
            'privacy.withdrawn_retention_days' => __('validation.attributes.privacy_withdrawn_retention_days'),
            'privacy.dormant_enabled' => __('validation.attributes.privacy_dormant_enabled'),
            'privacy.dormant_days' => __('validation.attributes.privacy_dormant_days'),
            'privacy.dormant_notice_days' => __('validation.attributes.privacy_dormant_notice_days'),
            'privacy.dormant_withdraw_enabled' => __('validation.attributes.privacy_dormant_withdraw_enabled'),
            'privacy.dormant_withdraw_days' => __('validation.attributes.privacy_dormant_withdraw_days'),
            'privacy.search_history_enabled' => __('validation.attributes.privacy_search_history_enabled'),
            'privacy.search_history_scopes' => __('validation.attributes.privacy_search_history_scopes'),
            'privacy.search_history_scopes.*' => __('validation.attributes.privacy_search_history_scopes'),
            'privacy.search_history_scopes.*.scope' => __('validation.attributes.privacy_search_history_scope'),
            'privacy.search_history_scopes.*.max_count' => __('validation.attributes.privacy_search_history_max_count'),
            'privacy.search_history_scopes.*.retention_days' => __('validation.attributes.privacy_search_history_retention_days'),
            // 본문 콘텐츠 필드
            'content' => __('validation.attributes.content_settings'),
            'content.allow_figure_caption' => __('validation.attributes.content_allow_figure_caption'),
            'content.allow_uploaded_video' => __('validation.attributes.content_allow_uploaded_video'),
            'content.allow_uploaded_audio' => __('validation.attributes.content_allow_uploaded_audio'),
            'content.allow_external_embed' => __('validation.attributes.content_allow_external_embed'),
            'content.embed_presets' => __('validation.attributes.content_embed_presets'),
            'content.embed_presets.*' => __('validation.attributes.content_embed_presets'),
            'content.embed_custom_providers' => __('validation.attributes.content_embed_custom_providers'),
            'content.custom_tags' => __('validation.attributes.content_custom_tags'),
            'content.media_url_ttl_minutes' => __('validation.attributes.content_media_url_ttl_minutes'),
            // 탭 묶음 자체 — 페이로드가 배열이 아닐 때 "general 필드는 배열이어야 합니다" 로
            // 키가 그대로 노출되던 자리다(운영자 화면 라벨은 한국어인데 문구만 영문 키).
            'general' => __('validation.attributes.settings_tab_general'),
            'mail' => __('validation.attributes.settings_tab_mail'),
            'upload' => __('validation.attributes.settings_tab_upload'),
            'seo' => __('validation.attributes.settings_tab_seo'),
            'security' => __('validation.attributes.settings_tab_security'),
            'drivers' => __('validation.attributes.settings_tab_drivers'),
            'advanced' => __('validation.attributes.settings_tab_advanced'),
            'notifications' => __('validation.attributes.settings_tab_notifications'),
            'identity' => __('validation.attributes.settings_tab_identity'),
            'analytics' => __('validation.attributes.settings_tab_analytics'),
            'privacy' => __('validation.attributes.settings_tab_privacy'),
            'member' => __('validation.attributes.settings_tab_member'),
            'member.nickname_unique' => __('validation.attributes.member_nickname_unique'),
            'member.nickname_banned_words' => __('validation.attributes.member_nickname_banned_words'),
            'member.nickname_banned_words.*' => __('validation.attributes.member_nickname_banned_words'),
            'member.nickname_change_interval_days' => __('validation.attributes.member_nickname_change_interval_days'),
            'member.profile_visibility_change_interval_days' => __('validation.attributes.member_profile_visibility_change_interval_days'),
            'member.display_name_max_length' => __('validation.attributes.member_display_name_max_length'),
            'member.avatar_max_size_kb' => __('validation.attributes.member_avatar_max_size_kb'),
            'member.avatar_max_width' => __('validation.attributes.member_avatar_max_width'),
            'member.avatar_max_height' => __('validation.attributes.member_avatar_max_height'),
            'member.avatar_icon_enabled' => __('validation.attributes.member_avatar_icon_enabled'),
            'member.display_name_selectable_kinds' => __('validation.attributes.member_display_name_selectable_kinds'),
            'member.display_name_selectable_kinds.*' => __('validation.attributes.member_display_name_selectable_kinds'),
            'member.display_name_member_default_kind' => __('validation.attributes.member_display_name_member_default_kind'),
            'member.display_name_areas' => __('validation.attributes.member_display_name_areas'),
            'member.display_name_areas.*.mode' => __('validation.attributes.member_display_name_area_mode'),
            'member.display_name_areas.*.kind' => __('validation.attributes.member_display_name_area_kind'),
            'member.nickname_require_existing_members' => __('validation.attributes.member_nickname_require_existing_members'),
            'system' => __('common.system'),
            // 배열 항목 — 인덱스가 붙은 원시 키(seo.bot_user_agents.0 …)가 문구에 실리지 않도록
            // 와일드카드 한 줄로 전 인덱스를 덮는다.
            'general.site_logo.*' => __('validation.attributes.site_logo'),
            'general.site_favicon.*' => __('validation.attributes.site_favicon'),
            'seo.bot_user_agents.*' => __('validation.attributes.bot_user_agents'),
            'seo.og_image_default.*' => __('validation.attributes.og_image_default'),
            'advanced.outbound_proxy_bypass.*' => __('validation.attributes.outbound_proxy_bypass'),
            'advanced.trusted_proxies.*' => __('validation.attributes.trusted_proxies'),
            // 시스템 탭 — 라벨 문구는 lang 의 점 표기 키(`validation.attributes` 안 `'system.execution_mode'` 등)에 있다.
            // 규칙 키와 같은 이름으로 여기서도 이어 둔다(라벨 누락 검사가 이 표를 단일 근거로 본다).
            'system.execution_mode' => $this->dottedAttributeLabel('system.execution_mode'),
            'system.cron_mode' => $this->dottedAttributeLabel('system.cron_mode'),
            'system.cron_allowed_ips' => $this->dottedAttributeLabel('system.cron_allowed_ips'),
            'system.cron_min_interval' => $this->dottedAttributeLabel('system.cron_min_interval'),
            'system.cron_visit_fallback' => $this->dottedAttributeLabel('system.cron_visit_fallback'),
            'security.ip_restriction_rules.*' => __('validation.attributes.ip_restriction_rules'),
            'security.admin_allowed_ips.*' => __('validation.attributes.admin_allowed_ips'),
            'security.blocked_ips.*' => __('validation.attributes.blocked_ips'),
            'security.csp_extra_script_hosts.*' => __('validation.attributes.csp_extra_script_hosts'),
            'security.csp_extra_style_hosts.*' => __('validation.attributes.csp_extra_style_hosts'),
            'security.ip_restriction_rules.*.ips.*' => __('validation.attributes.ip_restriction_rule_ips'),
            '_tab' => __('validation.attributes.settings_tab'),
            // notifications
            'notifications.channels' => __('validation.attributes.notification_channels'),
            'notifications.channels.*.id' => __('validation.attributes.notification_channel_id'),
            'notifications.channels.*.is_active' => __('validation.attributes.notification_channel_is_active'),
            'notifications.channels.*.sort_order' => __('validation.attributes.notification_channel_sort_order'),
            // general
            'general.currency' => __('validation.attributes.default_currency'),
            'general.asset_url_mode' => __('validation.attributes.asset_url_mode'),
            'general.layout_edit_button_enabled' => __('validation.attributes.layout_edit_button_enabled'),
            'general.site_logo' => __('validation.attributes.site_logo'),
            'general.site_favicon' => __('validation.attributes.site_favicon'),
            'seo.og_image_default' => __('validation.attributes.og_image_default'),
            // mail
            'mail.mailer' => __('validation.attributes.mailer'),
            'mail.host' => __('validation.attributes.smtp_host'),
            'mail.port' => __('validation.attributes.smtp_port'),
            'mail.username' => __('validation.attributes.smtp_username'),
            'mail.password' => __('validation.attributes.smtp_password'),
            'mail.encryption' => __('validation.attributes.encryption'),
            'mail.mailgun_domain' => __('validation.attributes.mailgun_domain'),
            'mail.mailgun_secret' => __('validation.attributes.mailgun_secret'),
            'mail.mailgun_endpoint' => __('validation.attributes.mailgun_endpoint'),
            'mail.ses_key' => __('validation.attributes.ses_key'),
            'mail.ses_secret' => __('validation.attributes.ses_secret'),
            'mail.ses_region' => __('validation.attributes.ses_region'),
            'mail.from_address' => __('validation.attributes.from_address'),
            'mail.from_name' => __('validation.attributes.from_name'),
            // upload
            'upload.max_file_size' => __('validation.attributes.max_file_size'),
            'upload.allowed_extensions' => __('validation.attributes.allowed_extensions'),
            'upload.layout_attachment_extensions' => __('validation.attributes.layout_attachment_extensions'),
            'upload.image_max_width' => __('validation.attributes.image_max_width'),
            'upload.image_max_height' => __('validation.attributes.image_max_height'),
            'upload.image_quality' => __('validation.attributes.image_quality'),
            'upload.orphan_cleanup_enabled' => __('validation.attributes.orphan_cleanup_enabled'),
            'upload.orphan_retention_days' => __('validation.attributes.orphan_retention_days'),
            'upload.thumbnail_enabled' => __('validation.attributes.thumbnail_enabled'),
            'upload.thumbnail_prune_enabled' => __('validation.attributes.thumbnail_prune_enabled'),
            'upload.thumbnail_animated_original' => __('validation.attributes.thumbnail_animated_original'),
            'upload.thumbnail_presets' => __('validation.attributes.thumbnail_presets'),
            'upload.thumbnail_presets.*' => __('validation.attributes.thumbnail_preset_row'),
            'upload.thumbnail_presets.*.name' => __('validation.attributes.thumbnail_preset_name'),
            'upload.thumbnail_presets.*.source' => __('validation.attributes.thumbnail_preset_source'),
            'upload.thumbnail_presets.*.width' => __('validation.attributes.thumbnail_preset_width'),
            'upload.thumbnail_presets.*.height' => __('validation.attributes.thumbnail_preset_height'),
            'upload.thumbnail_presets.*.fit' => __('validation.attributes.thumbnail_preset_fit'),
            'upload.thumbnail_presets.*.anchor' => __('validation.attributes.thumbnail_preset_anchor'),
            'upload.thumbnail_presets.*.quality' => __('validation.attributes.thumbnail_preset_quality'),
            'upload.thumbnail_presets.*.format' => __('validation.attributes.thumbnail_preset_format'),
            'upload.thumbnail_presets.*.upscale' => __('validation.attributes.thumbnail_preset_upscale'),
            'upload.thumbnail_presets.*.pregenerate' => __('validation.attributes.thumbnail_preset_pregenerate'),
            'upload.thumbnail_presets.*.numeric' => __('validation.attributes.thumbnail_preset_numeric'),
            'upload.thumbnail_presets.*.enabled' => __('validation.attributes.thumbnail_preset_enabled'),
            'upload.thumbnail_content_preset' => __('validation.attributes.thumbnail_content_preset'),
            'upload.thumbnail_disk_public' => __('validation.attributes.thumbnail_disk_public'),
            'upload.thumbnail_disk_gated' => __('validation.attributes.thumbnail_disk_gated'),
            'upload.thumbnail_generate_per_minute' => __('validation.attributes.thumbnail_generate_per_minute'),
            'upload.thumbnail_lock_wait_seconds' => __('validation.attributes.thumbnail_lock_wait_seconds'),
            'upload.thumbnail_max_source_pixels' => __('validation.attributes.thumbnail_max_source_pixels'),
            'upload.thumbnail_pregenerate_batch' => __('validation.attributes.thumbnail_pregenerate_batch'),
            'upload.thumbnail_pregenerate_time_budget' => __('validation.attributes.thumbnail_pregenerate_time_budget'),
            'upload.thumbnail_purge_time_budget' => __('validation.attributes.thumbnail_purge_time_budget'),
            // seo
            'seo.meta_title_suffix' => __('validation.attributes.meta_title_suffix'),
            'seo.meta_description' => __('validation.attributes.meta_description'),
            'seo.meta_keywords' => __('validation.attributes.meta_keywords'),
            'seo.google_analytics_id' => __('validation.attributes.google_analytics_id'),
            'seo.google_site_verification' => __('validation.attributes.google_site_verification'),
            'seo.naver_site_verification' => __('validation.attributes.naver_site_verification'),
            'seo.bot_user_agents' => __('validation.attributes.bot_user_agents'),
            'seo.bot_detection_enabled' => __('validation.attributes.bot_detection_enabled'),
            'seo.bot_detection_library_enabled' => __('validation.attributes.bot_detection_library_enabled'),
            'seo.og_default_site_name' => __('validation.attributes.og_default_site_name'),
            'seo.og_image_default_width' => __('validation.attributes.og_image_default_width'),
            'seo.og_image_default_height' => __('validation.attributes.og_image_default_height'),
            'seo.twitter_default_card' => __('validation.attributes.twitter_default_card'),
            'seo.twitter_default_site' => __('validation.attributes.twitter_default_site'),
            'seo.cache_enabled' => __('validation.attributes.seo_page_cache_enabled'),
            'seo.cache_ttl' => __('validation.attributes.seo_page_cache_ttl'),
            'seo.sitemap_enabled' => __('validation.attributes.sitemap_enabled'),
            'seo.sitemap_cache_ttl' => __('validation.attributes.sitemap_cache_ttl'),
            'seo.sitemap_urls_per_file' => __('validation.attributes.sitemap_urls_per_file'),
            'seo.sitemap_gzip' => __('validation.attributes.sitemap_gzip'),
            'seo.sitemap_serve_stale_on_miss' => __('validation.attributes.sitemap_serve_stale_on_miss'),
            'seo.sitemap_max_urls_per_contributor' => __('validation.attributes.sitemap_max_urls_per_contributor'),
            'seo.sitemap_hreflang_enabled' => __('validation.attributes.sitemap_hreflang_enabled'),
            'seo.generator_enabled' => __('validation.attributes.generator_enabled'),
            'seo.generator_content' => __('validation.attributes.generator_content'),
            // security
            'security.force_https' => __('validation.attributes.force_https'),
            'security.login_attempt_enabled' => __('validation.attributes.login_attempt_enabled'),
            'security.registration_enabled' => __('validation.attributes.registration_enabled'),
            'security.auth_token_lifetime' => __('validation.attributes.auth_token_lifetime'),
            'security.max_login_attempts' => __('validation.attributes.max_login_attempts'),
            'security.login_lockout_time' => __('validation.attributes.login_lockout_time'),
            'security.password_min_length' => __('validation.attributes.password_min_length'),
            'security.require_password_special_char' => __('validation.attributes.require_password_special_char'),
            'security.password_require_char_types' => __('validation.attributes.password_require_char_types'),
            'security.password_block_identifier' => __('validation.attributes.password_block_identifier'),
            'security.password_block_repeated_chars' => __('validation.attributes.password_block_repeated_chars'),
            'security.password_repeated_chars_length' => __('validation.attributes.password_repeated_chars_length'),
            'security.password_block_sequential_chars' => __('validation.attributes.password_block_sequential_chars'),
            'security.password_sequential_chars_length' => __('validation.attributes.password_sequential_chars_length'),
            'security.password_reuse_prevention_enabled' => __('validation.attributes.password_reuse_prevention_enabled'),
            'security.password_reuse_count' => __('validation.attributes.password_reuse_count'),
            'security.password_expiry_enabled' => __('validation.attributes.password_expiry_enabled'),
            'security.password_expiry_days' => __('validation.attributes.password_expiry_days'),
            'security.password_expiry_notice_days' => __('validation.attributes.password_expiry_notice_days'),
            'security.password_expiry_scope' => __('validation.attributes.password_expiry_scope'),
            'security.password_expiry_action' => __('validation.attributes.password_expiry_action'),
            'security.password_expiry_remind_days' => __('validation.attributes.password_expiry_remind_days'),
            'security.password_expiry_batch_size' => __('validation.attributes.password_expiry_batch_size'),
            'security.password_reset_rate_limit_per_minute' => __('validation.attributes.password_reset_rate_limit_per_minute'),
            'security.register_rate_limit_per_minute' => __('validation.attributes.register_rate_limit_per_minute'),
            'security.register_check_rate_limit_per_minute' => __('validation.attributes.register_check_rate_limit_per_minute'),
            'security.registration_blocked_email_domains' => __('validation.attributes.registration_blocked_email_domains'),
            'security.registration_extra_role' => __('validation.attributes.registration_extra_role'),
            'security.registration_blocked_email_domains.*' => __('validation.attributes.registration_blocked_email_domains'),
            'security.activity_log_retention_days' => __('validation.attributes.activity_log_retention_days'),
            'security.two_factor_auth' => __('validation.attributes.two_factor_auth'),
            'security.two_factor_scope' => __('validation.attributes.two_factor_scope'),
            'security.allow_internal_outbound_urls' => __('validation.attributes.allow_internal_outbound_urls'),
            'security.extension_block_unsigned' => __('extension_integrity.attributes.extension_block_unsigned'),
            'security.ip_restriction_enabled' => __('validation.attributes.ip_restriction_enabled'),
            'security.admin_allowed_ips' => __('validation.attributes.admin_allowed_ips'),
            'security.blocked_ips' => __('validation.attributes.blocked_ips'),
            'security.ip_restriction_rules' => __('validation.attributes.ip_restriction_rules'),
            'security.csp_mode' => __('validation.attributes.csp_mode'),
            'security.csp_extra_script_hosts' => __('validation.attributes.csp_extra_script_hosts'),
            'security.csp_style_mode' => __('validation.attributes.csp_style_mode'),
            'security.csp_style_level' => __('validation.attributes.csp_style_level'),
            'security.csp_extra_style_hosts' => __('validation.attributes.csp_extra_style_hosts'),
            'security.ip_restriction_rules.*.pattern' => __('validation.attributes.ip_restriction_rule_pattern'),
            'security.ip_restriction_rules.*.ips' => __('validation.attributes.ip_restriction_rule_ips'),
            'security.ip_restriction_rules.*.memo' => __('validation.attributes.ip_restriction_rule_memo'),
            'security.ip_restriction_rules.*.enabled' => __('validation.attributes.ip_restriction_rule_enabled'),
            // advanced
            'advanced.cache_enabled' => __('validation.attributes.advanced_cache_enabled'),
            'advanced.layout_cache_enabled' => __('validation.attributes.layout_cache_enabled'),
            'advanced.layout_cache_ttl' => __('validation.attributes.layout_cache_ttl'),
            'advanced.stats_cache_enabled' => __('validation.attributes.stats_cache_enabled'),
            'advanced.stats_cache_ttl' => __('validation.attributes.stats_cache_ttl'),
            'advanced.seo_cache_enabled' => __('validation.attributes.seo_cache_enabled'),
            'advanced.seo_cache_ttl' => __('validation.attributes.seo_cache_ttl'),
            'advanced.seo_sitemap_cache_ttl' => __('validation.attributes.seo_sitemap_cache_ttl'),
            'advanced.debug_mode' => __('validation.attributes.debug_mode'),
            'advanced.sql_query_log' => __('validation.attributes.sql_query_log'),
            'advanced.outbound_proxy' => __('validation.attributes.outbound_proxy'),
            'advanced.outbound_proxy_bypass' => __('validation.attributes.outbound_proxy_bypass'),
            'advanced.trusted_proxies' => __('validation.attributes.trusted_proxies'),
            'advanced.core_update_github_url' => __('validation.attributes.core_update_github_url'),
            'advanced.core_update_github_token' => __('validation.attributes.core_update_github_token'),
            'advanced.geoip_enabled' => __('validation.attributes.geoip_enabled'),
            'advanced.geoip_license_key' => __('validation.attributes.geoip_license_key'),
            'advanced.geoip_auto_update_enabled' => __('validation.attributes.geoip_auto_update_enabled'),
            'advanced.pagination_result_cap' => __('validation.attributes.pagination_result_cap'),
            'advanced.pagination_max_page' => __('validation.attributes.pagination_max_page'),
            // drivers
            'drivers.storage_driver' => __('validation.attributes.storage_driver'),
            'drivers.s3_bucket' => __('validation.attributes.s3_bucket'),
            'drivers.s3_region' => __('validation.attributes.s3_region'),
            'drivers.s3_access_key' => __('validation.attributes.s3_access_key'),
            'drivers.s3_secret_key' => __('validation.attributes.s3_secret_key'),
            'drivers.s3_url' => __('validation.attributes.s3_url'),
            'drivers.s3_endpoint' => __('validation.attributes.s3_endpoint'),
            'drivers.s3_use_path_style' => __('validation.attributes.s3_use_path_style'),
            'drivers.cache_driver' => __('validation.attributes.cache_driver'),
            'drivers.redis_host' => __('validation.attributes.redis_host'),
            'drivers.redis_port' => __('validation.attributes.redis_port'),
            'drivers.redis_password' => __('validation.attributes.redis_password'),
            'drivers.redis_database' => __('validation.attributes.redis_database'),
            'drivers.memcached_host' => __('validation.attributes.memcached_host'),
            'drivers.memcached_port' => __('validation.attributes.memcached_port'),
            'drivers.session_driver' => __('validation.attributes.session_driver'),
            'drivers.session_lifetime' => __('validation.attributes.session_lifetime'),
            'drivers.queue_driver' => __('validation.attributes.queue_driver'),
            'drivers.queue_connections' => __('validation.attributes.queue_connections'),
            'drivers.queue_connections.*' => __('validation.attributes.queue_connections'),
            'drivers.queue_names' => __('validation.attributes.queue_names'),
            'drivers.queue_names.*' => __('validation.attributes.queue_names'),
            'drivers.queue_names.*.*' => __('validation.attributes.queue_name'),
            'drivers.websocket_enabled' => __('validation.attributes.websocket_enabled'),
            'drivers.websocket_app_id' => __('validation.attributes.websocket_app_id'),
            'drivers.websocket_app_key' => __('validation.attributes.websocket_app_key'),
            'drivers.websocket_app_secret' => __('validation.attributes.websocket_app_secret'),
            'drivers.websocket_host' => __('validation.attributes.websocket_host'),
            'drivers.websocket_port' => __('validation.attributes.websocket_port'),
            'drivers.websocket_scheme' => __('validation.attributes.websocket_scheme'),
            'drivers.websocket_verify_ssl' => __('validation.attributes.websocket_verify_ssl'),
            'drivers.websocket_server_host' => __('validation.attributes.websocket_server_host'),
            'drivers.websocket_server_port' => __('validation.attributes.websocket_server_port'),
            'drivers.websocket_server_scheme' => __('validation.attributes.websocket_server_scheme'),
            'drivers.search_engine_driver' => __('validation.attributes.search_engine_driver'),
            'drivers.image_driver' => __('validation.attributes.image_driver'),
            'drivers.log_driver' => __('validation.attributes.log_driver'),
            'drivers.log_level' => __('validation.attributes.log_level'),
            'drivers.log_days' => __('validation.attributes.log_days'),
            'drivers.queue_job_log_enabled' => __('validation.attributes.queue_job_log_enabled'),
            'drivers.queue_record_retention_days' => __('validation.attributes.queue_record_retention_days'),
            'drivers.public_asset_disk' => __('validation.attributes.public_asset_disk'),
            'drivers.private_attachment_disk' => __('validation.attributes.private_attachment_disk'),
            'drivers.file_delegation' => __('validation.attributes.file_delegation'),
            'drivers.file_delegation_accel_prefix' => __('validation.attributes.file_delegation_accel_prefix'),
            'drivers.public_asset_extensions' => __('validation.attributes.public_asset_extensions'),
        ];

        // 규칙을 더한 확장이 같은 자리에서 라벨도 더한다 (rules() 의 훅과 짝).
        // 방문자 통계 탭 필드 — 규칙이 트레이트에서 오므로 항목명도 같은 곳에서 파생한다.
        $attributes = array_merge($attributes, $this->analyticsSettingsAttributes('analytics'));

        return HookManager::applyFilters('core.settings.save_validation_attributes', $attributes, $this);
    }

    /**
     * `validation.attributes` 안의 점 표기 키 라벨을 읽습니다.
     *
     * 번역 파일은 시스템 탭 라벨을 `'system.execution_mode' => '실행 방식'` 처럼 점이 든 한 키로 둔다. `__()` 는 점을
     * 경로로 읽어 그 키에 닿지 못하므로 배열을 받아 그대로 찾는다.
     *
     * @param  string  $key  점 표기 키
     * @return string 라벨 (없으면 키 그대로)
     */
    private function dottedAttributeLabel(string $key): string
    {
        $labels = (array) __('validation.attributes');

        return (string) ($labels[$key] ?? $key);
    }
}
