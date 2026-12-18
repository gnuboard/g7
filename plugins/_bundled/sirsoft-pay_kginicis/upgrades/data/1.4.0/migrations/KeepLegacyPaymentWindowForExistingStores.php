<?php

declare(strict_types=1);

namespace App\Upgrades\Data\Ext\Plugins\SirsoftPayKginicis\V1_4_0\Migrations;

use App\Extension\Helpers\FilePermissionHelper;
use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;
use App\Support\ExtensionStoragePath;
use Illuminate\Support\Facades\File;

/**
 * 1.4.0 으로 올리는 기존 상점의 「INIpay PRO 결제창 사용」을 꺼짐으로 기록한다.
 *
 * 새 설정의 기본값은 켜짐이다(신규 설치). 기존 상점은 설정 파일에 이 키가 없어 기본값을 읽으면 업데이트만으로
 * 결제창이 바뀌므로, 키가 없을 때만 `false` 를 기록한다. 운영자가 이미 정한 값은 덮어쓰지 않는다(재실행 안전).
 * 설정 파일이 없는 기존 설치도 읽기가 기본값 위에 저장 파일을 덮으므로 이 키 하나만 담은 파일을 만든다.
 *
 * V-1 안전 격리 (docs/extension/upgrade-step-guide.md):
 *   - 파일 시스템 + FilePermissionHelper 만 사용 (이전 버전에도 존재하던 표면)
 */
final class KeepLegacyPaymentWindowForExistingStores implements DataMigration
{
    private const KEY = 'use_inipay_pro';

    /**
     * 마이그레이션 식별자 (로그용).
     *
     * @return string 사람이 읽을 수 있는 짧은 식별자
     */
    public function name(): string
    {
        return 'KeepLegacyPaymentWindowForExistingStores';
    }

    /**
     * 기존 상점의 PRO 결제창 사용 설정을 꺼짐으로 기록한다. idempotent.
     *
     * @param  UpgradeContext  $context  업그레이드 컨텍스트 (로거 등)
     * @return void 반환값 없음
     */
    public function run(UpgradeContext $context): void
    {
        $path = ExtensionStoragePath::plugin('sirsoft-pay_kginicis', 'settings').'/setting.json';

        $settings = [];
        if (File::exists($path)) {
            $decoded = json_decode(File::get($path), true);
            if (! is_array($decoded)) {
                $context->logger->warning('[v1.4.0] KG 이니시스 설정 JSON 형식 비정상 — PRO 결제창 사용 기록 skip');

                return;
            }
            $settings = $decoded;
        }

        if (array_key_exists(self::KEY, $settings)) {
            $context->logger->info('[v1.4.0] INIpay PRO 결제창 사용 값이 이미 있음 — 변경 없음', [
                'value' => (bool) $settings[self::KEY],
            ]);

            return;
        }

        $settings[self::KEY] = false;

        File::ensureDirectoryExists(dirname($path));
        FilePermissionHelper::inheritOwnershipFromParent(dirname($path));
        File::put($path, json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        FilePermissionHelper::inheritOwnershipFromParent($path);

        $context->logger->info('[v1.4.0] 기존 상점의 INIpay PRO 결제창 사용을 꺼짐으로 기록 — 지금 결제창 유지');
    }
}
