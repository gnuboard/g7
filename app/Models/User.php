<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Contracts\UniqueIdServiceInterface;
use App\Enums\MenuPermissionType;
use App\Enums\PasswordExpiryPolicy;
use App\Enums\PermissionType;
use App\Enums\ScopeType;
use App\Enums\UserStatus;
use App\Extension\Storage\CoreStorageDriver;
use App\Helpers\TimezoneHelper;
use App\Services\MobilePolicyService;
use App\Support\NicknameNormalizer;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Schema\Builder as SchemaBuilder;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * 닉네임 컬럼 최대 길이 (마이그레이션에서 명시한 값)
     */
    public const NICKNAME_MAX_LENGTH = 50;

    /**
     * 표시 이름을 계산하는 데 필요한 컬럼 (7.2.0).
     *
     * 회원 관계를 컬럼 제한으로 읽을 때(`with('user:id,name')` 꼴)는 이 목록을 쓴다. 이름만 읽으면 닉네임 사이트에서
     * 표시 이름을 계산할 수 없고, 상태가 없으면 탈퇴 회원을 가려내지 못한다. {@see self::displayColumns()}
     *
     * @var array<int, string>
     */
    public const DISPLAY_COLUMNS = ['id', 'uuid', 'name', 'nickname', 'email', 'status', 'display_name_kind'];

    /** @var array<string, array> 활동 로그 추적 필드 */
    public static array $activityLogFields = [
        'name' => ['label_key' => 'activity_log.fields.name', 'type' => 'text'],
        'nickname' => ['label_key' => 'activity_log.fields.nickname', 'type' => 'text'],
        'email' => ['label_key' => 'activity_log.fields.email', 'type' => 'text'],
        'language' => ['label_key' => 'activity_log.fields.language', 'type' => 'text'],
        'timezone' => ['label_key' => 'activity_log.fields.timezone', 'type' => 'text'],
        'country' => ['label_key' => 'activity_log.fields.country', 'type' => 'text'],
        'status' => ['label_key' => 'activity_log.fields.status', 'type' => 'enum', 'enum' => UserStatus::class],
        'is_super' => ['label_key' => 'activity_log.fields.is_super', 'type' => 'boolean'],
        'homepage' => ['label_key' => 'activity_log.fields.homepage', 'type' => 'text'],
        'mobile' => ['label_key' => 'activity_log.fields.mobile', 'type' => 'text'],
        'phone' => ['label_key' => 'activity_log.fields.phone', 'type' => 'text'],
        'zipcode' => ['label_key' => 'activity_log.fields.zipcode', 'type' => 'text'],
        'address' => ['label_key' => 'activity_log.fields.address', 'type' => 'text'],
        'address_detail' => ['label_key' => 'activity_log.fields.address_detail', 'type' => 'text'],
        'bio' => ['label_key' => 'activity_log.fields.bio', 'type' => 'text'],
        'admin_memo' => ['label_key' => 'activity_log.fields.admin_memo', 'type' => 'text'],
    ];

    /**
     * 권한별 effective scope 캐시 (인스턴스 레벨)
     *
     * @var array<string, string|null|false>
     */
    protected array $effectiveScopeCache = [];

    /**
     * 보유 권한 부여 내역 캐시 (인스턴스 레벨)
     *
     * 한 요청에서 권한 판정은 수십~수백 번 일어난다 — 레이아웃 노드마다, 목록 행마다,
     * 리소스 필드마다 부른다. 판정마다 DB 에 물으면 노드/행 수에 비례해 쿼리가 늘어난다.
     * 첫 판정에서 `roles.permissions` 를 한 번 적재해 두고 이후로는 배열만 본다.
     *
     * 캐시 수명은 **모델 인스턴스**, 즉 요청 스코프다. 크로스 요청 캐시를 두지 않으므로
     * 권한을 바꾸면 다음 요청부터 즉시 반영된다.
     *
     * 구조: 권한 식별자 ⇒ [{type, scope_type}, ...] (같은 권한을 여러 역할이 주면 여러 건)
     *
     * @var array<string, array<int, array{type: string|null, scope_type: string|null}>>|null
     */
    protected ?array $permissionGrantsCache = null;

    /**
     * 테이블명
     *
     * @var string
     */
    protected $table = 'users';

    /**
     * 기본키
     *
     * @var string
     */
    protected $primaryKey = 'id';

    /**
     * 타임스탬프 사용 여부
     *
     * @var bool
     */
    public $timestamps = true;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'name',
        'nickname',
        'email',
        'password',
        'language',
        'is_super',
        'timezone',
        'country',
        'status',
        'homepage',
        'mobile',
        'phone',
        'zipcode',
        'address',
        'address_detail',
        'signature',
        'bio',
        'avatar',
        'admin_memo',
        'ip_address',
        'last_login_at',
        'withdrawn_at',
        'blocked_at',
        'dormant_at',
        'dormant_notified_at',
        'identity_verified_at',
        'identity_verified_provider',
        'identity_verified_purpose_last',
        'identity_hash',
        'mobile_verified_at',
        'failed_login_attempts',
        'locked_until',
        'locked_permanently',
        'last_failed_login_at',
        'password_changed_at',
        'password_change_required',
        'password_expiry_policy',
        'password_expiry_notified_at',
        'password_expired_processed_at',
        'password_change_postponed_until',
        'search_history_auto_save',
        // 회원 항목·표시 이름·닉네임 정책(7.2.0) — 요청 검증이 받지 않는 칸이라 서비스 계층만 채운다
        'display_name_kind',
        'nickname_normalized',
        'nickname_unique_key',
        'nickname_changed_at',
        // 휴대폰 중복 금지(7.2.2) — saving 이벤트가 채운다
        'mobile_unique_key',
        'required_fields_deferred_at',
        // 프로필 공개 여부(7.2.2) — 본인 수정 경로에서 서비스 계층만 채운다(관리자 경로의 값은 서비스가 버린다)
        'profile_public',
        'profile_public_changed_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'id',
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'blocked_at' => 'datetime',
            'dormant_at' => 'datetime',
            'dormant_notified_at' => 'datetime',
            'identity_verified_at' => 'datetime',
            'mobile_verified_at' => 'datetime',
            'is_super' => 'boolean',
            'failed_login_attempts' => 'integer',
            'locked_until' => 'datetime',
            'locked_permanently' => 'boolean',
            'last_failed_login_at' => 'datetime',
            'nickname_changed_at' => 'datetime',
            'required_fields_deferred_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'password_change_required' => 'boolean',
            'password_expiry_policy' => PasswordExpiryPolicy::class,
            'password_expiry_notified_at' => 'datetime',
            'password_expired_processed_at' => 'datetime',
            'password_change_postponed_until' => 'datetime',
            'search_history_auto_save' => 'boolean',
            'profile_public' => 'boolean',
            'profile_public_changed_at' => 'datetime',
        ];
    }

    /**
     * 이 회원의 공개 프로필(소개, 아바타, 공개 회원 항목, 작성 글 모아보기)을 보는 사람에게 보일지 판정합니다.
     *
     * 회원이 공개를 골랐거나 보는 사람이 본인이면 보인다. 관리자도 공개 화면에서는 남과 같이 본다
     * (관리자 열람은 관리자 화면 몫이다).
     *
     * @param  User|null  $viewer  보는 사람 (비로그인은 null)
     * @return bool 보이면 true
     */
    public function isProfileVisibleTo(?User $viewer): bool
    {
        if ($this->profile_public !== false) {
            return true;
        }

        return $viewer !== null && $viewer->is($this);
    }

    /**
     * Route Model Binding에 사용할 키 이름을 반환합니다.
     *
     * @return string 라우트 키 이름
     */
    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * 알림 발송 시 사용할 수신자 선호 로케일을 반환합니다.
     *
     * 사용자 언어 SSoT 는 users.language 컬럼입니다. 지원 로케일이면 해당 값을,
     * 빈값/미지원 로케일이면 사이트 기본 로케일을 반환합니다. (요청자 locale 폴백 없음)
     *
     * @return string|null 지원 로케일이면 해당 값, 아니면 사이트 기본 로케일
     */
    public function preferredLocale(): ?string
    {
        $supported = config('app.supported_locales', ['ko', 'en']);

        return ($this->language && in_array($this->language, $supported, true))
            ? $this->language
            : config('app.locale', 'ko');
    }

    /**
     * 모델 부팅 시 UUID 자동 생성을 등록합니다.
     *
     * @return void
     */
    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $user) {
            if (empty($user->uuid)) {
                $user->uuid = app(UniqueIdServiceInterface::class)->generateUuid();
            }
        });

        // 휴대폰 중복 금지(7.2.2) — 휴대폰을 저장하는 모든 경로(가입·추가 정보·내 정보·관리자 추가·수정·외부 인증 동기화)가
        // 같은 키를 남기게 모델 저장 시점에 채운다. 꺼져 있으면 비운다. unique 인덱스가 동시 저장 경합을 막는다.
        static::saving(function (self $user) {
            if ($user->exists && ! $user->isDirty('mobile')) {
                return;
            }

            $user->mobile_unique_key = self::resolveMobileUniqueKey($user->mobile);
        });
    }

    /**
     * 저장할 휴대폰 중복 키를 계산합니다 (중복 금지가 꺼져 있거나 판정할 수 없으면 null).
     *
     * 설치 초기처럼 회원 항목 정의를 아직 읽을 수 없는 시점에는 키를 남기지 않는다 — 중복 금지는 기본 꺼짐이고,
     * 켜는 순간 서비스가 전체 키를 다시 채운다.
     *
     * @param  mixed  $mobile  휴대폰 번호
     * @return string|null 키
     */
    private static function resolveMobileUniqueKey(mixed $mobile): ?string
    {
        try {
            return app(MobilePolicyService::class)->storedKey($mobile);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * 사용자의 약관 동의 이력들과의 관계를 정의합니다.
     *
     * @return HasMany 약관 동의 이력 관계
     */
    public function consents(): HasMany
    {
        return $this->hasMany(UserConsent::class);
    }

    /**
     * 이전 비밀번호 해시 이력 관계 (재사용 금지 판정)
     *
     * @return HasMany 비밀번호 이력 관계
     */
    public function passwordHistories(): HasMany
    {
        return $this->hasMany(UserPasswordHistory::class);
    }

    /**
     * 최근 검색어 관계 (검색 범위별)
     *
     * @return HasMany 최근 검색어 관계
     */
    public function searchHistories(): HasMany
    {
        return $this->hasMany(UserSearchHistory::class);
    }

    /**
     * 사용자가 생성한 모듈들과의 관계를 정의합니다.
     *
     * @return HasMany
     */
    public function modules()
    {
        return $this->hasMany(Module::class, 'created_by');
    }

    /**
     * 사용자가 생성한 플러그인들과의 관계를 정의합니다.
     *
     * @return HasMany
     */
    public function plugins()
    {
        return $this->hasMany(Plugin::class, 'created_by');
    }

    /**
     * 사용자가 가진 역할들과의 관계를 정의합니다.
     *
     * @return BelongsToMany 역할 관계 (user_roles 피벗)
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')
            ->withPivot(['assigned_at', 'assigned_by'])
            ->withTimestamps();
    }

    /**
     * 사용자의 개별 메뉴 권한들과의 관계를 정의합니다.
     *
     * @deprecated role_menus 피벗 테이블 사용. 역할 기반 권한을 사용하세요.
     *
     * @return HasMany 개별 메뉴 권한 관계
     */
    public function menuPermissions(): HasMany
    {
        return $this->hasMany(MenuPermission::class);
    }

    /**
     * 특정 권한을 가지고 있는지 확인합니다.
     *
     * @param  string  $permission  권한 식별자
     * @param  PermissionType|null  $type  권한 타입 (null이면 타입 구분 없이 체크)
     * @return bool 권한 보유 여부
     */
    public function hasPermission(string $permission, ?PermissionType $type = null): bool
    {
        $grants = $this->permissionGrants()[$permission] ?? null;

        if ($grants === null) {
            return false;
        }

        if ($type === null) {
            return true;
        }

        foreach ($grants as $grant) {
            if ($grant['type'] === $type->value) {
                return true;
            }
        }

        return false;
    }

    /**
     * 보유 권한 부여 내역을 반환합니다 (인스턴스 캐시).
     *
     * 역할 → 권한을 한 번만 적재하고, 이후 판정은 전부 이 배열에서 이루어집니다.
     * 사용 여부(is_active)가 꺼진 역할의 권한은 넣지 않습니다.
     *
     * @return array<string, array<int, array{type: string|null, scope_type: string|null}>> 권한 식별자 ⇒ 부여 내역
     */
    protected function permissionGrants(): array
    {
        if ($this->permissionGrantsCache !== null) {
            return $this->permissionGrantsCache;
        }

        $grants = [];

        // 이미 eager load 된 관계가 있으면 그것을 쓴다. `roles()` 쿼리를 다시 돌리면, 사용자
        // 여럿을 한 번에 판정하는 경로(알림 수신자 루프)에서 쿼리가 **사람 수에 비례해** 늘어난다.
        // 적재되지 않았으면 종전대로 조회하므로 단건 판정의 동작은 그대로다.
        $roles = $this->relationLoaded('roles')
            && $this->roles->every(static fn (Role $role): bool => $role->relationLoaded('permissions'))
            ? $this->roles
            : $this->roles()->with('permissions')->get();

        foreach ($roles as $role) {
            // 사용 여부를 끈 역할의 권한은 즉시 회수된다(제품 결정 2026-10-09). 역할 자체는 회원에게
            // 남아 있어 다시 켜면 권한이 돌아온다. 이 배열이 hasPermission·isAdmin·scope 판정의 단일 원천이다.
            if (! $role->is_active) {
                continue;
            }

            foreach ($role->permissions as $permission) {
                $grants[$permission->identifier][] = [
                    'type' => $this->enumValue($permission->type),
                    'scope_type' => $this->enumValue($permission->pivot->scope_type ?? null),
                ];
            }
        }

        return $this->permissionGrantsCache = $grants;
    }

    /**
     * Enum 또는 원시 값을 문자열로 정규화합니다.
     *
     * 캐스팅 설정 유무에 따라 Enum 인스턴스와 문자열이 섞여 들어오므로 한 형태로 맞춥니다.
     *
     * @param  mixed  $value  Enum 인스턴스 · 문자열 · null
     * @return string|null 정규화된 문자열 (부재 시 null)
     */
    private function enumValue(mixed $value): ?string
    {
        if ($value instanceof \BackedEnum) {
            return (string) $value->value;
        }

        return $value === null ? null : (string) $value;
    }

    /**
     * 권한 판정 캐시를 비웁니다.
     *
     * 같은 인스턴스에서 역할을 바꾼 직후 다시 판정해야 하는 경우에 호출합니다.
     * (역할 동기화 서비스가 호출하며, 일반 조회 경로에서는 필요하지 않습니다)
     *
     * @return void
     */
    public function flushPermissionCaches(): void
    {
        $this->permissionGrantsCache = null;
        $this->effectiveScopeCache = [];
    }

    /**
     * 여러 권한을 가지고 있는지 확인합니다.
     *
     * @param  array  $permissions  권한 식별자 배열
     * @param  bool  $requireAll  모든 권한이 필요한지 여부 (true: AND, false: OR)
     * @param  PermissionType|null  $type  권한 타입 (null이면 타입 구분 없이 체크)
     * @return bool 권한 보유 여부 ($requireAll 에 따라 AND/OR)
     */
    public function hasPermissions(array $permissions, bool $requireAll = true, ?PermissionType $type = null): bool
    {
        // 같은 권한 집합을 hasPermission 과 공유한다 — 권한 개수만큼 쿼리가 늘지 않는다.
        // 비교 기준(고유 매칭 수 vs 인자 개수)은 종전과 동일하게 유지한다.
        $matched = 0;

        foreach (array_unique($permissions) as $permission) {
            if ($this->hasPermission($permission, $type)) {
                $matched++;
            }
        }

        return $requireAll ? $matched === count($permissions) : $matched > 0;
    }

    /**
     * 해당 권한에 대한 effective scope를 반환합니다.
     *
     * 사용자가 보유한 역할들의 scope_type을 수집하여 union 정책을 적용합니다.
     * 우선순위: null(전체) > 'role'(소유역할) > 'self'(본인)
     * 인스턴스 레벨 캐싱으로 동일 권한 반복 조회 시 DB 쿼리를 방지합니다.
     *
     * @param  string  $identifier  권한 식별자
     * @return string|null null(전체), 'role'(소유역할), 'self'(본인)
     */
    public function getEffectiveScopeForPermission(string $identifier): ?string
    {
        // 캐시 히트 시 즉시 반환 (false = 캐시된 null과 구분)
        if (array_key_exists($identifier, $this->effectiveScopeCache)) {
            return $this->effectiveScopeCache[$identifier];
        }

        // 같은 권한 집합에서 scope_type 만 뽑는다 — 권한마다 쿼리를 다시 내지 않는다.
        $values = array_column($this->permissionGrants()[$identifier] ?? [], 'scope_type');

        // 권한 미보유 시 null 반환 (기본값: 전체 접근)
        if ($values === []) {
            return $this->effectiveScopeCache[$identifier] = null;
        }

        // union 정책: 하나라도 null → 전체 접근
        if (in_array(null, $values, true)) {
            return $this->effectiveScopeCache[$identifier] = null;
        }

        // 하나라도 'role' → role 적용
        if (in_array(ScopeType::Role->value, $values, true)) {
            return $this->effectiveScopeCache[$identifier] = 'role';
        }

        // 모두 'self' → self
        return $this->effectiveScopeCache[$identifier] = 'self';
    }

    /**
     * 특정 역할을 가지고 있는지 확인합니다.
     *
     * @param  string  $role  역할 식별자
     * @return bool 역할 보유 여부
     */
    public function hasRole(string $role): bool
    {
        return $this->roles()->where('identifier', $role)->exists();
    }

    /**
     * 여러 역할을 가지고 있는지 확인합니다.
     *
     * @param  array  $roles  역할 식별자 배열
     * @param  bool  $requireAll  모든 역할이 필요한지 여부 (true: AND, false: OR)
     * @return bool 역할 보유 여부 ($requireAll 에 따라 AND/OR)
     */
    public function hasRoles(array $roles, bool $requireAll = true): bool
    {
        $userRoles = $this->roles()->whereIn('identifier', $roles)->count();

        return $requireAll ? $userRoles === count($roles) : $userRoles > 0;
    }

    /**
     * 관리자인지 확인합니다.
     *
     * 사용자가 보유한 권한 중 type='admin'인 권한이 하나라도 있으면 관리자로 판단합니다.
     *
     * @return bool 관리자 여부
     */
    public function isAdmin(): bool
    {
        // 같은 권한 집합을 재사용한다 — 관리자 판정은 미들웨어·리소스·레이아웃에서 반복 호출된다.
        foreach ($this->permissionGrants() as $grants) {
            foreach ($grants as $grant) {
                if ($grant['type'] === PermissionType::Admin->value) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * 비밀번호가 설정된 회원인지 확인합니다.
     *
     * 소셜 로그인처럼 외부 인증으로만 가입한 회원은 비밀번호가 NULL 이다. 접근자·`hashed` 캐스트를 거치지 않도록
     * 저장 속성을 직접 읽는다. 열 일부만 조회해 비밀번호 속성이 아예 없으면 알 수 없으므로 「있음」으로 본다 —
     * 비밀번호 없는 회원 분기는 모르는 상태에서 열리면 안 된다.
     *
     * @return bool 비밀번호가 있으면 true
     */
    public function hasPassword(): bool
    {
        $attributes = $this->getAttributes();

        if (! array_key_exists('password', $attributes)) {
            return true;
        }

        return $attributes['password'] !== null && $attributes['password'] !== '';
    }

    /**
     * 슈퍼 관리자인지 확인합니다.
     *
     * 슈퍼 관리자는 삭제할 수 없으며, 다른 관리자의 권한을 관리할 수 있습니다.
     *
     * @return bool 슈퍼 관리자 여부
     */
    public function isSuperAdmin(): bool
    {
        return $this->is_super === true;
    }

    /**
     * 슈퍼 관리자만 조회합니다.
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeSuperAdmins($query)
    {
        return $query->where('is_super', true);
    }

    /**
     * 특정 메뉴에 대한 권한을 가지고 있는지 확인합니다.
     *
     * role_menus 피벗 테이블을 통해 역할 기반 권한을 확인합니다. 사용 여부를 끈 역할은 제외합니다.
     *
     * @param  int  $menuId  메뉴 ID
     * @param  MenuPermissionType|string  $permissionType  권한 유형 (read, write, delete)
     * @return bool 메뉴 권한 보유 여부
     */
    public function hasMenuPermission(int $menuId, MenuPermissionType|string $permissionType = 'read'): bool
    {
        $type = $permissionType instanceof MenuPermissionType
            ? $permissionType->value
            : $permissionType;

        // 역할 기반 권한 확인 (role_menus 피벗 테이블)
        return $this->roles()
            ->where('roles.is_active', true)
            ->whereHas('menus', function ($query) use ($menuId, $type) {
                $query->where('menus.id', $menuId)
                    ->wherePivot('permission_type', $type);
            })
            ->exists();
    }

    /**
     * 특정 slug의 메뉴에 대한 접근 권한을 가지고 있는지 확인합니다.
     *
     * role_menus 피벗 테이블을 통해 역할 기반 메뉴 접근 권한을 확인합니다. 사용 여부를 끈 역할은 제외합니다.
     *
     * @param  string  $slug  메뉴 slug (예: 'admin-users')
     * @param  MenuPermissionType|string  $permissionType  권한 유형 (read, write, delete)
     * @return bool 메뉴 접근 권한 보유 여부
     */
    public function hasMenuAccessBySlug(string $slug, MenuPermissionType|string $permissionType = 'read'): bool
    {
        $type = $permissionType instanceof MenuPermissionType
            ? $permissionType->value
            : $permissionType;

        return $this->roles()
            ->where('roles.is_active', true)
            ->whereHas('menus', function ($query) use ($slug, $type) {
                $query->where('menus.slug', $slug)
                    ->where('role_menus.permission_type', $type);
            })
            ->exists();
    }

    /**
     * 사용자가 생성한 메뉴들과의 관계를 정의합니다.
     *
     * @return HasMany
     */
    public function menus()
    {
        return $this->hasMany(Menu::class, 'created_by');
    }

    /**
     * 사용자의 시간대를 반환합니다.
     * 설정되지 않은 경우 기본 사용자 시간대를 반환합니다.
     *
     * @return string 시간대 식별자 (예: Asia/Seoul)
     */
    public function getTimezone(): string
    {
        return $this->timezone ?? config('app.default_user_timezone', 'Asia/Seoul');
    }

    /**
     * 사용자의 아바타 첨부파일과의 관계를 정의합니다.
     *
     * attachments 테이블의 다형성 관계를 사용합니다.
     * collection='avatar'로 아바타 전용 첨부파일을 구분합니다.
     *
     * @return MorphOne 아바타 첨부파일 관계
     */
    public function avatarAttachment(): MorphOne
    {
        return $this->morphOne(Attachment::class, 'attachmentable')
            ->where('collection', 'avatar');
    }

    /**
     * 아바타 이미지 URL을 반환합니다.
     *
     * attachments 테이블의 다형성 관계를 사용하여 아바타를 조회합니다.
     * 관계가 없으면 레거시 avatar 필드를 확인합니다.
     *
     * @return string|null 아바타 URL (없으면 null)
     */
    public function getAvatarUrl(): ?string
    {
        // 새로운 방식: attachments 테이블 다형성 관계
        $attachment = $this->avatarAttachment;
        if ($attachment) {
            return $attachment->download_url;
        }

        // 레거시 방식: avatar 필드 (하위 호환)
        if (! empty($this->avatar)) {
            // `public/storage` 링크가 없는 호스팅(B-3)에서는 정적 `/storage/...` 가 404 이므로
            // 읽기 전용 서빙 라우트 URL 로 전환한다 — public 디스크 URL 생성과 같은 판정(SSoT).
            //
            // 두 분기를 손으로 조립하지 않고 **스토리지 드라이버에게 묻는다.** 손조립은
            // `disks.public.url` 설정(운영자가 public 디스크를 CDN 으로 돌리는 경우)과
            // `core.storage.filter_url` 훅(확장이 서명 URL·도메인으로 갈아끼우는 자리)을
            // 둘 다 우회해, 그 사이트에서 **레거시 아바타만** 다른 곳을 가리킨다.
            // 링크 가용 판정과 대체 서빙 URL 형태도 그 드라이버(`ResolvesPublicUrl`)가 이미
            // 같은 SSoT 로 처리하므로, 여기서 분기를 복제할 이유가 없다.
            //
            // 보안: 요청 Host 가 아니라 설정 주소 기준이다 — 직접 URL 은 public 디스크 주소
            // (`{APP_URL}/storage` 파생 또는 운영자 지정), 대체 서빙 라우트는 `APP_URL` 오리진을 싣는다.
            return (new CoreStorageDriver('public'))->url('attachments/avatars', $this->avatar);
        }

        return null;
    }

    /**
     * 탈퇴하지 않은 사용자만 조회합니다.
     *
     * ⚠ 이름과 달리 "활성(Active)" 이 아니라 **"탈퇴 아님"** 이다 — `inactive`·`blocked`·
     * `pending_verification`·`dormant` 가 모두 통과한다. 활성 회원만 골라야 하는 자리
     * (통지 발송 대상 등)에서 이 스코프에 기대면 차단·휴면 회원에게도 메일이 나가므로,
     * 그런 자리는 `where('status', UserStatus::Active)` 를 명시한다.
     *
     * @param  Builder  $query  적용 대상 쿼리
     * @return void 쿼리에 조건을 직접 더한다
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('withdrawn_at')
            ->where('status', '!=', UserStatus::Withdrawn);
    }

    /**
     * 탈퇴한 사용자만 조회합니다.
     *
     * @param  Builder  $query  적용 대상 쿼리
     * @return void 쿼리에 조건을 직접 더한다
     */
    public function scopeWithdrawn(Builder $query): void
    {
        $query->whereNotNull('withdrawn_at')
            ->where('status', UserStatus::Withdrawn);
    }

    /**
     * 표시 이름 계산에 필요한 컬럼을 eager load 제약 문자열로 반환합니다 (7.2.0).
     *
     * 예: `->with('user:'.User::displayColumns())`, `->with(['creator:'.User::displayColumns('avatar')])`.
     * 관계 이름 뒤에 `:id,name` 을 직접 적지 않는다.
     *
     * @param  string  ...$extra  함께 읽을 컬럼
     * @return string 쉼표로 이은 컬럼 목록
     */
    public static function displayColumns(string ...$extra): string
    {
        return implode(',', array_values(array_unique([...self::DISPLAY_COLUMNS, ...$extra])));
    }

    /**
     * 탈퇴한 사용자인지 확인합니다.
     *
     * @return bool 탈퇴 여부
     */
    public function isWithdrawn(): bool
    {
        return $this->withdrawn_at !== null && $this->status === UserStatus::Withdrawn->value;
    }

    /**
     * 사용자를 탈퇴 처리합니다.
     *
     * 이름, 이메일, 닉네임에 suffix를 추가하여 익명화하고,
     * 상태를 'withdrawn'으로 변경하며 탈퇴 일시를 기록합니다.
     *
     * @return bool 저장 성공 여부
     */
    public function withdraw(): bool
    {
        // 멱등 가드 — 이미 탈퇴한 계정에 다시 호출해도 접미사가 겹쳐 붙지 않는다.
        if ($this->isWithdrawn()) {
            return true;
        }

        $now = now();
        // 사람이 읽는 접미사 날짜 — 사이트 시간대(UTC 날짜면 한국 시간 새벽 탈퇴가 전날로 찍힌다)
        $dateSuffix = $now->copy()->setTimezone(TimezoneHelper::getSiteTimezone())->format('Ymd'); // 예: 20260127

        // name/email 은 마이그레이션에서 길이를 지정하지 않은 문자열 컬럼이므로
        // 스키마 기본 길이(AppServiceProvider 의 defaultStringLength)를 그대로 따른다.
        // 여기에 리터럴을 박으면 기본 길이를 바꾸는 순간 조용히 어긋난다.
        $defaultLength = SchemaBuilder::$defaultStringLength ?? 255;

        // 이름에 suffix 추가 (있는 경우만)
        if ($this->name) {
            $this->name = $this->appendWithdrawnSuffix($this->name, '_탈퇴_'.$dateSuffix, $defaultLength);
        }

        // 이메일에 suffix 추가 (필수)
        //
        // 접미사에 사용자 ID 를 포함해 구조적으로 유일하게 만든다. 날짜만 붙이면
        // 같은 이메일로 재가입한 회원이 같은 날 다시 탈퇴할 때 email unique 에
        // 걸려 탈퇴가 실패한다(공개이슈 #112).
        $this->email = $this->appendWithdrawnSuffix(
            $this->email,
            '_deleted_'.$dateSuffix.'_'.$this->id,
            $defaultLength,
        );

        // 닉네임에 suffix 추가 (있는 경우만, 날짜 없이)
        if ($this->nickname) {
            // nickname 은 마이그레이션에서 길이를 명시(50)한 컬럼이다.
            // 접미사에 회원 ID 를 넣어 구조적으로 유일하게 만든다(7.2.0) — 닉네임 중복 금지가 켜진 사이트에서 같은 닉네임으로
            // 재가입한 회원이 다시 탈퇴해도 서로 겹치지 않는다. 탈퇴 회원의 표시 이름은 「탈퇴한 회원」 문구라 접미사는 화면에 나가지 않는다.
            $this->nickname = $this->appendWithdrawnSuffix($this->nickname, '_탈퇴_'.$this->id, self::NICKNAME_MAX_LENGTH);
        }

        // 탈퇴한 회원의 닉네임은 중복 검사에서 빠진다 — 같은 닉네임을 다른 회원이 다시 쓸 수 있다.
        $this->nickname_normalized = NicknameNormalizer::normalize($this->nickname);
        $this->nickname_unique_key = null;

        // 상태 변경
        $this->status = UserStatus::Withdrawn->value;
        $this->withdrawn_at = $now;

        return $this->save();
    }

    /**
     * 탈퇴 접미사를 컬럼 길이 안에서 부착합니다.
     *
     * 원값이 길면 접미사 길이만큼 앞을 잘라 붙입니다 — 자르지 않으면 접미사가 컬럼
     * 길이를 넘겨 strict mode 저장 예외가 나고, 탈퇴가 중간에서 실패합니다.
     *
     * @param  string  $value  원본 값
     * @param  string  $suffix  부착할 접미사
     * @param  int  $maxLength  컬럼 최대 길이
     * @return string 접미사가 부착된 값
     */
    protected function appendWithdrawnSuffix(string $value, string $suffix, int $maxLength): string
    {
        $available = $maxLength - mb_strlen($suffix);

        if ($available < 0) {
            $available = 0;
        }

        return mb_substr($value, 0, $available).$suffix;
    }
}
