<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Http\Requests;

use Illuminate\Support\Facades\Validator;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\StoreEcommerceSettingsRequest;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 이커머스 환경설정에서 운영자가 직접 치는 칸은 거절 사유에 화면의 이름으로 나온다.
 *
 * 이름이 없으면 「promotion.coupon expiry notification days before 필드는 30 이하여야 합니다」 처럼 내부 칸 이름이 보인다 (7.2.3).
 */
class StoreEcommerceSettingsNumericLabelsTest extends ModuleTestCase
{
    /**
     * 직접 치는 칸과 범위를 벗어난 값.
     *
     * @return array<string, array{string}> 칸 경로
     */
    public static function typedFields(): array
    {
        return array_combine($fields = [
            'order_settings.auto_confirm_days',
            'order_settings.auto_confirm_notice_days',
            'promotion.coupon_expiry_notification_days_before',
            'product_display.content_media.max_per_document',
            'product_display.content_media.image.max_size_mb',
            'product_display.content_media.video.max_size_mb',
            'product_display.content_media.audio.max_size_mb',
        ], array_map(fn (string $field) => [$field], $fields));
    }

    /**
     * 범위를 벗어난 값과 숫자가 아닌 값의 사유에 내부 칸 이름이 없다.
     *
     * @param  string  $field  칸 경로
     * @return void 반환값 없음
     *
     * @scenario area=typed_fields
     *
     * @effects typed_setting_errors_use_screen_labels
     */
    #[DataProvider('typedFields')]
    public function test_typed_setting_errors_use_screen_labels(string $field): void
    {
        $request = new StoreEcommerceSettingsRequest;
        $request->setContainer($this->app);
        $rules = array_values(array_filter((array) $request->rules()[$field], fn ($rule) => is_string($rule)));

        foreach (['ko', 'en'] as $locale) {
            $this->app->setLocale($locale);
            foreach ([9999999, -1, 'x'] as $value) {
                $data = [];
                data_set($data, $field, $value);
                $errors = Validator::make($data, [$field => $rules], $request->messages(), $request->attributes())->errors()->all();
                // 상한이 다른 칸에 달린 값(예고 일수)은 큰 수에 걸리지 않는다
                if ($value !== 9999999) {
                    $this->assertNotEmpty($errors, "{$field} 이(가) 거절되지 않았습니다.");
                }
                foreach ($errors as $message) {
                    $this->assertDoesNotMatchRegularExpression('/order[_ ]settings|promotion\.|content[_ ]media|::/', $message);
                }
            }
        }
    }
}
