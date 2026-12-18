<?php

namespace Modules\Sirsoft\Ecommerce\Http\Middleware;

use App\Helpers\ResponseHelper;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Ecommerce\Support\GuestPurchasePolicy;
use Symfony\Component\HttpFoundation\Response;

/**
 * 운영자가 비회원 장바구니·구매를 껐을 때 비회원의 담기와 주문을 막습니다.
 *
 * 로그인한 요청은 그대로 통과한다. 막힌 요청에는 403 과 `errors.code` 를 준다 — 401 은 화면이 「로그인이 풀렸다」로 읽어
 * 비회원 안내가 아니라 전역 로그아웃 처리를 탄다.
 *
 * 장바구니 열쇠 발급·목록·수량 조회·삭제·로그인 시 병합은 막지 않는다. 화면 머리글이 모든 페이지에서 수량을 부르고, 끄기 전에
 * 담아 둔 것은 로그인하면 회원 장바구니로 합쳐져야 한다. 이미 한 비회원 주문의 조회·취소·교환·반품도 막지 않는다.
 *
 * @since 1.4.3
 */
class EnsureGuestPurchaseAllowed
{
    /** 비회원 장바구니를 끄면 막는 라우트 */
    public const CART_ROUTES = [
        'api.modules.sirsoft-ecommerce.cart.store',
        'api.modules.sirsoft-ecommerce.cart.update-quantity',
        'api.modules.sirsoft-ecommerce.cart.change-option',
    ];

    /** 비회원 구매를 끄면(장바구니를 꺼도) 막는 라우트 */
    public const CHECKOUT_ROUTES = [
        'api.modules.sirsoft-ecommerce.checkout.store',
        'api.modules.sirsoft-ecommerce.checkout.show',
        'api.modules.sirsoft-ecommerce.checkout.update',
        'api.modules.sirsoft-ecommerce.user.orders.store',
    ];

    /**
     * 비회원 요청이면 운영자 설정을 보고 통과시키거나 막습니다.
     *
     * @param  Request  $request  HTTP 요청
     * @param  Closure  $next  다음 미들웨어 또는 요청 핸들러
     * @return Response HTTP 응답
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            return $next($request);
        }

        $route = $request->route()?->getName();

        if (in_array($route, self::CART_ROUTES, true) && ! GuestPurchasePolicy::cartAllowed()) {
            return $this->loginRequired('guest_cart_disabled');
        }

        if (in_array($route, self::CHECKOUT_ROUTES, true) && ! GuestPurchasePolicy::checkoutAllowed()) {
            return $this->loginRequired('guest_checkout_disabled');
        }

        return $next($request);
    }

    /**
     * 로그인이 필요하다는 응답을 만듭니다.
     *
     * @param  string  $code  막은 이유 (화면이 로그인 안내로 가르는 근거)
     * @return Response 403 응답
     */
    private function loginRequired(string $code): Response
    {
        return ResponseHelper::moduleError('sirsoft-ecommerce', 'messages.guest_purchase.login_required', 403, ['code' => $code]);
    }
}
