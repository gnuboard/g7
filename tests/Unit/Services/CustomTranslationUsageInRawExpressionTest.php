<?php

namespace Tests\Unit\Services;

use App\Services\LanguagePack\CustomTranslationUsageScanner;
use Tests\TestCase;

/**
 * 번역 면제 식 안에서 부르는 커스텀 번역 키를 사용 중으로 세는지 검증한다.
 */
class CustomTranslationUsageInRawExpressionTest extends TestCase
{
    /**
     * 편집기는 번역 면제 식(`{{raw:…}}`) 안의 문구를 `$t()` 호출로 저장한다. 세지 않으면 쓰는 키가 미사용으로 표시된다.
     *
     * @scenario place=editor_raw_expression
     *
     * @effects raw_expression_text_saved_as_translate_call
     *
     * @return void 반환값 없음
     */
    public function test_collects_from_translate_calls_in_raw_expression(): void
    {
        $content = [
            ['text' => "{{raw:a ? \$t('custom.home.4', { p0: b.name }) : \$t(\"custom.home.5\")}}"],
            ['text' => "{{raw:\$t('common.save')}}"],
        ];

        $keys = app(CustomTranslationUsageScanner::class)->collectReferencedKeys($content);
        sort($keys);

        $this->assertSame(['custom.home.4', 'custom.home.5'], $keys);
    }
}
