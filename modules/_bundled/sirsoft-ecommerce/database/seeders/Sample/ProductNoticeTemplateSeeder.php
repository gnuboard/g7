<?php

namespace Modules\Sirsoft\Ecommerce\Database\Seeders\Sample;

use Illuminate\Database\Seeder;
use Modules\Sirsoft\Ecommerce\Models\ProductNoticeTemplate;

/**
 * 상품정보제공고시 시험용 템플릿 시더
 *
 * 법정 품목군은 설치 시더(`Database\Seeders\ProductNoticeTemplateSeeder`)가 넣는다. 이 시더는 목록의 쪽 나눔·검색을
 * 볼 수 있게 시험용 템플릿만 만들고, 다시 돌 때도 자기가 만든 행(category 가 `test-` 로 시작)만 지운다 — 운영자가 만든
 * 템플릿과 기본 품목군은 건드리지 않는다.
 */
class ProductNoticeTemplateSeeder extends Seeder
{
    /** 시험용 템플릿 수 */
    private const COUNT = 38;

    /** 시험용 행의 category 접두 */
    private const CATEGORY_PREFIX = 'test-';

    /**
     * 시험용 템플릿을 지우고 다시 만듭니다.
     *
     * @return void 반환값 없음
     */
    public function run(): void
    {
        $this->command->info(__('sirsoft-ecommerce::messages.seeders.product_notice_template.start'));

        $deleted = ProductNoticeTemplate::query()->where('category', 'like', self::CATEGORY_PREFIX.'%')->delete();
        if ($deleted > 0) {
            $this->command->warn(__('sirsoft-ecommerce::messages.seeders.product_notice_template.purged', ['count' => $deleted]));
        }

        $sortBase = (int) ProductNoticeTemplate::query()->max('sort_order');
        $fields = array_map(fn (int $number): array => [
            'name' => ['ko' => "항목{$number}", 'en' => "Field {$number}"],
            'content' => ['ko' => '상세페이지 참조', 'en' => 'See product page'],
        ], [1, 2, 3]);

        for ($i = 1; $i <= self::COUNT; $i++) {
            ProductNoticeTemplate::create([
                'name' => ['ko' => "테스트{$i}", 'en' => "Test{$i}"],
                'category' => self::CATEGORY_PREFIX.$i,
                'fields' => $fields,
                'is_active' => true,
                'sort_order' => $sortBase + $i,
            ]);

            $this->command->line('  - '.__('sirsoft-ecommerce::messages.seeders.product_notice_template.created', ['name' => "테스트{$i}", 'name_en' => "Test{$i}"]));
        }

        $this->command->info(__('sirsoft-ecommerce::messages.seeders.product_notice_template.done', ['count' => self::COUNT]));
    }
}
