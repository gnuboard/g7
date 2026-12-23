# 그누보드7 Admin Basic 템플릿 — 에이전트 가이드

> 이 문서는 이 템플릿을 수정하는 에이전트·확장개발자를 위한 것입니다. 도입 검토·운영 관점은 [README.md](README.md) 를 보세요.

## TL;DR (5초 요약)

```text
1. 유형: 템플릿 (sirsoft-admin_basic) — 코어·모든 번들 확장의 관리자 화면을 그리는 유일한 admin 템플릿
2. 확장 방식: 필수 컴포넌트(35개, config/template.php)만 써서 레이아웃 JSON 작성 — 다른 admin 템플릿으로 교체돼도 동작 보장
3. 건드리면 안 되는 것: AdminSidebar 아이콘은 `MenuIcon`(FA 클래스는 `I`+원문 클래스, 이미지·SVG 는 `icon_spec`)으로만 렌더, `_admin_base` 슬롯 구조를 임의로 재배치
4. 작업 위치: `templates/_bundled/sirsoft-admin_basic` — 활성 디렉토리 직접 수정 금지
5. 반영: `php artisan template:update sirsoft-admin_basic --force`
```

## 1. 이 확장은 무엇인가

<!-- @intent START -->
그누보드7 이 기본 제공하는 유일한 admin 타입 템플릿입니다 — 코어 관리자 화면(대시보드·사용자·역할·
설정·확장 관리 등)뿐 아니라 **모든 번들 모듈/플러그인의 관리자 레이아웃**(`resources/layouts/
admin/`)이 이 템플릿의 베이스(`_admin_base`)를 extends 하고 이 템플릿의 컴포넌트로 그려집니다.
그래서 이 템플릿의 공개 계약(필수 컴포넌트 35개, `_admin_base` 슬롯 구조)을 깨면 코어가
아니라 **전체 번들 확장의 관리자 화면**이 동시에 영향을 받습니다 — 다른 번들 확장 하나를
고치는 것과는 파급 범위가 다릅니다.

**설계 원칙**: 모듈/플러그인 개발자가 "이 컴포넌트만 쓰면 다른 admin 템플릿으로 바꿔도
안전하다"는 보장을 받도록, 필수 컴포넌트 목록(config/template.php)을 이 템플릿 하나가 아니라
**admin 템플릿이라면 지켜야 할 계약**으로 취급합니다 — 이 템플릿에만 있는 편의 컴포넌트를
필수 목록에 넣지 않습니다.

**의도적으로 하지 않는 것**: 방문자용(user) 화면은 이 템플릿의 범위가 아닙니다(`sirsoft-basic`
소관). 또한 컴포넌트 Props 전체 레퍼런스는 이 문서가 다시 나열하지 않습니다 — 코어
`docs/frontend/component-props*.md` 가 SSoT 이고, 이 문서는 이 템플릿에서만 유효한 계약
(필수 컴포넌트·AdminSidebar·SlotContainer·베이스 레이아웃 구조)만 다룹니다.
<!-- @intent END -->

## 2. 디렉토리 지도

<!-- @generated:directory-map START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 경로 | 역할 | 수정 시 필요한 절차 |
|---|---|---|
| `template.json` | manifest (버전 SSoT) | version 변경 시 package.json·package-lock.json 동기화 |
| `routes.json` | 라우트 → 레이아웃 매핑 | `php artisan template:update sirsoft-admin_basic --force` |
| `layouts/` | 레이아웃 소스 `.g7.html` (짝 `.json` 은 굽기 산출. 컴포넌트 종류는 `data-type`, 컴파일은 템플릿과 무관) | `php artisan template:update sirsoft-admin_basic --force` (빌드 불필요) |
| `src/components/` | React 컴포넌트 | `php artisan template:build` → `php artisan template:update sirsoft-admin_basic --force` |
| `src/handlers/` | 템플릿 전용 액션 핸들러 | `php artisan template:build` → `php artisan template:update sirsoft-admin_basic --force` |
| `dist/` | 커밋되는 빌드 산출물 | `--production` 으로 재빌드 (sourceMappingURL 잔존 금지) |
| `editor-spec.json` | 레이아웃 편집기 스펙 | `php artisan template:update sirsoft-admin_basic --force` |
| `editor-spec/` | 분할 편집기 스펙 | `php artisan template:update sirsoft-admin_basic --force` |
| `tests/` | 테스트 | 변경 범위만 필터 실행 |
| `CHANGELOG.md` | 변경 이력 | 버전 상향 시 항목 추가 (미기재 시 버전 상향 불가) |
| `components.json` | 편집기 컴포넌트 선언 (레이아웃 작성자가 읽는 props 계약) | `php artisan template:update sirsoft-admin_basic --force` |
| `assets/icon.svg` | 확장 아이콘 (관리자 목록·설치 마법사 카드) | 정사각·100KB 이하·스크립트 없는 SVG — 교체 후 `php artisan template:update sirsoft-admin_basic --force` |
| `docs/` | 개발자 문서 | 표면 변경 시 `php artisan ext:docgen` 재실행 |
| `lang/` | 다국어 | 키 추가 시 ko·en 동시 반영 + 번들 ja 팩 동기화 |
<!-- @generated:directory-map END -->

## 3. 핵심 흐름

<!-- @intent START -->
**새 관리자 화면 렌더**: 방문자가 `/admin/{path}` 접근 → `routes.json` 이 경로를 레이아웃
이름으로 매핑 → 그 레이아웃이 `extends: _admin_base` 로 사이드바·헤더·Toast·콘텐츠 슬롯을
상속 → `slots.content` 에 정의된 컴포넌트(대개 `PageHeader`+`DataGrid`/`Card`/`Form`
조합)가 데이터소스 API 를 호출해 화면을 채웁니다. 이 흐름은 코어 화면과 번들 확장 화면이
완전히 동일합니다 — 확장이 관리자 화면을 추가할 때 이 템플릿을 복제하지 않고 자기
`resources/layouts/admin/*.json` 에서 그대로 `_admin_base` 를 extends 합니다.

**사이드바 접힘 상태 복원**: 페이지 로드 → `src/index.ts` 부트스트랩이 `initSidebar()` 직접
호출(레이아웃 `init_actions` 아님) → localStorage 값을 `_global.sidebarCollapsed` 에 반영 →
`_admin_base.g7.html` 의 사이드바 영역 className 표현식이 그 값을 읽어 접힘 스타일 적용.

**로케일 전환**: 코어가 로케일을 바꾸면 이 템플릿의 `initTemplate()` 재등록 진입점이 호출되어
핸들러 맵을 다시 등록합니다(§docs/handlers.md "부트스트랩"). 사이드바 접힘 등 1회성 부팅
작업은 이 진입점에 섞지 않습니다 — 로케일 전환마다 중복 실행되면 안 되기 때문입니다.
<!-- @intent END -->

## 4. 확장점

<!-- @generated:extension-points-summary START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 확장점 | 수 | 상세 |
|---|---|---|
| 제공 컴포넌트 | 138개 | [제공 컴포넌트](docs/components.md#제공-컴포넌트) |
| 레이아웃 | 230개 | [레이아웃 목록](docs/layouts.md#레이아웃-목록) |
| 전용 핸들러 | 34개 | [템플릿 전용 핸들러](docs/handlers.md#템플릿-전용-핸들러) |
| 확장 오버라이드 | 0개 | [확장 오버라이드](docs/layouts.md#확장-오버라이드) |
<!-- @generated:extension-points-summary END -->

<!-- @intent START -->
이 템플릿은 훅을 발행/구독하지 않습니다 — 관리자 화면 확장은 훅이 아니라 **레이아웃 확장
오버라이드**(`extensions/{module-identifier}/*.json`, 지금은 0개)와 **컴포넌트 재사용**
(공통 컴포넌트를 그대로 쓰는 것) 두 경로로만 이뤄집니다. 다른 확장의 관리자 화면 UI 를
이 템플릿에서만 다르게 그리고 싶다면 첫 번째 경로를, 새 화면 유형(예: 새로운 카드 스타일)이
필요하면 `src/components/composite/` 에 컴포넌트를 추가하고 `components.json` 에 등록하는
쪽을 씁니다.

`template.json` 의 `necessary_storage`(코어 7.1.3+)는 이 템플릿 화면이 쿠키 동의와 무관하게 쓰는 브라우저 저장
키(색 모드·사이드바 접힘·목록 필터·표시 열·보기 방식, 경고 닫음 기록)를 선언합니다 — 개인정보 동의 플러그인이
이 선언을 「확장 제공 항목」에 합쳐 동의 전에도 지우지 않습니다. 화면이 새 필수 키를 쓰게 되면 여기에 추가합니다.

`template.json` 의 `scroll_restoration`(코어 엔진 engine-v1.85.0+)은 뒤로/앞으로 가기·새로고침 스크롤 복원의 배포
초깃값입니다. 관리 화면은 본문 영역(`#right_content_area`)에서 스크롤되므로 `containers` 에 그 선택자를 둡니다 —
본문 영역 id 를 바꾸면 여기도 함께 바꿉니다. 사이트별 조정은 베이스 레이아웃 meta(`_admin_base` 페이지 설정)가 덮어씁니다.
<!-- @intent END -->

## 5. 수정 시 동반 의무

- [ ] 새 `.g7.html` 을 만들었다면 저작 트랙 종료 게이트(`LayoutMarkup` PHPUnit 스위트)의 코퍼스 목록에 등재하고, 파일 헤더·데이터소스·모달·액션 블록 주석(S21, `docs/frontend/layout-markup.md` §10.5)을 채운다 — 굽기·왕복이 초록이어도 이 스위트만 미등재·미주석을 잡는다(2026-09-17 develop-7.1.0 2차 병합 전수 보존 검사에서 이 확장의 미등재 레이아웃이 red; 재발 — 2026-09-26 1차 병합 판독에서 방문자 통계 화면 26개·개인정보 조치 창이 다시 미등재·미주석으로 들어왔다).
- [ ] `_bundled` 에서만 수정하고 `php artisan template:update sirsoft-admin_basic --force` 로 반영
- [ ] manifest version 상향 시 `package.json` · `package-lock.json` 동기화 + CHANGELOG 기재
- [ ] `template.json` 의 `assets` 경로는 실제 산출물을 가리켜야 한다 — 없는 경로를 선언하면 검색엔진용(봇) 화면이 404 를 가리키는 `<link>` 를 싣고, 일반 화면에는 흔적이 남지 않는다
- [ ] 레이아웃은 `.g7.html` 을 고치고 `php artisan layout:decompile <경로> --sync` 로 짝 `.json` 을 다시 굽는다 (짝을 굽지 않으면 화면에 반영되지 않음) — 빌드 없이 update 만, 신규 Tailwind 클래스는 빌드된 CSS 에 존재하는지 확인
- [ ] 직접 쓴 `<table>` 에는 휴대폰용 카드를 붙인다 — `<responsive on="mobile" class-merge="table-cards"/>` 와 칸마다 머리글과 같은 `data-label`. DataGrid 의 `responsiveBreakpoint` 를 0 으로 두지 않는다 ([표를 휴대폰에서 카드로](../../../docs/frontend/semantic-classes.md#표를-휴대폰에서-카드로))
- [ ] 아이콘 컨테이너(`w-N h-N` 상자) 안의 `<icon>` 은 컨테이너와 **다른 줄**에 둔다 — `AuthoringDebtLedgerTest` 가 줄 단위로 `<icon` 과 박스 크기 표기를 함께 재므로 한 줄에 있으면 글리프가 박스 크기를 쓴 것으로 읽힌다(3차 병합 후속, 확장 관리 모달 9파일 선례). 새 `<on>`(자식 있는 액션)·`<data-source>`·`<modal>` 은 S21 주석 자리를 비워 두지 않는다 — `CommentAnchorStageLedgerTest` 가 완료 단락(S21.4·S21.5)의 잔여 앵커 0 을 잠근다
- [ ] TSX/TS 변경 시 `--production` 재빌드 후 `dist/` 커밋 (sourceMappingURL 잔존 금지)
- [ ] 다국어 키 추가 시 ko·en 동시 반영 + 번들 ja 언어팩 증분 동기화
- [ ] 화면에서 다국어 값을 고를 때는 레이아웃 `$localized(x)` · 핸들러 `G7Core.locale.pick(x)`(요청 언어 → 사이트 기본 언어 → 영어, engine-v1.81.0). `?.ko ??` 고정 대체는 강제 검사가 막는다. 언어 이름은 대문자 코드가 아니라 언어팩 이름(`appConfig.localeNames`)으로 보인다(공개 #148)
- [ ] 컴포넌트가 브라우저 저장소에 새 키를 적으면 `template.json` 의 `necessary_storage` 에 선언한다(코어 7.1.3+) — GDPR 동의 플러그인은 필수 목록(출하 목록·확장 제공·템플릿 선언) 밖의 키를 동의 전에 버리고 부팅 때 정리한다. 레이아웃 편집기 키는 종전대로 `g7le.` 접두(출하 목록)를 쓴다. 쓴 직후 되읽어 성공을 확인한다
- [ ] 필수 컴포넌트(35개) 의 Props 시그니처를 깨는 변경은 전체 번들 확장 관리자 화면에 영향 — 변경 전 `src/components/{basic,composite}/` 의 실사용처를 넓게 확인
- [ ] `_admin_base.g7.html` 슬롯 구조(`content` 슬롯 등) 변경 시 그 슬롯에 의존하는 모든 화면(145개 레이아웃 대다수) 영향 검토
- [ ] AdminSidebar 의 `MenuItem`/`AdminSidebarProps` 인터페이스 확장 시 이 문서의 §docs/components.md "AdminSidebar 상세" 동기화
- [ ] 레이아웃·컴포넌트·`data_source` 를 건드렸다면 [`docs/editor-spec.md`](docs/editor-spec.md) 의 동반 의무 표를 따라 `editor-spec/` 블록을 함께 갱신 — 컴포넌트는 팔레트·역량·중첩 **넷 다** 손대야 편집기에서 온전히 동작하고, 하나만 빠지면 절반만 동작한다. 반영은 `php artisan template:update sirsoft-admin_basic --force` (편집기는 활성 디렉토리만 읽는다)
- [ ] 로그인 화면의 2단계 인증·비밀번호 변경 단계를 고쳤다면 세 단계 `if` 의 상보성과 `login`/`loginTwoFactor`/`loginPasswordChange` 의 상호배타 `if` 를 함께 확인 — 한쪽이 빠지면 인증번호·변경 단계에서 Enter 가 새 challenge 를 발급한다
- [ ] 수정 라우트와 등록 라우트가 한 레이아웃을 공유하는 폼(`admin_role_form`·`admin_user_form`)은 생성 조건 `init_actions` 에서 `form: null` 로 직전 레코드를 비우고 `state.form` 기본값을 다시 쓴다 — 엔진은 `layout_name` 이 바뀔 때만 `_local` 을 비우므로 수정 → 등록 SPA 이동에서 직전 값이 등록 폼에 남는다. 새 폼 레이아웃을 같은 구조로 만들면 같은 액션을 둔다(트러블슈팅 state-global 사례 7)
- [ ] 사이트·회원·게시판 이름처럼 입력값을 그리는 글은 넘침을 막는다 — 모바일 상단 좌측 칸은 `min-w-0 flex-1`(이름 `truncate`, 우측 `flex-shrink-0`), 블록 제목·설명은 `break-words`, 이름·이메일 같은 좁은 칸은 `truncate` + 폭 상한. `.admin_layout_root` 가 `overflow-hidden` 이라 문서 넘침은 늘 0 이므로 우측 묶음 clip 이나 `#right_content_area` 초과분으로 잰다 (공개 #143)
- [ ] 확장·언어팩 작업(설치·활성화·업데이트·레이아웃 갱신) 성공 갈래를 새로 만들면 응답 `data.warnings` 를 `_global.lifecycleWarnings` 에 담고(`lifecycleWarningsOpen` 은 false) 경고가 있을 때만 `lifecycle_warnings_modal` 을 연다 — 그 화면에 `layouts/partials/_modal_lifecycle_warnings.g7.html` 을 포함한다. 항목 `level` 이 `notice`(실패 아닌 안내)뿐이면 창이 안내 제목·파란 상자로 바뀐다(코어 7.1.3). 항목 `cause` 가 `declaration`(확장 manifest 선언 형식 오류 — 다시 실행해도 같음)이면 항목 아래에 「확장 개발자가 고칠 선언」 안내가 붙고, 실패가 모두 그런 항목이면 「다시 실행하세요」 문구 대신 `declaration_description` 을 쓴다(코어 7.1.5). `admin-extension-lifecycle-warnings-modal.test.tsx` 가 성공 갈래 전수를 잠근다
- [ ] 확장(모듈·플러그인·템플릿)·언어팩·코어 업데이트의 수명주기 단추(설치·켜기/끄기·업데이트·삭제·시작)를 새로 만들면 검수 서버(셸 설정 `_global.appConfig?.runtime_role === 'stage'`)에서 잠근다 — 단추는 `disabled` + `title`(`$t:admin.stage_role.locked_hint`), 카드 항목은 `disabled`·`title`/`disabledReason`. 서버는 그 API 를 409 `errors.stage_role_locked` 로 막으므로 화면이 먼저 알린다. `admin-stage-role-gating.test.tsx` 가 지금 자리들을 잠근다
- [ ] `_admin_base` 자식 레이아웃에 progressive 데이터소스를 추가하면 `transition_overlay.wait_for` 에도 같은 ID 를 넣는다 — 레이아웃 테스트(`admin-base-transition-overlay`)가 누락을 잡는다
- [ ] 사람이 입력했거나 바깥에서 받은 값(회원 이름·이메일·메뉴와 역할 이름 등)을 화면에 그리는 바인딩은 `{{raw:…}}` 로 적는다 — 붙이지 않으면 값에 든 `$t:` 문구가 번역되어 원문과 다르게 보인다. 한 글자열에 이어 쓰지 말고 한 식으로 합친다 ([데이터 바인딩과 다국어](../../../docs/frontend/data-binding-i18n.md))

## 6. 금지 패턴

<!-- @intent START -->
| 금지 | 올바른 사용 | 이유 |
|---|---|---|
| 받은 뒤에만 뜻이 있는 안내·경고를 `!ds?.data?.x`·`ds?.data?.y !== true`·`(_local.form?.z ?? []).length === 0` 만으로 판정 | `{{ds !== undefined && (…)}}`(폼 값이면 폼을 채우는 소스로 가드), `?? 0` 숫자는 그 소스를 기다리는 `blur_until_loaded` 아래 | 화면이 먼저 그려진 뒤 받는 데이터는 받기 전 `undefined` 다 — 「잠금 아님」·「권한 없음」·「sync 드라이버」·「0건」이 먼저 보였다가 바뀐다(`__tests__/layouts/loadingNegativeState.test.tsx` 가 전수로 잠근다) |
| 링크 컴포넌트에 주소 구독 훅·내부 링크 판정·새 창 rel 규칙을 따로 구현 | `G7Core.navigation.useLocationSearch`·`resolveInternalHref`·`mergeRelForTarget` 를 부르고(engine-v1.83.0), 그 API 가 없는 옛 코어에만 짧은 대체를 둔다(내부 링크는 `/` 경로와 경로가 `//` 로 시작하지 않는 같은 출처 `http(s)://` 주소 — 7.1.2 템플릿과 같은 결과라 알림·메뉴의 전체 주소가 새 탭으로 열리지 않는다) | 템플릿마다 사본이 갈라져 엔진 수정을 템플릿마다 옮겨야 했고, 같은 출처 `//다른호스트` 주소를 내부 링크로 본 사본이 생겼다(7.1.3) |
| `AdminSidebar`·메뉴 관리 화면의 메뉴 아이콘을 `<I className={item.icon}>`·`Icon name=…` 으로 직접 렌더 | `MenuIcon spec={item.icon_spec} icon={item.icon} fallbackIcon=…` — FA 클래스는 `I`+원문 클래스(종전 출력과 같다), 이미지·SVG 는 `icon_spec` 으로 그린다 | 메뉴 API 의 `icon` 은 FA 클래스일 때만 값이고 이미지·SVG 메뉴는 `null` 이다(코어 7.2.1). 직접 렌더하면 그 메뉴들이 빈 칸이 되고, SVG 는 정제 없이 그리면 XSS 경로가 된다 |
| 필수 컴포넌트 목록 밖의 이 템플릿 전용 컴포넌트를 모듈 레이아웃에서 사용 | 필수 컴포넌트(config/template.php) 만 사용 | 다른 admin 템플릿으로 교체 시 그 화면만 깨진다 |
| 사이드바 접힘 상태를 레이아웃 `init_actions` 로 매번 복원 | 템플릿 부트스트랩(`src/index.ts`)에서 1회 복원 | `init_actions` 는 화면 진입마다 재실행되어 불필요한 반복 처리가 된다 |
| `_admin_base` 를 상속하는데 로그인 화면처럼 `initTheme`/메뉴 초기화를 다시 호출 | `_admin_base` 상속 화면은 이미 초기화된 전역 상태를 그대로 사용 | 중복 호출은 낭비이며, 두 초기화 지점의 결과가 어긋나면 화면 간 상태 불일치가 생긴다 |
| `onSuccess`·시퀀스 안에서 방금 저장한 상태(`_global.*`/`_local.*`)를 형제 액션의 `if`·값으로 재독 | 그 자리에서는 `{{response.*}}` 만 읽는다 | 그 시점 컨텍스트는 아직 갱신 전이라 stale 값으로 조용히 분기한다 |
| 레이아웃·TSX 에서 Lucide·Heroicons 식 아이콘 이름(`x-circle`·`refresh-cw`·`more-horizontal`·`alert-circle`·`chevrons-left`·`arrow-down-tray` 등) | Font Awesome 6.4.0 이름(`circle-xmark`·`arrows-rotate`·`ellipsis`·`circle-exclamation`·`angles-left`·`download`) | 관리자 템플릿 `Icon` 은 이름을 `fa-{이름}` 로만 바꾼다 — FA 에 없는 이름은 오류 없이 **빈칸**으로 그려진다. 가드: `tests/Unit/Extension/FontIconNameTest.php` |
| 원·칸을 그리는 스타일 자산(`danger-confirm-icon` 등, 글자 크기 없음)을 `<icon>` 요소에 직접 부여 | 자산은 감싸는 요소에, 아이콘은 그 안에(`<div class="danger-confirm-icon"><icon …/></div>`) | Font Awesome 의 `display` 가 자산의 가운데 정렬을 이기고 글리프는 상속 글자 크기에 머문다 — 원 위쪽에 작게 붙는다. 가드: `tests/Unit/Extension/FontIconSizingTest.php` |
| `CodeEditor` 에서 심기(prime)보다 먼저 `<Editor>` 를 렌더하거나 `loader.init()` 호출 | 심기가 끝난 뒤에 렌더·init 한다(`primed` 게이트) | `<Editor>` 는 렌더되자마자 자기 effect 에서 `init()` 을 부른다. 먼저 불리면 라이브러리가 **자기 AMD 로더 스크립트를 따로 주입**해 `_amdLoaderGlobal` 이 두 번 선언되고 그 판의 `require` 가 통째로 죽는다 (S3-D12) |
| `CodeEditor` 의 중복 심기 가드를 모듈 수준 변수로 선언 | `window.__g7MonacoPriming` 에 둔다 | 이 번들은 화면마다 따로 평가될 수 있어 모듈 변수로는 같은 판에서 두 번 도는 것을 못 막는다 (실측: 로더 스크립트 태그가 3개까지 늘었다) |
| 컴포넌트·핸들러가 `fetch` 로 직접 요청하며 대상 출처를 보지 않고 토큰(Bearer·XSRF)을 싣거나, prop 으로 받은 주소로 곧장 `location.href` 이동 | `src/support/sameOriginRequest.ts` 의 `isSameOriginRequest(url)` 이 true 일 때만 토큰을 싣고 이동한다 | 주소가 레이아웃 prop·응답 본문이면 레이아웃 편집 권한만으로 관리자 토큰을 외부로 보내거나 `javascript:` 를 실행시킬 수 있다(KVE-2026-2350) |
| 크기 변형 클래스(`.btn-sm` 등)를 기본 클래스(`.btn`)보다 앞에 선언 | 변형은 기본 바로 뒤에 둔다 | 같은 `@layer components`·같은 명시도라 원문 순서가 승패를 정한다 — 앞에 두면 `btn btn-sm` 이 늘 기본 여백으로 그려진다. 확장 화면 CSS 도 이 순서를 복사한다. 가드: `src/__tests__/styles/sizeModifierOrder.test.ts` |
| 레이아웃에서 폭에 따라 모양이 바뀌는 의미 클래스(`grid-2col-responsive`·`filter-row`·`page-title`·`admin-page-content-responsive` 등, 정의 안에 `sm:`·`md:`·`lg:`)를 쓰기 | 기본 모양은 접두 없는 유틸(또는 폭과 무관한 의미 클래스 — 필터 줄 라벨은 `filter-field-label`, 곁 라벨 잇기 표식을 겸한다), 폭별 모양은 엔진 `responsive` 구간 값 | 폭 판정이 CSS 미디어 쿼리와 엔진 두 곳으로 갈려 편집기 미리보기 폭·검색 봇 렌더와 어긋난다. 그 클래스들(`filter-label`, 층 밖 폭 미디어의 `page-header`·`page-header-padded`·`page-header-fullbleed`·`page-actions`·`input-split`·`grid-cols-1-lg-3`·`col-span-1-lg`·`col-span-2-lg`·`table-desktop`·`responsive-grid` 포함)은 사이트에서 직접 고친 레이아웃과 확장 화면 CSS 사본의 호환을 위해 폭 부분까지 폐지 예정으로 남아 있고(감사 면제 표식), 다음 출시 이후 제거된다 |
| 메뉴·목록 단추에 `w-full`·`flex-1` 로 폭을 주면서 가로 정렬을 지정하지 않기 | 왼쪽에 둘 단추는 `justify-start` 를 함께 둔다(`text-left` 만으로는 부족) | 기본 `Button` 의 `.button` 클래스가 `inline-flex items-center justify-center` 라, 넓어진 단추의 글·아이콘이 가운데로 간다 — 언어 선택·다국어 입력 목록이 이렇게 가운데로 갔다 |
| 검색어 삭제 확인 창(`_modal_label_delete`)에서 넷 중 하나를 빼기 — ① 범위 갈래가 건수를 다시 받는 것 ② 건수를 받는 동안 흐리는 것 ③ 「노출 금지어에도 넣기」를 삭제 요청 본문에 싣는 것 ④ 확인 체크 전 삭제 단추를 잠그는 것 | 넷을 함께 유지한다 | 되돌릴 수 없는 삭제라 운영자가 지워질 양을 보고 결정해야 한다. ①② 가 없으면 범위를 바꿔도 앞 범위의 행 수가 남아 잘못된 양을 보고 누르고, ③ 이 없으면 운영자는 막았다고 믿는데 같은 검색어가 다시 쌓이고, ④ 가 없으면 한 번 누름으로 실행된다. 가드: `src/__tests__/layouts/analyticsReports.test.tsx` 「검색어 삭제 확인 창」 4건(축마다 되돌려 red 확인) |
| 폼·상세 화면의 「취소」「뒤로」에 인자 없는 `<navigate-back/>` 만 두기 | 돌아갈 목록을 `fallbackPath` 로 준다(`<navigate-back fallbackPath="/admin/users"/>`, 코어 7.2.3 엔진 engine-v1.102.0 — 낮은 코어는 인자를 무시하고 종전처럼 뒤로 간다) | 북마크·메일 링크·새 탭으로 바로 연 화면에는 앱 안 이전 화면이 없어 `history.back()` 이 사이트 밖(직전 사이트)이나 빈 탭으로 나간다(2026-12-18 실측 — 레이아웃 편집 「취소」 → about:blank). 가드: 코어 `navigateBackFallback.layouts.test.ts`(번들 레이아웃의 모든 navigateBack) |
<!-- @intent END -->

### Monaco 편집기 확보 계약 (S3-D12)

동봉한 Monaco 는 **0.56.0** 이고, `@monaco-editor/loader@1.6.x` 와 **호환되지 않는다.**
로더는 인스턴스를 `editor.main` 의 `m` 속성에서 꺼내는데 0.56.0 은 `m` 을 내보내지 않는다
(`e.m=` 출현 0회). 그러면 로더가 `undefined` 로 resolve 하고, React 래퍼가

```js
m.then(h => (a.current = h) && I(!1))   // h 가 falsy 면 && 단락 → 로딩 해제 안 됨
```

**할당한 뒤 그 값의 참을 검사**하므로 「편집기를 불러오는 중...」에서 영영 멈춘다.

**이 실패는 조용하다** — AMD 요청은 전부 200 이고 `window.monaco.editor.create` 도 정상
함수로 존재하며 콘솔 오류도 0건이다. 자산·권한·경로를 아무리 재도 드러나지 않는다.
관측 가능한 유일한 값은 **`monaco.editor.getModels().length === 0`** 이다.

그래서 `CodeEditor.tsx` 는 **로더보다 먼저** 동봉본을 받아 `window.monaco` 에 심는다 —
로더의 `init()` 에는 「`window.monaco.editor` 가 이미 있으면 그것을 쓴다」는 경로가 있어,
그 경로를 타면 `m` 을 읽지 않는다. `m` 을 뒤늦게 채우는 것으로는 고쳐지지 **않는다**
(`wrapperPromise` 는 1회만 resolve 된다).

Monaco 를 올릴 때는 `templates/_bundled/sirsoft-admin_basic/tests/Playwright/specs/admin/code-editor-monaco-vendored-version.spec.ts`
세 축(자산 200 · 마운트 · **로더 1회 실행**)을 함께 확인한다. 마운트만 재면 로더가 두 번
돌아도 green 이다 — 먼저 뜬 편집기가 살아 있기 때문이다.

심기의 제한 시간은 두 단계다. 로더 스크립트를 받기 전까지는 3초(`PRIME_SCRIPT_TIMEOUT_MS` — 자산이 영영
오지 않을 때 화면이 굳지 않게), 로더가 `vs/editor/editor.main` 을 요청한 뒤에는 60초 안전 제한
(`PRIME_LOADING_TIMEOUT_MS`)과 AMD errback 이 끝을 정한다. 확장자를 가로채는 서버에서는 자산이 PHP 를 거쳐
청크 하나에 1초 가까이 걸려 3초 안에 끝나지 않는다(실측). 제한 시간이 지났는데 심기가 넣은 로더
(`script[data-g7-monaco-loader]`)가 아직 `window.monaco` 를 채우지 못했으면 `loader.init()` 을 **부르지 않고**
평문 폴백으로 넘긴다 — 라이브러리 `init()` 은 `window.monaco.editor` 가 없으면 자기 `loader.js` 를 또 넣기
때문이다. [다시 시도]는 그 사이 심기가 끝났으면 정상 경로를 탄다. errback 으로 끝난 심기(청크를 하나라도 받지
못함)는 그 페이지에서 실패로 굳어 [다시 시도]도 폴백으로 간다 — 다시 받으려면 새로고침해야 한다.

서버가 주는 오류 표시(`markers`)가 모델 줄 수를 넘으면, 새 내용이 모델에 들어올 때까지 보류했다가 다시 찍는다
(이전 내용 위에 새 좌표를 찍으면 `Illegal value for lineNumber` 로 코드 작업 영역 전체가 내려간다). 새 내용이
들어온 뒤에도 넘는 마커(파일 끝 다음 줄을 가리키는 오류 등)는 마지막 줄로 접어 찍는다.

### 알림 템플릿 편집 창 사본 (코어·게시판·이커머스·환율 플러그인)

`_modal_notification_template_form` 은 게시판(`sirsoft-board`)·이커머스(`sirsoft-ecommerce`)·환율 플러그인
(`sirsoft-koreaexim`)이 같은 코어 저장 API 로 쓰는 사본을 갖는다. 수신자 규칙 종류를 바꾸면 **새 종류의 빈
규칙**으로 갈아 끼우고(앞 종류의 `value`·`display_names`·`relation` 은 버린다 — 남기면 회원 UUID 가 역할로
저장돼 수신자 0명), 관련 사용자면 정의가 선언한 첫 `relation` 을 채운다(서버가 선언 안의 값만 받는다).
「행위자 제외」는 역할↔특정 회원 사이에서만 이어 간다. 이 규칙을 바꾸면 네 벌을 함께 바꾼다.
수신자 유형 선택지(값 칸 없는 「사이트 관리자 이메일」 `site_admin_email` 과 고르면 뜨는 안내 포함)와 정의 탭 받는 사람 요약도
같은 목록이어야 한다 — 개인정보 동의(`sirsoft-gdpr`)·소셜 로그인(`sirsoft-social_login`) 플러그인 사본까지 다섯 벌을 함께 바꾼다
(문구는 이 템플릿의 `admin.settings.notification_definitions.recipients.*` 키를 그대로 쓴다).

## 7. 테스트 실행

<!-- @generated:test-commands START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 종류 | 개수 | 위치 |
|---|---|---|
| PHPUnit | 0개 | — |
| Vitest | 624개 | `vitest.config.ts` |
| Playwright | 43개 | `tests/Playwright` |
| 시나리오 매니페스트 | 260개 | `tests/scenarios` |

```bash
# Vitest (확장 디렉토리에서) (PowerShell)
cd templates/_bundled/sirsoft-admin_basic && powershell -Command "npm run test:run -- <대상>"

# Playwright E2E (확장 디렉토리에서) (Bash)
cd templates/_bundled/sirsoft-admin_basic && npm run test:e2e -- specs/<대상>.spec.ts

```

무필터 전체 실행은 금지되어 있습니다 — 변경 범위에 걸리는 대상만 지정해 실행합니다.
<!-- @generated:test-commands END -->

## 8. 문서 목차

<!-- @generated:docs-index START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 문서 | 내용 | 상태 |
|---|---|---|
| [docs/README.md](docs/README.md) | 문서 통합 목차와 실측 집계 | ✅ |
| [docs/architecture.md](docs/architecture.md) | 설계 의도·계층 지도·디렉토리 맵 | ✅ |
| [docs/components.md](docs/components.md) | 템플릿이 제공하는 컴포넌트 | ✅ |
| [docs/layouts.md](docs/layouts.md) | 레이아웃 목록과 라우트 매핑 | ✅ |
| [docs/handlers.md](docs/handlers.md) | 템플릿 전용 핸들러와 부트스트랩 | ✅ |
| [docs/editor-spec.md](docs/editor-spec.md) | 레이아웃 편집기에 선언한 팔레트·컨트롤·샘플 데이터 | ✅ |
| [CHANGELOG.md](CHANGELOG.md) | 변경 이력 | ✅ |
<!-- @generated:docs-index END -->
