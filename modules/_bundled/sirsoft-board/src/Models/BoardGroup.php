<?php

namespace Modules\Sirsoft\Board\Models;

use App\Casts\AsUnicodeJson;
use App\Models\User;
use App\Support\LocalizedValue;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Sirsoft\Board\Database\Factories\BoardGroupFactory;

/**
 * 게시판 그룹 모델
 *
 * 게시판을 묶는 단위다. 게시판은 그룹 하나에만 속한다(`boards.board_group_id`).
 * - 사용 여부(`is_active`)는 표시만 끈다 — 그룹 메인이 404 가 되고 게시판 모음의 그룹 묶음에서 빠진다.
 *   접근 제한과 그룹 관리자 위임은 사용 여부와 무관하게 유지된다(보안 설정이 표시 토글로 풀리지 않게).
 * - 접근 제한(`use_access_restriction`)을 켜면 접근 명단(`board_group_access`)의 회원·역할만 그룹 게시판을 본다.
 *   판정은 `Support\BoardGroupAccess` 한 곳이 한다.
 * - 그룹 관리자는 동적 역할 `sirsoft-board.groups.{slug}.admin` 의 회원이다(`Services\BoardGroupRoleService`).
 *
 * @property int $id
 * @property string $slug
 * @property array|null $name
 * @property array|null $description
 * @property int $display_order
 * @property bool $is_active
 * @property bool $use_access_restriction
 */
class BoardGroup extends Model
{
    use HasFactory;

    /** 그룹 관리자 역할 식별자 접두사 */
    public const ROLE_PREFIX = 'sirsoft-board.groups.';

    /** 그룹 관리자 역할 식별자 접미사 */
    public const ROLE_SUFFIX = '.admin';

    /** @var array<string, array> 활동 로그 추적 필드 */
    public static array $activityLogFields = [
        'display_order' => ['label_key' => 'sirsoft-board::activity_log.fields.display_order', 'type' => 'number'],
        'is_active' => ['label_key' => 'sirsoft-board::activity_log.fields.is_active', 'type' => 'boolean'],
        'use_access_restriction' => ['label_key' => 'sirsoft-board::activity_log.fields.use_access_restriction', 'type' => 'boolean'],
    ];

    /**
     * 테이블명
     */
    protected $table = 'board_groups';

    /**
     * 대량 할당 가능한 속성
     */
    protected $fillable = [
        'slug',
        'name',
        'description',
        'display_order',
        'is_active',
        'use_access_restriction',
        'created_by',
        'updated_by',
    ];

    /**
     * 팩토리 생성
     *
     * @return BoardGroupFactory 게시판 그룹 팩토리
     */
    protected static function newFactory(): BoardGroupFactory
    {
        return BoardGroupFactory::new();
    }

    /**
     * 모델 부트 — slug 는 만든 뒤 바꾸지 않는다(그룹 관리자 역할 식별자가 slug 를 쓴다).
     *
     * @return void 반환값 없음
     */
    protected static function boot(): void
    {
        parent::boot();

        static::updating(function (BoardGroup $group): void {
            if ($group->isDirty('slug')) {
                $group->slug = $group->getOriginal('slug');
            }
        });
    }

    /**
     * 속성 캐스팅
     *
     * @return array<string, mixed> 캐스팅 정의
     */
    protected function casts(): array
    {
        return [
            'name' => AsUnicodeJson::class,
            'description' => AsUnicodeJson::class,
            'display_order' => 'integer',
            'is_active' => 'boolean',
            'use_access_restriction' => 'boolean',
        ];
    }

    /**
     * 소속 게시판 관계
     *
     * @return HasMany 게시판 관계
     */
    public function boards(): HasMany
    {
        return $this->hasMany(Board::class, 'board_group_id');
    }

    /**
     * 접근 명단 관계
     *
     * @return HasMany 접근 명단 관계
     */
    public function accessEntries(): HasMany
    {
        return $this->hasMany(BoardGroupAccess::class, 'board_group_id');
    }

    /**
     * 생성자 관계
     *
     * @return BelongsTo 생성자 관계
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * 이 그룹의 그룹 관리자 역할 식별자를 돌려줍니다.
     *
     * @return string 역할 식별자 (`sirsoft-board.groups.{slug}.admin`)
     */
    public function adminRoleIdentifier(): string
    {
        return self::roleIdentifierFor($this->slug);
    }

    /**
     * 그룹 slug 로 그룹 관리자 역할 식별자를 만듭니다.
     *
     * @param  string  $slug  그룹 slug
     * @return string 역할 식별자
     */
    public static function roleIdentifierFor(string $slug): string
    {
        return self::ROLE_PREFIX.$slug.self::ROLE_SUFFIX;
    }

    /**
     * 그룹 관리자 역할 식별자에서 그룹 slug 를 풉니다.
     *
     * @param  string  $identifier  역할 식별자
     * @return string|null 그룹 slug (그룹 관리자 역할이 아니면 null)
     */
    public static function slugFromRoleIdentifier(string $identifier): ?string
    {
        if (! str_starts_with($identifier, self::ROLE_PREFIX) || ! str_ends_with($identifier, self::ROLE_SUFFIX)) {
            return null;
        }

        $slug = substr($identifier, strlen(self::ROLE_PREFIX), -strlen(self::ROLE_SUFFIX));

        return preg_match('/^[a-z][a-z0-9-]*$/', $slug) === 1 ? $slug : null;
    }

    /**
     * 현재 언어의 그룹 이름을 돌려줍니다 (요청 언어 → 사이트 기본 언어 → 영어 → 첫 값).
     *
     * @param  string|null  $locale  언어 (null 이면 현재 언어)
     * @return string 그룹 이름
     */
    public function getLocalizedName(?string $locale = null): string
    {
        return is_array($this->name) ? (string) (LocalizedValue::pick($this->name, $locale) ?? '') : (string) $this->name;
    }

    /**
     * 현재 언어의 그룹 설명을 돌려줍니다.
     *
     * @param  string|null  $locale  언어 (null 이면 현재 언어)
     * @return string 그룹 설명 (없으면 빈 문자열)
     */
    public function getLocalizedDescription(?string $locale = null): string
    {
        return is_array($this->description) ? (string) (LocalizedValue::pick($this->description, $locale) ?? '') : (string) ($this->description ?? '');
    }
}
