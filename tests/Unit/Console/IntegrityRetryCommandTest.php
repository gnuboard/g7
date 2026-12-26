<?php

namespace Tests\Unit\Console;

use App\Console\Commands\Concerns\HandlesPackageIntegrity;
use App\Support\PhpBinaryResolver;
use Illuminate\Console\Command;
use Illuminate\Console\OutputStyle;
use Illuminate\Contracts\Console\Kernel;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

/**
 * 「다시 실행할 명령」(`--allow-unsigned` 를 붙인 완성 명령) 이 명령 이름을 한 번만 싣는지 잠근다.
 *
 * 실측(7.2.3 콘솔 C1): `core:update --yes --no-interaction` 이 「artisan core:update 'core:update' --yes … --allow-unsigned」 를
 * 안내했다. 입력을 문자열로 바꾸면 명령 이름이 따옴표로 감싸져(`'core:update'`) 이름 비교가 빗나갔다.
 *
 * 커버 축: console retry_command · argv 모양(옵션 앞·뒤, 값, 공백 값) · 원래 인자를 모르는 실행
 */
class IntegrityRetryCommandTest extends TestCase
{
    /**
     * 시험용 명령 하나를 만든다.
     *
     * @param  InputInterface  $input  입력
     * @return Command 트레이트를 쓰는 명령
     */
    private function command($input): Command
    {
        $command = new class extends Command
        {
            use HandlesPackageIntegrity;

            protected $signature = 'core:update {--yes} {--allow-unsigned} {--source=} {--signature=}';

            /**
             * 보호 메서드를 시험에 연다.
             *
             * @return string|null 완성 명령
             */
            public function retry(): ?string
            {
                return $this->integrityRetryCommand();
            }
        };
        $command->setInput($input);

        return $command;
    }

    /**
     * argv 모양별 기대 인자.
     *
     * @return array<string, array{0: list<string>, 1: string}> 이름 => [argv, 기대 인자]
     */
    public static function argvShapes(): array
    {
        return [
            'options after' => [['artisan', 'core:update', '--yes', '--no-interaction'], 'core:update --yes --no-interaction --allow-unsigned'],
            'option before' => [['artisan', '--no-interaction', 'core:update', '--yes'], '--no-interaction core:update --yes --allow-unsigned'],
            'value with space' => [['artisan', 'core:update', '--source=/tmp/my dir'], "core:update --source='/tmp/my dir' --allow-unsigned"],
            'already allowed' => [['artisan', 'core:update', '--allow-unsigned'], 'core:update --allow-unsigned'],
        ];
    }

    /**
     * 명령 이름은 한 번만, 받은 인자는 그대로, `--allow-unsigned` 는 한 번만 붙는다.
     *
     * @scenario case=update_command_unsigned_noninteractive
     *
     * @effects console_retry_command_names_the_command_once
     *
     * @param  list<string>  $argv  명령줄
     * @param  string  $expected  기대 인자
     * @return void 반환값 없음
     */
    #[DataProvider('argvShapes')]
    public function test_retry_command_names_the_command_once(array $argv, string $expected): void
    {
        $retry = $this->command(new ArgvInput($argv))->retry();

        $this->assertSame(PhpBinaryResolver::artisanCommand($expected), $retry);
        $this->assertSame(1, substr_count((string) $retry, 'core:update'));
    }

    /**
     * 다른 명령이 부른 실행처럼 원래 인자를 모르면 명령 이름만 쓴다.
     *
     * @scenario case=update_command_unsigned_noninteractive
     *
     * @effects console_retry_command_names_the_command_once
     *
     * @return void 반환값 없음
     */
    public function test_unknown_arguments_use_the_name_only(): void
    {
        $retry = $this->command(new ArrayInput([]))->retry();

        $this->assertSame(PhpBinaryResolver::artisanCommand('core:update --allow-unsigned'), $retry);
    }

    /**
     * `.env` `PHP_BINARY` 와 계열이 다를 때 내는 「같은 PHP 로 다시 실행」 명령도 명령 이름을 한 번만 싣는다.
     *
     * 종전에는 입력을 문자열로 바꿔 이어 붙여 「artisan core:update 'core:update' --yes」가 나왔다 — 그대로 치면 인자 오류로
     * 업데이트를 시작하지 못한다(7.2.3 계획 대조 C1).
     *
     * @scenario case=update_command_unsigned_noninteractive
     *
     * @effects console_retry_command_names_the_command_once
     *
     * @return void 반환값 없음
     */
    public function test_php_binary_mismatch_command_names_the_command_once(): void
    {
        $dir = sys_get_temp_dir().'/g7-php-mismatch-'.uniqid();
        mkdir($dir);
        $fake = $dir.'/php';
        // 지금 PHP 와 계열이 다른 판을 답하는 가짜 실행 파일
        [$major, $minor] = explode('.', PHP_VERSION);
        $other = $major.'.'.((int) $minor === 2 ? 3 : 2).'.0';
        file_put_contents($fake, "#!/bin/sh\necho 'PHP {$other} (cli) (built: Jan 1 2026)'\n");
        chmod($fake, 0755);
        config(['process.php_binary' => $fake]);

        try {
            // 실제 artisan 이 등록한 명령을 꺼내 앱 공통 옵션(`--no-interaction` 등)까지 합친 정의로 입력을 묶는다
            $kernel = app(Kernel::class);
            $artisan = (fn () => $this->getArtisan())->call($kernel);
            $command = $artisan->find('core:update');
            $command->mergeApplicationDefinition();
            $command->setInput(new ArgvInput(['artisan', 'core:update', '--yes', '--no-interaction'], $command->getDefinition()));
            $buffer = new BufferedOutput;
            $command->setOutput(new OutputStyle(new ArrayInput([]), $buffer));

            $method = new \ReflectionMethod($command, 'reportRunningPhp');
            $method->invoke($command, function (): void {});
            $printed = $buffer->fetch();

            $this->assertStringContainsString($fake.' artisan core:update --yes --no-interaction', $printed);
            $this->assertSame(1, substr_count($printed, 'core:update'), $printed);
        } finally {
            @unlink($fake);
            @rmdir($dir);
        }
    }

    /**
     * `extension:sign` 의 업로드 안내는 7.2.1+ 이름(`<이름>.sig.json`)을 권하고, 7.2.0 업데이터를 깨는 `<이름>.zip.sig.json` 짝은
     * 올리지 말라고 안내한다 — 세 로캘 모두(계획 F18 문언과 다르게 정함, D30).
     *
     * @scenario case=github_signed_asset_new_name
     *
     * @effects sign_upload_hint_does_not_advise_the_pair_that_breaks_720
     *
     * @return void 반환값 없음
     */
    public function test_sign_upload_hint_does_not_advise_the_pair_that_breaks_720(): void
    {
        $ja = require base_path('lang-packs/_bundled/g7-core-ja/backend/ja/extensions.php');
        $hints = [
            'ko' => __('extensions.commands.sign.upload_hint', [], 'ko'),
            'en' => __('extensions.commands.sign.upload_hint', [], 'en'),
            'ja' => $ja['commands']['sign']['upload_hint'] ?? null,
        ];

        $this->assertStringContainsString('<이름>.zip.sig.json 짝은 올리지 마세요', (string) $hints['ko']);
        $this->assertStringContainsString('Do not upload a <name>.zip.sig.json pair', (string) $hints['en']);
        $this->assertStringContainsString('<名前>.zip.sig.json の組はアップロードしないでください', (string) $hints['ja']);
        foreach ($hints as $locale => $hint) {
            $this->assertStringContainsString('.sig.json', (string) $hint, $locale);
            $this->assertStringNotContainsString('7.2.0 사이트도 지원하려면', (string) $hint, $locale);
            $this->assertStringNotContainsString('also upload', (string) $hint, $locale);
            $this->assertStringNotContainsString('一緒にアップロード', (string) $hint, $locale);
        }
    }
}
