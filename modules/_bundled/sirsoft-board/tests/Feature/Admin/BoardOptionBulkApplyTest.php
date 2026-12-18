<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Admin;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Services\BoardSettingsService;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * 게시판 설정 소항목의 환경설정 기본값·일괄 적용 테스트
 *
 * 검증 목적:
 * - 모듈 환경설정의 「게시판 기본값」으로 11개 키를 저장·조회할 수 있다
 * - 기본값 저장도 게시판 폼과 **같은 범위 검증**을 받는다(일괄 경로만 느슨해지지 않는다)
 * - 「기존 게시판에 일괄 적용」이 새 필드를 덮어쓴다
 * - 고른 필드만 덮고 고르지 않은 필드는 그대로다
 * - 일괄 적용도 범위 검증을 받는다
 */
#[Group('board')]
#[Group('admin')]
class BoardOptionBulkApplyTest extends BoardTestCase
{
    private User $adminWithUpdate;

    private Board $otherBoard;

    /**
     * 이 테스트가 쓰는 게시판 slug 를 돌려줍니다.
     *
     * @return string 게시판 slug
     */
    protected function getTestBoardSlug(): string
    {
        return 'bulk-apply-options';
    }

    /**
     * 이 테스트에 맞춘 게시판 속성을 반환합니다.
     *
     * @param  string  $slug  게시판 slug
     * @return array 게시판 속성
     */
    protected function getDefaultBoardAttributes(string $slug): array
    {
        return [
            'slug' => $slug,
            'name' => ['ko' => '일괄 적용 테스트 게시판', 'en' => 'Bulk Apply Board'],
            'is_active' => true,
            'secret_mode' => 'disabled',
            'blocked_keywords' => [],
            'use_list_view' => false,
            'use_signature' => false,
            'use_search' => true,
            'comment_lock_modify_count' => 0,
            'reply_order' => 'oldest',
        ];
    }

    /**
     * 테스트 환경을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->adminWithUpdate = $this->createAdminUser([
            'sirsoft-board.boards.read',
            'sirsoft-board.boards.update',
            'sirsoft-board.settings.read',
            'sirsoft-board.settings.update',
            'core.settings.read',
            'core.settings.update',
        ]);

        $this->otherBoard = Board::factory()->create([
            'slug' => 'bulk-apply-other',
            'name' => ['ko' => '일괄 적용 대조 게시판', 'en' => 'Bulk Apply Other'],
            'use_list_view' => false,
            'use_search' => true,
        ]);
    }

    /**
     * 환경설정 저장 요청을 보냅니다.
     *
     * @param  array<string, mixed>  $basicDefaults  basic_defaults 본문
     * @return TestResponse 응답
     */
    private function saveSettings(array $basicDefaults): TestResponse
    {
        return $this->actingAs($this->adminWithUpdate)->putJson(
            '/api/modules/sirsoft-board/admin/settings',
            ['basic_defaults' => $basicDefaults]
        );
    }

    /**
     * 일괄 적용 요청을 보냅니다.
     *
     * @param  array<int, string>  $fields  적용할 필드
     * @param  array<string, mixed>  $overrides  덮어쓸 값
     * @return TestResponse 응답
     */
    private function bulkApply(array $fields, array $overrides): TestResponse
    {
        return $this->actingAs($this->adminWithUpdate)->postJson(
            '/api/modules/sirsoft-board/admin/settings/bulk-apply',
            [
                'fields' => $fields,
                'apply_all' => true,
                'override_values' => $overrides,
            ]
        );
    }

    /**
     * 기본값으로 새 설정을 저장한다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=bulk_apply_01
     *
     * @effects bulk_apply_01
     */
    #[Test]
    public function 기본값으로_새_설정을_저장한다(): void
    {
        $this->saveSettings([
            'comment_lock_modify_count' => 5,
            'comment_lock_delete_count' => 7,
            'reply_order' => 'newest',
            'use_list_view' => true,
            'use_signature' => true,
            'use_ip_view' => true,
            'ip_view_mask_octets' => 3,
            'ip_view_targets' => ['post', 'comment'],
            'use_search' => false,
            'allow_post_template_choice' => true,
        ])->assertOk();

        $saved = app(BoardSettingsService::class)
            ->getSettings('basic_defaults');

        $this->assertSame(5, (int) $saved['comment_lock_modify_count']);
        $this->assertSame(7, (int) $saved['comment_lock_delete_count']);
        $this->assertSame('newest', $saved['reply_order']);
        $this->assertTrue((bool) $saved['use_list_view']);
        $this->assertTrue((bool) $saved['use_signature']);
        $this->assertSame(3, (int) $saved['ip_view_mask_octets']);
        $this->assertSame(['post', 'comment'], $saved['ip_view_targets']);
        $this->assertFalse((bool) $saved['use_search']);
        $this->assertTrue((bool) $saved['allow_post_template_choice']);
    }

    /**
     * 기본값 화면이 보내는 토글 문자열·숫자 문자열도 받는다 — 를 단정합니다.
     *
     * 환경설정 화면의 Toggle 컴포넌트는 "on"/"off" 를, 숫자 칸은 선행 0 이 붙은 문자열을 보낸다.
     * `StoreBoardSettingsRequest::prepareForValidation()` 의 두 목록에 새 필드가 빠지면
     * `boolean`·`integer` 규칙이 그 문자열을 거부해 **그 화면에서만** 저장이 422 가 된다
     * (같은 화면의 기존 토글 20개는 목록에 있어 통과하므로 증상이 새 칸에만 나타난다).
     * 선례: `BoardSettingsControllerTest::test_settings_request_saves_link_and_attachment_defaults`.
     *
     * @return void 반환값 없음
     *
     * @scenario case=bulk_apply_08
     *
     * @effects bulk_apply_08
     */
    #[Test]
    public function 기본값_화면이_보내는_토글_문자열도_받는다(): void
    {
        $this->saveSettings([
            'use_signature' => 'true',
            'use_ip_view' => 'on',
            'use_search' => 'off',
            'use_list_view' => 'true',
            'allow_post_template_choice' => 'off',
            'comment_lock_modify_count' => '003',
            'comment_lock_delete_count' => '0',
            'ip_view_mask_octets' => '02',
        ])->assertOk();

        $saved = app(BoardSettingsService::class)
            ->getSettings('basic_defaults');

        $this->assertTrue((bool) $saved['use_signature']);
        $this->assertTrue((bool) $saved['use_ip_view']);
        $this->assertFalse((bool) $saved['use_search']);
        $this->assertTrue((bool) $saved['use_list_view']);
        $this->assertFalse((bool) $saved['allow_post_template_choice']);
        $this->assertSame(3, (int) $saved['comment_lock_modify_count']);
        $this->assertSame(0, (int) $saved['comment_lock_delete_count']);
        $this->assertSame(2, (int) $saved['ip_view_mask_octets']);
    }

    /**
     * 새 게시판 등록 폼이 기본값의 하단 내용·IP 대상을 실어 온다 — 를 단정합니다.
     *
     * 생성 모드는 `reject(fn ($value) => is_array($value))` 로 배열 기본값을 모두 버리므로,
     * 다국어·배열 필드는 그 뒤에 **명시로** 다시 주입해야 한다(선례: `active_reaction_types`).
     * 주입이 빠지면 화면이 레이아웃 폴백을 그려 **보이는 값과 저장되는 값이 어긋난다**.
     *
     * @return void 반환값 없음
     *
     * @scenario case=bulk_apply_09
     *
     * @effects bulk_apply_09
     */
    #[Test]
    public function 새_게시판_등록_폼이_기본값의_하단_내용과_IP_대상을_실어_온다(): void
    {
        $this->saveSettings([
            'content_tail' => ['ko' => '사진 저작권에 주의해 주세요.', 'en' => 'Respect photo copyrights.'],
            'ip_view_targets' => ['post'],
        ])->assertOk();

        $response = $this->actingAs($this->adminWithUpdate)
            ->getJson('/api/modules/sirsoft-board/admin/boards/form-data');

        $response->assertOk();

        $this->assertSame('사진 저작권에 주의해 주세요.', $response->json('data.content_tail.ko'));
        $this->assertSame('Respect photo copyrights.', $response->json('data.content_tail.en'));
        // 운영자가 「글」 하나만 남겨 둔 기본값이 그대로 실려야 한다 — 레이아웃 폴백(셋 다 켬)이 아니다.
        $this->assertSame(['post'], $response->json('data.ip_view_targets'));
    }

    /**
     * 기본값 저장도 범위 검증을 받는다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=bulk_apply_02
     *
     * @effects bulk_apply_02
     */
    #[Test]
    public function 기본값_저장도_범위_검증을_받는다(): void
    {
        $this->saveSettings(['ip_view_mask_octets' => 9])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['basic_defaults.ip_view_mask_octets']);

        $this->saveSettings(['comment_lock_modify_count' => 99999])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['basic_defaults.comment_lock_modify_count']);

        $this->saveSettings(['reply_order' => 'bogus'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['basic_defaults.reply_order']);

        $this->saveSettings(['ip_view_targets' => ['post', 'bogus']])
            ->assertStatus(422);
    }

    /**
     * 일괄 적용이 새 필드를 모든 게시판에 덮어쓴다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=bulk_apply_03
     *
     * @effects bulk_apply_03
     */
    #[Test]
    public function 일괄_적용이_새_필드를_모든_게시판에_덮어쓴다(): void
    {
        $response = $this->bulkApply(
            ['use_list_view', 'use_signature', 'reply_order', 'comment_lock_modify_count', 'use_search', 'show_relocation_history'],
            [
                'use_list_view' => true,
                'use_signature' => true,
                'reply_order' => 'newest',
                'comment_lock_modify_count' => 4,
                'use_search' => false,
                'show_relocation_history' => true,
            ]
        );

        $response->assertOk();

        foreach ([$this->board->id, $this->otherBoard->id] as $boardId) {
            $row = DB::table('boards')->where('id', $boardId)->first();

            $this->assertSame(1, (int) $row->use_list_view, "게시판 {$boardId}: 아래 목록이 적용되지 않았다");
            $this->assertSame(1, (int) $row->use_signature);
            $this->assertSame('newest', $row->reply_order);
            $this->assertSame(4, (int) $row->comment_lock_modify_count);
            $this->assertSame(0, (int) $row->use_search);
            $this->assertSame(1, (int) $row->show_relocation_history);
        }
    }

    /**
     * 고르지 않은 필드는 그대로다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=bulk_apply_04
     *
     * @effects bulk_apply_04
     */
    #[Test]
    public function 고르지_않은_필드는_그대로다(): void
    {
        // 「서명만」 고른다 — 아래 목록·검색 포함은 건드리지 않는다
        $this->bulkApply(['use_signature'], [
            'use_signature' => true,
            // 보내도 고르지 않았으면 적용되지 않아야 한다
            'use_list_view' => true,
            'use_search' => false,
        ])->assertOk();

        $row = DB::table('boards')->where('id', $this->board->id)->first();

        $this->assertSame(1, (int) $row->use_signature, '고른 필드가 적용되지 않았다');
        $this->assertSame(0, (int) $row->use_list_view, '고르지 않은 필드가 덮였다');
        $this->assertSame(1, (int) $row->use_search, '고르지 않은 필드가 덮였다');
    }

    /**
     * 하단 내용도 일괄 적용된다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=bulk_apply_05
     *
     * @effects bulk_apply_05
     */
    #[Test]
    public function 하단_내용도_일괄_적용된다(): void
    {
        $this->bulkApply(['content_tail'], [
            'content_tail' => ['ko' => '일괄 하단 내용', 'en' => 'Bulk tail'],
        ])->assertOk();

        $stored = json_decode((string) DB::table('boards')->where('id', $this->board->id)->value('content_tail'), true);

        $this->assertSame('일괄 하단 내용', $stored['ko']);
    }

    /**
     * 일괄 적용도 범위 검증을 받는다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=bulk_apply_06
     *
     * @effects bulk_apply_06
     */
    #[Test]
    public function 일괄_적용도_범위_검증을_받는다(): void
    {
        // 일괄 경로만 느슨해지면 게시판 폼이 막는 값이 여기로 들어온다
        $this->bulkApply(['ip_view_mask_octets'], ['ip_view_mask_octets' => 9])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['override_values.ip_view_mask_octets']);

        $this->bulkApply(['comment_lock_delete_count'], ['comment_lock_delete_count' => 99999])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['override_values.comment_lock_delete_count']);

        $this->bulkApply(['reply_order'], ['reply_order' => 'bogus'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['override_values.reply_order']);
    }

    /**
     * 하단 내용도 게시판 폼과 같은 글자 수 제한을 받는다 — 를 단정합니다.
     *
     * 게시판 폼(Store/UpdateBoardRequest)은 로케일마다 500자까지만 받는다. 일괄 적용과 기본값 저장은
     * boards 컬럼·설정 파일에 직접 쓰는 경로라, 여기만 제한이 없으면 같은 칸인데 들어오는 문에 따라
     * 길이가 달라진다(2026-12-04 결정). 되돌리면(두 요청의 TranslatableField 를 빼면) 이 단정이 red 가 된다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=bulk_apply_10
     *
     * @effects bulk_apply_10
     */
    #[Test]
    public function 하단_내용도_게시판_폼과_같은_글자_수_제한을_받는다(): void
    {
        $tooLong = ['ko' => str_repeat('가', 501)];

        // 일괄 적용 경로
        $this->bulkApply(['content_tail'], ['content_tail' => $tooLong])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['override_values.content_tail']);

        // 기본값 저장 경로
        $this->saveSettings(['content_tail' => $tooLong])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['basic_defaults.content_tail']);

        // 경계값(500자)은 두 경로 모두 통과한다 — 제한을 과하게 조이지 않았는지 함께 본다
        $atLimit = ['ko' => str_repeat('가', 500)];

        $this->bulkApply(['content_tail'], ['content_tail' => $atLimit])->assertOk();
    }

    /**
     * 화이트리스트 밖 필드는 일괄 적용에서 거부된다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=bulk_apply_07
     *
     * @effects bulk_apply_07
     */
    #[Test]
    public function 화이트리스트_밖_필드는_일괄_적용에서_거부된다(): void
    {
        $this->bulkApply(['not_a_board_field'], [])->assertStatus(422);
    }
}
