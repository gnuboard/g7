<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

use App\Extension\HookManager;
use App\Helpers\TimezoneHelper;
use App\Rules\LocaleRequiredTranslatable;
use App\Rules\TranslatableField;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueCondition;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueMethod;
use Modules\Sirsoft\Ecommerce\Enums\ExhibitionAfterEnd;
use Modules\Sirsoft\Ecommerce\Enums\ExhibitionSectionType;
use Modules\Sirsoft\Ecommerce\Http\Requests\Concerns\NormalizesUnlimitedDiscountCap;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\Exhibition;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionCategory;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExhibitionImageRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExhibitionSectionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Rules\DiscountConditionRules;
use Modules\Sirsoft\Ecommerce\Rules\SafeLinkUrl;
use Modules\Sirsoft\Ecommerce\Services\Exhibition\ExhibitionContentCompiler;

/**
 * 기획전 등록 요청
 *
 * 본문: `{slug, exhibition_category_id, title, subtitle, starts_at, ends_at, after_end, is_visible, image_temp_key,
 * content_media_temp_key, tabs: [{key, name}], sections: [{key, tab_key, type, title, content, initial_count, product_ids,
 * coupon_ids, link_url, link_new_window}]}` — 배열 순서가 같은 위치 안의 순서다. 기간은 사이트 시간대의 `datetime-local` 값이다.
 *
 * 한도: 탭 20 · 구역 40(상품 묶음 30 · 본문 15 · 이미지 15 · 쿠폰 3) · 묶음당 상품 200 · 전체 상품 연결 1,000 ·
 * 쿠폰 구역당 쿠폰 10 · 본문 구역 글 200KB · 스타일 50KB.
 */
class StoreExhibitionRequest extends FormRequest
{
    use NormalizesUnlimitedDiscountCap;

    /** 탭 상한 */
    public const MAX_TABS = 20;

    /** 구역 상한 */
    public const MAX_SECTIONS = 40;

    /** 묶음당 상품 상한 */
    public const MAX_PRODUCTS_PER_SECTION = 200;

    /** 기획전 전체 상품 연결 상한 */
    public const MAX_PRODUCT_LINKS = 1000;

    /** 쿠폰 구역당 쿠폰 상한 */
    public const MAX_COUPONS_PER_SECTION = 10;

    /**
     * 권한은 라우트의 permission 미들웨어가 확인합니다.
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 빈 문자열 기간·링크를 null 로 맞춥니다.
     *
     * @return void 반환값 없음
     */
    protected function prepareForValidation(): void
    {
        $merge = [];
        foreach (['starts_at', 'ends_at', 'exhibition_category_id'] as $key) {
            if ($this->input($key) === '') {
                $merge[$key] = null;
            }
        }
        if (is_string($this->input('slug'))) {
            $merge['slug'] = strtolower(trim($this->input('slug')));
        }
        // 최대 할인액 0 은 빈칸(무제한)으로 저장한다
        foreach (['discount', 'sections'] as $key) {
            if (is_array($this->input($key))) {
                $merge[$key] = $this->withUnlimitedCaps($this->input($key));
            }
        }
        $this->merge($merge);
    }

    /**
     * 검증 규칙을 반환합니다.
     *
     * @return array<string, mixed> 검증 규칙
     */
    public function rules(): array
    {
        $rules = [
            'slug' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique(Exhibition::class, 'slug')->ignore($this->currentExhibitionId())],
            'exhibition_category_id' => ['nullable', 'integer', Rule::exists(ExhibitionCategory::class, 'id')],
            'title' => ['required', 'array', new LocaleRequiredTranslatable(maxLength: 200)],
            'subtitle' => ['nullable', 'array', new TranslatableField(maxLength: 200)],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'after_end' => ['required', 'string', Rule::in(ExhibitionAfterEnd::values())],
            'is_visible' => ['sometimes', 'boolean'],
            'image_temp_key' => ['nullable', 'string', 'uuid'],
            'content_media_temp_key' => ['nullable', 'string', 'uuid'],
            // 0원 확인 — 켜서 보내면 할인으로 0원이 되는 상품이 있을 때 저장하지 않고 409 로 상품을 알린다
            'zero_price_check' => ['sometimes', 'boolean'],

            'tabs' => ['sometimes', 'array', 'max:'.self::MAX_TABS],
            'tabs.*.key' => ['required', 'string', 'max:40', 'distinct'],
            'tabs.*.name' => ['required', 'array', new LocaleRequiredTranslatable(maxLength: 50)],

            'sections' => ['sometimes', 'array', 'max:'.self::MAX_SECTIONS],
            'sections.*.key' => ['required', 'string', 'max:40', 'distinct'],
            'sections.*.tab_key' => ['nullable', 'string', 'max:40'],
            'sections.*.type' => ['required', 'string', Rule::in(ExhibitionSectionType::values())],
            'sections.*.title' => ['nullable', 'array', new TranslatableField(maxLength: 100)],
            'sections.*.content' => ['nullable', 'array'],
            'sections.*.content.*' => ['nullable', 'string'],
            'sections.*.initial_count' => ['nullable', 'integer', 'min:0', 'max:200'],
            'sections.*.product_ids' => ['nullable', 'array', 'max:'.self::MAX_PRODUCTS_PER_SECTION],
            'sections.*.product_ids.*' => ['integer', Rule::exists(Product::class, 'id')->whereNull('deleted_at')],
            'sections.*.coupon_ids' => ['nullable', 'array', 'max:'.self::MAX_COUPONS_PER_SECTION],
            'sections.*.coupon_ids.*' => ['integer', Rule::exists(Coupon::class, 'id')
                ->whereNull('deleted_at')
                ->where('issue_method', CouponIssueMethod::DOWNLOAD->value)
                ->where('issue_condition', CouponIssueCondition::MANUAL->value)],
            'sections.*.link_url' => ['nullable', 'string', 'max:2048', new SafeLinkUrl],
            'sections.*.link_new_window' => ['nullable', 'boolean'],
        ];

        // 기획전 할인 — 기획전 기본(discount)과 묶음 덮어쓰기(sections.*.discount)가 같은 모양
        $amountMax = (float) config('sirsoft-ecommerce.limits.amount_max', 999999999);
        foreach (['discount', 'sections.*.discount'] as $prefix) {
            $rules += [
                $prefix => ['nullable', 'array'],
                $prefix.'.override' => ['nullable', 'boolean'],
                $prefix.'.is_active' => ['nullable', 'boolean'],
                $prefix.'.rates' => ['nullable', 'array', 'max:20'],
                $prefix.'.rates.*.grade_id' => ['nullable', 'integer', Rule::exists(MemberGrade::class, 'id')],
                // 줄마다 율(rate, %)·1개당 정액(amount)을 섞는다. 최대 할인액은 줄마다 상한(비우면 무제한) — 정액 할인 추가
                $prefix.'.rates.*.discount_type' => ['nullable', 'string', Rule::in(['rate', 'fixed'])],
                $prefix.'.rates.*.rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
                $prefix.'.rates.*.amount' => ['nullable', 'numeric', 'min:0', 'max:'.$amountMax],
                $prefix.'.rates.*.max_discount_amount' => ['nullable', 'numeric', 'min:0', 'max:'.$amountMax],
                $prefix.'.period_mode' => ['nullable', 'string', Rule::in(['follow', 'custom'])],
                $prefix.'.starts_at' => ['nullable', 'date', 'required_if:'.$prefix.'.period_mode,custom'],
                $prefix.'.ends_at' => ['nullable', 'date', 'required_if:'.$prefix.'.period_mode,custom', 'after:'.$prefix.'.starts_at'],
                $prefix.'.exclusive' => ['nullable', 'boolean'],
                $prefix.'.coupon_blocked' => ['nullable', 'boolean'],
                $prefix.'.rounding' => ['nullable', 'array'],
                // 끝자리는 통화별 {통화: {unit, method}} (D35 — 엔진이 기준통화 항목을 읽는다)
                $prefix.'.rounding.*.unit' => ['nullable', 'string', 'max:10'],
                $prefix.'.rounding.*.method' => ['nullable', 'string', Rule::in(['floor', 'round', 'ceil'])],
            ];
            // 공통 조건 — ID 존재·범위·형식
            $rules += DiscountConditionRules::rules($prefix.'.conditions');
        }

        // 훅 이름은 조립하지 않고 통째로 적는다 — 공개 훅 목록이 이름을 그대로 찾는다
        if ($this->currentExhibitionId() === null) {
            return HookManager::applyFilters('sirsoft-ecommerce.exhibition.store_validation_rules', $rules, $this);
        }

        return HookManager::applyFilters('sirsoft-ecommerce.exhibition.update_validation_rules', $rules, $this);
    }

    /**
     * 규칙 하나로 적기 어려운 구성 검증(위치·종류별 한도·묶음 안 중복·크기·이미지·종류 변경)을 더합니다.
     *
     * @param  Validator  $validator  검증기
     * @return void 반환값 없음
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $sections = $this->input('sections');
            if (! is_array($sections)) {
                return;
            }

            $tabKeys = array_map(fn ($t) => (string) ($t['key'] ?? ''), is_array($this->input('tabs')) ? $this->input('tabs') : []);
            $typeCounts = [];
            $links = 0;
            $existing = $this->existingSectionTypes();
            $compiler = app(ExhibitionContentCompiler::class);

            foreach (array_values($sections) as $i => $section) {
                if (! is_array($section)) {
                    continue;
                }
                $type = ExhibitionSectionType::tryFrom((string) ($section['type'] ?? ''));
                if ($type === null) {
                    continue;
                }
                $typeCounts[$type->value] = ($typeCounts[$type->value] ?? 0) + 1;
                $key = (string) ($section['key'] ?? '');

                // 위치 — 없는 탭을 가리키면 422 (탭이 없는데 탭 위치인 구역 포함)
                $tabKey = $section['tab_key'] ?? null;
                if ($tabKey !== null && $tabKey !== '' && ! in_array((string) $tabKey, $tabKeys, true)) {
                    $validator->errors()->add("sections.$i.tab_key", __('sirsoft-ecommerce::validation.exhibition.tab_key_unknown'));
                }

                // 종류 변경 금지 — 기존 구역(열쇠 = ID)의 종류는 바꿀 수 없다
                if (ctype_digit($key) && isset($existing[(int) $key]) && $existing[(int) $key] !== $type->value) {
                    $validator->errors()->add("sections.$i.type", __('sirsoft-ecommerce::validation.exhibition.type_immutable'));
                }

                if ($type === ExhibitionSectionType::PRODUCTS) {
                    $ids = array_map('intval', (array) ($section['product_ids'] ?? []));
                    $links += count($ids);
                    if (count($ids) !== count(array_unique($ids))) {
                        $validator->errors()->add("sections.$i.product_ids", __('sirsoft-ecommerce::validation.exhibition.duplicate_product'));
                    }
                }

                if ($type === ExhibitionSectionType::COUPONS) {
                    $ids = array_map('intval', (array) ($section['coupon_ids'] ?? []));
                    if (count($ids) !== count(array_unique($ids))) {
                        $validator->errors()->add("sections.$i.coupon_ids", __('sirsoft-ecommerce::validation.exhibition.duplicate_coupon'));
                    }
                }

                if ($type === ExhibitionSectionType::CONTENT) {
                    foreach ((array) ($section['content'] ?? []) as $locale => $html) {
                        if (! is_string($html)) {
                            continue;
                        }
                        if (strlen($html) > ExhibitionContentCompiler::MAX_HTML_BYTES) {
                            $validator->errors()->add("sections.$i.content.$locale", __('sirsoft-ecommerce::validation.exhibition.content_too_large', ['max' => 200]));
                        } elseif ($compiler->styleBytes($html) > ExhibitionContentCompiler::MAX_CSS_BYTES) {
                            $validator->errors()->add("sections.$i.content.$locale", __('sirsoft-ecommerce::validation.exhibition.style_too_large', ['max' => 50]));
                        }
                    }
                }

                if ($type === ExhibitionSectionType::IMAGE && ! $this->hasPcImage($key)) {
                    $validator->errors()->add("sections.$i.image_pc", __('sirsoft-ecommerce::validation.exhibition.image_pc_required'));
                }
            }

            foreach (ExhibitionSectionType::cases() as $type) {
                if (($typeCounts[$type->value] ?? 0) > $type->limit()) {
                    $validator->errors()->add('sections', __('sirsoft-ecommerce::validation.exhibition.type_limit', [
                        'type' => $type->label(),
                        'max' => $type->limit(),
                    ]));
                }
            }

            if ($links > self::MAX_PRODUCT_LINKS) {
                $validator->errors()->add('sections', __('sirsoft-ecommerce::validation.exhibition.product_links_limit', ['max' => self::MAX_PRODUCT_LINKS]));
            }
        });
    }

    /**
     * 서비스에 넘길 값 — 기간을 사이트 시간대에서 UTC 로 바꾼다.
     *
     * @return array<string, mixed> 저장 값
     */
    public function toServiceData(): array
    {
        $data = $this->validated();
        unset($data['zero_price_check']);
        foreach (['starts_at', 'ends_at'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = $data[$key] === null ? null : TimezoneHelper::fromSiteDateTime((string) $data[$key]);
            }
        }

        return $data;
    }

    /**
     * 검증 메시지를 반환합니다.
     *
     * @return array<string, string> 메시지
     */
    public function messages(): array
    {
        return [
            'slug.regex' => __('sirsoft-ecommerce::validation.exhibition.slug_format'),
            'slug.unique' => __('sirsoft-ecommerce::validation.exhibition.slug_taken'),
            'ends_at.after' => __('sirsoft-ecommerce::validation.exhibition.ends_after_starts'),
            'discount.starts_at.required_if' => __('sirsoft-ecommerce::validation.exhibition.discount_starts_required'),
            'discount.ends_at.required_if' => __('sirsoft-ecommerce::validation.exhibition.discount_ends_required'),
            'sections.*.discount.starts_at.required_if' => __('sirsoft-ecommerce::validation.exhibition.discount_starts_required'),
            'sections.*.discount.ends_at.required_if' => __('sirsoft-ecommerce::validation.exhibition.discount_ends_required'),
            'tabs.max' => __('sirsoft-ecommerce::validation.exhibition.tabs_max', ['max' => self::MAX_TABS]),
            'sections.max' => __('sirsoft-ecommerce::validation.exhibition.sections_max', ['max' => self::MAX_SECTIONS]),
            'sections.*.product_ids.max' => __('sirsoft-ecommerce::validation.exhibition.products_per_section_max', ['max' => self::MAX_PRODUCTS_PER_SECTION]),
            'sections.*.coupon_ids.max' => __('sirsoft-ecommerce::validation.exhibition.coupons_per_section_max', ['max' => self::MAX_COUPONS_PER_SECTION]),
            'sections.*.coupon_ids.*.exists' => __('sirsoft-ecommerce::validation.exhibition.coupon_not_download'),
            'sections.*.initial_count.max' => __('sirsoft-ecommerce::validation.exhibition.initial_count_range'),
            'sections.*.initial_count.min' => __('sirsoft-ecommerce::validation.exhibition.initial_count_range'),
        ];
    }

    /**
     * 검증 속성 이름을 반환합니다.
     *
     * @return array<string, string> 속성 이름
     */
    public function attributes(): array
    {
        $a = fn (string $key) => __('sirsoft-ecommerce::validation.exhibition.attributes.'.$key);

        return [
            'zero_price_check' => __('sirsoft-ecommerce::validation.attributes.zero_price_check'),
            'exhibition_category_id' => $a('category'),
            'is_visible' => $a('is_visible'),
            'image_temp_key' => $a('image_temp_key'),
            'content_media_temp_key' => __('sirsoft-ecommerce::validation.attributes.content_media_temp_key'),
            'tabs' => $a('tabs'),
            'tabs.*.key' => $a('tab_key'),
            'sections' => $a('sections'),
            'sections.*.key' => $a('section_key'),
            'sections.*.tab_key' => $a('section_position'),
            'sections.*.type' => $a('section_type'),
            'sections.*.content' => $a('section_content'),
            'sections.*.content.*' => $a('section_content'),
            'sections.*.initial_count' => $a('initial_count'),
            'sections.*.product_ids' => $a('section_products'),
            'sections.*.product_ids.*' => $a('section_products'),
            'sections.*.coupon_ids' => $a('section_coupons'),
            'sections.*.coupon_ids.*' => $a('section_coupons'),
            'sections.*.link_new_window' => $a('link_new_window'),
            'slug' => __('sirsoft-ecommerce::validation.exhibition.attributes.slug'),
            'title' => __('sirsoft-ecommerce::validation.exhibition.attributes.title'),
            'subtitle' => __('sirsoft-ecommerce::validation.exhibition.attributes.subtitle'),
            'starts_at' => __('sirsoft-ecommerce::validation.exhibition.attributes.starts_at'),
            'ends_at' => __('sirsoft-ecommerce::validation.exhibition.attributes.ends_at'),
            'after_end' => __('sirsoft-ecommerce::validation.exhibition.attributes.after_end'),
            'tabs.*.name' => __('sirsoft-ecommerce::validation.exhibition.attributes.tab_name'),
            'sections.*.title' => __('sirsoft-ecommerce::validation.exhibition.attributes.section_title'),
            'sections.*.link_url' => __('sirsoft-ecommerce::validation.exhibition.attributes.link_url'),
        ]
            + $this->discountRateAttributes($a)
            + DiscountConditionRules::attributes('discount.conditions')
            + DiscountConditionRules::attributes('sections.*.discount.conditions');
    }

    /**
     * 기획전 할인 표(기본·묶음 덮어쓰기)의 필드 이름을 반환합니다.
     *
     * @param  \Closure(string): string  $a  필드 이름 번역기
     * @return array<string, string> 필드 경로 → 이름
     */
    private function discountRateAttributes(\Closure $a): array
    {
        $attributes = [];
        foreach (['discount', 'sections.*.discount'] as $prefix) {
            $attributes += [
                $prefix.'.rates' => $a('discount_rates'),
                $prefix.'.rates.*.grade_id' => $a('discount_grade'),
                $prefix.'.rates.*.discount_type' => $a('discount_type'),
                $prefix.'.rates.*.rate' => $a('discount_rate'),
                $prefix.'.rates.*.amount' => $a('discount_amount'),
                $prefix.'.rates.*.max_discount_amount' => $a('max_discount_amount'),
            ];
        }

        return $attributes;
    }

    /**
     * 수정 중인 기획전 ID (등록이면 null).
     *
     * @return int|null 기획전 ID
     */
    protected function currentExhibitionId(): ?int
    {
        $route = $this->route('exhibition');

        return $route instanceof Exhibition ? (int) $route->id : (is_numeric($route) ? (int) $route : null);
    }

    /**
     * 이 기획전의 기존 구역 종류 맵 (등록이면 빈 배열).
     *
     * @return array<int, string> 구역 ID => 종류
     */
    private function existingSectionTypes(): array
    {
        $id = $this->currentExhibitionId();

        return $id === null ? [] : app(ExhibitionSectionRepositoryInterface::class)->sectionTypes($id);
    }

    /**
     * 이미지 구역에 PC 이미지가 올라가 있는지 확인합니다.
     *
     * @param  string  $key  구역 열쇠 (기존 구역은 ID)
     * @return bool 있으면 true
     */
    private function hasPcImage(string $key): bool
    {
        $tempKey = $this->input('image_temp_key');

        return app(ExhibitionImageRepositoryInterface::class)->hasSectionPcImage(
            $this->currentExhibitionId(),
            is_string($tempKey) ? $tempKey : null,
            $key
        );
    }
}
