<?php

namespace App\Seo;

use App\Support\Content\ContentHtmlPolicy;
use App\Thumbnails\ThumbnailUrl;
use Illuminate\Support\Facades\Log;

/**
 * 봇 화면에 삽입되는 사용자 작성 HTML 을 정화합니다.
 *
 * 일반 화면(React)은 `HtmlContent` 컴포지트가 DOMPurify 로 정화한 결과를 그리므로,
 * 봇 화면도 **같은 강도**로 정화해야 두 화면의 출력이 일치합니다. 정화하지 않으면
 * 봇 화면에서만 `<script>` / `onerror` 등이 살아 있어, 주소에 봇 파라미터를 붙이는
 * 것만으로 저장된 스크립트가 실행됩니다.
 *
 * 차단 목록은 아래 파일의 DOMPurify 설정을 옮긴 것입니다 — 한쪽만 고치면 두 화면의
 * 정화 강도가 어긋나므로 **함께 갱신**해야 합니다.
 *
 * @see templates/_bundled/sirsoft-basic/src/components/composite/HtmlContent.tsx
 * @see docs/backend/seo-system.md "봇 화면의 HTML 정화"
 */
class HtmlSanitizer
{
    /**
     * 정화 대상 HTML 을 감쌀 래퍼 요소 id.
     *
     * DOM 파서가 요구하는 문서 골격을 씌운 뒤 이 요소의 자식만 되돌려 받습니다.
     */
    private const ROOT_ID = 'g7-seo-sanitize-root';

    /**
     * 요소와 내용을 통째로 제거할 태그 목록.
     *
     * 스크립트 실행 · 외부 콘텐츠 삽입 · 문서 구조 조작처럼 내부 텍스트를 남기는 것조차
     * 위험하거나 무의미한 태그입니다. (DOMPurify 의 `FORBID_CONTENTS` 계열 동작)
     */
    private const DROP_WITH_CONTENT = [
        'script', 'noscript', 'style', 'template',
        'iframe', 'frame', 'frameset',
        'title', 'head',
        'svg', 'math',
        'plaintext', 'xmp', 'listing',
        'noframes', 'noembed',
        'audio', 'video',
    ];

    /**
     * 요소만 벗기고 내부 텍스트는 남길 태그 목록.
     *
     * 본문 텍스트를 품고 있을 수 있어 통째로 버리면 콘텐츠가 사라지는 태그입니다.
     * (DOMPurify 의 `KEEP_CONTENT: true` 기본 동작)
     */
    private const UNWRAP_KEEP_CONTENT = [
        'object', 'embed', 'applet', 'portal',
        'link', 'meta', 'base',
        'form', 'input', 'textarea', 'select', 'option', 'button',
        'body', 'html',
        'source', 'track', 'canvas',
        'details', 'dialog',
        'marquee', 'slot',
    ];

    /**
     * 제거할 속성 목록 (`on*` 이벤트 핸들러는 전부 별도로 제거).
     */
    private const FORBID_ATTRS = [
        'formaction', 'xlink:href', 'action', 'srcdoc', 'ping',
    ];

    /**
     * URL 값을 담는 속성 목록 (스킴 검사 대상).
     */
    private const URL_ATTRS = ['href', 'src', 'srcset', 'poster', 'background', 'cite', 'longdesc'];

    /**
     * URL 속성에 허용하는 스킴.
     */
    private const ALLOWED_SCHEMES = ['http', 'https', 'mailto', 'tel', 'sms', 'ftp', 'cid', 'xmpp', 'callto'];

    /**
     * `data:` URL 중 허용하는 형태 (이미지 한정 — svg 는 스크립트 실행 벡터라 제외).
     */
    private const ALLOWED_DATA_URL = '/^data:image\/(png|jpe?g|gif|webp|avif|bmp);/i';

    /**
     * 본문 이미지 `sizes` 기본값 — 일반 화면 HtmlContent 의 prop `imageSizes` 기본값과 같다.
     */
    public const DEFAULT_IMAGE_SIZES = '(min-width: 1024px) 768px, 100vw';

    /**
     * 본문 이미지 후처리에 쓸 `sizes` (null 이면 후처리하지 않는다 — `sanitize()` 단독 호출).
     */
    private ?string $contentImageSizes = null;

    /**
     * 본문(HtmlContent) HTML 을 정화하고 본문 이미지를 썸네일 주소로 바꿔 반환합니다.
     *
     * 일반 화면 HtmlContent 가 정화 뒤 하는 이미지 처리와 같은 계약이다 — 같은 출처 + 등록된 서빙 경로의
     * `<img>` 만 `src` 를 본문 이미지 규격(`upload.thumbnail_content_preset`)으로 바꾼다. `srcset` 은 img 의 `width`
     * 속성(정수)을 알 때만 그 가로 이하의 숫자 요청 대상 규격(`w` 기술자)으로 덮어쓴다 — 원본보다 큰 후보를 두면 서버는
     * 키우지 않고 원본을 보내는데 브라우저는 후보 가로로 알고 작게 그린다. width 를 모르면 srcset 을 넣지 않는다(작성자
     * srcset 은 그대로). `sizes` 는 srcset 을 넣을 때, `loading="lazy"`·`decoding="async"` 는 작성자가 적지 않았을 때만 넣는다.
     * 외부·정적(`/storage/…`)·`data:` 이미지는 그대로다. 저장된 HTML 은 바꾸지 않는다(렌더 시점 변환).
     *
     * `$ugcLinks` 가 참이면(회원이 쓴 본문 — 게시판 글·리뷰) 모든 `<a href>` 의 rel 을 다시 정한다(일반 화면 HtmlContent 의
     * `ugcLinks` 와 같은 규칙): 다른 호스트의 http(s) 링크는 작성자 rel 을 덮어 `noopener noreferrer nofollow ugc`, 같은 사이트·상대
     * 주소는 작성자 rel 을 지우되 `target="_blank"` 면 `noopener noreferrer`. 운영자가 쓴 본문(페이지·상품 상세)은 끈 채로 둔다.
     *
     * @param  string  $html  정화할 HTML
     * @param  string|null  $imageSizes  본문 이미지 `sizes` (비면 기본값)
     * @param  bool  $ugcLinks  회원 작성 본문 링크 rel 규칙 적용 여부
     * @return string 정화된 HTML
     */
    public function sanitizeContent(string $html, ?string $imageSizes = null, bool $ugcLinks = false): string
    {
        $this->contentImageSizes = is_string($imageSizes) && trim($imageSizes) !== ''
            ? trim($imageSizes)
            : self::DEFAULT_IMAGE_SIZES;
        $this->ugcLinks = $ugcLinks;

        try {
            return $this->sanitize($html);
        } finally {
            $this->contentImageSizes = null;
            $this->ugcLinks = false;
        }
    }

    /**
     * 이번 정화가 회원 작성 본문 링크 rel 규칙을 적용하는지 (sanitizeContent 의 ugcLinks)
     */
    private bool $ugcLinks = false;

    /**
     * 이번 정화에서 코어 「본문 콘텐츠」 규칙이 켠 후보 태그(그림 캡션·업로드 동영상·오디오·외부 영상) — 제거·언랩 목록에서 뺀다.
     *
     * @var array<int, string>
     */
    private array $policyTags = [];

    /**
     * 사용자 작성 HTML 을 정화해 반환합니다.
     *
     * 파싱에 실패하면 정화되지 않은 HTML 을 내보내지 않고 전체를 이스케이프합니다
     * (실패 시 안전한 쪽으로 기웁니다).
     *
     * @param  string  $html  정화할 HTML
     * @return string 정화된 HTML
     */
    public function sanitize(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        if (! class_exists(\DOMDocument::class)) {
            return e($html);
        }

        $document = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);

        try {
            $loaded = $document->loadHTML(
                '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body><div id="'
                    .self::ROOT_ID.'">'.$html.'</div></body></html>',
                LIBXML_NOERROR | LIBXML_NOWARNING
            );

            if (! $loaded) {
                return e($html);
            }

            $root = $document->getElementById(self::ROOT_ID);
            if (! $root instanceof \DOMElement) {
                return e($html);
            }

            // 본문 콘텐츠 규칙: 켜진 후보 태그는 지우지 않고, 정화 뒤 마무리(미디어 출처 검사·속성 허용 목록·외부 영상은 링크로)를
            // 코어 공용 규칙이 한다 — 봇 화면은 사람 화면보다 보수적이라 iframe 대신 링크를 내보낸다
            $policy = ContentHtmlPolicy::current();
            $this->policyTags = $policy->allowedExtraTags();

            $this->cleanNode($root);

            return $policy->finalize($this->innerHtml($document, $root), 'bot');
        } catch (\Throwable $e) {
            Log::warning('봇 화면 HTML 정화 실패 — 전체 이스케이프로 대체', [
                'error' => $e->getMessage(),
            ]);

            return e($html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * 노드와 그 자손을 재귀적으로 정화합니다.
     *
     * @param  \DOMNode  $node  대상 노드
     * @return void 반환값 없음
     */
    private function cleanNode(\DOMNode $node): void
    {
        // 자식 목록을 먼저 복사한다 — 순회 중 DOM 을 변경하므로 라이브 NodeList 를 쓰면 항목을 건너뛴다.
        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child instanceof \DOMElement) {
                $this->cleanElement($child);

                continue;
            }

            // 주석은 봇 화면에 남길 이유가 없고 조건부 주석 등 파서 혼란 요인이 된다.
            if ($child instanceof \DOMComment) {
                $child->parentNode?->removeChild($child);
            }
        }
    }

    /**
     * 단일 요소를 정화합니다 (제거 / 언랩 / 속성 정리).
     *
     * @param  \DOMElement  $element  대상 요소
     * @return void 반환값 없음
     */
    private function cleanElement(\DOMElement $element): void
    {
        $tag = strtolower($element->tagName);

        if (in_array($tag, self::DROP_WITH_CONTENT, true) && ! in_array($tag, $this->policyTags, true)) {
            $element->parentNode?->removeChild($element);

            return;
        }

        if (in_array($tag, self::UNWRAP_KEEP_CONTENT, true) && ! in_array($tag, $this->policyTags, true)) {
            $this->cleanNode($element);
            $this->unwrap($element);

            return;
        }

        $this->cleanAttributes($element);
        $this->cleanNode($element);
    }

    /**
     * 요소를 제거하고 자식 노드를 부모의 같은 자리에 올립니다.
     *
     * @param  \DOMElement  $element  대상 요소
     * @return void 반환값 없음
     */
    private function unwrap(\DOMElement $element): void
    {
        $parent = $element->parentNode;
        if ($parent === null) {
            return;
        }

        while ($element->firstChild !== null) {
            $parent->insertBefore($element->firstChild, $element);
        }

        $parent->removeChild($element);
    }

    /**
     * 요소의 속성을 정리합니다.
     *
     * @param  \DOMElement  $element  대상 요소
     * @return void 반환값 없음
     */
    private function cleanAttributes(\DOMElement $element): void
    {
        $attributes = [];
        foreach ($element->attributes as $attribute) {
            $attributes[] = $attribute->nodeName;
        }

        foreach ($attributes as $name) {
            $lower = strtolower($name);

            // 이벤트 핸들러 전량 제거 (onerror, onload, onanimationend, ...)
            if (str_starts_with($lower, 'on')) {
                $element->removeAttribute($name);

                continue;
            }

            if (in_array($lower, self::FORBID_ATTRS, true)) {
                $element->removeAttribute($name);

                continue;
            }

            // srcset 은 후보마다 주소가 있다 — 첫 후보만 보면 `안전 1x, javascript:… 2x` 가 통과한다.
            if ($lower === 'srcset') {
                if (! $this->isAllowedSrcset($element->getAttribute($name))) {
                    $element->removeAttribute($name);
                }

                continue;
            }

            if (in_array($lower, self::URL_ATTRS, true)
                && ! $this->isAllowedUrl($element->getAttribute($name))) {
                $element->removeAttribute($name);
            }
        }

        if ($this->contentImageSizes !== null && strtolower($element->tagName) === 'img') {
            $this->applyContentImage($element, $this->contentImageSizes);
        }

        if (strtolower($element->tagName) === 'a' && $this->ugcLinks && $element->hasAttribute('href')) {
            $this->applyUgcLinkRel($element);

            return;
        }

        // 외부 링크에 rel 보강 (일반 화면의 HtmlContent 후처리와 동일)
        if (strtolower($element->tagName) === 'a' && ! $element->hasAttribute('rel')) {
            $href = $element->getAttribute('href');
            if (str_starts_with($href, 'http://') || str_starts_with($href, 'https://')) {
                $element->setAttribute('rel', 'noopener noreferrer');
            }
        }
    }

    /**
     * 회원 작성 본문 링크의 rel 을 다시 정합니다 (작성자가 적은 rel 은 따르지 않는다 — `rel="opener"` 우회 차단).
     *
     * @param  \DOMElement  $element  `<a href>` 요소
     * @return void 반환값 없음
     */
    private function applyUgcLinkRel(\DOMElement $element): void
    {
        if ($this->isExternalHttpLink($element->getAttribute('href'))) {
            $element->setAttribute('rel', 'noopener noreferrer nofollow ugc');

            return;
        }

        if (strtolower($element->getAttribute('target')) === '_blank') {
            $element->setAttribute('rel', 'noopener noreferrer');

            return;
        }

        $element->removeAttribute('rel');
    }

    /**
     * 링크가 이 사이트가 아닌 호스트의 http(s) 주소인지 — 브라우저가 실제로 여는 주소 기준으로 판정합니다.
     *
     * 일반 화면 HtmlContent 는 `new URL(href, location.href)` 로 풀어 `host`(포트 포함)를 비교한다. 같은 결과를 내려고
     * 브라우저처럼(WHATWG URL) 앞뒤의 C0 제어문자·공백(U+0000~U+0020)을 지우고 안쪽 탭·줄바꿈을 빼며, http(s) 계열 주소의
     * 역슬래시를 슬래시로 읽고(`/\evil.example`), 스킴 없는 `//host` 는 사이트 스킴으로 연다. 호스트는 포트까지 비교한다
     * (기본 포트는 생략한 것과 같다).
     *
     * 「같은 사이트」의 기준은 `config('app.url')` 의 호스트다 — 일반 화면은 접속한 주소의 host 를 쓰므로, 사이트가
     * app.url 과 다른 host(www 유무 등)로도 열리면 그 host 의 절대 링크에는 봇 화면에서만 `nofollow ugc` 가 붙는다
     * (검색엔진에는 정식 주소 기준이 맞고, 안전한 쪽으로만 틀린다).
     *
     * @param  string  $href  `href` 속성 값
     * @return bool 다른 호스트의 http(s) 주소면 true
     */
    private function isExternalHttpLink(string $href): bool
    {
        $href = str_replace(["\t", "\n", "\r"], '', trim($href, "\x00..\x20"));
        $site = parse_url((string) config('app.url')) ?: [];
        $siteScheme = strtolower((string) ($site['scheme'] ?? 'https'));

        $scheme = preg_match('/^([a-z][a-z0-9+.\-]*):/i', $href, $m) ? strtolower($m[1]) : null;
        if ($scheme !== null && ! in_array($scheme, ['http', 'https'], true)) {
            return false; // mailto:·tel:·javascript: 등 — 다른 호스트로 여는 주소가 아니다
        }

        $rest = $scheme !== null ? substr($href, strlen($scheme) + 1) : $href;
        $rest = str_replace('\\', '/', $rest);

        // 사이트와 다른 스킴이면 브라우저는 슬래시 개수와 무관하게 뒤를 호스트로 읽는다(`https:evil.example` → evil.example).
        if ($scheme !== null && $scheme !== $siteScheme) {
            $rest = '//'.ltrim($rest, '/');
        }

        // 그 밖에는 `//host` 만 권한부를 가진다. 같은 스킴의 `https:evil.example` 처럼 슬래시가 없으면 같은 사이트 상대 주소다.
        if (! str_starts_with($rest, '//')) {
            return false;
        }

        $url = parse_url(($scheme ?? $siteScheme).':'.$rest);
        if ($url === false || ! isset($url['host']) || $url['host'] === '') {
            return true; // 권한부는 있는데 호스트를 못 읽으면 안전한 쪽(외부)으로 본다
        }

        $authority = static function (array $u, string $fallbackScheme): string {
            $sch = strtolower((string) ($u['scheme'] ?? $fallbackScheme));
            $port = $u['port'] ?? null;
            $default = $sch === 'http' ? 80 : 443;

            return strtolower(rtrim((string) $u['host'], '.')).($port !== null && (int) $port !== $default ? ':'.$port : '');
        };

        return ! isset($site['host']) || $authority($url, $siteScheme) !== $authority($site, $siteScheme);
    }

    /**
     * 본문 이미지를 썸네일 주소로 바꿉니다 (등록된 서빙 경로의 이미지만).
     *
     * @param  \DOMElement  $element  img 요소 (속성 정화 뒤)
     * @param  string  $sizes  `sizes` 값
     * @return void 반환값 없음
     */
    private function applyContentImage(\DOMElement $element, string $sizes): void
    {
        $src = trim($element->getAttribute('src'));

        if ($src === '' || ! ThumbnailUrl::isThumbnailable($src)) {
            return;
        }

        $element->setAttribute('src', ThumbnailUrl::for($src, ThumbnailUrl::contentPreset()));

        $width = $this->intrinsicWidth($element);
        $srcset = $width !== null ? $this->limitSrcsetToWidth(ThumbnailUrl::contentSrcset($src), $width) : '';

        if ($srcset !== '') {
            $element->setAttribute('srcset', $srcset);

            if (! $element->hasAttribute('sizes')) {
                $element->setAttribute('sizes', $sizes);
            }
        }

        if (! $element->hasAttribute('loading')) {
            $element->setAttribute('loading', 'lazy');
        }

        if (! $element->hasAttribute('decoding')) {
            $element->setAttribute('decoding', 'async');
        }
    }

    /**
     * img 의 `width` 속성을 정수로 읽습니다 (앞뒤 공백 허용, `50%`·`800px`·소수·0 은 모름).
     *
     * 사람 화면 `contentImages.ts::intrinsicWidth()` 와 같은 판정이다.
     *
     * @param  \DOMElement  $element  img 요소
     * @return int|null 가로(px) 또는 null
     */
    private function intrinsicWidth(\DOMElement $element): ?int
    {
        $raw = trim($element->getAttribute('width'));

        if (preg_match('/^\d+$/D', $raw) !== 1) {
            return null;
        }

        $width = (int) $raw;

        return $width > 0 ? $width : null;
    }

    /**
     * 가로 기술자 srcset 후보 중 주어진 가로 이하만 남깁니다.
     *
     * 후보는 `ThumbnailUrl::contentSrcset()` 이 만든 「주소 N w」 를 `, ` 로 이은 것이다(주소 안 공백은 `%20`).
     *
     * @param  string  $srcset  가로 기술자 srcset
     * @param  int  $maxWidth  원본 가로
     * @return string 남은 후보 srcset (없으면 빈 문자열)
     */
    private function limitSrcsetToWidth(string $srcset, int $maxWidth): string
    {
        $kept = array_filter(
            preg_split('/,\s+/', trim($srcset)) ?: [],
            static fn (string $candidate): bool => preg_match('/\s(\d+)w$/', trim($candidate), $m) === 1
                && (int) $m[1] <= $maxWidth
        );

        return implode(', ', $kept);
    }

    /**
     * srcset 의 후보 주소가 전부 허용된 스킴인지 판정합니다.
     *
     * @param  string  $srcset  srcset 값
     * @return bool 허용 여부
     */
    private function isAllowedSrcset(string $srcset): bool
    {
        // 후보 경계는 쉼표다 — 쉼표 뒤 공백이 없어도 브라우저는 다음 후보로 읽는다(예: a.png 1x,javascript:x 2x).
        // 주소 안 쉼표(`data:image/png;base64,…`)도 경계로 갈리지만, 잘린 앞부분이 그대로 스킴 검사를 받아 안전한 쪽이다.
        foreach (preg_split('/\s*,\s*/', trim($srcset)) ?: [] as $candidate) {
            $url = preg_split('/\s+/', trim($candidate))[0] ?? '';

            if (! $this->isAllowedUrl($url)) {
                return false;
            }
        }

        return true;
    }

    /**
     * URL 속성 값이 허용된 스킴인지 판정합니다.
     *
     * 상대 경로 · 앵커 · 프로토콜 상대 경로는 허용하고, `javascript:` 처럼 스크립트를
     * 실행할 수 있는 스킴은 차단합니다.
     *
     * @param  string  $url  검사할 URL
     * @return bool 허용 여부
     */
    private function isAllowedUrl(string $url): bool
    {
        $trimmed = trim($url);

        if ($trimmed === '') {
            return true;
        }

        // 제어문자를 끼워 넣어 스킴 검사를 우회하는 시도를 막는다 (`java\tscript:` 등)
        $normalized = strtolower(preg_replace('/[\x00-\x20]+/', '', $trimmed) ?? '');

        if (preg_match(self::ALLOWED_DATA_URL, $normalized) === 1) {
            return true;
        }

        // 스킴이 없으면 상대 경로 / 앵커 / 쿼리 → 허용
        if (preg_match('/^([a-z][a-z0-9+.-]*):/', $normalized, $matches) !== 1) {
            return true;
        }

        return in_array($matches[1], self::ALLOWED_SCHEMES, true);
    }

    /**
     * 요소의 내부 HTML 을 문자열로 반환합니다.
     *
     * @param  \DOMDocument  $document  소속 문서
     * @param  \DOMElement  $element  대상 요소
     * @return string 내부 HTML
     */
    private function innerHtml(\DOMDocument $document, \DOMElement $element): string
    {
        $html = '';
        foreach ($element->childNodes as $child) {
            $html .= $document->saveHTML($child);
        }

        return $html;
    }
}
