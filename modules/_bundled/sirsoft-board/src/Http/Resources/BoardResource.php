<?php

namespace Modules\Sirsoft\Board\Http\Resources;

use App\Helpers\PermissionHelper;
use App\Http\Resources\BaseApiResource;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\ContentMedia\ContentMediaPolicyRules;
use App\Support\GuestRoleResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Board\DisplayName\BoardDisplayNames;
use Modules\Sirsoft\Board\Enums\BoardOrderBy;
use Modules\Sirsoft\Board\Enums\OrderDirection;
use Modules\Sirsoft\Board\Fields\PostFields;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Repositories\Contracts\ReactionTypeRepositoryInterface;
use Modules\Sirsoft\Board\Services\BoardCopyService;
use Modules\Sirsoft\Board\Services\PostContentMediaService;
use Modules\Sirsoft\Board\Support\BoardFeedUrl;
use Modules\Sirsoft\Board\Support\BoardGroupAccess;
use Modules\Sirsoft\Board\Traits\ChecksBoardPermission;

/**
 * 게시판 API 리소스
 *
 * 게시판 정보를 API 응답 형식으로 변환합니다.
 */
class BoardResource extends BaseApiResource
{
    use ChecksBoardPermission;

    /**
     * 게시판 상세 정보를 배열로 변환합니다 (관리자용 전체 정보).
     *
     * 관리자 페이지에서 사용하는 모든 게시판 정보를 포함합니다.
     * FormData 요청 시 원본 다국어 배열을 반환합니다.
     *
     * @param  Request  $request  HTTP 요청
     * @return array<string, mixed> 변환된 배열 데이터
     */
    public function toArray(Request $request): array
    {
        $isFormRequest = $this->isFormRequest($request);

        return [
            // 기본 정보
            'id' => $this->id,
            'name' => $isFormRequest ? $this->name : $this->getLocalizedName(),
            'slug' => $this->slug,
            'is_active' => $this->is_active,
            'display_order' => (int) $this->display_order,
            'type' => $this->type,
            // 소속 그룹 (1.3.3) — 관리자 폼은 board_group_id 를 select 값으로 쓴다
            'board_group_id' => $this->resource instanceof Board ? $this->resource->board_group_id : null,
            'group' => $this->adminGroupArray(),
            'description' => $isFormRequest ? $this->description : $this->getLocalizedDescription(),
            // 하단 내용 — 설명과 같은 규칙. 폼 요청은 다국어 원본, 그 밖에는 현 언어 글자
            'content_tail' => $isFormRequest ? $this->content_tail : $this->getLocalizedContentTail(),

            // 페이지네이션 설정
            'per_page' => $this->per_page,
            'per_page_mobile' => $this->per_page_mobile,
            ...$this->orderForResponse(),
            // 게시판 설정 소항목 — 관리자 폼이 네 탭(기본·글·목록·양식)에서 읽는 값
            'use_list_view' => (bool) $this->use_list_view,
            'reply_order' => $this->reply_order,
            'comment_lock_modify_count' => (int) ($this->comment_lock_modify_count ?? 0),
            'comment_lock_delete_count' => (int) ($this->comment_lock_delete_count ?? 0),
            'use_signature' => (bool) $this->use_signature,
            'use_ip_view' => (bool) $this->use_ip_view,
            'ip_view_mask_octets' => (int) ($this->ip_view_mask_octets ?? 2),
            'ip_view_targets' => $this->resource instanceof Board
                ? $this->resource->ipViewTargets()
                : ($this->ip_view_targets ?? ['post', 'reply', 'comment']),
            'use_search' => (bool) $this->use_search,
            'show_relocation_history' => (bool) $this->show_relocation_history,
            'allow_post_template_choice' => (bool) $this->allow_post_template_choice,

            // 분류
            'categories' => $this->categories ?? [],

            // 기능 설정
            'show_view_count' => $this->show_view_count,
            'secret_mode' => $this->secret_mode,
            'use_comment' => $this->use_comment,
            'use_reply' => $this->use_reply,
            'max_reply_depth' => $this->max_reply_depth,
            'reply_delete_policy' => $this->reply_delete_policy,
            'secret_reply_visibility' => $this->secret_reply_visibility,
            'new_secret_visibility' => $this->new_secret_visibility,
            'use_rss' => $this->use_rss,
            'rss_include_content' => $this->rss_include_content,
            'rss_item_count' => $this->rss_item_count,
            'rss_content_length' => $this->rss_content_length,
            // 피드 주소는 **켜진 게시판에서만** 싣는다 — 화면은 이 값의 유무만 보고 안내를 그린다.
            // 꺼진 게시판에 주소를 실으면 화면이 「설정은 꺼졌지만 주소는 있다」를 판정해야 한다.
            'rss_url' => $this->use_rss ? BoardFeedUrl::board($this->slug) : null,
            'use_report' => $this->use_report,
            'use_scrap' => $this->use_scrap,
            'use_reaction' => $this->use_reaction,
            'use_comment_reaction' => $this->use_comment_reaction,
            // 설정 원본(active_reaction_types)은 관리자 폼이 유형을 켜고 끄려면 반응이
            // 꺼진 상태에서도 읽어야 하므로 그대로 싣는다. 반면 화면이 바로 렌더하는
            // 옵션 목록은 반응을 끈 게시판에서 빈 배열이다 — 안 쓰기로 한 기능의 유형
            // 카탈로그가 응답으로 새지 않게 한다.
            'active_reaction_types' => $this->active_reaction_types ?? [],
            'reaction_type_options' => self::reactionsEnabled($this->resource)
                ? self::buildReactionTypeOptions($this->active_reaction_types ?? [])
                : [],
            'comment_order' => $this->comment_order,
            'max_comment_depth' => $this->max_comment_depth,

            // 글자 수 제한
            'min_title_length' => $this->min_title_length,
            'max_title_length' => $this->max_title_length,
            'min_content_length' => $this->min_content_length,
            'max_content_length' => $this->max_content_length,
            'min_comment_length' => $this->min_comment_length,
            'max_comment_length' => $this->max_comment_length,

            // 키워드 필터링
            'blocked_keywords' => $this->formatBlockedKeywords(),

            // 파일 업로드 설정
            'use_file_upload' => $this->use_file_upload,
            'max_file_size' => $this->max_file_size,
            'max_file_count' => $this->max_file_count,
            'allowed_extensions' => $this->formatAllowedExtensions(),
            'show_download_count' => (bool) $this->show_download_count,
            'use_file_description' => (bool) $this->use_file_description,

            // 링크 설정
            'use_link' => (bool) $this->use_link,
            'link_count' => (int) ($this->link_count ?? 2),

            // 본문 미디어 정책 — 폼 요청에만. 값이 있으면 「직접 정하기」 켬(use_custom), 없으면 null(첨부 정책을 따름).
            // fallback 은 지금 첨부 설정으로 만든 대체 정책(화면이 「따르는 값」으로 보여 준다)
            'content_media_policy' => $isFormRequest ? ContentMediaPolicyRules::toFormValue($this->content_media_policy) : null,
            'content_media_policy_fallback' => $isFormRequest && $this->resource instanceof Board
                ? app(PostContentMediaService::class)->fallbackPolicy($this->resource)->toArray()
                : null,

            // 관리자 메뉴 등록 여부 (폼 토글 초기값). 폼 요청 시에만 포함.
            // 값은 Controller(getFormData)가 모델에 세팅한 is_in_admin_menu 속성에서 읽음.
            'add_to_menu' => $isFormRequest ? (bool) ($this->is_in_admin_menu ?? false) : null,

            // 표시 설정
            'new_display_hours' => $this->new_display_hours ?? 24,

            // 게시판 관리 인원 (역할 기반, 역할별 1회 조회로 통합)
            // 이메일은 관리자 화면 응답에만 싣는다 — 게시판 상세는 인증 없이 열리므로
            // 매니저 이메일을 그대로 실으면 운영진 주소록이 응답 본문으로 수집된다.
            ...self::getBoardRoleData(
                "sirsoft-board.{$this->slug}",
                includeEmail: $this->canExposeMemberEmail($request),
            ),

            // 알림 설정
            'notify_author' => $this->notify_author,
            'notify_admin_on_post' => $this->notify_admin_on_post,

            // 타임스탬프 (UTC 저장 → 사용자 타임존 변환 출력)
            'created_at' => $this->formatDateTimeStringForUser($this->created_at),
            'updated_at' => $this->formatDateTimeStringForUser($this->updated_at),

            // 조건부 포함: 게시판 권한 설정 정보
            'permissions' => ($request->has('include_permissions') || $request->routeIs('*.show'))
                ? static::formatPermissionsForFrontend($this->permissions ?? [])
                : null,

            // 조건부 포함: 카테고리별 게시글 개수
            'category_post_counts' => isset($this->category_post_counts)
                ? $this->category_post_counts
                : null,

            // 조건부 포함: 게시글 총 개수
            'posts_count' => isset($this->posts_count)
                ? $this->posts_count
                : null,

            // 조건부 포함: 사용자별 권한 정보 (can_* 형식)
            'user_abilities' => $request->has('include_user_abilities')
                ? $this->getUserBoardAbilities($request)
                : null,

            // 표준 권한 메타 (is_owner + permissions)
            ...$this->resourceMeta($request),
        ];
    }

    /**
     * 공개(사용자) 응답용 게시판 정보를 배열로 변환합니다.
     *
     * 인증 없이 열리는 공개 게시판 상세(`GET boards/{slug}`)와 사용자 글쓰기 메타(`posts/form-meta` 의 board)가
     * 쓴다. 관리자 설정 키(권한 역할 표·게시판 관리자·스텝 명단·금지어·알림 설정·활성 반응 유형 원본·
     * 사용 여부·정렬 순서·메뉴 등록·본문 미디어 정책 원본·생성·수정 시각)는 싣지 않는다 — 전체 모양(toArray)을
     * 그대로 내보내면 운영진 명단과 역할 구성이 비로그인 응답으로 수집됐다.
     * 관리자 경로(form-data·관리자 상세·복사)는 toArray 그대로다.
     *
     * @param  Request  $request  HTTP 요청
     * @return array<string, mixed> 공개용 배열
     */
    public function toPublicArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->getLocalizedName(),
            'slug' => $this->slug,
            'description' => $this->getLocalizedDescription(),
            // 하단 내용 — 공개 경로는 현 언어 글자만
            'content_tail' => $this->getLocalizedContentTail(),
            'type' => $this->type,
            'categories' => $this->categories ?? [],
            // 소속 그룹 (1.3.3) — 사용 중 그룹의 slug·이름만(관리용 값은 싣지 않는다)
            'group' => $this->publicGroupArray(),

            'per_page' => $this->per_page,
            'per_page_mobile' => $this->per_page_mobile,
            ...$this->orderForResponse(),

            // 게시판 설정 소항목 — 화면 조건에 쓰이는 값만 (설정 원본은 관리자 폼 응답에 있다)
            'use_list_view' => (bool) $this->use_list_view,
            'reply_order' => $this->reply_order,
            'comment_lock_modify_count' => (int) ($this->comment_lock_modify_count ?? 0),
            'comment_lock_delete_count' => (int) ($this->comment_lock_delete_count ?? 0),
            'use_signature' => (bool) $this->use_signature,
            'allow_post_template_choice' => (bool) $this->allow_post_template_choice,

            'show_view_count' => $this->show_view_count,
            'secret_mode' => $this->secret_mode,
            'use_comment' => $this->use_comment,
            'use_reply' => $this->use_reply,
            'max_reply_depth' => $this->max_reply_depth,
            'reply_delete_policy' => $this->reply_delete_policy,
            'secret_reply_visibility' => $this->secret_reply_visibility,
            'new_secret_visibility' => $this->new_secret_visibility,
            'use_rss' => $this->use_rss,
            'rss_include_content' => $this->rss_include_content,
            'rss_item_count' => $this->rss_item_count,
            'rss_content_length' => $this->rss_content_length,
            // 피드 주소는 **켜진 게시판에서만** 싣는다 — 화면은 이 값의 유무만 보고 안내를 그린다.
            // 꺼진 게시판에 주소를 실으면 화면이 「설정은 꺼졌지만 주소는 있다」를 판정해야 한다.
            'rss_url' => $this->use_rss ? BoardFeedUrl::board($this->slug) : null,
            'use_report' => $this->use_report,
            'use_scrap' => $this->use_scrap,
            'use_reaction' => $this->use_reaction,
            'use_comment_reaction' => $this->use_comment_reaction,
            'reaction_type_options' => self::reactionsEnabled($this->resource)
                ? self::buildReactionTypeOptions($this->active_reaction_types ?? [])
                : [],
            'comment_order' => $this->comment_order,
            'max_comment_depth' => $this->max_comment_depth,

            'min_title_length' => $this->min_title_length,
            'max_title_length' => $this->max_title_length,
            'min_content_length' => $this->min_content_length,
            'max_content_length' => $this->max_content_length,
            'min_comment_length' => $this->min_comment_length,
            'max_comment_length' => $this->max_comment_length,

            'use_file_upload' => $this->use_file_upload,
            'max_file_size' => $this->max_file_size,
            'max_file_count' => $this->max_file_count,
            'allowed_extensions' => $this->formatAllowedExtensions(),
            'show_download_count' => (bool) $this->show_download_count,
            'use_file_description' => (bool) $this->use_file_description,
            'use_link' => (bool) $this->use_link,
            'link_count' => (int) ($this->link_count ?? 2),

            'new_display_hours' => $this->new_display_hours ?? 24,

            // 글 추가 항목 — 글쓰기 칸의 계약, 목록에 보일 항목, 검색 대상 항목 (항목이 없으면 빈 배열)
            'post_fields' => app(PostFields::class)->formSchema($this->resource),
            ...app(PostFields::class)->boardSummary($this->resource),

            'category_post_counts' => isset($this->category_post_counts)
                ? $this->category_post_counts
                : null,
            'posts_count' => isset($this->posts_count)
                ? $this->posts_count
                : null,
            'user_abilities' => $request->has('include_user_abilities')
                ? $this->getUserBoardAbilities($request)
                : null,

            ...$this->resourceMeta($request),
        ];
    }

    /**
     * 게시판 목록용 리소스를 배열로 변환합니다 (경량).
     *
     * 전체 게시판 목록 페이지에서 사용하는 최소 정보만 포함합니다.
     *
     * @param  Request|null  $request  HTTP 요청
     * @return array<string, mixed> 변환된 배열 데이터
     */
    public function toListArray(?Request $request = null): array
    {
        $request = $request ?? request();

        return [
            'id' => $this->getValue('id'),
            'name' => $this->getLocalizedName(),
            'slug' => $this->getValue('slug'),
            'description' => $this->getLocalizedDescription(),
            'posts_count' => $this->getValue('posts_count') ?? 0,
            // 소속 그룹 (1.3.3) — 사용 중 그룹만 싣고, 그룹이 없거나 사용 안 함이면 null(S3: 「기타」 묶음)
            'group' => $this->publicGroupArray(),
            ...$this->resourceMeta($request),
        ];
    }

    /**
     * 사용자 화면용 소속 그룹 (slug·이름·순서). 그룹이 없거나 사용 안 함이면 null.
     *
     * @return array{slug: string, name: string, display_order: int}|null 그룹
     */
    public function publicGroupArray(): ?array
    {
        $group = $this->groupModel();

        if ($group === null || ! $group->is_active) {
            return null;
        }

        return [
            'slug' => (string) $group->slug,
            'name' => $group->getLocalizedName(),
            'display_order' => (int) $group->display_order,
        ];
    }

    /**
     * 관리자 화면용 소속 그룹 (id·slug·이름·사용 여부·제한 여부). 그룹이 없으면 null.
     *
     * @return array{id: int, slug: string, name: string, is_active: bool, use_access_restriction: bool}|null 그룹
     */
    public function adminGroupArray(): ?array
    {
        $group = $this->groupModel();

        if ($group === null) {
            return null;
        }

        return [
            'id' => (int) $group->id,
            'slug' => (string) $group->slug,
            'name' => $group->getLocalizedName(),
            'is_active' => (bool) $group->is_active,
            'use_access_restriction' => (bool) $group->use_access_restriction,
        ];
    }

    /**
     * 게시판의 그룹 모델 (적재돼 있으면 그대로, 아니면 관계 조회 — 그룹 없는 게시판은 조회하지 않는다).
     *
     * @return BoardGroup|null 그룹
     */
    private function groupModel(): ?BoardGroup
    {
        // 컬렉션(BoardCollection)은 항목을 이미 BoardResource 로 감싸 넘긴다 — 한 겹 벗겨 모델을 본다.
        // 벗기지 않으면 관리자 목록의 모든 행이 그룹 없음(null)으로 나가 묶기·배지가 사라진다.
        $board = $this->resource instanceof JsonResource ? $this->resource->resource : $this->resource;

        if (! $board instanceof Board || $board->board_group_id === null) {
            return null;
        }

        $group = $board->group;

        return $group instanceof BoardGroup ? $group : null;
    }

    /**
     * 관리자 게시판 목록용 경량 배열로 변환합니다.
     *
     * 사용자 목록(`toListArray`)보다 표시 항목이 조금 더 많습니다 — 관리자 목록은 유형 뱃지·사용
     * 여부·분류 개수를 함께 보여줍니다. 그렇다고 전체 표현(`toArray`)을 쓸 수는 없습니다.
     * 전체 표현은 게시판마다 매니저/스텝 역할과 **그 역할에 속한 사용자 전원(uuid·이름·이메일)** 을
     * 조회해 붙이는데, 목록 화면은 그 값을 쓰지 않으면서 행 수만큼 추가 쿼리와 개인정보를 싣게 됩니다.
     * 역할 편집은 게시판 상세/설정 화면이 공급합니다.
     *
     * @param  Request|null  $request  HTTP 요청
     * @return array<string, mixed> 관리자 목록용 배열
     */
    public function toAdminListArray(?Request $request = null): array
    {
        $request = $request ?? request();
        $list = $this->toListArray($request);

        return [
            ...$list,

            'type' => $this->getValue('type'),
            'is_active' => (bool) $this->getValue('is_active'),
            'display_order' => (int) $this->getValue('display_order'),
            'categories' => $this->getValue('categories') ?? [],
            'board_group_id' => $this->getValue('board_group_id'),
            'group' => $this->adminGroupArray(),

            // 관리자 목록 화면은 「등록일」 컬럼을 그린다(admin_board_index.json). `toListArray` 에는
            // 없는 값이라 여기서 명시적으로 싣는다 — 빠지면 예외도 오류도 없이 그 칸만 공란이 된다.
            'created_at' => $this->formatDateTimeStringForUser($this->created_at),

            // 복사 확인 창의 「설정과 글 데이터」 라디오 잠금(1.3.3 D23·S15) — 게시판 만들기 + 원본 조회 범위 +
            // 원본 관리자 글 조회 전체 범위. 저장 요청은 이 값과 별개로 같은 판정을 다시 한다
            'abilities' => [
                ...($list['abilities'] ?? []),
                'can_copy_with_posts' => ($board = $this->underlyingBoard()) !== null
                    && app(BoardCopyService::class)->canCopyWithPosts($board),
            ],
        ];
    }

    /**
     * 게시글 목록 API 응답에 포함할 게시판 정보를 반환합니다 (User용).
     *
     * PostCollection::withBoardInfo()에 전달할 데이터를 생성합니다.
     *
     * @return array<string, mixed> 게시판 정보 배열
     */
    public function toBoardInfoForUser(): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->getLocalizedName(),
            'description' => $this->getLocalizedDescription(),
            // 하단 내용 — 목록 맨 아래(쪽 번호 밑)에 그린다. 현 언어 글자
            'content_tail' => $this->getLocalizedContentTail(),
            'type' => $this->type,
            'categories' => $this->categories ?? [],
            'show_category' => $this->hasCategories(),
            // 피드 주소 — 화면의 RSS 아이콘이 이 값으로만 그려진다(없으면 아이콘을 그리지 않는다).
            // `use_rss` 를 따로 싣지 않는 이유: 꺼져 있으면 주소가 `null` 이라 화면 조건이 하나로 모인다.
            'rss_url' => $this->use_rss ? BoardFeedUrl::board($this->slug) : null,
            'settings' => [
                'use_file_upload' => $this->use_file_upload,
                'use_comment' => $this->use_comment,
                'use_reply' => $this->use_reply,
                'reply_delete_policy' => $this->reply_delete_policy,
                'use_report' => $this->use_report,
                'use_scrap' => $this->use_scrap,
                'use_reaction' => $this->use_reaction,
                'use_comment_reaction' => $this->use_comment_reaction,
                'secret_mode' => $this->secret_mode,
                'show_view_count' => $this->show_view_count,
                'use_link' => (bool) $this->use_link,
                'link_count' => (int) ($this->link_count ?? 2),
                'show_download_count' => (bool) $this->show_download_count,
                'use_file_description' => (bool) $this->use_file_description,
                'per_page' => $this->per_page,
                'posts_per_page' => $this->per_page,
                'posts_per_page_mobile' => $this->per_page_mobile ?? $this->per_page,
                // 게시판 설정 소항목 — 목록·보기 화면이 조건으로 읽는다.
                // 설정이 응답에 실리는 자리가 목록(settings 하위)과 상세(게시판 묶음 직속)로 갈려 있어,
                // **화면이 그 자리에서 조건으로 읽는 키는 두 곳 모두에** 명시로 넣는다 — 한쪽만 넣으면
                // 그 화면에서만 조용히 꺼진다. 상세 묶음(PostResource::getBoardInfo)에 함께 있는 것은
                // 잠금 2개·use_list_view·한 쪽 건수뿐이다. 나머지(reply_order·use_signature·
                // allow_post_template_choice·IP 설정 3개·use_search·content_tail)는 서버가 응답 값을
                // 이미 결정해 내리거나 목록 화면만 쓰므로 상세에는 싣지 않는다.
                'use_list_view' => (bool) $this->use_list_view,
                'reply_order' => $this->reply_order,
                'comment_lock_modify_count' => (int) ($this->comment_lock_modify_count ?? 0),
                'comment_lock_delete_count' => (int) ($this->comment_lock_delete_count ?? 0),
                'use_signature' => (bool) $this->use_signature,
                'allow_post_template_choice' => (bool) $this->allow_post_template_choice,
                'new_display_hours' => $this->new_display_hours,
                ...$this->orderForResponse(),
                // 글 추가 항목 — 목록에 보일 항목과 검색 대상 항목 (항목이 없으면 빈 배열)
                ...app(PostFields::class)->boardSummary($this->resource),
            ],
        ];
    }

    /**
     * 게시글 목록 API 응답에 포함할 게시판 정보를 반환합니다 (Admin용).
     *
     * PostCollection::withBoardInfo()에 전달할 데이터를 생성합니다.
     *
     * @return array<string, mixed> 게시판 정보 배열
     */
    public function toBoardInfoForAdmin(): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->getLocalizedName(),
            // 하단 내용 — 사용자 목록 묶음과 같은 키
            'content_tail' => $this->getLocalizedContentTail(),
            'type' => $this->type,
            'categories' => $this->categories ?? [],
            'show_category' => $this->hasCategories(),
            'settings' => [
                'use_file_upload' => $this->use_file_upload,
                'use_comment' => $this->use_comment,
                'use_reply' => $this->use_reply,
                'reply_delete_policy' => $this->reply_delete_policy,
                'use_report' => $this->use_report,
                'use_scrap' => $this->use_scrap,
                'use_reaction' => $this->use_reaction,
                'use_comment_reaction' => $this->use_comment_reaction,
                'secret_mode' => $this->secret_mode,
                // 관리자 목록 「조회수」 열이 이 값으로 열을 감춘다(사용자 목록과 같은 자리)
                'show_view_count' => $this->show_view_count,
                'use_link' => (bool) $this->use_link,
                'link_count' => (int) ($this->link_count ?? 2),
                'show_download_count' => (bool) $this->show_download_count,
                'use_file_description' => (bool) $this->use_file_description,
                'per_page' => $this->per_page,
                'per_page_mobile' => $this->per_page_mobile ?? $this->per_page,
                // 게시판 설정 소항목 — 사용자 목록 묶음과 같은 키를 둔다
                'use_list_view' => (bool) $this->use_list_view,
                'reply_order' => $this->reply_order,
                'comment_lock_modify_count' => (int) ($this->comment_lock_modify_count ?? 0),
                'comment_lock_delete_count' => (int) ($this->comment_lock_delete_count ?? 0),
                'use_signature' => (bool) $this->use_signature,
                'allow_post_template_choice' => (bool) $this->allow_post_template_choice,
                ...$this->orderForResponse(),
                // 글 추가 항목 — 목록에 보일 항목과 검색 대상 항목 (항목이 없으면 빈 배열)
                ...app(PostFields::class)->boardSummary($this->resource),
                // 관리자 목록의 정렬 고르기에 붙일 항목
                'post_field_sort' => app(PostFields::class)->sortOptions($this->resource),
            ],
        ];
    }

    // =========================================================================
    // 헬퍼 메서드 - 요청 판단
    // =========================================================================

    /**
     * 기본 정렬 설정을 응답 모양으로 반환합니다.
     *
     * 정렬 기준이던 글 추가 항목이 꺼졌거나 없어졌으면 목록이 실제로 쓰는 작성일 최신순을 싣는다 — 관리자 폼이 이 값을
     * 그대로 다시 보내므로, 쓸 수 없는 항목을 실으면 다른 설정까지 저장되지 않는다.
     *
     * @return array{order_by: string, order_direction: string, order_field_key: string|null} 정렬 기준, 방향, 항목 키
     */
    public function orderForResponse(): array
    {
        $orderBy = $this->order_by instanceof \BackedEnum ? $this->order_by->value : ($this->order_by ?? BoardOrderBy::CreatedAt->value);
        $direction = $this->order_direction instanceof \BackedEnum ? $this->order_direction->value : ($this->order_direction ?? OrderDirection::Desc->value);
        $isField = $orderBy === BoardOrderBy::Field->value;

        if ($isField && app(PostFields::class)->sortDefinition($this->resource, PostFields::QUERY_PREFIX.$this->order_field_key) === null) {
            return ['order_by' => BoardOrderBy::CreatedAt->value, 'order_direction' => OrderDirection::Desc->value, 'order_field_key' => null];
        }

        return ['order_by' => $orderBy, 'order_direction' => $direction, 'order_field_key' => $isField ? $this->order_field_key : null];
    }

    /**
     * 폼 데이터 요청 여부를 확인합니다.
     *
     * @param  Request  $request  HTTP 요청
     * @return bool 폼 데이터 요청 여부
     */
    private function isFormRequest(Request $request): bool
    {
        return $request->routeIs('*.form-data') || $request->routeIs('*.copy');
    }

    // =========================================================================
    // 헬퍼 메서드 - 데이터 포맷팅
    // =========================================================================

    /**
     * 차단 키워드를 배열로 반환합니다.
     *
     * 폼/조회 요청 모두 배열로 반환합니다. 폼은 TagInput, 조회는 목록 표시에서
     * 동일하게 배열을 사용합니다 (categories 와 동일 패턴).
     *
     * @return array 차단 키워드 배열
     */
    private function formatBlockedKeywords(): array
    {
        return $this->blocked_keywords ?? [];
    }

    /**
     * 게시판이 반응 기능을 켜 두었는지 판정합니다.
     *
     * 반응을 끈(use_reaction=false) 게시판은 «더 이상 쓰지 않기로 한 기능»이므로
     * 카운트도 유형 목록도 응답에 실리지 않아야 한다. 게이트가
     * 한 곳에만 있으면 표면마다 규약이 갈리므로(목록은 새고 댓글은 막히던 상태)
     * 모든 반응 표면이 이 한 판정을 공유한다.
     *
     * @param  mixed  $board  게시판 모델
     * @return bool 반응 기능 사용 여부
     */
    public static function reactionsEnabled($board): bool
    {
        return $board !== null
            && (bool) $board->use_reaction
            && ! empty($board->active_reaction_types);
    }

    /**
     * 게시판이 켠(활성) 반응 유형의 옵션 배열을 만듭니다.
     *
     * DB 컬럼 `active_reaction_types`(code 문자열 배열)와 `board_reaction_types` 를
     * 조인해 프론트가 바로 쓸 수 있는 `{id, code, name, icon}` 배열로 변환합니다.
     * 게시판이 켠 유형 중 시스템에서 살아있는(활성) 유형만, display_order 순으로 노출합니다
     * (확정 11 — 게시판 ∩ 시스템). 응답 필드명을 DB 컬럼과 의도적으로 달리해
     * 동명이의어를 방지합니다.
     *
     * @param  array<int, string>  $activeCodes  게시판이 켠 반응 유형 code 목록
     * @return array<int, array<string, mixed>> 반응 유형 옵션 배열
     */
    public static function buildReactionTypeOptions(array $activeCodes): array
    {
        if (empty($activeCodes)) {
            return [];
        }

        $types = app(ReactionTypeRepositoryInterface::class)
            ->findByCodes($activeCodes);

        return $types->map(fn ($type) => [
            'id' => $type->id,
            'code' => $type->code,
            'name' => $type->getLocalizedName(),
            'icon' => $type->icon,
            // Icon 컴포넌트 name prop 용 — 스타일 접두사(fas/far 등)를 떼고 fa-* 토큰만 추출
            'icon_name' => $type->getIconName(),
            // 업로드된 아이콘 이미지 URL — 있으면 화면이 이 이미지를 우선 렌더한다.
            'icon_url' => $type->getIconUrl(),
        ])->values()->all();
    }

    /**
     * 허용 확장자를 배열로 반환합니다.
     *
     * 폼/조회 요청 모두 배열로 반환합니다 (TagInput 입력과 일관).
     *
     * @return array 허용 확장자 배열
     */
    private function formatAllowedExtensions(): array
    {
        return $this->allowed_extensions ?? [];
    }

    /**
     * 게시판 역할에 할당된 사용자 목록을 반환합니다.
     *
     * @param  string  $roleIdentifier  역할 identifier
     * @return array 사용자 목록 [{id, name, email}, ...]
     */
    /**
     * 게시판 역할(manager/step) 사용자 정보를 1회 조회로 통합 반환합니다.
     *
     * 기존 getBoardRoleUsers() + getBoardRoleUserIds()가 역할별 2회씩 조회하던 것을
     * 역할별 1회 조회로 통합합니다.
     *
     * 복제(BoardService::copyBoard) 경로와 공유하기 위해 public static 으로 노출한다.
     * (copyBoard 가 동일 산출 구조를 재사용하도록 SSoT 통합)
     *
     * `$includeEmail` 이 false 면 사용자 항목에서 이메일을 뺀다. 공개 응답에 운영진
     * 이메일이 실리지 않게 하기 위한 것이며, 복제 등 내부 호출은 기본값(true)을 그대로 쓴다.
     *
     * @param  string  $rolePrefix  역할 접두사 (예: "sirsoft-board.free")
     * @param  bool  $includeEmail  사용자 항목에 이메일 포함 여부
     * @return array board_managers, board_steps, board_manager_ids, board_step_ids
     */
    public static function getBoardRoleData(string $rolePrefix, bool $includeEmail = true): array
    {
        $result = [
            'board_managers' => [],
            'board_steps' => [],
            'board_manager_ids' => [],
            'board_step_ids' => [],
        ];

        $roles = Role::whereIn('identifier', [
            "{$rolePrefix}.manager",
            "{$rolePrefix}.step",
        ])->with('users')->get();

        // 이름은 이 화면의 표시 이름이다 — 사용자 화면은 그 게시판의 설정, 관리자 화면은 관리자 영역.
        // 실명은 관리자 화면 요청이고 회원 조회 권한이 있을 때만 `real_name` 으로 더한다.
        $displayNames = app(BoardDisplayNames::class);
        $area = $displayNames->areaFor();
        $boardSlug = str_starts_with($rolePrefix, 'sirsoft-board.') ? substr($rolePrefix, strlen('sirsoft-board.')) : null;

        foreach ($roles as $role) {
            $displayNames->preload($role->users, $area, $boardSlug);
            $users = $role->users->map(function ($user) use ($displayNames, $area, $boardSlug, $includeEmail) {
                $displayName = $displayNames->name($user, null, $area, $boardSlug);

                return $displayNames->withRealName([
                    'uuid' => $user->uuid,
                    'name' => $displayName,
                    ...($includeEmail ? ['email' => $user->email] : []),
                ], $user, $displayName);
            })->values()->toArray();

            $ids = $role->users->pluck('uuid')->toArray();

            if (str_ends_with($role->identifier, '.manager')) {
                $result['board_managers'] = $users;
                $result['board_manager_ids'] = $ids;
            } else {
                $result['board_steps'] = $users;
                $result['board_step_ids'] = $ids;
            }
        }

        return $result;
    }

    /**
     * 감싼 게시판 모델을 반환합니다 — 목록 컬렉션은 리소스를 한 번 더 리소스로 감싸 넘긴다(`BoardCollection`).
     *
     * @return Board|null 게시판 (모델이 아니면 null)
     */
    private function underlyingBoard(): ?Board
    {
        $resource = $this->resource;
        while ($resource instanceof self) {
            $resource = $resource->resource;
        }

        return $resource instanceof Board ? $resource : null;
    }

    // =========================================================================
    // 권한 관련 메서드
    // =========================================================================

    /**
     * 리소스별 권한 매핑을 반환합니다.
     *
     * @return array<string, string>
     */
    protected function abilityMap(): array
    {
        return [
            'can_create' => 'sirsoft-board.boards.create',
            'can_update' => 'sirsoft-board.boards.update',
            'can_delete' => 'sirsoft-board.boards.delete',
        ];
    }

    /**
     * 권한 정보를 프론트엔드 형식으로 변환합니다 (객체 형식).
     *
     * 키의 점(.)을 언더스코어(_)로 변환하여 프론트엔드에서
     * dot notation 경로로 접근 가능하게 합니다.
     * 예: 'posts.list' -> 'posts_list'
     *
     * @param  array  $permissions  권한 배열 (키: permission_key, 값: [role_identifiers] or null)
     * @return array 프론트엔드 형식 객체 { 'posts_list': { _key, mode, roles } }
     */
    public static function formatPermissionsForFrontend(array $permissions): array
    {
        $formatted = [];

        foreach ($permissions as $key => $roles) {
            $frontendKey = str_replace('.', '_', $key);
            $isAll = $roles === null || (is_array($roles) && empty($roles));

            // roles 배열 통일
            if ($isAll) {
                $rolesArray = [];
            } elseif (is_array($roles)) {
                $rolesArray = $roles;
            } else {
                $rolesArray = [$roles];
            }

            $formatted[$frontendKey] = [
                '_key' => $frontendKey,
                'name' => $key,
                'mode' => $isAll ? 'all' : 'roles',
                'roles' => $rolesArray,
            ];
        }

        return $formatted;
    }

    /**
     * 현재 사용자의 게시판 권한 정보를 can_* 형식으로 반환합니다.
     *
     * DB의 permissions 테이블에서 해당 게시판의 권한들을 조회하여
     * 동적으로 권한을 체크합니다.
     *
     * @param  Request  $request  HTTP 요청
     * @return array<string, bool> 사용자 권한 정보 (키: can_* 형식, 값: true/false)
     */
    protected function getUserBoardAbilities(Request $request): array
    {
        /** @var User|null $user */
        $user = Auth::user();
        $slug = $this->getValue('slug');
        $isAdminRoute = $this->isAdminRequest($request);

        // 컨텍스트에 맞는 permissionMap 구성 (PostResource.resolveAbilities()와 동일 키)
        $permissionMap = $isAdminRoute
            ? [
                // 관리자 화면은 목록과 읽기가 같은 관리자 권한이다(S10)
                'can_list' => "sirsoft-board.{$slug}.admin.posts.read",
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
                // 목록 보기(posts.list)와 글 읽기(posts.read)는 1.3.3 에서 나뉘었다 — 목록 화면·[목록] 버튼은 can_list 를 본다
                'can_list' => "sirsoft-board.{$slug}.posts.list",
                'can_read' => "sirsoft-board.{$slug}.posts.read",
                'can_write' => "sirsoft-board.{$slug}.posts.write",
                // 게시판 단위 답변 권한 — 글별 값(작성자 예외 포함)은 PostResource 의 abilities.can_write_reply
                'can_write_reply' => "sirsoft-board.{$slug}.posts.write-reply",
                // 글쓰기 화면의 편집기 선택 게이트 — 아래에서 서버 판정(canUseHtml)으로 다시 맞춘다
                'can_use_html' => "sirsoft-board.{$slug}.posts.use-html",
                'can_read_secret' => "sirsoft-board.{$slug}.posts.read-secret",
                'can_read_comments' => "sirsoft-board.{$slug}.comments.read",
                'can_write_comments' => "sirsoft-board.{$slug}.comments.write",
                'can_upload' => "sirsoft-board.{$slug}.attachments.upload",
                'can_download' => "sirsoft-board.{$slug}.attachments.download",
                'can_manage' => "sirsoft-board.{$slug}.manager",
                // 글쓰기 화면의 공지 옵션 노출 게이트 — 관리 권한(can_manage) 없이 공지 등록 권한만
                // 받은 역할(게시판 스텝 등)도 옵션을 볼 수 있어야 서버 판정(canSetNotice)과 맞는다
                'can_write_notice' => "sirsoft-board.{$slug}.posts.write-notice",
                // 글쓰기 화면의 링크 칸 노출 게이트 — 아래에서 서버 판정(canWriteLink)으로 다시 맞춘다
                'can_write_link' => "sirsoft-board.{$slug}.posts.write-link",
                // 유저 화면에서 관리자 게시판 화면 진입 게이트 (Admin 타입 admin.manage 보유자만 true)
                'can_access_admin' => "sirsoft-board.{$slug}.admin.manage",
            ];

        // 권한 일괄 조회 (개별 Permission::where() → whereIn 1회)
        $identifiers = array_values($permissionMap);
        $permissions = Permission::whereIn('identifier', $identifiers)->get()->keyBy('identifier');

        $result = [];

        if ($user) {
            // 사용자의 역할별 권한을 한 번만 로드 (identifier + type 쌍으로 메모리 체크)
            $userPermissions = $user->roles()
                ->with('permissions')
                ->get()
                ->pluck('permissions')
                ->flatten()
                ->map(fn ($p) => $p->identifier.'|'.($p->type instanceof \BackedEnum ? $p->type->value : $p->type))
                ->unique()
                ->toArray();

            foreach ($permissionMap as $canKey => $identifier) {
                $permission = $permissions->get($identifier);
                if (! $permission) {
                    continue;
                }

                $typeValue = $permission->type instanceof \BackedEnum ? $permission->type->value : $permission->type;
                $result[$canKey] = in_array($permission->identifier.'|'.$typeValue, $userPermissions);
            }

            // 게시판 관리 권한(manager·admin.manage)은 스코프 메타가 게시판 단위다 — 보유만 보면
            // 「본인이 만든 게시판만」 위임 관리자에게 남의 게시판 관리 버튼이 켜지고 서버는 거부한다
            foreach (['can_manage', 'can_access_admin'] as $scopedKey) {
                if (! empty($result[$scopedKey])) {
                    $result[$scopedKey] = PermissionHelper::checkScopeAccess($this->resource, $permissionMap[$scopedKey]);
                }
            }
        } else {
            foreach ($permissionMap as $canKey => $identifier) {
                $permission = $permissions->get($identifier);
                if (! $permission) {
                    continue;
                }

                $result[$canKey] = $this->checkGuestPermission($permission);
            }

            // 비회원은 공지를 지정할 수 없다 — 서버 판정(ChecksBoardPermission::canSetNotice·StorePostRequest)이
            // 로그인을 요구하므로 guest 역할에 공지 등록 권한이 있어도 글쓰기 화면의 공지 옵션을 열지 않는다
            if (array_key_exists('can_write_notice', $result)) {
                $result['can_write_notice'] = false;
            }
        }

        // 관리자 글쓰기 폼의 공지 체크박스 잠금 — 관리자 글 저장·수정 API 의 판정(canSetNotice: 관리 권한 또는
        // 공지 등록 권한)과 같은 값을 싣는다. can_manage(admin.manage)만 보면 공지 등록 권한자는 서버가 허용하는데도
        // 화면이 잠겼다
        if ($isAdminRoute) {
            $result['can_write_notice'] = $user !== null && $this->canSetNotice((string) $slug);
            // 관리자 글쓰기는 게시판 링크 사용이 켜져 있으면 늘 링크를 넣을 수 있다(관리자 글 저장 경로와 같은 판정)
            $result['can_write_link'] = $user !== null;
            // 관리자 글쓰기 편집기 — HTML 사용 권한 또는 관리 권한(S10). 관리자 저장 요청의 422 판정과 같다
            $result['can_use_html'] = $user !== null && $this->canUseHtml((string) $slug, true);
            // 관리자 화면 답변은 관리자 글쓰기 권한이다(S10)
            $result['can_write_reply'] = $result['can_write'] ?? false;
        } else {
            // 링크 칸 노출은 서버 저장 판정(canWriteLink: 관리 권한 또는 링크 입력 권한)과 같은 값이어야 한다 —
            // 관리 권한만 가진 게시판 관리자도 링크를 넣을 수 있다
            $result['can_write_link'] = $this->canWriteLink((string) $slug);
            $result['can_use_html'] = $this->canUseHtml((string) $slug);

            // 게시판 그룹의 접근 제한 — 명단 밖이면 사용자 유형 권한(읽기·쓰기·관리)을 모두 끈다(계획 D1·S1).
            // 관리자 화면 진입 게이트(can_access_admin = admin.manage)는 관리자 유형이라 그대로 둔다.
            if (! BoardGroupAccess::allowsSlug((string) $slug, $user)) {
                foreach (array_keys($result) as $canKey) {
                    if ($canKey !== 'can_access_admin') {
                        $result[$canKey] = false;
                    }
                }
            }
        }

        return $result;
    }

    /**
     * 비회원(Guest)의 권한을 확인합니다.
     *
     * Guest role에 해당 권한이 부여되어 있는지 확인합니다. 역할 해석은 코어 미들웨어·Gate 와 같은
     * 요청 단위 해석기(GuestRoleResolver)에 맡긴다 — 함수 정적 변수에 역할을 담으면 프로세스가 끝날
     * 때까지 첫 역할 행을 붙잡아, 장기 실행 프로세스가 다시 만든 guest 역할의 권한을 보지 못한다.
     *
     * @param  Permission  $permission  권한 객체
     * @return bool 권한 보유 여부
     */
    private function checkGuestPermission(Permission $permission): bool
    {
        return GuestRoleResolver::hasPermission($permission->identifier);
    }
}
