<?php

namespace Modules\Sirsoft\Ecommerce\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use App\Extension\HookManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductInquiryRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\ProductInquiryService;

/**
 * 게시판 이벤트 훅 리스너 (이커머스 문의 연동)
 *
 * 게시판 Post 삭제/복원 이벤트를 수신하여 문의 피벗 데이터를 관리합니다.
 * - sirsoft-board.post.after_delete → 질문 글 삭제 시 피벗 소프트 삭제, 답변 글 삭제 시 답변완료 재계산
 * - sirsoft-board.post.after_restore → 질문 글 복원 시 피벗 복원, 답변 글 복원 시 답변완료 재마킹
 * - sirsoft-board.post.before_update_commit → 문의의 비밀 여부가 바뀌면 답변도 맞추도록 게시판에 요청
 * - sirsoft-board.board.posts.before_force_delete → 게시판 삭제 시 삭제될 글의 피벗 일괄 정리
 * - sirsoft-board.post.filter_relocate_block_reason → 상품 문의 글을 다른 게시판으로 옮기지 못하게 막음
 * - sirsoft-board.group.filter_restriction_block_reason → 상품 문의 게시판을 접근 제한 그룹에 넣지 못하게 막음
 * - sirsoft-ecommerce.inquiry.store_validation_rules → 게시판 설정 기반 동적 검증 규칙 주입
 * - sirsoft-ecommerce.inquiry.update_validation_rules → 게시판 설정 기반 동적 검증 규칙 주입
 */
class ProductInquiryBoardListener implements HookListenerInterface
{
    /**
     * ProductInquiryBoardListener 생성자
     *
     * @param  ProductInquiryRepositoryInterface  $repository  문의 리포지토리
     * @param  ProductInquiryService  $inquiryService  문의 서비스
     */
    public function __construct(
        protected ProductInquiryRepositoryInterface $repository,
        protected ProductInquiryService $inquiryService
    ) {}

    /**
     * 구독할 훅 목록 반환
     *
     * @return array
     */
    public static function getSubscribedHooks(): array
    {
        return [
            // 게시판 Post 삭제 후 피벗 정리 (Action 훅)
            // sync: 큐 워커 미가동 환경에서 피벗 정리가 누락되지 않도록 동기 실행 (N3)
            'sirsoft-board.post.after_delete' => [
                'method' => 'handlePostDeleted',
                'priority' => 20,
                'sync' => true,
            ],
            // 게시판 Post 복원 후 피벗 복원/재마킹 (Action 훅)
            'sirsoft-board.post.after_restore' => [
                'method' => 'handlePostRestored',
                'priority' => 20,
                'sync' => true,
            ],
            // 글 수정 트랜잭션 안 — 상품 문의 화면과 게시판 글 수정 화면을 모두 덮는다 (Action 훅)
            'sirsoft-board.post.before_update_commit' => [
                'method' => 'handlePostUpdating',
                'priority' => 20,
                'sync' => true,
            ],
            // 게시판 삭제 시 삭제될 글 ID 벌크 통지 → 피벗 정리 (Action 훅, board 1.0.4+)
            // 트랜잭션 내부에서 chunk 당 1회 다회 발화 — 멱등 처리 의무
            'sirsoft-board.board.posts.before_force_delete' => [
                'method' => 'handleBoardPostsForceDeleting',
                'priority' => 20,
                'sync' => true,
            ],
            // 상품 문의 글의 게시판 이동 차단 (Filter 훅, board 1.3.3+)
            'sirsoft-board.post.filter_relocate_block_reason' => [
                'method' => 'blockInquiryRelocation',
                'priority' => 10,
                'type' => 'filter',
            ],
            // 상품 문의 게시판을 접근 제한 그룹에 넣지 못하게 막음 (Filter 훅, board 1.3.4+) —
            // 상품 화면의 문의 목록은 게시판 읽기 판정을 거치지 않아 제한 그룹에 들어가면 그대로 노출된다
            'sirsoft-board.group.filter_restriction_block_reason' => [
                'method' => 'blockInquiryBoardRestriction',
                'priority' => 10,
                'type' => 'filter',
            ],
            // 문의 작성 폼 검증 규칙에 게시판 설정 기반 동적 규칙 주입 (Filter 훅)
            'sirsoft-ecommerce.inquiry.store_validation_rules' => [
                'method' => 'injectBoardValidationRules',
                'priority' => 10,
                'type' => 'filter',
            ],
            // 문의 수정 폼 검증 규칙에 게시판 설정 기반 동적 규칙 주입 (Filter 훅)
            'sirsoft-ecommerce.inquiry.update_validation_rules' => [
                'method' => 'injectBoardValidationRules',
                'priority' => 10,
                'type' => 'filter',
            ],
        ];
    }

    /**
     * 기본 훅 핸들러 (HookListenerInterface 필수 메서드)
     *
     * @param  mixed  ...$args  훅 인자
     * @return void
     */
    public function handle(...$args): void
    {
        // 개별 메서드에서 처리
    }

    /**
     * 게시판 Post 삭제 후 문의 피벗 정리
     *
     * 질문 글 삭제: 연결된 문의 피벗을 소프트 삭제합니다. 이커머스 경로에서는
     * ProductInquiryService::deleteInquiry()가 피벗을 직접 삭제하므로 이 리스너가
     * 실행되더라도 이미 삭제된 피벗이면 deleteByInquirableIds가 0건 처리합니다(멱등).
     *
     * 답변 글 삭제(N4): 게시판 관리자가 답변 글을 직접 지운 경우 — 부모(질문) 피벗의
     * `is_answered` 를 잔여 답변 수 기준으로 재계산합니다. 종전에는 이 분기가 없어
     * "답변완료" 인데 답변이 없는 상태가 남았습니다.
     *
     * @param  object  $post  삭제된 Post 객체
     * @param  string  $slug  게시판 슬러그
     * @param  array  $options  삭제 옵션
     * @return void
     */
    public function handlePostDeleted(?object $post, string $slug, array $options = []): void
    {
        if ($post === null) {
            return; // 큐 워커 시점에 모델이 이미 사라진 경우 스킵
        }

        try {
            // 답변 글(자식 Post) 분기: 부모 문의의 답변완료 상태 재계산
            if (! empty($post->parent_id)) {
                $pivot = $this->repository->findByInquirable(get_class($post), (int) $post->parent_id);

                if ($pivot && $pivot->is_answered) {
                    // 기본값을 null(판정 불가)로 두고, 공급자(board 모듈 리스너)가 실제
                    // 집계값을 실어야만 해제를 진행한다. 기본값 0 이면 공급자 부재
                    // (board 비활성/구버전)가 "답변 없음" 으로 읽혀 답변완료가 오해제된다.
                    $remaining = HookManager::applyFilters(
                        'sirsoft-ecommerce.inquiry.count_replies',
                        null,
                        (int) $post->parent_id
                    );

                    if ($remaining === null || ! is_numeric($remaining)) {
                        return; // 공급자 부재 — 판정 불가 시 상태를 건드리지 않는다
                    }

                    if ((int) $remaining === 0) {
                        $this->repository->unmarkAnswered($pivot);

                        Log::debug('ProductInquiryBoardListener: 답변 글 삭제 → 답변완료 해제', [
                            'reply_post_id' => $post->id,
                            'parent_post_id' => $post->parent_id,
                        ]);
                    }
                }

                return;
            }

            // 질문 글 분기: 피벗 소프트 삭제 (SoftDeletes 도입으로 복원 대칭 확보)
            $this->repository->deleteByInquirableIds(
                get_class($post),
                [$post->id]
            );

            Log::debug('ProductInquiryBoardListener: 문의 피벗 삭제 완료', [
                'post_id' => $post->id,
            ]);
        } catch (\Exception $e) {
            Log::error('ProductInquiryBoardListener: 문의 피벗 정리 실패', [
                'post_id' => $post->id ?? null,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 게시판 Post 복원 후 문의 피벗 복원/재마킹
     *
     * 질문 글 복원: 소프트 삭제됐던 피벗을 복원해 문의 목록에 다시 나타나게 합니다.
     * 답변 글 복원: 부모 문의 피벗을 답변완료로 재마킹합니다 (answered_at 은
     * markAsAnswered 가 기존 값을 보존).
     *
     * @param  object  $post  복원된 Post 객체
     * @param  string  $slug  게시판 슬러그
     * @return void
     */
    public function handlePostRestored(?object $post, string $slug): void
    {
        if ($post === null) {
            return;
        }

        try {
            // 답변 글 복원: 부모 문의를 답변완료로 재마킹
            if (! empty($post->parent_id)) {
                $pivot = $this->repository->findByInquirable(get_class($post), (int) $post->parent_id);

                if ($pivot && ! $pivot->is_answered) {
                    $this->repository->markAsAnswered($pivot);

                    Log::debug('ProductInquiryBoardListener: 답변 글 복원 → 답변완료 재마킹', [
                        'reply_post_id' => $post->id,
                        'parent_post_id' => $post->parent_id,
                    ]);
                }

                return;
            }

            // 질문 글 복원: 피벗 복원
            $restored = $this->repository->restoreByInquirable(get_class($post), (int) $post->id);

            if ($restored > 0) {
                Log::debug('ProductInquiryBoardListener: 문의 피벗 복원 완료', [
                    'post_id' => $post->id,
                    'restored' => $restored,
                ]);
            }
        } catch (\Exception $e) {
            Log::error('ProductInquiryBoardListener: 문의 피벗 복원 실패', [
                'post_id' => $post->id ?? null,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 상품 문의의 비밀 여부가 바뀌면 답변도 맞추도록 게시판에 요청합니다.
     *
     * 글 수정 트랜잭션 안에서 불린다. 답변을 맞추지 못하면 비밀 문의의 답변이 공개로 남으므로, 예외를 삼키지 않고 문의
     * 수정까지 되돌리게 한다.
     *
     * @param  object|null  $post  수정된 글
     * @param  string  $slug  게시판 슬러그
     * @param  array<string, mixed>  $data  수정 데이터
     * @param  array<string, mixed>  $snapshot  수정 전 글
     * @return void 반환값 없음
     */
    public function handlePostUpdating(?object $post, string $slug = '', array $data = [], array $snapshot = []): void
    {
        if ($post === null || ! empty($post->parent_id) || ! array_key_exists('is_secret', $snapshot)
            || (bool) $snapshot['is_secret'] === (bool) $post->is_secret
            || $this->repository->findByInquirable(get_class($post), (int) $post->id) === null) {
            return;
        }

        HookManager::applyFilters(
            'sirsoft-ecommerce.inquiry.sync_secret',
            null,
            (int) $post->id,
            (bool) $post->is_secret,
            isset($snapshot['title']) ? (string) $snapshot['title'] : null
        );
    }

    /**
     * 상품 문의와 연결된 글은 다른 게시판으로 옮기지 못하게 합니다.
     *
     * 문의 답변은 설정된 문의 게시판에 만들어지므로, 문의 글만 다른 게시판으로 가면 답변이 게시판을 가로질러 달린다.
     * 복사는 막지 않는다 — 복사본은 상품과 연결되지 않은 일반 글이다.
     *
     * @param  array{code: string, label: string}|null  $reason  앞선 구독자가 정한 사유
     * @param  object|null  $post  옮길 원글
     * @param  string  $action  처리 종류 (move | copy)
     * @param  object|null  $sourceBoard  원 게시판
     * @param  object|null  $targetBoard  대상 게시판
     * @return array{code: string, label: string}|null 막는 사유 (막지 않으면 받은 값 그대로)
     */
    public function blockInquiryRelocation(?array $reason, ?object $post = null, string $action = '', ?object $sourceBoard = null, ?object $targetBoard = null): ?array
    {
        if ($reason !== null || $action !== 'move' || $post === null || ! isset($post->id)) {
            return $reason;
        }

        // 글을 휴지통에 넣으면 연결도 함께 휴지통에 간다 — 옮긴 뒤 복원하면 되살아나므로 휴지통의 연결도 막는다
        return $this->repository->findByInquirable(get_class($post), (int) $post->id, withTrashed: true) === null
            ? null
            : ['code' => 'ecommerce_inquiry_linked', 'label' => __('sirsoft-ecommerce::messages.product_inquiry.relocate_blocked')];
    }

    /**
     * 상품 문의 게시판을 접근 제한 그룹에 넣거나, 문의 게시판이 든 그룹의 제한을 켜지 못하게 막습니다 (board 1.3.4+).
     *
     * 상품 화면의 문의 목록(`EcommerceInquiryHookListener::getByIds`)은 게시판 읽기 판정을 거치지 않는다 — 문의
     * 게시판이 접근 제한 그룹에 들어가면 명단 밖 회원에게 상품 화면으로 보인다. 그래서 들어가는 것 자체를 막는다.
     *
     * @param  array{code: string, label: string}|null  $reason  앞선 리스너가 정한 사유 (있으면 그대로 돌려준다)
     * @param  iterable<object>|null  $boards  대상 게시판 목록 (slug 를 가진 객체)
     * @return array{code: string, label: string}|null 막는 사유 (막지 않으면 받은 값 그대로)
     */
    public function blockInquiryBoardRestriction(?array $reason, ?iterable $boards = null): ?array
    {
        if ($reason !== null || $boards === null) {
            return $reason;
        }

        $inquirySlug = $this->inquiryService->getInquiryBoardSlug();

        if (! is_string($inquirySlug) || $inquirySlug === '') {
            return null;
        }

        foreach ($boards as $board) {
            if (is_object($board) && (string) ($board->slug ?? '') === $inquirySlug) {
                return ['code' => 'ecommerce_inquiry_board', 'label' => __('sirsoft-ecommerce::messages.product_inquiry.group_restriction_blocked')];
            }
        }

        return null;
    }

    /**
     * 게시판 삭제 시 삭제될 글 ID 벌크 수신 → 문의 피벗 소프트 삭제 (N2)
     *
     * 게시판 삭제는 글별 after_delete 훅 없이 하드 삭제되므로, 이 벌크 훅이 없으면
     * 피벗이 존재하지 않는 Post 를 가리킨 채 잔존합니다(역방향 고아). chunk 당 1회
     * 다회 발화되며 이미 삭제된 피벗은 0건 처리라 멱등합니다.
     *
     * 피벗의 inquirable_type 은 게시판이 훅 셋째 인자로 실어 보내는 글 모델 타입을 씁니다 —
     * 이커머스는 게시판 클래스 이름을 스스로 적지 않습니다(훅 전용 연동, 각자 자기 것만).
     * 타입을 싣지 않는 게시판(이전 판)이 발화하면 어느 피벗을 지울지 확정할 수 없으므로
     * 지우지 않고 경고만 남깁니다 — 남은 고아는 업그레이드 스텝 백필이 정리합니다.
     *
     * @param  object|null  $board  삭제 중인 게시판 모델
     * @param  array<int>  $postIds  삭제될 Post ID 배열 (withTrashed 포함)
     * @param  string|null  $postType  삭제될 글의 모델 타입 (피벗 inquirable_type 과 같은 값)
     * @return void
     */
    public function handleBoardPostsForceDeleting(?object $board, array $postIds = [], ?string $postType = null): void
    {
        if ($postIds === []) {
            return;
        }

        if ($postType === null || $postType === '') {
            Log::warning('ProductInquiryBoardListener: 게시판 삭제 훅에 글 타입이 없어 피벗 정리를 건너뜀', [
                'board_id' => $board->id ?? null,
                'count' => count($postIds),
            ]);

            return;
        }

        try {
            $deleted = $this->repository->deleteByInquirableIds($postType, $postIds);

            if ($deleted > 0) {
                Log::debug('ProductInquiryBoardListener: 게시판 삭제 → 문의 피벗 정리', [
                    'board_id' => $board->id ?? null,
                    'deleted' => $deleted,
                ]);
            }
        } catch (\Exception $e) {
            Log::error('ProductInquiryBoardListener: 게시판 삭제 피벗 정리 실패', [
                'board_id' => $board->id ?? null,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 게시판 설정 기반 동적 검증 규칙 주입
     *
     * 게시판의 제목/내용 길이, 분류, 첨부파일 설정을 읽어
     * StoreInquiryRequest의 검증 규칙에 동적으로 주입합니다.
     *
     * @param  array  $rules  기존 검증 규칙
     * @param  FormRequest  $request  요청 객체
     * @return array 게시판 설정이 반영된 검증 규칙
     */
    public function injectBoardValidationRules(array $rules, $request): array
    {
        try {
            $boardSlug = $this->inquiryService->getInquiryBoardSlug();

            if (! $boardSlug) {
                return $rules;
            }

            $settings = HookManager::applyFilters(
                'sirsoft-ecommerce.inquiry.get_settings',
                [],
                $boardSlug
            );

            if (empty($settings)) {
                return $rules;
            }

            // 제목 길이 규칙 (nullable이므로 제목 입력 시만 적용)
            $minTitle = $settings['min_title_length'] ?? 2;
            $maxTitle = $settings['max_title_length'] ?? 200;
            $rules['title'] = ['nullable', 'string', "min:{$minTitle}", "max:{$maxTitle}"];

            // 내용 길이 규칙
            $minContent = $settings['min_content_length'] ?? 10;
            $maxContent = $settings['max_content_length'] ?? 10000;
            $rules['content'] = ['required', 'string', "min:{$minContent}", "max:{$maxContent}"];

            // 분류 규칙 (categories 설정 있을 때만 in 검증)
            // nullable + sometimes: null이나 빈 문자열('')이면 검증 건너뜀
            $categories = $settings['categories'] ?? [];
            if (! empty($categories)) {
                $values = implode(',', array_column($categories, 'value') ?: $categories);
                $rules['category'] = ['sometimes', 'nullable', 'string', "in:{$values}"];
            }

        } catch (\Exception $e) {
            Log::error('ProductInquiryBoardListener: 검증 규칙 주입 실패', [
                'error' => $e->getMessage(),
            ]);
        }

        return $rules;
    }
}
