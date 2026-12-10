<?php

namespace Tests\Unit\Extension\Settings;

use App\Extension\Settings\SettingsThreeWayMerger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * 설정 3자 병합기 — 판정표·모양별 병합·삽입 위치·상한·멱등.
 *
 * 순수 배열 연산이라 프레임워크 없이 돈다.
 *
 * @scenario-manifest tests/scenarios/extension-settings-three-way-merge.yaml
 */
class SettingsThreeWayMergerTest extends TestCase
{
    private const ABSENT = '__absent__';

    /**
     * 병합기를 만듭니다.
     *
     * @return SettingsThreeWayMerger 병합기
     */
    private function merger(): SettingsThreeWayMerger
    {
        return new SettingsThreeWayMerger;
    }

    /**
     * 구조체 안의 키 하나로 판정표 한 행을 만든다 (최상위 키는 "저장한 적 없음" 규칙이 따로 있다).
     *
     * @param  mixed  $b  기준 값 (없음 표식 가능)
     * @param  mixed  $o  운영자 값
     * @param  mixed  $t  새 판 값
     * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: array<string, mixed>} [기준, 운영자 값, 새 판]
     */
    private function triple(mixed $b, mixed $o, mixed $t): array
    {
        $wrap = function (mixed $value): array {
            $box = ['anchor' => 1];
            if ($value !== self::ABSENT) {
                $box['x'] = $value;
            }

            return ['box' => $box];
        };

        // anchor 를 세 판에서 다르게 해 구조체가 통째 지름길로 빠지지 않게 한다
        [$base, $ours, $theirs] = [$wrap($b), $wrap($o), $wrap($t)];
        $ours['box']['mine'] = true;
        $theirs['box']['theirs_only'] = true;

        return [$base, $ours, $theirs];
    }

    /**
     * 판정표 13행 (기준/운영자/새 판 → 결과 값·반영 수·충돌 사유).
     *
     * @return array<string, array{0: mixed, 1: mixed, 2: mixed, 3: mixed, 4: bool, 5: string|null}> 행 이름 => [기준, 운영자 값, 새 판, 기대 값, 반영 여부, 충돌 사유]
     */
    public static function decisionRows(): array
    {
        $none = self::ABSENT;

        return [
            '있음 | =기준 | 없음 → 지운다' => ['a', 'a', $none, $none, true, null],
            '있음 | =기준 | =기준 → 변화 없음' => ['a', 'a', 'a', 'a', false, null],
            '있음 | =기준 | ≠기준 → 새 판 채택' => ['a', 'a', 'b', 'b', true, null],
            '있음 | ≠기준 | =기준 → 운영자 값' => ['a', 'o', 'a', 'o', false, null],
            '있음 | ≠기준 | =운영자 → 운영자 값' => ['a', 'o', 'o', 'o', false, null],
            '있음 | ≠기준 | ≠기준·≠운영자 → 운영자 값 + both_changed' => ['a', 'o', 'b', 'o', false, 'both_changed'],
            '있음 | ≠기준 | 없음 → 운영자 값 + removed_in_new_version' => ['a', 'o', $none, 'o', false, 'removed_in_new_version'],
            '있음 | 없음 | ≠기준 → 되살리지 않음 + removed_by_operator' => ['a', $none, 'b', $none, false, 'removed_by_operator'],
            '있음 | 없음 | =기준 → 되살리지 않음' => ['a', $none, 'a', $none, false, null],
            '있음 | 없음 | 없음 → 되살리지 않음' => ['a', $none, $none, $none, false, null],
            '없음 | 없음 | 있음 → 새 항목 추가' => [$none, $none, 'n', 'n', true, null],
            '없음 | 있음 | 없음 → 운영자 값' => [$none, 'o', $none, 'o', false, null],
            '없음 | 있음 | ≠운영자 → 운영자 값 + both_added' => [$none, 'o', 'n', 'o', false, 'both_added'],
            '없음 | 있음 | =운영자 → 그대로' => [$none, 'o', 'o', 'o', false, null],
        ];
    }

    /**
     * 판정표.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects decision_table_follows_layout_merge_semantics
     *
     * @param  mixed  $b  기준 값
     * @param  mixed  $o  운영자 값
     * @param  mixed  $t  새 판 값
     * @param  mixed  $expected  기대 결과 값 (없음 표식이면 그 키가 없어야 한다)
     * @param  bool  $applied  새 판 변경을 반영했는지
     * @param  ?string  $reason  기대 충돌 사유 (없으면 null)
     * @return void 반환값 없음
     */
    #[DataProvider('decisionRows')]
    public function test_판정표(mixed $b, mixed $o, mixed $t, mixed $expected, bool $applied, ?string $reason): void
    {
        [$base, $ours, $theirs] = $this->triple($b, $o, $t);

        $result = $this->merger()->merge($base, $ours, $theirs);
        // theirs_only 키는 늘 반영된다(없음|없음|있음) — 그래서 결과는 병합본이다
        $box = $result->merged['box'];

        if ($expected === self::ABSENT) {
            $this->assertArrayNotHasKey('x', $box);
        } else {
            $this->assertSame($expected, $box['x']);
        }

        $this->assertSame($applied, in_array('box.x', array_column($result->applied, 'path'), true));
        $reasons = array_column(array_filter($result->conflicts, fn ($c) => $c['path'] === 'box.x'), 'reason');
        $this->assertSame($reason === null ? [] : [$reason], array_values($reasons));
        $this->assertTrue($box['mine'], '운영자가 더한 키는 남는다');
    }

    /**
     * 지름길 운영자가 안 고쳤으면 새 판을 받는다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects decision_table_follows_layout_merge_semantics
     *
     * @return void 반환값 없음
     */
    public function test_지름길_운영자가_안_고쳤으면_새_판을_받는다(): void
    {
        $base = ['a' => 1, 'list' => ['x']];
        $theirs = ['a' => 2, 'list' => ['x', 'y'], 'new' => true];

        $result = $this->merger()->merge($base, $base, $theirs);

        $this->assertSame('took_theirs', $result->verdict);
        $this->assertSame($theirs, $result->merged);
        // 손대지 않은 목록은 원소별이 아니라 칸 한 건으로 반영된다
        $this->assertSame(['a', 'list', 'new'], array_column($result->applied, 'path'));
    }

    /**
     * 지름길 새 판이 그대로면 운영자 값을 둔다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects decision_table_follows_layout_merge_semantics
     *
     * @return void 반환값 없음
     */
    public function test_지름길_새_판이_그대로면_운영자_값을_둔다(): void
    {
        $base = ['a' => 1, 'list' => ['x', 'y']];
        $ours = ['a' => 9, 'list' => ['y']];

        $result = $this->merger()->merge($base, $ours, $base);

        $this->assertSame('kept', $result->verdict);
        $this->assertSame($ours, $result->merged);
        $this->assertSame([], $result->applied);
        $this->assertSame([], $result->conflicts);
    }

    /**
     * 지름길 운영자와 새 판이 같으면 그대로다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects decision_table_follows_layout_merge_semantics
     *
     * @return void 반환값 없음
     */
    public function test_지름길_운영자와_새_판이_같으면_그대로다(): void
    {
        $result = $this->merger()->merge(['a' => 1], ['a' => 2], ['a' => 2]);

        $this->assertSame('kept', $result->verdict);
        $this->assertSame(['a' => 2], $result->merged);
    }

    /**
     * 최상위에서 저장한 적 없는 칸은 손대지 않는다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects unsaved_top_level_key_is_left_to_read_time_defaults
     *
     * @return void 반환값 없음
     */
    public function test_최상위에서_저장한_적_없는_칸은_손대지_않는다(): void
    {
        // 템플릿 설정 파일은 저장한 칸만 갖는다 — 없는 칸은 조회가 새 판 기본값으로 채운다
        $result = $this->merger()->merge(['a' => 1, 'b' => 1], ['a' => 1], ['a' => 1, 'b' => 2]);

        $this->assertSame(['a' => 1], $result->merged);
        $this->assertSame([], $result->conflicts);
        $this->assertSame('kept', $result->verdict);
    }

    /**
     * 구조체는 키마다 병합하고 운영자 키 순서를 지킨다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects map_merges_per_key_keeping_operator_order
     *
     * @return void 반환값 없음
     */
    public function test_구조체는_키마다_병합하고_운영자_키_순서를_지킨다(): void
    {
        $base = ['perm' => ['read' => ['user'], 'write' => ['admin']]];
        $ours = ['perm' => ['write' => ['manager'], 'read' => ['user']]];
        $theirs = ['perm' => ['read' => ['user'], 'write' => ['admin'], 'report' => ['admin']]];

        $result = $this->merger()->merge($base, $ours, $theirs);

        $this->assertSame(['write', 'read', 'report'], array_keys($result->merged['perm']));
        $this->assertSame(['manager'], $result->merged['perm']['write'], '운영자가 바꾼 값은 남는다');
        $this->assertSame(['admin'], $result->merged['perm']['report'], '새 키가 들어온다');
        $this->assertSame('merged', $result->verdict);
        $this->assertSame([['path' => 'perm.report', 'kind' => 'key']], $result->applied);
    }

    /**
     * 스칼라 목록은 원소로 추가와 삭제를 가른다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects scalar_list_merges_by_element
     *
     * @return void 반환값 없음
     */
    public function test_스칼라_목록은_원소로_추가와_삭제를_가른다(): void
    {
        $base = ['ext' => ['jpg', 'png', 'gif', 'bmp']];
        $ours = ['ext' => ['png', 'jpg', 'heic']];              // gif·bmp 를 지우고 heic 를 더함
        $theirs = ['ext' => ['jpg', 'png', 'gif', 'webp']];     // bmp 를 빼고 webp 를 더함

        $result = $this->merger()->merge($base, $ours, $theirs);

        // webp 의 앞 이웃 gif 는 운영자에게 없다 → 그 앞의 png 뒤에 들어간다
        $this->assertSame(['png', 'webp', 'jpg', 'heic'], $result->merged['ext']);
        $this->assertNotContains('gif', $result->merged['ext'], '운영자가 지운 원소는 되살아나지 않는다');
        $this->assertSame([['path' => 'ext[webp]', 'kind' => 'element']], $result->applied);
    }

    /**
     * 스칼라 목록에서 새 판이 뺀 원소는 운영자가 그대로 뒀으면 빠진다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects scalar_list_merges_by_element
     *
     * @return void 반환값 없음
     */
    public function test_스칼라_목록에서_새_판이_뺀_원소는_운영자가_그대로_뒀으면_빠진다(): void
    {
        $result = $this->merger()->merge(['ext' => ['a', 'b']], ['ext' => ['a', 'b', 'mine']], ['ext' => ['a']]);

        $this->assertSame(['a', 'mine'], $result->merged['ext']);
    }

    /**
     * 스칼라 목록에 양쪽이 같은 원소를 더하면 하나만 남는다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects scalar_list_merges_by_element
     *
     * @return void 반환값 없음
     */
    public function test_스칼라_목록에_양쪽이_같은_원소를_더하면_하나만_남는다(): void
    {
        $result = $this->merger()->merge(['ext' => ['a']], ['ext' => ['a', 'z']], ['ext' => ['a', 'z', 'n']]);

        $this->assertSame(['a', 'z', 'n'], $result->merged['ext']);
    }

    /**
     * 항목 식별 키 후보별 목록 — 앞 후보가 겹치면 다음 후보로 넘어간다.
     *
     * @return array<string, array{0: string, 1: list<array<string, mixed>>}> 후보 이름 => [기대 식별 키, 목록]
     */
    public static function itemKeyCandidates(): array
    {
        return [
            'kind' => ['kind', [['kind' => 'a', 'id' => 'dup'], ['kind' => 'b', 'id' => 'dup']]],
            'id (kind 가 겹침)' => ['id', [['kind' => 'link', 'id' => '1'], ['kind' => 'link', 'id' => '2']]],
            'code' => ['code', [['code' => 'KRW'], ['code' => 'USD']]],
            'key' => ['key', [['key' => 'k1'], ['key' => 'k2']]],
            'name' => ['name', [['name' => 'n1'], ['name' => 'n2']]],
        ];
    }

    /**
     * 항목 식별 키 5순위.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects object_list_merges_by_item_key
     *
     * @param  string  $key  기대 식별 키
     * @param  array  $items  목록 항목
     * @return void 반환값 없음
     */
    #[DataProvider('itemKeyCandidates')]
    public function test_항목_식별_키_5순위(string $key, array $items): void
    {
        $extra = [$key => 'added'] + ($key === 'id' ? ['kind' => 'link'] : []) + ($key === 'kind' ? ['id' => 'dup'] : []);
        $ours = $items;
        $ours[0]['label'] = '운영자';

        $result = $this->merger()->merge(['list' => $items], ['list' => $ours], ['list' => [...$items, $extra]]);

        $this->assertSame([['path' => "list[{$key}=added]", 'kind' => 'item']], $result->applied);
        $this->assertSame('운영자', $result->merged['list'][0]['label']);
        $this->assertCount(3, $result->merged['list']);
    }

    /**
     * 식별 키를 못 찾으면 통째로 두고 사유를 남긴다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects object_list_merges_by_item_key
     *
     * @return void 반환값 없음
     */
    public function test_식별_키를_못_찾으면_통째로_두고_사유를_남긴다(): void
    {
        $base = ['rows' => [['label' => 'a'], ['label' => 'b']]];
        $ours = ['rows' => [['label' => 'a2'], ['label' => 'b']]];
        $theirs = ['rows' => [['label' => 'a'], ['label' => 'b'], ['label' => 'c']]];

        $result = $this->merger()->merge($base, $ours, $theirs);

        $this->assertSame($ours, $result->merged);
        $this->assertSame('conflict', $result->verdict);
        $this->assertSame([['path' => 'rows', 'reason' => 'no_item_key']], $result->conflicts);
    }

    /**
     * 자동 항목만으로 된 메뉴를 만듭니다.
     *
     * @param  string  ...$kinds  항목 종류 순서
     * @return array<int, array<string, mixed>> 메뉴 항목
     */
    private static function menu(string ...$kinds): array
    {
        return array_map(fn (string $kind) => ['id' => $kind, 'kind' => $kind, 'label' => [], 'children' => []], $kinds);
    }

    /**
     * 삽입 위치 앞 이웃이 있으면 그 뒤.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects new_item_is_inserted_after_previous_neighbour
     *
     * @return void 반환값 없음
     */
    public function test_삽입_위치_앞_이웃이_있으면_그_뒤(): void
    {
        $result = $this->merger()->merge(
            ['menu' => self::menu('home', 'popular', 'shop', 'boards')],
            ['menu' => self::menu('boards', 'shop', 'home')],
            ['menu' => self::menu('home', 'new', 'popular', 'shop', 'coupons', 'boards')],
        );

        // new 는 앞 이웃 home 뒤, coupons 는 앞 이웃 shop 뒤. 운영자가 지운 popular 는 돌아오지 않는다
        $this->assertSame(['boards', 'shop', 'coupons', 'home', 'new'], array_column($result->merged['menu'], 'kind'));
        $this->assertSame(['menu[kind=new]', 'menu[kind=coupons]'], array_column($result->applied, 'path'));
        $this->assertSame([], $result->conflicts, '새 판이 popular 를 고치지 않았으므로 사유도 없다');
    }

    /**
     * 삽입 위치 앞 이웃이 없으면 그 앞의 앞을 찾는다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects new_item_is_inserted_after_previous_neighbour
     *
     * @return void 반환값 없음
     */
    public function test_삽입_위치_앞_이웃이_없으면_그_앞의_앞을_찾는다(): void
    {
        $result = $this->merger()->merge(
            ['menu' => self::menu('a', 'b', 'c')],
            ['menu' => self::menu('c', 'a')],                       // b 를 지움
            ['menu' => self::menu('a', 'b', 'n', 'c')],             // n 의 앞 이웃 b 는 운영자에게 없다 → a 뒤
        );

        $this->assertSame(['c', 'a', 'n'], array_column($result->merged['menu'], 'kind'));
    }

    /**
     * 삽입 위치 끝까지 없으면 말미.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects new_item_is_inserted_after_previous_neighbour
     *
     * @return void 반환값 없음
     */
    public function test_삽입_위치_끝까지_없으면_말미(): void
    {
        $result = $this->merger()->merge(
            ['menu' => self::menu('a')],
            ['menu' => [['id' => 'mine', 'kind' => 'mine', 'label' => [], 'children' => []]]],   // a 를 지움
            ['menu' => self::menu('a', 'n')],
        );

        $this->assertSame(['mine', 'n'], array_column($result->merged['menu'], 'kind'));
    }

    /**
     * 운영자가 바꾼 항목 칸은 남고 새 판이 바꾼 다른 칸은 들어온다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects object_list_merges_by_item_key
     *
     * @return void 반환값 없음
     */
    public function test_운영자가_바꾼_항목_칸은_남고_새_판이_바꾼_다른_칸은_들어온다(): void
    {
        $base = ['menu' => [['kind' => 'shop', 'label' => [], 'visibility' => 'all', 'icon' => 'cart']]];
        $ours = ['menu' => [['kind' => 'shop', 'label' => ['ko' => '쇼핑'], 'visibility' => 'member', 'icon' => 'cart']]];
        $theirs = ['menu' => [['kind' => 'shop', 'label' => [], 'visibility' => 'all', 'icon' => 'bag']]];

        $result = $this->merger()->merge($base, $ours, $theirs);

        $this->assertSame(['ko' => '쇼핑'], $result->merged['menu'][0]['label']);
        $this->assertSame('member', $result->merged['menu'][0]['visibility']);
        $this->assertSame('bag', $result->merged['menu'][0]['icon']);
        $this->assertSame([['path' => 'menu[kind=shop].icon', 'kind' => 'key']], $result->applied);
    }

    /**
     * 운영자가 지운 항목을 새 판이 고쳤으면 되살리지 않고 사유를 남긴다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects object_list_merges_by_item_key
     *
     * @return void 반환값 없음
     */
    public function test_운영자가_지운_항목을_새_판이_고쳤으면_되살리지_않고_사유를_남긴다(): void
    {
        $base = ['menu' => [['kind' => 'a', 'v' => 1], ['kind' => 'b', 'v' => 1]]];
        $ours = ['menu' => [['kind' => 'a', 'v' => 1]]];
        $theirs = ['menu' => [['kind' => 'a', 'v' => 1], ['kind' => 'b', 'v' => 2]]];

        $result = $this->merger()->merge($base, $ours, $theirs);

        $this->assertSame(['a'], array_column($result->merged['menu'], 'kind'));
        $this->assertSame([['path' => 'menu[kind=b]', 'reason' => 'removed_by_operator']], $result->conflicts);
    }

    /**
     * 세 판의 값 모양이 서로 다른 경우.
     *
     * @return array<string, array{0: mixed, 1: mixed, 2: mixed}> 경우 이름 => [기준, 운영자 값, 새 판]
     */
    public static function shapeChanges(): array
    {
        return [
            '스칼라 ↔ 목록' => [['a', 'b'], 'a,b,c', ['a', 'b', 'd']],
            '목록 ↔ 구조체' => [['a'], ['a', 'mine'], ['a' => true, 'n' => true]],
            '문자 목록 ↔ 객체 목록' => [['a'], ['a', 'mine'], [['code' => 'a'], ['code' => 'n']]],
        ];
    }

    /**
     * 모양이 바뀌고 양쪽이 고쳤으면 운영자 값을 두고 사유를 남긴다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects shape_change_keeps_operator_value
     *
     * @param  mixed  $b  기준 값
     * @param  mixed  $o  운영자 값
     * @param  mixed  $t  새 판 값
     * @return void 반환값 없음
     */
    #[DataProvider('shapeChanges')]
    public function test_모양이_바뀌고_양쪽이_고쳤으면_운영자_값을_두고_사유를_남긴다(mixed $b, mixed $o, mixed $t): void
    {
        $result = $this->merger()->merge(['field' => $b], ['field' => $o], ['field' => $t]);

        $this->assertSame(['field' => $o], $result->merged);
        $this->assertSame([['path' => 'field', 'reason' => 'shape_changed']], $result->conflicts);
        $this->assertSame('conflict', $result->verdict);
    }

    /**
     * 새 판이 값의 모양을 바꾼 경우 — 운영자 값은 기준과 같다.
     *
     * @return array<string, array{0: mixed, 1: mixed}> 경우 이름 => [기준(= 운영자 값), 새 판]
     */
    public static function shapeChangesUntouchedByOperator(): array
    {
        return [
            '스칼라 → 목록' => ['a,b', ['a', 'b', 'd']],
            '목록 → 구조체' => [['a'], ['a' => true, 'n' => true]],
            '문자 목록 → 객체 목록' => [['a'], [['code' => 'a'], ['code' => 'n']]],
            '구조체 → 스칼라' => [['x' => 1], 'x'],
        ];
    }

    /**
     * 운영자가 손대지 않은 칸은 새 판이 모양까지 바꿔도 새 판을 받는다 — 0단계 지름길(운영자 값 = 기준)이 1단계 모양 판정보다 앞이다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects decision_table_follows_layout_merge_semantics
     *
     * @param  mixed  $b  기준 값 (운영자 값도 같다)
     * @param  mixed  $t  새 판 값
     * @return void 반환값 없음
     */
    #[DataProvider('shapeChangesUntouchedByOperator')]
    public function test_모양이_바뀌어도_운영자가_안_고쳤으면_새_판을_받는다(mixed $b, mixed $t): void
    {
        $result = $this->merger()->merge(['field' => $b], ['field' => $b], ['field' => $t]);

        $this->assertSame(['field' => $t], $result->merged);
        $this->assertSame([], $result->conflicts, '운영자가 손대지 않은 칸에 「구조가 바뀌어 합치지 않음」을 남기지 않는다');
        $this->assertSame([['path' => 'field', 'kind' => 'key']], $result->applied);
        $this->assertSame('took_theirs', $result->verdict);
    }

    /**
     * 통째 교체로 선언된 칸은 값 통째로 판정한다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects replace_mode_compares_whole_value
     *
     * @return void 반환값 없음
     */
    public function test_통째_교체로_선언된_칸은_값_통째로_판정한다(): void
    {
        $base = ['accounts' => [['id' => 1, 'bank' => 'A']], 'ext' => ['a']];
        $theirs = ['accounts' => [['id' => 1, 'bank' => 'A'], ['id' => 2, 'bank' => 'B']], 'ext' => ['a', 'n']];
        $ours = ['accounts' => [['id' => 9, 'bank' => 'MINE']], 'ext' => ['a']];

        $result = $this->merger()->merge($base, $ours, $theirs, ['accounts' => ['merge' => 'replace']]);

        $this->assertSame([['id' => 9, 'bank' => 'MINE']], $result->merged['accounts'], '통째 교체 칸에는 새 항목을 끼우지 않는다');
        $this->assertSame([['path' => 'accounts', 'reason' => 'both_changed']], $result->conflicts);
        $this->assertSame(['a', 'n'], $result->merged['ext']);
    }

    /**
     * 통째 교체 칸도 운영자가 안 고쳤으면 새 판을 받는다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects replace_mode_compares_whole_value
     *
     * @return void 반환값 없음
     */
    public function test_통째_교체_칸도_운영자가_안_고쳤으면_새_판을_받는다(): void
    {
        $base = ['accounts' => [['id' => 1]]];
        $theirs = ['accounts' => [['id' => 1], ['id' => 2]]];

        $result = $this->merger()->merge($base, $base, $theirs, ['accounts' => ['merge' => 'replace']]);

        $this->assertSame($theirs, $result->merged);
        $this->assertSame([['path' => 'accounts', 'kind' => 'key']], $result->applied);
    }

    /**
     * 최대 개수를 넘기면 끼우지 않고 사유를 남긴다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects item_limit_stops_insertion
     *
     * @return void 반환값 없음
     */
    public function test_최대_개수를_넘기면_끼우지_않고_사유를_남긴다(): void
    {
        $base = ['menu' => self::menu('a')];
        $ours = ['menu' => self::menu('a', 'x', 'y')];
        $theirs = ['menu' => self::menu('a', 'n1', 'n2')];

        $result = $this->merger()->merge($base, $ours, $theirs, ['menu' => ['max_items' => 3]]);

        $this->assertSame($ours, $result->merged);
        $this->assertSame([['path' => 'menu', 'reason' => 'item_limit_exceeded']], $result->conflicts);
        $this->assertSame([], $result->applied);
    }

    /**
     * 스칼라 목록도 최대 개수에서 멈춘다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects item_limit_stops_insertion
     *
     * @return void 반환값 없음
     */
    public function test_스칼라_목록도_최대_개수에서_멈춘다(): void
    {
        $result = $this->merger()->merge(['t' => ['a']], ['t' => ['a', 'b']], ['t' => ['a', 'n1', 'n2']], ['t' => ['max_items' => 3]]);

        $this->assertSame(['a', 'n1', 'b'], $result->merged['t']);
        $this->assertSame([['path' => 't', 'reason' => 'item_limit_exceeded']], $result->conflicts);
    }

    /**
     * 끼우기 금지 조건이 막으면 넣지 않는다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects item_limit_stops_insertion
     *
     * @return void 반환값 없음
     */
    public function test_끼우기_금지_조건이_막으면_넣지_않는다(): void
    {
        $guard = fn (array $item, array $list): bool => $item['kind'] !== 'blocked';

        $result = $this->merger()->merge(
            ['menu' => self::menu('a')],
            ['menu' => self::menu('a', 'mine')],
            ['menu' => self::menu('a', 'blocked', 'ok')],
            ['menu' => ['insert_guard' => $guard]],
        );

        $this->assertSame(['a', 'ok', 'mine'], array_column($result->merged['menu'], 'kind'));
    }

    /**
     * 깊이 상한을 넘으면 그 자리는 운영자 값을 둔다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects depth_limit_keeps_operator_value
     *
     * @return void 반환값 없음
     */
    public function test_깊이_상한을_넘으면_그_자리는_운영자_값을_둔다(): void
    {
        $nest = function (mixed $leaf, string $marker): array {
            $value = ['leaf' => $leaf];
            for ($i = 0; $i < SettingsThreeWayMerger::MAX_DEPTH + 2; $i++) {
                $value = ['n' => $value, 'marker' => $marker];
            }

            return ['root' => $value];
        };

        $ours = $nest('o', 'ours');
        $result = $this->merger()->merge($nest('b', 'base'), $ours, $nest('t', 'theirs'));

        $this->assertContains('too_deep', array_column($result->conflicts, 'reason'));
        $this->assertSame($ours, $result->merged);
    }

    /**
     * 멱등 병합본을 새 기준으로 다시 돌리면 아무것도 바뀌지 않는다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects merge_is_idempotent
     *
     * @return void 반환값 없음
     */
    public function test_멱등_병합본을_새_기준으로_다시_돌리면_아무것도_바뀌지_않는다(): void
    {
        $base = ['menu' => self::menu('home', 'popular', 'shop', 'boards'), 'ext' => ['a']];
        $ours = ['menu' => self::menu('boards', 'home', 'shop'), 'ext' => ['a', 'mine']];
        $theirs = ['menu' => self::menu('home', 'new', 'popular', 'shop', 'coupons', 'boards'), 'ext' => ['a', 'n']];

        $first = $this->merger()->merge($base, $ours, $theirs);
        // 업데이트 뒤 스냅샷은 새 판 기본값이 된다 → 재실행은 기준 = 새 판
        $second = $this->merger()->merge($theirs, $first->merged, $theirs);
        $third = $this->merger()->merge($theirs, $second->merged, $theirs);

        $this->assertSame('merged', $first->verdict);
        $this->assertSame('kept', $second->verdict);
        $this->assertSame([], $second->applied);
        $this->assertSame($first->merged, $second->merged);
        $this->assertSame($first->merged, $third->merged);

        $kinds = array_column($first->merged['menu'], 'kind');
        $this->assertSame($kinds, array_values(array_unique($kinds)), '같은 kind 가 둘이 되지 않는다');
        $this->assertNotContains('popular', $kinds);
    }

    /**
     * 같은 기준으로 다시 돌려도 항목이 겹치지 않는다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects merge_is_idempotent
     *
     * @return void 반환값 없음
     */
    public function test_같은_기준으로_다시_돌려도_항목이_겹치지_않는다(): void
    {
        // 스냅샷 갱신 전에 같은 업데이트가 다시 돈 경우 — 기준이 옛 판 그대로
        $base = ['menu' => self::menu('home')];
        $theirs = ['menu' => self::menu('home', 'new')];

        $first = $this->merger()->merge($base, ['menu' => self::menu('home')], $theirs);
        $second = $this->merger()->merge($base, $first->merged, $theirs);

        $this->assertSame(['home', 'new'], array_column($second->merged['menu'], 'kind'));
        $this->assertSame([], $second->applied);
    }

    /**
     * 비교는 구조체 키 순서를 보지 않고 정수와 실수를 같게 본다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects decision_table_follows_layout_merge_semantics
     *
     * @return void 반환값 없음
     */
    public function test_비교는_구조체_키_순서를_보지_않고_정수와_실수를_같게_본다(): void
    {
        $this->assertTrue(SettingsThreeWayMerger::same(['a' => 1, 'b' => 2.0], ['b' => 2, 'a' => 1]));
        $this->assertFalse(SettingsThreeWayMerger::same(['a', 'b'], ['b', 'a']));
        $this->assertFalse(SettingsThreeWayMerger::same('1', 1));
        $this->assertFalse(SettingsThreeWayMerger::same(null, false));
    }

    /**
     * null 값은 없음과 다르다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects decision_table_follows_layout_merge_semantics
     *
     * @return void 반환값 없음
     */
    public function test_null_값은_없음과_다르다(): void
    {
        $result = $this->merger()->merge(['a' => null], ['a' => null], ['a' => 'x']);

        $this->assertSame(['a' => 'x'], $result->merged);
    }

    /**
     * 새 판이 그대로 둔 자리는 합칠 수 없는 모양이어도 사유를 남기지 않는다 — 식별 키 없는 목록을 운영자가 고쳤을 뿐인 경우.
     *
     * @scenario source=module, path=update_snapshot_base
     *
     * @effects object_list_merges_by_item_key
     *
     * @return void 반환값 없음
     */
    public function test_새_판이_그대로_둔_자리는_식별_키가_없어도_사유를_남기지_않는다(): void
    {
        $base = ['accounts' => [['bank' => '', 'number' => '']], 'ext' => ['a']];
        $ours = ['accounts' => [['bank' => 'A', 'number' => '1'], ['bank' => 'B', 'number' => '2']], 'ext' => ['a']];
        $theirs = ['accounts' => [['bank' => '', 'number' => '']], 'ext' => ['a', 'n']];

        $result = $this->merger()->merge($base, $ours, $theirs);

        $this->assertSame([], $result->conflicts);
        $this->assertSame($ours['accounts'], $result->merged['accounts']);
        $this->assertSame(['a', 'n'], $result->merged['ext']);
        $this->assertSame('merged', $result->verdict);
    }

    /**
     * 운영자가 손대지 않은 목록은 식별 키가 없어도 새 판을 따른다 — 합칠 것이 없고 통째로 바꾸면 된다.
     *
     * @scenario source=module, path=update_snapshot_base
     *
     * @effects object_list_merges_by_item_key
     *
     * @return void 반환값 없음
     */
    public function test_운영자가_손대지_않은_목록은_식별_키가_없어도_새_판을_따른다(): void
    {
        $base = ['rules' => [['min' => 0, 'rate' => 1], ['min' => 100, 'rate' => 2]], 'keep' => 1];
        $ours = $base;
        $theirs = ['rules' => [['min' => 0, 'rate' => 1], ['min' => 100, 'rate' => 3], ['min' => 500, 'rate' => 5]], 'keep' => 1];

        $result = $this->merger()->merge($base, $ours, $theirs);

        $this->assertSame($theirs['rules'], $result->merged['rules']);
        $this->assertSame([], $result->conflicts);
        $this->assertSame([['path' => 'rules', 'kind' => 'key']], $result->applied);
        $this->assertSame('took_theirs', $result->verdict);

        // 항목 안쪽의 식별 키 없는 목록도 같다 — 운영자가 바깥 항목의 다른 값을 고쳤어도 손대지 않은 안쪽 목록은 새 판을 따른다
        $base = ['menu' => [['id' => 'a', 'label' => 'A', 'rows' => [['v' => 1]]]]];
        $ours = ['menu' => [['id' => 'a', 'label' => 'A2', 'rows' => [['v' => 1]]]]];
        $theirs = ['menu' => [['id' => 'a', 'label' => 'A', 'rows' => [['v' => 1], ['v' => 2]]]]];

        $result = $this->merger()->merge($base, $ours, $theirs);

        $this->assertSame('A2', $result->merged['menu'][0]['label']);
        $this->assertSame([['v' => 1], ['v' => 2]], $result->merged['menu'][0]['rows']);
        $this->assertSame([], $result->conflicts);
    }

    /**
     * 운영자가 손대지 않은 목록.
     *
     * @return array<string, array{0: list<mixed>, 1: list<mixed>}> 경우 이름 => [기준(= 운영자 값), 새 판]
     */
    public static function untouchedLists(): array
    {
        return [
            '항목 목록 — 순서만 바뀜' => [self::menu('home', 'popular', 'shop', 'boards'), self::menu('boards', 'home', 'popular', 'shop')],
            '항목 목록 — 순서가 바뀌고 한 건 늘어남' => [self::menu('home', 'popular', 'shop', 'boards'), self::menu('boards', 'new', 'home', 'popular', 'shop')],
            '스칼라 목록 — 순서만 바뀜' => [['jpg', 'png', 'gif'], ['gif', 'jpg', 'png']],
            '스칼라 목록 — 순서가 바뀌고 한 건 늘어남' => [['jpg', 'png', 'gif'], ['webp', 'gif', 'jpg', 'png']],
        ];
    }

    /**
     * 운영자가 손대지 않은 목록은 새 판의 순서까지 통째로 따른다 — 항목을 맞춰 합치면 운영자 순서(= 옛 순서)가 남는다.
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects decision_table_follows_layout_merge_semantics
     *
     * @param  list<mixed>  $base  기준이자 운영자 값
     * @param  list<mixed>  $theirs  새 판
     * @return void 반환값 없음
     */
    #[DataProvider('untouchedLists')]
    public function test_운영자가_손대지_않은_목록은_새_판의_순서까지_따른다(array $base, array $theirs): void
    {
        // other 는 운영자가 고친 칸 — 카테고리 전체가 아니라 그 목록만 손대지 않은 경우다
        $result = $this->merger()->merge(
            ['list' => $base, 'other' => 1],
            ['list' => $base, 'other' => 2],
            ['list' => $theirs, 'other' => 1],
        );

        $this->assertSame($theirs, $result->merged['list']);
        $this->assertSame(2, $result->merged['other']);
        $this->assertSame([['path' => 'list', 'kind' => 'key']], $result->applied);
        $this->assertSame([], $result->conflicts);

        // 항목 안쪽의 목록도 같다
        $nested = $this->merger()->merge(
            ['menu' => [['id' => 'a', 'label' => 'A', 'tags' => $base]]],
            ['menu' => [['id' => 'a', 'label' => 'A2', 'tags' => $base]]],
            ['menu' => [['id' => 'a', 'label' => 'A', 'tags' => $theirs]]],
        );

        $this->assertSame($theirs, $nested->merged['menu'][0]['tags']);
        $this->assertSame('A2', $nested->merged['menu'][0]['label']);
    }
}
