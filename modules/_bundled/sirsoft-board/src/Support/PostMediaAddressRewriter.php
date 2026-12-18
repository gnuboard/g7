<?php

namespace Modules\Sirsoft\Board\Support;

/**
 * 본문 속 첨부·본문 미디어 주소를 다른 게시판 주소로 바꿉니다 (글 이동·복사).
 *
 * 첨부와 본문 미디어의 서빙 주소에는 게시판 슬러그와 파일 해시가 들어 있다(`/boards/{slug}/content-media/{hash}`·
 * `/boards/{slug}/attachment/{hash}`). 글이 다른 게시판으로 가면 본문에 저장된 주소도 함께 바꿔야 그림이 나온다.
 * 넘겨받은 해시(그 글 묶음이 가진 파일)의 주소만 바꾸고, 다른 글이나 다른 게시판의 파일을 가리키는 주소는 그대로 둔다.
 *
 * @since 1.3.3
 */
final class PostMediaAddressRewriter
{
    /**
     * 본문 속 주소를 바꿉니다.
     *
     * @param  string|null  $content  본문
     * @param  string  $fromSlug  원 게시판 슬러그
     * @param  string  $toSlug  대상 게시판 슬러그
     * @param  array<string, string>  $hashes  원본 해시 => 새 해시 (이동이면 같은 값)
     * @return string|null 바꾼 본문
     */
    public static function rewrite(?string $content, string $fromSlug, string $toSlug, array $hashes): ?string
    {
        if ($content === null || $hashes === [] || ! str_contains($content, '/boards/'.$fromSlug.'/')) {
            return $content;
        }

        $changed = [];
        $result = preg_replace_callback(
            '#(/boards/)'.preg_quote($fromSlug, '#').'(/(?:content-media|attachment)/)([A-Za-z0-9]{12})(?![A-Za-z0-9])#',
            function (array $m) use ($toSlug, $hashes, &$changed): string {
                if (! isset($hashes[$m[3]])) {
                    return $m[0];
                }
                $changed[$m[3]] = $hashes[$m[3]];

                return $m[1].$toSlug.$m[2].$hashes[$m[3]];
            },
            $content,
        ) ?? $content;

        // 정화기가 alt 없는 그림에 파일 해시를 alt 로 채운 경우 — 값 전체가 해시인 것만 새 해시로 맞춘다
        return preg_replace_callback(
            '/(\salt\s*=\s*)(["\'])([A-Za-z0-9]{12})\2/',
            fn (array $m) => isset($changed[$m[3]]) ? $m[1].$m[2].$changed[$m[3]].$m[2] : $m[0],
            $result,
        ) ?? $result;
    }
}
