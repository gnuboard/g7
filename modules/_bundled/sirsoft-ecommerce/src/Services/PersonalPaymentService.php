<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Contracts\Repositories\NotificationTemplateRepositoryInterface;
use App\Contracts\Repositories\UserRepositoryInterface;
use App\Extension\HookManager;
use App\Helpers\TimezoneHelper;
use App\Models\User;
use App\Notifications\DeliveryReport;
use App\Notifications\GenericNotification;
use App\Notifications\GuestNotifiable;
use App\Services\NotificationChannelService;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTaxTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTransactionStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\SequenceType;
use Modules\Sirsoft\Ecommerce\Exceptions\PersonalPaymentException;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\PersonalPaymentRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Support\PersonalPaymentNotificationData;
use Modules\Sirsoft\Ecommerce\Support\PersonalPaymentUrl;

/**
 * 개인결제 관리 서비스 (관리자 쪽)
 *
 * 생성·수정·취소·삭제·링크 재발급·발송·메모·무통장 입금 확인·일괄 처리·기한 만료를 맡는다.
 * 고객 결제 흐름(결제 시작·승인·입금 통보)은 `PersonalPaymentCheckoutService`, 환불은
 * `PersonalPaymentRefundService`, 현금영수증은 `PersonalPaymentCashReceiptService` 다.
 *
 * 주문 경로(재고·쿠폰·장바구니·주문 훅·주문 마일리지)는 어디서도 부르지 않는다(D1).
 */
class PersonalPaymentService
{
    /** 일괄 처리 최대 건수 (D10) */
    public const BULK_LIMIT = 100;

    /** 기한 연장 최대 일수 (D10) */
    public const MAX_EXTEND_DAYS = 90;

    /** 수정 화면이 고객에게 보이는 값으로 보는 칸 — 바뀌면 「다시 보낼까요?」 안내 (H-2b) */
    public const CUSTOMER_VISIBLE_FIELDS = ['amount', 'title', 'content', 'expires_at', 'allowed_payment_methods', 'tax_type'];

    /** 받는 사람 칸 */
    public const RECIPIENT_FIELDS = ['user_id', 'recipient_name', 'recipient_phone', 'recipient_email'];

    /**
     * @param  PersonalPaymentRepositoryInterface  $repository  개인결제 저장소
     * @param  OrderRepositoryInterface  $orderRepository  주문 저장소 (원 주문 연결)
     * @param  UserRepositoryInterface  $userRepository  회원 저장소 (받는 사람)
     * @param  SequenceService  $sequenceService  채번
     * @param  PersonalPaymentMethodPolicy  $methodPolicy  결제수단 거르기 (S8)
     * @param  EcommerceSettingsService  $settings  쇼핑몰 설정
     * @param  UserMileageService  $mileageService  마일리지 (보류 복원·기본 적립 계산)
     * @param  NotificationTemplateRepositoryInterface  $templates  알림 템플릿 (발송 창 채널 판정)
     */
    public function __construct(
        private PersonalPaymentRepositoryInterface $repository,
        private OrderRepositoryInterface $orderRepository,
        private UserRepositoryInterface $userRepository,
        private SequenceService $sequenceService,
        private PersonalPaymentMethodPolicy $methodPolicy,
        private EcommerceSettingsService $settings,
        private UserMileageService $mileageService,
        private NotificationTemplateRepositoryInterface $templates,
    ) {}

    // ─────────────────────────────────────────────────────────────────────────
    // 조회
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * 관리자 목록을 조회합니다.
     *
     * @param  array<string, mixed>  $filters  필터
     * @return LengthAwarePaginator 페이지
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->repository->paginateForAdmin($filters);
    }

    /**
     * 상태 칩 숫자를 반환합니다.
     *
     * @param  array<string, mixed>  $filters  필터
     * @return array<string, int> 상태별 건수
     */
    public function statusCounts(array $filters): array
    {
        return $this->repository->statusCounts($filters);
    }

    /**
     * 번호로 찾습니다.
     *
     * @param  string  $paymentNumber  번호
     * @return PersonalPayment|null 개인결제
     */
    public function findByNumber(string $paymentNumber): ?PersonalPayment
    {
        return $this->repository->findByNumber($paymentNumber);
    }

    /**
     * 관리자 상세에 필요한 관계를 읽어 돌려줍니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return PersonalPayment 관계를 읽은 개인결제
     */
    public function loadForDetail(PersonalPayment $payment): PersonalPayment
    {
        return $payment->load(['transactions', 'refunds.processor', 'cashReceipts', 'order', 'user', 'creator']);
    }

    /**
     * 원 주문에 연결된 개인결제 목록을 반환합니다.
     *
     * @param  int  $orderId  주문 ID
     * @return Collection<int, PersonalPayment> 목록
     */
    public function listForOrder(int $orderId): Collection
    {
        return $this->repository->listForOrder($orderId);
    }

    /**
     * 회원 마이페이지 목록을 조회합니다.
     *
     * @param  int  $userId  회원 ID
     * @param  array<string, mixed>  $filters  필터
     * @return LengthAwarePaginator 페이지
     */
    public function paginateForUser(int $userId, array $filters): LengthAwarePaginator
    {
        return $this->repository->paginateForUser($userId, $filters);
    }

    /**
     * 활동 로그를 조회합니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  array<string, mixed>  $filters  필터
     * @return LengthAwarePaginator 페이지
     */
    public function activityLogs(PersonalPayment $payment, array $filters): LengthAwarePaginator
    {
        return $this->repository->paginateActivityLogs($payment, $filters);
    }

    /**
     * 결제 링크 주소를 반환합니다. (관리자 상세 응답에만 싣는다)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return string 절대 주소
     */
    public function linkUrl(PersonalPayment $payment): string
    {
        return PersonalPaymentUrl::link((string) $payment->link_token_encrypted, true);
    }

    /**
     * 작성 화면 기본값을 반환합니다. (결제수단 목록·기본 기한·마일리지 사용 여부)
     *
     * @param  array<int, string>  $saved  수정 화면이면 저장된 수단
     * @return array<string, mixed> 기본값
     */
    public function formMeta(array $saved = []): array
    {
        $days = $this->defaultExpireDays();

        return [
            'payment_methods' => $this->methodPolicy->formOptions($saved),
            'creatable_method_count' => count($this->methodPolicy->creatableIds()),
            'default_expire_days' => $days,
            'default_expires_at' => TimezoneHelper::toSiteDateTimeString($this->defaultExpiresAt()),
            'mileage_enabled' => (bool) $this->settings->getSetting('mileage.enabled', false),
            'mileage_earn_rate' => (float) $this->settings->getSetting('mileage.default_earn_rate', 0),
            'amount_min' => 100,
            'amount_max' => 100000000,
            // 통화 단위는 쇼핑몰 통화 설정이 정한다 — 화면은 서식이 적용된 값을 그대로 보인다.
            'amount_min_formatted' => ecommerce_format_price(100),
            'amount_max_formatted' => ecommerce_format_price(100000000),
        ];
    }

    /**
     * 작성 화면의 기본 적립 마일리지를 계산합니다.
     *
     * @param  float  $amount  요청 금액
     * @return array{enabled: bool, amount: int} 계산 결과
     */
    public function mileageEarnPreview(float $amount): array
    {
        $enabled = (bool) $this->settings->getSetting('mileage.enabled', false);

        return ['enabled' => $enabled, 'amount' => $enabled ? $this->mileageService->previewPersonalPaymentEarn($amount) : 0];
    }

    /**
     * 복제(`?copy=`)용 값을 반환합니다. 기한은 기본값으로 둔다(만료·취소 건을 되살리지 않고 새로 받는 길).
     *
     * @param  PersonalPayment  $source  원본
     * @return array<string, mixed> 작성 화면 초기값
     */
    public function copyPayload(PersonalPayment $source): array
    {
        $source->loadMissing(['user', 'order']);

        return [
            'recipient_type' => $source->user_id !== null ? 'member' : 'guest',
            'user_uuid' => $source->user?->uuid,
            'user_label' => $source->user?->name,
            'recipient_name' => $source->recipient_name,
            'recipient_phone' => $source->recipient_phone,
            'recipient_email' => $source->recipient_email,
            'title' => $source->title,
            'content' => $source->content,
            'amount' => (int) round((float) $source->amount),
            'tax_type' => $source->tax_type?->value,
            'allowed_payment_methods' => array_values(array_intersect((array) $source->allowed_payment_methods, $this->methodPolicy->creatableIds())),
            'order_number' => $source->order?->order_number,
            'expires_at' => TimezoneHelper::toSiteDateTimeString($this->defaultExpiresAt()),
            'allow_mileage_use' => (bool) $source->allow_mileage_use,
            'mileage_earn_amount' => (int) round((float) $source->mileage_earn_amount),
        ];
    }

    /**
     * 주문에서 만들기(`?order=`)용 값을 반환합니다. (S14)
     *
     * @param  string  $orderNumber  주문 번호
     * @return array<string, mixed>|null 작성 화면 초기값 (주문이 없으면 null)
     */
    public function orderPrefill(string $orderNumber): ?array
    {
        $order = $this->orderRepository->findByOrderNumber($orderNumber);

        if ($order === null) {
            return null;
        }

        $order->loadMissing(['user', 'shippingAddress']);
        $address = $order->shippingAddress;
        $user = $order->user;

        return [
            'recipient_type' => $user !== null ? 'member' : 'guest',
            'user_uuid' => $user?->uuid,
            'user_label' => $user?->name,
            'recipient_name' => (string) ($order->getOrdererName() ?? $user?->name ?? ''),
            'recipient_phone' => preg_replace('/\D/', '', (string) ($address?->orderer_phone ?? '')),
            'recipient_email' => $address?->orderer_email ?? $user?->email,
            'title' => __('sirsoft-ecommerce::messages.personal_payment.order_default_title', ['order_number' => $order->order_number]),
            'order_number' => $order->order_number,
            'order_summary' => [
                'order_number' => $order->order_number,
                'orderer_name' => $order->getOrdererName(),
                'total_amount' => (float) $order->total_amount,
                'total_amount_formatted' => ecommerce_format_price((float) $order->total_amount),
                'ordered_at' => TimezoneHelper::toSiteDateTimeString($order->ordered_at),
            ],
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 생성·수정
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * 개인결제를 만듭니다.
     *
     * @param  array<string, mixed>  $data  검증된 입력
     * @param  int|null  $adminId  만든 관리자 ID
     * @return PersonalPayment 만든 개인결제
     *
     * @throws PersonalPaymentException 작성 가능 수단 없음·허용 안 된 수단·회원/주문 없음
     */
    public function create(array $data, ?int $adminId): PersonalPayment
    {
        HookManager::doAction('sirsoft-ecommerce.personal_payment.before_create', $data);

        $attributes = $this->buildAttributes($data, null);
        $token = $this->newToken();

        $payment = DB::transaction(function () use ($attributes, $token, $adminId) {
            return $this->repository->create($attributes + [
                'payment_number' => $this->sequenceService->generateCode(SequenceType::PERSONAL_PAYMENT),
                'status' => PersonalPaymentStatusEnum::PENDING,
                'currency' => $this->defaultCurrency(),
                'link_token_hash' => hash('sha256', $token),
                'link_token_encrypted' => $token,
                'created_by' => $adminId,
                'updated_by' => $adminId,
            ]);
        });

        HookManager::doAction('sirsoft-ecommerce.personal_payment.after_create', $payment);

        return $payment;
    }

    /**
     * 개인결제를 고칩니다. (S4)
     *
     * 결제 대기이고 결제 진행 중이 아닐 때만 고친다. 낙관적 잠금은 수정 화면이 받은 `updated_at` 을 본문의
     * `expected_updated_at` 으로 보내 대조한다. 링크(토큰)는 그대로이고 고객에게 자동으로 다시 알리지 않는다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  array<string, mixed>  $data  검증된 입력
     * @param  int|null  $adminId  고친 관리자 ID
     * @return array{payment: PersonalPayment, changed_fields: array<int, string>, dropped_methods: array<int, string>, customer_visible_changed: bool, recipient_changed: bool} 결과
     *
     * @throws PersonalPaymentException 수정 불가·낡은 화면·검증 실패
     */
    public function update(PersonalPayment $payment, array $data, ?int $adminId): array
    {
        HookManager::doAction('sirsoft-ecommerce.personal_payment.before_update', $payment, $data);

        $result = DB::transaction(function () use ($payment, $data, $adminId) {
            $locked = $this->repository->findForUpdate((int) $payment->id) ?? $payment;

            $this->assertEditable($locked);

            $expected = $data['expected_updated_at'] ?? null;
            if ($expected !== null && $expected !== '' && $locked->updated_at !== null
                // audit:allow datetime-display-user-timezone reason: 낙관적 잠금 비교값(UTC 기계값) — 화면에 표시하지 않는다
                && Carbon::parse((string) $expected)->utc()->format('Y-m-d H:i:s') !== $locked->updated_at->copy()->utc()->format('Y-m-d H:i:s')) {
                throw PersonalPaymentException::of('stale', 409);
            }

            $before = $this->snapshotForCompare($locked);
            $dropped = [];
            $attributes = $this->buildAttributes($data, $locked, $dropped);
            $attributes['updated_by'] = $adminId;
            // 잠금 값(updated_at)은 초 단위다 — 같은 초 안의 두 저장이 같은 값을 남기면 낡은 화면의 저장을 가려내지 못한다.
            // 저장할 때마다 이전 값보다 반드시 커지게 한다(같은 초면 1초 뒤로).
            $now = Carbon::now();
            if ($locked->updated_at !== null && $now->copy()->startOfSecond()->lte($locked->updated_at)) {
                $now = $locked->updated_at->copy()->addSecond();
            }
            $locked->updated_at = $now; // 채울 수 있는 칸이 아니므로 모델에 직접 둔다(저장 때 그대로 쓴다)

            $updated = $this->repository->update($locked, $attributes);
            $after = $this->snapshotForCompare($updated);

            $changed = array_values(array_keys(array_filter($after, fn ($value, $key) => ($before[$key] ?? null) !== $value, ARRAY_FILTER_USE_BOTH)));

            return [
                'payment' => $updated,
                'changed_fields' => $changed,
                'dropped_methods' => $dropped,
                'before' => $before,
                'after' => $after,
            ];
        });

        $changed = $result['changed_fields'];
        $customerVisible = array_values(array_intersect($changed, self::CUSTOMER_VISIBLE_FIELDS)) !== [];
        $recipientChanged = array_values(array_intersect($changed, self::RECIPIENT_FIELDS)) !== [];

        if ($changed !== []) {
            HookManager::doAction(
                'sirsoft-ecommerce.personal_payment.after_update',
                $result['payment'],
                $this->describeChanges($result['before'], $result['after'], $changed),
            );
        }

        return [
            'payment' => $result['payment'],
            'changed_fields' => $changed,
            'dropped_methods' => $result['dropped_methods'],
            'customer_visible_changed' => $customerVisible,
            'recipient_changed' => $recipientChanged,
        ];
    }

    /**
     * 수정할 수 있는지 판정해 막힌 사유를 돌려줍니다. (상세 응답의 `edit_block_reason`)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return string|null 막힌 사유 코드 (고칠 수 있으면 null)
     */
    public function editBlockReason(PersonalPayment $payment): ?string
    {
        if ($payment->status !== PersonalPaymentStatusEnum::PENDING) {
            return 'status_'.$payment->status->value;
        }

        if ($payment->isPaymentInProgress()) {
            return 'in_progress';
        }

        return null;
    }

    /**
     * 수정 가능 상태인지 확인합니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return void
     *
     * @throws PersonalPaymentException 409 not_editable
     */
    private function assertEditable(PersonalPayment $payment): void
    {
        $reason = $this->editBlockReason($payment);

        if ($reason !== null) {
            throw PersonalPaymentException::of('not_editable', 409, [], ['reason' => $reason, 'status' => $payment->status->value]);
        }
    }

    /**
     * 입력에서 저장할 칸을 만듭니다. (생성·수정 공용)
     *
     * @param  array<string, mixed>  $data  검증된 입력
     * @param  PersonalPayment|null  $existing  수정 대상 (생성이면 null)
     * @param  array<int, string>  $dropped  수정 때 조용히 뺀 수단 (출력)
     * @return array<string, mixed> 저장할 칸
     *
     * @throws PersonalPaymentException 검증 실패
     */
    private function buildAttributes(array $data, ?PersonalPayment $existing, array &$dropped = []): array
    {
        $creatable = $this->methodPolicy->creatableIds();

        if ($creatable === []) {
            throw PersonalPaymentException::of('no_available_payment_method', 422);
        }

        $requested = array_values(array_unique(array_filter((array) ($data['allowed_payment_methods'] ?? []), 'is_string')));
        $saved = $existing !== null ? (array) $existing->allowed_payment_methods : [];
        $methods = [];

        foreach ($requested as $method) {
            if (in_array($method, $creatable, true)) {
                $methods[] = $method;
            } elseif (in_array($method, $saved, true)) {
                // 저장된 수단이 그사이 설정·주문 결제수단에서 빠졌으면 422 대신 조용히 빼고 알린다(S4).
                $dropped[] = $method;
            } else {
                throw PersonalPaymentException::of('payment_method_not_allowed', 422, ['method' => $method], ['field' => 'allowed_payment_methods', 'method' => $method]);
            }
        }

        // 수정 화면은 잠금 줄(빠진 수단)을 보내지 않는다 — 저장값에 있는데 이번에 빠진 것도 dropped 로 알린다.
        foreach ($saved as $method) {
            if (! in_array($method, $creatable, true) && ! in_array($method, $dropped, true) && ! in_array($method, $requested, true)) {
                $dropped[] = $method;
            }
        }

        if ($methods === []) {
            throw PersonalPaymentException::of('payment_methods_required', 422, [], ['field' => 'allowed_payment_methods']);
        }

        $isMember = ($data['recipient_type'] ?? 'guest') === 'member';
        $userId = null;

        if ($isMember) {
            $user = $this->userRepository->findByUuid((string) ($data['user_uuid'] ?? ''));
            if (! $user instanceof User) {
                throw PersonalPaymentException::of('member_not_found', 422, [], ['field' => 'user_uuid']);
            }
            $userId = (int) $user->id;
        }

        $orderId = null;
        if (! empty($data['order_number'])) {
            $order = $this->orderRepository->findByOrderNumber((string) $data['order_number']);
            if ($order === null) {
                throw PersonalPaymentException::of('order_not_found', 422, [], ['field' => 'order_number']);
            }
            $orderId = (int) $order->id;
        }

        $amount = (float) $data['amount'];
        $mileageEnabled = (bool) $this->settings->getSetting('mileage.enabled', false);
        $allowUse = $isMember && $mileageEnabled && (bool) ($data['allow_mileage_use'] ?? false);
        $earn = $isMember && $mileageEnabled ? max(0.0, min($amount, (float) ($data['mileage_earn_amount'] ?? 0))) : 0.0;

        // 받는 사람을 다른 회원·비회원으로 바꾸면 마일리지 두 값을 초기화한다(4-N 공통).
        if ($existing !== null && $existing->user_id !== null && $existing->user_id !== $userId) {
            $allowUse = false;
            $earn = 0.0;
        }

        return [
            'title' => trim((string) $data['title']),
            'content' => isset($data['content']) && trim((string) $data['content']) !== '' ? (string) $data['content'] : null,
            'amount' => $amount,
            'tax_type' => PersonalPaymentTaxTypeEnum::tryFrom((string) ($data['tax_type'] ?? 'taxable')) ?? PersonalPaymentTaxTypeEnum::TAXABLE,
            'user_id' => $userId,
            'recipient_name' => trim((string) $data['recipient_name']),
            'recipient_phone' => preg_replace('/\D/', '', (string) $data['recipient_phone']),
            'recipient_email' => isset($data['recipient_email']) && trim((string) $data['recipient_email']) !== '' ? trim((string) $data['recipient_email']) : null,
            'recipient_locale' => $data['recipient_locale'] ?? ($existing?->recipient_locale ?? app()->getLocale()),
            'order_id' => $orderId,
            'allowed_payment_methods' => $methods,
            'expires_at' => $this->parseSiteDateTime((string) $data['expires_at']),
            'admin_memo' => array_key_exists('admin_memo', $data) ? ($data['admin_memo'] !== null && trim((string) $data['admin_memo']) !== '' ? (string) $data['admin_memo'] : null) : $existing?->admin_memo,
            'allow_mileage_use' => $allowUse,
            'mileage_earn_amount' => $earn,
        ];
    }

    /**
     * 변경 비교용 값을 만듭니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return array<string, mixed> 칸 => 비교값
     */
    private function snapshotForCompare(PersonalPayment $payment): array
    {
        $methods = (array) $payment->allowed_payment_methods;
        sort($methods);

        return [
            'user_id' => $payment->user_id,
            'recipient_name' => (string) $payment->recipient_name,
            'recipient_phone' => (string) $payment->recipient_phone,
            'recipient_email' => (string) ($payment->recipient_email ?? ''),
            'title' => (string) $payment->title,
            'content' => (string) ($payment->content ?? ''),
            'amount' => number_format((float) $payment->amount, 2, '.', ''),
            'tax_type' => $payment->tax_type?->value,
            // audit:allow datetime-display-user-timezone reason: 변경 감지용 비교 스냅숏(UTC 기계값) — 화면에 표시하지 않는다
            'expires_at' => $payment->expires_at?->copy()->utc()->format('Y-m-d H:i:s'),
            'allowed_payment_methods' => implode(',', $methods),
            'order_id' => $payment->order_id,
            'admin_memo' => (string) ($payment->admin_memo ?? ''),
            'allow_mileage_use' => (bool) $payment->allow_mileage_use,
            'mileage_earn_amount' => number_format((float) $payment->mileage_earn_amount, 2, '.', ''),
        ];
    }

    /**
     * 활동 로그용 바뀐 칸 전→후 목록을 만듭니다. (휴대폰·이메일은 가린 값)
     *
     * @param  array<string, mixed>  $before  전
     * @param  array<string, mixed>  $after  후
     * @param  array<int, string>  $changed  바뀐 칸
     * @return array<int, array{field: string, old: mixed, new: mixed}> 바뀐 칸 목록
     */
    private function describeChanges(array $before, array $after, array $changed): array
    {
        $mask = fn (string $field, mixed $value) => match ($field) {
            'recipient_phone' => PersonalPaymentNotificationData::maskPhone((string) $value),
            'recipient_email' => PersonalPaymentNotificationData::maskEmail((string) $value),
            default => $value,
        };

        return array_map(fn (string $field) => [
            'field' => $field,
            'old' => $mask($field, $before[$field] ?? null),
            'new' => $mask($field, $after[$field] ?? null),
        ], $changed);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 취소·삭제·링크·메모
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * 결제 전 개인결제를 취소합니다. (가상계좌 입금 대기면 PG 계좌를 닫은 뒤)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  int|null  $adminId  관리자 ID
     * @return PersonalPayment 취소된 개인결제
     *
     * @throws PersonalPaymentException 취소할 수 없는 상태·결제 진행 중·PG 계좌 닫기 실패
     */
    public function cancel(PersonalPayment $payment, ?int $adminId): PersonalPayment
    {
        $cancelled = DB::transaction(function () use ($payment) {
            $locked = $this->repository->findForUpdate((int) $payment->id) ?? $payment;

            if (! $locked->status->isOpen()) {
                throw PersonalPaymentException::of('not_cancellable', 409, [], ['reason' => 'status_'.$locked->status->value]);
            }

            if ($locked->isPaymentInProgress()) {
                throw PersonalPaymentException::of('not_cancellable', 409, [], ['reason' => 'in_progress']);
            }

            $this->closeOpenTransactions($locked, PersonalPaymentTransactionStatusEnum::CANCELLED, 'cancelled');

            return $this->repository->update($locked, [
                'status' => PersonalPaymentStatusEnum::CANCELLED,
                'cancelled_at' => now(),
            ]);
        });

        HookManager::doAction('sirsoft-ecommerce.personal_payment.after_cancel', $cancelled, $adminId);

        return $cancelled;
    }

    /**
     * 열린 거래(진행 중·입금 대기)를 닫고 보류 마일리지를 돌려줍니다. (취소·만료 공용, 잠금 안에서 부른다)
     *
     * 가상계좌 입금 대기 거래는 PG 계좌를 먼저 닫는다 — 닫지 못하면 예외로 전체를 되돌린다(고객이 그 계좌로 입금하면
     * 받을 곳이 없다).
     *
     * @param  PersonalPayment  $payment  잠긴 개인결제
     * @param  PersonalPaymentTransactionStatusEnum  $to  닫을 상태
     * @param  string  $reason  마일리지 복원 사유
     * @return void
     *
     * @throws PersonalPaymentException pg_close_failed
     */
    public function closeOpenTransactions(PersonalPayment $payment, PersonalPaymentTransactionStatusEnum $to, string $reason): void
    {
        foreach ($this->repository->openTransactions((int) $payment->id) as $transaction) {
            if ($transaction->status === PersonalPaymentTransactionStatusEnum::WAITING_DEPOSIT
                && $transaction->payment_method === 'vbank'
                && $transaction->pg_provider !== null) {
                $result = HookManager::applyFilters(
                    'sirsoft-ecommerce.personal_payment.close_vbank',
                    ['handled' => false, 'success' => false, 'error_code' => null, 'error_message' => null],
                    $payment,
                    $transaction,
                );

                if (! empty($result['handled']) && empty($result['success'])) {
                    Log::warning('[personal_payment] 가상계좌 닫기 실패', [
                        'payment_number' => $payment->payment_number,
                        'error_code' => $result['error_code'] ?? null,
                    ]);

                    throw PersonalPaymentException::of('pg_close_failed', 422, [], ['error_code' => $result['error_code'] ?? null]);
                }
            }

            $this->repository->updateTransaction($transaction, [
                'status' => $to,
                'cancelled_at' => now(),
            ]);

            if ((float) $transaction->mileage_amount > 0 && $payment->user_id !== null) {
                $this->mileageService->restoreForPersonalPayment((int) $payment->user_id, (float) $transaction->mileage_amount, $payment, null, $reason);
            }
        }
    }

    /**
     * 개인결제를 삭제합니다. (결제 기록이 없는 건만, 소프트 삭제 — S5)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  int|null  $adminId  관리자 ID
     * @return void
     *
     * @throws PersonalPaymentException has_payment·in_progress
     */
    public function delete(PersonalPayment $payment, ?int $adminId): void
    {
        $this->assertDeletable($payment);

        DB::transaction(function () use ($payment) {
            $locked = $this->repository->findForUpdate((int) $payment->id) ?? $payment;
            $this->assertDeletable($locked);
            $this->closeOpenTransactions($locked, PersonalPaymentTransactionStatusEnum::CANCELLED, 'cancelled');
            $this->repository->delete($locked);
        });

        HookManager::doAction('sirsoft-ecommerce.personal_payment.after_delete', $payment, $adminId);
    }

    /**
     * 삭제할 수 없는 사유를 돌려줍니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return string|null 사유 코드 (지울 수 있으면 null)
     */
    public function deleteBlockReason(PersonalPayment $payment): ?string
    {
        if (! in_array($payment->status, [PersonalPaymentStatusEnum::PENDING, PersonalPaymentStatusEnum::EXPIRED, PersonalPaymentStatusEnum::CANCELLED], true)) {
            return 'has_payment';
        }

        if ($payment->isPaymentInProgress()) {
            return 'in_progress';
        }

        if ($this->repository->hasPaymentRecord((int) $payment->id)) {
            return 'has_payment';
        }

        return null;
    }

    /**
     * 삭제 가능 여부를 확인합니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return void
     *
     * @throws PersonalPaymentException 409
     */
    private function assertDeletable(PersonalPayment $payment): void
    {
        $reason = $this->deleteBlockReason($payment);

        if ($reason !== null) {
            throw PersonalPaymentException::of($reason === 'in_progress' ? 'not_deletable_in_progress' : 'not_deletable', 409, [], ['reason' => $reason]);
        }
    }

    /**
     * 결제 링크를 다시 만듭니다. (옛 링크는 404)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  int|null  $adminId  관리자 ID
     * @return PersonalPayment 새 토큰을 가진 개인결제
     */
    public function regenerateLink(PersonalPayment $payment, ?int $adminId): PersonalPayment
    {
        $token = $this->newToken();

        $updated = $this->repository->update($payment, [
            'link_token_hash' => hash('sha256', $token),
            'link_token_encrypted' => $token,
            'updated_by' => $adminId,
        ]);

        HookManager::doAction('sirsoft-ecommerce.personal_payment.after_regenerate_link', $updated, $adminId);

        return $updated;
    }

    /**
     * 관리 메모만 고칩니다. (어느 상태든)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  string|null  $memo  메모
     * @param  int|null  $adminId  관리자 ID
     * @return PersonalPayment 개인결제
     */
    public function updateMemo(PersonalPayment $payment, ?string $memo, ?int $adminId): PersonalPayment
    {
        $old = (string) ($payment->admin_memo ?? '');
        $memo = $memo !== null && trim($memo) !== '' ? $memo : null;

        $updated = $this->repository->update($payment, ['admin_memo' => $memo, 'updated_by' => $adminId]);

        if ($old !== (string) ($memo ?? '')) {
            HookManager::doAction('sirsoft-ecommerce.personal_payment.after_update_memo', $updated, $adminId);
        }

        return $updated;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 발송 (S17)
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * 발송 창에 그릴 채널 목록을 반환합니다.
     *
     * 채널마다 「그 알림 정의에 켜진 템플릿이 있다 + 채널이 살아 있다 + 그 채널 수신 주소가 있다」일 때만 고를 수 있다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return array<int, array{channel: string, available: bool, reason: ?string, address: ?string}> 채널 목록
     */
    public function sendChannels(PersonalPayment $payment): array
    {
        $channelService = app(NotificationChannelService::class);
        $recipient = $this->recipientFor($payment);
        // 문자·알림톡은 회원이면 회원 휴대폰, 비회원이면 개인결제에 적은 휴대폰으로 간다(문자 드라이버 계약).
        // 메일은 회원이면 회원 이메일, 비회원이면 적은 이메일이다.
        $email = $recipient instanceof User ? (string) ($recipient->email ?? '') : (string) ($payment->recipient_email ?? '');
        $phone = $recipient instanceof User ? (string) ($recipient->mobile ?? '') : (string) ($payment->recipient_phone ?? '');
        $rows = [];

        foreach (['mail', 'sms', 'alimtalk'] as $channel) {
            $address = match ($channel) {
                'mail' => $email !== '' ? PersonalPaymentNotificationData::maskEmail($email) : null,
                default => $phone !== '' ? PersonalPaymentNotificationData::maskPhone($phone) : null,
            };

            $reason = null;
            if (! $channelService->isChannelAvailable($channel)) {
                $reason = 'channel_unavailable';
            } elseif ($this->templates->getActiveByTypeAndChannel(PersonalPaymentNotificationData::TYPE_REQUESTED, $channel) === null) {
                $reason = 'template_inactive';
            } elseif ($address === null) {
                $reason = 'no_recipient_'.$channel;
            }

            $rows[] = ['channel' => $channel, 'available' => $reason === null, 'reason' => $reason, 'address' => $address];
        }

        return $rows;
    }

    /**
     * 결제 링크를 고른 채널로 즉시 보냅니다. (`personal_payment_requested`)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  array<int, string>  $channels  채널 (mail·sms·alimtalk)
     * @param  bool  $isUpdated  수정 뒤 다시 보내는지 (「요청 내용이 바뀌었습니다」 머리줄)
     * @param  int|null  $adminId  관리자 ID
     * @return array<int, array{channel: string, status: string, reason: ?string}> 채널별 결과
     */
    public function send(PersonalPayment $payment, array $channels, bool $isUpdated, ?int $adminId): array
    {
        $available = collect($this->sendChannels($payment))->keyBy('channel');
        $recipient = $this->recipientFor($payment);
        $data = app(PersonalPaymentNotificationData::class)->build(PersonalPaymentNotificationData::TYPE_REQUESTED, $payment, ['is_updated' => $isUpdated]);
        $results = [];

        foreach (array_values(array_unique($channels)) as $channel) {
            $row = $available->get($channel);

            if ($row === null || ! $row['available']) {
                $results[] = ['channel' => $channel, 'status' => DeliveryReport::SKIPPED, 'reason' => $row['reason'] ?? 'channel_unavailable'];

                continue;
            }

            $report = new DeliveryReport;

            try {
                $recipient->notifyNow((new GenericNotification(
                    type: PersonalPaymentNotificationData::TYPE_REQUESTED,
                    hookPrefix: 'sirsoft-ecommerce',
                    data: $data,
                    extensionType: 'module',
                    extensionIdentifier: 'sirsoft-ecommerce',
                    channel: $channel,
                ))->withDeliveryReport($report));

                $status = $report->statusFor($channel) ?? DeliveryReport::SKIPPED;
                $results[] = ['channel' => $channel, 'status' => $status, 'reason' => $status === DeliveryReport::SENT ? null : $report->reasonFor($channel)];
            } catch (\Throwable $e) {
                Log::warning('[personal_payment] 링크 발송 실패', ['payment_number' => $payment->payment_number, 'channel' => $channel, 'error' => $e->getMessage()]);
                $results[] = ['channel' => $channel, 'status' => DeliveryReport::FAILED, 'reason' => 'send_failed'];
            }
        }

        HookManager::doAction('sirsoft-ecommerce.personal_payment.after_send', $payment, $results, $isUpdated, $adminId);

        return $results;
    }

    /**
     * 받는 사람 수신자 객체를 만듭니다. (회원이면 회원, 아니면 비회원 — 이메일 또는 휴대폰)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return User|GuestNotifiable 수신자
     */
    public function recipientFor(PersonalPayment $payment): User|GuestNotifiable
    {
        if ($payment->user_id !== null) {
            $user = $this->userRepository->findById((int) $payment->user_id);
            if ($user instanceof User) {
                return $user;
            }
        }

        return new GuestNotifiable(
            $payment->recipient_email ?: null,
            $payment->recipient_name,
            $payment->recipient_locale,
            GuestNotifiable::normalizePhone($payment->recipient_phone),
        );
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 일괄 처리 (D10)
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * 일괄 처리 대상과 건너뛸 건을 미리 셉니다. (확인 창)
     *
     * @param  string  $action  send·cancel·delete·extend
     * @param  array<int, string>  $numbers  번호 목록
     * @return array{target: int, skipped: array<int, array{payment_number: string, reason: string}>} 미리보기
     */
    public function bulkPreview(string $action, array $numbers): array
    {
        $payments = $this->repository->findManyByNumbers($numbers)->keyBy('payment_number');
        $skipped = [];
        $target = 0;

        foreach ($numbers as $number) {
            $payment = $payments->get($number);
            $reason = $payment === null ? 'not_found' : $this->bulkSkipReason($action, $payment);

            if ($reason === null) {
                $target++;
            } else {
                $skipped[] = ['payment_number' => $number, 'reason' => $reason];
            }
        }

        return ['target' => $target, 'skipped' => $skipped];
    }

    /**
     * 일괄 처리 한 건이 건너뛰어지는 사유를 돌려줍니다.
     *
     * @param  string  $action  동작
     * @param  PersonalPayment  $payment  개인결제
     * @return string|null 사유 (처리 대상이면 null)
     */
    private function bulkSkipReason(string $action, PersonalPayment $payment): ?string
    {
        return match ($action) {
            'send' => $payment->status === PersonalPaymentStatusEnum::PENDING ? null : 'not_pending',
            'cancel' => ! $payment->status->isOpen() ? 'not_cancellable' : ($payment->isPaymentInProgress() ? 'in_progress' : null),
            'delete' => $this->deleteBlockReason($payment),
            'extend' => match (true) {
                $payment->status === PersonalPaymentStatusEnum::EXPIRED || ($payment->status === PersonalPaymentStatusEnum::PENDING && $payment->isPastDue()) => 'expired',
                $payment->status === PersonalPaymentStatusEnum::WAITING_DEPOSIT => 'waiting_deposit',
                $payment->status !== PersonalPaymentStatusEnum::PENDING => 'not_pending',
                default => null,
            },
            default => 'unknown_action',
        };
    }

    /**
     * 일괄 처리를 실행합니다. 건마다 트랜잭션 하나이며, 조건이 안 맞는 건은 건너뛴다.
     *
     * @param  string  $action  send·cancel·delete·extend
     * @param  array<int, string>  $numbers  번호 목록
     * @param  array<string, mixed>  $options  channels(send)·expires_at(extend)
     * @param  int|null  $adminId  관리자 ID
     * @return array{processed: int, skipped: array<int, array{payment_number: string, reason: string}>} 결과
     */
    public function bulk(string $action, array $numbers, array $options, ?int $adminId): array
    {
        $payments = $this->repository->findManyByNumbers($numbers)->keyBy('payment_number');
        $processed = 0;
        $skipped = [];
        // 일괄 발송에서 한 채널만 건너뛴 건(다른 채널은 나감) — 건 단위 「처리 + 건너뜀 = 요청 수」를 지키려 따로 싣는다
        $channelSkipped = [];
        $expiresAt = $action === 'extend' ? $this->parseSiteDateTime((string) ($options['expires_at'] ?? '')) : null;

        foreach (array_values(array_unique($numbers)) as $number) {
            $payment = $payments->get($number);
            $reason = $payment === null ? 'not_found' : $this->bulkSkipReason($action, $payment);

            if ($reason !== null) {
                $skipped[] = ['payment_number' => $number, 'reason' => $reason];

                continue;
            }

            try {
                match ($action) {
                    'send' => $this->bulkSendOne($payment, (array) ($options['channels'] ?? []), $adminId, $channelSkipped),
                    'cancel' => $this->cancel($payment, $adminId),
                    'delete' => $this->delete($payment, $adminId),
                    'extend' => $this->extend($payment, $expiresAt, $adminId),
                };
                $processed++;
            } catch (PersonalPaymentException $e) {
                $skipped[] = ['payment_number' => $number, 'reason' => $e->getErrorCode() === 'pg_close_failed' ? 'pg_close_failed' : ($e->getData()['reason'] ?? $e->getErrorCode())];
            }
        }

        HookManager::doAction('sirsoft-ecommerce.personal_payment.after_bulk', $action, $processed, $skipped, $adminId);

        return $action === 'send'
            ? ['processed' => $processed, 'skipped' => $skipped, 'channel_skipped' => $channelSkipped]
            : ['processed' => $processed, 'skipped' => $skipped];
    }

    /**
     * 일괄 발송 한 건 — 채널별로 수신 주소가 없으면 그 채널만 건너뛴다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  array<int, string>  $channels  채널
     * @param  int|null  $adminId  관리자 ID
     * @param  array<int, array<string, string|null>>  $channelSkipped  채널만 건너뛴 목록 (다른 채널은 나간 건)
     * @return void
     */
    private function bulkSendOne(PersonalPayment $payment, array $channels, ?int $adminId, array &$channelSkipped): void
    {
        $results = $this->send($payment, $channels, false, $adminId);
        $noAddress = array_values(array_filter($results, fn (array $r) => $r['status'] !== DeliveryReport::SENT
            && is_string($r['reason']) && str_starts_with($r['reason'], 'no_recipient_')));

        // 고른 채널 모두 받는 주소가 없으면 그 건은 「처리」가 아니다 — 건 단위 건너뜀(D10 「처리 N건 · 건너뜀 M건」, 처리 + 건너뜀 = 요청 수)
        if ($results !== [] && count($noAddress) === count($results)) {
            throw PersonalPaymentException::of('no_recipient', 422, [], ['reason' => (string) $noAddress[0]['reason']]);
        }

        foreach ($noAddress as $result) {
            $channelSkipped[] = ['payment_number' => $payment->payment_number, 'channel' => $result['channel'] ?? null, 'reason' => $result['reason']];
        }
    }

    /**
     * 결제 대기 건의 기한을 연장합니다. (일괄 기한 연장)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  Carbon  $expiresAt  새 기한 (UTC)
     * @param  int|null  $adminId  관리자 ID
     * @return PersonalPayment 개인결제
     */
    private function extend(PersonalPayment $payment, Carbon $expiresAt, ?int $adminId): PersonalPayment
    {
        $before = $payment->expires_at?->copy();

        $updated = DB::transaction(function () use ($payment, $expiresAt, $adminId) {
            $locked = $this->repository->findForUpdate((int) $payment->id) ?? $payment;

            if ($locked->status !== PersonalPaymentStatusEnum::PENDING || $locked->isPastDue()) {
                throw PersonalPaymentException::of('not_extendable', 409, [], ['reason' => 'expired']);
            }

            return $this->repository->update($locked, ['expires_at' => $expiresAt, 'updated_by' => $adminId]);
        });

        HookManager::doAction('sirsoft-ecommerce.personal_payment.after_update', $updated, [[
            'field' => 'expires_at',
            // audit:allow datetime-display-user-timezone reason: 활동 로그 변경값은 UTC 기계값으로 저장하고 표시 시점(활동 로그 리소스)에 시간대를 바꾼다
            'old' => $before?->utc()->format('Y-m-d H:i:s'),
            // audit:allow datetime-display-user-timezone reason: 활동 로그 변경값은 UTC 기계값으로 저장하고 표시 시점(활동 로그 리소스)에 시간대를 바꾼다
            'new' => $expiresAt->copy()->utc()->format('Y-m-d H:i:s'),
        ]]);

        return $updated;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 만료 (스케줄)
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * 기한이 지난 열린 건을 만료 처리합니다. (스케줄 `expire-personal-payments`)
     *
     * 결제 진행 중(결제 시작 10분 이내)인 건은 다음 회차로 미룬다. 가상계좌 입금 대기는 PG 계좌를 닫은 뒤 만료하고,
     * 닫지 못하면 그 건만 남긴다. 상태가 `expired` 로 바뀐 그 순간에만 훅을 내므로 다시 돌려도 알림이 두 번 나가지 않는다.
     *
     * @param  int  $limit  한 회차 최대 건수
     * @param  bool  $dryRun  대상만 세고 바꾸지 않는다
     * @return array{expired: int, deferred: int, failed: int} 결과
     */
    public function expireDue(int $limit = 500, bool $dryRun = false): array
    {
        $result = ['expired' => 0, 'deferred' => 0, 'failed' => 0];

        foreach ($this->repository->listPastDueOpen(now(), $limit) as $payment) {
            if ($payment->isPaymentInProgress()) {
                $result['deferred']++;

                continue;
            }

            if ($dryRun) {
                $result['expired']++;

                continue;
            }

            try {
                $expired = DB::transaction(function () use ($payment) {
                    $locked = $this->repository->findForUpdate((int) $payment->id);

                    if ($locked === null || ! $locked->status->isOpen() || ! $locked->isPastDue() || $locked->isPaymentInProgress()) {
                        return null;
                    }

                    $this->closeOpenTransactions($locked, PersonalPaymentTransactionStatusEnum::EXPIRED, 'expired');

                    return $this->repository->update($locked, [
                        'status' => PersonalPaymentStatusEnum::EXPIRED,
                        'expired_at_marked' => now(),
                    ]);
                });
            } catch (\Throwable $e) {
                Log::warning('[personal_payment] 만료 처리 실패', ['payment_number' => $payment->payment_number, 'error' => $e->getMessage()]);
                $result['failed']++;

                continue;
            }

            if ($expired !== null) {
                $result['expired']++;
                HookManager::doAction('sirsoft-ecommerce.personal_payment.after_expire', $expired);
            }
        }

        return $result;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 도움 메서드
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * 기본 유효 기간(일)을 반환합니다. (설정 1~90, 기본 7)
     *
     * @return int 일수
     */
    public function defaultExpireDays(): int
    {
        $days = (int) $this->settings->getSetting('order_settings.personal_payment.default_expire_days', 7);

        // audit:allow service-config-value-clamp 상한은 이름 있는 상수(MAX_EXTEND_DAYS, 설정 검증 1~90 과 같은 값)이고 7 은 설정이 비었을 때의 기본값이다 — 저장값이 범위를 벗어난 경우의 방어
        return max(1, min(self::MAX_EXTEND_DAYS, $days ?: 7));
    }

    /**
     * 기본 기한(지금 + 기본 유효 기간 뒤 사이트 시간대 23:59:59)을 UTC 로 반환합니다. (S6)
     *
     * @return Carbon UTC 시각
     */
    public function defaultExpiresAt(): Carbon
    {
        $tz = TimezoneHelper::getSiteTimezone() ?: 'UTC';

        // audit:allow datetime-display-user-timezone reason: 사이트 시간대의 하루 끝을 만든 뒤 UTC 로 저장하는 기계값
        return Carbon::now($tz)->addDays($this->defaultExpireDays())->endOfDay()->utc();
    }

    /**
     * 사이트 시간대 날짜·시각 문자열을 UTC Carbon 으로 바꿉니다.
     *
     * @param  string  $value  `Y-m-d H:i` 또는 `Y-m-d H:i:s` (사이트 시간대)
     * @return Carbon UTC 시각
     */
    public function parseSiteDateTime(string $value): Carbon
    {
        $tz = TimezoneHelper::getSiteTimezone() ?: 'UTC';
        $parsed = Carbon::parse($value, $tz);

        // 분까지만 받은 기한은 그 분의 끝(59초)까지 결제할 수 있게 한다.
        if (preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}$/', trim($value)) === 1) {
            $parsed->second(59);
        }

        return $parsed->utc();
    }

    /**
     * 사이트 기본 통화를 반환합니다. (S9 — 개인결제는 기본 통화 하나)
     *
     * @return string 통화 코드
     */
    public function defaultCurrency(): string
    {
        return (string) ($this->settings->getSetting('language_currency.default_currency') ?: 'KRW');
    }

    /**
     * 추측할 수 없는 링크 토큰을 만듭니다. (32바이트 난수 base64url, 43자 — S2)
     *
     * @return string 토큰
     */
    private function newToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }
}
