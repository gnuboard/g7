<?php

namespace Modules\Sirsoft\Ecommerce\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use App\Helpers\PermissionHelper;
use App\Helpers\TimezoneHelper;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\MemberGradeRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\UserGradeRepositoryInterface;

/**
 * 코어 회원 목록의 「등급」 다중 선택 필터 — `ext_filters[]=sirsoft-ecommerce.grade_ids=3,5`.
 * 「고정만」 체크(V4) — `ext_filters[]=sirsoft-ecommerce.grade_locked=1` 이면 지금 등급이 고정된 회원만 남긴다(등급 칩과 AND).
 *
 * 행 없는 회원은 가입 등급이다(S43): 가입 등급을 고르면 「목록 밖 등급 행이 있는 회원을 뺀다」로 푼다.
 */
class UserListGradeFilterListener implements HookListenerInterface
{
    private const EXT = 'sirsoft-ecommerce';

    /**
     * @param  UserGradeRepositoryInterface  $userGrades  회원 등급 저장소
     * @param  MemberGradeRepositoryInterface  $grades  등급 저장소
     */
    public function __construct(
        private readonly UserGradeRepositoryInterface $userGrades,
        private readonly MemberGradeRepositoryInterface $grades,
    ) {}

    /**
     * 구독 훅.
     *
     * @return array<string, array<string, mixed>> 훅 정의
     */
    public static function getSubscribedHooks(): array
    {
        return [
            'core.user.list_validation_rules' => ['method' => 'addValidationRules', 'type' => 'filter', 'priority' => 20],
            'core.user.list_validation_attributes' => ['method' => 'addValidationAttributes', 'type' => 'filter', 'priority' => 20],
            'core.user.list_query_extensions' => ['method' => 'addQueryExtension', 'type' => 'filter', 'priority' => 20],
        ];
    }

    /**
     * method 매핑을 쓰므로 직접 호출되지 않는다.
     *
     * @param  mixed  ...$args  인수
     * @return void 반환값 없음
     */
    public function handle(...$args): void {}

    /**
     * 검증 규칙을 더한다.
     *
     * @param  array<string, mixed>  $rules  규칙
     * @param  Request|null  $request  요청
     * @return array<string, mixed> 규칙
     */
    public function addValidationRules(array $rules, ?Request $request = null): array
    {
        // 확장 필터 채널은 문자열 값만 실으므로 쉼표로 이은 등급 ID 를 받는다 (예: 3,5)
        $rules['ext.'.self::EXT.'.grade_ids'] = ['nullable', 'string', 'max:200', 'regex:/^\d+(,\d+){0,19}$/'];
        $rules['ext.'.self::EXT.'.grade_locked'] = ['nullable', 'string', 'in:1'];

        return $rules;
    }

    /**
     * 검증 항목 이름을 더한다.
     *
     * @param  array<string, string>  $attributes  항목 이름
     * @return array<string, string> 항목 이름
     */
    public function addValidationAttributes(array $attributes): array
    {
        $attributes['ext.'.self::EXT.'.grade_ids'] = __('sirsoft-ecommerce::validation.attributes.user_filter_grade_ids');
        $attributes['ext.'.self::EXT.'.grade_locked'] = __('sirsoft-ecommerce::validation.attributes.user_filter_grade_locked');

        return $attributes;
    }

    /**
     * 목록 질의에 등급 조건을 더한다.
     *
     * @param  array<int, \Closure>  $closures  질의 확장
     * @param  array<string, mixed>  $filters  필터
     * @return array<int, \Closure> 질의 확장
     */
    public function addQueryExtension(array $closures, array $filters = []): array
    {
        $raw = $filters['ext'][self::EXT]['grade_ids'] ?? [];
        $gradeIds = array_values(array_unique(array_map('intval', is_array($raw) ? $raw : explode(',', (string) $raw))));
        $gradeIds = array_values(array_filter($gradeIds, fn (int $id) => $id > 0));
        $lockedOnly = (string) ($filters['ext'][self::EXT]['grade_locked'] ?? '') === '1';
        if (($gradeIds === [] && ! $lockedOnly) || ! PermissionHelper::check(UserListGradeColumnListener::PERMISSION)) {
            return $closures;
        }

        if ($lockedOnly) {
            $today = CarbonImmutable::now(TimezoneHelper::getSiteTimezone())->startOfDay();
            $closures[] = fn (Builder $query) => $query->whereIn('id', $this->userGrades->lockedUserIdsQuery($today));
        }
        if ($gradeIds === []) {
            return $closures;
        }

        $includesSignup = in_array((int) ($this->grades->signupDefault()?->id ?? 0), $gradeIds, true);

        $closures[] = function (Builder $query) use ($gradeIds, $includesSignup) {
            if ($includesSignup) {
                $query->whereNotIn('id', $this->userGrades->userIdsWithGradeQuery($gradeIds, false));
            } else {
                $query->whereIn('id', $this->userGrades->userIdsWithGradeQuery($gradeIds, true));
            }
        };

        return $closures;
    }
}
