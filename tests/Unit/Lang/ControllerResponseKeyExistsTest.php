<?php

namespace Tests\Unit\Lang;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * 코어 컨트롤러가 응답 문구로 넘기는 번역 키가 실제로 있는지 대조합니다.
 *
 * 키가 없으면 `language_packs.bulk_activate_success` 같은 키 이름이 응답과 화면 안내에 그대로 나간다 (7.2.3 실측 X5-D6).
 */
class ControllerResponseKeyExistsTest extends TestCase
{
    /**
     * 코어 컨트롤러의 응답 문구 키가 한국어·영어 원본과 일본어 번들 언어팩에 모두 있다.
     *
     * @scenario surface=core_controller
     *
     * @effects controller_response_keys_exist_in_ko_en_ja
     *
     * @return void 반환값 없음
     */
    public function test_core_controller_response_keys_exist(): void
    {
        $ja = base_path('lang-packs/_bundled/g7-core-ja/backend/ja');
        $missing = [];
        $checked = 0;

        foreach (Finder::create()->files()->in(app_path('Http/Controllers'))->name('*.php') as $file) {
            preg_match_all("/->(?:success|error|successWithResource)\(\s*'([a-z_]+)\.([\w.]+)'\s*[,)]/", $file->getContents(), $found, PREG_SET_ORDER);

            foreach ($found as [, $group, $key]) {
                $checked++;
                foreach (['ko' => lang_path('ko'), 'en' => lang_path('en'), 'ja' => $ja] as $locale => $dir) {
                    $path = $dir.'/'.$group.'.php';
                    if (! is_string(data_get(is_file($path) ? require $path : [], $key))) {
                        $missing[] = "{$locale}: {$group}.{$key} ({$file->getRelativePathname()})";
                    }
                }
            }
        }

        $this->assertGreaterThan(300, $checked, '대조할 키를 찾지 못했습니다 — 정규식을 확인하세요.');
        $this->assertSame([], array_values(array_unique($missing)));
    }
}
