<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Seo;

use Modules\Sirsoft\Ecommerce\Module;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 전화 문의 상품의 검색엔진용 자료에는 가격이 없고 별점은 있다
 */
class PhoneInquirySeoTest extends ModuleTestCase
{
    /**
     * 가격이 빠진 상세 응답이면 OG 가격 태그와 JSON-LD offers 가 나오지 않는다. 일반 상품은 그대로다.
     *
     * @scenario case=seo
     *
     * @effects phone_inquiry_seo_has_no_price, phone_inquiry_seo_keeps_rating
     *
     * @return void 반환값 없음
     */
    public function test_no_price_in_og_and_structured_data(): void
    {
        $module = new Module;
        $context = fn (?int $price): array => [
            'product' => ['data' => ['name' => '맞춤 간판', 'selling_price' => $price, 'sales_status' => 'on_sale', 'is_phone_inquiry' => $price === null]],
            'reviews' => ['data' => ['rating_stats' => ['avg' => 4.5], 'reviews' => ['meta' => ['total' => 2]]]],
        ];

        $og = fn (?int $price): array => array_column($module->seoOgDefaults('product', $context($price))['extra'] ?? [], 'property');
        $this->assertNotContains('product:price:amount', $og(null));
        $this->assertContains('product:price:amount', $og(5000));

        $phone = $module->seoStructuredData('product', $context(null));
        $this->assertArrayNotHasKey('offers', $phone);
        $this->assertSame('4.5', (string) $phone['aggregateRating']['ratingValue']);
        $this->assertArrayHasKey('offers', $module->seoStructuredData('product', $context(5000)));
    }

    /**
     * 구조화 데이터의 설명은 기본설명이고, 기본설명이 비어 있으면(빈 값·빈 배열·언어 값만 빈 경우) 상세설명이다.
     *
     * @scenario case=seo
     *
     * @effects structured_data_description_falls_back_to_detail
     *
     * @return void 반환값 없음
     */
    public function test_structured_data_description_falls_back(): void
    {
        $describe = fn (mixed $short): ?string => (new Module)->seoStructuredData('product', ['product' => ['data' => [
            'name' => '간판', 'short_description' => $short, 'description' => ['ko' => '상세설명 글'],
        ]]])['description'] ?? null;

        $this->assertSame('기본설명 글', $describe(['ko' => '기본설명 글']));
        foreach ([null, '', [], ['ko' => null], ['ko' => '']] as $empty) {
            $this->assertSame('상세설명 글', $describe($empty), json_encode($empty));
        }
    }
}
