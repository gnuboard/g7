<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

use App\Extension\HookManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\Sirsoft\Ecommerce\Http\Requests\Concerns\NormalizesUnlimitedDiscountCap;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\MemberGradeRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Rules\DiscountConditionRules;
use Modules\Sirsoft\Ecommerce\Rules\MemberGradeBadgeIcon;

/**
 * 회원 등급 생성 요청
 *
 * 수정 요청(`UpdateMemberGradeRequest`)이 같은 규칙을 쓴다. 초대 전용이 아닌 비가입 등급은 조건이 1개 이상 켜져야 하고,
 * 초대 전용은 가입 등급이 될 수 없다(D16).
 */
class StoreMemberGradeRequest extends FormRequest
{
    use NormalizesUnlimitedDiscountCap;

    /** 조건 키 */
    public const CONDITION_KEYS = ['purchase_amount', 'order_count', 'membership_days', 'review_count', 'last_purchase_within_days'];

    /**
     * 권한은 라우트의 permission 미들웨어에서 확인한다.
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 고칠 등급 ID (생성은 null).
     *
     * @return int|null 등급 ID
     */
    protected function gradeId(): ?int
    {
        return null;
    }

    /**
     * 최대 할인액 0 을 빈칸(무제한)으로 바꿉니다.
     *
     * @return void 반환값 없음
     */
    protected function prepareForValidation(): void
    {
        if (is_array($this->input('discount_rules'))) {
            $this->merge(['discount_rules' => $this->withUnlimitedCaps($this->input('discount_rules'))]);
        }
    }

    /**
     * 요청에 적용할 검증 규칙
     *
     * @return array<string, mixed> 규칙
     */
    public function rules(): array
    {
        $table = (new MemberGrade)->getTable();
        $amountMax = (float) config('sirsoft-ecommerce.limits.amount_max', 999999999);

        $rules = [
            // 빈 이름은 name.ko 한 줄로만 알린다 — 여기도 required 면 같은 칸 오류가 두 줄 나온다
            'name' => ['array'],
            'name.ko' => ['required', 'string', 'max:50'],
            'name.*' => ['nullable', 'string', 'max:50'],
            'rank' => ['required', 'integer', 'min:1', 'max:1000', Rule::unique($table, 'rank')->ignore($this->gradeId())],
            'badge_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            // 배지 아이콘 — 코어 메뉴 아이콘 입력 부품(MenuIconField)이 만드는 {type, value, …} 꼴을 코어 규칙으로 검사한다(V14)
            'badge_icon_spec' => ['nullable', 'array', new MemberGradeBadgeIcon($this->gradeId())],
            'benefit_text' => ['nullable', 'array'],
            'benefit_text.*' => ['nullable', 'string', 'max:500'],
            'is_signup_default' => ['boolean'],
            'is_invite_only' => ['boolean'],
            'transition_mode' => ['required', Rule::in(['auto', 'approval'])],
            'condition_logic' => ['required', Rule::in(['and', 'or'])],
            'conditions' => ['nullable', 'array'],
            'earn_bonus_type' => ['required', Rule::in(['none', 'percent', 'fixed'])],
            'earn_bonus_value' => ['nullable', 'numeric', 'min:0', 'max:'.$amountMax],
            'shipping_benefit_type' => ['required', Rule::in(['none', 'free', 'threshold'])],
            'shipping_benefit_threshold' => ['nullable', 'required_if:shipping_benefit_type,threshold', 'numeric', 'min:0', 'max:'.$amountMax],
            'shipping_benefit_overseas' => ['boolean'],
            'periodic_mileage' => ['nullable', 'array'],
            'periodic_mileage.amount' => ['nullable', 'numeric', 'min:0', 'max:'.$amountMax],
            'periodic_mileage.cycle' => ['nullable', Rule::in(['monthly', 'yearly'])],
            'periodic_mileage.cycle_day' => ['nullable', 'integer', 'min:1', 'max:28'],
            'periodic_mileage.expiry_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'promotion_mileage' => ['nullable', 'numeric', 'min:0', 'max:'.$amountMax],
            // 0원 확인 — 켜서 보내면 할인으로 0원이 되는 상품이 있을 때 저장하지 않고 409 로 상품을 알린다
            'zero_price_check' => ['sometimes', 'boolean'],
            'discount_rules' => ['nullable', 'array', 'max:20'],
            'discount_rules.*.name' => ['required', 'array'],
            'discount_rules.*.name.ko' => ['required', 'string', 'max:100'],
            'discount_rules.*.discount_type' => ['required', Rule::in(['rate', 'fixed'])],
            'discount_rules.*.discount_value' => ['required', 'numeric', 'min:0', 'max:'.$amountMax],
            'discount_rules.*.max_discount_amount' => ['nullable', 'numeric', 'min:0', 'max:'.$amountMax],
            'discount_rules.*.exclusive' => ['boolean'],
            'discount_rules.*.rounding' => ['nullable', 'array'],
            'discount_rules.*.is_active' => ['boolean'],
            'discount_rules.*.sort_order' => ['nullable', 'integer', 'min:0'],
        ];

        foreach (self::CONDITION_KEYS as $key) {
            $rules["conditions.{$key}"] = ['nullable', 'array'];
            $rules["conditions.{$key}.enabled"] = ['boolean'];
            $rules["conditions.{$key}.min"] = ['nullable', 'numeric', 'min:0', 'max:'.$amountMax];
        }
        $rules['conditions.review_count.photo_only'] = ['boolean'];
        // 상시할인 규칙의 공통 조건 — ID 존재·범위·형식
        $rules += DiscountConditionRules::rules('discount_rules.*.conditions');
        $rules['conditions.last_purchase_within_days.days'] = ['nullable', 'integer', 'min:0', 'max:3650'];

        return HookManager::applyFilters('sirsoft-ecommerce.member_grade.list_validation_rules', $rules, $this);
    }

    /**
     * 조건 간 검증.
     *
     * @param  Validator  $validator  검증기
     * @return void 반환값 없음
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            // 수정 요청이 두 값 중 하나를 빼고 보내면 저장된 값으로 본다 — 빼면 지금 가입 등급이 초대 전용이 될 수 있다
            $stored = $this->gradeId() !== null ? app(MemberGradeRepositoryInterface::class)->find($this->gradeId()) : null;
            $inviteOnly = (bool) $this->input('is_invite_only', $stored?->is_invite_only ?? false);
            $signup = (bool) $this->input('is_signup_default', $stored?->is_signup_default ?? false);

            if ($inviteOnly && $signup) {
                $v->errors()->add('is_signup_default', __('sirsoft-ecommerce::validation.member_grade.invite_only_signup'));
            }

            // 상시할인 율(rate)은 100% 이하 (정액은 금액 상한만)
            foreach ((array) $this->input('discount_rules', []) as $i => $rule) {
                if (is_array($rule) && ($rule['discount_type'] ?? null) === 'rate'
                    && is_numeric($rule['discount_value'] ?? null) && (float) $rule['discount_value'] > 100) {
                    $v->errors()->add("discount_rules.{$i}.discount_value", __('sirsoft-ecommerce::validation.member_grade.discount_rule_rate_max'));
                }
            }

            if (! $inviteOnly && ! $signup) {
                $enabled = collect((array) $this->input('conditions', []))->filter(fn ($c) => is_array($c) && ! empty($c['enabled']))->count();
                if ($enabled === 0) {
                    $v->errors()->add('conditions', __('sirsoft-ecommerce::validation.member_grade.condition_required'));
                }
            }
        });
    }

    /**
     * 조건부 필수 안내 — 기본 문구는 고른 값의 내부 이름(limited·member …)을 그대로 보인다.
     *
     * @return array<string, string> 문구
     */
    public function messages(): array
    {
        return [
            'shipping_benefit_threshold.required_if' => __('sirsoft-ecommerce::validation.member_grade.shipping_threshold_required'),
        ];
    }

    /**
     * 속성 이름.
     *
     * @return array<string, string> 이름
     */
    public function attributes(): array
    {
        return [
            'zero_price_check' => __('sirsoft-ecommerce::validation.attributes.zero_price_check'),
            'name' => __('sirsoft-ecommerce::validation.attributes.member_grade.name'),
            'name.ko' => __('sirsoft-ecommerce::validation.attributes.member_grade.name'),
            'rank' => __('sirsoft-ecommerce::validation.attributes.member_grade.rank'),
            'badge_color' => __('sirsoft-ecommerce::validation.attributes.member_grade.badge_color'),
            'shipping_benefit_threshold' => __('sirsoft-ecommerce::validation.attributes.member_grade.shipping_benefit_threshold'),
            'name.*' => __('sirsoft-ecommerce::validation.attributes.member_grade.name_locale'),
            'badge_icon_spec' => __('sirsoft-ecommerce::validation.attributes.member_grade.badge_icon_spec'),
            'benefit_text' => __('sirsoft-ecommerce::validation.attributes.member_grade.benefit_text'),
            'benefit_text.*' => __('sirsoft-ecommerce::validation.attributes.member_grade.benefit_text'),
            'is_signup_default' => __('sirsoft-ecommerce::validation.attributes.member_grade.is_signup_default'),
            'is_invite_only' => __('sirsoft-ecommerce::validation.attributes.member_grade.is_invite_only'),
            'transition_mode' => __('sirsoft-ecommerce::validation.attributes.member_grade.transition_mode'),
            'condition_logic' => __('sirsoft-ecommerce::validation.attributes.member_grade.condition_logic'),
            'conditions' => __('sirsoft-ecommerce::validation.attributes.member_grade.conditions'),
            'earn_bonus_type' => __('sirsoft-ecommerce::validation.attributes.member_grade.earn_bonus_type'),
            'earn_bonus_value' => __('sirsoft-ecommerce::validation.attributes.member_grade.earn_bonus_value'),
            'shipping_benefit_type' => __('sirsoft-ecommerce::validation.attributes.member_grade.shipping_benefit_type'),
            'shipping_benefit_overseas' => __('sirsoft-ecommerce::validation.attributes.member_grade.shipping_benefit_overseas'),
            'periodic_mileage' => __('sirsoft-ecommerce::validation.attributes.member_grade.periodic_mileage'),
            'periodic_mileage.amount' => __('sirsoft-ecommerce::validation.attributes.member_grade.periodic_mileage_amount'),
            'periodic_mileage.cycle' => __('sirsoft-ecommerce::validation.attributes.member_grade.periodic_mileage_cycle'),
            'periodic_mileage.cycle_day' => __('sirsoft-ecommerce::validation.attributes.member_grade.periodic_mileage_cycle_day'),
            'periodic_mileage.expiry_days' => __('sirsoft-ecommerce::validation.attributes.member_grade.periodic_mileage_expiry_days'),
            'promotion_mileage' => __('sirsoft-ecommerce::validation.attributes.member_grade.promotion_mileage'),
            'discount_rules' => __('sirsoft-ecommerce::validation.attributes.member_grade.discount_rules'),
            'discount_rules.*.name' => __('sirsoft-ecommerce::validation.attributes.member_grade.discount_rule_name'),
            'discount_rules.*.name.ko' => __('sirsoft-ecommerce::validation.attributes.member_grade.discount_rule_name'),
            'discount_rules.*.discount_type' => __('sirsoft-ecommerce::validation.attributes.member_grade.discount_rule_type'),
            'discount_rules.*.discount_value' => __('sirsoft-ecommerce::validation.attributes.member_grade.discount_rule_value'),
            'discount_rules.*.max_discount_amount' => __('sirsoft-ecommerce::validation.attributes.member_grade.discount_rule_max_amount'),
            'discount_rules.*.conditions' => __('sirsoft-ecommerce::validation.attributes.member_grade.discount_rule_conditions'),
            'discount_rules.*.exclusive' => __('sirsoft-ecommerce::validation.attributes.member_grade.discount_rule_exclusive'),
            'discount_rules.*.rounding' => __('sirsoft-ecommerce::validation.attributes.member_grade.discount_rule_rounding'),
            'discount_rules.*.is_active' => __('sirsoft-ecommerce::validation.attributes.member_grade.discount_rule_is_active'),
            'discount_rules.*.sort_order' => __('sirsoft-ecommerce::validation.attributes.member_grade.discount_rule_sort_order'),
        ] + DiscountConditionRules::attributes('discount_rules.*.conditions');
    }
}
