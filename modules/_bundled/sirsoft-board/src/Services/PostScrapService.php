<?php

namespace Modules\Sirsoft\Board\Services;

use App\Contracts\Repositories\UserRepositoryInterface;
use App\Extension\HookManager;
use App\Helpers\PermissionHelper;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Board\Exceptions\PostNotFoundException;
use Modules\Sirsoft\Board\Exceptions\ScrapContentLockedException;
use Modules\Sirsoft\Board\Repositories\Contracts\PostRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\PostScrapRepositoryInterface;
use Modules\Sirsoft\Board\Support\PostContentGate;
use Modules\Sirsoft\Board\Support\ReadHookContext;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * 게시글 스크랩 서비스
 *
 * 스크랩 토글(등록/해제), 마이페이지 개별·선택 삭제, 관리자 전 회원 조회·삭제를 담당한다.
 * 본인 글 스크랩 차단 로직은 두지 않는다 (개인 북마크는 셀프 어뷰징 우려 없음).
 * use_scrap 게이트는 컨트롤러에서 검증한다 (신고의 use_report 와 동일한 관례).
 */
class PostScrapService
{
    /**
     * 관리자 스크랩 삭제의 스코프 기준 권한 식별자
     */
    private const ADMIN_MANAGE_PERMISSION = 'sirsoft-board.scraps.manage';

    /**
     * PostScrapService 생성자
     *
     * @param  PostScrapRepositoryInterface  $repository  스크랩 리포지토리
     * @param  PostRepositoryInterface  $postRepository  게시글 리포지토리
     * @param  UserRepositoryInterface  $userRepository  코어 사용자 리포지토리 (UUID 변환용)
     * @param  BoardService  $boardService  게시판 서비스 (읽기 권한 없는 게시판 판정용)
     */
    public function __construct(
        protected PostScrapRepositoryInterface $repository,
        protected PostRepositoryInterface $postRepository,
        protected UserRepositoryInterface $userRepository,
        protected BoardService $boardService
    ) {}

    /**
     * 스크랩을 토글합니다 (있으면 해제, 없으면 등록).
     *
     * 토글 결과에 따라 board_posts.scrap_count 를 원자적으로 증감하며,
     * 레코드 변경과 카운트 증감을 한 트랜잭션으로 묶는다.
     *
     * @param  int  $userId  회원 ID
     * @param  int  $postId  게시글 ID
     * @param  int  $boardId  게시판 ID (등록 시 기록 + 소속 검증)
     * @return array{added: bool} added=true 면 등록, false 면 해제
     *
     * @throws PostNotFoundException postId 가 boardId 게시판 소속이 아닌 경우 (교차 접근 차단)
     * @throws ScrapContentLockedException 본문을 볼 수 없는 글을 새로 담으려는 경우
     */
    public function toggle(int $userId, int $postId, int $boardId): array
    {
        // 교차 접근 차단 — postId 가 실제로 이 게시판 소속인지 검증한다 (중첩 리소스 스코프).
        $post = $this->postRepository->findByBoardId($boardId, $postId);
        if (! $post) {
            throw new PostNotFoundException($postId);
        }

        // 본문을 볼 수 없는 글(잠긴 비밀글·남의 블라인드 글)은 새로 담을 수 없다. 이미 담은 글의 해제는 막지 않는다(KVE-2026-3719).
        if (! $this->repository->isScraped($userId, $postId)
            && ! app(PostContentGate::class)->canReadBody($post->loadMissing('board'), request(), $post->board?->slug)) {
            throw new ScrapContentLockedException;
        }

        HookManager::doAction('sirsoft-board.scrap.before_toggle', $userId, $postId);

        $result = DB::transaction(function () use ($userId, $postId, $boardId) {
            $toggled = $this->repository->toggle($userId, $postId, $boardId);

            $scrapCount = $toggled['added']
                ? $this->postRepository->incrementScrapCount($postId)
                : $this->postRepository->decrementScrapCount($postId);

            return ['added' => $toggled['added'], 'scrap_count' => $scrapCount];
        });

        HookManager::doAction('sirsoft-board.scrap.after_toggle', $userId, $postId, $result['added']);

        return ['added' => $result['added'], 'scrap_count' => $result['scrap_count']];
    }

    /**
     * 마이페이지에서 스크랩 레코드를 개별 삭제합니다 (본인 소유만).
     *
     * 스크랩 레코드 ID 로 직접 삭제하며, 원글이 남아 있으면 scrap_count 도 함께 감소시킨다.
     * 원글이 이미 삭제됐으면 감소 대상이 없으므로 레코드만 제거한다.
     *
     * @param  int  $id  스크랩 레코드 ID
     * @param  int  $userId  회원 ID (소유권 확인)
     * @return bool 삭제 성공 여부 (본인 소유가 아니면 false)
     */
    public function remove(int $id, int $userId): bool
    {
        return DB::transaction(function () use ($id, $userId) {
            $scrap = $this->repository->deleteByIdAndUser($id, $userId);

            if (! $scrap) {
                return false;
            }

            $this->postRepository->decrementScrapCount($scrap->post_id);

            HookManager::doAction('sirsoft-board.scrap.after_toggle', $userId, $scrap->post_id, false);

            return true;
        });
    }

    /**
     * 마이페이지에서 선택한 스크랩을 일괄 해제합니다 (본인 소유만).
     *
     * 남의 ID·없는 ID 는 저장소의 소유권 필터에서 조용히 빠지며, 반환 건수로만 드러난다.
     * 훅은 트랜잭션 커밋 뒤에 행마다 발화한다 — 롤백된 삭제로 활동 로그가 남는 것을 막는다.
     *
     * @param  array<int, int>  $ids  스크랩 레코드 ID 목록
     * @param  int  $userId  회원 ID (소유권 확인)
     * @return int 실제로 삭제된 건수
     */
    public function removeMany(array $ids, int $userId): int
    {
        $deleted = DB::transaction(function () use ($ids, $userId) {
            $scraps = $this->repository->deleteManyByIdsAndUser($ids, $userId);

            foreach ($scraps as $scrap) {
                $this->postRepository->decrementScrapCount($scrap->post_id);
            }

            return $scraps;
        });

        foreach ($deleted as $scrap) {
            // 새 훅을 만들지 않는다 — 기존 after_toggle(userId, postId, false) 를 행마다 발화해
            // 게시판 활동 로그 리스너의 스크랩 해제 핸들러가 scrap.unscrap 로그를 그대로 남긴다.
            HookManager::doAction('sirsoft-board.scrap.after_toggle', $userId, $scrap->post_id, false);
        }

        return $deleted->count();
    }

    /**
     * 회원의 스크랩 목록을 최근 스크랩순으로 조회합니다.
     *
     * 담은 뒤 목록 보기 권한을 잃은 게시판의 스크랩은 뺀다(1.3.4 — 행은 목록 판정) — 「내가 댓글 단 글」과 같은 판정
     * ({@see BoardService::getUnlistableActiveBoardIds()})을 쓴다.
     * 개수 배지는 이 응답의 `pagination.total` 을 그대로 읽으므로 목록과 숫자가 함께 맞는다.
     *
     * @param  int  $userId  회원 ID
     * @param  int  $perPage  페이지당 개수
     * @param  string|null  $search  검색어
     * @param  string  $searchField  검색 대상 (title_content|title|content)
     * @return LengthAwarePaginator 페이지네이션된 스크랩 목록
     */
    public function paginateByUser(
        int $userId,
        int $perPage = 20,
        ?string $search = null,
        string $searchField = PostScrapRepositoryInterface::SEARCH_FIELD_DEFAULT
    ): LengthAwarePaginator {
        $excludedBoardIds = $this->boardService->getUnlistableActiveBoardIds();

        $bodyScope = $search !== null && trim($search) !== '' ? $this->boardService->myListBodySearchScope() : null;

        $hookContext = ReadHookContext::make([
            'subject_user_id' => $userId,
            'search' => $search,
            'search_field' => $searchField,
            'excluded_board_ids' => $excludedBoardIds,
        ]);

        HookManager::doAction('sirsoft-board.scrap.before_user_list', $hookContext);

        $scraps = $this->repository->paginateByUser($userId, $perPage, $search, $searchField, $excludedBoardIds, $bodyScope);

        $scraps = HookManager::applyFilters('sirsoft-board.scrap.filter_user_list_result', $scraps, $hookContext);

        HookManager::doAction('sirsoft-board.scrap.after_user_list', $scraps, $hookContext);

        return $scraps;
    }

    /**
     * 관리자용 전 회원 스크랩 목록을 조회합니다.
     *
     * @param  array<string, mixed>  $filters  필터 (search_field, search, board_id, user_id, 기간, 정렬)
     * @param  int  $perPage  페이지당 개수
     * @return Paginator 페이지네이션된 스크랩 목록
     */
    public function paginateForAdmin(array $filters, int $perPage = 20): Paginator
    {
        $bodyScope = trim((string) ($filters['search'] ?? '')) !== '' ? $this->boardService->adminListBodySearchScope() : null;

        return $this->repository->paginateForAdmin($filters, $perPage, $bodyScope);
    }

    /**
     * 관리자가 스크랩 한 건을 삭제합니다 (소유자 무관).
     *
     * after_toggle 훅의 $userId 는 로그인 관리자가 아니라 **스크랩 소유자**다 —
     * 활동 로그가 "누구의 스크랩이 해제됐는가" 를 가리켜야 회원 활동 이력이 일관된다
     * (관리자 행위 자체는 관리자 활동 로그가 별도로 남긴다).
     *
     * @param  int  $id  스크랩 레코드 ID
     * @return bool 삭제 성공 여부 (없으면 false)
     */
    public function removeByAdmin(int $id): bool
    {
        // 스크랩 관리 권한의 스코프(본인만·소유역할)를 다시 본다 — 라우트가 {id} 라 미들웨어가 보지 않는다
        $target = $this->repository->findById($id);
        if ($target !== null && ! PermissionHelper::checkScopeAccess($target, self::ADMIN_MANAGE_PERMISSION)) {
            throw new AccessDeniedHttpException(__('auth.scope_denied'));
        }

        $scrap = DB::transaction(function () use ($id) {
            $scrap = $this->repository->deleteById($id);

            if (! $scrap) {
                return null;
            }

            $this->postRepository->decrementScrapCount($scrap->post_id);

            return $scrap;
        });

        if (! $scrap) {
            return false;
        }

        HookManager::doAction('sirsoft-board.scrap.after_toggle', (int) $scrap->user_id, $scrap->post_id, false);

        return true;
    }

    /**
     * 관리자가 선택한 스크랩을 일괄 삭제합니다 (소유자 무관).
     *
     * @param  array<int, int>  $ids  스크랩 레코드 ID 목록
     * @return int 실제로 삭제된 건수
     */
    public function removeManyByAdmin(array $ids): int
    {
        // 범위 밖 스크랩이 하나라도 섞이면 아무것도 지우지 않고 전량 거부한다
        $targets = $this->repository->findManyByIds($ids);
        if (count(PermissionHelper::filterByScope($targets, self::ADMIN_MANAGE_PERMISSION)) !== $targets->count()) {
            throw new AccessDeniedHttpException(__('auth.scope_denied'));
        }

        $deleted = DB::transaction(function () use ($ids) {
            $scraps = $this->repository->deleteManyByIds($ids);

            foreach ($scraps as $scrap) {
                $this->postRepository->decrementScrapCount($scrap->post_id);
            }

            return $scraps;
        });

        foreach ($deleted as $scrap) {
            HookManager::doAction('sirsoft-board.scrap.after_toggle', (int) $scrap->user_id, $scrap->post_id, false);
        }

        return $deleted->count();
    }

    /**
     * 삭제되는 회원의 스크랩을 모두 지우고, 영향받은 게시글의 scrap_count 를 남은 행 기준으로 다시 계산합니다.
     *
     * 회원 행이 지워지기 전에 코어 회원 삭제 트랜잭션 안에서 불린다 — DB CASCADE 에 기대지 않고 명시적으로 지운다.
     *
     * 스크랩 해제 훅(`sirsoft-board.scrap.after_toggle` false)은 발화하지 않는다 — 회원 본인의 해제 행위가 아니라서
     * 활동 로그에 사라질 회원 이름으로 「스크랩 해제」 기록이 쌓이게 된다. 정리 결과는 운영 로그에 한 줄로 남긴다.
     *
     * @param  int  $userId  삭제되는 회원 ID
     * @return int 지운 스크랩 건수
     */
    public function purgeForUser(int $userId): int
    {
        return DB::transaction(function () use ($userId) {
            $scraps = $this->repository->deleteByUser($userId);

            if ($scraps->isEmpty()) {
                return 0;
            }

            $postIds = $scraps->pluck('post_id')->map(fn ($id) => (int) $id)->unique()->values();

            // 글마다 COUNT·UPDATE 를 내지 않고 묶음 집계로 한꺼번에 맞춘다
            $this->postRepository->recalculateScrapCounts($postIds->all());

            Log::info('회원 삭제: 게시판 스크랩 정리', [
                'user_id' => $userId,
                'deleted' => $scraps->count(),
                'recalculated_posts' => $postIds->count(),
            ]);

            return $scraps->count();
        });
    }

    /**
     * 회원 UUID 를 스크랩 목록 필터용 회원 ID 로 해석합니다.
     *
     * 없는 UUID 는 -1 을 돌린다 — 필터를 무시하고 null 을 돌리면 "이 회원의 스크랩" 을
     * 요청한 화면에 전 회원 스크랩이 뜬다. 빈 결과가 올바른 답이다.
     *
     * @param  string  $uuid  회원 UUID
     * @return int 회원 ID (없으면 -1)
     */
    public function resolveMemberFilterId(string $uuid): int
    {
        return (int) ($this->userRepository->findByUuid($uuid)?->id ?? -1);
    }

    /**
     * 회원의 스크랩 요약(건수·최근 스크랩 시각)을 조회합니다.
     *
     * @param  int  $userId  회원 ID
     * @return array{count: int, latest_scrapped_at: Carbon|null} 요약
     */
    public function summaryForUser(int $userId): array
    {
        return $this->repository->summaryByUser($userId);
    }

    /**
     * 회원이 특정 게시글을 스크랩했는지 확인합니다.
     *
     * @param  int  $userId  회원 ID
     * @param  int  $postId  게시글 ID
     * @return bool 스크랩 여부
     */
    public function isScraped(int $userId, int $postId): bool
    {
        return $this->repository->isScraped($userId, $postId);
    }
}
