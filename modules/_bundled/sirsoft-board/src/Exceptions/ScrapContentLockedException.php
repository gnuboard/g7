<?php

namespace Modules\Sirsoft\Board\Exceptions;

use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * 본문을 볼 수 없는 글을 스크랩하려 할 때 발생하는 예외
 */
class ScrapContentLockedException extends AccessDeniedHttpException
{
    /**
     * ScrapContentLockedException 생성자
     */
    public function __construct()
    {
        parent::__construct(__('sirsoft-board::messages.scrap.content_locked'));
    }
}
