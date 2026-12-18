<?php

namespace Modules\Sirsoft\Ecommerce\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Services\InquiryBoardProvisioner;

/**
 * 게시판이나 이커머스가 켜질 때 상품 문의 게시판을 연결합니다.
 *
 * 두 모듈 가운데 어느 쪽이 나중에 켜져도 문의 게시판이 준비된다. 코어는 활성화 훅을 내기 전에 켜진 모듈의
 * 리스너를 다시 등록하므로 방금 켜진 게시판도 바로 답한다.
 */
class EnsureInquiryBoardOnModuleActivateListener implements HookListenerInterface
{
    /** 켜질 때 연결을 살필 모듈 */
    private const MODULES = ['sirsoft-board', 'sirsoft-ecommerce'];

    /**
     * 구독할 훅 목록을 반환합니다.
     *
     * 관리자가 모듈을 켠 요청 안에서 끝내야 설정 화면을 열었을 때 이미 연결돼 있으므로 동기로 돈다.
     *
     * @return array<string, array<string, mixed>> 훅 구독 목록
     */
    public static function getSubscribedHooks(): array
    {
        return [
            'core.modules.after_activate' => [
                'method' => 'onModuleActivated',
                'priority' => 50,
                'sync' => true,
            ],
        ];
    }

    /**
     * 기본 훅 핸들러 (인터페이스 요구)
     *
     * @param  mixed  ...$args  훅 인자
     * @return void 반환값 없음
     */
    public function handle(...$args): void {}

    /**
     * 켜진 모듈이 게시판이나 이커머스면 문의 게시판을 연결합니다 (상품이 있는 상점에서 비어 있는 연결은 운영자가 비운 것으로 보고 그대로 둔다).
     *
     * 연결에 실패해도 모듈 활성화를 막지 않는다 — 쇼핑몰 설정의 「문의 게시판 만들기」로 다시 할 수 있다.
     *
     * @param  mixed  ...$args  훅 인자 (모듈 식별자, 모듈 정보)
     * @return void 반환값 없음
     */
    public function onModuleActivated(...$args): void
    {
        if (! in_array($args[0] ?? null, self::MODULES, true)) {
            return;
        }

        try {
            app(InquiryBoardProvisioner::class)->ensureForSetup();
        } catch (\Throwable $e) {
            Log::warning('상품 문의 게시판 자동 연결 실패', ['module' => $args[0], 'error' => $e->getMessage()]);
        }
    }
}
