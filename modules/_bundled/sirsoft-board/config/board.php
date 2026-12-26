<?php

return [
    /*
    |--------------------------------------------------------------------------
    | 첨부파일 저장 설정
    |--------------------------------------------------------------------------
    */
    'attachment' => [
        'disk' => env('SIRSOFT_BOARD_ATTACHMENT_DISK') ?: 'modules',
        // .env 로 디스크를 명시했는지 — 명시하면 환경설정 > 드라이버 「비공개 첨부 저장소」 선택보다 우선하고 화면이
        // 「.env 로 고정된 확장」으로 안내한다. env() 직접 호출은 config:cache 환경에서 null 로 고정되므로 config 에 태운다.
        // 빈 값(`SIRSOFT_BOARD_ATTACHMENT_DISK=`)은 미명시로 본다.
        'disk_explicit' => env('SIRSOFT_BOARD_ATTACHMENT_DISK') ?: null,
    ],

    /*
    |--------------------------------------------------------------------------
    | 비회원 업로드 소유 쿠키
    |--------------------------------------------------------------------------
    | 비회원이 올린 임시 첨부를 그 비회원이 지우고 순서를 바꿀 수 있게, 업로드 응답에 무작위 값 쿠키를 붙이고
    | 첨부 행에는 그 SHA-256 만 둔다(글에 연결되면 지운다). 쿠키 경로는 게시판 API 로 한정한다.
    |--------------------------------------------------------------------------
    */
    'guest_upload_cookie' => [
        'name' => 'g7_board_guest_upload',
        'minutes' => 1440,
    ],

    /*
    |--------------------------------------------------------------------------
    | 게시판별 권한 정의 (name, description)
    |--------------------------------------------------------------------------
    | 게시판별 동적 권한 생성 시 사용되는 권한 메타데이터입니다.
    | BoardPermissionService에서 permissions 테이블에 레코드 생성 시 사용됩니다.
    |
    | 권한 구조:
    | - admin.* : 관리자 권한 (type: admin, identifier: sirsoft-board.{slug}.admin.*)
    | - 일반 키 : 사용자 권한 (type: user, identifier: sirsoft-board.{slug}.*)
    |--------------------------------------------------------------------------
    */
    'board_permission_definitions' => [
        // ========================================
        // 관리자 권한 (type: admin)
        // ========================================
        'admin.posts.read' => [
            'name' => ['ko' => '게시글 조회 (관리자)', 'en' => 'View Posts (Admin)'],
            'description' => ['ko' => '관리자 페이지에서 게시글 조회', 'en' => 'View posts in admin page'],
            'scope' => ['resource_route_key' => 'post', 'owner_key' => 'user_id'],
        ],
        'admin.posts.write' => [
            'name' => ['ko' => '게시글 작성/수정/삭제 (관리자)', 'en' => 'Create/Edit/Delete Posts (Admin)'],
            'description' => ['ko' => '관리자 페이지에서 게시글 작성 및 수정/삭제', 'en' => 'Create and edit/delete posts in admin page'],
        ],
        'admin.posts.read-secret' => [
            'name' => ['ko' => '비밀글 조회 (관리자)', 'en' => 'View Secret Posts (Admin)'],
            'description' => ['ko' => '관리자 페이지에서 비밀글 조회', 'en' => 'View secret posts in admin page'],
            'scope' => ['resource_route_key' => 'post', 'owner_key' => 'user_id'],
        ],
        'admin.comments.read' => [
            'name' => ['ko' => '댓글 조회 (관리자)', 'en' => 'View Comments (Admin)'],
            'description' => ['ko' => '관리자 페이지에서 댓글 조회', 'en' => 'View comments in admin page'],
            'scope' => ['resource_route_key' => 'comment', 'owner_key' => 'user_id'],
        ],
        'admin.comments.write' => [
            'name' => ['ko' => '댓글 작성/수정/삭제 (관리자)', 'en' => 'Create/Edit/Delete Comments (Admin)'],
            'description' => ['ko' => '관리자 페이지에서 댓글 작성 및 수정/삭제', 'en' => 'Create and edit/delete comments in admin page'],
        ],
        'admin.attachments.upload' => [
            'name' => ['ko' => '파일 업로드/삭제 (관리자)', 'en' => 'Upload/Delete Files (Admin)'],
            'description' => ['ko' => '관리자 페이지에서 파일 업로드 및 삭제', 'en' => 'Upload and delete files in admin page'],
            'scope' => ['resource_route_key' => 'attachment', 'owner_key' => 'created_by'],
        ],
        'admin.attachments.download' => [
            'name' => ['ko' => '파일 다운로드 (관리자)', 'en' => 'Download Files (Admin)'],
            'description' => ['ko' => '관리자 페이지에서 파일 다운로드', 'en' => 'Download files in admin page'],
            'scope' => ['resource_route_key' => 'attachment', 'owner_key' => 'created_by'],
        ],
        'admin.manage' => [
            'name' => ['ko' => '게시판 관리 (관리자)', 'en' => 'Manage Board (Admin)'],
            'description' => ['ko' => '타인 게시글/댓글 관리, 블라인드, 복원, 공지 설정', 'en' => 'Manage others posts/comments, blind, restore, set notice'],
            'scope' => ['resource_route_key' => 'board', 'owner_key' => 'created_by'],
        ],

        // ========================================
        // 사용자 권한 (type: user)
        // ========================================
        // posts.list(목록 보기)와 posts.read(글 읽기)는 1.3.3 에서 나뉘었다.
        // 업데이트는 정의에서 빠진 권한 행을 업그레이드 스텝보다 먼저 지우므로 키 이름을 바꾸지 않는다.
        'posts.list' => [
            'name' => ['ko' => '목록 보기', 'en' => 'View List'],
            'description' => ['ko' => '게시글 목록에서 제목·작성자·날짜를 봅니다. 본문은 「글 읽기」가 있어야 열립니다', 'en' => 'See titles, authors and dates in the post list. Opening a post also needs "Read Posts"'],
            'scope' => ['resource_route_key' => 'post', 'owner_key' => 'user_id'],
        ],
        'posts.read' => [
            'name' => ['ko' => '글 읽기', 'en' => 'Read Posts'],
            'description' => ['ko' => '게시글 상세(본문·첨부·댓글)를 봅니다', 'en' => 'View post details (body, attachments and comments)'],
            'scope' => ['resource_route_key' => 'post', 'owner_key' => 'user_id'],
        ],
        'posts.write' => [
            'name' => ['ko' => '게시글 작성/수정/삭제', 'en' => 'Create/Edit/Delete Posts'],
            'description' => ['ko' => '게시글 작성 및 본인 글 수정/삭제', 'en' => 'Create posts and edit/delete own posts'],
        ],
        'posts.write-reply' => [
            'name' => ['ko' => '답변글 작성', 'en' => 'Write Replies'],
            'description' => ['ko' => '답변글을 씁니다. 회원인 원글 작성자는 이 권한이 없어도 자기 글 묶음에 답변할 수 있습니다', 'en' => 'Write reply posts. A member who wrote the original post can reply within their own thread without this permission'],
        ],
        'posts.read-secret' => [
            'name' => ['ko' => '비밀글 조회', 'en' => 'View Secret Posts'],
            'description' => ['ko' => '비밀글 조회', 'en' => 'View secret posts'],
            'scope' => ['resource_route_key' => 'post', 'owner_key' => 'user_id'],
        ],
        'posts.write-notice' => [
            'name' => ['ko' => '공지 등록', 'en' => 'Create Notice Posts'],
            'description' => ['ko' => '게시글을 공지로 등록/해제', 'en' => 'Set and unset posts as notice'],
        ],
        'posts.write-link' => [
            'name' => ['ko' => '링크 입력', 'en' => 'Add Links'],
            'description' => ['ko' => '게시글에 링크 입력 (게시판의 링크 사용이 켜졌을 때)', 'en' => 'Add links to posts (when the board uses links)'],
        ],
        'posts.use-html' => [
            'name' => ['ko' => 'HTML 사용', 'en' => 'Use HTML'],
            'description' => ['ko' => '글·답변 본문을 HTML 편집기로 씁니다. 없으면 글자 편집기만 보이고 HTML 저장이 거부됩니다', 'en' => 'Write post and reply bodies with the HTML editor. Without it only the text editor is shown and saving HTML is refused'],
        ],
        'comments.read' => [
            'name' => ['ko' => '댓글 조회', 'en' => 'View Comments'],
            'description' => ['ko' => '댓글 목록 조회', 'en' => 'View comment list'],
            'scope' => ['resource_route_key' => 'comment', 'owner_key' => 'user_id'],
        ],
        'comments.write' => [
            'name' => ['ko' => '댓글 작성/수정/삭제', 'en' => 'Create/Edit/Delete Comments'],
            'description' => ['ko' => '댓글 작성 및 본인 댓글 수정/삭제', 'en' => 'Create comments and edit/delete own comments'],
        ],
        'attachments.upload' => [
            'name' => ['ko' => '파일 업로드/삭제', 'en' => 'Upload/Delete Files'],
            'description' => ['ko' => '게시글에 파일 첨부 및 삭제', 'en' => 'Attach and delete files to posts'],
            'scope' => ['resource_route_key' => 'attachment', 'owner_key' => 'created_by'],
        ],
        'attachments.download' => [
            'name' => ['ko' => '파일 다운로드', 'en' => 'Download Files'],
            'description' => ['ko' => '첨부파일 다운로드', 'en' => 'Download attached files'],
            'scope' => ['resource_route_key' => 'attachment', 'owner_key' => 'created_by'],
        ],
        'manager' => [
            'name' => ['ko' => '게시판 관리 (사용자)', 'en' => 'Manage Board (User)'],
            'description' => ['ko' => '사용자 페이지에서 게시판 관리', 'en' => 'Manage board in user page'],
            'scope' => ['resource_route_key' => 'board', 'owner_key' => 'created_by'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | 제한값
    |--------------------------------------------------------------------------
    */
    'limits' => [
        // 게시글 복사에서 한 번에 고를 수 있는 대상 게시판 수
        'relocate_copy_targets_max' => 5,

        // 그룹 메인 최근글이 한 번에 묶는 게시판 수 상한 (1.3.3, S11)
        'group_main_boards_max' => 30,

        'per_page_min' => 5,
        'per_page_max' => 100,

        // 제목 길이 제한 (VARCHAR(200))
        'min_title_length_min' => 0,
        'min_title_length_max' => 200,
        'max_title_length_min' => 1,
        'max_title_length_max' => 1000,

        // 내용 길이 제한 (LONGTEXT)
        'min_content_length_min' => 0,
        'min_content_length_max' => 10000,
        'max_content_length_min' => 1,
        'max_content_length_max' => 100000,

        // 댓글 길이 제한 (TEXT)
        'min_comment_length_min' => 0,
        'min_comment_length_max' => 1000,
        'max_comment_length_min' => 1,
        'max_comment_length_max' => 10000,

        // 파일 업로드 제한 (MB 단위)
        'max_file_size_min' => 1,
        'max_file_size_max' => 200,
        'max_file_count_min' => 1,
        'max_file_count_max' => 20,

        'category_max' => 50,

        // 신규 게시글 NEW 배지 표시 기간 (시간 단위, 0 = 표시 안 함)
        'new_display_hours_min' => 0,
        'new_display_hours_max' => 720,
        'new_retention_days_min' => 0,
        'new_retention_days_max' => 3650,
        'rss_item_count_min' => 1,
        'rss_item_count_max' => 100,
        'rss_cache_ttl_min' => 0,
        'rss_cache_ttl_max' => 86400,
        'rss_feed_limit_total_min' => 1,
        'rss_feed_limit_total_max' => 200,

        // 답글 깊이 제한
        'max_reply_depth_min' => 1,
        'max_reply_depth_max' => 10,

        // 대댓글 깊이 제한
        'max_comment_depth_min' => 0,
        'max_comment_depth_max' => 10,

        // 삭제 첨부 영구 정리 보존기간 (일)
        'attachment_purge_retention_days_min' => 1,
        'attachment_purge_retention_days_max' => 3650,

        // 개인정보 보유기간 (일) — 게시물·댓글 작성 IP / 비회원 작성자 정보
        // IP 하한 1일: 0 은 「작성 즉시 파기」가 되어 스팸·분쟁 대응 근거가 사라진다.
        // 비회원 하한 0: 0 은 「비회원 축 미적용」을 뜻한다(파기하지 않음).
        'privacy_ip_retention_days_min' => 1,
        'privacy_ip_retention_days_max' => 3650,
        'privacy_guest_retention_days_min' => 0,
        'privacy_guest_retention_days_max' => 3650,

        // 신고 정책
        'auto_hide_threshold_min' => 0,
        'auto_hide_threshold_max' => 100,
        'daily_report_limit_min' => 0,
        'daily_report_limit_max' => 100,
        'rejection_limit_count_min' => 0,
        'rejection_limit_count_max' => 50,
        'rejection_limit_days_min' => 1,
        'rejection_limit_days_max' => 365,

        // 스팸/보안 쿨다운 (초)
        'post_cooldown_seconds_min' => 0,
        'post_cooldown_seconds_max' => 3600,
        'comment_cooldown_seconds_min' => 0,
        'comment_cooldown_seconds_max' => 3600,
        'report_cooldown_seconds_min' => 0,
        'report_cooldown_seconds_max' => 3600,
        'view_count_cache_ttl_min' => 60,
        'view_count_cache_ttl_max' => 604800,

        // 글 링크 개수
        'link_count_min' => 1,
        'link_count_max' => 5,

        // 링크 클릭·다운로드 중복 방지 시간 (분)
        'link_download_dedupe_minutes_min' => 1,
        'link_download_dedupe_minutes_max' => 1440,

        // 게시판 양식 개수 상한
        'post_template_max' => 20,

        // 게시판당 글 추가 항목 개수 상한과, 그중 글 목록에 보일 수 있는 개수 상한
        'post_fields_max' => 20,
        'post_fields_list_max' => 3,

        // 댓글 수 기준 글 수정·삭제 잠금 임계값 (0 = 제한 없음)
        'comment_lock_count_min' => 0,
        'comment_lock_count_max' => 1000,
    ],

    /*
    |--------------------------------------------------------------------------
    | 캐시 설정
    |--------------------------------------------------------------------------
    | 게시판 통계, 최근 게시글, 인기 게시판 등에 적용되는 캐시 설정입니다.
    */
    'cache' => [
        'enabled' => env('BOARD_CACHE_ENABLED', true),
        'ttl' => env('BOARD_CACHE_TTL', 60),  // 통계/최근글/인기게시판 모두 적용 (초 단위)
    ],

    /*
    |--------------------------------------------------------------------------
    | 성능 제한
    |--------------------------------------------------------------------------
    | 대용량 게시판 환경에서의 성능 최적화를 위한 설정입니다.
    */
    'performance' => [
        'max_union_boards' => 50,  // UNION 쿼리 최대 게시판 수
    ],
];
