<?php

namespace App\Console\Commands\Template;

use App\Console\Commands\Traits\LocalizesDescription;
use App\Contracts\Repositories\TemplateRepositoryInterface;
use App\Services\TemplateCompat\TemplateCompatibilityService;
use App\Support\PhpBinaryResolver;
use App\Support\SafeExceptionMessage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\Table;

/**
 * 사이트 템플릿이 지금 설치된 코어·확장과 맞는지 점검하는 명령.
 *
 * 관리자 템플릿 상세 창의 「호환성 점검」과 같은 서비스 결과를 낸다. 읽기 전용이다.
 *
 * 종료 코드: 0 오류·경고 없음(알림·확인 필요만 있어도 0) · 1 오류나 경고 있음 · 2 점검하지 못함(설치되지 않은 식별자 등).
 */
class CheckTemplateCompatCommand extends Command
{
    use LocalizesDescription;

    /** 점검하지 못했을 때의 종료 코드 */
    private const EXIT_NOT_CHECKED = 2;

    /** 수준별 글자색 */
    private const COLORS = [
        TemplateCompatibilityService::LEVEL_ERROR => 'red',
        TemplateCompatibilityService::LEVEL_WARNING => 'yellow',
        TemplateCompatibilityService::LEVEL_NOTICE => 'cyan',
        TemplateCompatibilityService::LEVEL_REVIEW => 'gray',
    ];

    /** 표의 칸 최대 폭 — 넘으면 줄을 바꾼다 (항목·위치·증상·고칠 곳) */
    private const COLUMN_WIDTHS = [30, 30, 46, 46];

    /**
     * @var string
     */
    protected $signature = 'template:check-compat
                            {identifier? : 점검할 템플릿 식별자 (생략하면 켜진 사용자·관리자 템플릿)}
                            {--json : 기계 판독용 JSON 출력}';

    /**
     * 커맨드를 생성합니다.
     *
     * @param  TemplateCompatibilityService  $compatibility  점검 서비스
     * @param  TemplateRepositoryInterface  $templates  켜진 템플릿 조회
     */
    public function __construct(
        private readonly TemplateCompatibilityService $compatibility,
        private readonly TemplateRepositoryInterface $templates,
    ) {
        parent::__construct();
    }

    /**
     * 커맨드를 실행합니다.
     *
     * @return int 종료 코드
     */
    public function handle(): int
    {
        $requested = $this->argument('identifier');
        $identifiers = is_string($requested) && $requested !== '' ? [$requested] : $this->activeIdentifiers();

        if ($identifiers === []) {
            $this->option('json') ? $this->line('[]') : $this->warn(__('template_compat.console.none_active'));

            return self::SUCCESS;
        }

        $results = [];
        foreach ($identifiers as $identifier) {
            try {
                $result = $this->compatibility->check($identifier);
            } catch (\Throwable $e) {
                Log::error('템플릿 호환성 점검 실패', ['template' => $identifier, 'exception' => $e]);

                return $this->notChecked('failed', __('template_compat.console.failed', ['identifier' => $identifier, 'error' => SafeExceptionMessage::for($e)]));
            }
            if ($result === null) {
                return $this->notChecked('not_installed', __('template_compat.messages.not_installed', ['identifier' => $identifier]), __('template_compat.console.list_hint', ['command' => PhpBinaryResolver::artisanCommand('template:list')]));
            }
            $results[] = $result;
        }

        if ($this->option('json')) {
            // 식별자를 지정하면 관리자 API 의 data 와 같은 모양 하나, 생략하면 그 목록
            $this->line((string) json_encode(count($identifiers) === 1 && is_string($requested) ? $results[0] : $results, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        } else {
            array_map($this->report(...), $results);
        }

        $problems = array_sum(array_map(static fn (array $result): int => $result['summary']['error'] + $result['summary']['warning'], $results));

        return $problems > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * 켜진 사용자·관리자 템플릿 식별자를 돌려줍니다.
     *
     * @return array<int, string> 식별자 목록
     */
    private function activeIdentifiers(): array
    {
        return collect(['user', 'admin'])
            ->flatMap(fn (string $type) => $this->templates->getActiveByType($type)->pluck('identifier'))
            ->map(static fn (mixed $identifier): string => (string) $identifier)
            ->values()
            ->all();
    }

    /**
     * 점검하지 못한 이유를 알립니다.
     *
     * @param  string  $code  기계 판독용 이유 (`not_installed`|`failed`)
     * @param  string  $message  이유 문구
     * @param  string|null  $hint  다음에 할 일
     * @return int 종료 코드
     */
    private function notChecked(string $code, string $message, ?string $hint = null): int
    {
        if ($this->option('json')) {
            $this->line((string) json_encode(['error' => $code, 'message' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return self::EXIT_NOT_CHECKED;
        }

        $this->error($message);
        if ($hint !== null) {
            $this->line($hint);
        }

        return self::EXIT_NOT_CHECKED;
    }

    /**
     * 템플릿 하나의 결과를 수준별 표로 냅니다.
     *
     * @param  array<string, mixed>  $result  점검 결과
     * @return void 반환값 없음
     */
    private function report(array $result): void
    {
        $template = $result['template'];

        $this->newLine();
        $this->line('<options=bold>'.OutputFormatter::escape(__('template_compat.console.header', [
            'identifier' => $template['identifier'],
            'type' => __('template_compat.types.'.$template['type']),
            'version' => $template['version'],
            'base' => $template['base_core'] ?? __('template_compat.console.base_unknown'),
            'core' => $result['core_version'],
        ])).'</>');

        if ($result['items'] === []) {
            $this->info(__('template_compat.console.clean'));
            $this->line(__('template_compat.console.clean_detail', ['extensions' => $result['checked']['extensions']]));

            return;
        }

        $this->line(implode(' · ', array_map(
            static fn (string $level, int $count): string => '<fg='.self::COLORS[$level].'>'.__('template_compat.levels.'.$level).' '.$count.'</>',
            array_keys($result['summary']),
            array_values($result['summary']),
        )));

        if ($template['base_core'] === null && $result['summary'][TemplateCompatibilityService::LEVEL_REVIEW] > 0) {
            $this->line(OutputFormatter::escape(__('template_compat.console.base_unknown_notice', ['constraint' => $template['g7_version']])));
        }

        foreach (TemplateCompatibilityService::LEVELS as $level) {
            $items = array_values(array_filter($result['items'], static fn (array $item): bool => $item['level'] === $level));
            if ($items !== []) {
                $this->renderLevel($level, $items);
            }
        }

        $this->newLine();
        $this->line(__('template_compat.console.docs_hint', ['doc' => 'docs/extension/template-commands.md']));
    }

    /**
     * 한 수준의 항목 표를 냅니다.
     *
     * @param  string  $level  수준
     * @param  array<int, array<string, mixed>>  $items  항목 목록
     * @return void 반환값 없음
     */
    private function renderLevel(string $level, array $items): void
    {
        $this->newLine();
        $this->line('<fg='.self::COLORS[$level].';options=bold>['.__('template_compat.levels.'.$level).']</>');

        $table = new Table($this->output);
        $table->setHeaders(array_values(__('template_compat.console.headers')));
        foreach (self::COLUMN_WIDTHS as $column => $width) {
            $table->setColumnMaxWidth($column, $width);
        }
        $table->setRows(array_map(static fn (array $item): array => array_map(OutputFormatter::escape(...), [
            $item['code'],
            (string) ($item['location']['label'] ?? ''),
            $item['title']."\n".$item['message'],
            $item['fix'],
        ]), $items));
        $table->render();
    }
}
