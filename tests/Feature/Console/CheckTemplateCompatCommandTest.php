<?php

namespace Tests\Feature\Console;

use App\Models\Template;
use App\Models\TemplateLayout;
use App\Services\TemplateCompat\TemplateCompatibilityService;
use App\Support\TemplateCompat\ScreenRouteContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Helpers\CreatesTemplateSettingsFixtures;
use Tests\TestCase;

/**
 * `template:check-compat` — 설치된 템플릿을 점검해 표·JSON 으로 내고 종료 코드로 알린다 (공개 #166).
 */
class CheckTemplateCompatCommandTest extends TestCase
{
    use CreatesTemplateSettingsFixtures;
    use RefreshDatabase;

    /**
     * 만든 템플릿과 캐시를 정리합니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        $this->cleanUpTemplateSettingsFixtures();
        Cache::flush();

        parent::tearDown();
    }

    /**
     * 점검할 템플릿을 설치된 모양(디렉토리 + DB 행)으로 만듭니다.
     *
     * @param  string  $identifier  식별자
     * @param  string  $status  상태
     * @param  bool  $broken  없는 핸들러를 쓰는 화면을 넣을지
     * @param  string  $type  종류
     * @return Template 템플릿
     */
    private function install(string $identifier, string $status, bool $broken, string $type = 'user'): Template
    {
        $template = $this->makeSettingsTemplate($identifier, $type, $status, null, false);
        $root = base_path('templates/'.$identifier);
        File::put($root.'/template.json', (string) json_encode([
            'identifier' => $identifier, 'vendor' => 'qa434', 'name' => $identifier, 'version' => '1.0.0', 'type' => $type,
            'g7_version' => '>='.config('app.version'), 'features' => ['color_scheme' => ['strategy' => 'none']],
        ]));
        File::put($root.'/components.json', (string) json_encode([
            'templateId' => $identifier, 'version' => '1.0.0',
            'components' => ['basic' => [['name' => 'Div', 'type' => 'basic', 'description' => 'Div', 'path' => 'src/Div.tsx', 'props' => []]], 'composite' => [], 'layout' => []],
        ]));
        // 서버가 메일·알림에 싣는 코어 화면 주소 — 없으면 그것만으로 경고다
        File::put($root.'/routes.json', (string) json_encode(['routes' => array_map(
            static fn (array $screen): array => ['path' => $screen['path'], 'layout' => 'screen'],
            ScreenRouteContract::SCREENS[ScreenRouteContract::OWNER_CORE],
        )]));
        TemplateLayout::create([
            'template_id' => $template->id,
            'name' => 'screen',
            'content' => ['version' => '1.0.0', 'layout_name' => 'screen', 'components' => [[
                'id' => 'x', 'type' => 'basic', 'name' => 'Div',
                'actions' => [['type' => 'click', 'handler' => $broken ? 'showToast' : 'toast', 'params' => ['message' => 'x']]],
            ]]],
        ]);

        return $template;
    }

    /**
     * 명령을 실행해 종료 코드와 출력을 돌려줍니다.
     *
     * @param  array<string, mixed>  $arguments  인자
     * @return array{0: int, 1: string} 종료 코드와 출력
     */
    private function runCommand(array $arguments): array
    {
        $code = Artisan::call('template:check-compat', $arguments);

        return [$code, Artisan::output()];
    }

    /**
     * 오류·경고가 있으면 1 과 수준별 표, 알림만 있으면 0 이다. 식별자 하나의 JSON 은 서비스 결과 그대로다.
     *
     * @scenario case=command_defect
     *
     * @effects command_exit_code_reports_problems, command_json_matches_service
     *
     * @return void 반환값 없음
     */
    public function test_exit_code_and_output(): void
    {
        $this->install('qa434-compat-bad', 'inactive', true);
        $this->install('qa434-compat-ok', 'inactive', false);

        [$code, $output] = $this->runCommand(['identifier' => 'qa434-compat-bad']);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('deprecation.handler', $output);
        $this->assertStringContainsString('['.__('template_compat.levels.warning').']', $output);
        $this->assertStringNotContainsString('template_compat.', $output, '번역 키가 그대로 나왔다');

        [$code, $json] = $this->runCommand(['identifier' => 'qa434-compat-bad', '--json' => true]);
        $this->assertSame(1, $code);
        $decoded = json_decode($json, true);
        $expected = app(TemplateCompatibilityService::class)->check('qa434-compat-bad');
        $this->assertSame($expected['items'], $decoded['items']);
        $this->assertSame($expected['summary'], $decoded['summary']);
        $this->assertSame(['template', 'core_version', 'checked_at', 'checked', 'summary', 'items'], array_keys($decoded));

        [$code, $json] = $this->runCommand(['identifier' => 'qa434-compat-ok', '--json' => true]);
        $this->assertSame(0, json_decode($json, true)['summary']['error'] + json_decode($json, true)['summary']['warning'], $json);
        $this->assertSame(0, $code, '알림·확인 필요만 있으면 성공이다');
    }

    /**
     * 식별자를 생략하면 켜진 사용자·관리자 템플릿을 모두 점검한다.
     *
     * @scenario case=command_clean
     *
     * @effects command_without_argument_checks_active_templates
     *
     * @return void 반환값 없음
     */
    public function test_without_argument_checks_active_templates(): void
    {
        $this->install('qa434-compat-user', 'active', false);
        $this->install('qa434-compat-admin', 'active', false, 'admin');
        $this->install('qa434-compat-off', 'inactive', true);

        [$code, $json] = $this->runCommand(['--json' => true]);

        $this->assertSame(0, $code, $json);
        $this->assertSame(['qa434-compat-user', 'qa434-compat-admin'], array_column(array_column(json_decode($json, true), 'template'), 'identifier'));
    }

    /**
     * 설치되지 않은 식별자는 2 다.
     *
     * @scenario case=command_not_installed
     *
     * @effects command_rejects_unknown_template
     *
     * @return void 반환값 없음
     */
    public function test_unknown_template_exits_two(): void
    {
        [$code, $output] = $this->runCommand(['identifier' => 'qa434-none']);
        $this->assertSame(2, $code);
        $this->assertStringContainsString('qa434-none', $output);

        [$code, $json] = $this->runCommand(['identifier' => 'qa434-none', '--json' => true]);
        $this->assertSame(2, $code);
        $this->assertSame('not_installed', json_decode($json, true)['error']);
    }

    /**
     * 점검은 읽기 전용이다 — DB 에 쓰지 않고 템플릿 파일을 건드리지 않는다.
     *
     * @scenario case=command_defect
     *
     * @effects check_is_read_only
     *
     * @return void 반환값 없음
     */
    public function test_check_is_read_only(): void
    {
        $this->install('qa434-compat-ro', 'inactive', true);
        $root = base_path('templates/qa434-compat-ro');
        $snapshot = static fn (): array => collect(File::allFiles($root, true))->mapWithKeys(static fn ($file): array => [$file->getRelativePathname() => md5_file($file->getPathname()).filemtime($file->getPathname())])->all();
        $before = $snapshot();

        $writes = [];
        DB::listen(static function ($query) use (&$writes): void {
            if (preg_match('/^\s*(insert|update|delete|replace|alter|create|drop|truncate)\b/i', $query->sql) === 1) {
                $writes[] = $query->sql;
            }
        });
        $this->runCommand(['identifier' => 'qa434-compat-ro']);

        $this->assertSame([], $writes);
        $this->assertSame($before, $snapshot());
    }
}
