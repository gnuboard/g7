<?php

namespace App\Upgrades\Data\Ext\Modules\SirsoftEcommerce\V1_4_3\Migrations;

use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * 상품정보제공고시 기본 품목군 35개를 더합니다.
 *
 * 목록은 1.4.3 에 고정한 사본(`modules/_bundled/sirsoft-ecommerce/upgrades/data/1.4.3/product_notice_templates.json`)이다 —
 * 이후 판에서 기본 품목군이 바뀌어도 1.4.3 을 거치는 사이트는 같은 결과를 받는다.
 *
 * 품목군마다 아래 하나라도 맞으면 넣지 않고, 있던 행은 어떤 경우에도 고치지 않는다.
 *   1. 같은 code 가 이미 있다
 *   2. 한국어 이름이 같은 템플릿이 있다
 *   3. 예전 샘플 데이터가 넣던 식별자(category)를 가진 템플릿이 있다
 * 새 행은 있던 템플릿 뒤에 이어 붙는다.
 *
 * idempotent: 두 번째 실행에서는 모두 1번에 걸린다.
 * V-1 안전: Illuminate 파사드만 쓰고 모듈 클래스를 참조하지 않는다.
 */
class SeedDefaultNoticeTemplates implements DataMigration
{
    private const TABLE = 'ecommerce_product_notice_templates';

    /** 품목군 code → 예전 샘플 시더가 category 에 넣던 값 */
    private const LEGACY_SAMPLE_CATEGORIES = [
        'wear' => 'clothing',
        'shoes' => 'shoes',
        'bag' => 'bags',
        'fashion' => 'fashion-accessories',
        'bedding' => 'bedding',
        'furniture' => 'furniture',
        'image_appliances' => 'video-appliances',
        'home_appliances' => 'home-electronics',
        'season_appliances' => 'seasonal-appliances',
        'office_appliances' => 'computers',
        'mobile' => 'mobile-phones',
        'cosmetics' => 'cosmetics',
        'jewelry' => 'jewelry',
        'food' => 'food-agricultural',
        'general_food' => 'processed-food',
        'diet_food' => 'health-supplements',
        'sports' => 'sports-equipment',
        'books' => 'books',
        'etc' => 'other-goods',
    ];

    /**
     * 마이그레이션 식별자를 반환합니다.
     *
     * @return string 마이그레이션 이름
     */
    public function name(): string
    {
        return 'SeedDefaultNoticeTemplates';
    }

    /**
     * 겹치지 않는 기본 품목군을 넣습니다.
     *
     * @param  UpgradeContext  $context  업그레이드 컨텍스트
     * @return void 반환값 없음
     */
    public function run(UpgradeContext $context): void
    {
        if (! Schema::hasTable(self::TABLE) || ! Schema::hasColumn(self::TABLE, 'code')) {
            $context->logger->warning('[ecommerce:1.4.3] '.self::TABLE.' 테이블 또는 code 컬럼 없음 — 고시 기본 품목군 건너뜀');

            return;
        }

        $templates = json_decode((string) File::get(dirname(__DIR__).'/product_notice_templates.json'), true);
        if (! is_array($templates)) {
            $context->logger->warning('[ecommerce:1.4.3] 고시 기본 품목군 파일을 읽을 수 없음 — 건너뜀');

            return;
        }

        $codes = [];
        $names = [];
        $categories = [];
        foreach (DB::table(self::TABLE)->get(['code', 'name', 'category']) as $row) {
            $codes[(string) $row->code] = true;
            $categories[(string) $row->category] = true;
            $name = json_decode((string) $row->name, true);
            $names[trim((string) (is_array($name) ? ($name['ko'] ?? '') : $row->name))] = true;
        }

        $translations = $this->loadTranslations();
        $sortBase = (int) DB::table(self::TABLE)->max('sort_order');
        $now = now();
        $created = 0;
        $skipped = [];

        foreach ($templates as $template) {
            $code = $template['code'];
            $reason = match (true) {
                isset($codes[$code]) => '이미 있음',
                isset($names[$template['name']['ko']]) => '같은 이름',
                isset(self::LEGACY_SAMPLE_CATEGORIES[$code], $categories[self::LEGACY_SAMPLE_CATEGORIES[$code]]) => '예전 샘플',
                default => null,
            };
            if ($reason !== null) {
                $skipped[] = "{$code}({$reason})";

                continue;
            }

            foreach ($translations as $locale => $seed) {
                $template = $this->translate($template, $seed[$code] ?? [], $locale);
            }

            DB::table(self::TABLE)->insert([
                'code' => $code,
                'name' => json_encode($template['name'], JSON_UNESCAPED_UNICODE),
                'category' => $code,
                'fields' => json_encode($template['fields'], JSON_UNESCAPED_UNICODE),
                'is_active' => true,
                'sort_order' => $sortBase + $template['sort_order'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $created++;
        }

        $context->logger->info('[ecommerce:1.4.3] 고시 기본 품목군 '.$created.'건 추가, '.count($skipped).'건 건너뜀'.($skipped === [] ? '' : ' — '.implode(', ', $skipped)));
    }

    /**
     * 한 품목군의 이름·항목 이름·기본 내용에 언어 하나를 더합니다.
     *
     * @param  array<string, mixed>  $template  품목군 정의
     * @param  array<string, mixed>  $seed  언어팩 번역 (name, content, field_1, field_2 …)
     * @param  string  $locale  언어
     * @return array<string, mixed> 언어가 더해진 정의
     */
    private function translate(array $template, array $seed, string $locale): array
    {
        if (is_string($seed['name'] ?? null)) {
            $template['name'][$locale] = $seed['name'];
        }
        foreach ($template['fields'] as $index => $field) {
            if (is_string($seed['field_'.($index + 1)] ?? null)) {
                $template['fields'][$index]['name'][$locale] = $seed['field_'.($index + 1)];
            }
            if (is_string($seed['content'] ?? null)) {
                $template['fields'][$index]['content'][$locale] = $seed['content'];
            }
        }

        return $template;
    }

    /**
     * 설치된 이커머스 언어팩의 품목군 번역을 언어별로 모읍니다.
     *
     * 신규 설치는 시더가 언어팩 필터로 번역을 받지만 업그레이드는 그 경로를 타지 않는다. 일괄 업데이트는 모듈을 먼저
     * 갱신하므로 이 단계에서 활성 언어팩은 옛 판일 수 있다 — 활성 팩에 파일이 없으면 같은 이름의 번들 팩을 읽는다.
     *
     * @return array<string, array<string, array<string, mixed>>> 언어 → (code → 번역)
     */
    private function loadTranslations(): array
    {
        $root = $this->languagePackRoot();
        if (! File::isDirectory($root)) {
            return [];
        }

        $translations = [];
        foreach (File::directories($root) as $dir) {
            $name = basename($dir);
            if (str_starts_with($name, '_') || ! File::exists($dir.'/language-pack.json')) {
                continue;
            }

            $manifest = json_decode((string) File::get($dir.'/language-pack.json'), true);
            if (! is_array($manifest) || ($manifest['target_identifier'] ?? null) !== 'sirsoft-ecommerce' || empty($manifest['locale'])) {
                continue;
            }

            foreach ([$dir, $root.'/_bundled/'.$name] as $pack) {
                $path = $pack.'/seed/product_notice_templates.json';
                $seed = File::exists($path) ? json_decode((string) File::get($path), true) : null;
                if (is_array($seed) && $seed !== []) {
                    $translations[$manifest['locale']] = $seed;

                    break;
                }
            }
        }

        return $translations;
    }

    /**
     * 언어팩 루트 디렉토리를 반환합니다.
     *
     * @return string 언어팩 루트 절대 경로
     */
    protected function languagePackRoot(): string
    {
        return base_path('lang-packs');
    }
}
