<?php

namespace Modules\Sirsoft\Board\Support;

/**
 * 글·답변 본문 HTML 의 저장 정화와 글자 강등 (계획 D5·D6·D13·S13).
 *
 * 저장 정화는 게시판 양식과 같은 코어 정책({@see PostTemplateHtml::sanitize} → `ContentHtmlPolicy::forStorage()`)이다 — 정책을
 * 한 곳에 둔다. `content_mode=html` 로 새로 저장·수정하는 글에만 부른다. 이미 저장된 글은 건드리지 않고 표시할 때의 정화가 그대로 돈다.
 *
 * 글자 강등은 HTML 사용 권한이 없는 사람이 HTML 글·양식을 고칠 때 편집기에 깔 글자다 — 태그를 떼고 `<br>`·블록 경계를
 * 줄바꿈으로 살린다. 저장하면 `text` 글이 된다.
 */
final class PostBodyHtml
{
    /** 앞뒤가 줄로 나뉘는 블록 요소 (`hr` 은 닫는 태그가 없어 따로 다룬다) */
    private const BLOCK_TAGS = 'p|div|h[1-6]|li|tr|blockquote|pre|figure|figcaption|table|caption|ul|ol|dl|dt|dd|section|article|header|footer|aside|main|nav|address|details|summary';

    /** 여는 블록 태그 자리 표식 — 줄 머리면 지우고, 글자 뒤면 줄바꿈 하나가 된다 */
    private const OPEN_MARK = "\x02";

    /**
     * 저장할 HTML 본문을 코어 저장 정책으로 거릅니다.
     *
     * @param  string  $html  요청 본문
     * @return string 거른 본문
     */
    public static function sanitize(string $html): string
    {
        return PostTemplateHtml::sanitize($html);
    }

    /**
     * HTML 본문을 글자 편집기에 깔 글자로 바꿉니다 (태그 제거, 줄바꿈 보존).
     *
     * @param  string  $html  HTML 본문
     * @return string 글자 본문
     */
    public static function toPlainText(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $html = str_replace(self::OPEN_MARK, '', $html);
        $text = preg_replace('/<br\s*\/?>/i', "\n", $html) ?? $html;
        // 여는 블록도 경계다 — 「앞글<h2>제목」·중첩 목록의 글자가 앞줄에 붙지 않게 자리를 표시해 둔다
        $text = preg_replace('/<('.self::BLOCK_TAGS.')\b[^>]*>/i', self::OPEN_MARK, $text) ?? $text;
        $text = preg_replace('/<\/('.self::BLOCK_TAGS.')\s*>/i', "\n", $text) ?? $text;
        $text = preg_replace('/<(hr)\b[^>]*>/i', "\n", $text) ?? $text;
        // 표 칸 사이는 한 칸 띄운다
        $text = preg_replace('/<\/t[dh]\s*>/i', ' ', $text) ?? $text;
        $text = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1\s*>/is', '', $text) ?? $text;
        $text = strip_tags($text);
        // 이미 줄 머리면 빈 줄을 더하지 않는다
        $text = preg_replace('/(\A|\n)[ \t\x02]*\x02/', '$1', $text) ?? $text;
        $text = preg_replace('/[ \t]*\x02[ \t\x02]*/', "\n", $text) ?? $text;
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);
        $text = preg_replace("/[ \t]+\n/", "\n", $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }

    /**
     * HTML 사용 권한이 없는 사람의 글쓰기 폼 데이터를 글자 모드로 내립니다 (D5·D6).
     *
     * html 본문(기존 글·양식)은 {@see self::toPlainText} 로 바꿔 깔고 `content_mode` 를 text 로 둔다. 수정 모드(id 가 있는 폼)의
     * html 글이면 화면이 경고 띠를 그리도록 `html_downgraded: true` 를 싣는다. 양식 목록의 html 양식도 같은 변환을 한다.
     *
     * @param  array<string, mixed>  $formData  폼 데이터
     * @return array<string, mixed> 글자 모드로 내린 폼 데이터
     */
    public static function downgradeFormData(array $formData): array
    {
        if (($formData['content_mode'] ?? 'text') === 'html') {
            $formData['content'] = self::toPlainText((string) ($formData['content'] ?? ''));
            // 수정 모드(기존 글)만 경고 띠 — 새 글·답변의 html 양식은 조용히 글자로 깐다
            $formData['html_downgraded'] = isset($formData['id']);
        }

        $formData['content_mode'] = 'text';

        if (! empty($formData['post_templates']) && is_array($formData['post_templates'])) {
            $formData['post_templates'] = array_map(static function ($template) {
                if (is_array($template) && ($template['content_mode'] ?? 'text') === 'html') {
                    $template['content'] = self::toPlainText((string) ($template['content'] ?? ''));
                    $template['content_mode'] = 'text';
                }

                return $template;
            }, $formData['post_templates']);
        }

        return $formData;
    }
}
