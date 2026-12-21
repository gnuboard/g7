<?php

namespace Tests\Unit\Support\ApiDoc;

use App\Support\ApiDoc\FormRequestIntrospector;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 분기마다 다른 규칙을 돌려주는 FormRequest 의 파라미터 타입 추론 회귀 시험.
 */
class FormRequestIntrospectorBranchTest extends TestCase
{
    /**
     * 정적 호출이 고른 분기에서 금지(`prohibited`)인 키는 다른 분기의 규칙으로 타입·허용값을 적는다.
     *
     * 클레임 금액 수정은 환불신청서일 때만 `refund_amount` 를 `numeric|min:0` 으로 받고 다른 클레임에서는 금지한다. 문서
     * 생성기가 요청 없이 규칙을 읽으면 금지 분기가 걸려 타입이 `string`, 허용값이 빈칸으로 나왔다.
     *
     * @scenario stage=param_introspection
     *
     * @effects param_type_from_other_rule_branch
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function 이번_분기에서_금지된_키는_다른_분기의_규칙으로_타입을_적는다(): void
    {
        $result = (new FormRequestIntrospector)->introspect(BranchRuleController::class, 'update');
        $params = collect($result['params'])->keyBy('name');

        $this->assertSame('number', $params['refund_amount']['type']);
        $this->assertTrue($params['refund_amount']['type_known']);
        $this->assertSame('min 0', $params['refund_amount']['allowed']);
        $this->assertFalse($params['refund_amount']['required']);
        $this->assertSame('string', $params['refund_method']['type']);
        $this->assertSame('number', $params['claim_shipping_fee']['type'], '이번 분기의 규칙은 그대로');
        // 어느 분기에서도 타입이 없는 금지 키는 모름(`type_known` false)으로 둔다.
        $this->assertFalse($params['legacy']['type_known']);
    }
}

/**
 * 분기 규칙 FormRequest 픽스처 (요청 없이 부르면 두 번째 분기).
 */
class BranchRuleRequest extends FormRequest
{
    /**
     * 검증 규칙.
     *
     * @return array<string, mixed> 규칙
     */
    public function rules(): array
    {
        if ($this->input('type') === 'refund') {
            return [
                'refund_amount' => ['nullable', 'numeric', 'min:0'],
                'refund_method' => 'nullable|string|max:20',
                'claim_shipping_fee' => ['prohibited'],
                'legacy' => ['prohibited'],
            ];
        }

        return [
            'claim_shipping_fee' => ['nullable', 'numeric', 'min:0'],
            'refund_amount' => ['prohibited'],
            'refund_method' => ['prohibited'],
            'legacy' => ['prohibited'],
            // 문자열로 바꿀 수 없는 규칙 객체가 섞여도 분석이 멈추지 않아야 한다.
            'lines.*' => Rule::forEach(static fn (): array => ['integer']),
        ];
    }
}

/**
 * 분기 규칙 컨트롤러 픽스처.
 */
class BranchRuleController
{
    /**
     * 수정.
     *
     * @param  BranchRuleRequest  $request  요청
     * @return void 반환값 없음
     */
    public function update(BranchRuleRequest $request): void {}
}
