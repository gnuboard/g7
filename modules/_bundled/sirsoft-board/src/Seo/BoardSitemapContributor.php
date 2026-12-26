<?php

namespace Modules\Sirsoft\Board\Seo;

use App\Enums\SitemapChangeFreq;
use App\Seo\AbstractSitemapContributor;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\PostRepositoryInterface;
use Modules\Sirsoft\Board\Services\BoardGroupService;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Support\BoardScreenUrl;
use Modules\Sirsoft\Board\Support\BoardSitemapVisibility;
use Modules\Sirsoft\Board\Support\PostQueryExtensions;

/**
 * Board 모듈 Sitemap 기여자
 *
 * 게시판 및 게시글 URL을 sitemap에 제공합니다.
 * 데이터 접근은 Repository 인터페이스에 위임하며, URL 은 배열로 모으지 않고
 * 한 건씩 지연 yield 하여 대용량 게시글(수백만 건)에서도 메모리를 유계로 유지합니다.
 */
class BoardSitemapContributor extends AbstractSitemapContributor
{
    /**
     * BoardSitemapContributor 생성자
     *
     * @param  BoardRepositoryInterface  $boardRepository  게시판 Repository
     * @param  PostRepositoryInterface  $postRepository  게시글 Repository
     * @param  BoardService  $boardService  비회원 열람 가능 게시판 집합 판정
     * @param  BoardGroupService  $boardGroupService  사이트맵에 실을 그룹(사용 중·제한 없음) 판정
     */
    public function __construct(
        private readonly BoardRepositoryInterface $boardRepository,
        private readonly PostRepositoryInterface $postRepository,
        private readonly BoardService $boardService,
        private readonly BoardGroupService $boardGroupService,
    ) {}

    /**
     * 확장 식별자를 반환합니다.
     *
     * @return string 확장 식별자
     */
    public function getIdentifier(): string
    {
        return 'sirsoft-board';
    }

    /**
     * Sitemap URL 항목을 한 건씩 지연 순회합니다.
     *
     * 게시판 목록, 게시판별 페이지, 각 게시판의 게시글 URL을 순서대로 yield 합니다.
     * 기여자당 안전 상한(seo.sitemap_max_urls_per_contributor)을 초과하면 잘라내고
     * 경고를 남깁니다. 상한은 이 기여자가 내보내는 모든 URL 유형에 함께 적용됩니다.
     *
     * @return iterable<int, array{url: string, lastmod?: string, changefreq?: string, priority?: float}>
     */
    public function getUrlsLazy(): iterable
    {
        $maxUrls = (int) g7_core_settings('seo.sitemap_max_urls_per_contributor', 0);
        $emitted = 0;

        foreach ($this->collectUrls() as $entry) {
            if ($maxUrls > 0 && $emitted >= $maxUrls) {
                Log::warning('[SEO] Sitemap 기여자 URL 상한 초과로 잘렸습니다.', [
                    'contributor' => $this->getIdentifier(),
                    'max_urls' => $maxUrls,
                ]);

                return;
            }

            yield $entry;
            $emitted++;
        }
    }

    /**
     * 상한 적용 이전의 URL 후보를 순서대로 지연 생성합니다.
     *
     * @return iterable<int, array{url: string, lastmod?: string, changefreq?: string, priority?: float}>
     */
    private function collectUrls(): iterable
    {
        // 'SEO 제공 페이지' 토글 — OFF 시 해당 URL 유형 제외 (기본 노출)
        $seoBoards = (bool) g7_module_settings('sirsoft-board', 'seo.seo_boards', true);
        $seoBoard = (bool) g7_module_settings('sirsoft-board', 'seo.seo_board', true);
        $seoPostDetail = (bool) g7_module_settings('sirsoft-board', 'seo.seo_post_detail', true);

        // 게시판 목록 페이지
        if ($seoBoards) {
            yield [
                'url' => BoardScreenUrl::index(),
                'changefreq' => SitemapChangeFreq::Weekly->value,
                'priority' => 0.5,
                'resource_type' => 'board_index',
                'resource_id' => null,
            ];
        }

        // 그룹 메인 (1.3.3) — 사용 중이고 접근 제한이 없는 그룹만 싣는다. 제한 그룹은 비회원에게 열리지 않아
        // (S2) 검색엔진에 알릴 주소가 아니다. 게시판 모음과 같은 토글을 따른다
        if ($seoBoards) {
            foreach ($this->boardGroupService->sitemapGroups() as $group) {
                yield [
                    'url' => '/boards/group/'.$group->slug,
                    'changefreq' => SitemapChangeFreq::Daily->value,
                    'priority' => 0.5,
                    'resource_type' => 'board_group',
                    'resource_id' => (int) $group->id,
                ];
            }
        }

        // 개별 게시판/게시글 URL이 모두 OFF면 게시판 조회 자체를 생략
        if (! $seoBoard && ! $seoPostDetail) {
            return;
        }

        // 비회원이 읽을 수 없는 게시판은 통째로 건너뛴다 — 사이트맵은 인증 없이 열리는 공개 산출물이고
        // 요청이 없어 열람자도 없으므로 판정은 비회원 관점 고정이다. 종전에는 판정이 없어 회원 전용
        // 게시판의 목록·글 URL 이 실려 글의 존재와 ID 가 드러났다(전수조사 ②). 집합을 한 번만
        // 구해 게시판 스트림의 메모리 유계성을 깨지 않는다(게시판 수는 운영자가 만든 수만큼이다).
        $guestReadableBoardIds = $this->boardService->guestReadableActiveBoardIds();
        // 게시판 주소는 비회원 목록 판정이다(1.3.3) — 목록만 공개한 게시판은 게시판 주소만 싣고 글 주소는 싣지 않는다
        $guestListableBoardIds = $this->boardService->guestListableActiveBoards()
            ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

        // 게시판별 페이지
        foreach ($this->boardRepository->streamActiveForSitemap() as $board) {
            // 사이트맵은 검색엔진(비로그인)이 읽는다 — 비회원이 읽을 수 없는 게시판은 게시판 URL 과
            // 글 URL 을 모두 건너뛴다. 판정은 비회원 고정이라 생성 시점의 로그인 상태에
            // 흔들리지 않는다.
            // 같은 판정을 두 지점이 낸다 — RSS 피드와 같은 집합(`guestListableActiveBoards()`·`guestReadableActiveBoardIds()`)과
            // 증분 색인이 쓰는 공유 지점(`BoardSitemapVisibility`). 게시판 주소는 `posts.list`, 글 주소는 `posts.read` 를 본다.
            // 두 판정은 서로 독립이다(B-3) — 목록만 공개면 게시판 주소만, 읽기만 공개면 글 주소만(증분 색인과 같은 결과) 싣는다
            $guestCanList = in_array((int) $board->id, $guestListableBoardIds, true)
                && BoardSitemapVisibility::listableByGuest((string) $board->slug);
            $guestCanReadPosts = in_array((int) $board->id, $guestReadableBoardIds, true)
                && BoardSitemapVisibility::readableByGuest((string) $board->slug);

            if (! $guestCanList && ! $guestCanReadPosts) {
                continue;
            }

            if ($seoBoard && $guestCanList) {
                yield [
                    'url' => BoardScreenUrl::list($board->slug),
                    'lastmod' => $board->updated_at?->toW3cString(),
                    'changefreq' => SitemapChangeFreq::Daily->value,
                    'priority' => 0.6,
                    'resource_type' => 'board',
                    'resource_id' => (string) $board->id,
                ];
            }

            if (! $seoPostDetail || ! $guestCanReadPosts) {
                continue;
            }

            // 각 게시판의 공개된 게시글 (비밀글 제외, 게시 상태만). 확장 조건(구분값 sitemap)은 요청 없는 생성이라
            // 화면 언어·열람자가 없다 — 사이트맵 캐시는 확장 축으로 나뉘지 않는다.
            $extensions = PostQueryExtensions::collect(['sitemap'], ['audience' => 'user', 'board' => $board]);
            foreach ($this->postRepository->streamPublishedForSitemap($board->id, 500, $extensions) as $post) {
                yield [
                    'url' => BoardScreenUrl::post($board->slug, $post->id),
                    'lastmod' => $post->updated_at?->toW3cString(),
                    'changefreq' => SitemapChangeFreq::Monthly->value,
                    'priority' => 0.5,
                    'resource_type' => 'board_post',
                    'resource_id' => (string) $post->id,
                ];
            }
        }
    }
}
