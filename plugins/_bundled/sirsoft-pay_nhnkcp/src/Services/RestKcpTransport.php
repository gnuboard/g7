<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNhnkcp\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Plugins\Sirsoft\PayNhnkcp\Exceptions\KcpRequestNotSentException;
use Plugins\Sirsoft\PayNhnkcp\Exceptions\KcpResultUnknownException;
use Plugins\Sirsoft\PayNhnkcp\Exceptions\NhnKcpApiException;
use Plugins\Sirsoft\PayNhnkcp\Support\KcpPayType;
use Plugins\Sirsoft\PayNhnkcp\Support\KcpText;
use Throwable;

/**
 * KCP REST API 통신 — 승인·취소류·모바일 거래등록.
 *
 * 주소는 상수로 고정하고 리다이렉트를 따르지 않는다. 요청 형식이 어긋나면 보내기 전에 거절하고
 * (KcpRequestNotSentException — 운영자에게 그대로 보이는 고정 안내), 보낸 뒤 결과를 단정할 수 없으면 KcpResultUnknownException 을 던진다.
 * 승인 성공 응답의 금액·거래번호 대조는 호출부가 한다 — 기존 방식과 같은 처리(금액 불일치 시 승인분 취소)를
 * 두 방식이 함께 타게 하기 위해서다. 변경(취소·부분취소·에스크로) 성공 응답은 요청과 맞지 않으면 여기서 결과 불명으로 막는다.
 * 응답은 기존 방식과 같은 `array<string, string>` 모양으로 돌려준다.
 */
class RestKcpTransport
{
    private const APPROVE_URL_TEST = 'https://stg-spl.kcp.co.kr/gw/enc/v1/payment';

    private const APPROVE_URL_LIVE = 'https://spl.kcp.co.kr/gw/enc/v1/payment';

    private const MODIFY_URL_TEST = 'https://stg-spl.kcp.co.kr/gw/mod/v1/cancel';

    private const MODIFY_URL_LIVE = 'https://spl.kcp.co.kr/gw/mod/v1/cancel';

    private const REGISTER_URL_TEST = 'https://testsmpay.kcp.co.kr/trade/register.do';

    private const REGISTER_URL_LIVE = 'https://smpay.kcp.co.kr/trade/register.do';

    /** 모바일 결제창 주소로 허용하는 접두사 — 거래등록 응답 PayUrl 은 이 호스트여야 한다. */
    private const PAY_URL_PREFIX_TEST = 'https://testsmpay.kcp.co.kr/';

    private const PAY_URL_PREFIX_LIVE = 'https://smpay.kcp.co.kr/';

    /** 변경 요청에서 허용하는 유형 — 전체취소·부분취소·에스크로 배송 시작·즉시취소·정산보류·취소 */
    private const MODIFY_TYPES = ['STSC', 'STPC', 'STE1', 'STE2', 'STE3', 'STE4', 'STE5'];

    /** KCP 가 요청 값에서 허용하지 않는 문자 (쉼표·&·;·줄바꿈·역슬래시·|·따옴표·부등호) */
    private const FORBIDDEN_CHARS = KcpText::FORBIDDEN_CHARS;

    private const CONNECT_TIMEOUT_SECONDS = 10;

    private const TIMEOUT_SECONDS = 45;

    /** 요청 한 번이 기다릴 수 있는 최대 시간 — 연결 + 응답 */
    public const MAX_REQUEST_SECONDS = self::CONNECT_TIMEOUT_SECONDS + self::TIMEOUT_SECONDS;

    /**
     * KCP 요청을 감싸는 잠금의 유지 시간 — 요청 두 번(승인 뒤 자동취소)과 앞뒤 DB 처리를 덮는다.
     *
     * 요청 대기보다 짧으면 응답을 기다리는 사이 잠금이 먼저 풀려 같은 결제의 환불·콜백이 동시에 진행된다.
     */
    public const LOCK_TTL_SECONDS = 2 * self::MAX_REQUEST_SECONDS + 10;

    private const MAX_RESPONSE_BYTES = 1048576;

    /**
     * 인증서·서명을 만들 인증 자료 서비스를 받는다.
     *
     * @param  KcpCredentialService  $credentials  인증 자료 서비스
     */
    public function __construct(
        private readonly KcpCredentialService $credentials,
    ) {}

    /**
     * 결제창 인증 결과로 승인을 요청한다.
     *
     * 개인키는 승인에 쓰이지 않지만, 승인 뒤 저장이 실패하면 자동취소에 서명이 필요하므로 요청 전에
     * 인증 자료 전체를 확인한다.
     *
     * @param  bool  $isTestMode  테스트 서버 여부
     * @param  string  $siteCd  사이트 코드
     * @param  string  $ordrNo  주문번호
     * @param  int  $ordrMony  서버가 산정한 청구액 (1 이상)
     * @param  string  $payType  KcpPayType 값
     * @param  string  $tranCd  결제창이 돌려준 요청 코드 (8자리)
     * @param  string  $encData  결제창 암호화 데이터
     * @param  string  $encInfo  결제창 암호화 정보
     * @return array<string, string> KCP 승인 응답 (res_cd·res_msg·tno·amount·pay_method·…)
     *
     * @throws KcpRequestNotSentException 요청 값이나 인증 자료가 쓸 수 없을 때 (요청을 보내지 않는다)
     * @throws KcpResultUnknownException 보낸 뒤 결과를 알 수 없을 때
     */
    public function approve(
        bool $isTestMode,
        string $siteCd,
        string $ordrNo,
        int $ordrMony,
        string $payType,
        string $tranCd,
        string $encData,
        string $encInfo,
    ): array {
        $this->assertSiteCd($siteCd);
        $this->assertOrderNumber($ordrNo);

        if ($ordrMony <= 0) {
            $this->reject('approve_amount');
        }

        if (preg_match('/\A[0-9]{8}\z/D', $tranCd) !== 1) {
            $this->reject('approve_tran_cd', 'tran_cd_missing');
        }

        if ($encData === '' || $encInfo === '') {
            $this->reject('approve_enc');
        }

        $this->credentials->assertUsable($isTestMode);

        $result = $this->post($isTestMode ? self::APPROVE_URL_TEST : self::APPROVE_URL_LIVE, 'approve', 'res_cd', [
            'site_cd' => $siteCd,
            'kcp_cert_info' => $this->credentials->certInfo($isTestMode),
            'enc_data' => $encData,
            'enc_info' => $encInfo,
            'tran_cd' => $tranCd,
            'ordr_mony' => (string) $ordrMony,
            'pay_type' => $payType,
            'ordr_no' => $ordrNo,
        ]);

        $responseMethod = $result['pay_method'] ?? '';

        if (in_array($result['res_cd'], ['0000', 'V000'], true) && ! KcpPayType::matchesResponse($payType, $responseMethod)) {
            // KCP 가 승인 단계에서 pay_type 을 인증 수단과 대조하므로 실제로는 드물다. 금액·거래번호 대조는 호출부 몫이다.
            Log::warning('KCP REST approval pay_method differs from requested pay_type', [
                'ordr_no' => $ordrNo,
                'pay_type' => $payType,
                'pay_method' => $responseMethod,
            ]);
        }

        return $result;
    }

    /**
     * 취소·부분취소·에스크로 배송 시작 같은 변경 요청을 서명해 보낸다.
     *
     * @param  bool  $isTestMode  테스트 서버 여부
     * @param  string  $siteCd  사이트 코드 (에스크로 배송 시작은 에스크로 사이트 코드)
     * @param  array<string, string>  $fields  요청 필드 — tno·mod_type 필수, 그 밖은 유형별 (mod_desc·mod_mny·rem_mny·tax_flag·deli_numb·…)
     * @return array<string, string> KCP 응답 (res_cd·res_msg·tno·mod_mny·rem_mny·mod_pcan_seq_no·…)
     *
     * @throws KcpRequestNotSentException 요청 값이나 인증 자료가 쓸 수 없을 때 (요청을 보내지 않는다)
     * @throws KcpResultUnknownException 보낸 뒤 결과를 알 수 없을 때
     */
    public function modify(bool $isTestMode, string $siteCd, array $fields): array
    {
        $this->assertSiteCd($siteCd);

        $tno = (string) ($fields['tno'] ?? '');
        $modType = (string) ($fields['mod_type'] ?? '');

        if (preg_match('/\A[0-9]{14}\z/D', $tno) !== 1) {
            $this->reject('modify_tno');
        }

        if (! in_array($modType, self::MODIFY_TYPES, true)) {
            $this->reject('modify_type');
        }

        if ($modType === 'STPC') {
            $this->assertPartialAmounts($fields);
        }

        foreach (['mod_desc', 'deli_numb', 'deli_corp'] as $textField) {
            if (isset($fields[$textField])) {
                $fields[$textField] = $this->cleanText((string) $fields[$textField], 100);
            }
        }

        $body = array_merge(array_map('strval', $fields), [
            'site_cd' => $siteCd,
            'kcp_cert_info' => $this->credentials->certInfo($isTestMode),
            'kcp_sign_data' => $this->credentials->sign($isTestMode, $siteCd, $tno, $modType),
            // 가상계좌 사용중지 예시·에스크로 상태변경(필수)에 있는 요청 IP — 일반 취소는 받기만 하고 쓰지 않는다
            'mod_ip' => $this->requestIp(),
        ]);

        $result = $this->post($isTestMode ? self::MODIFY_URL_TEST : self::MODIFY_URL_LIVE, 'modify', 'res_cd', $body);

        if ($result['res_cd'] === '0000') {
            $this->assertModifyResponse($fields, $result);
        }

        return $result;
    }

    /**
     * 변경 성공 응답이 요청과 맞는지 확인한다 — 맞지 않으면 성공으로 넘기지 않고 결과 불명으로 알린다.
     *
     * 취소(STSC·STPC) 응답은 KCP 「거래취소 API 전문」대로 거래번호를 늘 싣고, 부분취소는 취소액과
     * 취소 후 남은 금액을 싣는다. 에스크로 상태변경은 응답 규격에 거래번호가 정해져 있지 않아 올 때만 대조한다.
     *
     * @param  array<string, string>  $fields  보낸 요청 필드
     * @param  array<string, string>  $result  KCP 성공 응답
     * @return void 반환값 없음
     *
     * @throws KcpResultUnknownException 응답이 요청과 맞지 않을 때
     */
    private function assertModifyResponse(array $fields, array $result): void
    {
        $modType = (string) $fields['mod_type'];
        $isCancel = in_array($modType, ['STSC', 'STPC'], true);

        $matches = ($isCancel || isset($result['tno']))
            ? ($result['tno'] ?? null) === (string) $fields['tno']
            : true;

        if ($matches && $modType === 'STPC') {
            $matches = ($result['mod_mny'] ?? null) === (string) $fields['mod_mny']
                && ($result['rem_mny'] ?? null) === (string) ((int) $fields['rem_mny'] - (int) $fields['mod_mny']);
        }

        if (! $matches) {
            $this->logUnknown('modify', 'response_mismatch');

            throw new KcpResultUnknownException(__('sirsoft-pay_nhnkcp::messages.errors.rest.result_unknown'));
        }
    }

    /**
     * 상태변경 요청 IP — 지금 요청의 IPv4, 요청 문맥이 없거나 IPv6 면 127.0.0.1 (KCP 필드는 15자).
     *
     * @return string 요청 IP
     */
    private function requestIp(): string
    {
        $ip = app()->bound('request') ? (string) request()->ip() : '';

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? $ip : '127.0.0.1';
    }

    /**
     * 모바일 결제창 호출에 쓸 거래를 등록하고 승인키·결제창 주소를 받는다.
     *
     * @param  bool  $isTestMode  테스트 서버 여부
     * @param  string  $siteCd  사이트 코드
     * @param  string  $ordrIdxx  주문번호
     * @param  string  $goodName  상품명
     * @param  int  $goodMny  결제 금액
     * @param  string  $payMethod  모바일 결제수단 코드 (CARD·BANK·MOBX·VCNT)
     * @param  string  $retUrl  결제창 인증 결과를 받을 주소
     * @param  string  $userAgent  구매자 브라우저 User-Agent
     * @param  bool  $escrow  에스크로 여부
     * @return array<string, string> KCP 응답 (Code·Message·approvalKey·PayUrl·…) — Code 가 0000 이면 승인키·주소가 검증된 상태
     *
     * @throws KcpRequestNotSentException 요청 값이 쓸 수 없을 때 (요청을 보내지 않는다)
     * @throws NhnKcpApiException 성공 응답의 승인키·주소가 어긋날 때
     * @throws KcpResultUnknownException 보낸 뒤 결과를 알 수 없을 때
     */
    public function registerMobileTrade(
        bool $isTestMode,
        string $siteCd,
        string $ordrIdxx,
        string $goodName,
        int $goodMny,
        string $payMethod,
        string $retUrl,
        string $userAgent,
        bool $escrow,
    ): array {
        $this->assertSiteCd($siteCd);
        $this->assertOrderNumber($ordrIdxx);

        if ($goodMny <= 0 || ! in_array($payMethod, ['CARD', 'BANK', 'MOBX', 'VCNT'], true)) {
            $this->reject('register_input');
        }

        $body = [
            'site_cd' => $siteCd,
            'ordr_idxx' => $ordrIdxx,
            'good_name' => KcpText::goodName($goodName),
            'good_mny' => (string) $goodMny,
            'pay_method' => $payMethod,
            'Ret_URL' => $retUrl,
            'user_agent' => $this->cleanText($userAgent, 512),
        ];

        if ($escrow) {
            $body['escw_used'] = 'Y';
        }

        $result = $this->post($isTestMode ? self::REGISTER_URL_TEST : self::REGISTER_URL_LIVE, 'register', 'Code', $body);

        if ($result['Code'] === '0000') {
            $prefix = $isTestMode ? self::PAY_URL_PREFIX_TEST : self::PAY_URL_PREFIX_LIVE;
            $approvalKey = $result['approvalKey'] ?? '';
            $payUrl = $result['PayUrl'] ?? '';

            if ($approvalKey === '' || preg_match('/[\r\n,]/', $approvalKey) === 1
                || ! str_starts_with($payUrl, $prefix) || preg_match('/[\s,]/', $payUrl) === 1) {
                Log::error('KCP REST trade registration returned an unexpected approval key or pay URL');

                throw new NhnKcpApiException(__('sirsoft-pay_nhnkcp::messages.errors.rest.trade_registration_unexpected'));
            }
        }

        return $result;
    }

    /**
     * JSON 을 보내고 응답을 검사해 문자열 배열로 돌려준다.
     *
     * @param  string  $url  고정 주소 상수
     * @param  string  $operation  로그용 작업 이름
     * @param  string  $codeField  결과 코드 필드 이름 (res_cd 또는 Code)
     * @param  array<string, string>  $body  요청 본문
     * @return array<string, string> 스칼라 값만 문자열로 남긴 응답
     *
     * @throws KcpResultUnknownException 결과를 단정할 수 없을 때
     */
    private function post(string $url, string $operation, string $codeField, array $body): array
    {
        try {
            $response = Http::asJson()
                ->acceptJson()
                ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
                ->timeout(self::TIMEOUT_SECONDS)
                ->withoutRedirecting()
                ->withOptions(['verify' => true, 'curl' => [CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2]])
                ->post($url, $body);
        } catch (ConnectionException $e) {
            $this->logUnknown($operation, 'connection');

            throw new KcpResultUnknownException(__('sirsoft-pay_nhnkcp::messages.errors.rest.result_unknown'), 0, $e);
        } catch (Throwable $e) {
            $this->logUnknown($operation, 'transport');

            throw new KcpResultUnknownException(__('sirsoft-pay_nhnkcp::messages.errors.rest.result_unknown'), 0, $e);
        }

        $raw = $response->body();

        if ($response->status() !== 200 || strlen($raw) > self::MAX_RESPONSE_BYTES) {
            $this->logUnknown($operation, 'http_'.$response->status());

            throw new KcpResultUnknownException(__('sirsoft-pay_nhnkcp::messages.errors.rest.result_unknown'));
        }

        $decoded = json_decode($raw, true);
        $code = is_array($decoded) ? ($decoded[$codeField] ?? null) : null;

        if (! is_string($code) || preg_match('/\A[A-Z0-9]{4}\z/D', $code) !== 1) {
            $this->logUnknown($operation, 'invalid_body');

            throw new KcpResultUnknownException(__('sirsoft-pay_nhnkcp::messages.errors.rest.result_unknown'));
        }

        $result = [];

        foreach ($decoded as $key => $value) {
            if (is_string($key) && (is_scalar($value) || $value === null)) {
                $result[$key] = (string) $value;
            }
        }

        return $result;
    }

    /**
     * 보내기 전에 요청을 거절한다 — 원인 분류는 로그에만 남기고, 관리자 화면에 그대로 보이는 메시지는 번역 문구다.
     *
     * @param  string  $reason  로그용 원인 분류 (요청 값·인증 자료는 담지 않는다)
     * @param  string  $messageKey  `messages.errors.rest.*` 키
     * @return never 반환하지 않는다
     *
     * @throws KcpRequestNotSentException 언제나
     */
    private function reject(string $reason, string $messageKey = 'request_invalid'): never
    {
        Log::warning('KCP REST request rejected before send', ['reason' => $reason]);

        throw new KcpRequestNotSentException(__('sirsoft-pay_nhnkcp::messages.errors.rest.'.$messageKey));
    }

    /**
     * 결과 불명을 로그에 남긴다 — 요청·응답 본문과 인증 자료는 남기지 않는다.
     *
     * @param  string  $operation  작업 이름
     * @param  string  $reason  원인 분류
     * @return void 반환값 없음
     */
    private function logUnknown(string $operation, string $reason): void
    {
        Log::error('KCP REST result unknown — reconcile in the KCP admin before retrying', [
            'operation' => $operation,
            'reason' => $reason,
        ]);
    }

    /**
     * 부분취소 금액(취소액·취소 가능액·복합과세 합)을 확인한다.
     *
     * @param  array<string, string>  $fields  요청 필드
     * @return void 반환값 없음
     *
     * @throws KcpRequestNotSentException 금액이 형식에 맞지 않거나 맞지 않을 때
     */
    private function assertPartialAmounts(array $fields): void
    {
        foreach (['mod_mny', 'rem_mny'] as $field) {
            if (preg_match('/\A[1-9][0-9]{0,11}\z/D', (string) ($fields[$field] ?? '')) !== 1) {
                $this->reject('partial_amount', 'partial_amount_invalid');
            }
        }

        if ((int) $fields['mod_mny'] > (int) $fields['rem_mny']) {
            $this->reject('partial_exceeds', 'partial_amount_invalid');
        }

        if (($fields['tax_flag'] ?? '') === 'TG03') {
            $sum = 0;

            foreach (['mod_tax_mny', 'mod_vat_mny', 'mod_free_mny'] as $field) {
                if (preg_match('/\A[0-9]{1,12}\z/D', (string) ($fields[$field] ?? '')) !== 1) {
                    $this->reject('partial_tax_amount', 'partial_amount_invalid');
                }

                $sum += (int) $fields[$field];
            }

            if ($sum !== (int) $fields['mod_mny']) {
                $this->reject('partial_tax_sum', 'partial_amount_invalid');
            }
        }
    }

    /**
     * 사이트 코드 형식(영문 대문자·숫자 5자리)을 확인한다.
     *
     * @param  string  $siteCd  사이트 코드
     * @return void 반환값 없음
     *
     * @throws KcpRequestNotSentException 형식이 어긋날 때
     */
    private function assertSiteCd(string $siteCd): void
    {
        if (preg_match('/\A[A-Z0-9]{5}\z/D', $siteCd) !== 1) {
            $this->reject('site_cd');
        }
    }

    /**
     * 주문번호(1~50자, 제어문자·KCP 금지 문자 없음)를 확인한다.
     *
     * @param  string  $orderNumber  주문번호
     * @return void 반환값 없음
     *
     * @throws KcpRequestNotSentException 형식이 어긋날 때
     */
    private function assertOrderNumber(string $orderNumber): void
    {
        if ($orderNumber === '' || strlen($orderNumber) > 50 || preg_match('/[\x00-\x1F\x7F]/', $orderNumber) === 1
            || str_replace(self::FORBIDDEN_CHARS, '', $orderNumber) !== $orderNumber) {
            $this->reject('order_number');
        }
    }

    /**
     * 자유 문자열에서 KCP 금지 문자·제어문자를 빼고 바이트 수로 자른다 — 가이드는 길이를 바이트로 정한다.
     *
     * @param  string  $value  원문
     * @param  int  $maxBytes  최대 바이트
     * @return string 정리한 문자열
     */
    private function cleanText(string $value, int $maxBytes): string
    {
        return KcpText::clean($value, $maxBytes);
    }
}
