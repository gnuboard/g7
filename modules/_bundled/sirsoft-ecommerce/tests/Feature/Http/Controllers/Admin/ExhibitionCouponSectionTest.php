<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Admin;

use Modules\Sirsoft\Ecommerce\Enums\CouponIssueMethod;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionCoupon;
use Modules\Sirsoft\Ecommerce\Services\CouponService;
use Modules\Sirsoft\Ecommerce\Tests\Feature\Coupon\AutoIssue\Concerns\CreatesAutoIssueCoupons;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 기획전 쿠폰 구역 — 다운로드 쿠폰만·순서·쿠폰 삭제 시 연결 정리
 *
 * @scenario-manifest tests/scenarios/exhibition-admin.yaml
 */
class ExhibitionCouponSectionTest extends ModuleTestCase
{
    use CreatesAutoIssueCoupons;

    /**
     * 다운로드 쿠폰은 순서대로 담기고, 다운로드가 아닌 쿠폰은 422, 쿠폰을 지우면 연결이 정리된다
     *
     * @scenario case=coupon_section
     *
     * @effects exhibition_coupon_section_saved
     *
     * @return void 반환값 없음
     */
    public function test_download_coupons_only_order_and_cleanup(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.exhibitions.create', 'sirsoft-ecommerce.exhibitions.read', 'sirsoft-ecommerce.promotion-coupon.delete']);
        $first = $this->makeDownloadCoupon();
        $second = $this->makeDownloadCoupon();
        $direct = $this->makeDownloadCoupon(['issue_method' => CouponIssueMethod::DIRECT]);

        $base = [
            'slug' => 'coupon-sec',
            'title' => ['ko' => '쿠폰 기획전'],
            'after_end' => 'show_ended',
            'tabs' => [],
        ];

        $this->actingAs($admin)->postJson('/api/modules/sirsoft-ecommerce/admin/exhibitions', $base + [
            'sections' => [['key' => 'c1', 'type' => 'coupons', 'coupon_ids' => [$direct->id]]],
        ])->assertStatus(422)->assertJsonValidationErrors('sections.0.coupon_ids.0');

        $res = $this->actingAs($admin)->postJson('/api/modules/sirsoft-ecommerce/admin/exhibitions', $base + [
            'sections' => [['key' => 'c1', 'type' => 'coupons', 'coupon_ids' => [$second->id, $first->id]]],
        ])->assertStatus(201);

        $sectionId = $res->json('data.sections.0.id');
        // 구역 쿠폰 줄이 혜택 종류를 실어 화면이 종류 색·아이콘으로 가른다
        $this->assertSame([$second->target_type->value, $first->target_type->value], $res->json('data.sections.0.coupons.*.target_type'));
        $this->assertSame([$second->id, $first->id], ExhibitionCoupon::query()->where('exhibition_section_id', $sectionId)->orderBy('sort_order')->pluck('coupon_id')->all());

        $this->actingAs($admin);
        app(CouponService::class)->deleteCoupon($second->id);
        $this->assertSame([$first->id], ExhibitionCoupon::query()->where('exhibition_section_id', $sectionId)->pluck('coupon_id')->all());
    }
}
