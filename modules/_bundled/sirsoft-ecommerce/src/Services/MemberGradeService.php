<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Contracts\Extension\CacheInterface;
use App\Extension\HookManager;
use Illuminate\Support\Collection;
use Modules\Sirsoft\Ecommerce\Contracts\MemberGradeDirectory;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\MemberGradeRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\UserGradeRepositoryInterface;

/**
 * 회원 등급 조회 서비스.
 *
 * 회원 등급 행이 없으면 가입 등급으로 읽는다(S43) — 업그레이드 직후 기존 회원에게 행을 만들지 않는다.
 * 요청 안에서 같은 회원을 여러 번 물어도 한 번만 읽는다.
 */
class MemberGradeService implements MemberGradeDirectory
{
    /** 대시보드의 산정 예정 인원 캐시 키 — 등급·회원 등급·정책이 바뀌면 비운다 */
    public const FORECAST_CACHE_KEY = 'member_grade.schedule_forecast';

    /** @var array<int, MemberGrade|null> 요청 캐시 */
    protected array $cache = [];

    /** @var Collection<int, MemberGrade>|null 전체 등급 캐시 */
    protected ?Collection $allGrades = null;

    /** @var MemberGrade|null|false 가입 등급 캐시 (false = 아직 안 읽음) */
    protected MemberGrade|null|false $signupDefault = false;

    /**
     * @param  EcommerceSettingsService  $settings  설정 서비스
     * @param  MemberGradeRepositoryInterface  $grades  등급 저장소
     * @param  UserGradeRepositoryInterface  $userGrades  회원 등급 저장소
     */
    public function __construct(
        protected EcommerceSettingsService $settings,
        protected MemberGradeRepositoryInterface $grades,
        protected UserGradeRepositoryInterface $userGrades,
    ) {}

    /**
     * 모든 등급 (순위 높은 순).
     *
     * @return Collection<int, MemberGrade> 등급
     */
    public function all(): Collection
    {
        return $this->grades->all();
    }

    /**
     * 등급 ID 목록을 현재 언어의 등급 이름으로 바꿉니다 (순위 높은 순, 지워진 등급은 뺀다).
     *
     * @param  mixed  $gradeIds  등급 ID 목록 (비었거나 배열이 아니면 빈 목록)
     * @return array<int, string> 등급 이름
     */
    public function namesOf(mixed $gradeIds): array
    {
        if (! is_array($gradeIds) || $gradeIds === []) {
            return [];
        }
        $ids = array_map('intval', $gradeIds);

        return $this->allCached()
            ->filter(fn (MemberGrade $grade) => in_array((int) $grade->id, $ids, true))
            ->map(fn (MemberGrade $grade) => $grade->getLocalizedName())
            ->values()->all();
    }

    /**
     * 등급 ID 목록을 엠블럼을 그리는 값으로 바꿉니다 (순위 높은 순, 지워진 등급은 뺀다).
     *
     * @param  mixed  $gradeIds  등급 ID 목록 (비었거나 배열이 아니면 빈 목록)
     * @return array<int, array{name: string, badge_color: string|null, badge_icon_spec: array<string, mixed>|null}> 등급 배지
     */
    public function badgesOf(mixed $gradeIds): array
    {
        if (! is_array($gradeIds) || $gradeIds === []) {
            return [];
        }
        $ids = array_map('intval', $gradeIds);

        return $this->allCached()
            ->filter(fn (MemberGrade $grade) => in_array((int) $grade->id, $ids, true))
            ->map(fn (MemberGrade $grade) => $grade->badge())
            ->values()->all();
    }

    /**
     * 등급 하나의 엠블럼 값을 반환합니다.
     *
     * @param  mixed  $gradeId  등급 ID
     * @return array{name: string, badge_color: string|null, badge_icon_spec: array<string, mixed>|null}|null 등급 배지 (없거나 지워진 등급이면 null)
     */
    public function badgeOf(mixed $gradeId): ?array
    {
        return is_numeric($gradeId) ? ($this->badgesOf([$gradeId])[0] ?? null) : null;
    }

    /**
     * 회원의 지금 등급을 반환합니다.
     *
     * @param  int|null  $userId  회원 ID (비회원 null)
     * @return MemberGrade|null 등급 (비회원·등급 없음 null)
     */
    public function gradeOf(?int $userId): ?MemberGrade
    {
        if ($userId === null || $userId <= 0) {
            return null;
        }
        if (array_key_exists($userId, $this->cache)) {
            return $this->cache[$userId];
        }

        $row = $this->userGrades->findByUser($userId);
        $grade = $row?->grade ?? $this->signupDefaultGrade();
        $grade = HookManager::applyFilters('sirsoft-ecommerce.member_grade.resolve', $grade, $userId);

        return $this->cache[$userId] = $grade instanceof MemberGrade ? $grade : null;
    }

    /**
     * 가입 등급(기본 등급)을 반환합니다.
     *
     * @return MemberGrade|null 가입 등급 (없으면 가장 낮은 등급)
     */
    public function signupDefaultGrade(): ?MemberGrade
    {
        if ($this->signupDefault === false) {
            $this->signupDefault = $this->grades->signupDefault();
        }

        return $this->signupDefault;
    }

    /**
     * 주문 정책 스냅샷에 남길 등급 값을 만듭니다 (4-H-2-b).
     *
     * @param  MemberGrade|null  $grade  등급
     * @return array<string, mixed>|null 스냅샷 {id, name, rank, badge_color, benefits} (등급 없음 null)
     */
    public function snapshotOf(?MemberGrade $grade): ?array
    {
        if ($grade === null) {
            return null;
        }

        return [
            'id' => (int) $grade->id,
            'name' => (array) $grade->name,
            'rank' => (int) $grade->rank,
            'badge_color' => $grade->badge_color,
            'benefits' => $grade->benefitsSnapshot((bool) $this->settings->getSetting('member_grade.earn_bonus_on_option_value', true)),
        ];
    }

    /**
     * 그 회원 등급 순위 이하의 등급 ID (숨김 전용 상품 판정, S28). 비회원은 빈 배열.
     *
     * @param  int|null  $userId  회원 ID
     * @return array<int, int> 등급 ID
     */
    public function gradeIdsAtOrBelow(?int $userId): array
    {
        $grade = $this->gradeOf($userId);
        if ($grade === null) {
            return [];
        }

        return $this->allCached()->filter(fn (MemberGrade $g) => (int) $g->rank <= (int) $grade->rank)
            ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * 보는 사람이 볼 수 있는 등급 집합을 캐시 키 조각으로 만듭니다.
     *
     * 「숨기기」 등급 전용 상품은 보는 사람 등급 이하의 등급만 보이므로, 같은 등급 집합이면 보이는 상품이 같다.
     *
     * @param  int|null  $userId  회원 ID (비회원 null)
     * @return string 캐시 키 조각 (비회원·등급 없음 `guest`)
     */
    public function viewerScopeKey(?int $userId): string
    {
        $gradeIds = $this->gradeIdsAtOrBelow($userId);
        sort($gradeIds);

        return $gradeIds === [] ? 'guest' : 'g'.implode('-', $gradeIds);
    }

    /**
     * 모든 등급 (요청 캐시).
     *
     * @return Collection<int, MemberGrade> 등급
     */
    private function allCached(): Collection
    {
        return $this->allGrades ??= $this->grades->all();
    }

    /**
     * 요청 캐시를 비웁니다 (등급을 바꾼 뒤).
     *
     * @param  int|null  $userId  회원 ID (null 이면 전부)
     * @return void 반환값 없음
     */
    public function forget(?int $userId = null): void
    {
        $this->forgetForecast();
        if ($userId === null) {
            $this->cache = [];
            $this->signupDefault = false;
            $this->allGrades = null;

            return;
        }
        unset($this->cache[$userId]);
    }

    /**
     * 대시보드의 산정 예정 인원 캐시를 비웁니다 (등급·회원 등급·정책이 바뀐 뒤).
     *
     * @return void 반환값 없음
     */
    public function forgetForecast(): void
    {
        app(CacheInterface::class)->forget(self::FORECAST_CACHE_KEY);
    }
}
