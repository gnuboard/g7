<?php

namespace Modules\Sirsoft\Board\Tests\Feature;

require_once __DIR__.'/../ModuleTestCase.php';

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Board\Services\BoardSettingsService;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * 게시판 설정 소항목의 검증·저장·응답 테스트
 *
 * 검증 목적:
 * - 하단 내용(content_tail): 다국어 저장, 목록 응답은 현 언어 글자, 폼 응답은 다국어 원본
 * - 글 보기 아래 목록(use_list_view): 상세 응답의 게시판 묶음에 한 쪽 건수와 함께 실린다
 * - 새 설정이 **목록 묶음과 상세 묶음 두 곳 모두**에 실린다(키 위치가 갈려 있다)
 * - 검증 경계: 댓글 수 잠금 범위, IP 자리 수 1~3, 대상 배열 화이트리스트, reply_order
 * - 기본값 파일(defaults.json)의 11개 키가 **저장 파일이 있어도** 병합으로 채워진다
 *   (카테고리 1단계 array_merge — 그래서 백필 업그레이드 스텝이 필요하지 않다)
 */
#[Group('board')]
class BoardOptionSettingsTest extends BoardTestCase
{
    private User $member;

    private User $adminWithUpdate;

    /**
     * 이 테스트가 쓰는 게시판 slug 를 돌려줍니다.
     *
     * @return string 게시판 slug
     */
    protected function getTestBoardSlug(): string
    {
        return 'board-options';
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
            'name' => ['ko' => '설정 소항목 테스트 게시판', 'en' => 'Board Options Board'],
            'is_active' => true,
            'secret_mode' => 'disabled',
            'blocked_keywords' => [],
            'per_page' => 20,
            'per_page_mobile' => 15,
            'use_list_view' => false,
            'content_tail' => null,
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

        $this->member = $this->createUser();
        $this->adminWithUpdate = $this->createAdminUser([
            'sirsoft-board.boards.read',
            'sirsoft-board.boards.update',
        ]);

        $this->grantUserRolePermissions(['posts.read', 'posts.write']);
    }

    /**
     * 게시판 수정 요청을 보냅니다.
     *
     * @param  array<string, mixed>  $payload  본문
     * @return TestResponse 응답
     */
    private function updateBoard(array $payload): TestResponse
    {
        return $this->actingAs($this->adminWithUpdate)
            ->putJson("/api/modules/sirsoft-board/admin/boards/{$this->board->id}", $payload);
    }

    // ==========================================
    // 하단 내용 (묶음 F)
    // ==========================================

    /**
     * 하단 내용을 다국어로 저장한다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=option_response_01
     *
     * @effects option_response_01
     */
    #[Test]
    public function 하단_내용을_다국어로_저장한다(): void
    {
        $this->updateBoard([
            'content_tail' => ['ko' => '사진 저작권에 주의해 주세요.', 'en' => 'Mind photo copyrights.'],
        ])->assertOk();

        $stored = json_decode((string) DB::table('boards')->where('id', $this->board->id)->value('content_tail'), true);

        $this->assertSame('사진 저작권에 주의해 주세요.', $stored['ko']);
        $this->assertSame('Mind photo copyrights.', $stored['en']);
    }

    /**
     * 목록 응답에는 현 언어 하단 내용이 실린다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=option_response_02
     *
     * @effects option_response_02
     */
    #[Test]
    public function 목록_응답에는_현_언어_하단_내용이_실린다(): void
    {
        $this->updateBoardSettings([
            'content_tail' => ['ko' => '한국어 하단', 'en' => 'English tail'],
        ]);

        $this->createTestPost(['user_id' => $this->member->id, 'author_name' => null, 'title' => '글']);

        $response = $this->actingAs($this->member)
            ->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts");

        $response->assertOk();

        // 목록 응답의 게시판 묶음은 **요청 언어 글자**다(다국어 배열이 아니다).
        // 기대값은 모델의 로케일 폴백으로 뽑는다 — 글자를 박아 두면 시험 앱의 기본 로케일에
        // 따라 결과가 갈린다(요청 로케일은 미들웨어가 정하므로 setLocale 로는 바뀌지 않는다).
        $this->board->refresh();
        $expected = $this->board->getLocalizedContentTail();

        $this->assertContains($expected, ['한국어 하단', 'English tail']);
        $this->assertSame($expected, $response->json('data.board.content_tail'));
        $this->assertIsString($response->json('data.board.content_tail'));
    }

    /**
     * 하단 내용이 비면 빈 글자다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=option_response_03
     *
     * @effects option_response_03
     */
    #[Test]
    public function 하단_내용이_비면_빈_글자다(): void
    {
        $this->createTestPost(['user_id' => $this->member->id, 'author_name' => null, 'title' => '글']);

        $response = $this->actingAs($this->member)
            ->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts");

        $response->assertOk();
        $this->assertSame('', $response->json('data.board.content_tail'));
    }

    /**
     * 폼 응답에는 다국어 원본이 실린다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=option_response_04
     *
     * @effects option_response_04
     */
    #[Test]
    public function 폼_응답에는_다국어_원본이_실린다(): void
    {
        $this->updateBoardSettings([
            'content_tail' => ['ko' => '한국어 하단', 'en' => 'English tail'],
        ]);

        $response = $this->actingAs($this->adminWithUpdate)
            ->getJson("/api/modules/sirsoft-board/admin/boards/form-data?board_slug={$this->board->slug}");

        $response->assertOk();
        $this->assertSame('한국어 하단', $response->json('data.content_tail.ko'));
        $this->assertSame('English tail', $response->json('data.content_tail.en'));
    }

    // ==========================================
    // 글 보기 아래 목록 (묶음 D)
    // ==========================================

    /**
     * 상세 응답의 게시판 묶음에 아래 목록 설정과 한 쪽 건수가 실린다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=option_response_05
     *
     * @effects option_response_05
     */
    #[Test]
    public function 상세_응답의_게시판_묶음에_아래_목록_설정과_한_쪽_건수가_실린다(): void
    {
        $this->updateBoardSettings([
            'use_list_view' => true,
            'per_page' => 25,
            'per_page_mobile' => 12,
        ]);

        $postId = $this->createTestPost(['user_id' => $this->member->id, 'author_name' => null, 'title' => '글']);

        $response = $this->actingAs($this->member)
            ->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}");

        $response->assertOk();
        $this->assertTrue($response->json('data.board.use_list_view'));
        $this->assertSame(25, $response->json('data.board.per_page'));
        $this->assertSame(12, $response->json('data.board.per_page_mobile'));
    }

    /**
     * 아래 목록이 꺼지면 상세 응답의 조건이 거짓이다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=option_response_06
     *
     * @effects option_response_06
     */
    #[Test]
    public function 아래_목록이_꺼지면_상세_응답의_조건이_거짓이다(): void
    {
        $postId = $this->createTestPost(['user_id' => $this->member->id, 'author_name' => null, 'title' => '글']);

        $response = $this->actingAs($this->member)
            ->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}");

        $response->assertOk();
        $this->assertFalse($response->json('data.board.use_list_view'));
    }

    /**
     * 새 설정은 목록 묶음과 상세 묶음 두 곳 모두에 실린다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=option_response_07
     *
     * @effects option_response_07
     */
    #[Test]
    public function 새_설정은_목록_묶음과_상세_묶음_두_곳_모두에_실린다(): void
    {
        // 설정이 응답에 실리는 자리가 목록(settings 하위)과 상세(게시판 묶음 직속)로 갈려 있다 —
        // 한쪽만 넣으면 그 화면에서만 조용히 꺼진다.
        $this->updateBoardSettings([
            'use_list_view' => true,
            'comment_lock_modify_count' => 3,
            'comment_lock_delete_count' => 4,
        ]);

        $postId = $this->createTestPost(['user_id' => $this->member->id, 'author_name' => null, 'title' => '글']);

        // 목록 응답 — settings 하위
        $list = $this->actingAs($this->member)
            ->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts");
        $list->assertOk();
        $this->assertTrue($list->json('data.board.settings.use_list_view'));
        $this->assertSame(3, $list->json('data.board.settings.comment_lock_modify_count'));
        $this->assertSame(4, $list->json('data.board.settings.comment_lock_delete_count'));

        // 상세 응답 — 게시판 묶음 직속
        $show = $this->actingAs($this->member)
            ->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}");
        $show->assertOk();
        $this->assertTrue($show->json('data.board.use_list_view'));
        $this->assertSame(3, $show->json('data.board.comment_lock_modify_count'));
        $this->assertSame(4, $show->json('data.board.comment_lock_delete_count'));
    }

    // ==========================================
    // 검증 경계 (묶음 I)
    // ==========================================

    /**
     * 댓글 수 잠금은 0 이상 1000 이하다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=option_response_08
     *
     * @effects option_response_08
     */
    #[Test]
    public function 댓글_수_잠금은_0_이상_1000_이하다(): void
    {
        $this->updateBoard(['comment_lock_modify_count' => 0])->assertOk();
        $this->updateBoard(['comment_lock_modify_count' => 1000])->assertOk();

        $this->updateBoard(['comment_lock_modify_count' => -1])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['comment_lock_modify_count']);

        $this->updateBoard(['comment_lock_delete_count' => 1001])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['comment_lock_delete_count']);
    }

    /**
     * IP 가릴 자리 수는 1 이상 3 이하다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=option_response_09
     *
     * @effects option_response_09
     */
    #[Test]
    public function IP_가릴_자리_수는_1_이상_3_이하다(): void
    {
        $this->updateBoard(['ip_view_mask_octets' => 1])->assertOk();
        $this->updateBoard(['ip_view_mask_octets' => 3])->assertOk();

        $this->updateBoard(['ip_view_mask_octets' => 0])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ip_view_mask_octets']);

        $this->updateBoard(['ip_view_mask_octets' => 4])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ip_view_mask_octets']);
    }

    /**
     * IP 대상은 화이트리스트 안의 값만 받는다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=option_response_10
     *
     * @effects option_response_10
     */
    #[Test]
    public function IP_대상은_화이트리스트_안의_값만_받는다(): void
    {
        $this->updateBoard(['ip_view_targets' => ['post', 'comment']])->assertOk();

        $this->updateBoard(['ip_view_targets' => ['post', 'bogus']])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ip_view_targets.1']);
    }

    /**
     * IP 대상은 중복을 받지 않는다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=option_response_11
     *
     * @effects option_response_11
     */
    #[Test]
    public function IP_대상은_중복을_받지_않는다(): void
    {
        $this->updateBoard(['ip_view_targets' => ['post', 'post']])
            ->assertStatus(422);
    }

    /**
     * 답변 순서는 화이트리스트 안의 값만 받는다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=option_response_12
     *
     * @effects option_response_12
     */
    #[Test]
    public function 답변_순서는_화이트리스트_안의_값만_받는다(): void
    {
        $this->updateBoard(['reply_order' => 'newest'])->assertOk();
        $this->updateBoard(['reply_order' => 'oldest'])->assertOk();

        $this->updateBoard(['reply_order' => 'bogus'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['reply_order']);
    }

    /**
     * 토글은 불리언으로 저장된다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=option_response_13
     *
     * @effects option_response_13
     */
    #[Test]
    public function 토글은_불리언으로_저장된다(): void
    {
        $this->updateBoard([
            'use_list_view' => true,
            'use_signature' => true,
            'use_ip_view' => true,
            'use_search' => false,
            'show_relocation_history' => true,
            'allow_post_template_choice' => true,
        ])->assertOk();

        $row = DB::table('boards')->where('id', $this->board->id)->first();

        $this->assertSame(1, (int) $row->use_list_view);
        $this->assertSame(1, (int) $row->use_signature);
        $this->assertSame(1, (int) $row->use_ip_view);
        $this->assertSame(0, (int) $row->use_search);
        $this->assertSame(1, (int) $row->show_relocation_history);
        $this->assertSame(1, (int) $row->allow_post_template_choice);
    }

    // ==========================================
    // 기본값 병합 (묶음 I — 백필 스텝 불필요 근거)
    // ==========================================

    /**
     * 기본값 파일에 12개 키가 모두 있다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=option_response_14
     *
     * @effects option_response_14
     */
    #[Test]
    public function 기본값_파일에_12개_키가_모두_있다(): void
    {
        $defaults = json_decode(
            (string) file_get_contents(__DIR__.'/../../config/settings/defaults.json'),
            true
        );

        $basic = $defaults['defaults']['basic_defaults'] ?? [];

        foreach ([
            'comment_lock_modify_count', 'comment_lock_delete_count', 'reply_order',
            'use_list_view', 'use_signature', 'content_tail',
            'use_ip_view', 'ip_view_mask_octets', 'ip_view_targets',
            'use_search', 'show_relocation_history', 'allow_post_template_choice',
        ] as $key) {
            $this->assertArrayHasKey($key, $basic, "기본값 파일에 {$key} 가 없다");
        }

        // use_search 만 기본 true — 나머지 토글은 꺼짐(기존 동작 유지)
        $this->assertTrue($basic['use_search']);
        $this->assertFalse($basic['use_list_view']);
        $this->assertFalse($basic['use_signature']);
        $this->assertFalse($basic['use_ip_view']);
        $this->assertFalse($basic['show_relocation_history'], '이동·복사 기록 표시는 꺼짐이 기본이다');
        $this->assertFalse($basic['allow_post_template_choice']);
        $this->assertSame('oldest', $basic['reply_order']);
        $this->assertSame(2, $basic['ip_view_mask_octets']);
        $this->assertSame(['post', 'reply', 'comment'], $basic['ip_view_targets']);
        $this->assertSame(0, $basic['comment_lock_modify_count']);
        $this->assertSame(0, $basic['comment_lock_delete_count']);
    }

    /**
     * 저장 파일이 새 키를 몰라도 병합으로 채워진다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=option_response_15
     *
     * @effects option_response_15
     */
    #[Test]
    public function 저장_파일이_새_키를_몰라도_병합으로_채워진다(): void
    {
        // 기존 사이트는 basic_defaults 를 통째로 저장해 두었다. 카테고리 병합은
        // array_merge($categoryDefaults, $savedSettings) 1단계라 **직속 새 키**는 defaults 에서
        // 채워진다 — 그래서 이 11개에는 백필 업그레이드 스텝이 필요하지 않다.
        // (중첩 배열 안의 새 키는 채워지지 않는다 — 1.3.2 의 기본 권한 백필이 그 경우다.)
        $service = app(BoardSettingsService::class);

        // 카테고리 통째 저장 — 새 키를 모르는 옛 저장 본문을 재현한다
        $service->setSetting('basic_defaults', [
            'per_page' => 33,
            'use_comment' => true,
        ]);

        $merged = $service->getSettings('basic_defaults');

        $this->assertSame(33, $merged['per_page'], '저장값이 기본값에 덮였다');
        $this->assertTrue($merged['use_search'], '새 키가 병합되지 않았다');
        $this->assertSame('oldest', $merged['reply_order']);
        $this->assertSame(0, $merged['comment_lock_modify_count']);
        $this->assertSame(['post', 'reply', 'comment'], $merged['ip_view_targets']);
    }
}
