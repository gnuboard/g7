<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\PersonalPayment;

use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Modules\Sirsoft\Ecommerce\Enums\ExportStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Exports\Formats\CsvExportWriter;
use Modules\Sirsoft\Ecommerce\Jobs\GenerateExportJob;
use Modules\Sirsoft\Ecommerce\Models\Export;
use Modules\Sirsoft\Ecommerce\Services\ExportService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsPersonalPayments;
use Modules\Sirsoft\Ecommerce\Tests\ExportTestCase;

/**
 * 개인결제 목록에서 내보내기(D6) — 목록 필터·선택 id 를 실은 요청이 만든 CSV 행이 그 범위다
 *
 * 큐는 가짜로 두고 파일 생성은 서비스의 `generate()` 를 직접 불러 CSV 를 내려받아 센다.
 *
 * 시나리오 매니페스트: `tests/scenarios/admin-personal-payment.yaml`
 */
class PersonalPaymentExportFromListTest extends ExportTestCase
{
    use BuildsPersonalPayments;

    private User $admin;

    /**
     * 설정·큐 가짜·내보내기 전 권한 + 개인결제 조회 권한 관리자를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake([GenerateExportJob::class]);
        $this->setUpPersonalPaymentSettings();
        $this->admin = $this->createAdminUser([
            'sirsoft-ecommerce.exports.create', 'sirsoft-ecommerce.exports.read', 'sirsoft-ecommerce.exports.download',
            'sirsoft-ecommerce.personal-payments.read',
        ]);
    }

    /**
     * 내보내기를 요청·생성하고 CSV 의 번호 열을 돌려줍니다.
     *
     * @param  array<string, mixed>  $overrides  본문 덮어쓰기
     * @return array<int, string> 데이터 행의 개인결제 번호
     */
    private function exportedNumbers(array $overrides): array
    {
        $body = array_merge([
            'type' => 'personal_payments',
            'format' => 'csv',
            'column_mode' => 'custom',
            'fields' => ['pp.payment_number'],
            'row_unit' => 'personal_payment',
            'locale_mode' => 'locale',
            'include_totals' => false,
        ], $overrides);
        // 기준 시각(cutoff)보다 앞서 만든 행만 들어간다 — 같은 초에 만든 픽스처가 빠지지 않게 시계를 1초 민다
        $this->travel(1)->seconds();
        $id = (int) $this->actingAs($this->admin)->postJson($this->exportsUrl(), $body, ['Idempotency-Key' => 'pp-'.uniqid()])->assertStatus(202)->json('data.id');
        app(ExportService::class)->generate($id);
        $export = Export::findOrFail($id);
        $this->assertSame(ExportStatusEnum::COMPLETED, $export->status);

        $content = $this->actingAs($this->admin)->get($this->exportsUrl("/{$id}/download"))->assertOk()->streamedContent();
        $this->assertStringStartsWith(CsvExportWriter::BOM, $content);
        $lines = array_values(array_filter(explode("\r\n", substr($content, strlen(CsvExportWriter::BOM))), fn ($l) => $l !== ''));
        array_shift($lines); // 머리줄

        $numbers = array_map(fn (string $line) => str_getcsv($line, ',', '"', '')[0], $lines);
        $this->assertSame(count($numbers), (int) $export->processed_rows);

        return $numbers;
    }

    /**
     * 목록 필터(상태·검색)를 실은 「현재 검색조건」 내보내기 → CSV 행이 그 필터 결과와 같다 (D6)
     *
     * @scenario export=from_list_filter
     *
     * @effects personal_payment_export_rows_follow_list_scope
     *
     * @return void 반환값 없음
     */
    public function test_filter_scope_rows_match_list(): void
    {
        [$a] = $this->makePersonalPayment(['title' => '[pp930] 제주 배송비']);
        [$b] = $this->makePersonalPayment(['title' => '[pp930] 제주 반품비']);
        [$c] = $this->makePersonalPayment(['title' => '[pp930] 각인 비용']);
        [$d] = $this->makePersonalPayment(['title' => '[pp930] 제주 취소건']);
        $d->forceFill(['status' => PersonalPaymentStatusEnum::CANCELLED])->save();
        $filters = ['status' => ['pending'], 'search_field' => 'title', 'search_keyword' => '제주'];

        $listed = array_column($this->actingAs($this->createAdminUser(['sirsoft-ecommerce.personal-payments.read']))
            ->getJson('/api/modules/sirsoft-ecommerce/admin/personal-payments?'.http_build_query($filters))->assertOk()->json('data.data'), 'payment_number');
        $this->app['auth']->forgetGuards();

        $exported = $this->exportedNumbers(['scope' => 'filter', 'filters' => $filters]);

        $this->assertEqualsCanonicalizing([$a->payment_number, $b->payment_number], $exported);
        $this->assertEqualsCanonicalizing($listed, $exported, '파일 행 = 목록 행');
        $this->assertNotContains($c->payment_number, $exported);
        $this->assertNotContains($d->payment_number, $exported);
    }

    /**
     * 선택 id 를 실은 「선택한 행」 내보내기 → CSV 행이 고른 건뿐이다(함께 실린 목록 필터보다 선택이 우선) (D6)
     *
     * @scenario export=from_list_selected
     *
     * @effects personal_payment_export_rows_follow_list_scope
     *
     * @return void 반환값 없음
     */
    public function test_selected_scope_rows_match_selection(): void
    {
        [$a] = $this->makePersonalPayment(['title' => '[pp930] A']);
        [$b] = $this->makePersonalPayment(['title' => '[pp930] B']);
        [$c] = $this->makePersonalPayment(['title' => '[pp930] C']);
        $c->forceFill(['status' => PersonalPaymentStatusEnum::CANCELLED])->save();

        $exported = $this->exportedNumbers(['scope' => 'selected', 'selected_ids' => [$a->id, $c->id], 'filters' => ['status' => ['pending']]]);

        $this->assertEqualsCanonicalizing([$a->payment_number, $c->payment_number], $exported);
        $this->assertNotContains($b->payment_number, $exported);
    }
}
