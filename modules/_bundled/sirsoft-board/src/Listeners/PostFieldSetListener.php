<?php

namespace Modules\Sirsoft\Board\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use App\Fields\FieldRegistry;
use App\Models\FieldDefinition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Board\Enums\BoardOrderBy;
use Modules\Sirsoft\Board\Fields\PostFieldFiles;
use Modules\Sirsoft\Board\Fields\PostFields;
use Modules\Sirsoft\Board\Fields\PostFieldSetCatalog;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;
use Modules\Sirsoft\Board\Services\BoardService;

/**
 * 게시판마다 글 추가 항목 집합을 등록하고, 항목 관리 요청에 게시판의 규칙을 더합니다.
 *
 * 항목을 만들고 고치고 지우는 화면과 API 는 코어(`/api/admin/field-sets/{집합}/fields`)가 맡는다. 여기서는 집합을
 * 알리고, 게시판당 개수 상한과 목록 표시 상한을 요청 규칙에 얹고, 지운 항목이 기본 정렬이던 게시판을 되돌린다.
 */
class PostFieldSetListener implements HookListenerInterface
{
    /**
     * 이 리스너가 구독하는 훅 정의를 반환합니다.
     *
     * @return array<string, array<string, mixed>> 훅 이름 => 구독 설정
     */
    public static function getSubscribedHooks(): array
    {
        return [
            'core.field.filter_sets' => ['method' => 'registerSets', 'type' => 'filter', 'priority' => 10],
            'core.field_definition.store_validation_rules' => ['method' => 'storeRules', 'type' => 'filter', 'priority' => 10],
            'core.field_definition.update_validation_rules' => ['method' => 'updateRules', 'type' => 'filter', 'priority' => 10],
            'core.field_definition.filter_values_count' => ['method' => 'countFilePosts', 'type' => 'filter', 'priority' => 10],
            'core.field_definition.after_delete' => ['method' => 'resetBoardOrder', 'type' => 'action', 'priority' => 10, 'sync' => true],
        ];
    }

    /**
     * 기본 핸들러 (미사용, 훅마다 정한 메서드에서 처리)
     *
     * @param  mixed  ...$args  훅 인수
     * @return void 반환값 없음
     */
    public function handle(...$args): void {}

    /**
     * 게시판마다 항목 집합을 등록합니다.
     *
     * @param  mixed  $sets  집합 식별자 => 집합
     * @return mixed 게시판 집합을 더한 목록
     */
    public function registerSets(mixed $sets): mixed
    {
        if (! is_array($sets)) {
            return $sets;
        }

        try {
            return $sets + app(PostFieldSetCatalog::class)->all();
        } catch (\Throwable $e) {
            // 설치 전이나 마이그레이션 중에는 게시판 표가 없다 — 항목 등록소 전체가 멈추지 않게 건너뛴다
            Log::debug('글 추가 항목: 게시판 목록을 읽지 못했습니다', ['error' => $e->getMessage()]);

            return $sets;
        }
    }

    /**
     * 항목 추가 요청에 게시판당 개수 상한과 목록 표시 상한을 더합니다.
     *
     * @param  mixed  $rules  검증 규칙
     * @param  mixed  $request  요청
     * @return mixed 규칙
     */
    public function storeRules(mixed $rules, mixed $request = null): mixed
    {
        $set = $this->postFieldSetOf($rules, $request);
        if ($set === null) {
            return $rules;
        }

        $max = (int) config('sirsoft-board.limits.post_fields_max', 20);
        $rules['key'][] = function (string $attribute, mixed $value, \Closure $fail) use ($set, $max): void {
            if (app(FieldRegistry::class)->forSet($set)->count() >= $max) {
                $fail(__('sirsoft-board::validation.post_fields.max_fields', ['max' => $max]));
            }
        };

        return $this->withCommonRules($rules, $set, null);
    }

    /**
     * 항목 수정 요청에 목록 표시 상한을 더합니다.
     *
     * @param  mixed  $rules  검증 규칙
     * @param  mixed  $request  요청
     * @return mixed 규칙
     */
    public function updateRules(mixed $rules, mixed $request = null): mixed
    {
        $set = $this->postFieldSetOf($rules, $request);

        return $set === null ? $rules : $this->withCommonRules($rules, $set, (int) $request->route('field'));
    }

    /**
     * 파일 항목의 값이 든 글 수를 셉니다 (삭제 창의 안내 — 값 테이블에는 행이 없다).
     *
     * @param  mixed  $count  코어가 센 수
     * @param  mixed  $definition  항목
     * @return mixed 글 수
     */
    public function countFilePosts(mixed $count, mixed $definition = null): mixed
    {
        $boardId = $definition instanceof FieldDefinition ? PostFields::boardIdOf((string) $definition->field_set) : null;

        return $boardId !== null && app(PostFieldFiles::class)->isFile($definition)
            ? app(PostFieldFiles::class)->postsCount($boardId, (string) $definition->key)
            : $count;
    }

    /**
     * 지운 항목의 파일을 파기하고, 그 항목이 게시판의 기본 정렬이었으면 작성일 최신순으로 되돌립니다.
     *
     * @param  mixed  $definition  지운 항목의 사본
     * @return void 반환값 없음
     */
    public function resetBoardOrder(mixed $definition): void
    {
        $boardId = $definition instanceof FieldDefinition ? PostFields::boardIdOf((string) $definition->field_set) : null;
        if ($boardId === null) {
            return;
        }

        // 파일과 이미지의 값은 게시판 첨부라 코어가 지우지 못한다 (다른 유형이면 지울 것이 없다)
        app(PostFieldFiles::class)->purgeField($boardId, (string) $definition->key);

        $boards = app(BoardRepositoryInterface::class);
        $board = $boards->find($boardId);
        if ($board === null) {
            return;
        }

        if ($board->order_by === BoardOrderBy::Field && $board->order_field_key === $definition->key) {
            $boards->update($boardId, ['order_by' => BoardOrderBy::CreatedAt->value, 'order_direction' => 'DESC', 'order_field_key' => null]);
        }

        app(BoardService::class)->clearAllBoardCaches();
    }

    /**
     * 이 요청이 다루는 글 추가 항목 집합을 반환합니다.
     *
     * @param  mixed  $rules  검증 규칙
     * @param  mixed  $request  요청
     * @return string|null 집합 식별자 (글 추가 항목이 아니면 null)
     */
    private function postFieldSetOf(mixed $rules, mixed $request): ?string
    {
        if (! is_array($rules) || ! $request instanceof FormRequest) {
            return null;
        }

        $set = (string) $request->route('set');

        return PostFields::boardIdOf($set) === null ? null : $set;
    }

    /**
     * 추가와 수정이 함께 쓰는 규칙(중복 금지 받지 않음, 목록 표시 상한)을 더합니다.
     *
     * @param  array<string, mixed>  $rules  검증 규칙
     * @param  string  $set  집합 식별자
     * @param  int|null  $exceptId  세지 않을 항목 (수정 중인 항목)
     * @return array<string, mixed> 규칙
     */
    private function withCommonRules(array $rules, string $set, ?int $exceptId): array
    {
        $max = (int) config('sirsoft-board.limits.post_fields_list_max', 3);

        // 글 항목에는 중복 금지를 두지 않는다 — 지운 글의 값이 남아 새 글을 막는다
        $rules['constraints.unique'] = ['prohibited'];
        $rules['admin_list_column'][] = function (string $attribute, mixed $value, \Closure $fail) use ($set, $max, $exceptId): void {
            if (! filter_var($value, FILTER_VALIDATE_BOOLEAN)) {
                return;
            }

            $count = app(FieldRegistry::class)->forSet($set)
                ->filter(fn (FieldDefinition $definition) => $definition->admin_list_column && $definition->id !== $exceptId)
                ->count();
            if ($count >= $max) {
                $fail(__('sirsoft-board::validation.post_fields.max_list_fields', ['max' => $max]));
            }
        };

        return $rules;
    }
}
