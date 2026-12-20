<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

use App\Helpers\TimezoneHelper;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 기간이 겹치는 세일 상품 조회 요청 — 타임세일 폼의 상품 고르기 창이 「다른 세일과 기간 겹침」 배지를 그리려고 부른다.
 *
 * 기간은 폼과 같이 사이트 시간대(datetime-local)로 받는다.
 */
class TimeSaleOverlapRequest extends FormRequest
{
    /**
     * 권한 판정은 라우트 미들웨어(time-sales.read)가 한다.
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 검증 규칙
     *
     * @return array<string, mixed> 규칙
     */
    public function rules(): array
    {
        return [
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'except_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * 서비스에 넘길 기간(UTC)과 제외 ID.
     *
     * @return array{starts_at: string, ends_at: string, except_id: int|null} 값
     */
    public function toServiceData(): array
    {
        $data = $this->validated();

        return [
            'starts_at' => (string) TimezoneHelper::fromSiteDateTime((string) $data['starts_at']),
            'ends_at' => (string) TimezoneHelper::fromSiteDateTime((string) $data['ends_at']),
            'except_id' => isset($data['except_id']) ? (int) $data['except_id'] : null,
        ];
    }

    /**
     * 검증 오류 문구에 쓰는 필드 라벨을 반환합니다.
     *
     * @return array<string, string> 필드 키 => 라벨
     */
    public function attributes(): array
    {
        $a = fn (string $key) => __('sirsoft-ecommerce::validation.attributes.time_sale.'.$key);

        return [
            'starts_at' => $a('starts_at'),
            'ends_at' => $a('ends_at'),
            'except_id' => $a('except_id'),
        ];
    }
}
