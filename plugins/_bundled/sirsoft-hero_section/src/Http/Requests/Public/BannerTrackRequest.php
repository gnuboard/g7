<?php

namespace Plugins\Sirsoft\HeroSection\Http\Requests\Public;

use App\Extension\HookManager;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * 배너 노출·클릭 보고 요청
 *
 * 검증 실패도 응답은 204 다 — 보고에 4xx 를 주면 방문자 브라우저 콘솔에 빨간 오류가 뜬다(코어 수집 비콘과 같은 규약).
 */
class BannerTrackRequest extends FormRequest
{
    /** 한 요청에 받는 이벤트 수 상한 */
    public const MAX_EVENTS = 20;

    /**
     * 권한 확인 — 공개 경로라 인증을 요구하지 않습니다.
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 유효성 검사 규칙
     *
     * @return array<string, mixed> 검증 규칙
     */
    public function rules(): array
    {
        $rules = [
            'events' => ['required', 'array', 'min:1', 'max:'.self::MAX_EVENTS],
            'events.*.banner_id' => ['required', 'integer', 'min:1'],
            'events.*.type' => ['required', 'string', 'in:impression,click'],
        ];

        return HookManager::applyFilters('sirsoft-hero_section.banner.track_validation_rules', $rules, $this);
    }

    /**
     * 검증 필드 라벨
     *
     * @return array<string, string> 필드 => 라벨
     */
    public function attributes(): array
    {
        return [
            'events' => __('sirsoft-hero_section::validation.attributes.track_events'),
            'events.*.banner_id' => __('sirsoft-hero_section::validation.attributes.track_banner_id'),
            'events.*.type' => __('sirsoft-hero_section::validation.attributes.track_type'),
        ];
    }

    /**
     * 검증 실패를 본문 없는 204 로 끊습니다.
     *
     * @param  Validator  $validator  검증기
     * @return void 반환값 없음 (언제나 예외로 끊는다)
     *
     * @throws HttpResponseException 204 응답
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->noContent());
    }
}