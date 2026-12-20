<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\MemberGrade;

use App\Models\User;
use Modules\Sirsoft\Ecommerce\Exports\ExportTypeRegistry;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 회원 등급 현황 내보내기 — 등급 행이 없는 회원은 가입 등급으로 낸다.
 */
class MemberGradeExportTest extends ModuleTestCase
{
    /**
     * 등급 현황 내보내기에서 등급 행이 없는 회원은 가입 등급으로, 등급 회원은 등급명·고정 여부·구매 실적과 함께 나오고 등급 필터 건수가 맞는지 확인한다.
     *
     * @scenario case=rows_include_rowless_members_as_signup_grade
     *
     * @effects rows_include_rowless_members_as_signup_grade
     *
     * @return void 반환값 없음
     */
    public function test_rows_include_rowless_members_as_signup_grade(): void
    {
        $signup = MemberGrade::query()->where('is_signup_default', true)->first()
            ?? MemberGrade::create(['name' => ['ko' => '일반'], 'rank' => (int) MemberGrade::max('rank') + 1, 'is_signup_default' => true]);
        $gold = MemberGrade::create(['name' => ['ko' => '골드'], 'rank' => (int) MemberGrade::max('rank') + 1]);
        $plain = User::factory()->create(['name' => '무등급']);
        $member = User::factory()->create(['name' => '골드회원']);
        UserGrade::create(['user_id' => $member->id, 'grade_id' => $gold->id, 'assigned_at' => now(), 'locked' => true,
            'metrics' => ['purchase_amount' => 120000, 'order_count' => 3, 'last_confirmed_at' => '2026-12-01 10:00:00']]);

        $type = app(ExportTypeRegistry::class)->find('member_grades');
        $this->assertNotNull($type);
        $fields = $type->fields('member');
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grade-assignments.read']);

        $rows = [];
        foreach ($type->rows($type->query([], [$plain->id, $member->id], $admin, null), 'member') as [$row]) {
            $rows[$row->id] = [
                'grade' => $fields['member_grade.grade_name']->resolver->__invoke($row),
                'locked' => $fields['member_grade.locked']->resolver->__invoke($row),
                'amount' => $fields['member_grade.purchase_amount']->resolver->__invoke($row),
            ];
        }

        $this->assertCount(2, $rows);
        $this->assertSame($signup->getLocalizedName(), $rows[$plain->id]['grade']);
        $this->assertSame('골드', $rows[$member->id]['grade']);
        $this->assertTrue((bool) $rows[$member->id]['locked']);
        $this->assertEquals(120000, $rows[$member->id]['amount']);
        $this->assertSame(1, $type->countRows($type->query(['grade_id' => $gold->id], null, $admin, null), 'member'));
    }

    /**
     * 등급 현황 내보내기 권한: 내보내기 권한만 있거나 등급 수정 권한(member-grades.read)만 더해서는 카탈로그가 403 이고,
     * 등급 배정 조회 권한(member-grade-assignments.read)이 있어야 200 이다.
     *
     * @scenario case=member_grade_export_requires_assignment_read
     *
     * @effects member_grade_export_requires_assignment_read
     *
     * @return void 반환값 없음
     */
    public function test_export_requires_member_grade_assignment_read_permission(): void
    {
        $base = '/api/modules/sirsoft-ecommerce/admin/exports';
        $exportOnly = $this->createAdminUser(['sirsoft-ecommerce.exports.create', 'sirsoft-ecommerce.exports.read']);
        $gradeEditor = $this->createAdminUser(['sirsoft-ecommerce.exports.create', 'sirsoft-ecommerce.exports.read', 'sirsoft-ecommerce.member-grades.read']);
        $assignReader = $this->createAdminUser(['sirsoft-ecommerce.exports.create', 'sirsoft-ecommerce.exports.read', 'sirsoft-ecommerce.member-grade-assignments.read']);

        $this->actingAs($exportOnly)->getJson($base.'/catalog?type=member_grades')->assertForbidden();
        $this->actingAs($gradeEditor)->getJson($base.'/catalog?type=member_grades')->assertForbidden();
        $this->actingAs($assignReader)->getJson($base.'/catalog?type=member_grades')->assertOk();
    }
}
