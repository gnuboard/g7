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
}
