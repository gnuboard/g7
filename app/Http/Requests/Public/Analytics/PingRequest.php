<?php

namespace App\Http\Requests\Public\Analytics;

use App\Analytics\TrackingRequestFactory;
use App\Extension\HookManager;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * 방문자 통계 살아 있음 신호 요청 검증
 *
 * 브라우저가 탭이 보이는 동안 1분마다 보내는 신호입니다. 방문자를 수집 비콘과 같은 키로 알아보려고
 * 수집 비콘이 싣는 식별 재료(해상도·언어·클라이언트 힌트)만 받습니다.
 *
 * 검증 실패도 응답은 204 입니다 — 신호에 4xx 를 주면 방문자 브라우저 콘솔에 빨간 오류가 뜹니다.
 * 신호는 방문자마다 1분에 한 번씩 오므로 실패 로그도 남기지 않습니다(진단 목록이 신호로 가득 찬다).
 */
class PingRequest extends FormRequest
{
    /**
     * 요청 권한을 확인합니다 — 공개 경로라 인증을 요구하지 않습니다.
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 화면 크기를 모른다는 해상도 표기(`0x0`)를 비웁니다 — 수집 비콘과 같은 규칙입니다.
     *
     * @return void 없음
     */
    protected function prepareForValidation(): void
    {
        if (TrackingRequestFactory::isUnknownResolution($this->input('res'))) {
            $this->merge(['res' => null]);
        }
    }

    /**
     * 검증 규칙을 반환합니다.
     *
     * @return array<string, mixed> 검증 규칙
     */
    public function rules(): array
    {
        $rules = [
            'url' => ['nullable', 'string', 'max:2048'],
            'res' => ['nullable', 'string', 'regex:/^\d{2,5}x\d{2,5}$/'],
            'lang' => ['nullable', 'string', 'max:16'],
            'locale' => ['nullable', 'string', 'max:10'],
            'ch' => ['nullable', 'array'],
            'wd' => ['nullable', 'boolean'],
        ];

        // 확장이 신호에 자기 필드를 얹을 수 있게 규칙을 훅으로 연다(수집 비콘과 같은 규약).
        return HookManager::applyFilters('core.analytics.ping_validation_rules', $rules, $this);
    }

    /**
     * 검증 실패를 본문 없는 204 로 끊습니다.
     *
     * @param  Validator  $validator  검증기
     * @return void 없음 (언제나 예외로 끊는다)
     *
     * @throws HttpResponseException 204 응답
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->noContent());
    }

    /**
     * 검증 항목명을 반환합니다.
     *
     * @return array<string, string> 필드 => 항목명
     */
    public function attributes(): array
    {
        return [
            'url' => __('analytics.attributes.url'),
            'res' => __('analytics.attributes.res'),
            'lang' => __('analytics.attributes.lang'),
            'locale' => __('analytics.attributes.locale'),
            'ch' => __('analytics.attributes.ch'),
            'wd' => __('analytics.attributes.wd'),
        ];
    }
}
