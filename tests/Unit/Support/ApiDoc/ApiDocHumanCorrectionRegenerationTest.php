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
