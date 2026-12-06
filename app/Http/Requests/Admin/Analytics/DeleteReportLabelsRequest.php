<?php

namespace App\Http\Requests\Admin\Analytics;

use App\Extension\HookManager;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 리포트 라벨 삭제 요청
 *
 * 검색어 한 건을 표에서 지우는 요청입니다. 기간 규약({@see PeriodRequest})을 쓰지 않습니다 —
 * 그쪽은 날짜를 주지 않으면 프리셋 기본값으로 푸는데, 여기서 날짜를 주지 않은 것은 「전 기간」이라는
 * 다른 뜻이기 때문입니다. 프리셋으로 풀면 운영자가 전 기간을 지우려 했는데 최근 30일만 지워진다.
 *
 * @since 7.2.2
 */
class DeleteReportLabelsRequest extends FormRequest
{
    /**
     * 한 번에 지울 수 있는 라벨 수
     *
     * 삭제는 되돌릴 수 없으므로 한 요청이 지우는 범위를 눈으로 확인할 수 있는 만큼으로 묶는다.
     */
    public const MAX_LABELS = 50;

    /**
     * 라벨 한 건의 최대 길이 — 집계 표의 `label` 칸과 같다.
     */
    public const MAX_LABEL_LENGTH = 512;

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
            'labels' => ['required', 'array', 'min:1', 'max:'.self::MAX_LABELS],
            'labels.*' => ['required', 'string', 'max:'.self::MAX_LABEL_LENGTH],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'also_block' => ['nullable', 'boolean'],
        ];

        // 확장이 자기 필드를 이 요청에 얹을 수 있게 규칙을 훅으로 연다.
        return HookManager::applyFilters('core.analytics.report_label_delete_validation_rules', $rules, $this);
    }

    /**
     * 검증 항목명을 반환합니다 — 오류 문구에 필드 키 대신 화면에서 쓰는 이름이 나오게 합니다.
     *
     * @return array<string, string> 필드 => 항목명
     */
    public function attributes(): array
    {
        return [
            'labels' => __('analytics.attributes.labels'),
            'labels.*' => __('analytics.attributes.labels'),
            'from' => __('analytics.attributes.from'),
            'to' => __('analytics.attributes.to'),
            'also_block' => __('analytics.attributes.also_block'),
        ];
    }

    /**
     * 지울 라벨 목록을 반환합니다.
     *
     * @return array<int, string> 빈 문자열을 뺀 라벨 목록 (중복 제거)
     */
    public function labels(): array
    {
        $labels = [];

        foreach ((array) $this->input('labels', []) as $label) {
            if (is_string($label) && trim($label) !== '') {
                $labels[] = $label;
            }
        }

        return array_values(array_unique($labels));
    }

    /**
     * 삭제 구간의 시작일을 반환합니다.
     *
     * @return string|null 시작일 (Y-m-d) 또는 전 기간이면 null
     */
    public function fromDate(): ?string
    {
        $from = $this->input('from');

        return is_string($from) && $from !== '' ? $from : null;
    }

    /**
     * 삭제 구간의 종료일을 반환합니다.
     *
     * @return string|null 종료일 (Y-m-d) 또는 전 기간이면 null
     */
    public function toDate(): ?string
    {
        $to = $this->input('to');

        return is_string($to) && $to !== '' ? $to : null;
    }

    /**
     * 지운 단어를 노출 금지어에도 넣을지 여부를 반환합니다.
     *
     * @return bool 넣으면 true
     */
    public function alsoBlock(): bool
    {
        return $this->boolean('also_block');
    }
}
