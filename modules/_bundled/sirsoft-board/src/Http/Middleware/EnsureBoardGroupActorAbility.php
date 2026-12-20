<?php

namespace Modules\Sirsoft\Board\Http\Middleware;

use App\Helpers\ResponseHelper;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Services\BoardGroupService;
use Symfony\Component\HttpFoundation\Response;

/**
 * 게시판 그룹 쓰기 라우트의 액터 능력 미들웨어 (계획 D3·C-3)
 *
 * 라우트의 `permission:` 미들웨어는 권한 식별자와 범위까지만 본다. 그룹 관리자(D3)는 같은 권한을 받고도
 * 명단만 고칠 수 있고, 그룹 관리자 지정·게시판의 소속 그룹 변경은 `board_groups.update` 를 **전체 범위**로
 * 가진 액터만 한다. 그 판정은 요청 본문(바꾸려는 칸)에 따라 달라 권한 식별자로 나타낼 수 없어 이 미들웨어가 한다
 * — FormRequest 의 `authorize()` 는 항상 true 로 둔다(규정: docs/backend/validation.md 「권한 체크 방식」).
 *
 * 부착은 모듈 `getMiddleware()` 선언(코어 self-gate, api 그룹 after_core)이다. 능력은 라우트 이름으로 고른다
 * ({@see self::ABILITIES}). 라우트의 `auth:sanctum` 보다 먼저 돌 수 있어 토큰이 있으면 여기서 회원을 풀고,
 * 회원이 없으면 그대로 넘겨 인증 미들웨어가 401 을 내게 한다. 거부 응답은 권한 미들웨어 거부와 같은 403 이다.
 */
class EnsureBoardGroupActorAbility
{
    /**
     * 라우트 이름 → 능력.
     *
     * - `access` : 그룹의 접근 명단·제한을 고칠 수 있는가 (`canManageAccess($group)`)
     * - `admins` : 그룹 관리자를 지정할 수 있는가 (`canManageAdmins()`)
     * - `update_members` : 그룹 정보 저장(`PUT /{group}`)이 함께 싣는 명단을 본다 — `admin_uuids` 가 있으면 `admins`,
     *   `access_user_uuids`·`access_role_ids` 가 있으면 `access` 와 같게 본다(계획 D-2: 명단 저장은 전체 범위 수정 또는 그 그룹의 관리자)
     *   `board_ids` 가 지금 소속과 **다르면** `canChangeBoardGroup()`(D3: 그룹 화면 「소속 게시판」 카드도 게시판의 소속 그룹 변경이다)
     * - `store_members` : 새 그룹 저장(`POST /`)이 비어 있지 않은 `board_ids` 를 실으면 `canChangeBoardGroup()`
     * - `board_group_change` : 게시판의 `board_group_id` 를 **다른 값으로** 바꾸는 요청이면 `canChangeBoardGroup()` (같은 값 재전송은 변경이 아니다)
     *
     * @var array<string, string>
     */
    public const ABILITIES = [
        'api.modules.sirsoft-board.admin.board-groups.store' => 'store_members',
        'api.modules.sirsoft-board.admin.board-groups.update' => 'update_members',
        'api.modules.sirsoft-board.admin.board-groups.access' => 'access',
        'api.modules.sirsoft-board.admin.board-groups.admins' => 'admins',
        'api.modules.sirsoft-board.admin.boards.update' => 'board_group_change',
    ];

    /**
     * @param  BoardGroupService  $groupService  그룹 능력 판정 서비스
     */
    public function __construct(private readonly BoardGroupService $groupService) {}

    /**
     * 액터가 이 요청의 능력을 갖지 못하면 403 으로 끝냅니다.
     *
     * @param  Request  $request  HTTP 요청
     * @param  Closure  $next  다음 미들웨어
     * @return Response HTTP 응답
     */
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $ability = $route instanceof Route ? (self::ABILITIES[$route->getName()] ?? null) : null;
        if ($ability === null) {
            return $next($request);
        }

        // 라우트의 auth:sanctum 보다 먼저 돌 수 있다 — 토큰이 있으면 여기서 회원을 풀고, 없으면 인증 미들웨어가 401 을 낸다
        $user = Auth::user() ?? Auth::guard('sanctum')->user();
        if (! $user instanceof User) {
            return $next($request);
        }

        if ($this->allows($request, $route, $ability, $user)) {
            return $next($request);
        }

        return ResponseHelper::forbidden('auth.permission_denied');
    }

    /**
     * 능력별로 판정합니다.
     *
     * @param  Request  $request  HTTP 요청
     * @param  Route  $route  현재 라우트
     * @param  string  $ability  능력 이름
     * @param  User  $user  요청 회원
     * @return bool 통과면 true
     */
    private function allows(Request $request, Route $route, string $ability, User $user): bool
    {
        return match ($ability) {
            'access' => ($group = $this->routeGroup($route)) instanceof BoardGroup
                && $this->groupService->canManageAccess($group, $user),
            'admins' => $this->groupService->canManageAdmins($user),
            'update_members' => (! $request->has('admin_uuids') || $this->groupService->canManageAdmins($user))
                && (! ($request->has('access_user_uuids') || $request->has('access_role_ids'))
                    || (($group = $this->routeGroup($route)) instanceof BoardGroup && $this->groupService->canManageAccess($group, $user)))
                && (! $this->changesGroupBoards($request, $route) || $this->groupService->canChangeBoardGroup($user)),
            'store_members' => ! $this->requestedBoardIds($request) || $this->groupService->canChangeBoardGroup($user),
            'board_group_change' => ! $this->changesBoardGroup($request, $route) || $this->groupService->canChangeBoardGroup($user),
            default => false,
        };
    }

    /**
     * 라우트의 그룹을 얻습니다(바인딩 전이면 id 로 찾는다).
     *
     * @param  Route  $route  현재 라우트
     * @return BoardGroup|null 그룹
     */
    private function routeGroup(Route $route): ?BoardGroup
    {
        $value = $route->parameter('board_group');

        return $value instanceof BoardGroup ? $value : (is_numeric($value) ? BoardGroup::query()->find((int) $value) : null);
    }

    /**
     * 요청이 싣는 소속 게시판 ID (정수, 중복 제거·정렬). 싣지 않았으면 빈 배열.
     *
     * @param  Request  $request  HTTP 요청
     * @return array<int, int> 게시판 ID
     */
    private function requestedBoardIds(Request $request): array
    {
        $ids = array_map('intval', array_filter((array) $request->input('board_ids', []), 'is_numeric'));
        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }

    /**
     * 그룹 수정 요청의 `board_ids` 가 지금 소속 게시판과 다른지 봅니다 (같은 목록 재전송은 변경이 아니다).
     *
     * @param  Request  $request  HTTP 요청
     * @param  Route  $route  현재 라우트
     * @return bool 다르면 true
     */
    private function changesGroupBoards(Request $request, Route $route): bool
    {
        if (! $request->has('board_ids')) {
            return false;
        }

        $group = $this->routeGroup($route);
        if (! $group instanceof BoardGroup) {
            return true;
        }

        $current = $group->boards()->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();

        return $this->requestedBoardIds($request) !== $current;
    }

    /**
     * 게시판의 소속 그룹을 다른 값으로 바꾸는 요청인지 봅니다.
     *
     * @param  Request  $request  HTTP 요청
     * @param  Route  $route  현재 라우트
     * @return bool 바꾸면 true
     */
    private function changesBoardGroup(Request $request, Route $route): bool
    {
        if (! $request->has('board_group_id')) {
            return false;
        }

        // 바인딩 전이면 Board::resolveRouteBinding 과 같은 규칙(숫자면 id, 아니면 slug)으로 찾는다
        $value = $route->parameter('board');
        $board = $value instanceof Board
            ? $value
            : (is_numeric($value) ? Board::query()->find((int) $value) : Board::query()->where('slug', (string) $value)->first());
        $current = $board?->board_group_id;
        $requested = $request->input('board_group_id');
        $requested = ($requested === null || $requested === '') ? null : (int) $requested;

        return $requested !== ($current !== null ? (int) $current : null);
    }
}
