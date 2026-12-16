<?php

namespace Tests\Unit\Support\TemplateCompat;

use App\Support\TemplateCompat\ScreenRouteContract;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * 서버가 만드는 사용자 화면 주소가 모두 점검 목록에 있다.
 *
 * 새 메일·알림이 새 화면 주소를 쓰기 시작했는데 목록에 없으면, 그 화면이 없는 템플릿에서 링크가 404 여도 점검이 알리지 못한다.
 */
class ScreenRouteContractScanTest extends TestCase
{
    /**
     * 저장소의 `ScreenUrl::path`·`absolute`·`absoluteForLinks` 호출에서 (키, 기본 경로)를 모읍니다 (관리자 범위 제외).
     *
     * @return array<string, array{path: string|null, file: string}> 키 → 기본 경로(리터럴이 아니면 null)와 파일
     */
    private function callsInRepository(): array
    {
        $calls = [];
        $roots = [app_path(), ...glob(base_path('modules/_bundled/*/src')), ...glob(base_path('plugins/_bundled/*/src'))];

        foreach ($roots as $root) {
            foreach (File::allFiles($root) as $file) {
                if ($file->getExtension() !== 'php' || $file->getFilename() === 'ScreenUrl.php') {
                    continue;
                }
                $code = (string) file_get_contents($file->getPathname());
                if (! str_contains($code, 'ScreenUrl::')) {
                    continue;
                }
                // 확장의 주소 도우미(`BoardScreenUrl` 등)는 자기 `make(키, 기본 경로, …)` 로 같은 일을 한다
                preg_match_all('/(?:ScreenUrl::(?:path|absolute|absoluteForLinks)|self::make)\(/', $code, $matches, PREG_OFFSET_CAPTURE);
                foreach ($matches[0] as [$call, $offset]) {
                    $arguments = $this->arguments($code, $offset + strlen($call));
                    if (count($arguments) < 2 || str_contains($arguments[3] ?? '', 'SCOPE_ADMIN')) {
                        continue;
                    }
                    $key = $this->literal($arguments[0], $code);
                    if ($key !== null) {
                        $calls[$key] = ['path' => $this->literal($arguments[1], $code), 'file' => $file->getRelativePathname()];
                    }
                }
            }
        }

        return $calls;
    }

    /**
     * 여는 괄호 뒤부터 최상위 쉼표로 인자를 나눕니다.
     *
     * @param  string  $code  파일 내용
     * @param  int  $offset  여는 괄호 다음 위치
     * @return array<int, string> 인자 원문
     */
    private function arguments(string $code, int $offset): array
    {
        $arguments = [''];
        $depth = 0;
        for ($i = $offset, $length = strlen($code); $i < $length; $i++) {
            $char = $code[$i];
            if ($char === "'") {
                $end = (int) strpos($code, "'", $i + 1);
                $arguments[count($arguments) - 1] .= substr($code, $i, $end - $i + 1);
                $i = $end;

                continue;
            }
            if (str_contains('([{', $char)) {
                $depth++;
            } elseif (str_contains(')]}', $char) && --$depth < 0) {
                break;
            } elseif ($char === ',' && $depth === 0) {
                $arguments[] = '';

                continue;
            }
            $arguments[count($arguments) - 1] .= $char;
        }

        return array_map('trim', $arguments);
    }

    /**
     * 문자열 리터럴 또는 같은 파일의 상수 값을 구합니다.
     *
     * @param  string  $token  인자 원문
     * @param  string  $code  파일 내용
     * @return string|null 값, 정적으로 알 수 없으면 null
     */
    private function literal(string $token, string $code): ?string
    {
        $token = trim($token);
        if (str_starts_with($token, "'")) {
            return trim($token, "'");
        }
        if (preg_match('/^(?:self|static)::(\w+)$/', $token, $m) === 1 && preg_match('/const\s+(?:string\s+)?'.$m[1].'\s*=\s*\'([^\']*)\'/', $code, $c) === 1) {
            return $c[1];
        }

        return null;
    }

    /**
     * 저장소가 만드는 주소의 키가 모두 목록에 있고 기본 경로가 같다.
     *
     * @scenario case=screen_routes
     *
     * @effects every_server_made_screen_url_is_listed
     *
     * @return void 반환값 없음
     */
    public function test_every_screen_url_call_is_listed(): void
    {
        $listed = [];
        foreach (ScreenRouteContract::SCREENS as $screens) {
            foreach ($screens as $screen) {
                if ($screen['key'] !== null) {
                    $listed[$screen['key']] = $screen['path'];
                }
            }
        }

        $calls = $this->callsInRepository();
        $this->assertGreaterThan(10, count($calls), '호출을 찾지 못했다 — 정규식이 코드 모양을 따라가지 못한다');

        $missing = array_diff_key($calls, $listed);
        $this->assertSame([], $missing, '점검 목록(ScreenRouteContract::SCREENS)에 없는 화면 주소가 있다');

        foreach ($calls as $key => $call) {
            if ($call['path'] === null || str_contains($listed[$key], '{shop}')) {
                continue;
            }
            $this->assertSame($listed[$key], (string) strtok($call['path'], '?'), "{$key} ({$call['file']})");
        }
    }

    /**
     * 증상 문구가 세 언어에 있다.
     *
     * @scenario case=screen_routes
     *
     * @effects every_screen_has_texts
     *
     * @return void 반환값 없음
     */
    public function test_every_symptom_has_texts(): void
    {
        $symptoms = array_unique(array_merge(...array_map(static fn (array $screens): array => array_column($screens, 'symptom'), array_values(ScreenRouteContract::SCREENS))));

        foreach (ScreenRouteContract::SCREENS as $screens) {
            foreach ($screens as $screen) {
                if (in_array($screen['path'], ScreenRouteContract::SELF_SERVED, true)) {
                    $symptoms[] = $screen['symptom'].ScreenRouteContract::UNSERVED_SUFFIX;
                }
            }
        }

        foreach (['lang/ko', 'lang/en', 'lang-packs/_bundled/g7-core-ja/backend/ja'] as $dir) {
            $texts = (require base_path($dir.'/template_compat.php'))['routes'];
            foreach ($symptoms as $symptom) {
                $this->assertNotEmpty($texts[$symptom]['name'] ?? null, "{$dir} {$symptom}");
                $this->assertNotEmpty($texts[$symptom]['symptom'] ?? null, "{$dir} {$symptom}");
            }
        }
    }
}
