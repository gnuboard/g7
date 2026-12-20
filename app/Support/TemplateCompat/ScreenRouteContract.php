<?php

namespace App\Support\TemplateCompat;

/**
 * 서버가 메일·알림·결제 복귀·검색 결과로 만드는 **사용자 화면 주소** 목록 — 사이트 템플릿 점검이 쓴다.
 *
 * 템플릿 `routes.json` 에 그 화면이 없으면 링크가 404 로 열린다. 항목은 `ScreenUrl` 로 만드는 주소(키·기본 경로)와 그 주소를 만드는
 * 주인(코어 `core` 또는 확장 식별자)이다. 주인이 꺼져 있으면 그 주소는 만들어지지 않으므로 점검하지 않는다. 저장소의 `ScreenUrl` 호출이
 * 모두 이 목록에 있는지 시험이 잠근다.
 *
 * `{shop}` 은 이커머스 모듈 설정의 상점 주소 접두다. 증상 문구는 번역 키 `template_compat.routes.{symptom}` 이다.
 */
final class ScreenRouteContract
{
    /** 주인이 코어인 화면 */
    public const OWNER_CORE = 'core';

    /** 상점 주소 접두 자리(`{shop}`)를 정하는 모듈 */
    // audit:allow core-knows-bundled-extension reason: 점검용 참조 목록 — 꺼져 있거나 없으면 그 항목을 건너뛰며 코어 동작을 가르지 않는다
    public const SHOP_MODULE = 'sirsoft-ecommerce';

    /**
     * 화면 목록 — 주인 → (키 · 기본 경로 · 증상 키). 키가 null 이면 서버가 `ScreenUrl` 을 거치지 않고 화면 이동으로만 쓰는 주소다.
     *
     * @var array<string, array<int, array{key: string|null, path: string, symptom: string}>>
     */
    public const SCREENS = [
        self::OWNER_CORE => [
            ['key' => 'home', 'path' => '/', 'symptom' => 'home'],
            ['key' => 'auth.login', 'path' => '/login', 'symptom' => 'login'],
            ['key' => 'auth.reset_password', 'path' => '/reset-password', 'symptom' => 'password'],
            ['key' => 'auth.forgot_password', 'path' => '/forgot-password', 'symptom' => 'password'],
            ['key' => 'mypage.change_password', 'path' => '/mypage/change-password', 'symptom' => 'password'],
            ['key' => 'mypage.profile', 'path' => '/mypage/profile', 'symptom' => 'profile'],
            ['key' => null, 'path' => '/mypage/required-info', 'symptom' => 'required_info'],
            ['key' => 'identity.verify', 'path' => '/identity/verify', 'symptom' => 'identity_verify'],
        ],
        // audit:allow core-knows-bundled-extension reason: 점검용 참조 목록 — 꺼져 있거나 없는 확장의 항목은 건너뛰며 코어 동작을 가르지 않는다
        'sirsoft-board' => [
            ['key' => 'board.index', 'path' => '/boards', 'symptom' => 'board'],
            ['key' => 'board.list', 'path' => '/board/{slug}', 'symptom' => 'board'],
            ['key' => 'board.post', 'path' => '/board/{slug}/{id}', 'symptom' => 'board'],
        ],
        // audit:allow core-knows-bundled-extension reason: 점검용 참조 목록 — 꺼져 있거나 없는 확장의 항목은 건너뛰며 코어 동작을 가르지 않는다
        'sirsoft-page' => [
            ['key' => 'page.show', 'path' => '/page/{slug}', 'symptom' => 'page'],
        ],
        self::SHOP_MODULE => [
            ['key' => 'ecommerce.product', 'path' => '/{shop}/products/{product_code}', 'symptom' => 'shop'],
            ['key' => 'ecommerce.products', 'path' => '/{shop}/products', 'symptom' => 'shop'],
            ['key' => 'ecommerce.category', 'path' => '/{shop}/category/{slug}', 'symptom' => 'shop'],
            ['key' => 'ecommerce.label', 'path' => '/{shop}/label/{slug}', 'symptom' => 'label'],
            ['key' => 'ecommerce.exhibitions', 'path' => '/{shop}/exhibitions', 'symptom' => 'exhibition'],
            ['key' => 'ecommerce.exhibition', 'path' => '/{shop}/exhibition/{slug}', 'symptom' => 'exhibition'],
            ['key' => 'ecommerce.coupons', 'path' => '/{shop}/coupons', 'symptom' => 'coupon'],
            ['key' => 'ecommerce.checkout', 'path' => '/{shop}/checkout', 'symptom' => 'checkout'],
            ['key' => 'ecommerce.order.complete', 'path' => '/{shop}/orders/{order_number}/complete', 'symptom' => 'checkout'],
            ['key' => 'ecommerce.guest.orders', 'path' => '/{shop}/guest/orders', 'symptom' => 'order'],
            ['key' => 'ecommerce.guest.claim.detail', 'path' => '/{shop}/guest/claims/{claim_number}', 'symptom' => 'claim'],
            ['key' => 'ecommerce.personal_payment', 'path' => '/{shop}/personal-payment/{token}', 'symptom' => 'checkout'],
            ['key' => 'mypage.orders', 'path' => '/mypage/orders', 'symptom' => 'order'],
            ['key' => 'mypage.order.detail', 'path' => '/mypage/orders/{order_number}', 'symptom' => 'order'],
            ['key' => 'mypage.claims', 'path' => '/mypage/claims', 'symptom' => 'claim'],
            ['key' => 'mypage.claim.detail', 'path' => '/mypage/claims/{claim_number}', 'symptom' => 'claim'],
            ['key' => 'mypage.personal_payments', 'path' => '/mypage/personal-payments', 'symptom' => 'order'],
            ['key' => 'mypage.inquiries', 'path' => '/mypage/inquiries', 'symptom' => 'inquiry'],
            ['key' => 'mypage.mileage', 'path' => '/mypage/mileage', 'symptom' => 'mileage'],
            ['key' => 'mypage.coupons', 'path' => '/mypage/coupons', 'symptom' => 'coupon'],
            ['key' => 'mypage.reviews', 'path' => '/mypage/reviews', 'symptom' => 'review'],
        ],
        // audit:allow core-knows-bundled-extension reason: 점검용 참조 목록 — 꺼져 있거나 없는 확장의 항목은 건너뛰며 코어 동작을 가르지 않는다
        'sirsoft-marketing' => [
            ['key' => 'marketing.unsubscribe', 'path' => '/unsubscribe', 'symptom' => 'unsubscribe'],
        ],
    ];

    /**
     * 화면이 없어도 확장이 자기 단독 화면으로 대신하는 주소 — 링크가 끊기지 않으므로 알림으로만 보인다.
     *
     * @var array<int, string>
     */
    public const SELF_SERVED = ['/unsubscribe'];

    /** 확장이 단독 화면으로 대신하지 못하는 사이트의 증상 키 뒤에 붙는 말 */
    public const UNSERVED_SUFFIX = '_unserved';
}
