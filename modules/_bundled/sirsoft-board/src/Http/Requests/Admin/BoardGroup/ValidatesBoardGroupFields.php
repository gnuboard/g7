<?php

namespace Modules\Sirsoft\Board\Http\Requests\Admin\BoardGroup;

use App\Models\Role;
use App\Models\User;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Board\Models\Board;

/**
 * 게시판 그룹 요청의 공통 규칙·메시지
 *
 * 접근 명단(회원 UUID 최대 500, 사용 중 역할 ID — 비회원 역할은 뺀다, S2), 그룹 관리자(회원 UUID), 소속 게시판(게시판 ID)의
 * 규칙을 한 곳에 둔다.
 */
trait ValidatesBoardGroupFields
{
    /**
     * 접근 명단 규칙.
     *
     * @param  bool  $required  배열 자체가 필수인지 (명단 저장 요청)
     * @return array<string, mixed> 규칙
     */
    protected function accessRules(bool $required = false): array
    {
        $presence = $required ? 'present' : 'sometimes';

        return [
            'access_user_uuids' => [$presence, 'array', 'max:500'],
            'access_user_uuids.*' => ['uuid', 'distinct', Rule::exists(User::class, 'uuid')],
            'access_role_ids' => [$presence, 'array', 'max:200'],
            'access_role_ids.*' => [
                'integer',
                'distinct',
                Rule::exists(Role::class, 'id')->where(fn ($q) => $q->where('is_active', true)->where('identifier', '!=', Role::GUEST_IDENTIFIER)),
            ],
        ];
    }

    /**
     * 그룹 관리자 규칙.
     *
     * @param  bool  $required  배열 자체가 필수인지 (관리자 저장 요청)
     * @return array<string, mixed> 규칙
     */
    protected function adminRules(bool $required = false): array
    {
        return [
            'admin_uuids' => [$required ? 'present' : 'sometimes', 'array', 'max:100'],
            'admin_uuids.*' => ['uuid', 'distinct', Rule::exists(User::class, 'uuid')],
        ];
    }

    /**
     * 소속 게시판 규칙 — 그룹에 둘 게시판 ID 전체(빠진 게시판은 그룹 해제). 변경 권한(board_groups.update 전체 범위, D3)은
     * `EnsureBoardGroupActorAbility` 가, S14·S17 은 서비스가 본다.
     *
     * @return array<string, mixed> 규칙
     */
    protected function boardRules(): array
    {
        return [
            'board_ids' => ['sometimes', 'array', 'max:1000'],
            'board_ids.*' => ['integer', 'distinct', Rule::exists(Board::class, 'id')],
        ];
    }

    /**
     * 메시지.
     *
     * @return array<string, string> 메시지
     */
    protected function groupMessages(): array
    {
        return [
            'slug.required' => __('sirsoft-board::validation.board_group.slug_required'),
            'slug.regex' => __('sirsoft-board::validation.board_group.slug_format'),
            'slug.unique' => __('sirsoft-board::validation.board_group.slug_unique'),
            'name.required' => __('sirsoft-board::validation.board_group.name_required'),
            'description.*.not_regex' => __('sirsoft-board::validation.board_group.description_no_html'),
            'access_user_uuids.max' => __('sirsoft-board::validation.board_group.access_users_max'),
            'access_role_ids.*.exists' => __('sirsoft-board::validation.board_group.access_role_invalid'),
            'board_ids.*.exists' => __('sirsoft-board::validation.board_group.board_invalid'),
        ];
    }

    /**
     * 표시 이름.
     *
     * @return array<string, string> 필드 → 표시 이름
     */
    protected function groupAttributes(): array
    {
        return [
            'slug' => __('sirsoft-board::validation.attributes.board_group.slug'),
            'name' => __('sirsoft-board::validation.attributes.board_group.name'),
            'description' => __('sirsoft-board::validation.attributes.board_group.description'),
            'display_order' => __('sirsoft-board::validation.attributes.board_group.display_order'),
            'access_user_uuids' => __('sirsoft-board::validation.attributes.board_group.access_users'),
            'access_role_ids' => __('sirsoft-board::validation.attributes.board_group.access_roles'),
            'admin_uuids' => __('sirsoft-board::validation.attributes.board_group.admins'),
            'board_ids' => __('sirsoft-board::validation.attributes.board_group.boards'),
        ];
    }
}
