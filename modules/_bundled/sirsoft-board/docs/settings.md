# 게시판 — 설정·권한·라우트

> 설정 스키마·권한·메뉴·라우트·의존 관계 · 진입점: [AGENTS.md](../AGENTS.md)

## 설정 스키마

<!-- @generated:settings-schema START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
_`getSettingsSchema()` 선언이 없습니다._

기본값 파일: `config/settings/defaults.json`
<!-- @generated:settings-schema END -->

<!-- @intent START -->
`getSettingsSchema()` 가 없는 것은 누락이 아니라 설계입니다 — 이 모듈에는 "전역 설정"이라
부를 만한 것이 없습니다. 운영자가 조정하는 값은 전부 **게시판 하나**에 속한 설정
(`BoardSettingsService`, `/admin/boards/{slug}/settings`)이라 코어의 전역 설정 스키마
메커니즘과 맞지 않습니다. `config/board.php` 는 운영자가 바꾸는 자리가 아니라 개발자가
정의하는 상수(첨부 저장 디스크, 게시판별 동적 권한 정의 템플릿)이며, 이 값은 `.env` 로만
바꿉니다.

### 터미널에서 설정 지정 (`settings:set --module=sirsoft-board`, 1.2.2 · 코어 7.1.4)

코어 `php artisan settings:set --module=sirsoft-board {범주.항목} {값}` 은 이 모듈 설정 서비스의 선택 메서드
`BoardSettingsService::settingsSaveRequestClass()` 가 돌려주는 `StoreBoardSettingsRequest` 로 관리자 화면 저장과
같은 규칙을 검증한 뒤 `saveSettings()` 로 저장하고, 화면 저장과 같은 코어 훅 `core.module_settings.after_save`
(활동 로그)를 발화합니다. 키는 `config/settings/defaults.json` 에 선언된 항목만 받습니다 — 신고 관리 권한(역할
동기화)·반응 유형 목록(DB 행)처럼 설정 파일에 두지 않는 항목은 「관리자 화면 전용」으로 거부됩니다.
`settingsSaveRequestClass()` 를 지우거나 다른 FormRequest 로 바꾸면 터미널 경로의 검증도 함께 바뀝니다.

### 글 링크·첨부 표시 (게시판 설정, 1.3.2)

게시판 수정 › 게시글 탭의 설정 4개입니다(`boards` 컬럼). 새 게시판의 처음 값은 게시판 환경설정 › 게시판 기본 설정
(`basic_defaults.*`)에서 정하고, 일괄 적용 창으로 여러 게시판에 한 번에 줄 수 있습니다(`use_link`·`link_count` 는 게시글 구역,
나머지 둘은 첨부 구역). 기존 게시판은 모두 꺼진 채로 업데이트됩니다.

| 키 | 기본값 | 의미 |
|---|---|---|
| `use_link` | `false` | 글쓰기에 링크 칸을 둔다. 입력할 수 있는 사람은 권한 「링크 입력」(`posts.write-link`)으로 정한다 |
| `link_count` | `2` | 글 하나에 넣을 수 있는 링크 수(`limits.link_count_min`~`max` = 1~5) |
| `show_download_count` | `false` | 글 보기의 첨부 옆에 받은 횟수를 보인다(관리자 글 상세는 늘 보인다) |
| `use_file_description` | `false` | 첨부마다 한 줄 설명(최대 255자)을 쓸 수 있다 |

- **링크 주소**는 `http`·`https` 절대 주소만 받습니다(최대 2048자). 스킴 없이 적으면 저장 전에 `https://` 를 붙이고, 공백·역슬래시가
  든 주소는 거부합니다. 표시 이름(최대 100자)이 비면 주소를 보입니다. 표시 이름도 비밀글 게이트를 따릅니다.
- **링크 개수를 줄여도** 기존 글의 링크는 지우지 않습니다 — 글 보기는 저장된 링크를 모두 보이고, 글 수정 칸 수와 서버 검증 상한은
  `max(게시판 개수, 그 글에 저장된 개수)` 입니다.
- **권한 없는 사람이 보낸 링크**는 거부(422)하지 않고 무시해, 운영자가 넣어 둔 링크가 글쓴이의 수정으로 사라지지 않게 합니다.
  관리자 글쓰기는 게시판 링크가 켜져 있으면 늘 입력할 수 있습니다. 첨부 업로드 권한이 없는 사람은 첨부 설명도 바꿀 수 없습니다.
- **클릭 수**는 화면의 링크를 누를 때 집계 API 가 셉니다. 링크는 실제 주소의 새 탭 링크(`rel="noopener noreferrer nofollow ugc"`)라
  마우스를 올리면 주소가 보이고 복사·공유해도 깨지지 않습니다. 휠 클릭·우클릭 「새 탭에서 열기」·주소 복사는 세지 않습니다(알려진 한계).
- **다운로드 수**는 사용자 화면에서 받을 때만, 응답이 200 또는 304 일 때 셉니다. 관리자 화면 내려받기·본문 이미지 미리보기·썸네일은 세지 않습니다.
- 클릭·다운로드 모두 봇·검색엔진용 화면 렌더·검수 런타임 요청과 게이트(읽기 권한·삭제·블라인드·비밀글)를 통과하지 못한 요청은 세지 않습니다.
- 설정을 꺼도 저장된 링크·설명·횟수는 지우지 않습니다. 꺼진 게시판의 응답에는 그 값이 실리지 않습니다(링크 `[]`, 설명 `null`,
  사용자 응답의 다운로드 수 `null`).

### 링크 클릭·다운로드 중복 방지 시간 (`spam_security.link_download_dedupe_minutes`, 1.3.2)

게시판 환경설정 › 스팸·보안 탭의 값입니다. 기본 30분, 1~1440분. 같은 사람이 같은 링크나 첨부를 이 시간 안에 다시 눌러도 한 번만 셉니다.
사람은 회원이면 회원 ID, 비회원이면 IP·브라우저 정보·앱 키로 만든 해시로 가리고, 이 값은 캐시에만 두고 저장하지 않습니다.
조회수 기준(`spam_security.view_count_cache_ttl`, 초)과는 따로입니다.

### 그누보드5 게시판 여분값(bo_1~10)은 어디로 가나

그누보드7 게시판에는 스킨이 읽던 자유 값(`bo_1_subj~bo_10_subj`·`bo_1~bo_10`)을 두지 않습니다. 쓰임에 따라 아래 자리를 씁니다.

| 그누보드5 쓰임 | 그누보드7 자리 | 읽는 법 |
|---|---|---|
| 게시판마다 다른 화면 문구·배치(스킨이 읽던 값) | 게시판 설명(`description`, 다국어) 또는 게시판 유형(관리자 › 게시판 유형) + 그 유형의 레이아웃 조각 | `{{post.data.board.description}}`, 유형별 레이아웃 |
| 사이트 공통 값 | 템플릿 설정 | `{{_global.templateSettings?.섹션?.키}}` ([템플릿 설정](../../../../docs/extension/template-settings.md)) |
| 개발자 코드가 읽던 값 | `config/custom.php`(업데이트가 덮지 않는 예약 자리) | `config('custom.키')` ([개발자 커스텀 개발](../../../../docs/custom-development.md)) |
| 글마다 받던 값(`wr_1~10`) | 게시판별 글 추가 항목(관리자 › 게시판 수정 › 「추가 항목」 탭) | 글 응답의 `extra_fields` ([글 추가 항목](#글-추가-항목-133)) |

### 글 추가 항목 (1.3.3)

글쓰기에서 게시판마다 다르게 받을 입력 항목(행사일, 지역, 참가비 등)입니다. 관리자 › 게시판 수정 › 「추가 항목」 탭의 위쪽 표에서 만듭니다.
같은 탭 아래쪽의 「비회원 작성자 항목」(이메일 등 작성자의 정보)과는 다른 기능입니다. 글 추가 항목은 글의 정보라 회원 글과 비회원 글이 같이 받습니다.

| 무엇 | 규칙 |
|---|---|
| 저장 시점 | 표의 조작(추가·수정·삭제·스위치·순서)은 누르는 즉시 저장됩니다. 화면 아래 「저장」과 무관합니다. 항목을 만들려면 게시판이 먼저 저장돼 있어야 합니다 |
| 유형 | 한 줄 글, 여러 줄 글, 숫자, 예/아니오, 날짜, 날짜+시간, 기간, 하나 선택, 여러 개 선택, 전화번호, 이메일, URL, 파일, 이미지. 만든 뒤에는 유형과 키를 바꿀 수 없습니다 |
| 개수 | 게시판마다 20개, 「목록 표시」는 3개까지(`config/board.php` 의 `limits.post_fields_max`·`limits.post_fields_list_max`) |
| 필수 | 글쓰기·수정 요청을 서버가 검사합니다. 나중에 필수로 바꿔도 이미 있는 글은 그대로이고, 그 글을 수정할 때 값을 채워야 저장됩니다 |
| 목록 표시 | 여러 줄 글처럼 목록에 맞지 않는 유형은 켤 수 없습니다 |
| 검색 대상 | 켠 항목이 게시판 검색의 대상 고르기에 나옵니다. 「제목+내용」 같은 다른 대상의 검색에는 섞이지 않습니다 |
| 기본 정렬 | 목록 탭의 기본 정렬에서 항목을 고를 수 있습니다(여러 줄 글·URL·여러 개 선택·기간은 순서를 정할 수 없어 제외). 값이 없는 글은 방향과 무관하게 뒤에 놓입니다. 기준 항목을 지우거나 끄면 작성일 최신순으로 보입니다 |
| 파일·이미지 | 그 게시판의 첨부 업로드 권한이 있는 사람이 올립니다(비회원 포함). 권한이 없는 사람에게는 칸이 보이지 않고 필수로도 요구하지 않습니다. 확장자·개수·크기는 항목에서 정하고, 게시판의 「첨부파일 사용」·첨부 개수와는 무관합니다. 목록 표시·검색·정렬에는 쓸 수 없습니다. 비회원은 비밀번호를 확인한 뒤 자기 글의 항목 파일을 지우고 바꿀 수 있습니다(일반 첨부는 지울 수 없습니다) |
| 열람 | 본문을 볼 수 있는 사람에게만 값이 나갑니다. 볼 수 없는 글은 값으로 검색되지 않고 정렬에서는 값 없는 글로 놓입니다 |
| 싣지 않는 곳 | 통합 검색, 최신글·인기글·새글 모음, RSS, 마이페이지 목록, 신고 사본, 알림, 활동 로그 |
| 복사·삭제 | 게시판을 복사하면 항목 설정만 복사됩니다. 항목을 지우면 글에 입력된 그 항목의 값도 지워집니다. 게시판 삭제는 항목과 값을 모두 지웁니다 |
| 보유기간 | 비회원 보유기간의 「익명화」는 값을 남기고(글 내용), 「삭제」는 글과 함께 지웁니다 |

- 글을 읽을 수 있는 모든 사람에게 보이는 값입니다. 연락처 같은 개인정보를 받는 자리로 쓰지 않습니다.
- 상품 문의처럼 서비스 계층이 만드는 글에는 필수 검사가 걸리지 않고 값 없이 저장됩니다. 검사는 글쓰기 요청(FormRequest)이 맡습니다.
- 권한은 게시판 설정과 같습니다. 조회 `sirsoft-board.boards.read`, 변경 `sirsoft-board.boards.update` 이고, 범위가 제한된 관리자는 자기 범위 밖 게시판의 항목을 볼 수 없습니다(404).

### 개인정보 보유기간 (`privacy_retention`)

모듈 환경설정의 「개인정보 보유기간」 탭(`?tab=privacy_retention`, 저장 `_tab=privacy_retention`)이 저장하는
전역 카테고리입니다(`config/settings/defaults.json`). 코어 개인정보 탭·쇼핑몰 보유기간 탭·gdpr 통지 탭처럼
개인정보 조치를 자기 탭에 둡니다.
게시판 하나가 아니라 **모든 게시판의 행**에 걸리므로 일괄 적용 대상이 아닙니다.

| 키 | 기본값 | 의미 |
|---|---|---|
| `enabled` | `false` | 보유기간 자동 파기 사용 여부 — 되돌릴 수 없는 파기라 기본 꺼짐 |
| `ip_retention_days` | `365` | 게시글·댓글 작성 IP 보유기간(일, 하한 1). 회원 글 포함 |
| `guest_retention_days` | `0` | 비회원 작성자 정보 보유기간(일). **0 = 비회원 축 미적용** |
| `guest_mode` | `anonymize` | 비회원 글 처리 방식 — `anonymize`(작성자명 `***` 치환) / `delete`(게시판 삭제 경로 + 행에 남은 개인정보·본문·첨부 파기) |

실행은 이 모듈이 하지 않습니다 — 코어 `privacy:process-retention`(매일)이
`core.privacy.retention_handlers` 로 등록된 두 핸들러 `sirsoft-board.ip`·`sirsoft-board.guest`
(`src/Privacy/`)를 부릅니다. 한계값은 `config/board.php` 의 `limits.privacy_*` 이고 서버 검증과
화면 입력이 같은 값을 읽습니다. 대상 건수는 `GET …/admin/settings/privacy-retention-preview`
(저장된 설정 기준, **꺼진 축도 센다** — 꺼짐은 `ip_enabled`·`guest_enabled` 로 구분, 비회원 기간 0 이면 비회원 건수 0)가
코어 커맨드의 `--dry-run` 과 같은 조건식으로 셉니다. 두 축의 건수는 토글 바로 아래 줄에 있고, 옆 「IP 대상 보기」·
「비회원 대상 보기」가 코어 공통 대상 명단 API(`GET /api/admin/privacy/retention-targets/sirsoft-board.ip` · `.guest`)를
무한 스크롤 모달로 엽니다(대상이 0건이어도 버튼은 보이고, 창은 빈 명단을 안내합니다) — 행은 제목(댓글이면 그 글의 제목)·작성자·게시판과 글/댓글 구분·작성일이고, 글의 **관리자
상세**(`/admin/board/{slug}/post/{id}`, 댓글은 그 글)를 새 탭으로 엽니다 — 대상에 휴지통 글이 들고, 사용자 화면은
삭제글을 게시판 관리자(사용자 권한)에게만 보여 주기 때문입니다. 명단은 제목만 싣고 본문·첨부는 싣지 않습니다(비밀글 게이트가 가리는 원문 밖). 권한은
`sirsoft-board.settings.read` + `sirsoft-board.boards.read` 가 모두 필요하고, 둘 다 적용 범위가 전체여야 합니다(범위를 좁혀 위임받은 관리자는 건수만 봅니다). 핸들러 계약 전체는 코어
[개인정보 보유기간 처리 가이드](../../../../docs/backend/privacy-retention.md)에 있습니다.

- **IP 축과 비회원 축의 기간을 따로 두는 이유**: IP 는 접속기록이라 안전성 확보조치 기준의 보관
  기간(1년, 대규모 2년)이 지나면 남길 근거가 없지만, 비회원 작성자명은 게시판 운영 맥락(답글·
  댓글의 대상)이라 운영자가 더 길게 둘 수 있어야 합니다.
- **삭제 모드가 행을 물리적으로 지우지 않는 이유**: 게시판 삭제 경로를 지나야 답글·댓글 연쇄,
  게시판 건수, 이커머스 문의 피벗이 리스너로 맞춰집니다. 그 뒤 행에 남은 작성자명·비밀번호·IP·
  제목·본문을 파기하고 첨부는 파일째 즉시 지우므로 개인정보가 남지 않습니다. 삭제 경로 중
  **항목별 `before_delete` 는 건너뜁니다** — 그 훅의 본인인증 정책은 무인 배치에 인증할 사람이
  없어, 켜지는 순간 법정 파기가 전부 멈춥니다(일괄 처리 경로와 같은 판단).
- **신고 로그 사본도 같은 행 처리 안에서 지웁니다**: 신고 로그가 복사해 둔 작성자명·제목·본문
  스냅샷을 행의 처리 표지(작성자명 `***`)보다 **먼저** 덮습니다. 순서가 반대면 스냅샷 쪽 실패가 그
  행을 다음 실행의 대상에서 영구히 빼 사본의 개인정보가 남습니다. 게시판 행이 사라진 고아 글·댓글은
  삭제 경로를 탈 수 없으므로 파기하면서 삭제 시각을 직접 찍습니다(찍지 않으면 매 실행 다시 잡힘).
- **탈퇴 회원 글은 대상이 아닙니다**: 표시 계층(`PostResource`·`CommentResource`·`BoardRepository`·
  `ResolvesScrapAuthorName`)이 이미 「탈퇴한 사용자」로 가리고, 회원 정보 파기는 코어 개인정보
  탭(탈퇴 회원 잔여 정보 2차 파기)이 담당합니다. 이 표시 판정은 `=== UserStatus::Withdrawn`
  단일 비교라 휴면(`dormant`) 회원에게는 영향이 없습니다.
- **운영자 사전 고지**: 켜기 전에 개인정보 처리방침에 보유기간과 파기 방법을 안내해야 합니다 —
  설정 카드 설명이 이를 적고 있습니다.
- **관리자 직권 실행**: 두 축의 대상 행(`ip_target_row` · `guest_target_row` — 이름 · 건수 · 대상 보기 · 결과 줄)에 있는
  「지금 실행」은 코어 직권 실행
  (`retention:sirsoft-board.ip` · `retention:sirsoft-board.guest`)입니다. 핸들러 등록만으로 코어가 대상을 만들므로
  별도 등록이 없고, 토글이 꺼져 있어도 저장된 기간·방식으로 `process(force: true)` 를 한 번 큐에서 돌립니다.
  권한은 두 축 모두 `sirsoft-board.settings.update` + `sirsoft-board.boards.update`(전체 범위). 확인 창은
  `_modal_privacy_run`, 상태 줄은 코어 상태 API(`privacyManualRuns`). 계약은 코어 가이드 「관리자 직권 실행」 절.
  확인 창의 실행 버튼은 `lockRepeatClick` 으로 첫 클릭 즉시 잠급니다 — 빠른 두 번째 클릭이 빈 실행을 한 번 더 접수해
  카드 결과를 「0건 처리」로 덮지 않도록(코어 확인 창과 같은 규칙).
<!-- @intent END -->

## 권한

<!-- @generated:permissions START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 카테고리 | 이름 | 액션 | 라우트 키 |
|---|---|---|---|
| `boards` | 게시판 관리 | `read`, `create`, `update`, `delete` | `board` |
| `board_groups` | 게시판 그룹 관리 | `read`, `create`, `update`, `delete` | `board_group` |
| `settings` | 환경설정 | `read`, `update` | - |
| `identity.policies` | 게시판 본인인증 정책 | `read`, `update` | - |
| `dashboard` | 게시판 대시보드 | `view` | - |
| `reports` | 게시판 신고 관리 | `view`, `manage` | - |
| `scraps` | 게시글 스크랩 관리 | `view`, `manage` | `scrap` |
| `new` | 새글 모음 관리 | `view`, `manage` | - |
| `reactions` | 게시글 반응 관리 | `view`, `manage` | `reaction` |
<!-- @generated:permissions END -->

<!-- @intent START -->
`identity.policies` 는 환경설정 「본인인증 정책」 탭의 권한입니다(7.1.0~) — 조회(`read`)가 없으면 탭에 「권한 없음」 안내가,
수정(`update`)이 없으면 읽기 전용 안내가 뜨고 추가·켜고 끄기·편집·삭제가 잠깁니다. 탭은 게시판 경로
(`/api/modules/sirsoft-board/admin/identity-policies`)를 쓰고, 그 경로는 같은 권한으로 403 을 내며 코어 정책 표에서
게시판 몫(`source_identifier = sirsoft-board`)만 다룹니다. 두 권한은 기본 관리자 역할(`admin`)에 기본으로 주어집니다.
운영자 정책의 대상이 게시판 지점(`sirsoft-board.` · `api.modules.sirsoft-board.`)인지 검사하는 것은 **추가할 때와 범위·대상을
바꿀 때만**입니다 — 켜고 끄기나 다른 칸 수정은 저장된 범위·대상과 값이 같으면 검사를 건너뜁니다. 7.0.x 에서 이 탭의 자유 입력으로
게시판 밖 대상을 겨눈 정책도 업데이트 뒤 켜고 끄기·수정이 되고(422 아님), 대상을 게시판 밖으로 새로 옮기는 것만 거절합니다.
코어 관리자 환경설정의 본인인증 정책 화면은 코어 권한(`core.admin.identity.policies.*`)으로 모든 출처의 정책을 다룹니다.

위 표는 **모듈 레벨** 권한(게시판 관리 자체를 다루는 관리자 권한)만 보여줍니다. 게시판 하나를
만들면 그 게시판 전용 권한이 `config/board.php` 의 `board_permission_definitions` 템플릿을
기반으로 추가 생성됩니다(admin.posts.read/write, posts.read-secret 등 — 게시판마다 독립적인
권한 묶음). 그 동적 권한은 이 표에 나타나지 않으며 `getDynamicPermissionIdentifiers()` 로만
전수를 확인할 수 있습니다.
`boards`/`scraps`/`reactions` 카테고리와 게시판별 `manager`·`admin.manage`·`posts.list`·`posts.read`·`comments.read`·
첨부 권한에는 `resource_route_key`/`owner_key` 가 붙어 있어 역할 화면에서 범위(전체·소유역할·본인만)를 고를 수 있습니다.
게시판 라우트는 `{slug}`·`{id}` 를 써서 코어 미들웨어의 범위 검사(라우트가 그 모델을 바인딩할 때만 동작)가 돌지 않으므로,
범위는 모두 코드 안에서 다시 판정합니다 — 게시판 관리 권한은 `ChecksBoardPermission`(게시판의 `created_by` 기준),
블라인드·복원·일괄은 `Support\BoardManageScope`, 글·댓글 읽기의 부가 경로(신고·스크랩·반응·최근글·인기글·검색·프로필)는
`Support\BoardReadScope`, 목록과 이전/다음 글은 저장소 쿼리 범위입니다. 이 강제 지점은 `Listeners\BoardScopeLedgerListener`
원장에 적혀 있고 감사 테스트(`tests/Feature/Security/BoardScopedRouteLedgerTest`)가 바인딩도 원장 등록도 없는 새 라우트와
낡은 원장을 잡습니다. 범위를 거는 새 라우트를 만들면 강제 코드와 원장 항목을 함께 더하세요. 신고 관리(`reports`) 권한에는 범위를 두지 않습니다 — 신고는 게시판을 가로지르는 운영 업무라 「본인만」의 뜻이 없고, 케이스 테이블에 신고자 컬럼도 없습니다. 권한 보유만으로 판정합니다.

`posts.read-secret`(비밀글 조회)·`admin.posts.read-secret` 의 범위는 비밀글 판정(`SecretContentGate`)이 글 작성자로
다시 판정합니다 — 「본인만」은 자기 글만, 「소유역할」은 글쓴이와 역할을 하나라도 함께 가진 회원의 글만 열고, 비회원 글은 두 범위
모두에서 닫힙니다. 모든 회원이 기본 `user` 역할을 가지므로 「소유역할」은 사실상 「회원이 쓴 글 전체(비회원 글 제외)」입니다.

게시판 동적 권한 중 `posts.write-notice`(공지 등록)는 **필드 설정 권한**입니다 — `posts.write` 를
통과한 사용자 중 글을 공지로 등록·해제할 수 있는 사람을 가립니다. 사용자·관리자 글 작성·수정 컨트롤러가
같은 판정(`ChecksBoardPermission::canSetNotice()` — 게시판 관리 권한 `admin.manage`/`manager` 또는 이 권한)을 쓰며, 폼 메타의
`user_abilities.can_write_notice` 가 같은 결과를 화면에 내려 줍니다(관리자 글 폼의 공지 체크박스도 이 값으로 잠금). 기본값은 `admin` 이고 게시판
생성 시 그 게시판의 관리자·스텝 역할이 자동 주입됩니다. 기존 설치본은 1.2.0 업그레이드 스텝이 기존
게시판의 권한 행과 저장된 기본 권한 설정(`basic_defaults.default_board_permissions`)을 함께 채웁니다
— 설정이 통째로 저장되는 구조라 기본값 병합만으로는 새 키가 들어가지 않기 때문입니다.

**목록 보기·글 읽기 분리와 답변·HTML 권한 (1.3.4)** — 「게시글 조회」 한 권한을 둘로 나누고 두 권한을 더해, 게시판 권한은 21개입니다.

| 키 | 이름 | 판정 |
|---|---|---|
| `posts.list` | 목록 보기 | 목록·검색 행(제목·작성자·날짜). 여러 게시판을 모으는 경로(새글 모음·최근글·통합 검색·RSS·사이트맵·메뉴)의 「게시판이 보이는가」도 이 키다 — `BoardReadGate::canList`·`filterListable` |
| `posts.read` | 글 읽기 | 상세·이전/다음·댓글 목록(`comments.read` 와 AND)·첨부 내려받기(`attachments.download` 와 AND)·본문 미리보기 — `canRead`·`canOpen`·`canReadBodyOf` |
| `posts.write-reply` | 답변글 작성 | `parent_id` 가 있는 저장·폼 데이터. 회원인 원글 작성자는 없어도 자기 글 묶음에 답변한다 — `canWriteReplyTo` |
| `posts.use-html` | HTML 사용 | `content_mode=html` 저장(없으면 422). 수정은 요청의 `content_mode` 를 먼저 보고, 보내지 않으면 저장된 글의 모드로 판정 — `canUseHtml` |

목록 보기만 있으면 목록 행의 `content_preview`·`thumbnail`·`extra_fields` 가 비고(첨부 표시·비밀글 처리는 그대로) 검색은 제목과 작성자로만 찾습니다.
기존 설치본은 1.3.4 업그레이드 스텝이 게시판 권한 행(역할·범위 그대로: `posts.list ← posts.read`, `posts.write-reply ← posts.write`,
`posts.use-html ← posts.write`)과 저장된 기본 권한 설정을 함께 채웁니다 — 업그레이드 직후 동작은 전과 같습니다. 범위(본인만·소유역할)가
붙은 `posts.list` 는 「본인 글만 목록」으로 걸립니다(원장 `BoardScopeLedgerListener`).
새 게시판의 기본 역할은 `posts.list`·`posts.read` 가 `admin`·`user`·`guest`, `posts.write-reply`·`posts.use-html` 이 `admin`·`user` 입니다(`config/settings/defaults.json`).
21개 전체 표, 경로별 목록/읽기 판정표, 원글 작성자 예외, 글 포함 복사와 알려진 한계는 [permissions.md](permissions.md)에 있습니다.

`posts.write-link`(링크 입력, 1.3.2)도 같은 모양의 필드 설정 권한입니다 — 게시판 「링크 사용」이 켜졌을 때 글에 링크를 넣을 수 있는 사람을
가립니다. 판정은 `ChecksBoardPermission::canWriteLink()`(게시판 관리 권한 또는 이 권한)이고 폼 메타의 `user_abilities.can_write_link` 가
같은 결과를 내려 줍니다. 기본값은 `admin`·`user` 이고(비회원은 스팸 경로라 운영자가 직접 줄 때만) 게시판 생성 시 그 게시판의 관리자·스텝
역할이 자동 주입됩니다. 기존 설치본은 1.3.2 업그레이드 스텝이 저장된 기본 권한 설정과 기존 게시판의 권한 행을 함께 채웁니다.
<!-- @intent END -->

## 메뉴

<!-- @generated:menus START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 구분 | slug | 이름 | URL | 하위 |
|---|---|---|---|---|
| 관리자 | `sirsoft-board` | 게시판 관리 | - | 7개 |
<!-- @generated:menus END -->

<!-- @intent START -->
정적 관리자 메뉴는 "게시판 관리" 3개 하위 메뉴(환경설정/목록/신고현황)뿐입니다. 게시판을
만들 때마다 생기는 `board-{slug}` 메뉴는 동적 메뉴라 이 표에 없으며
`getDynamicMenuSlugs()` 로 전수를 확인합니다. 방문자용 메뉴(사이트 상단 게시판 링크 등)는
이 모듈이 등록하지 않습니다 — 템플릿이 공개 API(`boards.board-menu`)를 호출해 직접 구성합니다.
<!-- @intent END -->

## 라우트

<!-- @generated:routes START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 종류 | 파일 | URL prefix |
|---|---|---|
| `api` | `src/routes/api.php` | `/api/modules/sirsoft-board/...` |
| `web` | `src/routes/web.php` | `/modules/sirsoft-board/...` |

확장 라우트는 **활성 상태인 확장의 것만** 등록됩니다. 라우트 정의를 바꾸면 라우트 캐시 재생성이 필요합니다.
<!-- @generated:routes END -->

<!-- @intent START -->
같은 `src/routes/api.php` 파일 안에 관리자 전용 그룹(`/admin/board/{slug}/...`, 권한 미들웨어)과
공개 그룹(`/boards/...`, `optional.sanctum`)이 함께 있습니다 — 파일을 분리하지 않은 것은
board 의 라우트가 20개 안팎으로 한 파일에서 관리 가능한 규모이기 때문입니다. 새 공개
엔드포인트를 추가할 때는 반드시 `optional.sanctum`(비회원도 접근 가능, 회원이면 컨텍스트
주입)을 쓰고 `auth:sanctum` 을 쓰지 않습니다 — 게시판 열람은 비회원에게도 열려 있어야 합니다.
<!-- @intent END -->

## 의존 관계

<!-- @generated:dependencies START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
**이 확장이 의존하는 확장**

없음 — 코어만으로 동작합니다.

**이 확장에 의존하는 확장** (이 확장을 비활성화하면 함께 영향을 받습니다)

없음.

**함께 쓰면 연동되는 확장** (manifest `integrations` — 없어도 이 확장은 동작합니다)

| 확장 | 유형 | 버전 제약 | 번들 |
|---|---|---|---|
| `sirsoft-ecommerce` | 모듈 | `*` | ✅ |

**이 확장과 연동하는 확장** (이 확장이 있으면 기능을 더합니다 — 이 확장의 화면·훅 이름을 바꿀 때 함께 확인)

| 확장 | 유형 | 요구 버전 |
|---|---|---|
| `sirsoft-ecommerce` | 모듈 | `*` |
| `sirsoft-hero_section` | 플러그인 | `>=1.3.0` |
| `sirsoft-message_bizppurio` | 플러그인 | `*` |
| `sirsoft-basic` | 템플릿 | `>=1.3.4` |
<!-- @generated:dependencies END -->

<!-- @intent START -->
이 모듈이 의존하는 확장이 "없음"인 것은 board 가 코어 훅·API 만으로 완결되도록 설계됐다는
뜻입니다. 반대로 이 모듈에 의존하는 쪽은 하나(템플릿)뿐이지만, 그보다 결합이 느슨한
**필터 훅 위임** 소비자(이커머스 문의)는 `dependencies` 로 선언되지 않습니다 — 이커머스는
board 를 자기 도메인으로 대체할 뿐 board API 계약에 실제로 묶여 있지 않기 때문입니다.
이 모듈의 공개 표면(라우트·API 응답 구조)을 바꿀 때는 `sirsoft-basic` 의 최소 버전 상향을
검토해야 합니다(§코어 AGENTS.md "확장 → 확장 동기화").
<!-- @intent END -->

## 최근 검색어 범위 (코어 7.1.5+)

`module.json` 의 `search_scopes` 로 최근 검색어 범위 `posts`(범위 id `sirsoft-board.posts`, 이름 「게시글 검색」 — 번역 키 `messages.search_history.scope_posts`, 보관 개수 10)를 선언합니다.
보관 기한은 선언하지 않아 기본값(기한 없음)입니다. 운영자는 코어 환경설정 > 개인정보 「최근 검색어」 카드에서 이 범위의 보관 개수·보관 기한을 고칩니다(설정이 선언값보다 우선).
모듈을 끄면 범위가 사라져 그 범위의 기록을 서버가 거부하고 엔진은 건너뜁니다. 고친 설정 값은 보존됩니다.
이 범위를 쓰는 검색창 연결(검색 이동 앞 `<record-search-keyword scope="sirsoft-board.posts" …/>` 또는 `G7Core.useSearchHistory('sirsoft-board.posts')`)은 템플릿 몫입니다.
형식 규칙: 코어 문서 「플러그인 개발 — 최근 검색어 범위(search_scopes)」.

### 게시판 설정 소항목 (1.3.2)

| 키 | 기본값 | 뜻 |
| --- | --- | --- |
| `comment_lock_modify_count` | `0` | 댓글이 이 수에 이르면 글쓴이가 글을 수정하지 못한다(0 = 제한 없음). 첨부 추가·본문 이미지 추가에도 같은 임계값이 걸린다 |
| `comment_lock_delete_count` | `0` | 댓글이 이 수에 이르면 글쓴이가 글을 삭제하지 못한다(0 = 제한 없음) |
| `reply_order` | `oldest` | 형제 답변의 정렬 방향. `newest` 면 원글 바로 아래에 최근 답변이 온다 |
| `use_list_view` | `false` | 글 보기 맨 아래(댓글 뒤)에 같은 게시판 목록을 한 쪽 건수만큼 보인다 |
| `use_signature` | `false` | 회원 글의 본문 아래에 작성자 서명을 보인다(회원 항목 `signature` 가 상위) |
| `content_tail` | `null` | 목록 맨 아래(쪽 번호 밑)에 보일 안내 글자(다국어) |
| `use_ip_view` | `false` | 일반 사용자에게도 작성 IP 일부를 보인다 |
| `ip_view_mask_octets` | `2` | 가릴 자리 수(1~3 — 코어 `IpAddress::mask()` 의 상한) |
| `ip_view_targets` | `["post","reply","comment"]` | IP 를 보일 자리 |
| `use_search` | `true` | 사이트 통합검색에 이 게시판 글을 포함한다 |
| `allow_post_template_choice` | `false` | 회원이 글을 쓸 때 양식을 골라 부를 수 있다(운영자는 늘 가능) |
| `show_relocation_history` | `false` | 글 보기에 이동·복사 기록(어디에서·언제·누가)을 방문자에게도 보인다(1.3.3). 게시판 관리 권한자에게는 늘 보인다 |

세 가지가 범위를 좁힙니다.

- **댓글 수 잠금**은 관리 권한자(`admin.manage`·사용자 `manager`)에게 걸리지 않습니다. 세는 값은 비정규화 컬럼
  `board_posts.comments_count` 라 추가 쿼리가 없고, 소프트 삭제된 댓글만 빠진 「살아 있는 댓글 전부」(대댓글·블라인드 댓글 포함)와 같습니다.
  판정은 `PostModifyGate` 한 자리에 있어 수정·삭제·첨부 추가·본문 이미지 추가·첨부 삭제·첨부 순서 변경 여섯 경로가 함께 덮이고,
  관리자 경로의 「본인 글」 분기도 같은 판정을 씁니다. **관리자 글 목록의 일괄 삭제는 이 잠금을 받지 않습니다** — 일괄 처리 세 라우트가
  `admin.manage` 를 요구해 도달하는 운영자가 모두 면제 대상이고, 단건으로는 지워지는 글이 일괄에서만 건너뛰면 규칙이 어긋납니다.
- **IP 표시**는 관리 권한자에게는 늘 원본입니다. 가리는 일은 코어 `IpAddress::mask()` 가 하고, 모듈은 그 결과의 `0` 자리를 `*` 로 바꿔
  「가려졌다」가 눈에 보이게만 합니다(`203.0.113.45` 는 뒤 두 자리가 0 으로 가려진 뒤 `203.0.*.*` 로 보입니다). 판정은 `BoardIpView` 한 자리를 `PostResource`·`CommentResource` 가 함께
  씁니다 — 종전에는 글과 댓글에 따로 있어 한쪽만 고치면 다른 쪽이 조용히 어긋났습니다. 처리 이력(`action_logs`)의 IP 는 종전처럼
  응답에서 빠집니다(마스킹도 넣지 않습니다).
- **통합검색 제외**는 `BoardService::getActiveBoardsForSearch()`(결과용)와 `getActiveBoardsListForFilter()`(검색 화면의 게시판 드롭다운)
  **두 메서드**에서 거릅니다. 저장소 `BoardRepository::getActiveBoardsList()` 는 건드리지 않습니다 — 그 메서드는 공개 프로필의 작성글
  목록과 공유되므로, 거기에 조건을 넣으면 통합검색과 무관한 화면이 조용히 바뀝니다. 게시판 안 검색·최근글·인기글 위젯·사이트맵은
  이 값과 무관하게 동작합니다.
