# 그누보드7 게시판 모듈 — 에이전트 가이드

> 이 문서는 이 모듈을 수정하는 에이전트·확장개발자를 위한 것입니다. 도입 검토·운영 관점은 [README.md](README.md) 를 보세요.

## TL;DR (5초 요약)

```text
1. 유형: 모듈 (sirsoft-board) — 게시판·게시글·댓글·신고·게시판별 알림설정 도메인. 관리자 CRUD + 공개 API 만 소유하고, 방문자 화면(목록/상세/글쓰기)은 템플릿이 그린다
2. 확장 방식: 발행 훅 167개(전량 action/filter, 사용자 조회 19곳의 before·filter_*_result·after, 목록 쿼리 확장·목록 캐시 축 포함) — 새 콘텐츠 타입 연동은 `EcommerceInquiryHookListener` 식 필터 훅 위임 패턴을 참고
3. 건드리면 안 되는 것: 비밀글 게이팅(`SecretContentGate`)을 우회하는 신규 조회 경로, `chunk()`(OFFSET) 로 삭제·갱신 순회, count 컬럼(posts_count 등) 직접 갱신
4. 작업 위치: `modules/_bundled/sirsoft-board` — 활성 디렉토리 직접 수정 금지
5. 반영: `php artisan module:update sirsoft-board --force`
```

## 1. 이 확장은 무엇인가

<!-- @intent START -->
게시판·게시글·댓글·신고·게시판별 알림설정을 소유하는 콘텐츠 도메인 모듈입니다. 운영자가
`/admin/boards`에서 게시판을 자유롭게 생성(게시판 유형 `basic`/`gallery`/`card` 선택, 비밀글·
답변형·트리거 기반 관리자 알림 등 게시판별 세부 설정)하면, 그 게시판마다 동적 권한
(`sirsoft-board.{slug}.*`)·역할(`{slug}.manager`/`{slug}.step`)·메뉴가 자동 생성됩니다 —
게시판 하나하나가 사실상 독립된 작은 확장처럼 자기 권한 체계를 갖습니다.

**소유 범위는 관리자 CRUD + 공개 API 까지입니다.** 방문자가 실제로 보는 목록/상세/글쓰기
화면은 이 모듈이 그리지 않습니다 — `resources/layouts/` 46개가 전부 `admin` 그룹인 것이
그 증거입니다. 공개 조회·작성은 `routes/api.php` 의 `boards.*` 라우트(비회원도 접근하는
`optional.sanctum`)로만 나가고, 그 API 를 소비해 실제 화면을 그리는 것은 템플릿(`sirsoft-basic`)
쪽 책임입니다. 그래서 이 모듈에 의존하는 확장은 지금 템플릿 하나뿐입니다 — 새 방문자 화면이
필요하면 이 모듈이 아니라 그 화면을 쓰는 템플릿/모듈 쪽에 레이아웃을 추가합니다.

**설계 원칙**: 게시판은 이커머스 문의·후기처럼 "게시판을 흉내 낸" 다른 도메인의 콘텐츠 저장소로도
쓰입니다. 그래서 이 모듈을 다른 도메인이 재사용하는 지점은 코드 결합이 아니라 **필터 훅
위임**(`EcommerceInquiryHookListener`)입니다 — 이커머스 모듈이 자기 문의 게시판을 만들 때
`sirsoft-board` 를 직접 `use` 하지 않고, board 쪽 흐름 중간에서 자기 로직으로 갈아끼웁니다.

**의도적으로 하지 않는 것**: 게시판 콘텐츠에 대한 실시간 브로드캐스트(WebSocket)는 제공하지
않습니다 — 알림은 전부 코어 `GenericNotification`(mail/database) 경유이며, 새로고침 없이
갱신되는 목록 같은 기능은 이 모듈의 범위 밖입니다. 또한 비밀글 판정은 이 모듈이 API 계층에서
전량 서버측으로 강제합니다(`SecretContentGate`, KVE-2026-1914) — 클라이언트가 비밀글 여부를
판단해 화면만 가리는 방식은 쓰지 않습니다.
<!-- @intent END -->

## 2. 디렉토리 지도

<!-- @generated:directory-map START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 경로 | 역할 | 수정 시 필요한 절차 |
|---|---|---|
| `module.json` | manifest (버전 SSoT) | version 변경 시 package.json·package-lock.json·composer.json 동기화 |
| `module.php` | 진입 클래스 (선언형 표면 SSoT) | 표면 변경 시 `ext:docgen` 재실행 + 코어 최소 버전 검토 |
| `src/Http/Controllers/` | 컨트롤러 | API 표면 변경 시 `api:docgen` 재실행 |
| `src/Http/Requests/` | FormRequest (검증 SSoT) | 검증 규칙은 Service 가 아니라 여기에 둔다 |
| `src/Http/Resources/` | API 리소스 | 목록 응답은 화면이 실제로 그리는 것만 싣는다 |
| `src/Services/` | 비즈니스 로직 | Repository 인터페이스 주입 (구체 클래스 금지) |
| `src/Repositories/` | 데이터 접근 | 목록 쿼리는 컬럼 프루닝·정렬 화이트리스트 확인 |
| `src/Models/` | Eloquent 모델 | 스키마 변경 시 마이그레이션 + 업그레이드 스텝 동반 |
| `src/Listeners/` | 훅 리스너 | Repository 경유 (Model·DB 파사드 직접 접근 금지) |
| `src/Enums/` | 상태·타입·분류 | 문자열 리터럴 대신 Enum 을 SSoT 로 둔다 |
| `src/routes/` | 라우트 | 모든 라우트에 `name()` 필수 |
| `src/lang/` | 백엔드 다국어 | ko·en 동시 반영 + 번들 ja 팩 동기화 |
| `database/migrations/` | 마이그레이션 | 한국어 comment + `down()` 필수, 기설치본은 업그레이드 스텝으로 백필 |
| `database/seeders/` | 시더 | composer autoload 등록 + `extension:update-autoload` |
| `upgrades/` | 업그레이드 스텝 | DB·설정 구조 변경 시 작성 (모듈/플러그인 전용) |
| `resources/layouts/` | 레이아웃 소스 `.g7.html` (짝 `.json` 은 굽기 산출. 컴포넌트 종류는 `data-type`, 컴파일은 템플릿과 무관) | `php artisan module:update sirsoft-board --force` (빌드 불필요) |
| `resources/routes/` | 라우트 → 레이아웃 매핑 (분할) | `php artisan module:update sirsoft-board --force` |
| `resources/js/` | 프론트 엔트리·핸들러 | `php artisan module:build` → `php artisan module:update sirsoft-board --force` |
| `resources/extensions/` | 다른 확장 레이아웃에 주입하는 조각 | `php artisan module:update sirsoft-board --force` |
| `editor-spec.json` | 레이아웃 편집기 스펙 | `php artisan module:update sirsoft-board --force` |
| `dist/` | 커밋되는 빌드 산출물 | `--production` 으로 재빌드 (sourceMappingURL 잔존 금지) |
| `config/` | 확장 config | 설정 기본값은 settings 스키마와 어긋나지 않게 |
| `tests/` | 테스트 | 변경 범위만 필터 실행 |
| `CHANGELOG.md` | 변경 이력 | 버전 상향 시 항목 추가 (미기재 시 버전 상향 불가) |
| `components.json` | 편집기 컴포넌트 선언 (레이아웃 작성자가 읽는 props 계약) | `php artisan module:update sirsoft-board --force` |
| `assets/icon.svg` | 확장 아이콘 (관리자 목록·설치 마법사 카드) | 정사각·100KB 이하·스크립트 없는 SVG — 교체 후 `php artisan module:update sirsoft-board --force` |
| `docs/` | 개발자 문서 | 표면 변경 시 `php artisan ext:docgen` 재실행 |
<!-- @generated:directory-map END -->

## 3. 핵심 흐름

<!-- @intent START -->
**게시판 생성**: `Admin\BoardController` → `StoreBoardRequest`(다국어 이름·slug 유일성·게시판
유형 검증) → `BoardService::createBoard()` → `BoardRepository` 로 `boards` 행 생성 후, 같은
트랜잭션 안에서 `BoardPermissionService`(동적 권한 3계층 생성) → 역할(manager/step) 생성 →
관리자 메뉴 등록까지 연쇄 실행됩니다. 이 연쇄 때문에 `getDynamicPermissionIdentifiers()` /
`getDynamicRoleIdentifiers()` / `getDynamicMenuSlugs()` 가 `boards` 테이블을 다시 조회해
전수를 재구성합니다 — 게시판 삭제·정리(clean-up) 시 "stale 판정"의 기준이 이 세 메서드입니다.

**게시판 권한·담당자 저장 → 권한 부여 상한**: 게시판 권한에 역할을 붙이거나 떼는 것
(`BoardPermissionService::assignRolesToPermission()` — 게시판 생성·수정·환경설정 일괄 적용이 모두
이 한 곳을 지난다)과 게시판 관리자·스텝 명단을 바꾸는 것(`BoardService::syncBoardRoleUsers()`),
신고 관리 권한의 역할 재할당(`syncModulePermissionRoles()`), 환경설정의 게시판 기본 권한 저장
(`assertDefaultBoardPermissionsChangeAllowed()` — 바뀌는 키를 기존 모든 게시판에서 가진 액터만)은 모두 **권한을 주는 조작**이라 코어
`PermissionEscalationGuard` 의 상한을 받습니다 — 액터가 그 권한을 전체 범위로 가졌을 때만 역할을
바꿀 수 있고, 명단은 그 역할이 담은 권한을 모두 가진 액터(슈퍼관리자·그 게시판의 기존 관리자)만
바꿉니다(KVE-2026-2367). 게시판을 새로 만들 때 설정 기본값이 정한 역할(기본 ACL)은 검사하지 않고
그 위에 얹는 역할만 판정하며, 바뀌지 않은 키·명단(관리자 폼의 평소 저장)은 검사하지 않습니다.
새로 만든 게시판의 관리자 명단이 생성자 본인 한 명뿐이면 명단 상한을 보지 않습니다(새 게시판의 관리자가
되는 것은 기존 게시판에 대한 상승이 아니다). 이때 스텝을 관리자보다 먼저 판정해, 방금 얻은 관리자 역할로
같은 요청의 스텝 지정이 통과하지 않게 합니다. 환경설정 「관리자·스텝 일괄 지정」의 「모든 게시판」은 역할을
줄 수 없는 게시판만 `not_grantable` 로 건너뛰고(고른 게시판은 403), 건너뛴 게시판의 명단은 그대로입니다.
바꿀 것이 없던 게시판(「제거」 인데 그 회원이 없거나 「추가」 인데 이미 있는 게시판)은 `unchanged_count` 로 따로 세어
`updated_count + skipped_count + unchanged_count` 가 대상 게시판 수와 맞습니다. 카드 결과 줄과 완료 메시지(`bulk_members_success`
의 `:unchanged`)가 이 수를 「변화 없음 N개」로 보입니다 — 응답 필드를 바꾸면 카드 결과 줄의 `unchanged=` 인자도 함께 맞춥니다.
관리자·스텝 역할 행이 없는(데이터 손상) 게시판은 `role_missing` 사유로 `skipped` 에 실어 카드 결과 줄에 보입니다(서버 로그 경고만으로는 운영자가 알 수 없다). 카드의 게시판 목록 조회가 403 이면 「권한 없음」, 그 밖의 실패면 「불러오지 못함」 이유를 보입니다(`boards_list` 의 error-handling 이 남기는 `_local.bulkMembersBoardsError`).
위반은 `PermissionEscalationException` → 403 이고, 게시판 생성·수정은 트랜잭션이라 같은 요청의
다른 변경(이름·앞선 키의 매핑·새 게시판 행)도 함께 되돌아갑니다.
환경설정의 일괄 적용 확인 창은 저장·적용이 실패(상한 403 포함)해도 창을 닫지 않고 방금 시도한
항목·게시판을 그대로 보여 주며, 거부 사유는 서버 메시지 토스트로 알립니다 — 실패 분기에서
`_global.bulkApplySnapshot` 을 비우면 창이 「0개 · 전체 게시판」을 안내하게 됩니다.

**게시글 작성 → 비밀글 게이팅**: `User\PostController` → `StorePostRequest`
(`sirsoft-board.post.store_validation_rules` 필터로 게시판별 커스텀 규칙 추가) →
`PostService::createPost()` (`before_create`→`filter_create_data`→`after_create` 훅 순서,
`sirsoft-board.post.user_create` IDV 정책 게이트 통과 후) → `PostRepository`. 조회 시에는
`PostResource` 가 `SecretContentGate` 로 비밀글 여부·열람 권한을 판정해 `content`/`title`/
`reply`/`attachments` 를 마스킹합니다 — 이 판정은 댓글 목록·첨부 다운로드에도 **개별
재적용**됩니다(부모 글에서 한 번 판정하고 끝나지 않음, KVE-2026-1914).

**게시글 열람 → 조회수**: `User\PostController::show()` 가 권한 판정을 통과한 열람만
`PostService::incrementViewCountOnce()` 로 셉니다. 1회 판정 키는 로그인 회원이면 회원 번호,
비로그인이면 IP 이고(API 는 세션이 없는 무상태 요청), 유효시간은 `spam_security.view_count_cache_ttl`
입니다. SEO 렌더러가 서버 자신에게 보내는 내부 호출(글 작성·수정 직후 캐시 재생성, 검색 봇 방문)은
코어 `App\Seo\SeoRenderRequest::matches()` 로 걸러 세지 않습니다 — 세면 글을 쓰자마자 조회수가
1 이 되고 서버 IP 키가 같은 IP 의 비로그인 방문을 「이미 봄」으로 막습니다.

**회원의 알림 수신 설정**: 알림 수신 여부 4칸(`notify_post_complete`, `notify_post_reply`, `notify_comment`,
`notify_reply_comment`)은 `module.php` 의 `getFields()` 가 회원 항목 집합(`core.user`)에 선언한 항목입니다
(예/아니오, `storage = handler`, `ui.group = notifications`, 가입 화면 표시는 기본 꺼짐). 코어가 가입, 관리자 추가,
관리자 수정, 내 정보 수정의 검증 규칙을 만들고, 회원 저장과 같은 트랜잭션에서 바뀐 칸만
`Fields\UserNotificationFieldHandler::write()` 로 넘깁니다. 값은 종전과 같이 `board_user_notification_settings` 의
회원별 한 행입니다. 요청에 실리지 않은 칸은 건드리지 않습니다. `UserNotificationSettingsListener` 는
`core.user.filter_resource_data` 만 구독해 회원 응답의 최상위 키에 값을 싣습니다. 화면은 템플릿의 회원 항목 공용
조각이 그리며 이 모듈은 회원 폼에 조각을 넣지 않습니다. 항목 이름과 안내 문구는 `src/lang/{언어}/fields.php` 에 있고
선언이 그 파일을 직접 읽습니다.

**그룹 접근 판정(1.3.3)**: 게시판이 접근 제한 그룹에 들어 있으면 읽기 판정은 `Support\BoardReadGate::can()` →
게시판 권한(`sirsoft-board.{slug}.posts.read` 등) **그리고** `Support\BoardGroupAccess::allows()`(명단 역할·회원) 둘 다를 본다.
최고 관리자·그룹 관리자(`sirsoft-board.groups.{slug}.admin` 역할)·게시판 관리자·스텝은 명단을 건너뛰고, 비회원은 제한 그룹을 통과하지 못한다.
게시판 하나를 보는 경로는 `EnsureBoardGroupAccess` 미들웨어가, 여러 게시판을 모으는 경로(게시판 모음·최근글·인기글·새글·검색·RSS·사이트맵·마이페이지)는
`BoardReadGate::filterReadable()`·`BoardGroupAccess::deniedBoardIds()` 가 막는다. 그룹 변경(제한·명단·소속)은 게시판마다 `sirsoft-board.permissions.read_roles_changed` 를 내 캐시·검색 색인이 따라온다.

**신고 접수 → 처리**: `User\ReportController` → `StoreReportRequest` → `ReportService::create()`
(`before_create`→`filter_create_data`→`after_create`) → 신고 접수 관리자 알림 발송. 관리자가
`Admin\ReportController` 에서 처리(블라인드/삭제/복원)하면 `ReportService` 가 대상 게시글/댓글
서비스(`PostService`/`CommentService`)를 호출해 실제 콘텐츠 상태를 바꾸고, 그 결과가
`report_action`/`post_action` 알림으로 원 작성자에게 통지됩니다. 신고 삭제·일괄 처리는
관리자 민감 작업 IDV 정책(`report.delete`/`report.bulk_action`)이 걸려 있습니다.
<!-- @intent END -->

## 4. 확장점

<!-- @generated:extension-points-summary START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 확장점 | 수 | 상세 |
|---|---|---|
| 발행 훅 | 199개 | [발행 훅](docs/extension-points.md#발행-훅) |
| 구독 훅 | 157개 | [구독 훅](docs/extension-points.md#구독-훅) |
| 훅 리스너 | 31개 | [훅 리스너](docs/extension-points.md#훅-리스너) |
| 레이아웃 확장 | 6개 | [레이아웃 확장](docs/extension-points.md#레이아웃-확장) |
| 미들웨어 | 6개 | [미들웨어](docs/extension-points.md#미들웨어) |
| 브로드캐스트 채널 | 0개 | [브로드캐스트 채널](docs/extension-points.md#브로드캐스트-채널) |
| 스케줄 | 3개 | [스케줄](docs/extension-points.md#스케줄) |
| 알림 정의 | 7개 | [알림 정의](docs/extension-points.md#알림-정의) |
<!-- @generated:extension-points-summary END -->

<!-- @intent START -->
발행 훅 167개는 전부 `action`/`filter` 이며 코어 브로드캐스트 채널은 쓰지 않습니다(구독 훅
목록의 이커머스 8개가 예로 보여주듯, **콘텐츠를 다른 도메인이 재사용하는 자리는 훅이지 상속이
아닙니다**). 새 게시판 세부 검증 규칙을 추가하려면 `board.store_validation_rules`/
`update_validation_rules` filter 를, 게시판 생성 후 부가 리소스를 함께 만들려면
`board.after_create` action 을 잡습니다. 게시글/댓글의 `before_*`→`filter_*_data`→`after_*`
3단 패턴은 전 도메인(board/comment/report/attachment)에 동일하게 반복되므로, 하나를 배우면
나머지에 그대로 적용됩니다. 훅 리스너 16개 중 `EcommerceInquiryHookListener` 는 이 모듈의
CRUD 흐름 자체를 **자기 도메인으로 대체**하는 가장 무거운 형태의 확장 사례입니다 — 새로운
"게시판을 흉내 낸 도메인"을 만들 때 참고할 선례입니다. 목록을 **좁히는** 확장은 결과 훅이 아니라
`post.list_query_extensions`(조건 함수 등록)와 그 짝인 `post.filter_list_cache_variant`(캐시 축)를 씁니다 —
게시판 저장소 인터페이스를 감싸지 않습니다([목록 쿼리 확장 훅](docs/extension-points.md#목록-쿼리-확장-훅-121)).
<!-- @intent END -->

## 5. 수정 시 동반 의무

- [ ] `_bundled` 에서만 수정하고 `php artisan module:update sirsoft-board --force` 로 반영
- [ ] manifest version 상향 시 `package.json` · `package-lock.json` · `composer.json` 동기화 + CHANGELOG 기재
- [ ] 스키마 변경 시 마이그레이션(한국어 comment + `down()`) + 기설치본 백필용 업그레이드 스텝
- [ ] 발행 훅 추가·이름 변경 시 `php artisan ext:docgen` 재실행 (구독하는 확장의 계약이 바뀝니다)
- [ ] API 표면 변경 시 `php artisan api:docgen --scope=module:sirsoft-board` 재실행 + `docs/api/**` 갱신
- [ ] 레이아웃은 `.g7.html` 을 고치고 `php artisan layout:decompile <경로> --sync` 로 짝 `.json` 을 다시 굽는다 (짝을 굽지 않으면 화면에 반영되지 않음) — 클래스를 새로 쓰지 않았으면 빌드 없이 update 만, 새 클래스(`board:` 유틸리티·`board-*`)를 쓰면 `module:build` 로 자기 CSS 를 다시 만든다(「화면 클래스 규약」)
- [ ] 직접 쓴 `<table>` 에는 휴대폰용 카드를 붙인다 — `<responsive on="mobile" class-merge="board-table-cards"/>` 와 칸마다 머리글과 같은 `data-label`. DataGrid 의 `responsiveBreakpoint` 를 0 으로 두지 않는다 ([표를 휴대폰에서 카드로](../../../docs/frontend/semantic-classes.md#표를-휴대폰에서-카드로))
- [ ] 다국어 키 추가 시 ko·en 동시 반영 + 번들 ja 언어팩 증분 동기화
- [ ] 회원 항목 선언(`getFields()`)을 바꿀 때는 `src/lang/{ko,en}/fields.php` 의 이름과 안내 문구, 값 핸들러(`Fields\UserNotificationFieldHandler::FIELD_KEYS`), 응답 리스너가 같은 키를 쓰는지 함께 확인한다. 알림 칸의 검증이나 저장을 `core.user.*` 훅 리스너에 다시 넣지 않는다(항목 엔진과 겹쳐 두 번 검증하고 두 번 저장한다)
- [ ] 다국어 값(JSON 다국어 컬럼·설정)을 표시용으로 고를 때는 `App\Support\LocalizedValue::pick($value)` — 요청 언어 → 사이트 기본 언어 → 영어 순(7.1.1, 공개 #148). `['ko']`·`config('app.fallback_locale')` 고정 대체는 강제 검사(`tests/Unit/I18n/MultilingualValueFallbackGuardTest.php`)가 막는다
- [ ] 화면에서 다국어 값을 고를 때는 레이아웃 `$localized(x)` · 핸들러 `G7Core.locale.pick(x)`(요청 언어 → 사이트 기본 언어 → 영어, engine-v1.81.0). `?.ko ??` 고정 대체는 강제 검사가 막는다. 언어 이름은 대문자 코드가 아니라 언어팩 이름(`appConfig.localeNames`)으로 보인다(공개 #148)
- [ ] 한국어 문구에 「이(가)」「(으)로」처럼 조사를 괄호로 남기거나 자리표시 바로 뒤에 조사를 붙이지 않는다(값의 받침에 따라 틀린 문장이 된다) — 「값이」「상태로」「에 대해」처럼 받침과 무관한 말로 잇는다. 새 FormRequest 에 `in`·`exists`·`required_with` 같은 규칙을 두면 칸별 문구를 주거나 `Concerns\ProvidesFallbackRuleMessages` 를 쓴다(코어 기본 문구는 조사 자리표시를 남긴다). 잠금: `tests/Unit/Lang/KoreanParticlePlaceholderTest.php`
- [ ] 검증 문구의 항목 이름 자리에 필드 키(`sort`, `board id`)가 보이지 않게 한다 — 새 요청 칸은 `attributes()` 로 이름을 주거나, 게시판 공용 이름 `validation.fallback_attributes`(ko·en·ja 팩 모두)에 더하고 요청에 `Concerns\ProvidesFallbackRuleMessages` 를 쓴다. 배열 항목(`키.*`)은 부모 칸 이름을 물려받는다. 잠금: `tests/Feature/ValidationAttributeNameTest.php`(게시판 요청 전부를 ko·en 으로 조립해 본다)
- [ ] 비밀글이 관여하는 새 조회 경로(댓글·첨부·검색 결과 등)를 추가할 때 `SecretContentGate` 재적용 (KVE-2026-1914 — 부모에서 한 번 판정하고 끝나지 않는다)
- [ ] 글 본문을 보이는 새 값(링크·첨부 설명처럼 작성자가 쓴 것)은 `Support\PostContentGate` 한 곳의 판정(삭제·블라인드·비밀)을 따르고, 게시판 검색·통합 검색·신고 사본·글 활동 로그·사이트맵·OG 메타에는 넣지 않는다 — 넣으면 비밀글 게이트 밖 경로로 샌다
- [ ] 글 추가 항목 값(`Fields\PostFields`)은 위 규칙의 유일한 예외로 **그 항목을 검색 대상으로 고른 게시판 안 검색**과 항목순 정렬만 허용한다. 둘 다 `Support\PostBodySearchScope` 로 볼 수 없는 글을 빼야 한다 — 응답에서 값을 가려도 검색에 걸리거나 정렬 자리가 값대로면 가린 값을 알아낼 수 있다(선택 항목은 놓인 묶음이 곧 값이다)
- [ ] 글이나 댓글에 딸린 테이블을 새로 만들면 영구 삭제(`PostService::purgePostsWithReplies`)·게시판 삭제(`BoardService::deleteBoard`)와 함께 **이동·복사**(`PostRelocationService`)에도 넣는다 — `board_id` 사본이 있으면 이동에서 따라 옮기고, 복사본이 가져가야 할 값이면 복제한다. 빠지면 옮긴 글의 자료가 옛 게시판에 남는다
- [ ] 글을 영구 삭제하는 경로를 만들거나 고치면 행을 지우기 전에 `PostFields::purgeMany()` 와 `GuestAuthorFields::purgeMany()` 를 부른다 — 항목 값 테이블은 글 번호로만 찾을 수 있어 행이 먼저 지워지면 주인 없는 값이 남는다
- [ ] 회원이 쓴 본문(게시판 글·답글·부모 글·검색 결과·카드 미리보기·리뷰)을 그리는 새 `HtmlContent`·본문 확장점(`html_content`) 자리를 만들면 `ugcLinks` 를 켠다 — 켠 자리만 외부 링크에 `nofollow ugc` 가 붙고 작성자 rel 이 무시된다. 운영자 본문(페이지 등)은 끈 채 둔다
- [ ] `boards`/`board_posts`/`board_comments` 의 count 컬럼(`posts_count`/`comments_count`/`replies_count`/`attachments_count`)은 훅 리스너(`*CountSyncListener`)가 갱신 — Service 에서 직접 증감 금지
- [ ] 게시판 삭제 시 `getDynamicPermissionIdentifiers()`/`getDynamicRoleIdentifiers()`/`getDynamicMenuSlugs()` 가 최신 상태를 반영하도록 동일 트랜잭션에서 정리 (module.php `uninstall()` 의 `chunkById` 패턴 참고 — OFFSET 순회로 삭제 금지)
- [ ] 레이아웃·컴포넌트·`data_source` 를 건드렸다면 [`docs/editor-spec.md`](docs/editor-spec.md) 의 동반 의무 표를 따라 `editor-spec.json` 을 함께 갱신 — 샘플이 없는 `data_source` 는 편집기 캔버스에서만 빈 화면이 되고 실제 화면은 정상이라 오류도 경고도 남지 않는다. 반영은 `php artisan module:update sirsoft-board --force`
- [ ] 개인정보 보유기간 핸들러(`src/Privacy/`)를 고칠 때는 건수(`preview()`)·대상 명단(`targets()`)·실행(`process()`)이 **같은 조건식**을 쓰는지, 명단 권한(`targetPermissions()` = 설정 읽기 + 게시판 관리 읽기)과 식별 최소 열(본문·첨부 제외)을 지키는지 확인 — 계약 전체는 [코어 개인정보 보유기간 처리 가이드](../../../docs/backend/privacy-retention.md)
- [ ] 새 `.g7.html` 을 만들었다면 저작 트랙 종료 게이트(`LayoutMarkup` PHPUnit 스위트)의 코퍼스 목록에 등재하고, 파일 헤더·데이터소스·모달·액션 블록 주석(S21, `docs/frontend/layout-markup.md` §10.5)을 채운다 — 굽기·왕복이 초록이어도 이 스위트만 미등재·미주석을 잡는다(2026-09-26 develop-7.1.0 1차 병합 판독: 게시판 개인정보 조치 창이 미등재·미주석으로 들어왔다).
- [ ] 게시판 이름·글 제목처럼 입력값을 그리는 관리자 화면 글은 넘침을 막는다 — 단추·배지와 같은 flex 줄의 글은 감싼 칸 `board:min-w-0` + 글 `board:min-w-0 board:wrap-anywhere`, 카드의 한 줄 요약(게시판 · 작성자 · 시각)은 `board:truncate`. `.admin_layout_root` 가 `overflow-hidden` 이라 문서 넘침은 늘 0 이므로 `#right_content_area` 초과분으로 잰다 (공개 #143)
- [ ] 수정 라우트와 등록 라우트가 한 레이아웃을 공유하는 폼(`admin_board_form`·`admin_board_post_form`)은 생성 조건 `init_actions` 에서 `form: null` 로 직전 레코드를 비우고, 생성 모드에서도 폼을 채우는 데이터소스(`boards` form-data·`form_data`)의 `initLocal` 은 `{"_merge":"replace","form":"{{data}}"}` 맵으로 둔다 — 문자열형 `initLocal` 은 엔진이 기존 form 과 깊은 병합해 직전 글의 id·게시판 다국어 이름이 등록 폼에 남는다(트러블슈팅 state-global 사례 7)
- [ ] 게시판 읽기·쓰기 판정을 새로 만들면 `Support\BoardReadGate` 를 쓴다(게시판 권한과 그룹 명단의 AND, 1.3.3). 사용자 `{slug}` 라우트에는 `EnsureBoardGroupAccess` 가 붙는다 — 미들웨어 대상(targets)에서 빠진 새 라우트는 원장 테스트(`tests/Feature/Security/BoardGroupGateLedgerTest.php`)가 막는다. 코어 `hasPermission` 에는 결과 필터 훅이 없어 그룹 명단은 이 게이트로만 반영된다. 관리자 쓰기의 그룹 능력(관리자 지정·명단·소속 그룹 변경)은 라우트의 `EnsureBoardGroupActorAbility:{능력}` 이 본다
- [ ] 글 제목 노출은 `BoardReadGate::canList`, 본문 노출은 `canRead`/`canReadBodyOf` 로 판정한다(1.3.3 목록 보기·글 읽기 분리). 게시판 권한 키를 더하면 능력 값 맵(`BoardResource` abilities)·업그레이드 백필(권한 행과 저장된 기본 권한)·`config/settings/defaults.json` 을 함께 고치고, 시험 기반 클래스의 업그레이드 비추기 규칙(`ModuleTestCase::SPLIT_MIRROR`)도 맞춘다
- [ ] 금지 키워드 판정은 코어 `App\Rules\ForbiddenWords::firstMatch()` 가 한다(`BlockedKeywordsRule` 은 게시판 문구만 입힌다, 코어 7.2.0) — 막는 기준을 바꾸려면 코어 규칙의 다른 호출처(회원 닉네임 금지어)까지 함께 본다. 게시판만 다르게 막아야 하면 이 규칙 안에서 따로 구현하지 말고 코어 규칙에 선택 인자를 더한다
- [ ] 사람이 입력했거나 바깥에서 받은 값(글 제목·본문·작성자 이름·신고 내용 등)을 화면에 그리는 바인딩은 `{{raw:…}}` 로 적는다 — 붙이지 않으면 값에 든 `$t:` 문구가 번역되어 원문과 다르게 보인다. 한 글자열에 이어 쓰지 말고 한 식으로 합친다 ([데이터 바인딩과 다국어](../../../docs/frontend/data-binding-i18n.md))

## 6. 금지 패턴

<!-- @intent START -->
| 금지 | 올바른 사용 | 이유 |
|---|---|---|
| 이 모듈이 올린 팔레트 엔트리(`editor-spec.json` 의 `componentPalette`)에 환경 게이트를 빼거나 실패용 기본값(`fallback`)을 남기기 | 모듈이 꺼지면 소스를 부르지 않도록 `if: "{{_global.activeModules?.includes('<모듈 id>') ?? true}}"` 를 **데이터소스와 `defaultNode` 양쪽**에 걸고, 실패용 기본값은 두지 않는다. `?? true` 는 표본 전역에 활성 목록이 없는 편집기 캔버스를 지킨다 | 운영자가 블록을 떨궈 놓는 경로는 레이아웃 선언과 별개다. 실패용 기본값이 남아 있으면 모듈이 꺼졌거나 API 가 404 를 낼 때 그 빈 목록이 「응답이 도착했는가」 판정을 통과해, 방문자 화면에 빈 문구만 든 상자가 그대로 서고 「아직 없다」와 「기능이 꺼졌다」가 같은 화면이 된다. 데이터소스만 가르면 목록만 비고 상자는 남으므로 노드에도 같은 조건이 필요하다. 템플릿 쪽 가드가 데이터소스 id 로 짝을 찾으므로, 레이아웃과 id 가 다른 선언은 그 짝 대조에 걸리지 않는다 |
| 상대 서명 URL(`temporarySignedRoute(..., absolute: false)`)을 그대로 응답에 싣기 | `AssetUrl::sitePath(URL::temporarySignedRoute(..., absolute: false))` | 상대 URL 생성은 요청의 마운트 접두사를 벗기므로 하위 폴더 설치에서 사이트 밖을 가리킨다. 서명은 접두사를 뺀 경로에 걸리고 검증(`hasValidSignature(absolute: false)`)도 접두사를 뺀 `Request::path()` 로 하므로, 서명된 값 밖에서 붙인 접두사는 서명을 깨지 않는다 |
| 비밀글 상세만 `SecretContentGate` 로 막고 댓글 목록·첨부 다운로드는 그대로 노출 | 댓글 목록은 부모 글 비밀 여부 확인 후 빈 배열, 첨부 서빙은 403 — 두 경로 모두 게이트 재적용 | 상세 API 하나만 막으면 같은 정보가 형제 엔드포인트로 새어나간다 (KVE-2026-1914) |
| 첨부 접근 URL 을 저장소 직접 URL(CDN)로 발급 | 게이트를 통과하는 다운로드 서빙 URL(`download_url`)을 돌려준다 | 직접 URL 은 비밀글·삭제글 확인이 걸린 서빙 경로를 통째로 우회한다 — 응답에서 감춰도 그 주소를 아는 쪽은 계속 열 수 있어 회수되지 않는다 |
| 게시글/댓글 삭제·복원 시 `posts_count`/`comments_count` 를 Service 에서 `increment()`/`decrement()` | 훅(`after_create`/`after_delete`/`after_restore`) 리스너의 count 동기화에 맡긴다 | 직접 증감은 훅 기반 동기화와 이중 집계되어 카운트가 어긋난다 |
| 게시판별 동적 권한/역할을 board 삭제와 별도 시점에 정리 | `BoardService` 삭제 흐름 안에서 즉시 정리(또는 stale cleanup 이 `getDynamicPermissionIdentifiers()` 로 정확히 판정하게 유지) | 정리가 늦으면 존재하지 않는 게시판의 권한이 역할에 남아 관리 화면에 유령 항목이 뜬다 |
| 새 콘텐츠 타입을 board 코드에 `if ($type === 'inquiry')` 로 직접 분기 | `EcommerceInquiryHookListener` 처럼 필터 훅으로 CRUD 를 위임 | board 코드가 알지 못하는 도메인이 늘어날수록 분기가 무한 증식한다 |
| 레이아웃 표현식에서 누산기에 멤버 대입 (`grouped[k] = []` · `.push()`) 하거나 rest 구조분해 (`const { a, ...rest } = obj`) 사용 | `map` / `filter` / `reduce(Object.assign)` / `Object.fromEntries` 로 누산 없이 구성 | 표현식 평가기가 그 구문을 거부해 **식 전체가 평가되지 않는다.** `iteration.source` 면 배열이 아니게 되어 그 목록이 통째로 렌더되지 않고, `apiCall` body 면 원문 문자열이 그대로 전송된다 — 둘 다 오류도 경고도 남지 않는다 (일괄 적용 확인 창에서 실제 발생) |
| 게시판 관리 권한(`manager`·`admin.manage`)을 `PermissionHelper::check()` 로 직접 판정 | `ChecksBoardPermission`(`hasBoardManagePermission`·`checkBoardPermission`) 을 거친다 | 보유만 보면 「본인이 만든 게시판만」 위임 관리자가 남의 게시판에서 관리자로 판정된다 — 게시판 라우트는 미들웨어 범위 검사가 돌지 않는다. 래칫 테스트가 0건을 고정한다 |
| 비밀글 하위 쓰기 중 답변(답글)만 `canWriteChild()` 로 판정 | 답변은 `SecretContentGate::canWriteReply()` — 부모의 모든 비밀 조상을 지금 열 수 있어야 한다 | 경로 규칙은 답변 작성자에게 조상 글을 열어 준다. 비밀글 아래 공개 답변에 외부인이 답변을 달 수 있으면 그 외부인이 비밀글을 본다. 댓글·신고는 앵커를 만들지 않아 `canWriteChild()` 그대로다 |
| 일괄 적용 대상 설정 키를 `sectionMap` 에만 추가 | 같은 키의 `bulk_apply.field_labels` 라벨을 ko/en(+번들 ja)에 함께 추가 | 라벨이 없으면 확인 창에 원시 다국어 키가 그대로 노출된다 |
| 게시판 권한(role_permissions)이나 게시판 관리자·스텝 명단을 바꾸는 새 경로를 `BoardPermissionService::assignRolesToPermission()`·`syncBoardRoleUsers()` 를 거치지 않고 직접 `attach`/`sync` | 기존 두 지점을 재사용하거나, 새 지점에서 `PermissionEscalationGuard`(권한은 `assertGrantWithinActorCeiling`, 역할 배정은 `assertRoleAssignmentWithinActorCeiling`)를 쓰기 전에 호출 | 한 경로만 상한을 걸면 나머지가 자기부여 우회로가 된다 — 권한 저장만 막았을 때 담당자 지정·일괄 적용이 같은 결과를 냈다 (KVE-2026-2367) |
| 요청의 `temp_key` 를 형식 검증 없이 임시 경로(`{slug}/temp/{temp_key}`)에 넣거나, 조회된 임시 첨부가 없는데도 그 디렉토리를 `deleteDirectory` | `ValidatesTempKey`(UUID 또는 7.0.x 화면 꼴 `temp_<숫자>_<36진수 소문자>` 만) + 현재 사용자가 올린 임시 첨부가 있을 때만 이동·정리 | `../../..` 같은 키가 정리 경로를 모듈 저장소 루트로 끌어올려 전 모듈 파일이 지워진다 (KVE-2026-2349 — 응답은 201 이라 드러나지 않았다) |
| 임시 첨부 조회·연결을 `board_id=0` + `temp_key` 만으로 쿼리하거나 번호 연결 소유를 `created_by` 하나로 판정 | `AttachmentRepository` 의 `whereBoardTemp`(이 게시판 `{slug}/temp/…`) + `findLinkableTempAttachmentIds`(회원=본인, 비회원=비회원 업로드 + 같은 임시 키), 업로드 응답의 `temp_key` | 다른 게시판 임시 첨부가 이어지고 파일까지 옮겨졌고, 비회원끼리 번호만으로 남의 임시 첨부를 가져갔다 |
| 기존 글에 붙이는 업로드(`post_id`)를 업로드 권한만으로 통과 | 같은 게시판 글(`PostService::getPost`) + `Support\PostModifyGate::allows(..., consume: false)`(사용자)·`admin.posts.write` 스코프(관리자) | 남의 글·다른 게시판 글에 파일이 붙었다. 비회원 글 검증 토큰은 저장(PUT)에서 다시 쓰므로 업로드가 소비하지 않는다 |
| 임시 첨부를 본경로로 옮긴 뒤 임시 디렉토리 정리(`deleteDirectory`)의 예외를 그대로 던지게 두기 | `AttachmentService::linkTempAttachmentsWithMove()` 처럼 정리만 `try/catch` 로 감싸 경고 로그(`게시판 임시 첨부 디렉토리 정리 실패`)를 남기고 연결 결과는 그대로 반환 | 정리는 부수 작업이다. 막 옮긴 대용량 파일을 운영체제가 잠시 붙잡고 있으면 디렉토리 순회가 lstat 오류를 던지고, 그 예외가 글 저장 전체를 「게시글 등록에 실패했습니다」(500)로 되돌려 파일은 본경로·DB 는 임시 경로를 가리키는 어긋남이 남았다. 정리에 실패해 남는 것은 빈 임시 디렉토리뿐이다 |
| 레이아웃·확장 조각의 메뉴·목록·제목 단추에 폭(`board:w-full`·`board:flex-1`)만 주고 가로 정렬을 지정하지 않기 | 왼쪽에 둘 단추는 `board:justify-start` 를 함께 둔다 | 템플릿 기본 단추가 가운데 정렬을 넣는다(사용자 `Button` 의 `justify-center` 병합, 관리자 `.button`) — 넓어진 단추의 글이 가운데로 간다 |
| 본문 미디어(`collection=content_media`)의 업로드·저장 동기화·영구 삭제를 게시판 코드에서 따로 구현하거나 행·파일을 직접 지우기 | 코어 본문 미디어 골격을 거친다 — `Services\ContentMedia\BoardContentMediaService`(업로드·동기화·`purgeRows`·`pruneStale`)와 어댑터 `BoardContentMediaStore`, 호출자 시그니처는 `PostContentMediaService`. 서빙 라우트 이름을 바꾸면 `BoardContentMediaStore::SERVE_ROUTE` 와 `BoardServiceProvider` 의 출처 등록(`ContentMediaRegistrar::register`)을 함께 맞춘다 | 골격을 건너뛰면 공용 훅 `core.content_media.*`(업로드·영구 삭제)가 발화하지 않아 그 훅을 구독한 플러그인이 게시판 미디어만 놓친다. 출처 등록이 빠지면 코어가 기본 출처 패턴을 두지 않으므로 본문의 동영상·오디오가 화면·봇 정화에서 지워진다 |
| 새 쿨다운·도배 방지 검사를 `has()` 로 확인하고 저장은 작성 성공 뒤 Service 에서 `put()` | `CooldownRule` 처럼 검증 시점에 같은 키를 `add()` 로 원자적으로 선점하고, 성공하면 Service 가 덮어쓰고 실패한 요청은 응답 뒤 반납한다 | 확인과 저장 사이에 들어온 동시 요청이 모두 검사를 통과해 쿨다운을 켠 게시판에 글이 여러 개 써졌다. 캐시 오류면 통과시킨다 — 도배 방지가 캐시 장애로 글쓰기 전체를 막으면 안 된다 |
| 블라인드·삭제 글의 열람 판정을 새 조회 경로에서 다시 구현(`is_blinded` 를 직접 보거나 관리 권한을 따로 판정) | `Support\PostContentGate`(`canViewBlinded`·`canViewDeleted`·`canViewBlindedAttachment`) 한 곳을 호출한다. 비밀글은 `SecretContentGate` | 사본이 늘면 한 곳을 고쳤을 때 나머지가 어긋난다 — 댓글 직렬화·첨부 서빙·마이페이지가 각자 사본을 들고 있어 숨긴 댓글이 원문째 노출됐다. 새 경로는 게이트만 쓴다 |
| 글·댓글 본문을 찾는 검색(`content LIKE`·본문 포함 FULLTEXT)을 열람 조건 없이 추가 | 서비스가 만든 `Support\PostBodySearchScope` 를 저장소에 넘겨 본문 절에만 건다(`whereReadable`·`whereReadableComment`). 게시판 목록은 필터 `body_search_scope`, 여러 게시판 목록은 `BoardService::myListBodySearchScope()`·`adminListBodySearchScope()` | 응답이 본문을 가려도 결과에 글이 나오는지만으로 본문을 한 글자씩 맞혀 볼 수 있다(KVE-2026-3719). 관리자 목록도 목록 조회 권한만으로는 비밀글을 볼 수 없으므로 같다 |
| 새글 모음 집계 테이블(`board_new`)에 상태(`status`·`deleted_at`·`is_secret`)를 복제하고 그 값으로 거르기 | 원본을 `whereHasMorph` + `EXISTS` 로 판정한다 (`BoardNewRepository::buildListQuery`) | 복제본은 상태 전이를 놓쳐 지운 글이 목록에 남는다. 또 상태 판정이 열람자에 따라 갈리면 같은 주소의 총 건수와 페이지 경계가 사람마다 달라져 쪽 나눔이 깨진다 — 그래서 상태로 빠지는 행은 작성자 본인·관리자에게도 빠진다 |
| RSS 피드 응답을 열람자 기준으로 만들기(로그인 사용자에게 더 많은 글을 싣기, 회원 전용 게시판 피드를 열어 주기) | `BoardService::guestReadableActiveBoards()` 로 **비회원 관점 고정**, 그 집합 밖은 404 | 피드는 인증 없이 열리는 주소이고 리더·프록시·CDN 이 캐시해 공유한다 — 열람자에 따라 본문이 달라지면 한 사람의 비밀글이 다른 방문자에게 배달된다. `<author>` 도 넣지 않는다(회원 메일 주소가 공개된다) |
| 편집기 capability 에 스타일 컨트롤(`styleControls` 의 `width` 등)을 선언하고 컴포넌트가 `style` prop 을 받지 않기 | `style?: React.CSSProperties` 를 선언하고 시각적 루트에 `style={style}` 로 내려 준다(`LatestPosts.tsx`). 표본(`editor-spec.json` 의 `sampleData`)에는 그 컴포넌트가 그리는 **모든 모양의 값**을 넣는다 — 썸네일을 쓰는 컴포넌트면 비밀글 아닌 행에 이미지가 실제로 들어 있어야 한다(비밀글 행은 비워 둔다) | `styleProp` 으로 적용되는 컨트롤은 그 prop 으로만 내려온다. 받지 않으면 운영자가 「폭」을 50%·75% 로 바꿔도 아무 일이 일어나지 않고 이유도 화면에 나오지 않는다 — 선언은 있고 동작은 없는 죽은 컨트롤이다. 표본이 전 행 비어 있으면 「형태 = 썸네일·카드」를 골라도 캔버스에 이미지가 한 장도 뜨지 않아 저장 전에 그 모양을 확인할 수 없다. 가드: `resources/js/__tests__/spec/paletteDefaultDataSource.test.ts` |
| 사이트맵 색인 경로를 새로 만들면서 비회원 읽기 판정을 빼기(게시판을 다시 켤 때 글을 통째로 다시 싣는 경로 포함) | `SupportBoardSitemapVisibility::readableByGuest()` 를 거친다 — 전수 재적재, 글 단위 색인, 게시판 단위 색인, 재활성 재색인이 모두 같은 판정을 쓴다 | 사이트맵은 비회원이 읽는다. 한 경로만 판정이 없어도 회원 전용 게시판의 글 주소(글 번호)가 사이트맵에 실린다 |
| 최신글 블록에서 날짜를 원시 시각(`created_at`)으로 그리기 | `created_at_formatted` 를 먼저 그리고 `created_at` 은 풍선말로 둔다(값이 없을 때만 대신 쓴다) | 원시 시각은 초 단위 절대시각이라 게시판 날짜 표기 설정을 따르지 않는다 |
| 폼·상세 화면의 「취소」「뒤로」에 인자 없는 `<navigate-back/>` 만 두기 | 돌아갈 목록을 `fallbackPath` 로 준다(`<navigate-back fallbackPath="/admin/users"/>`, 코어 7.2.3 엔진 engine-v1.102.0 — 낮은 코어는 인자를 무시하고 종전처럼 뒤로 간다) | 북마크·메일 링크·새 탭으로 바로 연 화면에는 앱 안 이전 화면이 없어 `history.back()` 이 사이트 밖(직전 사이트)이나 빈 탭으로 나간다(2026-12-18 실측 — 관리자 글 상세 403 → about:blank). 가드: 코어 `navigateBackFallback.layouts.test.ts`(번들 레이아웃의 모든 navigateBack) |
<!-- @intent END -->

## 7. 테스트 실행

<!-- @generated:test-commands START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 종류 | 개수 | 위치 |
|---|---|---|
| PHPUnit | 417개 | `modules/_bundled/sirsoft-board/tests` |
| Vitest | 151개 | `vitest.config.ts` |
| Playwright | 59개 | `tests/Playwright` |
| 시나리오 매니페스트 | 304개 | `tests/scenarios` |

기저 TestCase: `tests/ModuleTestCase.php` — 확장 테스트는 이 클래스를 상속합니다 (`Tests\TestCase` 직접 상속 금지).

```bash
# PHPUnit (변경 범위만) (Bash)
php vendor/bin/phpunit modules/_bundled/sirsoft-board/tests --filter='<대상클래스>'

# Vitest (확장 디렉토리에서) (PowerShell)
cd modules/_bundled/sirsoft-board && powershell -Command "npm run test:run -- <대상>"

# Playwright E2E (확장 디렉토리에서) (Bash)
cd modules/_bundled/sirsoft-board && npm run test:e2e -- specs/<대상>.spec.ts

```

무필터 전체 실행은 금지되어 있습니다 — 변경 범위에 걸리는 대상만 지정해 실행합니다.
<!-- @generated:test-commands END -->

### E2E 시드 커맨드

화면·API 로 만들 수 없거나(작성 시각·삭제된 행) 글 쿨다운에 막히는 전제는 시드 커맨드가 세운다. 모두 3중 가드(CLI · `G7_PLAYWRIGHT_BYPASS=1` · APP_DEBUG)를 거치고 `--teardown` 으로 되돌린다. 코어 쪽 책임 분리 표는 [docs/testing/e2e-testing.md](../../../docs/testing/e2e-testing.md) §4.

| 커맨드 | 세우는 전제 |
| --- | --- |
| `playwright:seed-board-posts --tag=<워커>` | 쪽당 2건·글 3건인 공개 게시판 `e2e-nav-{tag}` + 기본 `user` 역할 회원과 토큰(페이지 번호·게시글 행·글쓰기 링크 실측, 사용자 템플릿 `user-navigation-links.spec.ts`) |
| `playwright:seed-board-reaction` | 반응 화면의 세 상태 행·비활성 반응 유형 |
| `playwright:seed-board-retention` | 오래전에 쓴 비회원·회원 글(개인정보 보유기간 처리) |
| `playwright:seed-board-scrap` | 스크랩 화면의 세 상태 행 |

## 8. 문서 목차

<!-- @generated:docs-index START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 문서 | 내용 | 상태 |
|---|---|---|
| [docs/README.md](docs/README.md) | 문서 통합 목차와 실측 집계 | ✅ |
| [docs/architecture.md](docs/architecture.md) | 설계 의도·계층 지도·디렉토리 맵 | ✅ |
| [docs/extension-points.md](docs/extension-points.md) | 발행/구독 훅·미들웨어·채널·스케줄 | ✅ |
| [docs/data-model.md](docs/data-model.md) | 모델·소유 테이블·마이그레이션·Enum | ✅ |
| [docs/settings.md](docs/settings.md) | 설정 스키마·권한·메뉴·라우트·의존 관계 | ✅ |
| [docs/frontend.md](docs/frontend.md) | 레이아웃·액션 핸들러·전역 진입점·에셋 | ✅ |
| [docs/editor-spec.md](docs/editor-spec.md) | 레이아웃 편집기에 선언한 팔레트·컨트롤·샘플 데이터 | ✅ |
| [docs/api/](docs/api/README.md) | API 레퍼런스 (엔드포인트별 파라미터·응답 필드) | ✅ |
| [CHANGELOG.md](CHANGELOG.md) | 변경 이력 | ✅ |
<!-- @generated:docs-index END -->

## 화면 클래스 규약 — 이 모듈이 자기 CSS 를 싣는다

관리자 레이아웃과 `resources/extensions/` 조각(다른 패키지 화면 안에서 그려지는 회원 상세·회원 수정·대시보드·쇼핑몰 문의 게시판 설정)은 **템플릿 CSS 에 기대지 않는다.** 모든 클래스는 이
모듈 앞글자를 쓰고, 규칙은 이 모듈의 `dist/css/module.css` 에 실재한다(manifest `assets.css.namespace: board`).

1. **배치·색 유틸리티는 `board:` 접두 Tailwind 로 쓴다**(`board:flex board:dark:bg-gray-800`).
   Tailwind 는 이 모듈의 작성 도구일 뿐이고(preflight 없음), `resources/css/main.css` 맨 앞 생성 블록이
   `resources/{layouts,extensions,js}` 를 훑어 쓰인 클래스만 만든다. 새 클래스를 쓰면
   `php artisan module:build sirsoft-board --production` 으로 CSS 를 다시 만들고 update 한다 — 빌드하지 않으면
   그 스타일만 조용히 빠진다. 앞글자 없는 `flex` 를 쓰면 정적 검사가 막는다.
2. **템플릿 의미 클래스는 `board-*` 사본을 쓴다**(`board-btn`·`board-input`·`board-admin-card`).
   정의는 `resources/css/g7-extension.generated.css`(생성 파일, 손으로 고치지 않는다)의 가장 낮은 칸
   `@layer g7-extension` 에 있어 템플릿이 같은 이름을 덮을 수 있다. 템플릿 의미 클래스를 새로 가져오려면
   원래 이름으로 적은 뒤 `node scripts/extension-css/convert-layout-classes.mjs modules/_bundled/sirsoft-board` 를
   다시 돌린다(같은 입력이면 결과가 같다).
3. **이 모듈 고유의 호버·다크 짝과 의미 색은 손 CSS 다** — `resources/css/main.css` 의 생성 블록 아래.
   호버·다크 짝은 층 없이 두고, 의미 색 `board-tone-*` 는 `@layer g7-extension` 안에 둔다(색만 맡는다).
   템플릿 표지 `group` 대신 레이아웃은 `board:group`, 손 CSS 선택자는 `.board\:group` 을 쓴다.
4. **다크 모드는 `board:dark:` 변형이나 중립 표식(`[data-g7-color-scheme="dark"]`)으로 쓴다.** 템플릿 표지
   `.dark` 를 손 CSS 선택자에 쓰지 않는다.

정적 검사가 레이아웃·조각의 클래스 앞글자와 `dist/css` 실재를, CSS 선택자의 앞글자와 `.dark` 사용을 대조한다.
규약 전문은 `docs/extension/module-assets.md` 「확장 CSS 자기 공급 규약」이다.
