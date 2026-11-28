<?php

namespace App\Http\Requests\Admin\Thumbnail;

use App\Extension\HookManager;
use Illuminate\Contracts\Validation\Validator;

/**
 * 썸네일 비우기 예상 개수 조회 요청 (확인 모달)
 *
 * 비우기와 같은 범위 파라미터(위치·규격·원천·범위)를 받는다 — 규칙은 비우기 요청을 그대로 쓰고 커서만 받지 않는다.
 */
class ThumbnailEstimateRequest extends ThumbnailPurgeRequest
{
    /**
     * 유효성 검사 규칙 — 비우기 규칙에서 커서를 뺀 것.
     *
     * @return array<string, mixed> 검증 규칙
     */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['cursor']);

        return HookManager::applyFilters('core.thumbnail.estimate_validation_rules', $rules, $this);
    }

    /**
     * 원천·범위·위치의 짝 검사는 비우기와 같다.
     *
     * @param  Validator  $validator  검증기
     * @return void 없음
     */
    public function withValidator(Validator $validator): void
    {
        parent::withValidator($validator);
    }
}