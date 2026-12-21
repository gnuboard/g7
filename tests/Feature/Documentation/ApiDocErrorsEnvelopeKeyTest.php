<?php

namespace Tests\Feature\Documentation;

use Tests\TestCase;

/**
 * API 레퍼런스 문서의 응답 봉투 키 계약
 *
 * 검증·오류 상세는 응답 봉투 최상위 `errors` 에 실린다(`ResponseHelper::error()`·`validationError()`·`moduleError()`).
 * 예전 생성기 문구가 퍼뜨린 `error.errors` 는 응답에 없는 키라, 코어와 모든 번들 확장의 API 문서에서 0 이어야 한다.
 *
 * 화면 정의의 바인딩 표기(`{{error.errors…}}`)는 엔진 ErrorContext 의 `errors` 를 가리키는 올바른 표기라 대상이 아니다.
 * 확장 목록을 열거하지 않는다 — `_bundled` 를 스캔하므로 새 확장의 API 문서도 자동으로 검사된다.
 * 코어 백엔드 문서(`docs/backend/**`)도 함께 본다 — API 문서 작성 가이드의 생성 블록 예시가 새 문서의 본보기가 되기 때문이다.
 */
class ApiDocErrorsEnvelopeKeyTest extends TestCase
{
    /**
     * 코어·번들 확장 API 문서에 응답 봉투에 없는 키 `error.errors` 가 없다.
     *
     * @scenario stage=envelope_key_contract
     *
     * @effects api_docs_use_top_level_errors_key
     *
     * @return void 반환값 없음
     */
    public function test_api_docs_use_top_level_errors_key(): void
    {
        $backend = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('docs/backend'), \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $entry) {
            if ($entry->isFile() && $entry->getExtension() === 'md') {
                $backend[] = $entry->getPathname();
            }
        }

        $files = array_merge(
            $backend,
            glob(base_path('modules/_bundled/*/docs/api/*.md')) ?: [],
            glob(base_path('plugins/_bundled/*/docs/api/*.md')) ?: [],
        );
        $this->assertNotEmpty($files, '사전 조건: API 문서를 찾아야 한다');

        $found = [];
        foreach ($files as $file) {
            foreach (explode("\n", (string) file_get_contents($file)) as $n => $line) {
                // 화면 바인딩 표기(`{{error.errors…}}`)를 걷어 낸 뒤에도 남는 것만 응답 봉투 오기다.
                $withoutBindings = preg_replace('/\{\{[^}]*\}\}/u', '', $line);
                if (str_contains((string) $withoutBindings, 'error.errors')) {
                    $found[] = str_replace(base_path().'/', '', $file).':'.($n + 1);
                }
            }
        }

        $this->assertSame([], $found, "응답 봉투에 없는 키 `error.errors` 를 적은 줄:\n".implode("\n", $found));
    }
}
