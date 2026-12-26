<?php

namespace Modules\Sirsoft\Board\Http\Requests\Admin;

use App\Rules\TranslatableField;
use App\Support\ContentMedia\ContentMediaPolicyRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Board\Enums\NewSecretVisibility;
use Modules\Sirsoft\Board\Enums\ReplyDeletePolicy;
use Modules\Sirsoft\Board\Enums\SecretReplyVisibility;
use Modules\Sirsoft\Board\Http\Requests\Concerns\DefinesBoardOptionRules;
use Modules\Sirsoft\Board\Http\Requests\Concerns\NamesContentMediaPolicyFields;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ProvidesFallbackRuleMessages;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ReadsBoardLimits;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardGroup;

/**
 * 게시판 설정 일괄 적용 요청 검증
 *
 * 환경설정 기본값을 기존 게시판에 일괄 적용할 때 사용합니다.
 * 권한 체크는 라우트의 permission 미들웨어에서 수행됩니다.
 */
class BulkApplySettingsRequest extends FormRequest
{
    use DefinesBoardOptionRules;
    use NamesContentMediaPolicyFields;
    use ProvidesFallbackRuleMessages;
    use ReadsBoardLimits;

    /**
     * boards 테이블 컬럼에 매핑되는 일괄 적용 가능 필드 목록
     */
    private const BOARD_COLUMN_FIELDS = [
        'type',
        'per_page',
        'per_page_mobile',
        'order_by',
        'order_direction',
        'secret_mode',
        'use_comment',
        'use_reply',
        'max_reply_depth',
        'reply_delete_policy',
        'secret_reply_visibility',
        'new_secret_visibility',
        'use_rss',
        'rss_include_content',
        'rss_item_count',
        'rss_content_length',
        'max_comment_depth',
        'comment_order',
        'show_view_count',
        'use_report',
        'use_scrap',
        'use_reaction',
        'use_comment_reaction',
        'active_reaction_types',
        'min_title_length',
        'max_title_length',
        'min_content_length',
        'max_content_length',
        'min_comment_length',
        'max_comment_length',
        'use_file_upload',
        'max_file_size',
        'max_file_count',
        'allowed_extensions',
        'show_download_count',
        'use_file_description',
        'use_link',
        'link_count',
        'content_media_policy',
        'notify_admin_on_post',
        'notify_author',
        'new_display_hours',
        // 게시판 설정 소항목
        'comment_lock_modify_count',
        'comment_lock_delete_count',
        'reply_order',
        'use_list_view',
        'use_signature',
        'content_tail',
        'use_ip_view',
        'ip_view_mask_octets',
        'ip_view_targets',
        'use_search',
        'show_relocation_history',
        'allow_post_template_choice',
    ];

    /**
     * 권한 관련 일괄 적용 가능 필드
     *
     * default_board_permissions의 직접 하위 키 중 점(.)이 없는 키도 허용합니다.
     * 점이 포함된 키(admin.posts, posts.read 등)는 검증 규칙에서 별도 통과 처리됩니다.
     */
    private const PERMISSION_FIELDS = [
        'default_board_permissions',
        'manager',
    ];

    /**
     * 사용자가 이 요청을 수행할 권한이 있는지 확인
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
     * 대상(target)을 apply_all 과 맞춥니다 — target=all 이면 apply_all=true, 그 밖이면 false.
     *
     * @return void 반환값 없음
     */
    protected function prepareForValidation(): void
    {
        $target = $this->input('target');

        if (is_string($target) && in_array($target, ['all', 'boards', 'groups'], true)) {
            $this->merge(['apply_all' => $target === 'all']);
        }
    }

    /**
     * 요청에 적용할 검증 규칙
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $allowedFields = array_merge(self::BOARD_COLUMN_FIELDS, self::PERMISSION_FIELDS);

        return array_merge([
            'fields' => ['required', 'array', 'min:1'],
            'fields.*' => ['string', function (string $attribute, mixed $value, \Closure $fail) use ($allowedFields) {
                // 개별 권한 키(예: admin.manage, user.write)는 점(.)을 포함한 문자열로 허용
                if (str_contains($value, '.')) {
                    return;
                }
                if (! in_array($value, $allowedFields, true)) {
                    $fail(__('sirsoft-board::validation.fields_invalid', ['value' => $value]));
                }
            }],
            'apply_all' => ['required', 'boolean'],
            // 대상 고르기(1.3.3): all | boards | groups. 보내지 않으면 apply_all 로 판단한다(하위 호환)
            'target' => ['sometimes', 'string', Rule::in(['all', 'boards', 'groups'])],
            'board_ids' => ['exclude_if:target,groups', 'required_if:apply_all,false', 'array'],
            'board_ids.*' => ['integer', Rule::exists(Board::class, 'id')],
            'group_ids' => ['exclude_unless:target,groups', 'required', 'array', 'min:1'],
            'group_ids.*' => ['integer', 'distinct', Rule::exists(BoardGroup::class, 'id')],
            'override_values' => ['sometimes', 'array'],
        ], $this->overrideValueRules());
    }

    /**
     * override_values 의 컬럼별 범위 검증 규칙.
     *
     * override_values 는 boards 테이블 컬럼에 직접 기록되므로(BoardService::bulkApplySettings),
     * Store/Update 와 동일한 제한값(ReadsBoardLimits SSoT)을 강제해야 한다. 이 규칙이 없으면
     * 일괄 적용 경로만 범위 검증을 우회해 new_display_hours=99999 같은 값이 저장된다.
     * 각 키는 선택적(존재할 때만 검증)이며, 범위 밖 값은 422 로 거부된다.
     *
     * @return array<string, mixed> override_values.* 검증 규칙
     */
    private function overrideValueRules(): array
    {
        $limits = $this->boardLimits();

        return [
            'override_values.per_page' => ['nullable', 'integer', "min:{$limits['per_page_min']}", "max:{$limits['per_page_max']}"],
            'override_values.per_page_mobile' => ['nullable', 'integer', "min:{$limits['per_page_min']}", "max:{$limits['per_page_max']}"],
            'override_values.max_reply_depth' => ['nullable', 'integer', "min:{$limits['max_reply_depth_min']}", "max:{$limits['max_reply_depth_max']}"],
            'override_values.reply_delete_policy' => ['nullable', 'string', Rule::in(ReplyDeletePolicy::values())],
            'override_values.secret_reply_visibility' => ['nullable', 'string', Rule::in(SecretReplyVisibility::values())],
            'override_values.new_secret_visibility' => ['nullable', 'string', Rule::in(NewSecretVisibility::values())],
            'override_values.use_rss' => ['nullable', 'boolean'],
            'override_values.rss_include_content' => ['nullable', 'boolean'],
            'override_values.rss_item_count' => ['nullable', 'integer', 'min:1', 'max:100'],
            'override_values.rss_content_length' => ['nullable', 'integer', 'min:0', 'max:5000'],
            'override_values.max_comment_depth' => ['nullable', 'integer', "min:{$limits['max_comment_depth_min']}", "max:{$limits['max_comment_depth_max']}"],
            'override_values.min_title_length' => ['nullable', 'integer', "min:{$limits['min_title_length_min']}", "max:{$limits['min_title_length_max']}"],
            'override_values.max_title_length' => ['nullable', 'integer', "min:{$limits['max_title_length_min']}", "max:{$limits['max_title_length_max']}"],
            'override_values.min_content_length' => ['nullable', 'integer', "min:{$limits['min_content_length_min']}", "max:{$limits['min_content_length_max']}"],
            'override_values.max_content_length' => ['nullable', 'integer', "min:{$limits['max_content_length_min']}", "max:{$limits['max_content_length_max']}"],
            'override_values.min_comment_length' => ['nullable', 'integer', "min:{$limits['min_comment_length_min']}", "max:{$limits['min_comment_length_max']}"],
            'override_values.max_comment_length' => ['nullable', 'integer', "min:{$limits['max_comment_length_min']}", "max:{$limits['max_comment_length_max']}"],
            'override_values.max_file_size' => ['nullable', 'integer', "min:{$limits['max_file_size_min']}", "max:{$limits['max_file_size_max']}"],
            'override_values.max_file_count' => ['nullable', 'integer', "min:{$limits['max_file_count_min']}", "max:{$limits['max_file_count_max']}"],
            'override_values.new_display_hours' => ['nullable', 'integer', "min:{$limits['new_display_hours_min']}", "max:{$limits['new_display_hours_max']}"],
            'override_values.link_count' => ['nullable', 'integer', "min:{$limits['link_count_min']}", "max:{$limits['link_count_max']}"],
            'override_values.use_link' => ['nullable', 'boolean'],
            'override_values.show_download_count' => ['nullable', 'boolean'],
            'override_values.use_file_description' => ['nullable', 'boolean'],
            // 본문 미디어 정책 — 형식은 코어가 정한다
            ...ContentMediaPolicyRules::settingsRules('override_values.content_media_policy'),
            // 게시판 설정 소항목 — 게시판 등록·수정과 같은 트레이트의 규칙을 쓴다
            ...$this->boardOptionRules('override_values.', false),
            // 하단 내용은 다국어 배열 그대로 덮어쓴다
            // 게시판 폼(Store/UpdateBoardRequest)과 같은 로케일별 500자 제한 — 이 경로는 boards 컬럼에
            // 직접 기록하므로 제한이 없으면 일괄 적용만 긴 글·중첩 배열을 통과시킨다(2026-12-04 결정)
            'override_values.content_tail' => ['nullable', 'array', new TranslatableField(maxLength: 500)],
        ];
    }

    /**
     * 검증 속성명 다국어 처리
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = __('sirsoft-board::validation.attributes.bulk_apply');

        // 본문 미디어 정책 하위 칸 — 게시판 생성·수정 요청과 같은 이름
        return (is_array($attributes) ? $attributes : [])
            + $this->contentMediaPolicyAttributes('override_values.content_media_policy')
            // 새글 모음·RSS 설정 — 일괄 적용 라벨 묶음은 동적 조회라 정적 검사가 따라가지 못한다
            // 정적 검사가 읽는 고정 라벨 — 그룹 대상(1.3.3)과 재정의 값 묶음
            + [
                'override_values' => __('sirsoft-board::validation.attributes.bulk_apply.override_values'),
                'group_ids' => __('sirsoft-board::validation.attributes.bulk_apply.group_ids'),
                'group_ids.*' => __('sirsoft-board::validation.attributes.bulk_apply.group_ids.*'),
            ]
            + [
                'override_values.new_secret_visibility' => __('sirsoft-board::validation.new_rss_attributes.new_secret_visibility'),
                'override_values.use_rss' => __('sirsoft-board::validation.new_rss_attributes.use_rss'),
                'override_values.rss_include_content' => __('sirsoft-board::validation.new_rss_attributes.rss_include_content'),
                'override_values.rss_item_count' => __('sirsoft-board::validation.new_rss_attributes.rss_item_count'),
                'override_values.rss_content_length' => __('sirsoft-board::validation.new_rss_attributes.rss_content_length'),
            ]
            // 게시판 설정 소항목 — 같은 이유로 명시 참조
            + $this->boardOptionAttributes('override_values.');
    }

    /**
     * 검증 오류 메시지 다국어 처리
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        $messages = __('sirsoft-board::validation.bulk_apply');

        // 본문 미디어 정책 범위·확장자 문구 — 게시판 생성·수정 요청과 같은 코어 문구
        return (is_array($messages) ? $messages : [])
            + ContentMediaPolicyRules::messages('override_values.content_media_policy');
    }

    /**
     * boards 테이블 컬럼에 매핑되는 필드 목록 반환
     *
     * @return array<string> 컬럼 필드 목록
     */
    public static function getBoardColumnFields(): array
    {
        return self::BOARD_COLUMN_FIELDS;
    }

    /**
     * 권한 관련 필드 목록 반환
     *
     * @return array<string> 권한 필드 목록
     */
    public static function getPermissionFields(): array
    {
        return self::PERMISSION_FIELDS;
    }
}
