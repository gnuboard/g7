<?php

namespace Modules\Sirsoft\Ecommerce\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\InquiryBoardProvisioner;

/**
 * 상품 문의 게시판을 연결하는 설치 시더.
 *
 * 이커머스를 설치할 때 게시판이 이미 켜져 있으면 문의 게시판을 만들어(있으면 그대로) 설정에 연결한다.
 * 게시판이 나중에 켜지는 순서는 EnsureInquiryBoardOnModuleActivateListener 가 받는다.
 */
class InquiryBoardLinkSeeder extends Seeder
{
    /**
     * 연결이 비어 있으면 문의 게시판을 연결합니다.
     *
     * 설치 시더는 언어팩을 켜거나 갱신할 때도 다시 돈다. 상품이 있는 상점에서 연결이 비어 있으면 운영자가 상품 문의를
     * 쓰지 않기로 비운 것일 수 있으므로 건드리지 않는다(판정은 {@see InquiryBoardProvisioner::ensureForSetup()} — 모듈을
     * 다시 켤 때와 같은 기준).
     *
     * 언어팩 설치는 컨테이너 없이 시더를 부르므로 서비스를 인자로 받지 않는다.
     *
     * @return void 반환값 없음
     */
    public function run(): void
    {
        // 새로 설치할 때는 시더가 설정 파일 생성보다 먼저 돈다. 여기서 inquiry.json 을 쓰면 코어가 「이미 설정이 있다」고 보고
        // 나머지 설정 파일을 만들지 않는다 — 새 설치의 연결은 모듈을 켤 때 EnsureInquiryBoardOnModuleActivateListener 가 한다.
        if (! app(EcommerceSettingsService::class)->hasStoredSettings()) {
            return;
        }

        app(InquiryBoardProvisioner::class)->ensureForSetup();
    }
}
