<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNhnkcp\Tests\Unit\Support;

use Plugins\Sirsoft\PayNhnkcp\Support\KcpText;
use Plugins\Sirsoft\PayNhnkcp\Tests\PluginTestCase;

/**
 * KCP 로 보내는 자유 문자열 정리 — 표준결제 연동가이드 v1.0.2 규칙(상품명 100Byte, 금지 문자).
 *
 * 시나리오 매니페스트: `tests/scenarios/kcp-guide-conformance.yaml`
 */
class KcpTextTest extends PluginTestCase
{
    /**
     * 금지 문자는 공백으로 바꾸고 탭 같은 제어문자는 지운다.
     *
     * @scenario rule=forbidden_chars
     *
     * @effects good_name_strips_forbidden_chars
     *
     * @return void 반환값 없음
     */
    public function test_good_name_replaces_forbidden_and_control_characters(): void
    {
        $this->assertSame('A B C D E F G H I JK', KcpText::goodName("A,B&C;D\\E|F'G\"H<I>J\tK"));
        $this->assertSame('줄 바꿈', KcpText::goodName("  줄\n바꿈  "));
    }

    /**
     * 100 바이트를 넘으면 UTF-8 글자 경계에서 자른다 — 글자 수가 아니라 바이트다.
     *
     * @scenario rule=byte_limit
     *
     * @effects good_name_is_cut_at_100_bytes
     *
     * @return void 반환값 없음
     */
    public function test_good_name_is_cut_at_100_bytes_on_a_character_boundary(): void
    {
        $name = KcpText::goodName(str_repeat('가', 40));

        $this->assertSame(99, strlen($name));
        $this->assertSame(str_repeat('가', 33), $name);
        $this->assertTrue(mb_check_encoding($name, 'UTF-8'));
        $this->assertSame(str_repeat('A', 100), KcpText::goodName(str_repeat('A', 120)));
        $this->assertSame($name, KcpText::goodName($name), '두 번 거쳐도 같은 값');
    }

    /**
     * 휴대폰 결제 회원 식별값은 금지 문자 없이 20 바이트 안이다.
     *
     * @scenario rule=shop_user_id
     *
     * @effects shop_user_id_fits_20_bytes
     *
     * @return void 반환값 없음
     */
    public function test_shop_user_id_fits_20_bytes(): void
    {
        $this->assertSame('20261104-0309491566', KcpText::shopUserId('20261104-0309491566'));
        $this->assertSame(20, strlen(KcpText::shopUserId(str_repeat('9', 30))));
    }
}
