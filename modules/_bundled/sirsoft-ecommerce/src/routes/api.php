<?php

use App\Helpers\ResponseHelper;
use App\Http\Middleware\SetLocale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Modules\Sirsoft\Ecommerce\Enums\ClaimTypeEnum;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\AdminCartController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\AdminInquiryController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\AdminUserAddressController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\AdminUserCurrencyController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\AdminUserShippingCountryController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\AdminWishlistController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\BrandController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CashReceiptController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CategoryController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ClaimController as AdminClaimController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ClaimReasonController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ContentMediaController as AdminContentMediaController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CouponController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\DashboardController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\EcommerceSettingsController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ExhibitionCategoryController as AdminExhibitionCategoryController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ExhibitionController as AdminExhibitionController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ExportController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ExtraFeeTemplateController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\IdentityPolicyController as AdminIdentityPolicyController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\MemberGradeController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\MileageTransactionController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\OrderClaimController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\OrderController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\PersonalPaymentController as AdminPersonalPaymentController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ProductCommonInfoController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ProductController as AdminProductController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ProductInquiryController as AdminProductInquiryController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ProductLabelController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ProductNoticeTemplateController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ProductOptionController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ProductReviewController as AdminProductReviewController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\SearchPresetController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ShippingCarrierController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ShippingPolicyController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\TimeSaleController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Public\CartController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Public\CashReceiptController as GuestCashReceiptController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Public\CategoryController as PublicCategoryController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Public\CategoryImageController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Public\CheckoutController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Public\ClaimImageDownloadController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Public\ContentMediaController as PublicContentMediaController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Public\EcommerceSettingsController as PublicEcommerceSettingsController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Public\ExhibitionController as PublicExhibitionController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Public\ExhibitionImageController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Public\GuestClaimController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Public\OrderController as PublicOrderController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Public\PersonalPaymentController as PublicPersonalPaymentController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Public\ProductController as PublicProductController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Public\ProductImageController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Public\ProductInquiryController as PublicProductInquiryController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Public\ProductLabelController as PublicProductLabelController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Public\ProductReviewController as PublicProductReviewController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Public\PublicCouponController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Public\ReviewFeedController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Public\TimeSaleController as PublicTimeSaleController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Public\WishlistController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Shop\PaymentConfigController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\User\CashReceiptController as UserCashReceiptController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\User\ClaimController as UserClaimController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\User\ClaimImageController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\User\ClaimPaymentController as UserClaimPaymentController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\User\OrderController as UserOrderController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\User\PersonalPaymentController as UserPersonalPaymentController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\User\ProductInquiryController as UserProductInquiryController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\User\ProductReviewController as UserProductReviewController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\User\ReviewImageController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\User\TimeSaleSubscriptionController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\User\UserAddressController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\User\UserCouponController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\User\UserCurrencyController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\User\UserMemberGradeController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\User\UserMileageController;
use Modules\Sirsoft\Ecommerce\Http\Controllers\User\UserShippingCountryController;

/*
|--------------------------------------------------------------------------
| Ecommerce Module API Routes
|--------------------------------------------------------------------------
|
| 주의: ModuleRouteServiceProvider가 자동으로 prefix를 적용합니다.
| - URL prefix: 'api/modules/sirsoft-ecommerce'
| - Name prefix: 'api.modules.sirsoft-ecommerce.'
|
*/

/*
|--------------------------------------------------------------------------
| Public API Routes (인증 불필요)
|--------------------------------------------------------------------------
*/
// 공개 카테고리 API
// GET /api/modules/sirsoft-ecommerce/categories - 공개 카테고리 트리 조회
// GET /api/modules/sirsoft-ecommerce/categories/{slug} - slug로 공개 카테고리 상세 조회
// optional.sanctum: 분류별 상품 수가 보는 회원 등급에 따라 다르다(「숨기기」 등급 전용 상품) — 토큰이 있으면 회원으로 센다
Route::prefix('categories')->middleware('optional.sanctum')->group(function () {
    Route::get('/', [PublicCategoryController::class, 'index'])
        ->name('categories.index');

    Route::get('/{slug}', [PublicCategoryController::class, 'show'])
        ->where('slug', '[a-z0-9\-]+')
        ->name('categories.show');
});

// 공개 상품 API
// GET /api/modules/sirsoft-ecommerce/products - 공개 상품 목록 조회
// GET /api/modules/sirsoft-ecommerce/products/popular - 인기 상품 조회
// GET /api/modules/sirsoft-ecommerce/products/new - 신상품 조회
// GET /api/modules/sirsoft-ecommerce/products/recent - 최근 본 상품 조회
// GET /api/modules/sirsoft-ecommerce/products/by-label - 라벨 정보와 그 라벨의 상품 조회
// GET /api/modules/sirsoft-ecommerce/products/{id} - 공개 상품 상세 조회
// GET /api/modules/sirsoft-ecommerce/products/{id}/related - 관련 상품 조회
Route::prefix('products')->middleware(['optional.sanctum', 'permission:user,sirsoft-ecommerce.user-products.read'])->group(function () {
    Route::get('/', [PublicProductController::class, 'index'])
        ->name('products.index');

    // 특수 엔드포인트 (와일드카드보다 먼저 정의)
    Route::get('/popular', [PublicProductController::class, 'popular'])
        ->name('products.popular');

    Route::get('/new', [PublicProductController::class, 'new'])
        ->name('products.new');

    Route::get('/recent', [PublicProductController::class, 'recent'])
        ->name('products.recent');

    Route::get('/by-label', [PublicProductController::class, 'byLabel'])
        ->name('products.by-label');

    // 상품 상세 — product_code 기준(상품코드 규칙과 같은 문자: 영문·숫자·하이픈·밑줄 — StoreProductRequest::PRODUCT_CODE_PATTERN). 숫자 ID 도 하위호환 허용
    // (Product::resolveRouteBinding 이 code/id 자동 해석).
    Route::get('/{product}', [PublicProductController::class, 'show'])
        ->where('product', '[0-9A-Za-z_-]+')
        ->name('products.show');

    // 관련 상품(상품 상세 「이 상품은 어떠세요?」) — 대표 분류 → 상위 분류 단계, 순서·캐시는 환경설정
    Route::get('/{product}/related', [PublicProductController::class, 'related'])
        ->where('product', '[0-9A-Za-z_-]+')
        ->name('products.related');

    Route::get('/{product}/downloadable-coupons', [PublicCouponController::class, 'downloadableCoupons'])
        ->where('product', '[0-9A-Za-z_-]+')
        ->name('products.downloadable-coupons');

    // 상품 공개 리뷰 목록 및 별점 통계 조회
    Route::get('/{product}/reviews', [PublicProductReviewController::class, 'index'])
        ->where('product', '[0-9A-Za-z_-]+')
        ->name('products.reviews.index');

    // 상품 1:1 문의 목록 조회 (비회원 포함)
    // GET /api/modules/sirsoft-ecommerce/products/{product}/inquiries
    Route::get('/{product}/inquiries', [PublicProductInquiryController::class, 'index'])
        ->where('product', '[0-9A-Za-z_-]+')
        ->name('products.inquiries.index');

    // 상품 1:1 문의 작성 (회원 전용)
    // POST /api/modules/sirsoft-ecommerce/products/{product}/inquiries
    Route::post('/{product}/inquiries', [PublicProductInquiryController::class, 'store'])
        ->where('product', '[0-9A-Za-z_-]+')
        ->middleware(['auth:sanctum', 'throttle:sirsoft-ecommerce.inquiry-write'])
        ->name('products.inquiries.store');
});

// 공개 상품 라벨 API
// GET /api/modules/sirsoft-ecommerce/product-labels - 사용자 목록에 걸 수 있는 라벨 목록
// GET /api/modules/sirsoft-ecommerce/product-labels/{slug} - 주소 이름으로 사용 중인 라벨 조회
Route::prefix('product-labels')->middleware(['optional.sanctum', 'permission:user,sirsoft-ecommerce.user-products.read'])->group(function () {
    Route::get('/', [PublicProductLabelController::class, 'index'])
        ->name('product-labels.index');

    Route::get('/{slug}', [PublicProductLabelController::class, 'show'])
        ->where('slug', '[a-z0-9-]+')
        ->name('product-labels.show');
});

// 쿠폰존 — 받을 수 있는 쿠폰 목록 (비로그인 공개)
// GET /api/modules/sirsoft-ecommerce/coupons/downloadable
Route::get('coupons/downloadable', [PublicCouponController::class, 'zone'])
    ->middleware(['optional.sanctum', 'throttle:sirsoft-ecommerce.public-coupons', 'permission:user,sirsoft-ecommerce.user-products.read'])
    ->name('coupons.downloadable');

// 전체 공개 후기 목록 (리뷰 모아보기)
// GET /api/modules/sirsoft-ecommerce/reviews - 전시 중인 모든 상품의 노출 후기
// (products 그룹 밖 — 상품 와일드카드 `products/{product}` 에 먹히지 않게)
Route::get('reviews', [ReviewFeedController::class, 'index'])
    ->middleware(['optional.sanctum', 'permission:user,sirsoft-ecommerce.user-products.read'])
    ->name('reviews.index');

// 상품 이미지 서빙 API
// GET /api/modules/sirsoft-ecommerce/product-image/{hash} - 상품 이미지 다운로드
Route::get('product-image/{hash}', [ProductImageController::class, 'download'])
    ->where('hash', '[a-zA-Z0-9]{12}')
    ->name('product-image.download');

// 카테고리 이미지 서빙 API
// GET /api/modules/sirsoft-ecommerce/category-image/{hash} - 카테고리 이미지 다운로드
Route::get('category-image/{hash}', [CategoryImageController::class, 'download'])
    ->where('hash', '[a-zA-Z0-9]{12}')
    ->name('category-image.download');

// 기획전 이미지 서빙 API — 해시 기반 공개 서빙(분류 이미지와 같은 방식)
// GET /api/modules/sirsoft-ecommerce/exhibition-image/{hash}
Route::get('exhibition-image/{hash}', [ExhibitionImageController::class, 'download'])
    ->where('hash', '[a-zA-Z0-9]{12}')
    ->name('exhibition-image.download');

// 기획전 공개 API — 보이지 않는 기획전(예정·노출 끔·종료 후 숨김)은 404
// GET /api/modules/sirsoft-ecommerce/exhibition-categories                          - 사용 중인 분류
// GET /api/modules/sirsoft-ecommerce/exhibitions                                    - 목록
// GET /api/modules/sirsoft-ecommerce/exhibitions/{slug}?tab=                        - 상세 (조회수 +1)
// GET /api/modules/sirsoft-ecommerce/exhibitions/{slug}/tabs/{tab}/sections         - 다른 탭 구역
// GET /api/modules/sirsoft-ecommerce/exhibitions/{slug}/sections/{section}/products - 더보기
// GET /api/modules/sirsoft-ecommerce/exhibitions/{slug}/style.css?locale=&v=        - 본문 스타일 파일
Route::middleware(['optional.sanctum', 'permission:user,sirsoft-ecommerce.user-products.read'])->group(function () {
    Route::get('exhibition-categories', [PublicExhibitionController::class, 'categories'])
        ->name('exhibition-categories.index');
    Route::get('exhibitions', [PublicExhibitionController::class, 'index'])
        ->name('exhibitions.index');
    Route::dualSuffix('exhibitions/{slug}/style', 'css', [PublicExhibitionController::class, 'stylesheet'])
        ->where('slug', '[a-z0-9-]+')
        ->name('exhibitions.stylesheet');
    Route::get('exhibitions/{slug}/tabs/{tab}/sections', [PublicExhibitionController::class, 'tabSections'])
        ->where('slug', '[a-z0-9-]+')
        ->whereNumber('tab')
        ->name('exhibitions.tab-sections');
    Route::get('exhibitions/{slug}/sections/{section}/products', [PublicExhibitionController::class, 'sectionProducts'])
        ->where('slug', '[a-z0-9-]+')
        ->whereNumber('section')
        ->name('exhibitions.section-products');
    Route::get('exhibitions/{slug}', [PublicExhibitionController::class, 'show'])
        ->where('slug', '[a-z0-9-]+')
        ->name('exhibitions.show');
});

// 타임세일 공개 API — 보이는 세일만, 상품 카드는 목록 노출 가능 상품만
// GET /api/modules/sirsoft-ecommerce/time-sales?status=ongoing|upcoming - 목록 (server_time 포함)
// GET /api/modules/sirsoft-ecommerce/time-sales/{id}                     - 상세
Route::middleware(['optional.sanctum', 'permission:user,sirsoft-ecommerce.user-products.read'])->group(function () {
    Route::get('time-sales', [PublicTimeSaleController::class, 'index'])->name('time-sales.index');
    Route::get('time-sales/{id}', [PublicTimeSaleController::class, 'show'])->whereNumber('id')->name('time-sales.show');
});

// 리뷰 이미지 서빙 API (인증 불필요 - 해시 기반 공개 서빙)
// GET /api/modules/sirsoft-ecommerce/review-image/{hash} - 리뷰 이미지 다운로드
Route::get('review-image/{hash}', [ReviewImageController::class, 'download'])
    ->where('hash', '[a-zA-Z0-9]{12}')
    ->name('review-image.download');

// 장바구니 API (비회원/회원 모두 사용 가능)
// POST   /api/modules/sirsoft-ecommerce/cart/key - cart_key 발급 (비회원용)
// GET    /api/modules/sirsoft-ecommerce/cart - 장바구니 조회
// POST   /api/modules/sirsoft-ecommerce/cart - 장바구니 담기 (단일/복수 items[] 배열)
// PATCH  /api/modules/sirsoft-ecommerce/cart/{id}/quantity - 수량 변경
// PUT    /api/modules/sirsoft-ecommerce/cart/{id}/option - 옵션 변경
// DELETE /api/modules/sirsoft-ecommerce/cart/{id} - 단일 삭제
// DELETE /api/modules/sirsoft-ecommerce/cart - 선택 삭제 (body: {ids: []})
// DELETE /api/modules/sirsoft-ecommerce/cart/all - 전체 삭제
// POST   /api/modules/sirsoft-ecommerce/cart/merge - 비회원→회원 병합
// GET    /api/modules/sirsoft-ecommerce/cart/count - 아이템 수 조회
//
// 쓰기 라우트는 `sirsoft-ecommerce.cart-write` 제한기(회원 단위·비회원은 IP 단위, 분당 한도는 모듈 설정)를 쓴다.
// 조회(GET·POST /query)는 세지 않는다.
Route::prefix('cart')->middleware(['optional.sanctum'])->group(function () {
    // cart_key 발급 (비회원용) - 와일드카드보다 먼저 정의
    Route::post('/key', [CartController::class, 'issueCartKey'])
        ->middleware('throttle:sirsoft-ecommerce.cart-write')
        ->name('cart.key');

    // 아이템 수 조회 - 와일드카드보다 먼저 정의
    Route::get('/count', [CartController::class, 'count'])
        ->name('cart.count');

    // 비회원→회원 병합 - 와일드카드보다 먼저 정의
    Route::post('/merge', [CartController::class, 'merge'])
        ->middleware('throttle:sirsoft-ecommerce.cart-write')
        ->name('cart.merge');

    // 전체 삭제 - 와일드카드보다 먼저 정의
    Route::delete('/all', [CartController::class, 'destroyAll'])
        ->middleware('throttle:sirsoft-ecommerce.cart-write')
        ->name('cart.destroy-all');

    // 장바구니 조회 (GET)
    Route::get('/', [CartController::class, 'index'])
        ->name('cart.index');

    // 장바구니 조회 (POST - selected_ids가 많을 때 사용)
    Route::post('/query', [CartController::class, 'index'])
        ->name('cart.query');

    // 장바구니 담기
    Route::post('/', [CartController::class, 'store'])
        ->middleware('throttle:sirsoft-ecommerce.cart-write')
        ->name('cart.store');

    // 선택 삭제 (body: {ids: []})
    Route::delete('/', [CartController::class, 'destroyMultiple'])
        ->middleware('throttle:sirsoft-ecommerce.cart-write')
        ->name('cart.destroy-multiple');

    // 수량 변경
    Route::patch('/{id}/quantity', [CartController::class, 'updateQuantity'])
        ->whereNumber('id')
        ->middleware('throttle:sirsoft-ecommerce.cart-write')
        ->name('cart.update-quantity');

    // 옵션 변경
    Route::put('/{id}/option', [CartController::class, 'changeOption'])
        ->whereNumber('id')
        ->middleware('throttle:sirsoft-ecommerce.cart-write')
        ->name('cart.change-option');

    // 단일 삭제
    Route::delete('/{id}', [CartController::class, 'destroy'])
        ->whereNumber('id')
        ->middleware('throttle:sirsoft-ecommerce.cart-write')
        ->name('cart.destroy');
});

// 체크아웃 API (임시 주문)
// POST   /api/modules/sirsoft-ecommerce/checkout - 임시 주문 생성
// GET    /api/modules/sirsoft-ecommerce/checkout - 임시 주문 조회
// PUT    /api/modules/sirsoft-ecommerce/checkout - 임시 주문 업데이트 (쿠폰/마일리지 재계산)
// DELETE /api/modules/sirsoft-ecommerce/checkout - 임시 주문 삭제
// POST   /api/modules/sirsoft-ecommerce/checkout/extend - 임시 주문 만료 연장
Route::prefix('checkout')->middleware(['optional.sanctum'])->group(function () {
    // 임시 주문 생성
    Route::post('/', [CheckoutController::class, 'store'])
        ->middleware('throttle:sirsoft-ecommerce.checkout')
        ->name('checkout.store');

    // 임시 주문 조회
    Route::get('/', [CheckoutController::class, 'show'])
        ->name('checkout.show');

    // 임시 주문 업데이트 (쿠폰/마일리지 변경)
    Route::put('/', [CheckoutController::class, 'update'])
        ->middleware('throttle:sirsoft-ecommerce.checkout')
        ->name('checkout.update');

    // 임시 주문 삭제
    Route::delete('/', [CheckoutController::class, 'destroy'])
        ->middleware('throttle:sirsoft-ecommerce.checkout')
        ->name('checkout.destroy');

    // 임시 주문 만료 연장
    Route::post('/extend', [CheckoutController::class, 'extend'])
        ->middleware('throttle:sirsoft-ecommerce.checkout')
        ->name('checkout.extend');
});

// 공개 설정 API (체크아웃에서 필요한 설정 조회)
// GET /api/modules/sirsoft-ecommerce/settings/shipping - 배송 설정 조회
// GET /api/modules/sirsoft-ecommerce/settings/payment - 결제 설정 조회
// GET /api/modules/sirsoft-ecommerce/settings/checkout - 체크아웃 설정 조회 (배송+결제)
Route::prefix('settings')->group(function () {
    Route::get('/shipping', [PublicEcommerceSettingsController::class, 'shipping'])
        ->name('settings.shipping');

    Route::get('/payment', [PublicEcommerceSettingsController::class, 'payment'])
        ->name('settings.payment');

    Route::get('/checkout', [PublicEcommerceSettingsController::class, 'checkout'])
        ->name('settings.checkout');

    Route::get('/review', [PublicEcommerceSettingsController::class, 'review'])
        ->name('settings.review');
});

// 주문 생성 API (회원/비회원 공용 — optional.sanctum)
// POST /api/modules/sirsoft-ecommerce/user/orders - 주문 생성 (결제하기)
// 로그인 사용자는 회원 주문으로, 비로그인 사용자는 guest 역할 권한으로 판정해 비회원 주문을 생성한다.
// 회원/비회원 공통 endpoint 로 통일된 이유: PG 플러그인의 fetch 인터셉터가
// /api/modules/sirsoft-ecommerce/user/orders 한 경로만 매칭하기 때문 — 비회원 주문에서도
// PG 결제창이 정상 노출되도록 단일 endpoint 로 통합. 회원/비회원 분기는 컨트롤러가 처리한다.
// 요청 제한은 체크아웃과 같은 제한기(`sirsoft-ecommerce.checkout`)로 합산한다 — 권한 판정보다 앞에서 센다.
Route::post('user/orders', [PublicOrderController::class, 'store'])
    ->middleware(['optional.sanctum', 'throttle:sirsoft-ecommerce.checkout', 'permission:user,sirsoft-ecommerce.user-orders.create'])
    ->name('user.orders.store');

// 비회원 주문 조회 인증 API (주문번호+전화번호+비밀번호 → 조회 토큰 발급)
// POST /api/modules/sirsoft-ecommerce/guest/orders/verify
// 무차별 대입 방어는 라우트 throttle(분당 20회, IP 기준) + 조회 비밀번호 정책(영문+숫자 8자 이상)이
// 담당한다. 업계 표준·로그인/IDV 일관성을 고려해 별도 N회 잠금은 두지 않는다(결정).
// 상한은 **이름 있는 리미터**다(`EcommerceServiceProvider::registerRateLimiters()`). 이름 없는
// `throttle:20,1` 은 키가 IP 하나라, 같은 IP 에서 나간 다른 이름 없는 throttle 라우트의 요청과
// 한 카운터를 나눠 쓴다 — 클레임 미리보기 몇 번에 조회 인증이 429 로 막힌다.
Route::post('guest/orders/verify', [PublicOrderController::class, 'verify'])
    ->middleware('throttle:sirsoft-ecommerce.guest-order-verify')
    ->name('guest.orders.verify');

// 비회원 주문 상세/액션 API (조회 인증 토큰 X-Guest-Order-Token 으로 보호)
// 토큰 검증된 주문만 접근 가능하며, 회원 주문 권한은 열지 않는다.
// 주의: 정적 경로(verify)가 아래 와일드카드({orderNumber}) 그룹보다 먼저 정의되어야 한다.
//
// 상세 조회(GET /{orderNumber}) 는 회원/비회원 공유로 user/orders/{orderNumber} 통합 라우트가 담당한다
// (PublicOrderController::showByOrderNumber). 비회원 후속 액션 (cancel/estimate-refund/update-shipping-address/confirm-option)
// 만 본 그룹에 둔다.
//
// 주문을 바꾸는 요청(취소·환불 예상·배송지·구매확정·현금영수증 발급)은 `sirsoft-ecommerce.guest-order-write`
// 제한기로 합산한다. 아래 클레임 블록은 자기 제한기(`guest-claims`)를 그대로 쓴다.
Route::prefix('guest/orders/{orderNumber}')
    ->group(function () {
        // POST /guest/orders/{orderNumber}/cancel - 주문 취소 (구 취소 API — 주문 조회 화면은 아래 refund-requests 를 쓴다)
        // 회원 취소 라우트·사유 목록 API 와 같은 「주문 취소」 권한(비로그인은 guest 역할)으로 판정한다.
        // 비회원 주문 조회 화면의 [취소·환불 신청]은 `refund-requests` 로 가고, 그 신청이 즉시 취소 분기(결제완료 이전
        // 상품)면 컨트롤러가 같은 「주문 취소」 권한을 다시 본다 — 버튼은 신청 가능 상품 응답의 `abilities.can_cancel`
        // 로 잠긴다. 그래서 운영자가 권한을 거두면 이 API·즉시 취소 신청·버튼이 함께 닫힌다.
        Route::post('/cancel', [PublicOrderController::class, 'cancel'])
            ->middleware(['throttle:sirsoft-ecommerce.guest-order-write', 'permission:user,sirsoft-ecommerce.user-orders.cancel'])
            ->name('guest.orders.cancel');

        // POST /guest/orders/{orderNumber}/estimate-refund - 환불 예상 (취소 창 전용 — 취소와 같은 권한)
        Route::post('/estimate-refund', [PublicOrderController::class, 'estimateRefund'])
            ->middleware(['throttle:sirsoft-ecommerce.guest-order-write', 'permission:user,sirsoft-ecommerce.user-orders.cancel'])
            ->name('guest.orders.estimate-refund');

        // PUT /guest/orders/{orderNumber}/shipping-address - 배송지 수정 (배송 전 상태)
        Route::put('/shipping-address', [PublicOrderController::class, 'updateShippingAddress'])
            ->middleware('throttle:sirsoft-ecommerce.guest-order-write')
            ->name('guest.orders.update-shipping-address');

        // PUT /guest/orders/{orderNumber}/extra-fields - 주문서 추가 항목 수정 (배송 전 상태)
        Route::put('/extra-fields', [PublicOrderController::class, 'updateExtraFields'])
            ->middleware('throttle:sirsoft-ecommerce.guest-order-write')
            ->name('guest.orders.update-extra-fields');

        // POST /guest/orders/{orderNumber}/options/{optionId}/confirm - 구매확정
        // 회원 구매확정 라우트와 같은 「구매확정」 권한(비로그인은 guest 역할)으로 판정한다 — 운영자가 권한을
        // 거두면 버튼(options.*.can_confirm)과 API 가 함께 닫힌다.
        Route::post('/options/{optionId}/confirm', [PublicOrderController::class, 'confirmOption'])
            ->whereNumber('optionId')
            ->middleware(['throttle:sirsoft-ecommerce.guest-order-write', 'permission:user,sirsoft-ecommerce.user-orders.confirm'])
            ->name('guest.orders.confirm-option');

        // GET /guest/orders/{orderNumber}/cash-receipt - 현금영수증 상태 조회
        Route::get('/cash-receipt', [GuestCashReceiptController::class, 'show'])
            ->name('guest.orders.cash-receipt.show');

        // POST /guest/orders/{orderNumber}/cash-receipt - 현금영수증 사후 발급
        // 발급취소는 제공하지 않는다 (관리자 전용).
        Route::post('/cash-receipt', [GuestCashReceiptController::class, 'issue'])
            ->middleware('throttle:sirsoft-ecommerce.guest-order-write')
            ->name('guest.orders.cash-receipt.issue');

        // ── 비회원 클레임(교환/반품/취소·환불) ─────────────────────────────
        // 회원 경로와 같은 FormRequest·액션 본문을 쓴다(HandlesClaimActions). 주문은 토큰이 검증한 guest_order 만.
        //
        // 요청 빈도 제한 — 이 블록에는 전역 API 리미터가 없고 형제 라우트(`guest/orders/verify`)만
        // 자기 상한을 갖는다. 조회 토큰을 손에 넣은 쪽이 신청·미리보기·첨부 업로드를 무제한으로
        // 반복할 수 있으면 파일 쓰기(`claim-images.store`)가 디스크를 채우고, 철회가 행을 남기는 신청↔철회
        // 반복은 그 주문의 목록을 계속 부풀린다. 정상 사용은 이 상한 훨씬 아래다 — 신청서 한 장을 쓰는
        // 동안 미리보기가 입력마다(debounce) 나가는 것이 가장 잦은 호출이다.
        //
        // 상한은 **이름 있는 리미터**로 건다(`EcommerceServiceProvider::registerRateLimiters()`). 이름 없는
        // `throttle:N,1` 은 키가 IP 하나뿐이라, 이 블록과 업로드의 좁은 상한과 조회 인증이 **한 카운터**를
        // 나눠 썼다 — 미리보기를 스무 번 부르면 업로드·조회 인증까지 429 가 됐다.
        //
        // 권한 — 회원 경로와 같은 `user-claims.*` 를 건다. 미들웨어는 비로그인 요청을 guest 역할의
        // 권한으로 판정하므로, 운영자가 guest 역할에서 클레임 권한을 빼면(블랙컨슈머 차단용 축) 비회원
        // 경로도 함께 닫힌다. 걸지 않으면 그 축이 회원에게만 작동하고 비회원 창구는 언제나 열려 있다.
        Route::middleware('throttle:sirsoft-ecommerce.guest-claims')->group(function () {
            // GET /guest/orders/{orderNumber}/claimable-options - 클레임 가능 상품·유형·사유·설정
            Route::get('/claimable-options', [GuestClaimController::class, 'claimableOptions'])
                ->middleware('permission:user,sirsoft-ecommerce.user-claims.read')
                ->name('guest.orders.claimable-options');

            // POST /guest/orders/{orderNumber}/claims/preview - 신청 미리보기 (배송비·차액·환불 예정액)
            Route::post('/claims/preview', [GuestClaimController::class, 'preview'])
                ->middleware('permission:user,sirsoft-ecommerce.user-claims.request')
                ->name('guest.orders.claims.preview');

            // POST /guest/orders/{orderNumber}/exchanges - 교환 신청
            Route::post('/exchanges', [GuestClaimController::class, 'storeExchange'])
                ->middleware('permission:user,sirsoft-ecommerce.user-claims.request')
                ->name('guest.orders.exchanges.store');

            // POST /guest/orders/{orderNumber}/returns - 반품 신청
            Route::post('/returns', [GuestClaimController::class, 'storeReturn'])
                ->middleware('permission:user,sirsoft-ecommerce.user-claims.request')
                ->name('guest.orders.returns.store');

            // POST /guest/orders/{orderNumber}/refund-requests - 취소·환불 신청 (상태 자동 분기)
            // 즉시 취소 분기는 「주문 취소」(`user-orders.cancel`) 권한도 컨트롤러가 본다 (회원 경로와 같다).
            Route::post('/refund-requests', [GuestClaimController::class, 'storeRefund'])
                ->middleware('permission:user,sirsoft-ecommerce.user-claims.request')
                ->name('guest.orders.refund-requests.store');

            // GET /guest/orders/{orderNumber}/claims - 이 주문의 클레임 목록 (비회원 주문상세 섹션)
            Route::get('/claims', [GuestClaimController::class, 'index'])
                ->middleware('permission:user,sirsoft-ecommerce.user-claims.read')
                ->name('guest.orders.claims.index');

            // 클레임 번호 단위 — GET 상세 / PATCH 수정(승인 전) / POST 철회
            Route::get('/claims/{claimNumber}', [GuestClaimController::class, 'show'])
                ->middleware('permission:user,sirsoft-ecommerce.user-claims.read')
                ->name('guest.orders.claims.show');
            Route::patch('/claims/{claimNumber}', [GuestClaimController::class, 'update'])
                ->middleware('permission:user,sirsoft-ecommerce.user-claims.request')
                ->name('guest.orders.claims.update');
            Route::post('/claims/{claimNumber}/withdraw', [GuestClaimController::class, 'withdraw'])
                ->middleware('permission:user,sirsoft-ecommerce.user-claims.withdraw')
                ->name('guest.orders.claims.withdraw');

            // 첨부 이미지 — POST 업로드(신청서 작성 중, 주문 스코프 · 신청서 미귀속) / DELETE 삭제
            // 업로드는 이 블록에서 유일한 파일 쓰기이므로 블록 상한 위에 좁은 상한을 겹친다 —
            // 한 신청서의 첨부 장수 상한(설정)은 신청서 단위이지 시간 단위가 아니라, 신청서를
            // 만들지 않고 업로드만 반복하는 경로를 막지 못한다. 좁은 상한도 자기 이름의 리미터라
            // 블록 상한의 카운터와 섞이지 않는다.
            Route::post('/claims/images', [GuestClaimController::class, 'storeImage'])
                ->middleware(['throttle:sirsoft-ecommerce.guest-claim-uploads', 'permission:user,sirsoft-ecommerce.user-claims.request'])
                ->name('guest.orders.claim-images.store');
            Route::delete('/claims/images/{image}', [GuestClaimController::class, 'destroyImage'])
                ->whereNumber('image')
                ->middleware('permission:user,sirsoft-ecommerce.user-claims.request')
                ->name('guest.orders.claim-images.destroy');

            // 추가결제 — POST 결제 시작 / POST PG 승인 콜백
            Route::post('/claim-payments/{paymentNumber}/pay', [GuestClaimController::class, 'pay'])
                ->middleware('permission:user,sirsoft-ecommerce.user-claims.pay')
                ->name('guest.orders.claim-payments.pay');
            Route::post('/claim-payments/{paymentNumber}/approve', [GuestClaimController::class, 'approve'])
                ->middleware('permission:user,sirsoft-ecommerce.user-claims.pay')
                ->name('guest.orders.claim-payments.approve');
        });
    });

// 회원/비회원 공유 주문 상세 조회 (optional.sanctum)
// GET /api/modules/sirsoft-ecommerce/user/orders/{orderNumber}
// - 로그인되어 있으면 본인 회원 주문만 OrderResource 반환
// - 비로그인이면 X-Guest-Order-Token 으로 비회원 주문 매칭 → GuestOrderResource
// - 둘 다 아니면 404
// 라우트 그룹 밖에 별도 등록 — Route::prefix('user')->middleware('auth:sanctum') 그룹은 인증 강제이므로
// optional.sanctum 으로 회원/비회원 공유가 가능하도록 분리. 라우트 이름/경로는 기존 그대로 유지하여
// 베타 사용자의 호출 호환성을 보장한다.
Route::get('user/orders/{orderNumber}', [PublicOrderController::class, 'showByOrderNumber'])
    ->where('orderNumber', '[A-Za-z0-9]+-[A-Za-z0-9\-]+')  // orderNumber 패턴은 항상 하이픈 포함 (예: 20260526-0852192719) — 숫자 단독은 그룹 안 show-by-id (whereNumber) 가 처리
    ->middleware('optional.sanctum')
    ->name('user.orders.show');

// 거래명세서 — 회원/비회원 공유 (주문 상세와 같은 판정)
// GET /api/modules/sirsoft-ecommerce/user/orders/{orderNumber}/statement
// GET /api/modules/sirsoft-ecommerce/guest/orders/{orderNumber}/statement (비회원 주문조회 화면용 별칭)
Route::get('user/orders/{orderNumber}/statement', [PublicOrderController::class, 'statement'])
    ->where('orderNumber', '[A-Za-z0-9]+-[A-Za-z0-9\-]+')
    ->middleware('optional.sanctum')
    ->name('user.orders.statement');
Route::get('guest/orders/{orderNumber}/statement', [PublicOrderController::class, 'statement'])
    ->where('orderNumber', '[A-Za-z0-9]+-[A-Za-z0-9\-]+')
    ->middleware('optional.sanctum')
    ->name('guest.orders.statement');

// 결제 취소 기록 API (PG 결제창 닫기 시 호출, 비회원 지원)
// POST /api/modules/sirsoft-ecommerce/orders/{orderNumber}/cancel-payment
// 요청 제한은 체크아웃·주문 생성과 같은 제한기(`sirsoft-ecommerce.checkout`)로 합산한다 — 결제창은 주문 생성 직후에
// 열리므로 같은 흐름이고, 따로 두면 이 경로만 무제한으로 남는다.
Route::post('orders/{orderNumber}/cancel-payment', [PublicOrderController::class, 'cancelPayment'])
    ->middleware(['optional.sanctum', 'throttle:sirsoft-ecommerce.checkout'])
    ->name('orders.cancel-payment');

// 환불/취소 사유 카탈로그 조회 API (회원/비회원 공유 — optional.sanctum)
// GET /api/modules/sirsoft-ecommerce/user/claim-reasons?type=refund
// 라우트 그룹 밖에 별도 등록 — auth:sanctum 그룹은 인증 강제이므로 비회원 주문 상세의 취소 모달이 사유 목록을 받지 못한다.
// 환불 사유는 공개 카탈로그(코드+라벨) 라 노출 위험 없음. 회원/비회원 모두 동일 목록을 사용한다.
Route::get('user/claim-reasons', [ClaimReasonController::class, 'userSelectableReasons'])
    ->middleware(['optional.sanctum', 'permission:user,sirsoft-ecommerce.user-orders.cancel'])
    ->name('user.claim-reasons.index');

// 클레임 첨부 이미지 서빙 (한시 서명 URL / 신청자 본인 / 운영자 — 직접 URL 없음)
// GET /api/modules/sirsoft-ecommerce/claim-image/{hash}
// 로그인 없이도 열리는 경로(한시 서명)라 회원 전용 컨트롤러(`User\ClaimImageController`)에 두지 않는다.
Route::get('claim-image/{hash}', [ClaimImageDownloadController::class, 'download'])
    ->where('hash', '[a-zA-Z0-9]{12}')
    ->middleware('optional.sanctum')
    ->name('claim-image.download');

// PG 결제 클라이언트 설정 API (프론트엔드 SDK 키 조회)
// GET /api/modules/sirsoft-ecommerce/payments/client-config/{provider} - PG사별 클라이언트 설정
Route::get('payments/client-config/{provider}', [PaymentConfigController::class, 'clientConfig'])
    ->name('payments.client-config');

// 개인결제 결제 링크 공개 API (로그인 불필요 — 링크 토큰이 권한, 토큰 추측 방지 throttle 30/분)
// throttle 의 세 번째 인자(접두사)는 필수 — 없으면 다른 화면 요청과 횟수를 함께 세어 둘러본 뒤 결제 링크를 열면 막힌다
// GET  /api/modules/sirsoft-ecommerce/personal-payments/{token} - 결제 화면 데이터
// POST /api/modules/sirsoft-ecommerce/personal-payments/{token}/pay - 결제 시작
// POST /api/modules/sirsoft-ecommerce/personal-payments/{token}/cash-receipt - 결제 완료 뒤 현금영수증 신청
// POST /api/modules/sirsoft-ecommerce/personal-payments/{token}/window-closed - 결제창 닫힘 보고 (시도만 닫음)
Route::prefix('personal-payments/{token}')
    ->middleware(['optional.sanctum', 'throttle:30,1,sirsoft-ecommerce.personal-payment-link'])
    ->where(['token' => '[A-Za-z0-9_\-]{16,128}'])
    ->group(function () {
        Route::get('/', [PublicPersonalPaymentController::class, 'show'])
            ->name('personal-payments.show');
        Route::post('/pay', [PublicPersonalPaymentController::class, 'pay'])
            ->name('personal-payments.pay');
        Route::post('/cash-receipt', [PublicPersonalPaymentController::class, 'cashReceipt'])
            ->name('personal-payments.cash-receipt');
        // 결제창을 닫았을 때 그 시도만 닫는다(보류 마일리지 복원) — 결제 플러그인 결제창 스크립트가 부른다
        Route::post('/window-closed', [PublicPersonalPaymentController::class, 'windowClosed'])
            ->name('personal-payments.window-closed');
    });

/*
|--------------------------------------------------------------------------
| Authenticated User API Routes (인증 사용자)
|--------------------------------------------------------------------------
*/
// 찜(위시리스트) API
// POST /api/modules/sirsoft-ecommerce/wishlist/toggle - 찜 토글
// GET  /api/modules/sirsoft-ecommerce/wishlist - 찜 목록 조회
// DELETE /api/modules/sirsoft-ecommerce/wishlist/{id} - 찜 삭제
Route::prefix('wishlist')->middleware('auth:sanctum')->group(function () {
    Route::post('/toggle', [WishlistController::class, 'toggle'])
        ->middleware('throttle:sirsoft-ecommerce.wishlist-write')
        ->name('wishlist.toggle');

    Route::get('/', [WishlistController::class, 'index'])
        ->name('wishlist.index');

    Route::delete('/{id}', [WishlistController::class, 'destroy'])
        ->whereNumber('id')
        ->middleware('throttle:sirsoft-ecommerce.wishlist-write')
        ->name('wishlist.destroy');
});

// 사용자 쿠폰함/마일리지 API
// GET  /api/modules/sirsoft-ecommerce/user/coupons - 쿠폰함 목록
// GET  /api/modules/sirsoft-ecommerce/user/coupons/available - 사용 가능 쿠폰 목록
// GET  /api/modules/sirsoft-ecommerce/user/mileage - 마일리지 잔액 조회
// GET  /api/modules/sirsoft-ecommerce/user/mileage/max-usable - 사용 가능 최대 마일리지
Route::prefix('user')->middleware('auth:sanctum')->group(function () {
    Route::prefix('coupons')->group(function () {
        Route::get('/', [UserCouponController::class, 'index'])
            ->name('user.coupons.index');

        Route::get('/available', [UserCouponController::class, 'available'])
            ->name('user.coupons.available');

        Route::get('/downloadable', [UserCouponController::class, 'downloadable'])
            ->name('user.coupons.downloadable');

        // 쿠폰 받기(단건·일괄)는 같은 요청 제한을 나눠 쓴다 — 회원당 분당 한도
        Route::post('/{couponId}/download', [UserCouponController::class, 'download'])
            ->where('couponId', '[0-9]+')
            ->middleware('throttle:sirsoft-ecommerce.coupon-download')
            ->name('user.coupons.download');

        // POST /api/modules/sirsoft-ecommerce/user/coupons/bulk-download - 쿠폰 일괄 받기
        Route::post('/bulk-download', [UserCouponController::class, 'bulkDownload'])
            ->middleware('throttle:sirsoft-ecommerce.coupon-download')
            ->name('user.coupons.bulk-download');
    });

    // 타임세일 시작 알림 신청 API
    // POST   /api/modules/sirsoft-ecommerce/user/time-sales/{id}/subscription - 신청
    // DELETE /api/modules/sirsoft-ecommerce/user/time-sales/{id}/subscription - 취소
    Route::middleware('permission:user,sirsoft-ecommerce.user-time-sale-subscriptions.manage')->group(function () {
        Route::post('time-sales/{id}/subscription', [TimeSaleSubscriptionController::class, 'store'])->whereNumber('id')->name('user.time-sales.subscribe');
        Route::delete('time-sales/{id}/subscription', [TimeSaleSubscriptionController::class, 'destroy'])->whereNumber('id')->name('user.time-sales.unsubscribe');
    });

    // 내 회원등급 API
    // GET /api/modules/sirsoft-ecommerce/user/member-grade - 내 등급·혜택·다음 등급까지·강등 예상
    // GET /api/modules/sirsoft-ecommerce/user/member-grade/history - 내 등급 이력
    Route::prefix('member-grade')->middleware('permission:user,sirsoft-ecommerce.user-member-grade.read')->group(function () {
        Route::get('/', [UserMemberGradeController::class, 'show'])
            ->name('user.member-grade.show');
        Route::get('/history', [UserMemberGradeController::class, 'history'])
            ->name('user.member-grade.history');
    });

    // 마일리지 API
    Route::prefix('mileage')->group(function () {
        Route::get('/', [UserMileageController::class, 'balance'])
            ->name('user.mileage.balance');

        Route::get('/max-usable', [UserMileageController::class, 'maxUsable'])
            ->name('user.mileage.max-usable');

        Route::get('/history', [UserMileageController::class, 'history'])
            ->name('user.mileage.history');
    });

    // 주문 API
    // GET  /api/modules/sirsoft-ecommerce/user/orders - 주문 목록 조회 (마이페이지)
    // GET  /api/modules/sirsoft-ecommerce/user/orders/{id} - ID로 주문 상세 조회
    // GET  /api/modules/sirsoft-ecommerce/user/orders/{orderNumber} - 주문번호로 조회 (회원/비회원 공유 — 그룹 밖에 별도 등록)
    // POST /api/modules/sirsoft-ecommerce/user/orders - 주문 생성 (회원/비회원 공유 — 그룹 밖에 별도 등록, optional.sanctum)
    Route::prefix('orders')->group(function () {
        Route::get('/', [UserOrderController::class, 'index'])
            ->name('user.orders.index');

        Route::get('/{id}', [UserOrderController::class, 'show'])
            ->whereNumber('id')
            ->name('user.orders.show-by-id');

        // POST /api/modules/sirsoft-ecommerce/user/orders/{id}/cancel - 주문 취소 (마이페이지)
        Route::post('/{id}/cancel', [UserOrderController::class, 'cancel'])
            ->whereNumber('id')
            ->middleware('permission:user,sirsoft-ecommerce.user-orders.cancel')
            ->name('user.orders.cancel');

        // POST /api/modules/sirsoft-ecommerce/user/orders/{id}/estimate-refund - 환불 예상금액 조회
        Route::post('/{id}/estimate-refund', [UserOrderController::class, 'estimateRefund'])
            ->whereNumber('id')
            ->middleware('permission:user,sirsoft-ecommerce.user-orders.cancel')
            ->name('user.orders.estimate-refund');

        // PUT /api/modules/sirsoft-ecommerce/user/orders/{id}/shipping-address - 배송지 변경
        Route::put('/{id}/shipping-address', [UserOrderController::class, 'updateShippingAddress'])
            ->whereNumber('id')
            ->name('user.orders.update-shipping-address');

        // PUT /api/modules/sirsoft-ecommerce/user/orders/{id}/extra-fields - 주문서 추가 항목 수정 (배송 전 상태)
        Route::put('/{id}/extra-fields', [UserOrderController::class, 'updateExtraFields'])
            ->whereNumber('id')
            ->name('user.orders.update-extra-fields');

        // POST /api/modules/sirsoft-ecommerce/user/orders/{id}/options/{optionId}/confirm - 구매확정
        Route::post('/{id}/options/{optionId}/confirm', [UserOrderController::class, 'confirmOption'])
            ->whereNumber('id')
            ->whereNumber('optionId')
            ->middleware('permission:user,sirsoft-ecommerce.user-orders.confirm')
            ->name('user.orders.confirm-option');

        // POST /api/modules/sirsoft-ecommerce/user/orders/{id}/reorder - 재주문 (장바구니에 일괄 추가)
        // 장바구니 일괄 담기이므로 장바구니 쓰기와 같은 제한기로 센다
        Route::post('/{id}/reorder', [UserOrderController::class, 'reorder'])
            ->middleware('throttle:sirsoft-ecommerce.cart-write')
            ->whereNumber('id')
            ->name('user.orders.reorder');

        // GET /api/modules/sirsoft-ecommerce/user/orders/{id}/cash-receipt - 현금영수증 상태 조회
        Route::get('/{id}/cash-receipt', [UserCashReceiptController::class, 'show'])
            ->whereNumber('id')
            ->name('user.orders.cash-receipt.show');

        // POST /api/modules/sirsoft-ecommerce/user/orders/{id}/cash-receipt - 현금영수증 사후 발급
        // 발급취소는 제공하지 않는다 (관리자 전용).
        Route::post('/{id}/cash-receipt', [UserCashReceiptController::class, 'issue'])
            ->whereNumber('id')
            ->name('user.orders.cash-receipt.issue');

        // ── 클레임(교환/반품/취소·환불) 신청 — 주문 스코프 ─────────────────
        // GET /api/modules/sirsoft-ecommerce/user/orders/{id}/claims - 이 주문의 신청 내역 (마이페이지 주문상세 섹션)
        Route::get('/{id}/claims', [UserClaimController::class, 'orderClaims'])
            ->whereNumber('id')
            ->middleware('permission:user,sirsoft-ecommerce.user-claims.read')
            ->name('user.orders.claims.index');

        // GET /api/modules/sirsoft-ecommerce/user/orders/{id}/claimable-options - 클레임 가능 상품·유형·사유·설정
        Route::get('/{id}/claimable-options', [UserClaimController::class, 'claimableOptions'])
            ->whereNumber('id')
            ->middleware('permission:user,sirsoft-ecommerce.user-claims.read')
            ->name('user.orders.claimable-options');

        // POST /api/modules/sirsoft-ecommerce/user/orders/{id}/claims/preview - 신청 미리보기
        Route::post('/{id}/claims/preview', [UserClaimController::class, 'preview'])
            ->whereNumber('id')
            ->middleware('permission:user,sirsoft-ecommerce.user-claims.request')
            ->name('user.orders.claims.preview');

        // POST /api/modules/sirsoft-ecommerce/user/orders/{id}/exchanges · /returns · /refund-requests - 신청 3종
        Route::post('/{id}/exchanges', [UserClaimController::class, 'storeExchange'])
            ->whereNumber('id')
            ->middleware('permission:user,sirsoft-ecommerce.user-claims.request')
            ->name('user.orders.exchanges.store');
        Route::post('/{id}/returns', [UserClaimController::class, 'storeReturn'])
            ->whereNumber('id')
            ->middleware('permission:user,sirsoft-ecommerce.user-claims.request')
            ->name('user.orders.returns.store');
        // 즉시 취소 분기는 「주문 취소」(`user-orders.cancel`) 권한도 컨트롤러가 본다(`HandlesClaimActions::respondStoreRefund()`).
        Route::post('/{id}/refund-requests', [UserClaimController::class, 'storeRefund'])
            ->whereNumber('id')
            ->middleware('permission:user,sirsoft-ecommerce.user-claims.request')
            ->name('user.orders.refund-requests.store');

        // POST /api/modules/sirsoft-ecommerce/user/orders/{id}/claims/images - 첨부 업로드 (신청서 작성 중, 주문 스코프 · 신청서 미귀속)
        Route::post('/{id}/claims/images', [ClaimImageController::class, 'store'])
            ->whereNumber('id')
            ->middleware('permission:user,sirsoft-ecommerce.user-claims.request')
            ->name('user.orders.claim-images.store');
    });

    // 클레임 API (인증 사용자) — 신청 내역·상세·수정·철회·첨부 삭제·추가결제
    // GET    /api/modules/sirsoft-ecommerce/user/claims?type=exchange|return|refund|cancel - 신청 내역 (유형 서브탭)
    // GET    /api/modules/sirsoft-ecommerce/user/claims/{claimNumber} - 상세
    // PATCH  /api/modules/sirsoft-ecommerce/user/claims/{claimNumber} - 수정 (승인 전 — 사유·상세·첨부·재발송지)
    // POST   /api/modules/sirsoft-ecommerce/user/claims/{claimNumber}/withdraw - 철회
    // DELETE /api/modules/sirsoft-ecommerce/user/claims/images/{image} - 첨부 삭제
    Route::prefix('claims')->group(function () {
        Route::get('/', [UserClaimController::class, 'index'])
            ->middleware('permission:user,sirsoft-ecommerce.user-claims.read')
            ->name('user.claims.index');

        // 정적 경로(images)가 와일드카드({claimNumber}) 보다 먼저 정의되어야 한다.
        Route::delete('/images/{image}', [ClaimImageController::class, 'destroy'])
            ->whereNumber('image')
            ->middleware('permission:user,sirsoft-ecommerce.user-claims.request')
            ->name('user.claims.images.destroy');

        Route::get('/{claimNumber}', [UserClaimController::class, 'show'])
            ->middleware('permission:user,sirsoft-ecommerce.user-claims.read')
            ->name('user.claims.show');
        Route::patch('/{claimNumber}', [UserClaimController::class, 'update'])
            ->middleware('permission:user,sirsoft-ecommerce.user-claims.request')
            ->name('user.claims.update');
        Route::post('/{claimNumber}/withdraw', [UserClaimController::class, 'withdraw'])
            ->middleware('permission:user,sirsoft-ecommerce.user-claims.withdraw')
            ->name('user.claims.withdraw');
    });

    // 마이페이지 개인결제 목록 (본인 것만)
    // GET /api/modules/sirsoft-ecommerce/user/personal-payments
    Route::get('/personal-payments', [UserPersonalPaymentController::class, 'index'])
        ->middleware('permission:user,sirsoft-ecommerce.user-personal-payments.read')
        ->name('user.personal-payments.index');

    // 클레임 추가결제 API (인증 사용자)
    // POST /api/modules/sirsoft-ecommerce/user/claim-payments/{paymentNumber}/pay - 결제 시작 (결제 수단 확정)
    // POST /api/modules/sirsoft-ecommerce/user/claim-payments/{paymentNumber}/approve - PG 승인 콜백
    Route::prefix('claim-payments')->middleware('permission:user,sirsoft-ecommerce.user-claims.pay')->group(function () {
        Route::post('/{paymentNumber}/pay', [UserClaimPaymentController::class, 'pay'])
            ->name('user.claim-payments.pay');
        Route::post('/{paymentNumber}/approve', [UserClaimPaymentController::class, 'approve'])
            ->name('user.claim-payments.approve');
    });

    // 리뷰 API (인증 사용자)
    // GET    /api/modules/sirsoft-ecommerce/user/reviews/can-write/{orderOptionId} - 작성 가능 여부
    // POST   /api/modules/sirsoft-ecommerce/user/reviews - 리뷰 작성
    // DELETE /api/modules/sirsoft-ecommerce/user/reviews/{review} - 내 리뷰 삭제
    // POST   /api/modules/sirsoft-ecommerce/user/reviews/{review}/images - 이미지 업로드
    // DELETE /api/modules/sirsoft-ecommerce/user/reviews/{review}/images/{image} - 이미지 삭제
    Route::prefix('reviews')->group(function () {
        // GET /api/modules/sirsoft-ecommerce/user/reviews - 내 리뷰 목록 (마이페이지 내 리뷰) — 문의 목록과 같게 별도 권한 없이 인증만
        Route::get('/', [UserProductReviewController::class, 'index'])
            ->name('user.reviews.index');

        // 작성 가능 여부 확인 - 와일드카드보다 먼저 정의
        Route::get('/can-write/{orderOptionId}', [UserProductReviewController::class, 'canWrite'])
            ->whereNumber('orderOptionId')
            ->name('user.reviews.can-write');

        Route::post('/', [UserProductReviewController::class, 'store'])
            ->middleware(['throttle:sirsoft-ecommerce.review-write', 'permission:user,sirsoft-ecommerce.user-reviews.write'])
            ->name('user.reviews.store');

        Route::delete('/{review}', [UserProductReviewController::class, 'destroy'])
            ->middleware('permission:user,sirsoft-ecommerce.user-reviews.write')
            ->whereNumber('review')
            ->name('user.reviews.destroy');

        // 리뷰 이미지 관리
        Route::post('/{review}/images', [ReviewImageController::class, 'store'])
            ->middleware('permission:user,sirsoft-ecommerce.user-reviews.write')
            ->whereNumber('review')
            ->name('user.reviews.images.store');

        Route::delete('/{review}/images/{image}', [ReviewImageController::class, 'destroy'])
            ->middleware('permission:user,sirsoft-ecommerce.user-reviews.write')
            ->whereNumber('review')
            ->whereNumber('image')
            ->name('user.reviews.images.destroy');
    });

    // 상품 1:1 문의 마이페이지 / 수정 / 삭제 / 답변 API
    // GET    /api/modules/sirsoft-ecommerce/user/inquiries
    // PUT    /api/modules/sirsoft-ecommerce/user/inquiries/{inquiryId}
    // DELETE /api/modules/sirsoft-ecommerce/user/inquiries/{inquiryId}
    // POST   /api/modules/sirsoft-ecommerce/user/inquiries/{inquiryId}/reply
    // PUT    /api/modules/sirsoft-ecommerce/user/inquiries/{inquiryId}/reply
    // DELETE /api/modules/sirsoft-ecommerce/user/inquiries/{inquiryId}/reply
    Route::prefix('inquiries')->group(function () {
        Route::get('/', [UserProductInquiryController::class, 'index'])
            ->name('user.inquiries.index');

        Route::put('/{inquiryId}', [UserProductInquiryController::class, 'update'])
            ->whereNumber('inquiryId')
            ->name('user.inquiries.update');

        Route::delete('/{inquiryId}', [UserProductInquiryController::class, 'destroy'])
            ->whereNumber('inquiryId')
            ->name('user.inquiries.destroy');

        Route::post('/{inquiryId}/reply', [UserProductInquiryController::class, 'reply'])
            ->whereNumber('inquiryId')
            ->name('user.inquiries.reply');

        Route::put('/{inquiryId}/reply', [UserProductInquiryController::class, 'updateReply'])
            ->whereNumber('inquiryId')
            ->name('user.inquiries.reply.update');

        Route::delete('/{inquiryId}/reply', [UserProductInquiryController::class, 'destroyReply'])
            ->whereNumber('inquiryId')
            ->name('user.inquiries.reply.destroy');
    });

    // 배송지 관리 API
    // GET    /api/modules/sirsoft-ecommerce/user/addresses - 배송지 목록 조회
    // POST   /api/modules/sirsoft-ecommerce/user/addresses - 배송지 등록
    // GET    /api/modules/sirsoft-ecommerce/user/addresses/{id} - 배송지 상세 조회
    // PUT    /api/modules/sirsoft-ecommerce/user/addresses/{id} - 배송지 수정
    // DELETE /api/modules/sirsoft-ecommerce/user/addresses/{id} - 배송지 삭제
    // PATCH  /api/modules/sirsoft-ecommerce/user/addresses/{id}/default - 기본 배송지 설정
    Route::prefix('addresses')->group(function () {
        Route::get('/', [UserAddressController::class, 'index'])
            ->name('user.addresses.index');

        Route::post('/', [UserAddressController::class, 'store'])
            ->name('user.addresses.store');

        Route::get('/{id}', [UserAddressController::class, 'show'])
            ->whereNumber('id')
            ->name('user.addresses.show');

        Route::put('/{id}', [UserAddressController::class, 'update'])
            ->whereNumber('id')
            ->name('user.addresses.update');

        Route::delete('/{id}', [UserAddressController::class, 'destroy'])
            ->whereNumber('id')
            ->name('user.addresses.destroy');

        Route::patch('/{id}/default', [UserAddressController::class, 'setDefault'])
            ->whereNumber('id')
            ->name('user.addresses.set-default');
    });

    // 결제 통화 설정 API (A3 — 유저별 영속 통화)
    // GET /api/modules/sirsoft-ecommerce/user/currency - 현재 선호 통화 조회
    // PUT /api/modules/sirsoft-ecommerce/user/currency - 선호 통화 저장(등록 통화만)
    Route::get('currency', [UserCurrencyController::class, 'show'])
        ->name('user.currency.show');
    Route::put('currency', [UserCurrencyController::class, 'update'])
        ->name('user.currency.update');

    // 배송국가 설정 API (MP08 후속 — 유저별 영속 배송국가)
    // GET /api/modules/sirsoft-ecommerce/user/shipping-country - 현재 선호 배송국가 조회
    // PUT /api/modules/sirsoft-ecommerce/user/shipping-country - 선호 배송국가 저장(활성 국가만)
    Route::get('shipping-country', [UserShippingCountryController::class, 'show'])
        ->name('user.shipping-country.show');
    Route::put('shipping-country', [UserShippingCountryController::class, 'update'])
        ->name('user.shipping-country.update');
});

/*
|--------------------------------------------------------------------------
| Admin API Routes (관리자 인증 필요)
|--------------------------------------------------------------------------
*/
// 본문 미디어 서빙 — 권한 미들웨어 없음(<img>·<video> 는 Bearer 없음). 게이트는 서비스가 맡는다:
// 상품은 「전시 중 또는 관리자 또는 서명」, 공통 정보는 공개
Route::get('content-media/{hash}', [PublicContentMediaController::class, 'show'])
    ->middleware(['optional.sanctum', 'throttle:600,1'])
    ->where('hash', '[a-zA-Z0-9]{12}')
    ->name('content-media.show');

// 관리자 영역 라우트
Route::prefix('admin')->middleware(['auth:sanctum', 'admin'])->group(function () {

    // 본문 미디어 업로드 계약·업로드 — 상품 설명·공통 정보 편집기. 소유 종류별 권한은 컨트롤러가 다시 본다
    Route::get('content-media/target', [AdminContentMediaController::class, 'target'])
        ->middleware('permission:admin,sirsoft-ecommerce.products.create|sirsoft-ecommerce.products.update|sirsoft-ecommerce.product-common-infos.create|sirsoft-ecommerce.product-common-infos.update,false')
        ->name('admin.content-media.target');
    Route::post('content-media', [AdminContentMediaController::class, 'upload'])
        ->middleware(['throttle:60,1,sirsoft-ecommerce.content-media-upload', 'permission:admin,sirsoft-ecommerce.products.create|sirsoft-ecommerce.products.update|sirsoft-ecommerce.product-common-infos.create|sirsoft-ecommerce.product-common-infos.update,false'])
        ->name('admin.content-media.upload');

    // 대시보드 API (관리자 대시보드 이커머스 영역)
    // GET /api/modules/sirsoft-ecommerce/admin/dashboard/overview         - 오늘 상태 배지별 주문 수
    // GET /api/modules/sirsoft-ecommerce/admin/dashboard/sales-graph      - 7일 판매 추세 + 합계 + 변화율
    // GET /api/modules/sirsoft-ecommerce/admin/dashboard/recent-reviews   - 최신 리뷰
    // GET /api/modules/sirsoft-ecommerce/admin/dashboard/pending-inquiries - 미답변 문의
    Route::get('dashboard/overview', [DashboardController::class, 'overview'])
        ->middleware('permission:admin,sirsoft-ecommerce.dashboard.view')
        ->name('admin.dashboard.overview');

    Route::get('dashboard/sales-graph', [DashboardController::class, 'salesGraph'])
        ->middleware('permission:admin,sirsoft-ecommerce.dashboard.view')
        ->name('admin.dashboard.sales-graph');

    Route::get('dashboard/recent-reviews', [DashboardController::class, 'recentReviews'])
        ->middleware('permission:admin,sirsoft-ecommerce.dashboard.view')
        ->name('admin.dashboard.recent-reviews');

    Route::get('dashboard/pending-inquiries', [DashboardController::class, 'pendingInquiries'])
        ->middleware('permission:admin,sirsoft-ecommerce.dashboard.view')
        ->name('admin.dashboard.pending-inquiries');

    // 환경설정 API
    // GET  /api/modules/sirsoft-ecommerce/admin/settings - 전체 설정 조회
    // PUT  /api/modules/sirsoft-ecommerce/admin/settings - 설정 저장
    // GET  /api/modules/sirsoft-ecommerce/admin/settings/{category} - 카테고리별 조회
    Route::get('settings', [EcommerceSettingsController::class, 'index'])
        ->middleware('permission:admin,sirsoft-ecommerce.settings.read')
        ->name('admin.settings.index');

    Route::put('settings', [EcommerceSettingsController::class, 'store'])
        ->middleware('permission:admin,sirsoft-ecommerce.settings.update')
        ->name('admin.settings.store');

    // PUT  /api/modules/sirsoft-ecommerce/admin/settings/banks - 은행 목록만 저장
    Route::put('settings/banks', [EcommerceSettingsController::class, 'storeBanks'])
        ->middleware('permission:admin,sirsoft-ecommerce.settings.update')
        ->name('admin.settings.store-banks');

    // POST /api/modules/sirsoft-ecommerce/admin/inquiry/ensure-board - 상품 문의 게시판을 만들어 설정에 연결
    Route::post('inquiry/ensure-board', [EcommerceSettingsController::class, 'ensureInquiryBoard'])
        ->middleware('permission:admin,sirsoft-ecommerce.settings.update')
        ->name('admin.inquiry.ensure-board');

    Route::get('settings/seo-cache-info', [EcommerceSettingsController::class, 'seoCacheInfo'])
        ->middleware('permission:admin,sirsoft-ecommerce.settings.read')
        ->name('admin.settings.seo-cache-info');

    // GET  /api/modules/sirsoft-ecommerce/admin/settings/privacy-retention-preview - 보유기간 처리 대상 건수
    Route::get('settings/privacy-retention-preview', [EcommerceSettingsController::class, 'privacyRetentionPreview'])
        ->middleware('permission:admin,sirsoft-ecommerce.settings.read')
        ->name('admin.settings.privacy-retention-preview');

    // GET  /api/modules/sirsoft-ecommerce/admin/settings/auto-confirm-preview?days= - 자동 구매확정 대상 건수
    Route::get('settings/auto-confirm-preview', [EcommerceSettingsController::class, 'autoConfirmPreview'])
        ->middleware('permission:admin,sirsoft-ecommerce.settings.read')
        ->name('admin.settings.auto-confirm-preview');

    Route::get('settings/{category}', [EcommerceSettingsController::class, 'show'])
        ->middleware('permission:admin,sirsoft-ecommerce.settings.read')
        ->name('admin.settings.show');

    // 환경설정 「본인인증 정책」 탭 — 코어 정책 표에서 이커머스 몫(source_identifier=sirsoft-ecommerce)만 다룬다.
    // 조회는 identity.policies.read, 추가·수정·삭제는 identity.policies.update(응답 abilities 와 같은 권한).
    // 이커머스 몫이 아닌 정책 ID 는 404 로 답한다.
    // GET    /api/modules/sirsoft-ecommerce/admin/identity-policies       - 목록
    // POST   /api/modules/sirsoft-ecommerce/admin/identity-policies       - 운영자 정책 추가
    // PUT    /api/modules/sirsoft-ecommerce/admin/identity-policies/{id}  - 수정(활성 토글 포함)
    // DELETE /api/modules/sirsoft-ecommerce/admin/identity-policies/{id}  - 운영자 정책 삭제
    Route::get('identity-policies', [AdminIdentityPolicyController::class, 'index'])
        ->middleware('permission:admin,sirsoft-ecommerce.identity.policies.read')
        ->name('admin.identity-policies.index');
    Route::post('identity-policies', [AdminIdentityPolicyController::class, 'store'])
        ->middleware('permission:admin,sirsoft-ecommerce.identity.policies.update')
        ->name('admin.identity-policies.store');
    Route::put('identity-policies/{id}', [AdminIdentityPolicyController::class, 'update'])
        ->whereNumber('id')
        ->middleware('permission:admin,sirsoft-ecommerce.identity.policies.update')
        ->name('admin.identity-policies.update');
    Route::delete('identity-policies/{id}', [AdminIdentityPolicyController::class, 'destroy'])
        ->whereNumber('id')
        ->middleware('permission:admin,sirsoft-ecommerce.identity.policies.update')
        ->name('admin.identity-policies.destroy');

    // 타임세일 관리 API
    // GET admin/time-sales(목록) · POST(생성) · GET/PUT/DELETE admin/time-sales/{id}
    // V1: PATCH {id}/visibility(노출 스위치) · PATCH bulk-visibility(일괄 노출) · DELETE bulk(일괄 삭제) / V2: GET overlaps(기간 겹침 상품)
    Route::prefix('time-sales')->group(function () {
        Route::get('/', [TimeSaleController::class, 'index'])->middleware('permission:admin,sirsoft-ecommerce.time-sales.read')->name('admin.time-sales.index');
        Route::get('/overlaps', [TimeSaleController::class, 'overlaps'])->middleware('permission:admin,sirsoft-ecommerce.time-sales.read')->name('admin.time-sales.overlaps');
        Route::patch('/bulk-visibility', [TimeSaleController::class, 'bulkVisibility'])->middleware('permission:admin,sirsoft-ecommerce.time-sales.update')->name('admin.time-sales.bulk-visibility');
        Route::delete('/bulk', [TimeSaleController::class, 'bulkDestroy'])->middleware('permission:admin,sirsoft-ecommerce.time-sales.delete')->name('admin.time-sales.bulk-destroy');
        Route::patch('/{id}/visibility', [TimeSaleController::class, 'updateVisibility'])->whereNumber('id')->middleware('permission:admin,sirsoft-ecommerce.time-sales.update')->name('admin.time-sales.visibility');
        Route::post('/', [TimeSaleController::class, 'store'])->middleware('permission:admin,sirsoft-ecommerce.time-sales.create')->name('admin.time-sales.store');
        Route::get('/{id}', [TimeSaleController::class, 'show'])->whereNumber('id')->middleware('permission:admin,sirsoft-ecommerce.time-sales.read')->name('admin.time-sales.show');
        Route::put('/{id}', [TimeSaleController::class, 'update'])->whereNumber('id')->middleware('permission:admin,sirsoft-ecommerce.time-sales.update')->name('admin.time-sales.update');
        Route::delete('/{id}', [TimeSaleController::class, 'destroy'])->whereNumber('id')->middleware('permission:admin,sirsoft-ecommerce.time-sales.delete')->name('admin.time-sales.destroy');
    });

    // 회원등급 관리 API
    Route::prefix('member-grades')->group(function () {
        $read = 'permission:admin,sirsoft-ecommerce.member-grades.read';
        $update = 'permission:admin,sirsoft-ecommerce.member-grades.update';
        $assignRead = 'permission:admin,sirsoft-ecommerce.member-grade-assignments.read';
        $assignUpdate = 'permission:admin,sirsoft-ecommerce.member-grade-assignments.update';

        // GET  admin/member-grades - 등급 목록(회원 수) / POST - 등급 추가
        // 등급 목록은 회원 목록 등급 필터 칩·등급 변경 창도 쓴다 — 등급 조회 또는 등급 배정 조회 권한 중 하나면 받는다
        Route::get('/', [MemberGradeController::class, 'index'])->middleware('permission:admin,sirsoft-ecommerce.member-grades.read|sirsoft-ecommerce.member-grade-assignments.read,false')->name('admin.member-grades.index');
        Route::post('/', [MemberGradeController::class, 'store'])->middleware($update)->name('admin.member-grades.store');
        // POST admin/member-grades/icon-upload - 배지 아이콘 업로드(계획 V14) — 코어 메뉴 권한 없이 등급 수정 권한으로 받는다
        Route::post('/icon-upload', [MemberGradeController::class, 'uploadIcon'])->middleware($update)->name('admin.member-grades.icon-upload');
        // PUT  admin/member-grades/reorder - 순서 변경 (위가 높은 등급)
        Route::put('/reorder', [MemberGradeController::class, 'reorder'])->middleware($update)->name('admin.member-grades.reorder');
        // GET/PUT admin/member-grades/policy - 등급 정책 (member_grade.*)
        Route::get('/policy', [MemberGradeController::class, 'policy'])->middleware($read)->name('admin.member-grades.policy');
        Route::put('/policy', [MemberGradeController::class, 'updatePolicy'])->middleware($update)->name('admin.member-grades.policy.update');
        // POST admin/member-grades/evaluate/preview|run, GET .../evaluate/runs/{runId} - 지금 산정
        Route::post('/evaluate/preview', [MemberGradeController::class, 'evaluatePreview'])->middleware($update)->name('admin.member-grades.evaluate.preview');
        Route::post('/evaluate/run', [MemberGradeController::class, 'evaluateRun'])->middleware($update)->name('admin.member-grades.evaluate.run');
        Route::get('/evaluate/runs/{runId}', [MemberGradeController::class, 'evaluateRunState'])->middleware($update)->name('admin.member-grades.evaluate.state');
        // POST admin/member-grades/assign - 수동 지정
        Route::post('/assign', [MemberGradeController::class, 'assign'])->middleware($assignUpdate)->name('admin.member-grades.assign');
        // GET admin/member-grades/pending, POST .../pending/approve|reject - 변경 대기
        Route::get('/pending', [MemberGradeController::class, 'pending'])->middleware($assignRead)->name('admin.member-grades.pending');
        Route::post('/pending/approve', [MemberGradeController::class, 'approve'])->middleware($assignUpdate)->name('admin.member-grades.pending.approve');
        Route::post('/pending/reject', [MemberGradeController::class, 'reject'])->middleware($assignUpdate)->name('admin.member-grades.pending.reject');
        // GET admin/member-grades/schedule - 대시보드 카드 (다음 산정일 · 승급·강등 예정 · 승인 대기 회원 수)
        Route::get('/schedule', [MemberGradeController::class, 'schedule'])->middleware($read)->name('admin.member-grades.schedule');
        // GET admin/member-grades/stats - 현황 탭 (등급별 회원 수는 매번 · 월별 확정 매출·할인액은 1시간 캐시)
        Route::get('/stats', [MemberGradeController::class, 'stats'])->middleware($read)->name('admin.member-grades.stats');
        // GET admin/member-grades/users/{userId} - 회원 상세 등급 탭
        Route::get('/users/{userId}', [MemberGradeController::class, 'userGrade'])->where('userId', '[0-9]+|[0-9a-fA-F-]{36}')->middleware($assignRead)->name('admin.member-grades.user');
        // GET/PUT/DELETE admin/member-grades/{id}, GET .../{id}/members
        Route::get('/{id}', [MemberGradeController::class, 'show'])->whereNumber('id')->middleware($read)->name('admin.member-grades.show');
        Route::put('/{id}', [MemberGradeController::class, 'update'])->whereNumber('id')->middleware($update)->name('admin.member-grades.update');
        Route::delete('/{id}', [MemberGradeController::class, 'destroy'])->whereNumber('id')->middleware($update)->name('admin.member-grades.destroy');
        Route::get('/{id}/members', [MemberGradeController::class, 'members'])->whereNumber('id')->middleware($assignRead)->name('admin.member-grades.members');
    });

    // 마일리지 내역 관리 API
    Route::prefix('mileage-transactions')->group(function () {
        Route::get('/', [MileageTransactionController::class, 'index'])
            ->middleware('permission:admin,sirsoft-ecommerce.mileage.read')
            ->name('admin.mileage-transactions.index');

        Route::post('/', [MileageTransactionController::class, 'store'])
            ->middleware('permission:admin,sirsoft-ecommerce.mileage.manage')
            ->name('admin.mileage-transactions.store');

        Route::post('extend-expiry', [MileageTransactionController::class, 'extendExpiry'])
            ->middleware('permission:admin,sirsoft-ecommerce.mileage.manage')
            ->name('admin.mileage-transactions.extend-expiry');

        // 적립건 편집 (사유·만료일 변경) — 원장 불변, 적립계 부가 필드만 보정
        Route::patch('{id}', [MileageTransactionController::class, 'update'])
            ->whereNumber('id')
            ->middleware('permission:admin,sirsoft-ecommerce.mileage.manage')
            ->name('admin.mileage-transactions.update');

        Route::get('{id}/linked', [MileageTransactionController::class, 'linked'])
            ->whereNumber('id')
            ->middleware('permission:admin,sirsoft-ecommerce.mileage.read')
            ->name('admin.mileage-transactions.linked');
    });

    // 회원 결제 통화·배송국가 변경 — 폐기 예고(deprecated, 1.3.0). 번들 관리자 회원 수정 화면은 이제 코어 회원
    // 저장(PUT /api/admin/users/{user}) 본문에 함께 실어 보내고 코어가 회원 항목 선언대로
    // 검증하고 UserPreferenceFieldHandler 로 저장한다. 이 두 라우트는 그 변경 전 관리자 템플릿과 함께 쓰는 사이트를 위해 한 버전 더 남기며,
    // 다음 이커머스 버전에서 제거한다(결정 2026-09-28).
    Route::patch('users/{user}/currency', [AdminUserCurrencyController::class, 'update'])
        ->middleware('permission:admin,sirsoft-ecommerce.user-currency.manage')
        ->name('admin.users.currency.update');

    Route::patch('users/{user}/shipping-country', [AdminUserShippingCountryController::class, 'update'])
        ->middleware('permission:admin,sirsoft-ecommerce.user-shipping-country.manage')
        ->name('admin.users.shipping-country.update');

    Route::post('settings/clear-cache', [EcommerceSettingsController::class, 'clearCache'])
        ->middleware('permission:admin,sirsoft-ecommerce.settings.update')
        ->name('admin.settings.clear-cache');

    // 메일 템플릿 관리
    // 배송정책 관리 API
    // GET    /api/modules/sirsoft-ecommerce/admin/shipping-policies - 배송정책 목록 조회
    // POST   /api/modules/sirsoft-ecommerce/admin/shipping-policies - 배송정책 생성
    // GET    /api/modules/sirsoft-ecommerce/admin/shipping-policies/active - 활성 배송정책 목록
    // GET    /api/modules/sirsoft-ecommerce/admin/shipping-policies/{id} - 배송정책 상세 조회
    // PUT    /api/modules/sirsoft-ecommerce/admin/shipping-policies/{id} - 배송정책 수정
    // DELETE /api/modules/sirsoft-ecommerce/admin/shipping-policies/{id} - 배송정책 삭제
    // PATCH  /api/modules/sirsoft-ecommerce/admin/shipping-policies/{id}/toggle-active - 사용여부 토글
    // DELETE /api/modules/sirsoft-ecommerce/admin/shipping-policies/bulk - 일괄 삭제
    // PATCH  /api/modules/sirsoft-ecommerce/admin/shipping-policies/bulk-toggle-active - 일괄 사용여부 변경
    // GET    /api/modules/sirsoft-ecommerce/admin/shipping-policies/{id}/claim-settings - 클레임 설정 조회 (회수지+국가별 클레임 배송비)
    // PUT    /api/modules/sirsoft-ecommerce/admin/shipping-policies/{id}/claim-settings - 클레임 설정 수정
    Route::prefix('shipping-policies')->group(function () {
        Route::get('/', [ShippingPolicyController::class, 'index'])
            ->middleware('permission:admin,sirsoft-ecommerce.shipping-policies.read')
            ->name('admin.shipping-policies.index');

        Route::post('/', [ShippingPolicyController::class, 'store'])
            ->middleware('permission:admin,sirsoft-ecommerce.shipping-policies.create')
            ->name('admin.shipping-policies.store');

        // 활성 배송정책 목록 (Select 옵션용) - 와일드카드보다 먼저 정의
        Route::get('/active', [ShippingPolicyController::class, 'activeList'])
            ->middleware('permission:admin,sirsoft-ecommerce.shipping-policies.read')
            ->name('admin.shipping-policies.active');

        // 일괄 삭제 - 와일드카드보다 먼저 정의
        Route::delete('/bulk', [ShippingPolicyController::class, 'bulkDestroy'])
            ->middleware('permission:admin,sirsoft-ecommerce.shipping-policies.delete')
            ->name('admin.shipping-policies.bulk-destroy');

        // 일괄 사용여부 변경 - 와일드카드보다 먼저 정의
        Route::patch('/bulk-toggle-active', [ShippingPolicyController::class, 'bulkToggleActive'])
            ->middleware('permission:admin,sirsoft-ecommerce.shipping-policies.update')
            ->name('admin.shipping-policies.bulk-toggle-active');

        // 계산 API 테스트 호출 - 와일드카드보다 먼저 정의 (분당 20회 throttle)
        Route::post('/test-api-call', [ShippingPolicyController::class, 'testApiCall'])
            ->middleware(['permission:admin,sirsoft-ecommerce.shipping-policies.update', 'throttle:20,1,sirsoft-ecommerce.shipping-api-test'])
            ->name('admin.shipping-policies.test-api-call');

        Route::get('/{id}', [ShippingPolicyController::class, 'show'])
            ->middleware('permission:admin,sirsoft-ecommerce.shipping-policies.read')
            ->whereNumber('id')
            ->name('admin.shipping-policies.show');

        Route::put('/{id}', [ShippingPolicyController::class, 'update'])
            ->middleware('permission:admin,sirsoft-ecommerce.shipping-policies.update')
            ->whereNumber('id')
            ->name('admin.shipping-policies.update');

        Route::delete('/{id}', [ShippingPolicyController::class, 'destroy'])
            ->middleware('permission:admin,sirsoft-ecommerce.shipping-policies.delete')
            ->whereNumber('id')
            ->name('admin.shipping-policies.destroy');

        Route::patch('/{id}/toggle-active', [ShippingPolicyController::class, 'toggleActive'])
            ->middleware('permission:admin,sirsoft-ecommerce.shipping-policies.update')
            ->whereNumber('id')
            ->name('admin.shipping-policies.toggle-active');

        Route::patch('/{id}/set-default', [ShippingPolicyController::class, 'setDefault'])
            ->middleware('permission:admin,sirsoft-ecommerce.shipping-policies.update')
            ->whereNumber('id')
            ->name('admin.shipping-policies.set-default');

        // 클레임 설정 (회수지 + 국가별 클레임 배송비 — S6c)
        // GET /api/modules/sirsoft-ecommerce/admin/shipping-policies/{id}/claim-settings
        // PUT /api/modules/sirsoft-ecommerce/admin/shipping-policies/{id}/claim-settings
        Route::get('/{id}/claim-settings', [ShippingPolicyController::class, 'claimSettings'])
            ->middleware('permission:admin,sirsoft-ecommerce.shipping-policies.read')
            ->whereNumber('id')
            ->name('admin.shipping-policies.claim-settings.show');

        Route::put('/{id}/claim-settings', [ShippingPolicyController::class, 'updateClaimSettings'])
            ->middleware('permission:admin,sirsoft-ecommerce.shipping-policies.update')
            ->whereNumber('id')
            ->name('admin.shipping-policies.claim-settings.update');
    });

    // 배송사 관리 API
    // GET    /api/modules/sirsoft-ecommerce/admin/shipping-carriers           - 배송사 목록 조회
    // POST   /api/modules/sirsoft-ecommerce/admin/shipping-carriers           - 배송사 생성
    // GET    /api/modules/sirsoft-ecommerce/admin/shipping-carriers/active    - 활성 배송사 목록 (Select용)
    // GET    /api/modules/sirsoft-ecommerce/admin/shipping-carriers/{id}      - 배송사 상세 조회
    // PUT    /api/modules/sirsoft-ecommerce/admin/shipping-carriers/{id}      - 배송사 수정
    // DELETE /api/modules/sirsoft-ecommerce/admin/shipping-carriers/{id}      - 배송사 삭제
    // PATCH  /api/modules/sirsoft-ecommerce/admin/shipping-carriers/{id}/toggle-status - 상태 토글
    Route::prefix('shipping-carriers')->group(function () {
        Route::get('/', [ShippingCarrierController::class, 'index'])
            ->middleware('permission:admin,sirsoft-ecommerce.settings.read')
            ->name('admin.shipping-carriers.index');

        Route::post('/', [ShippingCarrierController::class, 'store'])
            ->middleware('permission:admin,sirsoft-ecommerce.settings.update')
            ->name('admin.shipping-carriers.store');

        // 활성 배송사 목록 (Select 옵션용) - 와일드카드보다 먼저 정의
        Route::get('/active', [ShippingCarrierController::class, 'active'])
            ->middleware('permission:admin,sirsoft-ecommerce.settings.read')
            ->name('admin.shipping-carriers.active');

        Route::get('/{id}', [ShippingCarrierController::class, 'show'])
            ->middleware('permission:admin,sirsoft-ecommerce.settings.read')
            ->whereNumber('id')
            ->name('admin.shipping-carriers.show');

        Route::put('/{id}', [ShippingCarrierController::class, 'update'])
            ->middleware('permission:admin,sirsoft-ecommerce.settings.update')
            ->whereNumber('id')
            ->name('admin.shipping-carriers.update');

        Route::delete('/{id}', [ShippingCarrierController::class, 'destroy'])
            ->middleware('permission:admin,sirsoft-ecommerce.settings.update')
            ->whereNumber('id')
            ->name('admin.shipping-carriers.destroy');

        Route::patch('/{id}/toggle-status', [ShippingCarrierController::class, 'toggleStatus'])
            ->middleware('permission:admin,sirsoft-ecommerce.settings.update')
            ->whereNumber('id')
            ->name('admin.shipping-carriers.toggle-status');
    });

    // 클레임 사유 관리 API
    // GET    /api/modules/sirsoft-ecommerce/admin/claim-reasons           - 사유 목록 조회
    // POST   /api/modules/sirsoft-ecommerce/admin/claim-reasons           - 사유 생성
    // GET    /api/modules/sirsoft-ecommerce/admin/claim-reasons/active    - 활성 사유 목록 (Select용)
    // GET    /api/modules/sirsoft-ecommerce/admin/claim-reasons/{id}      - 사유 상세 조회
    // PUT    /api/modules/sirsoft-ecommerce/admin/claim-reasons/{id}      - 사유 수정
    // DELETE /api/modules/sirsoft-ecommerce/admin/claim-reasons/{id}      - 사유 삭제
    // PATCH  /api/modules/sirsoft-ecommerce/admin/claim-reasons/{id}/toggle-status - 상태 토글
    Route::prefix('claim-reasons')->group(function () {
        Route::get('/', [ClaimReasonController::class, 'index'])
            ->middleware('permission:admin,sirsoft-ecommerce.settings.read')
            ->name('admin.claim-reasons.index');

        Route::post('/', [ClaimReasonController::class, 'store'])
            ->middleware('permission:admin,sirsoft-ecommerce.settings.update')
            ->name('admin.claim-reasons.store');

        // 활성 사유 목록 (Select 옵션용) - 와일드카드보다 먼저 정의
        // 클레임 화면(목록 사유 필터)도 이 카탈로그를 읽는다. 설정 권한만 받으면 클레임 권한만 가진
        // 운영자(기본 역할 manager)는 진입할 때마다 403 을 받고 사유 필터가 빈다 — 코드와 표시명뿐인
        // 선택지라 클레임 조회 권한으로도 연다(둘 중 하나, OR).
        Route::get('/active', [ClaimReasonController::class, 'active'])
            ->middleware('permission:admin,sirsoft-ecommerce.settings.read|sirsoft-ecommerce.claims.read,false')
            ->name('admin.claim-reasons.active');

        Route::get('/{id}', [ClaimReasonController::class, 'show'])
            ->middleware('permission:admin,sirsoft-ecommerce.settings.read')
            ->whereNumber('id')
            ->name('admin.claim-reasons.show');

        Route::put('/{id}', [ClaimReasonController::class, 'update'])
            ->middleware('permission:admin,sirsoft-ecommerce.settings.update')
            ->whereNumber('id')
            ->name('admin.claim-reasons.update');

        Route::delete('/{id}', [ClaimReasonController::class, 'destroy'])
            ->middleware('permission:admin,sirsoft-ecommerce.settings.update')
            ->whereNumber('id')
            ->name('admin.claim-reasons.destroy');

        Route::patch('/{id}/toggle-status', [ClaimReasonController::class, 'toggleStatus'])
            ->middleware('permission:admin,sirsoft-ecommerce.settings.update')
            ->whereNumber('id')
            ->name('admin.claim-reasons.toggle-status');
    });

    // 추가배송비 템플릿 관리 API
    // GET    /api/modules/sirsoft-ecommerce/admin/extra-fee-templates - 템플릿 목록 조회
    // GET    /api/modules/sirsoft-ecommerce/admin/extra-fee-templates/active-settings - 활성 템플릿 (배송정책용)
    // POST   /api/modules/sirsoft-ecommerce/admin/extra-fee-templates - 템플릿 생성
    // POST   /api/modules/sirsoft-ecommerce/admin/extra-fee-templates/bulk - 일괄 등록 (CSV/Excel)
    // GET    /api/modules/sirsoft-ecommerce/admin/extra-fee-templates/{id} - 템플릿 상세 조회
    // PUT    /api/modules/sirsoft-ecommerce/admin/extra-fee-templates/{id} - 템플릿 수정
    // DELETE /api/modules/sirsoft-ecommerce/admin/extra-fee-templates/{id} - 템플릿 삭제
    // PATCH  /api/modules/sirsoft-ecommerce/admin/extra-fee-templates/{id}/toggle-active - 사용여부 토글
    // DELETE /api/modules/sirsoft-ecommerce/admin/extra-fee-templates/bulk - 일괄 삭제
    // PATCH  /api/modules/sirsoft-ecommerce/admin/extra-fee-templates/bulk-toggle-active - 일괄 사용여부 변경
    Route::prefix('extra-fee-templates')->group(function () {
        Route::get('/', [ExtraFeeTemplateController::class, 'index'])
            ->middleware('permission:admin,sirsoft-ecommerce.shipping-policies.read')
            ->name('admin.extra-fee-templates.index');

        // 활성 템플릿 목록 (배송정책 연동용) - 와일드카드보다 먼저 정의
        Route::get('/active-settings', [ExtraFeeTemplateController::class, 'activeSettings'])
            ->middleware('permission:admin,sirsoft-ecommerce.shipping-policies.read')
            ->name('admin.extra-fee-templates.active-settings');

        // 일괄 등록 (CSV/Excel 업로드) - 와일드카드보다 먼저 정의
        Route::post('/bulk', [ExtraFeeTemplateController::class, 'bulkStore'])
            ->middleware('permission:admin,sirsoft-ecommerce.shipping-policies.create')
            ->name('admin.extra-fee-templates.bulk-store');

        // 일괄 삭제 - 와일드카드보다 먼저 정의
        Route::delete('/bulk', [ExtraFeeTemplateController::class, 'bulkDestroy'])
            ->middleware('permission:admin,sirsoft-ecommerce.shipping-policies.delete')
            ->name('admin.extra-fee-templates.bulk-destroy');

        // 일괄 사용여부 변경 - 와일드카드보다 먼저 정의
        Route::patch('/bulk-toggle-active', [ExtraFeeTemplateController::class, 'bulkToggleActive'])
            ->middleware('permission:admin,sirsoft-ecommerce.shipping-policies.update')
            ->name('admin.extra-fee-templates.bulk-toggle-active');

        Route::post('/', [ExtraFeeTemplateController::class, 'store'])
            ->middleware('permission:admin,sirsoft-ecommerce.shipping-policies.create')
            ->name('admin.extra-fee-templates.store');

        Route::get('/{id}', [ExtraFeeTemplateController::class, 'show'])
            ->middleware('permission:admin,sirsoft-ecommerce.shipping-policies.read')
            ->whereNumber('id')
            ->name('admin.extra-fee-templates.show');

        Route::put('/{id}', [ExtraFeeTemplateController::class, 'update'])
            ->middleware('permission:admin,sirsoft-ecommerce.shipping-policies.update')
            ->whereNumber('id')
            ->name('admin.extra-fee-templates.update');

        Route::delete('/{id}', [ExtraFeeTemplateController::class, 'destroy'])
            ->middleware('permission:admin,sirsoft-ecommerce.shipping-policies.delete')
            ->whereNumber('id')
            ->name('admin.extra-fee-templates.destroy');

        Route::patch('/{id}/toggle-active', [ExtraFeeTemplateController::class, 'toggleActive'])
            ->middleware('permission:admin,sirsoft-ecommerce.shipping-policies.update')
            ->whereNumber('id')
            ->name('admin.extra-fee-templates.toggle-active');
    });

    // 상품 관리 API
    // GET    /api/modules/sirsoft-ecommerce/admin/products - 상품 목록 조회
    // POST   /api/modules/sirsoft-ecommerce/admin/products - 상품 생성
    // GET    /api/modules/sirsoft-ecommerce/admin/products/{id} - 상품 상세 조회
    // PUT    /api/modules/sirsoft-ecommerce/admin/products/{product} - 상품 수정
    // DELETE /api/modules/sirsoft-ecommerce/admin/products/{product} - 상품 삭제
    // PATCH  /api/modules/sirsoft-ecommerce/admin/products/bulk-update - 통합 일괄 업데이트
    // PATCH  /api/modules/sirsoft-ecommerce/admin/products/bulk-labels - 일괄 라벨 붙이기·떼기
    // PATCH  /api/modules/sirsoft-ecommerce/admin/products/bulk-status - 일괄 상태 변경 (deprecated)
    // PATCH  /api/modules/sirsoft-ecommerce/admin/products/bulk-price - 일괄 가격 변경 (deprecated)
    // PATCH  /api/modules/sirsoft-ecommerce/admin/products/bulk-stock - 일괄 재고 변경 (deprecated)
    Route::prefix('products')->group(function () {
        Route::get('/', [AdminProductController::class, 'index'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.read')
            ->name('admin.products.index');

        Route::post('/', [AdminProductController::class, 'store'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.create')
            ->name('admin.products.store');

        // 상품코드 자동 생성
        // POST /api/modules/sirsoft-ecommerce/admin/products/generate-code
        Route::post('/generate-code', [AdminProductController::class, 'generateCode'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.create')
            ->name('admin.products.generate-code');

        // 여러 상품의 옵션 배치 조회 (목록에서 행을 펼칠 때)
        // GET /api/modules/sirsoft-ecommerce/admin/products/options?product_ids[]=1&product_ids[]=2
        //
        // `/{identifier}` 보다 반드시 위에 둔다 — identifier 제약이 [0-9a-zA-Z_-]+(상품코드 규칙과 같은 문자) 라 리터럴
        // "options" 를 삼켜 상품 상세로 잘못 라우팅된다 (generate-code / by-code 와 같은 규칙).
        Route::get('/options', [AdminProductController::class, 'options'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.read')
            ->name('admin.products.options');

        // 상품코드로 조회
        // GET /api/modules/sirsoft-ecommerce/admin/products/by-code/{code}
        Route::get('/by-code/{code}', [AdminProductController::class, 'showByCode'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.read')
            ->name('admin.products.show-by-code');

        // 상품코드로 수정
        // PUT /api/modules/sirsoft-ecommerce/admin/products/by-code/{code}
        Route::put('/by-code/{code}', [AdminProductController::class, 'updateByCode'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.update')
            ->name('admin.products.update-by-code');

        // ID 또는 상품코드(product_code)로 조회 가능
        Route::get('/{identifier}', [AdminProductController::class, 'show'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.read')
            ->where('identifier', '[0-9a-zA-Z_-]+')
            ->name('admin.products.show');

        // 상품 폼 데이터 조회 (수정 모드용)
        // GET /api/modules/sirsoft-ecommerce/admin/products/{product}/form
        Route::get('/{product}/form', [AdminProductController::class, 'showForForm'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.read')
            ->where('product', '[0-9a-zA-Z_-]+')
            ->name('admin.products.show-for-form');

        // 상품 복사용 데이터 조회
        // GET /api/modules/sirsoft-ecommerce/admin/products/{product}/copy
        Route::get('/{product}/copy', [AdminProductController::class, 'showForCopy'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.read')
            ->where('product', '[0-9a-zA-Z_-]+')
            ->name('admin.products.show-for-copy');

        // 상품 삭제 가능 여부 확인
        // GET /api/modules/sirsoft-ecommerce/admin/products/{product}/can-delete
        Route::get('/{product}/can-delete', [AdminProductController::class, 'canDelete'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.delete')
            ->where('product', '[0-9a-zA-Z_-]+')
            ->name('admin.products.can-delete');

        // 상품 활동 로그 조회
        // GET /api/modules/sirsoft-ecommerce/admin/products/{product}/logs
        Route::get('/{product}/logs', [AdminProductController::class, 'logs'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.read')
            ->where('product', '[0-9a-zA-Z_-]+')
            ->name('admin.products.logs');

        Route::put('/{product}', [AdminProductController::class, 'update'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.update')
            ->name('admin.products.update');

        Route::delete('/{product}', [AdminProductController::class, 'destroy'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.delete')
            ->name('admin.products.destroy');

        // 통합 일괄 업데이트 (일괄 변경 + 개별 인라인 수정 동시 처리)
        Route::patch('/bulk-update', [AdminProductController::class, 'bulkUpdate'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.update')
            ->name('admin.products.bulk-update');

        // 기존 일괄 처리 (deprecated - 하위 호환성 유지)
        Route::patch('/bulk-status', [AdminProductController::class, 'bulkUpdateStatus'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.update')
            ->name('admin.products.bulk-status');

        // 여러 상품에 라벨 붙이기·떼기
        Route::patch('/bulk-labels', [AdminProductController::class, 'bulkUpdateLabels'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.update')
            ->name('admin.products.bulk-labels');

        Route::patch('/bulk-price', [AdminProductController::class, 'bulkUpdatePrice'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.update')
            ->name('admin.products.bulk-price');

        Route::patch('/bulk-stock', [AdminProductController::class, 'bulkUpdateStock'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.update')
            ->name('admin.products.bulk-stock');

        // 상품 이미지 관리
        // POST   /api/modules/sirsoft-ecommerce/admin/products/images - 임시 업로드
        // POST   /api/modules/sirsoft-ecommerce/admin/products/{productId}/images - 상품에 직접 업로드
        // DELETE /api/modules/sirsoft-ecommerce/admin/products/images/{id} - 이미지 삭제
        // PATCH  /api/modules/sirsoft-ecommerce/admin/products/images/reorder - 순서 변경
        // PATCH  /api/modules/sirsoft-ecommerce/admin/products/{productId}/images/{imageId}/thumbnail - 대표 이미지 설정
        // 임시 업로드는 등록 화면도 쓴다 — 등록 또는 수정 권한(OR)으로 연다. 이미 있는 상품에 바로 올리는 아래 경로는 수정 권한이다.
        Route::post('/images', [AdminProductController::class, 'uploadImage'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.create|sirsoft-ecommerce.products.update,false')
            ->name('admin.products.images.upload-temp');

        Route::post('/{productId}/images', [AdminProductController::class, 'uploadImage'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.update')
            ->whereNumber('productId')
            ->name('admin.products.images.upload');

        Route::delete('/images/{id}', [AdminProductController::class, 'deleteImage'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.update')
            ->whereNumber('id')
            ->name('admin.products.images.delete');

        Route::patch('/images/reorder', [AdminProductController::class, 'reorderImages'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.update')
            ->name('admin.products.images.reorder');

        Route::patch('/{productId}/images/{imageId}/thumbnail', [AdminProductController::class, 'setThumbnail'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.update')
            ->whereNumber('productId')
            ->whereNumber('imageId')
            ->name('admin.products.images.set-thumbnail');
    });

    // 상품 옵션 일괄 처리 API
    // PATCH /api/modules/sirsoft-ecommerce/admin/options/bulk-update - 통합 일괄 업데이트
    // PATCH /api/modules/sirsoft-ecommerce/admin/options/bulk-price - 옵션 일괄 가격 변경 (deprecated)
    // PATCH /api/modules/sirsoft-ecommerce/admin/options/bulk-stock - 옵션 일괄 재고 변경 (deprecated)
    Route::prefix('options')->group(function () {
        // 통합 일괄 업데이트 (상품 미체크 시 옵션만 개별 처리)
        Route::patch('/bulk-update', [ProductOptionController::class, 'bulkUpdate'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.update')
            ->name('admin.options.bulk-update');

        // 기존 일괄 처리 (deprecated - 하위 호환성 유지)
        Route::patch('/bulk-price', [ProductOptionController::class, 'bulkUpdatePrice'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.update')
            ->name('admin.options.bulk-price');

        Route::patch('/bulk-stock', [ProductOptionController::class, 'bulkUpdateStock'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.update')
            ->name('admin.options.bulk-stock');
    });

    // 카테고리 관리 API
    // GET    /api/modules/sirsoft-ecommerce/admin/categories - 카테고리 목록 조회
    // POST   /api/modules/sirsoft-ecommerce/admin/categories - 카테고리 생성
    // GET    /api/modules/sirsoft-ecommerce/admin/categories/{id} - 카테고리 상세 조회
    // PUT    /api/modules/sirsoft-ecommerce/admin/categories/{category} - 카테고리 수정
    // DELETE /api/modules/sirsoft-ecommerce/admin/categories/{category} - 카테고리 삭제
    // POST   /api/modules/sirsoft-ecommerce/admin/categories/images - 이미지 업로드 (temp_key)
    // POST   /api/modules/sirsoft-ecommerce/admin/categories/{categoryId}/images - 이미지 업로드
    // DELETE /api/modules/sirsoft-ecommerce/admin/categories/images/{id} - 이미지 삭제
    // PATCH  /api/modules/sirsoft-ecommerce/admin/categories/images/reorder - 이미지 순서 변경
    Route::prefix('categories')->group(function () {
        Route::get('/', [CategoryController::class, 'index'])
            ->middleware('permission:admin,sirsoft-ecommerce.categories.read')
            ->name('admin.categories.index');

        Route::post('/', [CategoryController::class, 'store'])
            ->middleware('permission:admin,sirsoft-ecommerce.categories.create')
            ->name('admin.categories.store');

        // 카테고리 트리 조회 (상품 등록 폼용) - 와일드카드보다 먼저 정의
        // GET /api/modules/sirsoft-ecommerce/admin/categories/tree
        Route::get('/tree', [CategoryController::class, 'tree'])
            ->middleware('permission:admin,sirsoft-ecommerce.categories.read')
            ->name('admin.categories.tree');

        Route::get('/{id}', [CategoryController::class, 'show'])
            ->middleware('permission:admin,sirsoft-ecommerce.categories.read')
            ->where('id', '[0-9]+')
            ->name('admin.categories.show');

        // 카테고리 순서 변경 (와일드카드 라우트보다 먼저 정의해야 함)
        // PUT /api/modules/sirsoft-ecommerce/admin/categories/order - 순서 변경
        Route::put('/order', [CategoryController::class, 'reorder'])
            ->middleware('permission:admin,sirsoft-ecommerce.categories.update')
            ->name('admin.categories.reorder');

        Route::put('/{category}', [CategoryController::class, 'update'])
            ->whereNumber('category')
            ->middleware('permission:admin,sirsoft-ecommerce.categories.update')
            ->name('admin.categories.update');

        // 분류 화면 「기본순」 상품 순서
        // GET /api/modules/sirsoft-ecommerce/admin/categories/{category}/product-order - 조회
        // PUT /api/modules/sirsoft-ecommerce/admin/categories/{category}/product-order - 저장(전체 교체, 빈 배열이면 해제)
        Route::get('/{category}/product-order', [CategoryController::class, 'productOrder'])
            ->whereNumber('category')
            ->middleware('permission:admin,sirsoft-ecommerce.categories.read')
            ->name('admin.categories.product-order.show');

        Route::put('/{category}/product-order', [CategoryController::class, 'updateProductOrder'])
            ->whereNumber('category')
            ->middleware('permission:admin,sirsoft-ecommerce.categories.update')
            ->name('admin.categories.product-order.update');

        Route::delete('/{category}', [CategoryController::class, 'destroy'])
            ->whereNumber('category')
            ->middleware('permission:admin,sirsoft-ecommerce.categories.delete')
            ->name('admin.categories.destroy');

        // 카테고리 상태 토글
        // PATCH /api/modules/sirsoft-ecommerce/admin/categories/{id}/toggle-status - 상태 토글
        Route::patch('/{id}/toggle-status', [CategoryController::class, 'toggleStatus'])
            ->middleware('permission:admin,sirsoft-ecommerce.categories.update')
            ->where('id', '[0-9]+')
            ->name('admin.categories.toggle-status');

        // 카테고리 이미지 관리
        // 임시 업로드는 등록 화면도 쓴다 — 등록 또는 수정 권한(OR)으로 연다.
        Route::post('/images', [CategoryController::class, 'uploadImage'])
            ->middleware('permission:admin,sirsoft-ecommerce.categories.create|sirsoft-ecommerce.categories.update,false')
            ->name('admin.categories.images.upload-temp');

        Route::post('/{categoryId}/images', [CategoryController::class, 'uploadImage'])
            ->middleware('permission:admin,sirsoft-ecommerce.categories.update')
            ->where('categoryId', '[0-9]+')
            ->name('admin.categories.images.upload');

        Route::delete('/images/{id}', [CategoryController::class, 'deleteImage'])
            ->middleware('permission:admin,sirsoft-ecommerce.categories.update')
            ->where('id', '[0-9]+')
            ->name('admin.categories.images.delete');

        Route::patch('/images/reorder', [CategoryController::class, 'reorderImages'])
            ->middleware('permission:admin,sirsoft-ecommerce.categories.update')
            ->name('admin.categories.images.reorder');
    });

    // 브랜드 관리 API
    // GET    /api/modules/sirsoft-ecommerce/admin/brands - 브랜드 목록 조회
    // POST   /api/modules/sirsoft-ecommerce/admin/brands - 브랜드 생성
    // GET    /api/modules/sirsoft-ecommerce/admin/brands/{id} - 브랜드 상세 조회
    // PUT    /api/modules/sirsoft-ecommerce/admin/brands/{brand} - 브랜드 수정
    // DELETE /api/modules/sirsoft-ecommerce/admin/brands/{brand} - 브랜드 삭제
    Route::prefix('brands')->group(function () {
        Route::get('/', [BrandController::class, 'index'])
            ->middleware('permission:admin,sirsoft-ecommerce.brands.read')
            ->name('admin.brands.index');

        Route::post('/', [BrandController::class, 'store'])
            ->middleware('permission:admin,sirsoft-ecommerce.brands.create')
            ->name('admin.brands.store');

        Route::get('/{id}', [BrandController::class, 'show'])
            ->middleware('permission:admin,sirsoft-ecommerce.brands.read')
            ->where('id', '[0-9]+')
            ->name('admin.brands.show');

        Route::put('/{brand}', [BrandController::class, 'update'])
            ->whereNumber('brand')
            ->middleware('permission:admin,sirsoft-ecommerce.brands.update')
            ->name('admin.brands.update');

        Route::delete('/{brand}', [BrandController::class, 'destroy'])
            ->whereNumber('brand')
            ->middleware('permission:admin,sirsoft-ecommerce.brands.delete')
            ->name('admin.brands.destroy');

        // 브랜드 상태 토글
        // PATCH /api/modules/sirsoft-ecommerce/admin/brands/{id}/toggle-status - 상태 토글
        Route::patch('/{id}/toggle-status', [BrandController::class, 'toggleStatus'])
            ->middleware('permission:admin,sirsoft-ecommerce.brands.update')
            ->where('id', '[0-9]+')
            ->name('admin.brands.toggle-status');
    });

    // 검색 프리셋 API
    // GET    /api/modules/sirsoft-ecommerce/admin/presets - 프리셋 목록 조회
    // POST   /api/modules/sirsoft-ecommerce/admin/presets - 프리셋 생성
    // PUT    /api/modules/sirsoft-ecommerce/admin/presets/{preset} - 프리셋 수정
    // DELETE /api/modules/sirsoft-ecommerce/admin/presets/{preset} - 프리셋 삭제
    // 클레임·주문·개인결제 목록 화면도 프리셋을 쓰므로 각 화면의 조회 권한으로도 연다(넷 중 하나, OR) — 상품 권한만 받으면
    // 클레임·주문 권한만 가진 운영자가 그 목록에 들어갈 때마다 403 오류 알림을 받는다. 프리셋은 운영자
    // 본인의 조회 조건(소유권은 서비스가 검사)이라 넓혀도 남의 데이터가 열리지 않는다.
    Route::prefix('presets')->group(function () {
        Route::get('/', [SearchPresetController::class, 'index'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.read|sirsoft-ecommerce.claims.read|sirsoft-ecommerce.orders.read|sirsoft-ecommerce.personal-payments.read,false')
            ->name('admin.presets.index');

        Route::post('/', [SearchPresetController::class, 'store'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.update|sirsoft-ecommerce.claims.read|sirsoft-ecommerce.orders.read|sirsoft-ecommerce.personal-payments.read,false')
            ->name('admin.presets.store');

        Route::put('/{preset}', [SearchPresetController::class, 'update'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.update|sirsoft-ecommerce.claims.read|sirsoft-ecommerce.orders.read|sirsoft-ecommerce.personal-payments.read,false')
            ->whereNumber('preset')
            ->name('admin.presets.update');

        Route::delete('/{preset}', [SearchPresetController::class, 'destroy'])
            ->middleware('permission:admin,sirsoft-ecommerce.products.update|sirsoft-ecommerce.claims.read|sirsoft-ecommerce.orders.read|sirsoft-ecommerce.personal-payments.read,false')
            ->whereNumber('preset')
            ->name('admin.presets.destroy');
    });

    // 상품 라벨 관리 API
    // GET    /api/modules/sirsoft-ecommerce/admin/product-labels - 라벨 목록
    // GET    /api/modules/sirsoft-ecommerce/admin/product-labels/{id} - 라벨 상세
    // POST   /api/modules/sirsoft-ecommerce/admin/product-labels - 라벨 생성
    // PUT    /api/modules/sirsoft-ecommerce/admin/product-labels/{id} - 라벨 수정
    // PUT    /api/modules/sirsoft-ecommerce/admin/product-labels/order - 라벨 순서 저장
    // DELETE /api/modules/sirsoft-ecommerce/admin/product-labels/{id} - 라벨 삭제
    // PATCH  /api/modules/sirsoft-ecommerce/admin/product-labels/{id}/toggle-status - 상태 토글
    Route::prefix('product-labels')->group(function () {
        Route::get('/', [ProductLabelController::class, 'index'])
            ->middleware('permission:admin,sirsoft-ecommerce.product-labels.read')
            ->name('admin.product-labels.index');

        Route::post('/', [ProductLabelController::class, 'store'])
            ->middleware('permission:admin,sirsoft-ecommerce.product-labels.create')
            ->name('admin.product-labels.store');

        // 순서 저장 (리터럴 — `/{id}` 보다 위)
        Route::put('/order', [ProductLabelController::class, 'reorder'])
            ->middleware('permission:admin,sirsoft-ecommerce.product-labels.update')
            ->name('admin.product-labels.reorder');

        Route::get('/{id}', [ProductLabelController::class, 'show'])
            ->middleware('permission:admin,sirsoft-ecommerce.product-labels.read')
            ->whereNumber('id')
            ->name('admin.product-labels.show');

        Route::put('/{id}', [ProductLabelController::class, 'update'])
            ->middleware('permission:admin,sirsoft-ecommerce.product-labels.update')
            ->whereNumber('id')
            ->name('admin.product-labels.update');

        Route::delete('/{id}', [ProductLabelController::class, 'destroy'])
            ->middleware('permission:admin,sirsoft-ecommerce.product-labels.delete')
            ->whereNumber('id')
            ->name('admin.product-labels.destroy');

        Route::patch('/{id}/toggle-status', [ProductLabelController::class, 'toggleStatus'])
            ->middleware('permission:admin,sirsoft-ecommerce.product-labels.update')
            ->whereNumber('id')
            ->name('admin.product-labels.toggle-status');
    });

    // 상품정보제공고시 템플릿 API
    // GET    /api/modules/sirsoft-ecommerce/admin/product-notice-templates - 템플릿 목록
    // GET    /api/modules/sirsoft-ecommerce/admin/product-notice-templates/{id} - 템플릿 상세
    // POST   /api/modules/sirsoft-ecommerce/admin/product-notice-templates - 템플릿 생성
    // PUT    /api/modules/sirsoft-ecommerce/admin/product-notice-templates/{id} - 템플릿 수정
    // DELETE /api/modules/sirsoft-ecommerce/admin/product-notice-templates/{id} - 템플릿 삭제
    // POST   /api/modules/sirsoft-ecommerce/admin/product-notice-templates/{id}/copy - 템플릿 복사
    Route::prefix('product-notice-templates')->group(function () {
        Route::get('/', [ProductNoticeTemplateController::class, 'index'])
            ->middleware('permission:admin,sirsoft-ecommerce.product-notice-templates.read')
            ->name('admin.product-notice-templates.index');

        Route::get('/{id}', [ProductNoticeTemplateController::class, 'show'])
            ->middleware('permission:admin,sirsoft-ecommerce.product-notice-templates.read')
            ->whereNumber('id')
            ->name('admin.product-notice-templates.show');

        Route::post('/', [ProductNoticeTemplateController::class, 'store'])
            ->middleware('permission:admin,sirsoft-ecommerce.product-notice-templates.create')
            ->name('admin.product-notice-templates.store');

        Route::put('/{id}', [ProductNoticeTemplateController::class, 'update'])
            ->middleware('permission:admin,sirsoft-ecommerce.product-notice-templates.update')
            ->whereNumber('id')
            ->name('admin.product-notice-templates.update');

        Route::delete('/{id}', [ProductNoticeTemplateController::class, 'destroy'])
            ->middleware('permission:admin,sirsoft-ecommerce.product-notice-templates.delete')
            ->whereNumber('id')
            ->name('admin.product-notice-templates.destroy');

        Route::post('/{id}/copy', [ProductNoticeTemplateController::class, 'copy'])
            ->middleware('permission:admin,sirsoft-ecommerce.product-notice-templates.create')
            ->whereNumber('id')
            ->name('admin.product-notice-templates.copy');

        Route::patch('/{id}/toggle-active', [ProductNoticeTemplateController::class, 'toggleActive'])
            ->middleware('permission:admin,sirsoft-ecommerce.product-notice-templates.update')
            ->whereNumber('id')
            ->name('admin.product-notice-templates.toggle-active');
    });

    // 공통정보 관리 API
    // GET    /api/modules/sirsoft-ecommerce/admin/product-common-infos - 공통정보 목록
    // GET    /api/modules/sirsoft-ecommerce/admin/product-common-infos/{id} - 공통정보 상세
    // POST   /api/modules/sirsoft-ecommerce/admin/product-common-infos - 공통정보 생성
    // PUT    /api/modules/sirsoft-ecommerce/admin/product-common-infos/{id} - 공통정보 수정
    // DELETE /api/modules/sirsoft-ecommerce/admin/product-common-infos/{id} - 공통정보 삭제
    // PATCH  /api/modules/sirsoft-ecommerce/admin/product-common-infos/{id}/toggle-active - 사용 여부 토글
    Route::prefix('product-common-infos')->group(function () {
        Route::get('/', [ProductCommonInfoController::class, 'index'])
            ->middleware('permission:admin,sirsoft-ecommerce.product-common-infos.read')
            ->name('admin.product-common-infos.index');

        Route::get('/{id}', [ProductCommonInfoController::class, 'show'])
            ->middleware('permission:admin,sirsoft-ecommerce.product-common-infos.read')
            ->whereNumber('id')
            ->name('admin.product-common-infos.show');

        Route::post('/', [ProductCommonInfoController::class, 'store'])
            ->middleware('permission:admin,sirsoft-ecommerce.product-common-infos.create')
            ->name('admin.product-common-infos.store');

        Route::put('/{id}', [ProductCommonInfoController::class, 'update'])
            ->middleware('permission:admin,sirsoft-ecommerce.product-common-infos.update')
            ->whereNumber('id')
            ->name('admin.product-common-infos.update');

        Route::delete('/{id}', [ProductCommonInfoController::class, 'destroy'])
            ->middleware('permission:admin,sirsoft-ecommerce.product-common-infos.delete')
            ->whereNumber('id')
            ->name('admin.product-common-infos.destroy');

        Route::patch('/{id}/toggle-active', [ProductCommonInfoController::class, 'toggleActive'])
            ->middleware('permission:admin,sirsoft-ecommerce.product-common-infos.update')
            ->whereNumber('id')
            ->name('admin.product-common-infos.toggle-active');
    });

    // 주문 관리 API
    // GET    /api/modules/sirsoft-ecommerce/admin/orders - 주문 목록 조회
    // GET    /api/modules/sirsoft-ecommerce/admin/orders/{order} - 주문 상세 조회
    // PATCH  /api/modules/sirsoft-ecommerce/admin/orders/{order} - 주문 수정
    // DELETE /api/modules/sirsoft-ecommerce/admin/orders/{order} - 주문 삭제
    // PATCH  /api/modules/sirsoft-ecommerce/admin/orders/bulk - 주문 일괄 변경
    Route::prefix('orders')->group(function () {
        Route::get('/', [OrderController::class, 'index'])
            ->middleware('permission:admin,sirsoft-ecommerce.orders.read')
            ->name('admin.orders.index');

        // 일괄 변경 (와일드카드보다 먼저 정의)
        Route::patch('/bulk', [OrderController::class, 'bulkUpdate'])
            ->middleware('permission:admin,sirsoft-ecommerce.orders.update')
            ->name('admin.orders.bulk');

        // 일괄변경 확인 창의 수동 결제 처리 항목 미리보기 (DB 변경 없음 — Q13·Q14·Q26)
        // POST /api/modules/sirsoft-ecommerce/admin/orders/bulk/manual-paid-preview
        Route::post('/bulk/manual-paid-preview', [OrderController::class, 'bulkManualPaidPreview'])
            ->middleware('permission:admin,sirsoft-ecommerce.orders.update')
            ->name('admin.orders.bulk.manual-paid-preview');

        Route::get('/{order}', [OrderController::class, 'show'])
            ->middleware('permission:admin,sirsoft-ecommerce.orders.read')
            ->name('admin.orders.show');

        // GET admin/orders/{order}/statement - 거래명세서
        Route::get('/{order}/statement', [OrderController::class, 'statement'])
            ->middleware('permission:admin,sirsoft-ecommerce.orders.read')
            ->name('admin.orders.statement');

        Route::patch('/{order}', [OrderController::class, 'update'])
            ->middleware('permission:admin,sirsoft-ecommerce.orders.update')
            ->name('admin.orders.update');

        // 주문서 추가 항목 수정 (배송 전 주문만)
        // PUT /api/modules/sirsoft-ecommerce/admin/orders/{order}/extra-fields
        Route::put('/{order}/extra-fields', [OrderController::class, 'updateExtraFields'])
            ->middleware('permission:admin,sirsoft-ecommerce.orders.update')
            ->name('admin.orders.update-extra-fields');

        Route::delete('/{order}', [OrderController::class, 'destroy'])
            ->middleware('permission:admin,sirsoft-ecommerce.orders.delete')
            ->name('admin.orders.destroy');

        // 원 주문의 연결 개인결제 (주문 상세 「추가 결제」 카드)
        // GET /api/modules/sirsoft-ecommerce/admin/orders/{order}/personal-payments
        Route::get('/{order}/personal-payments', [AdminPersonalPaymentController::class, 'forOrder'])
            ->middleware('permission:admin,sirsoft-ecommerce.personal-payments.read')
            ->name('admin.orders.personal-payments');

        // 주문 활동 로그 조회
        // GET /api/modules/sirsoft-ecommerce/admin/orders/{order}/logs
        Route::get('/{order}/logs', [OrderController::class, 'logs'])
            ->middleware('permission:admin,sirsoft-ecommerce.orders.read')
            ->name('admin.orders.logs');

        // 주문 이메일 발송
        // POST /api/modules/sirsoft-ecommerce/admin/orders/{order}/send-email
        Route::post('/{order}/send-email', [OrderController::class, 'sendEmail'])
            ->middleware('permission:admin,sirsoft-ecommerce.orders.update')
            ->name('admin.orders.send-email');

        // 주문 옵션 일괄 상태 변경 (수량 분할 지원)
        // PATCH /api/modules/sirsoft-ecommerce/admin/orders/{order}/options/bulk-status
        Route::patch('/{order}/options/bulk-status', [OrderController::class, 'bulkChangeOptionStatus'])
            ->middleware('permission:admin,sirsoft-ecommerce.orders.update')
            ->name('admin.orders.options.bulk-status');

        // 상품 일괄 상태 변경 확인 창의 수동 결제 처리 항목 미리보기 (DB 변경 없음 — Q13·Q14·Q26)
        // POST /api/modules/sirsoft-ecommerce/admin/orders/{order}/options/bulk-status/manual-paid-preview
        Route::post('/{order}/options/bulk-status/manual-paid-preview', [OrderController::class, 'optionBulkManualPaidPreview'])
            ->middleware('permission:admin,sirsoft-ecommerce.orders.update')
            ->name('admin.orders.options.bulk-status.manual-paid-preview');

        // 환불 예상금액 조회 — 취소·환불 접수 창 전용이라 접수(`cancel-refund`)와 같은 권한이다.
        // POST /api/modules/sirsoft-ecommerce/admin/orders/{order}/estimate-refund
        Route::post('/{order}/estimate-refund', [OrderController::class, 'estimateRefund'])
            ->middleware('permission:admin,sirsoft-ecommerce.claims.create')
            ->name('admin.orders.estimate-refund');

        // 주문 취소 (전체취소/부분취소) — 관리자 직권 [취소·환불 접수] 와 같은 서비스로 위임한다(§3-11).
        // 주문 상세 화면은 아래 `cancel-refund` 를 쓴다. 이 경로는 기존 API 호출부 호환용이다.
        // `auto_advance_refund` 를 켜면 환불 실행 권한(`claims.execute-refund`)도 요구한다(컨트롤러가 403).
        // POST /api/modules/sirsoft-ecommerce/admin/orders/{order}/cancel
        Route::post('/{order}/cancel', [OrderController::class, 'cancelOrder'])
            ->middleware('permission:admin,sirsoft-ecommerce.orders.update')
            ->name('admin.orders.cancel');

        // 관리자 직권 접수 (§3-11 · D5~D8) — 주문 상세 상품 표 선택 바의 [교환 접수]·[반품 접수]·[취소·환불 접수].
        // 게이트는 물리 게이트(물건이 고객에게 갔는지)이고 신청 기간·신청 가능 상태 설정은 따르지 않는다.
        // GET  /api/modules/sirsoft-ecommerce/admin/orders/{order}/claims/request-context - 게이트 상태·사유·청구 방식
        // POST /api/modules/sirsoft-ecommerce/admin/orders/{order}/claims/preview - 접수 창 청구 미리보기 (DB 변경 없음)
        // POST /api/modules/sirsoft-ecommerce/admin/orders/{order}/exchanges      - 교환 접수
        // POST /api/modules/sirsoft-ecommerce/admin/orders/{order}/returns        - 반품 접수
        // POST /api/modules/sirsoft-ecommerce/admin/orders/{order}/cancel-refund  - 취소·환불 접수
        Route::get('/{order}/claims/request-context', [OrderClaimController::class, 'context'])
            ->middleware('permission:admin,sirsoft-ecommerce.claims.create')
            ->name('admin.orders.claims.request-context');

        Route::post('/{order}/claims/preview', [OrderClaimController::class, 'preview'])
            ->middleware('permission:admin,sirsoft-ecommerce.claims.create')
            ->name('admin.orders.claims.preview');

        Route::post('/{order}/exchanges', [OrderClaimController::class, 'storeExchange'])
            ->middleware('permission:admin,sirsoft-ecommerce.claims.create')
            ->name('admin.orders.exchanges.store');

        Route::post('/{order}/returns', [OrderClaimController::class, 'storeReturn'])
            ->middleware('permission:admin,sirsoft-ecommerce.claims.create')
            ->name('admin.orders.returns.store');

        Route::post('/{order}/cancel-refund', [OrderClaimController::class, 'storeCancelRefund'])
            ->middleware('permission:admin,sirsoft-ecommerce.claims.create')
            ->name('admin.orders.cancel-refund.store');

        // 무통장 입금확인 (무통장·미결제 주문 → 결제완료)
        // PATCH /api/modules/sirsoft-ecommerce/admin/orders/{order}/confirm-deposit
        Route::patch('/{order}/confirm-deposit', [OrderController::class, 'confirmDeposit'])
            ->middleware('permission:admin,sirsoft-ecommerce.orders.update')
            ->name('admin.orders.confirm-deposit');

        // 비회원 조회 비밀번호 재설정
        // POST /api/modules/sirsoft-ecommerce/admin/orders/{order}/reset-guest-lookup-password
        Route::post('/{order}/reset-guest-lookup-password', [OrderController::class, 'resetGuestLookupPassword'])
            ->middleware('permission:admin,sirsoft-ecommerce.orders.update')
            ->name('admin.orders.reset-guest-lookup-password');

        // 현금영수증 발급 (주문 시 미신청 건의 사후 발급 포함)
        // POST /api/modules/sirsoft-ecommerce/admin/orders/{order}/cash-receipt
        Route::post('/{order}/cash-receipt', [CashReceiptController::class, 'issue'])
            ->middleware('permission:admin,sirsoft-ecommerce.orders.update')
            ->name('admin.orders.cash-receipt.issue');

        // 현금영수증 발급취소 (전액취소)
        // DELETE /api/modules/sirsoft-ecommerce/admin/orders/{order}/cash-receipt
        Route::delete('/{order}/cash-receipt', [CashReceiptController::class, 'cancel'])
            ->middleware('permission:admin,sirsoft-ecommerce.orders.update')
            ->name('admin.orders.cash-receipt.cancel');

        // 현금영수증 재동기화 ("취소 성공 + 재발급 실패" 중간 상태 복구)
        // POST /api/modules/sirsoft-ecommerce/admin/orders/{order}/cash-receipt/reissue
        Route::post('/{order}/cash-receipt/reissue', [CashReceiptController::class, 'reissue'])
            ->middleware('permission:admin,sirsoft-ecommerce.orders.update')
            ->name('admin.orders.cash-receipt.reissue');

        // 취소 가능 금액 산정 (D19 — 환불 상세 화면·주문상세 환불 모달 공용)
        // GET /api/modules/sirsoft-ecommerce/admin/orders/{order}/cancellable-amount
        Route::get('/{order}/cancellable-amount', [AdminClaimController::class, 'cancellableAmount'])
            ->middleware('permission:admin,sirsoft-ecommerce.claims.read')
            ->name('admin.claims.cancellable-amount');

        // 주문 스코프 클레임 내역 (D20 — 주문상세 '클레임 내역' 섹션, 유형별 건수 + 그룹 응답)
        // GET /api/modules/sirsoft-ecommerce/admin/orders/{order}/claims
        Route::get('/{order}/claims', [AdminClaimController::class, 'orderClaims'])
            ->middleware('permission:admin,sirsoft-ecommerce.claims.read')
            ->name('admin.claims.order-claims');
    });

    // 개인결제 API (관리자)
    // GET    /api/modules/sirsoft-ecommerce/admin/personal-payments - 목록
    // GET    /api/modules/sirsoft-ecommerce/admin/personal-payments/form-meta - 작성·수정 화면 기본값
    // GET    /api/modules/sirsoft-ecommerce/admin/personal-payments/mileage-earn-preview - 기본 적립 마일리지
    // POST   /api/modules/sirsoft-ecommerce/admin/personal-payments - 생성
    // POST   /api/modules/sirsoft-ecommerce/admin/personal-payments/bulk/{action} - 일괄 (send·cancel·delete·extend)
    // GET    /api/modules/sirsoft-ecommerce/admin/personal-payments/{paymentNumber} - 상세
    // PUT    /api/modules/sirsoft-ecommerce/admin/personal-payments/{paymentNumber} - 수정
    // DELETE /api/modules/sirsoft-ecommerce/admin/personal-payments/{paymentNumber} - 삭제
    // POST   /api/modules/sirsoft-ecommerce/admin/personal-payments/{paymentNumber}/cancel - 결제 전 취소
    // POST   /api/modules/sirsoft-ecommerce/admin/personal-payments/{paymentNumber}/regenerate-link - 링크 다시 만들기
    // GET    /api/modules/sirsoft-ecommerce/admin/personal-payments/{paymentNumber}/send-channels - 발송 창 채널
    // POST   /api/modules/sirsoft-ecommerce/admin/personal-payments/{paymentNumber}/send - 링크 보내기
    // PATCH  /api/modules/sirsoft-ecommerce/admin/personal-payments/{paymentNumber}/memo - 관리 메모
    // POST   /api/modules/sirsoft-ecommerce/admin/personal-payments/{paymentNumber}/confirm-deposit - 무통장 입금 확인
    // GET    /api/modules/sirsoft-ecommerce/admin/personal-payments/{paymentNumber}/refund-estimate - 환불 가능액
    // POST   /api/modules/sirsoft-ecommerce/admin/personal-payments/{paymentNumber}/refunds - 환불
    // POST   /api/modules/sirsoft-ecommerce/admin/personal-payments/{paymentNumber}/cash-receipt - 현금영수증 발급
    // DELETE /api/modules/sirsoft-ecommerce/admin/personal-payments/{paymentNumber}/cash-receipt - 현금영수증 취소
    // POST   /api/modules/sirsoft-ecommerce/admin/personal-payments/{paymentNumber}/cash-receipt/reissue - 현금영수증 재발급
    // GET    /api/modules/sirsoft-ecommerce/admin/personal-payments/{paymentNumber}/logs - 활동 로그
    Route::prefix('personal-payments')->group(function () {
        Route::get('/', [AdminPersonalPaymentController::class, 'index'])
            ->middleware('permission:admin,sirsoft-ecommerce.personal-payments.read')
            ->name('admin.personal-payments.index');
        Route::get('/form-meta', [AdminPersonalPaymentController::class, 'formMeta'])
            ->middleware('permission:admin,sirsoft-ecommerce.personal-payments.update')
            ->name('admin.personal-payments.form-meta');
        Route::get('/mileage-earn-preview', [AdminPersonalPaymentController::class, 'mileageEarnPreview'])
            ->middleware('permission:admin,sirsoft-ecommerce.personal-payments.update')
            ->name('admin.personal-payments.mileage-earn-preview');
        Route::post('/', [AdminPersonalPaymentController::class, 'store'])
            ->middleware('permission:admin,sirsoft-ecommerce.personal-payments.update')
            ->name('admin.personal-payments.store');
        Route::post('/bulk/delete', [AdminPersonalPaymentController::class, 'bulk'])
            ->middleware('permission:admin,sirsoft-ecommerce.personal-payments.delete')
            ->defaults('action', 'delete')
            ->name('admin.personal-payments.bulk-delete');
        Route::post('/bulk/{action}', [AdminPersonalPaymentController::class, 'bulk'])
            ->middleware('permission:admin,sirsoft-ecommerce.personal-payments.update')
            ->where('action', 'send|cancel|extend')
            ->name('admin.personal-payments.bulk');
        Route::get('/{paymentNumber}', [AdminPersonalPaymentController::class, 'show'])
            ->middleware('permission:admin,sirsoft-ecommerce.personal-payments.read')
            ->name('admin.personal-payments.show');
        Route::put('/{paymentNumber}', [AdminPersonalPaymentController::class, 'update'])
            ->middleware('permission:admin,sirsoft-ecommerce.personal-payments.update')
            ->name('admin.personal-payments.update');
        Route::delete('/{paymentNumber}', [AdminPersonalPaymentController::class, 'destroy'])
            ->middleware('permission:admin,sirsoft-ecommerce.personal-payments.delete')
            ->name('admin.personal-payments.destroy');
        Route::post('/{paymentNumber}/cancel', [AdminPersonalPaymentController::class, 'cancel'])
            ->middleware('permission:admin,sirsoft-ecommerce.personal-payments.update')
            ->name('admin.personal-payments.cancel');
        Route::post('/{paymentNumber}/regenerate-link', [AdminPersonalPaymentController::class, 'regenerateLink'])
            ->middleware('permission:admin,sirsoft-ecommerce.personal-payments.update')
            ->name('admin.personal-payments.regenerate-link');
        Route::get('/{paymentNumber}/send-channels', [AdminPersonalPaymentController::class, 'sendChannels'])
            ->middleware('permission:admin,sirsoft-ecommerce.personal-payments.read')
            ->name('admin.personal-payments.send-channels');
        Route::post('/{paymentNumber}/send', [AdminPersonalPaymentController::class, 'send'])
            ->middleware('permission:admin,sirsoft-ecommerce.personal-payments.update')
            ->name('admin.personal-payments.send');
        Route::patch('/{paymentNumber}/memo', [AdminPersonalPaymentController::class, 'memo'])
            ->middleware('permission:admin,sirsoft-ecommerce.personal-payments.update')
            ->name('admin.personal-payments.memo');
        Route::post('/{paymentNumber}/confirm-deposit', [AdminPersonalPaymentController::class, 'confirmDeposit'])
            ->middleware('permission:admin,sirsoft-ecommerce.personal-payments.update')
            ->name('admin.personal-payments.confirm-deposit');
        Route::get('/{paymentNumber}/refund-estimate', [AdminPersonalPaymentController::class, 'refundEstimate'])
            ->middleware('permission:admin,sirsoft-ecommerce.personal-payments.refund')
            ->name('admin.personal-payments.refund-estimate');
        Route::post('/{paymentNumber}/refunds', [AdminPersonalPaymentController::class, 'refund'])
            ->middleware('permission:admin,sirsoft-ecommerce.personal-payments.refund')
            ->name('admin.personal-payments.refunds.store');
        Route::post('/{paymentNumber}/cash-receipt', [AdminPersonalPaymentController::class, 'issueCashReceipt'])
            ->middleware('permission:admin,sirsoft-ecommerce.personal-payments.update')
            ->name('admin.personal-payments.cash-receipt.store');
        Route::delete('/{paymentNumber}/cash-receipt', [AdminPersonalPaymentController::class, 'cancelCashReceipt'])
            ->middleware('permission:admin,sirsoft-ecommerce.personal-payments.update')
            ->name('admin.personal-payments.cash-receipt.destroy');
        Route::post('/{paymentNumber}/cash-receipt/reissue', [AdminPersonalPaymentController::class, 'reissueCashReceipt'])
            ->middleware('permission:admin,sirsoft-ecommerce.personal-payments.update')
            ->name('admin.personal-payments.cash-receipt.reissue');
        Route::get('/{paymentNumber}/logs', [AdminPersonalPaymentController::class, 'logs'])
            ->middleware('permission:admin,sirsoft-ecommerce.personal-payments.read')
            ->name('admin.personal-payments.logs');
    });

    // 클레임(취소/반품/교환) 관리 API
    // GET    /api/modules/sirsoft-ecommerce/admin/claims - 통합 목록 (유형 서브탭 + 건수 뱃지)
    // GET    /api/modules/sirsoft-ecommerce/admin/claims/{claimNumber} - 번호 기반 상세 (관리자 상세 화면 진입)
    // GET    /api/modules/sirsoft-ecommerce/admin/claims/{claimNumber}/logs - 활동 로그 (신청서 + 추가결제 + 첨부)
    // POST   /api/modules/sirsoft-ecommerce/admin/claims/bulk-status - 일괄 전이 (부분 성공 계약)
    // POST   /api/modules/sirsoft-ecommerce/admin/claims/completion-preview - 완료 처리 모달 미리보기 (D26)
    // GET    /api/modules/sirsoft-ecommerce/admin/{claimType}/{id} - 상세 (exchanges/returns/refunds)
    // PATCH  /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/status - 단건 전이 (완료 시 completion 필수)
    // PUT    /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/amounts - 금액 수정 (D18)
    // POST   /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/images - 운영자 대리 첨부
    // DELETE /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/images - 첨부 일괄 정리
    // PATCH  /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/options/bulk-status - 상품 단위 일괄 전이 (교환·반품·환불)
    // POST   /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/refund-request - 환불신청서 수동 접수 (교환·반품, D26)
    // PATCH  /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/options/tracking - 「송장만 저장」 상품 행 송장 (교환·반품)
    // POST   /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/tracking/deliver - 운송장 단위 도착 처리 (교환·반품)
    // POST   /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/items/restore-stock - 뒤늦은 재고 복구 (교환·반품, S13)
    // POST   /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/withdraw - 고객 요청 대리 철회 (S14)
    // PATCH  /api/modules/sirsoft-ecommerce/admin/{claimType}/{id} - 신청 내용 수정 (S15)
    // PUT    /api/modules/sirsoft-ecommerce/admin/exchanges/{id}/exchange-mode - 진행 방식 (일반 교환 · 선교환)
    // POST   /api/modules/sirsoft-ecommerce/admin/refunds/{id}/execute - 환불 실행 (D18·D19)
    // GET    /api/modules/sirsoft-ecommerce/admin/orders/{order}/cancellable-amount - 취소 가능 금액 (D19, orders 그룹에 등록)
    // GET    /api/modules/sirsoft-ecommerce/admin/orders/{order}/claims - 주문 스코프 클레임 내역 (D20, orders 그룹에 등록)
    Route::prefix('claims')->group(function () {
        Route::get('/', [AdminClaimController::class, 'index'])
            ->middleware('permission:admin,sirsoft-ecommerce.claims.read')
            ->name('admin.claims.index');

        Route::post('/bulk-status', [AdminClaimController::class, 'bulkStatus'])
            ->middleware('permission:admin,sirsoft-ecommerce.claims.update-status')
            ->name('admin.claims.bulk-status');

        Route::post('/completion-preview', [AdminClaimController::class, 'completionPreview'])
            ->middleware('permission:admin,sirsoft-ecommerce.claims.update-status')
            ->name('admin.claims.completion-preview');

        // 번호 기반 상세 — 관리자 상세 화면(`/admin/ecommerce/claims/{claimNumber}`)의 진입 경로.
        // 정적 경로(bulk-status/completion-preview)보다 **뒤에** 정의해야 그 둘이 먼저 잡힌다
        // (유저 `claims/images` 와 같은 규율). 채번 접두는 운영자가 바꿀 수 있으므로 세그먼트에
        // 형식 제약을 걸지 않는다 — 유형 해석은 서버(`AdminClaimService::findForDetailByNumber()`)가 한다.
        // 활동 로그는 상세와 같은 번호 축을 쓴다 — 상세 화면의 두 데이터소스가 같은 URL
        // 파라미터(`route.claimNumber`)만 읽으면 되므로, 로그 조회가 상세 응답의 도착을
        // 기다리지 않는다. 정적 경로보다 뒤, 와일드카드 상세보다 **앞**에 둔다.
        Route::get('/{claimNumber}/logs', [AdminClaimController::class, 'logs'])
            ->middleware('permission:admin,sirsoft-ecommerce.claims.read')
            ->name('admin.claims.logs');

        Route::get('/{claimNumber}', [AdminClaimController::class, 'showByNumber'])
            ->middleware('permission:admin,sirsoft-ecommerce.claims.read')
            ->name('admin.claims.show-by-number');
    });

    // 유형 스코프 세그먼트(`{claimType}`)의 어휘는 ClaimTypeEnum::adminPathSegments() 가 단일
    // 출처다 — FormRequest 의 세그먼트 해석(fromAdminPathSegment)과 같은 목록을 공유한다.
    Route::whereIn('claimType', ClaimTypeEnum::adminPathSegments())
        ->prefix('{claimType}')
        ->group(function () {
            Route::get('/{id}', [AdminClaimController::class, 'show'])
                ->whereNumber('id')
                ->middleware('permission:admin,sirsoft-ecommerce.claims.read')
                ->name('admin.claims.show');

            Route::patch('/{id}/status', [AdminClaimController::class, 'updateStatus'])
                ->whereNumber('id')
                ->middleware('permission:admin,sirsoft-ecommerce.claims.update-status')
                ->name('admin.claims.status');

            Route::put('/{id}/amounts', [AdminClaimController::class, 'updateAmounts'])
                ->whereNumber('id')
                ->middleware('permission:admin,sirsoft-ecommerce.claims.update-amounts')
                ->name('admin.claims.amounts');

            Route::post('/{id}/images', [AdminClaimController::class, 'storeImage'])
                ->whereNumber('id')
                ->middleware('permission:admin,sirsoft-ecommerce.claims.update-status')
                ->name('admin.claims.images.store');

            Route::delete('/{id}/images', [AdminClaimController::class, 'destroyImages'])
                ->whereNumber('id')
                ->middleware('permission:admin,sirsoft-ecommerce.claims.update-status')
                ->name('admin.claims.images.clear');

            // 첨부 한 장 삭제. 전체 삭제와 세그먼트 수가 달라 충돌하지 않는다.
            // 권한은 업로드·일괄삭제와 **같은** 식별자다 — 새 식별자를 만들면 기존 역할이
            // 자동으로 못 쓰게 되고 선언형 권한 동기화까지 딸려온다.
            Route::delete('/{id}/images/{image}', [AdminClaimController::class, 'destroyImage'])
                ->whereNumber('id')
                ->whereNumber('image')
                ->middleware('permission:admin,sirsoft-ecommerce.claims.update-status')
                ->name('admin.claims.images.destroy');

            // 상품 단위 전이는 세 유형 모두에 있다 — 취소는 `adminPathSegment()` 가 null 이라
            // 이 스코프 어휘에 애초에 없다(리터럴 배열로 다시 적지 않는 이유다). 컨트롤러가
            // 취소 신청서를 한 번 더 404 로 세운다.
            Route::patch('/{id}/options/bulk-status', [AdminClaimController::class, 'bulkOptionStatus'])
                ->whereNumber('id')
                ->middleware('permission:admin,sirsoft-ecommerce.claims.update-status')
                ->name('admin.claims.options.bulk-status');

            // 고객 요청 대리 철회 (S14) — 고객 철회와 같은 단계에서만 된다. 판매자 접수 건도 철회할 수 있다.
            Route::post('/{id}/withdraw', [AdminClaimController::class, 'withdrawOnBehalf'])
                ->whereNumber('id')
                ->middleware('permission:admin,sirsoft-ecommerce.claims.update-status')
                ->name('admin.claims.withdraw');

            // 신청 내용 수정 (S15) — 사유·상세 사유·교환 재발송지. 수정 가능 단계는 고객 수정과 같다.
            Route::patch('/{id}', [AdminClaimController::class, 'updateRequest'])
                ->whereNumber('id')
                ->middleware('permission:admin,sirsoft-ecommerce.claims.update-status')
                ->name('admin.claims.update');
        });

    // 송장은 교환·반품 축에만 있다 (환불은 상품 회수가 없음). 송장은 **상품 행**마다 둔다 —
    // 「송장만 저장」 은 고른 행(수량 지정 시 쪼갠 행)에 쓰고 상태를 바꾸지 않는다.
    Route::whereIn('claimType', ['exchanges', 'returns'])
        ->prefix('{claimType}')
        ->group(function () {
            Route::patch('/{id}/options/tracking', [AdminClaimController::class, 'updateItemTracking'])
                ->whereNumber('id')
                ->middleware('permission:admin,sirsoft-ecommerce.claims.update-status')
                ->name('admin.claims.options.tracking');

            Route::post('/{id}/tracking/deliver', [AdminClaimController::class, 'deliverTracking'])
                ->whereNumber('id')
                ->middleware('permission:admin,sirsoft-ecommerce.claims.update-status')
                ->name('admin.claims.tracking.deliver');

            Route::post('/{id}/refund-request', [AdminClaimController::class, 'storeRefundRequest'])
                ->whereNumber('id')
                ->middleware('permission:admin,sirsoft-ecommerce.claims.update-status')
                ->name('admin.claims.refund-request');

            // 뒤늦은 재고 복구 (S13) — 완료됐지만 재고를 복구하지 않은 상품 행. 멱등하다.
            Route::post('/{id}/items/restore-stock', [AdminClaimController::class, 'restoreStock'])
                ->whereNumber('id')
                ->middleware('permission:admin,sirsoft-ecommerce.claims.update-status')
                ->name('admin.claims.items.restore-stock');
        });

    // 교환 진행 방식 (일반 교환 · 선교환 — 교환 전용)
    // PUT /api/modules/sirsoft-ecommerce/admin/exchanges/{id}/exchange-mode
    Route::put('exchanges/{id}/exchange-mode', [AdminClaimController::class, 'updateExchangeMode'])
        ->whereNumber('id')
        ->middleware('permission:admin,sirsoft-ecommerce.claims.update-status')
        ->name('admin.claims.exchange-mode');

    // 환불 실행 ('환불하기' — 승인된 환불신청서 전용, D18·D19)
    // POST /api/modules/sirsoft-ecommerce/admin/refunds/{id}/execute
    Route::post('refunds/{id}/execute', [AdminClaimController::class, 'executeRefund'])
        ->whereNumber('id')
        ->middleware('permission:admin,sirsoft-ecommerce.claims.execute-refund')
        ->name('admin.claims.refunds.execute');

    // 추가결제 환급 결과 불명 처리 (B2-2 — 장부만 확정 / 다시 환불)
    // POST /api/modules/sirsoft-ecommerce/admin/claim-payments/{paymentNumber}/resolve-refund-result
    Route::post('claim-payments/{paymentNumber}/resolve-refund-result', [AdminClaimController::class, 'resolveClaimPaymentRefundResult'])
        ->middleware('permission:admin,sirsoft-ecommerce.claims.execute-refund')
        ->name('admin.claims.claim-payments.resolve-refund-result');

    // 리뷰 관리 API (관리자)
    // GET    /api/modules/sirsoft-ecommerce/admin/reviews - 리뷰 목록 조회
    // GET    /api/modules/sirsoft-ecommerce/admin/reviews/{review} - 리뷰 상세 조회
    // PATCH  /api/modules/sirsoft-ecommerce/admin/reviews/{review}/status - 리뷰 상태 변경
    // POST   /api/modules/sirsoft-ecommerce/admin/reviews/{review}/reply - 답변 등록/수정
    // DELETE /api/modules/sirsoft-ecommerce/admin/reviews/{review}/reply - 답변 삭제
    // DELETE /api/modules/sirsoft-ecommerce/admin/reviews/{review} - 리뷰 삭제
    // POST   /api/modules/sirsoft-ecommerce/admin/reviews/bulk - 일괄 처리
    Route::prefix('reviews')->group(function () {
        Route::get('/', [AdminProductReviewController::class, 'index'])
            ->middleware('permission:admin,sirsoft-ecommerce.reviews.read')
            ->name('admin.reviews.index');

        // 일괄 처리 (와일드카드보다 먼저 정의)
        Route::post('/bulk', [AdminProductReviewController::class, 'bulk'])
            ->middleware('permission:admin,sirsoft-ecommerce.reviews.update')
            ->name('admin.reviews.bulk');

        Route::get('/{review}', [AdminProductReviewController::class, 'show'])
            ->middleware('permission:admin,sirsoft-ecommerce.reviews.read')
            ->whereNumber('review')
            ->name('admin.reviews.show');

        Route::patch('/{review}/status', [AdminProductReviewController::class, 'updateStatus'])
            ->middleware('permission:admin,sirsoft-ecommerce.reviews.update')
            ->whereNumber('review')
            ->name('admin.reviews.update-status');

        Route::post('/{review}/reply', [AdminProductReviewController::class, 'storeReply'])
            ->middleware('permission:admin,sirsoft-ecommerce.reviews.update')
            ->whereNumber('review')
            ->name('admin.reviews.reply.store');

        Route::delete('/{review}/reply', [AdminProductReviewController::class, 'destroyReply'])
            ->middleware('permission:admin,sirsoft-ecommerce.reviews.update')
            ->whereNumber('review')
            ->name('admin.reviews.reply.destroy');

        Route::delete('/{review}', [AdminProductReviewController::class, 'destroy'])
            ->middleware('permission:admin,sirsoft-ecommerce.reviews.delete')
            ->whereNumber('review')
            ->name('admin.reviews.destroy');
    });

    // GET    /api/modules/sirsoft-ecommerce/admin/promotion-coupons - 쿠폰 목록 조회
    // POST   /api/modules/sirsoft-ecommerce/admin/promotion-coupons - 쿠폰 생성
    // GET    /api/modules/sirsoft-ecommerce/admin/promotion-coupons/summary - 대시보드 쿠폰 현황 카드
    // GET    /api/modules/sirsoft-ecommerce/admin/promotion-coupons/{id} - 쿠폰 상세 조회
    // PUT    /api/modules/sirsoft-ecommerce/admin/promotion-coupons/{id} - 쿠폰 수정
    // DELETE /api/modules/sirsoft-ecommerce/admin/promotion-coupons/{id} - 쿠폰 삭제
    // PATCH  /api/modules/sirsoft-ecommerce/admin/promotion-coupons/bulk-status - 일괄 상태 변경
    // GET    /api/modules/sirsoft-ecommerce/admin/promotion-coupons/{id}/issues - 발급 내역 조회
    // 기획전 관리 API
    // GET|POST         /api/modules/sirsoft-ecommerce/admin/exhibitions
    // GET|PUT|DELETE   /api/modules/sirsoft-ecommerce/admin/exhibitions/{exhibition}
    // POST             /api/modules/sirsoft-ecommerce/admin/exhibitions/images        - 이미지 업로드(자리마다 1장)
    // DELETE           /api/modules/sirsoft-ecommerce/admin/exhibitions/images/{id}   - 이미지 삭제
    // PATCH            /api/modules/sirsoft-ecommerce/admin/exhibitions/bulk-visibility - 일괄 노출 켬/끔
    // POST             /api/modules/sirsoft-ecommerce/admin/exhibitions/bulk-delete     - 일괄 삭제
    Route::prefix('exhibitions')->group(function () {
        Route::get('/', [AdminExhibitionController::class, 'index'])
            ->middleware('permission:admin,sirsoft-ecommerce.exhibitions.read')
            ->name('admin.exhibitions.index');
        Route::post('/', [AdminExhibitionController::class, 'store'])
            ->middleware('permission:admin,sirsoft-ecommerce.exhibitions.create')
            ->name('admin.exhibitions.store');
        // 이미지 — 등록 화면도 쓰므로 등록 또는 수정 권한(OR)
        Route::post('/images', [AdminExhibitionController::class, 'uploadImage'])
            ->middleware('permission:admin,sirsoft-ecommerce.exhibitions.create|sirsoft-ecommerce.exhibitions.update,false')
            ->name('admin.exhibitions.images.upload');
        Route::delete('/images/{id}', [AdminExhibitionController::class, 'deleteImage'])
            ->whereNumber('id')
            ->middleware('permission:admin,sirsoft-ecommerce.exhibitions.create|sirsoft-ecommerce.exhibitions.update,false')
            ->name('admin.exhibitions.images.delete');
        Route::patch('/bulk-visibility', [AdminExhibitionController::class, 'bulkUpdateVisibility'])
            ->middleware('permission:admin,sirsoft-ecommerce.exhibitions.update')
            ->name('admin.exhibitions.bulk-visibility');
        Route::post('/bulk-delete', [AdminExhibitionController::class, 'bulkDestroy'])
            ->middleware('permission:admin,sirsoft-ecommerce.exhibitions.delete')
            ->name('admin.exhibitions.bulk-delete');
        Route::get('/{exhibition}', [AdminExhibitionController::class, 'show'])
            ->whereNumber('exhibition')
            ->middleware('permission:admin,sirsoft-ecommerce.exhibitions.read')
            ->name('admin.exhibitions.show');
        Route::put('/{exhibition}', [AdminExhibitionController::class, 'update'])
            ->whereNumber('exhibition')
            ->middleware('permission:admin,sirsoft-ecommerce.exhibitions.update')
            ->name('admin.exhibitions.update');
        Route::delete('/{exhibition}', [AdminExhibitionController::class, 'destroy'])
            ->whereNumber('exhibition')
            ->middleware('permission:admin,sirsoft-ecommerce.exhibitions.delete')
            ->name('admin.exhibitions.destroy');
    });

    // 기획전 분류 API — 기획전 목록의 [분류 관리] 창
    // GET|POST   /api/modules/sirsoft-ecommerce/admin/exhibition-categories
    // PUT        /api/modules/sirsoft-ecommerce/admin/exhibition-categories/order
    // PUT|DELETE /api/modules/sirsoft-ecommerce/admin/exhibition-categories/{category}
    Route::prefix('exhibition-categories')->group(function () {
        Route::get('/', [AdminExhibitionCategoryController::class, 'index'])
            ->middleware('permission:admin,sirsoft-ecommerce.exhibitions.read')
            ->name('admin.exhibition-categories.index');
        Route::post('/', [AdminExhibitionCategoryController::class, 'store'])
            ->middleware('permission:admin,sirsoft-ecommerce.exhibitions.update')
            ->name('admin.exhibition-categories.store');
        Route::put('/order', [AdminExhibitionCategoryController::class, 'reorder'])
            ->middleware('permission:admin,sirsoft-ecommerce.exhibitions.update')
            ->name('admin.exhibition-categories.reorder');
        Route::put('/{category}', [AdminExhibitionCategoryController::class, 'update'])
            ->whereNumber('category')
            ->middleware('permission:admin,sirsoft-ecommerce.exhibitions.update')
            ->name('admin.exhibition-categories.update');
        Route::delete('/{category}', [AdminExhibitionCategoryController::class, 'destroy'])
            ->whereNumber('category')
            ->middleware('permission:admin,sirsoft-ecommerce.exhibitions.update')
            ->name('admin.exhibition-categories.destroy');
    });

    Route::prefix('promotion-coupons')->group(function () {
        Route::get('/', [CouponController::class, 'index'])
            ->middleware('permission:admin,sirsoft-ecommerce.promotion-coupon.read')
            ->name('admin.promotion-coupons.index');

        Route::post('/', [CouponController::class, 'store'])
            ->middleware('permission:admin,sirsoft-ecommerce.promotion-coupon.create')
            ->name('admin.promotion-coupons.store');

        // 대시보드 카드 — 진행 중 쿠폰 · 오늘 발급·사용 · 소진 임박 (와일드카드보다 먼저 정의)
        Route::get('/summary', [CouponController::class, 'summary'])
            ->middleware('permission:admin,sirsoft-ecommerce.promotion-coupon.read')
            ->name('admin.promotion-coupons.summary');

        // 일괄 상태 변경 (와일드카드보다 먼저 정의)
        Route::patch('/bulk-status', [CouponController::class, 'bulkUpdateStatus'])
            ->middleware('permission:admin,sirsoft-ecommerce.promotion-coupon.update')
            ->name('admin.promotion-coupons.bulk-status');

        Route::get('/{id}', [CouponController::class, 'show'])
            ->middleware('permission:admin,sirsoft-ecommerce.promotion-coupon.read')
            ->whereNumber('id')
            ->name('admin.promotion-coupons.show');

        Route::put('/{id}', [CouponController::class, 'update'])
            ->middleware('permission:admin,sirsoft-ecommerce.promotion-coupon.update')
            ->whereNumber('id')
            ->name('admin.promotion-coupons.update');

        Route::delete('/{id}', [CouponController::class, 'destroy'])
            ->middleware('permission:admin,sirsoft-ecommerce.promotion-coupon.delete')
            ->whereNumber('id')
            ->name('admin.promotion-coupons.destroy');

        // 발급 내역 조회
        Route::get('/{id}/issues', [CouponController::class, 'issues'])
            ->middleware('permission:admin,sirsoft-ecommerce.promotion-coupon.read')
            ->whereNumber('id')
            ->name('admin.promotion-coupons.issues');

        // 직접 발급 (관리자가 회원 지정 → 즉시 발급)
        Route::post('/{id}/issue-direct', [CouponController::class, 'issueDirect'])
            ->middleware('permission:admin,sirsoft-ecommerce.promotion-coupon.update')
            ->whereNumber('id')
            ->name('admin.promotion-coupons.issue-direct');

        // 발급 취소 (미사용 발급 건을 취소 처리)
        Route::delete('/{id}/issues/{issueId}', [CouponController::class, 'cancelIssue'])
            ->middleware('permission:admin,sirsoft-ecommerce.promotion-coupon.update')
            ->whereNumber('id')
            ->whereNumber('issueId')
            ->name('admin.promotion-coupons.issues.cancel');
    });

    // 상품 1:1 문의 관리 API (관리자)
    // POST   /api/modules/sirsoft-ecommerce/admin/inquiries/{inquiryId}/reply   - 답변 등록
    // PUT    /api/modules/sirsoft-ecommerce/admin/inquiries/{inquiryId}/reply   - 답변 수정
    // DELETE /api/modules/sirsoft-ecommerce/admin/inquiries/{inquiryId}/reply   - 답변 삭제
    // DELETE /api/modules/sirsoft-ecommerce/admin/inquiries/{inquiryId}         - 문의 삭제
    /*
    |--------------------------------------------------------------------------
    | 회원 소유 데이터 관리자 목록 (찜 · 장바구니 · 배송지)
    |--------------------------------------------------------------------------
    |
    | 회원이 만든 데이터인데 관리자 표면이 없던 축을 채운다. 세 목록 모두
    | 같은 모양이다 — 조회는 read, 삭제는 manage. `/bulk` 는 `/{id}` 보다 먼저 선언해야
    | "bulk" 가 id 로 잡히지 않는다.
    |
    */
    Route::prefix('wishlists')->group(function () {
        Route::delete('/bulk', [AdminWishlistController::class, 'bulkDestroy'])
            ->middleware('permission:admin,sirsoft-ecommerce.wishlists.manage')
            ->name('admin.wishlists.bulk-destroy');

        Route::get('/', [AdminWishlistController::class, 'index'])
            ->middleware('permission:admin,sirsoft-ecommerce.wishlists.read')
            ->name('admin.wishlists.index');

        Route::delete('/{id}', [AdminWishlistController::class, 'destroy'])
            ->middleware('permission:admin,sirsoft-ecommerce.wishlists.manage')
            ->whereNumber('id')
            ->name('admin.wishlists.destroy');
    });

    Route::prefix('carts')->group(function () {
        Route::delete('/bulk', [AdminCartController::class, 'bulkDestroy'])
            ->middleware('permission:admin,sirsoft-ecommerce.carts.manage')
            ->name('admin.carts.bulk-destroy');

        Route::get('/', [AdminCartController::class, 'index'])
            ->middleware('permission:admin,sirsoft-ecommerce.carts.read')
            ->name('admin.carts.index');

        Route::delete('/{id}', [AdminCartController::class, 'destroy'])
            ->middleware('permission:admin,sirsoft-ecommerce.carts.manage')
            ->whereNumber('id')
            ->name('admin.carts.destroy');
    });

    Route::prefix('user-addresses')->group(function () {
        Route::delete('/bulk', [AdminUserAddressController::class, 'bulkDestroy'])
            ->middleware('permission:admin,sirsoft-ecommerce.user-addresses.manage')
            ->name('admin.user-addresses.bulk-destroy');

        Route::get('/', [AdminUserAddressController::class, 'index'])
            ->middleware('permission:admin,sirsoft-ecommerce.user-addresses.read')
            ->name('admin.user-addresses.index');

        Route::delete('/{id}', [AdminUserAddressController::class, 'destroy'])
            ->middleware('permission:admin,sirsoft-ecommerce.user-addresses.manage')
            ->whereNumber('id')
            ->name('admin.user-addresses.destroy');
    });

    Route::prefix('inquiries')->group(function () {
        // 목록·일괄 삭제 — `/bulk` 는 `/{inquiryId}` 패턴보다 먼저 선언한다
        Route::get('/', [AdminInquiryController::class, 'index'])
            ->middleware('permission:admin,sirsoft-ecommerce.inquiries.read')
            ->name('admin.inquiries.index');

        Route::delete('/bulk', [AdminInquiryController::class, 'bulkDestroy'])
            ->middleware('permission:admin,sirsoft-ecommerce.inquiries.delete')
            ->name('admin.inquiries.bulk-destroy');

        Route::post('/{inquiryId}/reply', [AdminProductInquiryController::class, 'reply'])
            ->middleware('permission:admin,sirsoft-ecommerce.inquiries.update')
            ->whereNumber('inquiryId')
            ->name('admin.inquiries.reply');

        Route::put('/{inquiryId}/reply', [AdminProductInquiryController::class, 'updateReply'])
            ->middleware('permission:admin,sirsoft-ecommerce.inquiries.update')
            ->whereNumber('inquiryId')
            ->name('admin.inquiries.reply.update');

        Route::delete('/{inquiryId}/reply', [AdminProductInquiryController::class, 'destroyReply'])
            ->middleware('permission:admin,sirsoft-ecommerce.inquiries.update')
            ->whereNumber('inquiryId')
            ->name('admin.inquiries.reply.destroy');

        Route::delete('/{inquiryId}', [AdminProductInquiryController::class, 'destroy'])
            ->middleware('permission:admin,sirsoft-ecommerce.inquiries.delete')
            ->whereNumber('inquiryId')
            ->name('admin.inquiries.destroy');
    });

    // 내보내기 API — 주문·상품·마일리지 목록의 내보내기 요청과 「내보내기 관리」
    // 데이터 범위는 그 유형의 조회 권한(주문=orders.read …)이 정하고, exports.* 는 작업(파일)에 대한 권한이다.
    // 작업 번호(`{export}`)를 찾지 못하면(없거나 이미 지움) 다른 관리 API 와 같은 꼴의 404 를 돌려준다 — 프레임워크 기본 문구는
    // 영어에 내부 모델 경로가 들어 있어 화면 안내로 쓸 수 없다. 라우트 모델 바인딩은 권한 범위 판정(resource_route_key)이 쓰므로 유지한다.
    // 바인딩은 요청 언어를 정하는 SetLocale 보다 먼저 돌아 실패하므로, 이 응답도 같은 언어 결정(회원 언어 → Accept-Language → 사이트 기본)을
    // 거친 뒤 만든다 — 그러지 않으면 언어 설정과 무관하게 사이트 기본 언어 문구가 나간다.
    Route::prefix('exports')->missing(fn (Request $request) => app(SetLocale::class)->handle(
        $request,
        fn () => ResponseHelper::notFound('messages.export.not_found', [], 'sirsoft-ecommerce'),
    ))->group(function () {
        Route::get('/catalog', [ExportController::class, 'catalog'])
            ->middleware('permission:admin,sirsoft-ecommerce.exports.create')
            ->name('admin.exports.catalog');

        Route::post('/estimate', [ExportController::class, 'estimate'])
            ->middleware(['permission:admin,sirsoft-ecommerce.exports.create', 'throttle:sirsoft-ecommerce.export-estimate'])
            ->name('admin.exports.estimate');

        Route::post('/', [ExportController::class, 'store'])
            ->middleware(['permission:admin,sirsoft-ecommerce.exports.create', 'throttle:sirsoft-ecommerce.export-request'])
            ->name('admin.exports.store');

        Route::get('/', [ExportController::class, 'index'])
            ->middleware('permission:admin,sirsoft-ecommerce.exports.read')
            ->name('admin.exports.index');

        Route::delete('/bulk', [ExportController::class, 'bulkDestroy'])
            ->middleware('permission:admin,sirsoft-ecommerce.exports.delete')
            ->name('admin.exports.bulk-destroy');

        Route::get('/{export}', [ExportController::class, 'show'])
            ->whereNumber('export')
            ->middleware('permission:admin,sirsoft-ecommerce.exports.read')
            ->name('admin.exports.show');

        Route::get('/{export}/download', [ExportController::class, 'download'])
            ->whereNumber('export')
            ->middleware('permission:admin,sirsoft-ecommerce.exports.download')
            ->name('admin.exports.download');

        Route::post('/{export}/download-link', [ExportController::class, 'downloadLink'])
            ->whereNumber('export')
            ->middleware('permission:admin,sirsoft-ecommerce.exports.download')
            ->name('admin.exports.download-link');

        Route::get('/{export}/downloads', [ExportController::class, 'downloads'])
            ->whereNumber('export')
            ->middleware('permission:admin,sirsoft-ecommerce.exports.read')
            ->name('admin.exports.downloads');

        Route::post('/{export}/retry', [ExportController::class, 'retry'])
            ->whereNumber('export')
            ->middleware(['permission:admin,sirsoft-ecommerce.exports.create', 'throttle:sirsoft-ecommerce.export-request'])
            ->name('admin.exports.retry');

        Route::delete('/{export}', [ExportController::class, 'destroy'])
            ->whereNumber('export')
            ->middleware('permission:admin,sirsoft-ecommerce.exports.delete')
            ->name('admin.exports.destroy');
    });

});

// 내보내기 파일 일회용 주소 — 관리 화면이 인증 헤더로 발급받은 64자 토큰(60초·1회용)을 브라우저가 직접 연다.
// 인증 헤더를 실을 수 없는 브라우저 다운로드라 admin 묶음 밖에 둔다. 권한은 토큰을 쓰는 시점에 다시 본다.
Route::get('exports/file/{token}', [ExportController::class, 'downloadByToken'])
    ->where('token', '[A-Za-z0-9]{64}')
    ->middleware('throttle:sirsoft-ecommerce.export-file')
    ->name('exports.file');
