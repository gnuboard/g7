<?php

namespace App\Http\Requests\Public\Analytics;

use App\Analytics\AnalyticsConfig;
use App\Extension\HookManager;
use App\Http\Requests\Admin\Analytics\PeriodRequest;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 공개 인기검색어 요청
 *
 * 관리자 기간 규약({@see PeriodRequest})의 열 가지 프리셋 중 셋만 받습니다 — 공개 위젯이 「오늘·최근
 * 7일·최근 30일」 말고 더 필요한 적이 없고, 기간을 넓게 열면 로그인 없이 부를 수 있는 경로가 집계 표를
 * 길게 훑습니다. 날짜를 직접 받지 않는 까닭도 같습니다.
 *
 * 프리셋 해석은 관리자 요청과 **같은 함수**를 씁니다 — 두 벌이면 「오늘」이 관리자 화면과 사용자
 * 위젯에서 다른 날을 가리킬 수 있습니다.
 *
 * @since 7.2.2
 */
class PopularSearchRequest extends FormRequest
{
    /**
     * 받는 기간 프리셋
     *
     * @var array<int, string>
     */
    public const PRESETS = ['today', '7d', '30d'];

    /**
     * 한 번에 돌려줄 수 있는 최대 개수
     */
    public const MAX_LIMIT = 50;

    /**
     * 인가는 설정 게이트가 판정합니다(컨트롤러에서 404).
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
            'period' => ['nullable', 'string', 'in:'.implode(',', self::PRESETS)],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_LIMIT],
        ];

        // 확장이 자기 필드를 이 요청에 얹을 수 있게 규칙을 훅으로 연다.
        return HookManager::applyFilters('core.analytics.popular_search_validation_rules', $rules, $this);
    }

    /**
     * 검증 항목명을 반환합니다 — 오류 문구에 필드 키 대신 화면에서 쓰는 이름이 나오게 합니다.
     *
     * @return array<string, string> 필드 => 항목명
     */
    public function attributes(): array
    {
        return [
            'period' => __('analytics.attributes.period'),
            'limit' => __('analytics.attributes.limit'),
        ];
    }

    /**
     * 고른 기간 프리셋을 반환합니다.
     *
     * @return string 프리셋 이름
     */
    public function period(): string
    {
        $period = $this->input('period');

        return is_string($period) && in_array($period, self::PRESETS, true) ? $period : 'today';
    }

    /**
     * 조회 기간을 반환합니다.
     *
     * @return array{0: string, 1: string} 시작일과 종료일 (Y-m-d)
     */
    public function resolvedRange(): array
    {
        return PeriodRequest::resolvePresetRange($this->period());
    }

    /**
     * 돌려줄 개수를 반환합니다.
     *
     * 주지 않으면 설정 「대시보드 TOP N」을 씁니다 — 운영자가 한 번 정한 「몇 개를 보일지」를
     * 위젯이 다시 묻지 않게 합니다.
     *
     * @param  AnalyticsConfig  $config  설정
     * @return int 개수 (1~50)
     */
    public function limit(AnalyticsConfig $config): int
    {
        $limit = $this->input('limit');

        if ($limit === null || $limit === '') {
            return max(1, min(self::MAX_LIMIT, $config->topNDashboard));
        }

        return max(1, min(self::MAX_LIMIT, (int) $limit));
    }
}
