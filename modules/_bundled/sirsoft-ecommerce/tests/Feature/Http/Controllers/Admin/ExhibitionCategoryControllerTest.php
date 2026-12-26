<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Admin;

use Modules\Sirsoft\Ecommerce\Models\Exhibition;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionCategory;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 관리자 기획전 분류 API — [분류 관리] 창
 *
 * @scenario-manifest tests/scenarios/exhibition-admin.yaml
 */
class ExhibitionCategoryControllerTest extends ModuleTestCase
{
    /** 분류 API */
    private const BASE = '/api/modules/sirsoft-ecommerce/admin/exhibition-categories';

    /**
     * 추가·이름 수정·사용 끔·순서 저장·삭제(기획전은 분류 없음으로)
     *
     * @scenario case=categories
     *
     * @effects exhibition_categories_managed
     *
     * @return void 반환값 없음
     */
    public function test_add_rename_toggle_reorder_and_delete(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.exhibitions.read', 'sirsoft-ecommerce.exhibitions.update']);

        $a = $this->actingAs($admin)->postJson(self::BASE, ['name' => ['ko' => '세일', 'en' => 'Sale']])->assertStatus(201)->json('data');
        $b = $this->actingAs($admin)->postJson(self::BASE, ['name' => ['ko' => '시즌']])->assertStatus(201)->json('data');
        $this->assertSame([0, 1], [$a['sort_order'], $b['sort_order']]);

        $this->actingAs($admin)->putJson(self::BASE.'/'.$a['id'], ['name' => ['ko' => '빅세일'], 'is_active' => false])->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->actingAs($admin)->putJson(self::BASE.'/order', ['ids' => [$b['id'], $a['id']]])->assertOk();
        $this->assertSame([$b['id'], $a['id']], array_column($this->actingAs($admin)->getJson(self::BASE)->json('data'), 'id'));

        $exhibition = Exhibition::factory()->create(['exhibition_category_id' => $a['id']]);
        $this->actingAs($admin)->deleteJson(self::BASE.'/'.$a['id'])->assertOk();
        $this->assertNull($exhibition->fresh()->exhibition_category_id);
        $this->assertFalse(ExhibitionCategory::query()->whereKey($a['id'])->exists());

        $this->actingAs($admin)->postJson(self::BASE, ['name' => ['en' => 'no default locale']])->assertStatus(422);
    }

    /**
     * 수정 권한이 없으면 추가 403, 조회 권한이 없으면 목록 403
     *
     * @scenario case=categories_permission
     *
     * @effects exhibition_categories_managed
     *
     * @return void 반환값 없음
     */
    public function test_permissions(): void
    {
        $reader = $this->createAdminUser(['sirsoft-ecommerce.exhibitions.read']);
        $this->actingAs($reader)->getJson(self::BASE)->assertOk();
        $this->actingAs($reader)->postJson(self::BASE, ['name' => ['ko' => 'x']])->assertForbidden();
        $this->actingAs($this->createAdminUser([]))->getJson(self::BASE)->assertForbidden();
    }
}
