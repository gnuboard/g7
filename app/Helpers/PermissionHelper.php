<?php

namespace App\Helpers;

use App\Extension\HookManager;
use App\Models\Permission;
use App\Models\User;
use App\Providers\AuthServiceProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * 권한 체크 헬퍼
 *
 * AuthServiceProvider의 권한 체크 메서드를 간결하게 호출할 수 있는 API를 제공합니다.
 * scope_type 기반 스코프 체크 기능을 포함합니다.
 */
class PermissionHelper
{
    /**
     * Permission 캐시 (resource_route_key, owner_key)
     *
     * @var array<string, array{resource_route_key: string|null, owner_key: string|null}>
     */
    protected static array $permissionCache = [];

    /**
     * 권한 스코프 캐시를 무효화합니다.
     *
     * 캐시는 프로세스 수명 동안 유지되므로, 권한 행이 다시 만들어지는 시점
     * (권한 재시드 · 코어 업데이트 · 확장 install) 에 비워 주어야 한다.
     * 테스트에서는 매 케이스마다 DB 가 초기화되는데 캐시만 남아, 앞 케이스가 심은
     * `resource_route_key = null` 이 뒤 케이스로 새어 스코프 검사가 통째로 건너뛰어진다
     * (개별 실행은 통과하고 스위트에서만 어긋나는 형태로 드러난다).
     *
     * @return void 반환값 없음
     */
    public static function clearPermissionScopeCache(): void
    {
        self::$permissionCache = [];
    }

    /**
     * 단일 권한 체크
     *
     * @param  string  $ability  권한 식별자
     * @param  User|null  $user  사용자 (null이면 현재 인증 사용자 또는 guest)
     * @return bool 권한 보유 여부
     */
    public static function check(string $ability, ?User $user = null): bool
    {
        $user = $user ?? Auth::user();

        return AuthServiceProvider::checkPermission($ability, $user);
    }

    /**
     * 구조화 권한 체크 (OR/AND 중첩)
     *
     * @param  array|object  $permissions  권한 구조 (flat array=AND, {"or":[...]}, {"and":[...]})
     * @param  User|null  $user  사용자
     * @return bool 권한 보유 여부
     */
    public static function checkWithLogic(array|object $permissions, ?User $user = null): bool
    {
        $user = $user ?? Auth::user();

        return AuthServiceProvider::checkPermissionsWithLogic($permissions, $user);
    }

    /**
     * 해당 권한의 effective scope를 조회합니다.
     *
     * 비회원(user null)은 null(전체)이다 — 비회원은 권한 범위를 가질 수 없다(7.1.1).
     *
     * @param  string  $permission  권한 식별자
     * @param  User|null  $user  사용자 (null이면 현재 인증 사용자)
     * @return string|null null(전체), 'role'(소유역할), 'self'(본인)
     */
    public static function getEffectiveScope(string $permission, ?User $user = null): ?string
    {
        $user = $user ?? Auth::user();

        if (! $user) {
            return null;
        }

        return $user->getEffectiveScopeForPermission($permission);
    }

    /**
     * 해당 권한의 owner_key를 조회합니다 (static 캐시).
     *
     * @param  string  $permission  권한 식별자
     * @return string|null 소유자 식별 컬럼명
     */
    public static function getOwnerKey(string $permission): ?string
    {
        $cached = self::getPermissionScopeData($permission);

        return $cached['owner_key'];
    }

    /**
     * 해당 권한의 resource_route_key를 조회합니다 (static 캐시).
     *
     * @param  string  $permission  권한 식별자
     * @return string|null 리소스 라우트 파라미터명
     */
    public static function getResourceRouteKey(string $permission): ?string
    {
        $cached = self::getPermissionScopeData($permission);

        return $cached['resource_route_key'];
    }

    /**
     * 목록 엔드포인트의 쿼리에 권한 스코프 필터를 적용합니다.
     *
     * 비회원은 필터 없이 지나간다 — 비회원은 권한 범위를 가질 수 없다(7.1.1). 보유 여부는 호출 전에 판정한다.
     *
     * 「본인만」 범위는 `core.permission.filter_self_scope_query` 필터로 넓힐 수 있다(7.2.3). 리스너는 「본인 소유」 조건과
     * 같은 괄호 묶음 안에서 받으므로 `orWhere…` 로 더한 조건이 바깥의 다른 조건을 풀지 않는다. 행 단위 판정
     * (`checkScopeAccess`)은 짝 필터 `core.permission.filter_self_scope_access` 가 넓힌다 — 둘을 함께 걸어야 목록과 상세가 어긋나지 않는다.
     *
     * @param  Builder  $query  Eloquent 쿼리 빌더
     * @param  string  $permission  권한 식별자
     * @param  User|null  $user  사용자 (null이면 현재 인증 사용자)
     * @return void 반환값 없음
     */
    public static function applyPermissionScope(Builder $query, string $permission, ?User $user = null): void
    {
        $user = $user ?? Auth::user();

        if (! $user) {
            return;
        }

        $effectiveScope = $user->getEffectiveScopeForPermission($permission);

        if ($effectiveScope === null) {
            return; // 전체 접근
        }

        $ownerKey = self::getOwnerKey($permission);

        if (! $ownerKey) {
            return; // owner_key 없음 → 스코프 체크 불필요
        }

        if ($effectiveScope === 'self') {
            $query->where(function (Builder $scoped) use ($ownerKey, $user, $permission): void {
                $scoped->where($ownerKey, $user->id);
                // 확장이 「본인만」 범위를 넓힌다(예: 쇼핑몰 분류 담당자의 담당 분류 상품) — 더한 조건은 이 묶음 안에만 든다.
                // 빌더를 제자리에서 고쳐야 하므로 큐로 가지 않는 필터로 발화한다(돌려준 값은 쓰지 않는다)
                HookManager::applyFilters('core.permission.filter_self_scope_query', $scoped, $permission, $user);
            });
        } elseif ($effectiveScope === 'role') {
            $myRoleIds = $user->roles()->pluck('roles.id');
            $query->whereIn($ownerKey, function ($sub) use ($myRoleIds) {
                $sub->select('user_id')
                    ->from('user_roles')
                    ->whereIn('role_id', $myRoleIds);
            });
        }
    }

    /**
     * 상세 엔드포인트의 모델에 대한 스코프 접근 권한을 체크합니다.
     *
     * **권한 보유 판정이 아니다.** 권한이 없는 사용자에게도 범위가 없으니 true 를 준다 — 반드시 보유
     * 확인(check) 뒤에 부른다. 비회원도 true 다 — 비회원은 권한 범위를 가질 수 없다(7.1.1).
     *
     * @param  Model  $model  대상 모델
     * @param  string  $permission  권한 식별자
     * @param  User|null  $user  사용자 (null이면 현재 인증 사용자)
     * @return bool 접근 허용 여부
     */
    public static function checkScopeAccess(Model $model, string $permission, ?User $user = null): bool
    {
        $user = $user ?? Auth::user();

        if (! $user) {
            return true; // 비인증 사용자는 스코프 체크 스킵 (권한 체크는 미들웨어)
        }

        $scopeData = self::getPermissionScopeData($permission);
        $resourceRouteKey = $scopeData['resource_route_key'];
        $ownerKey = $scopeData['owner_key'];

        // resource_route_key 또는 owner_key가 없으면 스코프 체크 불필요
        if (! $resourceRouteKey || ! $ownerKey) {
            return true;
        }

        $effectiveScope = $user->getEffectiveScopeForPermission($permission);

        // scope=null → 전체 접근
        if ($effectiveScope === null) {
            return true;
        }

        $resourceOwnerId = $model->{$ownerKey};

        if ($effectiveScope === 'self') {
            if ($resourceOwnerId !== null && (int) $resourceOwnerId === (int) $user->id) {
                return true;
            }

            // 목록 범위를 넓힌 확장이 행 단위 판정도 같은 기준으로 넓힌다(`core.permission.filter_self_scope_query` 의 짝)
            return HookManager::applyFilters('core.permission.filter_self_scope_access', false, $model, $permission, $user) === true;
        }

        if ($effectiveScope === 'role') {
            if ($resourceOwnerId === null) {
                return false;
            }

            $myRoleIds = $user->roles()->pluck('roles.id');

            return DB::table('user_roles')
                ->where('user_id', $resourceOwnerId)
                ->whereIn('role_id', $myRoleIds)
                ->exists();
        }

        return false;
    }

    /**
     * 스코프 접근이 허용되는 모델만 남긴 배열을 반환합니다 (정적 일괄 라우트용).
     *
     * 비회원은 전부 통과한다 — 비회원은 권한 범위를 가질 수 없다(7.1.1).
     *
     * `PermissionMiddleware` 의 스코프 검사는 라우트에서 모델이 resolve 될 때만
     * 동작합니다 — 모델이 없으면 목록 엔드포인트로 보아 건너뜁니다. 따라서
     * `{user}` 같은 파라미터가 없는 **정적 일괄 라우트**(예: `PATCH users/bulk-status`)
     * 에서는 스코프 검사가 통째로 우회됩니다. 상세 경로가 403 으로 막는 대상을
     * 일괄 경로로는 바꿀 수 있으면 그 경로가 우회로이므로, 서비스 계층에서
     * 같은 판정(`checkScopeAccess`)을 재적용해야 합니다.
     *
     * 판정은 대상별로 이뤄집니다 — 액터의 유효 스코프가 self 면 자기 소유만,
     * role 이면 같은 역할 범위까지, 미지정(글로벌)이면 전체가 통과합니다.
     *
     * @param  iterable<Model>  $models  검사 대상 모델 목록
     * @param  string  $permission  권한 식별자
     * @param  User|null  $user  사용자 (null이면 현재 인증 사용자)
     * @return array<Model> 스코프 접근이 허용된 모델 목록
     */
    public static function filterByScope(iterable $models, string $permission, ?User $user = null): array
    {
        $user = $user ?? Auth::user();

        $allowed = [];
        foreach ($models as $model) {
            if (self::checkScopeAccess($model, $permission, $user)) {
                $allowed[] = $model;
            }
        }

        return $allowed;
    }

    /**
     * Permission 스코프 데이터를 static 캐시와 함께 조회합니다.
     *
     * @param  string  $permission  권한 식별자
     * @return array{resource_route_key: string|null, owner_key: string|null}
     */
    protected static function getPermissionScopeData(string $permission): array
    {
        if (! isset(self::$permissionCache[$permission])) {
            $data = Permission::where('identifier', $permission)
                ->select('resource_route_key', 'owner_key')
                ->first();

            self::$permissionCache[$permission] = [
                'resource_route_key' => $data?->resource_route_key,
                'owner_key' => $data?->owner_key,
            ];
        }

        return self::$permissionCache[$permission];
    }
}
