# 그누보드7 팝업 플러그인 — 에이전트 가이드

> 이 문서는 이 플러그인을 수정하는 에이전트·확장개발자를 위한 것입니다. 도입 검토·운영 관점은 [README.md](README.md) 를 보세요.

## TL;DR (5초 요약)

```text
1. 유형: 플러그인 (sirsoft-popup) — 사용자 화면 위에 덮는 공지·프로모션 팝업 레이어(등록·예약 노출·전역 표시 방식·캐러셀)
2. 확장 방식: 발행 훅(`sirsoft-popup.popup.*`·`sirsoft-popup.popup.filter_sanitize_config`)을 구독하거나, 템플릿이 오버라이드(템플릿 루트 기준 src/components/overrides/sirsoft-popup/PopupLayer.tsx)로 레이어를 대체한다
3. 건드리면 안 되는 것: 사용자 템플릿·GDPR 플러그인 수정(공통 확장점·계약 훅으로만 붙는다), 상태 컬럼 저장(조회 시점 SQL 판정), 경로 판정 규칙을 한쪽(PHP `RoutePath` / TS `popupVisibility`)만 고치기
4. 작업 위치: `plugins/_bundled/sirsoft-popup` — 활성 디렉토리 직접 수정 금지
5. 반영: `php artisan plugin:update sirsoft-popup --force`
```

## 1. 이 확장은 무엇인가

<!-- @intent START -->
운영자가 휴무·배송 지연·점검 공지나 기간 한정 프로모션을 개발자 도움 없이 등록하고 기간에 맞춰 자동 노출·종료하게 한다.

- **소유 구조**: 팝업 데이터·관리 화면·전역 표시 방식(플러그인 설정)·레이어 컴포넌트를 모두 이 플러그인이 가진다. 사용자 템플릿은 공통 확장점 `user_global_overlay` 만 열어 두면 되고 템플릿을 고치지 않는다(GDPR 쿠키 배너와 같은 방식).
- **노출 판정 분담**: 서버는 사용 여부·기간·노출 대상(손님/회원)만 거르고, 노출 페이지(경로 경계 하위 포함, `/` 는 홈만)·기기(폭 767px 이하 모바일)·「보지 않기」·이번 페이지에서 닫음은 브라우저가 거른다 — SPA 경로 이동마다 서버에 묻지 않고, 공개 응답을 대상·언어 단위로 캐시하기 위해서다.
- **상태는 저장하지 않는다**: 비활성 > 예약 > 종료 > 노출중을 조회 시점에 SQL 로 판정한다(히어로 섹션 플러그인과 같은 규칙, cron 없음, UTC 저장).
- **「보지 않기」**: 그때 레이어에 보이던 팝업 id 마다 만료를 쿠키 하나(`g7_popup_dismissed`)에 기록한다 — 그 뒤 새로 올린 팝업은 바로 뜬다. 쿠키 이름은 GDPR 계약 훅으로 필수 저장 항목에 등록한다(GDPR 은 고치지 않는다).
- **직접 작성형 본문**: 저장 때 HTMLPurifier(플러그인 composer 의존성)로 정화하고 출력 때 DOMPurify 로 한 번 더 거른다.
- **노출·클릭 성과**: 공개 팝업 응답은 방문자 공용 캐시라 서버가 노출을 셀 수 없다 — 레이어(`usePopupTracking`)가 열려 실제로 보인 팝업(마운트당 팝업별 1회)과 누른 링크를 `POST /track` 으로 알리고, `PopupTrackingService` 가 봇·SEO 렌더·비활성 팝업을 거른 뒤 클릭은 IP·브라우저 키로 `click_dedupe_minutes` 동안 1회로 묶어 `popup_metrics_daily`(팝업 × 사이트 날짜) 에 더한다. 관리자 조회는 `PopupMetricsService`. 팝업 삭제는 성과 행을 함께 지운다. 노출은 스크립트로 부풀릴 수 있고 throttle(분당 120회/IP)로만 막는다.
- **의도적으로 하지 않는 것**: 팝업별 위치·크기(표시 방식은 전역), 페이지명으로 노출 페이지 고르기, 관리자 메뉴 그룹, 소유자 범위(owner_key), 휴지통.
<!-- @intent END -->

## 2. 디렉토리 지도

<!-- @generated:directory-map START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 경로 | 역할 | 수정 시 필요한 절차 |
|---|---|---|
| `plugin.json` | manifest (버전 SSoT) | version 변경 시 package.json·package-lock.json·composer.json 동기화 |
| `plugin.php` | 진입 클래스 (선언형 표면 SSoT) | 표면 변경 시 `ext:docgen` 재실행 + 코어 최소 버전 검토 |
| `src/Http/Controllers/` | 컨트롤러 | API 표면 변경 시 `api:docgen` 재실행 |
| `src/Http/Requests/` | FormRequest (검증 SSoT) | 검증 규칙은 Service 가 아니라 여기에 둔다 |
| `src/Http/Resources/` | API 리소스 | 목록 응답은 화면이 실제로 그리는 것만 싣는다 |
| `src/Services/` | 비즈니스 로직 | Repository 인터페이스 주입 (구체 클래스 금지) |
| `src/Repositories/` | 데이터 접근 | 목록 쿼리는 컬럼 프루닝·정렬 화이트리스트 확인 |
| `src/Models/` | Eloquent 모델 | 스키마 변경 시 마이그레이션 + 업그레이드 스텝 동반 |
| `src/Listeners/` | 훅 리스너 | Repository 경유 (Model·DB 파사드 직접 접근 금지) |
| `src/Enums/` | 상태·타입·분류 | 문자열 리터럴 대신 Enum 을 SSoT 로 둔다 |
| `src/routes/` | 라우트 | 모든 라우트에 `name()` 필수 |
| `database/migrations/` | 마이그레이션 | 한국어 comment + `down()` 필수, 기설치본은 업그레이드 스텝으로 백필 |
| `resources/layouts/` | 레이아웃 소스 `.g7.html` (짝 `.json` 은 굽기 산출. 컴포넌트 종류는 `data-type`, 컴파일은 템플릿과 무관) | `php artisan plugin:update sirsoft-popup --force` (빌드 불필요) |
| `resources/routes.json` | 라우트 → 레이아웃 매핑 | `php artisan plugin:update sirsoft-popup --force` |
| `resources/js/` | 프론트 엔트리·핸들러 | `php artisan plugin:build` → `php artisan plugin:update sirsoft-popup --force` |
| `resources/extensions/` | 다른 확장 레이아웃에 주입하는 조각 | `php artisan plugin:update sirsoft-popup --force` |
| `editor-spec.json` | 레이아웃 편집기 스펙 | `php artisan plugin:update sirsoft-popup --force` |
| `dist/` | 커밋되는 빌드 산출물 | `--production` 으로 재빌드 (sourceMappingURL 잔존 금지) |
| `config/` | 확장 config | 설정 기본값은 settings 스키마와 어긋나지 않게 |
| `tests/` | 테스트 | 변경 범위만 필터 실행 |
| `CHANGELOG.md` | 변경 이력 | 버전 상향 시 항목 추가 (미기재 시 버전 상향 불가) |
| `components.json` | 편집기 컴포넌트 선언 (레이아웃 작성자가 읽는 props 계약) | `php artisan plugin:update sirsoft-popup --force` |
| `assets/icon.svg` | 확장 아이콘 (관리자 목록·설치 마법사 카드) | 정사각·100KB 이하·스크립트 없는 SVG — 교체 후 `php artisan plugin:update sirsoft-popup --force` |
| `docs/` | 개발자 문서 | 표면 변경 시 `php artisan ext:docgen` 재실행 |
| `lang/` | 다국어 | 키 추가 시 ko·en 동시 반영 + 번들 ja 팩 동기화 |
<!-- @generated:directory-map END -->

## 3. 핵심 흐름

<!-- @intent START -->
- **등록**: `PopupController::store` → `StorePopupRequest`(유형별 필수·경로 정규화·기간 UTC 변환) → `PopupService::create`(before → filter → 트랜잭션: 맨 뒤 순서·본문 정화·임시 묶음 이미지 연결 → after) → `PopupRepository::create` → `Popup`. after 훅을 `PopupActivityLogListener`(활동 로그)·`PopupCacheListener`(공개 캐시 비우기)가 받는다.
- **사용자 화면**: 주입 조각 `resources/extensions/popup_layer` 의 data-source → `Public\PopupController::index`(봇이면 빈 목록) → `PublicPopupService::forRequest`(대상·언어 캐시, 꺼낼 때 기간 재판정) → `PopupRepository::exposureCandidates` → 브라우저 `PopupLayer` 가 `route.path`·폭·쿠키로 거른 뒤 캐러셀로 그린다.
- **복사**: `PopupController::bulkCopy` → `PopupIdsRequest` → `PopupService::bulkCopy`(건마다 트랜잭션: 비활성·맨 뒤·제목 접미 + `PopupImageService::duplicate` 로 파일 복제, 실패한 건만 되돌림) → after_bulk_copy.
- **이미지 업로드**: `PopupImageController::store` → `PopupImageUploadRequest` → `PopupImageService::upload`(파일 쓰기 → 임시 묶음 행). 저장소 false·예외 또는 저장 후 조회·행 생성이 실패하면 새 파일 정리를 시도하고 실패분은 `PendingImageFiles` 로컬 대장에 남겨 기존 정리 명령으로 재시도한다. 실패는 `PopupImageUploadException` → 500 `messages.image.upload_failed`. 복제(`duplicate`)도 저장·행 생성 실패를 같은 대장으로 추적하며, 호출자 트랜잭션이 되돌려진 파일도 다시 정리한다.
- **이미지 위 글 상자**: 등록·수정 화면의 `PopupOverlayEditor` 가 `_local.form.overlays` 를 고치고 저장 본문에 실린다 → `PopupFieldRules`(기기별 상자 규칙, 글 태그 제거, `Support\Overlays::normalize` 로 자리수 고정) → `PopupService`(직접 작성형이면 null, 이미지를 붙인 뒤 모바일 이미지가 없으면 `mobile` 을 비움 — `replaceOverlays` 는 세대 번호를 올리지 않는다) → `PublicPopupPresenter`(글을 요청 언어로 고른 문자열로, 빈 상자 빼기, 모바일 배치는 모바일 이미지가 있을 때만) → `PopupContent` 의 `ImageFrame`(이미지 표시 사각형 기준 %).
- **수정의 다국어 값**: `UpdatePopupRequest` 는 언어팩을 꺼서 지원 목록에서 빠진 언어의 **저장된** 번역을 검증에서 빼 두었다가 저장된 값으로 되돌려 넣는다(보내도 막지 않고 빼도 지우지 않음). 글 상자 글은 같은 `id` 상자에만 되돌린다. 등록과 새 지원 밖 언어는 `strictLocales` 로 422. 본문은 `SanitizedBodyNotEmpty` 가 저장 때와 같은 정화기로 미리 걸러, 정화 뒤 표시할 텍스트·이미지가 없는 언어가 있으면(빈 문단·NBSP 포함) 422.
<!-- @intent END -->

## 4. 확장점

<!-- @generated:extension-points-summary START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 확장점 | 수 | 상세 |
|---|---|---|
| 발행 훅 | 29개 | [발행 훅](docs/extension-points.md#발행-훅) |
| 구독 훅 | 25개 | [구독 훅](docs/extension-points.md#구독-훅) |
| 훅 리스너 | 7개 | [훅 리스너](docs/extension-points.md#훅-리스너) |
| 레이아웃 확장 | 1개 | [레이아웃 확장](docs/extension-points.md#레이아웃-확장) |
| 미들웨어 | 0개 | [미들웨어](docs/extension-points.md#미들웨어) |
| 브로드캐스트 채널 | 0개 | [브로드캐스트 채널](docs/extension-points.md#브로드캐스트-채널) |
| 스케줄 | 1개 | [스케줄](docs/extension-points.md#스케줄) |
| 알림 정의 | 0개 | [알림 정의](docs/extension-points.md#알림-정의) |
<!-- @generated:extension-points-summary END -->

<!-- @intent START -->
- 노출 후보를 더하거나 빼려면 `sirsoft-popup.popup.filter_public_list_result`(filter, 인자 `$popups, $context` — `user`·`locale`).
- 본문 정화 허용 목록을 바꾸려면 `sirsoft-popup.popup.filter_sanitize_config`(filter, HTMLPurifier 설정 키 → 값).
- 등록·수정 값·검증 규칙은 `sirsoft-popup.popup.filter_create_data`·`filter_update_data`·`store_validation_rules`·`update_validation_rules`.
- 레이어 모양을 템플릿에 맞추려면 템플릿이 `PopupLayer` 를 오버라이드한다 — props 계약은 [docs/extension-points.md](docs/extension-points.md).
<!-- @intent END -->

## 5. 수정 시 동반 의무

- [ ] `_bundled` 에서만 수정하고 `php artisan plugin:update sirsoft-popup --force` 로 반영
- [ ] manifest version 상향 시 `package.json` · `package-lock.json` · `composer.json` 동기화 + CHANGELOG 기재
- [ ] 스키마 변경 시 마이그레이션(한국어 comment + `down()`) + 기설치본 백필용 업그레이드 스텝
- [ ] 발행 훅 추가·이름 변경 시 `php artisan ext:docgen` 재실행 (구독하는 확장의 계약이 바뀝니다)
- [ ] API 표면 변경 시 `php artisan api:docgen --scope=plugin:sirsoft-popup` 재실행 + `docs/api/**` 갱신
- [ ] 레이아웃은 `.g7.html` 을 고치고 `php artisan layout:decompile <경로> --sync` 로 짝 `.json` 을 다시 굽는다 (짝을 굽지 않으면 화면에 반영되지 않음) — 새 클래스는 `gpp:…`(접두 Tailwind)·`g7pp-…`(자기 손 CSS)로만 쓰고 플러그인을 다시 빌드한다 — 템플릿 클래스를 그대로 쓰면 audit `extension-class-self-contained` 가 막는다(변환기 `scripts/extension-css/convert-layout-classes.mjs` 가 템플릿 클래스를 옮겨 준다)
- [ ] 사람이 입력한 값을 화면에 그리는 바인딩은 `{{raw:…}}` 로 적는다. 목록의 검색 입력칸도 같다 — 붙이지 않으면 값에 든 `$t:` 문구가 번역되어 친 글자와 다르게 보인다.
- [ ] TSX/TS 변경 시 `--production` 재빌드 후 `dist/` 커밋 (sourceMappingURL 잔존 금지)
- [ ] 다국어 키 추가 시 ko·en 동시 반영 + 번들 ja 언어팩 증분 동기화
- [ ] 경로 판정을 바꾸면 PHP `Support/RoutePath` 와 TS `resources/js/lib/popupVisibility.ts` 를 함께 바꾸고 양쪽 표본 테스트(`RoutePathTest`·`popupVisibility.test.ts`)를 같이 고친다
- [ ] 「보지 않기」 쿠키 이름은 `Plugin::DISMISS_COOKIE` 와 `resources/js/lib/dismissCookie.ts` 가 같아야 한다(GDPR 필수 저장 등록 이름)
- [ ] `composer.json` 을 바꾸면 `php artisan plugin:vendor-bundle sirsoft-popup` 으로 vendor 번들을 다시 만든다

## 6. 금지 패턴

<!-- @intent START -->
| ❌ 금지 | ✅ 올바른 사용 |
|--------|---------------|
| 상태(노출중·예약…)를 컬럼에 저장하거나 목록을 받은 뒤 PHP 로 상태를 거름 | `PopupRepository::applyStatusFilter`·`applyStatusSort` 한 곳의 SQL 판정(쪽 수가 맞는다) |
| 공개 API 요청에 현재 경로를 넣어 서버가 경로를 거름 | 경로·기기·「보지 않기」는 `PopupLayer` 가 거른다 — 공개 응답은 대상·언어 단위 캐시 |
| 링크 팝업에서 `<a>` 안에 단추·스크롤 영역을 넣음 | 이미지 위를 덮는 빈 `<a>` + 그 바깥 형제로 넘김 단추·컨트롤 캡슐 |
| 직접 작성형 본문을 정화 없이 저장·출력 | 저장 때 `PopupHtmlSanitizer`, 출력 때 DOMPurify |
| GDPR 플러그인 코드를 참조해 쿠키를 등록 | 계약 훅 `sirsoft-gdpr.necessary_storage.filter_provided_keys` 에 이름만 더한다 |
| 스토리지에 파일을 쓴 뒤 행 저장 실패를 그대로 던짐 | 실패하면 새 파일만 정리를 시도하고, 실패분은 `PendingImageFiles` 대장을 기존 정리 명령이 다시 확인한다(`PopupImageService::upload`·`duplicate`) |
| 수정 요청에 지원 밖 언어 키가 있다고 422 | 저장된 번역이면 보존(`UpdatePopupRequest`) — 언어팩을 끄는 순간 그 언어로 쓴 팝업을 고칠 수 없게 된다 |

| 금지 | 올바른 사용 | 이유 |
|---|---|---|
| 레이어 폭 판정에 `window.matchMedia`·`<picture media>`, 부품(TSX) 배치에 Tailwind 폭 접두(`gpp:sm:` 등) | `resources/js/support/viewportWidth.ts` 의 `useViewportWidth()` — `G7Core.useResponsive()` 폭(없을 때만 `window.innerWidth`). 이미지는 레이어가 판정한 기기로 `src` 를 고르고, 편집기 칸 배치도 이 폭으로 클래스를 고른다(`SM_MIN_WIDTH` 640) | 경계 폭 1px 어긋남과 편집기·관리자 미리보기(창이 넓다)에서 기기가 갈린다 |
| `PopupLayer`·`PopupPreview` 를 템플릿 basic 컴포넌트(`Div`·`Button`)로 옮김 | 이 두 컴포넌트와 이미지 프레임(`lib/ImageFrame`), 편집기 캔버스(`PopupOverlayEditor` 의 `.g7pp-ov-editor__canvas` 안)만 HTML 태그 + `g7pp-` 소유 CSS(**예외**). 관리 화면 조각(`PopupConflictResolver`·`PopupPeriodHint`·편집기 옆 패널)은 basic 컴포넌트 | 레이어는 어떤 사용자 템플릿에 붙어도 같은 모양·같은 접근성 구조(dialog·포커스 가둠)여야 하고, 템플릿마다 basic 컴포넌트의 클래스·마크업이 다르다 |
| 미리보기 틀 안 높이를 `100%`·`vh` 로 잼 | 틀이 넘긴 `--g7pp-frame-h` 로 잰다(`.g7pp-root--preview` 규칙) | 대화상자 높이가 정해져 있지 않아 `100%` 는 풀리지 않고 본문이 0px 로 접힌다. `vh` 는 관리자 창 기준이다 |
| 레이어 문구에 한국어 대체 문구를 박음 | `resources/js/support/editor.ts` 의 `translate()`(전체 키) — 번역이 없으면 키가 보인다 | 번역 누락이 한국어로 가려지면 다른 언어 방문자에게만 드러난다 |
| 넘김 컨트롤(점·「n / N」·일시정지)을 본문과 하단 바 사이 별도 띠로 두거나, 점 줄을 줄바꿈시킴 | 본문 안 아래 가운데에 겹친 캡슐(`.g7pp-pager`, 덮는 링크보다 위 층) — 한 줄에 들어갈 개수(`dotLimit`: PC 8·휴대폰 5·좁은 창은 그 폭만큼)를 넘으면 점 대신 숫자. 캡슐·화살표 위 누름은 본문 끌기에서 뺀다(`onPointerDown`) | 띠는 그만큼 창을 길게 만들어 헤더·쿠키 배너 사이 자리를 먹고, 줄바꿈된 점은 캡슐을 본문 밖으로 밀어낸다. 겹친 컨트롤 위에서 끌기·링크가 시작되면 점을 누르려다 장이 넘어가거나 링크로 간다 |
| 장 전환에 모든 장을 한 줄로 놓은 트랙을 되감거나, 외부 슬라이더 라이브러리(Swiper 등)를 싣음 | 현재 장 + 들어올 옆 장 하나만 ±100% 자리에 두고 `transform` 으로 옮긴다(`PopupLayer` 의 `moveTo`·끌기 처리) | 끝 → 처음이 N장을 거꾸로 되감는 움직임이 된다. 같은 페이지의 다른 확장(히어로 섹션 등)이 자기 번들에 슬라이더 라이브러리를 이미 실어 두 번 받게 된다 |
| 끌기 영역에서 올라온 `lostpointercapture` 로 끌기를 끝냄 | 영역 자신이 포인터를 잃었을 때(`event.target === event.currentTarget`)만 끝낸다 | 터치는 브라우저가 누른 자식에 포인터를 잡아 두므로, 영역이 넘겨받는 순간 자식의 `lostpointercapture` 가 올라와 휴대폰에서만 끌기가 끊긴다 |
| 창 옮기기(하단 바)에서 누를 때 바가 포인터를 잡거나, 움직임·놓음을 바의 핸들러로만 받음 | 누른 뒤 움직임·놓음은 `window` 에서 받고, 8px 문턱을 넘긴 뒤에 바가 포인터를 잡는다. 끌었으면 그 동작의 click 하나를 바의 캡처 단계에서 막는다 | 누를 때 잡으면 click 대상이 바로 바뀌어 「닫기」·「보지 않기」가 눌리지 않는다. 마우스는 누른 요소가 포인터를 잡지 않으므로 빠르게 끌면 첫 움직임이 바(52px) 밖에서 와 창이 따라오지 않는다 |
| 글 상자를 칸(`.g7pp-media`)이나 창 기준 % 로 놓거나 글자 크기를 `px`·`vw` 로 줌, 또는 상자가 누름을 받게 함 | 이미지 프레임(`.g7pp-media__frame`, 이미지 비율의 `contain` 사각형) 기준 % 와 프레임 폭 단위(`cqw`). 상자는 `pointer-events: none`. 레이어·미리보기·편집기가 같은 `ImageFrame`·`overlayStyle` 을 쓴다 | 칸 기준이면 이미지 비율과 칸 비율이 다를 때 여백만큼 글이 이미지에서 어긋나고, 창 기준 크기는 미리보기 축소·휴대폰에서 이미지보다 커진다. 상자가 누름을 받으면 덮는 링크·장 끌기가 상자 위에서 끊긴다 |
| 창 자리(헤더·배너 사이) 재조정을 `resize` 이벤트에서만 함 | 엔진 폭(`G7Core.useResponsive()`)이 바뀐 렌더에서도 다시 맞춘다 | 엔진은 폭 변화를 150ms 늦춰 알리고 템플릿은 그때 폭에 맞는 헤더를 다시 그린다 — `resize` 순간에 재면 좁은 화면 → 넓은 화면에서 헤더를 0 으로 재어 창 위쪽이 헤더 밑에 깔린다 |
| 운영자가 넣은 링크 주소(`link_url`)를 그대로 `href` 에 넣기 | `resources/js/apiUrl.ts` 의 `sitePath()` 로 사이트 마운트 접두사를 붙인다(멱등, 바깥 주소는 그대로). 엔진 `navigate` 에는 접두사 없는 경로를 넘긴다 | 하위 폴더 설치(`https://host/g7/`)에서 새 탭·가운데 단추로 연 링크가 사이트 밖으로 간다. `apiUrl.ts` 는 번들 확장 공통 바이트 동일 사본이다 |
| 이미지 주소(`/api/plugins/…/images/{hash}`)를 접두사 없이 조립하거나 응답 값을 그대로 `src` 에 넣기 | 서버는 `PopupImage::publicUrl()` 이 `AssetUrl::sitePath()` 로 붙이고, `ImageFrame` 은 받은 주소를 `sitePath()` 로 한 번 더 맞춘다(멱등) | 하위 폴더 설치에서 팝업 이미지가 사이트 밖을 불러 깨진다. 접두사 없이 담긴 공개 캐시도 화면에서 맞춰진다 |
| 공개 이미지 응답을 서비스가 만든 스트림 그대로 돌려주기 | 서비스는 서빙 정보만 주고 컨트롤러가 코어 헬퍼(`streamedFileResponseFromMeta`)로 낸다 | ETag·304 재검증·캐시 정책·nosniff 가 코어와 갈린다(`FileServingHelperSourceContractTest`) |
| `ini_get`·`glob` 처럼 호스팅이 막을 수 있는 함수를 바로 부르기 | `ExecutionEnvironment::hasFunction()` 으로 먼저 판정하고 대체 경로를 둔다(`UploadLimit::iniSettingBytes()`, 대장 나열은 `scandir`) | PHP 8 은 막힌 함수를 함수 표에서 지워 호출이 `Error` 다. 매일 정리 작업이 막힌 서버에서 죽는다 |
| 팝업 이미지 주소에 `?size=` 를 손으로 붙이거나, 원본보다 큰 규격을 srcset 후보로 넣기 | 사용자 레이어는 `ImageFrame` 에 `sizes`(`lib/thumbnail.ts::popupImageSizes()` — 레이어 배치)를 주고 `responsiveSrcset()`(코어 `G7Core.thumbnail.contentSrcsetWithin(…, { includeOriginal: true })` — 원본보다 작은 후보 + 원본, PC·모바일 각자. 그 함수가 없으면 srcset 없음 — 후보를 직접 거르지 않는다)을 쓴다. 관리 목록은 `thumbPreset="sm"` | 서버는 원본보다 큰 규격을 키우지 않고 원본을 보내는데 브라우저는 후보 폭을 믿고 고른다. 코어 판정(같은 출처 + 등록 경로)을 건너뛰면 외부 주소에 `size` 가 붙는다 |
| 공개 이미지 썸네일 판정을 서비스 `publicServing()` 안에 넣거나 원본 존재 확인 뒤로 미루기 | 컨트롤러가 해시 조회(게이트) → `?size=` 면 원본 존재 확인 → `ThumbnailResponder::respond()` → 원본 응답 + `markBypass()` 순서로 부른다. 원본 응답은 무파라미터 주소와 같게(1년·`immutable`) 만들고, 썸네일을 요청했는데 원본을 낼 때의 캐시(`immutable` 해제, 유지 시간을 썸네일 응답과 같은 코어 `cache.layout_ttl` 로)는 `markBypass()` 가 맞춘다(컨트롤러에서 따로 줄이지 않는다) | 원본 304 판정이 컨트롤러에 있어 서비스가 썸네일을 돌려주면 원본 검증자로 다시 싸인다. 원본만 지워진 행이 남은 파생본으로 200 이 된다. 유지 시간을 1년으로 두면 규격을 바꿔도 그 `?size=` 주소가 브라우저·CDN 에 1년 동안 원본으로 남는다 |
| 이미 올린 팝업 이미지를 주입 스토리지(`$this->storage`)로 읽거나 지우기, 행·대장 `disk` 를 날 `withDisk()` 에 넘기기 | 읽기·서빙·썸네일 원본·복제 원본·삭제·대장 재정리·전체 정리는 `PopupImageService::storageFor()`·`RowDiskStorage::resolve()` 로 행(대장) disk 를 고른다. 주입 스토리지는 「지금 업로드가 갈 디스크」(`getStorageDiskFor('images')`)일 뿐이고 복제본은 거기에 쓴다 | 공개 자산 디스크를 켰다 끄면 파일이 디스크마다 흩어진다 — 주입 디스크로 읽으면 옛 행이 404, 고아 disk 로 드라이버를 만들면 서빙·정리가 예외를 던진다(`RowStorageOrphanDiskParityTest`) |
| 직접 주소(`direct_url`)를 썸네일 기준·그린 크기 비교 키로 쓰거나, srcset 축소 후보를 직접 주소로 만들기 | `ImageFrame` 은 `src` 와 srcset 의 원본 후보만 `mediaSrc()`·`responsiveSrcset(api, w, direct)` 로 직접 주소를 쓰고, `?size=` 후보·`natural.src` 비교 키·관리 목록은 `url`(공개 API) | 코어 썸네일 판정은 같은 출처 + 등록 경로만 대상이다 — 직접 주소에 `?size=` 를 붙이면 원본이 나간다(제품 결정) |
<!-- @intent END -->

## 7. 테스트 실행

<!-- @generated:test-commands START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 종류 | 개수 | 위치 |
|---|---|---|
| PHPUnit | 31개 | `plugins/_bundled/sirsoft-popup/tests` |
| Vitest | 18개 | `vitest.config.ts` |
| Playwright | 5개 | `tests/Playwright` |
| 시나리오 매니페스트 | 19개 | `tests/scenarios` |

기저 TestCase: `tests/PluginTestCase.php` — 확장 테스트는 이 클래스를 상속합니다 (`Tests\TestCase` 직접 상속 금지).

```bash
# PHPUnit (변경 범위만) (Bash)
php vendor/bin/phpunit plugins/_bundled/sirsoft-popup/tests --filter='<대상클래스>'

# Vitest (확장 디렉토리에서) (PowerShell)
cd plugins/_bundled/sirsoft-popup && powershell -Command "npm run test:run -- <대상>"

# Playwright E2E (확장 디렉토리에서) (Bash)
cd plugins/_bundled/sirsoft-popup && npm run test:e2e -- specs/<대상>.spec.ts

```

무필터 전체 실행은 금지되어 있습니다 — 변경 범위에 걸리는 대상만 지정해 실행합니다.
<!-- @generated:test-commands END -->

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
