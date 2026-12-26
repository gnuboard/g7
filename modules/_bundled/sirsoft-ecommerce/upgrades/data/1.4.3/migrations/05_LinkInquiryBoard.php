<?php

namespace App\Upgrades\Data\Ext\Modules\SirsoftEcommerce\V1_4_3\Migrations;

use App\Extension\Helpers\FilePermissionHelper;
use App\Extension\HookManager;
use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;
use App\Support\ExtensionStoragePath;
use Illuminate\Support\Facades\File;

/**
 * 상품 문의 게시판이 연결되지 않은 사이트에 문의 게시판을 만들어 연결합니다.
 *
 * 게시판을 만드는 일은 게시판 모듈(1.3.3 이상)이 필터 훅에 답해 한다. 게시판이 없거나 꺼져 있거나 아직 옛 판이면 훅이
 * 원래 값(null)을 돌려주고 아무것도 바꾸지 않는다 — 그 사이트는 쇼핑몰 설정의 「문의 게시판 만들기」로 연결한다.
 *
 * idempotent: 연결된 값이 있으면 아무것도 하지 않는다.
 * V-1 안전: Illuminate 파사드와 코어 헬퍼만 쓰고 모듈 클래스를 참조하지 않는다.
 */
class LinkInquiryBoard implements DataMigration
{
    /** 모듈 식별자 */
    private const MODULE_IDENTIFIER = 'sirsoft-ecommerce';

    /**
     * 마이그레이션 식별자를 반환합니다.
     *
     * @return string 마이그레이션 이름
     */
    public function name(): string
    {
        return 'LinkInquiryBoard';
    }

    /**
     * 연결이 비어 있으면 문의 게시판을 준비해 설정 파일에 적습니다.
     *
     * @param  UpgradeContext  $context  업그레이드 컨텍스트
     * @return void 반환값 없음
     */
    public function run(UpgradeContext $context): void
    {
        $path = ExtensionStoragePath::module(self::MODULE_IDENTIFIER, 'settings').'/inquiry.json';
        $settings = File::exists($path) ? json_decode((string) File::get($path), true) : [];
        if (! is_array($settings)) {
            $context->logger->warning('[ecommerce:1.4.3] inquiry.json 파싱 불가 — 문의 게시판 연결 건너뜀');

            return;
        }

        if (($settings['board_slug'] ?? null) !== null && $settings['board_slug'] !== '') {
            $context->logger->info('[ecommerce:1.4.3] 문의 게시판이 이미 연결됨 — 건너뜀');

            return;
        }

        $slug = HookManager::applyFilters('sirsoft-ecommerce.inquiry.ensure_board', null, ['slug' => 'product-inquiry']);
        if (! is_string($slug) || $slug === '') {
            $context->logger->info('[ecommerce:1.4.3] 게시판 모듈이 응답하지 않음 — 문의 게시판 연결 건너뜀');

            return;
        }

        $settings['board_slug'] = $slug;
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        // sudo 코어 업데이트 경로에서 root 로 실행되면 새로 쓴 파일이 root 소유로 남는다 — 부모 소유권 상속
        FilePermissionHelper::inheritOwnershipFromParent($path);

        $context->logger->info('[ecommerce:1.4.3] 문의 게시판 연결: '.$slug);
    }
}
