<?php

return [
    // 액션 라벨 (마지막 세그먼트 기준).
    // ActivityLog::getActionLabelAttribute 가 모듈 origin 라벨을 자체 lang 에서 우선 조회.
    'action' => [
        'access_change' => '접근 명단 변경',
        'admins_change' => '그룹 관리자 변경',
        'group_change' => '소속 그룹 변경',
        'reorder' => '순서 변경',
        'add' => '반응 등록',
        'add_to_menu' => '메뉴 추가',
        'blind' => '블라인드',
        'change' => '반응 변경',
        'blind_content' => '콘텐츠 블라인드',
        'bulk_apply' => '일괄 적용',
        'bulk_apply_aborted' => '일괄 적용 중단',
        'bulk_update_status' => '일괄 상태 변경',
        'cancel' => '취소',
        'copy' => '복사',
        'copy_failed' => '복사 실패',
        'create' => '생성',
        'delete' => '삭제',
        'delete_content' => '콘텐츠 삭제',
        'download' => '다운로드',
        'move' => '이동',
        'remove' => '반응 취소',
        'remove_from_menu' => '메뉴 제거',
        'restore' => '복원',
        'restore_content' => '콘텐츠 복원',
        'scrap' => '스크랩',
        'unscrap' => '스크랩 해제',
        'update' => '수정',
        'update_status' => '상태 변경',
        'upload' => '업로드',
    ],

    'description' => [
        'board_group_create' => '게시판 그룹 생성 (:group_name)',
        'board_group_update' => '게시판 그룹 수정 (:group_name)',
        'board_group_delete' => '게시판 그룹 삭제 (:group_name)',
        'board_group_access_change' => '게시판 그룹 접근 명단 변경 (:group_name)',
        'board_group_admins_change' => '게시판 그룹 관리자 변경 (:group_name)',
        'board_group_change' => '게시판 소속 그룹 변경 (:board_name: :from → :to)',
        // 게시판 관리 (Admin)
        'board_index' => '게시판 목록 조회',
        'board_show' => '게시판 상세 조회 (:board_name)',
        'board_create' => '게시판 생성 (:board_name)',
        'board_update' => '게시판 수정 (:board_name)',
        'board_delete' => '게시판 삭제 (:board_name)',
        'board_copy' => '게시판 복사 (:board_name)',
        'board_copy_settings' => '게시판 복사 (:source_name → :board_name, 설정만)',
        'board_copy_with_posts' => '게시판 복사 (:source_name → :board_name, 글 :posts건)',
        'board_copy_failed' => '게시판 글 포함 복사 실패 (:board_name, 사유: :reason)',
        'board_add_to_menu' => '게시판 메뉴 추가 (:board_name)',
        'board_remove_from_menu' => '게시판 메뉴 제거 (:board_name)',
        'board_reorder' => '게시판 순서 변경 (:count개)',

        // 게시판 유형 (Admin)
        'board_type_index' => '게시판 유형 목록 조회',
        'board_type_show' => '게시판 유형 상세 조회 (:type_name)',
        'board_type_create' => '게시판 유형 생성 (:type_name)',
        'board_type_update' => '게시판 유형 수정 (:type_name)',
        'board_type_delete' => '게시판 유형 삭제 (:type_name)',

        // 게시물
        'post_create' => '게시물 작성 (게시판: :board_name, 제목: :title)',
        'post_update' => '게시물 수정 (게시판: :board_name, 제목: :title)',
        'post_delete' => '게시물 삭제 (게시판: :board_name, ID: :post_id)',
        'post_blind' => '게시물 블라인드 (게시판: :board_name, ID: :post_id)',
        'post_restore' => '게시물 복원 (게시판: :board_name, ID: :post_id)',
        'post_move' => '게시물 이동 (:board_name → :target_board_name, ID: :post_id)',
        'post_copy' => '게시물 복사 (:board_name → :target_board_name, ID: :post_id)',

        // 댓글
        'comment_create' => '댓글 작성 (게시판: :board_name, 게시물: :post_id)',
        'comment_update' => '댓글 수정 (ID: :comment_id)',
        'comment_delete' => '댓글 삭제 (ID: :comment_id)',
        'comment_blind' => '댓글 블라인드 (ID: :comment_id)',
        'comment_restore' => '댓글 복원 (ID: :comment_id)',

        // 첨부파일
        'board_attachment_upload' => '첨부파일 업로드 (게시물: :post_id)',
        'board_attachment_delete' => '첨부파일 삭제 (게시물: :post_id)',
        'board_attachment_download' => '첨부파일 다운로드 (게시물: :post_id)',
        'board_attachment_reorder' => '첨부파일 순서 변경 (게시물: :post_id)',

        // 신고 관리 (Admin)
        'report_create' => '신고 접수 (ID: :report_id)',
        'report_update_status' => '신고 상태 변경 (ID: :report_id)',
        'report_bulk_update_status' => '신고 일괄 상태 변경 (:count건)',
        'report_delete' => '신고 삭제 (ID: :report_id)',
        'report_restore_content' => '신고 콘텐츠 복원 (ID: :report_id)',
        'report_blind_content' => '신고 콘텐츠 블라인드 (ID: :report_id)',
        'report_delete_content' => '신고 콘텐츠 삭제 (ID: :report_id)',
        'report_cancel' => '신고 취소 (ID: :report_id)',

        // 스크랩
        'scrap_add' => '게시글 스크랩 (ID: :post_id)',
        'scrap_remove' => '게시글 스크랩 해제 (ID: :post_id)',
        // 반응 (추천/비추천)
        'reaction_add' => '반응 등록 (게시판: :board_name, 제목: :title, 유형: :reaction_type)',
        'reaction_change' => '반응 변경 (게시판: :board_name, 제목: :title, 유형: :reaction_type)',
        'reaction_remove' => '반응 취소 (게시판: :board_name, 제목: :title)',
        'comment_reaction_add' => '댓글 반응 등록 (게시판: :board_name, 글 ID: :post_id, 댓글 ID: :comment_id, 유형: :reaction_type)',
        'comment_reaction_change' => '댓글 반응 변경 (게시판: :board_name, 글 ID: :post_id, 댓글 ID: :comment_id, 유형: :reaction_type)',
        'comment_reaction_remove' => '댓글 반응 취소 (게시판: :board_name, 글 ID: :post_id, 댓글 ID: :comment_id)',

        // 게시판 설정
        'board_settings_index' => '게시판 설정 조회',
        'board_settings_bulk_apply' => '게시판 설정 일괄 적용',
        'board_settings_bulk_apply_aborted' => '게시판 설정 일괄 적용 중단 (전체 롤백, 실패 게시판: :failed_board_name, :failed_at/:total)',
    ],

    // ChangeDetector 필드 라벨
    'fields' => [
        // BoardGroup (1.3.4)
        'use_access_restriction' => '접근 제한',
        'display_order' => '순서',
        'board_group_id' => '소속 그룹',
        // Board
        'name' => '게시판명',
        'is_active' => '활성 여부',
        'per_page' => '페이지당 게시물 수',
        'per_page_mobile' => '모바일 페이지당 게시물 수',
        'order_by' => '정렬 기준',
        'order_field_key' => '정렬 기준 항목',
        'order_direction' => '정렬 방향',
        'type' => '게시판 유형',
        'show_view_count' => '조회수 표시',
        'secret_mode' => '비밀글 모드',
        'use_comment' => '댓글 사용',
        'use_reply' => '답글 사용',
        'max_reply_depth' => '최대 답글 깊이',
        'reply_delete_policy' => '답글 삭제 방식',
        'secret_reply_visibility' => '비밀 답변 열람 범위',
        'new_secret_visibility' => '새글 모음 비밀글 표시',
        'use_rss' => 'RSS 피드 사용',
        'rss_include_content' => 'RSS 본문 포함',
        'rss_item_count' => 'RSS 항목 수',
        'rss_content_length' => 'RSS 본문 길이',
        'use_report' => '신고 사용',
        'use_scrap' => '스크랩 사용',
        'use_comment_reaction' => '댓글 반응 사용',
        'use_file_upload' => '파일 업로드 사용',
        'max_file_size' => '최대 파일 크기',
        'max_file_count' => '최대 파일 수',
        'use_link' => '링크 사용',
        'link_count' => '링크 개수',
        'show_download_count' => '다운로드 횟수 표시',
        'use_file_description' => '파일 설명 사용',

        // 게시판 설정 소항목 — Board::$activityLogFields 에 등록한 9개 라벨.
        // 등록만 하고 라벨을 비워 두면 활동 이력 화면에 번역 키가 그대로 보인다.
        'comment_lock_modify_count' => '댓글 수 수정 잠금',
        'comment_lock_delete_count' => '댓글 수 삭제 잠금',
        'reply_order' => '답변 순서',
        'use_list_view' => '글 보기 아래 목록 사용',
        'use_signature' => '글쓴이 서명 표시',
        'use_ip_view' => '글쓴이 IP 표시',
        'ip_view_mask_octets' => 'IP 가릴 자리 수',
        'show_relocation_history' => '이동·복사 기록 표시',
        'use_search' => '통합검색 포함',
        'allow_post_template_choice' => '회원 양식 선택 허용',

        // BoardType
        'slug' => '슬러그',

        // Post
        'category' => '카테고리',
        'title' => '제목',
        'content_mode' => '콘텐츠 모드',
        'is_notice' => '공지사항',
        'is_secret' => '비밀글',
        'status' => '상태',

        // Comment
        'content' => '내용',
    ],
];
