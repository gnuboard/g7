<?php

namespace Modules\Sirsoft\Board\Http\Controllers\User;

use App\Http\Controllers\Api\Base\PublicBaseController;
use Modules\Sirsoft\Board\Http\Controllers\Concerns\RelocatesPosts;
use Modules\Sirsoft\Board\Services\PostRelocationService;

/**
 * 게시글 이동·복사 컨트롤러 (사용자 화면의 게시판 관리 권한자)
 *
 * @since 1.3.3
 */
class PostRelocationController extends PublicBaseController
{
    use RelocatesPosts;

    /**
     * @param  PostRelocationService  $relocations  게시글 이동·복사 서비스
     */
    public function __construct(private PostRelocationService $relocations)
    {
        parent::__construct();
    }

    /**
     * {@inheritDoc}
     */
    protected function relocationService(): PostRelocationService
    {
        return $this->relocations;
    }

    /**
     * {@inheritDoc}
     */
    protected function relocationContext(): string
    {
        return PostRelocationService::CONTEXT_USER;
    }
}
