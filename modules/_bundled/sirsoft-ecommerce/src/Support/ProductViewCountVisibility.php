<?php

namespace Modules\Sirsoft\Ecommerce\Support;

use App\Http\Controllers\Api\Base\AdminBaseController;

/**
 * 상품 조회수를 응답에 싣는지 판정합니다.
 *
 * 관리자 화면에는 늘 싣는다. 고객 화면에는 쇼핑몰 환경설정 › 상품 진열의 「조회수 보이기」를 켰을 때만 싣는다
 * (`product_display.show_view_count`, 기본 꺼짐) — 끈 상점의 응답에는 조회수가 null 이라 화면이 그리지 않는다.
 *
 * @since 1.4.3
 */
class ProductViewCountVisibility
{
    /**
     * 지금 요청의 응답에 조회수를 실어도 되는지 판정합니다.
     *
     * @return bool 실어도 되면 true
     */
    public static function visible(): bool
    {
        if (request()->route()?->getController() instanceof AdminBaseController) {
            return true;
        }

        return (bool) module_setting('sirsoft-ecommerce', 'product_display.show_view_count', false);
    }
}
