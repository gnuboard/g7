<?php

namespace Modules\Sirsoft\Board\Support;

use App\Analytics\IpAddress;
use Modules\Sirsoft\Board\Models\Board;

/**
 * 글·답변글·댓글의 작성 IP 를 이 요청에 보일지, 보이면 어떤 모양으로 보일지 판정합니다.
 *
 * 종전에는 같은 판정이 글(`PostResource` 의 private 메서드)과 댓글(`CommentResource` 의 인라인
 * 삼항)에 따로 있었습니다 — 한쪽만 고치면 댓글 IP 가 조용히 누락됩니다. 두 리소스가 이 한 자리를
 * 부르게 해 「어떤 상태에서 IP 가 보이는가」가 갈리지 않게 합니다.
 *
 * 규칙
 * - 관리 권한자(`admin.manage`)는 종전처럼 **원본**을 본다(설정과 무관).
 * - 그 밖의 요청은 게시판 설정 「글쓴이 IP 보이기」가 켜지고 그 자리(글·답변글·댓글)가
 *   대상에 들어갈 때만 **가려진 값**을 본다. 비로그인도 포함된다.
 * - 아니면 `null` — 화면은 값이 있을 때만 그린다.
 *
 * 가리는 일 자체는 코어 유틸 [IpAddress::mask()](app/Analytics/IpAddress.php) 가 한다. 이 클래스는
 * 그 결과의 `0` 자리를 `*` 로 바꿔 「가려졌다」가 눈에 보이게만 한다(`203.0.113.45` 는 뒤 두 자리가
 * 0 으로 가려진 뒤 `203.0.*.*` 로 보인다) — 0 으로 남기면 운영자가 실제 주소로 읽는다.
 */
class BoardIpView
{
    /**
     * IP 를 보일 자리 — 원글
     */
    public const TARGET_POST = 'post';

    /**
     * IP 를 보일 자리 — 답변글 (depth > 0)
     */
    public const TARGET_REPLY = 'reply';

    /**
     * IP 를 보일 자리 — 댓글
     */
    public const TARGET_COMMENT = 'comment';

    /**
     * 이 요청에 보일 IP 문자열을 반환합니다.
     *
     * @param  Board|null  $board  게시판 (없으면 보이지 않는다)
     * @param  string|null  $ip  저장된 작성 IP
     * @param  string  $target  보일 자리 (post|reply|comment)
     * @param  bool  $hasManage  요청자가 게시판 관리 권한을 가졌는지
     * @return string|null 보일 IP (관리 권한자는 원본, 설정이 켜지면 가려진 값, 아니면 null)
     */
    public static function visibleFor(?Board $board, ?string $ip, string $target, bool $hasManage): ?string
    {
        if ($ip === null || $ip === '') {
            return null;
        }

        // 관리 권한자는 종전 동작 그대로 — 원본을 본다.
        if ($hasManage) {
            return $ip;
        }

        if ($board === null || ! $board->use_ip_view) {
            return null;
        }

        if (! in_array($target, $board->ipViewTargets(), true)) {
            return null;
        }

        // 가릴 자리 수는 1~3 — 코어 유틸의 상한이다(IPv4 는 옥텟, IPv6 는 16비트 블록).
        $octets = max(1, min(3, (int) ($board->ip_view_mask_octets ?? 2)));

        $masked = IpAddress::mask($ip, $octets);

        // 형식이 깨진 값(저장 당시 비정상 입력·보유기간 파기 중간 상태)은 아무것도 보이지 않는다 —
        // 가리지 못한 값을 그대로 내보내면 설정을 켠 것만으로 원본이 새어 나간다.
        if ($masked === null) {
            return null;
        }

        return self::starMaskedParts($masked, $octets);
    }

    /**
     * 가려진 자리의 `0` 을 `*` 로 바꿉니다.
     *
     * IPv4 는 뒤에서부터 $octets 개 옥텟, IPv6 는 같은 수의 블록이 대상입니다.
     * 코어 유틸이 돌려준 값의 **뒤쪽 자리만** 바꿔, 원래 주소에 들어 있던 0 을 건드리지 않습니다.
     *
     * @param  string  $masked  코어 유틸이 가린 IP
     * @param  int  $octets  가린 자리 수
     * @return string 가린 자리가 `*` 인 IP
     */
    private static function starMaskedParts(string $masked, int $octets): string
    {
        if (str_contains($masked, ':')) {
            // IPv6 — inet_ntop 이 연속 0 블록을 `::` 로 줄이므로 전개한 뒤 뒤쪽 블록만 바꾼다.
            $binary = IpAddress::toBinary($masked);

            if ($binary === null || strlen($binary) !== 16) {
                return $masked;
            }

            $blocks = array_map(
                fn ($pair) => sprintf('%x', (ord($pair[0]) << 8) | ord($pair[1])),
                str_split($binary, 2)
            );

            $clear = min($octets, 7);

            for ($i = 8 - $clear; $i < 8; $i++) {
                $blocks[$i] = '*';
            }

            return implode(':', $blocks);
        }

        $parts = explode('.', $masked);

        if (count($parts) !== 4) {
            return $masked;
        }

        $clear = min($octets, 3);

        for ($i = 4 - $clear; $i < 4; $i++) {
            $parts[$i] = '*';
        }

        return implode('.', $parts);
    }
}
