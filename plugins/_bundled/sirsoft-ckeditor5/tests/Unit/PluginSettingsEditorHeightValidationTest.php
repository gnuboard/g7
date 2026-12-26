<?php

namespace Plugins\Sirsoft\Ckeditor5\Tests\Unit;

use App\Http\Requests\Admin\UpdatePluginSettingsRequest;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Plugins\Sirsoft\Ckeditor5\Tests\PluginTestCase;

/**
 * 에디터 높이 저장 범위(100~2000px) 검증 테스트
 *
 * 범위가 없으면 0 이나 아주 큰 값이 그대로 저장돼 글쓰기 화면의 편집 영역이 사라지거나 화면을 넘친다.
 */
class PluginSettingsEditorHeightValidationTest extends PluginTestCase
{
    /**
     * 경계 값.
     *
     * @return array<string, array{int, bool}> 높이와 저장 허용 여부
     */
    public static function heights(): array
    {
        return ['99' => [99, false], '100' => [100, true], '2000' => [2000, true], '2001' => [2001, false], '0' => [0, false]];
    }

    /**
     * 100~2000 만 저장되고 벗어난 값은 editorHeight 오류로 거부되는지 확인한다.
     *
     * @scenario setting=editor_height
     *
     * @effects editor_height_out_of_range_rejected_with_422
     *
     * @param  int  $height  저장할 높이
     * @param  bool  $allowed  허용 여부
     * @return void 반환값 없음
     */
    #[Test]
    #[DataProvider('heights')]
    public function height_is_limited_to_100_through_2000(int $height, bool $allowed): void
    {
        $request = UpdatePluginSettingsRequest::create('/', 'PUT', ['editorHeight' => $height]);
        $request->setContainer($this->app)->setRedirector($this->app['redirect']);
        $request->setRouteResolver(fn () => new class
        {
            /**
             * 라우트 매개변수 조회를 흉내 내 CKEditor5 플러그인 식별자를 돌려준다.
             *
             * @param  string  $key  매개변수 이름
             * @param  mixed  $default  기본값
             * @return string 플러그인 식별자
             */
            public function parameter(string $key, $default = null): string
            {
                return 'sirsoft-ckeditor5';
            }
        });

        if (! $allowed) {
            try {
                $request->validateResolved();
                $this->fail('범위를 벗어난 높이가 저장됐다: '.$height);
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('editorHeight', $e->errors());
            }

            return;
        }

        $request->validateResolved();
        $this->assertSame($height, (int) $request->validated()['editorHeight']);
    }
}
