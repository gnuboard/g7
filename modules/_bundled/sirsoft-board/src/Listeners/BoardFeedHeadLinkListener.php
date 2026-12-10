<?php

namespace Modules\Sirsoft\Board\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Support\BoardFeedUrl;

/**
 * 게시판 화면 `<head>` 에 RSS 피드 안내(`link rel="alternate"`)를 넣습니다.
 *
 * 피드 자동 발견(autodiscovery)은 **문서의 머리**에 있어야 리더가 찾는다 — 주소를 손으로 적어
 * 넣게 하면 운영자가 피드를 켜도 아무도 모른다.
 *
 * 코어 머리말의 확장 슬롯으로 넣는다 — 검색봇 화면은 `core.seo.filter_view_data` → `extraHeadTags`,
 * 사람 화면 셸은 `core.shell.filter_head_tags`(구조화 태그, 코어 7.2.2)다. 코어 블레이드에 게시판 전용 자리를
 * 만들면 다른 확장이 같은 요구를 할 때마다 코어가 늘어난다. 두 경로는 판정(`feedLink()`)과 주소·제목을 공유한다.
 *
 * 사람 화면 셸 head 는 최초 문서 응답 기준이다 — 게시판에 **직접 들어온** 문서에만 안내가 실리고, SPA 안에서
 * 다른 화면으로 옮겨도 head 는 다시 그려지지 않는다(코어 셸 훅의 한계).
 *
 * **켠 게시판이면서 비회원이 읽을 수 있는 게시판**에만 넣는다 — 피드 라우트가 그 집합 밖을 404 로
 * 끝내므로, 안내만 넣으면 리더가 404 를 받는 주소를 구독하게 된다(안내와 응답이 어긋난다).
 */
class BoardFeedHeadLinkListener implements HookListenerInterface
{
    /**
     * 게시판 화면 경로에서 슬러그를 뽑는 정규식 (라우트 제약과 같은 모양)
     */
    private const SLUG_PATTERN = '#(?:^|/)board/([A-Za-z0-9_-]{1,50})(?:/|$)#';

    /**
     * @param  BoardService  $boardService  게시판 집합·권한 판정
     */
    public function __construct(
        protected BoardService $boardService,
    ) {}

    /**
     * 구독할 훅 목록을 반환합니다.
     *
     * @return array<string, array<string, mixed>> 훅 구독 설정
     */
    public static function getSubscribedHooks(): array
    {
        return [
            // `type` 을 빠뜨리면 기본값이 action 이라 필터 체인에 등록되지 않는다 — 리스너가 멀쩡한데
            // 머리말에 아무것도 붙지 않고 오류도 남지 않는다(2026-12-01 라이브 실측으로 발견).
            'core.seo.filter_view_data' => ['type' => 'filter', 'method' => 'addFeedLink', 'priority' => 10],
            // 사람 화면 셸 head — 문맥 shell 이 user 일 때만 (관리자 셸에는 피드 안내가 필요 없다)
            'core.shell.filter_head_tags' => ['type' => 'filter', 'method' => 'addShellFeedLink', 'priority' => 10],
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function handle(...$args): void {}

    /**
     * 게시판 화면이면 피드 안내 태그를 머리말에 더합니다.
     *
     * @param  array<string, mixed>  $viewData  코어가 블레이드에 넘길 값
     * @param  array<string, mixed>  $context  훅 컨텍스트 (`layoutName` 등)
     * @return array<string, mixed> 태그가 더해진 값 (대상이 아니면 그대로)
     */
    public function addFeedLink(array $viewData, array $context = []): array
    {
        $layoutName = (string) ($context['layoutName'] ?? $context['storedLayoutName'] ?? '');

        // 게시판 목록·상세 화면만 대상이다 — 새글 모음·인기글은 한 게시판의 피드가 아니다
        if (! str_starts_with($layoutName, 'board/')) {
            return $viewData;
        }

        $tag = $this->feedLinkTag((string) ($viewData['canonicalUrl'] ?? ''));

        if ($tag === null) {
            return $viewData;
        }

        $viewData['extraHeadTags'] = (string) ($viewData['extraHeadTags'] ?? '').$tag;

        return $viewData;
    }

    /**
     * 사람 화면 셸이 게시판 경로면 피드 안내 태그를 구조화 목록에 더합니다.
     *
     * @param  array<int, array<string, mixed>>  $tags  셸 head 태그 목록
     * @param  array<string, mixed>  $context  훅 문맥 (`shell`·`path`·`locale`·`templateIdentifier`)
     * @return array<int, array<string, mixed>> 태그가 더해진 목록 (대상이 아니면 그대로)
     */
    public function addShellFeedLink(array $tags, array $context = []): array
    {
        if (($context['shell'] ?? null) !== 'user') {
            return $tags;
        }

        $link = $this->feedLink((string) ($context['path'] ?? ''));

        if ($link === null) {
            return $tags;
        }

        $tags[] = ['tag' => 'link', 'attrs' => [
            'rel' => 'alternate',
            'type' => 'application/rss+xml',
            'title' => $link['title'],
            'href' => $link['href'],
        ]];

        return $tags;
    }

    /**
     * 정식 주소에서 게시판을 찾아 피드 안내 태그를 만듭니다.
     *
     * @param  string  $canonicalUrl  정식 주소
     * @return string|null 태그 (대상이 아니면 null)
     */
    private function feedLinkTag(string $canonicalUrl): ?string
    {
        $link = $this->feedLink($canonicalUrl);

        if ($link === null) {
            return null;
        }

        return '    <link rel="alternate" type="application/rss+xml"'
            .' title="'.e($link['title']).'" href="'.e($link['href']).'">'."\n";
    }

    /**
     * 주소·경로에서 게시판을 찾아 피드 안내 값(주소·제목)을 만듭니다 — 봇·사람 두 경로의 공통 판정.
     *
     * @param  string  $urlOrPath  정식 주소 또는 요청 경로
     * @return array{href: string, title: string}|null 안내 값 (대상이 아니면 null)
     */
    private function feedLink(string $urlOrPath): ?array
    {
        // 경로만 본다 — 다국어 목록의 정식 주소는 슬러그 바로 뒤가 `?locale=en` 이라, 질의·조각을 떼지 않으면
        // 목록만 안내가 빠진다(상세는 슬러그 뒤가 `/글번호` 라 걸린다). 질의 안의 글자를 슬러그로 읽지도 않는다.
        $path = (string) (preg_split('/[?#]/', $urlOrPath, 2)[0] ?? '');

        if (! preg_match(self::SLUG_PATTERN, $path, $matches)) {
            return null;
        }

        $slug = $matches[1];

        // 비회원이 읽을 수 있고 RSS 를 켠 게시판만 — 피드 라우트의 판정과 같은 집합이다
        $board = $this->boardService->guestReadableActiveBoards()->firstWhere('slug', $slug);

        if (! $board instanceof Board || ! $board->use_rss) {
            return null;
        }

        $href = BoardFeedUrl::board($slug);

        if ($href === null) {
            return null;
        }

        return ['href' => $href, 'title' => (string) $board->getLocalizedName()];
    }
}
