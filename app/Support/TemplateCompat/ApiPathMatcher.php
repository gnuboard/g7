<?php

namespace App\Support\TemplateCompat;

/**
 * 레이아웃이 부르는 API 주소와 서버 라우트를 대조하는 순수 규칙 모음.
 *
 * 레이아웃의 주소에는 표현식이 섞인다(`/api/a/{{id}}`, `{{'/api/a/' + x + '/b'}}`, 삼항 갈래). 동적인 값은 와일드카드 세그먼트 `*` 로
 * 바꿔 비교한다. 호출의 `*` 는 **라우트 매개변수와만** 맞고 같은 자리의 고정 글자(`bulk`·`check-email`)와는 맞지 않는다 — 맞추면
 * 사라진 라우트를 옆 라우트가 대신해 누락을 놓친다.
 * 여러 세그먼트가 될 수 있는 동적 값(`{{x ?? 'a/b'}}`)은 `**` 로 두어 남은 주소 전부와 맞춘다 — 모르는 것을 없다고 하지 않는다.
 */
final class ApiPathMatcher
{
    /** 나머지 세그먼트 전부와 맞는 표시 — 라우트의 `{path}` + `.*` 제약, 호출의 여러 세그먼트 동적 값 */
    public const REST = '**';

    /**
     * 주소를 비교용 모양으로 바꿉니다 — 질의 문자열을 떼고 동적 세그먼트를 `*` 로 둔다.
     *
     * @param  string  $path  레이아웃의 주소 또는 라우트 URI
     * @return string `/api/…` 모양의 경로
     */
    public static function normalize(string $path): string
    {
        $path = (string) preg_replace_callback('/\{\{(.*?)\}\}/s', static fn (array $m): string => self::wildcardFor($m[1]), $path);
        $path = (string) preg_replace('/[?#].*$/s', '', $path);
        $position = strpos($path, '/api/');
        if ($position !== false && $position > 0) {
            $path = substr($path, $position);
        }

        $segments = array_map(
            static fn (string $segment): string => str_contains($segment, self::REST)
                ? self::REST
                : (preg_match('/[*{}]|^:/', $segment) === 1 ? '*' : $segment),
            array_values(array_filter(explode('/', $path), static fn (string $segment): bool => $segment !== '')),
        );

        return '/'.implode('/', $segments);
    }

    /**
     * 문자열 값 하나에서 API 주소를 모읍니다(정규화 전). 표현식 밖에 `/api/` 가 있으면 한 주소로 본다.
     *
     * @param  mixed  $value  레이아웃 값
     * @return array<int, string> 주소 목록
     */
    public static function extract(mixed $value): array
    {
        if (! is_string($value) || ! str_contains($value, '/api/')) {
            return [];
        }

        $outside = array_map(
            static fn (string $branch): string => (string) preg_replace_callback('/\{\{(.*?)\}\}/s', static fn (array $m): string => self::wildcardFor($m[1]), $branch),
            self::literalBranches($value),
        );
        $position = strpos($outside[0], '/api/');
        if ($position !== false) {
            return array_map(static fn (string $branch): string => substr($branch, (int) strpos($branch, '/api/')), $outside);
        }

        $paths = [];
        preg_match_all('/\{\{(.*?)\}\}/s', $value, $matches);
        foreach ($matches[1] as $expression) {
            array_push($paths, ...self::fromExpression($expression));
        }

        return $paths;
    }

    /**
     * 주소 가운데서 고정 글자 둘 중 하나를 고르는 삼항(`{{회원 ? 'user' : 'guest'}}`)을 갈래별 주소로 폅니다.
     *
     * 동적 값(`*`)으로 두면 라우트의 고정 글자와 맞지 않아 멀쩡한 주소를 없다고 알린다. 한쪽이라도 고정 글자가 아니면 동적 값이다.
     *
     * @param  string  $value  레이아웃 값
     * @return array<int, string> 갈래별 값 (없으면 원래 값 하나)
     */
    private static function literalBranches(string $value): array
    {
        $pattern = '/\{\{(?:(?!\}\}).)*?[^?]\?(?![.?])\s*([\'"])([\w.-]+)\1\s*:\s*([\'"])([\w.-]+)\3\s*\}\}/s';
        $branches = [$value];
        while (preg_match($pattern, $branches[0]) === 1) {
            $next = [];
            foreach ($branches as $branch) {
                foreach ([2, 4] as $group) {
                    $next[] = (string) preg_replace_callback($pattern, static fn (array $m): string => $m[$group], $branch, 1);
                }
            }
            $branches = $next;
        }

        return array_values(array_unique($branches));
    }

    /**
     * 표현식 안의 주소 리터럴을 모읍니다 — `'/api/a/' + x + '/b'` 는 `/api/a/{값}/b`, 삼항의 리터럴은 각각 별도 주소다.
     *
     * 같은 괄호 깊이의 `+` 로 이어지는 피연산자만 주소에 붙이고, 괄호 안의 리터럴(`?? 'mail'` 등)은 동적 값의 일부로 본다.
     *
     * @param  string  $expression  `{{ }}` 안의 식
     * @return array<int, string> 주소 목록
     */
    public static function fromExpression(string $expression): array
    {
        $paths = [];
        $depth = 0;
        /** @var array{text: string, depth: int, mode: string}|null $current mode: literal(리터럴 직후) · expect(`+` 뒤) · operand(동적 값 안) */
        $current = null;
        $length = strlen($expression);

        $finish = static function () use (&$current, &$paths): void {
            if ($current === null) {
                return;
            }
            $paths[] = $current['mode'] === 'literal' ? $current['text'] : self::appendWildcard($current['text']);
            $current = null;
        };

        for ($i = 0; $i < $length; $i++) {
            $char = $expression[$i];

            if ($char === "'" || $char === '"' || $char === '`') {
                [$literal, $i] = self::readLiteral($expression, $i);

                if ($current !== null && $depth === $current['depth'] && $current['mode'] === 'expect') {
                    $current['text'] .= $literal;
                    $current['mode'] = 'literal';

                    continue;
                }
                if ($current !== null && $depth === $current['depth'] && $current['mode'] === 'literal') {
                    $finish();
                }
                if ($current !== null) {
                    continue;
                }
                $position = strpos($literal, '/api/');
                if ($position !== false) {
                    $current = ['text' => substr($literal, $position), 'depth' => $depth, 'mode' => 'literal'];
                }

                continue;
            }

            if ($char === '(' || $char === '[' || $char === '{') {
                if ($current !== null && $depth === $current['depth'] && $current['mode'] === 'expect') {
                    $current['text'] = self::appendWildcard($current['text']);
                    $current['mode'] = 'operand';
                }
                $depth++;

                continue;
            }
            if ($char === ')' || $char === ']' || $char === '}') {
                $depth--;
                if ($current !== null && $depth < $current['depth']) {
                    $finish();
                }

                continue;
            }
            if ($current === null || $depth !== $current['depth'] || ctype_space($char)) {
                continue;
            }
            if ($char === '+') {
                $current['mode'] = 'expect';

                continue;
            }

            $next = $expression[$i + 1] ?? '';
            $previous = $i > 0 ? $expression[$i - 1] : '';
            $isTernary = $char === '?' && $next !== '.' && $next !== '?' && $previous !== '?';
            if ($isTernary || $char === ':' || $char === ',' || $char === ';' || $current['mode'] === 'literal') {
                $finish();

                continue;
            }
            if ($current['mode'] === 'expect') {
                $current['text'] = self::appendWildcard($current['text']);
                $current['mode'] = 'operand';
            }
        }
        $finish();

        return $paths;
    }

    /**
     * 메서드 값을 목록으로 풉니다 — 표현식(`{{route.id ? 'PUT' : 'POST'}}`)이면 그 안의 메서드 리터럴 각각.
     *
     * @param  mixed  $value  레이아웃의 `method` 값
     * @return array<int, string>|null 메서드 목록, 값이 없으면 null (`*` 는 알 수 없음)
     */
    public static function methods(mixed $value): ?array
    {
        $method = is_string($value) ? trim($value) : '';
        if ($method === '') {
            return null;
        }
        if (! str_contains($method, '{{')) {
            return [strtoupper($method)];
        }

        preg_match_all('/[\'"](get|post|put|patch|delete)[\'"]/i', $method, $matches);
        $literals = array_values(array_unique(array_map('strtoupper', $matches[1])));

        return $literals !== [] ? $literals : ['*'];
    }

    /**
     * 주소와 메서드를 짝짓습니다 — 갈래 수가 같으면 순서대로(삼항끼리), 다르면 조합 전부.
     *
     * @param  array<int, string>  $paths  주소 목록
     * @param  array<int, string>  $methods  메서드 목록
     * @return array<int, array{method: string, path: string}> 정규화한 호출 목록
     */
    public static function pair(array $paths, array $methods): array
    {
        $calls = [];

        if (count($paths) > 1 && count($paths) === count($methods)) {
            foreach ($paths as $index => $path) {
                $calls[] = ['method' => $methods[$index], 'path' => self::normalize($path)];
            }

            return $calls;
        }

        foreach ($paths as $path) {
            foreach ($methods as $method) {
                $calls[] = ['method' => $method, 'path' => self::normalize($path)];
            }
        }

        return $calls;
    }

    /**
     * 호출 주소가 라우트와 맞는지 봅니다.
     *
     * @param  string  $call  정규화한 호출 주소
     * @param  string  $route  정규화한 라우트 주소
     * @return bool 맞으면 true
     */
    public static function matches(string $call, string $route): bool
    {
        $callSegments = array_values(array_filter(explode('/', $call), static fn (string $s): bool => $s !== ''));
        $routeSegments = array_values(array_filter(explode('/', $route), static fn (string $s): bool => $s !== ''));

        for ($i = 0, $max = max(count($callSegments), count($routeSegments)); $i < $max; $i++) {
            if (($routeSegments[$i] ?? null) === self::REST) {
                return isset($callSegments[$i]);
            }
            if (($callSegments[$i] ?? null) === self::REST) {
                return isset($routeSegments[$i]);
            }
            if (! isset($callSegments[$i], $routeSegments[$i])) {
                return false;
            }
            if ($routeSegments[$i] !== '*' && $routeSegments[$i] !== $callSegments[$i]) {
                return false;
            }
        }

        return true;
    }

    /**
     * 주소 안 표현식 하나를 와일드카드로 바꿉니다.
     *
     * 질의 문자열을 덧붙이는 식(`{{x ? '?a=' + x : ''}}`)은 `?` 로, 여러 세그먼트가 될 수 있는 식(값에 `/` 가 든 리터럴이 있거나
     * `….path` 처럼 주소 조각을 담은 값)은 `**` 로, 나머지는 `*` 로 둔다.
     *
     * @param  string  $expression  `{{ }}` 안의 식
     * @return string 와일드카드
     */
    private static function wildcardFor(string $expression): string
    {
        if (preg_match('/[\'"`]\?[^\'"`]*=/', $expression) === 1) {
            return '?';
        }

        return preg_match('#[\'"`][^\'"`\s/]+/[^\'"`\s]+[\'"`]|\.(?:path|url|uri|endpoint)\s*$#i', $expression) === 1 ? self::REST : '*';
    }

    /**
     * 동적 피연산자 자리에 와일드카드를 붙입니다 — 질의 문자열 뒤면 붙이지 않고, 세그먼트 중간이면 새 세그먼트로 연다.
     *
     * @param  string  $text  지금까지의 주소
     * @return string 와일드카드를 붙인 주소
     */
    private static function appendWildcard(string $text): string
    {
        if (str_contains($text, '?') || str_ends_with($text, '*')) {
            return $text;
        }

        return str_ends_with($text, '/') ? $text.'*' : $text.'/*';
    }

    /**
     * 따옴표로 시작하는 문자열 리터럴을 읽습니다. 템플릿 리터럴의 `${…}` 는 `*` 로 둔다.
     *
     * @param  string  $expression  식
     * @param  int  $start  여는 따옴표 위치
     * @return array{0: string, 1: int} [리터럴 값, 닫는 따옴표 위치]
     */
    private static function readLiteral(string $expression, int $start): array
    {
        $quote = $expression[$start];
        $length = strlen($expression);
        $value = '';

        for ($i = $start + 1; $i < $length && $expression[$i] !== $quote; $i++) {
            if ($expression[$i] === '\\') {
                $value .= $expression[++$i] ?? '';

                continue;
            }
            if ($quote === '`' && $expression[$i] === '$' && ($expression[$i + 1] ?? '') === '{') {
                $nested = 1;
                for ($i += 2; $i < $length; $i++) {
                    $nested += match ($expression[$i]) {
                        '{' => 1,
                        '}' => -1,
                        default => 0,
                    };
                    if ($nested === 0) {
                        break;
                    }
                }
                $value .= '*';

                continue;
            }
            $value .= $expression[$i];
        }

        return [$value, $i];
    }
}
