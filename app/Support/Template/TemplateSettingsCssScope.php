<?php

namespace App\Support\Template;

/**
 * 설정 화면 묶음 CSS 가 화면 뿌리 클래스 안에 갇혀 있는지 판정합니다 (공개 #167).
 *
 * 공개 규약(`docs/extension/template-settings.md` 「5-1. 템플릿이 공급하는 것」)은 설정 CSS 를 화면 뿌리 클래스 안으로
 * 좁히라고 적고 있다. 손으로 쓴 의미 클래스는 `@variant`·중첩으로 좁혀지지만 Tailwind 가 만드는 **유틸리티는 범위가
 * 없다**. 그 CSS 가 관리자 화면에 실리면 같은 `@layer utilities`·같은 특이도(0,1,0)인 활성 관리자 템플릿의 반응형 변형
 * 규칙(`lg:grid-cols-4` 등)을 「나중에 왔다」는 이유로 이긴다 — 빌드도 테스트도 조용하고 1024px 이상에서 브라우저를
 * 열어야만 드러난다.
 *
 * 이 클래스는 **설치·업데이트 검증 경고**가 쓴다 — 설치를 막지 않는다. 기존 사이트가 업데이트 뒤 템플릿을 못 쓰게
 * 되는 쪽이 더 나쁘기 때문이다. 번들 템플릿에 대해서는 빌드 후처리(`templates/{식별자}/scripts/scope-settings-css.mjs`)가
 * 애초에 산출물을 가두므로 이 경고가 뜨지 않는다.
 *
 * 파싱은 중괄호 균형 스캔이다 — 정규식은 중첩 `@media`·주석 속 `}`·문자열 속 중괄호를 가르지 못한다.
 */
class TemplateSettingsCssScope
{
    /**
     * 가두는 대상 레이어 — 유틸리티·부품 규칙만 본다. 색·간격 변수(`theme`)·초기화(`base`)는 전역이어야 동작한다.
     */
    private const SCOPED_LAYERS = ['utilities', 'components'];

    /**
     * 안쪽으로 내려가는 조건부 묶음 규칙 — 미디어 조건 안의 규칙도 같은 레이어에 들어간다.
     */
    private const NESTING_AT_RULES = ['media', 'supports', 'container', 'layer'];

    /**
     * 가두지 않는 셀렉터 머리 — 전역이어야 동작한다.
     */
    private const GLOBAL_SELECTOR_HEADS = [':root', ':host', 'html', '@'];

    /**
     * 템플릿의 화면 뿌리 클래스를 정합니다.
     *
     * `template.json` 의 `assets.settings_scope` 선언이 있으면 그 값, 없으면 규약 기본값 `.{식별자}-settings`.
     *
     * 선언은 `assets.css` **안**이 아니라 그 형제 자리다 — 템플릿의 `assets.css` 는 CSS 파일 경로
     * **배열**로 소비되므로(`CollectsTemplateStylesheets`·`SeoRenderer::templateCssUrls()`), 거기에
     * 키를 넣어 객체로 만들면 그 템플릿의 스타일시트 선언이 통째로 사라진다. 모듈·플러그인의
     * `assets.css.namespace` 는 그쪽 `assets.css` 가 애초에 객체라서 성립하는 것이고 템플릿은 다르다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @param  array<string, mixed>  $manifest  template.json 데이터
     * @return string 뿌리 클래스 (`.` 포함)
     */
    public static function rootClass(string $identifier, array $manifest): string
    {
        $declared = $manifest['assets']['settings_scope'] ?? null;

        if (is_string($declared) && trim($declared) !== '') {
            $value = trim($declared);

            return str_starts_with($value, '.') ? $value : '.'.$value;
        }

        return '.'.$identifier.'-settings';
    }

    /**
     * 뿌리 밖 셀렉터 목록을 돌려줍니다.
     *
     * `@layer utilities|components` 를 쓰는 빌드는 **그 레이어만** 판정한다 — 레이어 밖 규칙은 관리자 템플릿
     * 유틸리티와 같은 자리에 들어가지 않는다(벤더 접두 CSS 가 레이어 없이 들어와 있다). 레이어를 쓰지 않는
     * 손글씨 CSS 는 셀렉터 전부가 한 `-settings` 접두를 공유하면 통과한다.
     *
     * @param  string  $css  설정 묶음 CSS 원문
     * @param  string  $rootClass  뿌리 클래스 (`.` 포함)
     * @return array<int, string> 뿌리 밖 셀렉터
     */
    public static function violations(string $css, string $rootClass): array
    {
        $layered = [];
        $unlayered = [];
        $hasScopedLayer = false;
        $length = strlen($css);
        $i = 0;

        while ($i < $length) {
            if (ctype_space($css[$i])) {
                $i++;

                continue;
            }

            if ($css[$i] === '/' && ($css[$i + 1] ?? '') === '*') {
                $i = self::skipTrivia($css, $i);

                continue;
            }

            [$end, $braceAt] = self::readChunk($css, $i);

            if ($braceAt < 0) {
                $i = $end;

                continue;
            }

            $head = substr($css, $i, $braceAt - $i);
            $inner = substr($css, $braceAt + 1, $end - $braceAt - 2);
            $layer = self::layerNameOf($head);

            if ($layer !== '' && in_array($layer, self::SCOPED_LAYERS, true)) {
                $hasScopedLayer = true;
                self::collectSelectors($inner, $layered);
            } elseif ($layer === '' && self::atRuleName($head) === null) {
                foreach (self::splitSelectorList($head) as $part) {
                    $selector = trim($part);

                    if ($selector !== '') {
                        $unlayered[] = $selector;
                    }
                }
            }

            $i = $end;
        }

        if ($hasScopedLayer) {
            return array_values(array_filter(
                $layered,
                fn (string $selector) => ! self::isGlobalHead($selector) && ! self::containsRootClass($selector, $rootClass)
            ));
        }

        return self::unscopedHandWritten($unlayered, $rootClass);
    }

    /**
     * 손글씨 CSS(`@layer` 없음)가 한 뿌리 접두 안에 모여 있는지 봅니다.
     *
     * 규약 기본값이 아니어도 모든 셀렉터가 같은 `-settings` 접두를 공유하면 그 CSS 는 자기 화면 밖으로 새지 않는다 —
     * 학습용 템플릿이 `.hello-settings` 접두로 쓰는 형태다.
     *
     * @param  array<int, string>  $selectors  레이어 밖 셀렉터 목록
     * @param  string  $rootClass  규약 뿌리 클래스 (`.` 포함)
     * @return array<int, string> 위반 셀렉터
     */
    private static function unscopedHandWritten(array $selectors, string $rootClass): array
    {
        $candidates = array_values(array_filter($selectors, fn (string $s) => ! self::isGlobalHead($s)));

        if ($candidates === []) {
            return [];
        }

        $byContract = array_values(array_filter($candidates, fn (string $s) => ! self::containsRootClass($s, $rootClass)));

        if ($byContract === []) {
            return [];
        }

        $tokens = array_map([self::class, 'firstClassToken'], $candidates);

        if (in_array(null, $tokens, true)) {
            return $byContract;
        }

        $shortest = $tokens[0];

        foreach ($tokens as $token) {
            if (strlen($token) < strlen($shortest)) {
                $shortest = $token;
            }
        }

        if (! str_ends_with($shortest, '-settings')) {
            return $byContract;
        }

        return array_values(array_filter(
            $candidates,
            fn (string $s) => ! str_starts_with((string) self::firstClassToken($s), $shortest)
        ));
    }

    /**
     * 블록 안의 스타일 규칙 셀렉터를 모읍니다 (중첩 조건부 규칙 안쪽까지).
     *
     * 스타일 규칙 안쪽은 보지 않는다 — 중첩 셀렉터는 부모 기준으로 풀리므로 부모가 갇히면 함께 갇힌다.
     *
     * @param  string  $body  블록 안쪽 원문
     * @param  array<int, string>  $out  셀렉터를 담을 배열
     * @return void 반환값 없음
     */
    private static function collectSelectors(string $body, array &$out): void
    {
        $length = strlen($body);
        $i = 0;

        while ($i < $length) {
            if (ctype_space($body[$i])) {
                $i++;

                continue;
            }

            if ($body[$i] === '/' && ($body[$i + 1] ?? '') === '*') {
                $i = self::skipTrivia($body, $i);

                continue;
            }

            [$end, $braceAt] = self::readChunk($body, $i);

            if ($braceAt < 0) {
                $i = $end;

                continue;
            }

            $head = substr($body, $i, $braceAt - $i);
            $inner = substr($body, $braceAt + 1, $end - $braceAt - 2);
            $name = self::atRuleName($head);

            if ($name === null) {
                foreach (self::splitSelectorList($head) as $part) {
                    $selector = trim($part);

                    if ($selector !== '') {
                        $out[] = $selector;
                    }
                }
            } elseif (in_array($name, self::NESTING_AT_RULES, true)) {
                self::collectSelectors($inner, $out);
            }

            $i = $end;
        }
    }

    /**
     * 주석·문자열을 건너뛰며 한 글자 앞으로 갑니다.
     *
     * @param  string  $css  원문
     * @param  int  $i  현재 위치
     * @return int 다음 위치
     */
    private static function skipTrivia(string $css, int $i): int
    {
        if ($css[$i] === '/' && ($css[$i + 1] ?? '') === '*') {
            $end = strpos($css, '*/', $i + 2);

            return $end === false ? strlen($css) : $end + 2;
        }

        // 백슬래시 이스케이프는 한 덩어리다 — 셀렉터의 이스케이프된 따옴표를 문자열 시작으로 읽으면
        // 그 뒤의 `@layer utilities{` 블록을 통째로 놓친다(선례: 층 평탄화 사례 66)
        if ($css[$i] === '\\') {
            return $i + 2;
        }

        if ($css[$i] === '"' || $css[$i] === "'") {
            $quote = $css[$i];
            $j = $i + 1;
            $length = strlen($css);

            while ($j < $length && $css[$j] !== $quote) {
                $j += $css[$j] === '\\' ? 2 : 1;
            }

            return $j + 1;
        }

        return $i + 1;
    }

    /**
     * 한 덩어리의 끝 위치를 찾습니다.
     *
     * @param  string  $css  원문
     * @param  int  $start  시작 위치
     * @return array{0: int, 1: int} 끝 위치와 여는 중괄호 위치(없으면 -1)
     */
    private static function readChunk(string $css, int $start): array
    {
        $length = strlen($css);
        $i = $start;
        $depth = 0;
        $braceAt = -1;

        while ($i < $length) {
            $c = $css[$i];

            if ($c === '/' || $c === '\\' || $c === '"' || $c === "'") {
                $next = self::skipTrivia($css, $i);

                if ($next !== $i + 1) {
                    $i = $next;

                    continue;
                }
            }

            if ($c === '{') {
                if ($depth === 0) {
                    $braceAt = $i;
                }
                $depth++;
                $i++;

                continue;
            }

            if ($c === '}') {
                $depth--;
                $i++;

                if ($depth === 0) {
                    return [$i, $braceAt];
                }

                continue;
            }

            if ($c === ';' && $depth === 0) {
                return [$i + 1, -1];
            }

            $i++;
        }

        return [$length, $braceAt];
    }

    /**
     * 셀렉터 목록을 최상위 쉼표로 나눕니다 — 괄호·대괄호·문자열 안의 쉼표는 자르지 않는다.
     *
     * @param  string  $selector  셀렉터 목록
     * @return array<int, string> 셀렉터 조각
     */
    private static function splitSelectorList(string $selector): array
    {
        $parts = [];
        $depth = 0;
        $last = 0;
        $i = 0;
        $length = strlen($selector);

        while ($i < $length) {
            $c = $selector[$i];

            if ($c === '\\' || $c === '"' || $c === "'") {
                $i = self::skipTrivia($selector, $i);

                continue;
            }

            if ($c === '(' || $c === '[') {
                $depth++;
            } elseif ($c === ')' || $c === ']') {
                $depth--;
            } elseif ($c === ',' && $depth === 0) {
                $parts[] = substr($selector, $last, $i - $last);
                $last = $i + 1;
            }

            $i++;
        }

        $parts[] = substr($selector, $last);

        return $parts;
    }

    /**
     * 셀렉터가 뿌리 클래스를 클래스 토큰 그대로 포함하는지 봅니다.
     *
     * `.foo-settings` 를 찾을 때 `.foo-settings-extra` 를 포함으로 세지 않는다.
     *
     * @param  string  $selector  셀렉터 조각
     * @param  string  $rootClass  뿌리 클래스 (`.` 포함)
     * @return bool 포함하면 true
     */
    private static function containsRootClass(string $selector, string $rootClass): bool
    {
        $from = 0;

        while (true) {
            $at = strpos($selector, $rootClass, $from);

            if ($at === false) {
                return false;
            }

            $after = $selector[$at + strlen($rootClass)] ?? null;

            if ($after === null || preg_match('/[A-Za-z0-9_-]/', $after) !== 1) {
                return true;
            }

            $from = $at + strlen($rootClass);
        }
    }

    /**
     * 셀렉터에서 첫 클래스 토큰을 꺼냅니다 (`.dark ` 선행은 건너뛴다).
     *
     * @param  string  $selector  셀렉터 조각
     * @return string|null 첫 클래스 토큰 (`.` 포함, 없으면 null)
     */
    private static function firstClassToken(string $selector): ?string
    {
        $body = ltrim((string) preg_replace('/^\.dark(\s+|(?=[>+~]))/', '', $selector));

        return preg_match('/^\.((?:\\\\.|[A-Za-z0-9_-])+)/', $body, $m) === 1 ? '.'.$m[1] : null;
    }

    /**
     * 전역이어야 동작하는 셀렉터 머리인지 봅니다.
     *
     * @param  string  $selector  셀렉터 조각
     * @return bool 전역 머리면 true
     */
    private static function isGlobalHead(string $selector): bool
    {
        foreach (self::GLOBAL_SELECTOR_HEADS as $head) {
            if (str_starts_with($selector, $head)) {
                return true;
            }
        }

        return false;
    }

    /**
     * at-rule 이름을 꺼냅니다.
     *
     * @param  string  $head  규칙 머리
     * @return string|null at-rule 이름 (at-rule 이 아니면 null)
     */
    private static function atRuleName(string $head): ?string
    {
        $trimmed = ltrim($head);

        if (! str_starts_with($trimmed, '@')) {
            return null;
        }

        return preg_match('/^@([A-Za-z-]+)/', $trimmed, $m) === 1 ? strtolower($m[1]) : '';
    }

    /**
     * `@layer <이름>` 머리에서 레이어 이름을 꺼냅니다.
     *
     * 레이어 머리에 주석이 붙어 오는 경우가 있다(`/*! tailwindcss … *&#47;@layer properties{`).
     *
     * @param  string  $head  규칙 머리
     * @return string 레이어 이름 (소문자, 없으면 빈 문자열)
     */
    private static function layerNameOf(string $head): string
    {
        $at = strrpos($head, '*/');
        $tail = $at === false ? $head : substr($head, $at + 2);

        return preg_match('/^@layer\s+([^{]*)$/i', ltrim($tail), $m) === 1 ? strtolower(trim($m[1])) : '';
    }
}
