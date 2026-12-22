# 게시판 — 프론트엔드

> 레이아웃·액션 핸들러·전역 진입점·에셋 · 진입점: [AGENTS.md](../AGENTS.md)

## 레이아웃

<!-- @generated:layouts START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
레이아웃 83개 (루트: `resources/layouts` — 작성 지점은 `.g7.html`, 짝 `.json` 은 `php artisan layout:decompile <경로> --sync` 굽기 산출).

| 그룹 | 개수 |
|---|---|
| `admin` | 83개 |

| 레이아웃 | 그룹 | 종류 | extends |
|---|---|---|---|
| `admin_board_form` | `admin` | 화면 | `_admin_base` |
| `admin_board_group_form` | `admin` | 화면 | `_admin_base` |
| `admin_board_groups_index` | `admin` | 화면 | `_admin_base` |
| `admin_board_index` | `admin` | 화면 | `_admin_base` |
| `admin_board_new_index` | `admin` | 화면 | `_admin_base` |
| `admin_board_post_detail` | `admin` | 화면 | `_admin_base` |
| `admin_board_post_form` | `admin` | 화면 | `_admin_base` |
| `admin_board_posts_index` | `admin` | 화면 | `_admin_base` |
| `admin_board_reactions_index` | `admin` | 화면 | `_admin_base` |
| `admin_board_reports_detail` | `admin` | 화면 | `_admin_base` |
| `admin_board_reports_index` | `admin` | 화면 | `_admin_base` |
| `admin_board_scraps_index` | `admin` | 화면 | `_admin_base` |
| `admin_board_settings` | `admin` | 화면 | `_admin_base` |
| `_board_new_rss` | `admin` | partial | - |
| `_board_type_manage_modal` | `admin` | partial | - |
| `_content_media_policy` | `admin` | partial | - |
| `_guest_author_field_form_modal` | `admin` | partial | - |
| `_modal_board_thumbnail_purge` | `admin` | partial | - |
| `_post_field_delete_modal` | `admin` | partial | - |
| `_post_field_form_modal` | `admin` | partial | - |
| `_post_template_delete_modal` | `admin` | partial | - |
| `_post_template_modal` | `admin` | partial | - |
| `_tab_basic` | `admin` | partial | - |
| `_tab_list` | `admin` | partial | - |
| `_tab_notification` | `admin` | partial | - |
| `_tab_permissions` | `admin` | partial | - |
| `_tab_post` | `admin` | partial | - |
| `_tab_post_fields` | `admin` | partial | - |
| `_tab_post_templates` | `admin` | partial | - |
| `_card_access` | `admin` | partial | - |
| `_card_admins` | `admin` | partial | - |
| `_card_basic` | `admin` | partial | - |
| `_card_boards` | `admin` | partial | - |
| `_card_main_url` | `admin` | partial | - |
| `_modal_board_group_delete` | `admin` | partial | - |
| `_modal_board_group_reorder` | `admin` | partial | - |
| `_board_card_body` | `admin` | partial | - |
| `_modal_bulk_delete` | `admin` | partial | - |
| `_partial_filter` | `admin` | partial | - |
| `_comment` | `admin` | partial | - |
| `_comments` | `admin` | partial | - |
| `_post_card_content` | `admin` | partial | - |
| `_reply_card_content` | `admin` | partial | - |
| `_attachments` | `admin` | partial | - |
| `_form_fields` | `admin` | partial | - |
| `_parent_post` | `admin` | partial | - |
| `_relocate_modal` | `admin` | partial | - |
| `_partial_filter` | `admin` | partial | - |
| `_alert_status` | `admin` | partial | - |
| `_card_history` | `admin` | partial | - |
| `_card_report_info` | `admin` | partial | - |
| `_partial_filter` | `admin` | partial | - |
| `_bulk_apply_modal` | `admin` | partial | - |
| `_modal_bulk_members_confirm` | `admin` | partial | - |
| `_modal_identity_policy_delete` | `admin` | partial | - |
| `_modal_identity_policy_form` | `admin` | partial | - |
| `_modal_mail_template_edit` | `admin` | partial | - |
| `_modal_notification_definition_reset` | `admin` | partial | - |
| `_modal_notification_template_edit` | `admin` | partial | - |
| `_modal_notification_template_preview` | `admin` | partial | - |
| `_modal_privacy_run` | `admin` | partial | - |
| `_modal_privacy_targets` | `admin` | partial | - |
| `_modal_unsaved_tab_switch` | `admin` | partial | - |
| `_reaction_type_cards` | `admin` | partial | - |
| `_reaction_type_editor` | `admin` | partial | - |
| `_section_bulk_members` | `admin` | partial | - |
| `_tab_board_settings_attachment` | `admin` | partial | - |
| `_tab_board_settings_basic` | `admin` | partial | - |
| `_tab_board_settings_bulk_apply` | `admin` | partial | - |
| `_tab_board_settings_comment` | `admin` | partial | - |
| `_tab_board_settings_list` | `admin` | partial | - |
| `_tab_board_settings_notification` | `admin` | partial | - |
| `_tab_board_settings_permissions` | `admin` | partial | - |
| `_tab_board_settings_post` | `admin` | partial | - |
| `_tab_board_settings_reply` | `admin` | partial | - |
| `_tab_general` | `admin` | partial | - |
| `_tab_identity_policies` | `admin` | partial | - |
| `_tab_notification_definitions` | `admin` | partial | - |
| `_tab_privacy_retention` | `admin` | partial | - |
| `_tab_report_policy` | `admin` | partial | - |
| `_tab_schedules` | `admin` | partial | - |
| `_tab_seo` | `admin` | partial | - |
| `_tab_spam_security` | `admin` | partial | - |
<!-- @generated:layouts END -->

### 안내 문구 앞 아이콘

여러 줄이 될 수 있는 안내 줄의 아이콘은 `size` 대신 `board:text-*` 크기와 첫 줄 가운데 여백을 쓴다(`text-sm` 문구에 `text-xs` 아이콘이면 `mt-1`, `text-base` 아이콘이면 `mt-0.5`). 새 크기를 쓰면 `resources/css/g7-extension.generated.css` 를 변환기로 다시 만든 뒤 빌드한다. 전체 표는 `docs/rules/frontend-actions-binding.md` 「안내 문구 앞 아이콘」 에 있다.

<!-- @intent START -->
56개 레이아웃이 **전부** `admin` 그룹입니다 — 이것은 이 모듈이 방문자 화면을 그리지 않는다는
증거입니다(§1, §architecture.md 참고). 새로 방문자용 게시판 화면(예: 다른 스타일의 목록)이
필요하면 이 디렉토리가 아니라 그 화면을 쓸 템플릿의 `layouts/` 에 추가합니다. `_tab_*` partial
이 21개로 가장 많은 것은 이 모듈에 탭 구조를 쓰는 화면이 최소 세 곳이기 때문입니다 —
게시판 생성/수정 폼(`_tab_basic`/`list`/`post`/`permissions`/`notification`), 게시판별
개별 설정 화면(`_tab_board_settings_*` 9개 — attachment/basic/bulk_apply/comment/list/
notification/permissions/post/reply), 모듈 전역 환경설정 화면(`_tab_general`/
`identity_policies`/`notification_definitions`/`privacy_retention`/`report_policy`/`seo`/`spam_security`).
세 화면의 탭 이름이 겹치더라도(`_tab_basic`, `_tab_board_settings_basic` 등) 서로 다른
partial 파일이므로 한쪽만 고치면 다른 화면은 그대로입니다 — 같은 항목을 여러 화면에
반영해야 한다면 파일을 전부 찾아 고쳐야 합니다.
빈 값도 **모양**이 계약입니다. 이름표로 값을 꺼내는 자리(`_local.expandedNotifications?.[알림키]` 처럼)는 비어도 map(`{}`)이고,
순서가 있는 목록은 빈 배열(`[]`)입니다. 마크업에서는 `:value="{}"` 와 `:value="[]"` 로 갈리며,
화면이 읽기만 할 때는 둘 다 똑같이 비어 보이지만 그 값이 서버로 실리거나 레이아웃을 `.json`
원문으로 설치하면 서버가 대상을 찾지 못해 오류도 로그도 없이 적용되지 않습니다. 이 모듈에서는 환경설정의 `initLocal.expandedNotifications` 와 본인인증 정책 폼의 `conditions`, 알림 정의 데이터소스의 `fallback.data.meta` 가 그 자리입니다.

환경설정 「본인인증 정책」 탭(`_tab_identity_policies`)의 검색·필터·초기화·쪽 넘김은 `navigate`(replace)에 `refetch_data_sources="boardIdentityPolicies"` 를 붙여 목록 소스만 다시 받습니다(7.1.0~). 붙이지 않으면 설정 본체(`settings`, blocking·initLocal)까지 다시 받아 고친 설정 값과 「변경 있음」을 되돌립니다. 목록만 다시 받을 때도 목록 영역 덮개가 뜨도록 `boardIdentityPolicies` 를 `transition_overlay` 의 `wait_for` 에 둡니다. 잠금: `admin-board-settings-unsaved-tab-confirm.test.ts`. 필터 칸과 검색칸은 설정 폼 밖이라 자동 바인딩을 끄고(`:autoBinding="false"`), 입력 중인 검색어는 `_local.identityPolicySearch` 에 받아 두었다가 Enter 나 검색 단추가 쿼리로 싣습니다. 자동 바인딩되면 `form.filter.*` 에 남아 「변경 있음」을 켜고 탭 전환 확인 창을 잘못 띄웠습니다(7.1.0 G2 실측).

이 탭의 목록·켜고 끄기·추가·수정·삭제는 모듈 경로(`/api/modules/sirsoft-board/admin/identity-policies`)를 쓰고, 모듈 권한 `sirsoft-board.identity.policies.read`/`.update` 로 동작합니다(7.1.0~). 목록이 403 이면 데이터소스 `error_handling` 이 `_local.identityPoliciesLoadError='forbidden'` 을 남기고, computed `identityPoliciesNoReadPermission` 이 탭 내용 대신 「권한 없음」 안내(`identity_policies_no_permission`)를 띄웁니다. 수정 권한은 목록 응답 `abilities.can_update`·`can_delete` 로 읽어 읽기 전용 안내(`identity_policies_read_only_notice`)와 추가·토글·편집·삭제, 정책 창 [저장]·삭제 창 [삭제]를 잠급니다. 인증 제공자 선택지(`identityProviders`)는 권한이 필요 없는 공개 목록 `/api/identity/providers` 에서 받습니다. 잠금: `admin-board-identity-policy-gate.test.ts`.

정책 창(`_modal_identity_policy_form`)의 「인증 수단」은 **인정할 수단**입니다(코어 7.1.6~) — 지정하면 그 수단으로 받은 본인인증만 인정하고, 비우면 어떤 수단이든 인정합니다. 선택 상자 아래에 관리자 템플릿 키 `admin.identity.policies.form.provider_id_desc` 안내를 두고, 서버가 지원하지 않는 수단을 422 로 거부하면 `_global.identity_policy_form_modal.errors.errors.provider_id[0]` 을 그 아래 `form-error` 로 보입니다(코어 정책 창과 같은 구조).

정책 창의 범위가 「사용자 지정」이면 대상 칸은 확장 지점 선택 목록입니다. 저장된 대상이 지금 선언되지 않은 지점이면 목록 끝에 「연결된 확장 지점 없음 (키)」(관리자 템플릿 키 `admin.identity.policies.checkpoint_missing`)로 남겨 창에서 현재 대상이 보이게 합니다(7.2.1).

반복되는 카드·박스 목록은 **간격을 스스로 갖지 않습니다.** 좁은 화면 카드(`excel-card`)는 바깥 여백이 없고
테두리 박스에 준 `p-3` 같은 안쪽 여백은 이웃과의 거리가 아니므로, 목록을 감싸는 쪽이 `stack-tight`(세로 gap)를
주거나 카드가 `mb-3` 을 집니다 — 둘 다 없으면 테두리끼리 맞붙어 한 덩어리로 보입니다(반응 유형 카드, 알림
템플릿 편집 창의 수신자 목록, SEO 탭의 제공 페이지 체크박스 목록이 그랬습니다). 알림 템플릿 편집 창은 코어·
이커머스·수출입은행 플러그인에 사본이 있어 간격도 네 벌을 함께 맞춥니다. 수신자 규칙 종류 전환도 네 벌이 같은
규칙을 씁니다 — 종류를 바꾸면 새 종류의 빈 규칙으로 갈아 끼우고(앞 종류의 값·관계는 버린다), 관련 사용자면 정의가
선언한 첫 관계를 채웁니다(코어 AGENTS.md 「알림 템플릿 편집 창 사본」). 관계 선택지와 목록 카드는 관계 키 대신 정의 응답의
`relation_labels` 이름을 보이며, 이름은 `src/lang/{ko,en}/messages.php` 의 `notification_relations` 에 둡니다(키가 없으면
`post_author` 같은 키가 그대로 보입니다).

환경설정 알림 템플릿 편집 창(`_modal_notification_template_edit`)의 수신자 규칙 중 「특정 회원」
칸은 입력할 때마다(300ms 디바운스) 코어 회원 검색 `GET /api/admin/users/search` 를 부릅니다. 이
호출에는 `if="{{String($args[0] ?? '').trim() !== ''}}"` 조건이 걸려 있어 **검색어가 비거나 공백뿐이면
부르지 않습니다** — 회원 검색은 빈 검색어를 422 로 거절하므로, 조건이 없던 때는 검색칸을 지우거나
공백만 적을 때마다 요청이 거절되고 검색 결과가 비었습니다. 길이(`length > 0`)만 보면 공백이
통과하므로 `trim()` 비교를 유지합니다. 같은 창의 「역할」 칸은 역할 목록 API 가 빈 검색어에 전체를
돌려주므로 조건이 없습니다. 회원 검색 결과(`userSearchResults`)와 역할 검색 결과(`roleSearchResults`)는
`_global.board_notification_template_form_modal` 안의 서로 다른 키에 담습니다 — 한 자리를 나눠 쓰면
한쪽 검색이 다른 쪽 선택지를 갈아치웁니다.

게시판 폼 「권한」 탭(`admin_board_form/_tab_permissions`)의 운영자·단계 승인자 태그 입력은 회원 목록
`GET /api/admin/users` 에 검색어를 필터 값(`filters[0][value]`)으로 보냅니다. 이 API 는 빈 필터 값을 지우고
전체 회원을 돌려주므로, 다른 회원 검색 칸과 같이 검색어 없는 조회를 보내지 않도록 두 칸의 호출에 `if="{{String($event.target.value ?? '').trim() !== ''}}"` 가 걸려 있습니다 — 태그
입력은 검색칸을 지울 때 빈 문자열로 `onInputChange` 를 부르기 때문입니다. 두 칸의 결과는
`managerSearchResults`·`stepSearchResults` 로 나눠 담습니다.

관리 목록은 코어 [목록 화면 공통 조작](../../../../docs/frontend/admin-list-filter-convention.md)을 따릅니다. 필터는 `_local` 에 담아 두었다가
[검색]·Enter 에서 한 번에 쿼리로 싣고, [초기화]가 함께 비웁니다. 즉시 바뀌는 것은 정렬·쪽당 개수·쪽 번호뿐입니다. 회원 칸은 표시 이름 한 줄이고
이름을 누르면 회원 메뉴가 열리며, 실명·이메일은 이름의 `title` 과 화면 낭독기용 줄(`sr-only`)에만 둡니다. 스크랩 목록의 글 작성자 이름은
「회원정보 보기」만 둡니다(이 목록의 회원 조건은 스크랩한 회원입니다).

신고·반응·스크랩 관리 목록의 빠른 기간 버튼은 날짜 식에서 「오늘」을 **계정 시간대**(`current_user?.data?.timezone`
→ 없으면 `_global.settings?.general?.timezone`)로 만들고, 그 달력 날짜에서 UTC 셈으로 날·달을 빼 브라우저 시간대가
끼지 않게 합니다 — 서버가 날짜 칸을 보는 사람의 시간대 하루로 자르기 때문입니다.

게시판 유형 관리 창(`admin_board_form/_board_type_manage_modal`)과 반응 유형 추가 폼의 이름 칸은 **사이트 기본 언어 값이
필수**입니다 — 서버 규칙(`LocaleRequiredTranslatable`)이 사이트 기본 언어(`app.site_locale`) 값을 필수로 보기 때문입니다(화면 언어와
무관). 단추 잠금과 추가 확인은 `_global.appConfig?.siteLocale ?? $locale ?? 'ko'` 칸으로 판단합니다. 서버는 이름 오류를
필드 전체 키 `name` 이나 언어 키 `name.{언어}` 로 돌려주므로 칸의 `error` 는 `name.{사이트 기본 언어}` 를 먼저, `name` 을 다음으로
읽습니다. 문구는 MultilingualInput 이 칸 아래에 직접 그리므로 같은 문구를 담는 별도 문단을 두지 않습니다.

화면 폭에 따라 배치가 바뀌는 곳은 Tailwind 반응형 접두(`board:md:…` 등) 대신 엔진 `<responsive on="…">` 구간으로 씁니다. 기본 클래스 일부만 바뀌는 구간은 `class-merge` 로 바뀐 클래스만 적습니다(코어 7.2.1 이상) — 예를 들어 좁은 화면에서 폭만 채우는 칸은 `<responsive on="portable" class-merge="board:w-full"/>` 한 줄입니다. 구간 `class` 는 className 을 통째로 바꾸므로, `class` 를 쓰는 구간에는 그 폭에서 살아 있는 클래스를 모두 적습니다. 기본 클래스를 지우기만 하는 구간, `board:bg-white` 처럼 단계 숫자가 없는 색을 바꾸는 구간, 구성이 기본과 전혀 다른 구간은 `class` 를 씁니다(코어 `docs/frontend/responsive-layout.md` 「바뀐 클래스만 덧붙이기」).

글 링크·첨부 설명·다운로드 수(1.3.2)의 관리자 화면 자리는 다음과 같습니다. 게시판 수정 › 게시글 탭(`_tab_post`)의 「링크 사용」·「링크 개수」와
파일 업로드 묶음 안의 「다운로드 횟수 표시」·「파일 설명 사용」, 게시판 기본 설정의 같은 항목(`_tab_board_settings_post`·`_tab_board_settings_attachment`),
스팸·보안 탭(`_tab_spam_security`)의 중복 방지 시간, 일괄 적용 창(`_bulk_apply_modal`)의 구역 표입니다. 관리자 글쓰기(`admin_board_post_form/_form_fields`)는
링크 칸 수를 `max(게시판 개수, 저장된 개수)` 로 그리고, 첨부(`_attachments`)는 업로더 계약 `ui.description` 과 `enableDescription` 으로 설명 칸을 켭니다.
저장 본문의 `attachment_descriptions` 는 업로드 신호 결과의 `allFiles[i].description` 으로 만듭니다. 관리자 글 상세(`_post_card_content`)는 링크 목록(클릭 수)과
첨부 설명·다운로드 수를 보입니다. 회원이 쓴 본문을 그리는 관리자 자리(`_post_card_content`·`_reply_card_content`·글쓰기 `_parent_post`·신고 상세
`_card_report_info`)의 `HtmlContent` 에는 `:ugcLinks="true"` 를 줍니다 — 작성자가 적은 rel 을 믿지 않고 외부 링크에 `nofollow ugc` 를 답니다.
방문자 화면(글쓰기 링크 칸, 글 보기 링크 목록 조각 `partials/board/show/_post_links`)은 이 모듈이 아니라 사용자 템플릿에 있습니다.

폭 미디어를 품은 의미 클래스 사본(`board-grid-3col-responsive`·`board-grid-2col-responsive`·`board-page-title`·`board-admin-page-content-responsive`·`board-filter-label`·`board-page-header-fullbleed` 등)과 모듈 CSS 의 폭 규칙 클래스(`board-category-select`)도 쓰지 않습니다. 이 사본들의 정의는 사이트에서 직접 고친 레이아웃의 호환을 위해 폭 부분까지 폐지 예정으로 남아 있고 다음 출시 이후 제거됩니다 — 새 레이아웃은 쓰지 않습니다. 같은 값을 접두 유틸과 `responsive` 구간으로 적습니다 — 예를 들어 넓은 화면에서 3열이 되는 입력 줄은 `class="board:grid board:grid-cols-1 board:gap-4 board:items-start"` 에 `<responsive on="1024-" class="board:grid board:grid-cols-3 board:gap-4 board:items-start"/>` 를 둡니다. 알림 상자 다음 칸 여백처럼 그 클래스에 기대던 형제 규칙은 그 자리에 여백 유틸(`board:mb-4` 등)을 직접 줍니다.
<!-- @intent END -->

## 액션 핸들러

<!-- @generated:handlers START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
핸들러 2개 (정의: `resources/js/handlers/index.ts`).

| 핸들러 | 레이아웃에서 부르는 이름 |
|---|---|
| `copyToClipboard` | `sirsoft-board.copyToClipboard` |
| `downloadAttachment` | `sirsoft-board.downloadAttachment` |
<!-- @generated:handlers END -->

<!-- @intent START -->
둘뿐입니다 — 관리자 게시글 상세의 첨부 카드가 부르는 `sirsoft-board.downloadAttachment` 와,
게시판 수정 화면의 읽기 전용 「피드 주소」 칸이 부르는 `sirsoft-board.copyToClipboard`.
나머지 관리자 화면은 코어 빌트인 핸들러(`apiCall`/`navigate`/`setState` 등)만으로 구성됩니다 —
게시판 CRUD·신고 처리·설정 저장은 결국 REST 호출 + 표준 폼 상태 관리라 전용 핸들러가 필요 없었습니다.

둘 다 모듈이 직접 둡니다. 첨부 내려받기 주소는 비회원도 열 수 있는 라우트라 `<a href>` 로 열면
로그인 토큰이 실리지 않아 요청이 비회원으로 처리되므로(활동 이력의 행위자가 비고 내려받기 권한도
비회원 기준), 코어 ApiClient 로 blob 을 받아야 합니다. 그런데 코어에는 내려받기 핸들러도 클립보드
핸들러도 없고, 같은 이름의 핸들러를 관리자 템플릿(`sirsoft-admin_basic`)이 등록해 두었지만 이 화면은
**어느 관리자 템플릿으로 그려지든** 같게 동작해야 하므로 특정 템플릿의 핸들러에 기대지 않습니다.

두 핸들러는 실패를 알리는 방식이 다릅니다. 내려받기는 예외를 던지고 레이아웃의 `onError` 가 받습니다.
복사는 **false 를 돌려줍니다** — `navigator.clipboard` 는 보안 컨텍스트(HTTPS·localhost)에서만 쓸 수
있어 사내망 http 로 여는 관리자에서는 화면 밖 textarea + `execCommand('copy')` 폴백으로 내려가고, 그
폴백마저 막히는 환경이 있기 때문입니다. 레이아웃은 그 반환값으로 성공·실패 안내를 가릅니다 — 늘 성공
안내를 띄우면 운영자가 빈 클립보드를 붙여넣고 리더에는 아무 피드도 등록되지 않습니다.

새 관리자 화면을 추가할 때도 먼저 빌트인 핸들러 조합으로 가능한지 확인하고, 부족할 때만
`resources/js/handlers/` 에 더합니다. 핸들러를 더하거나 고치면 셋이 함께 움직입니다 —
`resources/js/handlers/index.ts` 등록, `window.__SirsoftBoard.initModule()` 재등록 진입점,
`--production` 으로 구운 `dist/` 커밋.
<!-- @intent END -->

## 전역 진입점

<!-- @generated:frontend-entry START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 항목 | 값 |
|---|---|
| 엔트리 파일 | `resources/js/index.ts` |
| 전역 객체 | `window.__SirsoftBoard` |
| 재등록 진입점 | `initModule()` |

로케일 전환 시 코어가 이 진입점을 호출해 핸들러를 다시 등록합니다. 진입점은 핸들러 재등록만 수행하고 1회성 부팅 작업을 포함하지 않습니다.
<!-- @generated:frontend-entry END -->

<!-- @intent START -->
`resources/js/index.ts` 가 핸들러를 `sirsoft-board.{이름}` 으로 등록하고 `window.__SirsoftBoard` 에
`initModule()` 을 노출합니다.

이 진입점은 **필수**입니다. 코어는 로케일 전환 시 확장의 재등록 진입점을 다시 부르는데, 그 함수가
없거나 이름이 다르면 전환 직후 그 확장의 액션이 전부 무반응이 되고 오류도 토스트도 남지 않습니다.
진입점은 핸들러 재등록만 수행하고 1회성 부팅 작업을 포함하지 않습니다.
<!-- @intent END -->

## 에셋

<!-- @generated:assets START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 경로 | 구분 |
|---|---|
| `dist/css/module.css` | 빌드 산출물 (커밋 대상) |
| `dist/js/module.iife.js` | 빌드 산출물 (커밋 대상) |
| `editor-spec.json` | 레이아웃 편집기 스펙 (manifest) |

로딩 설정: `{"strategy":"global","priority":100,"dependencies":[]}`
<!-- @generated:assets END -->

<!-- @intent START -->
JS 번들 `dist/js/module.iife.js` 는 액션 핸들러만 담은 경량 IIFE 입니다(컴포넌트 없음).
화면 스타일은 이 모듈 자기 CSS 입니다 — `resources/css/main.css` 를 JS 엔트리가 불러와 빌드가 `dist/css/module.css` 로
냅니다(module.json `assets.css`, 앞글자 `namespace: board`). 템플릿 CSS 라이브러리에 기대지 않습니다.
배치·색 유틸리티는 `board:` 접두 Tailwind(이 모듈의 작성 도구, preflight 없음)가 레이아웃에 쓰인 것만 만들고,
템플릿 의미 클래스는 `board-*` 사본(`resources/css/g7-extension.generated.css`, 가장 낮은 칸 `@layer g7-extension`)을
씁니다. 이 모듈 고유의 호버·다크 짝과 의미 색(`board-tone-*`)은 생성 블록 아래 손 CSS 이고, 다크 모드는 템플릿의
`.dark` 가 아니라 코어 중립 표식(`data-g7-color-scheme`)을 봅니다. 레이아웃에 새 클래스를 쓰면
`php artisan module:build sirsoft-board --production` 으로 CSS 를 다시 만듭니다(규약: 코어 문서
`docs/extension/module-assets.md` 「확장 CSS 자기 공급 규약」).

소스는 `resources/js/` 이고 `--production` 빌드(소스맵을 남기지 않는 배포용)로 굽습니다 — 이 모듈
디렉토리에서 `npm run build` 를 `G7_BUILD_SOURCEMAP=0` 으로 실행하거나, 설치본 manifest 에 에셋이
반영된 뒤에는 `php artisan module:build sirsoft-board --production` 을 씁니다. 굽고 나면 `dist/` 를
함께 커밋합니다(`dist/css/` 포함).

`editor-spec.json` 은 레이아웃 편집기가 게시판 관리 화면의 컴포넌트를 인식하기 위한 선언이며
실행 코드가 아니라 manifest 입니다. 로딩 설정(`strategy: global`, `priority: 100`)은 이 번들을 모든
화면에서 앱 초기화 때 싣습니다. `dependencies: []` 는 다른 확장의 전역·핸들러에 기대지 않는다는
뜻이라 순서에 민감하지 않습니다.
<!-- @intent END -->

### 게시판 설정 소항목 조각 (1.3.2)

관리자(모듈 소유 레이아웃)

- `resources/layouts/admin/partials/admin_board_form/_tab_post_templates.g7.html` — 게시판 수정 「양식」 탭. 표·추가 버튼·회원 고르기 토글.
  새 게시판 등록 중(`_local.form.slug` 없음)에는 표 대신 「게시판을 먼저 저장하세요」 안내를 그린다 — 양식은 `board_id` 가 있어야 만든다.
- `resources/layouts/admin/partials/admin_board_form/_post_template_modal.g7.html` — 추가·수정 창 한 벌. `_global.postTemplateEdit.id` 가 있으면 수정(PUT),
  없으면 추가(POST)다(창을 두 벌로 갈지 않는다).
- `resources/layouts/admin/partials/admin_board_form/_post_template_delete_modal.g7.html` — 삭제 확인 창. 지울 양식 이름을 보여 준다.
- 데이터소스 `postTemplates` 는 **수정 모드에서만** 받는다(`if="{{!!route?.slug}}"`) — 새 게시판은 slug 가 없어 주소가 서지 않는다. slug 는 라우트 인자이므로 질의(`$query.board_slug`)에서 읽으면 수정 화면에서도 비어 있다.
  저장·삭제 뒤에는 `refetch-data-source` 로 표를 다시 읽는다.
- 새 칸은 「기본」 탭(하단 내용·서명·IP 세 칸·검색), 「글」 탭(답변 순서·댓글 수 잠금 둘), 「목록」 탭(아래 목록)에 나뉘어 있다.
  IP 표시 토글이 꺼지면 자리 수 셀렉트와 대상 체크박스는 함께 잠긴다 — 꺼진 기능의 세부 값을 고치게 두면 저장해도 화면이 바뀌지 않는다.

사용자(템플릿 `sirsoft-basic`)

- `templates/_bundled/sirsoft-basic/layouts/partials/board/show/_sibling_list.g7.html` — 글 보기 아래 목록. 목록 화면의 유형별 렌더러를 재사용하지 않는다(갤러리·카드 격자가
  글 아래에 끼면 보기 흐름이 깨진다). 번호·제목·작성자·날짜 네 칸 고정이라 세 유형 모두에서 같은 모양이고, 현재 글은 굵게 +
  `aria-current="page"` 다. 좁은 화면에서는 작성자를 접어 세 칸으로 줄인다.
- `templates/_bundled/sirsoft-basic/layouts/partials/board/form/_post_form.g7.html` 안의 확인 줄(`post_template_replace_confirm_row`) — 본문에 쓴 글자가 있는데
  양식을 바꿀 때만 뜬다. 고른 양식은 `_local.pendingTemplateId` 에 들고 있다가 「바꾸기」에서 쓴다. **별도 조각·창이 아니다** —
  `<modal src>` 등록부에 올린 창은 화면의 `_local` 을 보지 못해 고른 값도 본문도 읽거나 바꿀 수 없다. 관리자 글쓰기
  (`resources/layouts/admin/partials/admin_board_post_form/_form_fields.g7.html` 의 `admin_post_template_replace_row`)도 같은 꼴이다.
- 데이터소스 `siblingPosts`(`templates/_bundled/sirsoft-basic/layouts/board/show.g7.html`)는 `use_list_view` 를 켠 게시판에서만 받고, 질의 인자를 목록 화면과 같게 URL 에서
  받아 들어왔을 때의 쪽·검색어·분류를 이어받는다. 한 쪽 건수는 글 응답의 게시판 묶음에 실린 `per_page` 를 쓴다.
  **스스로 부르지 않는다**(`:auto_fetch="false"`) — 데이터소스 `if` 는 마운트 때 한 번 `route`·`query`·`_global` 만 보고
  평가되므로(`DataSourceManager::filterByCondition`) 다른 데이터소스 값으로는 참이 될 수 없다. 그래서 `post` 의 `<success>`
  에서 `use_list_view` 를 보고 `refetch-data-source` 로 부른다(선례: 마이페이지 클레임 상세의 `order` 체인).
- 서명·IP·하단 내용은 **서버가 보일지 말지를 정하고** 화면은 값의 유무만 본다(`data-if="{{!!…}}"`) — 화면이 조건을 다시 판정하면
  서버와 어긋날 수 있다.

### 글 추가 항목 조각 (1.3.3)

관리자(모듈 소유 레이아웃)

- `resources/layouts/admin/partials/admin_board_form/_tab_post_fields.g7.html` — 게시판 수정 「추가 항목」 탭. 위는 글 추가 항목 표(넓은 화면은 표, 좁은 화면은 카드),
  아래는 「게시글 설정」 탭에서 옮겨 온 비회원 작성자 항목 표다. 위 표는 누르는 즉시 코어 항목 API 로 저장하고, 아래 표는 화면의 「저장」으로 저장한다.
- `_post_field_form_modal.g7.html`·`_guest_author_field_form_modal.g7.html`(추가·수정 창)은 관리자 템플릿의 회원 항목 창에서 만든 파일이다. 직접 고치지 않고 `scripts/field-modal` 에서 다시 만든다([안내](../../../../scripts/field-modal/README.md)).
- `_post_field_delete_modal.g7.html` — 삭제 확인 창. 등록된 창은 화면의 `_local` 을 보지 못하므로
  집합 이름과 정의 버전을 여는 쪽이 `_global.postFieldForm`·`_global.postFieldDelete` 에 담아 준다.
- 요청마다 정의 버전(`fields_version`)을 싣고, 성공하면 다시 받기 전에 응답의 새 버전을 먼저 표에 싣는다. 빼면 이어지는 조작이 자기 자신의 앞선 저장 때문에 409 로 거부된다.
- 데이터소스 `post_field_defs` 는 집합 이름이 필요해 스스로 부르지 않는다(`:auto_fetch="false"`). `boards` 의 성공 처리에서 부른다.
- 관리자 글쓰기(`admin_board_post_form`)는 저장 단추가 위아래 두 곳이다. 본문 식을 고칠 때 둘을 함께 고친다.

사용자(템플릿 `sirsoft-basic`)

- `templates/_bundled/sirsoft-basic/layouts/partials/board/_post_fields.g7.html`(글쓰기 칸), `templates/_bundled/sirsoft-basic/layouts/partials/board/show/_post_extra_fields.g7.html`(글 보기 표).
- 파일·이미지 항목은 입력 컴포넌트 대신 업로더를 그린다. 저장 단추가 쏘는 `upload:board_attachments` 신호로 첨부와 함께 올라가고, 저장 본문의 `post_fields` 에서는 뺀다.
- 글쓰기 화면은 저장값(`post_field_values`·`guest_field_values`)을 데이터소스 `form_data` 의 초기화(`init-local`)에서 입력칸이 읽는 자리로 옮긴다.
  성공 액션에만 두면 화면 전환으로 들어올 때 초기화가 나중에 적용돼 칸이 빈다.
- 댓글 수정의 비회원 작성자 항목은 비밀번호 확인 창이 이벤트 `sirsoft-basic:board-comment-verified` 로 저장값을 알리고 댓글 구역이 받는다.
