<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Extension\HookManager;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductRepositoryInterface;

/**
 * 상품 문의를 담을 게시판을 설정에 연결합니다.
 *
 * 게시판을 만드는 일은 게시판 모듈이 필터 훅에 답해 한다 — 이커머스는 그 모듈의 클래스를 부르지 않는다.
 * 게시판 모듈이 꺼져 있거나 만들지 못하면 훅이 원래 값(null)을 돌려주고 아무것도 바뀌지 않는다.
 */
class InquiryBoardProvisioner
{
    /** 게시판 모듈이 답하는 필터 훅 */
    public const HOOK = 'sirsoft-ecommerce.inquiry.ensure_board';

    /** 만들 게시판의 주소 이름 */
    public const DEFAULT_SLUG = 'product-inquiry';

    /**
     * @param  EcommerceSettingsService  $settingsService  이커머스 설정 서비스
     * @param  ProductRepositoryInterface  $productRepository  상품 저장소 (운영 중인 상점인지 판정)
     */
    public function __construct(
        private readonly EcommerceSettingsService $settingsService,
        private readonly ProductRepositoryInterface $productRepository,
    ) {}

    /**
     * 설치·모듈 켜기 같은 **자동** 경로에서 문의 게시판을 연결합니다.
     *
     * 상품이 있는 상점에서 연결이 비어 있으면 운영자가 상품 문의를 쓰지 않기로 비운 것일 수 있으므로 건드리지 않는다 —
     * 설치 시더(언어팩을 켤 때마다 다시 돈다)와 게시판·이커머스를 다시 켤 때 모두 같은 기준이다. 다시 쓰려면 쇼핑몰
     * 설정의 「문의 게시판 만들기」({@see ensure()})로 연결한다.
     *
     * @return string|null 연결된 게시판 주소 이름 (연결하지 않았거나 못 했으면 null, 이미 연결돼 있으면 그 이름)
     */
    public function ensureForSetup(): ?string
    {
        $current = $this->settingsService->getSetting('inquiry.board_slug');
        if (is_string($current) && $current !== '') {
            return $current;
        }

        if ($this->productRepository->existsAny()) {
            return null;
        }

        return $this->ensure();
    }

    /**
     * 연결된 문의 게시판이 없으면 만들어 연결하고, 연결된 주소 이름을 돌려줍니다.
     *
     * 이미 연결돼 있으면 운영자가 고른 값이므로 게시판을 만들지도 바꾸지도 않는다.
     *
     * @return string|null 연결된 게시판 주소 이름 (연결하지 못했으면 null)
     */
    public function ensure(): ?string
    {
        $current = $this->settingsService->getSetting('inquiry.board_slug');
        if (is_string($current) && $current !== '') {
            return $current;
        }

        $slug = HookManager::applyFilters(self::HOOK, null, ['slug' => self::DEFAULT_SLUG]);
        if (! is_string($slug) || $slug === '') {
            return null;
        }

        return $this->settingsService->setSetting('inquiry.board_slug', $slug) ? $slug : null;
    }
}
