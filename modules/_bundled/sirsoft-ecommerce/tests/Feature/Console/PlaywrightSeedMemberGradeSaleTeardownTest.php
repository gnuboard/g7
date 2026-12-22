<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Modules\Sirsoft\Ecommerce\Models\Exhibition;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionDiscount;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 회원등급·판매가 할인 실측 시드의 정리(--teardown)가 시드 등급을 운영 삭제와 같은 경로로 지우는지 확인한다.
 *
 * 종전 정리는 등급 모델을 바로 지워, 시드 밖의 기획전 할인율 표에 그 등급 줄이 끊긴 채 남았다 — 그 기획전은 화면에
 * 보이지 않는 줄 때문에 저장이 늘 422 였다(#1008 관문 실측, 개발 서버 기획전 12).
 */
class PlaywrightSeedMemberGradeSaleTeardownTest extends ModuleTestCase
{
    /**
     * 시드 명령 가드(G7_PLAYWRIGHT_BYPASS)를 연다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $_SERVER['G7_PLAYWRIGHT_BYPASS'] = '1';
        $_ENV['G7_PLAYWRIGHT_BYPASS'] = '1';
        putenv('G7_PLAYWRIGHT_BYPASS=1');
    }

    /**
     * 가드 환경 변수를 되돌린다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        unset($_SERVER['G7_PLAYWRIGHT_BYPASS'], $_ENV['G7_PLAYWRIGHT_BYPASS']);
        putenv('G7_PLAYWRIGHT_BYPASS');

        parent::tearDown();
    }

    /**
     * 정리가 시드 등급을 지우면서 시드 밖 기획전 할인율 표의 그 등급 줄도 걷어 내고, 다른 등급 줄은 남기는지 확인한다.
     *
     * @scenario case=seed_member_grade_sale_teardown_removes_grade_rates
     *
     * @effects seed_teardown_uses_grade_delete_service
     *
     * @return void 반환값 없음
     */
    public function test_teardown_removes_seed_grade_rates_from_other_exhibitions(): void
    {
        MemberGrade::query()->where('is_signup_default', true)->exists()
            || MemberGrade::create(['name' => ['ko' => '일반'], 'rank' => 1, 'is_signup_default' => true]);
        $seedGrade = MemberGrade::create(['name' => ['ko' => 'E2E-1008 골드'], 'rank' => (int) MemberGrade::max('rank') + 1]);
        $keptGrade = MemberGrade::create(['name' => ['ko' => '실버'], 'rank' => (int) MemberGrade::max('rank') + 1]);

        $exhibition = Exhibition::factory()->create(['title' => ['ko' => '다른 세션 기획전']]);
        $discount = ExhibitionDiscount::create([
            'exhibition_id' => $exhibition->id,
            'is_active' => true,
            'rates' => [
                ['grade_id' => null, 'discount_type' => 'rate', 'rate' => 5],
                ['grade_id' => $seedGrade->id, 'discount_type' => 'rate', 'rate' => 10],
                ['grade_id' => $keptGrade->id, 'discount_type' => 'rate', 'rate' => 7],
            ],
            'period_mode' => 'follow',
        ]);

        $this->assertSame(0, Artisan::call('playwright:seed-member-grade-sale', ['--teardown' => true]), Artisan::output());

        $this->assertNull(MemberGrade::find($seedGrade->id), '시드 등급은 지워진다');
        $this->assertNotNull(MemberGrade::find($keptGrade->id), '시드 밖 등급은 남는다');
        $gradeIds = array_map(fn (array $rate) => $rate['grade_id'] ?? null, (array) $discount->fresh()->rates);
        $this->assertNotContains($seedGrade->id, $gradeIds, '시드 등급 할인율 줄이 끊긴 채 남지 않는다');
        $this->assertSame([null, $keptGrade->id], $gradeIds, '기본 줄과 다른 등급 줄은 남는다');
    }
}
