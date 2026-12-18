<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

use App\Extension\HookManager;
use App\Models\User;
use App\Rules\LocaleRequiredTranslatable;
use App\Rules\TranslatableField;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Ecommerce\Fields\CategoryFields;
use Modules\Sirsoft\Ecommerce\Http\Requests\Concerns\ValidatesTempKey;
use Modules\Sirsoft\Ecommerce\Models\Category;
use Modules\Sirsoft\Ecommerce\Rules\NotCircularCategoryParent;
use Modules\Sirsoft\Ecommerce\Support\CategoryManagerScope;

/**
 * 카테고리 생성 요청
 */
class CreateCategoryRequest extends FormRequest
{
    use ValidatesTempKey;

    /**
     * 사용자가 이 요청을 수행할 권한이 있는지 확인
     *
     * 권한 체크는 라우트의 permission 미들웨어에서 수행됩니다.
     *
     * @return bool 권한 검증 결과 (항상 true)
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 검증 전 데이터 전처리
     *
     * 프론트엔드에서 문자열 "true"/"false"로 전송되는 boolean 값을 변환합니다.
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        $isActive = $this->input('is_active');

        if ($isActive === 'true' || $isActive === '1') {
            $this->merge(['is_active' => true]);
        } elseif ($isActive === 'false' || $isActive === '0') {
            $this->merge(['is_active' => false]);
        }
    }

    /**
     * 요청에 적용할 검증 규칙
     *
     * @return array<string, mixed> 필드별 검증 규칙
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'array', new LocaleRequiredTranslatable(maxLength: 100)],
            'description' => ['nullable', 'array', new TranslatableField],
            // 생성 시에는 자기 자신이 아직 없어 순환이 불가하나, 수정 요청과 규칙 구성을
            // 동일하게 유지해 두 엔드포인트의 검증 강도가 갈라지는 것을 막는다.
            'parent_id' => ['nullable', Rule::exists(Category::class, 'id'), new NotCircularCategoryParent],
            'slug' => [
                'required',
                'string',
                'max:200',
                Rule::unique(Category::class, 'slug'),
                'regex:/^[a-z][a-z0-9-]*$/', // 영문 소문자로 시작, 영문/숫자/하이픈만 허용
            ],
            'is_active' => 'boolean',
            // 이 분류 상품의 판매자 주문 알림 수신 주소(상품에 주소가 없을 때)와 새 상품 옵션의 기본 재고
            'seller_email' => ['nullable', 'email:rfc,filter', 'max:255'], // filter: 발송(SellerOrderNotifier)이 걸러 내는 형식(한글 주소 등)은 저장 때 막는다
            'default_stock_quantity' => ['nullable', 'integer', 'min:0', 'max:'.Category::DEFAULT_STOCK_MAX],
            // 담당 회원(회원 UUID) — 데이터 범위를 넓히므로 상품 수정 권한을 「전체」 범위로 가진 관리자만 바꾼다. 보내지 않으면 그대로 둔다
            'manager_uuids' => ['sometimes', 'array', 'max:50', function (string $attribute, mixed $value, \Closure $fail): void {
                // 폼은 보기 응답을 통째로 되보내므로, 바꾸지 않은 목록은 범위가 좁은 관리자에게도 통과시킨다
                if (! CategoryManagerScope::canAssign($this->user()) && CategoryManagerScope::changes(is_array($value) ? $value : [], [])) {
                    $fail(__('sirsoft-ecommerce::validation.category.managers_forbidden'));
                }
            }],
            'manager_uuids.*' => ['uuid', 'distinct', Rule::exists(User::class, 'uuid')],
            'meta_title' => 'nullable|string|max:200',
            'meta_description' => 'nullable|string',
            'temp_key' => $this->tempKeyRules(), // FileUploader temp_key (UUID — 저장 경로에 들어간다)
        ];

        // 분류 추가 항목(상점 전체 한 벌) — 운영자가 만든 항목이 없으면 규칙도 없다
        $rules += app(CategoryFields::class)->rules($this->user(), null);

        // 훅을 통한 동적 규칙 확장
        return HookManager::applyFilters('sirsoft-ecommerce.category.create_validation_rules', $rules, $this);
    }

    /**
     * 검증 오류 메시지 커스터마이징
     *
     * @return array<string, string> 규칙별 다국어 에러 메시지
     */
    public function messages(): array
    {
        return [
            'name.required' => __('sirsoft-ecommerce::validation.category.name_required'),
            'slug.required' => __('sirsoft-ecommerce::validation.category.slug_required'),
            'slug.unique' => __('sirsoft-ecommerce::validation.category.slug_unique'),
            'slug.regex' => __('sirsoft-ecommerce::validation.category.slug_format'),
            'parent_id.exists' => __('sirsoft-ecommerce::validation.category.parent_not_found'),
        ];
    }

    /**
     * 검증 오류 문구에 쓰는 필드 표시 이름
     *
     * 다국어 칸의 현재 언어 값을 비우면 「카테고리명의 한국어(ko) 값은 필수입니다.」처럼 칸 이름을 싣는다.
     *
     * @return array<string, string> 필드 키 → 표시 이름
     */
    public function attributes(): array
    {
        return [
            'name' => __('sirsoft-ecommerce::validation.attributes.category_name'),
            'seller_email' => __('sirsoft-ecommerce::validation.attributes.category_seller_email'),
            'default_stock_quantity' => __('sirsoft-ecommerce::validation.attributes.category_default_stock_quantity'),
            'manager_uuids' => __('sirsoft-ecommerce::validation.attributes.category_manager_uuids'),
        ] + app(CategoryFields::class)->attributes($this->user());
    }
}
