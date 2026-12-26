<?php

namespace Modules\Sirsoft\Board\Http\Requests;

use App\Extension\HookManager;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ProvidesFallbackRuleMessages;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ResolvesAllowedExtensions;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ValidatesAttachmentCount;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ValidatesHtmlPermission;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ValidatesPostFields;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ValidatesPostLinks;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ValidatesTempKey;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;
use Modules\Sirsoft\Board\Rules\BlockedKeywordsRule;
use Modules\Sirsoft\Board\Rules\CooldownRule;
use Modules\Sirsoft\Board\Rules\ParentPostValidationRule;
use Modules\Sirsoft\Board\Traits\ChecksBoardPermission;

/**
 * 게시글 생성 요청 폼 검증
 */
class StorePostRequest extends FormRequest
{
    use ChecksBoardPermission;
    use ProvidesFallbackRuleMessages;
    use ResolvesAllowedExtensions;
    use ValidatesAttachmentCount;
    use ValidatesHtmlPermission;
    use ValidatesPostFields;
    use ValidatesPostLinks;
    use ValidatesTempKey;

    /**
     * 사용자가 이 요청을 수행할 권한이 있는지 확인
     *
     * @return bool 항상 true (권한은 미들웨어에서 검증)
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 검증 전 링크 입력값을 정규화합니다 (빈 칸 제거·공백 정리·스킴 없는 주소에 https://).
     *
     * @return void 반환값 없음
     */
    protected function prepareForValidation(): void
    {
        $this->normalizePostLinksInput();
    }

    /**
     * 요청에 적용할 검증 규칙
     *
     * @return array<string, mixed> 필드별 검증 규칙
     */
    public function rules(): array
    {
        $slug = $this->route('slug');
        $board = app(BoardRepositoryInterface::class)->findBySlug((string) $slug);

        // 게시판이 없으면 모듈 환경설정 기본값 사용
        $defaults = g7_module_settings('sirsoft-board', 'basic_defaults', []);

        $minTitleLength = $board->min_title_length ?? $defaults['min_title_length'] ?? 2;
        $maxTitleLength = $board->max_title_length ?? $defaults['max_title_length'] ?? 200;
        $minContentLength = $board->min_content_length ?? $defaults['min_content_length'] ?? 10;
        $maxContentLength = $board->max_content_length ?? $defaults['max_content_length'] ?? 10000;

        // 금지 키워드 목록 가져오기
        $blockedKeywords = $board->blocked_keywords ?? [];

        // 스팸/보안 설정에서 쿨다운 값 가져오기
        $spamSecurity = g7_module_settings('sirsoft-board', 'spam_security', []);
        $postCooldown = (int) ($spamSecurity['post_cooldown_seconds'] ?? 0);

        $rules = [
            'title' => [
                'required',
                'string',
                'min:'.$minTitleLength,
                'max:'.$maxTitleLength,
                new BlockedKeywordsRule($blockedKeywords),
                new CooldownRule('post', $postCooldown, $slug),
            ],
            'content' => [
                'required',
                'string',
                'min:'.$minContentLength,
                'max:'.$maxContentLength,
                new BlockedKeywordsRule($blockedKeywords),
            ],
            'content_mode' => ['nullable', 'string', 'in:text,html'],
            'category' => ['nullable', 'string', 'max:50'],
            'is_notice' => ['nullable', 'boolean'],
            'is_secret' => ['nullable', 'boolean'],
            'status' => ['nullable', 'string', Rule::in(PostStatus::values())],
            // user_id는 Controller에서 Auth::id()로 자동 설정되므로 검증하지 않음
            'author_name' => ['nullable', 'string', 'max:50'],
            'password' => ['nullable', 'string', 'min:4'],
            // temp_key는 게시판 존재 여부와 무관하게 항상 허용 (UUID·7.0.x 화면 꼴만 — 저장 경로에 들어간다, ValidatesTempKey)
            'temp_key' => $this->tempKeyRules(),
        ];

        // 게시판이 있는 경우에만 parent_id와 attachment_ids 검증
        if ($board) {
            $rules['parent_id'] = [
                'nullable',
                'integer',
                Rule::exists(Post::class, 'id')->where('board_id', $board->id),
                new ParentPostValidationRule($slug),
            ];
            $rules['attachment_ids'] = ['nullable', 'array'];
            $rules['attachment_ids.*'] = ['integer', 'min:1'];
        }

        // 파일 업로드 검증 규칙 (게시판 설정에 따라)
        $useFileUpload = $board->use_file_upload ?? $defaults['use_file_upload'] ?? false;
        if ($useFileUpload) {
            $maxFiles = $this->maxFileCount();
            $maxSizeMB = $board->max_file_size ?? $defaults['max_file_size'] ?? 10;
            $maxSizeKB = $maxSizeMB * 1024;
            // 게시판/기본값이 모두 비어 있으면(null 또는 []) 최종 기본 확장자로 폴백한다.
            // 빈 배열을 그대로 쓰면 'extensions:' 빈 규칙이 되어 전 파일이 거부된다.
            $allowedExtensions = $this->resolveAllowedExtensions(
                $board->allowed_extensions,
                $defaults['allowed_extensions'] ?? null
            );
            $rules['files'] = ['nullable', 'array', 'max:'.$maxFiles];
            // 이름 확장자와 내용 추론 확장자가 모두 허용 목록에 들어야 통과 (첨부 단건 업로드와 같은 기준)
            $rules['files.*'] = ['file', 'max:'.$maxSizeKB, ...$this->attachmentFileTypeRules($allowedExtensions)];
        }

        // 링크·첨부 설명 (게시판 링크 사용이 켜졌을 때만 링크 내용을 검증한다)
        $rules += $this->postLinkRules($board);

        // 게시판이 정한 글 추가 항목 (요청 키 `post_fields.{항목 키}`)
        $rules += $this->postFieldRules($board);

        // 훅: 모듈/플러그인이 validation rules를 동적으로 추가할 수 있도록 필터 제공
        return HookManager::applyFilters('sirsoft-board.post.store_validation_rules', $rules, $this);
    }

    /**
     * 이 게시판의 첨부 파일 개수 상한을 구합니다 (게시판 설정 → 모듈 기본값 → 5).
     *
     * @return int 첨부 파일 개수 상한
     */
    private function maxFileCount(): int
    {
        $board = app(BoardRepositoryInterface::class)->findBySlug((string) $this->route('slug'));
        $defaults = g7_module_settings('sirsoft-board', 'basic_defaults', []);

        return (int) ($board->max_file_count ?? $defaults['max_file_count'] ?? 5);
    }

    /**
     * 검증 오류 메시지 커스터마이징
     *
     * @return array<string, string> 규칙별 오류 메시지
     */
    public function messages(): array
    {
        return $this->postFieldTexts('messages') + $this->postLinkMessages() + [
            'title.required' => __('sirsoft-board::validation.post.title.required'),
            'title.min' => __('sirsoft-board::validation.post.title.min'),
            'title.max' => __('sirsoft-board::validation.post.title.max'),
            'content.required' => __('sirsoft-board::validation.post.content.required'),
            'content.min' => __('sirsoft-board::validation.post.content.min'),
            'content.max' => __('sirsoft-board::validation.post.content.max'),
            'category.max' => __('sirsoft-board::validation.post.category.max'),
            'status.in' => __('sirsoft-board::validation.post.status.in'),
            'author_name.max' => __('sirsoft-board::validation.post.author_name.max'),
            'password.min' => __('sirsoft-board::validation.post.password.min'),
            'parent_id.exists' => __('sirsoft-board::validation.post.parent_id.exists'),
            'files.array' => __('sirsoft-board::validation.post.files.array'),
            // 상한이 게시판 설정값이라 1 일 수 있다 — 검증기는 단·복수를 고르지 않으므로 여기서 고른다.
            'files.max' => trans_choice('sirsoft-board::validation.post.files.max', $maxFiles = $this->maxFileCount(), ['max' => $maxFiles]),
            'files.*.file' => __('sirsoft-board::validation.post.files.file'),
            'files.*.max' => __('sirsoft-board::validation.post.files.file_max'),
            'files.*.extensions' => __('sirsoft-board::validation.post.files.mimes'),
        ];
    }

    /**
     * 검증할 필드의 이름을 커스터마이징
     *
     * @return array<string, string> 필드별 표시명
     */
    public function attributes(): array
    {
        return $this->postFieldTexts('attributes') + $this->postLinkAttributes() + [
            'title' => __('sirsoft-board::validation.attributes.post.title'),
            'content' => __('sirsoft-board::validation.attributes.post.content'),
            'content_mode' => __('sirsoft-board::validation.attributes.post.content_mode'),
            'category' => __('sirsoft-board::validation.attributes.post.category'),
            'is_notice' => __('sirsoft-board::validation.attributes.post.is_notice'),
            'is_secret' => __('sirsoft-board::validation.attributes.post.is_secret'),
            'status' => __('sirsoft-board::validation.attributes.post.status'),
            'author_name' => __('sirsoft-board::validation.attributes.post.author_name'),
            'password' => __('sirsoft-board::validation.attributes.post.password'),
            'parent_id' => __('sirsoft-board::validation.attributes.post.parent_id'),
            'files' => __('sirsoft-board::validation.attributes.post.files'),
            'files.*' => __('sirsoft-board::validation.attributes.post.file'),
        ];
    }

    /**
     * 필드 단위 규칙으로 판정할 수 없는 첨부 총합을 검증합니다.
     *
     * @param  Validator  $validator  검증기
     * @return void 반환값 없음
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $board = app(BoardRepositoryInterface::class)->findBySlug((string) $this->route('slug'));
            $this->validateAttachmentTotal($validator, $board);
            $this->validateHtmlPermission($validator, (string) $this->route('slug'), true);
        });
    }
}
