<?php

namespace App\Extension\Settings;

use App\Extension\Settings\DTO\SettingsMergeResult;

/**
 * 확장 설정의 재귀 3자 병합기 — 기준(이전 판 기본값)·운영자 저장값·새 판 기본값을 받아 한 카테고리를 병합한다.
 *
 * 2자 병합(`array_merge(기본값, 저장값)`)은 "새 판이 더한 항목" 과 "운영자가 일부러 지운 항목" 을 가르지 못한다.
 * 기준이 있으면 가를 수 있다 — 기준에 없던 것이 새 판에 생겼으면 새 항목이고, 기준에 있던 것이 저장값에 없으면
 * 운영자가 지운 것이다. 판정 의미론은 레이아웃 3자 병합과 같다(운영자가 고친 곳은 운영자 값, 안 고친 곳은 새 판).
 *
 * 값의 모양마다 병합 단위가 다르다.
 *  - 스칼라: 값 통째 판정
 *  - 구조체(연관 배열): 키마다 재귀
 *  - 스칼라 목록: 원소 값 자체가 식별자 — 원소의 있고 없음으로 추가·삭제 판정
 *  - 항목 목록(객체 배열): 식별 키(`kind`→`id`→`code`→`key`→`name`)로 항목을 맞춰 항목마다 재귀
 *  - 운영자가 손대지 않은(기준과 같은) 목록은 원소·항목을 맞추지 않고 새 판 목록을 순서까지 통째로 따른다
 *
 * 순수 배열 연산이다 — 파일·DB·검증은 호출하는 쪽이 한다.
 */
final class SettingsThreeWayMerger
{
    /** 재귀 깊이 상한 — 넘으면 그 자리는 운영자 값을 둔다 */
    public const MAX_DEPTH = 20;

    /** 항목 식별 키 후보 (앞에서부터 찾는다) */
    public const ITEM_KEYS = ['kind', 'id', 'code', 'key', 'name'];

    /** 충돌 사유 전체 — 번역 키 `extensions.settings_sync.reason.*` 와 1:1 */
    public const REASONS = [
        'shape_changed', 'no_item_key', 'both_changed', 'both_added', 'removed_in_new_version',
        'removed_by_operator', 'item_limit_exceeded', 'too_deep', 'validation_failed',
    ];

    /** @var list<array{path: string, kind: string}> */
    private array $applied = [];

    /** @var list<array{path: string, reason: string}> */
    private array $conflicts = [];

    /** @var array<string, array<string, mixed>> 칸 경로 => 칸 선언 */
    private array $fields = [];

    /** "없음" 표식 — null 은 설정에서 유효한 값이라 따로 둔다 */
    private \stdClass $absent;

    /**
     * 없음 표식을 준비합니다.
     */
    public function __construct()
    {
        $this->absent = new \stdClass;
    }

    /**
     * 한 카테고리를 병합합니다.
     *
     * `$fields` 는 그 카테고리의 칸 선언이다 — 키는 카테고리 안 경로(`menu`·`order.banks`), 값은
     * `merge`(`three_way` 기본 | `replace` 통째 교체)·`max_items`(목록 최대 개수)·`count`
     * (`fn(array $list): int` — 항목 수 세는 법, 하위 항목까지 세는 목록용)·`insert_guard`
     * (`fn(array $item, array $list): bool` — false 면 그 항목을 끼우지 않는다)를 가질 수 있다. 없으면 모양으로만 판정한다.
     *
     * 카테고리 최상위에서 저장값에 없는 키는 "운영자가 지운 것" 이 아니라 "아직 저장하지 않은 것" 이다
     * (조회가 기본값으로 채운다) — 되살리지도, 충돌로 적지도 않는다.
     *
     * @param  array<string, mixed>  $base  기준 (이전 판 기본값)
     * @param  array<string, mixed>  $ours  운영자 저장값
     * @param  array<string, mixed>  $theirs  새 판 기본값
     * @param  array<string, array<string, mixed>>  $fields  칸 선언
     * @return SettingsMergeResult 병합 결과
     */
    public function merge(array $base, array $ours, array $theirs, array $fields = []): SettingsMergeResult
    {
        $this->applied = [];
        $this->conflicts = [];
        $this->fields = $fields;

        $merged = [];
        foreach ($this->unionKeys($ours, $theirs, $base) as $key) {
            $b = array_key_exists($key, $base) ? $base[$key] : $this->absent;
            $o = array_key_exists($key, $ours) ? $ours[$key] : $this->absent;
            $t = array_key_exists($key, $theirs) ? $theirs[$key] : $this->absent;

            // 저장한 적 없는 칸 — 조회가 새 판 기본값으로 채우므로 손대지 않는다
            if ($o === $this->absent && $b !== $this->absent) {
                continue;
            }

            $value = $this->mergeNode((string) $key, $b, $o, $t, 1, 'key');
            if ($value !== $this->absent) {
                $merged[$key] = $value;
            }
        }

        $verdict = match (true) {
            $this->applied !== [] && self::same($ours, $base) => 'took_theirs',
            $this->applied !== [] => 'merged',
            $this->conflicts !== [] => 'conflict',
            default => 'kept',
        };

        return new SettingsMergeResult(
            $this->applied === [] ? $ours : $merged,
            $verdict,
            $this->applied,
            $this->conflicts,
        );
    }

    /**
     * 두 값이 같은지 — 구조체는 키 순서를 보지 않고, 목록은 순서를 본다.
     *
     * @param  mixed  $a  값
     * @param  mixed  $b  값
     * @return bool 같으면 true
     */
    public static function same(mixed $a, mixed $b): bool
    {
        if (is_array($a) && is_array($b)) {
            if (count($a) !== count($b)) {
                return false;
            }

            foreach ($a as $key => $value) {
                if (! array_key_exists($key, $b) || ! self::same($value, $b[$key])) {
                    return false;
                }
            }

            return true;
        }

        if ((is_int($a) || is_float($a)) && (is_int($b) || is_float($b))) {
            return $a == $b;
        }

        return $a === $b;
    }

    /**
     * 한 자리를 병합합니다.
     *
     * @param  string  $path  자리 경로 (보고용)
     * @param  mixed  $b  기준 값 (없으면 없음 표식)
     * @param  mixed  $o  운영자 값
     * @param  mixed  $t  새 판 값
     * @param  int  $depth  깊이
     * @param  string  $kind  반영 종류 (`key`|`item`|`element`)
     * @return mixed 병합 값 (없음 표식이면 그 자리를 뺀다)
     */
    private function mergeNode(string $path, mixed $b, mixed $o, mixed $t, int $depth, string $kind): mixed
    {
        if ($depth > self::MAX_DEPTH) {
            $this->conflicts[] = ['path' => $path, 'reason' => 'too_deep'];

            return $o;
        }

        $present = array_filter([$b, $o, $t], fn ($value) => $value !== $this->absent);

        // 한쪽이라도 없으면 값 통째 판정 (추가·삭제), 통째 교체로 선언된 칸도 같다
        if (count($present) < 3 || ($this->fields[$path]['merge'] ?? 'three_way') === 'replace') {
            return $this->decide($path, $kind, $b, $o, $t);
        }

        // 지름길 — 새 판이 이 자리를 그대로 뒀거나 운영자와 같은 값으로 바꿨으면 운영자 값이 답이다.
        // 아래로 내려가면 식별 키가 없는 목록처럼 "합칠 수 없음" 을 보고하게 되는데, 합칠 것이 없는 자리에 그 보고는 소음이다.
        if (self::same($t, $b) || self::same($o, $t)) {
            return $o;
        }

        $shapes = array_values(array_unique(array_filter(
            array_map(fn ($value) => $this->shape($value), [$b, $o, $t]),
            fn (string $shape) => $shape !== 'empty'
        )));

        if (count($shapes) > 1) {
            // 운영자가 손대지 않았거나 새 판이 그대로면 모양이 달라도 판정표가 답을 낸다 — 둘 다 바꿨을 때만 겹친다
            if (self::same($o, $b) || self::same($t, $b) || self::same($o, $t)) {
                return $this->decide($path, $kind, $b, $o, $t);
            }

            $this->conflicts[] = ['path' => $path, 'reason' => 'shape_changed'];

            return $o;
        }

        $shape = $shapes[0] ?? 'empty';

        // 운영자가 손대지 않은 목록은 새 판을 통째로 따른다 — 항목을 맞춰 합치면 새 판이 바꾼 순서가 들어오지 않는다
        if (in_array($shape, ['list_scalar', 'list_object'], true) && self::same($o, $b)) {
            return $this->decide($path, $kind, $b, $o, $t);
        }

        return match ($shape) {
            'map' => $this->mergeMap($path, $b, $o, $t, $depth),
            'list_scalar' => $this->mergeScalarList($path, $b, $o, $t),
            'list_object' => $this->mergeObjectList($path, $b, $o, $t, $depth, $kind),
            default => $this->decide($path, $kind, $b, $o, $t),
        };
    }

    /**
     * 값 통째 판정표 — 레이아웃 3자 병합의 판정과 같다.
     *
     * @param  string  $path  자리 경로
     * @param  string  $kind  반영 종류
     * @param  mixed  $b  기준
     * @param  mixed  $o  운영자 값
     * @param  mixed  $t  새 판
     * @return mixed 결과 값 (없음 표식이면 뺀다)
     */
    private function decide(string $path, string $kind, mixed $b, mixed $o, mixed $t): mixed
    {
        $none = $this->absent;

        if ($b !== $none) {
            if ($o !== $none && self::same($o, $b)) {
                if ($t === $none) {                 // 있음 | =기준 | 없음 → 지운다 (새 판을 따름)
                    $this->applied[] = ['path' => $path, 'kind' => $kind];

                    return $none;
                }
                if (self::same($t, $b)) {           // 있음 | =기준 | =기준 → 변화 없음
                    return $o;
                }
                $this->applied[] = ['path' => $path, 'kind' => $kind];   // 있음 | =기준 | ≠기준 → 새 판

                return $t;
            }

            if ($o !== $none) {
                if ($t !== $none && (self::same($t, $b) || self::same($t, $o))) {   // 운영자만 바꿈 / 같은 변경
                    return $o;
                }
                $this->conflicts[] = ['path' => $path, 'reason' => $t === $none ? 'removed_in_new_version' : 'both_changed'];

                return $o;
            }

            // 운영자가 지움 — 되살리지 않는다
            if ($t !== $none && ! self::same($t, $b)) {
                $this->conflicts[] = ['path' => $path, 'reason' => 'removed_by_operator'];
            }

            return $none;
        }

        if ($o === $none) {
            if ($t === $none) {
                return $none;
            }
            $this->applied[] = ['path' => $path, 'kind' => $kind];   // 없음 | 없음 | 있음 → 새 항목

            return $t;
        }

        if ($t !== $none && ! self::same($t, $o)) {                  // 없음 | 있음 | ≠운영자 → 양쪽이 따로 더함
            $this->conflicts[] = ['path' => $path, 'reason' => 'both_added'];
        }

        return $o;
    }

    /**
     * 구조체 — 키마다 재귀. 키 순서는 운영자 값 → 새 판 신규 → 기준 잔여.
     *
     * @param  string  $path  자리 경로
     * @param  array<string, mixed>  $b  기준
     * @param  array<string, mixed>  $o  운영자 값
     * @param  array<string, mixed>  $t  새 판
     * @param  int  $depth  깊이
     * @return array<string, mixed> 병합 값
     */
    private function mergeMap(string $path, array $b, array $o, array $t, int $depth): array
    {
        $merged = [];

        foreach ($this->unionKeys($o, $t, $b) as $key) {
            $value = $this->mergeNode(
                $path.'.'.$key,
                array_key_exists($key, $b) ? $b[$key] : $this->absent,
                array_key_exists($key, $o) ? $o[$key] : $this->absent,
                array_key_exists($key, $t) ? $t[$key] : $this->absent,
                $depth + 1,
                'key',
            );

            if ($value !== $this->absent) {
                $merged[$key] = $value;
            }
        }

        return $merged;
    }

    /**
     * 스칼라 목록 — 원소 값 자체가 식별자다. 순서는 운영자 순서, 새 원소는 새 판의 앞 이웃 뒤.
     *
     * @param  string  $path  자리 경로
     * @param  list<mixed>  $b  기준
     * @param  list<mixed>  $o  운영자 값
     * @param  list<mixed>  $t  새 판
     * @return list<mixed> 병합 값
     */
    private function mergeScalarList(string $path, array $b, array $o, array $t): array
    {
        $id = fn (mixed $value): string => gettype($value).':'.json_encode($value);
        $inBase = array_flip(array_map($id, $b));
        $inTheirs = array_flip(array_map($id, $t));

        $result = [];
        foreach ($o as $element) {
            $key = $id($element);

            // 기준에 있던 원소를 새 판이 뺐고 운영자는 그대로 뒀다 → 새 판을 따라 뺀다
            if (isset($inBase[$key]) && ! isset($inTheirs[$key])) {
                $this->applied[] = ['path' => $path.'['.$this->label($element).']', 'kind' => 'element'];

                continue;
            }

            $result[] = $element;
        }

        $inOurs = array_flip(array_map($id, $o));
        $limit = $this->limit($path);

        foreach ($t as $index => $element) {
            $key = $id($element);

            // 운영자에게 이미 있거나(양쪽이 더함) 기준에 있던 것(운영자가 지움)은 끼우지 않는다
            if (isset($inOurs[$key]) || isset($inBase[$key])) {
                continue;
            }

            if ($limit !== null && count($result) >= $limit) {
                $this->conflicts[] = ['path' => $path, 'reason' => 'item_limit_exceeded'];

                break;
            }

            $position = count($result);
            for ($i = $index - 1; $i >= 0; $i--) {
                $found = array_search($id($t[$i]), array_map($id, $result), true);
                if ($found !== false) {
                    $position = $found + 1;

                    break;
                }
            }

            array_splice($result, $position, 0, [$element]);
            $inOurs[$key] = true;
            $this->applied[] = ['path' => $path.'['.$this->label($element).']', 'kind' => 'element'];
        }

        return $result;
    }

    /**
     * 항목 목록 — 식별 키로 항목을 맞춰 항목마다 재귀. 순서는 운영자 순서, 새 항목은 새 판의 앞 이웃 뒤.
     *
     * @param  string  $path  자리 경로
     * @param  list<array<string, mixed>>  $b  기준
     * @param  list<array<string, mixed>>  $o  운영자 값
     * @param  list<array<string, mixed>>  $t  새 판
     * @param  int  $depth  깊이
     * @param  string  $kind  반영 종류 (`key`|`item`|`element`)
     * @return list<array<string, mixed>> 병합 값
     */
    private function mergeObjectList(string $path, array $b, array $o, array $t, int $depth, string $kind): array
    {
        $itemKey = $this->itemKey([$b, $o, $t]);

        if ($itemKey === null) {
            $this->conflicts[] = ['path' => $path, 'reason' => 'no_item_key'];

            return $o;
        }

        $index = fn (array $list): array => array_column($list, null, $itemKey);
        $baseItems = $index($b);
        $theirItems = $index($t);
        $itemPath = fn (mixed $id): string => $path.'['.$itemKey.'='.$id.']';

        $result = [];
        foreach ($o as $item) {
            $id = $item[$itemKey];
            $value = $this->mergeNode(
                $itemPath($id),
                $baseItems[$id] ?? $this->absent,
                $item,
                $theirItems[$id] ?? $this->absent,
                $depth + 1,
                'item',
            );

            if ($value !== $this->absent) {
                $result[] = $value;
            }
        }

        $ourItems = $index($o);
        $limit = $this->limit($path);
        $guard = $this->fields[$path]['insert_guard'] ?? null;
        $counter = $this->fields[$path]['count'] ?? null;
        $limitReported = false;

        foreach ($t as $position => $item) {
            $id = $item[$itemKey];

            if (isset($ourItems[$id])) {
                continue;
            }

            if (isset($baseItems[$id])) {
                // 운영자가 지운 항목 — 되살리지 않는다. 새 판이 그 항목을 고쳤으면 그 사실만 남긴다
                if (! self::same($item, $baseItems[$id])) {
                    $this->conflicts[] = ['path' => $itemPath($id), 'reason' => 'removed_by_operator'];
                }

                continue;
            }

            // 같은 식별자가 결과에 이미 있거나(재실행·중복), 칸이 끼우기를 막으면 넣지 않는다
            if (in_array($id, array_column($result, $itemKey), true)
                || ($guard instanceof \Closure && $guard($item, $result) === false)) {
                continue;
            }

            if ($limit !== null && ($counter instanceof \Closure ? $counter($result) : count($result)) >= $limit) {
                if (! $limitReported) {
                    $this->conflicts[] = ['path' => $path, 'reason' => 'item_limit_exceeded'];
                    $limitReported = true;
                }

                continue;
            }

            $insertAt = count($result);
            for ($i = $position - 1; $i >= 0; $i--) {
                $found = array_search($t[$i][$itemKey], array_column($result, $itemKey), true);
                if ($found !== false) {
                    $insertAt = $found + 1;

                    break;
                }
            }

            array_splice($result, $insertAt, 0, [$item]);
            $this->applied[] = ['path' => $itemPath($id), 'kind' => 'item'];
        }

        return $result;
    }

    /**
     * 항목 식별 키를 정합니다 — 세 판 모두에서 모든 항목이 그 키를 갖고 값이 겹치지 않는 첫 후보.
     *
     * @param  list<list<array<string, mixed>>>  $lists  세 판의 목록
     * @return string|null 식별 키 (없으면 null)
     */
    private function itemKey(array $lists): ?string
    {
        foreach (self::ITEM_KEYS as $candidate) {
            foreach ($lists as $list) {
                $values = [];

                foreach ($list as $item) {
                    $value = $item[$candidate] ?? null;

                    if ((! is_string($value) && ! is_int($value)) || $value === '' || isset($values[$value])) {
                        continue 3;
                    }

                    $values[$value] = true;
                }
            }

            return $candidate;
        }

        return null;
    }

    /**
     * 값의 모양을 판정합니다.
     *
     * @param  mixed  $value  값
     * @return string `scalar`|`empty`|`map`|`list_scalar`|`list_object`
     */
    private function shape(mixed $value): string
    {
        if (! is_array($value)) {
            return 'scalar';
        }

        if ($value === []) {
            return 'empty';
        }

        if (! array_is_list($value)) {
            return 'map';
        }

        $objects = count(array_filter($value, fn ($item) => is_array($item) && ($item === [] || ! array_is_list($item))));

        if ($objects === count($value)) {
            return 'list_object';
        }

        // 스칼라와 배열이 섞인 목록은 맞출 단위가 없다 — 값 통째로 본다
        return count(array_filter($value, 'is_array')) === 0 ? 'list_scalar' : 'scalar';
    }

    /**
     * 그 목록의 최대 개수 선언 (없으면 null).
     *
     * @param  string  $path  자리 경로
     * @return int|null 최대 개수
     */
    private function limit(string $path): ?int
    {
        $limit = $this->fields[$path]['max_items'] ?? null;

        return is_numeric($limit) ? (int) $limit : null;
    }

    /**
     * 보고 경로에 쓸 원소 표기.
     *
     * @param  mixed  $element  원소
     * @return string 표기
     */
    private function label(mixed $element): string
    {
        return is_string($element) ? $element : (string) json_encode($element);
    }

    /**
     * 키 합집합 — 앞 배열의 순서를 지키고 뒤 배열의 새 키를 잇는다.
     *
     * @param  array<int|string, mixed>  ...$arrays  배열들
     * @return list<int|string> 키 목록
     */
    private function unionKeys(array ...$arrays): array
    {
        $keys = [];

        foreach ($arrays as $array) {
            foreach (array_keys($array) as $key) {
                $keys[$key] = true;
            }
        }

        return array_keys($keys);
    }
}
