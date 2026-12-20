<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Upgrade;

use App\Extension\UpgradeContext;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use Modules\Sirsoft\Ecommerce\Upgrades\Upgrade_1_5_0;

/**
 * 1.5.0 업그레이드 — 기본 회원등급 「일반」 시드.
 *
 * 빈 표 → 「일반」 1개, 있으면 그대로, 두 번 돌려도 1개.
 *
 * 시나리오 매니페스트: `tests/scenarios/upgrade-1-5-0.yaml`
 */
class Upgrade150SeedGradeTest extends ModuleTestCase
{
    private const TABLE = 'ecommerce_member_grades';

    /**
     * 1.5.0 업그레이드 스텝을 실행합니다.
     *
     * @return void 반환값 없음
     */
    private function runUpgrade(): void
    {
        (new Upgrade_1_5_0)->run(new UpgradeContext('1.4.3', '1.5.0', '1.5.0', 'extension-upgrade'));
    }

    /**
     * 빈 표에 「일반」(가입 등급, rank 1) 1개를 넣고, 두 번 돌려도 1개다.
     *
     * @scenario step=seed_grade
     *
     * @effects seed_basic_grade_into_empty_table, seed_grade_idempotent
     *
     * @return void 반환값 없음
     */
    public function test_seeds_basic_grade_once_into_empty_table(): void
    {
        DB::table(self::TABLE)->delete();

        $this->runUpgrade();
        $this->runUpgrade();

        $rows = DB::table(self::TABLE)->get();
        $this->assertCount(1, $rows, '두 번 돌려도 1개');
        $grade = $rows->first();
        $this->assertSame('일반', json_decode($grade->name, true)['ko'] ?? null);
        $this->assertSame(1, (int) $grade->rank);
        $this->assertTrue((bool) $grade->is_signup_default);
        $this->assertFalse((bool) $grade->is_invite_only);
    }

    /**
     * 등급이 이미 있으면 그대로 둔다(추가·수정 없음).
     *
     * @scenario step=seed_grade
     *
     * @effects seed_grade_keeps_existing
     *
     * @return void 반환값 없음
     */
    public function test_keeps_existing_grades(): void
    {
        DB::table(self::TABLE)->delete();
        DB::table(self::TABLE)->insert([
            'name' => json_encode(['ko' => '브론즈', 'en' => 'Bronze'], JSON_UNESCAPED_UNICODE),
            'rank' => 3,
            'is_signup_default' => true,
            'is_invite_only' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $before = DB::table(self::TABLE)->get()->map(fn ($r) => (array) $r)->all();

        $this->runUpgrade();

        $this->assertSame($before, DB::table(self::TABLE)->get()->map(fn ($r) => (array) $r)->all());
    }
}
