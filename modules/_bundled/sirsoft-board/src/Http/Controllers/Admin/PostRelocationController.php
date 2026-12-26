<?php

namespace Modules\Sirsoft\Board\Http\Controllers\Admin;

use App\Http\Controllers\Api\Base\AdminBaseController;
use Modules\Sirsoft\Board\Http\Controllers\Concerns\RelocatesPosts;
use Modules\Sirsoft\Board\Services\PostRelocationService;

/**
 * 게시글 이동·복사 컨트롤러 (관리자)
 *
 * @since 1.3.3
 */
class PostRelocationController extends AdminBaseController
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
        return PostRelocationService::CONTEXT_ADMIN;
    }
}
