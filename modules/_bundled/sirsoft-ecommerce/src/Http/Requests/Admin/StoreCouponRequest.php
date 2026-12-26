<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

use App\Extension\HookManager;
use App\Helpers\TimezoneHelper;
use App\Rules\LocaleRequiredTranslatable;
use App\Rules\TranslatableField;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\Sirsoft\Ecommerce\Enums\CouponDiscountType;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueCondition;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueMethod;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueStatus;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\Concerns\ValidatesCouponIssueRules;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\Concerns\ValidatesCouponTargetScope;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\Concerns\ValidatesCouponValidityPair;
use Modules\Sirsoft\Ecommerce\Http\Requests\Concerns\NormalizesUnlimitedDiscountCap;
use Modules\Sirsoft\Ecommerce\Models\Category;
use Modules\Sirsoft\Ecommerce\Models\Product;

/**
 * 쿠폰 생성 요청
 */
class StoreCouponRequest extends FormRequest
{
    use NormalizesUnlimitedDiscountCap;
    use ValidatesCouponIssueRules;
    use ValidatesCouponTargetScope;
    use ValidatesCouponValidityPair;

    /**
     * 사용자가 이 요청을 수행할 권한이 있는지 확인
     *
     * @return bool 권한 미들웨어가 처리하므로 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 추가 검증을 등록합니다. (적용대상 미선택 차단 — A16①/A17①)
     *
     * @param  Validator  $validator  검증기 인스턴스
     * @return void 반환값 없음
     */
    public function withValidator(Validator $validator): void
    {
        $this->validateTargetScopeSelection($validator);
        $this->validateValidityPair($validator);
        $this->validateIssueRules($validator);
    }

    /**
     * 검증 전 입력값을 정규화합니다.
     *
     * nullable 숫자 필드(discount_max_amount/total_quantity)와 NOT NULL default 0 인
     * min_order_amount 의 빈 문자열 입력을 각각 null / 0 으로 변환해
     * decimal/integer cast 오류(빈 문자열 → 저장 500)를 차단합니다.
     *
     * @return void 반환값 없음
     */
    protected function prepareForValidation(): void
    {
        $merge = [];

        // nullable 숫자 → 빈 문자열이면 null
        foreach (['discount_max_amount', 'total_quantity'] as $field) {
            if ($this->input($field) === '') {
                $merge[$field] = null;
            }
        }

        // 최대 할인액 0 은 무제한 — 빈칸으로 저장한다
        $maxAmount = $this->input('discount_max_amount');
        if (is_numeric($maxAmount) && (float) $maxAmount === 0.0) {
            $merge['discount_max_amount'] = null;
        }
        // 공통 조건의 주문 1건·회원 월 최대 할인액도 같은 규칙이다
        if (is_array($this->input('conditions'))) {
            $merge['conditions'] = $this->withUnlimitedCaps($this->input('conditions'));
        }

        // min_order_amount 는 NOT NULL default 0 → 빈 문자열/ null 이면 0("최소금액 없음")
        if (in_array($this->input('min_order_amount'), ['', null], true)) {
            $merge['min_order_amount'] = 0;
        }

        // 라디오가 문자열 "true"/"false" 를 보낼 수 있어 boolean 으로 정규화합니다. (해석 불가값은 유지 → boolean 규칙이 422 처리)
        if ($this->has('is_combinable')) {
            $normalized = filter_var($this->input('is_combinable'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($normalized !== null) {
                $merge['is_combinable'] = $normalized;
            }
        }

        // 발급방법·조건·알림 규칙 정규화
        $merge = array_merge($merge, $this->normalizeIssueRuleInput(true));

        if ($merge) {
            $this->merge($merge);
        }
    }

    /**
     * 요청에 적용할 검증 규칙
     *
     * @return array 검증 규칙 배열
     */
    public function rules(): array
    {
        $rules = [
            // 다국어 필드
            'name' => ['required', 'array', new LocaleRequiredTranslatable(maxLength: 200)],
            'description' => ['nullable', 'array', new TranslatableField(maxLength: 1000)],

            // 기본 정보
            'target_type' => 'required|string|in:'.implode(',', CouponTargetType::values()),
            'discount_type' => 'required|string|in:'.implode(',', CouponDiscountType::values()),
            'discount_value' => $this->discountValueRules(),
            'discount_max_amount' => 'nullable|numeric|min:0',
            'min_order_amount' => 'nullable|numeric|min:0',

            // 발급 설정
            'issue_method' => 'required|string|in:'.implode(',', CouponIssueMethod::values()),
            'issue_condition' => 'required|string|in:'.implode(',', CouponIssueCondition::values()),
            'issue_status' => 'required|string|in:'.implode(',', CouponIssueStatus::values()),
            'total_quantity' => 'nullable|integer|min:1',
            'per_user_limit' => 'required|integer|min:0',

            // 유효기간
            'valid_type' => 'required|string|in:period,days_from_issue',
            // days_from_issue 쌍의 정합성은 ValidatesCouponValidityPair 가 Update 와 공통으로 판정한다.
            // 규칙 배열의 required_if 는 조건 필드가 요청에 없으면 발화하지 않아 부분 수정 경로에서
            // 우회로가 되므로, 두 요청이 같은 trait 를 쓰도록 정책을 한 곳으로 모았다.
            'valid_days' => 'nullable|integer|min:1',
            'valid_from' => 'nullable|required_if:valid_type,period|date',
            'valid_to' => 'nullable|required_if:valid_type,period|date|after_or_equal:valid_from',

            // 발급기간
            'issue_from' => 'nullable|date',
            'issue_to' => 'nullable|date|after_or_equal:issue_from',

            // 중복 사용 및 적용 범위
            'is_combinable' => 'boolean',
            'target_scope' => 'nullable|string|in:'.implode(',', CouponTargetScope::values()),

            // 적용 상품/카테고리
            'products' => 'nullable|array',
            'products.*.id' => ['required', 'integer', Rule::exists(Product::class, 'id')],
            'products.*.type' => 'required|string|in:include,exclude',

            'categories' => 'nullable|array',
            'categories.*.id' => ['required', 'integer', Rule::exists(Category::class, 'id')],
            'categories.*.type' => 'required|string|in:include,exclude',
        ];

        // 첫구매 발급 시점·발급 알림
        $rules = array_merge($rules, $this->issueRuleRules());

        // 훅을 통한 동적 규칙 확장
        return HookManager::applyFilters('sirsoft-ecommerce.coupon.create_validation_rules', $rules, $this);
    }

    /**
     * 할인값 검증 규칙을 반환합니다.
     *
     * @return array<int, mixed> 할인값 검증 규칙
     */
    protected function discountValueRules(): array
    {
        if ($this->input('discount_type') === CouponDiscountType::RATE->value) {
            return ['required', 'numeric', 'min:1', 'max:100'];
        }

        // 정액(fixed): 1원 이상 (0/음수 차단 — A14)
        return ['required', 'numeric', 'min:1'];
    }

    /**
     * 검증된 데이터에서 날짜 필드를 사이트 타임존 기준 UTC datetime으로 변환하여 반환합니다.
     *
     * 프론트엔드에서 Y-m-d 형식으로 전달된 날짜를 사이트 기본 타임존 기준으로 해석하여
     * 시작일은 00:00:00, 종료일은 23:59:59로 설정 후 UTC로 변환합니다.
     *
     * @param  string|null  $key  특정 키만 반환
     * @param  mixed  $default  기본값
     * @return mixed 타임존 변환된 검증 데이터
     */
    public function validated($key = null, $default = null): mixed
    {
        $data = parent::validated($key, $default);

        if ($key !== null) {
            return $data;
        }

        // 유효기간: 날짜만 입력 (date) → 시작일 00:00:00, 종료일 23:59:59
        foreach (['valid_from'] as $field) {
            if (! empty($data[$field])) {
                $data[$field] = TimezoneHelper::fromSiteDateStartOfDay($data[$field]);
            }
        }

        foreach (['valid_to'] as $field) {
            if (! empty($data[$field])) {
                $data[$field] = TimezoneHelper::fromSiteDateEndOfDay($data[$field]);
            }
        }

        // 발급기간: 날짜+시간 입력 (datetime-local) → 사이트 타임존 그대로 UTC 변환
        foreach (['issue_from', 'issue_to'] as $field) {
            if (! empty($data[$field])) {
                $data[$field] = TimezoneHelper::fromSiteDateTime($data[$field]);
            }
        }

        return $data;
    }

    /**
     * 검증 오류 메시지 커스터마이징
     *
     * @return array 필드별 오류 메시지 배열
     */
    public function messages(): array
    {
        // 정액/정률에 따라 discount_value.min 메시지를 분기 (A14 — 정액 음수에 정률 메시지 노출 회피)
        $isRate = $this->input('discount_type') === CouponDiscountType::RATE->value;

        return [
            'name.required' => __('sirsoft-ecommerce::validation.coupon.name_required'),
            'target_type.required' => __('sirsoft-ecommerce::validation.coupon.target_type_required'),
            'discount_type.required' => __('sirsoft-ecommerce::validation.coupon.discount_type_required'),
            'discount_value.required' => __('sirsoft-ecommerce::validation.coupon.discount_value_required'),
            'issue_method.required' => __('sirsoft-ecommerce::validation.coupon.issue_method_required'),
            'issue_condition.required' => __('sirsoft-ecommerce::validation.coupon.issue_condition_required'),
            'valid_type.required' => __('sirsoft-ecommerce::validation.coupon.valid_type_required'),
            'discount_value.min' => $isRate
                ? __('sirsoft-ecommerce::validation.coupon.discount_value_rate_min')
                : __('sirsoft-ecommerce::validation.coupon.discount_value_fixed_min'),
            'discount_value.max' => __('sirsoft-ecommerce::validation.coupon.discount_value_rate_max'),
            'valid_days.required_if' => __('sirsoft-ecommerce::validation.coupon.valid_days_required'),
            'valid_from.required_if' => __('sirsoft-ecommerce::validation.coupon.valid_from_required'),
            'valid_to.required_if' => __('sirsoft-ecommerce::validation.coupon.valid_to_required'),
            'valid_to.after_or_equal' => __('sirsoft-ecommerce::validation.coupon.valid_to_after_from'),
        ];
    }

    /**
     * 검증 오류 문구에 쓰는 필드 표시 이름
     *
     * 다국어 칸의 현재 언어 값을 비우면 「쿠폰명의 한국어(ko) 값은 필수입니다.」처럼 칸 이름을 싣는다.
     *
     * @return array<string, string> 필드 키 → 표시 이름
     */
    public function attributes(): array
    {
        return [
            'name' => __('sirsoft-ecommerce::validation.attributes.coupon_name'),
        ] + $this->issueRuleAttributes();
    }
}
