<?php

declare(strict_types=1);

namespace Modules\Sirsoft\Ecommerce\Support;

use App\Helpers\TimezoneHelper;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentRefund;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\PaymentMethodResolver;

/**
 * 개인결제 알림 7종의 변수·수신 컨텍스트 (단일 출처)
 *
 * 훅으로 나가는 알림(`EcommerceNotificationDataListener`)과 관리자 발송 창의 즉시 발송(`PersonalPaymentService::send`)이
 * 같은 변수를 쓴다 — 두 곳이 따로 만들면 같은 템플릿이 경로마다 다른 값을 그린다.
 *
 * 결제 링크(`payment_link`)는 요청·입금 대기 알림에만 싣는다. 완료·환불·만료 알림에는 넣지 않는다(링크가 전달돼도
 * 그 알림으로 결제 화면에 들어갈 이유가 없다).
 */
final class PersonalPaymentNotificationData
{
    public const TYPE_REQUESTED = 'personal_payment_requested';

    public const TYPE_AWAITING_DEPOSIT = 'personal_payment_awaiting_deposit';

    public const TYPE_PAID = 'personal_payment_paid';

    public const TYPE_PAID_ADMIN = 'personal_payment_paid_admin';

    public const TYPE_REFUNDED = 'personal_payment_refunded';

    public const TYPE_EXPIRED = 'personal_payment_expired';

    public const TYPE_EXPIRED_ADMIN = 'personal_payment_expired_admin';

    /** 알림 정의 7종 */
    public const TYPES = [
        self::TYPE_REQUESTED,
        self::TYPE_AWAITING_DEPOSIT,
        self::TYPE_PAID,
        self::TYPE_PAID_ADMIN,
        self::TYPE_REFUNDED,
        self::TYPE_EXPIRED,
        self::TYPE_EXPIRED_ADMIN,
    ];

    /** 결제 링크를 싣는 알림 */
    private const WITH_LINK = [self::TYPE_REQUESTED, self::TYPE_AWAITING_DEPOSIT];

    /**
     * @param  EcommerceSettingsService  $settings  쇼핑몰 설정 (상점 이름)
     * @param  PaymentMethodResolver  $methods  결제수단 이름
     */
    public function __construct(
        private EcommerceSettingsService $settings,
        private PaymentMethodResolver $methods,
    ) {}

    /**
     * 알림 변수를 만듭니다.
     *
     * @param  string  $type  알림 유형
     * @param  PersonalPayment  $payment  개인결제
     * @param  array<string, mixed>  $extra  추가 값 (is_updated·refund·transaction·deposit_after_close·mileage_*)
     * @return array<string, mixed> 변수
     */
    public function build(string $type, PersonalPayment $payment, array $extra = []): array
    {
        $payment->loadMissing('transactions');
        $currency = (string) ($payment->currency ?: 'KRW');
        $transaction = $extra['transaction'] ?? null;
        if (! $transaction instanceof PersonalPaymentTransaction) {
            $transaction = $payment->transactions->first(fn (PersonalPaymentTransaction $t) => $t->isPaid())
                ?? $payment->transactions->sortByDesc('id')->first();
        }
        $refund = $extra['refund'] ?? null;

        $isUpdated = (bool) ($extra['is_updated'] ?? false);
        $locale = $payment->recipient_locale ?: app()->getLocale();

        $data = [
            'name' => (string) $payment->recipient_name,
            'app_name' => (string) config('app.name'),
            'site_name' => (string) ($this->settings->getSetting('basic_info.shop_name') ?: config('app.name')),
            'is_updated' => $isUpdated ? 'Y' : '',
            'updated_notice' => $isUpdated ? __('sirsoft-ecommerce::messages.personal_payment.updated_notice', [], $locale).' ' : '',
            'payment_number' => (string) $payment->payment_number,
            'title' => (string) $payment->title,
            'amount' => ecommerce_format_price((float) $payment->amount, $currency),
            'expires_at' => (string) (TimezoneHelper::toSiteDateTimeString($payment->expires_at) ?? ''),
            'recipient_name' => (string) $payment->recipient_name,
            'payment_method' => $transaction instanceof PersonalPaymentTransaction ? $this->methods->label((string) $transaction->payment_method) : '',
            'paid_at' => (string) (TimezoneHelper::toSiteDateTimeString($payment->paid_at) ?? ''),
            'vbank_name' => (string) ($transaction?->vbank_name ?? ($transaction?->deposit_bank_account['bank_name'] ?? '')),
            'vbank_number' => (string) ($transaction?->vbank_number ?? ($transaction?->deposit_bank_account['account_number'] ?? '')),
            'vbank_holder' => (string) ($transaction?->vbank_holder ?? ($transaction?->deposit_bank_account['account_holder'] ?? '')),
            'vbank_due_at' => (string) (TimezoneHelper::toSiteDateTimeString($transaction?->vbank_due_at) ?? ''),
            'deposit_amount' => $transaction instanceof PersonalPaymentTransaction ? ecommerce_format_price((float) $transaction->pg_amount, $currency) : '',
            'refund_amount' => $refund instanceof PersonalPaymentRefund ? ecommerce_format_price((float) $refund->amount, $currency) : '',
            'refunded_total' => ecommerce_format_price((float) $payment->refunded_amount, $currency),
            'mileage_earned' => (string) ($extra['mileage_earned'] ?? ''),
            'mileage_reclaimed' => (string) ($extra['mileage_reclaimed'] ?? ''),
            'deposit_after_close' => (bool) ($extra['deposit_after_close'] ?? false) ? 'Y' : '',
            'payment_link' => in_array($type, self::WITH_LINK, true) ? PersonalPaymentUrl::link((string) $payment->link_token_encrypted, true) : '',
            'mypage_link' => PersonalPaymentUrl::mypage(true),
            'admin_link' => in_array($type, [self::TYPE_PAID_ADMIN, self::TYPE_EXPIRED_ADMIN], true) ? PersonalPaymentUrl::adminDetail((string) $payment->payment_number, true) : '',
        ];

        // 비회원 SMS·알림톡이 읽는 번호 (회원은 회원 휴대폰을 쓴다 — 문자 드라이버 계약)
        if ($payment->user_id === null) {
            $data['_recipient_phone'] = (string) $payment->recipient_phone;
        }

        return $data;
    }

    /**
     * 고객 알림의 수신 컨텍스트를 만듭니다. (회원 = trigger_user_id, 비회원 = guest_recipient{email, phone, name, locale})
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return array<string, mixed> 컨텍스트
     */
    public function customerContext(PersonalPayment $payment): array
    {
        $context = [
            'trigger_user_id' => $payment->user_id,
            'trigger_user' => $payment->user_id !== null ? $payment->user : null,
            'payment_number' => $payment->payment_number,
        ];

        if ($payment->user_id === null) {
            $context['guest_recipient'] = [
                'email' => (string) ($payment->recipient_email ?? ''),
                'phone' => (string) $payment->recipient_phone,
                'name' => (string) $payment->recipient_name,
                'locale' => $payment->recipient_locale,
            ];
        }

        return $context;
    }

    /**
     * 휴대폰 번호를 가립니다. (010-****-5678)
     *
     * @param  string  $phone  번호
     * @return string 가린 번호
     */
    public static function maskPhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';

        if (strlen($digits) < 7) {
            return $digits === '' ? '' : str_repeat('*', strlen($digits));
        }

        return substr($digits, 0, 3).'-****-'.substr($digits, -4);
    }

    /**
     * 이메일을 가립니다. (ho***@example.com)
     *
     * @param  string  $email  이메일
     * @return string 가린 이메일
     */
    public static function maskEmail(string $email): string
    {
        if ($email === '' || ! str_contains($email, '@')) {
            return $email === '' ? '' : '***';
        }

        [$local, $domain] = explode('@', $email, 2);

        return mb_substr($local, 0, min(2, mb_strlen($local))).'***@'.$domain;
    }

    /**
     * 이름 가운데를 가립니다. (홍*동, 홍* , J***n)
     *
     * @param  string  $name  이름
     * @return string 가린 이름
     */
    public static function maskName(string $name): string
    {
        $name = trim($name);
        $length = mb_strlen($name);

        if ($length <= 1) {
            return $name === '' ? '' : '*';
        }

        if ($length === 2) {
            return mb_substr($name, 0, 1).'*';
        }

        return mb_substr($name, 0, 1).str_repeat('*', $length - 2).mb_substr($name, -1);
    }
}
