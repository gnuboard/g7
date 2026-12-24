<?php

namespace Modules\Sirsoft\Board\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Enums\SecretMode;
use Modules\Sirsoft\Board\Http\Resources\PostResource;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\PostRepositoryInterface;
use Modules\Sirsoft\Board\Services\AttachmentService;
use Modules\Sirsoft\Board\Services\PostService;
use Modules\Sirsoft\Board\Services\ProductInquiryBoardProvisioner;
use Modules\Sirsoft\Board\Support\BoardReadGate;
use Modules\Sirsoft\Board\Support\BoardReadScope;
use Modules\Sirsoft\Board\Support\PostContentGate;
use Modules\Sirsoft\Board\Support\ProductInquiryBoardDefinition;
use Modules\Sirsoft\Board\Support\SecretThreadAccess;

/**
 * 이커머스 문의 연동 훅 리스너 (게시판 모듈)
 *
 * 이커머스 모듈이 게시판 기능을 사용할 수 있도록 Filter 훅을 제공합니다.
 * - sirsoft-ecommerce.inquiry.create       → Post 생성 후 post_id/inquirable_type 반환
 * - sirsoft-ecommerce.inquiry.get_by_ids   → ID 목록으로 Post 배열 반환
 * - sirsoft-ecommerce.inquiry.get_settings → 게시판 slug로 게시판 설정 전체 반환
 * - sirsoft-ecommerce.inquiry.sync_secret  → 문의의 비밀 여부가 바뀌면 답변을 맞춤
 * - sirsoft-ecommerce.inquiry.ensure_board → 상품 문의 게시판을 준비하고(없으면 생성) 주소 이름 반환
 * - sirsoft-ecommerce.inquiry.seed_sample_post / purge_sample_posts → 이커머스 샘플 시더의
 *   문의 글 생성·정리 (이커머스가 게시판 모델을 직접 만지지 않도록 게시판이 대신 답한다)
 *
 * 훅에 답하다 실패하면 게시판 자기 문구(sirsoft-board::messages.inquiry.*)로 예외를 던진다 —
 * 이커머스는 그 예외를 자기 실패 응답으로 바꿔 사용자에게 보여 준다(서로의 번역 키를 쓰지 않는다).
 */
class EcommerceInquiryHookListener implements HookListenerInterface
{
    /**
     * EcommerceInquiryHookListener 생성자
     *
     * @param  PostService  $postService  게시글 서비스
     * @param  PostRepositoryInterface  $postRepository  게시글 저장소
     * @param  BoardRepositoryInterface  $boardRepository  게시판 저장소
     * @param  AttachmentService  $attachmentService  첨부 서비스 (샘플 정리 때 첨부 파일 삭제)
     */
    public function __construct(
        protected PostService $postService,
        protected PostRepositoryInterface $postRepository,
        protected BoardRepositoryInterface $boardRepository,
        protected AttachmentService $attachmentService,
    ) {}

    /**
     * 구독할 훅 목록 반환
     *
     * @return array<string, array<string, mixed>> 훅 이름별 구독 설정
     */
    public static function getSubscribedHooks(): array
    {
        return [
            // 이커머스 → 게시판: Post 생성 요청 (Filter 훅)
            'sirsoft-ecommerce.inquiry.create' => [
                'method' => 'createAndReturn',
                'priority' => 10,
                'type' => 'filter',
            ],
            // 이커머스 → 게시판: Post 수정 요청 (Filter 훅)
            'sirsoft-ecommerce.inquiry.update' => [
                'method' => 'updatePost',
                'priority' => 10,
                'type' => 'filter',
            ],
            // 이커머스 → 게시판: Post 삭제 요청 (Filter 훅)
            'sirsoft-ecommerce.inquiry.delete' => [
                'method' => 'deletePost',
                'priority' => 10,
                'type' => 'filter',
            ],
            // 이커머스 → 게시판: 답변(Reply) Post 수정 요청 (Filter 훅)
            'sirsoft-ecommerce.inquiry.update_reply' => [
                'method' => 'updateReplyPost',
                'priority' => 10,
                'type' => 'filter',
            ],
            // 이커머스 → 게시판: 답변(Reply) Post 삭제 요청 (Filter 훅)
            'sirsoft-ecommerce.inquiry.delete_reply' => [
                'method' => 'deleteReplyPost',
                'priority' => 10,
                'type' => 'filter',
            ],
            // 이커머스 → 게시판: ID 목록으로 Post 데이터 조회 (Filter 훅)
            'sirsoft-ecommerce.inquiry.get_by_ids' => [
                'method' => 'getByIds',
                'priority' => 10,
                'type' => 'filter',
            ],
            // 이커머스 → 게시판: 게시판 설정 전체 조회 (Filter 훅)
            'sirsoft-ecommerce.inquiry.get_settings' => [
                'method' => 'getBoardSettings',
                'priority' => 10,
                'type' => 'filter',
            ],
            // 이커머스 → 게시판: 살아있는 답변 수 조회 (Filter 훅)
            'sirsoft-ecommerce.inquiry.count_replies' => [
                'method' => 'countReplies',
                'priority' => 10,
                'type' => 'filter',
            ],
            // 이커머스 → 게시판: 문의의 비밀 여부가 바뀌면 답변을 맞춤 (Filter 훅)
            'sirsoft-ecommerce.inquiry.sync_secret' => [
                'method' => 'syncSecret',
                'priority' => 10,
                'type' => 'filter',
            ],
            // 이커머스 → 게시판: 상품 문의 게시판 준비 — 있으면 그대로, 없으면 생성 (Filter 훅)
            'sirsoft-ecommerce.inquiry.ensure_board' => [
                'method' => 'ensureBoard',
                'priority' => 10,
                'type' => 'filter',
            ],
            // 이커머스 샘플 시더 → 게시판: 샘플 문의 글(+답변) 생성 (Filter 훅)
            'sirsoft-ecommerce.inquiry.seed_sample_post' => [
                'method' => 'seedSamplePost',
                'priority' => 10,
                'type' => 'filter',
            ],
            // 이커머스 샘플 시더 → 게시판: 재시드 전 기존 샘플 문의 글 정리 (Filter 훅)
            'sirsoft-ecommerce.inquiry.purge_sample_posts' => [
                'method' => 'purgeSamplePosts',
                'priority' => 10,
                'type' => 'filter',
            ],
        ];
    }

    /**
     * 기본 훅 핸들러 (HookListenerInterface 필수 메서드)
     *
     * @param  mixed  ...$args  훅 인자
     * @return void 반환값 없음
     */
    public function handle(...$args): void
    {
        // Filter 훅은 getSubscribedHooks에서 지정한 메서드를 직접 호출합니다.
    }

    /**
     * 상품 문의 게시판을 준비하고 주소 이름을 돌려줍니다.
     *
     * 앞선 응답자가 이미 게시판을 정했으면 그대로 둔다.
     *
     * @param  string|null  $carry  앞선 응답자가 정한 주소 이름 (없으면 null)
     * @param  array  $options  요청 값 (slug: 만들 게시판의 주소 이름)
     * @return string|null 쓸 수 있는 게시판의 주소 이름 (만들지 못하면 null)
     */
    public function ensureBoard(?string $carry, array $options = []): ?string
    {
        if ($carry !== null && $carry !== '') {
            return $carry;
        }

        $slug = $options['slug'] ?? null;

        return app(ProductInquiryBoardProvisioner::class)->ensure(is_string($slug) && $slug !== '' ? $slug : ProductInquiryBoardDefinition::SLUG);
    }

    /**
     * 게시글 생성 후 post_id와 inquirable_type 반환
     *
     * 이커머스 모듈이 문의/답변 게시글을 게시판에 생성할 때 사용합니다.
     *
     * @param  mixed  $carry  이전 필터 결과 (초기값: null)
     * @param  string  $slug  게시판 슬러그
     * @param  array  $data  게시글 생성 데이터
     * @return array|null 성공 시 ['post_id' => int, 'inquirable_type' => string],
     *                    중복 답변 차단 시 ['duplicate' => true], 실패 시 null
     */
    public function createAndReturn(mixed $carry, string $slug, array $data): ?array
    {
        try {
            // 비회원 문의 지원: user_id가 없으면 author_name 사용
            if (empty($data['user_id']) && ! Auth::check()) {
                $data['user_id'] = null;
            }

            // ip_address: 클라이언트 IP 는 요청 경계(호출 서비스 ProductInquiryService)가 payload 로
            // 주입한다 — Listener 는 request() 를 직접 참조하지 않는다(입력 우회 방지).
            // 없으면 NULL 로 둔다: board_posts.ip_address 는 nullable 이고, 예전처럼
            // '0.0.0.0' 을 채우면 「모름」이 실제 IP 처럼 남아 보유기간 파기가 그 행을 개인정보가
            // 남은 행으로 센다.
            if (empty($data['ip_address'])) {
                $data['ip_address'] = null;
            }

            // 2차 방어(게시판 실데이터): 이미 살아있는 답변이 있는 부모에는 자식 Post 생성 거부.
            // 1차 방어(피벗 is_answered)는 서비스가 담당하지만, API 동시 호출/직접 호출로
            // 플래그가 어긋난 경우에도 게시판에 중복 답변이 쌓이지 않도록 여기서 최종 차단한다.
            if (! empty($data['parent_id']) && $this->postRepository->findFirstReplyWithBoard((int) $data['parent_id']) !== null) {
                Log::warning('EcommerceInquiryHookListener: 기존 답변이 있는 문의에 중복 답변 생성 시도 차단', [
                    'slug' => $slug,
                    'parent_id' => $data['parent_id'],
                ]);

                // null(훅 무응답/실패)과 구분되는 중복 마커 — 호출 서비스가 이 마커로
                // "이미 등록된 답변" 사유를 사용자에게 그대로 안내한다.
                return ['duplicate' => true];
            }

            $isSecret = ! empty($data['is_secret'])
                || $this->boardRepository->findBySlug($slug)?->secret_mode === SecretMode::Always;

            // parent_id 있으면 답변글 → 부모 문의의 비밀 여부를 잇고, 제목은 Re: 원글제목
            if (! empty($data['parent_id'])) {
                $parentPost = $this->postRepository->findWithBoard((int) $data['parent_id']);

                if ($parentPost === null) {
                    // 비밀 여부를 알 수 없는 답변은 만들지 않는다 — 비밀 문의의 답변이 공개로 남을 수 있다
                    Log::warning('EcommerceInquiryHookListener: 부모 문의를 찾지 못해 답변을 만들지 않음', [
                        'slug' => $slug,
                        'parent_id' => $data['parent_id'],
                    ]);

                    return null;
                }

                $isSecret = $isSecret || (bool) $parentPost->is_secret;

                if (empty($data['title'])) {
                    $data['title'] = $parentPost->title ? 'Re: '.$parentPost->title : 'Re:';
                }
            }

            $data['is_secret'] = $isSecret;

            if (empty($data['title'])) {
                $data['title'] = $this->inquiryTitle($data, $isSecret);
            }

            $post = $this->postService->createPost($slug, $data, options: ['skip_notification' => true]);

            return [
                'post_id' => $post->id,
                'inquirable_type' => Post::class,
            ];
        } catch (\Exception $e) {
            Log::error('EcommerceInquiryHookListener: Post 생성 실패', [
                'slug' => $slug,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * 제목을 적지 않은 문의의 제목을 정합니다 (board_posts.title NOT NULL).
     *
     * 제목은 비밀글도 목록에 보인다. 그래서 비밀 문의에는 내용 앞부분을 쓰지 않는다.
     *
     * @param  array<string, mixed>  $data  문의 데이터 (`content`)
     * @param  bool  $isSecret  비밀 문의 여부
     * @return string 제목
     */
    private function inquiryTitle(array $data, bool $isSecret): string
    {
        $default = __('sirsoft-board::messages.inquiry.default_title');

        return $isSecret ? $default : (mb_substr(strip_tags((string) ($data['content'] ?? '')), 0, 50) ?: $default);
    }

    /**
     * 제목이 내용 앞부분으로 자동 생성된 것인지 확인합니다.
     *
     * @param  string  $title  제목
     * @param  string|null  $content  그 제목을 만든 내용
     * @return bool 자동 생성 결과와 같으면 true
     */
    private function isGeneratedTitle(string $title, ?string $content): bool
    {
        $generated = trim(mb_substr(strip_tags((string) $content), 0, 50));

        return $generated !== '' && trim($title) === $generated;
    }

    /**
     * ID 목록으로 Post 데이터 배열 반환 (`sirsoft-ecommerce.inquiry.get_by_ids` 필터 훅)
     *
     * 이커머스 모듈이 문의 목록을 구성할 때 게시글 데이터를 일괄 조회합니다.
     *
     * 반환 payload 계약(KVE-2026-1914): 각 항목은 비밀글 열람 권위 플래그
     * `can_view_secret`(bool)을 반드시 포함해야 한다. 소비자(`ProductInquiryService`)는
     * 이 플래그로 title/content/reply/attachments 마스킹을 최종 확정하며, **플래그가
     * 없으면 fail-closed 로 전부 마스킹**한다. 3자 확장이 이 훅을 대체 구현할 때
     * `can_view_secret` 를 누락하면 비밀 아닌 문의까지 조용히 마스킹되는 기능 회귀가
     * 발생하므로, 대체 리스너도 요청자 신원으로 이 플래그를 채워야 한다.
     *
     * @param  array  $carry  이전 필터 결과 (초기값: [])
     * @param  array  $context  조회 컨텍스트 ['ids' => int[], 'slug' => string]
     * @return array Post 데이터 배열 (각 항목에 `can_view_secret` bool 필수)
     */
    public function getByIds(array $carry, array $context): array
    {
        $ids = $context['ids'] ?? [];

        if (empty($ids)) {
            return $carry;
        }

        try {
            $posts = $this->postRepository->findByIdsWithRelations($ids);

            // 문의마다 스레드 경로를 따로 읽지 않게 비밀글 노드를 미리 채운다
            app(SecretThreadAccess::class)->prime($posts, request());

            $gated = $this->isPublicInquiryRequest();

            return $posts->map(function (Post $post) use ($gated) {
                // 비밀글 서버측 게이팅(KVE-2026-1914): 열람 권한이 없으면 원문을 마스킹한다.
                // 규칙은 PostResource 와 동일한 SecretContentGate(SSoT)를 공유한다.
                // 리스트 컨텍스트라 password_verified 는 적용되지 않는다(작성자/관리 권한만).
                $isSecret = (bool) $post->is_secret;
                $canViewSecret = ! $isSecret || PostResource::canViewSecretForPost($post);

                // 문의 게시판의 목록·읽기 권한(1.3.4 D14·S20, 결함 ⑨). 본인 문의는 항상 본다. 이커머스 응답은 정해진 키만
                // 넘기므로 표식(list_denied·content_hidden)은 게시판 설정(getBoardSettings)으로도 싣고, 여기서는 값 자체를 비운다
                [$listDenied, $contentHidden] = $gated ? $this->inquiryVisibility($post) : [false, false];

                if ($listDenied || $contentHidden) {
                    // 목록 보기가 없으면 목록에 보이는 값(제목·작성자·분류·조회수·날짜)을 모두 비운다 — 화면이 숨겨도 응답에는 남기 때문이다(D14)
                    return [
                        'id' => $post->id,
                        'board_id' => $post->board_id,
                        'board_slug' => $post->board?->slug,
                        'parent_id' => $post->parent_id,
                        'user_id' => $listDenied ? null : $post->user_id,
                        'author_name' => $listDenied ? null : $post->author_name,
                        'title' => $listDenied ? null : ($canViewSecret ? $post->title : __('sirsoft-board::messages.post.secret_post_title')),
                        'content' => null,
                        'category' => $listDenied ? null : $post->category,
                        // 목록에서 빠지는 문의는 비밀글 표시도 싣지 않는다 — 소비자가 비밀글 자리표시 제목을 채워 행을 되살리지 않게
                        'is_secret' => ! $listDenied && $isSecret,
                        'can_view_secret' => $canViewSecret,
                        'list_denied' => $listDenied,
                        'content_hidden' => true,
                        'status' => $post->status?->value,
                        'view_count' => $listDenied ? null : $post->view_count,
                        'created_at' => $listDenied ? null : $post->created_at?->toIso8601String(),
                        'updated_at' => $listDenied ? null : $post->updated_at?->toIso8601String(),
                        'attachments' => [],
                        'reply' => null,
                    ];
                }

                return [
                    'id' => $post->id,
                    'board_id' => $post->board_id,
                    'board_slug' => $post->board?->slug,
                    'parent_id' => $post->parent_id,
                    'user_id' => $post->user_id,
                    'author_name' => $post->author_name,
                    'title' => $canViewSecret
                        ? $post->title
                        : __('sirsoft-board::messages.post.secret_post_title'),
                    'content' => $canViewSecret ? $post->content : null,
                    'category' => $post->category,
                    'is_secret' => $isSecret,
                    // 서버가 요청자 신원으로 내린 열람 판정(SSoT). 소비 서비스가 이 값으로
                    // 마스킹을 재확인(이중 방어)할 수 있도록 함께 실어 보낸다. 소비측은 자기
                    // 권한을 재계산하지 말고 이 값만 신뢰해야 게이트 강도가 갈리지 않는다.
                    'can_view_secret' => $canViewSecret,
                    'status' => $post->status?->value,
                    'view_count' => $post->view_count,
                    'created_at' => $post->created_at?->toIso8601String(),
                    'updated_at' => $post->updated_at?->toIso8601String(),
                    // 첨부파일 목록 (비밀글 비열람자는 빈 배열)
                    'attachments' => $canViewSecret
                        ? $post->attachments->map(fn ($a) => [
                            'id' => $a->id,
                            'original_filename' => $a->original_filename,
                            'size' => $a->size,
                            'size_formatted' => $a->size_formatted,
                            'is_image' => $a->is_image,
                            'preview_url' => $a->preview_url,
                            'download_url' => $a->download_url,
                        ])->values()->all()
                        : [],
                    // 답변 게시글 (parent_id가 있는 자식 글, 비밀글 비열람자는 null)
                    'reply' => $canViewSecret ? $this->getReplyForPost($post, $gated) : null,
                    'list_denied' => false,
                    'content_hidden' => false,
                ];
            })->all();
        } catch (\Exception $e) {
            Log::error('EcommerceInquiryHookListener: Post 목록 조회 실패', [
                'ids' => $ids,
                'error' => $e->getMessage(),
            ]);

            return $carry;
        }
    }

    /**
     * 문의 한 건을 요청자가 목록·본문으로 볼 수 있는지 판정합니다 (1.3.4 D14·S20).
     *
     * @param  Post  $post  문의 글
     * @return array{0: bool, 1: bool} [목록 거부, 본문 가림] — 본인 문의는 둘 다 false
     */
    private function inquiryVisibility(Post $post): array
    {
        $board = $post->board;

        if ($board === null || $this->isOwnInquiry($post)) {
            return [false, false];
        }

        // 목록 보기의 「본인 글만」·「소유역할」 범위도 게시판 목록과 같게 본다(D14·S3)
        $listDenied = ! BoardReadGate::canList($board)
            || ! BoardReadScope::allowsItem($board->slug, $post->user_id !== null ? (int) $post->user_id : null, 'posts.list');

        // 블라인드한 문의는 작성자와 게시판 관리자만 본문을 본다 — 게시판 글 상세와 같은 규칙이다
        return [$listDenied, $listDenied || ! BoardReadGate::canOpen($board, $post) || $this->isBlindedForViewer($post)];
    }

    /**
     * 요청자가 쓴 문의인지 확인합니다.
     *
     * @param  Post  $post  문의 글
     * @return bool 본인 문의면 true
     */
    private function isOwnInquiry(Post $post): bool
    {
        return Auth::check() && (int) $post->user_id === (int) Auth::id();
    }

    /**
     * 블라인드된 글이고 요청자가 그 본문을 볼 수 없는지 판정합니다.
     *
     * @param  Post  $post  문의 또는 답변 글
     * @return bool 가려야 하면 true
     */
    private function isBlindedForViewer(Post $post): bool
    {
        // audit:allow listener-formrequest-bypass reason: 입력값이 아니라 게시판 관리 권한 판정의 요청 문맥만 넘긴다
        return $post->status === PostStatus::Blinded && ! app(PostContentGate::class)->canViewBlinded(
            $post->user_id !== null ? (int) $post->user_id : null,
            request(),
            $post->board?->slug,
        );
    }

    /**
     * 이 요청이 사용자 쪽 문의 목록인지 (관리자 화면이면 문의 관리 권한으로 열리므로 게시판 권한을 곱하지 않는다).
     *
     * @return bool 사용자 화면 요청이면 true
     */
    private function isPublicInquiryRequest(): bool
    {
        // audit:allow listener-formrequest-bypass reason: 입력값이 아니라 라우트 이름(관리자·사용자 화면 구분)만 읽는다 — 이커머스 훅 인자는 바꾸지 않는다(1.3.4 S20)
        $name = (string) (request()->route()?->getName() ?? '');

        return ! str_contains($name, '.admin.');
    }

    /**
     * 게시판 slug로 게시판 설정 전체 반환
     *
     * 이커머스 문의 작성/목록 페이지에서 게시판 설정을 동적으로 반영할 때 사용합니다.
     *
     * @param  array  $carry  이전 필터 결과 (초기값: [])
     * @param  string  $slug  게시판 슬러그
     * @return array 게시판 설정 배열
     */
    public function getBoardSettings(array $carry, string $slug): array
    {
        try {
            $board = $this->boardRepository->findBySlug($slug);

            if (! $board) {
                return $carry;
            }

            $gated = $this->isPublicInquiryRequest();

            return [
                // 요청자가 문의 게시판의 목록·글을 볼 수 있는지(1.3.4 D14·S20) — 상품 상세 문의 탭이 문구와 행 가림에 쓴다.
                // 본인 문의는 이 값과 무관하게 보인다(getByIds 가 행마다 판정)
                'list_denied' => $gated && ! BoardReadGate::canList($board),
                'content_hidden' => $gated && ! BoardReadGate::canRead($board),
                'secret_mode' => $board->secret_mode?->value ?? 'disabled',
                'categories' => $board->categories ?? [],
                'use_file_upload' => (bool) $board->use_file_upload,
                'max_file_count' => $board->max_file_count ?? 5,
                'max_file_size' => $board->max_file_size ?? 10,
                'allowed_extensions' => $board->allowed_extensions ?? [],
                'min_title_length' => $board->min_title_length ?? 2,
                'max_title_length' => $board->max_title_length ?? 200,
                'min_content_length' => $board->min_content_length ?? 10,
                'max_content_length' => $board->max_content_length ?? 10000,
                'attachment_upload_url' => '/api/modules/sirsoft-board/boards/'.$board->slug.'/attachments',
                'attachment_delete_url' => '/api/modules/sirsoft-board/boards/'.$board->slug.'/attachments/:id',
            ];
        } catch (\Exception $e) {
            Log::error('EcommerceInquiryHookListener: 게시판 설정 조회 실패', [
                'slug' => $slug,
                'error' => $e->getMessage(),
            ]);

            return $carry;
        }
    }

    /**
     * 문의 게시글 수정
     *
     * Post가 속한 Board의 slug를 직접 조회하여 사용합니다.
     * inquiry.board_slug 설정이 변경되어도 기존 문의를 안전하게 수정할 수 있습니다.
     *
     * @param  mixed  $carry  이전 필터 결과
     * @param  string  $slug  게시판 슬러그 (무시됨 — Post 소속 Board slug 우선)
     * @param  int  $postId  수정할 Post ID
     * @param  array  $data  수정 데이터
     * @return mixed 처리 결과 (처리하지 않으면 이전 필터 결과)
     */
    public function updatePost(mixed $carry, string $slug, int $postId, array $data): mixed
    {
        try {
            $post = $this->postRepository->findWithBoard($postId);

            if (! $post || ! $post->board) {
                throw new ModelNotFoundException("Post {$postId} or its board could not be found.");
            }

            // 「항상 비밀글」 게시판의 문의는 수정해도 비밀로 남는다
            if ($post->board->secret_mode === SecretMode::Always) {
                $data['is_secret'] = true;
            }

            // 제목을 비워 보내면 저장된 제목을 그대로 둔다
            if (array_key_exists('title', $data) && trim((string) $data['title']) === '') {
                unset($data['title']);
            }

            // 비밀로 바뀌는 문의의 제목이 내용 앞부분이면 목록에 내용이 남으므로 기본 제목으로 바꾼다
            if (! empty($data['is_secret']) && ! $post->is_secret) {
                $title = (string) ($data['title'] ?? $post->title);

                if ($this->isGeneratedTitle($title, $post->content) || $this->isGeneratedTitle($title, $data['content'] ?? null)) {
                    $data['title'] = $this->inquiryTitle($data, true);
                }
            }

            $attachmentIds = $data['attachment_ids'] ?? [];
            $this->postService->updatePost($post->board->slug, $postId, $data, $attachmentIds);
        } catch (ModelNotFoundException $e) {
            Log::warning('EcommerceInquiryHookListener: Post 수정 실패 - 게시글 또는 게시판 없음', [
                'post_id' => $postId,
                'error' => $e->getMessage(),
            ]);

            throw new \RuntimeException(
                __('sirsoft-board::messages.inquiry.board_changed')
            );
        } catch (\Exception $e) {
            Log::error('EcommerceInquiryHookListener: Post 수정 실패', [
                'post_id' => $postId,
                'error' => $e->getMessage(),
            ]);

            throw new \RuntimeException(
                __('sirsoft-board::messages.inquiry.update_failed')
            );
        }

        return $carry;
    }

    /**
     * 문의의 비밀 여부가 바뀐 뒤 답변을 맞춥니다 (`sirsoft-ecommerce.inquiry.sync_secret` 필터 훅).
     *
     * 비밀로 바뀌면 하위 글을 모두 비밀로 바꾼다. 공개로 바뀌면 상품 화면에 보이는 답변 1건만 공개로 바꾼다 —
     * 다른 사람이 일부러 비밀로 쓴 하위 글은 공개하지 않는다. 문의 제목을 이어받은 `Re:` 제목은 새 제목으로 맞춘다.
     * 「항상 비밀글」 게시판에서는 공개로 바뀐 문의를 다시 비밀로 두고 답변도 비밀로 맞춘다.
     * 글 수정 트랜잭션 안에서 불리므로 실패하면 예외를 그대로 던져 문의 수정까지 되돌린다.
     *
     * @param  mixed  $carry  이전 필터 결과
     * @param  int  $postId  문의 글 ID
     * @param  bool  $isSecret  바뀐 비밀 여부
     * @param  string|null  $previousTitle  바뀌기 전 문의 제목
     * @return mixed 바꾼 답변 수 (문의를 찾지 못하면 이전 필터 결과)
     */
    public function syncSecret(mixed $carry, int $postId, bool $isSecret, ?string $previousTitle = null): mixed
    {
        $post = $this->postRepository->findWithBoard($postId);

        if ($post === null || $post->board === null) {
            return $carry;
        }

        $slug = $post->board->slug;

        // 관리자 글 수정은 비밀글 모드를 강제하지 않는다 — 여기서 막지 않으면 문의와 답변이 함께 공개된다
        if (! $isSecret && $post->board->secret_mode === SecretMode::Always) {
            $isSecret = true;
            $post = $this->postRepository->saveWithoutTouching($post, ['is_secret' => true]);
        }

        // 게시판 글 수정 화면은 updatePost() 를 거치지 않으므로 내용 앞부분으로 만든 제목을 여기서도 바꾼다
        if ($isSecret && $this->isGeneratedTitle((string) $post->title, $post->content)) {
            $post = $this->postRepository->update($slug, $postId, ['title' => $this->inquiryTitle([], true)]);
        }

        // 휴지통의 답변도 비밀로 바꾼다 — 나중에 복원하면 비밀 문의의 답변이 공개로 되살아난다
        $replies = $isSecret
            ? $this->postRepository->getWithTrashedByIds((int) $post->board_id, $this->postRepository->collectDescendantIds($slug, $postId))
            : array_filter([$this->postRepository->findFirstReplyWithBoard($postId)]);

        $changed = 0;
        foreach ($replies as $reply) {
            $values = (bool) $reply->is_secret === $isSecret ? [] : ['is_secret' => $isSecret];

            if ($previousTitle !== null && $previousTitle !== '' && $previousTitle !== $post->title
                && preg_match('/^((?:Re: )+)'.preg_quote($previousTitle, '/').'$/u', (string) $reply->title, $matches) === 1) {
                $values['title'] = $matches[1].$post->title;
            }

            if ($values !== []) {
                $this->postRepository->saveWithoutTouching($reply, $values);
                $changed++;
            }
        }

        return $changed;
    }

    /**
     * 문의 게시글 삭제
     *
     * Post가 속한 Board의 slug를 직접 조회하여 사용합니다.
     * inquiry.board_slug 설정이 변경되어도 기존 문의를 안전하게 삭제할 수 있습니다.
     *
     * @param  mixed  $carry  이전 필터 결과
     * @param  string  $slug  게시판 슬러그 (무시됨 — Post 소속 Board slug 우선)
     * @param  int  $postId  삭제할 Post ID
     * @return mixed 처리 결과 (처리하지 않으면 이전 필터 결과)
     */
    public function deletePost(mixed $carry, string $slug, int $postId): mixed
    {
        try {
            $post = $this->postRepository->findWithBoard($postId);

            if (! $post || ! $post->board) {
                throw new ModelNotFoundException("Post {$postId} or its board could not be found.");
            }

            // 이커머스 경로: 알림 발송 SKIP (createPost와 동일한 skip_notification 패턴).
            // cascade_replies: 훅 경유 삭제는 게시판 답글 삭제 정책(block)과 무관하게 답변을
            // 함께 정리한다 — 문의 답변은 시스템 생성이므로 정책에 막히면 안 되고,
            // 기설치본의 다건 고아 답변도 cascade 스윕이 함께 정리한다.
            $this->postService->deletePost($post->board->slug, $postId, options: [
                'skip_notification' => true,
                'cascade_replies' => true,
            ]);
        } catch (ModelNotFoundException $e) {
            Log::warning('EcommerceInquiryHookListener: Post 삭제 실패 - 게시글 또는 게시판 없음', [
                'post_id' => $postId,
                'error' => $e->getMessage(),
            ]);

            throw new \RuntimeException(
                __('sirsoft-board::messages.inquiry.board_changed')
            );
        } catch (\Exception $e) {
            Log::error('EcommerceInquiryHookListener: Post 삭제 실패', [
                'post_id' => $postId,
                'error' => $e->getMessage(),
            ]);

            throw new \RuntimeException(
                __('sirsoft-board::messages.inquiry.delete_failed')
            );
        }

        return $carry;
    }

    /**
     * 답변(Reply) 게시글 수정
     *
     * 부모 Post의 첫 번째 Reply를 조회하고, Reply가 속한 Board의 slug를 직접 사용합니다.
     * inquiry.board_slug 설정이 변경되어도 기존 답변을 안전하게 수정할 수 있습니다.
     *
     * @param  mixed  $carry  이전 필터 결과
     * @param  string  $slug  게시판 슬러그 (무시됨 — Post 소속 Board slug 우선)
     * @param  int  $parentPostId  부모 문의 Post ID
     * @param  array  $data  수정 데이터 (content)
     * @return mixed 처리 결과 (처리하지 않으면 이전 필터 결과)
     */
    public function updateReplyPost(mixed $carry, string $slug, int $parentPostId, array $data): mixed
    {
        try {
            $reply = $this->postRepository->findFirstReplyWithBoard($parentPostId);

            if (! $reply) {
                throw new \RuntimeException(
                    __('sirsoft-board::messages.inquiry.reply_not_found')
                );
            }

            if (! $reply->board) {
                throw new ModelNotFoundException("Reply Post {$reply->id}'s board could not be found.");
            }

            $this->postService->updatePost($reply->board->slug, $reply->id, $data);
        } catch (\RuntimeException $e) {
            throw $e;
        } catch (ModelNotFoundException $e) {
            Log::warning('EcommerceInquiryHookListener: Reply Post 수정 실패 - 게시글 또는 게시판 없음', [
                'parent_post_id' => $parentPostId,
                'error' => $e->getMessage(),
            ]);

            throw new \RuntimeException(
                __('sirsoft-board::messages.inquiry.board_changed')
            );
        } catch (\Exception $e) {
            Log::error('EcommerceInquiryHookListener: Reply Post 수정 실패', [
                'parent_post_id' => $parentPostId,
                'error' => $e->getMessage(),
            ]);

            throw new \RuntimeException(
                __('sirsoft-board::messages.inquiry.reply_update_failed')
            );
        }

        return $carry;
    }

    /**
     * 답변(Reply) 게시글 삭제
     *
     * 부모 Post의 첫 번째 Reply를 조회하고, Reply가 속한 Board의 slug를 직접 사용합니다.
     * inquiry.board_slug 설정이 변경되어도 기존 답변을 안전하게 삭제할 수 있습니다.
     *
     * @param  mixed  $carry  이전 필터 결과
     * @param  string  $slug  게시판 슬러그 (무시됨 — Post 소속 Board slug 우선)
     * @param  int  $parentPostId  부모 문의 Post ID
     * @return mixed 처리 결과 (처리하지 않으면 이전 필터 결과)
     */
    public function deleteReplyPost(mixed $carry, string $slug, int $parentPostId): mixed
    {
        try {
            $reply = $this->postRepository->findFirstReplyWithBoard($parentPostId);

            if (! $reply) {
                throw new \RuntimeException(
                    __('sirsoft-board::messages.inquiry.reply_not_found')
                );
            }

            if (! $reply->board) {
                throw new ModelNotFoundException("Reply Post {$reply->id}'s board could not be found.");
            }

            // 이커머스 경로: 알림 발송 SKIP (createPost와 동일한 skip_notification 패턴).
            // cascade_replies: 답변 밑에 달린 자식 글까지 함께 정리 (정책 무관 — 시스템 생성 답변)
            $this->postService->deletePost($reply->board->slug, $reply->id, options: [
                'skip_notification' => true,
                'cascade_replies' => true,
            ]);
        } catch (\RuntimeException $e) {
            throw $e;
        } catch (ModelNotFoundException $e) {
            Log::warning('EcommerceInquiryHookListener: Reply Post 삭제 실패 - 게시글 또는 게시판 없음', [
                'parent_post_id' => $parentPostId,
                'error' => $e->getMessage(),
            ]);

            throw new \RuntimeException(
                __('sirsoft-board::messages.inquiry.board_changed')
            );
        } catch (\Exception $e) {
            Log::error('EcommerceInquiryHookListener: Reply Post 삭제 실패', [
                'parent_post_id' => $parentPostId,
                'error' => $e->getMessage(),
            ]);

            throw new \RuntimeException(
                __('sirsoft-board::messages.inquiry.reply_delete_failed')
            );
        }

        return $carry;
    }

    /**
     * 부모 문의 Post 의 살아있는 답변 수 반환 (`sirsoft-ecommerce.inquiry.count_replies` 필터 훅)
     *
     * 이커머스 모듈이 답변 삭제 후 `is_answered` 재계산, 게시판 직권 삭제 시 답변완료
     * 해제 판정에 사용합니다. SoftDeletes 전역 스코프가 삭제된 답변을 제외하므로
     * "살아있는 답변" 만 집계됩니다.
     *
     * @param  mixed  $carry  이전 필터 결과 (초기값: null = 판정 불가)
     * @param  int  $parentPostId  부모 문의 Post ID
     * @return int|null 살아있는 답변 수 (조회 실패 시 이전 필터 결과 유지 — null 이면 소비측이 판정 불가로 no-op)
     */
    public function countReplies(mixed $carry, int $parentPostId): ?int
    {
        try {
            return $this->postRepository->countRepliesByParentId($parentPostId);
        } catch (\Exception $e) {
            Log::error('EcommerceInquiryHookListener: 답변 수 조회 실패', [
                'parent_post_id' => $parentPostId,
                'error' => $e->getMessage(),
            ]);

            // 실패를 0(답변 없음)으로 접으면 소비측이 답변완료를 오해제한다 —
            // 판정 불가(null)를 그대로 흘려보낸다.
            return is_numeric($carry) ? (int) $carry : null;
        }
    }

    /**
     * 샘플 문의 글(과 선택적 답변 글)을 생성합니다 (`sirsoft-ecommerce.inquiry.seed_sample_post` 필터 훅).
     *
     * 이커머스 샘플 시더 전용 계약입니다. 시더가 게시판 모델을 직접 만들지 않도록 게시판이
     * 대신 글을 만들어 `inquiry.create` 와 같은 모양(post_id·inquirable_type)으로 돌려줍니다.
     * 운영 경로(`createAndReturn`)와 달리 서비스 훅·알림·활동 기록을 거치지 않고 저장소로
     * 바로 만듭니다 — 샘플은 작성 시각을 과거로 흩뿌려야 하고, 시딩이 알림을 보내면 안 됩니다.
     * 그 훅 리스너가 맡던 건수(게시판 글 수, 질문의 답변 수)는 여기서 다시 셉니다.
     *
     * $question 키: title, content, user_id, author_name, password(평문 — 여기서 해시),
     * is_secret, created_at. $reply 키: content, user_id, created_at (없으면 답변 없음).
     *
     * @param  mixed  $carry  이전 필터 결과 (초기값: null)
     * @param  string  $slug  문의 게시판 슬러그
     * @param  array<string, mixed>  $question  문의 글 데이터
     * @param  array<string, mixed>|null  $reply  답변 글 데이터 (없으면 null)
     * @return array|null 성공 시 ['post_id' => int, 'inquirable_type' => string], 게시판이 없으면 이전 결과
     */
    public function seedSamplePost(mixed $carry, string $slug, array $question, ?array $reply = null): ?array
    {
        $board = $this->boardRepository->findBySlug($slug);

        if (! $board) {
            return is_array($carry) ? $carry : null;
        }

        $post = $this->postRepository->create($slug, [
            'board_id' => $board->id,
            'title' => (string) ($question['title'] ?? __('sirsoft-board::messages.inquiry.default_title')),
            'content' => (string) ($question['content'] ?? ''),
            'content_mode' => 'text',
            'user_id' => $question['user_id'] ?? null,
            'author_name' => $question['author_name'] ?? null,
            'password' => ! empty($question['password']) ? Hash::make((string) $question['password']) : null,
            'ip_address' => '127.0.0.1',
            'is_secret' => (bool) ($question['is_secret'] ?? false),
            'status' => PostStatus::Published,
            'created_at' => $question['created_at'] ?? now(),
        ]);

        if ($reply !== null) {
            $this->postRepository->create($slug, [
                'board_id' => $board->id,
                'title' => 'Re: '.$post->title,
                'content' => (string) ($reply['content'] ?? ''),
                'content_mode' => 'text',
                'user_id' => $reply['user_id'] ?? null,
                'ip_address' => '127.0.0.1',
                'is_secret' => (bool) $post->is_secret,
                'status' => PostStatus::Published,
                'parent_id' => $post->id,
                'depth' => 1,
                'created_at' => $reply['created_at'] ?? now(),
            ]);

            $this->postRepository->recalculateRepliesCount($post->id);
        }

        // 서비스 훅(post.after_create)을 거치지 않으므로 그 훅 리스너가 맡는 게시판 글 수도 여기서 다시 센다 —
        // 빠뜨리면 상품 문의 게시판 목록·관리자 게시판 목록의 글 수가 0 으로 남는다
        $this->boardRepository->recalculatePostsCount($board->id);

        return [
            'post_id' => $post->id,
            'inquirable_type' => Post::class,
        ];
    }

    /**
     * 재시드 전 기존 샘플 문의 글을 영구 삭제합니다 (`sirsoft-ecommerce.inquiry.purge_sample_posts` 필터 훅).
     *
     * 이커머스는 정리할 샘플 문의의 `inquirable_type => [inquirable_id, ...]` 묶음을 넘기고,
     * 게시판은 자기 글 타입(Post) 묶음만 지웁니다 — 다른 타입은 게시판의 것이 아니므로 건드리지
     * 않습니다. 넘겨받은 글에 달린 답변(parent_id 로 이어진 글)과 그 글들의 댓글·첨부(파일 포함)·반응·스크랩도
     * 함께 지우고, 게시판의 글·댓글 수를 다시 셉니다. 같은 게시판의 다른 글(운영자가 실제 문의에 단
     * 답변 포함)은 지우지 않습니다(SB-1).
     *
     * @param  mixed  $carry  이전 필터 결과 (초기값: 0)
     * @param  string  $slug  문의 게시판 슬러그
     * @param  array<string, array<int, int>>  $inquirables  타입별 글 ID 묶음
     * @return int 삭제한 글 수 (게시판이 없으면 이전 결과)
     */
    public function purgeSamplePosts(mixed $carry, string $slug, array $inquirables): int
    {
        $board = $this->boardRepository->findBySlug($slug);

        if (! $board) {
            return is_numeric($carry) ? (int) $carry : 0;
        }

        $ids = array_values(array_filter(
            array_map('intval', $inquirables[Post::class] ?? []),
            fn (int $id) => $id > 0
        ));

        if ($ids === []) {
            return 0;
        }

        // 운영자가 샘플 문의 답변에 첨부를 달았을 수 있다 — 행만 지우면 파일이 저장소에 고아로 남으므로
        // 첨부 서비스로 파일과 행을 먼저 정리한다
        $postIds = $this->postRepository->collectWithRepliesIds($board->id, $ids);
        if ($postIds === []) {
            return 0;
        }
        $this->attachmentService->purgeByPostIds($postIds);
        // 파일 삭제 실패로 남은 본문 미디어 행도 골격으로 지워 core.content_media.before_delete 를 거치게 한다 —
        // 아래 일괄 영구 삭제는 남은 일반 첨부 행만 지운다
        $this->attachmentService->purgeContentMediaByPostIds($postIds);

        // 반응·스크랩·링크·첨부 행·댓글·글을 각 리포지토리로 한 트랜잭션에 지운다 — 순서는 서비스가 정한다
        $deleted = $this->postService->purgePostsWithReplies($board->id, $postIds);

        // 원시 삭제라 모델 이벤트의 건수 동기화를 거치지 않는다 — 게시판 캐시 컬럼을 다시 센다
        $this->boardRepository->recalculatePostsCount($board->id);
        $this->boardRepository->recalculateCommentsCount($board->id);

        return $deleted;
    }

    // ─── 내부 유틸리티 ────────────────────────────────────────

    /**
     * 게시글의 답변(자식 글) 조회
     *
     * @param  Post  $post  부모 게시글
     * @param  bool  $gated  열람 권한 판정을 거칠지 여부
     * @return array|null 답변 데이터 또는 null
     */
    private function getReplyForPost(Post $post, bool $gated = false): ?array
    {
        $reply = $post->replies
            ->sortBy('created_at')
            ->first();

        if (! $reply) {
            return null;
        }

        // 답변이 비밀글이면 답변 자체도 게이트를 거친다 — 문의가 공개여도 비밀 답변 원문은 열람 권한자
        // (문의 작성자·비밀번호 인증자·권한자 — 경로 규칙상 원글을 열 수 있는 사람)에게만 나간다.
        // 부모·게시판 관계를 이미 쥔 인스턴스로 채워 판정이 다시 읽지 않게 한다.
        $reply->setRelation('parent', $post);
        if ($post->relationLoaded('board')) {
            $reply->setRelation('board', $post->board);
        }
        $canViewReply = ! $reply->is_secret || PostResource::canViewSecretForPost($reply);

        // 사용자 화면이면 답변글 자체의 읽기 범위(소유역할 등)와 블라인드도 본다. 내 문의에 달린 답변은 범위 밖이어도 본다
        if ($canViewReply && $gated && $post->board !== null) {
            $canViewReply = ($this->isOwnInquiry($post) || BoardReadGate::canOpen($post->board, $reply)) && ! $this->isBlindedForViewer($reply);
        }

        return [
            'id' => $reply->id,
            'content' => $canViewReply ? $reply->content : null,
            'created_at' => $reply->created_at?->toIso8601String(),
        ];
    }
}
