<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Lang;

use Illuminate\Support\Facades\Lang;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * 활동 로그 변경 내역의 항목 이름이 언어 파일에 있는지 모델 선언에서 뽑아 전수로 잰다.
 *
 * 회귀 배경: 회원등급·타임세일 모델이 선언한 항목 이름 9개가 언어 파일에 없어, 활동 로그의 변경 내역에
 * `sirsoft-ecommerce::activity_log.fields.grade_name` 같은 키가 그대로 보였다.
 */
class ActivityLogFieldLabelTest extends ModuleTestCase
{
    /**
     * 모든 모델의 항목 이름 키가 한국어·영어에 있다.
     *
     * @scenario source=model_declarations
     *
     * @effects every_activity_log_field_has_label
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function every_activity_log_field_has_label(): void
    {
        $checked = 0;
        $missing = [];

        foreach (glob(dirname(__DIR__, 3).'/src/Models/*.php') as $file) {
            $class = 'Modules\\Sirsoft\\Ecommerce\\Models\\'.basename($file, '.php');
            foreach (($class::$activityLogFields ?? []) as $field) {
                foreach (['ko', 'en'] as $locale) {
                    $checked++;
                    if (! Lang::hasForLocale($field['label_key'], $locale)) {
                        $missing[] = $locale.' '.$field['label_key'];
                    }
                }
            }
        }

        $this->assertGreaterThan(50, $checked, '모델 선언을 읽지 못했다');
        $this->assertSame([], array_values(array_unique($missing)));
    }
}
