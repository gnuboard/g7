<?php

return [
    'board_group' => [
        'fetch_success' => '게시판 그룹을 조회했습니다.',
        'created' => '게시판 그룹을 만들었습니다.',
        'updated' => '게시판 그룹을 수정했습니다.',
        'deleted' => '게시판 그룹을 삭제했습니다. 게시판과 글은 그대로입니다.',
        'reordered' => '게시판 그룹 순서를 저장했습니다.',
        'access_saved' => '접근 명단을 저장했습니다.',
        'admins_saved' => '그룹 관리자를 저장했습니다.',
        'escalation_denied' => '내가 가진 권한보다 넓은 권한을 줄 수 없습니다. 그룹 관리자 지정·그룹 편입은 그 게시판 권한 전부를 가진 관리자만 할 수 있습니다.',
        'boards_escalation_denied' => '「:board」 게시판의 권한 전부를 가지지 않아 이 그룹에 넣을 수 없습니다. 그룹에 넣으면 그 그룹 관리자에게 게시판 권한 전부가 위임되므로 그 권한을 모두 가진 관리자만 넣을 수 있습니다. 아무것도 저장하지 않았습니다.',
        'board_copy_in_progress' => '「:board」 게시판은 글 데이터를 복사하는 중입니다. 복사가 끝난 뒤 그룹을 바꾸거나 지울 수 있습니다.',
        'reorder_forbidden' => '그룹 순서는 그룹 수정 권한을 전체 범위로 가진 관리자만 바꿀 수 있습니다.',
    ],

    /*
    |--------------------------------------------------------------------------
    | 게시판 메시지
    |--------------------------------------------------------------------------
    */

    // 게시판 작업 메시지
    // 게시판 글쓰기 양식
    'post_templates' => [
        'list_success' => '양식 목록을 조회했습니다.',
        'create_success' => '양식을 추가했습니다.',
        'update_success' => '양식을 저장했습니다.',
        'delete_success' => '양식을 삭제했습니다.',
        'not_found' => '양식을 찾을 수 없습니다.',
    ],

    'boards' => [
        // 글 포함 복사(1.3.4)
        'copy_with_posts_denied' => '원본 게시판 전체 조회 권한이 없어 글 데이터를 복사할 수 없습니다',
        'copy_summary_retrieved' => '복사할 원본 게시판의 규모를 조회했습니다.',
        'copy_jobs_retrieved' => '게시판 복사 작업을 조회했습니다.',
        'copy_job_dismissed' => '복사 실패 안내를 닫았습니다.',
        'copy_job_not_found' => '복사 작업을 찾을 수 없습니다.',
        'copy_in_progress' => '글 데이터를 복사하는 중인 게시판입니다. 복사가 끝날 때까지 수정할 수 없습니다.',
        'copy_in_progress_delete' => '글 데이터를 복사하는 중인 게시판입니다. 복사가 끝날 때까지 삭제할 수 없습니다.',
        'copy_in_progress_copy' => '글 데이터를 복사하는 중인 게시판입니다. 복사가 끝난 뒤 원본으로 고를 수 있습니다.',
        'copy_failed' => '「:name」 복사에 실패했습니다: :reason 복사본 게시판과 파일은 지웠습니다.',
        'copy_failed_left_behind' => '「:name」 복사에 실패했습니다: :reason 복사본 게시판을 지우지 못했으니 목록에서 직접 삭제하세요.',
        'copy_failed_reasons' => [
            'source_deleted' => '원본 게시판이 삭제되었습니다.',
            'stalled' => '복사가 30분 넘게 멈춰 중단했습니다. 큐 작업자가 켜져 있는지 확인하세요.',
            'copy_error' => '복사 중 오류가 났습니다(파일을 복사하지 못했습니다).',
            'queue_error' => '복사 작업을 시작하지 못했습니다. 큐 설정을 확인하세요.',
        ],
        'reorder_success' => '게시판 순서를 저장했습니다.',
        'reorder_failed' => '게시판 순서를 저장하지 못했습니다.',
        'not_found' => '게시판을 찾을 수 없습니다.',
        'already_exists' => '이미 존재하는 게시판 슬러그입니다.',
        'has_posts' => '게시글이 있는 게시판은 삭제할 수 없습니다.',
        'fetch_success' => '게시판 정보를 조회했습니다.',
        'fetch_failed' => '게시판 목록 조회에 실패했습니다.',
        'create_success' => '게시판이 생성되었습니다.',
        'update_success' => '게시판이 수정되었습니다.',
        'delete_success' => '게시판이 삭제되었습니다.',
        'copy_success' => '게시판이 복사되었습니다.',
        'bulk_members_success' => '게시판 :count개의 명단을 변경했습니다. (제외 :skipped개, 변화 없음 :unchanged개)',
        'bulk_members_failed' => '게시판 관리자·스텝 일괄 지정에 실패했습니다.',
        'config_retrieved' => '게시판 설정을 조회했습니다.',
        'types_retrieved' => '게시판 타입 목록을 조회했습니다.',
        'form_data_retrieved' => '게시판 폼 데이터를 조회했습니다.',
        'form_data_failed' => '게시판 폼 데이터 조회에 실패했습니다.',
        'copy_data_retrieved' => '게시판 복사 데이터를 조회했습니다.',
        'create_failed' => '게시판 생성에 실패했습니다.',
        'update_failed' => '게시판 수정에 실패했습니다.',
        'delete_failed' => '게시판 삭제에 실패했습니다.',
        'table_creation_failed' => '게시판 테이블 생성에 실패했습니다.',
        'validation_failed' => '입력값 검증에 실패했습니다.',
        'menu_added_success' => '관리자 메뉴에 추가되었습니다.',
        'menu_add_failed' => '메뉴 추가에 실패했습니다.',
        'menu_already_exists' => '이미 추가된 메뉴입니다.',
        'menu_name_suffix' => '게시판',
        'module_not_found' => '게시판 모듈을 찾을 수 없습니다.',
        'error_404' => '게시판을 찾을 수 없습니다: :slug',
    ],

    // 게시글 작업 메시지
    'post' => [
        'not_found' => '게시글을 찾을 수 없습니다.',
        'permission_denied' => '게시글에 대한 권한이 없습니다.',
        'secret_password_required' => '비밀글 비밀번호가 필요합니다.',
        'secret_password_incorrect' => '비밀글 비밀번호가 일치하지 않습니다.',
        // 비밀글 필터링 메시지
        'secret_post_content' => '비밀글입니다. 내용을 보려면 비밀번호를 입력해 주세요.',
        'secret_post_title' => '비밀글',
        'deleted_post_title' => '삭제된 게시글',
        'deleted_post_content' => '삭제된 게시글입니다.',
        'blinded_post_content' => '관리자에 의해 블라인드 처리된 게시글입니다.',
        // 게시글 타입 라벨
        'notice' => '공지',
        'reply' => '답변',
        // 작업 액션 라벨 (action_logs용)
        'action' => [
            'blind' => '블라인드 처리',
            'delete' => '삭제',
            'restore' => '복원',
        ],
    ],

    // 게시글 관리 메시지 (관리자)
    'users' => [
        'profile_private' => '이 회원은 프로필을 공개하지 않았습니다.',
    ],
    'posts' => [
        'fetch_success' => '게시글 목록을 조회했습니다.',
        'fetch_failed' => '게시글 목록 조회에 실패했습니다.',
        'form_data_retrieved' => '게시글 폼 데이터를 조회했습니다.',
        'form_data_failed' => '게시글 폼 데이터 조회에 실패했습니다.',
        'form_meta_retrieved' => '게시글 폼 메타 데이터를 조회했습니다.',
        'form_meta_failed' => '게시글 폼 메타 데이터 조회에 실패했습니다.',
        'create_success' => '게시글이 등록되었습니다.',
        'create_failed' => '게시글 등록에 실패했습니다.',
        'update_success' => '게시글이 수정되었습니다.',
        'update_failed' => '게시글 수정에 실패했습니다.',
        'delete_success' => '게시글이 삭제되었습니다.',
        'delete_failed' => '게시글 삭제에 실패했습니다.',
        'blind_success' => '게시글이 블라인드 처리되었습니다.',
        'blind_failed' => '게시글 블라인드 처리에 실패했습니다.',
        'blind_deleted_not_allowed' => '삭제된 게시글은 블라인드할 수 없습니다. 먼저 복구한 뒤 블라인드해 주세요.',
        'restore_success' => '게시글이 복원되었습니다.',
        'restore_failed' => '게시글 복원에 실패했습니다.',
        'blinded_post_access_denied' => '블라인드 처리된 게시글입니다.',
        'deleted_post_access_denied' => '삭제된 게시글입니다.',
        'secret_post_access_denied' => '비밀글 열람 권한이 없습니다.',
        'guest_read_not_allowed' => '이 게시판은 비회원 읽기가 허용되지 않습니다.',
        'guest_write_not_allowed' => '이 게시판은 비회원 글쓰기가 허용되지 않습니다.',
        'file_upload_not_allowed' => '이 게시판은 파일 업로드가 허용되지 않습니다.',
        'guest_upload_not_allowed' => '이 게시판은 비회원 파일 업로드가 허용되지 않습니다.',
        'secret_post_not_allowed' => '이 게시판은 비밀글을 사용할 수 없습니다.',
        'modify_permission_denied' => '게시글 수정 권한이 없습니다.',
        // 댓글 수 잠금 — 첨부·본문 이미지 추가도 수정 임계값을 쓰므로 같은 문구를 쓴다
        'comment_lock_modify_denied' => '댓글이 :count개 달려 더 고칠 수 없습니다. (:threshold개부터 잠깁니다)',
        'comment_lock_delete_denied' => '댓글이 :count개 달려 지울 수 없습니다. (:threshold개부터 잠깁니다)',
        'delete_permission_denied' => '게시글 삭제 권한이 없습니다.',
        'error_404' => '존재하지 않는 게시글입니다.',
        // 비밀번호 검증 메시지
        'password_verified' => '비밀번호가 확인되었습니다.',
        'password_verify_failed' => '비밀번호 검증에 실패했습니다.',
        'password_required' => '비밀번호를 입력해 주세요.',
        'password_incorrect' => '비밀번호가 일치하지 않습니다.',
        'password_verify_not_allowed' => '회원 게시글은 비밀번호 검증을 사용할 수 없습니다.',
        'no_password_set' => '비밀번호가 설정되지 않은 게시글입니다.',
        'thread_password_verified' => '원글 비밀번호가 확인되었습니다.',
        'thread_password_not_applicable' => '원글 비밀번호로 열 수 있는 답변이 아닙니다.',
    ],

    // 댓글 작업 메시지
    'comment' => [
        'not_found' => '댓글을 찾을 수 없습니다.',
        'permission_denied' => '댓글에 대한 권한이 없습니다.',
        'create_success' => '댓글이 등록되었습니다.',
        'create_failed' => '댓글 등록에 실패했습니다.',
        'update_success' => '댓글이 수정되었습니다.',
        'update_failed' => '댓글 수정에 실패했습니다.',
        'delete_success' => '댓글이 삭제되었습니다.',
        'delete_failed' => '댓글 삭제에 실패했습니다.',
        'update_forbidden' => '댓글 수정 권한이 없습니다.',
        'delete_forbidden' => '댓글 삭제 권한이 없습니다.',
        'blind_success' => '댓글이 블라인드 처리되었습니다.',
        'blind_failed' => '댓글 블라인드 처리에 실패했습니다.',
        'blind_deleted_not_allowed' => '삭제된 댓글은 블라인드할 수 없습니다. 먼저 복구한 뒤 블라인드해 주세요.',
        'restore_parent_deleted' => '원글이 삭제된 상태라 댓글만 복구할 수 없습니다. 원글을 먼저 복구해 주세요.',
        'restore_success' => '댓글이 복원되었습니다.',
        'restore_failed' => '댓글 복원에 실패했습니다.',
        'blinded_comment_content' => '운영원칙에 따라 숨김 처리된 댓글입니다.',
        'deleted_comment_content' => '삭제된 댓글입니다.',
        // 비회원 댓글 비밀번호 검증
        'not_guest_comment' => '비회원 댓글이 아닙니다.',
        'invalid_password' => '비밀번호가 일치하지 않습니다.',
        'password_verified' => '비밀번호가 확인되었습니다.',
        'verify_password_failed' => '비밀번호 검증에 실패했습니다.',
        // 댓글 작성 가능 여부
        'post_blinded' => '블라인드 처리된 게시글에는 댓글을 작성할 수 없습니다.',
        'post_deleted' => '삭제된 게시글에는 댓글을 작성할 수 없습니다.',
        'post_secret' => '열람 권한이 없는 비밀글에는 댓글을 작성할 수 없습니다.',
    ],

    // 반응(추천/비추천) 관련 메시지
    'reaction' => [
        'list_success' => '반응 유형 목록을 조회했습니다.',
        'add_success' => '반응을 남겼습니다.',
        'change_success' => '반응을 변경했습니다.',
        'remove_success' => '반응을 취소했습니다.',
        'failed' => '반응 처리에 실패했습니다.',
        'disabled' => '이 게시판은 반응 기능이 비활성화되어 있습니다.',
        'inactive_type' => '이 게시판에서 사용할 수 없는 반응 유형입니다.',
        'self_post' => '본인 글에는 반응할 수 없습니다.',
        'secret_denied' => '열람 권한이 없는 비밀글에는 반응할 수 없습니다.',
        'login_required' => '로그인이 필요한 기능입니다.',
        'target_unavailable' => '삭제되었거나 숨김 처리된 대상에는 반응할 수 없습니다.',
        'self_comment' => '본인 댓글에는 반응할 수 없습니다.',
        'retrieved' => '반응 목록을 조회했습니다.',
        'retrieve_failed' => '반응 목록 조회에 실패했습니다.',
        'removed' => '반응을 해제했습니다.',
        'bulk_removed' => ':count개의 반응을 해제했습니다.',
        'not_found' => '반응을 찾을 수 없습니다.',
        'delete_failed' => '반응 해제에 실패했습니다.',
        'admin' => [
            'retrieved' => '반응 목록을 조회했습니다.',
            'retrieve_failed' => '반응 목록 조회에 실패했습니다.',
            'removed' => '반응을 삭제했습니다.',
            'bulk_removed' => ':count개의 반응을 삭제했습니다.',
            'bulk_delete_failed' => '반응 일괄 삭제에 실패했습니다.',
            'permission_denied' => '반응 관리 권한이 없습니다.',
        ],
    ],

    'reaction_type' => [
        'in_use' => '이 유형에 :count건의 반응이 있어 삭제할 수 없습니다 (:name). 비활성화만 가능합니다.',
        'code_taken' => '이미 사용 중인 코드입니다.',
        'icon_upload_success' => '아이콘을 업로드했습니다.',
        'icon_upload_failed' => '아이콘 업로드에 실패했습니다.',
        'icon_deleted' => '아이콘을 삭제했습니다.',
        'icon_delete_failed' => '아이콘 삭제에 실패했습니다.',
        'icon_not_found' => '아이콘을 찾을 수 없습니다.',
    ],

    'report' => [
        'my_retrieved' => '신고 내역을 조회했습니다.',
        'my_retrieve_failed' => '신고 내역 조회에 실패했습니다.',
        'cancelled' => '신고를 취소했습니다.',
        'cancel_failed' => '신고 취소에 실패했습니다.',
        'cancel_not_allowed' => '접수 상태에서만 취소할 수 있습니다 (현재: :status).',
        'log_not_found' => '신고 내역을 찾을 수 없습니다.',
    ],

    // 댓글 관련 추가 메시지
    'comments' => [
        'comments_disabled' => '이 게시판은 댓글 기능이 비활성화되어 있습니다.',
        'index_success' => '댓글 목록을 조회했습니다.',
        'index_failed' => '댓글 목록 조회에 실패했습니다.',
    ],

    // 첨부파일 작업 메시지
    'content_media' => [
        'upload_success' => '본문 미디어를 올렸습니다.',
        'upload_failed' => '본문 미디어를 올리지 못했습니다.',
        'target_success' => '본문 미디어 업로드 조건을 조회했습니다.',
    ],

    // 글 링크 클릭 집계
    'links' => [
        'click_recorded' => '링크 클릭을 기록했습니다.',
        'not_found' => '링크를 찾을 수 없습니다.',
        'forbidden' => '이 링크를 볼 권한이 없습니다.',
    ],

    'attachment' => [
        'uploaded' => '파일이 업로드되었습니다.',
        'upload_success' => '파일이 업로드되었습니다.',
        'upload_failed' => '파일 업로드에 실패했습니다.',
        'upload_disabled' => '이 게시판에서는 파일 업로드가 비활성화되어 있습니다.',
        'deleted' => '파일이 삭제되었습니다.',
        'delete_success' => '파일이 삭제되었습니다.',
        'delete_failed' => '파일 삭제에 실패했습니다.',
        'delete_forbidden' => '파일 삭제 권한이 없습니다.',
        'not_found' => '파일을 찾을 수 없습니다.',
        'file_not_found' => '파일을 찾을 수 없습니다.',
        'download_started' => '파일 다운로드가 시작되었습니다.',
        'download_failed' => '파일 다운로드에 실패했습니다.',
        'permission_denied' => '파일에 대한 권한이 없습니다.',
        'not_image' => '이미지 파일만 미리보기가 가능합니다.',
        'preview_failed' => '이미지 미리보기에 실패했습니다.',
        'reorder_success' => '첨부파일 순서가 변경되었습니다.',
        'reorder_failed' => '첨부파일 순서 변경에 실패했습니다.',
        // 환경설정 > 업로드 「기존 이미지 썸네일 만들기」의 원본 종류 이름
        'thumbnail_source' => '게시판 첨부 및 본문 이미지',
    ],

    // 권한 메시지 (Role-Permission 시스템)
    'permission' => [
        // 일반 권한 메시지
        'denied' => '접근 권한이 없습니다.',
        'insufficient_permission' => '권한이 부족합니다.',
        'login_required' => '로그인이 필요한 기능입니다.',

        // 게시글 권한
        'posts_read_denied' => '글을 읽을 권한이 없습니다',
        'posts_list_denied' => '글 목록을 볼 권한이 없습니다.',
        'posts_write_denied' => '게시글 작성 권한이 없습니다.',
        'posts_update_denied' => '게시글 수정 권한이 없습니다.',
        'posts_delete_denied' => '게시글 삭제 권한이 없습니다.',
        'posts_manage_others_denied' => '타인의 게시글을 관리할 권한이 없습니다.',
        'posts_secret_read_denied' => '비밀글 조회 권한이 없습니다.',
        'notice_denied' => '게시글을 공지로 지정할 권한이 없습니다.',

        // 댓글 권한
        'comments_read_denied' => '댓글 조회 권한이 없습니다.',
        'comments_write_denied' => '댓글 작성 권한이 없습니다.',
        'comments_update_denied' => '댓글 수정 권한이 없습니다.',
        'comments_delete_denied' => '댓글 삭제 권한이 없습니다.',
        'comments_manage_others_denied' => '타인의 댓글을 관리할 권한이 없습니다.',

        // 첨부파일 권한
        'attachments_upload_denied' => '파일 업로드 권한이 없습니다.',
        'attachments_download_denied' => '파일 다운로드 권한이 없습니다.',

        // 게시판 관리 권한 (모듈 레벨)
        'boards_read_denied' => '게시판 조회 권한이 없습니다.',
        'boards_create_denied' => '게시판 생성 권한이 없습니다.',
        'boards_update_denied' => '게시판 수정 권한이 없습니다.',
        'boards_delete_denied' => '게시판 삭제 권한이 없습니다.',

        // 신고 관리 권한 (모듈 레벨)
        'reports_view_denied' => '신고 조회 권한이 없습니다.',
        'reports_manage_denied' => '신고 관리 권한이 없습니다.',
    ],

    // 확인 메시지
    'confirm' => [
        'delete_board' => '정말로 이 게시판을 삭제하시겠습니까? 이 작업은 되돌릴 수 없습니다.',
        'delete_post' => '정말로 이 게시글을 삭제하시겠습니까?',
        'delete_comment' => '정말로 이 댓글을 삭제하시겠습니까?',
        'delete_attachment' => '정말로 이 파일을 삭제하시겠습니까?',
    ],

    // 안내 메시지
    'info' => [
        'no_posts' => '게시글이 없습니다.',
        'no_comments' => '댓글이 없습니다.',
        'no_attachments' => '첨부파일이 없습니다.',
        'login_required' => '로그인이 필요합니다.',
        'secret_post' => '비밀글입니다.',
        'deleted_post' => '삭제된 게시글입니다.',
        'deleted_comment' => '삭제된 댓글입니다.',
    ],

    // 오류 메시지
    'error' => [
        'unexpected' => '예기치 못한 오류가 발생했습니다.',
        'table_creation_failed' => '게시판 테이블 생성에 실패했습니다.',
        'table_deletion_failed' => '게시판 테이블 삭제에 실패했습니다.',
    ],

    // 예외 메시지 (Exception)
    'errors' => [
        'table_creation_failed' => '게시판 테이블 생성에 실패했습니다 (:table): :error',
        'category_in_use' => ':category 카테고리는 :count개의 게시글에서 사용 중입니다.',
        'board_not_found' => '게시판을 찾을 수 없습니다.',
        'attachment_limit_exceeded' => '첨부파일은 최대 :limit개까지 등록할 수 있습니다. (요청: :attempted개)',
        'post_not_found' => '게시글을 찾을 수 없습니다.',
        'permission_denied' => '권한이 없습니다.',
        'validation_failed' => '입력값이 올바르지 않습니다.',
        'duplicate_report' => '이미 신고한 내역이 있습니다.',
        'operation_failed' => '작업 처리 중 오류가 발생했습니다.',
    ],

    // 경고 메시지 (Warning)
    'warnings' => [
        'category_removal_attempted' => '사용 중인 카테고리 제거 시도가 감지되었습니다.',
    ],

    // 신고 작업 메시지
    'reports' => [
        'permission_denied' => '신고 조회 권한이 없습니다.',
        'fetch_success' => '신고 목록을 조회했습니다.',
        'fetch_failed' => '신고 목록 조회에 실패했습니다.',
        'show_success' => '신고 정보를 조회했습니다.',
        'show_failed' => '신고 정보 조회에 실패했습니다.',
        'not_found' => '신고를 찾을 수 없습니다.',
        'no_reports_selected' => '선택된 신고가 없습니다.',
        'status_counts_success' => '상태별 건수를 조회했습니다.',
        'status_counts_failed' => '상태별 건수 조회에 실패했습니다.',
        'status_updated' => '신고 상태가 변경되었습니다.',
        'status_update_failed' => '신고 상태 변경에 실패했습니다.',
        'bulk_status_updated' => '선택한 신고의 상태가 변경되었습니다.',
        'bulk_status_updated_with_count' => ':count개 신고를 「:status」 상태로 변경했습니다.',
        'manual_blind_restored_notice' => '수동 블라인드 처리된 :count건이 함께 복구되었습니다.',
        'bulk_status_update_failed' => '대량 상태 변경에 실패했습니다.',
        'bulk_status_change_blocked' => '일부 신고는 상태 변경이 불가능합니다.',
        'delete_failed' => '신고 삭제에 실패했습니다.',
        'delete_success' => '신고가 삭제되었습니다.',
        'create_failed' => '신고 접수에 실패했습니다.',
        'create_success' => '신고가 접수되었습니다.',
        'duplicate_report' => '이미 신고한 내역이 있습니다.',
        'report_disabled' => '이 게시판은 신고 기능이 비활성화되어 있습니다.',
        'target_not_reportable' => '신고할 수 없는 대상입니다.',
        'cannot_report_own' => '본인이 작성한 글은 신고할 수 없습니다.',
        'post_not_found' => '게시글을 찾을 수 없습니다.',
        'comment_not_found' => '댓글을 찾을 수 없습니다.',
        'error_404' => '신고를 찾을 수 없습니다.',
        'cannot_change_to_same_status' => '이미 해당 상태입니다.',
        'invalid_status_transition_with_labels' => ':from 상태에서 :to 상태로 변경할 수 없습니다.',
        'cannot_change_deleted_status' => '영구삭제된 신고는 상태를 변경할 수 없습니다.',
        // 신고 취소 (Undo) 메시지
        'undo_success' => '상태 변경이 취소되었습니다.',
        'undo_failed' => '상태 변경 취소에 실패했습니다.',
        'no_history_to_undo' => '취소할 처리 이력이 없습니다.',
        'already_undone' => '이미 취소된 처리입니다.',
        'undo_reason' => ':from 상태에서 :to 상태로 복원',
        // 신고 사유 포맷
        'reason_count_format' => '{reason} {count}건',
        'reason_others_format' => '외 {count}건',
        // 신고 처리로 인한 콘텐츠 상태 변경 사유
        'restore_by_report' => '신고 처리로 인한 복구',
        'blind_by_report' => '신고 처리로 인한 게시 중단',
        'blind_by_auto_hide' => '신고 누적으로 자동 블라인드 처리되었습니다.',
        // 모달 안내 메시지
        'blinded_will_be_public' => '블라인드 처리된 게시물 {count}건이 공개로 전환됩니다.',
        'already_reported' => '이미 신고한 게시물입니다.',
    ],

    // 스크랩(북마크) 작업 메시지
    'scrap' => [
        'added' => '게시글을 스크랩했습니다.',
        'removed' => '스크랩을 해제했습니다.',
        'toggle_failed' => '스크랩 처리에 실패했습니다.',
        'retrieved' => '스크랩 목록을 조회했습니다.',
        'retrieve_failed' => '스크랩 목록 조회에 실패했습니다.',
        'delete_failed' => '스크랩 삭제에 실패했습니다.',
        'not_found' => '스크랩을 찾을 수 없습니다.',
        'scrap_disabled' => '이 게시판은 스크랩 기능이 비활성화되어 있습니다.',
        'post_not_found' => '게시글을 찾을 수 없습니다.',
        'content_locked' => '본문을 볼 수 없는 글은 스크랩할 수 없습니다.',
        'bulk_removed' => ':count개의 스크랩을 해제했습니다.',
        'admin' => [
            'retrieved' => '스크랩 목록을 조회했습니다.',
            'retrieve_failed' => '스크랩 목록 조회에 실패했습니다.',
            'removed' => '스크랩을 삭제했습니다.',
            'bulk_removed' => ':count개의 스크랩을 삭제했습니다.',
            'bulk_delete_failed' => '스크랩 일괄 삭제에 실패했습니다.',
            'permission_denied' => '스크랩 관리 권한이 없습니다.',
        ],
    ],

    // 게시글 일괄 처리 메시지
    'posts_bulk' => [
        'delete_success' => ':count개의 게시글을 삭제했습니다. (건너뜀 :skipped개)',
        'blind_success' => ':count개의 게시글을 블라인드 처리했습니다. (건너뜀 :skipped개)',
        'restore_success' => ':count개의 게시글을 복구했습니다. (건너뜀 :skipped개)',
        'action_failed' => '게시글 일괄 처리에 실패했습니다.',
        // 건너뛴 항목의 사유 — 일괄 처리 결과 창이 글마다 그대로 보인다
        'skip_reasons' => [
            'already_deleted' => '이미 삭제된 글',
            'has_replies' => '답글이 달린 글 (답글 삭제 정책상 삭제할 수 없음)',
            'already_blinded' => '이미 블라인드된 글',
            'already_published' => '이미 게시 상태인 글',
            'not_found' => '이 게시판에서 찾을 수 없는 글',
            'unknown_action' => '알 수 없는 처리',
            'error' => '처리 중 오류',
        ],
    ],

    // 게시글 이동·복사 메시지
    'posts_relocate' => [
        'targets_success' => '대상 게시판 목록을 조회했습니다.',
        'preflight_success' => '이동·복사 결과를 미리 점검했습니다.',
        'move_success' => ':count개의 게시글을 옮겼습니다. (건너뜀 :skipped개)',
        'copy_success' => ':count개의 게시글을 복사했습니다. (건너뜀 :skipped개)',
        // 건너뛴 글의 사유 — 이동·복사 창과 결과 창이 글마다 그대로 보인다
        'skip_reasons' => [
            'not_found' => '이 게시판에서 찾을 수 없는 글',
            'reply_only' => '답변글만 따로 옮기거나 복사할 수 없음 (원글을 함께 고르세요)',
            'secret_not_allowed' => '대상 게시판이 비밀글을 쓰지 않음',
            'deleted' => '삭제된 글은 복사할 수 없음',
            'blocked' => '다른 기능과 연결된 글',
            'error' => '처리 중 오류',
        ],
        // 대상 게시판 설정과 맞지 않는 점 — 알리기만 하고 그대로 처리한다
        'warnings' => [
            'attachment_count_exceeded' => '첨부 개수 제한(:max개)을 넘는 글 — 그대로 처리됩니다',
            'attachment_size_exceeded' => '첨부 크기 제한(:maxMB)을 넘는 파일이 있는 글 — 그대로 처리됩니다',
            'attachment_extension_not_allowed' => '대상 게시판이 받지 않는 형식의 첨부가 있는 글 — 그대로 처리됩니다',
            'file_upload_disabled' => '대상 게시판이 첨부를 쓰지 않음 — 기존 첨부는 그대로 남습니다',
            'comments_disabled' => '대상 게시판이 댓글을 쓰지 않음 — 댓글이 화면에 보이지 않습니다',
            'replies_disabled' => '대상 게시판이 답변글을 쓰지 않음 — 기존 답변글은 그대로 남습니다',
            'reply_depth_exceeded' => '대상 게시판의 답변 단계 제한을 넘는 답변글 — 그대로 처리됩니다',
            'links_disabled' => '대상 게시판이 링크를 쓰지 않음 — 링크가 화면에 보이지 않습니다',
            'title_length' => '제목 길이가 대상 게시판의 제한과 맞지 않는 글 — 그대로 처리됩니다',
            'content_length' => '본문 길이가 대상 게시판의 제한과 맞지 않는 글 — 그대로 처리됩니다',
            'secret_forced' => '대상 게시판은 모든 글이 비밀글임 — 비밀글로 바뀝니다',
            'category_missing' => '대상 게시판에 없는 분류를 쓰는 글',
            'fields_unavailable' => '대상 게시판에 같은 추가 항목이 없는 글 — 그 항목의 값이 화면에 보이지 않습니다',
            'reactions_disabled' => '대상 게시판이 반응을 쓰지 않음 — 반응이 화면에 보이지 않습니다',
            'scraps_disabled' => '대상 게시판이 스크랩을 쓰지 않음 — 기존 스크랩은 그대로 남습니다',
            'reports_disabled' => '대상 게시판이 신고를 쓰지 않음 — 신고 이력은 그대로 남습니다',
        ],
    ],

    // 게시판 유형 작업 메시지
    'board_type' => [
        'list' => '게시판 유형 목록을 조회했습니다.',
        'created' => '게시판 유형이 생성되었습니다.',
        'updated' => '게시판 유형이 수정되었습니다.',
        'deleted' => '게시판 유형이 삭제되었습니다.',
        'not_found' => '게시판 유형을 찾을 수 없습니다.',
        'delete_in_use' => ':count개 게시판에서 사용 중인 유형은 삭제할 수 없습니다.',
        'delete_is_default' => '기본값으로 설정된 유형은 삭제할 수 없습니다.',
    ],

    // 사용자 활동 메시지
    // RSS 피드
    'feed' => [
        'combined_description' => '이 사이트의 게시판 새 글을 모은 피드입니다.',
    ],

    // 새글 모음 (사용자·관리자 공용 응답 문구)
    'board_new' => [
        'fetch_success' => '새글 모음을 조회했습니다.',
        'fetch_failed' => '새글 모음 조회에 실패했습니다.',
        'delete_success' => '선택한 글과 댓글을 지웠습니다.',
        'delete_failed' => '선택한 글과 댓글 삭제에 실패했습니다.',
    ],

    'user_activities' => [
        'fetch_success' => '내 활동 게시글을 조회했습니다.',
        'fetch_failed' => '내 활동 게시글 조회에 실패했습니다.',
        'stats_success' => '활동 통계를 조회했습니다.',
        'stats_failed' => '활동 통계 조회에 실패했습니다.',
    ],

    // 게시판 환경설정 관련 메시지
    //
    // BoardSettingsController 가 ResponseHelper::moduleSuccess/moduleError 로 참조한다.
    // 프런트 언어팩(resources/lang/partial/*/messages.json)에만 있으면 __() 가 해석하지 못해
    // API 응답 message 에 원문 키가 그대로 나간다 (실패 경로는 레이아웃이 {{error.message}} 를
    // 그대로 노출하므로 사용자가 키를 보게 된다).
    'settings' => [
        'fetch_success' => '설정을 조회했습니다.',
        'fetch_failed' => '설정 조회에 실패했습니다.',
        'save_success' => '설정이 저장되었습니다.',
        'save_failed' => '설정 저장에 실패했습니다.',
        'save_error' => '설정 저장 중 오류가 발생했습니다.',
        'bulk_apply_success' => ':count개 게시판에 설정이 일괄 적용되었습니다.',
        'bulk_apply_aborted' => '일괄 적용 중 오류가 발생하여 모든 변경을 되돌렸습니다.',
        'bulk_apply_failed' => '설정 일괄 적용에 실패했습니다.',
        'clear_cache_success' => '설정 캐시가 초기화되었습니다.',
        'clear_cache_error' => '설정 캐시 초기화 중 오류가 발생했습니다.',
    ],

    // 테이블 관련 메시지
    'invalid_slug_format' => '슬러그 형식이 올바르지 않습니다. 소문자로 시작하고 소문자, 숫자, 하이픈만 사용할 수 있습니다. (슬러그: :slug)',
    'invalid_slug_length' => '슬러그 길이가 올바르지 않습니다. 1-50자 이내로 입력해주세요. (슬러그: :slug)',
    'table_already_exists' => '테이블이 이미 존재합니다. (테이블: :table)',
    'posts_table_not_found' => '게시글 테이블을 찾을 수 없습니다. (테이블: :table)',
    'table_creation_failed' => '테이블 생성에 실패했습니다. (테이블: :table, 오류: :error)',
    'table_drop_failed' => '테이블 삭제에 실패했습니다. (슬러그: :slug, 오류: :error)',

    // 공통
    'common' => [
        'guest' => '비회원',
        // 처리자가 시스템(자동 처리)인 경우의 표시명
        'system' => '시스템',
        'status' => [
            'published' => '게시중',
            'blinded' => '블라인드',
            'deleted' => '삭제됨',
        ],
        'blind_type' => [
            'auto' => '자동',
            'manual' => '수동',
        ],
        // FormatsBoardDate 표시 컨벤션 — 게시글/댓글/대시보드 캡션 등에서 공통 사용
        'relative_time' => [
            'just_now' => '방금 전',
            'minutes_ago' => ':count분 전',
            'hours_ago' => ':count시간 전',
            'days_ago' => ':count일 전',
            'months_ago' => ':count개월 전',
            'years_ago' => ':count년 전',
        ],
    ],
    'inquiry' => [
        'default_title' => '상품 문의',
        // 이커머스 문의 연동 훅(sirsoft-ecommerce.inquiry.*)에 답할 때 게시판이 던지는 실패 사유
        'board_changed' => '게시판 설정이 변경되어 해당 게시글을 찾을 수 없습니다. 관리자에게 문의하세요.',
        'update_failed' => '문의 수정에 실패했습니다.',
        'delete_failed' => '문의 삭제에 실패했습니다.',
        'reply_not_found' => '답변을 찾을 수 없습니다.',
        'reply_update_failed' => '답변 수정에 실패했습니다.',
        'reply_delete_failed' => '답변 삭제에 실패했습니다.',
    ],
    // 개인정보 보유기간 처리 — 코어 보유기간 커맨드·미리보기가 핸들러 이름으로 쓴다
    'privacy_retention' => [
        'target_columns' => [
            'title' => '제목',
            'author' => '작성자',
            'board' => '게시판 · 구분',
            'created_at' => '작성일',
        ],
        'target_kinds' => [
            'post' => '글',
            'comment' => '댓글',
        ],
        'handlers' => [
            'ip' => '게시판 작성 IP',
            'guest' => '게시판 비회원 작성자 정보',
        ],
    ],
    'dashboard' => [
        'fetch_success' => '대시보드 데이터를 조회했습니다.',
    ],
    // 알림 수신자 규칙 「관련 사용자」의 관계 이름 — 알림 설정 화면이 관계 키 대신 보인다.
    'notification_relations' => [
        'post_author' => '게시글 작성자',
        'parent_comment_author' => '원 댓글 작성자',
        'original_post_author' => '원글 작성자',
        'board_managers' => '게시판 관리자',
        'board_group_managers' => '그룹 관리자',
    ],
    // 알림 템플릿 편집 창 「사용 가능한 변수」 설명 — common 은 변수 키별 기본, by_type 은 그 알림에서만 뜻이 다른 변수. 없는 키는 선언 문자열을 그대로 쓴다.
    // 알림 본문 가림(1.3.4 S19) — 받는 사람이 글·댓글을 읽을 수 없을 때 댓글 내용 자리에 싣는다
    'notification_content_hidden' => '(글을 읽을 권한이 없어 댓글 내용을 표시하지 않습니다)',

    // 받는 사람이 목록을 볼 수 없을 때 글 제목 자리(1.3.4 S19)
    'notification_title_hidden' => '게시글',

    'notification_variables' => [
        'common' => [
            'name' => '수신자 이름',
            'app_name' => '사이트명',
            'board_name' => '게시판 이름',
            'post_title' => '게시글 제목',
            'comment_author' => '댓글 작성자',
            'comment_content' => '댓글 내용 (200자)',
            'post_url' => '게시글 URL',
            'site_url' => '사이트 URL',
            'action_type' => '처리 유형 (블라인드/삭제/복원)',
            'target_type' => '처리 대상 (게시글/댓글)',
            'post_author' => '게시글 작성자',
            'reason_type' => '신고 사유',
            'report_url' => '신고 관리 페이지 URL',
        ],
        'by_type' => [
            'reply_comment' => [
                'comment_author' => '답글 작성자',
                'comment_content' => '답글 내용 (200자)',
            ],
            'new_post_admin' => [
                'name' => '수신자 이름 (관리자)',
            ],
            'report_received_admin' => [
                'post_title' => '신고 대상 게시글 제목',
                'target_type' => '신고 대상 유형 (게시글/댓글)',
            ],
        ],
    ],
    // 콘솔 명령 출력
    'console' => [
        'playwright_seed' => [
            'cli_only' => 'CLI 전용 커맨드입니다.',
            'bypass_required' => 'G7_PLAYWRIGHT_BYPASS=1 환경변수가 필요합니다.',
        ],
        'seed_board_posts' => [
            'invalid_tag' => '--tag 는 영문 소문자·숫자·하이픈 1~40자여야 합니다(시드에는 필수).',
        ],
        'aggregate_stats' => [
            'done' => '게시판 현황 집계 완료: 최근 :days일치 :rows개 행 갱신',
            'dry_run_header' => '집계 대상 최근 :days일 (저장하지 않음):',
            'headers' => [
                'date' => '날짜',
                'posts' => '게시글',
                'comments' => '댓글',
            ],
        ],
        'prune_attachments' => [
            'temp_retention_disabled' => '임시 첨부 보존기간이 1일 미만이어서 임시 첨부 정리를 수행하지 않았습니다.',
            'temp_dry_run' => '보존기간(:days일) 경과 미연결 임시 첨부: :count건',
            'temp_done' => '보존기간(:days일) 경과 임시 첨부 :scanned건 중 :deleted건을 삭제했습니다. (실패 :failed건)',
            'purge_disabled' => '삭제 첨부 영구 정리가 꺼져 있어 실행하지 않았습니다. (attachment_settings.purge_enabled = false)',
            'purge_retention_disabled' => '삭제 첨부 보존기간이 1일 미만이어서 영구 정리를 수행하지 않았습니다.',
            'purge_dry_run' => '보존기간(:days일) 경과 삭제 첨부: :count건',
            'purge_done' => '보존기간(:days일) 경과 삭제 첨부 :scanned건 중 :deleted건을 영구 삭제했습니다. (실패 :failed건)',
        ],
        'recount' => [
            'headers' => [
                'board' => '게시판',
                'posts' => '글 수',
                'comments' => '댓글 수',
            ],
            'dry_run_done' => '재집계 대상 게시판 :total개 중 값이 바뀔 게시판은 :changed개입니다(저장하지 않았습니다).',
            'done' => '재집계 대상 게시판 :total개 중 :changed개의 값을 고쳤습니다.',
        ],
        'new_prune' => [
            'retention_disabled' => '새글 모음 보존 기간이 영구 보존(0)으로 설정돼 있어 지울 대상이 없습니다.',
            'dry_run' => '보존 기간(:days일) 밖 새글 모음 집계 행: :count건 (저장하지 않았습니다)',
            'done' => '보존 기간(:days일) 밖 새글 모음 집계 행 :count건을 지웠습니다.',
        ],
    ],
    // 게시판 모듈 시더 콘솔 출력
    'seeders' => [
        'board_permission_name' => [
            'synced' => '게시판 권한 이름 :count건을 맞췄습니다.',
        ],
        'issue162_measure' => [
            'guard' => '브라우저 실측 시더는 CLI 와 G7_PLAYWRIGHT_BYPASS=1 에서만 실행합니다.',
            'member' => '  회원 :email / :password',
            'board_exists' => '  - :slug 이미 있음',
            'board_created' => '  - :slug 생성',
            'posts' => '  - 표본 글 :count건 확인 (새로 만든 글의 비회원 비밀번호: :password)',
            'media_posts' => '  - 본문 미디어 표본 글 :count건 생성 (비회원 비밀번호: :password)',
            'done' => '브라우저 실측 데이터 준비 완료',
            'cleanup_done' => '브라우저 실측 데이터 정리 — :counts',
        ],
        'activity_log_sample' => [
            'skip_no_admin' => '관리자 사용자가 없어 게시판 활동 로그 시더를 건너뜁니다.',
            'skip_no_boards' => '샘플 게시판이 없어 게시판 활동 로그를 건너뜁니다.',
            'done' => '게시판 활동 로그 :count건 생성 완료.',
            'cleaned' => '이전 샘플 신고 활동 로그 :count건 정리 (표식 있는 행만).',
            'unmarked_kept' => '표식 없는 게시판 활동 로그 :count건은 운영 로그로 보고 남깁니다 (이전 버전 시더가 만든 샘플도 표식이 없어 정리되지 않습니다).',
        ],
        'board_reaction_type' => [
            'synced' => '반응 유형 \':code\' 동기화 (사용자 수정 보존).',
            'created' => '반응 유형 \':code\' 생성 완료.',
        ],
        'board_type' => [
            'synced' => '게시판 유형 \':slug\' 동기화 (사용자 수정 보존).',
            'created' => '게시판 유형 \':slug\' 생성 완료.',
        ],
        'database' => [
            'start' => '게시판 모듈 시더 시작',
            'install_types' => '[설치] 게시판 타입 / 반응 유형 생성',
            'sample_start' => '게시판 샘플 시더 실행',
            'steps' => [
                'boards' => '게시판 샘플 생성',
                'posts' => '게시글/댓글 샘플 생성',
                'reactions_scraps' => '반응·스크랩 샘플 생성',
                'reports' => '신고 샘플 생성',
                'notification_logs' => '알림 발송 이력 샘플 생성',
                'identity_logs' => '본인인증 이력 샘플 생성',
                'activity_logs' => '활동 로그 샘플 생성',
            ],
            'done' => '게시판 모듈 시더 완료!',
        ],
        'board_sample' => [
            'start' => '게시판 샘플 데이터 생성 중...',
            'no_admin_role_user' => 'admin 역할 사용자가 없습니다. board_manager_ids가 비어있게 됩니다.',
            'exists_skip' => ':slug 게시판이 이미 존재합니다. 스킵합니다.',
            'created' => ':slug 게시판 생성 완료 (테이블 + 권한 포함)',
            'failed' => ':slug 게시판 생성 실패: :error',
            'done' => '게시판 샘플 데이터 생성 완료: :count개',
        ],
        'identity_verification_log' => [
            'scope_label' => '게시판',
        ],
        'notification_log' => [
            'scope_label' => '게시판',
        ],
        'post_sample' => [
            'start' => '게시글/댓글 샘플 데이터 생성 중...',
            'stats_aggregated' => '대시보드 집계(board_stats) 최근 :days일 갱신 완료',
            'stats_failed' => '대시보드 집계 실패(시드는 계속): :error',
            'no_active_users' => '활성 회원이 없습니다. DummyUserSeeder를 먼저 실행하세요.',
            'users_count' => ':count명의 사용자로 게시글/댓글 생성',
            'admin_user' => '관리자: :name (ID: :id)',
            'step_user' => '스텝: :name (ID: :id)',
            'scaling' => '게시글 수 스케일링: 기본 :base개 → 요청 :requested개 (비율: :ratio)',
            'board_start' => ':slug 게시판 처리 시작',
            'board_done' => ':slug 게시판 처리 완료 (게시글 :posts, 답변글 :replies, 댓글 :comments)',
            'board_error' => ':slug 게시판 처리 중 오류: :error',
            'done' => '게시글/댓글 샘플 데이터 생성 완료 — 총 게시글 :posts개, 답변글 :replies개, 댓글 :comments개',
            'counts_syncing' => '비정규화 카운트 컬럼 동기화 중...',
            'counts_synced' => '게시글·댓글·게시판 카운트 컬럼 갱신 완료',
            'images_creating' => '샘플 이미지 파일 생성 중...',
            'images_skipped_no_gd' => 'PHP gd 확장이 없어 샘플 이미지·첨부 없이 진행합니다.',
            'image_created' => '샘플 이미지 #:index: :path',
            'posts_exist_skip' => ':slug 게시판에 이미 게시글 :count개가 있습니다. 스킵합니다.',
            'board_summary' => ':slug: 게시글 :posts개, 답변글 :replies개, 댓글 :comments개 생성',
            'badge_creating' => ':slug: 배지 케이스 보장 게시글 생성 중...',
            'badge_done' => ':slug: 배지 케이스 보장 게시글 :posts개, 답글 :replies개 생성 완료',
            'attachment_failed' => '첨부파일 레코드 생성 실패 (Post :post_id): :error',
        ],
        'reaction_scrap_sample' => [
            'start' => '반응·스크랩 샘플 데이터 생성 중...',
            'skip_no_boards' => '샘플 게시판이 없어 반응·스크랩 샘플을 건너뜁니다.',
            'skip_exists' => '샘플 게시판에 이미 반응·스크랩이 있습니다. 건너뜁니다.',
            'skip_few_users' => '활성 회원이 2명 이상 필요합니다. 반응·스크랩 샘플을 건너뜁니다.',
            'done' => '반응 :reactions건, 스크랩 :scraps건 생성 완료 (reaction_counts·scrap_count 재집계)',
        ],
        'report_sample' => [
            'start' => '신고 샘플 데이터 생성 중...',
            'skip_no_posts' => '이번 실행에서 만든 샘플 글이 없어 신고 샘플을 건너뜁니다 (이전 샘플 신고는 그대로 둡니다).',
            'no_boards' => '신고 기능이 활성화된 샘플 게시판이 없습니다.',
            'few_users' => '활성 회원이 2명 이상 필요합니다. DummyUserSeeder를 먼저 실행하세요.',
            'done' => '신고 케이스 생성 완료: :count건',
            'status_distribution' => '상태별 분포 (샘플):',
            'status_count' => ':status: :count건',
            'cleaned' => '이전 샘플 신고 :count건 정리 (표식 있는 케이스만)',
            'unmarked_kept' => '표식 없는 신고 :count건은 운영 데이터로 보고 남깁니다 (이전 버전 시더가 만든 샘플도 표식이 없어 정리되지 않습니다).',
            'guest_start' => '비회원 작성 콘텐츠 신고 데이터 생성 중...',
            'guest_done' => '비회원 작성 콘텐츠 신고 케이스 생성 완료: :count건',
            'multi_start' => '다중 신고자 케이스 생성 중...',
            'target_reporters' => '[:slug] :type #:id: :count명 신고',
            'multi_done' => '다중 신고자 케이스 생성 완료: :count건',
            'bulk_start' => '대량 신고자 케이스 생성 중...',
            'bulk_no_targets' => '대량 신고자 케이스를 만들 대상 글·댓글이 남아 있지 않습니다.',
            'bulk_done' => '대량 신고자 케이스 생성 완료: :count건 (자동 블라인드 기준 :threshold명)',
            'resubmit_start' => '재접수 케이스 생성 중...',
            'scenario_labels' => [
                'a' => '반려 후 재접수 (현재: 접수)',
                'b' => '반려 후 재접수 후 재반려',
                'c' => '중단 후 재접수 (현재: 접수)',
                'd' => '재접수 후 중단 처리',
            ],
            'scenario_no_target' => '시나리오 :key: 대상 없음 (건너뜀)',
            'scenario_created' => '시나리오 :key [:slug] :type #:id: :label',
            'scenario_e' => '시나리오 E: 게시판 삭제 후 남은 신고 케이스 생성',
            'resubmit_done' => '재접수/특수 케이스 생성 완료: :count건',
        ],
        // 이미지 썸네일 실측 시더 (Sample\ThumbnailMeasureSeeder·ThumbnailMeasureCleanupSeeder)
        'thumbnail_measure' => [
            'start' => '게시판 썸네일 실측 데이터 생성을 시작합니다.',
            'done' => '게시판 썸네일 실측 데이터 생성을 마쳤습니다.',
            'cleanup_start' => '게시판 썸네일 실측 데이터 정리를 시작합니다.',
            'cleanup_done' => '게시판 썸네일 실측 데이터 정리를 마쳤습니다.',
            'previous_removed' => '이전 실행의 게시판 실측 데이터를 지웠습니다: :counts',
            'data_title' => '게시판 실측 데이터',
            'data_headers' => [
                'board' => '게시판',
                'kind' => '구분',
                'post_id' => '글 ID',
                'attachment_id' => '첨부 ID',
                'hash' => '해시',
                'mime' => 'MIME',
                'size' => '크기',
                'preview_url' => '미리보기 주소',
            ],
            'kinds' => [
                'general' => '일반글',
                'secret' => '비밀글',
                'blinded' => '블라인드 글',
                'variants' => '변종 이미지 글',
                'reply_parent' => '답글 달린 원글',
                'reply' => '답글',
                'gallery' => '갤러리 글',
            ],
            'boards' => '게시판: :card (ID :card_id), :gallery (ID :gallery_id)',
            'cleanup_title' => '게시판 실측 데이터 정리',
            'cleanup_headers' => [
                'boards' => '게시판',
                'posts' => '글',
                'attachments' => '첨부',
                'attachment_files_failed' => '첨부 파일 삭제 실패',
                'temp_attachments' => '임시 첨부',
                'activity_logs' => '활동 로그',
            ],
        ],
    ],
    // 최근 검색어 범위 이름 (module.json search_scopes.posts.label — 관리자 환경설정 > 개인정보 「최근 검색어」 카드)
    'search_history' => [
        'scope_posts' => '게시글 검색',
    ],
];
