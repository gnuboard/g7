<?php

namespace App\Extension\Vendor;

/**
 * composer 실행 출력에서 운영자에게 보일 실패 사유를 추립니다.
 *
 * 서버에 깔린 composer 가 PHP 보다 오래되면 실행할 때마다 `Deprecation Notice:` 가 수십 줄 나온다.
 * 그대로 화면에 실으면 실제 사유(출력 끝의 한두 줄)가 묻힌다. 전문은 로그·실패 리포트에 남기고
 * 화면에는 이 요약만 싣는다.
 */
final class ComposerOutput
{
    /**
     * 화면에 실을 기본 줄 수.
     */
    public const DEFAULT_MAX_LINES = 30;

    /**
     * 폐기 예고 줄을 걷어내고 끝부분만 남긴 실패 사유를 돌려줍니다.
     *
     * 걷어내고 남는 줄이 없으면 원문을 그대로 돌려준다 — 사유가 사라진 빈 메시지를 만들지 않는다.
     *
     * @param  string  $output  composer 실행 출력 전문
     * @param  int  $maxLines  남길 최대 줄 수 (끝에서부터)
     * @return string 추린 실패 사유
     */
    public static function summarize(string $output, int $maxLines = self::DEFAULT_MAX_LINES): string
    {
        $lines = preg_split('/\r\n|\r|\n/', $output) ?: [];

        $kept = [];
        foreach ($lines as $line) {
            if (preg_match('/^\s*(?:PHP\s+)?(?:Deprecation Notice|Deprecated):/', $line) === 1) {
                continue;
            }
            $kept[] = rtrim($line);
        }

        // 앞뒤 빈 줄과 연속된 빈 줄을 정리한다 (걷어낸 자리에 빈 줄만 남는다)
        $compact = [];
        foreach ($kept as $line) {
            if ($line === '' && ($compact === [] || end($compact) === '')) {
                continue;
            }
            $compact[] = $line;
        }
        while ($compact !== [] && end($compact) === '') {
            array_pop($compact);
        }

        if ($compact === []) {
            return $output;
        }

        if (count($compact) > $maxLines) {
            $compact = array_slice($compact, -$maxLines);
        }

        return implode("\n", $compact);
    }
}
