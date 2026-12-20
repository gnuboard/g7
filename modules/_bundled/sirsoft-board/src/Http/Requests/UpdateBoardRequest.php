<?php

namespace Modules\Sirsoft\Board\Http\Requests;

use App\Extension\HookManager;
use App\Models\Role;
use App\Models\User;
use App\Rules\LocaleRequiredTranslatable;
use App\Rules\TranslatableField;
use App\Support\ContentMedia\ContentMediaPolicyRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\Sirsoft\Board\Enums\NewSecretVisibility;
use Modules\Sirsoft\Board\Enums\ReplyDeletePolicy;
use Modules\Sirsoft\Board\Enums\SecretReplyVisibility;
use Modules\Sirsoft\Board\Http\Requests\Concerns\DefinesBoardOptionRules;
use Modules\Sirsoft\Board\Http\Requests\Concerns\MapsBoardSettingAttributes;
use Modules\Sirsoft\Board\Http\Requests\Concerns\NamesContentMediaPolicyFields;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ProvidesFallbackRuleMessages;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ReadsBoardLimits;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ValidatesBoardOrder;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ValidatesLengthRange;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ValidatesMemberFieldSettings;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Rules\BoardTypeValidationRule;
use Modules\Sirsoft\Board\Rules\PermissionRolesRequiredRule;

class UpdateBoardRequest extends FormRequest
{
    use DefinesBoardOptionRules;
    use MapsBoardSettingAttributes;
    use NamesContentMediaPolicyFields;
    use ProvidesFallbackRuleMessages;
    use ReadsBoardLimits;
    use ValidatesBoardOrder;
    use ValidatesLengthRange;
    use ValidatesMemberFieldSettings;

    /**
     * 사용자가 이 요청을 수행할 권한이 있는지 확인
     *
     * 권한 체크는 라우트의 permission 미들웨어에서 수행됩니다.
     *
     * @return bool 항상 true (권한은 미들웨어에서 검증)
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 검증 전 데이터 전처리
     *
     * blocked_keywords가 문자열로 전송된 경우 배열로 변환하고, 조건부 배제(`exclude_if`)의
     * 판정 기준이 되는 토글이 요청에 없으면 기존 게시판의 저장값을 주입합니다.
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        $data = $this->all();

        // allowed_extensions 만 부분 전송되고 use_file_upload 가 없으면 exclude_if 가 동작하지
        // 않는다(ValidatesAttributes::validateExcludeIf 는 조건 필드가 데이터에 없으면 배제하지
        // 않는다). 그러면 첨부를 쓰지 않는 게시판인데도 확장자 필수 규칙이 발화한다.
        // 기존 게시판의 저장값을 주입해 "저장된 상태 + 페이로드" 결과 상태로 판정한다.
        if (array_key_exists('allowed_extensions', $data) && ! array_key_exists('use_file_upload', $data)) {
            $board = $this->route('board');

            if ($board !== null && isset($board->use_file_upload)) {
                $data['use_file_upload'] = (bool) $board->use_file_upload;
            }
        }

        $data = $this->clearUnusedOrderField($data);

        // active_reaction_types 가 명시적 null 로 오면 빈 배열로 정규화한다 (validation 전).
        // boards.active_reaction_types 는 nullable·기본값 없음이라 값을 주지 않고 만든 게시판은
        // NULL 이고, 그 게시판의 폼 데이터를 그대로 돌려보내면 키가 있는 채 값만 null 이 된다.
        // 규칙 ['sometimes','array'] 는 명시적 null 을 거부하므로 저장이 422 가 된다.
        // 규칙을 nullable 로 넓히는 대신 여기서 정규화한다 — "null 도 유효" 라는 새 계약을
        // 만들지 않고, 컬럼의 array 캐스트 계약과도 일치한다 (StoreBoardRequest 와 대칭).
        if (array_key_exists('active_reaction_types', $data) && $data['active_reaction_types'] === null) {
            $data['active_reaction_types'] = [];
        }

        // blocked_keywords가 문자열이면 배열로 변환 (validation 전)
        if (isset($data['blocked_keywords']) && is_string($data['blocked_keywords'])) {
            $keywords = array_filter(
                array_map('trim', explode(',', $data['blocked_keywords'])),
                fn ($value) => $value !== ''
            );
            $data['blocked_keywords'] = array_values($keywords);
        }

        // allowed_extensions가 문자열이면 배열로 변환 (validation 전)
        if (isset($data['allowed_extensions']) && is_string($data['allowed_extensions'])) {
            $extensions = array_filter(
                array_map('trim', explode(',', $data['allowed_extensions'])),
                fn ($value) => $value !== ''
            );
            $data['allowed_extensions'] = array_values($extensions);
        }

        // boolean 필드 캐스팅 (Toggle 컴포넌트가 "on"/"off" 문자열을 전송할 수 있음)
        $booleanFields = [
            'is_active', 'use_comment', 'use_reply', 'use_file_upload',
            'use_report', 'use_scrap', 'use_reaction', 'use_comment_reaction', 'show_view_count', 'is_notice',
            'notify_admin_on_post', 'notify_author',
            'show_download_count', 'use_file_description', 'use_link',
            // 게시판 설정 소항목 — 등록 요청과 같은 목록
            ...$this->boardOptionBooleanFields(),
        ];

        foreach ($booleanFields as $field) {
            if (isset($data[$field])) {
                $data[$field] = filter_var($data[$field], FILTER_VALIDATE_BOOLEAN);
            }
        }

        // 본문 미디어 정책: 「직접 정하기」 스위치가 꺼져 있으면 null(첨부 정책을 따름)로, 스위치 문자열은 불리언으로
        if (array_key_exists('content_media_policy', $data)) {
            $data['content_media_policy'] = ContentMediaPolicyRules::normalizeInput($data['content_media_policy']);
        }

        $this->merge($data);
    }

    /**
     * 요청에 적용할 검증 규칙
     *
     * slug는 수정 불가하므로 제외됩니다.
     *
     * `sometimes` 는 "요청에 그 키가 없을 때만" 검증을 건너뛴다. 관리자 폼은 조회 응답
     * 전체를 그대로 PUT 하므로 키는 항상 존재하며, 따라서 sometimes 만으로는 조건부
     * 배제가 되지 않는다. 다른 필드 값에 따라 검증을 배제해야 하는 항목은 `exclude_if`
     * 를 규칙 배열 첫 번째에 두어야 한다 (allowed_extensions 참조).
     *
     * @return array<string, mixed> 검증 규칙 배열
     */
    public function rules(): array
    {
        // config 기준 제한값 (폴백 기본치는 ReadsBoardLimits 트레이트가 단일 관리)
        $limits = $this->boardLimits();
        $perPageMin = $limits['per_page_min'];
        $perPageMax = $limits['per_page_max'];
        $maxFileSizeMax = $limits['max_file_size_max']; // MB
        $maxFileCountMax = $limits['max_file_count_max'];
        $categoryMax = $limits['category_max'];

        // 제목 길이 제한
        $minTitleLengthMin = $limits['min_title_length_min'];
        $minTitleLengthMax = $limits['min_title_length_max'];
        $maxTitleLengthMin = $limits['max_title_length_min'];
        $maxTitleLengthMax = $limits['max_title_length_max'];

        // 내용 길이 제한
        $minContentLengthMin = $limits['min_content_length_min'];
        $minContentLengthMax = $limits['min_content_length_max'];
        $maxContentLengthMin = $limits['max_content_length_min'];
        $maxContentLengthMax = $limits['max_content_length_max'];

        // 댓글 길이 제한
        $minCommentLengthMin = $limits['min_comment_length_min'];
        $minCommentLengthMax = $limits['min_comment_length_max'];
        $maxCommentLengthMin = $limits['max_comment_length_min'];
        $maxCommentLengthMax = $limits['max_comment_length_max'];

        // 답글/대댓글 깊이 제한
        $maxReplyDepthMin = $limits['max_reply_depth_min'];
        $maxReplyDepthMax = $limits['max_reply_depth_max'];
        $maxCommentDepthMin = $limits['max_comment_depth_min'];
        $maxCommentDepthMax = $limits['max_comment_depth_max'];

        // NEW 배지 표시 기간 (0 = 표시 안 함)
        $newDisplayHoursMin = $limits['new_display_hours_min'];
        $newDisplayHoursMax = $limits['new_display_hours_max'];

        $rules = [
            // 기본 정보 (slug 제외, name/description은 다국어 필드)
            'name' => ['sometimes', 'required', 'array', new LocaleRequiredTranslatable(maxLength: 100)],
            'description' => ['sometimes', 'nullable', 'array', new TranslatableField(maxLength: 500)],
            // 하단 내용 — 상단 설명과 같은 다국어 선택 칸. 목록 맨 아래에 그린다
            'content_tail' => ['sometimes', 'nullable', 'array', new TranslatableField(maxLength: 500)],
            'is_active' => ['sometimes', 'boolean'],
            'type' => ['sometimes', 'required', 'string', 'max:50', new BoardTypeValidationRule],
            // 소속 그룹 (1.3.4) — 바꾸려면 board_groups.update 전체 범위(D3, 액터 능력 미들웨어 EnsureBoardGroupActorAbility 가 본다). S14·S17 은 서비스가 본다
            'board_group_id' => ['sometimes', 'nullable', 'integer', Rule::exists(BoardGroup::class, 'id')],

            // 관리자 메뉴 표시 토글 (DB 컬럼 아님 - Service에서 메뉴 추가/제거에 사용)
            'add_to_menu' => ['sometimes', 'boolean'],

            // 목록 설정
            'per_page' => ['sometimes', 'required', 'integer', "min:{$perPageMin}", "max:{$perPageMax}"],
            'per_page_mobile' => ['sometimes', 'required', 'integer', "min:{$perPageMin}", "max:{$perPageMax}"],
            ...$this->boardOrderRules('sometimes', $this->targetBoard()),
            'order_direction' => ['sometimes', 'required', 'in:ASC,DESC'],

            // 분류 설정 (개수 상한은 config 기준, 빈/공백 이름 차단)
            'categories' => ['sometimes', 'nullable', 'array', "max:{$categoryMax}"],
            'categories.*' => ['string', 'filled', 'regex:/\S/', 'max:50'],

            // 기능 설정
            'show_view_count' => ['sometimes', 'required', 'boolean'],
            'secret_mode' => ['sometimes', 'required', 'in:disabled,enabled,always'],
            'use_comment' => ['sometimes', 'required', 'boolean'],
            'use_reply' => ['sometimes', 'required', 'boolean'],
            'use_report' => ['sometimes', 'required', 'boolean'],
            'use_scrap' => ['sometimes', 'required', 'boolean'],
            'use_reaction' => ['sometimes', 'required', 'boolean'],
            'use_comment_reaction' => ['sometimes', 'required', 'boolean'],
            'active_reaction_types' => ['sometimes', 'array'],
            'active_reaction_types.*' => ['string'],
            'comment_order' => ['sometimes', 'required', 'in:ASC,DESC'],
            // 하한 기본값 0 = 신규 배지를 붙이지 않음 (Post::isNew() 가 항상 false). 아카이브형 게시판이 쓰는 정상 값이다.
            'new_display_hours' => ['sometimes', 'nullable', 'integer', "min:{$newDisplayHoursMin}", "max:{$newDisplayHoursMax}"],

            // 제목 길이 제한
            'min_title_length' => ['sometimes', 'nullable', 'integer', "min:{$minTitleLengthMin}", "max:{$minTitleLengthMax}"],
            'max_title_length' => ['sometimes', 'nullable', 'integer', "min:{$maxTitleLengthMin}", "max:{$maxTitleLengthMax}"],

            // 내용 길이 제한
            'min_content_length' => ['sometimes', 'nullable', 'integer', "min:{$minContentLengthMin}", "max:{$minContentLengthMax}"],
            'max_content_length' => ['sometimes', 'nullable', 'integer', "min:{$maxContentLengthMin}", "max:{$maxContentLengthMax}"],

            // 댓글 길이 제한
            'min_comment_length' => ['sometimes', 'nullable', 'integer', "min:{$minCommentLengthMin}", "max:{$minCommentLengthMax}"],
            'max_comment_length' => ['sometimes', 'nullable', 'integer', "min:{$maxCommentLengthMin}", "max:{$maxCommentLengthMax}"],

            // 파일 업로드 설정 (max_file_size는 MB 단위로 저장)
            'use_file_upload' => ['sometimes', 'required', 'boolean'],
            'max_file_size' => ['sometimes', 'nullable', 'integer', 'min:1', "max:{$maxFileSizeMax}"],
            'max_file_count' => ['sometimes', 'nullable', 'integer', 'min:1', "max:{$maxFileCountMax}"],
            // 허용 확장자: 첨부 사용 게시판만 최소 1개 필수 (빈 값 저장 시 전 파일 거부되던 버그 방지).
            // 첨부 미사용 게시판은 exclude_if 로 검증 자체에서 배제한다 — 관리자 폼이 조회 응답
            // 전체를 그대로 PUT 하므로 요청에는 항상 이 키가 존재하고, sometimes 는 보호가 되지 않는다.
            // (StoreBoardRequest 와 동일 규칙.)
            // exclude_if 는 배열 첫 번째여야 한다. 앞선 규칙이 먼저 실패하면 배제되어도 메시지가 남는다.
            'allowed_extensions' => ['exclude_if:use_file_upload,false', 'sometimes', 'required', 'array', 'min:1'],
            'allowed_extensions.*' => ['string', 'max:10'],
            'show_download_count' => ['sometimes', 'boolean'],
            'use_file_description' => ['sometimes', 'boolean'],

            // 링크 설정 — 링크를 꺼도 개수 값은 받는다(다시 켤 때 그대로 쓰도록, StoreBoardRequest 와 같은 규칙)
            'use_link' => ['sometimes', 'boolean'],
            'link_count' => ['sometimes', 'integer', "min:{$limits['link_count_min']}", "max:{$limits['link_count_max']}"],

            // 관리자 설정 (관리자는 최소 1명 필수, 스텝은 선택적)
            // audit:allow formrequest-sometimes-array-min-inert reason: 관리자 0명은 유효한 상태가 아니다.
            // board_manager_ids 는 역할 멤버십에서 파생되므로(BoardResource::getBoardRoleData) 관리자 계정이
            // 삭제되면 빈 배열이 될 수 있는데, 이때는 저장을 막고 관리자를 다시 지정하도록 안내하는 것이 맞다.
            // allowed_extensions 처럼 "비어 있음"이 정상 상태인 필드와 다르다.
            'board_manager_ids' => ['sometimes', 'required', 'array', 'min:1'],
            'board_manager_ids.*' => ['uuid', Rule::exists(User::class, 'uuid')],
            'board_step_ids' => ['sometimes', 'nullable', 'array'],
            'board_step_ids.*' => ['uuid', Rule::exists(User::class, 'uuid')],

            // 권한 설정 (각 권한에 최소 1개 역할 필수)
            'permissions' => ['sometimes', 'required', 'array', new PermissionRolesRequiredRule],
            'permissions.*.roles' => ['required', 'array', 'min:1'],
            'permissions.*.roles.*' => ['string', Rule::exists(Role::class, 'identifier')],

            // 답글/대댓글 깊이 제한
            'max_reply_depth' => ['sometimes', 'nullable', 'integer', "min:{$maxReplyDepthMin}", "max:{$maxReplyDepthMax}"],
            'reply_delete_policy' => ['sometimes', 'nullable', 'string', Rule::in(ReplyDeletePolicy::values())],
            'secret_reply_visibility' => ['sometimes', 'nullable', 'string', Rule::in(SecretReplyVisibility::values())],

            // 새글 모음·RSS 피드 설정 (등록 요청과 같은 규칙 — 한쪽만 두면 수정에서 값이 막히거나 새어 들어간다)
            'new_secret_visibility' => ['sometimes', 'nullable', 'string', Rule::in(NewSecretVisibility::values())],
            'use_rss' => ['sometimes', 'boolean'],
            'rss_include_content' => ['sometimes', 'boolean'],
            'rss_item_count' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'rss_content_length' => ['sometimes', 'integer', 'min:0', 'max:5000'],
            'max_comment_depth' => ['sometimes', 'nullable', 'integer', "min:{$maxCommentDepthMin}", "max:{$maxCommentDepthMax}"],

            // 알림 설정
            'notify_admin_on_post' => ['sometimes', 'required', 'boolean'],
            'notify_author' => ['sometimes', 'required', 'boolean'],

            // 보안 설정 (배열도 허용)
            'blocked_keywords' => ['sometimes', 'nullable', 'array'],
            'blocked_keywords.*' => ['string', 'max:100'],

            // 본문 미디어 정책 (null: 첨부 정책을 따름) — 보내지 않으면 바꾸지 않는다
            ...ContentMediaPolicyRules::settingsRules('content_media_policy'),

            // 작성자 표시 이름(방식과 종류)과 비회원 작성자 항목의 게시판별 사용, 필수
            ...$this->memberFieldSettingRules(),

            // 게시판 설정 소항목 — 등록 요청과 같은 트레이트의 규칙을 쓴다
            ...$this->boardOptionRules(),
        ];

        // 카테고리 삭제는 차단하지 않는다. 삭제된 분류의 게시글은 category 문자열이 그대로
        // 남아 게시판 분류 목록에서만 빠지며, 사용자/관리자 목록의 '미분류' 필터로 조회된다
        // (PostRepository: category === 'unclassified' → 미등록 분류 글 포함). 안내문으로 고지.

        // 훅: 모듈/플러그인이 validation rules를 동적으로 추가할 수 있도록 필터 제공
        return HookManager::applyFilters('sirsoft-board.board.update_validation_rules', $rules, $this);
    }

    /**
     * 검증기에 교차 검증 규칙을 추가합니다.
     *
     * 길이 제한 필드의 min ≤ max 관계를 검증합니다. 두 값이 함께 전송될 때만
     * 비교하므로 부분 수정(sometimes)에서는 적용되지 않습니다.
     *
     * @param  Validator  $validator  검증기
     * @return void
     */
    public function withValidator(Validator $validator): void
    {
        $this->applyLengthRangeValidation($validator);
    }

    /**
     * 검증할 필드의 이름을 커스터마이징
     *
     * @return array<string, string> 필드명 → 표시명 매핑
     */
    public function attributes(): array
    {
        $attributes = [
            // 다국어 이름·설명 — 코어 다국어 필수 문구(「:attribute의 :language(:locale) 값은 필수입니다」)가 칸 이름을 싣는다.
            // 없으면 「name의 한국어(ko) 값은 필수입니다」처럼 필드 키가 그대로 보인다
            'name' => __('sirsoft-board::validation.attributes.board.name'),
            'description' => __('sirsoft-board::validation.attributes.board.description'),
            'blocked_keywords' => __('sirsoft-board::validation.attributes.board.blocked_keywords'),
            // 와일드카드 한 줄로 전 인덱스를 덮는다 — 없으면 오류 문구가 「blocked_keywords.0」 이 된다
            'blocked_keywords.*' => __('sirsoft-board::validation.attributes.board.blocked_keywords'),
            'add_to_menu' => __('sirsoft-board::validation.attributes.board.add_to_menu'),
            // 새글 모음·RSS 설정 — 등록 요청과 같은 라벨(명시 참조 이유도 같다)
            'new_secret_visibility' => __('sirsoft-board::validation.new_rss_attributes.new_secret_visibility'),
            'use_rss' => __('sirsoft-board::validation.new_rss_attributes.use_rss'),
            'rss_include_content' => __('sirsoft-board::validation.new_rss_attributes.rss_include_content'),
            'rss_item_count' => __('sirsoft-board::validation.new_rss_attributes.rss_item_count'),
            'rss_content_length' => __('sirsoft-board::validation.new_rss_attributes.rss_content_length'),
            // 게시판 설정 소항목 — 등록 요청과 같은 라벨
            ...$this->boardOptionAttributes(),
        ];

        // 정수/설정 필드의 표시명 매핑 (.integer 등 기본 메시지 폴백 시 :attribute 가
        // 영문 snake_case 로 노출되는 것을 차단) — 생성 요청과 같은 매핑을 쓴다
        $attributes = array_merge($attributes, $this->boardSettingAttributes());

        // 본문 미디어 정책 하위 칸 — 생성·일괄 적용 요청과 같은 이름
        $attributes = array_merge($attributes, $this->contentMediaPolicyAttributes('content_media_policy'));

        // 작성자 표시 이름 칸과 비회원 작성자 항목 표
        $attributes = array_merge($attributes, $this->memberFieldSettingAttributes());

        // 권한 필드에 대한 동적 속성 매핑
        $permissionDefinitions = config('sirsoft-board.board_permission_definitions', []);

        foreach ($permissionDefinitions as $permKey => $permData) {
            // 권한 키를 dot notation으로 변환 (admin.posts.read 그대로 또는 posts_read -> posts.read)
            $i18nKey = str_replace('_', '.', $permKey);

            // 다국어 권한 이름 조회
            $translationKey = "sirsoft-board::validation.permission_names.{$i18nKey}";
            $permissionName = __($translationKey);

            // 번역이 없으면 원래 키 사용
            if ($permissionName === $translationKey) {
                $permissionName = $permKey;
            }

            // permissions.{key}.roles 필드에 대한 속성 이름 지정
            $fieldKey = str_replace('.', '_', $permKey); // admin.posts.read -> admin_posts_read
            $attributes["permissions.{$fieldKey}.roles"] = "{$permissionName} ".__('sirsoft-board::validation.role_field_suffix');
        }

        return $attributes;
    }

    /**
     * 검증 오류 메시지 커스터마이징
     *
     * @return array<string, string> 규칙 키 → 메시지 매핑
     */
    public function messages(): array
    {
        return ContentMediaPolicyRules::messages('content_media_policy') + [
            // name 검증 메시지
            'name.required' => __('sirsoft-board::validation.name.required'),
            'name.max' => __('sirsoft-board::validation.name.max'),

            // type 검증 메시지
            'type.required' => __('sirsoft-board::validation.type.required'),

            // 목록 설정 검증 메시지
            'per_page.required' => __('sirsoft-board::validation.per_page.required'),
            'per_page.min' => __('sirsoft-board::validation.per_page.min'),
            'per_page.max' => __('sirsoft-board::validation.per_page.max'),
            'per_page_mobile.required' => __('sirsoft-board::validation.per_page_mobile.required'),
            'per_page_mobile.min' => __('sirsoft-board::validation.per_page_mobile.min'),
            'per_page_mobile.max' => __('sirsoft-board::validation.per_page_mobile.max'),

            // 정렬 설정 검증 메시지
            'order_by.required' => __('sirsoft-board::validation.order_by.required'),
            'order_by.in' => __('sirsoft-board::validation.order_by.in'),
            ...$this->boardOrderMessages(),
            'order_direction.required' => __('sirsoft-board::validation.order_direction.required'),
            'order_direction.in' => __('sirsoft-board::validation.order_direction.in'),

            // 분류 검증 메시지
            'categories.array' => __('sirsoft-board::validation.categories.array'),
            'categories.max' => __('sirsoft-board::validation.categories.max'),
            'categories.*.max' => __('sirsoft-board::validation.categories.item_max'),
            'categories.*.filled' => __('sirsoft-board::validation.categories.item_required'),
            'categories.*.regex' => __('sirsoft-board::validation.categories.item_required'),

            // 기능 설정 검증 메시지
            'show_view_count.required' => __('sirsoft-board::validation.show_view_count.required'),
            'secret_mode.required' => __('sirsoft-board::validation.secret_mode.required'),
            'secret_mode.in' => __('sirsoft-board::validation.secret_mode.in'),
            'use_comment.required' => __('sirsoft-board::validation.use_comment.required'),
            'use_reply.required' => __('sirsoft-board::validation.use_reply.required'),
            'use_report.required' => __('sirsoft-board::validation.use_report.required'),

            // 제목 길이 제한 검증 메시지
            'min_title_length.min' => __('sirsoft-board::validation.min_title_length.min'),
            'min_title_length.max' => __('sirsoft-board::validation.min_title_length.max'),
            'max_title_length.min' => __('sirsoft-board::validation.max_title_length.min'),
            'max_title_length.max' => __('sirsoft-board::validation.max_title_length.max'),

            // 내용 길이 제한 검증 메시지
            'min_content_length.min' => __('sirsoft-board::validation.min_content_length.min'),
            'min_content_length.max' => __('sirsoft-board::validation.min_content_length.max'),
            'max_content_length.min' => __('sirsoft-board::validation.max_content_length.min'),
            'max_content_length.max' => __('sirsoft-board::validation.max_content_length.max'),

            // 댓글 길이 제한 검증 메시지
            'min_comment_length.min' => __('sirsoft-board::validation.min_comment_length.min'),
            'min_comment_length.max' => __('sirsoft-board::validation.min_comment_length.max'),
            'max_comment_length.min' => __('sirsoft-board::validation.max_comment_length.min'),
            'max_comment_length.max' => __('sirsoft-board::validation.max_comment_length.max'),

            // 답글/대댓글 깊이 검증 메시지
            'max_reply_depth.min' => __('sirsoft-board::validation.max_reply_depth.min'),
            'max_reply_depth.max' => __('sirsoft-board::validation.max_reply_depth.max'),
            'max_comment_depth.min' => __('sirsoft-board::validation.max_comment_depth.min'),
            'max_comment_depth.max' => __('sirsoft-board::validation.max_comment_depth.max'),

            // 파일 업로드 검증 메시지
            'use_file_upload.required' => __('sirsoft-board::validation.use_file_upload.required'),
            'max_file_size.min' => __('sirsoft-board::validation.max_file_size.min'),
            'max_file_size.max' => __('sirsoft-board::validation.max_file_size.max'),
            'max_file_count.min' => __('sirsoft-board::validation.max_file_count.min'),
            'max_file_count.max' => __('sirsoft-board::validation.max_file_count.max'),
            'allowed_extensions.required' => __('sirsoft-board::validation.allowed_extensions.min'),
            'allowed_extensions.min' => __('sirsoft-board::validation.allowed_extensions.min'),

            // 링크 개수 검증 메시지
            'link_count.integer' => __('sirsoft-board::validation.link_count.integer'),
            'link_count.min' => __('sirsoft-board::validation.link_count.min'),
            'link_count.max' => __('sirsoft-board::validation.link_count.max'),

            // 관리자 설정 검증 메시지
            'board_manager_ids.required' => __('sirsoft-board::validation.board_manager_ids.required'),
            'board_manager_ids.min' => __('sirsoft-board::validation.board_manager_ids.min'),

            // 권한 설정 검증 메시지
            'permissions.required' => __('sirsoft-board::validation.permissions.required'),
            'permissions.*.mode.required' => __('sirsoft-board::validation.permissions.mode.required'),
            'permissions.*.mode.in' => __('sirsoft-board::validation.permissions.mode.in'),
            'permissions.*.roles.*.exists' => __('sirsoft-board::validation.permissions.roles.exists'),

            // 알림 설정 검증 메시지
            'notify_admin_on_post.required' => __('sirsoft-board::validation.notify_admin_on_post.required'),
            'notify_author.required' => __('sirsoft-board::validation.notify_author.required'),

            // 보안 설정 검증 메시지
            'blocked_keywords.max' => __('sirsoft-board::validation.blocked_keywords.max'),
        ];
    }
}
