<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

use App\Extension\HookManager;
use App\Models\Role;
use App\Rules\LocaleRequiredTranslatable;
use App\Rules\TranslatableField;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\Sirsoft\Ecommerce\Enums\GradeRestrictionMode;
use Modules\Sirsoft\Ecommerce\Enums\ProductDisplayStatus;
use Modules\Sirsoft\Ecommerce\Enums\ProductImageCollection;
use Modules\Sirsoft\Ecommerce\Enums\ProductSalesStatus;
use Modules\Sirsoft\Ecommerce\Enums\ProductTaxStatus;
use Modules\Sirsoft\Ecommerce\Http\Requests\Concerns\ResolvesBaseCurrencyPrecision;
use Modules\Sirsoft\Ecommerce\Http\Requests\Concerns\ValidatesMileageRate;
use Modules\Sirsoft\Ecommerce\Http\Requests\Concerns\ValidatesTempKey;
use Modules\Sirsoft\Ecommerce\Models\Brand;
use Modules\Sirsoft\Ecommerce\Models\Category;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductCommonInfo;
use Modules\Sirsoft\Ecommerce\Models\ProductLabel;
use Modules\Sirsoft\Ecommerce\Models\ShippingPolicy;

/**
 * 상품 생성 요청
 */
class StoreProductRequest extends FormRequest
{
    /**
     * 상품 코드 허용 문자 — 영문·숫자·하이픈·밑줄.
     *
     * 상품 코드는 이미지 저장 폴더(`images/products/{코드}`)와 상품 주소에 그대로 쓰인다. `/`·`\\`·인코딩된 구분자·
     * `.`/`..` 가 들어가면 저장소 경로 검사(KVE-2026-2349)에 걸려 이미지 업로드·복사·삭제가 실패하므로, 경로에 안전한
     * 문자만 입력에서 받는다. 기본 채번(NanoID `0-9A-Z`)은 이 집합 안에 있다. 규칙 이전에 저장된 코드는 수정 요청이
     * 코드를 바꿀 때만 이 규칙을 적용한다(UpdateProductRequest).
     */
    public const PRODUCT_CODE_PATTERN = '/^[A-Za-z0-9_-]+$/';

    use ResolvesBaseCurrencyPrecision;
    use ValidatesMileageRate;
    use ValidatesTempKey;

    /**
     * 권한 확인
     *
     * @return bool 인가 여부 (권한 체크는 미들웨어에 위임)
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 유효성 검사 규칙
     *
     * @return array 필드별 검증 규칙 배열
     */
    public function rules(): array
    {
        // 기본통화의 소수 자릿수 — 가격 입력 허용 자릿수 상한.
        // KRW(0) 이면 정수만, USD/EUR(2) 이면 소수 2자리까지 허용.
        $priceRule = $this->basePriceRule();

        $rules = [
            // 기본 정보
            'name' => ['required', 'array', new LocaleRequiredTranslatable(maxLength: 200)],
            // 기본설명 — 한 줄 요약 (다국어, 언어마다 255자)
            'short_description' => ['nullable', 'array', new TranslatableField(maxLength: 255)],
            'product_code' => ['required', 'string', 'max:50', 'regex:'.self::PRODUCT_CODE_PATTERN, Rule::unique(Product::class, 'product_code')],
            'sales_product_code' => ['nullable', 'string', 'max:50'],
            'sku' => ['nullable', 'string', 'max:100'],

            // 카테고리 (다대다 관계)
            'category_ids' => ['required', 'array', 'min:1', 'max:5'],
            'category_ids.*' => ['integer', Rule::exists(Category::class, 'id')],
            'primary_category_id' => ['nullable', 'integer', 'in_array:category_ids.*'],

            // 브랜드
            'brand_id' => ['nullable', 'integer', Rule::exists(Brand::class, 'id')],

            // 가격 (기본통화 기준 — 소수 통화는 소수 입력 허용). 0원 상품(증정·무료 체험)을 허용한다 —
            // 0원 주문은 무료 결제수단으로 곧바로 결제완료가 된다
            'list_price' => ['required', 'numeric', $priceRule, 'min:0'],
            'selling_price' => ['required', 'numeric', $priceRule, 'min:0', 'lte:list_price'],

            // 재고
            'stock_quantity' => ['required', 'integer', 'min:0'],
            'safe_stock_quantity' => ['nullable', 'integer', 'min:0'],

            // 상태
            'sales_status' => ['required', Rule::in(ProductSalesStatus::values())],
            'display_status' => ['required', Rule::in(ProductDisplayStatus::values())],
            'tax_status' => ['required', Rule::in(ProductTaxStatus::values())],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            // 전화 문의 상품 — 켜도 판매가는 필수로 받는다(끄면 바로 팔 수 있다).
            // 보내지 않으면 종전 값(새 상품은 꺼짐)이고, null 은 받지 않는다 — 컬럼이 NOT NULL 이라 저장에서 500 이 났다
            'is_phone_inquiry' => ['sometimes', 'boolean'],

            // 판매자 주문 알림 수신 주소(1개)와 상점 메모 (관리자 전용)
            'seller_email' => ['nullable', 'email:rfc,filter', 'max:255'], // filter: 발송(SellerOrderNotifier)이 걸러 내는 형식(한글 주소 등)은 저장 때 막는다
            'admin_memo' => ['nullable', 'string', 'max:5000'],

            // 배송
            'shipping_policy_id' => ['nullable', 'integer', Rule::exists(ShippingPolicy::class, 'id')],

            // 공통정보
            'common_info_id' => ['nullable', 'integer', Rule::exists(ProductCommonInfo::class, 'id')],
            // 켜면 상품은 그때그때의 기본 공통정보를 보인다 (저장된 번호는 켠 때의 기본값 기록)
            'use_default_common_info' => ['sometimes', 'boolean'],

            // 설명 (다국어)
            'description' => ['nullable', 'array', new TranslatableField(maxLength: 65535)],
            'description_mode' => ['nullable', 'string', 'in:text,html'],

            // 이미지 (별도 테이블)
            'thumbnail_hash' => ['nullable', 'string', 'max:64'],
            'image_temp_key' => $this->tempKeyRules(),
            // 본문 미디어 임시 키 — 설명 편집기가 올린 미디어를 저장 때 잇는다
            'content_media_temp_key' => ['nullable', 'string', 'uuid'],
            'images' => ['nullable', 'array', 'max:'.ProductImageCollection::MAX_IMAGES_PER_COLLECTION],
            'images.*.id' => ['nullable', 'integer'],
            'images.*.hash' => ['nullable', 'string'],
            'images.*.url' => ['nullable', 'url'],
            'images.*.alt_text' => ['nullable', 'array', new TranslatableField],
            'images.*.is_thumbnail' => ['nullable', 'boolean'],
            'images.*.sort_order' => ['nullable', 'integer', 'min:0'],

            // SEO (다국어 — name/description 과 동일 패턴, 언어별 SEO 분기 지원)
            'meta_title' => ['nullable', 'array', new TranslatableField(maxLength: 200)],
            'meta_description' => ['nullable', 'array', new TranslatableField(maxLength: 500)],
            'meta_keywords' => ['nullable', 'array'],
            'meta_keywords.*' => ['string', 'max:50'],
            'seo_sync_title' => ['nullable', 'boolean'],
            'seo_sync_description' => ['nullable', 'boolean'],
            'use_main_image_for_og' => ['nullable', 'boolean'],

            // 옵션
            'has_options' => ['nullable', 'boolean'],
            'option_groups' => ['nullable', 'array'],
            'option_groups.*.name' => ['required', 'array', new LocaleRequiredTranslatable(maxLength: 100)],
            'option_groups.*.values' => ['required', 'array', 'min:1'],
            'option_groups.*.values.*' => ['required', 'array'],
            'options' => ['required', 'array', 'min:1'],
            'options.*.id' => ['nullable', 'integer'],
            'options.*.option_code' => ['required_with:options', 'string'],
            'options.*.option_name' => ['required_with:options', 'array', new LocaleRequiredTranslatable(maxLength: 200)],
            'options.*.option_values' => ['required_with:options', 'array'],
            'options.*.option_values.*.key' => ['required', 'array'],
            'options.*.option_values.*.value' => ['required', 'array'],
            'options.*.list_price' => ['required_with:options', 'numeric', $priceRule, 'min:0'],
            'options.*.selling_price' => ['required_with:options', 'numeric', $priceRule, 'min:0'],
            'options.*.price_adjustment' => ['nullable', 'numeric', $priceRule],
            'options.*.stock_quantity' => ['required_with:options', 'integer', 'min:0'],
            'options.*.safe_stock_quantity' => ['nullable', 'integer', 'min:0'],
            'options.*.sku' => ['nullable', 'string', 'max:100'],
            'options.*.weight' => ['nullable', 'numeric', 'min:0'],
            'options.*.volume' => ['nullable', 'numeric', 'min:0'],
            'options.*.mileage_value' => ['nullable', 'numeric', 'min:0'],
            'options.*.mileage_type' => ['nullable', 'string', 'in:fixed,percent'],
            // 옵션별 과세 종류 — 비우면(null) 상품 기본값을 따른다
            'options.*.tax_status' => ['nullable', Rule::enum(ProductTaxStatus::class)],
            'options.*.is_default' => ['nullable', 'boolean'],
            'options.*.is_active' => ['nullable', 'boolean'],

            // 추가옵션 (그룹 + 선택지)
            'additional_options' => ['nullable', 'array', 'max:5'],
            'additional_options.*.name' => ['required_with:additional_options', 'array', new LocaleRequiredTranslatable(maxLength: 100)],
            'additional_options.*.is_required' => ['nullable', 'boolean'],
            'additional_options.*.sort_order' => ['nullable', 'integer', 'min:0'],
            // 선택지: 그룹당 1개 이상, 최대 20개. 빈 그룹 저장 차단 (D11)
            'additional_options.*.values' => ['required_with:additional_options', 'array', 'min:1', 'max:20'],
            'additional_options.*.values.*.name' => ['required', 'array', new LocaleRequiredTranslatable(maxLength: 100)],
            // 추가금: 0 이상만 허용 (음수 금지, D16). 기본통화 자릿수 따름 (소수 통화는 소수 허용)
            'additional_options.*.values.*.price_adjustment' => ['nullable', 'numeric', $priceRule, 'min:0'],
            'additional_options.*.values.*.is_default' => ['nullable', 'boolean'],
            'additional_options.*.values.*.is_active' => ['nullable', 'boolean'],
            // 직접입력 허용 — 유저가 이 선택지 선택 시 자유 텍스트 입력 필수 (E1/E4)
            'additional_options.*.values.*.allow_custom_text' => ['nullable', 'boolean'],
            'additional_options.*.values.*.sort_order' => ['nullable', 'integer', 'min:0'],

            // 상품정보제공고시 (템플릿은 UI용, 저장하지 않음)
            'notice_items' => ['nullable', 'array', 'max:50'],
            'notice_items.*.name' => ['required', 'array', new LocaleRequiredTranslatable(maxLength: 100)],
            'notice_items.*.content' => ['required', 'array', new LocaleRequiredTranslatable(maxLength: 500)],
            'notice_items.*.sort_order' => ['nullable', 'integer', 'min:0'],

            // 라벨 할당
            'label_assignments' => ['nullable', 'array'],
            'label_assignments.*.label_id' => ['required', 'integer', Rule::exists(ProductLabel::class, 'id')],
            'label_assignments.*.start_date' => ['nullable', 'date'],
            'label_assignments.*.end_date' => ['nullable', 'date', 'after_or_equal:label_assignments.*.start_date'],

            // 관련상품 직접 지정 — 배열 순서가 진열 순서, 상품당 최대 20개
            'related_products' => ['sometimes', 'array', 'max:20'],
            'related_products.*.product_id' => ['required', 'integer', 'distinct', Rule::exists(Product::class, 'id')->whereNull('deleted_at')],
            'related_products.*.is_mutual' => ['nullable', 'boolean'],

            // 구매 제한
            'min_purchase_qty' => ['nullable', 'integer', 'min:1'],
            'max_purchase_qty' => ['nullable', 'integer', 'min:0'],
            'purchase_restriction' => ['nullable', 'string', 'in:none,restricted'],
            'allowed_roles' => ['nullable', 'array'],
            'allowed_roles.*' => ['integer', Rule::exists(Role::class, 'id')],

            // 식별코드
            'barcode' => ['nullable', 'string', 'max:50'],
            // 회원등급 — 등급할인 제외, 구매 가능 최소 등급과 제한 방식(보이되 구매 불가 / 숨김)
            'exclude_grade_discount' => ['sometimes', 'boolean'],
            'min_grade_id' => ['nullable', 'integer', Rule::exists(\Modules\Sirsoft\Ecommerce\Models\MemberGrade::class, 'id')],
            'grade_restriction_mode' => ['nullable', 'required_with:min_grade_id', Rule::enum(\Modules\Sirsoft\Ecommerce\Enums\GradeRestrictionMode::class)],
            'hs_code' => ['nullable', 'string', 'max:20'],

            // 제조사·원산지·모델명 — 상세·검색·구조화 데이터에 쓰는 구조화된 값
            'manufacturer' => ['nullable', 'string', 'max:100'],
            'origin' => ['nullable', 'string', 'max:100'],
            'model_name' => ['nullable', 'string', 'max:100'],
        ];

        // 훅을 통한 validation rules 확장
        return HookManager::applyFilters('sirsoft-ecommerce.product.store_validation_rules', $rules, $this);
    }

    /**
     * 유효성 검사 메시지
     *
     * @return array 검증 실패 메시지 배열
     */
    public function messages(): array
    {
        return [
            // 기본 정보
            'name.required' => __('sirsoft-ecommerce::validation.product.name.required'),
            'product_code.required' => __('sirsoft-ecommerce::validation.product.product_code.required'),
            'product_code.unique' => __('sirsoft-ecommerce::validation.product.product_code.unique'),
            'product_code.regex' => __('sirsoft-ecommerce::validation.product.product_code.regex'),

            // 가격
            'list_price.required' => __('sirsoft-ecommerce::validation.product.list_price.required'),
            'list_price.min' => __('sirsoft-ecommerce::validation.product.list_price.min'),
            'selling_price.required' => __('sirsoft-ecommerce::validation.product.selling_price.required'),
            'selling_price.min' => __('sirsoft-ecommerce::validation.product.selling_price.min'),
            'selling_price.lte' => __('sirsoft-ecommerce::validation.product.selling_price.lte'),

            // 재고
            'stock_quantity.required' => __('sirsoft-ecommerce::validation.product.stock_quantity.required'),

            // 상태
            'sales_status.required' => __('sirsoft-ecommerce::validation.product.sales_status.required'),
            'sales_status.in' => __('sirsoft-ecommerce::validation.product.sales_status.in'),
            'display_status.required' => __('sirsoft-ecommerce::validation.product.display_status.required'),
            'display_status.in' => __('sirsoft-ecommerce::validation.product.display_status.in'),
            'tax_status.required' => __('sirsoft-ecommerce::validation.product.tax_status.required'),
            'tax_status.in' => __('sirsoft-ecommerce::validation.product.tax_status.in'),

            // 카테고리
            'category_ids.required' => __('sirsoft-ecommerce::validation.product.category_ids.required'),
            'category_ids.min' => __('sirsoft-ecommerce::validation.product.category_ids.min'),
            'category_ids.max' => __('sirsoft-ecommerce::validation.product.category_ids.max'),

            // 옵션
            'options.required' => __('sirsoft-ecommerce::validation.product.options.required'),
            'options.min' => __('sirsoft-ecommerce::validation.product.options.min'),
            'options.*.option_code.required_with' => __('sirsoft-ecommerce::validation.product.options.option_code.required_with'),
            'options.*.option_name.required_with' => __('sirsoft-ecommerce::validation.product.options.option_name.required_with'),
            'options.*.option_values.required_with' => __('sirsoft-ecommerce::validation.product.options.option_values.required_with'),
            'options.*.list_price.required_with' => __('sirsoft-ecommerce::validation.product.options.list_price.required_with'),
            'options.*.selling_price.required_with' => __('sirsoft-ecommerce::validation.product.options.selling_price.required_with'),
            'options.*.stock_quantity.required_with' => __('sirsoft-ecommerce::validation.product.options.stock_quantity.required_with'),
            'options.*.tax_status.enum' => __('sirsoft-ecommerce::validation.product.options.tax_status.in'),

            // 추가옵션 (선택지 누락/그룹명/추가금 — 영문 키 노출 방지)
            'additional_options.max' => __('sirsoft-ecommerce::validation.product.additional_options.max'),
            'additional_options.*.name.required_with' => __('sirsoft-ecommerce::validation.product.additional_options.name.required_with'),
            'additional_options.*.values.required_with' => __('sirsoft-ecommerce::validation.product.additional_options.values.required_with'),
            'additional_options.*.values.min' => __('sirsoft-ecommerce::validation.product.additional_options.values.min'),
            'additional_options.*.values.max' => __('sirsoft-ecommerce::validation.product.additional_options.values.max'),
            'additional_options.*.values.*.name.required' => __('sirsoft-ecommerce::validation.product.additional_options.values.name.required'),
            'additional_options.*.values.*.price_adjustment.min' => __('sirsoft-ecommerce::validation.product.additional_options.values.price_adjustment.min'),

            // 라벨 할당
            'label_assignments.*.label_id.required' => __('sirsoft-ecommerce::validation.product.label_assignments.label_id.required'),
            'label_assignments.*.label_id.exists' => __('sirsoft-ecommerce::validation.product.label_assignments.label_id.exists'),
            'label_assignments.*.end_date.after_or_equal' => __('sirsoft-ecommerce::validation.product.label_assignments.end_date.after_or_equal'),
            'related_products.max' => __('sirsoft-ecommerce::validation.product.related_products.max'),
            'related_products.*.product_id.required' => __('sirsoft-ecommerce::validation.product.related_products.product_id.required'),
            'related_products.*.product_id.distinct' => __('sirsoft-ecommerce::validation.product.related_products.product_id.distinct'),
            'related_products.*.product_id.exists' => __('sirsoft-ecommerce::validation.product.related_products.product_id.exists'),
            'related_products.*.product_id.not_in' => __('sirsoft-ecommerce::validation.product.related_products.product_id.not_self'),

            // 판매자 이메일
            'seller_email.email' => __('sirsoft-ecommerce::validation.product.seller_email.email'),

            // 배송정책
            'shipping_policy_id.exists' => __('sirsoft-ecommerce::validation.product.shipping_policy_id.exists'),

            // 공통정보
            'common_info_id.exists' => __('sirsoft-ecommerce::validation.product.common_info_id.exists'),

            // SEO
            'use_main_image_for_og.boolean' => __('sirsoft-ecommerce::validation.product.use_main_image_for_og.boolean'),
        ];
    }

    /**
     * 추가 cross-field 검증을 등록합니다.
     *
     * 단일 필드 rules 로 표현 불가한 검증을 after() 콜백으로 등록합니다.
     *
     * @param  Validator  $validator  Laravel validator 인스턴스
     * @return void
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $this->validatePurchaseRestrictionRoles($validator);
            // 정률 적립률 상한 — mileage_type 에 따라 의미가 달라 필드 규칙으로 표현 불가
            $this->validateMileageRates($validator, 'options');
        });
    }

    /**
     * 구매 대상 제한(restricted) 선택 시 허용 역할이 최소 1개 있는지 검증합니다.
     *
     * restricted 인데 allowed_roles 가 비어 있으면 모순 데이터이므로 차단합니다.
     *
     * @param  Validator  $validator  Laravel validator 인스턴스
     * @return void
     */
    protected function validatePurchaseRestrictionRoles(Validator $validator): void
    {
        // 1차 규칙 위반(형식/존재) 시 중복 에러 회피
        if ($validator->errors()->hasAny(['purchase_restriction', 'allowed_roles'])) {
            return;
        }

        if ($this->input('purchase_restriction') !== 'restricted') {
            return;
        }

        $roles = $this->input('allowed_roles', []);
        $validRoleCount = is_array($roles)
            ? count(array_filter($roles, fn ($r) => $r !== null && $r !== ''))
            : 0;

        if ($validRoleCount === 0) {
            $validator->errors()->add(
                'allowed_roles',
                __('sirsoft-ecommerce::validation.product.allowed_roles.required_when_restricted')
            );
        }
    }

    /**
     * 검증 속성명(에러 메시지용 한글 필드명)을 반환합니다.
     *
     * 미지정 시 Laravel 이 `options.0.selling_price` 같은 raw 경로를 노출하므로,
     * 사용자에게 의미 있는 한글 명칭으로 치환합니다. 인덱스 와일드카드(`*`)는
     * 각 인덱스에 동일 라벨이 적용됩니다.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'content_media_temp_key' => __('sirsoft-ecommerce::validation.attributes.content_media_temp_key'),
            'name' => __('sirsoft-ecommerce::validation.product.attributes.name'),
            'product_code' => __('sirsoft-ecommerce::validation.product.attributes.product_code'),
            'exclude_grade_discount' => __('sirsoft-ecommerce::validation.product.attributes.exclude_grade_discount'),
            'min_grade_id' => __('sirsoft-ecommerce::validation.product.attributes.min_grade_id'),
            'grade_restriction_mode' => __('sirsoft-ecommerce::validation.product.attributes.grade_restriction_mode'),
            'short_description' => __('sirsoft-ecommerce::validation.product.attributes.short_description'),
            'is_phone_inquiry' => __('sirsoft-ecommerce::validation.product.attributes.is_phone_inquiry'),
            'seller_email' => __('sirsoft-ecommerce::validation.product.attributes.seller_email'),
            'admin_memo' => __('sirsoft-ecommerce::validation.product.attributes.admin_memo'),
            'manufacturer' => __('sirsoft-ecommerce::validation.product.attributes.manufacturer'),
            'origin' => __('sirsoft-ecommerce::validation.product.attributes.origin'),
            'model_name' => __('sirsoft-ecommerce::validation.product.attributes.model_name'),
            'list_price' => __('sirsoft-ecommerce::validation.product.attributes.list_price'),
            'selling_price' => __('sirsoft-ecommerce::validation.product.attributes.selling_price'),
            'stock_quantity' => __('sirsoft-ecommerce::validation.product.attributes.stock_quantity'),
            'safe_stock_quantity' => __('sirsoft-ecommerce::validation.product.attributes.safe_stock_quantity'),
            'options.*.list_price' => __('sirsoft-ecommerce::validation.product.attributes.option_list_price'),
            'options.*.selling_price' => __('sirsoft-ecommerce::validation.product.attributes.option_selling_price'),
            'options.*.price_adjustment' => __('sirsoft-ecommerce::validation.product.attributes.option_price_adjustment'),
            'options.*.stock_quantity' => __('sirsoft-ecommerce::validation.product.attributes.option_stock_quantity'),
            'options.*.tax_status' => __('sirsoft-ecommerce::validation.product.attributes.option_tax_status'),
            'options.*.option_name' => __('sirsoft-ecommerce::validation.product.attributes.option_name'),
            'options.*.option_code' => __('sirsoft-ecommerce::validation.product.attributes.option_code'),
            'option_groups.*.name' => __('sirsoft-ecommerce::validation.product.attributes.option_group_name'),
            'additional_options.*.name' => __('sirsoft-ecommerce::validation.product.attributes.additional_option_name'),
            'additional_options.*.values.*.name' => __('sirsoft-ecommerce::validation.product.attributes.additional_option_value_name'),
            'notice_items.*.name' => __('sirsoft-ecommerce::validation.product.attributes.notice_item_name'),
            'notice_items.*.content' => __('sirsoft-ecommerce::validation.product.attributes.notice_item_content'),
        ];
    }

    /**
     * 데이터 전처리
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        // 등급 제한 방식 — 상품 폼은 최소 등급을 「제한 없음」으로 되돌릴 때 방식을 null 로 보낸다. 열은 NOT NULL(기본 visible_locked)이라
        // 그대로 저장하면 500 이었다. 최소 등급이 없으면 방식은 쓰이지 않으므로 열 기본값으로 둔다(최소 등급이 있으면 아래 required_with 가 잡는다).
        if ($this->exists('grade_restriction_mode') && $this->input('grade_restriction_mode') === null && $this->input('min_grade_id') === null) {
            $this->merge(['grade_restriction_mode' => GradeRestrictionMode::VISIBLE_LOCKED->value]);
        }

        // 옵션명이 비어있는 옵션 제거
        if ($this->has('options')) {
            $options = collect($this->options)
                ->filter(fn ($opt) => ! empty($opt['option_name']) || ! empty($opt['option_code']))
                ->values()
                ->toArray();
            $this->merge(['options' => $options]);
        }

        // 기본 옵션이 없으면 첫 번째를 기본으로 설정
        if ($this->has('options') && count($this->options) > 0) {
            $hasDefault = collect($this->options)->contains('is_default', true);
            if (! $hasDefault) {
                $options = $this->options;
                $options[0]['is_default'] = true;
                $this->merge(['options' => $options]);
            }
        }
    }
}
