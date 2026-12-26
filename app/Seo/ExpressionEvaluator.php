<?php

namespace App\Seo;

use App\Support\LocalizedValue;
use Illuminate\Support\Arr;

class ExpressionEvaluator
{
    /**
     * 진단 경계 안에 들어와 있는 깊이 — 가장 바깥 진입점 하나만 예외를 잡고 진단을 남긴다.
     */
    private int $guardDepth = 0;
    /**
     * 파이프 레지스트리
     */
    private PipeRegistry $pipeRegistry;

    /**
     * 템플릿 번역 사전
     */
    private array $translations = [];

    /**
     * SEO 상태 오버라이드 (seo-config.json의 seo_overrides)
     *
     * 구조: { "_local": { "collapsedReplies": { "*": false } } }
     * 와일드카드 "*" 키는 동적 접근 시 기본값을 반환합니다.
     */
    private array $seoOverrides = [];

    /**
     * 번역 면제 바인딩 접두사 (`{{raw:expr}}`)
     *
     * 프론트엔드 `rawMarkers.ts` 의 RAW_PREFIX 와 동일해야 합니다.
     */
    private const RAW_PREFIX = 'raw:';

    /**
     * 인라인 `$t:` 번역 토큰 패턴 — 정본 1곳.
     *
     * `$t:defer:` 접두사도 받는다. 봇 화면에는 지연 개념이 없어 같은 키로 즉시 해석한다.
     * 종전에는 이 패턴의 사본이 매퍼에도 있었는데 사본에만 `(?:defer:)?` 가 빠져 `$t:defer`
     * 까지만 매치되고 `:키` 파편이 출력됐다. 사본을 두지 않고 이 상수를 함께 쓴다.
     */
    private const TRANSLATION_TOKEN_PATTERN = '/\$t:(?:defer:)?([\w.\-]+(?:\|[\w.\-]+=[\w.\-{}]+)*)/';

    /** `raw:` 바인딩 값을 번역하는 동안 대신 넣어 두는 자리 표식 (U+FDD2, 브라우저 `RAW_PLACEHOLDER_MARKER` 와 같은 글자) */
    private const RAW_PLACEHOLDER = "\u{FDD2}";

    /**
     * 평가기를 생성합니다.
     *
     * 파이프는 화면 쪽과 같은 이름·같은 순서로 풀어야 하므로 전용 레지스트리를 함께 만든다.
     */
    public function __construct()
    {
        $this->pipeRegistry = new PipeRegistry;
    }

    /**
     * 파이프 레지스트리를 반환합니다.
     *
     * @return PipeRegistry 파이프 레지스트리 인스턴스
     */
    public function getPipeRegistry(): PipeRegistry
    {
        return $this->pipeRegistry;
    }

    /**
     * 템플릿 번역 사전을 설정합니다.
     *
     * @param  array  $translations  번역 사전 (dot notation 접근 가능)
     * @return void 없음
     */
    public function setTranslations(array $translations): void
    {
        $this->translations = $translations;
    }

    /**
     * SEO 상태 오버라이드를 설정합니다.
     *
     * seo-config.json의 seo_overrides 섹션으로, SEO 렌더링 시
     * _local/_global 상태에 기본값을 주입합니다.
     * 와일드카드("*")를 통해 동적 접근 시 기본값을 반환할 수 있습니다.
     *
     * @param  array  $overrides  오버라이드 정의 (예: {"_local": {"collapsedReplies": {"*": false}}})
     * @return void 없음
     */
    public function setSeoOverrides(array $overrides): void
    {
        $this->seoOverrides = $overrides;
    }

    /**
     * 표현식이 포함된 문자열을 평가합니다.
     *
     * @param  string  $expression  표현식 문자열
     * @param  array  $context  데이터 컨텍스트
     * @return string 평가된 문자열
     */
    /**
     * 표현식을 평가하여 원본 값(배열/객체 포함)을 반환합니다.
     *
     * text_format의 dot notation 등에서 객체 prop을 해석할 때 사용합니다.
     * 단일 {{expr}} 패턴일 때만 원본 값을 반환하고, 복합 표현식은 문자열을 반환합니다.
     *
     * @param  string  $expression  표현식
     * @param  array  $context  데이터 컨텍스트
     * @return mixed 원본 값 (배열, 문자열, 숫자 등)
     */
    public function evaluateRaw(string $expression, array $context): mixed
    {
        // 단일 {{expr}} 패턴인 경우 원본 값 반환
        $trimmed = trim($expression);
        if ($this->isSingleBinding($trimmed)) {
            // 식 하나의 계산 오류는 그 값(null)에만 가둔다 — 호출부(30곳 이상)마다 try 를 두지 않는다(7.2.3)
            return $this->guard($trimmed, fn () => $this->evaluateSingleBindingRaw($trimmed, $context), null);
        }

        // 복합 표현식은 문자열로 반환
        return $this->evaluate($expression, $context);
    }

    /**
     * 단일 `{{expr}}` 바인딩 하나를 원본 값으로 계산합니다 (`evaluateRaw()` 의 본체).
     *
     * @param  string  $trimmed  앞뒤 공백을 뗀 단일 바인딩 (`{{…}}`)
     * @param  array  $context  데이터 컨텍스트
     * @return mixed 원본 값
     *
     * @since 7.2.3
     */
    private function evaluateSingleBindingRaw(string $trimmed, array $context): mixed
    {
        $expr = trim(substr($trimmed, 2, -2));

        // raw: 접두사 제거 — 남겨 두면 콜론이 식의 일부로 파싱돼 평가가 실패한다.
        $rawExempt = false;
        if (str_starts_with($expr, self::RAW_PREFIX)) {
            $rawExempt = true;
            $expr = trim(substr($expr, strlen(self::RAW_PREFIX)));
        }

        // 파이프 표현식: 원본 값을 파이프로 변환 후 반환
        if (PipeRegistry::hasPipes($expr)) {
            [$baseExpr, $pipes] = PipeRegistry::splitPipes($expr);
            $value = $this->resolveToValue($baseExpr, $context);

            foreach ($pipes as $pipeExpr) {
                $parsed = PipeRegistry::parsePipeExpression($pipeExpr);
                if ($this->pipeRegistry->has($parsed['name'])) {
                    $value = $this->pipeRegistry->execute($parsed['name'], $value, $parsed['args']);
                }
            }

            return $value;
        }

        // 비교·논리 연산은 값 경로의 연산자 처리로 푼다 — 비교는 참/거짓, `||`·`&&` 는 고른 피연산자의 원래 값.
        // 종전에는 문자열 경로(`evaluate()`)로 돌린 뒤 'true'/'false' 만 bool 로 되돌려 `(목록 ?? []).length || 0` 이
        // 글자 '3' 이 됐다(브라우저는 수 3, 7.2.3). 글자 결과의 인라인 `$t:` 토큰은 종전처럼 번역한다.
        if ($this->isBooleanExpression($expr)) {
            $value = $this->resolveToValue($expr, $context);

            return is_string($value) && ! $rawExempt ? $this->translateInlineTokens($value, $context, $trimmed) : $value;
        }

        // 연산자/함수 호출/리터럴/묶음 뒤 접근/백틱 문자열이 포함된 표현식은 resolveToValue로 처리
        if (str_contains($expr, '??') || str_contains($expr, '?') || preg_match('/[\w$]+\s*\(/', $expr)
            || str_starts_with($expr, '{') || str_starts_with($expr, '(') || str_starts_with($expr, '[')
            || str_starts_with($expr, '`') || str_contains($expr, '...')
            || count($this->splitTopLevelPlus($expr)) > 1 || $this->hasTopLevelArithmetic($expr)) {
            return $this->resolveToValue($expr, $context);
        }

        return $this->resolvePath($expr, $context);
    }

    /**
     * 식 계산 하나를 오류 경계로 감쌉니다 — 오류는 그 값에만 가두고 진단 한 건을 남깁니다.
     *
     * 평가기의 공개 진입점(`evaluate()` 의 바인딩 하나, `evaluateRaw()` 의 단일 바인딩, 번역 패스)만 이 경계를 쓴다.
     * 진입점이 안에서 다른 진입점을 부르면(예: `evaluateRaw()` → `evaluate()`) 가장 바깥 하나만 잡는다.
     *
     * @param  string  $expression  진단에 남길 식 원문
     * @param  callable  $fn  계산
     * @param  mixed  $fallback  오류일 때 돌려줄 값 (문자열 경로 `''`, 값 경로 null)
     * @return mixed 계산 결과 또는 대체 값
     *
     * @since 7.2.3
     */
    private function guard(string $expression, callable $fn, mixed $fallback): mixed
    {
        if ($this->guardDepth > 0) {
            return $fn();
        }

        $this->guardDepth++;
        try {
            return $fn();
        } catch (\Throwable $e) {
            // 진단은 평가기 밖 수집기에 남긴다 — 평가기를 모의 객체로 바꾸는 시험과 무관하게 이름표·기록이 동작한다
            ExpressionDiagnostics::instance()->record($expression, $e);

            return $fallback;
        } finally {
            $this->guardDepth--;
        }
    }

    /**
     * 진단 로그에 함께 남길 레이아웃 이름을 겁니다.
     *
     * @param  string|null  $name  레이아웃 이름 (없으면 null)
     * @return void 없음
     *
     * @since 7.2.3
     */
    public function setDiagnosticLayout(?string $name): void
    {
        ExpressionDiagnostics::instance()->setLayout($name);
    }

    /**
     * 계산 동안 식의 자리 이름표를 걸고, 끝나면 이전 이름표로 되돌립니다 (중첩 가능).
     *
     * 이름표는 편집기 봇 미리보기의 「계산하지 못한 식」 경고에 그대로 나간다 — 예: `computed.total`,
     * `vars.site_name`, `structured_data.offers.price`, `init.page`, `data_sources.posts.params.page`.
     *
     * @param  string  $source  자리 이름표
     * @param  callable  $fn  계산
     * @return mixed 계산 결과
     *
     * @since 7.2.3
     */
    public function withSource(string $source, callable $fn): mixed
    {
        return ExpressionDiagnostics::instance()->withSource($source, $fn);
    }

    /**
     * 쌓인 진단을 돌려주고 비웁니다.
     *
     * @return array<int, array{source: ?string, expression: string, message: string, exception_class: string}> 진단 목록
     *
     * @since 7.2.3
     */
    public function pullDiagnostics(): array
    {
        return ExpressionDiagnostics::instance()->pull();
    }

    /**
     * 값을 글자 자리에 그릴 글자로 바꿉니다 — 브라우저 `DataBindingEngine.formatValue` 와 같은 규칙.
     *
     * null 은 빈 글자, 배열·객체는 JSON(다국어 객체는 현재 로케일 값), 그 밖은 자바스크립트 `String(값)`.
     * 평가기 밖에서 식 결과를 글자로 내보내는 자리(매퍼·메타·데이터소스)가 PHP `(string)` 대신 쓴다 —
     * `(string)` 은 배열에서 예외를 내고 참거짓을 `'1'`/`''` 로 바꾼다.
     *
     * @param  mixed  $value  값
     * @return string 글자
     *
     * @since 7.2.3
     */
    public function stringify(mixed $value): string
    {
        return $this->valueToString($value);
    }

    /**
     * 표현식이 비교·논리 연산인지 판정합니다.
     *
     * 삼항(`? :`)과 화살표 함수(`=>`)는 결과가 참/거짓이 아니므로 제외합니다
     * (`??` 와 `?.` 은 삼항이 아니라 제외 대상에서 먼저 걷어냅니다).
     *
     * @param  string  $expr  `{{}}` 를 벗겨낸 표현식
     * @return bool 비교·논리 연산이면 true
     */
    private function isBooleanExpression(string $expr): bool
    {
        // 백틱 문자열 안의 `>`·`?` 를 연산자로 보지 않는다(7.2.3)
        $expr = ExpressionScanner::mask($expr);
        $normalized = str_replace(['??', '?.'], '', $expr);

        if (str_contains($normalized, '=>') || str_contains($normalized, '?')) {
            return false;
        }

        if (str_starts_with(trim($expr), '!')) {
            return true;
        }

        return preg_match('/(===|!==|==|!=|>=|<=|>|<|&&|\|\|)/', $normalized) === 1;
    }

    /**
     * 참/거짓 문자열을 bool 로 되돌립니다.
     *
     * `||` 처럼 피연산자 값을 그대로 돌려주는 연산도 있으므로, 참/거짓 문자열이
     * 아니면 원본 문자열을 유지합니다.
     *
     * @param  string  $value  평가 결과 문자열
     * @return mixed bool 또는 원본 문자열
     */
    private function coerceBooleanString(string $value): mixed
    {
        return match ($value) {
            'true' => true,
            'false' => false,
            default => $value,
        };
    }

    /**
     * 표현식이 단일 {{expr}} 바인딩 하나로만 구성되는지 판정합니다.
     *
     * `{{a}} - {{b}}` 처럼 바인딩이 둘 이상이면 false 를 반환해야 합니다.
     * 정규식 `/^\{\{(.+?)\}\}$/` 는 양끝 앵커 때문에 이런 다중 바인딩도 매치되어
     * 내부가 `a}} - {{b` 로 잘못 해석되므로, 중괄호 깊이를 직접 추적합니다.
     * 객체 리터럴(`{{ {outer: {inner: 'v'}} }}`)처럼 내부에 `}}` 가 등장하는
     * 경우까지 정확히 구분하기 위함입니다.
     *
     * @param  string  $trimmed  앞뒤 공백이 제거된 표현식
     * @return bool 단일 바인딩이면 true
     */
    private function isSingleBinding(string $trimmed): bool
    {
        // 백틱 문자열 안의 `{`·`}` 는 세지 않는다(7.2.3)
        $trimmed = ExpressionScanner::mask($trimmed);
        $length = strlen($trimmed);

        if ($length < 5 || ! str_starts_with($trimmed, '{{') || ! str_ends_with($trimmed, '}}')) {
            return false;
        }

        // 여는 `{{` 를 깊이 2 로 두고 스캔 — 마지막 문자 이전에 깊이가 0 이 되면 바인딩이 둘 이상
        $depth = 2;
        for ($i = 2; $i < $length; $i++) {
            $char = $trimmed[$i];

            if ($char === '{') {
                $depth++;

                continue;
            }

            if ($char !== '}') {
                continue;
            }

            $depth--;
            if ($depth === 0) {
                return $i === $length - 1;
            }
        }

        return false;
    }

    /**
     * ?? 연산자를 포함한 표현식을 원본 값으로 평가합니다.
     *
     * evaluateRaw에서 단일 {{expr ?? fallback}} 패턴 처리 시 사용됩니다.
     * 좌측 경로의 원본 값(배열/객체 등)을 유지하면서 null coalescing을 수행합니다.
     *
     * @param  string  $expr  표현식 ({{ }} 없이)
     * @param  array  $context  데이터 컨텍스트
     * @return mixed 해석된 원본 값
     */
    private function evaluateRawWithNullCoalescing(string $expr, array $context): mixed
    {
        $parts = $this->splitOutsideBrackets($expr, '??');
        if (count($parts) !== 2) {
            return $this->resolvePath($expr, $context);
        }

        $value = $this->resolvePath(trim($parts[0]), $context);
        if ($value !== null && $value !== '') {
            return $value;
        }

        $fallback = trim($parts[1]);

        // 빈 배열 리터럴 []
        if ($fallback === '[]') {
            return [];
        }

        // 따옴표 감싸인 문자열 리터럴
        if (preg_match('/^[\'"](.*)[\'"]\s*$/', $fallback, $m)) {
            return $m[1];
        }

        // 숫자 리터럴
        if (is_numeric($fallback)) {
            return $fallback + 0;
        }

        // 표현식으로 재귀 해석
        return $this->resolvePath($fallback, $context);
    }

    /**
     * SEO 메타 표현식을 컨텍스트와 함께 평가하여 최종 문자열을 반환합니다.
     *
     * `$t:` 번역 키 prefix, `{{path | pipe(arg)}}` 바인딩, 파이프 체인을 모두 지원합니다.
     *
     * @param  string  $expression  평가 대상 표현식 (예: `'$t:seo.title'`, `'{{post.title | upper}}'`)
     * @param  array<string, mixed>  $context  바인딩 컨텍스트 (route/post/locale 등)
     * @param  bool  $dropOrphanOperators  빈 바인딩 치환 뒤 남은 부호(`+`·`-`·`/`·`*`, 2글자 이하)를 지울지 — URL 자리(href·이동 경로)는 false
     * @return string 평가 결과 문자열 (해석 실패 시 원본 표현식 또는 빈 문자열)
     */
    public function evaluate(string $expression, array $context, bool $dropOrphanOperators = true): string
    {
        // $t: 번역 키 처리 (전체가 $t:로 시작하는 경우) — 인자 식의 계산 오류는 이 값에만 가둔다(7.2.3)
        if (str_starts_with($expression, '$t:')) {
            return (string) $this->guard($expression, fn () => $this->resolveTranslation($expression, $context, $expression), '');
        }

        // raw: 접두사(번역 면제 바인딩)를 벗기고 후처리 대상에서 제외한다.
        // React 는 `{{raw:expr}}` 의 접두사를 떼고 평가한 뒤 결과의 `$t:` 토큰을
        // 번역하지 않는다(rawMarkers). 여기서 접두사를 그대로 두면 콜론이 식의
        // 일부로 파싱되어 평가가 실패하고, 봇 화면에서만 값이 사라진다.
        $rawValues = [];
        $hasEmptyBinding = false;

        // {{binding | pipe}} 패턴 치환 (파이프 표현식 지원) — 바인딩 하나의 계산 오류는 그 바인딩(빈 글자)에만 가둔다.
        // 백틱 문자열 안의 `}}` 는 바인딩 끝이 아니다(7.2.3).
        $result = ExpressionScanner::replaceBindings($expression, function ($matches) use ($context, &$rawValues, &$hasEmptyBinding) {
            $expr = trim($matches[1]);

            $isRaw = str_starts_with($expr, self::RAW_PREFIX);
            if ($isRaw) {
                $expr = trim(substr($expr, strlen(self::RAW_PREFIX)));
            }

            $value = (string) $this->guard($matches[0], fn () => $this->evaluateBinding($expr, $context), '');
            if ($value === '') {
                $hasEmptyBinding = true;
            }
            if ($isRaw) {
                $rawValues[] = $value;

                return self::RAW_PLACEHOLDER.(count($rawValues) - 1).self::RAW_PLACEHOLDER;
            }

            return $value;
        });

        // 인라인 $t:key 토큰 해석 ({{}} 외부 텍스트 내 $t:key|param=value 패턴)
        // raw: 바인딩 값은 번역 면제 — 자리 표식으로 바꿔 두고 바깥 글자만 번역한 뒤 되돌린다. React 의 혼합 보간과 같다.
        // 종전에는 raw: 가 하나라도 있으면 전체를 번역하지 않아 옆에 적힌 `$t:` 문구가 키 그대로 나갔다(7.2.3)
        $result = (string) $this->guard($expression, fn () => $this->translateInlineTokens($result, $context, $expression), $result);
        if ($rawValues !== []) {
            $result = (string) preg_replace_callback(
                '/'.self::RAW_PLACEHOLDER.'(\d+)'.self::RAW_PLACEHOLDER.'/',
                static fn (array $m): string => $rawValues[(int) $m[1]] ?? '',
                $result
            );
        }

        // 후처리: 빈 {{}} 치환으로 남은 고립된 연산자/부호 정리 (예: "+{{미지원식()}}" → "")
        // 빈 바인딩이 있었을 때만 한다 — 정적 `/`(홈 링크 href)·`-`(빈 칸 표시)와 `/` 로 풀린 바인딩은 사람 화면처럼
        // 값 그대로다(7.1.1). URL 자리(호출자가 false)는 `/{{빈값}}` 의 `/` 도 남긴다.
        $cleaned = trim($result);
        if ($dropOrphanOperators && $hasEmptyBinding && $cleaned !== '' && strlen($cleaned) <= 2 && preg_match('/^[+\-\/*]+$/', $cleaned)) {
            return '';
        }

        return $result;
    }

    /**
     * $t: 번역 키를 해석합니다.
     *
     * `$t:defer:key` 형태(프론트엔드에서 렌더 시점까지 해석을 미루는 표기)도
     * 동일한 키로 취급합니다 — SEO는 서버에서 한 번에 해석하므로 지연 개념이
     * 없고, `defer:` 를 키에 포함시키면 사전 조회가 실패해 빈 문자열이 됩니다.
     *
     * 인자 값의 `{{식}}` 은 해석 전 원문(`$source`)에 글자 그대로 있을 때만 계산한다 — 데이터에서 온 식은 글자로 남긴다
     * (브라우저 engine-v1.103.0 과 같은 규칙, 7.2.3).
     *
     * @param  string  $expression  번역 표현식 ($t:key, $t:defer:key 또는 $t:key|param=value)
     * @param  array  $context  데이터 컨텍스트 (파라미터 값의 {{}} 표현식 해석용)
     * @param  mixed  $source  해석 전 원문 (레이아웃·설정에 적힌 글자 또는 배열). 없으면 식을 계산하지 않는다
     * @return string 번역된 문자열
     */
    private function resolveTranslation(string $expression, array $context = [], mixed $source = null): string
    {
        $key = substr($expression, 3);

        if (str_starts_with($key, 'defer:')) {
            $key = substr($key, 6);
        }

        // 파라미터 분리: $t:key|param1=value1|param2=value2
        // `{{…}}` 식 구간을 자리 표식으로 바꾼 뒤 나눈다 — 식 안의 파이프(`{{v | date}}`)·`||`·`=` 가 인자
        // 구분자로 읽히지 않는다. 값은 나눈 뒤에 풀어서 값에 든 `&`·`|`·`=` 도 그대로 남는다(브라우저 렌더러
        // engine-v1.80.1 과 같은 결과).
        $params = [];
        if (str_contains($key, '|')) {
            $bindings = [];
            $protectedKey = (string) preg_replace_callback('/\{\{(?:[^}]|\}(?!\}))*\}\}/', function ($m) use (&$bindings) {
                $bindings[] = $m[0];

                return "\u{FDD3}".(count($bindings) - 1)."\u{FDD4}";
            }, $key);
            $restore = static fn (string $text): string => (string) preg_replace_callback(
                '/\x{FDD3}(\d+)\x{FDD4}/u',
                fn ($m) => $bindings[(int) $m[1]] ?? $m[0],
                $text,
            );

            $parts = explode('|', $protectedKey);
            $key = $parts[0];
            foreach (array_slice($parts, 1) as $param) {
                if (str_contains($param, '=')) {
                    [$paramKey, $paramValue] = explode('=', $param, 2);
                    $paramValue = trim($restore($paramValue));

                    // {{}} 표현식이 포함된 파라미터 값을 해석 (파이프 포함 — evaluate() 와 같은 바인딩 규칙)
                    if (str_contains($paramValue, '{{') && ! empty($context)) {
                        $sources = self::paramSources($source);
                        $paramValue = (string) preg_replace_callback('/\{\{(?:[^}]|\}(?!\}))*\}\}/', function ($m) use ($context, $sources) {
                            if (! isset($sources[$m[0]])) {
                                return $m[0];
                            }

                            $expr = trim(substr($m[0], 2, -2));

                            if (str_starts_with($expr, self::RAW_PREFIX)) {
                                $expr = trim(substr($expr, strlen(self::RAW_PREFIX)));
                            }

                            return $this->evaluateBinding($expr, $context);
                        }, $paramValue);
                    }

                    $params[trim($paramKey)] = $paramValue;
                }
            }
        }

        return $this->translateKey($key, $params);
    }

    /**
     * 값 전체의 `$t:` 번역 토큰을 풉니다 — 봇 화면의 독립 번역 패스.
     *
     * 브라우저 렌더러는 props 를 ①바인딩 → ②번역 패스(`DynamicRenderer.resolveTranslationsDeep`)
     * 순으로 풀고, ②는 `{{` 포함 여부를 보지 않고 모든 값에 재귀로 돈다. 봇 화면에는 그 ②가
     * 독립 계층으로 없어서, 값을 `evaluate()` 로 꺼내지 않는 자리마다 `$t:키` 원문이 그대로
     * 나갔다(공개 #169). 이 메서드가 그 ②의 짝이다 — 바인딩을 해석한 **뒤**, 값을 내보내기
     * **전**에 한 번 통과시킨다(바인딩 앞에 두면 `{{a ?? '$t:k'}}` 같은 식을 깨뜨리고,
     * 이스케이프 뒤에 두면 토큰 경계를 잃는다).
     *
     * 갈래와 그 순서가 계약이다(뒤집지 않는다).
     *  1. 문자열 + 번역 면제(`$rawExempt`) → 그대로
     *  2. 문자열 + `$t:` 없음 → 그대로
     *  3. 문자열 + JSON 모양 → 그대로 (데이터의 일부다. `$t:` 판정을 먼저 해야 `{name}` 같은
     *     평범한 필드 패턴이 JSON 모양으로 오판돼 건너뛰어지지 않는다 — React 와 같은 순서)
     *  4. 문자열 → 인라인 토큰 번역
     *  5. 배열 + 액션 정의 모양 → 그대로 (액션 안의 `$t:` 는 실행 시점에 응답 문맥으로 번역된다)
     *  6. 배열 → 키를 보존해 재귀
     *  7. 정수·실수·참거짓·null·객체 → 그대로 (문자열로 바꾸면 봇 화면에만 `false` 글자가 나온다)
     *
     * `$t:defer:` 는 면제가 아니다 — 봇 화면에는 지연 개념이 없어 같은 키로 즉시 해석한다.
     *
     * @param  mixed  $value  번역할 값 (문자열·배열·스칼라)
     * @param  array  $context  데이터 컨텍스트 (번역 인자의 `{{}}` 해석용)
     * @param  bool  $rawExempt  번역 면제 바인딩(`{{raw:…}}`)의 결과인지 — 호출자가 원문으로 판정해 넘긴다
     * @param  mixed  $source  해석 전 원문 — 번역 인자 식은 여기 적힌 것만 계산한다. 없으면 계산하지 않는다 (7.2.3)
     * @return mixed 번역된 값 (구조·타입 보존)
     */
    public function resolveTranslationsDeep(mixed $value, array $context = [], bool $rawExempt = false, mixed $source = null): mixed
    {
        if (is_string($value)) {
            if ($rawExempt || ! str_contains($value, '$t:') || self::isJsonShapedString($value)) {
                return $value;
            }

            // 번역 인자 식의 계산 오류는 이 값에만 가둔다 — 원문을 그대로 둔다(7.2.3)
            return $this->guard($value, fn () => $this->translateInlineTokens($value, $context, $source), $value);
        }

        if (is_array($value)) {
            if (self::isActionDefinition($value)) {
                return $value;
            }

            $result = [];
            foreach ($value as $key => $item) {
                $result[$key] = $this->resolveTranslationsDeep($item, $context, $rawExempt, $source);
            }

            return $result;
        }

        return $value;
    }

    /**
     * prop 원문이 번역 면제 바인딩(`{{raw:…}}`)을 담고 있는지 판정합니다.
     *
     * 봇 화면은 접두사를 `evaluate()`·`evaluateRaw()` 가 **소비**하고 깨끗한 값을 돌려주므로
     * 하류 값에는 표식이 남지 않는다(브라우저처럼 표식 문자를 심으면 raw 결과의 exact-string
     * 계약이 깨진다). 그래서 호출자가 바인딩 전 **원문**으로 이 판정을 하고 결과를
     * `resolveTranslationsDeep()` 에 넘긴다. 바인딩 하나라도 `raw:` 로 시작하면 면제다 — 다른
     * 글자와 섞인 값의 바깥 문구는 `evaluate()` 가 이미 번역했으므로 여기서 다시 번역하지 않는다.
     *
     * @param  mixed  $expression  prop 원문
     * @return bool 번역 면제 바인딩이면 true
     */
    public static function isRawBinding(mixed $expression): bool
    {
        if (! is_string($expression) || ! str_contains($expression, '{{')) {
            return false;
        }

        preg_match_all('/\{\{(.+?)\}\}/', $expression, $matches);
        foreach ($matches[1] as $binding) {
            if (str_starts_with(trim($binding), self::RAW_PREFIX)) {
                return true;
            }
        }

        return false;
    }

    /**
     * 값이 액션 정의 객체인지 판정합니다 (브라우저 `DataBindingEngine.isActionDefinition` 과 같은 규칙).
     *
     * `actionRef`(문자열)가 있거나, `handler`(문자열)와 함께 `params`·`actions`·`target`·
     * `onSuccess`·`onError`·`conditions`·`cases`·`if` 중 하나가 있으면 액션이다.
     * 번역 패스는 이 안으로 내려가지 않는다 — 액션 `params` 의 `$t:키|이름={{response…}}` 를
     * 응답이 오기 전 문맥으로 번역하면 인자가 빈 글자로 굳는다(브라우저가 이미 고친 결함).
     *
     * @param  mixed  $value  판정 대상 값
     * @return bool 액션 정의면 true
     */
    public static function isActionDefinition(mixed $value): bool
    {
        if (! is_array($value)) {
            return false;
        }

        if (isset($value['actionRef']) && is_string($value['actionRef'])) {
            return true;
        }

        if (! isset($value['handler']) || ! is_string($value['handler'])) {
            return false;
        }

        // 키마다 브라우저 판정식과 같은 모양 조건을 건다 (`params !== undefined` 는 null 도 참, `actions` 는 배열 등)
        return array_key_exists('params', $value)
            || (isset($value['actions']) && is_array($value['actions']) && array_is_list($value['actions']))
            || (isset($value['target']) && is_string($value['target']))
            || array_key_exists('onSuccess', $value)
            || array_key_exists('onError', $value)
            || (isset($value['conditions']) && is_array($value['conditions']) && array_is_list($value['conditions']))
            || (isset($value['cases']) && is_array($value['cases']))
            || array_key_exists('if', $value);
    }

    /**
     * 문자열의 인라인 `$t:` 토큰을 번역합니다 — 치환 정본.
     *
     * `evaluate()` 의 후처리와 `resolveTranslationsDeep()` 가 함께 쓴다. 패턴은
     * `TRANSLATION_TOKEN_PATTERN` 한 곳에서만 온다.
     *
     * @param  string  $text  번역할 문자열
     * @param  array  $context  데이터 컨텍스트 (번역 인자의 `{{}}` 해석용)
     * @param  mixed  $source  해석 전 원문 — 번역 인자 식은 여기 적힌 것만 계산한다
     * @return string 번역된 문자열
     */
    private function translateInlineTokens(string $text, array $context, mixed $source = null): string
    {
        if (! str_contains($text, '$t:')) {
            return $text;
        }

        return (string) preg_replace_callback(self::TRANSLATION_TOKEN_PATTERN, function ($matches) use ($context, $source) {
            return $this->resolveTranslation('$t:'.$matches[1], $context, $source);
        }, $text);
    }

    /**
     * 해석 전 원문에서 번역 인자로 계산해도 되는 `{{식}}` 목록을 모읍니다 (브라우저 `collectParamSources` 의 짝).
     *
     * 식 안의 글자에 든 안쪽 식도 모으도록 여는 괄호마다 본다. 바인딩 결과를 넘기면 막으려던 식이 목록에 들어가므로
     * 반드시 해석 전 원문을 넘긴다.
     *
     * @param  mixed  $source  원문 글자, 또는 원문이 든 배열
     * @return array<string, true> 식 글자 → true
     *
     * @since 7.2.3
     */
    private static function paramSources(mixed $source): array
    {
        if (is_array($source)) {
            return array_merge([], ...array_map(self::paramSources(...), array_values($source)));
        }

        if (! is_string($source) || ! str_contains($source, '$t:') || ! str_contains($source, '{{')) {
            return [];
        }

        preg_match_all('/(?=(\{\{(?:[^}]|\}(?!\}))*\}\}))/', $source, $matches);

        return array_fill_keys($matches[1], true);
    }

    /**
     * 문자열이 JSON 모양(중괄호 또는 대괄호로 감싸임)인지 봅니다.
     *
     * 그런 문자열은 데이터(예: 코드 편집기 값으로 넘긴 레이아웃 JSON)로 보고 번역하지 않는다.
     * `json_decode` 로 검증하지 않는다 — 브라우저(engine-v1.26.1)와 같은 느슨함을 유지해야
     * 한쪽만 엄격해지는 격차가 생기지 않는다.
     *
     * @param  string  $value  판정 대상 문자열
     * @return bool JSON 모양이면 true
     */
    private static function isJsonShapedString(string $value): bool
    {
        $trimmed = trim($value);

        return (str_starts_with($trimmed, '{') && str_ends_with($trimmed, '}'))
            || (str_starts_with($trimmed, '[') && str_ends_with($trimmed, ']'));
    }

    /**
     * `{{…}}` 바인딩 식 하나(중괄호·`raw:` 접두사를 뗀 식)를 문자열로 평가합니다 — 파이프 체인 포함.
     *
     * @param  string  $expr  바인딩 식 (예: `post.created_at | date`)
     * @param  array<string, mixed>  $context  데이터 컨텍스트
     * @return string 평가 결과 문자열
     */
    private function evaluateBinding(string $expr, array $context): string
    {
        // 파이프 분리: expr | pipe1 | pipe2(arg)
        if (PipeRegistry::hasPipes($expr)) {
            [$baseExpr, $pipes] = PipeRegistry::splitPipes($expr);
            $value = $this->resolveToValue($baseExpr, $context);

            foreach ($pipes as $pipeExpr) {
                $parsed = PipeRegistry::parsePipeExpression($pipeExpr);
                if ($this->pipeRegistry->has($parsed['name'])) {
                    $value = $this->pipeRegistry->execute($parsed['name'], $value, $parsed['args']);
                }
            }

            return $this->valueToString($value);
        }

        return $this->evaluateExpression($expr, $context);
    }

    /**
     * 번역 키를 해석된 인자로 번역합니다 — `$t:키|…` 문자열과 `$t(키, 인자)` 함수가 함께 씁니다.
     *
     * 인자 치환은 한 번에 한다(strtr). 값을 넣은 뒤 다시 훑지 않으므로 앞 인자 값에 든 뒤 인자 자리표시자
     * (`{{column}}`)가 다시 치환되지 않는다 — 브라우저 번역 엔진 engine-v1.80.1 과 같은 규칙.
     *
     * @param  string  $key  번역 키
     * @param  array<string, string>  $params  해석된 번역 인자
     * @return string 번역된 문자열 (없으면 빈 문자열)
     */
    private function translateKey(string $key, array $params): string
    {
        // 1. 템플릿 번역 사전에서 먼저 조회
        if (! empty($this->translations)) {
            $translated = Arr::get($this->translations, $key);
            if ($translated !== null && is_string($translated)) {
                $translated = $this->pluralVariant($key, $translated, $params);
                // 파라미터 치환: {{param}} · {param} · :param → value
                // 템플릿 번역은 {{param}}, 편집기가 만드는 사용자 번역은 {param}(예: `{p0}`), Laravel 번역은 :param 형식.
                // React `TranslationEngine.replaceParams` 가 {{param}}·{param} 을 모두 채우므로 봇 화면도 같아야 한다 —
                // {param} 을 빼면 봇 화면에만 `{p0}` 글자가 나간다(공개 #169 편집기 저장 실측).
                // strtr 은 한 번에 긴 패턴부터 바꾸고 바꾼 값을 다시 훑지 않는다 — {{p}} 가 {p} 보다 먼저 잡히고,
                // 값에 든 다른 인자의 자리표시는 글자 그대로 남는다(React engine-v1.80.1 과 같은 결과).
                $replacements = [];
                foreach ($params as $paramKey => $paramValue) {
                    $replacements['{{'.$paramKey.'}}'] = $paramValue;
                    $replacements['{'.$paramKey.'}'] = $paramValue;
                    $replacements[':'.$paramKey] = $paramValue;
                }

                return $replacements === [] ? $translated : strtr($translated, $replacements);
            }
        }

        // 2. Laravel 번역 fallback
        $translated = __($key, $params);

        // 번역 키가 그대로 반환되면 빈 문자열 (SEO 페이지에서 raw key 노출 방지)
        // 묶음 키(`seo`)처럼 배열이 돌아와도 글자가 아니므로 같은 규칙 — 종전에는 반환형 오류(TypeError)였다(7.2.3)
        if ($translated === $key || ! is_string($translated)) {
            return '';
        }

        return $translated;
    }

    /**
     * `count` 인자의 수로 복수형 변형(`키_one` 등)을 고릅니다 — 브라우저 번역 엔진(engine-v1.78.7)과 같은 규칙.
     *
     * 현재 로케일의 CLDR 복수 범주(zero·one·two·few·many·other)를 구해 `키_{범주}` 가 사전에 있으면 그 문구를,
     * 없거나 범주가 other 면 기본 키 문구를 쓴다. `count` 는 숫자 표기(`1`·`-2`·`1.5`)일 때만 수로 본다.
     *
     * @param  string  $key  기본 번역 키
     * @param  string  $base  기본 키 문구
     * @param  array<string, string>  $params  해석된 번역 인자
     * @return string 고른 문구
     */
    private function pluralVariant(string $key, string $base, array $params): string
    {
        $raw = isset($params['count']) ? trim((string) $params['count']) : '';

        if ($raw === '' || preg_match('/^-?\d+(\.\d+)?$/', $raw) !== 1) {
            return $base;
        }

        $category = self::pluralCategory(app()->getLocale(), $raw + 0);

        if ($category === 'other') {
            return $base;
        }

        $variant = Arr::get($this->translations, $key.'_'.$category);

        return is_string($variant) ? $variant : $base;
    }

    /**
     * 로케일의 CLDR 복수 범주를 구합니다.
     *
     * intl 확장이 있으면 ICU 복수 규칙(`Intl.PluralRules` 와 같은 데이터)으로 구하고, 없으면 범주가 other 뿐인
     * 언어(ko·ja·zh 등)는 other, 그 밖은 1 이면 one 으로 근사한다.
     *
     * @param  string  $locale  로케일
     * @param  int|float  $count  수
     * @return string 복수 범주
     */
    private static function pluralCategory(string $locale, int|float $count): string
    {
        if (class_exists(\MessageFormatter::class)) {
            $category = \MessageFormatter::formatMessage(
                $locale,
                '{n, plural, zero{zero} one{one} two{two} few{few} many{many} other{other}}',
                ['n' => $count],
            );

            if (is_string($category) && $category !== '') {
                return $category;
            }
        }

        $language = strtolower(explode('-', str_replace('_', '-', $locale))[0]);

        if (in_array($language, ['ko', 'ja', 'zh', 'th', 'vi', 'id', 'ms', 'lo', 'my', 'km'], true)) {
            return 'other';
        }

        // CLDR one 은 정수부 절대값 1(소수 없음) — Intl.PluralRules('en').select(-1) 도 one 이다.
        return abs($count) == 1 && is_int($count) ? 'one' : 'other';
    }

    /**
     * 단일 표현식을 평가합니다.
     *
     * @param  string  $expr  표현식
     * @param  array  $context  데이터 컨텍스트
     * @return string 평가된 값
     */
    private function evaluateExpression(string $expr, array $context): string
    {
        // 0. 외부 괄호 제거: (expr) → expr (재귀 평가)
        if (str_starts_with($expr, '(') && str_ends_with($expr, ')')) {
            $inner = substr($expr, 1, -1);
            $depth = 0;
            $valid = true;
            for ($i = 0; $i < strlen($inner); $i++) {
                if ($inner[$i] === '(') {
                    $depth++;
                } elseif ($inner[$i] === ')') {
                    $depth--;
                    if ($depth < 0) {
                        $valid = false;
                        break;
                    }
                }
            }
            if ($valid && $depth === 0) {
                return $this->evaluateExpression($inner, $context);
            }
        }

        // 0.4. 백틱 문자열 하나: `글자 ${식} 글자` (7.2.3)
        [$isTemplate, $templateValue] = $this->resolveTemplateLiteral($expr, $context);
        if ($isTemplate) {
            return $this->valueToString($templateValue);
        }

        // 0.45. 배열 리터럴 하나: [a, b] — 값 경로로 풀어 브라우저처럼 JSON 으로 그린다(7.2.3)
        if (str_starts_with($expr, '[') && $this->findMatchingBracket($expr, 0) === strlen($expr) - 1) {
            $literal = $this->resolveToValue($expr, $context);
            if (is_array($literal)) {
                return $this->valueToString($literal);
            }
        }

        // 0.5. 묶음 + 접근 사슬: (식).이름 · (식)?.이름 · (식)[n] · [리터럴].length · `…`.length
        // 값 경로와 같은 메서드 하나로 푼다 — 종전에는 이 자리에만 `.이름.이름` 꼴의 사본이 있어 `[n]`·`?.` 와
        // 값 경로가 빠졌다(@since engine-v1.17.6, 한 벌로 합침 7.2.3)
        [$isChain, $chainValue] = $this->resolvePostfixChain($expr, $context);
        if ($isChain) {
            return $this->valueToString($chainValue);
        }

        // 1. 삼항 연산자: a ? b : c (JS 우선순위에서 ||/&& 보다 낮으므로 최우선 분리)
        $ternaryResult = $this->evaluateTernary($expr, $context);
        if ($ternaryResult !== null) {
            return $ternaryResult;
        }

        // 1.5. null coalescing: value ?? 'default' (브래킷 내부 ?? 제외)
        if (str_contains($expr, '??')) {
            $parts = $this->splitOutsideBrackets($expr, '??');
            if (count($parts) === 2) {
                $value = $this->evaluateExpression(trim($parts[0]), $context);

                if ($value !== '') {
                    return $value;
                }

                // 문자열로는 빈 값과 없는 값이 같아 보인다 — 원본 값이 빈 문자열이면 JS `??` 처럼 그대로 둔다.
                // 종전에는 상점을 루트에 붙인 사이트의 `{{_global.shopBase ?? '/shop'}}/products` 가 `/shop/products` 였다(engine-v1.84.0).
                if ($this->resolveToValue(trim($parts[0]), $context) === '') {
                    return '';
                }

                $fallback = trim($parts[1]);

                // 따옴표 감싸인 문자열 리터럴 (하나의 리터럴만 — `'a' + 'b'` 는 아래 재귀 평가)
                if (preg_match('/^(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)")\s*$/s', $fallback, $m)) {
                    return isset($m[2]) ? $m[2] : $m[1];
                }

                // 빈 배열 리터럴 []
                if ($fallback === '[]') {
                    return '';
                }

                // 표현식으로 재귀 평가
                return $this->evaluateExpression($fallback, $context);
            }
        }

        // 2. 논리 OR: a || b
        // JS 시맨틱 — boolean이 아니라 "첫 truthy 피연산자"를 반환한다.
        // ({{query?.q || ''}} 같은 표현식이 값 대신 'true'가 되는 것을 방지)
        // 참거짓은 글자가 아니라 원래 값으로 판정한다 — 글자 '0'·'false' 는 참이다(브라우저와 같음, 7.2.3)
        if (str_contains($expr, '||')) {
            $parts = $this->splitOutsideBrackets($expr, '||');
            if (count($parts) === 2) {
                if ($this->isJsTruthy($this->resolveToValue(trim($parts[0]), $context))) {
                    return $this->evaluateExpression(trim($parts[0]), $context);
                }

                return $this->evaluateExpression(trim($parts[1]), $context);
            }
        }

        // 3. 논리 AND: a && b
        // JS 시맨틱 — 좌변이 falsy면 좌변을, 아니면 우변을 반환한다.
        if (str_contains($expr, '&&')) {
            $parts = $this->splitOutsideBrackets($expr, '&&');
            if (count($parts) === 2) {
                if (! $this->isJsTruthy($this->resolveToValue(trim($parts[0]), $context))) {
                    return $this->evaluateExpression(trim($parts[0]), $context);
                }

                return $this->evaluateExpression(trim($parts[1]), $context);
            }
        }

        // 4. 비교 연산자: a > b, a === 'value', 등
        if ($this->isSimpleComparison($expr)) {
            return $this->evaluateComparison($expr, $context);
        }

        // 4.4. 더하기·문자열 잇기: a + b (+ c …) — JS `+` 와 같게, 한쪽이 문자열이면 잇고 둘 다 수면 더한다.
        //      `'/' + (route_path ?? 'shop')` 같은 경로 조립이 종전에는 빈 값이 돼 봇 화면 링크가 기본 경로로 남았다(engine-v1.84.0).
        $plusOperands = $this->hasTopLevelComparison($expr) ? [$expr] : $this->splitTopLevelPlus($expr);
        if (count($plusOperands) > 1) {
            return $this->valueToString($this->addOperands($plusOperands, $context));
        }

        // 4.45. 산술 `- * / %` — 양변이 경로·식이어도 JS 우선순위대로 계산한다(`{{n * m}}`). 수가 아니면 아래 종전 규칙으로.
        if ($this->hasTopLevelArithmetic($expr)) {
            $arithmetic = $this->evaluateArithmeticRaw($expr, $context);
            if ($arithmetic !== null) {
                return $this->valueToString($arithmetic);
            }
        }

        // 4.5. 산술 연산: expr +-*/% N (우변이 숫자 리터럴인 경우)
        if (preg_match('/^(.+?)\s*([+\-*\/%])\s*(\d+(?:\.\d+)?)$/', $expr, $arithMatch)) {
            $leftVal = $this->evaluateExpression(trim($arithMatch[1]), $context);
            if (is_numeric($leftVal)) {
                $operator = $arithMatch[2];
                $right = (float) $arithMatch[3];
                $left = (float) $leftVal;
                $result = match ($operator) {
                    '+' => $left + $right,
                    '-' => $left - $right,
                    '*' => $left * $right,
                    '/' => $right != 0 ? $left / $right : 0,
                    '%' => $right != 0 ? fmod($left, $right) : 0,
                };

                return (string) ($result == (int) $result ? (int) $result : $result);
            }
        }

        // 5. 부정 연산자: !path — 원래 값의 참거짓을 뒤집는다(글자 '0'·'false' 는 참, 7.2.3)
        if (str_starts_with($expr, '!') && ! str_starts_with($expr, '!=')) {
            $inner = trim(substr($expr, 1));

            return $this->isJsTruthy($this->resolveToValue($inner, $context)) ? 'false' : 'true';
        }

        // 6. 메서드/함수 호출 처리 ($t, $localized 등 $ 접두사 함수 포함)
        if (preg_match('/[\w$]+\s*\(/', $expr)) {
            // 7a. 순수 메서드 호출: expr.method(args)
            if (str_ends_with($expr, ')')) {
                $callResult = $this->evaluateCallExpression($expr, $context);
                if ($callResult !== null) {
                    return $this->valueToString($callResult);
                }
            }

            // 7b. 메서드 호출 + 후속 프로퍼티: expr.method(args).prop · expr.method(args)?.prop
            // 값 경로와 같은 조건이다 — 종전에는 `.` 으로 시작할 때만 받아 `(목록 ?? []).find(c => …)?.slug` 가
            // 값 경로(data-if)에서는 값이 있는데 글자 경로(href)에서는 빈 글자였다(7.2.3)
            $lastParen = strrpos($expr, ')');
            if ($lastParen !== false && $lastParen < strlen($expr) - 1) {
                $methodPart = substr($expr, 0, $lastParen + 1);
                $propPart = substr($expr, $lastParen + 1);

                if (preg_match('/^\??\./', $propPart) === 1) {
                    $callResult = $this->evaluateCallExpression($methodPart, $context);
                    if ($callResult !== null) {
                        $current = $callResult;
                        foreach (explode('.', str_replace('?.', '.', ltrim($propPart, '?.'))) as $seg) {
                            if ($seg === '') {
                                continue;
                            }
                            $virtual = $this->resolveVirtualProperty($current, $seg);
                            if ($virtual !== null) {
                                $current = $virtual;

                                continue;
                            }
                            if (is_array($current) && array_key_exists($seg, $current)) {
                                $current = $current[$seg];

                                continue;
                            }

                            return '';
                        }

                        return $this->valueToString($current);
                    }
                }
            }

            return '';
        }

        // 8. 리터럴 값 감지 (숫자, 따옴표 문자열, boolean/null)
        if (preg_match('/^-?\d+(\.\d+)?$/', $expr)) {
            return $expr; // 숫자 리터럴
        }
        if (preg_match('/^[\'"](.*)[\'"]\s*$/', $expr, $litMatch)) {
            return $litMatch[1]; // 문자열 리터럴
        }
        if ($expr === 'true' || $expr === 'false') {
            return $expr;
        }
        if ($expr === 'null' || $expr === 'undefined') {
            return '';
        }

        // 9. 경로 해석 (브래킷 접근자 포함)
        $value = $this->resolvePath($expr, $context);

        return $value !== null ? $this->valueToString($value) : '';
    }

    /**
     * 최상위(따옴표·괄호 밖)의 이항 `+` 로 식을 나눕니다.
     *
     * 단항 `+`(앞이 비었거나 연산자)·지수 표기(`1e+5`)·`++` 가 있으면 나누지 않고 원식 하나를 돌려준다.
     *
     * @param  string  $expr  표현식
     * @return array<int, string> 피연산자 목록 (나눌 수 없으면 원식 하나)
     */
    private function splitTopLevelPlus(string $expr): array
    {
        if (! str_contains($expr, '+')) {
            return [$expr];
        }

        $parts = [];
        $current = '';
        $depth = 0;
        $quote = null;
        $len = strlen($expr);
        // 판정은 백틱 안을 가린 사본으로, 피연산자 글자는 원문으로 모은다(7.2.3)
        $masked = ExpressionScanner::mask($expr);

        for ($i = 0; $i < $len; $i++) {
            $char = $masked[$i];

            if ($quote !== null) {
                $current .= $expr[$i];
                if ($char === '\\' && $i + 1 < $len) {
                    $current .= $expr[++$i];
                } elseif ($char === $quote) {
                    $quote = null;
                }

                continue;
            }

            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                $current .= $char;

                continue;
            }

            if ($char === '(' || $char === '[' || $char === '{') {
                $depth++;
            } elseif ($char === ')' || $char === ']' || $char === '}') {
                $depth--;
            }

            if ($char === '+' && $depth === 0) {
                $before = rtrim($current);
                $next = $expr[$i + 1] ?? '';
                if ($next === '+' || $before === '' || preg_match('/[-+*\/%!=<>&|?:,(]$/', $before) === 1
                    || (preg_match('/\d[eE]$/', $before) === 1 && ctype_digit($next))) {
                    return [$expr];
                }
                $parts[] = trim($current);
                $current = '';

                continue;
            }

            $current .= $expr[$i];
        }

        if ($quote !== null || $depth !== 0 || trim($current) === '') {
            return [$expr];
        }

        $parts[] = trim($current);

        return $parts;
    }

    /**
     * 피연산자를 왼쪽부터 JS `+` 규칙으로 더합니다.
     *
     * 한쪽이 문자열(또는 배열·객체)이면 문자열로 잇고, 아니면 수로 더한다. 없는 값(null)은 JS 의 undefined 처럼
     * 문자열 자리에서 `undefined` 가 된다(브라우저와 같은 결과).
     *
     * @param  array<int, string>  $operands  피연산자 식
     * @param  array  $context  데이터 컨텍스트
     * @return mixed 결과 (문자열 또는 수)
     */
    private function addOperands(array $operands, array $context): mixed
    {
        $values = [];
        $nullValued = [];
        foreach ($operands as $operand) {
            $value = $this->plusOperandValue($operand, $context);

            // 경로가 아닌 식이 값을 못 내면(이 평가기가 모르는 문법 — 즉시 실행 함수 등) 잇지 않고 종전처럼 빈 값으로 둔다.
            // 그대로 이으면 `width: undefined%` 같은 조각이 봇 화면에 나간다. 없는 경로는 JS 처럼 undefined 로 잇는다.
            if ($value === null && ! $this->isPlainPath($operand)) {
                return null;
            }

            $values[] = $value;
            // 값이 null 로 있는 키는 `'null'`, 없는 키는 `'undefined'` 로 잇는다(브라우저와 같음, 7.2.3)
            $nullValued[] = $value === null && $this->isNullValued($operand, $context);
        }

        $result = array_shift($values);
        $resultIsNull = array_shift($nullValued);
        foreach ($values as $index => $value) {
            if (is_string($result) || is_string($value) || is_array($result) || is_array($value)) {
                $result = $this->jsString($result, $resultIsNull).$this->jsString($value, $nullValued[$index]);
                $resultIsNull = false;

                continue;
            }

            // 없는 값(undefined)이 낀 수 더하기는 JS 에서 NaN
            // 수 더하기 — 값이 null 로 있으면 0, 없는 값(undefined)이면 NaN(브라우저와 같음, 7.2.3)
            $sum = (float) $this->jsNumber($result, ! $resultIsNull) + (float) $this->jsNumber($value, ! $nullValued[$index]);
            $result = $this->normalizeNumber($sum);
            $resultIsNull = false;
        }

        return $result;
    }

    /**
     * 식이 단순 경로(`a.b?.c`·`a[0]`·`a['k']`)이거나 `null`·`undefined` 인지 판정합니다.
     *
     * @param  string  $expr  표현식
     * @return bool 단순 경로면 true
     */
    private function isPlainPath(string $expr): bool
    {
        $expr = trim($expr);

        return $expr === 'null' || $expr === 'undefined'
            || preg_match('/^[A-Za-z_$][\w$]*(?:\??\.[A-Za-z_$][\w$]*|(?:\?\.)?\[(?:\d+|\'[^\']*\'|"[^"]*")\])*$/', $expr) === 1;
    }

    /**
     * `+` 피연산자 하나의 값을 구합니다.
     *
     * 곱셈·나눗셈·나머지·뺄셈은 `+` 보다 먼저 묶이므로(JS 우선순위) 피연산자 안에 최상위 `* / % -` 가 있으면 산술로
     * 먼저 계산한다 — 종전에는 경로로 읽어 null 이 돼 `{{a * 2 + 1}}` 이 1 이 됐다.
     *
     * @param  string  $operand  피연산자 식
     * @param  array  $context  데이터 컨텍스트
     * @return mixed 값 (산술 결과는 수)
     */
    private function plusOperandValue(string $operand, array $context): mixed
    {
        return $this->resolveToValue($operand, $context);
    }

    /**
     * 원본 값 자리(resolveToValue)에서 최상위 연산자를 JS 우선순위로 풉니다.
     *
     * `||` → `&&` → 비교 → `+` → `* / % -` → 앞 `!` 순(낮은 우선순위부터)으로 나눈다. 화살표 함수(`=>`)가 최상위에
     * 있으면 다루지 않는다. 종전에는 이 자리에서 연산자를 몰라 null 이 돼, `'a' + (x || 'b')` 가 `aundefined`,
     * `n * m + 1` 이 1 이 됐다(engine-v1.84.0).
     *
     * @param  string  $expr  표현식 (앞뒤 공백 제거됨)
     * @param  array  $context  데이터 컨텍스트
     * @return array{0: mixed}|null 연산자로 푼 값([값]) 또는 해당 연산자가 없으면 null
     */
    private function evaluateOperatorsRaw(string $expr, array $context): ?array
    {
        if ($this->topLevelIndexOf($expr, '=>') !== null) {
            return null;
        }

        foreach (['||', '&&'] as $operator) {
            $at = $this->topLevelIndexOf($expr, $operator);
            if ($at === null) {
                continue;
            }

            $left = $this->resolveToValue(substr($expr, 0, $at), $context);
            $isOr = $operator === '||';
            if ($this->isJsTruthy($left) === $isOr) {
                return [$left];
            }

            return [$this->resolveToValue(substr($expr, $at + 2), $context)];
        }

        if ($this->hasTopLevelComparison($expr)) {
            return [$this->coerceBooleanString($this->evaluateExpression($expr, $context))];
        }

        $plusOperands = $this->splitTopLevelPlus($expr);
        if (count($plusOperands) > 1) {
            return [$this->addOperands($plusOperands, $context)];
        }

        if ($this->hasTopLevelArithmetic($expr)) {
            return [$this->evaluateArithmeticRaw($expr, $context)];
        }

        if (str_starts_with($expr, '!') && ! str_starts_with($expr, '!=')) {
            return [! $this->isJsTruthy($this->resolveToValue(substr($expr, 1), $context))];
        }

        return null;
    }

    /**
     * JS 참거짓 판정 — null·false·빈 문자열·0·NaN 만 거짓이다(문자열 '0'·'false' 는 참).
     *
     * @param  mixed  $value  값
     * @return bool 참이면 true
     */
    private function isJsTruthy(mixed $value): bool
    {
        return ! ($value === null || $value === false || $value === '' || $value === 0 || $value === 0.0
            || (is_float($value) && is_nan($value)));
    }

    /**
     * 따옴표·괄호 밖에서 연산자가 처음 나오는 위치를 찾습니다.
     *
     * @param  string  $expr  표현식
     * @param  string  $operator  찾을 연산자 (예: `||`, `=>`)
     * @return int|null 위치 또는 없으면 null
     */
    private function topLevelIndexOf(string $expr, string $operator): ?int
    {
        // 백틱 문자열 안의 글자는 연산자로 보지 않는다 — 가린 사본(길이 같음)에서 위치를 찾는다(7.2.3)
        $expr = ExpressionScanner::mask($expr);
        $depth = 0;
        $quote = null;
        $len = strlen($expr);
        $opLen = strlen($operator);

        for ($i = 0; $i < $len; $i++) {
            $char = $expr[$i];

            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = null;
                }

                continue;
            }

            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;

                continue;
            }

            if ($char === '(' || $char === '[' || $char === '{') {
                $depth++;
            } elseif ($char === ')' || $char === ']' || $char === '}') {
                $depth--;
            } elseif ($depth === 0 && substr($expr, $i, $opLen) === $operator) {
                return $i;
            }
        }

        return null;
    }

    /**
     * 따옴표·괄호 밖에 비교 연산자(`=== !== == != >= <= > <`)가 있는지 판정합니다 (`=>` 는 제외).
     *
     * @param  string  $expr  표현식
     * @return bool 있으면 true
     */
    private function hasTopLevelComparison(string $expr): bool
    {
        // 백틱 문자열 안의 글자는 연산자로 보지 않는다 — 가린 사본(길이 같음)에서 위치를 찾는다(7.2.3)
        $expr = ExpressionScanner::mask($expr);
        $depth = 0;
        $quote = null;
        $len = strlen($expr);

        for ($i = 0; $i < $len; $i++) {
            $char = $expr[$i];

            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = null;
                }

                continue;
            }

            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;

                continue;
            }

            if ($char === '(' || $char === '[' || $char === '{') {
                $depth++;

                continue;
            }

            if ($char === ')' || $char === ']' || $char === '}') {
                $depth--;

                continue;
            }

            if ($depth !== 0) {
                continue;
            }

            $next = $expr[$i + 1] ?? '';
            if ($char === '<' || ($char === '>' && ($expr[$i - 1] ?? '') !== '=')) {
                return true;
            }
            if ($char === '=' && $next === '=') {
                return true;
            }
            if ($char === '!' && $next === '=') {
                return true;
            }
        }

        return false;
    }

    /**
     * 최상위 이항 `-` 또는 `* / %` 로 식을 계산합니다 (왼쪽 결합 — 마지막 연산자에서 나눈다).
     *
     * 수(또는 수 문자열·참거짓)가 아닌 피연산자가 있으면 null — 봇 화면은 NaN 대신 빈 값으로 그린다(종전 규칙).
     *
     * @param  string  $expr  표현식
     * @param  array  $context  데이터 컨텍스트
     * @return int|float|null 계산 결과 또는 계산할 수 없으면 null
     */
    private function evaluateArithmeticRaw(string $expr, array $context): int|float|null
    {
        $at = $this->lastTopLevelArithmeticOperator($expr, ['-']) ?? $this->lastTopLevelArithmeticOperator($expr, ['*', '/', '%']);
        if ($at === null) {
            return null;
        }

        $operator = $expr[$at];
        $left = $this->toNumber($this->resolveToValue(substr($expr, 0, $at), $context));
        $right = $this->toNumber($this->resolveToValue(substr($expr, $at + 1), $context));
        if ($left === null || $right === null) {
            return null;
        }

        $result = match ($operator) {
            '-' => $left - $right,
            '*' => $left * $right,
            '/' => $right == 0 ? null : $left / $right,
            '%' => $right == 0 ? null : fmod((float) $left, (float) $right),
        };

        if ($result === null) {
            return null;
        }

        return is_float($result) && $result == (int) $result && abs($result) < PHP_INT_MAX ? (int) $result : $result;
    }

    /**
     * 따옴표·괄호 밖의 마지막 이항 산술 연산자 위치를 찾습니다 (단항 `-`·지수 표기는 제외).
     *
     * @param  string  $expr  표현식
     * @param  array<int, string>  $operators  찾을 연산자 글자
     * @return int|null 위치 또는 없으면 null
     */
    private function lastTopLevelArithmeticOperator(string $expr, array $operators): ?int
    {
        // 백틱 문자열 안의 글자는 연산자로 보지 않는다 — 가린 사본(길이 같음)에서 위치를 찾는다(7.2.3)
        $expr = ExpressionScanner::mask($expr);
        $depth = 0;
        $quote = null;
        $len = strlen($expr);
        $previous = '';
        $found = null;

        for ($i = 0; $i < $len; $i++) {
            $char = $expr[$i];

            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = null;
                    $previous = $char;
                }

                continue;
            }

            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;

                continue;
            }

            if ($char === '(' || $char === '[' || $char === '{') {
                $depth++;
            } elseif ($char === ')' || $char === ']' || $char === '}') {
                $depth--;
            } elseif ($depth === 0 && in_array($char, $operators, true)
                && preg_match('/[\w)\]\'"`]/', $previous) === 1
                && ! ($char === '-' && preg_match('/\d[eE]$/', rtrim(substr($expr, 0, $i))) === 1)) {
                $found = $i;
            }

            if (! ctype_space($char)) {
                $previous = $char;
            }
        }

        return $found;
    }

    /**
     * JS 수 변환과 같게 값을 수로 바꿉니다 (수로 못 바꾸면 null).
     *
     * @param  mixed  $value  값
     * @return int|float|null 수
     */
    private function toNumber(mixed $value): int|float|null
    {
        if (is_int($value) || is_float($value)) {
            return is_nan((float) $value) ? null : $value;
        }
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }
        if (is_string($value) && is_numeric(trim($value))) {
            return trim($value) + 0;
        }

        return null;
    }

    /**
     * 식에 따옴표·괄호 밖의 이항 `* / % -` 가 있는지 판정합니다.
     *
     * @param  string  $expr  표현식
     * @return bool 있으면 true
     */
    private function hasTopLevelArithmetic(string $expr): bool
    {
        // 백틱 문자열 안의 글자는 연산자로 보지 않는다 — 가린 사본(길이 같음)에서 위치를 찾는다(7.2.3)
        $expr = ExpressionScanner::mask($expr);
        $depth = 0;
        $quote = null;
        $len = strlen($expr);
        $previous = '';

        for ($i = 0; $i < $len; $i++) {
            $char = $expr[$i];

            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = null;
                    $previous = $char;
                }

                continue;
            }

            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;

                continue;
            }

            if ($char === '(' || $char === '[' || $char === '{') {
                $depth++;
            } elseif ($char === ')' || $char === ']' || $char === '}') {
                $depth--;
            } elseif ($depth === 0 && ($char === '*' || $char === '/' || $char === '%')) {
                return true;
            } elseif ($depth === 0 && $char === '-' && preg_match('/[\w)\]\'"`]/', $previous) === 1) {
                return true;
            }

            if (! ctype_space($char)) {
                $previous = $char;
            }
        }

        return false;
    }

    /**
     * JS 문자열 변환(`String(x)`)과 같은 결과를 돌려줍니다.
     *
     * null 은 「없는 값」이면 `undefined`, 값이 null 로 있으면(`$isNull`) `null` 이다 — PHP 는 둘을 구분하지 못해
     * 호출부가 `isNullValued()` 로 판정해 넘긴다. 수는 자바스크립트 표기(`jsNumberToString()`), 배열은 원소를 쉼표로 잇고
     * (null 원소는 빈 글자) 객체는 `[object Object]`.
     *
     * @param  mixed  $value  값
     * @param  bool  $isNull  null 이 「값이 null 로 있음」인지 (7.2.3)
     * @return string 문자열
     */
    private function jsString(mixed $value, bool $isNull = false): string
    {
        return match (true) {
            $value === null => $isNull ? 'null' : 'undefined',
            is_int($value) || is_float($value) => $this->jsNumberToString($value),
            is_bool($value) => $value ? 'true' : 'false',
            is_array($value) => array_is_list($value)
                ? implode(',', array_map(fn ($item) => $item === null ? '' : $this->jsString($item), $value))
                : '[object Object]',
            is_string($value) => $value,
            default => '',
        };
    }

    /**
     * 단순 비교 표현식인지 확인합니다.
     *
     * @param  string  $expr  표현식
     * @return bool 비교 표현식 여부
     */
    private function isSimpleComparison(string $expr): bool
    {
        // 우측: 숫자, 따옴표 문자열, boolean/null 리터럴, 단순 경로
        return (bool) preg_match(
            '/^(.+?)\s*(===|!==|==|!=|>=|<=|>|<)\s*([\d.\-]+|\'[^\']*\'|"[^"]*"|true|false|null|[\w.\?\[\]]+)$/',
            $expr
        );
    }

    /**
     * 비교 표현식을 평가합니다.
     *
     * @param  string  $expr  비교 표현식
     * @param  array  $context  데이터 컨텍스트
     * @return string 'true' 또는 'false'
     */
    private function evaluateComparison(string $expr, array $context): string
    {
        if (! preg_match('/^(.+?)\s*(===|!==|==|!=|>=|<=|>|<)\s*(.+)$/', $expr, $matches)) {
            return '';
        }

        $leftExpr = trim($matches[1]);
        $operator = $matches[2];
        $rightExpr = trim($matches[3]);

        // 좌측 해석 (복합 표현식 또는 단순 경로)
        // ?.는 optional chaining(경로 구문)이므로 제외, 실제 연산자만 매칭
        if (preg_match('/\?\?|\|\||&&|\(|!/', $leftExpr)) {
            // 원본 타입 보존 평가 시도 (배열 다중 값 매칭 지원)
            $leftValue = $this->evaluateComparisonOperand($leftExpr, $context);
        } else {
            $leftValue = $this->resolvePath($leftExpr, $context);
        }

        // 우측 해석 (리터럴 또는 경로)
        $rightValue = $this->resolveComparisonValue($rightExpr, $context);

        // 좌측이 null이면 JavaScript null 시맨틱 적용
        // SEO 컨텍스트에서 _global/_local 등 미존재 경로 참조 시 null 반환
        // null !== value → true, null === value → false (JavaScript 동작과 일치)
        if ($leftValue === null) {
            return match ($operator) {
                '!==', '!=' => ($rightValue === null) ? 'false' : 'true',
                '===', '==' => ($rightValue === null) ? 'true' : 'false',
                default => '',
            };
        }

        $result = match ($operator) {
            '===', '==' => $this->looseEquals($leftValue, $rightValue),
            '!==', '!=' => ! $this->looseEquals($leftValue, $rightValue),
            '>' => is_numeric($leftValue) && is_numeric($rightValue) && (float) $leftValue > (float) $rightValue,
            '<' => is_numeric($leftValue) && is_numeric($rightValue) && (float) $leftValue < (float) $rightValue,
            '>=' => is_numeric($leftValue) && is_numeric($rightValue) && (float) $leftValue >= (float) $rightValue,
            '<=' => is_numeric($leftValue) && is_numeric($rightValue) && (float) $leftValue <= (float) $rightValue,
            default => false,
        };

        return $result ? 'true' : 'false';
    }

    /**
     * 비교 좌측 복합 표현식을 원본 타입 보존하며 평가합니다.
     *
     * evaluateExpression()은 string만 반환하므로 배열 타입이 유실됩니다.
     * 이 메서드는 (path ?? fallback) 패턴에서 배열 오버라이드를 보존하여
     * looseEquals()의 배열 다중 값 매칭이 동작하도록 합니다.
     *
     * @param  string  $expr  좌측 표현식 (예: "(_local.activeTab ?? 'info')")
     * @param  array  $context  데이터 컨텍스트
     * @return mixed 해석된 값 (배열 타입 보존)
     */
    private function evaluateComparisonOperand(string $expr, array $context): mixed
    {
        // 외부 괄호 제거
        $inner = $expr;
        if (str_starts_with($inner, '(') && str_ends_with($inner, ')')) {
            $body = substr($inner, 1, -1);
            $depth = 0;
            $valid = true;
            for ($i = 0; $i < strlen($body); $i++) {
                if ($body[$i] === '(') {
                    $depth++;
                } elseif ($body[$i] === ')') {
                    $depth--;
                    if ($depth < 0) {
                        $valid = false;
                        break;
                    }
                }
            }
            if ($valid && $depth === 0) {
                $inner = $body;
            }
        }

        // 단순 null coalescing (path ?? fallback): 원본 타입 보존
        if (str_contains($inner, '??')) {
            $parts = $this->splitOutsideBrackets($inner, '??');
            if (count($parts) === 2 && ! preg_match('/\|\||&&/', $inner)) {
                return $this->evaluateRawWithNullCoalescing($inner, $context);
            }
        }

        // 기타 복합 표현식: evaluateExpression으로 문자열 평가 (기존 동작)
        $evaluated = $this->evaluateExpression($expr, $context);

        return $evaluated !== '' ? $evaluated : null;
    }

    /**
     * 비교 우측 값을 해석합니다.
     *
     * @param  string  $expr  우측 표현식
     * @param  array  $context  데이터 컨텍스트
     * @return mixed 해석된 값
     */
    private function resolveComparisonValue(string $expr, array $context): mixed
    {
        // 따옴표 문자열 리터럴
        if (preg_match('/^[\'"](.*)[\'"]\s*$/', $expr, $matches)) {
            return $matches[1];
        }

        // 숫자 리터럴
        if (is_numeric($expr)) {
            return $expr + 0;
        }

        // Boolean/null 리터럴
        if ($expr === 'true') {
            return true;
        }
        if ($expr === 'false') {
            return false;
        }
        if ($expr === 'null') {
            return null;
        }

        // 경로 참조
        return $this->resolvePath($expr, $context);
    }

    /**
     * 느슨한 동등 비교를 수행합니다.
     *
     * seo_overrides에서 배열 값이 설정된 경우 다중 값 매칭을 지원합니다.
     * 예: _local.activeTab = ["info", "reviews", "qna"] 설정 시
     *     _local.activeTab === 'reviews' → true (in_array 매칭)
     *
     * @param  mixed  $a  좌측 값
     * @param  mixed  $b  우측 값
     * @return bool 동등 여부
     */
    private function looseEquals(mixed $a, mixed $b): bool
    {
        // seo_overrides 배열 다중 값 매칭: 한쪽이 배열이면 in_array 체크
        // SEO 렌더링에서 탭/아코디언 등 다중 조건을 동시에 true로 만들기 위한 기능
        if (is_array($a) && ! is_array($b)) {
            return in_array($b, $a, false);
        }
        if (is_array($b) && ! is_array($a)) {
            return in_array($a, $b, false);
        }

        if (is_string($a) && is_string($b)) {
            return $a === $b;
        }

        if (is_numeric($a) && is_numeric($b)) {
            return (float) $a === (float) $b;
        }

        return $a == $b;
    }

    /**
     * 삼항 연산자를 평가합니다.
     *
     * `condition ? trueValue : falseValue` 형태의 삼항 표현식을 파싱하여 평가합니다.
     * `?.` (optional chaining)와 `?` (삼항)을 정확히 구분하며,
     * 중첩 삼항은 우측 결합(right-associative)으로 처리합니다.
     *
     * 조건은 원래 값의 참거짓으로 판정한다 — 글자 `'0'`·`'false'`·`'null'` 은 참이다(브라우저와 같음).
     * 종전에는 조건을 글자로 바꿔 이 셋을 거짓으로 봐 `?open=false` 같은 주소 값에서 브라우저와 반대 가지가 나갔다(7.2.3).
     *
     * @param  string  $expr  표현식
     * @param  array  $context  데이터 컨텍스트
     * @return string|null 평가 결과 (삼항이 아니면 null)
     */
    private function evaluateTernary(string $expr, array $context): ?string
    {
        $parts = $this->splitTernary($expr);
        if ($parts === null) {
            return null;
        }

        [$condition, $trueExpr, $falseExpr] = $parts;

        return $this->isJsTruthy($this->resolveToValue($condition, $context))
            ? $this->evaluateExpression($trueExpr, $context)
            : $this->evaluateExpression($falseExpr, $context);
    }

    /**
     * 삼항 연산자를 평가하여 원본 값(raw)을 반환합니다.
     *
     * resolveToValue()에서 호출되며, 결과를 [value] 배열로 래핑하여
     * null 결과와 "삼항이 아님"을 구분합니다. 조건 판정은 `evaluateTernary()` 와 같다.
     *
     * @param  string  $expr  표현식
     * @param  array  $context  데이터 컨텍스트
     * @return array|null [value] (삼항이면) 또는 null (삼항이 아니면)
     */
    private function evaluateTernaryRaw(string $expr, array $context): ?array
    {
        $parts = $this->splitTernary($expr);
        if ($parts === null) {
            return null;
        }

        [$condition, $trueExpr, $falseExpr] = $parts;

        return [$this->resolveToValue($this->isJsTruthy($this->resolveToValue($condition, $context)) ? $trueExpr : $falseExpr, $context)];
    }

    /**
     * 식을 최상위 삼항(`조건 ? 참 : 거짓`)으로 나눕니다 — 두 삼항 평가기가 함께 쓰는 정본.
     *
     * 따옴표·괄호·대괄호·백틱 문자열 안의 `?`·`:` 는 보지 않는다. `?.`·`??` 는 삼항이 아니다. 거짓 가지는 나머지 전부라
     * 중첩 삼항이 오른쪽으로 묶인다. 종전에는 같은 훑기가 두 메서드에 사본으로 있었다(7.2.3 한 벌로 합침).
     *
     * @param  string  $expr  표현식
     * @return array{0: string, 1: string, 2: string}|null [조건, 참 가지, 거짓 가지] 또는 삼항이 아니면 null
     *
     * @since 7.2.3
     */
    private function splitTernary(string $expr): ?array
    {
        $masked = ExpressionScanner::mask($expr);
        $len = strlen($masked);
        $depth = 0;
        $inSingle = false;
        $inDouble = false;
        $questionPos = -1;

        for ($i = 0; $i < $len; $i++) {
            $char = $masked[$i];

            if ($char === "'" && ! $inDouble) {
                $inSingle = ! $inSingle;

                continue;
            }
            if ($char === '"' && ! $inSingle) {
                $inDouble = ! $inDouble;

                continue;
            }
            if ($inSingle || $inDouble) {
                continue;
            }

            if ($char === '(' || $char === '[') {
                $depth++;

                continue;
            }
            if ($char === ')' || $char === ']') {
                $depth--;

                continue;
            }

            if ($depth === 0 && $char === '?') {
                // `?.` (optional chaining)·`??` (null coalescing)은 삼항이 아니다
                if ($i + 1 < $len && ($masked[$i + 1] === '.' || $masked[$i + 1] === '?')) {
                    $i++;

                    continue;
                }
                $questionPos = $i;
                break;
            }
        }

        if ($questionPos < 0) {
            return null;
        }

        $depth = 0;
        $inSingle = false;
        $inDouble = false;
        $colonPos = -1;

        for ($i = $questionPos + 1; $i < $len; $i++) {
            $char = $masked[$i];

            if ($char === "'" && ! $inDouble) {
                $inSingle = ! $inSingle;

                continue;
            }
            if ($char === '"' && ! $inSingle) {
                $inDouble = ! $inDouble;

                continue;
            }
            if ($inSingle || $inDouble) {
                continue;
            }

            if ($char === '(' || $char === '[') {
                $depth++;

                continue;
            }
            if ($char === ')' || $char === ']') {
                $depth--;

                continue;
            }

            if ($depth === 0 && $char === ':') {
                $colonPos = $i;
                break;
            }
        }

        if ($colonPos < 0) {
            return null;
        }

        return [
            trim(substr($expr, 0, $questionPos)),
            trim(substr($expr, $questionPos + 1, $colonPos - $questionPos - 1)),
            trim(substr($expr, $colonPos + 1)),
        ];
    }

    /**
     * 브래킷 외부에서 구분자로 문자열을 분할합니다.
     *
     * [] 또는 () 내부의 구분자는 무시합니다.
     *
     * @param  string  $expr  표현식
     * @param  string  $delimiter  구분자 (예: '??', '||', '&&')
     * @return array 분할된 배열 (분할 불가 시 [$expr])
     */
    private function splitOutsideBrackets(string $expr, string $delimiter): array
    {
        // 백틱 문자열 안의 구분자는 보지 않는다 — 가린 사본에서 위치를 찾고 원문에서 자른다(7.2.3)
        $masked = ExpressionScanner::mask($expr);
        $depth = 0;
        $len = strlen($expr);
        $delimLen = strlen($delimiter);

        for ($i = 0; $i <= $len - $delimLen; $i++) {
            $char = $masked[$i];
            if ($char === '[' || $char === '(') {
                $depth++;
            } elseif ($char === ']' || $char === ')') {
                $depth--;
            } elseif ($depth === 0 && substr($masked, $i, $delimLen) === $delimiter) {
                return [
                    substr($expr, 0, $i),
                    substr($expr, $i + $delimLen),
                ];
            }
        }

        return [$expr];
    }

    /**
     * dot notation + optional chaining + 배열 인덱스 + 브래킷 접근자로 값을 해석합니다.
     *
     * @param  string  $path  경로
     * @param  array  $context  데이터 컨텍스트
     * @return mixed 해석된 값 또는 null
     */
    private function resolvePath(string $path, array $context): mixed
    {
        // optional chaining (?.) → dot notation으로 변환
        // `?.[n]` 을 먼저 `[n]` 으로 바꾼다 — 종전에는 `a?.[0]?.b` 가 `a..0.b` 가 되어 null 이었다(7.2.3)
        $normalizedPath = str_replace(['?.[', '?.'], ['[', '.'], $path);

        // 동적 브래킷 접근자 감지: path.[expr].rest (단순 숫자 인덱스 제외)
        if (preg_match('/\[(?!\d+\])/', $normalizedPath)) {
            return $this->resolvePathWithBrackets($normalizedPath, $context);
        }

        // 배열 인덱스 처리: images[0] → images.0
        $normalizedPath = preg_replace('/\[(\d+)\]/', '.$1', $normalizedPath);

        // 1차: SEO 오버라이드 매칭 (배열 다중 값 매칭은 context 값보다 우선)
        // 예: _local.activeTab = ["info", "reviews", "qna"] → 탭 조건 모두 true
        $override = $this->matchSeoOverride($normalizedPath);
        if ($override !== null) {
            // 배열 다중 값 오버라이드: context 값보다 항상 우선 (모든 조건을 동시에 충족시키기 위함)
            if (is_array($override) && ! array_key_exists('*', $override)) {
                return $override;
            }

            // 와일드카드 오버라이드: context 값이 없을 때만 적용 (기존 동작 유지)
            $value = Arr::get($context, $normalizedPath);
            if ($value !== null) {
                return $value;
            }

            return $override;
        }

        // 2차: Arr::get()으로 직접 해석 시도
        $value = Arr::get($context, $normalizedPath);
        if ($value !== null) {
            return $value;
        }

        // 3차: 세그먼트별 순회하며 가상 프로퍼티 해석
        return $this->resolvePathWithVirtualProps($normalizedPath, $context);
    }

    /**
     * 세그먼트별로 경로를 순회하며 가상 프로퍼티를 해석합니다.
     *
     * PHP 배열/문자열에 존재하지 않지만 JavaScript에서 지원하는
     * 프로퍼티(length 등)를 부모 값의 타입에 따라 동적으로 해석합니다.
     *
     * @param  string  $normalizedPath  정규화된 경로 (dot notation)
     * @param  array  $context  데이터 컨텍스트
     * @return mixed 해석된 값 또는 null
     */
    private function resolvePathWithVirtualProps(string $normalizedPath, array $context): mixed
    {
        $segments = explode('.', $normalizedPath);
        $current = $context;

        for ($i = 0; $i < count($segments); $i++) {
            $segment = $segments[$i];

            // 현재 값이 배열이고 키가 존재하면 진행
            if (is_array($current) && array_key_exists($segment, $current)) {
                $current = $current[$segment];

                continue;
            }

            // 키가 존재하지 않으면 → 가상 프로퍼티 해석 시도
            $virtualValue = $this->resolveVirtualProperty($current, $segment);
            if ($virtualValue !== null) {
                // 가상 프로퍼티 뒤에 추가 세그먼트가 있으면 계속 순회
                if ($i < count($segments) - 1) {
                    $remainingPath = implode('.', array_slice($segments, $i + 1));

                    return is_array($virtualValue)
                        ? Arr::get($virtualValue, $remainingPath)
                        : null;
                }

                return $virtualValue;
            }

            return null;
        }

        return $current;
    }

    /**
     * 값의 타입에 따라 JavaScript 가상 프로퍼티를 해석합니다.
     *
     * @param  mixed  $value  부모 값
     * @param  string  $property  프로퍼티 이름
     * @return mixed 해석된 값 또는 null (미지원 프로퍼티)
     */
    private function resolveVirtualProperty(mixed $value, string $property): mixed
    {
        if (is_array($value)) {
            return match ($property) {
                'length' => count($value),
                default => null,
            };
        }

        if (is_string($value)) {
            return match ($property) {
                // 자바스크립트처럼 UTF-16 단위로 센다 — 이모지 하나는 2(7.2.3)
                'length' => $this->utf16Length($value),
                default => null,
            };
        }

        return null;
    }

    /**
     * SEO 오버라이드에서 경로 매칭을 수행합니다.
     *
     * seo_overrides._local / seo_overrides._global 내의 와일드카드("*") 키를
     * 사용하여, 동적 브래킷 접근이나 미존재 경로에 대해 기본값을 반환합니다.
     *
     * 예: normalizedPath = "_local.collapsedReplies.5"
     *     오버라이드: {"_local": {"collapsedReplies": {"*": false}}}
     *     → "collapsedReplies.*" 와일드카드 매칭 → false 반환
     *
     * @param  string  $normalizedPath  정규화된 경로 (dot notation)
     * @return mixed 매칭된 오버라이드 값 또는 null (매칭 없음)
     */
    private function matchSeoOverride(string $normalizedPath): mixed
    {
        if (empty($this->seoOverrides)) {
            return null;
        }

        foreach (['_local', '_global'] as $scope) {
            $scopeOverrides = $this->seoOverrides[$scope] ?? [];
            if (empty($scopeOverrides) || ! str_starts_with($normalizedPath, $scope.'.')) {
                continue;
            }

            $relativePath = substr($normalizedPath, strlen($scope) + 1);

            foreach ($scopeOverrides as $overrideKey => $overrideValue) {
                // 정확한 매칭: _local.key → overrideKey = "key"
                if ($relativePath === $overrideKey) {
                    return $overrideValue;
                }

                // 와일드카드 매칭: _local.collapsedReplies.xxx → overrideKey = "collapsedReplies"
                // overrideValue가 배열이고 "*" 키가 있으면 와일드카드
                if (is_array($overrideValue) && array_key_exists('*', $overrideValue)) {
                    // prefix.* 직접 매칭 (resolvePathWithBrackets에서 호출)
                    if ($relativePath === $overrideKey.'.*') {
                        return $overrideValue['*'];
                    }
                    // prefix.dynamicKey 매칭 (resolvePath에서 호출)
                    if (str_starts_with($relativePath, $overrideKey.'.')) {
                        return $overrideValue['*'];
                    }
                }
            }
        }

        return null;
    }

    /**
     * 브래킷 접근자가 포함된 경로를 해석합니다.
     *
     * 예: product.data.multi_currency.[preferredCurrency ?? 'KRW'].formatted
     *
     * @param  string  $path  경로 (optional chaining 이미 정규화됨)
     * @param  array  $context  데이터 컨텍스트
     * @return mixed 해석된 값 또는 null
     */
    private function resolvePathWithBrackets(string $path, array $context): mixed
    {
        if (preg_match('/^(.+?)\[(.+?)\](.*)$/', $path, $matches)) {
            $prefix = $matches[1];
            $bracketExpr = trim($matches[2]);
            $suffix = ltrim($matches[3], '.');

            // 브래킷 내부 표현식을 키로 해석
            $key = $this->resolveBracketExpression($bracketExpr, $context);
            if ($key === null) {
                // SEO 오버라이드: 브래킷 키 해석 불가 시 prefix에 대한 와일드카드 매칭
                // 예: _local.collapsedReplies?.[$computed.xxx] → $computed 미존재 → prefix 와일드카드 확인
                $normalizedPrefix = rtrim(preg_replace('/\[(\d+)\]/', '.$1', str_replace('?.', '.', $prefix)), '.');
                $override = $this->matchSeoOverride($normalizedPrefix.'.*');
                if ($override !== null) {
                    return $override;
                }

                return null;
            }

            // 경로 재구성 후 재귀 해석 (prefix 끝 dot 제거 — path.[key] 패턴의 이중 dot 방지)
            $fullPath = rtrim($prefix, '.').'.'.$key;
            if ($suffix !== '') {
                $fullPath .= '.'.$suffix;
            }

            return $this->resolvePath($fullPath, $context);
        }

        // fallback: 숫자 인덱스만 변환 후 해석
        $normalizedPath = preg_replace('/\[(\d+)\]/', '.$1', $path);

        return Arr::get($context, $normalizedPath);
    }

    /**
     * 브래킷 내부 표현식을 키 문자열로 해석합니다.
     *
     * @param  string  $expr  브래킷 내부 표현식
     * @param  array  $context  데이터 컨텍스트
     * @return string|null 해석된 키 또는 null
     */
    private function resolveBracketExpression(string $expr, array $context): ?string
    {
        // 문자열 리터럴: 'KRW' 또는 "KRW"
        if (preg_match('/^[\'"](.+?)[\'"]$/', $expr, $m)) {
            return $m[1];
        }

        // 숫자 인덱스
        if (is_numeric($expr)) {
            return $expr;
        }

        // null coalescing: path ?? 'fallback'
        if (str_contains($expr, '??')) {
            $parts = array_map('trim', explode('??', $expr, 2));
            $value = $this->resolvePath($parts[0], $context);
            if ($value !== null && $value !== '') {
                return $this->jsString($value);
            }

            // fallback (따옴표 제거)
            return trim($parts[1], " '\"");
        }

        // 경로 참조
        $value = $this->resolvePath($expr, $context);

        // 키는 자바스크립트 글자 변환 — PHP (string) 은 배열 키에서 예외를 냈다(7.2.3)
        return $value !== null ? $this->jsString($value) : null;
    }

    // ====================================================================
    // 메서드/함수 호출 평가 시스템
    // JavaScript 표현식의 메서드 호출을 PHP로 해석합니다.
    // ====================================================================

    /**
     * 표현식을 raw 값(배열/숫자/문자열 등)으로 해석합니다.
     *
     * evaluateExpression()과 달리 string이 아닌 원본 타입을 반환합니다.
     * 메서드 호출의 인수 해석이나 체이닝에 사용됩니다.
     *
     * @param  string  $expr  표현식
     * @param  array  $context  데이터 컨텍스트
     * @return mixed 해석된 값
     */
    private function resolveToValue(string $expr, array $context): mixed
    {
        $expr = trim($expr);
        if ($expr === '') {
            return null;
        }

        // 문자열 리터럴 — 따옴표 한 쌍으로 된 리터럴 하나만. `'/' + 'shop'` 처럼 따옴표로 시작·끝나는 식을
        // 리터럴 하나(`/' + 'shop`)로 읽지 않게 한다(engine-v1.84.0).
        if (preg_match('/^(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)")\s*$/s', $expr, $m)) {
            return isset($m[2]) ? $m[2] : $m[1];
        }

        // 백틱 문자열 하나: `글자 ${식} 글자` (7.2.3)
        [$isTemplate, $templateValue] = $this->resolveTemplateLiteral($expr, $context);
        if ($isTemplate) {
            return $templateValue;
        }

        // 숫자 리터럴
        if (is_numeric($expr)) {
            return $expr + 0;
        }

        // Boolean/null/빈 배열 리터럴
        if ($expr === 'true') {
            return true;
        }
        if ($expr === 'false') {
            return false;
        }
        if ($expr === 'null') {
            return null;
        }
        if ($expr === '[]') {
            return [];
        }

        // 배열 리터럴: ['a','b','c'] 또는 [...arr, item] → PHP 배열
        // 여는 `[` 의 짝이 식 끝일 때만 — `[1,2][1]` 은 리터럴 뒤 접근이다(7.2.3)
        if (str_starts_with($expr, '[') && str_ends_with($expr, ']') && $this->findMatchingBracket($expr, 0) === strlen($expr) - 1) {
            $parsed = $this->parseArrayLiteral($expr, $context);
            if ($parsed !== null) {
                return $parsed;
            }
        }

        // 객체 리터럴: {key: value, ...obj} → PHP 연상 배열
        if (str_starts_with($expr, '{') && str_ends_with($expr, '}')) {
            $parsed = $this->parseObjectLiteral($expr, $context);
            if ($parsed !== null) {
                return $parsed;
            }
        }

        // 외부 괄호 제거: (expr) → expr
        if (str_starts_with($expr, '(') && str_ends_with($expr, ')')) {
            $inner = substr($expr, 1, -1);
            $depth = 0;
            $valid = true;
            for ($i = 0; $i < strlen($inner); $i++) {
                if ($inner[$i] === '(') {
                    $depth++;
                } elseif ($inner[$i] === ')') {
                    $depth--;
                    if ($depth < 0) {
                        $valid = false;
                        break;
                    }
                }
            }
            if ($valid && $depth === 0) {
                return $this->resolveToValue($inner, $context);
            }
        }

        // 삼항·null 병합·더하기는 메서드 호출 판정보다 먼저 본다 — 식이 `)` 로 끝나도 최상위가 이 연산이면
        // 통째로 메서드 호출로 읽어 엉뚱한 값을 냈다(`c ? '' : '/'.concat(x)` 가 c 참일 때 'x' 값, engine-v1.84.0).
        // 삼항 연산자: condition ? trueExpr : falseExpr
        $ternaryResult = $this->evaluateTernaryRaw($expr, $context);
        if ($ternaryResult !== null) {
            return $ternaryResult[0]; // 배열로 래핑하여 null 결과도 구분
        }

        // null coalescing — JS 와 같이 null(undefined)일 때만 오른쪽으로 넘긴다. 빈 문자열은 값이다:
        // `{{_global.shopBase ?? '/shop'}}` 에서 상점을 루트에 붙인 사이트의 `''` 가 '/shop' 으로 바뀌었다(engine-v1.84.0).
        if (str_contains($expr, '??')) {
            $parts = $this->splitOutsideBrackets($expr, '??');
            if (count($parts) === 2) {
                $value = $this->resolveToValue(trim($parts[0]), $context);
                if ($value !== null) {
                    return $value;
                }

                return $this->resolveToValue(trim($parts[1]), $context);
            }
        }

        // 논리·비교·더하기·산술·부정 (JS 우선순위 — 낮은 것부터)
        $operatorResult = $this->evaluateOperatorsRaw($expr, $context);
        if ($operatorResult !== null) {
            return $operatorResult[0];
        }

        // 묶음 + 접근 사슬: (식).length · (식)?.이름 · (식)[n] · [1,2].length · `…`.length (7.2.3)
        // 종전에는 이 분기가 없어 `(목록 ?? []).length` 가 null 이 됐다(공개 #168)
        [$isChain, $chainValue] = $this->resolvePostfixChain($expr, $context);
        if ($isChain) {
            return $chainValue;
        }

        // 메서드/함수 호출 ($t, $localized 등 $ 접두사 함수 포함)
        if (preg_match('/[\w$]+\s*\(/', $expr)) {
            if (str_ends_with($expr, ')')) {
                $result = $this->evaluateCallExpression($expr, $context);
                if ($result !== null) {
                    return $result;
                }
            }

            // 메서드 호출 + 후속 프로퍼티: expr().prop
            // 뒤따르는 것이 프로퍼티 경로(`.a.b`·`?.a`)일 때만 — `list?.includes('x') ?? true` 처럼 연산자가
            // 이어지면 아래 `??`·삼항 해석으로 넘긴다. 종전에는 ` ?? true` 를 프로퍼티 이름으로 읽어 null 을
            // 돌려줘, 목록에 있어도 거짓이 됐다(engine-v1.84.0).
            $lastParen = strrpos($expr, ')');
            if ($lastParen !== false && $lastParen < strlen($expr) - 1
                && preg_match('/^\??\.[\w.?]+$/', substr($expr, $lastParen + 1)) === 1) {
                $methodPart = substr($expr, 0, $lastParen + 1);
                $propPart = ltrim(substr($expr, $lastParen + 1), '?.');

                $methodResult = $this->evaluateCallExpression($methodPart, $context);
                if ($methodResult !== null && $propPart !== '') {
                    $current = $methodResult;
                    foreach (explode('.', str_replace('?.', '.', $propPart)) as $seg) {
                        if ($seg === '') {
                            continue;
                        }
                        $virtual = $this->resolveVirtualProperty($current, $seg);
                        if ($virtual !== null) {
                            $current = $virtual;

                            continue;
                        }
                        if (is_array($current) && array_key_exists($seg, $current)) {
                            $current = $current[$seg];

                            continue;
                        }

                        return null;
                    }

                    return $current;
                }
            }
        }

        // 경로 해석 (raw 값 반환)
        return $this->resolvePath($expr, $context);
    }

    /**
     * 「머리 + 접근 사슬」 꼴의 식을 원래 값으로 풉니다 — 값 경로·문자열 경로가 함께 쓰는 정본.
     *
     * 머리: `( … )` 괄호 묶음, `[ … ]` 배열 리터럴, `` `…` `` 백틱 문자열. 접근 사슬: `.이름`·`?.이름`·`[식]`·`?.[식]` 이
     * 하나 이상. 사슬에 메서드 호출(`(`)이 있으면 처리하지 않는다 — 메서드 호출은 `evaluateCallExpression()` 이 맡고, 그쪽이
     * 객체 식을 `resolveToValue()` 로 풀 때 이 메서드가 다시 불린다.
     *
     * 마디마다 현재 값이 null 이면 null 로 끝낸다(`?.` 가 아니어도 — 브라우저는 TypeError 지만 봇 화면은 빈 값으로 둔다).
     * 이름은 배열 키를 먼저, 없으면 가상 프로퍼티(`length`)를 본다. `[식]` 은 키를 풀어 배열 키 또는 글자의 n번째 글자.
     *
     * @param  string  $expr  표현식 (앞뒤 공백 제거됨)
     * @param  array  $context  데이터 컨텍스트
     * @return array{0: bool, 1: mixed} [처리함, 값]
     *
     * @since 7.2.3
     */
    private function resolvePostfixChain(string $expr, array $context): array
    {
        $first = $expr[0] ?? '';
        if ($first !== '(' && $first !== '[' && $first !== '`') {
            return [false, null];
        }

        $headEnd = $first === '`'
            ? ExpressionScanner::templateEnd($expr, 0)
            : $this->findMatchingBracket($expr, 0);
        if ($headEnd === null || $headEnd === false || $headEnd >= strlen($expr) - 1) {
            return [false, null];
        }

        // 사슬을 마디로 나눈다 — 사슬 밖의 글자(연산자·메서드 호출)가 하나라도 있으면 이 꼴이 아니다
        $steps = [];
        $len = strlen($expr);
        $i = $headEnd + 1;
        while ($i < $len) {
            if (ctype_space($expr[$i])) {
                $i++;

                continue;
            }

            if (substr($expr, $i, 2) === '?.') {
                $i += 2;
            } elseif ($expr[$i] === '.') {
                $i++;
            } elseif ($expr[$i] !== '[') {
                return [false, null];
            }

            if (($expr[$i] ?? '') === '[') {
                $close = $this->findMatchingBracket($expr, $i);
                if ($close === false) {
                    return [false, null];
                }
                $steps[] = ['bracket', trim(substr($expr, $i + 1, $close - $i - 1))];
                $i = $close + 1;

                continue;
            }

            if (! preg_match('/\G[A-Za-z_$][\w$]*/', $expr, $m, 0, $i)) {
                return [false, null];
            }
            $i += strlen($m[0]);

            // 이름 바로 뒤가 `(` 면 메서드 호출 — 이 꼴이 아니다
            $next = ltrim(substr($expr, $i));
            if (str_starts_with($next, '(')) {
                return [false, null];
            }

            $steps[] = ['name', $m[0]];
        }

        if ($steps === []) {
            return [false, null];
        }

        $head = substr($expr, 0, $headEnd + 1);
        $current = $this->resolveToValue($first === '(' ? substr($head, 1, -1) : $head, $context);

        foreach ($steps as [$kind, $key]) {
            if ($current === null) {
                return [true, null];
            }

            if ($kind === 'bracket') {
                $key = $this->jsString($this->resolveToValue($key, $context), true);
            }

            $current = $this->memberOf($current, $key);
        }

        return [true, $current];
    }

    /**
     * 값의 멤버 하나를 읽습니다 — 배열 키, 가상 프로퍼티(`length`), 글자의 n번째 글자.
     *
     * @param  mixed  $value  부모 값
     * @param  string  $key  멤버 이름 또는 키
     * @return mixed 멤버 값 (없으면 null)
     *
     * @since 7.2.3
     */
    private function memberOf(mixed $value, string $key): mixed
    {
        if (is_array($value)) {
            if (array_key_exists($key, $value)) {
                return $value[$key];
            }

            return $this->resolveVirtualProperty($value, $key);
        }

        if (is_string($value)) {
            if (preg_match('/^\d+$/', $key) === 1) {
                $char = mb_substr($value, (int) $key, 1);

                return $char === '' ? null : $char;
            }

            return $this->resolveVirtualProperty($value, $key);
        }

        return null;
    }

    /**
     * 식 전체가 백틱 문자열 하나일 때 그 글자를 만듭니다.
     *
     * 안을 왼쪽부터 훑어 글자 조각과 `${식}` 을 나눈다. 이스케이프 `` \` ``·`\$`·`\\`·`\n`·`\t` 를 풀고, 식 조각은
     * 원래 값으로 풀어 자바스크립트 글자 변환으로 잇는다(`${없는값}` 은 `undefined`, `${null}` 은 `null`, 배열은 쉼표로 이음).
     * 안쪽 식에 다시 백틱 문자열이 와도 된다. 닫히지 않은 백틱은 처리한 것으로 보고 빈 값(null)을 돌려준다(예외 없음).
     *
     * @param  string  $expr  표현식 (앞뒤 공백 제거됨)
     * @param  array  $context  데이터 컨텍스트
     * @return array{0: bool, 1: string|null} [처리함, 글자]
     *
     * @since 7.2.3
     */
    private function resolveTemplateLiteral(string $expr, array $context): array
    {
        if (($expr[0] ?? '') !== '`') {
            return [false, null];
        }

        $end = ExpressionScanner::templateEnd($expr, 0);
        if ($end === null) {
            // 닫히지 않은 백틱 — 브라우저는 구문 오류다. 봇 화면은 그 값만 비운다
            return [true, null];
        }
        if ($end !== strlen($expr) - 1) {
            return [false, null];
        }

        $out = '';
        for ($i = 1; $i < $end; $i++) {
            $char = $expr[$i];

            if ($char === '\\') {
                $next = $expr[++$i] ?? '';
                $out .= match ($next) {
                    'n' => "\n",
                    't' => "\t",
                    'r' => "\r",
                    default => $next,
                };

                continue;
            }

            if ($char === '$' && ($expr[$i + 1] ?? '') === '{') {
                $close = ExpressionScanner::placeholderEnd($expr, $i + 1);
                if ($close === null || $close > $end) {
                    return [true, null];
                }
                $inner = trim(substr($expr, $i + 2, $close - $i - 2));
                $out .= $this->jsString($this->resolveToValue($inner, $context), $this->isNullValued($inner, $context));
                $i = $close;

                continue;
            }

            $out .= $char;
        }

        return [true, $out];
    }

    /**
     * 식의 값이 「null」(값이 null 로 있음)인지 판정합니다 — 「없음」(undefined)과 가르기 위해서다.
     *
     * PHP 는 null 과 undefined 를 구분하지 못한다. 글자 변환(`String`·`+`·백틱)과 수 변환(`Number`)에서만 둘이 다르므로
     * 그 자리에서 이 판정을 쓴다: `null` 리터럴이거나, 컨텍스트에 키가 있고 값이 null 인 단순 경로면 null 이다.
     *
     * @param  string  $expr  식
     * @param  array  $context  데이터 컨텍스트
     * @return bool 값이 null 로 있으면 true (없는 값이면 false)
     *
     * @since 7.2.3
     */
    private function isNullValued(string $expr, array $context): bool
    {
        $expr = trim($expr);
        if ($expr === 'null') {
            return true;
        }
        if ($expr === 'undefined' || ! $this->isPlainPath($expr)) {
            return false;
        }

        $normalized = preg_replace('/\[(\d+)\]/', '.$1', str_replace(['?.[', '?.'], ['[', '.'], $expr));
        $normalized = preg_replace('/\[[\'"]([^\'"]*)[\'"]\]/', '.$1', (string) $normalized);

        $current = $context;
        foreach (explode('.', (string) $normalized) as $segment) {
            if (! is_array($current) || ! array_key_exists($segment, $current)) {
                return false;
            }
            $current = $current[$segment];
        }

        return $current === null;
    }

    /**
     * 자바스크립트 수 변환(`Number(x)`)과 같은 값을 돌려줍니다.
     *
     * 수는 그대로, 참거짓은 1·0, null 은 0(없는 값이면 NaN), 글자는 앞뒤 공백을 떼고 빈 글자면 0 · 10진·지수·`0x`·`0b`·`0o`·
     * `Infinity` 를 읽고 그 밖은 NaN, 배열은 글자로 바꾼 뒤 같은 규칙(원소 0개 0 · 1개면 그 원소), 객체는 NaN.
     *
     * @param  mixed  $value  값
     * @param  bool  $missing  null 이 「없는 값」(undefined)인지
     * @return int|float 수 (NaN·Infinity 는 float)
     *
     * @since 7.2.3
     */
    private function jsNumber(mixed $value, bool $missing = false): int|float
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }
        if ($value === null) {
            return $missing ? NAN : 0;
        }
        if (is_array($value)) {
            return array_is_list($value) ? $this->jsNumber($this->jsString($value)) : NAN;
        }
        if (! is_string($value)) {
            return NAN;
        }

        $text = (string) preg_replace('/^[\s\x{00A0}\x{FEFF}]+|[\s\x{00A0}\x{FEFF}]+$/u', '', $value);
        if ($text === '') {
            return 0;
        }
        if (preg_match('/^[+-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?$/', $text) === 1) {
            return $this->normalizeNumber((float) $text);
        }
        if (preg_match('/^([+-]?)Infinity$/', $text, $m) === 1) {
            return $m[1] === '-' ? -INF : INF;
        }
        if (preg_match('/^0([xXbBoO])([0-9a-fA-F]+)$/', $text, $m) === 1) {
            $base = match (strtolower($m[1])) {
                'x' => 16,
                'b' => 2,
                default => 8,
            };
            $digits = strtolower($m[2]);
            if (strspn($digits, substr('0123456789abcdef', 0, $base)) !== strlen($digits)) {
                return NAN;
            }

            return $this->normalizeNumber((float) base_convert($digits, $base, 10));
        }

        return NAN;
    }

    /**
     * 정수 값인 float 을 int 로 돌려줍니다 (PHP 정수 범위 안일 때만).
     *
     * @param  float  $value  수
     * @return int|float 정수 값이면 int
     *
     * @since 7.2.3
     */
    private function normalizeNumber(float $value): int|float
    {
        if (is_finite($value) && $value == floor($value) && abs($value) < 9007199254740992) {
            return (int) $value;
        }

        return $value;
    }

    /**
     * 수를 자바스크립트 `String(수)` 와 같은 글자로 바꿉니다.
     *
     * 정수 값은 소수점 없이, 그 밖은 가장 짧은 왕복 표기(`0.1 + 0.2` → `0.30000000000000004`), 지수 표기는 10^21 이상과
     * 10^-7 미만에서만(`1e+21`·`1.5e-7`). NaN 은 `NaN`, 무한은 `Infinity`. PHP `(string)` 은 정밀도 14 자리로 잘라
     * `0.3`·`1.0E+21` 이 된다.
     *
     * @param  int|float  $value  수
     * @return string 글자
     *
     * @since 7.2.3
     */
    private function jsNumberToString(int|float $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_nan($value)) {
            return 'NaN';
        }
        if (is_infinite($value)) {
            return $value > 0 ? 'Infinity' : '-Infinity';
        }
        if ($value == 0.0) {
            return '0';
        }

        $sign = $value < 0 ? '-' : '';
        // 가장 짧은 왕복 표기(serialize_precision=-1)를 자릿수와 10의 지수로 나눈다
        // 값 = 0.digits × 10^n 꼴로 맞춘다 (digits 는 앞뒤 0 을 뗀 유효 숫자)
        $repr = strtolower(var_export(abs($value), true));
        [$mantissa, $exponent] = array_pad(explode('e', $repr), 2, '0');
        [$intPart, $fracPart] = array_pad(explode('.', $mantissa), 2, '');
        $significant = ltrim($intPart.$fracPart, '0');
        $n = strlen($significant) + (int) $exponent - strlen($fracPart);
        $digits = rtrim($significant, '0');
        if ($digits === '') {
            return '0';
        }

        $k = strlen($digits);

        if ($k <= $n && $n <= 21) {
            return $sign.$digits.str_repeat('0', $n - $k);
        }
        if (0 < $n && $n <= 21) {
            return $sign.substr($digits, 0, $n).'.'.substr($digits, $n);
        }
        if (-6 < $n && $n <= 0) {
            return $sign.'0.'.str_repeat('0', -$n).$digits;
        }

        $e = $n - 1;
        $mant = $k === 1 ? $digits : $digits[0].'.'.substr($digits, 1);

        return $sign.$mant.'e'.($e >= 0 ? '+' : '-').abs($e);
    }

    /**
     * 글자의 길이를 자바스크립트처럼 UTF-16 단위로 셉니다 (`'😀'.length` = 2).
     *
     * @param  string  $value  글자
     * @return int 길이
     *
     * @since 7.2.3
     */
    private function utf16Length(string $value): int
    {
        if ($value === '' || preg_match('/[\x{10000}-\x{10FFFF}]/u', $value) !== 1) {
            return mb_strlen($value);
        }

        return intdiv(strlen((string) mb_convert_encoding($value, 'UTF-16LE', 'UTF-8')), 2);
    }

    /**
     * 배열 리터럴 문자열을 PHP 배열로 파싱합니다.
     *
     * JavaScript 배열 리터럴 ['a', 'b', 123, true] 등을 지원합니다.
     * 스프레드 연산자 [...arr, item]도 지원합니다.
     * context가 제공되면 스프레드 및 표현식 요소를 평가합니다.
     *
     * @param  string  $expr  배열 리터럴 문자열 (예: "['gallery','card']")
     * @param  array|null  $context  데이터 컨텍스트 (스프레드/표현식 평가용)
     * @return array|null 파싱된 배열 또는 null (파싱 불가 시)
     */
    private function parseArrayLiteral(string $expr, ?array $context = null): ?array
    {
        $inner = trim(substr($expr, 1, -1));
        if ($inner === '') {
            return [];
        }

        $elements = $this->splitArgs($inner);
        $result = [];

        foreach ($elements as $element) {
            $element = trim($element);

            // 배열 스프레드: ...arr
            if (str_starts_with($element, '...')) {
                if ($context === null) {
                    return null;
                }
                $spreadExpr = trim(substr($element, 3));
                $spreadValue = $this->resolveToValue($spreadExpr, $context);
                if (is_array($spreadValue)) {
                    foreach ($spreadValue as $v) {
                        $result[] = $v;
                    }
                }

                continue;
            }

            // 문자열 리터럴
            if (preg_match('/^[\'"](.*)[\'"]\s*$/', $element, $m)) {
                $result[] = $m[1];

                continue;
            }

            // 숫자 리터럴
            if (is_numeric($element)) {
                $result[] = $element + 0;

                continue;
            }

            // boolean/null
            if ($element === 'true') {
                $result[] = true;

                continue;
            }
            if ($element === 'false') {
                $result[] = false;

                continue;
            }
            if ($element === 'null') {
                $result[] = null;

                continue;
            }

            // context 있으면 표현식으로 평가 — 값이 없는 원소(null)도 자리를 지킨다. 브라우저의 [flag, nul, 1] 은
            // 원소 3개다. 종전에는 null 원소 하나 때문에 리터럴 전체를 버렸다(7.2.3)
            if ($context !== null) {
                $result[] = $this->resolveToValue($element, $context);

                continue;
            }

            // 리터럴이 아닌 요소가 있고 context도 없으면 배열 리터럴로 취급하지 않음
            return null;
        }

        return $result;
    }

    /**
     * 객체 리터럴 문자열을 PHP 연상 배열로 파싱합니다.
     *
     * JavaScript 객체 리터럴 { key: value, key2: 'text' } 등을 지원합니다.
     * 스프레드 연산자 { ...obj, key: value }도 지원합니다.
     * 동적 키 { [expr]: value }도 지원합니다.
     *
     * @param  string  $expr  객체 리터럴 문자열 (예: "{ status: 'active', ...defaults }")
     * @param  array  $context  데이터 컨텍스트
     * @return array|null 파싱된 연상 배열 또는 null (파싱 불가 시)
     */
    private function parseObjectLiteral(string $expr, array $context): ?array
    {
        $inner = trim(substr($expr, 1, -1));
        if ($inner === '') {
            return [];
        }

        $entries = $this->splitArgs($inner);
        $result = [];

        foreach ($entries as $entry) {
            $entry = trim($entry);

            // 스프레드: ...obj
            if (str_starts_with($entry, '...')) {
                $spreadExpr = trim(substr($entry, 3));
                $spreadValue = $this->resolveToValue($spreadExpr, $context);
                if (is_array($spreadValue)) {
                    foreach ($spreadValue as $k => $v) {
                        $result[$k] = $v;
                    }
                }

                continue;
            }

            // 동적 키: [expr]: value
            if (str_starts_with($entry, '[')) {
                $closeBracket = $this->findMatchingBracket($entry, 0);
                if ($closeBracket !== false) {
                    $keyExpr = trim(substr($entry, 1, $closeBracket - 1));
                    $rest = trim(substr($entry, $closeBracket + 1));

                    // ]: value → value 부분 추출
                    if (str_starts_with($rest, ':')) {
                        $valueExpr = trim(substr($rest, 1));
                        $key = $this->resolveToValue($keyExpr, $context);
                        if ($key === null || $key === '') {
                            continue;
                        }
                        $value = $this->resolveObjectPropertyValue($valueExpr, $context);
                        // 계산 키는 자바스크립트 글자 변환(7.2.3)
                        $result[$this->jsString($key)] = $value;

                        continue;
                    }
                }

                return null;
            }

            // 일반 key: value
            $colonPos = $this->findColonInEntry($entry);
            if ($colonPos === false) {
                // shorthand property: { key } → key: key 형태
                $value = $this->resolveToValue($entry, $context);
                $result[$entry] = $value;

                continue;
            }

            $key = trim(substr($entry, 0, $colonPos));
            $valueExpr = trim(substr($entry, $colonPos + 1));

            // 따옴표로 감싸인 키
            if (preg_match('/^[\'"](.+)[\'"]$/', $key, $m)) {
                $key = $m[1];
            }

            $value = $this->resolveObjectPropertyValue($valueExpr, $context);
            $result[$key] = $value;
        }

        return $result;
    }

    /**
     * 객체 리터럴 프로퍼티 값을 해석합니다.
     *
     * @param  string  $valueExpr  값 표현식
     * @param  array  $context  데이터 컨텍스트
     * @return mixed 해석된 값
     */
    private function resolveObjectPropertyValue(string $valueExpr, array $context): mixed
    {
        // 문자열 리터럴
        if (preg_match('/^[\'"](.*)[\'"]\s*$/', $valueExpr, $m)) {
            return $m[1];
        }

        // 숫자 리터럴
        if (is_numeric($valueExpr)) {
            return $valueExpr + 0;
        }

        // boolean/null
        if ($valueExpr === 'true') {
            return true;
        }
        if ($valueExpr === 'false') {
            return false;
        }
        if ($valueExpr === 'null') {
            return null;
        }

        // 배열/객체 리터럴
        if (str_starts_with($valueExpr, '[') && str_ends_with($valueExpr, ']')) {
            $parsed = $this->parseArrayLiteral($valueExpr, $context);
            if ($parsed !== null) {
                return $parsed;
            }
        }
        if (str_starts_with($valueExpr, '{') && str_ends_with($valueExpr, '}')) {
            $parsed = $this->parseObjectLiteral($valueExpr, $context);
            if ($parsed !== null) {
                return $parsed;
            }
        }

        // 표현식으로 평가
        return $this->resolveToValue($valueExpr, $context);
    }

    /**
     * 객체 리터럴 엔트리에서 key: value 구분용 콜론 위치를 찾습니다.
     *
     * 중첩 구조 내부의 콜론(삼항 연산자의 : 등)은 무시합니다.
     *
     * @param  string  $entry  단일 엔트리 문자열
     * @return int|false 콜론 위치 또는 false
     */
    private function findColonInEntry(string $entry): int|false
    {
        // 백틱 문자열 안의 괄호·콜론은 세지 않는다(7.2.3)
        $entry = ExpressionScanner::mask($entry);
        $depth = 0;
        $inQuote = null;

        for ($i = 0; $i < strlen($entry); $i++) {
            $char = $entry[$i];

            if ($inQuote !== null) {
                if ($char === $inQuote && ($i === 0 || $entry[$i - 1] !== '\\')) {
                    $inQuote = null;
                }

                continue;
            }

            if ($char === "'" || $char === '"') {
                $inQuote = $char;

                continue;
            }

            if (in_array($char, ['(', '[', '{'])) {
                $depth++;
            }
            if (in_array($char, [')', ']', '}'])) {
                $depth--;
            }

            if ($char === ':' && $depth === 0) {
                return $i;
            }
        }

        return false;
    }

    /**
     * 문자열에서 매칭되는 닫는 브래킷 위치를 찾습니다.
     *
     * @param  string  $str  문자열
     * @param  int  $openPos  여는 브래킷 위치
     * @return int|false 닫는 브래킷 위치 또는 false
     */
    private function findMatchingBracket(string $str, int $openPos): int|false
    {
        // 백틱 문자열 안의 괄호·콜론은 세지 않는다(7.2.3)
        $str = ExpressionScanner::mask($str);
        $open = $str[$openPos];
        $close = match ($open) {
            '[' => ']',
            '(' => ')',
            '{' => '}',
            default => null,
        };

        if ($close === null) {
            return false;
        }

        $depth = 0;
        $inQuote = null;

        for ($i = $openPos; $i < strlen($str); $i++) {
            $char = $str[$i];

            if ($inQuote !== null) {
                if ($char === $inQuote && ($i === 0 || $str[$i - 1] !== '\\')) {
                    $inQuote = null;
                }

                continue;
            }

            if ($char === "'" || $char === '"') {
                $inQuote = $char;

                continue;
            }

            if ($char === $open) {
                $depth++;
            }
            if ($char === $close) {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }

        return false;
    }

    /**
     * 메서드/함수 호출 표현식을 평가합니다.
     *
     * @param  string  $expr  표현식 (반드시 )로 끝나야 함)
     * @param  array  $context  데이터 컨텍스트
     * @return mixed 평가 결과 또는 null (해석 불가)
     */
    private function evaluateCallExpression(string $expr, array $context): mixed
    {
        $call = $this->parseCallExpression($expr);
        if ($call === null) {
            return null;
        }

        return match ($call['type']) {
            'static' => $this->evaluateStaticCall($call['class'], $call['method'], $call['args'], $context),
            'global' => $this->evaluateGlobalFunction($call['function'], $call['args'], $context),
            'instance' => $this->evaluateInstanceCall($call['object'], $call['method'], $call['args'], $context),
            default => null,
        };
    }

    /**
     * 메서드 호출 구문을 파싱합니다.
     *
     * 지원 형태:
     * - 정적 메서드: Object.values(expr), Math.min(a, b)
     * - 전역 함수: Number(expr), String(expr)
     * - 인스턴스 메서드: expr.method(args)
     *
     * @param  string  $expr  표현식
     * @return array|null 파싱 결과 또는 null
     */
    private function parseCallExpression(string $expr): ?array
    {
        $len = strlen($expr);
        if ($len === 0 || $expr[$len - 1] !== ')') {
            return null;
        }

        // 매칭되는 ( 찾기 — 백틱 문자열 안의 괄호는 세지 않는다(7.2.3)
        $masked = ExpressionScanner::mask($expr);
        $depth = 0;
        $openPos = -1;
        for ($i = $len - 1; $i >= 0; $i--) {
            if ($masked[$i] === ')') {
                $depth++;
            } elseif ($masked[$i] === '(') {
                $depth--;
                if ($depth === 0) {
                    $openPos = $i;
                    break;
                }
            }
        }

        if ($openPos < 0) {
            return null;
        }

        $beforeParen = substr($expr, 0, $openPos);
        $argsStr = substr($expr, $openPos + 1, $len - $openPos - 2);

        // 정적 메서드: Object.values, Math.min, Array.isArray, JSON.stringify 등
        if (preg_match('/^(Object|Math|Array|JSON|Date|Number)\.([\w]+)$/', $beforeParen, $m)) {
            return ['type' => 'static', 'class' => $m[1], 'method' => $m[2], 'args' => $argsStr];
        }

        // 전역 함수: Number(), String(), parseInt(), $t(), $localized() 등
        if (preg_match('/^(Number|String|Boolean|parseInt|parseFloat|isNaN|isFinite|encodeURIComponent|decodeURIComponent|\$t|\$localized)$/', $beforeParen)) {
            return ['type' => 'global', 'function' => $beforeParen, 'args' => $argsStr];
        }

        // 인스턴스 메서드: expr.method() · 옵셔널 체이닝 expr?.method()
        // `?.` 의 `?` 를 객체 식에 남기면 경로 해석이 실패해 null 이 된다 — 그러면 `list?.includes('x') ?? true` 가
        // 목록에 없어도 true 로 평가돼 브라우저(false)와 갈렸다(engine-v1.84.0). 객체가 null 이면 호출 결과도 null 이다.
        if (preg_match('/^(.+?)(\?)?\.([\w]+)$/', $beforeParen, $m)) {
            return ['type' => 'instance', 'object' => $m[1], 'method' => $m[3], 'args' => $argsStr];
        }

        return null;
    }

    /**
     * 메서드 인수 문자열을 쉼표로 분할합니다.
     *
     * 따옴표, 괄호, 브래킷 내부의 쉼표는 무시합니다.
     *
     * @param  string  $argsStr  인수 문자열
     * @return array 분할된 인수 문자열 배열
     */
    private function splitArgs(string $argsStr): array
    {
        $argsStr = trim($argsStr);
        if ($argsStr === '') {
            return [];
        }

        $args = [];
        $current = '';
        $depth = 0;
        $inQuote = null;
        // 백틱 문자열 안의 쉼표·괄호는 인자 구분으로 보지 않는다 — 판정은 가린 사본, 글자는 원문(7.2.3)
        $masked = ExpressionScanner::mask($argsStr);

        for ($i = 0; $i < strlen($argsStr); $i++) {
            $char = $masked[$i];

            if ($inQuote !== null) {
                $current .= $argsStr[$i];
                if ($char === $inQuote && ($i === 0 || $argsStr[$i - 1] !== '\\')) {
                    $inQuote = null;
                }

                continue;
            }

            if ($char === "'" || $char === '"') {
                $inQuote = $char;
                $current .= $char;

                continue;
            }

            if (in_array($char, ['(', '[', '{'])) {
                $depth++;
            }
            if (in_array($char, [')', ']', '}'])) {
                $depth--;
            }

            if ($char === ',' && $depth === 0) {
                $args[] = trim($current);
                $current = '';

                continue;
            }

            $current .= $argsStr[$i];
        }

        if (trim($current) !== '') {
            $args[] = trim($current);
        }

        return $args;
    }

    /**
     * 정적 메서드를 평가합니다.
     *
     * @param  string  $class  클래스명 (Object, Math, Array, JSON, Date, Number)
     * @param  string  $method  메서드명
     * @param  string  $argsStr  인수 문자열
     * @param  array  $context  데이터 컨텍스트
     * @return mixed 평가 결과 또는 null
     */
    private function evaluateStaticCall(string $class, string $method, string $argsStr, array $context): mixed
    {
        $args = $this->splitArgs($argsStr);
        $resolvedArgs = array_map(fn ($a) => $this->resolveToValue($a, $context), $args);

        return match ($class) {
            'Object' => match ($method) {
                'keys' => is_array($resolvedArgs[0] ?? null) ? array_keys($resolvedArgs[0]) : [],
                'values' => is_array($resolvedArgs[0] ?? null) ? array_values($resolvedArgs[0]) : [],
                'entries' => is_array($resolvedArgs[0] ?? null)
                    ? array_map(fn ($k, $v) => [$k, $v], array_keys($resolvedArgs[0]), array_values($resolvedArgs[0]))
                    : [],
                'assign' => $this->objectAssign($resolvedArgs),
                default => null,
            },
            'Math' => match ($method) {
                // JS Math.min(a)·Math.max(a) 는 a, 인자 없음은 ±Infinity — PHP min()/max() 는 인자 하나(배열 아님)·0개에서 오류
                // 수가 아닌 인자가 하나라도 있으면 JS 는 NaN — 값 없음(null)으로 돌려준다
                'min' => ($numbers = array_values(array_filter($resolvedArgs, 'is_numeric'))) === [] || count($numbers) !== count($resolvedArgs) ? null : (count($numbers) === 1 ? $numbers[0] + 0 : min(...$numbers)),
                'max' => ($numbers = array_values(array_filter($resolvedArgs, 'is_numeric'))) === [] || count($numbers) !== count($resolvedArgs) ? null : (count($numbers) === 1 ? $numbers[0] + 0 : max(...$numbers)),
                'floor' => is_numeric($resolvedArgs[0] ?? null) ? (int) floor((float) $resolvedArgs[0]) : null,
                'ceil' => is_numeric($resolvedArgs[0] ?? null) ? (int) ceil((float) $resolvedArgs[0]) : null,
                // 자바스크립트 Math.round 는 .5 를 늘 위로(음수도 0 쪽으로) 올리고 인자를 하나만 받는다 — PHP round 는
                // 음수 .5 를 0 에서 멀어지게 돌려 -2.5 가 -3 이었다(7.2.3)
                'round' => is_numeric($resolvedArgs[0] ?? null) ? $this->normalizeNumber(floor((float) $resolvedArgs[0] + 0.5)) : null,
                'abs' => is_numeric($resolvedArgs[0] ?? null) ? abs($resolvedArgs[0]) : null,
                'random' => mt_rand() / mt_getrandmax(),
                default => null,
            },
            'Array' => match ($method) {
                'isArray' => is_array($resolvedArgs[0] ?? null),
                'from' => is_array($resolvedArgs[0] ?? null) ? array_values($resolvedArgs[0]) : [],
                default => null,
            },
            'JSON' => match ($method) {
                'stringify' => json_encode($resolvedArgs[0] ?? null, JSON_UNESCAPED_UNICODE),
                'parse' => is_string($resolvedArgs[0] ?? null) ? json_decode($resolvedArgs[0], true) : null,
                default => null,
            },
            // Number.isNaN·isFinite 는 형 변환을 하지 않는다 — 수가 아닌 인자는 늘 거짓(전역 isNaN·isFinite 와 다름, 7.2.3)
            'Number' => match ($method) {
                'isNaN' => is_float($resolvedArgs[0] ?? null) && is_nan($resolvedArgs[0]),
                'isFinite' => is_int($resolvedArgs[0] ?? null) || (is_float($resolvedArgs[0] ?? null) && is_finite($resolvedArgs[0])),
                'parseInt' => $this->jsParseInt($this->jsString($resolvedArgs[0] ?? null), $resolvedArgs[1] ?? null),
                'parseFloat' => $this->jsParseFloat($this->jsString($resolvedArgs[0] ?? null)),
                default => null,
            },
            default => null,
        };
    }

    /**
     * Object.assign() 구현
     *
     * @param  array  $resolvedArgs  해석된 인수 배열
     * @return array 병합된 객체
     */
    private function objectAssign(array $resolvedArgs): array
    {
        $result = [];
        foreach ($resolvedArgs as $arg) {
            if (is_array($arg)) {
                $result = array_merge($result, $arg);
            }
        }

        return $result;
    }

    /**
     * 전역 함수를 평가합니다.
     *
     * @param  string  $function  함수명
     * @param  string  $argsStr  인수 문자열
     * @param  array  $context  데이터 컨텍스트
     * @return mixed 평가 결과
     */
    private function evaluateGlobalFunction(string $function, string $argsStr, array $context): mixed
    {
        $args = $this->splitArgs($argsStr);
        $hasArg = ! empty($args);
        $value = $hasArg ? $this->resolveToValue($args[0], $context) : null;
        // 첫 인자가 null 일 때 「값이 null 로 있음」인지 「없음」인지 — 글자·수 변환에서만 결과가 다르다
        $isNull = $hasArg && $value === null && $this->isNullValued($args[0], $context);
        $missing = $value === null && ! $isNull;

        // 형 변환은 자바스크립트 규칙 한 벌(jsString·jsNumber·isJsTruthy)만 쓴다 — 종전에는 PHP 관례로
        // String(배열)이 예외, String(true)가 '1', Number('12px')가 0, Boolean('0')이 거짓이었다(공개 #168, 7.2.3)
        return match ($function) {
            'Number' => $hasArg ? $this->jsNumber($value, $missing) : 0,
            'String' => $hasArg ? $this->jsString($value, $isNull) : '',
            'Boolean' => $this->isJsTruthy($value),
            'parseInt' => $this->jsParseInt(
                $this->jsString($value, $isNull),
                isset($args[1]) ? $this->resolveToValue($args[1], $context) : null
            ),
            'parseFloat' => $this->jsParseFloat($this->jsString($value, $isNull)),
            'isNaN' => is_nan((float) $this->jsNumber($value, $missing)),
            'isFinite' => is_finite((float) $this->jsNumber($value, $missing)),
            // 자바스크립트 `encodeURIComponent` 는 `!*'()` 를 남기는데 `rawurlencode` 는 인코딩한다 —
            // 같은 식이 봇 화면에서만 다른 주소가 되지 않도록 그 다섯 글자를 되돌린다.
            'encodeURIComponent' => strtr(
                rawurlencode($this->jsString($value, $isNull)),
                ['%21' => '!', '%2A' => '*', '%27' => "'", '%28' => '(', '%29' => ')']
            ),
            // 브라우저 평가기는 이 함수를 노출하지 않는다(호출하면 오류) — 봇 화면은 종전 지원을 유지한다(공용 사례 밖)
            'decodeURIComponent' => rawurldecode($this->jsString($value, $isNull)),
            '$t' => $this->evaluateTranslationFunction($argsStr, $context),
            '$localized' => $this->evaluateLocalizedFunction(
                $value,
                $context,
                isset($args[1]) ? $this->resolveToValue($args[1], $context) : null
            ),
            default => null,
        };
    }

    /**
     * 자바스크립트 `parseInt(글자, 진법)` 과 같은 값을 돌려줍니다.
     *
     * 앞 공백을 떼고 부호와 그 진법의 숫자 앞부분만 읽는다. 진법이 없거나 0 이면 `0x` 접두는 16, 그 밖은 10.
     * 숫자가 하나도 없거나 진법이 2~36 밖이면 NaN.
     *
     * @param  string  $text  글자 (인자를 자바스크립트 글자 변환한 것)
     * @param  mixed  $radix  진법 인자 (없으면 null)
     * @return int|float 수 (NaN 은 float)
     *
     * @since 7.2.3
     */
    private function jsParseInt(string $text, mixed $radix): int|float
    {
        $text = (string) preg_replace('/^[\s\x{00A0}\x{FEFF}]+/u', '', $text);
        $sign = 1;
        if ($text !== '' && ($text[0] === '-' || $text[0] === '+')) {
            $sign = $text[0] === '-' ? -1 : 1;
            $text = substr($text, 1);
        }

        // 진법은 정수로 바꾼다 — 없거나 NaN·무한이면 0(자동)
        $base = 0;
        if ($radix !== null) {
            $radixNumber = $this->jsNumber($radix);
            $base = is_float($radixNumber) && ! is_finite($radixNumber) ? 0 : (int) $radixNumber;
        }
        if ($base === 0) {
            $base = preg_match('/^0[xX]/', $text) === 1 ? 16 : 10;
        }
        if ($base < 2 || $base > 36) {
            return NAN;
        }
        if ($base === 16) {
            $text = (string) preg_replace('/^0[xX]/', '', $text);
        }

        $alphabet = substr('0123456789abcdefghijklmnopqrstuvwxyz', 0, $base);
        $digits = '';
        foreach (str_split(strtolower($text)) as $char) {
            if (! str_contains($alphabet, $char)) {
                break;
            }
            $digits .= $char;
        }
        if ($digits === '') {
            return NAN;
        }

        return $this->normalizeNumber($sign * (float) base_convert($digits, $base, 10));
    }

    /**
     * 자바스크립트 `parseFloat(글자)` 과 같은 값을 돌려줍니다 (앞부분의 10진 실수·지수·`Infinity` 만 읽는다).
     *
     * @param  string  $text  글자 (인자를 자바스크립트 글자 변환한 것)
     * @return int|float 수 (읽을 것이 없으면 NaN)
     *
     * @since 7.2.3
     */
    private function jsParseFloat(string $text): int|float
    {
        $text = (string) preg_replace('/^[\s\x{00A0}\x{FEFF}]+/u', '', $text);

        if (preg_match('/^([+-]?)Infinity/', $text, $m) === 1) {
            return $m[1] === '-' ? -INF : INF;
        }
        if (preg_match('/^[+-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?/', $text, $m) === 1) {
            return $this->normalizeNumber((float) $m[0]);
        }

        return NAN;
    }

    /**
     * $t() 함수 호출을 평가합니다.
     *
     * 프론트엔드의 `$t('key')`·`$t('key', {n: 1})` 구문과 호환됩니다. 두 번째 인수가 객체(객체 리터럴 또는
     * 객체로 평가되는 식)면 그 값을 번역 인자로 치환하고, 객체가 아니면 인자 없는 호출과 같습니다
     * (브라우저 엔진 engine-v1.80.1). 비어 있는 값(null)은 빈 글자입니다.
     *
     * @param  string  $argsStr  인수 문자열 (예: "'shop.product.sold_out'", "'common.row_n', {n: i + 1}")
     * @param  array  $context  데이터 컨텍스트
     * @return string 번역된 문자열
     */
    private function evaluateTranslationFunction(string $argsStr, array $context): string
    {
        $args = $this->splitArgs($argsStr);
        if (empty($args)) {
            return '';
        }

        // 첫 번째 인수: 번역 키 (문자열 리터럴 또는 표현식)
        $keyArg = trim($args[0]);
        if (preg_match('/^[\'"](.+)[\'"]\s*$/', $keyArg, $m)) {
            $key = $m[1];
        } else {
            // 표현식으로 평가하여 키 획득
            $key = $this->evaluateExpression($keyArg, $context);
        }

        if ($key === '') {
            return '';
        }

        $params = [];
        if (isset($args[1])) {
            $paramArg = trim($args[1]);
            if (str_starts_with($paramArg, '{') && str_ends_with($paramArg, '}')) {
                $params = $this->translationParamsFromObjectLiteral($paramArg, $context);
            } else {
                // 객체로 평가되는 식(컨텍스트 변수 등). 자바스크립트 배열(list)·스칼라는 객체가 아니다
                $paramValue = $this->resolveToValue($paramArg, $context);
                if (is_array($paramValue) && ($paramValue === [] || ! array_is_list($paramValue))) {
                    foreach ($paramValue as $name => $value) {
                        $params[(string) $name] = $value === null ? '' : $this->valueToString($value);
                    }
                }
            }
        }

        return $this->translateKey($key, $params);
    }

    /**
     * `$t()` 두 번째 인수의 객체 리터럴을 번역 인자로 풉니다.
     *
     * 값은 식 평가기(evaluateExpression)로 문자열로 푼다 — `{n: i + 1}` 같은 산술·`||`·삼항을 브라우저와 같이
     * 평가하기 위해서다(일반 객체 리터럴 해석 resolveObjectPropertyValue 는 산술을 풀지 않는다). 스프레드·동적 키
     * 항목은 일반 객체 리터럴 해석에 맡긴다.
     *
     * @param  string  $literal  객체 리터럴 문자열 (예: "{n: i + 1, name: row.name}")
     * @param  array  $context  데이터 컨텍스트
     * @return array<string, string> 번역 인자
     */
    private function translationParamsFromObjectLiteral(string $literal, array $context): array
    {
        $params = [];

        foreach ($this->splitArgs(trim(substr($literal, 1, -1))) as $entry) {
            $entry = trim($entry);
            if ($entry === '') {
                continue;
            }

            if (str_starts_with($entry, '...') || str_starts_with($entry, '[')) {
                foreach ($this->parseObjectLiteral('{'.$entry.'}', $context) ?? [] as $name => $value) {
                    $params[(string) $name] = $value === null ? '' : $this->valueToString($value);
                }

                continue;
            }

            $colonPos = $this->findColonInEntry($entry);
            if ($colonPos === false) {
                // shorthand: { name } → name: name
                $params[$entry] = $this->evaluateExpression($entry, $context);

                continue;
            }

            $name = trim(substr($entry, 0, $colonPos));
            if (preg_match('/^[\'"](.+)[\'"]$/', $name, $m)) {
                $name = $m[1];
            }
            $params[$name] = $this->evaluateExpression(trim(substr($entry, $colonPos + 1)), $context);
        }

        return $params;
    }

    /**
     * $localized() 함수 호출을 평가합니다.
     *
     * 다국어 객체 {ko: "한국어", en: "English"} 에서 현재 로케일에 해당하는 값을 반환합니다.
     * fallback 순서: 현재 로케일 → 사이트 기본 언어 → 'en' → 첫 번째 값 (공개 #148 — 화면 `$localized` 와 같은 SSoT)
     *
     * 둘째 인자(대체 번역 키)가 있으면 현재 로케일 값이 없을 때 그 키의 번역을 먼저 쓴다 — 브라우저 `$localized(value,
     * fallbackKey)` 와 같은 순서(현재 로케일 → 대체 키 번역 → 사이트 기본 언어 → en → 첫 값). 종전에는 둘째 인자를
     * 무시했다(7.2.3).
     *
     * @param  mixed  $value  다국어 객체 (배열)
     * @param  array  $context  데이터 컨텍스트
     * @param  mixed  $fallbackKey  대체 번역 키 (없으면 null)
     * @return mixed 현재 로케일의 값
     */
    private function evaluateLocalizedFunction(mixed $value, array $context, mixed $fallbackKey = null): mixed
    {
        $hasFallback = is_string($fallbackKey) && $fallbackKey !== '';

        if ($value === null && ! $hasFallback) {
            return '';
        }
        if (! is_array($value) && $value !== null) {
            return $value;
        }

        $locale = app()->getLocale();
        if (is_array($value) && LocalizedValue::pick([$locale => $value[$locale] ?? null], $locale, false) !== null) {
            return $this->valueToString($value[$locale]);
        }

        if ($hasFallback) {
            $translated = $this->translateKey($fallbackKey, []);
            if ($translated !== '') {
                return $translated;
            }
        }

        return is_array($value) ? (LocalizedValue::pick($value) ?? '') : '';
    }

    /**
     * 인스턴스 메서드를 평가합니다.
     *
     * @param  string  $objectExpr  객체 표현식
     * @param  string  $method  메서드명
     * @param  string  $argsStr  인수 문자열
     * @param  array  $context  데이터 컨텍스트
     * @return mixed 평가 결과 또는 null
     */
    private function evaluateInstanceCall(string $objectExpr, string $method, string $argsStr, array $context): mixed
    {
        $value = $this->resolveToValue($objectExpr, $context);

        if (is_array($value)) {
            return $this->callArrayMethod($value, $method, $argsStr, $context);
        }

        if (is_string($value)) {
            return $this->callStringMethod($value, $method, $argsStr, $context);
        }

        if (is_int($value) || is_float($value)) {
            return $this->callNumberMethod($value, $method, $argsStr, $context);
        }

        // 참거짓은 toString 만 — 'true'·'false'(7.2.3)
        if (is_bool($value)) {
            return $method === 'toString' ? ($value ? 'true' : 'false') : null;
        }

        return null;
    }

    /**
     * 배열 메서드를 호출합니다.
     *
     * @param  array  $value  배열
     * @param  string  $method  메서드명
     * @param  string  $argsStr  인수 문자열
     * @param  array  $context  데이터 컨텍스트
     * @return mixed 결과
     */
    private function callArrayMethod(array $value, string $method, string $argsStr, array $context): mixed
    {
        $args = $this->splitArgs($argsStr);

        // 객체(연관 배열)의 toString 은 '[object Object]' — 배열 메서드로 보내 implode 예외가 나던 자리(7.2.3)
        if ($method === 'toString') {
            return $this->jsString($value);
        }

        return match ($method) {
            // 원소는 자바스크립트 글자 변환(null 은 빈 글자, 객체는 '[object Object]'), 구분자도 글자 변환(없으면 쉼표, 7.2.3)
            'join' => implode(
                isset($args[0]) && ($separator = $this->resolveToValue($args[0], $context)) !== null ? $this->jsString($separator) : ',',
                array_map(fn ($v) => $v === null ? '' : $this->jsString($v), $value)
            ),
            'slice' => $this->arraySlice(
                $value,
                (int) ($this->resolveToValue($args[0] ?? '0', $context) ?? 0),
                isset($args[1]) ? (int) $this->resolveToValue($args[1], $context) : null
            ),
            // 엄격 비교 — ['5'].includes(5) 는 거짓(7.2.3). includes 는 NaN 끼리 같다고 본다(SameValueZero)
            'includes' => $this->arrayIndexOf(array_values($value), $this->resolveToValue($args[0] ?? 'undefined', $context), true) !== -1,
            'indexOf' => $this->arrayIndexOf(array_values($value), $this->resolveToValue($args[0] ?? 'undefined', $context), false),
            'flat' => $this->arrayFlat($value, isset($args[0]) ? (int) $this->resolveToValue($args[0], $context) : 1),
            'reverse' => array_reverse($value),
            'pop' => ! empty($value) ? end($value) : null,
            'shift' => ! empty($value) ? reset($value) : null,
            'concat' => array_merge($value, ...array_map(
                fn ($a) => (array) ($this->resolveToValue($a, $context) ?? []),
                $args
            )),
            'at' => $this->arrayAt($value, (int) ($this->resolveToValue($args[0] ?? '0', $context) ?? 0)),
            'fill' => array_fill(0, count($value), $this->resolveToValue($args[0] ?? 'null', $context)),
            // 콜백 메서드
            'map' => $this->callArrayCallbackMethod($value, 'map', $argsStr, $context),
            'filter' => $this->callArrayCallbackMethod($value, 'filter', $argsStr, $context),
            'find' => $this->callArrayCallbackMethod($value, 'find', $argsStr, $context),
            'findIndex' => $this->callArrayCallbackMethod($value, 'findIndex', $argsStr, $context),
            'some' => $this->callArrayCallbackMethod($value, 'some', $argsStr, $context),
            'every' => $this->callArrayCallbackMethod($value, 'every', $argsStr, $context),
            'flatMap' => $this->callArrayCallbackMethod($value, 'flatMap', $argsStr, $context),
            'reduce' => $this->callArrayCallbackMethod($value, 'reduce', $argsStr, $context),
            'sort' => $this->callArrayCallbackMethod($value, 'sort', $argsStr, $context),
            default => null,
        };
    }

    /**
     * 문자열 메서드를 호출합니다.
     *
     * @param  string  $value  문자열
     * @param  string  $method  메서드명
     * @param  string  $argsStr  인수 문자열
     * @param  array  $context  데이터 컨텍스트
     * @return mixed 결과
     */
    private function callStringMethod(string $value, string $method, string $argsStr, array $context): mixed
    {
        $args = $this->splitArgs($argsStr);
        $resolvedArgs = array_map(fn ($a) => $this->resolveToValue($a, $context), $args);
        // 인자는 자바스크립트 글자 변환으로 읽는다 — PHP (string) 은 배열 인자에서 예외를 냈다(7.2.3).
        // 인자가 아예 없으면 메서드별 기본값($default)을 쓴다.
        $text = fn (int $i, string $default = 'undefined'): string => array_key_exists($i, $resolvedArgs)
            ? $this->jsString($resolvedArgs[$i], $resolvedArgs[$i] === null && $this->isNullValued($args[$i], $context))
            : $default;

        return match ($method) {
            // split() 은 원문 하나짜리 배열, split('') 은 글자 배열(코드포인트 단위), 그 밖은 구분자로 나눔(7.2.3)
            'split' => ! array_key_exists(0, $resolvedArgs) || $resolvedArgs[0] === null
                ? [$value]
                : ($text(0) === '' ? mb_str_split($value) : explode($text(0), $value)),
            'join' => $value,  // 문자열에 join은 자기 자신 반환
            'trim' => trim($value),
            'trimStart', 'trimLeft' => ltrim($value),
            'trimEnd', 'trimRight' => rtrim($value),
            'toLowerCase', 'toLocaleLowerCase' => mb_strtolower($value),
            'toUpperCase', 'toLocaleUpperCase' => mb_strtoupper($value),
            'substring' => $this->stringSubstring($value, $resolvedArgs[0] ?? null, array_key_exists(1, $resolvedArgs) ? $resolvedArgs[1] : null),
            'substr' => mb_substr($value, (int) ($resolvedArgs[0] ?? 0), isset($resolvedArgs[1]) ? (int) $resolvedArgs[1] : null),
            'slice' => $this->stringSlice($value, (int) ($resolvedArgs[0] ?? 0), $resolvedArgs[1] ?? null),
            'includes' => str_contains($value, $text(0)),
            'indexOf' => ($pos = mb_strpos($value, $text(0))) !== false ? $pos : -1,
            'lastIndexOf' => ($pos = mb_strrpos($value, $text(0))) !== false ? $pos : -1,
            'startsWith' => str_starts_with($value, $text(0)),
            'endsWith' => str_ends_with($value, $text(0)),
            'replace' => $this->stringReplace($value, [$text(0), $text(1)]),
            'replaceAll' => str_replace($text(0), $text(1), $value),
            // 음수·무한 횟수는 브라우저처럼 오류다(RangeError) — 그 바인딩만 빈 값이 된다(7.2.3)
            'repeat' => $this->stringRepeat($value, $resolvedArgs[0] ?? 0),
            // 채움 글자가 빈 글자면 원문 그대로, 길이는 글자 단위(7.2.3 — 종전 str_pad 는 빈 채움에서 예외)
            'padStart' => $this->stringPad($value, $resolvedArgs[0] ?? 0, $text(1, ' '), STR_PAD_LEFT),
            'padEnd' => $this->stringPad($value, $resolvedArgs[0] ?? 0, $text(1, ' '), STR_PAD_RIGHT),
            'charAt' => mb_substr($value, (int) ($resolvedArgs[0] ?? 0), 1),
            'charCodeAt' => $this->stringCharCodeAt($value, $resolvedArgs[0] ?? 0),
            'at' => $this->stringAt($value, (int) ($resolvedArgs[0] ?? 0)),
            'concat' => $value.implode('', array_map(fn ($i) => $text($i), array_keys($resolvedArgs))),
            'toString' => $value,
            'match' => null, // 정규식 — SEO에서 불필요
            'search' => null,
            'normalize' => $value, // PHP normalizer 불필요
            'localeCompare' => null,
            'toLocaleString' => $value,
            default => null,
        };
    }

    /**
     * 숫자 메서드를 호출합니다.
     *
     * @param  int|float  $value  숫자
     * @param  string  $method  메서드명
     * @param  string  $argsStr  인수 문자열
     * @param  array  $context  데이터 컨텍스트
     * @return mixed 결과
     */
    private function callNumberMethod(int|float $value, string $method, string $argsStr, array $context): mixed
    {
        $args = $this->splitArgs($argsStr);
        $resolvedArgs = array_map(fn ($a) => $this->resolveToValue($a, $context), $args);

        return match ($method) {
            // 브라우저 기본(소수 0~3자리, 끝의 0 은 뗌, 천 단위 쉼표) — 종전에는 소수가 있으면 2자리 고정이었다(7.2.3)
            'toLocaleString' => $this->numberToLocaleString($value),
            'toFixed' => number_format((float) $value, (int) ($resolvedArgs[0] ?? 0), '.', ''),
            'toString' => isset($resolvedArgs[0]) && is_numeric($resolvedArgs[0])
                ? base_convert((string) (int) $value, 10, (int) $resolvedArgs[0])
                : $this->jsNumberToString($value),
            'valueOf' => $value,
            default => null,
        };
    }

    /**
     * 수를 브라우저 `Number.prototype.toLocaleString()` 기본값과 같은 글자로 바꿉니다.
     *
     * 소수는 최대 3자리(반올림), 끝의 0 은 떼고, 정수부는 천 단위 쉼표 — `1234.5` → `1,234.5`, `1.23456` → `1.235`.
     *
     * @param  int|float  $value  수
     * @return string 글자
     *
     * @since 7.2.3
     */
    private function numberToLocaleString(int|float $value): string
    {
        if (is_float($value) && (is_nan($value) || is_infinite($value))) {
            return is_nan($value) ? 'NaN' : ($value > 0 ? '∞' : '-∞');
        }

        $text = number_format((float) $value, 3, '.', ',');
        if (str_contains($text, '.')) {
            $text = rtrim(rtrim($text, '0'), '.');
        }

        return $text === '-0' ? '0' : $text;
    }

    /**
     * JavaScript String.prototype.slice 구현
     *
     * @param  string  $value  문자열
     * @param  int  $start  시작 인덱스 (음수 가능)
     * @param  mixed  $end  끝 인덱스 (null = 끝까지)
     * @return string 추출된 문자열
     */
    private function stringSlice(string $value, int $start, mixed $end): string
    {
        $len = mb_strlen($value);
        if ($start < 0) {
            $start = max($len + $start, 0);
        }
        if ($end === null) {
            return mb_substr($value, $start);
        }
        $end = (int) $end;
        if ($end < 0) {
            $end = $len + $end;
        }
        $length = $end - $start;

        return $length > 0 ? mb_substr($value, $start, $length) : '';
    }

    /**
     * JavaScript String.prototype.replace 구현 (최초 1회만)
     *
     * @param  string  $value  문자열
     * @param  array  $args  인수 [search, replacement]
     * @return string 치환된 문자열
     */
    private function stringReplace(string $value, array $args): string
    {
        // 인자는 호출부가 자바스크립트 글자 변환을 마친 글자다(7.2.3)
        $search = $args[0] ?? '';
        $replace = $args[1] ?? '';
        $pos = strpos($value, $search);
        if ($pos !== false) {
            return substr_replace($value, $replace, $pos, strlen($search));
        }

        return $value;
    }

    /**
     * JavaScript String.prototype.at 구현 (음수 인덱스 지원)
     *
     * @param  string  $value  문자열
     * @param  int  $index  인덱스
     * @return string 문자
     */
    private function stringAt(string $value, int $index): string
    {
        $len = mb_strlen($value);
        if ($index < 0) {
            $index = $len + $index;
        }
        if ($index < 0 || $index >= $len) {
            return '';
        }

        return mb_substr($value, $index, 1);
    }

    /**
     * JavaScript String.prototype.substring 구현 — 음수·NaN 은 0, 길이를 넘으면 길이, 시작이 끝보다 크면 둘을 바꾼다.
     *
     * @param  string  $value  문자열
     * @param  mixed  $start  시작 인자
     * @param  mixed  $end  끝 인자 (없으면 null = 끝까지)
     * @return string 추출된 문자열
     *
     * @since 7.2.3
     */
    private function stringSubstring(string $value, mixed $start, mixed $end): string
    {
        $len = mb_strlen($value);
        $clamp = function (mixed $index) use ($len): int {
            $number = (float) $this->jsNumber($index);
            if (is_nan($number) || $number < 0) {
                return 0;
            }

            return (int) min($number, $len);
        };

        $from = $clamp($start);
        $to = $end === null ? $len : $clamp($end);
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return mb_substr($value, $from, $to - $from);
    }

    /**
     * JavaScript String.prototype.repeat 구현 — 음수·무한 횟수는 브라우저처럼 오류를 낸다.
     *
     * @param  string  $value  문자열
     * @param  mixed  $count  횟수 인자
     * @return string 되풀이한 문자열
     *
     * @throws \ValueError 횟수가 음수이거나 무한일 때 (브라우저 RangeError 와 같은 자리)
     *
     * @since 7.2.3
     */
    private function stringRepeat(string $value, mixed $count): string
    {
        $number = (float) $this->jsNumber($count);
        if (is_nan($number)) {
            $number = 0;
        }
        if ($number < 0 || is_infinite($number)) {
            throw new \ValueError('Invalid count value: '.$this->jsNumberToString($number));
        }

        return str_repeat($value, (int) $number);
    }

    /**
     * JavaScript String.prototype.padStart / padEnd 구현 — 채움 글자가 빈 글자면 원문 그대로.
     *
     * @param  string  $value  문자열
     * @param  mixed  $length  목표 길이 인자
     * @param  string  $fill  채움 글자
     * @param  int  $side  STR_PAD_LEFT 또는 STR_PAD_RIGHT
     * @return string 채운 문자열
     *
     * @since 7.2.3
     */
    private function stringPad(string $value, mixed $length, string $fill, int $side): string
    {
        $target = (float) $this->jsNumber($length);
        if ($fill === '' || is_nan($target) || $target <= mb_strlen($value)) {
            return $value;
        }

        return mb_str_pad($value, (int) min($target, 1_000_000), $fill, $side);
    }

    /**
     * JavaScript String.prototype.charCodeAt 구현 — UTF-16 단위의 코드, 범위 밖은 NaN.
     *
     * @param  string  $value  문자열
     * @param  mixed  $index  위치 인자
     * @return int|float 코드 (범위 밖이면 NaN)
     *
     * @since 7.2.3
     */
    private function stringCharCodeAt(string $value, mixed $index): int|float
    {
        $position = (float) $this->jsNumber($index);
        $position = is_nan($position) ? 0 : (int) $position;
        $units = (string) mb_convert_encoding($value, 'UTF-16BE', 'UTF-8');
        if ($position < 0 || $position * 2 + 1 >= strlen($units)) {
            return NAN;
        }

        return unpack('n', substr($units, $position * 2, 2))[1];
    }

    /**
     * JavaScript Array.prototype.includes / indexOf 구현 — 엄격 비교.
     *
     * 수는 PHP 의 int·float 이 같은 값이면 같다고 본다(자바스크립트에는 수 형이 하나다). includes 는 NaN 끼리 같다(SameValueZero),
     * indexOf 는 다르다. 종전에는 느슨 비교라 ['5'].includes(5) 가 참이었다.
     *
     * @param  array<int, mixed>  $values  배열 (목록)
     * @param  mixed  $search  찾을 값
     * @param  bool  $sameValueZero  NaN 끼리 같다고 볼지 (includes)
     * @return int 처음 자리 (없으면 -1)
     *
     * @since 7.2.3
     */
    private function arrayIndexOf(array $values, mixed $search, bool $sameValueZero): int
    {
        foreach ($values as $index => $item) {
            $bothNumbers = (is_int($item) || is_float($item)) && (is_int($search) || is_float($search));
            if ($bothNumbers) {
                if ($sameValueZero && is_float($item) && is_nan($item) && is_float($search) && is_nan($search)) {
                    return $index;
                }
                if ((float) $item === (float) $search) {
                    return $index;
                }

                continue;
            }
            if ($item === $search) {
                return $index;
            }
        }

        return -1;
    }

    /**
     * JavaScript Array.prototype.at 구현 (음수 인덱스 지원)
     *
     * @param  array  $value  배열
     * @param  int  $index  인덱스
     * @return mixed 요소
     */
    private function arrayAt(array $value, int $index): mixed
    {
        $values = array_values($value);
        $len = count($values);
        if ($index < 0) {
            $index = $len + $index;
        }

        return ($index >= 0 && $index < $len) ? $values[$index] : null;
    }

    /**
     * JavaScript Array.prototype.slice 구현 (끝 인덱스 기반)
     *
     * @param  array  $value  배열
     * @param  int  $start  시작 인덱스 (음수 가능)
     * @param  int|null  $end  끝 인덱스 (null = 끝까지, 음수 가능)
     * @return array 추출된 배열
     */
    private function arraySlice(array $value, int $start, ?int $end): array
    {
        $values = array_values($value);
        $len = count($values);

        if ($start < 0) {
            $start = max($len + $start, 0);
        }
        if ($end === null) {
            return array_slice($values, $start);
        }
        if ($end < 0) {
            $end = $len + $end;
        }
        $length = $end - $start;

        return $length > 0 ? array_slice($values, $start, $length) : [];
    }

    /**
     * JavaScript Array.prototype.flat 구현
     *
     * @param  array  $value  배열
     * @param  int  $depth  깊이
     * @return array 평탄화된 배열
     */
    private function arrayFlat(array $value, int $depth = 1): array
    {
        $result = [];
        foreach ($value as $item) {
            if (is_array($item) && $depth > 0) {
                $result = array_merge($result, $this->arrayFlat($item, $depth - 1));
            } else {
                $result[] = $item;
            }
        }

        return $result;
    }

    /**
     * 콜백이 필요한 배열 메서드를 호출합니다.
     *
     * 단순 화살표 함수만 지원: item => item.prop, (item, idx) => condition
     *
     * @param  array  $value  배열
     * @param  string  $method  메서드명
     * @param  string  $argsStr  인수 문자열 (콜백 포함)
     * @param  array  $context  데이터 컨텍스트
     * @return mixed 결과
     */
    private function callArrayCallbackMethod(array $value, string $method, string $argsStr, array $context): mixed
    {
        $allArgs = $this->splitArgs($argsStr);
        $callbackStr = $allArgs[0] ?? '';
        $callback = $this->parseSimpleCallback($callbackStr);

        // reduce의 초기값
        $initialValue = isset($allArgs[1]) ? $this->resolveToValue($allArgs[1], $context) : null;

        // filter(Boolean) — JS 관용구: 거짓 값(빈 문자열·null·0·false)을 뺀다 (engine-v1.84.0)
        if ($callback === null && $method === 'filter' && trim($callbackStr) === 'Boolean') {
            return array_values(array_filter($value, fn ($item) => $this->isJsTruthy($item)));
        }

        // 콜백 파싱 실패 시
        if ($callback === null) {
            // sort()는 콜백 없이도 동작
            if ($method === 'sort') {
                sort($value);

                return $value;
            }

            return $method === 'filter' ? $value : null;
        }

        $values = array_values($value);

        return match ($method) {
            'map' => array_values(array_map(
                fn ($item, $idx) => $this->evaluateCallbackBody($callback, $item, $idx, $context),
                $values,
                array_keys($values)
            )),
            'filter' => array_values(array_filter(
                $values,
                fn ($item, $idx) => $this->isJsTruthy($this->evaluateCallbackBody($callback, $item, $idx, $context)),
                ARRAY_FILTER_USE_BOTH
            )),
            'find' => $this->arrayFind($values, $callback, $context),
            'findIndex' => $this->arrayFindIndex($values, $callback, $context),
            'some' => $this->arraySome($values, $callback, $context),
            'every' => $this->arrayEvery($values, $callback, $context),
            'flatMap' => $this->arrayFlat(array_values(array_map(
                fn ($item, $idx) => $this->evaluateCallbackBody($callback, $item, $idx, $context),
                $values,
                array_keys($values)
            ))),
            'reduce' => $this->arrayReduce($values, $callback, $initialValue, $context),
            'sort' => $this->arraySort($values, $callback, $context),
            default => null,
        };
    }

    /**
     * 단순 화살표 함수를 파싱합니다.
     *
     * 지원: item => body, (item) => body, (item, idx) => body, ([a, b]) => body
     *
     * @param  string  $callbackStr  콜백 문자열
     * @return array|null ['params' => [...], 'body' => '...'] 또는 null
     */
    private function parseSimpleCallback(string $callbackStr): ?array
    {
        $callbackStr = trim($callbackStr);

        // (params) => body 또는 param => body
        if (! preg_match('/^(?:\(([^)]*)\)|(\w+))\s*=>\s*(.+)$/s', $callbackStr, $m)) {
            return null;
        }

        $paramsStr = $m[1] !== '' ? $m[1] : $m[2];
        $body = trim($m[3]);

        $params = array_map('trim', explode(',', $paramsStr));

        // 구조 분해 제거: [key, value] → key, value
        $params = array_map(fn ($p) => trim($p, '[] '), $params);

        return ['params' => $params, 'body' => $body];
    }

    /**
     * 콜백 본문을 평가합니다.
     *
     * @param  array  $callback  파싱된 콜백
     * @param  mixed  $item  현재 아이템
     * @param  int  $index  현재 인덱스
     * @param  array  $context  데이터 컨텍스트
     * @return mixed 평가 결과
     */
    private function evaluateCallbackBody(array $callback, mixed $item, int $index, array $context): mixed
    {
        $localContext = $context;

        // 파라미터 바인딩
        $params = $callback['params'];
        if (isset($params[0]) && $params[0] !== '_') {
            $localContext[$params[0]] = $item;
        }
        if (isset($params[1]) && $params[1] !== '_') {
            $localContext[$params[1]] = $index;
        }

        return $this->resolveToValue($callback['body'], $localContext);
    }

    /**
     * Array.prototype.find 구현
     *
     * @param  array  $values  대상 배열
     * @param  array  $callback  콜백 정의 (params·body)
     * @param  array  $context  평가 컨텍스트
     * @return mixed 조건을 처음 만족한 값 (없으면 null)
     */
    private function arrayFind(array $values, array $callback, array $context): mixed
    {
        foreach ($values as $idx => $item) {
            if ($this->isJsTruthy($this->evaluateCallbackBody($callback, $item, $idx, $context))) {
                return $item;
            }
        }

        return null;
    }

    /**
     * Array.prototype.findIndex 구현
     *
     * @param  array  $values  대상 배열
     * @param  array  $callback  콜백 정의 (params·body)
     * @param  array  $context  평가 컨텍스트
     * @return int 조건을 처음 만족한 자리 (없으면 -1)
     */
    private function arrayFindIndex(array $values, array $callback, array $context): int
    {
        foreach ($values as $idx => $item) {
            if ($this->isJsTruthy($this->evaluateCallbackBody($callback, $item, $idx, $context))) {
                return $idx;
            }
        }

        return -1;
    }

    /**
     * Array.prototype.some 구현
     *
     * @param  array  $values  대상 배열
     * @param  array  $callback  콜백 정의 (params·body)
     * @param  array  $context  평가 컨텍스트
     * @return bool 하나라도 만족하면 true
     */
    private function arraySome(array $values, array $callback, array $context): bool
    {
        foreach ($values as $idx => $item) {
            if ($this->isJsTruthy($this->evaluateCallbackBody($callback, $item, $idx, $context))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Array.prototype.every 구현
     *
     * @param  array  $values  대상 배열
     * @param  array  $callback  콜백 정의 (params·body)
     * @param  array  $context  평가 컨텍스트
     * @return bool 모두 만족하면 true
     */
    private function arrayEvery(array $values, array $callback, array $context): bool
    {
        foreach ($values as $idx => $item) {
            if (! $this->isJsTruthy($this->evaluateCallbackBody($callback, $item, $idx, $context))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Array.prototype.reduce 구현
     *
     * @param  array  $values  대상 배열
     * @param  array  $callback  콜백 정의 (params·body)
     * @param  mixed  $initialValue  누적 시작값
     * @param  array  $context  평가 컨텍스트
     * @return mixed 누적 결과
     */
    private function arrayReduce(array $values, array $callback, mixed $initialValue, array $context): mixed
    {
        $accumulator = $initialValue;
        foreach ($values as $idx => $item) {
            $localContext = $context;
            $params = $callback['params'];
            if (isset($params[0])) {
                $localContext[$params[0]] = $accumulator;
            }
            if (isset($params[1])) {
                $localContext[$params[1]] = $item;
            }
            if (isset($params[2])) {
                $localContext[$params[2]] = $idx;
            }
            $accumulator = $this->resolveToValue($callback['body'], $localContext);
        }

        return $accumulator;
    }

    /**
     * Array.prototype.sort (콜백 비교) 구현
     *
     * @param  array  $values  대상 배열
     * @param  array  $callback  콜백 정의 (params·body)
     * @param  array  $context  평가 컨텍스트
     * @return array 정렬된 배열
     */
    private function arraySort(array $values, array $callback, array $context): array
    {
        usort($values, function ($a, $b) use ($callback, $context) {
            $localContext = $context;
            $params = $callback['params'];
            if (isset($params[0])) {
                $localContext[$params[0]] = $a;
            }
            if (isset($params[1])) {
                $localContext[$params[1]] = $b;
            }
            $result = $this->resolveToValue($callback['body'], $localContext);

            return is_numeric($result) ? (int) $result : 0;
        });

        return $values;
    }

    /**
     * 값을 문자열로 변환합니다.
     *
     * @param  mixed  $value  변환할 값
     * @return string 변환된 문자열
     */
    private function valueToString(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }

        // 수는 자바스크립트 표기 — 0.1 + 0.2 는 0.30000000000000004, NaN·Infinity 도 그 글자(7.2.3)
        if (is_int($value) || is_float($value)) {
            return $this->jsNumberToString($value);
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_array($value)) {
            // 다국어 객체 자동 해석: {"ko": "값", "en": "value"} → 현재 로케일 → 사이트 기본 언어 → 영어 (공개 #148)
            $localized = LocalizedValue::pick($value, anyAsLast: false);
            if ($localized !== null) {
                return $localized;
            }

            return json_encode($value, JSON_UNESCAPED_UNICODE) ?: '';
        }

        return '';
    }
}
