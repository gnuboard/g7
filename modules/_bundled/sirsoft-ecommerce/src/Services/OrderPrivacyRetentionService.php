<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Extension\HookManager;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Fields\OrderContactFields;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Privacy\OrderPrivacyColumns;
use Modules\Sirsoft\Ecommerce\Privacy\OrderRetentionHandler;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ClaimImageRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ClaimPaymentRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CouponIssueRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\MileageTransactionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderCancelOptionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderCancelRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderCashReceiptRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderExchangeOptionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderExchangeRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderOptionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderPaymentRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderPrivacyRetentionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderRefundOptionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderRefundRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderReturnOptionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderReturnRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderShippingRepositoryInterface;

/**
 * 종결 주문 개인정보 보유기간 처리 서비스
 *
 * 보유기간이 지난 종결 주문 **한 건**을 익명화하거나 삭제합니다. 대상 선정·순회·건수 보고는
 * {@see OrderRetentionHandler} 가 하고, 이 서비스는 어떤 칸·테이블을 어떤 순서로 지우는지와
 * 트랜잭션·부수 처리(리뷰 파일·첨부 파일·통계 캐시)를 맡습니다. 각 표의 쓰기는 그 표의 전용 저장소
 * 인터페이스로 하고, 전용 저장소가 없는 표(주문 배송지·세금계산서)는 부모인 {@see OrderRepositoryInterface} 로
 * 합니다(관리자 주문 삭제와 같은 저장소). 지우거나 가리는 칸 목록은 {@see OrderPrivacyColumns} 한 곳에 둡니다.
 *
 * ## 익명화 — NULL 이 아니라 치환값인 이유
 *
 * 주문자·수령인의 이름·연락처·우편번호·주소는 `ecommerce_order_addresses` 에서 **NOT NULL** 이라
 * NULL 을 넣으면 배치가 중간에 죽는다. 스키마는 건드리지 않고 고정 치환값({@see ANONYMIZED_VALUE})을
 * 넣으며, nullable 인 칸만 NULL 로 지운다(2026-09-18 확정). 주문번호·금액·상품·상태·시각은
 * 법정 보존 대상(전자상거래법 §6 거래 기록)이라 그대로 둔다 — 결제 플러그인이 주문번호로 역조회하는
 * 영수증·정산 대사 화면도 그래서 끊기지 않는다.
 *
 * 처리 후 그 주문은 **비회원 주문조회(주문자 연락처로 인증)와 관리자 주문 검색(주문자·수령인 이름·
 * 연락처)으로 찾을 수 없다.** 주문번호로 여는 관리자 상세는 그대로 열린다.
 *
 * 교환·반품·환불 신청서는 주문 상태를 바꾸지 않고 주문 곁에 남으므로 같은 기준으로 함께 가린다 —
 * 환불 계좌 명의·번호와 상세 사유·관리자 메모는 NULL, 교환 재배송지는 주문 배송지처럼 치환값. 신청서
 * 번호·사유 코드·금액·상태·첨부 사진은 청약철회 기록이라 남는다.
 *
 * 모든 갱신은 모델 이벤트·수정 시각 갱신 없이 한다 — 파기는 주문 변경이 아니고, 주문의 `updated_at` 은
 * 레거시 주문의 종결 시각 대용으로도 쓰인다.
 *
 * ## 삭제 — 명시 삭제 전수
 *
 * DB CASCADE 에 기대지 않고 참조 테이블을 전부 명시 삭제한다. 주문 옵션에 NOT NULL
 * 로 묶인 **상품 리뷰는 이미지 파일째 함께 사라지고**, 교환·반품·환불 신청서와 **클레임 첨부 사진도
 * 파일째** 사라진다(첨부 행은 주문 FK 가 없어 CASCADE 로도 남는다). 쿠폰 발급·마일리지 거래는
 * 행을 남기되 주문 연결만 끊긴다(nullOnDelete 와 같은 결과를 명시적으로). 결제 플러그인의 주문번호 문자열 역조회는
 * FK 가 없어 이 목록에 잡히지 않으므로 삭제 후 그 주문의 영수증·거래 조회가 불가능해진다 —
 * 설정 화면의 삭제 경고가 이를 적고, 기본 방식을 익명화로 두는 근거다.
 */
class OrderPrivacyRetentionService
{
    /** NOT NULL 칸에 넣는 치환값 */
    public const ANONYMIZED_VALUE = '***';

    /** 익명화 완료 표지 — `order_meta` 의 키. 멱등 판정에 쓴다 */
    public const ANONYMIZED_MARKER = 'privacy_anonymized_at';

    /**
     * 주문 메타의 배송비 계산 입력(`calculation_input.shipping_address`)에서 NULL 로 지우는 주소 칸.
     *
     * @var array<int, string>
     */
    private const CALCULATION_ADDRESS_KEYS = ['zipcode', 'region', 'city', 'address'];

    /**
     * @param  ProductReviewService  $reviewService  리뷰 서비스 (삭제 모드의 리뷰·이미지 파기)
     * @param  OrderRepositoryInterface  $orderRepository  주문 저장소 (주문·배송지·세금계산서 행 익명화·영구 삭제, 통계 캐시 무효화)
     * @param  OrderPrivacyRetentionRepositoryInterface  $retentionRepository  보유기간 저장소 (주문 옵션 ID 조회)
     * @param  ClaimAttachmentService  $claimAttachmentService  클레임 첨부 서비스 (삭제 모드의 첨부 파일 파기)
     * @param  OrderPaymentRepositoryInterface  $paymentRepository  주문 결제 저장소
     * @param  OrderRefundRepositoryInterface  $refundRepository  환불신청서 저장소
     * @param  OrderExchangeRepositoryInterface  $exchangeRepository  교환신청서 저장소
     * @param  OrderReturnRepositoryInterface  $returnRepository  반품신청서 저장소
     * @param  OrderCashReceiptRepositoryInterface  $cashReceiptRepository  현금영수증 이력 저장소
     * @param  CouponIssueRepositoryInterface  $couponIssueRepository  쿠폰 발급 저장소 (주문 연결 끊기)
     * @param  MileageTransactionRepositoryInterface  $mileageTransactionRepository  마일리지 거래 저장소 (주문·클레임 연결 끊기)
     * @param  ClaimImageRepositoryInterface  $claimImageRepository  클레임 첨부 저장소 (첨부 행 삭제)
     * @param  ClaimPaymentRepositoryInterface  $claimPaymentRepository  클레임 추가결제 저장소
     * @param  OrderExchangeOptionRepositoryInterface  $exchangeOptionRepository  교환 상품 저장소
     * @param  OrderReturnOptionRepositoryInterface  $returnOptionRepository  반품 상품 저장소
     * @param  OrderShippingRepositoryInterface  $shippingRepository  주문 배송 저장소
     * @param  OrderRefundOptionRepositoryInterface  $refundOptionRepository  환불 상품 저장소
     * @param  OrderCancelOptionRepositoryInterface  $cancelOptionRepository  취소 상품 저장소
     * @param  OrderCancelRepositoryInterface  $cancelRepository  취소신청서 저장소
     * @param  OrderOptionRepositoryInterface  $orderOptionRepository  주문 옵션 저장소
     */
    public function __construct(
        private ProductReviewService $reviewService,
        private OrderRepositoryInterface $orderRepository,
        private OrderPrivacyRetentionRepositoryInterface $retentionRepository,
        private ClaimAttachmentService $claimAttachmentService,
        private OrderPaymentRepositoryInterface $paymentRepository,
        private OrderRefundRepositoryInterface $refundRepository,
        private OrderExchangeRepositoryInterface $exchangeRepository,
        private OrderReturnRepositoryInterface $returnRepository,
        private OrderCashReceiptRepositoryInterface $cashReceiptRepository,
        private CouponIssueRepositoryInterface $couponIssueRepository,
        private MileageTransactionRepositoryInterface $mileageTransactionRepository,
        private ClaimImageRepositoryInterface $claimImageRepository,
        private ClaimPaymentRepositoryInterface $claimPaymentRepository,
        private OrderExchangeOptionRepositoryInterface $exchangeOptionRepository,
        private OrderReturnOptionRepositoryInterface $returnOptionRepository,
        private OrderShippingRepositoryInterface $shippingRepository,
        private OrderRefundOptionRepositoryInterface $refundOptionRepository,
        private OrderCancelOptionRepositoryInterface $cancelOptionRepository,
        private OrderCancelRepositoryInterface $cancelRepository,
        private OrderOptionRepositoryInterface $orderOptionRepository,
    ) {}

    /**
     * 주문 한 건의 개인정보를 익명화합니다.
     *
     * 수정 시각을 바꾸지 않는다 — 익명화는 주문 변경이 아니고, `updated_at` 은 레거시 주문의
     * 종결 시각 대용으로도 쓰인다.
     *
     * @param  Order  $order  대상 주문 (휴지통 포함)
     * @return void 반환값 없음
     */
    public function anonymize(Order $order): void
    {
        $meta = $this->scrubOrderMeta(is_array($order->order_meta) ? $order->order_meta : []);
        $meta[self::ANONYMIZED_MARKER] = now()->toIso8601String();

        DB::transaction(function () use ($order, $meta) {
            $this->anonymizeOrderRows($order->id, $meta, self::ANONYMIZED_VALUE);

            // 주문서 추가 항목 값(운영자가 추가한 항목, 다른 확장이 기여한 항목)은 가릴 수 없는 자유 입력이라 지운다.
            app(OrderContactFields::class)->purge($order);

            // 주문 한 건 익명화 훅 — 확장이 자기 소유 칸(결제 플러그인의 payment_meta 등)에 남긴 개인정보
            // 사본을 같은 트랜잭션에서 지운다. 리스너가 던지면 익명화 표지까지 롤백되어 다음 실행이 다시 잡는다.
            // 훅 이름을 리터럴로 적는다 — 조립하면 문서 생성기와 이름 검색이 찾지 못한다.
            HookManager::doAction('sirsoft-ecommerce.order.after_anonymize', $order->id);
        });

        $this->orderRepository->forgetStatisticsCache();
    }

    /**
     * 주문 한 건에 딸린 행들의 개인정보를 익명화합니다 (수정 시각 보존, 트랜잭션 안에서 호출).
     *
     * 교환·반품·환불 신청서의 환불 계좌 명의·번호와 자유 기재 칸, 교환 재배송지도 같은 기준으로 가린다.
     *
     * @param  int  $orderId  주문 ID
     * @param  array<string, mixed>  $orderMeta  익명화 표지를 더한 주문 메타
     * @param  string  $maskedValue  NOT NULL 칸에 넣는 치환값
     * @return void 반환값 없음
     */
    private function anonymizeOrderRows(int $orderId, array $orderMeta, string $maskedValue): void
    {
        $this->orderRepository->anonymizeAddressesByOrderId($orderId, OrderPrivacyColumns::addressValues($maskedValue));

        $this->paymentRepository->updateColumnsQuietlyByOrderId($orderId, array_fill_keys(OrderPrivacyColumns::PAYMENT_NULL_COLUMNS, null));

        // 환불신청서의 상세 사유도 교환·반품과 같은 자유 기재 칸이다.
        $this->refundRepository->updateColumnsQuietlyByOrderId($orderId, array_fill_keys(OrderPrivacyColumns::REFUND_NULL_COLUMNS, null));

        // 교환·반품 신청서 — 두 신청서는 주문 상태를 바꾸지 않고 주문 곁에 남는다.
        $this->exchangeRepository->updateColumnsQuietlyByOrderId($orderId, array_fill_keys(OrderPrivacyColumns::CLAIM_NULL_COLUMNS, null));
        $this->returnRepository->updateColumnsQuietlyByOrderId($orderId, array_fill_keys(OrderPrivacyColumns::CLAIM_NULL_COLUMNS, null));

        $this->exchangeRepository->rewriteRedeliverySnapshotsByOrderId(
            $orderId,
            fn (mixed $snapshot): mixed => $this->maskRedeliverySnapshot($snapshot, $maskedValue)
        );

        // 세금계산서의 사업자 정보(상호·등록번호·주소)는 세법상 거래 기록이라 두고, 대표자명과 담당자 개인 연락처를 지운다
        // (담당자 이메일은 NOT NULL 이라 치환값).
        $this->orderRepository->anonymizeTaxInvoicesByOrderId($orderId, OrderPrivacyColumns::taxInvoiceValues($maskedValue));

        $this->cashReceiptRepository->updateColumnsQuietlyByOrderId($orderId, ['identifier_masked' => null]);

        $this->orderRepository->updateColumnsQuietlyIncludingTrashed($orderId, [
            'ip_address' => null,
            'guest_lookup_password_hash' => null,
            // 관리자 메모는 상담 중 받아 적은 연락처·주소가 섞이는 칸이라 함께 지운다.
            'admin_memo' => null,
            'order_meta' => json_encode($orderMeta, JSON_UNESCAPED_UNICODE),
        ]);
    }

    /**
     * 교환 재배송지 스냅샷 하나를 주문 배송지와 같은 기준으로 가립니다.
     *
     * 받는 분·연락처·우편번호·주소는 치환값, 상세 주소는 NULL 로 두고 국가·변경 여부 표지는 남긴다 —
     * 주문 배송지(`ADDRESS_MASKED_COLUMNS`·`ADDRESS_NULL_COLUMNS`)와 같은 판정이다. 스냅샷 모양을 유지해
     * 교환 상세가 빈 배송지로 깨지지 않고, 가린 주문 배송지와 값이 같아 「배송지 다름」 표시도 사라진다.
     * 해석할 수 없는 스냅샷(배열이 아닌 값)은 그대로 돌려주어 저장소가 통째로 비우게 한다(개인정보가 남는 쪽으로 틀리지 않게).
     *
     * @param  mixed  $snapshot  JSON 을 해석한 스냅샷
     * @param  string  $maskedValue  치환값
     * @return mixed 가린 스냅샷 (배열이 아니면 받은 값 그대로)
     */
    private function maskRedeliverySnapshot(mixed $snapshot, string $maskedValue): mixed
    {
        if (! is_array($snapshot)) {
            return $snapshot;
        }

        foreach (OrderPrivacyColumns::REDELIVERY_MASKED_KEYS as $key) {
            if (array_key_exists($key, $snapshot)) {
                $snapshot[$key] = $maskedValue;
            }
        }
        foreach (OrderPrivacyColumns::REDELIVERY_NULL_KEYS as $key) {
            if (array_key_exists($key, $snapshot)) {
                $snapshot[$key] = null;
            }
        }

        return $snapshot;
    }

    /**
     * 주문 메타에 남은 수령인 정보 사본을 지웁니다.
     *
     * 주소 테이블만 가리면 사본이 남는다 — PG 결제에서 「배송지 저장」을 고르고 결제가 끝나지 않은
     * 주문(자동 취소되어 종결 대상이 된다)은 저장 대기 중인 배송지 전체를, 임시 주문을 거친 주문은
     * 배송비 계산에 쓴 주소를 메타에 갖고 있다. 배송비 계산 입력의 국가 코드는 개인을 가리키지 않아 둔다.
     *
     * @param  array<string, mixed>  $meta  주문 메타
     * @return array<string, mixed> 사본을 지운 주문 메타
     */
    private function scrubOrderMeta(array $meta): array
    {
        // 주문서 추가 항목 스냅숏도 자유 입력 사본이다. 여기서 빼야 저장소가 한 번에 써서 수정 시각이 그대로 남는다.
        unset($meta['save_shipping_address'], $meta['shipping_info_for_save'], $meta[OrderContactFields::SNAPSHOT_META_KEY]);

        if (is_array($meta['calculation_input']['shipping_address'] ?? null)) {
            foreach (self::CALCULATION_ADDRESS_KEYS as $key) {
                $meta['calculation_input']['shipping_address'][$key] = null;
            }
        }

        return $meta;
    }

    /**
     * 주문 한 건과 그 참조 행을 영구 삭제합니다.
     *
     * 주문 옵션에 NOT NULL 로 묶인 리뷰를 이미지 파일째 먼저 지우고, 나머지 참조 행과 주문을
     * 참조하는 쪽 → 참조되는 쪽 순서로 지운다. 한 트랜잭션이라 중간에 실패하면 그 주문은
     * 통째로 남고 다음 실행이 다시 대상으로 잡는다(리뷰 이미지 파일은 커밋된 뒤에 지우므로 함께 남는다).
     *
     * 클레임 첨부는 관리자 주문 삭제(`OrderService::delete`)와 같은 순서다 — 행이 사라지기 전에 목록을
     * 잡아 두고, 행은 트랜잭션 안에서 지우고, 파일은 커밋 뒤에 지운다. 정리가 롤백되면 파일은 그대로
     * 남아 살아 있는 신청서의 첨부가 비지 않는다.
     *
     * 지운 뒤에는 관리자 삭제와 같은 `sirsoft-ecommerce.order.after_delete` 를 발행한다 — 주문 활동
     * 로그가 「주문 삭제」를 남기고, 확장이 기존 삭제 훅으로 자기 사본을 정리할 수 있다. 커밋 뒤에
     * 발행하므로 구독자는 실제로 지워진 주문만 받는다. `before_delete` 는 발행하지 않는다 — 게시판
     * 보유기간 삭제와 같이, 관리자 요청 전제의 사전 검사를 무인 배치에 걸지 않는다.
     *
     * @param  Order  $order  대상 주문 (휴지통 포함)
     * @return void 반환값 없음
     */
    public function purge(Order $order): void
    {
        $claimImages = $this->claimAttachmentService->imagesForOrder($order);

        DB::transaction(function () use ($order) {
            $this->reviewService->purgeForOrderOptions($this->retentionRepository->optionIds($order->id));
            // 주문서 추가 항목 값은 주문 FK 가 없어(공용 값 테이블) 주문을 지워도 남는다. 먼저 지운다.
            app(OrderContactFields::class)->purge($order);
            $this->purgeOrderRows($order->id);
        });

        $this->claimAttachmentService->deleteStoredFiles($claimImages);

        $this->orderRepository->forgetStatisticsCache();

        HookManager::doAction('sirsoft-ecommerce.order.after_delete', $order);
    }

    /**
     * 주문과 그 참조 행을 영구 삭제합니다 (리뷰는 호출자가 먼저 지운다, 트랜잭션 안에서 호출).
     *
     * 쿠폰 발급·마일리지 거래는 행을 남기고 주문 연결만 끊는다 — 회원 잔액·발급 이력의 원장이다.
     * 교환·반품·클레임 결제와 클레임 첨부 행(임시 첨부 포함)도 명시 삭제한다 — 첨부 파일은 호출자가 커밋 뒤에 지운다.
     *
     * @param  int  $orderId  주문 ID
     * @return void 반환값 없음
     */
    private function purgeOrderRows(int $orderId): void
    {
        // 행은 남기고 주문 연결만 끊는다 — 쿠폰 발급·마일리지 거래는 회원 잔액·발급 이력의 원장이다.
        $this->couponIssueRepository->updateColumnsQuietlyByOrderId($orderId, ['order_id' => null]);
        $this->mileageTransactionRepository->updateColumnsQuietlyByOrderId($orderId, ['order_id' => null]);

        $this->purgeClaimRows($orderId);

        // 참조하는 쪽 → 참조되는 쪽 순서. DB CASCADE 에 기대지 않는다.
        $this->shippingRepository->deleteByOrderId($orderId);
        $this->refundOptionRepository->deleteByOrderId($orderId);
        $this->refundRepository->deleteByOrderId($orderId);
        $this->cancelOptionRepository->deleteByOrderId($orderId);
        $this->cancelRepository->deleteByOrderId($orderId);
        $this->orderRepository->deleteTaxInvoicesByOrderId($orderId);
        // 현금영수증 이력은 결제를 참조하므로 결제보다 먼저 지운다.
        $this->cashReceiptRepository->deleteByOrderId($orderId);
        $this->paymentRepository->deleteByOrderId($orderId);
        // 옵션끼리의 자기 참조(부모·원본 옵션)를 먼저 끊어 삭제 순서에 기대지 않는다.
        $this->orderOptionRepository->updateColumnsQuietlyByOrderId($orderId, ['parent_option_id' => null, 'source_option_id' => null]);
        $this->orderOptionRepository->deleteByOrderId($orderId);
        $this->orderRepository->deleteAddressesByOrderId($orderId);

        $this->orderRepository->forceDeleteIncludingTrashed($orderId);
    }

    /**
     * 주문의 교환·반품·클레임 결제와 클레임 첨부 행을 명시 삭제합니다.
     *
     * 이 행들은 주문 FK 의 CASCADE 로도 사라지지만 거기에 기대지 않는다 — 첨부(`ecommerce_claim_images`)는
     * 주문 FK 가 없어(다형 연결) CASCADE 로도 남는다. 첨부 파일은 저장소가 아니라 서비스가 커밋 뒤에 지운다.
     * 마일리지 거래의 클레임 결제·환불 연결은 주문 연결처럼 행을 남기고 끊는다. 반품 상품 줄은 환불을
     * 가리키므로(`refund_id`) 환불보다 먼저 지운다.
     *
     * @param  int  $orderId  주문 ID
     * @return void 반환값 없음
     */
    private function purgeClaimRows(int $orderId): void
    {
        $this->claimImageRepository->deleteByOrderId($orderId);

        $this->mileageTransactionRepository->detachClaimPaymentsByOrderId($orderId);
        $this->mileageTransactionRepository->detachOrderRefundsByOrderId($orderId);

        $this->claimPaymentRepository->deleteByOrderId($orderId);
        $this->exchangeOptionRepository->deleteByOrderId($orderId);
        $this->exchangeRepository->deleteByOrderId($orderId);
        $this->returnOptionRepository->deleteByOrderId($orderId);
        $this->returnRepository->deleteByOrderId($orderId);
    }
}
