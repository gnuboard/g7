<?php

namespace Modules\Sirsoft\Board\Exceptions;

use Exception;

/**
 * 댓글 수 잠금에 걸린 글의 수정·삭제 차단 예외
 *
 * 게시판 설정 `comment_lock_modify_count`·`comment_lock_delete_count` 가 0 보다 크고,
 * 글에 달린 살아 있는 댓글 수가 그 값에 이르렀을 때 글쓴이가 글을 고치거나 지우려 하면 발생합니다.
 *
 * 수정 임계값은 글 수정뿐 아니라 **기존 글에 첨부를 더하는 업로드와 본문 이미지 추가**에도 걸립니다 —
 * 그 세 경로가 모두 `PostModifyGate` 한 자리를 지나기 때문입니다.
 *
 * 관리 권한자(admin.manage·사용자 manager)는 이 잠금을 받지 않습니다.
 * 호출자는 이 예외를 422 로 바꿉니다 — 권한이 없는 것이 아니라 대상 글의 상태 때문이라
 * 403(권한 없음)과 구분합니다.
 */
class PostCommentLockedException extends Exception
{
    /**
     * 댓글 수 잠금 차단 예외 생성자
     *
     * @param  int  $count  글에 달린 살아 있는 댓글 수
     * @param  int  $threshold  게시판 설정 임계값
     * @param  string  $action  막힌 동작 (modify|delete|attach)
     */
    public function __construct(
        private int $count,
        private int $threshold,
        private string $action = 'modify',
    ) {
        // 영어 문구는 `단수|복수` 라 수로 갈래를 골라야 한다 — `__()` 로 두면 두 문장이 이어져 나온다
        // (응답 쪽 `ResponseHelper::error` 도 같은 `trans_count` 를 쓴다).
        parent::__construct(trans_count($this->getMessageKey(), $this->getMessageParams()));
    }

    /**
     * 다국어 메시지 키를 반환합니다.
     *
     * 첨부·본문 미디어 추가는 수정 임계값을 쓰므로 수정과 같은 문구를 씁니다 —
     * 화면이 잠금 안내를 한 문구로 그릴 수 있게 합니다.
     *
     * @return string 다국어 메시지 키
     */
    public function getMessageKey(): string
    {
        return $this->action === 'delete'
            ? 'sirsoft-board::messages.posts.comment_lock_delete_denied'
            : 'sirsoft-board::messages.posts.comment_lock_modify_denied';
    }

    /**
     * 메시지 치환 파라미터를 반환합니다.
     *
     * @return array<string, mixed> 치환 파라미터
     */
    public function getMessageParams(): array
    {
        return [
            'count' => $this->count,
            'threshold' => $this->threshold,
        ];
    }

    /**
     * 막힌 동작을 반환합니다.
     *
     * @return string modify|delete|attach
     */
    public function getAction(): string
    {
        return $this->action;
    }
}
