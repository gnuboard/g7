<?php

namespace App\Upgrades\Data\Ext\Modules\SirsoftEcommerce\V1_4_3\Migrations;

use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * 공통정보가 하나도 없는 사이트에 기본 「배송·교환·반품 안내」 1개를 넣습니다.
 *
 * 하나라도 있으면 운영자가 이미 쓰고 있는 것이므로 아무것도 하지 않는다. 공통정보를 지정하지 않은 기존 상품도 그대로 둔다.
 *
 * idempotent: 넣고 나면 표가 비어 있지 않아 다시 넣지 않는다.
 * V-1 안전: Illuminate 파사드만 쓰고 모듈 클래스를 참조하지 않는다.
 */
class SeedDefaultCommonInfo implements DataMigration
{
    private const TABLE = 'ecommerce_product_common_infos';

    /** 언어팩 seed 파일의 항목 이름 */
    private const SEED_KEY = 'shipping_exchange_return';

    /**
     * 마이그레이션 식별자를 반환합니다.
     *
     * @return string 마이그레이션 이름
     */
    public function name(): string
    {
        return 'SeedDefaultCommonInfo';
    }

    /**
     * 표가 비어 있으면 기본 공통정보를 넣습니다.
     *
     * @param  UpgradeContext  $context  업그레이드 컨텍스트
     * @return void 반환값 없음
     */
    public function run(UpgradeContext $context): void
    {
        if (! Schema::hasTable(self::TABLE) || DB::table(self::TABLE)->exists()) {
            $context->logger->info('[ecommerce:1.4.3] 공통정보가 이미 있음 — 기본 공통정보 건너뜀');

            return;
        }

        $info = [
            'name' => ['ko' => '배송·교환·반품 안내', 'en' => 'Shipping, exchange and return information'],
            'content' => [
                'ko' => '배송·교환·반품 안내 입력 전입니다. 관리자 화면 > 공통정보에서 입력해 주세요.',
                'en' => 'Shipping, exchange and return information has not been entered yet. Please enter it in Admin > Common Information.',
            ],
        ];
        foreach ($this->loadTranslations() as $locale => $seed) {
            foreach (['name', 'content'] as $field) {
                if (is_string($seed[$field] ?? null)) {
                    $info[$field][$locale] = $seed[$field];
                }
            }
        }

        DB::table(self::TABLE)->insert([
            'name' => json_encode($info['name'], JSON_UNESCAPED_UNICODE),
            'content' => json_encode($info['content'], JSON_UNESCAPED_UNICODE),
            'content_mode' => 'text',
            'is_default' => true,
            'is_active' => true,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $context->logger->info('[ecommerce:1.4.3] 기본 공통정보 1건 추가');
    }

    /**
     * 설치된 이커머스 언어팩의 기본 공통정보 번역을 언어별로 모읍니다 (활성 팩에 없으면 같은 이름의 번들 팩).
     *
     * @return array<string, array<string, mixed>> 언어 → 번역 (name, content)
     */
    private function loadTranslations(): array
    {
        $root = base_path('lang-packs');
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
                $path = $pack.'/seed/product_common_infos.json';
                $seed = File::exists($path) ? json_decode((string) File::get($path), true) : null;
                if (is_array($seed[self::SEED_KEY] ?? null)) {
                    $translations[$manifest['locale']] = $seed[self::SEED_KEY];

                    break;
                }
            }
        }

        return $translations;
    }
}
