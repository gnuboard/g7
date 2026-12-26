<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Checkout;

use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 무통장입금 주문의 입금 계좌를 운영자 계좌 목록과 대조하는지 잠급니다.
 *
 * 회귀 배경: 주문 요청의 계좌를 형식만 보고 그대로 저장해, 요청을 고치면 상점 것이 아닌 계좌가 주문 완료 화면과
 * 입금 안내에 상점 계좌처럼 남았다.
 */
class DbankAccountMustBeRegisteredTest extends ModuleTestCase
{
    use PlacesCheckoutOrders;

    private const SHOP = ['bank_code' => '004', 'account_number' => '110-222-333333', 'account_holder' => '주식회사 상점'];

    private const SECOND = ['bank_code' => '088', 'account_number' => '440-555-666666', 'account_holder' => '주식회사 상점'];

    private const INACTIVE = ['bank_code' => '020', 'account_number' => '770-888-999999', 'account_holder' => '주식회사 상점'];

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
     * 사용 중 계좌 둘과 사용 안 함 계좌 하나를 등록합니다 (주문 준비물이 부르는 기본 계좌 등록을 대신한다).
     *
     * @param  string  $bankCode  쓰지 않음
     * @return void 반환값 없음
     */
    protected function registerDepositAccount(string $bankCode = 'KB'): void
    {
        app(EcommerceSettingsService::class)->setSetting('order_settings.bank_accounts', [
            self::SHOP + ['is_active' => true, 'is_default' => true],
            self::SECOND + ['is_active' => true, 'is_default' => false],
            self::INACTIVE + ['is_active' => false, 'is_default' => false],
        ]);
    }

    /**
     * 목록과 맞지 않는 계좌 요청.
     *
     * @return array<string, array{0: array<string, mixed>}> 이름 => [요청 계좌]
     */
    public static function unregisteredAccounts(): array
    {
        return [
            '목록에 없는 계좌' => [['bank_code' => '090', 'account_number' => '999-999-999999', 'account_holder' => '다른 사람']],
            '계좌번호만 바꿈' => [['account_number' => '999-999-999999'] + self::SHOP],
            '예금주만 바꿈' => [['account_holder' => '다른 사람'] + self::SHOP],
            '은행만 바꿈' => [['bank_code' => '088'] + self::SHOP],
            '두 계좌를 섞음' => [['account_number' => self::SECOND['account_number']] + self::SHOP],
            '사용 안 함 계좌' => [self::INACTIVE],
        ];
    }

    /**
     * 목록에 없는 계좌는 주문을 만들지 않고, 주문서가 읽는 필드 오류(dbank.bank_code)로 거절한다.
     *
     * @param  array<string, mixed>  $account  요청 계좌
     * @return void 반환값 없음
     *
     * @scenario surface=order_create, active_account=present
     *
     * @effects order_with_unregistered_deposit_account_rejected_422
     */
    #[DataProvider('unregisteredAccounts')]
    public function test_unregistered_account_is_rejected(array $account): void
    {
        $this->openCheckout();

        $response = $this->placeOrder(null, ['dbank' => $account])->assertStatus(422)->assertJsonValidationErrors(['dbank.bank_code']);

        $this->assertSame(
            [__('sirsoft-ecommerce::validation.order.dbank_account_not_registered', [], 'ko')],
            $response->json('errors')['dbank.bank_code']
        );
        $this->assertSame(0, Order::query()->count());
    }

    /**
     * 목록에서 고른 계좌는 그대로 주문되고, 요청에 실린 은행명은 쓰지 않고 운영자 은행 목록의 이름을 남긴다.
     *
     * @scenario surface=order_create, active_account=present
     *
     * @effects order_with_registered_deposit_account_created, deposit_bank_name_comes_from_settings
     *
     * @return void 반환값 없음
     */
    public function test_registered_account_is_accepted(): void
    {
        foreach ([self::SHOP, self::SECOND] as $account) {
            $this->openCheckout();
            $this->placeOrder(null, ['dbank' => $account + ['bank_name' => '가짜은행']])->assertStatus(201);

            $payment = Order::query()->latest('id')->firstOrFail()->payment;
            $this->assertSame(
                array_values($account),
                [$payment->dbank_code, $payment->dbank_account, $payment->dbank_holder]
            );
            $this->assertNotEmpty($payment->dbank_name);
            $this->assertNotSame('가짜은행', $payment->dbank_name);
        }
    }

    /**
     * 계좌를 비우거나 형식이 틀린 요청은 종전 문구 하나만 보이고, 다른 결제수단은 계좌를 보지 않는다.
     *
     * @scenario surface=order_create, active_account=present
     *
     * @effects missing_deposit_account_keeps_required_message
     *
     * @return void 반환값 없음
     */
    public function test_missing_account_keeps_the_required_message(): void
    {
        $this->openCheckout();
        $errors = $this->placeOrder(null, ['dbank' => null])->assertStatus(422)->json('errors');
        $this->assertSame([__('sirsoft-ecommerce::validation.order.dbank_bank_code_required', [], 'ko')], $errors['dbank.bank_code']);

        $this->placeOrder(null, ['dbank' => ['bank_code' => ['004']] + self::SHOP])->assertStatus(422);

        $errors = $this->placeOrder(null, ['payment_method' => 'card', 'dbank' => ['bank_code' => 'X', 'account_number' => '1', 'account_holder' => 'Y']])->json('errors');
        $this->assertArrayNotHasKey('dbank.bank_code', (array) $errors);
    }
}
