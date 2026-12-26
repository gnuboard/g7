<?php

namespace Modules\Sirsoft\Board\Http\Requests;

use App\Extension\HookManager;
use App\Models\FieldDefinition;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Board\Fields\PostFieldFiles;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ProvidesFallbackRuleMessages;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ResolvesAllowedExtensions;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ValidatesAttachmentCount;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ValidatesTempKey;
use Modules\Sirsoft\Board\Models\Attachment;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;

/**
 * 게시판 첨부파일 업로드 요청 검증
 *
 * 첨부 개수 상한은 게시글 작성 Request 들과 같이 여기서도 선차단한다 — 최종 불변조건은
 * `AttachmentService::assertAttachmentCountWithin()` 이 담당하지만(모든 경로가 지나는
 * SSoT), 요청 계층에서 막으면 다른 검증 오류와 같은 422 필드 오류 형태로 돌아가 업로더가
 * 응답을 분기하지 않아도 된다. 두 계층은 합산 기준·우선순위가 동일하므로 판정이 갈리지 않는다.
 */
class UploadAttachmentRequest extends FormRequest
{
    use ProvidesFallbackRuleMessages;
    use ResolvesAllowedExtensions;
    use ValidatesAttachmentCount;
    use ValidatesTempKey;

    /**
     * 요청 권한 확인
     *
     * @return bool 항상 true (권한은 미들웨어에서 검증)
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 검증 규칙
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $slug = $this->route('slug');
        $board = app(BoardRepositoryInterface::class)->findBySlug((string) $slug);

        // 게시판이 없으면 기본 규칙 반환
        if (! $board) {
            return [
                'file' => ['required', 'file'],
                'post_id' => ['nullable', 'integer', 'min:1'],
                'collection' => ['sometimes', 'string', 'max:100', Rule::notIn(Attachment::RESERVED_COLLECTIONS)],
                'temp_key' => $this->tempKeyRules(),
            ];
        }

        // 게시판 값이 비어 있으면(null 또는 []) 모듈 기본값으로 폴백한다.
        // 빈 배열을 그대로 쓰면 'extensions:' 빈 규칙이 되어 전 파일이 거부된다.
        $defaults = g7_module_settings('sirsoft-board', 'basic_defaults', []);

        // 게시판 설정을 기반으로 한 검증 규칙 — 용량도 게시글 저장 검증(StorePostRequest)과 같은 폴백 체인을 쓴다
        $maxSizeMB = $this->resolveMaxFileSizeMB($board->max_file_size, $defaults);
        $maxSizeKB = $maxSizeMB * 1024;
        $allowedExtensions = $this->resolveAllowedExtensions(
            $board->allowed_extensions,
            $defaults['allowed_extensions'] ?? null
        );

        // 이름 확장자와 내용 추론 확장자가 모두 허용 목록에 들어야 통과 (코어 첨부와 같은 기준)
        $rules = [
            'file' => ['required', 'file', 'max:'.$maxSizeKB, ...$this->attachmentFileTypeRules($allowedExtensions)],
            'post_id' => ['nullable', 'integer', 'min:1'],
            'collection' => ['sometimes', 'string', 'max:100', Rule::notIn(Attachment::RESERVED_COLLECTIONS)],
            'temp_key' => $this->tempKeyRules(),
        ];

        // 글 추가 항목의 파일 — 확장자, 크기는 게시판이 아니라 항목의 제한을 따른다. 글에는 저장할 때 잇는다
        if ($this->filled('field_key')) {
            $field = $this->postField($board);
            $rules['field_key'] = ['required', 'string', 'max:50', function (string $attribute, mixed $value, Closure $fail) use ($field): void {
                if ($field === null) {
                    $fail(__('sirsoft-board::validation.post_fields.not_file_field'));
                }
            }];
            $rules['post_id'] = ['prohibited'];
            $rules['temp_key'] = ['required', ...array_values(array_diff((array) $rules['temp_key'], ['nullable', 'sometimes']))];
            if ($field !== null) {
                $type = app(PostFieldFiles::class)->typeOf($field);
                $rules['file'] = [...$type->uploadRules($field), ...$this->attachmentFileTypeRules($type->allowedExtensions($field))];
            }
        }

        // 모듈/플러그인이 validation rules를 동적으로 추가할 수 있도록 훅 제공
        return HookManager::applyFilters('sirsoft-board.attachment.upload_validation_rules', $rules, $this);
    }

    /**
     * 검증 메시지
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        $slug = $this->route('slug');
        $board = app(BoardRepositoryInterface::class)->findBySlug((string) $slug);

        $field = $board === null ? null : $this->postField($board);
        $maxSizeMB = $field !== null
            ? app(PostFieldFiles::class)->typeOf($field)->maxSizeMb($field)
            : $this->resolveMaxFileSizeMB(
                $board?->max_file_size,
                g7_module_settings('sirsoft-board', 'basic_defaults', [])
            );

        return [
            'file.required' => __('sirsoft-board::validation.attachment.file_required'),
            'file.file' => __('sirsoft-board::validation.attachment.file_invalid'),
            'file.max' => __('sirsoft-board::validation.attachment.file_max', ['max' => $maxSizeMB]),
            'file.extensions' => __('sirsoft-board::validation.attachment.file_mimes'),
            'post_id.required' => __('sirsoft-board::validation.attachment.post_id_required'),
            'post_id.integer' => __('sirsoft-board::validation.attachment.post_id_invalid'),
            // 예약 컬렉션(본문 미디어)은 전용 업로드로만 올린다 — 일반 첨부로 올려 개수 상한을 피하지 못하게
            'collection.not_in' => __('sirsoft-board::validation.attachment.collection_reserved'),
        ];
    }

    /**
     * 파일을 올리는 글 추가 항목을 반환합니다.
     *
     * @param  Board  $board  게시판
     * @return FieldDefinition|null 사용 중인 파일 항목 (일반 첨부이거나 파일 항목이 아니면 null)
     */
    private function postField(Board $board): ?FieldDefinition
    {
        return $this->filled('field_key') && is_string($this->input('field_key'))
            ? app(PostFieldFiles::class)->find($board, $this->input('field_key'))
            : null;
    }

    /**
     * 업로드 용량 상한(MB)을 결정합니다.
     *
     * 게시판 값이 비어 있으면(null — 기본값 따름) 게시판 환경설정 기본값, 그것도 없으면 10MB.
     * 게시글 저장 검증(StorePostRequest)과 같은 체인이라 두 단계의 상한이 갈리지 않는다.
     *
     * @param  mixed  $boardValue  게시판의 max_file_size (MB, null 허용)
     * @param  mixed  $defaults  게시판 환경설정 basic_defaults
     * @return int 용량 상한 (MB)
     */
    private function resolveMaxFileSizeMB(mixed $boardValue, mixed $defaults): int
    {
        return (int) ($boardValue ?? (is_array($defaults) ? ($defaults['max_file_size'] ?? null) : null) ?? 10);
    }

    /**
     * 첨부 개수 상한을 선차단합니다.
     *
     * @param  Validator  $validator  검증기
     * @return void
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            // 필드 규칙(용량·확장자)이 이미 걸린 요청에는 개수 판정을 덧붙이지 않는다 —
            // 파일 자체가 거부될 요청까지 상한 초과로 보고하면 원인이 뒤바뀐다.
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $postId = $this->input('post_id');
            $board = app(BoardRepositoryInterface::class)->findBySlug((string) $this->route('slug'));
            $field = $board === null ? null : $this->postField($board);

            if ($field !== null) {
                // 항목 파일은 게시판 첨부 개수가 아니라 항목의 최대 개수로 본다 (이미 글에 있는 파일과의 합은 저장 때 본다)
                $files = app(PostFieldFiles::class);
                $max = $files->typeOf($field)->maxCount($field);
                if ($files->countAfterSave($board, $field, null, (string) $this->input('temp_key')) >= $max) {
                    $validator->errors()->add('file', trans_choice('sirsoft-board::validation.post_fields.max_files', $max, ['max' => $max]));
                }

                return;
            }

            $this->assertSingleAttachmentSlotAvailable(
                $board,
                $postId !== null && $postId !== '' ? (int) $postId : null,
                $this->input('temp_key')
            );
        });
    }

    /**
     * 검증 전 데이터 준비
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        // query string으로 전달된 temp_key, post_id를 body로 merge
        $this->merge([
            'collection' => $this->collection ?? 'attachments',
            'temp_key' => $this->query('temp_key') ?? $this->temp_key,
            'post_id' => $this->query('post_id') ?? $this->post_id,
            'field_key' => $this->query('field_key') ?? $this->field_key,
        ]);
    }
}
