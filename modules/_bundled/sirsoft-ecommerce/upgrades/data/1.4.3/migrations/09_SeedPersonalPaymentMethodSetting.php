<?php

namespace App\Upgrades\Data\Ext\Modules\SirsoftEcommerce\V1_4_3\Migrations;

use App\Extension\Helpers\FilePermissionHelper;
use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;
use App\Support\ExtensionStoragePath;
use Illuminate\Support\Facades\File;

/**
 * 개인결제 결제수단 설정을 채웁니다.
 *
 * 기존 사이트는 「지금 켜진 고객 선택 가능 수단 전부」(간편결제 포함)로 채워 업그레이드 직후 바로 개인결제를 쓸 수 있게
 * 한다. 새 설치는 기본값(내장 5종)을 쓴다. 이미 `personal_payment` 키가 있으면 손대지 않는다(재실행 안전).
 * 마일리지·예치금·무료는 고객이 고르는 결제수단이 아니라 넣지 않는다. 켜진 수단이 하나도 없으면 내장 5종으로 둔다.
 * V-1 안전: 모듈 클래스를 참조하지 않는다 — 설정 파일을 직접 읽고 쓴다.
 */
class SeedPersonalPaymentMethodSetting implements DataMigration
{
    /** 모듈 식별자 */
    private const MODULE_IDENTIFIER = 'sirsoft-ecommerce';

    /** 고객 선택 대상이 아닌 수단 (1.4.3 시점 동결) */
    private const EXCLUDED = ['point', 'deposit', 'free', 'mileage'];

    /** 켜진 수단이 없을 때의 기본값 (1.4.3 시점 동결) */
    private const FALLBACK = ['card', 'bank', 'vbank', 'dbank', 'phone'];

    /**
     * 마이그레이션 이름
     *
     * @return string 이름
     */
    public function name(): string
    {
        return 'SeedPersonalPaymentMethodSetting';
    }

    /**
     * 실행
     *
     * @param  UpgradeContext  $context  컨텍스트
     * @return void
     */
    public function run(UpgradeContext $context): void
    {
        $path = ExtensionStoragePath::module(self::MODULE_IDENTIFIER, 'settings').'/order_settings.json';

        if (! File::exists($path)) {
            $context->logger->info('[ecommerce:1.4.3] order_settings.json 미존재 — 기본값을 쓰므로 건너뜀');

            return;
        }

        $settings = json_decode((string) File::get($path), true);
        if (! is_array($settings)) {
            $context->logger->warning('[ecommerce:1.4.3] order_settings.json 파싱 불가 — 개인결제 설정 건너뜀');

            return;
        }

        if (isset($settings['personal_payment']) && is_array($settings['personal_payment'])) {
            $context->logger->info('[ecommerce:1.4.3] 개인결제 설정 존재 — 그대로 둔다');

            return;
        }

        $active = [];
        foreach ((array) ($settings['payment_methods'] ?? []) as $row) {
            $id = is_array($row) ? (string) ($row['id'] ?? '') : '';
            if ($id !== '' && ! empty($row['is_active']) && ! in_array($id, self::EXCLUDED, true) && ($row['customer_selectable'] ?? true) !== false) {
                $active[] = $id;
            }
        }

        $settings['personal_payment'] = [
            'payment_methods' => $active !== [] ? array_values(array_unique($active)) : self::FALLBACK,
            'default_expire_days' => 7,
        ];

        File::put($path, json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        FilePermissionHelper::inheritOwnershipFromParent($path);

        $context->logger->info('[ecommerce:1.4.3] 개인결제 결제수단 설정 채움: '.implode(', ', $settings['personal_payment']['payment_methods']));
    }
}
