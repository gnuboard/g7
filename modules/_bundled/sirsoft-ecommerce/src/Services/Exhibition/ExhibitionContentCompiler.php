<?php

namespace Modules\Sirsoft\Ecommerce\Services\Exhibition;

use Modules\Sirsoft\Ecommerce\Services\Concerns\PurifiesHtml;
use Sabberworm\CSS\CSSList\AtRuleBlockList;
use Sabberworm\CSS\CSSList\Document;
use Sabberworm\CSS\OutputFormat;
use Sabberworm\CSS\Parser;
use Sabberworm\CSS\Property\Declaration;
use Sabberworm\CSS\Property\Selector;
use Sabberworm\CSS\RuleSet\DeclarationBlock;
use Sabberworm\CSS\Settings;

/**
 * 기획전 본문 구역의 정화와 스타일 가두기
 *
 * 운영자는 본문 구역에 `<style>` 과 class 를 쓸 수 있다. 저장 때 로케일마다 다음을 한다.
 *
 * 1. 글에서 `<style>…</style>` 블록을 떼어 CSS 원문으로 모은다(원문은 `source_css` 에 보관 — 관리자 수정 화면 복원용).
 * 2. 남은 HTML 을 `exhibition` 정화 프로필(상품 설명의 `content` 프로필 + 모든 허용 요소의 class)로 정화한다.
 * 3. class 이름마다 접두사 `gx-` 를 붙인다 — 사이트 템플릿의 클래스(화면을 덮는 유틸리티 등)를 끌어다 쓰지 못하게.
 *    편집기가 만드는 그림·표·영상 감싸개(`figure`·`figcaption`)의 class 는 편집기 서식이라 그대로 둔다.
 * 4. CSS 원문을 파서(sabberworm/php-css-parser)로 읽어, 허용한 규칙·속성·값만 남기고 선택자를 구역 감싸개
 *    `.gxs-{열쇠}` 아래로 가둔 뒤 같은 접두사를 붙여 다시 쓴다.
 * 5. 버린 규칙·선언 수를 돌려준다 — 저장 응답이 「스타일 N개가 정책에 따라 빠졌습니다」를 띄운다.
 *
 * 사용자 화면은 페이지 안 `<style>` 요소를 받지 않는다(코어 CSP `style-src-elem 'self'`). 가둔 스타일은 같은 출처의
 * 스타일 파일(`…/style.css`)로 나간다.
 */
class ExhibitionContentCompiler
{
    use PurifiesHtml;

    /** 운영자 class·선택자 이름에 붙이는 접두사 */
    public const CLASS_PREFIX = 'gx-';

    /** 구역 감싸개 클래스 접두사 */
    public const SCOPE_PREFIX = 'gxs-';

    /** 본문 구역 하나의 글 최대 크기 (바이트) */
    public const MAX_HTML_BYTES = 200 * 1024;

    /** 본문 구역 하나의 스타일 최대 크기 (바이트) */
    public const MAX_CSS_BYTES = 50 * 1024;

    /** 편집기 서식 class 를 그대로 두는 요소 */
    private const EDITOR_CLASS_ELEMENTS = ['figure', 'figcaption'];

    /**
     * 남기는 CSS 속성 — 상품 설명(`content` 프로필)의 서식 속성에 배치 속성을 더한 것.
     */
    private const ALLOWED_PROPERTIES = [
        // content 프로필과 같은 서식 속성
        'color', 'background-color', 'font-size', 'font-weight', 'font-style', 'font-family', 'text-align', 'text-decoration', 'text-indent',
        'line-height', 'letter-spacing', 'vertical-align', 'white-space', 'float',
        'margin', 'margin-top', 'margin-right', 'margin-bottom', 'margin-left', 'padding', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left',
        'border', 'border-top', 'border-right', 'border-bottom', 'border-left', 'border-width', 'border-style', 'border-color', 'border-collapse', 'border-spacing',
        'width', 'height', 'min-width', 'max-width', 'min-height', 'max-height',
        // 배치 속성
        'display', 'flex', 'flex-direction', 'flex-wrap', 'flex-flow', 'flex-grow', 'flex-shrink', 'flex-basis',
        'grid', 'grid-template-columns', 'grid-template-rows', 'grid-template-areas', 'grid-column', 'grid-row', 'grid-area', 'grid-auto-flow',
        'grid-auto-columns', 'grid-auto-rows', 'gap', 'row-gap', 'column-gap',
        'justify-content', 'justify-items', 'justify-self', 'align-items', 'align-content', 'align-self', 'order',
        'position', 'top', 'right', 'bottom', 'left', 'z-index',
        'overflow', 'overflow-x', 'overflow-y', 'object-fit', 'object-position', 'aspect-ratio',
        'border-radius', 'box-shadow', 'opacity', 'transform', 'transition', 'box-sizing', 'list-style',
        'word-break', 'text-transform', 'text-shadow',
    ];

    /** position 에 허용하는 값 (화면 고정 `fixed` 는 막는다) */
    private const ALLOWED_POSITIONS = ['static', 'relative', 'absolute', 'sticky'];

    /** 선언 값에 있으면 그 선언을 버리는 조각 */
    private const FORBIDDEN_VALUE_TOKENS = ['url(', 'expression(', 'javascript:', '\\', '</', '@', 'image-set(', 'src('];

    /**
     * 로케일별 본문을 정화하고 스타일을 뽑아 가둡니다.
     *
     * @param  array<string, mixed>|null  $contentByLocale  로케일 => 운영자가 쓴 HTML(`<style>` 포함 가능)
     * @param  string  $scopeKey  구역 가둠 열쇠
     * @return array{content: array<string, string>, content_css: array<string, string>, source_css: array<string, string>, dropped: int} 결과
     */
    public function compile(?array $contentByLocale, string $scopeKey): array
    {
        $result = ['content' => [], 'content_css' => [], 'source_css' => [], 'dropped' => 0];

        foreach ((array) $contentByLocale as $locale => $html) {
            if (! is_string($locale) || ! is_string($html)) {
                continue;
            }

            [$withoutStyle, $css] = $this->extractStyleBlocks($html);
            $purified = trim($withoutStyle) === '' ? '' : $this->purifyHtml($withoutStyle, 'exhibition');
            $result['content'][$locale] = $this->prefixClasses($purified);

            if (trim($css) !== '') {
                $result['source_css'][$locale] = $css;
                [$scoped, $dropped] = $this->scopeCss($css, $scopeKey);
                $result['dropped'] += $dropped;
                if ($scoped !== '') {
                    $result['content_css'][$locale] = $scoped;
                }
            }
        }

        return $result;
    }

    /**
     * 관리자 수정 화면용으로 운영자가 쓴 모양을 되살립니다 — 원문 `<style>` 을 본문 앞에 붙이고 class 접두사를 뗀다.
     *
     * @param  array<string, mixed>|null  $content  저장된 본문 (로케일 => HTML)
     * @param  array<string, mixed>|null  $sourceCss  저장된 원문 스타일 (로케일 => CSS)
     * @return array<string, string> 로케일 => 편집기에 넣을 HTML
     */
    public function restore(?array $content, ?array $sourceCss): array
    {
        $restored = [];
        $locales = array_unique([...array_keys((array) $content), ...array_keys((array) $sourceCss)]);

        foreach ($locales as $locale) {
            if (! is_string($locale)) {
                continue;
            }
            $html = is_string($content[$locale] ?? null) ? $content[$locale] : '';
            $css = is_string($sourceCss[$locale] ?? null) ? $sourceCss[$locale] : '';

            $html = (string) preg_replace_callback('/\sclass="([^"]*)"/', function (array $m) {
                $names = preg_split('/\s+/', trim($m[1])) ?: [];
                $names = array_map(fn ($n) => str_starts_with($n, self::CLASS_PREFIX) ? substr($n, strlen(self::CLASS_PREFIX)) : $n, $names);

                return ' class="'.htmlspecialchars(implode(' ', array_filter($names, fn ($n) => $n !== '')), ENT_QUOTES).'"';
            }, $html);

            // audit:allow no-inline-style-in-html-output reason: 사용자 화면이 아니라 관리자 편집기에 되돌려 주는 운영자 원문이다 — 저장 때 다시 떼어 스타일 파일로 낸다
            $restored[$locale] = ($css !== '' ? '<style>'.$css.'</style>' : '').$html;
        }

        return $restored;
    }

    /**
     * 운영자가 쓴 본문의 `<style>` 원문 크기(바이트)를 로케일마다 셉니다 — 요청 검증이 쓴다.
     *
     * @param  string  $html  운영자가 쓴 HTML
     * @return int 스타일 원문 바이트 수
     */
    public function styleBytes(string $html): int
    {
        return strlen($this->extractStyleBlocks($html)[1]);
    }

    /**
     * HTML 에서 `<style>` 블록을 떼어 냅니다.
     *
     * @param  string  $html  HTML
     * @return array{0: string, 1: string} [스타일을 뗀 HTML, 모은 CSS 원문]
     */
    private function extractStyleBlocks(string $html): array
    {
        $css = [];
        $stripped = (string) preg_replace_callback('/<style\b[^>]*>(.*?)<\/style\s*>/is', function (array $m) use (&$css) {
            $css[] = trim($m[1]);

            return '';
        }, $html);

        // 닫히지 않은 <style> 은 그 뒤를 모두 버린다(정화기가 지우지만 원문 CSS 로 보관하지 않는다)
        $stripped = (string) preg_replace('/<style\b[^>]*>.*$/is', '', $stripped);

        return [$stripped, implode("\n", array_filter($css, fn ($c) => $c !== ''))];
    }

    /**
     * 정화된 HTML 의 class 이름에 접두사를 붙입니다 (편집기 서식 요소 제외).
     *
     * @param  string  $html  정화된 HTML
     * @return string 접두사를 붙인 HTML
     */
    private function prefixClasses(string $html): string
    {
        if ($html === '' || ! str_contains($html, 'class=')) {
            return $html;
        }

        return (string) preg_replace_callback('/<([a-zA-Z][a-zA-Z0-9]*)(\s[^>]*?)?\sclass="([^"]*)"/', function (array $m) {
            $tag = strtolower($m[1]);
            if (in_array($tag, self::EDITOR_CLASS_ELEMENTS, true)) {
                return $m[0];
            }

            $names = [];
            foreach (preg_split('/\s+/', trim($m[3])) ?: [] as $name) {
                if (preg_match('/^[A-Za-z0-9_-]{1,40}$/', $name) === 1) {
                    $names[] = self::CLASS_PREFIX.$name;
                }
            }

            $attr = $names === [] ? '' : ' class="'.implode(' ', $names).'"';

            return '<'.$m[1].($m[2] ?? '').$attr;
        }, $html);
    }

    /**
     * CSS 원문을 허용 규칙만 남겨 구역 안으로 가둡니다.
     *
     * @param  string  $css  CSS 원문
     * @param  string  $scopeKey  구역 가둠 열쇠
     * @return array{0: string, 1: int} [가둔 CSS, 버린 규칙·선언 수]
     */
    private function scopeCss(string $css, string $scopeKey): array
    {
        $dropped = 0;

        try {
            // audit:allow service-direct-data-access reason: Settings 는 CSS 파서 라이브러리의 설정 객체다(모델 아님)
            $document = (new Parser($css, Settings::create()))->parse();
        } catch (\Throwable $e) {
            return ['', 1];
        }

        $scope = '.'.self::SCOPE_PREFIX.preg_replace('/[^a-z0-9]/', '', strtolower($scopeKey));
        $kept = [];

        foreach ($document->getContents() as $item) {
            if ($item instanceof DeclarationBlock) {
                if ($this->scopeBlock($item, $scope, $dropped)) {
                    $kept[] = $item;
                }

                continue;
            }

            if ($item instanceof AtRuleBlockList && strtolower($item->atRuleName()) === 'media' && ! $this->hasForbiddenToken($item->atRuleArgs())) {
                $inner = [];
                foreach ($item->getContents() as $child) {
                    if ($child instanceof DeclarationBlock && $this->scopeBlock($child, $scope, $dropped)) {
                        $inner[] = $child;
                    } elseif (! $child instanceof DeclarationBlock) {
                        $dropped++;
                    }
                }
                if ($inner !== []) {
                    $item->setContents($inner);
                    $kept[] = $item;
                }

                continue;
            }

            // @import·@font-face·@keyframes·@supports·@page·@charset·@namespace 등 그 밖의 at-규칙은 버린다
            $dropped++;
        }

        if ($kept === []) {
            return ['', $dropped];
        }

        $output = new Document;
        $output->setContents($kept);

        // audit:allow service-direct-data-access reason: OutputFormat 은 CSS 파서 라이브러리의 출력 형식 객체다(모델 아님)
        return [trim($output->render(OutputFormat::create())), $dropped];
    }

    /**
     * 선언 블록 하나를 걸러 가둡니다.
     *
     * @param  DeclarationBlock  $block  선언 블록
     * @param  string  $scope  가둠 선택자 (`.gxs-…`)
     * @param  int  $dropped  버린 수 (누적)
     * @return bool 남길 블록이면 true
     */
    private function scopeBlock(DeclarationBlock $block, string $scope, int &$dropped): bool
    {
        $selectors = [];
        foreach ($block->getSelectors() as $selector) {
            $scoped = $this->scopeSelector($selector instanceof Selector ? $selector->getSelector() : (string) $selector, $scope);
            if ($scoped !== null) {
                $selectors[] = $scoped;
            }
        }

        if ($selectors === []) {
            $dropped++;

            return false;
        }

        foreach ($block->getDeclarations() as $declaration) {
            if (! $this->allowDeclaration($declaration)) {
                $block->removeDeclaration($declaration);
                $dropped++;

                continue;
            }
            // !important 는 지운다 — 사이트 템플릿 서식을 억지로 덮지 못하게
            $declaration->setIsImportant(false);
        }

        if ($block->getDeclarations() === []) {
            return false;
        }

        $block->setSelectors($selectors);

        return true;
    }

    /**
     * 선택자 하나를 가둡니다 — id 선택자·문서 전체 선택자(html·body·:root·* 만으로 된 것)는 버린다.
     *
     * @param  string  $selector  원래 선택자
     * @param  string  $scope  가둠 선택자
     * @return string|null 가둔 선택자 (버리면 null)
     */
    private function scopeSelector(string $selector, string $scope): ?string
    {
        $selector = trim($selector);
        if ($selector === '' || $this->hasForbiddenToken($selector)) {
            return null;
        }

        // 따옴표 안 문자열을 빼고 본 선택자 — id 판정과 class 접두사가 문자열 안을 건드리지 않게
        $bare = (string) preg_replace('/"[^"]*"|\'[^\']*\'/', '""', $selector);
        if (str_contains($bare, '#')) {
            return null;
        }

        $tokens = preg_split('/[\s>+~,]+/', trim($bare)) ?: [];
        $documentOnly = $tokens !== [] && array_reduce($tokens, fn ($carry, $token) => $carry && in_array(strtolower($token), ['html', 'body', ':root', '*', ''], true), true);
        if ($documentOnly) {
            return null;
        }

        $prefixed = (string) preg_replace_callback(
            '/"[^"]*"|\'[^\']*\'|\.(-?[_a-zA-Z][_a-zA-Z0-9-]*)/',
            fn (array $m) => isset($m[1]) && $m[1] !== '' ? '.'.self::CLASS_PREFIX.$m[1] : $m[0],
            $selector
        );

        return $scope.' '.$prefixed;
    }

    /**
     * 선언 하나를 남길지 판정합니다 — 허용 속성·값 규칙.
     *
     * @param  Declaration  $declaration  선언
     * @return bool 남기면 true
     */
    private function allowDeclaration(Declaration $declaration): bool
    {
        $property = strtolower(trim($declaration->getPropertyName()));
        if (! in_array($property, self::ALLOWED_PROPERTIES, true)) {
            return false;
        }

        $value = $declaration->getValue();
        $text = strtolower(trim(is_object($value) && method_exists($value, 'render') ? $value->render(OutputFormat::createCompact()) : (string) $value));

        if ($text === '' || $this->hasForbiddenToken($text)) {
            return false;
        }

        if ($property === 'position' && ! in_array($text, self::ALLOWED_POSITIONS, true)) {
            return false;
        }

        if ($property === 'z-index') {
            if (preg_match('/^-?\d+$/', $text) !== 1) {
                return false;
            }
            $z = (int) $text;
            if ($z < 0 || $z > 10) {
                return false;
            }
        }

        return true;
    }

    /**
     * 금지 조각이 있는지 확인합니다.
     *
     * @param  string  $text  검사할 문자열
     * @return bool 있으면 true
     */
    private function hasForbiddenToken(string $text): bool
    {
        $lower = strtolower($text);
        foreach (self::FORBIDDEN_VALUE_TOKENS as $token) {
            if (str_contains($lower, $token)) {
                return true;
            }
        }

        return false;
    }
}
