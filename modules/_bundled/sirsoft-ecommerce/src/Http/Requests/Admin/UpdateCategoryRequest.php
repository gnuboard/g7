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
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CategoryRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Rules\NotCircularCategoryParent;
use Modules\Sirsoft\Ecommerce\Support\CategoryManagerScope;

/**
 * 카테고리 수정 요청
 */
class UpdateCategoryRequest extends FormRequest
{
    use ValidatesTempKey;

    /** 라우트 분류를 읽었는지 */
    private bool $routeCategoryLoaded = false;

    /** 라우트 분류(담당 회원 포함) */
    private ?Category $routeCategory = null;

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
        $categoryId = $this->route('category'); // 라우트 파라미터에서 ID 추출

        $rules = [
            'name' => ['required', 'array', new LocaleRequiredTranslatable(maxLength: 100)],
            'description' => ['nullable', 'array', new TranslatableField],
            'parent_id' => [
                'nullable',
                Rule::exists(Category::class, 'id'),
                new NotCircularCategoryParent($categoryId !== null ? (int) $categoryId : null),
            ],
            'slug' => [
                'required',
                'string',
                'max:200',
                'regex:/^[a-z][a-z0-9-]*$/', // 영문 소문자로 시작, 영문/숫자/하이픈만 허용
                Rule::unique(Category::class, 'slug')->ignore($categoryId),
            ],
            'is_active' => 'boolean',
            // 이 분류 상품의 판매자 주문 알림 수신 주소(상품에 주소가 없을 때)와 새 상품 옵션의 기본 재고
            'seller_email' => ['nullable', 'email:rfc,filter', 'max:255'], // filter: 발송(SellerOrderNotifier)이 걸러 내는 형식(한글 주소 등)은 저장 때 막는다
            'default_stock_quantity' => ['nullable', 'integer', 'min:0', 'max:'.Category::DEFAULT_STOCK_MAX],
            // 담당 회원(회원 UUID) — 데이터 범위를 넓히므로 상품 수정 권한을 「전체」 범위로 가진 관리자만 바꾼다. 보내지 않으면 그대로 둔다
            'manager_uuids' => ['sometimes', 'array', 'max:50', function (string $attribute, mixed $value, \Closure $fail): void {
                // 폼은 보기 응답을 통째로 되보내므로, 바꾸지 않은 목록은 범위가 좁은 관리자에게도 통과시킨다
                if (! CategoryManagerScope::canAssign($this->user()) && CategoryManagerScope::changes(is_array($value) ? $value : [], $this->routeCategory()?->managers->pluck('uuid')->all() ?? [])) {
                    $fail(__('sirsoft-ecommerce::validation.category.managers_forbidden'));
                }
            }],
            'manager_uuids.*' => ['uuid', 'distinct', Rule::exists(User::class, 'uuid')],
            'meta_title' => 'nullable|string|max:200',
            'meta_description' => 'nullable|string',
            'temp_key' => $this->tempKeyRules(),
        ];

        // 분류 추가 항목(상점 전체 한 벌) — 운영자가 만든 항목이 없으면 규칙도 없다
        $rules += app(CategoryFields::class)->rules($this->user(), $this->routeCategory());

        // 훅을 통한 동적 규칙 확장
        return HookManager::applyFilters('sirsoft-ecommerce.category.update_validation_rules', $rules, $this);
    }

    /**
     * 수정 대상 분류(담당 회원 포함)를 한 번만 읽는다.
     *
     * 담당 회원 비교와 추가 항목 규칙이 같은 행을 쓴다. 없는 분류면 null 이고 라우트가 따로 404 를 낸다.
     *
     * @return Category|null 라우트의 분류
     */
    private function routeCategory(): ?Category
    {
        if (! $this->routeCategoryLoaded) {
            $this->routeCategory = app(CategoryRepositoryInterface::class)->findById((int) $this->route('category'), ['managers']);
            $this->routeCategoryLoaded = true;
        }

        return $this->routeCategory;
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
