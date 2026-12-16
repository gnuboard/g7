<?php

namespace App\Support\TemplateCompat;

use App\Support\LayoutCompat\LegacyContractShim;

/**
 * 확장이 기대는 템플릿 자리(확장점·앵커 id) 목록 — 사이트 템플릿 점검이 쓴다.
 *
 * 원천은 문서의 표다. 사용자 템플릿은 `docs/extension/layout-extensions.md` 「템플릿이 열어 두어야 하는 확장점」·「사용자 템플릿의 표준
 * 앵커 id」, 관리자 템플릿은 `docs/extension/admin-template-contract.md` 「조각 앵커」. 표와 이 목록이 같은지 시험이 잠근다.
 *
 * 증상 문구는 번역 키 `template_compat.slots.{종류}.{이름}` 이다({@see self::symptomKey()}).
 */
final class TemplateSlotContract
{
    /**
     * 사용자 템플릿 확장점 → 대표 화면.
     *
     * @var array<string, string>
     */
    public const USER_POINTS = [
        'mypage_order_payment_provider_slot' => 'mypage/orders/show',
        'mypage_order_cash_receipt_slot' => 'mypage/orders/show',
        'withdraw_warnings' => 'mypage/profile',
        'shop_checkout_cash_receipt_slot' => 'shop/checkout',
        'shop_checkout_extensions' => 'shop/checkout',
        'address_search_slot' => 'mypage/profile-edit',
        'html_content' => 'board/show',
        'html_editor' => 'board/form',
        'attachment_uploader' => 'board/form',
        'identity_provider_ui:provider' => '_user_base',
        'home_hero' => 'home',
        'home_content_top' => 'home',
        'home_content_bottom' => 'home',
        'shop_hero' => 'shop/index',
        'board_hero' => 'board/index',
        'product_hero' => 'shop/show',
        'category_hero' => 'shop/category',
        'user_global_overlay' => '_user_base',
        'user_global_footer' => '_user_base',
        'board_post_row_badges' => 'board/index',
        'board_post_header_badges' => 'board/show',
        'board_comment_row_badges' => 'board/show',
        'board_post_form_top' => 'board/form',
        'board_post_form_bottom' => 'board/form',
        'auth_login_extensions' => 'auth/login',
        'auth_register_extensions' => 'auth/register',
        'mypage_reauth_methods' => 'mypage/profile-edit',
        'mypage_change_password_reauth' => 'mypage/change-password',
        'member_field_input' => 'mypage/profile-edit',
    ];

    /**
     * 사용자 템플릿 앵커 id → 대표 화면.
     *
     * @var array<string, string>
     */
    public const USER_ANCHORS = [
        'register_extension_fields' => 'auth/register',
        'register_privacy_agreement' => 'auth/register',
        'profile_bio_card' => 'mypage/profile-edit',
        'profile_view_bio_card' => 'mypage/profile',
        'profile_security_card' => 'mypage/profile',
        'mypage_tab_content' => 'mypage/profile',
        'order_complete_payment_summary' => 'shop/order_complete',
        'header_currency_inject_anchor' => '_user_base',
    ];

    /**
     * 관리자 템플릿 확장점 → 대표 화면.
     *
     * @var array<string, string>
     */
    public const ADMIN_POINTS = [
        'admin_dashboard_quick_menu' => 'admin_dashboard',
        'admin_dashboard_commerce' => 'admin_dashboard',
        'admin_dashboard_community' => 'admin_dashboard',
        'admin_user_list_filters' => 'admin_user_list',
        'identity_provider_ui:provider' => '_admin_base',
        'notification_definition_row_footer' => 'admin_settings',
        'notification_template_form_sections' => 'admin_settings',
        'notification_template_form_footer_actions' => 'admin_settings',
        'html_editor' => 'admin_settings',
        'attachment_uploader' => 'admin_settings',
        'address_search_slot' => 'admin_user_form',
        'admin_login_extensions' => 'admin_login',
        'member_field_input' => 'admin_user_form',
        'member_field_type_options' => 'admin_settings',
    ];

    /**
     * 관리자 템플릿 앵커 id → 대표 화면.
     *
     * @var array<string, string>
     */
    public const ADMIN_ANCHORS = [
        'dashboard_tabs' => 'admin_dashboard',
        'dashboard_extension_tab_content' => 'admin_dashboard',
        'header_currency_inject_anchor' => '_admin_base',
        'users_data_grid' => 'admin_user_list',
        'column_selector' => 'admin_user_list',
        'user_detail_tabs' => 'admin_user_detail',
        'extension_tab_content' => 'admin_user_detail',
        'user_form_tabs' => 'admin_user_form',
        'extension_form_content' => 'admin_user_form',
        'notif_channel_content' => 'admin_settings',
        'notification_log_datagrid' => 'admin_notification_log_list',
    ];

    /**
     * 사용자 템플릿 확장점이 넘겨야 하는 속성 — 확장점 → 속성 → 그 속성이 필요한 화면들.
     *
     * 화면마다 의미가 달라(약관·상품 설명에는 회원이 쓴 링크가 없다) 필요한 화면을 함께 적는다.
     *
     * @var array<string, array<string, array<int, string>>>
     */
    public const USER_PROPS = [
        'html_editor' => ['mediaUpload' => ['board/form']],
        'html_content' => ['ugcLinks' => ['board/show', 'board/form']],
        'attachment_uploader' => ['uploader' => ['board/form', 'mypage/claims/apply', 'mypage/orders/show', 'shop/guest_claim_apply']],
        'member_field_input' => ['field' => ['auth/register', 'mypage/profile-edit', 'mypage/required-info', 'board/form', 'shop/checkout']],
    ];

    /**
     * 옛 대시보드에서 코어 호환 처리가 대신 그리는 앵커 → 그 처리의 조건이 되는 옛 확장점.
     *
     * @see LegacyContractShim
     *
     * @var array<string, array<int, string>>
     */
    public const SHIMMED_ANCHORS = [
        'dashboard_tabs' => ['admin_dashboard_commerce', 'admin_dashboard_community'],
        'dashboard_extension_tab_content' => ['admin_dashboard_commerce', 'admin_dashboard_community'],
    ];

    /**
     * 템플릿 종류의 확장점 목록을 돌려줍니다.
     *
     * @param  string  $type  템플릿 종류 (`user`|`admin`)
     * @return array<string, string> 확장점 → 대표 화면
     */
    public static function points(string $type): array
    {
        return $type === 'admin' ? self::ADMIN_POINTS : self::USER_POINTS;
    }

    /**
     * 템플릿 종류의 앵커 id 목록을 돌려줍니다.
     *
     * @param  string  $type  템플릿 종류 (`user`|`admin`)
     * @return array<string, string> 앵커 id → 대표 화면
     */
    public static function anchors(string $type): array
    {
        return $type === 'admin' ? self::ADMIN_ANCHORS : self::USER_ANCHORS;
    }

    /**
     * 빠졌을 때의 증상 문구 번역 키를 돌려줍니다.
     *
     * @param  string  $type  템플릿 종류 (`user`|`admin`)
     * @param  string  $slot  확장점 이름 또는 앵커 id
     * @return string 번역 키
     */
    public static function symptomKey(string $type, string $slot): string
    {
        return 'template_compat.slots.'.($type === 'admin' ? 'admin' : 'user').'.'.str_replace(':', '_', $slot);
    }
}
