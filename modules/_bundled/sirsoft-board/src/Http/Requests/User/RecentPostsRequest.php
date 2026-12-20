<?php

namespace Modules\Sirsoft\Board\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ProvidesFallbackRuleMessages;

/**
 * 전체 게시판 통합 최근 게시글 조회 요청을 검증합니다.
 */
class RecentPostsRequest extends FormRequest
{
    use ProvidesFallbackRuleMessages;

    /** 조회 상한 — 인기글 API 와 같은 값. 묶음 응답은 게시판마다 이 수까지 뽑는다 */
    public const MAX_LIMIT = 50;

    /** 기본 조회 개수 */
    public const DEFAULT_LIMIT = 5;

    /** 한 번에 지정할 수 있는 게시판 수 상한 */
    public const MAX_BOARDS = 20;

    /**
     * 요청 권한 — 공개 엔드포인트이므로 true 고정.
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 쿼리 문자열로 들어온 `boards`·`group` 을 검증이 받는 모양으로 맞춥니다.
     *
     * 레이아웃 데이터소스는 조회 조건을 쿼리 문자열에 문자열로 싣는다 —
     * `boards=free,notice`(배열 표기 `boards[]=free` 와 같게 받는다)와
     * `group=true`(Laravel 의 `boolean` 규칙은 `"true"`·`"false"` 문자열을 받지 않는다).
     *
     * @return void 반환값 없음
     */
    protected function prepareForValidation(): void
    {
        $boards = $this->input('boards');

        if (is_string($boards)) {
            $this->merge([
                'boards' => array_values(array_filter(
                    array_map('trim', explode(',', $boards)),
                    fn (string $slug) => $slug !== ''
                )),
            ]);
        }

        $group = $this->input('group');

        if (is_string($group)) {
            $normalized = filter_var($group, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            // 해석할 수 없는 값은 그대로 두어 검증이 422 로 알린다.
            if ($normalized !== null) {
                $this->merge(['group' => $normalized]);
            }
        }
    }

    /**
     * 검증 규칙을 반환합니다.
     *
     * @return array<string, array<int, mixed>> 검증 규칙
     */
    public function rules(): array
    {
        // 상한은 규칙이 아니라 접근자에서 클램프한다 — 이 엔드포인트는 공개 API 이고, 상한
        // 초과 요청을 거부하지 않고 상한까지만 돌려주는 것이 기존 계약이다.
        //
        // 반면 `boards` 의 개수 상한은 거부한다(422) — 게시판 20개 × limit 50 이면 쿼리 비용이
        // 커지므로, 조용히 잘라 다른 결과를 주는 것보다 잘못 쓴 호출을 알리는 쪽이 낫다.
        // slug 의 존재 여부는 검증하지 않는다 — 게시판이 지워진 뒤에도 위젯이 오류 화면이
        // 되지 않게, 없는 slug 는 서비스가 조용히 무시한다.
        return [
            'limit' => ['nullable', 'integer', 'min:1'],
            'boards' => ['nullable', 'array', 'max:'.self::MAX_BOARDS],
            'boards.*' => ['string', 'max:255', 'distinct'],
            'group' => ['nullable', 'boolean'],
            // 그룹 메인(1.3.4, S11) — 그룹 slug 를 주면 서버가 그 그룹에서 읽을 수 있는 게시판으로 푼다. boards 와 함께 오면 422
            'board_group' => ['nullable', 'string', 'max:50', 'prohibits:boards'],
        ];
    }

    /**
     * 그룹 메인 최근글의 그룹 slug 를 반환합니다.
     *
     * @return string|null 그룹 slug (지정하지 않았으면 null)
     */
    public function boardGroup(): ?string
    {
        $slug = $this->validated('board_group');

        return is_string($slug) && $slug !== '' ? $slug : null;
    }

    /**
     * 검증 문구의 항목 이름을 돌려줍니다.
     *
     * 게시판 요청 공용 칸 이름(`validation.fallback_attributes`)에서 꺼낸다 — 같은 뜻의 칸이
     * 요청마다 다른 이름으로 불리지 않게 한 곳에 모아 둔 값이다. 배열 항목(`boards.*`)은 부모
     * 칸 이름을 그대로 쓴다.
     *
     * @return array<string, string> 항목 이름 맵
     */
    public function attributes(): array
    {
        $common = __('sirsoft-board::validation.fallback_attributes');

        if (! is_array($common)) {
            return [];
        }

        return [
            'limit' => (string) ($common['limit'] ?? 'limit'),
            'boards' => (string) ($common['boards'] ?? 'boards'),
            'boards.*' => (string) ($common['boards'] ?? 'boards'),
            'group' => (string) ($common['group'] ?? 'group'),
            'board_group' => (string) ($common['board_group'] ?? 'board_group'),
        ];
    }

    /**
     * 조회할 게시글 개수를 반환합니다.
     *
     * @return int 조회 개수 (상한 초과 요청은 상한으로 클램프)
     */
    public function limit(): int
    {
        // `?limit=`(빈 값)은 코어 미들웨어가 null 로 바꿔 넣는다 — 그러면 키가 존재하므로
        // `validated($key, $default)` 의 기본값이 쓰이지 않고 null 이 돌아와 `(int) null = 0`,
        // 즉 빈 목록이 된다. 빈 값은 「지정하지 않음」과 같게 기본 개수로 읽는다.
        return min((int) ($this->validated('limit') ?? self::DEFAULT_LIMIT), self::MAX_LIMIT);
    }

    /**
     * 조회 대상 게시판 slug 목록을 반환합니다.
     *
     * @return array<int, string>|null 지정한 slug 목록 (지정이 없으면 null = 활성 게시판 전체)
     */
    public function boardSlugs(): ?array
    {
        $boards = $this->validated('boards');

        if (! is_array($boards) || $boards === []) {
            return null;
        }

        return array_values(array_map('strval', $boards));
    }

    /**
     * 게시판별 묶음 응답을 요청했는지 반환합니다.
     *
     * @return bool 묶음 응답 여부
     */
    public function grouped(): bool
    {
        return $this->boolean('group');
    }
}
