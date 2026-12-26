<?php

namespace Modules\Sirsoft\Board\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Sirsoft\Board\Enums\PostTemplateContentMode;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\PostTemplate;
use Modules\Sirsoft\Board\Repositories\Contracts\PostTemplateRepositoryInterface;
use Modules\Sirsoft\Board\Support\PostTemplateHtml;

/**
 * 게시판 글쓰기 양식 서비스
 *
 * 게시판마다 양식을 두고, 그중 기본 양식 하나를 글쓰기 본문에 미리 깔아 줍니다.
 *
 * 기본 양식은 게시판당 최대 1개입니다 — DB 유니크 제약이 아니라 이 서비스가 한 트랜잭션에서
 * 보장합니다. 「NULL 다중 허용」 꼴의 유니크 인덱스를 만들지 않으려는 선택이고, 경합은 같은
 * 게시판 설정을 두 운영자가 같은 순간에 저장할 때뿐이라 마지막 저장이 이깁니다.
 */
class PostTemplateService
{
    /**
     * PostTemplateService 생성자
     *
     * @param  PostTemplateRepositoryInterface  $templates  양식 저장소
     */
    public function __construct(
        private readonly PostTemplateRepositoryInterface $templates,
    ) {}

    /**
     * 게시판의 양식 목록을 반환합니다.
     *
     * @param  Board  $board  게시판
     * @param  bool  $onlyActive  사용 중인 양식만 (사용자 글쓰기 응답은 true)
     * @return Collection<int, PostTemplate> 표시 순서대로 정렬된 양식 목록
     */
    public function listFor(Board $board, bool $onlyActive = false): Collection
    {
        return $this->templates->getByBoardId((int) $board->id, $onlyActive);
    }

    /**
     * 게시판에 속한 양식 한 개를 찾습니다.
     *
     * @param  Board  $board  게시판
     * @param  int  $id  양식 ID
     * @return PostTemplate|null 양식 (다른 게시판 것이면 null)
     */
    public function findFor(Board $board, int $id): ?PostTemplate
    {
        return $this->templates->findForBoard((int) $board->id, $id);
    }

    /**
     * 양식을 만듭니다.
     *
     * @param  Board  $board  게시판
     * @param  array<string, mixed>  $data  검증된 입력
     * @return PostTemplate 만든 양식
     *
     * @throws ValidationException 게시판당 상한을 넘은 경우
     */
    public function create(Board $board, array $data): PostTemplate
    {
        $max = $this->maxPerBoard();

        if ($this->templates->countByBoardId((int) $board->id) >= $max) {
            throw ValidationException::withMessages([
                'name' => __('sirsoft-board::validation.post_template.max', ['max' => $max]),
            ]);
        }

        return DB::transaction(function () use ($board, $data) {
            $attributes = $this->attributesFrom($data, null);
            $attributes['board_id'] = $board->id;
            $attributes['created_by'] = Auth::id();
            $attributes['updated_by'] = Auth::id();

            $template = $this->templates->create($attributes);

            if ($template->is_default) {
                $this->templates->demoteOtherDefaults((int) $board->id, (int) $template->id);
            }

            return $template;
        });
    }

    /**
     * 양식을 고칩니다.
     *
     * @param  PostTemplate  $template  대상 양식
     * @param  array<string, mixed>  $data  검증된 입력 (보내지 않은 키는 바꾸지 않는다)
     * @return PostTemplate 고친 양식
     */
    public function update(PostTemplate $template, array $data): PostTemplate
    {
        return DB::transaction(function () use ($template, $data) {
            $attributes = $this->attributesFrom($data, $template);
            $attributes['updated_by'] = Auth::id();

            $saved = $this->templates->update($template, $attributes);

            if ($saved->is_default) {
                $this->templates->demoteOtherDefaults((int) $saved->board_id, (int) $saved->id);
            }

            return $saved;
        });
    }

    /**
     * 양식을 지웁니다.
     *
     * 기본 양식을 지우면 그 게시판에 기본 양식이 없는 상태가 됩니다 — 허용합니다.
     * 그 뒤 글쓰기 본문은 종전처럼 빈 값입니다.
     *
     * @param  PostTemplate  $template  대상 양식
     * @return void
     */
    public function delete(PostTemplate $template): void
    {
        $this->templates->delete($template);
    }

    /**
     * 게시판의 양식을 모두 지웁니다 (게시판 삭제용).
     *
     * 마이그레이션의 FK cascade 는 안전망이고, 삭제는 서비스에서 명시로 합니다 —
     * DB cascade 에 기대면 어느 지점이 자식 행을 지우는지 코드에서 읽히지 않습니다.
     *
     * @param  int  $boardId  게시판 ID
     * @return int 지운 행 수
     */
    public function deleteByBoardId(int $boardId): int
    {
        return $this->templates->deleteByBoardId($boardId);
    }

    /**
     * 글쓰기 본문에 깔 기본 양식의 본문과 모드를 반환합니다.
     *
     * 기본 양식이 없거나 꺼져 있으면 빈 본문입니다 — 종전 동작과 같습니다.
     *
     * @param  Board  $board  게시판
     * @return array{content: string, content_mode: string} 본문과 모드
     */
    public function defaultContentFor(Board $board): array
    {
        $template = $this->templates->findActiveDefault((int) $board->id);

        if ($template === null) {
            return ['content' => '', 'content_mode' => PostTemplateContentMode::Text->value];
        }

        return [
            'content' => (string) $template->content,
            'content_mode' => $this->modeValue($template->content_mode),
        ];
    }

    /**
     * 게시판 복사 시 양식을 새 행으로 복제합니다.
     *
     * 원본과 독립입니다 — 복사한 게시판의 양식을 고쳐도 원본 게시판의 양식은 그대로입니다.
     *
     * @param  Board  $from  원본 게시판
     * @param  Board  $to  대상 게시판
     * @return int 복제한 행 수
     */
    public function copyTo(Board $from, Board $to): int
    {
        $templates = $this->listFor($from);

        if ($templates->isEmpty()) {
            return 0;
        }

        $relocation = app(PostRelocationService::class);

        return DB::transaction(function () use ($templates, $from, $to, $relocation) {
            $copied = 0;

            foreach ($templates as $template) {
                $this->templates->create([
                    'board_id' => $to->id,
                    'name' => $template->name,
                    // 원본은 이미 저장 단계에서 걸러진 값이라 다시 거르지 않는다. 본문 그림은 새 게시판 폴더로 복제하고
                    // 주소를 바꾼다 — 원 게시판을 지워도 복사본 양식의 그림이 남는다(1.3.3 결함 ⑦)
                    'content' => $relocation->copyTemplateMedia($template->content, $from, $to),
                    'content_mode' => $this->modeValue($template->content_mode),
                    'is_default' => (bool) $template->is_default,
                    'is_active' => (bool) $template->is_active,
                    'sort_order' => (int) $template->sort_order,
                    'created_by' => Auth::id(),
                    'updated_by' => Auth::id(),
                ]);
                $copied++;
            }

            return $copied;
        });
    }

    /**
     * 게시판당 양식 개수 상한을 반환합니다.
     *
     * @return int 상한
     */
    public function maxPerBoard(): int
    {
        return (int) config('sirsoft-board.limits.post_template_max', 20);
    }

    /**
     * 검증된 입력을 저장 속성으로 바꿉니다.
     *
     * HTML 양식의 본문은 저장 전에 코어 저장 규칙으로 거릅니다 — 양식 본문은 그 게시판에
     * 글을 쓰는 모든 사람의 글쓰기 화면에 깔립니다.
     *
     * @param  array<string, mixed>  $data  검증된 입력
     * @param  PostTemplate|null  $existing  수정 대상 (없으면 생성)
     * @return array<string, mixed> 저장 속성
     */
    private function attributesFrom(array $data, ?PostTemplate $existing): array
    {
        $attributes = [];

        if (array_key_exists('name', $data)) {
            $attributes['name'] = $data['name'];
        }

        // 본문을 거를 모드는 「이번에 저장되는 모드」다 — 모드만 바꾸는 요청(본문 미전송)에서는
        // 기존 본문을 다시 거르지 않고, 본문을 바꾸는 요청에서는 새 모드로 거른다.
        $mode = array_key_exists('content_mode', $data) && $data['content_mode'] !== null
            ? $this->modeValue($data['content_mode'])
            : $this->modeValue($existing?->content_mode);

        if (array_key_exists('content_mode', $data) && $data['content_mode'] !== null) {
            $attributes['content_mode'] = $mode;
        }

        if (array_key_exists('content', $data)) {
            $attributes['content'] = $mode === PostTemplateContentMode::Html->value
                ? PostTemplateHtml::sanitize((string) $data['content'])
                : (string) $data['content'];
        }

        foreach (['is_default', 'is_active'] as $flag) {
            if (array_key_exists($flag, $data) && $data[$flag] !== null) {
                $attributes[$flag] = (bool) $data[$flag];
            }
        }

        if (array_key_exists('sort_order', $data) && $data['sort_order'] !== null) {
            $attributes['sort_order'] = (int) $data['sort_order'];
        }

        return $attributes;
    }

    /**
     * 본문 형태 값을 문자열로 정규화합니다.
     *
     * @param  mixed  $mode  Enum 또는 문자열
     * @return string text 또는 html
     */
    private function modeValue(mixed $mode): string
    {
        if ($mode instanceof PostTemplateContentMode) {
            return $mode->value;
        }

        return PostTemplateContentMode::isValid((string) $mode)
            ? (string) $mode
            : PostTemplateContentMode::Text->value;
    }
}
