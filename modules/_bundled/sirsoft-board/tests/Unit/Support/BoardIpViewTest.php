<?php

namespace Modules\Sirsoft\Board\Tests\Unit\Support;

// ModuleTestCase 수동 로드 (autoload 전에 로드 필요)
require_once __DIR__.'/../../ModuleTestCase.php';

use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Support\BoardIpView;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * 글쓴이 IP 노출 판정(BoardIpView) 단위 테스트
 *
 * 검증 목적:
 * - 관리 권한자는 설정과 무관하게 원본을 본다
 * - 설정이 꺼지면 누구에게도 보이지 않는다(null)
 * - 가릴 자리 수 1·2·3 이 IPv4 옥텟·IPv6 블록에 그대로 걸린다
 * - 대상 목록에 없는 자리는 보이지 않는다
 * - 형식이 깨진 값은 null (가리지 못한 원본이 새지 않는다)
 *
 * DB 를 쓰지 않는다 — 게시판은 저장하지 않은 모델 인스턴스로 만든다.
 */
#[Group('board')]
class BoardIpViewTest extends ModuleTestCase
{
    /**
     * 설정만 가진 게시판 인스턴스를 만듭니다 (저장하지 않음).
     *
     * @param  array<string, mixed>  $attributes  설정
     * @return Board 게시판
     */
    private function board(array $attributes = []): Board
    {
        $board = new Board;
        $board->forceFill(array_merge([
            'use_ip_view' => true,
            'ip_view_mask_octets' => 2,
            'ip_view_targets' => ['post', 'reply', 'comment'],
        ], $attributes));

        return $board;
    }

    /**
     * 관리 권한자는 설정이 꺼져 있어도 원본을 본다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=ipview_unit_01
     *
     * @effects ipview_unit_01
     */
    #[Test]
    public function 관리_권한자는_설정이_꺼져_있어도_원본을_본다(): void
    {
        $board = $this->board(['use_ip_view' => false]);

        $this->assertSame(
            '203.0.113.7',
            BoardIpView::visibleFor($board, '203.0.113.7', BoardIpView::TARGET_POST, hasManage: true)
        );
    }

    /**
     * 설정이 꺼지면 일반 사용자에게는 보이지 않는다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=ipview_unit_02
     *
     * @effects ipview_unit_02
     */
    #[Test]
    public function 설정이_꺼지면_일반_사용자에게는_보이지_않는다(): void
    {
        $board = $this->board(['use_ip_view' => false]);

        $this->assertNull(
            BoardIpView::visibleFor($board, '203.0.113.7', BoardIpView::TARGET_POST, hasManage: false)
        );
    }

    /**
     * 가릴 자리 수가 2 면 뒤 두 옥텟이 별표다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=ipview_unit_03
     *
     * @effects ipview_unit_03
     */
    #[Test]
    public function 가릴_자리_수가_2_면_뒤_두_옥텟이_별표다(): void
    {
        $board = $this->board(['ip_view_mask_octets' => 2]);

        $this->assertSame(
            '203.0.*.*',
            BoardIpView::visibleFor($board, '203.0.113.7', BoardIpView::TARGET_POST, hasManage: false)
        );
    }

    /**
     * 가릴 자리 수가 1 이면 뒤 한 옥텟만 별표다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=ipview_unit_04
     *
     * @effects ipview_unit_04
     */
    #[Test]
    public function 가릴_자리_수가_1_이면_뒤_한_옥텟만_별표다(): void
    {
        $board = $this->board(['ip_view_mask_octets' => 1]);

        $this->assertSame(
            '203.0.113.*',
            BoardIpView::visibleFor($board, '203.0.113.7', BoardIpView::TARGET_POST, hasManage: false)
        );
    }

    /**
     * 가릴 자리 수가 3 이면 뒤 세 옥텟이 별표다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=ipview_unit_05
     *
     * @effects ipview_unit_05
     */
    #[Test]
    public function 가릴_자리_수가_3_이면_뒤_세_옥텟이_별표다(): void
    {
        $board = $this->board(['ip_view_mask_octets' => 3]);

        $this->assertSame(
            '203.*.*.*',
            BoardIpView::visibleFor($board, '203.0.113.7', BoardIpView::TARGET_POST, hasManage: false)
        );
    }

    /**
     * 범위를 벗어난 자리 수는 1에서 3으로 좁혀진다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=ipview_unit_06
     *
     * @effects ipview_unit_06
     */
    #[Test]
    public function 범위를_벗어난_자리_수는_1에서_3으로_좁혀진다(): void
    {
        // 저장 단계가 1~3 으로 막지만, 과거 데이터·직접 수정으로 벗어난 값이 들어와도
        // 가리지 않은 주소가 나가지 않아야 한다.
        $this->assertSame(
            '203.0.113.*',
            BoardIpView::visibleFor($this->board(['ip_view_mask_octets' => 0]), '203.0.113.7', BoardIpView::TARGET_POST, hasManage: false)
        );

        $this->assertSame(
            '203.*.*.*',
            BoardIpView::visibleFor($this->board(['ip_view_mask_octets' => 9]), '203.0.113.7', BoardIpView::TARGET_POST, hasManage: false)
        );
    }

    /**
     * IPv6 는 뒤쪽 블록이 별표다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=ipview_unit_07
     *
     * @effects ipview_unit_07
     */
    #[Test]
    public function IPv6_는_뒤쪽_블록이_별표다(): void
    {
        $masked = BoardIpView::visibleFor(
            $this->board(['ip_view_mask_octets' => 2]),
            '2001:db8:85a3:8d3:1319:8a2e:370:7348',
            BoardIpView::TARGET_POST,
            hasManage: false
        );

        $this->assertIsString($masked);
        // 블록 8개 중 뒤 2개가 별표
        $this->assertSame(['2001', 'db8', '85a3', '8d3', '1319', '8a2e', '*', '*'], explode(':', $masked));
    }

    /**
     * 대상에 없는 자리는 보이지 않는다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=ipview_unit_08
     *
     * @effects ipview_unit_08
     */
    #[Test]
    public function 대상에_없는_자리는_보이지_않는다(): void
    {
        $board = $this->board(['ip_view_targets' => ['post', 'reply']]);

        $this->assertNotNull(BoardIpView::visibleFor($board, '203.0.113.7', BoardIpView::TARGET_POST, hasManage: false));
        $this->assertNotNull(BoardIpView::visibleFor($board, '203.0.113.7', BoardIpView::TARGET_REPLY, hasManage: false));
        $this->assertNull(BoardIpView::visibleFor($board, '203.0.113.7', BoardIpView::TARGET_COMMENT, hasManage: false));
    }

    /**
     * 대상 목록이 NULL 이면 셋 다 켠 것으로 본다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=ipview_unit_09
     *
     * @effects ipview_unit_09
     */
    #[Test]
    public function 대상_목록이_NULL_이면_셋_다_켠_것으로_본다(): void
    {
        // 마이그레이션 직후·기본값 미주입 상태에서 표시 토글만 켠 운영자가
        // 아무것도 보이지 않는 상태에 빠지지 않게 한다.
        $board = $this->board(['ip_view_targets' => null]);

        foreach ([BoardIpView::TARGET_POST, BoardIpView::TARGET_REPLY, BoardIpView::TARGET_COMMENT] as $target) {
            $this->assertNotNull(BoardIpView::visibleFor($board, '203.0.113.7', $target, hasManage: false));
        }
    }

    /**
     * 형식이 깨진 값과 빈 값은 보이지 않는다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=ipview_unit_10
     *
     * @effects ipview_unit_10
     */
    #[Test]
    public function 형식이_깨진_값과_빈_값은_보이지_않는다(): void
    {
        $board = $this->board();

        $this->assertNull(BoardIpView::visibleFor($board, 'not-an-ip', BoardIpView::TARGET_POST, hasManage: false));
        $this->assertNull(BoardIpView::visibleFor($board, '', BoardIpView::TARGET_POST, hasManage: false));
        $this->assertNull(BoardIpView::visibleFor($board, null, BoardIpView::TARGET_POST, hasManage: false));
    }

    /**
     * 게시판이 없으면 일반 사용자에게는 보이지 않는다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=ipview_unit_11
     *
     * @effects ipview_unit_11
     */
    #[Test]
    public function 게시판이_없으면_일반_사용자에게는_보이지_않는다(): void
    {
        $this->assertNull(BoardIpView::visibleFor(null, '203.0.113.7', BoardIpView::TARGET_POST, hasManage: false));
        // 관리 권한자는 게시판 없이도 원본을 본다(관리자 화면이 게시판을 싣지 않는 경로 보호)
        $this->assertSame('203.0.113.7', BoardIpView::visibleFor(null, '203.0.113.7', BoardIpView::TARGET_POST, hasManage: true));
    }

    /**
     * 가린 값은 원본과 다르다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=ipview_unit_12
     *
     * @effects ipview_unit_12
     */
    #[Test]
    public function 가린_값은_원본과_다르다(): void
    {
        // 「마스킹했다」가 응답에서 실제로 확인되는지 — 원본이 그대로 나가면 이 단정이 깨진다
        $original = '203.0.113.7';
        $masked = BoardIpView::visibleFor($this->board(), $original, BoardIpView::TARGET_POST, hasManage: false);

        $this->assertNotSame($original, $masked);
        $this->assertStringContainsString('*', (string) $masked);
    }
}
