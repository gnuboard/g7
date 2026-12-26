<?php

namespace Modules\Sirsoft\Board\Support;

/**
 * 이커머스 상품 문의를 담는 게시판의 정의
 *
 * 샘플 시더와 자동 생성(`sirsoft-ecommerce.inquiry.ensure_board` 훅 응답)이 이 정의 하나를 함께 쓴다 —
 * 어느 쪽으로 만들어도 같은 게시판이 된다. 비밀글 필수, 답글 1단(판매자 답변), 댓글·반응·스크랩·신고·첨부 끔, 비회원 문의 가능.
 */
final class ProductInquiryBoardDefinition
{
    /** 기본 주소 이름 */
    public const SLUG = 'product-inquiry';

    /** 게시판 생성 데이터 (모듈 기본값 위에 덮는다) */
    public const ATTRIBUTES = [
        'name' => ['ko' => '상품 문의', 'en' => 'Product Q&A'],
        'slug' => self::SLUG,
        'description' => ['ko' => '상품에 대해 궁금한 점을 문의하세요', 'en' => 'Ask questions about products'],
        'type' => 'basic',
        'is_active' => true,
        'secret_mode' => 'always',
        'use_comment' => false,
        'use_reply' => true,
        'max_reply_depth' => 1,
        'max_comment_depth' => 1,
        'use_report' => false,
        'use_scrap' => false,
        'use_reaction' => false,
        'use_comment_reaction' => false,
        'use_file_upload' => false,
        'show_view_count' => false,
        'per_page' => 20,
        'new_display_hours' => 24,
        'notify_author' => true,
        'notify_admin_on_post' => true,
        // 기본값: posts_write = ['admin', 'user'] → guest 추가 (비회원도 상품 문의 가능).
        // 답변글 작성·HTML 사용(1.3.3)은 글쓰기와 같은 역할로 맞춘다 — 업그레이드 백필(posts.write 원본)과 같은 동작(계획 S5)
        'permissions' => [
            'posts_write' => ['roles' => ['admin', 'user', 'guest']],
            'posts_write-reply' => ['roles' => ['admin', 'user', 'guest']],
            'posts_use-html' => ['roles' => ['admin', 'user', 'guest']],
        ],
    ];
}
