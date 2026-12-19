<?php

namespace Plugins\Sirsoft\PayNhnkcp\Tests\Unit\Support;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Plugins\Sirsoft\PayNhnkcp\Exceptions\NhnKcpApiException;
use Plugins\Sirsoft\PayNhnkcp\Support\KcpPayType;
use Plugins\Sirsoft\PayNhnkcp\Tests\PluginTestCase;

/**
 * 저장된 결제수단 → KCP REST 승인 pay_type 변환과 응답 수단 계열 판정을 검증한다.
 *
 * 시나리오 매니페스트: `tests/scenarios/kcp-rest-pay-type.yaml`
 */
#[Group('payment')]
class KcpPayTypeTest extends PluginTestCase
{
    /**
     * 신용카드 저장 결제수단은 PACA 로 승인한다.
     *
     * @scenario method=card
     *
     * @effects kcp_pay_type_maps_stored_payment_methods
     *
     * @return void 반환값 없음
     */
    public function test_card_maps_to_paca(): void
    {
        $this->assertSame(KcpPayType::CARD, KcpPayType::fromPaymentMethodId('card'));
    }

    /**
     * 간편결제(제휴 간편결제는 카드 계열) 저장 결제수단은 PACA 로 승인한다.
     *
     * @scenario method=easy_pay
     *
     * @effects kcp_pay_type_maps_stored_payment_methods
     *
     * @return void 반환값 없음
     */
    public function test_easy_pay_maps_to_paca(): void
    {
        $this->assertSame(KcpPayType::CARD, KcpPayType::fromPaymentMethodId('nhnkcp_payco'));
    }

    /**
     * 계좌이체 저장 결제수단은 PABK 로 승인한다.
     *
     * @scenario method=bank
     *
     * @effects kcp_pay_type_maps_stored_payment_methods
     *
     * @return void 반환값 없음
     */
    public function test_bank_maps_to_pabk(): void
    {
        $this->assertSame(KcpPayType::BANK, KcpPayType::fromPaymentMethodId('bank'));
    }

    /**
     * 가상계좌 저장 결제수단은 PAVC 로 승인한다.
     *
     * @scenario method=vbank
     *
     * @effects kcp_pay_type_maps_stored_payment_methods
     *
     * @return void 반환값 없음
     */
    public function test_vbank_maps_to_pavc(): void
    {
        $this->assertSame(KcpPayType::VBANK, KcpPayType::fromPaymentMethodId('vbank'));
    }

    /**
     * 휴대폰 저장 결제수단은 PAMC 로 승인한다.
     *
     * @scenario method=phone
     *
     * @effects kcp_pay_type_maps_stored_payment_methods
     *
     * @return void 반환값 없음
     */
    public function test_phone_maps_to_pamc(): void
    {
        $this->assertSame(KcpPayType::PHONE, KcpPayType::fromPaymentMethodId('phone'));
    }

    /**
     * 승인할 수 없는 결제수단.
     *
     * @return array<string, array{string}> 결제수단 식별자
     */
    public static function unsupportedMethods(): array
    {
        return [
            'dbank' => ['dbank'],
            'point' => ['point'],
            'empty' => [''],
            'pg_code' => ['VCNT'],
        ];
    }

    /**
     * KCP 로 승인할 수 없는 결제수단은 요청 전에 예외로 거절한다.
     *
     * @scenario method=unknown
     *
     * @effects kcp_pay_type_rejects_unknown_payment_methods
     *
     * @param  string  $paymentMethodId  승인할 수 없는 결제수단 식별자
     * @return void 반환값 없음
     */
    #[DataProvider('unsupportedMethods')]
    public function test_unsupported_payment_method_is_rejected(string $paymentMethodId): void
    {
        $this->expectException(NhnKcpApiException::class);

        KcpPayType::fromPaymentMethodId($paymentMethodId);
    }

    /**
     * 카드 계열 요청에는 머니·포인트 응답 수단을 같은 계열로 보고, 다른 계열은 아니라고 판정한다.
     *
     * @scenario method=easy_pay
     *
     * @effects kcp_pay_type_card_family_accepts_money_and_point_responses
     *
     * @return void 반환값 없음
     */
    public function test_card_family_accepts_money_and_point_response_methods(): void
    {
        $this->assertTrue(KcpPayType::matchesResponse(KcpPayType::CARD, 'PAKM'));
        $this->assertTrue(KcpPayType::matchesResponse(KcpPayType::CARD, 'PANP'));
        $this->assertFalse(KcpPayType::matchesResponse(KcpPayType::BANK, 'PACA'));
        $this->assertFalse(KcpPayType::matchesResponse(KcpPayType::CARD, ''));
    }
}
