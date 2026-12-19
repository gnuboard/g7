<?php

namespace Tests\Unit\Support;

use App\Support\PhpBinaryResolver;
use Tests\TestCase;

/**
 * PHP 바이너리 해석기 — 설정값 해석 · 형태 규칙 검증 · 자동 탐색 정렬.
 *
 * `ExecutionEnvironment::detect()` 의 `php_binary_probe` 축 값(valid / invalid / uncertain)을
 * 실제로 만드는 곳이다. 명시 지정 바이너리가 비-CLI(FPM/CGI)일 때 CLI 후보를 앞세우는 정렬은
 * 프로덕션에 비-CLI 후보가 없어 실측이 vacuous 하므로, 순수 함수(`sortCliFirst`)에 목록을
 * 직접 주입해 고정한다.
 *
 * 커버 축: php_binary_probe valid·invalid_with_autodetect·invalid_no_autodetect·uncertain
 */
class PhpBinaryResolverTest extends TestCase
{
    /**
     * resolve()는 config('process.php_binary') 값을 반환한다.
     *
     * @scenario php_binary_probe=valid
     *
     * @effects php_binary_and_composer_paths_follow_configured_values
     *
     * @return void 반환값 없음
     */
    public function test_resolve_returns_config_value(): void
    {
        config(['process.php_binary' => '/usr/local/php84/bin/php']);

        $this->assertEquals('/usr/local/php84/bin/php', PhpBinaryResolver::resolve());
    }

    /**
     * resolve()는 config 값이 빈 문자열·null·기본값 `php` 면 「자동」 — 콘솔에서는 지금 실행 중인 PHP(PHP_BINARY)를 쓴다 (7.2.3).
     *
     * 종전에는 `php`(PATH 의 PHP)를 돌려줘, 부모를 전체 경로로 띄워도 자식 프로세스가 공유 호스팅의 옛 PHP 로 떴다.
     *
     * @scenario php_binary_probe=valid
     *
     * @effects php_binary_and_composer_paths_follow_configured_values
     *
     * @return void 반환값 없음
     */
    public function test_resolve_uses_running_php_when_config_is_auto(): void
    {
        foreach (['', null, 'php'] as $value) {
            config(['process.php_binary' => $value]);

            $this->assertSame(PHP_BINARY, PhpBinaryResolver::resolve(), var_export($value, true));
        }
    }

    /**
     * artisanCommand()는 콘솔에서 지금 실행 중인 PHP 경로로 명령을 만들고, 꼬리표는 붙이지 않는다 (7.2.3).
     *
     * @scenario php_binary_probe=valid
     *
     * @effects php_binary_and_composer_paths_follow_configured_values
     *
     * @return void 반환값 없음
     */
    public function test_artisan_command_uses_running_php_on_console(): void
    {
        $this->assertSame(PHP_BINARY.' artisan core:update --allow-unsigned', PhpBinaryResolver::artisanCommand('core:update --allow-unsigned'));
        $this->assertSame(PHP_BINARY.' artisan', PhpBinaryResolver::artisanCommand('  '));
        $this->assertNull(PhpBinaryResolver::artisanCommandNote());
    }

    /**
     * 웹 요청의 안내 명령 — 탐지한 CLI 경로 → 설정값 → `php` 순, 공백 경로는 따옴표, `php` 그대로면 꼬리표를 따로 준다 (7.2.3, 계획 §5).
     *
     * @scenario php_binary_probe=valid
     *
     * @effects php_binary_and_composer_paths_follow_configured_values
     *
     * @return void 반환값 없음
     */
    public function test_artisan_command_on_web_prefers_detected_then_configured_binary(): void
    {
        $detected = new \ReflectionProperty(PhpBinaryResolver::class, 'detectedWebBinary');
        PhpBinaryResolver::$consoleOverrideForTests = false;

        try {
            $detected->setValue(null, '/usr/local/php84/bin/php');
            $this->assertSame('/usr/local/php84/bin/php artisan core:update', PhpBinaryResolver::artisanCommand('core:update'));
            $this->assertNull(PhpBinaryResolver::artisanCommandNote());

            $detected->setValue(null, 'php');
            config(['process.php_binary' => '/opt/my php/bin/php']);
            $this->assertSame(escapeshellarg('/opt/my php/bin/php').' artisan up', PhpBinaryResolver::artisanCommand('up'));

            config(['process.php_binary' => '']);
            $this->assertSame('php artisan up', PhpBinaryResolver::artisanCommand('up'));
            $this->assertSame(__('common.php_binary_note'), PhpBinaryResolver::artisanCommandNote(), '실제 경로를 모르는 웹 안내는 꼬리표로 알린다');
        } finally {
            PhpBinaryResolver::$consoleOverrideForTests = null;
            $detected->setValue(null, null);
        }
    }

    /**
     * 경로에 공백 같은 셸 특수 문자가 있으면 따옴표로 감싼다 — 그대로 붙이면 복사한 명령이 엉뚱한 실행 파일을 찾는다.
     *
     * @scenario php_binary_probe=valid
     *
     * @effects php_binary_and_composer_paths_follow_configured_values
     *
     * @return void 반환값 없음
     */
    public function test_shell_token_quotes_paths_with_spaces(): void
    {
        $method = new \ReflectionMethod(PhpBinaryResolver::class, 'shellToken');

        $this->assertSame('/usr/local/php84/bin/php', $method->invoke(null, '/usr/local/php84/bin/php'));
        $this->assertSame(escapeshellarg('/opt/my php/bin/php'), $method->invoke(null, '/opt/my php/bin/php'));
    }

    /**
     * runtimeReport()는 지정 실행 파일이 없으면 불일치로 보지 않고, 자식 실행 파일은 resolve() 와 같다 (7.2.3).
     *
     * @scenario php_binary_probe=valid
     *
     * @effects php_binary_and_composer_paths_follow_configured_values
     *
     * @return void 반환값 없음
     */
    public function test_runtime_report_without_configured_binary(): void
    {
        config(['process.php_binary' => 'php']);

        $report = PhpBinaryResolver::runtimeReport();

        $this->assertNull(PhpBinaryResolver::configuredBinary());
        $this->assertNull($report['configured']);
        $this->assertFalse($report['mismatch']);
        $this->assertSame(PHP_VERSION, $report['version']);
        $this->assertSame(PhpBinaryResolver::resolve(), $report['child_binary']);
    }

    /**
     * resolveComposer()는 config('process.composer_binary') 값을 반환한다.
     *
     * @scenario php_binary_probe=valid
     *
     * @effects php_binary_and_composer_paths_follow_configured_values
     *
     * @return void 반환값 없음
     */
    public function test_resolve_composer_returns_config_value(): void
    {
        config(['process.composer_binary' => '/usr/local/bin/composer']);

        $this->assertEquals('/usr/local/bin/composer', PhpBinaryResolver::resolveComposer());
    }

    /**
     * resolveComposer()는 config 값이 빈 문자열이면 빈 문자열을 반환한다.
     *
     * @scenario php_binary_probe=valid
     *
     * @effects php_binary_and_composer_paths_follow_configured_values
     *
     * @return void 반환값 없음
     */
    public function test_resolve_composer_returns_empty_when_config_is_empty(): void
    {
        config(['process.composer_binary' => '']);

        $this->assertEquals('', PhpBinaryResolver::resolveComposer());
    }

    /**
     * validate()는 빈 경로에 대해 invalid를 반환한다.
     *
     * @effects validate_rejects_empty_or_nonexistent_binary_path
     *
     * @return void 반환값 없음
     */
    public function test_validate_returns_invalid_for_empty_path(): void
    {
        $result = PhpBinaryResolver::validate('');

        $this->assertFalse($result['valid']);
        $this->assertNull($result['version']);
    }

    /**
     * 공백만 있는 경로는 "비어있다" 로 판정한다 — 빈 경로와 같은 사유여야 한다.
     *
     * `empty()` 로 판정하면 이 값이 가드를 통과해 `file_exists('   ')` 로 내려가고,
     * 운영자에게는 "파일이 존재하지 않습니다:    " 라는 엉뚱한 사유가 기록된다.
     * 빈 문자열 하나만 검사하면 두 판정 방식이 구분되지 않아 회귀가 즉시 재발한다.
     *
     * @scenario php_binary_probe=invalid_no_autodetect
     *
     * @effects validate_rejects_empty_or_nonexistent_binary_path
     *
     * @return void 반환값 없음
     */
    public function test_validate_treats_whitespace_only_path_as_empty(): void
    {
        $result = PhpBinaryResolver::validate('   ');

        $this->assertFalse($result['valid']);
        $this->assertNull($result['version']);
        $this->assertStringNotContainsString(
            '파일이 존재하지 않습니다',
            $result['message'],
            '공백 경로는 존재 확인까지 내려가지 않는다 — 사유가 "비어있다" 여야 한다'
        );
    }

    /**
     * 경로 `'0'` 은 빈 값이 아니다 — `empty('0')` 이 참이라 그 판정으로는 조용히 거부된다.
     *
     * 실제로 존재하지 않는 파일이므로 결과는 invalid 지만, 그 **사유**가 달라야 한다.
     * 사유가 "비어있다" 로 나오면 운영자는 자기가 입력한 값이 무시됐다고 읽는다.
     *
     * @scenario php_binary_probe=invalid_no_autodetect
     *
     * @effects validate_rejects_empty_or_nonexistent_binary_path
     *
     * @return void 반환값 없음
     */
    public function test_validate_does_not_treat_zero_path_as_empty(): void
    {
        $result = PhpBinaryResolver::validate('0');

        $this->assertFalse($result['valid'], "'0' 은 실재하지 않는 경로라 invalid 다");
        $this->assertStringNotContainsString(
            '비어있습니다',
            $result['message'],
            "'0' 은 입력된 값이다 — 빈 경로로 오분류하면 사유가 사실과 달라진다"
        );
    }

    /**
     * validate()는 존재하지 않는 파일 경로에 대해 invalid를 반환한다.
     *
     * @effects validate_rejects_empty_or_nonexistent_binary_path
     *
     * @return void 반환값 없음
     */
    public function test_validate_returns_invalid_for_nonexistent_path(): void
    {
        $result = PhpBinaryResolver::validate('/nonexistent/path/to/php');

        $this->assertFalse($result['valid']);
        $this->assertNull($result['version']);
        $this->assertStringContainsString('존재하지 않습니다', $result['message']);
    }

    /**
     * validate()는 현재 시스템 PHP를 유효하게 판정한다.
     *
     * @scenario php_binary_probe=valid
     *
     * @effects validate_reports_sapi_for_configured_binary
     *
     * @return void 반환값 없음
     */
    public function test_validate_accepts_current_php_binary(): void
    {
        $result = PhpBinaryResolver::validate(PHP_BINARY);

        $this->assertTrue($result['valid']);
        $this->assertNotNull($result['version']);
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $result['version']);
    }

    /**
     * validate()는 'php' (시스템 PATH)를 유효하게 판정한다.
     *
     * @scenario php_binary_probe=valid
     *
     * @effects validate_reports_sapi_for_configured_binary
     *
     * @return void 반환값 없음
     */
    public function test_validate_accepts_system_php(): void
    {
        $result = PhpBinaryResolver::validate('php');

        $this->assertTrue($result['valid']);
        $this->assertNotNull($result['version']);
    }

    /**
     * buildComposerCommand()는 composerBinary가 빈 문자열이면 'composer'를 반환한다.
     *
     * @scenario php_binary_probe=valid
     *
     * @effects php_binary_and_composer_paths_follow_configured_values
     *
     * @return void 반환값 없음
     */
    public function test_build_composer_command_returns_composer_when_no_binary(): void
    {
        $result = PhpBinaryResolver::buildComposerCommand('php', '');

        $this->assertEquals('composer', $result);
    }

    /**
     * buildComposerCommand()는 .phar 파일이면 PHP 바이너리로 실행한다.
     *
     * @scenario php_binary_probe=valid
     *
     * @effects php_binary_and_composer_paths_follow_configured_values
     *
     * @return void 반환값 없음
     */
    public function test_build_composer_command_uses_php_for_phar(): void
    {
        $result = PhpBinaryResolver::buildComposerCommand('/usr/local/php84/bin/php', '/usr/local/bin/composer.phar');

        $this->assertStringContainsString('/usr/local/php84/bin/php', $result);
        $this->assertStringContainsString('composer.phar', $result);
    }

    /**
     * buildComposerCommand()는 일반 바이너리는 직접 실행한다.
     *
     * @scenario php_binary_probe=valid
     *
     * @effects php_binary_and_composer_paths_follow_configured_values
     *
     * @return void 반환값 없음
     */
    public function test_build_composer_command_uses_binary_directly(): void
    {
        $result = PhpBinaryResolver::buildComposerCommand('php', '/usr/local/bin/composer');

        $this->assertStringContainsString('composer', $result);
        // PHP 바이너리는 포함되지 않아야 함 (.phar가 아니므로)
        $this->assertStringNotContainsString('php', $result);
    }

    /**
     * autoDetect()는 최소 하나의 PHP 바이너리를 감지한다.
     *
     * @scenario php_binary_probe=invalid_with_autodetect
     *
     * @effects auto_detect_orders_cli_binaries_first
     *
     * @return void 반환값 없음
     */
    public function test_auto_detect_finds_at_least_one_php(): void
    {
        $found = PhpBinaryResolver::autoDetect();

        $this->assertNotEmpty($found);
        $this->assertArrayHasKey('path', $found[0]);
        $this->assertArrayHasKey('version', $found[0]);
    }

    /**
     * autoDetect() 결과의 모든 항목은 유효한 버전 형식을 가진다.
     *
     * @scenario php_binary_probe=invalid_with_autodetect
     *
     * @effects auto_detect_orders_cli_binaries_first
     *
     * @return void 반환값 없음
     */
    public function test_auto_detect_results_have_valid_version_format(): void
    {
        $found = PhpBinaryResolver::autoDetect();

        foreach ($found as $entry) {
            $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $entry['version']);
        }
    }

    /**
     * validate() 는 SAPI 를 함께 돌려준다.
     *
     * FPM/CGI 바이너리도 --version 은 정상 종료하며 같은 형태로 버전을 찍으므로,
     * 괄호 안 SAPI 이름이 CLI 여부를 가리는 유일한 단서다.
     *
     * @effects validate_reports_sapi_for_configured_binary
     *
     * @return void 반환값 없음
     */
    public function test_validate_reports_sapi(): void
    {
        $result = PhpBinaryResolver::validate(PHP_BINARY);

        $this->assertArrayHasKey('sapi', $result);
        $this->assertSame('cli', $result['sapi'], '테스트 러너는 CLI SAPI 로 돈다');
    }

    /**
     * autoDetect() 는 CLI SAPI 바이너리를 앞에 둔다.
     *
     * 첫 후보인 PHP_BINARY 는 웹 서버가 실행 중인 바이너리라 FPM/CGI 인 경우가 흔하다.
     * 그 바이너리는 --version 검증을 통과하면서도 artisan 스크립트를 인자로 받지 못해,
     * 그대로 실행 바이너리로 승격되면 판정(subprocess 가능)과 실행(전 태스크 실패)이 어긋난다.
     *
     * @effects auto_detect_orders_cli_binaries_first
     *
     * @return void 반환값 없음
     */
    public function test_auto_detect_orders_cli_binaries_first(): void
    {
        $found = PhpBinaryResolver::autoDetect();

        $this->assertNotEmpty($found);
        $this->assertArrayHasKey('sapi', $found[0]);

        $seenNonCli = false;
        foreach ($found as $entry) {
            if (($entry['sapi'] ?? null) === 'cli') {
                $this->assertFalse(
                    $seenNonCli,
                    'CLI 바이너리가 비-CLI 뒤에 오면 안 된다: '.$entry['path']
                );

                continue;
            }
            $seenNonCli = true;
        }
    }

    /**
     * 정렬 규칙 자체를 고정한다 — 비-CLI 가 섞인 목록으로.
     *
     * 위 테스트는 실제 탐색 결과를 쓰는데 이 저장소의 개발 환경에서는 CLI 후보만 나온다.
     * 그러면 `$seenNonCli` 가 참이 되는 원소가 없어 단언이 한 번도 평가되지 않고,
     * 정렬을 지우거나 뒤집어도 통과한다(라운드가 vacuous 로 판정한 지점).
     * 순수 함수로 분리한 정렬에 목록을 직접 주입해 그 사각을 닫는다.
     *
     * @scenario php_binary_probe=invalid_with_autodetect
     *
     * @effects auto_detect_orders_cli_binaries_first
     *
     * @return void 반환값 없음
     */
    public function test_sort_cli_first_moves_cli_ahead_and_preserves_order_within_groups(): void
    {
        $sorted = PhpBinaryResolver::sortCliFirst([
            ['path' => '/usr/sbin/php-fpm', 'version' => '8.3.0', 'sapi' => 'fpm'],
            ['path' => '/usr/bin/php', 'version' => '8.3.0', 'sapi' => 'cli'],
            ['path' => '/usr/bin/php-cgi', 'version' => '8.3.0', 'sapi' => 'cgi'],
            ['path' => '/opt/php83/bin/php', 'version' => '8.3.1', 'sapi' => 'cli'],
        ]);

        $this->assertSame(
            ['/usr/bin/php', '/opt/php83/bin/php', '/usr/sbin/php-fpm', '/usr/bin/php-cgi'],
            array_column($sorted, 'path'),
            'CLI 가 앞, 각 그룹 안에서는 탐색 순서가 보존되어야 한다'
        );
    }

    /**
     * SAPI 를 모르는 후보(구형 결과)는 비-CLI 로 취급하되 목록에서 사라지지 않는다.
     *
     * @scenario php_binary_probe=invalid_with_autodetect
     *
     * @effects auto_detect_orders_cli_binaries_first
     *
     * @return void 반환값 없음
     */
    public function test_sort_cli_first_keeps_unknown_sapi_candidates(): void
    {
        $sorted = PhpBinaryResolver::sortCliFirst([
            ['path' => '/unknown/php', 'version' => '8.2.0', 'sapi' => null],
            ['path' => '/usr/bin/php', 'version' => '8.3.0', 'sapi' => 'cli'],
        ]);

        $this->assertSame(['/usr/bin/php', '/unknown/php'], array_column($sorted, 'path'));
        $this->assertCount(2, $sorted, '후보를 제거하지 않는다');
    }

    /**
     * 서버 명령용 PHP 와 사이트가 도는 PHP 의 **계열**이 다르면 그 사실을 돌려준다.
     *
     * 현장(2026-09-12 · 공유 호스팅): 웹 8.2.31 / CLI 8.4.21. 종전 판정은 CLI 만 보고
     * 「PHP 8.4.21 확인」이라고만 말해, 운영자가 확장 설치·코어 업데이트가 **사이트와 다른
     * 런타임**에서 돈다는 사실을 알 길이 없었다.
     *
     * @effects php_probe_reports_when_the_web_runtime_is_a_different_line
     *
     * @return void 반환값 없음
     */
    public function test_web_sapi_version_on_a_different_line_is_reported(): void
    {
        $this->assertSame(
            '8.2.31',
            PhpBinaryResolver::differingWebSapiVersion('8.4.21', '8.2.31'),
            '메이저·마이너가 갈리면 웹 버전을 알려야 한다'
        );

        $this->assertSame(
            '9.0.0',
            PhpBinaryResolver::differingWebSapiVersion('8.4.21', '9.0.0'),
            '메이저가 갈리는 경우도 같다'
        );
    }

    /**
     * 패치 차이는 알리지 않는다 — 공유 호스팅에서 흔하고 동작을 가르지 않는다.
     *
     * 이 갈래가 없으면 거의 모든 사이트가 경고를 달고 살게 되어, 정작 계열이 갈린
     * 사이트의 안내가 묻힌다.
     *
     * @effects php_probe_reports_when_the_web_runtime_is_a_different_line
     *
     * @return void 반환값 없음
     */
    public function test_same_line_web_sapi_version_is_not_reported(): void
    {
        $this->assertNull(
            PhpBinaryResolver::differingWebSapiVersion('8.2.15', '8.2.31'),
            '같은 계열의 패치 차이는 알리지 않는다'
        );

        $this->assertNull(
            PhpBinaryResolver::differingWebSapiVersion('8.2.31', '8.2.31'),
            '완전히 같으면 당연히 알리지 않는다'
        );
    }

    /**
     * 인수를 생략하면 이 프로세스의 버전을 쓴다 — 프로덕션 호출 경로가 그 형태다.
     *
     * @effects php_probe_reports_when_the_web_runtime_is_a_different_line
     *
     * @return void 반환값 없음
     */
    public function test_web_sapi_version_defaults_to_the_running_process(): void
    {
        $this->assertNull(
            PhpBinaryResolver::differingWebSapiVersion(PHP_VERSION),
            '자기 자신과는 계열이 같다'
        );

        $parts = explode('.', PHP_VERSION);
        $otherLine = $parts[0].'.'.((int) $parts[1] + 1).'.0';

        $this->assertSame(
            PHP_VERSION,
            PhpBinaryResolver::differingWebSapiVersion($otherLine),
            '다른 계열을 주면 이 프로세스의 버전을 돌려준다'
        );
    }
}
