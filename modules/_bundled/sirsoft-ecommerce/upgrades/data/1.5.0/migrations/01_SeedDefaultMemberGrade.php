<?php

namespace App\Upgrades\Data\Ext\Modules\SirsoftEcommerce\V1_5_0\Migrations;

use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * 등급 표가 비어 있으면 기본 등급 「일반」(가입 등급, rank 1, 조건·혜택 없음)을 넣습니다.
 *
 * 기존 회원에게 등급 행을 만들지 않는다 — 행이 없으면 가입 등급으로 읽는다(S43).
 *
 * idempotent: 넣고 나면 표가 비어 있지 않아 다시 넣지 않는다.
 * V-1 안전: Illuminate 파사드만 쓰고 모듈 클래스를 참조하지 않는다.
 */
class SeedDefaultMemberGrade implements DataMigration
{
    private const TABLE = 'ecommerce_member_grades';

    /** 언어팩 seed 파일의 항목 이름 */
    private const SEED_KEY = 'basic';

    /**
     * 마이그레이션 식별자를 반환합니다.
     *
     * @return string 마이그레이션 이름
     */
    public function name(): string
    {
        return 'SeedDefaultMemberGrade';
    }

    /**
     * 표가 비어 있으면 기본 등급을 넣습니다.
     *
     * @param  UpgradeContext  $context  업그레이드 컨텍스트
     * @return void 반환값 없음
     */
    public function run(UpgradeContext $context): void
    {
        if (! Schema::hasTable(self::TABLE) || DB::table(self::TABLE)->exists()) {
            $context->logger->info('[ecommerce:1.5.0] 회원등급이 이미 있음 — 기본 등급 건너뜀');

            return;
        }

        $name = ['ko' => '일반', 'en' => 'Basic'];
        foreach ($this->loadTranslations() as $locale => $seed) {
            if (is_string($seed['name'] ?? null)) {
                $name[$locale] = $seed['name'];
            }
        }

        DB::table(self::TABLE)->insert([
            'name' => json_encode($name, JSON_UNESCAPED_UNICODE),
            'rank' => 1,
            'badge_color' => '#6B7280',
            'is_signup_default' => true,
            'is_invite_only' => false,
            'transition_mode' => 'auto',
            'condition_logic' => 'and',
            'earn_bonus_type' => 'none',
            'earn_bonus_value' => 0,
            'shipping_benefit_type' => 'none',
            'shipping_benefit_overseas' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $context->logger->info('[ecommerce:1.5.0] 기본 회원등급 「일반」 1건 추가');
    }

    /**
     * 설치된 이커머스 언어팩의 기본 등급 번역을 언어별로 모읍니다 (활성 팩에 없으면 같은 이름의 번들 팩).
     *
     * @return array<string, array<string, mixed>> 언어 → 번역 (name)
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
                $path = $pack.'/seed/member_grades.json';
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
