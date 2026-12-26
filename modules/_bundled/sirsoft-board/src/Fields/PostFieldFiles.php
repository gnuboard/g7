<?php

namespace Modules\Sirsoft\Board\Fields;

use App\Enums\PermissionType;
use App\Fields\FieldRegistry;
use App\Fields\Types\FileType;
use App\Models\FieldDefinition;
use Illuminate\Support\Collection;
use Modules\Sirsoft\Board\Http\Resources\AttachmentResource;
use Modules\Sirsoft\Board\Models\Attachment;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Repositories\Contracts\AttachmentRepositoryInterface;
use Modules\Sirsoft\Board\Services\AttachmentService;
use Modules\Sirsoft\Board\Traits\ChecksBoardPermission;

/**
 * 글 추가 항목의 파일과 이미지 값.
 *
 * 값은 게시판 첨부(`board_attachments`)다. 예약 컬렉션 `post_field` 에 항목 키(`field_key`)를 달아 두므로 첨부 목록, 첨부 개수
 * 상한, 목록 썸네일에는 들지 않는다. 글쓰기 화면이 임시 키로 먼저 올리고 글을 저장할 때 이어지는 흐름, 비회원 소유 증명,
 * 비밀글·블라인드·삭제 글의 내려받기 차단, 영구 삭제 때의 파기는 일반 첨부와 같은 길을 지난다.
 *
 * @since 1.3.3
 */
class PostFieldFiles
{
    use ChecksBoardPermission;

    /**
     * @param  FieldRegistry  $registry  항목 등록소
     * @param  AttachmentRepositoryInterface  $attachments  첨부 저장소
     * @param  AttachmentService  $service  첨부 서비스 (임시 파일 연결과 파기)
     */
    public function __construct(
        protected FieldRegistry $registry,
        protected AttachmentRepositoryInterface $attachments,
        protected AttachmentService $service,
    ) {}

    /**
     * 파일 또는 이미지 항목인지 반환합니다.
     *
     * @param  FieldDefinition  $definition  항목
     * @return bool 파일 항목이면 true
     */
    public function isFile(FieldDefinition $definition): bool
    {
        return $this->registry->typeOf($definition) instanceof FileType;
    }

    /**
     * 게시판에서 쓰는 파일 항목을 키로 찾습니다.
     *
     * @param  Board  $board  게시판
     * @param  string  $key  항목 키
     * @return FieldDefinition|null 사용 중인 파일 항목 (없으면 null)
     */
    public function find(Board $board, string $key): ?FieldDefinition
    {
        return $this->registry->active(PostFields::setKey($board))
            ->first(fn (FieldDefinition $definition) => $definition->key === $key && $this->isFile($definition));
    }

    /**
     * 항목의 파일 유형을 반환합니다 (개수, 크기, 확장자 제한).
     *
     * @param  FieldDefinition  $definition  파일 항목
     * @return FileType 유형
     */
    public function typeOf(FieldDefinition $definition): FileType
    {
        /** @var FileType $type */
        $type = $this->registry->typeOf($definition);

        return $type;
    }

    /**
     * 지금 요청자가 이 게시판에 파일을 올릴 수 있는지 반환합니다 (그 게시판의 첨부 업로드 권한).
     *
     * 올릴 수 없는 사람에게는 파일 칸을 보이지도 요구하지도 않는다. 요청이 없는 실행(콘솔, 큐)은 제한하지 않는다.
     *
     * @param  Board  $board  게시판
     * @return bool 올릴 수 있으면 true
     */
    public function canUpload(Board $board): bool
    {
        $request = request();
        if ($request->route() === null) {
            return true;
        }

        return $this->isAdminRequest($request)
            ? $this->checkBoardPermission($board->slug, 'admin.attachments.upload')
            : $this->checkBoardPermission($board->slug, 'attachments.upload', PermissionType::User);
    }

    /**
     * 저장하면 항목이 갖게 될 파일 수를 셉니다 (글에 이어진 파일 + 이 요청이 이을 수 있는 임시 파일).
     *
     * @param  Board  $board  게시판
     * @param  FieldDefinition  $definition  파일 항목
     * @param  Post|null  $post  수정하는 글 (새 글이면 null)
     * @param  string|null  $tempKey  임시 업로드 키
     * @return int 파일 수
     */
    public function countAfterSave(Board $board, FieldDefinition $definition, ?Post $post, ?string $tempKey): int
    {
        $linked = $post === null ? 0 : $this->attachments->getPostFieldFiles([(int) $post->getKey()], [$definition->key], $post->trashed())->count();

        return $linked + $this->service->ownedPostFieldTemps($board->slug, $tempKey, $definition->key)->count();
    }

    /**
     * 임시로 올린 항목 파일을 글에 잇습니다 (글 저장과 같은 트랜잭션 안에서 부른다).
     *
     * @param  Post  $post  방금 저장한 글
     * @param  Board  $board  게시판
     * @param  string|null  $tempKey  임시 업로드 키
     * @return int 이은 파일 수
     */
    public function link(Post $post, Board $board, ?string $tempKey): int
    {
        $linked = 0;
        if ($tempKey === null || $tempKey === '') {
            return $linked;
        }

        foreach ($this->registry->active(PostFields::setKey($board)) as $definition) {
            if ($this->isFile($definition)) {
                $linked += $this->service->linkPostFieldTemps($board, (int) $post->getKey(), $tempKey, $definition->key);
            }
        }

        return $linked;
    }

    /**
     * 글 여럿의 항목 파일을 한 번에 읽습니다 (쿼리 한 번, 파일 항목이 없으면 읽지 않는다).
     *
     * @param  Collection<int, Post>  $posts  글 목록
     * @param  Collection<int, FieldDefinition>  $definitions  읽을 항목 (파일 항목만 골라 읽는다)
     * @return array<int|string, array<string, array<int, Attachment>>> 글 ID => (항목 키 => 첨부 목록)
     */
    public function read(Collection $posts, Collection $definitions): array
    {
        $keys = $definitions->filter(fn (FieldDefinition $definition) => $this->isFile($definition))
            ->map(fn (FieldDefinition $definition) => $definition->key)->values()->all();
        $ids = $posts->map(fn (Post $post) => (int) $post->getKey())->all();
        if ($keys === [] || $ids === []) {
            return [];
        }

        $result = [];
        // 삭제된 글의 값은 본문을 볼 수 있는 관리자에게만 실린다 — 글과 함께 지워진 파일도 글자 값처럼 보인다
        $withPostDeleted = $posts->contains(fn (Post $post) => $post->trashed());
        foreach ($this->attachments->getPostFieldFiles($ids, $keys, $withPostDeleted) as $attachment) {
            $result[$attachment->post_id][$attachment->field_key][] = $attachment;
        }

        return $result;
    }

    /**
     * 항목 파일을 응답 모양으로 바꿉니다 (첨부 응답과 같은 모양).
     *
     * @param  array<int, Attachment>  $files  첨부 목록
     * @param  string|null  $signedPreviewSlug  미리보기 주소에 서명할 게시판 (비밀글처럼 서명 없는 주소가 막히는 글)
     * @return array<int, array<string, mixed>> 파일 정보
     */
    public function describe(array $files, ?string $signedPreviewSlug = null): array
    {
        return array_map(
            fn (AttachmentResource $resource) => $resource->toArray(request()),
            AttachmentResource::collectionFor($files, $signedPreviewSlug),
        );
    }

    /**
     * 파일 이름을 이어 보기용 글자로 만듭니다.
     *
     * @param  array<int, Attachment>  $files  첨부 목록
     * @return string|null 파일 이름 (없으면 null)
     */
    public function display(array $files): ?string
    {
        return $files === [] ? null : implode(', ', array_map(fn (Attachment $file) => (string) $file->original_filename, $files));
    }

    /**
     * 한 항목에 파일을 올린 글 수를 셉니다 (항목 삭제 창의 안내, 삭제된 글 포함).
     *
     * @param  int  $boardId  게시판 ID
     * @param  string  $key  항목 키
     * @return int 글 수
     */
    public function postsCount(int $boardId, string $key): int
    {
        return $this->attachments->countPostsWithFieldFiles($boardId, $key);
    }

    /**
     * 한 항목의 파일을 모두 파기합니다 (항목을 지웠을 때).
     *
     * @param  int  $boardId  게시판 ID
     * @param  string  $key  항목 키
     * @return int 지운 파일 수
     */
    public function purgeField(int $boardId, string $key): int
    {
        return $this->service->purgePostFieldFiles($boardId, $key);
    }
}
