<?php

namespace App\Upgrades\Data\Ext\Modules\SirsoftEcommerce\V1_5_0\Migrations;

use App\Extension\Helpers\SettingsMigrator;
use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;

/**
 * 자동 구매확정·회원등급 정책·판매가 할인 중복 정책 기본값을 저장본에 없는 키만 채웁니다.
 *
 * 런타임은 저장본에 없는 키를 defaults.json 으로 채우므로 동작상 필수는 아니다. 자동 구매확정이 기본 꺼짐(P3)임을
 * 저장본에 남겨 두어, 운영자가 켜기 전까지 확정이 일어나지 않음을 분명히 한다.
 *
 * 값은 이 버전에 동결한다 — 새 버전 defaults.json 을 읽지 않는다(스텝은 어느 버전의 파일이 깔려 있든 같은 일을 해야 한다).
 *
 * idempotent: SettingsMigrator addField/addCategory 는 이미 있는 키를 덮어쓰지 않는다.
 * V-1 안전: SettingsMigrator 는 1.5.0 이전 코어에도 있는 헬퍼다.
 */
class MergeGradeAndAutoConfirmSettingsDefaults implements DataMigration
{
    private const IDENTIFIER = 'sirsoft-ecommerce';

    /**
     * 1.5.0 회원등급 정책 기본값.
     *
     * @var array<string, mixed>
     */
    private const MEMBER_GRADE_DEFAULTS = [
        'amount_basis' => 'discounted',
        'min_order_amount_for_count' => 0,
        'period' => ['type' => 'lifetime', 'rolling_value' => 12, 'rolling_unit' => 'month', 'calendar_unit' => 'year'],
        'timing' => 'promote_immediately',
        'schedule' => ['cycle' => 'monthly', 'weekday' => 1, 'day' => 1, 'month' => 1],
        'demotion_mode' => 'direct',
        'min_hold_months' => 0,
        'demotion_requires_approval' => false,
        'demotion_notice_days' => 7,
        'earn_bonus_on_option_value' => true,
        'show_grade_price' => true,
    ];

    /**
     * 마이그레이션 식별자를 반환합니다.
     *
     * @return string 마이그레이션 이름
     */
    public function name(): string
    {
        return 'MergeGradeAndAutoConfirmSettingsDefaults';
    }

    /**
     * 없는 키만 채웁니다.
     *
     * @param  UpgradeContext  $context  업그레이드 컨텍스트
     * @return void 반환값 없음
     */
    public function run(UpgradeContext $context): void
    {
        $result = SettingsMigrator::forModule(self::IDENTIFIER)
            ->addField('order_settings.auto_confirm_enabled', false)
            ->addField('order_settings.auto_confirm_days', 7)
            ->addField('order_settings.auto_confirm_notice_days', 2)
            ->addField('promotion.sale_discount_stack_policy', 'stack')
            ->addField('promotion.preselect_best_coupons', true)
            ->addCategory('member_grade', self::MEMBER_GRADE_DEFAULTS)
            ->apply();

        $context->logger->info('[ecommerce:1.5.0] 자동 구매확정·회원등급·중복 정책 기본값 병합 ('.($result['applied'] ?? 0).'건 적용, 자동 구매확정 기본 꺼짐)');
    }
}
