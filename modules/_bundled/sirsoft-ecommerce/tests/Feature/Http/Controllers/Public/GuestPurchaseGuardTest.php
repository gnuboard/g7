<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Public;

use App\Models\Role;
use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Ecommerce\Database\Factories\CartFactory;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Http\Middleware\EnsureGuestPurchaseAllowed;
use Modules\Sirsoft\Ecommerce\Models\Cart;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Tests\Feature\Checkout\PlacesCheckoutOrders;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 비회원 장바구니·구매를 껐을 때 서버가 막는 요청과 막지 않는 요청
 */
class GuestPurchaseGuardTest extends ModuleTestCase
{
    use PlacesCheckoutOrders;

    private const CART = '/api/modules/sirsoft-ecommerce/cart';

    private ProductOption $option;

    /**
     * 주문서와 상품을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareCheckout();
        $product = Product::factory()->onSale()->create(['selling_price' => 15000, 'shipping_policy_id' => null]);
        $this->option = ProductOption::factory()->forProduct($product)->create(['stock_quantity' => 50, 'is_active' => true]);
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
     * 장바구니 줄을 만듭니다.
     *
     * @param  User|null  $user  회원 (비회원이면 null)
     * @return Cart 장바구니 줄
     */
    private function cartLine(?User $user): Cart
    {
        $factory = CartFactory::new()->forOption($this->option);

        return $user !== null ? $factory->forUser($user)->create(['quantity' => 1]) : $factory->create(['user_id' => null, 'cart_key' => $this->cartKey, 'quantity' => 1]);
    }

    /**
     * 라우트 이름마다 정상 요청을 하나 보냅니다.
     *
     * @param  string  $route  라우트 이름 끝부분
     * @param  User|null  $user  회원 (비회원이면 null)
     * @return TestResponse 응답
     */
    private function call_(string $route, ?User $user): TestResponse
    {
        if ($user !== null) {
            $this->actingAs($user, 'sanctum');
        }
        $headers = ['X-Cart-Key' => $this->cartKey, 'Accept-Language' => 'ko'];
        $line = fn (): int => $this->cartLine($user)->id;

        return match ($route) {
            'cart.store' => $this->postJson(self::CART, ['product_id' => $this->option->product_id, 'items' => [['product_option_id' => $this->option->id, 'quantity' => 1]]], $headers),
            'cart.update-quantity' => $this->patchJson(self::CART.'/'.$line().'/quantity', ['quantity' => 2], $headers),
            'cart.change-option' => $this->putJson(self::CART.'/'.$line().'/option', ['product_option_id' => $this->option->id, 'quantity' => 1], $headers),
            'checkout.store' => $this->postJson(self::CHECKOUT_URL, ['item_ids' => [$line()]], $headers),
            'checkout.show' => $this->getJson(self::CHECKOUT_URL, $headers),
            'checkout.update' => $this->putJson(self::CHECKOUT_URL, [], $headers),
            'user.orders.store' => $this->placeOrder($user),
        };
    }

    /**
     * 설정 조합 × 라우트. 막는 라우트 목록은 미들웨어 상수에서 읽는다.
     *
     * @return array<string, array{0: bool, 1: bool, 2: string, 3: string|null}> 장바구니, 구매, 라우트, 막는 코드
     */
    public static function cases(): array
    {
        $cases = [];
        foreach ([['both_on', true, true], ['checkout_off', true, false], ['cart_off', false, true]] as [$name, $cart, $checkout]) {
            foreach (EnsureGuestPurchaseAllowed::CART_ROUTES as $route) {
                $cases["{$name} {$route}"] = [$cart, $checkout, str_replace('api.modules.sirsoft-ecommerce.', '', $route), $cart ? null : 'guest_cart_disabled'];
            }
            foreach (EnsureGuestPurchaseAllowed::CHECKOUT_ROUTES as $route) {
                $cases["{$name} {$route}"] = [$cart, $checkout, str_replace('api.modules.sirsoft-ecommerce.', '', $route), $cart && $checkout ? null : 'guest_checkout_disabled'];
            }
        }

        return $cases;
    }

    /**
     * 끈 상점의 비회원만 403 과 이유 코드를 받고, 켜져 있으면 비회원도, 꺼져 있어도 회원은 그대로 통과한다.
     *
     * @param  bool  $cart  비회원 장바구니 허용
     * @param  bool  $checkout  비회원 구매 허용
     * @param  string  $route  라우트
     * @param  string|null  $code  기대하는 막는 코드 (막지 않으면 null)
     *
     * @scenario case=blocked
     *
     * @effects guest_blocked_by_switch_with_code, member_not_blocked, default_allows_guest
     *
     * @return void 반환값 없음
     */
    #[DataProvider('cases')]
    public function test_guard(bool $cart, bool $checkout, string $route, ?string $code): void
    {
        $this->orderSettings(['guest_checkout_enabled' => $checkout, 'guest_cart_enabled' => $cart]);
        $this->openCheckout();

        $response = $this->call_($route, null);
        if ($code !== null) {
            $response->assertStatus(403)->assertJsonPath('errors.code', $code);
        } else {
            $this->assertContains($response->status(), [200, 201], $response->getContent());
        }

        $user = $this->createUser();
        $this->cartKey = 'ck_'.str_repeat('m', 32);
        $this->openCheckout($user);
        $this->assertContains($this->call_($route, $user)->status(), [200, 201]);
    }

    /**
     * 장바구니를 꺼도 열쇠 발급·수량·목록·삭제는 열려 있고, 담아 둔 것은 0·빈 목록으로 보이다가 로그인하면 합쳐진다.
     *
     * @scenario case=open
     *
     * @effects guest_cart_reads_empty_when_off, stored_guest_cart_merges_on_login, guest_cart_cleanup_allowed
     *
     * @return void 반환값 없음
     */
    public function test_reads_and_cleanup_stay_open(): void
    {
        $kept = $this->cartLine(null);
        $drop = $this->cartLine(null);
        $this->orderSettings(['guest_cart_enabled' => false]);
        $headers = ['X-Cart-Key' => $this->cartKey];

        $this->postJson(self::CART.'/key')->assertSuccessful();
        $this->getJson(self::CART.'/count', $headers)->assertOk()->assertJsonPath('data.count', 0);
        $this->assertSame([], $this->getJson(self::CART, $headers)->assertOk()->json('data.items'));
        $this->deleteJson(self::CART.'/'.$drop->id, [], $headers)->assertOk();
        $this->assertNotNull($kept->fresh());

        $user = $this->createUser();
        $this->actingAs($user, 'sanctum')->postJson(self::CART.'/merge', [], $headers)->assertOk();
        $this->actingAs($user, 'sanctum')->getJson(self::CART.'/count')->assertOk()->assertJsonPath('data.count', 1);
    }

    /**
     * 비회원 역할에 구매 권한이 없는 상점의 응답은 종전과 같다 (이유 코드가 붙지 않는다).
     *
     * @scenario case=permission
     *
     * @effects missing_permission_response_unchanged
     *
     * @return void 반환값 없음
     */
    public function test_permission_denial_is_unchanged(): void
    {
        $this->openCheckout();
        Role::where('identifier', 'guest')->firstOrFail()->permissions()->detach();
        app()->forgetInstance(PermissionService::class);

        $response = $this->placeOrder();
        $this->assertContains($response->status(), [401, 403]);
        $this->assertNotSame('guest_checkout_disabled', $response->json('errors.code'));
    }

    /**
     * 장바구니를 꺼도 목록(POST)·선택 삭제·전체 삭제와 이미 한 비회원 주문의 조회·클레임·취소·결제창 닫기는 그대로 된다.
     *
     * @scenario case=open
     *
     * @effects guest_cart_cleanup_allowed, existing_guest_order_usable_when_off
     *
     * @return void 반환값 없음
     */
    public function test_existing_guest_order_and_cleanup_work_when_off(): void
    {
        $this->openCheckout();
        $number = $this->placeOrder()->assertStatus(201)->json('data.order.order_number');
        $lines = [$this->cartLine(null), $this->cartLine(null)];
        $this->orderSettings(['guest_cart_enabled' => false, 'guest_checkout_enabled' => false]);
        $headers = ['X-Cart-Key' => $this->cartKey];

        $this->assertSame([], $this->postJson(self::CART.'/query', [], $headers)->assertOk()->json('data.items'));
        $this->deleteJson(self::CART, ['ids' => [$lines[0]->id]], $headers)->assertOk();
        $this->assertNull($lines[0]->fresh());
        $this->deleteJson(self::CART.'/all', [], $headers)->assertOk();
        $this->assertNull($lines[1]->fresh());

        $api = '/api/modules/sirsoft-ecommerce';
        $token = $this->postJson("{$api}/guest/orders/verify", [
            'order_number' => $number, 'orderer_phone' => '010-1234-5678', 'guest_lookup_password' => 'guest1234',
        ])->assertOk()->json('data.guest_order_token');
        $guest = ['X-Guest-Order-Token' => $token];
        $order = Order::where('order_number', $number)->sole();

        $this->getJson("{$api}/user/orders/{$number}", $guest)->assertOk()->assertJsonPath('data.order_number', $number);
        $this->getJson("{$api}/guest/orders/{$number}/claimable-options", $guest)->assertOk();
        $order->forceFill(['order_status' => OrderStatusEnum::PENDING_ORDER])->save();
        $this->postJson("{$api}/orders/{$number}/cancel-payment", ['cancel_code' => 'USER_CANCEL', 'cancel_message' => '결제창 닫음'], $guest)->assertOk();
        $order->forceFill(['order_status' => OrderStatusEnum::PENDING_PAYMENT])->save();
        $cancelled = $this->postJson("{$api}/guest/orders/{$number}/refund-requests", [
            'items' => [['order_option_id' => $order->options()->value('id'), 'quantity' => 1]], 'reason_code' => 'changed_mind',
        ], $guest);
        $this->assertContains($cancelled->status(), [200, 201], $cancelled->getContent());
        $this->assertSame('cancelled', $order->fresh()->order_status->value);
        $this->getJson("{$api}/guest/orders/{$number}/claims", $guest)->assertOk();
    }
}
