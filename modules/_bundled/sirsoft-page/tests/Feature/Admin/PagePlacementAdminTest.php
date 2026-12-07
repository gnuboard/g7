<?php

namespace Modules\Sirsoft\Page\Tests\Feature\Admin;

require_once __DIR__.'/../../FeatureTestCase.php';
require_once __DIR__.'/../../Concerns/RegistersPlacementPosition.php';

use App\Enums\LayoutExtensionType;
use App\Enums\LayoutSourceType;
use App\Extension\HookManager;
use App\Models\LayoutExtension;
use App\Models\Template;
use App\Models\User;
use Modules\Sirsoft\Page\Models\Page;
use Modules\Sirsoft\Page\Models\PagePlacement;
use Modules\Sirsoft\Page\Tests\Concerns\RegistersPlacementPosition;
use Modules\Sirsoft\Page\Tests\FeatureTestCase;

/**
 * 관리자 화면 노출 API — 페이지를 자리에 올리고, 순서와 표시 설정을 바꾸고, 뺀다(매니페스트 page-placements-admin.yaml).
 */
class PagePlacementAdminTest extends FeatureTestCase
{
    use RegistersPlacementPosition;

    private const URL = '/api/modules/sirsoft-page/admin/placements';

    private User $admin;

    /**
     * 테스트 환경 설정
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->createAdminUser([
            'sirsoft-page.pages.read',
            'sirsoft-page.pages.update',
            'sirsoft-page.pages.delete',
        ]);
    }

    /**
     * 수정 권한이 없으면 저장 계열 요청이 403 이고, 조회 권한도 없으면 목록도 403 이다.
     *
     * @scenario case=permissions_gate_read_and_write
     *
     * @effects store_requires_update_permission, index_requires_read_permission
     *
     * @return void 반환값 없음
     */
    public function test_permissions_gate_read_and_write(): void
    {
        $page = $this->publishedPage(['slug' => 'test-adm-perm']);
        $placement = $this->place($page);
        $reader = $this->createAdminUser(['sirsoft-page.pages.read']);
        $outsider = $this->createAdminUser([]);

        // 로그인하지 않으면 조회도 안 된다
        $this->getJson(self::URL.'/positions')->assertStatus(401);

        $this->actingAs($reader)->getJson(self::URL.'?position=home_content_top')->assertOk();
        $this->actingAs($reader)->getJson(self::URL.'/positions')->assertOk()->assertJsonPath('data.abilities.can_update', false);
        $this->actingAs($reader)->postJson(self::URL, ['page_id' => $page->id, 'position' => 'home_content_bottom'])->assertStatus(403);
        $this->actingAs($reader)->putJson(self::URL.'/'.$placement->id, ['is_active' => false])->assertStatus(403);
        $this->actingAs($reader)->deleteJson(self::URL.'/'.$placement->id)->assertStatus(403);
        $this->actingAs($reader)->patchJson(self::URL.'/reorder', ['position' => 'home_content_top', 'ids' => [$placement->id]])->assertStatus(403);
        $this->actingAs($reader)->patchJson(self::URL, ['ids' => [$placement->id], 'action' => 'detach'])->assertStatus(403);
        $this->actingAs($reader)->putJson('/api/modules/sirsoft-page/admin/pages/'.$page->id.'/placements', ['placements' => []])->assertStatus(403);

        $this->actingAs($outsider)->getJson(self::URL.'?position=home_content_top')->assertStatus(403);
        $this->actingAs($outsider)->getJson(self::URL.'/positions')->assertStatus(403);
        $this->assertDatabaseHas('page_placements', ['id' => $placement->id, 'is_active' => true]);
    }

    /**
     * 자리 목록은 등록된 자리를 탭 순서로 내고 올린 수, 상한, 수정 가능 여부를 함께 싣는다.
     *
     * @scenario case=positions_list_carries_counts_and_limits
     *
     * @effects positions_list_registered_in_order, positions_carry_counts_and_limit
     *
     * @return void 반환값 없음
     */
    public function test_positions_list_carries_counts_and_limits(): void
    {
        $this->registerPlacementPosition(['key' => 'acme_event_content', 'label' => ['ko' => '이벤트 본문', 'en' => 'Event body'], 'order' => 15, 'limit' => 2]);
        $this->place($this->publishedPage(['slug' => 'test-adm-pos-a']));
        $this->place($this->publishedPage(['slug' => 'test-adm-pos-b']), 'home_content_top', ['is_active' => false]);

        $response = $this->actingAs($this->admin)->withHeaders(['Accept-Language' => 'ko'])->getJson(self::URL.'/positions')->assertOk();

        $positions = $response->json('data.positions');
        $this->assertSame(['home_content_top', 'acme_event_content', 'home_content_bottom'], array_column($positions, 'key'));
        $this->assertEquals(['count' => 2, 'active_count' => 1, 'limit' => 5, 'registered' => true], array_intersect_key($positions[0], array_flip(['count', 'active_count', 'limit', 'registered'])));
        $this->assertSame('sirsoft-page.admin.placement.position.home_content_top', $positions[0]['label_key']);
        $this->assertNull($positions[1]['label_key']);
        $this->assertSame('이벤트 본문', $positions[1]['label']);
        $this->assertSame(2, $positions[1]['limit']);
        $this->assertSame(0, $positions[2]['count']);
        $this->assertTrue($response->json('data.abilities.can_update'));
    }

    /**
     * 올린 페이지는 그 자리의 맨 뒤에 놓이고, 표시 설정은 기본으로 본문만이다.
     *
     * @scenario case=store_appends_page_to_the_end_of_the_position
     *
     * @effects store_appends_to_end, store_defaults_to_body_only
     *
     * @return void 반환값 없음
     */
    public function test_store_appends_page_to_the_end_of_the_position(): void
    {
        $this->place($this->publishedPage(['slug' => 'test-adm-first']), 'home_content_top', ['sort_order' => 4]);
        $page = $this->publishedPage(['slug' => 'test-adm-second', 'title' => ['ko' => '둘째', 'en' => 'Second']]);

        $response = $this->actingAs($this->admin)->withHeaders(['Accept-Language' => 'ko'])
            ->postJson(self::URL, ['page_id' => $page->id, 'position' => 'home_content_top']);

        $response->assertStatus(201)
            ->assertJsonPath('data.position', 'home_content_top')
            ->assertJsonPath('data.sort_order', 5)
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.show_title', false)
            ->assertJsonPath('data.show_more_link', false)
            ->assertJsonPath('data.max_height', null)
            ->assertJsonPath('data.empty_locale', 'hide')
            ->assertJsonPath('data.page.slug', 'test-adm-second')
            ->assertJsonPath('data.page.title', '둘째')
            ->assertJsonPath('data.abilities.can_update', true);

        $list = $this->actingAs($this->admin)->getJson(self::URL.'?position=home_content_top')->assertOk()->json('data.items');
        $this->assertSame(['test-adm-first', 'test-adm-second'], array_column(array_column($list, 'page'), 'slug'));
    }

    /**
     * 상한에 닿은 자리, 같은 페이지 중복, 등록되지 않은 자리에는 올릴 수 없다.
     *
     * @scenario case=store_rejects_limit_duplicate_and_unregistered_position
     *
     * @effects store_rejects_over_limit, store_rejects_duplicate, store_rejects_unregistered_position
     *
     * @return void 반환값 없음
     */
    public function test_store_rejects_limit_duplicate_and_unregistered_position(): void
    {
        $pages = [];
        foreach (range(1, 5) as $i) {
            $pages[$i] = $this->publishedPage(['slug' => 'test-adm-limit-'.$i]);
            $this->actingAs($this->admin)->postJson(self::URL, ['page_id' => $pages[$i]->id, 'position' => 'home_content_top'])->assertStatus(201);
        }
        $sixth = $this->publishedPage(['slug' => 'test-adm-limit-6']);

        $this->actingAs($this->admin)->postJson(self::URL, ['page_id' => $sixth->id, 'position' => 'home_content_top'])
            ->assertStatus(422)->assertJsonValidationErrors(['position']);
        $this->actingAs($this->admin)->postJson(self::URL, ['page_id' => $pages[1]->id, 'position' => 'home_content_top'])
            ->assertStatus(422)->assertJsonValidationErrors(['position']);
        $this->actingAs($this->admin)->postJson(self::URL, ['page_id' => $sixth->id, 'position' => 'no_such_slot'])
            ->assertStatus(422)->assertJsonValidationErrors(['position']);
        $this->actingAs($this->admin)->postJson(self::URL, ['page_id' => 99999999, 'position' => 'home_content_bottom'])
            ->assertStatus(422)->assertJsonValidationErrors(['page_id']);

        // 같은 페이지를 다른 자리에는 올릴 수 있다
        $this->actingAs($this->admin)->postJson(self::URL, ['page_id' => $pages[1]->id, 'position' => 'home_content_bottom'])->assertStatus(201);
        $this->assertSame(5, PagePlacement::where('position', 'home_content_top')->count());
    }

    /**
     * 자리 정의가 상한을 주면 그 값을 따른다.
     *
     * @scenario case=store_follows_the_limit_of_the_position_definition
     *
     * @effects store_follows_definition_limit
     *
     * @return void 반환값 없음
     */
    public function test_store_follows_the_limit_of_the_position_definition(): void
    {
        $this->registerPlacementPosition(['key' => 'acme_single', 'label' => 'acme.single', 'limit' => 1]);
        $first = $this->publishedPage(['slug' => 'test-adm-single-a']);
        $second = $this->publishedPage(['slug' => 'test-adm-single-b']);

        $this->actingAs($this->admin)->postJson(self::URL, ['page_id' => $first->id, 'position' => 'acme_single'])->assertStatus(201);
        $this->actingAs($this->admin)->postJson(self::URL, ['page_id' => $second->id, 'position' => 'acme_single'])
            ->assertStatus(422)->assertJsonValidationErrors(['position']);
    }

    /**
     * 표시 설정을 고치고, 범위를 벗어난 높이와 모르는 빈 번역 처리 값은 거부한다.
     *
     * @scenario case=update_changes_display_options
     *
     * @effects update_changes_options, update_rejects_invalid_options
     *
     * @return void 반환값 없음
     */
    public function test_update_changes_display_options(): void
    {
        $placement = $this->place($this->publishedPage(['slug' => 'test-adm-update']));

        $this->actingAs($this->admin)->putJson(self::URL.'/'.$placement->id, [
            'show_title' => true, 'show_more_link' => true, 'max_height' => 320, 'empty_locale' => 'fallback', 'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('data.show_title', true)
            ->assertJsonPath('data.show_more_link', true)
            ->assertJsonPath('data.max_height', 320)
            ->assertJsonPath('data.empty_locale', 'fallback')
            ->assertJsonPath('data.is_active', false);

        $this->actingAs($this->admin)->putJson(self::URL.'/'.$placement->id, ['max_height' => null])->assertOk()->assertJsonPath('data.max_height', null);
        $this->actingAs($this->admin)->putJson(self::URL.'/'.$placement->id, ['max_height' => 10])->assertStatus(422)->assertJsonValidationErrors(['max_height']);
        $this->actingAs($this->admin)->putJson(self::URL.'/'.$placement->id, ['max_height' => 99999])->assertStatus(422);
        $this->actingAs($this->admin)->putJson(self::URL.'/'.$placement->id, ['empty_locale' => 'whatever'])->assertStatus(422)->assertJsonValidationErrors(['empty_locale']);
        $this->actingAs($this->admin)->putJson(self::URL.'/99999999', ['is_active' => true])->assertStatus(404);

        // 설정만 고쳤다 — 자리와 페이지, 순서는 그대로다
        $this->assertDatabaseHas('page_placements', ['id' => $placement->id, 'position' => 'home_content_top', 'page_id' => $placement->page_id, 'sort_order' => $placement->sort_order, 'show_title' => true]);
    }

    /**
     * 순서를 바꾸면 받은 순서대로 다시 매기고, 다른 자리의 항목이 섞이면 거부한다.
     *
     * @scenario case=reorder_applies_the_given_order
     *
     * @effects reorder_applies_given_order, reorder_rejects_foreign_items
     *
     * @return void 반환값 없음
     */
    public function test_reorder_applies_the_given_order(): void
    {
        $a = $this->place($this->publishedPage(['slug' => 'test-adm-order-a']));
        $b = $this->place($this->publishedPage(['slug' => 'test-adm-order-b']));
        $c = $this->place($this->publishedPage(['slug' => 'test-adm-order-c']));
        $other = $this->place($this->publishedPage(['slug' => 'test-adm-order-x']), 'home_content_bottom');

        $response = $this->actingAs($this->admin)->patchJson(self::URL.'/reorder', ['position' => 'home_content_top', 'ids' => [$c->id, $a->id, $b->id]]);

        $response->assertOk();
        $this->assertSame([$c->id, $a->id, $b->id], array_column($response->json('data.items'), 'id'));
        $this->assertSame([1, 2, 3], array_column($response->json('data.items'), 'sort_order'));
        $this->assertSame(1, $other->fresh()->sort_order);

        $this->actingAs($this->admin)->patchJson(self::URL.'/reorder', ['position' => 'home_content_top', 'ids' => [$a->id, $other->id]])
            ->assertStatus(422);
        $this->assertSame([$c->id, $a->id, $b->id], PagePlacement::where('position', 'home_content_top')->orderBy('sort_order')->pluck('id')->all());
    }

    /**
     * 일괄 변경은 고른 항목만 켜고, 끄고, 뺀다. 없는 항목이 섞이면 아무것도 바꾸지 않고 422 다.
     *
     * @scenario case=bulk_changes_only_the_selected_items
     *
     * @effects bulk_changes_only_selected, bulk_rejects_missing_id
     *
     * @return void 반환값 없음
     */
    public function test_bulk_changes_only_the_selected_items(): void
    {
        $a = $this->place($this->publishedPage(['slug' => 'test-adm-bulk-a']));
        $b = $this->place($this->publishedPage(['slug' => 'test-adm-bulk-b']));
        $untouched = $this->place($this->publishedPage(['slug' => 'test-adm-bulk-c']));
        $other = $this->place($this->publishedPage(['slug' => 'test-adm-bulk-x']), 'home_content_bottom');

        $this->actingAs($this->admin)->patchJson(self::URL, ['ids' => [$a->id, $b->id], 'action' => 'deactivate'])
            ->assertOk()->assertJsonPath('data.count', 2)->assertJsonPath('data.action', 'deactivate');
        $this->assertFalse($a->fresh()->is_active);
        $this->assertFalse($b->fresh()->is_active);
        $this->assertTrue($untouched->fresh()->is_active);
        $this->assertTrue($other->fresh()->is_active);

        $this->actingAs($this->admin)->patchJson(self::URL, ['ids' => [$a->id], 'action' => 'activate'])->assertOk()->assertJsonPath('data.count', 1);
        $this->assertTrue($a->fresh()->is_active);
        $this->assertFalse($b->fresh()->is_active);

        $this->actingAs($this->admin)->patchJson(self::URL, ['ids' => [$a->id, 99999999], 'action' => 'detach'])->assertStatus(422);
        $this->assertDatabaseHas('page_placements', ['id' => $a->id]);
        $this->actingAs($this->admin)->patchJson(self::URL, ['ids' => [$a->id], 'action' => 'explode'])->assertStatus(422);
        $this->actingAs($this->admin)->patchJson(self::URL, ['ids' => [], 'action' => 'detach'])->assertStatus(422);

        $this->actingAs($this->admin)->patchJson(self::URL, ['ids' => [$a->id, $b->id], 'action' => 'detach'])->assertOk()->assertJsonPath('data.count', 2);
        $this->assertDatabaseMissing('page_placements', ['id' => $a->id]);
        $this->assertDatabaseMissing('page_placements', ['id' => $b->id]);
        $this->assertDatabaseHas('page_placements', ['id' => $untouched->id]);
        $this->assertDatabaseHas('page_placements', ['id' => $other->id]);
    }

    /**
     * 등록되지 않은 자리의 남은 항목은 조회하고 뺄 수 있지만, 새로 올리거나 순서를 바꿀 수는 없다.
     *
     * @scenario case=unregistered_position_rows_can_only_be_viewed_and_detached
     *
     * @effects unregistered_rows_are_listed, unregistered_rows_can_be_detached, unregistered_position_cannot_be_reordered
     *
     * @return void 반환값 없음
     */
    public function test_unregistered_position_rows_can_only_be_viewed_and_detached(): void
    {
        $this->registerPlacementPosition(['key' => 'acme_event_content', 'label' => ['ko' => '이벤트 본문']]);
        $kept = $this->place($this->publishedPage(['slug' => 'test-adm-unreg-a']), 'acme_event_content');
        $removed = $this->place($this->publishedPage(['slug' => 'test-adm-unreg-b']), 'acme_event_content');
        $this->unregisterPlacementPositions();

        $positions = $this->actingAs($this->admin)->getJson(self::URL.'/positions')->assertOk()->json('data.positions');
        $unregistered = array_values(array_filter($positions, fn (array $position) => $position['registered'] === false));
        $this->assertCount(1, $unregistered);
        $this->assertEquals(['key' => 'acme_event_content', 'count' => 2, 'limit' => 0, 'in_template' => false], array_intersect_key($unregistered[0], array_flip(['key', 'count', 'limit', 'in_template'])));
        $this->assertSame('acme_event_content', end($positions)['key']);

        $list = $this->actingAs($this->admin)->getJson(self::URL.'?position=acme_event_content')->assertOk()->json('data.items');
        $this->assertSame([$kept->id, $removed->id], array_column($list, 'id'));

        $this->actingAs($this->admin)->postJson(self::URL, ['page_id' => $this->publishedPage(['slug' => 'test-adm-unreg-c'])->id, 'position' => 'acme_event_content'])
            ->assertStatus(422)->assertJsonValidationErrors(['position']);
        $this->actingAs($this->admin)->patchJson(self::URL.'/reorder', ['position' => 'acme_event_content', 'ids' => [$removed->id, $kept->id]])
            ->assertStatus(422)->assertJsonValidationErrors(['position']);

        $this->actingAs($this->admin)->deleteJson(self::URL.'/'.$removed->id)->assertOk();
        $this->assertDatabaseMissing('page_placements', ['id' => $removed->id]);
        $this->assertDatabaseHas('page_placements', ['id' => $kept->id]);
        $this->actingAs($this->admin)->deleteJson(self::URL.'/'.$removed->id)->assertStatus(404);
    }

    /**
     * 확장이 자기 레이아웃 조각 안에 연 자리도 「사이트에 있는 자리」로 본다 — 조각이 꺼지면 다시 없는 자리다.
     *
     * 자리를 더한 확장이 템플릿 레이아웃이 아니라 자기 조각(예: 푸터 뒤에 붙는 조각)에 확장점을 열면, 사이트에는 항목이
     * 보이는데 관리 화면은 「항목을 올려도 사이트에 보이지 않습니다」를 띄웠다(실측에서 발견).
     *
     * @scenario case=positions_detect_slot_opened_by_layout_extension
     *
     * @effects positions_in_template_counts_layout_extension_slots
     *
     * @return void 반환값 없음
     */
    public function test_positions_detect_slot_opened_by_layout_extension(): void
    {
        $this->registerPlacementPosition(['key' => 'acme_event_content', 'label' => ['ko' => '이벤트 본문']]);
        $template = Template::query()->where('type', 'user')->where('status', 'active')->first()
            ?? Template::factory()->create(['type' => 'user', 'status' => 'active']);

        $inTemplate = fn (): bool => collect($this->actingAs($this->admin)->getJson(self::URL.'/positions')->assertOk()->json('data.positions'))
            ->firstWhere('key', 'acme_event_content')['in_template'];

        $this->assertFalse($inTemplate(), '어디에도 열리지 않은 자리는 없는 자리다');

        $fragment = LayoutExtension::factory()->create([
            'template_id' => $template->id,
            'extension_type' => LayoutExtensionType::ExtensionPoint,
            'target_name' => 'user_global_footer',
            'source_type' => LayoutSourceType::Plugin,
            'source_identifier' => 'acme-pagedemo',
            'content' => [
                'extension_point' => 'user_global_footer',
                'components' => [[
                    'id' => 'acme_event_wrap', 'type' => 'basic', 'name' => 'Div',
                    'children' => [['id' => 'acme_event_content_slot', 'type' => 'extension_point', 'name' => 'acme_event_content', 'default' => []]],
                ]],
            ],
            'is_active' => true,
        ]);

        $this->assertTrue($inTemplate(), '확장 조각 안에 연 자리는 사이트에 있는 자리다');

        $fragment->update(['is_active' => false]);
        $this->assertFalse($inTemplate(), '조각이 꺼지면 그 자리는 다시 없는 자리다');

        // overlay 형 조각은 노드를 `injections[].components` 에 둔다 — 그 안에 연 자리도 사이트에 있는 자리다
        LayoutExtension::factory()->create([
            'template_id' => $template->id,
            'extension_type' => LayoutExtensionType::Overlay,
            'target_name' => 'home',
            'source_type' => LayoutSourceType::Plugin,
            'source_identifier' => 'acme-pagedemo',
            'content' => [
                'target_layout' => 'home',
                'injections' => [[
                    'target_id' => 'home_top_row',
                    'position' => 'append_child',
                    'components' => [['id' => 'acme_overlay_slot', 'type' => 'extension_point', 'name' => 'acme_event_content', 'default' => []]],
                ]],
            ],
            'is_active' => true,
        ]);

        $this->assertTrue($inTemplate(), 'overlay 조각의 injections 안에 연 자리도 사이트에 있는 자리다');
    }

    /**
     * 배치 생성과 수정 값은 저장 직전 filter 훅을 거친다 — 확장이 값을 고칠 수 있다.
     *
     * @scenario case=create_and_update_data_pass_filter_hooks
     *
     * @effects placement_data_filter_hooks_applied
     *
     * @return void 반환값 없음
     */
    public function test_create_and_update_data_pass_filter_hooks(): void
    {
        $seen = [];
        HookManager::addFilter('sirsoft-page.placement.filter_create_data', function (array $data, $page) use (&$seen) {
            $seen[] = 'create:'.$page->slug;

            return [...$data, 'show_title' => true];
        });
        HookManager::addFilter('sirsoft-page.placement.filter_update_data', function (array $data, $placement) use (&$seen) {
            $seen[] = 'update:'.$placement->id;

            return [...$data, 'max_height' => 480];
        });

        try {
            $page = $this->publishedPage(['slug' => 'test-adm-filter']);
            $id = $this->actingAs($this->admin)->postJson(self::URL, ['page_id' => $page->id, 'position' => 'home_content_top'])
                ->assertStatus(201)->assertJsonPath('data.show_title', true)->json('data.id');

            $this->actingAs($this->admin)->putJson(self::URL.'/'.$id, ['show_more_link' => true])
                ->assertOk()->assertJsonPath('data.max_height', 480)->assertJsonPath('data.show_more_link', true);

            $this->assertSame(['create:test-adm-filter', 'update:'.$id], $seen);
        } finally {
            HookManager::clearFilter('sirsoft-page.placement.filter_create_data');
            HookManager::clearFilter('sirsoft-page.placement.filter_update_data');
        }
    }

    /**
     * 페이지를 지우면 그 페이지의 배치도 함께 지워진다.
     *
     * @scenario case=deleting_a_page_removes_its_placements
     *
     * @effects page_delete_removes_placements
     *
     * @return void 반환값 없음
     */
    public function test_deleting_a_page_removes_its_placements(): void
    {
        $page = $this->publishedPage(['slug' => 'test-adm-delete', 'created_by' => $this->admin->id]);
        $survivor = $this->place($this->publishedPage(['slug' => 'test-adm-delete-other']));
        $this->place($page);
        $this->place($page, 'home_content_bottom');

        $this->actingAs($this->admin)->deleteJson('/api/modules/sirsoft-page/admin/pages/'.$page->id)->assertOk();

        $this->assertSame(0, PagePlacement::where('page_id', $page->id)->count());
        $this->assertDatabaseHas('page_placements', ['id' => $survivor->id]);
    }

    /**
     * 페이지 수정 화면의 일괄 저장은 보낸 자리에 올리거나 설정을 고치고, 보내지 않은 등록된 자리에서는 뺀다.
     *
     * @scenario case=sync_for_page_adds_updates_and_removes
     *
     * @effects sync_adds_updates_and_removes, sync_appends_new_position_to_end, sync_keeps_unregistered_rows, sync_limit_applies_to_new_only
     *
     * @return void 반환값 없음
     */
    public function test_sync_for_page_adds_updates_and_removes(): void
    {
        $this->registerPlacementPosition(['key' => 'acme_gone', 'label' => 'acme.gone']);
        $page = $this->publishedPage(['slug' => 'test-adm-sync']);
        $top = $this->place($page, 'home_content_top', ['sort_order' => 1]);
        $gone = $this->place($page, 'acme_gone');
        $this->unregisterPlacementPositions();
        foreach (range(1, 2) as $i) {
            $this->place($this->publishedPage(['slug' => 'test-adm-sync-b'.$i]), 'home_content_bottom');
        }
        $url = '/api/modules/sirsoft-page/admin/pages/'.$page->id.'/placements';

        // 위는 빼고(보내지 않음) 아래에 새로 올린다
        $response = $this->actingAs($this->admin)->putJson($url, ['placements' => [
            ['position' => 'home_content_bottom', 'show_title' => true, 'max_height' => 200],
        ]])->assertOk();

        $this->assertDatabaseMissing('page_placements', ['id' => $top->id]);
        $this->assertDatabaseHas('page_placements', ['id' => $gone->id]);
        $bottom = PagePlacement::where('page_id', $page->id)->where('position', 'home_content_bottom')->firstOrFail();
        $this->assertSame(3, $bottom->sort_order);
        $this->assertTrue($bottom->show_title);
        $this->assertSame(200, $bottom->max_height);
        $this->assertEqualsCanonicalizing(['home_content_bottom', 'acme_gone'], array_column($response->json('data.items'), 'position'));

        // 이미 올라간 자리는 설정만 고친다 — 순서는 그대로
        $this->actingAs($this->admin)->putJson($url, ['placements' => [
            ['position' => 'home_content_bottom', 'show_title' => false, 'max_height' => null, 'empty_locale' => 'fallback'],
        ]])->assertOk();
        $bottom->refresh();
        $this->assertFalse($bottom->show_title);
        $this->assertNull($bottom->max_height);
        $this->assertSame('fallback', $bottom->empty_locale->value);
        $this->assertSame(3, $bottom->sort_order);

        // 상한에 닿은 자리에 새로 올리는 것은 막되, 이미 올라간 자리는 통과한다
        foreach (range(1, 5) as $i) {
            $this->place($this->publishedPage(['slug' => 'test-adm-sync-t'.$i]), 'home_content_top');
        }
        $this->actingAs($this->admin)->putJson($url, ['placements' => [
            ['position' => 'home_content_bottom'],
            ['position' => 'home_content_top'],
        ]])->assertStatus(422)->assertJsonValidationErrors(['placements.1.position']);
        $this->actingAs($this->admin)->putJson($url, ['placements' => [['position' => 'no_such_slot']]])->assertStatus(422);
        $this->actingAs($this->admin)->putJson('/api/modules/sirsoft-page/admin/pages/99999999/placements', ['placements' => []])->assertStatus(404);

        // 그 페이지가 올라가 있는 항목 조회
        $this->actingAs($this->admin)->getJson(self::URL.'?page_id='.$page->id)->assertOk()
            ->assertJsonPath('data.page_id', $page->id)
            ->assertJsonCount(2, 'data.items');
    }
}
