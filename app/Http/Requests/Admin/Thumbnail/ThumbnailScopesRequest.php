<?php

namespace App\Http\Requests\Admin\Thumbnail;

use App\Extension\HookManager;
use App\Services\ThumbnailAdminService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 썸네일 원천의 범위 목록 조회 요청 (환경설정 「원천별 비우기」 범위 선택칸)
 *
 * 원천은 원본 제공자 키만 받는다. 범위 계약을 구현하지 않은 원천은 빈 목록이 나간다.
 */
class ThumbnailScopesRequest extends FormRequest
{
    /**
     * 권한 확인 — 라우트의 permission 미들웨어가 판정합니다.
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
            'source' => ['required', 'string', 'max:191', Rule::in(app(ThumbnailAdminService::class)->sourceKeys())],
            'q' => ['nullable', 'string', 'max:100'],
        ];

        return HookManager::applyFilters('core.thumbnail.scopes_validation_rules', $rules, $this);
    }

    /**
     * 검증 필드 라벨
     *
     * @return array<string, string> 필드 => 라벨
     */
    public function attributes(): array
    {
        return [
            'source' => __('thumbnail.attributes.source'),
            'q' => __('thumbnail.attributes.q'),
        ];
    }
}