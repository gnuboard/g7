<?php

namespace App\Services;

use App\Contracts\Repositories\RoleRepositoryInterface;
use App\Contracts\Repositories\UserRepositoryInterface;
use App\DisplayName\DisplayNameChoicePolicy;
use App\DisplayName\DisplayNameKindRegistry;
use App\DisplayName\DisplayNameResolver;
use App\Enums\PasswordChangeSource;
use App\Enums\UserStatus;
use App\Exceptions\Auth\PasswordAuthDisallowedException;
use App\Exceptions\CannotDeleteSelfException;
use App\Exceptions\CannotDeleteSuperAdminException;
use App\Exceptions\CannotModifySuperAdminException;
use App\Exceptions\PermissionEscalationException;
use App\Extension\HookManager;
use App\Fields\Contracts\FieldTypeInterface;
use App\Fields\FieldContext;
use App\Fields\FieldRegistry;
use App\Fields\FieldSet;
use App\Fields\FieldValueService;
use App\Helpers\InlineMediaPolicy;
use App\Helpers\PermissionHelper;
use App\Helpers\TimezoneHelper;
use App\Models\ActivityLog;
use App\Models\Attachment;
use App\Models\FieldDefinition;
use App\Models\User;
use App\Services\Auth\PasswordAuthPolicyService;
use App\Support\LocalizedValue;
use App\Support\PermissionEscalationGuard;
use App\Support\UserGradeGuard;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class UserService
{
    /** 관리자 회원 목록 검색 대상에서 운영자 추가 항목을 가리키는 접두 — `custom:{항목 키}` */
    public const CUSTOM_SEARCH_PREFIX = 'custom:';

    /**
     * 사용자 서비스를 생성합니다.
     *
     * @param  UserRepositoryInterface  $userRepository  사용자 저장소
     * @param  RoleRepositoryInterface  $roleRepository  역할 저장소
     * @param  AttachmentService  $attachmentService  첨부파일 서비스 (아바타 정리)
     * @param  PermissionEscalationGuard  $escalationGuard  역할 부여 상한 가드
     * @param  PasswordChangeService  $passwordChangeService  비밀번호 변경 기록 서비스
     * @param  SearchHistoryService  $searchHistoryService  최근 검색어 서비스 (탈퇴·삭제 시 명시 삭제)
     */
    public function __construct(
        private UserRepositoryInterface $userRepository,
        private RoleRepositoryInterface $roleRepository,
        private AttachmentService $attachmentService,
        private PermissionEscalationGuard $escalationGuard,
        private PasswordChangeService $passwordChangeService,
        private SearchHistoryService $searchHistoryService
    ) {}

    /**
     * 필터링된 사용자 목록을 페이지네이션으로 조회합니다.
     *
     * 확장이 회원 목록 필터를 더하는 두 훅을 여기서 발화한다(저장소 계층에는 훅을 들이지 않는다).
     * - `core.user.filter_list_params` — 파라미터 정규화·기본값
     * - `core.user.list_query_extensions` — `fn(Builder $q, array $filters)` 클로저 목록. 저장소가
     *   코어 조건을 다 건 뒤 차례로 적용한다. 확장 값은 `$filters['ext'][확장id][키]` 에 있다.
     *
     * @param  array  $filters  필터 조건 배열
     * @return LengthAwarePaginator 페이지네이션된 사용자 목록
     */
    public function getPaginatedUsers(array $filters = []): LengthAwarePaginator
    {
        $filters = HookManager::applyFilters('core.user.filter_list_params', $filters);
        $extensions = HookManager::applyFilters('core.user.list_query_extensions', [], $filters);

        // 운영자 추가 항목 검색(`custom:{키}`) — 저장소가 항목 ID 로 값 테이블을 찾도록 키와 ID 의 대응을 넘긴다.
        $filters['custom_search_definitions'] = $this->searchableCustomFields();

        // 「필수 항목 미입력」 필터 — 어느 항목이 비었는지 볼 대상을 저장소에 넘긴다.
        if (filter_var($filters['required_missing'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $filters['required_missing_spec'] = app(RequiredFieldsChecker::class)->querySpec();
        }

        $result = $this->userRepository->getPaginatedUsers(
            $filters,
            is_array($extensions) ? array_values(array_filter($extensions, 'is_callable')) : []
        );

        HookManager::doAction('core.user.after_list', $result->total());

        return $result;
    }

    /**
     * 새로운 사용자를 생성합니다.
     *
     * @param  array  $data  사용자 생성 데이터
     * @return User 생성된 사용자 모델
     *
     * @throws ValidationException 생성 실패 시
     */
    public function createUser(array $data): User
    {
        try {
            // 원본 데이터 보관 (after_create 훅에서 사용) — 비밀번호 원문은 뺀다: 큐 구독자마다 작업 표에 사본이 남고
            // 읽는 구독자가 없다(공개 #138 후속 — 설계 결정, 회원가입 훅과 같은 방식)
            $originalData = Arr::except($data, ['password', 'password_confirmation']);

            // Before 훅: 데이터 검증/전처리
            HookManager::doAction('core.user.before_create', $data);

            // Filter 훅: 모듈이 자신의 데이터를 추출하고 코어 데이터에서 제거
            $requestedSuper = $data['is_super'] ?? null;
            $data = HookManager::applyFilters('core.user.filter_create_data', $data);

            // 최고관리자 지정은 요청한 값만 따른다 — 확장 필터가 끼워 넣은 `is_super` 는 되돌린다(7.2.0)
            $data = $this->revertInjectedSuperFlag($data, $requestedSuper, 'core.user.filter_create_data', null);

            // 「비밀번호 없이 만들기」 — 외부 인증(회사 계정)으로만 로그인할 회원을 미리 만든다(7.2.0). 검증이 비밀번호를 금지했다.
            $withoutPassword = (bool) ($data['create_without_password'] ?? false);
            unset($data['create_without_password']);

            // 비밀번호 해싱
            if ($withoutPassword) {
                $data['password'] = null;
            } elseif (isset($data['password'])) {
                $data['password'] = Hash::make($data['password']);
            }

            // 비밀번호 만료 설정을 비워 보내면 저장하지 않는다 — 컬럼은 NOT NULL 기본 'inherit' 이고, null 은 "바꾸지 않음" 이다.
            if (array_key_exists('password_expiry_policy', $data) && $data['password_expiry_policy'] === null) {
                unset($data['password_expiry_policy']);
            }

            // 역할 처리: roles 객체 배열이 오면 role_ids로 변환
            $roleIds = null;
            if (isset($data['role_ids'])) {
                $roleIds = $data['role_ids'];
                unset($data['role_ids']);
            } elseif (isset($data['roles']) && is_array($data['roles'])) {
                $roleIds = collect($data['roles'])->pluck('id')->filter()->toArray();
            }
            unset($data['roles']);

            // 역할 할당: 요청 역할이 없으면 기본 역할('user')과 가입 추가 역할을 자동 배정하고, 요청 역할이
            // 있으면 액터 상한(ceiling) 검사만 받는다.
            //
            // 역할 부여는 "사용자 관리"(core.users.create — 이 경로는 라우트에서 이미 강제됨)의
            // 일부이지, "역할 정의 수정"(core.permissions.update — 역할에 권한을 가감하는 권한)을
            // 요구하지 않는다. 권한 상승 방지는 오직 상한(ceiling)이 담당한다: 액터가 보유하지
            // 않았거나 자신의 범위보다 넓은 권한을 담은 역할은 부여할 수 없다(KVE-2026-1919).
            // 신규 사용자는 기존 역할이 없으므로 요청 역할 전부가 새로 부여되는 역할이다.
            if ($roleIds === null || count($roleIds) === 0) {
                // 역할을 고르지 않았으면 가입과 같게 기본 역할 'user' + 「가입 시 추가로 줄 역할」(7.2.2)
                $defaultRoleIds = app(RegistrationRoleResolver::class)->roleIdsForNewMember();
                $roleIds = $defaultRoleIds !== [] ? $defaultRoleIds : null;
            } else {
                $this->escalationGuard->assertRoleAssignmentWithinActorCeiling($roleIds);
            }

            // 상태에 딸린 시각 컬럼을 생성 시점에도 채운다 — 검증은 Enum 전체를 허용하므로
            // (`Rule::in(UserStatus::values())`) 관리자가 `status=dormant` 로 바로 만들 수 있다.
            // 그때 `dormant_at` 이 비어 있으면 휴면 후 탈퇴 전환이 기준점을 잃어(그 쿼리가
            // `whereNotNull('dormant_at')` 이다) 그 회원만 영원히 전환되지 않는다.
            // 수정 경로(`updateUser`)·일괄 경로(`bulkUpdateStatus`)·로그인 해제 경로
            // (`AuthService::restoreDormantAccount()`)와 **같은 한 곳**(`transitionTimestamps()`)
            // 을 읽는다. 탈퇴 상태로의 직접 생성은 익명화·훅을 건너뛰므로 시각만 맞춰 둔다.
            $statusEnum = isset($data['status']) ? UserStatus::tryFrom((string) $data['status']) : null;

            if ($statusEnum !== null) {
                $data = array_merge($data, $statusEnum->transitionTimestamps());
            }

            // 회원 항목 — 컬럼이 아닌 항목(운영자 추가 항목, 확장 핸들러 항목)의 값을 회원 행 데이터에서 떼어 낸다.
            // 확장 필터와 「비밀번호 없이 만들기」 처리가 끝난 뒤의 데이터에서 뗀다.
            $fieldContext = new FieldContext(FieldContext::SURFACE_ADMIN_CREATE, actor: Auth::user() instanceof User ? Auth::user() : null);
            [$data, $fieldValues] = $this->extractMemberFieldValues($data, $fieldContext);

            // 닉네임 정책 — 통과하면 비교용 정규화 값과 중복 키를 함께 저장한다(요청을 거치지 않은 호출은 여기서 걸린다).
            [$data] = app(NicknamePolicyService::class)->apply(null, $data, $fieldContext->surface, $fieldContext->actor);

            // 회원 행과 항목 값은 함께 저장되거나 함께 취소된다.
            $user = DB::transaction(function () use ($data, $fieldValues, $fieldContext) {
                $user = $this->userRepository->create($data);
                $this->storeMemberFieldValues($user, $fieldValues, $fieldContext);

                return $user;
            });

            // 관리자가 정해 준 비밀번호 — 변경일을 남기고 다음 로그인 때 회원이 바꾸도록 표시한다(D11).
            $this->passwordChangeService->initializeNewUser($user, PasswordChangeSource::AdminCreate);

            // 역할 동기화
            $roleSync = null;
            if ($roleIds !== null && count($roleIds) > 0) {
                $roleSync = $user->roles()->sync($roleIds);
                $user->flushPermissionCaches();
            }

            // After 훅: 사용자 객체와 원본 데이터 전달
            HookManager::doAction('core.user.after_create', $user, $originalData);

            // 권한 부여 기록(D23) — 새 회원에게 붙은 역할과 최고관리자 지정을 별도 훅으로 알린다.
            $this->dispatchRoleChange($user, $roleSync, false, 'create');

            return $user->fresh(['modules', 'plugins', 'menus', 'roles']);
        } catch (Exception $e) {
            if ($e instanceof ValidationException) {
                throw $e;
            }

            // 권한 상승 상한 위반은 그대로 전파해 컨트롤러가 403 으로 매핑하도록 한다.
            if ($e instanceof PermissionEscalationException) {
                throw $e;
            }

            // 판정과 저장 사이에 다른 회원이 같은 닉네임·휴대폰을 먼저 저장한 경우 — 그 칸의 검증 오류로 알린다.
            if (($duplicate = app(NicknamePolicyService::class)->duplicateFrom($e) ?? app(MobilePolicyService::class)->duplicateFrom($e)) !== null) {
                throw $duplicate;
            }

            // 원본 예외는 로그로만 남기고, 사용자 응답에는 원문을 싣지 않는다.
            Log::error('User create failed', ['exception' => $e]);

            throw ValidationException::withMessages([
                'general' => [__('user.create_failed')],
            ]);
        }
    }

    /**
     * 기존 사용자 정보를 수정합니다.
     *
     * @param  User  $user  수정할 사용자 모델
     * @param  array  $data  수정할 데이터
     * @param  array{field_surface?: string, nickname_policy?: string}  $options  호출 문맥 (7.2.0).
     *                                                                            `nickname_policy` — `skip_field` 면 닉네임이 닉네임 정책에 걸렸을 때 닉네임만 빼고 저장하고
     *                                                                            액션 `core.user.nickname_rejected` 로 알린다(화면 없는 호출). 생략하면 검증 예외를 던진다.
     *                                                                            `field_surface` — 회원 항목을 어느 표면의 규칙으로 저장할지. 내 정보 수정은 `self_update`(본인이 고칠 수 있는
     *                                                                            항목만 저장), 생략하면 `admin_update`(사용 중인 항목 전부)
     * @return User 수정된 사용자 모델
     *
     * @throws ValidationException 수정 실패 시
     */
    public function updateUser(User $user, array $data, array $options = []): User
    {
        // 등급 상한 가드: 비-슈퍼관리자 액터는 슈퍼 관리자 계정을 수정할 수 없다.
        // (비밀번호·status(withdrawn/blocked)·email 등 모든 수정 경로를 한 지점에서 차단)
        UserGradeGuard::assertActorMayModify($user);

        try {
            // 원본 데이터 보관 (after_update 훅에서 사용) — 비밀번호 원문은 뺀다(after_create 와 같은 이유).
            // 현재 비밀번호(정보수정·관리자 본인 변경의 본인 확인용)도 같은 원문이라 함께 뺀다 — 큐 구독자마다
            // 작업 표에 평문 사본이 남는다(D18).
            // 재확인 토큰(비밀번호 없는 관리자 본인 수정의 이메일 인증번호 확인 결과)도 같은 자격 증명이라 뺀다.
            $originalData = Arr::except($data, ['password', 'password_confirmation', 'current_password', 'verification_token']);

            // Before 훅: 데이터 검증/전처리
            HookManager::doAction('core.user.before_update', $user, $data);

            // Filter 훅: 모듈이 자신의 데이터를 추출하고 코어 데이터에서 제거
            $requestedSuper = $data['is_super'] ?? null;
            $data = HookManager::applyFilters('core.user.filter_update_data', $data, $user);

            // 최고관리자 지정은 요청한 값만 따른다 — 확장 필터가 끼워 넣은 `is_super` 는 되돌린다(7.2.0)
            $data = $this->revertInjectedSuperFlag($data, $requestedSuper, 'core.user.filter_update_data', $user);

            // 비밀번호를 정하는 요청은 비밀번호 인증 정책을 묻는다(7.2.0) — 회사 계정 로그인이 강제된 회원에게 비밀번호를 만들어
            // 주면 강제를 우회하는 길이 된다. 본인이면 `set_password`, 관리자가 남의 비밀번호를 정하면 `admin_set_password`.
            // 회원 응답(`can_set_password`·`password_status.can_set`)이 화면에 미리 알리는 판정과 같은 것을 쓴다.
            if (! empty($data['password'])) {
                $actor = Auth::user();

                app(PasswordAuthPolicyService::class)->assertCanSetPassword($user, $actor instanceof User ? $actor : null);
            }

            // 비밀번호 만료 설정을 비워 보내면 저장하지 않는다 — 컬럼은 NOT NULL 기본 'inherit' 이고, null 은 "바꾸지 않음" 이다.
            if (array_key_exists('password_expiry_policy', $data) && $data['password_expiry_policy'] === null) {
                unset($data['password_expiry_policy']);
            }

            // 비밀번호 처리 — 변경 기록(이력)에 남길 이전 해시는 update 전에 잡아 둔다.
            $passwordChanged = ! empty($data['password']);
            $oldPasswordHash = $passwordChanged ? $user->getRawOriginal('password') : null;
            unset($data['current_password'], $data['verification_token']);
            if ($passwordChanged) {
                $data['password'] = Hash::make($data['password']);
            } else {
                // 비밀번호가 비어있으면 업데이트하지 않음
                unset($data['password']);
            }

            // 역할 처리: roles 객체 배열이 오면 role_ids로 변환
            $roleIds = null;
            if (isset($data['role_ids'])) {
                $roleIds = $data['role_ids'];
                unset($data['role_ids']);
            } elseif (isset($data['roles']) && is_array($data['roles'])) {
                $roleIds = collect($data['roles'])->pluck('id')->filter()->toArray();
            }
            unset($data['roles']);

            // 역할 할당
            if ($roleIds !== null) {
                $authUser = Auth::user();

                // 역할 조작 상한(ceiling): 이번 변경으로 붙거나 떨어지는 역할이 액터가 전부
                // 부여할 수 있는 권한만 담고 있는지 확인한다(KVE-2026-1919). 역할 부여는
                // "사용자 관리"(core.users.update — 이 경로는 라우트에서 이미 강제됨)의 일부이며,
                // "역할 정의 수정"(core.permissions.update — 역할에 권한을 가감하는 권한)을
                // 요구하지 않는다. 권한 상승 방지는 오직 상한이 담당한다: 액터가 보유하지
                // 않았거나 자신의 범위보다 넓은 권한을 담은 역할은 부여할 수 없고, 위반 시
                // PermissionEscalationException 이 전파되어 403 으로 명시 거부된다(과거처럼 조용히
                // 무시하지 않는다).
                //
                // 검사 대상은 **추가·제거 양방향의 변경분**이다. 추가는 그 역할의 권한을
                // 부여하는 것이고, 제거는 상위 역할의 권한 구성을 박탈하는 하향 조작이므로 —
                // 액터가 스스로 부여할 수 없는(상한 밖) 역할은 붙이지도 떼지도 못한다. 추가만
                // 검사하면 core.users.update 만 가진 하위 관리자가 다른 관리자의 상위 역할을
                // 박탈하는 경로가 상한 없이 뚫린다. 기존 유지 역할은 변경이 아니므로 제외한다.
                $currentRoleIds = $user->roles->pluck('id')->all();
                $changedRoleIds = array_values(array_unique(array_merge(
                    array_diff($roleIds, $currentRoleIds),        // 추가되는 역할
                    array_diff($currentRoleIds, $roleIds),        // 제거되는 역할
                )));
                if (! empty($changedRoleIds)) {
                    $this->escalationGuard->assertRoleAssignmentWithinActorCeiling($changedRoleIds);
                }

                // 자기잠금 방지: 마지막 admin 역할 사용자가 자기 admin 역할을 제거하려는 경우 차단
                if ($authUser && $authUser->id === $user->id) {
                    $adminRole = $this->roleRepository->findByIdentifier('admin');
                    if ($adminRole && $user->roles->contains('id', $adminRole->id) && ! in_array($adminRole->id, $roleIds)) {
                        // admin 역할을 가진 다른 사용자가 있는지 확인
                        $otherAdminCount = $adminRole->users()->where('users.id', '!=', $user->id)->count();
                        if ($otherAdminCount === 0) {
                            throw ValidationException::withMessages([
                                'role_ids' => [__('user.last_admin_role_cannot_remove')],
                            ]);
                        }
                    }
                }
            }

            // 관리자가 상태만 '탈퇴'로 바꾸는 경로도 정식 탈퇴 로직으로 통일한다.
            //
            // 여기서 status/withdrawn_at 을 먼저 저장하면 withdraw() 의 멱등 가드가
            // 이미 탈퇴한 계정으로 판정해 익명화와 훅이 조용히 생략된다.
            // 따라서 상태 필드는 제거하고, 다른 필드 갱신을 마친 뒤 withdrawUser() 에 위임한다.
            $withdrawViaStatus = isset($data['status'])
                && $data['status'] === UserStatus::Withdrawn->value
                && ! $user->isWithdrawn();

            if ($withdrawViaStatus) {
                unset($data['status']);

                // 차단 대상(관리자/수퍼관리자)이면 다른 필드도 저장되지 않아야 하므로
                // 갱신 전에 가드를 평가한다.
                $this->assertWithdrawable($user);
            }

            // 상태 변경 감지 및 타임스탬프 자동 설정
            $oldStatus = $user->status;
            $newStatus = $data['status'] ?? null;

            if ($newStatus && $newStatus !== $oldStatus) {
                $newStatusEnum = UserStatus::from($newStatus);
                // 짝 컬럼의 정의는 Enum 한 곳(`transitionTimestamps()`)이 소유한다 — 생성·일괄·
                // 로그인 해제 경로가 같은 표를 읽어야 어휘가 갈라지지 않는다. 이전에는 이 자리가
                // `dormant_notified_at` 을 빠뜨려, 관리자가 푼 회원이 안내 없이 다시 잠겼다.
                //
                // 탈퇴만 예외로 건너뛴다 — 위 위임 경로(withdrawUser)가 익명화·훅과 함께
                // 전담하므로 여기로는 도달하지 않는다.
                if ($newStatusEnum !== UserStatus::Withdrawn) {
                    $data = array_merge($data, $newStatusEnum->transitionTimestamps());
                }
            }

            // 회원 항목 — 컬럼이 아닌 항목(운영자 추가 항목, 확장 핸들러 항목)의 값을 회원 행 데이터에서 떼어 낸다.
            $fieldContext = new FieldContext(
                ($options['field_surface'] ?? null) === FieldContext::SURFACE_SELF_UPDATE ? FieldContext::SURFACE_SELF_UPDATE : FieldContext::SURFACE_ADMIN_UPDATE,
                owner: $user,
                actor: Auth::user() instanceof User ? Auth::user() : null,
            );
            [$data, $fieldValues] = $this->extractMemberFieldValues($data, $fieldContext);
            $fieldChanges = [];

            // 표시 이름 종류 — 본인이 내 정보 수정에서만 바꾼다. 관리자 경로와 확장의 직접 호출이 실어 보낸 값은 버린다.
            $data = $this->applyDisplayNameChoice($user, $data, $fieldContext);

            // 프로필 공개 여부 — 본인이 내 정보 수정에서만 바꾼다. 실제로 바뀔 때만 변경 시각을 남긴다(7.2.2).
            $data = $this->applyProfileVisibility($user, $data, $fieldContext);
            $profileVisibilityChanged = array_key_exists('profile_public', $data);

            // 닉네임 정책 — 통과하면 비교용 정규화 값과 중복 키를 함께 저장한다. 요청을 거치지 않은 호출(외부 인증의 속성 동기화 등)이
            // `nickname_policy => skip_field` 를 넘기면 걸린 닉네임만 빼고 나머지를 저장한다.
            [$data, $nicknameRejected] = app(NicknamePolicyService::class)->apply($user, $data, $fieldContext->surface, $fieldContext->actor, $options);

            // 스냅샷 캡처 (ChangeDetector용)
            $snapshot = $user->toArray();

            // 역할 변경 기록(D23)의 최고관리자 지정 전후 비교용
            $wasSuper = (bool) $user->is_super;
            $roleSync = null;

            // 탈퇴 위임 시 아바타는 커밋 후에 지운다 (트랜잭션 안에서 지우면 롤백돼도 파일은 안 돌아온다).
            $avatarAttachment = $withdrawViaStatus ? $user->avatarAttachment : null;

            // 프로필 갱신·토큰 정리·역할 동기화가 서로 어긋나지 않도록 하나로 묶는다.
            //
            // 상태 변경 경유 탈퇴는 **탈퇴까지 같은 트랜잭션**에 넣는다 — 프로필 갱신을
            // 먼저 커밋하고 탈퇴를 따로 커밋하면, 탈퇴가 실패했을 때 이름·이메일 변경만
            // 남아 "전부 성공하거나 전부 취소" 가 그 경로에서만 깨진다.
            DB::transaction(function () use ($user, $data, $newStatus, $oldStatus, $roleIds, $withdrawViaStatus, $passwordChanged, $oldPasswordHash, &$roleSync, $fieldValues, $fieldContext, &$fieldChanges) {
                $this->userRepository->update($user, $data);

                // 컬럼이 아닌 회원 항목 값 — 회원 행과 함께 저장되거나 함께 취소된다.
                $fieldChanges = $this->storeMemberFieldValues($user, $fieldValues, $fieldContext);

                // 비밀번호 변경 기록 — 출처는 행위자로 판정한다. 본인이면 현재 기기 토큰만 남기고,
                // 관리자가 다른 회원의 비밀번호를 정했으면 그 회원의 토큰을 전부 폐기하고 다음 로그인 때
                // 바꾸도록 표시한다(D11·D17).
                if ($passwordChanged) {
                    $actor = Auth::user();
                    $actor = $actor instanceof User ? $actor : null;
                    $source = $this->passwordChangeService->sourceFor($user, $actor);

                    $this->passwordChangeService->recordChange(
                        $user,
                        is_string($oldPasswordHash) ? $oldPasswordHash : null,
                        $source,
                        $actor,
                        $source === PasswordChangeSource::Self_ ? $this->passwordChangeService->currentTokenId($actor) : null,
                    );
                }

                // 상태가 Active 외로 변경되었으면 토큰 삭제 (즉시 로그아웃)
                if ($newStatus && $newStatus !== $oldStatus && $newStatus !== UserStatus::Active->value) {
                    $user->tokens()->delete();
                    $this->userRepository->deleteSessionsByUserIds([(int) $user->getKey()]);
                }

                // 역할 동기화
                if ($roleIds !== null) {
                    $roleSync = $user->roles()->sync($roleIds);
                }

                // 익명화 + before_withdraw 훅 + 연계 데이터 정리 (본인 탈퇴와 동일 코드)
                if ($withdrawViaStatus) {
                    $this->performWithdrawWrites($user);
                }
            });

            // 커밋 후 부수효과 (캐시는 롤백 대상이 아니다)
            if ($roleIds !== null) {
                $user->flushPermissionCaches();
            }

            // After 훅: 사용자 객체와 원본 데이터, 스냅샷 전달
            HookManager::doAction('core.user.after_update', $user, $originalData, $snapshot);

            // 다른 회원에게 보이는 이름이 달라졌으면 알린다(이름, 닉네임, 고른 종류, 표시 이름으로 쓰는 추가 항목 값).
            $this->announceDisplayNameChange($user, $snapshot, $fieldChanges);

            // 프로필 공개 여부가 바뀌었으면 알린다 — 미리 그린 공개 프로필 화면 캐시를 지우는 쪽이 구독한다(7.2.2).
            if ($profileVisibilityChanged) {
                HookManager::doAction('core.user.profile_visibility_changed', $user, (bool) $user->profile_public);
            }

            // 컬럼이 아닌 회원 항목 값이 바뀌었으면 따로 알린다(회원 행 스냅샷에는 그 값이 없다).
            if ($fieldChanges !== []) {
                HookManager::doAction('core.user.fields.after_update', $user, $fieldChanges, $fieldContext->surface);
            }

            // 정책에 걸려 버린 닉네임을 알린다(외부 인증 확장이 자기 기록에 사유를 남긴다).
            if ($nicknameRejected !== null) {
                HookManager::doAction('core.user.nickname_rejected', $user, $nicknameRejected['nickname'], $nicknameRejected['reason'], [
                    'surface' => $fieldContext->surface,
                    'operation' => 'update',
                ]);
            }

            // 권한 변경 기록(D23) — 역할·최고관리자 지정이 실제로 바뀐 경우만, 커밋 뒤에 알린다.
            $this->dispatchRoleChange($user, $roleSync, $wasSuper, 'update');

            if ($withdrawViaStatus) {
                $this->runWithdrawAfterEffects($user, $avatarAttachment);
            }

            // 비밀번호 변경 시 알림 훅 발화 — 발송은 NotificationHookListener가 처리
            if ($passwordChanged) {
                HookManager::doAction('core.auth.after_password_changed', $user);
            }

            return $user->fresh(['modules', 'plugins', 'menus', 'roles']);
        } catch (Exception $e) {
            if ($e instanceof ValidationException) {
                throw $e;
            }

            if ($e instanceof CannotDeleteSuperAdminException) {
                throw $e;
            }

            // 비밀번호 인증 정책 거절은 그대로 전파해 화면이 「회사 계정으로 로그인」 안내를 그리게 한다(403).
            if ($e instanceof PasswordAuthDisallowedException) {
                throw $e;
            }

            // 권한 상승 상한 위반은 그대로 전파해 컨트롤러가 403 으로 매핑하도록 한다
            // (일반 실패로 감싸면 422 로 잘못 내려간다).
            if ($e instanceof PermissionEscalationException) {
                throw $e;
            }

            // 판정과 저장 사이에 다른 회원이 같은 닉네임·휴대폰을 먼저 저장한 경우 — 그 칸의 검증 오류로 알린다.
            if (($duplicate = app(NicknamePolicyService::class)->duplicateFrom($e) ?? app(MobilePolicyService::class)->duplicateFrom($e)) !== null) {
                throw $duplicate;
            }

            // 원본 예외는 로그로만 남기고, 사용자 응답에는 원문을 싣지 않는다.
            Log::error('User update failed', ['user_id' => $user->id, 'exception' => $e]);

            throw ValidationException::withMessages([
                'general' => [__('user.update_failed')],
            ]);
        }
    }

    /**
     * 관리자 회원 목록에서 검색할 수 있는 운영자 추가 항목을 반환합니다.
     *
     * 사용 중이고, 운영자가 「회원 검색」을 켰고, 값 테이블에 저장하며, 유형이 검색을 지원하는 항목이다.
     *
     * @return array<string, int> 항목 키 => 항목 ID
     */
    public function searchableCustomFields(): array
    {
        $registry = app(FieldRegistry::class);
        $fields = [];

        foreach ($registry->active(FieldSet::CORE_USER) as $definition) {
            if ($definition->admin_searchable
                && $definition->exists
                && $definition->storage === FieldDefinition::STORAGE_VALUE
                && $registry->typeOf($definition)?->supports(FieldTypeInterface::FEATURE_SEARCH) === true) {
                $fields[$definition->key] = (int) $definition->id;
            }
        }

        return $fields;
    }

    /**
     * 회원 행 데이터에서 컬럼이 아닌 회원 항목 값을 떼어 냅니다.
     *
     * 운영자 추가 항목은 `custom_fields.{키}`, 확장이 선언한 값 테이블·핸들러 항목은 자기 요청 키로 실려 온다.
     * 그 표면에서 받는 항목만 떼고(본인 수정이면 본인이 고칠 수 있는 항목만), 뗀 키는 회원 행 데이터에서 지운다.
     * `custom_fields` 묶음은 받지 않는 키가 섞여 있어도 통째로 지운다 — users 컬럼이 아니다.
     *
     * @param  array<string, mixed>  $data  확장 필터를 거친 회원 데이터
     * @param  FieldContext  $context  항목 문맥
     * @return array{0: array<string, mixed>, 1: array<string, mixed>} [회원 행 데이터, 항목 키 => 정규화 값]
     */
    private function extractMemberFieldValues(array $data, FieldContext $context): array
    {
        $registry = app(FieldRegistry::class);
        $values = app(FieldValueService::class)->partition(FieldSet::CORE_USER, $data, $context)['values'];

        foreach ($registry->active(FieldSet::CORE_USER) as $definition) {
            if ($definition->storage !== FieldDefinition::STORAGE_COLUMN) {
                Arr::forget($data, $registry->attributeFor($definition));
            }
        }
        unset($data[FieldSet::CUSTOM_BUNDLE]);

        return [$data, $values];
    }

    /**
     * 요청이 실은 표시 이름 종류를 저장할 값으로 맞춥니다.
     *
     * | 경우 | 처리 |
     * | --- | --- |
     * | 내 정보 수정이 아닌 경로 | 버린다 (관리자는 회원의 종류를 바꾸지 못한다) |
     * | 빈 값 | null 로 저장한다 (고른 종류를 지우고 회원 기본 종류로 보인다) |
     * | 권한이 없거나 허용하지 않은 종류 | 버린다 (지금 값을 유지한다. 요청 규칙을 거친 경로는 여기 오기 전에 422 로 끝난다) |
     *
     * @param  User  $user  대상 회원
     * @param  array<string, mixed>  $data  회원 행 데이터
     * @param  FieldContext  $context  항목 문맥 (표면 판정)
     * @return array<string, mixed> 맞춘 회원 행 데이터
     */
    private function applyDisplayNameChoice(User $user, array $data, FieldContext $context): array
    {
        if (! array_key_exists('display_name_kind', $data)) {
            return $data;
        }

        $kind = $data['display_name_kind'];
        if ($context->surface !== FieldContext::SURFACE_SELF_UPDATE) {
            unset($data['display_name_kind']);
        } elseif (! is_string($kind) || $kind === '') {
            $data['display_name_kind'] = null;
        } elseif (app(DisplayNameChoicePolicy::class)->rejection($user, $kind) !== null) {
            unset($data['display_name_kind']);
        }

        return $data;
    }

    /**
     * 프로필 공개 여부 입력을 저장할 값으로 맞춥니다 (7.2.2).
     *
     * - 본인 수정(내 정보 수정)이 아니면 값을 버린다 — 관리자는 회원의 공개 여부를 바꾸지 않는다.
     * - 지금 값과 같으면 버린다 — 변경 시각을 남기지 않아 재변경 기간이 새로 시작되지 않는다.
     * - 재변경 기간 중이면 버린다(요청 검증이 먼저 422 로 막는다 — 확장의 직접 호출 대비 방어).
     * - 바뀌면 값과 변경 시각을 함께 싣는다.
     *
     * @param  User  $user  수정할 회원
     * @param  array<string, mixed>  $data  저장 데이터
     * @param  FieldContext  $context  회원 항목 문맥 (표면)
     * @return array<string, mixed> 맞춘 저장 데이터
     */
    private function applyProfileVisibility(User $user, array $data, FieldContext $context): array
    {
        unset($data['profile_public_changed_at']);

        if (! array_key_exists('profile_public', $data)) {
            return $data;
        }

        $wanted = filter_var($data['profile_public'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        $current = $user->profile_public !== false;

        if ($context->surface !== FieldContext::SURFACE_SELF_UPDATE
            || $wanted === null
            || $wanted === $current
            || ! app(ProfileVisibilityPolicyService::class)->canChange($user)) {
            unset($data['profile_public']);

            return $data;
        }

        $data['profile_public'] = $wanted;
        $data['profile_public_changed_at'] = now();

        return $data;
    }

    /**
     * 회원의 표시 이름에 영향을 주는 값이 바뀌었으면 액션 `core.user.display_name_changed` 를 발화합니다.
     *
     * 표시 이름은 저장하지 않고 볼 때마다 계산하므로, 이름이 구워진 캐시(검색 엔진용 미리 그린 화면 등)를 가진 쪽이
     * 이 액션을 구독해 그 회원이 나오는 화면을 무효화한다.
     *
     * @param  User  $user  저장된 회원
     * @param  array<string, mixed>  $snapshot  저장 전 회원 행
     * @param  array<string, array{old: mixed, new: mixed}>  $fieldChanges  바뀐 항목 값
     * @return void 반환값 없음
     */
    private function announceDisplayNameChange(User $user, array $snapshot, array $fieldChanges): void
    {
        $changed = [];
        foreach (['name', 'nickname', 'email', 'display_name_kind'] as $column) {
            if (($snapshot[$column] ?? null) !== $user->getAttribute($column)) {
                $changed[] = $column;
            }
        }

        $kinds = app(DisplayNameKindRegistry::class);
        foreach (array_keys($fieldChanges) as $fieldKey) {
            $kindKey = DisplayNameKindRegistry::fieldKindKey((string) $fieldKey);
            if ($kinds->has($kindKey)) {
                $changed[] = $kindKey;
            }
        }

        if ($changed === []) {
            return;
        }

        // 같은 요청 안에서 이 회원의 이름을 다시 계산해도 새 값이 나오게 읽어 둔 항목 값을 버린다.
        app(DisplayNameResolver::class)->forget($user);

        HookManager::doAction('core.user.display_name_changed', $user, $changed);
    }

    /**
     * 컬럼이 아닌 회원 항목 값을 저장합니다 (호출자의 트랜잭션 안에서 부른다).
     *
     * @param  User  $user  저장된 회원
     * @param  array<string, mixed>  $values  항목 키 => 정규화 값
     * @param  FieldContext  $context  항목 문맥
     * @return array<string, array{old: mixed, new: mixed}> 바뀐 항목 키 => 이전·새 값
     */
    private function storeMemberFieldValues(User $user, array $values, FieldContext $context): array
    {
        if ($values === []) {
            return [];
        }

        return app(FieldValueService::class)->write($user, FieldSet::CORE_USER, $values, $context);
    }

    /**
     * 탈퇴 가능한 계정인지 검사합니다.
     *
     * 탈퇴 경로(본인 탈퇴 / 관리자 상태 변경 / 일괄 상태 변경)가 모두 같은 기준을
     * 쓰도록 한 곳에 둡니다 — 한쪽만 느슨하면 그 경로가 우회로가 됩니다.
     *
     * @param  User  $user  검사 대상 사용자
     * @return void 차단 대상이면 예외를 던진다
     *
     * @throws CannotDeleteSuperAdminException 슈퍼 관리자인 경우
     * @throws ValidationException 관리자 역할을 가진 경우
     */
    private function assertWithdrawable(User $user): void
    {
        // 슈퍼 관리자는 탈퇴 불가
        if ($user->isSuperAdmin()) {
            throw new CannotDeleteSuperAdminException;
        }

        // 관리자 역할을 가진 계정은 탈퇴 방지
        if ($user->isAdmin()) {
            throw ValidationException::withMessages([
                'general' => [__('user.withdraw_admin_forbidden')],
            ]);
        }
    }

    /**
     * 탈퇴의 DB 변경만 수행합니다 (호출자가 연 트랜잭션 안에서 실행).
     *
     * 관리자가 상태 변경으로 탈퇴시키는 경로는 프로필 갱신과 탈퇴를 **한 트랜잭션**으로
     * 묶어야 한다 — 두 번에 나눠 커밋하면 탈퇴가 실패했을 때 프로필 변경만 남는다.
     * 그래서 DB 변경분을 이 메서드로 떼어 두 경로가 같은 코드를 공유한다.
     *
     * @param  User  $user  탈퇴 처리할 사용자 모델
     * @return bool 탈퇴 처리 성공 여부
     */
    private function performWithdrawWrites(User $user): bool
    {
        // 훅 실행 (탈퇴 전)
        HookManager::doAction('core.user.before_withdraw', $user);

        // 약관 동의 이력 삭제 (명시적 삭제 - CASCADE 의존 금지)
        $user->consents()->delete();

        // 이전 비밀번호 해시 이력 삭제 (명시적 삭제 - CASCADE 의존 금지)
        $this->passwordChangeService->purgeHistory($user);

        // 최근 검색어 삭제 (명시적 삭제 - CASCADE 의존 금지, 7.1.5)
        $this->searchHistoryService->purgeForUser($user);

        // 토큰·web 세션 삭제 (로그아웃 처리)
        $user->tokens()->delete();
        $this->userRepository->deleteSessionsByUserIds([(int) $user->getKey()]);

        // 탈퇴 처리 (suffix 추가 및 상태 변경)
        return $user->withdraw();
    }

    /**
     * 탈퇴 커밋 후 부수효과를 수행합니다.
     *
     * @param  User  $user  탈퇴 처리된 사용자 모델
     * @param  Attachment|null  $avatarAttachment  탈퇴 전 캡처한 아바타 첨부
     * @return void 반환값 없음
     */
    private function runWithdrawAfterEffects(User $user, $avatarAttachment): void
    {
        // 아바타 파일 삭제는 실패해도 탈퇴를 되돌리지 않는다
        // (고아 파일은 비파괴이고, 탈퇴를 되살리는 쪽이 훨씬 해롭다).
        if ($avatarAttachment) {
            try {
                $this->attachmentService->delete($avatarAttachment->id);
            } catch (Exception $e) {
                Log::warning('탈퇴 아바타 삭제 실패', [
                    'user_id' => $user->id,
                    'attachment_id' => $avatarAttachment->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // 회원 항목에 올린 파일도 탈퇴 직후 지운다(프로필 사진과 같게). 항목 값은 보관 기간 처리 때 파기된다.
        app(MemberFieldFileService::class)->purgeFor($user);

        // 훅 실행 (탈퇴 후)
        HookManager::doAction('core.user.after_withdraw', $user);
    }

    /**
     * 추가 정보 입력 화면에서 받은 값(비어 있던 필수 항목)을 저장합니다.
     *
     * 내 정보 수정과 같은 저장 경로를 탄다(본인이 고칠 수 있는 항목만, 같은 훅). 저장 뒤 비어 있는 필수 항목 판정을 다시 맞추고,
     * 필수 항목을 건너뛰고 만들어진 회원이 미입력을 모두 채웠으면 그 표시(`required_fields_deferred_at`)를 지운다.
     *
     * @param  User  $user  본인
     * @param  array<string, mixed>  $data  검증된 항목 값 (비어 있던 필수 항목뿐)
     * @return User 저장된 회원
     *
     * @throws ValidationException 저장 실패 시
     */
    public function completeRequiredFields(User $user, array $data): User
    {
        $updated = $data === []
            ? $user
            : $this->updateUser($user, $data, ['field_surface' => FieldContext::SURFACE_SELF_UPDATE]);

        // 저장할 값이 없던 요청(파일 항목만 남았다가 올린 뒤 등)도 판정을 다시 맞춘다.
        app(RequiredFieldsChecker::class)->settle($updated);

        return $updated;
    }

    /**
     * 사용자를 탈퇴 처리합니다.
     *
     * 아바타 파일과 토큰을 삭제하고, 이름/이메일/닉네임에 suffix를 추가하여
     * 익명화한 후 탈퇴 상태로 변경합니다.
     *
     * @param  User  $user  탈퇴 처리할 사용자 모델
     * @return bool 탈퇴 처리 성공 여부
     *
     * @throws CannotDeleteSuperAdminException 슈퍼 관리자 탈퇴 시도 시
     * @throws ValidationException 관리자 계정 탈퇴 시도 또는 탈퇴 실패 시
     */
    public function withdrawUser(User $user): bool
    {
        try {
            // 슈퍼 관리자 / 관리자 탈퇴 차단 (전 탈퇴 경로 공통 기준)
            $this->assertWithdrawable($user);

            // 아바타는 파일 삭제를 동반하므로 트랜잭션 밖(커밋 후)에서 처리한다 —
            // 트랜잭션 안에서 지우면 롤백되어도 파일은 돌아오지 않는다.
            $avatarAttachment = $user->avatarAttachment;

            // DB 변경은 전부 성공하거나 전부 취소된다 (공개이슈 #112).
            // 마지막 단계인 withdraw() 가 실패하면 동의 이력·토큰 삭제도 함께 되돌아간다.
            $result = DB::transaction(fn () => $this->performWithdrawWrites($user));

            if ($result) {
                $this->runWithdrawAfterEffects($user, $avatarAttachment);
            }

            return $result;
        } catch (Exception $e) {
            if ($e instanceof ValidationException) {
                throw $e;
            }

            if ($e instanceof CannotDeleteSuperAdminException) {
                throw $e;
            }

            // 비밀번호 인증 정책 거절은 그대로 전파해 화면이 「회사 계정으로 로그인」 안내를 그리게 한다(403).
            if ($e instanceof PasswordAuthDisallowedException) {
                throw $e;
            }

            // 원본 예외는 로그로만 남기고, 사용자 응답에는 원문(SQL 상태코드·경로 등)을 싣지 않는다.
            Log::error('User withdraw failed', ['user_id' => $user->id, 'exception' => $e]);

            throw ValidationException::withMessages([
                'general' => [__('user.withdraw_failed')],
            ]);
        }
    }

    /**
     * 사용자를 삭제합니다.
     *
     * @param  User  $user  삭제할 사용자 모델
     * @return bool 삭제 성공 여부
     *
     * @throws CannotDeleteSuperAdminException 슈퍼 관리자 삭제 시도 시
     * @throws CannotDeleteSelfException 인증 액터가 자기 계정을 삭제하려 할 때
     * @throws ValidationException 관리자 계정 삭제 시도 또는 삭제 실패 시
     */
    public function deleteUser(User $user): bool
    {
        try {
            // 슈퍼 관리자는 시스템 불변식으로 삭제 불가 (관리 anchor 보호)
            if ($user->isSuperAdmin()) {
                throw new CannotDeleteSuperAdminException;
            }

            // 관리자 화면에서 운영자 본인 계정은 지울 수 없다(제품 결정 2026-10-09) — 탈퇴는 마이페이지 경로로만.
            // 인증 액터가 없는 경로(Artisan·내부 호출)는 해당 없음.
            if (Auth::id() !== null && Auth::id() === $user->id) {
                throw new CannotDeleteSelfException;
            }

            // 관리자 계정 삭제 가능 여부는 G7 역할/퍼미션/스코프 시스템에 위임
            // (라우트 단계의 PermissionMiddleware 가 core.users.delete 권한 + scope_type 검증).
            // UserService 는 비-HTTP 경로(Artisan, 내부 호출) 에서도 호출되므로 별도 하드코딩하지 않는다.

            // 삭제 전 사용자 데이터 보관 (after_delete 훅에서 사용)
            $userData = $user->only(['id', 'uuid', 'name', 'email']);

            // 아바타는 파일 삭제를 동반하므로 커밋 후에 처리한다 (롤백되어도 파일은 안 돌아온다).
            $avatarAttachment = $user->avatarAttachment;
            // 회원 항목에 올린 파일도 같은 이유로 커밋 후에 지운다 — 회원 행이 사라지기 전에 대상을 모아 둔다.
            $fieldAttachments = app(MemberFieldFileService::class)->collectFor($user);

            // 마지막 delete 가 FK 등으로 실패하면 역할·동의·토큰만 사라지고 계정은 남는
            // 껍데기 활성 계정이 된다 (실회귀 이력 존재). 전 단계를 하나로 묶는다.
            $result = DB::transaction(function () use ($user) {
                // Before 훅
                HookManager::doAction('core.user.before_delete', $user);

                // 역할 연결 해제 (명시적 삭제 - CASCADE 의존 금지)
                $user->roles()->detach();

                // 회원에게 직접 준 메뉴 권한 삭제 (명시적 삭제 - CASCADE 의존 금지)
                $this->userRepository->deleteMenuPermissions($user);

                // 약관 동의 이력 삭제
                $user->consents()->delete();

                // 이전 비밀번호 해시 이력 삭제 (명시적 삭제 - CASCADE 의존 금지)
                $this->passwordChangeService->purgeHistory($user);

                // 최근 검색어 삭제 (명시적 삭제 - CASCADE 의존 금지, 7.1.5)
                $this->searchHistoryService->purgeForUser($user);

                // 회원 항목 값 삭제 (운영자 추가 항목의 값, 확장 핸들러 항목 — 명시적 삭제, 7.2.0)
                app(FieldValueService::class)->purgeOwner($user, FieldSet::CORE_USER);

                // API 토큰·web 세션 삭제
                $user->tokens()->delete();
                $this->userRepository->deleteSessionsByUserIds([(int) $user->getKey()]);

                return $this->userRepository->delete($user);
            });

            // 커밋 성공 후 부수효과
            $user->flushPermissionCaches();

            if ($avatarAttachment) {
                try {
                    $this->attachmentService->delete($avatarAttachment->id);
                } catch (Exception $e) {
                    Log::warning('사용자 삭제 아바타 정리 실패', [
                        'user_id' => $userData['id'] ?? null,
                        'attachment_id' => $avatarAttachment->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            app(MemberFieldFileService::class)->purgeAttachments($fieldAttachments, $userData['id'] ?? null);

            // After 훅: 삭제된 사용자 데이터 전달
            HookManager::doAction('core.user.after_delete', $userData);

            return $result;
        } catch (Exception $e) {
            if ($e instanceof ValidationException) {
                throw $e;
            }

            // 정책상 거부는 그대로 올려 컨트롤러가 전용 안내를 내게 한다(삭제 실패로 바꾸지 않는다)
            if ($e instanceof CannotDeleteSuperAdminException || $e instanceof CannotDeleteSelfException) {
                throw $e;
            }

            // 원본 예외는 로그로만 남기고, 사용자 응답에는 원문을 싣지 않는다.
            Log::error('User delete failed', ['user_id' => $user->id, 'exception' => $e]);

            throw ValidationException::withMessages([
                'general' => [__('user.delete_failed')],
            ]);
        }
    }

    /**
     * ID로 사용자 상세 정보를 조회합니다.
     *
     * 현재 사용자의 `core.users.read` 조회 범위 밖의 회원은 없는 것으로 돌려준다
     * (scopeVisibleUser 참고).
     *
     * @param  int  $id  사용자 ID
     * @return User|null 사용자 모델 또는 null
     */
    public function getUserById(int $id): ?User
    {
        $user = $this->scopeVisibleUser($this->userRepository->findById($id));

        if ($user) {
            HookManager::doAction('core.user.after_show', $user);
        }

        return $user;
    }

    /**
     * UUID로 사용자를 조회합니다.
     *
     * 현재 사용자의 `core.users.read` 조회 범위 밖의 회원은 없는 것으로 돌려준다
     * (scopeVisibleUser 참고).
     *
     * @param  string  $uuid  사용자 UUID
     * @return User|null 사용자 모델 또는 null
     */
    public function getUserByUuid(string $uuid): ?User
    {
        $user = $this->scopeVisibleUser($this->userRepository->findByUuid($uuid));

        if ($user) {
            HookManager::doAction('core.user.after_show', $user);
        }

        return $user;
    }

    /**
     * 현재 사용자의 회원 조회 범위 밖이면 null 로 바꿉니다.
     *
     * 한 건 조회는 목록처럼 쿼리에 스코프 조건을 걸 수 없어 찾은 뒤에 판정한다. 회원 검색의
     * uuid·id 경로가 이 판정 없이 찾은 회원을 그대로 돌려줘, 본인만 볼 수 있는 위임 관리자가
     * 다른 회원의 uuid 하나로 그 회원의 개인정보를 받던 전례가 있다(KVE-2026-2368).
     * 「권한 없음」 대신 「없음」 으로 답해 범위 밖 회원의 존재 여부도 흘리지 않는다.
     *
     * @param  User|null  $user  조회된 회원
     * @return User|null 범위 안이면 그 회원, 아니면 null
     */
    private function scopeVisibleUser(?User $user): ?User
    {
        if ($user === null || ! PermissionHelper::checkScopeAccess($user, 'core.users.read')) {
            return null;
        }

        return $user;
    }

    /**
     * 이메일로 사용자를 조회합니다.
     *
     * @param  string  $email  사용자 이메일
     * @return User|null 사용자 모델 또는 null
     */
    public function getUserByEmail(string $email): ?User
    {
        return $this->userRepository->findByEmail($email);
    }

    /**
     * 사용자 관련 통계 정보를 조회합니다.
     *
     * @return array 사용자 통계 데이터
     */
    public function getStatistics(): array
    {
        return $this->userRepository->getStatistics();
    }

    /**
     * 키워드로 사용자를 검색합니다. (이름, 닉네임, 이메일)
     *
     * @param  string  $keyword  검색할 키워드
     * @param  bool  $excludeWithdrawn  탈퇴 회원을 뺄지 여부 — 알림 수신자처럼 고르는 자리는 true, 기록을 찾는 목록 필터는 false(기본)
     * @return Collection 검색된 사용자 컬렉션
     */
    public function searchByKeyword(string $keyword, bool $excludeWithdrawn = false): Collection
    {
        $result = $this->userRepository->searchByKeyword($keyword, $excludeWithdrawn);

        HookManager::doAction('core.user.after_search', $keyword, $result->count());

        return $result;
    }

    /**
     * 최근 등록된 사용자들을 조회합니다.
     *
     * @param  int  $limit  조회할 사용자 수 (기본값: 10)
     * @return Collection 최근 사용자 컬렉션
     */
    public function getRecentUsers(int $limit = 10): Collection
    {
        return $this->userRepository->getRecentUsers($limit);
    }

    /**
     * 언어별 사용자 분포를 조회합니다.
     *
     * @return array 언어별 사용자 수 배열
     */
    public function getUserLanguageDistribution(): array
    {
        return $this->userRepository->getUsersByLanguage();
    }

    /**
     * 주어진 ID의 사용자 존재 여부를 확인합니다.
     *
     * @param  int  $id  확인할 사용자 ID
     * @return bool 사용자 존재 여부
     */
    public function userExists(int $id): bool
    {
        return $this->userRepository->findById($id) !== null;
    }

    /**
     * 이메일 사용 가능 여부를 확인합니다.
     *
     * @param  string  $email  확인할 이메일
     * @param  string|null  $excludeUserUuid  제외할 사용자 UUID (수정 시 사용)
     * @return bool 이메일 사용 가능 여부
     */
    public function isEmailAvailable(string $email, ?string $excludeUserUuid = null): bool
    {
        $user = $this->userRepository->findByEmail($email);

        if (! $user) {
            return true;
        }

        return $excludeUserUuid && $user->uuid === $excludeUserUuid;
    }

    /**
     * 사용자의 활동 로그를 조회합니다.
     *
     * @param  int  $userId  사용자 ID
     * @param  int  $limit  조회 건수
     * @return \Illuminate\Support\Collection 활동 로그 요약 컬렉션
     */
    public function getUserActivityLogs(int $userId, int $limit = 50): \Illuminate\Support\Collection
    {
        return ActivityLog::byUser($userId)
            ->latest()
            ->limit($limit)
            ->get()
            ->map(fn (ActivityLog $log) => $this->presentUserActivityLog($log));
    }

    /**
     * 회원 본인의 활동 기록을 페이지 단위로 조회합니다. (마이페이지 내 활동 기록, 7.2.1)
     *
     * 회원이 한 일(`log_type=user`)만 고른다 — 그 회원이 관리자이기도 하면 관리자 화면에서 한 작업은 빠진다.
     * 기간은 사이트 날짜로 받아 그날 0시~23시 59분 59초로 자른다.
     *
     * @param  int  $userId  회원 ID
     * @param  int  $perPage  페이지당 항목 수 (최대 50)
     * @param  string|null  $dateFrom  시작 날짜 (YYYY-MM-DD, 사이트 날짜)
     * @param  string|null  $dateTo  끝 날짜 (YYYY-MM-DD, 사이트 날짜)
     * @return LengthAwarePaginator 활동 기록 페이지네이터 (행은 요약 배열)
     */
    public function getUserActivityLogPage(int $userId, int $perPage = 50, ?string $dateFrom = null, ?string $dateTo = null): LengthAwarePaginator
    {
        $query = ActivityLog::byUser($userId)->userLog()->latest();

        if ($dateFrom !== null && $dateFrom !== '') {
            $query->where('created_at', '>=', TimezoneHelper::fromSiteDateStartOfDay($dateFrom));
        }
        if ($dateTo !== null && $dateTo !== '') {
            $query->where('created_at', '<=', TimezoneHelper::fromSiteDateEndOfDay($dateTo));
        }

        // audit:allow repository-paginate-column-pruning reason: 회원 한 명의 본인 활동만 고른다 — 행 수가 그 회원의 행위에 묶인다
        $paginator = $query->paginate(max(1, min(50, $perPage)));
        $paginator->setCollection($paginator->getCollection()->map(fn (ActivityLog $log) => $this->presentUserActivityLog($log)));

        return $paginator;
    }

    /**
     * 활동 기록 1건을 회원 응답 모양으로 바꿉니다.
     *
     * @param  ActivityLog  $log  활동 기록
     * @return array<string, mixed> 요약 (id·action·action_label·description·ip_address(null)·created_at)
     */
    private function presentUserActivityLog(ActivityLog $log): array
    {
        return [
            'id' => $log->id,
            'action' => $log->action,
            'action_label' => $log->action_label,
            'description' => $log->localized_description,
            // 접속 IP 는 관리자 응답에만 싣는다(UserResource 의 withAdminInfo 와 같은 기준).
            // 이 목록은 본인 전용이지만 응답 필드를 관리자 전용 값의 통로로 두지 않는다 — 키는 호환을 위해 유지.
            'ip_address' => null,
            'created_at' => $log->created_at?->toIso8601String(),
        ];
    }

    /**
     * 사용자의 계정 잠금을 해제합니다 (관리자 수동 해제).
     *
     * 로그인 시도 추적 컬럼을 모두 초기화합니다. 영구 잠금(`locked_permanently`)도 함께
     * 해제되며, 이 경로가 없으면 잠금 시간 0(무한대) 으로 잠긴 계정은 성공 로그인 자체가
     * 불가하므로 DB 직접 조작 외에 복구 수단이 없습니다.
     *
     * @param  User  $user  잠금을 해제할 사용자
     * @return User 갱신된 사용자 모델
     */
    public function unlockAccount(User $user): User
    {
        // 등급 상한 가드: 비-슈퍼관리자 액터는 슈퍼 관리자 계정을 조작할 수 없다(정합성).
        UserGradeGuard::assertActorMayModify($user);

        HookManager::doAction('core.user.before_unlock', $user);

        $this->userRepository->resetLoginAttempts($user);

        $user = $user->fresh();

        HookManager::doAction('core.auth.account_unlocked', $user, [
            'ip_address' => request()->ip(),
        ]);

        return $user;
    }

    /**
     * 회원을 차단합니다 — 이미 차단된 회원이어도 남은 토큰을 전부 회수한다.
     *
     * 외부 인증 확장(프로비저닝·퇴사 처리)과 운영 도구가 쓰는 공개 진입점이다. 행위자가 없는 시스템 경로(스케줄·외부 API)도
     * 부를 수 있고, 최고관리자는 대상이 될 수 없다. 액션 `core.user.after_block` 으로 활동 로그가 남는다.
     *
     * @param  User  $user  차단할 회원
     * @param  array{reason_key?: string, source?: string}  $context  사유 문구 키와 출처 (활동 로그·훅에 실린다)
     * @return User 갱신된 회원
     *
     * @throws CannotModifySuperAdminException 대상이 최고관리자이거나 행위자가 대상보다 낮은 등급일 때
     *
     * @since 7.2.0
     */
    public function blockUser(User $user, array $context = []): User
    {
        $this->assertNotSuperAdminTarget($user);

        $context = $this->normalizeBlockContext($context);

        DB::transaction(function () use ($user) {
            if ($user->status !== UserStatus::Blocked->value) {
                $this->userRepository->update($user, array_merge(
                    ['status' => UserStatus::Blocked->value],
                    UserStatus::Blocked->transitionTimestamps(),
                ));
            }

            // 이미 차단이어도 회수한다 — 차단 뒤에 남은 토큰(다른 경로로 받은 것)으로 계속 쓰지 못하게.
            $this->userRepository->deleteAllAccessTokens($user);
        });

        $user = $user->fresh();

        HookManager::doAction('core.user.after_block', $user, $context);

        return $user;
    }

    /**
     * 회원 차단을 풉니다 — 활성 상태로 되돌리고 차단 시각을 비운다.
     *
     * @param  User  $user  차단을 풀 회원
     * @param  array{reason_key?: string, source?: string}  $context  사유 문구 키와 출처
     * @return User 갱신된 회원
     *
     * @throws CannotModifySuperAdminException 행위자가 대상보다 낮은 등급일 때
     *
     * @since 7.2.0
     */
    public function unblockUser(User $user, array $context = []): User
    {
        UserGradeGuard::assertActorMayModify($user);

        $context = $this->normalizeBlockContext($context);

        $this->userRepository->update($user, array_merge(
            ['status' => UserStatus::Active->value],
            UserStatus::Active->transitionTimestamps(),
        ));

        $user = $user->fresh();

        HookManager::doAction('core.user.after_unblock', $user, $context);

        return $user;
    }

    /**
     * 회원을 모든 기기에서 로그아웃시킵니다 (관리자의 강제 로그아웃).
     *
     * 토큰을 전부 지운다 — 개발자 화면 웹 세션은 짝 토큰이 사라지면 다음 요청에서 스스로 무효가 된다(`ScreenAuth::user()`).
     * 하위 관리자는 최고관리자를 대상으로 하지 못한다(등급 가드).
     *
     * @param  User  $user  대상 회원
     * @param  User|null  $actor  행위자 (null 이면 시스템 — 외부 인증 확장의 퇴사 처리 등)
     * @return int 지운 토큰 수
     *
     * @throws CannotModifySuperAdminException 행위자가 대상보다 낮은 등급일 때
     *
     * @since 7.2.0
     */
    public function revokeAllSessions(User $user, ?User $actor = null): int
    {
        UserGradeGuard::assertActorMayModify($user, $actor);

        $count = $this->userRepository->deleteAllAccessTokens($user);

        HookManager::doAction('core.user.after_sessions_revoked', $user, $actor, ['count' => $count]);

        return $count;
    }

    /**
     * 최고관리자는 차단 대상이 될 수 없음을 확인합니다 (등급 가드 포함).
     *
     * @param  User  $user  대상 회원
     * @return void 반환값 없음
     *
     * @throws CannotModifySuperAdminException 대상이 최고관리자이거나 행위자가 대상보다 낮은 등급일 때
     */
    private function assertNotSuperAdminTarget(User $user): void
    {
        UserGradeGuard::assertActorMayModify($user);

        if ((bool) $user->is_super) {
            throw new CannotModifySuperAdminException;
        }
    }

    /**
     * 확장 필터가 바꿔 넣은 최고관리자 지정(`is_super`)을 요청한 값으로 되돌립니다.
     *
     * `is_super` 는 모델의 대량 할당 대상이라 회원 생성·수정 데이터 필터를 거치면 확장이 최고관리자를 만들 수 있다. 최고관리자
     * 지정은 관리자 화면 요청(검증·권한·등급 가드를 거친 값)만 정한다 — 필터 결과가 다르면 되돌리고 경고를 남긴다.
     *
     * @param  array<string, mixed>  $data  필터를 거친 데이터
     * @param  mixed  $requested  필터 전 `is_super` (요청에 없으면 null)
     * @param  string  $filter  필터 이름 (경고 기록용)
     * @param  User|null  $user  수정 대상 회원 (생성이면 null)
     * @return array<string, mixed> 되돌린 데이터
     */
    private function revertInjectedSuperFlag(array $data, mixed $requested, string $filter, ?User $user): array
    {
        if (! array_key_exists('is_super', $data)) {
            return $data;
        }

        if ($requested !== null && (bool) $data['is_super'] === (bool) $requested) {
            return $data;
        }

        Log::warning('회원 데이터 필터가 최고관리자 지정을 바꿔 넣어 되돌렸습니다', [
            'filter' => $filter,
            'user_id' => $user?->getKey(),
        ]);

        if ($requested === null) {
            unset($data['is_super']);
        } else {
            $data['is_super'] = $requested;
        }

        return $data;
    }

    /**
     * 차단 문맥을 정리합니다 (알려진 키만, 문자열 길이 제한).
     *
     * @param  array<string, mixed>  $context  호출자 문맥
     * @return array{reason_key: string|null, source: string|null} 정리한 문맥
     */
    private function normalizeBlockContext(array $context): array
    {
        $reason = $context['reason_key'] ?? null;
        $source = $context['source'] ?? null;

        return [
            'reason_key' => is_string($reason) && $reason !== '' ? mb_substr($reason, 0, 100) : null,
            'source' => is_string($source) && $source !== '' ? mb_substr($source, 0, 100) : null,
        ];
    }

    /**
     * 사용자의 언어 설정을 업데이트합니다.
     *
     * @param  User  $user  대상 사용자 모델
     * @param  string  $language  변경할 언어 코드
     * @return User 업데이트된 사용자 모델
     */
    public function updateUserLanguage(User $user, string $language): User
    {
        if ($user->language !== $language) {
            $this->userRepository->update($user, ['language' => $language]);

            return $user->fresh();
        }

        return $user;
    }

    /**
     * 여러 사용자의 상태를 일괄 변경합니다.
     *
     * @param  array<int, string>  $uuids  대상 사용자 UUID 배열
     * @param  string  $status  변경할 상태 ({@see UserStatus} 의 값)
     * @return array{updated_count: int, failed_count: int, failed_reasons: array<int, mixed>} 업데이트 결과
     */
    public function bulkUpdateStatus(array $uuids, string $status): array
    {
        // before_bulk_update 훅 실행
        HookManager::doAction('sirsoft-core.user.before_bulk_update', $uuids, $status);

        $statusEnum = UserStatus::from($status);

        // 정적 라우트(`PATCH users/bulk-status`)는 라우트 모델이 없어 PermissionMiddleware 의
        // 스코프 검사가 통째로 건너뛰어진다. 따라서 상세 경로(`PUT users/{user}`)가 미들웨어로
        // 강제하는 두 축을 서비스 계층에서 재적용한다 — 어느 한 축만 막으면 나머지가 우회로다.
        // 탈퇴 분기보다 먼저 적용해야 한다 — 뒤에 두면 탈퇴 경로가 스코프 검사를 건너뛰는
        // 우회로가 된다(KVE-1919).
        $targets = $this->userRepository->findManyByUuids($uuids);

        // ① 등급 축: 비-슈퍼관리자 액터가 포함시킨 슈퍼 관리자 대상은 제외한다
        // (슈퍼 관리자 무력화 차단 — 슈퍼 세션 유지).
        $gradeAllowed = UserGradeGuard::filterModifiable($targets);

        // ② 스코프 축: 액터의 유효 스코프(self/role/글로벌) 밖 대상은 제외한다.
        // 판정은 상세 경로와 동일한 SSoT(PermissionHelper::checkScopeAccess)에 위임한다 —
        // 여기서 재구현하면 role 분기만 빠지는 식으로 두 경로의 강도가 갈린다.
        $modifiable = PermissionHelper::filterByScope($gradeAllowed, 'core.users.update');

        // 제외는 조용히 하되 결과에는 남긴다 — 200 응답에 제외 건수가 없으면 화면은 고른 전원이
        // 바뀐 것처럼 성공만 안내한다. 두 축의 사유를 따로 실어 운영자가 왜 빠졌는지 알게 한다.
        $excludedCount = count($targets) - count($modifiable);
        $excludedReasons = [];

        if (count($targets) > count($gradeAllowed)) {
            $excludedReasons[] = __('exceptions.cannot_modify_super_admin');
        }

        if (count($gradeAllowed) > count($modifiable)) {
            $excludedReasons[] = __('user.bulk_status_out_of_scope');
        }

        // 일괄 '탈퇴'는 건별 정식 탈퇴로 전환한다 — 상태 컬럼만 바꾸면 익명화와
        // before/after_withdraw 훅이 통째로 생략되어, 본인 탈퇴와 결과가 달라진다.
        // 위에서 등급·스코프로 걸러낸 대상에 한해서만 수행한다.
        if ($statusEnum === UserStatus::Withdrawn) {
            $modifiableUuids = array_map(static fn (User $u): string => $u->uuid, $modifiable);

            $result = $this->bulkWithdraw($modifiableUuids, $status);

            return [
                'updated_count' => $result['updated_count'],
                'failed_count' => $result['failed_count'] + $excludedCount,
                'failed_reasons' => array_values(array_unique(array_merge($excludedReasons, $result['failed_reasons']))),
            ];
        }

        $userIds = array_map(static fn (User $u): int => $u->id, $modifiable);

        if (empty($userIds)) {
            // 훅에는 실제로 바뀐 회원만 싣는다 — 활동 로그 리스너가 이 목록의 회원마다 「상태 변경」 을 남기므로,
            // 등급·범위로 제외된 회원을 실으면 바뀌지 않은 회원에게 변경 기록이 생긴다.
            HookManager::doAction('sirsoft-core.user.after_bulk_update', [], $status, 0);

            return [
                'updated_count' => 0,
                'failed_count' => $excludedCount,
                'failed_reasons' => $excludedReasons,
            ];
        }

        // DB 트랜잭션으로 일괄 업데이트
        $updatedCount = DB::transaction(function () use ($userIds, $statusEnum) {
            // 타임스탬프 자동 설정
            $updateData = ['status' => $statusEnum->value];
            // 개별 경로(updateUser)와 **같은 표**(`transitionTimestamps()`)를 읽는다 — 한쪽만
            // 고치면 일괄은 통과하고 개별은 거부하는(또는 그 반대) 강도 비대칭이 된다.
            //
            // 탈퇴는 위에서 건별 withdrawUser() 로 분기하므로 여기로는 도달하지 않는다.
            if ($statusEnum !== UserStatus::Withdrawn) {
                $updateData = array_merge($updateData, $statusEnum->transitionTimestamps());
            }

            $count = $this->userRepository->updateManyByIds($userIds, $updateData);

            // Active 외 상태로 변경 시 해당 사용자들의 토큰 전체 삭제
            if ($statusEnum !== UserStatus::Active) {
                $this->userRepository->deleteTokensByUserIds($userIds);
                $this->userRepository->deleteSessionsByUserIds($userIds);
            }

            return $count;
        });

        // after_bulk_update 훅 실행 — 실제로 바뀐 회원(등급·범위를 통과한 대상)만 싣는다(위 빈 목록 분기와 같은 이유).
        $changedUuids = array_map(static fn (User $u): string => $u->uuid, $modifiable);
        HookManager::doAction('sirsoft-core.user.after_bulk_update', $changedUuids, $status, $updatedCount);

        return [
            'updated_count' => $updatedCount,
            'failed_count' => $excludedCount,
            'failed_reasons' => $excludedReasons,
        ];
    }

    /**
     * 여러 회원에게 역할을 한꺼번에 더하거나 뺍니다 (회원 목록 「역할 추가·제거」).
     *
     * 정적 라우트(`PATCH users/bulk-roles`)라 미들웨어의 범위 검사가 빠지므로, 일괄 상태 변경과
     * 같은 두 축(등급·범위)을 여기서 다시 건다. 역할 상한은 단건 수정과 같이 **요청 전체**를
     * 거부하고(액터가 부여할 수 없는 역할은 붙이지도 떼지도 못한다), 등급·범위·자기 잠금·마지막 역할로
     * 걸러진 회원은 사유와 함께 돌려준다.
     *
     * 이미 원하는 상태인 회원(추가할 역할을 이미 가짐·뺄 역할을 가지지 않음)은 변경도 제외도 아니므로
     * `unchanged` 에 사유(`already_assigned`/`not_assigned`)와 함께 따로 돌려준다 — 고른 회원 수가
     * 변경·제외·변경 없음의 합으로 맞아떨어지게.
     *
     * @param  array<int, string>  $uuids  대상 회원 UUID
     * @param  array<int, int|string>  $roleIds  더하거나 뺄 역할 ID
     * @param  string  $mode  'add' | 'remove'
     * @return array{updated_count: int, skipped_count: int, skipped: array<int, array{uuid: string, reason: string}>, unchanged_count: int, unchanged: array<int, array{uuid: string, reason: string}>} 처리 결과
     *
     * @throws PermissionEscalationException 액터 상한을 넘는 역할이 포함된 경우
     */
    public function bulkUpdateRoles(array $uuids, array $roleIds, string $mode): array
    {
        $roleIds = array_values(array_unique(array_map('intval', $roleIds)));

        HookManager::doAction('core.user.before_bulk_update_roles', $uuids, $roleIds, $mode);

        // ① 상한: 붙이든 떼든 액터가 부여할 수 없는 역할이면 요청 전체를 거부한다.
        $this->escalationGuard->assertRoleAssignmentWithinActorCeiling($roleIds);

        $targets = $this->userRepository->findManyByUuids($uuids);
        $skipped = [];

        // ② 등급 축 → ③ 범위 축 (일괄 상태 변경과 같은 순서·같은 SSoT)
        $gradeAllowed = UserGradeGuard::filterModifiable($targets);
        foreach ($this->excludedUsers($targets, $gradeAllowed) as $user) {
            $skipped[] = ['uuid' => $user->uuid, 'reason' => 'grade'];
        }

        $modifiable = PermissionHelper::filterByScope($gradeAllowed, 'core.users.update');
        foreach ($this->excludedUsers($gradeAllowed, $modifiable) as $user) {
            $skipped[] = ['uuid' => $user->uuid, 'reason' => 'scope'];
        }

        // ④ 자기 잠금: 액터는 자기 admin 역할을 일괄 작업으로 뗄 수 없다 — 다른 관리자가 있어도 여러 명을 고르다
        // 자기까지 고른 실수로 관리자 화면에서 쫓겨난다. 혼자뿐이면 사유를 last_admin 으로, 아니면 self_admin 으로 알린다.
        $actor = Auth::user();
        $adminRole = $this->roleRepository->findByIdentifier('admin');
        if ($mode === 'remove' && $actor instanceof User && $adminRole && in_array((int) $adminRole->id, $roleIds, true)) {
            $targetIds = array_map(static fn (User $u): int => $u->id, $modifiable);
            $actorTargeted = in_array($actor->id, $targetIds, true);
            $remainingAdmins = $adminRole->users()->whereNotIn('users.id', $targetIds)->count();

            if ($actorTargeted && $actor->roles()->where('roles.id', $adminRole->id)->exists()) {
                $modifiable = array_values(array_filter($modifiable, static fn (User $u): bool => $u->id !== $actor->id));
                $skipped[] = ['uuid' => $actor->uuid, 'reason' => $remainingAdmins === 0 ? 'last_admin' : 'self_admin'];
            }
        }

        // ⑤ 마지막 역할: 빼고 나면 역할이 하나도 남지 않는 회원은 건너뛴다
        // (단건 수정의 「역할을 하나 이상 선택」 규칙과 같다 — 일괄 제거가 단건 폼이 막는 상태를 만들지 않게).
        if ($mode === 'remove') {
            $modifiable = array_values(array_filter($modifiable, function (User $user) use ($roleIds, &$skipped): bool {
                $current = $user->roles()->pluck('roles.id')->map(fn ($id) => (int) $id)->all();
                if ($current !== [] && array_diff($current, $roleIds) === []) {
                    $skipped[] = ['uuid' => $user->uuid, 'reason' => 'last_role'];

                    return false;
                }

                return true;
            }));
        }

        $unchanged = [];
        $changedUsers = DB::transaction(function () use ($modifiable, $roleIds, $mode, $actor, &$unchanged) {
            $changed = [];
            foreach ($modifiable as $user) {
                $before = $user->roles()->pluck('roles.id')->map(fn ($id) => (int) $id)->all();

                if ($mode === 'add') {
                    $attach = array_values(array_diff($roleIds, $before));
                    if ($attach === []) {
                        $unchanged[] = ['uuid' => $user->uuid, 'reason' => 'already_assigned'];

                        continue;
                    }
                    $pivot = ['assigned_by' => $actor instanceof User ? $actor->id : null, 'assigned_at' => now()];
                    $user->roles()->syncWithoutDetaching(array_fill_keys($attach, $pivot));
                    $changed[] = ['user' => $user, 'added' => $attach, 'removed' => []];
                } else {
                    $detach = array_values(array_intersect($roleIds, $before));
                    if ($detach === []) {
                        $unchanged[] = ['uuid' => $user->uuid, 'reason' => 'not_assigned'];

                        continue;
                    }
                    $user->roles()->detach($detach);
                    $changed[] = ['user' => $user, 'added' => [], 'removed' => $detach];
                }
            }

            return $changed;
        });

        // 커밋 후 부수효과 (캐시는 롤백 대상이 아니다). 액터가 자기 역할을 바꿨으면 이 요청이
        // 들고 있는 액터 인스턴스의 판정 캐시도 비운다 — 이어지는 훅이 옛 권한으로 판정하지 않게.
        foreach ($changedUsers as $entry) {
            $entry['user']->flushPermissionCaches();
            if ($actor instanceof User && $entry['user']->id === $actor->id) {
                $actor->unsetRelation('roles');
                $actor->flushPermissionCaches();
            }
        }

        $result = [
            'updated_count' => count($changedUsers),
            'skipped_count' => count($skipped),
            'skipped' => $skipped,
            'unchanged_count' => count($unchanged),
            'unchanged' => $unchanged,
        ];

        HookManager::doAction(
            'core.user.after_bulk_update_roles',
            array_map(static fn (array $entry): int => $entry['user']->id, $changedUsers),
            $roleIds,
            $mode,
            array_map(static fn (array $entry): array => [
                'user_id' => $entry['user']->id,
                'added' => $entry['added'],
                'removed' => $entry['removed'],
            ], $changedUsers),
        );

        return $result;
    }

    /**
     * 회원 등록·수정으로 역할 또는 최고관리자 지정이 바뀌었으면 `core.user.after_update_roles` 를 발행합니다.
     *
     * 개인정보의 안전성 확보조치 기준 제5조③(권한 부여·변경·말소 내역 3년 보관)의 기록 지점이다.
     * 일괄 경로(`bulkUpdateRoles`)는 `core.user.after_bulk_update_roles` 가 따로 남긴다. 바뀐 것이 없으면 발행하지 않는다.
     *
     * @param  User  $user  대상 회원
     * @param  array{attached?: array<int, int|string>, detached?: array<int, int|string>}|null  $roleSync  `sync()` 결과 (역할을 건드리지 않았으면 null)
     * @param  bool  $wasSuper  변경 전 최고관리자 여부
     * @param  string  $source  'create' | 'update'
     * @return void 반환값 없음
     */
    private function dispatchRoleChange(User $user, ?array $roleSync, bool $wasSuper, string $source): void
    {
        $attached = array_values(array_map('intval', $roleSync['attached'] ?? []));
        $detached = array_values(array_map('intval', $roleSync['detached'] ?? []));
        $isSuper = (bool) $user->is_super;
        $superChange = $wasSuper !== $isSuper ? ['from' => $wasSuper, 'to' => $isSuper] : null;

        if ($attached === [] && $detached === [] && $superChange === null) {
            return;
        }

        HookManager::doAction('core.user.after_update_roles', $user, [
            'attached' => $attached,
            'detached' => $detached,
            'is_super' => $superChange,
        ], $source);
    }

    /**
     * 앞 목록에는 있고 뒤 목록에는 없는 회원을 돌려줍니다.
     *
     * @param  iterable<User>  $from  전체 목록
     * @param  array<int, User>  $kept  남은 목록
     * @return array<int, User> 빠진 회원
     */
    private function excludedUsers(iterable $from, array $kept): array
    {
        $keptIds = array_map(static fn (User $u): int => $u->id, $kept);
        $excluded = [];
        foreach ($from as $user) {
            if (! in_array($user->id, $keptIds, true)) {
                $excluded[] = $user;
            }
        }

        return $excluded;
    }

    /**
     * 탈퇴 실패 예외를 운영자에게 보여줄 한 줄 사유로 바꿉니다.
     *
     * @param  Exception  $e  탈퇴 시도에서 발생한 예외
     * @return string 운영자에게 보여줄 실패 사유
     */
    private function describeWithdrawFailure(Exception $e): string
    {
        if ($e instanceof ValidationException) {
            $first = collect($e->errors())->flatten()->first();

            if (is_string($first) && $first !== '') {
                return $first;
            }
        }

        if ($e instanceof CannotDeleteSuperAdminException) {
            return __('exceptions.cannot_delete_super_admin');
        }

        // 알 수 없는 예외의 원문 메시지는 사유로 쓰지 않는다 — 내부 사정(SQL·경로·클래스명)이
        // 운영자 화면으로 새고, 화면 문구 조립에서 파라미터 구분자로 쓰이는 문자(`|` `&` `=`)가
        // 섞이면 안내가 잘린다. 사유는 언어 파일이 소유하는 문구로만 구성한다.
        return __('user.withdraw_failed_unknown');
    }

    /**
     * 일괄 탈퇴를 건별 정식 탈퇴로 수행합니다.
     *
     * @param  array<int, string>  $uuids  대상 사용자 UUID 배열
     * @param  string  $status  요청 상태값 (훅 전달용)
     * @return array{updated_count: int, failed_count: int, failed_reasons: array<int, string>} 처리 결과
     */
    private function bulkWithdraw(array $uuids, string $status): array
    {
        $updatedCount = 0;
        $failedCount = 0;
        $failedReasons = [];
        $withdrawnUuids = [];

        foreach ($uuids as $uuid) {
            $user = $this->userRepository->findByUuid($uuid);

            if (! $user) {
                $failedCount++;
                $failedReasons[] = __('user.not_found');

                continue;
            }

            try {
                $this->withdrawUser($user);
                $updatedCount++;
                $withdrawnUuids[] = $uuid;
            } catch (Exception $e) {
                $failedCount++;
                $failedReasons[] = $this->describeWithdrawFailure($e);

                Log::warning('일괄 탈퇴 건 실패', [
                    'uuid' => $uuid,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // after_bulk_update 훅 실행 — 탈퇴가 실제로 끝난 회원만 싣는다(실패한 회원에 상태 변경 기록이 남지 않게).
        HookManager::doAction('sirsoft-core.user.after_bulk_update', $withdrawnUuids, $status, $updatedCount);

        // 사유를 함께 돌려주지 않으면 화면은 "몇 건 실패" 까지만 말할 수 있다 —
        // 운영자는 왜 안 됐는지 알 방법이 없어 같은 조작을 반복하게 된다.
        return [
            'updated_count' => $updatedCount,
            'failed_count' => $failedCount,
            'failed_reasons' => array_values(array_unique($failedReasons)),
        ];
    }

    // =========================================================================
    // 공개 프로필 관련 메서드
    // =========================================================================

    /**
     * 공개 프로필 정보를 조회합니다 (게시글 정보 제외).
     *
     * 사용자 상태에 따라 차등 데이터를 반환합니다:
     * - active: 전체 정보 (id, name, status, status_label, avatar, bio, created_at)
     * - inactive: 기본 정보만 (bio 제외)
     * - blocked: 최소 정보만 (avatar, bio, created_at 제외)
     * - withdrawn: 익명화된 정보 ("탈퇴한 사용자", 기본 아바타)
     * - 미존재: null 반환
     *
     * 회원이 프로필을 비공개로 골랐으면(7.2.2) 본인이 아닌 사람(관리자 포함)에게는 이름·uuid·상태만 보이고
     * 아바타·소개·가입일은 null, 공개 회원 항목은 빈 목록, `is_private` 은 true 다.
     * 공개면 운영자가 「공개 프로필 노출」을 켠 회원 항목 값을 `fields` 로 싣는다.
     *
     * @param  int  $userId  사용자 ID
     * @param  User|null  $viewer  보는 사람 (비로그인은 null)
     * @return array|null 프로필 데이터 또는 null (미존재)
     */
    public function getPublicProfile(int $userId, ?User $viewer = null): ?array
    {
        $user = $this->userRepository->findById($userId);

        // 미존재 사용자
        if (! $user) {
            return null;
        }

        $status = UserStatus::tryFrom($user->status);

        // 탈퇴한 사용자는 익명화된 정보 반환
        if ($status === UserStatus::Withdrawn) {
            return [
                'uuid' => $user->uuid,
                'name' => __('user.withdrawn_user'),
                'status' => $user->status,
                'status_label' => $status->label(),
                'avatar' => null,
                'bio' => null,
                'created_at' => null,
                'is_withdrawn' => true,
                'is_private' => false,
                'fields' => [],
            ];
        }

        // 상태별 표시 필드 결정
        [$showAvatar, $showBio, $showCreatedAt] = match ($status) {
            UserStatus::Active => [true, true, true],
            UserStatus::Inactive => [true, false, true],
            // 휴면은 "정책상 비활성" 이라 비활성과 같게 둔다 — default 로 흘려보내면 차단 회원과
            // 같은 취급이 되어, 돌아오면 원래대로 보일 프로필이 공개 화면에서 통째로 사라진다.
            UserStatus::Dormant => [true, false, true],
            default => [false, false, false], // blocked 등
        };

        // 회원이 비공개를 골랐으면 본인 말고는 아무것도 보이지 않는다(7.2.2).
        $isPrivate = ! $user->isProfileVisibleTo($viewer);
        if ($isPrivate) {
            [$showAvatar, $showBio, $showCreatedAt] = [false, false, false];
        }

        return [
            'uuid' => $user->uuid,
            // 공개 프로필의 이름은 사이트 기본 영역의 표시 이름이다 — 닉네임으로 보이는 사이트에서 실명이 나가지 않는다.
            'name' => app(DisplayNameResolver::class)->resolve($user),
            'status' => $user->status,
            'status_label' => $status?->label() ?? $user->status,
            // `avatar_url` 은 접근자가 없어 늘 null 이었다 — 아바타 주소의 SSoT 는 getAvatarUrl() 이다
            'avatar' => $showAvatar ? $user->getAvatarUrl() : null,
            'bio' => $showBio ? $user->bio : null,
            'created_at' => $showCreatedAt ? TimezoneHelper::toUserDateString($user->created_at) : null,
            'is_withdrawn' => false,
            'is_private' => $isPrivate,
            // 차단 회원처럼 소개까지 가리는 상태에서는 항목 값도 싣지 않는다.
            'fields' => (! $isPrivate && $showBio) ? $this->publicProfileFields($user) : [],
        ];
    }

    /**
     * 공개 프로필에 보일 회원 항목 값을 반환합니다 (7.2.2).
     *
     * 켜져 있고 「공개 프로필 노출」이 켜진 항목 가운데 관리자 전용이 아닌 항목만, 항목 정렬 순서대로,
     * 값이 빈 항목은 빼고 싣는다. 값 표시는 항목 유형의 보기용 문자열이고, 이미지 항목은 첨부 정보(`files`)를 더 싣는다.
     *
     * @param  User  $user  회원
     * @return array<int, array{key: string, label: string|null, type: string, value_display: string, files?: array<int, array<string, mixed>>}> 공개 항목 목록
     */
    private function publicProfileFields(User $user): array
    {
        $definitions = app(FieldRegistry::class)->active(FieldSet::CORE_USER)
            ->filter(fn (FieldDefinition $definition) => $definition->public_profile
                && $definition->edit_scope !== FieldDefinition::SCOPE_ADMIN_ONLY)
            ->sortBy('sort_order')
            ->values();

        if ($definitions->isEmpty()) {
            return [];
        }

        $values = app(FieldValueService::class);
        $read = $values->read($user, FieldSet::CORE_USER, $definitions);

        $fields = [];
        foreach ($definitions as $definition) {
            $value = $read[$definition->key] ?? null;
            if ($values->isEmpty($definition, $value)) {
                continue;
            }
            $display = $values->display($definition, $value);
            if ($display === null || trim($display) === '') {
                continue;
            }
            $field = [
                'key' => $definition->key,
                'label' => LocalizedValue::pick($definition->name),
                'type' => $definition->type,
                'value_display' => $display,
            ];
            // 이미지 항목은 남이 열 수 있는 첨부 주소를 함께 싣는다 — 첨부 열람 판정이 공개 노출 이미지 항목을 남에게
            // 여는데 주소가 응답에 없으면 화면이 파일 이름 글자밖에 그릴 수 없다. 파일 항목은 남에게 열리지 않아 싣지 않는다.
            if ($definition->type === 'image' && is_array($value)) {
                $field['files'] = $this->publicProfileFiles($value);
            }
            $fields[] = $field;
        }

        return $fields;
    }

    /**
     * 공개 프로필에 실을 첨부 정보를 만듭니다 (내 정보 응답의 첨부 요약에서 내부 식별자를 뺀 모양).
     *
     * @param  array<int, mixed>  $files  항목 값(첨부 요약 목록)
     * @return array<int, array{name: string, url: string, mime_type: string|null, size: int, is_image: bool}> 첨부 정보 목록
     */
    private function publicProfileFiles(array $files): array
    {
        $result = [];
        foreach ($files as $file) {
            if (! is_array($file) || ! is_string($file['url'] ?? null) || $file['url'] === '') {
                continue;
            }
            $mime = is_string($file['mime_type'] ?? null) ? $file['mime_type'] : null;
            $result[] = [
                'name' => (string) ($file['name'] ?? ''),
                'url' => $file['url'],
                'mime_type' => $mime,
                'size' => (int) ($file['size'] ?? 0),
                // 화면이 이미지로 그려도 되는지 — 스크립트를 품을 수 있는 형식은 이미지로 보지 않는다
                'is_image' => InlineMediaPolicy::isInlineImage($mime),
            ];
        }

        return $result;
    }
}
