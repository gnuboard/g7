<?php

return [
    'board_group' => [
        'slug_required' => '그룹 주소는 필수입니다.',
        'slug_format' => '그룹 주소는 소문자, 숫자, 하이픈만 쓸 수 있으며 소문자로 시작해야 합니다.',
        'slug_unique' => '이미 사용 중인 그룹 주소입니다.',
        'name_required' => '그룹 이름은 필수입니다.',
        'description_no_html' => '그룹 설명에는 HTML 을 쓸 수 없습니다.',
        'access_users_max' => '접근 명단 회원은 최대 500명까지 지정할 수 있습니다.',
        'access_role_invalid' => '사용 중인 역할만 고를 수 있습니다(비회원 역할 제외).',
        'board_invalid' => '없는 게시판입니다. 목록을 새로 고친 뒤 다시 고르세요.',
        'reorder_stale' => '그룹 목록이 바뀌었습니다. 창을 닫고 다시 열어 주세요.',
        'boards_action_invalid' => '소속 게시판 처리 방법을 골라 주세요.',
        'target_group_required' => '옮길 그룹을 골라 주세요.',
        'target_group_invalid' => '옮길 그룹은 지우는 그룹과 다른 그룹이어야 합니다.',
    ],

    /*
    |--------------------------------------------------------------------------
    | 게시판 검증 메시지
    |--------------------------------------------------------------------------
    */

    // 일괄 적용 fields 검증 메시지
    'fields_invalid' => '선택한 :value 필드는 허용되지 않습니다.',

    // 게시판 설정 일괄 적용 검증 메시지
    'bulk_apply' => [
        'fields.required' => '일괄 적용할 항목을 하나 이상 선택해주세요.',
        'fields.min' => '일괄 적용할 항목을 하나 이상 선택해주세요.',
        'apply_all.required' => '전체 게시판 적용 여부를 지정해주세요.',
        'board_ids.required_if' => '전체 적용이 아닌 경우 대상 게시판을 선택해주세요.',
        'board_ids.*.exists' => '존재하지 않는 게시판입니다.',
    ],

    // slug 검증 메시지
    'slug' => [
        'required' => '게시판 슬러그는 필수입니다.',
        'format' => '게시판 슬러그는 영문 소문자로 시작하고 영문 소문자, 숫자, 하이픈(-)만 사용할 수 있습니다.',
        'unique' => '이미 사용 중인 게시판 슬러그입니다.',
        'reserved' => '「:value」 슬러그는 예약되어 있어 쓸 수 없습니다. 다른 이름을 사용해주세요.',
        'max' => '게시판 슬러그는 :max자를 초과할 수 없습니다.',
    ],

    // name 검증 메시지
    'name' => [
        'required' => '게시판명은 필수입니다.',
        'string' => '게시판명은 문자열이어야 합니다.',
        'max' => '게시판명은 :max자를 초과할 수 없습니다.',
    ],

    // type 검증 메시지
    'type' => [
        'required' => '게시판 유형은 필수입니다.',
    ],

    // 목록 설정 검증 메시지
    'per_page' => [
        'required' => '페이지당 게시글 수는 필수입니다.',
        'min' => '페이지당 게시글 수는 최소 :min개 이상이어야 합니다.',
        'max' => '페이지당 게시글 수는 최대 :max개를 초과할 수 없습니다.',
    ],
    'per_page_mobile' => [
        'required' => '모바일 페이지당 게시글 수는 필수입니다.',
        'min' => '모바일 페이지당 게시글 수는 최소 :min개 이상이어야 합니다.',
        'max' => '모바일 페이지당 게시글 수는 최대 :max개를 초과할 수 없습니다.',
    ],

    // 정렬 설정 검증 메시지
    'order_by' => [
        'required' => '정렬 기준은 필수입니다.',
        'in' => '정렬 기준으로 고를 수 없는 값입니다.',
    ],
    'order_field_key' => [
        'required_if' => '글 추가 항목으로 정렬하려면 항목을 골라 주세요.',
        'in' => '정렬 기준으로 쓸 수 없는 항목입니다. 사용 중인 항목에서 골라 주세요.',
    ],

    // 글 추가 항목 관리 검증 메시지
    'post_fields' => [
        'max_files' => '파일은 :max개까지 올릴 수 있습니다.',
        'not_file_field' => '파일을 받는 항목이 아닙니다.',
        'max_fields' => '글 추가 항목은 게시판마다 :max개까지 만들 수 있습니다.',
        'max_list_fields' => '글 목록에는 항목을 :max개까지 보일 수 있습니다.',
    ],
    'order_direction' => [
        'required' => '정렬 방향은 필수입니다.',
        'in' => '정렬 방향은 ASC 또는 DESC만 사용할 수 있습니다.',
    ],

    // 분류 검증 메시지
    'categories' => [
        'array' => '분류는 배열 형식이어야 합니다.',
        'max' => '분류는 최대 :max개까지 추가할 수 있습니다.',
        'item_max' => '분류명은 :max자를 초과할 수 없습니다.',
        'item_required' => '빈 분류명은 사용할 수 없습니다.',
    ],

    // 기능 설정 검증 메시지
    'show_view_count' => [
        'required' => '조회수 표시 여부는 필수입니다.',
    ],
    'secret_mode' => [
        'required' => '비밀글 모드는 필수입니다.',
        'in' => '비밀글 모드는 disabled, enabled, always 중 하나여야 합니다.',
    ],
    'use_comment' => [
        'required' => '댓글 사용 여부는 필수입니다.',
    ],
    'use_reply' => [
        'required' => '답글 사용 여부는 필수입니다.',
    ],
    'use_report' => [
        'required' => '신고 기능 사용 여부는 필수입니다.',
    ],

    // 제목 길이 제한 검증 메시지
    'min_title_length' => [
        'min' => '최소 제목 글자 수는 :min자 이상이어야 합니다.',
        'max' => '최소 제목 글자 수는 :max자를 초과할 수 없습니다.',
    ],
    'max_title_length' => [
        'min' => '최대 제목 글자 수는 :min자 이상이어야 합니다.',
        'max' => '최대 제목 글자 수는 :max자를 초과할 수 없습니다.',
        'gte_min' => '최대 제목 글자 수는 최소 제목 글자 수보다 작을 수 없습니다.',
    ],

    // 내용 길이 제한 검증 메시지
    'min_content_length' => [
        'min' => '최소 게시글 글자 수는 :min자 이상이어야 합니다.',
        'max' => '최소 게시글 글자 수는 :max자를 초과할 수 없습니다.',
    ],
    'max_content_length' => [
        'min' => '최대 게시글 글자 수는 :min자 이상이어야 합니다.',
        'max' => '최대 게시글 글자 수는 :max자를 초과할 수 없습니다.',
        'gte_min' => '최대 게시글 글자 수는 최소 게시글 글자 수보다 작을 수 없습니다.',
    ],

    // 댓글 길이 제한 검증 메시지
    'min_comment_length' => [
        'min' => '최소 댓글 글자 수는 :min자 이상이어야 합니다.',
        'max' => '최소 댓글 글자 수는 :max자를 초과할 수 없습니다.',
    ],
    'max_comment_length' => [
        'min' => '최대 댓글 글자 수는 :min자 이상이어야 합니다.',
        'max' => '최대 댓글 글자 수는 :max자를 초과할 수 없습니다.',
        'gte_min' => '최대 댓글 글자 수는 최소 댓글 글자 수보다 작을 수 없습니다.',
    ],

    // 파일 업로드 검증 메시지
    'use_file_upload' => [
        'required' => '파일 업로드 사용 여부는 필수입니다.',
    ],
    'max_file_size' => [
        'min' => '최대 파일 크기는 최소 :min MB 이상이어야 합니다.',
        'max' => '최대 파일 크기는 :max MB를 초과할 수 없습니다.',
    ],
    'max_file_count' => [
        'min' => '최대 파일 개수는 최소 :min개 이상이어야 합니다.',
        'max' => '최대 파일 개수는 :max개를 초과할 수 없습니다.',
    ],
    'link_count' => [
        'integer' => '링크 개수는 숫자로 입력해 주세요.',
        'min' => '링크 개수는 최소 :min개 이상이어야 합니다.',
        'max' => '링크 개수는 :max개를 넘을 수 없습니다.',
    ],
    'links' => [
        'array' => '링크 형식이 올바르지 않습니다.',
        'max' => '링크는 :max개까지 넣을 수 있습니다.',
        'url_required' => '링크 주소를 입력해 주세요.',
        'url_invalid' => 'http 나 https 로 시작하는 올바른 주소를 입력해 주세요.',
        'url_max' => '링크 주소는 :max자를 넘을 수 없습니다.',
        'title_max' => '링크 표시 이름은 :max자를 넘을 수 없습니다.',
        'title_invalid' => '링크 표시 이름은 글자로 입력해 주세요.',
    ],
    'attachment_descriptions' => [
        'array' => '파일 설명 형식이 올바르지 않습니다.',
        'max' => '파일 설명은 :max자를 넘을 수 없습니다.',
        'invalid' => '파일 설명은 글자로 입력해 주세요.',
    ],
    'allowed_extensions' => [
        'min' => '허용 파일 확장자를 최소 1개 이상 입력해야 합니다.',
    ],

    // 권한 설정 검증 메시지
    'permissions' => [
        'required' => '권한 설정은 필수입니다.',
        'roles_required' => '각 권한에 최소 하나 이상의 역할이 필요합니다. 다음 권한에 역할을 설정해주세요: :permissions',
        'roles' => [
            'required' => '권한에 역할을 선택해주세요.',
            'min' => '권한에 최소 하나 이상의 역할을 선택해주세요.',
            'exists' => '존재하지 않는 역할입니다.',
        ],
        'mode' => [
            'required' => '권한 모드를 선택해주세요.',
            'in' => '유효하지 않은 권한 모드입니다.',
        ],
    ],

    // 답글/대댓글 깊이 검증 메시지
    'max_reply_depth' => [
        'min' => '답변글 최대 깊이는 최소 :min 이상이어야 합니다.',
        'max' => '답변글 최대 깊이는 최대 :max까지 설정 가능합니다.',
    ],
    'max_comment_depth' => [
        'min' => '대댓글 최대 깊이는 최소 :min 이상이어야 합니다.',
        'max' => '대댓글 최대 깊이는 최대 :max까지 설정 가능합니다.',
    ],

    // 알림 설정 검증 메시지
    'notify_admin_on_post' => [
        'required' => '게시글 작성 시 관리자 알림 여부는 필수입니다.',
    ],
    'notify_author' => [
        'required' => '작성자 이메일 알림 여부는 필수입니다.',
    ],
    // 보안 설정 검증 메시지
    'blocked_keywords' => [
        'string' => '금지어 목록은 문자열이어야 합니다.',
        'max' => '금지어 목록은 :max자를 초과할 수 없습니다.',
    ],

    // 쿨다운 검증 메시지
    'cooldown_required' => ':time 후에 다시 작성할 수 있습니다.',
    'cooldown_required_report' => '신고는 :time 간격으로 가능합니다. 잠시 후 다시 시도해주세요.',
    'cooldown_duration' => [
        // 단위마다 따로 읽어 공백으로 잇는다(예: 「1시간 30분」). en 은 단위마다 단수·복수를 고른다.
        'seconds' => ':seconds초',
        'minutes' => ':minutes분',
        'hours' => ':hours시간',
    ],

    // 게시판 검증 (하위 호환성 유지)
    'board' => [
        'not_found' => '게시판을 찾을 수 없습니다.',
        'display_name_setting' => [
            'kind_unavailable' => '지금 쓸 수 없는 표시 이름 종류입니다. 다시 골라 주세요.',
        ],
        'name' => [
            'required' => '게시판명은 필수입니다.',
            'string' => '게시판명은 문자열이어야 합니다.',
            'max' => '게시판명은 :max자를 초과할 수 없습니다.',
        ],
        'slug' => [
            'required' => '게시판 슬러그는 필수입니다.',
            'string' => '게시판 슬러그는 문자열이어야 합니다.',
            'max' => '게시판 슬러그는 :max자를 초과할 수 없습니다.',
            'alpha_dash' => '게시판 슬러그는 영문, 숫자, 대시(-), 언더스코어(_)만 사용할 수 있습니다.',
            'unique' => '이미 사용 중인 게시판 슬러그입니다.',
            'regex' => '게시판 슬러그는 영문으로 시작해야 합니다.',
        ],
        'type' => [
            'required' => '게시판 유형은 필수입니다.',
            'in' => '유효하지 않은 게시판 유형입니다.',
        ],
        'description' => [
            'string' => '게시판 설명은 문자열이어야 합니다.',
            'max' => '게시판 설명은 :max자를 초과할 수 없습니다.',
        ],
        'per_page' => [
            'integer' => '페이지당 게시글 수는 정수여야 합니다.',
            'min' => '페이지당 게시글 수는 최소 :min개 이상이어야 합니다.',
            'max' => '페이지당 게시글 수는 최대 :max개를 초과할 수 없습니다.',
        ],
        'per_page_mobile' => [
            'integer' => '모바일 페이지당 게시글 수는 정수여야 합니다.',
            'min' => '모바일 페이지당 게시글 수는 최소 :min개 이상이어야 합니다.',
            'max' => '모바일 페이지당 게시글 수는 최대 :max개를 초과할 수 없습니다.',
        ],
        'secret_mode' => [
            'in' => '유효하지 않은 비밀글 모드입니다.',
        ],
    ],

    // 게시글 검증
    'post' => [
        // 본문 HTML 사용 권한(1.3.3, posts.use-html)
        'content_mode' => [
            'html_denied' => 'HTML 을 사용할 권한이 없습니다',
        ],
        'search_field' => [
            'in' => '유효하지 않은 검색 대상입니다.',
        ],
        'bulk' => [
            'ids' => [
                'required' => '게시글 ID는 필수입니다.',
                'array' => '게시글 ID는 배열 형식이어야 합니다.',
                'min' => '최소 1개 이상의 게시글을 선택해야 합니다.',
                'max' => '한 번에 :max개까지 선택할 수 있습니다.',
                'integer' => '게시글 ID는 정수여야 합니다.',
                'distinct' => '게시글 ID가 중복되었습니다.',
            ],
            'reason' => [
                'max' => '사유는 :max자를 초과할 수 없습니다.',
            ],
        ],
        'relocate' => [
            'action' => '이동 또는 복사를 골라야 합니다.',
            'targets' => [
                'required' => '대상 게시판을 골라야 합니다.',
                'move_one' => '이동은 게시판 한 곳으로만 할 수 있습니다.',
                'copy_max' => '대상 게시판은 :max개까지 고를 수 있습니다.',
                'distinct' => '같은 게시판을 두 번 고를 수 없습니다.',
                'same_board' => '지금 게시판은 대상으로 고를 수 없습니다.',
            ],
            'missing_category' => [
                'not_in_board' => '대상 게시판에 있는 분류를 골라야 합니다.',
            ],
        ],
        'title' => [
            'required' => '제목은 필수입니다.',
            'string' => '제목은 문자열이어야 합니다.',
            'min' => '제목은 최소 :min자 이상이어야 합니다.',
            'max' => '제목은 :max자를 초과할 수 없습니다.',
        ],
        'content' => [
            'required' => '내용은 필수입니다.',
            'string' => '내용은 문자열이어야 합니다.',
            'min' => '내용은 최소 :min자 이상이어야 합니다.',
            'max' => '내용은 :max자를 초과할 수 없습니다.',
        ],
        'category' => [
            'max' => '분류는 :max자를 초과할 수 없습니다.',
        ],
        'category_id' => [
            'exists' => '존재하지 않는 카테고리입니다.',
        ],
        'is_secret' => [
            'boolean' => '비밀글 여부는 참/거짓 값이어야 합니다.',
        ],
        'secret_password' => [
            'required_if' => '비밀글 비밀번호는 필수입니다.',
            'string' => '비밀글 비밀번호는 문자열이어야 합니다.',
            'min' => '비밀글 비밀번호는 최소 :min자 이상이어야 합니다.',
            'max' => '비밀글 비밀번호는 :max자를 초과할 수 없습니다.',
        ],
        'parent_id' => [
            'exists' => '존재하지 않는 원글입니다.',
            'not_found' => '원글을 찾을 수 없습니다.',
            'blinded' => '블라인드 처리된 게시글에는 답글을 작성할 수 없습니다.',
            'deleted' => '삭제된 게시글에는 답글을 작성할 수 없습니다.',
            'secret' => '열람 권한이 없는 비밀글에는 답글을 작성할 수 없습니다.',
            'depth_exceeded' => '이 게시판은 답글을 :max단계까지만 허용합니다.',
            'notice_not_allowed' => '공지사항에는 답글을 작성할 수 없습니다.',
        ],
        'reply_not_allowed' => '이 게시판은 답글 기능이 비활성화되어 있습니다.',
        'delete' => [
            'has_replies' => '답글이 달린 글은 삭제할 수 없습니다. 답글을 먼저 삭제해 주세요.',
        ],
        'status' => [
            'in' => '유효하지 않은 게시글 상태입니다.',
        ],
        'user_id' => [
            'exists' => '존재하지 않는 사용자입니다.',
        ],
        'author_name' => [
            'required' => '비회원은 작성자명을 입력해야 합니다.',
            'max' => '작성자명은 :max자를 초과할 수 없습니다.',
        ],
        'password' => [
            'required' => '비회원은 비밀번호를 입력해야 합니다.',
            'min' => '비밀번호는 최소 :min자 이상이어야 합니다.',
        ],
        'is_notice' => [
            'guest_not_allowed' => '비회원은 공지사항을 작성할 수 없습니다.',
        ],
        'blocked_keyword' => '금지어(":keyword")가 포함되어 있습니다.',
        'files' => [
            'array' => '첨부파일은 배열 형식이어야 합니다.',
            'max' => '최대 :max개의 파일만 업로드할 수 있습니다.',
            'file' => '유효한 파일이 아닙니다.',
            'file_max' => '파일 크기가 허용된 크기를 초과했습니다.',
            'mimes' => '허용되지 않은 파일 형식입니다.',
        ],
    ],

    // 게시판 표시 순서 저장 (관리자 게시판 목록 「순서 변경」)
    'boards' => [
        'reorder_stale' => '게시판 목록이 바뀌었습니다. 순서 변경 창을 닫고 다시 열어 주세요.',
    ],

    // 필드 속성명 (attributes)
    // 새글 모음·RSS 설정 칸 이름 — 검증 문구에 필드 키가 노출되지 않게 요청마다 명시 참조한다
    // (게시판 설정 라벨 묶음은 동적 조회라 정적 검사가 따라가지 못한다)
    'new_rss_attributes' => [
        'new_secret_visibility' => '새글 모음 비밀글 표시',
        'new_retention_days' => '새글 모음 보존 기간',
        'use_rss' => 'RSS 피드 사용',
        'rss_include_content' => 'RSS 본문 포함',
        'rss_item_count' => 'RSS 항목 수',
        'rss_content_length' => 'RSS 본문 길이',
        'rss_cache_ttl' => 'RSS 캐시 수명',
        'rss_feed_limit_total' => '통합 RSS 항목 상한',
    ],

    // 게시판 설정 소항목 — 게시판 등록·수정·기본값·일괄 적용 네 요청이 같은 라벨을 쓴다
    'board_option_attributes' => [
        'comment_lock_modify_count' => '댓글 수 수정 잠금',
        'comment_lock_delete_count' => '댓글 수 삭제 잠금',
        'reply_order' => '답변 순서',
        'use_list_view' => '글 보기 아래 목록',
        'use_signature' => '글쓴이 서명 보이기',
        'content_tail' => '게시판 하단 내용',
        'use_ip_view' => '글쓴이 IP 보이기',
        'ip_view_mask_octets' => 'IP 가릴 자리 수',
        'ip_view_targets' => 'IP 를 보여 줄 자리',
        'show_relocation_history' => '이동·복사 기록 표시',
        'use_search' => '사이트 통합검색 포함',
        'allow_post_template_choice' => '회원 양식 고르기 허용',
        // 복사 폼이 되돌려 보내는 원본 게시판 번호 (양식 복제용)
        'copy_from_board_id' => '복사할 원본 게시판',
        'copy_mode' => '복사 범위',
    ],

    // 게시판 양식
    'post_template' => [
        'max' => '양식은 게시판마다 최대 :max개까지 만들 수 있습니다.',
    ],

    'post_template_attributes' => [
        'name' => '양식 이름',
        'content' => '양식 내용',
        'content_mode' => '양식 형태',
        'is_default' => '기본 양식',
        'is_active' => '사용 여부',
        'sort_order' => '표시 순서',
    ],

    'attributes' => [
        // 게시판 그룹 (1.3.3)
        'board_group' => [
            'slug' => '그룹 주소',
            'name' => '그룹 이름',
            'description' => '그룹 설명',
            'display_order' => '순서',
            'access_users' => '접근 명단 회원',
            'access_roles' => '접근 명단 역할',
            'admins' => '그룹 관리자',
            'boards' => '소속 게시판',
            'is_active' => '사용 여부',
            'use_access_restriction' => '접근 제한',
            'search' => '검색어',
            'boards_action' => '소속 게시판 처리',
            'target_group_id' => '옮길 그룹',
            'group_ids' => '그룹 순서',
        ],
        // 글 이동·복사 요청
        'post_relocate' => [
            'action' => '처리 종류',
            'ids' => '선택한 글',
            'targets' => '대상 게시판',
            'missing_category' => '없는 분류의 처리',
        ],
        // 새글 모음 목록·골라 지우기 질의 칸
        'board_new' => [
            'view' => '구분',
            'board' => '게시판',
            'user' => '작성자',
            'from' => '시작일',
            'to' => '종료일',
            'page' => '페이지',
            'per_page' => '페이지 크기',
            'items' => '선택 항목',
            'item_type' => '항목 구분',
            'item_id' => '항목 번호',
        ],
        'content_media' => [
            'file' => '본문 미디어 파일',
            'temp_key' => '임시 키',
            'post_id' => '게시글 번호',
        ],
        // 본문 미디어 정책 하위 칸 — :kind 는 코어 미디어 종류 이름(이미지·동영상·오디오)
        'content_media_policy' => [
            'policy' => '본문 미디어 정책',
            'max_per_document' => '문서당 최대 본문 미디어 수',
            'kind' => ':kind 본문 미디어 설정',
            'enabled' => ':kind 본문 미디어 사용',
            'max_size_mb' => ':kind 파일당 최대 크기(MB)',
            'extensions' => ':kind 허용 확장자',
        ],
        'board_ids' => '게시판 순서',
        'bulk_members' => [
            'apply_all' => '대상 게시판 범위',
            'board_ids' => '대상 게시판',
            'user_uuids' => '회원',
            'member_type' => '구분',
            'mode' => '작업',
        ],
        'report_my' => [
            'search_field' => '검색 대상',
            'target_type' => '대상 구분',
            'status' => '처리 상태',
        ],
        'reaction_type' => [
            'id' => '반응 유형',
            'icon' => '아이콘 이미지',
        ],
        'reaction' => [
            'ids' => '반응 ID',
            'search_field' => '검색 대상',
            'target_type' => '대상 구분',
            'reaction_type_id' => '반응 유형',
        ],
        'use_comment_reaction' => '댓글 반응 사용',
        'scrap' => [
            'ids' => '스크랩 ID',
            'search_field' => '검색 대상',
        ],
        'settings' => [
            // basic_defaults
            'basic_defaults.type' => '게시판 유형',
            'basic_defaults.per_page' => '페이지당 게시글 수',
            'basic_defaults.per_page_mobile' => '모바일 페이지당 게시글 수',
            'basic_defaults.order_by' => '정렬 기준',
            'basic_defaults.order_field_key' => '정렬 기준 항목',
            'basic_defaults.order_direction' => '정렬 방향',
            'basic_defaults.secret_mode' => '비밀글 모드',
            'basic_defaults.use_comment' => '댓글 사용 여부',
            'basic_defaults.use_reply' => '답글 사용 여부',
            'basic_defaults.max_reply_depth' => '최대 답글 깊이',
            'basic_defaults.reply_delete_policy' => '답글 삭제 방식',
            'basic_defaults.secret_reply_visibility' => '비밀 답변 열람 범위',
            'basic_defaults.max_comment_depth' => '최대 댓글 깊이',
            'basic_defaults.comment_order' => '댓글 정렬',
            'basic_defaults.show_view_count' => '조회수 표시',
            'basic_defaults.use_report' => '신고 기능 사용',
            'basic_defaults.use_reaction' => '반응 기능 사용',
            'basic_defaults.use_comment_reaction' => '댓글 반응 사용',
            'basic_defaults.reaction_types' => '반응 유형',
            'basic_defaults.reaction_types.*.code' => '반응 유형 코드',
            'basic_defaults.reaction_types.*.name' => '반응 유형 이름',
            'basic_defaults.reaction_types.*.name.ko' => '반응 유형 이름(한국어)',
            'basic_defaults.reaction_types.*.icon_attachment_id' => '반응 유형 아이콘',
            'basic_defaults.reaction_types.*.display_order' => '반응 유형 표시 순서',
            'basic_defaults.reaction_types.*.is_active' => '반응 유형 사용 여부',
            'basic_defaults.active_reaction_types' => '사용할 반응 유형',
            'basic_defaults.min_title_length' => '최소 제목 길이',
            'basic_defaults.max_title_length' => '최대 제목 길이',
            'basic_defaults.min_content_length' => '최소 내용 길이',
            'basic_defaults.max_content_length' => '최대 내용 길이',
            'basic_defaults.min_comment_length' => '최소 댓글 길이',
            'basic_defaults.max_comment_length' => '최대 댓글 길이',
            'basic_defaults.use_file_upload' => '파일 업로드 사용',
            'basic_defaults.max_file_size' => '최대 파일 크기',
            'basic_defaults.max_file_count' => '최대 파일 개수',
            'basic_defaults.allowed_extensions' => '허용 파일 확장자',
            'basic_defaults.notify_admin_on_post' => '게시글 작성 시 관리자 알림',
            'basic_defaults.notify_author' => '작성자 알림',
            'basic_defaults.new_display_hours' => '신규 표시 시간',
            'basic_defaults.new_secret_visibility' => '새글 모음 비밀글 표시',
            'basic_defaults.new_retention_days' => '새글 모음 보존 기간',
            'basic_defaults.use_rss' => 'RSS 피드 사용',
            'basic_defaults.rss_include_content' => 'RSS 본문 포함',
            'basic_defaults.rss_item_count' => 'RSS 항목 수',
            'basic_defaults.rss_content_length' => 'RSS 본문 길이',
            'basic_defaults.rss_cache_ttl' => 'RSS 캐시 수명',
            'basic_defaults.rss_feed_limit_total' => '통합 RSS 항목 상한',
            // 게시판 설정 소항목 — 공용 라벨 묶음(board_option_attributes)과 같은 글자
            'basic_defaults.comment_lock_modify_count' => '댓글 수 수정 잠금',
            'basic_defaults.comment_lock_delete_count' => '댓글 수 삭제 잠금',
            'basic_defaults.reply_order' => '답변 순서',
            'basic_defaults.use_list_view' => '글 보기 아래 목록',
            'basic_defaults.use_signature' => '글쓴이 서명 보이기',
            'basic_defaults.content_tail' => '게시판 하단 내용',
            'basic_defaults.use_ip_view' => '글쓴이 IP 보이기',
            'basic_defaults.ip_view_mask_octets' => 'IP 가릴 자리 수',
            'basic_defaults.ip_view_targets' => 'IP 를 보여 줄 자리',
            'basic_defaults.show_relocation_history' => '이동·복사 기록 표시',
            'basic_defaults.use_search' => '사이트 통합검색 포함',
            'basic_defaults.allow_post_template_choice' => '회원 양식 고르기 허용',
            'basic_defaults.show_download_count' => '다운로드 횟수 표시',
            'basic_defaults.use_file_description' => '파일 설명 사용',
            'basic_defaults.use_link' => '링크 사용',
            'basic_defaults.link_count' => '링크 개수',
            'basic_defaults.default_board_permissions' => '기본 게시판 권한',
            // report_policy
            'report_policy.auto_hide_threshold' => '자동 숨김 신고 수',
            'report_policy.auto_hide_target' => '자동 숨김 대상',
            'report_policy.daily_report_limit' => '일일 신고 한도',
            'report_policy.rejection_limit_count' => '신고 기각 한도',
            'report_policy.rejection_limit_days' => '신고 기각 기간',
            // report_permissions
            'report_permissions.view_roles' => '신고 조회 권한 역할',
            'report_permissions.manage_roles' => '신고 처리 권한 역할',
            // spam_security
            'spam_security.blocked_keywords' => '금지어',
            'spam_security.post_cooldown_seconds' => '게시글 작성 쿨다운(초)',
            'spam_security.comment_cooldown_seconds' => '댓글 작성 쿨다운(초)',
            'spam_security.report_cooldown_seconds' => '신고 쿨다운(초)',
            'spam_security.view_count_cache_ttl' => '조회수 캐시 유효시간(초)',
            'spam_security.link_download_dedupe_minutes' => '링크 클릭·다운로드 중복 방지 시간(분)',
            // 묶음·나머지 칸 — 대체 문구에 필드 키가 보이지 않게 화면 이름을 쓴다
            '_tab' => '설정 탭',
            'basic_defaults' => '게시판 설정',
            'basic_defaults.use_scrap' => '스크랩 사용',
            'basic_defaults.blocked_keywords' => '금지어',
            'basic_defaults.reaction_types.*.id' => '반응 유형',
            'report_policy' => '신고 정책',
            'report_policy.notify_admin_on_report' => '신고 접수 관리자 알림',
            'report_policy.notify_admin_on_report_scope' => '알림 발송 범위',
            'report_policy.notify_author_on_report_action' => '신고 처리 알림',
            'report_permissions' => '신고 관리 권한',
            'spam_security' => '보안 설정',
            'notifications' => '알림 설정',
            'notifications.channels' => '알림 채널',
            'notifications.channels.*.id' => '알림 채널',
            'notifications.channels.*.is_active' => '알림 채널 사용 여부',
            'notifications.channels.*.sort_order' => '알림 채널 순서',
            'display' => '표시 설정',
            'display.date_display_format' => '날짜 표시 방식',
            'seo' => 'SEO 설정',
            'seo.meta_boards_title' => '게시판 목록 페이지 메타 제목',
            'seo.meta_boards_description' => '게시판 목록 페이지 메타 설명',
            'seo.meta_board_title' => '게시판 글 목록 페이지 메타 제목',
            'seo.meta_board_description' => '게시판 글 목록 페이지 메타 설명',
            'seo.meta_board_group_title' => '게시판 그룹 메인 페이지 메타 제목',
            'seo.meta_board_group_description' => '게시판 그룹 메인 페이지 메타 설명',
            'seo.meta_post_title' => '게시글 상세 페이지 메타 제목',
            'seo.meta_post_description' => '게시글 상세 페이지 메타 설명',
            'seo.seo_boards' => '게시판 목록 페이지 SEO 제공',
            'seo.seo_board' => '게시판 글 목록 페이지 SEO 제공',
            'seo.seo_post_detail' => '게시글 상세 페이지 SEO 제공',
            'attachment_settings.purge_enabled' => '삭제 첨부 영구 정리',
            'attachment_settings.purge_retention_days' => '삭제 첨부 보존기간',
        ],
        'post' => [
            'title' => '제목',
            'content' => '내용',
            'category' => '분류',
            'is_notice' => '공지사항',
            'is_secret' => '비밀글',
            'content_mode' => '내용 모드',
            'status' => '상태',
            'user_id' => '사용자 ID',
            'author_name' => '작성자명',
            'password' => '비밀번호',
            'parent_id' => '원글',
            'files' => '첨부파일',
            'file' => '첨부파일',
            'links' => '링크',
            'link_url' => '링크 주소',
            'link_title' => '링크 표시 이름',
            'attachment_descriptions' => '파일 설명',
        ],
        'comment' => [
            'content' => '댓글 내용',
            'author_name' => '작성자명',
            'password' => '비밀번호',
            'is_secret' => '비밀 댓글',
            'parent_id' => '상위 댓글',
            'user_id' => '사용자 ID',
            'ip_address' => 'IP 주소',
            'status' => '상태',
        ],
        'report' => [
            'reason_type' => '신고 유형',
            'reason_detail' => '신고 상세 내용',
            'status' => '신고 상태',
            'process_note' => '처리 메모',
            'ids' => '신고 ID',
        ],
        'blind' => [
            'reason' => '블라인드 사유',
        ],
        'restore' => [
            'reason' => '복원 사유',
        ],
        'board' => [
            'name' => '게시판 이름',
            'display_name_setting' => '작성자 표시 이름',
            'display_name_mode' => '작성자 표시 이름 방식',
            'display_name_kind' => '작성자 표시 이름 종류',
            'guest_author_fields' => '비회원 작성자 항목',
            'guest_author_field' => '비회원 작성자 항목 설정',
            'guest_author_field_post' => '비회원 작성자 항목의 게시글 설정',
            'guest_author_field_post_enabled' => '비회원 작성자 항목의 게시글 사용 여부',
            'guest_author_field_post_required' => '비회원 작성자 항목의 게시글 필수 여부',
            'guest_author_field_comment' => '비회원 작성자 항목의 댓글 설정',
            'guest_author_field_comment_enabled' => '비회원 작성자 항목의 댓글 사용 여부',
            'guest_author_field_comment_required' => '비회원 작성자 항목의 댓글 필수 여부',
            'description' => '게시판 설명',
            'add_to_menu' => '관리자 메뉴에 표시',
            'blocked_keywords' => '금지어',
        ],
        // 게시판 유형 — 다국어 이름 칸(코어 다국어 필수 문구가 칸 이름으로 쓴다)
        'board_type' => [
            'name' => '게시판 유형 이름',
        ],
        // 게시판 설정 일괄 적용
        'bulk_apply' => [
            'fields' => '적용 항목',
            'fields.*' => '적용 항목',
            'apply_all' => '전체 게시판 적용',
            'board_ids' => '대상 게시판',
            'board_ids.*' => '대상 게시판',
            'group_ids' => '대상 그룹',
            'group_ids.*' => '대상 그룹',
            'override_values' => '재정의 값',
            // 재정의 값의 컬럼 라벨 — settings 그룹과 동일 명칭 (범위 위반 메시지에 노출)
            'override_values.per_page' => '페이지당 게시글 수',
            'override_values.per_page_mobile' => '모바일 페이지당 게시글 수',
            'override_values.max_reply_depth' => '최대 답글 깊이',
            'override_values.reply_delete_policy' => '답글 삭제 방식',
            'override_values.secret_reply_visibility' => '비밀 답변 열람 범위',
            'override_values.max_comment_depth' => '최대 댓글 깊이',
            'override_values.min_title_length' => '최소 제목 길이',
            'override_values.max_title_length' => '최대 제목 길이',
            'override_values.min_content_length' => '최소 내용 길이',
            'override_values.max_content_length' => '최대 내용 길이',
            'override_values.min_comment_length' => '최소 댓글 길이',
            'override_values.max_comment_length' => '최대 댓글 길이',
            'override_values.max_file_size' => '최대 파일 크기',
            'override_values.max_file_count' => '최대 파일 개수',
            'override_values.new_display_hours' => '신규 표시 시간',
            'override_values.link_count' => '링크 개수',
            'override_values.use_link' => '링크 사용',
            'override_values.show_download_count' => '다운로드 횟수 표시',
            'override_values.use_file_description' => '파일 설명 사용',

            // attachment_settings
            'attachment_settings.purge_enabled' => '삭제 첨부 영구 정리',
            'attachment_settings.purge_retention_days' => '삭제 첨부 보존기간',
        ],
    ],

    // 블라인드 검증 메시지
    'blind' => [
        'reason' => [
            'required' => '블라인드 사유는 필수입니다.',
            'min' => '블라인드 사유는 최소 :min자 이상이어야 합니다.',
            'max' => '블라인드 사유는 :max자를 초과할 수 없습니다.',
            'string' => '블라인드 사유는 문자열이어야 합니다.',
        ],
    ],

    // 복원 검증 메시지
    'restore' => [
        'reason' => [
            'required' => '복원 사유는 필수입니다.',
            'min' => '복원 사유는 최소 :min자 이상이어야 합니다.',
            'max' => '복원 사유는 :max자를 초과할 수 없습니다.',
            'string' => '복원 사유는 문자열이어야 합니다.',
        ],
    ],

    // 댓글 검증
    'comment' => [
        'content' => [
            'required' => '댓글 내용은 필수입니다.',
            'string' => '댓글 내용은 문자열이어야 합니다.',
            'min' => '댓글 내용은 최소 :min자 이상이어야 합니다.',
            'max' => '댓글 내용은 :max자를 초과할 수 없습니다.',
        ],
        'post_id' => [
            'not_found' => '게시글을 찾을 수 없습니다.',
            'blinded' => '블라인드 처리된 게시글에는 댓글을 작성할 수 없습니다.',
            'deleted' => '삭제된 게시글에는 댓글을 작성할 수 없습니다.',
            'secret' => '열람 권한이 없는 비밀글에는 댓글을 작성할 수 없습니다.',
        ],
        'parent_id' => [
            'exists' => '존재하지 않는 댓글입니다.',
            'integer' => '상위 댓글 ID는 정수여야 합니다.',
            'not_found' => '부모 댓글을 찾을 수 없습니다.',
            'blinded' => '블라인드 처리된 댓글에는 답글을 작성할 수 없습니다.',
            'deleted' => '삭제된 댓글에는 답글을 작성할 수 없습니다.',
        ],
        'depth' => [
            'integer' => '댓글 깊이는 정수여야 합니다.',
            'min' => '댓글 깊이는 최소 :min 이상이어야 합니다.',
            'max' => '답글은 최대 :max단계까지만 작성할 수 있습니다.',
            'exceeded' => '이 게시판은 답글을 :max단계까지만 허용합니다.',
        ],
        'user_id' => [
            'exists' => '존재하지 않는 사용자입니다.',
        ],
        'author_name' => [
            'required' => '비회원은 작성자명을 입력해야 합니다.',
            'max' => '작성자명은 :max자를 초과할 수 없습니다.',
        ],
        'password' => [
            'required' => '비밀번호를 입력해주세요.',
            'min' => '비밀번호는 최소 :min자 이상이어야 합니다.',
        ],
        'blocked_keyword' => '금지어(":keyword")가 포함되어 있습니다.',
        'status' => [
            'in' => '유효하지 않은 댓글 상태입니다.',
        ],
    ],

    // 첨부파일 검증
    'content_media' => [
        'temp_key_required' => '본문 미디어 업로드에는 임시 키(UUID)가 필요합니다. 화면을 새로고침한 뒤 다시 시도해 주세요.',
    ],

    'attachment' => [
        'file' => [
            'required' => '파일은 필수입니다.',
            'file' => '유효한 파일이 아닙니다.',
            'max' => '파일 크기는 :max KB를 초과할 수 없습니다.',
            'mimes' => '허용되지 않은 파일 형식입니다.',
        ],
        // FormRequest messages()에서 사용하는 플랫 키
        'file_required' => '파일은 필수입니다.',
        'file_invalid' => '유효한 파일이 아닙니다.',
        'file_max' => '파일 크기는 :max MB를 초과할 수 없습니다.',
        'file_mimes' => '허용되지 않은 파일 형식입니다.',
        'post_id_required' => '게시글 ID는 필수입니다.',
        'post_id_invalid' => '유효하지 않은 게시글 ID입니다.',
        'collection_reserved' => '이 첨부 구분으로는 올릴 수 없습니다.',
        'max_count_exceeded' => '최대 업로드 파일 수(:max개)를 초과했습니다.',
        'extension_not_allowed' => '허용되지 않은 파일 확장자입니다: :extension',
        // 순서 변경 검증 메시지
        'orders_required' => '순서 정보는 필수입니다.',
        'orders_array' => '순서 정보는 배열 형식이어야 합니다.',
        'order_id_required' => '첨부파일 ID는 필수입니다.',
        'order_id_integer' => '첨부파일 ID는 정수여야 합니다.',
        'order_value_required' => '순서 값은 필수입니다.',
        'order_value_integer' => '순서 값은 정수여야 합니다.',
    ],

    // 카테고리 검증
    'category' => [
        'name' => [
            'required' => '카테고리명은 필수입니다.',
            'string' => '카테고리명은 문자열이어야 합니다.',
            'max' => '카테고리명은 :max자를 초과할 수 없습니다.',
        ],
        'max_count_exceeded' => '최대 카테고리 수(:max개)를 초과했습니다.',
    ],

    // 관리자 설정 검증 메시지
    'board_manager_ids' => [
        'required' => '게시판 관리자 값은 필수입니다.',
        'min' => '게시판 관리자는 최소 :min명 이상 지정해야 합니다.',
    ],

    // Custom Rule 메시지
    'category_in_use' => '":category" 분류는 현재 :count개의 게시글에서 사용 중입니다.',
    'board_type_invalid' => '유효하지 않은 게시판 타입입니다. 사용 가능한 타입: :types',

    // 게시판 유형 관리 검증
    'board_type' => [
        'slug_required' => '슬러그는 필수입니다.',
        'slug_format' => '슬러그는 소문자, 숫자, 하이픈만 사용할 수 있으며 소문자로 시작해야 합니다.',
        'slug_unique' => '이미 사용 중인 슬러그입니다.',
        'name_required' => '유형명은 필수입니다.',
        'name_ko_required' => '한국어 유형명은 필수입니다.',
    ],

    // 다국어 필드 검증
    'multilingual_default_locale_required' => '기본언어(:locale)의 값은 필수입니다.',

    // 권한 검증
    'permission' => [
        'invalid_role' => '유효하지 않은 역할입니다: :role',
    ],

    // 권한 이름 (검증 메시지용)
    'permission_names' => [
        'admin' => [
            'posts' => [
                'read' => '게시글 조회 (관리자)',
                'write' => '게시글 작성/수정/삭제 (관리자)',
                'read-secret' => '비밀글 조회 (관리자)',
            ],
            'comments' => [
                'read' => '댓글 조회 (관리자)',
                'write' => '댓글 작성/수정/삭제 (관리자)',
            ],
            'manage' => '타인 글/댓글 관리 (관리자)',
            'attachments' => [
                'upload' => '파일 업로드 (관리자)',
                'download' => '파일 다운로드 (관리자)',
            ],
        ],
        'posts' => [
            'list' => '목록 보기',
            'read' => '글 읽기',
            'write' => '게시글 작성',
            'write-reply' => '답변글 작성',
            'read-secret' => '비밀글 조회',
            'write-notice' => '공지 등록',
            'write-link' => '링크 입력',
            'use-html' => 'HTML 사용',
        ],
        'comments' => [
            'read' => '댓글 조회',
            'write' => '댓글 작성',
        ],
        'attachments' => [
            'upload' => '파일 업로드',
            'download' => '파일 다운로드',
        ],
        'manager' => '게시판 관리자',
    ],

    // 권한 필드 속성 접미사
    'role_field_suffix' => '역할',

    // 신고 관리 권한 설정 검증 메시지
    'report_permissions' => [
        'view_roles' => [
            'required_with' => '신고 조회 권한 역할을 최소 1개 이상 선택해주세요.',
            'min' => '신고 조회 권한 역할을 최소 :min개 이상 선택해주세요.',
        ],
        'manage_roles' => [
            'required_with' => '신고 처리 권한 역할을 최소 1개 이상 선택해주세요.',
            'min' => '신고 처리 권한 역할을 최소 :min개 이상 선택해주세요.',
        ],
    ],

    // 신고 검증 메시지
    'reaction' => [
        'reaction_type_id' => [
            'required' => '반응 유형은 필수입니다.',
            'integer' => '반응 유형은 정수여야 합니다.',
            'exists' => '존재하지 않는 반응 유형입니다.',
        ],
        'ids' => [
            'required' => '반응 ID는 필수입니다.',
            'array' => '반응 ID는 배열 형식이어야 합니다.',
            'min' => '최소 1개 이상의 반응을 선택해야 합니다.',
            'max' => '한 번에 :max개까지 선택할 수 있습니다.',
            'integer' => '반응 ID는 정수여야 합니다.',
            'distinct' => '반응 ID가 중복되었습니다.',
            'exists' => '존재하지 않는 반응입니다.',
        ],
        'search_field' => [
            'in' => '유효하지 않은 검색 대상입니다.',
        ],
        'target_type' => [
            'in' => '유효하지 않은 대상 구분입니다.',
        ],
    ],
    'report' => [
        'invalid_status_transition' => '현재 신고 상태에서는 해당 상태로 변경할 수 없습니다.',
        'status' => [
            'required' => '신고 상태는 필수입니다.',
            'in' => '유효하지 않은 신고 상태입니다.',
        ],
        'process_note' => [
            'max' => '처리 메모는 :max자를 초과할 수 없습니다.',
        ],
        'ids' => [
            'required' => '신고 ID는 필수입니다.',
            'array' => '신고 ID는 배열 형식이어야 합니다.',
            'min' => '최소 1개 이상의 신고를 선택해야 합니다.',
            'integer' => '신고 ID는 정수여야 합니다.',
            'exists' => '존재하지 않는 신고입니다.',
        ],
        'reason_type' => [
            'required' => '신고 사유는 필수입니다.',
            'in' => '유효하지 않은 신고 사유입니다.',
        ],
        'reason_detail' => [
            'required' => '신고 상세 내용은 필수입니다.',
            'min' => '신고 상세 내용은 최소 :min자 이상이어야 합니다.',
            'max' => '신고 상세 내용은 :max자를 초과할 수 없습니다.',
        ],
        'daily_limit_exceeded' => '오늘 신고 가능 횟수(:limit회)를 초과하였습니다.',
        'rejection_limit_exceeded' => '최근 :days일간 신고 반려가 :count회 누적되어 신고가 제한되었습니다.',
    ],

    // 스크랩 검증 메시지
    'scrap' => [
        'ids' => [
            'required' => '스크랩 ID는 필수입니다.',
            'array' => '스크랩 ID는 배열 형식이어야 합니다.',
            'min' => '최소 1개 이상의 스크랩을 선택해야 합니다.',
            'max' => '한 번에 :max개까지 선택할 수 있습니다.',
            'integer' => '스크랩 ID는 정수여야 합니다.',
            'distinct' => '스크랩 ID가 중복되었습니다.',
            'exists' => '존재하지 않는 스크랩입니다.',
        ],
        'search_field' => [
            'in' => '유효하지 않은 검색 대상입니다.',
        ],
    ],

    // 반응 유형 검증 메시지
    'reaction_type' => [
        'code' => [
            'regex' => '코드는 영문 소문자로 시작하고 영문 소문자·숫자·밑줄만 쓸 수 있습니다 (2~50자).',
            'distinct' => '반응 유형 코드가 중복되었습니다.',
            'unique' => '이미 사용 중인 코드입니다.',
        ],
        'name' => [
            'ko' => [
                'required' => '기본 언어(한국어) 이름을 입력하세요.',
            ],
        ],
        'icon_attachment_id' => [
            'exists' => '유효하지 않은 아이콘 이미지입니다.',
        ],
        'icon' => [
            'required' => '아이콘 이미지를 선택하세요.',
            'image' => '아이콘은 이미지 파일이어야 합니다.',
            'mimes' => '아이콘은 JPG·PNG·GIF·WEBP 형식만 올릴 수 있습니다.',
            'max' => '아이콘 이미지는 1MB 이하여야 합니다.',
        ],
    ],

    // 내 신고(마이페이지) 검증 메시지
    'report_my' => [
        'search_field' => [
            'in' => '유효하지 않은 검색 대상입니다.',
        ],
        'target_type' => [
            'in' => '유효하지 않은 대상 구분입니다.',
        ],
        'status' => [
            'in' => '유효하지 않은 처리 상태입니다.',
        ],
    ],
    // 개인정보 보유기간 설정 필드 라벨 — StoreBoardSettingsRequest::attributes() 가 키별로 읽는다
    'privacy_retention_attributes' => [
        'enabled' => '개인정보 보유기간 자동 파기',
        'ip_retention_days' => '작성 IP 보유기간',
        'guest_retention_days' => '비회원 작성자 정보 보유기간',
        'guest_mode' => '비회원 글 처리 방식',
    ],

    // 게시판 요청 공용 대체 문구 (Concerns\ProvidesFallbackRuleMessages) — 요청이 칸별 문구를 정하지 않은
    // 규칙에 쓴다. 조사를 괄호로 남기지 않고 받침과 무관하게 읽히도록 「값」「항목」을 붙인다
    'fallback' => [
        'in' => '선택한 :attribute 값이 올바르지 않습니다.',
        'not_in' => '선택한 :attribute 값은 쓸 수 없습니다.',
        'enum' => '선택한 :attribute 값이 올바르지 않습니다.',
        'exists' => '선택한 :attribute 값이 존재하지 않습니다.',
        'unique' => ':attribute 값이 이미 사용 중입니다.',
        'required_if' => ':other 값이 :value일 때 :attribute 항목은 필수입니다.',
        'required_with' => ':values 항목이 있으면 :attribute 항목도 필수입니다.',
        'required_without' => ':values 항목이 없으면 :attribute 항목은 필수입니다.',
        'same' => ':attribute 값이 :other 값과 같아야 합니다.',
        'different' => ':attribute 값은 :other 값과 달라야 합니다.',
    ],

    // 게시판 요청 공용 칸 이름 (Concerns\ProvidesFallbackRuleMessages) — 요청이 attributes() 로 이름을 주지
    // 않은 칸에 쓴다. 배열 항목(키.*)은 부모 칸 이름을 물려받는다.
    'fallback_attributes' => [
        'board_group' => '게시판 그룹',
        'action' => '처리 종류',
        'targets' => '대상 게시판',
        'target_board_ids' => '대상 게시판',
        'missing_category' => '없는 분류의 처리',
        'ids' => '선택 항목',
        'reason' => '사유',
        'limit' => '표시 개수',
        'period' => '기간',
        'type' => '게시판 유형',
        'name' => '이름',
        'slug' => '슬러그',
        'is_active' => '사용 여부',
        'search' => '검색어',
        'search_field' => '검색 대상',
        'sort' => '정렬',
        'sort_by' => '정렬 기준',
        'sort_order' => '정렬 방향',
        'filters' => '검색 조건',
        'filters.*.field' => '검색 대상',
        'filters.*.value' => '검색어',
        'filters.*.operator' => '검색 방식',
        'board_id' => '게시판',
        'board_slug' => '게시판',
        'boards' => '게시판',
        'group' => '게시판별 묶기',
        'user_uuid' => '회원',
        'post_id' => '게시글',
        'parent_id' => '원글',
        'reaction_type_id' => '반응 유형',
        'target_type' => '대상 구분',
        'target_status' => '변경할 상태',
        'reacted_at_from' => '반응일 시작',
        'reacted_at_to' => '반응일 끝',
        'scrapped_at_from' => '스크랩일 시작',
        'scrapped_at_to' => '스크랩일 끝',
        'reported_at_from' => '신고일 시작',
        'reported_at_to' => '신고일 끝',
        'verification_token' => '본인 확인 토큰',
        'force_delete' => '완전 삭제',
        'collection' => '첨부 묶음',
        'temp_key' => '임시 업로드 키',
        'order' => '첨부 순서',
        'order.*.id' => '첨부파일',
        'order.*.order' => '첨부 순서 번호',
        'categories' => '분류',
        'board_manager_ids' => '게시판 관리자',
        'board_step_ids' => '게시판 스텝',
        'permissions' => '권한',
        'permissions.*.roles' => '권한 역할',
        'reply_delete_policy' => '답글 삭제 방식',
        'secret_reply_visibility' => '비밀 답변 열람 범위',
        'attachment_ids' => '첨부파일',
        'password' => '비밀번호',
    ],

    // 본인인증 정책 탭 검증 메시지
    'identity_policy' => [
        'target_not_owned' => '게시판 본인인증 정책은 게시판 지점만 대상으로 할 수 있습니다. 훅·사용자 지정 범위는 「sirsoft-board.」, 경로 범위는 「api.modules.sirsoft-board.」로 시작해야 합니다.',
        'nothing_to_update' => '변경할 항목이 없습니다.',
    ],
];
