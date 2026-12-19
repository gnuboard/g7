<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNhnkcp\Services;

use App\Extension\HookManager;
use App\Services\PluginSettingsService;
use Illuminate\Support\Facades\Log;
use Plugins\Sirsoft\PayNhnkcp\Exceptions\KcpRequestNotSentException;
use Plugins\Sirsoft\PayNhnkcp\Exceptions\KcpResultUnknownException;
use Plugins\Sirsoft\PayNhnkcp\Exceptions\NhnKcpApiException;
use Plugins\Sirsoft\PayNhnkcp\Exceptions\NhnKcpRejectedException;
use Plugins\Sirsoft\PayNhnkcp\Support\KcpApiMode;
use Plugins\Sirsoft\PayNhnkcp\Support\KcpPayType;

class NhnKcpApiService
{
    private const PLUGIN_IDENTIFIER = 'sirsoft-pay_nhnkcp';

    private const PA_URL_TEST = 'testpaygw.kcp.co.kr';

    private const PA_URL_LIVE = 'paygw.kcp.co.kr';

    private const PA_PORT = '8090';

    private const TX_APPROVE = '00100000';

    private const TX_CANCEL = '00200000';

    private const JS_URL_TEST = 'https://testpay.kcp.co.kr/plugin/payplus_web.jsp';

    private const JS_URL_LIVE = 'https://pay.kcp.co.kr/plugin/payplus_web.jsp';

    private const LIVE_SITE_CD_PREFIX = 'SR';

    /**
     * KCP CLI log_level — '1' (오류만).
     *
     * '3' (verbose) 은 TX_ENDED 라인에 PG 응답 페이로드 전체(card_no 평문 등) 를
     * 기록하므로 PCI DSS 위반 위험. LOG_DISABLED_PATH 와 함께 이중 안전장치.
     */
    private const LOG_LEVEL = '1';

    /**
     * KCP CLI log_path — 의도적으로 존재하지 않는 경로.
     *
     * gnuboard5 의 settle_kcp.inc.php 가 검증된 패턴 (`$g_conf_log_dir = '/home100/kcp'`).
     * CLI 가 디렉토리 생성을 시도하지만 실패하므로 로그 작성 단계가 silent skip 된다.
     * 결과:
     *  - bin/log/YYYYMM/*.log 자체가 생성되지 않음
     *  - 카드번호 / 사업자번호 등 결제 메타가 디스크에 잔존하지 않음 (PCI DSS 3.4)
     *  - 비표준 배포(DocumentRoot=프로젝트 루트)에서 직접 다운로드 위험 자체가 부재
     *
     * 디버깅 필요 시 임시로 실제 경로를 지정해 활성화 가능하지만, 그 경우 결제
     * 메타 평문 잔존을 운영자가 책임져야 함 (PCI 운영자 동의 필요).
     */
    private const LOG_DISABLED_PATH = '/home100/kcp';

    private bool $isTest;

    private string $siteCd;

    private string $escrowSiteCd;

    /** 기존 방식 테스트 모드의 PAYCO 전용 site_cd(S6729) — 그 밖의 모드는 빈 문자열(일반 site_cd 와 같다) */
    private string $easyPaySiteCd = '';

    private string $siteKey;

    private string $binDir;

    /** KCP 서버 통신 방식 (KcpApiMode) — 선택한 방식 하나만 쓴다 */
    private string $apiMode;

    /**
     * 플러그인 설정을 읽어 현재 모드의 KCP 인증 정보와 CLI 바이너리 경로를 준비한다.
     *
     * @param  PluginSettingsService  $pluginSettingsService  플러그인 설정 서비스
     * @param  RestKcpTransport|null  $restTransport  REST 통신 (null 이면 REST 모드에서 처음 쓸 때 컨테이너에서 받는다)
     */
    public function __construct(
        private readonly PluginSettingsService $pluginSettingsService,
        private ?RestKcpTransport $restTransport = null,
    ) {
        $settings = $this->pluginSettingsService->get(self::PLUGIN_IDENTIFIER) ?? [];
        $this->applyCredentials($settings, (bool) ($settings['is_test_mode'] ?? true));
        $this->apiMode = KcpApiMode::fromSettings($settings);
        // PAYCO 결제창은 기존 방식 테스트 모드에서 전용 site_cd(S6729)로 열린다(KcpSoapService·결제창 설정과 같은 규칙).
        // REST 는 S6729 를 받지 않아 일반 site_cd 를 쓰고, 라이브는 일반 site_cd 와 같다.
        $this->easyPaySiteCd = $this->isTest && $this->apiMode === KcpApiMode::LEGACY
            ? trim((string) ($settings['easy_pay_test_site_cd'] ?? 'S6729'))
            : '';
        $this->binDir = dirname(__DIR__, 2).'/bin';
    }

    /**
     * 현재 KCP 서버 통신 방식을 반환한다.
     *
     * @return string KcpApiMode::LEGACY 또는 KcpApiMode::REST
     */
    public function getApiMode(): string
    {
        return $this->apiMode;
    }

    /**
     * 활성 site_cd 반환 (테스트/라이브 자동 분기)
     *
     * @return string KCP site_cd
     */
    public function getSiteCd(): string
    {
        return $this->siteCd;
    }

    /**
     * 결제창이 인증한 site_cd 로 승인에 쓸 site_cd 를 고른다.
     *
     * 에스크로 결제창은 에스크로 site_cd(테스트 T0007)로 열린다. 그 인증값을 일반 site_cd 로 승인하면 KCP 가
     * 「[8014] 에스크로 거래 불가 가맹점」으로 거절한다. 기존 방식 테스트 모드의 PAYCO 결제창도 전용 site_cd(S6729)로
     * 열리므로 승인도 그 값이어야 한다. 결제창 site_cd 는 브라우저가 보낸 값이므로 설정이 정한 에스크로·PAYCO
     * site_cd 와 같을 때만 따르고, 그 밖에는 일반 site_cd 를 쓴다 — 요청 값으로 다른 상점 코드를 고를 수 없다.
     *
     * @param  string  $windowSiteCd  결제창 콜백의 site_cd (없으면 빈 문자열)
     * @return string 승인에 쓸 site_cd
     */
    public function resolveApprovalSiteCd(string $windowSiteCd): string
    {
        $windowSiteCd = trim($windowSiteCd);

        if ($windowSiteCd === '') {
            return $this->siteCd;
        }

        foreach ([$this->escrowSiteCd, $this->easyPaySiteCd] as $allowedSiteCd) {
            if ($allowedSiteCd !== '' && hash_equals($allowedSiteCd, $windowSiteCd)) {
                return $allowedSiteCd;
            }
        }

        return $this->siteCd;
    }

    /**
     * 현재 서비스 인스턴스가 테스트 모드인지 반환한다.
     *
     * @return bool 테스트 모드 여부
     */
    public function isTestMode(): bool
    {
        return $this->isTest;
    }

    /**
     * 결제 당시 저장된 KCP 상점 코드/모드를 환불·조회 호출 전에 복원한다.
     *
     * 사이트 키는 DB 결제 메타에 저장하지 않고 현재 플러그인 설정의 해당 모드 키를 사용한다.
     *
     * @param  bool  $isTestMode  결제 당시 테스트 모드 여부
     * @param  string  $siteCd  결제 당시 KCP site_cd
     * @return void
     */
    public function useStoredCredentials(bool $isTestMode, string $siteCd): void
    {
        $settings = $this->pluginSettingsService->get(self::PLUGIN_IDENTIFIER) ?? [];
        $this->applyCredentials($settings, $isTestMode, $siteCd);
    }

    /**
     * Standard Pay JS SDK URL 반환 (테스트/라이브 자동 분기)
     *
     * @return string SDK URL
     */
    public function getJsUrl(): string
    {
        return $this->isTest ? self::JS_URL_TEST : self::JS_URL_LIVE;
    }

    /**
     * KCP 결제 승인
     *
     * Standard Pay 결제창 완료 후 받은 enc_data / enc_info 로 서버 승인을 요청한다. 통신 방식은
     * 설정(`api_mode`)을 따른다 — 기존 방식은 KCP CLI, REST 는 승인 API. 응답 res_cd = '0000' 이면 성공.
     *
     * 승인 요청에는 서버가 산정한 청구액을 주문 데이터 `ordr_mony` 로 싣는다. KCP 는 결제창에서
     * 인증된 금액과 이 값이 다르면 승인을 거절한다(KCP 공식 연동 예제의 결제금액 유효성 검증).
     * 결제창 금액은 브라우저에서 바뀔 수 있으므로 이 값은 반드시 주문·청구 저장값에서 가져온다.
     *
     * @param  string  $encData  KCP 암호화 결제 데이터
     * @param  string  $encInfo  KCP 암호화 결제 정보
     * @param  string  $ordrIdxx  주문번호
     * @param  string  $custIp  고객 IP
     * @param  int  $ordrMony  서버가 산정한 청구액 (KRW 원 단위, 1 이상)
     * @param  string  $tranCd  결제창이 돌려준 요청 코드 (REST 필수, 기존 방식은 쓰지 않음)
     * @param  string  $paymentMethodId  주문·클레임에 저장된 결제수단 식별자 (REST 의 pay_type 근거, 기존 방식은 쓰지 않음)
     * @param  string  $windowSiteCd  결제창 콜백의 site_cd — 에스크로 결제창이면 에스크로 site_cd 로 승인한다 ({@see resolveApprovalSiteCd()})
     * @return array 파싱된 KCP 응답 (res_cd, res_msg, tno, amount, app_no, card_no, quota 등)
     *
     * @throws NhnKcpApiException 청구액이 1 미만이거나 요청 값이 안전하지 않을 때 (KCP 미호출)
     * @throws KcpResultUnknownException REST 요청 뒤 결과를 알 수 없을 때
     */
    public function approvePayment(
        string $encData,
        string $encInfo,
        string $ordrIdxx,
        string $custIp,
        int $ordrMony,
        string $tranCd = '',
        string $paymentMethodId = '',
        string $windowSiteCd = '',
    ): array {
        // 청구액을 모르는 승인은 KCP 서버 측 금액 대조가 빠진 승인이므로 KCP 를 부르기 전에 거절한다.
        if ($ordrMony <= 0) {
            throw new NhnKcpApiException('KCP approval requires a positive order amount (ordr_mony).');
        }

        $approvalSiteCd = $this->resolveApprovalSiteCd($windowSiteCd);

        if ($this->apiMode === KcpApiMode::REST) {
            return $this->rest()->approve(
                isTestMode: $this->isTest,
                siteCd: $approvalSiteCd,
                ordrNo: $ordrIdxx,
                ordrMony: $ordrMony,
                payType: KcpPayType::fromPaymentMethodId($paymentMethodId),
                tranCd: $tranCd,
                encData: $encData,
                encInfo: $encInfo,
            );
        }

        return $this->executeCli(
            txCd: self::TX_APPROVE,
            ordrIdxx: $ordrIdxx,
            encData: $encData,
            encInfo: $encInfo,
            custIp: $custIp,
            siteCdOverride: $approvalSiteCd,
            ordrData: $this->buildKcpFieldData(['ordr_mony' => (string) $ordrMony]),
        );
    }

    /**
     * KCP 결제 취소 — 기존 방식은 CLI(RN07·STSC), REST 는 서명한 취소 API(STPC·STSC)
     *
     * @param  string  $tno  KCP 원거래 거래번호
     * @param  string  $ordrIdxx  주문번호
     * @param  int  $cancelAmt  취소 금액
     * @param  string  $cancelMsg  취소 사유
     * @param  bool  $isPartial  부분 취소 여부
     * @param  int  $totalAmt  현재 부분취소 가능 금액 (KCP rem_mny)
     * @param  array|null  $refundAccount  가상계좌 환불계좌 {bank_code, account_number, holder}
     * @param  array<string, string>  $taxFields  복합과세(TG03) 부분취소 금액 {tax_flag, mod_tax_mny, mod_vat_mny, mod_free_mny} — 부분취소에만 싣는다
     * @return array 파싱된 KCP 응답
     */
    public function cancelPayment(
        string $tno,
        string $ordrIdxx,
        int $cancelAmt,
        string $cancelMsg,
        bool $isPartial = false,
        int $totalAmt = 0,
        ?array $refundAccount = null,
        array $taxFields = [],
    ): array {
        $modType = $isPartial ? 'RN07' : 'STSC';

        $fields = [
            'tno' => $tno,
            'mod_type' => $modType,
            'mod_desc' => $cancelMsg,
        ];

        // 입금완료된 가상계좌는 **환불받을 계좌**가 없으면 KCP 가 취소를 거절한다(P5).
        // 전달하지 않던 시절에는 입금완료 vbank 주문의 취소가 통째로 막혀 있었고, 운영자는
        // PG 콘솔에서 손으로 처리해야 했다 — 그 환불은 우리 장부에 남지 않았다.
        if ($refundAccount !== null
            && filled($refundAccount['account_number'] ?? null)
            && filled($refundAccount['bank_code'] ?? null)) {
            $fields['bank_code'] = (string) $refundAccount['bank_code'];
            $fields['account'] = (string) $refundAccount['account_number'];
            $fields['depositor'] = (string) ($refundAccount['holder'] ?? '');
        }

        if ($isPartial && $totalAmt > 0) {
            // KCP rem_mny는 취소 후 잔액이 아니라 현재 부분취소 가능한 금액이다.
            // 첫 부분취소는 원거래금액, 이후에는 이전 부분취소 후 남은 잔액을 전달한다.
            $fields['rem_mny'] = (string) $totalAmt;
            $fields['mod_mny'] = (string) $cancelAmt;

            // 복합과세(TG03)로 승인한 결제는 부분취소에도 과세·부가세·비과세 취소 금액을 나눠 보낸다(P-D8, 합 = mod_mny).
            foreach (['tax_flag', 'mod_tax_mny', 'mod_vat_mny', 'mod_free_mny'] as $key) {
                if (isset($taxFields[$key])) {
                    $fields[$key] = (string) $taxFields[$key];
                }
            }
        }

        $isRest = $this->apiMode === KcpApiMode::REST;

        if ($isRest) {
            $fields = $this->toRestCancelFields($fields, $isPartial);
        } else {
            $modxData = $this->buildKcpFieldData($fields);
        }

        // 훅: 결제 취소 전 (본인인증 등 확장 지점)
        HookManager::doAction('sirsoft-pay_nhnkcp.payment.before_cancel', $tno, $ordrIdxx, $cancelAmt, $cancelMsg);

        $result = $isRest
            ? $this->rest()->modify($this->isTest, $this->siteCd, $fields)
            : $this->executeCli(
                txCd: self::TX_CANCEL,
                ordrIdxx: $ordrIdxx,
                encData: '',
                encInfo: '',
                custIp: '127.0.0.1',
                modxData: $modxData,
            );

        if (($result['res_cd'] ?? '') !== '0000') {
            // 두 통신 방식이 같이 쓰는 분기 — 로그만 보고도 어느 방식의 실패인지 가린다
            Log::error('KCP cancel failed', [
                'api_mode' => $this->apiMode,
                'res_cd' => $result['res_cd'] ?? '',
                'res_msg' => $result['res_msg'] ?? '',
                'tno' => $tno,
            ]);
            throw new NhnKcpRejectedException(($result['res_msg'] ?? '') !== '' ? $result['res_msg'] : __('sirsoft-pay_nhnkcp::messages.errors.cancel_rejected'));
        }

        // 훅: 결제 취소 완료 후 (외부 소비자 후처리 확장 지점)
        HookManager::doAction('sirsoft-pay_nhnkcp.payment.after_cancel', $tno, $result);

        return $result;
    }

    /**
     * KCP 에스크로 배송 등록 (mod_type=STE1) — 기존 방식은 CLI, REST 는 서명한 상태변경 API
     *
     * 에스크로 결제 후 상품을 발송할 때 KCP에 운송장번호를 등록합니다.
     * 에스크로 테스트 결제는 별도 설정값이 있으면 그 site_cd를, 없으면 일반 테스트 site_cd를 사용합니다.
     *
     * @param  string  $tno  KCP 에스크로 거래번호
     * @param  string  $ordrIdxx  주문번호
     * @param  string  $deliNumb  운송장번호
     * @param  string  $deliCorp  택배사코드 (KCP 코드: '04'=CJ대한통운, '05'=한진택배 등)
     * @return array 파싱된 KCP 응답
     *
     * @throws NhnKcpRejectedException KCP 가 거절 결과(res_cd != 0000)를 돌려줬을 때 — 메시지는 res_msg
     * @throws NhnKcpApiException CLI 를 실행하지 못했을 때 — 문구에 서버 경로가 담길 수 있어 화면에 싣지 않는다
     */
    public function registerEscrowDelivery(
        string $tno,
        string $ordrIdxx,
        string $deliNumb,
        string $deliCorp,
    ): array {
        $fields = [
            'tno' => $tno,
            'mod_type' => 'STE1',
            'deli_numb' => $deliNumb,
            'deli_corp' => $deliCorp,
        ];

        $result = $this->apiMode === KcpApiMode::REST
            ? $this->rest()->modify($this->isTest, $this->escrowSiteCd, $fields)
            : $this->executeCli(
                txCd: self::TX_CANCEL,
                ordrIdxx: $ordrIdxx,
                encData: '',
                encInfo: '',
                custIp: '127.0.0.1',
                modxData: $this->buildKcpFieldData($fields),
                siteCdOverride: $this->escrowSiteCd,
            );

        if (($result['res_cd'] ?? '') !== '0000') {
            Log::error('KCP escrow delivery register failed', [
                'api_mode' => $this->apiMode,
                'res_cd' => $result['res_cd'] ?? '',
                'res_msg' => $result['res_msg'] ?? '',
                'tno' => $tno,
            ]);
            throw new NhnKcpRejectedException(($result['res_msg'] ?? '') !== '' ? $result['res_msg'] : __('sirsoft-pay_nhnkcp::messages.errors.escrow_delivery_rejected'));
        }

        return $result;
    }

    /**
     * KCP 에스크로 거래를 취소한다 — 배송 시작 전은 즉시취소(STE2), 배송 시작 뒤는 정산보류(STE3) 뒤 취소(STE4).
     *
     * KCP 「에스크로 상태변경」: 에스크로 거래는 일반 취소(STSC)가 아니라 상태변경으로 취소한다. 배송 중인 거래는 정산보류와
     * 함께 취소한다. 다시 시도할 때 이미 정산보류된 거래는 STE3 를 거절할 수 있어, STE3 거절은 기록만 하고 STE4 결과로 판정한다.
     * 에스크로는 부분취소 금액 필드가 없어 전액 취소만 한다(부분취소는 `supportsPartialCancel` 이 막는다).
     *
     * @param  string  $tno  KCP 에스크로 거래번호
     * @param  string  $ordrIdxx  주문번호(또는 결제번호)
     * @param  string  $cancelMsg  취소 사유
     * @param  bool  $deliveryStarted  배송 시작(STE1)을 등록했는지
     * @return array 파싱된 KCP 응답 (마지막 상태변경)
     *
     * @throws NhnKcpRejectedException KCP 가 거절 결과(res_cd != 0000)를 돌려줬을 때 — 메시지는 res_msg
     * @throws NhnKcpApiException CLI 를 실행하지 못했을 때
     */
    public function cancelEscrow(string $tno, string $ordrIdxx, string $cancelMsg, bool $deliveryStarted): array
    {
        HookManager::doAction('sirsoft-pay_nhnkcp.payment.before_cancel', $tno, $ordrIdxx, 0, $cancelMsg);

        if ($deliveryStarted) {
            $hold = $this->modifyEscrow($ordrIdxx, ['tno' => $tno, 'mod_type' => 'STE3']);
            if (($hold['res_cd'] ?? '') !== '0000') {
                Log::warning('KCP escrow settlement hold rejected — trying cancel', [
                    'api_mode' => $this->apiMode,
                    'res_cd' => $hold['res_cd'] ?? '',
                    'res_msg' => $hold['res_msg'] ?? '',
                    'tno' => $tno,
                ]);
            }
        }

        $modType = $deliveryStarted ? 'STE4' : 'STE2';
        $result = $this->modifyEscrow($ordrIdxx, ['tno' => $tno, 'mod_type' => $modType, 'mod_desc' => $cancelMsg]);

        if (($result['res_cd'] ?? '') !== '0000') {
            Log::error('KCP escrow cancel failed', [
                'api_mode' => $this->apiMode,
                'mod_type' => $modType,
                'res_cd' => $result['res_cd'] ?? '',
                'res_msg' => $result['res_msg'] ?? '',
                'tno' => $tno,
            ]);
            throw new NhnKcpRejectedException(($result['res_msg'] ?? '') !== '' ? $result['res_msg'] : __('sirsoft-pay_nhnkcp::messages.errors.cancel_rejected'));
        }

        HookManager::doAction('sirsoft-pay_nhnkcp.payment.after_cancel', $tno, $result);

        return $result;
    }

    /**
     * 입금 전 에스크로 가상계좌를 닫는다 — 에스크로 발급계좌해지(STE5).
     *
     * KCP 「에스크로 상태변경」: 발급된 가상계좌를 사용 중지할 때 STE5 를 쓴다(입금이 끝난 계좌는 바꿀 수 없다). 에스크로 거래에
     * 일반 전체취소(STSC)를 보내면 KCP 가 「에스크로 취소 불가(유효하지 않은 취소 요청)」로 거절한다(2026-12-19 실측).
     * 거래의 상점 코드(복원한 승인 상점)로 보낸다.
     *
     * @param  string  $tno  KCP 에스크로 거래번호
     * @param  string  $ordrIdxx  주문번호
     * @param  string  $reason  해지 사유
     * @return array 파싱된 KCP 응답
     *
     * @throws NhnKcpRejectedException KCP 가 거절 결과(res_cd != 0000)를 돌려줬을 때 — 메시지는 res_msg
     * @throws NhnKcpApiException CLI 를 실행하지 못했을 때
     */
    public function closeEscrowAccount(string $tno, string $ordrIdxx, string $reason): array
    {
        $result = $this->modifyEscrow($ordrIdxx, ['tno' => $tno, 'mod_type' => 'STE5', 'mod_desc' => $reason]);

        if (($result['res_cd'] ?? '') !== '0000') {
            Log::error('KCP escrow account close failed', [
                'api_mode' => $this->apiMode,
                'res_cd' => $result['res_cd'] ?? '',
                'res_msg' => $result['res_msg'] ?? '',
                'tno' => $tno,
            ]);
            throw new NhnKcpRejectedException(($result['res_msg'] ?? '') !== '' ? $result['res_msg'] : __('sirsoft-pay_nhnkcp::messages.errors.cancel_rejected'));
        }

        return $result;
    }

    /**
     * 에스크로 상태변경 한 건을 지금 연동 방식으로 보낸다. 거래의 상점 코드(복원한 승인 상점)로 보낸다.
     *
     * @param  string  $ordrIdxx  주문번호
     * @param  array<string, string>  $fields  상태변경 필드 (tno·mod_type 필수)
     * @return array 파싱된 KCP 응답
     */
    private function modifyEscrow(string $ordrIdxx, array $fields): array
    {
        return $this->apiMode === KcpApiMode::REST
            ? $this->rest()->modify($this->isTest, $this->siteCd, $fields)
            : $this->executeCli(
                txCd: self::TX_CANCEL,
                ordrIdxx: $ordrIdxx,
                encData: '',
                encInfo: '',
                custIp: '127.0.0.1',
                modxData: $this->buildKcpFieldData($fields),
            );
    }

    /**
     * 운영체제에 맞는 KCP CLI 를 실행하고 응답 문자열을 키-값 배열로 파싱한다.
     *
     * 응답이 비면 연동 모듈 호출 오류(9502)로 채우고, CP949 출력은 UTF-8 로 변환한다.
     *
     * @param  string  $txCd  거래 구분 코드 (승인·취소)
     * @param  string  $ordrIdxx  주문번호
     * @param  string  $encData  결제창 암호화 데이터
     * @param  string  $encInfo  결제창 암호화 정보
     * @param  string  $custIp  구매자 IP
     * @param  string  $modxData  변경 요청 필드 묶음 (취소·배송 등록용, 없으면 빈 문자열)
     * @param  string  $siteCdOverride  현재 설정 대신 쓸 site_cd (빈 문자열이면 현재 설정)
     * @param  string  $ordrData  주문 필드 묶음 (승인 요청의 청구액, 없으면 빈 문자열)
     * @return array<string, mixed> 파싱된 KCP 응답
     *
     * @throws NhnKcpApiException 인수에 위험 문자가 있거나 CLI 바이너리를 실행할 수 없을 때
     */
    private function executeCli(
        string $txCd,
        string $ordrIdxx,
        string $encData,
        string $encInfo,
        string $custIp,
        string $modxData = '',
        string $siteCdOverride = '',
        string $ordrData = '',
    ): array {
        $paUrl = $this->isTest ? self::PA_URL_TEST : self::PA_URL_LIVE;
        $siteCd = $siteCdOverride !== '' ? $siteCdOverride : $this->siteCd;

        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            $resData = $this->executeCliWindows($txCd, $ordrIdxx, $encData, $encInfo, $custIp, $paUrl, $modxData, $siteCd, $ordrData);
        } else {
            $resData = $this->executeCliLinux($txCd, $ordrIdxx, $encData, $encInfo, $custIp, $paUrl, $modxData, $siteCd, $ordrData);
        }

        if ($resData === '') {
            $resData = 'res_cd=9502'.chr(31).'res_msg=연동 모듈 호출 오류';
        }

        // KCP Windows CLI는 CP949(EUC-KR)로 한글을 출력 — MySQL UTF-8 저장을 위해 변환
        if (! mb_check_encoding($resData, 'UTF-8')) {
            $converted = mb_convert_encoding($resData, 'UTF-8', 'CP949');
            if ($converted !== false) {
                $resData = $converted;
            }
        }

        parse_str(str_replace(chr(31), '&', $resData), $result);

        Log::debug('KCP CLI response parsed', [
            'tx_cd' => $txCd,
            'ordr_idxx' => $ordrIdxx,
            'res_cd' => $result['res_cd'] ?? null,
        ]);

        return $result;
    }

    /**
     * Windows 용 KCP CLI 를 실행하고 응답 라인 하나를 돌려준다.
     *
     * 각 인수를 위험 문자 검사로 거른 뒤 escapeshellarg 로 감싸 실행하며,
     * 코드페이지 안내처럼 res_cd 가 없는 출력 라인은 버린다.
     *
     * @param  string  $txCd  거래 구분 코드 (승인·취소)
     * @param  string  $ordrIdxx  주문번호
     * @param  string  $encData  결제창 암호화 데이터
     * @param  string  $encInfo  결제창 암호화 정보
     * @param  string  $custIp  구매자 IP
     * @param  string  $paUrl  결제 승인 게이트웨이 주소 (모드별 상수)
     * @param  string  $modxData  변경 요청 필드 묶음 (없으면 빈 문자열)
     * @param  string  $siteCd  사용할 site_cd (빈 문자열이면 현재 설정)
     * @param  string  $ordrData  주문 필드 묶음 (없으면 빈 문자열)
     * @return string KCP 응답 라인 (응답이 없으면 빈 문자열)
     *
     * @throws NhnKcpApiException 인수에 위험 문자가 있거나 CLI 바이너리를 실행할 수 없을 때
     */
    private function executeCliWindows(
        string $txCd,
        string $ordrIdxx,
        string $encData,
        string $encInfo,
        string $custIp,
        string $paUrl,
        string $modxData,
        string $siteCd = '',
        string $ordrData = '',
    ): string {
        $siteCd = $siteCd !== '' ? $siteCd : $this->siteCd;
        $keyPath = str_replace('/', DIRECTORY_SEPARATOR, $this->binDir.'/pub.key');
        $binPath = str_replace('/', DIRECTORY_SEPARATOR, $this->binDir.'/pp_cli_exe.exe');

        // 실행 권한 자가 복구: plugin:update 후 _bundled 의 0664 권한이 활성 디렉토리에 그대로
        // 회귀해 9502 ("연동 모듈 호출 오류") 가 발생하던 회귀를 결제 hot path 에서 차단.
        // Windows 에서는 chmod 자체는 no-op 에 가깝지만, is_file 가드는 의미 있음.
        $this->ensureCliExecutable($binPath);
        // plan_data 는 KCP 연동 라이브러리와 같은 순서(payx → ordr → mod)로 이어 붙인다.
        // 승인 요청이면 ordr_data 에 청구액(ordr_mony)이 실린다.
        $planData = 'payx_data='
            .($ordrData !== '' ? 'ordr_data='.$ordrData : '')
            .($modxData !== '' ? 'mod_data='.$modxData : '');

        // Shell injection 방어: CLI args 의 각 값을 사전 검증 후 안전한 값만 사용.
        // 위험 문자(`"`, 제어문자, 개행) 가 포함되면 KCP CLI 인터페이스가 깨지고 cmd.exe
        // 인수 파싱이 조작될 수 있어 NhnKcpApiException 으로 즉시 거부.
        $this->assertSafeCliValue($siteCd, 'site_cd');
        $this->assertSafeCliValue($this->siteKey, 'site_key');
        $this->assertSafeCliValue($txCd, 'tx_cd');
        $this->assertSafeCliValue($paUrl, 'pa_url');
        $this->assertSafeCliValue($ordrIdxx, 'ordr_idxx');
        $this->assertSafeCliValue($encData, 'enc_data');
        $this->assertSafeCliValue($encInfo, 'enc_info');
        $this->assertSafeCliValue($custIp, 'cust_ip');
        $this->assertSafeCliValue($keyPath, 'key_path');
        $this->assertSafeCliValue($planData, 'plan_data', allowKcpFieldSeparator: true);

        $args = 'site_cd='.$siteCd.','
            .'site_key='.$this->siteKey.','
            .'tx_cd='.$txCd.','
            .'pa_url='.$paUrl.','
            .'pa_port='.self::PA_PORT.','
            .'ordr_idxx='.$ordrIdxx.','
            .'enc_data='.$encData.','
            .'enc_info='.$encInfo.','
            .'trace_no=,'
            .'cust_ip='.$custIp.','
            .'key_path='.$keyPath.','
            .'log_path='.self::LOG_DISABLED_PATH.','
            .'log_level='.self::LOG_LEVEL.','
            .'plan_data='.$planData;

        // escapeshellarg 로 binPath / args 각각을 안전하게 quoting (Windows 는 `"` 제거 + 큰따옴표 래핑).
        $command = escapeshellarg($binPath).' '.escapeshellarg($args);

        Log::debug('KCP CLI command prepared (Windows)', [
            'bin' => basename($binPath),
            'tx_cd' => $txCd,
            'ordr_idxx' => $ordrIdxx,
            'site_cd' => $siteCd,
        ]);

        exec($command, $output, $returnCode);

        Log::debug('KCP CLI exec result', [
            'return_code' => $returnCode,
            'output_count' => count($output),
        ]);

        // Windows 코드페이지 변경 메시지('Active code page: ...') 등 비-KCP 라인 제거
        $kcpLines = array_filter($output, static fn (string $line) => str_contains($line, 'res_cd='));

        if (empty($kcpLines)) {
            return '';
        }

        return (string) array_values($kcpLines)[0];
    }

    /**
     * Linux 용 KCP CLI 를 실행하고 응답 문자열을 돌려준다.
     *
     * PHP 정수 크기로 32비트·64비트 바이너리를 고르고, 각 인수를 위험 문자 검사로 거른 뒤
     * escapeshellarg 로 감싸 실행한다.
     *
     * @param  string  $txCd  거래 구분 코드 (승인·취소)
     * @param  string  $ordrIdxx  주문번호
     * @param  string  $encData  결제창 암호화 데이터
     * @param  string  $encInfo  결제창 암호화 정보
     * @param  string  $custIp  구매자 IP
     * @param  string  $paUrl  결제 승인 게이트웨이 주소 (모드별 상수)
     * @param  string  $modxData  변경 요청 필드 묶음 (없으면 빈 문자열)
     * @param  string  $siteCd  사용할 site_cd (빈 문자열이면 현재 설정)
     * @param  string  $ordrData  주문 필드 묶음 (없으면 빈 문자열)
     * @return string KCP 응답 문자열 (응답이 없으면 빈 문자열)
     *
     * @throws NhnKcpApiException 인수에 위험 문자가 있거나 CLI 바이너리를 실행할 수 없을 때
     */
    private function executeCliLinux(
        string $txCd,
        string $ordrIdxx,
        string $encData,
        string $encInfo,
        string $custIp,
        string $paUrl,
        string $modxData,
        string $siteCd = '',
        string $ordrData = '',
    ): string {
        $siteCd = $siteCd !== '' ? $siteCd : $this->siteCd;
        $binExe = PHP_INT_MAX === 2147483647
            ? $this->binDir.'/pp_cli'
            : $this->binDir.'/pp_cli_x64';

        // 실행 권한 자가 복구: plugin:update 후 _bundled 의 0664 권한이 활성 디렉토리에 그대로
        // 회귀해 exec() 가 빈 결과를 반환 → 9502 ("연동 모듈 호출 오류") 가 발생하던 회귀를
        // 결제 hot path 에서 차단. HealthCheckController 의 admin UI 진입 시점 복구와는 별개로
        // 사용자 결제 시점 안전망 역할.
        $this->ensureCliExecutable($binExe);

        $modxArg = $modxData !== '' ? 'mod_data='.$modxData : '';
        // 승인 요청의 청구액(ordr_mony). KCP 연동 라이브러리의 Linux 인수 형식(ordr_data=ordr_data=...)을 따른다.
        $ordrArg = $ordrData !== '' ? 'ordr_data='.$ordrData : '';

        // CLI args 사전 검증 — Linux 도 별도 sanitization 적용해 OS 간 동일한 가드.
        $this->assertSafeCliValue($siteCd, 'site_cd');
        $this->assertSafeCliValue($this->siteKey, 'site_key');
        $this->assertSafeCliValue($txCd, 'tx_cd');
        $this->assertSafeCliValue($paUrl, 'pa_url');
        $this->assertSafeCliValue($ordrIdxx, 'ordr_idxx');
        $this->assertSafeCliValue($encData, 'enc_data');
        $this->assertSafeCliValue($encInfo, 'enc_info');
        $this->assertSafeCliValue($custIp, 'cust_ip');
        $this->assertSafeCliValue($modxArg, 'modx_data', allowKcpFieldSeparator: true);
        $this->assertSafeCliValue($ordrArg, 'ordr_data', allowKcpFieldSeparator: true);

        $args = 'home='.$this->binDir.','
            .'site_cd='.$siteCd.','
            .'site_key='.$this->siteKey.','
            .'tx_cd='.$txCd.','
            .'pa_url='.$paUrl.','
            .'pa_port='.self::PA_PORT.','
            .'ordr_idxx='.$ordrIdxx.','
            .'enc_data='.$encData.','
            .'enc_info='.$encInfo.','
            .'trace_no=,'
            .'cust_ip='.$custIp.','
            .'ordr_data='.$ordrArg.','
            .'modx_data='.$modxArg.','
            .'log_path='.self::LOG_DISABLED_PATH.','
            .'log_level='.self::LOG_LEVEL.','
            .'opt=';

        $command = $binExe.' '.escapeshellarg('-h').' '.escapeshellarg($args);

        return (string) exec($command);
    }

    /**
     * KCP CLI 바이너리의 실행 권한 자가 복구.
     *
     * plugin:update 가 _bundled 의 0664 권한을 활성 디렉토리로 그대로 복사해
     * 실행 권한이 사라지면 exec() 가 빈 결과를 반환 → executeCli() 가 res_cd=9502
     * fallback 으로 떨어진다. 결제 진입 직전 호출하여 권한이 부족하면 chmod 0755
     * 로 복구, stat 캐시 무효화 후 재검증한다.
     *
     * 복구 실패 시 (PHP-FPM 이 파일 소유자가 아닌 sudo 환경 등) NhnKcpApiException
     * 으로 fail-fast — exec() 가 9502 로 끝나기 전에 운영자가 원인 (sudo chmod 필요)
     * 을 명확히 알 수 있다.
     *
     * @param  string  $binPath  KCP CLI 바이너리 절대 경로
     * @return void
     *
     * @throws NhnKcpApiException 바이너리 누락 또는 실행 권한 복구 실패 시
     */
    private function ensureCliExecutable(string $binPath): void
    {
        if (! is_file($binPath)) {
            throw new NhnKcpApiException(__('sirsoft-pay_nhnkcp::messages.errors.cli_binary_missing', [
                'path' => $binPath,
            ]));
        }

        clearstatcache(true, $binPath);
        if (is_executable($binPath)) {
            return;
        }

        $beforeMode = substr(sprintf('%o', fileperms($binPath)), -4);
        $chmodOk = @chmod($binPath, 0755);
        clearstatcache(true, $binPath);

        if ($chmodOk && is_executable($binPath)) {
            Log::info('KCP: CLI 바이너리 실행 권한 자가 복구', [
                'path' => $binPath,
                'before' => $beforeMode,
                'after' => '0755',
            ]);

            return;
        }

        Log::error('KCP: CLI 실행 권한 자가 복구 실패 — sudo chmod 필요', [
            'path' => $binPath,
            'mode' => $beforeMode,
            'owner' => fileowner($binPath),
            'php_uid' => function_exists('posix_geteuid') ? posix_geteuid() : null,
        ]);

        throw new NhnKcpApiException(
            __('sirsoft-pay_nhnkcp::messages.errors.cli_binary_not_executable', ['path' => $binPath])
        );
    }

    /**
     * CLI args 의 단일 값에 shell injection 위험 문자가 없는지 검증.
     *
     * 거부 대상:
     *  - 큰따옴표 (`"`) — Windows cmd.exe 의 args quoting 깨짐
     *  - 제어문자 (개행 / 캐리지리턴 / NUL / TAB) — argv 분리/명령 종료 위험
     *  - 백틱 (`` ` ``) — 일부 셸에서 명령 치환
     *
     * KCP CLI 의 정상 입력 (alphanumeric, base64, IP, URL, Windows path 등) 은
     * 모두 통과하며, 비정상 페이로드만 차단한다.
     *
     * @param  string  $value  검증할 값
     * @param  string  $key  필드 이름 (예외 메시지용)
     * @param  bool  $allowKcpFieldSeparator  조립된 필드 묶음이라 KCP 필드 구분자(chr(31))를 허용할지 여부
     * @return void 반환값 없음
     *
     * @throws NhnKcpApiException 위험 문자 발견 시
     */
    private function assertSafeCliValue(string $value, string $key, bool $allowKcpFieldSeparator = false): void
    {
        // 큰따옴표 / 백틱 — 명시적 위험
        if (preg_match('/["`]/', $value) === 1) {
            throw new NhnKcpApiException(
                "KCP CLI rejected unsafe value for {$key} (contains quote/backtick)."
            );
        }

        // 제어문자 (NUL / LF / CR / TAB 등 0x00-0x1F + 0x7F).
        // KCP CLI mod_data 자체에는 필드 구분자 chr(31)가 필요하므로 내부에서
        // buildKcpFieldData()로 개별 값 검증을 마친 조립 문자열에 한해 chr(31)만 허용한다.
        $controlPattern = $allowKcpFieldSeparator ? '/[\x00-\x1E\x7F]/' : '/[\x00-\x1F\x7F]/';
        if (preg_match($controlPattern, $value) === 1) {
            throw new NhnKcpApiException(
                "KCP CLI rejected unsafe value for {$key} (contains control character)."
            );
        }
    }

    /**
     * KCP CLI 필드 묶음(mod_data · ordr_data) 문자열을 안전하게 조립한다.
     *
     * 개별 value 에 KCP 필드 구분자(chr(31))나 쉘 인자 위험 문자가 들어가면 먼저
     * 거부한 뒤, 내부 구분자만 포함한 `key=value<US>` 묶음을 만든다.
     *
     * @param  array<string, string|int>  $fields  필드 이름과 값
     * @return string 구분자로 이어 붙인 필드 묶음 (끝에 구분자 포함)
     *
     * @throws NhnKcpApiException 필드 이름이나 값에 위험 문자가 있을 때
     */
    private function buildKcpFieldData(array $fields): string
    {
        $parts = [];

        foreach ($fields as $key => $value) {
            $value = (string) $value;
            $this->assertSafeCliValue($key, 'mod_data_key');
            $this->assertSafeCliValue($value, $key);
            $parts[] = $key.'='.$value;
        }

        return implode(chr(31), $parts).chr(31);
    }

    /**
     * 기존 방식 취소 필드를 REST 취소 전문으로 바꾼다.
     *
     * 부분취소 코드는 RN07 → STPC 로 바뀌고 `rem_mny`·`mod_mny` 가 필수다. 입금된 가상계좌 환불은
     * REST 에서 별도 유형(STHD·STPD)이고 이 플러그인은 그 환불을 결제사로 보내지 않으므로(계좌 환불로 처리),
     * 환불계좌 필드가 섞여 오면 보내지 않고 거절한다.
     *
     * @param  array<string, string>  $fields  기존 방식 취소 필드
     * @param  bool  $isPartial  부분취소 여부
     * @return array<string, string> REST 취소 필드
     *
     * @throws NhnKcpApiException 환불계좌가 섞였거나 부분취소 금액이 없을 때 (KCP 미호출)
     */
    private function toRestCancelFields(array $fields, bool $isPartial): array
    {
        if (isset($fields['bank_code']) || isset($fields['account']) || isset($fields['depositor'])) {
            throw new NhnKcpApiException(__('sirsoft-pay_nhnkcp::messages.refund.vbank_requires_bank_transfer'));
        }

        if ($isPartial) {
            if (! isset($fields['rem_mny'], $fields['mod_mny'])) {
                throw new KcpRequestNotSentException(__('sirsoft-pay_nhnkcp::messages.errors.rest.partial_amount_invalid'));
            }

            $fields['mod_type'] = 'STPC';
        }

        return $fields;
    }

    /**
     * REST 통신 객체 — REST 모드에서 처음 쓸 때 컨테이너에서 받는다.
     *
     * @return RestKcpTransport REST 통신
     */
    private function rest(): RestKcpTransport
    {
        return $this->restTransport ??= app(RestKcpTransport::class);
    }

    /**
     * 플러그인 설정과 선택 모드 기준으로 KCP 인증 정보를 적용한다.
     *
     * @param  array<string, mixed>  $settings  플러그인 설정값
     * @param  bool  $isTestMode  테스트 모드 여부
     * @param  string  $siteCdOverride  설정 대신 쓸 site_cd (결제 당시 값 복원용, 빈 문자열이면 설정값)
     * @return void 반환값 없음
     */
    private function applyCredentials(array $settings, bool $isTestMode, string $siteCdOverride = ''): void
    {
        $this->isTest = $isTestMode;

        if ($this->isTest) {
            $this->siteCd = $siteCdOverride !== '' ? $siteCdOverride : ($settings['test_site_cd'] ?? 'T0000');
            $escrowTestSiteCd = trim((string) ($settings['escrow_test_site_cd'] ?? ''));
            $this->escrowSiteCd = $escrowTestSiteCd !== '' ? $escrowTestSiteCd : $this->siteCd;
            $this->siteKey = $settings['test_site_key'] ?? '';

            return;
        }

        $liveSiteCd = $siteCdOverride !== '' ? $siteCdOverride : ($settings['live_site_cd'] ?? '');
        $this->siteCd = $this->buildLiveSiteCd($liveSiteCd);
        $this->escrowSiteCd = $this->siteCd;
        $this->siteKey = $settings['live_site_key'] ?? '';
    }

    /**
     * 운영 site_cd 에 운영 접두사가 없으면 붙여 돌려준다.
     *
     * @param  string  $suffix  설정에 저장된 운영 site_cd (접두사 포함 여부 무관)
     * @return string 접두사가 붙은 운영 site_cd
     */
    private function buildLiveSiteCd(string $suffix): string
    {
        return str_starts_with($suffix, self::LIVE_SITE_CD_PREFIX) ? $suffix : self::LIVE_SITE_CD_PREFIX.$suffix;
    }
}
