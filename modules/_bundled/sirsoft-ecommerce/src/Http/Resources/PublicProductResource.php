<?php

namespace Modules\Sirsoft\Ecommerce\Http\Resources;

use App\Enums\PermissionType;
use App\Helpers\PermissionHelper;
use App\Http\Resources\BaseApiResource;
use App\Support\LocalizedValue;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Enums\ContentMediaOwnerType;
use Modules\Sirsoft\Ecommerce\Http\Middleware\ResolveShippingCountry;
use Modules\Sirsoft\Ecommerce\Http\Resources\Concerns\MasksPhoneInquiryPrice;
use Modules\Sirsoft\Ecommerce\Http\Resources\Traits\HasMultiCurrencyPrices;
use Modules\Sirsoft\Ecommerce\Http\Resources\Traits\HasSaleQuote;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductWishlist;
use Modules\Sirsoft\Ecommerce\Services\ContentMediaService;
use Modules\Sirsoft\Ecommerce\Services\ShippingPolicyResolver;
use Modules\Sirsoft\Ecommerce\Support\ProductViewCountVisibility;

/**
 * 공개 상품 상세 리소스
 *
 * 사용자용 상품 상세 페이지(show)에서 사용하는 리소스입니다.
 * Admin용 ProductResource와 분리하여 프론트엔드 레이아웃이 기대하는 필드를 반환합니다.
 */
class PublicProductResource extends BaseApiResource
{
    use HasMultiCurrencyPrices;
    use HasSaleQuote;
    use MasksPhoneInquiryPrice;

    /**
     * 리소스를 배열로 변환
     *
     * @param  Request  $request  요청
     * @return array 공개 상품 리소스 배열 (배송 가능 여부 포함. 전화 문의 상품과 보는 사람에게 숨긴 등급 전용 상품은 가격이 null, 숨긴 상품은 재고 수량도 null)
     */
    public function toArray(Request $request): array
    {
        $data = $this->maskPhoneInquiryPrice([
            'id' => $this->id,
            'name' => $this->name,
            'name_localized' => $this->getLocalizedName(),
            'product_code' => $this->product_code,
            'sku' => $this->sku,

            // 카테고리
            'categories' => $this->whenLoaded('categories', fn () => $this->categories->map(fn ($cat) => [
                'id' => $cat->id,
                'name' => $cat->name,
                'name_localized' => $cat->getLocalizedName(),
                // 분류 화면 주소({shop}/category/{slug})를 만들 때 쓴다 — 상세 위 분류명을 그 분류로 잇는 링크
                'slug' => $cat->slug,
                'breadcrumb' => $cat->getLocalizedBreadcrumbString(),
                'path' => $cat->path,
                'is_primary' => $cat->pivot->is_primary,
            ])),
            'category_name' => $this->whenLoaded(
                'categories',
                fn () => $this->categories->firstWhere('pivot.is_primary', true)?->getLocalizedName()
            ),

            // 가격
            'list_price' => $this->roundToBaseCurrency($this->list_price),
            'list_price_formatted' => $this->formatBaseCurrency($this->list_price),
            'selling_price' => $this->roundToBaseCurrency($this->selling_price),
            'selling_price_formatted' => $this->formatBaseCurrency($this->selling_price),
            'discount_rate' => $this->getDiscountRate(),

            // 과세 종류 — 상품 상세의 면세·영세 표시용. 옵션별 지정은 options[].tax_status
            'tax_status' => $this->tax_status?->value,
            'tax_status_label' => $this->tax_status?->label(),

            // 다중 통화 가격
            'multi_currency_list_price' => $this->buildMultiCurrencyPrices($this->list_price),
            'multi_currency_selling_price' => $this->buildMultiCurrencyPrices($this->selling_price),

            // 판매가 할인 견적·등급 제한 (견적을 붙인 공개 응답에만)
            ...$this->saleQuoteFields(),
            // 서버 시각 — 타임세일 남은 시간이 고객 기기 시계에 흔들리지 않게 화면이 시차를 보정한다
            'server_time' => now()->toIso8601String(),
            // 곧 시작할 타임세일(상세만 — 컨트롤러가 붙였을 때)
            ...(array_key_exists('upcoming_time_sale', $this->resource->getAttributes()) ? ['upcoming_time_sale' => $this->resource->getAttribute('upcoming_time_sale')] : []),
            // 진행 중인 한정 수량 타임세일의 수량 상태 (V9 — 다 팔리면 「세일 수량이 모두 팔렸어요」)
            ...(array_key_exists('time_sale_quota', $this->resource->getAttributes()) ? ['time_sale_quota' => $this->resource->getAttribute('time_sale_quota')] : []),

            // 재고
            'stock_quantity' => $this->stock_quantity,

            // 수량 제한
            'min_purchase_qty' => $this->min_purchase_qty,
            'max_purchase_qty' => $this->max_purchase_qty,

            // 상태
            'sales_status' => $this->sales_status->value,
            'sales_status_label' => $this->sales_status->label(),

            // 전화 문의 상품 — 가격 대신 「전화 문의」와 상점 전화번호를 보이고 구매 단추를 내지 않는다.
            // 번호는 이 상품에서만 싣는다(하단 사업자 정보를 끈 상점도 전화 문의 상품에는 번호가 나와야 한다)
            'is_phone_inquiry' => (bool) $this->is_phone_inquiry,
            // 조회수 — 관리자 화면은 늘, 고객 화면은 「조회수 보이기」를 켠 상점만 (끄면 null)
            'view_count' => ProductViewCountVisibility::visible() ? (int) $this->view_count : null,
            'inquiry_phone' => $this->is_phone_inquiry ? $this->resolveInquiryPhone() : null,

            // 브랜드
            'brand_name' => $this->whenLoaded('brand', fn () => $this->brand?->getLocalizedName()),

            // 라벨
            'labels' => $this->whenLoaded('activeLabelAssignments', fn () => $this->resource->publicLabels()),

            // 추가옵션 (그룹 + 선택지)
            'additional_options' => $this->whenLoaded('additionalOptions', fn () => $this->additionalOptions->sortBy('sort_order')->map(fn ($o) => [
                'id' => $o->id,
                'name' => $o->getLocalizedName(),
                'is_required' => $o->is_required,
                'values' => ($o->relationLoaded('activeValues') ? $o->activeValues : $o->values->where('is_active', true))
                    ->sortBy('sort_order')
                    ->map(fn ($v) => [
                        'id' => $v->id,
                        'name' => $v->getLocalizedName(),
                        'price_adjustment' => $this->roundToBaseCurrency($v->getPriceAdjustment()),
                        // 추가금 표시 문자열 — 통화 기호 하드코딩 없이 기본 통화 기호로 포맷 (옵션 선택 UI의 '+N원' 대체)
                        'price_adjustment_formatted' => ($v->getPriceAdjustment() >= 0 ? '+' : '-')
                            .$this->formatCurrencyPrice(abs($v->getPriceAdjustment()), $this->getDefaultCurrencyCode()),
                        // 통화별 추가금 — 상품가·옵션가와 동일한 형태. 표시통화가 기본통화가 아닐 때
                        // 화면이 이 맵에서 값을 읽는다 (없으면 기준통화 금액이 그대로 표시·합산된다)
                        'multi_currency_price_adjustment' => $this->buildMultiCurrencyPriceAdjustments($v->getPriceAdjustment()),
                        'is_default' => $v->is_default,
                        // 직접입력 허용 — 유저단이 이 선택지 선택 시 텍스트 입력칸 노출 판정
                        'allow_custom_text' => $v->allow_custom_text,
                    ])->values(),
            ])->values()),

            // 배송
            'shipping_policy_id' => $this->shipping_policy_id,
            // 선택된 배송국가로 배송 가능한지 + 해당 국가 배송비 요약 (B8 — 상품상세 사전 표시)
            // 상품에 정책이 없으면(shipping_policy_id=null) 기본 배송정책으로 폴백해 표시한다.
            ...$this->buildShippingDisplay(),

            // 설명 (다국어)
            'short_description' => $this->short_description,
            'short_description_localized' => $this->resolveLocalizedField($this->short_description),
            // 제조사·원산지·모델명 — 비어 있으면 null
            'manufacturer' => $this->manufacturer,
            'origin' => $this->origin,
            'model_name' => $this->model_name,
            // 본문 미디어 — 전시 중 상품은 정식 주소, 아니면 서명 주소(관리자 화면·미리보기의 <img>·<video> 는 인증 헤더가 없다).
            // 서명은 이 상품이 소유한 미디어만 — 다른 상품 해시는 정식 주소로 두어 원본 상품의 게이트를 따른다
            'description' => app(ContentMediaService::class)->presentContent(
                $this->description,
                $this->resource instanceof Product && ContentMediaService::isPublicProduct($this->resource),
                ContentMediaOwnerType::Product,
                $this->resource instanceof Product ? (int) $this->resource->id : null
            ),
            'description_localized' => $this->getLocalizedDescription(),
            'description_mode' => $this->description_mode,

            // 이미지
            'images' => ProductImageResource::collection($this->whenLoaded('images')),
            'thumbnail_url' => $this->getThumbnailUrl(),

            // SEO
            'meta_title' => $this->meta_title,
            'meta_description' => $this->meta_description,
            'meta_keywords' => $this->meta_keywords,

            // 옵션
            'has_options' => $this->has_options,
            'option_groups' => $this->resource->getOptionGroupsForApi(),
            'options' => ProductOptionResource::collection($this->whenLoaded('activeOptions')),

            // 상품정보제공고시
            'notice' => $this->whenLoaded('notice', fn () => $this->notice ? [
                'template_name' => $this->notice->relationLoaded('template')
                    ? $this->notice->template?->getLocalizedName()
                    : null,
                'values' => collect($this->notice->values ?? [])->map(function ($item) {
                    $name = is_array($item['name'] ?? null)
                        ? (LocalizedValue::pick($item['name'], anyAsLast: false) ?? '')
                        : ($item['name'] ?? '');
                    $content = is_array($item['content'] ?? null)
                        ? (LocalizedValue::pick($item['content'], anyAsLast: false) ?? '')
                        : ($item['content'] ?? '');

                    return ['label' => $name, 'value' => $content];
                })->values()->all(),
            ] : null),

            // 공통정보 — 「기본값 따라가기」를 켠 상품은 지금의 기본 공통정보를 보인다
            'common_info' => $this->whenLoaded('commonInfo', fn () => ($commonInfo = $this->resource->effectiveCommonInfo()) ? [
                'name' => $commonInfo->getLocalizedName(),
                'content' => $commonInfo->getLocalizedContent(),
                'content_mode' => $commonInfo->content_mode ?? 'text',
            ] : null),

            // 찜 여부 (currentUserWishlist 관계 eager load 활용)
            'is_wishlisted' => Auth::check()
                ? $this->relationLoaded('currentUserWishlist')
                ? $this->currentUserWishlist->isNotEmpty()
                : ProductWishlist::where('user_id', Auth::id())->where('product_id', $this->id)->exists()
                : false,

            // 권한 (유저 상세 화면에서 관리자 상품 수정 화면 진입 게이트 전용)
            // can_update: 상품 수정 권한(sirsoft-ecommerce.products.update, Admin 타입) 보유자만 true.
            // 식별자는 DB 시더 권한 기준(products 복수형) — 라우트 정의의 단수 표기가 아닌 실제 등록 권한과 일치시킴.
            'abilities' => [
                'can_update' => Auth::check()
                    && Auth::user()->hasPermission('sirsoft-ecommerce.products.update', PermissionType::Admin),
                // [바로 구매] 를 잠그는 키 — 주문 생성(`POST user/orders`)의 라우트 권한과 같다(비회원은 guest 역할로 판정).
                'can_order' => PermissionHelper::check('sirsoft-ecommerce.user-orders.create'),
            ],
        ], $this->resource);

        return $this->shouldMaskGradeHiddenPrice($this->resource) ? $this->withoutGradeHiddenValues($data) : $data;
    }

    /**
     * 전화 문의 상품에 보일 상점 전화번호를 반환합니다 (쇼핑몰 설정 › 기본 정보의 전화번호).
     *
     * @return string|null 전화번호 (비어 있으면 null)
     */
    private function resolveInquiryPhone(): ?string
    {
        $phone = trim((string) module_setting('sirsoft-ecommerce', 'basic_info.phone', ''));

        return $phone !== '' ? $phone : null;
    }

    /**
     * 다국어 JSON 필드에서 현재 로케일 값을 반환합니다.
     *
     * @param  array|null  $field  다국어 JSON 필드
     * @return string|null 현재 로케일 값 (필드가 비면 null)
     */
    private function resolveLocalizedField(?array $field): ?string
    {
        if (empty($field)) {
            return null;
        }

        return LocalizedValue::pick($field);
    }

    /**
     * 배송 표시 필드를 구성합니다 (배송가능 여부 + 배송비 요약 + 정책 상세).
     *
     * 상품에 정책이 부여되어 있으면 그 정책을, 없으면(shipping_policy_id=null)
     * 기본 배송정책으로 폴백해 표시한다. 적용 가능한 정책이 전혀 없을 때만
     * 국내(KR) 기본 배송으로 간주한다.
     *
     * @return array 배송 표시 필드 (is_shippable_to_selected_country 등)
     */
    private function buildShippingDisplay(): array
    {
        $country = ResolveShippingCountry::getCountry();
        $resolver = app(ShippingPolicyResolver::class);

        /** @var Product $product */
        $product = $this->resource;
        $policy = $resolver->resolveForProduct($product);

        return [
            'is_shippable_to_selected_country' => $policy !== null
                ? $policy->getCountrySetting($country) !== null
                : ($country === 'KR'),
            'selected_shipping_country' => $country,
            'free_shipping' => $policy?->charge_policy === ChargePolicyEnum::FREE,
            'shipping_fee_formatted' => $policy?->getFeeSummary() ?? '',
            'shipping_policy' => $policy ? [
                'name' => $policy->getLocalizedName(),
                'charge_policy' => $policy->charge_policy?->value,
                'charge_policy_label' => $policy->charge_policy?->label(),
                'base_fee' => $this->roundToBaseCurrency($policy->base_fee),
                'base_fee_formatted' => $this->formatBaseCurrency($policy->base_fee),
                'free_threshold' => $policy->free_threshold !== null
                    ? $this->roundToBaseCurrency($policy->free_threshold) : null,
                'free_threshold_formatted' => $policy->free_threshold
                    ? $this->formatBaseCurrency($policy->free_threshold) : null,
                'fee_summary' => $policy->getFeeSummary(),
            ] : null,
        ];
    }
}
