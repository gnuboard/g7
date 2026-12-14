<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Public;

use App\Extension\HookManager;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 사용자 기획전 상세 요청 — `tab` 은 고른 탭 ID(없거나 이 기획전의 탭이 아니면 첫 탭), `locale` 은 스타일 파일 로케일
 */
class PublicExhibitionShowRequest extends FormRequest
{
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
     * 검증 규칙을 반환합니다.
     *
     * @return array<string, mixed> 검증 규칙
     */
    public function rules(): array
    {
        $rules = [
            'tab' => ['nullable', 'integer', 'min:1'],
            'locale' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z_-]+$/'],
            'v' => ['nullable', 'integer', 'min:0'],
        ];

        return HookManager::applyFilters('sirsoft-ecommerce.exhibition.public_show_validation_rules', $rules, $this);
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
            'tab' => $a('tab'),
            'locale' => $a('locale'),
            'v' => $a('style_version'),
        ];
    }
}
