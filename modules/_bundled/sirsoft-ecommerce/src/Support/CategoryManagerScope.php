<?php

namespace Modules\Sirsoft\Ecommerce\Support;

use App\Helpers\PermissionHelper;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\Product;

/**
 * 분류 담당 회원 범위 — 그누보드5 분류 담당 회원(`ca_mb_id`) 대응.
 *
 * 상품·주문 권한을 「본인만」 범위로 받은 관리자는 자기 상품(상품 권한의 소유 기준 `created_by`)·자기 주문에 더해
 * **담당 분류와 그 하위 분류에 연결된 상품**, 그리고 **그 상품이 든 주문**(주문 상품 줄 기준)까지 보고 고친다.
 * 「전체」 범위는 바뀌지 않는다(이미 전부 본다). 「소유 역할」 범위도 넓히지 않는다(코어 훅이 「본인만」 갈래에서만 부른다).
 *
 * 넓히는 권한은 보기와 수정뿐이다(`READ_UPDATE`). 삭제·등록은 넓히지 않는다 — 담당자에게 남의 상품을 지울 권한까지 주지 않는다.
 * 클레임은 클레임 권한 범위와 주문 조회 범위의 교집합으로 거르므로(`ClaimScopePermissions`) 클레임 권한도 같은 기준으로 넓힌다 —
 * 보기·상태 변경·금액 수정까지다. 접수(등록)와 환불 실행은 넓히지 않는다.
 *
 * 목록 범위(`core.permission.filter_self_scope_query`)와 행 판정(`core.permission.filter_self_scope_access`)이 같은 기준을 쓴다 —
 * 하나만 넓히면 목록에 보이는 상품을 열 수 없거나, 목록에 없는 상품을 주소로 열 수 있게 된다.
 */
class CategoryManagerScope
{
    /** 넓히는 상품 권한 */
    public const PRODUCT_PERMISSIONS = [
        'sirsoft-ecommerce.products.read',
        'sirsoft-ecommerce.products.update',
    ];

    /** 넓히는 주문 권한 — 클레임 권한도 주문을 대상으로 판정한다 */
    public const ORDER_PERMISSIONS = [
        'sirsoft-ecommerce.orders.read',
        'sirsoft-ecommerce.orders.update',
        'sirsoft-ecommerce.claims.read',
        'sirsoft-ecommerce.claims.update-status',
        'sirsoft-ecommerce.claims.update-amounts',
    ];

    /** 담당 회원을 바꿀 수 있는 사람의 기준 권한 — 이 권한을 「전체」 범위로 가진 관리자만 담당자를 지정한다 */
    public const ASSIGN_PERMISSION = 'sirsoft-ecommerce.products.update';

    /** @var array<int, array<int, int>> 요청 안 회원별 담당 분류 ID(하위 포함) */
    private static array $memo = [];

    /**
     * 「본인만」 목록 범위를 넓힙니다. 받은 쿼리는 코어가 「본인 소유」 조건과 함께 괄호로 묶은 안쪽이다.
     *
     * @param  Builder  $scoped  「본인만」 조건 묶음
     * @param  string  $permission  권한 식별자
     * @param  User  $user  대상 관리자
     * @return void 쿼리를 제자리에서 고친다
     */
    public static function extendQuery(Builder $scoped, string $permission, User $user): void
    {
        $isProduct = in_array($permission, self::PRODUCT_PERMISSIONS, true);
        $isOrder = in_array($permission, self::ORDER_PERMISSIONS, true);

        if (! $isProduct && ! $isOrder) {
            return;
        }

        $categoryIds = self::managedCategoryIds($user);

        if ($categoryIds === []) {
            return;
        }

        $table = $scoped->getModel()->getTable();
        $productIds = fn ($sub) => $sub->select('product_id')->from('ecommerce_product_categories')->whereIn('category_id', $categoryIds);

        if ($isProduct && $scoped->getModel() instanceof Product) {
            $scoped->orWhereIn($table.'.id', $productIds);
        } elseif ($isOrder && $scoped->getModel() instanceof Order) {
            $scoped->orWhereIn($table.'.id', fn ($sub) => $sub->select('order_id')->from('ecommerce_order_options')->whereIn('product_id', $productIds));
        }
    }

    /**
     * 「본인만」 행 판정을 넓힙니다 — 소유 기준으로 막힌 상품·주문이 담당 분류에 걸리면 허용한다.
     *
     * @param  bool  $allowed  앞선 판정
     * @param  Model  $model  대상 행
     * @param  string  $permission  권한 식별자
     * @param  User  $user  대상 관리자
     * @return bool 허용 여부
     */
    public static function allows(bool $allowed, Model $model, string $permission, User $user): bool
    {
        if ($allowed) {
            return true;
        }

        if ($model instanceof Product && in_array($permission, self::PRODUCT_PERMISSIONS, true)) {
            $productIds = [$model->getKey()];
        } elseif ($model instanceof Order && in_array($permission, self::ORDER_PERMISSIONS, true)) {
            $productIds = DB::table('ecommerce_order_options')->where('order_id', $model->getKey())->pluck('product_id')->all();
        } else {
            return false;
        }

        $categoryIds = self::managedCategoryIds($user);

        if ($categoryIds === [] || $productIds === []) {
            return false;
        }

        return DB::table('ecommerce_product_categories')
            ->whereIn('product_id', $productIds)
            ->whereIn('category_id', $categoryIds)
            ->exists();
    }

    /**
     * 회원이 담당하는 분류 ID — 담당 분류와 그 하위 분류 전부.
     *
     * @param  User  $user  대상 회원
     * @return array<int, int> 분류 ID 목록
     */
    public static function managedCategoryIds(User $user): array
    {
        $key = (int) $user->getKey();

        if (array_key_exists($key, self::$memo)) {
            return self::$memo[$key];
        }

        $assigned = DB::table('ecommerce_category_managers as m')
            ->join('ecommerce_categories as c', 'c.id', '=', 'm.category_id')
            ->where('m.user_id', $key)
            ->get(['c.id', 'c.path']);

        if ($assigned->isEmpty()) {
            return self::$memo[$key] = [];
        }

        // 하위 분류 — path 는 조상부터 자기까지의 ID 를 「/」로 이은 값이다
        $ids = DB::table('ecommerce_categories')
            ->where(function ($q) use ($assigned): void {
                foreach ($assigned as $row) {
                    $q->orWhere('id', $row->id)->orWhere('path', 'like', $row->path.'/%');
                }
            })
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        return self::$memo[$key] = $ids;
    }

    /**
     * 담당 회원을 바꿀 수 있는가 — 상품 수정 권한을 「전체」 범위로 가진 관리자만.
     *
     * 담당자 지정은 데이터 범위를 넓히는 일이라, 범위가 좁은 관리자(또는 분류 권한만 있는 관리자)가 자기를 담당자로
     * 넣어 남의 상품을 보게 되는 길을 막는다.
     *
     * @param  User|null  $user  대상 회원
     * @return bool 지정 가능 여부
     */
    public static function canAssign(?User $user): bool
    {
        return $user !== null
            && $user->hasPermission(self::ASSIGN_PERMISSION)
            && PermissionHelper::getEffectiveScope(self::ASSIGN_PERMISSION, $user) === null;
    }

    /**
     * 보낸 담당 회원 목록이 지금 목록과 다른가 (순서·중복 무시).
     *
     * @param  array<int, mixed>  $submitted  보낸 회원 UUID
     * @param  array<int, string>  $current  지금 회원 UUID
     * @return bool 다르면 true
     */
    public static function changes(array $submitted, array $current): bool
    {
        $normalize = fn (array $uuids): array => collect($uuids)->map(fn ($uuid): string => strtolower((string) $uuid))->unique()->sort()->values()->all();

        return $normalize($submitted) !== $normalize($current);
    }

    /**
     * 요청 안 기억을 비웁니다 — 담당자를 바꾼 뒤 같은 요청 안의 판정이 옛 값을 쓰지 않게.
     *
     * @return void 반환값 없음
     */
    public static function flush(): void
    {
        self::$memo = [];
    }
}
