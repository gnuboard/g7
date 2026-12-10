<?php

namespace App\Http\Requests\Admin\Thumbnail;

use App\Extension\HookManager;
use App\Services\ThumbnailAdminService;
use App\Thumbnails\ThumbnailStore;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 썸네일 비우기 요청
 *
 * `location` 은 공개·권한·둘 다, `preset` 을 주면 그 규격 파일만 지운다. 규격 이름은 현재 정의된 이름만 받는다
 * (꺼 둔 규격 포함 — 화면 선택지와 같은 목록). 정의에서 빠진 규격의 남은 파일은 정리 명령이 지운다.
 */
class ThumbnailPurgeRequest extends FormRequest
{
    /**
     * 권한 확인
     *
     * 권한 체크는 라우트의 permission 미들웨어에서 수행됩니다.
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
            'location' => [
                'required',
                'string',
                Rule::in([...ThumbnailAdminService::LOCATIONS, ThumbnailAdminService::LOCATION_ALL]),
            ],
            'preset' => [
                'nullable',
                'string',
                'max:100',
                Rule::in(app(ThumbnailAdminService::class)->presetNames()),
            ],
            // 직전 응답의 next_cursor — `{위치 순번 0·1}:{base64url}`. 경로 비교에만 쓰여 파일을 직접 가리키지 않는다
            'cursor' => [
                'nullable',
                'string',
                'max:2048',
                'regex:/^[01]:[A-Za-z0-9_-]*$/',
            ],
            // 원천별 비우기 — 원본 제공자 키 또는 「분류 안 됨」. 원천을 고르면 두 저장 위치를 모두 걷는다(location=all 만)
            'source' => [
                'nullable',
                'string',
                'max:191',
                Rule::in([...app(ThumbnailAdminService::class)->sourceKeys(), ThumbnailStore::UNCLASSIFIED_SOURCE]),
            ],
            // 범위 — 원천이 범위 계약(ScopedThumbnailSourceProvider)을 구현할 때만 받는다
            'scope' => ['nullable', 'string', 'max:191'],
        ];

        return HookManager::applyFilters('core.thumbnail.purge_validation_rules', $rules, $this);
    }

    /**
     * 원천·범위·위치의 짝을 검사합니다 — 범위는 범위를 나누는 원천일 때만, 원천은 두 위치 모두일 때만.
     *
     * @param  Validator  $validator  검증기
     * @return void 없음
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $source = $this->input('source');

            if (! is_string($source) || $source === '' || $validator->errors()->has('source')) {
                if ($this->filled('scope')) {
                    $validator->errors()->add('scope', __('validation.settings.thumbnail_scope_unsupported'));
                }

                return;
            }

            if ($this->input('location') !== ThumbnailAdminService::LOCATION_ALL) {
                $validator->errors()->add('location', __('validation.settings.thumbnail_source_location_all'));
            }

            if ($this->filled('scope') && ! app(ThumbnailAdminService::class)->isScopedSource($source)) {
                $validator->errors()->add('scope', __('validation.settings.thumbnail_scope_unsupported'));
            }
        });
    }

    /**
     * 검증 필드 라벨
     *
     * @return array<string, string> 필드 => 라벨
     */
    public function attributes(): array
    {
        return [
            'location' => __('thumbnail.attributes.location'),
            'preset' => __('thumbnail.attributes.preset'),
            'cursor' => __('thumbnail.attributes.cursor'),
            'source' => __('thumbnail.attributes.source'),
            'scope' => __('thumbnail.attributes.scope'),
        ];
    }
}
