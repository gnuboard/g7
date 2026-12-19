<?php

declare(strict_types=1);

namespace App\Upgrades\Data\Ext\Plugins\SirsoftPayNhnkcp\V1_3_0\Migrations;

use App\Extension\Helpers\FilePermissionHelper;
use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;
use App\Support\ExtensionStoragePath;
use Illuminate\Support\Facades\File;

/**
 * 기존 설치의 KCP 연동 방식을 기존 방식(`legacy`)으로 고정한다.
 *
 * 배경:
 *
 * 1.3.0 은 `api_mode` 설정을 새로 두고 기본값을 `rest` 로 한다. 설정 조회는 기본값 위에 저장 파일을 덮으므로,
 * 저장 파일에 이 키가 없는 기존 설치는 업데이트하자마자 REST 로 읽힌다 — 그런데 REST 에 필요한 서비스 인증서·
 * 개인키가 없어 결제가 멈춘다. 그래서 키가 없으면 `legacy` 를 써 둔다.
 *
 * - 키가 이미 있으면 건드리지 않는다 — 운영자가 고른 값이다(재실행 포함)
 * - 설정 파일이 없으면(설정을 한 번도 저장하지 않은 설치) `{"api_mode": "legacy"}` 만 담은 파일을 만든다 —
 *   나머지 키는 조회 때 기본값으로 채워진다
 * - JSON 이 깨졌으면 손대지 않고 경고만 남긴다 — 덮어쓰면 다른 설정이 사라진다
 *
 * 멱등: 두 번째 실행에서는 키가 있어 아무것도 쓰지 않는다.
 *
 * V-1 안전 격리 (docs/extension/upgrade-step-guide.md §13):
 *   - 파일 시스템 + 코어 경로 해석기 + FilePermissionHelper 만 사용
 *   - Service / Manager / Repository 컨테이너 해석 없음 (플러그인 클래스도 해석하지 않는다)
 */
final class KeepLegacyApiModeForExistingInstall implements DataMigration
{
    /** 1.3.0 시점 값 동결 */
    private const KEY = 'api_mode';

    private const LEGACY = 'legacy';

    /**
     * 마이그레이션 식별자 (로그용).
     *
     * @return string 사람이 읽을 수 있는 짧은 식별자
     */
    public function name(): string
    {
        return 'KeepLegacyApiModeForExistingInstall';
    }

    /**
     * 저장 설정에 연동 방식이 없으면 기존 방식을 기록한다. idempotent.
     *
     * @param  UpgradeContext  $context  업그레이드 컨텍스트 (로거 등)
     * @return void 반환값 없음
     */
    public function run(UpgradeContext $context): void
    {
        $dir = ExtensionStoragePath::plugin('sirsoft-pay_nhnkcp', 'settings');
        $path = $dir.'/setting.json';
        $settings = [];

        if (File::exists($path)) {
            $settings = json_decode(File::get($path), true);

            if (! is_array($settings)) {
                $context->logger->warning('[sirsoft-pay_nhnkcp] 설정 JSON 형식 비정상 — 연동 방식 고정 skip (설정 화면에서 직접 선택 필요)');

                return;
            }

            if (array_key_exists(self::KEY, $settings)) {
                $context->logger->info('[sirsoft-pay_nhnkcp] 연동 방식이 이미 설정됨 — 변경 없음', [
                    'api_mode' => $settings[self::KEY],
                ]);

                return;
            }
        } else {
            File::ensureDirectoryExists($dir);
            FilePermissionHelper::inheritOwnershipFromParent($dir);
        }

        $settings[self::KEY] = self::LEGACY;

        File::put($path, json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        FilePermissionHelper::inheritOwnershipFromParent($path);

        $context->logger->info('[sirsoft-pay_nhnkcp] 기존 설치의 연동 방식을 기존 방식(legacy)으로 고정했습니다 — REST 전환은 인증서 등록 뒤 설정 화면에서');
    }
}
