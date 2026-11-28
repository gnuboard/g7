<?php

namespace Modules\Sirsoft\Board\Support;

use App\Helpers\InlineMediaPolicy;
use App\Search\KeywordSearch;
use App\Thumbnails\Contracts\ScopedThumbnailSourceProvider;
use Modules\Sirsoft\Board\Models\Attachment;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Repositories\Contracts\AttachmentRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;
use Modules\Sirsoft\Board\Services\AttachmentService;

/**
 * 게시판 첨부(`/api/modules/sirsoft-board/boards/{slug}/attachment/{hash}/preview`) 썸네일 원본 제공자 — 게이트.
 *
 * 게시판 첨부는 비밀글·삭제글·블라인드 글 게이트를 지나는 원본이라 파생본은 비공개 썸네일 디스크에 둔다.
 * 저장 경로는 모듈 드라이버 기준 `sirsoft-board/attachments/{slug}/{Y/m/d}/{파일}` 이고, 임시 첨부
 * (`{slug}/temp/{key}/…`)는 글에 이어질 때 본경로로 옮겨지므로 제외한다.
 *
 * 본문 미디어 이미지(`/api/modules/sirsoft-board/boards/{slug}/content-media/{hash}`)도 이 제공자가 함께 맡는다. 본문 미디어는
 * 같은 표(`board_attachments` 의 `collection = content_media`)와 같은 카테고리(`{slug}/content-media/{Y/m/d}/{파일}`)에 있고
 * 같은 글 게이트를 지나므로, 원본 수(`count`)와 순회(`chunk`)가 글에 이어진 첨부 행과 본문 미디어 행을 한 질의로 한 번씩 센다.
 * 본문 미디어 제공자를 따로 두면 같은 행과 같은 파생본을 두 제공자가 센다.
 *
 * 디스크는 고정하지 않는다 — 디스크를 전환한 사이트에서는 행마다 기록된 디스크가 다르고, 옛 디스크
 * 원본의 파생본도 이 제공자 분류(권한 쪽)로 세고 지워야 한다. 경로 첫 조각이 모듈 식별자라 다른
 * 원본과 겹치지 않는다.
 *
 * 범위: 경로의 `{slug}` 조각이 게시판이라 게시판 하나의 썸네일만 지울 수 있다(관리자 「원천별 비우기」·게시판 수정 화면).
 */
class AttachmentThumbnailSourceProvider implements ScopedThumbnailSourceProvider
{
    /** 저장 경로 접두 (모듈 식별자/카테고리) */
    private const PATH_PREFIX = 'sirsoft-board/attachments/';

    /**
     * AttachmentThumbnailSourceProvider 생성자
     *
     * @param  AttachmentRepositoryInterface  $repository  첨부 리포지토리
     * @param  AttachmentService  $attachmentService  첨부 서비스 (행 disk 기준 원본 정보)
     * @param  BoardRepositoryInterface  $boards  게시판 리포지토리 (범위 목록)
     */
    public function __construct(
        private readonly AttachmentRepositoryInterface $repository,
        private readonly AttachmentService $attachmentService,
        private readonly BoardRepositoryInterface $boards
    ) {}

    /**
     * 게시판 목록을 범위로 돌려줍니다 — 키는 slug, 표시 이름은 현재 로케일 게시판 이름(slug 병기).
     *
     * @param  string|null  $search  게시판 이름·slug 검색어
     * @param  int  $limit  최대 개수
     * @return list<array{key: string, label: string}> 범위 목록
     */
    public function scopes(?string $search, int $limit): array
    {
        $boards = $search === null
            ? $this->boards->all()
            : $this->boards->search(KeywordSearch::escapeLikeWildcards($search));

        return $boards
            ->sortBy(fn (Board $board) => $board->slug)
            ->take(max(1, $limit))
            ->map(fn (Board $board) => ['key' => (string) $board->slug, 'label' => $board->getLocalizedName().' ('.$board->slug.')'])
            ->values()
            ->all();
    }

    /**
     * 원본이 그 게시판(slug) 것인지 — 경로가 `sirsoft-board/attachments/{slug}/` 로 시작하고 이 제공자가 맡는 원본이어야 한다.
     *
     * @param  string  $disk  원본 디스크
     * @param  string  $path  디스크 위 전체 경로
     * @param  string  $scope  게시판 slug
     * @return bool 그 게시판의 원본이면 true
     */
    public function matchesScope(string $disk, string $path, string $scope): bool
    {
        if ($scope === '' || str_contains($scope, '/')) {
            return false;
        }

        $path = ltrim(str_replace('\\', '/', $path), '/');

        return str_starts_with($path, self::PATH_PREFIX.$scope.'/') && $this->matches($disk, $path);
    }

    /**
     * {@inheritDoc}
     */
    public function key(): string
    {
        return 'sirsoft-board.attachment';
    }

    /**
     * {@inheritDoc}
     */
    public function label(): string
    {
        return 'sirsoft-board::messages.attachment.thumbnail_source';
    }

    /**
     * {@inheritDoc}
     */
    public function gated(): bool
    {
        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function matches(string $disk, string $path): bool
    {
        $path = ltrim(str_replace('\\', '/', $path), '/');

        if (! str_starts_with($path, self::PATH_PREFIX)) {
            return false;
        }

        // {slug}/{나머지} — 두 번째 조각이 temp 면 임시 첨부
        $segments = explode('/', substr($path, strlen(self::PATH_PREFIX)));

        return count($segments) >= 2
            && $segments[0] !== ''
            && $segments[1] !== 'temp'
            && config("filesystems.disks.{$disk}") !== null;
    }

    /**
     * {@inheritDoc}
     */
    public function count(): int
    {
        return $this->repository->countByMimeTypes(InlineMediaPolicy::RASTER_IMAGE_MIME_TYPES);
    }

    /**
     * {@inheritDoc}
     */
    public function chunk(?string $cursor, int $limit): array
    {
        $rows = $this->repository->chunkByMimeTypes(InlineMediaPolicy::RASTER_IMAGE_MIME_TYPES, (int) $cursor, $limit);

        $items = $rows
            ->map(fn (Attachment $row) => $this->attachmentService->thumbnailSourceFor($row))
            ->filter()
            ->values()
            ->all();

        return [
            'items' => $items,
            'next' => $rows->count() < $limit ? null : (string) $rows->last()?->id,
        ];
    }
}
