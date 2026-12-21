<?php

namespace App\Console\Commands;

use App\Console\Commands\Traits\LocalizesDescription;
use App\Contracts\ApiDoc\ApiDocSampleSeeder;
use App\Models\Module;
use App\Models\Plugin;
use App\Models\Template;
use App\Models\User;
use App\Support\ApiDoc\ApiDocExampleSanitizer;
use App\Support\ApiDoc\ApiDocSampleService;
use App\Support\ApiDoc\ApiDocScaffolder;
use App\Support\ApiDoc\ApiEndpointProbe;
use App\Support\ApiDoc\ApiRouteInventory;
use App\Support\ApiDoc\ColumnCommentResolver;
use App\Support\ApiDoc\FormRequestIntrospector;
use App\Support\ApiDoc\ResponseSchemaInferrer;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * API 레퍼런스 문서 생성 커맨드
 *
 * 등록된 API 라우트를 전수 수집하고, GET 엔드포인트는 실제 HTTP 호출로 응답을
 * 실측하여 요청 파라미터·응답 필드를 담은 마크다운 레퍼런스 문서를 생성합니다.
 *
 * @generated 블록만 갱신하며 사람이 작성한 서술은 보존합니다.
 */
class ApiDocgenCommand extends Command
{
    use LocalizesDescription;

    /**
     * @var string 커맨드 시그니처
     */
    protected $signature = 'api:docgen
        {--scope=core : 범위 (core, module:vendor-id, plugin:vendor-id, all)}
        {--base-url= : 실측 기준 URL (미지정 시 .env APP_URL)}
        {--user= : 실측 토큰 발급 대상 사용자 ID}
        {--seed : 실측 전 완전 샘플 데이터를 시드 (개발 환경 전용)}
        {--check : 생성하지 않고 누락/미실측만 리포트}
        {--examples-only : 기존 문서에 요청/응답 예시 블록만 in-place 삽입 (표·서술 불가침, 재생성 금지)}
        {--dry-run : 생성 대상만 출력}';

    /**
     * 커맨드를 실행합니다.
     *
     * @param  ApiRouteInventory  $inventory  라우트 인벤토리
     * @param  FormRequestIntrospector  $introspector  FormRequest 분석기
     * @param  ResponseSchemaInferrer  $inferrer  응답 스키마 추론기
     * @param  ApiDocScaffolder  $scaffolder  스캐폴딩 생성기
     * @param  ColumnCommentResolver  $commentResolver  컬럼 주석 해석기
     * @return int 종료 코드
     */
    public function handle(
        ApiRouteInventory $inventory,
        FormRequestIntrospector $introspector,
        ResponseSchemaInferrer $inferrer,
        ApiDocScaffolder $scaffolder,
        ColumnCommentResolver $commentResolver
    ): int {
        $scope = (string) $this->option('scope');
        $routes = $inventory->collect($scope);

        if ($routes === []) {
            $this->warn(__('common.console.api_docgen.no_routes', ['scope' => $scope]));

            return self::SUCCESS;
        }

        $this->info(__('common.console.api_docgen.routes_collected', ['count' => count($routes), 'scope' => $scope]));

        // 도메인 파일 단위로 그룹핑
        $grouped = [];
        foreach ($routes as $route) {
            $file = $this->subResourceFile($route, $this->targetFile($route));
            $grouped[$file][] = $route;
        }

        if ($this->option('dry-run')) {
            foreach ($grouped as $file => $items) {
                $this->line(sprintf('  %s (%d endpoints)', $file, count($items)));
            }

            return self::SUCCESS;
        }

        // --seed: 도메인별 완전 샘플을 시드해 상세 GET 실측 시 null 응답을 최소화
        // (인증보다 먼저 수행해 완전 샘플 사용자로 토큰을 발급 → /me 응답도 채워짐)
        $sampleMap = [];
        $sampleService = null;
        if ($this->option('seed')) {
            if (app()->environment('production')) {
                $this->error(__('common.console.api_docgen.seed_production_blocked'));

                return self::FAILURE;
            }

            // 코어 샘플 우선 시드 — 확장 샘플의 소유자/actor 로 쓰이는 완전 사용자를 확보한다.
            $sampleService = new ApiDocSampleService;
            $sampleMap = $sampleService->seed();
            $this->info(__('common.console.api_docgen.sample_seeded_core', ['count' => count($sampleMap)]));

            // 확장 소유 라우트가 있으면 그 확장의 규약 시더를 발견해 도메인 샘플을 병합한다.
            // 확장 시더가 만든 행도 같은 기록에 넣어 실측 뒤 함께 걷는다.
            foreach ($this->discoverExtensionSeeders($routes) as $label => $seeder) {
                $extMap = $sampleService->track(fn () => $seeder->seed());
                $sampleMap = array_merge($sampleMap, $extMap);
                $this->info(__('common.console.api_docgen.sample_seeded_extension', ['count' => count($extMap), 'label' => $label]));
            }
        }

        $probe = new ApiEndpointProbe($this->option('base-url') ?: null);
        // 인증 사용자: --user 명시 > 완전 샘플 사용자(/me 응답 충실) > 첫 사용자
        $authUserId = $this->option('user')
            ? (int) $this->option('user')
            : $this->sampleUserId($sampleMap);
        $probed = $probe->authenticate($authUserId);

        if (! $probed) {
            $this->warn(__('common.console.api_docgen.token_failed'));
        } else {
            $this->info(__('common.console.api_docgen.base_url', ['url' => $probe->baseUrl()]));
        }

        $stats = ['files' => 0, 'endpoints' => 0, 'probed' => 0, 'skipped' => 0, 'examples' => 0];
        $checkFindings = [];
        $skippedProbes = [];
        $examplesOnly = (bool) $this->option('examples-only');

        // 대상(코어/확장)별 README 목차 항목 누적: readmeKey => ['label' => ..., 'entries' => [...]]
        $readmeIndex = [];

        // 라우트의 도메인이 바뀌면 그 절은 다른 문서로 옮겨 간다. 원래 문서는 이번 회차에 먼저 다시
        // 쓰일 수 있으므로, 쓰기 전에 대상 디렉터리의 문서를 모두 읽어 두고 옮겨 간 절의 사람 값과
        // 블록 뒤 서술을 거기서 가져온다.
        $docSnapshot = [];
        if (! $this->option('check') && ! $examplesOnly) {
            foreach (array_unique(array_map('dirname', array_keys($grouped))) as $dir) {
                foreach (File::glob($dir.DIRECTORY_SEPARATOR.'*.md') ?: [] as $doc) {
                    if (basename($doc) !== 'README.md') {
                        $docSnapshot[$dir][basename($doc)] = File::get($doc);
                    }
                }
            }
        }

        // 이번 실행이 아는 전 라우트 키 — 문서에 남은 블록 중 이 목록에 없는 것(설치본에 아직 없는 번들 라우트 등)은
        // 병합이 원문 그대로 둔다. 다른 문서로 옮겨 간 블록과 구별하려고 실행 전체의 키를 넘긴다.
        $knownKeys = [];
        foreach ($routes as $route) {
            $knownKeys[] = $scaffolder->generatedKey($route);
            $knownKeys[] = $scaffolder->generatedKey($route, true);
        }

        foreach ($grouped as $file => $items) {
            $sections = [];
            $sectionKeys = [];
            $sectionMeta = [];
            $exampleBlocks = [];

            // `Route::match(['get','post'], ...)->name('x')` 는 하나의 라우트명으로 두 엔드포인트를
            // 등록한다. 생성 블록 키가 라우트명뿐이면 한 문서에 같은 키가 둘 생겨, 블록 조회(strpos)가
            // 언제나 첫 블록만 잡아 두 번째 블록의 사람 서술이 재생성마다 유실된다.
            // 문서 안에서 중복되는 라우트명만 골라 키에 메서드를 붙인다 (나머지 키는 그대로 — 전 문서의
            // 키를 바꾸면 기존 블록과 대조가 어긋나 사람 서술이 통째로 사라진다).
            $nameCounts = array_count_values(array_map(
                static fn (array $r): string => $r['name'] ?: $r['uri'],
                $items,
            ));
            $duplicatedNames = array_keys(array_filter($nameCounts, static fn (int $n): bool => $n > 1));

            // 목차용 도메인 파일 항목 (소유별). 예시-only/check 모드에서도 목차는 최신화한다.
            $owner = $items[0]['owner'];
            $readmeKey = $this->readmeFile($owner);
            $readmeIndex[$readmeKey]['label'] = $owner['type'] === 'core'
                ? '코어'
                : ($owner['type'] === 'module' ? '모듈' : '플러그인')." `{$owner['id']}`";
            $readmeIndex[$readmeKey]['entries'][basename($file)] = [
                'domain' => pathinfo($file, PATHINFO_FILENAME),
                'file' => basename($file),
                'count' => count($items),
            ];
            $readmeIndex[$readmeKey]['dir'] = dirname($file);

            foreach ($items as $route) {
                $request = $introspector->introspect($route['controller'], $route['controller_method']);
                [$schema, $probeMeta] = $this->probeEndpoint($probe, $inferrer, $route, $probed, $sampleMap, $request);

                if ($probeMeta['skipped_reason'] === null) {
                    $stats['probed']++;
                } else {
                    $stats['skipped']++;
                    // 실측 제외는 설계상 정상이다 — 부수효과 쓰기·미치환 path·검증 실패는 의도적으로
                    // 호출하지 않고, 그 자리는 사람이 코드 근거로 채운다. drift 로 세면 문서가 완전해도
                    // --check 가 통과할 수 없어 기준이 무의미해진다. 정보로만 남긴다.
                    $skippedProbes[] = "{$route['method']} {$route['uri']} — {$probeMeta['skipped_reason']}";
                }

                $methodScopedKey = in_array($route['name'] ?: $route['uri'], $duplicatedNames, true);
                $key = $scaffolder->generatedKey($route, $methodScopedKey);

                if ($examplesOnly) {
                    // 표·서술을 건드리지 않고 예시 2블록만 산출 (SSoT=스캐폴더 예시 메서드).
                    // 단, 응답 필드 표가 아직 실측 제외 마커(사람이 채운 셀 없음)인데 이번 실측으로
                    // 스키마가 확보됐으면 그 마커를 실측 필드 표로 갱신한다(쓰기 메서드 실측 도입분).
                    $commentMap = $this->columnComments($route, $commentResolver, $sampleMap);
                    $exampleBlocks[$key] = [
                        'request' => $scaffolder->requestExampleBlock($route, $request, $probeMeta),
                        'response' => $scaffolder->responseExampleBlock($schema, $probeMeta),
                        'response_fields' => $schema !== null
                            ? $scaffolder->responseFieldTableBlock($schema, $probeMeta, $commentMap)
                            : null,
                        // 실측이 제외되면 사람이 써 둔 예시를 덮지 않는다(스캐폴더가 기존 예시 보존)
                        'skipped' => $probeMeta['skipped_reason'] !== null,
                    ];
                    $stats['endpoints']++;

                    continue;
                }

                $commentMap = $this->columnComments($route, $commentResolver, $sampleMap);
                $sections[] = $scaffolder->endpointSection($route, $request, $schema, $probeMeta, $commentMap, $methodScopedKey);
                $sectionKeys[] = $key;
                // 「요청 파라미터 없음」이 사실인지(규칙을 읽어 냄) 모름인지를 병합에 알린다.
                $sectionMeta[$key] = [
                    'params_known' => ($request['rules_resolved'] ?? false) === true,
                    'referenced_names' => $request['referenced_names'] ?? [],
                    // 규칙에 타입이 없어 생성기가 기본값 string 을 적은 파라미터 — 사람이 적은 타입을 둔다.
                    'untyped_params' => array_values(array_map(
                        static fn (array $p): string => (string) $p['name'],
                        array_filter($request['params'] ?? [], static fn (array $p): bool => ($p['type_known'] ?? true) === false)
                    )),
                ];
                $stats['endpoints']++;
            }

            if ($this->option('check')) {
                if (! File::exists($file)) {
                    $checkFindings[] = __('common.console.api_docgen.check_doc_missing', ['file' => $file]);
                } else {
                    // 실측 불가 자리를 사람이 채우지 않고 마커로 남겨 두면 문서가 미완이다.
                    // (규정: docs/backend/api-documentation.md "미채움 마커 5종")
                    foreach ($this->unfilledMarkers(File::get($file)) as $marker) {
                        $checkFindings[] = __('common.console.api_docgen.check_unfilled_marker', ['file' => $file, 'marker' => $marker]);
                    }
                }

                continue;
            }

            // examples-only: 재생성 없이 기존 문서에 예시 블록만 in-place 삽입.
            // 전체 재생성은 @generated 블록 내부 표(파라미터/응답 필드)의 사람 서술을
            // TODO 로 되돌리므로, 예시 방출을 위해 재생성을 쓰지 않는다.
            if ($examplesOnly) {
                if (! File::exists($file)) {
                    $this->warn(__('common.console.api_docgen.doc_missing_skip_examples', ['file' => $file]));

                    continue;
                }

                $existing = File::get($file);
                [$updated, $inserted] = $scaffolder->insertExampleBlocks($existing, $exampleBlocks);

                if ($updated !== $existing) {
                    File::put($file, $updated);
                    $stats['files']++;
                }
                $stats['examples'] += $inserted;

                continue;
            }

            $header = $this->documentHeader($file, $items[0]);
            $existing = File::exists($file) ? File::get($file) : null;

            // 기존 문서는 중복 라우트명 블록을 구 키(라우트명만)로 갖고 있다. 그대로 두면 새 키
            // (라우트명::메서드)와 대조되지 않아 이번 재생성에서 그 블록의 사람 서술이 유실된다.
            // 병합 전에 구 키를 등장 순서대로 새 키로 승격한다 — 문서 내 블록 순서는 $items 순서와
            // 같으므로(같은 그룹을 같은 순서로 순회) 메서드 대응이 어긋나지 않는다.
            if ($existing !== null && $duplicatedNames !== []) {
                $existing = $this->migrateDuplicateBlockKeys($existing, $items, $duplicatedNames, $scaffolder);
            }

            // 이 문서에 블록이 없는 키는 같은 디렉터리의 다른 문서(쓰기 전 원문)에서 찾는다.
            $foreignDocs = [];
            foreach ($sectionKeys as $sectionKey) {
                $marker = '<!-- @generated:start:'.$sectionKey.' -->';

                if ($existing !== null && str_contains($existing, $marker)) {
                    continue;
                }

                foreach ($docSnapshot[dirname($file)] ?? [] as $name => $doc) {
                    if ($name !== basename($file) && str_contains($doc, $marker)) {
                        $foreignDocs[$sectionKey] = $doc;
                        break;
                    }
                }
            }

            $content = $scaffolder->mergeDocument($existing, $header, $sections, $sectionKeys, $foreignDocs, $sectionMeta, $knownKeys);
            // 원문 그대로 남긴 블록(이번 실행이 모르는 라우트)도 문서의 엔드포인트다 — 목차 수에 센다.
            $readmeIndex[$readmeKey]['entries'][basename($file)]['count'] += $scaffolder->lastPreservedBlockCount();

            File::ensureDirectoryExists(dirname($file));
            File::put($file, $content);
            $stats['files']++;
        }

        $probe->cleanup();

        // 실측이 끝났으면 샘플을 걷는다 — 남기면 관리자 메뉴·역할·사용자·권한 목록에 실제 데이터처럼 보이고
        // 샘플 권한은 실제 역할에 배정될 수 있다. 시드 중 만든 행과 앞선 실행이 남긴 샘플을 함께 지운다.
        if ($sampleService !== null) {
            $this->info(__('common.console.api_docgen.sample_cleaned', ['count' => $sampleService->cleanup()]));
        }

        // 대상별 API 문서 목차(README.md) 생성/갱신 — 확장 API 레퍼런스 발견성의 규약 진입점.
        // check/dry-run 은 파일을 쓰지 않으므로 제외. examples-only 는 목차도 최신화한다.
        if (! $this->option('check')) {
            $coreReadme = $this->readmeFile(['type' => 'core', 'id' => null]);

            foreach ($readmeIndex as $readmePath => $meta) {
                // 이번 실행에 라우트가 하나도 없는 문서(설치본에 아직 없는 번들 라우트만 다루는 문서)도 목차에 싣는다 —
                // 블록 수가 그 문서의 엔드포인트 수다.
                foreach (File::glob(($meta['dir'] ?? dirname($readmePath)).DIRECTORY_SEPARATOR.'*.md') ?: [] as $doc) {
                    $name = basename($doc);
                    if ($name === 'README.md' || isset($meta['entries'][$name])) {
                        continue;
                    }

                    $blocks = substr_count(File::get($doc), '<!-- @generated:start:');
                    if ($blocks > 0) {
                        $meta['entries'][$name] = ['domain' => pathinfo($name, PATHINFO_FILENAME), 'file' => $name, 'count' => $blocks];
                    }
                }
                $meta['entries'] = array_values($meta['entries']);

                $existing = File::exists($readmePath) ? File::get($readmePath) : null;
                // 코어 README 는 최상위 README 의 "API 레퍼런스" 진입점이므로 확장 목차를 함께 싣는다.
                $extensions = $readmePath === $coreReadme ? $this->scanExtensionApiReadmes() : null;
                $content = $scaffolder->readmeIndex($meta['label'], $meta['entries'], $existing, $extensions);
                File::ensureDirectoryExists(dirname($readmePath));
                File::put($readmePath, $content);
            }

            // 확장 스코프 실행이라 코어 README 를 다시 쓰지 않았어도, 그 확장의 엔드포인트 수가
            // 바뀌었을 수 있으므로 코어 README 의 확장 목차 블록만 in-place 갱신한다.
            if (! array_key_exists($coreReadme, $readmeIndex) && File::exists($coreReadme)) {
                $updated = $scaffolder->refreshExtensionIndex(
                    File::get($coreReadme),
                    $this->scanExtensionApiReadmes()
                );
                if ($updated !== null) {
                    File::put($coreReadme, $updated);
                }
            }
        }

        if ($this->option('check')) {
            // 실측 제외는 정상 동작이므로 참고 정보로만 표시한다 (drift 아님).
            if ($skippedProbes !== []) {
                $this->line(__('common.console.api_docgen.skipped_probes', ['count' => count($skippedProbes)]));
                foreach (array_slice($skippedProbes, 0, 10) as $s) {
                    $this->line('  · '.$s);
                }
                if (count($skippedProbes) > 10) {
                    $this->line('  · '.__('common.console.api_docgen.skipped_probes_more', ['count' => count($skippedProbes) - 10]));
                }
                $this->newLine();
            }

            if ($checkFindings !== []) {
                $this->warn(__('common.console.api_docgen.drift_found', ['count' => count($checkFindings)]));
                foreach (array_slice($checkFindings, 0, 50) as $f) {
                    $this->line('  - '.$f);
                }

                return self::FAILURE;
            }

            $this->info(__('common.console.api_docgen.no_drift'));

            return self::SUCCESS;
        }

        $this->newLine();
        if ($examplesOnly) {
            $this->info(__('common.console.api_docgen.examples_done', [
                'files' => $stats['files'],
                'examples' => $stats['examples'],
                'probed' => $stats['probed'],
                'skipped' => $stats['skipped'],
            ]));

            return self::SUCCESS;
        }

        $this->info(__('common.console.api_docgen.done', [
            'files' => $stats['files'],
            'endpoints' => $stats['endpoints'],
            'probed' => $stats['probed'],
            'skipped' => $stats['skipped'],
        ]));

        return self::SUCCESS;
    }

    /**
     * 수집된 라우트의 소유 확장에서 규약 위치의 샘플 시더를 발견합니다.
     *
     * 확장 컨트롤러 FQCN(`Modules\Vendor\Ext\Http\Controllers\...`)에서 확장 베이스
     * 네임스페이스를 추출하고, `{Base}\Support\ApiDoc\ApiDocSampleService` 규약 클래스가
     * 존재하며 ApiDocSampleSeeder 를 구현하면 인스턴스를 반환합니다. 각 확장은 1회만 처리합니다.
     *
     * @param  array<int, array<string, mixed>>  $routes  수집된 라우트 목록
     * @return array<string, ApiDocSampleSeeder> 확장 라벨(key) => 시더 인스턴스
     */
    private function discoverExtensionSeeders(array $routes): array
    {
        $seeders = [];
        $seen = [];

        foreach ($routes as $route) {
            $owner = $route['owner'];

            if ($owner['type'] === 'core' || $owner['id'] === null) {
                continue;
            }

            $label = $owner['key'];

            if (isset($seen[$label])) {
                continue;
            }
            $seen[$label] = true;

            $base = $this->extensionBaseNamespace($route['controller'] ?? null);

            if ($base === null) {
                continue;
            }

            $class = $base.'\\Support\\ApiDoc\\ApiDocSampleService';

            if (class_exists($class) && is_subclass_of($class, ApiDocSampleSeeder::class)) {
                $seeders[$label] = app($class);
            }
        }

        return $seeders;
    }

    /**
     * 확장 컨트롤러 FQCN 에서 확장 베이스 네임스페이스를 추출합니다.
     *
     * 두 컨트롤러 배치 규약을 모두 지원한다:
     *   - `\Http\Controllers\` (대다수 확장): `Modules\Sirsoft\Page\Http\Controllers\Admin\PageController`
     *     → `Modules\Sirsoft\Page`
     *   - `\Controllers\` (일부 플러그인): `Plugins\Sirsoft\PayKginicis\Controllers\PaymentSignatureController`
     *     → `Plugins\Sirsoft\PayKginicis`
     *
     * `\Http\Controllers\` 를 우선 판정하고, 없으면 `\Controllers\` 세그먼트 앞까지를 베이스로 본다.
     *
     * @param  string|null  $controller  컨트롤러 FQCN (클로저면 null)
     * @return string|null 확장 베이스 네임스페이스 (추출 불가 시 null)
     */
    private function extensionBaseNamespace(?string $controller): ?string
    {
        if ($controller === null) {
            return null;
        }

        if (Str::contains($controller, '\\Http\\Controllers\\')) {
            return Str::before($controller, '\\Http\\Controllers\\');
        }

        if (Str::contains($controller, '\\Controllers\\')) {
            return Str::before($controller, '\\Controllers\\');
        }

        return null;
    }

    /**
     * 엔드포인트를 실측하고 응답 스키마를 추론합니다.
     *
     * @param  ApiEndpointProbe  $probe  실측 프로브
     * @param  ResponseSchemaInferrer  $inferrer  스키마 추론기
     * @param  array<string, mixed>  $route  라우트 메타데이터
     * @param  bool  $probed  실측 가능 여부
     * @param  array<string, array{model: class-string, key: string, value: string}>  $sampleMap  도메인별 대표 샘플 맵
     * @param  array<string, mixed>  $request  FormRequest 분석 결과 (쓰기 바디 구성용)
     * @return array{0: array<string, mixed>|null, 1: array<string, mixed>} 스키마와 실측 메타
     */
    private function probeEndpoint(ApiEndpointProbe $probe, ResponseSchemaInferrer $inferrer, array $route, bool $probed, array $sampleMap = [], array $request = []): array
    {
        $baseUrl = $probe->baseUrl();

        if (! $probed) {
            return [null, ['status' => null, 'skipped_reason' => 'no-token', 'base_url' => $baseUrl, 'resolved_uri' => null, 'body' => null]];
        }

        $uri = $this->resolvePathParams($route, $sampleMap);
        $isWrite = in_array($route['method'], ['POST', 'PUT', 'PATCH', 'DELETE'], true);

        // 요청 예시에 노출할 정규 URI (실측용 per_page 보정 제외).
        $exampleUri = $this->exampleUri($route, $sampleMap);

        // 부수효과가 트랜잭션 롤백으로 되돌릴 수 없는 쓰기(확장 install/activate/update,
        // 언어팩 설치, 코어 업데이트, 파일 업로드 등)는 in-process 실측에서 제외한다.
        // 이들은 파일시스템·프로세스·외부 네트워크를 건드려 롤백 불가·hang 위험이 있다.
        if ($isWrite && $this->isSideEffectfulWrite($route)) {
            return [null, [
                'status' => null,
                'skipped_reason' => 'side-effectful-write',
                'base_url' => $baseUrl,
                'resolved_uri' => $exampleUri,
                'body' => null,
            ]];
        }

        // 쓰기 메서드는 FormRequest 규칙 기반 실측 바디를 만들어 in-process 롤백 실측에 사용한다.
        $writeBody = in_array($route['method'], ['POST', 'PUT', 'PATCH'], true)
            ? $this->buildWriteBody($request, $sampleMap)
            : [];
        $result = $probe->probe($route['method'], $uri, $writeBody);

        if (! $result['ok'] || $result['body'] === null) {
            return [null, [
                'status' => $result['status'],
                'skipped_reason' => $result['skipped_reason'] ?? ('http-'.$result['status']),
                'base_url' => $baseUrl,
                'resolved_uri' => $exampleUri,
                'body' => null,
            ]];
        }

        // 필드 표 샘플값은 응답 예시 블록과 달리 원본 body 에서 추론되므로, 추론 전에 민감값과
        // 식별정보(메일·설치 경로·APP_URL·실측 호스트·공인 IP)를 먼저 가린다.
        $baseHost = parse_url((string) $baseUrl, PHP_URL_HOST);
        $schemaBody = (new ApiDocExampleSanitizer)->sanitize($result['body'], is_string($baseHost) ? [$baseHost] : []);

        return [$inferrer->infer($schemaBody), [
            'status' => $result['status'],
            'skipped_reason' => null,
            'base_url' => $baseUrl,
            'resolved_uri' => $exampleUri,
            'body' => $result['body'],
        ]];
    }

    /**
     * 부수효과가 트랜잭션 롤백으로 되돌릴 수 없는 쓰기 엔드포인트인지 판별합니다.
     *
     * 확장(모듈/플러그인/템플릿) 및 언어팩 설치·활성·업데이트, 코어 업데이트, 파일 업로드,
     * 캐시/워밍업/생성 등 파일시스템·프로세스·외부 네트워크를 건드리는 쓰기는 in-process 롤백
     * 실측이 불가능(hang·비가역 부수효과)하므로 실측에서 제외한다. URI 세그먼트로 판정한다.
     *
     * @param  array<string, mixed>  $route  라우트 메타데이터
     * @return bool 부수효과 쓰기 여부
     */
    private function isSideEffectfulWrite(array $route): bool
    {
        $uri = (string) $route['uri'];

        // 확장/언어팩 관리 도메인의 쓰기는 전량 제외 (install/activate/... 은 실환경 변경).
        if (preg_match('#/api/admin/(modules|plugins|templates|language-packs|core-update)(/|$)#', $uri)) {
            return true;
        }

        // 동작성 세그먼트를 가진 쓰기 (도메인 무관).
        $unsafeSegments = [
            'install', 'install-from-file', 'install-from-github', 'install-from-url', 'install-from-bundled',
            'uninstall', 'activate', 'deactivate', 'bulk-activate', 'update', 'check-updates',
            'refresh-cache', 'clear', 'warmup', 'generate', 'sync', 'backup', 'restore',
            'upload', 'import', 'export', 'manifest-preview', 'preview',
        ];

        foreach ($unsafeSegments as $seg) {
            if (str_contains($uri, '/'.$seg)) {
                return true;
            }
        }

        return false;
    }

    /**
     * 요청 예시에 노출할 정규 URI 를 산출합니다.
     *
     * `resolvePathParams` 는 목록 GET 실측용으로 `?per_page=25` 를 덧붙이지만,
     * 요청 예시에는 이 실측 보정을 제외한 순수 경로(치환된 path 파라미터 포함)를 노출한다.
     * path 파라미터가 치환되지 않은(실측 제외) 경우 `{param}` placeholder 를 그대로 남긴다.
     *
     * @param  array<string, mixed>  $route  라우트 메타데이터
     * @param  array<string, array{model: class-string, key: string, value: string}>  $sampleMap  도메인별 대표 샘플 맵
     * @return string 요청 예시용 URI
     */
    private function exampleUri(array $route, array $sampleMap): string
    {
        $resolved = $this->resolvePathParams($route, $sampleMap);

        // 실측용 per_page 보정 쿼리를 제거해 정규 경로만 남긴다.
        return preg_replace('/[?&]per_page=25$/', '', $resolved) ?? $resolved;
    }

    /**
     * 쓰기 메서드 in-process 실측용 요청 바디를 FormRequest 규칙 근거로 구성합니다.
     *
     * 필수 파라미터를 우선하고, 검증을 통과할 수 있도록 이름·타입·허용값에 맞는 유효값을 채웁니다.
     * 파일(image/file) 파라미터는 실측 바디에서 제외한다(in-process dispatch 로 파일 전송 불가 →
     * 해당 엔드포인트는 http-422 로 스킵되고 정적 요청 예시[multipart]만 방출된다).
     *
     * @param  array<string, mixed>  $request  FormRequest 분석 결과
     * @param  array<string, array{model: class-string, key: string, value: string}>  $sampleMap  도메인별 대표 샘플 맵
     * @return array<string, mixed> 실측 요청 바디
     */
    private function buildWriteBody(array $request, array $sampleMap = []): array
    {
        $params = $request['params'] ?? [];
        $body = [];

        foreach ($params as $p) {
            $name = (string) $p['name'];
            $type = (string) ($p['type'] ?? 'string');

            // 파일 타입은 in-process 바디로 전송 불가 → 생략.
            if (in_array($type, ['file', 'image'], true)) {
                continue;
            }

            $body[$name] = $this->writeValue($name, $type, (string) ($p['allowed'] ?? ''), $sampleMap);
        }

        return $body;
    }

    /**
     * 쓰기 실측 바디의 파라미터 값을 검증 통과 가능하도록 생성합니다.
     *
     * @param  string  $name  파라미터명
     * @param  string  $type  타입
     * @param  string  $allowed  허용값 설명 (in: 열거 등)
     * @param  array<string, array{model: class-string, key: string, value: string}>  $sampleMap  도메인 샘플 맵
     * @return mixed 유효 예시값
     */
    private function writeValue(string $name, string $type, string $allowed, array $sampleMap): mixed
    {
        $lower = strtolower($name);

        // 허용값 in: 열거(백틱)가 있으면 첫 값을 채택(검증 통과 보장).
        if (preg_match('/`([^`]+)`/', $allowed, $m)) {
            return $m[1];
        }

        return match (true) {
            $type === 'boolean' => true,
            $type === 'integer', $type === 'number' => 1,
            $type === 'array' => [],
            $type === 'email' || str_contains($lower, 'email') => 'probe_'.uniqid().'@example.com',
            $type === 'uuid' => (string) Str::uuid(),
            $type === 'date' => '2026-01-01',
            str_contains($lower, 'password') => 'Password123!',
            str_contains($lower, 'url') || str_contains($lower, 'homepage') => 'https://example.com',
            // identifier/slug 는 소문자/숫자/밑줄만 허용하는 규칙이 흔하므로 하이픈 없이 생성.
            str_contains($lower, 'identifier') || str_contains($lower, 'slug') => 'probe_'.uniqid(),
            str_contains($lower, 'locale') || $lower === 'language' => 'ko',
            str_contains($lower, 'country') => 'KR',
            str_contains($lower, 'timezone') => 'Asia/Seoul',
            default => '실측 예시값',
        };
    }

    /**
     * URI 의 path 파라미터를 바인딩된 모델의 실제 레코드로 치환합니다.
     *
     * @param  array<string, mixed>  $route  라우트 메타데이터
     * @param  array<string, array{model: class-string, key: string, value: string}>  $sampleMap  도메인별 대표 샘플 맵
     * @return string 치환된 URI (치환 실패 시 원본 유지 → 프로브가 실측 제외)
     */
    private function resolvePathParams(array $route, array $sampleMap = []): string
    {
        $uri = $route['uri'];
        $domain = $route['domain_group'] ?? null;

        // path 파라미터가 있으면: 완전 샘플 대표 레코드 우선, 없으면 첫 레코드 키로 치환
        foreach ($route['path_params'] as $param) {
            $modelClass = $route['path_bindings'][$param] ?? null;

            // 라우트-모델 바인딩이 없는 확장 패턴(예: show(int $id))은 도메인 샘플 맵의
            // 대표 모델로 폴백한다. 단, 파라미터명이 도메인의 단수 리소스명과 일치할 때만
            // (pages/{page} → Page). {slug}/{hash}/{versionId} 등 route key 가 다른
            // 문자열/보조 파라미터에는 폴백하지 않아 잘못된 치환(404)을 피한다.
            if (! $modelClass && $domain !== null && isset($sampleMap[$domain]) && $this->paramMatchesDomain($param, $domain)) {
                $modelClass = $sampleMap[$domain]['model'];
            }

            if (! $modelClass) {
                // route-model binding 도 도메인 폴백도 없는 문자열 path 파라미터
                // (예: board 의 boards/{slug}/posts/{id}). 도메인 대표 샘플이 명시한
                // path_params 맵(param 명 => 실제 값)에 해당 param 이 있으면 그 값으로 치환한다.
                // slug 라우팅을 쓰는 확장이 route key(id) 와 무관한 slug/id 조합을
                // 실측할 수 있도록 하는 일반 경로다. (파라미터명 정확 일치만 허용 → 오치환 방지)
                $explicit = $domain !== null ? ($sampleMap[$domain]['path_params'][$param] ?? null) : null;

                if ($explicit !== null) {
                    $uri = str_replace('{'.$param.'}', (string) $explicit, $uri);

                    continue;
                }

                // 코어 다수 라우트는 route-model binding 없이 `{id}`/`{identifier}`/`{key}` 문자열
                // 파라미터를 쓰고 컨트롤러가 직접 조회한다. 도메인 대표 샘플 모델의 route key(또는
                // 해당 컬럼)로 치환해 실측 가능하게 한다. (마지막 세그먼트 리소스 파라미터에 한함)
                $generic = $this->resolveGenericPathParam($param, $domain, $sampleMap);

                if ($generic !== null) {
                    $uri = str_replace('{'.$param.'}', (string) $generic, $uri);
                }

                continue;
            }

            // 시드된 완전 샘플 중 같은 모델이 있으면 그 route key 를 우선 사용
            $value = $this->sampleKeyForModel($modelClass, $sampleMap) ?? $this->firstRouteKey($modelClass);

            if ($value !== null) {
                $uri = str_replace('{'.$param.'}', (string) $value, $uri);
            }
        }

        // 목록 GET 은 여러 행을 받아 필드별 non-null 대표 샘플을 확보한다
        // (per_page=1 이면 첫 행이 우연히 비어 "항상 null" 처럼 보임).
        if ($route['method'] === 'GET' && ! Str::contains($uri, '{')) {
            return $uri.(Str::contains($uri, '?') ? '&' : '?').'per_page=25';
        }

        return $uri;
    }

    /**
     * route-model binding 없는 제네릭 path 파라미터를 도메인 샘플 모델의 실제 키로 치환합니다.
     *
     * 코어 다수 라우트는 `{id}`/`{identifier}`/`{key}`/`{slug}` 문자열 파라미터를 쓰고 컨트롤러가
     * 직접 조회한다. 도메인 대표 샘플 모델을 찾아 파라미터명에 대응하는 컬럼값으로 치환한다:
     *   - `id`  → 모델 기본키
     *   - `identifier`/`slug`/`key`/`code` → 같은 이름 컬럼이 있으면 그 값, 없으면 route key
     *   - 그 외 → 치환 안 함(null 반환 → 실측 제외 유지, 오치환 방지)
     *
     * @param  string  $param  path 파라미터명
     * @param  string|null  $domain  도메인 그룹명
     * @param  array<string, array{model: class-string, key: string, value: string}>  $sampleMap  도메인 샘플 맵
     * @return string|null 치환값 (없으면 null)
     */
    private function resolveGenericPathParam(string $param, ?string $domain, array $sampleMap): ?string
    {
        $modelClass = ($domain !== null && isset($sampleMap[$domain]))
            ? $sampleMap[$domain]['model']
            : $this->domainModelHint($domain);

        if (! $modelClass) {
            return null;
        }

        try {
            /** @var Model $model */
            $model = new $modelClass;
            $record = $modelClass::query()->orderBy($model->getKeyName())->first();

            if (! $record) {
                return null;
            }

            $lower = strtolower($param);

            // id 계열 → 기본키
            if ($lower === 'id' || str_ends_with($lower, '_id')) {
                return (string) $record->getKey();
            }

            // identifier/slug/key/code → 동일 컬럼이 있으면 그 값
            if (in_array($lower, ['identifier', 'slug', 'key', 'code'], true)) {
                $val = $record->getAttribute($lower);

                return $val !== null ? (string) $val : (string) $record->getRouteKey();
            }

            // 도메인 단수 리소스명 파라미터 → route key
            if ($domain !== null && $this->paramMatchesDomain($param, $domain)) {
                return (string) $record->getRouteKey();
            }

            return null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * path 파라미터명이 도메인의 단수 리소스명과 일치하는지 판정합니다.
     *
     * 도메인 그룹은 복수형(pages)이고 라우트 파라미터는 단수(page)이므로,
     * 파라미터명 == 도메인명 또는 파라미터명 == 도메인 단수형일 때만 매칭으로 본다.
     * (page ↔ pages). {slug}/{hash}/{versionId} 는 어느 쪽과도 일치하지 않는다.
     *
     * @param  string  $param  path 파라미터명
     * @param  string  $domain  도메인 그룹명 (복수형 가능)
     * @return bool 도메인 리소스 파라미터 여부
     */
    private function paramMatchesDomain(string $param, string $domain): bool
    {
        return $param === $domain
            || $param === Str::singular($domain)
            || Str::plural($param) === $domain;
    }

    /**
     * 라우트의 주 모델 컬럼 주석 맵을 반환합니다 (응답 필드 설명 기본값).
     *
     * path 파라미터에 바인딩된 모델을 우선하고, 없으면 도메인 샘플 맵의 대표
     * 모델을 주 모델로 보고 그 테이블 주석을 사용합니다.
     *
     * @param  array<string, mixed>  $route  라우트 메타데이터
     * @param  ColumnCommentResolver  $resolver  컬럼 주석 해석기
     * @param  array<string, array{model: class-string, key: string, value: string}>  $sampleMap  도메인별 대표 샘플 맵
     * @return array<string, string> 컬럼명 => 주석
     */
    private function columnComments(array $route, ColumnCommentResolver $resolver, array $sampleMap = []): array
    {
        $bindings = $route['path_bindings'] ?? [];

        // 마지막 path 바인딩 모델(가장 구체적인 리소스)을 주 모델로 사용
        $modelClass = null;
        foreach ($bindings as $class) {
            $modelClass = $class;
        }

        // path 바인딩이 없으면(목록/단건 me 등) 도메인 샘플 맵 → 정적 힌트 순으로 유추
        if (! $modelClass) {
            $domain = $route['domain_group'] ?? null;
            $modelClass = ($domain && isset($sampleMap[$domain]) ? $sampleMap[$domain]['model'] : null)
                ?? $this->domainModelHint($domain);
        }

        return $modelClass ? $resolver->forModel($modelClass) : [];
    }

    /**
     * 샘플 맵으로 유추되지 않는 도메인의 주 모델을 정적 힌트로 매핑합니다.
     *
     * me/auth/profile/password 등은 path 바인딩도 없고 sampleMap 키(users)와도
     * 도메인명이 달라 자동 유추가 안 되지만, 모두 User 필드를 반환합니다.
     *
     * @param  string|null  $domain  도메인 그룹명
     * @return class-string|null 주 모델 FQCN (없으면 null)
     */
    private function domainModelHint(?string $domain): ?string
    {
        if ($domain === null) {
            return null;
        }

        $hints = [
            'me' => User::class,
            'auth' => User::class,
            'profile' => User::class,
            'password' => User::class,
            'modules' => Module::class,
            'plugins' => Plugin::class,
            'templates' => Template::class,
        ];

        return $hints[$domain] ?? null;
    }

    /**
     * 완전 샘플 맵에서 샘플 사용자의 DB id 를 조회합니다 (토큰 발급 대상).
     *
     * @param  array<string, array{model: class-string, key: string, value: string}>  $sampleMap  대표 샘플 맵
     * @return int|null 샘플 사용자 id (없으면 null → 첫 사용자로 fallback)
     */
    private function sampleUserId(array $sampleMap): ?int
    {
        $users = $sampleMap['users'] ?? null;

        if (! $users) {
            return null;
        }

        return User::query()
            ->where($users['key'], $users['value'])
            ->value('id');
    }

    /**
     * 시드된 완전 샘플 맵에서 해당 모델의 대표 route key 를 찾습니다.
     *
     * @param  class-string  $modelClass  모델 FQCN
     * @param  array<string, array{model: class-string, key: string, value: string}>  $sampleMap  대표 샘플 맵
     * @return string|null 대표 route key 값 (없으면 null)
     */
    private function sampleKeyForModel(string $modelClass, array $sampleMap): ?string
    {
        foreach ($sampleMap as $sample) {
            if ($sample['model'] === $modelClass) {
                return $sample['value'];
            }
        }

        return null;
    }

    /**
     * 모델의 첫 레코드 route key 값을 반환합니다.
     *
     * @param  class-string  $modelClass  모델 FQCN
     * @return mixed route key 값 (레코드 없으면 null)
     */
    private function firstRouteKey(string $modelClass): mixed
    {
        try {
            /** @var Model $model */
            $model = new $modelClass;
            $keyName = $model->getRouteKeyName();

            $record = $modelClass::query()->orderBy($model->getKeyName())->first();

            return $record?->getAttribute($keyName);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * 라우트가 저장될 문서 파일 경로를 산출합니다.
     *
     * @param  array<string, mixed>  $route  라우트 메타데이터
     * @return string 절대 파일 경로
     */
    private function targetFile(array $route): string
    {
        $owner = $route['owner'];
        $domain = $route['domain_group'];

        if ($owner['type'] === 'core') {
            return base_path("docs/backend/api/{$domain}.md");
        }

        $base = $owner['type'] === 'module' ? 'modules' : 'plugins';

        return base_path("{$base}/_bundled/{$owner['id']}/docs/api/{$domain}.md");
    }

    /**
     * 라우트명의 하위 리소스 이름과 같은 문서가 이미 이 라우트의 블록을 갖고 있으면 그 문서를 돌려줍니다.
     *
     * 도메인은 라우트명의 첫 리소스 세그먼트라(`boards.new.index` → `boards`) 하위 리소스를 따로 다루는 문서
     * (`new.md`)의 블록이 재생성마다 상위 리소스 문서로 옮겨 갔다. 하위 리소스 문서에 블록이 이미 있으면 그 문서가
     * 정본이다. 블록이 다른 이름의 문서에 있으면(도메인이 바뀐 라우트) 지금처럼 관례 문서로 옮긴다.
     *
     * @param  array<string, mixed>  $route  라우트 메타데이터
     * @param  string  $file  관례 문서 경로
     * @return string 블록을 둘 문서 경로
     */
    private function subResourceFile(array $route, string $file): string
    {
        $name = (string) ($route['name'] ?? '');

        if ($name === '') {
            return $file;
        }

        $domain = pathinfo($file, PATHINFO_FILENAME);
        $segments = explode('.', $name);
        $at = array_search($domain, $segments, true);

        if ($at === false) {
            return $file;
        }

        foreach (array_slice($segments, $at + 1) as $segment) {
            $candidate = dirname($file).DIRECTORY_SEPARATOR.Str::slug($segment).'.md';

            if ($candidate !== $file && File::exists($candidate)
                && str_contains(File::get($candidate), '<!-- @generated:start:'.$name.' -->')
            ) {
                return $candidate;
            }
        }

        return $file;
    }

    /**
     * 번들 확장이 소유한 API 문서 목차(README.md)를 파일 시스템 패턴 스캔으로 수집합니다.
     *
     * 확장명을 하드코딩하지 않고 `{modules,plugins}/_bundled/{*}/docs/api/README.md` 존재
     * 여부만으로 발견한다(동적 로딩 원칙). 문서 수·엔드포인트 수는 스캐폴더가 방출한
     * 집계 라인(`**문서 수**: N · **엔드포인트 수**: M`)에서 읽는다.
     *
     * 링크 경로는 코어 README(`docs/backend/api/`) 기준 상대경로로 만든다.
     *
     * @return array<int, array{id: string, type: string, path: string, docs: int, endpoints: int}> 확장 목록
     */
    private function scanExtensionApiReadmes(): array
    {
        $results = [];

        foreach (['modules' => 'module', 'plugins' => 'plugin'] as $dir => $type) {
            $bundled = base_path("{$dir}/_bundled");
            if (! File::isDirectory($bundled)) {
                continue;
            }

            foreach (File::directories($bundled) as $extDir) {
                $readme = $extDir.DIRECTORY_SEPARATOR.'docs'.DIRECTORY_SEPARATOR.'api'.DIRECTORY_SEPARATOR.'README.md';
                if (! File::exists($readme)) {
                    continue;
                }

                $id = basename($extDir);
                $content = File::get($readme);
                $docs = 0;
                $endpoints = 0;
                if (preg_match('/\*\*문서 수\*\*:\s*(\d+)\s*·\s*\*\*엔드포인트 수\*\*:\s*(\d+)/u', $content, $m)) {
                    $docs = (int) $m[1];
                    $endpoints = (int) $m[2];
                }

                $results[] = [
                    'id' => $id,
                    'type' => $type,
                    // docs/backend/api/README.md → 프로젝트 루트까지 3단계 상위
                    'path' => "../../../{$dir}/_bundled/{$id}/docs/api/README.md",
                    'docs' => $docs,
                    'endpoints' => $endpoints,
                ];
            }
        }

        return $results;
    }

    /**
     * 소유 대상의 API 문서 목차(README.md) 경로를 반환합니다.
     *
     * @param  array{type: string, id: string|null}  $owner  소유 메타
     * @return string README.md 절대 경로
     */
    private function readmeFile(array $owner): string
    {
        if ($owner['type'] === 'core') {
            return base_path('docs/backend/api/README.md');
        }

        $base = $owner['type'] === 'module' ? 'modules' : 'plugins';

        return base_path("{$base}/_bundled/{$owner['id']}/docs/api/README.md");
    }

    /**
     * 문서에 남아 있는 미채움 마커를 수집합니다.
     *
     * `api:docgen` 은 실측 불가한 자리에 "사람이 작성하세요" 마커를 남긴다. 실측 불가는 그 자리를
     * 비워둘 사유가 아니며, 컨트롤러/Resource/FormRequest/Enum/lang 을 읽어 채우는 것이 규정이다
     * (docs/backend/api-documentation.md "미채움 마커 5종"). 마커가 남아 있으면 문서는 미완이다.
     *
     * 잔량 전수 집계는 `check-api-doc-unfilled.cjs` 가 담당하고, 여기서는 `--check` 가 자기 scope
     * 문서의 미완을 drift 로 잡기 위해 마커 종류만 요약한다.
     *
     * @param  string  $content  문서 내용
     * @return array<int, string> 발견된 마커 요약 (종류 => 건수)
     */
    private function unfilledMarkers(string $content): array
    {
        $markers = [
            '실측 제외:' => __('common.console.api_docgen.markers.skipped'),
            'TODO: 용도' => __('common.console.api_docgen.markers.param_todo'),
            'TODO: 설명' => __('common.console.api_docgen.markers.field_todo'),
            '실측 응답에 필드 없음' => __('common.console.api_docgen.markers.empty_fields'),
            '대표 에러 없음' => __('common.console.api_docgen.markers.no_errors'),
        ];

        $found = [];

        foreach ($markers as $needle => $label) {
            $count = substr_count($content, $needle);

            if ($count > 0) {
                $found[] = __('common.console.api_docgen.marker_count', ['label' => $label, 'count' => $count]);
            }
        }

        return $found;
    }

    /**
     * 기존 문서의 중복 생성 블록 키를 메서드 스코프 키로 승격합니다.
     *
     * `Route::match(['get','post'], ...)->name('x')` 로 등록된 라우트는 한 문서에 같은
     * `@generated:start:x` 블록을 둘 만든다. 새 키(`x::get` / `x::post`)로 재생성하면 구 키를
     * 가진 기존 블록과 대조되지 않아 그 블록의 사람 서술이 유실되므로, 병합 전에 구 키를
     * 등장 순서대로 새 키로 바꿔 준다.
     *
     * 문서 내 블록 순서는 `$items` 순서와 같다(같은 그룹을 같은 순서로 순회해 생성했다).
     * 따라서 n 번째 구 키 블록에는 그 라우트명을 가진 n 번째 라우트의 메서드를 붙인다.
     *
     * @param  string  $existing  기존 문서 내용
     * @param  array<int, array<string, mixed>>  $items  이 문서의 라우트 목록 (문서 순서)
     * @param  array<int, string>  $duplicatedNames  문서 안에서 중복되는 라우트명
     * @param  ApiDocScaffolder  $scaffolder  키 생성기
     * @return string 키가 승격된 문서 내용
     */
    private function migrateDuplicateBlockKeys(
        string $existing,
        array $items,
        array $duplicatedNames,
        ApiDocScaffolder $scaffolder
    ): string {
        foreach ($duplicatedNames as $name) {
            $methods = array_values(array_map(
                static fn (array $r): string => $r['method'],
                array_filter($items, static fn (array $r): bool => ($r['name'] ?: $r['uri']) === $name),
            ));

            $marker = '<!-- @generated:start:'.$name.' -->';
            $offset = 0;

            foreach ($methods as $method) {
                $pos = strpos($existing, $marker, $offset);

                if ($pos === false) {
                    break;
                }

                $newKey = $scaffolder->generatedKey(['name' => $name, 'uri' => $name, 'method' => $method], true);
                $newMarker = '<!-- @generated:start:'.$newKey.' -->';

                $existing = substr_replace($existing, $newMarker, $pos, strlen($marker));
                $offset = $pos + strlen($newMarker);
            }
        }

        return $existing;
    }

    /**
     * 문서 헤더(제목 + TL;DR)를 생성합니다.
     *
     * @param  string  $file  문서 파일 경로
     * @param  array<string, mixed>  $firstRoute  대표 라우트
     * @return string 문서 헤더
     */
    private function documentHeader(string $file, array $firstRoute): string
    {
        $domain = Str::headline(pathinfo($file, PATHINFO_FILENAME));
        $owner = $firstRoute['owner'];
        $ownerLabel = $owner['type'] === 'core' ? '코어' : "{$owner['type']} `{$owner['id']}`";

        return <<<MD
        # {$domain} API 레퍼런스

        > **소유**: {$ownerLabel} · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

        ---

        ## TL;DR (5초 요약)

        ```text
        1. 이 문서는 실제 API 호출로 실측한 {$domain} 엔드포인트 레퍼런스입니다
        2. 각 엔드포인트: 메서드/URI/권한 + 요청 파라미터 표 + 요청 예시(raw HTTP) + 실측 응답 필드 표 + 응답 예시(envelope)
        3. 응답 필드의 예시값·응답 예시 JSON 은 실제 호출 응답에서 관측된 값입니다
        4. 갱신: 코드 변경 후 php artisan api:docgen 재실행
        5. 설명(TODO) 칸은 사람이 채웁니다
        ```

        ---


        MD;
    }
}
