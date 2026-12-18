<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Checkout;

use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 비회원 주문의 개인정보 수집·이용 동의
 */
class GuestPrivacyConsentTest extends ModuleTestCase
{
    use PlacesCheckoutOrders;

    /**
     * 주문서를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareCheckout();
    }

    /**
     * 항목 정의 메모를 비웁니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        $this->forgetCheckoutMemo();
        parent::tearDown();
    }

    /**
     * 운영자가 문구를 적지 않으면 묻지도 기록하지도 않는다.
     *
     * @scenario case=no_text
     *
     * @effects no_consent_when_text_empty
     *
     * @return void 반환값 없음
     */
    public function test_nothing_is_asked_without_text(): void
    {
        $this->openCheckout();
        $this->assertNull($this->getJson(self::CHECKOUT_URL, ['X-Cart-Key' => $this->cartKey])->assertOk()->json('data.guest_privacy_consent'));
        $this->placeOrder()->assertStatus(201);
        $this->assertArrayNotHasKey('guest_privacy_consent', (array) Order::query()->latest('id')->firstOrFail()->order_meta);
    }

    /**
     * 문구가 있으면 비회원은 동의해야 주문되고 시각과 그때 문구의 해시가 남는다. 요청 언어에 문구가 없으면 사이트 기본 언어 글을 쓴다.
     *
     * @scenario case=guest
     *
     * @effects guest_must_agree, consent_recorded_with_text_hash, consent_text_falls_back_to_site_locale
     *
     * @return void 반환값 없음
     */
    public function test_guest_must_agree(): void
    {
        $this->orderSettings(['guest_privacy_consent' => ['ko' => '수집 항목: 이름, 연락처', 'en' => '']]);
        $this->openCheckout();

        foreach (['ko', 'en'] as $locale) {
            $this->assertSame(
                ['required' => true, 'text' => '수집 항목: 이름, 연락처'],
                $this->getJson(self::CHECKOUT_URL, ['X-Cart-Key' => $this->cartKey, 'Accept-Language' => $locale])->json('data.guest_privacy_consent'),
            );
        }

        $this->placeOrder()->assertStatus(422)->assertJsonValidationErrors(['guest_privacy_agreed']);
        $this->placeOrder(null, ['guest_privacy_agreed' => false])->assertStatus(422);
        $this->placeOrder(null, ['guest_privacy_agreed' => true])->assertStatus(201);

        $consent = Order::query()->latest('id')->firstOrFail()->order_meta['guest_privacy_consent'];
        $this->assertSame(hash('sha256', '수집 항목: 이름, 연락처'), $consent['text_hash']);
        $this->assertNotEmpty($consent['agreed_at']);
    }

    /**
     * 주문서를 연 뒤 운영자가 문구를 고치면, 예전 글에 한 동의로는 주문되지 않는다. 새 글을 보고 동의하면 그 글의 해시가 남는다.
     *
     * @scenario case=guest
     *
     * @effects consent_must_match_shown_text
     *
     * @return void 반환값 없음
     */
    public function test_agreement_must_match_the_text_shown(): void
    {
        $this->orderSettings(['guest_privacy_consent' => ['ko' => '수집 항목: 이름']]);
        $this->openCheckout();
        $this->orderSettings(['guest_privacy_consent' => ['ko' => "수집 항목: 이름, 연락처\n보관 기간: 5년\u{00A0}\u{200B}"]]); // 붙여 넣은 글 끝의 보이지 않는 공백

        $this->placeOrder(null, ['guest_privacy_agreed' => true, 'guest_privacy_text' => '수집 항목: 이름'])
            ->assertStatus(422)
            ->assertJsonPath('errors.guest_privacy_agreed', [__('sirsoft-ecommerce::validation.order.guest_privacy_text_changed')]);
        $this->assertSame(0, Order::query()->count());

        $shown = $this->getJson(self::CHECKOUT_URL, ['X-Cart-Key' => $this->cartKey])->json('data.guest_privacy_consent.text');
        $this->placeOrder(null, ['guest_privacy_agreed' => true, 'guest_privacy_text' => $shown])->assertStatus(201);
        $this->assertSame(hash('sha256', $shown), Order::query()->latest('id')->firstOrFail()->order_meta['guest_privacy_consent']['text_hash']);
    }

    /**
     * 회원에게는 묻지 않는다.
     *
     * @scenario case=member
     *
     * @effects member_not_asked
     *
     * @return void 반환값 없음
     */
    public function test_member_is_not_asked(): void
    {
        $this->orderSettings(['guest_privacy_consent' => ['ko' => '수집 항목: 이름']]);
        $user = $this->createUser();
        $this->openCheckout($user);

        $this->assertNull($this->actingAs($user, 'sanctum')->getJson(self::CHECKOUT_URL, ['X-Cart-Key' => $this->cartKey])->assertOk()->json('data.guest_privacy_consent'));
        $this->placeOrder($user)->assertStatus(201);
        $this->assertArrayNotHasKey('guest_privacy_consent', (array) Order::query()->latest('id')->firstOrFail()->order_meta);
    }
}
