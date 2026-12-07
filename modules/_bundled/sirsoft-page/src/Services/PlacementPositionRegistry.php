<?php

namespace Modules\Sirsoft\Page\Services;

use App\Extension\HookManager;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Page\Support\Placements\PlacementPositionDefinition;

/**
 * 노출 자리 레지스트리 — 자리 목록의 단일 판정 지점.
 *
 * 필터 `sirsoft-page.placement.registered_positions` 로 자리 정의 배열을 모아 검증하고 정렬한다. 내장 자리(홈 본문 위, 홈 본문 아래)는
 * `BuiltinPlacementPositionListener` 가 같은 필터에 맨 앞으로 넣고, 다른 확장은 같은 필터로 더한다.
 * 어긋난 정의(키 형식 위반, 이미 있는 키, 이름 없음, 대상 정의 포함)는 그것만 버리고 경고를 남긴다 — 화면을 깨지 않는다.
 * 같은 키는 먼저 온 쪽이 이긴다. 결과는 이 인스턴스 안에서만 기억한다(요청마다 다시 모은다 — 모듈을 켜고 끄면 바로 따른다).
 */
class PlacementPositionRegistry
{
    /**
     * 자리 정의를 모으는 필터 이름(공개 확장 계약)
     */
    public const FILTER = 'sirsoft-page.placement.registered_positions';

    /**
     * 검증하고 정렬한 자리 정의(키 순서 = 탭 순서)
     *
     * @var array<string, PlacementPositionDefinition>|null
     */
    private ?array $definitions = null;

    /**
     * 등록된 자리 정의를 탭 순서로 반환합니다.
     *
     * @return array<string, PlacementPositionDefinition> 자리 키 => 정의
     */
    public function all(): array
    {
        return $this->definitions ??= $this->collect();
    }

    /**
     * 자리 정의를 찾습니다.
     *
     * @param  string  $key  자리 키
     * @return PlacementPositionDefinition|null 정의 (등록되지 않았으면 null)
     */
    public function find(string $key): ?PlacementPositionDefinition
    {
        return $this->all()[$key] ?? null;
    }

    /**
     * 등록된 자리인지 반환합니다.
     *
     * @param  string  $key  자리 키
     * @return bool 등록돼 있으면 true
     */
    public function isRegistered(string $key): bool
    {
        return isset($this->all()[$key]);
    }

    /**
     * 등록된 자리 키 목록을 반환합니다.
     *
     * @return array<int, string> 자리 키
     */
    public function keys(): array
    {
        return array_keys($this->all());
    }

    /**
     * 그 자리에 올릴 수 있는 항목 수를 반환합니다.
     *
     * @param  string  $key  자리 키
     * @return int 상한 (등록되지 않은 자리는 0 — 새로 올릴 수 없다)
     */
    public function limitFor(string $key): int
    {
        return $this->find($key)?->limit ?? 0;
    }

    /**
     * 필터로 정의를 모아 검증하고 정렬합니다.
     *
     * @return array<string, PlacementPositionDefinition> 자리 키 => 정의
     */
    private function collect(): array
    {
        // 훅 이름을 글자 그대로 적는다 — 확장 문서 생성기가 발행 위치를 리터럴 호출로만 찾는다(값은 self::FILTER 와 같다)
        $raw = HookManager::applyFilters('sirsoft-page.placement.registered_positions', []);
        $definitions = [];
        $index = 0;
        foreach (is_array($raw) ? $raw : [] as $entry) {
            $definition = $this->validate($entry, $definitions);
            if ($definition !== null) {
                $definitions[$definition->key] = ['definition' => $definition, 'index' => $index++];
            }
        }

        uasort($definitions, fn (array $a, array $b) => [$a['definition']->order, $a['index']] <=> [$b['definition']->order, $b['index']]);

        return array_map(fn (array $item) => $item['definition'], $definitions);
    }

    /**
     * 정의 한 건을 검증합니다 — 어긋나면 경고를 남기고 null.
     *
     * @param  mixed  $entry  필터가 돌려준 항목
     * @param  array<string, mixed>  $accepted  지금까지 받은 정의
     * @return PlacementPositionDefinition|null 정의
     */
    private function validate(mixed $entry, array $accepted): ?PlacementPositionDefinition
    {
        if (! is_array($entry)) {
            return $this->reject('정의가 배열이 아닙니다', $entry);
        }

        $key = $entry['key'] ?? null;
        if (! is_string($key) || preg_match(PlacementPositionDefinition::KEY_PATTERN, $key) !== 1) {
            return $this->reject('자리 키 형식이 맞지 않습니다', $key);
        }
        if (isset($accepted[$key])) {
            return $this->reject('이미 등록된 자리 키입니다', $key);
        }
        if (! self::isLabel($entry['label'] ?? null)) {
            return $this->reject('자리 이름이 없습니다', $key);
        }
        // 페이지 배치는 「어떤 페이지를 어느 자리에」가 전부라 대상 축이 없다 — 대상 정의를 조용히 받아 주면 확장 작성자가 대상별 배치가 되는 줄 안다
        if (array_key_exists('target', $entry)) {
            return $this->reject('대상 정의(target)는 받지 않습니다 — 페이지 노출 자리에는 대상별 배치가 없습니다', $key);
        }

        $limit = $entry['limit'] ?? null;

        return new PlacementPositionDefinition(
            key: $key,
            label: $entry['label'],
            order: is_int($entry['order'] ?? null) ? $entry['order'] : PlacementPositionDefinition::DEFAULT_ORDER,
            limit: is_int($limit) && $limit >= 1
                ? min($limit, PlacementPositionDefinition::MAX_LIMIT)
                : PlacementPositionDefinition::DEFAULT_LIMIT,
        );
    }

    /**
     * 이름 형식(문구 키 문자열 또는 비어 있지 않은 언어별 객체)인지 확인합니다.
     *
     * @param  mixed  $label  이름
     * @return bool 형식이 맞으면 true
     */
    private static function isLabel(mixed $label): bool
    {
        return (is_string($label) && $label !== '')
            || (is_array($label) && $label !== [] && array_filter($label, fn ($v) => is_string($v) && $v !== '') !== []);
    }

    /**
     * 버린 정의를 경고로 남깁니다.
     *
     * @param  string  $reason  이유
     * @param  mixed  $subject  정의 또는 키
     * @return null 늘 null
     */
    private function reject(string $reason, mixed $subject): null
    {
        Log::warning('페이지 노출 자리 정의를 버렸습니다: '.$reason, ['subject' => is_scalar($subject) ? $subject : get_debug_type($subject)]);

        return null;
    }
}
