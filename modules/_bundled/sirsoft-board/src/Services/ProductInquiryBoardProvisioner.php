<?php

namespace Modules\Sirsoft\Board\Services;

use App\Contracts\Repositories\UserRepositoryInterface;
use App\Extension\HookManager;
use App\Support\LocalizedValue;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;
use Modules\Sirsoft\Board\Support\ProductInquiryBoardDefinition;

/**
 * 이커머스 상품 문의를 담을 게시판을 준비합니다 (있으면 그대로 쓰고 없으면 만든다).
 */
class ProductInquiryBoardProvisioner
{
    /**
     * @param  BoardRepositoryInterface  $boardRepository  게시판 저장소
     * @param  BoardService  $boardService  게시판 생성 서비스
     * @param  UserRepositoryInterface  $userRepository  회원 저장소 (게시판 관리자로 둘 최고 관리자)
     */
    public function __construct(
        private readonly BoardRepositoryInterface $boardRepository,
        private readonly BoardService $boardService,
        private readonly UserRepositoryInterface $userRepository,
    ) {}

    /**
     * 주소 이름의 게시판이 있으면 그대로, 없으면 상품 문의 정의로 만들어 주소 이름을 돌려줍니다.
     *
     * 만들지 못하면(지금 관리자의 권한으로 줄 수 없는 권한이 걸리는 경우 등) 예외를 던지지 않고 null 을 돌려준다 —
     * 부른 쪽(모듈 활성화·설치)이 함께 멈추지 않게 한다.
     *
     * @param  string  $slug  게시판 주소 이름
     * @return string|null 쓸 수 있는 게시판의 주소 이름 (만들지 못하면 null)
     */
    public function ensure(string $slug = ProductInquiryBoardDefinition::SLUG): ?string
    {
        if ($this->boardRepository->findBySlug($slug) !== null) {
            return $slug;
        }

        try {
            return $this->boardService->createBoard($this->boardData($slug))->slug;
        } catch (\Throwable $e) {
            Log::warning('상품 문의 게시판을 만들지 못했습니다.', ['slug' => $slug, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * 관리자 생성 화면과 같은 출발점(모듈 기본값)에 상품 문의 정의를 덮은 생성 데이터를 만듭니다.
     *
     * 이름·설명은 켜진 언어팩의 번역을 더하고, 사이트 기본 언어 값이 없으면 다른 언어 값으로 채운다
     * (게시판 수정 화면이 사이트 기본 언어 이름을 필수로 받는다).
     *
     * @param  string  $slug  게시판 주소 이름
     * @return array<string, mixed> 생성 데이터
     */
    private function boardData(string $slug): array
    {
        $settings = g7_module_settings('sirsoft-board', 'basic_defaults', []);
        $base = Arr::except(is_array($settings) ? $settings : [], ['default_board_permissions', 'blocked_keywords']);

        $translated = HookManager::applyFilters('seed.sirsoft-board.sample_boards.translations', [ProductInquiryBoardDefinition::ATTRIBUTES]);
        $definition = $translated[0] ?? ProductInquiryBoardDefinition::ATTRIBUTES;

        $siteLocale = (string) config('app.site_locale', config('app.locale', 'ko'));
        foreach (['name', 'description'] as $field) {
            $definition[$field][$siteLocale] = LocalizedValue::pick($definition[$field], $siteLocale);
        }

        return array_merge($base, $definition, [
            'slug' => $slug,
            'board_manager_ids' => $this->userRepository->getSuperAdmins()->pluck('uuid')->all(),
        ]);
    }
}
