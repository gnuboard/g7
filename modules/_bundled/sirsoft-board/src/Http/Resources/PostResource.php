<?php

namespace Modules\Sirsoft\Board\Http\Resources;

use App\Enums\PermissionType;
use App\Enums\UserStatus;
use App\Fields\FieldRegistry;
use App\Helpers\InlineMediaPolicy;
use App\Helpers\PermissionHelper;
use App\Http\Resources\BaseApiResource;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Board\DisplayName\BoardDisplayNames;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Enums\ReportReasonType;
use Modules\Sirsoft\Board\Enums\TriggerType;
use Modules\Sirsoft\Board\Fields\GuestAuthorFields;
use Modules\Sirsoft\Board\Fields\PostFields;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Models\PostRelocation;
use Modules\Sirsoft\Board\Repositories\Contracts\PostScrapRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\ReactionRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\ReportRepositoryInterface;
use Modules\Sirsoft\Board\Services\PostContentMediaService;
use Modules\Sirsoft\Board\Services\PostRelocationService;
use Modules\Sirsoft\Board\Support\BoardIpView;
use Modules\Sirsoft\Board\Support\BoardPermissionCacheKeys;
use Modules\Sirsoft\Board\Support\BoardReadGate;
use Modules\Sirsoft\Board\Support\PostContentGate;
use Modules\Sirsoft\Board\Support\PostThumbnailUrl;
use Modules\Sirsoft\Board\Support\SecretContentGate;
use Modules\Sirsoft\Board\Support\SecretThreadAccess;
use Modules\Sirsoft\Board\Traits\ChecksBoardPermission;
use Modules\Sirsoft\Board\Traits\FormatsBoardDate;

/**
 * 게시글 API 리소스
 *
 * 게시글 정보를 API 응답 형식으로 변환합니다.
 */
class PostResource extends BaseApiResource
{
    use ChecksBoardPermission;
    use FormatsBoardDate;

    /**
     * 리소스를 배열로 변환합니다. (상세 페이지용)
     *
     * @param  Request  $request  HTTP 요청
     * @return array<string, mixed> 변환된 배열 데이터
     */
    public function toArray(Request $request): array
    {
        $slug = $this->getSlug($request);

        return [
            ...$this->getCommonFields($request, $slug),

            // 상세 전용: 필터링된 제목/내용 (삭제글·비밀글 권한 체크)
            'title' => $this->getFilteredTitle($request, $slug),
            // 본문 미디어 정식 주소는 게이트를 통과한 이 직렬화에서만 서명 주소로 바꾼다
            'content' => $this->presentContentMedia($this->getFilteredContent($request, $slug), $slug),

            // 상세 전용: 작성자 UUID
            'user_id' => $this->user?->uuid,

            // 상세 전용: 트리거 타입
            'trigger_type' => $this->trigger_type,

            // 상세 전용: 타임스탬프
            'updated_at' => $this->formatDateTimeStringForUser($this->updated_at),
            'deleted_at' => $this->deleted_at ? $this->formatDateTimeStringForUser($this->deleted_at) : null,

            // 상세 전용: IP 주소 (admin.manage 권한 보유자만)
            'ip_address' => $this->getIpAddressForResponse($slug),

            // 상세 전용: 비회원 작성자가 낸 항목 값(이메일 등) — 관리자 상세가 미리 읽어 둔 경우에만, admin.manage 권한 보유자만
            'guest_field_values' => $this->getGuestFieldValuesForResponse($slug),

            // 상세 전용: 블라인드/복원 등 처리 이력 (admin.manage 권한 보유자만, 민감 필드 제외)
            'action_logs' => $this->getActionLogsForResponse($slug),

            // 상세 전용: 이동·복사 기록 — 게시판이 표시를 켰거나 요청자가 게시판 관리 권한자일 때만 (최신순)
            'relocation_history' => $this->getRelocationHistoryForResponse($request, $slug),

            // 상세 전용: 관계 데이터 (조건부 로딩)
            'board' => $this->relationLoaded('board') ? $this->getBoardInfo() : null,
            'navigation' => $this->navigation ?? null,
            'parent' => $this->relationLoaded('parent') ? $this->getParentInfo() : null,
            'comments' => $this->relationLoaded('comments') ? CommentResource::collection($this->comments) : null,

            // 댓글이 상한에서 끊겼는지. 끊기지 않았으면 false 이고 총 건수는 실린 목록 길이와 같다.
            // 조용히 잘라내면 사용자에게는 "댓글이 그만큼뿐" 으로 보이므로 사실을 함께 내보낸다.
            'comments_truncated' => (bool) ($this->comments_truncated ?? false),
            'comments_total' => $this->comments_total ?? ($this->relationLoaded('comments') ? $this->comments->count() : null),
            'comments_total_is_exact' => (bool) ($this->comments_total_is_exact ?? true),
            // 댓글 페이지네이션을 요청한 경우에만 실린다 (미요청 시 null — 기존 응답 형태 유지)
            'comments_pagination' => $this->comments_pagination ?? null,
            'attachments' => $this->getAttachmentsForResponse($request, $slug),
            // 링크 — 게시판 링크 사용이 꺼졌거나 본문을 볼 수 없으면(삭제·블라인드·잠긴 비밀글) 빈 배열(본문과 같은 게이트)
            'links' => $this->getLinksForResponse($request, $slug),
            // 글 추가 항목 값(행사일, 지역 등) — 본문을 볼 수 없으면 빈 배열(본문과 같은 게이트). 답변글 모음의 값도 여기서 함께 읽어 둔다
            'extra_fields' => $this->getExtraFieldsForResponse($request, $slug),
            'replies' => $this->relationLoaded('replies') ? static::collection($this->repliesWithBoard()) : null,

            // 상세 전용: 본문이 가려진 답변을 스레드 조상(비회원 글) 비밀번호로 열 수 있는지 (1비트만 노출)
            'thread_password_available' => $this->isThreadPasswordAvailable($request),

            // 상세 전용: 이 글 자체에는 하위를 쓸 수 있지만 비밀 조상 때문에 답변은 막히는지 (답변 버튼 숨김용)
            'reply_locked_by_secret_ancestor' => $this->isReplyLockedBySecretAncestor($request),

            // 상세 전용: 신고 여부 (로그인 사용자 + board 관계 로드 시에만)
            'is_already_reported' => $this->getIsAlreadyReported($request),

            // 상세 전용: 스크랩 여부 (로그인 사용자만) + 스크랩 수 (확정 10 — 상세에만 노출)
            'is_scraped' => $this->getIsScraped($request),
            'scrap_count' => (int) ($this->scrap_count ?? 0),
            // 상세 전용: 반응 카운트 (활성 유형 전체 항상 포함 — 확정 09, 0도 노출)
            'reaction_counts' => $this->getReactionCountsForResponse(),

            // 상세 전용: 내가 누른 반응 유형 ID (로그인 사용자 + board 관계 로드 시에만, null 가능)
            'my_reaction_type_id' => $this->getMyReactionTypeId($request),

            // 권한 정보 (is_owner + abilities) — 상세 페이지에서만 포함
            ...$this->resourceMeta($request),
        ];
    }

    /**
     * 목록용 간략 정보를 배열로 변환합니다.
     *
     * 목록에서는 권한 정보(resourceMeta)를 포함하지 않습니다.
     * 게시판 권한은 PostCollection의 컬렉션 레벨 abilities로 제공됩니다.
     *
     * 주의: 이 메서드는 toArray() 외부에서 수동 호출되므로
     * $this->when() 대신 삼항 연산자를 사용해야 합니다.
     *
     * @param  Request|null  $request  HTTP 요청
     * @return array<string, mixed> 변환된 배열 데이터
     */
    public function toListArray(?Request $request = null): array
    {
        $request = $request ?? request();
        $slug = $this->getSlug($request);

        $row = [
            ...$this->getCommonFields($request, $slug),

            // 목록 전용: 게시판 슬러그
            'slug' => $this->board_slug ?? null,

            // 목록 전용: 필터링 없는 제목 (목록은 권한 체크 불필요)
            'title' => $this->title,

            // 목록 전용: 타임스탬프
            'deleted_at' => $this->deleted_at ? $this->formatDateTimeStringForUser($this->deleted_at) : null,

            // 목록 전용: 본문 요약 (DB SUBSTRING 우선, 없으면 content에서 추출)
            // 블라인드·비밀글은 목록/검색 미리보기에 원문이 새지 않도록
            // 권한과 무관하게 빈 문자열 반환 (본문 자체는 상세에서 권한자에게만 노출)
            'content_preview' => $this->getMaskedContentPreviewForList(150),

            // 목록 전용: 목록에 보이도록 정한 글 추가 항목 값 (PostCollection 이 쪽 단위로 미리 읽어 둔다)
            'extra_fields' => $this->getExtraFieldsForList($request, $slug),
        ];

        return $this->maskBodyFieldsForListOnly($row, $request);
    }

    /**
     * 사용자 목록 행에서 글 읽기 권한이 없는 글의 본문 계열 값(미리보기·썸네일·추가 항목)을 비웁니다 (1.3.3, D3·S8).
     *
     * 목록은 목록 보기 권한(`posts.list`)으로 열린다. 행의 제목·작성자·날짜는 목록 판정이고, 글을 열어야 보이는 값은
     * 글 읽기 판정({@see BoardReadGate::canReadBodyOf} — 읽기 권한·읽기 범위·비밀글·블라인드 본문 게이트)이다. 관리자 화면은
     * 관리 권한으로 열리므로 그대로 둔다.
     *
     * @param  array<string, mixed>  $row  목록 행
     * @param  Request  $request  HTTP 요청
     * @return array<string, mixed> 가린 목록 행
     */
    private function maskBodyFieldsForListOnly(array $row, Request $request): array
    {
        if ($this->isAdminRequest($request)) {
            return $row;
        }

        $post = $this->resolvePostModel();
        // 목록 조회가 게시판 관계를 미리 걸어 둔다(없으면 한 번 읽는다 — 가림을 건너뛰지 않는다)
        $board = $post?->board;

        if ($post === null || $board === null || BoardReadGate::canReadBodyOf($board, $post)) {
            return $row;
        }

        $row['content_preview'] = '';
        $row['thumbnail'] = null;
        $row['extra_fields'] = [];

        return $row;
    }

    /**
     * 이동·복사 기록을 응답 모양으로 만듭니다 (최신순).
     *
     * 화면이 여는 글 하나에만 싣는다 — 함께 실리는 답변글까지 읽으면 답변 수만큼 조회가 늘어난다.
     *
     * @param  Request  $request  HTTP 요청
     * @param  string|null  $slug  게시판 슬러그
     * @return array<int, array{action: string, from_board_name: string, from_board_slug: string, actor_name: string, created_at: mixed, created_at_formatted: mixed}> 기록 목록 (보일 수 없으면 빈 배열)
     */
    private function getRelocationHistoryForResponse(Request $request, ?string $slug): array
    {
        if (! $slug || (int) $request->route('id') !== (int) $this->id) {
            return [];
        }

        $board = $this->relationLoaded('board') ? $this->board : null;
        if (! ($board?->show_relocation_history ?? false) && ! $this->hasBoardManagePermission($slug)) {
            return [];
        }

        $dateFormat = g7_module_settings('sirsoft-board', 'display.date_display_format', 'standard');

        return app(PostRelocationService::class)->historyOf((int) $this->id)
            ->map(fn (PostRelocation $row) => [
                'action' => $row->action->value,
                'from_board_name' => $row->localizedFromBoardName(),
                'from_board_slug' => $row->from_board_slug,
                'actor_name' => $row->actor_name,
                'created_at' => $this->formatCreatedAt($row->created_at),
                'created_at_formatted' => $this->formatCreatedAtFormat($row->created_at, $dateFormat),
            ])
            ->values()
            ->all();
    }

    /**
     * 폼(글쓰기/글수정)용 경량 배열을 반환합니다.
     *
     * toArray()와 달리 권한 체크(resolveAbilities, IP, 신고 여부)를 생략하여
     * 불필요한 DB 쿼리를 방지합니다. 폼에서 필요한 필드만 포함합니다.
     *
     * @param  Request|null  $request  HTTP 요청
     * @return array<string, mixed> 변환된 배열 데이터
     */
    public function toFormArray(?Request $request = null): array
    {
        $request = $request ?? request();
        $slug = $this->getSlug($request);
        $canReceiveContent = $this->canReceiveFormContent($request, $slug);

        return [
            'id' => $this->id,
            'title' => $this->title,
            'content' => $canReceiveContent ? $this->presentContentMedia($this->content, $slug) : null,
            'content_mode' => $this->content_mode ?? 'text',
            'category' => $this->category,
            'is_notice' => (bool) $this->is_notice,
            'is_secret' => (bool) $this->is_secret,
            'parent_id' => $this->parent_id,

            // 작성자 정보
            'author' => $this->getAuthorInfo($request, includeIsGuest: true),

            // 타임스탬프
            'created_at' => $this->formatCreatedAt($this->created_at),
            'created_at_formatted' => $this->formatCreatedAtFormat(
                $this->created_at,
                g7_module_settings('sirsoft-board', 'display.date_display_format', 'standard')
            ),

            // 첨부파일 — 비밀글이면 본문과 같은 판정. 비회원 글 수정 폼은 소유 확인 없이 열리므로,
            // 비밀번호를 맞히기 전에는 상세 조회처럼 빈 목록을 준다(파일 이름·크기 비노출)
            'attachments' => $this->relationLoaded('attachments')
                ? ($canReceiveContent ? AttachmentResource::collection($this->attachments) : [])
                : null,

            // 링크 — 본문과 같은 판정(원문을 받는 사람만). 수정 폼이 id 를 실어 되돌려 보내 같은 링크의 클릭 수를 지킨다
            'links' => $this->relationLoaded('links')
                ? ($canReceiveContent
                    ? $this->links->map(fn ($link) => ['id' => $link->id, 'url' => $link->url, 'title' => $link->title])->values()->all()
                    : [])
                : [],

            // 글 추가 항목의 저장값 (항목 키 => 원값) — 본문과 같은 판정. 블라인드·삭제 글은 본문을 볼 수 있는 사람에게만 싣는다
            'post_field_values' => $canReceiveContent && $this->canReadHiddenPost($request, $slug) ? (object) $this->postFieldFormValues() : new \stdClass,

            // 비회원 작성자 항목의 저장값 — 비밀번호로 본인임을 확인한 비회원에게만. 작성자 개인정보라 본문 공개 여부와 무관하다
            'guest_field_values' => $this->guestFieldFormValues($slug),

            // 원글 정보 (답변글 수정 시)
            'parent' => $this->relationLoaded('parent') ? $this->getParentInfoForForm() : null,
        ];
    }

    /**
     * 폼 응답에 본문 원문(과 첨부 목록)을 실어도 되는지 판정합니다.
     *
     * 폼 응답은 상세 조회의 비밀 게이트를 거치지 않아, 비밀번호 없이 비회원 비밀글 수정 폼을
     * 부르거나 남의 비밀글에 답글 폼을 열면 원문이 그대로 나가던 보안 결함을 막습니다.
     * 비밀글이 아니면 그대로 싣고, 비밀글이면 상세와 같은 SecretContentGate 를 거칩니다.
     *
     * 게시판 관리 권한자(Admin: admin.manage / User: manager)는 남의 글 수정 폼을 열 수 있는
     * 사람이므로 원문을 받습니다 — 본문이 빈 채 열린 폼을 저장해 원문이 지워지지 않게 합니다.
     *
     * @param  Request  $request  HTTP 요청
     * @param  string|null  $slug  게시판 슬러그
     * @return bool 원문 제공 여부
     */
    private function canReceiveFormContent(Request $request, ?string $slug): bool
    {
        if (! $this->is_secret || self::canViewSecretForPost($this->resource, $request)) {
            return true;
        }

        if (! $slug) {
            return false;
        }

        return $this->checkBoardPermission($slug, 'admin.manage')
            || $this->checkBoardPermission($slug, 'manager', PermissionType::User);
    }

    /**
     * 블라인드·삭제 글이면 이 요청자가 내용을 볼 수 있는지 판정합니다 (그 밖의 글은 늘 참).
     *
     * 폼 본문 판정(canReceiveFormContent)은 비밀글만 본다. 사용자 화면은 블라인드·삭제 글의 폼을 열지 않지만, 관리자 화면은
     * 글쓰기 권한만으로 열리므로 글 추가 항목의 값은 상세와 같은 게이트를 한 번 더 지난다.
     *
     * @param  Request  $request  HTTP 요청
     * @param  string|null  $slug  게시판 슬러그
     * @return bool 볼 수 있으면 true
     */
    private function canReadHiddenPost(Request $request, ?string $slug): bool
    {
        if ($this->deleted_at === null && $this->status !== PostStatus::Blinded) {
            return true;
        }

        $post = $this->resolvePostModel();

        return $post !== null && app(PostContentGate::class)->canReadBody($post, $request, $slug);
    }

    // =========================================================================
    // 공통 필드 추출
    // =========================================================================

    /**
     * toArray()와 toListArray()에서 공유하는 공통 필드를 반환합니다.
     *
     * @param  Request  $request  HTTP 요청
     * @param  string|null  $slug  게시판 슬러그
     * @return array<string, mixed> 공통 필드 데이터
     */
    private function getCommonFields(Request $request, ?string $slug): array
    {
        $attachmentCount = $this->getVisibleAttachmentCount($request, $slug);

        return [
            'id' => $this->id,
            'category' => $this->category,

            // 작성자 정보
            'author' => $this->getAuthorInfo($request, includeIsGuest: true),

            // 게시글 속성
            'is_notice' => (bool) $this->is_notice,
            'is_secret' => (bool) $this->is_secret,
            'content_mode' => $this->content_mode ?? 'text',
            'is_new' => $this->isNew(),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),

            // 통계
            'view_count' => $this->view_count,
            'comment_count' => (int) ($this->comments_count ?? 0),
            'reply_count' => (int) ($this->replies_count ?? 0),
            'attachment_count' => $attachmentCount,
            'has_attachment' => $attachmentCount > 0,
            // 목록의 반응 표시는 «몇 명이 눌렀나» 한 숫자면 된다 — 유형별로 나눠 보여 줄 자리가
            // 없다. 캐시 컬럼(board_posts.reaction_counts)의 합이라 목록에서 COUNT 를 돌리지 않는다.
            // 반응을 끈 게시판에서는 키 자체를 싣지 않는다 — 캐시 컬럼을
            // 통째로 더하던 기존 식은 비활성 유형의 잔여 카운트까지 합산해 상세(0)와 어긋났다.
            ...$this->getReactionTotalForList($request),

            // 썸네일 이미지 (첫 번째 이미지 첨부파일)
            'thumbnail' => $this->getThumbnailUrlFromRelations(),

            // 계층 구조
            'parent_id' => $this->parent_id,
            'depth' => $this->depth,
            'is_reply' => $this->parent_id !== null,

            // 타임스탬프
            'created_at' => $this->formatCreatedAt($this->created_at),
            'created_at_formatted' => $this->formatCreatedAtFormat(
                $this->created_at,
                g7_module_settings('sirsoft-board', 'display.date_display_format', 'standard')
            ),

            // 소유권 정보
            // is_author: 회원 글인 경우만 본인 여부 체크 (비회원 글은 세션 검증 불가하므로 항상 false)
            'is_author' => $this->user_id !== null && $request->user()?->id === $this->user_id,
            'is_guest_post' => $this->user_id === null,
        ];
    }

    // =========================================================================
    // 헬퍼 메서드 - 데이터 추출
    // =========================================================================

    /**
     * 게시판 슬러그를 반환합니다.
     *
     * @param  Request  $request  HTTP 요청
     * @return string|null 게시판 슬러그
     */
    private function getSlug(Request $request): ?string
    {
        // route slug 우선 → board relation이 미로딩 시 lazy loading 방지
        return $request->route('slug') ?? ($this->relationLoaded('board') ? $this->board?->slug : null);
    }

    /**
     * 작성자 정보 배열을 반환합니다.
     *
     * 회원 상태별 정보:
     * - active: 전체 정보 (이름, 이메일, 아바타, 상태)
     * - inactive: 기본 정보 + "휴면" 상태
     * - blocked: 기본 정보 + "차단" 상태
     * - withdrawn: 익명화 ("탈퇴한 사용자")
     *
     * 이메일은 관리자 화면 응답과 본인 열람에만 싣는다 — 목록·상세·댓글은 인증 없이
     * 열리므로, 이메일을 그대로 실으면 회원 주소록이 응답 본문으로 수집된다.
     *
     * @param  Request  $request  HTTP 요청
     * @param  bool  $includeIsGuest  is_guest 필드 포함 여부
     * @return array<string, mixed> 작성자 정보
     */
    private function getAuthorInfo(Request $request, bool $includeIsGuest = false): array
    {
        $isGuest = $this->user_id === null;

        if ($this->user_id && $this->user) {
            $userStatus = UserStatus::tryFrom($this->user->status);
            $isWithdrawn = $userStatus === UserStatus::Withdrawn;
            $canExposeEmail = $this->canExposeMemberEmail($request, $this->user_id);

            // 이름 키에는 이 화면(사용자 화면은 게시판별 설정, 관리자 화면은 관리자 영역)의 표시 이름만 싣는다.
            // 실명은 관리자 화면 요청이고 회원 조회 권한이 있을 때만 `real_name` 으로 더한다(표시 이름과 같으면 싣지 않는다).
            $displayNames = app(BoardDisplayNames::class);
            $displayName = $displayNames->authorOf($this->resource, $displayNames->areaFor($request));

            $author = $displayNames->withRealName([
                'uuid' => $this->user->uuid,
                'name' => $displayName,
                'email' => ($isWithdrawn || ! $canExposeEmail) ? null : $this->user->email,
                'avatar' => $isWithdrawn ? null : $this->user->getAvatarUrl(),
                'status' => $this->user->status,
                'status_label' => $userStatus?->label() ?? $this->user->status,
                // 회원이 프로필을 공개했는지 — 거짓이면 이름 메뉴가 [프로필 보기]·[작성 글]을 숨긴다(코어 7.2.2)
                'profile_public' => ! $isWithdrawn && $this->user->profile_public !== false,
            ], $this->user, $displayName, $request);
        } else {
            // 비회원과 계정이 지워진 회원도 이름은 표시 이름 계산기를 거친다 — 최대 글자 수 자르기가 회원 이름과 같게 걸린다.
            $displayNames = app(BoardDisplayNames::class);
            $author = [
                'uuid' => null,
                'name' => $displayNames->authorOf($this->resource, $displayNames->areaFor($request)),
                'email' => null,
                'avatar' => null,
                'status' => null,
                'status_label' => null,
                'profile_public' => false,
            ];
        }

        if ($includeIsGuest) {
            $author['is_guest'] = $isGuest;
        }

        // 글쓴이 서명 — 조건이 하나라도 어긋나면 키를 아예 싣지 않는다(null 로 싣지 않는다).
        // 키를 빼면 화면 조건이 `author?.signature` 하나로 모인다.
        $signature = $this->authorSignatureForResponse($request);

        if ($signature !== null) {
            $author['signature'] = $signature;
        }

        return $author;
    }

    /**
     * 작성자 서명을 응답에 실을지 판정하고 글자를 반환합니다.
     *
     * 네 조건을 모두 만족해야 싣는다.
     * 1. 게시판 설정 「글쓴이 서명 보이기」(`use_signature`)가 켜짐
     * 2. 회원 항목 `signature` 가 사용 중 — 운영자가 회원 항목에서 서명을 끈 사이트에서는
     *    게시판 설정이 켜져 있어도 보이지 않는다(회원 항목 설정이 상위다)
     * 3. 회원 글(`user_id` 있음) — 비회원 글에는 서명이 없다
     * 4. 본문을 볼 수 있는 상태 — 비밀글 미검증·삭제·블라인드거나 글 읽기 권한·범위 밖이면 본문과 함께 서명도 가린다
     *
     * 답변글 모음에는 붙지 않는다 — 이 메서드는 답변글에서도 조건을 보지만, 화면이
     * 답변글 모음에 서명 블록을 그리지 않는다(제품 결정).
     *
     * @param  Request  $request  HTTP 요청
     * @return string|null 서명 글자 (싣지 않을 조건이면 null)
     */
    private function authorSignatureForResponse(Request $request): ?string
    {
        if (! $this->user_id || ! $this->user) {
            return null;
        }

        $board = $this->relationLoaded('board') ? $this->board : null;

        if ($board === null || ! $board->use_signature) {
            return null;
        }

        $signature = $this->user->signature;

        if (! is_string($signature) || trim($signature) === '') {
            return null;
        }

        // 회원 항목 활성 판정은 코어 항목 등록소를 거친다 — config 를 직접 읽으면 운영자가
        // 관리자 화면에서 끈 설정(저장된 정의)이 반영되지 않는다.
        $definition = app(FieldRegistry::class)->find('core.user', 'signature');

        if ($definition === null || ! $definition->enabled) {
            return null;
        }

        // 본문을 못 보는 상태면 서명도 보이지 않는다 — 본문과 같은 게이트를 쓴다.
        // 목록 경로(PostCollection)는 리소스가 리소스를 다시 감싸므로 `$this->resource` 가 곧 Post 가
        // 아니다 — 그대로 넘기면 타입 오류로 목록 응답 전체가 500 이 된다(실측 2026-12-03).
        $post = $this->resolvePostModel();
        $slug = $board->slug;

        if ($post === null || ! app(PostContentGate::class)->canReadBody($post, $request, $slug)) {
            return null;
        }

        // 목록 보기만 있거나 읽기 범위 밖인 글이면 서명도 글 내용이라 싣지 않는다 — 자기 글 묶음과 관리자 화면은 본문을 여는 쪽을 따른다
        if (! $this->isAdminRequest($request) && ! BoardReadGate::canOpen($board, $post)
            && ! (BoardReadGate::canRead($board) && $this->isOwnThread($post))) {
            return null;
        }

        return $signature;
    }

    /**
     * 응답에 실을 첨부 개수를 반환합니다.
     *
     * 블라인드 글의 첨부 목록·서빙은 작성자·게시판 관리자에게만 주므로, 그 밖의 사람에게는 개수도 0 으로 싣는다.
     * 개수가 남으면 목록의 클립 아이콘과 상세의 첨부 개수가 보이는데 파일은 받을 수 없다(2026-10-08 실측).
     *
     * @param  Request  $request  HTTP 요청
     * @param  string|null  $slug  게시판 슬러그
     * @return int 첨부 개수
     */
    private function getVisibleAttachmentCount(Request $request, ?string $slug): int
    {
        $count = (int) ($this->attachments_count ?? 0);

        if ($count > 0 && $this->status === PostStatus::Blinded && ! $this->canViewBlindedContent($request, $slug)) {
            return 0;
        }

        return $count;
    }

    /**
     * 썸네일 URL을 관계 로딩 상태에 따라 반환합니다.
     *
     * thumbnailAttachment(경량 hasOne) 우선, attachments(전체) fallback.
     * 첨부에서 URL 을 얻지 못한 모든 경우 본문 첫 내부 이미지 캐시
     * (content_thumbnail_url)로 폴백하고, 그것도 없으면 null (공개 이슈 #22).
     *
     * @return string|null 썸네일 URL
     */
    private function getThumbnailUrlFromRelations(): ?string
    {
        $slug = request()->route('slug') ?? ($this->relationLoaded('board') ? $this->board?->slug : null);

        // 보호 글(비밀글·블라인드 글)의 노출 판정과 URL 조립은 공유 지점에 있다
        // ({@see PostThumbnailUrl}) — 횡단 최근글 목록과 같은 규칙을 쓴다.
        // 여기서는 게이트 판정(비밀글은 SecretContentGate, 블라인드 글은 작성자·게시판 관리자)과
        // 관계 로딩 상태에 따른 대표 첨부 해석만 맡는다.
        $isBlinded = $this->status === PostStatus::Blinded;
        $protected = (bool) $this->is_secret || $isBlinded;

        $viewerMayView = (! $this->is_secret || $this->canViewSecretContent(request()))
            && (! $isBlinded || $this->canViewBlindedContent(request(), $slug));

        return PostThumbnailUrl::resolve(
            $slug,
            $protected,
            $viewerMayView,
            $this->resolveThumbnailAttachmentHash(),
            $this->content_thumbnail_url
        );
    }

    /**
     * 관계 로딩 상태에 따라 대표 이미지 첨부의 해시를 해석합니다.
     *
     * 목록용 경량 관계(thumbnailAttachment) 우선, 상세처럼 attachments 가 적재된 경우는 그 안의
     * 첫 인라인 이미지로 폴백한다. 어느 쪽도 적재되지 않았으면 추가 조회 없이 null 이다 —
     * 지연 로딩으로 N+1 을 만들지 않는다.
     *
     * @return string|null 대표 이미지 첨부 해시
     */
    private function resolveThumbnailAttachmentHash(): ?string
    {
        if ($this->relationLoaded('thumbnailAttachment') && $this->thumbnailAttachment) {
            $hash = $this->thumbnailAttachment->hash;

            return $hash !== null && $hash !== '' ? (string) $hash : null;
        }

        if (! $this->relationLoaded('attachments')) {
            return null;
        }

        $attachments = is_array($this->attachments) ? collect($this->attachments) : $this->attachments;
        $firstImage = $attachments
            ?->filter(fn ($attachment) => InlineMediaPolicy::isInlineImage($attachment?->mime_type))
            ?->first();

        $hash = $firstImage?->hash;

        return $hash !== null && $hash !== '' ? (string) $hash : null;
    }

    /**
     * 게시판 정보 배열을 반환합니다.
     *
     * @return array<string, mixed> 게시판 정보
     */
    private function getBoardInfo(): array
    {
        return [
            'id' => $this->board->id,
            'slug' => $this->board->slug,
            'name' => $this->board->getLocalizedName(),
            'type' => $this->board->type,
            'use_comment' => $this->board->use_comment,
            'use_reply' => $this->board->use_reply,
            'use_report' => $this->board->use_report,
            'use_scrap' => $this->board->use_scrap,
            'use_reaction' => $this->board->use_reaction,
            'use_comment_reaction' => $this->board->use_comment_reaction,
            'reaction_type_options' => BoardResource::reactionsEnabled($this->board)
                ? BoardResource::buildReactionTypeOptions($this->board->active_reaction_types ?? [])
                : [],
            'show_view_count' => $this->board->show_view_count,
            // 글 보기의 링크 조각·첨부 다운로드 수·파일 설명 줄 표시 조건
            'use_link' => (bool) $this->board->use_link,
            'link_count' => (int) ($this->board->link_count ?? 2),
            'show_download_count' => (bool) $this->board->show_download_count,
            'use_file_description' => (bool) $this->board->use_file_description,
            // 댓글 수 잠금 임계값 — 화면이 수정·삭제 버튼을 감추고 안내를 그릴 조건(0 = 제한 없음)
            'comment_lock_modify_count' => (int) ($this->board->comment_lock_modify_count ?? 0),
            'comment_lock_delete_count' => (int) ($this->board->comment_lock_delete_count ?? 0),
            // 글 보기 아래 목록 — 켠 게시판에서만 데이터소스를 받는다. 한 쪽 건수는 상세 묶음에 없던 값이라 함께 싣는다.
            'use_list_view' => (bool) $this->board->use_list_view,
            'per_page' => (int) ($this->board->per_page ?? 20),
            'per_page_mobile' => (int) ($this->board->per_page_mobile ?? 15),
            'max_reply_depth' => $this->board->max_reply_depth ?? g7_module_settings('sirsoft-board', 'basic_defaults.max_reply_depth', 5),
            'max_comment_depth' => $this->board->max_comment_depth ?? g7_module_settings('sirsoft-board', 'basic_defaults.max_comment_depth', 10),
            'report_types' => ReportReasonType::toArray(),
            // 글 추가 항목 — 글쓰기 칸의 계약, 목록에 보일 항목, 검색 대상 항목 (게시판 응답의 다른 모양과 같은 키)
            'post_fields' => app(PostFields::class)->formSchema($this->board),
            ...app(PostFields::class)->boardSummary($this->board),
            // 비회원 댓글 입력칸이 그릴 항목(이름, 비밀번호의 필수 여부와 게시판이 켠 항목). 로그인한 회원에게는 쓰이지 않아 싣지 않는다.
            'guest_fields' => Auth::check() ? null : app(GuestAuthorFields::class)->formPayload($this->board),
        ];
    }

    /**
     * 부모 게시글 정보를 반환합니다.
     *
     * @return array<string, mixed>|null 부모 게시글 정보
     */
    private function getParentInfo(): ?array
    {
        if (! $this->parent) {
            return null;
        }

        $parentResource = new static($this->parent);
        $parentData = $parentResource->toArray(request());

        // parent에 slug 정보 추가 (board 정보가 없을 수 있으므로 현재 게시판의 slug 사용)
        if (! isset($parentData['board'])) {
            $parentData['slug'] = $this->board?->slug ?? null;
        }

        return $parentData;
    }

    /**
     * 폼용 원글 정보를 반환합니다.
     *
     * getParentInfo()와 달리 toFormArray()를 사용하여
     * 불필요한 권한 체크(resolveAbilities 등)를 생략합니다.
     *
     * @return array|null 원글 정보 또는 null
     */
    private function getParentInfoForForm(): ?array
    {
        if (! $this->parent) {
            return null;
        }

        $parentResource = new static($this->parent);

        return $parentResource->toReplyParentFormArray(request());
    }

    /**
     * 답변 폼에 싣는 원글을 폼 배열로 반환합니다 — 사용자 화면은 글 읽기 권한·범위로 본문을 가립니다.
     *
     * 답변 진입은 쓰기·답변 권한(또는 원글 작성자 예외)만 보므로, 「답변글 작성」만 있고 「글 읽기」가 없는
     * 회원도 이 폼을 연다. 상세와 같게 본문·첨부·링크·추가 항목 값은 읽을 수 있는 사람에게만 싣는다.
     * 제목·작성자·분류·날짜는 목록에서 그 글을 볼 수 있는 사람에게만 싣고, 가렸으면 `title_hidden` 을 함께 싣는다.
     * 관리자 화면은 관리자 키로 판정한다(S10).
     *
     * @param  Request  $request  요청
     * @return array<string, mixed> 원글 폼 배열
     */
    public function toReplyParentFormArray(Request $request): array
    {
        $form = $this->toFormArray($request);

        if ($this->isAdminRequest($request)) {
            return $form;
        }

        $form['title_hidden'] = ! $this->canSeeReplyParentTitle($this->resource);
        if ($form['title_hidden']) {
            foreach (['title', 'author', 'category', 'created_at', 'created_at_formatted'] as $key) {
                $form[$key] = null;
            }
        }

        // 자기 글 묶음 안의 글은 「본인 글만」 범위에서도 싣는다 — 원글 상세의 답변 목록이 같은 본문을 보인다(D130 유지 결정)
        $board = $this->resource->board;
        if ($board !== null
            && (BoardReadGate::canOpen($board, $this->resource)
                || (BoardReadGate::canRead($board) && $this->isOwnThread($this->resource)))) {
            return $form;
        }

        $form['content'] = null;
        $form['attachments'] = $form['attachments'] === null ? null : [];
        $form['links'] = [];
        $form['post_field_values'] = new \stdClass;

        return $form;
    }

    /**
     * 사용자 수정 폼에 싣는 글을 폼 배열로 반환합니다 — 남의 글이면 글 읽기 권한·범위로 본문을 가립니다.
     *
     * 수정 폼 진입은 글쓰기 권한만 보고, 비회원 글은 소유 확인 없이(비밀번호 전에도) 열린다. 그래서 「글쓰기」만 있고
     * 「글 읽기」가 없는 사람이 남의 비회원 글 원문을 받지 않게, 상세와 같이 읽을 수 있는 사람에게만 본문·첨부·링크·
     * 추가 항목 값을 싣는다. 본인 회원 글, 비밀번호를 맞힌 비회원 작성자, 게시판 관리자(manager)는 고칠
     * 사람이라 그대로 받는다(게시판 관리 admin.manage 보유자도 — 빈 본문 저장으로 원문이 지워지지 않게). 관리자 화면은 관리자 키로 판정한다(S10).
     *
     * @param  Request  $request  요청
     * @return array<string, mixed> 수정 폼 배열
     */
    public function toEditFormArray(Request $request): array
    {
        $form = $this->toFormArray($request);

        if ($this->isAdminRequest($request) || $this->canReceiveEditFormBody()) {
            return $form;
        }

        $form['content'] = null;
        $form['attachments'] = $form['attachments'] === null ? null : [];
        $form['links'] = [];
        $form['post_field_values'] = new \stdClass;

        return $form;
    }

    /**
     * 사용자 수정 폼이 본문을 받아도 되는 사람인지 판정합니다.
     *
     * @return bool 본인 회원 글·비밀번호 확인을 마친 비회원 작성자·글 읽기(범위 포함)·게시판 관리(admin.manage·manager)면 true
     */
    private function canReceiveEditFormBody(): bool
    {
        $post = $this->resource;
        $userId = Auth::id();

        if ($post->user_id !== null && $userId !== null && (int) $post->user_id === (int) $userId) {
            return true;
        }

        if ($post->getAttributes()['password_verified'] ?? false) {
            return true;
        }

        $board = $post->board;
        if ($board === null) {
            return false;
        }

        $slug = (string) $board->slug;

        return BoardReadGate::canOpen($board, $post)
            || $this->checkBoardPermission($slug, 'admin.manage')
            || $this->checkBoardPermission($slug, 'manager', PermissionType::User);
    }

    /**
     * 본문 요약 텍스트를 반환합니다.
     *
     * HTML 모드: strip_tags로 태그 제거 후 평문 앞 N자 추출
     * 텍스트 모드: 그대로 앞 N자 추출
     *
     * @param  int  $length  최대 길이
     * @return string 본문 요약 텍스트
     */
    private function getContentPreview(int $length = 150): string
    {
        if (empty($this->content)) {
            return '';
        }

        $mode = $this->content_mode ?? 'text';
        $plain = $mode === 'html'
            ? trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($this->content))))
            : trim(preg_replace('/\s+/', ' ', $this->content));

        $preview = mb_substr($plain, 0, $length);

        return $preview.(mb_strlen($plain) > $length ? '...' : '');
    }

    /**
     * 목록용 본문 요약을 반환합니다.
     *
     * DB SUBSTRING으로 가져온 content_preview_raw가 있으면 우선 사용하고,
     * 없으면 content에서 추출합니다. (상세 페이지 등 content가 로딩된 경우)
     *
     * @param  int  $length  최대 길이
     * @return string 본문 요약 텍스트
     */
    private function getContentPreviewForList(int $length = 150): string
    {
        // DB SUBSTRING으로 가져온 raw가 있으면 우선 사용
        $raw = $this->content_preview_raw ?? null;
        if ($raw !== null) {
            $mode = $this->content_mode ?? 'text';
            $plain = $mode === 'html'
                ? trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($raw))))
                : trim(preg_replace('/\s+/', ' ', $raw));

            $preview = mb_substr($plain, 0, $length);

            return $preview.(mb_strlen($plain) > $length ? '...' : '');
        }

        // fallback: content 전체가 로딩된 경우 (상세 페이지 등)
        return $this->getContentPreview($length);
    }

    /**
     * 목록/검색용 본문 요약을 권한 정책에 따라 마스킹하여 반환합니다.
     *
     * 블라인드·비밀글은 목록 미리보기에 원문이 새지 않도록
     * 권한과 무관하게 빈 문자열을 반환합니다. 본문 자체는 상세 조회(getFilteredContent)
     * 에서 권한자(작성자 본인·관리자)에게만 노출됩니다.
     *
     * @param  int  $length  최대 길이
     * @return string 마스킹 적용된 본문 요약 (차단 시 빈 문자열)
     */
    private function getMaskedContentPreviewForList(int $length = 150): string
    {
        if ($this->status === PostStatus::Blinded || $this->is_secret) {
            return '';
        }

        return $this->getContentPreviewForList($length);
    }

    /**
     * 현재 로그인 사용자가 이 게시글을 이미 신고했는지 반환합니다.
     *
     * 비로그인 또는 board 관계 미로드 시 false 반환.
     *
     * @param  Request  $request  HTTP 요청
     * @return bool 이미 신고 여부
     */
    private function getIsAlreadyReported(Request $request): bool
    {
        $user = $request->user();
        if (! $user || ! $this->relationLoaded('board') || ! $this->board) {
            return false;
        }

        return app(ReportRepositoryInterface::class)
            ->hasUserReported($user->id, $this->board->id, 'post', $this->id);
    }

    /**
     * 로그인 사용자가 이 게시글을 스크랩했는지 여부를 반환합니다.
     *
     * 상세 버튼의 "스크랩/스크랩됨" 상태 판정에 쓰인다. 비로그인은 항상 false.
     *
     * @param  Request  $request  HTTP 요청
     * @return bool 스크랩 여부
     */
    private function getIsScraped(Request $request): bool
    {
        $user = $request->user();
        if (! $user) {
            return false;
        }

        return app(PostScrapRepositoryInterface::class)
            ->isScraped($user->id, $this->id);
    }

    /**
     * 목록용 반응 합계를 스프레드 가능한 형태로 반환합니다.
     *
     * 반응을 끈 게시판에서는 **빈 배열**을 반환해 `reaction_total` 키 자체가 응답에
     * 실리지 않게 한다(0 으로 두지 않고 키를 제거). 켜져 있으면
     * 게시판이 켠 활성 유형의 카운트만 더한다 — 유형을 비활성으로 돌린 뒤에도 캐시
     * 컬럼에는 옛 카운트가 남아 있어, 통째로 더하면 상세(활성 유형만 집계)와 어긋난다.
     *
     * @param  Request  $request  HTTP 요청 (활성 유형 id 를 요청 안에서 한 번만 계산해 둔다)
     * @return array<string, int> `reaction_total` 한 칸 또는 빈 배열
     */
    private function getReactionTotalForList(Request $request): array
    {
        $board = $this->relationLoaded('board') ? $this->board : null;

        if (! BoardResource::reactionsEnabled($board)) {
            return [];
        }

        $stored = $this->reaction_counts ?? [];
        $total = 0;

        foreach ($this->activeReactionTypeIds($request, $board) as $typeId) {
            $total += (int) ($stored[$typeId] ?? 0);
        }

        return ['reaction_total' => $total];
    }

    /**
     * 게시판이 켠 활성 반응 유형의 id 를 같은 요청 안에서 한 번만 조회해 돌려줍니다.
     *
     * 목록은 같은 게시판 글을 수십 행 그리는데, 행마다 유형 옵션을 새로 만들면 행 수만큼 유형 조회와
     * 아이콘 첨부 적재가 반복된다. 게시판 id 와 켠 유형 목록을 키로 요청 속성에 담아 두고 다시 쓴다.
     *
     * @param  Request  $request  HTTP 요청
     * @param  object  $board  게시판 모델
     * @return array<int, string> 활성 반응 유형 id 목록 (카운트 키와 같은 문자열)
     */
    private function activeReactionTypeIds(Request $request, object $board): array
    {
        $codes = $board->active_reaction_types ?? [];
        $key = 'sirsoft-board.active_reaction_type_ids.'.$board->id.':'.implode(',', $codes);

        if (! $request->attributes->has($key)) {
            $request->attributes->set($key, array_map(
                fn (array $option): string => (string) $option['id'],
                BoardResource::buildReactionTypeOptions($codes)
            ));
        }

        return $request->attributes->get($key);
    }

    /**
     * 반응 카운트를 응답용으로 반환합니다.
     *
     * 게시판이 켠(활성) 유형 전체를 키로 항상 포함하며, 저장된 카운트가 없는 유형은
     * 0 으로 채웁니다 (확정 09 — 활성 유형은 개수 0이어도 항상 노출). 키는 유형 ID.
     *
     * 반드시 stdClass(객체)로 반환한다 — 키가 정수(유형 ID)뿐이면 배열이 list 로 오인되어
     * JsonResource::resolve() 가 `[count1, count2]` 로 재인덱싱하고, 그러면 프론트가
     * `reaction_counts[유형ID]` 로 읽을 때 엉뚱한 인덱스를 읽어 개수가 항상 0/어긋난다.
     * stdClass 는 array 필터의 재인덱싱을 타지 않아 항상 `{"유형ID": 개수}` JSON 객체로 나간다.
     *
     * @return \stdClass 유형 ID => 개수 (JSON 객체)
     */
    private function getReactionCountsForResponse(): \stdClass
    {
        // 반응을 끈 게시판은 카운트를 통째로 비운다 — board 관계 로드 여부만 보던
        // 기존 판정은 «기능은 껐는데 개수는 그대로 나가는» 누출이었다.
        if (! $this->relationLoaded('board') || ! BoardResource::reactionsEnabled($this->board)) {
            return new \stdClass;
        }

        $stored = $this->reaction_counts ?? [];
        $options = BoardResource::buildReactionTypeOptions($this->board->active_reaction_types ?? []);

        $counts = [];
        foreach ($options as $option) {
            $key = (string) $option['id'];
            $counts[$key] = (int) ($stored[$key] ?? 0);
        }

        return (object) $counts;
    }

    /**
     * 로그인 사용자가 이 게시글에 남긴 반응 유형 ID 를 반환합니다.
     *
     * 로그인 사용자 + board 관계 로드 시에만 조회하며, 반응이 없으면 null 을 반환합니다.
     *
     * @param  Request  $request  HTTP 요청
     * @return int|null 내가 누른 반응 유형 ID (없으면 null)
     */
    private function getMyReactionTypeId(Request $request): ?int
    {
        $user = $request->user();
        if (! $user || ! $this->relationLoaded('board') || ! BoardResource::reactionsEnabled($this->board)) {
            return null;
        }

        $reaction = app(ReactionRepositoryInterface::class)
            ->findByUserAndTarget($user->id, 'post', $this->id);

        return $reaction?->reaction_type_id;
    }

    // =========================================================================
    // 상세 페이지 전용: 조건부 필드 메서드
    // =========================================================================

    /**
     * 답변글 목록에 이 글의 게시판 관계를 심어 돌려줍니다.
     *
     * 답변글은 정의상 같은 게시판의 글이라, 부모가 이미 읽어 둔 게시판을 그대로 꽂으면
     * 쿼리가 늘지 않습니다. 심지 않으면 답변글마다 게시판을 lazy-load 하거나(N+1),
     * 게시판을 못 보아 작성자 줄의 IP 가 조용히 빠집니다.
     *
     * @return mixed 답변글 컬렉션
     */
    private function repliesWithBoard(): mixed
    {
        $replies = $this->replies;

        if (! $this->relationLoaded('board') || ! is_iterable($replies)) {
            return $replies;
        }

        $board = $this->board;

        foreach ($replies as $reply) {
            if ($reply instanceof Post && ! $reply->relationLoaded('board')) {
                $reply->setRelation('board', $board);
            }
        }

        return $replies;
    }

    /**
     * IP 주소를 권한·게시판 설정에 따라 반환합니다.
     *
     * 관리 권한자(admin.manage)는 원본을, 게시판이 「글쓴이 IP 보이기」를 켜고 이 자리가
     * 대상에 들어가면 가려진 값을, 아니면 null 을 봅니다. 판정은 댓글과 **같은 자리**
     * ([BoardIpView](modules/_bundled/sirsoft-board/src/Support/BoardIpView.php))를 지납니다 —
     * 종전에는 글과 댓글에 판정이 따로 있어 한쪽만 고치면 다른 쪽이 조용히 어긋났습니다.
     *
     * 대상 키는 원글이면 `post`, 답변글(depth > 0)이면 `reply` 입니다.
     *
     * @param  string|null  $slug  게시판 슬러그
     * @return string|null 보일 IP 주소
     */
    private function getIpAddressForResponse(?string $slug): ?string
    {
        if (! $slug) {
            return null;
        }

        $target = ((int) ($this->depth ?? 0)) > 0
            ? BoardIpView::TARGET_REPLY
            : BoardIpView::TARGET_POST;

        return BoardIpView::visibleFor(
            $this->relationLoaded('board') ? $this->board : null,
            $this->ip_address,
            $target,
            $this->checkBoardPermission($slug, 'admin.manage')
        );
    }

    /**
     * 비회원 작성자가 낸 항목 값을 권한에 따라 반환합니다. (admin.manage 권한 보유자만)
     *
     * 관리자 글 상세 컨트롤러가 `guest_field_values_preloaded` 로 미리 읽어 둔 경우에만 싣는다(사용자 화면 응답에는 없다).
     * 개인정보(이메일 등)라 IP 주소와 같은 권한 기준을 쓴다.
     *
     * @param  string|null  $slug  게시판 슬러그
     * @return array<int, array{key: string, label: string, value: mixed, display_value: string|null}>|null 항목 값 목록 (권한이 없거나 읽지 않았으면 null)
     */
    private function getGuestFieldValuesForResponse(?string $slug): ?array
    {
        if (! array_key_exists('guest_field_values_preloaded', $this->resource->getAttributes())) {
            return null;
        }
        if (! $slug || ! $this->checkBoardPermission($slug, 'admin.manage')) {
            return null;
        }

        $values = $this->resource->getAttributes()['guest_field_values_preloaded'];

        return is_array($values) ? $values : [];
    }

    /**
     * 처리 이력(action_logs)을 권한에 따라 반환합니다. (admin.manage 권한 보유자만)
     *
     * 블라인드/복원/삭제 사유·처리자명·처리일을 노출하되, 민감 필드(admin_id, ip_address)는
     * 제외합니다. 비권한자에게는 null 을 반환하여 사유가 누출되지 않도록 합니다.
     *
     * @param  string|null  $slug  게시판 슬러그
     * @return array<int, array<string, mixed>>|null 표시용 처리 이력 목록
     */
    private function getActionLogsForResponse(?string $slug): ?array
    {
        if (! $slug || ! $this->checkBoardPermission($slug, 'admin.manage')) {
            return null;
        }

        $logs = $this->action_logs ?? [];

        // 처리 시각은 naive UTC 문자열로 저장된다(PostService·CommentService) — 보는 사람 시간대로 바꿔 내보낸다.
        return array_map(fn (array $log): array => [
            'action' => $log['action'] ?? null,
            'reason' => $log['reason'] ?? null,
            'admin_name' => $log['admin_name'] ?? null,
            'created_at' => ! empty($log['created_at'])
                ? $this->formatDateTimeStringForUser(Carbon::parse($log['created_at'], 'UTC'))
                : null,
        ], $logs);
    }

    /**
     * 첨부파일을 권한에 따라 반환합니다. (비밀글 열람 권한 체크)
     *
     * @param  Request  $request  HTTP 요청
     * @param  string|null  $slug  게시판 슬러그
     * @return mixed 첨부파일 리소스 컬렉션 또는 null
     */
    private function getAttachmentsForResponse(Request $request, ?string $slug): mixed
    {
        if (! $this->relationLoaded('attachments')) {
            return null;
        }

        // 비밀글·삭제글 첨부는 무서명 preview 가 서빙 게이트에 차단되므로,
        // 이 직렬화(게이트 통과가 확인된 응답)에 한해 <img> 렌더 가능한
        // 한시 서명 preview URL 을 발급한다. 정상글은 무서명 공개 URL 유지.
        // 블라인드 글도 서빙 게이트가 무서명 preview 를 막으므로(작성자·관리자만) 같은 방식으로 서명한다.
        $signedPreviewSlug = ($this->deleted_at || $this->is_secret || $this->status === PostStatus::Blinded)
            ? ($slug ?? $this->getSlug($request))
            : null;

        // 삭제된 게시글: 관리 권한자가 아니면 첨부 목록 미노출.
        // 단, 게시글 삭제로 함께 숨겨진(cascade) 첨부는 사용자가 직접 지운 것이 아니므로
        // 글을 볼 수 있는 사람에게는 노출한다 (cascade 댓글 노출과 일관).
        if ($this->deleted_at && ! $this->canViewDeletedContent($request, $slug)) {
            $cascadeAttachments = $this->attachments->filter(
                fn ($attachment) => $attachment->deleted_at !== null
                    && $attachment->trigger_type === TriggerType::Cascade->value
            )->values();

            return AttachmentResource::collectionFor($cascadeAttachments, $signedPreviewSlug);
        }

        // 블라인드 글: 본문처럼 첨부 목록도 작성자·게시판 관리자에게만 (화면이 첨부 영역을 숨겨도 응답에는
        // 내려받기 주소가 실려 있었다 — 2026-10-07 실측)
        if ($this->status === PostStatus::Blinded && ! $this->canViewBlindedContent($request, $slug)) {
            return [];
        }

        if ($this->is_secret && ! $this->canViewSecretContent($request, $slug)) {
            return [];
        }

        return AttachmentResource::collectionFor($this->attachments, $signedPreviewSlug);
    }

    /**
     * 글 추가 항목 값을 본문과 같은 게이트를 거쳐 반환합니다 (상세).
     *
     * 답변글 모음과 원글도 같은 응답에 값을 싣는다. 글마다 따로 읽지 않게 관계로 실린 글의 값을 여기서 한 번에 읽어 둔다.
     *
     * @param  Request  $request  HTTP 요청
     * @param  string|null  $slug  게시판 슬러그
     * @return array<int, array{key: string, label: string, type: string, value: mixed, display_value: string|null}> 값이 있는 항목 (볼 수 없으면 빈 배열)
     */
    private function getExtraFieldsForResponse(Request $request, ?string $slug): array
    {
        $post = $this->resolvePostModel();
        if ($post === null) {
            return [];
        }

        if (! self::hasPreloadedExtraFields($post)) {
            $related = [$post];
            if ($post->relationLoaded('replies') && is_iterable($post->replies)) {
                array_push($related, ...$post->replies);
            }
            if ($post->relationLoaded('parent') && $post->parent instanceof Post) {
                $related[] = $post->parent;
            }
            self::preloadExtraFields($related, (int) $post->board_id);
        }

        return app(PostContentGate::class)->canReadBody($post, $request, $slug)
            ? app(PostFields::class)->presentFiles($post->getAttributes()['extra_fields_preloaded'], $this->signedFieldPreviewSlug($post, $slug ?? $this->getSlug($request)))
            : [];
    }

    /**
     * 목록에 보일 글 추가 항목 값을 반환합니다.
     *
     * 비밀글, 블라인드, 삭제 글은 본문을 볼 수 있는 사람에게만 값이 보인다.
     *
     * @param  Request  $request  HTTP 요청
     * @param  string|null  $slug  게시판 슬러그
     * @return array<int, array{key: string, label: string, display_value: string|null}> 목록 표시 항목의 값
     */
    private function getExtraFieldsForList(Request $request, ?string $slug): array
    {
        $post = $this->resolvePostModel();
        $rows = $post !== null && self::hasPreloadedExtraFields($post) ? $post->getAttributes()['extra_fields_preloaded'] : [];

        // 값이 없으면 비밀글 열람 판정까지 가지 않는다
        if ($rows === [] || ! app(PostContentGate::class)->canReadBody($post, $request, $slug)) {
            return [];
        }

        return array_map(fn (array $row) => ['key' => $row['key'], 'label' => $row['label'], 'display_value' => $row['display_value']], $rows);
    }

    /**
     * 글 여럿의 글 추가 항목 값을 한 번에 읽어 글마다 실어 둡니다 (값 조회 쿼리 한 번).
     *
     * @param  iterable<int, mixed>  $posts  한 게시판의 글 목록
     * @param  int  $boardId  게시판 ID
     * @param  bool  $listOnly  목록 표시 항목만 읽을지 여부
     * @return void 반환값 없음
     */
    public static function preloadExtraFields(iterable $posts, int $boardId, bool $listOnly = false): void
    {
        $posts = collect($posts)
            ->map(fn ($post) => $post instanceof JsonResource ? $post->resource : $post)
            ->filter(fn ($post) => $post instanceof Post)
            ->values();
        $values = app(PostFields::class)->valuesFor($posts, $boardId, $listOnly);

        foreach ($posts as $post) {
            $post->extra_fields_preloaded = $values[$post->getKey()] ?? [];
        }
    }

    /**
     * 글 추가 항목 값을 이미 읽어 두었는지 반환합니다.
     *
     * @param  Post  $post  글
     * @return bool 읽어 두었으면 true
     */
    private static function hasPreloadedExtraFields(Post $post): bool
    {
        return is_array($post->getAttributes()['extra_fields_preloaded'] ?? null);
    }

    /**
     * 수정 폼이 채울 글 추가 항목의 저장값을 반환합니다.
     *
     * @return array<string, mixed> 항목 키 => 원값
     */
    private function postFieldFormValues(): array
    {
        $post = $this->resolvePostModel();

        return $post === null ? [] : app(PostFields::class)->formValues($post, $this->signedFieldPreviewSlug($post, $post->board?->slug));
    }

    /**
     * 항목 이미지의 미리보기 주소에 서명이 필요한 글이면 게시판 슬러그를 반환합니다 (첨부와 같은 기준).
     *
     * @param  Post  $post  글
     * @param  string|null  $slug  게시판 슬러그
     * @return string|null 서명할 게시판 슬러그 (공개 글이면 null)
     */
    private function signedFieldPreviewSlug(Post $post, ?string $slug): ?string
    {
        return $post->deleted_at || $post->is_secret || $post->status === PostStatus::Blinded ? $slug : null;
    }

    /**
     * 수정 폼이 채울 비회원 작성자 항목의 저장값을 반환합니다.
     *
     * 비밀번호(또는 확인 토큰)로 본인임을 확인한 요청에만 싣는다. 게시판 관리 권한자는 남의 작성자 정보를 고치지 않으므로
     * 싣지 않는다(수정 요청도 관리 권한자의 값은 받지 않는다).
     *
     * @param  string|null  $slug  게시판 슬러그
     * @return object|null 항목 키 => 원값 (고칠 수 없는 사람이면 null)
     */
    private function guestFieldFormValues(?string $slug): ?object
    {
        $post = $this->resolvePostModel();
        if ($post === null
            || $post->user_id !== null
            || ! ($post->getAttributes()['password_verified'] ?? false)
            || ! $slug
            || $this->hasBoardManagePermission($slug)
            || $post->board === null) {
            return null;
        }

        return (object) app(GuestAuthorFields::class)->formValues($post, $post->board, GuestAuthorFields::SURFACE_POST);
    }

    /**
     * 링크 목록을 권한에 따라 반환합니다.
     *
     * 게시판 링크 사용이 꺼졌거나(저장된 링크는 지우지 않고 보이지만 않는다, S14), 본문을 볼 수 없으면(삭제·블라인드·
     * 잠긴 비밀글 — PostContentGate, 본문과 같은 판정) 빈 배열. 표시 이름이 비면 주소를 보인다(display_text).
     *
     * @param  Request  $request  HTTP 요청
     * @param  string|null  $slug  게시판 슬러그
     * @return array<int, array<string, mixed>> 링크 목록
     */
    private function getLinksForResponse(Request $request, ?string $slug): array
    {
        if (! $this->relationLoaded('links')) {
            return [];
        }

        $board = $this->relationLoaded('board') ? $this->board : null;
        if (! $board || ! $board->use_link) {
            return [];
        }

        $post = $this->resolvePostModel();
        if ($post === null || ! app(PostContentGate::class)->canReadBody($post, $request, $slug)) {
            return [];
        }

        return $this->links->map(fn ($link) => [
            'id' => $link->id,
            'url' => $link->url,
            'title' => $link->title,
            'display_text' => $link->displayText(),
            'click_count' => (int) $link->click_count,
        ])->values()->all();
    }

    // =========================================================================
    // 권한 관련 메서드
    // =========================================================================

    /**
     * 소유자 필드명을 반환합니다.
     *
     * @return string|null 소유자 필드명
     */
    protected function ownerField(): ?string
    {
        return 'user_id';
    }

    /**
     * 게시글 권한을 통합 can_* 키로 반환합니다.
     *
     * Admin/User 페이지별로 동일한 키를 사용하되,
     * 실제 체크하는 permission identifier는 컨텍스트에 따라 다릅니다.
     *
     * 참고: 목록에서는 이 메서드가 호출되지 않습니다.
     * 목록의 권한은 PostCollection::getBoardPermissions()에서 컬렉션 레벨로 제공됩니다.
     *
     * @param  Request  $request  HTTP 요청
     * @return array<string, bool> 통합 권한 정보
     */
    protected function resolveAbilities(Request $request): array
    {
        $slug = $this->getSlug($request);
        if (! $slug) {
            return [];
        }

        // 이 권한 맵은 게시글이 아니라 (게시판, 화면 종류, 사용자) 로만 정해진다.
        // 상세 화면의 답글 트리는 같은 게시판의 게시글을 N개 직렬화하므로, 메모가 없으면
        // 같은 답을 노드 수만큼 다시 만든다. 캐시는 요청 인스턴스에 두어 요청 단위로 격리된다.
        $isAdminRequest = $this->isAdminRequest($request);
        $cacheKey = $slug.'|'.($isAdminRequest ? 'admin' : 'user').'|'.(Auth::id() ?? 'guest');
        $cache = $request->attributes->get(BoardPermissionCacheKeys::ABILITIES, []);

        if (isset($cache[$cacheKey])) {
            return $this->withPostScopedAbilities($cache[$cacheKey], $slug, $isAdminRequest);
        }

        $abilities = $this->buildAbilities($slug, $isAdminRequest);

        $cache[$cacheKey] = $abilities;
        $request->attributes->set(BoardPermissionCacheKeys::ABILITIES, $cache);

        return $this->withPostScopedAbilities($abilities, $slug, $isAdminRequest);
    }

    /**
     * 게시판 단위 권한 맵에 이 글에만 해당하는 값을 얹습니다.
     *
     * 답변 권한(can_write_reply)은 회원인 원글 작성자 예외(D4·S11)가 글 묶음마다 달라 캐시된 게시판 값에 덮는다.
     * can_modify 는 자기 글의 [수정]·[삭제] 를 열 권한이다 — 글쓰기 권한이거나, 답변글이면 답변 권한(서버의 수정·삭제 판정과 같다).
     * can_open 은 이 글의 상세를 글 읽기 권한과 범위로 열 수 있는지다 — 원글 상세의 답변 목록이 열 수 없는 답변을 가려낸다.
     *
     * @param  array<string, bool>  $abilities  게시판 단위 권한 맵
     * @param  string  $slug  게시판 슬러그
     * @param  bool  $isAdminRequest  관리자 화면 요청 여부
     * @return array<string, bool> 이 글의 권한 맵
     */
    private function withPostScopedAbilities(array $abilities, string $slug, bool $isAdminRequest): array
    {
        if ($isAdminRequest) {
            return $abilities;
        }

        $post = $this->resolvePostModel();

        if (empty($abilities['can_write_reply']) && $post !== null && Auth::check()) {
            $abilities['can_write_reply'] = $this->canWriteReplyTo($slug, $post);
        }

        $abilities['can_modify'] = ! empty($abilities['can_write'])
            || ($post?->parent_id !== null && ! empty($abilities['can_write_reply']));
        $abilities['can_open'] = ! empty($abilities['can_read'])
            && ($post === null || ! Auth::check() || PermissionHelper::checkScopeAccess($post, "sirsoft-board.{$slug}.posts.read"));

        return $abilities;
    }

    /**
     * 게시판 권한 맵을 실제로 해석합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  bool  $isAdminRequest  관리자 화면 요청 여부
     * @return array<string, bool> 통합 권한 정보
     */
    private function buildAbilities(string $slug, bool $isAdminRequest): array
    {
        $permissionMap = $isAdminRequest
            ? [
                'can_read' => "sirsoft-board.{$slug}.admin.posts.read",
                'can_write' => "sirsoft-board.{$slug}.admin.posts.write",
                'can_read_secret' => "sirsoft-board.{$slug}.admin.posts.read-secret",
                'can_read_comments' => "sirsoft-board.{$slug}.admin.comments.read",
                'can_write_comments' => "sirsoft-board.{$slug}.admin.comments.write",
                'can_upload' => "sirsoft-board.{$slug}.admin.attachments.upload",
                'can_download' => "sirsoft-board.{$slug}.admin.attachments.download",
                'can_manage' => "sirsoft-board.{$slug}.admin.manage",
            ]
            : [
                'can_list' => "sirsoft-board.{$slug}.posts.list",
                'can_read' => "sirsoft-board.{$slug}.posts.read",
                'can_write' => "sirsoft-board.{$slug}.posts.write",
                'can_write_reply' => "sirsoft-board.{$slug}.posts.write-reply",
                'can_read_secret' => "sirsoft-board.{$slug}.posts.read-secret",
                'can_read_comments' => "sirsoft-board.{$slug}.comments.read",
                'can_write_comments' => "sirsoft-board.{$slug}.comments.write",
                'can_upload' => "sirsoft-board.{$slug}.attachments.upload",
                'can_download' => "sirsoft-board.{$slug}.attachments.download",
                'can_manage' => "sirsoft-board.{$slug}.manager",
            ];

        $abilities = collect($permissionMap)
            ->mapWithKeys(fn (string $identifier, string $key) => [
                $key => $this->checkPermissionByIdentifier($identifier),
            ])
            ->toArray();

        // 관리자 화면은 목록·읽기가 같은 관리자 권한이고, 답변은 관리자 글쓰기 권한이다(S10)
        if ($isAdminRequest) {
            $abilities['can_list'] = $abilities['can_read'];
            $abilities['can_write_reply'] = $abilities['can_write'];
        }

        // 편집기 선택 게이트 — 저장 요청의 422 판정(canUseHtml)과 같은 값(D5·S10)
        $abilities['can_use_html'] = $this->canUseHtml($slug, $isAdminRequest);

        // 유저 상세 화면에서만: 관리자 게시판 화면 진입 게이트(Admin 타입 admin.manage).
        // Admin 요청에서는 can_manage 가 이미 admin.manage 이므로 중복 노출 불필요.
        if (! $isAdminRequest) {
            // 관리자 게시판 화면의 레이아웃 권한(sirsoft-board.boards.read)도 있어야 링크가 열린다 — 관리 권한만으로는 눌러도 403
            $abilities['can_access_admin'] = $this->checkPermissionByIdentifier("sirsoft-board.{$slug}.admin.manage")
                && $this->checkModulePermission('boards', 'read');
        }

        return $abilities;
    }

    /**
     * 비밀글 내용 열람 가능 여부를 확인합니다.
     *
     * 열람 가능 조건은 SecretContentGate::canView() 가 SSoT 다 — 작성자, 비밀번호 검증(플래그·열람 토큰 grant),
     * 비밀글 읽기 권한(역할 범위 적용), 게시판 관리자, 스레드 경로 규칙(게시판 설정 secret_reply_visibility).
     *
     * @param  Request  $request  HTTP 요청
     * @param  string|null  $slug  게시판 슬러그 (getSlug 중복 호출 방지)
     * @return bool 열람 가능 여부
     */
    private function canViewSecretContent(Request $request, ?string $slug = null): bool
    {
        $post = $this->resolvePostModel();

        if ($post === null) {
            // 원본 모델을 확인할 수 없으면 열람 불가로 판정한다 (fail-closed)
            return false;
        }

        // 판정 규칙은 SecretContentGate(SSoT)에 있다 — 리스너·댓글 경로와 규칙을 공유해
        // 드리프트를 방지한다. PostContentGate 도 같은 판정에 위임한다.
        return app(PostContentGate::class)->canViewSecret($post, $request);
    }

    /**
     * 본문이 가려진 답변을 스레드 조상의 비밀번호로 열 수 있는지 판정합니다.
     *
     * 답변 주소로 바로 들어온 비회원에게 「로그인 후 확인」 대신 원글 비밀번호 폼을 보여 줄지 정한다.
     * 어떤 조상인지(ID)는 싣지 않는다 — 제목은 원래 공개라 1비트 외 추가 노출이 없다.
     *
     * @param  Request  $request  HTTP 요청
     * @return bool 스레드 비밀번호 폼을 보여 줄지 여부
     */
    private function isThreadPasswordAvailable(Request $request): bool
    {
        $post = $this->resolvePostModel();

        if ($post === null || ! $post->parent_id || ! $post->is_secret || $post->deleted_at !== null) {
            return false;
        }

        if ($this->canViewSecretContent($request)) {
            return false;
        }

        return app(SecretThreadAccess::class)->hasGuestPasswordAncestor($post, $request);
    }

    /**
     * 비밀 조상 때문에 이 글에 답변을 달 수 없는지 판정합니다.
     *
     * 하위 쓰기(canWriteChild)는 통과하는데 답변 가드(canWriteReply)가 막는 경우 true — 화면이
     * 404 가 날 답변 버튼을 미리 숨긴다. 원글(조상 없음)은 항상 false 다.
     *
     * @param  Request  $request  HTTP 요청
     * @return bool 답변이 비밀 조상 때문에 막히면 true
     */
    private function isReplyLockedBySecretAncestor(Request $request): bool
    {
        $post = $this->resolvePostModel();

        if ($post === null || ! $post->parent_id) {
            return false;
        }

        $gate = app(SecretContentGate::class);

        return $gate->canWriteChild($post, $request) && ! $gate->canWriteReply($post, $request);
    }

    /**
     * 감싸인 원본 게시글 모델을 반환합니다.
     *
     * 컬렉션 경로에서는 리소스가 다시 리소스를 감싸고 있을 수 있어, $this->resource 가
     * 곧 Post 라고 가정하면 타입 오류로 응답 전체가 실패합니다.
     *
     * @return Post|null 원본 게시글 모델 (해석 불가 시 null)
     */
    private function resolvePostModel(): ?Post
    {
        $candidate = $this->resource;

        while ($candidate instanceof JsonResource) {
            $candidate = $candidate->resource;
        }

        return $candidate instanceof Post ? $candidate : null;
    }

    /**
     * 주어진 게시글의 비밀 원문 열람 권한을 판정합니다 (SSoT 진입점).
     *
     * PostResource 외 경로(이커머스 문의 연동 훅, 댓글 목록/리소스, 첨부 서빙)가
     * 동일 규칙으로 서버측 마스킹을 수행하도록 공유합니다.
     *
     * @param  Post  $post  대상 게시글
     * @param  Request|null  $request  HTTP 요청 (미지정 시 현재 요청)
     * @return bool 열람 가능 여부
     */
    public static function canViewSecretForPost(Post $post, ?Request $request = null): bool
    {
        return app(SecretContentGate::class)->canView($post, $request);
    }

    // =========================================================================
    // 콘텐츠 필터링 메서드 (상세 페이지 전용)
    // =========================================================================

    /**
     * 권한에 따라 필터링된 제목을 반환합니다.
     *
     * @param  Request  $request  현재 요청
     * @param  string|null  $slug  게시판 슬러그
     * @return string 필터링된 제목
     */
    private function getFilteredTitle(Request $request, ?string $slug): string
    {
        // 삭제된 게시글: 관리 권한(manager/admin.manage)이 없으면 제목 숨김
        if ($this->deleted_at && ! $this->canViewDeletedContent($request, $slug)) {
            return __('sirsoft-board::messages.post.deleted_post_title');
        }

        return $this->title;
    }

    /**
     * 본문의 본문 미디어 정식 주소를 서명 주소로 바꿉니다 — HTML 모드 본문만.
     *
     * 본문을 받을 자격(비밀·블라인드·삭제 게이트)을 통과한 뒤의 값에만 부른다. 서명은 그 자격의 위임이라, `<img>`·`<video>` 가
     * 인증 헤더 없이도 비밀글 본문 미디어를 받는다.
     *
     * @param  string|null  $content  게이트를 통과한 본문
     * @param  string|null  $slug  게시판 슬러그
     * @return string|null 서명 주소로 바꾼 본문
     */
    private function presentContentMedia(?string $content, ?string $slug): ?string
    {
        if ($content === null || $slug === null || $slug === '' || ($this->content_mode ?? 'text') !== 'html') {
            return $content;
        }

        // 서명은 이 글 소유 본문 미디어만 — 다른 글의 해시는 원본 글의 게이트를 따른다
        return app(PostContentMediaService::class)->presentContent($content, $slug, $this->resource instanceof Post ? $this->resource : null);
    }

    /**
     * 필터링된 내용을 반환합니다 (삭제글·블라인드·비밀글 게이트).
     *
     * @param  Request  $request  HTTP 요청
     * @param  string|null  $slug  게시판 슬러그
     * @return string|null 필터링된 내용
     */
    private function getFilteredContent(Request $request, ?string $slug): ?string
    {
        // 삭제된 게시글: 관리 권한(manager/admin.manage)이 없으면 내용 숨김
        if ($this->deleted_at && ! $this->canViewDeletedContent($request, $slug)) {
            return __('sirsoft-board::messages.post.deleted_post_content');
        }

        // 블라인드 게시글: 원문 열람 권한(관리자 또는 작성자 본인)이 없으면 content를 null로 반환
        // - 목록 제목·블라인드 안내·사유 문구는 그대로 노출하되, 원문만 권한자 한정
        // - null 반환 시 프론트의 '원글 보기' 버튼이 자동으로 미노출됨
        if ($this->status === PostStatus::Blinded && ! $this->canViewBlindedContent($request, $slug)) {
            return null;
        }

        // 비밀글: 권한 없으면 content를 null로 반환
        // - is_secret = true인 경우에만 검증 필요
        // - 일반글(is_secret = false)은 비밀번호 유무와 관계없이 공개
        if ($this->is_secret && ! $this->canViewSecretContent($request, $slug)) {
            return null;
        }

        return $this->content;
    }

    /**
     * 블라인드 게시글 원문 열람 가능 여부를 확인합니다.
     *
     * 열람 가능 조건 (OR):
     * 1. 작성자 본인 (회원 게시글 — 비회원 글은 본인 판정 불가)
     * 2. 게시판 관리자 (Admin: admin.manage / User: manager)
     *
     * 비밀글(canViewSecretContent)과 달리 비밀번호 검증·posts.read-secret 은 인정하지 않습니다.
     * (블라인드는 운영 제재이므로 비밀번호로 해제되지 않음)
     *
     * @param  Request  $request  HTTP 요청
     * @param  string|null  $slug  게시판 슬러그
     * @return bool 원문 열람 가능 여부
     */
    private function canViewBlindedContent(Request $request, ?string $slug): bool
    {
        // 판정 규칙은 PostContentGate(SSoT)에 있다 — 링크 직렬화·링크 클릭 API·조회수가 같은 판정을 쓴다
        return app(PostContentGate::class)->canViewBlinded($this->user_id ? (int) $this->user_id : null, $request, $slug);
    }

    /**
     * 삭제된 게시글 원문(제목/본문) 열람 가능 여부를 확인합니다.
     *
     * 열람 가능 조건: 게시판 관리자 (Admin: admin.manage / User: manager).
     * 블라인드(canViewBlindedContent)와 달리 작성자 본인은 인정하지 않습니다.
     * 삭제된 게시글은 상세 진입 가드(PostController::show)에서 이미 manager 만
     * 허용하므로(작성자 본인은 404), 필터 권한도 동일하게 권한자 한정으로 맞춥니다.
     *
     * @param  Request  $request  HTTP 요청
     * @param  string|null  $slug  게시판 슬러그
     * @return bool 원문 열람 가능 여부
     */
    private function canViewDeletedContent(Request $request, ?string $slug): bool
    {
        // 판정 규칙은 PostContentGate(SSoT)에 있다
        return app(PostContentGate::class)->canViewDeleted($request, $slug);
    }
}
