<?php

namespace Modules\Sirsoft\Board\Tests\Concerns;

use App\Http\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Models\BoardType;
use Modules\Sirsoft\Board\Services\BoardGroupService;
use Modules\Sirsoft\Board\Services\BoardPermissionService;
use Modules\Sirsoft\Board\Support\BoardGroupAccess;

/**
 * 게시판 그룹 시험 공통 준비 — 권한 행이 있는 게시판, 서비스로 만든 그룹, 최고 관리자·일반 회원.
 *
 * 게시판은 모델로 만들고 권한 행은 `ensureBoardPermissions` 로 만든다 — 그룹 역할 주입(S6)이 그 행에 붙기 때문이다.
 * 그룹은 서비스로 만들어야 그룹 관리자 역할이 함께 생긴다. 서비스의 권한 상한(S17)은 로그인한 액터를 보므로
 * 최고 관리자로 로그인한 상태에서 만든다.
 */
trait BuildsBoardGroups
{
    /**
     * 그룹을 만들고 게시판을 넣는 액터(최고 관리자) — 시험마다 한 명만 만든다
     */
    protected ?User $superAdminForGroups = null;

    /**
     * 최고 관리자를 만듭니다.
     *
     * @return User 최고 관리자
     */
    protected function makeSuperAdmin(): User
    {
        // 권한 미들웨어는 최고 관리자도 역할 부여로 판정한다 — 시험 DB 에는 설치 때 생기는 모듈 권한 행이 없으므로
        // 그룹·게시판 관리 권한을 admin 역할에 붙인다
        $user = $this->createAdminUser([
            'sirsoft-board.board_groups.read',
            'sirsoft-board.board_groups.create',
            'sirsoft-board.board_groups.update',
            'sirsoft-board.board_groups.delete',
            'sirsoft-board.boards.read',
            'sirsoft-board.boards.create',
            'sirsoft-board.boards.update',
            'sirsoft-board.boards.delete',
        ]);
        $user->forceFill(['is_super' => true])->save();

        return $user->fresh();
    }

    /**
     * 일반 회원(user 역할)을 만듭니다.
     *
     * @return User 회원
     */
    protected function makeMember(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('identifier', 'user')->value('id'));

        return $user;
    }

    /**
     * 권한 행이 있는 게시판을 만들고 일반 회원·비회원에게 글 읽기를 줍니다.
     *
     * `$guestRead = false` 면 비회원의 글 읽기 연결을 걷는다 — 기본 권한 생성(ensureBoardPermissions)이 비회원에게
     * 읽기를 주므로, 주지 않는 것만으로는 비회원이 여전히 읽는다.
     *
     * @param  string  $slug  게시판 slug
     * @param  array<string, mixed>  $attributes  추가 속성
     * @param  bool  $guestRead  비회원에게도 읽기를 줄지 (false 면 비회원 읽기를 확실히 막는다)
     * @return Board 게시판
     */
    protected function makeBoard(string $slug, array $attributes = [], bool $guestRead = true): Board
    {
        BoardType::firstOrCreate(
            ['slug' => 'basic'],
            ['name' => ['ko' => '기본', 'en' => 'Basic'], 'is_active' => true, 'is_default' => true]
        );

        $board = Board::factory()->create(['slug' => $slug] + $attributes);
        app(BoardPermissionService::class)->ensureBoardPermissions($board);
        $this->grantUserRoleBoardPermissions($board, ['posts.read']);

        $guest = Role::where('identifier', 'guest')->first();
        $permission = Permission::where('identifier', "sirsoft-board.{$slug}.posts.read")->first();
        if ($guest && $permission) {
            $guestRead
                ? $guest->permissions()->syncWithoutDetaching([$permission->id])
                : $guest->permissions()->detach($permission->id);
        }

        PermissionMiddleware::clearGuestRoleCache();

        return $board->refresh();
    }

    /**
     * 서비스로 그룹을 만듭니다 (그룹 관리자 역할 포함). 액터는 최고 관리자다.
     *
     * @param  string  $slug  그룹 slug
     * @param  array<string, mixed>  $data  추가 입력 (use_access_restriction·access_user_uuids·access_role_ids·admin_uuids)
     * @return BoardGroup 그룹
     */
    protected function makeGroup(string $slug, array $data = []): BoardGroup
    {
        $previous = Auth::user();
        Auth::setUser($this->superAdminForGroups ??= $this->makeSuperAdmin());

        $group = app(BoardGroupService::class)->create($data + [
            'slug' => $slug,
            'name' => ['ko' => $slug.' 그룹', 'en' => $slug.' group'],
        ]);

        $this->restoreActor($previous);

        BoardGroupAccess::flush();

        return $group->refresh();
    }

    /**
     * 게시판을 그룹에 넣습니다 (서비스 경로 — 그룹 역할 주입 포함).
     *
     * @param  Board  $board  게시판
     * @param  BoardGroup|null  $group  넣을 그룹 (null 이면 뺀다)
     * @return Board 갱신된 게시판
     */
    protected function putBoardInGroup(Board $board, ?BoardGroup $group): Board
    {
        $previous = Auth::user();
        Auth::setUser($this->superAdminForGroups ??= $this->makeSuperAdmin());

        app(BoardGroupService::class)->changeBoardGroup($board, $board->board_group_id, $group?->id);
        $board->forceFill(['board_group_id' => $group?->id])->save();

        $this->restoreActor($previous);

        BoardGroupAccess::flush();

        return $board->refresh();
    }

    /**
     * 그룹 준비 전에 로그인해 있던 액터로 되돌립니다 (비회원이었으면 로그아웃).
     *
     * @param  User|null  $previous  준비 전 액터
     * @return void 반환값 없음
     */
    private function restoreActor(?User $previous): void
    {
        if ($previous !== null) {
            Auth::setUser($previous);

            return;
        }

        Auth::forgetUser();
        Auth::guard('sanctum')->forgetUser();
    }
}
