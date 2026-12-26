<?php

namespace Modules\Sirsoft\Board\Http\Requests\User;

use App\Extension\HookManager;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Fields\GuestAuthorFields;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ProvidesFallbackRuleMessages;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ValidatesAttachmentCount;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ValidatesGuestFieldUpdates;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ValidatesHtmlPermission;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ValidatesPostFields;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ValidatesPostLinks;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ValidatesTempKey;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;
use Modules\Sirsoft\Board\Rules\BlockedKeywordsRule;
use Modules\Sirsoft\Board\Traits\ChecksBoardPermission;

/**
 * 사용자 게시글 수정 요청 폼 검증
 *
 * Admin용과 달리 다음 특징을 가짐:
 * - 금지 키워드 검증 포함
 * - 비회원은 공지사항으로 변경 불가
 * - status 변경 권한 제한 (published/draft만 허용)
 */
class UpdatePostRequest extends FormRequest
{
    use ChecksBoardPermission;
    use ProvidesFallbackRuleMessages;
    use ValidatesAttachmentCount;
    use ValidatesGuestFieldUpdates;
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
     * 검증 전 입력값을 정규화합니다.
     *
     * 비밀글 여부를 문자열 "true"/"false" 로 보내는 클라이언트도 수용하도록
     * boolean 으로 정규화합니다. (해석 불가값은 유지 → boolean 규칙이 422 처리)
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->has('is_secret')) {
            $normalized = filter_var($this->input('is_secret'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($normalized !== null) {
                $merge['is_secret'] = $normalized;
            }
        }

        if ($merge) {
            $this->merge($merge);
        }

        // 링크: 빈 칸 제거·공백 정리·스킴 없는 주소에 https:// (ValidatesPostLinks)
        $this->normalizePostLinksInput();
    }

    /**
     * 요청에 적용할 검증 규칙
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $slug = $this->route('slug');
        $board = app(BoardRepositoryInterface::class)->findBySlug((string) $slug);

        if (! $board) {
            return [];
        }

        // 금지 키워드 목록 가져오기
        $blockedKeywords = $board->blocked_keywords ?? [];

        // 사용자가 변경할 수 있는 상태 목록 (published만 허용)
        $allowedStatuses = [
            PostStatus::Published->value,
        ];

        $rules = [
            'title' => [
                'sometimes',
                'required',
                'string',
                'min:'.($board->min_title_length ?? 2),
                'max:'.($board->max_title_length ?? 200),
                new BlockedKeywordsRule($blockedKeywords),
            ],
            'content' => [
                'sometimes',
                'required',
                'string',
                'min:'.($board->min_content_length ?? 10),
                'max:'.($board->max_content_length ?? 10000),
                new BlockedKeywordsRule($blockedKeywords),
            ],
            'content_mode' => ['nullable', 'string', 'in:text,html'],
            'category' => ['nullable', 'string', 'max:50'],
            'is_notice' => ['nullable', 'boolean'],
            'is_secret' => ['nullable', 'boolean'],
            'status' => ['nullable', 'string', Rule::in($allowedStatuses)],
            'attachment_ids' => ['nullable', 'array'],
            'attachment_ids.*' => ['integer', 'min:1'],
            // temp_key는 게시판 존재 여부와 무관하게 항상 허용 (UUID·7.0.x 화면 꼴만 — 저장 경로에 들어간다, ValidatesTempKey)
            'temp_key' => $this->tempKeyRules(),
            // 비회원 소유권 확인용 — 판정은 컨트롤러(canModifyPost), 여기서는 형식만 닫는다 (배열 주입 422)
            'password' => ['nullable', 'string', 'min:4'],
            'verification_token' => ['nullable', 'string', 'max:255'],
        ];

        // 링크·첨부 설명 — 수정은 저장된 링크 수까지 상한을 넓힌다(S15)
        $postId = $this->route('id');
        $rules += $this->postLinkRules($board, is_numeric($postId) ? (int) $postId : null, $this->canWriteLink((string) $slug));

        // 게시판이 정한 글 추가 항목 (요청 키 `post_fields.{항목 키}`)
        $rules += $this->postFieldRules($board, updating: true);

        // 비회원이 자기 글을 고치는 요청이면 작성자 항목(이메일 등)도 함께 고친다
        $rules += $this->guestFieldUpdateRules($board, $this->postBeingUpdated($board), GuestAuthorFields::SURFACE_POST);

        // 훅: 모듈/플러그인이 validation rules를 동적으로 추가할 수 있도록 필터 제공
        return HookManager::applyFilters('sirsoft-board.user_post.update_validation_rules', $rules, $this);
    }

    /**
     * 검증 오류 메시지 커스터마이징
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->guestFieldUpdateTexts('messages', app(BoardRepositoryInterface::class)->findBySlug((string) $this->route('slug')), GuestAuthorFields::SURFACE_POST)
            + $this->postFieldTexts('messages') + $this->postLinkMessages() + [
                'title.required' => __('sirsoft-board::validation.post.title.required'),
                'title.min' => __('sirsoft-board::validation.post.title.min'),
                'title.max' => __('sirsoft-board::validation.post.title.max'),
                'content.required' => __('sirsoft-board::validation.post.content.required'),
                'content.min' => __('sirsoft-board::validation.post.content.min'),
                'content.max' => __('sirsoft-board::validation.post.content.max'),
                'category.max' => __('sirsoft-board::validation.post.category.max'),
                'status.in' => __('sirsoft-board::validation.post.status.in'),
            ];
    }

    /**
     * 검증할 필드의 이름을 커스터마이징
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->guestFieldUpdateTexts('attributes', app(BoardRepositoryInterface::class)->findBySlug((string) $this->route('slug')), GuestAuthorFields::SURFACE_POST)
            + $this->postFieldTexts('attributes') + $this->postLinkAttributes() + [
                'title' => __('sirsoft-board::validation.attributes.post.title'),
                'content' => __('sirsoft-board::validation.attributes.post.content'),
                'content_mode' => __('sirsoft-board::validation.attributes.post.content_mode'),
                'category' => __('sirsoft-board::validation.attributes.post.category'),
                'is_notice' => __('sirsoft-board::validation.attributes.post.is_notice'),
                'is_secret' => __('sirsoft-board::validation.attributes.post.is_secret'),
                'status' => __('sirsoft-board::validation.attributes.post.status'),
            ];
    }

    /**
     * 필드 단위 규칙으로 판정할 수 없는 첨부 총합을 검증합니다.
     *
     * 수정은 이미 연결된 첨부와 합산해 판정합니다.
     *
     * @param  Validator  $validator  검증기
     * @return void
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $board = app(BoardRepositoryInterface::class)->findBySlug((string) $this->route('slug'));
            $postId = $this->route('id');
            $this->validateAttachmentTotal($validator, $board, is_numeric($postId) ? (int) $postId : null);
            $this->validateHtmlPermission($validator, (string) $this->route('slug'), false, is_numeric($postId) ? (int) $postId : null);
        });
    }
}
