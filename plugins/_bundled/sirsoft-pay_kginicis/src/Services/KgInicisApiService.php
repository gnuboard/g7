<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayKginicis\Services;

use Carbon\CarbonImmutable;
use App\Extension\HookManager;
use App\Services\PluginSettingsService;
use App\Support\ExecutionEnvironment;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Plugins\Sirsoft\PayKginicis\Exceptions\KgInicisApiException;
use Plugins\Sirsoft\PayKginicis\Exceptions\KgInicisRejectedException;

class KgInicisApiService
{
    private const PLUGIN_IDENTIFIER = 'sirsoft-pay_kginicis';

    private const LIVE_MID_PREFIX = 'SIR';

    private const JS_URL_TEST = 'https://stgstdpay.inicis.com/stdjs/INIStdPay.js';

    private const JS_URL_LIVE = 'https://stdpay.inicis.com/stdjs/INIStdPay.js';

    private const API_BASE_URL_TEST = 'https://stginiapi.inicis.com';

    private const API_BASE_URL_LIVE = 'https://iniapi.inicis.com';

    /**
     * idc_name → PC 서버 승인 URL 화이트리스트 (SSRF 방어)
     * 출처: 이니시스 PC 일반결제 샘플 properties.php
     */
    private const IDC_AUTH_URLS = [
        'fc' => 'https://fcstdpay.inicis.com/api/payAuth',
        'ks' => 'https://ksstdpay.inicis.com/api/payAuth',
        'stg' => 'https://stgstdpay.inicis.com/api/payAuth',
    ];

    /**
     * idc_name → 모바일 서버 승인 URL 화이트리스트
     * 출처: 이니시스 모바일 결제 메뉴얼 IDC센터코드 표
     */
    private const IDC_MOBILE_AUTH_URLS = [
        'fc' => 'https://fcmobile.inicis.com/smart/payReq.ini',
        'ks' => 'https://ksmobile.inicis.com/smart/payReq.ini',
        'stg' => 'https://stgmobile.inicis.com/smart/payReq.ini',
    ];

    /** idc_name → PC 망취소 URL 화이트리스트 */
    private const IDC_NET_CANCEL_URLS = [
        'fc' => 'https://fcstdpay.inicis.com/api/netCancel',
        'ks' => 'https://ksstdpay.inicis.com/api/netCancel',
        'stg' => 'https://stgstdpay.inicis.com/api/netCancel',
    ];

    /** 모바일 결제창 URL (테스트/라이브 공통, MID로 모드 구분) */
    private const MOBILE_PAYMENT_URL = 'https://mobile.inicis.com/smart/payment/';

    /** INIpay PRO 결제창 JS SDK URL (테스트/라이브 공통, MID로 모드 구분 — 공식 샘플 기준) */
    public const PRO_JS_URL = 'https://paypro.inicis.com/std/payment/js/INIPayPro_v2.js';

    /**
     * P_IDCNAME → INIpay PRO 서버 호스트 화이트리스트 (SSRF 방어)
     * 출처: 이니시스 INIpay PRO 매뉴얼 방화벽 정보 표
     */
    private const IDC_PRO_HOSTS = [
        'fc' => 'fcpaypro.inicis.com',
        'ks' => 'kspaypro.inicis.com',
        'stg' => 'stgpaypro.inicis.com',
    ];

    private const PRO_APPROVE_PATH = '/payment/v1/rest/payAppl.ini';

    private const PRO_NET_CANCEL_PATH = '/payment/v1/rest/payNetCancel.ini';

    private const PRO_SUCCESS_STATUS = '00';

    /** 망취소 메시지 길이 제한 (P_CANCEL_MSG, byte) */
    private const PRO_CANCEL_MESSAGE_MAX_BYTES = 100;

    private const ESCROW_TEST_MID = 'iniescrow0';

    private const ESCROW_TEST_INIAPI_KEY = 'yERbIlJ3NhTeObsA';

    private const ESCROW_TEST_INIAPI_IV = 'tOGDXbfoajk2DQ==';

    /** 에스크로 테스트 MID 전용 금액위변조 해시키 — 표준 테스트 MID 의 키와 다르다 */
    private const ESCROW_TEST_MOBILE_HASH_KEY = '37F3A120C1DFCDEB708B00F5383D2263';

    /** 에스크로 테스트 구매결정용 signKey (mKey = SHA-256(signKey)) */
    private const ESCROW_TEST_SIGN_KEY = 'SU5JTElURV9UUklQTEVERVNfS0VZU1RS';

    private const CBT_AUTH_URL_TEST = 'https://devcbt.inicis.com/cbtauth';

    private const CBT_AUTH_URL_LIVE = 'https://cbt.inicis.com/cbtauth';

    private const CBT_APPROVE_URL_TEST = 'https://devcbt.inicis.com/cbtapprove';

    private const CBT_APPROVE_URL_LIVE = 'https://cbt.inicis.com/cbtapprove';

    private const CBT_REFUND_URL_TEST = 'https://deviniapi.inicis.com/api/v1/refund';

    private const CBT_REFUND_URL_LIVE = 'https://iniapi.inicis.com/api/v1/refund';

    private const CBT_CONNECT_TIMEOUT_SECONDS = 5;

    private const CBT_REQUEST_TIMEOUT_SECONDS = 20;

    private const PG_CONNECT_TIMEOUT_SECONDS = 5;

    private const PG_REQUEST_TIMEOUT_SECONDS = 20;

    private const PG_RETRY_TIMES = 2;

    private const PG_RETRY_SLEEP_MILLISECONDS = 200;

    /** KG 이니시스 일본결제(CBT) 공식 테스트 MID — 고정값, 변경 불가 */
    public const JAPAN_TEST_MID = 'CBTTEST001';

    private bool $isTest;

    private string $mid;

    private string $signKey;

    private string $inapiKey;

    private string $inapiIv;

    private string $standardTestMid;

    private string $standardTestInapiKey;

    private string $standardTestInapiIv;

    private string $standardTestMobileHashKey;

    private bool $japanEnabled;

    private string $japanMid;

    private string $japanCbtKey;

    private string $mobileHashKey;

    /**
     * 생성 시점에 로드한 원본 설정 — 결제 시점 모드로 자격증명 재구성에 사용.
     */
    private array $settingsSnapshot;

    /**
     * 플러그인 설정을 읽어 현재 모드(테스트/운영)에 맞는 자격증명을 구성합니다.
     *
     * @param  PluginSettingsService  $pluginSettingsService  플러그인 설정 서비스
     * @return void 반환값 없음
     */
    public function __construct(PluginSettingsService $pluginSettingsService)
    {
        $settings = $pluginSettingsService->get(self::PLUGIN_IDENTIFIER) ?? [];
        $this->settingsSnapshot = $settings;
        $this->isTest = $settings['is_test_mode'] ?? true;
        $useEscrow = (bool) ($settings['use_escrow'] ?? false);
        $this->mid = $this->isTest
            ? ($useEscrow ? self::ESCROW_TEST_MID : ($settings['test_mid'] ?? ''))
            : $this->buildLiveMid($settings['live_mid'] ?? '');
        $this->signKey = $this->isTest
            ? ($settings['test_sign_key'] ?? '')
            : ($settings['live_sign_key'] ?? '');
        $this->inapiKey = $this->isTest
            ? ($useEscrow ? self::ESCROW_TEST_INIAPI_KEY : ($settings['test_iniapi_key'] ?? ''))
            : ($settings['live_iniapi_key'] ?? '');
        $this->inapiIv = $this->isTest
            ? ($useEscrow ? self::ESCROW_TEST_INIAPI_IV : ($settings['test_iniapi_iv'] ?? ''))
            : ($settings['live_iniapi_iv'] ?? '');
        $this->standardTestMid = $settings['test_mid'] ?? 'INIpayTest';
        $this->standardTestInapiKey = $settings['test_iniapi_key'] ?? 'ItEQKi3rY7uvDS8l';
        $this->standardTestInapiIv = $settings['test_iniapi_iv'] ?? '2IgsAQSbMqHkAkj3';
        $this->standardTestMobileHashKey = $settings['test_mobile_hash_key'] ?? '';
        $this->japanEnabled = $settings['japan_enabled'] ?? false;
        $this->japanMid = $this->isTest
            ? self::JAPAN_TEST_MID
            : ($settings['live_japan_mid'] ?? '');
        $this->japanCbtKey = $this->isTest
            ? ($settings['test_japan_sign_key'] ?? '')
            : ($settings['live_japan_sign_key'] ?? '');
        $this->mobileHashKey = $this->isTest
            ? ($useEscrow ? self::ESCROW_TEST_MOBILE_HASH_KEY : $this->standardTestMobileHashKey)
            : ($settings['live_mobile_hash_key'] ?? '');
    }

    /**
     * 상점이 「에스크로 사용」 을 켰는지 반환합니다.
     *
     * 켜져 있으면 결제창이 useescrow 를 실어 에스크로 MID 로 결제한다 — 승인·발급 콜백이 결제 행에 에스크로
     * 표시(is_escrow)를 남기는 근거다(S4-D18). PC 결제창은 간편결제에도 useescrow 를 두고, 모바일 결제창만
     * 간편결제에서 뺀다(S4-D21).
     *
     * @return bool 에스크로 사용이면 true
     */
    public function isEscrowEnabled(): bool
    {
        return (bool) ($this->settingsSnapshot['use_escrow'] ?? false);
    }

    /**
     * 현재 테스트 모드인지 반환합니다.
     *
     * @return bool 테스트 모드면 true
     */
    public function isTestMode(): bool
    {
        return $this->isTest;
    }

    /**
     * 에스크로 여부에 맞는 테스트 자격증명으로 교체합니다.
     *
     * 테스트 모드에서만 동작한다 — 에스크로 테스트 MID 는 표준 테스트 키와 다른 inapi 키·금액위변조 해시키를 쓴다.
     *
     * @param  bool  $isEscrow  에스크로 결제 여부
     * @return void 반환값 없음
     */
    public function useEscrowCredentials(bool $isEscrow): void
    {
        if (! $this->isTest) {
            return;
        }

        if ($isEscrow) {
            $this->mid = self::ESCROW_TEST_MID;
            $this->inapiKey = self::ESCROW_TEST_INIAPI_KEY;
            $this->inapiIv = self::ESCROW_TEST_INIAPI_IV;
            $this->mobileHashKey = self::ESCROW_TEST_MOBILE_HASH_KEY;
        } else {
            $this->mid = $this->standardTestMid;
            $this->inapiKey = $this->standardTestInapiKey;
            $this->inapiIv = $this->standardTestInapiIv;
            $this->mobileHashKey = $this->standardTestMobileHashKey;
        }
    }

    /**
     * 결제 시점에 저장된 모드(isTest) 와 MID 로 inquiry/cancel 시 사용할 자격증명을 재구성.
     *
     * 운영자가 결제 후 test↔live 모드 토글을 했거나, 과거 다른 MID 로 결제된 거래를
     * 조회할 때 "TID 가맹점ID 불일치" / "해시 데이터 불일치" 회귀를 방지한다.
     * payment_meta 의 mid + is_test_mode 를 컨트롤러가 그대로 전달.
     *
     * @param  bool  $isTest  결제 시점의 테스트 모드 여부
     * @param  string  $mid  결제 시점에 사용된 MID
     * @return void
     */
    public function useStoredCredentials(bool $isTest, string $mid): void
    {
        $this->isTest = $isTest;
        $this->mid = $mid;

        // KG 이니시스 에스크로 테스트 MID 는 표준 테스트 키와 다른 inapi 키·금액위변조 해시키 사용
        $isEscrowTest = $isTest && $mid === self::ESCROW_TEST_MID;

        if ($isEscrowTest) {
            $this->inapiKey = self::ESCROW_TEST_INIAPI_KEY;
            $this->inapiIv = self::ESCROW_TEST_INIAPI_IV;
            $this->mobileHashKey = self::ESCROW_TEST_MOBILE_HASH_KEY;

            return;
        }

        $this->inapiKey = $isTest
            ? ($this->settingsSnapshot['test_iniapi_key'] ?? $this->standardTestInapiKey)
            : ($this->settingsSnapshot['live_iniapi_key'] ?? '');
        $this->inapiIv = $isTest
            ? ($this->settingsSnapshot['test_iniapi_iv'] ?? $this->standardTestInapiIv)
            : ($this->settingsSnapshot['live_iniapi_iv'] ?? '');
        $this->mobileHashKey = $isTest
            ? $this->standardTestMobileHashKey
            : ($this->settingsSnapshot['live_mobile_hash_key'] ?? '');
    }

    /**
     * 현재 모드에 해당하는 가맹점 ID(MID)를 반환합니다.
     *
     * @return string 가맹점 ID
     */
    public function getMid(): string
    {
        return $this->mid;
    }

    /**
     * 표준 결제 서명 생성에 필요한 자격증명 준비 여부를 반환합니다.
     *
     * @return bool
     */
    public function hasStandardPaymentCredentials(): bool
    {
        return trim($this->mid) !== '' && trim($this->signKey) !== '';
    }

    /**
     * 모바일 결제 서명 생성에 필요한 자격증명 준비 여부를 반환합니다.
     *
     * @return bool
     */
    public function hasMobilePaymentCredentials(): bool
    {
        return trim($this->mid) !== '' && trim($this->mobileHashKey) !== '';
    }

    /**
     * getEscrowConfirmMKey
     *
     * @return string
     */
    public function getEscrowConfirmMKey(): string
    {
        $signKey = $this->isTest ? self::ESCROW_TEST_SIGN_KEY : $this->signKey;

        return hash('sha256', $signKey);
    }

    /**
     * 일본결제(CBT) 가맹점 ID를 반환합니다.
     *
     * @return string 일본 MID
     */
    public function getJapanMid(): string
    {
        return $this->japanMid;
    }

    /**
     * 일본결제(CBT) 사용 설정 여부를 반환합니다.
     *
     * @return bool 활성화되어 있으면 true
     */
    public function isJapanEnabled(): bool
    {
        return $this->japanEnabled;
    }

    /**
     * 일본결제(CBT)가 현재 모드에서 실제 요청 가능한 설정인지 확인.
     *
     * @return bool 일본결제 활성 + MID/키가 모두 설정되어 있으면 true
     */
    public function isJapanConfigured(): bool
    {
        return $this->japanEnabled
            && trim($this->japanMid) !== ''
            && trim($this->japanCbtKey) !== '';
    }

    /**
     * 결제 당시 저장된 CBT 모드/MID 기준으로 취소 API 자격증명을 재구성.
     *
     * 운영자가 결제 후 테스트/운영 모드 또는 MID 설정을 변경해도 과거 CBT 거래가
     * 현재 설정의 MID 로 취소 요청되는 회귀를 막는다.
     *
     * @param  bool  $isTest  결제 당시의 테스트 모드 여부
     * @param  string  $mid  결제 당시 저장된 일본 MID (빈 값이면 현재 설정에서 재해석)
     * @return void 반환값 없음
     */
    public function useStoredCbtCredentials(bool $isTest, string $mid): void
    {
        $this->isTest = $isTest;
        $this->japanMid = trim($mid) !== ''
            ? trim($mid)
            : ($isTest ? self::JAPAN_TEST_MID : (string) ($this->settingsSnapshot['live_japan_mid'] ?? ''));
        $this->japanCbtKey = $isTest
            ? (string) ($this->settingsSnapshot['test_japan_sign_key'] ?? '')
            : (string) ($this->settingsSnapshot['live_japan_sign_key'] ?? '');
    }

    /**
     * 표준 결제창 JS SDK URL 을 반환합니다. (테스트/운영 분기)
     *
     * @return string 결제창 JS URL
     */
    public function getJsUrl(): string
    {
        return $this->isTest ? self::JS_URL_TEST : self::JS_URL_LIVE;
    }

    /**
     * 일본결제(CBT) 인증 요청 URL 을 반환합니다. (테스트/운영 분기)
     *
     * @return string CBT 인증 URL
     */
    public function getCbtAuthUrl(): string
    {
        return $this->isTest ? self::CBT_AUTH_URL_TEST : self::CBT_AUTH_URL_LIVE;
    }

    /**
     * 일본결제(CBT) 승인 요청 URL 을 반환합니다. (테스트/운영 분기)
     *
     * @return string CBT 승인 URL
     */
    public function getCbtApproveUrl(): string
    {
        return $this->isTest ? self::CBT_APPROVE_URL_TEST : self::CBT_APPROVE_URL_LIVE;
    }

    /**
     * resolveIdcAuthUrl
     *
     * @param  string  $idcName
     * @param  string  $receivedUrl
     * @return ?string
     */
    public function resolveIdcAuthUrl(string $idcName, string $receivedUrl = ''): ?string
    {
        $pc = self::IDC_AUTH_URLS[$idcName] ?? null;
        $mobile = self::IDC_MOBILE_AUTH_URLS[$idcName] ?? null;

        if ($receivedUrl !== '' && $receivedUrl === $mobile) {
            return $mobile;
        }

        return $pc;
    }

    /**
     * isValidIdcAuthUrl
     *
     * @param  string  $idcName
     * @param  string  $receivedUrl
     * @return bool
     */
    public function isValidIdcAuthUrl(string $idcName, string $receivedUrl): bool
    {
        $pc = self::IDC_AUTH_URLS[$idcName] ?? null;
        $mobile = self::IDC_MOBILE_AUTH_URLS[$idcName] ?? null;

        return $receivedUrl === $pc || $receivedUrl === $mobile;
    }

    /**
     * resolveIdcNetCancelUrl
     *
     * @param  string  $idcName
     * @return ?string
     */
    public function resolveIdcNetCancelUrl(string $idcName): ?string
    {
        return self::IDC_NET_CANCEL_URLS[$idcName] ?? null;
    }

    /**
     * getMKey
     *
     * @return string
     */
    public function getMKey(): string
    {
        return hash('sha256', $this->signKey);
    }

    /**
     * generateSignature
     *
     * @param  string  $oid
     * @param  int  $price
     * @param  string  $timestamp
     * @return string
     */
    public function generateSignature(string $oid, int $price, string $timestamp): string
    {
        $plain = 'oid='.$oid.'&price='.$price.'&timestamp='.$timestamp;

        return hash('sha256', $plain);
    }

    /**
     * generateVerification
     *
     * @param  string  $oid
     * @param  int  $price
     * @param  string  $timestamp
     * @return string
     */
    public function generateVerification(string $oid, int $price, string $timestamp): string
    {
        $plain = 'oid='.$oid.'&price='.$price.'&signKey='.$this->signKey.'&timestamp='.$timestamp;

        return hash('sha256', $plain);
    }

    /**
     * generateCbtHashData
     *
     * @param  string  $mid
     * @param  string  $timestamp
     * @param  int  $amount
     * @param  string  $orderId
     * @return string
     */
    public function generateCbtHashData(string $mid, string $timestamp, int $amount, string $orderId): string
    {
        $plain = $this->japanCbtKey.$mid.$timestamp.(string) $amount.$orderId;

        return hash('sha512', $plain);
    }

    /**
     * PG 서버 호출용 HTTP 클라이언트를 연결·응답 제한시간을 걸어 만듭니다.
     *
     * @return PendingRequest 제한시간이 설정된 HTTP 요청 빌더
     */
    private function pgHttp(): PendingRequest
    {
        return Http::connectTimeout(self::PG_CONNECT_TIMEOUT_SECONDS)
            ->timeout(self::PG_REQUEST_TIMEOUT_SECONDS);
    }

    /**
     * 거래조회용 HTTP 클라이언트를 만듭니다. 조회는 부작용이 없으므로 재시도를 건다.
     *
     * @return PendingRequest 제한시간·재시도가 설정된 HTTP 요청 빌더
     */
    private function pgInquiryHttp(): PendingRequest
    {
        return $this->pgHttp()
            ->retry(self::PG_RETRY_TIMES, self::PG_RETRY_SLEEP_MILLISECONDS);
    }

    /**
     * authorizePayment
     *
     * @param  string  $authUrl
     * @param  string  $authToken
     * @return array
     */
    public function authorizePayment(string $authUrl, string $authToken): array
    {
        $timestamp = (string) round(microtime(true) * 1000);

        // 알파벳순 정렬: authToken < timestamp
        $signature = hash('sha256', 'authToken='.$authToken.'&timestamp='.$timestamp);

        // 알파벳순 정렬: authToken < signKey < timestamp
        $verification = hash('sha256', 'authToken='.$authToken.'&signKey='.$this->signKey.'&timestamp='.$timestamp);

        $response = $this->pgHttp()->asForm()->post($authUrl, [
            'mid' => $this->mid,
            'authToken' => $authToken,
            'signature' => $signature,
            'verification' => $verification,
            'timestamp' => $timestamp,
            'charset' => 'UTF-8',
            'format' => 'JSON',
        ]);

        if ($response->failed()) {
            throw new KgInicisApiException('KG Inicis authorize API error: HTTP '.$response->status());
        }

        return $response->json() ?? [];
    }

    /**
     * CBT 승인 처리: POST /cbtapprove with mid + sid
     *
     * @param  string  $sid  KG Inicis CBT 인증 후 반환된 세션 ID
     * @return array PG 응답 데이터
     *
     * @throws \Exception API 호출 실패 시
     */
    public function approveCbtPayment(string $sid): array
    {
        $approveUrl = $this->getCbtApproveUrl();

        $response = Http::connectTimeout(self::CBT_CONNECT_TIMEOUT_SECONDS)
            ->timeout(self::CBT_REQUEST_TIMEOUT_SECONDS)
            ->asForm()
            ->post($approveUrl, [
                'mid' => $this->japanMid,
                'sid' => $sid,
            ]);

        if ($response->failed()) {
            throw new KgInicisApiException('KG Inicis CBT approve API error: HTTP '.$response->status());
        }

        return $response->json() ?? [];
    }

    /**
     * CBT(JPPG) 신용카드/간편결제 취소 API 호출.
     *
     * 한국 표준결제 INIAPI v2 취소와 달리 CBT 취소는 /api/v1/refund + Form Data 를
     * 사용하고, 성공 resultCode 도 '00' 이다.
     *
     * @param  string  $tid  CBT 승인 TID
     * @param  int|null  $cancelPrice  null 이면 전체취소, 값이 있으면 부분취소
     * @param  string|null  $msg  취소 사유 (null 이면 화면 언어의 기본 문구)
     * @param  int|null  $totalAmount  부분취소 전 취소 가능 총액
     * @return array PG 응답 데이터
     */
    public function refundCbtPayment(
        string $tid,
        ?int $cancelPrice = null,
        ?string $msg = null,
        ?int $totalAmount = null,
    ): array {
        $msg ??= __('sirsoft-pay_kginicis::messages.refund.admin_cancel_reason');
        $type = $cancelPrice === null ? 'Refund' : 'PartialRefund';
        $paymethod = 'CBT';
        // audit:allow datetime-display-user-timezone reason: PG 통신값 — 시간대 사양 확인 후속(D7)
        $timestamp = date('YmdHis');
        $clientIp = $this->resolveServerIp();

        $payload = [
            'type' => $type,
            'paymethod' => $paymethod,
            'timestamp' => $timestamp,
            'clientIp' => $clientIp,
            'mid' => $this->japanMid,
            'tid' => $tid,
            'msg' => $msg,
        ];

        $plainText = $this->japanCbtKey.$type.$paymethod.$timestamp.$clientIp.$this->japanMid.$tid;

        if ($cancelPrice !== null) {
            $confirmPrice = max(0, ($totalAmount ?? $cancelPrice) - $cancelPrice);
            $payload['price'] = (string) $cancelPrice;
            $payload['confirmPrice'] = (string) $confirmPrice;
            $plainText .= (string) $cancelPrice.(string) $confirmPrice;
        }

        $payload['hashData'] = hash('sha512', $plainText);

        HookManager::doAction('sirsoft-pay_kginicis.payment.before_cbt_refund', $tid, $cancelPrice, $msg);

        $response = Http::connectTimeout(self::CBT_CONNECT_TIMEOUT_SECONDS)
            ->timeout(self::CBT_REQUEST_TIMEOUT_SECONDS)
            ->withHeaders([
                'Content-Type' => 'application/x-www-form-urlencoded; charset=utf-8',
            ])
            ->asForm()
            ->post($this->getCbtRefundUrl(), $payload);

        if ($response->failed()) {
            throw new KgInicisApiException('KG Inicis CBT refund API error: HTTP '.$response->status());
        }

        $result = $response->json();
        if (! is_array($result)) {
            parse_str($response->body(), $result);
        }

        if (($result['resultCode'] ?? '') !== '00') {
            Log::error('KG Inicis CBT refund failed', [
                'result_code' => $result['resultCode'] ?? 'UNKNOWN',
                'result_msg' => $result['resultMsg'] ?? '',
                'tid' => $tid,
            ]);
            throw new KgInicisRejectedException(($result['resultMsg'] ?? '') !== '' ? $result['resultMsg'] : __('sirsoft-pay_kginicis::messages.refund.pg_rejected'));
        }

        HookManager::doAction('sirsoft-pay_kginicis.payment.after_cbt_refund', $tid, $result);

        return $result;
    }

    /**
     * 망취소 요청 (서버 승인 중 예외 발생 시 결제 원천 취소)
     *
     * @param  string  $netCancelUrl  이니시스가 콜백으로 전달한 netCancelUrl
     * @param  string  $authToken  인증 토큰
     * @return void 반환값 없음
     */
    public function sendNetCancel(string $netCancelUrl, string $authToken): void
    {
        try {
            $response = $this->pgHttp()->asForm()->post($netCancelUrl, [
                'authToken' => $authToken,
            ]);
        } catch (\Throwable $e) {
            Log::error('KG Inicis net cancel failed — manual reconciliation required', ['error' => $e->getMessage()]);

            return;
        }

        if ($response->failed()) {
            Log::error('KG Inicis net cancel rejected — manual reconciliation required', [
                'http_status' => $response->status(),
            ]);
        }
    }

    /**
     * getMobilePaymentUrl
     *
     * @return string
     */
    public function getMobilePaymentUrl(): string
    {
        return self::MOBILE_PAYMENT_URL;
    }

    /**
     * generateMobileChkfake
     *
     * @param  string  $oid
     * @param  int  $amount
     * @param  string  $timestamp
     * @return string
     */
    public function generateMobileChkfake(string $oid, int $amount, string $timestamp): string
    {
        $plain = (string) $amount.$oid.$timestamp.$this->mobileHashKey;

        return base64_encode(hash('sha512', $plain, true));
    }

    /**
     * authorizeMobilePayment
     *
     * @param  string  $reqUrl
     * @param  string  $tid
     * @return array
     */
    public function authorizeMobilePayment(string $reqUrl, string $tid): array
    {
        $response = $this->pgHttp()->asForm()->post($reqUrl, [
            'P_MID' => $this->mid,
            'P_TID' => $tid,
        ]);

        if ($response->failed()) {
            throw new KgInicisApiException('KG Inicis mobile authorize API error: HTTP '.$response->status());
        }

        parse_str($response->body(), $result);

        return $result;
    }

    /**
     * INIpay PRO 호출이 허용된 IDC 코드인지 반환합니다.
     *
     * @param  string  $idcName  인증결과의 P_IDCNAME
     * @return bool 허용된 코드면 true
     */
    public function isValidProIdc(string $idcName): bool
    {
        return isset(self::IDC_PRO_HOSTS[$idcName]);
    }

    /**
     * INIpay PRO 승인을 요청합니다.
     *
     * 승인 금액은 브라우저를 거친 콜백 값이 아니라 호출자가 주문에서 계산한 값을 받는다.
     *
     * @param  string  $idcName  인증결과의 P_IDCNAME
     * @param  string  $authTid  인증결과의 P_AUTH_TID
     * @param  int  $amount  주문에서 계산한 결제 금액
     * @return array<string, mixed> PG 응답 데이터
     *
     * @throws KgInicisApiException 허용되지 않은 IDC 코드이거나 HTTP 오류일 때
     */
    public function authorizeProPayment(string $idcName, string $authTid, int $amount): array
    {
        $url = $this->resolveProUrl($idcName, self::PRO_APPROVE_PATH);

        if ($url === null) {
            throw new KgInicisApiException('KG Inicis PRO authorize API error: unknown IDC');
        }

        $response = $this->pgHttp()->asForm()->post($url, [
            'P_MID' => $this->mid,
            'P_AUTH_TID' => $authTid,
            'P_AMT' => (string) $amount,
            'P_CHARSET' => 'UTF-8',
        ]);

        if ($response->failed()) {
            throw new KgInicisApiException('KG Inicis PRO authorize API error: HTTP '.$response->status());
        }

        parse_str($response->body(), $result);

        return $result;
    }

    /**
     * INIpay PRO 망취소를 요청합니다. (서버 승인 중 예외 발생 시 결제 원천 취소)
     *
     * 요청 가능 시간이 인증 TID 10분·승인 TID 1분으로 짧아 실패할 수 있다. 실패는 false 로 돌려주어
     * 호출자가 일반 취소로 넘어가게 한다.
     *
     * @param  string  $idcName  인증결과의 P_IDCNAME
     * @param  string  $authTid  인증결과의 P_AUTH_TID
     * @param  int  $amount  결제 요청 금액
     * @param  string  $oid  주문번호
     * @param  string  $message  망취소 사유
     * @return bool 망취소 성공 여부
     */
    public function sendProNetCancel(string $idcName, string $authTid, int $amount, string $oid, string $message): bool
    {
        $url = $this->resolveProUrl($idcName, self::PRO_NET_CANCEL_PATH);

        if ($url === null) {
            Log::error('KG Inicis PRO net cancel failed: unknown IDC', ['oid' => $oid]);

            return false;
        }

        $timestamp = (string) (int) floor(microtime(true) * 1000);

        try {
            $response = $this->pgHttp()->asForm()->post($url, [
                'P_MID' => $this->mid,
                'P_AUTH_TID' => $authTid,
                'P_AMT' => (string) $amount,
                'P_OID' => $oid,
                'P_CANCEL_MSG' => mb_strcut($message, 0, self::PRO_CANCEL_MESSAGE_MAX_BYTES, 'UTF-8'),
                'P_TIMESTAMP' => $timestamp,
                'P_CHKFAKE' => $this->generateMobileChkfake($oid, $amount, $timestamp),
                'P_CHARSET' => 'UTF-8',
            ]);
        } catch (\Throwable $e) {
            Log::error('KG Inicis PRO net cancel failed', ['oid' => $oid, 'error' => $e->getMessage()]);

            return false;
        }

        parse_str($response->body(), $result);

        if ($response->successful() && ($result['P_STATUS'] ?? null) === self::PRO_SUCCESS_STATUS) {
            return true;
        }

        Log::error('KG Inicis PRO net cancel rejected', [
            'oid' => $oid,
            'http_status' => $response->status(),
            'P_STATUS' => $result['P_STATUS'] ?? null,
            'P_RMESG' => $result['P_RMESG'] ?? null,
        ]);

        return false;
    }

    /**
     * P_IDCNAME 으로 INIpay PRO API URL 을 만듭니다. 허용 목록에 없는 값은 null 입니다.
     *
     * @param  string  $idcName  인증결과의 P_IDCNAME
     * @param  string  $path  API 경로
     * @return string|null API URL
     */
    private function resolveProUrl(string $idcName, string $path): ?string
    {
        $host = self::IDC_PRO_HOSTS[$idcName] ?? null;

        return $host === null ? null : 'https://'.$host.$path;
    }

    /**
     * 거래 조회 API 호출 (INIAPI v2)
     *
     * @param  string  $tid  거래번호
     * @param  string|null  $overrideMid  결제 시점에 저장된 MID (지정 시 현재 설정 MID 대신 사용).
     *                                    에스크로/일반 모드 토글이 발생하거나 운영자가 설정 MID 를 바꾼 뒤 과거 거래를
     *                                    조회할 때 "TID 가맹점ID 불일치" 회귀를 방지하기 위함.
     * @return array PG 응답 데이터
     *
     * @throws \Exception API 호출 실패 시
     */
    public function queryTransaction(string $tid, ?string $overrideMid = null): array
    {
        $mid = ($overrideMid !== null && $overrideMid !== '') ? $overrideMid : $this->mid;
        $type = 'inquiry';
        // audit:allow datetime-display-user-timezone reason: PG 통신값 — 시간대 사양 확인 후속(D7)
        $timestamp = date('YmdHis');
        $clientIp = request()->ip() ?? '127.0.0.1';

        $detail = ['tid' => $tid];

        $detailJson = str_replace('\\/', '/', json_encode($detail, JSON_UNESCAPED_UNICODE));
        $hashData = hash('sha512', $this->inapiKey.$mid.$type.$timestamp.$detailJson);

        $baseUrl = $this->isTest ? self::API_BASE_URL_TEST : self::API_BASE_URL_LIVE;
        $apiUrl = $baseUrl.'/v2/pg/inquiry';

        $payload = [
            'mid' => $mid,
            'type' => $type,
            'timestamp' => $timestamp,
            'clientIp' => $clientIp,
            'data' => $detail,
            'hashData' => $hashData,
        ];

        $response = $this->pgInquiryHttp()
            ->withHeaders(['Content-Type' => 'application/json;charset=utf-8'])
            ->post($apiUrl, $payload);

        if ($response->failed()) {
            throw new KgInicisApiException('KG Inicis inquiry API error: HTTP '.$response->status());
        }

        return $response->json() ?? [];
    }

    /**
     * INIAPI 암호화 대상 필드를 AES-128-CBC(PKCS7) 로 암호화해 base64 로 돌려줍니다.
     *
     * 현금영수증 `issueNumber`, 가상계좌 환불 `refundAcctNum` 이 대상이다. 키·IV 는 현재 상점의 INIAPI 키·IV 다.
     *
     * @param  string  $plain  평문
     * @return string base64 암호문
     *
     * @throws KgInicisApiException 암호화 실패 시
     */
    private function encryptInapiField(string $plain): string
    {
        $encrypted = openssl_encrypt($plain, 'aes-128-cbc', $this->inapiKey, OPENSSL_RAW_DATA, $this->inapiIv);

        if ($encrypted === false) {
            throw new KgInicisApiException('KG Inicis: INIAPI field encryption failed');
        }

        return base64_encode($encrypted);
    }

    /**
     * 결제 취소 API 호출 (INIAPI v2)
     *
     * @param  string  $tid  거래번호 (이니시스 TID)
     * @param  string  $payMethod  결제수단 (사용하지 않음, 하위 호환용)
     * @param  int|null  $cancelPrice  취소 금액 (null이면 전액 취소)
     * @param  string|null  $msg  취소 사유 (null 이면 화면 언어의 기본 문구)
     * @param  int|null  $totalAmount  원결제 금액 (부분취소 시 confirmPrice 계산용)
     * @param  array|null  $refundAccount  가상계좌 환불계좌 {bank_code, account_number, holder}
     * @param  array{tax: int, taxFree: int}|null  $taxSplit  부분취소분의 부가세·비과세 (승인 때 과세 구분을 실은 결제만, 그 외 null)
     * @return array PG 응답 데이터
     *
     * @throws \Exception API 호출 실패 시
     */
    public function cancelPayment(
        string $tid,
        string $payMethod,
        ?int $cancelPrice = null,
        ?string $msg = null,
        ?int $totalAmount = null,
        ?array $refundAccount = null,
        ?array $taxSplit = null,
    ): array {
        $msg ??= __('sirsoft-pay_kginicis::messages.refund.admin_cancel_reason');
        $type = $cancelPrice === null ? 'refund' : 'partialRefund';
        // audit:allow datetime-display-user-timezone reason: PG 통신값 — 시간대 사양 확인 후속(D7)
        $timestamp = date('YmdHis');
        $clientIp = request()->ip() ?? '127.0.0.1';

        $detail = [
            'tid' => $tid,
            'msg' => $msg,
        ];

        if ($cancelPrice !== null) {
            $confirmPrice = $totalAmount !== null ? ($totalAmount - $cancelPrice) : 0;
            $detail['price'] = (string) $cancelPrice;
            $detail['confirmPrice'] = (string) $confirmPrice;
            $detail['currency'] = 'WON';
            // 과세 분리(`tax`·`taxFree`)는 선택 필드다(P-D8). 승인 때 과세 구분을 실은 결제에만 같은 구분을 싣는다(아래) —
            // 가상계좌 환불(`/vacct`)에는 이 필드가 없다. 예전의 `tax='0'`·`taxfree='0'` 고정값은 문서 키(`taxFree`)와도 달랐다.
        }

        // 입금완료된 가상계좌는 **환불받을 계좌**가 없으면 PG 가 취소를 거절한다(P5).
        // 이 세 값을 전달하지 않으면 입금완료 vbank 주문이 코어에서도 관리자 화면에서도
        // **취소 자체가 불가능**하다 — 운영자는 PG 콘솔에서 손으로 처리해야 하고 그 환불은
        // 우리 장부에 남지 않는다.
        //
        // 반드시 취소 payload 에 실어야 한다. 거래조회(inquiry)에 붙이면 조회는 멀쩡히 돌고
        // 취소만 조용히 거절되어, 운영자에게는 원인 없는 실패로만 보인다.
        //
        // 입금된 가상계좌 환불은 전용 경로(`/v2/pg/refund/vacct`·`/v2/pg/partialRefund/vacct`)로 보내고 환불계좌번호는
        // AES 암호화 대상이다(https://manual.inicis.com/pay/cancel.html) — 현금영수증 `issueNumber` 와 같은 방식.
        $isVacctRefund = false;
        if ($refundAccount !== null
            && filled($refundAccount['account_number'] ?? null)
            && filled($refundAccount['bank_code'] ?? null)) {
            $detail['refundAcctNum'] = $this->encryptInapiField((string) $refundAccount['account_number']);
            $detail['refundBankCode'] = (string) $refundAccount['bank_code'];
            $detail['refundAcctName'] = (string) ($refundAccount['holder'] ?? '');
            $isVacctRefund = true;
        }

        if ($cancelPrice !== null && $taxSplit !== null && ! $isVacctRefund) {
            $detail['tax'] = (string) $taxSplit['tax'];
            $detail['taxFree'] = (string) $taxSplit['taxFree'];
        }

        $detailJson = str_replace('\\/', '/', json_encode($detail, JSON_UNESCAPED_UNICODE));
        $hashData = hash('sha512', $this->inapiKey.$this->mid.$type.$timestamp.$detailJson);

        $baseUrl = $this->isTest ? self::API_BASE_URL_TEST : self::API_BASE_URL_LIVE;
        $apiUrl = $baseUrl.'/v2/pg/'.$type.($isVacctRefund ? '/vacct' : '');

        $payload = [
            'mid' => $this->mid,
            'type' => $type,
            'timestamp' => $timestamp,
            'clientIp' => $clientIp,
            'data' => $detail,
            'hashData' => $hashData,
        ];

        // 훅: 결제 취소 전 (본인인증 등 확장 지점)
        HookManager::doAction('sirsoft-pay_kginicis.payment.before_cancel', $tid, $payMethod, $cancelPrice, $msg);

        $response = $this->pgHttp()
            ->withHeaders(['Content-Type' => 'application/json;charset=utf-8'])
            ->post($apiUrl, $payload);

        if ($response->failed()) {
            throw new KgInicisApiException('KG Inicis cancel API error: HTTP '.$response->status());
        }

        $result = $response->json() ?? [];

        if (($result['resultCode'] ?? '') !== '00') {
            Log::error('KG Inicis cancel failed', [
                'result_code' => $result['resultCode'] ?? 'UNKNOWN',
                'result_msg' => $result['resultMsg'] ?? '',
                'tid' => $tid,
            ]);
            throw new KgInicisRejectedException(($result['resultMsg'] ?? '') !== '' ? $result['resultMsg'] : __('sirsoft-pay_kginicis::messages.refund.pg_rejected'));
        }

        // 훅: 결제 취소 완료 후 (외부 소비자 후처리 확장 지점)
        HookManager::doAction('sirsoft-pay_kginicis.payment.after_cancel', $tid, $result);

        return $result;
    }

    /**
     * 에스크로 배송등록/변경 API 호출 (INIAPI v1)
     *
     * PC/모바일 공통 엔드포인트: /api/v1/escrow
     * 메뉴얼: https://manual.inicis.com/pay/escrow_pc.html#dlv
     *
     * @param  array  $data  {
     *                       tid:         에스크로 결제 승인 TID
     *                       oid:         주문번호
     *                       price:       결제금액
     *                       report:      등록형태 ('I'=등록, 'U'=변경)
     *                       invoice:     운송장번호
     *                       registName:  배송등록자
     *                       exCode:      택배사코드 (hanjin, cjgls, loge, epost 등)
     *                       exName:      택배사명
     *                       charge:      배송비 지급형태 ('SH'=판매자부담, 'BH'=구매자부담)
     *                       invoiceDay:  배송등록 확인일자 (예: '2024-01-01 10:00:00')
     *                       sendName:    송신자 이름
     *                       sendTel:     송신자 전화번호
     *                       sendPost:    송신자 우편번호
     *                       sendAddr1:   송신자 주소
     *                       recvName:    수신자 이름
     *                       recvTel:     수신자 전화번호
     *                       recvPost:    수신자 우편번호
     *                       recvAddr:    수신자 주소
     *                       }
     * @return array PG 응답 (resultCode '00' = 성공)
     *
     * @throws \Exception
     */
    public function registerEscrowDelivery(array $data): array
    {
        $type = 'Dlv';
        // audit:allow datetime-display-user-timezone reason: PG 통신값 — 시간대 사양 확인 후속(D7)
        $timestamp = date('YmdHis');
        $clientIp = request()->ip() ?? '127.0.0.1';

        // hash: SHA-512(key + type + timestamp + clientIp + mid + oid + tid + price)
        $plainText = $this->inapiKey.$type.$timestamp.$clientIp
            .$this->mid.$data['oid'].$data['tid'].$data['price'];
        $hashData = hash('sha512', $plainText);

        $payload = [
            'type' => $type,
            'mid' => $this->mid,
            'clientIp' => $clientIp,
            'timestamp' => $timestamp,
            'tid' => $data['tid'],
            'oid' => $data['oid'],
            'price' => (string) $data['price'],
            'report' => $data['report'] ?? 'I',
            'invoice' => $data['invoice'],
            'registName' => $data['registName'] ?? '',
            'exCode' => $data['exCode'],
            'exName' => $data['exName'],
            'charge' => $data['charge'] ?? 'SH',
            // 배송등록일은 PG 업무 날짜 — 한국 시간(D7)
            // audit:allow datetime-display-user-timezone reason: PG 업무 날짜(invoiceDay) — Asia/Seoul 고정(D7)
            'invoiceDay' => $data['invoiceDay'] ?? CarbonImmutable::now('Asia/Seoul')->format('Y-m-d H:i:s'),
            'sendName' => $data['sendName'] ?? '',
            'sendTel' => $data['sendTel'] ?? '',
            'sendPost' => $data['sendPost'] ?? '',
            'sendAddr1' => $data['sendAddr1'] ?? '',
            'recvName' => $data['recvName'] ?? '',
            'recvTel' => $data['recvTel'] ?? '',
            'recvPost' => $data['recvPost'] ?? '',
            'recvAddr' => $data['recvAddr'] ?? '',
            'hashData' => $hashData,
        ];

        $baseUrl = $this->isTest ? self::API_BASE_URL_TEST : self::API_BASE_URL_LIVE;
        $apiUrl = $baseUrl.'/api/v1/escrow';

        $response = Http::withHeaders([
            'Content-Type' => 'application/x-www-form-urlencoded; charset=utf-8',
        ])->asForm()->post($apiUrl, $payload);

        if ($response->failed()) {
            throw new KgInicisApiException('KG Inicis escrow delivery API error: HTTP '.$response->status());
        }

        // 응답: URL-encoded 문자열 또는 JSON 모두 처리
        $body = $response->body();
        $result = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            parse_str($body, $result);
        }

        return $result ?: [];
    }

    /**
     * 에스크로 구매거절확인 API 호출 (INIAPI v1 /api/v1/escrow, type=Dncf)
     *
     * 구매자가 구매거절 선택 후 판매자(관리자)가 거절을 확인하는 절차.
     * hash: SHA-512(key + type + timestamp + clientIp + mid + originalTid)
     *
     * @param  array  $data  { originalTid: string, dcnfName: string }
     * @return array PG 응답 (resultCode '00' = 성공)
     *
     * @throws \Exception
     */
    public function denyConfirmEscrow(array $data): array
    {
        $type = 'Dncf';
        // audit:allow datetime-display-user-timezone reason: PG 통신값 — 시간대 사양 확인 후속(D7)
        $timestamp = date('YmdHis');
        $clientIp = request()->ip() ?? '127.0.0.1';

        $plainText = $this->inapiKey.$type.$timestamp.$clientIp
            .$this->mid.$data['originalTid'];
        $hashData = hash('sha512', $plainText);

        $payload = [
            'type' => $type,
            'mid' => $this->mid,
            'clientIp' => $clientIp,
            'timestamp' => $timestamp,
            'originalTid' => $data['originalTid'],
            'dcnfName' => $data['dcnfName'] ?? __('sirsoft-pay_kginicis::messages.escrow.default_confirmer'),
            'hashData' => $hashData,
        ];

        $baseUrl = $this->isTest ? self::API_BASE_URL_TEST : self::API_BASE_URL_LIVE;

        $response = Http::withHeaders([
            'Content-Type' => 'application/x-www-form-urlencoded; charset=utf-8',
        ])->asForm()->post($baseUrl.'/api/v1/escrow', $payload);

        if ($response->failed()) {
            throw new KgInicisApiException('KG Inicis escrow deny confirm API error: HTTP '.$response->status());
        }

        $body = $response->body();
        $result = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            parse_str($body, $result);
        }

        return $result ?: [];
    }

    /**
     * 현금영수증 별도발행 API 호출 (INIAPI v2)
     *
     * 메뉴얼: https://manual.inicis.com/pay/etc-receipt.html
     *
     * @param  array  $data  {
     *                       issueType:   '0'=소득공제(소비자용), '1'=지출증빙(사업자용)
     *                       issueNumber: 휴대폰번호 / 주민번호 / 사업자번호 (평문 — 내부에서 AES-128-CBC 암호화)
     *                       price:       총 결제금액 (int)
     *                       supplyPrice: 공급가액 (int)
     *                       tax:         부가세 (int)
     *                       goodName:    상품명
     *                       buyerName:   구매자명
     *                       buyerEmail:  구매자 이메일
     *                       buyerTel:    구매자 전화번호
     *                       }
     * @return array PG 응답 (resultCode '00' = 성공)
     *
     * @throws \Exception
     */
    public function issueCashReceipt(array $data): array
    {
        $type = 'receipt';
        // audit:allow datetime-display-user-timezone reason: PG 통신값 — 시간대 사양 확인 후속(D7)
        $timestamp = date('YmdHis');
        $clientIp = request()->ip() ?? '127.0.0.1';

        $encIssueNumber = $this->encryptInapiField((string) $data['issueNumber']);

        $detail = [
            'price' => (string) $data['price'],
            'supplyPrice' => (string) $data['supplyPrice'],
            'tax' => (string) $data['tax'],
            'servicePrice' => '0',
            'issueType' => $data['issueType'],
            'issueNumber' => $encIssueNumber,
            'goodName' => $data['goodName'],
            'buyerName' => $data['buyerName'],
            'buyerEmail' => $data['buyerEmail'] ?? '',
            'buyerTel' => $data['buyerTel'] ?? '',
            'currency' => 'WON',
        ];

        $detailJson = str_replace('\\/', '/', json_encode($detail, JSON_UNESCAPED_UNICODE));
        $hashData = hash('sha512', $this->inapiKey.$this->mid.$type.$timestamp.$detailJson);

        $baseUrl = $this->isTest ? self::API_BASE_URL_TEST : self::API_BASE_URL_LIVE;
        $apiUrl = $baseUrl.'/v2/pg/receipt';

        $payload = [
            'mid' => $this->mid,
            'type' => $type,
            'timestamp' => $timestamp,
            'clientIp' => $clientIp,
            'data' => $detail,
            'hashData' => $hashData,
        ];

        $response = Http::withHeaders(['Content-Type' => 'application/json;charset=utf-8'])
            ->post($apiUrl, $payload);

        if ($response->failed()) {
            throw new KgInicisApiException('KG Inicis cash receipt API error: HTTP '.$response->status());
        }

        return $response->json() ?? [];
    }

    /**
     * 현금영수증 발행취소 API 호출 (INIAPI v2)
     *
     * 결제 취소와 같은 refund 엔드포인트를 쓰되, TID 자리에 **현금영수증 발급 TID** 를 넣는다.
     * 현금영수증 발행건이면 응답에 취소승인번호(cshrCancelNum)가 함께 내려온다.
     *
     * 부분취소는 지원하지 않는다 — 전체취소 후 잔액으로 재발행하는 것이 KG 규약이며,
     * 코어의 재발급 전략(전액취소 → 재발급)과 일치한다.
     *
     * 메뉴얼: https://manual.inicis.com/rtpay/cancel.html
     *
     * @param  string  $receiptTid  현금영수증 발급 TID
     * @param  string|null  $msg  취소 사유 (null 이면 화면 언어의 기본 문구)
     * @return array PG 응답 (resultCode '00' = 성공, cshrCancelNum = 현금영수증 취소승인번호)
     *
     * @throws \Exception API 호출 실패 시
     */
    public function cancelCashReceipt(string $receiptTid, ?string $msg = null): array
    {
        $msg ??= __('sirsoft-pay_kginicis::messages.cash_receipt.cancel_reason');
        $type = 'refund';
        // audit:allow datetime-display-user-timezone reason: PG 통신값 — 시간대 사양 확인 후속(D7)
        $timestamp = date('YmdHis');
        $clientIp = request()->ip() ?? '127.0.0.1';

        $detail = [
            'tid' => $receiptTid,
            'msg' => $msg,
        ];

        $detailJson = str_replace('\\/', '/', json_encode($detail, JSON_UNESCAPED_UNICODE));
        $hashData = hash('sha512', $this->inapiKey.$this->mid.$type.$timestamp.$detailJson);

        $baseUrl = $this->isTest ? self::API_BASE_URL_TEST : self::API_BASE_URL_LIVE;
        $apiUrl = $baseUrl.'/v2/pg/'.$type;

        $payload = [
            'mid' => $this->mid,
            'type' => $type,
            'timestamp' => $timestamp,
            'clientIp' => $clientIp,
            'data' => $detail,
            'hashData' => $hashData,
        ];

        $response = Http::withHeaders(['Content-Type' => 'application/json;charset=utf-8'])
            ->post($apiUrl, $payload);

        if ($response->failed()) {
            throw new KgInicisApiException('KG Inicis cash receipt cancel API error: HTTP '.$response->status());
        }

        $result = $response->json() ?? [];

        if (($result['resultCode'] ?? '') !== '00') {
            Log::error('KG Inicis: cash receipt cancel failed', [
                'result_code' => $result['resultCode'] ?? 'UNKNOWN',
                'result_msg' => $result['resultMsg'] ?? '',
                'tid' => $receiptTid,
            ]);

            throw new KgInicisRejectedException(($result['resultMsg'] ?? '') !== '' ? $result['resultMsg'] : __('sirsoft-pay_kginicis::messages.cash_receipt.cancel_rejected'));
        }

        return $result;
    }

    /**
     * 운영 MID 입력값에 'SIR' 접두어를 붙여 운영 가맹점 ID 를 만듭니다. 이미 접두어가 있으면 그대로 둔다.
     *
     * @param  string  $suffix  설정에 입력된 운영 MID (접두어 포함 여부 무관)
     * @return string 'SIR' 접두어가 붙은 운영 MID (입력이 비면 빈 문자열)
     */
    private function buildLiveMid(string $suffix): string
    {
        if ($suffix === '') {
            return '';
        }

        return str_starts_with($suffix, self::LIVE_MID_PREFIX) ? $suffix : self::LIVE_MID_PREFIX.$suffix;
    }

    /**
     * 일본결제(CBT) 취소 요청 URL 을 반환합니다. (테스트/운영 분기)
     *
     * @return string CBT 취소 URL
     */
    private function getCbtRefundUrl(): string
    {
        return $this->isTest ? self::CBT_REFUND_URL_TEST : self::CBT_REFUND_URL_LIVE;
    }

    /**
     * CBT 취소 요청의 clientIp 로 보낼 서버 IP 를 구합니다.
     *
     * SERVER_ADDR → 호스트명 조회 → 요청 IP 순으로 유효한 IP 를 찾고, 모두 실패하면 127.0.0.1 을 쓴다.
     *
     * @return string 서버 IP 주소
     */
    private function resolveServerIp(): string
    {
        $serverIp = (string) (request()->server('SERVER_ADDR') ?? '');
        if (filter_var($serverIp, FILTER_VALIDATE_IP) !== false) {
            return $serverIp;
        }

        // 호스팅이 두 함수를 따로 차단할 수 있다 — 차단되면 호스트명 조회만 건너뛰고 요청 IP 로 넘어간다.
        if (ExecutionEnvironment::hasFunction('gethostname') && ExecutionEnvironment::hasFunction('gethostbyname')) {
            $hostIp = gethostbyname((string) gethostname());
            if (filter_var($hostIp, FILTER_VALIDATE_IP) !== false) {
                return $hostIp;
            }
        }

        return request()->ip() ?? '127.0.0.1';
    }
}
