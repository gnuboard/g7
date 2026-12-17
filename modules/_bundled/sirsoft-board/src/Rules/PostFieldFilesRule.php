<?php

namespace Modules\Sirsoft\Board\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * 글 추가 항목의 파일 수를 검사합니다.
 *
 * 파일은 요청 본문이 아니라 먼저 올린 임시 첨부로 온다. 그래서 값이 없어도 검사가 돌아야 한다(implicit).
 */
class PostFieldFilesRule implements ValidationRule
{
    /**
     * 값이 없어도 실행한다
     */
    public bool $implicit = true;

    /**
     * @param  int  $count  저장하면 항목이 갖게 될 파일 수
     * @param  int  $max  항목의 최대 개수
     * @param  bool  $required  필수 항목인지 여부
     */
    public function __construct(
        private readonly int $count,
        private readonly int $max,
        private readonly bool $required,
    ) {}

    /**
     * 파일 수를 검사합니다.
     *
     * @param  string  $attribute  요청 속성 경로
     * @param  mixed  $value  요청 값 (쓰지 않는다)
     * @param  Closure  $fail  실패 알림
     * @return void 반환값 없음
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->required && $this->count === 0) {
            $fail('validation.required')->translate();
        } elseif ($this->count > $this->max) {
            $fail(trans_choice('sirsoft-board::validation.post_fields.max_files', $this->max, ['max' => $this->max]));
        }
    }
}
