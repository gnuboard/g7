# Changelog

이 언어팩의 모든 주요 변경사항을 기록합니다.
형식은 [Keep a Changelog](https://keepachangelog.com/ko/1.1.0/)를 따르며,
[Semantic Versioning](https://semver.org/lang/ko/)을 준수합니다.

## [1.2.3] - 2026-12-16

### Added

- 게시판 그룹 문구의 일본어 번역을 추가했습니다 — 관리자 「掲示板グループ」 목록·순서 변경·삭제 창과 추가/수정 화면(`admin/groups.json` 새 파일), 게시판 목록의 그룹 묶기·그룹 필터와 그룹 관리자 안내(`admin.board.index.group_*`), 게시판 수정의 「グループ」 칸과 그룹 관리자 역할 안내(`admin.form.*.board_group*`·`permissions.group_role_notice`), 환경설정 일괄 적용의 그룹 대상 선택(`admin.settings.bulk_apply.*group*`·`scope_skip_notice`), 응답·검증 문구(`messages.board_group.*`·`validation` 의 `board_group.*`)와 활동 로그, 편집기 데이터 소스 이름, 메뉴 「掲示板グループ管理」와 권한 시드.
- 게시판 그룹 추가/수정 화면 「所属掲示板」 카드 문구의 일본어 번역을 추가했습니다 — 카드 제목·게시판 찾기·「現在 {{group}}」 표시, 다른 그룹에서 옮겨 오는 안내와 그룹에서 빠지는 안내, 편입 규칙 안내(`admin/groups.json` 의 `form.cards.boards`·`placeholders.boards`·`boards_*`), 편입이 권한 상한에 걸렸을 때의 응답(`messages.board_group.boards_escalation_denied`)과 검증 문구(`validation.board_group.board_invalid`·`attributes.board_group.boards`). 화면 설명(`form.description`)·빈 목록 안내(`boards_empty`)를 새 카드에 맞게 고치고 쓰지 않게 된 `boards_title` 을 뺐습니다.
- 본문을 볼 수 없는 글의 스크랩이 거부될 때의 안내(`messages.scrap.content_locked`) 일본어 번역을 추가했습니다.
- 게시판별 글 추가 항목 문구의 일본어 번역을 추가했습니다 — 게시판 수정 「추가 항목」 탭의 표·추가와 수정 창·삭제 확인 창(`admin.form.post_fields.*`·`tabs.post_fields`), 관리자 글 목록의 항목 정렬과 글쓰기 구역 이름(`admin.posts.sort.field_asc`·`field_desc`·`form.post_fields_label`), 기본 정렬 열거형(`enums.board_order_by.field`), 검증·활동 로그의 정렬 기준 항목(`order_field_key`)과 개수 상한 안내(`validation.post_fields.*`).
- 비회원 작성자 항목 수정 창의 제목, 파일 항목의 옵션(허용 확장자·개수·크기)과 검증 문구(`validation.post_fields.max_files`·`not_file_field`)의 일본어 번역을 추가했습니다.
- 게시물 이동·복사 문구의 일본어 번역을 추가했습니다 — 글 목록의 이동·복사 창(`admin.posts.relocate.*`), 건너뛴 사유와 알림·응답 문구(`messages.posts_relocate.*`), 검증 문구, 활동 로그, 게시판 설정 「移動・コピー履歴の表示」.
- 이커머스 설정의 「문의 게시판 만들기」 문구의 일본어 번역을 추가했습니다.
- 관리자 목록 화면의 총 건수·쪽당 개수·회원 이름 메뉴 등 새 문구의 일본어 번역을 추가했습니다.
- 게시판 권한 세분화 문구의 일본어 번역을 추가했습니다 — 새 권한 「一覧表示」·「返信投稿の作成」·「HTML使用」의 이름·설명과 「投稿閲覧」로 바뀐 글 읽기 권한, 게시판 권한 탭의 목록 보기·글 읽기 안내, 목록·상세 거부 응답(`messages.permission.posts_list_denied`·`posts_read_denied`), 게시판 저장 검증 오류에 쓰는 권한 이름(`validation.permission_names.posts.*` 의 「一覧表示」·「投稿閲覧」·「返信投稿の作成」·「HTML使用」), HTML 사용 권한 검증 문구와 관리자 글쓰기의 글자 모드 안내, 댓글 알림의 내용·제목 가림 문구.
- 게시판 글 데이터 복사 문구의 일본어 번역을 추가했습니다 — 복사 확인 창의 「設定のみ」·「設定と投稿データ」 선택과 규모 요약·sync 안내·권한 부족 잠금 이유·복사하지 않는 항목 안내, 게시판 목록의 진행 배지와 실패 띠·실패 사유, sync 큐 사이트의 복사 저장 실패 응답(`messages.boards.copy_failed`·`copy_failed_reasons.*`), 복사 중인 게시판 수정 거부 응답(`messages.boards.copy_in_progress`), 게시판 추가 화면의 복사 방식 띠와 글 데이터까지 복사할 때의 「追加項目」 탭 안내(`admin.form.post_fields.copy_notice_with_posts`)·「権限」 탭 안내(`admin.form.permissions.copy_mode_permissions_notice`)·비밀글 제외 안내(`admin.modals.copy.secret_skipped`), 복사 권한 거부 응답과 활동 로그(설정만 복사는 새 키 `activity_log.description.board_copy_settings`, 이전 판 복사 기록의 `board_copy` 문구는 그대로).
- 게시판마다 만들어지는 권한 이름의 일본어 번역(`seed/board_permissions.json`)과 복사 실패·분류 안내, 복사 중인 게시판의 그룹 변경이 막힐 때의 안내(`messages.board_group.board_copy_in_progress`)의 일본어 번역을 추가했습니다.
- 회원 조회 권한이 없는 그룹 관리자가 접근 명단을 고칠 때의 안내 일본어 번역을 추가했습니다.

### Changed

- 게시판 그룹 접근 제한 안내(`admin.groups` 의 `access_and_notice`)를 「一覧表示」·「投稿閲覧」 두 권한에 맞게 고쳤습니다.
- RSS 설정 안내(`admin.form` 의 RSS 안내·`admin.settings` 의 `use_rss`)를 비회원의 「一覧表示」 권한 기준으로 고쳤습니다.
- 기본 정렬의 검증 안내(`validation.order_by.in`)를 고를 수 있는 값을 나열하지 않는 문장으로 바꿨습니다(글 추가 항목이 더해져 게시판마다 다릅니다).
- 「캐시 초기화」 설명을 실제 동작에 맞게 고쳤습니다.

## [1.2.2] - 2026-12-11

### Added

- 게시판 수정 「양식」 탭의 목록 조회 실패 안내와 다시 불러오기 단추(`post_templates.load_failed`·`reload`) 문구의 일본어 번역을 추가했습니다.
- 최근글 조회의 새 요청 칸 이름(`validation.fallback_attributes.boards`·`group`)의 일본어 번역을 추가했습니다.
- 레이아웃 편집기 「최신글」 블록의 문구 9키(`editor.palette.group`·`editor.palette.latest_posts.label`·`editor.data_source.latest_posts`·`editor.props.latest_posts.posts`·`groups`·`latest_posts.empty`·`badge_new`·`secret`·`comments`)의 일본어 번역을 추가했습니다.
- 게시판 설정 소항목 문구의 일본어 번역을 추가했습니다 — 게시판 설정의 하단 내용·서명 표시·IP 표시(가릴 자리 수·보여 줄 자리)·통합검색 포함·아래 목록·답변 순서·댓글 수 잠금 두 칸(`form.fields.*`·`form.descriptions.*`), 「양식」 탭과 추가·수정·삭제 창(`form.post_templates.*`), 게시판 기본 설정·일괄 적용의 같은 항목과 확인 창 배지(`settings.fields.*`·`settings.bulk_apply.field_labels.*`), 열거형 두 개(`enums.reply_order`·`post_template_content_mode`), 검증 라벨(`validation.board_option_attributes.*`·`post_template*`), 댓글 수 잠금·양식 CRUD 응답 문구(`messages.posts.comment_lock_*`·`messages.post_templates.*`), 활동 이력 필드 이름 9개(`activity_log.fields.*` — 댓글 수 잠금 두 칸·답변 순서·아래 목록·서명·IP 표시·가릴 자리 수·통합검색 포함·양식 선택 허용).
- 게시판 설정 › 게시글 탭의 「이 게시판 썸네일 비우기」 버튼·확인 창 문구(`thumbnail_purge.*`)의 일본어 번역을 추가했습니다.
- 관리자 대시보드 「커뮤니티」 탭 이름(`dashboard.tab_label`, 「コミュニティ」)의 일본어 번역을 추가했습니다.
- 프로필을 비공개로 한 회원의 작성 글 모아보기가 막힐 때의 안내(`messages.users.profile_private`) 일본어 번역을 추가했습니다.
- 게시판 글 링크·첨부 다운로드 수·첨부 설명 문구의 일본어 번역을 추가했습니다 — 게시판 설정(`fields.use_link`·`link_count`·`show_download_count`·`use_file_description`), 게시판 기본 설정·일괄 적용·중복 방지 시간(`link_download_dedupe_minutes`), 권한 「링크 입력」(`posts.write-link`), 관리자 글쓰기·글 상세(`form.links`·`detail.links` 등), 검증·활동 로그·링크 클릭 응답 문구.
- 새글 모음·게시판 RSS 문구의 일본어 번역을 추가했습니다 — 관리자 「새글 모음」 화면(`admin.new.*`, 목록·필터·선택 삭제 확인 창), 게시판 설정 글 탭의 RSS 사용·본문 포함·항목 수·피드 주소와 새글 모음 비밀글 표시(`form.fields.use_rss`·`rss_include_content`·`rss_item_count`·`rss_url`·`new_secret_visibility`), 게시판 기본 설정·일괄 적용의 같은 항목과 보존 기간·RSS 캐시 수명·통합 항목 상한(`settings.*`), 비밀글 표시 열거형(`enums.new_secret_visibility`), 권한 두 개(`새글 모음 조회`·`새글 모음 삭제`), 관리자 메뉴 「새글 모음」, 집계 정리 스케줄, 검증·활동 로그·삭제 응답 문구.
- RSS 피드 본문 길이 상한 문구의 일본어 번역을 추가했습니다 — 게시판 설정 글 탭의 「본문 길이」 라벨·안내(`form.fields.rss_content_length`), 게시판 기본 설정·일괄 적용의 같은 항목(`settings.fields.rss_content_length`·`bulk_apply.field_labels`), 검증 칸 이름과 활동 로그 필드명.
- 피드 주소 복사 실패 안내(`form.fields.rss_url.copy_failed`)의 일본어 번역을 추가하고, 복사 단추가 생긴 데 맞춰 같은 칸의 안내 문구(`form.fields.rss_url.hint`)를 고쳤습니다.
- 관리자 목록의 작성자(회원) 이름 메뉴와 회원 필터 문구의 일본어 번역을 추가했습니다 — 「회원정보 보기」·「이 회원으로 검색」(`admin.posts.cell.*`·`admin.new.cell.*`·`admin.reports.cell.view_member`), 게시글 목록의 회원 필터 배너와 해제 단추(`admin.posts.filters.member_filter_notice`·`member_filter_clear`).
- 양식 창의 「형태」 안내(`admin.form.post_templates.hints.content_mode`)를 고쳤습니다 — 내용 입력이 편집기로 바뀌어 고른 형태로 편집기가 다시 선다는 문장을 덧붙였습니다.

빌드 스크립트의 번역 API 를 쓸 수 없어 이번 문구는 세션이 같은 팩의 기존 표현에 맞춰 직접 번역했습니다.

## [1.2.1] - 2026-11-27

### Added

- 게시판 1.3.1 의 본인인증 확장 지점 데이터 소스 이름(「本人認証の拡張ポイント」) 일본어 번역을 추가했습니다.

### Removed

- 게시판 1.3.1 에서 지운 신고 알림 채널 검증 문구의 번역을 뺐습니다.

## [1.2.0] - 2026-11-20

### Added

- 관리자 > 스케줄 관리에 보이는 게시판 정기 작업 2개의 이름·설명 일본어 번역을 추가했습니다.
- 환경설정 「스케줄」 탭(스케줄 목록·활성/비활성 전환·읽기 전용 안내·스케줄 관리 이동) 일본어 번역을 추가했습니다.
- 쇼핑몰 환경설정 「문의 게시판」 칸에서 게시판 목록을 볼 수 없을 때 나오는 안내의 일본어 번역을 추가했습니다.
- 환경설정 > 업로드 「기존 이미지 썸네일 만들기」 창에 보이는 게시판 첨부 원본 이름의 일본어 번역을 추가했습니다.
- 게시판 이미지 썸네일 실측 샘플 시더의 콘솔 출력(표 제목, 머리글, 구분, 정리 건수 이름)의 일본어 번역을 추가했습니다 (`messages.seeders.thumbnail_measure.*`).
- 「비회원 작성자 항목」 표의 항목 추가 창, 운영자 항목 지우기, 환경설정 「비회원 작성자 항목 기본값」 카드의 일본어 번역을 추가했습니다(`admin.form.guest_author_fields.add.*`, `types.*`, `delete*`, `admin.settings.guest_author_fields.*`).
- 게시판 「작성자 표시 이름」 설정과 「비회원 작성자 항목」 표의 일본어 번역을 추가했습니다 — 게시판 폼 문구(`admin.form.display_name.*`, `admin.form.guest_author_fields.*`), 표시 이름 영역 이름과 항목 집합 이름(`admin.display_name.areas.*`, `admin.guest_author_fields.set_label`), 검증 문구와 항목 이름 12건(비회원 작성자 항목 표의 행, 게시글과 댓글 사용 여부, 필수 여부 칸 이름 포함), 회원 항목으로 선언하는 게시판 알림 4종과 비회원 이메일 항목의 이름과 안내(`fields.*`), 「실명: …」 표기(`common.real_name_label`)

### Changed

- 코어 최소 요구 버전을 7.2.0 으로 상향
- 환경설정 > 업로드 「기존 이미지 썸네일 만들기」 창의 게시판 원본 이름 번역을 본문 이미지를 포함한 이름으로 바꿨습니다(원본 모듈과 같은 수정).

### Removed

- 회원 폼의 「게시판 알림 설정」 구획이 회원 항목으로 옮겨져 쓰이지 않게 된 문구 5건(`admin.users.form.sections.notification_settings`, `admin.users.form.notifications.*`)을 정리했습니다

### Fixed

- 개수·글자 수를 넣는 게시판 화면 문구 19개의 자리 표시를 화면 번역 표기로 고쳤습니다(원본 모듈과 같은 수정).

## [1.1.3] - 2026-11-10

### Added

- 게시판 1.2.3 의 브라우저 실측 데이터 시더 안내(`seeders.issue162_measure.*` — 실행 조건 안내·생성·정리 완료 건수)의 일본어 번역을 추가했습니다.
- 게시판 1.2.3 의 예약 첨부 구분 거절 안내(`validation.attachment.collection_reserved` 「この添付区分ではアップロードできません。」)의 일본어 번역을 추가했습니다.
- 게시판 1.2.3 의 최근 검색어 범위 이름(`messages.search_history.scope_posts` 「投稿検索」)의 일본어 번역을 추가했습니다. 없으면 일본어 관리자 화면의 「최근 검색어」 카드에 범위 이름이 키 그대로 보입니다.
- 회원 상세 「게시글 검색어」 탭 문구(`admin.users.search_history.*` 「投稿検索語」 등)의 일본어 번역을 추가했습니다.
- 게시판 1.2.3 의 본문 미디어 문구(업로드 성공·실패 `messages.content_media.*`, 요청 항목명·임시 키 누락 `validation.content_media.*`·`validation.attributes.content_media.*`, 게시판 설정 일괄 적용 항목 이름 `content_media_policy`)의 일본어 번역을 추가했습니다. 없으면 일본어 화면에서 이 문구가 키 그대로 보입니다.
- 게시판 1.2.3 의 본문 미디어 정책 하위 칸 이름(`validation.attributes.content_media_policy.*` — 「本文メディアポリシー」「文書あたりの本文メディア最大数」「:kind 許可拡張子」 등)의 일본어 번역을 추가했습니다. 없으면 게시판 생성·수정·일괄 적용의 검증 문구에 필드 키가 그대로 보입니다.
- 게시판 1.2.3 의 편집기 업로드 조건 조회 문구(`messages.content_media.target_success` 「本文メディアのアップロード条件を取得しました。」)와 레이아웃 편집기 데이터 소스 이름(`editor.data_source.content_media_target` 「本文メディアアップロード契約」)의 일본어 번역을 추가했습니다.

## [1.1.2] - 2026-11-01

### Added

- 게시판 1.2.2 의 샘플 데이터 생성에서 PHP gd 확장이 없을 때의 안내(`seeders.post_sample.images_skipped_no_gd` 「PHP gd 拡張がないため、…」)의 일본어 번역을 추가했습니다.

## [1.1.1] - 2026-10-21

### Added

- 게시판 설정 「비밀 답변 열람 범위」(「非公開返信の閲覧範囲」)의 일본어 번역을 추가했습니다 — 게시판 수정 화면의 칸 이름·안내·값 3개(「パスルール（既定）」「下位のみ」「返信ごとに個別」)와 값별 설명(`admin/form.fields.secret_reply_visibility.*`), 환경설정 기본값·일괄 적용 항목 이름(`admin/settings.fields.secret_reply_visibility`·`fields.descriptions.*`·`options.secret_reply_visibility*`·`bulk_apply.field_labels.*`), 값 이름(`enums.secret_reply_visibility.*`), 검증·변경 기록의 항목 이름(`validation.attributes.*`·`activity_log.fields.*`)입니다.
- 답변 화면에서 원글 비밀번호로 답변을 열 때의 안내(`messages.posts.thread_password_verified` 「元の投稿のパスワードが確認されました。」·`thread_password_not_applicable` 「元の投稿のパスワードで開ける返信ではありません。」)의 일본어 번역을 추가했습니다.
- 관리자 게시판 목록 「순서 변경」 모달(「並び順を変更」)의 일본어 번역을 추가했습니다 — 단추·제목·안내·끌기 손잡이·위/아래 이동 단추 이름·「無効」 배지·저장/취소(`admin/board.index.reorder.*`), 순서 저장 메시지(`messages.boards.reorder_success` 「掲示板の並び順を保存しました。」·`reorder_failed`), 목록이 바뀌었을 때의 검증 문구(`validation.boards.reorder_stale`)·항목 이름(`validation.attributes.board_ids`), 활동 로그(`activity_log.action.reorder` 「並び順変更」·`activity_log.description.board_reorder`)입니다.
- 게시판 1.2.1 의 목록을 불러오지 못했을 때 보이는 안내(`common.list_load_failed` — 「一覧を読み込めませんでした。…」)와, 관리자 대시보드 처리 대기 신고 카드의 제목·작성자 없음 표시(`admin/dashboard.community.untitled`·`anonymous` — 「（タイトルなし）」「匿名」)의 일본어 번역을 추가했습니다.
- 게시판 1.2.1 에서 번역 문구로 바뀐 첨부 정리·통계 집계 명령과 설치·샘플 시드 콘솔 출력의 일본어 번역을 추가했습니다. 없으면 일본어 사이트에서 이 출력이 키 그대로 보입니다.

### Changed

- 관리자 신고 목록 날짜 칸의 보조 표시가 처음 신고 시각으로 바뀐 데 맞춰, 「最近」 표시(`admin/reports.columns.last_reported_at_label`)를 「初回」(`columns.first_reported_at_label`)로 바꿨습니다.

## [1.1.0] - 2026-10-10

### Added

#### 게시판 설정·검증
- 게시판 환경설정의 탭 전환 확인 창 문구(`admin/settings.unsaved_tab_modal.*` — 제목, 본문, 「이 탭에 머무르기」, 「저장하지 않고 이동」)의 일본어 번역을 추가했습니다.
- 게시판 유형 추가·수정 검증 문구의 칸 이름 「掲示板タイプ名」(`validation.attributes.board_type.name`)의 일본어 번역을 추가했습니다.
- 게시판 생성·복사 화면에서 기본 권한 밖 계정에게 보이는 안내(`admin/form.permissions.members_assign_denied` — 「基本権限設定に含まれていないアカウントは、新しい掲示板の管理者に本人のみ指定できます。…」)의 일본어 번역을 추가했습니다.
- 반응 유형 아이콘을 지울 때의 확인 창 문구(`admin/settings.reaction_types.icon_remove_confirm_title`·`icon_remove_confirm_message` — 「アイコンの削除」「…元に戻せません。…」)의 일본어 번역을 추가했습니다.
- 관리자·스텝 일괄 지정의 건너뜀 사유 「このロールを付与できない掲示板（権限不足）」(`admin/settings.bulk_members.reason_not_grantable`)와 게시판 수정 권한이 없을 때의 잠금 안내(`bulk_members.no_permission`)의 일본어 번역을 추가했습니다.
- 관리자·스텝 일괄 지정의 건너뜀 사유 「掲示板のロール情報がない（データ破損）」(`admin/settings.bulk_members.reason_role_missing`)와 게시판 목록을 불러오지 못했을 때의 잠금 안내(`bulk_members.load_failed`)의 일본어 번역을 추가했습니다.
- 관리자·스텝 일괄 지정 결과 줄과 완료 안내에 바꿀 것이 없던 게시판 수 「変化なし{{unchanged}}件」을 더했습니다(`admin/settings.bulk_members.result_summary`, `messages.boards.bulk_members_success` 「…(除外 :skipped件、変化なし :unchanged件)」).
- 게시판 요청 검증 문구의 공용 항목 이름(`validation.fallback_attributes.*` — 「並び順」「掲示板」「検索キーワード」 등 46건)과 게시판 환경설정 저장 검증의 항목 이름(`validation.attributes.settings` — SEO·알림 채널·신고 정책·표시 설정 등 32건)의 일본어 번역을 추가했습니다. 없으면 일본어 로케일의 검증 문구에 `sort`·`board id` 같은 필드 키가 그대로 보입니다.
- 댓글 상태 조작 거절 문구(`validation.comment.status.in` 「無効なコメントステータスです。」)와 게시판 요청 공용 대체 검증 문구(`validation.fallback.*` — 「選択された :attribute の値は正しくありません。」 등 10건)의 일본어 번역을 추가했습니다.
- 게시판 생성·수정 검증 문구의 칸 이름 「掲示板名」·「掲示板の説明」(`validation.attributes.board.name`·`description`)의 일본어 번역을 추가했습니다.
- 게시판 사용자 권한 「공지 등록」(`posts.write-notice`)의 일본어 번역을 추가했습니다 — 권한 설정 화면의 권한 이름·설명(「お知らせ登録」), 게시판 기본 권한 표와 저장 검증의 항목 이름, 권한 없이 공지로 지정할 때의 거부 메시지(`permission.notice_denied`)입니다.
- 게시판 환경설정 「관리자·스텝 일괄 지정」(「管理者・スタッフ一括指定」) 카드·확인 창·결과 문구(`admin/settings.bulk_members.*`, 탭 라벨 `board_settings_tabs.bulk_members`)와 처리 결과 안내(`messages.boards.bulk_members_*`), 요청 검증 항목명(`validation.attributes.bulk_members.*`)의 일본어 번역을 추가했습니다.
- 반응 유형 추가 창의 코드 형식 안내(`admin/settings.reaction_types.validation.code_format` 「英小文字で始め、英小文字・数字・アンダースコア(_)のみで2〜50文字で入力してください」)의 일본어 번역을 추가했고, 아이콘 업로드 실패 안내(`admin/settings.reaction_types.messages.icon_upload_failed`)는 원문처럼 올릴 수 있는 형식과 용량(1MB 이하 PNG, JPG, GIF, WEBP)을 함께 알리도록 다시 번역했습니다.
- 게시판 폼의 댓글 반응 스위치 이름과 설명(`admin/form.fields.use_comment_reaction`, `descriptions.use_comment_reaction`)을 같은 화면의 「リアクション使用」과 같은 용어인 「コメントリアクション使用」「リアクション使用」으로 번역했습니다.
- 환경설정 반응 유형 표에서 이미 쓰인 유형의 삭제 버튼에 붙는 안내(`admin/settings.reaction_types.delete_blocked_suffix` 「2件の反応があるため…」)의 일본어 번역을 추가했습니다.

#### 게시글·댓글 관리
- 원글이 삭제된 상태에서 댓글만 복구하려 할 때의 거절 안내(`messages.comment.restore_parent_deleted`「元の投稿が削除されているため、コメントだけを復元できません。…」)의 일본어 번역을 추가했습니다.
- 삭제된 게시글·댓글을 블라인드하려 할 때의 거절 안내(`messages.posts.blind_deleted_not_allowed`·`messages.comment.blind_deleted_not_allowed` — 「削除された投稿はブラインドできません。先に復元してからブラインドしてください。」)와 관리자 일괄 처리의 건너뜀 사유 「この掲示板に見つからない投稿」(`messages.posts_bulk.skip_reasons.not_found`)의 일본어 번역을 추가했습니다.
- 관리자 게시글 상세에서 비밀글 조회 권한이 없는 관리자에게 비밀 댓글 자리에 뜨는 안내(`admin/posts.detail.secret_comment_notice` — 「非公開コメントです」)의 일본어 번역을 추가했습니다. 없으면 일본어 로케일에서 이 안내만 한국어로 보입니다.
- 관리자 게시글·답변 카드의 첨부파일 내려받기 실패 안내(`admin/posts.detail.download_failed`)의 일본어 번역을 추가했습니다.
- 관리자 게시글 목록의 일괄 처리(삭제·블라인드·복구) 문구 16건을 추가했습니다.
  - 선택 건수 표시, 세 가지 확인 모달, 블라인드 사유 입력 라벨, 답글이 함께 지워진다는 안내
  - 제목·내용을 갈라 찾는 검색 대상 라벨과 그에 딸린 입력 검증 문구
- 관리자 게시글 일괄 처리에서 건너뛴 글을 사유와 함께 보여 주는 「スキップされた投稿」 창의 제목·안내(`admin/posts.bulk.skipped.*`)와, 글마다 붙는 건너뛴 사유 6종(`messages.posts_bulk.skip_reasons.*` — 「既に削除された投稿」·「返信が付いた投稿（返信削除ポリシーにより削除不可）」 등)의 일본어 번역을 추가했습니다.

#### 개인정보 보유기간
- 레이아웃 편집기에 쓰이는 개인정보 보유기간 대상·직권 실행 창 이름(`privacy_retention.targets.editor_label`·`manual_run.editor_label`)의 일본어 번역을 추가했습니다.
- 게시판 환경설정 「개인정보 보유기간」 카드(작성 IP·비회원 글)의 「지금 실행」 버튼과 직권 실행 창 문구의 일본어 번역을 추가했습니다.
  - 직권 실행 확인 창·진행 상태 줄 문구(`admin/settings.privacy_retention.manual_run.*`)와 편집기 데이터 소스 이름
  - 두 축을 한 줄씩 정리하면서 줄 이름·대상 건수·공용 「対象を表示」(`privacy_retention.targets.row_ip`·`row_guest`·`count`·`view`)를 더하고, 쓰지 않게 된 축별 건수·보기 문구는 뺐습니다.
- 게시판 환경설정 「개인정보 보유기간」 카드의 대상 건수(작성 IP·비회원 글)와 「대상 보기」 명단 창 문구(`admin/settings.privacy_retention.targets.*`), 명단 열 이름과 글·댓글 구분(`messages.privacy_retention.target_columns.*`·`target_kinds.*`), 레이아웃 편집기의 데이터 소스 이름(`editor.data_source.privacyTargets`)의 일본어 번역을 추가했습니다.
- 게시판 환경설정 「개인정보 보유기간」 탭 문구의 일본어 번역을 추가했습니다 — 탭 이름(`tabs.privacy_retention`), 기능 켜기, 작성 IP·비회원 작성자 정보 보유기간, 비회원 글 처리 방식(익명화·삭제)과 삭제 경고, 대상 건수 뱃지, 탈퇴 회원 글 안내, 저장 검증의 항목 이름입니다.

#### 스크랩·반응
- 게시글 스크랩(북마크) 기능의 일본어 번역을 추가했습니다. 스크랩 활동 로그 문구, 스크랩 처리 안내 메시지, 게시판 설정 화면의 스크랩 사용 토글 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 관리자 스크랩 관리 화면의 일본어 번역 46건을 추가했습니다.
  - 목록 제목·검색 대상(제목·내용·게시판·회원·작성자)·게시판과 기간 필터·스크랩 해제 확인 모달
  - 원글이 지워졌거나 게시판에서 스크랩을 끈 행에 붙는 배지 문구
  - 좌측 메뉴 「스크랩 관리」와 권한 3종(`sirsoft-board.scraps`·`.view`·`.manage`)도 함께 번역했습니다.
- 회원 상세의 스크랩 탭 문구 7건을 추가했습니다 — 탭 이름, 스크랩 수와 단위, 마지막 스크랩 시각, 스크랩이 없을 때의 안내, 목록으로 이동하는 링크입니다.
- 게시글·댓글 반응 관리 권한 3종(`sirsoft-board.reactions`·`.view`·`.manage`)과 좌측 메뉴 「반응 관리」의 일본어 번역을 시드에 추가했습니다 — 모듈 설치·갱신 시 함께 만들어지는 고정 권한과 메뉴인데 시드에 빠져 있어 일본어 로케일의 역할 수정 화면과 관리자 메뉴에 한국어로 남아 있었습니다.

#### 알림·권한·연동
- 알림 템플릿 편집 창 「사용 가능한 변수」 설명(`messages.notification_variables.*`)의 일본어 번역을 추가했습니다.
- 상품 문의 연동 실패 문구(문의·답변 수정·삭제 실패, 답변 없음, 게시판 설정 변경으로 글을 찾을 수 없음)와 활동 이력의 비밀글 표기 일본어 번역을 추가했습니다.
- 게시판 대시보드 권한 2건(`sirsoft-board.dashboard`·`sirsoft-board.dashboard.view`)의 일본어 번역을 추가했습니다 — 모듈 설치 시 함께 만들어지는 고정 권한인데 시드에 빠져 있어 일본어 로케일의 역할 수정 화면에서 한국어로 남아 있었습니다.
- 알림 수신자 규칙 「관련 사용자」의 관계 이름 네 가지(`messages.notification_relations.*`, 「投稿者」·「元コメントの投稿者」·「元投稿の投稿者」·「掲示板管理者」)를 일본어로 번역했습니다.
- 게시판 권한 잠금 안내(게시판 생성 권한 없는 읽기 전용 폼, 일괄 적용·게시판 유형 관리·SEO 캐시 초기화·반응 유형 관리·문의 게시판 메뉴 추가·첨부 업로드 권한 없음)의 일본어 번역을 추가했습니다.
- 환경설정 「본인인증 정책」 탭의 권한 안내 문구(`admin/settings.identity.no_read_permission`·`read_only_notice`)의 일본어 번역을 추가했습니다.
- 게시판 환경설정 「본인인증 정책」 탭에서 게시판 밖 대상을 거절할 때의 안내(`validation.identity_policy.target_not_owned` — 「掲示板の本人認証ポリシーは掲示板の地点のみを対象にできます。…」)와 고칠 칸이 없을 때의 안내(`validation.identity_policy.nothing_to_update` — 「変更する項目がありません。」)의 일본어 번역을 추가했습니다.

#### 샘플 데이터
- 샘플 데이터(`--sample`)로 만드는 게시판 9개의 이름과 설명(`seed/sample_boards.json` — 「お知らせ」「自由掲示板」「お問い合わせ」「商品お問い合わせ」 등)의 일본어 번역을 추가했습니다. 일본어 언어팩이 켜진 사이트에서 샘플 데이터를 넣으면 게시판 이름이 일본어로 만들어집니다.

### Removed

- 어디서도 쓰지 않던 「IP 주소는 필수입니다」 검증 문구(`validation.comment.ip_address.required`, 백엔드·프론트 각 1건)를 원본 모듈과 함께 지웠습니다 — 게시글 작성 IP 가 개인정보 보유기간 처리로 비워질 수 있게 되면서 뜻도 틀리게 되었습니다.
- ko 원본에서 지운 관리자 설정 문구의 **일본어 번역이 남아 있던 것**(반응 유형 2건)을 정리했습니다. 화면에는 쓰이지 않던 문구입니다.
- 연속 작성·신고 간격 안내에서 「1時間 30分」처럼 두 단위를 한 문구로 두던 키(`validation.cooldown_duration.minutes_seconds`, `hours_minutes`)를 원본 모듈과 함께 지웠습니다 — 이제 단위 문구(`hours`, `minutes`, `seconds`)를 하나씩 읽어 공백으로 잇습니다. 화면 표기(「1 時間 30 分」)는 같습니다.

### Fixed

- 관리자 게시글 상세에서 댓글 아래 대댓글을 펼치는 버튼(`admin/posts.detail.show_replies`·`hide_replies`)이 「返信 N件を表示」로 적혀 글의 답변글을 여는 것처럼 읽히던 것을 원본 모듈과 함께 「返信コメント N件を表示」·「返信コメントを非表示」로 바로잡았습니다.
- 문자 메시지 플러그인을 쓰는 일본어 사이트에서 댓글·답글·신고 처리 등 게시판 알림의 문자·알림톡 제목과 본문이 일본어 없이 남던 문제를 수정했습니다.

## [1.0.4] - 2026-09-06

### Added

- 게시판 환경설정 > 일괄 적용 확인 창의 「금지어」 항목 이름 일본어 번역을 추가했습니다 (`admin/settings.bulk_apply.field_labels.blocked_keywords`).
- 열람 권한이 없는 비밀글에 댓글·답글을 작성하려 할 때 표시되는 안내 문구의 일본어 번역을 추가했습니다 (`messages.comment.post_secret`, `validation.comment.post_id.secret`, `validation.post.parent_id.secret`).

## [1.0.3] - 2026-08-19

### Added

- 답글 삭제 정책(reply_delete_policy) 설정 라벨·옵션·차단 안내 문구의 일본어 번역을 추가했습니다.
- 게시판 유형 삭제 등 관리 작업이 서버 오류로 실패했을 때 표시되는 안내 문구의 일본어 번역을 추가했습니다.
- 비공개(비밀) 게시글 목록 마스킹 시 표시되는 제목 플레이스홀더(`secret_post_title`)의 일본어 번역을 추가했습니다.
- 첨부 영구 정리 설정의 라벨·도움말과 검증 항목명 일본어 번역을 추가했습니다 (`admin/settings.attachment_purge_*`, `validation.attributes.attachment_settings.*`) — 게시판 환경설정 > 기본 설정의 새 항목과 저장 시 오류 안내가 일본어 로케일에서 표시됩니다.

### Changed

- 신고 반려 누적 제한 안내 문구의 일본어 번역을 실제 동작(설정 건수 도달 시 차단)에 맞게 정정했습니다.

## [1.0.2] - 2026-08-10

### Added

- 첨부파일 개수 상한 초과 안내 문구 일본어 번역 추가.
- 게시판 대시보드 조회 안내 문구 일본어 번역 추가.
- 관리자 게시글 작성·수정 화면의 첨부 안내 문구 일본어 번역 추가 — 게시판에 설정된 첨부 개수·용량이 일본어 로케일에서도 그대로 표시됩니다.
- 게시판 환경설정 일괄 적용 화면의 "선택한 게시판" 안내 문구 일본어 번역 추가.
- 게시판 환경설정의 조회·저장·일괄적용·캐시 초기화 안내 문구 일본어 번역 추가 (`messages.settings.*`) — 저장에 실패했을 때의 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- 댓글 비밀번호 확인, 댓글 목록 조회, 게시판 목록·폼 조회 실패, 비밀글 사용 불가 안내 문구의 일본어 번역 추가 — 지금까지 일본어 로케일에서 안내 문구 대신 내부 식별자가 그대로 보이던 화면들이 정상 표시됩니다.
- 게시판 설정 일괄 적용 화면의 입력 항목명과 검증 안내 문구, 신고 상태 변경 불가 안내, 권한 모드 선택 안내의 일본어 번역 추가.

### Removed

- 화면에서 쓰이지 않던 첨부 안내(고정 5개·10MB)와 답변글 깊이 안내(1~5) 번역을 제거했습니다. 실제 상한과 다른 값이라 남겨 둘 이유가 없습니다.

### Fixed

- 게시판 유형 "기본형"의 일본어 표기가 화면마다 달랐던 문제를 수정했습니다. 게시판 유형 목록과 목록 필터에서 서로 다른 한자로 표시되던 것을 하나로 통일했습니다.

## [1.0.1] - 2026-07-08

### Added

- 관리자 게시글 목록의 "사용자 화면 보기" 링크 라벨(`view_user_page`) 일본어 번역 추가 — 관리자에서 해당 게시글의 사용자 화면으로 이동하는 링크가 일본어 로케일에서 자연스럽게 표시됩니다.

## [1.0.0] - 2026-07-01

### Added

- 게시판 첨부파일 다운로드 활동이력의 신규 다국어 키(다운로드 액션 라벨·설명)에 대응하는 일본어 번역 추가
- 게시판 모듈 1.0.0-beta.6 의 신규 다국어 키(상대 시간 표현, 관리자 대시보드 게시판 영역 라벨)에 대응하는 일본어 번역 추가
- 레이아웃 편집기 데이터 소스 라벨 일본어 번역 추가 (`editor.data_source.*`) — 편집기에서 게시판 데이터 소스의 표시 명칭이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 검색엔진 설정의 게시글 SEO 자동값 연결 칩 라벨 일본어 번역 추가 (`seo.auto_value.*`) — 게시글 제목·대표 이미지 등 확장이 제공하는 SEO 데이터의 출처 이름이 일본어 로케일에서 자연스럽게 표시됩니다.
- 게시판 복사 안내 창의 신규 안내 문구(복사 대상·제외 항목·새 슬러그 확인)와 "관리자 메뉴에 표시" 필드 라벨의 일본어 번역 추가 — 게시판 복사·검증 화면이 일본어 로케일에서 자연스럽게 표시됩니다.
- 게시판 분류 검증 메시지(분류 최대 개수 초과·빈 분류명)의 일본어 번역 추가 — 분류 추가 제한 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- 게시판 권한 설정의 "비밀글 조회"(`posts.read-secret`) 권한 이름 일본어 번역 추가 — 권한 안내 메시지에서 권한 이름이 일본어 로케일로 자연스럽게 표시됩니다.
- 게시판 설정 일괄 적용 중단(전체 롤백) 안내 문구와 활동 이력 라벨의 일본어 번역 추가 — 일괄 적용 실패 시 롤백 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- 첨부 허용 확장자 검증 메시지(최소 1개 필수)의 일본어 번역 추가와 허용 확장자 안내 문구의 일본어 번역 갱신 — 빈 값 저장 차단 정책 변경에 맞춰 일본어 로케일에서 자연스럽게 표시됩니다.

### Changed

- 게시판 금지어(blocked_keywords) 관련 라벨·안내 문구의 일본어 번역을 "禁止ワード" 로 통일 — 게시판 설정·검증 화면의 금지어 용어가 일본어 로케일에서 일관되게 표시됩니다.
- 회원 알림 설정 탭 라벨의 일본어 번역을 "掲示板通知設定" 로 명확화 — 관리자 회원 상세·수정 화면에서 게시판 알림 설정 영역의 명칭이 일본어 로케일에서 다른 알림 영역과 구분되어 표시됩니다.

## [1.0.0-beta.1] - 2026-05-11

### Added

- 게시판 모듈의 일본어 번들 언어팩 초기 제공
