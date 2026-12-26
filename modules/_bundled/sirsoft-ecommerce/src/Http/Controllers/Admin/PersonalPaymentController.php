<?php

namespace Modules\Sirsoft\Ecommerce\Http\Controllers\Admin;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\AdminBaseController;
use App\Http\Resources\ActivityLogResource;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Exceptions\PersonalPaymentException;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\PersonalPayment\PersonalPaymentActionRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\PersonalPayment\PersonalPaymentBulkRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\PersonalPayment\PersonalPaymentFormMetaRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\PersonalPayment\PersonalPaymentListRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\PersonalPayment\PersonalPaymentMileagePreviewRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\PersonalPayment\PersonalPaymentShowRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\PersonalPayment\StorePersonalPaymentRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\PersonalPayment\UpdatePersonalPaymentRequest;
use Modules\Sirsoft\Ecommerce\Http\Resources\PersonalPaymentCollection;
use Modules\Sirsoft\Ecommerce\Http\Resources\PersonalPaymentDetailResource;
use Modules\Sirsoft\Ecommerce\Http\Resources\PersonalPaymentListResource;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentCashReceiptService;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentCheckoutService;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentMethodPolicy;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentRefundService;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentService;

/**
 * 개인결제 관리자 API
 *
 * 경로 `admin/personal-payments`, 권한 `sirsoft-ecommerce.personal-payments.{read|update|delete|refund}`(라우트 미들웨어).
 * 서비스가 던지는 `PersonalPaymentException` 은 상태 코드·화면 분기 코드(`errors.code`)·안내 데이터(`data`)로 바꾼다.
 */
class PersonalPaymentController extends AdminBaseController
{
    /**
     * @param  PersonalPaymentService  $service  관리 서비스
     * @param  PersonalPaymentCheckoutService  $checkout  결제 흐름 (입금 확인)
     * @param  PersonalPaymentRefundService  $refunds  환불
     * @param  PersonalPaymentCashReceiptService  $cashReceipts  현금영수증
     * @param  PersonalPaymentMethodPolicy  $methodPolicy  결제수단 거르기 (목록 결제수단 칩)
     */
    public function __construct(
        private PersonalPaymentService $service,
        private PersonalPaymentCheckoutService $checkout,
        private PersonalPaymentRefundService $refunds,
        private PersonalPaymentCashReceiptService $cashReceipts,
        private PersonalPaymentMethodPolicy $methodPolicy,
    ) {}

    /**
     * 목록
     *
     * @param  PersonalPaymentListRequest  $request  요청
     * @return JsonResponse 응답
     */
    public function index(PersonalPaymentListRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $result = (new PersonalPaymentCollection($this->service->paginate($filters), $this->service->statusCounts($filters)))->toArray($request);
        // 결제수단 칩의 선택지 — 쇼핑몰 설정 API 는 설정 권한 게이트라 개인결제 조회 권한만 가진 운영자에게 비므로 목록 응답이 싣는다
        $result['meta']['payment_methods'] = $this->methodPolicy->listFilterOptions();

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.personal_payment.list_retrieved', $result);
    }

    /**
     * 작성·수정 화면 기본값 (결제수단 목록·기본 기한·마일리지 설정 + `?order=`·`?copy=` 채움)
     *
     * @param  PersonalPaymentFormMetaRequest  $request  요청
     * @return JsonResponse 응답
     */
    public function formMeta(PersonalPaymentFormMetaRequest $request): JsonResponse
    {
        $saved = [];
        $prefill = null;
        $copy = (string) $request->query('copy', '');
        $orderNumber = (string) $request->query('order', '');

        if ($copy !== '') {
            $source = $this->service->findByNumber($copy);
            if ($source !== null) {
                $prefill = $this->service->copyPayload($source);
            }
        } elseif ($orderNumber !== '') {
            $prefill = $this->service->orderPrefill($orderNumber);
        }

        $number = (string) $request->query('payment_number', '');
        if ($number !== '') {
            $saved = (array) ($this->service->findByNumber($number)?->allowed_payment_methods ?? []);
        }

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.personal_payment.form_meta_retrieved', $this->service->formMeta($saved) + ['prefill' => $prefill]);
    }

    /**
     * 기본 적립 마일리지 미리보기
     *
     * @param  PersonalPaymentMileagePreviewRequest  $request  요청
     * @return JsonResponse 응답
     */
    public function mileageEarnPreview(PersonalPaymentMileagePreviewRequest $request): JsonResponse
    {
        $amount = (float) $request->query('amount', 0);

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.personal_payment.preview_retrieved', $this->service->mileageEarnPreview(max(0.0, $amount)));
    }

    /**
     * 상세
     *
     * @param  PersonalPaymentShowRequest  $request  요청
     * @param  string  $paymentNumber  번호
     * @return JsonResponse 응답
     */
    public function show(PersonalPaymentShowRequest $request, string $paymentNumber): JsonResponse
    {
        return $this->withPayment($paymentNumber, function (PersonalPayment $payment) use ($request) {
            $payment = $this->service->loadForDetail($payment);
            $data = (new PersonalPaymentDetailResource($payment))->toArray($request);
            $data['form'] = $this->service->formMeta((array) $payment->allowed_payment_methods);

            return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.personal_payment.retrieved', $data);
        });
    }

    /**
     * 생성
     *
     * @param  StorePersonalPaymentRequest  $request  요청
     * @return JsonResponse 응답
     */
    public function store(StorePersonalPaymentRequest $request): JsonResponse
    {
        return $this->guard(function () use ($request) {
            $payment = $this->service->create($request->validated(), Auth::id());

            return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.personal_payment.created', [
                'payment_number' => $payment->payment_number,
                'link_url' => $this->service->linkUrl($payment),
            ], 201);
        });
    }

    /**
     * 수정 (S4)
     *
     * @param  UpdatePersonalPaymentRequest  $request  요청
     * @param  string  $paymentNumber  번호
     * @return JsonResponse 응답
     */
    public function update(UpdatePersonalPaymentRequest $request, string $paymentNumber): JsonResponse
    {
        return $this->withPayment($paymentNumber, function (PersonalPayment $payment) use ($request) {
            $result = $this->service->update($payment, $request->validated(), Auth::id());

            return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.personal_payment.updated', [
                'payment_number' => $result['payment']->payment_number,
                'changed_fields' => $result['changed_fields'],
                'customer_visible_changed' => $result['customer_visible_changed'],
                'recipient_changed' => $result['recipient_changed'],
                'meta' => ['dropped_methods' => $result['dropped_methods']],
            ]);
        });
    }

    /**
     * 삭제 (S5)
     *
     * @param  string  $paymentNumber  번호
     * @return JsonResponse 응답
     */
    public function destroy(string $paymentNumber): JsonResponse
    {
        return $this->withPayment($paymentNumber, function (PersonalPayment $payment) {
            $this->service->delete($payment, Auth::id());

            return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.personal_payment.deleted');
        });
    }

    /**
     * 결제 전 취소
     *
     * @param  string  $paymentNumber  번호
     * @return JsonResponse 응답
     */
    public function cancel(string $paymentNumber): JsonResponse
    {
        return $this->withPayment($paymentNumber, function (PersonalPayment $payment) {
            $cancelled = $this->service->cancel($payment, Auth::id());

            return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.personal_payment.cancelled', ['status' => $cancelled->status->value]);
        });
    }

    /**
     * 링크 다시 만들기
     *
     * @param  string  $paymentNumber  번호
     * @return JsonResponse 응답
     */
    public function regenerateLink(string $paymentNumber): JsonResponse
    {
        return $this->withPayment($paymentNumber, function (PersonalPayment $payment) {
            $updated = $this->service->regenerateLink($payment, Auth::id());

            return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.personal_payment.link_regenerated', ['link_url' => $this->service->linkUrl($updated)]);
        });
    }

    /**
     * 발송 창 채널 목록
     *
     * @param  string  $paymentNumber  번호
     * @return JsonResponse 응답
     */
    public function sendChannels(string $paymentNumber): JsonResponse
    {
        return $this->withPayment($paymentNumber, fn (PersonalPayment $payment) => ResponseHelper::moduleSuccess(
            'sirsoft-ecommerce',
            'messages.personal_payment.channels_retrieved',
            ['channels' => $this->service->sendChannels($payment)],
        ));
    }

    /**
     * 링크 보내기
     *
     * @param  PersonalPaymentActionRequest  $request  요청
     * @param  string  $paymentNumber  번호
     * @return JsonResponse 응답
     */
    public function send(PersonalPaymentActionRequest $request, string $paymentNumber): JsonResponse
    {
        return $this->withPayment($paymentNumber, function (PersonalPayment $payment) use ($request) {
            if (! $payment->status->isOpen()) {
                throw PersonalPaymentException::of('not_sendable', 409);
            }

            $results = $this->service->send($payment, (array) $request->validated('channels'), (bool) $request->validated('is_updated', false), Auth::id());

            return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.personal_payment.sent', ['results' => $results]);
        });
    }

    /**
     * 관리 메모만 고치기
     *
     * @param  PersonalPaymentActionRequest  $request  요청
     * @param  string  $paymentNumber  번호
     * @return JsonResponse 응답
     */
    public function memo(PersonalPaymentActionRequest $request, string $paymentNumber): JsonResponse
    {
        return $this->withPayment($paymentNumber, function (PersonalPayment $payment) use ($request) {
            $updated = $this->service->updateMemo($payment, $request->validated('admin_memo'), Auth::id());

            return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.personal_payment.memo_updated', ['admin_memo' => $updated->admin_memo]);
        });
    }

    /**
     * 무통장 입금 확인
     *
     * @param  PersonalPaymentActionRequest  $request  요청
     * @param  string  $paymentNumber  번호
     * @return JsonResponse 응답
     */
    public function confirmDeposit(PersonalPaymentActionRequest $request, string $paymentNumber): JsonResponse
    {
        return $this->withPayment($paymentNumber, function (PersonalPayment $payment) use ($request) {
            $paid = $this->checkout->confirmManualDeposit($payment, $request->validated('depositor_name'), (float) $request->validated('amount'), Auth::id());

            return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.personal_payment.deposit_confirmed', ['status' => $paid->status->value]);
        });
    }

    /**
     * 환불 가능액·방식
     *
     * @param  string  $paymentNumber  번호
     * @return JsonResponse 응답
     */
    public function refundEstimate(string $paymentNumber): JsonResponse
    {
        return $this->withPayment($paymentNumber, fn (PersonalPayment $payment) => ResponseHelper::moduleSuccess(
            'sirsoft-ecommerce',
            'messages.personal_payment.refund_estimated',
            $this->refunds->estimate($payment),
        ));
    }

    /**
     * 환불
     *
     * @param  PersonalPaymentActionRequest  $request  요청
     * @param  string  $paymentNumber  번호
     * @return JsonResponse 응답
     */
    public function refund(PersonalPaymentActionRequest $request, string $paymentNumber): JsonResponse
    {
        return $this->withPayment($paymentNumber, function (PersonalPayment $payment) use ($request) {
            $refund = $this->refunds->refund($payment, $request->validated(), Auth::id());

            return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.personal_payment.refunded', [
                'refund_number' => $refund->refund_number,
                'status' => $payment->refresh()->status->value,
            ], 201);
        });
    }

    /**
     * 현금영수증 발급
     *
     * @param  PersonalPaymentActionRequest  $request  요청
     * @param  string  $paymentNumber  번호
     * @return JsonResponse 응답
     */
    public function issueCashReceipt(PersonalPaymentActionRequest $request, string $paymentNumber): JsonResponse
    {
        return $this->withPayment($paymentNumber, function (PersonalPayment $payment) use ($request) {
            $receipt = $this->cashReceipts->adminIssue($payment, (string) $request->validated('type'), $request->validated('identifier'), $request->validated('identifier_type'));

            return $this->cashReceiptResult($receipt->issue_status?->value === 'COMPLETED', 'messages.personal_payment.cash_receipt_issued', $receipt->error_message);
        });
    }

    /**
     * 현금영수증 취소
     *
     * @param  string  $paymentNumber  번호
     * @return JsonResponse 응답
     */
    public function cancelCashReceipt(string $paymentNumber): JsonResponse
    {
        return $this->withPayment($paymentNumber, function (PersonalPayment $payment) {
            $ok = $this->cashReceipts->adminCancel($payment);

            return $this->cashReceiptResult($ok, 'messages.personal_payment.cash_receipt_cancelled', null);
        });
    }

    /**
     * 현금영수증 재발급 (취소 뒤 남은 금액으로)
     *
     * @param  string  $paymentNumber  번호
     * @return JsonResponse 응답
     */
    public function reissueCashReceipt(string $paymentNumber): JsonResponse
    {
        return $this->withPayment($paymentNumber, function (PersonalPayment $payment) {
            $receipt = $this->cashReceipts->reissue($payment);

            return $this->cashReceiptResult($receipt === null || $receipt->issue_status?->value === 'COMPLETED', 'messages.personal_payment.cash_receipt_reissued', $receipt?->error_message);
        });
    }

    /**
     * 활동 로그
     *
     * @param  PersonalPaymentActionRequest  $request  요청
     * @param  string  $paymentNumber  번호
     * @return JsonResponse 응답
     */
    public function logs(PersonalPaymentActionRequest $request, string $paymentNumber): JsonResponse
    {
        return $this->withPayment($paymentNumber, fn (PersonalPayment $payment) => ResponseHelper::moduleSuccess(
            'sirsoft-ecommerce',
            'messages.personal_payment.logs_retrieved',
            ActivityLogResource::collection($this->service->activityLogs($payment, $request->validated()))->response()->getData(true),
        ));
    }

    /**
     * 일괄 처리 (send·cancel·delete·extend) — `preview` 가 참이면 대상·건너뜀 수만 센다
     *
     * @param  PersonalPaymentBulkRequest  $request  요청
     * @param  string  $action  동작
     * @return JsonResponse 응답
     */
    public function bulk(PersonalPaymentBulkRequest $request, string $action): JsonResponse
    {
        if (! in_array($action, ['send', 'cancel', 'delete', 'extend'], true)) {
            return ResponseHelper::notFound();
        }

        return $this->guard(function () use ($request, $action) {
            $numbers = (array) $request->validated('payment_numbers');

            if ($request->boolean('preview')) {
                return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.personal_payment.bulk_previewed', $this->service->bulkPreview($action, $numbers));
            }

            $result = $this->service->bulk($action, $numbers, $request->validated(), Auth::id());

            return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.personal_payment.bulk_done', $result, 200, [
                'processed' => $result['processed'],
                'skipped' => count($result['skipped']),
            ]);
        });
    }

    /**
     * 원 주문의 연결 개인결제 (관리자 주문 상세 「추가 결제」 카드)
     *
     * @param  PersonalPaymentShowRequest  $request  요청
     * @param  Order  $order  주문
     * @return JsonResponse 응답
     */
    public function forOrder(PersonalPaymentShowRequest $request, Order $order): JsonResponse
    {
        $rows = $this->service->listForOrder((int) $order->id)
            ->map(fn (PersonalPayment $p) => (new PersonalPaymentListResource($p))->toArray($request))
            ->values()
            ->all();

        $paidCount = collect($rows)->whereIn('status', ['paid', 'partial_refunded'])->count();

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.personal_payment.list_retrieved', [
            'data' => $rows,
            'paid_count' => $paidCount,
        ]);
    }

    /**
     * 번호로 개인결제를 찾아 콜백을 실행합니다. (없으면 404)
     *
     * @param  string  $paymentNumber  번호
     * @param  Closure  $callback  실행할 콜백
     * @return JsonResponse 응답
     */
    private function withPayment(string $paymentNumber, Closure $callback): JsonResponse
    {
        $payment = $this->service->findByNumber($paymentNumber);

        if ($payment === null) {
            return ResponseHelper::moduleError('sirsoft-ecommerce', 'messages.personal_payment.not_found', 404);
        }

        return $this->guard(fn () => $callback($payment));
    }

    /**
     * 도메인 예외를 응답으로 바꿉니다.
     *
     * @param  Closure  $callback  실행할 콜백
     * @return JsonResponse 응답
     */
    private function guard(Closure $callback): JsonResponse
    {
        try {
            return $callback();
        } catch (PersonalPaymentException $e) {
            return self::exceptionResponse($e);
        } catch (\Throwable $e) {
            Log::error('[personal_payment] 관리자 API 오류', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

            return ResponseHelper::moduleError('sirsoft-ecommerce', 'messages.personal_payment.server_error', 500);
        }
    }

    /**
     * 도메인 예외 응답을 만듭니다. (공개·회원 컨트롤러도 쓴다)
     *
     * @param  PersonalPaymentException  $e  예외
     * @return JsonResponse 응답
     */
    public static function exceptionResponse(PersonalPaymentException $e): JsonResponse
    {
        $messageKey = $e->getMessageKey();
        $data = $e->getData();
        // 화면은 오류 안내 값(사유·수동 송금 가능 여부 등)을 `errors` 에서 읽는다 — 같은 값을 `data` 에도 둔다(종전 소비자 호환).
        $errors = ['code' => $e->getErrorCode()] + array_filter($data, fn ($v, $k) => $k !== 'field' && (is_scalar($v) || $v === null), ARRAY_FILTER_USE_BOTH);

        if (isset($data['field'])) {
            $errors[(string) $data['field']] = [$e->getMessage()];
        }

        return ResponseHelper::error(
            $messageKey,
            $e->getStatus(),
            $errors,
            $e->getMessageParams(),
            'sirsoft-ecommerce',
            ['code' => $e->getErrorCode()] + $data,
        );
    }

    /**
     * 현금영수증 처리 결과 응답
     *
     * @param  bool  $ok  성공 여부
     * @param  string  $messageKey  성공 메시지 키
     * @param  string|null  $error  실패 문구
     * @return JsonResponse 응답
     */
    private function cashReceiptResult(bool $ok, string $messageKey, ?string $error): JsonResponse
    {
        if (! $ok) {
            return ResponseHelper::error('messages.personal_payment.cash_receipt_failed', 422, ['code' => 'cash_receipt_failed', 'message' => (string) $error], ['message' => (string) $error], 'sirsoft-ecommerce', ['code' => 'cash_receipt_failed', 'message' => (string) $error]);
        }

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', $messageKey);
    }
}
