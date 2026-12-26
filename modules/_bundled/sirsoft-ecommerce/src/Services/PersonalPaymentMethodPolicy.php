<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;

/**
 * 개인결제 결제수단 세 겹 거르기 (S8)
 *
 * ① 설정(D11) `order_settings.personal_payment.payment_methods` — 운영자가 개인결제에 허용한 수단
 * ② 작성 화면 — ① ∩ 주문 결제수단에서 켜진 수단 ∩ 고객 선택 가능(마일리지·예치금·무료 제외)
 * ③ 결제 화면 — 건별 저장값 ∩ **지금의** ② ∩ 통화 허용 ∩ 수단별 최소 금액
 *
 * 운영자가 설정이나 주문 결제수단에서 수단을 빼면 이미 보낸 링크의 결제 화면에서도 자동으로 빠진다 — ③ 이
 * 저장값이 아니라 지금의 설정으로 다시 거르기 때문이다.
 */
class PersonalPaymentMethodPolicy
{
    /** 개인결제에서 쓰지 않는 수단 — 내부 전용(포인트·예치금·무료)은 고객 선택 가능 판정이 먼저 거른다 */
    private const EXCLUDED = ['point', 'deposit', 'free', 'mileage'];

    /**
     * @param  EcommerceSettingsService  $settings  쇼핑몰 설정
     * @param  PaymentMethodResolver  $resolver  결제수단 카탈로그 해석기
     * @param  CheckoutPaymentMethodFilter  $currencyFilter  통화별 결제수단 거르기
     */
    public function __construct(
        private EcommerceSettingsService $settings,
        private PaymentMethodResolver $resolver,
        private CheckoutPaymentMethodFilter $currencyFilter,
    ) {}

    /**
     * 설정 카드에 그릴 후보 수단을 반환합니다. (주문 결제수단 목록의 고객 선택 가능 수단 전부, 정렬 순서 그대로)
     *
     * @return array<int, array<string, mixed>> 결제수단 설정 행
     */
    public function candidateRows(): array
    {
        $rows = (array) ($this->settings->getSetting('order_settings.payment_methods') ?? []);

        return array_values(array_filter($rows, function ($row) {
            $id = (string) ($row['id'] ?? '');

            return $id !== '' && ! in_array($id, self::EXCLUDED, true) && $this->resolver->isCustomerSelectable($id);
        }));
    }

    /**
     * ① 설정에서 고른 수단 id 를 반환합니다.
     *
     * @return array<int, string> 수단 id
     */
    public function configuredIds(): array
    {
        $ids = $this->settings->getSetting('order_settings.personal_payment.payment_methods');

        if (! is_array($ids)) {
            return [];
        }

        return array_values(array_unique(array_filter($ids, 'is_string')));
    }

    /**
     * 지금 고객이 고를 수 있는(켜져 있고 연결이 살아 있는) 수단 id 를 반환합니다.
     *
     * 공개 결제 설정(`getPublicPaymentSettings`)과 같은 판정이다 — 고아 수단·고아 PG·쓸 계좌가 없는 무통장을 뺀다.
     *
     * @return array<int, string> 수단 id
     */
    public function activeIds(): array
    {
        $public = $this->settings->getPublicPaymentSettings();
        $ids = [];

        foreach ((array) ($public['payment_methods'] ?? []) as $row) {
            $id = (string) ($row['id'] ?? '');
            if ($id !== '' && ($row['is_active'] ?? false) && ! in_array($id, self::EXCLUDED, true) && $this->resolver->isCustomerSelectable($id)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * ② 작성 화면에서 고를 수 있는 수단 id 를 반환합니다. (설정 순서가 아니라 주문 결제수단 정렬 순서)
     *
     * @return array<int, string> 수단 id
     */
    public function creatableIds(): array
    {
        $configured = array_flip($this->configuredIds());

        return array_values(array_filter($this->activeIds(), fn (string $id) => isset($configured[$id])));
    }

    /**
     * ③ 이 개인결제의 결제 화면에서 고를 수 있는 수단 id 를 반환합니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  float|null  $chargeAmount  PG·무통장으로 받을 금액 (마일리지 차감 뒤, null 이면 요청 금액)
     * @return array<int, string> 수단 id
     */
    public function payableIds(PersonalPayment $payment, ?float $chargeAmount = null): array
    {
        $allowed = array_flip((array) ($payment->allowed_payment_methods ?? []));
        $amount = $chargeAmount ?? (float) $payment->amount;

        $ids = array_values(array_filter($this->creatableIds(), function (string $id) use ($allowed, $amount) {
            if (! isset($allowed[$id])) {
                return false;
            }

            $min = (float) ($this->settings->getPaymentMethodConfig($id)['min_order_amount'] ?? 0);

            return $min <= 0 || $amount >= $min;
        }));

        return $this->currencyFilter->allowedFor($ids, (string) ($payment->currency ?: 'KRW'));
    }

    /**
     * 작성·수정 화면에 그릴 수단 목록을 반환합니다. (저장된 수단 중 지금 고를 수 없는 것은 잠금 사유와 함께)
     *
     * @param  array<int, string>  $saved  저장된 수단 id (수정 화면)
     * @return array<int, array{id: string, name: string, selectable: bool, blocked_reason: ?string}> 수단 목록
     */
    public function formOptions(array $saved = []): array
    {
        $creatable = $this->creatableIds();
        $configured = array_flip($this->configuredIds());
        $active = array_flip($this->activeIds());
        $options = [];

        foreach ($creatable as $id) {
            $options[$id] = ['id' => $id, 'name' => $this->resolver->label($id), 'selectable' => true, 'blocked_reason' => null];
        }

        foreach ($saved as $id) {
            if (isset($options[$id]) || ! is_string($id)) {
                continue;
            }

            $options[$id] = [
                'id' => $id,
                'name' => $this->resolver->label($id),
                'selectable' => false,
                'blocked_reason' => ! isset($configured[$id]) ? 'removed_from_settings' : (! isset($active[$id]) ? 'inactive_in_order_settings' : 'unavailable'),
            ];
        }

        return array_values($options);
    }

    /**
     * 관리자 목록 결제수단 필터의 선택지를 반환합니다. (개인결제 목록·주문내역 공용)
     *
     * 고객이 고를 수 있는 후보 수단 **전부**다 — 지금 꺼졌거나 개인결제 설정에서 뺀
     * 수단도 지난 건을 찾을 수 있게 남기고, 꺼진 수단은 `is_active=false` 로 표시한다(화면이 이름 뒤에 「(꺼짐)」).
     * 켜짐 판정은 `activeIds()`(공개 결제 설정과 같은 판정 — 쓸 계좌가 없는 무통장도 꺼짐)다.
     *
     * 켜진 수단이 먼저, 꺼진 수단이 뒤에 온다. 각 묶음 안은 주문 결제수단 정렬 순서
     * 그대로다 — 두 화면이 이 응답 순서대로 그리므로 정렬은 여기 한 곳에서만 한다.
     *
     * @return array<int, array{id: string, name: string, is_active: bool}> 수단 목록
     */
    public function listFilterOptions(): array
    {
        $active = array_flip($this->activeIds());
        $on = [];
        $off = [];

        foreach ($this->candidateRows() as $row) {
            $id = (string) $row['id'];
            $option = ['id' => $id, 'name' => $this->label($id), 'is_active' => isset($active[$id])];

            if ($option['is_active']) {
                $on[] = $option;
            } else {
                $off[] = $option;
            }
        }

        return [...$on, ...$off];
    }

    /**
     * 수단의 표시 이름을 반환합니다.
     *
     * @param  string  $id  수단 id
     * @return string 이름
     */
    public function label(string $id): string
    {
        return $this->resolver->label($id);
    }

    /**
     * 결제 화면 수단 카드에 그릴 표시 정보를 반환합니다. (아이콘·브랜드 마크·설명 — 주문서 결제수단 카드와 같은 출처)
     *
     * 주문서는 공개 결제 설정의 `_cached_icon`·`_cached_brand_mark`·`_cached_description` 으로 카드를 그린다.
     * 개인결제 결제 화면도 같은 값을 받아야 두 화면의 수단 카드가 같은 모양이 된다. 설명은 다국어 원본을 그대로 넘기고
     * 화면이 `$localized()` 로 고른다(주문서와 같은 처리).
     *
     * `requires_ios` 는 iOS 기기에서만 결제할 수 있는 수단(애플페이)이다. 주문서는 이 값이 참인 수단을 iOS 가 아닌
     * 기기에서 빼고 그린다 — 개인결제 결제 화면도 같은 값으로 같은 판정을 해야 PC·안드로이드 고객이 누르면 오류만 나는
     * 수단 카드를 보지 않는다.
     *
     * @param  array<int, string>  $ids  수단 id
     * @return array<string, array{icon: string, brand_mark: mixed, description: mixed, requires_ios: bool}> 수단 id 별 표시 정보
     */
    public function displayMeta(array $ids): array
    {
        $rows = [];
        foreach ((array) ($this->settings->getPublicPaymentSettings()['payment_methods'] ?? []) as $row) {
            $rows[(string) ($row['id'] ?? '')] = $row;
        }

        $meta = [];
        foreach ($ids as $id) {
            $row = $rows[$id] ?? [];
            $meta[$id] = [
                'icon' => (string) ($row['_cached_icon'] ?? 'circle-question'),
                'brand_mark' => $row['_cached_brand_mark'] ?? null,
                'description' => $row['_cached_description'] ?? null,
                'requires_ios' => (bool) ($row['requires_ios'] ?? false),
            ];
        }

        return $meta;
    }

    /**
     * 수단 id 가 설정에 저장할 수 있는(등록된 고객 선택 가능) 수단인지 확인합니다. (설정 저장 검증)
     *
     * 꺼진 수단도 저장할 수 있다 — 주문 결제수단에서 다시 켜면 되살아난다.
     *
     * @param  string  $id  수단 id
     * @return bool 저장 가능하면 true
     */
    public function isStorableId(string $id): bool
    {
        if (in_array($id, self::EXCLUDED, true)) {
            return false;
        }

        foreach ($this->candidateRows() as $row) {
            if (($row['id'] ?? null) === $id) {
                return true;
            }
        }

        return false;
    }
}
