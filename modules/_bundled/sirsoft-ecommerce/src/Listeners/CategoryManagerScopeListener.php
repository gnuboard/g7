<?php

namespace Modules\Sirsoft\Ecommerce\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Sirsoft\Ecommerce\Support\CategoryManagerScope;

/**
 * 분류 담당 회원 범위를 코어 「본인만」 범위에 잇는 리스너.
 *
 * 코어 `PermissionHelper` 가 「본인만」 갈래에서 발화하는 두 훅을 구독한다 — 목록 범위
 * (`core.permission.filter_self_scope_query`)와 행 판정(`core.permission.filter_self_scope_access`) — 둘 다 필터다(빌더를 제자리에서
 * 고치므로 큐로 가는 액션을 쓰지 않는다).
 * 판정식은 `CategoryManagerScope` 한 곳에 있다.
 */
class CategoryManagerScopeListener implements HookListenerInterface
{
    /**
     * 구독할 훅 목록 반환
     *
     * @return array<string, mixed>
     */
    public static function getSubscribedHooks(): array
    {
        return [
            'core.permission.filter_self_scope_query' => ['method' => 'extendQuery', 'priority' => 10, 'type' => 'filter'],
            'core.permission.filter_self_scope_access' => ['method' => 'allows', 'priority' => 10, 'type' => 'filter'],
        ];
    }

    /**
     * 훅 이벤트를 처리합니다 (개별 메서드에서 처리).
     *
     * @param  mixed  ...$args  훅에서 전달된 인수들
     * @return void 반환값 없음
     */
    public function handle(...$args): void {}

    /**
     * 「본인만」 목록 범위를 담당 분류 상품·주문으로 넓힙니다.
     *
     * @param  Builder  $scoped  「본인만」 조건 묶음 (제자리에서 고친다)
     * @param  string  $permission  권한 식별자
     * @param  User  $user  대상 관리자
     * @return Builder 받은 묶음
     */
    public function extendQuery(Builder $scoped, string $permission, User $user): Builder
    {
        CategoryManagerScope::extendQuery($scoped, $permission, $user);

        return $scoped;
    }

    /**
     * 「본인만」 행 판정을 담당 분류 상품·주문으로 넓힙니다.
     *
     * @param  bool  $allowed  앞선 판정
     * @param  Model  $model  대상 행
     * @param  string  $permission  권한 식별자
     * @param  User  $user  대상 관리자
     * @return bool 허용 여부
     */
    public function allows(bool $allowed, Model $model, string $permission, User $user): bool
    {
        return CategoryManagerScope::allows($allowed, $model, $permission, $user);
    }
}
