<?php

namespace Tests\Unit\Support\ApiDoc;

use App\Support\ApiDoc\ApiDocScaffolder;
use App\Support\ApiDoc\FormRequestIntrospector;
use Illuminate\Foundation\Http\FormRequest;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 생성 블록 안 사람 교정의 재생성 유지 테스트
 *
 * 문서를 코드에 맞춰 고친 교정(오류 표에서 일어나지 않는 상태코드 행 삭제, 경로 값을 본문 키로 옮기는
 * FormRequest 의 본문 행 삭제, 선택 인증 그룹 위에 필수 인증을 덧건 라우트의 인증 줄)은 대부분 `@generated`
 * 블록 안에 있다. 생성기가 그 사실을 모르면 기본 재생성이 교정을 되돌린다.
 */
class ApiDocHumanCorrectionRegenerationTest extends TestCase
{
    /**
     * 근거 사실(경로 파라미터·요구 권한)이 그대로인데 사람이 지운 404·403 행은 재생성이 되살리지 않고,
     * 근거 사실이 새로 생기면 그 행을 넣는다.
     *
     * @scenario stage=regeneration_merge
     *
     * @effects human_prose_preserved_on_regeneration
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function 근거_사실이_그대로면_사람이_지운_오류_행을_되살리지_않는다(): void
    {
        $scaffolder = new ApiDocScaffolder;
        $header = "# C\n";
        $keys = ['api.c.destroy'];
        $request = ['request_class' => null, 'params' => [], 'hook_filters' => []];
        $probe = ['status' => null, 'skipped_reason' => 'write-method'];
        $route = static fn (string $uri, array $pathParams, ?string $permission): array => [
            'method' => 'DELETE', 'uri' => $uri, 'name' => 'api.c.destroy',
            'controller' => 'C', 'controller_method' => 'destroy', 'permission' => $permission,
            'middleware' => ['api', 'auth:sanctum'], 'path_params' => $pathParams,
        ];

        $section = $scaffolder->endpointSection($route('/api/c/{id}', ['id'], 'c.delete'), $request, null, $probe);
        $first = $scaffolder->mergeDocument(null, $header, [$section], $keys);
        $this->assertStringContainsString('| 404 | Not Found |', $first, '사전 조건: 생성기가 404 를 추론해야 한다');

        // 사람이 코드를 보고 고친다 — 없는 쿠폰은 400 이라 404 행을 지우고, 403 은 스코프 문구로 바꾸지 않고 지운다.
        $existing = preg_replace('/^\| 404 \| Not Found \|.*\n/m', "| 400 | Bad Request | 대상이 없는 경우 (`exceptions.operation_failed`) |\n", $first, 1);
        $existing = preg_replace('/^\| 403 \| Forbidden \|.*\n/m', '', $existing, 1);
        $this->assertStringNotContainsString('| 404 |', $existing);

        $this->assertSame($existing, $scaffolder->mergeDocument($existing, $header, [$section], $keys), '근거 사실이 그대로인데 사람이 지운 행이 되살아났다');

        // 경로 파라미터가 새로 생기면(전에는 없던 사실) 404 를 넣는다. 권한이 바뀌면 403 을 넣는다.
        $noPath = $scaffolder->endpointSection($route('/api/c', [], 'c.delete'), $request, null, $probe);
        $base = preg_replace('/^\| 403 \| Forbidden \|.*\n/m', '', $scaffolder->mergeDocument(null, $header, [$noPath], $keys), 1);
        $this->assertStringNotContainsString('| 404 |', $base);

        $withPath = $scaffolder->endpointSection($route('/api/c/{id}', ['id'], 'c.delete'), $request, null, $probe);
        $this->assertStringContainsString('| 404 | Not Found |', $scaffolder->mergeDocument($base, $header, [$withPath], $keys), '새 경로 파라미터의 404 가 들어가야 한다');

        $newPermission = $scaffolder->endpointSection($route('/api/c', [], 'c.purge'), $request, null, $probe);
        $this->assertStringContainsString('요구 권한(`c.purge`)', $scaffolder->mergeDocument($base, $header, [$newPermission], $keys), '바뀐 권한의 403 이 들어가야 한다');
    }

    /**
     * 그룹의 `optional.sanctum` 위에 라우트가 `auth:sanctum` 을 덧건 라우트는 필수 인증이다 —
     * 인증 줄·401 행·요청 예시를 필수 인증으로 내고, 그 사실을 적은 사람 인증 줄은 유지한다.
     *
     * @scenario stage=section_scaffold
     *
     * @effects endpoint_section_uses_standard_format, representative_errors_follow_route_meta, human_prose_preserved_on_regeneration
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function 선택_인증_위에_덧건_필수_인증은_필수_인증으로_표기한다(): void
    {
        $scaffolder = new ApiDocScaffolder;
        $route = [
            'method' => 'POST', 'uri' => '/api/p/{product}/inquiries', 'name' => 'api.p.inquiries.store',
            'controller' => 'C', 'controller_method' => 'store', 'permission' => 'p.read',
            'middleware' => ['api', 'optional.sanctum', 'permission:user,p.read', 'auth:sanctum', 'throttle:p.write'],
            'path_params' => ['product'],
        ];
        $request = ['request_class' => 'X', 'params' => [
            ['name' => 'content', 'type' => 'string', 'required' => true, 'allowed' => 'max 5000'],
        ], 'hook_filters' => []];
        $probe = ['status' => null, 'skipped_reason' => 'write-method'];

        $section = $scaffolder->endpointSection($route, $request, null, $probe);

        $this->assertStringContainsString('- **인증/권한**: `auth:sanctum` + `permission:p.read`', $section);
        $this->assertStringContainsString('| 401 | Unauthenticated |', $section);
        $this->assertStringContainsString("Authorization: Bearer {YOUR_TOKEN}\n", $section);
        $this->assertStringNotContainsString('비회원은 헤더 생략 가능', $section);

        // 사람이 「그룹의 `optional.sanctum` 위에 덧건다」 고 사실을 풀어 쓴 인증 줄은 그대로다.
        $header = "# P\n";
        $keys = ['api.p.inquiries.store'];
        $first = $scaffolder->mergeDocument(null, $header, [$section], $keys);
        $humanAuth = '- **인증/권한**: `auth:sanctum` (회원 전용 — 그룹의 `optional.sanctum` 위에 라우트가 `auth:sanctum` 을 덧건다) + `permission:p.read` + `throttle:p.write`';
        $existing = preg_replace('/^- \*\*인증\/권한\*\*: .*$/mu', $humanAuth, $first, 1);

        $this->assertSame($existing, $scaffolder->mergeDocument($existing, $header, [$section], $keys));
    }

    /**
     * `prepareForValidation()` 에서 경로 값을 옮겨 담는 키는 본문 파라미터가 아니다.
     *
     * @scenario stage=request_params_extraction
     *
     * @effects form_request_params_extracted
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function 경로_값을_옮겨_담는_키는_본문_파라미터로_내지_않는다(): void
    {
        $result = (new FormRequestIntrospector)->introspect(ApiDocRouteMergeFixtureController::class, 'download');

        $names = array_column($result['params'], 'name');
        $this->assertNotContains('coupon_id', $names, '경로 값을 옮긴 키가 본문 파라미터로 나왔다');
        $this->assertNotContains('owner_id', $names);
        $this->assertContains('memo', $names, '본문 파라미터는 그대로 나와야 한다');
        $this->assertTrue($result['rules_resolved']);
    }

    /**
     * 응답 봉투의 검증·오류 상세 키는 최상위 `errors` 다 — 사람이 덧붙인 오류 행에 남은 예전 생성 문구
     * `error.errors` 는 재생성이 `errors` 로 바로잡고, 다시 돌려도 그대로다.
     *
     * @scenario stage=regeneration_merge
     *
     * @effects representative_errors_follow_route_meta, human_prose_preserved_on_regeneration
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function 오류_행의_예전_봉투_키_error_errors_는_errors_로_바로잡는다(): void
    {
        $scaffolder = new ApiDocScaffolder;
        $header = "# C\n";
        $keys = ['api.c.store'];
        $route = [
            'method' => 'POST', 'uri' => '/api/c', 'name' => 'api.c.store',
            'controller' => 'C', 'controller_method' => 'store', 'permission' => null,
            'middleware' => ['api', 'auth:sanctum'], 'path_params' => [],
        ];
        $request = ['request_class' => 'X', 'params' => [
            ['name' => 'ids', 'type' => 'array', 'required' => true, 'allowed' => 'max 50'],
        ], 'hook_filters' => []];
        $section = $scaffolder->endpointSection($route, $request, null, ['status' => null, 'skipped_reason' => 'write-method']);
        $first = $scaffolder->mergeDocument(null, $header, [$section], $keys);

        $existing = preg_replace(
            '/^\| 422 \| Unprocessable Entity \|.*$/mu',
            "| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`error.errors` 에 필드별 메시지) — 중복 ID |\n"
            .'| 500 | Internal Server Error | 처리 중 예외 (`messages.c.failed`, `error.errors.detail` 에 원인 요약) |',
            $first,
            1
        );

        $regenerated = $scaffolder->mergeDocument($existing, $header, [$section], $keys);

        $this->assertStringNotContainsString('error.errors', $regenerated);
        $this->assertStringContainsString('(`errors` 에 필드별 메시지) — 중복 ID |', $regenerated, '사람이 덧붙인 조건은 남아야 한다');
        $this->assertStringContainsString('`errors.detail` 에 원인 요약', $regenerated);
        $this->assertSame($regenerated, $scaffolder->mergeDocument($regenerated, $header, [$section], $keys), '두 번째 재생성은 그대로여야 한다');
    }

    /**
     * 사람이 같은 상태코드 행 사이에 다른 상태코드 행을 끼워 둔 오류 표(422 · 409 · 422)는 그 순서 그대로 남는다.
     * 상태코드별로 묶어 다시 쓰면 첫 재생성 뒤 두 번째 재생성이 행 순서를 바꿔 연속 실행 diff 가 0 이 되지 않는다.
     *
     * @scenario stage=regeneration_merge
     *
     * @effects human_prose_preserved_on_regeneration
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function 사람이_끼워_둔_오류_행_순서는_재생성이_바꾸지_않는다(): void
    {
        $scaffolder = new ApiDocScaffolder;
        $header = "# C\n";
        $keys = ['api.c.store'];
        $route = [
            'method' => 'POST', 'uri' => '/api/c', 'name' => 'api.c.store',
            'controller' => 'C', 'controller_method' => 'store', 'permission' => 'c.update',
            'middleware' => ['api', 'auth:sanctum'], 'path_params' => [],
        ];
        $request = ['request_class' => 'X', 'params' => [
            ['name' => 'version', 'type' => 'string', 'required' => false, 'allowed' => null],
        ], 'hook_filters' => []];
        $section = $scaffolder->endpointSection($route, $request, null, ['status' => null, 'skipped_reason' => 'write-method']);
        $first = $scaffolder->mergeDocument(null, $header, [$section], $keys);

        $existing = preg_replace(
            '/^\| 422 \| Unprocessable Entity \|.*$/mu',
            "| 422 | Unprocessable Entity | 이미 실행 중 · 파라미터 검증 실패 |\n"
            ."| 409 | Conflict | 미서명 배포본 |\n"
            ."| 422 | Unprocessable Entity | 서명 불일치 |\n"
            .'| 500 | Server Error | 예기치 못한 오류 |',
            $first,
            1
        );

        $regenerated = $scaffolder->mergeDocument($existing, $header, [$section], $keys);

        $this->assertSame($existing, $regenerated, '사람이 둔 오류 행 순서가 바뀌었다');
        $this->assertSame($regenerated, $scaffolder->mergeDocument($regenerated, $header, [$section], $keys), '두 번째 재생성은 그대로여야 한다');
    }

    /**
     * 오류 행이 대괄호 키(`error.errors['placements.N.position']`)로 적은 예전 봉투 키도 `errors[…]` 로 바로잡는다.
     * 화면 정의의 바인딩 표기(`{{error.errors?.compile_error}}` — 엔진 ErrorContext 의 `errors`)는 응답 봉투 키가 아니라 그대로 둔다.
     *
     * @scenario stage=regeneration_merge
     *
     * @effects representative_errors_follow_route_meta, human_prose_preserved_on_regeneration
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function 오류_행의_대괄호_봉투_키도_바로잡고_화면_바인딩_표기는_둔다(): void
    {
        $scaffolder = new ApiDocScaffolder;
        $header = "# C\n";
        $keys = ['api.c.store'];
        $route = [
            'method' => 'POST', 'uri' => '/api/c', 'name' => 'api.c.store',
            'controller' => 'C', 'controller_method' => 'store', 'permission' => null,
            'middleware' => ['api', 'auth:sanctum'], 'path_params' => [],
        ];
        $request = ['request_class' => 'X', 'params' => [
            ['name' => 'placements', 'type' => 'array', 'required' => true, 'allowed' => null],
        ], 'hook_filters' => []];
        $section = $scaffolder->endpointSection($route, $request, null, ['status' => null, 'skipped_reason' => 'write-method']);
        $first = $scaffolder->mergeDocument(null, $header, [$section], $keys);

        $existing = preg_replace(
            '/^\| 422 \| Unprocessable Entity \|.*$/mu',
            "| 422 | Unprocessable Entity | `error.errors['placements.N.position']` — 자리 상한 초과. 컴파일 실패는 `errors.compile_error`(화면 정의가 `{{error.errors?.compile_error}}` 로 읽는 자리) |",
            $first,
            1
        );

        $regenerated = $scaffolder->mergeDocument($existing, $header, [$section], $keys);

        $this->assertStringContainsString("`errors['placements.N.position']` — 자리 상한 초과", $regenerated);
        $this->assertStringNotContainsString('`error.errors[', $regenerated);
        $this->assertStringContainsString('`{{error.errors?.compile_error}}`', $regenerated, '화면 바인딩 표기는 바꾸지 않는다');
        $this->assertSame($regenerated, $scaffolder->mergeDocument($regenerated, $header, [$section], $keys), '두 번째 재생성은 그대로여야 한다');
    }

    /**
     * 사람이 늘려 쓴 응답 모양 안내 줄(`_목록 응답: … 목록 밖에 …_`)과, 생성기가 내지 않는 모양의 안내 줄
     * (`_목록 응답: \`data[]\` …_`)은 사람 서술이다 — 재생성이 생성 문구로 깎거나 지우지 않고, 생성 문구와 겹쳐 두지도 않는다.
     *
     * @scenario stage=regeneration_merge
     *
     * @effects human_prose_preserved_on_regeneration
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function 사람이_늘려_쓴_응답_모양_안내_줄은_재생성이_지우지_않는다(): void
    {
        $scaffolder = new ApiDocScaffolder;
        $header = "# C\n";
        $request = ['request_class' => null, 'params' => [], 'hook_filters' => []];
        $probe = ['status' => 200, 'skipped_reason' => null];
        $route = static fn (string $name): array => [
            'method' => 'GET', 'uri' => '/api/'.$name, 'name' => $name,
            'controller' => 'C', 'controller_method' => 'index', 'permission' => null,
            'middleware' => ['api'], 'path_params' => [],
        ];

        // 목록(페이지) 응답 — 생성 안내 줄을 사람이 늘려 썼다.
        $collection = ['envelope' => ['data'], 'shape' => 'collection', 'fields' => [['name' => 'id', 'type' => 'integer', 'sample' => '1']], 'pagination' => true];
        $section = $scaffolder->endpointSection($route('api.c.index'), $request, $collection, $probe);
        $first = $scaffolder->mergeDocument(null, $header, [$section], ['api.c.index']);
        $generatedNote = '_목록 응답: `data.data[]` 배열 항목의 필드 + `data.pagination`._';
        $this->assertStringContainsString($generatedNote, $first, '사전 조건: 생성 안내 줄');
        $humanNote = '_목록 응답: `data.data[]` 배열 항목의 필드 + `data.pagination`. 목록 밖에 `data.flag`(boolean — 화면이 열 선택에 쓴다)._';
        $existing = str_replace($generatedNote, $humanNote, $first);

        $this->assertSame($existing, $scaffolder->mergeDocument($existing, $header, [$section], ['api.c.index']), '사람이 늘려 쓴 안내 줄이 생성 문구로 깎였다');

        // 배열 응답 — 생성기는 안내 줄을 내지 않고, 사람이 적어 두었다.
        $array = ['envelope' => ['data'], 'shape' => 'array', 'fields' => [['name' => 'slug', 'type' => 'string', 'sample' => 'new']], 'pagination' => false];
        $arraySection = $scaffolder->endpointSection($route('api.l.index'), $request, $array, $probe);
        $arrayFirst = $scaffolder->mergeDocument(null, $header, [$arraySection], ['api.l.index']);
        $arrayExisting = str_replace("**응답 필드** (`data` 내부)\n\n", "**응답 필드** (`data` 내부)\n\n_목록 응답: `data[]` 배열 항목의 필드._\n\n", $arrayFirst);
        $this->assertNotSame($arrayFirst, $arrayExisting, '사전 조건: 안내 줄을 넣었다');

        $this->assertSame($arrayExisting, $scaffolder->mergeDocument($arrayExisting, $header, [$arraySection], ['api.l.index']), '생성기가 내지 않는 모양의 사람 안내 줄이 지워졌다');
    }

    /**
     * 사람이 `array` 를 원소 타입까지 적은 `integer[]` 는 더 구체적인 같은 사실이다 — 파라미터 표·응답 필드 표 모두 유지한다.
     *
     * @scenario stage=regeneration_merge
     *
     * @effects human_prose_preserved_on_regeneration
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function 원소_타입을_적은_배열_타입은_재생성이_array_로_되돌리지_않는다(): void
    {
        $scaffolder = new ApiDocScaffolder;
        $header = "# C\n";
        $keys = ['api.c.update'];
        $route = [
            'method' => 'PUT', 'uri' => '/api/c', 'name' => 'api.c.update',
            'controller' => 'C', 'controller_method' => 'update', 'permission' => null,
            'middleware' => ['api'], 'path_params' => [],
        ];
        $request = ['request_class' => 'X', 'params' => [
            ['name' => 'grade_ids', 'type' => 'array', 'required' => false, 'allowed' => 'max 20'],
        ], 'hook_filters' => []];
        $schema = ['envelope' => ['data'], 'shape' => 'object', 'fields' => [['name' => 'grade_ids', 'type' => 'array', 'sample' => '[]']], 'pagination' => false];
        $section = $scaffolder->endpointSection($route, $request, $schema, ['status' => 200, 'skipped_reason' => null]);
        $first = $scaffolder->mergeDocument(null, $header, [$section], $keys);
        $this->assertStringContainsString('| grade_ids | body | array | 아니오 | max 20 |', $first, '사전 조건: 파라미터 행');
        $this->assertStringContainsString('| grade_ids | array | `[]` |', $first, '사전 조건: 응답 필드 행');

        $existing = str_replace(
            ['| grade_ids | body | array | 아니오 | max 20 |', '| grade_ids | array | `[]` |'],
            ['| grade_ids | body | integer[] | 아니오 | max 20 |', '| grade_ids | integer[] | `[]` |'],
            $first
        );

        $this->assertSame($existing, $scaffolder->mergeDocument($existing, $header, [$section], $keys), '`integer[]` 가 `array` 로 되돌아갔다');
    }

    /**
     * PHP 는 빈 맵을 `[]` 로 내보낸다 — 빈 표본의 `array` 는 사람이 적은 `object` 를 뒤집을 근거가 아니다.
     * 값이 든 `[...]` 표본이 오면 실제 배열이므로 갱신한다.
     *
     * @scenario stage=regeneration_merge
     *
     * @effects human_prose_preserved_on_regeneration
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function 빈_배열_표본은_사람이_적은_object_타입을_되돌리지_않는다(): void
    {
        $scaffolder = new ApiDocScaffolder;
        $header = "# P\n";
        $keys = ['api.p.show'];
        $route = [
            'method' => 'GET', 'uri' => '/api/p', 'name' => 'api.p.show',
            'controller' => 'P', 'controller_method' => 'show', 'permission' => null,
            'middleware' => ['api'], 'path_params' => [],
        ];
        $request = ['request_class' => null, 'params' => [], 'hook_filters' => []];
        $schemaWith = fn (string $sample) => ['envelope' => ['data'], 'shape' => 'object', 'fields' => [['name' => 'locked_reasons', 'type' => 'array', 'sample' => $sample]], 'pagination' => false];
        $empty = $scaffolder->endpointSection($route, $request, $schemaWith('[]'), ['status' => 200, 'skipped_reason' => null]);
        $first = $scaffolder->mergeDocument(null, $header, [$empty], $keys);
        $this->assertStringContainsString('| locked_reasons | array | `[]` |', $first, '사전 조건: 응답 필드 행');

        $existing = str_replace('| locked_reasons | array | `[]` |', '| locked_reasons | object | `{}` |', $first);
        $this->assertSame($existing, $scaffolder->mergeDocument($existing, $header, [$empty], $keys), '빈 표본 `[]` 이 사람이 적은 `object` 를 `array` 로 되돌렸다');

        $filled = $scaffolder->endpointSection($route, $request, $schemaWith('["a"]'), ['status' => 200, 'skipped_reason' => null]);
        $this->assertStringContainsString('| locked_reasons | array | `["a"]` |', $scaffolder->mergeDocument($existing, $header, [$filled], $keys), '값이 든 배열 표본은 갱신해야 한다');
    }

    /**
     * `sometimes|required` 는 「보내면 비울 수 없다」 이지 필수가 아니다 — 필수 열은 아니오다.
     *
     * @scenario stage=request_params_extraction
     *
     * @effects form_request_params_extracted
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function sometimes_와_함께_쓴_required_는_필수로_내지_않는다(): void
    {
        $result = (new FormRequestIntrospector)->introspect(ApiDocRouteMergeFixtureController::class, 'settings');
        $params = array_column($result['params'], null, 'name');

        $this->assertFalse($params['order_settings.days']['required'], '`sometimes|required` 가 필수로 나왔다');
        $this->assertFalse($params['order_settings.mode']['required'], '배열 규칙의 `sometimes`, `required` 가 필수로 나왔다');
        $this->assertTrue($params['name']['required'], '`required` 만 쓴 파라미터는 필수다');
    }

    /**
     * 소제목(`**요청 파라미터**` 등) 없이 메타 줄 뒤에 사람이 표와 서술을 적은 옛 형식 블록 — 재생성이 그 서술을
     * 통째로 지우던 결함. 서술은 머리 서술로 남고, 사람 표의 파라미터 설명은 생성 표가 이어받으며(표가 겹치지 않음),
     * 다시 돌려도 그대로다.
     *
     * @scenario stage=regeneration_merge
     *
     * @effects human_prose_preserved_on_regeneration
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function 소제목_없는_옛_형식_블록의_사람_서술을_재생성이_지우지_않는다(): void
    {
        $scaffolder = new ApiDocScaffolder;
        $header = "# E\n";
        $keys = ['api.e.show'];
        $route = [
            'method' => 'GET', 'uri' => '/api/e/{slug}', 'name' => 'api.e.show',
            'controller' => 'C', 'controller_method' => 'show', 'permission' => null,
            'middleware' => ['api'], 'path_params' => ['slug'],
        ];
        $request = ['request_class' => 'X', 'params' => [
            ['name' => 'tab', 'type' => 'integer', 'required' => false, 'allowed' => 'min 1'],
        ], 'hook_filters' => []];
        $section = $scaffolder->endpointSection($route, $request, null, ['status' => null, 'skipped_reason' => 'unresolved-path-param']);

        $existing = $header."\n### GET /api/e/{slug}\n<!-- @generated:start:api.e.show -->\n"
            ."- **라우트명**: `api.e.show`\n- **컨트롤러**: `C@show`\n\n"
            ."| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |\n| --- | --- | --- | --- | --- | --- |\n"
            ."| tab | query | integer | 아니오 | — | 고른 탭(없으면 첫 탭) |\n\n"
            ."응답 `data`: 카드 필드 + `tabs[]{id, name}`.\n\n"
            ."이 호출이 조회수를 올립니다. 에러: 404(보이지 않는 기획전).\n<!-- @generated:end -->\n";

        $regenerated = $scaffolder->mergeDocument($existing, $header, [$section], $keys);

        $this->assertStringContainsString('응답 `data`: 카드 필드 + `tabs[]{id, name}`.', $regenerated, '사람 서술이 지워졌다');
        $this->assertStringContainsString('이 호출이 조회수를 올립니다. 에러: 404(보이지 않는 기획전).', $regenerated);
        $this->assertStringContainsString('| tab | query | integer | 아니오 | min 1 | 고른 탭(없으면 첫 탭) |', $regenerated, '사람 표의 설명을 생성 표가 이어받아야 한다');
        $this->assertSame(1, substr_count($regenerated, '| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |'), '옛 사람 표와 생성 표가 겹쳤다');
        $this->assertSame($regenerated, $scaffolder->mergeDocument($regenerated, $header, [$section], $keys), '두 번째 재생성은 그대로여야 한다');
    }

    /**
     * 에러 응답 소제목 줄에 바로 붙인 한 줄 서술(`**에러 응답** — 401, 404(…)`)은 재생성마다 본문에 한 줄씩 다시
     * 쌓이던 결함 — 재생성은 그대로 두고, 앞선 재생성이 쌓은 사본은 걷어 낸다.
     *
     * @scenario stage=regeneration_merge
     *
     * @effects human_prose_preserved_on_regeneration
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function 에러_응답_소제목_줄의_한_줄_서술은_재생성마다_쌓이지_않는다(): void
    {
        $scaffolder = new ApiDocScaffolder;
        $header = "# C\n";
        $keys = ['api.c.order'];
        $route = [
            'method' => 'GET', 'uri' => '/api/c/{id}/order', 'name' => 'api.c.order',
            'controller' => 'C', 'controller_method' => 'order', 'permission' => 'c.read',
            'middleware' => ['api', 'auth:sanctum'], 'path_params' => ['id'],
        ];
        $request = ['request_class' => null, 'params' => [], 'hook_filters' => []];
        $section = $scaffolder->endpointSection($route, $request, null, ['status' => null, 'skipped_reason' => 'unresolved-path-param']);
        $first = $scaffolder->mergeDocument(null, $header, [$section], $keys);

        $line = '— 401, 403(조회 권한 없음), 404(없는 분류).';
        $existing = preg_replace('/\*\*에러 응답\*\*\n\n(?:\|[^\n]*\n)+/u', "**에러 응답** {$line}\n", $first, 1);
        $this->assertStringNotContainsString('| 401 |', $existing, '사전 조건: 표 대신 한 줄 서술');

        $once = $scaffolder->mergeDocument($existing, $header, [$section], $keys);
        $this->assertSame(1, substr_count($once, $line), '재생성이 한 줄 서술을 본문에 다시 붙였다');
        $this->assertSame($once, $scaffolder->mergeDocument($once, $header, [$section], $keys), '두 번째 재생성은 그대로여야 한다');

        // 앞선 재생성이 쌓아 둔 사본은 걷힌다.
        $accumulated = str_replace("**에러 응답** {$line}\n", "**에러 응답** {$line}\n\n{$line}\n\n{$line}\n", $existing);
        $this->assertSame(1, substr_count($scaffolder->mergeDocument($accumulated, $header, [$section], $keys), $line), '쌓인 사본이 남았다');
    }

    /**
     * 요청 파라미터 표 아래 확장 훅 안내 줄 뒤에 사람 서술이 오면, 재생성마다 안내 줄이 한 줄씩 늘던 결함 —
     * 안내 줄은 하나만 남고 사람 서술은 그대로다(쌓인 사본도 걷힌다).
     *
     * @scenario stage=regeneration_merge
     *
     * @effects human_prose_preserved_on_regeneration
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function 확장_훅_안내_줄은_사람_서술이_뒤에_와도_재생성마다_늘지_않는다(): void
    {
        $scaffolder = new ApiDocScaffolder;
        $header = "# S\n";
        $keys = ['api.s.index'];
        $route = [
            'method' => 'GET', 'uri' => '/api/s', 'name' => 'api.s.index',
            'controller' => 'C', 'controller_method' => 'index', 'permission' => null,
            'middleware' => ['api'], 'path_params' => [],
        ];
        $request = ['request_class' => 'X', 'params' => [
            ['name' => 'page', 'type' => 'integer', 'required' => false, 'allowed' => 'min 1'],
        ], 'hook_filters' => ['s.list_validation_rules']];
        $section = $scaffolder->endpointSection($route, $request, null, ['status' => null, 'skipped_reason' => 'not-probed']);
        $first = $scaffolder->mergeDocument(null, $header, [$section], $keys);
        $note = '> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`s.list_validation_rules`).';
        $this->assertStringContainsString($note, $first, '사전 조건: 훅 안내 줄');

        $prose = "**목록은 경량 표현입니다.**\n\n국가별 설정은 목록 화면이 그리는 필드만 담습니다.";
        $existing = str_replace($note."\n", $note."\n\n".$prose."\n", $first);

        $once = $scaffolder->mergeDocument($existing, $header, [$section], $keys);
        $this->assertSame(1, substr_count($once, $note), '훅 안내 줄이 늘었다');
        $this->assertStringContainsString($prose, $once);
        $this->assertSame($once, $scaffolder->mergeDocument($once, $header, [$section], $keys), '두 번째 재생성은 그대로여야 한다');

        $accumulated = str_replace($note."\n", $note."\n\n".$note."\n\n".$note."\n", $existing);
        $this->assertSame(1, substr_count($scaffolder->mergeDocument($accumulated, $header, [$section], $keys), $note), '쌓인 사본이 남았다');
    }

    /**
     * 엔드포인트 제목을 `## METHOD URI` 로 쓰고 종료 표식에 키를 붙인(`<!-- @generated:end:KEY -->`) 손 형식 문서 —
     * 생성기가 블록을 알아보지 못해 원문 전체를 머리말로 두고 절을 끝에 덧붙이던(재생성마다 늘어남) 결함.
     * 제목 수준과 사람 서술은 그대로 두고, 다시 돌려도 바이트가 같아야 한다.
     *
     * @scenario stage=regeneration_merge
     *
     * @effects human_prose_preserved_on_regeneration
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function 두_단계_제목과_키_붙은_종료_표식의_손_형식_문서는_재생성이_절을_덧붙이지_않는다(): void
    {
        $scaffolder = new ApiDocScaffolder;
        $header = "# R\n";
        $keys = ['web.r.feed'];
        $route = [
            'method' => 'GET', 'uri' => '/r/feed.xml', 'name' => 'web.r.feed',
            'controller' => 'C', 'controller_method' => 'feed', 'permission' => null,
            'middleware' => ['throttle:120,1'], 'path_params' => [],
        ];
        $request = ['request_class' => null, 'params' => [], 'hook_filters' => []];
        $section = $scaffolder->endpointSection($route, $request, null, ['status' => 200, 'skipped_reason' => 'http-200']);

        $existing = "# R 피드\n\n## 설계\n\n비회원 관점으로 고정한다.\n\n---\n\n"
            ."## GET /r/feed.xml\n<!-- @generated:start:web.r.feed -->\n"
            ."- **라우트명**: `web.r.feed`\n- **인증/권한**: 없음 (공개) · `throttle:120,1`\n\n"
            ."**응답 헤더**\n\n| 헤더 | 실측 예시값 | 설명 |\n| --- | --- | --- |\n| ETag | `\"abc\"` | 지문 해시 |\n\n"
            ."`<author>` 를 넣지 않는다.\n<!-- @generated:end:web.r.feed -->\n\n"
            ."## 설정\n\n항목 수는 게시판 설정에서만 정한다.\n";

        $regenerated = $scaffolder->mergeDocument($existing, $header, [$section], $keys);

        $this->assertSame(1, substr_count($regenerated, 'GET /r/feed.xml'), '절이 끝에 덧붙었다');
        $this->assertStringContainsString("## GET /r/feed.xml\n<!-- @generated:start:web.r.feed -->", $regenerated, '제목 수준이 바뀌었다');
        $this->assertStringContainsString('| ETag | `"abc"` | 지문 해시 |', $regenerated, '사람 표가 지워졌다');
        $this->assertStringContainsString('`<author>` 를 넣지 않는다.', $regenerated, '사람 서술이 지워졌다');
        $this->assertStringContainsString("## 설정\n\n항목 수는 게시판 설정에서만 정한다.\n", $regenerated);
        $this->assertStringContainsString("## 설계\n\n비회원 관점으로 고정한다.", $regenerated);
        $this->assertSame($regenerated, $scaffolder->mergeDocument($regenerated, $header, [$section], $keys), '두 번째 재생성은 그대로여야 한다');
    }

    /**
     * 한 블록이 여러 라우트를 함께 다루는 손 형식(합친 제목 `GET a · PUT a`, 라우트명 줄의 「세그먼트 형태」 병기) —
     * 생성기가 함께 다룬 라우트를 문서에 없는 라우트로 보고 절을 끝에 덧붙이고 합친 제목을 깎던 결함.
     *
     * @scenario stage=regeneration_merge
     *
     * @effects human_prose_preserved_on_regeneration
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function 한_블록이_함께_다루는_라우트는_재생성이_따로_덧붙이지_않는다(): void
    {
        $scaffolder = new ApiDocScaffolder;
        $header = "# S\n";
        $route = static fn (string $method, string $uri, string $name): array => [
            'method' => $method, 'uri' => $uri, 'name' => $name,
            'controller' => 'C', 'controller_method' => 'x', 'permission' => null,
            'middleware' => ['api', 'auth:sanctum'], 'path_params' => [],
        ];
        $request = ['request_class' => null, 'params' => [], 'hook_filters' => []];
        $probe = ['status' => null, 'skipped_reason' => 'write-method'];
        $routes = [
            $route('GET', '/api/s', 'api.s.show'),
            $route('PUT', '/api/s', 'api.s.update'),
            $route('GET', '/s/feed.xml', 'web.s.feed'),
            $route('GET', '/s/feed/xml', 'web.s.feed.extensionless'),
        ];
        $sections = array_map(static fn (array $r): string => $scaffolder->endpointSection($r, $request, null, $probe), $routes);
        $keys = array_map(static fn (array $r): string => $r['name'], $routes);

        $first = $scaffolder->mergeDocument(null, $header, [$sections[0], $sections[2]], ['api.s.show', 'web.s.feed']);
        $existing = str_replace(
            ["### GET /api/s\n", '- **라우트명**: `web.s.feed`'],
            ["### GET /api/s · PUT /api/s\n", '- **라우트명**: `web.s.feed` (세그먼트 형태: `web.s.feed.extensionless`)'],
            $first
        );

        $regenerated = $scaffolder->mergeDocument($existing, $header, $sections, $keys);

        $this->assertStringContainsString("### GET /api/s · PUT /api/s\n<!-- @generated:start:api.s.show -->", $regenerated, '합친 제목이 깎였다');
        $this->assertStringNotContainsString('@generated:start:api.s.update', $regenerated, '함께 다룬 PUT 라우트가 따로 덧붙었다');
        $this->assertStringNotContainsString('@generated:start:web.s.feed.extensionless', $regenerated, '라우트명 줄에 병기한 라우트가 따로 덧붙었다');
        $this->assertSame($regenerated, $scaffolder->mergeDocument($regenerated, $header, $sections, $keys), '두 번째 재생성은 그대로여야 한다');
    }

    /**
     * 응답 필드 소제목 뒤에 사람 표와 서술만 있고 다음 소제목(`**응답 예시**`·`**에러 응답**`)이 없는 옛 형식 블록 —
     * 1회차가 사람 표를 「실측 제외」 표식으로 바꾸고, 2회차가 표식 뒤 사람 서술을 지우던 결함. 인증 줄의
     * `permission:user,` 접두(비회원 포함 스코프)도 같은 사실로 읽어 사람 줄을 유지한다.
     *
     * @scenario stage=regeneration_merge
     *
     * @effects human_prose_preserved_on_regeneration
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function 다음_소제목_없는_옛_응답_필드_구간의_사람_표와_서술을_재생성이_지우지_않는다(): void
    {
        $scaffolder = new ApiDocScaffolder;
        $header = "# B\n";
        $keys = ['api.b.media'];
        $route = [
            'method' => 'POST', 'uri' => '/api/b/{slug}/media', 'name' => 'api.b.media',
            'controller' => 'C', 'controller_method' => 'upload', 'permission' => 'b.{slug}.upload',
            'middleware' => ['api', 'optional.sanctum', 'permission:user,b.{slug}.upload'], 'path_params' => ['slug'],
        ];
        $request = ['request_class' => null, 'params' => [], 'hook_filters' => []];
        $section = $scaffolder->endpointSection($route, $request, null, ['status' => null, 'skipped_reason' => 'unresolved-path-param']);

        $existing = $header."\n### POST /api/b/{slug}/media\n<!-- @generated:start:api.b.media -->\n"
            ."- **라우트명**: `api.b.media`\n"
            ."- **인증/권한**: `optional.sanctum` + `permission:user,b.{slug}.upload` (비회원 포함) · `throttle:60,1`\n\n"
            ."**요청 파라미터**\n\n| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |\n| --- | --- | --- | --- | --- | --- |\n"
            ."| slug | path | string | 예 | — | 게시판 slug |\n\n"
            ."**응답 필드** (`data` 내부)\n\n| 필드 | 타입 | 실측 예시값 | 용도/설명 |\n| --- | --- | --- | --- |\n"
            ."| data.id | integer | `812` | 본문 미디어 행 번호 |\n\n"
            ."- 상태: `201` 성공 · `422` 정책 밖 파일\n- 비회원 응답에는 소유 쿠키가 붙는다.\n<!-- @generated:end -->\n";

        $first = $scaffolder->mergeDocument($existing, $header, [$section], $keys);

        $this->assertStringContainsString('| data.id | integer | `812` | 본문 미디어 행 번호 |', $first, '사람 응답 필드 표가 표식으로 바뀌었다');
        $this->assertStringNotContainsString('실측 제외: unresolved-path-param — 응답 필드', $first);
        $this->assertStringContainsString('- 비회원 응답에는 소유 쿠키가 붙는다.', $first);
        $this->assertStringContainsString('(비회원 포함) · `throttle:60,1`', $first, '같은 사실의 사람 인증 줄이 자동 문구로 덮였다');

        $second = $scaffolder->mergeDocument($first, $header, [$section], $keys);
        $this->assertSame($first, $second, '두 번째 재생성은 그대로여야 한다');

        // 앞선 생성기가 이미 표식으로 바꿔 둔 문서도 표식 뒤 사람 서술을 지우지 않는다.
        $marked = str_replace(
            "| 필드 | 타입 | 실측 예시값 | 용도/설명 |\n| --- | --- | --- | --- |\n| data.id | integer | `812` | 본문 미디어 행 번호 |",
            '<!-- 실측 제외: unresolved-path-param — 응답 필드는 사람이 작성하세요. -->',
            $first
        );
        $this->assertStringContainsString('- 비회원 응답에는 소유 쿠키가 붙는다.', $scaffolder->mergeDocument($marked, $header, [$section], $keys), '표식 뒤 사람 서술이 지워졌다');

        // 응답 예시 구간 뒤에 `**에러 응답**` 없이 끝나는 옛 블록도 사람 예시를 지키지 않으면 표식으로 바뀐다.
        $withExample = str_replace(
            "\n- 상태: `201` 성공",
            "\n**응답 예시**\n\n```http\nHTTP/1.1 204 No Content\nSet-Cookie: g7_vid=3f2a...\n```\n\n- 상태: `201` 성공",
            $existing
        );
        $merged = $scaffolder->mergeDocument($withExample, $header, [$section], $keys);
        $this->assertStringContainsString("HTTP/1.1 204 No Content\nSet-Cookie: g7_vid=3f2a...", $merged, '사람 응답 예시가 표식으로 바뀌었다');
        $this->assertStringNotContainsString('응답 예시는 사람이 작성하세요', $merged);
        $this->assertSame($merged, $scaffolder->mergeDocument($merged, $header, [$section], $keys), '두 번째 재생성은 그대로여야 한다');
    }

    /**
     * 요청 파라미터를 표 대신 서술(「사용자용 조회와 같습니다 …」)로 적은 사람 구간, 형식까지 적은 타입(`string(uuid)`),
     * 원소 행(`items[].id`)으로만 적은 배열 — 재생성이 서술을 TODO 표로 덮고, 요청 예시에 파라미터를 채워 넣고,
     * `string(uuid)` 를 `uuid` 로 되돌리고, 사람이 적지 않은 부모 행(`items`)을 되붙이던 결함.
     *
     * @scenario stage=regeneration_merge
     *
     * @effects human_prose_preserved_on_regeneration
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function 서술로_적은_요청_파라미터와_사람이_다듬은_파라미터_행을_재생성이_되돌리지_않는다(): void
    {
        $scaffolder = new ApiDocScaffolder;
        $header = "# N\n";
        $route = static fn (string $method, string $uri, string $name): array => [
            'method' => $method, 'uri' => $uri, 'name' => $name,
            'controller' => 'C', 'controller_method' => 'x', 'permission' => null,
            'middleware' => ['api'], 'path_params' => [],
        ];
        $probe = ['status' => null, 'skipped_reason' => 'write-method'];
        $index = $scaffolder->endpointSection($route('GET', '/api/n', 'api.n.index'), ['request_class' => 'R', 'params' => [
            ['name' => 'user', 'type' => 'uuid', 'required' => false, 'allowed' => ''],
            ['name' => 'page', 'type' => 'integer', 'required' => false, 'allowed' => 'min 1'],
        ], 'hook_filters' => []], null, $probe);
        $destroy = $scaffolder->endpointSection($route('DELETE', '/api/n', 'api.n.destroy'), ['request_class' => 'R', 'params' => [
            ['name' => 'items', 'type' => 'array', 'required' => true, 'allowed' => 'min 1, max 100'],
        ], 'hook_filters' => []], null, $probe);
        $admin = $scaffolder->endpointSection($route('GET', '/api/admin/n', 'api.n.admin'), ['request_class' => 'R', 'params' => [
            ['name' => 'user', 'type' => 'uuid', 'required' => false, 'allowed' => ''],
            ['name' => 'page', 'type' => 'integer', 'required' => false, 'allowed' => 'min 1'],
        ], 'hook_filters' => []], null, $probe);
        $sections = [$index, $destroy, $admin];
        $keys = ['api.n.index', 'api.n.destroy', 'api.n.admin'];

        $first = $scaffolder->mergeDocument(null, $header, $sections, $keys);
        $existing = str_replace(
            [
                '| user | query | uuid | 아니오 | — | <!-- TODO: 용도 --> |',
                '| items | query | array | 예 | min 1, max 100 | 처리 대상 항목 배열 |',
            ],
            [
                '| user | query | string(uuid) | 아니오 | uuid 형식 | 작성자 필터 |',
                '| items[].id | body | integer | 예 | min 1 | 대상 ID |',
            ],
            $first
        );
        // 쿼리로 내는 생성 행(`page | query`)을 사람이 본문 행으로 고쳐 적은 경우.
        $existing = str_replace(
            ['| page | query | integer | 아니오 | min 1 | 조회할 페이지 번호 (1부터 시작) |'],
            ['| page | body | integer | 아니오 | min 1 | 페이지 (본문으로 받음) |'],
            $existing
        );
        // 관리자 블록은 파라미터 표 대신 서술로 적고, 요청 예시는 사람이 고른 쿼리만 둔다.
        $adminStart = strpos($existing, '<!-- @generated:start:api.n.admin -->');
        $adminBlock = substr($existing, $adminStart);
        $prose = '사용자용 조회와 같습니다 (`user` · `page`) — 같은 요청 클래스를 씁니다.';
        $adminBlock = preg_replace('/(\*\*요청 파라미터\*\*\n\n)\| 이름 \|.*?\n\n/s', '$1'.$prose."\n\n", $adminBlock, 1);
        $adminBlock = preg_replace('/GET \/api\/admin\/n\?[^ ]* HTTP\/1\.1/', 'GET /api/admin/n?page=1 HTTP/1.1', $adminBlock, 1);
        $existing = substr($existing, 0, $adminStart).$adminBlock;
        $this->assertStringContainsString($prose, $existing, '사전 조건');

        $regenerated = $scaffolder->mergeDocument($existing, $header, $sections, $keys);

        $this->assertStringContainsString('| user | query | string(uuid) | 아니오 | uuid 형식 | 작성자 필터 |', $regenerated, '`string(uuid)` 가 되돌아갔다');
        $this->assertStringNotContainsString('| items | query | array |', $regenerated, '사람이 원소 행으로 적은 배열의 부모 행이 되붙었다');
        $this->assertStringContainsString('| items[].id | body | integer | 예 | min 1 | 대상 ID |', $regenerated);
        $this->assertStringNotContainsString('| page | query |', substr($regenerated, 0, (int) strpos($regenerated, 'api.n.destroy')), '사람이 다른 위치로 적은 파라미터에 생성 행이 더 붙었다');
        $this->assertStringContainsString($prose, $regenerated, '서술로 적은 요청 파라미터가 TODO 표로 덮였다');
        $this->assertStringContainsString('GET /api/admin/n?page=1 HTTP/1.1', $regenerated, '사람이 고른 요청 예시 쿼리가 바뀌었다');
        $this->assertSame($regenerated, $scaffolder->mergeDocument($regenerated, $header, $sections, $keys), '두 번째 재생성은 그대로여야 한다');
    }

    /**
     * 이번 실행이 모르는 라우트(설치본에 아직 없는 번들 라우트)의 기존 블록은 원문 그대로 제자리에 남고, 다른 문서로
     * 옮겨 간 블록(이번 실행이 아는 키)은 빠진다 — 설치본과 번들의 판이 다른 개발 환경에서 재생성하면 신규 라우트 절이
     * 통째로 지워지던 결함(게시판 그룹 메인).
     *
     * @scenario stage=regeneration_merge
     *
     * @effects human_prose_preserved_on_regeneration
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function 이번_실행이_모르는_라우트의_블록은_재생성이_지우지_않는다(): void
    {
        $scaffolder = new ApiDocScaffolder;
        $header = "# G\n";
        $route = static fn (string $uri, string $name): array => [
            'method' => 'GET', 'uri' => $uri, 'name' => $name,
            'controller' => 'C', 'controller_method' => 'x', 'permission' => null,
            'middleware' => ['api'], 'path_params' => [],
        ];
        $request = ['request_class' => null, 'params' => [], 'hook_filters' => []];
        $probe = ['status' => null, 'skipped_reason' => 'write-method'];
        $a = $scaffolder->endpointSection($route('/api/g/a', 'api.g.a'), $request, null, $probe);
        $b = $scaffolder->endpointSection($route('/api/g/b', 'api.g.b'), $request, null, $probe);
        $c = $scaffolder->endpointSection($route('/api/g/c', 'api.g.c'), $request, null, $probe);

        $existing = str_replace(
            '**설명** <!-- TODO: 이 엔드포인트의 용도·주의사항·예시 시나리오를 작성하세요 -->',
            '**설명** 사람이 쓴 설명.',
            $scaffolder->mergeDocument(null, $header, [$a, $b, $c], ['api.g.a', 'api.g.b', 'api.g.c'])
        );

        // b 는 이번 실행이 모르는 라우트, c 는 다른 문서로 옮겨 간 라우트.
        $regenerated = $scaffolder->mergeDocument($existing, $header, [$a], ['api.g.a'], [], [], ['api.g.a', 'api.g.c']);

        $this->assertSame(1, $scaffolder->lastPreservedBlockCount());
        $this->assertStringContainsString('<!-- @generated:start:api.g.b -->', $regenerated, '모르는 라우트의 블록이 지워졌다');
        $this->assertStringNotContainsString('<!-- @generated:start:api.g.c -->', $regenerated, '옮겨 간 블록은 빠져야 한다');
        $bStart = strpos($existing, '### GET /api/g/b');
        $bEnd = strpos($existing, '### GET /api/g/c');
        $this->assertStringContainsString(substr($existing, $bStart, $bEnd - $bStart), $regenerated, '모르는 라우트의 블록이 원문 그대로가 아니다');
        $this->assertLessThan(strpos($regenerated, 'api.g.b -->'), strpos($regenerated, 'api.g.a -->'), '자리가 바뀌었다');
        $this->assertSame($regenerated, $scaffolder->mergeDocument($regenerated, $header, [$a], ['api.g.a'], [], [], ['api.g.a', 'api.g.c']), '두 번째 재생성은 그대로여야 한다');
    }

    /**
     * 사람이 두 열(`| 상태 | 조건 |`)로 적은 오류 표 — 재생성이 머리 줄만 세 열로 바꿔 표의 열 수가 깨지던 결함.
     * 두 열 표는 두 열로 두고, 새로 넣는 추론 행도 두 열로 맞춘다.
     *
     * @scenario stage=regeneration_merge
     *
     * @effects human_prose_preserved_on_regeneration
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function 두_열로_적은_오류_표는_재생성이_열_수를_깨지_않는다(): void
    {
        $scaffolder = new ApiDocScaffolder;
        $header = "# P\n";
        $keys = ['api.p.recent'];
        $route = static fn (array $mw): array => [
            'method' => 'GET', 'uri' => '/api/p/recent', 'name' => 'api.p.recent',
            'controller' => 'C', 'controller_method' => 'recent', 'permission' => null,
            'middleware' => $mw, 'path_params' => [],
        ];
        $request = ['request_class' => 'R', 'params' => [
            ['name' => 'limit', 'type' => 'integer', 'required' => false, 'allowed' => 'max 50'],
        ], 'hook_filters' => []];
        $probe = ['status' => null, 'skipped_reason' => 'write-method'];
        $section = $scaffolder->endpointSection($route(['api']), $request, null, $probe);

        $existing = (string) preg_replace(
            '/(\*\*에러 응답\*\*\n\n)\| 상태코드 \|.*?\n\n/s',
            "$1| 상태 | 조건 |\n| --- | --- |\n| 422 | `limit` 가 50 초과 |\n\n",
            $scaffolder->mergeDocument(null, $header, [$section], $keys),
            1
        );
        $this->assertStringContainsString('| 상태 | 조건 |', $existing, '사전 조건');

        $regenerated = $scaffolder->mergeDocument($existing, $header, [$section], $keys);
        $this->assertStringContainsString("| 상태 | 조건 |\n| --- | --- |\n| 422 | `limit` 가 50 초과 |", $regenerated, '두 열 표의 머리·구분선이 바뀌었다');
        $this->assertSame($regenerated, $scaffolder->mergeDocument($regenerated, $header, [$section], $keys), '두 번째 재생성은 그대로여야 한다');

        // 인증이 새로 걸리면 401 행을 두 열로 넣는다.
        $withAuth = $scaffolder->endpointSection($route(['api', 'auth:sanctum']), $request, null, $probe);
        $authed = $scaffolder->mergeDocument($existing, $header, [$withAuth], $keys);
        $this->assertMatchesRegularExpression('/^\| 401 \| [^|]+ \|$/m', $authed, '새로 넣은 행이 두 열이 아니다');
    }

    /**
     * 사람이 허용값 셀에 형식만 적고(`UUID 또는 temp_…`) 규칙의 상한을 적지 않았을 때 — 재생성이 셀을 `max 64` 로
     * 덮어 형식 설명을 지우던 결함. 사람 셀 뒤에 빠진 규칙을 덧붙이고, 같은 종류를 다른 수치로 적은 셀(사실 변경)은
     * 생성 셀로 바꾼다.
     *
     * @scenario stage=regeneration_merge
     *
     * @effects human_prose_preserved_on_regeneration
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function 허용값_셀에_빠진_규칙은_사람_서술_뒤에_덧붙인다(): void
    {
        $scaffolder = new ApiDocScaffolder;
        $header = "# A\n";
        $keys = ['api.a.upload'];
        $route = [
            'method' => 'POST', 'uri' => '/api/a', 'name' => 'api.a.upload',
            'controller' => 'C', 'controller_method' => 'upload', 'permission' => null,
            'middleware' => ['api'], 'path_params' => [],
        ];
        $section = $scaffolder->endpointSection($route, ['request_class' => 'R', 'params' => [
            ['name' => 'temp_key', 'type' => 'string', 'required' => false, 'allowed' => 'max 64'],
            ['name' => 'memo', 'type' => 'string', 'required' => false, 'allowed' => 'max 100'],
        ], 'hook_filters' => []], null, ['status' => null, 'skipped_reason' => 'write-method']);

        $existing = str_replace(
            ['| temp_key | body | string | 아니오 | max 64 |', '| memo | body | string | 아니오 | max 100 |'],
            ['| temp_key | body | string | 아니오 | UUID 또는 `temp_<숫자>` |', '| memo | body | string | 아니오 | 최대 255자 |'],
            $scaffolder->mergeDocument(null, $header, [$section], $keys)
        );

        $regenerated = $scaffolder->mergeDocument($existing, $header, [$section], $keys);

        $this->assertStringContainsString('| temp_key | body | string | 아니오 | UUID 또는 `temp_<숫자>` · max 64 |', $regenerated, '사람 형식 설명이 지워졌다');
        $this->assertStringContainsString('| memo | body | string | 아니오 | max 100 |', $regenerated, '같은 종류의 다른 수치는 사실 변경이다');
        $this->assertSame($regenerated, $scaffolder->mergeDocument($regenerated, $header, [$section], $keys), '두 번째 재생성은 그대로여야 한다');
    }

    /**
     * 손 형식 블록의 사람 메타 줄·표 — 합친 블록의 컨트롤러 줄(`@show · @update`)과 메서드별 권한 인증 줄, 훅을 더
     * 적거나 문장을 이어 쓴 확장 훅 안내 줄, 사용자 정의 미들웨어(`field_set.permission:read`)를 적은 인증 줄,
     * 사람이 다듬은 응답 타입(`string \| null`, `array\<integer\>`), 규칙 없는 본문을 자기 머리로 적은 요청 표를
     * 재생성이 생성 줄로 덮던 결함. 오류 구간 없이 상태를 서술로 적은 옛 블록에는 근거 사실이 이미 있던 추론 행만으로
     * 오류 구간을 덧붙이지 않는다.
     *
     * @scenario stage=regeneration_merge
     *
     * @effects human_prose_preserved_on_regeneration
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function 손_형식_블록의_사람_메타_줄과_표를_재생성이_덮지_않는다(): void
    {
        $scaffolder = new ApiDocScaffolder;
        $header = "# H\n";
        $route = static fn (string $method, string $uri, string $name, string $action, array $mw, ?string $permission): array => [
            'method' => $method, 'uri' => $uri, 'name' => $name,
            'controller' => 'App\\X\\SettingsController', 'controller_method' => $action, 'permission' => $permission,
            'middleware' => $mw, 'path_params' => [],
        ];
        $empty = ['request_class' => null, 'params' => [], 'hook_filters' => []];
        $probe = ['status' => null, 'skipped_reason' => 'write-method'];
        $schema = ['envelope' => ['data'], 'shape' => 'object', 'pagination' => false, 'fields' => [
            ['name' => 'icon', 'type' => 'string', 'sample' => 'fa-home'],
            ['name' => 'role_ids', 'type' => 'array', 'sample' => '[1,2]'],
        ]];

        $show = $scaffolder->endpointSection($route('GET', '/api/h', 'api.h.show', 'show', ['api', 'auth:sanctum'], 'admin,h.read'), ['request_class' => 'R', 'params' => [
            ['name' => 'page', 'type' => 'integer', 'required' => false, 'allowed' => 'min 1'],
        ], 'hook_filters' => ['h.list_rules']], $schema, ['status' => 200, 'skipped_reason' => null]);
        $update = $scaffolder->endpointSection($route('PUT', '/api/h', 'api.h.update', 'update', ['api', 'auth:sanctum'], 'admin,h.update'), $empty, null, $probe);
        $fields = $scaffolder->endpointSection($route('GET', '/api/h/fields', 'api.h.fields', 'fields', ['api', 'auth:sanctum', 'field_set.permission:read'], null), $empty, null, $probe);
        $report = $scaffolder->endpointSection($route('POST', '/api/h/report', 'api.h.report', 'report', ['api'], null), ['request_class' => 'R', 'params' => [], 'hook_filters' => ['h.report_rules']], null, $probe);
        $sections = [$show, $update, $fields, $report];
        $keys = ['api.h.show', 'api.h.update', 'api.h.fields', 'api.h.report'];

        $existing = $header."\n"
            ."### GET /api/h · PUT /api/h\n<!-- @generated:start:api.h.show -->\n"
            ."- **라우트명**: `api.h.show`\n- **컨트롤러**: `App\\X\\SettingsController@show · @update`\n"
            ."- **인증/권한**: 조회 `permission:admin,h.read` · 저장 `permission:admin,h.update`\n\n"
            ."**요청 파라미터**\n\n| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |\n| --- | --- | --- | --- | --- | --- |\n"
            ."| page | query | integer | 아니오 | min 1 | 페이지 |\n\n"
            ."> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`h.list_rules`, `h.allowed`). 값은 `ext[]` 로 받는다.\n\n"
            ."**응답 필드** (`data` 내부)\n\n_단건 응답: `data` 객체의 필드._\n\n| 필드 | 타입 | 실측 예시값 | 용도/설명 |\n| --- | --- | --- | --- |\n"
            ."| icon | string \\| null | `fa-home` | 아이콘 |\n| role_ids | array\\<integer\\> | `[1,7]` | 역할 ID |\n\n"
            ."조회와 저장이 같은 모양이다.\n<!-- @generated:end:api.h.show -->\n\n"
            ."### GET /api/h/fields\n<!-- @generated:start:api.h.fields -->\n"
            ."- **라우트명**: `api.h.fields`\n- **인증/권한**: `auth:sanctum`, `admin`, `field_set.permission:read`\n\n"
            ."필드 목록.\n<!-- @generated:end -->\n\n"
            ."### POST /api/h/report\n<!-- @generated:start:api.h.report -->\n"
            ."- **라우트명**: `api.h.report`\n- **인증/권한**: 공개 (인증 불필요)\n\n"
            ."**요청 파라미터**\n\n| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |\n| --- | --- | --- | --- | --- | --- |\n| {항목의 폼 경로} | body | 항목 유형에 따름 | 예 | 항목 설정에 따름 | 비어 있는 필수 항목의 값 |\n\n> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`h.report_rules`).\n\n**요청 예시**\n\n```http\nPOST /api/h/report HTTP/1.1\n```\n\n"
            ."응답은 언제나 204 입니다.\n<!-- @generated:end -->\n";

        // 규칙을 읽었지만(동적 규칙) 파라미터가 비어 「없음」이 나온 라우트 — 사람 표의 자리표시 이름이 사실을 말한다.
        $meta = ['api.h.report' => ['params_known' => true]];
        $regenerated = $scaffolder->mergeDocument($existing, $header, $sections, $keys, [], $meta, $keys);

        $this->assertStringContainsString('- **컨트롤러**: `App\\X\\SettingsController@show · @update`', $regenerated, '합친 블록의 컨트롤러 줄이 깎였다');
        $this->assertStringContainsString('- **인증/권한**: 조회 `permission:admin,h.read` · 저장 `permission:admin,h.update`', $regenerated, '합친 블록의 메서드별 권한 줄이 덮였다');
        $this->assertStringContainsString('(`h.list_rules`, `h.allowed`). 값은 `ext[]` 로 받는다.', $regenerated, '사람이 늘려 쓴 훅 안내 줄이 덮였다');
        $this->assertStringContainsString('| icon | string \\| null | `fa-home` | 아이콘 |', $regenerated, '사람이 다듬은 nullable 타입이 깎였다');
        $this->assertStringContainsString('| role_ids | array\\<integer\\> | `[1,7]` | 역할 ID |', $regenerated, '사람이 다듬은 원소 타입이 깎였다');
        $this->assertStringContainsString('- **인증/권한**: `auth:sanctum`, `admin`, `field_set.permission:read`', $regenerated, '사용자 정의 미들웨어 인증 줄이 덮였다');
        $this->assertStringContainsString('| {항목의 폼 경로} | body | 항목 유형에 따름 | 예 |', $regenerated, '사람이 쓴 요청 표가 「없음」으로 덮였다');
        $this->assertStringNotContainsString('_요청 파라미터 없음._', substr($regenerated, (int) strpos($regenerated, 'api.h.report -->')));
        $reportBlock = substr($regenerated, (int) strpos($regenerated, 'api.h.report -->'));
        $this->assertStringNotContainsString('**에러 응답**', $reportBlock, '오류 구간 없던 옛 블록에 추론 오류 구간이 덧붙었다');
        $this->assertSame($regenerated, $scaffolder->mergeDocument($regenerated, $header, $sections, $keys, [], $meta, $keys), '두 번째 재생성은 그대로여야 한다');
    }

    /**
     * 사람이 표 아래 인용 단락에 훅 안내를 이어 적은 블록에, 재생성이 같은 안내 줄을 따로 덧붙이던 결함.
     *
     * @scenario stage=regeneration_merge
     *
     * @effects human_prose_preserved_on_regeneration
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function 사람_인용에_든_훅_안내를_재생성이_겹쳐_내지_않는다(): void
    {
        $scaffolder = new ApiDocScaffolder;
        $header = "# H\n";
        $route = [
            'method' => 'POST', 'uri' => '/api/h', 'name' => 'api.h.store',
            'controller' => 'App\\X\\HController', 'controller_method' => 'store', 'permission' => null,
            'middleware' => ['api'], 'path_params' => [],
        ];
        $request = ['request_class' => 'R', 'params' => [
            ['name' => 'name', 'type' => 'string', 'required' => true, 'allowed' => 'max 10'],
        ], 'hook_filters' => ['h.store_rules']];
        $section = $scaffolder->endpointSection($route, $request, null, ['status' => null, 'skipped_reason' => 'write-method']);
        $existing = $scaffolder->mergeDocument(null, $header, [$section], ['api.h.store']);
        $existing = str_replace(
            "\n> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`h.store_rules`).\n",
            "\n> 이름은 회원 항목입니다.\n>\n> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`h.store_rules`).\n",
            $existing
        );

        $regenerated = $scaffolder->mergeDocument($existing, $header, [$section], ['api.h.store']);

        $this->assertSame(1, substr_count($regenerated, '확장이 파라미터를 추가할 수 있습니다'), '훅 안내가 겹쳐 나왔다');
        $this->assertStringContainsString("> 이름은 회원 항목입니다.\n>\n> 이 엔드포인트는", $regenerated);
        $this->assertSame($regenerated, $scaffolder->mergeDocument($regenerated, $header, [$section], ['api.h.store']));
    }

    /**
     * 사람이 생성 머리글과 다른 머리글로 쓴 요청 표(규칙 없는 컨트롤러의 쿼리 전달)와 그 요청 예시를 재생성이
     * 「없음」과 빈 예시로 덮던 결함, 위치 칸을 늘려 적은(`query 또는 body`) 블록에서 사람이 뺀 422 행을 되살리던 결함.
     *
     * @scenario stage=regeneration_merge
     *
     * @effects human_prose_preserved_on_regeneration
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function 다른_머리글의_사람_요청_표와_예시와_오류_교정을_재생성이_덮지_않는다(): void
    {
        $scaffolder = new ApiDocScaffolder;
        $header = "# H\n";
        $route = static fn (string $method, string $name, string $action): array => [
            'method' => $method, 'uri' => '/api/u', 'name' => $name,
            'controller' => 'App\\X\\UController', 'controller_method' => $action, 'permission' => null,
            'middleware' => ['api'], 'path_params' => [],
        ];
        $probe = ['status' => null, 'skipped_reason' => 'write-method'];
        $redirect = $scaffolder->endpointSection($route('GET', 'api.u.redirect', 'redirect'), ['request_class' => null, 'params' => [], 'hook_filters' => []], null, $probe);
        $store = $scaffolder->endpointSection($route('POST', 'api.u.store', 'store'), ['request_class' => 'R', 'params' => [
            ['name' => 'u', 'type' => 'string', 'required' => true, 'allowed' => '—'],
        ], 'hook_filters' => []], null, $probe);
        $sections = [$store, $redirect];
        $keys = ['api.u.store', 'api.u.redirect'];

        $existing = $header."\n"
            ."### POST /api/u\n<!-- @generated:start:api.u.store -->\n"
            ."- **라우트명**: `api.u.store`\n- **컨트롤러**: `App\\X\\UController@store`\n- **인증/권한**: 공개 (인증 불필요)\n\n"
            ."**요청 파라미터**\n\n| 이름 | 위치 | 타입 | 필수 | 규칙 | 설명 |\n| --- | --- | --- | --- | --- | --- |\n| u | query 또는 body | string | 예 | uuid | 회원 uuid |\n\n"
            ."**요청 예시**\n\n```http\nPOST /api/u?u=abc HTTP/1.1\n```\n\n"
            ."**에러 응답**\n\n| 상태 | 언제 | 본문 |\n| --- | --- | --- |\n| 403 | 서명 불일치, 입력 형식 오류 — 모두 같은 본문 | `{}` |\n\n<!-- @generated:end -->\n\n"
            ."### GET /api/u\n<!-- @generated:start:api.u.redirect -->\n"
            ."- **라우트명**: `api.u.redirect`\n- **컨트롤러**: `App\\X\\UController@redirect`\n- **인증/권한**: 공개 (인증 불필요)\n\n"
            ."**요청 파라미터**\n\n| 이름 | 위치 | 타입 | 필수 | 규칙 | 설명 |\n| --- | --- | --- | --- | --- | --- |\n| u | query | string | 아니오 | — | 그대로 확인 화면에 넘긴다 |\n\n"
            ."**요청 예시**\n\n```http\nGET /api/u?u=abc HTTP/1.1\n```\n\n"
            ."**응답 예시**\n\n```http\nHTTP/1.1 302 Found\n```\n<!-- @generated:end -->\n";
        $meta = ['api.u.redirect' => ['params_known' => true], 'api.u.store' => ['params_known' => true]];

        $regenerated = $scaffolder->mergeDocument($existing, $header, $sections, $keys, [], $meta, $keys);
        $redirectBlock = substr($regenerated, (int) strpos($regenerated, 'api.u.redirect -->'));
        $storeBlock = substr($regenerated, 0, (int) strpos($regenerated, 'api.u.redirect -->'));

        $this->assertStringContainsString('| u | query | string | 아니오 | — | 그대로 확인 화면에 넘긴다 |', $redirectBlock, '다른 머리글의 사람 표가 「없음」으로 덮였다');
        $this->assertStringContainsString('GET /api/u?u=abc HTTP/1.1', $redirectBlock, '사람 요청 예시의 쿼리가 깎였다');
        $this->assertStringNotContainsString('| 422 |', $storeBlock, '사람이 403 으로 고친 입력 오류에 422 행이 되살아났다');
        $this->assertSame($regenerated, $scaffolder->mergeDocument($regenerated, $header, $sections, $keys, [], $meta, $keys), '두 번째 재생성은 그대로여야 한다');
    }

    /**
     * 제목과 시작 표식 사이에 사람 인용을 둔 절을 재생성이 앞 절의 꼬리로 읽어, 같은 블록을 새 절로 한 번 더 쓰던 결함.
     *
     * @scenario stage=regeneration_merge
     *
     * @effects human_prose_preserved_on_regeneration
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function 제목과_블록_사이_사람_인용이_있는_절을_재생성이_두_번_쓰지_않는다(): void
    {
        $scaffolder = new ApiDocScaffolder;
        $header = "# H\n";
        $route = static fn (string $uri, string $name): array => [
            'method' => 'GET', 'uri' => $uri, 'name' => $name,
            'controller' => 'App\\X\\CController', 'controller_method' => 'show', 'permission' => null,
            'middleware' => ['api'], 'path_params' => [],
        ];
        $empty = ['request_class' => null, 'params' => [], 'hook_filters' => []];
        $probe = ['status' => null, 'skipped_reason' => 'write-method'];
        $sections = [
            $scaffolder->endpointSection($route('/api/a', 'api.a'), $empty, null, $probe),
            $scaffolder->endpointSection($route('/api/b', 'api.b'), $empty, null, $probe),
        ];
        $keys = ['api.a', 'api.b'];
        $first = $scaffolder->mergeDocument(null, $header, $sections, $keys);
        $existing = str_replace(
            "### GET /api/b\n<!-- @generated:start:api.b -->",
            "### GET /api/b\n\n> 응답은 설정 파일 전체입니다.\n\n<!-- @generated:start:api.b -->",
            $first
        );

        $regenerated = $scaffolder->mergeDocument($existing, $header, $sections, $keys, [], [], $keys);

        $this->assertSame(1, substr_count($regenerated, '<!-- @generated:start:api.b -->'), '같은 블록이 두 번 쓰였다');
        $this->assertSame(1, substr_count($regenerated, '### GET /api/b'));
        $this->assertStringContainsString("### GET /api/b\n\n> 응답은 설정 파일 전체입니다.\n\n<!-- @generated:start:api.b -->", $regenerated, '제목 아래 사람 인용이 제자리에 남아야 한다');
        $this->assertSame($regenerated, $scaffolder->mergeDocument($regenerated, $header, $sections, $keys, [], [], $keys));
    }
}

/**
 * 경로 값을 본문 키로 옮기는 FormRequest 픽스처.
 */
class ApiDocRouteMergeFixtureRequest extends FormRequest
{
    /**
     * 경로 값을 검증 대상 키로 옮깁니다.
     *
     * @return void 반환값 없음
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'coupon_id' => $this->route('couponId'),
            'owner_id' => (int) $this->route('ownerId'),
        ]);
    }

    /**
     * 검증 규칙.
     *
     * @return array<string, mixed> 규칙
     */
    public function rules(): array
    {
        return [
            'coupon_id' => ['required', 'integer'],
            'owner_id' => ['required', 'integer'],
            'memo' => ['nullable', 'string', 'max:100'],
        ];
    }
}

/**
 * 픽스처 컨트롤러.
 */
class ApiDocRouteMergeFixtureController
{
    /**
     * 픽스처 액션.
     *
     * @param  ApiDocRouteMergeFixtureRequest  $request  요청
     * @param  int  $couponId  쿠폰 ID
     * @return void 반환값 없음
     */
    public function download(ApiDocRouteMergeFixtureRequest $request, int $couponId): void {}

    /**
     * 픽스처 액션 (부분 갱신 설정).
     *
     * @param  ApiDocSometimesFixtureRequest  $request  요청
     * @return void 반환값 없음
     */
    public function settings(ApiDocSometimesFixtureRequest $request): void {}
}

/**
 * 부분 갱신(`sometimes`) 규칙 픽스처.
 */
class ApiDocSometimesFixtureRequest extends FormRequest
{
    /**
     * 검증 규칙.
     *
     * @return array<string, mixed> 규칙
     */
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:50',
            'order_settings.days' => 'sometimes|required|integer|min:1|max:90',
            'order_settings.mode' => ['sometimes', 'required', 'string', 'in:a,b'],
        ];
    }
}
