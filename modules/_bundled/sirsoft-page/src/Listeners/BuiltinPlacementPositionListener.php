<?php

namespace Modules\Sirsoft\Page\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Modules\Sirsoft\Page\Services\PlacementPositionRegistry;

/**
 * 내장 노출 자리 — 자리 필터에 페이지 모듈 자신의 자리(홈 본문 위, 홈 본문 아래)를 맨 앞으로 넣는다.
 *
 * 내장 자리에 특권을 주지 않는다. 다른 확장과 같은 필터로 등록해야 그 확장 경로가 실제로 돌아간다.
 */
class BuiltinPlacementPositionListener implements HookListenerInterface
{
    /**
     * 구독할 훅과 메서드 매핑 반환
     *
     * @return array<string, array<string, mixed>> 훅 이름 => 옵션
     */
    public static function getSubscribedHooks(): array
    {
        return [
            PlacementPositionRegistry::FILTER => ['method' => 'register', 'type' => 'filter', 'priority' => 1],
        ];
    }

    /**
     * 인터페이스 기본 핸들러 (개별 메서드에서 처리)
     *
     * @param  mixed  ...$args  훅 인자
     * @return void 반환값 없음
     */
    public function handle(...$args): void {}

    /**
     * 내장 자리를 맨 앞에 넣습니다 — 같은 키는 먼저 온 쪽이 이기므로 다른 확장이 내장 키를 가로채지 못한다.
     *
     * @param  array<int, mixed>  $positions  지금까지 모은 자리 정의
     * @return array<int, mixed> 내장 자리를 앞에 더한 정의
     */
    public function register(array $positions): array
    {
        return [
            ['key' => 'home_content_top', 'label' => 'sirsoft-page.admin.placement.position.home_content_top', 'order' => 10],
            ['key' => 'home_content_bottom', 'label' => 'sirsoft-page.admin.placement.position.home_content_bottom', 'order' => 20],
            ...$positions,
        ];
    }
}
