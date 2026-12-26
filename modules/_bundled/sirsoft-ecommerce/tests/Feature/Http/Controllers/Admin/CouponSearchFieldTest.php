<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Admin;

use App\Models\User;
use Modules\Sirsoft\Ecommerce\Enums\CouponDiscountType;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueStatus;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 쿠폰 목록 검색 컬럼 한정 (A18①)
 *
 * search_field=name → name 단일컬럼, description → description 단일컬럼,
 * all → name+description, created_by → creator. 선택 필드가 무시되지 않는지 검증.
 */
class CouponSearchFieldTest extends ModuleTestCase
{
    protected User $adminUser;

    /**
     * 시험 준비를 한다.
     *
     * @return void 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('ko');

        $this->adminUser = $this->createAdminUser([
            'sirsoft-ecommerce.promotion-coupon.read',
        ]);
    }

    /**
     * 시험 쿠폰을 만든다.
     *
     * @param  array  $attributes  바꿀 값
     * @return Coupon 만든 값
     */
    private function createCoupon(array $attributes = []): Coupon
    {
        return Coupon::create(array_merge([
            'name' => ['ko' => '테스트 쿠폰', 'en' => 'Test Coupon'],
            'description' => ['ko' => '설명입니다', 'en' => 'Description'],
            'discount_type' => CouponDiscountType::FIXED->value,
            'discount_value' => 1000,
            'min_order_amount' => 0,
            'issue_status' => CouponIssueStatus::ISSUING->value,
            'target_type' => CouponTargetType::PRODUCT_AMOUNT->value,
            'target_scope' => CouponTargetScope::ALL->value,
            'created_by' => $this->adminUser->id,
        ], $attributes));
    }

    /**
     * 쿠폰 목록을 검색한다.
     *
     * @param  string  $field  검색할 칸
     * @param  string  $keyword  검색어
     * @return array 응답 data 배열
     */
    private function search(string $field, string $keyword): array
    {
        $response = $this->actingAs($this->adminUser)
            ->getJson('/api/modules/sirsoft-ecommerce/admin/promotion-coupons?'.http_build_query([
                'search_field' => $field,
                'search_keyword' => $keyword,
            ]));

        $response->assertOk();

        return $response->json('data.data') ?? [];
    }

    /**
     * 응답에서 쿠폰 번호만 뽑는다.
     *
     * @param  array  $data  요청 본문
     * @return array 배열
     */
    private function idsOf(array $data): array
    {
        return array_map(fn ($row) => $row['id'], $data);
    }

    /**
     * 1 all: name 단일컬럼 검색에서 제외되는 등록자 키워드도 all 에서는 매칭(union 폭 보존)
     *
     * name/description FULLTEXT 매칭은 MySQL 토큰화(min token size/한글) 특성상 단위 테스트
     * 환경에서 단어 단위로만 검증 가능하므로, all 분기의 핵심인 "creator union 포함"을 검증한다.
     * name/description 컬럼 한정(A18① 결함)은 2/#3 (LIKE) 가 직접 입증한다.
     *
     * @return void 없음
     */
    public function test_all_includes_creator_union(): void
    {
        $creator = User::factory()->create(['name' => 'AllUnionCreatorMP10']);
        $coupon = $this->createCoupon([
            'name' => ['ko' => '유니온쿠폰', 'en' => 'UnionCoupon'],
            'created_by' => $creator->id,
        ]);

        // all 은 creator 까지 union → 등록자 키워드로 매칭
        $this->assertContains($coupon->id, $this->idsOf($this->search('all', 'AllUnionCreatorMP10')));
        // name 단일컬럼 검색에서는 등록자 키워드로 매칭되지 않음 (컬럼 한정 입증)
        $this->assertNotContains($coupon->id, $this->idsOf($this->search('name', 'AllUnionCreatorMP10')));
    }

    /**
     * 붙임표처럼 낱말을 나누는 글자가 든 검색어는 전체 검색에서도 그 글자 그대로 좁힌다.
     *
     * 전문 검색은 붙임표에서 낱말을 나눠 하나만 맞아도 싣는다. 그 결과로 「전체 선택 → 일괄 변경」을 하면
     * 찾지 않은 쿠폰까지 바뀐다.
     *
     * @scenario search_field=all, keyword=punctuated
     *
     * @effects all_search_keeps_punctuated_keyword_literal
     *
     * @return void 없음
     */
    public function test_all_search_treats_hyphenated_keyword_literally(): void
    {
        $target = $this->createCoupon(['name' => ['ko' => '봄맞이-세일-01 쿠폰', 'en' => 'spring-sale-01']]);
        $sibling = $this->createCoupon(['name' => ['ko' => '봄맞이-세일-02 쿠폰', 'en' => 'spring-sale-02']]);
        $described = $this->createCoupon(['description' => ['ko' => '봄맞이-세일-01 과 함께', 'en' => 'with']]);

        $this->assertEqualsCanonicalizing([$target->id, $described->id], $this->idsOf($this->search('all', '봄맞이-세일-01')));
        $this->assertEqualsCanonicalizing([$target->id], $this->idsOf($this->search('all', 'spring-sale-01')));
        $this->assertEqualsCanonicalizing([$target->id, $described->id], $this->idsOf($this->search('all', '쿠폰 봄맞이-세일-01')));
        $this->assertNotContains($sibling->id, $this->idsOf($this->search('all', '봄맞이_세일-01')));
        $this->assertSame([], $this->idsOf($this->search('all', '봄맞이_세일-01')));
    }

    /**
     * 2 name: 이름 단어 매칭, 설명에만 있는 단어는 0건 (핵심)
     *
     * @return void 없음
     */
    public function test_name_field_excludes_description_match(): void
    {
        $coupon = $this->createCoupon([
            'name' => ['ko' => '여름쿠폰바겐', 'en' => 'SummerBargain'],
            'description' => ['ko' => '가을세일설명', 'en' => 'AutumnSale'],
        ]);

        $this->assertContains($coupon->id, $this->idsOf($this->search('name', '여름쿠폰바겐')));
        $this->assertNotContains($coupon->id, $this->idsOf($this->search('name', '가을세일설명')));
    }

    /**
     * 3 description: 설명 단어 매칭, 이름에만 있는 단어는 0건 (핵심)
     *
     * @return void 없음
     */
    public function test_description_field_excludes_name_match(): void
    {
        $coupon = $this->createCoupon([
            'name' => ['ko' => '겨울쿠폰특가', 'en' => 'WinterDeal'],
            'description' => ['ko' => '봄세일설명', 'en' => 'SpringSale'],
        ]);

        $this->assertContains($coupon->id, $this->idsOf($this->search('description', '봄세일설명')));
        $this->assertNotContains($coupon->id, $this->idsOf($this->search('description', '겨울쿠폰특가')));
    }

    /**
     * 4 created_by: creator 매칭 (name/description 무관)
     *
     * @return void 없음
     */
    public function test_created_by_matches_creator(): void
    {
        $creator = User::factory()->create(['name' => 'UniqueCreatorMP10']);
        $coupon = $this->createCoupon([
            'name' => ['ko' => '무관쿠폰', 'en' => 'Irrelevant'],
            'created_by' => $creator->id,
        ]);

        $this->assertContains($coupon->id, $this->idsOf($this->search('created_by', 'UniqueCreatorMP10')));
    }
}
