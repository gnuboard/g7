<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit;

use App\Enums\ExtensionOwnerType;
use App\Extension\Helpers\ExtensionScheduleSyncHelper;
use Modules\Sirsoft\Ecommerce\Module;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use Tests\Support\Concerns\AssertsExtensionScheduleDeclarations;

/**
 * sirsoft-ecommerce 스케줄 선언 (코어 7.2.0 DB 스케줄 등록부)
 *
 * 선언은 설치·갱신 때 코어가 스케줄 표로 동기화한다. 동기화는 검증 위반 항목을 건너뛰므로 선언이 틀리면
 * 설치 뒤 작업이 조용히 빠진다. 또 옛 등록(Laravel 주기 메서드·enabled_config)과 실행 시각·조건이 같아야
 * 업데이트한 사이트의 동작이 바뀌지 않는다.
 *
 * 참고: 판매 현황 집계의 config 전용 값(dashboard.scheduler_enabled)은 화면이 없어 조건에서 뺐다 — 커맨드가 스스로 건너뛰고 운영자는 스케줄 활성 토글로 끈다.
 */
class ScheduleDeclarationTest extends ModuleTestCase
{
    use AssertsExtensionScheduleDeclarations;

    /**
     * 선언이 새 형식이고 정규화·검증·실행 조건 해석을 통과하는지 확인합니다.
     *
     * @scenario shape=new_schema
     *
     * @effects declarations_syncable
     *
     * @return void 반환값 없음
     */
    public function test_declarations_are_syncable(): void
    {
        $this->assertScheduleDeclarationsSyncable((new Module)->getSchedules(), ExtensionOwnerType::Module, 'sirsoft-ecommerce');
    }

    /**
     * 옛 등록과 같은 명령·실행 시각(사이트 시간대)·실행 조건을 유지하는지 확인합니다.
     *
     * @scenario shape=new_schema
     *
     * @effects legacy_timing_and_conditions_preserved
     *
     * @return void 반환값 없음
     */
    public function test_legacy_timing_and_conditions_preserved(): void
    {
        $this->assertSame([
            'cancel-pending-orders' => ['sirsoft-ecommerce:cancel-pending-orders', '0 0 * * *', null, ['module_setting:order_settings.auto_cancel_expired']],
            // 새 스케줄 7종 (아래 test_issue1008_schedules_declared 가 조건 기본값·중복 실행 방지까지 잰다)
            'auto-confirm-purchases' => ['sirsoft-ecommerce:auto-confirm-purchases', '0 * * * *', null, ['module_setting:order_settings.auto_confirm_enabled']],
            'notify-auto-confirm' => ['sirsoft-ecommerce:notify-auto-confirm', '0 9 * * *', null, ['module_setting:order_settings.auto_confirm_enabled']],
            'expire-grade-locks' => ['sirsoft-ecommerce:expire-grade-locks', '0 3 * * *', null, []],
            'process-sale-transitions' => ['sirsoft-ecommerce:process-sale-transitions', '*/5 * * * *', null, []],
            'grant-grade-benefits' => ['sirsoft-ecommerce:grant-grade-benefits', '20 0 * * *', null, []],
            'evaluate-member-grades' => ['sirsoft-ecommerce:evaluate-member-grades', '30 3 * * *', null, []],
            'notify-grade-demotion' => ['sirsoft-ecommerce:notify-grade-demotion', '0 10 * * *', null, ['module_setting:member_grade.demotion_notice_days']],
            'prune-expired-carts' => ['sirsoft-ecommerce:prune-expired-carts', '0 0 * * *', null, []],
            'prune-temp-product-images' => ['sirsoft-ecommerce:prune-temp-product-images', '0 0 * * *', null, []],
            'prune-temp-category-images' => ['sirsoft-ecommerce:prune-temp-category-images', '0 0 * * *', null, []],
            'prune-temp-orders' => ['sirsoft-ecommerce:prune-temp-orders', '0 * * * *', null, []],
            'earn-mileage' => ['sirsoft-ecommerce:earn-mileage', '0 * * * *', null, ['module_setting:mileage.enabled']],
            'expire-mileage' => ['sirsoft-ecommerce:expire-mileage', '0 0 * * *', null, ['module_setting:mileage.expiry_enabled']],
            'notify-expiring-mileage' => ['sirsoft-ecommerce:notify-expiring-mileage', '0 0 * * *', null, ['module_setting:mileage.expiry_notification_enabled']],
            'issue-birthday-coupons' => ['sirsoft-ecommerce:issue-birthday-coupons', '5 0 * * *', null, ['module_setting:promotion.birthday_field_key']],
            'notify-expiring-coupons' => ['sirsoft-ecommerce:notify-expiring-coupons', '10 0 * * *', null, ['module_setting:promotion.coupon_expiry_notification_enabled']],
            'reconcile-mileage-balance' => ['sirsoft-ecommerce:reconcile-mileage-balance', '0 0 * * *', null, ['module_setting:mileage.enabled']],
            'aggregate-stats' => ['sirsoft-ecommerce:aggregate-stats', '0 * * * *', null, []],
            'prune-pending-claim-images' => ['sirsoft-ecommerce:prune-pending-claim-images', '0 0 * * *', null, []],
            'cancel-orphan-claim-payments' => ['sirsoft-ecommerce:cancel-orphan-claim-payments', '0 0 * * *', null, []],
            // 개인결제(#930)가 더한 기한 만료 스케줄
            'expire-personal-payments' => ['sirsoft-ecommerce:expire-personal-payments', '*/10 * * * *', null, []],
            'notify-overdue-collections' => ['sirsoft-ecommerce:claims:notify-overdue-collections', '0 0 * * *', null, []],
            'prune-exports' => ['sirsoft-ecommerce:prune-exports', '0 * * * *', null, []],
        ], $this->scheduleDeclarationTable((new Module)->getSchedules()));
    }

    /**
     * 코어를 먼저 7.2.0 으로 올린 사이트에서 옛 형식이 자동 이름으로 만든 행을, 새 형식 업데이트가 지우지 않고 이어받는지 확인합니다.
     *
     * @scenario shape=new_schema
     *
     * @effects legacy_named_rows_adopted_on_format_upgrade
     *
     * @return void 반환값 없음
     */
    public function test_legacy_rows_adopted_on_format_upgrade(): void
    {
        $this->assertLegacyRowsAdoptedOnFormatUpgrade((new Module)->getSchedules(), ExtensionOwnerType::Module, 'sirsoft-ecommerce');
    }

    /**
     * 새 스케줄 7개의 이름·명령·cron·실행 조건(키·truthy·기본값)·중복 실행 방지가 계획서 4-J-2 표와 같은지 확인합니다.
     *
     * @scenario shape=new_schema
     *
     * @effects issue1008_schedules_declared
     *
     * @return void 반환값 없음
     */
    public function test_issue1008_schedules_declared(): void
    {
        $expected = [
            'auto-confirm-purchases' => ['0 * * * *', [['order_settings.auto_confirm_enabled', 'truthy', false]]],
            'notify-auto-confirm' => ['0 9 * * *', [['order_settings.auto_confirm_enabled', 'truthy', false]]],
            'expire-grade-locks' => ['0 3 * * *', []],
            'evaluate-member-grades' => ['30 3 * * *', []],
            'notify-grade-demotion' => ['0 10 * * *', [['member_grade.demotion_notice_days', 'truthy', null]]],
            'grant-grade-benefits' => ['20 0 * * *', []],
            'process-sale-transitions' => ['*/5 * * * *', []],
        ];
        $declared = collect((new Module)->getSchedules())->keyBy('name');
        $helper = app(ExtensionScheduleSyncHelper::class);

        foreach ($expected as $name => [$cron, $conditions]) {
            $this->assertTrue($declared->has($name), "{$name}: 선언");
            $definition = $declared[$name];
            $this->assertSame('artisan', $definition['type'] ?? 'artisan', "{$name}: type");
            $this->assertSame('sirsoft-ecommerce:'.$name, $definition['command'], "{$name}: 명령");
            $this->assertSame($cron, $definition['expression'], "{$name}: cron");

            $actual = array_map(fn (array $c) => [$c['key'], $c['operator'] ?? null, $c['default'] ?? null], $definition['enabled_condition'] ?? []);
            if ($conditions !== [] && $conditions[0][2] === null) {
                // 기본값은 계획서가 정하지 않았다 — 키·연산자만 잰다
                $actual = array_map(fn (array $c) => [$c[0], $c[1], null], $actual);
            }
            $this->assertSame($conditions, $actual, "{$name}: 실행 조건");

            // 계획서 4-J-2 「without_overlapping: true」 — 새 형식 기본은 0(끔)이라 선언해야 켜진다
            $normalized = $helper->normalizeDefinition($definition);
            $this->assertGreaterThan(0, (int) ($normalized['without_overlapping'] ?? 0), "{$name}: 중복 실행 방지");
        }
    }
}
