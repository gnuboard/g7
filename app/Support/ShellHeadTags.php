<?php

namespace App\Support;

use App\Rules\SafeLayoutExpressions;
use Illuminate\Support\Facades\Log;

/**
 * 셸 `<head>` 확장 태그 슬롯 — 정규화·렌더의 단일 기준.
 *
 * 사람·관리자 SPA 셸(`app.blade.php`·`admin.blade.php`)은 확장이 head 에 태그를 더할 자리가 없었다(공개 #173).
 * 확장은 필터 훅 `core.shell.filter_head_tags`(발화: 셸 View Composer 의 `CollectsShellHeadTags`)로 **구조화 태그 목록**을
 * 돌려주고, 코어가 여기서 허용 규칙대로 걸러 이스케이프해 출력한다. 봇 HTML 의 `filter_meta` 키 `extraMetaTags` 도 같은 규칙으로 출력한다.
 *
 * 허용 규칙(엄격 CSP 공개 #158·공개 #163 — CSP 는 script·style 출처만 제한하므로 meta·link(아이콘·manifest)는 충돌 없음):
 *  - `meta`: 속성 `name`|`property` 중 하나 + `content`(필수), 선택 `media`. `http-equiv`·`charset` 은 거부.
 *  - `link`: `rel`(아래 허용 목록) + `href`(필수, `https://`·`http://` 또는 같은 출처 경로),
 *    선택 `type`·`sizes`·`media`·`hreflang`·`title`·`color`·`crossorigin`. `rel=stylesheet`·`preload` 등은 거부.
 *  - `script`·`style` 및 그 밖의 태그는 거부. 허용 목록 밖의 속성이 하나라도 있으면 그 항목을 거부한다.
 *  - 속성값은 문자열만. 잘못된 항목은 경고 로그 후 버린다. 중복(meta 는 name/property+media, link 는 rel+href+hreflang)은 첫 항목만 남긴다.
 *
 * 셸 head 는 최초 문서 응답에 고정된다 — SPA 이동 뒤에는 갱신되지 않는다(라우트별 동적 head 는 범위 밖).
 */
final class ShellHeadTags
{
    /**
     * 셸 head 태그 필터 훅 이름.
     */
    public const HOOK = 'core.shell.filter_head_tags';

    /**
     * 허용하는 link rel 값 (소문자).
     *
     * @var array<int, string>
     */
    public const LINK_RELS = [
        'icon',
        'apple-touch-icon',
        'apple-touch-icon-precomposed',
        'mask-icon',
        'manifest',
        'canonical',
        'alternate',
        'author',
        'license',
        'me',
        'prev',
        'next',
    ];

    /**
     * meta 태그 허용 속성.
     *
     * @var array<int, string>
     */
    private const META_ATTRS = ['name', 'property', 'content', 'media'];

    /**
     * link 태그 허용 속성.
     *
     * @var array<int, string>
     */
    private const LINK_ATTRS = ['rel', 'href', 'type', 'sizes', 'media', 'hreflang', 'title', 'color', 'crossorigin'];

    /**
     * 구조화 태그 목록을 허용 규칙대로 정규화합니다.
     *
     * @param  array<int|string, mixed>  $tags  `[{tag: 'meta'|'link', attrs: {...}}, ...]`
     * @return array<int, array{tag: string, attrs: array<string, string>}> 허용된 태그 목록
     */
    public static function normalize(array $tags): array
    {
        $normalized = [];
        $seen = [];

        foreach ($tags as $tag) {
            $item = self::normalizeItem($tag);
            if ($item === null) {
                continue;
            }

            $key = self::dedupeKey($item);
            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $normalized[] = $item;
        }

        return $normalized;
    }

    /**
     * 정규화된 태그 목록을 HTML 로 렌더합니다 (속성 이름·값 이스케이프).
     *
     * @param  array<int, array{tag: string, attrs: array<string, string>}>  $normalized  `normalize()` 결과
     * @param  string  $indent  줄 앞 들여쓰기
     * @return string HTML (태그가 없으면 빈 문자열)
     */
    public static function render(array $normalized, string $indent = '    '): string
    {
        $html = '';

        foreach ($normalized as $item) {
            $tag = $item['tag'] ?? null;
            $attrs = $item['attrs'] ?? null;
            if (! in_array($tag, ['meta', 'link'], true) || ! is_array($attrs)) {
                continue;
            }

            $html .= $indent.'<'.$tag.TemplateExternals::renderAttributes($attrs).'>'."\n";
        }

        return $html;
    }

    /**
     * 태그 항목 1건을 정규화합니다.
     *
     * @param  mixed  $tag  원본 항목
     * @return array{tag: string, attrs: array<string, string>}|null 허용되면 정규화 결과, 아니면 null
     */
    private static function normalizeItem(mixed $tag): ?array
    {
        if (! is_array($tag)) {
            return self::reject('item is not an array', ['type' => gettype($tag)]);
        }

        $name = $tag['tag'] ?? null;
        $attrs = $tag['attrs'] ?? null;

        if (! is_string($name) || ! in_array(strtolower($name), ['meta', 'link'], true)) {
            return self::reject('tag is not allowed', ['tag' => is_scalar($name) ? $name : gettype($name)]);
        }
        $name = strtolower($name);

        if (! is_array($attrs) || $attrs === []) {
            return self::reject('attrs are missing', ['tag' => $name]);
        }

        $allowed = $name === 'meta' ? self::META_ATTRS : self::LINK_ATTRS;
        $clean = [];

        foreach ($attrs as $attr => $value) {
            $attr = is_string($attr) ? strtolower($attr) : $attr;
            if (! is_string($attr) || ! in_array($attr, $allowed, true)) {
                return self::reject('attribute is not allowed', ['tag' => $name, 'attribute' => is_scalar($attr) ? $attr : gettype($attr)]);
            }
            if (! is_string($value)) {
                return self::reject('attribute value is not a string', ['tag' => $name, 'attribute' => $attr]);
            }
            $clean[$attr] = $value;
        }

        return $name === 'meta' ? self::normalizeMeta($clean) : self::normalizeLink($clean);
    }

    /**
     * meta 속성을 검사합니다.
     *
     * @param  array<string, string>  $attrs  허용 속성만 담긴 값
     * @return array{tag: string, attrs: array<string, string>}|null 결과
     */
    private static function normalizeMeta(array $attrs): ?array
    {
        $hasName = ($attrs['name'] ?? '') !== '';
        $hasProperty = ($attrs['property'] ?? '') !== '';

        if ($hasName === $hasProperty) {
            return self::reject('meta needs exactly one of name or property', ['attrs' => array_keys($attrs)]);
        }
        if (! array_key_exists('content', $attrs)) {
            return self::reject('meta content is missing', ['attrs' => array_keys($attrs)]);
        }

        $ordered = [];
        foreach (['name', 'property', 'content', 'media'] as $key) {
            if (isset($attrs[$key]) && ($attrs[$key] !== '' || $key === 'content')) {
                $ordered[$key] = $attrs[$key];
            }
        }

        return ['tag' => 'meta', 'attrs' => $ordered];
    }

    /**
     * link 속성을 검사합니다.
     *
     * @param  array<string, string>  $attrs  허용 속성만 담긴 값
     * @return array{tag: string, attrs: array<string, string>}|null 결과
     */
    private static function normalizeLink(array $attrs): ?array
    {
        $rel = strtolower(trim($attrs['rel'] ?? ''));
        if (! in_array($rel, self::LINK_RELS, true)) {
            return self::reject('link rel is not allowed', ['rel' => $rel]);
        }

        $href = trim($attrs['href'] ?? '');
        if ($href === '' || ! self::isAllowedHref($href)) {
            return self::reject('link href is not allowed', ['rel' => $rel, 'href' => $href]);
        }

        if (isset($attrs['crossorigin']) && ! in_array($attrs['crossorigin'], ['anonymous', 'use-credentials'], true)) {
            return self::reject('link crossorigin is invalid', ['rel' => $rel]);
        }

        $ordered = ['rel' => $rel, 'href' => $href];
        foreach (['type', 'sizes', 'media', 'hreflang', 'title', 'color', 'crossorigin'] as $key) {
            if (isset($attrs[$key]) && $attrs[$key] !== '') {
                $ordered[$key] = $attrs[$key];
            }
        }

        return ['tag' => 'link', 'attrs' => $ordered];
    }

    /**
     * link href 가 허용 형태(`https://`·`http://` 절대 주소 또는 같은 출처 경로)인지 판정합니다.
     *
     * `javascript:`·`data:`·`//외부` 같은 값은 거부한다. 같은 출처 경로 판정은 externals 와 같은 정규화를 쓴다.
     *
     * @param  string  $href  주소
     * @return bool 허용이면 true
     */
    private static function isAllowedHref(string $href): bool
    {
        if (preg_match('#^https?://[^\s/]#i', $href) === 1) {
            return true;
        }

        $normalized = SafeLayoutExpressions::normalizeForOriginCheck($href);
        if (str_starts_with($normalized, '//')) {
            return false;
        }
        if (preg_match('/^[a-z][a-z0-9+.\-]*:/i', $normalized) === 1) {
            return false;
        }

        return str_starts_with($normalized, '/');
    }

    /**
     * 중복 판정 키를 만듭니다.
     *
     * @param  array{tag: string, attrs: array<string, string>}  $item  정규화 항목
     * @return string 키
     */
    private static function dedupeKey(array $item): string
    {
        $a = $item['attrs'];

        if ($item['tag'] === 'meta') {
            $id = isset($a['name']) ? 'name:'.strtolower($a['name']) : 'property:'.strtolower($a['property'] ?? '');

            return 'meta|'.$id.'|'.($a['media'] ?? '');
        }

        return 'link|'.$a['rel'].'|'.$a['href'].'|'.($a['hreflang'] ?? '');
    }

    /**
     * 거부 사유를 경고 로그로 남기고 null 을 돌려줍니다.
     *
     * @param  string  $reason  사유
     * @param  array<string, mixed>  $context  로그 문맥
     * @return null 항상 null
     */
    private static function reject(string $reason, array $context): mixed
    {
        Log::warning('Shell head tag skipped because '.$reason.'.', $context);

        return null;
    }
}
