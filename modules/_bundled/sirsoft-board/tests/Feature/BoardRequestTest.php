<?php

namespace Modules\Sirsoft\Board\Tests\Feature;

// 테스트 베이스 클래스 수동 require (autoload 전에 로드 필요)
require_once __DIR__.'/../ModuleTestCase.php';

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Validator;
use Modules\Sirsoft\Board\Http\Requests\Admin\StoreBoardSettingsRequest;
use Modules\Sirsoft\Board\Http\Requests\CopyBoardRequest;
use Modules\Sirsoft\Board\Http\Requests\StoreBoardRequest;
use Modules\Sirsoft\Board\Http\Requests\UpdateBoardRequest;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardType;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 게시판 FormRequest 검증 통합 테스트
 *
 * - StoreBoardRequest: 게시판 생성 검증
 * - UpdateBoardRequest: 게시판 수정 검증
 * - CopyBoardRequest: 게시판 복사 검증
 * - authorize() 메서드: 모든 Request가 true 반환하는지 확인
 */
class BoardRequestTest extends ModuleTestCase
{
    /**
     * BoardTypeValidationRule이 DB에서 타입 목록을 조회하므로
     * 테스트 전 기본 타입을 생성합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        BoardType::firstOrCreate(
            ['slug' => 'basic'],
            ['name' => ['ko' => '기본형', 'en' => 'Basic'], 'is_active' => true]
        );
    }

    // ==========================================
    // authorize() 테스트
    // ==========================================

    /**
     * FormRequest authorize() 메서드가 항상 true를 반환하는지 확인
     *
     * 실제 권한 체크는 라우트 미들웨어에서 수행됩니다.
     *
     * @return void 반환값 없음
     *
     * @scenario request=authorize
     *
     * @effects form_request_authorize_delegates_to_middleware
     */
    public function test_form_requests_authorize_always_returns_true(): void
    {
        $storeRequest = new StoreBoardRequest;
        $updateRequest = new UpdateBoardRequest;
        $copyRequest = new CopyBoardRequest;

        $this->assertTrue($storeRequest->authorize());
        $this->assertTrue($updateRequest->authorize());
        $this->assertTrue($copyRequest->authorize());
    }

    // ==========================================
    // StoreBoardRequest 테스트
    // ==========================================

    /**
     * 정상적인 게시판 생성 데이터
     *
     * @return array 정상 게시판 생성 입력
     */
    private function getValidStoreBoardData(): array
    {
        $adminUser = $this->createAdminUser();

        return [
            'name' => ['ko' => '공지사항', 'en' => 'Notice'],
            'slug' => 'test-notice-'.uniqid(),
            'type' => 'basic',
            'per_page' => 20,
            'per_page_mobile' => 10,
            'order_by' => 'created_at',
            'order_direction' => 'DESC',
            'categories' => ['일반', '중요'],
            'show_view_count' => true,
            'secret_mode' => 'disabled',
            'use_comment' => true,
            'use_reply' => false,
            'use_report' => false,
            // rules() 를 직접 검증하므로 prepareForValidation() 의 기본값 병합을 거치지 않는다 — 필수 필드를 명시한다
            'use_reaction' => false,
            'reply_delete_policy' => 'cascade',
            'comment_order' => 'ASC',
            'use_file_upload' => false,
            'max_file_size' => null,
            'max_file_count' => null,
            'allowed_extensions' => null,
            'board_manager_ids' => [$adminUser->uuid],
            'permissions' => [
                'list' => ['roles' => ['admin']],
                'read' => ['roles' => ['admin']],
                'write' => ['roles' => ['admin']],
                'comment' => ['roles' => ['admin']],
                'download' => ['roles' => ['admin']],
            ],
            'notify_admin_on_post' => true,
            'notify_author' => false,
            'blocked_keywords' => ['욕설', '광고', '스팸'],
        ];
    }

    /**
     * 정상적인 데이터로 검증 통과
     *
     * @return void 반환값 없음
     *
     * @scenario request=store_board
     *
     * @effects store_board_request_rules_enforced
     */
    public function test_store_request_valid_data_passes_validation(): void
    {
        $request = new StoreBoardRequest;
        $validator = Validator::make($this->getValidStoreBoardData(), $request->rules());

        $this->assertTrue($validator->passes(), json_encode($validator->errors()->toArray(), JSON_UNESCAPED_UNICODE));
    }

    /**
     * 필수 필드 누락 시 검증 실패
     *
     * @return void 반환값 없음
     *
     * @scenario request=store_board
     *
     * @effects store_board_request_rules_enforced
     */
    public function test_store_request_required_fields_fail_when_missing(): void
    {
        $request = new StoreBoardRequest;

        // name 필드 제거
        $data = $this->getValidStoreBoardData();
        unset($data['name']);
        $validator = Validator::make($data, $request->rules());
        $this->assertFalse($validator->passes());
        $this->assertArrayHasKey('name', $validator->errors()->toArray());

        // slug 필드 제거
        $data = $this->getValidStoreBoardData();
        unset($data['slug']);
        $validator = Validator::make($data, $request->rules());
        $this->assertFalse($validator->passes());
        $this->assertArrayHasKey('slug', $validator->errors()->toArray());
    }

    /**
     * slug 형식 검증 테스트 (regex만 독립 검증)
     *
     * SlugUniqueRule은 DB에 존재하는 slug를 거부하므로,
     * 형식 검증은 slug 규칙에서 regex 부분만 추출하여 독립 검증합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario request=store_board
     *
     * @effects store_board_request_rules_enforced
     */
    public function test_store_request_slug_format_validation(): void
    {
        // slug 규칙에서 regex만 추출 (SlugUniqueRule 제외)
        $slugOnlyRules = ['required', 'string', 'max:50', 'regex:/^[a-z][a-z0-9-]*$/'];

        // 유효한 slug 형식
        $validSlugs = ['notice', 'qna', 'free-board', 'product-review'];
        foreach ($validSlugs as $slug) {
            $validator = Validator::make(['slug' => $slug], ['slug' => $slugOnlyRules]);
            $this->assertTrue($validator->passes(), "Slug '{$slug}' should pass validation");
        }

        // 유효하지 않은 slug 형식
        $invalidSlugs = ['123notice', 'Notice', 'notice_board', 'notice@board'];
        foreach ($invalidSlugs as $slug) {
            $validator = Validator::make(['slug' => $slug], ['slug' => $slugOnlyRules]);
            $this->assertFalse($validator->passes(), "Slug '{$slug}' should fail validation");
        }
    }

    /**
     * slug 중복 검증 테스트
     *
     * @return void 반환값 없음
     *
     * @scenario request=store_board
     *
     * @effects store_board_request_rules_enforced
     */
    public function test_store_request_slug_unique_validation(): void
    {
        // 기존 게시판 생성 (이전 실행 잔류 데이터 방지)
        Board::updateOrCreate(['slug' => 'existing-board'], [
            'name' => '기존 게시판',
            'type' => 'basic',
            'per_page' => 20,
            'per_page_mobile' => 10,
            'order_by' => 'created_at',
            'order_direction' => 'DESC',
            'secret_mode' => 'disabled',
            'use_comment' => true,
            'use_reply' => false,
            'use_file_upload' => false,
            'permissions' => [],
            'notify_admin_on_post' => false,
            'notify_author_on_comment' => false,
        ]);

        $request = new StoreBoardRequest;

        // 중복된 slug로 검증
        $data = $this->getValidStoreBoardData();
        $data['slug'] = 'existing-board';
        $validator = Validator::make($data, $request->rules());
        $this->assertFalse($validator->passes());
        $this->assertArrayHasKey('slug', $validator->errors()->toArray());

        // 다른 slug로 검증 (통과해야 함)
        $data['slug'] = 'new-board';
        $validator = Validator::make($data, $request->rules());
        $this->assertTrue($validator->passes());
    }

    /**
     * per_page 범위 검증 테스트
     *
     * @return void 반환값 없음
     *
     * @scenario request=store_board
     *
     * @effects store_board_request_rules_enforced
     */
    public function test_store_request_per_page_range_validation(): void
    {
        $request = new StoreBoardRequest;

        // 유효한 범위
        $data = $this->getValidStoreBoardData();
        $data['per_page'] = 5;
        $validator = Validator::make($data, $request->rules());
        $this->assertTrue($validator->passes());

        $data['per_page'] = 100;
        $validator = Validator::make($data, $request->rules());
        $this->assertTrue($validator->passes());

        // 범위 미만/초과
        $data['per_page'] = 4;
        $validator = Validator::make($data, $request->rules());
        $this->assertFalse($validator->passes());

        $data['per_page'] = 101;
        $validator = Validator::make($data, $request->rules());
        $this->assertFalse($validator->passes());
    }

    /**
     * 게시판 생성 요청도 수정 요청과 같은 설정 필드 표시명을 쓴다.
     *
     * 생성 화면에서 신규 표시 기간에 -1 을 넣으면 「new display hours 필드는 최소 0 이상이어야 합니다.」처럼
     * 영문 필드 키가 그대로 보였다(수정 화면은 「신규 표시 시간 필드는…」). 표시명 매핑이 수정 요청에만 있었다.
     *
     * @return void 반환값 없음
     *
     * @scenario request=store_board
     *
     * @effects store_board_attribute_names_match_update
     */
    public function test_store_request_uses_same_setting_attribute_names_as_update(): void
    {
        app()->setLocale('ko');

        $storeAttributes = (new StoreBoardRequest)->attributes();
        $updateAttributes = $this->makeUpdateRequest()->attributes();

        foreach (['new_display_hours', 'per_page', 'max_file_size', 'max_file_count', 'allowed_extensions'] as $field) {
            $this->assertArrayHasKey($field, $storeAttributes, "생성 요청에 {$field} 표시명이 없다");
            $this->assertSame($updateAttributes[$field] ?? null, $storeAttributes[$field], "{$field} 표시명이 수정 요청과 다르다");
        }

        $data = $this->getValidStoreBoardData();
        $data['new_display_hours'] = -1;
        $request = new StoreBoardRequest;
        $validator = Validator::make($data, $request->rules(), $request->messages(), $request->attributes());

        $this->assertTrue($validator->fails());
        $this->assertStringNotContainsString('new display hours', $validator->errors()->first('new_display_hours'));
        $this->assertStringContainsString('신규 표시 시간', $validator->errors()->first('new_display_hours'));
    }

    /**
     * 게시판 이름(다국어) 필수 문구가 칸 이름을 「name」 이 아니라 화면 이름으로 부른다.
     *
     * 2026-10-07 실측(후속): 코어 다국어 필수 문구가 칸 이름(:attribute)을 싣도록
     * 바뀐 뒤, 게시판 생성 화면에서 이름을 비우면 「name의 한국어(ko) 값은 필수입니다.」 로 필드 키가
     * 그대로 보였다 — 생성·수정 요청의 표시명 매핑에 name·description 이 없었다.
     *
     * @scenario request=store_board
     *
     * @effects board_name_attribute_named_in_locale_message
     *
     * @return void 반환값 없음
     */
    public function test_board_name_locale_required_message_uses_display_name(): void
    {
        foreach (['ko' => ['게시판 이름', '한국어(ko)'], 'en' => ['Board Name', '한국어 (ko)']] as $locale => [$label, $language]) {
            app()->setLocale($locale);

            $data = $this->getValidStoreBoardData();
            $data['name'] = ['ko' => '', 'en' => ''];

            $store = new StoreBoardRequest;
            $storeMessage = Validator::make($data, $store->rules(), $store->messages(), $store->attributes())->errors()->first('name');
            $this->assertStringNotContainsString('name', $storeMessage, "[{$locale}] 생성 요청 문구에 필드 키가 보인다: {$storeMessage}");
            $this->assertStringContainsString($label, $storeMessage, "[{$locale}] 생성 요청 문구: {$storeMessage}");
            $this->assertStringContainsString($language, $storeMessage, "[{$locale}] 생성 요청 문구: {$storeMessage}");

            $update = $this->makeUpdateRequest();
            $this->assertSame($label, $update->attributes()['name'] ?? null, "[{$locale}] 수정 요청에 name 표시명이 없다");
            $this->assertSame($store->attributes()['description'] ?? null, $update->attributes()['description'] ?? null);
        }
    }

    /**
     * max_reply_depth 범위 검증 테스트 (rules만 독립 검증)
     *
     * @return void 반환값 없음
     *
     * @scenario request=store_board
     *
     * @effects store_board_request_rules_enforced
     */
    public function test_store_request_max_reply_depth_range_validation(): void
    {
        $request = new StoreBoardRequest;
        $rules = $request->rules();
        $depthRules = $rules['max_reply_depth'] ?? [];
        $limits = config('sirsoft-board.limits', []);
        $min = $limits['max_reply_depth_min'] ?? 1;
        $max = $limits['max_reply_depth_max'] ?? 10;

        // 유효한 범위
        $validator = Validator::make(['max_reply_depth' => $min], ['max_reply_depth' => $depthRules]);
        $this->assertTrue($validator->passes(), "max_reply_depth={$min} should pass");

        $validator = Validator::make(['max_reply_depth' => $max], ['max_reply_depth' => $depthRules]);
        $this->assertTrue($validator->passes(), "max_reply_depth={$max} should pass");

        // 범위 초과
        $validator = Validator::make(['max_reply_depth' => $max + 1], ['max_reply_depth' => $depthRules]);
        $this->assertFalse($validator->passes(), 'max_reply_depth above max should fail');
    }

    /**
     * 비밀 답변 열람 범위(secret_reply_visibility)는 세 값만 받는다 — 생성·수정·환경설정 기본값
     *
     * @return void 반환값 없음
     *
     * @scenario request=store_board
     *
     * @effects store_board_request_rules_enforced
     */
    public function test_secret_reply_visibility_accepts_only_three_values(): void
    {
        $cases = [
            'secret_reply_visibility' => (new StoreBoardRequest)->rules()['secret_reply_visibility'] ?? null,
            'update' => (new UpdateBoardRequest)->rules()['secret_reply_visibility'] ?? null,
            'basic_defaults.secret_reply_visibility' => (new StoreBoardSettingsRequest)->rules()['basic_defaults.secret_reply_visibility'] ?? null,
        ];

        foreach ($cases as $label => $rules) {
            $this->assertNotNull($rules, "{$label} 규칙이 있어야 한다");
            foreach (['thread_path', 'descendants_only', 'per_post'] as $value) {
                $this->assertTrue(Validator::make(['v' => $value], ['v' => $rules])->passes(), "{$label}={$value} 통과");
            }
            $this->assertFalse(Validator::make(['v' => 'everyone'], ['v' => $rules])->passes(), "{$label}=everyone 거부");
        }
    }

    /**
     * max_comment_depth 범위 검증 테스트 (rules만 독립 검증)
     *
     * @return void 반환값 없음
     *
     * @scenario request=store_board
     *
     * @effects store_board_request_rules_enforced
     */
    public function test_store_request_max_comment_depth_range_validation(): void
    {
        $request = new StoreBoardRequest;
        $rules = $request->rules();
        $depthRules = $rules['max_comment_depth'] ?? [];
        $limits = config('sirsoft-board.limits', []);
        $min = $limits['max_comment_depth_min'] ?? 0;
        $max = $limits['max_comment_depth_max'] ?? 10;

        // 유효한 범위
        $validator = Validator::make(['max_comment_depth' => $min], ['max_comment_depth' => $depthRules]);
        $this->assertTrue($validator->passes(), "max_comment_depth={$min} should pass");

        $validator = Validator::make(['max_comment_depth' => $max], ['max_comment_depth' => $depthRules]);
        $this->assertTrue($validator->passes(), "max_comment_depth={$max} should pass");

        // 범위 미만
        $validator = Validator::make(['max_comment_depth' => $min - 1], ['max_comment_depth' => $depthRules]);
        $this->assertFalse($validator->passes(), 'max_comment_depth below min should fail');

        // 범위 초과
        $validator = Validator::make(['max_comment_depth' => $max + 1], ['max_comment_depth' => $depthRules]);
        $this->assertFalse($validator->passes(), 'max_comment_depth above max should fail');
    }

    // ==========================================
    // UpdateBoardRequest 테스트
    // ==========================================

    /**
     * Mock Board 객체 생성
     *
     * @param  bool  $useFileUpload  첨부 사용 여부
     * @return object 게시판 대역 객체
     */
    private function getMockBoard(bool $useFileUpload = true): object
    {
        return (object) [
            'slug' => 'notice',
            'categories' => ['일반', '중요'],
            // prepareForValidation() 이 exclude_if 판정 기준으로 주입하는 저장값
            'use_file_upload' => $useFileUpload,
        ];
    }

    /**
     * UpdateBoardRequest 인스턴스 생성 (route 파라미터 포함)
     *
     * @param  bool  $boardUseFileUpload  기존 게시판에 저장된 첨부 사용 여부
     * @return UpdateBoardRequest 라우트가 연결된 수정 요청
     */
    private function makeUpdateRequest(bool $boardUseFileUpload = true): UpdateBoardRequest
    {
        $request = new UpdateBoardRequest;

        $request->setRouteResolver(function () use ($boardUseFileUpload) {
            $route = \Mockery::mock(Route::class);
            $route->shouldReceive('parameter')
                ->with('board', null)
                ->andReturn($this->getMockBoard($boardUseFileUpload));

            return $route;
        });

        return $request;
    }

    /**
     * prepareForValidation() 을 거친 검증 입력을 만듭니다.
     *
     * `Validator::make($data, $request->rules())` 만으로는 전처리가 실행되지 않아
     * 조건 필드 주입(기존 게시판 값)을 검증할 수 없다.
     *
     * @param  UpdateBoardRequest  $request  대상 요청
     * @param  array<string, mixed>  $data  전송 페이로드
     * @return array<string, mixed> 전처리를 마친 입력
     */
    private function prepareUpdateInput(UpdateBoardRequest $request, array $data): array
    {
        $request->merge($data);

        $prepare = new \ReflectionMethod($request, 'prepareForValidation');
        $prepare->setAccessible(true);
        $prepare->invoke($request);

        return $request->all();
    }

    /**
     * 정상적인 수정 데이터
     *
     * @return array 정상 게시판 수정 입력
     */
    private function getValidUpdateData(): array
    {
        return [
            'name' => ['ko' => '수정된 공지사항', 'en' => 'Updated Notice'],
            'type' => 'basic',
            'per_page' => 15,
            'categories' => ['일반', '긴급'],
        ];
    }

    /**
     * 정상적인 데이터로 검증 통과
     *
     * @return void 반환값 없음
     *
     * @scenario request=update_board
     *
     * @effects update_board_request_rules_enforced
     */
    public function test_update_request_valid_data_passes_validation(): void
    {
        $request = $this->makeUpdateRequest();
        $validator = Validator::make($this->getValidUpdateData(), $request->rules());

        $this->assertTrue($validator->passes());
    }

    /**
     * 부분 업데이트 - 일부 필드만 전송해도 검증 통과
     *
     * @return void 반환값 없음
     *
     * @scenario request=update_board
     *
     * @effects update_board_request_rules_enforced
     */
    public function test_update_request_partial_update_with_sometimes_rule(): void
    {
        $request = $this->makeUpdateRequest();

        // name만 보내도 검증 통과
        $validator = Validator::make(['name' => ['ko' => '새 이름만 변경']], $request->rules());
        $this->assertTrue($validator->passes());

        // per_page만 보내도 검증 통과
        $validator = Validator::make(['per_page' => 30], $request->rules());
        $this->assertTrue($validator->passes());
    }

    /**
     * slug 필드는 수정 불가 (rules에 정의되지 않음)
     *
     * @return void 반환값 없음
     *
     * @scenario request=update_board
     *
     * @effects update_board_request_rules_enforced
     */
    public function test_update_request_slug_field_is_not_in_rules(): void
    {
        $request = $this->makeUpdateRequest();
        $rules = $request->rules();

        $this->assertArrayNotHasKey('slug', $rules);
    }

    /**
     * name 필드 검증 테스트
     *
     * @return void 반환값 없음
     *
     * @scenario request=update_board
     *
     * @effects update_board_request_rules_enforced
     */
    public function test_update_request_name_validation(): void
    {
        $request = $this->makeUpdateRequest();

        // 유효한 name (다국어 배열)
        $validator = Validator::make(['name' => ['ko' => '새 게시판']], $request->rules());
        $this->assertTrue($validator->passes());

        // name이 빈 배열이면 실패
        $validator = Validator::make(['name' => []], $request->rules());
        $this->assertFalse($validator->passes());

        // 100자 초과하면 실패
        $validator = Validator::make(['name' => ['ko' => str_repeat('가', 101)]], $request->rules());
        $this->assertFalse($validator->passes());
    }

    /**
     * UpdateBoardRequest - max_reply_depth 부분 업데이트 검증 테스트
     *
     * @return void 반환값 없음
     *
     * @scenario request=update_board
     *
     * @effects update_board_request_rules_enforced
     */
    public function test_update_request_max_reply_depth_validation(): void
    {
        $request = $this->makeUpdateRequest();
        $limits = config('sirsoft-board.limits', []);
        $max = $limits['max_reply_depth_max'] ?? 10;

        // 유효한 값
        $validator = Validator::make(['max_reply_depth' => 3], $request->rules());
        $this->assertTrue($validator->passes());

        // 범위 초과
        $validator = Validator::make(['max_reply_depth' => $max + 1], $request->rules());
        $this->assertFalse($validator->passes());
    }

    /**
     * UpdateBoardRequest - max_comment_depth 부분 업데이트 검증 테스트
     *
     * @return void 반환값 없음
     *
     * @scenario request=update_board
     *
     * @effects update_board_request_rules_enforced
     */
    public function test_update_request_max_comment_depth_validation(): void
    {
        $request = $this->makeUpdateRequest();
        $limits = config('sirsoft-board.limits', []);
        $max = $limits['max_comment_depth_max'] ?? 10;

        // 유효한 값
        $validator = Validator::make(['max_comment_depth' => 5], $request->rules());
        $this->assertTrue($validator->passes());

        // 범위 초과
        $validator = Validator::make(['max_comment_depth' => $max + 1], $request->rules());
        $this->assertFalse($validator->passes());
    }

    /**
     * StoreBoardRequest - max_comment_length 상한 10000 검증 (회귀)
     *
     * 환경설정에서 max_comment_length를 1001~10000으로 저장할 수 있으므로
     * 게시판 생성 Request도 동일 상한(10000)을 허용해야 함.
     * config('sirsoft-board.limits.max_comment_length_max') 가 10000 이어야 함.
     *
     * @return void 반환값 없음
     *
     * @scenario request=store_board
     *
     * @effects store_board_request_rules_enforced
     */
    public function test_store_request_max_comment_length_allows_up_to_10000(): void
    {
        $adminUser = $this->createAdminUser();
        $base = array_merge($this->getValidStoreBoardData(), [
            'board_manager_ids' => [$adminUser->uuid],
        ]);

        // 고정값 10000은 통과해야 함 (config 상한이 10000 이상이어야만 성립)
        $request = new StoreBoardRequest;
        $validator = Validator::make(array_merge($base, ['max_comment_length' => 10000]), $request->rules());
        $this->assertTrue($validator->passes(), 'max_comment_length=10000 should pass (config max_comment_length_max must be 10000)');

        // 10001은 실패해야 함
        $validator = Validator::make(array_merge($base, ['max_comment_length' => 10001]), $request->rules());
        $this->assertFalse($validator->passes(), 'max_comment_length=10001 should fail');
    }

    /**
     * UpdateBoardRequest - max_comment_length 상한 10000 검증 (회귀)
     *
     * @return void 반환값 없음
     *
     * @scenario request=update_board
     *
     * @effects update_board_request_rules_enforced
     */
    public function test_update_request_max_comment_length_allows_up_to_10000(): void
    {
        $request = $this->makeUpdateRequest();

        // 고정값 10000은 통과해야 함 (config 상한이 10000 이상이어야만 성립)
        $validator = Validator::make(['max_comment_length' => 10000], $request->rules());
        $this->assertTrue($validator->passes(), 'max_comment_length=10000 should pass (config max_comment_length_max must be 10000)');

        // 10001은 실패해야 함
        $validator = Validator::make(['max_comment_length' => 10001], $request->rules());
        $this->assertFalse($validator->passes(), 'max_comment_length=10001 should fail');
    }

    /**
     * StoreBoardRequest - max_title_length 상한 1000 검증 (회귀)
     *
     * 환경설정에서 max_title_length를 201~1000으로 저장할 수 있으므로
     * 게시판 생성 Request도 동일 상한(1000)을 허용해야 함.
     *
     * @return void 반환값 없음
     *
     * @scenario request=store_board
     *
     * @effects store_board_request_rules_enforced
     */
    public function test_store_request_max_title_length_allows_up_to_1000(): void
    {
        $adminUser = $this->createAdminUser();
        $base = array_merge($this->getValidStoreBoardData(), [
            'board_manager_ids' => [$adminUser->uuid],
        ]);

        $request = new StoreBoardRequest;
        $validator = Validator::make(array_merge($base, ['max_title_length' => 1000]), $request->rules());
        $this->assertTrue($validator->passes(), 'max_title_length=1000 should pass (config max_title_length_max must be 1000)');

        $validator = Validator::make(array_merge($base, ['max_title_length' => 1001]), $request->rules());
        $this->assertFalse($validator->passes(), 'max_title_length=1001 should fail');
    }

    /**
     * UpdateBoardRequest - max_title_length 상한 1000 검증 (회귀)
     *
     * @return void 반환값 없음
     *
     * @scenario request=update_board
     *
     * @effects update_board_request_rules_enforced
     */
    public function test_update_request_max_title_length_allows_up_to_1000(): void
    {
        $request = $this->makeUpdateRequest();

        $validator = Validator::make(['max_title_length' => 1000], $request->rules());
        $this->assertTrue($validator->passes(), 'max_title_length=1000 should pass (config max_title_length_max must be 1000)');

        $validator = Validator::make(['max_title_length' => 1001], $request->rules());
        $this->assertFalse($validator->passes(), 'max_title_length=1001 should fail');
    }

    /**
     * StoreBoardRequest - max_content_length 상한 100000 검증 (회귀)
     *
     * 환경설정에서 max_content_length를 50001~100000으로 저장할 수 있으므로
     * 게시판 생성 Request도 동일 상한(100000)을 허용해야 함.
     *
     * @return void 반환값 없음
     *
     * @scenario request=store_board
     *
     * @effects store_board_request_rules_enforced
     */
    public function test_store_request_max_content_length_allows_up_to_100000(): void
    {
        $adminUser = $this->createAdminUser();
        $base = array_merge($this->getValidStoreBoardData(), [
            'board_manager_ids' => [$adminUser->uuid],
        ]);

        $request = new StoreBoardRequest;
        $validator = Validator::make(array_merge($base, ['max_content_length' => 100000]), $request->rules());
        $this->assertTrue($validator->passes(), 'max_content_length=100000 should pass (config max_content_length_max must be 100000)');

        $validator = Validator::make(array_merge($base, ['max_content_length' => 100001]), $request->rules());
        $this->assertFalse($validator->passes(), 'max_content_length=100001 should fail');
    }

    /**
     * UpdateBoardRequest - max_content_length 상한 100000 검증 (회귀)
     *
     * @return void 반환값 없음
     *
     * @scenario request=update_board
     *
     * @effects update_board_request_rules_enforced
     */
    public function test_update_request_max_content_length_allows_up_to_100000(): void
    {
        $request = $this->makeUpdateRequest();

        $validator = Validator::make(['max_content_length' => 100000], $request->rules());
        $this->assertTrue($validator->passes(), 'max_content_length=100000 should pass (config max_content_length_max must be 100000)');

        $validator = Validator::make(['max_content_length' => 100001], $request->rules());
        $this->assertFalse($validator->passes(), 'max_content_length=100001 should fail');
    }

    // ==========================================
    // 카테고리 최대 개수 / 빈 이름 검증 (회귀)
    // ==========================================

    /**
     * StoreBoardRequest - 카테고리 최대 개수 초과 시 검증 실패 (회귀)
     *
     * config('sirsoft-board.limits.category_max') 개수까지는 통과,
     * 초과하면 실패해야 함. (이전엔 max 규칙이 없어 51개 저장이 200 통과되던 버그)
     *
     * @return void 반환값 없음
     *
     * @scenario request=store_board
     *
     * @effects store_board_request_rules_enforced
     */
    public function test_store_request_categories_max_count_validation(): void
    {
        $adminUser = $this->createAdminUser();
        $base = array_merge($this->getValidStoreBoardData(), [
            'board_manager_ids' => [$adminUser->uuid],
        ]);
        $max = config('sirsoft-board.limits.category_max', 50);

        $request = new StoreBoardRequest;

        // 정확히 max 개수는 통과
        $atMax = array_map(fn ($i) => "분류{$i}", range(1, $max));
        $validator = Validator::make(array_merge($base, ['categories' => $atMax]), $request->rules());
        $this->assertTrue($validator->passes(), "categories count={$max} should pass");

        // max + 1 개수는 실패
        $overMax = array_map(fn ($i) => "분류{$i}", range(1, $max + 1));
        $validator = Validator::make(array_merge($base, ['categories' => $overMax]), $request->rules());
        $this->assertFalse($validator->passes(), 'categories count over max should fail');
        $this->assertArrayHasKey('categories', $validator->errors()->toArray());
    }

    /**
     * StoreBoardRequest - 빈 카테고리명 차단 (회귀)
     *
     * @return void 반환값 없음
     *
     * @scenario request=store_board
     *
     * @effects store_board_request_rules_enforced
     */
    public function test_store_request_categories_empty_name_fails(): void
    {
        $adminUser = $this->createAdminUser();
        $base = array_merge($this->getValidStoreBoardData(), [
            'board_manager_ids' => [$adminUser->uuid],
        ]);

        $request = new StoreBoardRequest;

        // 빈 문자열 카테고리 포함 시 실패
        $validator = Validator::make(array_merge($base, ['categories' => ['일반', '']]), $request->rules());
        $this->assertFalse($validator->passes(), 'empty category name should fail');
        $this->assertArrayHasKey('categories.1', $validator->errors()->toArray());

        // 공백만 있는 카테고리도 실패
        $validator = Validator::make(array_merge($base, ['categories' => ['일반', '   ']]), $request->rules());
        $this->assertFalse($validator->passes(), 'whitespace-only category name should fail');
    }

    /**
     * UpdateBoardRequest - 카테고리 최대 개수 초과 시 검증 실패 (회귀)
     *
     * @return void 반환값 없음
     *
     * @scenario request=update_board
     *
     * @effects update_board_request_rules_enforced
     */
    public function test_update_request_categories_max_count_validation(): void
    {
        $request = $this->makeUpdateRequest();
        $max = config('sirsoft-board.limits.category_max', 50);

        // 정확히 max 개수는 통과
        $atMax = array_map(fn ($i) => "분류{$i}", range(1, $max));
        $validator = Validator::make(['categories' => $atMax], $request->rules());
        $this->assertTrue($validator->passes(), "categories count={$max} should pass");

        // max + 1 개수는 실패
        $overMax = array_map(fn ($i) => "분류{$i}", range(1, $max + 1));
        $validator = Validator::make(['categories' => $overMax], $request->rules());
        $this->assertFalse($validator->passes(), 'categories count over max should fail');
        $this->assertArrayHasKey('categories', $validator->errors()->toArray());
    }

    /**
     * UpdateBoardRequest - 빈 카테고리명 차단 (회귀)
     *
     * @return void 반환값 없음
     *
     * @scenario request=update_board
     *
     * @effects update_board_request_rules_enforced
     */
    public function test_update_request_categories_empty_name_fails(): void
    {
        $request = $this->makeUpdateRequest();

        $validator = Validator::make(['categories' => ['일반', '']], $request->rules());
        $this->assertFalse($validator->passes(), 'empty category name should fail');
        $this->assertArrayHasKey('categories.1', $validator->errors()->toArray());
    }

    // ==========================================
    // StoreBoardSettingsRequest - report_permissions 검증 (회귀)
    // ==========================================

    // (board-settings-report-permissions 매니페스트의 field 축 — docblock 은 @scenario 를 1건만 읽으므로 라인 주석으로 병기)
    // @scenario field=view_roles
    /**
     * report_permissions.view_roles 빈 배열은 검증 실패해야 함 (회귀)
     *
     * nullable → required_with+min:1 변경으로 빈 배열 전송 시
     * syncReportPermissionRoles()가 모든 역할을 detach하는 버그 차단.
     *
     * @return void 반환값 없음
     *
     * @scenario request=board_settings
     *
     * @effects board_settings_request_rules_enforced
     */
    public function test_settings_request_report_permissions_empty_view_roles_fails(): void
    {
        $request = new StoreBoardSettingsRequest;
        $validator = Validator::make([
            'report_permissions' => [
                'view_roles' => [],
                'manage_roles' => ['admin'],
            ],
        ], $request->rules());

        $this->assertFalse($validator->passes(), 'view_roles=[] should fail with min:1');
        $this->assertTrue($validator->errors()->has('report_permissions.view_roles'));
    }

    // (board-settings-report-permissions 매니페스트의 field 축 — docblock 은 @scenario 를 1건만 읽으므로 라인 주석으로 병기)
    // @scenario field=manage_roles
    /**
     * report_permissions.manage_roles 빈 배열은 검증 실패해야 함 (회귀)
     *
     * @return void 반환값 없음
     *
     * @scenario request=board_settings
     *
     * @effects board_settings_request_rules_enforced
     */
    public function test_settings_request_report_permissions_empty_manage_roles_fails(): void
    {
        $request = new StoreBoardSettingsRequest;
        $validator = Validator::make([
            'report_permissions' => [
                'view_roles' => ['admin'],
                'manage_roles' => [],
            ],
        ], $request->rules());

        $this->assertFalse($validator->passes(), 'manage_roles=[] should fail with min:1');
        $this->assertTrue($validator->errors()->has('report_permissions.manage_roles'));
    }

    /**
     * default_board_permissions 의 nested 그룹 키는 저장 전 제거되어야 함 (회귀)
     *
     * 레거시 오염 데이터로 flat 권한 키(값=역할 배열) 외에 그룹 키(admin/posts/comments/
     * attachments, 값=중첩 객체)가 섞여 들어오면, 권한 설정 화면에 raw i18n 키와
     * [object Object] 로 노출된다. prepareForValidation 에서 값이 배열인 flat 키만
     * 남기고 nested 객체 그룹 키는 걸러내 재오염을 차단한다.
     *
     * @return void 반환값 없음
     *
     * @scenario request=board_settings
     *
     * @effects board_settings_request_rules_enforced
     */
    public function test_settings_request_strips_nested_group_permission_keys(): void
    {
        $request = StoreBoardSettingsRequest::create('/api/modules/sirsoft-board/admin/settings', 'PUT', [
            '_tab' => 'basic_defaults',
            'basic_defaults' => [
                'default_board_permissions' => [
                    // 정상 flat 키 (값 = 역할 배열) — 유지되어야 함
                    'posts.read' => ['admin', 'user'],
                    'manager' => ['admin'],
                    // 오염 그룹 키 (값 = 중첩 객체) — 제거되어야 함
                    'admin' => ['posts' => ['read' => ['admin']]],
                    'posts' => ['read' => ['admin', 'user', 'guest']],
                    'comments' => ['read' => ['admin']],
                    'attachments' => ['upload' => ['admin']],
                ],
            ],
        ]);
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->validateResolved();

        $perms = $request->input('basic_defaults.default_board_permissions');

        // 정상 flat 키는 유지
        $this->assertArrayHasKey('posts.read', $perms);
        $this->assertArrayHasKey('manager', $perms);
        // nested 그룹 키는 제거
        $this->assertArrayNotHasKey('admin', $perms);
        $this->assertArrayNotHasKey('posts', $perms);
        $this->assertArrayNotHasKey('comments', $perms);
        $this->assertArrayNotHasKey('attachments', $perms);
    }

    // (board-settings-report-permissions 매니페스트의 field 축 — docblock 은 @scenario 를 1건만 읽으므로 라인 주석으로 병기)
    // @scenario field=both_valid
    /**
     * 유효한 역할 식별자가 포함된 report_permissions는 통과해야 함 (회귀)
     *
     * @return void 반환값 없음
     *
     * @scenario request=board_settings
     *
     * @effects board_settings_request_rules_enforced
     */
    public function test_settings_request_report_permissions_valid_roles_passes(): void
    {
        $role = Role::first();
        $this->assertNotNull($role, 'At least one Role must exist in the test DB');

        $request = new StoreBoardSettingsRequest;
        $validator = Validator::make([
            'report_permissions' => [
                'view_roles' => [$role->identifier],
                'manage_roles' => [$role->identifier],
            ],
        ], $request->rules());

        $this->assertTrue($validator->passes(), 'Valid role identifiers should pass');
    }

    /**
     * UpdateBoardRequest - 정수 설정 필드의 .integer 위반 시 한국어 라벨 표시 검증
     *
     * 회귀: messages() 에 .integer 키가 없어 코어 기본 메시지로 폴백할 때,
     * attributes() 에 필드 라벨이 없으면 :attribute 가 영문 snake_case ("per page")
     * 로 노출되던 문제. attributes() 에서 settings.basic_defaults 라벨을 재사용해
     * 한국어 라벨이 표시되어야 한다.
     *
     * @return void 반환값 없음
     *
     * @scenario request=update_board
     *
     * @effects update_board_request_rules_enforced
     */
    public function test_update_request_integer_fields_show_localized_attribute_on_type_violation(): void
    {
        app()->setLocale('ko');

        $request = $this->makeUpdateRequest();

        $integerFields = [
            'per_page', 'per_page_mobile', 'new_display_hours',
            'min_title_length', 'max_title_length',
            'min_content_length', 'max_content_length',
            'min_comment_length', 'max_comment_length',
            'max_file_size', 'max_file_count',
            'max_reply_depth', 'max_comment_depth',
        ];

        $payload = [];
        foreach ($integerFields as $field) {
            $payload[$field] = 'NOTINT';
        }

        $validator = Validator::make(
            $payload,
            $request->rules(),
            $request->messages(),
            $request->attributes()
        );

        $this->assertTrue($validator->fails());

        foreach ($integerFields as $field) {
            $message = $validator->errors()->first($field);
            $this->assertStringContainsString('정수', $message, "{$field} 메시지가 정수 위반이어야 함");

            // 영문 snake_case 가 단어로 변환된 형태("per page" 등)가 노출되면 안 됨
            $this->assertDoesNotMatchRegularExpression(
                '/^[a-z_ ]+ 필드는 정수/u',
                $message,
                "{$field} 메시지에 영문 필드명이 노출됨: {$message}"
            );
        }
    }

    /**
     * UpdateBoardRequest - per_page .integer 위반 메시지의 영문 로케일 라벨 검증
     *
     * 회귀: en 로케일에서도 attributes() 라벨("Posts Per Page")이
     * 적용되어 Laravel 의 자동 변환("per page") 대신 정의된 라벨이 표시되어야 한다.
     *
     * @return void 반환값 없음
     *
     * @scenario request=update_board
     *
     * @effects update_board_request_rules_enforced
     */
    public function test_update_request_per_page_integer_uses_defined_label_in_english(): void
    {
        app()->setLocale('en');

        $request = $this->makeUpdateRequest();

        $validator = Validator::make(
            ['per_page' => 'NOTINT'],
            $request->rules(),
            $request->messages(),
            $request->attributes()
        );

        $this->assertTrue($validator->fails());
        $this->assertStringContainsString(
            'Posts Per Page',
            $validator->errors()->first('per_page')
        );
    }

    // ==========================================
    // 길이 최소/최대 교차 검증
    // min_*_length > max_*_length 조합이 저장되던 문제
    // ==========================================

    /**
     * 검증기에 withValidator(교차검증)까지 적용하여 통과 여부를 반환합니다.
     *
     * @param  FormRequest  $request  대상 Request
     * @param  array  $data  검증 데이터
     * @return \Illuminate\Validation\Validator 교차검증까지 적용된 검증기
     */
    private function validateWithCrossRules($request, array $data): \Illuminate\Validation\Validator
    {
        $validator = Validator::make($data, $request->rules(), $request->messages(), $request->attributes());
        $request->withValidator($validator);

        return $validator;
    }

    /**
     * StoreBoardRequest - 제목/본문/댓글 길이의 min > max 조합은 거부되어야 한다.
     *
     * @scenario case=store_min_gt_max
     *
     * @effects min_gt_max_rejected_on_store, error_attached_to_max_field
     *
     * @return void 반환값 없음
     */
    public function test_store_request_rejects_min_length_greater_than_max(): void
    {
        $request = new StoreBoardRequest;

        $cases = [
            ['min_title_length' => 200, 'max_title_length' => 1, 'field' => 'max_title_length'],
            ['min_content_length' => 10000, 'max_content_length' => 1, 'field' => 'max_content_length'],
            ['min_comment_length' => 1000, 'max_comment_length' => 1, 'field' => 'max_comment_length'],
        ];

        foreach ($cases as $case) {
            $field = $case['field'];
            unset($case['field']);
            $validator = $this->validateWithCrossRules($request, array_merge($this->getValidStoreBoardData(), $case));

            $this->assertTrue(
                $validator->fails(),
                "min > max 조합 ({$field})은 검증 실패해야 한다."
            );
            $this->assertArrayHasKey(
                $field,
                $validator->errors()->toArray(),
                "교차검증 오류는 {$field} 필드에 추가되어야 한다."
            );
        }
    }

    /**
     * StoreBoardRequest - min == max 정상 조합은 통과해야 한다.
     *
     * @scenario case=store_min_eq_max
     *
     * @effects min_le_max_passes
     *
     * @return void 반환값 없음
     */
    public function test_store_request_allows_min_length_equal_to_max(): void
    {
        $request = new StoreBoardRequest;

        $validator = $this->validateWithCrossRules($request, array_merge($this->getValidStoreBoardData(), [
            'min_title_length' => 10, 'max_title_length' => 10,
        ]));
        $this->assertTrue($validator->passes(), 'min == max 조합은 통과해야 한다.');
    }

    /**
     * StoreBoardRequest - min < max 정상 조합은 통과해야 한다.
     *
     * @scenario case=store_min_lt_max
     *
     * @effects min_le_max_passes
     *
     * @return void 반환값 없음
     */
    public function test_store_request_allows_min_length_less_than_max(): void
    {
        $request = new StoreBoardRequest;

        $validator = $this->validateWithCrossRules($request, array_merge($this->getValidStoreBoardData(), [
            'min_title_length' => 2, 'max_title_length' => 100,
            'min_content_length' => 10, 'max_content_length' => 5000,
            'min_comment_length' => 2, 'max_comment_length' => 500,
        ]));
        $this->assertTrue($validator->passes(), 'min < max 조합은 통과해야 한다.');
    }

    /**
     * UpdateBoardRequest - 두 값이 함께 전송되면 min > max 조합은 거부되어야 한다.
     *
     * @scenario case=update_both_min_gt_max
     *
     * @effects min_gt_max_rejected_on_update_when_both_present
     *
     * @return void 반환값 없음
     */
    public function test_update_request_rejects_min_length_greater_than_max(): void
    {
        $request = $this->makeUpdateRequest();

        $validator = $this->validateWithCrossRules($request, [
            'min_title_length' => 200, 'max_title_length' => 1,
        ]);

        $this->assertTrue($validator->fails(), 'Update 에서도 min > max 조합은 실패해야 한다.');
        $this->assertArrayHasKey('max_title_length', $validator->errors()->toArray());
    }

    /**
     * UpdateBoardRequest - 한쪽 값만 부분 전송 시에는 교차검증을 적용하지 않는다.
     *
     * 동시 제출이 아닌 부분 수정에서는 DB 기존값과의 비교 없이 통과시킨다.
     *
     * @scenario case=update_partial_skip
     *
     * @effects cross_validation_skipped_on_partial_update
     *
     * @return void 반환값 없음
     */
    public function test_update_request_skips_cross_validation_on_partial_submit(): void
    {
        $request = $this->makeUpdateRequest();

        // max_title_length 만 전송 (min 미전송) → 교차검증 미적용
        $validator = $this->validateWithCrossRules($request, [
            'max_title_length' => 1,
        ]);

        $this->assertTrue($validator->passes(), '한쪽 값만 전송 시 교차검증은 적용되지 않아야 한다.');
    }

    // ==========================================
    // allowed_extensions 빈 값 차단 (회귀)
    // 빈 배열 저장 시 안내("빈 값=모든 확장자")와 반대로 전 파일 업로드가 거부되던 문제.
    // → 빈 값 금지(최소 1개 필수). 빈 배열이 실제로 차단되는지(규칙이 skip 되지 않는지)
    //   와 첨부 미사용 게시판은 빈 값이 허용되는지를 직접 단언한다.
    // ==========================================

    /**
     * StoreBoardRequest - 첨부 사용 게시판에서 allowed_extensions 빈 배열은 검증 실패해야 함 (회귀)
     *
     * use_file_upload=true 인데 빈 배열을 보내면 required + min:1 로 차단되어야 한다.
     *
     * @return void 반환값 없음
     *
     * @scenario request=store_board
     *
     * @effects store_board_request_rules_enforced
     */
    public function test_store_request_empty_allowed_extensions_fails_when_upload_enabled(): void
    {
        $request = new StoreBoardRequest;

        $data = array_merge($this->getValidStoreBoardData(), [
            'use_file_upload' => true,
            'allowed_extensions' => [],
        ]);
        $validator = Validator::make($data, $request->rules());

        $this->assertFalse($validator->passes(), 'use_file_upload=true + allowed_extensions=[] should fail');
        $this->assertArrayHasKey('allowed_extensions', $validator->errors()->toArray());
    }

    /**
     * StoreBoardRequest - 빈 확장자 거부 시 한국어 안내 메시지가 노출되어야 함 (회귀)
     *
     * messages() ↔ validation.allowed_extensions.min 매핑이 연결되어 코어 기본 메시지가
     * 아닌 정의된 메시지가 표시되는지 확인한다.
     *
     * @return void 반환값 없음
     *
     * @scenario request=store_board
     *
     * @effects store_board_request_rules_enforced
     */
    public function test_store_request_empty_allowed_extensions_shows_localized_message(): void
    {
        app()->setLocale('ko');

        $request = new StoreBoardRequest;

        $data = array_merge($this->getValidStoreBoardData(), [
            'use_file_upload' => true,
            'allowed_extensions' => [],
        ]);
        $validator = Validator::make($data, $request->rules(), $request->messages(), $request->attributes());

        $this->assertTrue($validator->fails());
        $this->assertStringContainsString(
            '허용 파일 확장자를 최소 1개 이상',
            $validator->errors()->first('allowed_extensions')
        );
    }

    /**
     * StoreBoardRequest - 정상 확장자 1개 이상 지정 시 통과 (회귀)
     *
     * @return void 반환값 없음
     *
     * @scenario request=store_board
     *
     * @effects store_board_request_rules_enforced
     */
    public function test_store_request_nonempty_allowed_extensions_passes_when_upload_enabled(): void
    {
        $request = new StoreBoardRequest;

        $data = array_merge($this->getValidStoreBoardData(), [
            'use_file_upload' => true,
            'allowed_extensions' => ['jpg', 'png'],
        ]);
        $validator = Validator::make($data, $request->rules());

        $this->assertTrue($validator->passes(), 'use_file_upload=true + 확장자 지정 시 통과해야 함');
    }

    /**
     * StoreBoardRequest - 첨부 미사용 게시판은 빈 확장자 허용 (회귀 방지)
     *
     * use_file_upload=false 이면 exclude_if 로 검증에서 제외되어 빈 배열도 통과해야 한다.
     * (required_if + min:1 만으로는 min:1 이 빈 배열에 무조건 걸려 실패하므로 exclude_if 사용)
     *
     * @return void 반환값 없음
     *
     * @scenario request=store_board
     *
     * @effects store_board_request_rules_enforced
     */
    public function test_store_request_empty_allowed_extensions_passes_when_upload_disabled(): void
    {
        $request = new StoreBoardRequest;

        $data = array_merge($this->getValidStoreBoardData(), [
            'use_file_upload' => false,
            'allowed_extensions' => [],
        ]);
        $validator = Validator::make($data, $request->rules());

        $this->assertTrue($validator->passes(), 'use_file_upload=false 이면 빈 확장자도 통과해야 함');
    }

    /**
     * UpdateBoardRequest - 첨부 사용 게시판에서 allowed_extensions 빈 배열은 실패 (케이스 2)
     *
     * 첨부를 쓰는 게시판에 확장자를 비워 저장하면 이후 모든 파일이 거부되므로 차단한다.
     * 첨부 미사용 게시판은 exclude_if 로 배제되어 통과한다(케이스 3 참조) — 이 테스트는
     * 그 경계 중 "차단되어야 하는 쪽"만 고정한다.
     *
     * @return void 반환값 없음
     *
     * @scenario request=update_board
     *
     * @effects update_board_request_rules_enforced
     */
    public function test_update_request_empty_allowed_extensions_fails_when_upload_enabled(): void
    {
        $request = $this->makeUpdateRequest();

        $validator = Validator::make(
            ['use_file_upload' => true, 'allowed_extensions' => []],
            $request->rules()
        );

        $this->assertFalse($validator->passes(), 'use_file_upload=true + [] 는 실패해야 함');
        $this->assertArrayHasKey('allowed_extensions', $validator->errors()->toArray());
    }

    /**
     * UpdateBoardRequest - 첨부 미사용 게시판의 빈 확장자는 통과 (케이스 3 · GH 공개 #78)
     *
     * @return void 반환값 없음
     *
     * @scenario request=update_board
     *
     * @effects update_board_request_rules_enforced
     */
    public function test_update_request_empty_allowed_extensions_passes_when_upload_disabled(): void
    {
        $request = $this->makeUpdateRequest();

        $validator = Validator::make(
            ['use_file_upload' => false, 'allowed_extensions' => []],
            $request->rules()
        );

        $this->assertTrue($validator->passes(), 'use_file_upload=false 이면 빈 확장자도 통과해야 함');
    }

    /**
     * UpdateBoardRequest - 토글 미전송 + 확장자 전송 시 기존 게시판 값을 따른다 (케이스 5)
     *
     * exclude_if 는 조건 필드가 데이터에 없으면 배제하지 않는다. 부분 수정 요청이
     * use_file_upload 없이 allowed_extensions 만 보내면 첨부 미사용 게시판인데도
     * 확장자 필수 규칙이 발화하므로, prepareForValidation() 이 저장값을 주입해야 한다.
     *
     * @return void 반환값 없음
     *
     * @scenario request=update_board
     *
     * @effects update_board_request_rules_enforced
     */
    public function test_update_request_omitted_toggle_follows_stored_board_value(): void
    {
        // 저장된 게시판이 첨부 미사용 → 빈 확장자 통과
        $disabled = $this->makeUpdateRequest(boardUseFileUpload: false);
        $disabledInput = $this->prepareUpdateInput($disabled, ['allowed_extensions' => []]);

        $this->assertFalse(
            $disabledInput['use_file_upload'],
            '토글 미전송 시 기존 게시판의 use_file_upload 가 주입되어야 함'
        );
        $this->assertTrue(
            Validator::make($disabledInput, $disabled->rules())->passes(),
            '첨부 미사용 게시판은 토글 미전송 + 빈 확장자도 통과해야 함'
        );

        // 저장된 게시판이 첨부 사용 → 빈 확장자 차단
        $enabled = $this->makeUpdateRequest(boardUseFileUpload: true);
        $enabledInput = $this->prepareUpdateInput($enabled, ['allowed_extensions' => []]);

        $this->assertTrue($enabledInput['use_file_upload']);
        $this->assertFalse(
            Validator::make($enabledInput, $enabled->rules())->passes(),
            '첨부 사용 게시판은 토글 미전송이어도 빈 확장자를 차단해야 함'
        );
    }

    /**
     * UpdateBoardRequest - 토글·확장자 모두 미전송이면 주입하지 않는다 (케이스 4 인접)
     *
     * 확장자를 건드리지 않는 부분 수정에 조건 필드를 주입하면, 보내지도 않은 토글이
     * 검증 대상으로 올라온다.
     *
     * @return void 반환값 없음
     *
     * @scenario request=update_board
     *
     * @effects update_board_request_rules_enforced
     */
    public function test_update_request_does_not_inject_toggle_when_extensions_omitted(): void
    {
        $request = $this->makeUpdateRequest(boardUseFileUpload: false);

        $input = $this->prepareUpdateInput($request, ['per_page' => 30]);

        $this->assertArrayNotHasKey('use_file_upload', $input);
        $this->assertTrue(Validator::make($input, $request->rules())->passes());
    }

    /**
     * UpdateBoardRequest - allowed_extensions 미전송(부분 수정)은 통과해야 함 (회귀 방지)
     *
     * sometimes 규칙으로 키가 없으면 검증을 건너뛴다.
     *
     * @return void 반환값 없음
     *
     * @scenario request=update_board
     *
     * @effects update_board_request_rules_enforced
     */
    public function test_update_request_omitted_allowed_extensions_passes(): void
    {
        $request = $this->makeUpdateRequest();

        // allowed_extensions 미포함 부분 수정
        $validator = Validator::make(['per_page' => 30], $request->rules());

        $this->assertTrue($validator->passes(), 'allowed_extensions 미전송 시 통과해야 함');
    }

    /**
     * UpdateBoardRequest - 정상 확장자 전송 시 통과 (회귀)
     *
     * @return void 반환값 없음
     *
     * @scenario request=update_board
     *
     * @effects update_board_request_rules_enforced
     */
    public function test_update_request_nonempty_allowed_extensions_passes(): void
    {
        $request = $this->makeUpdateRequest();

        $validator = Validator::make(['allowed_extensions' => ['pdf', 'zip']], $request->rules());

        $this->assertTrue($validator->passes(), '확장자 1개 이상 전송 시 통과해야 함');
    }

    /**
     * StoreBoardSettingsRequest - basic_defaults.allowed_extensions 빈 배열 차단 (회귀)
     *
     * 설정 탭 저장에서 빈 배열은 sometimes + array + min:1 로 차단되어야 한다.
     *
     * @return void 반환값 없음
     *
     * @scenario request=board_settings
     *
     * @effects board_settings_request_rules_enforced
     */
    public function test_settings_request_empty_allowed_extensions_fails(): void
    {
        $request = new StoreBoardSettingsRequest;

        $validator = Validator::make([
            'basic_defaults' => [
                'allowed_extensions' => [],
            ],
        ], $request->rules());

        $this->assertFalse($validator->passes(), 'basic_defaults.allowed_extensions=[] should fail');
        $this->assertArrayHasKey('basic_defaults.allowed_extensions', $validator->errors()->toArray());
    }

    /**
     * StoreBoardSettingsRequest - 정상 확장자 지정 시 통과 (회귀)
     *
     * @return void 반환값 없음
     *
     * @scenario request=board_settings
     *
     * @effects board_settings_request_rules_enforced
     */
    public function test_settings_request_nonempty_allowed_extensions_passes(): void
    {
        $request = new StoreBoardSettingsRequest;

        $validator = Validator::make([
            'basic_defaults' => [
                'allowed_extensions' => ['jpg', 'png', 'pdf'],
            ],
        ], $request->rules());

        $this->assertTrue($validator->passes(), '확장자 지정 시 통과해야 함');
    }

    /**
     * StoreBoardSettingsRequest - allowed_extensions 미포함 부분 탭 저장은 통과 (회귀 방지)
     *
     * 다른 탭(예: report_policy)만 저장할 때 allowed_extensions 키가 없어도
     * sometimes 로 검증을 건너뛰어 통과해야 한다.
     *
     * @return void 반환값 없음
     *
     * @scenario request=board_settings
     *
     * @effects board_settings_request_rules_enforced
     */
    public function test_settings_request_partial_tab_save_without_extensions_passes(): void
    {
        $request = new StoreBoardSettingsRequest;

        // report_policy 탭만 저장 (basic_defaults 미포함)
        $validator = Validator::make([
            'report_policy' => [
                'auto_hide_threshold' => 5,
            ],
        ], $request->rules());

        $this->assertTrue($validator->passes(), '다른 탭만 부분 저장 시 통과해야 함');
    }

    // ==========================================
    // 조건부 검증 매트릭스 (이슈 공개 #78)
    //
    // 관리자 폼은 GET 응답 전체를 그대로 PUT 하므로 요청에는 항상 모든 키가 존재한다.
    // 따라서 sometimes 는 아무 보호도 하지 못하며, 토글 OFF 상태의 종속 필드는
    // exclude_if 로 검증 자체에서 제외되어야 한다.
    // ==========================================

    /**
     * UpdateBoardRequest - 첨부 사용 게시판에서 빈 확장자는 차단되어야 함
     *
     * @scenario case=upload_enabled_extensions_empty
     *
     * @effects upload_enabled_empty_extensions_fails, extensions_still_required_when_upload_enabled
     *
     * @return void 반환값 없음
     */
    public function test_update_matrix_upload_enabled_with_empty_extensions_fails(): void
    {
        $request = $this->makeUpdateRequest();

        $validator = Validator::make([
            'use_file_upload' => true,
            'allowed_extensions' => [],
        ], $request->rules());

        $this->assertFalse($validator->passes(), '첨부 사용 + 빈 확장자는 실패해야 함');
        $this->assertArrayHasKey('allowed_extensions', $validator->errors()->toArray());
    }

    /**
     * UpdateBoardRequest - 첨부 사용 게시판에서 확장자 1개 이상은 통과
     *
     * @scenario case=upload_enabled_extensions_nonempty
     *
     * @effects upload_enabled_nonempty_extensions_passes
     *
     * @return void 반환값 없음
     */
    public function test_update_matrix_upload_enabled_with_extensions_passes(): void
    {
        $request = $this->makeUpdateRequest();

        $validator = Validator::make([
            'use_file_upload' => true,
            'allowed_extensions' => ['jpg'],
        ], $request->rules());

        $this->assertTrue($validator->passes(), '첨부 사용 + 확장자 지정은 통과해야 함');
    }

    /**
     * UpdateBoardRequest - 첨부 미사용 게시판은 빈 배열 확장자도 통과해야 함 (이슈 공개 #78)
     *
     * 첨부를 쓰지 않는 게시판을 무변경 저장할 때 422 로 막히던 결함의 회귀 테스트.
     *
     * @scenario case=upload_disabled_extensions_empty
     *
     * @effects upload_disabled_empty_extensions_passes, board_stays_editable
     *
     * @return void 반환값 없음
     */
    public function test_update_matrix_upload_disabled_with_empty_extensions_passes(): void
    {
        $request = $this->makeUpdateRequest();

        $validator = Validator::make([
            'use_file_upload' => false,
            'allowed_extensions' => [],
        ], $request->rules());

        $this->assertTrue(
            $validator->passes(),
            '첨부 미사용 게시판의 빈 확장자는 통과해야 함: '.json_encode($validator->errors()->toArray(), JSON_UNESCAPED_UNICODE)
        );
    }

    /**
     * UpdateBoardRequest - 첨부 미사용 게시판은 확장자 null 도 통과해야 함 (이슈 공개 #78)
     *
     * allowed_extensions 컬럼이 NULL 인 레거시 게시판(notice 등) 재현 케이스.
     *
     * @scenario case=upload_disabled_extensions_null
     *
     * @effects upload_disabled_empty_extensions_passes
     *
     * @return void 반환값 없음
     */
    public function test_update_matrix_upload_disabled_with_null_extensions_passes(): void
    {
        $request = $this->makeUpdateRequest();

        $validator = Validator::make([
            'use_file_upload' => false,
            'allowed_extensions' => null,
        ], $request->rules());

        $this->assertTrue(
            $validator->passes(),
            '첨부 미사용 게시판의 null 확장자는 통과해야 함: '.json_encode($validator->errors()->toArray(), JSON_UNESCAPED_UNICODE)
        );
    }

    /**
     * UpdateBoardRequest - 확장자 키 자체가 없으면 통과 (sometimes 보존)
     *
     * @scenario case=extensions_key_absent
     *
     * @effects extensions_key_absent_passes
     *
     * @return void 반환값 없음
     */
    public function test_update_matrix_absent_extensions_key_passes(): void
    {
        $request = $this->makeUpdateRequest();

        $validator = Validator::make(['use_file_upload' => false], $request->rules());

        $this->assertTrue($validator->passes(), '확장자 키 부재 시 통과해야 함');
    }

    /**
     * UpdateBoardRequest - 첨부 미사용 시 확장자는 validated() 에서 제외되어야 함
     *
     * pass/fail 만 단언하면 exclude_if 를 nullable 로 바꿔도 통과하므로,
     * "검증에서 배제된다"는 시맨틱 자체를 고정한다.
     *
     * @scenario case=upload_disabled_extensions_empty
     *
     * @effects upload_disabled_extensions_excluded_from_validated, extensions_excluded_when_upload_disabled
     *
     * @return void 반환값 없음
     */
    public function test_update_matrix_upload_disabled_excludes_extensions_from_validated(): void
    {
        $request = $this->makeUpdateRequest();

        $validator = Validator::make([
            'use_file_upload' => false,
            'allowed_extensions' => [],
        ], $request->rules());

        $this->assertTrue($validator->passes());
        $this->assertArrayNotHasKey(
            'allowed_extensions',
            $validator->validated(),
            '첨부 미사용 시 allowed_extensions 는 검증 통과 데이터에서 배제되어야 함'
        );
    }

    /**
     * UpdateBoardRequest - new_display_hours 경계값 검증
     *
     * 0 = NEW 배지 표시 안 함 (Post::isNew() 가 0 을 정상 처리).
     *
     * @scenario case=new_display_hours_zero
     *
     * @effects new_display_hours_zero_passes, new_display_hours_out_of_range_fails, zero_accepted_on_update, negative_rejected, over_max_rejected
     *
     * @param  mixed  $value  new_display_hours 값
     * @param  bool  $shouldPass  통과 기대 여부
     * @return void 반환값 없음
     */
    #[DataProvider('newDisplayHoursProvider')]
    public function test_update_matrix_new_display_hours_boundaries(mixed $value, bool $shouldPass): void
    {
        $request = $this->makeUpdateRequest();

        $validator = Validator::make(['new_display_hours' => $value], $request->rules());

        $this->assertSame(
            $shouldPass,
            $validator->passes(),
            "new_display_hours={$value} 판정 불일치: ".json_encode($validator->errors()->toArray(), JSON_UNESCAPED_UNICODE)
        );
    }

    /**
     * new_display_hours 경계값 데이터.
     *
     * @return array<string, array{mixed, bool}> 값과 통과 기대 여부
     */
    public static function newDisplayHoursProvider(): array
    {
        return [
            '0 (NEW 배지 끄기)' => [0, true],
            '1 (최소 표시)' => [1, true],
            '720 (최대 경계)' => [720, true],
            '-1 (음수)' => [-1, false],
            '721 (상한 초과)' => [721, false],
        ];
    }

    /**
     * StoreBoardRequest - new_display_hours 0 은 통과해야 함
     *
     * @scenario case=new_display_hours_zero
     *
     * @effects new_display_hours_zero_passes, zero_accepted_on_store
     *
     * @return void 반환값 없음
     */
    public function test_store_request_new_display_hours_zero_passes(): void
    {
        $request = new StoreBoardRequest;

        $data = array_merge($this->getValidStoreBoardData(), ['new_display_hours' => 0]);
        $validator = Validator::make($data, $request->rules());

        $this->assertTrue(
            $validator->passes(),
            'new_display_hours=0 은 통과해야 함: '.json_encode($validator->errors()->toArray(), JSON_UNESCAPED_UNICODE)
        );
    }

    /**
     * StoreBoardSettingsRequest - 첨부 사용 기본값에서 빈 확장자는 차단
     *
     * @scenario case=upload_enabled_extensions_empty
     *
     * @effects upload_enabled_empty_extensions_fails
     *
     * @return void 반환값 없음
     */
    public function test_settings_matrix_upload_enabled_with_empty_extensions_fails(): void
    {
        $request = new StoreBoardSettingsRequest;

        $validator = Validator::make([
            'basic_defaults' => [
                'use_file_upload' => true,
                'allowed_extensions' => [],
            ],
        ], $request->rules());

        $this->assertFalse($validator->passes(), '첨부 사용 기본값 + 빈 확장자는 실패해야 함');
        $this->assertArrayHasKey('basic_defaults.allowed_extensions', $validator->errors()->toArray());
    }

    /**
     * StoreBoardSettingsRequest - 첨부 사용 기본값에서 확장자 지정은 통과
     *
     * @scenario case=upload_enabled_extensions_nonempty
     *
     * @effects upload_enabled_nonempty_extensions_passes
     *
     * @return void 반환값 없음
     */
    public function test_settings_matrix_upload_enabled_with_extensions_passes(): void
    {
        $request = new StoreBoardSettingsRequest;

        $validator = Validator::make([
            'basic_defaults' => [
                'use_file_upload' => true,
                'allowed_extensions' => ['jpg'],
            ],
        ], $request->rules());

        $this->assertTrue($validator->passes(), '첨부 사용 기본값 + 확장자 지정은 통과해야 함');
    }

    /**
     * StoreBoardSettingsRequest - 첨부 미사용 기본값은 빈 확장자도 통과해야 함
     *
     * @scenario case=upload_disabled_extensions_empty
     *
     * @effects upload_disabled_empty_extensions_passes
     *
     * @return void 반환값 없음
     */
    public function test_settings_matrix_upload_disabled_with_empty_extensions_passes(): void
    {
        $request = new StoreBoardSettingsRequest;

        $validator = Validator::make([
            'basic_defaults' => [
                'use_file_upload' => false,
                'allowed_extensions' => [],
            ],
        ], $request->rules());

        $this->assertTrue(
            $validator->passes(),
            '첨부 미사용 기본값의 빈 확장자는 통과해야 함: '.json_encode($validator->errors()->toArray(), JSON_UNESCAPED_UNICODE)
        );
    }

    /**
     * StoreBoardSettingsRequest - use_file_upload 가 null 이어도 빈 확장자는 통과해야 함
     *
     * prepareForValidation() 의 boolean 캐스팅은 isset() 가드를 쓰므로 null 은
     * 캐스팅되지 않고 그대로 통과한다. 이 경로도 배제 대상이어야 한다.
     *
     * @scenario case=upload_disabled_extensions_null
     *
     * @effects settings_upload_null_empty_extensions_passes
     *
     * @return void 반환값 없음
     */
    public function test_settings_matrix_upload_null_with_empty_extensions_passes(): void
    {
        $request = new StoreBoardSettingsRequest;

        $validator = Validator::make([
            'basic_defaults' => [
                'use_file_upload' => null,
                'allowed_extensions' => [],
            ],
        ], $request->rules());

        $this->assertTrue(
            $validator->passes(),
            'use_file_upload=null 의 빈 확장자는 통과해야 함: '.json_encode($validator->errors()->toArray(), JSON_UNESCAPED_UNICODE)
        );
    }

    /**
     * StoreBoardSettingsRequest - 하한값 0 은 config 계약대로 통과해야 함
     *
     * config('sirsoft-board.limits') 는 min_title_length_min / min_comment_length_min 을
     * 0 으로 선언하고 있으므로 하드코딩된 min:1 은 계약 위반이다.
     *
     * @scenario case=zero_lower_bound_length_fields
     *
     * @effects zero_lower_bound_length_fields_pass, zero_accepted_on_settings
     *
     * @param  string  $field  basic_defaults 하위 필드명
     * @return void 반환값 없음
     */
    #[DataProvider('settingsZeroLowerBoundProvider')]
    public function test_settings_matrix_zero_lower_bounds_pass(string $field): void
    {
        $request = new StoreBoardSettingsRequest;

        $validator = Validator::make([
            'basic_defaults' => [$field => 0],
        ], $request->rules());

        $this->assertTrue(
            $validator->passes(),
            "basic_defaults.{$field}=0 은 통과해야 함: ".json_encode($validator->errors()->toArray(), JSON_UNESCAPED_UNICODE)
        );
    }

    /**
     * 0 이 허용되어야 하는 basic_defaults 필드 목록.
     *
     * @return array<string, array{string}> 필드명
     */
    public static function settingsZeroLowerBoundProvider(): array
    {
        return [
            'min_title_length' => ['min_title_length'],
            'min_comment_length' => ['min_comment_length'],
            'new_display_hours' => ['new_display_hours'],
        ];
    }

    // ==========================================
    // 링크·첨부 설정 (use_link·link_count·show_download_count·use_file_description)
    // ==========================================

    /**
     * 생성 요청의 링크 개수는 1~5(config/board.php limits) 안만 받는다 — 0·6 거부, 1·5 통과, 숫자 아님 거부.
     *
     * 링크 사용을 꺼도 개수 값은 받는다(다시 켤 때 그대로 쓴다).
     *
     * @scenario request=store_board
     *
     * @effects board_link_count_bounds_enforced
     *
     * @return void 반환값 없음
     */
    public function test_store_request_link_count_bounds(): void
    {
        $request = new StoreBoardRequest;
        $data = $this->getValidStoreBoardData();

        foreach ([0 => false, 1 => true, 5 => true, 6 => false, 'abc' => false] as $value => $shouldPass) {
            $validator = Validator::make(array_merge($data, ['use_link' => true, 'link_count' => $value]), $request->rules());
            $this->assertSame($shouldPass, $validator->passes(), "link_count={$value}");
            if (! $shouldPass) {
                $this->assertArrayHasKey('link_count', $validator->errors()->toArray(), "link_count={$value} 오류가 그 칸에 붙어야 한다");
            }
        }

        $validator = Validator::make(array_merge($data, ['use_link' => false, 'link_count' => 3]), $request->rules());
        $this->assertTrue($validator->passes(), '링크를 꺼도 범위 안 개수는 받는다');
    }

    /**
     * 수정 요청의 링크 개수도 생성과 같은 1~5 범위다.
     *
     * @scenario request=update_board
     *
     * @effects board_link_count_bounds_enforced
     *
     * @return void 반환값 없음
     */
    public function test_update_request_link_count_bounds(): void
    {
        $request = $this->makeUpdateRequest();

        foreach ([0 => false, 1 => true, 5 => true, 6 => false] as $value => $shouldPass) {
            $validator = Validator::make(['link_count' => $value], $request->rules());
            $this->assertSame($shouldPass, $validator->passes(), "link_count={$value}");
        }
    }

    /**
     * 링크 사용·다운로드 횟수 표시·파일 설명 사용은 불리언만 받는다 (생성·수정 같은 규칙).
     *
     * 화면 토글이 보내는 "on"/"off" 문자열은 prepareForValidation() 이 불리언으로 바꾸므로 rules() 는 불리언 아닌 값을 거부한다.
     *
     * @scenario request=store_board
     *
     * @effects board_link_file_toggles_require_boolean
     *
     * @return void 반환값 없음
     */
    public function test_link_and_attachment_toggles_require_boolean(): void
    {
        $storeRules = (new StoreBoardRequest)->rules();
        $updateRules = $this->makeUpdateRequest()->rules();
        $data = $this->getValidStoreBoardData();

        foreach (['use_link', 'show_download_count', 'use_file_description'] as $field) {
            foreach ([true, false] as $valid) {
                $this->assertTrue(Validator::make(array_merge($data, [$field => $valid]), $storeRules)->passes(), "store {$field}=".var_export($valid, true));
                $this->assertTrue(Validator::make([$field => $valid], $updateRules)->passes(), "update {$field}=".var_export($valid, true));
            }

            $store = Validator::make(array_merge($data, [$field => 'not-a-boolean']), $storeRules);
            $this->assertFalse($store->passes(), "store {$field} 불리언 아님");
            $this->assertArrayHasKey($field, $store->errors()->toArray());

            $update = Validator::make([$field => 'not-a-boolean'], $updateRules);
            $this->assertFalse($update->passes(), "update {$field} 불리언 아님");
            $this->assertArrayHasKey($field, $update->errors()->toArray());
        }
    }

    /**
     * 환경설정 기본값의 링크·첨부 설정도 같은 규칙이다 — 링크 개수 1~5, 토글 3개는 불리언,
     * 링크 클릭·다운로드 중복 방지 시간은 1~1440 분.
     *
     * @scenario request=board_settings
     *
     * @effects board_link_count_bounds_enforced, board_link_file_toggles_require_boolean
     *
     * @return void 반환값 없음
     */
    public function test_settings_request_link_and_attachment_rules(): void
    {
        $rules = (new StoreBoardSettingsRequest)->rules();

        foreach ([0 => false, 1 => true, 5 => true, 6 => false] as $value => $shouldPass) {
            $validator = Validator::make(['basic_defaults' => ['link_count' => $value]], $rules);
            $this->assertSame($shouldPass, $validator->passes(), "basic_defaults.link_count={$value}");
        }

        foreach (['use_link', 'show_download_count', 'use_file_description'] as $field) {
            $this->assertTrue(Validator::make(['basic_defaults' => [$field => true]], $rules)->passes(), "basic_defaults.{$field}=true");
            $this->assertFalse(Validator::make(['basic_defaults' => [$field => 'not-a-boolean']], $rules)->passes(), "basic_defaults.{$field} 불리언 아님");
        }

        foreach ([0 => false, 1 => true, 1440 => true, 1441 => false] as $value => $shouldPass) {
            $validator = Validator::make(['spam_security' => ['link_download_dedupe_minutes' => $value]], $rules);
            $this->assertSame($shouldPass, $validator->passes(), "spam_security.link_download_dedupe_minutes={$value}");
        }
    }

    /**
     * 생성 요청 전처리는 토글 문자열을 불리언으로 바꾸고, 보내지 않은 링크 설정은 환경설정 기본값(basic_defaults)으로 채운다.
     *
     * 기본값 개수를 출고값(2)과 다른 3 으로 두어, 전처리가 하드코딩 폴백이 아니라 환경설정을 읽는지 가른다.
     *
     * @scenario request=store_board
     *
     * @effects board_link_file_toggles_require_boolean
     *
     * @return void 반환값 없음
     */
    public function test_store_request_prepares_link_settings_defaults_and_casts(): void
    {
        config([
            'g7_settings.modules.sirsoft-board.basic_defaults.link_count' => 3,
            'g7_settings.modules.sirsoft-board.basic_defaults.use_file_description' => false,
        ]);

        $request = new StoreBoardRequest;
        $request->merge(['use_link' => 'on', 'show_download_count' => 'off']);

        $prepare = new \ReflectionMethod($request, 'prepareForValidation');
        $prepare->setAccessible(true);
        $prepare->invoke($request);

        $this->assertTrue($request->input('use_link'));
        $this->assertFalse($request->input('show_download_count'));
        $this->assertFalse($request->input('use_file_description'));
        $this->assertSame(3, $request->input('link_count'));
    }

    // ==========================================
    // 새글 모음·RSS 설정 (new_secret_visibility·use_rss·rss_include_content·rss_item_count)
    // ==========================================

    /**
     * 생성·수정 요청의 비밀글 표시 설정은 열거형 값만 받는다 (`title`·`hidden`).
     *
     * 모르는 문자열을 그대로 받으면 설정 화면이 그 값을 저장하고, 조회 쪽 판정이 기본 분기로
     * 떨어지면서 「목록에서 제외」로 둔 게시판의 비밀글이 제목째 노출될 수 있다.
     *
     * @scenario request=store_board
     *
     * @effects board_new_secret_visibility_enum_enforced
     *
     * @return void 반환값 없음
     */
    public function test_new_secret_visibility_accepts_only_enum_values(): void
    {
        $storeRules = (new StoreBoardRequest)->rules();
        $updateRules = $this->makeUpdateRequest()->rules();
        $data = $this->getValidStoreBoardData();

        foreach (['title' => true, 'hidden' => true, 'everything' => false] as $value => $shouldPass) {
            $store = Validator::make(array_merge($data, ['new_secret_visibility' => $value]), $storeRules);
            $this->assertSame($shouldPass, $store->passes(), "store new_secret_visibility={$value}");

            $update = Validator::make(['new_secret_visibility' => $value], $updateRules);
            $this->assertSame($shouldPass, $update->passes(), "update new_secret_visibility={$value}");
        }

        $this->assertTrue(
            Validator::make(array_merge($data, ['new_secret_visibility' => null]), $storeRules)->passes(),
            '비우면 환경설정 기본값을 쓴다 — null 은 통과한다'
        );
    }

    /**
     * RSS 사용·본문 포함은 불리언만, 항목 수는 1~100 만 받는다 (생성·수정 같은 규칙).
     *
     * @scenario request=update_board
     *
     * @effects board_rss_settings_bounds_enforced
     *
     * @return void 반환값 없음
     */
    public function test_rss_toggles_and_item_count_bounds(): void
    {
        $storeRules = (new StoreBoardRequest)->rules();
        $updateRules = $this->makeUpdateRequest()->rules();
        $data = $this->getValidStoreBoardData();

        foreach (['use_rss', 'rss_include_content'] as $field) {
            $this->assertTrue(Validator::make(array_merge($data, [$field => true]), $storeRules)->passes(), "store {$field}=true");
            $this->assertFalse(Validator::make(array_merge($data, [$field => 'not-a-boolean']), $storeRules)->passes(), "store {$field} 불리언 아님");
            $this->assertFalse(Validator::make([$field => 'not-a-boolean'], $updateRules)->passes(), "update {$field} 불리언 아님");
        }

        foreach ([0 => false, 1 => true, 100 => true, 101 => false, 'abc' => false] as $value => $shouldPass) {
            $store = Validator::make(array_merge($data, ['rss_item_count' => $value]), $storeRules);
            $this->assertSame($shouldPass, $store->passes(), "store rss_item_count={$value}");

            $update = Validator::make(['rss_item_count' => $value], $updateRules);
            $this->assertSame($shouldPass, $update->passes(), "update rss_item_count={$value}");
        }
    }

    /**
     * 환경설정 기본값의 새글 모음·RSS 값도 같은 범위다 — 보존 기간 0~3650(0 = 영구 보존),
     * 캐시 수명 0~86400, 통합 항목 상한 1~200.
     *
     * 보존 기간과 캐시 수명은 **0 을 받는다** — 각각 「영구 보존」과 「매번 확인」을 뜻하는 값이라
     * 1 이상으로 막으면 그 설정을 표현할 길이 없어진다.
     *
     * @scenario request=board_settings
     *
     * @effects board_new_rss_settings_bounds_enforced
     *
     * @return void 반환값 없음
     */
    public function test_settings_request_new_and_rss_rules(): void
    {
        $rules = (new StoreBoardSettingsRequest)->rules();

        foreach ([-1 => false, 0 => true, 90 => true, 3650 => true, 3651 => false] as $value => $shouldPass) {
            $validator = Validator::make(['basic_defaults' => ['new_retention_days' => $value]], $rules);
            $this->assertSame($shouldPass, $validator->passes(), "basic_defaults.new_retention_days={$value}");
        }

        foreach ([-1 => false, 0 => true, 600 => true, 86400 => true, 86401 => false] as $value => $shouldPass) {
            $validator = Validator::make(['basic_defaults' => ['rss_cache_ttl' => $value]], $rules);
            $this->assertSame($shouldPass, $validator->passes(), "basic_defaults.rss_cache_ttl={$value}");
        }

        foreach ([0 => false, 1 => true, 50 => true, 200 => true, 201 => false] as $value => $shouldPass) {
            $validator = Validator::make(['basic_defaults' => ['rss_feed_limit_total' => $value]], $rules);
            $this->assertSame($shouldPass, $validator->passes(), "basic_defaults.rss_feed_limit_total={$value}");
        }

        foreach ([0 => false, 1 => true, 100 => true, 101 => false] as $value => $shouldPass) {
            $validator = Validator::make(['basic_defaults' => ['rss_item_count' => $value]], $rules);
            $this->assertSame($shouldPass, $validator->passes(), "basic_defaults.rss_item_count={$value}");
        }

        foreach (['title' => true, 'hidden' => true, 'nope' => false] as $value => $shouldPass) {
            $validator = Validator::make(['basic_defaults' => ['new_secret_visibility' => $value]], $rules);
            $this->assertSame($shouldPass, $validator->passes(), "basic_defaults.new_secret_visibility={$value}");
        }

        foreach (['use_rss', 'rss_include_content'] as $field) {
            $this->assertTrue(Validator::make(['basic_defaults' => [$field => true]], $rules)->passes(), "basic_defaults.{$field}=true");
            $this->assertFalse(Validator::make(['basic_defaults' => [$field => 'not-a-boolean']], $rules)->passes(), "basic_defaults.{$field} 불리언 아님");
        }
    }

    /**
     * 생성 요청 전처리는 보내지 않은 새글 모음·RSS 값을 환경설정 기본값으로 채운다.
     *
     * 기본값을 출고값과 다르게 두어, 전처리가 하드코딩 폴백이 아니라 환경설정을 읽는지 가른다.
     *
     * @scenario request=store_board
     *
     * @effects board_new_rss_settings_bounds_enforced
     *
     * @return void 반환값 없음
     */
    public function test_store_request_prepares_new_and_rss_defaults(): void
    {
        config([
            'g7_settings.modules.sirsoft-board.basic_defaults.new_secret_visibility' => 'hidden',
            'g7_settings.modules.sirsoft-board.basic_defaults.use_rss' => true,
            'g7_settings.modules.sirsoft-board.basic_defaults.rss_include_content' => true,
            'g7_settings.modules.sirsoft-board.basic_defaults.rss_item_count' => 7,
        ]);

        $request = new StoreBoardRequest;

        $prepare = new \ReflectionMethod($request, 'prepareForValidation');
        $prepare->setAccessible(true);
        $prepare->invoke($request);

        $this->assertSame('hidden', $request->input('new_secret_visibility'));
        $this->assertTrue($request->input('use_rss'));
        $this->assertTrue($request->input('rss_include_content'));
        $this->assertSame(7, $request->input('rss_item_count'));
    }

    /**
     * Mockery 기대값을 정리하고 부모 정리를 수행합니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        try {
            \Mockery::close();
        } finally {
            parent::tearDown();
        }
    }
}
