<?php

namespace App\Http\Requests\Admin\Analytics;

use App\Analytics\AnalyticsClock;
use App\Contracts\Repositories\Analytics\StatsRepositoryInterface;
use App\Enums\Analytics\VisitorType;
use App\Extension\HookManager;
use App\Services\Analytics\SeriesService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/**
 * 통계 조회 기간 요청
 *
 * 통계 화면은 전부 같은 기간 규약을 씁니다 — 프리셋 이름이나 시작·종료일, 그리고
 * 합산에서 뺄 방문자 유형입니다. 그래서 검증도 한 곳에 둡니다.
 *
 * 기간 상한을 두는 이유는, 몇 년치를 한 번에 물으면 집계 표를 훑는 질의가 화면
 * 하나 때문에 데이터베이스를 오래 붙잡기 때문입니다.
 */
class PeriodRequest extends FormRequest
{
    /**
     * 한 번에 조회할 수 있는 최대 기간 (일) — 시간·일 단위 상한. 하위 호환으로 남긴다.
     */
    public const MAX_RANGE_DAYS = 366;

    /**
     * 단위별 한 번에 조회할 수 있는 최대 기간 (일)
     *
     * 칸 수가 화면이 그릴 수 있는 만큼(대략 수백 칸)이 되도록 단위가 클수록 길게 연다 — 일 집계는 영구 보존이라
     * 긴 기간도 데이터가 있다. 주 2년, 월 10년, 연 100년.
     */
    private const MAX_RANGE_DAYS_BY_UNIT = [
        'hour' => self::MAX_RANGE_DAYS,
        'day' => self::MAX_RANGE_DAYS,
        'week' => 731,
        'month' => 3660,
        'year' => 36600,
    ];

    /**
     * 기간 프리셋 목록 — 기간 바 버튼과 같은 집합
     */
    public const PRESETS = ['today', 'yesterday', '7d', '30d', '90d', 'this_month', 'last_month', 'this_year', '12m', 'all'];

    /**
     * 단위별 최대 조회 기간(일)을 돌려줍니다.
     *
     * @param  string  $unit  실제로 그릴 단위 (hour, day, week, month, year)
     * @return int 최대 일수 (모르는 단위는 일 단위 상한)
     */
    public static function maxRangeDays(string $unit): int
    {
        return self::MAX_RANGE_DAYS_BY_UNIT[$unit] ?? self::MAX_RANGE_DAYS;
    }

    /**
     * 인가는 라우트 미들웨어가 판정합니다.
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 검증 규칙을 반환합니다.
     *
     * @return array<string, mixed> 검증 규칙
     */
    public function rules(): array
    {
        $rules = [
            'preset' => ['nullable', 'string', 'in:'.implode(',', self::PRESETS)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'unit' => ['nullable', 'string', 'in:auto,hour,day,week,month,year'],
            'exclude' => ['nullable', 'array'],
            'exclude.*' => ['string', 'in:admin,member'],
            // 내려받기는 기간 규약을 쓰는 화면 어디서나 된다 — 추이·방문자 상세도
            // 목록과 같은 방식으로 받는다(부록 D).
            'format' => ['nullable', 'string', 'in:json,csv'],
        ];

        // 확장이 자기 필드를 이 요청에 얹을 수 있게 규칙을 훅으로 연다.
        return HookManager::applyFilters('core.analytics.period_validation_rules', $rules, $this);
    }

    /**
     * CSV 로 내려받는 요청인지 확인합니다.
     *
     * @return bool CSV 요청이면 true
     */
    public function wantsCsv(): bool
    {
        return $this->input('format') === 'csv';
    }

    /**
     * 기간 상한을 추가로 검사합니다.
     *
     * @param  Validator  $validator  검증기
     * @return void 없음
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            // 단위 값이 틀렸으면 그 오류가 먼저다 — 상한을 잴 단위를 정할 수 없다.
            if ($validator->errors()->has('unit') || $validator->errors()->has('from') || $validator->errors()->has('to')) {
                return;
            }

            [$from, $to] = $this->resolvedRange();
            $limit = self::maxRangeDays($this->effectiveUnit($from, $to));

            if (Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1 > $limit) {
                $validator->errors()->add('from', __('validation.analytics.range_too_long', [
                    'days' => $limit,
                ]));
            }
        });
    }

    /**
     * 상한을 잴 실제 단위를 정합니다.
     *
     * `auto` 는 기간 길이로 시계열이 고를 단위(시간 → 일 → 주 → 월)를 먼저 정한 뒤 그 단위의 상한으로 잰다 —
     * 그래서 auto 는 월 상한(3660일)까지 통과한다. 단위를 주지 않으면 그 요청의 기본 단위({@see self::defaultUnit()})다.
     *
     * @param  string  $from  시작일 (Y-m-d)
     * @param  string  $to  종료일 (Y-m-d)
     * @return string 단위 (hour, day, week, month, year)
     */
    private function effectiveUnit(string $from, string $to): string
    {
        $unit = $this->input('unit');

        if (! is_string($unit) || $unit === '') {
            $unit = $this->defaultUnit();
        }

        return $unit === 'auto' ? SeriesService::resolveAutoUnit($from, $to) : $unit;
    }

    /**
     * 단위를 주지 않았을 때 상한을 잴 기본 단위를 돌려줍니다.
     *
     * 이 요청을 그대로 받는 시계열(개요·추이·행 추이)은 컨트롤러가 단위 없는 요청을 `auto` 로 그린다 — 같은 기준으로 잰다.
     * 시계열이 아니라 표를 내는 요청(리포트·유입 주소·방문자 목록)은 `day` 로 덮어써 366일 상한을 지킨다. 시간대 패턴은
     * 이 요청을 그대로 받지만 단위 칸이 없는 화면이라(기간 바 `showUnit=false`) 화면의 안내와 같게 `day` 로 잰다.
     *
     * @return string 기본 단위 (auto 또는 day)
     */
    protected function defaultUnit(): string
    {
        return $this->routeIs('api.admin.analytics.patterns') ? 'day' : 'auto';
    }

    /**
     * 프리셋이나 입력값에서 실제 조회 기간을 정합니다.
     *
     * 시작·종료일을 직접 준 경우가 프리셋보다 우선입니다 — 주소를 공유했을 때 보이던
     * 화면이 그대로 열려야 합니다.
     *
     * @return array{0: string, 1: string} 시작일과 종료일 (Y-m-d)
     */
    public function resolvedRange(): array
    {
        $from = $this->input('from');
        $to = $this->input('to');

        if (is_string($from) && $from !== '') {
            return [$from, is_string($to) && $to !== '' ? $to : $from];
        }

        return self::resolvePresetRange(
            (string) $this->input('preset', '7d'),
            fn (Carbon $today): string => $this->earliestDailyDate($today),
        );
    }

    /**
     * 프리셋 이름을 실제 조회 기간으로 풉니다.
     *
     * 공개 API(인기검색어)도 같은 프리셋 이름을 받으므로 해석을 한 곳에 둡니다 — 두 벌이면
     * 「오늘」이 관리자 화면과 사용자 위젯에서 다른 날을 가리킬 수 있습니다. 기준은 늘 사이트
     * 표준시의 오늘({@see AnalyticsClock::today()})입니다.
     *
     * @param  string  $preset  프리셋 이름
     * @param  (callable(Carbon): string)|null  $earliest  프리셋 `all` 의 시작일을 구하는 호출 (없으면 오늘)
     * @return array{0: string, 1: string} 시작일과 종료일 (Y-m-d)
     */
    public static function resolvePresetRange(string $preset, ?callable $earliest = null): array
    {
        $today = Carbon::parse(AnalyticsClock::today());

        return match ($preset) {
            'today' => [$today->toDateString(), $today->toDateString()],
            'yesterday' => [
                $today->copy()->subDay()->toDateString(),
                $today->copy()->subDay()->toDateString(),
            ],
            '30d' => [$today->copy()->subDays(29)->toDateString(), $today->toDateString()],
            '90d' => [$today->copy()->subDays(89)->toDateString(), $today->toDateString()],
            'this_month' => [$today->copy()->startOfMonth()->toDateString(), $today->toDateString()],
            'last_month' => [
                $today->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(),
                $today->copy()->subMonthNoOverflow()->endOfMonth()->toDateString(),
            ],
            'this_year' => [$today->copy()->startOfYear()->toDateString(), $today->toDateString()],
            // 지난 12개월 — 11개월 전 1일 ~ 오늘(월 단위로 보면 12칸)
            '12m' => [$today->copy()->subMonthsNoOverflow(11)->startOfMonth()->toDateString(), $today->toDateString()],
            // 전체 기간 — 일 집계 첫날 ~ 오늘. 집계가 없으면 오늘 하루
            'all' => [$earliest !== null ? $earliest($today) : $today->toDateString(), $today->toDateString()],
            default => [$today->copy()->subDays(6)->toDateString(), $today->toDateString()],
        };
    }

    /**
     * 프리셋 「전체」의 시작일 — 일 집계가 있는 가장 이른 일자입니다.
     *
     * @param  Carbon  $today  사이트 표준시 오늘
     * @return string 시작일 (Y-m-d) — 집계가 없거나 오늘보다 늦으면 오늘
     */
    private function earliestDailyDate(Carbon $today): string
    {
        $earliest = app(StatsRepositoryInterface::class)->earliestDailyDate();

        if ($earliest === null || $earliest > $today->toDateString()) {
            return $today->toDateString();
        }

        return $earliest;
    }

    /**
     * 합산에 넣을 방문자 유형을 정합니다.
     *
     * 「관리자 제외」·「회원 제외」 토글은 유형별 집계 행에서 그 유형을 빼는 것입니다.
     *
     * @return array<int, string> 방문자 유형 목록
     */
    public function visitorTypes(): array
    {
        $excluded = (array) $this->input('exclude', []);

        return array_values(array_diff(
            [VisitorType::Guest->value, VisitorType::Member->value, VisitorType::Admin->value],
            $excluded,
        ));
    }

    /**
     * 검증 항목명을 반환합니다 — 오류 문구에 필드 키 대신 화면에서 쓰는 이름이 나오게 합니다.
     *
     * @return array<string, string> 필드 => 항목명
     */
    public function attributes(): array
    {
        return [
            'preset' => __('analytics.attributes.preset'),
            'from' => __('analytics.attributes.from'),
            'to' => __('analytics.attributes.to'),
            'unit' => __('analytics.attributes.unit'),
            'exclude' => __('analytics.attributes.exclude'),
            'exclude.*' => __('analytics.attributes.exclude'),
            'format' => __('analytics.attributes.format'),
        ];
    }
}
