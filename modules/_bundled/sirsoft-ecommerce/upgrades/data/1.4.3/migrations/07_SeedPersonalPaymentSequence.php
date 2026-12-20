<?php

namespace App\Upgrades\Data\Ext\Modules\SirsoftEcommerce\V1_4_3\Migrations;

use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 개인결제 채번 시퀀스(`personal_payment`, 접두사 PP)를 시드합니다.
 *
 * `SequenceSeeder` 는 모듈 설치 때만 돈다 — 기존 설치본은 행이 없어 개인결제 생성이 `SequenceNotFoundException` 으로
 * 실패한다(1.3.0 `SeedClaimSequences` 와 같은 결함·같은 처방). 값은 1.4.3 시점으로 동결한다.
 * idempotent: 행이 있으면 건드리지 않는다. V-1 안전: Illuminate Facade 만 쓴다.
 */
class SeedPersonalPaymentSequence implements DataMigration
{
    /** 대상 테이블 (프리픽스 제외) */
    private const TABLE = 'ecommerce_sequences';

    /**
     * 마이그레이션 이름
     *
     * @return string 이름
     */
    public function name(): string
    {
        return 'SeedPersonalPaymentSequence';
    }

    /**
     * 실행
     *
     * @param  UpgradeContext  $context  컨텍스트
     * @return void
     */
    public function run(UpgradeContext $context): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            $context->logger->warning('[ecommerce:1.4.3] '.self::TABLE.' 테이블 미존재 — 스킵');

            return;
        }

        if (DB::table(self::TABLE)->where('type', 'personal_payment')->exists()) {
            $context->logger->info('[ecommerce:1.4.3] personal_payment 시퀀스 존재 — 채번 상태 보존');

            return;
        }

        DB::table(self::TABLE)->insert([
            'type' => 'personal_payment',
            'algorithm' => 'timestamp',
            'prefix' => 'PP',
            'current_value' => 0,
            'increment' => 1,
            'min_value' => 1,
            'max_value' => PHP_INT_MAX,
            'cycle' => false,
            'pad_length' => 0,
            'max_history_count' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $context->logger->info('[ecommerce:1.4.3] personal_payment 시퀀스 생성 완료 (접두사: PP)');
    }
}
