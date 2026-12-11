<?php

namespace Tests\Unit\Extension\Vendor;

use App\Extension\Vendor\EnvironmentDetector;
use Tests\TestCase;

/**
 * composer 실행 환경의 홈 디렉토리 주입(`EnvironmentDetector::buildComposerEnv()`)을 잠급니다.
 *
 * 웹 서버 프로세스에 홈 디렉토리 환경변수가 없는 서버에서 코어 업데이트의 의존성 준비가
 * 「The HOME or COMPOSER_HOME environment variable must be set」 로 멈춘 실사례의 회귀 방지.
 *
 * @scenario-manifest tests/scenarios/vendor-composer-failure-fallback.yaml
 */
class ComposerEnvHomeTest extends TestCase
{
    /**
     * 웹 서버 프로세스에 홈 디렉토리 환경변수가 없으면(Apache mod_php 의 `unset HOME` 등) composer 가
     * 「The HOME or COMPOSER_HOME environment variable must be set」 로 끝난다 — 코어 업데이트의 의존성
     * 준비가 이 자리에서 멈춘 실사례의 회귀 방지. 쓸 수 있는 홈이 없으면 `storage/composer` 를 넣는다.
     *
     * @scenario case=home_missing
     *
     * @effects composer_home_injected_when_missing
     *
     * @return void 반환값 없음
     */
    public function test_build_composer_env_injects_composer_home_when_no_usable_home(): void
    {
        $this->withComposerHomeEnv([], function (): void {
            $env = EnvironmentDetector::buildComposerEnv();

            $expected = storage_path('composer');
            $this->assertSame($expected, $env['COMPOSER_HOME'] ?? null);
            $this->assertSame($expected, $env['HOME'] ?? null);
            $this->assertDirectoryExists($expected);
        });
    }

    /**
     * 홈 변수가 있어도 그 디렉토리에 쓸 수 없으면(웹 서버 계정의 `/var/www` 등) 같은 자리에서 실패하므로
     * `storage/composer` 로 바꿔 넣는다.
     *
     * @scenario case=home_unusable
     *
     * @effects composer_home_injected_when_unusable
     *
     * @return void 반환값 없음
     */
    public function test_build_composer_env_replaces_unusable_home(): void
    {
        $missing = storage_path('app/test-no-such-home-'.uniqid());
        $key = PHP_OS_FAMILY === 'Windows' ? 'APPDATA' : 'HOME';

        $this->withComposerHomeEnv([$key => $missing], function (): void {
            $env = EnvironmentDetector::buildComposerEnv();

            $this->assertSame(storage_path('composer'), $env['COMPOSER_HOME'] ?? null);
            $this->assertSame(storage_path('composer'), $env['HOME'] ?? null);
        });
    }

    /**
     * 운영자가 정한 `COMPOSER_HOME`(인증 정보·캐시가 있는 자리)은 건드리지 않는다.
     *
     * @scenario case=composer_home_explicit
     *
     * @effects explicit_composer_home_kept
     *
     * @return void 반환값 없음
     */
    public function test_build_composer_env_keeps_explicit_composer_home(): void
    {
        $this->withComposerHomeEnv(['COMPOSER_HOME' => '/sentinel/composer-home'], function (): void {
            $env = EnvironmentDetector::buildComposerEnv();

            $this->assertSame('/sentinel/composer-home', $env['COMPOSER_HOME']);
            $this->assertArrayNotHasKey('HOME', $env);
        });
    }

    /**
     * 쓸 수 있는 사용자 홈이 있으면(터미널 실행·계정별 PHP-FPM) 그대로 둔다 — composer 의 기존 인증·캐시를 잃지 않는다.
     *
     * @scenario case=home_usable
     *
     * @effects usable_user_home_kept
     *
     * @return void 반환값 없음
     */
    public function test_build_composer_env_keeps_usable_user_home(): void
    {
        $home = storage_path('app/test-usable-home-'.uniqid());
        mkdir($home, 0755, true);
        $key = PHP_OS_FAMILY === 'Windows' ? 'APPDATA' : 'HOME';

        try {
            $this->withComposerHomeEnv([$key => $home], function () use ($key, $home): void {
                $env = EnvironmentDetector::buildComposerEnv();

                $this->assertSame($home, $env[$key]);
                $this->assertArrayNotHasKey('COMPOSER_HOME', $env);
            });
        } finally {
            @rmdir($home);
        }
    }

    /**
     * composer 홈 판정에 쓰이는 환경변수(HOME·COMPOSER_HOME·APPDATA)를 지정한 값만 남긴 채 콜백을 실행하고 되돌립니다.
     *
     * @param  array<string, string>  $values  남길 값 (없는 키는 지운다)
     * @param  \Closure  $callback  그 환경에서 실행할 검증
     * @return void 반환값 없음
     */
    private function withComposerHomeEnv(array $values, \Closure $callback): void
    {
        $keys = ['HOME', 'COMPOSER_HOME', 'APPDATA'];
        $saved = [];
        foreach ($keys as $key) {
            $saved[$key] = [getenv($key), $_ENV[$key] ?? null, $_SERVER[$key] ?? null];
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
            if (isset($values[$key])) {
                putenv($key.'='.$values[$key]);
            }
        }

        try {
            $callback();
        } finally {
            foreach ($saved as $key => [$process, $env, $server]) {
                putenv($process === false ? $key : $key.'='.$process);
                if ($env !== null) {
                    $_ENV[$key] = $env;
                }
                if ($server !== null) {
                    $_SERVER[$key] = $server;
                }
            }
        }
    }
}
