<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Concerns;

/**
 * 최대 할인액 0 을 빈칸(무제한)으로 바꾸는 요청 공통 처리
 *
 * 계산은 0 과 빈칸을 모두 무제한으로 본다. 0 을 그대로 저장하면 화면에 「0원까지」로 보여 할인이 막힌 것으로 읽히므로
 * 저장 전에 빈칸으로 통일한다(등급 할인 창과 같은 규칙).
 */
trait NormalizesUnlimitedDiscountCap
{
    /** @var array<int, string> 비우면 무제한인 최대 할인액 칸 */
    private const UNLIMITED_CAP_KEYS = ['max_discount_amount', 'max_discount_per_order', 'max_discount_per_member_month'];

    /**
     * 배열 안 모든 깊이의 최대 할인액 칸에서 0·빈 문자열을 null 로 바꿉니다.
     *
     * @param  array<array-key, mixed>  $data  요청 값 (할인·조건·줄 묶음)
     * @return array<array-key, mixed> 바꾼 값
     */
    protected function withUnlimitedCaps(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->withUnlimitedCaps($value);
            } elseif (in_array($key, self::UNLIMITED_CAP_KEYS, true) && ($value === '' || (is_numeric($value) && (float) $value === 0.0))) {
                $data[$key] = null;
            }
        }

        return $data;
    }
}
