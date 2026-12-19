<?php

/**
 * 사이트 템플릿 호환성 점검 문구 — 명령 `template:check-compat` 과 관리자 템플릿 상세 창이 함께 쓴다.
 *
 * 항목(`items`)·확인 필요(`catalog`)는 title(무엇이 다른가)·symptom(화면에서 무엇이 어떻게 되나)·fix(고칠 곳) 세 문장이다.
 */
return [
    // 여러 자리를 한 줄로 줄인 위치 표시
    'and_more' => ':first 외 :count곳',

    'levels' => [
        'error' => '오류',
        'warning' => '경고',
        'notice' => '알림',
        'review' => '확인 필요',
    ],

    'types' => [
        'user' => '사용자',
        'admin' => '관리자',
    ],

    'messages' => [
        'checked' => '호환성 점검을 마쳤습니다.',
        'failed' => '템플릿을 점검하지 못했습니다: :error',
        'not_installed' => '설치되지 않은 템플릿입니다: :identifier',
    ],

    'items' => [
        'login_step_unhandled_both' => [
            'title' => '로그인 화면이 2단계 인증·비밀번호 변경 단계를 처리하지 않습니다',
            'symptom' => '2단계 인증을 켜거나 관리자가 비밀번호를 정해 준 회원은 로그인 버튼을 눌러도 로그인되지 않습니다. 화면에는 로그인할 수 없다는 안내만 보입니다.',
            'fix' => '로그인 액션의 성공 분기에 :steps 처리를 넣으세요. 기본 템플릿의 로그인 화면이 같은 분기를 갖고 있습니다.',
        ],
        'login_step_unhandled_two_factor' => [
            'title' => '로그인 화면이 2단계 인증 단계를 처리하지 않습니다',
            'symptom' => '2단계 인증을 켠 사이트에서 회원이 로그인할 수 없습니다. 화면에는 로그인할 수 없다는 안내만 보입니다.',
            'fix' => '로그인 액션의 성공 분기에 :steps 처리를 넣으세요. 기본 템플릿의 로그인 화면이 같은 분기를 갖고 있습니다.',
        ],
        'login_step_unhandled_password_change' => [
            'title' => '로그인 화면이 비밀번호 변경 단계를 처리하지 않습니다',
            'symptom' => '관리자가 비밀번호를 정해 줬거나 비밀번호가 만료된 회원이 로그인할 수 없습니다. 화면에는 로그인할 수 없다는 안내만 보입니다.',
            'fix' => '로그인 액션의 성공 분기에 :steps 처리를 넣으세요. 기본 템플릿의 로그인 화면이 같은 분기를 갖고 있습니다.',
        ],
        'component_missing' => [
            'title' => ':component 컴포넌트가 이 템플릿에 없습니다',
            'symptom' => '이 컴포넌트를 쓰는 자리가 안쪽 내용까지 함께 비어 보입니다.',
            'fix' => 'components.json 과 컴포넌트 소스에 :component 컴포넌트를 더한 뒤 템플릿을 다시 빌드하세요.',
        ],
        'api_missing' => [
            'title' => '부르는 서버 주소가 없습니다',
            'symptom' => ':layouts 화면에서 이 요청이 404 로 실패합니다.',
            'fix' => '이 요청을 현재 주소로 바꾸세요. 옮겨진 주소는 업그레이드 안내와 API 문서에 있습니다.',
        ],
        'manifest_core_range' => [
            'title' => '현재 코어가 이 템플릿의 요구 범위 밖입니다',
            'symptom' => '코어 :core 는 이 템플릿이 선언한 범위(:range)에 들지 않아, 템플릿이 자동으로 꺼질 수 있습니다.',
            'fix' => '이 코어에서 화면이 정상인지 확인한 뒤 template.json 의 g7_version 범위를 고치세요.',
        ],
        'manifest_declaration' => [
            'title' => '템플릿 선언을 확인하세요',
            'symptom' => ':reason',
            'fix' => '템플릿의 선언이나 빌드 설정을 고친 뒤 다시 빌드하세요. 설치·업데이트 때 나오는 경고와 같은 검사입니다.',
        ],
        'manifest_error_handling' => [
            'title' => '추가 정보 입력 요구를 처리하지 않습니다',
            'symptom' => '「기존 회원에게도 입력 요구」를 켠 회원 항목이 있습니다. 그 항목이 빈 회원이 글을 쓰거나 저장하면 오류 문구만 나오고 입력 화면으로 가지 못합니다.',
            'fix' => 'template.json 의 errorHandling 403 에 required_fields_pending 처리를 넣고 추가 정보 입력 화면으로 보내세요.',
        ],
        'manifest_color_scheme_default' => [
            'title' => '다크 방식 선언이 없어 .dark 클래스 방식으로 보고 있습니다',
            'symptom' => '편집기 등 확장 화면은 <html> 의 .dark 클래스를 따라 어두워집니다.',
            'fix' => '시스템 설정이나 다른 클래스로 다크를 켜는 템플릿이면 template.json 에 features.color_scheme 을 선언하세요. .dark 를 쓰면 그대로 두어도 됩니다.',
        ],
        'manifest_hard_dependencies' => [
            'title' => '확장 :count개를 필수 의존으로 선언했습니다',
            'symptom' => ':extensions 중 하나를 끄면 사이트 전체가 503 이 됩니다.',
            'fix' => '없어도 되는 확장은 template.json 의 dependencies 에서 integrations 로 옮기세요.',
        ],
        'slot_dropped' => [
            'title' => '「:extensions」 확장이 붙을 자리가 없습니다 (:slot)',
            'symptom' => ':symptom',
            'fix' => ':layout 레이아웃에 :slot 자리를 두세요. 놓는 곳은 문서의 표와 기본 템플릿의 같은 화면을 따르면 됩니다.',
        ],
        'slot_dropped_layout' => [
            'title' => '「:extensions」 확장이 쓰는 화면이 없습니다 (:layout)',
            'symptom' => '이 화면에 붙는 확장의 표시와 동작이 빠집니다.',
            'fix' => '이 화면을 쓰는 사이트면 :layout 레이아웃과 라우트를 더하세요. 쓰지 않는 화면이면 그대로 두어도 됩니다.',
        ],
        'slot_dropped_shimmed' => [
            'title' => '「:extensions」 확장의 자리를 코어 호환 처리로 채우고 있습니다 (:slot)',
            'symptom' => '지금도 화면에 보입니다. 화면을 크게 고치면 자리를 찾지 못해 사라질 수 있습니다.',
            'fix' => ':layout 레이아웃에 :slot 자리를 직접 두면 호환 처리 없이 그려집니다.',
        ],
        'slot_contract_missing' => [
            'title' => '확장이 쓰는 자리가 없습니다 (:slot)',
            'symptom' => '지금 켜진 확장은 쓰지 않습니다. 이 자리를 쓰는 확장을 켜면: :symptom',
            'fix' => ':layout 레이아웃에 :slot 자리를 미리 두세요.',
        ],
        'slot_props_missing' => [
            'title' => ':slot 자리에 넘기지 않는 속성이 있습니다 (:prop)',
            'symptom' => ':symptom',
            'fix' => ':layouts 의 :slot 확장점에 :prop 속성을 넘기세요. 기본 템플릿의 같은 화면에 예가 있습니다.',
        ],
        'route_missing' => [
            'title' => ':screen 화면이 없습니다',
            'symptom' => ':symptom',
            'fix' => 'routes.json 에 :paths 라우트와 그 레이아웃을 더하세요.',
        ],
        'route_missing_self_served' => [
            'title' => ':screen 화면이 없어 확장의 단독 화면으로 엽니다',
            'symptom' => ':symptom',
            'fix' => '사이트 디자인으로 보이게 하려면 routes.json 에 :paths 라우트와 그 레이아웃을 더하세요.',
        ],
        'i18n_missing' => [
            'title' => '다국어 키 :count개가 없어 글자가 그대로 보입니다',
            'symptom' => ':places 에 키 이름이 그대로 보입니다.',
            'fix' => '템플릿 lang 에 키를 더하세요: :keys',
        ],
        'deprecation_handler' => [
            'title' => '없는 핸들러를 씁니다 (:handler)',
            'symptom' => '이 이름의 핸들러는 등록돼 있지 않아, 누르거나 화면을 열어도 그 동작이 실행되지 않습니다. 뒤에 이어지는 동작도 멈춥니다.',
            'fix' => ':replacement 핸들러로 바꾸세요.',
        ],
        'deprecation_component' => [
            'title' => ':component 컴포넌트는 제공하지 않습니다',
            'symptom' => '본문 입력 칸이 서식 편집기로 바뀌지 않습니다.',
            'fix' => ':replacement 컴포넌트나 html_editor 확장점으로 바꾸세요.',
        ],
        'deprecation_responsive_prefix' => [
            'title' => '화면 폭 접두 클래스(md: 등)를 쓰는 레이아웃이 :count개 있습니다',
            'symptom' => '이 템플릿은 자기 CSS 를 빌드하므로 지금은 그대로 보입니다. 기본 템플릿의 CSS 를 다시 가져오면 그 클래스가 빠져 배치가 달라질 수 있습니다.',
            'fix' => '기본 템플릿의 레이아웃을 옮겨 올 때 <responsive> 와 class-merge(7.2.1 이상)로 적으세요. 자동 변환 도구(scripts/layout-classmerge)는 <responsive class> 를 class-merge 로 바꾸는 용도이고, 접두 클래스는 바꾸지 않습니다.',
        ],
        'override_unconstrained' => [
            'title' => '「:extension」 확장의 화면 조각을 버전 범위 없이 대신 그립니다',
            'symptom' => '그 확장이 업데이트로 바뀌어도 템플릿의 옛 조각이 계속 덮어, 새 기능이 보이지 않을 수 있습니다.',
            'fix' => '조각 머리에 version-constraint 로 맞춘 확장 버전 범위를 적으세요.',
        ],
        'component_lint_unregistered_handler' => [
            'title' => '등록되지 않은 핸들러를 부릅니다 (:handler)',
            'symptom' => '누르거나 화면을 열어도 그 동작이 실행되지 않고, 뒤에 이어지는 동작도 멈춥니다.',
            'fix' => '템플릿의 src/handlers 에 등록하거나 지금 있는 핸들러로 바꾸세요.',
        ],
        'component_lint_hoist_prop_not_supported_by_template' => [
            'title' => ':component 컴포넌트가 지원하지 않는 속성을 씁니다 (:prop)',
            'symptom' => '그 속성으로 넘긴 내용이 화면에 나오지 않습니다(창 아래 단추 등).',
            'fix' => '이 템플릿의 :component 컴포넌트에 :prop 속성을 구현하고 components.json 에 적으세요.',
        ],
        'component_lint_component_type_mismatch' => [
            'title' => ':component 컴포넌트의 종류가 목록과 다릅니다',
            'symptom' => '레이아웃에는 :written, 목록에는 :declared 로 적혀 있어 편집기에서 잘못 다뤄질 수 있습니다.',
            'fix' => '레이아웃의 type 을 :declared 로 맞추세요.',
        ],
        'component_lint_extension_component_not_installed' => [
            'title' => '설치되지 않은 확장 컴포넌트를 씁니다 (:name)',
            'symptom' => '그 자리가 비어 보입니다.',
            'fix' => ':extension 확장을 설치하거나, 쓰지 않으면 그 자리를 레이아웃에서 빼세요.',
        ],
        'component_lint_class_merge_breakpoint_variant' => [
            'title' => 'class-merge 에 화면 폭 접두 클래스를 썼습니다',
            'symptom' => '화면 폭을 바꿔도 그 클래스가 기대한 폭에서 적용되지 않습니다.',
            'fix' => '폭마다 <responsive> 구간을 나누고 접두 없는 클래스를 적으세요.',
        ],
    ],

    // 자리가 빠졌을 때의 증상 — docs/extension 의 계약 표와 같은 목록(시험이 잠근다)
    'slots' => [
        'unknown' => '이 자리에 붙는 확장의 표시가 화면에 나오지 않습니다.',
        'user' => [
            'mypage_order_payment_provider_slot' => '주문 상세에 가상계좌 입금 안내(계좌·금액·기한)와 매출전표·영수증 링크가 보이지 않습니다.',
            'mypage_order_cash_receipt_slot' => '주문 상세에 현금영수증 카드가 보이지 않습니다.',
            'withdraw_warnings' => '회원 탈퇴 확인 창에서 「환불로 받은 마일리지도 소멸」 경고가 빠집니다.',
            'shop_checkout_cash_receipt_slot' => '주문서에서 현금영수증을 신청할 수 없습니다.',
            'shop_checkout_extensions' => '결제가 실패하거나 취소돼도 안내 창이 뜨지 않습니다.',
            'address_search_slot' => '주소 입력 칸에 주소 검색 단추가 없습니다.',
            'html_content' => '편집기로 쓴 본문의 서식이 빠진 채 보입니다.',
            'html_editor' => '본문 입력 칸이 서식 편집기 대신 기본 입력 칸으로 나옵니다.',
            'attachment_uploader' => '업로더 플러그인을 켜도 첨부 칸이 기본 업로더 그대로입니다.',
            'identity_provider_ui_provider' => '본인인증 창에 인증 단추가 없습니다.',
            'home_hero' => '사이트 홈 상단 배너가 보이지 않습니다.',
            'home_content_top' => '운영자가 페이지 › 화면 노출에서 「홈 본문 위」에 올린 페이지가 홈에 나오지 않습니다.',
            'home_content_bottom' => '운영자가 페이지 › 화면 노출에서 「홈 본문 아래」에 올린 페이지가 홈에 나오지 않습니다.',
            'shop_hero' => '쇼핑몰 메인 상단 배너가 보이지 않습니다.',
            'board_hero' => '게시판 목록 상단 배너가 보이지 않습니다.',
            'product_hero' => '상품 상세 상단 배너가 보이지 않습니다.',
            'category_hero' => '상품 분류 상단 배너가 보이지 않습니다.',
            'user_global_overlay' => '쿠키 동의 배너와 공지 팝업이 뜨지 않습니다.',
            'user_global_footer' => '푸터 아래 쇼핑몰 사업자 정보(상호·사업자번호·통신판매업 신고번호)가 보이지 않습니다.',
            'board_post_row_badges' => '글 목록 제목 옆에 확장의 표시가 붙지 않습니다.',
            'board_post_header_badges' => '글 상세 제목 옆에 확장의 표시가 붙지 않습니다.',
            'board_comment_row_badges' => '댓글 작성자 옆에 확장의 표시가 붙지 않습니다.',
            'board_post_form_top' => '글쓰기 화면 위쪽에 확장의 입력 칸이 나오지 않습니다.',
            'board_post_form_bottom' => '글쓰기 화면 아래쪽에 확장의 입력 칸이나 동의 문구가 나오지 않습니다.',
            'auth_login_extensions' => '로그인 화면에 소셜·회사 계정 로그인 단추가 없습니다.',
            'auth_register_extensions' => '가입 화면에 소셜 가입 단추가 없습니다.',
            'mypage_reauth_methods' => '비밀번호 없는 회원이 정보 수정 전에 「소셜 계정으로 다시 확인」을 볼 수 없습니다.',
            'mypage_change_password_reauth' => '비밀번호 없는 회원이 비밀번호를 처음 정하기 전 재확인 단추를 볼 수 없습니다.',
            'member_field_input' => '확장이 더한 유형의 회원 항목에 입력 칸이 없습니다.',
            'register_extension_fields' => '가입 화면에 확장의 입력 칸이 나오지 않습니다.',
            'register_privacy_agreement' => '가입 화면의 개인정보 동의 줄 뒤에 확장의 줄이 붙지 않습니다.',
            'profile_bio_card' => '내 정보 수정 화면에 확장의 카드가 붙지 않습니다.',
            'profile_view_bio_card' => '내 정보 화면에 연결 계정·개인정보·회사 계정·본인인증 카드가 보이지 않습니다.',
            'profile_security_card' => '내 정보 화면에 2단계 인증 등록 카드가 없어, 인증 앱 등록을 필수로 정하면 회원이 등록할 길이 없습니다.',
            'mypage_tab_content' => '내 정보 화면에 마일리지·배송지 카드가 보이지 않고, 탭을 바꿀 때 화면 전체가 가려집니다.',
            'order_complete_payment_summary' => '주문 완료 화면에 결제 영수증·입금 안내가 보이지 않습니다.',
            'header_currency_inject_anchor' => '머리글에 통화·배송 국가 선택이 보이지 않습니다.',
        ],
        'admin' => [
            'admin_dashboard_quick_menu' => '대시보드 바로가기 줄에 확장의 바로가기가 나오지 않습니다.',
            'admin_dashboard_commerce' => '예전 방식으로 만든 쇼핑몰 확장의 대시보드 영역이 보이지 않습니다.',
            'admin_dashboard_community' => '예전 방식으로 만든 커뮤니티 확장의 대시보드 영역이 보이지 않습니다.',
            'admin_user_list_filters' => '회원 목록에 확장의 필터(마일리지·회사 계정 등)가 나오지 않습니다.',
            'identity_provider_ui_provider' => '관리자 화면의 본인인증 창에 인증 단추가 없습니다.',
            'notification_definition_row_footer' => '알림 설정의 알림 줄에 확장의 설정(알림톡 등)이 나오지 않습니다.',
            'notification_template_form_sections' => '알림 템플릿 편집 창에 확장의 입력 구역이 나오지 않습니다.',
            'notification_template_form_footer_actions' => '알림 템플릿 편집 창 아래에 확장의 단추가 나오지 않습니다.',
            'html_editor' => '관리자 본문 입력 칸이 서식 편집기 대신 기본 입력 칸으로 나옵니다.',
            'attachment_uploader' => '업로더 플러그인을 켜도 사이트 로고 등의 업로드 칸이 기본 업로더 그대로입니다.',
            'address_search_slot' => '회원 수정 화면의 주소 칸에 주소 검색 단추가 없습니다.',
            'admin_login_extensions' => '관리자 로그인 화면에 회사 계정 로그인 단추가 없습니다.',
            'member_field_input' => '확장이 더한 유형의 회원 항목에 입력 칸이 없습니다.',
            'member_field_type_options' => '환경설정 › 회원의 항목 추가 창에서 확장 유형의 옵션을 정할 수 없습니다.',
            'dashboard_tabs' => '대시보드 위쪽 바로가기 탭에 확장의 탭이 나오지 않습니다.',
            'dashboard_extension_tab_content' => '대시보드에 게시판·쇼핑몰 등 확장의 구역이 보이지 않습니다.',
            'header_currency_inject_anchor' => '관리자 머리글에 통화 선택이 보이지 않습니다.',
            'users_data_grid' => '회원 목록 표에 확장의 열(소셜·회사 계정 연결)이 나오지 않습니다.',
            'column_selector' => '회원 목록의 열 선택에 확장의 열이 나오지 않습니다.',
            'user_detail_tabs' => '회원 상세에 확장의 탭(게시판·쇼핑몰·마케팅 동의 등)이 나오지 않습니다.',
            'extension_tab_content' => '회원 상세에서 확장 탭을 눌러도 내용이 비어 있습니다.',
            'user_form_tabs' => '회원 등록·수정에 확장의 탭이 나오지 않습니다.',
            'extension_form_content' => '회원 등록·수정에서 확장 탭의 내용이 비어 있습니다.',
            'notif_channel_content' => '환경설정 알림 채널 탭에 확장 채널의 안내가 나오지 않습니다.',
            'notification_log_datagrid' => '알림 발송 이력에 확장의 열(발송 결과 등)이 나오지 않습니다.',
        ],
    ],

    // 확장점은 있는데 속성을 넘기지 않을 때의 증상
    'slot_props' => [
        'html_editor' => [
            'mediaUpload' => '회원이 글 본문에 이미지를 올릴 수 없습니다.',
        ],
        'html_content' => [
            'ugcLinks' => '회원이 쓴 글의 링크에 검색엔진용 표시(ugc·nofollow)가 붙지 않아 스팸 링크가 그대로 평가됩니다.',
        ],
        'attachment_uploader' => [
            'uploader' => '업로더 플러그인을 켜면 그 첨부 칸에서 파일을 올릴 수 없습니다.',
        ],
        'member_field_input' => [
            'field' => '확장이 더한 유형의 회원 항목이 어떤 항목인지 알 수 없어 입력 칸이 비어 나옵니다.',
        ],
    ],

    // 서버가 만드는 화면 주소 — 묶음별 이름과 화면이 없을 때의 증상
    'routes' => [
        'home' => ['name' => '홈', 'symptom' => '본인인증 창 등에서 홈으로 돌아가는 링크가 404 로 열립니다.'],
        'login' => ['name' => '로그인', 'symptom' => '가입 환영·휴면 안내 메일의 로그인 링크가 404 로 열립니다.'],
        'password' => ['name' => '비밀번호 재설정·변경', 'symptom' => '비밀번호 재설정 메일과 비밀번호 만료 안내의 링크가 404 로 열립니다.'],
        'profile' => ['name' => '내 정보', 'symptom' => '2단계 인증 안내 메일의 링크가 404 로 열립니다.'],
        'required_info' => ['name' => '추가 정보 입력', 'symptom' => '추가 정보 입력을 요구받은 회원이 갈 화면이 없어 404 로 열립니다.'],
        'identity_verify' => ['name' => '본인 확인', 'symptom' => '본인 확인 메일의 「확인」 링크가 404 로 열립니다.'],
        'board' => ['name' => '게시판', 'symptom' => '댓글·답글 알림과 검색 결과의 글 링크가 404 로 열립니다.'],
        'page' => ['name' => '페이지', 'symptom' => '약관·개인정보 처리방침과 검색 결과의 페이지 링크가 404 로 열립니다.'],
        'shop' => ['name' => '상품', 'symptom' => '검색 결과와 사이트맵의 상품 링크가 404 로 열립니다.'],
        'label' => ['name' => '라벨별 상품 목록', 'symptom' => '관리자에서 복사한 라벨 주소와 사이트맵의 라벨 주소가 404 로 열립니다.'],
        'exhibition' => ['name' => '기획전', 'symptom' => '기획전 링크와 사이트맵의 기획전 주소가 404 로 열립니다.'],
        'checkout' => ['name' => '주문서·주문 완료', 'symptom' => '결제를 마치거나 취소한 뒤 돌아오는 화면이 404 로 열립니다.'],
        'order' => ['name' => '주문 조회', 'symptom' => '주문·배송 알림의 주문 확인 링크가 404 로 열립니다.'],
        'claim' => ['name' => '취소·교환·반품', 'symptom' => '취소·교환·반품 알림의 확인 링크가 404 로 열립니다.'],
        'inquiry' => ['name' => '상품 문의', 'symptom' => '상품 문의 답변 알림의 링크가 404 로 열립니다.'],
        'mileage' => ['name' => '마일리지', 'symptom' => '마일리지 적립·소멸 알림의 링크가 404 로 열립니다.'],
        'coupon' => ['name' => '쿠폰', 'symptom' => '쿠폰 지급·만료 알림의 링크가 404 로 열립니다.'],
        'review' => ['name' => '내 리뷰', 'symptom' => '리뷰 작성 안내의 링크가 404 로 열립니다.'],
        'unsubscribe' => ['name' => '수신 거부', 'symptom' => '광고 메일의 수신 거부 링크가 마케팅 플러그인의 단독 화면으로 열립니다. 수신 거부는 되지만 사이트 디자인과 다릅니다.'],
        'unsubscribe_unserved' => ['name' => '수신 거부', 'symptom' => '광고 메일의 수신 거부 링크가 404 로 열릴 수 있습니다. 화면 주소를 바꾸었거나 「사용자 화면 URL」을 쓰는 사이트에서는 마케팅 플러그인의 단독 화면이 대신하지 않습니다. 다른 사이트의 화면을 쓴다면 그 사이트에 이 주소가 있는지 확인하세요.'],
    ],

    // 자동으로 판별할 수 없는 변경 — resources/template-compat/catalog.json 의 slug
    'catalog' => [
        'admin_link_props' => [
            'title' => '링크의 비활성·조건 유지 속성 (코어 :since)',
            'symptom' => '누를 수 없어야 할 링크가 눌리거나, 목록에서 링크로 옮기면 검색·필터 조건이 사라집니다.',
            'fix' => 'A 컴포넌트가 disabled 와 mergeQuery 를 받는지 확인하고, 없으면 기본 관리자 템플릿의 A 를 참고해 옮기세요.',
        ],
        'admin_badge_props' => [
            'title' => '배지의 색·아이콘 속성 (코어 :since)',
            'symptom' => '확장이 정한 배지 색과 아이콘이 나오지 않고 기본 모양으로 보입니다.',
            'fix' => 'Badge 컴포넌트가 customColor 와 icon 을 받는지 확인하세요.',
        ],
        'admin_button_lock' => [
            'title' => '단추 연속 누름 막기 (코어 :since)',
            'symptom' => '저장·실행 단추를 빠르게 두 번 누르면 요청이 두 번 나갑니다.',
            'fix' => 'Button 컴포넌트가 lockRepeatClick 을 받는지 확인하세요.',
        ],
        'admin_list_links' => [
            'title' => '목록·쪽 번호의 링크 주소 (코어 :since)',
            'symptom' => '목록 항목과 쪽 번호를 새 탭으로 열거나 주소를 복사할 수 없습니다.',
            'fix' => 'DataGrid·CardGrid·Pagination 이 pageHref 를, SortableMenuList 가 itemHref 를 받는지 확인하세요.',
        ],
        'admin_modal_props' => [
            'title' => '창의 아래 단추·크기 속성 (코어 :since)',
            'symptom' => '확장 화면의 창에서 아래쪽 단추가 사라지거나 창 폭이 맞지 않습니다.',
            'fix' => 'Modal 컴포넌트가 footer 와 size 를 받는지 확인하세요.',
        ],
        'admin_accessible_names' => [
            'title' => '입력 칸의 화면낭독기 이름 (코어 :since)',
            'symptom' => '화면낭독기가 입력 칸·토글·행 선택 칸의 이름을 읽지 못합니다.',
            'fix' => 'MultilingualInput·MultilingualTagInput·SearchableDropdown·TagInput·Toggle 의 ariaLabel 과 DataGrid 의 rowLabelField 를 확인하세요.',
        ],
        'admin_selected_count' => [
            'title' => '선택 목록의 개수 문구 (코어 :since)',
            'symptom' => '여러 개를 고르는 목록에 확장이 정한 개수 문구 대신 기본 문구가 나옵니다.',
            'fix' => 'SearchableDropdown 이 selectedCountLabel 을 받는지 확인하세요.',
        ],
        'role_guest_scope' => [
            'title' => '비회원 역할의 권한 범위 (코어 :since)',
            'symptom' => '역할 수정에서 비회원 역할 권한에 범위를 고르고 저장하면 저장되지 않습니다.',
            'fix' => '역할 수정 화면에서 비회원 역할이면 범위 선택을 숨기세요.',
        ],
        'schedule_extension_delete' => [
            'title' => '확장이 등록한 스케줄 삭제 (코어 :since)',
            'symptom' => '스케줄 목록에서 확장이 등록한 스케줄의 삭제 단추를 누르면 「삭제할 수 없다」 오류가 뜹니다.',
            'fix' => '스케줄 목록에서 확장이 등록한 항목에는 삭제 단추를 숨기세요.',
        ],
        'identity_policy_provider' => [
            'title' => '본인인증 정책의 수단 고르기 (코어 :since)',
            'symptom' => '정책 창에서 목적이 지원하지 않는 수단을 고르면 안내 없이 저장되지 않습니다.',
            'fix' => '정책 창에서 목적에 맞는 수단만 보이고, 수단 칸 아래에 오류 문구를 보이게 하세요.',
        ],
        'order_payment_methods' => [
            'title' => '고객이 고를 수 없는 결제수단 (코어 :since)',
            'symptom' => '적립금처럼 고객이 고를 수 없는 수단을 결제수단에 켜 두면, 주문서에서 그 수단으로 주문할 때 실패합니다.',
            'fix' => '주문서의 결제수단 목록에서 고객이 고를 수 있는 수단만 보이게 하세요.',
        ],
        'board_menu_members' => [
            'title' => '회원 전용 게시판 메뉴 (코어 :since)',
            'symptom' => '로그인한 회원에게도 회원 전용 게시판이 메뉴에 나오지 않습니다.',
            'fix' => '게시판 메뉴 데이터소스에 로그인 정보를 함께 보내세요(auth_mode="optional").',
        ],
        'engine_behavior_71' => [
            'title' => '화면 동작 규칙 변경 (코어 :since)',
            'symptom' => '화면을 옮길 때 남던 값이 비워지거나, 링크를 Ctrl 로 눌렀을 때의 동작 등이 달라질 수 있습니다.',
            'fix' => '업그레이드 안내의 「템플릿 엔진 동작 변경」 표를 직접 고친 화면과 대조하세요.',
        ],
        'public_settings_api' => [
            'title' => '공개 설정 API 가 돌려주는 값 (코어 :since)',
            'symptom' => '기본 템플릿이 읽지 않던 쇼핑몰 설정 값을 화면에서 읽고 있었다면 빈 값으로 나옵니다.',
            'fix' => '쇼핑몰 설정 API 에서 읽는 값이 지금도 오는지 확인하세요.',
        ],
        'member_fields_screen' => [
            'title' => '운영자가 추가한 회원 항목 (코어 :since)',
            'symptom' => '환경설정 › 회원에서 추가한 항목과 확장이 선언한 항목이 가입·정보 수정 화면에 나오지 않습니다. 기존 항목은 그대로 저장됩니다.',
            'fix' => '회원 항목을 서버가 준 목록대로 그리도록 가입·정보 수정 화면을 옮기고, 저장할 때 fields_version 을 함께 보내세요.',
        ],
        'required_fields_denied' => [
            'title' => '추가 정보 입력이 필요한 회원의 거부 안내 (코어 :since)',
            'symptom' => '필수 회원 항목이 빈 회원(소셜·회사 계정으로 처음 온 회원 포함)이 글쓰기 등을 하면 거부 안내만 뜨고 추가 정보 입력 화면으로 가지 않습니다.',
            'fix' => 'template.json 의 errorHandling 403 에 required_fields_pending 처리를 더하고, 추가 정보 입력 화면(/mypage/required-info)이 있는지 확인하세요.',
        ],
        'pending_required_fields' => [
            'title' => '로그인 뒤 추가 정보 입력으로 보내기 (코어 :since)',
            'symptom' => '필수 항목이 빈 회원이 로그인해도 추가 정보 입력 화면으로 가지 않습니다.',
            'fix' => '로그인 응답의 pending_required_fields 를 보고 추가 정보 입력 화면으로 이동하세요.',
        ],
        'error_layouts_default' => [
            'title' => '그 밖의 오류 화면 (코어 :since)',
            'symptom' => '너무 많은 요청(429) 같은 오류에서 사이트 디자인이 아닌 기본 오류 화면이 보입니다.',
            'fix' => 'template.json 의 error_config.layouts 에 default 오류 화면을 더하세요.',
        ],
        'img_thumb_lazy' => [
            'title' => '목록 이미지 썸네일·지연 로딩 (코어 :since)',
            'symptom' => '목록 이미지가 원본 크기로 한꺼번에 내려와 첫 화면이 느립니다.',
            'fix' => '기본 템플릿의 Img(thumbPreset · loading) 를 참고해 옮기세요.',
        ],
        'product_code_route' => [
            'title' => '상품 상세 주소의 상품 코드 (코어 :since)',
            'symptom' => '상품 상세 라우트가 :id 로 되어 있으면 최근 본 상품이 비어 보일 수 있습니다.',
            'fix' => '상품 상세 라우트의 매개변수를 :product_code 로 맞추세요.',
        ],
        'social_signup_modals' => [
            'title' => '소셜·회사 계정 가입 창 (코어 :since)',
            'symptom' => '소셜·회사 계정으로 처음 온 회원의 가입 창에 운영자가 추가한 항목이 나오지 않습니다.',
            'fix' => '기본 템플릿의 extensions/sirsoft-social_login · extensions/sirsoft-sso 조각을 참고해 옮기세요.',
        ],
        'editor_page_blocks' => [
            'title' => '레이아웃 편집기의 페이지 블록 설정 (코어 :since)',
            'symptom' => '레이아웃 편집기에서 소개 페이지 블록의 속성을 고칠 수 없습니다. 사이트 화면에는 영향이 없습니다.',
            'fix' => '기본 템플릿의 editor-spec 에서 페이지 블록 명세를 옮기세요.',
        ],
        'bundle_identifier' => [
            'title' => '번들 안의 템플릿 식별자 (코어 :since)',
            'symptom' => '템플릿을 복사하면서 소스의 식별자를 바꾸지 않으면 템플릿의 핸들러가 등록되지 않아, 로그인 뒤 이동이나 장바구니 같은 동작이 중간에 멈춥니다.',
            'fix' => 'src/index.ts 의 TEMPLATE_IDENTIFIER 와 vite 설정의 전역 이름을 이 템플릿의 식별자로 바꾸고 다시 빌드하세요.',
        ],
    ],

    // 문서 표시 이름 — 키는 파일 이름의 점을 밑줄로 바꾼 것
    'docs' => [
        'template-basics' => '템플릿 기초',
        'user-template-contract' => '사용자 템플릿 계약',
        'admin-template-contract' => '관리자 템플릿 계약',
        'layout-extensions' => '레이아웃 확장점',
        'components' => '컴포넌트 개발 규칙',
        'layout-json' => '레이아웃 작성',
        'data-binding-i18n' => '다국어',
        'actions-handlers' => '액션 핸들러',
        'editors' => '편집기 컴포넌트',
        'responsive-layout' => '반응형 레이아웃',
        '7_2_x-patches' => '7.2.x 패치 판 업그레이드 안내',
        '7_1_x-to-7_2_0' => '7.1.x → 7.2.0 업그레이드 안내',
        '7_0_x-to-7_1_0' => '7.0.x → 7.1.0 업그레이드 안내',
        'thumbnails' => '썸네일',
    ],

    'console' => [
        'header' => ':identifier (:type · v:version · 코어 하한 :base) — 코어 :core 기준',
        'base_unknown' => '알 수 없음',
        'clean' => '발견된 문제가 없습니다.',
        'clean_detail' => '켜진 확장 :extensions개가 붙을 자리·쓰는 컴포넌트·부르는 주소를 모두 이 템플릿에서 찾았습니다.',
        'base_unknown_notice' => '이 템플릿의 코어 하한을 알 수 없어(g7_version: ":constraint") 확인 필요 항목을 전부 보입니다.',
        'headers' => [
            'item' => '항목',
            'location' => '위치',
            'symptom' => '증상',
            'fix' => '고칠 곳',
        ],
        'docs_hint' => '자세한 문서: :doc',
        'none_active' => '켜진 템플릿이 없습니다.',
        'list_hint' => '설치된 템플릿 목록: php artisan template:list',
        'failed' => ':identifier 템플릿을 점검하지 못했습니다: :error',
        'update_hint' => '기본 템플릿을 복사해 만든 템플릿을 쓰면 php artisan template:check-compat 로 빠진 자리가 없는지 확인하세요.',
    ],
];
