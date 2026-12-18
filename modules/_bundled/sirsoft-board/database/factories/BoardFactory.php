<?php

namespace Modules\Sirsoft\Board\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Sirsoft\Board\Models\Board;

/**
 * 게시판 팩토리
 *
 * 테스트용 게시판 데이터 생성
 */
class BoardFactory extends Factory
{
    /**
     * 모델 클래스
     */
    protected $model = Board::class;

    /**
     * 모델 기본 상태 정의
     */
    public function definition(): array
    {
        return [
            'name' => [
                'ko' => $this->faker->words(3, true),
                'en' => $this->faker->words(3, true),
            ],
            'slug' => $this->faker->unique()->lexify('test-board-??????'),
            'type' => 'basic',
            'is_active' => true,
            'display_order' => 0,
            'per_page' => 20,
            'per_page_mobile' => 15,
            'order_by' => 'created_at',
            'order_direction' => 'DESC',
            'secret_mode' => 'disabled',
            'use_comment' => true,
            'use_reply' => true,
            'comment_order' => 'ASC',
            'show_view_count' => false,
            'use_report' => false,
            // 반응·스크랩·답글 삭제 정책 — 관리자 폼으로 만든 게시판과 같은 모듈 기본값(SB-3).
            // 빠뜨리면 active_reaction_types 가 NULL 이라 반응이 꺼진 게시판이 만들어진다.
            'use_scrap' => true,
            'use_reaction' => true,
            'use_comment_reaction' => true,
            'active_reaction_types' => ['like'],
            'reply_delete_policy' => 'cascade',
            // 답변 순서·댓글 수 잠금·IP 표시·검색 포함 — 마이그레이션 DB 기본값과 같은 값.
            // 빠뜨리면 팩토리로 만든 게시판이 NULL 을 들고 있어 기존 시험이 깨진다.
            'reply_order' => 'oldest',
            'comment_lock_modify_count' => 0,
            'comment_lock_delete_count' => 0,
            'use_list_view' => false,
            'use_signature' => false,
            'content_tail' => null,
            'use_ip_view' => false,
            'ip_view_mask_octets' => 2,
            'ip_view_targets' => ['post', 'reply', 'comment'],
            // 기본 true — 기존 모든 활성 게시판이 통합검색 대상이던 동작을 유지한다.
            'use_search' => true,
            'show_relocation_history' => false,
            'allow_post_template_choice' => false,
            'secret_reply_visibility' => 'thread_path',
            'new_secret_visibility' => 'title',
            'use_rss' => false,
            'rss_include_content' => false,
            'rss_item_count' => 30,
            'use_file_upload' => false,
            'max_file_size' => 10, // 10MB
            'max_file_count' => 5,
            'allowed_extensions' => ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'zip'],
            'min_title_length' => 2,
            'max_title_length' => 200,
            'min_content_length' => 10,
            'max_content_length' => 10000,
            'min_comment_length' => 2,
            'max_comment_length' => 1000,
            'notify_admin_on_post' => true,
            'notify_author' => true,
            'blocked_keywords' => [],
            'categories' => [],
        ];
    }
}
