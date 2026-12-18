<?php

namespace Modules\Sirsoft\Board\Exceptions;

use Exception;

/**
 * 이동·복사 중 첨부 파일을 옮기거나 복사하지 못했을 때의 예외
 *
 * 이 예외가 나면 그 글 묶음의 변경만 되돌아가고 그 글은 「처리 중 오류」로 건너뛴다.
 * 문구는 화면에 나가지 않고 로그에만 남으므로 추적할 식별자만 담는다.
 *
 * @since 1.3.3
 */
class PostRelocationFileException extends Exception
{
    /**
     * 첨부 파일 처리 실패 예외를 만듭니다.
     *
     * @param  int  $attachmentId  첨부 번호
     * @param  string  $step  실패한 단계 (move | copy)
     */
    public function __construct(public readonly int $attachmentId, public readonly string $step)
    {
        parent::__construct("post_relocation_file_failed: {$step} attachment {$attachmentId}");
    }
}
