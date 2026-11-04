<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNhnkcp\Services;

use App\Services\PluginSettingsService;
use OpenSSLAsymmetricKey;
use Plugins\Sirsoft\PayNhnkcp\Exceptions\NhnKcpApiException;
use Plugins\Sirsoft\PayNhnkcp\Support\KcpPublicTestCredentials;

/**
 * KCP REST API 의 서비스 인증서·개인키를 검사하고 요청용 값(직렬화 인증서·서명)을 만든다.
 *
 * 인증서·개인키·비밀번호는 플러그인 설정에 저장된다(개인키·비밀번호는 설정 스키마 sensitive 로
 * 암호화 보관). 개인키 원문과 키 리소스는 메서드 안에서만 쓰고 속성·로그·예외 메시지에 남기지
 * 않는다. 개인키는 승인에는 쓰이지 않고 취소·환불·에스크로 상태변경 서명에만 쓰인다(KCP
 * 「개인키와 서비스 인증서」) — 그래도 승인 전에 짝을 확인해 두면 승인 뒤 저장이 실패했을 때
 * 자동취소가 설정 누락으로 막히지 않는다.
 *
 * 테스트 모드에서 테스트 인증서·개인키를 둘 다 넣지 않았으면 동봉한 KCP 공개 테스트 인증 자료를 쓴다
 * (KcpPublicTestCredentials, PO 결정 2026-11-04). 라이브는 언제나 운영자가 넣은 값.
 */
class KcpCredentialService
{
    private const PLUGIN_IDENTIFIER = 'sirsoft-pay_nhnkcp';

    /** PEM 한 개의 최대 크기(바이트) — 서비스 인증서·PKCS8 개인키는 수 KB 다. */
    private const MAX_PEM_BYTES = 65536;

    /** 만료 경고를 시작하는 남은 일수 — KCP 도 만료 30일 전에 안내한다. */
    public const EXPIRY_WARNING_DAYS = 30;

    /**
     * 인증 자료를 읽을 플러그인 설정 서비스를 받는다.
     *
     * @param  PluginSettingsService  $pluginSettingsService  플러그인 설정 서비스 (sensitive 필드를 복호화해 돌려준다)
     */
    public function __construct(
        private readonly PluginSettingsService $pluginSettingsService,
    ) {}

    /**
     * 인증서·개인키·비밀번호 조합을 검사한다.
     *
     * 설정 저장 검증·상태 점검·설정 화면 요약이 같은 결과를 쓴다. 인증서 원문·개인키는
     * 결과에 담지 않는다.
     *
     * @param  string  $certPem  서비스 인증서 PEM
     * @param  string  $keyPem  PKCS8 개인키 PEM (암호화된 키)
     * @param  string  $password  개인키 비밀번호
     * @param  int|null  $now  기준 시각 (유닉스 초, null 이면 현재)
     * @return array{ok: bool, errors: list<string>, warnings: list<string>, subject: string, valid_from: string|null, valid_to: string|null, days_left: int|null, fingerprint: string} 검사 결과 — errors 가 비면 ok
     */
    public function inspect(string $certPem, string $keyPem, string $password, ?int $now = null): array
    {
        $now ??= time();
        $result = [
            'ok' => false,
            'errors' => [],
            'warnings' => [],
            'subject' => '',
            'valid_from' => null,
            'valid_to' => null,
            'days_left' => null,
            'fingerprint' => '',
        ];

        $cert = null;
        $certPem = trim($certPem);

        if ($certPem === '') {
            $result['errors'][] = 'cert_missing';
        } elseif (strlen($certPem) > self::MAX_PEM_BYTES || ($cert = @openssl_x509_read($certPem)) === false) {
            $cert = null;
            $result['errors'][] = 'cert_invalid';
        }

        if ($cert !== null) {
            $parsed = openssl_x509_parse($cert) ?: [];
            $validFrom = (int) ($parsed['validFrom_time_t'] ?? 0);
            $validTo = (int) ($parsed['validTo_time_t'] ?? 0);

            $result['subject'] = (string) ($parsed['subject']['CN'] ?? '');
            $result['valid_from'] = $validFrom > 0 ? gmdate('c', $validFrom) : null;
            $result['valid_to'] = $validTo > 0 ? gmdate('c', $validTo) : null;
            $result['fingerprint'] = (string) (openssl_x509_fingerprint($cert, 'sha256') ?: '');

            if ($validTo > 0) {
                $result['days_left'] = intdiv($validTo - $now, 86400);
            }

            if ($validFrom > $now) {
                $result['errors'][] = 'cert_not_yet_valid';
            } elseif ($validTo <= $now) {
                $result['errors'][] = 'cert_expired';
            } elseif ($result['days_left'] !== null && $result['days_left'] <= self::EXPIRY_WARNING_DAYS) {
                $result['warnings'][] = 'cert_expiring_soon';
            }
        }

        $key = $this->loadPrivateKey($keyPem, $password, $result['errors']);

        if ($key !== null && $cert !== null && ! openssl_x509_check_private_key($cert, $key)) {
            $result['errors'][] = 'key_mismatch';
        }

        $result['ok'] = $result['errors'] === [];

        return $result;
    }

    /**
     * 저장된 테스트/운영 인증 자료를 검사한다 — 테스트 칸이 비면 KCP 공개 테스트 인증 자료를 검사한다.
     *
     * @param  bool  $isTestMode  테스트 모드 여부
     * @return array{ok: bool, errors: list<string>, warnings: list<string>, subject: string, valid_from: string|null, valid_to: string|null, days_left: int|null, fingerprint: string, source: string} 검사 결과 (source: stored·public_test)
     */
    public function inspectStored(bool $isTestMode): array
    {
        $stored = $this->stored($isTestMode);

        return $this->inspect($stored['cert'], $stored['key'], $stored['password']) + ['source' => $stored['source']];
    }

    /**
     * 저장된 인증 자료가 요청에 쓸 수 있는 상태인지 확인한다.
     *
     * @param  bool  $isTestMode  테스트 모드 여부
     * @return void 반환값 없음
     *
     * @throws NhnKcpApiException 인증서·개인키가 없거나 맞지 않거나 만료됐을 때 (오류 코드만 담는다)
     */
    public function assertUsable(bool $isTestMode): void
    {
        $inspection = $this->inspectStored($isTestMode);

        if (! $inspection['ok']) {
            throw new NhnKcpApiException($this->unusableMessage($inspection['errors']));
        }
    }

    /**
     * 요청 전문의 `kcp_cert_info` 값 — 저장된 인증서 PEM 을 줄바꿈 없이 이은 문자열.
     *
     * @param  bool  $isTestMode  테스트 모드 여부
     * @return string 직렬화한 서비스 인증서
     *
     * @throws NhnKcpApiException 인증서가 없거나 읽을 수 없을 때
     */
    public function certInfo(bool $isTestMode): string
    {
        $certPem = trim($this->stored($isTestMode)['cert']);

        if ($certPem === '' || strlen($certPem) > self::MAX_PEM_BYTES || @openssl_x509_read($certPem) === false) {
            throw new NhnKcpApiException($this->unusableMessage(['cert_invalid']));
        }

        return str_replace(["\r", "\n"], '', $certPem);
    }

    /**
     * 취소·환불·에스크로 상태변경 요청의 `kcp_sign_data` 를 만든다.
     *
     * 서명 대상은 `site_cd^tno^mod_type`, 알고리즘은 SHA256withRSA, 결과는 Base64 다.
     *
     * @param  bool  $isTestMode  테스트 모드 여부
     * @param  string  $siteCd  사이트 코드
     * @param  string  $tno  KCP 거래번호 (현금영수증 취소는 현금영수증 거래번호)
     * @param  string  $modType  변경 유형 코드
     * @return string Base64 서명
     *
     * @throws NhnKcpApiException 개인키를 읽을 수 없거나 서명에 실패했을 때
     */
    public function sign(bool $isTestMode, string $siteCd, string $tno, string $modType): string
    {
        $stored = $this->stored($isTestMode);
        $errors = [];
        $key = $this->loadPrivateKey($stored['key'], $stored['password'], $errors);

        if ($key === null) {
            throw new NhnKcpApiException($this->unusableMessage($errors));
        }

        $signature = '';

        if (! openssl_sign($siteCd.'^'.$tno.'^'.$modType, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new NhnKcpApiException($this->unusableMessage(['key_invalid']));
        }

        return base64_encode($signature);
    }

    /**
     * 인증 자료를 쓸 수 없을 때의 안내 — 오류 코드를 설정 화면과 같은 문구로 풀어 쓴다(PEM·비밀번호는 담지 않는다).
     *
     * @param  list<string>  $errors  오류 코드 (`settings.credential_errors.*`)
     * @return string 번역된 안내
     */
    private function unusableMessage(array $errors): string
    {
        $reasons = array_map(
            fn (string $code) => (string) __('sirsoft-pay_nhnkcp::messages.settings.credential_errors.'.$code),
            $errors,
        );

        return (string) __('sirsoft-pay_nhnkcp::messages.errors.rest.credentials_unusable', ['reasons' => implode(', ', $reasons)]);
    }

    /**
     * 암호화된 PKCS8 개인키를 열고 RSA 키인지 확인한다.
     *
     * @param  string  $keyPem  개인키 PEM
     * @param  string  $password  개인키 비밀번호
     * @param  list<string>  $errors  실패 시 오류 코드를 덧붙일 목록
     * @return OpenSSLAsymmetricKey|null 열린 개인키 (실패 시 null)
     */
    private function loadPrivateKey(string $keyPem, string $password, array &$errors): ?OpenSSLAsymmetricKey
    {
        $keyPem = trim($keyPem);

        if ($keyPem === '') {
            $errors[] = 'key_missing';

            return null;
        }

        $key = strlen($keyPem) > self::MAX_PEM_BYTES ? false : @openssl_pkey_get_private($keyPem, $password);

        if ($key === false) {
            $errors[] = 'key_invalid';

            return null;
        }

        $details = openssl_pkey_get_details($key);

        if (($details['type'] ?? null) !== OPENSSL_KEYTYPE_RSA) {
            $errors[] = 'key_not_rsa';

            return null;
        }

        return $key;
    }

    /**
     * 설정에 저장된 테스트/운영 인증 자료를 읽는다.
     *
     * @param  bool  $isTestMode  테스트 모드 여부
     * @return array{cert: string, key: string, password: string, source: string} 인증서 PEM·개인키 PEM·비밀번호·출처
     */
    private function stored(bool $isTestMode): array
    {
        $settings = $this->pluginSettingsService->get(self::PLUGIN_IDENTIFIER) ?? [];
        $prefix = $isTestMode ? 'test_' : 'live_';

        return KcpPublicTestCredentials::resolve(
            $isTestMode,
            (string) ($settings[$prefix.'cert_pem'] ?? ''),
            (string) ($settings[$prefix.'private_key_pem'] ?? ''),
            (string) ($settings[$prefix.'private_key_password'] ?? ''),
        );
    }
}
