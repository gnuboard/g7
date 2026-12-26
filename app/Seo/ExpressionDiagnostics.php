<?php

namespace App\Seo;

use Illuminate\Support\Facades\Log;

/**
 * 봇 화면에서 계산하지 못한 식의 진단을 모읍니다 — 식 하나의 오류를 그 값에만 가두는 경계(공개 #168)의 기록부.
 *
 * 평가기(`ExpressionEvaluator`)의 공개 진입점이 식 하나를 계산하다 오류가 나면 그 값만 비우고 여기에 한 건을 남긴다.
 * 렌더러·메타 해석기·데이터소스 해석기는 식을 계산하는 동안 자리 이름표(`withSource()` — 예: `computed.total`,
 * `structured_data.name`)를 걸어, 편집기 봇 미리보기가 「어느 항목의 어느 식」인지 보여 줄 수 있게 한다.
 *
 * 평가기를 모의 객체로 바꾸는 시험이 많아 이 상태를 평가기 밖에 둔다 — 자리 이름표 거는 쪽은 평가기 모의와 무관하게 동작한다.
 * 컨테이너에 요청·작업 단위(scoped)로 등록된다(큐 워커에서 앞 작업의 기록이 남지 않는다).
 *
 * @since 7.2.3
 */
final class ExpressionDiagnostics
{
    /**
     * 쌓인 진단 — 한 건은 `{source, expression, message, exception_class}`
     *
     * @var array<int, array{source: ?string, expression: string, message: string, exception_class: string}>
     */
    private array $entries = [];

    /**
     * 이미 쌓은 진단의 열쇠 (`source` + 식) — 같은 자리·식은 한 번만 남긴다.
     *
     * @var array<string, true>
     */
    private array $keys = [];

    /**
     * 지금 계산 중인 식의 자리 이름표 (없으면 null)
     */
    private ?string $source = null;

    /**
     * 지금 그리는 레이아웃 이름 — 서버 로그에 함께 남긴다.
     */
    private ?string $layout = null;

    /**
     * 컨테이너의 현재 수집기를 돌려줍니다.
     *
     * @return self 수집기
     */
    public static function instance(): self
    {
        return app(self::class);
    }

    /**
     * 로그에 함께 남길 레이아웃 이름을 겁니다.
     *
     * @param  string|null  $name  레이아웃 이름 (없으면 null)
     * @return void 없음
     */
    public function setLayout(?string $name): void
    {
        $this->layout = $name;
    }

    /**
     * 계산 동안 자리 이름표를 걸고, 끝나면 이전 이름표로 되돌립니다 (중첩 가능).
     *
     * @param  string  $source  자리 이름표
     * @param  callable  $fn  계산
     * @return mixed 계산 결과
     */
    public function withSource(string $source, callable $fn): mixed
    {
        $previous = $this->source;
        $this->source = $source;

        try {
            return $fn();
        } finally {
            $this->source = $previous;
        }
    }

    /**
     * 계산하지 못한 식 한 건을 남기고 서버 로그(`warning`)에 씁니다 — 같은 자리·식은 한 번만.
     *
     * @param  string  $expression  식 원문
     * @param  \Throwable  $e  계산 중 난 오류
     * @return void 없음
     */
    public function record(string $expression, \Throwable $e): void
    {
        $key = ($this->source ?? '').'|'.$expression;
        if (isset($this->keys[$key])) {
            return;
        }
        $this->keys[$key] = true;

        $this->entries[] = [
            'source' => $this->source,
            'expression' => $expression,
            'message' => $e->getMessage(),
            'exception_class' => $e::class,
        ];

        Log::warning('[SEO] Expression evaluation failed', [
            'layout' => $this->layout,
            'source' => $this->source,
            'expression' => $expression,
            'error' => $e->getMessage(),
            'exception_class' => $e::class,
        ]);
    }

    /**
     * 쌓인 진단을 돌려주고 비웁니다.
     *
     * @return array<int, array{source: ?string, expression: string, message: string, exception_class: string}> 진단 목록
     */
    public function pull(): array
    {
        $entries = $this->entries;
        $this->entries = [];
        $this->keys = [];

        return $entries;
    }
}
