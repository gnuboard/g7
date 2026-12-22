<?php

namespace Modules\Sirsoft\Board\Services;

use App\Extension\HookManager;
use App\Seo\HtmlSanitizer;
use App\Support\SiteUrl;
use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Board\Feed\BoardRssXmlRenderer;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Repositories\Contracts\PostRepositoryInterface;
use Modules\Sirsoft\Board\Support\BoardFeedUrl;
use Modules\Sirsoft\Board\Support\BoardReadGate;
use Modules\Sirsoft\Board\Support\BoardScreenUrl;

/**
 * 게시판 RSS 피드 조립
 *
 * **비회원 관점으로 고정한다.** 피드는 인증 없이 열리는 주소이고 리더·프록시가 캐시해 공유하므로
 * 열람자를 보지 않는다 — 비회원이 목록을 볼 수 있는 게시판의 열린 글만 싣고, 본문은 비회원이 글을 읽을 수 있는 게시판만 싣는다.
 * 그래서 항목 조회는 권한 판정을 열람자별로 하지 않고 `status = published` AND `is_secret = false`
 * AND `deleted_at IS NULL` 로 고정한다(비밀글·블라인드·삭제는 어느 피드에도 들어가지 않는다).
 *
 * 게시판 집합은 `BoardService::guestListableActiveBoards()` 를 쓴다 — 공개 사이트맵과 **같은
 * 집합**이다. 두 공개 산출물이 서로 다른 집합을 보면 한쪽만 고쳐져 어긋난다.
 */
class BoardFeedService
{
    /** 본문 길이 상한의 기본값(글자) — 설정이 비어 있을 때 쓴다. 검증 계층의 기본값과 같다. */
    private const CONTENT_LENGTH_DEFAULT = 1000;

    /** 본문 길이 상한의 최대값(글자) — 검증 계층의 `max` 와 같은 도메인 상수. */
    private const CONTENT_LENGTH_MAX = 5000;

    /**
     * @param  BoardService  $boardService  비회원 열람 가능 게시판 집합
     * @param  BoardRssXmlRenderer  $renderer  RSS XML 조립기
     * @param  PostRepositoryInterface  $postRepository  피드에 실을 글 조회
     */
    public function __construct(
        private readonly BoardService $boardService,
        private readonly BoardRssXmlRenderer $renderer,
        private readonly PostRepositoryInterface $postRepository,
    ) {}

    /**
     * 게시판별 피드를 조립합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @return array{xml: string, etag: string, last_modified: ?\DateTimeInterface, cache_ttl: int}|null 조립 결과 (열 수 없으면 null)
     */
    public function buildBoardFeed(string $slug): ?array
    {
        // 채널은 비회원 목록 판정이다(1.3.4) — 항목 본문은 아래 renderItem 에서 비회원 글 읽기로 따로 판정한다
        $board = $this->boardService->guestListableActiveBoards()->firstWhere('slug', $slug);

        // 없음·비활성·비회원 목록 권한 없음 → 집합에 없다. RSS 꺼짐도 같은 null 이다.
        if ($board === null || ! $board->use_rss) {
            return null;
        }

        $limit = $this->boardItemLimit($board);
        $posts = $this->fetchPosts([(int) $board->id], $limit);

        return $this->assemble(
            title: $board->getLocalizedName(),
            link: BoardScreenUrl::list($board->slug, absolute: true),
            description: (string) ($board->getLocalizedDescription() ?: $board->getLocalizedName()),
            // audit:allow service-direct-data-access reason: BoardFeedUrl 은 라우트 주소 헬퍼다(모델·데이터 접근이 아니다)
            selfUrl: BoardFeedUrl::board($board->slug),
            posts: $posts,
            boards: [(int) $board->id => $board],
            fingerprint: "board:{$limit}:".$this->bodyFingerprint($board),
        );
    }

    /**
     * 전체 통합 피드를 조립합니다.
     *
     * RSS 를 켠 게시판 중 **비회원이 읽을 수 있는** 게시판만 합친다. 집합이 비면 null 이다 —
     * 「켠 게시판이 하나도 없다」와 「피드 기능이 없다」를 구별해 알려 줄 이유가 없다.
     *
     * @return array{xml: string, etag: string, last_modified: ?\DateTimeInterface, cache_ttl: int}|null 조립 결과 (집합이 비면 null)
     */
    public function buildCombinedFeed(): ?array
    {
        $boards = $this->boardService->guestListableActiveBoards()
            ->filter(fn (Board $board) => (bool) $board->use_rss)
            ->values();

        if ($boards->isEmpty()) {
            return null;
        }

        // 통합 피드는 게시판 수에 비례해 커지므로 **별도 상한**을 둔다(게시판별 건수와 다른 축)
        $limit = $this->combinedItemLimit();
        $boardIds = $boards->pluck('id')->map(fn ($id) => (int) $id)->all();
        $posts = $this->fetchPosts($boardIds, $limit);

        return $this->assemble(
            title: (string) g7_core_settings('site.title', config('app.name')),
            link: BoardScreenUrl::index(absolute: true),
            description: __('sirsoft-board::messages.feed.combined_description'),
            // audit:allow service-direct-data-access reason: BoardFeedUrl 은 라우트 주소 헬퍼다(모델·데이터 접근이 아니다)
            selfUrl: BoardFeedUrl::all(),
            posts: $posts,
            boards: $boards->keyBy('id')->all(),
            // 게시판마다 본문을 싣는지(본문 포함 설정·비회원 글 읽기)와 길이 상한을 함께 섞는다 — 읽기 권한을 빼도 게시판 집합은
            // 그대로라, 섞지 않으면 리더가 옛 본문 사본을 계속 쓴다(게시판별 피드와 같은 판정)
            fingerprint: 'all:'.$boards->map(fn (Board $board) => $this->bodyFingerprint($board))->implode(',').":{$limit}",
        );
    }

    /**
     * 게시판 하나의 본문 노출 지문을 만듭니다 — 본문을 싣는지와 길이 상한이 바뀌면 값이 달라진다.
     *
     * @param  Board  $board  게시판
     * @return string 지문 조각
     */
    private function bodyFingerprint(Board $board): string
    {
        $withBody = $board->rss_include_content && BoardReadGate::guestCanRead($board);

        return $board->id.':'.($withBody ? '1' : '0').':'.$this->contentLength($board);
    }

    /**
     * 피드에 실을 글을 읽습니다.
     *
     * 조건(비회원 관점 고정 — 발행·비밀글 아님·삭제 아님)은 저장소가 들고 있다. 서비스는 게시판
     * 집합과 상한만 정한다.
     *
     * @param  array<int, int>  $boardIds  대상 게시판 ID
     * @param  int  $limit  항목 수 상한
     * @return Collection<int, Post> 글 목록 (최신순)
     */
    private function fetchPosts(array $boardIds, int $limit): Collection
    {
        return $this->postRepository->getPublishedForFeed($boardIds, $limit);
    }

    /**
     * 조립을 마무리합니다 (항목 변환 · ETag · 캐시 수명).
     *
     * @param  string  $title  채널 제목
     * @param  string  $link  채널 링크
     * @param  string  $description  채널 설명
     * @param  string|null  $selfUrl  이 피드의 정식 주소
     * @param  Collection<int, Post>  $posts  글 목록
     * @param  array<int, Board>  $boards  게시판 ID → 게시판 (본문 포함 설정·링크 조립에 쓴다)
     * @param  string  $fingerprint  설정 지문 (ETag 에 섞어 설정 변경을 반영한다)
     * @return array{xml: string, etag: string, last_modified: ?\DateTimeInterface, cache_ttl: int} 조립 결과
     */
    private function assemble(
        string $title,
        string $link,
        string $description,
        ?string $selfUrl,
        Collection $posts,
        array $boards,
        string $fingerprint,
    ): array {
        $entries = [];

        foreach ($posts as $post) {
            $board = $boards[(int) $post->board_id] ?? null;

            if ($board === null) {
                continue;
            }

            $entries[] = [
                'title' => (string) $post->title,
                // 문자열 조립 금지 — 하위 폴더 설치에서 깨진다
                'link' => BoardScreenUrl::post($board->slug, $post->id, absolute: true),
                'guid' => $this->renderer->guidFor($board->slug, (int) $post->id),
                'published_at' => $post->created_at,
                // 본문은 비회원이 글을 읽을 수 있을 때만 싣는다(1.3.4 — 목록 보기만이면 설명 칸을 비운다)
                'description' => $board->rss_include_content && BoardReadGate::guestCanRead($board)
                    ? $this->renderBody($post, $this->contentLength($board))
                    : null,
                'board_slug' => $board->slug,
            ];
        }

        // 확장이 항목을 걸러내거나 보탤 수 있게 한다(게시판 모듈의 목록 확장 관례)
        $entries = HookManager::applyFilters('sirsoft-board.feed.filter_rss_items', $entries, [
            'fingerprint' => $fingerprint,
        ]);

        $lastModified = $posts->max('updated_at') ?: $posts->max('created_at') ?: null;
        $newestId = (int) ($posts->first()->id ?? 0);

        $xml = $this->renderer->channelHeader([
            'title' => $title,
            'link' => $link,
            'description' => $description,
            'language' => (string) app()->getLocale(),
            'self_url' => $selfUrl,
            'last_build_at' => $lastModified,
            'generator' => 'Gnuboard7 '.config('app.version'),
        ]);

        foreach ($entries as $entry) {
            $xml .= $this->renderer->item($entry);
        }

        $xml .= $this->renderer->channelFooter();

        return [
            'xml' => $xml,
            // 파일로 굽지 않아 stat 이 없다 — 「최신 항목 + 변경 시각 + 설정 지문」으로 만든다.
            // 설정 지문이 섞이므로 항목 수·본문 포함을 바꾸면 리더가 새 본문을 받는다.
            'etag' => hash('xxh128', $fingerprint.'|'.$newestId.'|'.($lastModified?->getTimestamp() ?? 0).'|'.count($entries)),
            'last_modified' => $lastModified,
            'cache_ttl' => $this->cacheTtl(),
        ];
    }

    /**
     * 본문을 피드에 실을 모양으로 정화합니다.
     *
     * 돌려주는 값은 언제나 **HTML 조각**이다 — 리더는 `<description>` 을 XML 로 푼 뒤 HTML 로 그린다.
     * 회원이 쓴 HTML 을 그대로 실으면 리더가 스크립트·프레임을 그리므로 코어 정화기를 거치고,
     * 평문(과 자르면서 평문으로 바꾼 본문)은 HTML 이스케이프해 태그 모양 글자가 글자로만 보이게 한다.
     *
     * @param  Post  $post  대상 글
     * @param  int  $maxLength  본문 길이 상한 (0 이면 제한 없음. 말줄임표 포함, 보이는 글자 기준)
     * @return string 정화된 본문 (HTML 조각)
     */
    private function renderBody(Post $post, int $maxLength): string
    {
        $content = (string) ($post->content ?? '');

        if ($content === '') {
            return '';
        }

        $isHtml = ($post->content_mode ?? 'text') === 'html';

        // 상한이 0 이면 전문을 싣는다(운영자가 「제한 없음」을 고른 경우).
        //
        // 평문도 **HTML 이스케이프한다**. CDATA 는 XML 이스케이프를 대신할 뿐이고, 리더는 그 안의 문자열을
        // HTML 로 읽는다 — 이스케이프하지 않으면 평문 글에 적은 `<script>`·`<img onerror>` 가 리더·수집기에서
        // 태그로 살아난다. 한 번만 걸면 리더 화면에는 따옴표·`&` 가 원문대로 보인다. 줄바꿈은 `<br>` 로 남긴다.
        // `]]>` 차단은 XML 조립기 몫이다.
        if ($maxLength === 0) {
            return $isHtml ? $this->absolutizeAssets(app(HtmlSanitizer::class)->sanitize($content)) : nl2br(e($content));
        }

        // 자를 때는 **태그를 걷어내고 평문으로** 센다. HTML 을 글자 수로 자르면 열린 태그가 끊겨
        // 리더가 뒤 문단까지 그 태그 안으로 삼키거나 통째로 버린다(워드프레스 발췌와 같은 판단).
        $plain = $isHtml
            ? trim(html_entity_decode(strip_tags(app(HtmlSanitizer::class)->sanitize($content)), ENT_QUOTES | ENT_HTML5, 'UTF-8'))
            : trim($content);

        // 연속 공백·줄바꿈은 한 칸으로 — 요약에서 빈 줄이 글자 수를 먹지 않게 한다.
        $plain = (string) preg_replace('/\s+/u', ' ', $plain);

        // 글자 수는 이스케이프 **전** 평문으로 세고(리더에 보이는 글자 수), 싣기 직전에 이스케이프한다.
        // HTML 본문도 엔티티를 풀어 센 평문이라, 그대로 실으면 `&lt;img …&gt;` 로 적은 글자가 태그로 되살아난다.
        if (mb_strlen($plain, 'UTF-8') <= $maxLength) {
            return e($plain);
        }

        // 말줄임표는 상한 **안쪽**에 들어간다 — 상한보다 한 글자 덜 자르고 붙인다.
        return e(rtrim(mb_substr($plain, 0, max($maxLength - 1, 0), 'UTF-8')).'…');
    }

    /**
     * 게시판별 항목 수 상한을 구합니다 (1~100).
     *
     * @param  Board  $board  대상 게시판
     * @return int 항목 수
     */
    private function boardItemLimit(Board $board): int
    {
        $configured = (int) ($board->rss_item_count ?? g7_module_settings('sirsoft-board', 'basic_defaults.rss_item_count', 30));

        return min(max($configured, 1), 100);
    }

    /**
     * 통합 피드 항목 수 상한을 구합니다 (1~200).
     *
     * @return int 항목 수
     */
    private function combinedItemLimit(): int
    {
        $configured = (int) g7_module_settings('sirsoft-board', 'basic_defaults.rss_feed_limit_total', 50);

        return min(max($configured, 1), 200);
    }

    /**
     * 응답 캐시 수명을 구합니다 (초).
     *
     * 게시판별이 아니라 모듈 환경설정 한 값이다 — 리더가 한 사이트의 여러 피드를 같은 주기로
     * 긁는 것이 운영자가 기대하는 모양이다.
     *
     * @return int 캐시 수명(초)
     */
    /**
     * 본문 안의 사이트 안 주소를 절대 주소로 바꿉니다.
     *
     * 피드는 리더 안에서 열리므로 기준 주소가 이 사이트가 아니다 — `src="/storage/…"` 같은
     * 뿌리 상대 주소는 리더에서 깨진 이미지가 된다. 프로토콜·슬래시 둘(`//`)로 시작하는 주소와
     * 데이터 URI 는 그대로 둔다.
     *
     * @param  string  $html  정화된 본문
     * @return string 절대 주소로 바꾼 본문
     */
    private function absolutizeAssets(string $html): string
    {
        return (string) preg_replace_callback(
            '/(?<attr>\b(?:src|href)=")(?<url>\/(?!\/)[^"]*)"/i',
            static fn (array $m): string => $m['attr'].SiteUrl::absolute($m['url']).'"',
            $html
        );
    }

    /**
     * 그 게시판의 본문 길이 상한을 돌려줍니다.
     *
     * 0 은 「제한 없음」이다. 음수·상한 밖 값은 컬럼 제약과 검증이 막지만, 직접 쓴 값이 들어와도
     * 피드가 깨지지 않게 여기서 한 번 더 조인다(검증식과 같은 범위 0~5000).
     *
     * @param  Board  $board  대상 게시판
     * @return int 글자 수 상한 (0 이면 제한 없음)
     */
    private function contentLength(Board $board): int
    {
        // audit:allow service-config-value-clamp 도메인 상수다 — 검증 계층과 같은 범위를 쓰되, 설정을
        //                                            거치지 않는 직접 쓰기(시더·콘솔)로도 피드가 깨지지 않게 한다.
        return min(max((int) ($board->rss_content_length ?? self::CONTENT_LENGTH_DEFAULT), 0), self::CONTENT_LENGTH_MAX);
    }

    /**
     * 피드 응답의 캐시 수명(초)을 돌려줍니다.
     *
     * 모듈 환경설정의 「RSS 캐시 수명」을 0~86400 으로 조여 쓴다 — 0 이면 리더가 매번 재검증한다.
     *
     * @return int 캐시 수명(초)
     */
    private function cacheTtl(): int
    {
        return min(max((int) g7_module_settings('sirsoft-board', 'basic_defaults.rss_cache_ttl', 600), 0), 86400);
    }
}
