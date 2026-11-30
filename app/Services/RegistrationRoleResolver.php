<?php

namespace App\Services;

use App\Contracts\Repositories\RoleRepositoryInterface;
use App\Enums\PermissionType;
use App\Models\Role;
use Illuminate\Support\Collection;

/**
 * 새 회원이 받을 역할을 정합니다 (환경설정 > 보안 > 회원가입 > 「가입 시 추가로 줄 역할」).
 *
 * 새 회원은 언제나 기본 역할 `user` 를 받고, 운영자가 고른 역할을 함께 받는다(기본 「없음」 = 종전 동작). 고를 수 있는
 * 역할은 관리자 권한이 하나도 없는 활성 역할뿐이다 — 저장 검증·화면 후보·가입 시점 판정이 모두 이 클래스 하나를 쓴다.
 * 고른 역할이 나중에 삭제·비활성·관리자 권한 추가로 후보에서 빠지면 새 회원은 `user` 만 받는다(역할 화면은 막지 않는다).
 *
 * 공개·소셜·SSO·SCIM 가입(`AuthService::register()`)과 관리자 회원 추가(역할을 고르지 않았을 때)가 같은 결과를 쓴다.
 * 추가 역할은 관리자 권한이 없으므로 권한 상한 검사에서 `user` 처럼 면제한다(`PermissionEscalationGuard`).
 *
 * @since 7.2.2
 */
class RegistrationRoleResolver
{
    /** 설정 키 */
    public const SETTING_KEY = 'security.registration_extra_role';

    /** 기본 역할 식별자 */
    public const BASE_ROLE = 'user';

    /** 추가 역할로 고를 수 없는 시스템 역할 */
    private const EXCLUDED = ['user', 'guest'];

    /**
     * @param  RoleRepositoryInterface  $roles  역할 저장소
     */
    public function __construct(
        private RoleRepositoryInterface $roles,
    ) {}

    /**
     * 추가 역할 후보를 반환합니다 — 활성이고, `user`·`guest` 가 아니며, 관리자 권한이 하나도 없는 역할.
     *
     * @return Collection<int, Role> 후보 역할
     */
    public function candidates(): Collection
    {
        return collect($this->roles->getActiveRoles())
            ->reject(fn (Role $role) => in_array($role->identifier, self::EXCLUDED, true))
            ->filter(fn (Role $role) => self::hasNoAdminPermission($role))
            ->values();
    }

    /**
     * 후보 식별자 목록을 반환합니다 (저장 검증용).
     *
     * @return array<int, string> 식별자
     */
    public function candidateIdentifiers(): array
    {
        return $this->candidates()->pluck('identifier')->all();
    }

    /**
     * 설정에 고른 역할 식별자를 반환합니다 (없으면 빈 문자열).
     *
     * @return string 식별자
     */
    public function selectedIdentifier(): string
    {
        $value = g7_core_settings(self::SETTING_KEY, '');

        return is_string($value) ? trim($value) : '';
    }

    /**
     * 지금 쓸 수 있는 추가 역할을 반환합니다 (고르지 않았거나 후보에서 빠졌으면 null).
     *
     * @return Role|null 추가 역할
     */
    public function extraRole(): ?Role
    {
        $selected = $this->selectedIdentifier();

        if ($selected === '') {
            return null;
        }

        return $this->candidates()->first(fn (Role $role) => $role->identifier === $selected);
    }

    /**
     * 새 회원에게 붙일 역할 ID 목록을 반환합니다 — `[user, 추가 역할?]`.
     *
     * `user` 역할이 없으면 빈 목록이다(종전과 같은 방어 — 역할 없이 만든다).
     *
     * @return array<int, int> 역할 ID
     */
    public function roleIdsForNewMember(): array
    {
        $base = $this->roles->findByIdentifier(self::BASE_ROLE);

        if ($base === null) {
            return [];
        }

        $ids = [(int) $base->id];
        $extra = $this->extraRole();

        if ($extra !== null) {
            $ids[] = (int) $extra->id;
        }

        return $ids;
    }

    /**
     * 권한 상한 검사에서 면제할 역할 ID 목록을 반환합니다 (`user` + 쓸 수 있는 추가 역할).
     *
     * @return array<int, int> 역할 ID
     */
    public function escalationExemptRoleIds(): array
    {
        return $this->roleIdsForNewMember();
    }

    /**
     * 설정 화면 경고용 상태를 반환합니다.
     *
     * @return array{selected: string, usable: bool, name: string|null} 고른 식별자, 쓸 수 있는지, 표시 이름
     */
    public function status(): array
    {
        $selected = $this->selectedIdentifier();

        if ($selected === '') {
            return ['selected' => '', 'usable' => true, 'name' => null];
        }

        $usable = $this->extraRole() !== null;
        $role = $this->roles->findByIdentifier($selected);

        return [
            'selected' => $selected,
            'usable' => $usable,
            'name' => $role?->getLocalizedName() ?? $selected,
        ];
    }

    /**
     * 화면 선택 목록을 반환합니다.
     *
     * @return array<int, array{identifier: string, name: string}> 후보
     */
    public function options(): array
    {
        return $this->candidates()
            ->map(fn (Role $role) => ['identifier' => (string) $role->identifier, 'name' => (string) $role->getLocalizedName()])
            ->values()
            ->all();
    }

    /**
     * 역할에 관리자 권한이 하나도 없는지 판정합니다.
     *
     * @param  Role  $role  역할
     * @return bool 관리자 권한이 없으면 true
     */
    private static function hasNoAdminPermission(Role $role): bool
    {
        return ! $role->permissions->contains(
            fn ($permission) => ($permission->type instanceof PermissionType ? $permission->type : PermissionType::tryFrom((string) $permission->type)) === PermissionType::Admin
        );
    }
}
