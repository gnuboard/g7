<?php

namespace Modules\Sirsoft\Board\Exceptions;

use App\Exceptions\PermissionEscalationException;

/**
 * 게시판을 그룹에 넣는 일이 권한 상한(S17)에 걸렸을 때의 예외
 *
 * 그룹 화면의 「소속 게시판」 카드는 여러 게시판을 한 번에 넣는다. 어느 게시판에서 막혔는지 화면에 알리려고
 * 코어 상한 예외를 게시판 이름과 함께 감싼다. 코어 예외를 상속하므로 기존 `PermissionEscalationException`
 * 처리(403, 전체 되돌림)를 그대로 따른다.
 */
class BoardGroupAttachDeniedException extends PermissionEscalationException
{
    /**
     * @param  string  $boardName  막힌 게시판 이름 (현재 로케일)
     */
    public function __construct(public readonly string $boardName)
    {
        parent::__construct();
    }
}
