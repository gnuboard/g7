<?php

namespace Tests\Unit\Lang;

use Illuminate\Support\Facades\Lang;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * 코어 코드가 부르는 번역 키가 언어 파일에 있는지 코드에서 뽑아 전수로 잰다.
 *
 * 회귀 배경: `__('auth.unauthorized')` 와 활동 로그 항목 이름(`activity_log.fields.channels` 등) 6개가
 * 언어 파일에 없어 화면에 번역 키가 그대로 나왔다.
 */
class CodeTranslationKeysExistTest extends TestCase
{
    /**
     * 글자로 적힌 번역 키와 활동 로그 항목 이름 키가 한국어·영어에 모두 있다.
     *
     * @scenario source=core_code
     *
     * @effects every_literal_key_is_translated
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function every_literal_key_is_translated(): void
    {
        $pattern = "/(?:__|trans|trans_choice)\(\s*'([a-z0-9_]+\.[a-z0-9_.-]*[a-z0-9])'\s*[,)]|'label_key' => '([a-z0-9_]+\.[a-z0-9_.]*[a-z0-9])'/i";
        $keys = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path())) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                preg_match_all($pattern, (string) file_get_contents($file->getPathname()), $m);
                foreach (array_filter([...$m[1], ...$m[2]]) as $key) {
                    $keys[$key] = $file->getFilename();
                }
            }
        }
        $this->assertGreaterThan(1000, count($keys), '코드에서 번역 키를 뽑지 못했다');

        $missing = [];
        foreach ($keys as $key => $file) {
            foreach (['ko', 'en'] as $locale) {
                if (! Lang::hasForLocale($key, $locale)) {
                    $missing[] = "{$locale} {$key} ({$file})";
                }
            }
        }

        $this->assertSame([], $missing);
    }
}
