<?php

namespace Modules\Sirsoft\Board\Support;

use App\Support\Content\ContentHtmlPolicy;

/**
 * HTML 양식 본문을 저장 전에 거르는 한 자리.
 *
 * 양식 본문은 운영자가 넣고 **회원 글쓰기 화면의 본문에 그대로 깔립니다**. 그래서 양식에 스크립트가
 * 들어가면 그 게시판에 글을 쓰는 모든 사람의 화면에서 실행될 수 있습니다 — 저장 단계에서 겁니다.
 *
 * 규칙은 코어 「본문 콘텐츠」 저장 규칙([ContentHtmlPolicy::forStorage()](app/Support/Content/ContentHtmlPolicy.php))을
 * 그대로 씁니다.
 * - `finalize($html, 'store')`: 이벤트·`javascript:` 속성 제거, 후보 태그 속성 허용 목록, 출처가 어긋난 미디어 제거
 * - 거절 태그(`ContentHtmlPolicy::REJECTED_CUSTOM_TAGS` — script·iframe·form 류)는 **내용째** 제거
 *
 * DOM 순회만 쓰므로 외부 정화 라이브러리에 의존하지 않습니다 — 게시판 모듈은 그 라이브러리를
 * 번들하지 않습니다(이 모듈에 composer 의존성을 새로 더하지 않는다는 제약).
 */
class PostTemplateHtml
{
    /**
     * HTML 양식 본문을 저장형으로 거릅니다.
     *
     * 일반 글자(text) 양식은 이 메서드를 거치지 않습니다 — 글자 그대로 본문에 들어가고,
     * 화면이 글자로 그립니다(태그가 실행되지 않습니다).
     *
     * @param  string  $html  운영자가 넣은 HTML
     * @return string 거른 HTML
     */
    public static function sanitize(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $html = self::stripRejectedTags($html);

        return ContentHtmlPolicy::forStorage()->finalize($html, 'store');
    }

    /**
     * 코어가 어떤 설정에서도 허용하지 않는 태그를 내용째 지웁니다.
     *
     * `<script>alert(1)</script>` 처럼 태그 안쪽까지 지워야 의미가 있는 것들이라
     * 태그만 벗기지 않고 요소를 통째로 제거합니다.
     *
     * @param  string  $html  HTML
     * @return string 거절 태그가 빠진 HTML
     */
    private static function stripRejectedTags(string $html): string
    {
        if (! class_exists(\DOMDocument::class)) {
            // DOM 확장이 없는 환경에서는 거르지 못한 값을 저장하지 않는다 — 원문을 그대로 두면
            // 「걸렀다」는 약속이 조용히 깨진다.
            return strip_tags($html);
        }

        $document = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);

        try {
            $loaded = $document->loadHTML(
                '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body><div id="g7-tpl">'.$html.'</div></body></html>',
                LIBXML_NOERROR | LIBXML_NOWARNING
            );

            if (! $loaded) {
                return strip_tags($html);
            }

            $root = $document->getElementById('g7-tpl');

            if (! $root) {
                return strip_tags($html);
            }

            // 순회 중 제거하면 살아 있는 NodeList 가 어긋나므로 먼저 모아 둔다.
            $elements = [];
            foreach ($root->getElementsByTagName('*') as $element) {
                $elements[] = $element;
            }

            foreach ($elements as $element) {
                if (! $element->parentNode) {
                    continue;
                }

                if (isset(ContentHtmlPolicy::REJECTED_CUSTOM_TAGS[strtolower($element->tagName)])) {
                    $element->parentNode->removeChild($element);
                }
            }

            $inner = '';
            foreach ($root->childNodes as $child) {
                $inner .= $document->saveHTML($child);
            }

            return $inner;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
