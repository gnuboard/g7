<?php

namespace Tests\Feature\Extension;

use App\Extension\TemplateManager;
use App\Services\TemplateSettingsService;
use App\Support\ExtensionStoragePath;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Concerns\BuildsLayoutMergeFixtures;
use Tests\TestCase;

/**
 * 템플릿 업데이트가 저장된 헤더 메뉴에 새 판의 기본 항목을 들인다 — 수용 기준 6개.
 *
 * 결함(수정 전): 설정 조회가 섹션 1단 키만 합쳐(`array_merge(기본값, 저장값)`) 메뉴처럼 배열 하나가 한 키인 값은
 * 저장값이 기본값을 통째로 이겼다. 메뉴를 한 번이라도 저장한 사이트는 업데이트해도 새 판이 더한 메뉴 항목이 들어오지
 * 않았다. 업데이트는 설정 캐시만 비우고 저장 파일을 건드리지 않았다.
 *
 * 실제 업데이트(`updateTemplate`)를 돌려 잰다 — 이전 판 기본 메뉴 `home, popular, shop, boards`, 운영자가 `boards` 를
 * 앞으로 옮기고 `shop` 이름을 바꾸고 `popular` 를 지우고 링크를 더한 상태에서 새 판 `home, new, popular, shop,
 * coupons, boards` 로 올린다. 스냅샷 도입 전에 설치된 사이트라 기준은 업데이트 백업에서 뜬다.
 *
 * @scenario-manifest tests/scenarios/extension-settings-three-way-merge.yaml
 */
class TemplateMenuSettingsMergeTest extends TestCase
{
    use BuildsLayoutMergeFixtures;
    use DatabaseTransactions;

    private const OLD = ['home', 'popular', 'shop', 'boards'];

    private const NEW = ['home', 'new', 'popular', 'shop', 'coupons', 'boards'];

    /**
     * 픽스처 디스크 산출물을 정리합니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        $this->cleanupLayoutMergeFixtures();

        parent::tearDown();
    }

    /**
     * 메뉴 칸 하나를 가진 설정 선언.
     *
     * @param  list<string>  $kinds  기본 메뉴의 자동 항목 순서
     * @param  list<string>  $autoKinds  선언된 자동 항목 종류
     * @return array<string, mixed> 선언
     */
    private function declaration(array $kinds, array $autoKinds = self::NEW): array
    {
        return [
            '_meta' => ['version' => '2.0.0', 'categories' => ['header']],
            'sections' => ['header' => ['label' => '헤더']],
            'defaults' => ['header' => [
                'max_boards' => 5,
                'menu' => array_map(fn (string $kind) => ['id' => $kind, 'kind' => $kind, 'label' => [], 'is_active' => true, 'visibility' => 'all', 'roles' => [], 'children' => []], $kinds),
            ]],
            'schema' => ['header' => [
                'max_boards' => ['type' => 'integer', 'label' => '게시판 수'],
                'menu' => ['type' => 'menu', 'label' => '메뉴', 'auto_items' => array_fill_keys($autoKinds, ['label' => '자동'])],
            ]],
            'frontend_schema' => ['header' => ['expose' => true]],
        ];
    }

    /**
     * 이전 판 템플릿을 설치된 상태로 만들고 운영자가 메뉴를 고쳐 저장한 상태까지 준비합니다.
     *
     * @return void 반환값 없음
     */
    private function installOldVersionWithOperatorMenu(): void
    {
        $this->makeFixtureTemplate(['home.json' => ['version' => '1.0.0', 'layout_name' => 'home', 'components' => []]]);
        $this->writeFixtureTemplateManifest();
        $this->fixturePaths[] = ExtensionStoragePath::template($this->fixtureTemplate);

        $root = base_path("templates/{$this->fixtureTemplate}");
        File::ensureDirectoryExists($root.'/config/settings');
        File::put($root.'/config/settings/defaults.json', json_encode($this->declaration(self::OLD, self::OLD), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $service = app()->make(TemplateSettingsService::class);
        $this->assertTrue($service->save($this->fixtureTemplate, ['header' => ['max_boards' => 7, 'menu' => [
            ['id' => 'boards', 'kind' => 'boards'],
            ['id' => 'shop', 'kind' => 'shop', 'label' => ['ko' => '장터'], 'visibility' => 'roles', 'roles' => ['vip']],
            ['id' => 'ext1', 'kind' => 'link', 'label' => ['ko' => '외부'], 'url' => 'https://example.com', 'new_tab' => true],
            ['id' => 'home', 'kind' => 'home'],
        ]]]));
    }

    /**
     * 새 판을 번들 디렉토리에 둡니다 — 매니페스트 버전과 설정 기본값만 다르다.
     *
     * @param  string  $version  새 판 번호
     * @param  list<string>  $kinds  새 판 기본 메뉴
     * @param  array<string, mixed>|null  $declaration  새 판 설정 선언 통째 (주면 `$kinds` 대신 쓴다)
     * @return void 반환값 없음
     */
    private function stageBundledVersion(string $version, array $kinds = self::NEW, ?array $declaration = null): void
    {
        $bundled = base_path("templates/_bundled/{$this->fixtureTemplate}");
        $this->fixturePaths[] = $bundled;
        File::deleteDirectory($bundled);
        File::copyDirectory(base_path("templates/{$this->fixtureTemplate}"), $bundled);

        $manifest = json_decode(File::get("{$bundled}/template.json"), true);
        $manifest['version'] = $version;
        File::put("{$bundled}/template.json", json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        File::put("{$bundled}/config/settings/defaults.json", json_encode($declaration ?? $this->declaration($kinds), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    /**
     * 실제 업데이트를 실행합니다.
     *
     * @param  string  $strategy  레이아웃 처리 방식 (`keep`|`overwrite`)
     * @return array<string, mixed> 업데이트 결과
     */
    private function runUpdate(string $strategy = 'keep'): array
    {
        $manager = app(TemplateManager::class);
        $manager->loadTemplates();

        return $manager->updateTemplate($this->fixtureTemplate, true, null, $strategy, 'bundled');
    }

    /**
     * 저장된 메뉴를 읽습니다.
     *
     * @return list<array<string, mixed>> 메뉴 항목
     */
    private function storedMenu(): array
    {
        $path = ExtensionStoragePath::template($this->fixtureTemplate, 'settings').'/header.json';

        return json_decode(File::get($path), true)['menu'];
    }

    /**
     * 레이아웃 처리 방식.
     *
     * @return array<string, array{0: string}> 방식 이름 => [방식]
     */
    public static function strategies(): array
    {
        return ['수정 유지' => ['keep'], '모두 교체' => ['overwrite']];
    }

    /**
     * 수용 기준 ①③④ — 저장된 메뉴의 선언된 자리에 새 자동 항목이 한 건씩 들어오고, 운영자가 바꾼 이름·순서·보이는
     * 대상은 그대로이며, 레이아웃 처리 방식이 달라도 결과가 같다.
     *
     * @scenario source=template, path=update_backup_base
     *
     * @effects new_auto_item_enters_saved_menu_at_declared_place, operator_label_order_visibility_survive, layout_strategy_does_not_change_settings_result
     *
     * @param  string  $strategy  레이아웃 처리 방식
     * @return void 반환값 없음
     */
    #[DataProvider('strategies')]
    public function test_new_items_enter_saved_menu_and_operator_edits_survive(string $strategy): void
    {
        $this->installOldVersionWithOperatorMenu();
        $this->stageBundledVersion('1.1.0');

        $result = $this->runUpdate($strategy);

        $this->assertTrue($result['success']);
        $menu = $this->storedMenu();

        // coupons 는 앞 이웃 shop 뒤, new 는 앞 이웃 home 뒤 — 운영자 순서(boards 먼저)는 그대로다
        $this->assertSame(['boards', 'shop', 'coupons', 'ext1', 'home', 'new'], array_column($menu, 'id'));
        $this->assertSame(1, count(array_filter($menu, fn (array $item) => $item['kind'] === 'new')));
        $this->assertSame(1, count(array_filter($menu, fn (array $item) => $item['kind'] === 'coupons')));

        $shop = $menu[1];
        $this->assertSame(['ko' => '장터'], $shop['label']);
        $this->assertSame('roles', $shop['visibility']);
        $this->assertSame(['vip'], $shop['roles']);
        $this->assertSame('https://example.com', $menu[3]['url']);
        $this->assertTrue($menu[3]['new_tab']);

        $stored = json_decode(File::get(ExtensionStoragePath::template($this->fixtureTemplate, 'settings').'/header.json'), true);
        $this->assertSame(7, $stored['max_boards'], '운영자가 바꾼 다른 칸도 그대로다');

        $this->assertSame(2, $result['settings_sync']['applied_count']);
        $this->assertSame(0, $result['settings_sync']['kept_no_base_count']);
        $this->assertSame(
            ['header.menu[kind=new]', 'header.menu[kind=coupons]'],
            array_column($result['settings_sync']['entries'][0]['applied'], 'path')
        );
    }

    /**
     * 수용 기준 ②⑥ — 운영자가 지운 항목은 업데이트를 세 번 거듭해도 돌아오지 않고, 다시 돌려도 항목이 겹치지 않는다.
     *
     * @scenario source=template, path=rerun
     *
     * @effects removed_item_never_returns, rerun_changes_nothing
     *
     * @return void 반환값 없음
     */
    public function test_removed_item_never_returns_across_repeated_updates(): void
    {
        $this->installOldVersionWithOperatorMenu();

        $counts = [];
        foreach (['1.1.0', '1.2.0', '1.3.0'] as $version) {
            $this->stageBundledVersion($version);
            $result = $this->runUpdate();
            $counts[] = $result['settings_sync']['applied_count'];

            $kinds = array_column($this->storedMenu(), 'kind');
            $this->assertNotContains('popular', $kinds, "{$version}: 지운 항목이 돌아오지 않는다");
            $this->assertSame(1, array_count_values($kinds)['new'], "{$version}: new 는 하나다");
            $this->assertSame(1, array_count_values($kinds)['coupons'], "{$version}: coupons 는 하나다");
            $this->assertCount(6, $kinds);
        }

        $this->assertSame([2, 0, 0], $counts, '첫 업데이트만 반영하고 그 뒤는 반영할 것이 없다');
    }

    /**
     * 운영자가 새 자동 항목을 이미 하위 메뉴에 넣어 뒀으면 다시 끼우지 않는다 — 자동 항목은 메뉴 전체에 한 번이다.
     *
     * @scenario source=template, path=update_backup_base
     *
     * @effects new_auto_item_enters_saved_menu_at_declared_place
     *
     * @return void 반환값 없음
     */
    public function test_auto_item_already_placed_by_operator_is_not_inserted_again(): void
    {
        $this->installOldVersionWithOperatorMenu();

        // 이전 판 선언이 new 를 자동 항목으로 이미 허용하던 사이트 — 운영자가 링크 아래에 넣어 뒀다
        $path = ExtensionStoragePath::template($this->fixtureTemplate, 'settings').'/header.json';
        $stored = json_decode(File::get($path), true);
        $stored['menu'][2]['children'] = [['id' => 'mynew', 'kind' => 'new', 'label' => [], 'is_active' => true, 'visibility' => 'all', 'roles' => [], 'children' => []]];
        File::put($path, json_encode($stored));
        File::put(
            base_path("templates/{$this->fixtureTemplate}/config/settings/defaults.json"),
            json_encode($this->declaration(self::OLD, self::NEW))
        );

        $this->stageBundledVersion('1.1.0');
        $result = $this->runUpdate();

        $menu = $this->storedMenu();
        $this->assertSame(['boards', 'shop', 'coupons', 'ext1', 'home'], array_column($menu, 'id'));
        $this->assertSame('new', $menu[3]['children'][0]['kind']);
        $this->assertSame(1, $result['settings_sync']['applied_count']);
    }

    /**
     * 기본 사용자 템플릿의 실제 설정 선언에서 주어진 자동 항목을 뺀 판.
     *
     * 기획전 자동 항목이 생기기 전 판(1.5.0)은 `['exhibitions', 'time_sales']`, 타임세일 자동 항목이 생기기 전 판(1.5.1)은
     * `['time_sales']` 를 뺀 모양이다. 아무것도 빼지 않으면 지금 판이다.
     *
     * @param  list<string>  $without  뺄 자동 항목 종류
     * @return array<string, mixed> 선언
     */
    private function basicDeclaration(array $without = []): array
    {
        $declaration = json_decode(File::get(base_path('templates/_bundled/sirsoft-basic/config/settings/defaults.json')), true);

        $declaration['defaults']['header']['menu'] = array_values(array_filter(
            $declaration['defaults']['header']['menu'],
            fn (array $item) => ! in_array($item['kind'], $without, true)
        ));
        foreach ($without as $kind) {
            unset($declaration['schema']['header']['menu']['auto_items'][$kind]);
        }

        return $declaration;
    }

    /**
     * 기본 사용자 템플릿 이전 판(기획전 없음)을 설치하고 운영자 메뉴를 저장해 둡니다.
     *
     * @param  list<array<string, mixed>>  $menu  운영자가 저장한 메뉴
     * @return void 반환값 없음
     */
    private function installBasicWithoutExhibitions(array $menu): void
    {
        $this->installBasicDeclaration($menu, $this->basicDeclaration(['exhibitions', 'time_sales']));
    }

    /**
     * 기본 사용자 템플릿의 주어진 선언 판을 설치하고 운영자 메뉴를 저장해 둡니다.
     *
     * @param  list<array<string, mixed>>  $menu  운영자가 저장한 메뉴
     * @param  array<string, mixed>  $declaration  설치할 판의 설정 선언
     * @return void 반환값 없음
     */
    private function installBasicDeclaration(array $menu, array $declaration): void
    {
        $this->makeFixtureTemplate(['home.json' => ['version' => '1.0.0', 'layout_name' => 'home', 'components' => []]]);
        $this->writeFixtureTemplateManifest();
        $this->fixturePaths[] = ExtensionStoragePath::template($this->fixtureTemplate);

        $root = base_path("templates/{$this->fixtureTemplate}");
        File::ensureDirectoryExists($root.'/config/settings');
        File::put($root.'/config/settings/defaults.json', json_encode($declaration, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $service = app()->make(TemplateSettingsService::class);
        $this->assertTrue($service->save($this->fixtureTemplate, ['header' => ['menu' => $menu]]));
    }

    /**
     * 기본 사용자 템플릿 — 헤더 메뉴를 저장해 둔 기존 사이트도 업데이트하면 「기획전」 이 쿠폰존 바로 뒤에 한 번 들어오고,
     * 다른 항목(이름·순서·링크)은 그대로이며, 다시 업데이트해도 겹치지 않는다.
     *
     * @scenario source=template, path=update_backup_base
     *
     * @effects new_auto_item_enters_saved_menu_at_declared_place, operator_label_order_visibility_survive, rerun_changes_nothing
     *
     * @return void 반환값 없음
     */
    public function test_basic_template_exhibitions_enter_saved_menu_right_after_coupons(): void
    {
        $this->installBasicWithoutExhibitions([
            ['id' => 'home', 'kind' => 'home'],
            ['id' => 'shop', 'kind' => 'shop', 'label' => ['ko' => '장터']],
            ['id' => 'coupons', 'kind' => 'coupons'],
            ['id' => 'ext1', 'kind' => 'link', 'label' => ['ko' => '외부'], 'url' => 'https://example.com'],
            ['id' => 'boards', 'kind' => 'boards'],
        ]);
        $this->stageBundledVersion('1.1.0', declaration: $this->basicDeclaration(['time_sales']));

        $result = $this->runUpdate();

        $this->assertTrue($result['success']);
        $menu = $this->storedMenu();
        $this->assertSame(['home', 'shop', 'coupons', 'exhibitions', 'ext1', 'boards'], array_column($menu, 'id'));
        $this->assertSame('exhibitions', $menu[3]['kind']);
        $this->assertTrue($menu[3]['is_active']);
        $this->assertSame('all', $menu[3]['visibility']);
        $this->assertSame(['ko' => '장터'], $menu[1]['label'], '운영자가 바꾼 이름은 그대로다');
        $this->assertSame('https://example.com', $menu[4]['url']);
        $this->assertSame(['header.menu[kind=exhibitions]'], array_column($result['settings_sync']['entries'][0]['applied'], 'path'));

        // 다시 업데이트해도 겹치지 않는다 — 운영자가 지운 새글·인기글도 돌아오지 않는다
        $this->stageBundledVersion('1.2.0', declaration: $this->basicDeclaration(['time_sales']));
        $rerun = $this->runUpdate();

        $this->assertSame(0, $rerun['settings_sync']['applied_count']);
        $this->assertSame(['home', 'shop', 'coupons', 'exhibitions', 'ext1', 'boards'], array_column($this->storedMenu(), 'id'));
    }

    /**
     * 기본 사용자 템플릿 — 운영자가 쿠폰존을 지운 메뉴에는 기본 메뉴 순서의 가장 가까운 앞 항목(쇼핑) 뒤에 들어온다.
     *
     * @scenario source=template, path=update_backup_base
     *
     * @effects new_item_is_inserted_after_previous_neighbour, removed_item_never_returns
     *
     * @return void 반환값 없음
     */
    public function test_basic_template_exhibitions_fall_back_to_nearest_previous_item_when_coupons_removed(): void
    {
        $this->installBasicWithoutExhibitions([
            ['id' => 'boards', 'kind' => 'boards'],
            ['id' => 'home', 'kind' => 'home'],
            ['id' => 'shop', 'kind' => 'shop'],
        ]);
        $this->stageBundledVersion('1.1.0', declaration: $this->basicDeclaration(['time_sales']));

        $result = $this->runUpdate();

        $this->assertSame(['boards', 'home', 'shop', 'exhibitions'], array_column($this->storedMenu(), 'id'));
        $this->assertNotContains('coupons', array_column($this->storedMenu(), 'kind'), '지운 쿠폰존은 돌아오지 않는다');
        $this->assertSame(1, $result['settings_sync']['applied_count']);
    }

    /**
     * 기본 사용자 템플릿 — 메뉴가 이미 30개(상한)면 넣지 않고 운영자 메뉴를 그대로 둔다.
     *
     * @scenario source=template, path=update_backup_base
     *
     * @effects item_limit_stops_insertion
     *
     * @return void 반환값 없음
     */
    public function test_basic_template_exhibitions_respect_menu_item_limit(): void
    {
        $menu = [['id' => 'coupons', 'kind' => 'coupons']];
        for ($i = 1; $i <= 29; $i++) {
            $menu[] = ['id' => "l{$i}", 'kind' => 'link', 'label' => ['ko' => "링크 {$i}"], 'url' => "https://example.com/{$i}"];
        }
        $this->installBasicWithoutExhibitions($menu);
        $this->stageBundledVersion('1.1.0', declaration: $this->basicDeclaration(['time_sales']));

        $result = $this->runUpdate();

        $stored = $this->storedMenu();
        $this->assertCount(30, $stored);
        $this->assertNotContains('exhibitions', array_column($stored, 'kind'));
        $this->assertSame(0, $result['settings_sync']['applied_count']);
    }

    /**
     * 기본 사용자 템플릿 — 1.5.1(타임세일 자동 항목 없음)에서 메뉴를 저장해 둔 사이트가 업데이트하면 「타임세일」 이 기획전 바로 뒤에
     * 한 번 들어오고, 운영자 항목은 그대로이며, 다시 업데이트해도 겹치지 않는다.
     *
     * @scenario source=template, path=update_backup_base
     *
     * @effects new_auto_item_enters_saved_menu_at_declared_place, operator_label_order_visibility_survive, rerun_changes_nothing
     *
     * @return void 반환값 없음
     */
    public function test_basic_template_time_sales_enter_saved_menu_right_after_exhibitions(): void
    {
        $this->installBasicDeclaration([
            ['id' => 'home', 'kind' => 'home'],
            ['id' => 'shop', 'kind' => 'shop', 'label' => ['ko' => '장터']],
            ['id' => 'coupons', 'kind' => 'coupons'],
            ['id' => 'exhibitions', 'kind' => 'exhibitions'],
            ['id' => 'ext1', 'kind' => 'link', 'label' => ['ko' => '외부'], 'url' => 'https://example.com'],
            ['id' => 'boards', 'kind' => 'boards'],
        ], $this->basicDeclaration(['time_sales']));
        $this->stageBundledVersion('1.1.0', declaration: $this->basicDeclaration());

        $result = $this->runUpdate();

        $this->assertTrue($result['success']);
        $menu = $this->storedMenu();
        $this->assertSame(['home', 'shop', 'coupons', 'exhibitions', 'time_sales', 'ext1', 'boards'], array_column($menu, 'id'));
        $this->assertSame('time_sales', $menu[4]['kind']);
        $this->assertTrue($menu[4]['is_active']);
        $this->assertSame('all', $menu[4]['visibility']);
        $this->assertSame(['ko' => '장터'], $menu[1]['label'], '운영자가 바꾼 이름은 그대로다');
        $this->assertSame(['header.menu[kind=time_sales]'], array_column($result['settings_sync']['entries'][0]['applied'], 'path'));

        $this->stageBundledVersion('1.2.0', declaration: $this->basicDeclaration());
        $rerun = $this->runUpdate();

        $this->assertSame(0, $rerun['settings_sync']['applied_count']);
        $this->assertSame(['home', 'shop', 'coupons', 'exhibitions', 'time_sales', 'ext1', 'boards'], array_column($this->storedMenu(), 'id'));
    }

    /**
     * 기본 사용자 템플릿 — 1.5.0(기획전·타임세일 모두 없음)에서 바로 올라와도 둘 다 쿠폰존 뒤에 기본 순서(기획전 → 타임세일)로 들어온다.
     *
     * @scenario source=template, path=update_backup_base
     *
     * @effects new_item_is_inserted_after_previous_neighbour, removed_item_never_returns
     *
     * @return void 반환값 없음
     */
    public function test_basic_template_time_sales_order_and_fallback_neighbour(): void
    {
        $this->installBasicWithoutExhibitions([
            ['id' => 'home', 'kind' => 'home'],
            ['id' => 'coupons', 'kind' => 'coupons'],
            ['id' => 'boards', 'kind' => 'boards'],
        ]);
        $this->stageBundledVersion('1.1.0', declaration: $this->basicDeclaration());

        $this->runUpdate();

        $this->assertSame(['home', 'coupons', 'exhibitions', 'time_sales', 'boards'], array_column($this->storedMenu(), 'id'));
    }

    /**
     * 기본 사용자 템플릿 — 운영자가 기획전을 지워 둔 1.5.1 메뉴에는 타임세일이 쿠폰존 뒤에 들어오고 기획전은 돌아오지 않는다.
     *
     * @scenario source=template, path=update_backup_base
     *
     * @effects new_item_is_inserted_after_previous_neighbour, removed_item_never_returns
     *
     * @return void 반환값 없음
     */
    public function test_basic_template_time_sales_fall_back_to_coupons_when_exhibitions_removed(): void
    {
        $this->installBasicDeclaration([
            ['id' => 'home', 'kind' => 'home'],
            ['id' => 'coupons', 'kind' => 'coupons'],
            ['id' => 'boards', 'kind' => 'boards'],
        ], $this->basicDeclaration(['time_sales']));
        $this->stageBundledVersion('1.1.0', declaration: $this->basicDeclaration());

        $result = $this->runUpdate();

        $this->assertSame(['home', 'coupons', 'time_sales', 'boards'], array_column($this->storedMenu(), 'id'));
        $this->assertNotContains('exhibitions', array_column($this->storedMenu(), 'kind'), '지운 기획전은 돌아오지 않는다');
        $this->assertSame(1, $result['settings_sync']['applied_count']);
    }

    /**
     * 기본 사용자 템플릿 — 타임세일이 들어온 뒤 운영자가 지우면 다음 업데이트에도 되살아나지 않고, 운영자가 이미 다른 자리(하위 메뉴)에
     * 둔 타임세일은 다시 넣지 않는다(같은 자동 항목은 하나).
     *
     * @scenario source=template, path=update_backup_base
     *
     * @effects removed_item_never_returns
     *
     * @return void 반환값 없음
     */
    public function test_basic_template_time_sales_removed_or_already_placed_is_not_inserted(): void
    {
        // 지운 경우 — 기준 판(지금 판)에 타임세일이 있고 운영자 메뉴에 없다
        $this->installBasicDeclaration([
            ['id' => 'home', 'kind' => 'home'],
            ['id' => 'exhibitions', 'kind' => 'exhibitions'],
        ], $this->basicDeclaration());
        $this->stageBundledVersion('1.1.0', declaration: $this->basicDeclaration());

        $this->runUpdate();

        $this->assertNotContains('time_sales', array_column($this->storedMenu(), 'kind'), '지운 타임세일은 돌아오지 않는다');
    }

    /**
     * 기본 사용자 템플릿 — 운영자가 타임세일을 이미 다른 id 로 하위 메뉴에 넣어 두었으면 업데이트가 또 넣지 않는다.
     *
     * @scenario source=template, path=update_backup_base
     *
     * @effects new_auto_item_enters_saved_menu_at_declared_place, merge_is_idempotent
     *
     * @return void 반환값 없음
     */
    public function test_basic_template_time_sales_already_placed_by_operator_is_not_inserted_again(): void
    {
        $this->installBasicDeclaration([
            ['id' => 'home', 'kind' => 'home'],
            ['id' => 'exhibitions', 'kind' => 'exhibitions'],
            ['id' => 'more', 'kind' => 'link', 'label' => ['ko' => '더보기'], 'url' => '', 'children' => [
                ['id' => 'my-ts', 'kind' => 'time_sales'],
            ]],
        ], $this->basicDeclaration(['time_sales']));
        $this->stageBundledVersion('1.1.0', declaration: $this->basicDeclaration());

        $result = $this->runUpdate();

        $menu = $this->storedMenu();
        $this->assertSame(['home', 'exhibitions', 'more'], array_column($menu, 'id'));
        $this->assertSame('my-ts', $menu[2]['children'][0]['id']);
        $this->assertSame(0, $result['settings_sync']['applied_count']);
    }

    /**
     * 수용 기준 ⑤ — 기본 사용자 템플릿에는 PHP 파일이 없다(병합은 코어가 선언만 보고 한다).
     *
     * @scenario source=template, path=update_snapshot_base
     *
     * @effects template_ships_no_php
     *
     * @return void 반환값 없음
     */
    public function test_bundled_user_template_ships_no_php(): void
    {
        $php = array_filter(
            File::allFiles(base_path('templates/_bundled/sirsoft-basic')),
            fn (\SplFileInfo $file) => $file->getExtension() === 'php' && ! str_contains($file->getPathname(), 'node_modules')
        );

        $this->assertSame([], array_values(array_map(fn (\SplFileInfo $file) => $file->getFilename(), $php)));
    }
}
