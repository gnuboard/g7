<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Concerns;

use App\Extension\HookManager;
use Modules\Sirsoft\Ecommerce\Fields\OrderContactFields;
use Modules\Sirsoft\Ecommerce\Models\Order;

/**
 * 주문 뒤에 주문서 추가 항목을 고치는 요청의 검증 (관리자, 주문한 회원, 비회원이 같은 규칙을 쓴다).
 *
 * 규칙은 주문서의 추가 항목 규칙과 같다. 주문자 이름, 배송지 같은 기본 항목은 이 요청이 받지 않는다.
 */
trait ValidatesOrderExtraFields
{
    /**
     * 고칠 주문을 반환합니다.
     *
     * @return Order|null 주문 (찾을 수 없으면 null — 404 는 컨트롤러가 낸다)
     */
    abstract public function targetOrder(): ?Order;

    /**
     * 사용자가 이 요청을 수행할 권한이 있는지 확인합니다 (권한과 주문 소유는 미들웨어와 컨트롤러가 본다).
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 요청에 적용할 검증 규칙을 반환합니다.
     *
     * @return array<string, mixed> 검증 규칙
     */
    public function rules(): array
    {
        $order = $this->targetOrder();
        $rules = $order === null ? [] : app(OrderContactFields::class)->editRules($order);

        // 확장이 이 요청의 검증 규칙을 더하거나 바꿀 수 있는 자리
        $filtered = HookManager::applyFilters('sirsoft-ecommerce.order.extra_fields_validation_rules', $rules, $this);

        return is_array($filtered) ? $filtered : $rules;
    }

    /**
     * 검증 오류 문구에 쓸 항목 이름을 반환합니다.
     *
     * @return array<string, string> 요청 속성 경로 => 항목 이름
     */
    public function attributes(): array
    {
        return app(OrderContactFields::class)->attributes($this->targetOrder()?->user);
    }

    /**
     * 운영자가 항목에 적은 형식 오류 문구를 반환합니다.
     *
     * @return array<string, string> `{속성 경로}.regex` => 문구
     */
    public function messages(): array
    {
        return app(OrderContactFields::class)->messages($this->targetOrder()?->user);
    }

    /**
     * 검증을 통과한 추가 항목 값을 반환합니다.
     *
     * @return array<string, mixed> 항목 키 => 값
     */
    public function extraFields(): array
    {
        return (array) ($this->validated()[OrderContactFields::BUNDLE] ?? []);
    }
}
