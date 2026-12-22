<?php

namespace Modules\Sirsoft\Board\Exceptions;

use RuntimeException;

/**
 * 글 포함 복사로 채워지는 중인 복사본 게시판을 수정·삭제하거나 다시 복사하려 할 때의 예외
 *
 * 복사본은 복사가 끝날 때까지 비활성이고(S17), 끝나면 만들기 폼에서 고른 활성 상태로 바뀐다(D8). 그 사이에 수정
 * 화면이나 카드 토글로 「사용」을 켜면 반쯤 복사된 게시판이 공개되므로, 진행 중인 작업이 있는 동안 수정을 막는다.
 * 삭제하면 작업자가 그 사이 만든 글·파일이 주인 없이 남고, 원본으로 고르면 반쪽 글이 또 복사되므로 함께 막는다.
 */
class BoardCopyInProgressException extends RuntimeException
{
    /** 막은 동작 — 수정(설정·양식·일괄 적용 포함) */
    public const ACTION_UPDATE = 'update';

    /** 막은 동작 — 삭제 */
    public const ACTION_DELETE = 'delete';

    /** 막은 동작 — 이 게시판을 원본으로 복사 */
    public const ACTION_COPY = 'copy';

    /** 막은 동작 — 소속 그룹 바꾸기(그룹 화면 저장·그룹 삭제). 여러 게시판을 한 번에 다루므로 문구에 게시판 이름을 싣는다 */
    public const ACTION_GROUP = 'group';

    /** 막은 동작별 응답 메시지 키 (확장 접두 포함 완전 키) */
    private const MESSAGE_KEYS = [
        self::ACTION_UPDATE => 'sirsoft-board::messages.boards.copy_in_progress',
        self::ACTION_DELETE => 'sirsoft-board::messages.boards.copy_in_progress_delete',
        self::ACTION_COPY => 'sirsoft-board::messages.boards.copy_in_progress_copy',
        self::ACTION_GROUP => 'sirsoft-board::messages.board_group.board_copy_in_progress',
    ];

    /**
     * 현재 로케일의 「복사 중이라 할 수 없다」 문구로 예외를 만든다.
     *
     * @param  string  $action  막은 동작 (ACTION_*)
     * @param  string|null  $boardName  문구에 실을 게시판 이름 (ACTION_GROUP)
     */
    public function __construct(public readonly string $action = self::ACTION_UPDATE, public readonly ?string $boardName = null)
    {
        parent::__construct(__($this->getMessageKey(), $this->getMessageParams()));
    }

    /**
     * 응답에 넘길 다국어 키를 돌려준다.
     *
     * @return string 확장 접두를 포함한 완전한 메시지 키
     */
    public function getMessageKey(): string
    {
        return self::MESSAGE_KEYS[$this->action] ?? self::MESSAGE_KEYS[self::ACTION_UPDATE];
    }

    /**
     * 응답 문구의 치환 값을 돌려준다.
     *
     * @return array<string, string> 치환 값 (게시판 이름이 없으면 빈 배열)
     */
    public function getMessageParams(): array
    {
        return $this->boardName !== null ? ['board' => $this->boardName] : [];
    }
}
