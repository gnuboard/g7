<?php

namespace Modules\Sirsoft\Board\Fields;

use App\Contracts\Repositories\FieldDefinitionRepositoryInterface;
use App\Contracts\Repositories\FieldValueRepositoryInterface;
use App\Fields\FieldContext;
use App\Fields\FieldFormSchema;
use App\Fields\FieldRegistry;
use App\Fields\FieldRuleFactory;
use App\Fields\FieldSet;
use App\Fields\FieldSetRegistry;
use App\Fields\FieldValueService;
use App\Models\FieldDefinition;
use App\Models\FieldValue;
use App\Models\User;
use App\Services\FieldDefinitionService;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Board\Enums\BoardOrderBy;
use Modules\Sirsoft\Board\Models\Attachment;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Rules\PostFieldFilesRule;

/**
 * 게시판별 글 추가 항목 창구 (항목 집합 `sirsoft-board.post_fields.{게시판 ID}`).
 *
 * 운영자가 게시판마다 따로 정한 입력 항목(행사일, 지역, 참가비 등)을 다룬다. 게시판마다 항목 집합이 하나씩 있고,
 * 항목의 정의와 값은 코어 항목 엔진의 표를 그대로 쓴다.
 *
 * | 무엇 | 어디에 |
 * | --- | --- |
 * | 요청 키 | `post_fields.{항목 키}` (회원, 비회원, 관리자의 글 작성과 수정) |
 * | 값 저장 | 공용 값 테이블. 소유자 종류 `board_post` |
 * | 목록 표시, 검색 대상 | 항목 정의의 `admin_list_column`, `admin_searchable` |
 * | 기본 정렬 | `boards.order_by = field` 와 `boards.order_field_key` |
 *
 * 값은 작성자가 쓴 글 내용이다. 응답에 실을 때는 본문과 같은 게이트(`Support\PostContentGate`)를 지난 글에만 싣는다.
 * 비회원 작성자 항목(`GuestAuthorFields`)은 작성자 개인정보라 이 집합과 따로 둔다.
 *
 * @since 1.3.3
 */
class PostFields
{
    /** 항목 집합 식별자의 앞부분 (뒤에 게시판 ID 가 붙는다) */
    public const SET_PREFIX = 'sirsoft-board.post_fields.';

    /** 요청 묶음 키 */
    public const BUNDLE = 'post_fields';

    /** 표면: 글 작성과 수정 */
    public const SURFACE = 'post_write';

    /** 값 소유자 종류: 글 */
    public const OWNER_POST = GuestAuthorFields::OWNER_POST;

    /** 검색 대상과 정렬 기준에서 항목을 가리키는 앞부분 (`field:{항목 키}`) */
    public const QUERY_PREFIX = 'field:';

    /** 받는 항목 유형 (주소는 글쓰기 입력 부품이 그리지 않는다. 파일과 이미지의 값은 게시판 첨부다 — {@see PostFieldFiles}) */
    public const ALLOWED_TYPES = [
        'text', 'textarea', 'number', 'boolean', 'date', 'datetime', 'date_range',
        'phone', 'email', 'url', 'choice', 'multi_choice', 'file', 'image',
    ];

    /** 정렬 기준으로 쓸 수 있는 유형 => 값 테이블의 정렬 칸 */
    public const SORT_COLUMNS = [
        'text' => 'value_index',
        'number' => 'value_number',
        'date' => 'value_date',
        'datetime' => 'value_date',
        'choice' => 'value_index',
        'boolean' => 'value_index',
        'phone' => 'value_index',
        'email' => 'value_index',
    ];

    /**
     * @param  FieldRegistry  $registry  항목 등록소
     * @param  FieldSetRegistry  $sets  항목 집합 등록소
     * @param  FieldRuleFactory  $ruleFactory  항목 검증 규칙 팩토리
     * @param  FieldValueService  $valueService  항목 값 서비스
     * @param  FieldFormSchema  $schema  화면용 항목 계약
     * @param  FieldValueRepositoryInterface  $valueRepository  항목 값 저장소 (여러 글의 값 파기)
     * @param  FieldDefinitionRepositoryInterface  $definitionRepository  항목 정의 저장소 (모듈 제거 때의 정리)
     * @param  PostFieldFiles  $files  파일과 이미지 항목의 값
     */
    public function __construct(
        protected FieldRegistry $registry,
        protected FieldSetRegistry $sets,
        protected FieldRuleFactory $ruleFactory,
        protected FieldValueService $valueService,
        protected FieldFormSchema $schema,
        protected FieldValueRepositoryInterface $valueRepository,
        protected FieldDefinitionRepositoryInterface $definitionRepository,
        protected PostFieldFiles $files,
    ) {}

    // ==========================================
    // 집합
    // ==========================================

    /**
     * 게시판의 항목 집합 식별자를 반환합니다.
     *
     * @param  Board|int  $board  게시판 또는 게시판 ID
     * @return string 집합 식별자
     */
    public static function setKey(Board|int $board): string
    {
        return self::SET_PREFIX.($board instanceof Board ? (int) $board->getKey() : $board);
    }

    /**
     * 집합 식별자가 가리키는 게시판 ID 를 반환합니다.
     *
     * @param  string  $setKey  집합 식별자
     * @return int|null 게시판 ID (글 추가 항목 집합이 아니면 null)
     */
    public static function boardIdOf(string $setKey): ?int
    {
        if (! str_starts_with($setKey, self::SET_PREFIX)) {
            return null;
        }

        $id = substr($setKey, strlen(self::SET_PREFIX));

        return ctype_digit($id) ? (int) $id : null;
    }

    /**
     * 게시판마다 항목 집합을 하나씩 만들어 반환합니다.
     *
     * @param  array<int, int>  $boardIds  게시판 ID 목록
     * @return array<string, FieldSet> 집합 식별자 => 집합
     */
    public static function fieldSets(array $boardIds): array
    {
        $sets = [];
        foreach ($boardIds as $boardId) {
            $key = self::setKey((int) $boardId);
            $sets[$key] = new FieldSet(
                key: $key,
                ownerType: 'module',
                ownerIdentifier: 'sirsoft-board',
                label: 'sirsoft-board::admin.post_fields.set_label',
                ownerTypes: [self::OWNER_POST],
                surfaces: [self::SURFACE],
                allowedTypes: self::ALLOWED_TYPES,
                // 집합이 게시판마다 생겨 다른 확장이 미리 선언할 수 없다
                acceptsContributions: false,
                allowsCustom: true,
                readPermission: 'sirsoft-board.boards.read',
                managePermission: 'sirsoft-board.boards.update',
                bundleKey: self::BUNDLE,
            );
        }

        return $sets;
    }

    // ==========================================
    // 항목 정의
    // ==========================================

    /**
     * 게시판이 사용 중인 항목을 순서대로 반환합니다.
     *
     * @param  Board|int  $board  게시판 또는 게시판 ID
     * @return Collection<int, FieldDefinition> 사용 중인 항목
     */
    public function definitionsFor(Board|int $board): Collection
    {
        return $this->registry->active(self::setKey($board));
    }

    /**
     * 게시판에 만든 항목 수를 반환합니다 (꺼 둔 항목도 센다).
     *
     * @param  Board|int  $board  게시판 또는 게시판 ID
     * @return int 항목 수
     */
    public function countDefinitions(Board|int $board): int
    {
        return $this->registry->forSet(self::setKey($board))->count();
    }

    /**
     * 게시판에 만든 항목의 유형을 키별로 반환합니다 (꺼 둔 항목도 싣는다).
     *
     * @param  Board|int  $board  게시판 또는 게시판 ID
     * @return array<string, mixed> 항목 키 => 유형
     */
    public function definitionTypes(Board|int $board): array
    {
        return $this->registry->forSet(self::setKey($board))->pluck('type', 'key')->all();
    }

    /**
     * 글 목록에 보일 항목을 반환합니다.
     *
     * @param  Board|int  $board  게시판 또는 게시판 ID
     * @return Collection<int, FieldDefinition> 목록 표시 항목
     */
    public function listDefinitions(Board|int $board): Collection
    {
        return $this->definitionsFor($board)->filter(fn (FieldDefinition $definition) => (bool) $definition->admin_list_column)->values();
    }

    /**
     * 게시판 안 검색의 대상으로 고를 수 있는 항목을 반환합니다.
     *
     * @param  Board|int  $board  게시판 또는 게시판 ID
     * @return Collection<int, FieldDefinition> 검색 대상 항목
     */
    public function searchDefinitions(Board|int $board): Collection
    {
        return $this->definitionsFor($board)->filter(fn (FieldDefinition $definition) => (bool) $definition->admin_searchable)->values();
    }

    /**
     * 정렬 기준으로 쓸 수 있는 항목을 반환합니다.
     *
     * @param  Board|int  $board  게시판 또는 게시판 ID
     * @return Collection<int, FieldDefinition> 정렬 가능 항목
     */
    public function sortableDefinitions(Board|int $board): Collection
    {
        return $this->definitionsFor($board)->filter(fn (FieldDefinition $definition) => isset(self::SORT_COLUMNS[$definition->type]))->values();
    }

    /**
     * 검색 대상 값(`field:{항목 키}`)이 가리키는 항목을 반환합니다.
     *
     * @param  Board|int  $board  게시판 또는 게시판 ID
     * @param  mixed  $searchField  검색 대상 값
     * @return FieldDefinition|null 이 게시판의 검색 대상 항목 (아니면 null)
     */
    public function searchDefinition(Board|int $board, mixed $searchField): ?FieldDefinition
    {
        $key = self::queryKey($searchField);

        return $key === null ? null : $this->searchDefinitions($board)->first(fn (FieldDefinition $definition) => $definition->key === $key);
    }

    /**
     * 정렬 기준 값(`field:{항목 키}`)이 가리키는 항목을 반환합니다.
     *
     * @param  Board|int  $board  게시판 또는 게시판 ID
     * @param  mixed  $orderBy  정렬 기준 값
     * @return FieldDefinition|null 이 게시판의 정렬 가능 항목 (아니면 null)
     */
    public function sortDefinition(Board|int $board, mixed $orderBy): ?FieldDefinition
    {
        $key = self::queryKey($orderBy);

        return $key === null ? null : $this->sortableDefinitions($board)->first(fn (FieldDefinition $definition) => $definition->key === $key);
    }

    /**
     * `field:{항목 키}` 모양의 값에서 항목 키를 꺼냅니다.
     *
     * @param  mixed  $value  검색 대상 또는 정렬 기준 값
     * @return string|null 항목 키 (그 모양이 아니면 null)
     */
    public static function queryKey(mixed $value): ?string
    {
        if (! is_string($value) || ! str_starts_with($value, self::QUERY_PREFIX)) {
            return null;
        }

        $key = substr($value, strlen(self::QUERY_PREFIX));

        return $key === '' ? null : $key;
    }

    /**
     * 게시판의 기본 정렬을 목록 쿼리가 쓰는 값으로 풉니다.
     *
     * 기본 정렬이 항목이면 `field:{항목 키}` 로, 그 항목이 지워졌거나 꺼졌으면 작성일 최신순으로 돌려준다.
     *
     * @param  Board  $board  게시판
     * @return array{order_by: string|null, order_direction: string|null} 정렬 기준과 방향
     */
    public function boardOrder(Board $board): array
    {
        $value = fn (mixed $setting): ?string => $setting instanceof \BackedEnum ? (string) $setting->value : ($setting === null ? null : (string) $setting);
        $orderBy = $value($board->order_by);

        if ($orderBy !== BoardOrderBy::Field->value) {
            return ['order_by' => $orderBy, 'order_direction' => $value($board->order_direction)];
        }

        $field = self::QUERY_PREFIX.$board->order_field_key;

        return $this->sortDefinition($board, $field) === null
            ? ['order_by' => BoardOrderBy::CreatedAt->value, 'order_direction' => 'desc']
            : ['order_by' => $field, 'order_direction' => $value($board->order_direction)];
    }

    /**
     * 검색어가 이름에 들어 있는 선택지의 저장 값을 반환합니다 (하나 선택, 예/아니오 항목의 검색).
     *
     * 값 테이블에는 선택지의 영문 값이 들어 있어 화면에 보이는 이름으로 찾으려면 먼저 값으로 바꿔야 한다.
     *
     * @param  FieldDefinition  $definition  항목 정의
     * @param  string  $keyword  검색어
     * @return array<int, string> 선택지의 저장 값
     */
    public function optionValuesMatching(FieldDefinition $definition, string $keyword): array
    {
        $labels = [];
        if ($definition->type === 'boolean') {
            $labels = ['1' => $this->valueService->display($definition, true), '0' => $this->valueService->display($definition, false)];
        } else {
            foreach ($definition->options ?? [] as $option) {
                if (is_array($option) && isset($option['value'])) {
                    $labels[(string) $option['value']] = FieldDefinition::localizeValue($option['label'] ?? null) ?? (string) $option['value'];
                }
            }
        }

        // 숫자로만 된 선택지 값은 배열 키에서 정수가 된다 — 문자열로 되돌려 비교한다
        return array_map('strval', array_keys(array_filter(
            $labels,
            fn ($label) => is_string($label) && mb_stripos($label, trim($keyword)) !== false,
        )));
    }

    // ==========================================
    // 글 작성과 수정
    // ==========================================

    /**
     * 글 작성, 수정 요청의 문맥을 만듭니다.
     *
     * @param  Board  $board  게시판
     * @param  Post|null  $owner  값의 소유자 글
     * @param  array<int, string>|null  $onlyKeys  다룰 항목 키 (null 이면 전부)
     * @return FieldContext 요청 문맥 (범위 키는 게시판 ID)
     */
    public function context(Board $board, ?Post $owner = null, ?array $onlyKeys = null): FieldContext
    {
        $actor = Auth::user();

        return new FieldContext(
            surface: self::SURFACE,
            owner: $owner,
            actor: $actor instanceof User ? $actor : null,
            scopeKey: (string) $board->getKey(),
            onlyKeys: $onlyKeys,
            extra: ['board' => $board],
        );
    }

    /**
     * 글 작성 또는 수정 요청에 더할 검증 규칙을 반환합니다.
     *
     * 수정 요청은 보내지 않은 항목의 저장값을 그대로 두므로, 값이 이미 있는 항목은 빼먹어도 필수 오류가 나지 않는다.
     * 값이 없는 필수 항목(나중에 추가한 항목)은 보내지 않았어도 오류다.
     *
     * @param  Board  $board  게시판
     * @param  Post|null  $post  수정하는 글 (작성이면 null)
     * @param  array<string, mixed>  $input  요청 데이터 (수정일 때 어느 항목을 보냈는지 본다)
     * @return array<string, array<int, mixed>> 요청 속성 경로 => 규칙
     */
    public function rules(Board $board, ?Post $post = null, array $input = []): array
    {
        $rules = $this->ruleFactory->rules(
            self::setKey($board),
            $this->context($board, $post, $post === null ? null : $this->keysToValidate($board, $post, $input)),
        );
        foreach ($this->definitionsFor($board) as $definition) {
            if (! $this->files->isFile($definition)) {
                continue;
            }
            $attribute = self::BUNDLE.'.'.$definition->key;
            unset($rules[$attribute]);
            // 올릴 권한이 없는 사람에게는 파일 칸이 보이지 않으므로 요구하지도 않는다
            if ($this->files->canUpload($board)) {
                $tempKey = $input['temp_key'] ?? null;
                $rules[$attribute] = [new PostFieldFilesRule(
                    $this->files->countAfterSave($board, $definition, $post, is_string($tempKey) ? $tempKey : null),
                    $this->files->typeOf($definition)->maxCount($definition),
                    (bool) $definition->required,
                )];
            }
        }
        if ($rules === []) {
            return [];
        }

        // 필수 항목이 있으면 묶음이 통째로 빠져도 항목별 필수 규칙이 오류를 낸다
        return [self::BUNDLE => ['nullable', 'array']] + $rules;
    }

    /**
     * 검증 오류 문구에 쓸 속성 이름을 반환합니다.
     *
     * @param  Board  $board  게시판
     * @return array<string, string> 요청 속성 경로 => 항목 이름
     */
    public function attributes(Board $board): array
    {
        $names = $this->ruleFactory->attributes(self::setKey($board), $this->context($board));

        return $names === [] ? [] : $names + [self::BUNDLE => __('sirsoft-board::admin.post_fields.set_label')];
    }

    /**
     * 운영자가 적은 형식 오류 문구를 반환합니다.
     *
     * @param  Board  $board  게시판
     * @return array<string, string> `{속성 경로}.regex` => 문구
     */
    public function messages(Board $board): array
    {
        return $this->ruleFactory->messages(self::setKey($board), $this->context($board));
    }

    /**
     * 글쓰기와 수정 화면이 입력 칸을 그릴 때 쓰는 항목 계약을 반환합니다 (게시판 응답의 `post_fields`).
     *
     * @param  Board  $board  게시판
     * @return array<int, array<string, mixed>> 항목 계약 (항목이 없으면 빈 배열)
     */
    public function formSchema(Board $board): array
    {
        $fields = $this->schema->forSurface(self::setKey($board), $this->context($board));
        $isFile = fn (array $field): bool => ($field['renderer'] ?? null) === 'file';

        return array_filter($fields, $isFile) === [] || $this->files->canUpload($board)
            ? $fields
            : array_values(array_filter($fields, fn (array $field) => ! $isFile($field)));
    }

    /**
     * 게시판 응답에 실을 목록 표시 항목과 검색 대상 항목을 반환합니다.
     *
     * @param  Board  $board  게시판
     * @return array{post_field_list: array<int, array{key: string, label: string, type: string}>, post_field_search: array<int, array{key: string, label: string}>} 목록 표시 항목과 검색 대상 항목
     */
    public function boardSummary(Board $board): array
    {
        return [
            'post_field_list' => $this->listDefinitions($board)
                ->map(fn (FieldDefinition $definition) => ['key' => $definition->key, 'label' => $this->labelOf($definition), 'type' => $definition->type])
                ->all(),
            'post_field_search' => $this->searchDefinitions($board)
                ->map(fn (FieldDefinition $definition) => ['key' => $definition->key, 'label' => $this->labelOf($definition)])
                ->all(),
        ];
    }

    /**
     * 정렬 기준으로 고를 수 있는 항목을 화면용 모양으로 반환합니다.
     *
     * @param  Board  $board  게시판
     * @return array<int, array{key: string, label: string}> 정렬 가능 항목
     */
    public function sortOptions(Board $board): array
    {
        return $this->sortableDefinitions($board)
            ->map(fn (FieldDefinition $definition) => ['key' => $definition->key, 'label' => $this->labelOf($definition)])
            ->all();
    }

    /**
     * 요청 데이터의 글 추가 항목 값을 저장합니다.
     *
     * 호출자가 글 저장과 같은 트랜잭션 안에서 부른다. 요청에 실리지 않은 항목의 값은 그대로 둔다.
     *
     * @param  Post  $post  방금 저장한 글
     * @param  Board  $board  게시판
     * @param  mixed  $input  요청의 `post_fields` 값 (항목 키 => 값)
     * @param  string|null  $tempKey  임시 업로드 키 (먼저 올린 항목 파일을 글에 잇는다)
     * @return array<string, array{old: mixed, new: mixed}> 바뀐 항목 키 => 이전 값과 새 값
     */
    public function store(Post $post, Board $board, mixed $input, ?string $tempKey = null): array
    {
        $this->files->link($post, $board, $tempKey);

        if (! is_array($input) || $input === []) {
            return [];
        }

        $set = self::setKey($board);
        $context = $this->context($board, $post);
        $parts = $this->valueService->partition($set, [self::BUNDLE => $input], $context);
        $fileKeys = $this->definitionsFor($board)->filter(fn (FieldDefinition $definition) => $this->files->isFile($definition))
            ->map(fn (FieldDefinition $definition) => $definition->key)->all();

        return $this->valueService->write($post, $set, array_diff_key($parts['values'], array_flip($fileKeys)), $context);
    }

    // ==========================================
    // 값 읽기
    // ==========================================

    /**
     * 글 여럿에 저장된 항목 값을 보기용으로 한 번에 읽습니다 (값 조회 쿼리 한 번).
     *
     * 비밀글, 블라인드, 삭제 글을 가리는 판정은 하지 않는다. 응답에 싣는 쪽이 본문 게이트를 거친다.
     *
     * @param  Collection<int, Post>  $posts  글 목록 (한 게시판의 글)
     * @param  Board|int  $board  게시판 또는 게시판 ID
     * @param  bool  $listOnly  목록 표시 항목만 읽을지 여부
     * @return array<int|string, array<int, array{key: string, label: string, type: string, value: mixed, display_value: string|null}>> 글 ID => 값 목록 (값이 없는 항목은 싣지 않는다)
     */
    public function valuesFor(Collection $posts, Board|int $board, bool $listOnly = false): array
    {
        $definitions = $listOnly ? $this->listDefinitions($board) : $this->definitionsFor($board);
        if ($definitions->isEmpty() || $posts->isEmpty()) {
            return [];
        }

        $result = [];
        $files = $this->files->read($posts, $definitions);
        $plain = $definitions->reject(fn (FieldDefinition $definition) => $this->files->isFile($definition))->values();
        $preloaded = $plain->isEmpty() ? [] : $this->valueService->preload($posts, self::setKey($board), $plain);
        foreach ($posts as $post) {
            $postId = $post->getKey();
            $values = $preloaded[$postId] ?? [];
            $rows = [];
            foreach ($definitions as $definition) {
                if ($this->files->isFile($definition)) {
                    $attachments = $files[$postId][$definition->key] ?? [];
                    if ($attachments !== []) {
                        // 값은 첨부 모델이다 — 응답이 본문 게이트를 지난 뒤 주소가 든 모양으로 바꾼다(비밀글은 서명 주소)
                        $rows[] = [
                            'key' => $definition->key,
                            'label' => $this->labelOf($definition),
                            'type' => $definition->type,
                            'value' => $attachments,
                            'display_value' => $this->files->display($attachments),
                        ];
                    }

                    continue;
                }
                $value = $values[$definition->key] ?? null;
                // 「아니오」는 필수 판정에서는 빈 값이지만 저장된 답이므로 보인다
                if ($value !== false && $this->valueService->isEmpty($definition, $value)) {
                    continue;
                }
                $rows[] = [
                    'key' => $definition->key,
                    'label' => $this->labelOf($definition),
                    'type' => $definition->type,
                    'value' => $value,
                    'display_value' => $this->valueService->display($definition, $value),
                ];
            }
            if ($rows !== []) {
                $result[$postId] = $rows;
            }
        }

        return $result;
    }

    /**
     * 수정 폼이 입력 칸에 채울 저장값을 반환합니다 (파일 항목은 올라가 있는 파일 목록).
     *
     * @param  Post  $post  글
     * @param  string|null  $signedPreviewSlug  미리보기 주소에 서명할 게시판 (비밀글처럼 서명 없는 주소가 막히는 글)
     * @return array<string, mixed> 항목 키 => 원값 (값이 없는 항목은 싣지 않는다)
     */
    public function formValues(Post $post, ?string $signedPreviewSlug = null): array
    {
        $set = self::setKey((int) $post->board_id);
        $definitions = $this->registry->active($set);
        [$fileDefinitions, $plain] = $definitions->partition(fn (FieldDefinition $definition) => $this->files->isFile($definition));
        $files = $this->files->read(new Collection([$post]), $fileDefinitions->values())[$post->getKey()] ?? [];

        return ($plain->isEmpty()
            ? []
            : array_filter($this->valueService->read($post, $set, $plain->values()), fn ($value) => $value !== null))
            + array_map(fn (array $attachments) => $this->files->describe($attachments, $signedPreviewSlug), $files);
    }

    /**
     * 본문 게이트를 지난 값 목록의 파일을 응답 모양으로 바꿉니다.
     *
     * @param  array<int, array<string, mixed>>  $rows  값 목록 ({@see valuesFor()})
     * @param  string|null  $signedPreviewSlug  미리보기 주소에 서명할 게시판 (비밀글처럼 서명 없는 주소가 막히는 글)
     * @return array<int, array<string, mixed>> 응답에 실을 값 목록
     */
    public function presentFiles(array $rows, ?string $signedPreviewSlug): array
    {
        return array_map(fn (array $row) => is_array($row['value'] ?? null) && ($row['value'][0] ?? null) instanceof Attachment
            ? ['value' => $this->files->describe($row['value'], $signedPreviewSlug)] + $row
            : $row, $rows);
    }

    // ==========================================
    // 정리와 복사
    // ==========================================

    /**
     * 글 여럿에 딸린 항목 값을 모두 파기합니다 (글을 영구히 지울 때).
     *
     * 소유자 ID 로 지우므로 비회원 작성자 항목의 값도 함께 지워진다. 글이 사라지는 자리에서만 부른다.
     *
     * @param  array<int, int>  $postIds  글 ID 목록
     * @return int 지운 값 행 수
     */
    public function purgeMany(array $postIds): int
    {
        return $postIds === [] ? 0 : $this->valueRepository->deleteForOwners(self::OWNER_POST, array_map('intval', $postIds));
    }

    /**
     * 게시판의 항목 정의를 모두 지웁니다 (게시판을 지울 때).
     *
     * @param  Board  $board  게시판
     * @return int 지운 항목 수
     */
    public function deleteDefinitions(Board $board): int
    {
        $service = app(FieldDefinitionService::class);
        $definitions = $this->registry->forSet(self::setKey($board));
        foreach ($definitions as $definition) {
            $service->delete($definition);
        }

        return $definitions->count();
    }

    /**
     * 모든 게시판의 글 추가 항목 정의와 값을 지웁니다 (모듈을 데이터까지 제거할 때).
     *
     * 게시판 표가 이미 없는 시점이라 집합 등록소를 거치지 않고 집합 이름의 앞부분으로 찾는다.
     *
     * @return int 지운 항목 수
     */
    public function deleteAllDefinitions(): int
    {
        $definitions = FieldDefinition::query()->where('field_set', 'like', self::SET_PREFIX.'%')->get();
        foreach ($definitions as $definition) {
            $this->valueRepository->deleteForDefinition((int) $definition->id);
            $this->definitionRepository->delete($definition);
        }

        return $definitions->count();
    }

    /**
     * 게시판의 항목 정의를 다른 게시판으로 복사합니다 (값과 글은 복사하지 않는다).
     *
     * @param  Board  $from  원본 게시판
     * @param  Board  $to  대상 게시판 (방금 만든 게시판)
     * @return int 복사한 항목 수
     */
    public function copyDefinitions(Board $from, Board $to): int
    {
        // 대상 게시판은 이 요청에서 방금 생겼다 — 앞서 모아 둔 집합 목록에는 없다
        $this->sets->flush();
        $set = $this->sets->get(self::setKey($to));
        if ($set === null) {
            return 0;
        }

        $service = app(FieldDefinitionService::class);
        $definitions = $this->registry->forSet(self::setKey($from));
        foreach ($definitions as $definition) {
            $copy = $service->create($set, array_intersect_key($definition->toArray(), array_flip([
                'key', 'type', 'name', 'description', 'placeholder', 'options', 'constraints', 'ui',
                'enabled', 'required', 'admin_list_column', 'admin_searchable',
            ])));

            // 만들기 경로는 순서를 맨 끝 값으로 새로 매기고 잠금·운영자 수정 기록을 받지 않는다 — 원본과 같은 순서·잠금이
            // 되게 그대로 옮긴다(1.3.3 결함 ⑦: 복사본의 항목 순서가 뒤섞이고 잠근 속성이 풀렸다).
            // 이 저장은 시스템 복사라 운영자 수정 기록(HasUserOverrides — 모델 이벤트와 쿼리 빌더 양쪽)을 쌓지 않는 시더
            // 문맥으로 저장한다. 쌓으면 순서 변경이 운영자 수정 `sort_order` 로 기록되어 원본의 수정 기록을 덮는다
            app()->instance('user_overrides.seeding', true);
            try {
                $this->definitionRepository->update($copy, [
                    'sort_order' => (int) $definition->sort_order,
                    'locks' => $definition->locks,
                    'user_overrides' => $definition->user_overrides,
                ]);
            } finally {
                app()->forgetInstance('user_overrides.seeding');
            }
        }
        $this->definitionRepository->forgetMemo();

        return $definitions->count();
    }

    // ==========================================
    // 글 이동과 복사
    // ==========================================

    /**
     * 두 게시판에 키와 유형이 모두 같은 항목을 찾습니다 (글을 옮기거나 복사할 때 값이 따라가는 항목).
     *
     * @param  Board  $from  원 게시판
     * @param  Board  $to  대상 게시판
     * @return array<string, FieldDefinition> 항목 키 => 대상 게시판의 항목 (사용을 끈 항목 포함)
     */
    public function sharedDefinitions(Board $from, Board $to): array
    {
        $types = $this->definitionTypes($from);
        $shared = [];
        foreach ($this->registry->forSet(self::setKey($to)) as $definition) {
            if (($types[$definition->key] ?? null) === $definition->type) {
                $shared[$definition->key] = $definition;
            }
        }

        return $shared;
    }

    /**
     * 옮긴 글들의 항목 값을 대상 게시판의 같은 항목에 잇습니다 (글 이동과 같은 트랜잭션 안에서 부른다).
     *
     * 대상 게시판에 키와 유형이 같은 항목이 없는 값은 지우지 않고 원 게시판의 항목에 남겨 둔다. 대상 게시판에서는 보이지 않고,
     * 글을 되돌려 놓으면 다시 보인다.
     *
     * @param  array<int, int>  $postIds  글 ID 목록
     * @param  Board  $from  원 게시판
     * @param  Board  $to  대상 게시판
     * @return int 이은 값 수
     */
    public function moveValues(array $postIds, Board $from, Board $to): int
    {
        $moved = 0;
        foreach ($this->sharedRows($postIds, $from, $to) as [$row, $target]) {
            $this->valueRepository->upsert((int) $target->id, self::OWNER_POST, (int) $row->owner_id, $this->valueColumns($row, (int) $target->id));
            $this->valueRepository->deleteOne((int) $row->field_definition_id, self::OWNER_POST, (int) $row->owner_id);
            $moved++;
        }

        return $moved;
    }

    /**
     * 글들의 항목 값을 복사본 글의 값으로 복제합니다 (대상 게시판에 키와 유형이 같은 항목만).
     *
     * @param  array<int, int>  $postIdMap  원본 글 ID => 복사본 글 ID
     * @param  Board  $from  원 게시판
     * @param  Board  $to  대상 게시판
     * @return int 복제한 값 수
     */
    public function copyValues(array $postIdMap, Board $from, Board $to): int
    {
        $copied = 0;
        foreach ($this->sharedRows(array_keys($postIdMap), $from, $to) as [$row, $target]) {
            $this->valueRepository->upsert((int) $target->id, self::OWNER_POST, $postIdMap[(int) $row->owner_id], $this->valueColumns($row, (int) $target->id));
            $copied++;
        }

        return $copied;
    }

    /**
     * 대상 게시판에 같은 항목이 없어 값이 보이지 않게 될 글을 찾습니다 (파일 항목은 부르는 쪽이 첨부로 판정한다).
     *
     * @param  array<int, int>  $postIds  글 ID 목록
     * @param  Board  $from  원 게시판
     * @param  Board  $to  대상 게시판
     * @return array<int, int> 글 ID 목록
     */
    public function postsWithUnsharedValues(array $postIds, Board $from, Board $to): array
    {
        $shared = $this->sharedDefinitions($from, $to);
        $ids = $this->registry->forSet(self::setKey($from))
            ->reject(fn (FieldDefinition $definition) => isset($shared[$definition->key]))
            ->map(fn (FieldDefinition $definition) => (int) $definition->id)->values()->all();

        return $ids === [] || $postIds === []
            ? []
            : $this->valueRepository->forOwners(self::OWNER_POST, $postIds, $ids)
                ->map(fn (FieldValue $row) => (int) $row->owner_id)->unique()->values()->all();
    }

    /**
     * 두 게시판이 함께 가진 항목의 값 행을 대상 항목과 짝지어 반환합니다.
     *
     * @param  array<int, int>  $postIds  글 ID 목록
     * @param  Board  $from  원 게시판
     * @param  Board  $to  대상 게시판
     * @return array<int, array{0: FieldValue, 1: FieldDefinition}> [값 행, 대상 항목] 목록
     */
    protected function sharedRows(array $postIds, Board $from, Board $to): array
    {
        $shared = $this->sharedDefinitions($from, $to);
        $targets = [];
        foreach ($this->registry->forSet(self::setKey($from)) as $definition) {
            if (isset($shared[$definition->key])) {
                $targets[(int) $definition->id] = $shared[$definition->key];
            }
        }
        if ($targets === [] || $postIds === []) {
            return [];
        }

        return $this->valueRepository->forOwners(self::OWNER_POST, array_values($postIds), array_keys($targets))
            ->map(fn (FieldValue $row) => [$row, $targets[(int) $row->field_definition_id]])->values()->all();
    }

    /**
     * 값 행에서 저장할 칸을 뽑습니다 (중복을 막는 항목의 값이 대상에 이미 있으면 중복 판정 칸을 비운다).
     *
     * @param  FieldValue  $row  값 행
     * @param  int  $definitionId  대상 항목 ID
     * @return array<string, mixed> 저장할 칸
     */
    protected function valueColumns(FieldValue $row, int $definitionId): array
    {
        $unique = $row->unique_key;

        return [
            ...$row->only(FieldValue::VALUE_COLUMNS),
            'unique_key' => $unique !== null && $this->valueRepository->uniqueKeyExists($definitionId, $unique) ? null : $unique,
        ];
    }

    // ==========================================
    // 내부
    // ==========================================

    /**
     * 수정 요청에서 검증할 항목 키를 고릅니다 (보낸 항목과, 보내지 않았지만 저장값도 없는 항목).
     *
     * @param  Board  $board  게시판
     * @param  Post  $post  수정하는 글
     * @param  array<string, mixed>  $input  요청 데이터
     * @return array<int, string> 항목 키 목록
     */
    protected function keysToValidate(Board $board, Post $post, array $input): array
    {
        $definitions = $this->definitionsFor($board)->reject(fn (FieldDefinition $definition) => $this->files->isFile($definition))->values();
        if ($definitions->isEmpty()) {
            return [];
        }

        $sent = Arr::get($input, self::BUNDLE);
        $sent = is_array($sent) ? $sent : [];
        $stored = $this->valueService->read($post, self::setKey($board), $definitions);

        return $definitions
            ->filter(fn (FieldDefinition $definition) => array_key_exists($definition->key, $sent)
                || $this->valueService->isEmpty($definition, $stored[$definition->key] ?? null))
            ->map(fn (FieldDefinition $definition) => $definition->key)
            ->values()
            ->all();
    }

    /**
     * 항목 이름을 지금 언어로 반환합니다.
     *
     * @param  FieldDefinition  $definition  항목 정의
     * @return string 항목 이름 (없으면 항목 키)
     */
    protected function labelOf(FieldDefinition $definition): string
    {
        return $definition->localized('name') ?? $definition->key;
    }
}
