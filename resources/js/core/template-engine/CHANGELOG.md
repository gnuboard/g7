# Template Engine Changelog

> 이 문서는 그누보드7 템플릿 엔진의 내부 개발 버전 이력입니다.
> `engine-v1.x.x` 버전은 그누보드7 릴리스 버전과 독립적입니다.
>
> 형식: [Keep a Changelog](https://keepachangelog.com/ko/1.1.0/)

## [engine-v1.103.2] - 2026-12-25

### Fixed

- (engine-v1.103.2) 입력칸(`Input`·`Textarea`·`PasswordInput`·`MultilingualInput`·`HtmlEditor`)의 `value`·`defaultValue` 는 번역하지 않습니다(코어 7.2.3). 종전에는 칸에 든 글자가 `$t:키` 모양이면 칸에 다른 문구가 보였고, 그대로 저장하면 원래 글자가 그 문구로 바뀌었습니다. 레이아웃이 칸마다 `{{raw:…}}` 를 붙여야 막을 수 있던 것을 엔진이 맡습니다. 화면 정의에 `$t:` 를 직접 적은 식(`{{켜짐 ? '$t:a' : '$t:b'}}`)은 종전처럼 번역하고, 선택 칸·보이기용 컴포넌트와 다른 prop 도 종전과 같습니다. 판정은 `helpers/userEnteredValue.ts` 의 `isUserEnteredValue` 하나이고 `DynamicRenderer`(일반 렌더)와 `RenderHelpers`(반복·표 셀)가 함께 씁니다. 검색봇 렌더러는 입력칸의 값을 HTML 로 내지 않아 바꾸지 않았습니다. 회귀 잠금 `DynamicRenderer.userEnteredValue.test.tsx`(수정 전 10건 red).

### Changed

- (engine-v1.103.2) 데이터소스가 준 `$t:키` 를 입력칸 값으로 넣어 번역된 문구가 보이기를 기대한 확장은, 식에서 `$t('키')` 로 부르거나 서버에서 번역한 값을 내려 주세요.

## [engine-v1.103.1] - 2026-12-25

### Fixed

- (engine-v1.103.1) 레이아웃 편집기에서 문구를 고친 뒤 되돌리기를 한 번 누르면 그 앞의 고침까지 사라지고, 다시 하기로도 마지막 고침이 돌아오지 않던 것을 고쳤습니다. 문구 확정(`useInlineEdit.commit`)과 칩 편집기의 키화(`keyifyChipValue`)가 바뀐 뒤의 트리(`nextComponents`)를 돌려주고, 이력에는 그 트리를 넣습니다. 종전에는 번역 키 생성을 기다리기 전에 잡은 문서를 넣었습니다. 회귀 잠금 `useInlineEdit.commit.test.tsx`.

## [engine-v1.103.0] - 2026-12-23

### Security

- (engine-v1.103.0) `$t:키|이름={{식}}` 의 인자 식은 **화면 정의 원문에 글자 그대로 적힌 것만** 계산합니다(코어 7.2.3). 종전에는 바인딩을 푼 뒤의 문자열을 다시 훑어 계산했기 때문에, 회원 이름·글 제목 같은 데이터에 든 식도 계산됐습니다. 이제 데이터에서 온 식은 계산하지 않고 글자로 둡니다. 새 도우미 `helpers/translationParamSources.ts` 가 정의 원문(중첩 객체·배열·식 안쪽 조각 포함)에서 인자 식을 모으고(정의별 한 번, `$t:`·`|`·`{{` 가 모두 든 문자열만), `DynamicRenderer`(일반·반복·표 셀)·`RenderHelpers`·`ActionDispatcher`·`TemplateApp`·`DocumentTitle` 이 `TranslationOptions.paramSources` 로 넘깁니다. 서버 검색봇 렌더(`app/Seo/ExpressionEvaluator.php`·`ComponentHtmlMapper.php`)도 같은 규칙입니다.

### Changed

- (engine-v1.103.0) `resolveTranslations()` 를 `paramSources` 없이 부르면 인자 식을 계산하지 않습니다. 확장이 직접 부르며 식 인자를 넘기던 자리는 원문을 `paramSources` 로 함께 넘기세요. 값만 든 인자(`|count=3`)·`$t()`·`G7Core.t()` 는 종전과 같습니다. 데이터의 `$t:키`(식 인자 없음) 번역은 유지합니다 — 사용자 입력은 `{{raw:…}}` 로 묶습니다.

### Fixed

- (engine-v1.103.0) 탭 제목 후보(`meta.title`·`meta.seo.*`)가 `{{raw:식}}` 을 알아봅니다. 종전에는 접두사를 식의 일부로 읽어 평가에 실패했습니다. 글자와 섞인 값은 raw 구간 밖만 번역합니다.
- (engine-v1.103.0) 확장 자리(`<extension-point>`)가 `{{raw:…}}` 로 넘긴 값을 받는 쪽이 다시 `{{raw:extensionPointProps.…}}` 로 읽으면 번역 면제 표식이 두 겹이 되어 표식 글자가 화면에 남던 것을 고쳤습니다. 표식은 한 겹만 두릅니다(`rawMarkers.test.ts`).
- (engine-v1.103.0) `{{raw:이름}} {{raw:메일}}` 처럼 raw 바인딩 둘이 글자의 처음과 끝에 있으면 전체를 한 덩어리로 보아 가운데 표식 글자가 화면에 남고 사이의 `$t:` 가 번역되지 않던 것을 고쳤습니다. raw 구간마다 따로 다룹니다(`rawMarkers.test.ts`).
- (engine-v1.103.0) 레이아웃 편집기가 번역 면제 바인딩(`{{raw:경로}}`)을 단일 데이터 연결로 읽습니다. 종전에는 「복합 바인딩(코드 편집)」으로 보아 데이터 바꾸기와 데이터소스 바로가기가 나오지 않았습니다. 편집기에서 데이터를 바꿔도 `raw:` 는 남습니다(`keepRawBinding`). 회귀 잠금 `rawBindingEditing.test.tsx`.
- (engine-v1.103.0) 레이아웃 편집기가 조건·폴백·이어 붙이기가 든 `{{raw:식}}` 을 조각별 편집으로 엽니다. 종전에는 `raw:` 가 붙으면 코드 편집으로만 고칠 수 있었습니다. 조각에 넣은 문구는 `$t('키', { 이름: 값 })` 호출로 저장해 번역 면제 안에서도 문구로 보이고, 사용자 정의 번역 키의 사용 여부 판정도 이 호출을 셉니다.
- (engine-v1.103.0) 레이아웃 편집기의 조각별 편집이 저장할 때 `(a ?? b) || c` 의 괄호와 `'글자' + (x ?? '')` 의 묶음, 문자열 안의 줄바꿈 표기(`\n`)를 잃던 것을 고쳤습니다.
- (engine-v1.103.0) `setError` 핸들러가 이미 푼 메시지를 한 번 더 풀던 것을 없앴습니다.
- (engine-v1.103.0) 반복·표 칸(`renderItemChildren`)이 글자와 섞인 `{{raw:…}}` 도 원문으로 둡니다. 종전에는 `({{raw:값}})` 처럼 쓰면 끼워 넣은 글자 전체를 번역해 값 안의 `$t:` 가 바뀌었습니다. 일반 렌더와 같이 raw 구간 밖만 번역합니다(`RenderHelpers.mixedRaw.test.tsx`). 검색봇 렌더러는 반대로 raw 가 섞이면 옆에 적힌 `$t:키` 까지 번역하지 않던 것을 같은 규칙으로 맞췄습니다.
- (engine-v1.103.0) 액션 인자의 단일 바인딩(`{{식}}`) 결과가 `$t:` 로 시작하면 무조건 번역하던 것을, 식에 적힌 번역 키에서 온 결과일 때만 번역하도록 고쳤습니다(`isAuthoredTranslation`). 종전에는 회원 이름이나 입력 이벤트 값처럼 데이터가 번역 키 모양이면 `setState`·`apiCall` 인자에 번역된 문구가 담겼습니다. `{{값 ?? '$t:키'}}`·`{{'$t:키|이름=' + 값}}` 처럼 식에 적힌 키는 종전과 같습니다. 서버가 준 `$t:키` 를 액션 인자로 옮긴 뒤 번역되기를 기대한 확장은 표시하는 자리에서 번역하세요. 회귀 잠금 `ActionDispatcher.dataTranslationKey.test.ts`.

회귀 잠금 `translationParamSources.test.ts`·`TranslationEngine.dataExpression.test.tsx`·`DocumentTitle.parity.test.ts`, 서버 `ExpressionEvaluatorTranslationParamTest`·`ComponentHtmlMapperTranslationLeakTest`.

## [engine-v1.102.1] - 2026-12-22

### Fixed

- (engine-v1.102.1) 지연 입력 폼(`data-key` + `data-debounce`)에서 입력칸을 친 뒤 디바운스 창(기본 300ms) 안에 다른 칸을 바꾸면, 그 변경이 창이 끝나는 순간 되돌아가던 결함을 고쳤습니다. 관리자 회원등급 추가에서 「승급 축하 적립금」을 입력하고 곧바로 「구매금액」 스위치를 켜면 300ms 뒤 스위치가 꺼졌고, 다른 숫자칸·선택상자를 바꾸면 앞 숫자가 0 으로 돌아갔으며, 그 값이 오류 없이 저장 본문에 실렸습니다(상품·배송정책·타임세일·쿠폰·개인결제·주문 상세 등 지연 폼 전부 같은 경로). 지연 칸의 예약 쓰기가 예약 때 렌더의 `_local` 전체 스냅숏을 바탕으로 저장소 A 에 깊게 병합하고 `__g7PendingLocalState` 에도 실어, 이어지는 `setLocal` 이 그 사본으로 저장소 B 를 통째로 교체했기 때문입니다. 2026-02-05 `c7c6cd4791`(바탕을 `parentFormContext.state` 로 바꿈) 부터 있던 결함으로, 같은 뿌리가 다국어 칸 원복(레이아웃 우회)·편집기 본문 되돌림(engine-v1.63.4, forced 필드만 보정)·`_global` 폼(engine-v1.81.1, 그 폼만 근본 수정)·배너 폼(레이아웃 우회 `data-debounce="0"`)으로 나왔습니다. 이제 바탕을 **실행 시점에 커밋된 최신 렌더**의 `parentFormContext.state`(렌더마다 갱신하는 `parentFormStateRef`)로 읽습니다 — 창 안의 다른 칸 쓰기는 render:true 로 승격돼 폼을 다시 그리므로 최신 렌더가 그 값을 담습니다. 바탕의 계열(렌더 스냅숏 = `dataContext._local → A → forced`)·`__g7PendingLocalState` 합성(사례 41)·저장소 A 경로·B 쓰기(사례 54)는 바꾸지 않았습니다. 바탕을 저장소 B 로 바꾸는 방식은 `handleLocalSetState` 의 `effectivePrev` 가 A 전용 값(`expandedRows` 등)을 B 초기값으로 덮어(사례 22·39·40) 기각했습니다. 회귀 잠금 `DynamicRenderer.autoBindingDebounceInterleave.test.tsx`(숫자→스위치·숫자→숫자·숫자→선택상자·배열 원소 — 수정 전 4건 red, 창 안 저장 본문·역순 대조군·렌더 계열 바탕 보호 3건) (사례 59)

## [engine-v1.102.0] - 2026-12-18

### Added

- (engine-v1.102.0) `navigateBack` 에 **`fallbackPath` 인자**를 추가했습니다(`navigate` 의 같은 이름 인자와 같은 뜻)(코어 7.2.3). 앱 안에 돌아갈 화면이 없으면(북마크·메일 링크·새 탭으로 바로 연 화면) `history.back()` 대신 그 경로로 `navigate` 합니다. 종전에는 관리자 폼·상세의 「취소」「뒤로」가 사이트 밖(직전 사이트)이나 빈 탭으로 나갔습니다. `bypassLeaveGuard` 는 대체 이동에도 그대로 적용됩니다. `fallback` 을 주지 않으면 종전과 같습니다. 판정(`routing/historyDepth.ts` `canGoBackInApp`)은 Navigation API 가 있으면 직전 항목이 같은 출처이고 앱 마운트 안인지 보고, 없으면 라우터가 `pushState` 때 히스토리 항목에 적는 앱 안 깊이(`g7Depth`)를 봅니다.

- (engine-v1.102.0) `logout` 에 **`redirectPath` 인자**를 추가했습니다(코어 7.2.3, 회원 탈퇴 뒤 홈 착지). 같은 출처 경로만 받으며(`sanitizeNavPath`, 하위 폴더 접두사 붙임), 이동 우선순위는 서버가 준 경로(`data.redirect_url`, engine-v1.93.0) > `redirectPath` > 로그인 화면(지금 주소를 redirect 로)입니다. 서버가 토큰을 이미 폐기해 로그아웃 API 가 401 인 자리(회원 탈퇴)에서도 토큰·상태 정리 뒤 그 경로로 갑니다. 인자가 없으면 종전과 같습니다. `AuthManager.logout(options?)` 가 `{ redirectPath }` 를 받습니다. 회귀 잠금 `AuthManager.logout.test.ts`(3건 추가)·`ActionDispatcher.logoutRedirectPath.test.ts`.
- (engine-v1.102.0) `logout` 에 **`serverLoggedOut` 인자**를 추가했습니다(모든 기기 로그아웃 뒤 로그인 화면 안내). `true` 면 서버가 이미 세션을 끝낸 자리(회원 탈퇴·모든 기기 로그아웃)로 보고 로그아웃 API 를 부르지 않고 토큰·상태만 지운 뒤 이동합니다. 종전에는 지워진 토큰으로 다시 불러 반드시 401 이 났고, 아무 일도 못 한 채 콘솔에 실패 요청만 남겼습니다(캠페인 N17). 인자가 없으면 종전과 같습니다. 회귀 잠금 `AuthManager.logout.test.ts`(2건 추가)·`ActionDispatcher.logoutRedirectPath.test.ts`(1건 추가).

### Changed

- (engine-v1.102.0) 라우터가 `pushState` 로 쌓는 히스토리 항목의 state 가 `{}` 에서 `{ g7Depth: n }` 으로 바뀝니다(SPA 이동·이탈 가드 복원 두 곳). 같은 화면 쿼리 갱신(`navigate` + `replace: true`·`replaceUrl`)의 `replaceState` 는 `null` 대신 지금 항목 state 를 넘겨 깊이를 잃지 않습니다(현재 state 를 읽는 코드는 엔진·번들 확장에 이 판정 하나뿐). 깊이가 없는 항목은 0 으로 읽어 대체 경로로 가는 쪽입니다. 회귀 잠금 `ActionDispatcher.navigateBackFallback.test.tsx`·`navigateBackFallback.layouts.test.ts`(번들 레이아웃 7곳 모두 fallbackPath).

## [engine-v1.101.1] - 2026-12-18

### Changed

- 레이아웃 편집기 「요소 추가」 카드와 끌기 미리보기의 부품 태그에서 확장 식별자 접두를 떼고 보입니다(`<sirsoft-ecommerce.LabelProducts>` → `<LabelProducts>`). 카드 폭에서 확장 부품 이름이 여러 줄로 접혀 읽기 어려웠습니다. 전체 이름은 태그에 마우스를 올리면 보이고, 검색은 전체 이름으로도 됩니다. 확장 부품이 팔레트에 나오기 시작한 engine-v1.76.0 부터 그렇게 보였습니다. 카드 최소 폭을 96px 에서 124px 로 넓혀 16자 이름이 `<` `>` 와 함께 한 줄에 들어갑니다(96px 에서는 14자까지라 `<LabelProducts>` 의 `>` 가 다음 줄로 넘어갔습니다). 새 부품 이름은 16자 상한 가드가 묶습니다 (layout-editor/utils/componentTagName.ts, 회귀: `layout-editor/__tests__/components/ComponentPalette.test.tsx`)

## [engine-v1.101.0] - 2026-12-15

### Added

- (engine-v1.101.0) `login`·`loginTwoFactor`·`loginHandoff` 뒤에 **로그인 단계를 처리하지 않는 화면이면 안내 토스트**를 냅니다(공개 #166, 코어 7.2.3). 응답이 `two_factor_required` 또는 `password_change_required` 인데 그 동작의 `onSuccess`·`onError`(안쪽 조건·분기와 이름 붙인 동작까지)가 그 이름을 읽지 않고(주소만 바꾸는 `replaceUrl` 의 조건은 세지 않음) 응답을 통째로 넘기지도 않으면, 후속 동작보다 먼저 `core.compat.login_step_unsupported.{two_factor|password_change}` 를 10초 동안 경고 토스트로 보이고 `logger.warn` 을 남깁니다. 종전 로그인 화면(7.0.x 복사본)은 이 응답을 성공으로 보고 「로그인되었습니다」와 함께 홈으로 옮겨, 로그인되지 않았는데도 알 수 없었습니다. 후속 동작의 실행과 응답은 그대로입니다. 판정은 `helpers/loginStepSupport.ts`.

### Changed

- (engine-v1.101.0) **색상 테마 중립 표식의 기본 선언**이 `{ strategy: 'none' }` 에서 `{ strategy: 'ancestor-class', selector: '.dark' }` 로 바뀝니다(`DEFAULT_COLOR_SCHEME_DECLARATION`). `G7Config.colorScheme` 이 없을 때(템플릿 미선언, 운영자가 고친 옛 셸) 적용됩니다. 객체인데 형식이 틀리면 종전대로 `none` 입니다. 관찰을 시작하기 전에 `get()` 을 부르면 `G7Config` 의 선언으로 그 자리에서 판정합니다.

### Fixed

- (engine-v1.101.0) 화면 전환 덮개·스켈레톤·기본 스피너 덮개(`TemplateApp`)와 자산 실패 안내(`AssetFailureNotice`)가 `<html class="dark">` 를 직접 보던 것을 **색상 테마 신호**(`getColorSchemeSignal().get()`)로 바꿨습니다. `media-query` 템플릿과 `.dark` 가 아닌 클래스를 쓰는 템플릿에서 어두운 화면에 밝은 덮개가 번쩍이지 않습니다. 인증 확인 중 표시(`showAuthCheckIndicator`)는 템플릿 스크립트가 다크를 켜기 전이라 시스템 설정을 그대로 봅니다.
- (engine-v1.101.0) 엔진 기본 오류 화면(`ErrorDisplay`)의 다크 색이 시스템 설정(`prefers-color-scheme`)을 직접 보던 것을 `<html data-g7-color-scheme>` 표식을 따르게 고쳤습니다(코어 정적 CSS `g7-core.css` 의 `g7-error*` 규칙). 표식이 붙기 전에 난 오류에서만 시스템 설정을 봅니다.
- (engine-v1.101.0) 레이아웃 편집기 프리뷰의 다크 격리(`usePreviewDarkIsolation`)가 `.dark` 만 떼던 것을, 활성 관리자 템플릿이 단일 클래스 선택자를 선언하면 그 클래스를 떼도록 고쳤습니다.

## [engine-v1.100.2] - 2026-12-14

### Added

- (engine-v1.100.2) 레이아웃 편집기 [검색엔진] 탭의 봇 미리보기가 **계산하지 못한 식을 경고 줄로 알려 줍니다**(공개 #168, 코어 7.2.3). 종전에는 `meta.seo` 의 변수·구조화 데이터에 계산 중 오류를 내는 식(예: `String(목록)`)이 있으면 미리보기 요청이 HTTP 500 이라 패널에 「Server Error」 한 줄만 남았습니다. 이제 서버가 그 값만 비우고 미리보기를 그대로 내며 응답 `data.warnings: [{source, expression, message}]` 를 함께 줍니다. 패널은 미리보기 아래에 머리 줄(「계산하지 못한 식 N개」)과 줄마다 자리 이름표(앞 조각 `title`·`description`·`keywords`·`og`·`twitter`·`structured_data`·`vars` 는 편집기 문구, 뒤 조각 키 이름은 그대로)·식(`<code>`)을 그리고, 서버 문장은 줄의 title 속성으로 둡니다. 경고가 없거나(빈 배열·옛 서버의 키 없음) 요청이 실패하면 그리지 않습니다(실패 때는 기존 빨간 문구만). 색은 편집기의 amber 경고 톤이고, 줄이 많으면 상자 안에서 스크롤하며 긴 식은 줄을 바꿉니다. 렌더 런타임(평가기·데이터 바인딩·렌더러)은 바꾸지 않았습니다 — 편집기 패널 1개만(layout-editor `SeoBotPreviewPanel`·`formatWarningSource`, 잠금 `layout-editor/__tests__/components/page-settings/SeoBotPreviewPanel.warnings.test.tsx` 6건).

### Tests

- (engine-v1.100.2) 브라우저 평가기와 봇 화면 평가기가 같은 식에 같은 값을 내는지 잠그는 공용 사례 시험을 더했습니다 — `__tests__/SafeExpressionEvaluator.parity.test.ts` 가 `tests/Fixtures/seo/expression-parity-cases.json`(174건)을 서버 시험 `ExpressionEvaluatorJsParityTest` 와 함께 읽고, 사례 파일의 기대값이 브라우저 결과와 같은지 봅니다(기대값의 정본은 브라우저). 평가기 소스는 바꾸지 않았습니다.

## [engine-v1.100.1] - 2026-12-06

### Fixed

- (engine-v1.100.1) 레이아웃 편집기 화면 편집에서 **확장이 들어간 자리(확장점)를 옮길 수 없고, 그 위를 끌면 바깥 본문이 통째로 끌려 나오던** 문제를 고쳤습니다. 확장점 노드는 자기 DOM 이 없고 그 안 주입 내용은 잠겨 있어 확장 영역에 끌기 손잡이가 하나도 없었습니다. 그래서 그 위를 잡으면 손잡이를 가진 가장 가까운 조상(홈 본문 컨테이너)이 잡혀 홈 본문 전체가 끌렸습니다(실측: 끌린 노드 `Container` 폭 1194px). 이제 **편집 중인 레이아웃이 가진 확장점**에 주입 내용의 외접 박스로 손잡이를 만들어 끌면 자리째(주입 내용과 함께) 옮기고, 저장하면 그 레이아웃에 새 위치가 남습니다. 손잡이를 누르면 종전처럼 그 아래 주입 노드가 선택되어 「확장 편집」 진입은 그대로입니다. 옮길 수 있는 확장점의 판정은 단일 함수(`isMovableExtensionPoint`)로 손잡이 합성·끌기 시작·이동·놓기 직전 가드가 함께 씁니다. 확장점 자신의 출처가 그 레이아웃이어야 하고(상속·조각에서 온 확장점은 그 파일 소유), 확장 내용·다른 확장점·반복 영역 안의 확장점은 옮기지 않습니다. 공통 레이아웃 슬롯 래퍼(base 출처) 안에 놓인 화면 소유 확장점은 저장 마스킹이 래퍼를 벗기므로 옮길 수 있습니다 — 1차 구현이 이를 「잠긴 조상」으로 걸러 실측에서 손잡이가 0개였고, 판정을 고친 뒤 그 모양을 시험으로 잠갔습니다. 속성·복제·삭제·인라인 편집 잠금은 그대로입니다(같은 이름 자리가 둘이면 확장 내용이 두 번 주입되고, 지우면 확장이 놓일 곳이 사라진다). 잠금: `layout-editor/__tests__/hooks/useCanvasDnd.extensionPoint.test.ts`(5건 — 자리째 이동·실제 홈 모양·상속 확장점 거부·주입 노드 자체 거부·잠긴 컨테이너 드롭 거부), `layout-editor/__tests__/components/DndCanvasLayer.extensionPoint.test.tsx`(3건 — 외접 박스 손잡이·클릭 위임·상속 확장점 무손잡이), `layout-editor/__tests__/utils/layoutTreeUtils.extensionPoint.test.ts`(14건). 주입 자식이 `slot` 으로 다른 곳에 그려지는 확장점은 외접 박스가 그 자리까지 늘어나므로 손잡이를 만들지 않습니다(현재 번들 조각에는 없음 — 방어). 합성 손잡이에는 `data-dnd-extension-point` 표식을 달아 DOM 노드에 매핑되는 일반 손잡이와 구별합니다.
- (engine-v1.100.1) 확장 내용이나 확장점 기본 내용(`<default>`)을 골랐을 때 「요소 추가」(+)가 **「이 위치에 추가할 수 있는 요소가 없습니다」로 비던** 문제를 고쳤습니다. 기준점이 잠긴 노드 자신이라 삽입 부모가 확장점(컨테이너 아님)이거나 다른 확장 노드였습니다. 이제 확장 주입 노드를 고르면 주입 묶음의 가장 바깥까지 올라가고, 그 묶음이 이 레이아웃이 가진 확장점 안이면 확장점 자신을 기준점으로 삼아 확장점의 형제(레이아웃 소유 부모의 자식)로 넣습니다. 확장점 기본 내용처럼 기준점의 부모가 그런 확장점이어도 같은 규칙으로 올립니다. 확장점 없이 노드 기준으로 주입된 묶음(`target_layout`)은 가장 바깥 확장 노드가 기준점입니다. 도구 막대의 「+ 요소 추가」도 같은 기준점을 씁니다. 실측: 홈 페이지 자리 팔레트 0→32 묶음(96 항목), 관리자 대시보드 기본 내용 자리 0→322 항목. 잠금: `layout-editor/__tests__/utils/layoutTreeUtils.extensionPoint.test.ts`(`resolveExtensionInsertionAnchor`·`liftInsertionAnchorOutOfExtensionPoint`).

## [engine-v1.100.0] - 2026-12-05

### Added

- (engine-v1.100.0) 팔레트 항목이 **자기가 쓰는 기본 데이터소스를 선언**할 수 있습니다(`componentPalette.entries[이름].defaultDataSources`). 선언이 있으면 그 항목을 떨궈 놓을 때 노드와 데이터소스가 **한 Undo 묶음**으로 함께 생기고 `defaultNode.props` 의 바인딩이 그 소스에 연결됩니다. 종전에는 팔레트가 노드만 넣어, 조회 결과를 그리는 블록을 놓으면 바인딩할 소스가 없어 빈 목록으로 뜨고 운영자가 「페이지 설정 > 데이터소스」에서 소스를 손으로 만들어 props 를 다시 연결해야 했습니다. 선언한 id 가 이미 쓰이고 있으면(부모 레이아웃에서 물려받은 소스 포함) 덮어쓰지 않고 `{id}_2`·`{id}_3` … 으로 비어 있는 다음 id 를 할당하며, 그 노드의 바인딩도 할당된 id 로 다시 묶입니다 — 같은 위젯을 여럿 놓으면 각각 자기 소스를 가져 서로 다른 조회 조건을 가질 수 있습니다. 데이터소스 id 는 부모·자식 레이아웃 사이에서도 유일해야 하므로(`ValidDataSourceMerge`) 상속 id 도 쓰이는 id 로 셉니다. 선언이 없는 항목은 종전처럼 노드만 삽입합니다. 확장이 올린 팔레트 항목도 같게 동작합니다. 이력 항목에 그 시점의 데이터소스 스냅샷(`HistoryEntry.dataSources`)을 함께 담아 Undo·Redo 가 노드와 소스를 같이 되돌립니다 — 담지 않으면 Undo 뒤에 쓰이지 않는 소스가 남습니다. 잠금: `layout-editor/__tests__/spec/paletteDefaultDataSources.test.ts`(13건 — id 충돌·상속 충돌·중첩 props·같은 이름 식별자 보존), `layout-editor/__tests__/components/EditorCanvasOverlay.defaultDataSource.test.tsx`(6건 — 실물 오버레이 삽입·연속 삽입·Undo·Redo·선언 없는 항목).
- (engine-v1.100.0) 속성 패널의 「데이터 연결」 영역에서 **그 노드가 쓰는 데이터소스 설정으로 바로 갈 수 있습니다**. 바인딩한 소스 id 를 보여 주고 「설정 열기」를 누르면 페이지 설정의 [데이터] 탭에서 그 소스가 펼쳐진 상태로 열립니다. 특정 위젯의 장치가 아니라 `dataProps` 를 가진 **모든 컴포넌트**에 붙습니다. 바인딩이 없거나 가리키는 소스가 레이아웃에 없으면 「연결된 데이터소스가 없습니다」와 「데이터소스 만들기」를 보이고, 부모 레이아웃에서 물려받은 소스는 「상위 레이아웃의 데이터소스」로 알리며 「설정 열기」를 비활성(흐림·커서까지)으로 둡니다 — 그 소스는 이 레이아웃에서 고칠 수 없습니다. 소스 id 판정은 기존 바인딩 파서를 재사용하므로 `_global`·`query` 처럼 다른 소스를 가리키는 prop 에는 이 행이 생기지 않습니다. 「설정 열기」는 창을 쌓지 않고 속성 모달을 먼저 닫습니다 — 쌓으면 Esc 한 번에 두 창이 함께 닫히고 제목 id 가 겹칩니다. 행은 소스 id 앞에 **그 연결의 항목 이름**(capability `dataProps[].label`, 번역이 없으면 prop 키)을 보이고, 한 소스를 여러 항목이 함께 가리키면 그 이름들을 한 칸에 이어 보입니다 — 데이터 항목이 둘 이상인 컴포넌트(최신글 위젯의 목록·게시판 묶음)에서 id 만 보이면 무엇을 고치러 가는지 알 수 없습니다. 페이지 설정이 없는 모드(확장 편집·이터레이션 항목 편집)에서는 **진입 행 자체가 생기지 않습니다** — 진입 가능 판정을 한 곳(`canOpenPageSettings`)에 두어, 버튼을 내보낼지와 창을 열지가 갈려 「활성으로 보이는데 눌러도 아무 창이 열리지 않는」 상태가 되지 않게 했습니다. 잠금: `layout-editor/__tests__/components/DataSourceJumpLink.test.tsx`(16건 — 항목 이름 이음·행 안 배치 순서 포함), `layout-editor/__tests__/components/EditorCanvasOverlay.dataSourceJump.test.tsx`(1건 — 속성 모달이 닫히는지), `layout-editor/__tests__/components/LayoutEditorChrome.dataSourceGate.test.ts`(2건 — 페이지 설정이 없는 모드).

### Fixed

- (engine-v1.100.0) 「요소 추가」 팔레트에서 **같은 `kind` 를 쓴 묶음이 둘 이상이면 뒤 묶음 탭을 눌러도 앞 묶음 목록이 그려지던** 문제를 고쳤습니다. 묶음 탭의 키를 `group.kind ?? group.label` 로만 만들고 선택을 `find` 로 집어 첫 일치만 잡혔습니다. 확장 스펙은 템플릿 스펙 뒤에 concat 으로 병합되고(`mergePalette`) 번들 확장 넷이 모두 `kind:"content"` 를 쓰므로, 팔레트 컴포넌트를 올린 확장을 둘 이상 켠 사이트에서는 그 확장의 컴포넌트가 자기 탭에서 사라지고 「전체」 탭에서만 보였습니다(검증에서 게시판 모듈의 최신글 위젯으로 드러남). 이제 겹치는 키에 `#2`·`#3` … 을 붙여 묶음마다 자기 탭을 갖습니다. 잠금: `layout-editor/__tests__/components/ComponentPalette.duplicateGroupKind.test.tsx`(2건 — 탭 수와 탭별 목록).

## [engine-v1.99.5] - 2026-12-01

### Changed

- (engine-v1.99.5) 템플릿 설정 화면 부품 묶음을 **부팅 때 전수 적재하지 않고 그 설정 화면에 들어갈 때 그 템플릿 것만** 싣습니다. 종전 `loadTemplateSettingsBundles()` 는 서버가 내려준 `G7Config.templateSettingsAssets` 로 설치된 전 템플릿(꺼진 것 포함) 묶음을 부팅 때 함께 실었고, 그 결과 다른 템플릿의 `settings.css` 가 관리자 화면 어디서나 실려 같은 `@layer utilities`·같은 특이도(0,1,0)인 활성 관리자 템플릿의 반응형 변형 규칙(`lg:grid-cols-4` 등)을 「나중에 왔다」는 이유로 이겼습니다(공개 #167). 이제 `handleRouteChange()` 가 라우트 레이아웃 이름이 `{식별자}.template_settings` 인지 보고(`support/templateSettingsLayout.ts` 의 `templateSettingsOwnerFromLayout` — 코어 `TemplateLayout::TEMPLATE_SETTINGS_SUFFIX` 와 같은 문자열) `loadTemplateSettingsBundle(식별자)` 로 그 템플릿 묶음만 받아 **렌더 전에** 기다립니다. 주소는 `support/assetUrl.ts` 의 `templateSettingsAssetUrls()` 가 규약 경로(`TemplateSettingsSchema::SETTINGS_ASSETS`)로 조립하며 정적 게시본을 서버와 같은 순서로 우선합니다. 적재는 식별자별로 멱등(이미 실음 집합 + 진행 중 promise 병합)이고, 실패하면 reject 하지 않고 기존 자산 실패 안내(`core.assets.template_settings_screen` + 「다시 시도」)를 띄웁니다 — 설정 화면 하나가 관리자 화면 전체를 멈추지 않습니다. `parseTemplateSettingsBundlesFromConfig()` 는 없앴습니다(그 키는 항상 빈 배열). 잠금: `ModuleAssetLoader.templateSettingsBundles.test.ts`, `TemplateApp.templateSettingsBundle.test.ts`, `support/__tests__/assetUrl.templateSettings.test.ts`·`templateSettingsLayout.test.ts`, E2E `template-settings-lazy-load.spec.ts`.
- (engine-v1.99.5) 설정 화면을 **떠날 때 그 묶음 CSS 를 끕니다**(`ModuleAssetLoader.applyTemplateSettingsCssScope(owner)`). 적재를 지연시켜도 한 번 실은 `<link>` 는 문서에 남으므로, 스타일을 화면 뿌리 안으로 좁히지 않은 제3자·설치본 템플릿의 설정 화면을 한 번 열면 그 문서가 살아 있는 동안 관리자 화면이 계속 덮였습니다(실측: 사이드바 링크로 회원 관리로 나간 뒤에도 `grid-cols-2 lg:grid-cols-4` 가 2칸). 이동마다 지금 보는 화면의 주인만 켜고 나머지는 `disabled` 로 두며, JS 는 끄지 않습니다(부품 등록은 되돌릴 수 없고 그 화면 밖에서는 쓰이지 않습니다). 재진입하면 다시 켜지고 네트워크 재요청 없이 조건부 재검증 1건(본문 0 B)만 납니다.
- (engine-v1.99.5) 설정 화면 문구를 묶음 적재와 **같은 시점에** 관리자 인증 경로(`GET /api/admin/templates/{식별자}/settings/lang/{locale}`)로 받아 `{소유}.{묶음}` 네임스페이스로 등록합니다(`support/templateSettingsLang.ts`, `TranslationEngine.mergeNamespaces()`). 종전에는 그 문구가 무인증 공개 다국어 응답에 설치된 전 템플릿분 함께 실려 왔습니다. 실패해도 throw 하지 않습니다 — 문구가 없으면 키가 보일 뿐 화면 전환을 멈추지 않습니다. 식별자·로케일별 멱등. 잠금: `support/__tests__/templateSettingsLang.test.ts`.

### Fixed

- (engine-v1.99.5) 레이아웃 편집기가 **꺼진 템플릿**을 편집할 때 그 템플릿의 부품 정의·문구·편집기 명세·`template.json` 을 편집 권한 가드된 관리자 경로로 받습니다(`support/adminEditorAsset.ts`). 공개 경로는 꺼진 템플릿에 그 세 파일을 내주지 않아 편집기 캔버스에 원인과 무관한 영문 네트워크 오류(「Failed to load the page」)만 뜨고 아무것도 편집할 수 없었습니다. `ComponentRegistry.loadComponents(..., { adminFallback })`·`TranslationEngine.loadTranslations(..., { adminFallback })` 는 **편집기만** 켜며(공개 경로가 404 일 때만 발동), 사용자 화면·호스트 부팅 경로는 종전대로 끈 채입니다 — 일반 방문자의 404 가 관리자 엔드포인트 요청으로 번지지 않게.
- (engine-v1.99.5) 같은 폴백을 **편집기 부품 목록(팔레트)** 이 쓰는 매니페스트에도 둡니다(`LayoutEditorChrome`). 위 `ComponentRegistry` 폴백은 **등록**용 매니페스트만 덮었고, 팔레트·중첩 판정이 쓰는 매니페스트는 공개 `GET /api/templates/{식별자}/components.json` 을 따로 불러 `!response.ok` 면 그대로 끝냈습니다. 그래서 그 응답이 404 이면 `templateManifest` 가 null 로 남고 `mergeExtensionManifestEntries(null, …)` 이 확장 등재분까지 함께 버려, 도구줄 「요소 추가」를 눌러도 부품이 **하나도 보이지 않았습니다**(실측: 같은 조작에서 공개 200 일 때 153개 ↔ 404 일 때 0개, 안내 배너 없이). 이제 404 면 `fetchAdminEditorJson(식별자, 'components')` 로 다시 받습니다. 잠금: E2E `inactive-template-editor-palette.spec.ts` — 공개 응답을 404 로 가로채도 팔레트가 차고(관리자 경로 200), 폴백을 지우면 0 으로 red 가 되는 것을 검산했습니다.
- (engine-v1.99.5) 같은 폴백을 **레이아웃 문서**에도 둡니다(`useLayoutDocument`). 위 네 종(부품 정의·문구·명세·`template.json`)을 관리자 경로로 복구한 뒤에도 꺼 둔 템플릿을 편집기로 열면 캔버스가 「레이아웃을 찾을 수 없습니다」로 끝나 편집 자체가 성립하지 않았습니다 — 레이아웃 문서 공개 경로(`GET /api/layouts/{템플릿}/{이름}`)가 꺼진 템플릿에 404 이기 때문입니다. 이제 그 404 에서 `GET /api/admin/templates/{식별자}/editor/layout/{이름}` 로 다시 받습니다. 그 경로는 공개 경로와 **같은 산출**(병합·확장 적용·출처 메타)을 내므로 주입 조각의 잠금 판정이 그대로 유지됩니다 — 관리자 레이아웃 CRUD 라우트는 출처 메타가 없어 이 자리를 대신할 수 없습니다. 꺼진 템플릿의 부품 번들(JS)은 종전대로 내주지 않으므로 그 템플릿 부품은 캔버스에 그려지지 않습니다(골격·팔레트·속성까지 동작). 잠금: E2E `inactive-template-editor-palette.spec.ts` — 공개 404 → 관리자 200 이면 그 문구가 없고, 관리자 경로까지 404 로 가로채면 문구가 되돌아오는 쌍으로 검산했습니다.
- (engine-v1.99.5) **레이아웃 편집기 캔버스**가 템플릿 설정 화면을 그릴 때도 그 템플릿 설정 묶음을 싣습니다(`PreviewCanvas`). 설정 화면 레이아웃은 활성 관리자 템플릿에 `{소유}.template_settings` 로 교차 등록돼 편집기 트리에 그대로 보이는데, 그 화면의 부품은 소유 템플릿의 설정 묶음 IIFE 가 **싱글톤**에 등록합니다. 캔버스는 격리 `ComponentRegistry` 를 쓰고 `applyExtensionComponents()` 를 자산 부트스트랩 때 **한 번만** 부르므로, 부팅 전수 선적재를 걷어낸 뒤로는 그 한 번에 아무것도 들어오지 않아 **미리보기 본문이 오류도 없이 비었습니다**(실측: 묶음 요청 0건 · 「부품을 모른다」 안내 0건 · 캔버스 요소 89). 이제 설정 화면을 고르면 그 묶음을 싣고 격리 인스턴스에 다시 반영한 뒤 그 서브트리를 한 번 재마운트합니다(`scriptsReady` 를 key 에 넣는 기존 선례와 같은 모양) — 자산 부트스트랩 전체를 다시 돌리지 않아 매니페스트·CSS·사전을 다시 받지 않습니다. 실측: 묶음 **2건 200** · 시트 1장 · 화면 뿌리 실재 · 캔버스 요소 **133** · 글자 89 → **335** · 콘솔 error 0. 잠금: E2E `template-settings-editor-preview.spec.ts`(대조군이 묶음을 안 받는 것까지 단언 — 적재를 지우면 red).
- (engine-v1.99.5) 설정 묶음 CSS 의 적용 범위를 **전 전환 경로에서** 바로잡습니다. ① 적용 범위 전환을 `handleRouteChange()` 안의 두 `throw`(`LayoutLoader` 미초기화·`route.layout` 부재)보다 **앞**으로 올렸습니다 — 그 throw 는 오류 화면을 그리는데 토글이 뒤에 있으면 앞 화면(설정 화면) CSS 가 켜진 채 남았습니다. ② 적재가 끝난 뒤의 재적용을 `reapplyTemplateSettingsCssScope()` 로 바꿔 **적용 범위의 주인이 그대로일 때만** 다시 켭니다 — 화면 전환 세대 비교만으로는 「경로 없음」·「인증 확인 불가」 화면으로 빠진 경우를 걸러내지 못해(그 두 핸들러는 세대를 올리지 않습니다) 뒤로 가기로 없는 주소에 닿는 사이 적재가 끝나면 오류 화면 위에 그 CSS 가 다시 켜졌습니다. ③ 끌 대상 모집단을 「이미 실었다」 집합이 아니라 **문서의 `<link>`** 에서 파생합니다 — 그 집합은 CSS·JS 둘 다 성공해야 채워지므로, CSS 는 실렸고 JS 만 실패한 묶음은 `<link>` 가 문서에 있는데도 끌 방법이 없었습니다(같은 기전이 부분 실패 경로에 남았습니다). 잠금: `ModuleAssetLoader.templateSettingsBundles.test.ts`(부분 실패 끄기·주인 바뀐 뒤 재적용 거부) · `TemplateApp.templateSettingsBundle.test.ts`(레이아웃 이름 부재 이동도 먼저 끈다).
- (engine-v1.99.5) 설정 묶음 CSS 를 끄는 처리를 **「경로 없음」·「인증 확인 불가」 화면 처리에도** 둡니다(`handleRouteNotFound`·`handleAuthUnavailable`). 적용 범위 전환은 `handleRouteChange()` 안에서만 불렸는데, 라우터는 맞는 라우트가 없으면 `routeChange` 를 내지 않고 `routeNotFound` **만** 냅니다(`Router.executeNavigation()` 의 `if (!matchResult) { emit('routeNotFound'); return; }`) — 인증 확인 불가도 같습니다. 그래서 설정 화면에서 없는 주소(오타·오래된 북마크)로 이동하면 그 템플릿 `settings.css` `<link>` 가 **켜진 채** 오류 화면에 남아, 스타일을 화면 뿌리 안으로 좁히지 않은 제3자·설치본 템플릿이면 그 화면 배치가 공개 #167 과 같은 기전으로 틀어졌습니다. 이제 세 전환 길 모두가 같은 규칙으로 끕니다. 잠금: 단위 `TemplateApp.templateSettingsBundle.test.ts`(두 길의 호출을 지우면 각각 red) · E2E `template-settings-scope-on-error-screen.spec.ts`(설정 화면 → 없는 주소 SPA 이동 뒤 `<link>.disabled`, 호출을 지운 번들로는 red).
- (engine-v1.99.5) 같은 폴백을 **확장 조각 편집의 호스트 레이아웃**에도 둡니다(`useExtensionDocument.fetchHostLayout`). 위 레이아웃 문서 폴백은 라우트·base 편집이 쓰는 `useLayoutDocument` 만 덮었고, 레이아웃 확장 조각 편집은 조각이 올라탈 **호스트 화면 전체**를 같은 공개 경로로 따로 받아 `if (!response.ok) return null` 로 끝냈습니다. 그래서 꺼 둔 템플릿의 확장 조각을 트리에서 고르면 `editability` 가 `pending` 에 머물고 `document.raw` 가 `{}` 라 **캔버스가 오류 문구도 없이 빈 채로 멈췄습니다**(실측: 공개 404 ×2 ↔ 관리자 재요청 1건뿐). 이제 404 면 `GET /api/admin/templates/{식별자}/editor/layout/{호스트}` 로 다시 받습니다 — 같은 산출이라 병합·잠금 매트릭스가 그대로 성립합니다. 잠금: 단위 `layout-editor/__tests__/hooks/useExtensionDocument.test.ts`(폴백을 지우면 `editability` 가 `pending` 으로 red) · E2E `inactive-template-extension-host.spec.ts`(공개 404 마다 관리자 200 이 짝지어 나가고, 관리자 경로까지 404 면 오류 문구가 되돌아오는 쌍).
- (engine-v1.99.5) 설정 묶음 CSS 가 **적재가 끝난 뒤에야 생기는 `<link>`** 까지 지금 적용 범위를 따르게 합니다(`ModuleAssetLoader.loadTemplateSettingsBundle` 의 마무리). `loadBundleCss()` 는 `<link>` 를 `disabled` 없이 만들고 로더는 만드는 시점에 주인을 보지 않으므로, 설정 화면이 열리는 동안 다른 메뉴를 누르거나 오류 화면으로 빠지면 그 `<link>` 가 **아무도 끄지 않는 채** 다음 화면에 적용됐습니다(늦게 끝난 적재의 재적용은 「되돌리지 않는다」만 해서 끄는 주체가 없었습니다). 이제 적재가 끝날 때 — 실패해 CSS 만 남은 경우도 — 적용 범위를 지금 주인으로 다시 선언합니다. 잠금: `ModuleAssetLoader.templateSettingsBundles.test.ts` 2건(그 마무리를 지우면 두 건이 red).
- (engine-v1.99.5) 설정 화면 **진입이 실패해 오류 화면이 뜨는 길**에서도 그 CSS 를 끕니다(`handleRouteChange` 의 `catch`). 진입 토글이 주인을 그 템플릿으로 켠 뒤 레이아웃·데이터 단계가 throw 하면 지금 그려지는 것은 오류 화면인데 그 CSS 가 켜진 채 남았고, `showRouteError()` 가 화면 전환 세대를 올리지 않아 늦게 끝난 적재의 재적용이 세대·주인 비교를 모두 통과해 **오류 화면 위에 다시 켰습니다**. 밀린 처리에서는 건드리지 않습니다(새 화면이 이미 자기 주인을 선언했습니다). 잠금: `TemplateApp.templateSettingsBundle.test.ts` 2건(그 한 줄을 지우면 두 건이 red).
- (engine-v1.99.5) 부품 번들(IIFE) 주소를 **서버가 내주지 않는** 템플릿도 편집기가 열 수 있게 합니다(`ComponentRegistry.loadComponents(..., { allowMissingBundle })`). 꺼진 템플릿에는 그 주소를 아예 내지 않는 것이 결정인데(`<script src>` 가 Authorization 헤더를 실을 수 없다), `loadComponentBundle()` 이 전역 변수 부재를 **무조건** `BUNDLE_NOT_LOADED` 로 던져 `loadComponents()` 가 `LOAD_FAILED` 로 재포장하고, 편집기 자산 부트스트랩의 `catch` 가 그것을 네트워크 오류로 감싸 캔버스 대신 「네트워크 연결을 확인해 주세요」 패널이 떴습니다 — 원인과 무관한 문구이고, 꺼진 템플릿을 위해 만든 관리자 경로 폴백(부품 정의·문구·명세·`template.json`·레이아웃 문서·확장 조각 호스트)이 **그 화면에 도달하지 못했습니다**(실측 2026-12-03: 꺼진 템플릿 캔버스 부재 + 오류 패널 실재 · 화면 목록은 149항목으로 정상 ↔ 켜진 템플릿 캔버스 835요소). 이제 호출자가 「서버가 주소를 내지 않았다」를 확인했을 때만(`useEditorTemplateAssets` 의 `manifest.js` 빈 목록) 그 플래그를 켜고 매니페스트만으로 로드를 끝냅니다 — 주소가 왔는데 주입이 실패한 경우에는 종전대로 던져 원인이 드러납니다. 전역 변수가 있으면 건너뛰지 않고 그 번들로 등록합니다(판정은 `loadComponentBundle()` 과 같은 이름 생성기·같은 검사). 실측(고친 뒤): 꺼진 템플릿 오류 패널 **없음** · 캔버스 실재(골격 8요소) ↔ 켜진 템플릿 264요소. 잠금: `__tests__/ComponentRegistry.missingBundle.test.ts` 3건(플래그 없이는 던진다·있으면 끝낸다·전역이 있으면 그 번들로) · E2E `inactive-template-editor-opens.spec.ts`(가드를 지운 번들로 다시 구우면 그 오류 패널이 되돌아와 red).
- (engine-v1.99.5) **레이아웃 편집기 캔버스**가 설정 CSS 적용 범위와 설정 화면 문구를 직접 다룹니다(`PreviewCanvas`). 편집기는 라우터 매칭을 거치지 않아 `routeChange` 가 한 번도 발행되지 않으므로 ① 끄기를 아무도 부르지 않아 설정 화면을 한 번 고르면 그 CSS 가 **편집기에 머무는 동안 켜진 채 남고**(다른 템플릿을 더 고르면 누적) ② 문구는 공개 다국어 응답에서 빠진 뒤 편집기에 대신 받는 통로가 없어 미리보기 글자가 부품에 박힌 대체 문구로 떴습니다. 이제 고른 레이아웃이 설정 화면이면 그 템플릿을 주인으로 선언하고 문구를 관리자 인증 경로로 함께 받으며, 설정 화면이 아닌 레이아웃을 고르면 적용 범위를 끕니다. 잠금: `PreviewCanvas.templateSettingsScope.test.tsx` 4건(토글 effect 를 지우면 3건, 문구 적재를 지우면 1건이 red).

## [engine-v1.99.4] - 2026-11-29

### Fixed

- (engine-v1.99.4) 렌더러가 많은 화면에서 키 1개마다 렌더러 수만큼 화면 상태 `_local` 을 통째로 복사하던 비용을 줄였습니다. 자식 렌더러는 `deepMergeState(부모 _local, 부모 _local 의 얕은 사본)` 으로 화면 문맥을 만드는데, 같은 값끼리의 깊은 병합이라 결과는 부모와 값이 같은데도 일반 객체를 렌더러마다 전부 새로 만들었습니다(관리자 환경설정 회원 탭은 렌더러 1,737개 — 키 1개에 이 병합만 0.3~0.5초). 이제 `mergeChildRenderLocal` 이 `dynamicState` 가 부모 `_local` 의 얕은 사본이고 부모 `_local` 이 이미 「일반 객체로만 된」 병합 결과(WeakSet 표식)이면 복사하지 않고 그대로 씁니다. 표식은 얕은 사본과 실제로 병합한 결과와, 표식 있는 값에 일반 객체로만 된 `__g7ForcedLocalFields` 를 얹은 결과(`mergeForcedRenderLocal`)에만 붙고 루트 렌더러 합성 결과에는 붙지 않아, 루트 바로 아래 자식은 종전처럼 실제 병합하고(다시 그릴 때마다 새 객체) 그보다 깊은 렌더러가 그 객체를 함께 씁니다. 값·다시 그리는 렌더러 집합·횟수·저장소 A/B·pending·forced·override 처리는 그대로이고, 얕은 사본이 아닌 입력(슬롯처럼 등록 때 붙잡은 문맥과 지금 문맥을 함께 받는 렌더러)과 Date·클래스 인스턴스가 섞인 값은 종전대로 병합합니다. 렌더러 `_local` 의 중첩 객체를 제자리에서 바꾸는 코드는 엔진·번들 확장에 없습니다 — 바꾸는 경로를 더하면 공유 전제가 깨집니다. 오래된 구조라 특정 커밋의 회귀가 아닙니다. 잠금: `DynamicRenderer.childLocalShare.test.tsx`(실물 렌더러 fiber 로 깊은 렌더러의 `_local` 공유·값 동치·반복 행·세대가 다른 문맥 쌍·forced·errors·Date), `StateMerge.renderLocal.test.ts`(입력 모양 9종 사슬 동치), E2E `engine-render-local-share.spec.ts`.
- (engine-v1.99.4) 문자열만으로 결과가 정해지는 판정 세 가지를 문자열별로 캐시합니다 — `hasPipes`(파이프 포함), `extractSingleBinding`(단일 `{{…}}` 바인딩과 안쪽 식), `mergeClasses` 의 클래스 토큰 그룹·변형 분류. 렌더러마다 같은 식·클래스를 다시 훑던 비용(요소가 많은 화면에서 키 1개에 각각 약 0.1초)을 줄입니다. 값을 담지 않는 판정 캐시라 화면 문맥과 무관하며, 1,000자(클래스 토큰은 200자) 넘는 문자열은 캐시하지 않고 상한을 넘으면 비웁니다. 클래스 캐시는 확장 앞글자 목록(`G7Config.extensionClassPrefixes`) 내용이 바뀌면 비웁니다. 잠금: `PureStringCaches.test.ts`.
- (engine-v1.99.4) 관리자 환경설정 회원 탭 보이는 입력 칸 7개의 키 1개당 엔진 CPU 가 칸별 580~935ms → 236~316ms, 긴 작업 합이 376~632ms → 148~209ms 로 줄었습니다(engine-v1.99.3 번들과 교대 6회, 중앙값). 렌더러가 적은 마이페이지 회원정보 수정 15칸은 바로 붙은 구·신 쌍의 합 기준 6쌍 중 5쌍에서 10~30% 줄었습니다(이 복사의 몫이 작다). 키 1개에 커밋이 세 번(입력칸의 저장소 A setState · 자동바인딩 B 쓰기의 render:true 승격 루트 다시 그리기 · `[dataContext._local]` 효과의 A 정리)인 구조는 그대로라 긴 작업 약 0.15~0.2초가 남습니다.

### Changed

- (engine-v1.99.4) 자동바인딩 칸의 저장소 B 쓰기(`performStateUpdate` 의 `setLocal(patch, { render: false })`)가 render:true 로 승격되는 것은 의도된 계약임을 주석과 시험으로 못박았습니다. 이 호출에 `selfManaged: true` 를 줘 승격을 빼면 키당 다시 그리기가 줄지만, 다른 루트 렌더러가 친 값·hasChanges 를 다음 루트 다시 그리기까지 보지 못하고, override 키·forced 필드가 비워지지 않아 같은 화면 다시 받기(initLocal) 뒤 칸이 앞서 친 값으로 덮이며(화면 ≠ 상태), 다음 칸 입력이 그 앞 값을 B 에 되써 서버 값이 사라집니다. 검토 중 그렇게 바꿔 보았다가 되돌렸고, `TemplateApp.autoBindingRootRerender.test.tsx`(다른 루트·다시 받기·응답 도중 입력)가 잠급니다. 코드 동작은 바뀌지 않습니다.

## [engine-v1.99.3] - 2026-11-28

### Fixed

- (engine-v1.99.3) 반복(`iteration`)·정렬 목록(`sortable`) 행 아래에서 computed 스코프 물려받기(engine-v1.74.0)가 적용되지 않아, 행 아래 첫 렌더러마다 computed 전체를 다시 계산하던 문제를 고쳤습니다. 행 문맥은 `{ ...부모 문맥, 행 변수 }` 라 물려받기 조건 「부모가 넘긴 문맥 그대로」 가 같은 객체 비교로 늘 거짓이었고, 정렬 목록에 `wrapperElement` 가 있으면 itemTemplate 의 자식(칸)이 각각 첫 렌더러라 칸마다 계산했습니다. 관리자 환경설정 › 회원 탭(회원 항목 표)에서 키 1개에 재계산 1,204회·표현식 평가 45,898회·긴 작업 약 1초 × 2 로 모든 입력칸이 버벅였습니다. 이제 행 문맥을 표시해 두고(`markIterationContext`), computed 정의가 그 행 변수(`item_var`·`index_var`·`{item_var}_index`, sortable `itemVar`·`indexVar`)를 바깥 문맥에서 읽지 않으면 부모 값을 물려받습니다. 읽는지 여부는 식 AST 의 자유 식별자로 판정하고(새 `collectFreeIdentifiers` — 식 안 함수 인자·점 뒤 이름·일반 객체 키는 제외), 파이프 식·`$switch` 객체·해석 못 하는 식은 이름이 글자로 나타나면 읽는 것으로 보고 종전대로 행마다 계산합니다. 행 변수를 읽는 computed 는 종전처럼 행별 값입니다. 같은 화면 실측: 재계산 1,204 → 1회, 표현식 평가 45,898 → 9,808회(2,034 → 114ms), 긴 작업 1,087+1,028 → 182+207ms. 안전 스위치 `computedScopeInheritance: false` 는 종전대로 물려받기 전체를 끕니다. 발생 시점: engine-v1.74.0(물려받기 도입 때 반복 행을 계산 경계로 둠, 7.1.x 부터 출시본 포함). 회귀 잠금: `DynamicRenderer.computedScopeIteration.test.tsx`(9건, 수정 전 엔진에서 3건 실패 확인), `ComputedEvaluator.test.ts` 「반복 행 문맥 물려받기 판정」(3건) (DynamicRenderer.tsx, helpers/ComputedIterationScope.ts 신설, helpers/ComputedEvaluator.ts, SafeExpressionEvaluator.ts)

## [engine-v1.99.2] - 2026-11-25

### Fixed

- (engine-v1.99.2) 표시 조건(`if`)이 거짓이라 그릴 내용이 없는 노드에 `blur_until_loaded` 가 있으면 흐림 래퍼 `<div>` 가 빈 채로 DOM 에 남던 문제를 고쳤습니다. 이 빈 div 가 flex 행의 자식으로 세어져, 양 끝 정렬(`justify-between`) 행에서는 값이 가운데로 밀렸고(관리자 환경설정 › 정보 탭 「시스템 사양」 메모리·디스크 — 값 칸을 if 3분기로 나누고 마지막 「받는 중」 분기에만 흐림이 있음, 회원·스케줄·큐 목록의 건수가 추정치일 때) `gap` 행에서는 여백이 하나 더 생겼습니다. 이제 내용이 null 이면(if 거짓·미등록 컴포넌트·배열이 아닌 iteration 소스) 래퍼도 그리지 않습니다. 내용이 있을 때의 래퍼·흐림·그리드 클래스 이전은 종전과 같고, 훅·상태 저장소·캐시는 건드리지 않습니다. 발생 시점: 래퍼를 늘 그리는 구조는 2026-05 이래 잠재해 있었고, 2026-11-16 에 if 분기의 받는 중 자리표시에 흐림을 붙이면서 화면에 드러났다(7.2.0 출시본 포함). 회귀 잠금: `DynamicRenderer.blurWrapperIfFalse.test.tsx`(3건, 수정 전 엔진에서 1건 실패 확인) (DynamicRenderer.tsx)

## [engine-v1.99.1] - 2026-11-24

### Fixed

- (engine-v1.99.1) 레이아웃 편집기 스타일 탭에서 공통(기본)이 정렬 박스(flex)인 노드를 태블릿·모바일 같은 화면 폭 탭으로 보면 늘 「정렬 박스로 만들기」 단추만 보였고, 눌러도 아무것도 기록되지 않아 그 폭에서만 정렬 박스를 끌 방법이 없었습니다. 화면 폭 탭의 켜짐 판정(`isNodeFlexEnabled`)이 구간에 명시 설정이 있어야만 켜짐으로 봤는데, engine-v1.98.0 의 classMerge 가 기본과 같은 토큰을 구간에 쓰지 않기 때문입니다. 이제 구간에 className 이 있으면(통째 교체 값 또는 기본 + classMerge 실효값) 그 값으로, 없으면 그 폭이 이어받는 기본값으로 판정합니다. 해제는 종전대로 명시 해제 토큰(`block`)을 그 폭에 기록해 기본 상속을 끊습니다. 발생 시점: engine-v1.98.0(classMerge 도입). 회귀 잠금: `flexModel.test.ts`(상속 true, 구간 off 토큰 false, 기본 비flex false), `s7-property-controls.test.tsx`(상속된 flex 해제 시 모바일 실효값 block). 수정 전 코드에서 2건 실패 확인. E2E `property-editor-scope.spec.ts` T14 (flexModel.ts)

## [engine-v1.99.0] - 2026-11-23

### Added

- (engine-v1.99.0) 디버그 모드(`G7Config.debug`)에서 같은 DOM id 가 화면에 여러 개 생기면 콘솔에 `[G7] 같은 DOM id 가 화면에 여러 개 있습니다` 경고를 냅니다(`{id, count, pathname}`). 문서 body 의 DOM 변화를 지켜보다 변화가 멈추고 1초 뒤 한 번 세고, 같은 경로·같은 id 는 한 번만 알리며 경로가 바뀌면 다시 셉니다. 디버그 모드가 꺼져 있으면 감시 자체를 만들지 않습니다. 모달·시트를 연 상태처럼 화면을 조작해야 생기는 중복도 이 경고로 드러납니다. 회귀 잠금: `devDuplicateIdMonitor.test.ts`(6건) (devDuplicateIdMonitor.ts, template-engine.ts)

### Fixed

- (engine-v1.99.0) 같은 확장 조각이 한 화면의 확장점 여러 곳에 주입되면 조각 안 노드의 정적 id 가 DOM id 로 그대로 나가 같은 id 가 여러 개 생기던 문제를 고쳤습니다. 관리자 게시글 상세의 `ckeditor5_content_css_injector` 가 본문과 답글 수만큼(실측 4개), 알림 정의 탭의 비즈뿌리오 행 표시가 행 수만큼, 회원 항목의 주소 검색 버튼이 주소형 항목 수만큼 겹쳤습니다. 이제 확장점 호스트 아래에서 그려지는 노드(주입 조각과, 주입이 없을 때 그려지는 기본 내용 `default` 모두)의 **보간 없는 정적 노드 id** 는 DOM 에 `{원래 id}__{가장 가까운 호스트 확장점의 DOM id}` 로 나갑니다(새 `ExtensionIdScopeContext`·`scopeExtensionNodeId`). 중첩 확장점은 가장 가까운 호스트가 이기고 호스트 자신의 id 도 바깥 scope 로 스코프됩니다. 셀·반복 항목 렌더(`renderItemChildren`)의 확장점 호스트는 React 트리의 scope 를 상속하는 `CellExtensionHost` 로 그립니다. **바뀌지 않는 것**: `{{…}}` 로 보간한 id, 명시한 `props.id`(g7.html 의 `id="…"`), 엔진 내부 식별(findById·slot 등록·DevTools·편집기 editorPath, 서버의 target_id 주입)은 원본 id 그대로입니다. 조각 노드를 DOM 으로 정확히 찾아야 하면 조각이 `id` 속성을 직접 지정하거나 접두어 셀렉터(`[id^="원래id__"]`)를 씁니다. 발생 시점: 확장점 주입 도입 이래 계속(엔진 버전 특정 불가). 회귀 잠금: `ExtensionIdScope.test.tsx`(9건, 수정 전 엔진에서 5건 실패 확인) (ExtensionIdScope.tsx, DynamicRenderer.tsx, helpers/RenderHelpers.ts)

## [engine-v1.98.0] - 2026-11-21

### Added

- (engine-v1.98.0) 레이아웃 노드 `responsive.{key}.classMerge` — 그 구간에서 바뀐 클래스만 기본 className 에 덧붙입니다(마크업 `<responsive on="portable" class-merge="p-6"/>`). 종전 구간 `props.className` 은 기본 className 을 통째로 교체해, 패딩 하나만 바꿔도 클래스 전체를 다시 적어야 했습니다(번들 레이아웃 재작성 2,415구간). 병합은 `mergeClasses` 의 충돌 교체 규칙(같은 축·같은 변형 토큰만 교체, 확장 앞글자를 떼고 판정)을 쓰고 같은 토큰은 한 번만 남깁니다(새 공용 함수 `StyleHelpers.applyResponsiveClassMerge`). 적용 순서: 구간 매칭 → props 얕은 병합(구간 `class` 가 있으면 종전대로 교체) → 바인딩 해석 → classMap → classMerge(`RenderHelpers.resolveResponsiveClassMergeValue` 로 바인딩 해석). DynamicRenderer 와 셀·반복 항목 렌더(`renderItemChildren`)가 같은 순서로 적용하고, SEO 봇 렌더(`App\Support\Style\ClassMerger`)와 공용 픽스처 `tests/Fixtures/class-merge/cases.json` 로 같은 결과를 증명합니다. props 의 형제 키라 구버전 엔진은 무시하고 DOM 으로 새지 않습니다. 단계 숫자가 없는 색 이름(`bg-white`·`text-white`)은 종전 규칙대로 색 그룹에 걸리지 않아 교체되지 않습니다. 회귀 잠금: `DynamicRenderer.responsiveClassMerge.test.tsx`(9건), `RenderHelpers.responsiveClassMerge.test.tsx`(4건), `StyleHelpers.classMergeParity.test.ts`(픽스처 30사례) (helpers/StyleHelpers.ts, helpers/RenderHelpers.ts, DynamicRenderer.tsx)

### Changed

- (engine-v1.98.0) 레이아웃 편집기 디바이스 탭의 className 편집이 기본 대비 바뀐 토큰만 `responsive.{bp}.classMerge` 로 저장합니다. 종전 「B안 시드」는 처음 편집할 때 기본 className 전체를 구간 `props.className` 에 복사해, 기본값을 나중에 바꿔도 구간이 따라가지 않았고 운영자 화면에도 같은 문자열 반복이 쌓였습니다. 덧붙이기로 나타낼 수 없는 편집(기본 토큰을 지우기만 함)과 기본 className 에 바인딩이 있는 노드, 이미 구간 `props.className` 을 가진 구간은 종전처럼 통째 교체로 읽고 씁니다(한 구간에 두 방식을 섞지 않음). 표시점·「기본값으로 초기화」도 classMerge 를 인식합니다. 회귀 잠금: `recipeEngine.scope.test.ts`, `styleScope.test.ts` 「classMerge 구간」 (layout-editor/spec/styleScope.ts, layout-editor/spec/recipeEngine.ts)
- (engine-v1.98.0) DevTools 의 폭 접두 안내(StyleTracker 「폭 조건 없는 hidden」, TailwindValidator 폭 접두 경고)가 구간 className 통째 교체 대신 `<responsive on="…" class-merge="…"/>` 로 바뀐 클래스만 덧붙이라고 권합니다 (devtools/StyleTracker.ts, devtools/TailwindValidator.ts)

### Fixed

- (engine-v1.98.0) 노드 `responsive.{key}.classMap` 이 무시돼 그 구간에서 classMap 클래스가 조용히 빠지던 문제를 고쳤습니다. 이제 구간 classMap 이 기본 classMap 을 대신합니다. 셀·반복 항목 렌더 경로는 classMap 자체를 적용하지 않았는데, 이제 DynamicRenderer 와 같은 순서로 적용합니다(번들 레이아웃의 셀 정의·구간 classMap 사용은 0건이라 기존 화면은 바뀌지 않습니다). 발생 시점: responsive 도입(engine-v1.1.0) 이후 줄곧, 7.2.0 출시본 포함. 회귀 잠금: `DynamicRenderer.responsiveClassMerge.test.tsx` 「구간 classMap」, `RenderHelpers.responsiveClassMerge.test.tsx` 「셀 노드 classMap」 (DynamicRenderer.tsx, helpers/RenderHelpers.ts)

## [engine-v1.97.1] - 2026-11-21

### Fixed

- (engine-v1.97.1) 휴대폰에서 다른 앱(카카오톡 로그인·카드앱 결제·본인확인 앱)을 다녀와 브라우저로 돌아오면 사용자 화면이 PC 모양으로 축소되어 굳고 새로고침해야 풀리던 문제를 고쳤습니다. 원인: 반응형 폭 싱글톤(`ResponsiveManager`)이 모듈을 불러올 때 `window.innerWidth` 를 한 번 읽고 `resize` 때만 다시 읽었습니다. 화면이 가려진 채 페이지를 불러오면 기기 폭이 아닌 값을 읽을 수 있고, PC 화면이 한 번 그려지면 모바일 브라우저가 전체가 보이도록 화면을 축소해 `innerWidth`(보이는 영역 폭)가 부풀어(실측 390 → 909) 다음 `resize` 에서도 그 값을 다시 읽어 태블릿·PC 폭에 머물렀습니다. 발생 시점: 반응형 도입(`e2417c7424`) 이후 줄곧, 7.2.0 출시본 포함. 바뀐 판정: 새 순수 함수 `measureViewportWidth()`(`viewportMeasure.ts`)가 평소에는 `innerWidth` 를 쓰고(PC 세로 스크롤 막대·브라우저 확대·소수 배율 경계 1023/1024 — 종전과 같은 값), CSS 폭(미디어 쿼리)이 `innerWidth` 와 어긋나고 레이아웃 기준 폭(`documentElement.clientWidth`)과 맞으면 레이아웃 기준 폭을 씁니다(±2px). 재측정 계기에 `visibilitychange`(보일 때만 — 즉시 + 250ms 후속 1회)·`pageshow`(즉시 + 250ms 후속)를 더했고, 폭이 같으면 구독자에게 알리지 않습니다(`_setWidthForTesting` 은 종전처럼 늘 알림). `remeasure()` 공개, `destroy()` 가 세 수신기·디바운스·후속 타이머를 모두 걷습니다. 자산 실패 배너의 모바일 배치 판정도 같은 측정을 씁니다. 회귀 잠금: `viewportMeasure.test.ts`(V1~V9), `ResponsiveManager.backgroundReturn.test.ts`(M1~M9 — 수정 전 7건 red), `ResponsiveContext.realManager.backgroundReturn.test.tsx`(C1 — 수정 전 red), `troubleshooting-components.test.ts` 「[사례 2] 앱 전환 복귀 후 PC 배율」, `AssetFailureNotice.test.ts` 「innerWidth 980 · 레이아웃 390 → 세로 배치」, E2E `tests/Playwright/specs/responsive-zoomed-out-return.spec.ts` (viewportMeasure.ts, ResponsiveManager.ts, AssetFailureNotice.ts)

## [engine-v1.97.0] - 2026-11-19

### Changed

- (engine-v1.97.0) 운영 화면의 레이아웃 편집 진입 단추(`EditEntryFab`)를 왼쪽 아래에서 오른쪽 아래로 옮기고, 「✎ 레이아웃 편집」 글자 단추 대신 글자 없는 원형 아이콘 단추(화면 구획 + 연필 SVG, 지름 44px)로 바꿨습니다. 보이는 이름은 `aria-label`, 설명은 `title` 로 줍니다. 자리 계산(`computeEditEntryFabOffset`)은 `{ right, bottom }` 을 돌려주고, 왼쪽 관리자 사이드바 대신 오른쪽 옆 패널을 비키며, 뷰포트 폭은 세로 스크롤 막대를 뺀 `documentElement.clientWidth` 로 잽니다. 호스트는 더 이상 `useResponsive()` 를 읽지 않습니다(폭에 따른 모양 차이가 없어짐).

### Added

- (engine-v1.97.0) 환경설정 > 일반 「레이아웃 편집 단추」(`general.layout_edit_button_enabled`, 기본 켜짐)로 단추를 끌 수 있습니다. 렌더 트리(renderTemplate·updateTemplateData)가 `isEditEntryButtonEnabled(_global)` 로 `_global.settings.general` 을 먼저, 없으면 셸 `G7Config.settings.general` 을 읽어 호스트에 `enabled` 로 넘깁니다 — 환경설정 저장 성공 갈래가 `_global.settings` 를 바꾸므로 새로고침 없이 바로 사라지거나 나타납니다. 값이 없는 옛 서버에서는 켜진 것으로 봅니다. 회귀 잠금: `template-engine.editEntryFab.test.tsx`(설정 저장 즉시 반영·셸 설정 꺼짐), `useEditEntryFab.placement.test.ts`, `EditEntryFab.test.tsx`.

## [engine-v1.96.5] - 2026-11-18

### Fixed

- (engine-v1.96.5) 레이아웃 편집기에서 슬롯이 둘 이상인 자식 레이아웃(홈·게시판 목록·쇼핑 목록·상품 상세·카테고리 — 7.2.0 에 `page_top` 슬롯이 생김)을 편집해 저장하면 「저장됨」(PUT 200)인데 편집분이 하나도 저장되지 않던 문제를 고쳤습니다. 저장 마스킹(`stripInheritedFromLayoutContent`)이 슬롯 래퍼의 슬롯 이름을 몰라 슬롯이 둘 이상이면 원본 slots 를 그대로 보냈습니다. 서버가 편집 모드 응답의 슬롯 래퍼에 `__slot` 을 달고(`LayoutService::replaceSlots`), 저장 마스킹이 래퍼별로 편집분을 모읍니다. 표식이 없는 응답(옛 서버)은 종전 폴백. 발생 시점: 다중 슬롯 화면이 생긴 이번 7.2.0 개발 중. 회귀 잠금 `layout-editor/__tests__/utils/multiSlotSave.test.ts`(수정 전 1건 red — `expected 'lg' to be 'md'`)·`tests/Unit/Services/LayoutServiceSlotMarkerTest.php` (layout-editor/utils/layoutTreeUtils.ts, app/Services/LayoutService.php)

## [engine-v1.96.4] - 2026-11-18

### Fixed

- (engine-v1.96.4) 검수 서버(실행 역할 stage)에서 시각 레이아웃 편집기 머리에 「검수용 저장」 안내 띠를 보입니다 — 이 편집기에서 저장한 레이아웃은 검수 서버 표에만 남고 운영 사이트에 반영되지 않습니다. 종전에는 관리자 화면 상단 띠와 코드 편집 화면에만 안내가 있고 시각 편집기 셸은 실행 역할을 읽지 않았습니다. 셸 설정 `G7Config.appConfig.runtime_role` 을 읽는 표시 전용 부품이라 상태 저장소를 거치지 않습니다(새 문구 `layout_editor.chrome.stage_banner`). 발생 시점: 검수 서버 역할이 생긴 이번 7.2.0 개발 중. 회귀 잠금 `layout-editor/__tests__/components/LayoutEditorChrome.stageBanner.test.tsx` (수정 전 stage 1건 red) (layout-editor/components/StageRoleBanner.tsx, LayoutEditorChrome.tsx)

## [engine-v1.96.3] - 2026-11-16

### Fixed

- (engine-v1.96.3) 레이아웃 편집기 [버전 기록] 창에서 맨 위 판이 동기화가 덮기 직전에 남긴 운영자 판(`changes_summary.before_overwrite`)이면 최신이어도 [복원] 단추를 보입니다. 종전에는 맨 위 판을 늘 「지금 적용된 판」으로 보고 단추를 숨겨, 「레이아웃 갱신」·확장 업데이트가 운영자 판을 새 판으로 덮은 직후 그 판으로 되돌릴 길이 없었습니다(관리자 코드 편집기 버전 창은 같은 조건으로 이미 보임). 저장한 사람 없이 동기화가 남긴 판(출처 `source` 있음)의 저장자는 「알 수 없음」 대신 「시스템」으로 보입니다(새 문구 `layout_editor.version_history.system_author`). 발생 시점: 덮기 전 판 기록이 생긴 이번 7.2.0 개발 중. 회귀 잠금 `layout-editor/__tests__/components/VersionHistoryModal.test.tsx` (수정 전 2건 red) (layout-editor/components/VersionHistoryModal.tsx, hooks/useLayoutVersions.ts `LayoutVersionChangesSummary`)
- (engine-v1.96.3) 레이아웃 편집기의 기기 미리보기 줄·기기 툴바·운영 화면의 편집 진입 단추 규칙을 `<style>` 요소 대신 런타임 스타일 시트(`RuntimeStyleSheet`)로 붙입니다 — 엄격한 스타일 정책(`style-src 'self'`)에서도 배치와 다크 모드가 유지됩니다. 기본 스피너 덮개는 다크 모드에서 수식 클래스 `g7-spinner-overlay--dark`(`g7-core.css`)로 어두운 배경을 씁니다. 발생 시점: 이번 7.2.0 개발 중. 회귀 잠금 `layout-editor/__tests__/noInlineStyleElement.test.tsx`, `transitionOverlay.test.ts` (layout-editor/utils/editorRuntimeStyles.ts, LayoutEditorChrome.tsx, components/DevicePreviewToolbar.tsx, components/EditEntryFab.tsx, TemplateApp.ts)

## [engine-v1.96.2] - 2026-11-16

### Fixed

- (engine-v1.96.2) 액션 `target` 의 `{{_global.*}}` 를 params 와 같이 지금의 전역 상태로 풉니다. 종전에는 params·body 는 저장소 값을, target 만 이벤트 때 잡은 전역 사본을 읽어, sequence 에서 `setState target="global"` 다음 apiCall 의 target 이 빈 값이 됐습니다 — 관리자 템플릿 목록 「레이아웃 갱신」 첫 열기에서 미리보기 요청이 현재 페이지 주소로 나가 405(다시 시도는 정상). 단계 `if`·`conditions` 분기 판정은 바꾸지 않았습니다(이벤트 때 값) — 로그인 폼의 1·2단계 상호배타, 게시판·문의 삭제 onSuccess 의 「상태 비우기 → 분기」 가 그 동작에 기댑니다. 회귀 잠금 `ActionDispatcher.sequenceGlobalFreshness.test.tsx`, 트러블슈팅 state-setstate 사례 57 (ActionDispatcher.ts)

## [engine-v1.96.1] - 2026-11-16

### Fixed

- 컴포넌트 정의를 담은 prop(Modal 고정 하단 `footer` 등) 안 단추 액션의 `$t:키|이름={{response…}}` 가 응답이 오기 전 렌더 문맥으로 미리 번역돼 인자 자리가 빈 글자로 굳던 문제를 고쳤습니다. 확장 설치 창의 서명 확인 토스트가 「(서명자: )」로 보였고, 같은 꼴의 연동 확장 안내·알림 템플릿 경고 수·게시판 일괄 적용 건수 토스트도 같은 결함군입니다. props 의 바인딩 단계(`DataBindingEngine.resolveObject`)와 반복 렌더(`RenderHelpers.resolveValue`)는 액션 정의를 건너뛰는데(engine-v1.56.0) 번역 단계(`DynamicRenderer.resolveTranslationsDeep`)만 그 안까지 내려갔습니다. 이제 번역 단계도 액션 정의를 번역하지 않고 원문 표식만 걷어(`stripRawDeep`, 반복 렌더 경로와 같음) 넘기며, 액션 안의 `$t:` 는 실행 시점에 디스패처가 번역합니다(toast·setError·showAlert·confirm, `$t:` 를 내는 식). 같은 prop 안 컴포넌트 정의의 글자는 종전처럼 번역됩니다. 결함은 응답 값을 번역 인자로 쓰는 footer 토스트가 생긴 7.1.4 부터 있었습니다 (DynamicRenderer.tsx `resolveTranslationsDeep`, 회귀: `__tests__/DynamicRenderer.propActionTranslation.test.tsx`, `templates/_bundled/sirsoft-admin_basic/__tests__/layouts/admin-install-toast-footer.test.tsx`)

## [engine-v1.96.0] - 2026-11-14

### Added

- 셸 HTML 에 실린 템플릿 설정(`G7Config.templateConfig`)을 읽는 함수와 부팅 키 목록(`TEMPLATE_BOOT_CONFIG_KEYS` = `scroll_restoration`·`errorHandling`)을 추가했습니다. 서버는 template.json 최상위 `expose` 에 선언한 키만 싣습니다(선언했는데 없는 키는 null). 엔진은 키 단위로 판단해 부팅 키가 모두 실려 있으면(값이 null 이어도) 템플릿 설정 API 를 부르지 않고, 하나라도 빠지면 종전처럼 1회 부릅니다 (template-engine/inlineTemplateConfig.ts, 회귀: `__tests__/TemplateApp.inlineTemplateConfig.test.ts`)
- 라우터에 순수 정적 매칭 `Router.matchRoutes(routes, pathname)` 를 추가했습니다. 인스턴스 `match()` 가 같은 함수를 부르므로 규칙은 같습니다. 라우터 인스턴스는 생성 때 popstate 를 구독하므로, 라우터를 만들기 전 부팅 단계에서 현재 경로의 레이아웃을 정할 때 씁니다 (routing/Router.ts)

### Changed

- 첫 화면 전 PHP 왕복을 줄였습니다. ① 부팅이 템플릿 설정을 셸 HTML 에서 읽으면 `GET /api/templates/{id}/config.json` 을 부르지 않습니다(캐시 버전은 셸 주입값 `G7Config.cache_version`). ② routes 를 받고 인증 확인이 끝나면 현재 경로의 레이아웃 요청을 `LayoutLoader.prefetchLayout()` 으로 먼저 시작합니다. 종전에는 확장 번들을 다 실은 뒤에야 레이아웃 요청이 나갔습니다. 첫 라우트 처리의 `loadLayout` 은 Promise 캐시로 같은 요청을 쓰고(실패하면 캐시에서 지워져 다시 받음), 리다이렉트·인증 필요·미리보기·매칭 없음·서버 오류 셸·레이아웃 편집기 경로와, 셸이 캐시 버전을 주지 않은 경우(저장소 버전은 낡았을 수 있어 핸드셰이크가 바꾸면 옛 버전 요청이 늦게 끝나며 현재 레이아웃 기록·캐시 항목을 건드릴 수 있다)는 미리 요청하지 않습니다. 레이아웃은 인증 헤더로 걸러지므로 인증 확인 뒤에 시작해 기존 토큰 처리(401 → 토큰 없이 재시도)를 그대로 탑니다. 토큰이 있는데 인증 확인이 통과하지 못했으면(만료 토큰) 미리 요청하지 않습니다 — 그 요청이 401 재시도의 첫 시도가 되면 실패가 캐시에서 지워진 뒤 본 요청이 「토큰이 있었다」 표시 없이 끝나 로그인 화면의 세션 만료 안내가 빠지기 때문입니다. 이를 위해 `LayoutLoader` 를 병렬 로딩 전에 만들고 셸 캐시 버전을 먼저 설정합니다(핸드셰이크로 버전이 바뀌면 `setCacheVersion` 이 비움). 첫 진입도 캐시 히트 경로라 레이아웃이 깊은 복사로 전달되고(SPA 재방문과 같음), DevTools 의 레이아웃 출처 표시는 첫 방문에도 미리 요청(`api`) 다음 `cache` 로 남습니다 — 출처 `cache` 만으로 재진입이라고 판단하지 않습니다. 레이아웃 편집기와 확장 상태 재로드(`reloadExtensionState`)는 최신 값을 확인하려고 계속 API 를 씁니다 (TemplateApp.ts `init`·`prefetchInitialLayout`, 회귀: `__tests__/TemplateApp.inlineTemplateConfig.test.ts`)
- 오류 화면 설정(`ErrorPageHandler.loadConfig`)이 셸에 실린 `error_config` 키가 있으면(null 포함) API 를 부르지 않습니다. 없으면 종전처럼 1회 부릅니다 (template-engine/ErrorPageHandler.ts)

## [engine-v1.95.0] - 2026-11-14

### Added

- 이미지 썸네일 URL 유틸(`isThumbnailableUrl`, `withThumbnailSize`, `thumbnailSrcset`, `contentSrcset`, `stripThumbnailSize`)과 확장·템플릿이 쓰는 `G7Core.thumbnail` API(`isThumbnailable(url)`, `url(url, preset)`, `srcset(url, preset)`, `contentSrcset(url)`, `contentSrcsetWithin(url, maxWidth, options)`, `contentPreset()`, `strip(url)`, `presets()`)를 추가했습니다. 같은 출처의 등록된 서빙 경로에만 규격을 붙이고, 기존 쿼리와 서명은 다시 쓰지 않습니다 (support/thumbnailUrl.ts, G7CoreGlobals.ts `initThumbnailAPI`)
- `G7Core.thumbnail.contentSrcsetWithin(url, maxWidth, { includeOriginal })` 를 추가했습니다. 본문 srcset 후보 중 원본 가로를 넘는 것을 뺍니다. 서버는 원본보다 큰 규격을 키우지 않고 원본을 보내는데 브라우저는 후보에 적힌 폭을 믿고 고르기 때문입니다. 기본은 원본 가로 이하 후보만 남기고(본문 HTML, 봇 화면 `HtmlSanitizer` 와 같은 규칙), `includeOriginal: true` 면 원본보다 작은 후보 뒤에 원본을 제 가로로 덧붙입니다(배너·팝업). 가로는 내림한 정수로 보고(원본 기술자와 후보 기술자가 겹치지 않게), 가로를 모르거나 남는 후보가 없으면 빈 문자열입니다. 템플릿 본문 이미지와 배너·팝업 플러그인이 각자 갖고 있던 후보 거르기 사본을 이 함수 하나로 모았고(이 함수가 없는 코어에서는 셋 모두 srcset 을 붙이지 않습니다), 기존 `contentSrcset(url)` 결과는 그대로입니다 (support/thumbnailUrl.ts `contentSrcsetWithin`, G7CoreGlobals.ts `initThumbnailAPI`, 회귀: `support/__tests__/thumbnailUrl.test.ts`·`__tests__/G7CoreGlobals.test.ts`)
- 내장 파이프 `thumb('규격')`, `thumbSrcset('규격')` 을 추가했습니다. 등록된 서빙 경로 주소에만 규격을 붙이고, 검색엔진 봇 렌더에도 같은 파이프가 있습니다 (PipeRegistry.ts)
- 레이아웃 편집기에 썸네일 규격 선택 위젯 `thumbnail-preset` 을 추가했습니다. 목록은 서버 규격이고 첫 항목은 「원본」(빈 값)입니다 (ThumbnailPresetControl.tsx, registerCoreWidgets.ts)
- 레이아웃 편집기의 첨부 이미지를 썸네일로 표시합니다. 이미지 선택기의 작은 칸은 `sm`, 미리보기와 첨부 관리 카드는 자르지 않는 `md` 를 받고, 타일 미리보기와 저장되는 주소는 원본 그대로입니다.
- 레이아웃 편집기 줌 도구에 「실제 크기」 토글을 더했습니다. 켜면 미리보기를 1:1 로 보고, 캔버스보다 넓으면 캔버스 안에서만 가로로 스크롤합니다. 켜진 동안 줌 슬라이더는 잠기고, 캔버스 안쪽 여백을 넓혀 선택 노드 밖 단추(위에 넣기, 공통 레이아웃 편집 등)가 스크롤 상자에 잘리지 않게 합니다 (layout-editor/components/DevicePreviewToolbar.tsx, hooks/useDevicePreview.ts `computePreviewScale`, components/PreviewCanvas.tsx, 회귀: `layout-editor/__tests__/components/DevicePreviewToolbar.actualSize.test.tsx`·`components/PreviewCanvas.fitZoom.test.tsx`)
- 레이아웃 편집기가 컴포넌트 배열 prop `footer`(확인 창 하단 단추) 안 요소를 children 과 같게 고르고, 속성을 고치고, 옮기고, 복제하고, 지웁니다. 경로 표기는 `{노드}.props.footer.{i}` 이고, 끌어 놓기 칸도 footer 안에 생깁니다. 엔진은 `__componentContext.componentPath` 로 노드 경로를 컴포넌트에 넘기고, 관리자·사용자 Modal 은 footer 단추마다 그 경로를 붙여 넘깁니다 (DynamicRenderer.tsx componentContext, layout-editor/utils/layoutTreeUtils.ts `EDITOR_PROP_SLOTS`·`PropSlotSegment`, hooks/useElementSelection.ts `parseEditorPath`, dnd/dropSlots.ts, 회귀: `layout-editor/__tests__/utils/layoutTreeUtils.propSlotFooter.test.ts`·`layouts/footer-editor-path.test.tsx`)
- 운영 화면(관리자와 사용자 사이트)에 레이아웃 편집 진입 단추를 붙였습니다. 로그인했고 레이아웃 편집 권한이 있는 사람에게만 왼쪽 아래에 보이고, 누르면 같은 탭에서 편집기를 열어 보던 화면의 라우트가 트리에서 선택됩니다. 진입 주소의 `?route=` 는 브라우저 주소가 아니라 매칭된 라우트 정의 path(`*/admin/users`, `/board/:slug`)이며, 하위 폴더 설치는 접두사를 벗겨 찾고 진입 주소에 다시 붙입니다. 권한은 로그인 사용자 응답의 `can_edit_layouts`(편집기 API 가드와 같은 판정)로 보고, 로그인 응답처럼 그 필드가 없으면 로그인 사용자 조회로 한 번 받아 와 로그인 뒤 SPA 이동에서도 보입니다. 로그아웃하면 받아 온 판정을 비우므로, 새로고침 없이 다시 로그인했을 때 그사이 바뀐 역할로 다시 판정합니다. 좁은 폭(엔진 responsive)에서는 아이콘만 보이고 이름은 `aria-label` 로 주며, 관리자 사이드바와 하단 고정 바, 토스트를 비키고, 모달과 드로어 덮개보다 아래 층(z-index 39)이라 덮개를 가리지 않습니다. iframe 안과 인쇄에서는 뜨지 않습니다. 단추는 2026-05-25 에 만들어졌지만 어느 화면에도 붙지 않았습니다 (EditEntryFabHost.tsx, template-engine.ts)
- 레이아웃 편집기가 편집기 스펙 묶음(`editor-spec-bundle`)을 받지 못하면(4xx, 5xx, 네트워크) 툴바 아래에 「편집기 정보를 불러오지 못했습니다」 알림과 다시 시도 단추를 보입니다. 다시 시도는 묶음을 다시 요청합니다. 종전에는 아무 표시 없이 팔레트, 스타일 컨트롤, 상태 전환 토글이 빈 채로 열렸습니다. 로더 결과에 `bundleFailed` 를 더했습니다(선택 필드) (SpecLoadErrorBanner.tsx, editorSpecLoader.ts)
- `closeModal` 에 「모두 닫기」 옵션 `params.all`(`<close-modal :all="true"/>`)을 더했습니다. `true` 면 열린 모달을 모두 닫고(`modalStack` 비움, `activeModal` null) 모달마다 쌓인 `$parent` 문맥도 비웁니다. 다른 모달 위에서 뜰 수 있는 안내 모달이 다른 화면으로 보낼 때 씁니다 — 맨 위만 닫으면 밑의 모달이 스택에 남아 그 화면으로 돌아왔을 때 다시 열린 채 보였습니다(장바구니 「옵션 변경」 창 위의 「추가 정보가 필요합니다」 창). 값은 엄격 비교라 `true` 가 아닌 값은 종전처럼 맨 위 하나만 닫습니다. 회귀 잠금: `ActionDispatcher.modalStack.test.ts`(수정 전 `['option_modal']` 이 남아 실패), 사용자 템플릿 `user-base-required-info-redirect.test.ts`.

### Changed

- `G7Core.modal.closeAll()` 이 `closeModal` 의 `params.all` 로 보냅니다. 종전에는 엔진에 없는 `closeAllModals` 핸들러를 불러 창을 하나도 닫지 못하고 `Unknown action handler` 오류를 남겼습니다(문서에 「동작하지 않음」 으로 적혀 있던 제약) (G7CoreGlobals.ts).
- `AuthUser` 타입의 `name` 을 `string | null` 로 바꾸고 `nickname?`, `display_name?` 을 더했습니다. 이름 항목을 쓰지 않는 사이트에서는 `name` 이 null 이고, 화면에 보일 이름은 서버가 계산한 `display_name` 을 먼저 씁니다(`user.display_name ?? user.name ?? ''`). 런타임 동작은 바뀌지 않습니다 (AuthManager.ts)
- `UploadSettings` 타입에 `thumbnail_enabled`·`thumbnail_content_preset`·`thumbnail_presets_public`·`thumbnail_url_patterns` 를 더했습니다 (TemplateApp.ts)
- 레이아웃 편집기가 편집기 스펙을 새 묶음 엔드포인트 `GET /api/templates/{id}/editor-spec-bundle?modules[]=..&plugins[]=..` 한 요청으로 받습니다. 종전에는 활성 모듈과 플러그인마다 `/api/{modules|plugins|templates}/{id}/editor-spec` 을 따로 불러, 편집기를 열 때 요청이 확장 수만큼 나갔습니다(개발 서버 27건, 건당 2~5.7초, editor-spec 확장 병합 도입 engine-v1.50.0 때부터). 서버는 항목마다 개별 엔드포인트와 같은 판정(활성 확장만, 설치본만 읽기, 캐시 없음)을 하고, 한 확장이 실패하면 그 항목만 `status` 404·500 으로 비웁니다. 로더는 404 항목은 조용히, 500 항목은 경고 후 건너뛰고 나머지를 병합합니다. 묶음은 한 요청이라 일시 실패 한 번에 템플릿 스펙까지 비지 않도록 5xx 와 응답 없음은 한 번만 다시 묻고(4xx 는 다시 묻지 않음, 개별 요청으로 쏟아내지 않음), 서버가 묶음 전체를 422 로 거절할 형식 밖 식별자는 보내기 전에 경고와 함께 뺍니다. 병합 순서(모듈 → 플러그인 → 템플릿)와 결과는 그대로입니다. 개별 엔드포인트는 서드파티 호환을 위해 이름과 응답 모양 그대로 남습니다 (layout-editor/spec/editorSpecLoader.ts `fetchSpecBundle`, 회귀: `layout-editor/__tests__/spec/editorSpecLoader.bundleRequest.test.ts` 확장 26개에서 요청 27 → 1, `tests/Feature/Api/Public/EditorSpecBundleTest.php`)
- 레이아웃 편집기 툴바와 기기 툴바가 셸 폭보다 넓으면 두 줄로 감깁니다. 항목은 줄지 않아 라벨이 글자 단위로 깨지지 않습니다. 셸 최소 폭은 1280 에서 1000 으로 낮아져, 창 1024~1920 에서 가로 스크롤 없이 편집기를 씁니다. 툴바가 감겨 헤더가 높아지면 캔버스 최소 높이와 트리 고정 위치가 그만큼 줄어듭니다 (layout-editor/LayoutEditorChrome.tsx `EDITOR_MIN_WIDTH`, components/EditorToolbar.tsx, components/DevicePreviewToolbar.tsx, 회귀: `layout-editor/__tests__/components/LayoutEditorChrome.toolbarWrap.test.tsx`)

### Fixed

#### 렌더링과 반응형

- 본문 콘텐츠 규칙으로 정화할 때(`G7Core.contentPolicy.sanitize`) 본문 이미지의 원본 주소 요청이 썸네일 주소로 바뀌기 전에 먼저 나가던 문제를 고쳤습니다. 정화한 조각을 직렬화하려고 화면 문서의 요소에 옮겼는데, 화면 문서에 속한 `<img src>` 는 문서에 붙이지 않아도 브라우저가 받기 시작합니다. 이제 조각과 같은 비활성 문서의 요소에 담아 직렬화하고, 선언형 섀도 루트 속성(`shadowroot`·`shadowrootmode`)은 허용 목록에서 빼 DOMPurify 가 조각을 화면 문서로 가져오지 않게 합니다 (ContentPolicyRuntime.ts `sanitize`·`inertDocumentOf`, 회귀: `contentPolicy/__tests__/ContentPolicyRuntime.test.ts`)
- 반복(`iteration`)하는 노드 자신에 둔 `responsive` 오버라이드(props·text·if)가 창 폭만 바뀐 뒤에는 항목에 반영되지 않던 문제를 고쳤습니다. 첫 렌더는 맞았지만, 폭이 분기를 넘어도 항목이 이전 구간의 className·text·`if` 를 그대로 쓰고 다른 상태가 바뀔 때에야 바뀌었습니다. 항목 정의는 병합된 정의 전체를 복사하는데, 그 복사본을 만드는 메모가 `iteration`·`children`·`id` 만 지켜봤기 때문입니다(`responsive` 도입 때부터 있던 결함). 이제 메모가 병합 정의 전체를 지켜봅니다. 같은 이유로 편집기에서 반복 노드의 props 만 바꾼 경우도 항목에 바로 반영됩니다. 병합 정의는 폭이 아니라 매칭된 분기 키가 바뀔 때만 새로 만들어, 같은 구간 안의 폭 변경(1280→1300)에는 항목을 다시 그리지 않습니다. 반복 노드 자신에 `responsive` 를 두지 않으려고 빈 래퍼를 끼우던 배치는 더 이상 필요하지 않습니다 (DynamicRenderer.tsx `matchedResponsiveKey`·`effectiveComponentDef`·`renderIteration`, 회귀: `template-engine/__tests__/DynamicRenderer.iterationResponsiveResize.test.tsx`)
- 셀 정의(`cellChildren` 등 컴포넌트가 직접 그리는 키)에 둔 `responsive` 가, 폭을 구독하지 않는 복합 컴포넌트에서는 창 폭을 바꿔 구간을 넘어도 이전 구간 값에 머물던 문제를 고쳤습니다. 셀은 컴포넌트가 렌더하는 순간의 폭으로 분기를 고르는데, props 가 같으면 엔진이 같은 요소를 돌려주고 레지스트리의 `React.memo` 도 건너뛰어 컴포넌트가 다시 그려지지 않았습니다(번들 DataGrid·CardGrid 는 스스로 구독해 영향 없음). 이제 직접 그리는 키(`cellChildren`·`expandChildren`·`expandContext`·`render`, 메타데이터 `skipBindingKeys`) 아래 정의의 분기 판정을 문자열로 묶어 composite 에 `__responsiveBand` prop 으로 넘기고, 이 값이 바뀌는 구간 경계에서만 다시 그립니다. 같은 구간 안 폭 변경과 셀 responsive 가 없는 컴포넌트(prop 을 싣지 않음)는 종전처럼 다시 그리지 않습니다. 폭 없는 메모로 셀을 만드는 컴포넌트와 basic·layout 타입으로 셀을 그리는 컴포넌트는 스스로 `useResponsive` 를 구독해야 합니다 (DynamicRenderer.tsx `collectSelfRenderedResponsiveMaps`·`selfRenderedResponsiveBand`, 회귀: `template-engine/__tests__/DynamicRenderer.cellResponsiveBand.test.tsx`)
- 컴포넌트가 배열 prop 의 정의를 엔진 렌더러로 직접 그리면서 번역 문맥을 넘기지 않으면(Modal 고정 하단 등), 그 안 식의 `$t:` 를 풀다가 그 칸이 「컴포넌트 로드 실패」 로 그려지던 문제를 고쳤습니다. 이제 번역 문맥이 빠진 렌더러는 부모 렌더러의 렌더 환경에서 번역 문맥을 이어받습니다 (DynamicRenderer.tsx, 회귀: 관리자·사용자 템플릿 `__tests__/layouts/modalFooterUnquotedTranslation.test.tsx` — 따옴표 없는 `$t:` 를 하단에 쓴 번들 창 전부)
- 언어를 바꾸면 화면을 새로 그리면서 키보드 포커스가 문서 맨 앞(body)으로 빠지던 문제를 고쳤습니다. 레이아웃의 언어 단추(`<set-locale>`, 모바일 서랍 언어 칩 등)와 서드파티 레이아웃에도 적용됩니다. 엔진이 전환 직전 포커스 요소의 식별자(노드 id, 없으면 id 있는 조상과 그 안 순번)를 맡겼다가 다시 그린 뒤 같은 요소로 되돌리고, 없으면 본문 시작점으로 보냅니다. 그 사이 사용자나 언어 메뉴 부품의 되돌리기 훅이 포커스를 옮겼으면 건드리지 않아 두 번 옮기지 않습니다 (TemplateApp.ts `captureFocusForLocaleSwitch`·`restoreFocusAfterLocaleSwitch`, 회귀: `template-engine/__tests__/TemplateApp.localeSwitchFocus.test.tsx`)
- 편집기가 노드 정의를 바꿔 끼울 때(props 참조는 그대로) `condition` 만 바뀌면 표시 여부를, `type`·`component_layout` 만 바뀌면 props 해석을 다시 하지 않던 문제를 고쳤습니다. 조건 메모가 `condition` 을, props 메모가 `type`·`slot`·`component_layout`·`children` 을 의존성에 두지 않았습니다. `children` 은 개수 유무를 불리언으로 지켜봐 같은 구간 폭 변경과 데이터 갱신에 다시 계산이 늘지 않습니다 (DynamicRenderer.tsx `shouldRender`·`resolvedProps`, 회귀: `template-engine/__tests__/DynamicRenderer.definitionSwapMemo.test.tsx`)

#### 인증과 세션

- 인증 확인 불가 화면(서버 일시 오류)이 뜬 뒤 새로고침하면 원래 스크롤 위치로 돌아오지 못하던 문제를 고쳤습니다. 새로고침이나 뒤로 가기로 들어온 화면이 확인 불가 화면으로 빠질 때 스크롤 기억을 다시 켜, 오류 화면의 위치(맨 위)가 그 히스토리 항목에 기억한 위치를 덮었습니다(오류 화면에서 생긴 스크롤 이벤트, [새로고침] 의 `pagehide`, 다른 화면으로 떠나는 순간). 이제 그 이동의 복원 정보만 버리고 스크롤 기억은 멈춘 채 둡니다. 멈춘 기억은 다음 이동(새 이동은 라우터가 켜고, 뒤로 가기는 복원이 켬)이나 이동 표시 없이 같은 주소가 다시 그려질 때(언어 전환 재진입, 경로 없음 화면) 다시 켭니다. 이동 표시 없는 화면 처리가 연달아 시작돼 앞 처리가 밀리면 끝까지 그려 낸 뒤 처리가 켭니다. 경로 없음(404) 화면의 동작은 종전과 같습니다 (TemplateApp.ts `handleAuthUnavailable`, `handleRouteChange`, `handleRouteNotFound`, 회귀: `__tests__/TemplateApp.authUnavailable.test.ts`, `__tests__/TemplateApp.scrollRestoration.test.ts`)
- 서버가 잠깐 5xx 를 내거나 네트워크가 끊긴 순간 새로고침하면 로그인돼 있던 사람이 로그인 화면으로 가던 문제를 고쳤습니다. 개발 서버에서 라우트 캐시를 다시 만드는 사이 `GET /api/admin/auth/user` 가 500 을 받자 인증 확인이 그 실패를 미인증으로 처리했기 때문입니다(인증 관리자 도입 때부터 있던 동작). 이제 5xx 와 응답 없는 오류는 250ms, 750ms, 1500ms 간격으로 세 번 더 묻고, 그래도 안 되면 같은 타입으로 인증된 세션은 유지하고 아니면 「확인 불가」로 남깁니다. 토큰은 지우지 않습니다. 라우터는 확인 불가면 로그인 대신 `authUnavailable` 을 내고, TemplateApp 은 코어 기본 오류 표시로 「잠시 뒤 다시 시도」 안내와 새로고침 단추만 그립니다(받는 쪽이 없으면 종전처럼 로그인). 템플릿 503 레이아웃은 base 머리글이 `current_user` 로 로그인 분기를 해 서버가 계속 실패하면 비로그인 모양이 되므로 쓰지 않습니다. 401 은 토큰 갱신 뒤 다시 묻고, 403·419 같은 4xx, 요청 취소, HTTP 오류가 아닌 예외는 종전처럼 미인증입니다. 다시 묻는 사이 뒤로 가기로 주소가 바뀌었거나 문서를 떠나는 중이면 오류 화면을 그리지 않고, `authStateChange` 구독자 예외는 인증 결과에 섞이지 않게 격리합니다. 부팅 때 `preloadAuth` 가 확인 불가로 끝나면 라우터는 5초(`AuthManager.UNAVAILABLE_REUSE_MS`, 재시도 창의 두 배) 안에는 다시 묻지 않아 서버가 계속 실패해도 약 2.5초 뒤 오류 화면이 뜨고, 확인이 0.5초 안에 끝나지 않거나 다시 묻기 시작하면 백지 대신 코어 기본 확인 중 표시(`role=status`, 내장 문구 `core.errors.auth_checking` ko/en/ja)를 띄우고, 확인 불가로 끝나면 오류 화면을 그릴 때까지 유지합니다(공개 화면·경로 없음·초기화 오류 화면이 그려지면 그때 걷음). 빨리 끝나는 보통의 확인에서는 띄우지 않습니다 (`authCheckStart`·`authCheckEnd`·`authCheckRetry`·`authCheckRetryEnd` 이벤트, `isRecentlyUnavailable(type)`). 마지막 결론은 새 `AuthManager.getLastCheckStatus(type)` 로 읽습니다 (auth/AuthManager.ts `checkAuth`·`getLastCheckStatus`, routing/Router.ts 인증 가드, TemplateApp.ts `handleAuthUnavailable`, ErrorDisplay.ts 내장 문구 `core.errors.api_request_failed`, 회귀: `auth/__tests__/AuthManager.transientCheck.test.ts`·`routing/__tests__/Router.test.ts`·`__tests__/TemplateApp.authUnavailable.test.ts`)
- 인증 확인이 서버 요청 제한(429)을 받으면 로그아웃되던 문제를 고쳤습니다(출시본에도 있음). 429 는 5xx 처럼 일시 오류로 다뤄 세션과 토큰을 유지하고 다시 묻고, `Retry-After` 는 5초까지 따릅니다 (AuthManager.ts, 회귀: `AuthManager.transientCheck.test.ts`)

#### 데이터소스와 재조회

- 뒤로 가기로 돌아온 더보기 목록에서, 스냅샷과 함께 되돌린 진행 상태(`scroll_restoration.snapshot.state` 의 `_local.…` 경로)가 화면이 그려진 직후 초기값으로 되돌아가던 문제를 고쳤습니다. 같은 `_local` 최상위 키를 데이터소스 `initLocal`(blocking 소스, 또는 `init_actions` 나 blocking `onSuccess` 안에서 다시 받는 소스)이 채우는 화면에서, 정본 `_local` 에는 되돌린 값을 쓰고 첫 렌더의 `_localInit` 에는 초기값을 남겨 마운트 뒤 적용이 다시 덮었습니다. 되살린 목록은 2쪽까지인데 다음 쪽 번호가 1로 돌아가 다음 더보기가 받은 쪽을 다시 받습니다. 이제 `_localInit` 이 같은 최상위 키를 품고 있으면 그 경로에도 되돌린 값을 싣습니다. `_global.…` 경로와, `initLocal` 이 쓰지 않는 `_local` 키는 종전과 같습니다(번들 선언 2건은 `_global.infiniteScroll` 이라 해당 없음). 화면이 그려진 뒤 도착하는 progressive 소스의 `initLocal` 이 같은 키를 쓰면 그 응답이 이깁니다 — 진행 상태 경로는 `initLocal` 이 쓰는 키와 겹치지 않게 두는 것이 안전합니다 (TemplateApp.ts `carryScrollSnapshotStateIntoLocalInit`, 회귀: `template-engine/__tests__/TemplateApp.preRenderRefetchInitLocal.test.tsx`)
- 커스텀 핸들러가 `G7Core.state.set`(또는 setLocal) 직후 `G7Core.dataSource.refetch` 를 부르면 바뀌기 전 값으로 요청하던 문제를 고쳤습니다. 다시 받기는 정본 최신 상태로 주소 식, 파라미터, 전역 헤더를 풀고 override 는 그대로 우선합니다. 다시 받기의 `_local` 기준은 정본 위에 아직 반영 대기 중인 값만 얹은 값이라 지워지지 않은 마지막 setLocal 사본이 새 값을 덮지 않고, 쿼리 갱신(`updateQueryParams`)의 조건 재평가와 재조회도 같은 정본 최신 `_global` 을 씁니다 (TemplateApp.ts, 회귀: `TemplateApp.refetchLatestState.test.ts`)
- 다른 화면으로 SPA 이동하면 blocking 데이터소스 onSuccess 의 `_local` 쓰기와 그 안의 다시 받기 결과가 사라지던 문제를 고쳤습니다(출시본에도 있음). 이제 새 화면 상태를 세운 뒤 init_actions 앞에서 실행합니다 (TemplateApp.ts, DataSourceManager.ts, 회귀: `TemplateApp.blockingOnSuccessScreenChange.test.tsx`)
- init_actions 나 blocking onSuccess 안에서 렌더 전에 다시 받은 소스의 initLocal 이, SPA 로 들어오면 첫 렌더에서 빠지고 바로 열어도 그 사이 init_actions 가 같은 키에 쓴 하위 값을 덮던 문제를 고쳤습니다. 받는 즉시 정본 `_local` 에 쓰고 첫 렌더 상태에 싣습니다 (TemplateApp.ts, 회귀: `TemplateApp.preRenderRefetchInitLocal.test.tsx`)

#### 상태 동기화

- 디바운스 폼에서 change 동작이 없는 칸에 친 값이, 디바운스 쓰기가 끝난 직후 그 쓰기를 확정하는 렌더보다 먼저 다른 곳에서 같은 레이아웃의 다른 경로로 옮기면 새 화면 칸에 남던 문제를 고쳤습니다(부하에서 간헐). 그 칸은 친 값을 지역 표시값으로만 들고 있어, 새 화면 값이 입력 전 값과 같으면(빈 칸 → 빈 칸) 따라오지 않았습니다. 엔진은 이미 쓴 대기 값이면 버린 값 기록과 다시 마운트를 하지 않았는데(engine-v1.81.2, change 동작이 이동을 일으킨 칸의 포커스를 지키려는 것), 이제 change 동작이 없는 칸은 그 쓰기가 경로를 바꿀 수 없으므로 쓴 대기 값도 버림 기록을 남겨 다시 마운트합니다. change 동작이 있는 칸과 주소만 바꾼 같은 화면(replace)은 종전과 같습니다. 같은 계열로, 쓰기를 확정하는 렌더보다 같은 칸을 되돌리는 쓰기(주소만 바꾼 이동의 다시 받기 initLocal 등)가 먼저 오면 상태는 서버 값인데 칸에 친 값이 남던 문제도 고쳤습니다 — 되돌린 값이 칸이 마지막으로 받은 value 와 같아 칸이 따라오지 않던 경우만 칸을 다시 마운트합니다(포맷팅처럼 받은 value 와 다른 값이면 종전대로 포커스 유지) (DynamicRenderer.tsx `autoBindingWriteHadChangeActionRef`·`autoBindingCommittedValueRef`, 회귀: 관리자 템플릿 `src/__tests__/layouts/productFormRouteSwitchInputResidue.test.tsx` 원본 300ms 부하 36회)
- 같은 레이아웃의 다른 대상으로 옮길 때 응답을 기다리는 사이 떠나는 화면이 다시 그려지면, 그 렌더가 화면 전환이 비운 바인딩 캐시에 앞 대상 값을 다시 채워 새 화면의 링크와 속성이 최대 30초 앞 값이던 문제를 고쳤습니다(engine-v1.82.1 부터). 전환이 캐시 세대를 열고 새 화면 문맥에 실어, 앞 세대 문맥의 평가는 캐시를 쓰지 않습니다. 오류 화면으로 바꿀 때도 세대를 열고, 오류 화면 문맥은 표지가 없어 종전처럼 캐시를 씁니다 (DataBindingEngine.ts `startCacheEpoch`, 회귀: `TemplateApp.routeBindingCacheLateRender.test.tsx`)

#### 레이아웃 편집기: 화면과 편집

- 레이아웃 편집기를 창 1280 에서 열면 문서 폭이 1608px(라우트 트리 280 + 여백 48 + 데스크톱 미리보기 1280)이 되어 가로 스크롤이 생기던 문제를 고쳤습니다. 줌은 이제 배율의 상한이라, 줌 100% 여도 캔버스가 좁으면 미리보기를 남는 폭에 맞춰 줄이고 레이아웃 폭도 줄인 폭으로 잡습니다. 미리보기 안 반응형 판정과 프레임 폭은 기기 폭 그대로입니다. 줌을 내리면 선택 박스·핸들·삽입 단추가 배율을 두 번 맞아 노드와 어긋나던 문제도 오버레이를 배율 밖으로 옮겨 함께 고쳤습니다. 너비 전체 노드를 고르면 삽입 단추가 캔버스 밖으로 나가 문서가 6px 넘치던 문제도 단추를 캔버스 안으로 접어 넣어 고쳤습니다(utils/overlayGeometry.ts `resolveAffordanceBounds`·`foldIntoBounds`, components/InsertionAffordances.tsx, 회귀: `components/InsertionAffordances.fold.test.tsx`) (layout-editor/hooks/useDevicePreview.ts `computePreviewScale`·`resolveNextAvailableWidth`, components/PreviewCanvas.tsx `PreviewStage`, LayoutEditorChrome.tsx, components/EditorCanvasOverlay.tsx, 회귀: `layout-editor/__tests__/hooks/useDevicePreview.fitZoom.test.ts`·`components/PreviewCanvas.fitZoom.test.tsx`·`components/EditorCanvasOverlay.stageListener.test.tsx`)
- 레이아웃 편집기 화면 편집에서 공통 레이아웃(헤더 단추 등) 노드의 디바이스 분기 자식에 드래그 핸들이 생기고 속성 편집까지 열리던 문제를 고쳤습니다. 서버가 출처 메타를 children 에만 달아 분기 자식과 footer 안 노드가 「잠금 없음」으로 판정됐습니다. 놓을 칸이 없었고, 편집하면 저장 때 소유 노드째 버려졌습니다. 이제 문서를 읽을 때 출처 메타를 분기·footer 안으로 이어, 잠긴 노드에는 핸들을 그리지 않고 선택하면 잠금 배지(공통 레이아웃 편집 진입)가 뜹니다. 저장 내용은 같습니다 (layout-editor/utils/layoutTreeUtils.ts `inheritSourceIntoBranches`, hooks/useLayoutDocument.ts, 회귀: `layout-editor/__tests__/utils/layoutTreeUtils.inheritBranchSource.test.ts`)
- 레이아웃 편집기 모바일 보기에서 디바이스 분기 안 자식을 끌어도 같은 분기 안에 드롭 칸이 생기지 않던 문제를 고쳤습니다. 분기 컨테이너 경로(`{노드}.responsive.{키}`)를 단 DOM 요소가 없어 그 컨테이너를 건너뛰었습니다. 이제 첫 분기 자식의 부모를 컨테이너 요소로 봅니다 (layout-editor/dnd/dropSlots.ts, 회귀: `layout-editor/__tests__/dnd/dropSlots.responsiveBranch.test.ts`)
- 레이아웃 편집기를 열자마자 문서가 1천 px 넘게 내려가던 문제를 고쳤습니다. 미리보기 안 팝업 대화창(sirsoft-popup)이 마운트 때 포커스를 옮겨 같은 문서인 편집기 화면 전체가 스크롤됐습니다. 편집기 생존 동안 미리보기 안 요소의 포커스에는 `preventScroll` 을 더합니다 (layout-editor/hooks/usePreviewBodyScrollIsolation.ts, 회귀: `layout-editor/__tests__/hooks/usePreviewBodyScrollIsolation.focus.test.ts`)
- 레이아웃 편집기가 첫 적재 때 같은 레이아웃을 두 번 받던 문제를 고쳤습니다. 미리보기 캔버스의 레거시 문서 훅이 문서 Provider 가 있어도 따로 요청했습니다. 이제 Provider 가 있으면 요청하지 않습니다 (layout-editor/hooks/useLayoutDocument.ts `enabled`, components/PreviewCanvas.tsx, 회귀: `layout-editor/__tests__/hooks/useLayoutDocument.enabled.test.tsx`)
- 편집 대상 템플릿 CSS 의 `html { scroll-behavior: smooth }` 가 레이아웃 편집기 문서에도 걸려, 편집기 문서 스크롤이 부드러운 스크롤이 되던 문제를 고쳤습니다. 미리보기 안 컴포넌트가 포커스를 옮기거나 노드로 스크롤하는 동안 화면이 수백 ms 움직여, 그 사이 누른 곳이 어긋나 끌기가 시작되지 않거나 열린 ⓘ 메뉴가 포인터 밑을 지나가며 닫혔습니다. 편집기 생존 동안 `<html>` 인라인 `scroll-behavior: auto` 로 덮고 나갈 때 되돌립니다 (layout-editor/hooks/usePreviewBodyScrollIsolation.ts, 회귀: `layout-editor/__tests__/hooks/usePreviewBodyScrollIsolation.scrollBehavior.test.ts`)
- 레이아웃 편집기 표 편집에서 세로 병합 옆 경계에 열을 넣으면 병합에 흡수된 행에 새 칸이 생기지 않아 표 구조가 깨지고, 세로 병합이 시작하는 행을 지우면 그 병합 셀이 행째 사라져 아래 행 칸이 왼쪽으로 밀리던 문제를 고쳤습니다. 이제 흡수된 행에도 새 칸을 넣고, 지우는 행의 병합 셀은 아래 행으로 옮겨 rowSpan 을 하나 줄입니다. 머리글과 본문 섹션을 가로지르는 세로 병합은 거부하고(`reason: 'section'`), 병합에 통째로 덮인 행이 있어도 열 추가, 열 삭제, 행 이동이 그 행을 제 번호로 다룹니다 (spec/tableGridMutations.ts, 회귀: `tableGridSpanEdges.test.ts`, `tableGridSequences.test.ts`)

#### 레이아웃 편집기: 주소·저장·오류 처리 설정

- 사이트를 하위 폴더(예: `https://example.com/g7/`)에 설치하면 레이아웃 편집기의 「템플릿 설정에 연결됨」 안내에 붙는 [설정 열기] 가 사이트 밖 주소(`/admin/templates/{id}/settings`)를 새 창으로 열던 문제를 고쳤습니다. 이제 설치 폴더를 붙인 주소를 엽니다 (boundValueGuard.tsx `TemplateSettingsOpenLink`, 회귀: `layout-editor/__tests__/components/ControlRenderer.boundValueGuard.test.tsx`)
- 레이아웃 편집기 저장 마스킹(`stripInheritedNodes`)이 children 만 훑어, `footer` 안 노드의 출처 메타가 저장 content 에 남고 확장·partial 노드가 자식 레이아웃에 박힐 수 있던 문제를 고쳤습니다. footer 배열도 같은 규칙으로 마스킹합니다 (layout-editor/utils/layoutTreeUtils.ts `stripInheritedNode`, 회귀: `layout-editor/__tests__/utils/layoutTreeUtils.propSlotFooter.test.ts`)
- 편집기 주소(`?route=`, `?edit=`)로 들어오거나 새로고침하면 첫 복원과 같은 순회에서 주소 보정이 반영 전 상태로 돌아 `?route=` 를 지웠다가 되살렸고, `?edit=` 복원은 그 위에 기록 항목을 하나 더 쌓아 뒤로 가기가 라우트 없는 주소에서 한 번 더 멈추던 문제를 고쳤습니다. 주소로 들어온 복원은 진입이 아니라서 pushState 하지 않습니다. 복원이 상태에 반영되지 않으면 그다음 사용자의 편집 모드 진입은 종전대로 기록 항목을 남깁니다 (useEditorUrlSync.ts)
- 기반 레이아웃과 확장 편집 주소에 복귀 라우트가 실리지 않아, 그 상태에서 새로고침하고 편집을 끝내면 「라우트 선택」 빈 화면으로 떨어지던 문제를 고쳤습니다. 복귀 라우트의 레이아웃 이름을 `&host=` 로 싣습니다(`buildEditorUrl` 네 번째 인자) (useEditorMode.ts, useEditorUrlSync.ts)
- `?route=` 에 사이트 주소(`/admin/users`, `/board/notice`)를 넣으면 정의 path 와 정확히 같지 않아 아무 라우트도 선택하지 않고 `?route=` 까지 지우던 문제를 고쳤습니다. 정확 일치가 없으면 라우터와 같은 패턴 해석으로 정의 path 를 찾아 선택하고 주소를 그 정의 path 로 맞춥니다. 여러 정의가 맞으면 동적 세그먼트가 적은 쪽을 고릅니다 (useEditorUrlSync.ts)
- 레이아웃 편집기 오류 처리 행(페이지 설정, 데이터 소스)에서 「설정 안 함」을 고르면 빈 동작(`{}`)을 남겨, 그 오류 코드가 나도 아무 일도 하지 않고 같은 맵의 default, 데이터 소스 onError, 상위 기본 처리를 막던 문제를 고쳤습니다. 이제 그 코드 키를 지웁니다 (ErrorHandlingForm.tsx, DataSourcesPanel.tsx)
- 오류 처리 행을 [덮기] 한 뒤 동작을 고르지 않고 저장하면 빈 동작이 저장되던 문제를 고쳤습니다. 저장 직렬화(`stripInheritedFromLayoutContent`)가 `errorHandling` 과 `data_sources[].errorHandling` 의 빈 항목(`{}`, `[]`)을 지웁니다. 코드를 모두 지워 빈 맵이 된 `errorHandling` 도 키째 싣지 않습니다. 편집 중 [덮기] 로 시작하는 빈 항목은 그대로 둡니다. 서버 저장 요청과 버전 복원도 같은 정리를 합니다(`App\Support\LayoutErrorHandlingPrune`) (layoutTreeUtils.ts, 설계 확정 2026-11-09)
- 레이아웃 편집기 페이지 설정의 오류 처리에서 템플릿 설정에 있는 코드를 이 페이지에서 덮는 [덮기] 단추가 나오지 않던 문제와, 레이아웃이 따로 선언한 오류 코드(예: 418)가 행으로 나오지 않던 문제를 고쳤습니다. 행은 표준 코드, 템플릿 코드, 레이아웃 코드의 합집합입니다 (PageSettingsModal.tsx, ErrorHandlingForm.tsx, 회귀: `ErrorHandlingTemplateOverride.test.tsx`)

#### 페이지 로딩과 오류 화면

- 오류 코드에 맞는 템플릿 오류 레이아웃이 없으면(예: 400) 아무것도 그리지 않고 끝나 화면이 오류 전 모습으로 남던 문제를 고쳤습니다(출시본에도 있음). 이제 `error_config.layouts.default`, 그것도 없으면 엔진 내장 오류 화면으로 그리고 경고를 남깁니다 (ErrorPageHandler.ts, TemplateApp.ts, 회귀: `ErrorPageHandler.test.ts`)
- 레이아웃 요청이 시도마다 15초에 끊겨, 첫 응답이 16~18초 걸리는 느린 서버에서 정상 응답도 세 번 모두 끊기고 「페이지 로딩 실패」로 끝나던 문제를 고쳤습니다. 레이아웃 요청만 다른 API 요청과 같은 30초로 맞췄고 라우트, 컴포넌트, 언어 파일 요청은 15초 그대로입니다 (networkResilience.ts `LAYOUT_REQUEST_TIMEOUT_MS`, LayoutLoader.ts, 회귀: `networkResilience.slowResponse.test.ts`, 설계 확정 2026-11-09)
- 레이아웃 `scripts[]` 의 `{{...}}` 조건이 TemplateApp 에 없는 필드(`this.bindingEngine`)로 평가돼 늘 거짓이라 조건부 스크립트가 로드되지 않던 문제를 고쳤습니다(출시본에도 있음) (TemplateApp.ts, 회귀: `TemplateApp.safeComputed.test.ts`)
- 기본 전환 덮개의 폴백 배경이 다크 모드에서도 밝은 회색이던 문제를 고쳤습니다 (TemplateApp.ts, 회귀: `transitionOverlay.test.ts`)
- 오류 처리기 자신이 실패하면 오류 처리를 끝없이 다시 돌리던 문제를 고쳤습니다. 실패한 동작의 오류 처리기는 같은 실행 갈래에서 실행되고, 그 처리기가 실패하면 다시 오류 처리기를 고릅니다. 처리기에 자기 정의가 없으면 시스템 기본(`toast`)이 골라지는데, 그 `toast` 가 같은 이유로 실패하면(전역 상태 갱신기가 던짐) 끝이 없었습니다. 비동기 재귀라 마이크로태스크만 돌아 타이머가 실행되지 않고 탭의 메모리만 늘었습니다(전역 에러 처리 도입 826857b658 부터, 출시본 포함). 이제 오류 처리 문맥에 깊이(`errorHandlerDepth`)를 싣고 깊이 2(원래 동작의 오류 처리기, 그 처리기 실패의 오류 처리기)를 넘는 실패는 기록만 하고 실패로 끝냅니다. onError 안 동작 실패의 기본 토스트 같은 종전 동작은 그대로입니다 (ActionDispatcher.ts `MAX_ERROR_HANDLER_DEPTH`, `ActionContext.errorHandlerDepth`, 회귀: `template-engine/__tests__/ActionDispatcher.errorHandlerReentry.test.ts`)

#### DevTools

- DevTools 수명 주기 추적이 id 없는 컴포넌트의 마운트와 언마운트를 한 칸(`undefined`)에 덮어 기록하던 문제를 고쳤습니다. 이제 id 있는 컴포넌트만 기록합니다 (DynamicRenderer.tsx, 회귀: `DynamicRenderer.devtoolsMountId.test.tsx`)
- DevTools computed 추적이 의존성 종류를 계약 밖 값(`_local`)으로 보내던 문제를 고쳤습니다. 이제 `state` 로 보내고 경로는 `_local` 그대로입니다 (DynamicRenderer.tsx, 회귀: `computedDevtoolsTracking.test.tsx`)

## [engine-v1.94.0] - 2026-11-14

### Added

- `_global.templateSettings` 를 추가했습니다. 서버가 `G7Config.templateSettings` 로 싣는 「이 화면 종류(사용자·관리자)의 활성 템플릿 하나의 공개 설정」(템플릿 `config/settings/defaults.json` 의 `frontend_schema` 노출값, 모듈 설정과 같은 섹션 중첩 객체 — 예 `branding.favicon_url`·`header.max_boards`)을 같은 이름의 전역 상태로 싣습니다. `_global.plugins` 와 같은 방식이며, 키가 없는 옛 코어에서는 전역 상태를 만들지 않으므로 레이아웃은 `{{_global.templateSettings?.섹션?.키 ?? 기본값}}` 로 읽습니다. 봇 화면(`SeoRenderer::buildGlobalContext`)·공개 설정 API(`template_settings`)·편집기 라우트 식 평가 문맥에도 같은 값을 싣습니다 (TemplateApp.ts `loadG7Config`, layout-editor/hooks/useEditorRoutes.ts, 회귀: `__tests__/TemplateApp.templateSettings.test.ts`, 종전 코드 2건 실패 확인)
- 핸들러 이름 소유권 경고를 추가했습니다. `registerHandler` 가 다른 주인의 이름을 덮는 등록을 `[G7]` 접두 `console.warn` 으로 알립니다 — 디버그 모드와 무관하게 항상 내고, 같은 (이름, 등록자) 쌍은 1회만 냅니다. 대상은 ① `executeAction` 의 switch 가 직접 처리하는 이름 33종(`navigate`·`setState`·`toast`·`openModal` 등 — 등록해도 호출되지 않음) ② 엔진 기본 핸들러 19종(`refresh`·`refetchDataSource` 등)을 엔진이 아닌 쪽이 덮음 ③ 다른 등록자가 등록한 이름을 다른 함수로 덮음 ④ 점 있는 이름의 접두어가 등록자와 다름(남의 이름공간)이며, 사유가 겹치면 한 건으로 묶습니다. 등록 동작은 종전과 같습니다(마지막 등록이 이김). 같은 등록자의 재등록(언어 전환 재등록·`reloadPluginHandlers`)과 같은 함수 재등록은 경고하지 않습니다. 등록자는 `registerHandler(name, fn, { source })` 의 `source` 이며 없으면 `'unknown'`(이름공간 판정 제외)으로 기록합니다. `unregisterHandler(name, { source })` 는 엔진 기본 핸들러를 엔진이 아닌 쪽이 지우면 경고하고 해제는 그대로 합니다. 등록자 조회 `getHandlerSource(name)` 과 엔진 이름 목록 `ENGINE_MAP_HANDLERS`·`ENGINE_SWITCH_HANDLERS`·`ENGINE_MAP_HANDLER_META`·`ENGINE_HANDLER_SOURCE` 를 내보냅니다 (ActionDispatcher.ts `warnHandlerOwnership`·`unregisterHandler`·`getHandlerSource`, 회귀: `template-engine/__tests__/ActionDispatcher.handlerOwnership.test.ts`)
- `G7Core.componentEvent.off(name, callback)` 을 추가했습니다. 그 콜백만 지우고 같은 이벤트의 다른 구독자는 그대로 받습니다. DevTools 에는 구독 1건 해제로 기록됩니다 (G7CoreGlobals.ts `initComponentEventSystem`, 회귀: `__tests__/G7CoreGlobals.componentEventOff.test.ts`)
- 색상 테마 중립 표식을 추가했습니다. 템플릿이 `template.json` 의 `features.color_scheme`(`ancestor-class`+`selector` · `media-query` · `none`)으로 다크 방식을 선언하면 서버가 `G7Config.colorScheme` 으로 싣고, 엔진이 부팅 초반(확장 자산 로드 전)부터 `<html data-g7-color-scheme="dark|light">` 를 그 방식에 맞춰 갱신합니다(`ancestor-class` 는 `<html>`·`<body>` 클래스 변경을 관찰, `media-query` 는 `prefers-color-scheme` 변경을 구독, 미선언·`none` 은 항상 light). 확장 CSS 는 템플릿 다크 방식을 몰라도 이 표식만 보면 됩니다. `G7Core.colorScheme.get()`·`getDeclaration()` 을 노출합니다. 편집기 프리뷰 프레임도 프리뷰 테마를 같은 표식으로 달아, 관리자 화면 테마와 무관하게 프리뷰 안 확장 화면이 프리뷰 테마를 따릅니다 (theme/ColorSchemeSignal.ts 신설, TemplateApp.ts `startColorSchemeSignal`, layout-editor/components/PreviewCanvas.tsx, 회귀: `theme/__tests__/ColorSchemeSignal.test.ts`·`layout-editor/__tests__/components/PreviewCanvas.colorSchemeSignal.test.tsx`)
- `G7Core.style.splitExtensionClassPrefix(token)` 을 추가했습니다. 확장은 자기 CSS 를 접두 빌드 클래스(`ecommerce:px-2`, `ecommerce:md:hidden`)로 공급하는데, className 을 Tailwind 이름으로 해석하는 코드는 앞글자를 떼고 읽어야 확장 클래스를 템플릿 클래스와 같은 뜻으로 다룹니다. 앞글자 목록은 서버가 활성 확장의 `assets.css.namespace` 로 계산해 `G7Config.extensionClassPrefixes` 로 내려 주며, 목록에 없는 첫 구간(`md:`·`hover:`)은 변형으로 남깁니다. `mergeClasses` 는 확장 클래스가 같은 속성·같은 변형의 기본 클래스를 대체하도록, 로딩 블러 래퍼(`blur_until_loaded`)는 확장 그리드 아이템 클래스(`ecommerce:col-span-2`)를 바깥 래퍼로 옮기도록 이 해석을 씁니다(종전에는 앞글자 때문에 그리드 칸 폭이 빠져 대시보드 조각 칸이 1120→265px 로 줄었음) (helpers/StyleHelpers.ts `splitExtensionClassPrefix`·`findClassGroup`·`extractVariant`, DynamicRenderer.tsx `getBlurWrapperClasses`, G7CoreGlobals.ts `initStyleAPI`, 회귀: `helpers/__tests__/StyleHelpers.extensionPrefix.test.ts`)
- 템플릿이 공급한 설정 화면 부품 묶음을 관리자 화면에 싣습니다. 서버가 관리자 화면에만 싣는 `G7Config.templateSettingsAssets`(`[{ identifier, js, css }]` — 설치된 템플릿(꺼진 것 포함) 중 `dist/settings/settings.iife.js`·`settings.css` 를 빌드해 둔 것)를 플러그인 묶음 **뒤**, 확장 CSS 덮기 파일 **앞**에 템플릿마다 싣습니다(개별 로딩 폴백 경로도 같은 순서). 묶음은 `registerExtensionComponent('{템플릿id}.이름')` 으로 부품을 등록하므로, 켜진 관리자 템플릿이 `overrides` 로 대체한 부품이 지켜집니다. 템플릿끼리는 함께 받고, 한 템플릿이 실패하면 그 설정 화면만 비므로 자산 실패 안내(다시 시도)로 알립니다 — 설정 묶음은 핸들러를 등록하지 않으므로 실패가 「확장 핸들러를 기다리지 않는다」 판정을 켜지 않습니다. 템플릿 설정 화면을 켜진 관리자 템플릿 부품이 아니라 그 템플릿 자기 부품으로 그려, 어느 관리자 템플릿에서나 설정 화면이 뜨게 하기 위함입니다 (modules/ModuleAssetLoader.ts `loadTemplateSettingsBundles`·`parseTemplateSettingsBundlesFromConfig`, TemplateApp.ts `loadExtensionAssets`, 회귀: `__tests__/ModuleAssetLoader.templateSettingsBundles.test.ts`)
- 템플릿의 확장 CSS 덮기 파일을 싣습니다. 서버가 호환 판정을 끝낸 `G7Config.extensionCssOverrides`(`[{ target, url }]`)를 확장 번들 CSS **뒤**, 운영자 추가 자산 **앞**에 붙입니다(개별 로딩 폴백 경로도 같은 순서). 로드 실패는 부팅을 막지 않고 자산 실패 안내로 표면화합니다 (modules/ModuleAssetLoader.ts `loadExtensionCssOverrides`·`parseExtensionCssOverridesFromConfig`, TemplateApp.ts `loadExtensionAssets`, 회귀: `__tests__/ModuleAssetLoader.extensionCssOverrides.test.ts`)

### Changed

- 레이아웃 편집기의 데이터 연결 값 배지가 템플릿 설정 연결(`_global.templateSettings` 를 읽는 식)을 따로 다룹니다. 「템플릿 설정에 연결된 값입니다 — 관리자 > 템플릿 > 이 템플릿의 「설정」에서 바꿉니다」 안내를 보이고 「직접 지정으로 바꾸기」 단추를 두지 않습니다. 템플릿 설정이 그 값의 유일한 주인이라, 편집기에서 직접 값을 넣으면 템플릿 설정 화면에서 바꾼 값이 화면에 반영되지 않는 두 주인 상태가 되기 때문입니다. 다른 연결(환경설정 등)은 종전대로 바꿀 수 있습니다. 다국어 글자 칸(`I18nTextField`)도 같은 안내를 씁니다 — 종전에는 템플릿 설정에 묶인 글자 칸(푸터 저작권 등)이 일반 「바인딩됨(코드 편집)」 배지로 보였고, 단일 경로식이면 [데이터 바꾸기] 피커가 열렸습니다(실측). 이제 분해 트리·데이터 피커 없이 원문과 안내만 보입니다 편집 중인 템플릿의 설정 화면을 새 창으로 여는 「설정 열기」 링크를 함께 보입니다(편집기 밖에서 속성 컨트롤만 그릴 때는 생략) (layout-editor/components/property-controls/boundValueGuard.tsx `isTemplateSettingsBinding`·`BoundValueNotice`·`TemplateSettingsOpenLink`, property-controls/I18nTextField.tsx, LayoutEditorContext.tsx `useOptionalLayoutEditor`, 회귀: `layout-editor/__tests__/components/ControlRenderer.boundValueGuard.test.tsx`·`layout-editor/__tests__/components/prop-i18n-text-field.test.tsx`·`layout-editor/__tests__/components/I18nTextField.templateSettings.test.tsx`)
- WebSocket `subscribe()` 가 구독마다 고유 키 `channel:event#n` 을 돌려줍니다(종전 `channel:event`). `unsubscribe(key)` 는 그 구독만 지우고, 같은 `channel:event` 의 마지막 구독이 빠질 때만 Echo 리스너를 해제(`stopListening`)합니다. Echo `listen` 은 `channel:event` 당 1회만 걸고 등록된 콜백을 모두 부르며, 한 콜백의 예외가 다른 구독자 수신을 막지 않습니다. `getSubscriptionCount()` 는 구독(콜백) 단위로 셉니다. `leaveChannel(channel)` 은 채널명이 정확히 같은 구독만 지웁니다(종전 `channel:` 접두 일치라 `a` 를 떠나면 `a:b` 채널 구독까지 지워졌음). 키를 그대로 저장했다가 넘기는 웹소켓 데이터소스는 변경이 없습니다 (websocket/WebSocketManager.ts, 회귀: `websocket/__tests__/WebSocketManager.multiSubscriber.test.ts`·`WebSocketManager.test.ts`)
- 템플릿 핸들러 등록에 등록자를 표시합니다. 엔진의 템플릿 핸들러 재등록은 `{ category: 'custom', source: <활성 템플릿 식별자> }`(설정의 `templateId`, 없으면 `#app[data-template-id]`)로 등록합니다. 엔진 기본 핸들러 19종은 `{ category: 'built-in', source: 'engine' }` 로 등록합니다. 레이아웃 편집기 프리뷰가 호스트 핸들러를 복제할 때도 원래 등록자를 넘깁니다(종전 복제 표기를 등록자로 쓰면 확장 핸들러마다 이름공간 경고가 났음) (TemplateApp.ts `reinitializeTemplateHandlers`, ActionDispatcher.ts `registerDefaultHandlers`, layout-editor/components/PreviewCanvas.tsx)

### Deprecated

- 콜백 없는 `G7Core.componentEvent.off(name)` 과 `componentEvent.clear()` 는 폐지 예정입니다. 다른 컴포넌트·확장의 구독까지 지우므로, 지금은 구독이 1개 이상이면 `[G7]` 경고를 내고 종전대로 전부 지웁니다. `on()` 이 돌려준 해제 함수나 `off(name, callback)` 을 쓰세요 (G7CoreGlobals.ts, 회귀: `__tests__/G7CoreGlobals.componentEventOff.test.ts`)
- WebSocket `unsubscribe()` 에 `channel:event`(`#` 없는 키)를 넘기는 사용은 폐지 예정입니다. 지금은 그 키의 구독을 전부 지우고 `[G7]` 경고를 냅니다. `subscribe()` 가 돌려준 키를 넘기세요 (websocket/WebSocketManager.ts)

### Fixed

#### 렌더링과 액션

- 데이터 소스 `initLocal` 응답(progressive·background 응답, `refetchDataSource`, `updateQueryParams` 재조회)이 입력 도중 도착하면, 같은 화면에서 initLocal 대상이 아닌 다른 `_local` 칸(내 정보 수정의 비밀번호 확인 등)이 응답 반영 커밋 한 번 동안 앞 값으로 그려져 그 사이 친 키가 앞 글자를 잃던 문제를 고쳤습니다. 페이지 루트는 「아직 반영하지 않은 `_localInit`」 렌더에서 저장소 A 를 빼고 데이터 컨텍스트의 `_local`(마지막 루트 다시 그리기 때의 B 사본 — 입력칸 setState·자동바인딩의 render:false 미러가 닿지 않음)만 썼습니다. 이제 그 렌더에서 렌더 시점의 저장소 B(`TemplateApp.getGlobalState()._local`)를 씁니다(레이아웃 루트만 — 모달 렌더러·레이아웃 편집기 미리보기 제외, 저장소 A 를 빼는 engine-v1.41.0 보호는 유지). engine-v1.41.0(7.0.0-beta.2)부터 있던 결함입니다 (DynamicRenderer.tsx `extendedDataContext`, 회귀: `__tests__/TemplateApp.progressiveInitLocalSiblingInput.test.tsx`)
- `apiCall` 실패 응답에 서버 메시지가 없으면 한국어 화면에도 영어 토스트(`API call failed: Unprocessable Content`)가 뜨던 문제를 고쳤습니다. 빈 본문 500, `errors` 만 있는 422, JSON 이 아닌 응답(게이트웨이 오류 페이지 등)이 해당하며, statusText 가 비는 HTTP/2 응답은 `API call failed: ` 로 끝났습니다. 오류 문맥(`{{error.message}}`)과 기본 오류 처리에 그 문구가 그대로 실렸고, 엔진 첫 구현(2025-11)부터 있던 결함입니다. 이제 다국어 키 `core.errors.api_request_failed`(「요청을 처리하지 못했습니다. 잠시 뒤 다시 시도해 주세요.」)를 쓰고 오류 문맥을 만들 때 번역합니다 — 응답 자체가 없을 때의 `core.errors.network_request_failed`(engine-v1.54.6)와 같은 방식입니다. 서버가 메시지를 주면 종전대로 그 메시지를 씁니다. 오류 객체의 `status`·`statusText` 는 그대로 남습니다 (ActionDispatcher.ts `handleApiCall`, 코어 다국어 키 ko/en + ja 언어팩, 회귀: `template-engine/__tests__/ActionDispatcher.apiCallFailureMessage.test.ts`, 종전 코드 6건 실패 확인)
- 확장점(`extension_point`) 호스트 `<div>` 의 `className`·통과 DOM 속성(`data-*`·`aria-*`·`role`·`title` 등)에 든 `{{…}}` 가 평가되지 않고 식 원문 그대로 붙던 문제를 고쳤습니다. 게시판 관리자 글 상세의 본문 확장점 래퍼에 `{{post?.data?.content_mode`·`===`·`'html'` 같은 식 조각이 클래스로 붙어 있었습니다. 반복 컨텍스트(`renderItemChildren`)의 확장점은 처음부터(engine-v1.73.0) 평가한 props 로 호스트를 만들었는데 일반 경로만 평가 전 원본을 넘긴 비대칭이었고, 확장점 도입 때(2025-12)부터 있던 결함입니다. 이제 일반 경로도 평가·번역을 마친 props 로 호스트를 만듭니다(검색엔진용 렌더러는 원래 평가하고 있어 두 렌더러가 같아집니다). 주입 자식에게 가는 확장점 props 는 변경이 없습니다 (DynamicRenderer.tsx 확장점 분기, 회귀: `__tests__/DynamicRenderer.hostPropLeak.test.tsx` extension_point_host_class_expression_evaluated)
- 노드 오류 경계(`ComponentErrorBoundary`)가 렌더 오류를 잡은 뒤 되돌리는 경로가 없어, 같은 레이아웃 안 SPA 이동(쿼리만 바꾸는 `navigate`, `navigate replace`, 같은 레이아웃의 다른 경로)으로 노드가 다시 마운트되지 않으면 새 화면 데이터가 정상이어도 「컴포넌트 로드 실패」 박스가 새로고침 전까지 남던 문제를 고쳤습니다. 경계가 렌더 문맥의 `route`, `query`(기존 객체 참조)를 받아, 오류 상태일 때 값이 오류 때와 달라지면 자식을 다시 그립니다. 정상 경계는 참조만 기록하고 다시 마운트하지 않으며, 값이 같은 새 객체는 변경으로 보지 않습니다. 다시 그리기는 렌더 중이 아니라 커밋 뒤에 합니다. 커밋 때 화면이 데이터를 받는 중(`transitionManager.getIsPending()`)이 아니면 곧바로, 받는 중이면 받기 끝 알림 때 `React.startTransition` 갱신으로 한 번 다시 그립니다. 받는 중에 난 실패도 받기가 끝난 뒤 한 번 다시 그립니다. 링크 이동의 같은 화면 판정은 첫 렌더에 앞 화면 progressive 값을 이어 그리고, 서버가 빠르면 그 전환 렌더가 끝나기 전에 받는 중 표시가 꺼집니다. 렌더 중에 판정하면 그 렌더의 옛 값으로 던지고, React 가 루트를 동기로 다시 그리며 회복 오류를 알렸습니다. 받기가 끝난 뒤의 실패는 다음 경로나 쿼리 변경 전까지 다시 시도하지 않습니다(렌더 루프 없음). 받기 끝 알림은 다시 그릴 오류 경계만 구독합니다. 7.0.0-beta.1 부터 있던 결함입니다 (DynamicRenderer.tsx `ComponentErrorBoundary`, 회귀: `__tests__/DynamicRenderer.errorBoundaryRouteReset.test.tsx`)

#### 하위 폴더 설치: 자산·서버 호출 주소

- 하위 폴더 설치에서 정적 게시본 주소가 사이트 밖을 가리키던 문제를 고쳤습니다. `extStaticUrl()` 이 결과에 마운트 접두사를 붙이고(이미 붙은 값은 그대로), `staticToLegacy()` 가 접두사 붙은 실패 URL(`/g7/build/ext/{v}/…`)을 알아보고 복구 주소 `/api/…` 에도 접두사를 붙입니다. 셸 head 복구기(`g7-shell-head.js`)의 사본도 같은 규칙이고(첫 방문 템플릿 CSS 복구가 사이트 밖 주소로 끝나 화면 전체가 서식 없이 남던 경로), `templateAssetDir()`(Monaco `paths.vs`)의 API 분기도 접두사를 거칩니다. 게이트 값 `G7Config.staticBase` 는 종전대로 접두사 없는 `/build/ext/{v}` 입니다.
- 하위 폴더 설치에서 레이아웃이 적은 루트 상대 스크립트 주소가 사이트 밖을 가리키던 문제를 고쳤습니다. 레이아웃 `scripts[]`(`TemplateApp.loadLayoutScript`), 레이아웃 편집기 미리보기(`PreviewCanvas`), `loadScript` 액션이 싣는 시점에 `withBasePrefix()` 를 거칩니다(이미 붙은 값, `//host`, 절대 URL 은 그대로, 중복 판정 id 는 레이아웃이 적은 주소 기준). 레이아웃이 적은 루트 상대 주소는 그 값을 쓰는 쪽이 접두사를 붙인다는 규칙(`A`, `Img`, `apiCall` 타깃)을 스크립트 통로에도 적용한 것입니다.
- 하위 폴더에 설치한 사이트(`https://host/g7/`)에서 브라우저가 만든 주소가 사이트 밖을 가리키던 문제를 고쳤습니다. 서버가 렌더한 자산 URL 은 사이트 마운트 접두사(`/g7`)를 갖는데 브라우저 안에서 만들어지는 주소는 루트 상대(`/api/…`)였다 — 같은 화면에서 두 규칙이 공존했고, SPA 의 첫 요청이 사이트 밖으로 나가 라우트가 0건이 되어 화면이 **빈 채로** 떴다(문서 루트에 다른 사이트가 있으면 그쪽 응답을 받는다). `assetUrl` 에 `basePrefix()`·`withBasePrefix()` 를 두고 자산·번들·접미사 생성기 전부가 그것을 거치게 했다. 이미 접두사를 가진 경로에는 다시 붙이지 않는다 — 이중 접두는 조용한 404 다. 생성기를 거치지 않는 요청(API 클라이언트 기본 주소, 부팅 경로 2곳의 활성 로케일 조회·CSRF 쿠키, 레이아웃 편집기, 개발자 도구)도 같은 규칙을 따르며, 코어 JS 에 접두사를 거치지 않는 루트 상대 `fetch` 가 남으면 단위 테스트가 실패한다 (support/assetUrl.ts)
- 하위 폴더 설치에서 관리자 화면의 대부분이 반응하지 않던 문제를 고쳤습니다. 주소를 **변수로 조립한 뒤** 부르는 형태가 접두사 규칙 밖에 있었고, 그중 하나가 `apiCall` 액션의 타깃이다 — 레이아웃에 적힌 API 주소가 그대로 실려 오므로 버튼을 눌러도 요청이 사이트 밖으로 나가 **아무 일도 일어나지 않았고**, 오류 메시지도 콘솔 기록도 남지 않았다. 같은 사각에 있던 데이터소스의 비인증 분기, 사용자 언어 변경, 실시간 알림의 인증 주소, 레이아웃 편집기(「운영자 추가 CSS」 화면의 목록·읽기·저장·업로드·삭제 포함)와 문자메시지 플러그인의 알림톡 이미지 업로드도 함께 고쳤다. 접두사 검사는 `fetch` 의 **첫 인자가 무엇인가**를 본다 — 접두사를 거친 값이거나 루트 상대가 아닌 리터럴이어야 하고, 판정할 수 없는 형태는 면제 표식(`base-path:allow`)으로 사유를 코드에 남긴다 (ActionDispatcher.ts)
- 확장의 서버 호출이 하위 폴더에서 조용히 무반응이던 문제를 고쳤습니다. 결제 4종·본인인증·개인정보 플러그인과 사용자/관리자 템플릿, 이커머스 모듈의 서버 호출 28곳이 접두사 없이 나가, 결제 진행·본인인증 시작·영수증 보기·게시글 반응·언어 변경·로그아웃·장바구니 키 발급이 **버튼만 눌리고 아무 일도 일어나지 않았다.** 확장 화면 코드는 코어와 별도로 묶여 코어 함수를 직접 쓸 수 없으므로 `G7Core.url` 로 공식 수단을 공개한다 — `api()`(접두사 붙이기) · `route()`(벗기기) · `base()`(현재 접두사). 접두사 검사 범위도 코어에서 번들 확장 전체로 넓혔다 (G7CoreGlobals.ts `initUrlAPI`)

#### 라우팅·화면 이동·로그인 복귀

- 하위 폴더에 설치하면 어떤 화면도 열리지 않던 문제를 고쳤습니다. 라우트는 언제나 접두사 없이 등록되는데 브라우저가 알려 주는 주소는 접두사를 갖고 오므로 **모든 주소가 「없는 페이지」로 판정**됐다. 브라우저 주소에서 접두사를 벗겨(`stripBasePrefix()`) 라우트와 대조하고, 히스토리에 실을 때 다시 붙인다. 라우터·라우트 해석기·이동 액션(`openWindow`·`replaceUrl`)·`G7Core.updateQueryParams`·레이아웃 편집기 주소 조립이 모두 같은 규칙을 쓴다 (routing/Router.ts, ActionDispatcher.ts, TemplateApp.ts)
- 하위 폴더 설치에서 세션이 만료되면 로그인 페이지가 **사이트 밖**을 가리키던 문제를 고쳤습니다. 로그인 이동 주소(`AuthManager.getLoginRedirectUrl()`)에 접두사가 붙고, 관리자/사용자 판정도 접두사를 벗긴 경로로 한다(종전에는 하위 폴더에서 관리자 화면의 만료가 사용자 로그인으로 흘러갔다). 본인 확인 챌린지 화면으로의 폴백 이동도 접두사를 붙인다 (auth/AuthManager.ts, identity/IdentityGuardInterceptor.ts)
- 레이아웃 편집기가 하위 폴더 배치에서 **아예 부팅하지 않던 것**을 고쳤습니다. 편집기 진입 판정이 고정된 `/admin/…` 형태만 보고 있었다. 편집기 스펙 로더의 기본 API 주소도 접두사를 거친다 (layout-editor/hooks/useEditorMode.ts, layout-editor/spec/editorSpecLoader.ts)
- 하위 폴더 홈에 쿼리가 붙은 채 세션이 만료되면 로그인 뒤 사이트 밖으로 나가던 문제를 고쳤습니다. 복귀 주소가 `/g7?ref=x` 처럼 **마운트 접두사 바로 뒤에 쿼리·프래그먼트**가 오는 형태이면 「이미 접두사를 가진 값」으로 읽히지 않아 로그인 직후 `/g7/g7?ref=x` 로 이동했다. 접두사 뒤가 끝·`/`·`?`·`#` 이면 보유로 판정하고, 벗기는 쪽도 같은 경계를 알도록 맞췄다(`/g7?ref=x` → `/?ref=x`). `/g7x/foo` 처럼 경계 없이 이어지는 다른 경로는 종전대로 붙인다. 앞뒤 공백이 남은 경로(`' /images/a.png'`)도 판정 전에 걷어낸다. 서버측 주소 조립(접미사 주소의 프로토콜 상대 가드·멱등, 오리진 소문자 표기, 확장 식별자 인코딩)과 확장 쪽 주소 헬퍼 사본도 같은 규칙으로 맞췄고, 확장 자산 주소의 식별자 인코더를 서버(`rawurlencode`)와 같게 통일했다 (support/assetUrl.ts)
- 하위 폴더 설치(`https://host/g7/`)에서 7.2.0 에 새로 생긴 엔진 지점이 마운트 접두사를 다루지 않던 문제를 고쳤습니다. 이동하는 쪽은 `withBasePrefix()` 로 붙이고(`redirect` 핸들러, 개발자 화면(`routes/custom.php`) 전체 이동, 로그아웃 뒤 서버 이동 경로), 대조하는 쪽은 `stripBasePrefix()` 로 벗깁니다(로그인 전용 화면 판정, `navigate` 의 같은 경로 판정, 이탈 가드의 같은 화면 판정, 같은 출처 전체 주소의 라우트 찾기, 뒤로 가기의 개발자 화면 판정, 첫 화면 페이지뷰 거르기, 언어 전환 재진입과 수동 데이터소스 다시 받기). `G7Core.updateQueryParams` 가 남기는 경로 별칭은 브라우저 주소 기준으로 맞췄고, 통계 수집과 방문자 동의 조회의 직접 `fetch` 에도 접두사를 붙였습니다. 루트 설치는 값이 바뀌지 않습니다. 회귀 잠금: `routing/__tests__/basePathEngineSinks.test.ts`(종전 코드 10건 실패 확인)
- 사이트를 하위 폴더(`/g7/`)에 설치한 경우 마운트 루트로 들어오면 주소창이 `/g7` 로 바뀌던 문제를 고쳤습니다. 폴더 주소는 웹서버가 끝 슬래시 형태(`/g7/`)로 돌려보내는 것이 정본이라, 접힌 주소로 새로고침·북마크·공유할 때마다 리다이렉트가 한 번 더 일어났습니다. 끝·연속 슬래시 정규화(engine-v1.84.0)는 그대로이고 마운트 루트만 끝 슬래시 형태를 유지합니다. 하위 폴더 주소의 끝·연속 슬래시는 접두사를 품은 채 접어 주소창에 쓰고, 라우트 대조는 그 정규형에서 접두사를 벗긴 경로로 합니다 (routing/Router.ts `navigateToCurrentPath`, 회귀: `routing/__tests__/basePathNavigation.test.ts`)
- `navigate` 목적지가 사이트 밖을 가리키는 프로토콜 상대 주소(`//host/board/free`, 백슬래시·제어 문자 변형 포함)이면 미등록 경로 폴백의 같은 출처 판정을 거치지 않고 SPA 이동으로 가, 브라우저가 교차 출처 `pushState` 를 막는 SecurityError 가 처리되지 않은 채 콘솔에 남던 문제를 고쳤습니다(사이트 밖 이동은 없었습니다). 라우트 대조가 연속 슬래시를 접으면서(engine-v1.84.0) `//host/board/free` 가 `*/board/:slug` 같은 언어 접두 패턴에 맞았기 때문입니다. 이제 `//`·스킴으로 시작하는 목적지는 라우트 대조 전에 미등록으로 보아 폴백의 같은 출처 판정에서 거부하고 경고만 남깁니다. `fallback: false` 이동, 라우트를 받기 전 단계, 쿼리만 바꾸는 `replace: true` 이동(종전에는 폴백 판정을 건너뛰어 `history.replaceState` 가 같은 SecurityError 를 냈습니다)에서도 사이트 밖 목적지로는 이동하지 않습니다. 사이트 안 경로(`/board/free`, 가운데 연속 슬래시 `/board//free`, 끝 슬래시)와 같은 출처 전체 주소, 하위 폴더 접두사 처리는 종전과 같습니다 (ActionDispatcher.ts `resolveNavigateFallbackAction`·`handleNavigate`, support/navPolicy.ts `isOffSiteNavTarget`, 회귀: `template-engine/__tests__/ActionDispatcher.handleNavigate.fallback.test.ts`·`support/__tests__/navPolicy.test.ts`, 종전 코드 8건 실패 확인)
- 하위 폴더에 설치한 사이트(`/g7/`)에서 글 목록 행, 쇼핑 카테고리, 쇼핑 쪽 넘김처럼 경로 없는 `navigate` 를 단 링크를 누르면 SPA 이동 대신 문서 전체를 다시 부르던 문제를 고쳤습니다. 링크가 그린 `href` 는 마운트 접두사를 품은 브라우저 주소(`/g7/board/free/2849`)인데, 같은 출처 전체 주소(`https://…/g7/…`)만 접두사를 벗기고 루트 상대 경로는 접두사째 라우트에 대조해 미등록으로 읽은 뒤 미등록 경로 폴백(같은 탭 openWindow)으로 갔습니다. 도착 화면은 맞았지만 입력 중인 상태와 스크롤을 잃고 문서와 부트 자산을 다시 받았습니다. 이제 접두사를 품은 루트 상대 목적지도 벗겨 대조하고, 히스토리에는 Router 가 접두사를 한 번만 붙입니다. 접두사 경계가 아닌 경로(`/g7abc/…`), 이미 벗겨진 경로, 루트 설치는 종전과 같고, 사이트 밖 판정(`//`, 스킴)은 벗기기 전에 먼저 합니다. 관리자 모듈 라우트처럼 언어 접두 패턴(`*/admin/…`)은 접두사를 언어 자리로 받아 우연히 맞았기 때문에 관리자 화면에서는 드러나지 않았습니다. 이 버전의 하위 폴더 지원이 링크 `href` 로 가는 이동(engine-v1.80.1)을 함께 다루지 않아 생긴 결함입니다 (ActionDispatcher.ts `handleNavigate`, 회귀: `template-engine/__tests__/ActionDispatcher.linkClick.test.tsx`·`ActionDispatcher.handleNavigate.fallback.test.ts`, 종전 코드 4건 실패 확인)

#### WebSocket 구독

- 같은 `channel:event` 를 두 곳이 WebSocket 구독하면 두 번째 콜백이 연결되지 않고, 한쪽이 해제하면 다른 쪽 수신도 끊기던 문제를 고쳤습니다. 이제 각 구독이 따로 수신하고 해제됩니다 (websocket/WebSocketManager.ts `subscribe`·`unsubscribe`, 회귀: `websocket/__tests__/WebSocketManager.multiSubscriber.test.ts`)
- 화면 전환 직후 WebSocket 데이터소스 구독을 준비하는 사이(모듈 import 대기) 새 화면 전환이 시작되면, 옛 화면 구독이 해제 목록 밖에 남아 계속 수신하던 문제를 고쳤습니다. 같은 `channel:event` 다중 구독이 각각 수신되는 지금은 새 화면 구독과 겹쳐 같은 이벤트를 두 번 받을 수 있었습니다. 구독을 마친 시점에 화면 전환이 바뀌었으면 그 구독을 바로 해제하고 목록에 싣지 않습니다 (TemplateApp.ts `handleRouteChange` WebSocket 구독부)

#### 핸들러 등록과 DevTools

- 언어 전환 뒤 핸들러 재등록 순서가 부트와 달라(부트: 모듈 → 플러그인 → 템플릿, 전환 뒤: 모듈 → 템플릿 → 플러그인) 같은 이름의 핸들러가 전환 전에는 템플릿, 전환 뒤에는 플러그인으로 바뀌던 문제를 고쳤습니다. 전환 뒤에도 모듈 → 플러그인 → 템플릿 순서로 재등록합니다 (TemplateApp.ts 언어 전환 재초기화, 회귀: `__tests__/TemplateApp.reinitOrder.test.ts`)
- DevTools 의 엔진 기본 핸들러 목록이 13종만 보이던 문제를 고쳤습니다(`scrollIntoView`·`reloadExtensions`·`reloadModuleHandlers`·`reloadPluginHandlers`·`suppress` 누락). 기본 등록과 DevTools 목록이 한 목록(`ENGINE_MAP_HANDLER_META`)에서 나옵니다 (ActionDispatcher.ts `registerBuiltInHandlerMetadata`)

## [engine-v1.93.0] - 2026-11-14

### Added

- 관리자 로그인 인계. `loginHandoff` 액션과 `AuthManager.loginWithHandoff()` 가 관리자 인증 타입(`target="admin"`)도 받아 `POST /api/auth/admin/login/handoff` 로 교환합니다(코어 7.2.0 의 관리자 인계 경로). 종전에는 관리자 타입이 요청 없이 오류였습니다. 반환 모양과 `/api/auth/*` globalHeaders 는 사용자 인계와 같습니다 (auth/AuthManager.ts `defaultConfigs.admin.handoffEndpoint`, ActionDispatcher.ts `handleLoginHandoff`, 회귀: `auth/__tests__/AuthManager.handoff.test.ts` 관리자 3건·`__tests__/actions/loginHandoff.test.ts` 관리자 분기)
- 로그아웃 뒤 서버가 정한 곳으로 이동. 로그아웃 응답 `data.redirect_url` 이 같은 출처 경로(`sanitizeNavPath` 통과)면 로그인 화면 대신 그 경로로 갑니다(외부 인증의 IdP 로그아웃 등은 서버의 같은 출처 라우트가 이어서 보낸다). 없거나 다른 출처 주소면 종전대로 로그인 화면입니다 (auth/AuthManager.ts `logout`, 회귀: `auth/__tests__/AuthManager.logout.test.ts`)

### Changed

- 로그인·인계 액션의 실패 결과가 서버 응답의 `errors`(`code`·`redirect_url`·`method_label`)를 레이아웃 오류 분기(`{{error.errors.*}}`)에 그대로 넘기는 것을 시험으로 잠갔습니다 — 코어 7.2.0 의 403 `auth.password_auth_disabled`·409 `auth.external_step_required` 안내용. 엔진 코드 변경은 없습니다(기존 오류 문맥이 이미 넘김) (회귀: `__tests__/actions/loginHandoff.test.ts`)

### Fixed

- DataGrid 셀(`cellChildren`·`subRowChildren`)과 확장 행(`expandChildren`) 안의 `{{_computed.x}}` 가 늘 undefined 이던 문제(engine-v1.19.1 부모 문맥 병합 때부터). `G7Core.renderItemChildren` 이 셀 문맥에 빈 `_computed` 를 먼저 넣어 셀 렌더 함수의 부모 문맥 병합(없는 키만)이 막혔고, `renderExpandContent` 는 expandContext 평가에만 최신 계산값을 쓰고 자식 문맥에는 빈 객체를 넣었습니다. 셀 문맥의 `_computed` 기본값을 부모 컴포넌트의 최신 계산값(`componentContext.computedRef.current`, 없으면 `parentDataContext._computed`)으로 둡니다. 셀 문맥이 `_computed` 를 직접 주면 그 값이 이기고, 부모 문맥이 없는 호출(CardGrid)은 종전처럼 빈 객체입니다. 영향 화면: 통계 리포트 표(`_computed.reportName`), 이커머스 상품 목록 통화 열(`_computed.currencyDisplayColumns`) (G7CoreGlobals.ts. 잠금: `__tests__/G7CoreGlobals.itemChildrenComputed.test.ts` — 수정 전 3 red · 대조군 2)
- 동작의 `confirm` 식이 빈 문구로 풀려도 빈 확인창이 뜨던 문제. 식 원문의 유무로 판정해 `confirm="{{hasToken ? '$t:…' : ''}}"` 가 묻지 않을 때도 `confirm('')` 을 불렀습니다. 이벤트 핸들러 경로와 `dispatchAction` 경로 모두 문구를 풀고 번역한 뒤 비었으면(빈 문자열·공백) 확인창 없이 실행합니다. 묻지 않으려면 식이 `''` 를 돌려줍니다(`false` 는 보간이 문자열 "false" 로 푼다) (ActionDispatcher.ts `resolveConfirmMessage`. 잠금: `__tests__/ActionDispatcher.emptyConfirm.test.ts` — 수정 전 8 red · 대조군 4)

## [engine-v1.92.0] - 2026-11-14

### Added

- 로그인 인계 코드를 교환해 로그인하는 `loginHandoff` 액션과 `AuthManager.loginWithHandoff()` 를 추가했습니다. 외부 인증(소셜 로그인 등)이 본인 확인을 마친 회원에 대해 코어가 발급한 일회용 코드(`/login?login_handoff=…`)를 로그인 화면이 `POST /api/auth/login/handoff` 로 바꾸면, 서버가 잠금·회원 상태·2단계 인증·비밀번호 변경·휴면 해제를 비밀번호 로그인과 똑같이 처리합니다. 반환 모양은 `login` 액션과 키 단위로 같아(`login`·`loginHandoff` 가 같은 변환 `toLoginResponse` 를 공유) 로그인 화면의 2단계 인증 블록·비밀번호 변경 블록·휴면 해제 안내 분기를 그대로 씁니다. `/api/auth/*` globalHeaders(장바구니 키 등)도 같이 실립니다. 사용자 인증 타입만 지원하며(`AuthConfig.handoffEndpoint`), 관리자 타입은 요청 없이 오류입니다. 레이아웃 편집기 액션 목록에도 「로그인 인계 코드로 로그인」 이 추가됐습니다 (auth/AuthManager.ts `loginWithHandoff`, ActionDispatcher.ts `handleLoginHandoff`·`toLoginResponse`, layout-editor/spec/coreActionRecipes.ts, 회귀: `auth/__tests__/AuthManager.handoff.test.ts`·`__tests__/actions/loginHandoff.test.ts`)
- 엔진 화면 안에서 서버의 개발자 화면(코어 7.2.0 의 `routes/custom.php`) 주소로 이동하면 엔진이 그 주소를 직접 그리지 않고 전체 페이지 이동(`location.assign`)으로 서버에 넘깁니다. 뒤로·앞으로 가기로 그 주소에 돌아오면 페이지를 다시 적재(`location.reload`)해 서버가 그리게 합니다. 판정은 셸이 싣는 `G7Config.customRoutes = { user: [...], admin: [...] }`(라라벨 라우트 URI 의 `{param}` 구간을 `*` 로 바꾼 GET 패턴, `*` = 한 구간)로 하고, `/admin` 으로 시작하면 관리자 목록과 비교합니다. 쿼리·해시·끝 슬래시를 떼고 퍼센트 인코딩(한글)을 풀어 비교하며, 다른 출처 주소는 대상이 아닙니다. 패턴이 없으면(개발자 라우트 없음) 종전과 완전히 같습니다. 종전에는 템플릿 라우트에도 같은 주소(예: `/board/:slug`)가 있으면 엔진이 `pushState` 로 그려 개발자 화면이 보이지 않았고, 템플릿 라우트에 없는 주소만 navigate 대체 동작(`location.assign`)으로 우연히 서버에 갔습니다 (routing/CustomRouteMatcher.ts 신설, routing/Router.ts `executeNavigation`·`handlePopState`, 회귀: `routing/__tests__/CustomRouteNavigation.test.ts`)
- 개발자 화면 주소 판정은 서버 라우트의 경로 제약을 따릅니다. 패턴의 `*` 는 제약 없는 한 구간, `{정규식}` 은 그 구간 전체가 정규식과 맞아야 하는 구간이며(예: `/board/{slug}/{id}` 에 `whereNumber('id')` 면 `/board/*/{[0-9]+}`), 구간 수가 같아야 합니다. 제약을 잃으면 `/board/free/write` 처럼 서버가 그리지 않는 엔진 주소까지 전체 이동으로 넘어갑니다 (CustomRouteMatcher.ts, 회귀: `CustomRouteNavigation.test.ts` route_constraints_respected)

## [engine-v1.91.1] - 2026-11-14

### Fixed

- 렌더 전 `init_actions` 에서 등록한 `startInterval` 의 틱이 화면 `_local` 을 갱신하지 못하던 문제를 고쳤다. 틱은 등록 문맥으로 돌아 ① 렌더 전 데이터 스냅숏을 읽어 렌더 뒤 바뀐 값을 보지 못했고 ② 컴포넌트 writer 가 없어 `setState`(target `local`)가 렌더 전 경로(저장소 B 만)로 가서 저장소 A 가 가진 같은 키(클릭 `setState`·init 값)에 가려졌다. 본인인증 전체화면(`auth/identity_challenge`, 사용자·관리자 템플릿)이 들어가자마자 「코드 만료」 를 띄우고, [재전송] 뒤 대기 시간이 줄지 않아 새로고침해야 다시 누를 수 있었다. 이제 `TemplateApp.executeInitActions` 가 init 문맥에 시작 세대(`__initRouteGeneration`)를 남기고, 그 값이 있고 컴포넌트 writer 가 없는 타이머의 틱은 매번 `_global`·`_local`(sequence 시작 상태 포함)을 현재 값으로 다시 읽는다. `_local` 쓰기는 액션 밖 writer(`G7Core.state.setLocal` — 저장소 B·화면 덧칠·덮어쓰기 기록)로 하되, 병합은 엔진 규칙(`deepMergeWithState` + 빈 객체 교체)으로 먼저 계산해 최상위 키만 shallow 로 넘기고, 호출 동안 `__g7ActionContext` 를 비우고 `__g7SequenceLocalSync` 를 되돌린다 — 다른 동작이 await 하는 사이 틱이 돌아도 그 동작의 writer(모달 저장소 A)·대기 중인 sequence 상태를 건드리지 않는다(ActionDispatcher `handleStartInterval`·`createDetachedTickContext`·`handleSetState`, `ActionContext.detachedTick`). `route`·`query`·`_computed` 는 등록 시점 값 그대로다.
- 같은 타이머가 화면을 떠난 뒤에도 계속 돌며 다음 화면 `_local` 에 앞 화면 키를 쓰던 문제를 고쳤다(`stopAllIntervals` 를 부르는 곳이 없었다 — 타이머 맵 주석도 바로잡았다). 렌더 전 `init_actions` 에서 등록한 타이머는 경로 전환 세대가 init 시작 세대와 달라지면 스스로 멈춘다 — init 은 경로마다 다시 돌아 화면이 여전히 원하면 같은 id 로 다시 등록한다. init 이 await 하는 사이 경로가 바뀐 경우(뒤로 가기 경합)도 시작 세대로 판정해 새 세대에 붙지 않는다. 데이터 소스 `onSuccess`·컴포넌트 동작에서 등록한 타이머는 종전과 같다(레이아웃이 `stopInterval` 로 멈춘다).
- 발생 시점: `startInterval` 과 본인인증 전체화면을 함께 들인 회원 인증 인프라(engine-v1.45.0 무렵)부터. 회귀 잠금: `__tests__/DynamicRenderer.intervalTickFromInit.test.tsx`(실물 TemplateApp init 실행기·루트 렌더러, 수정 전 코드에서 red).

## [engine-v1.91.0] - 2026-11-11

### Added

- `G7Core.style.setRules(key, css, opts?)` · `remove(key)` · `has(key)` — 런타임 CSS 규칙 헬퍼(`resources/js/core/style/RuntimeStyleSheet.ts`). 기존 `G7Core.style`(`mergeClasses`·`conditionalClass`·`joinClasses`)에 더했다. `<style>` 요소를 만들지 않고 생성형 스타일시트(`new CSSStyleSheet()` + `replaceSync`)를 `document.adoptedStyleSheets` 에 더한다(배열을 덮어쓰지 않고 이어 붙이며, 제거는 자기 시트만 거른다). 같은 key 는 교체. 반환 핸들은 `{key, mode: 'adopted' | 'element', remove()}`. adopted 모드에서도 `<head>` 에 표식 요소 `<meta id="{key}" data-g7-runtime-style="adopted">` 를 붙였다가 제거 때 뗀다(`opts.markerAttrs` 로 속성 추가, `style` 이름은 무시). 기능이 없는 환경(구형 브라우저·jsdom)은 `<style id="{key}" data-g7-runtime-style="element">` 로 폴백한다. 레지스트리는 `window.__g7RuntimeStyles`(Map)라 편집기·DevTools 번들에 모듈이 복제돼도 한 곳을 공유한다. 모듈 내부용으로 `getCssText(key)`·`getSheet(key)` 도 있다(전역에는 노출하지 않음).
- `G7Core.inlineStyle` — 본문 서식 지연 장치(`resources/js/core/contentStyle/InlineStyleDeferral.ts`). `ATTR`(`'data-g7-style'`) · `defer(html)` → `{html, token}`(정화 전에 태그 안의 `style=` 을 1회용 이름 `data-g7-style-{token}` 으로 바꿈) · `installHook(purifyInstance, config, token)`(전용 DOMPurify 인스턴스의 `beforeSanitizeAttributes`·`afterSanitizeAttributes` 훅이 그 이름만 `data-g7-style` 로 올림) · `sanitize(purifyInstance, html, config)`(이름 바꾸기 → 훅 → 정화 → 훅 해제를 한 번에) · `apply(root)` → 적용한 요소 수(`[data-g7-style]` 마다 `el.style.cssText` 에 대입하고 속성 제거, 루트 자신 포함). 원문에 이미 적혀 있던 `data-g7-style` 은 버리고, 정화 설정이 `style` 을 금지하면(`FORBID_ATTR` 에 포함, 또는 `ALLOWED_ATTR` 이 있는데 `ALLOWED_ATTR`·`ADD_ATTR` 어디에도 없음) 올리지 않고 버린다.
- `G7Core.contentPolicy.sanitize(purify, html, { …, G7_DEFER_STYLE: true })` — 플래그가 있으면 출력의 `style` 속성을 `data-g7-style` 로 옮긴다(호출자가 DOM 에 붙인 뒤 `G7Core.inlineStyle.apply(root)`). 후보 태그(`video` 등)는 허용 속성 목록에 `style` 이 없으면 서식을 버린다(종전 결과와 같음). 플래그가 없으면 출력은 종전과 같다 — `apply` 를 구현하지 않은 옛·외부 템플릿에서 서식이 통째로 사라지지 않게 하기 위해서다. 플래그는 `G7_KEEP_FORBID_TAGS` 처럼 걸러 DOMPurify 에 넘기지 않는다.

### Changed

- 전환 덮개(`transition_overlay`)의 타겟 지정 규칙과 스켈레톤·스피너 덮개의 타겟 규칙을 `<style>` 요소 대신 `RuntimeStyleSheet` 로 붙인다(키 `g7-transition-overlay`·`g7-skeleton-overlay-style`). `<head>` 에는 같은 id 의 표식 요소가 남으므로 「같은 id 요소가 있으면 덮개가 떠 있다」는 계약은 그대로지만, 태그는 `<style>` 이 아니라 `<meta>` 다(TemplateApp).
- 기본 스피너(커스텀 `spinner.component` 미지정)를 `innerHTML` 의 `style` 속성 문자열 대신 요소 + 코어 정적 CSS 클래스(`g7-spinner-overlay`·`g7-spinner`)로 그린다. 색을 바꾸는 CSS 변수 `--g7-overlay-bg`·`--g7-spinner-color` 는 그대로다. `@keyframes g7-spin` 은 런타임 주입에서 코어 정적 CSS(`public/assets/core/css/g7-core.css`)로 옮겼다 — 이 이름에 기대는 템플릿 로딩 컴포넌트는 그대로 동작한다(TemplateApp).
- 본문의 외부 영상 상자(`renderEmbeds()` 가 만드는 `.g7-embed`)가 `style` 속성 대신 `data-aspect` 속성(목록에 있는 비율만)과 코어 정적 CSS 로 비율·배치를 정한다. 목록 밖 비율은 기본(16:9)이다(ContentPolicyRuntime).

### Fixed

- 엄격한 스타일 정책(`style-src 'self'; style-src-attr 'none'` 또는 `style-src-elem 'self'`)을 건 사이트에서 코어 런타임이 만든 스타일이 적용되지 않던 문제. 고친 자리:
  - 전환 덮개·스켈레톤·스피너 덮개 — `<head>` 에 붙인 `<style>` 이 막혀 덮개가 보이지 않고 앞 화면이 비쳤다(TemplateApp, 위 Changed).
  - 엔진 오류 화면 — `innerHTML` 의 `style` 속성이 막혀 제목·버튼이 무스타일로 그려졌다. `g7-error*` 클래스 + 코어 정적 CSS 로 바꿨다. 다크 모드는 `prefers-color-scheme` 미디어 쿼리(ErrorDisplay).
  - 레이아웃 로드 실패·컴포넌트 없음·컴포넌트 오류 안내 — 같은 원인. `g7-layout-error__*`·`g7-layout-placeholder__*`·`g7-layout-component-error__*` 클래스로 바꿨다(LayoutLoader).
  - 시스템 배너 — 배너 항목을 `style` 속성 문자열로 그려 배경·글자색이 사라졌다. 요소를 만들고 고정 모양은 `g7-system-banner` 클래스, 배너별 배경·글자색은 `el.style` 대입으로 준다. 메시지는 종전대로 HTML 문자열을 받는다(SystemBannerManager).
  - 레이아웃 편집기 — 툴바 규칙(저장 스피너 `@keyframes g7le-spin`·압착 차단), 공통 레이아웃 슬롯 표시 규칙(번역 문구는 CSS 변수 `--g7le-slot-label`), 빈 표 셀 최소 크기 규칙, 권한 가드된 편집기 CSS 자산(키 `g7le-asset:{href}`, 표식 요소에 `data-g7le-asset`), 미리보기 미디어 격리의 컨테이너 지정 규칙을 `<style>` 요소 대신 `RuntimeStyleSheet` 로 붙인다. 생성형 시트는 `ownerNode` 가 없어 미디어 격리의 속성 옵트아웃이 걸리지 않으므로 시트 객체 비교로 격리 대상에서 뺀다. 생성형 시트의 `replaceSync` 는 `@import` 를 무시하므로 편집기 CSS 에 `@import` 가 있으면 경고를 남긴다(EditorToolbar·PreviewCanvas·TableInplaceOverlay·useEditorTemplateAssets·usePreviewMediaIsolation·editorRuntimeStyles).
  - DevTools 패널 — 패널 CSS 를 `<style>` 요소 대신 `RuntimeStyleSheet`(키 `g7-devtools-styles`)로 붙인다(devtools/ui/styles).

배경: 엄격한 스타일 정책에서 막히는 것은 세 가지다 — `<style>` 요소, HTML 문자열(서버 HTML·`innerHTML`·`dangerouslySetInnerHTML`)의 `style="…"` 속성, `setAttribute('style', …)`. Chrome 156 실측에서 `document.adoptedStyleSheets`, 기존 `<link>` 시트의 `insertRule`, `el.style.x = …`·`el.style.cssText = …`·`el.style.setProperty()`, React `style` prop 은 위반 0건이었다. 같은 실측에서 엄격 정책 아래 HTML 문자열을 `DOMParser`·`<template>` 로 **파싱만 해도** 그 안의 `style` 속성이 위반으로 보고됐다 — 그래서 본문 서식 지연은 정화 뒤에 속성을 옮기는 방식이 아니라 정화(=파싱) **전에** 속성 이름을 바꾸는 방식이다. 발생 시점: 각 기능이 처음 들어온 때부터다(타겟 지정 덮개 engine-v1.23.0, 스켈레톤 engine-v1.24.0, 스피너 engine-v1.29.0). 스타일 정책을 걸지 않은 사이트에서는 드러나지 않았다. 한계: `adoptedStyleSheets` 가 없는 브라우저는 `<style>` 폴백이라, 그 브라우저에서 정책을 강제하면 덮개가 표시되지 않는다. 서버 짝: 셸·오류·점검 화면의 `<style>` 블록을 코어 정적 CSS 2종(`g7-core.css`·`g7-standalone.css`)으로 옮겼고, 스타일 정책 설정(`security.csp_style_mode`·`csp_style_level`)이 생겼다. 회귀 잠금: `style/__tests__/RuntimeStyleSheet.test.ts`, `contentStyle/__tests__/InlineStyleDeferral.test.ts`, `__tests__/TemplateApp.overlayNoInlineStyle.test.ts`, `__tests__/coreCss.contract.test.ts`(런타임이 쓰는 클래스·keyframes 가 코어 정적 CSS 에 있는지), `template-engine/__tests__/coreRuntime.noInlineStyle.test.ts`, `contentPolicy/__tests__/ContentPolicyRuntime.noInlineStyle.test.ts`, `template-engine/layout-editor/__tests__/noInlineStyleElement.test.tsx`, `devtools/__tests__/injectDevToolsStyles.test.ts`.

## [engine-v1.90.1] - 2026-11-09

### Fixed

- 「본문 콘텐츠」의 「그림 캡션」을 꺼도 사용자·관리자 화면에 캡션(`<figcaption>`)이 그대로 보이던 문제 — `figcaption` 은 DOMPurify 가 원래 받는 태그라 후보를 꺼도 금지되지 않았다. 서버 규칙에 표시 제거 태그 `render_policy.drop_tags`(캡션 끔이면 `['figcaption']`)를 더하고, `ContentPolicyRuntime.sanitize()` 가 이 태그를 `FORBID_TAGS` + `ADD_FORBID_CONTENTS` 로 내용째 지운다(그림 `figure`·`img` 는 남김). 편집기 금지 목록(`forbid_tags`)에는 넣지 않아 저장 원문은 그대로이고 다시 켜면 복원된다.
- 「외부 영상 삽입」을 끄면 영상 주소가 사라지고 빈 `<figure class="media"></figure>` 만 남던 문제 — 끈 규칙에는 `oembed` 가 허용 태그에 없어 정화 단계에서 지워져 `renderEmbeds()` 가 링크로 바꿀 기회가 없었다. `sanitize()` 가 `oembed`(`url` 속성은 `oembed` 에서만)를 늘 통과시켜 `renderEmbeds()` 가 원래 주소 `rel="noopener noreferrer nofollow"` 새 창 링크로 바꾼다 — 봇 화면(`finalize('bot')`)과 같은 결과.

배경: engine-v1.90.0 의 끈 상태 표시를 실측하지 않았다(이후 점검에서 발견). 서버 짝: `ContentHtmlPolicy::displayDropTags()`·`DISPLAY_DROP_WHEN_OFF`, 봇 화면 `finalize('bot')` 도 캡션을 지운다. 회귀 잠금: `contentPolicy/__tests__/ContentPolicyRuntime.test.ts`(끈 상태 2건 + 고정본 1건, 수정 전 3건 red), 두 템플릿 `HtmlContent.contentPolicy.test.tsx`(끈 상태 2건씩, 수정 전 red).

## [engine-v1.90.0] - 2026-11-08

### Added

- `G7Core.contentPolicy` — 본문 콘텐츠 규칙 런타임(`resources/js/core/contentPolicy`). 서버가 코어 환경설정 「본문 콘텐츠」로 계산해 `_global.settings.content.render_policy` 로 내려주는 규칙을 읽어, 템플릿 표시기와 편집기 플러그인이 태그 목록을 하드코딩하지 않고 같은 규칙을 쓴다. `getPolicy()` · `sanitize(purify, html, baseConfig)`(템플릿이 넘긴 DOMPurify 로 전용 인스턴스를 만들어 정화 — 켜진 후보 태그(`figcaption`·`video`·`audio`·`source`·`oembed`)와 운영자 추가 태그만 금지 목록에서 빼고, 후보 태그는 정해진 속성만, 미디어 `src`·`poster` 는 서빙 주소 패턴에 맞을 때만 남긴다. 호출자가 덧붙인 금지는 `G7_KEEP_FORBID_TAGS` 로 받아 규칙이 풀지 못한다. 규칙이 없으면(옛 서버) `null` 을 돌려 호출자가 종전 경로를 쓴다) · `resolveEmbed(url)` · `renderEmbeds(fragment)`(`oembed[url]` 을 켜진 서비스의 서버 컴파일 정규식에 맞춰 꺼낸 id 로만 플레이어 주소를 채운 샌드박스 iframe 으로 바꾼다 — 원본 주소는 iframe 에 넣지 않고, 맞지 않으면 `rel="noopener noreferrer nofollow"` 링크) · `editorConstraints()`(편집기용 서비스 목록·금지 태그·업로드 동영상/오디오 허용).

배경: 편집기는 외부 영상(`<oembed>`)·그림 설명(`<figcaption>`)을 저장하는데 표시기(DOMPurify 기본 금지)·봇 정화기가 지워 본문에서 사라졌고, 업로드한 동영상·오디오를 재생할 태그도 통과하지 못했다. 서버 짝: `App\Support\Content\ContentHtmlPolicy`·`EmbedProviderRegistry`. 회귀 잠금: `contentPolicy/__tests__/ContentPolicyRuntime.test.ts`(3)·`embedPatternParity.test.ts`(표본 20 — PHP `EmbedProviderRegistryTest` 가 쓴 같은 사례 파일).

## [engine-v1.89.0] - 2026-11-08

### Added

- `G7Core.contentMedia` — 본문 미디어 업로드 계약 런타임(`resources/js/core/contentMedia`). 확장(게시판·페이지·이커머스)이 확장점 `html_editor` 의 prop `mediaUpload` 로 업로드 계약(`ContentMediaUploadTarget` — 주소·폼 필드·허용 헤더·응답 경로·서빙 주소 정규식·종류별 정책)을 넘기면, 편집기 플러그인은 확장의 API 경로를 모른 채 `normalizeTarget`(형식이 틀리거나 다른 출처 주소면 null, 헤더는 허용 목록만) · `validateFile`(종류·확장자·크기 사전 판정) · `countReferences`·`isAtLimit`(문서당 개수 사전 차단) · `upload`(어댑터 선택 → `{url, id?, kind}`) 를 쓴다. 기본 어댑터는 ApiClient + FormData 이고 토큰 없이 보낸 요청의 401 은 거절 그대로 호출자에게 전달된다(engine-v1.88.2). `registerAdapter({id, priority?, supports, upload})` → 해제 함수 · `listAdapters()` 로 다른 저장 방식을 끼울 수 있다. 문구 `core.content_media.client.*`·`core.content_media.policy.*`(ko·en·ja).

### Fixed

- 사용자 화면의 토큰 갱신이 늘 404 로 실패하던 문제 — `AuthManager` 사용자 설정의 갱신 주소가 `/auth/refresh` 였는데 서버 라우트는 `POST /api/user/auth/refresh` 뿐이다(같은 묶음의 `/auth/user`·`/auth/logout` 은 서버에 별칭이 있다). 사용자 갱신 주소를 `/user/auth/refresh` 로 바꿨다. 관리자 `/admin/auth/refresh` 는 그대로. 회귀 잠금: `auth/__tests__/AuthManager.refreshEndpoint.test.ts`(2 — 수정 전 사용자 1 red).

배경: 편집기 이미지 업로드가 플러그인 고유 경로 하나뿐이라 게시판 첨부 정책·권한·비회원 소유권과 따로 놀았고, 동영상·오디오를 넣을 길이 없었다. 서버 짝: `App\Support\ContentMedia\*`·`App\Rules\ContentMediaFile`. 회귀 잠금: `contentMedia/__tests__/ContentMediaRuntime.test.ts`(14).

## [engine-v1.88.2] - 2026-11-08

### Added

- `G7Core.api.isAnonymousUnauthorized(error)` — 토큰 없이 보낸 요청이 401 로 거부됐는지 판정한다(`status === 401 && error.g7Auth.tokenSent === false`). 확장 핸들러가 「로그인이 필요합니다」 안내를 띄우고 입력을 그대로 두는 데 쓴다.

### Fixed

- 비회원이 권한 없는 기능(사용자 글쓰기 편집기의 이미지 업로드, 비회원 주문의 모바일 결제 승인키, 비회원 클레임 신청 등 `G7Core.api` 직접 호출)을 누르면 401 을 세션 만료로 보고 로그인 화면(`reason=session_expired`)으로 옮겨 쓰던 글·입력이 사라지던 문제 — ApiClient 요청 인터셉터가 Authorization 을 실었는지 요청 시점에 기록하고(`_g7AuthTokenSent`, 호출자가 직접 넣은 헤더 포함), 응답 인터셉터는 토큰을 싣지 않은 요청의 401 에 토큰 갱신·삭제·`onUnauthorized` 를 부르지 않고 `error.g7Auth = { tokenSent: false }` 를 붙여 호출자에게 돌려준다. 토큰을 실은 요청의 401 은 종전대로 갱신 → 실패 시 로그인 이동이다. 응답 시점의 토큰 유무는 판정에 쓰지 않는다(그사이 다른 요청의 갱신 실패로 지워지거나 다른 탭에서 로그인했을 수 있다).

배경: `TemplateApp` 의 `setOnUnauthorized` 콜백은 「콜백 발동 = 토큰이 거부됨」을 전제로 `session_expired` 를 붙이는데, 그 전제는 데이터소스가 토큰 없으면 required 요청을 건너뛴다는 데에만 기대고 있었고 `G7Core.api` 직접 호출에는 성립하지 않았다. 발생 시점: 401 → onUnauthorized 구조 도입(2cd06d3ac7, 2025-11-11) 이후 7.1.4 까지. 회귀 잠금: `api/__tests__/ApiClient.anonymousUnauthorized.test.ts`(7 — 수정 전 5 red), `ApiClient.crossOriginResponse.test.ts` 동일 출처 401 갱신 회귀.

## [engine-v1.88.1] - 2026-11-08

### Fixed

- `reloadExtensions` 가 모듈·플러그인 자산(JS·CSS)을 다시 붙이다 실패하면, 확장을 켜고 끄는 일 자체는 끝났는데도 내부 문구 「Failed to execute action: reloadPluginHandlers」(모듈은 `reloadModuleHandlers`)가 오류 토스트로 떴다. 이제 자산 재로드 실패는 로그만 남긴다 — 자산은 다음 새로고침에 다시 붙는다.

배경: `reloadExtensions` 는 자산 재로드를 `try/catch` 로 감싸 실패를 삼키도록 짜였지만, 위임을 `executeAction` 으로 해서 그 안의 기본 오류 처리기가 삼키기 전에 토스트를 먼저 띄웠다. 플러그인을 켜자마자 다시 끄거나(켜기 뒤 자산을 받는 동안 꺼져 404), 서버가 라우트 캐시를 다시 굽는 사이(500) 자산 요청이 세 번 모두 실패하면 드러났다(실측: GDPR 켜기 뒤 `plugin.css` 404·404·500). 이제 등록 핸들러를 직접 불러 오류 처리기를 거치지 않는다. 확장 4종(모듈·플러그인·템플릿·언어팩)의 관리자 목록·창 성공 체인 전수 — 자산을 붙이는 것은 모듈·플러그인 두 경로뿐이고, 템플릿·언어팩은 `reloadExtensions` 를 정보 없이 불러 이 경로를 타지 않는다. `reloadExtensionState`·`refetchDataSource` 는 실패를 단계별로 삼켜 던지지 않는다.

회귀 잠금: `__tests__/ActionDispatcher.reloadExtensions.test.ts` 「자산 재로드가 실패해도 토스트를 띄우지 않고 reloadExtensions 는 끝까지 간다」 2건(모듈·플러그인, 고치기 전 2 실패 — `handleToast` 가 「Failed to execute action: reloadPluginHandlers」로 1회 호출).

## [engine-v1.88.0] - 2026-11-04

### Added

- 관리자 화면도 브라우저 탭 제목을 화면마다 바꾼다 — 「{화면 제목} - {사이트 이름} 관리자」(영어 `Admin`, 일본어 `管理画面`). 화면 제목은 레이아웃이 선언한 `meta.title`(식·`$t:` 허용), 없으면 라우트 제목이다. 검색엔진 규칙(SEO 선언·확장 제목 틀·코어 접미사 설정·사이트 첫 화면 규칙)은 관리자에 쓰지 않는다. 사이트 이름과 언어별 접미사는 관리자 셸이 `G7Config.seoTitle`(`SeoTitleRuleExporter::exportForAdmin`)로 넘긴다 — 값이 없는 옛 서버에서는 종전처럼 셸 제목을 둔다. 컨트롤러·화면 세대 판정(이동 시작 때 라우트 제목, 앞 화면의 늦은 데이터 무시)은 사용자 화면과 같다(`DocumentTitleOptions.mode`·`TitleComputeDeps.mode`).

배경: engine-v1.86.0 이 탭 제목 컨트롤러를 사용자 템플릿에서만 켜, 관리자 화면은 어느 화면에서나 셸 제목 「{앱 이름} - Admin」 그대로였다(탭 여러 개를 열면 구분되지 않음). 발생 시점: engine-v1.86.0 설계 범위 밖(미구현). 회귀 잠금: `TemplateApp.documentTitle.test.ts` 관리자 4건 — 관리자 켜기 제거 변이 3 red, 관리자 후보 갈래 제거 변이 2 red.

### Fixed

- 레이아웃 편집기 페이지 설정의 다국어 칸(검색 제목·검색 설명·OG/Twitter 제목·설명, 페이지 이름·설명)을 연달아 입력하면 먼저 입력한 칸의 값이 빠지고, 입력 직후 저장하면 그 값이 빠진 채 저장되던 문제 — 다국어 칸은 키를 만든 뒤(서버 왕복, 수 초) 토큰을 문서에 쓰는데, 그사이 다른 칸 기록이 그린 시점의 옛 meta 로 통째 덮거나 저장이 먼저 나가 토큰이 빠지고 막 만든 키가 고아가 됐다. 기록 함수가 최신 문서 값 위에 쓰고(`usePageSettings` 최신 문서 참조, `PageSettingsModal.patchMetaKeepingOwnScroll` 최신 병합본 기준 SEO 나누기, `SeoForm` og/twitter 키 단위 패치), 저장은 진행 중인 다국어 키 생성 기록을 기다린 뒤 그 기록이 반영된 문서로 보낸다(`inflightCustomTextCommits`·`I18nTextField`·`useLayoutDocument.save`, 대기 상한 30초). 기다리는 사이 편집기가 닫히면(언마운트) 그린 문서로 저장을 마저 보낸다 — 토큰 기록과 닫기가 같은 순간이면 최신 문서를 받는 함수형 갱신이 돌지 않아 저장이 끝나지 않던 경합을 막는다. 발생: 다국어 칸 키 자동 생성 도입 이후(검색 제목은 engine-v1.87.1 에서 실제 제목에 쓰이며 드러남). 회귀 잠금: `layout-editor/__tests__/layouts/page-settings-seo-own-persist.test.tsx`(12 — 수정 전 5 red)·`page-settings-seo-save-roundtrip.test.tsx`(6 — 수정 전 3 red)·`hooks/useLayoutDocument.saveAfterUnmount.test.tsx`(3 — 닫기 경합 수정 전 1 red).
- 베이스 레이아웃을 물려받는 화면에서 페이지 설정 [기본 정보]·[검색엔진] 을 저장하면 베이스의 최상위 meta(`title`·`description`·`is_base`)가 그 화면 본문에 박혀, 이후 베이스의 이름·설명을 바꿔도 따라가지 않던 문제(기존 결함) — 서버 병합(`mergeMeta`)이 seo·scroll_restoration 밖의 최상위 키를 얕게 덮어쓰므로, 이 화면이 직접 적은 키와 이번에 바꾼 키만 남기고 `is_base` 는 저장하지 않는다(`PageSettingsModal` `dropInheritedTopLevelMeta`, extends 가 있는 화면만). 회귀 잠금: `layout-editor/__tests__/layouts/page-settings-meta-inherit-persist.test.tsx`(6).
- 브라우저 탭 제목이 확장 제목 틀의 필수 변수(`required: true` — 상품명 등)가 빈 채로 틀을 치환해, 상품 정보를 받는 동안 「특가」처럼 틀의 고정 글자만 남은 제목을 보이던 문제 — 필수 변수가 비면 그 확장 **제목** 틀을 후보에서 빼고 다음 후보(화면 제목 등)로 넘어간다. 설명 틀은 그대로 쓴다. 서버 `SeoTitleRule::hasMissingRequired` 와 같은 규칙(`routing/DocumentTitle.ts` `hasMissingRequiredSeoVar`). 회귀 잠금: `routing/__tests__/DocumentTitle.parity.test.ts` `required_vars` 사례 5건(서버 `SeoTitleRuleParityTest.php` 와 같은 사례 파일).
- 폼 화면에서 다른 레이아웃(목록 등)으로 옮기면 옮겨 간 화면 `_local` 에 앞 화면 폼(`form`)과 `hasChanges` 가 남던 문제(기존 결함 — 7.1.4 에서도 재현) — 레이아웃·경로 전환은 `_local` 과 `_localInit` 전역 추적을 비우는데, 새 화면이 그려지기 전 앞 화면 트리가 전역 상태 구독으로 다시 그려지면 `_local` 리셋으로 조건부 구역이 뒤집혀 새로 붙는 렌더러가 처리 기록 없이 아직 컨텍스트에 남은 앞 화면 `_localInit`(폼 + `hasChanges:false`)을 적용했다(관리자 상품 수정 → 뒤로 → 상품 목록). 전환이 떠나는 화면의 슬롯을 은퇴로 표시하고(`resetLocalInitTracking(slot)`), 렌더러는 은퇴한 슬롯을 적용하지 않는다(`isLocalInitRetired`). 새 화면의 새 슬롯은 종전대로 적용한다(engine-v1.79.0 「수정 → 등록 → 뒤로」 재적용 유지). 다음 폼으로 넘어가는 경로는 engine-v1.81.2 가 이미 막고 있었다. 회귀 잠금: `template-engine/__tests__/DynamicRenderer.localInitStaleScreenReapply.test.tsx`(4 — 은퇴 확인을 끄면 1 red).
- 브라우저 탭 제목 계산이 파이프 식(`{{값 | date}}` 등)을 `evaluateExpression` 으로 평가해, 인자 없는 파이프는 예외 없이 `0` 같은 오답 제목이 될 수 있던 문제 — 다른 평가 지점과 같이 `hasPipes` 면 `evaluatePipeExpression` 으로 평가한다(`routing/DocumentTitle.ts` 평가 도구). 회귀 잠금: `template-engine/__tests__/pipeBranchParity.test.ts`(평가 지점 전수 스캔 — 수정 전 이 지점 1건 red).

## [engine-v1.87.1] - 2026-11-04

### Changed

- 브라우저 탭 제목 후보에 레이아웃 편집기 「검색 제목」(`meta.seo.title`)을 더한다 — 순서: 리소스 `meta_title` → 페이지 `seo_meta.title` → **`meta.seo.title`** → 확장 제목 틀(`_seo`) → `meta.seo.og.title` → 라우트 제목. 서버 `SeoMetaResolver::resolveLayoutSeoValue`(제목·설명)와 같은 자리다. 식(`{{…}}`)·다국어 배열을 받고 식 안에서 `_seo` 를 읽는다(`og.title` 과 같은 평가 경로를 `layoutValueTier` 로 함께 쓴다).

배경: 편집기에서 저장한 「검색 제목」이 어디에서도 읽히지 않았다(공유 미리보기만). engine-v1.86.0 제목 규칙 도입 때부터 빠져 있었다. 번들 레이아웃·로컬·개발 서버 DB 에 이 값을 쓴 레이아웃은 0건이라 지금 화면 제목은 바뀌지 않는다.

회귀 잠금: `routing/__tests__/DocumentTitle.parity.test.ts` 「레이아웃 편집기 「검색 제목」」 3건(고치기 전 2 실패 — og 제목·라우트 제목이 나옴), 서버 짝 `tests/Unit/Seo/SeoMetaResolverTest.php` 3건.

## [engine-v1.87.0] - 2026-11-04

### Added

- 최근 검색어 런타임(`searchHistory/`) — 검색창에 제출한 검색어를 검색 범위(scope)별로 보관한다. 범위는 서버가 인라인한 `G7Config.searchScopes`(코어 `core.site` + 활성 확장 manifest `search_scopes`, 범위 → `{max_count}`)에 있는 것만 다루고, 없는 범위(선언 안 됨·확장 꺼짐·기능 꺼짐)는 조용히 건너뛴다. 회원은 서버(`/api/me/search-history`), 비회원은 localStorage `g7_search_history`(`{v:1, autoSave, items:{범위:[{k, t}]}}`, 최신순·범위별 보관 개수로 자름 — 쿠키 동의 플러그인이 코어 필수 키로 받는다). 같은 검색어(대소문자 무시)는 하나로 맨 앞에 올린다. 검색어는 연속 공백을 하나로·앞뒤 공백 제거·100자.
- 로그인 병합 — 비회원 → 회원이 되면(`authStateChange`, 부팅 때 이미 회원이어도) 브라우저 목록을 최신순 최대 200건으로 `POST /api/me/search-history/merge` 에 보내고 성공하면 브라우저 칸을 지운다(실패하면 남겨 다음 로그인 때 다시 보낸다). 인증이 바뀌면 회원 캐시를 버리고, 인증 세대가 바뀐 뒤 도착한 앞 계정의 조회 결과는 캐시에 넣지 않는다. 회원 데이터가 바뀌면(기록·삭제·전체 삭제·자동 저장 변경·병합 성공) 데이터 변경 세대를 올리고 진행 중 조회를 떼어 낸다 — 그 전에 출발한 목록 응답은 캐시·자동 저장 값에 쓰지 않고 최신 상태를 다시 받는다(조회 중 자동 저장을 끄면 늦게 온 옛 목록이 목록을 다시 보이게 하던 문제, 조회 중 기록한 검색어가 옛 목록에 덮여 빠지던 문제).
- 내장 핸들러 `recordSearchKeyword`(`params {scope, keyword}`) — 검색 이동 앞에 둔다. 범위 미선언·빈 검색어·자동 저장 꺼짐·관리자 화면(런타임 없음)이면 아무것도 하지 않고, 실패해도 던지지 않는다(검색 이동을 막지 않음). 미리보기(레이아웃 편집기)에서는 실행하지 않는다(`PREVIEW_SUPPRESSED_HANDLERS`). 편집기 미리보기에서는 핸들러만이 아니라 런타임 쓰기 전부(파사드·훅의 record·remove·clear·setAutoSave, 로그인·부팅 병합)를 하지 않고 false 를 돌려준다 — 미리보기 모드는 런타임 설치 뒤에 켜지므로 쓰기마다 호출 시점에 디스패처 미리보기 모드·`_global.__isPreview`·시스템 미리보기 경로(`…/preview/{token}`)로 판정한다. 읽기(list·getSnapshot)는 그대로다. 주소에 직접 넣은 검색어는 이 경로를 거치지 않으므로 기록되지 않는다. 레이아웃 편집기 동작 레시피 「최근 검색어에 기록」.
- 파사드 `G7Core.searchHistory`(동결) — `isEnabled(scope)` · `getSnapshot(scope)` · `list(scope, {force?})` · `record(scope, keyword)` · `remove(scope, item|id|keyword)` · `clear(scope?)` · `getAutoSave()` · `setAutoSave(on)` · `subscribe(listener)`(해제 함수 반환). 변경 이벤트 `searchHistory:changed`(`{scope, reason}` — 범위 전체면 scope null, reason `record|remove|clear|autoSave|auth|merge|load`).
- 훅 `G7Core.useSearchHistory(scope)` → `{items:[{id, keyword, searchedAt}], autoSave, enabled, loading, maxCount, record, remove, clear, setAutoSave, refresh}`. 같은 범위를 쓰는 검색창끼리 목록을 공유하고, 늦게 끝난 조회가 그 사이 바뀐 상태(기록·자동 저장 끄기)를 옛 값으로 덮지 않게 차례 번호로 거른다. 관리자 화면에서는 `enabled: false`.
- 「자동 저장 끄기」 — 기록을 멈추고 목록을 감춘다(저장된 검색어는 남김). 범위별이 아니라 사람 단위 하나(회원 `users.search_history_auto_save`, 비회원 브라우저 칸).

배경: 검색창에 최근 검색어가 없었다(새 기능, 코어 7.1.5). 화면(검색창 펼침 목록)은 템플릿이 이 훅으로 그린다.

회귀 잠금: `searchHistory/__tests__/SearchHistoryRuntime.test.ts`(12 — 비회원 정규화·중복·보관 개수, 미선언 범위, 자동 저장 끄기, 삭제, 로그인 병합·실패 보존·부팅 병합, 회원 기록·캐시, 인증 세대 경쟁, 로그아웃) · `searchHistory/__tests__/searchHistoryMemberStaleList.test.tsx`(2 — 실 훅 렌더: 회원 목록 GET 을 붙잡은 채 자동 저장 끄기·검색어 기록 뒤 옛 응답 해제) · `searchHistory/__tests__/searchHistoryPreviewGuard.test.tsx`(3 — 실 ActionDispatcher 미리보기 모드·기본 의존성: 비회원 파사드·훅·핸들러·자동 저장, 회원 기록·삭제·전체 삭제·자동 저장·로그인 병합, 미리보기 경로 부팅 병합 — 수정 전 3 red) · `searchHistory/__tests__/searchHistoryFacadeAndHandler.test.tsx`(3 — 실 ActionDispatcher 의 `recordSearchKeyword` 바인딩 해석·같은 범위 검색창 목록 공유, 런타임 없는 화면, 파사드 동결·구독 해제·자동 저장 끄기가 훅 목록을 감춤). 훅 차례 번호 가드 제거 변이에서 파사드 시험 2 red, 데이터 변경 세대 가드 제거 변이(와 가드 전 구현)에서 회원 경쟁 시험 2 red(자동 저장 끈 뒤 `autoSave` true, 기록한 검색어 빠짐), 인증 세대 가드 제거 변이에서 경쟁 시험 red. 매니페스트 `tests/scenarios/search-history.yaml`

## [engine-v1.86.0] - 2026-11-04

### Added

- 브라우저 탭 제목(`routing/DocumentTitle.ts`) — 사용자 템플릿에서 `document.title` 을 검색엔진(봇) `<title>` 과 같은 규칙으로 정한다. 후보 순서: 리소스 `meta_title` → 페이지 `seo_meta.title` → 확장 제목 틀(`_seo.{page_type}.title` — `meta.seo.extensions` 의 `seoVariables()`·설정 틀을 서버 `SeoRenderer::resolveSeoContext` 와 같게 계산, 하위호환 모듈 틀 포함) → 평가한 `meta.seo.og.title` → 라우트 `meta.title`. 사이트 이름만 되풀이하는 후보는 건너뛰고, 사이트 이름은 코어 접미사(`seo.meta_title_suffix`, 비면 ` - {site_name}`, `{site_name}` 치환)로만 붙인다. 제목이 이미 접미사나 「구분자(` - `·` | `·` · `) + 사이트 이름」으로 끝나면 다시 붙이지 않는다. 사이트 첫 화면(`/`)은 사이트 이름만. 계산은 화면이 가진 데이터(`meta.seo.data_sources` 의 소스만, 레이아웃 순서)와 부팅 값 `G7Config.seoTitle`(서버 `SeoTitleRuleExporter`)로만 한다 — 이동마다 서버에 묻지 않는다. 서버 규칙 원본 `app/Seo/SeoTitleRule.php` 와 판정 사례 파일 `tests/fixtures/seo/title-rule-cases.json` 을 함께 쓴다.
- 갱신 시점 — `handleRouteChange` 시작 즉시 라우트 제목(+접미사)을 쓰고 앞 화면 레이아웃과의 연결을 끊는다(`beginRoute`). 새 화면을 그린 뒤 그 레이아웃 객체에 연결하고(`bind`), `updateTemplateData` 끝에서 **연결한 레이아웃 객체일 때만** 다시 계산한다(`recompute` — 앞 화면의 늦은 데이터가 새 화면 제목을 덮지 않는다). 언어 전환은 재진입 경로로 다시 계산한다. 경로 없음(404)은 템플릿 `/404` 라우트 제목, 레이아웃 로드 실패는 「페이지 로딩 실패」(+접미사). 값이 바뀔 때만 쓴다.
- 대상 — 사용자 템플릿만(관리자 템플릿은 종전대로 셸 제목). 레이아웃 편집기 경로(`/admin/layout-editor/*`)와 편집기 미리보기(`__preview__`)에서는 쓰지 않는다. `toggle_setting`(봇에게 SEO 화면을 줄지)은 보지 않는다. `G7Config.seoTitle` 이 없는 옛 서버에서는 켜지 않는다.

배경: 사람 방문자의 탭 제목은 셸의 `config('app.name')`(사이트 이름) 그대로였고 봇만 SEO 제목을 받았다 — 엔진에 `document.title` 을 쓰는 코드가 처음부터 없었다. 함께 바꾼 서버 쪽(코어 7.1.5): 봇 `<title>` 도 같은 규칙(`SeoTitleRule`)으로 정해, 접미사를 비운 사이트에도 기본 접미사 ` - {사이트 이름}` 이 붙는다.

회귀 잠금: `routing/__tests__/DocumentTitle.parity.test.ts`(37 — 서버 `tests/Unit/Seo/SeoTitleRuleParityTest.php` 와 같은 사례 파일) · `__tests__/TemplateApp.documentTitle.test.ts`(8 — 실 TemplateApp 화면 처리 + 실 renderTemplate·updateTemplateData: 이동 시작 라우트 제목·데이터 도착·앞 화면 늦은 데이터·언어 전환·첫 화면·404·편집기·관리자) — 수정 전 엔진(HEAD 작업 사본)에서 8 중 6 red(제목이 셸 제목 그대로), 「연결 끊기」 제거 변이에서 늦은 데이터 시험 red(「늦은 앞 화면 상품 - …」), 편집기 억제 제거 변이에서 편집기 시험 red. 매니페스트 `tests/scenarios/browser-tab-title-rule.yaml`

## [engine-v1.85.0] - 2026-11-03

### Added

- 뒤로/앞으로 가기·새로고침 스크롤 위치 복원(`routing/ScrollMemory.ts`) — 브라우저 기본 복원(`history.scrollRestoration = 'auto'`)을 끄고 히스토리 항목(Navigation API `currentEntry.key`, 없으면 주소)마다 창·내부 스크롤 영역 위치를 기억했다가, 뒤로/앞으로 가기로 돌아온 화면을 다시 그린 뒤 문서가 그 위치를 담을 만큼 자라면 되돌린다. 높이가 바뀌거나 위치가 밀리면 다시 맞추고, **이 화면의 데이터를 다 받은 뒤** 600ms 동안 변화가 없거나 최대 대기(기본 5초)가 지나거나 사용자가 휠·터치·키·포인터로 만지면 끝낸다. 새 화면으로 가는 이동(navigate)은 종전대로 navigate `scroll`(기본 맨 위)을 따른다. 새로고침 복원은 sessionStorage `g7_scroll_positions`(sirsoft-gdpr 1.1.4 필수 저장 허용목록 등재).
- 설정 `scroll_restoration` — `mode`(`restore`·`top`·`none`·`#선택자`) · `on_reload` · `wait`(`height` 높이 대기 / `data` 데이터를 다 받은 뒤) · `timeout_ms` · `containers`(함께 기억할 내부 스크롤 영역) · `snapshot`(`enabled`·`ttl_seconds`·`revalidate`·`item_key`·`state`). 엔진 기본값 → template.json(`/api/templates/{id}/config.json`) → 베이스 레이아웃 meta → 화면 meta(서버가 깊게 병합) 순으로 적은 키만 덮어쓴다(`mergeScrollRestorationConfig`).
- navigate 액션 `returnScroll` — 이 이동으로 **떠나는 화면**에 뒤로 가기로 돌아올 때의 동작. 이탈 가드에서 머무르기를 고르면 붙지 않는다(`runWithReturnScroll` 동기 범위).
- 먼저 스크롤을 가져간 쪽을 따른다 — 뒤로/앞으로 가기·새로고침 표시부터 복원 시작 전까지 사용자 입력(휠·터치·키·포인터)이나 화면의 스크롤 액션(`scrollIntoView`, `navigate` 의 `scroll` — `notifyScreenScroll`)이 있으면 복원하지 않고, 복원 중 스크롤 액션은 복원을 멈춘다. `mode` 는 `restore`·`top`·`none`·`#`·`.`·`[` 로 시작하는 선택자만 받고, 그 밖의 값은 경고와 함께 버린다. 스냅샷 유효 시간은 처음 기억한 때부터 잰다(되살려 오가도 늘어나지 않음).
- 더보기 스냅샷(`template-engine/dataSourceSnapshot.ts`) — `appendDataSource`(`G7Core.dataSource.updateData` append·prepend)로 늘어난 데이터소스를 화면을 떠날 때 그 항목 키로 기억했다가(최근 10항목, 메모리), 돌아오면 유효 시간(기본 600초) 안이고 화면 언어·계정이 같고 진입 때 자동으로 받는 소스(`auto_fetch !== false`)일 때 그 데이터로 먼저 그린다. 다시 받은 첫 묶음은 `item_key`(기본 `id`)로 대조해 바뀐 항목을 갈아끼우고, 첫 묶음에서 스냅샷과 처음 겹치는 항목보다 앞의 새 항목은 앞에 붙인다. 다시 받기 실패·대체 값(`kept`)이면 스냅샷을 버린다. 심는 시점은 화면 초기화(init_global·init_local·init_actions) 뒤 첫 렌더 직전.
- `snapshot.state` — 스냅샷과 함께 기억했다가 되돌릴 진행 상태 경로(`_global.…`·`_local.…`). 더보기의 다음 쪽 번호처럼 목록 길이와 맞아야 하는 값을 화면 초기화 뒤 첫 렌더 직전에 되돌린다(공유 키를 다른 화면이 1로 되돌리면 다음 더보기가 받은 쪽을 다시 받아 행이 중복됐다).
- 레이아웃 편집기 — 페이지 설정 [스크롤] 탭(`ScrollRestorationForm` — 칸별 상속 출처 표시, 베이스 레이아웃에서 고치면 템플릿 기본값), 「다른 페이지로 이동」 액션 편집에 「돌아올 때 스크롤」·「스크롤 애니메이션」·「이탈 확인 묻지 않기」 칸(레시피 입력·저장 틀 양쪽). 편집 모드에서는 스크롤 기억·복원을 끈다.

### Changed

- 페이지 설정이 meta 를 저장할 때 영속 meta 에는 이 화면이 직접 적은 `scroll_restoration` 만 남긴다(베이스에서 물려받은 값이 화면 값으로 굳지 않게).

### Fixed

- 모바일에서 홈을 내린 뒤 상품을 눌렀다가 뒤로 가면 맨 위로 가던 문제 — 돌아온 화면이 데이터를 다시 받느라 popstate 직후 짧아 브라우저 기본 복원이 실패했다(개발 서버 390×844 실측: 홈 2,742px → 상품 → 뒤로 = 0, 홈 높이 약 1초에 걸쳐 3,416 → 5,574px; 측정마다 결과가 달랐다). 수정 후 로컬 실측: 2,742px → 상품 → 뒤로 = 2,742px(눌렀던 카드 화면 위 300px 그대로, 0.4초), 연속 왕복 3,198 → 3,198, 관리자 상품 목록 본문 영역 2,000px → 수정 → 뒤로 = 2,000px, 동의 전 새로고침 1,700 → 1,700. 발생: 엔진에 스크롤 복원이 처음부터 없었다(브라우저 기본 동작 의존).
- 「레이아웃 편집기에서 다른 페이지로 이동 동작을 열어 저장하면 `scrollBehavior`·`bypassLeaveGuard` 값이 사라지던」 문제 — 레시피 저장 틀에 없는 인자를 버렸다.
- 레이아웃 편집기 페이지 설정 [기본 정보]·[검색엔진] 탭 저장이 병합본 meta 를 통째로 영속해 베이스 레이아웃의 SEO 가 화면 값으로 굳던 문제(기존 결함) — 서버 `mergeSeo` 와 같은 규칙으로 이 화면이 적은 키·베이스와 달라진 키만 남긴다(`page-settings/seoOwnValue.ts`). 실 편집기 저장 실측: 화면 `data_sources` 에 베이스 `boards`·`vars` 가 더해지지 않음.

구현 중 실측으로 찾아 고친 결함(출시 전): 돌아온 직후 뼈대 화면이 이미 목표만큼 길면 그 위치에서 0.85초 만에 끝나고, 데이터가 와 위쪽이 바뀐 뒤 스크롤 앵커링이 위치를 4,501 로 옮겨 그 값이 다시 기억을 오염시켰다 → 데이터 준비 신호(`notifyScrollRestoreDataReady`) 전에는 끝내지 않는다. 사례 전수 대조(색인 389건, 위험 7)로 찾은 방어 — 스냅샷 init 뒤 주입(setState 사례 9) · 밀린 뒤로 가기에서 앞 화면 값이 스냅샷으로 오염되지 않게 심을 때 늘어남 표시(state-global 7·12) · `auto_fetch:false` 소스 제외(state-global 11) · 실패 시 스냅샷 폐기(state-global 8) · 대체 값·계정·언어 변경 시 폐기(cache 21) · 복원 시작 전 세대 검사. 편집 모드에서 끈 뒤 `history.scrollRestoration` 을 `auto` 로 되돌림. `returnScroll` 이 항목 기록에 남아, 같은 화면을 다음에 일반 링크로 떠났다 돌아와도 계속 맨 위로 가던 것 → 새 이동은 늘 덮어쓴다(뒤로/앞으로 가기로 떠날 때만 유지).

회귀 잠금: `routing/__tests__/Router.scrollRestoration.test.ts`(18) · `__tests__/TemplateApp.scrollRestoration.test.ts`(10 — 실 TemplateApp·Router: 늦게 자라는 홈·뼈대가 이미 긴 화면·더보기 스냅샷·`snapshot.state`·대체 값·계정 변경·`wait:"data"`·설정 층) · `template-engine/__tests__/dataSourceSnapshot.test.ts`(7) — 수정 전 엔진(HEAD 작업 사본)에서 Router·TemplateApp 18 중 13 red, 뼈대 경우 red(4,658 ≠ 2,500) · 편집기 `ScrollRestorationForm.test.tsx`(15)·셸·왕복·레시피 · E2E `tests/Playwright/specs/scroll-restoration.spec.ts`(3) · 이커머스 `infinite-list-scroll-restoration.test.ts`(소스에서 기계 도출한 더보기 화면 선언) · 매니페스트 `tests/scenarios/client-router-scroll-restoration.yaml`

## [engine-v1.84.1] - 2026-10-31

### Fixed

- 사이트에 `Content-Security-Policy: script-src 'self'`(unsafe-inline 없음)를 걸면 엔진 공통 오류 화면의 「새로고침」 버튼이 눌러도 반응하지 않던 문제(공개#158) — 버튼 템플릿의 `onclick`·`onmouseover`·`onmouseout` 인라인 속성은 그 정책에서 실행되지 않는다. 버튼에 `data-g7-error-reload` 표식만 두고 그리기 직후 `click`·`mouseenter`·`mouseleave` 리스너로 묶는다. 같은 모양인 레이아웃 로드 실패 화면(`LayoutLoader.renderErrorState`)도 함께 고쳤다. 발생: `ErrorDisplay` 버튼은 처음 생길 때부터(2025-12), `renderErrorState` 는 LayoutLoader 도입 때부터(2025-11) 인라인 속성이었다 (ErrorDisplay.ts `render`, LayoutLoader.ts `renderErrorState`)

회귀 잠금: `__tests__/ErrorDisplay.noInlineHandler.test.ts`(2 — 수정 전 2 red) · `__tests__/LayoutLoader.noInlineHandler.test.ts`(1 — 수정 전 red) · `__tests__/LayoutLoader.test.ts` 「새로고침 버튼을 포함한다」(인라인 onclick 단언 → 표식 단언)

## [engine-v1.84.0] - 2026-10-27

### Added

- 전역 상태 `_global.activeModules`·`_global.activePlugins` — 활성 모듈·플러그인 식별자 배열. 서버가 싣던 `G7Config.activeModules`·`activePlugins`(메타 객체 배열)에서 `identifier` 만 뽑는다. `_global.modules` 는 공개 설정이 있는 활성 모듈만 담아 「모듈이 켜져 있나」를 판정할 수 없었다. 레이아웃은 `{{_global.activeModules?.includes('id') ?? true}}` 한 모양으로 가린다 — 키가 없는 옛 서버에서는 `?? true` 로 「켜짐」. 원본 `G7Config` 배열은 그대로 둔다(편집기·핸들러 대기가 읽음). 전역 상태 계약(`G7Core.stateContracts`) 코어 예약 이름에 두 키 추가 (TemplateApp.ts `loadG7Config`·`loadActiveExtensionIdentifiers`)
- `Route` 타입에 선택 필드 `requires?: {modules?, plugins?}` — 서버가 routes 응답을 만들 때 적힌 확장이 모두 활성인 라우트만 싣는다. 클라이언트는 읽지 않는다(타입 정합) (routing/Router.ts)

### Fixed

- 오류 화면(404·403·500)이 레이아웃 데이터 소스의 `if` 를 평가하지 않고 모두 불러, 꺼진 모듈의 공통 데이터 소스(예: `_user_base` 의 장바구니 수)를 오류 화면에서만 호출하던 문제 — 일반 화면과 같은 `filterByCondition` 으로 거른다 (`ErrorPageHandler.renderError`, 잠금 `__tests__/ErrorPageHandler.test.ts` 「데이터 소스 if 조건」)
- (검색봇 화면 — 표현식 동형) 봇 화면 평가기가 옵셔널 체이닝 메서드 호출 `list?.includes('x')` 를 풀지 못해 null 이 되고, `?? true` 와 묶이면 목록에 없어도 참이던 문제 (app/Seo/ExpressionEvaluator.php `parseCallExpression`)
- 봇 화면 props 평가(`evaluateRaw`)에서 `a.includes(x) ?? true` 처럼 메서드 호출 뒤에 연산자가 오면 ` ?? true` 를 프로퍼티 이름으로 읽어 null 이 되던 문제 — 켜진 모듈에서도 거짓이 됐다 (app/Seo/ExpressionEvaluator.php `resolveToValue`)
- (검색봇 화면 — 표현식 동형) 봇 화면 평가기가 `+` 를 풀지 못해 `'/' + (route_path ?? 'shop')` 같은 경로 조립이 빈 값이 되던 문제 — 상점 경로를 바꾼 사이트의 봇 화면 「쇼핑」 링크가 `/shop/products` 로 남았다. JS `+` 와 같게 한쪽이 문자열이면 잇고 둘 다 수면 더한다. 함께: 값 자리(`evaluateRaw`)의 삼항·`??` 를 메서드 호출 판정보다 먼저 봐서 `c ? '' : '/'.concat(x)` 가 c 참일 때 x 를 돌려주던 문제, `??` 가 빈 문자열을 없는 값으로 보던 문제(루트 배치 `''` 가 `'/shop'` 으로 바뀜), `'/' + 'shop'` 을 리터럴 하나로 읽던 문제, 문자열 경로의 `??` 도 빈 문자열을 값으로 둔다(두 경로 같은 답), 값 자리에서 `||`·`&&`·비교·앞 `!`·경로끼리 산술(`n * m`)을 JS 우선순위로 푼다, `filter(Boolean)`, `Math.min/max` 인자 하나·수 아닌 인자. 평가기가 모르는 문법(즉시 실행 함수 등)이 `+` 피연산자면 잇지 않고 빈 값. 번들 `+` 식 827개 × 문맥 2 를 브라우저 엔진과 대조해 수정 전보다 나빠진 결과 0 (app/Seo/ExpressionEvaluator.php `splitTopLevelPlus`·`addOperands`·`evaluateOperatorsRaw`·`evaluateArithmeticRaw`·`resolveToValue`)
- seo-config `fields` 모드의 `attrs` 가 `{x}` 하나짜리 패턴만 치환해 `"{shopBase}/products"` 가 중괄호째 href 로 나가던 문제 — `item_attrs` 와 같이 섞인 패턴을 치환한다 (app/Seo/ComponentHtmlMapper.php `renderFieldWithAttrs`)
- 방문자 통계 트래커가 화면 크기를 알려 주지 않는 환경(앱 안 웹뷰·헤드리스 브라우저)에서 해상도를 `0x0` 으로 실어, 서버가 형식 오류로 그 방문을 버리던 문제 — 가로·세로 중 하나라도 0 이하이면 `res` 를 싣지 않는다(서버도 `0x0` 류는 비운 값으로 받는다) (analytics/Tracker.ts `screenResolution`, 잠금 `analytics/__tests__/Tracker.test.ts` 「화면 크기를 알 수 없으면(0x0)」)
- 끝·연속 슬래시 주소(`/admin/settings/`, `/board//free`)로 들어오면 라우터가 매칭에만 정규형을 쓰고 `routeChange.path`·로그인 복귀 주소(`redirect`)·확정 주소에는 원본 `/x/` 를 남겨, 화면 동일성 판정이 `/x` 와 다른 화면으로 보던 문제(공개#156) — `Router.navigateToCurrentPath()` 가 진입 즉시 주소창을 정규형으로 `replaceState` 하고(히스토리 항목 수 그대로, 쿼리·해시 보존) 이후 전부 정규형을 쓴다. `normalizePathname()` 은 중간 연속 슬래시도 줄인다(서버 `RequestPath::normalize()` 와 같은 규칙). 발생: engine-v1.54.1 `normalizePathname` 도입 때부터 매칭 전용이었다. 같은 규칙을 `routing/normalizePathname.ts` 로 빼서, 라우터보다 먼저 주소를 읽는 두 자리도 정규형으로 비교한다 — 첫 화면 페이지뷰 거르기(`initialPath`, 원본이면 `/x/` 첫 진입이 비콘 2건)와 언어 전환 인계(`pendingLocaleSwitch.path`, 원본이면 주소만 바꾼 끝 슬래시 주소에서 전환할 때 저장 전 입력이 사라짐). 잠금: `routing/__tests__/Router.test.ts`(주소 정규화 6건 + 연속 슬래시 매칭 1건 — 수정 전 7 red) · `__tests__/TemplateApp.analyticsGuard.test.ts`(끝 슬래시 첫 진입 1건 — 수정 전 red, 비콘 2) · `__tests__/TemplateApp.localeSwitch.test.ts`(끝 슬래시 주소 언어 전환 1건 — 수정 전 red)

- 레이아웃 편집기 [검색엔진] 탭의 봇 미리보기가 모듈 소유 화면(라우트 layout 이 `{모듈}.{레이아웃}`)을 미리 볼 때 모듈 식별자를 보내지 않아, 모듈 설정 기반 제목 틀·토글이 빠진 채 운영 봇 응답과 다른 결과를 보이던 문제(공개#154) — 편집 중인 라우트의 레이아웃 전체 이름을 요청 본문 `layout_name` 으로 보내고, 서버가 운영 봇 렌더와 같은 해석기로 모듈·플러그인 식별자를 채우고(명시 `module_id`·`plugin_id` 가 우선), 그 레이아웃을 쓰는 라우트의 `meta.title` 을 운영과 같은 제목 대체로 넘긴다(사이트 첫 화면 제외). 레이아웃 이름이 없는 편집(베이스·모달)은 키를 생략해 종전과 같다. 발생: engine-v1.50.0 미리보기 도입 때부터. 저장소 A/B·렌더 사이클·모달 스택 무접점(편집기 크롬 props 전달만) (layout-editor `PageSettingsModal`·`SeoForm` prop `routeLayoutName`·`SeoBotPreviewPanel` prop `layoutName`, 잠금 `layout-editor/__tests__/components/page-settings/SeoBotPreviewPanel.test.tsx` ⑧⑨·`SeoForm.test.tsx` 「봇 미리보기 레이아웃 이름 전달」 — 수정 전 2 red)

회귀 잠금: `__tests__/TemplateApp.activeExtensions.test.ts`(7 — 수정 전 4 red, 대조군 3) · `tests/Unit/Seo/SeoGlobalActiveExtensionsTest.php`(가드 식 3종 × 문맥 4종 브라우저 동형·props·fields `if`·데이터소스 `if`·`_global` 주입) · `tests/Feature/Template/RoutesRequiresFilterTest.php`(routes `requires`)

## [engine-v1.83.0] - 2026-10-23

### Added

- 공개 링크 API 3종 — 템플릿마다 사본으로 두던 링크 규칙을 코어가 제공한다(사본이 갈라져 엔진 수정을 템플릿마다 옮겨야 했고, sirsoft-admin_basic 사본은 같은 출처 `https://이 사이트//다른호스트` 를 내부 링크로 봤다). 템플릿은 코어와 같은 React 를 쓰므로 훅을 그대로 부른다 (navigationLinks.ts, G7CoreGlobals.ts)
  - `G7Core.navigation.useLocationSearch(enabled)` — 렌더할 때 현재 쿼리를 href 에 합치는 링크의 주소 검색부 구독 훅(`useSyncExternalStore`, 구독하지 않을 때 같은 함수 참조 유지)
  - `G7Core.navigation.resolveInternalHref(href)` — 같은 출처 내부 링크면 「경로?쿼리#해시」, 아니면 null. 엔진 navigate 의 같은 출처 판정(`navPolicy.toSameOriginNavPath`)과 하나다(`//host`·`/\host`·경로가 `//` 로 시작하는 같은 출처 주소·실행 스킴·다른 출처는 null)
  - `G7Core.navigation.mergeRelForTarget(rel, target)` — `target="_blank"` 면 `noopener`·`noreferrer` 중 빠진 것만 덧붙이고 넘겨받은 토큰은 남긴다(세 갈래였던 템플릿 규칙을 sirsoft-basic 규칙으로 통일)
- `refetchDataSource`(핸들러·`G7Core.dataSource.refetch`) 옵션 `isolatedStateOverride` — 격리 상태 안에서 부른 다시 받기가 그 상태를 요청 식 `{{_isolated.*}}` 에 싣는다. 디스패처가 넘기던 값을 받는 쪽이 버리고 있었다 (TemplateApp.ts `refetchDataSource`, DataSourceManager.ts `fetchDataSourcesWithResults`)

### Fixed

- `G7Core.dataSource.set`·`updateItem`·`updateData`(append) 뒤에 `{{x.data.total}}`·`{{x.data.0.name}}`·`{{x.data.length}}` 같은 단순 경로 props 가 최대 30초 앞 값으로 그려지던 문제. 정적 경로 영구 캐시를 그 데이터소스 키만 비운다(전체 비우기 아님) (TemplateApp.ts `setDataSource`·`updateDataSourceItem`)
- progressive 받기 실패·같은 화면 쿼리 갱신(`updateQueryParams`) 실패에서 앞 쪽 값·오류 기록이 낡던 문제 — 실패 분기도 성공 분기처럼 그 소스·`_dataSourceErrors` 캐시를 비우고, 쿼리 갱신 실패는 다시 받기 실패(engine-v1.81.2)와 같이 null·오류 기록·데이터소스 errorHandling 을 처리한다. 뒤이은 성공은 오류 기록을 지운다 (TemplateApp.ts)
- 언어팩 설치 직후 `{{$locales}}` 가 30초 동안 옛 목록이던 문제 — `reloadExtensionState` 가 `$locales`·`$templateLocales` 캐시를 비운다 (TemplateApp.ts `reloadExtensionState`)
- 오류 화면(`showErrorPage`)이 생성 때 받은 `_global` 참조(옛 값)로 그려지고 `route`·`query` 가 없으며, 같은 화면에서 403 → 500 을 연이어 그리면 앞 오류 코드가 남던 문제. 오류 화면 처리기가 상태를 보관하지 않고 그릴 때마다 현재 `_global`·route·query·전역 헤더를 받고, 그리기 직전 바인딩 캐시를 비우며, 받은 객체 대신 복사본에 쓴다 (ErrorPageHandler.ts, TemplateApp.ts)
- `sequence`·`parallel`·`conditions(then)`·`switch(cases)` 안이나 `onError` 갈래의 `showErrorPage` 가 오류 코드를 받지 못해 500 으로 그려지던 문제 — 오류 코드 주입이 중첩 핸들러 트리를 돈다 (types/ErrorHandling.ts `injectErrorCode`, error/ErrorHandlingResolver.ts)
- 모달의 `$parent._global`·`$parent._computed` 가 모달을 연 시점 값으로 굳던 문제 — 모달 문맥 스택이 부모의 지금 값을 돌려준다 (ActionDispatcher.ts 모달 열기)
- `remount` 를 두 번째부터 다시 마운트하지 않던 문제 — `G7Core.state.get()` 은 `_global` 자체인데 `._global._remountKeys` 를 읽어 카운터가 늘 1 이었다 (ActionDispatcher.ts)
- `loadScript` 의 `onLoad`·`callExternal` 의 `params.callbackAction`·`navigate` 의 `params.fallback`(객체·확장 핸들러 이름) 안 확장 핸들러가 init 대기 목록에서 빠져 첫 진입에 `Unknown handler` 가 날 수 있던 문제 (TemplateApp.ts `collectNamespacedHandlers`)
- 객체로 쓴 `params.callbackAction` 안의 `{{$event…}}` 가 디스패치 때 미리 풀려 undefined 가 되던 문제(잠재) — 콜백 액션은 원문으로 넘겨 콜백 시점에 푼다 (ActionDispatcher.ts `resolveParams`)
- 디바운스 폼에서 칸을 친 직후 `G7Core.dispatch(navigate)`(관리자 사이드바·링크)로 다른 화면에 가면 새 화면 칸에 이전 화면 입력이 남던 문제(engine-v1.82.1 회귀 — 7.1.2 가 이동 전에 대기 디바운스를 반영하면서, 버려지던 대기 값이 「쓴 값」이 돼 engine-v1.81.2 다시 마운트 판정에서 빠졌다). 이동 전 반영으로 쓴 값도 새 화면에서 버린 값으로 다루고, 같은 경로의 쿼리만 바꾸는 이동은 반영하지 않는다(반영하면 다시 받은 데이터가 치던 입력을 덮었다 — 이탈 가드는 같은 경로를 묻지 않는다) (ActionDispatcher.ts `handleNavigate`·`isFlushingForNavigation`, DynamicRenderer.tsx 자동바인딩). 잠금: sirsoft-admin_basic `productFormRouteSwitchInputResidue.test.tsx` — 수정 전(7.1.2 HEAD 와 같은) 2 red → 19 green
- `G7Core.style.mergeClasses` 가 지우면 안 되는 기본 클래스를 지우던 문제 — padding/margin 축(`px-2` 가 `p-4` 를 지움)·flex 방향/줄바꿈/크기·inset 변·border 변·overflow 축·`space-x-reverse`·`break-after`·`order` 정규식 오타, 같은 유형의 `gap-x/y`·`rounded-t/…`·`scale-x/y`·`translate-x/y`·`skew-x/y`·`overscroll-x/y`. 상위 유틸리티는 하위 축을 지우되 그 반대는 아니다(tailwind-merge 규칙). 번들 레이아웃 807개·mergeClasses 사용 조합 2,542개 정적 비교 결과 차이 0건 (helpers/StyleHelpers.ts)

회귀 잠금(수정 전 엔진 = 7.1.2 HEAD 워크트리에서 fail-first, 7파일 43건 중 40 red · 3건은 대조군): `template-engine/__tests__/TemplateApp.bindingCacheInvalidation.test.tsx`(8 — 8 red) · `error/__tests__/ErrorHandlingResolver.nestedErrorCode.test.ts`(4 — 4 red) · `template-engine/__tests__/ActionDispatcher.stateReferences.test.ts`(5 — 3 red, 대조군 2) · `__tests__/TemplateApp.handlerTreeIsolatedRefetch.test.ts`(2 — 2 red) · `template-engine/__tests__/StyleHelpers.mergeClasses.test.ts`(10 — 9 red, 대조군 1) · `template-engine/__tests__/navigationLinks.coreLinkApi.test.tsx`(4 — 4 red) · 시험 도구 `template-engine/__tests__/utils/layoutTestUtils.appParity.test.tsx`(10 — 10 red, 레이아웃 시험 도구가 실제 앱과 같은 렌더 컨텍스트를 만든다)

## [engine-v1.82.1] - 2026-10-21

### Added

- 공개 API `G7Core.navigation.subscribeLocationSearch(cb)` — 주소 검색부가 바뀔 수 있는 순간(뒤로/앞으로·엔진의 주소 교체 알림 `g7:location-replaced`)을 구독하고 해제 함수를 돌려준다. 렌더 때 주소를 읽어 href 를 만드는 `:mergeQuery` 링크 컴포넌트가 쓴다 (navigationLinks.ts, G7CoreGlobals.ts)

### Fixed

- 같은 화면에서 쿼리만 바꾸면(`navigate replace`·`replaceUrl`·같은 레이아웃 이동) `:mergeQuery` 링크가 props 가 같아 다시 그려지지 않아, 가운데 클릭·Ctrl+클릭·새 탭이 옛 쿼리 주소로 열리던 문제(7.1.1 링크 전환 회귀 — 보통 클릭은 누를 때 다시 합쳐 정상). 엔진이 주소를 바꾼 직후 `g7:location-replaced` 를 알린다 — 템플릿 링크 컴포넌트가 구독해 다시 그린다 (TemplateApp.ts `updateQueryParams`, ActionDispatcher.ts `handleReplaceUrl`, routing/Router.ts `executeNavigation`)

- 화면을 SPA 로 옮긴 뒤 30초 동안 `{{route.*}}`·`{{query.*}}` 단순 경로가 직전 화면 값으로 그려지던 문제. 글 보기(`/board/notice/226`) → 메뉴로 다른 게시판 목록(`/board/opinion`)에 가면 「글쓰기」 링크 `/board/{{route.slug}}/write` 가 `/board/notice/write` 로 남아, 누르면 글쓰기 화면이 앞 게시판의 `form-data`·`form-meta` 를 받아 권한 없는 회원은 403 이었다. 정적 경로 영구 캐시(키 = 경로 글자, 30초)가 `route`·`query` 루트도 담았고 화면 전환은 이 루트를 무효화하지 않았다. `route`·`query` 를 `_global`·`_local` 과 같이 렌더 사이클 캐시만 쓰게 한다(루트 이름이 정확히 같을 때만 — `routes` 같은 데이터소스는 종전대로 영구 캐시). `resolveBindings`·`evaluatePipeExpression`·`resolve` 세 경로 공통. 같은 원인으로 같은 레이아웃의 다른 대상에 가면 반복 밖 props 의 데이터소스 단순 경로(관리자 클레임 상세 A → B 의 「주문 보기」 `/admin/ecommerce/orders/{{claim.data.claim.order_number}}` 등)도 30초 동안 앞 대상 값이었다 — 화면 전환이 새 화면 route·query 를 확정한 직후(첫 렌더 전) 바인딩 값 캐시를 비우고 렌더 사이클 캐시도 비운다(앞 화면 커밋 뒤 자식만 다시 그려지며 채운 값이 남지 않게) (TemplateApp.ts `handleRouteChange`). 발생: 정적 경로 캐시는 그 이전부터 있었고, 7.1.1 주기에 이동 단추를 렌더 시점 `href` 로 바꾸며 드러났다(액션 파라미터는 누를 때 해소돼 캐시를 타지 않았다). - 같은 화면 안에서 컴포넌트마다 값이 다른 루트(`_computed`·`$computed`·`extensionPointProps`)를 문자열 보간·배열·중첩 객체 props 로 읽으면 바인딩 캐시를 공유해, 통계 화면 기간을 바꿔도 탭 `href="...?tab=x{{_computed.tabQuery}}"` 가 30초 동안 옛 기간이었고 형제 확장 지점은 먼저 그린 인스턴스 값을 받던 문제. 이 루트를 읽는 식은 식 안 어디에 있든 영구·렌더 사이클 캐시를 모두 쓰지 않는다(종전엔 단일 바인딩 prop 만 렌더러가 건너뛰었다). slot 파이프식도 주석대로 캐시 없이 평가한다 (DataBindingEngine.ts `isUncacheablePath`, DynamicRenderer.tsx)
- 같은 화면 쿼리 갱신(`navigate replace`)에서 다시 받을 소스가 없거나 다시 받기가 모두 실패하면 화면의 `query`·query 에서 나온 `_computed` 가 옛 쿼리로 남던 문제 — 주소만 바뀌고 `{{query.*}}` 는 그대로였다. 바뀐 값이 없어도 새 `query` 를 그린다(겹친 뒤 호출에 밀린 앞 호출은 종전대로 그리지 않음). 이때 렌더 사이클도 새로 시작한다(`route`·`query` 가 렌더 사이클 캐시만 쓰게 되어 앞 커밋 뒤 채워진 옛 값이 남지 않게) (TemplateApp.ts `updateQueryParams`·`applyQueryContextToScreen`)
- 이탈 가드(`leave_guard`) 화면에서 폼 변경 없이 검색창·목록 스크롤 디바운스 대기만 있을 때 관리자 사이드바·링크(`G7Core.dispatch(navigate)`)로 이동하면 확인 창이 떠 이동이 막히던 문제(engine-v1.82.0 회귀). 이벤트 액션 경로처럼 navigate 가 판정 전에 대기 디바운스를 반영한다. 같은 화면 쿼리 갱신(replace)은 종전대로 (ActionDispatcher.ts `handleNavigate`)

회귀 잠금: `template-engine/__tests__/DataBindingEngine.routeQueryCache.test.ts`(5 — 수정 전 5 red) · `template-engine/__tests__/DynamicRenderer.contextBoundCache.test.tsx`(3 — 수정 전 3 red) · `__tests__/TemplateApp.updateQueryParams.queryContext.test.ts`(3 — 수정 전 2 red, 1 대조군) · `template-engine/__tests__/ActionDispatcher.leaveGuardDispatchFlush.test.tsx`(4 — 수정 전 디스패치 갈래 확인 창 1회·이동 0) · `template-engine/__tests__/TemplateApp.routeBindingCache.test.tsx`(3 — 실물 TemplateApp 화면 전환, 화면 전환 캐시 비움 전 데이터소스 갈래 1 red) · `tests/Playwright/specs/route-binding-after-navigation.spec.ts`(배포 번들, 수정 전 번들로 red) (DataBindingEngine.ts, TemplateApp.ts)

## [engine-v1.82.0] - 2026-10-20

### Added

- 저장하지 않은 변경이 있는 화면을 떠날 때 확인하는 레이아웃 이탈 가드. 레이아웃 `meta.leave_guard`(마크업 `<meta leave_guard="{{식}}" leave_message="$t:키"/>`)의 식을 떠나는 순간 한 번 읽기 전용으로 평가해(문맥 `_local`=`G7Core.state.getLocal()`·`_global`·`route`·`query`·데이터 소스, 상태 쓰기 0·렌더 캐시 미사용) 참이면 묻는다 — `Router.navigate` 는 주소를 바꾸기 전 `window.confirm`(머무르면 pushState·routeChange 0, 대기열에 넣기 전에도 판정), 뒤로/앞으로는 popstate 뒤 확인하고 머무르면 떠나던 화면 주소를 동기로 다시 쌓으며(`history.go` 되돌림은 그 사이 대기 디바운스 입력이 「다른 경로」로 버려져 쓰지 않는다), 새로고침·탭 닫기·같은 탭 전체 이동은 `beforeunload`. 같은 경로(쿼리·해시만 다름)는 묻지 않고, 한 번 떠나기로 한 이동은 다음 화면 커밋까지 다시 묻지 않는다(리다이렉트 라우트·로그인 리다이렉트). 문구가 없으면 코어 키 `core.navigation.leave_confirm`. 식이 거짓이어도 디스패처 디바운스 대기열(자동바인딩 디바운스 대기 쓰기 포함)에 대기분이 있으면 「변경 있음」 으로 본다 — 마지막 입력 뒤 디바운스 시간 안의 브라우저 뒤로·새로고침·닫기. 대기분은 실행·정리하지 않고 존재만 읽는다(새 `ActionDispatcher.hasPendingDebounce()`). 명시적 「취소」(`confirm` 이 `false`)만 머무른다 — 대화상자 미구현 환경(jsdom 등 `undefined`)에서 이동이 막히지 않는다. 선언이 없거나 식이 아니거나 평가에 실패하면 묻지 않는다(종전 동작) (새 routing/LeaveGuard.ts, routing/Router.ts)
- 액션 `bypassLeaveGuard` — `navigate`·`navigateBack`·`openWindow`(`_self`)·`redirect` 공통. 저장 성공 뒤 이동·취소 등에서 확인을 건너뛴다. navigate 는 동기 범위로 감싸 옵션을 버리는 문맥 래퍼(`setDefaultContext` 의 navigate)를 거쳐도 닿고, 비동기 이동(뒤로 가기·전체 이동)은 다음 popstate/beforeunload 1회를 1초 무장한다(소비·만료 시 소멸). `navigateBack` 이 params 를 받는다 (ActionDispatcher.ts `handleNavigate`·`handleNavigateBack`·`handleOpenWindow`·`handleRedirect`)
- 공개 API `G7Core.navigation.isLeaveGuarded()` — 지금 떠나면 확인 창이 뜨는지. `Router.navigate(path, { bypassLeaveGuard })` 옵션과 반환값(이동 시작 `true`, 머무름 `false` — 종전 void) (G7CoreGlobals.ts, template-engine.ts 엔진 상태 getter 에 `currentLayoutJson`·`currentDataContext`)
- 데이터 소스 오류 처리기 문맥 `{{error.refetch}}` — 이 화면에서 이미 값을 받은 소스를 다시 받다가(`refetchDataSource`·`G7Core.dataSource.refetch`·같은 화면 쿼리 갱신 `navigate replace`) 실패했으면 `true`, 화면에 들어와 처음 받기(blocking·progressive·background)나 아직 값이 없는 소스의 첫 다시 받기(auto_fetch:false 소스) 실패면 거짓. 레이아웃이 「처음 받기 실패는 본문 오류 화면, 다시 받기 실패는 토스트 + 받아 둔 값 유지」를 고를 수 있다(`conditions` 의 `if`). 액션(apiCall 등) 오류에는 없다 (ErrorHandling.ts, DataSourceManager.ts `fetchDataSourcesWithResults` 옵션 `refetch`, TemplateApp.ts)
- `DataSourceResult.kept`(`'last'`·`'fallback'`) — 받기에 실패해 같은 요청의 마지막 값·fallback 을 대신 돌려준 결과 표시. (DataSourceManager.ts)
- 전환 상태 `refreshingSources`(`G7Core.useTransitionState()` 반환값, 선택 필드) — 값을 그대로 둔 채 다시 받는 중인 데이터 소스 id. `blur_until_loaded` 의 `data_sources` 판정이 이것도 「받는 중」으로 본다 (TransitionManager.ts, TransitionContext.tsx, DynamicRenderer.tsx)

### Changed

- navigate 액션이 이탈 가드에서 머무르면 이동 뒤 스크롤(`scroll`)을 적용하지 않는다 (ActionDispatcher.ts)
- 세션 만료로 로그인 화면에 옮기는 이동(`markDocumentLeaving`)은 이탈 확인을 묻지 않는다 — 토큰을 지운 뒤라 머물러도 쓸 수 없는 화면이 남는다 (networkResilience.ts)
- 진행 중인 이동 뒤에 새 이동이 대기열에 들어오면(`Router.navigate`) 진행 중인 화면 처리를 낡은 것으로 만든다 — Router 가 `navigationSuperseded` 를 알리고 TemplateApp 이 경로 세대를 올려(`G7Core.navigation.getRouteGeneration()` 도 이때 증가) 응답 대기에서 곧바로 물러난다. 종전에는 앞 이동을 응답·렌더·progressive 받기까지 끝낸 뒤에야 새 이동을 시작했다 (Router.ts, TemplateApp.ts)
- 화면 전환 상태(`isTransitioning`, `blur_until_loaded` 흐림)를 이동이 시작된 순간부터 켠다 — 종전에는 레이아웃·blocking 응답을 받은 뒤(렌더 직전)에야 켰다. 첫 진입은 종전과 같다 (TemplateApp.ts)
- 전환 덮개(`transition_overlay`)를 새 화면이 커밋되면 걷는다. 레이아웃이 `wait_for` 로 선언한 progressive 소스만 기다린다 — 종전에는 progressive·background 소스를 모두 받을 때까지 그려진 화면 위에 남았다 (TemplateApp.ts)
- 새 화면의 폼을 blocking 응답의 initLocal 로 통째로 채우는 이동(같은 레이아웃의 글 수정 → 새 글 등)은, 받는 동안 덮개 대상(`transition_overlay.target` → `fallback_target`) 안의 앞 화면 내용에 `inert` 를 건다(입력·포커스 잠금, 렌더 뒤 해제). blocking initLocal 이 없는 이동은 종전대로 받는 동안 친 글자·포커스를 지킨다 (TemplateApp.ts)

### Fixed

- init 을 기다리는 화면(B)에서 앞 화면(A)으로 돌아오면, B 가 blocking 으로 받은 같은 id 의 값이 A 의 첫 렌더에 「받은 값」 으로 그려지고 A 자신의 응답이 올 때까지 남던 문제(A 는 blocking 없음·init 있음). init 뒤 취소된 전환은 그린 화면 기록을 바꾸지 않아 A 가 「같은 화면」 으로 판정돼 받아 둔 데이터를 이어 썼다. 받아 둔 데이터를 새로 시작한 화면을 기록하고 그 화면이 아니면 새로 시작한다. 발생: 같은 판의 init 뒤 취소 × engine-v1.81.2 이월 차단. 회귀 잠금: `TemplateApp.routeSupersedeAndRefresh.test.tsx` 「init 을 기다리는 화면에서 앞 화면으로 돌아오면…」(수정 전 red) (TemplateApp.ts)
- 화면 이동마다 루트급 커밋이 늘던 문제 — 이동 시작부터 전환 상태를 켜면서 전환 문맥을 읽는 모든 렌더러(흐림 판정 없는 것 포함)가 떠나는 화면을 한 번 더 그렸고, 새 화면 표시 뒤 받는 중 표시가 켜지고 꺼질 때마다 화면 전체를 다시 그렸다(관리자 목록 이동 1회 표시까지 19 → 34). 흐림 판정이 있을 수 있는 렌더러(`blur_until_loaded`·`responsive`)만 전환 문맥을 읽고 나머지는 공급하지 않는 문맥을 읽는다(`useIdleTransitionState`). 공개 `G7Core.useTransitionState` 는 그대로. 실측: 표시까지 커밋 19/14/15/14 = 수정 전 엔진. 회귀 잠금: `DynamicRenderer.transitionSubscription.test.tsx`(수정 전 동작으로 red) (TransitionContext.tsx, DynamicRenderer.tsx)
- `beforeunload` 를 다른 리스너(이탈 가드·레이아웃 편집기·코드 편집기)가 취소하고 사용자가 머무르면 문서 이탈 표지가 켜진 채 남아, 이후 요청 재시도·초기화 실패 화면·오류 토스트가 모두 꺼지던 문제. 취소된 beforeunload 는 1초 뒤 표지를 되돌린다(떠나면 pagehide 가 다시 켠다). 발생: engine-v1.53.0 의 Safari 보강 리스너부터 — 편집기 화면에서만 닿던 갈래가 이번 가드로 일반 폼 화면까지 넓어져 함께 고친다 (networkResilience.ts)
- 화면을 옮긴 뒤에 도착한 앞 화면 fetch 의 성공 처리(`onSuccess` — 예: `setState local form=응답`)와 오류 처리기(토스트·상태 쓰기)가 새 화면에서 실행돼, 늦게 온 글 수정 응답이 새 글 화면 폼을 앞 글 id·본문으로 덮던 문제. fetch 를 시작한 경로 세대가 지났으면 실행하지 않는다(engine-v1.80.1 은 `showErrorPage` 만 걸렀다). 레이아웃 스크립트·init 을 기다리는 동안 새 이동이 들어온 화면 처리는 상태를 심거나 렌더하지 않는다 (DataSourceManager.ts, TemplateApp.ts)
- 다시 받기(`refetchDataSource`)가 실패해 같은 요청의 마지막 값으로 버틴 결과가 initLocal·initGlobal 을 다시 심어, 사용자가 바꾼 선택·입력이 예전 값으로 돌아가던 문제(`refetchOnMount` 소스 — 장바구니 선택 해제 뒤 500 등). 마지막 값으로 버틴 결과는 다시 심지 않고, 남은 오류 기록도 지우지 않는다. 같은 화면 쿼리 갱신(탭 전환)의 재조회는 편집 중이어도 서버 값으로 되돌리는 종전 계약 그대로다 (TemplateApp.ts `refetchDataSource`)
- 같은 목록의 쪽 넘김·검색처럼 앞 값을 둔 채 다시 받는 동안 `blur_until_loaded`(`data_sources` 지정)가 서지 않아 받는 중 표시가 없던 문제 (DynamicRenderer.tsx, TemplateApp.ts)

회귀 잠금: `routing/__tests__/Router.leaveGuard.test.ts`(23 — 수정 전 Router 로 11 red) · `template-engine/__tests__/LeaveGuard.autoBindingDebounce.test.tsx`(4 — 실물 TemplateApp·자동바인딩 디바운스 대기 중 beforeunload 취소·상태 전후 동일, 대기 판정 제거본으로 1 red) · `template-engine/__tests__/ActionDispatcher.leaveGuard.test.tsx`(19 — 대기 중 popstate·beforeunload 질문과 대기 없음·가드 거짓 무질문 포함(대기 판정 제거본으로 2 red), 실제 writer 로 만든 `_local`, 판정 전후 저장소 A·B·pending·forced·override·lastSnapshot 동일, 우회 4 핸들러·미등록 경로 대체 이동 — 우회·표지 수정 제거본으로 6 red).

회귀 잠금: `template-engine/__tests__/TemplateApp.routeSupersedeAndRefresh.test.tsx`(13 — 실물 Router·TemplateApp·DataSourceManager. 렌더 주기 예산 2건(화면 이동 1회의 `startRenderCycle` ≤ 수정 전 엔진, 응답 시차 하네스 9 — 받는 중 표시를 다른 화면 이월 소스에 걸고 해제를 따로 내면 15). 수정 전 엔진으로 결함 7 red · 가드 2 green, 갈래별 되돌림 onSuccess 세대 2 red·입력 잠금 1 red·마지막 값 재시딩 1 red·경로 없음 정리 1 red) · `TemplateApp.reentryErrorPage.test.ts`(밀린 이동의 세대 증가 반영).

## [engine-v1.81.2] - 2026-10-20

### Changed

- `G7Core.state.setLocal(값, { merge: 'replace' })`(scope parent/root 포함)가 렌더러 상태(저장소 A)까지 통째로 바꾼다 — 종전에는 저장소 B·forced·override 만 교체되고 저장소 A 는 다시 깊게 병합돼 두 저장소의 의미가 달랐다. 번들 호출 0, 외부 확장에서 replace 뒤 남던 옛 키에 기대던 코드는 동작이 바뀐다 (G7CoreGlobals.ts, DynamicRenderer.tsx)

### Fixed

- 칸을 비우거나 줄인 값(`{}`·shallow 쓰기)이 화면에 앞 값으로 남고, 그 상태에서 다른 동작을 하면 저장소 B·`getLocal()` 까지 앞 값이 되살아나던 문제(상품 상세 2단 옵션 — 줄이 담긴 뒤 색상 칸만 앞 선택). 원인: 루트 렌더 병합의 B 사본(`dataContext._local`)은 `render:false` 쓰기 뒤 B 보다 늦어, 깊은 병합이 비운 키를 지우지 못함 + setLocal shallow·replace 의 저장소 A 함수형 갱신 결과가 다시 깊게 병합됨. 렌더 병합이 A·정본 B 모두에 없는 사본 전용 키를 빼고(`dropLaggingRenderBaseKeys` — 정본 B 의 키는 보존), 병합 방식 표지(`__g7MergeMode`)가 붙은 함수형 갱신은 다시 병합하지 않으며, setLocal shallow 의 forced·override 키도 최상위 펼침으로 맞춘다. 발생: engine-v1.50.0·v1.63.5 부터(7.1.0 포함). 회귀 잠금: `DynamicRenderer.renderBaseLagClear.test.tsx` · `dual-store-mirror-contract.test.tsx` 「커스텀 핸들러 shallow 비우기」 쌍 (DynamicRenderer.tsx, G7CoreGlobals.ts)
- 디바운스 폼(`data-key` + `data-debounce`)에서 입력 직후(디바운스 시간 안) 누른 「저장」 등이 마지막 입력 없이 실행되고, 서버가 옛 값을 저장해 칸까지 옛 값으로 돌아가던 문제. 자동바인딩 디바운스를 디스패처 flush 레지스트리(`debouncedCall`)로 예약하고, flush 뒤 액션의 `_local` 에 렌더러와 같은 병합으로 방금 쓴 칸을 얹는다(`withFlushedLocal`). 대기 쓰기가 끝나며 부르는 그 칸의 change 동작은 flush 를 끈 채 실행하고(`runWithoutDebounceFlush` — 다른 칸의 디바운스 유지), flush 루프는 재진입으로 이미 실행된 항목을 건너뛴다. `deepMergeState` 는 `helpers/StateMerge.ts` 로 옮겼다(DynamicRenderer 에서 같은 이름으로 다시 내보냄). 발생: 자동바인딩 디바운스 도입 이래(7.1.0 포함). 회귀 잠금: `DynamicRenderer.autoBindingDebounceFlush.test.tsx` · 이커머스 `adminDebounceFormQuickSave.test.tsx` (DynamicRenderer.tsx, ActionDispatcher.ts, helpers/StateMerge.ts)
- 화면을 옮길 때 새 화면이 데이터를 받기 전부터 앞 화면의 같은 이름(id) 데이터소스 값을 「받은 값」으로 그리던 문제 — 상품 목록 → 배송정책 목록에서 받기 전 「등록된 배송정책이 없습니다」(목록 모양이 달라 0행), 상품 수정 → 배송정책 목록에서 사용 중 정책만 먼저 보임, 템플릿 관리 → 상품정보제공고시에서 코어 템플릿 행이 고시 행으로 보임, 플러그인 A 설정 → B 설정에서 A 의 설정 값 등. 두 통로가 있었다. ① 새 화면의 progressive·background 초기값이 레이아웃·경로를 보지 않고 앞 컨텍스트의 같은 id 값을 이어 썼다. ② blocking 소스가 없는 화면은 받아 둔 데이터(`currentFetchedData`)를 새로 시작하지 않아 앞 화면들의 값이 쌓였고, init_actions 가 있는 화면은 렌더 직전 그 값을 모두 컨텍스트에 덮어썼다(상품 목록 → 쿠폰 목록 → 배송정책 목록처럼 앞앞 화면 값까지). 이제 앞 화면 값은 같은 화면(경로·레이아웃 이름이 같고 쿼리만 다름 — 검색·쪽 넘김·정렬·탭의 받는 동안 흐림 표시는 그대로)이거나, 같은 요청(같은 정의이고 그 정의가 읽는 경로 파라미터·쿼리가 같으며 `_local` 을 읽지 않음 — 베이스 레이아웃의 메뉴·현재 사용자·장바구니 수)일 때만 이어 쓴다. 같은 레이아웃의 다른 경로(상품 1 → 2 수정·게시판 A → B)는 경로를 읽는 소스만 받기 전 상태로 시작한다. 다른 화면이면 blocking 이 없어도 받아 둔 데이터를 새로 시작한다. 발생: ① 7.0.0-beta.1 부터 전 출시본 ② 같은 시기. 회귀 잠금: `TemplateApp.routeDataCarryOver.test.tsx`(실 TemplateApp·렌더러 이월 6건 — 다른 레이아웃·뒤로·앞앞 화면·플러그인 A → B·같은 레이아웃 다른 경로 red, 같은 화면 쿼리 변경 보존 green)·`helpers/__tests__/dataContextCarryOver.test.ts` (TemplateApp.ts `handleRouteChange`·`updateQueryParams`, 새 helpers/dataContextCarryOver.ts)
- 다시 받기(`refetchDataSource`)가 실패하면 값을 그대로 두고 `_dataSourceErrors` 도 쓰지 않던 문제 — 다시 받기로만 받는 창(쿠폰 발급 내역 등)이 처음 열 때 실패하면 받는 중에 머물고, 다른 대상을 열었는데 실패하면 앞 대상의 값이 남았다. 이제 처음 받기 실패와 같이 값을 `null`(받기 끝·실패)로 두고 `_dataSourceErrors` 에 기록하며, 다시 성공하면 그 기록을 지운다. 오류 기록은 화면마다 하나(처음 받기·다시 받기 공유)라 서로 덮지 않고, 렌더 전 init_actions 안 다시 받기의 실패도 첫 렌더에 닿는다(`G7Core.dataSource.get` 도 `null`). 같은 요청 실패의 마지막 값 유지·`fallback` 첫 그림·권한 오류(401·403) 지움 규칙은 그대로다. 함께, 마지막 값 보관 키가 주소를 식 원문(`/coupons/{{_global.issueHistoryCoupon?.id}}/issues`)으로 넣어 대상만 다른 주소를 같은 요청으로 보던 문제를 고쳤다 — 쿠폰 A 의 내역을 받은 뒤 쿠폰 B 가 서버 오류면 A 의 내역을 B 의 「마지막 값」(성공)으로 돌려주었다. 키의 주소는 이제 식을 푼 경로(`?` 앞)다. 파라미터·쿼리는 종전 그대로라, 같은 주소에서 선택·쪽·폴링 시각만 바뀐 요청(장바구니 선택 변경 등)의 일시 실패는 종전처럼 마지막 값을 지킨다. 발생: 다시 받기 실패 갈래는 도입 이래, 보관 키는 engine-v1.72.0 부터. 회귀 잠금: `TemplateApp.routeDataCarryOver.test.tsx` 「다시 받기」 묶음 9건(다른 대상 500·처음 열기 실패·실패 뒤 성공·fallback·403·처음 받기와 다시 받기 기록 공존·SPA init 안 다시 받기 실패 red, 같은 대상 500·같은 주소 파라미터만 바뀐 500 유지 green) (TemplateApp.ts `refetchDataSource`·`handleRouteChange`, DataSourceManager.ts `lastDataKey`·`rememberSuccess`·`dataAfterFailure`)
- 같은 데이터소스를 대상만 바꿔 다시 받는 창(쿠폰 A → B 발급 내역, 개인정보 보유기간 대상 작성 IP → 비회원)에서 응답 전까지 앞 대상의 행이 「받은 값」으로 보이던 문제 — 레이아웃이 받는 중을 가를 수 없었다. 다시 받기를 앞 값과 **다른 주소 경로**(식을 푼 `?` 앞)로 시작하면 값을 받기 전(`undefined`)으로 돌리고 그 소스의 오류 기록도 지운다. 같은 경로(같은 대상 재조회·쪽 이동·선택·폴링)는 종전대로 앞 값을 두고 흐림으로 받는다. 겹친 다시 받기(응답 전에 다른 대상을 연 경우)는 마지막으로 시작한 것만 화면에 적용하고 늦게 온 앞 응답은 버린다. 화면 전환 때 이 기록을 비워, 앞 화면에서 시작한 다시 받기의 늦은 응답도 새 화면에 쓰지 않는다. 회귀 잠금: `TemplateApp.routeDataCarryOver.test.tsx` 「다른 대상으로 시작하면」(다른 대상·겹친 응답 red, 같은 대상·같은 주소 파라미터 변경 green) (TemplateApp.ts `refetchDataSource`, DataSourceManager.ts `resolveRequestPath`)
- 화면을 옮길 때 앞 화면의 폼 상태(`_local`)가 새 화면 폼에 섞이던 문제 두 갈래. ① 새 화면 blocking 응답의 initLocal 을 `_local` 을 비우기 **전에** 계산해, 앞 화면 `_local` 의 같은 키(`form` 등)와 깊게 병합했다 — 다른 레이아웃으로 옮겨도(회원 수정 → 역할 수정 꼴) 앞 폼의 키가 새 폼에 남았고, 같은 레이아웃의 다른 경로(사용자 게시판 글 수정 → 새 글·답글)에서는 새 글 폼에 앞 글의 `id`·`attachments`·`verification_token` 이 남아 등록 요청에 실렸다. 다른 화면(다른 레이아웃 또는 같은 레이아웃의 다른 경로)이면 앞 `_local` 을 병합 기준으로 쓰지 않는다(같은 레이아웃 경로 이동의 `_local` 유지 계약·컴포넌트 비재마운트는 그대로). ② 플러그인 설정은 모두 `layout_name` 이 `plugin_settings` 라 플러그인 A 설정 → B 설정을 같은 레이아웃으로 보아 A 의 폼이 B 화면에 남았다 — 라우트의 레이아웃 키(확장 접두 포함)가 다르면 다른 레이아웃으로 보아 `_local` 을 비운다. 발생: ① 7.0.0-beta 부터, ② 플러그인 설정 공용 레이아웃 이래. 회귀 잠금: `TemplateApp.routeDataCarryOver.test.tsx` 「같은 레이아웃의 다른 경로」·「다른 레이아웃 blocking initLocal」·플러그인 A → B `_local` (TemplateApp.ts `handleRouteChange`·`processInitOptions`)
- 서버가 느릴 때 화면을 옮기면 새 레이아웃을 받는 동안 주소만 바뀐 채 앞 화면이 덮개 없이 수 초 남던 문제(관리자 상품 수정 → 목록 1~6초). 덮개를 새 레이아웃을 받은 뒤에야 띄웠다. 이제 앞 화면의 덮개 설정(베이스 레이아웃 공통 spinner)으로 150ms 뒤 스피너를 띄우고, 새 레이아웃이 이어받거나(설정 있음) 걷는다(설정 없음). 빠른 전환에서는 띄우지 않는다. 함께, 렌더가 React 커밋 전에 돌아와 덮개를 앞 화면 DOM 의 대상에 다시 붙이던 문제 — 대상이 새 화면에서 다시 만들어지면 데이터를 받는 동안 덮개가 사라졌다 — 를 커밋 뒤 대상을 다시 확인해 붙이도록 고쳤다. 회귀 잠금: `TemplateApp.routeDataCarryOver.test.tsx` 「레이아웃을 받는 동안에도 전환 덮개」 (TemplateApp.ts `scheduleEarlySpinner`·`reattachSpinnerOverlay`)
- 디바운스 폼에서 칸의 입력이 대기 중일 때 같은 레이아웃의 다른 경로로 옮기면(flush 가 없는 `G7Core.dispatch` navigate·뒤로·앞으로), 새 화면 상태는 비었는데 칸 화면에 이전 화면 입력이 남던 문제(관리자 상품 수정 → 등록의 정가 칸). 경로 이동 때 대기 쓰기는 버려지지만(engine-v1.79.0) 대기 중에는 렌더러가 칸을 다시 그리지 않아 칸 컴포넌트의 지역 표시값이 남았다. 대기 값을 버린 칸만, 버린 값이 새 화면 표시 값과 다를 때 다시 마운트한다(`<Component>` key — 그 밖에는 key 없음, 종전과 같은 요소). 새 경로에서 다시 치면 그 기록을 지우고, 객체 값(다국어 칸)은 내용으로 비교한다. 쓰기를 이미 마친 대기 값(그 칸의 change 동작이 다른 경로로 옮긴 경우 등)은 버리기만 하고 다시 마운트하지 않는다 — 입력 중인 칸의 포커스·한글 조합이 끊기지 않는다. 발생: 자동바인딩 디바운스 도입 이래(7.1.0 포함). 회귀 잠금: admin_basic `productFormRouteSwitchInputResidue.test.tsx` (DynamicRenderer.tsx)
- 액션 밖(컴포넌트 코드·타이머·웹소켓 콜백)에서 `G7Core.state.setLocal(값, { merge: 'shallow' | 'replace' })` 로 비우거나 줄인 키가 화면에 앞 값으로 남고, 그 상태에서 다른 동작을 하면 저장소 B·`getLocal()` 까지 되살아나던 문제. 액션 문맥이 없어 저장소 A 가 고쳐지지 않았고, A 가 그 키 아래에 setState 동작으로 쓴 하위 키를 렌더 병합이 되살렸다. 이제 교체한 최상위 키를 표지로 남겨 페이지 루트가 그 키를 정본 B 값으로 그리고, 렌더 사본이 따라오면 저장소 A 에서 그 키를 지운다. 이 경우에는 `render:false` 여도 루트를 한 번 다시 그린다. 액션 안 setLocal·deep setLocal 은 종전과 같다. 발생: 7.1.0 이전부터. 회귀 잠금: `DynamicRenderer.setLocalOutsideActionReplace.test.tsx`·`dual-store-mirror-contract.test.tsx` 「액션 밖 setLocal shallow 교체」 쌍 (G7CoreGlobals.ts `setLocal`, DynamicRenderer.tsx)
- 디바운스 폼에서 입력 직후(디바운스 시간 안) 누른 동작의 `{{_computed.x}}` 가 마지막 입력 전 값이던 문제와, 칸의 `debounce` 붙은 change 동작(2단 디바운스)의 결과가 그 동작보다 늦게 반영되던 문제. flush 뒤 `_local` 로 `_computed` 를 다시 계산해 동작 문맥에 싣고(동작이 await 하는 동안 다시 그려지면 그 값을 쓴다), flush 는 실행한 항목이 새로 건 디바운스까지 최대 5회차 실행한다. 발생: 7.1.0 이전부터. 회귀 잠금: `ActionDispatcher.flushComputedChain.test.tsx` (ActionDispatcher.ts `flushPendingDebounceTimers`·`withFlushedComputed`)
- 디바운스 폼 칸의 change 동작이 같은 칸을 다른 값(대문자·되돌리기)으로 다시 쓰면 칸은 친 글자, 상태·저장 본문은 다시 쓴 값으로 어긋나던 문제. 쓰기 뒤 상태가 대기 값이 아니고 정본 B 의 그 경로도 대기 값이 아니거나 대기 중에 본 적 없는 값이면 대기 값을 버리고 상태를 보인다. 발생: 자동바인딩 디바운스 도입 이래(7.1.0 포함). 회귀 잠금: `DynamicRenderer.autoBindingPendingRewrite.test.tsx` (DynamicRenderer.tsx)
- 같은 판의 「디바운스 대기 입력을 버린 칸만 다시 마운트」 보강 다섯 갈래: ① 판정을 렌더 안이 아니라 커밋된 렌더에서 반영 — 끊긴 전환 렌더 사이에 다시 친 칸이 다시 마운트되던 문제 ② 같은 칸에서 한글 조합을 시작하면 다시 마운트하지 않음 ③ `navigate` 의 `replace: true`·`replaceUrl` 로 경로만 바뀐 주소(경로 전환 없음 — 같은 화면)는 대기 입력을 버리지 않음(이 갈래는 engine-v1.79.0 부터) ④ `_global` 디바운스 폼은 버린 입력이 칸에 계속 보이던 문제(7.1.0 포함) ⑤ 칸에 레이아웃 `key` prop 이 있어도 다시 마운트. 회귀 잠금: admin_basic `productFormRouteSwitchInputResidue.test.tsx`(조합·key·replace·replaceUrl)·`DynamicRenderer.autoBindingPendingRewrite.test.tsx` (DynamicRenderer.tsx, helpers/urlOnlyPathChange.ts, G7CoreGlobals.ts `G7Core.updateQueryParams`, ActionDispatcher.ts `handleReplaceUrl`)
- 레이아웃 최상위 노드가 `slot` 이면 비운 값이 슬롯 안에서만 앞 값으로 되살아나던 문제 — 슬롯 등록 문맥이 늦은 렌더 사본이었다. 루트급 노드는 자기 화면 문맥을 등록한다(같은 판의 렌더 사본 정리의 틈). 회귀 잠금: `DynamicRenderer.slotRootContext.test.tsx` (DynamicRenderer.tsx 슬롯 등록)
- 모달에서 페이지(첫 모달을 연 화면)의 `_local` 에 쓴 값(`$parent._local`·`$root._local` setState, `G7Core.state.setLocal({ scope: 'parent' | 'root' })`)이 페이지 저장소 A 에만 들어가 화면은 바뀌는데 `getLocal()`·커스텀 핸들러·이탈 가드 등 저장소 B 를 읽는 쪽은 옛 값을 보던 문제(레이아웃은 전역 이중 쓰기로 피해 왔다). 대상이 페이지면 쓴 키만 live B 에 얹는다 — 모달 자신의 상태는 넣지 않고(종전 보호 유지), 중첩 모달의 `$parent`(모달)는 그대로다. `setParentLocal` 과 같은 계약이 됐다. 발생: 모달 부모 스코프 쓰기 도입 이래(7.1.0 포함). 회귀 잠금: `dual-store-mirror-contract.test.tsx` 「모달 $parent._local 쓰기」 쌍 (ActionDispatcher.ts `handleParentScopeSetState`·`mirrorPageScopeLocalWrite`, G7CoreGlobals.ts `setLocal` scope 분기)
- apiCall 이 끝나도 로딩 플래그(`_local.loadingActions` 의 `apiCall_…: true`)가 남아 호출마다 쌓이고(같은 화면 반복 시 `_local` 단조 증가), 「하나라도 true 면 잠금」 으로 읽는 소비자(LoginForm 꼴)가 첫 요청 뒤 풀리지 않던 문제. 해제를 클릭 시점 사본에서 키를 생략한 객체로 써서 렌더러의 깊은 병합이 키를 지우지 못했고, 남은 플래그가 A 전용 키 보충으로 저장소 B 에 옮겨졌다. 시작·해제를 최신 상태 위 함수형 갱신(`__g7MergeMode: 'shallow'`)으로 쓰고, 해제 때와 동작이 끝날 때 정본 B·pending·getLocal 대체 스냅샷에서도 끝난 플래그를 뺀다(겹친 요청의 진행 중 키·레이아웃 키는 유지, 전역 폴백 문맥의 `_global.loadingActions` 도 같은 갱신). setState 없는 문맥이 연 창의 부모 문맥 writer 는 함수형 갱신을 지금 `_local` 로 풀어 쓴다(종전에는 `_local` 자리에 함수가 들어갔다). 발생: 7.0.0-beta.1 부터(B 누적은 7.1.0 포함). 회귀 잠금: `ActionDispatcher.apiCallLoadingFlags.test.tsx`·`dual-store-mirror-contract.test.tsx` 「apiCall 로딩 플래그 해제」 쌍 (ActionDispatcher.ts, 새 helpers/loadingFlags.ts)

## [engine-v1.81.1] - 2026-10-20

### Added

- `G7Core.navigation.getRouteGeneration()` — 지금 경로 전환 세대(경로 전환마다 1 증가, 같은 주소로 다시 들어와도 증가, 엔진이 없으면 0). 엔진이 늦은 `showErrorPage` 를 거르는 것과 같은 값이다. 비동기 응답을 기다린 뒤 오류 화면·상태 쓰기를 하는 확장 핸들러가 시작할 때 잡아 두고 응답 뒤 다르면 버린다 — 다른 화면에 갔다가 같은 주소로 돌아온 경우(A → B → A)의 지난 응답도 가른다. 회귀 잠금: `G7CoreGlobals.routeGeneration.test.ts`(실 TemplateApp 경로 전환) (G7CoreGlobals.ts `initNavigationAPI`)

### Fixed

- 전역(`data-key="_global.*"`) 폼에서 칸 사이를 쉬지 않고 옮겨 치면 앞 칸 값이 지워지던 문제 — 자동바인딩이 칸마다 「마지막 렌더 때의 `_global` 사본」에 그 칸만 얹어 전역 전체를 덮어쓰고 있었다(미뤄진 전역 다시 그리기보다 다음 칸 입력이 빠르면 앞 칸이 사라짐). 같은 사본에 든 `_local` 이 그사이 `setLocal({render:false})` 로 쓴 값을 되돌리던 문제, 그 칸의 change 동작이 지역 setState 를 하면 `_local` 에 전역 키 전체가 섞이던 문제도 함께 고쳤다. 이제 쓰기 시점 전역에 그 칸 경로만 쓴다(`_global.` 접두사 지원부터의 결함, 7.1.0 포함). 회귀 잠금: `DynamicRenderer.globalAutoBindingWriteBase.test.tsx`(실 TemplateApp·modals 섹션 — 수정 창 닫기 → 새 주소 → 4칸 쉼 없는 입력) (DynamicRenderer.tsx)
- setState 기본(deep) 병합에서 빈 객체 `{}` 가 기존 값을 지우지 못하던 문제 — 같은 화면의 다른 상품으로 옮겨도 상품평 옵션 필터·구매 옵션이 남는 등(7.1.0 의 레이아웃 빈 객체 보존 이후 드러남). setState **액션**에서 값이 `{}` 인 자리는 이제 기존 값을 비운다(저장소 A·B·sequence 다음 동작 모두). 비어 있지 않은 객체·`G7Core.state.setLocal`·`G7Core.state.set`·merge shallow/replace 는 종전과 같다. 회귀 잠금: `ActionDispatcher.setStateEmptyObjectReplace.test.tsx`, `dual-store-mirror-contract.test.tsx`(빈 객체 교체 양방향 쌍) (ActionDispatcher.ts `handleSetState`, helpers/StateMerge.ts)
- 전역 자동바인딩 칸에 빠르게 친 직후 바깥이 그 칸을 입력 전 값으로 되돌리면 칸에 친 글자가 시한 없이 남던 문제(engine-v1.80.1 빠른 입력 수정의 좁은 갈래 — 화면 ≠ 상태). 회귀 잠금: `DynamicRenderer.globalAutoBindingFastTyping.test.tsx` (DynamicRenderer.tsx)
- 폼 자동바인딩 칸(이름 + 폼 `data-key`)에 붙은 change 동작에서 `$event.target.selectedOptions`·`dataset`·`files` 가 늘 비던 문제 — 엔진이 동작에 넘기는 이벤트 사본이 value·name·type·checked 만 실었다(관리자 메뉴 관리 「사용자 정의 메뉴」 를 골라도 주소 칸이 채워지지 않음). 자동바인딩이 없는 칸과 같은 이벤트 스냅샷을 싣는다. 회귀 잠금: `DynamicRenderer.autoBindingChangeEventTarget.test.tsx` (DynamicRenderer.tsx)
- 입력 뒤 「취소」 처럼 명시적 setState 로 비운 값을 `G7Core.state.getLocal()` 이 계속 돌려주던 문제 — setLocal 이 남기는 getLocal 대체 스냅샷이 setState 뒤에도 남아 다시 얹혔다(이커머스 통화 추가 → 이름 입력 → 취소). 저장소를 최신 기준으로 쓴 setState 가 그 스냅샷을 지운다. 회귀 잠금: `G7CoreGlobals.getLocalStaleSnapshot.test.tsx` (ActionDispatcher.ts `handleSetState`)
- 응답을 기다리는 화면에서 다른 메뉴로 갔다가 같은 주소로 다시 들어오면, 두 번째 진입의 오류 화면(404 등)이 그려지지 않고 빈 화면이 남던 문제 — `showErrorPage` 의 중복 호출 방지가 경로 세대를 가리지 않아, 앞 진입의 오류 화면 그리기가 끝나기 전에 온 새 진입의 호출을 중복으로 버렸다. 같은 화면 안의 중복만 거른다. 회귀 잠금: `TemplateApp.reentryErrorPage.test.ts` (ActionDispatcher.ts `showErrorPage`)
- 화면을 막 열면 슬롯으로 들어가는 조각(머리글 통화 선택 등)이 원래 자리(문서 앞)에도 한 벌 더 그려져, 다음 다시 그리기까지 같은 단추가 둘이던 문제 — 슬롯 노드의 「제자리 건너뛰기」 판정이 SlotProvider 가 첫 커밋 뒤에야 여는 전역 값만 봤다. 첫 렌더부터 있는 SlotProvider 문맥도 함께 본다(7.0.0-beta.1 부터). 회귀 잠금: `DynamicRenderer.slotFirstRenderInPlace.test.tsx` (DynamicRenderer.tsx)

## [engine-v1.81.0] - 2026-10-19

### Added

- `G7Core.locale.site()`·`G7Core.locale.pick(값, 언어?)` — 사이트 기본 언어(환경설정 「기본 언어」)를 읽고, 다국어 값에서 보여 줄 글자를 요청 언어 → 사이트 기본 언어 → 영어 → 첫 값 순으로(빈 칸·공백만 있는 값은 건너뜀) 고릅니다. 고를 값이 없으면 `pick` 은 null 입니다. 규칙 SSoT 는 새 모듈 `support/localeTag.ts`(`isLocaleTag`·`primaryLanguage`·`resolveUsableLocale`·`pickLocalized`)이고 백엔드 `App\Support\LocaleTag`·`LocalizedValue` 와 같은 표로 잠급니다 — 봇(SEO) 화면과 SPA 화면의 글자가 갈리지 않게 (공개#148, G7CoreGlobals.ts `initLocaleAPI`, 회귀: `support/__tests__/localeTag.test.ts`·`G7CoreGlobals.test.ts`)

### Changed

- 다국어 값의 대체 언어 — `$localized()`·`localized` 파이프·시스템 배너·레이아웃 편집기 사용자 정의 자산 이름이 지금 언어의 값이 없거나 비면 한국어 대신 사이트 기본 언어 → 영어 → 첫 값으로 대신합니다. 한국어가 기본 언어인 사이트는 달라지지 않습니다. 빈 문자열·공백만 있는 값은 건너뜁니다 (DataBindingEngine.ts `$localized`, SystemBannerManager.ts `resolveMessage`, CustomAssetsModal.tsx `displayNameOf`, 회귀: `DataBindingEngine.test.ts` 4건 기대값을 사이트 기본 언어 기준으로 갱신)
- `localized` 파이프를 언어 인자 없이 쓰면 렌더 문맥의 `$locale`(없으면 화면 언어)을 씁니다 — 종전에는 인자가 없으면 화면 언어와 무관하게 항상 한국어 값을 골랐습니다(2026-01-12 파이프 도입부터). 레이아웃 편집기 미리보기처럼 `$locale` 을 콘텐츠 언어로 두는 렌더에서 `$localized(x)` 와 `x | localized` 가 같은 언어를 고릅니다(트러블슈팅 guide 「렌더 경로 사례 8」 — 렌더 함수는 호스트 값이 아니라 렌더 환경을 읽는다) (PipeRegistry.ts `localized`·`executePipeChain` 의 `env.locale`, DataBindingEngine.ts `evaluatePipeExpression`, 회귀: `PipeRegistry.test.ts`·`DataBindingEngine.pipe.test.ts` 기대값 갱신 · `DataBindingEngine.pipeRenderLocale.test.ts` — 수정 전 red 1)

### Fixed

- 저장된 화면 언어(`g7_locale`)가 꺼진 언어(언어팩 비활성 등)면 화면이 그 언어 그대로 열려 영어로 떨어지던 문제 — 주 언어가 같은 지원 언어(`fil` → `fil-PH`, 서버 `LocaleTag::match` 와 같은 순서) → 사이트 기본 언어 → 서버가 정한 언어 순으로 엽니다. 이 브라우저의 저장값은 고쳐 쓰지 않습니다 — 언어팩 업데이트·잠깐 끄기 동안 들어온 비회원의 선택이 지워지지 않고, 팩이 다시 켜지면 다음 방문부터 그 언어로 돌아옵니다(설계 확정 2026-10-19). 지원 목록을 모르면 종전대로입니다 (TemplateApp.ts 생성자, support/localeTag.ts `matchLocale`·`resolveUsableLocale`, 회귀: `TemplateApp.memberLocale.test.ts` 「stale_saved_locale_on_boot」 5건 — 수정 전 red 4·`localeTag.test.ts`)
- 로그인 회원의 언어가 꺼진 언어면 부팅·로그인 직후 그 언어로 바꿔(engine-v1.79.0 은 브라우저 언어 유지) 화면 언어가 회원 언어와 갈리거나 영어로 떨어지던 문제 — 사이트 기본 언어로 맞춥니다. 회원 정보의 언어 설정(`users.language`)은 바꾸지 않습니다(`changeLocale(…, { persist: false })`) — 언어팩을 잠깐 껐다 켜도 회원 선택이 남도록 (TemplateApp.ts `alignLocaleWithMemberLanguage`, auth/AuthManager.ts `establishSession`, 회귀: `TemplateApp.memberLocale.test.ts`·`AuthManager.loginLocale.test.ts` — 수정 전 red)
- 공통 오류 화면의 내장 문구가 언어 코드 앞 두 글자로 골라 `kok`(콘칸어)에서 한국어, `jam`(자메이카 크리올)에서 일본어로 나오던 문제 — 주 언어 하위 태그로 비교합니다. 발생: engine-v1.78.5 (ErrorDisplay.ts `text`, 회귀: `ErrorDisplay.locale.test.ts`)
- 정적 게시 언어 파일 주소를 API 주소로 되돌리는 복구 규칙이 숫자 지역 언어(`es-419`)를 놓쳐, 정적 파일이 없을 때 그 언어의 화면 문구를 복구하지 못하던 문제. 태그 계층 인라인 복구기(`asset-url-recovery.blade.php`)도 같은 규칙으로 고쳤습니다. 발생: 정적 게시 도입(2026-08-25) (support/assetUrl.ts `staticToLegacy`, 회귀: `assetUrlRecovery.test.ts`)

## [engine-v1.80.1] - 2026-10-14

### Added

- 진입점 액션 키 `preventDefault` — 기본 동작 차단 방식을 정합니다. 생략하면 자동(아래 Changed), `true` 는 언제나 막고 실행(종전 동작), `false` 는 막지 않고 실행합니다. `stopPropagation` 과 같은 자리·형식(`:preventDefault="true"`)이고 컴파일 매니페스트 `ActionHandlerManifest::UNIVERSAL_TOP_LEVEL_KEYS` 에 등록했습니다 (ActionDispatcher.ts `createHandler`, 회귀: `ActionDispatcher.linkClick.test.tsx`·`NavigationLinkMarkupTest`)
- path 를 생략한 `navigate` — `params.path`·`target` 키를 둘 다 적지 않으면 그 액션이 붙은 `<a href>` 의 href 로 이동합니다(주소는 href 한 곳). 같은 출처 주소만 따르고 외부·실행 스킴 href 는 경고만 남기고 이동하지 않습니다(저장 검사가 `<a href>` 에 외부 주소를 허용하므로). `mergeQuery: true` 면 href 자신의 쿼리를 바탕으로 현재 쿼리를 합치고(href 키가 이김) `query` 가 마지막에 덮습니다. 링크 주소는 진입점 이벤트의 동기 구간에서 읽어 `sequence`·`onSuccess` 안쪽 navigate 에도 넘깁니다(`ActionContext.linkHref`). `path` 식이 빈 값으로 풀린 경우와 이벤트 없이 부른 navigate 는 종전대로 건너뜁니다. 링크 href 의 `#해시` 는 쿼리 병합·교체 뒤에도 유지합니다 (ActionDispatcher.ts `navigate` 분기·`handleNavigate`·`buildMergedQueryPath`, 회귀: `ActionDispatcher.linkClick.test.tsx`)
- `G7Core.navigation.isPlainLeftClick(event)`·`G7Core.navigation.mergeQueryIntoHref(href)` — 링크를 그리는 합성 컴포넌트가 「보통 클릭만 SPA 로 가로채기」와 「렌더 때 현재 쿼리를 href 에 합치기」를 엔진과 같은 규칙으로 하도록 노출합니다. 규칙 SSoT 는 새 모듈 `navigationLinks.ts`(실제 주소 판정은 `support/navPolicy` 의 위험 스킴 판정을 재사용) (G7CoreGlobals.ts `initNavigationAPI`, 회귀: `ActionDispatcher.linkClick.test.tsx`·`G7CoreGlobals.test.ts`)
- 식 도우미 `$t(키, 인자)` — 두 번째 인자(객체)를 번역 문구에 치환합니다. 레이아웃 반복 행에서 「{N}번째 행」처럼 언어마다 어순이 다른 문구를 `||` 대체값·삼항·`$t:키|이름={{…}}` 의 인자 식 안에서 만들 때 씁니다. 종전에는 키 하나만 받아 인자를 버렸고(`{{n}}번째 행`), 공개 문서도 「인자는 `$t:key|param=` 으로만」이라 적고 있었습니다. 인자 하나 호출은 글자 그대로 같고, 객체가 아닌 두 번째 인자(undefined·글자·배열)는 인자 없는 호출과 같습니다. `count` 복수형 선택(engine-v1.78.7)과 없는 키·폴백 로케일 규칙은 문자열 인자와 같습니다. 봇(SEO) 화면 평가기도 같은 규칙으로 두 번째 인수를 치환합니다(값은 산술·`||`·삼항 식을 글자로 풀어 넣고, 인자 치환은 `strtr` 한 번) (DataBindingEngine.ts `extendedContext.$t`, TranslationEngine.ts `translate` 의 인자 객체 갈래·`toTranslationParams`, ExpressionEvaluator.php `evaluateTranslationFunction`·`translationParamsFromObjectLiteral`·`translateKey`, 회귀: `DataBindingEngine.translateParams.test.tsx`·`ExpressionEvaluatorTest` 2건)
- `navigate` 대체 경로 `params.fallbackPath`(마크업 `<navigate path="…" fallbackPath="/"/>`) — 이동 주소가 비었거나 거부되면(실행 스킴·다른 출처·`//host`·백슬래시 우회) 대체 경로로 이동하고, 대체 경로도 같은 판정에서 거부되면 이동하지 않습니다. 없으면 종전 그대로(거부 → 무동작). 로그인 복귀·본인 확인 복귀·알림 이동처럼 쿼리·서버 값으로 이동하는 자리가 레이아웃 식으로 주소를 직접 거르지 않게 판정을 엔진 한 곳에 둡니다. 미등록 라우트 핸들러 `params.fallback`(engine-v1.40.0)과 다른 인자입니다. 레이아웃 편집기 「다른 페이지로 이동」 폼에 같은 칸을 두어 편집기 저장이 값을 지우지 않습니다. 봇(SEO) 화면도 같은 판정으로 링크를 만들고, 정적 검사 `layout-navigate-untrusted-path-fallback` 이 쿼리·서버 값이 앞자리를 정하는 navigate 에 대체 경로를 요구합니다 (navPolicy.ts `resolveNavigatePathWithFallback`, ActionDispatcher.ts `navigate` 분기, layout-editor/spec/coreActionRecipes.ts, ComponentHtmlMapper.php `resolveNavigateHref`, 회귀: `ActionDispatcher.navigateFallbackPath.test.ts` — 수정 전 red 6·`ComponentHtmlMapperNavigateFallbackPathTest`·`NavigateFallbackPathMarkupTest`)

### Changed

- 실제 주소 `<a href>` 에 단 click 액션은 보통 클릭이 아니면(Ctrl·Cmd·Shift·Alt+클릭, `target`·`download` 링크) **기본 동작을 막지도 액션을 실행하지도 않습니다** — 브라우저가 새 탭·새 창으로 엽니다. 종전에는 click 마다 수정키를 보지 않고 `preventDefault()` 를 불러 링크여도 새 탭으로 열 수 없었고, 공개 문서도 「`<a href>` 기본 이동은 엔진이 자동으로 막는다」고 적고 있었습니다. 판정 대상은 클릭이 시작된 실제 주소 링크가 그 액션이 붙은 요소 자신이거나 그 안쪽인 경우입니다 — 링크를 감싼 클릭 가능한 부모(카드 아코디언 등)의 액션도 비켜야 부모가 기본 동작을 막아 새 탭을 취소하지 않습니다(사례 밖 대조에서 사용자 템플릿 마이페이지 문의 목록 카드로 확인). 가운데 버튼(`auxclick`)·우클릭(`contextmenu`)에는 엔진 리스너가 없습니다. `href` 없는 요소·`change` 이벤트는 종전과 같습니다 (ActionDispatcher.ts `createHandler`, 회귀: `ActionDispatcher.linkClick.test.tsx` — 기준선 엔진에서 red 9)

### Fixed

#### 번역 인자·식 평가

- `G7Core.t(키, 인자)`·`useTranslation().t(키, 인자)` 가 인자 객체를 `|키=값` 문자열로 이어 붙여 번역 엔진에 넘겨, 값에 든 `&`·`|`·`=` 에서 값이 잘리고(「Tom & Jerry」 → 「Tom」), 끝의 공백·빗금(`/`)은 문장 꼬리로 떼어지고, `{{…}}` 는 데이터 문맥 없이 식으로 평가돼 빈 글자가 되던 문제. 인자 객체를 그대로 넘겨 값을 글자 그대로 치환합니다. 비어 있는 값(null·undefined)은 종전의 `"undefined"`·`"null"` 글자 대신 빈 글자입니다(문자열 인자의 빈 `{{식}}` 과 같음). 컴포넌트가 운영자 입력(상품명·역할명)으로 접근성 이름을 만드는 경로가 이 함수를 씁니다. 레이아웃 편집기 미리보기가 `G7Core.t` 를 편집 대상 사전 우선으로 바꿔 끼우는 래퍼도 같은 이어 붙이기를 해, 사이트와 미리보기가 다른 글자를 그렸습니다 — 같이 고쳤습니다. 7.0.0-beta 부터 있던 결함입니다 (G7CoreGlobals.ts `G7Core.t`, TranslationContext.tsx `t`, layout-editor/components/PreviewCanvas.tsx, 회귀: `DataBindingEngine.translateParams.test.tsx` 「useTranslation().t」·`PreviewCanvas.gCoreTFallback.test.tsx`·`G7CoreGlobals.test.ts` 인자 전달 단언 갱신)
- 번역 인자 치환(`replaceParams`)이 값을 `String.prototype.replace` 의 바꿈 문자열로 넣어 값의 `$&`·`$'`·`` $` `` 가 일치 글자·앞뒤 글자로 바뀌고, 앞 인자 값에 든 뒤 인자 자리표시자(`{{column}}`)가 뒤 인자 차례에 다시 치환되던 문제. 자리표시자를 먼저 자리 표식으로 바꾼 뒤 값을 함수 치환으로 한 번에 넣습니다. 문자열 인자(`$t:키|…`)·인자 객체 두 경로 모두 해당하고, 봇(SEO) 화면 평가기의 `str_replace` 순차 치환도 `strtr` 한 번으로 바꿨습니다. engine-v1.74.0 정규식 캐시 도입 때 「현행 그대로」로 잠근 `$&` 시험은 새 기대값으로 바꿨습니다. 7.0.0-beta 부터 있던 결함입니다 (TranslationEngine.ts `replaceParams`, 회귀: `DataBindingEngine.translateParams.test.tsx`·`TranslationEngine.replaceParams.cache.test.ts`)
- 레이아웃 문자열 번역 `$t:키|이름={{값}}` 에서 바인딩한 값에 `&`·`|`·`=` 가 있으면 값이 그 자리에서 잘리던 문제(상품명 「Tom & Jerry 머그컵」의 장바구니 선택 체크박스 이름이 「Tom 선택」). 렌더러가 `{{…}}` 를 먼저 값으로 바꾼 뒤 번역 엔진이 인자를 나눠, 값에 든 글자를 인자 구분자로 읽었습니다. 값 끝의 공백·빗금(`/`)이 문장 꼬리로 떨어지고, 값으로 받은 번역 키(`$t:enums.x`)의 번역 문구에 든 `&` 에서도 잘렸습니다. 바인딩 해석이 `$t:` 인자 자리에 넣은 값을 보호 표식(U+FDD3·U+FDD4)으로 감싸고, 번역 엔진이 인자를 나눈 뒤 글자 그대로 치환하고 표식을 걷습니다. 보호는 결과를 곧바로 번역하는 경로만 켭니다 — 렌더러의 prop·text 보간(반복 렌더 포함), 액션의 확인 창(`confirm`)·`setError`·`showAlert` 문구, `toast` 의 `message`. 상태·요청 본문으로 나가는 다른 핸들러 인자, `$t:defer:` 인자, `$t:` 밖 바인딩, 평가 실패·빈 값 자리는 종전과 같습니다(빈 값은 종전처럼 인자가 빠져 자리표시자가 남습니다). 엘리먼트 직전 안전망(`stripRawDeep`)도 이 표식을 걷습니다. 봇(SEO) 화면 평가기는 인자를 나눈 뒤 값을 풀어 이 결함이 없었지만, 인자를 `|` 로 나눌 때 `{{…}}` 식 안의 파이프(`{{v | date}}`)·`||` 까지 잘라 값이 사라지던 문제를 함께 고쳤습니다. 7.0.0-beta 부터 있던 결함입니다 (translationParamValues.ts, DataBindingEngine.ts `BindingOptions.protectTranslationParams`·`resolveBindings`, TranslationEngine.ts `resolveTranslations`·`translateWithParamString`·`parseParams`, DynamicRenderer.tsx props·text 보간과 `resolveTranslationsDeep`, helpers/RenderHelpers.ts `resolveValue`, rawMarkers.ts `stripRawDeep`, ActionDispatcher.ts `TRANSLATED_PARAM_HANDLERS`·`TRANSLATED_TARGET_HANDLERS`, ExpressionEvaluator.php `resolveTranslation`·`evaluateBinding`, 회귀: `DynamicRenderer.translationParamValues.test.tsx` — 수정 전 red 7·`ExpressionEvaluatorTranslationParamTest`)
- 문자열 보간과 번역 인자에서 리터럴만 있는 식(`{{1}}`·`{{0}}`·`{{'abc'}}`·`{{"x y"}}`·`{{true}}`·`{{null}}`)이 값이 아니라 같은 이름의 경로(`context['1']`)로 찾아져 빈 글자가 되던 문제(`$t:키|count={{1}}|max={{3}}` → 「{{count}}/{{max}}개」). 식 모양 판정 `BindingShape.isComplexExpression` 이 숫자·따옴표 문자열·`true/false/null/undefined` 를 값으로 평가하게 했습니다(새 `isLiteralExpression` — 앞자리 0 숫자·같은 따옴표를 품은 문자열·`'a' + b` 같은 식은 리터럴이 아님). 번역 인자 평가(`TranslationEngine.resolveParamValue`)도 같은 판정을 씁니다. 봇(SEO) 평가기는 종전부터 값으로 풀어(`1/3개`) 두 렌더러가 갈렸습니다. 같은 판의 `$t:` 인자 값 보호 수정 이후의 회귀로 보였으나, 그 수정 전 코드로 같은 시험을 재도 결과가 같아 종전부터 있던 결함입니다. 번들 레이아웃에서 바뀌는 자리는 계산식 `csvUrl: "{{''}}"` 2곳(`undefined` → `''`, 쓰는 쪽 `!!csvUrl` 판정 동일)뿐입니다 (BindingShape.ts, TranslationEngine.ts, 회귀: `DataBindingEngine.literalBindings.test.tsx` — 수정 전 red 15, `BindingShape.routingParity` 스냅숏 갱신 2건)

#### 이동 주소 판정

- `navigate` 가 같은 사이트의 전체 주소(`https://이 사이트/board/free/14` — 알림 이동 주소)를 라우트 매칭에 그대로 넘겨 미매칭 폴백으로 빠지고, 같은 탭 sink 가 스킴을 이유로 거부해 첫 화면 `/` 로 문서 전체 이동하던 결함. 같은 출처 판정을 `support/navPolicy.toSameOriginNavPath`(브라우저 URL 파서의 출처 비교) 하나로 모아, `navigate` 는 그 경로로 SPA 이동하고 `sanitizeNavPath`(openWindow `_self`·redirect·로그인 복귀)도 경로로 바꿔 통과시킨다. 다른 출처(사용자 정보·다른 스킴·다른 포트 포함)·실행 스킴은 거부 그대로이고, 같은 출처라도 경로가 `//다른호스트`(`https://이 사이트//evil.example`·백슬래시 변형)면 경로로 바꾸지 않고 거부한다 — 프로토콜 상대 주소로 읽혀 바깥으로 가기 때문(봇 화면 `ComponentHtmlMapper` 와 같은 판정). `navigationLinks.toSameOriginPath` 는 같은 판정에 위임. 발생: 폴백 sink 판정(engine-v1.73.0)부터. 잠금: `navPolicy.test.ts`·`ActionDispatcher.navSinkPolicy.test.ts`·`AuthManager.redirectPolicy.test.ts` (ActionDispatcher.ts·navPolicy.ts·navigationLinks.ts)
- 같은 탭 이동 sink(`openWindow` `_self`·`redirect`·`navigate` 미매칭 폴백)가 거부한 주소(`javascript:` 등 실행 스킴·다른 출처·`//host`)를 기본 경로 `/` 로 바꿔 첫 화면으로 문서 전체 이동하던 동작 — 거부된 주소는 이제 이동하지 않는다(콘솔 경고). 주소가 비었을 때의 종전 동작(`openWindow` `_self` 는 `/`, `redirect` 는 무동작)과 로그인 복귀의 기본 경로는 그대로. 판정 `navPolicy.resolveSameTabNavPath`(거부 → null) 가 `resolveSafeNavPath` 를 대신한다. 발생: engine-v1.73.0 부터. 잠금: `ActionDispatcher.navSinkPolicy.test.ts`·`ActionDispatcher.test.ts`(redirect)·`navPolicy.test.ts` · E2E `layout-expression-sandbox.spec.ts` (ActionDispatcher.ts·navPolicy.ts)
- `openWindow` 새 창이 같은 출처 주소일 때 이 창(opener)과 끊지 않던 것 — `noopener` 로 연다(외부 주소는 종전부터 빈 창 → opener 끊기 → 적재). 템플릿 새 탭 링크의 `rel="noopener"` 와 같은 기준. 잠금: `ActionDispatcher.hostTrust.test.ts`·`ActionDispatcher.handleNavigate.fallback.test.ts` (ActionDispatcher.ts)

#### 오류 화면(`showErrorPage`)

- 레이아웃 첫 진입 동작(init_actions) 안에서 `showErrorPage` 를 부르면 화면이 빈 채로 남던 문제(비회원 클레임 신청 주소에 없는 유형 `…/claims/apply/bogus` → 8초 이상 본문 빈 글자). init 은 렌더 전에 끝까지 기다리고 `showErrorPage` 는 렌더가 만들 `#main_content` 를 최대 60초 기다려 서로를 기다렸습니다(blocking 데이터 소스 오류 처리는 같은 이유로 이미 비동기). 렌더 전 init 단계에서 부른 `showErrorPage` 는 init 을 막지 않고 그 경로의 첫 렌더 뒤에 실행합니다. SPA 이동이라 앞 화면의 컨테이너가 남아 있어도 새 화면 렌더 뒤에 그려 덮이지 않고, 렌더 전에 다른 경로로 바뀌거나 경로 처리가 실패하면 실행하지 않습니다. 렌더 뒤(이벤트·데이터 소스 오류 처리)의 호출은 종전과 같습니다. init 이 `conditions` 를 실행하던 7.1.0 이전부터 같은 구조였습니다 (TemplateApp.ts `isRunningPreRenderInit`·`deferUntilRendered`·`flushAfterRenderTasks`·`dropAfterRenderTasks`·`executeInitActions`·`handleRouteChange`, ActionDispatcher.ts `showErrorPage`, 회귀: `TemplateApp.initShowErrorPage.test.ts` — 수정 전 red 3)
- 잘못된 주소에서 404 가 뜨기 전에 다른 화면으로 옮기면, 앞 화면이 부른 `showErrorPage` 가 컨테이너 대기·오류 레이아웃 적재를 마친 뒤 새 화면을 404 로 덮던 문제. `showErrorPage` 는 부른 시점의 경로 세대(`TemplateApp.getRouteChangeId`, 데이터 소스 오류 처리는 그 fetch 를 시작한 세대 `__routeGeneration`)를 잡아 두고, 호출 직후·컨테이너를 찾은 뒤·오류 화면을 그리기 직전(`ErrorPageHandler.renderError` 의 `shouldRender`)마다 세대가 바뀌었으면 그리지 않습니다. 같은 경로에서는 종전대로 그립니다. 첫 진입 동작에서 렌더 뒤로 미룬 호출(같은 판의 init_actions `showErrorPage` 수정)도 같은 판정을 거칩니다 (ActionDispatcher.ts `showErrorPage`, TemplateApp.ts `getRouteChangeId`, ErrorPageHandler.ts `renderError`, DataSourceManager.ts `errorHandlerExtraData`·`currentRouteGeneration`, 회귀: `TemplateApp.staleShowErrorPage.test.ts` — 수정 전 red 4)

#### 자동바인딩·상태

- 자동바인딩 입력칸에 입력한 값이 단추의 명시적 초기화(`setState` 로 같은 경로를 `null`·새 값으로)를 이기던 문제(「입력 → 취소 → 다시 열기」 에 앞 입력이 남음 — 이커머스 환경설정 통화 추가 줄). 자동바인딩은 `setLocal(patch, { render: false })` 로 쓰고 setLocal 은 쓴 경로를 `__g7SetLocalOverrideKeys` 에 쌓는데, 이 기록은 `dataContext._local` 이 바뀌는 렌더에서만 지워져 render:false 뒤에 남았고, 뒤따르는 setState 마다 `handleLocalSetState` 가 다시 얹었습니다. 명시적 setState(컴포넌트 경로·전역 갱신기 경로·`_local.경로` 점 표기)가 쓰는 경로는 그 기록에서 지웁니다 — 원시값·null·배열은 그 경로 전체, 객체는 안쪽 같은 규칙, 빈 객체 `{}` 는 deep 병합상 바꾸는 것이 없어 그대로, shallow 는 최상위 키, replace 는 전체. 자동바인딩 자신의 쓰기(함수형 갱신·setLocal)는 이 경로를 거치지 않아 저장소 A/B 보호는 그대로입니다 (ActionDispatcher.ts `releaseSetLocalOverrides`·`handleSetState`, 회귀: `DynamicRenderer.setLocalOverrideExplicitReset.test.tsx`(실물 setLocal) — 수정 전 red 1)
- 전역 상태(`_global`)에 값이 있는 입력칸에서 빠르게 치면 글자가 하나씩 빠지던 문제(마이페이지 배송지 창 받는 분 칸에서 「받는이」 가 「받는」 으로 남는 식, 12ms 간격 입력에서 약 12%). `data-key="_global.*"` 폼의 자동바인딩 칸과 `value="{{_global…}}"` + 전역 setState 입력칸은 키 입력마다 전역 상태를 쓰는데, 전역 상태의 다시 그리기는 뒤로 미뤄집니다. 그사이 다음 키가 오면 입력이 직전 값으로 되돌려지거나(제어 입력 복원), 앞 키까지만 반영된 늦은 렌더가 입력칸의 로컬 값을 덮었습니다. 엔진이 그 입력칸만 방금 친 값으로 바로 다시 그리고, 상태가 그 값이 되면 확정합니다. 입력 중 다른 값으로 바뀌면(단추 초기화 등) 상태 값을 따르고, 입력을 받아들이지 않는 칸은 1초 뒤 상태 값으로 돌아갑니다. 상태 쓰기와 디바운스는 종전과 같습니다. 7.1.0 부터 같은 구조였습니다 (DynamicRenderer.tsx `globalAutoBindingPendingRef`·`heldInputPendingRef`·`resolvedProps`·`propsWithAutoBinding`, 회귀: `DynamicRenderer.globalAutoBindingFastTyping.test.tsx` — 수정 전 red 6)

#### 레이아웃 편집기

- 레이아웃 편집기 「데이터 소스」 창이 같은 id 의 조건부 판(`if`·`conditions` 로 서로 배타)을 둔 레이아웃에서 한 판을 고쳐 저장하거나 조건부 판을 더하지 못하던 문제. 다른 판과 id 가 같다는 이유로 조건과 무관하게 「id 중복」으로 거부했습니다. 편집 중인 판과 같은 id 의 다른 판이 모두 조건을 가지면 허용합니다(서버 저장 검사 `LayoutDataSourceIds` 와 같은 규칙). 조건 없는 판이 섞이거나 상속 레이아웃 id 와 겹치면 종전대로 거부합니다. 웹소켓 대상 목록의 같은 id 중복 항목도 하나로 줄였습니다 (layout-editor/components/property-controls/DataSourcesPanel.tsx `isConditionalSource`·`submitForm`, 회귀: `DataSourcesPanel.conditionalVariants.test.tsx` — 수정 전 red 1)

## [engine-v1.80.0] - 2026-10-14

### Added

- 데이터 소스 오류 처리(`onError`·`errorHandling`·`errorCondition`)의 실행 문맥에서 `{{route.*}}`·`{{query.*}}` 를 읽을 수 있습니다. 작성·수정을 한 레이아웃으로 처리하는 화면이 같은 404 를 주소로 가를 수 있습니다(예: `<when if="{{!!route.claim_number}}"><suppress/></when>`). `error`·`auth` 는 종전 그대로이며 더한 값이 덮지 못합니다 (ErrorHandlingResolver.ts `execute`·`resolveAndExecute` 의 추가 문맥 인자, ActionDispatcher.ts `setupErrorHandling`, DataSourceManager.ts `errorHandlerExtraData`, 회귀: `ErrorHandlingResolver.extraData.test.ts`·`ActionDispatcher.actionShapePreservation.test.ts`)
- `switch` 의 case 값에 동작 여러 개(배열)를 적으면 순서대로 실행합니다 — `conditions` 의 `then` 배열과 같습니다 (ActionDispatcher.ts `handleSwitch`·`runSwitchCase`, 회귀: `ActionDispatcher.actionShapePreservation.test.ts`)
- `<init>`(init_actions) 에서 `sequence`·`switch`·`action-ref`·`errorHandling` 을 쓸 수 있습니다 (TemplateApp.ts `executeInitActions`, 회귀: `TemplateApp.test.ts` [TS-INIT-4])
- 이벤트 받기(`<on listen>`·onComponentEvent)의 처리 결과를 보낸 쪽 `_local._eventResult` 에 돌려줍니다 — 받는 쪽 동작이 하나라도 실패하면(`<conditions>`·`<switch>` 갈래 안, 여러 동작 중간, 그 동작의 `<fail>` 이 처리한 실패 포함) `success: false`·`error`(첫 실패), `data` 는 마지막 동작의 결과입니다(연속 실행이면 마지막 단계의 결과, 분기면 고른 갈래 동작의 결과, 상태 쓰기 동작의 결과인 병합된 상태 스냅숏은 싣지 않습니다 — 실으면 emit 마다 이전 `_eventResult` 가 한 겹씩 쌓입니다). 실행마다 첫 실패를 실행 문맥(`ActionContext.failures`)에 모아 `createHandler` 가 결과에 올리고, 분기가 남긴 실행 결과 겹은 벗겨 판별합니다. 받는 쪽 실패를 보낸 쪽 예외로 바꾸지 않아 보낸 쪽 흐름은 이어집니다(받는 쪽이 자기 `<fail>` 로 알렸는데 기본 오류 토스트가 한 번 더 뜨지 않게). 컴포넌트 코드가 `G7Core.componentEvent.on` 으로 단 리스너는 종전대로입니다. `createHandler` 가 돌려준 함수는 이제 실행 결과를 돌려줍니다 (helpers/componentEventResult.ts, DynamicRenderer.tsx, ActionDispatcher.ts `createHandler`·`emitEvent`·`executeAction`, 회귀: `DynamicRenderer.onComponentEventActionShape.test.tsx`·`ActionDispatcher.actionShapePreservation.test.ts`)

### Fixed

- 이벤트 받기(`<on listen>`) 안의 연속 실행·분기가 경고 없이 아무 일도 하지 않던 문제. 구독 콜백이 액션 정의에서 `handler`·`params`·`onSuccess`·`onError` 4개만 옮겨 담아, 자식이 여럿인 `<on listen>`(암묵 sequence)·`<sequence>`·`<conditions>`·`<switch>`·`<action-ref>`·`<open-modal target>`·`resultTo` 가 버려졌고 루트 `if` 는 무시돼 항상 실행됐습니다. 이제 `event` 만 빼고 통째로 실행합니다. 함께, 구독이 마운트 때 한 번이라 콜백이 마운트 시점 문맥을 붙잡아 `{{_local.x}}` 가 옛 값으로 읽히던 경로를 실행 시점의 최신 문맥으로 고쳤습니다. onComponentEvent 구독 패턴(engine-v1.11.0, 2026-01-23)부터 있던 결함입니다 (DynamicRenderer.tsx, 회귀: `DynamicRenderer.onComponentEventActionShape.test.tsx`)
- 단일 `<fail>`·`<on-code>`·레이아웃/템플릿 오류 처리 안의 `<conditions>`·`<switch>` 가 아무 일도 하지 않고, `if` 가 무시돼 항상 실행되며, `<action-ref>`·`onSuccess` 가 버려지던 문제. 액션 실패 처리와 데이터 소스 오류 처리가 결정된 처리기를 `handler`·`target`·`params`·`actions` 4개만 골라 다시 조립했습니다(동작이 하나일 때만 — 여럿이면 sequence 로 감싸여 살아남았습니다). 이제 처리기를 통째로 실행합니다. 2026-02-03 부터 있던 결함입니다 (ActionDispatcher.ts `executeAction`·`setupErrorHandling`, 회귀: `ActionDispatcher.actionShapePreservation.test.ts`)
- `<init>` 에 `action-ref` 만 있는 항목이 하나라도 있으면 그 화면 진입이 「페이지 로딩 실패」 로 끝나던 문제(`handler` 없는 항목에서 TypeError). 또 init 항목을 10개 키만 골라 담아 `sequence`·`switch`·`actionRef`·`errorHandling` 이 버려졌고, `conditions`·`sequence` 안의 확장 핸들러는 등록을 기다리지 않아 등록 전이면 조용히 건너뛰었습니다. 이제 항목을 통째로 넘기고, 기다릴 확장 핸들러를 중첩·named_actions 까지 모읍니다. 활성 확장(`G7Config.activeModules`·`activePlugins`)도 현재 템플릿도 아닌 네임스페이스의 핸들러는 기다리지 않습니다 — 영원히 등록되지 않으므로, 실행되지 않을 분기에 적힌 선택 확장의 핸들러 때문에 화면이 최대 5초 비지 않게 합니다 (TemplateApp.ts `executeInitActions`·`collectNamespacedHandlers`·`dropInactiveExtensionHandlers`, 회귀: `TemplateApp.test.ts` [TS-INIT-4])
- navigate 대체 동작(`params.fallback` 객체)의 `actions`(sequence)·`conditions`·`if` 가 버려지던 문제 (ActionDispatcher.ts `resolveNavigateFallback`·`handleNavigate`, 회귀: `ActionDispatcher.actionShapePreservation.test.ts`)
- 콜백 prop 에 담은 `{handler:'conditions', conditions}`·`{handler:'switch', cases}`·`{actionRef}`·`{handler, if}` 모양의 액션을 일반 객체로 보아 렌더 시점에 `{{}}` 를 미리 평가하던 문제(조건이 렌더 순간 값으로 굳음) (DataBindingEngine.ts `isActionDefinition`, 회귀: `DataBindingEngine.isActionDefinition.test.ts`)
- 웹소켓 데이터 소스 `onReceive` 를 단일 객체로 적으면 조용히 무시하던 문제 (TemplateApp.ts `toActionList`, 회귀: `TemplateApp.test.ts` [TS-WS-ONRECEIVE-1])

## [engine-v1.79.0] - 2026-10-09

### Added

- `navigate`(`replace: true`)에 이 이동에서 다시 받을 데이터 소스를 정하는 `refetch_data_sources`(쉼표 구분 id 또는 배열)를 추가했습니다. 생략하면 종전처럼 auto_fetch 소스를 전부 다시 받습니다. 한 화면에 설정 폼과 목록이 함께 있을 때 목록의 검색·필터·쪽 넘김이 설정 소스까지 다시 받아 고친 칸을 서버 값으로 되돌리던 경로를 막는 데 씁니다. `G7Core.updateQueryParams(path, { refetchDataSourceIds })` 로도 줄 수 있습니다. 레이아웃 편집기의 「다른 페이지로 이동」 폼에도 같은 칸(주소만 바꾸는 이동일 때)이 있어, 편집기로 그 이동을 고쳐 저장해도 값이 남습니다 (ActionDispatcher.ts `handleNavigate`, TemplateApp.ts `updateQueryParams`, G7CoreGlobals.ts, layout-editor/spec/coreActionRecipes.ts `navigate`, 회귀: `ActionDispatcher.navigateRefetchDataSources.test.ts`·`TemplateApp.updateQueryParams.overlap.test.ts`·`coreActionRecipes.test.ts`)
- `G7Core.locale.change(locale, { persist: false })` 로 언어를 바꾸면서 회원 언어 저장을 건너뛸 수 있습니다. 회원 언어를 직접 저장한 컴포넌트가 쓰며, 생략하면 종전처럼 로그인 회원의 언어를 저장합니다 (TemplateApp.ts `changeLocale`, G7CoreGlobals.ts, 회귀: `TemplateApp.memberLocale.test.ts`)
- 레이아웃 `scripts[]` 항목에 로드 실패 안내 이름 `label`(`$t:키` 허용)을 선언할 수 있습니다. 마크업은 `<script src id label>` 입니다. 스크립트를 끝내 불러오지 못했을 때의 안내가 레이아웃이 선언한 `label` 을 쓰고, 없거나 번역이 풀리지 않으면 「화면 기능 스크립트」(`core.assets.layout_script`)로 안내합니다. 스크립트 id 는 안내에 쓰지 않습니다 (LayoutLoader.ts `LayoutScript.label`, TemplateApp.ts `layoutScriptLabel`, 회귀: `TemplateApp.layoutScripts.test.ts`)
- 언어 전환 인계 저장소 `G7Core.locale.handoff`(`isSwitching()`·`stash(key, value)`·`take(key)`)를 추가했습니다. 언어 전환은 같은 화면을 새로 마운트하므로, 컴포넌트 안에만 있는 저장 전 상태(업로더가 고른 대기 파일 등)를 언마운트 때 맡기고 새 인스턴스가 마운트 때 되찾습니다. `stash` 는 언어 전환 중에만 받고, `take` 는 한 번 꺼내면 지우며, 다음 화면 이동이 시작되면 남은 값은 버립니다 (localeSwitchHandoff.ts, G7CoreGlobals.ts)

### Fixed

- 권한이 좁은 운영자가 볼 권한이 없는 화면으로 SPA 이동하면 콘솔 오류가 수백 건 쌓이던 문제(실측: 회원 상세 「알림함 보기」 한 번에 198건과 React #185). 레이아웃 403 의 오류 화면(ErrorDisplay)이 `#app` 을 `innerHTML` 로 덮는 동안 React 루트가 그대로 남아, 이어진 토스트 갱신이 지워진 노드를 기준으로 `insertBefore`/`removeChild` 를 시도했고(NotFoundError) 렌더 오류 경계가 다시 그리기를 되풀이했습니다. 오류 화면(레이아웃 실패·초기화 실패·레이아웃 편집기 번들 실패)을 그리기 직전에 React 루트만 내려놓고(엔진 상태는 유지), 그동안 도착한 데이터 업데이트는 버리며(떠난 화면의 `_local` 이 다음 화면에 흘러들지 않도록), 다음 화면 렌더가 오류 화면을 걷고 새 루트를 만듭니다. 엔진을 정리·재초기화하면 반납 표식도 거둬 첫 렌더 전 업데이트 큐는 종전과 같습니다. 오류 화면에서 브라우저 뒤로 가기로 돌아가도 화면이 다시 그려집니다(종전에는 오류 화면에 머묾). 7.0.0-beta 부터 있던 결함입니다 (template-engine.ts `releaseTemplateRoot`·`renderTemplate`·`updateTemplateData`·`destroyTemplate`, TemplateApp.ts `showRouteError`·`showInitError`, 회귀: `template-engine.releaseRoot.test.tsx`·`TemplateApp.unauthorized.test.ts`)
- 인증이 필요 없는 데이터 소스의 GET 요청이 값이 없는 파라미터를 문자열 `"undefined"`·`"null"` 로 보내던 문제. `page="{{query.page}}"` 를 쿼리 없이 열면 `?page=undefined` 가 나가 서버 검증이 422 로 거절했습니다. 값이 없는 파라미터는 싣지 않습니다(인증 요청 경로는 이미 빼고 있었습니다). 7.0.0-beta 부터 있던 결함입니다 (DataSourceManager.ts 일반 fetch 쿼리 생성, 회귀: `DataSourceManager.requestHygiene.test.ts`)
- 레이아웃이 `suppress` 로 처리한 데이터 소스 실패와, 비회원이라 보내지 않고 건너뛴 인증 필요 데이터 소스가 디버그 모드 콘솔에 오류로 남던 문제. 비회원 사용자 화면마다 `current_user`·`notification_unread_count`·`notifications` 의 「Auth required but not authenticated」 3건, 외부 서비스 연결 실패를 suppress 한 알림 템플릿 편집 창에서 2건이 찍혔습니다. 예정된 흐름이라 일반 로그로 남기고, 처리기가 없거나 화면에 알리는 실패는 종전대로 오류로 남깁니다. 7.0.0-beta 부터 있던 결함입니다 (DataSourceManager.ts `logFetchFailure`, 회귀: `DataSourceManager.requestHygiene.test.ts`)
- 같은 레이아웃을 쓰는 두 화면을 SPA 로 오가면 앞 화면의 폼 값이 뒤 화면에 섞이던 문제. 게시판 「수정」에서 이름을 고친 뒤 「등록」으로 가면(앱 이동·브라우저 뒤로 가기 모두) 숨은 영어 칸에 직전 게시판 이름이 보였고, 게시글 「수정」에서 「작성」으로 가면 제목을 입력하는 순간 이전 글의 `id` 가 폼에 되살아나 저장 요청에 실렸습니다. 레이아웃 이름이 같아 상태를 소유한 보존 루트의 내부 상태 초기화(engine-v1.72.1)가 발동하지 않았고, 레이아웃이 init 에서 `_local.form` 을 비워도 그 내부 상태가 병합 때 되살렸습니다. 같은 레이아웃이라도 라우트 경로가 바뀌면 같은 렌더 단계 초기화를 합니다(쿼리만 바뀌는 이동은 그대로). 경로가 바뀌기 전에 걸린 자동 바인딩 대기 값(debounce)은 새 화면에서 버리고, 새 화면의 initLocal 이 처음부터 적용되도록 적용 기록도 비웁니다. 보존 루트(engine-v1.24.8)부터 있던 결함입니다 (DynamicRenderer.tsx, TemplateApp.ts `handleRouteChange`, 회귀: `DynamicRenderer.sameLayoutRouteReset.test.tsx`·`TemplateApp.localeSwitch.test.ts`)
- 언어를 바꿔도 이미 받은 목록의 서버 문구가 이전 언어로 남던 문제(예: 마이페이지 「내 반응」의 반응 유형 이름). 탭을 열 때 받는 데이터 소스(`auto_fetch: false`)는 언어 전환 재진입이 다시 받지 않았습니다. 전환 직전에 데이터가 있던 그런 소스를 새 언어로 다시 받습니다. 재진입이 실패했거나 오류 화면에서 바꾼 경우에는 다시 받지 않습니다. 7.0.0-beta 부터 있던 결함입니다 (TemplateApp.ts `changeLocale`, 회귀: `TemplateApp.localeSwitch.test.ts`)
- 언어를 바꾸면 저장하지 않은 입력이 사라지던 문제(예: 관리자 페이지 작성 화면의 제목과 고른 첨부). 언어 전환 재진입이 레이아웃 init 과 데이터 소스 initLocal 을 다시 돌려 폼을 처음 상태로 되돌렸고, 화면을 새로 마운트해 업로더의 대기 파일도 잃었습니다. 언어 전환 재진입은 데이터 소스를 새 언어로 다시 받되 전환 직전 `_local` 로 그리고 initLocal 은 적용하지 않으며, 대기 파일은 위 인계 저장소로 넘깁니다. 전환 직전에 입력 대기(debounce) 중이던 값(본문 편집기 등)도 먼저 반영한 뒤 넘깁니다. 7.0.0-beta 부터 있던 결함입니다 (TemplateApp.ts `changeLocale`·`handleRouteChange`, 회귀: `TemplateApp.localeSwitch.test.ts`)
- 환경설정에서 다른 탭을 누른 직후 원래 탭으로 돌아와 칸을 고치면, 덮개가 설정 응답보다 먼저 걷혀 그 사이 입력이 늦게 온 설정 응답에 말없이 덮이던 문제(실측: 게시판 환경설정, 덮개 해제 3450ms, 설정 응답 4012ms). 탭 전환(`navigate` replace)이 겹치면 먼저 시작한 이동이 끝나면서 뒤 이동이 띄운 덮개와 대기 표시를 걷었고, 늦게 끝난 옛 이동의 응답이 새 탭의 폼(`initLocal`)을 다시 덮기도 했습니다. 데이터 소스마다 가장 최근에 다시 받기 시작한 이동의 응답이면서 지금 탭에서 쓰는 소스의 응답만 적용하고(화면 이동이 시작되면 진행 중이던 쿼리 갱신의 응답은 버립니다), 덮개와 대기 표시는 현재 화면 소스를 받는 이동이 모두 끝난 뒤 걷습니다. 탭 전환 쿼리 갱신 덮개(engine-v1.35.0)부터 있던 결함입니다 (TemplateApp.ts `updateQueryParams`·`isQueryUpdateLoadingCurrentSources`·`handleRouteChange`, 회귀: `TemplateApp.updateQueryParams.overlap.test.ts`)
- 로그인 회원의 언어(`users.language`)와 이 브라우저에 남은 화면 언어(`g7_locale`)가 다르면(다른 기기에서 언어를 바꾼 경우 등) 화면 문구는 브라우저 언어, 필수 언어 검증 문구와 확장 목록 이름은 회원 언어로 섞이던 문제. 로그인 상태면 부팅·새로고침 때 인증 확인 뒤 첫 렌더 전에 화면 언어를 회원 언어로 맞춥니다(사이트가 지원하지 않는 언어면 그대로). 같은 언어를 다시 골라도 로그인 회원의 언어를 저장해 둘이 다시 갈리지 않게 합니다. 비로그인은 종전대로 브라우저 언어입니다 (TemplateApp.ts `init`·`alignLocaleWithMemberLanguage`·`changeLocale`, 회귀: `TemplateApp.memberLocale.test.ts`)
- 회원 언어가 지금 화면 언어와 다른 회원이 로그인하면 로그인 직후 콘솔 오류가 수십 건 나던 문제(실측: 회원 언어 ja, 사용자 화면 로그인 → 홈에서 26건 — 「템플릿 엔진이 초기화되지 않았습니다」, `Unknown action handler: sirsoft-ecommerce.initPreferredCurrency` 등). 로그인 후처리가 회원 언어로 바꾸려고 엔진을 내렸다 올리는 동안 로그인 뒤 홈으로 가는 화면 전환이 함께 진행돼, 내려간 엔진에 데이터를 쓰고 핸들러가 다시 달리기 전의 디스패처로 init_actions 를 실행했습니다. 언어 전환은 진행 중인 화면 전환이 끝난 뒤 엔진을 내리고, 엔진이 내려가 있는 동안 시작한 화면 전환은 새 엔진과 핸들러가 준비된 뒤 진행합니다. 7.0.0-beta 부터 있던 경쟁입니다 (TemplateApp.ts `changeLocale`·`handleRouteChange`, 회귀: `TemplateApp.memberLocale.test.ts`)
- 화면 구동 자산을 불러오지 못했을 때 번역이 아직 없으면 안내 문구가 「주소 검색을(를) 불러오지 못했습니다.」처럼 괄호 조사로 나오던 문제. 대체 문구를 코어 한국어 문구와 같은 「{label} 불러오기에 실패했습니다.」로 바꿨습니다 (AssetFailureNotice.ts, 회귀: `AssetFailureNotice.test.ts`)
- 스켈레톤 전환 덮개의 상태 영역 이름이 화면 언어와 상관없이 「Loading...」 이고, 안쪽 스켈레톤 컴포넌트의 상태 영역과 겹쳐 두 번 읽히던 문제. 이름은 템플릿 번역(`nav.loading`)을 쓰고, 안쪽 컴포넌트가 상태 영역을 그리면 바깥 덮개는 역할과 이름을 갖지 않습니다 (TemplateApp.ts `renderSkeletonOverlay`, 회귀: `TemplateApp.skeletonOverlayA11y.test.ts`)

## [engine-v1.78.8] - 2026-10-09

### Added

- 레이아웃 편집기 [동작] 탭에서 값을 그대로 넘기는 부품(`rawValueEvents` 표식)의 칸 위에 「바뀐 값은 동작 값 칸에서 `{{$args[0]}}` 로 읽는다(`$event.target.value` 는 비어 있다)」 안내를 보입니다. 값이 첫 인자가 아닌 부품은 역량의 새 표식 `rawValueArgIndex`(칸 이름 → `$args` 위치)로 위치를 알립니다 — FilterGroup 은 `onChange(filterId, value)` 라 `{{$args[1]}}`. 문구는 `layout_editor.action.raw_value_hint`(ko/en/ja) (property-controls/ActionRecipeEditor.tsx, spec/specTypes.ts `rawValueArgIndex`, 회귀: `ActionRecipeEditor.rawValueHint.test.tsx`·`rawValueEventsMarked.test.ts`)

### Fixed

- 레이아웃 편집기 버전 기록 창의 문자 수 변화가 1 이어도 「(+1 chars)」로 나오던 문제. 부호가 붙은 글자(`+1`)는 수가 아니라 복수형을 고르지 못했습니다 — 절댓값을 `count` 로도 넘기고 en 사전에 `_one` 을 더했습니다. 같은 묶음에서 코어 편집기 en 사전의 「{count} unsaved edit(s)」 같은 `(s)` 표기 5곳을 복수형 기본 키와 단수형 `_one` 으로 나누고, `{count} lines`·`{count} cells` 등 5곳에 `_one` 을 더했습니다 (VersionHistoryModal.tsx, 회귀: `i18n/pluralDictionary.test.ts`)

## [engine-v1.78.7] - 2026-10-09

### Added

- 레이아웃 편집기 [동작] 탭에서 한 이벤트 칸에 기다렸다 실행하는 동작(debounce)과 바로 실행하는 동작이 섞이면 그 칸에 경고를 띄웁니다. 런타임은 바로 실행하는 동작을 돌리기 전에 대기 중인 디바운스를 모두 즉시 실행하므로(저장 직전 최신 입력 반영, engine-v1.20.0) 섞어 두면 디바운스 동작도 매 입력 실행됩니다 — 실행 의미는 바꾸지 않고 알리기만 합니다. 묶음 판정은 런타임과 같은 순서(`event` → `type`)입니다. 코드 편집기 검사에도 같은 경고(`mixed_debounce_flushed`)가 붙습니다 (property-controls/ActionRecipeEditor.tsx `hasMixedDebounce`, 회귀: `ActionRecipeEditor.mixedDebounce.test.tsx`)
- 편집기 확인·입력 대화상자 `useEditorDialog(t)` — `confirm({title, message, confirmLabel, cancelLabel, danger})`·`prompt({…, defaultValue})` 가 편집기 모달 스택 위에 role=alertdialog 창을 띄우고 약속(Promise)으로 답합니다. 이름=제목·설명=본문, 처음 초점(입력칸 / 위험 확인은 [취소] / 그 밖 [확인]), Tab 가두기, Esc·백드롭·[취소]=취소, 닫히면 연 요소로 초점 복귀. Provider 없이 단독 렌더되면 브라우저 기본 대화상자로 대체합니다. 모달 옵션에 `role`·`ariaDescribedBy` 추가, Provider 밖에서도 부를 수 있는 `useOptionalEditorModal()` (components/EditorDialog.tsx, EditorModalContext.tsx, 회귀: `EditorDialog.test.tsx`)
- 부품 역량 스펙 `rawValueEvents` — `events` 중 부품이 DOM 이벤트·`{ target }` 대신 값을 그대로 넘기는 칸 표식 (spec/specTypes.ts)

### Changed

- 레이아웃 편집기의 나가기·템플릿 전환·커스텀 자산 적용 토글·링크 경로 이동·초기화, 커스텀 자산 창의 미저장 버리기·삭제·이름변경, 버전 복원, 다국어 키 삭제(1건·일괄), 첨부 이미지 삭제가 브라우저 기본 `window.confirm`/`window.prompt` 대신 편집기 대화상자를 씁니다(11곳). 단추 이름이 동작을 말하고(「변경 사항 버리기」/「편집 계속」·「삭제」·「이름변경」·「복원」) 위험한 확인은 처음 초점이 [취소]입니다. 호출 쪽 처리기는 비동기가 되었고, 커스텀 자산 창의 Esc 는 대화상자가 떠 있으면 대화상자만 닫습니다 (LayoutEditorChrome.tsx, CustomAssetsModal.tsx, VersionHistoryModal.tsx, CustomTranslationManager.tsx, LayoutAttachmentManager.tsx, 회귀: `EditorDialog.test.tsx` 「편집기 소스에 window.confirm/prompt 0」·`CustomAssetsModal.test.tsx`)

### Fixed

- 레이아웃 편집기 [동작] 탭에서 값을 그대로 넘기는 부품(SearchableDropdown·TagSelect·IconSelect·FilterGroup·QuantitySelector·RichTextEditor)의 「값이 바뀌면」 칸에 붙인 동작이 저장은 되는데 실행되지 않던 문제. 탭이 그 칸을 `type: "change"` 로 적었고, 런타임 `type` 경로는 첫 인자가 DOM 이벤트·`{ target }` 일 때만 실행합니다. 역량 스펙에 `rawValueEvents: ["onChange"]` 표식이 있는 부품만 `event: "onChange"` 로 적어 `onChange(값)` 호출로 실행됩니다 — 표식은 onChange 를 사용자 조작 때만 부르는 부품에만 달았습니다(마운트·리렌더 때도 부르는 부품에 달면 그때마다 동작이 실행되기 때문). `{ target: { value } }` 로 부르는 PermissionTree·관리자 FileInput 은 종전 `type` 이 실행되므로 표식이 없습니다. 7.1.0 이전부터의 한계 (ActionRecipeEditor.tsx `eventKeysFor`, 회귀: `ActionRecipeEditor.runtimeEventForm.test.tsx`·`rawValueEventsMarked.test.ts`)
- 영어 화면에서 개수가 1이어도 「1 posts」「Total 1 items」처럼 복수형 문구가 나오던 문제. 번역 엔진에 복수형 선택이 없어 사전 문구 하나를 모든 수에 썼습니다. `$t:키|count=N`(·`G7Core.t(키, { count })`)의 `count` 가 숫자 표기이면 문구를 꺼낸 사전 로케일의 CLDR 범주(`Intl.PluralRules`)로 `키_{zero|one|two|few|many}` 를 먼저 찾고, 없거나 범주가 other 면 기본 키(= other 꼴)를 씁니다. 현재 로케일 사전에 기본 키가 있으면 그 사전 안에서만 고르고, 폴백(en) 사전으로 넘어가면 en 범주로 다시 고릅니다. `count` 가 없거나 수가 아니면(빈 값·`1,000`) 종전과 같습니다. 봇(SEO) 화면 평가기도 같은 규칙(ExpressionEvaluator `pluralVariant`). 7.0.x 부터의 한계이며 en 사전 72곳에 `_one` 변형을 더했습니다(ko·ja 는 범주가 other 뿐이라 그대로) (TranslationEngine.ts `getTranslation`·`lookupWithPlural`·`pluralCount`·`pluralCategory`, 회귀: `TranslationEngine.plural.test.ts`·`ExpressionEvaluatorTest` 복수형 2건)

## [engine-v1.78.6] - 2026-10-09

### Fixed

- 레이아웃 편집기 번들을 받지 못했을 때 뜨는 오류 화면의 제목(「레이아웃 편집기 로드 실패」)과 안내(「편집기를 불러오지 못했습니다 …」·「… 초기화하지 못했습니다 …」)가 화면 언어와 무관하게 한국어였던 문제(영어 화면에서도 버튼만 「Reload」). 문구를 엔진 공통 오류 화면과 같은 방식으로 번역 키(`core.errors.layout_editor_*`)가 풀리면 그 값을, 못 풀면 엔진 내장 문구를 `<html lang>` 으로 고릅니다 (template-engine.ts `loadLayoutEditorBundle`·편집기 진입 분기, ErrorDisplay.ts 내장 문구, 회귀: `loadLayoutEditorBundle.test.ts`·`ErrorDisplay.locale.test.ts`)

## [engine-v1.78.5] - 2026-10-09

### Fixed

- 권한이 좁은 운영자가 관리자 화면을 열면 화면 공통 데이터소스(알림·대시보드 위젯 등) 여러 개가 403 으로 실패하면서 시스템 기본 처리가 같은 「해당 권한이 없습니다.」 토스트를 한 화면에 13장까지 쌓던 문제. 같은 종류·같은 문구의 토스트가 3초 안에 이미 쌓였으면 새로 쌓지 않습니다. 문구가 다르거나 시간이 지나면 종전대로 쌓입니다 (ActionDispatcher.ts `handleToast`·`TOAST_DEDUPE_WINDOW_MS`, 회귀: `ActionDispatcher.toastDedupe.test.ts`)
- 권한 없는 화면·없는 화면을 열 때 뜨는 엔진 공통 오류 화면의 제목(「페이지 로딩 실패」·「초기화 실패」)과 「새로고침」 버튼이 화면 언어와 무관하게 한국어였고, 본문이 개발자용 원문(「Failed to fetch layout: 403 Forbidden」)이던 문제. 레이아웃 403·404 는 사람이 읽는 안내(「이 화면을 볼 권한이 없습니다.」)를 싣고, 문구는 번역 키(`core.errors.*`)가 풀리면 그 값을, 못 풀면(번역 파일 실패가 원인일 수 있다) 엔진 내장 문구를 `<html lang>` 으로 고릅니다. 서버가 준 사유(필요 권한)는 상세 줄에 그대로 남고, 아이콘은 꾸밈으로 숨깁니다 (ErrorDisplay.ts `text`, TemplateApp.ts 오류 화면, 회귀: `ErrorDisplay.locale.test.ts`)

## [engine-v1.78.4] - 2026-10-09

### Fixed

- 레이아웃 편집기 요소 속성 창 [동작] 탭이 `event` 로 적힌 동작을 그 이벤트 칸에 보여 주지 않던 문제. 탭은 동작의 `type` 만 보고 이벤트를 나눴는데, 런타임은 `event` 를 먼저 보고 `type` 은 그다음에 본다. 그래서 기본 제공 화면이 쓰는 `event: "onSearch"`(활동 로그 행위자 검색 등)·`event: "onChange"`·`event: "onPageChange"`·`event: "onItemClick"` 동작이 탭에서 빠졌고(「검색어를 입력하면」이 빈 칸으로 보임), `type` 이 없는 `event` 동작은 「클릭하면」 칸에 잘못 섞였습니다. 탭이 런타임과 같은 순서(`event` → `type` → 둘 다 없으면 클릭)로 나누고, 이미 `event` 로 적힌 동작에는 `type` 을 덧붙이지 않습니다. 7.1.0 개발 중 결함이며 릴리스에는 포함되지 않았습니다 (property-controls/ActionRecipeEditor.tsx `belongsToEvent`, 회귀: `ActionRecipeEditor.test.tsx`)
- [동작] 탭에서 「검색어를 입력하면」 같은 컴포넌트 콜백 칸에 붙인 동작이 저장은 되는데 화면에서 실행되지 않던 문제. 탭이 새 동작을 `type: "search"` 로 적었고, 런타임의 `type` 경로는 콜백 첫 인자가 DOM 이벤트나 `{ target }` 모양일 때만 실행하므로 검색어(문자열)·페이지 번호처럼 값을 그대로 넘기는 콜백에서는 아무 일도 일어나지 않았습니다(예외·경고 없음). DOM 이벤트로 매핑되지 않는 칸(`onSearch`·`onPageChange`·`onItemClick`·`onTabChange` 등)의 새 동작은 기본 제공 화면과 같은 `event` 표기로 적어 `$args` 와 함께 실행됩니다. 클릭·값 바뀜 같은 DOM 이벤트 칸은 종전대로 `type` 입니다 (ActionRecipeEditor.tsx `eventKeysFor`, 회귀: `ActionRecipeEditor.runtimeEventForm.test.tsx` — 편집기 출력을 실제 `ActionDispatcher.bindActionsToProps` 에 묶어 원시값 콜백 호출)

## [engine-v1.78.3] - 2026-10-09

### Fixed

- 레이아웃 편집기에서 콘텐츠 언어를 바꿔도 식으로 고르는 문구(`{{조건 ? '$t:a' : '$t:b'}}` — 창 아래 [삭제] 버튼, 상태 배지 「현재 활성」 등)만 표본 언어(한국어)로 남던 문제. 편집 대상 표본 전역(`sampleGlobal`)의 `$locale` 이 미리보기 렌더 맥락 최상위로 올라가, 편집 모드의 `$locale` 자동 주입(콘텐츠 언어)을 막았습니다. 미리보기의 `$locale` 은 이제 콘텐츠 언어입니다 (sample-data/dollarGlobals.ts `previewDollarGlobals`, PreviewCanvas.tsx, 회귀: `previewDollarGlobals.test.ts`)
- 같은 창 id(`delete_confirm_modal`·`privacy_run_modal`·`identity_policy_form_modal` 등)를 여러 확장이 따로 쓰면, 창 편집의 「화면 상태」 고르개에 다른 확장의 창 상태가 같은 이름으로 겹쳐 보이고 먼저 병합된 확장의 표본이 이 화면의 창에 적용되던 문제. 로더가 상태 묶음마다 출처(`__source`)를 남기고, 창 편집은 창을 연 화면(호스트 레이아웃)의 주인 확장 묶음을 우선합니다 — 확장 레이아웃(`{확장}.{이름}`)은 그 확장 묶음, 템플릿 레이아웃은 템플릿 묶음. 주인이 낸 묶음이 없으면 종전처럼 매칭된 묶음을 모두 씁니다 (editorSpecLoader.ts `mergeStates`, utils/matchStateScope.ts `matchStateItems` 의 `hostLayoutName`, LayoutEditorChrome.tsx, 회귀: `matchStateScope.test.ts`·`editorSpecLoader.stateSource.test.ts`)
- 속성 편집 창의 접근 가능한 이름(aria-label)이 「속성 편집: {name}」 자리표시 원문이던 문제. 창을 여는 쪽이 이름 인자 없이 번역 키를 풀었습니다. 제목과 같은 요소 이름(편집 역량 이름 → 컴포넌트 이름 → 「요소」)을 끼웁니다 (utils/propertyModalAriaLabel.ts, EditorCanvasOverlay.tsx, 회귀: `propertyModalAriaLabel.test.ts`)

## [engine-v1.78.2] - 2026-10-09

### Fixed

- 토큰이 만료된 채 비회원도 쓸 수 있는 화면(게시판 글쓰기 등)을 열면, 로그인 화면으로 옮겨지기 직전 「요청을 보내지 못했습니다. 네트워크 연결을 확인…」 토스트가 뜨던 문제. 시스템 기본 401 처리(`navigate {{auth.loginPath}}`)의 `auth` 를 싣는 실행 문맥이 없어 경로가 빈 값으로 풀렸고, 빈 경로 이동의 TypeError 가 「네트워크 실패」 로 분류돼 기본 오류 토스트가 네트워크 안내를 띄웠습니다. 오류 처리 문맥에 `auth.loginPath`(템플릿의 로그인 화면 + 현재 주소를 복귀 경로로)를 싣고, 빈 경로 이동은 건너뜁니다 (ActionDispatcher.ts `setLoginPathResolver`·`buildErrorAuthContext`, TemplateApp.ts `bindLoginPathResolver`, 회귀: `ActionDispatcher.defaultUnauthorizedHandler.test.ts`)
- 세션 만료로 로그인 화면으로 옮기는 중(ApiClient 401 → `window.location.href`)에도 같은 401 로 실패한 데이터 소스·액션의 오류 처리가 떠날 화면에서 돌던 문제. 이동을 시작하기 직전에 이탈 가드를 켜(`markDocumentLeaving`) 오류 처리(토스트·이동)를 건너뜁니다 (networkResilience.ts, ErrorHandlingResolver.ts `execute`, ActionDispatcher.ts 오류 경로)

## [engine-v1.78.1] - 2026-10-09

### Added

- `AuthConfig.guestOnlyPaths` — 로그인 이동 시 복귀 경로로 싣지 않을 로그인 전용 화면 경로. 기본값은 관리자 `/admin/login`·`/admin/forgot-password`·`/admin/reset-password`, 사용자 `/login`·`/register`·`/forgot-password`·`/reset-password` 이며 `loginPath` 는 항상 포함됩니다. 다른 경로를 쓰는 템플릿은 `AuthManager.updateConfig(type, { guestOnlyPaths })` 로 바꿉니다 (AuthManager.ts)

### Fixed

- 세션이 끊긴 채 로그인 화면 자체(`/login`, `/admin/login`)를 열면 데이터 소스 401 이 로그인 이동을 일으키면서 로그인 화면 자신을 복귀 경로(`?redirect=/login`)로 실어, 로그인(비밀번호 변경 단계 포함)을 마친 뒤 다시 로그인 폼에 떨어지던 문제. 로그인·가입·비밀번호 찾기·재설정 화면은 복귀 경로로 싣지 않고, 로그인 화면이 이미 복귀 경로를 갖고 있으면(`/login?redirect=/mypage`) 그 경로를 이어 싣습니다 (AuthManager.ts `getLoginRedirectUrl`, 회귀: `AuthManager.test.ts`)
- 언어를 바꾸거나 저장해 둔 언어로 시작해도 `<html lang>` 이 서버가 처음 찍은 언어로 남던 문제. 시작할 때와 `changeLocale()` 때 앱 로케일로 맞춥니다(밑줄 로케일은 하이픈으로) (TemplateApp.ts `syncDocumentLang`, 회귀: `TemplateApp.documentLang.test.ts`)

## [engine-v1.78.0] - 2026-10-06

### Added

- 방문자 동의 런타임(코어 소유)을 추가했습니다. 사용자 템플릿 부팅 때 인증 확인이 끝난 뒤 `/api/consent` 를 조회해 전역 상태 `_global.consent`(`contractVersion`·`status`·`categories`·`needsRenewal`·`policyVersion`)를 채우고, 값이 바뀔 때만 컴포넌트 이벤트 `consent:changed` 를 냅니다. 로그인·로그아웃마다 세대를 올려 `unknown` 으로 비운 뒤 다시 조회하며(동의 관리 확장이 없는 사이트의 `none` 은 비우지 않고 다시 조회만 합니다), 이전 세대에서 출발한 응답은 버립니다. 같은 세대의 겹친 조회는 요청 하나를 공유하고, 조회 실패·형식 오류·모르는 계약 버전은 `unknown` 입니다. 관리자 템플릿에서는 만들지 않습니다.
- 내장 액션 핸들러 `refreshConsent` 를 추가했습니다. 동의를 저장한 화면이 성공 뒤에 부르면 런타임이 다시 조회하고, `consent:changed` 리스너가 끝날 때까지(최대 3초) 기다린 뒤 끝나므로 같은 시퀀스의 다음 동작은 동기화 이후에 실행됩니다. 리스너 하나가 끝나지 않아도 3초 뒤에는 진행해, 다음 조회와 판정 대기가 함께 멈추지 않습니다. 레이아웃 편집기 액션 목록에도 「방문자 동의 상태 다시 읽기」로 올렸습니다.
- `G7Core.consent` 파사드(`getSnapshot()`·`refresh()`·`subscribe(listener)` — `subscribe` 는 해제 함수 반환)를 추가했습니다.
- 다른 확장이 읽는 공개 전역 상태의 소유자·모양을 조회하는 `G7Core.stateContracts`(`get(name)`·`list()`·`ownerOf(name)`, 읽기 전용)를 추가했습니다. 이름은 선언된 계약에서만 찾으며 `constructor` 같은 객체 기본 속성 이름은 계약으로 보지 않습니다.
- `AuthManager.off(event, handler)` 와 현재 인증 상태 사본을 돌려주는 `AuthManager.getState()` 를 추가했습니다. 확장 번들은 최초 인증 확인 뒤에 실리므로 최초 상태는 이벤트가 아니라 `getState()` 로 읽습니다. 돌려주는 사용자 정보도 사본이라 고쳐도 내부 상태는 바뀌지 않습니다.

### Changed

- 방문자 통계 트래커의 동의 판정 출처를 코어 동의 런타임으로 바꿨습니다. 자체 조회(`/api/analytics/consent`)와 `g7:analytics-permission-changed` 이벤트 구독을 없앴고, 로그인·로그아웃 직후처럼 판정이 다시 대기로 돌아가면 그 사이의 비콘도 들고 있다가 새 판정으로 보내거나 버립니다(로그인 직후 화면의 페이지뷰 보존).

### Fixed

- `G7Core.state.subscribe()` 가 해제 함수 대신 `undefined` 를 돌려줘, 반환값을 해제 함수로 쓰던 화면(상품 카드·관리자 사이드바·본인인증 실행기)이 떠날 때마다 전역 상태 리스너를 남기던 문제를 고쳤습니다(실측: 상품 목록 왕복 20회에 29 → 281). `TemplateApp.onGlobalStateChange()` 가 해제 함수를 돌려줍니다. 도입 때부터(7.0.0-beta.1) 있던 결함입니다.
- `AuthManager.on()` 이 해제 수단을 돌려주지 않던 문제와, 토큰이 사라지거나 인증 확인이 실패해 비인증이 되어도 `authStateChange` 를 내지 않던 문제를 고쳤습니다. 이제 `on()` 은 해제 함수를 돌려주고, 인증 상태에서 비인증으로 바뀔 때 한 번 발행합니다(로그아웃은 종전처럼 한 번만). 이 발행을 받은 구독자가 예외를 던져도 인증 확인은 종전처럼 `false` 로 끝납니다. 도입 때부터(7.0.0-beta.1) 있던 결함입니다.

## [engine-v1.77.2] - 2026-10-05

### Fixed

- 입력칸을 고친 뒤 저장하지 않고 탭을 오가면(데이터 소스 `initLocal` + `refetchOnMount`, 예: 관리자 환경설정) 칸은 서버값으로 돌아오는데 「저장하지 않은 변경이 있습니다」 표시와 저장 버튼 활성만 남던 문제. 같은 데이터를 다른 렌더러가 먼저 적용하면 폼을 가진 렌더러는 정리(prune) 경로를 타는데, 이 경로가 데이터 키만 지우고 자동바인딩이 남긴 `hasChanges: true` 는 그대로 둬서 저장소 B 의 false 를 덮었습니다. engine-v1.54.7(정리 경로 도입)부터 있던 결함이며 7.0.x 릴리스에는 포함되지 않았습니다
- 게시판·이커머스 설정의 알림 설정 탭에서 채널을 바꾼 뒤(저장 전) 알림 하나를 켜고 끄면, 채널 변경은 화면에 남아 있는데 저장 버튼이 꺼져 저장할 수 없던 문제. 적용 경로가 폼과 무관한 데이터(알림 목록 페이지 정보)가 와도 `hasChanges` 를 무조건 false 로 만들었고, 위 정리 경로의 잔존이 이를 일부만 가리고 있었습니다

### Changed

- `_localInit` 의 「변경 있음」(`hasChanges`) 초기화 범위: 적용·정리·대기 상태 사전 동기화 모두, 들어온 데이터가 **마운트된 변경 추적 폼(`data-key` + `data-track-changes`)의 dataKey 첫 키**를 담을 때만 초기화합니다. 변경 추적 폼이 없는 화면은 종전대로 항상 초기화합니다. 폼 dataKey 등록은 `localInitSlot.ts` 의 `registerTrackChangesRoot` / 판정은 `shouldResetHasChanges` (DynamicRenderer.tsx `_localInit` 처리, 회귀: `DynamicRenderer.localInitPruneHasChanges.test.tsx`, 트러블슈팅 state-global initLocal 사례 8)

## [engine-v1.77.1] - 2026-10-05

### Fixed

- 컴포넌트가 액션 콜백을 이벤트 없이 부르면(관리자 모달의 Escape → `onClose()`) 핸들러가 `event.type`·`preventDefault()` 를 읽다 TypeError 로 거부돼 액션이 실행되지 않던 문제. 모달이 Escape 로 닫히지 않고 콘솔에 오류가 남았습니다. 인자가 없으면 액션 type 의 대체 이벤트(대상 없음)로 실행합니다 — 인자가 있는 호출은 그대로입니다. 2025-12-19(로거 도입)부터 있던 결함입니다 (ActionDispatcher.ts `createHandler`, 회귀: `ActionDispatcher.eventlessHandler.test.ts`)

## [engine-v1.77.0] - 2026-10-05

### Added

- 로그인 결과에 「비밀번호 변경 단계」 형태를 추가했습니다. 비밀번호가 만료됐거나 관리자가 정해 준 비밀번호면 서버가 로그인·2단계 인증 확인에 토큰 대신 변경 단계(`password_change_required: true` + `challenge_id`·`reason`·`can_postpone`·`postpone_days`·`expired_at`·`expires_at`)를 돌려줍니다. `LoginResult` 에 `{ status: 'password_change_required'; challenge: PasswordChangeChallenge }` 가 생기고, 이 형태에서는 토큰을 저장하지 않습니다 (AuthManager.ts `resolveLoginPayload`)
- `AuthManager.completePasswordChange(type, { challengeId, password, passwordConfirmation })`·`postponePasswordChange(type, { challengeId })` 와 엔드포인트 설정 `passwordChangeEndpoint`·`passwordChangePostponeEndpoint`(관리자 `/auth/admin/login/password-change[/postpone]`, 사용자 `/auth/login/password-change[/postpone]`) (AuthManager.ts)
- 액션 핸들러 `loginPasswordChange`(body `challenge_id`·`password`·`password_confirmation`)·`loginPasswordChangePostpone`(body `challenge_id`) — 성공하면 `{ user, password_change_required: false, ...서버 안내 필드(dormancy_restored·postponed_until 등) }` — 안내 필드는 engine-v1.76.0 의 `LoginResult.extras` 와 같은 방식으로 서버가 실었을 때만 있습니다. 마크업 태그 `<login-password-change>`·`<login-password-change-postpone>`, 레이아웃 편집기 「기타」 분류에도 등록 (ActionDispatcher.ts·ActionHandlerManifest·coreActionRecipes)
- `login`·`loginTwoFactor` 응답에 `password_change_required` 를 싣습니다 — 변경 단계면 `true` 와 단계 정보(`user: null`), 아니면 `false`

### Changed

- `AuthManager.completeTwoFactorSession()`(engine-v1.76.0)이 인증번호가 맞아도 비밀번호 변경 단계를 돌려줄 수 있습니다 — 결과 타입 `TwoFactorSession` 이 `status` 로 가르는 두 형태(`authenticated` 의 `user`·`extras` / `password_change_required` 의 `challenge`)가 됐습니다. 공개 API `completeTwoFactor()` 는 종전대로 사용자를 돌려주며, 비밀번호 변경 단계가 오면 세션을 열지 않고 오류를 던집니다 — 그 단계를 처리하려면 `completeTwoFactorSession()` 을 씁니다 (AuthManager.ts)
- **템플릿 제작자 조치**: 로그인 화면이 `navigate if="{{!response.two_factor_required}}"` 처럼 「2단계 인증이 아니면 로그인 성공」으로 판정하면 변경 단계 응답(`user: null`, 토큰 없음)을 성공으로 오판해 이동합니다. `login`·`loginTwoFactor` 성공 분기에서 `response.password_change_required` 를 먼저 보고 변경 단계 화면으로 바꾸고, 그 단계의 제출은 `loginPasswordChange`(연기 허용 시 `loginPasswordChangePostpone`)로 보냅니다. 세 단계의 `if` 는 상호배타로 둡니다 — 작성 규칙은 `docs/frontend/auth-system.md` 「비밀번호 변경 요구 로그인」

## [engine-v1.76.0] - 2026-10-05

### Added

- `G7Core.AuthManager` 의 로그인 결과(`LoginResult`)에 서버가 함께 보낸 안내 필드를 담는 `extras`(예 `dormancy_restored`)를 더했습니다. 서버가 싣지 않으면 키 자체가 없어 종전 결과 모양은 그대로입니다.
- 2단계 인증 확인 뒤 세션을 마무리하고 사용자와 안내 필드를 함께 돌려주는 `AuthManager.completeTwoFactorSession()` 과 그 결과 타입(`TwoFactorSession`, `LoginExtras`)을 공개했습니다. 기존 `completeTwoFactor()` 는 같은 사용자 값을 그대로 돌려줍니다.

### Fixed

- 휴면 회원이 로그인해 계정이 풀려도 로그인 화면(사용자·관리자)의 「휴면 상태가 해제되었습니다」 안내가 한 번도 뜨지 않던 문제를 고쳤습니다. 서버는 해제된 로그인에만 `dormancy_restored: true` 를 싣는데, `AuthManager.login()` 이 응답에서 사용자만 골라 돌려주고 `login`·`loginTwoFactor` 핸들러가 `{ user, two_factor_required }` 만 만들어 레이아웃의 `<toast if="{{response.dormancy_restored}}">` 에 닿지 않았습니다. 세션을 연 응답에서 토큰·사용자·2단계 표지를 뺀 나머지 필드를 `LoginResult.extras` 로 넘기고(서버가 실었을 때만 키가 있음), 핸들러가 그것을 `response` 에 펼칩니다. 토큰은 ApiClient 가 보관하므로 `response` 로 흘려보내지 않습니다. 2단계 인증 완료는 공개 API `completeTwoFactor()`(사용자만 반환)를 그대로 두고 `completeTwoFactorSession()` 을 새로 두어 핸들러가 씁니다. 회귀 잠금: `ActionDispatcher.loginServerFlags.test.ts` (AuthManager.ts, ActionDispatcher.ts, auth/index.ts)
- 레이아웃 편집기 「커스텀 자산」 창에서 새 파일 경로를 적고 본문을 치면 글자가 지워지며 마지막 한 글자만 남고, 그대로 저장하면 1바이트 파일이 생기던 문제를 고쳤습니다(파일별 버퍼를 도입한 engine-v1.71.0 부터). 본문 칸이 고른 파일의 버퍼만 읽어 새 파일에서는 늘 빈 값을 그렸습니다. 새 파일 본문은 경로와 따로 두는 전용 버퍼(`NEW_FILE_BUFFER_KEY`)에 담아, 경로보다 본문을 먼저 써도 입력이 남고 경로를 나중에 고쳐도 본문이 따라가며, 저장에 성공하면 그 경로의 버퍼로 옮깁니다. 저장하지 않은 새 파일 본문은 미저장 개수와 대상 전환·닫기 확인에 함께 잡히고 본문 검색에서는 빠집니다. 회귀 잠금: `CustomAssetsModal.test.tsx` 3건 (CustomAssetsModal.tsx)
- 모듈이나 플러그인이 자기 editor-spec `componentPalette` 에 등재한 컴포넌트(`{확장식별자}.{이름}`, 예 Hello 모듈의 `MemoCard`)가 레이아웃 편집기 「요소 추가」 창에 한 번도 나오지 않던 문제를 고쳤습니다(확장 팔레트 등재를 처음 도입한 engine-v1.67.0 부터). 팔레트 목록의 원천이 편집 대상 템플릿 `components.json` 하나라 `resolveCategories` 가 그룹의 확장 이름을 매니페스트에서 찾지 못해 버렸고, 놓을 자리(`nesting`)도 템플릿이 자기 이름으로만 써 루트(`draggable`)와 컨테이너(`accepts`) 필터가 다시 걸렀습니다. 셸이 병합 스펙에서 팔레트에 등재된 확장 이름을 모아 그 확장의 `components.json` 만 받아 등록 이름으로 바꿔 매니페스트에 더하고(템플릿이 `overrides` 로 대체했으면 대체본 메타), 스펙 로더가 병합 뒤 확장 컴포넌트에 템플릿이 `Div` 를 받는 자리(끌어 놓기 목록·`Div` 를 받는 컨테이너)를 함께 줍니다. 템플릿이 그 이름을 어느 컨테이너 `accepts` 에 직접 적었으면 그 선언을 따릅니다. 등재한 확장이 없으면 요청도 없습니다. 회귀 잠금: `extensionPaletteComponents.test.tsx` 13건(번들 실물 Hello 모듈 + 관리자 기본 템플릿 포함) (extensionPaletteComponents.ts, editorSpecLoader.ts, LayoutEditorChrome.tsx)
- 「커스텀 자산」 창을 Esc 나 바깥(백드롭) 클릭으로 닫으면 「저장하지 않은 편집 N건」 확인 없이 닫혀 쓰던 본문이 사라지던 문제를 고쳤습니다. 편집기 모달 루트가 Esc 를 캡처 단계에서 가로채 창을 바로 닫아, 창 자신의 Esc 처리(`handleClose` → 확인)까지 키가 닿지 않았습니다. 창을 `closeOnEscape: false` 로 열어 Esc 는 창 자신의 처리가 받고, 백드롭 클릭은 편집기 모달의 새 선택지 `onRequestClose`(백드롭 클릭을 바로 닫지 않고 호출자에게 맡김)로 창이 등록한 같은 처리에 넘깁니다. 편집이 없으면 바로 닫혀 페이지 설정 창과 같고, 있으면 확인을 거칩니다. 같은 창의 문구 3건(`custom_assets.binary_hint`·`discard_confirm`·`no_match`)이 서버 형식 자리(`:count`)를 써 화면에 자리 이름이 그대로 보이던 것도 엔진 번역기 형식(`{count}`)으로 바꿨습니다(ko·en·ja 팩). 회귀 잠금: `CustomAssetsModal.test.tsx` 「커스텀 자산 창의 미저장 보호」 3건·「편집기 문구 치환 자리 형식」 1건 (LayoutEditorChrome.tsx, EditorModalContext.tsx, CustomAssetsModal.tsx)
- 레이아웃 편집기 미리보기의 본문 편집기(CKEditor)가 임시 입력창으로 바뀌던 문제를 고쳤습니다. 미리보기의 레이아웃 스크립트 주입이 런타임과 달리 자산 주소 방식(`convertToCurrentMode`)을 거치지 않아 확장자 없는 방식 사이트에서 404 가 났고, 다른 로더(편집기 플러그인의 자체 로더)가 다른 id 로 먼저 실은 같은 스크립트를 알아보지 못해 한 번 더 실어 UMD 가 두 번 실행됐습니다. 이제 바꾼 주소로 싣고, 이미 실린 태그는 id 와 주소(두 형태)로 찾습니다. 회귀 잠금: `PreviewCanvas.scriptGate.test.tsx` (PreviewCanvas.tsx)
- 레이아웃 편집기 창 편집에서 창을 연 화면의 값(`$parent._local`)을 읽는 창이 상태 표본을 넣어도 빈 채로 그려지던 문제를 고쳤습니다. 런타임은 창에 창을 연 레이아웃의 데이터 맥락을 `parentDataContext` 로 넘기는데, 미리보기는 창 노드를 루트 형제로 덧붙여 그리면서 이 맥락을 넘기지 않았습니다. 이제 창 노드에 런타임 openModal 과 같은 모양(`_local`, `_global`, 호스트 레이아웃의 `computed` 정의로 계산한 `_computed`)을 `$parent` 로 넘깁니다. 회귀 잠금: `modalEditParentContext.test.ts`, `PreviewCanvas.modalParentContext.test.tsx` (PreviewCanvas.tsx, modalEditParentContext.ts)
## [engine-v1.75.3] - 2026-10-04

> 요청 Host·외부 주소를 믿던 자리를 닫은 버전이다. 모두 도입 때부터 있던 잠재 결함이며(창 열기 engine-v1.40 계열 2026-03, 전역 헤더 engine-v1.16.0, 본인인증 재요청·폴백 2026-04) 상태 저장소·렌더 사이클은 건드리지 않는다.

### Security

- `openWindow` 가 외부 주소 새 창을 열 때 그 창이 이 창(`window.opener`)을 조작할 수 있던 문제를 고쳤습니다(역방향 탭내빙). 같은 출처 경로는 종전처럼 바로 열고, 외부 주소는 https 만 빈 창을 연 뒤 `opener` 를 끊고 싣습니다. 외부 http 주소는 열지 않습니다 (ActionDispatcher.ts `handleOpenWindow`)
- 레이아웃 전역 헤더(`globalHeaders` — 비회원 주문 조회 토큰·비밀글 열람 토큰 등)가 패턴만 맞으면 교차 출처 요청에도 실리던 문제를 고쳤습니다. 같은 출처 요청에만 싣습니다 — Bearer 토큰과 같은 판정(`isSameOriginRequestUrl`)입니다 (ActionDispatcher.ts·DataSourceManager.ts `getMatchingGlobalHeaders`)
- 본인인증(428) 뒤 원 요청을 다시 보낼 때 재요청 주소의 출처를 확인하지 않아, 그 주소가 다른 출처면 원 요청의 인증 헤더와 검증 토큰이 그쪽으로 갈 수 있던 문제를 고쳤습니다. 같은 출처가 아니면 재요청하지 않습니다(서버도 재요청 주소를 경로로만 내려줍니다) (identity/IdentityGuardInterceptor.ts `handle`)

### Fixed

- 본인인증 실행기를 등록하지 않은 템플릿에서 인증 화면으로 넘어갈 때 복귀 주소를 `?return=<절대 주소>` 로 넘겨, 인증 화면(`query.return_url`)이 읽지 못하고 기본 화면으로 돌아가던 문제를 고쳤습니다. `return_url=<현재 경로>` 로 넘깁니다 (identity/IdentityGuardInterceptor.ts `defaultLauncher`)

회귀 잠금: `ActionDispatcher.hostTrust.test.ts`·`IdentityGuardInterceptor.hostTrust.test.ts` (수정 전 6 failed → 수정 후 통과)

## [engine-v1.75.2] - 2026-10-02

### Fixed

- 같은 동작 순서(`sequence`, API 성공 분기) 안에서 창을 닫고 바로 다른 창을 열면 방금 닫은 창이 다시 나타나던 문제를 고쳤습니다. `closeModal`·`openModal` 이 순서 시작 시점에 복사해 둔 `_global.modalStack` 을 읽어, 닫기는 `[]` 를 쓰고 열기는 낡은 `[A]` 에 쌓아 `[A, B]` 를 썼습니다(관리자 확장 목록의 강제 활성 창 → 「언어팩 다시 켜기」 창 실측). 두 핸들러가 `G7Core.state.get()` 의 최신 스택을 읽습니다(`ActionDispatcher::latestModalStack()`). 문맥에 전역 사본이 없는 호출(액션 문맥 없이 `G7Core.dispatch()` 를 부른 확장 JS)은 종전대로 빈 스택에서 시작합니다.
- `G7Core.modal.isOpen()`·`getStack()` 이 실제 화면에서 늘 `false`·`[]` 를 돌려주던 문제를 고쳤습니다. `G7Core.state.get()` 은 `_global` 의 내용물을 바로 돌려주는데 두 함수는 `state._global.modalStack` 을 읽었습니다.
- 레이아웃 편집기 미리보기에서 컴포넌트가 셀 렌더 함수로 직접 그리는 자식(CardGrid·DataGrid 셀, 확장 행, component_layout)이 미리보기 기기 폭 대신 브라우저 창 폭으로 `responsive` 분기를 고르고, `$t:defer:` 를 호스트 언어로 번역하고, 액션을 호스트 dispatcher 에 편집 모드에서도 바인딩하던 문제를 고쳤습니다(공개 이슈 #141). 미리보기는 iframe 이 아니라 같은 문서의 div 라 미리보기 값은 React Context·prop 으로만 전달되는데, 셀 렌더 함수는 Context 를 못 읽어 전역 싱글톤(창 폭)·호스트 상태를 읽었습니다 — `renderItemChildren` 반응형 지원 도입 이후 줄곧 있던 결함이며 7.0.11 에서 제보됐습니다. DynamicRenderer 가 자기 렌더 환경(폭·번역 컨텍스트·엔진·dispatcher·레지스트리·편집 모드)을 안정 ref 로 `__componentContext.renderEnvRef` 에 노출하고(identity 불변이라 deps 재계산 없음), 셀 렌더 함수·`G7Core.renderItemChildren`·`renderComponentLayout`(4번째 인자 신설)·`renderExpandContent` 는 「명시 옵션 > 렌더 환경 > 호스트 값」 순으로 고릅니다. 편집 모드면 셀 액션을 바인딩하지 않습니다(DynamicRenderer 와 같은 규약). 슬롯 등록에는 `getRenderEnv`·`componentPath` 가 실려 SlotContainer 가 등록 렌더러의 환경과 원본 편집 경로로 그립니다. 편집기 밖에서는 렌더 환경이 곧 호스트 값이라 동작이 같습니다. 회귀 잠금: `ResponsiveOverride.renderPathParity.test.tsx`(제보자 요청 두 경로 패리티)·`troubleshooting-render-path-environment.test.ts` (RenderEnvironment.ts, RenderHelpers.ts, G7CoreGlobals.ts, DynamicRenderer.tsx, SlotContext.tsx)
- 레이아웃 편집기 미리보기에서 CSS 폭 `@media` 와 `vw` 가 브라우저 창 폭으로 판정돼, 창 1440 에서 모바일 미리보기를 골라도 `md:` 규칙이 켜지고 창 700 에서 데스크톱 미리보기를 골라도 손으로 쓴 `max-width` 규칙이 표를 숨기던 문제를 고쳤습니다(공개#141). 편집기 생존 동안 문서의 스타일시트를 훑어 폭 `@media` 블록을 원본(선택자 끝 `:where(:not(.g7le-preview-frame *))` 가드 — 프레임 밖 전용) + 바로 뒤 `@container g7le-preview` 복제본으로 나누고, `vw` 규칙은 프레임 폭 변수(`--g7le-vw`) 복제본을 만듭니다. 선택자 이름이 아니라 조건식만 보므로 CSS 제작 도구와 무관하며, 같은 인덱스에 넣어 캐스케이드 순서·`@layer` 소속·우선순위가 그대로입니다. rem/em 조건은 `@media` 기준 px 로 바꿉니다. 새 `<style>`·`<link>`·CSS-in-JS 규칙도 감시해 처리하고, 언마운트 때 원문 그대로 되돌립니다. 미리보기 프레임 테두리는 `box-shadow` 로 바꿔 내용 폭이 기기 폭과 같아졌습니다(종전 390 → 389). 계측은 `window.__g7lePreviewMediaIsolation`. 소유 노드에 `data-g7le-no-media-isolation` 을 단 시트는 건너뜁니다 (previewMediaIsolation/*, usePreviewMediaIsolation.ts, PreviewCanvas.tsx, LayoutEditorChrome.tsx)
- 레이아웃 편집기 스타일 탭의 분기 판정(`resolveBranchSeparationMode`)이 폭을 넘겨받지 못하면 브라우저 창 폭으로 폴백하던 것을 사용자 지정 기본 폭(`DEFAULT_PREVIEW_CUSTOM_WIDTH` 1024)·기기 기본 폭으로 바꿨습니다(공개#141). 유일한 호출부는 늘 폭을 넘겨 화면 동작은 같습니다 (styleScope.ts, deviceList.ts, LayoutEditorContext.tsx)

## [engine-v1.75.1] - 2026-10-01

### Fixed

- 확장자를 가로채는 서버에서 정적 게시본이 없을 때(정적 게시를 끈 운영·개발 환경·버전이 바뀐 직후 첫 방문) 템플릿 자산 디렉토리 URL(`G7Core.asset.templateDir`)이 경로 형태라 404 가 나, 코드 편집기가 늘 일반 입력창으로 떨어지던 문제. 확장자 없는 모드에서는 경로를 인코딩하지 않은 `?file=` 디렉토리를 돌려주고, 쿼리가 있는 URL 에 `.js` 를 붙이지 않는 AMD 로더의 모듈 요청은 템플릿 자산 서빙이 같은 이름의 `.js` 파일로 찾는다 (assetUrl.ts)

## [engine-v1.75.0] - 2026-10-01

### Fixed

- 저장 버튼을 빠르게 두 번 누르면 폼 제출이 두 번 실행돼 같은 저장 요청이 2건 나가던 문제. 같은 폼의 submit 액션이 끝나기 전에 들어온 새 submit 은 기본 동작만 막고 무시한다 — 한 submit 이벤트에 묶인 액션 여럿은 종전대로 모두 실행되고, 잠금은 액션이 성공하든 실패하든 끝나면 풀린다. 버튼의 `disabled="{{_global.isSaving}}"` 는 첫 제출의 상태 변경이 렌더된 뒤에야 걸려 같은 틱의 두 번째 클릭을 막지 못했고, submit 에는 `debounce` 를 쓸 수 없다(트러블슈팅 state-advanced 사례 1) (ActionDispatcher.ts `runGuardingFormSubmit`)

## [engine-v1.74.0] - 2026-09-29

> 레이아웃 `computed` 가 렌더되는 컴포넌트 수만큼, 재렌더마다 전량 재평가되던 성능 문제를 고친 버전이다.
> computed 간 참조(정의 순서)와 스코프 단위 계산은 이 버전에서 처음 구현된다 — engine-v1.17.5 「computed 의존성 추적 기반 캐시 무효화」·engine-v1.17.7 「computed 순환 의존성 감지」 항목은 대응 코드가 없던 기재다.

### Added

- computed 의 정의 순서 참조 — 앞에 정의된 computed 를 뒤 computed 가 `_computed.X`·`$computed.X` 로 읽으면 같은 계산의 최신 값을 본다. 렌더·액션 sequence·라우트 진입·편집기 미리보기가 같은 규칙이다 (ComputedEvaluator.ts)
- 안전 스위치 `G7Core.engineFlags.get()`·`set({...})` — 표현식 컴파일 캐시(`expressionCompileCache`)·AST 캐시(`astCache`)·computed 스코프 공유(`computedScopeInheritance`)를 기능별로 끈다. 기본값은 모두 켜짐, 그림자 검증(`verifyComputedInheritance`)은 꺼짐. 브라우저 쪽(개발자 콘솔·확장 스크립트)에서만 바꾼다 (EngineFlags.ts)

### Changed

- computed 가 상태 스코프 단위로 1회 계산되고, 같은 스코프의 자식 컴포넌트는 부모가 계산한 값을 공유한다. iteration 항목·모달·격리 상태 영역·`$parent`·extension point 주입 컴포넌트·`_localInit` 미적용 첫 렌더·편집기 캔버스는 각자 계산한다. 뒤에 정의된 키·자기 자신·대상을 특정할 수 없는 `_computed[…]` 를 읽는 정의가 있는 레이아웃은 종전처럼 모든 컴포넌트가 계산한다(디버그 모드 경고 1회) (DynamicRenderer.tsx)
- computed 정의 문자열의 앞뒤 공백을 무시하고 `{{ … }}` 이면 식으로 평가한다(종전 렌더·진입 경로는 공백이 있으면 원문 문자열). 단일 바인딩 판정은 `extractSingleBinding` 정본을 쓴다 (ComputedEvaluator.ts)
- 라우트 진입 시점 computed 계산이 렌더 경로와 같은 평가기를 쓴다 — 파이프·`$t`·`$localized`·`$computed` 가 진입 시점에도 동작, 옵셔널 체이닝 전처리로 nullish 객체 접근이 경고 대신 조용히 undefined, `'$t:key'` 가 원문 대신 번역문, 금지 전역은 예외 대신 undefined(차단은 동일), 실패 로그가 `Failed to evaluate expression "…"` 로 감싸짐, `$switch` 가 `$cases` 없이 `$default` 만 있어도 평가 (TemplateApp.ts)
- DevTools `g7-computed` 의 컴포넌트별 기록은 computed 를 직접 계산한 렌더러에서만 남는다 (DynamicRenderer.tsx)

### Fixed

- 액션 sequence 의 setState·커스텀 핸들러 직후 `$switch` computed 와 `{{ }}` 없는 리터럴 computed(마이페이지 `currentTab` 등)의 키가 사라져 다음 액션에서 undefined 가 되던 문제. 뒤에 정의된 키를 읽으면 undefined 대신 직전 값을 본다 (ActionDispatcher.ts)
- 라우트 진입 시점에 파이프가 있는 computed 가 비트 OR 로 거부되어 undefined 로 시작하던 문제 (TemplateApp.ts)

#### 성능

- 표현식 평가의 전처리(옵셔널 체이닝·`$t:` 토큰 정규식 7회)·변수 추출 결과를 식 문자열 단위로 기억한다(상한 5,000). 값은 담지 않는다 — 컨텍스트 조립·`$t`·로케일은 매번 수행 (ExpressionCompileCache.ts)
- 안전 평가기의 토큰화·파싱 결과(AST, 동결)와 파싱 실패 메시지를 식 문자열 단위로 기억한다(상한 5,000). 적중해도 금지 구문은 같은 메시지로 차단된다 (SafeExpressionEvaluator.ts)
- computed 계산이 렌더러마다 새 엔진을 만들지 않고 공유 엔진을 쓴다. 제보 규모 합성 화면(computed 36·컴포넌트 453)에서 키 입력 1회당 평가가 16,310회에서 스코프 수 × computed 수로 준다 (DynamicRenderer.tsx) (#140 @lyg-kaban 님께서 제보해주셨습니다.)
- 번역 파라미터 치환 정규식을 키별로 재사용한다(상한 500, 키 이스케이프 없음은 종전 그대로) (TranslationEngine.ts)
- G7 DevTools 가 꺼져 있으면 prop·text·slot 평가의 추적 정보 객체와 slot 로그 문자열을 만들지 않는다 (DynamicRenderer.tsx)

## [engine-v1.73.0] - 2026-09-27

### Security

#### 같은 탭 이동 sink 가 레이아웃 입력을 검증 없이 따라가던 문제 (KVE-2026-2348)

- 관리자 로그인 레이아웃은 `{{query.redirect}}` 를 그대로 `navigate` 로 넘기고, 라우트 미매칭 폴백 `openWindow{_self}` 의 `location.assign` 이 무검증이었다. `?redirect=javascript:…` 가 관리자 origin 에서 실행되고(실 Chrome 재현) `//evil` 은 오프사이트로 나갔다.
- 신규 `support/navPolicy` — `sanitizeNavPath`(same-origin 절대 경로만, 정규화는 `normalizeScriptSrcForOriginCheck` 재사용) · `resolveSafeNavPath` · `isDangerousScheme`(`javascript:`/`vbscript:`/`data:`) · `isScriptScheme`.
- 적용: `openWindow` `_self`(= navigate 폴백)·`redirect` 는 same-origin 만(아니면 `/`), `openWindow` `_blank` 는 실행 스킴만 차단, `AuthManager.getRedirectUrl` 은 `startsWith('/')` 대신 같은 판정, `IdentityGuardInterceptor.redirectExternally` 는 실행 스킴 거부(`UNSAFE_REDIRECT_URL`).
- `DynamicRenderer` 가 바인딩된 `href`/`xlinkHref` 의 실행 스킴을 `#` 로, `formAction`/`action`/`poster` 는 속성 제거, `src` 는 스크립트 스킴만 제거한다(정상 외부 링크·mailto·tel·`data:` 이미지는 유지).
- **동작 변화**: `redirect` 핸들러가 외부 origin 으로 나가지 않는다(engine-v1.70.0 의 외부 이동 용례). 명시 허용목록은 후속.

#### 표현식이 DOM 객체 그래프로 Window 에 닿던 문제 (KVE-2026-2350)

- `$event`(원본 DOM 이벤트)·`error`(원본 Error)·`$args`(원본 콜백 인자)가 그대로 표현식 컨텍스트에 실려 `$event.target.ownerDocument.defaultView.localStorage`·`fetch` 가 정상 읽기·호출로 통과했다.
- 신규 `helpers/expressionData` — `toExpressionEvent`/`toExpressionArgs`/`toExpressionData`/`toExpressionError`. 이벤트는 스칼라 필드 + target 스냅샷(value·checked·name·type·tagName·dataset·files·selectedOptions, scroll 필드는 scroll 이벤트만, form 은 이름 있는 컨트롤), 오류는 own 필드 + message·name(stack 제외), 그 외는 재귀 사본(호스트 객체 null). 필드는 번들 레이아웃 전수 집계 기준. `extractEventData` 는 이 변환기에 위임한다. 핸들러의 `context.event` 는 원본 그대로다.
- `SafeExpressionEvaluator` 타입 경계: 식별자 해석·프로퍼티 읽기·호출 결과·최종 결과에서 호스트 capability 객체(EventTarget·Window·Document·Storage·Location·History·Navigator·Promise 등)를 거부하고, 함수는 평가기 클로저·순수 계산 네이티브(원시/컨테이너 프로토타입·Math/JSON/Number/String/Array/Date/Object facade static)·JS 로 작성된 함수만 호출한다(`call`/`apply`/`bind`·리플렉션·bound 는 거부). 공개: `isUnsafeHostValue`·`isExpressionSafeFunction`.
- 허용 전역 함수(`parseInt`·`encodeURIComponent` 등)는 호출 허용목록에도 함께 둔다 — engine-v1.72.0 이 허용한 `encodeURIComponent` 가 이 목록에 없으면 식별자는 풀리고 호출만 막혀, 검색어가 있는 동안 방문자 통계 CSV 주소가 비고 회원 상세의 마일리지 내역 링크가 빈다.
- `DataBindingEngine.resolvePath`(호출 없는 경로 바인딩)와 엔진 `$get` 헬퍼도 경로 한 단계마다 같은 판정으로 호스트 객체·허용목록 밖 네이티브 함수에 닿으면 기본값(폴백)으로 끊는다 — 평가기는 헬퍼의 최종 반환값만 보므로 중간 호스트 객체를 건너 문자열을 꺼낼 수 있었다.
- `apiCall` 은 인증 정보(`Authorization: Bearer`·`X-XSRF-TOKEN`)를 **동일 출처 대상에만** 싣는다(신규 `navPolicy.isSameOriginRequestUrl` — `fetch` 와 같은 URL 파서). 대상은 표현식으로 조립할 수 있어 저장측 정적 규칙이 다 잡지 못하는데, 출처와 무관하게 토큰을 실어 레이아웃 편집 권한만으로 관리자 토큰을 외부로 보낼 수 있었다. 데이터 소스(ApiClient)는 이미 같은 원칙이다. 교차 출처 요청 자체는 막지 않는다.
- 교차 출처 **응답**은 인증 흐름을 조종하지 못한다. `apiCall`·`ApiClient` 는 교차 출처 응답의 428(`identity_verification_required`)을 `IdentityGuardInterceptor` 로 넘기지 않는다 — launcher 가 응답의 `challenge_start_url` 로 토큰을 실어 보내므로, 외부 서버가 428 을 흉내 내면 요청에서 뺀 토큰을 후속 요청으로 받아 갔다. `ApiClient` 는 교차 출처 401 에 토큰 갱신·재시도(갱신 토큰을 헤더에 직접 붙여 같은 외부 주소로 재요청)와 세션 정리를 하지 않는다. 판정은 토큰 첨부와 같은 출처 판정이다.
- `G7Core.api.isSameOriginUrl(url)` 신설 — 확장이 `fetch` 로 직접 요청하며 `getToken()` 을 실을 때 쓰는 판정(apiCall 과 같은 `navPolicy.isSameOriginRequestUrl`). 번들 템플릿의 본인인증 launcher·언어 선택·프로필 메뉴·프로필 사진 컴포넌트가 이 판정으로 동일 출처 대상에만 토큰을 싣는다.

#### 권한 오류 뒤에도 이전 계정의 응답이 화면에 남던 문제

- engine-v1.72.0 의 「같은 요청의 마지막 성공값 유지」(`DataSourceManager.lastSuccessful`)가 실패 상태를 가리지 않았다. 보관 값은 클래스 전역이고 키에 사용자가 없어, 같은 브라우저의 다른 탭에서 권한이 적은 계정으로 로그인하면 관리자 탭의 요청이 403 으로 막혀도 이전 계정이 보던 대시보드(리뷰·문의·비밀글 제목·신고)가 그대로 남았다(브라우저 실측).
- 실패 상태가 401·403 이면 마지막 값을 지키지 않고 그 보관 값을 지운 뒤 `fallback` 으로 그린다. 서버 오류·네트워크 실패 때의 유지(실시간 화면이 「지금 0명」을 띄우지 않게 한 목적)는 그대로다.
## [engine-v1.72.1] - 2026-09-27

> 2026-09-13 작성 당시 `engine-v1.66.2` 로 적었으나, develop-7.1.0 병합(1.67~1.71)과 번호가 뒤집혀 최상위 다음 패치(`engine-v1.71.1`)로 다시 매겼고, develop-7.1.0 16차 병합(2026-09-27)에서 그 번호를 먼저 쓴 `engine-v1.71.1`(2026-09-21, 편집기 반복 항목 scope)·`engine-v1.72.0`(2026-09-26, 방문자 통계 트래커)과 다시 겹쳐 최상위 다음 패치로 한 번 더 옮겼다. 과거 이력 문서의 `engine-v1.66.2` 와 2026-09-13~27 사이 이 브랜치 문서의 `engine-v1.71.1`(SPA 이동 `_local` 잔존 수정)은 이 절을 가리킨다.
>
> 발생 시점: 엔진 번들 이분 탐색으로 2026-06-21 번들(f7eb1615f)까지 정상, 2026-06-23 번들(3a2e76e46)부터 재현 — 창 안의 엔진 변경은 `0c3c32d4c`(engine-v1.50.0 COMPONENT 경로 `_global._local` 동기화)뿐이다. 2026-09-01 `addMissingLeafKeys` 보충(engine-v1.63.3)이 유출 범위를 바뀐 키에서 저장소 A 의 전체 키로 넓혔다. 확장(레이아웃·핸들러·컴포넌트) 변경과는 무관하다

### Changed

- `loadScript` 가 로드를 미룰 스크립트를 코어 속성 `data-g7-script-deferred`(`SCRIPT_DEFERRED_ATTRIBUTE`)로 판별합니다.
  종전에는 특정 동의 관리 플러그인의 속성 이름을 직접 봤습니다. 스크립트를 막는 확장은 src setter 에서 이 속성을 붙입니다.
- 방문자 통계 동의 브리지가 코어 API(`/api/analytics/consent`)와 코어 이벤트(`g7:analytics-permission-changed`)를 씁니다.
  동의 확인 대상 유무는 활성 플러그인 이름이 아니라 서버가 인라인한 `settings.analytics.consent_provider` 로 판정합니다.

### Fixed

#### SPA 이동 시 보존된 base 루트의 stale 저장소 A 가 새 페이지 첫 렌더에 병합되어 `_local` 이 이전 페이지 값으로 굳던 문제
- `_fromBase` 컴포넌트의 `localDynamicState`(저장소 A) 초기화를 `useEffect` 에서 **렌더 단계**로 앞당김 — React 의 "이전 렌더 정보 저장" 패턴(`appliedLayoutKey` useState + 렌더 중 조건부 setState). 새 페이지의 자식은 stale A 가 병합된 컨텍스트를 한 번도 받지 않는다 (DynamicRenderer.tsx)
- 배경: engine-v1.24.8 의 useEffect 초기화는 새 페이지의 첫 렌더와 자식 useEffect **뒤**에 실행됐다. 첫 렌더는 `_localInit` 이 없는 목록 화면에서 `deepMergeState(dataContext._local, dynamicState)` 로 stale A 를 새 `_local` 위에 덮었고, ColumnSelector·FilterVisibilitySelector 의 마운트 동기화 콜백이 그 오염값을 `setState(target:"_local")` 로 되썼다. engine-v1.50.0 부터 COMPONENT 경로 setState 가 `_global._local`(저장소 B)을 동기화하므로 되쓴 값이 B 에 영구 고정됐다 — 주문 목록 → 쿠폰 목록 이동 시 `visibleColumns` 가 주문 컬럼으로 남아 표에 체크박스·작업 열만 남는다(7.0.11 시크릿 창에서 재현 확인). 브라우저에 목록 컬럼 저장값(`g7_columns_*`)이 있으면 표는 정상이라 증상만 가려지고 `_local` 유출은 그대로였다
- 버려지는 첫 패스도 `dynamicState` 를 빈 값으로 파생시켜 stale A 를 한 번도 평가하지 않는다 — 렌더 사이클 캐시(표현식 문자열 키)에 stale 평가가 남는 경로를 원천 차단
- 발동 조건(`_fromBase` && layoutKey 변경)은 종전과 같다. 성능: `reactRoot.render` 호출 수 동일(14=14), 종전의 초기화 전용 커밋(루트급 `_fromBase` 5개 리렌더)이 사라지고 대신 상태 소유 루트 1개만 자식 콜백으로 리렌더된다. navigate → 목록 표시 중앙값 787 ms → 588 ms(저장값 있는 동일 조건, 5회)
- 회귀 잠금: `__tests__/DynamicRenderer.fromBaseLayoutKeyReset.test.tsx`(실물 렌더, useEffect 방식으로 되돌리면 red) · `tests/Playwright/specs/admin/spa-list-navigation-local-isolation.spec.ts` · 트러블슈팅 state-closure 사례 4 · 엔진 수정 회귀 절차 신설

#### 진단 규칙 `spa-local-leak` 추가 (devtools)
- `DiagnosticEngine` 에 목록 → 목록 SPA 이동 뒤 `_local` 에 이전 화면 키가 남는 증상을 짚는 규칙을 추가했다. 이동 뒤 마운트 콜백 흔적만으로는 발화하지 않고, 현재 레이아웃이 알지 못하는 `_local` 키가 실제로 남았을 때만 발화한다 — 컬럼 선택기가 있는 목록은 정상 진입에서도 같은 콜백을 내기 때문이다. 해결 안내는 g7-state 로 현재 레이아웃 state 에 없는 키를 찾는 절차다 (DiagnosticEngine.ts)

#### 반복 컨텍스트 안의 확장점이 버려지던 문제

- 반복 컨텍스트(DataGrid 셀 `cellChildren`, 카드 children 등) 안의 확장점(`extension_point`)이 「컴포넌트를 찾을 수 없습니다」
  경고와 함께 통째로 버려지던 문제를 고쳤습니다. `renderItemChildren` 이 확장점을 컴포넌트 이름으로 찾았기 때문입니다.
  이제 백엔드가 주입한 children 을 행 컨텍스트로 평가해 그리며, 호스트 `<div>` 규칙(허용 DOM 속성·layout 클래스)은
  `DynamicRenderer` 와 공용 헬퍼 `buildExtensionPointHostProps` 로 공유합니다. 관리자 주문 목록 결제수단 셀의 테스트 결제
  배지(이커머스가 연 확장점에 결제 플러그인이 주입)가 여기에 해당합니다.

## [engine-v1.72.0] - 2026-09-26

### Added

#### 방문자 통계 트래커 — 사용자 템플릿에서만 켜지고, 실패해도 화면을 막지 않는다

- `TemplateApp` 초기화 8.1 단계에 트래커가 붙는다. `templateType` 이 `user` 일 때만 만든다 —
  관리자 화면까지 세면 인기 페이지 1위가 관리자 대시보드가 되어 통계가 쓸모없어진다.
  설정(`G7Config.settings.analytics`)이 없거나 꺼져 있으면 아무것도 만들지 않는다.
- SPA 이동은 라우터의 `routeChange` 로 잡는다. 라우터가 핸들러를 `Promise.all` 로 기다리므로
  이 구독은 **동기로 반환**하고, 전송은 트래커 안에서 다음 틱으로 미룬다 — 화면 전환이 비콘
  왕복만큼 늦어지면 안 된다. 첫 화면은 라우터가 매칭되지 않는 경우(404 등)까지 세려고 직접
  한 번 알리고, 라우터가 같은 경로로 내는 첫 `routeChange` 는 한 번 거른다 — 거르지 않으면
  모든 첫 로드가 페이지뷰 2건이 되고 한 쪽만 본 방문이 이탈로 잡히지 않는다.
- `window.G7Core.analytics` 로 확장이 쓸 수 있는 6가지가 열린다 — `trackGoal`·`trackEvent`·
  `setDimension`·`isOptedOut` 에 더해 `optOut`·`optIn` 으로 방문자가 자기 방문을 세지 말라고
  고를 수 있다(쿠키는 서버가 심는다). 여섯 다 안에서 예외를 삼킨다. 통계가 깨졌다고 남의
  화면이 깨지면 안 된다.
- 트래커 초기화가 실패해도 부팅은 계속된다(`setupAnalytics` 전체가 `try`/`catch`). 실패는
  경고로 남고, 방문자는 아무 차이를 느끼지 않는다.
- 내려받기 중 받아 둔 내용을 임시 링크로 저장시키는 `blob:`·`data:` 주소는 `target` 없이
  표시 이름만 보낸다. 게시판 첨부가 이 방식이라, 그 주소를 실으면 서버가 URL 이 아니라며
  거절해 첨부 내려받기가 통째로 빠졌다(브라우저 실측에서 발견).
- 같은 화면(주소 + 라우트 경로)으로의 되풀이 이동이 1초 안에 다시 오면 페이지뷰를 한 번만
  보낸다. 라우터는 같은 주소로의 이동도 매번 알려, 메뉴 더블클릭 한 번이 페이지뷰 2건이 됐다
  (§8 M1-T10). 창은 링크 클릭 중복 억제와 같은 1초다.
- 브라우저가 미리 그리는(prerender) 화면은 페이지뷰를 보류했다가 실제로 열릴 때(`prerenderingchange`·
  `visibilitychange`) 한 번 보낸다. 열리지 않고 버려진 화면은 세지 않는다.
- 비콘 값을 서버의 검증 한계에 맞춰 보낸다 — 주소 2,048자(넘으면 쿼리를 떼고 자름)·제목 512자·
  이름 255자·분류 값 20개·각 255자. 넘는 유입·대상 주소는 뺀다. 한 값이 넘치면 서버가 비콘 전체를
  거절해 그 방문이 통째로 빠졌다.
- 제외 경로 규칙을 서버 판정과 맞췄다 — 끝의 `*` 를 **모두** 떼고 앞부분 일치(`/admin/**` = `/admin/*`),
  정확 일치는 끝 슬래시를 따지지 않는다. 동의 조회를 기다리며 보관한 비콘도 보내기 직전 제외 규칙을
  다시 본다.
- `setDimension` 으로 넣은 분류 값은 그 화면의 비콘에만 실린다 — 다음 페이지로 옮기면 비운다.

### Changed

#### 요청이 실패해도 마지막으로 받은 값을 지킨다

- `fallback` 은 **아직 한 번도 못 받았을 때**의 첫 그림이다. 종전에는 이미 값을 그리고 있는 소스가
  다시 부르다 실패해도 `fallback` 으로 되돌아가, 30초마다 도는 실시간 화면이 서버 오류 한 번에
  「지금 0명」이라는 거짓을 띄웠다(브라우저 실측에서 발견). 이제 한 번이라도 성공한 소스는 마지막 값을
  그대로 두고, 실패는 종전처럼 `errorHandling`·토스트로 알린다. 성공한 적이 없으면 종전대로
  `fallback` 을 쓴다. 세 경로(첫 그림·결과 추적·백그라운드)와 방송 수신이 같은 규칙을 따른다.

#### 표현식 평가기가 `encodeURIComponent` 를 부를 수 있다

- 허용 전역에 `encodeURIComponent` 를 더했다. 레이아웃이 검색어처럼 사용자가 넣은 값을 주소에
  실을 때 필요하다 — 없으면 호출이 「non-function」으로 실패해 식 전체가 비고, 방문자 통계 리포트는
  검색어가 있는 동안 CSV 주소가 사라져 내려받기 버튼이 숨었다(브라우저 실측에서 발견). 인자를 문자열로
  바꿔 돌려줄 뿐 전역이나 프로토타입에 닿지 않는다. 역함수는 잘못된 입력에 예외를 던지므로 넣지 않았다.

## [engine-v1.71.1] - 2026-09-21

### Fixed

#### 반복 항목 편집에 들어가면 편집 대상이 캔버스에서 사라지던 문제

- `deriveCurrentScope` 는 `iteration_item` 을 states scope 비대상으로 보고 `null` 로 디그레이드했다. 그런데 반복 항목 템플릿은 **그 항목을 그리는 화면의 상태 뒤에** 있다(예: 알림톡 템플릿 행은 `query.tab=templates` 상태에서만 존재). scope 가 풀리면 그 상태도 풀려 편집하러 들어간 항목 자체가 캔버스에서 없어졌다.
- 이제 `extension` 과 같은 **호스트 scope 상속** 갈래로 묶는다. 호스트 path 는 호출부가 진입 직전 라우트(`returnRoute.path`)에서 도출해 `hostRoutePath` 로 넘긴다. 호스트가 base(`__base__/`)·모달(`__modal__/`)인 경우도 해당 scope 로 매칭한다(모달 해석은 이번에 추가됐다 — 종전에는 route 로만 떨어졌다).
- 호스트 path 가 끝내 미상이면 종전대로 `null` 디그레이드다(동작 변화 없음).

#### 고른 페이지 상태가 모드를 드나들면 풀리거나, 다른 화면까지 따라가던 문제

- 반복 항목·모달 편집을 드나들면 scope 가 재도출되는데, `SET_AVAILABLE_STATES` 가 활성 상태를 **무조건 기본값으로 덮었다**. 저작자가 고른 화면으로 돌아오지 못하고, 그 상태에서만 보이던 구역이 다시 사라졌다.
- 전환 도중 매칭 목록이 **한 프레임 동안 비는 구간**(호스트 path 확정 전)이 있어 `activeStateId` 만으로는 기억이 지워진다. 비우지 않는 `lastActiveStateId` 가 그 구간을 건너뛴다.
- 다만 상태 id 는 화면마다 재사용된다 — 번들 실측으로 `modal_filled` 하나가 170개 scope, `validation_failed` 가 17개 scope 에 쓰인다. id 만 대조해 되살리면 A 화면에서 고른 상태가 B 화면을 열 때도 살아나 B 가 기본 모습으로 열리지 않는다. 그래서 scope 키(`kind|match`)를 함께 기억해 **같은 화면의 기억만** 이어 간다.
- `SET_AVAILABLE_STATES` 액션에 `scopeKey` 가 **필수 필드로 추가**됐다. 이 액션을 직접 dispatch 하는 호출부는 scope 키를 함께 넘겨야 한다(엔진 내부 호출부는 모두 갱신됐다).
- 신규 심볼: `stateScopeKey`, `resolveNextActiveStateId`(`layout-editor/utils/matchStateScope`). 상태 필드 `lastActiveStateId` · `activeStateScopeKey` · `lastActiveStateScopeKey`.

## [engine-v1.71.0] - 2026-09-13

### Added

#### 커스텀 자산 모달 — 파일별 편집 버퍼·폴더 트리·파일명+내용 검색·이름변경

- 편집 중인 내용이 **파일마다 따로** 남는다. 종전에는 초안이 한 벌뿐이라 다른 파일을 열면 앞 파일의 저장하지 않은 편집이 말없이 사라졌고, 대상(템플릿·모듈·플러그인)을 바꿀 때도 경고 없이 버려졌다. 이제 저장하지 않은 파일을 다시 열면 서버 본문 대신 편집 중인 값을 보여 주고, 대상을 바꾸기 전에는 확인을 받는다.
- 평면 목록이 **경로 기반 폴더 트리**가 됐다. 검색은 파일명과 **내용** 둘 다 본다 — 열려 있는 파일의 저장하지 않은 본문은 클라이언트가 바로 찾고, 나머지는 서버 검색(`GET …/custom-assets/search`)을 부른다(2자 미만은 부르지 않는다).
- 파일 **이름변경**(`POST …/custom-assets/rename`)이 붙었다. 대상 자리에 파일이 있거나 확장자가 바뀌면 서버가 막고 그 사유를 보여 준다.
- 저장하지 않은 파일에는 목록 행의 ● 점과 모달 제목의 개수가 붙고, `Ctrl+S`(⌘S) 저장 · `Esc` 닫기(미저장이면 확인) · 자동 줄바꿈 토글 · 줄 번호 거터 · 본문 입력칸의 `Tab`/`Shift+Tab` 두 칸 들여쓰기가 생겼다. Monaco 는 코어 번들 크기 때문에 들이지 않고 textarea 를 유지한다.
- `layout-editor/shared/treeSearch.ts` — 라우트 트리와 자산 트리가 같은 검색 강조(`highlightMatch`)·경로 트리 도구(`buildPathTree`/`sortPathTree`/`filterPathTree`)를 쓴다. 강조 로직이 트리마다 따로 있으면 한쪽만 고쳐진 채 남는다.
- `useCustomAssets` 훅에 `rename`·`search` 가 추가됐다(기존 호출부는 그대로 동작한다).

## [engine-v1.70.0] - 2026-09-11

### Added

#### `redirect` 핸들러 — 같은 탭으로 외부 주소에 나간다

- 본인인증 제공자처럼 **현재 탭에서 나갔다가 돌아오는** 흐름을 적을 수단이 없었다. `navigate` 는 SPA 경로용이라 절대 주소를 라우트로 해석하고, `openWindow` 는 새 창이라 팝업 차단에 걸린다.
- `<redirect url="…"/>` 로 적는다. `replace: true` 를 주면 뒤로가기 이력을 남기지 않는다. 주소가 비면 아무 데도 가지 않는다.
- 미리보기에서는 실행되지 않는다 — 미리보기 창이 사라지기 때문이다(`navigate` 계열과 같은 규칙).
- `auth/identity_challenge` 레이아웃은 회원 인증 인프라 도입 때부터 `handler="redirect"` 를 적고 있었으나 **엔진에 소비처가 없어 한 번도 동작하지 않았다**(전 이력 조사: `case 'redirect'` 0건 · 매니페스트 0건 · 확장 등록 0건). 미등록 핸들러는 조용히 무동작이라 콘솔·네트워크에 흔적이 남지 않는다.

### Fixed

#### 디바운스 창 안에서 눌린 비디바운스 액션이 직전 버퍼를 읽던 문제

- `flushPendingDebounceTimers()` 는 대기 중인 디바운스를 즉시 실행해 store 를 갱신하지만, 액션에 넘어가는 `dataContext` 는 **렌더 시점 스냅샷**이다. 그래서 타이핑 직후(디바운스 창 안에) 저장을 누르면 갱신된 store 가 아니라 스냅샷이 읽혀 **마지막 편집이 빠진 채** 요청이 나갔다. 응답은 200 이라 화면에는 성공으로 보인다 — 회귀를 재려면 응답 상태가 아니라 **요청 본문**을 봐야 한다.
- 이제 실제로 flush 한 경우에만 문맥의 `_global` 을 flush 직후 store 값으로 덮는다(`withFlushedState`). 대기분이 없으면 문맥을 그대로 재사용해 불필요한 사본을 만들지 않는다.
- `_local` 은 이 자리에서 손대지 않는다 — `createHandler` 가 `componentContext.state` 로 무조건 다시 덮으므로 여기서의 갱신은 도달하지 못한다(그 축은 별도다).
- `flushPendingDebounceTimers()` 의 반환 타입이 `void` → `boolean` 으로 바뀌었다(flush 한 대기분이 있었는지). 반환을 쓰지 않는 기존 호출부는 그대로 동작한다.

#### `_global` 최신화가 네 자리에서 접근자 한 칸이 어긋나 돌지 않던 문제

- `G7Core.state.get()` 은 **전역 상태의 내용물을 그대로** 돌려준다(`_global` 로 감싸지 않는다). 그런데 네 자리가 그 결과에 `._global` 을 한 번 더 붙여 읽고 있어 값이 언제나 비었다.
- `evaluateExpression` 두 분기 — 액션이 렌더 시점 문맥을 잡고 있어도 `_global` 만은 최신을 보게 하려던 stale closure 방어가 **가드에 걸려 한 번도 실행되지 않았다**. 이제 실제로 최신 값을 읽는다.
- DataGrid 의 `cellChildren`·`expandChildren` 문맥 — `_global` 이 통째로 빈 객체로 들어가 행 안에서 전역 값을 읽을 수 없었고 `_remountKeys` 도 서지 않았다.
- DevTools 진단이 개발자에게 제시하던 해결책 문구도 같은 접근자를 담고 있어 함께 바로잡았다.
- 종전 단위 테스트의 목이 `{_global: {...}}` 를 돌려주도록 쓰여 **어긋난 접근자와 짝이 맞아** 결함이 green 인 채 남아 있었다. 브라우저 실측으로 반환 형태를 확정하고 목을 실제 형태로 고쳤다.

## [engine-v1.69.1] - 2026-08-21

> 이 릴리스는 issue476 브랜치에서 `engine-v1.67.1` 였다. develop 이 같은 번호대(1.65.0~1.66.1)를 다른 내용으로
> 먼저 발행해 11차 병합(2026-09-09)에서 재번호했다 — 코드의 `@since` 표기도 같은 매핑으로 옮겼다.

### Fixed

#### 레이아웃 편집기 저장 버튼의 진행 표시가 뜨지 않던 문제

- 저장을 눌러도 진행 스피너가 나타나지 않고 버튼도 잠기지 않아, 응답이 늦으면 저장이 걸린 것인지 알 수 없고 같은 버튼을 여러 번 누를 수 있었다.
- 툴바에 저장 동작을 넘길 때 `void` 로 완료 시점을 버려서, 툴바가 "저장 중" 을 알 방법이 없던 것이 원인이다. 완료 시점을 그대로 넘기도록 고쳤다.
- 단위 테스트는 완료 시점을 직접 주입해 검사하고 있어 이 결함을 볼 수 없었다 — 브라우저 회귀 가드를 함께 추가했다.

## [engine-v1.69.0] - 2026-07-30

> 이 릴리스는 issue476 브랜치에서 `engine-v1.56.0` 였다. develop 이 같은 번호를 다른 내용으로 먼저 발행해
> 병합 시 `engine-v1.67.0` 으로, 11차 병합(2026-09-09)에서 다시 `engine-v1.69.0` 으로 재번호했다 — 코드의 `@since` 표기도 같은 매핑으로 옮겼다.

### Changed

#### 레이아웃 편집기 라우트 트리가 소스 파일 경로를 보여준다

- 좌측 라우트 트리의 경로 보조 줄이 `.json` 을 붙여 표시하고 있었다. 그 파일은 사람이 여는 것이 아니다 — 짝 `.json` 은 기계 산출물이고 마크업은 `.g7.html` 로 한다. 표기를 따라간 개발자가 산출물을 손으로 고치면 그 수정은 다음 굽기에서 지워진다.
- 이제 `layouts/home.g7.html` · `sirsoft-board · resources/layouts/admin/admin_board_index.g7.html` 처럼 **소스 파일 경로**를 보여준다. 출처별 디렉토리 prefix 규약은 그대로다.

## [engine-v1.68.1] - 2026-07-28

> 이 릴리스는 issue476 브랜치에서 `engine-v1.55.1` 였다. develop 이 같은 번호를 다른 내용으로 먼저 발행해
> 병합 시 `engine-v1.66.1` 으로, 11차 병합(2026-09-09)에서 다시 `engine-v1.68.1` 으로 재번호했다 — 코드의 `@since` 표기도 같은 매핑으로 옮겼다.

### Fixed

#### 확장 삽입 영역이 자기 설정값을 화면 마크업에 흘리던 문제

- `extension_point` 컨테이너가 선언된 props 를 호스트 `<div>` 에 그대로 spread 하고 있었다. 그 props 는 통째로 **주입된 자식이** `{{extensionPointProps.xxx}}` 로 읽는 페이로드인데, 호스트에 실리면서 두 갈래로 샜다 — 객체·배열은 `targetfields="[object Object]"` 로(쇼핑몰 설정의 주소 검색 영역), 원시값은 `content="…"` `ishtml="true"` `rows="10"` 로(게시판·상품의 글 편집기 영역). 뒤쪽은 React 도 `multilingual`·`disabled` 를 무효 속성으로 경고하던 자리다.
- 이제 호스트에는 **DOM 표준 속성만** 남긴다(`data-*` · `aria-*` · `role` · `title` · `lang` · `dir` · `hidden` · `tabIndex` · `style`, 그리고 종전부터 따로 처리하던 `id`/`className`). 페이로드 키는 확장마다 늘어나 열거할 수 없지만 호스트가 받아야 할 DOM 속성은 닫힌 집합이라, 차단 목록이 아니라 허용 목록으로 둔다.
- 주입된 자식의 소비 경로(`extensionPointProps` 데이터 컨텍스트)는 호스트 DOM 속성과 무관하므로 동작은 그대로다 — 주소 검색 팝업, 글 편집기 마운트·입력 반영을 브라우저에서 확인했다.

#### 아이콘 이름이 폼 필드 이름과 겹치면 값이 주입되던 문제

- Form 자동 바인딩의 활성 조건이 "`name` prop 존재 + 부모 `dataKey`" 뿐이라, `name` 이 폼 필드명이 **아닌** 컴포넌트까지 대상이 됐다. Icon 의 `name` 은 아이콘 글리프 이름이라 같은 이름의 폼 필드가 있으면 그 값이 `value` 로 주입됐고, 배열·객체 필드면 `<i value="[object Object],...">` 로 새어 나왔다(상품 등록/수정의 이미지 영역에서 실측).
- `ComponentMetadata.autoBinding: false` 를 신설해 매니페스트가 자동 바인딩 제외를 선언할 수 있게 했다. 번들 템플릿에서는 Icon·Avatar·UserInfo·TemplateCard·ExtensionBadge 가 이 선언을 갖는다 — 다섯 모두 `name` 이 표시용 이름이다.
- 미선언은 종전과 동일하게 자동 바인딩 대상이라(fail-open) 기존 폼 동작은 바뀌지 않는다. 레이아웃 단위로 끄는 기존 `props.autoBinding: false` 도 그대로 유효하다.

### Changed

- 자동바인딩 경로 레지스트리(`__g7AutoBindingPaths`) 등록도 위 제외 선언을 따른다 — 번들 코퍼스 기준 폼 스코프 안의 Icon 220개가 등록·`onChange` 주입 대상에서 빠진다.

## [engine-v1.68.0] - 2026-07-24

> 이 릴리스는 issue476 브랜치에서 `engine-v1.55.0` 였다. develop 이 같은 번호를 다른 내용으로 먼저 발행해
> 병합 시 `engine-v1.66.0` 으로, 11차 병합(2026-09-09)에서 다시 `engine-v1.68.0` 으로 재번호했다 — 코드의 `@since` 표기도 같은 매핑으로 옮겼다.

### Added

#### 액션이 이벤트 전파를 막을 수 있게 됨

- 액션 키 `stopPropagation: true` — 진입점 액션에서 `event.stopPropagation()` 을 호출한다. 클릭 가능한 행 안에 토글·버튼을 두는 구조에서 안쪽 컨트롤만 반응시킬 때 쓴다.
- 레이아웃은 예전부터 이 키를 적어 왔으나 **엔진에 소비처가 없어 한 번도 동작한 적이 없었다** — 고시 목록의 활성 토글을 누르면 행 선택까지 함께 일어나던 것이 그 결과다. 같은 목적의 `handler: "stopPropagation"` 형태도 코퍼스에 있었지만 그런 핸들러는 등록된 적이 없어 마찬가지로 무동작이었고, 표면을 하나로 모으기 위해 키 형태만 지원한다.
- `true` 일 때만 동작하는 opt-in 이라 키가 없던 기존 액션의 동작은 그대로다. `change` 이벤트에서 `preventDefault` 를 부르지 않는 기존 규칙도 유지된다 — 토글의 네이티브 상태 변경이 취소되면 React 상태와 어긋나기 때문이다.

## [engine-v1.67.0] - 2026-07-17

> 이 릴리스는 issue476 브랜치에서 `engine-v1.54.0` 였다. develop 이 같은 번호를 다른 내용으로 먼저 발행해
> 병합 시 `engine-v1.65.0` 으로, 11차 병합(2026-09-09)에서 다시 `engine-v1.67.0` 으로 재번호했다 — 코드의 `@since` 표기도 같은 매핑으로 옮겼다.

### Added

#### 확장이 자기 컴포넌트를 제공할 수 있게 됨

- `ComponentRegistry.ts::registerExtensionComponent` — 모듈/플러그인이 자기 번들에서 컴포넌트를 직접 등록하는 공개 API. 종전에는 컴포넌트 등록 경로가 `loadComponents()` → 템플릿 매니페스트 → `window[PascalCase(templateId)]` 하나뿐이라, 확장에는 컴포넌트를 실을 자리가 없었고 UI 는 `extension_point` 노드 주입으로만 붙일 수 있었다. 확장은 이제 액션 핸들러와 같은 방식(자가등록)으로 컴포넌트를 낸다.
- 이름은 `{확장식별자}.{컴포넌트명}` 을 강제한다 — 핸들러의 네임스페이스 관례와 같다. 접두어 없는 이름은 거부한다(템플릿 컴포넌트를 덮어쓸 수 있다).
- 호출 시점은 안전하다: `TemplateApp.init()` 이 확장 번들 로드를 초기 라우트 처리 **전에** await 하므로 확장의 등록은 첫 렌더보다 먼저 끝난다. 번들 로드가 실패해 등록이 영영 오지 않는 경우는 `getMissingExtensionComponents()` 로 관측한다 — 미발견 컴포넌트는 렌더에서 조용히 사라지기 때문이다(`DynamicRenderer` 가 null 반환). 이 관측은 `TemplateApp` 이 레이아웃을 로드할 때마다 자동으로 수행돼, 확장 컴포넌트가 통째로 빠졌다는 사실을 렌더 전에 로그로 남긴다(폼 필드 props 는 컴포넌트 노드와 모양이 같아 타입으로 걸러낸다).

#### 템플릿이 확장 컴포넌트를 갈아끼울 수 있게 됨

- `ComponentManifest.overrides` — 템플릿이 확장 소유 컴포넌트를 자기 구현으로 대체한다는 선언. 구현체는 `components/overrides/{확장식별자}/{이름}.tsx` 에 두며 디렉토리명이 곧 대상 식별자다 — 레이아웃 오버라이드(`layouts/overrides/{확장식별자}/`)와 같은 규약이다. 대체는 **같은 이름 아래에서** 일어나므로 마크업 표면은 바뀌지 않는다: 오버라이드가 붙든 떨어지든 레이아웃은 그대로다.
- 대체 권한은 템플릿에만 있다. 확장이 남의 컴포넌트를 대체하는 방향은 열지 않았다 — 그 방향에는 선례가 없고, 서로 덮어쓰는 교착의 승자 규칙도 없다.
- `overrides[].exportName` — 대체본을 템플릿 번들에서 다른 이름으로 내보낼 때 쓴다. 번들 전역은 평면이라 템플릿에도 같은 이름의 컴포넌트가 있으면 어느 쪽인지 가릴 수 없기 때문이다. 이것은 **번들 조회용 로컬 별칭일 뿐 좌표가 아니다** — 레지스트리 좌표는 언제나 대상 확장이 붙인 이름(`{확장식별자}.{이름}`)이며, 별칭이 좌표에 섞이면 대체본이 아무도 조회하지 않는 키에 앉아 확장 원본이 조용히 렌더된다.
- 템플릿이 대체한 이름은 확장의 자가등록이 되덮지 못한다. 확장 번들이 레지스트리 로딩보다 나중에 실행되므로 이 가드가 없으면 확장의 원본이 항상 이긴다.
- 버전 제약(`targetVersion`)이 대상과 맞지 않으면 대체본을 폐기하고 원본으로 폴백한다 — 화면이 조용히 사라지지 않는 것이 이 규약의 요점이다. 판정은 대상 확장의 실제 버전을 아는 서버(컴파일러)가 하고, 런타임은 그 결과를 이행만 한다(판정이 두 곳에 있으면 서로 갈린다).

#### 확장이 특정 템플릿 전용 판본을 낼 수 있게 됨

- `registerExtensionComponent(..., { forTemplate })` — 확장이 **자기** 컴포넌트를 특정 템플릿에서만 다른 모양으로 내는 선언. 소스는 `resources/js/components/for/{템플릿식별자}/{이름}.tsx` 에 둔다.
- **선택은 코어가 한다.** 확장은 "이 판본은 그 템플릿용" 이라고 선언만 하고, 활성 템플릿과 대조하는 판정은 레지스트리가 전담한다. 확장이 활성 템플릿을 읽어 스스로 분기하면 확장마다 판정 규칙과 폴백이 갈리고, 그 순간 선언형이 아니라 명령형이 된다.
- 기본 판본과 전용 판본의 **등록 순서가 결과를 바꾸지 않는다** — 순서에 결과가 걸리면 그것 자체가 침묵 승자다.

#### 레이아웃 편집기가 확장 컴포넌트를 다룰 수 있게 됨

- `ComponentRegistry.ts::applyExtensionComponents` — 편집기는 호스트 페이지와 별도의 격리 레지스트리로 편집 대상 템플릿을 렌더한다. 확장 IIFE 는 호스트 부팅 때 이미 실행이 끝났으므로, 그 격리 인스턴스에는 확장 컴포넌트가 없어 캔버스에서 해당 노드가 조용히 사라졌다. 이제 확장의 **선언 전체**를 보관해 두고 각 레지스트리가 자기 몫을 다시 고른다.
- 단순 복사가 아닌 이유: 호스트가 admin 템플릿을 띄운 채 user 템플릿을 편집하면 같은 선언에서 호스트는 기본 판본을, 캔버스는 user 전용 판본을 골라야 한다. 판본 선택의 답이 레지스트리마다 다르다.
- 확장은 `editor-spec.json` 의 `componentPalette` / `componentCapabilities` 로 자기 컴포넌트를 팔레트에 등재한다. 등재하지 않으면 작성자가 편집기에서 그 컴포넌트를 꺼낼 수 없다.

#### 확장 컴포넌트 매니페스트 생성 (`components.json`)

- `GeneratesComponentManifest`(PHP) — `module:build`/`plugin:build` 가 확장의 컴포넌트 소스를 스캔해 매니페스트를 만든다. `for/{템플릿식별자}/` 하위는 같은 이름의 다른 구현이므로 컴포넌트 목록에 중복 등재하지 않고 `for` 맵에만 싣는다.
- 컴포넌트 소스의 `{이름}Props` 선언에서 prop 메타데이터(타입·필수 여부·설명)를 추출한다. 종전에는 빈 객체라 편집기가 확장 컴포넌트의 prop 을 편집할 방법이 없었다. 추출 결과는 부분 목록이다 — 상속된 표준 속성은 선언에 나타나지 않으며, 컴파일러도 이 선언을 화이트리스트가 아니라 타입 판정 힌트로만 쓴다.

## [engine-v1.66.1] - 2026-09-09

### Fixed

#### 확장 편집 모드 저장 — overlay injections 보존
- 호스트 병합 모드에서 추출한 확장 노드에 `__injectionIndex` 가 없어 `reassembleContent` 가 전부 버리고 `injections[].components: []` 를 PUT 하던 결함 수정 — 백엔드가 `__source.injectionIndex` 로 실어 주는 순번을 읽고, 없으면 원본 injection 의 노드 id 로 되돌린다 (useExtensionDocument.ts `reassembleOverlayContent`)
- 되돌리지 못한 노드가 있고 원본에 잃을 컴포넌트가 있으면 PUT 하지 않고 `guard_extension_reassembly` 를 돌려준다 — `SaveFeedbackBanner` 가 자동 dismiss 없는 오류 배너로 표시 (`g7le-save-banner-guard-extension-reassembly`)
- `NodeSource.injectionIndex` 타입 추가 (layoutTreeUtils.ts)

#### 409 배너 버전 표기
- 서버(`ResponseHelper::error`)가 `errors` 아래에 싣는 `current_version`/`your_version` 을 읽지 못해 「최신 버전: -1」 로 표시되던 결함 수정 — `utils/conflictVersion.ts` `readConflictVersion` 단일 판독(`errors.{key}` 우선, 최상위 폴백)을 레이아웃 저장·확장 저장·inject_props 교차 저장 세 경로가 공유

### Notes
- 편집기 재로드 stale(부팅 시점 `cache_version` 키)은 서버 `PublicLayoutController::serve` 캐시 키를 서버 현재 버전으로 고정해 해소 — 클라이언트 nonce 규약(`?v={cacheVersion}.{nonce}`)은 그대로다

## [engine-v1.66.0] - 2026-09-08

### Added

#### `number` 위젯 — 숫자 prop 편집
- `number` 위젯을 코어 레지스트리에 등록 — 종전 미등록이라 `widget:"number"` 컨트롤이 속성 모달에서 「지원하지 않는 컨트롤」로 폴백해 편집 자체가 불가했다 (registerCoreWidgets.ts)
- `NumberWidget` 신설 — blur/Enter 커밋, `0` 은 유효값이라 삭제되지 않고, 비숫자는 미방출(저장본 무손실), 바인딩 문자열은 읽기전용 디그레이드 (StyleControlWidgets.tsx)
- `EditorControlSpec` 에 `min`/`max`/`step` 명시 선언 (specTypes.ts)

#### `nodeKey` apply 프리미티브 — 노드 최상위 구조키 패치
- `applyRecipe`/`reverseResolve` 에 `nodeKey` 분기 구현 — `coreProps` 가 선언만 하고 엔진 switch 에 case 가 없어 무음 no-op 이던 것을 실동작으로 (recipeEngine.ts)
- 예약 노드키(`children`/`props`/`type` 등) 가드 — 템플릿이 그 키를 선언해도 노드가 파괴되지 않는다 (recipeEngine.ts)
- 전용 UI 소유 키(`isolatedState`/`isolatedScopeId`)를 `resolveCorePropKeys` 렌더 목록에서 제외 — 같은 노드 키를 두 UI 가 쓰는 이중 경로 차단 (coreProps.ts)

### Fixed

#### `image` 위젯 값이 `[object Object]` 로 기록되던 문제
- 단일 값 슬롯(`propValue`/`cssVar`/단일 `styleProp`)에 이미지 값 객체가 통째로 기록되던 문제 — 공용 헬퍼 `scalarizeImageValue` 로 url 만 축약한다. 게이트는 위젯 이름이며 값 형태 sniffing 이 아니다(`{position:'left'}` 같은 정당한 객체 prop 오인 삭제 방지) (recipeEngine.ts)
- 축약 저장된 문자열을 위젯이 읽지 못하던 문제 — `propValue` 역해석이 `{url}` 로 되감는다. 표현식 문자열도 감싸 빈 피커로 보이지 않게 한다 (recipeEngine.ts)
- 단일 값 슬롯 컨트롤에서 표시모드(채움/맞춤/타일) 버튼이 저장되지 않는데도 눌리던 문제 — 컨테이너째 미렌더하고 미리보기는 `contain` 으로 고정한다(저장되지 않는 값을 흉내내는 거짓 미리보기 제거) (ImagePickerControl.tsx)
- 데이터 연결 값이 빈 피커로 보여 업로드 1클릭에 표현식이 소실되던 문제 — 원문 배지 표시 + 파괴적 조작 잠금 + 「직접 지정으로 바꾸기」 해제 경로 (ImagePickerControl.tsx)

#### 레이아웃 편집기가 열린 직후 백지가 되던 문제
- 편집기 모드에서 `updateTemplateData` 가 빈 레이아웃(`components: []`)으로 재렌더해 같은 reactRoot 에 빈 트리를 커밋, `LayoutEditorChrome` 을 통째로 제거하던 문제 — 편집기 모드면 데이터 병합 후 렌더만 건너뛴다. `renderTemplate` 의 편집기 분기가 비동기라 부팅 중 `setGlobalState` 가 그 커밋 뒤에 도착할 때만 발현하는 경합이었다 (template-engine.ts)

#### 데이터 연결 값이 조작 한 번에 소실되던 문제
- prop 자리에 저장된 `{{...}}`·설정 참조를 위젯이 해석하지 못해 빈 컨트롤로 보이고, 조작 시 그 연결이 사라지던 문제 — `ControlRenderer` 단일 게이트에서 원문 배지로 디그레이드하고 「직접 지정으로 바꾸기」로만 연다. 위젯마다 구현하지 않으므로 신규 위젯에도 자동 적용된다 (ControlRenderer.tsx, boundValueGuard.tsx)
- 「직접 지정으로 바꾸기」가 편도라 원문을 되찾을 수 없던 문제 — 「되돌리기」 추가(해제 직후엔 취소, 값을 넣은 뒤엔 원문 복구)
- `image` 위젯에서 업로드·제거·썸네일만 잠기고 「이미지 관리」 진입이 열려 있어, 그 창의 「배경」 버튼이 같은 값을 덮어쓰던 문제 — 진입 자체를 함께 잠근다 (ImagePickerControl.tsx)
- `number` 위젯의 자체 바인딩 분기가 공용 해제 경로를 막던 문제 — 위젯 자체 분기를 제거하고 공용 게이트로 일원화 (StyleControlWidgets.tsx)

#### 공통·확장 레이아웃 노드를 편집해도 저장되지 않던 문제
- 라우트 편집 모드에서 상속(base)·주입(extension) 노드 중 바인딩을 가진 것이 `data_bound`(편집 허용)로 분류되던 문제 — 출처 잠금이 항상 우선하도록 판정 순서를 통일했다. 저장 시 마스킹이 그 노드를 통째로 폐기하므로 편집분이 오류도 경고도 없이 사라졌다 (useElementSelection.ts)
- 잠긴 노드의 드래그·인라인 편집·복제·`Delete` 키·잘라내기가 무방비이던 문제 — 단일 판정 헬퍼 `isEditableLockKind` 로 전 표면 게이트 (EditorCanvasOverlay.tsx, useCanvasDnd.ts, DndCanvasLayer.tsx)
- 거부된 드래그가 `activeDragPath` 를 남겨 「옮길 수 있다」는 거짓 어포던스를 주던 문제 (useCanvasDnd.ts)
- 조상 산출 구현이 두 벌로 갈라져 잠금 판정 입력이 어긋날 수 있던 문제 — `collectAncestors` 로 승격 (layoutTreeUtils.ts)

## [engine-v1.65.0] - 2026-09-07

### Added

#### 2단계 인증 로그인 단계 지원
- 로그인 응답을 `LoginResult` 판별 유니온으로 표현 — 정상 로그인과 인증번호 요구(challenge)를 타입으로 구분 (AuthManager.ts)
- `completeTwoFactor()` / `resendTwoFactor()` 추가 — 인증번호 확인·재발송 (AuthManager.ts)
- `AuthConfig` 에 `twoFactorEndpoint` / `twoFactorResendEndpoint` 추가 (AuthManager.ts)
- 액션 핸들러 `loginTwoFactor` / `loginTwoFactorResend` 추가 — 레이아웃에서 인증번호 확인·재발송 (ActionDispatcher.ts)
- `login` 핸들러 반환에 `two_factor_required` / `challenge_id` / `provider_id` / `expires_at` 추가 (기존 `user` 필드 유지) (ActionDispatcher.ts)
- 레이아웃 편집기 [화면 동작] 탭에 두 핸들러 등록 (coreActionRecipes.ts, ActionAddPicker.tsx)

### Fixed

#### 2단계 인증이 켜진 사이트에서 로그인 화면이 영문 오류로 멈추던 문제
- 로그인 응답 형태를 하나로 가정해 인증번호 요구 응답에서 `TypeError` 원문이 오류 박스에 노출되던 문제 (AuthManager.ts)
- 문자열이 아닌 토큰이 저장되어 이후 모든 요청이 401 로 튕기던 문제 (ApiClient.ts)
- `updateConfig({ loginEndpoint })` 로 지정한 엔드포인트가 무시되던 문제 (AuthManager.ts)
- axios 네트워크 오류가 네트워크 실패로 판정되지 않아 영문 원문이 노출되던 문제 (networkResilience.ts, ActionDispatcher.ts)
- 다국어 파라미터 값의 파이프 필터(`$t:key|until={{x | datetime}}`)가 평가되지 않아 문장에서 값만 사라지던 문제 (TranslationEngine.ts)

## [engine-v1.64.7] - 2026-09-04

### Fixed

#### 확장 번들 스타일 실패 안내에 내부 구분 이름이 노출되던 문제

- 병합 CSS 번들 로드에 끝내 실패했을 때 안내 배너의 항목명이 번들 구분 키(`module`/`plugin`)였다. 사용자 어휘(`core.assets.module_styles` · `core.assets.plugin_styles`, 번역 미적재 시 폴백 문구)로 바꾼다 (ModuleAssetLoader.ts, AssetFailureNotice.ts)

## [engine-v1.64.0] - 2026-09-02

### Security

#### 동적 스크립트 주입 경로 전부에 출처 게이트 적용 (KVE-2026-1915 B-2 후속)

- 레이아웃 `scripts[]` 에만 있던 원격 스크립트 차단 게이트를 **브라우저에 새 `<script>` 를 붙이는 모든 경로**로 넓혔다. 종전에는 `loadScript` 액션 · `reloadModuleHandlers`/`reloadPluginHandlers` 의 확장 자산 · 편집기 프리뷰 캔버스 · `G7Core.asset.loadScript` 가 게이트 밖이라, 저장측(SafeLayoutExpressions·NoExternalUrls)이 외부 URL 저장을 422 로 막아도 런타임 디스패치 한 번으로 임의 원격 코드가 로드됐다(실브라우저 실측: 미신뢰 CDN 스크립트 로드 성공, 전역 생성 확인).
- 판정식을 `resources/js/core/support/scriptSrcPolicy.ts` 로 분리해 런타임 SSoT 를 하나로 두었다. `TemplateApp` 의 private 4개(`isAllowedScriptSrc` · `normalizeScriptSrcForOriginCheck` · `extractScriptHost` · `getTrustedScriptHosts`)는 그 모듈로 위임하는 thin delegate 로 남긴다(테스트 seam 보존). `ActionDispatcher → TemplateApp` import 는 순환의존이라 불가능하므로 공유 모듈이 유일한 해법이다.
- 게이트 실패 시 동작은 경로 성격에 맞춘다: 액션(`loadScript` · 확장 자산 재로드)은 `ActionError` 로 실패해 `onError`/`errorHandling` 오류 채널로 전달되고, 레이아웃 `scripts[]` 와 편집기 프리뷰는 종전대로 skip + 경고다.
- `G7Core.asset.isAllowedScriptSrc(url)` 를 공개 seam 으로 노출한다. 코어 로더를 쓸 수 없는 주입(iframe `document.write` 등)이 같은 판정을 재사용하는 통로다. `G7Core.asset.loadScript` 는 미신뢰 URL 을 reject 한다 — 공개 API 계약 변경이다.
- `callExternal`/`callExternalEmbed` 에 심층 방어를 더했다. 해석된 생성자가 `Function`·`eval`·`setTimeout`·`setInterval` 이면 **참조 동일성**으로 거부하고(별칭 전역도 차단), 경로 세그먼트가 `__proto__`/`prototype`/`constructor` 면 `getNestedProperty` 가 `undefined` 를 돌려준다. `callbackSetState` 매핑 키도 같은 판정을 받아, 매핑 한 줄이 `deepMergeWithState` → `setState` 를 타고 앱 전역 객체를 오염시키던 쓰기 경로를 닫았다.

### Fixed

#### 같은 스크립트를 동시에 요청하면 로드 전에 완료 처리되던 문제

- `loadScript` 액션이 in-flight 를 추적하지 않아, 2번째 호출이 "DOM 에 태그가 있다" 는 이유로 **1번째 로드가 끝나기 전에** 즉시 완료됐다(실측 0ms resolve). 그 호출자의 `onLoad` 는 SDK 전역이 아직 없는 시점에 실행되어 아무 일도 일어나지 않았고, 예외도 콘솔 에러도 남지 않았다.
- 이제 `scriptId` 별 공유 Promise 를 두어 태그는 하나만 만들고, 동시 호출자 모두 그 태그의 `onload` 이후에 완료된다. 공유 Promise 는 "로드 완료" 만 담고 `onLoad` 는 호출자별로 각자 실행한다. dispatcher 가 만들지 않은 외래 태그는 로드 상태를 식별할 수 없으므로 종전대로 완료로 간주한다.

#### 확장 핸들러 재로드에서 script 가 이미 있으면 CSS 까지 건너뛰던 문제

- `reloadModuleHandlers`/`reloadPluginHandlers` 의 `assets.js` 기존재 early `return` 이 뒤따르는 CSS 로드까지 통째로 건너뛰었다. CSS 블록이 `if (assets.js)` 안에 중첩돼 있어 **CSS 만 있는 확장**은 아예 스타일이 붙지 않았다. 이제 JS 만 건너뛰고 CSS 는 형제 블록에서 독립적으로 처리한다.
- 두 핸들러의 원시 `<script>`/`<link>` 생성을 `loadScriptWithRetry`/`loadStylesheetWithRetry` 로 교체했다. 실패한 element 를 남기지 않으므로 잔존 태그가 다음 시도를 조기 완료시키지 않는다.

#### 확장 CSS 를 동시에 요청하면 `<link>` 가 중복 생성되던 문제

- `ModuleAssetLoader.loadCSS` 만 in-flight Promise 공유(`loadingPromises`)가 없어 같은 확장의 CSS 동시 요청이 `<link>` 를 중복 생성했고, 재시도 로더가 기존 element 를 제거하면서 서로의 시도를 지웠다. 키는 `module-css-{id}` 로 둬 `loadJS` 의 raw identifier 키공간과 겹치지 않게 한다. 실패 시 throw 하지 않는 기존 계약은 유지한다.

### Changed

- 동의 관리(gdpr) preblocker 가 차단한 스크립트는 `loadScript` 액션에서 **오류가 아니라 미완료 상태**로 끝난다(`false` 반환). 태그를 붙이지 않고 캐시·in-flight 에도 기록하지 않으므로, 동의 후 다시 디스패치하면 정상 로드된다. `onLoad` 는 실행되지 않는다.

## [engine-v1.63.5] - 2026-09-02

### Fixed

#### 커스텀 핸들러가 기록한 값이 요청 body 에 실리지 않던 문제

- 커스텀 핸들러가 받는 `context.setState` 는 **저장소 A**(React `localDynamicState`)만 갱신했다. engine-v1.63.3 이 sequence 후속 액션의 `_local` 을 live B 기준으로 바꾼 뒤로, 저장소 B 에 이미 그 키가 있으면 `addMissingLeafKeys` 보충 대상에서 빠져 **A 의 값이 조용히 유실**된다. 상품상세에서 옵션을 고르면 화면에는 담긴 항목이 그대로 보이는데 `POST …/checkout` body 가 `{"direct_items":[]}` 로 나가 422 가 났고, 「장바구니 담기」는 클라 가드에 걸려 요청조차 나가지 않았다. 예외도 콘솔 에러도 없었다.
- 엔진이 스스로 선언한 이중 저장소 불변조건(`performStateUpdate` 상단 주석)은 "B 가 정본, A 는 쓰는 시점에 강제로 일치시키는 미러" 다. engine-v1.63.3 의 중재 규칙은 그 선언과 일치하므로 **그대로 두고**, 그 규칙을 어기던 쓰기 경로를 규칙에 맞췄다.
- 커스텀 핸들러에게 넘기는 `setState` 를 A/B 양쪽에 쓰는 writer 로 승격한다. 래퍼는 `handleCustomAction` **한 곳**에만 싣는다 — 컨텍스트 생성 지점에서 감싸면 그 컨텍스트가 `handleOpenModal` 을 통해 `__g7LayoutContextStack` 으로 새고, 그 스택을 읽는 부모 스코프 경로 4곳이 오염된다.
- 미러는 `G7Core.state.setLocal({ render:false })` 로 수행해 `__g7PendingLocalState` · `__g7ForcedLocalFields` · `__g7SetLocalOverrideKeys` · **`__g7SequenceLocalSync`** 를 함께 갱신한다. 마지막 것이 핵심이다 — `handleSequence` 는 커스텀 핸들러 뒤에 오직 그 변수로만 `currentState` 를 갱신하는데, `context.setState` 경로는 그 변수를 전혀 건드리지 않아 엔진이 마련한 전파 장치가 사문화돼 있었다.
- 종전 동작을 유지하는 제외 조건: 함수형 업데이터, `scope: 'parent' | 'root'`, 모달 컨텍스트 스택이 있는 경우(사례 29), `merge: 'replace'`(사례 17), payload 에 `errors` 키 또는 `File`·`Blob`·`Date` 같은 non-plain 객체, `__templateApp`/`setLocal` 부재(테스트·프리뷰 폴백).
- `__mergeMode` 를 명시한 호출은 `__g7ForcedLocalFields` 를 **얕은 스프레드**로 재보정한다. `setLocal` 은 깊게 병합하는데 저장소 A 경로는 얕은 스프레드여서, 사례 19 의 2차 수정(`currentSelection: {}` 리셋)이 깊은 병합에서는 무효화된다.

#### 저장소 A 에만 쓰던 나머지 경로 정리

- `resultTo: { target: '_local' }` · isolated 폴백 · `setState` 기본 분기 · `handleSetError` · `callExternal`/`callExternalEmbed` 콜백 · `loadFromLocalStorage` · `FormContext.updateByScope` 가 저장소 B 도 함께 갱신한다.
- `loadingActions`(apiCall 로딩 플래그)와 `$parent`/`$root` 스코프 쓰기는 대상에서 제외한다. 전자는 apiCall 을 발화한 컴포넌트 자신의 일시적 표시 플래그라 페이지 단위 슬롯에 실으면 다른 컴포넌트로 새고 해제가 되지 않으며, 후자는 `_local` 정본이 아닌 다른 슬롯을 노린다.

### Changed

- 이중 저장소 계약을 경로별 **양방향 쌍**(`[이중저장소 A→B]` / `[이중저장소 B→A]`)으로 고정하는 테스트를 추가했다. 한 방향만 시험하면 반대 방향 회귀가 초록으로 통과한다 — 사례 41 은 B→A 축, 사례 42 는 A→B 축으로 각각 그렇게 새어 나갔다.

## [engine-v1.63.4] - 2026-09-01

### Fixed

#### 자동바인딩 키입력이 편집기 본문을 서버 원본으로 되돌리던 문제

- 자동바인딩(`performStateUpdate`)이 `__g7PendingLocalState` 에 **저장소 A 기반 전체 스냅샷**을 그대로 대입했다. 그 base(`parentFormContext.state`)는 `extendedDataContext` useMemo 의 결과라, `setLocal({ render:false, selfManaged:true })`(CKEditor5 등)이 저장소 B 에만 쓴 뒤 memo 가 재계산되지 않은 구간에서는 **편집 이전 스냅샷으로 고정**된다. 이어지는 `setLocal` 이 `currentSnapshot = pendingState || baseLocal` 로 그것을 채택해 저장소 B 를 통째 교체하면서 편집분이 사라졌다.
- 이제 pending 은 렌더러가 화면을 만드는 순서(`dataContext._local → dynamicState → __g7ForcedLocalFields`)와 같게 합성한다(`composeAutoBindingPendingSnapshot`). pending 은 `getLocal()` 이 읽는 "화면과 같은 전체 스냅샷" 이므로 이 정합이 맞다. 방금 입력한 경로는 마지막에 다시 얹어, 오버레이의 직전 값이 입력을 되돌리지 못하게 한다.
- 성립 조건에는 **memo deps 와 무관한 리렌더**가 선행해야 한다(브라우저 실측: 폭 변경). 그것이 없으면 손실이 없다 — 리사이즈 없는 대조군은 정상이다. engine-v1.63.3(공개#130)이 저장 클릭 경로를 고쳤다면 이번 수정은 **그 앞의 키입력 경로**를 고친다.
- 작성 화면은 `내용은 필수입니다` 422 로, **수정 화면은 성공 토스트와 함께 서버 원본이 저장되어** 편집분이 조용히 사라졌다. 화면의 편집기에는 고친 내용이 그대로 보이고 콘솔 에러도 없었다.
- 저장소 A 경로(`parentFormContext.setState`)와 `setLocal` 의 base 우선순위는 **건드리지 않는다**. 전자는 2026-04-22 에 로그인 폼 email 손실로 철회된 수정의 자리이고, 후자는 `_localInit`(engine-v1.49.2)이 초기 데이터를 pending 에만 실어 두는 구간을 깨뜨린다.

## [engine-v1.63.3] - 2026-09-01

### Fixed

#### 리사이즈 후 저장 시 편집기 본문이 저장소 B 와 sequence 반환값에서 함께 사라지던 문제 (공개#130)

- `handleSetState` 의 COMPONENT 분기가 `_global._local`(저장소 B)을 동기화할 때, base 를 저장소 A 계열 전체 스냅샷 대신 **live B + 변경 키**로 삼는다. `setGlobalState` 는 `_local` 을 얕게 병합하므로 이 동기화는 patch 가 아니라 **통째 교체**였고, A 가 아직 받지 못한 값이 조용히 사라졌다. 정답 선례는 같은 파일의 dot-notation 경로(engine-v1.58.2)이며 그 주석이 이 경로를 위험으로 지목하고 있었다.
- **같은 분기의 반환값도 live B 기반으로 신선화한다.** 요청 body 는 저장소 B 를 읽지 않는다 — sequence 의 `currentState`(= 이 반환값)에서 온다. B 쓰기만 고치면 B 는 지켜지지만 저장은 여전히 422 가 났다.
- A 가 값을 못 받는 대표 경로는 `setLocal({ render:false, selfManaged:true })`(CKEditor5 등 자체 DOM 관리 플러그인)다. 이 호출은 React 렌더를 한 번도 일으키지 않아, `extendedDataContext` useMemo 가 재계산되지 않고 `context.state` 가 입력 이전 스냅샷으로 고정된다. 여기에 **브레이크포인트를 넘지 않는 폭 변경**(19px 로 재현)이 겹쳐 `__g7PendingLocalState` 가 null 이 되면 base 가 stale A 로 떨어졌다.
- 예외도 콘솔 에러도 남지 않는 결함이었다 — 작성 화면은 422, **수정 화면은 성공 토스트와 함께 직전 본문이 저장되어 편집분이 사라졌다.**
- 제외 조건은 종전 동작을 유지한다: `merge:"replace"`(의도적 리셋 · 사례 17), 모달 컨텍스트 스택이 있는 경우(사례 29), `__templateApp` 부재(v1.50.4 호환 폴백). `merge:"shallow"` 는 제외하지 않는다 — 현행 shallow 는 리프 컴포넌트의 부분 상태를 base 로 써서 오히려 이 결함에 더 노출돼 있었다.
- 두 쓰기 경로(B 쓰기 · 반환값)가 같은 규칙으로 저장소 A 전용 키(`loadingActions` 등)를 보충한다. 규칙이 갈리면 나중에 소비자가 생길 때 어느 경로를 탔느냐로 결과가 달라진다.

#### `setParentLocal` 이 모달에서 부모로 값을 올릴 때 저장소 B 를 통째 교체하던 문제

- `setParentLocal` 은 부모 컨텍스트의 **저장소 A**(`parentEntry.state._local`)를 base 로 만든 값을 그대로 `setGlobalState({ _local: ... })` 에 넘겼다. 위와 같은 얕은 병합 특성 때문에 이 쓰기도 patch 가 아니라 통째 교체였고, 부모가 페이지 루트일 때 그 A 스냅샷은 B 보다 뒤처져 있을 수 있다(사례 21). 이제 B 에는 live B + 변경 키만 얹고 A 전용 키는 보충한다.
- 저장소 A 경로(`parentEntry.setState`)와 `__g7PendingLocalState` 는 종전 그대로다 — 그쪽 base 까지 B 기반으로 바꾸면 React 전용 배열이 B 초기값으로 덮이는 사례 22 위험이 생긴다. `merge:"replace"` 는 여기서도 제외한다(사례 17).

### Changed

- `addMissingLeafKeys` 를 `helpers/StateMerge.ts` 로 옮겨 `G7CoreGlobals` 와 `ActionDispatcher` 가 공유한다. `G7CoreGlobals` 가 이미 `ActionDispatcher` 를 import 하고 있어 역방향 값 import 가 런타임 순환이 되기 때문이며, 동작은 원문 그대로다.

## [engine-v1.63.2] - 2026-08-27

### Fixed

#### 정적 게시본이 200 인데 본문이 손상된 경우 폴백하지 못하던 문제 (공개#122)

- `fetchStaticFirst()` 가 정적 응답의 본문이 **JSON 으로 파싱되는지까지** 확인한 뒤 돌려준다. 종전에는 `response.ok` 만 보았는데, 디스크가 가득 찼거나 quota 를 넘긴 상태에서 만들어진 게시본은 내용이 중간에 잘린 채로도 웹서버가 정상 200 으로 서빙한다. 그러면 폴백이 걸리지 않은 채 호출부의 `response.json()` 이 예외를 던지고, 그 지점에는 폴백 계층이 없어 화면 전체가 뜨지 않았다 — 정적·API·태그 3층 폴백이 유일하게 개입하지 못하던 경로다. 이제 손상이 확인되면 종전 API 로 폴백하고, 폴백 사실을 콘솔 경고 한 줄로 남긴다(조용한 폴백 금지).
- 검증을 위해 본문을 읽더라도 호출부가 그대로 다시 소비할 수 있다 — 응답 본문은 1회용 스트림이라, 읽고 그대로 돌려주면 호출부에서 빈 본문이 된다.

## [engine-v1.63.1] - 2026-08-27

### Fixed

#### 정적 게시 미스에서 운영자 추가 자산이 복구되지 않던 문제 (공개#123)

- `staticToLegacy()` 가 세 확장 타입을 모두 역변환한다 — 종전에는 `templates/{id}/assets/**` 만 처리했다. 모듈·플러그인의 `custom/**` 도 같은 형태(`{type}/{id}/assets/**`)로 게시되는데 그 규칙이 없어, 게시본이 GC(현재+직전 1개 보존)로 사라지면 되돌릴 주소를 만들지 못했다. blade 인라인 복구기(`partials/asset-url-recovery.blade.php`)도 동형으로 갱신했다 — 두 구현이 갈리면 코어 번들 로드 전 경로만 조용히 다르게 동작한다.
- `ModuleAssetLoader.loadCustomAssets()` 가 정적 → 종전 API 폴백 계층을 갖는다. 형제 경로(`loadBundleCss`)는 이미 갖고 있었고 이 경로만 비어 있었다: 정적 URL 이 404 가 확정된 뒤에도 같은 URL 을 3회 재시도할 뿐이라 복구가 원리상 불가능했고, 화면은 정상 렌더되면서 운영자가 덧붙인 스타일만 조용히 빠졌다.
- 자산 실패 배너의 [다시 시도]가 **복구 가능한 주소**를 다시 부른다. 종전에는 정적 미스로 실패한 경우에도 원본 정적 URL 을 넘겨, 버튼은 있는데 눌러도 구조적으로 항상 실패했다.

## [engine-v1.63.0] - 2026-08-26

### Added

#### 서버가 심은 템플릿 externals 의 로드 실패 표면화 (공개#123)

- `drainExternalAssetFailures()` 신설 — 템플릿 `externals`(아이콘 폰트 CSS·웹폰트·부팅 스크립트)는 서버가 HTML 에 직접 심으므로 엔진 번들보다 먼저 평가된다. 실패해도 자바스크립트에는 아무 신호가 오지 않아, engine-v1.62.0 이 세운 실패 표면화 계층이 **이 경로만 통째로 비어 있었다**: 아이콘 58개가 0×0 으로 사라진 화면이 배너도 로그도 없이 남았고(아이콘만으로 조작하는 버튼이 있는 화면에서는 곧 조작 불능), 자체 서버 로그에도 흔적이 없어 운영자가 원인을 특정할 수 없었다. 이제 각 태그의 `onerror` 가 부트스트랩 대기열에 쌓이고, 엔진이 뜨면 그 대기열을 배너로 흘려보낸 뒤 이후 실패용 sink 를 건다. 배너의 [다시 시도]는 해당 태그를 캐시 무효화 쿼리와 함께 다시 심어 복구되면 배너를 해제한다.
- 힌트(`preload`/`preconnect`/`dns-prefetch`)는 대상에서 제외한다 — 실패해도 화면 기능이 사라지지 않으므로, 여기까지 알리면 안내가 잡음이 되어 정작 조작 불능을 만드는 실패가 묻힌다.

#### 커스텀 자산 관리가 모듈·플러그인까지 확장 (공개#123)

- 편집기 [커스텀 자산] 모달이 **대상 선택기**를 갖는다 — 편집 중인 템플릿과 활성 모듈·플러그인을 오간다. 같은 기능이 확장 타입에 따라 화면에서 되고 안 되면 운영자는 그 이유를 알 수 없고, 모듈·플러그인 `custom/` 은 그동안 FTP 말고 경로가 없었다.
- 관리 API 가 확장 공통 엔드포인트(`/api/admin/extensions/{type}/{id}/custom-assets`)로 재편됐다. 타입별로 나누면 같은 검증·문서·테스트가 세 벌로 갈리고, 그중 하나만 약해지면 그 경로가 조용한 우회로가 된다.
- 대상을 바꾸면 이전 확장의 선택·초안을 버린다. 남겨 두면 A 확장에서 열어 둔 본문을 B 확장에 저장하게 되고, 경로가 유효하면 서버는 정상 200 으로 받아들인다.

### Changed

#### 레이아웃 편집기 번들 로드의 재시도 계층 + 실패 문구 정리 (공개#123)

- `loadLayoutEditorBundle()` 이 `loadScriptWithRetry` 를 쓴다 — 이 경로만 재시도 계층이 없어(원시 `<script>` + `onerror` 1회), 일시적 네트워크 유실 한 번에 편집기가 통째로 열리지 않았다. 다른 모든 자산 경로(레이아웃 스크립트·확장 병합 번들·CSS)가 이미 이 로더를 쓰고 있었다.
- 실패 화면 문구에서 번들 경로를 걷어냈다. 종전에는 `편집기 번들 로드 실패: /build/core/layout-editor.min.js` 처럼 내부 배치 구조가 그대로 노출됐는데, 사용자가 고칠 수 있는 정보가 아니다. 경로는 콘솔 로그로만 남기고, 화면에는 다음 행동(네트워크 확인 · 새로고침)을 안내한다.

## [engine-v1.62.0] - 2026-08-25

### Added

#### 구동 자산 자체 제공 seam + 로드 실패 표면화 (공개#123)

- `networkResilience.loadStylesheetWithRetry()` 신설 — `loadScriptWithRetry` 와 동형(3시도·지수 백오프·재시도 전 element 제거·**최종 실패 시 reject**). CSS 경로만 이 계층이 없어 실패가 통째로 무음이었다: `onerror` 를 아예 걸지 않거나 `resolve()` 로 삼켜, 스타일이 붙지 않은 화면(아이콘 소실·본문 서식 붕괴)이 오류 없이 남았다.
- `G7Core.asset.{template,templateDir,module,plugin,convertToCurrentMode,loadScript,loadStylesheet}` 신설 — 확장 IIFE 번들은 코어의 `assetUrl.ts` 를 import 할 수 없어 URL 을 문자열로 조립하는 수밖에 없었고, 그 조립은 자산 URL 이중 모드(확장자를 정적 location 이 가로채는 서버)에서 그 자산만 404 로 만든다.
- `templateAssetDir()` — AMD 로더·워커처럼 **디렉토리 접두에 파일명을 이어 붙이는** 소비자용. 정적 게시본이 있으면 그 실경로를 우선하고(모드와 무관하게 하위 파일이 해석된다), 없으면 확장자 형태 API 경로를 돌려준다. 확장자를 가로채는 서버에서는 후자가 404 이므로 소비자가 폴백을 갖춰야 한다.
- `G7Core.assets.{notifyFailure,clearFailure,clearAll,getFailures,retryAll}` + `assets/AssetFailureNotice.ts` — 자산 로드 실패를 사용자에게 알리고 재시도를 제공한다. **호스트 컴포넌트에 의존하지 않고 DOM 에 직접 주입**한다: Toast·Modal 은 베이스 레이아웃이 마운트한 호스트가 있어야 뜨는데, 독립 레이아웃(`extends` 없음 — 예: `admin_login.json`)에는 그 호스트가 없고 자산 실패는 바로 그런 화면에서도 알려야 한다. 테마 색은 일괄 문자열(cssText)이 아니라 개별 프로퍼티로도 못 박는다 — 파서가 모르는 선언 하나로 전체가 버려지는 환경에서 배너가 배경 없이 뜨면 안내로서 기능하지 못한다.
- `ModuleAssetLoader.loadCustomAssets()` + `parseCustomAssetsFromConfig()` — 운영자가 확장 `custom/` 에 덧붙인 자산을 확장 병합 번들 **뒤**에 로드한다. CSS 는 나중에 온 규칙이 이기므로 앞에 붙이면 운영자의 재정의가 확장 스타일에 밀린다.

### Changed

- `TemplateApp.loadLayoutScripts` — ① same-origin 경로에 `convertToCurrentMode` 적용(종전 미적용: 확장자를 가로채는 서버에서 자체 제공 자산이 404) ② `loadScriptWithRetry` 로 교체 ③ 최종 실패를 `failedLayoutScripts` 에 기록하고 안내 배너로 표면화. "한 스크립트의 실패가 나머지 로드를 막지 않는다" 는 기존 계약은 유지한다.
- `ModuleAssetLoader` 의 `loadCSS`/`loadBundleCss` 가 재시도 계층을 갖는다. 최종 실패는 `failedCssAssets` 와 안내 배너에 남기되 **throw 하지 않는다** — 스타일이 없어도 화면은 동작하므로 한 확장의 CSS 실패로 나머지 확장 로드를 중단시키지 않는다. 병합 CSS 의 정적 게시 미스 폴백은 종전 "같은 `<link>` 의 href 1회 교체"(재시도 예산 없음)에서 레거시 URL 에 대한 정규 재시도로 바뀌었다.

## [engine-v1.61.0] - 2026-08-25

### Added

#### 부트스트랩 리소스 정적 게시(bake) 우선 로더 + API 폴백 (공개#122)

- 서버가 병합 결과물(routes/lang/components)을 캐시 버전 디렉토리(`/build/ext/{v}/…`)에 실파일로 게시하면, blade 가 `window.G7Config.staticBase` 를 주입하고 프론트 로더가 그 정적 경로를 **우선** 시도한다. 정적 응답이 `!ok`(부분 게시·GC 직후 404 포함)이거나 네트워크 실패면 **즉시** 종전 API URL 로 폴백한다 (`fetchStaticFirst` — legacy 측은 기존 `fetchWithRetry` 네트워크 복원력 유지, 폴백 발생은 console.warn 1줄로 관측 가능).
- `assetUrl.ts` 에 `extStaticBase()`/`extStaticVersion()`/`extStaticUrl()`/`staticToLegacy()` 추가 — 서버측 `AssetUrl` 의 게시 트리 규약과 경로 규칙 1:1. `staticBase` 미주입(비프로덕션/kill-switch/미게시)이면 전 리소스가 종전 API 직행으로, 기존 동작과 바이트 동일하다.
- 소비자 전환: TemplateApp routes(초기 burst + 핸드셰이크 재로드 — 재로드는 새 버전 정적 경로 조합, 미게시 시 legacy 폴백) · TranslationEngine lang(`bustCache` 재로드는 목적상 legacy 직행) · ComponentRegistry components(편집기 v0 경로는 legacy 유지).
- 태그 계층 자가 복구: `asset-url-recovery` 파샬에 `staticToLegacy` 역변환 추가 — 실패한 `/build/ext/{v}/…` 태그 자산(`<link>`/`<script>`)을 종전 `/api/…` URL 로 1회 전환한다 (GC 된 구버전 자산을 참조하는 캐시된 HTML 방어, `/build/core/**` 는 계속 변환 제외, 단방향 1회·자동 reload 금지 불변식 유지).
- `ModuleAssetLoader` 확장 병합 번들(JS/CSS)도 동일 폴백 — 정적 번들 URL 은 1회만 시도하고 미스 시 `staticToLegacy` + `convertToCurrentMode` 로 종전 API URL 에 합류한다 (JS 는 기존 재시도 예산을 레거시에서 이어가고, CSS 는 같은 `<link>` 의 href 를 1회 교체). 종전에는 같은 정적 URL 만 재시도해 게시본 소실 시 확장 핸들러가 조용히 전부 미등록되었다.
- 그 역변환 결과는 언제나 확장자 형태이므로, 확장자 없는 형태로 이미 확정된 모드에서는 결과를 다시 `toExtensionless` 로 넘긴다. 확장자 주소를 가로채는 서버(자산 URL 이중 모드의 대상)에서 CSS `<link>` 는 교체 예산이 1회뿐이라, 그 한 번이 확장자 형태로 끝나면 스타일이 영구히 붙지 않았다 (`<script>` 는 재시도 예산이 남아 다음 시도에서 모드 전환 분기가 발동하므로 영향 없음).

### Fixed

#### stale 캐시버전 재방문의 부트 이중 로드 (공개#122)

- localStorage `g7_cache_version` 이 stale 이면 첫 burst 가 구버전 `?v` 로 나가고, config 핸드셰이크가 routes 재로드 + lang(ko·en) `_=` 버스터 재다운로드를 유발했다 (~500KB 중복, 부트 ~1.3s 연장). blade 는 이미 현재 버전을 `G7Config.cache_version` 으로 주입하고 있었으므로, TemplateApp 의 캐시 버전 시드를 **blade 주입값 우선**(부재 시 localStorage 폴백)으로 교체하고, 핸드셰이크 재로드 판정 기준을 "이번 burst 가 실제 사용한 버전" 으로 바꿨다. 렌더~부트 사이 bump 는 종전대로 핸드셰이크가 복구한다.
- `ComponentRegistry.loadComponents()` 에 옵셔널 `cacheVersion` 파라미터를 추가해 components.json 요청에 `?v` 를 부착하고, 정적 manifestCache 키에 버전을 포함해 확장 라이프사이클 전후의 stale 매니페스트 교차 오염을 막았다 (편집기 경로는 버전 미전달 — v0 캐시 키 + 무버전 URL 하위 호환).

## [engine-v1.60.6] - 2026-08-22

### Fixed

#### 정규식 lookbehind 로 인한 구형 Safari 전면 부팅 실패

- `DataBindingEngine` 의 정규식 2건(`preprocessTranslationTokens` · `extractVariablesFromExpression`)이 ES2018 lookbehind(`(?<!...)`)를 쓰고 있었다. 정규식 **리터럴**은 스크립트 파싱 단계에서 검증되므로, lookbehind 를 모르는 엔진(WebKit 은 Safari 16.4 에서 구현)은 코어 엔진 번들을 **한 줄도 실행하지 못한다.** 번들은 `async`/`defer` 없는 동기 classic 스크립트라 폴백 경로도 없어, iOS 15 대 기기에서 사이트가 통째로 뜨지 않았다.
- 두 정규식을 lookbehind 없는 형태로 교체했다 — 선행 따옴표/구분자를 **소비**한 뒤 캡처 그룹으로 분기한다. 식별자 패턴은 구분자가 `match[1]`, 식별자명이 `match[2]` 로 이동했다.
- 동작은 완전히 동일하다: 무작위 200,034 표본(손으로 고른 경계 케이스 34건 포함) 퍼징에서 교체 전/후 결과 불일치 0건.
- 이 2건이 유일한 병목이었다 — 제거 후 코어 엔진 번들의 파싱 하한이 Safari 16.4 → 14.1 로 내려간다(esbuild 타깃 판정). 빌드 타깃 하향은 해법이 아니다: esbuild 는 lookbehind 를 `new RegExp(...)` 로 옮길 뿐이라 파싱 오류가 **런타임 오류로 이동**한다.
- 재발 방지: 배포 JS 산출물의 브라우저 하한 초과 문법을 정적 검사가 차단한다. 특히 부팅 임계 번들(코어 엔진 · 템플릿 컴포넌트)은 하한과 같은 버전이라도 정규식 리터럴 전용 문법을 금지한다 — 이 두 파일이 파싱되지 않으면 안내 화면조차 렌더되지 않기 때문이다.

## [engine-v1.60.5] - 2026-08-19

### Fixed

#### 화살표/함수 파라미터 배열 구조분해 미지원 회귀 (장바구니/바로구매 불능·권한 computed 공백)

- engine-v1.60.0 의 SafeExpressionEvaluator 교체가 구 평가기(`new Function`)가 허용하던 **화살표·함수 파라미터의 배열 구조분해**(`([k, v]) =>`, `([, vid]) =>`)를 수용하지 않아, 해당 문법을 쓰는 표현식이 전부 `Expected ")" but found "=>"` 로 파싱 실패했다. 액션 params 는 미평가 원문 문자열 그대로 서버에 전송되어 422 가 되고(스토어프론트 장바구니 담기·바로 구매가 전 상품에서 불능), 게시판 환경설정의 권한 기본값 computed 4종이 계산되지 않아 권한 섹션이 비었으며, 플러그인 설정·이커머스 폼의 검증 오류 표시(`([field, messages]) => …`)도 발화 시점에 같은 실패에 걸리는 상태였다. 저장소 레이아웃 54개 파일 104곳이 이 문법을 사용 중이었다.
- `tryParseParamList` 에 배열 패턴(식별자 + 홀/elision, 파라미터 기본값 조합 포함)을 추가하고 `bindParams` 가 JS iterator 시맨틱(비-iterable 은 TypeError)으로 분해 바인딩하도록 했다. 중첩 패턴·rest·객체 패턴은 배포 레이아웃 사용 0건이라 지원하지 않는다(발견 시 arrow 아님으로 안전 되돌림).
- 회귀 잠금: 사용 형태 전수(단일/쌍/홀/기본값/function 선언 파라미터/실전 `_purchase_card.json` 본문·게시판 권한 computed·검증 오류 표시) 단위 테스트 + 배포 번들 E2E(`destructuring_param`) 추가.

## [engine-v1.60.4] - 2026-08-14

### Security

#### legacy 접근자를 통한 프로토타입 도달 차단

- `Object` facade 에서 `getPrototypeOf`/`setPrototypeOf`/`defineProperty` 를 제거했지만, 같은 능력을 **모든 객체가 상속으로 제공하는** `__lookupGetter__`/`__lookupSetter__`/`__defineGetter__`/`__defineSetter__` 로 되찾을 수 있었다. 이 4종은 프로퍼티를 **키가 아니라 문자열 인자**로 지목하므로 키 정규화(`normalizeKey`)를 원리상 거치지 않는다. 네 이름을 금지 프로퍼티에 추가해 dot·computed·문자열 조립 형태를 한꺼번에 막았다.
- 임의 코드 실행(RCE)으로는 이어지지 않았다 — `Function`/`eval` 도달은 여전히 `constructor` 키를 요구하고 그 경로는 이미 차단되어 있었다. 막은 것은 **페이지 전역 프로토타입 오염과 빌트인 메서드 변조/삭제로 인한 전역 장애**다.
- `Object.assign` 이 source 의 `__proto__` 키로 대상의 프로토타입을 바꾸던 경로도 닫았다. 네이티브 `assign` 은 대입(`[[Set]]`) 이라 `JSON.parse('{"__proto__":…}')` 결과를 합칠 때 setter 가 깨어났다 — 이제 항상 own 데이터 프로퍼티로 정의하며, 금지 키는 복사하지 않고 거부한다.
- 저장측 검증과 정적 검사에도 같은 패턴을 넣어 세 계층을 맞췄다. 배포 레이아웃 전수에서 이 4개 이름 사용은 0건이라 정상 표현식이 막히는 회귀는 없다(`toLocaleString`·`Object.assign`·`Object.create` 정당 사용은 그대로 동작).

## [engine-v1.60.3] - 2026-08-14

### Security

#### 선행 슬래시 런도 authority 로 접어 판정 (engine-v1.60.2 후속)

- v1.60.2 의 정규화는 백슬래시를 슬래시로 바꾸기만 해서, `/\/host/x.js` 가 정규화 후 슬래시 3개(`///host/x.js`)가 됐다. 브라우저는 선행 슬래시가 몇 개든 authority 시작으로 접으므로(`///host` ≡ `//host`, `https:///host` ≡ `https://host`) 이 형태도 외부 호스트에서 로드된다. 정규화에 **선행 슬래시 런 접기**를 추가해 런타임·저장측·정적 검사 세 계층이 같은 호스트를 보도록 맞췄다.
- 경로 중간의 연속 슬래시(`/js//a.js`)는 브라우저도 경로로 두므로 건드리지 않는다(과차단 없음).
- 이 형태의 실질 영향은 저장측이었다 — 런타임은 `new URL` 로 호스트를 뽑아 이미 올바르게 판정하고 있었고, 저장측 신뢰 호스트 추출만 갈려 있었다(코어 `TrustedScriptHosts` 수정분 참조).

## [engine-v1.60.2] - 2026-08-14

### Security

#### `scripts[].src` same-origin 판정의 authority 우회 차단 (KVE-2026-1915 B-2 후속)

- 원격 스크립트 차단이 `//` 접두·scheme 존재·`/` 시작이라는 **문자열 접두 검사**로만 same-origin 을 판정했다. 그런데 브라우저 URL 파서는 (a) 파싱 전에 ASCII tab·개행을 제거하고 (b) http/https 에서 백슬래시를 슬래시와 동등하게 처리하므로, `/\/evil.com/x.js` · `/\evil.com/x.js` · `/{tab}/evil.com/x.js` 같은 형태가 검사를 통과한 뒤 실제로는 `https://evil.com/x.js` 로 해석되어 **선언되지 않은 외부 스크립트가 그대로 로드**됐다(실측: `new URL` 로 6형태 전부 외부 origin 해석).
- 판정 전에 브라우저와 동일하게 정규화(tab·LF·CR 제거 → 백슬래시를 슬래시로)한 뒤 접두 검사를 적용하도록 고쳤다. 경로 중간의 백슬래시·탭(`/js/a\b.js`)은 authority 를 만들지 않으므로 종전대로 same-origin 으로 통과한다(과차단 없음).
- 저장측(`SafeLayoutExpressions`·`NoExternalUrls`)과 정적 검사(`layout-scripts-src-same-origin`)도 동일 정규화를 공유한다 — 세 계층이 같은 판정 로직을 쓰고 있었으므로 한 형태로 셋이 함께 뚫려 있었다.

#### 화이트리스트 전역의 `Object.assign`/`freeze` 변조 차단

- `delete` 는 화이트리스트 전역(`Math`/`JSON`/`Date` 등)을 identity 로 차단하는데, facade 에 남긴 `assign`/`freeze` 는 대상을 검사하지 않아 `Object.assign(Math, { floor: … })` 로 **공유 전역을 영구 변조**할 수 있었다. 화이트리스트 전역은 실제 전역 참조를 노출하므로 그 변조는 페이지 전체(엔진·모듈·플러그인)에 지속된다. 두 메서드에도 `delete` 와 동일한 대상 검사를 적용했다. 일반 객체 대상 `assign`/`freeze` 는 그대로 동작한다.

## [engine-v1.60.1] - 2026-08-14

### Security

#### 화이트리스트 평가기의 비-문자열 computed 키 · Object 리플렉션 static 을 통한 샌드박스 탈출 차단 (KVE-2026-1915)

- `SafeExpressionEvaluator` 의 프로퍼티 접근 하드닝이 **문자열 키만** 검사해, 배열/객체 키가 `''[['constructor']][['constructor']]('code')()` 처럼 JS ToPropertyKey 강제변환으로 `constructor` 에 도달하던 탈출을 막지 못했다. 키를 접근 전에 **1회 정규화**(심볼 외 `String()` 강제변환)한 뒤 금지 프로퍼티(`constructor`/`__proto__`/`prototype`)를 차단하고 그 정규화된 원시 키로만 접근하도록 고쳤다 — 배열·중첩 배열·객체 `toString` 강제변환·문자열 조립 등 모든 우회 형태가 접근 시점에 거부되며 재변환(TOCTOU) 여지도 없다. `evalMember`/`evalCall`/`delete` 세 경로 모두 적용.
- 화이트리스트 전역 `Object` 를 네이티브 그대로 노출해 `Object.getOwnPropertyDescriptor(Object.getPrototypeOf(String), 'constructor').value` 로 Function 에 도달하거나 `Object.setPrototypeOf`/`defineProperty` 로 프로토타입을 오염시킬 수 있었다. 이 static 들은 프로퍼티 키가 아니라 **문자열 인자**로 프로퍼티를 지목하므로 키 정규화로는 잡히지 않는다. 리플렉션·프로토타입·디스크립터 계열 static 을 제거하고 순수 데이터 계열(`keys`/`values`/`entries`/`assign`/`fromEntries`/`create`/`freeze`/`isFrozen`)만 노출하는 facade 로 교체했다. `create` 는 프로토타입/디스크립터를 읽지도 쓰지도 않아(신규 객체 생성만) 탈출 벡터가 아니며, 레이아웃이 `Object.assign(Object.create(null), …)` 로 정당하게 사용한다.
- 저장측(`app/Rules/SafeLayoutExpressions.php`)·정적 검사(`layout-expression-dangerous-token`)도 동형으로 넓혔다: 금지 프로퍼티 이름의 따옴표 문자열을 위치 무관 차단(computed 키 `['constructor']`·중첩 배열 키 `[['constructor']]`·리플렉션 문자열 인자 `…, 'constructor')` 포함), Object 리플렉션 static 이름 차단. 문자열 조립 난독화(`['const' + 'ructor']`)는 정적 토큰 매칭이 불가능하므로 런타임 인터프리터가 최종 게이트다.

## [engine-v1.60.0] - 2026-08-14

### Fixed

#### 표현식 평가기가 statement 본문(IIFE)을 거부해 저장이 원문 문자열로 전송되던 회귀 (KVE-2026-1915 후속)

- engine-v1.59.0 에서 `new Function` → `SafeExpressionEvaluator`(AST 인터프리터)로 교체하며, 기존 30개 레이아웃이 쓰던 `(function() { const …; if (…) return {…}; })()` / `(() => { … })()` 형태의 **statement 본문 IIFE** 를 파싱 단계에서 거부하게 됐다. `DataBindingEngine.resolveBindings` 는 평가 실패 시 원본 문자열을 그대로 돌려주므로, 이 식을 body 로 쓰던 저장 액션은 미해석 `{{…}}` 문자열을 서버로 전송했고 서버는 아무것도 저장하지 못한 채 성공(200)을 반환했다. 발현: 이커머스 설정에서 문의 게시판을 지정해도 저장되지 않고, 게시판/관리자 설정 저장, 카테고리 부모 선택 옵션, 배송비 단위 표기 등 동일 형태를 쓰던 화면이 조용히 동작하지 않았다(예외·경고 없음).
- `SafeExpressionEvaluator` 에 함수/화살표 **블록 본문 해석**을 추가했다: 함수 표현식(`function (…) { … }`, 명명 함수 재귀 포함)·화살표 블록 본문·`const`/`let` 선언·`if`/`else`·`for…of`(+`break`/`continue`)·`return`·`try`/`catch`/`finally`·`delete`·기본 파라미터. 모두 인터프리터가 트리워킹으로 실행하며 코드 문자열 컴파일(`eval`/`new Function`)은 여전히 쓰지 않는다.
- 보안 경계는 그대로다 — KVE-2026-1915 의 탈출 벡터는 "function 키워드" 자체가 아니라 `''.constructor.constructor('code')()` 같은 **프로퍼티 체인을 통한 Function 생성자 접근**이었고, 그 차단(`constructor`/`__proto__`/`prototype` 접근, `Function`/`eval`/`Reflect` 등 위험 전역, 비화이트리스트 `new`)은 statement 본문 안에서도 동일하게 적용된다. 함수 표현식은 네이티브 컴파일이 아니라 해석기 클로저로만 실행되므로 새 탈출 경로가 생기지 않는다. 추가로 `delete` 는 화이트리스트 전역 객체(`Math`/`JSON`/`Array` 등)의 프로퍼티를 지우지 못하도록 identity 로 차단한다. 대입(`=`)·증감(`++`/`--`)·복합대입·sequence(`,`)·비트/시프트/거듭제곱 연산자는 계속 거부한다.

## [engine-v1.59.0] - 2026-08-13

### Security

#### 레이아웃 표현식 평가를 화이트리스트 AST 인터프리터로 교체 (KVE-2026-1915)

- 신규 `SafeExpressionEvaluator.ts` — 표현식 문자열을 토크나이저 → Pratt 파서 → AST 트리워킹 인터프리터로 해석한다. `eval` / `new Function` / `with(ctx)` 를 일절 쓰지 않으므로 `''.constructor.constructor('code')()` 형태의 샌드박스 탈출(CWE-184/CWE-94)이 원천 차단된다.
- 위험 지점 3곳을 이 평가기로 통일했다: `DataBindingEngine.evaluateExpression`(주 평가 경로, `TranslationEngine` 의 `$t:` 파라미터 평가 포함 200여 소비처), `TemplateApp.evaluateComputedExpression`(computed), `TemplateApp.evaluateScriptCondition`(scripts[].if). 종전 `evaluateComputedExpression`/`evaluateScriptCondition` 은 `with(ctx)` 로 필터조차 거치지 않아 더 위험했다.
- 차단: `constructor`/`__proto__`/`prototype` 프로퍼티 접근(dot·문자열 리터럴 computed·런타임 해석된 computed 키 모두), `Function`/`eval`/`globalThis`/`window`/`Reflect`/`Proxy` 등 위험 전역, 함수 생성(`function` 키워드), 할당·증감, 비트/시프트/거듭제곱 연산자.
- 호환 유지: 화살표 함수(인터프리터 클로저로 실행), 스프레드(배열/객체/호출인자), optional chaining, 템플릿 리터럴(`${}` 은 같은 인터프리터로 해석), 화이트리스트 생성자의 `new`(`new Date(...)`·`Array.from(new Set(...))` 등 — `Date`/`Set`/`Map`/`WeakSet`/`WeakMap`/`Array` 등만 허용, `new Function` 은 차단), 화이트리스트 전역(`Math`/`JSON`/`Date`/`Array`/`Object`/`Number`/`String`/`Boolean`/`parseInt`/`parseFloat`/`isNaN`/`isFinite`) 및 인스턴스 메서드 호출.
- 컨텍스트 값이 항상 전역보다 우선한다. 미존재 식별자는 `with(ctx)` 시맨틱대로 `undefined` 를 반환한다(예외 없음).

#### `scripts[].src` 원격 스크립트 차단 + 신뢰 출처 허용목록 (KVE-2026-1915 B-2)

- `TemplateApp.loadLayoutScripts` — 레이아웃 스크립트 `src` 는 same-origin path-only(`/` 시작)만 로드한다. `//`(protocol-relative)·scheme 포함 절대 URL(외부 origin)은 skip + 경고로 원격 코드 로드를 차단한다.
- 예외: 확장이 manifest(`trusted_script_hosts`)로 선언해 코어가 `window.G7Config.trustedScriptHosts` 로 노출한 신뢰 호스트의 외부 스크립트는 허용한다(`isAllowedScriptSrc`). CKEditor5(cdn.ckeditor.com)·Daum 우편번호(t1.daumcdn.net) 등 번들 확장의 CDN 스크립트가 정상 로드되도록 하되, 편집기 저장분에 임의 원격 스크립트를 넣는 경로는 여전히 차단한다. (신뢰 경계: 미선언 외부 origin 은 항상 skip)

## [engine-v1.58.4] - 2026-08-14

### Fixed

#### 레이아웃 렌더링 테스트 하네스가 `named_actions` 를 등록하지 않던 문제

- `__tests__/utils/layoutTestUtils.ts::createLayoutTest` — 레이아웃 최상위 `named_actions` 를 `ActionDispatcher.setNamedActions()` 로 등록한다. 기존에는 등록 단계가 없어 `actionRef` 참조가 해석되지 않았고, 그 액션은 **경고만 남기고 아무 일도 하지 않은 채** 테스트가 통과했다.
- 하네스 자신이 검사 대상의 일부라, 이 누락은 `named_actions` 를 쓰는 레이아웃의 테스트를 통째로 무력화한다 — 액션이 붙지 않았는데도 렌더 단언은 전부 초록이므로 결함이 드러날 통로가 없다.
- `setNamedActions` 는 선택 호출(`?.`)이다 — 이 API 가 없는 디스패처 스텁으로 만든 기존 테스트가 깨지지 않게 한다.
## [engine-v1.58.3] - 2026-08-14

### Fixed

#### 교차 출처(공개 자산 CDN) 요청에 세션 토큰이 실리고 이미지가 통째로 실패하던 문제

- `api/ApiClient.ts::setupInterceptors` — 요청 인터셉터가 `Authorization` 을 **동일 출처 요청에만** 첨부한다. 판정은 신설 `isCrossOriginRequest()` 가 담당하며, 상대 경로는 항상 동일 출처, 절대 URL(`https://…`)과 프로토콜 상대 URL(`//host/…`)만 `window.location.origin` 과 비교한다(파싱 실패·SSR 은 동일 출처로 간주해 기존 동작 유지).
- 공개 자산 디스크(S3/CDN) 옵트인이 켜지면 첨부·이미지의 `download_url` 이 외부 origin 절대 URL 이 된다. 종전 인터셉터는 URL 출처를 보지 않고 토큰을 붙였으므로 두 가지가 동시에 발생했다.
  1. **토큰 노출** — 관리자 세션 토큰이 제3자 CDN origin 으로 전송된다. CDN 이 `Access-Control-Allow-Origin` 을 허용하는 흔한 구성에서는 요청이 성공하므로 그 origin 의 접근 로그에 토큰이 남는다.
  2. **이미지 전면 실패** — `Authorization` 은 CORS 안전목록 밖이라 preflight 가 발생한다. 버킷/배포에 CORS 규칙이 없으면(AWS S3 기본값) preflight 가 거절되어 그 이미지가 전부 깨진다.
- 실측(AWS S3 실 버킷, 관리자 상품 이미지 탭): 요청 헤더에 `authorization: Bearer …` 가 실린 채 `net::ERR_FAILED` + 콘솔 CORS 오류 15건. 같은 이미지를 `<img>` 로 여는 상점 화면은 CORS 대상이 아니라 정상이어서, **관리자 화면에서만** 증상이 나타난다.
- 로컬 `public` 디스크(동일 출처)나 CORS 를 허용하는 개발용 오브젝트 스토리지에서는 재현되지 않는다 — 두 조건(외부 origin + CORS 미허용)이 겹쳐야 드러난다.

## [engine-v1.58.2] - 2026-08-10

### Fixed

#### `target: "_local.xxx"` 로 기록한 값을 커스텀 핸들러가 읽지 못하던 문제

- `ActionDispatcher.ts::handleSetState` — dot notation 경로(`target: "_local.paymentMethod"`)로 기록한 값을 canonical source 인 `_global._local` 에도 동기화한다. 기존에는 `context.setState`(React `localDynamicState`)만 갱신하고 `_global._local` 은 갱신하지 않았다. 모듈·플러그인 커스텀 핸들러가 상태를 읽는 공개 통로인 `G7Core.state.getLocal()` 은 `_global._local` 을 읽으므로, dot notation 으로 기록된 값은 핸들러에게 `undefined` 로 보였다.
- 화면은 정상으로 보인다 — 선택 표시는 React 저장소만으로 그려지기 때문이다. **예외도 경고도 콘솔 출력도 없이 핸들러가 받는 값만 비어** 발견이 늦다. 실제 발현: 주문서형 결제에서 간편결제(네이버페이 등)를 고르고 결제하면 PG 플러그인이 선택값을 못 읽어 간편결제 자체창 대신 통합결제창이 열렸다.
- `target: "local"` 형태는 engine-v1.50.0 에서 이미 `_global._local` 을 동기화하고 있었다. 같은 뜻의 두 표기가 서로 다른 저장소에 쓰이던 비대칭을 해소한 것이다.
- 동기화 기준은 **현재 `_global._local` + 변경된 최상위 키**다. `target: "local"` 경로처럼 전체 스냅샷을 넘기지 않는다 — 클릭된 리프 컴포넌트의 부분 상태가 base 가 되면 `_global._local` 의 다른 키를 잃거나, 앞서 커스텀 핸들러가 `setLocal()` 로 기록한 값을 되돌릴 수 있다.
- `__g7PendingLocalState` 는 갱신하지 않는다. `_global._local` 기반 전체 스냅샷을 pending 에 넣으면 DataGrid `expandedRows` 처럼 React 에만 존재하는 상태를 초기값으로 덮어쓴다. 전역 상태 대입은 동기적이라 pending 없이도 같은 tick 의 `getLocal()` 이 최신값을 읽는다.
- `scope: "parent" | "root"` 는 dot notation 분기가 구현하지 않는 타깃이므로 동기화 대상에서 제외한다(모달에서 부모 스코프를 노린 `setState` 가 페이지 저장소를 오염시키는 것 방지).
- 저장소 영향 범위(전수 확인): `target: "_local.xxx"` 사용은 8건이며 전부 `sirsoft-basic` 체크아웃 3개 파일이다(결제수단 선택·무통장 은행 선택·환불계좌 초기화·주문 제출 플래그). TS/TSX 코드에서 이 형태로 dispatch 하는 곳과 `$parent._local.xxx` / `$root._local.xxx` 사용은 0건이다.

## [engine-v1.58.1] - 2026-08-07

### Fixed

#### `event` 키로 적은 DOM 이벤트가 핸들러로 연결되지 않던 문제

- `ActionDispatcher.ts::bindActionsToProps` — 액션의 `event` 값이 알려진 DOM 이벤트 이름이면 React prop 이름으로 정규화한다(`click` → `onClick`). 기존에는 `type` 만 매핑을 거치고 `event` 는 값이 그대로 prop 이름이 되어, `event: "click"` 이 `props.click` 을 만들었다. React 는 그런 prop 을 무시하므로 **예외도 경고도 콘솔 출력도 없이 핸들러가 붙지 않은 채** 렌더됐다 — 버튼이 눌리기는 하는데 아무 일도 일어나지 않는다.
- 규정은 액션 이벤트 키를 `type` 또는 `event` 로 적을 수 있다고 명시하므로, 어느 쪽으로 적었는지에 따라 동작이 갈리면 안 된다. 두 경로가 같은 매핑 표(`DOM_EVENT_PROP_MAP`)를 공유하도록 통일했다.
- 정규화는 **알려진 DOM 이벤트 이름에만** 적용한다. 이미 `onXxx` 형태인 컴포넌트 콜백(`onSortEnd`)과 확장이 발행하는 네임스페이스 이벤트(`upload:board_attachments`, `notification.received` 등)는 손대지 않는다 — 일괄로 접두사를 붙이면 그 이벤트들이 통째로 끊긴다.
- 부수 효과로 `event: "drop"` / `"dragover"` 도 자동 `preventDefault` 가드에 정상 편입된다(그 가드는 `onDrop`/`onDragOver` 이름으로 판정한다).
- 저장소 영향 범위(전수 확인): DOM 이벤트 이름을 `event` 로 적은 곳은 2건이며 둘 다 이 결함으로 동작하지 않고 있었다 — 관리자 주문상세의 현금영수증 "발급 이력" 아코디언(`click`), 게시판 글쓰기 폼의 카테고리 선택(`change`). 나머지 `event` 사용처는 모두 네임스페이스 커스텀 이벤트라 동작 변화가 없다.

#### `event` 경로에서 커스텀 컴포넌트 이벤트의 `$event` payload 가 사라지던 문제

- `ActionDispatcher.ts::bindActionsToProps` — `event` 로 적은 액션도 `type` 경로와 같은 규칙으로 이벤트 객체를 해석한다(표준 DOM 이벤트 > 커스텀 컴포넌트 이벤트 synthetic 승격 > 빈 이벤트). 해석 로직을 `resolveEventForHandler()` 한 곳으로 모았다.
- 합성 컴포넌트(Select·MultilingualInput 등)는 `preventDefault` 없는 `{ target: { name, value } }` 를 emit 한다. 기존 `event` 경로는 이를 빈 `Event('custom')` 으로 갈아끼워 `$event.target.value` 가 `undefined` 가 됐고, **액션은 success 로 기록되는데 저장되는 값만 비는** 상태가 됐다 — 콘솔·네트워크 어디에도 흔적이 없어 발견이 늦다.
- 저장소 영향 범위(전수 확인): 현재 `event` 로 바인딩된 지점 중 이 수정으로 **동작이 달라지는 곳은 없다.** 합성 컴포넌트(Select·Toggle·TagInput·HtmlEditor)가 모두 `preventDefault` 를 실어 emit 하고 있고, `preventDefault` 없이 emit 하는 CodeEditor 는 유일한 `event` 바인딩 지점에 `debounce` 가 걸려 있어 이미 승격 로직을 타고 있었다. 즉 이 항목은 **`type` 경로에만 있던 규칙을 `event` 경로에도 맞춘 예방적 통일**이다 — 규정이 명시한 컴포넌트 계약(`{ target: { value } }`)을 그대로 따르는 컴포넌트를 debounce 없이 `event` 로 바인딩하는 순간 종전 코드에서는 값이 비게 된다.
- `_changedKeys` 메타데이터는 승격 시에도 보존한다(디바운스 병합이 이 값을 쓴다).
- raw value 를 그대로 넘기는 콜백(`onChange(value)`)은 `event` 경로에서도 빈 이벤트를 유지한다 — 마운트 시점 콜백까지 값으로 승격하면 API 로드 데이터를 초기값으로 덮어쓰는 기존 회귀가 재발한다.

## [engine-v1.58.0] - 2026-08-07

### Added

#### 편집기 상태 scope — 선택 세그먼트 토큰 `/*?`

- `matchStateScope.ts::matchRoutePattern` — `scope.match` 에 `/*?`(0개 또는 1개 세그먼트) 토큰을 추가했다. 0개일 때는 앞 슬래시까지 함께 접힌다.
- 배경: 라우트 접두사가 운영자 설정이면 세그먼트가 **있을 수도 없을 수도** 있다. 상점 주소는 `route_path` 로 바꿀 수 있고(`/store/products`) `no_route` 를 켜면 세그먼트가 아예 없다(`/products`). 기존 `*` 는 정확히 한 세그먼트라 후자를 표현할 수 없어, 그런 사이트에서는 상태 그룹이 매칭되지 않고 캔버스 상태 토글이 **예외·경고 없이 사라졌다**.
- 치환 순서 주의: 정규식 이스케이프가 `?` 를 `\?` 로 바꾸므로 선택 세그먼트는 이스케이프 **후** 형태(`/*\?`)를 먼저 치환하고, 그 뒤 남은 `*` 를 한 세그먼트로 바꾼다. 순서를 뒤집으면 `/*?` 의 `*` 가 먼저 소비된다.
- 기존 패턴 호환: 치환은 `/*?` 형태에만 반응하므로 `?` 를 쓰지 않는 패턴의 결과 정규식은 종전과 동일하다(저장소 내 route scope 패턴 중 `?` 사용 0건 — 전수 확인).

## [engine-v1.57.0] - 2026-08-06

### Added

#### 버전 이력 목록 조회 상한 + '더 보기'

- `useLayoutVersions.ts` — 버전 목록 조회에 `limit` 을 붙이고, 한 묶음(`VERSION_PAGE_SIZE` 100)이 가득 찼을 때만 '더 보기' 를 노출한다. 버전 행은 저장할 때마다 쌓이고 정리되지 않아, 상한이 없으면 오래 편집한 레이아웃 하나가 수백~수천 건을 한 응답에 담았다.
- 더 보기는 이어붙이기가 아니라 **상한을 한 묶음씩 넓혀 재조회**한다. 서버가 최신순 상한 조회만 지원하므로 append 하면 경계에서 중복·누락이 생긴다.
- 넓히기는 서버 상한(`VERSION_MAX_LIMIT` 500)에서 멈춘다. 클램프가 없으면 상한을 넘는 순간 목록 전체가 422 가 되어 **이미 보고 있던 이력까지 사라진다**. 상한에 도달하면 '더 보기' 를 감춘다.
- 두 상수는 서버 `LayoutVersionListRequest` 의 `DEFAULT_LIMIT`/`MAX_LIMIT` 과 같아야 하며, 그 일치는 `tests/Unit/LayoutVersionLimitParityTest.php` 가 검사한다. 한쪽만 바꾸면 테스트가 깨진다.
- `VersionHistoryModal.tsx` — '더 보기' 버튼(`g7le-version-history-load-more`) + 조회 중 비활성 처리.

## [engine-v1.56.4] - 2026-08-04

### Fixed

- 반복 렌더 경로(`renderItemChildren`)가 리터럴 단일 바인딩(`{{true}}` / `{{false}}` / `{{null}}` / `{{undefined}}`)을 경로로 탐색해 값이 `undefined` 가 됐다. 판정 통일(engine-v1.55.0)에서 리터럴을 `BindingShape` 한 곳으로 모았지만 이 경로만 `hasPipes → isComplexExpression → 경로 탐색` 3분기를 직접 갈라 리터럴을 몰랐고, 그 결과 같은 `{{true}}` 가 조건 자리에서는 `true`, 목록 셀·카드 등 반복 렌더 prop 자리에서는 `undefined` 로 갈렸다 — 통일이 없애려던 비대칭이 이 지점에만 남아 있었다. 형태 판정을 `resolveSingleBindingValue` 에 위임해 다른 경로와 같은 규칙을 쓴다.
- 저장소 레이아웃의 리터럴 단일 바인딩 60건은 전부 `if`/`condition` 자리라 화면 표시에는 변화가 없다. 브라우저 실측으로 발견했고(배포 번들의 `G7Core.renderItemChildren` 직접 호출), 같은 지점이 빈 바인딩(`{{}}`)도 몰라 경로 탐색으로 보내던 것을 함께 봉인했다.

## [engine-v1.56.3] - 2026-08-02

### Fixed

- 반복 렌더 경로(`renderItemChildren`)가 `raw:` 바인딩의 **번역 면제 마커를 벗기지 않고** React 로 넘겨, 화면에 Unicode Noncharacter 두 글자(`U+FDD0`/`U+FDD1`)가 그대로 실렸다. 마커는 번역 패스가 raw 값을 건너뛰게 하려는 내부 표식이므로 값이 화면으로 나가기 전에 제거돼야 한다. 단발 렌더 경로는 `resolveTranslationsDeep` 안에서 벗기지만 반복 경로에는 그 패스가 없었다.
- `rawMarkers.stripRawDeep()` 을 추가하고 반복 경로의 React 경계(props / children / 컴포넌트 id) 전부에 적용했다. 마커가 없으면 원본 참조를 그대로 돌려주므로 반복 렌더에서 추가 할당이 생기지 않는다. 배열·객체 리프까지 재귀하되 이미 렌더된 React 엘리먼트는 순회하지 않는다.

## [engine-v1.56.2] - 2026-08-02

### Fixed

- `DataBindingEngine.evaluateExpression` — 컨텍스트에 함수 파라미터 이름이 될 수 없는 키(`sales_status[]`, `data-id`, 예약어 등)가 **하나라도** 있으면 평가 함수 생성 자체가 SyntaxError 로 실패해, 그 키를 쓰지 않는 식까지 **같은 컨텍스트에서는 전부** 평가되지 못했다. 이제 그런 키를 파라미터 목록에서 제외한다. 제외해도 잃는 것은 없다 — 식 안에서 맨이름으로 참조할 수 없는 키였고, 실제 작성은 `query['sales_status[]']` 처럼 상위 객체를 거치므로 그대로 동작한다.
- 증상은 예외나 화면 오류가 아니라 **값이 비어 보이는 것**이었다(평가 실패 → 폴백). 판정 통일(engine-v1.55.0) 이후 이 경로로 들어오는 식이 늘면서 노출 범위가 넓어졌다.

## [engine-v1.56.1] - 2026-08-02

### Added

- `G7Core.evaluateCondition(condition, extraContext?)` — 템플릿 컴포넌트가 조건 문자열을 엔진과 같은 규칙으로 평가할 수 있게 노출한다. 전역/로컬/계산 상태를 컨텍스트에 병합해 넘기므로, `{{_local.expanded}}` 같은 조건도 컴포넌트에서 그대로 쓸 수 있다.

### Changed

- `TranslationEngine` 의 `$t:` 파라미터 값 평가가 `new Function` 대신 `DataBindingEngine.evaluateExpression` 을 쓴다. 종전 자체 평가기는 `$localized(...)`·`$t(...)`·`$uuid()` 헬퍼와 optional chaining 전처리, 표현식 함수 캐시를 쓰지 못했고 실패 시 조용히 빈 문자열을 돌려줬다 — 번역 문구에서 값만 사라지므로 원인 파악이 어려웠다.
- `$t:key|name=값` 의 `|` 는 파라미터 구분자이므로 이 자리에서는 파이프를 지원하지 않는다(별개 문법 영역). 파이프 분기 스캔의 면제 목록에 사유와 함께 등재했다.

## [engine-v1.56.0] - 2026-08-02

### Fixed

#### `iteration` 과 `if` 를 함께 쓴 목록이 통째로 렌더되지 않던 문제

- `DynamicRenderer` — `if` 가 항목 변수(`{{user.is_active}}` 등)를 참조하면, 조건 평가가 iteration 분기보다 먼저 걸리는데 그 시점 컨텍스트에는 항목 변수가 없어 조건이 항상 false 가 됐다. 결과는 **목록 전체 미렌더**이며 예외도 경고도 남지 않는다. 이제 iteration 이 있으면 부모 시점 조건으로 끊지 않고, 항목별 컨텍스트에서 자식이 같은 `if` 를 다시 평가한다. 같은 작성이 반복 렌더 경로(`cellChildren` 등)에서는 정상 동작했기 때문에 재현 위치를 특정하기 어려운 결함이었다.
- 외곽 변수만 참조하는 `if` 는 결과가 종전과 같다(항목 수만큼 재평가되지만 렌더 사이클 캐시가 흡수한다).

#### 반복 렌더 경로에서 문자열 중간의 `$t:` 가 번역되지 않던 문제

- `RenderHelpers.renderItemChildren` — 종전에는 `$t:` 로 **시작**하는 문자열만 번역해서 `"27$t:admin.count_suffix"` 같은 중간 토큰이 원본 키 그대로 화면에 노출됐다(반복 서브트리 내 실사용 2건). 일반 컴포넌트 경로는 이미 처리하던 형태다. JSON 구조 문자열(`{...}`/`[...]`) 안의 `$t:` 는 데이터의 일부이므로 번역하지 않는 가드도 함께 이식했다.
- 이 처리는 `$t:defer:` 분기보다 **뒤에** 둔다 — `$t:defer:` 는 이 경로가 항목 컨텍스트와 함께 처리하도록 남겨 둔 것이고, 반복 서브트리 내 실사용 23건이 그 순서에 의존한다.
- 표현식 평가 결과가 배열·객체인 경우에도 리프 문자열의 `$t:` 까지 번역한다. 종전에는 문자열 결과만 검사해 배열 안의 키가 번역되지 않았다.

### Added

- 반복 렌더 경로가 `$switch`/`$cases` 객체를 값으로 해석한다. 종전에는 객체가 그대로 컴포넌트에 전달되어 조용히 아무 일도 일어나지 않았다(일반 경로는 지원). 평가는 `DataBindingEngine.resolveSwitch` 에 위임한다.
- 반복 렌더 경로도 액션 정의 객체를 선평가하지 않는다. 콜백 prop 에 담긴 액션 정의를 렌더 시점에 해소하면 내부 `{{_local.xxx}}` 가 그 시점 값으로 고정되어, 실행 시점의 최신 상태를 보지 못한다.
- `DynamicRenderer` 의 iteration 에 `{item_var}_index` 자동 변수를 주입한다(반복 렌더 경로에는 이미 있던 것).

두 `Added` 항목과 `_index` 주입은 저장소 실사용 0건으로, 같은 작성이 경로에 따라 다르게 동작하는 것을 없애기 위한 정렬이다.

## [engine-v1.55.1] - 2026-08-02

### Fixed

#### 보간 문자열의 바인딩 탐색을 정규식에서 스캐너로 교체

- `DataBindingEngine.resolveBindings` — 바인딩 위치를 `BindingShape.scanBindings()` 로 찾는다. 종전 정규식(`\{\{([^}]+)\}\}`)은 식 안에 `}` 가 들어가면 매칭하지 못했고, `String.replace` 는 매칭이 없을 때 입력을 그대로 돌려주므로 `"a {{x ?? {}}} b"` 같은 문자열이 **원본 `{{...}}` 그대로 화면에 노출**됐다. 스캐너는 따옴표와 중괄호 깊이를 추적하며, 닫히지 않은 `{{` 는 종전처럼 리터럴로 남긴다.

#### 표현식 하나의 실패가 컴포넌트의 props 해석 전체를 중단시키던 문제

- `DataBindingEngine.resolveObject` — key 단위로 실패를 격리한다. 이 메서드에는 상위 catch 가 없어서, 표현식 하나가 던지면 그 컴포넌트의 props 가 통째로 해석되지 않았다(중첩 prop 표현식은 특히 렌더 도중 throw 로 이어졌다). 이제 실패한 key 만 `undefined` 가 되고 경고가 남으며, 나머지 key 와 형제 컴포넌트는 정상 렌더된다. 중첩 객체는 재귀 호출이 같은 규칙으로 처리하므로 실패가 가장 안쪽 key 에서 멈춘다.

### Changed

- `DynamicRenderer` 의 중첩 객체 해석에도 컴포넌트별 `skipBindingKeys` 를 전달한다. 종전에는 전달하지 않아 코어 기본 4개만 적용됐고, 컴포넌트가 "내가 직접 반복 렌더한다" 고 선언한 키가 중첩 위치에서는 선평가되어 항목 컨텍스트 없이 stale 값으로 고정될 수 있었다. 저장소 전수 스캔 결과 해당 위치는 **0건**이라 예방 목적의 변경이다(선언된 키: `DataGrid`·`CardGrid`·`RichSelect`·`DropdownButton`).

## [engine-v1.55.0] - 2026-08-02

### Changed

#### 바인딩 식의 형태 판정을 단일 모듈로 통일

같은 작성 문법이 **어느 렌더 경로를 타느냐에 따라 다른 결과**를 내던 원인은 판정 로직이 복제되면서 복사본마다 인식 문자 집합이 갈라졌기 때문이다. "이 문자열이 단일 바인딩인가" 를 판정하는 구현이 4종 + 정규식 4종, "이 식이 표현식인가 경로인가" 를 판정하는 정규식이 6종 있었다. `template-engine/BindingShape.ts` 로 판정을 모으고 14개 지점이 이를 쓰도록 바꿨다.

통일한 것은 **판정뿐**이다. 캐시 정책·예외 처리·DevTools 추적·후처리(번역, raw 마커)는 지점마다 정당한 이유로 다르므로 그대로 두었다.

- **단일 바인딩 판정**: 따옴표(`'` `"` `` ` ``) 안의 중괄호를 세지 않고, 따옴표 안의 백슬래시 이스케이프를 소비하며, 중괄호 균형을 추적한다. 종전 greedy 정규식(`^\{\{(.+)\}\}$`)은 `"{{a}}-{{b}}"` 같은 보간 문자열까지 단일 바인딩으로 오판했다 — 액션 경로는 덧댄 가드로 막고 있었지만 데이터소스 params 와 `initLocal`/`initGlobal` 값 추출에는 그 가드가 없었다.
- **표현식/경로 판정**: 종전 6개 방언 중 **최대집합**을 정본으로 삼았다. 좁은 방언은 `query['sales_status[]']` 같은 따옴표 키 인덱싱과 배열/객체 리터럴을 "단순 경로" 로 오판해 경로 탐색으로 보냈고, 결과는 조용한 `undefined` 였다. 저장소 전수 스캔 기준 **63개 식**의 라우팅이 바뀐다(따옴표 대괄호 22, 숫자 인덱싱 39, 기타 2). 숫자 인덱싱은 두 경로의 결과가 동치임을 4개 컨텍스트(존재/범위밖/null/중첩 미정의)로 확인했고, 따옴표 대괄호 22건은 **지금까지 `undefined` 였던 값이 실제 값으로 나타난다**.
- **빈 바인딩(`{{}}`) 봉인**: `undefined` + 경고로 처리한다. 종전에는 빈 경로가 경로 탐색으로 들어가 **컨텍스트 객체 전체**가 값으로 반환됐고, 그것이 문자열로 서식되면 전역 상태가 통째로 화면이나 요청에 실릴 수 있었다. 안전망으로 `resolvePath` 진입 시에도 빈 경로를 차단한다. 레이아웃 실사용은 0건이며 런타임에 조립되는 문자열에서 발생할 수 있는 경로다.
- 리터럴(`true`/`false`/`null`/`undefined`) 처리도 한 곳으로 모았다. 종전에는 조건 두 지점만 리터럴을 알아 `{{true}}` 가 prop 자리에서는 경로로 탐색돼 `undefined` 가 됐다. 저장소의 리터럴 단일 바인딩 60건은 전부 `if`/`condition` 자리라 실제 표시에는 변화가 없다.

- 선행 하네스: `__tests__/BindingShape.routingParity.test.ts` — 저장소의 모든 레이아웃 JSON 에서 단일 바인딩을 수집해 **구 방언들과 신 정본의 판정을 대조**하고, 판정이 바뀌는 식 전체를 소속 파일과 함께 스냅샷으로 고정한다. 새 레이아웃이 라우팅 변경 대상 식을 도입하면 이 테스트가 깨진다.

## [engine-v1.54.10] - 2026-08-02

### Fixed

#### 파이프(`|`)를 해석하지 않고 JS 비트 OR 로 평가하던 지점 8곳

`{{식 | 파이프}}` 를 `evaluateExpression` 으로 보내면 `|` 가 JS 비트 OR 로 평가된다. 인자 있는 파이프(`date('YYYY-MM-DD')`)는 함수가 아니라며 예외를 던지고, 인자 없는 파이프(`| number`)는 날짜 문자열이 `0` 이 되는 식의 조용한 오답이 된다. engine-v1.54.3 이 렌더 경로를 정리했으나 아래 지점들은 남아 있었다. 모두 `hasPipes()` 선분기 + `evaluatePipeExpression` 으로 정렬했다.

- **액션 params** (`ActionDispatcher`) — 예외가 catch 에 걸리면 catch 가 **원본 `{{...}}` 문자열을 그대로 반환**했고, 그 값이 요청 본문·쿼리스트링에 실려 서버로 전송됐다. 화면에는 아무 표시도 나지 않는다.
- **데이터소스 params** (`DataSourceManager`) — 동일. 쿼리스트링에 `%7B%7B` 로 인코딩된 리터럴이 실렸다.
- **`iteration` 의 `source`** (`RenderHelpers.resolveIterationSource`) — 결과가 배열이 아니게 되어 반복 대상이 사라진다. **목록 전체가 렌더되지 않으며** 예외도 경고도 남지 않는다. DynamicRenderer 와 `renderItemChildren` 이 공유하는 함수라 한 곳 수정으로 양 경로가 함께 해소된다.
- **`expandContext`** (`G7CoreGlobals.renderExpandContent`) — 확장 행에 넘기는 값에 파이프가 적용되지 않았다.
- **computed 정의식** — 렌더 경로(`DynamicRenderer`)와 액션 경로(`ActionDispatcher` 의 setState 직후·커스텀 핸들러 직후 재계산 2곳), 그리고 레이아웃 편집기 미리보기(`computedRecipeEngine`)까지 네 곳이 같은 결함을 복제하고 있었다. 셋 다 실패 시 "이전 값 유지" 라 computed 가 영원히 갱신되지 않는다. 한 곳만 고치면 같은 computed 가 렌더 직후와 액션 직후에 다른 값이 되므로 함께 정렬했다.
- **`slot` 표현식** (`DynamicRenderer`) — 평가 결과가 문자열이 아니게 되어 `typeof result === 'string'` 가드에 걸려 슬롯 미등록으로 조용히 흡수됐다(그 컴포넌트가 화면에서 사라진다).

`blur_until_loaded` 는 종전대로 파이프를 지원하지 않는다 — truthiness 게이트라 파이프 결과(대개 비어있지 않은 문자열)가 항상 참이 되어 블러가 영구히 켜진다.

- 회귀 방지선: 표현식 평가 지점을 **모집단으로 스캔**하는 테스트를 추가했다(`__tests__/pipeBranchParity.test.ts`). 엔진 소스에서 `evaluateExpression` 호출 지점을 전부 찾아 파이프 분기 가드 유무를 검사하고, 의도적 미지원 지점만 사유와 함께 면제 목록에 둔다. 면제 항목이 코드에서 사라지면 그것도 실패한다. 실제로 이 스캔이 중복 블록 하나(액션 커스텀 핸들러 직후 재계산)를 잡아냈다.
- 기존 동작 무영향: 레이아웃 전수 스캔 기준 이 8지점의 파이프 실사용은 0건이다. 논리 OR(`||`)과 따옴표 안의 `|`(다국어 파라미터 구분자)는 종전대로 파이프로 인식하지 않는다.

## [engine-v1.54.9] - 2026-08-02

### Fixed

#### 파이프 평가를 문자열 보간에 위임하면서 생긴 비대칭 3건

engine-v1.54.3 이 파이프 분기를 `resolveBindings(\`{{식}}\`)` 위임으로 처리하면서, 값이 필요한 지점까지 "문자열을 조립해 보간기에 넣고 문자열을 돌려받는" 경로를 타게 됐다. 평가 자체를 `DataBindingEngine.evaluatePipeExpression()` 으로 분리하고, 값이 필요한 6개 호출 지점이 이 메서드를 직접 호출하도록 바꿨다. `resolveBindings` 는 그 결과에 `formatValue` 를 적용해 종전과 같은 문자열을 돌려준다 — 보간의 계약은 그대로다.

- **식 안에 중괄호가 있으면 원본 `{{...}}` 문자열이 화면에 노출됐다.** 위임 대상인 `BINDING_PATTERN`(`/\{\{([^}]+)\}\}/g`)은 `}` 를 포함한 식을 매칭하지 못하고, `String.replace` 는 매칭이 없으면 입력을 그대로 돌려준다. `{{(row.meta ?? {}) | json}}` 같은 식이 평가되지 않은 채 그대로 렌더됐다. 예외도 경고도 남지 않는다. 이제 문자열 조립을 거치지 않으므로 정규식의 한계와 무관하다(`BINDING_PATTERN` 자체의 교정은 별건이다 — 보간 경로에는 아직 남아 있다).
- **`_computed` 파이프가 컴포넌트 간 stale 값을 전파했다.** `DynamicRenderer` 의 props 해석에서 파이프 분기만 `getComputedAwareOptions` 를 거치지 않아, 다른 분기가 `skipCache` 로 회피하던 영구 캐시(30초)에 `_computed.x` 가 저장됐다. `_computed` 는 컴포넌트마다 `_local` 기반으로 재계산되므로, 먼저 렌더된 컴포넌트의 값이 뒤따르는 컴포넌트에 그대로 나타났다. 이제 파이프 분기도 같은 옵션을 쓴다(`$computed` alias 포함).
- **파이프 결과가 항상 문자열로 서식됐다.** `resolveBindings` 는 보간이 목적이라 `formatValue` 를 적용한다. 그 결과 `{{row.tags | keys}}` 가 배열이 아니라 `"[\"a\",\"b\"]"` 로, `{{row.flags | first}}` 가 `false` 대신 `"false"`(truthy!) 로 prop·조건에 전달됐다. 값이 필요한 지점은 이제 원본 타입을 받는다 — 파이프가 없는 단일 바인딩(`resolve`)·복합식(`evaluateExpression`)과 같은 규칙이다.

전환한 호출 지점: `DataBindingEngine.resolveObject` / `DynamicRenderer` 의 props·`text` / `ConditionEvaluator.evaluateStringCondition` / `RenderHelpers` 의 `evaluateIfCondition`·`renderItemChildren`.

- 실패 정책도 지점별로 정렬했다. `evaluatePipeExpression` 은 평가 실패를 그대로 던지고, 각 호출 지점이 같은 자리의 복합식 분기와 동일하게 처리한다(경고 후 `undefined` / `''` / 조건 `false`). 종전에는 위임 대상이 예외를 삼키고 원본 `{{...}}` 문자열을 돌려주어, 조건 자리에서는 그 문자열이 truthy 로 평가돼 반대 분기를 탔다. `resolveObject` 는 상위 catch 가 없으므로 key 단위로 격리한다.
- 조건 두 지점(`evaluateStringCondition`, `evaluateIfCondition`)은 파이프 식의 `raw:` 접두사를 제거한 뒤 평가한다. 위임 형태에서는 `resolveBindings` 가 접두사를 벗겨 줬으나 직접 호출에서는 그 단계가 없다. `rawMarkers.stripRawPrefix()` 로 공통화했다.
- 기존 동작 무영향: 레이아웃 전수 스캔 기준 파이프 단일 바인딩은 32건(고유 29)이며 **전부 노드 `text`**, 사용 파이프는 `date`/`datetime`/`number` 로 모두 문자열을 반환한다. 반복 렌더 서브트리·액션 params·데이터소스 params 내 파이프와 중괄호를 포함한 파이프 식은 각각 0건이다.

## [engine-v1.54.8] - 2026-08-01

### Fixed

#### `_localInit` prune 분기가 제거할 것이 없어도 매번 상태 갱신 + 캐시 무효화를 하던 문제

- `DynamicRenderer.tsx` `removeMatchingLeafKeys` — 제거 대상이 없어도 경로상의 객체를 항상 새로 만들어 반환했다. 호출부는 참조 비교로 "실제로 제거된 것이 있는가" 를 판정하므로, 중첩 경로가 겹치기만 하면(예: 저장소 A 에 `form.theme`, payload 에 `form.auto_cancel_days`) 내용이 동일한데도 판정이 참이 되어 `setLocalDynamicState` 와 `invalidateCacheByKeys(['_local'])` 가 상시 실행됐다. engine-v1.54.7 이 "실제 제거된 경우에만" 무효화하도록 명시한 조건이 사실상 항상 참이었던 셈이다.
- 수정: 제거가 하나도 없으면 **원본 참조를 그대로 반환**한다. 제거가 일어난 경우에도 변경되지 않은 형제 가지는 참조를 보존하므로, 불필요한 하위 리렌더도 함께 줄어든다. 다른 호출 지점(`setLocal` 정리 경로)도 같은 이득을 받으며, 반환값을 변형하는 호출부는 없다(전수 확인).
- prune 분기의 상태 쓰기를 updater 형태(`prev => ...`)로 바꿨다. 같은 commit 에서 `useLayoutEffect` 가 큐에 넣은 제거가 아직 반영되기 전일 수 있어, 커밋 시점 스냅샷을 직접 쓰면 그 제거를 되살릴 수 있었다. 캐시 무효화 판정은 종전대로 커밋된 값 기준 동기 계산이다(updater 안의 플래그는 StrictMode 이중 호출·배치 지연으로 신뢰할 수 없음).
- 동작 계약 무변경: 제거 대상이 실제로 있을 때의 결과 상태·무효화·병합 우선순위는 이전과 동일하다.

## [engine-v1.54.7] - 2026-08-01

### Fixed

#### 탭 왕복 후 먼저 편집한 입력칸에 옛 입력값이 남아 화면과 실제 저장값이 어긋나던 문제

- `DynamicRenderer.tsx` `_localInit` useEffect — 적용 여부를 전역 해시(`__g7LocalInitTracking`)만으로 판정했다. 그런데 실제 리셋 대상인 `localDynamicState`(저장소 A)는 **렌더러 인스턴스별**이라, 먼저 effect 가 도는 인스턴스가 전역 토큰을 소비하면 나머지 루트 렌더러의 저장소 A 는 영원히 리셋되지 않았다. 병합은 A 우선(`deepMergeState(dataContext._local, dynamicState)`)이므로 갱신된 저장소 B 위에 stale A 가 덮였다.
- 증상: 폼 데이터소스가 `initLocal` + `refetchOnMount: true` 이고 탭 전환이 URL 을 바꿔 remount + refetch 를 유발하는 화면에서, 되돌아오기 전 입력칸을 2개 이상 편집하면 **먼저 편집한 칸에 사용자가 친 값이 남는다**(마지막 편집 칸은 정상 복귀). 저장값은 서버값이라 화면 표시와 실제 값이 어긋나며, 새로고침해야 드러난다. 콘솔 에러 0건의 조용한 실패다.
- 재현은 **SPA 라우팅(탭 클릭)에서만** 된다. 주소창 이동·새로고침은 모든 렌더러를 새로 마운트하고 전역 추적도 초기화하므로 수정 전에도 증상이 나타나지 않는다 — E2E 로 이 계열을 잡을 때 전체 새로고침 왕복을 쓰면 false green 이 된다(실측).
- 측정 범위: "먼저 편집"은 필요조건이지 충분조건이 아니다. 통제 실험에서 A(먼저)→B(나중) 순서는 A 가 어긋났고, 순서를 뒤집은 B(먼저)→A(나중) 는 둘 다 정상이었다. 잔존이 화면까지 드러나려면 그 입력칸을 소유한 렌더러 인스턴스가 저장소 A 리셋을 건너뛴 쪽이어야 하기 때문이다.
- 순서 의존성의 출처: 자동바인딩 `performStateUpdate` 는 키입력마다 병합된 `_local` **전체 스냅샷**을 저장소 A 에 쓰는데, 뒤따르는 `removeMatchingLeafKeys` 정리는 `__g7SetLocalOverrideKeys` 에 남은 **마지막 leaf 만** 지운다. 이 전역 플래그는 `queueMicrotask` 로 클리어되므로 다음 필드를 칠 때 직전 필드 키는 이미 사라져 있다.
- 수정: 판정을 `localInitSlot.ts` 의 `resolveLocalInitAction` 으로 분리하고 `apply` / `prune` / `skip` 3분기로 확장했다. 다른 인스턴스가 이미 적용한 payload 를 만난 인스턴스는 자기 저장소 A 에서 **payload 키 공간만 제거**한다 — 값을 다시 쓰지 않는다. 제거하면 그 자리에 이미 갱신된 저장소 B 가 그대로 비쳐 보인다.
- 재적용이 아니라 제거인 이유: 늦게 마운트된 인스턴스가 소비된 과거 payload 를 저장소 B 에 되쓰면 그 사이의 사용자 편집이 되돌아간다(`mergeLocalInitSlot` 의 `consumed → 교체` 규칙이 막고 있는 회귀). 제거는 값을 도입하지 않으므로 이 위험이 구조적으로 없고, 저장소 A 가 비어 있는 신규 마운트 인스턴스에서는 no-op 이다.
- 실제로 키가 제거된 경우에만 `invalidateCacheByKeys(['_local'])` 를 호출한다. 병합 결과가 바뀌는데 단순 경로 바인딩은 캐시 대상이라 무효화하지 않으면 화면이 갱신되지 않고, 반대로 무조건 무효화하면 불필요한 재평가가 생긴다.
- 기존 동작 무영향: 전역 추적 구조·자동바인딩 쓰기 경로(`performStateUpdate`)·병합 우선순위·리렌더 전략 어느 것도 변경하지 않는다. `_localInit` payload 가 없는 화면은 분기에 진입하지 않는다.

## [engine-v1.54.6] - 2026-08-01

### Fixed

#### 통신이 끊겼을 때 내부 식별 문구가 사용자에게 노출되던 문제

- `template-engine/ActionDispatcher.ts` — 액션 실패 문구 결정을 `resolveActionFailureMessage()` 로 분리하고, **응답 자체가 없었던 실패**(`TypeError: Failed to fetch` / `AbortError`)에는 다국어 안내(`$t:core.errors.network_request_failed`)를 쓴다. 종전에는 서버 메시지가 없으므로 내부 식별 문구인 `Failed to execute action: apiCall` 이 그대로 토스트에 떴다 — 운영자가 무슨 일이 일어났는지 알 수 없고 다국어도 적용되지 않았다.
- 우선순위는 (1) 서버 메시지 → (2) 네트워크 안내 → (3) 기존 문구다. `ActionError` 가 이미 들고 있던 고유 메시지(예: 미등록 핸들러 안내)는 그대로 보존한다.
- `{{error.message}}` 가 상태에 실려 텍스트로 렌더되는 경로가 있어 `$t:` 키를 디스패처에서 미리 번역한다(키 문자열 노출 방지).
- 코어 다국어 키 `core.errors.network_request_failed` 추가 (ko/en + ja 번들).

## [engine-v1.54.5] - 2026-07-31

### Fixed

#### 데이터소스 `initLocal` 동기화가 라우트 진입 시드를 되돌리던 문제

- `template-engine/DynamicRenderer.tsx` — `_localInit` 을 전역 `_local`(저장소 B)에 동기화할 때, 병합 base 를 렌더 시점 스냅샷(`dataContext._global._local`)이 아니라 **쓰기 시점의 canonical 상태**(함수형 업데이트의 `prev._local`)로 바꿨다. `setGlobalState` 는 `{ _local: X }` 를 얕게 펼쳐 저장소를 통째로 교체하는데, 이 effect 는 렌더 커밋 뒤에 실행되므로 그 사이에 `init_actions` 가 URL query 로 시드한 값이 스냅샷 기반 교체에 통째로 되돌아갔다.
- 증상: 목록 화면에서 필터를 적용하고 상세로 들어갔다가 브라우저 뒤로가기로 복귀하면 URL·목록·총건수는 필터가 걸린 상태인데 **필터 컨트롤만 기본값**으로 표시됐다. 그 상태에서 다른 조건을 바꿔 검색하면 기존 필터가 조용히 사라진다. `initLocal` 데이터소스의 응답 시점과 시드 시점의 경합이라 같은 화면에서도 재현이 들쭉날쭉했다.
- `TemplateApp.ts` — `dataContext._globalSetState` 가 함수형 업데이트를 그대로 위임하도록 시그니처를 넓혔다(`setGlobalState` 는 이미 함수형을 지원).
- `_merge: "replace"` 계약(기존 base 무시)과 `_local` 이외 전역 키 보존은 종전과 동일하다.
## [engine-v1.54.4] - 2026-07-31

### Fixed

#### 노드 `text` 키의 `{{raw:...}}` 바인딩이 평가되지 않고 텍스트가 통째로 사라지던 문제

- `DynamicRenderer.tsx` `renderChildren` — 노드 레벨 `text` 키 처리에서 `raw:` 접두사를 벗기지 않은 채 표현식 평가로 넘겨, `raw:` 의 콜론이 식의 일부로 파싱되며 `Unexpected token ':'` 로 예외가 났다. props 값 해석(`renderProps`)과 반복 렌더(`RenderHelpers.renderItemChildren`)에는 이미 있던 접두사 처리가 이 경로에만 빠져 있었다.
- 증상: 관리자 레이아웃 편집 화면의 파일 목록 등 `text: "{{raw:...}}"` 를 쓰는 자리에서 텍스트가 빈 값으로 렌더된다. 콘솔에는 경고만 남고 에러 화면이 뜨지 않아 조용한 실패로 관측된다(해당 화면 1회 진입에 174건).
- 접두사 제거 후 파이프/복합식/단순 경로 분기를 동일하게 태우고, 결과는 `wrapRawDeep` 로 감싸 번역 면제를 유지한다 — 다른 두 경로와 같은 규칙이다.
- 기존 동작 무영향: `raw:` 가 없는 `text` 는 종전 경로·결과 그대로다.

## [engine-v1.54.3] - 2026-07-25

### Fixed

#### DataGrid `cellChildren` 등 반복 렌더 컨텍스트에서 단일 바인딩의 파이프가 적용되지 않던 문제

- `RenderHelpers.ts` `renderItemChildren` — 단일 바인딩 판정 후 파이프(`|`) 분기를 추가했다. 종전에는 `|` 가 복잡 표현식 문자로 분류되어 `evaluateExpression` 으로 라우팅되었고, JS 비트 OR 로 평가되어 인자 있는 파이프(`{{row.created_at | datetime('YYYY-MM-DD HH:mm')}}`)는 예외로 값이 사라지고, 인자 없는 파이프(`{{row.code | uppercase}}`)는 `0` 같은 조용한 오답이 되었다. 같은 표현식이 일반 컴포넌트의 `text` 에서는 정상 동작해 재현 위치를 특정하기 어려웠다. (#87 @glitter-gim 님께서 제보해주셨습니다.)
- 적용 범위: DataGrid 의 `cellChildren`·카드 뷰, CardGrid 의 카드 children, `expandChildren`, `footerCells` 등 반복 렌더 경로 전체. 컴포넌트의 `text` 와 props 값 모두 동일하게 해석된다.
- 같은 결함이 있던 나머지 단일 바인딩 경로도 함께 정렬했다 — `DynamicRenderer.tsx` 의 props 해석(예외가 나면 해당 prop 이 `undefined` 로 떨어짐), `DataBindingEngine.ts` `resolveObject`(예외가 밖으로 전파되어 그 컴포넌트의 props 해석 전체가 중단), `ConditionEvaluator.ts` `evaluateStringCondition` 과 `RenderHelpers.ts` `evaluateIfCondition`(`if` 조건 오판정).
- `blur_until_loaded` 는 의도적으로 제외한다 — truthiness 게이트라 문자열 결과가 항상 참이 되어 블러가 영구히 켜질 수 있다. 값 서식용인 파이프를 쓰는 자리가 아니다.
- 기존 동작 무영향: 파이프가 포함된 단일 바인딩에서만 경로가 바뀐다. 논리 OR(`||`)·따옴표 안의 `|`(다국어 파라미터 구분자)는 파이프로 인식하지 않으며, 파이프 없는 단일 바인딩은 종전대로 원본 타입을 유지한다.

## [engine-v1.54.2] - 2026-07-24

### Fixed

#### `mergeQuery: true` 에 `query` 키가 없으면 병합이 통째로 건너뛰어지던 문제

- `ActionDispatcher.ts` `handleNavigate` / `handleReplaceUrl` — 쿼리 처리 진입 조건을 `if (params.query)` 에서 `if (params.query || params.mergeQuery === true)` 로 넓히고, 병합 대상이 없으면 빈 객체를 넘긴다. 종전에는 `mergeQuery: true` 만 적고 `query` 를 생략한 액션이 조건문에 걸려 병합 자체를 수행하지 못했고, 그 결과 이동 후 URL 의 쿼리스트링이 **전부** 사라졌다. 작성자 관점에서 "현재 쿼리를 유지한다" 는 의도를 가장 자연스럽게 표현한 형태가 정반대로 동작하던 함정이다.
- 두 핸들러의 게이트를 같은 형태로 유지한다 — 한쪽만 고치면 같은 params 를 써도 `navigate` 와 `replaceUrl` 의 결과가 갈린다.
- 기존 동작 무영향: `mergeQuery: true` + `query` 생략 조합은 저장소 전체에 0건임을 정적 스캔으로 확인했다. `mergeQuery: false` + `query` 생략은 종전대로 쿼리를 붙이지 않는다.

## [engine-v1.54.1] - 2026-07-23

### Fixed

#### 끝 슬래시가 붙은 경로(`/admin/`)가 라우트에 매칭되지 않던 문제

- `routing/Router.ts` — `match()` 진입 시 경로의 끝 슬래시를 정규화(`normalizePathname`)한 뒤 패턴과 대조한다. 라우트 패턴은 끝 슬래시 없는 형태(`*/admin` 등)로만 정의되므로(routes.json 규약), 종전에는 브라우저가 `/admin/` 처럼 끝 슬래시가 붙은 경로로 진입하면 `matchPattern` 이 만드는 앵커 정규식(`^…/admin$`)에 걸리지 않아 어떤 라우트에도 매칭되지 않고 404 로 떨어졌다. 특히 미인증 상태로 `/admin/` 에 진입하면 대시보드 리다이렉트 → 로그인 화면 흐름 대신 404 가 노출됐다. 이제 루트(`/`)를 제외한 경로의 끝 슬래시(연속 슬래시 포함)를 제거해 정상 매칭한다.

## [engine-v1.54.0] - 2026-07-20

### Added

#### 자산 URL 이중 모드 — 정적 최적화 서버에서의 동작 보장

- `support/assetUrl.ts`(신규) — 동적 엔드포인트 URL 생성을 한 곳으로 모았다. `getAssetUrlMode()` 가 `window.G7Config.assetUrlMode`(서버가 내려주는 초기값) → `G7Config.settings.general.asset_url_mode` → 기본값 `extension` 순으로 판정하고, `suffixed()` / `templateAsset()` / `moduleAsset()` / `pluginAsset()` / `extensionBundle()` / `layoutUrl()` / `layoutPreviewUrl()` 가 그 모드에 맞는 URL 을 만든다. 서버측 `App\Support\AssetUrl` 와 **동일 규칙**이며, 한쪽만 바꾸면 서버가 만든 URL 과 클라이언트가 만든 URL 이 어긋나 그 자산만 404 가 된다.
- 배경: nginx 의 정규식 location(`location ~* \.(js|css|json)$`)은 프리픽스 location 보다 먼저 매칭되므로, 확장자 붙은 동적 엔드포인트는 `try_files ... /index.php` 폴백이 실행될 기회 없이 nginx 가 직접 파일시스템을 열려 시도해 404 가 된다. aaPanel/CyberPanel/Plesk 기본 템플릿에 들어있는 블록이다.
- 확장자 없는 모드의 변환 규칙 — 고정 접미사는 제거(`routes.json` → `routes`), 번들은 접미사가 종류를 구분하므로 세그먼트로 강등(`bundle.js` → `bundle/js`), 와일드카드 자산은 경로가 곧 파일명이라 쿼리로 이동(`assets/{id}/js/a.js` → `assets/{id}?file=js/a.js`). 마지막 형태가 안전한 이유는 nginx 의 location 정규식이 쿼리스트링을 제외한 경로에만 매칭되기 때문이다.
- `setAssetUrlMode()` 는 **단방향 1회**만 허용한다(`extension → extensionless`). 역방향을 허용하면 양쪽 형태가 모두 실패하는 상황(PHP 다운·WAF 차단)에서 무한 왕복이 된다. 서버 설정은 바꾸지 않는다 — 미인증 클라이언트가 전역 설정을 뒤집을 수 있으면 안 된다.
- `restoreCachedMode()` 의 localStorage 캐시는 키에 `cache_version` 을 포함하고 24시간 TTL 을 둔다. 서버가 정상화된 뒤에도 클라이언트가 옛 모드에 영구 고착되지 않도록 하기 위함이다.

### Changed

#### 동적 엔드포인트 URL 생성부 14지점을 빌더 경유로 전환

- `routing/Router.ts`, `TemplateApp.ts`(4), `ComponentRegistry.ts`, `ErrorPageHandler.ts`, `LayoutLoader.ts`(2), `layout-editor/LayoutEditorChrome.tsx`, `layout-editor/hooks/{useEditorTemplateAssets,useInlineEdit,useLayoutDocument,useExtensionDocument}.ts` — `routes.json`·`config.json`·`components.json`·레이아웃 JSON URL 을 모두 `suffixed()` 로 생성한다.
- 기본 모드(`extension`)에서 생성 결과는 치환 이전과 **문자열까지 동일**하다. `suffixed()` 는 추가 쿼리를 `v` 보다 앞에 놓는데(`?with_source_meta=1&v=...`), 이는 편집기 문서 로드 호출부의 기존 순서를 보존하기 위한 것이다 — 쿼리 순서가 바뀌면 의미는 같아도 URL 문자열이 달라져 HTTP 캐시 키가 갈린다.

## [engine-v1.53.1] - 2026-07-12

### Fixed

#### 좁은 창에서 레이아웃 편집기가 압착되던 문제

- `LayoutEditorChrome.tsx` — 편집기 셸에 최소 너비(`EDITOR_MIN_WIDTH` = 1280px)를 부여했다. 레이아웃 편집기는 라우트 트리(280px 고정) + 디바이스 미리보기 캔버스 + 라벨 있는 툴바 버튼 10여 개가 나란히 놓이는 대화면 전용 도구다. 종전에는 셸에 하한이 없어 창을 좁히면 이들이 창 너비에 맞춰 압착됐다. 이제 최소 너비 아래로는 압착하지 않고 부족한 폭을 브라우저 가로 스크롤로 흡수한다(반응형 재배치 아님 — 편집기 UI 는 축약 대상이 아니다).
- `EditorToolbar.tsx` — 툴바 직접 자식 전체에 `flex-shrink: 0` + `white-space: nowrap` 규칙을 적용했다. 툴바는 flex row 라 기본값(`flex-shrink: 1`)에서는 폭이 모자랄 때 각 항목이 깎이고 라벨이 글자 단위로 줄바꿈됐다("요 소 추 가"). 버튼마다 인라인 style 로 붙이는 대신 직접 자식 전체를 덮는 단일 규칙으로 뒀다 — 자체 style 을 가진 하위 컴포넌트(템플릿 전환기·언어 전환기)와 이후 추가될 항목까지 자동으로 포함된다.
- 디바이스 미리보기 프레임이 남는 캔버스 폭보다 넓을 때는 종전대로 줌 슬라이더로 축소해 본다(프레임 폭 SSoT 인 `deviceList.ts` 는 변경 없음).

## [engine-v1.53.0] - 2026-07-11

### Fixed

#### 페이지 로드 요청 1건의 일시 실패가 앱 전체를 죽이던 문제

- `networkResilience.ts`(신규) — 네트워크 레벨 실패에만 지수 백오프로 재시도하는 `fetchWithRetry` / `loadScriptWithRetry` 와 문서 이탈 가드를 제공한다. `fetch` 는 4xx/5xx 로 reject 하지 않고 `Response.ok=false` 로 resolve 하므로, `TypeError: Failed to fetch` 는 **응답 자체가 없었다**(요청 취소·커넥션 유실)는 뜻이다. 그 경우만 재시도(2회, 총 3시도)하고 **HTTP 응답은 그대로 호출부에 넘겨** 기존 상태코드 분기(`LayoutLoader` 의 401 재시도 등)와 이중으로 겹치지 않게 했다. 외부 `signal` 의 AbortError 는 즉시 rethrow 하고 내부 timeout 이 발화시킨 abort 만 재시도한다.
- `TemplateApp.ts` / `ComponentRegistry.ts` / `LayoutLoader.ts` — `routes.json`·`components.json`·레이아웃 JSON fetch 를 재시도 래퍼로 전환했다. 종전에는 이 요청 중 1건만 취소돼도 재시도 없이 곧장 rethrow 되어 전면 "초기화 실패" / "페이지 로딩 실패" 화면으로 끝났다. 모바일 회선은 요청이 떠 있는 창이 수백 ms 라 새로고침 연타가 그 창에 꽂혀 간헐 재현됐다(로컬은 왕복이 수 ms 라 미재현).
- `LayoutLoader.ts` — 실패한 promise 가 `layoutCache` 에 남아 이후 모든 재요청이 그 rejection 을 재사용하던 문제를 함께 고쳤다. 네트워크가 복구돼도 다시 시도할 기회가 없었다.
- `TemplateApp.ts` — 문서 이탈(`pagehide`) 중 발생한 초기화 실패에는 에러 화면을 렌더하지 않는다. 새로고침으로 버려질 문서에 "초기화 실패" 를 그려봐야 다음 문서가 덮을 뿐이고, 연타 시 에러가 번쩍이는 원인이 된다. bfcache 복귀(`pageshow{persisted:true}`) 시 가드를 해제하므로 뒤로가기로 돌아온 문서가 "이탈 중" 으로 오판되지 않는다. `visibilitychange`/`hidden` 은 의도적으로 쓰지 않는다 — 탭 전환으로도 발화해 백그라운드의 정상적 초기화 실패까지 삼키면 영구 빈 화면이 된다.

#### 확장 번들 부재 시 5초 백지 + 내부 식별자 raw 노출

- `TemplateApp.ts::waitForHandlers` — 확장 JS 번들 로드가 **실패로 확정**된 경우 `maxWait`(5000ms) 를 기다리지 않고 즉시 반환한다. 종전에는 레이아웃 `init_actions` 가 참조하는 확장 소유 핸들러가 영원히 등록되지 않는데도 5초간 폴링했고, 그동안 렌더가 시작되지 않아 사용자에게는 백지로 보였다. 판정은 실패 키 단위로 한다 — 병합 번들(`module`/`plugin`) 이 죽으면 그 파일에 속한 확장을 알 수 없으므로 대기를 포기하고, 개별 로딩 실패는 `{확장식별자}.{핸들러}` 접두사로 대조해 **그 확장의 핸들러만** 포기한다. 실패를 특정 핸들러에 귀속시킬 수 없으면 기다린다 — 무관한 확장의 실패로 정상 로드 중인 확장의 기능까지 조용히 사라지면 안 된다.
- `ActionDispatcher.ts` — 미등록 핸들러로 인한 `ActionError` 에 `unknownHandler` 플래그를 부여하고, 표시 계층에서 `errorHandling` 정책(토스트 등)을 태우지 않는다. 확장 번들이 없으면 `Unknown action handler: sirsoft-ecommerce.initPreferredCurrency` 같은 **내부 식별자가 담긴 raw 영문 문구**가 사용자에게 토스트로 노출됐다. 확장 부재는 사용자가 조치할 수 있는 일이 아니므로 조용한 기능 열화로 끝낸다. `throw` 자체는 유지해 호출부의 기존 흐름은 바뀌지 않으며, 이 완화는 미등록 핸들러에 한정하고 다른 액션 실패는 종전대로 표시한다.

### Changed

#### 확장 에셋 로더의 실패 계약 (`resolve` → `reject`)

- `modules/ModuleAssetLoader.ts` — JS 에셋의 `onerror` 가 `resolve()` 하던 것을 **`reject`** 로 바꿨다. 실패가 성공으로 위장되면 상위 `loadExtensionAssets` 의 try/catch 가 무력화되어 실패 사실이 어디에도 기록되지 않고, 앱은 한참 뒤 미등록 핸들러 지점에서 죽는다 — 증상 지점과 원인 지점이 멀어 디버깅이 어려웠다. 실패는 발생 지점에서 표면화한다.
- 로드에 최종 실패한 확장을 `failedJsAssets` 에 기록해 `waitForHandlers` 가 "오지 않을 핸들러" 를 판별할 수 있게 했다(위 5초 백지 수정의 근거).
- **CSS(`loadBundleCss`/`loadCSS`)는 `resolve()` 를 유지한다** — 스타일 부재는 앱을 죽이지 않는다(과잉 적용 경계).
- 개별 확장 로딩(`loadActiveExtensionAssets`)은 `Promise.all` → **`Promise.allSettled`** 로 바꿨다. 확장 하나의 실패가 나머지 확장을 함께 죽이면 안 된다(부분 열화). 반면 병합 번들은 확장 전체가 한 파일이므로 실패 시 reject 로 표면화한다.
- `<script>` 재시도 시 기존 element 를 제거하고 새로 만든다 — 남겨두면 IIFE 번들이 두 번 실행되어 핸들러가 중복 등록된다.

#### 정상 경로 성능 계약

- 재시도는 **실패했을 때만** 발동한다. `fetchWithRetry` 는 성공 시 루프 첫 회에 곧장 반환하므로 백오프 코드가 실행되지 않으며, 추가 비용은 시도별 timeout 용 `AbortController` 1개뿐이다(실측: 취소 없는 정상 로드 7회에서 대상 리소스 5종 모두 정확히 회당 1회 요청).
- 코어/컴포넌트 번들의 `<script src>` 는 **정적 태그로 유지**하고 `onerror` 에서만 동적 재시도를 건다. 브라우저 프리로드 스캐너는 HTML 파싱 중 정적 `<script src>` 를 미리 발견해 선행 로드하는데, 이를 `createElement('script')` 로 바꾸면 스캐너가 보지 못해 인라인 스크립트 실행 이후로 요청이 밀린다(실측: 코어 번들 요청 시작 352ms → 568ms, 렌더 중앙값 +273ms). 재시도는 예외 경로이므로 스캐너 이점을 잃어도 무방하다.

> 사용자 영향: 모바일에서 새로고침을 연타할 때 간헐적으로 뜨던 전면 "초기화 실패" 화면이 사라진다. 요청 1건의 일시적 실패는 재시도로 조용히 복구되어 사용자가 인지하지 못하고, 번들이 끝내 로드되지 않는 경우에도 백지나 내부 식별자 노출 대신 새로고침 버튼이 있는 안내 화면으로 끝난다. 정상적으로 로드되는 경우의 페이지 속도는 종전과 같다.

## [engine-v1.52.2] - 2026-07-10

### Fixed

#### 다중 progressive 데이터소스의 `_localInit` 상호 덮어쓰기

- `template-engine.ts::updateTemplateData()` — `_localInit` 을 얕은 스프레드(`...data`)로 교체하던 것을 **소비 여부를 가드로 둔 누적 병합**으로 바꿨다. `_localInit` 소비부(`DynamicRenderer` 의 useEffect)는 React commit 이후에 실행되는데, `initLocal` 을 가진 progressive 데이터소스가 한 레이아웃에 둘 이상이면 각 소스가 응답 순서대로 독립적으로 `updateTemplateData({ _localInit })` 를 호출한다. 두 호출이 같은 commit 사이에 들어오면 나중 payload 가 슬롯을 통째로 교체해, 먼저 도착한 소스의 `initLocal` 이 **한 번도 관측되지 않은 채** 사라졌다. `_global` 은 바로 윗줄에서 깊은 병합을 받고 있었으나 `_localInit` 에는 그 처리가 없었다.
- `localInitSlot.ts`(신규) — `_localInit` 슬롯 병합과 `__g7LocalInitTracking` 레지스트리의 단일 소유자. 아직 어떤 렌더러도 관측하지 않은(unconsumed) 슬롯만 누적 병합하고, 이미 관측된 슬롯은 종전대로 교체한다. 그래야 사용자가 화면을 쓰는 도중 `refetchDataSource` 가 발생해도 소비가 끝난 과거 payload 가 재적용되어 폼 편집 결과를 되돌리지 않는다. `_forceLocalInit` 은 한쪽에만 있으면 보존하고 양쪽에 있으면 최신 타임스탬프를 취한다.
- `DynamicRenderer.tsx` — `_localInit` 관측 시 그 슬롯 참조를 `markLocalInitConsumed()` 로 기록한다. 해시 계산식을 생산부에 복제하지 않으므로 생산·소비 양쪽의 판정 기준이 어긋날 수 없다. 적용(`shouldApply`)/건너뜀(동일 해시) 여부와 무관하게 기록한다 — 건너뛴 payload 도 이미 `_local` 에 반영되어 있으므로 소비된 것이다. A(`setLocalDynamicState`)/B(`_globalSetState`) 이중 저장소 갱신 대칭은 그대로 유지한다.
- `TemplateApp.ts` — SPA 레이아웃 전환으로 `_local` 을 리셋할 때 `__g7LocalInitTracking` 도 함께 초기화한다(`resetLocalInitTracking()`). 종전에는 리셋 지점이 아예 없어, 새 레이아웃의 `_localInit` payload 가 이전 레이아웃과 우연히 같으면 "이미 적용됨" 으로 오판되어 건너뛰었다.
- 부수 수정 — `init_actions` 안의 `refetchDataSource` 가 React commit 이전에 `updateTemplateData` 를 호출하는 경우(`pendingDataUpdates` 큐 경유)에도 blocking 소스의 `initLocal` 이 조용히 유실되던 잠재 결함이 함께 닫힌다.

> 사용자 영향: `initLocal` 을 가진 데이터소스가 둘 이상인 화면에 SPA 네비게이션으로 진입할 때, 먼저 도착한 데이터소스의 초기값이 간헐적으로 비어 보이던 문제가 해소된다.

## [engine-v1.52.1] - 2026-07-10

### Fixed

#### `$localized()` 가 ActionDispatcher 경로에서 항상 ko 를 반환하던 문제

- `DataBindingEngine.evaluateExpression()` — `$localized()` 의 활성 로케일 해석이 `context.$locale || 'ko'` 로 하드코딩 폴백해, `$locale` 을 컨텍스트에 담지 않는 경로(`init_actions` / `actions` 등 ActionDispatcher 가 빌드하는 data context)에서 로케일과 무관하게 늘 ko 값을 반환했다. `$locale` 부재는 "로케일이 ko" 가 아니라 "이 경로가 로케일을 넘기지 않는다" 는 뜻이다.
- 로케일/`templateId` 해석을 `$localized` 와 `$t` 앞으로 끌어올려 공유한다. `$t` 가 engine-v1.38.2 에서 이미 갖고 있던 `window.__templateApp.getConfig()` 회수 폴백을 `$localized` 도 그대로 사용한다. 컨텍스트의 `$locale` 이 있으면 그것이 우선하고, 없을 때만 앱 설정에서 회수하며, 그마저 없으면 종전대로 ko 로 폴백한다.
- 부수 효과 — `$t` 의 로케일 회수 조건이 `!templateId` 에서 `!templateId || !locale` 로 넓어졌다. `$templateId` 는 있는데 `$locale` 만 없는 컨텍스트에서 종전에는 ko 로 번역되던 것이 이제 앱 로케일로 번역된다.

> 사용자 영향: 헤더 배송국가 셀렉터처럼 `init_actions` 파생으로 만든 다국어 목록이, 서버가 내려준 en/ja 이름 대신 한국어로 표시되던 문제가 해소된다.

## [engine-v1.52.0] - 2026-07-04

### Added

#### 확장 프론트엔드 에셋 서버측 번들 로딩

- `TemplateApp.loadExtensionAssets()` — 활성 모듈/플러그인 에셋을 확장별 개별 로딩에서 **서버측 병합 번들 로딩**으로 전환한다. `window.G7Config.bundleUrls`(blade 주입)를 읽어 `ModuleAssetLoader.loadBundle('module', ...)` → `loadBundle('plugin', ...)` 순으로 종류별 1개 번들만 로드한다. 확장 IIFE 자가등록 계약(핸들러/리스너/preblocker)은 priority 순 물리 병합으로 실행 순서가 보존되어 그대로 동작한다. `bundleUrls` 부재 시(구버전 blade) 기존 개별 로딩(`loadExtensionAssetsIndividually`)으로 폴백한다.
- `ModuleAssetLoader.loadBundle(key, jsUrl?, cssUrl?)`(신규) — 병합 번들을 단일 `<script async=false>` + 단일 `<link>` 로 append 하고 key(module/plugin)별 중복 로드를 가드한다. `<script async=false>` 로 번들 내부 물리 순서(=priority 정렬)가 곧 실행 순서다.
- `ModuleAssetLoader.parseBundleUrlsFromConfig()` + `ExtensionBundleUrls` 타입(신규) — `G7Config.bundleUrls` 파서. 활성 global 에셋이 없는 타입은 서버가 null 을 내려주어 프론트가 로드를 스킵한다.
- 기존 `loadActiveExtensionAssets`/`parse{Module,Plugin}AssetsFromConfig` 는 폴백 경로로 유지(dead-but-tested).

> 코어 측 번들 병합 서비스(`ExtensionBundleService`)·서빙 엔드포인트·캐시 정책은 루트 CHANGELOG [7.0.2] 및 `docs/extension/module-assets.md` "서버측 번들 병합" 참조.

## [engine-v1.51.0] - 2026-07-03

### Changed

#### 레이아웃 편집기 번들 분리 (초기 접속 payload 축소)

- 코어 번들(`template-engine.min.js`)에서 레이아웃 편집기 코드를 분리해 별도 `layout-editor.min.js` 로 빌드한다. 편집기는 `/admin/layout-editor/*` 진입 시에만 런타임 `<script>` 주입으로 지연 로드된다. 일반 페이지 초기 접속 gzip payload 458KB → 261KB (약 43% 감소).
- `template-engine.ts` — `LayoutEditorChrome` 정적 import 제거. `renderTemplate()` 편집기 분기가 `loadLayoutEditorBundle()`(신규)로 번들을 지연 주입한 뒤 `window.G7Core.__LayoutEditorChrome` 를 기존과 동일한 provider 트리(Translation/Transition/Responsive/Slot) 안에서 렌더한다. 로드 실패 시 인라인 에러 화면 폴백. `checkLayoutEditorMode`(dep-free URL 파서)는 코어에 유지.
- `G7CoreGlobals.ts` — `initCoreRuntimeExports()`(신규)가 코어 런타임 표면(DynamicRenderer/엔진 싱글톤/컨텍스트/Logger/AuthManager)을 `window.G7Core.__runtime` 으로 노출. 편집기 번들은 빌드 시 alias-shim(`layout-editor/__runtime-shims/`)으로 이 전역을 빌려 써 코어 런타임을 0바이트 중복으로 재사용하고 싱글톤/React Context 동일성을 보장한다.
- `layout-editor-entry.ts` + `vite.config.editor.js`(신규) — 편집기 번들 엔트리/빌드 설정. React/ReactDOM/`react/jsx-runtime` 은 external → `window.React` 등 단일 인스턴스 재사용(자체 React 사본 미포함). 코어 런타임은 커스텀 `resolveId` 플러그인으로 shim 치환.
- `core:build`(`BuildCoreCommand.php`) — 엔진 번들 + 편집기 번들을 순차 빌드. `--watch` 는 양 번들을 `vite build --watch` 로 병렬 감시.
- 기존 편집기 확장점 stub/큐 핸드셰이크(`initLayoutEditorStub` → `exposeLayoutEditorGlobals`, engine-v1.50.0)가 번들 경계를 넘어 그대로 동작(편집기 로드 시 큐 flush).

#### DevTools 번들 분리 (디버그 전용 코드 초기 로드 제거)

- 개발자 진단도구(DevTools)의 디버그 전용 무거운 모듈(패널 UI/진단엔진/서버커넥터/스타일추적기)을 메인 코어 번들에서 분리해 별도 `devtools.min.js` 로 빌드한다. `initDevToolsAPI()` 가 디버그 모드(`isEnabled()`)일 때만 런타임 `<script>` 주입으로 로드한다. 디버그 꺼진 일반 사용자는 이 코드를 받지 않는다. 레이아웃 편집기 분리와 합쳐 초기 접속 gzip payload 458KB → 221KB (약 52% 감소).
- `G7CoreGlobals.ts` — `DiagnosticEngine`/`ServerConnector`/`StyleTracker`/`DevToolsPanel` 정적 import 제거. `initDevToolsAPI()` 는 디버그 OFF 시 최소 API 만 노출(번들 미로드), ON 시 `loadDevToolsBundle()`(신규)로 `window.G7Core.__devtools` 를 지연 로드한 뒤 진단/서버덤프/패널을 활성화. `G7DevToolsCore`(추적 코어, 디버그 무관 항상 필요)는 메인 번들에 상주하며 `G7Core.__runtime` 으로 공유.
- `devtools-entry.ts` + `vite.config.devtools.js`(신규) — DevTools 번들 엔트리/빌드. React external → `window.React` 단일 인스턴스, `G7DevToolsCore` 는 shim(`devtools/__runtime-shims/`)으로 메인 번들과 공유(재번들 0바이트, 싱글톤 동일성).
- `core:build` — 엔진 + 편집기 + DevTools 3개 번들 순차 빌드. `--watch` 는 3개 `vite build --watch` 병렬.

## [engine-v1.50.0] - 2026-06-29

### Added

#### 위지윅 레이아웃 편집기 — 인프라 / 진입

- `/admin/layout-editor/{identifier}` URL 분기 신설 — `template-engine.ts` `renderTemplate()` 가 코어 컨텍스트 래퍼(Translation/Transition/Responsive/Slot) 안에 `LayoutEditorChrome` 셸을 렌더한다. `LayoutEditorContext`(useReducer 도메인 상태) + `EditorToolbar` + `RouteTreePanel`(5그룹: 공통 레이아웃/템플릿/모듈/플러그인/모달, `source` 메타 기반) + `EditEntryFab`(운영 화면 좌측 하단 편집 진입) 구성.
- 진입 경로 — 템플릿 관리 화면에 `[코드 편집]`+`[레이아웃 편집]` 2버튼, 운영 화면 FAB(편집 권한자 한정, `?route={path}` 로 보던 화면 선택 진입), `window.G7Config.activeModules`/`activePlugins` 메타 키 신설.
- 비활성 템플릿 admin 자산 서빙 — `AdminTemplateAssetController`(getEditorAssets/serveComponents/serveRoutes/serveEditorSpec/serveLanguage) + `core.templates.layouts.edit` 가드 + 활성→`_bundled` 폴백. 비활성 템플릿도 편집/저장 가능.
- 편집기 셸 다국어 — `$t:layout_editor.*`(chrome/palette/insertion/overlay/save/preview/device/zoom/access_error 등) ko/en partial + g7-core-ja 번들 동기.
- URL ↔ selectedRoute 양방향 동기화(`buildEditorUrl`/`useEditorUrlSync`, popstate 복원), 좌측 패널 접힘 영속화(`localStorage`), 라우트 트리 검색 + 키워드 `<mark>` 강조(다국어 표시 라벨·path 양쪽 매칭).

#### 프리뷰 캔버스 / 샘플 데이터 / 격리 store

- `PreviewCanvas` — 백엔드 병합 응답(`with_source_meta=1`)을 `DynamicRenderer` 로 실제 렌더하고, 데이터소스는 네트워크 fetch 없이 `sampleDataProvider`(5단계 우선순위: spec_byId→spec_byEndpoint→core_preset→fallback→inferred, 6종 코어 프리셋)로 채운다. `__source` 출처 네임스페이스로 같은 data_source id 의 확장별 shape 충돌을 해소.
- 캔버스↔호스트 격리 store façade(`installPreviewCanvasStore`) — 마운트 동안 `window.__templateApp`/`G7Core.dispatch`/`modal`/`toast` 를 in-memory 격리 인스턴스로 swap, 언마운트 시 복원. `ComponentRegistry.createIsolatedInstance()` + `ActionDispatcher.getHandler()` public 노출로 호스트 싱글톤과 충돌 회피. 라우트 `:param` 토큰은 `deriveSampleRouteParams` 휴리스틱으로 자동 주입.
- 출처 메타 옵션 — `LayoutService::getLayout/loadAndMergeLayout` `withSourceMeta` 로 각 노드에 `__source:{kind:base|route|extension,...}` 부여, 편집 응답에만 자식 `lock_version` + `__editor.original`(저장 SSoT) 동봉. 일반 렌더는 응답 100% 동일. `DynamicRenderer` 가 `__` 접두 메타 키를 DOM 전달 직전 일괄 차단.
- 반응형 디바이스 미리보기 — 데스크톱/태블릿/모바일 토글 + 줌 슬라이더 + `custom` 폭 입력(320~1920px 클램프). 디바이스 폭이 캔버스보다 넓으면 `transform:scale()` 시각 축소.

#### 요소 추가 / 드래그앤드롭 / undo·redo

- 요소 추가 팔레트(`ComponentPalette`) — 카테고리 사이드바 + 검색(영문명·태그·다국어 표시 라벨 매칭) + 그리드 카드. `editorSpec.componentPalette.groups`(템플릿 소유) 정의대로 카테고리 렌더, 미제공 시 components.json type 폴백. `nesting.accepts` 로 부모가 받을 수 있는 컴포넌트만 노출. 신규 노드 골격은 `entries[name].defaultNode`(템플릿 SSoT, 두 번들 템플릿 전수 작성) 우선·`props.default` 폴백, 미정의 시 클릭 비활성 + 배지. audit `editor-spec-i18n-strings`(평문 차단) coverage 등록.
- 삽입 어포던스(`InsertionAffordances`/`useInsertionPoints`) — 선택 요소 외곽 4방향 + 버튼, 부모 computed display/flex/grid 로 활성 방향 결정. 잠긴 영역(확장 조각/공통 레이아웃/partial/데이터 반복)에서도 형제 삽입 anchor 기준으로 + 버튼을 노출(잠긴 노드 자체는 무변형).
- 드래그앤드롭 재배치(dnd-kit `PointerSensor`, `pointerWithin`) — 명시적 드롭 슬롯 방식(`buildDropSlots`, slot id 에 컨테이너 path+인덱스 인코딩 → 기하 추론 0). gap/nest 슬롯, 조상 체인 + 형제 컨테이너로 레벨 한정, `display:contents` 래퍼 시각 흐름 투명화, `DragOverlay` 고스트는 `cloneNode`+portal(scale 좌표 왜곡 회피). 컨테이너 밖으로 빼낸 요소를 다른/원래/깊은 컨테이너로 재이동, 선택 기준 드래그(자식 영역에서 시작해도 선택 부모 이동), `nestingRules`(canDrop/isDraggableNode/isContainerComponent, 폴백 없음).
- undo/redo(`useEditorHistory`) — 추가/삭제/이동/속성/인라인 텍스트 5종 push, Ctrl+Z / Ctrl+Shift+Z·Ctrl+Y(⌘ 동등), input 포커스 중 미가로채기, 툴바 ↶/↷ 동기. 다른 레이아웃으로 붙여넣기(`editorClipboard`, sessionStorage 직렬화).
- 단축키 보강 + 단축키 맵 모달 — 중앙 키맵 SSoT(`editorShortcuts.ts`) + 전역 디스패처(`useEditorShortcuts`, 입력칸/모달 포커스 가드), 복사·잘라내기·붙여넣기·속성·삭제·부모 선택·선택 해제·요소 추가·코드 편집·미리보기·다국어·저장·나가기·초기화 등 전수 결선. `ShortcutHelpModal` 플랫폼별 표기.

#### 선택 / 잠금 / 속성 편집

- hover/선택 오버레이(`ElementOverlay`/`useElementSelection`) — `data-editor-path` DOM↔노드 매핑, hover 점선·선택 실선, 컨텍스트 메뉴(속성/복사/삭제), 8방향 리사이즈 핸들, base/extension 잠금 어포던스, navigate 기반 "이 화면 편집" 네비. 선택 요소 컴포넌트 타입 식별 라벨(작은 요소는 박스 바깥), 잠금 영역 출처 식별 칩 3종(확장명·공통 레이아웃 파일명·데이터소스 id), 겹친 부모 선택(타입 칩 ↑ 버튼 + 키보드 ↑/Esc).
- 속성 편집 모달(`PropertyEditorModal`) — `[설정]`/`[속성]`/`[스타일]`/`[고급]`/`[동작]`/`[표시조건]`/`[번역]` 탭. 레시피 엔진(`recipeEngine`, apply 4종: classToken/styleProp/cssVar/propValue, CSS 프레임워크 비가정)이 컨트롤↔노드 패치를 양방향 변환, 위젯 레지스트리(segmented/slider/select/toggle/color/image/tag-input/dimension/icon-picker/options-list 등) + `reverseResolve` 역해석·고급 값 무손실 보존. 편집 중 캔버스 잠금/딤(선택 외 요소 클릭 차단, 모달 스택 파생 자동 해제), 모달 드래그 이동 + 선택 요소 자동 회피.
- 코어 제공 "요소 ID" 속성 일괄 부여(`coreProps.ts`/`CoreIdControl`) — 모든 draggable 컴포넌트의 [속성] 탭 최상단에 표준 `node.props.id` 편집(바인딩식 읽기전용, HTML 안전 문자 sanitize, `coreProps:false` opt-out). 컴포넌트 id passthrough 전수 적용.
- 캔버스 모서리/변 드래그 리사이즈(`useResizeHandles`, 경량 포인터, scale 보정) + 가로/세로 자유 입력 `dimension` 위젯(`320px`/`50%`/`auto`, editor-spec options=프리셋 칩) — 속성 모달과 양방향 동기.
- 공유 propControl 21종 + icon-picker/options-list 위젯, 신규 스타일 컨트롤 묶음(글자색·boxShadow·borderStyle/Color/Radius·opacity·overflow·fontItalic·textUnderline·whitespace·justify, editor-spec classToken SSoT), 여백 측별 독립 편집(일괄/개별, pt/pr/pb/pl 공존, `recipeEngine.groupPrefixes` + 다중 토큰 tokenTemplate), 정렬 박스(flex) 노드 파생 판정 + 해제 토글.

#### 색 모드 / 디바이스 분기 / 다크 프리뷰

- 스타일 탭 색 모드(라이트/다크) × 디바이스 직교 2축 편집 — 하나의 `StyleScope` 로 묶어 `recipeEngine` 이 base `props` 또는 `responsive.{preset|커스텀범위}.props`(다크는 `dark:` classToken)에 무손실 기록·역해석. 다크는 classToken만 편집(인라인 색은 읽기전용 보존), 디바이스 미오버라이드는 base 상속 placeholder, scope별 표시점(●) + "기본값으로 초기화", 디바이스 단일 토큰 편집 시 기본 className 시드로 기본 스타일 유실 방지. 묶음 상단 공용 색모드 탭(`ColorSchemeTabs`, per-control 복제 금지). 툴바 라이트/다크 프리뷰 토글.
- 색 컨트롤 템플릿 스타일 라이브러리 대응 — 프리셋 색은 고정 토큰(`apply.tokens`+swatch, 라이트/다크 모두), 자유 HEX는 `tokenTemplate`(`text-[{value}]`) 라이트 전용(다크 탭 자유입력 비활성 안내).
- 다크 프리뷰 색 모드 격리 — 템플릿 `darkMode` 스펙(strategy/ancestorSelector/previewIsolation)으로 코어 CSS 서빙 API 가 다크 조상 셀렉터를 프리뷰 마커(`.g7le-preview-dark`)로 치환(일반 페이지 CSS 무영향), `flattenLayers` 로 cascade-layer 평탄화, `usePreviewDarkIsolation`(MutationObserver)로 어드민 `html.dark` 침범 차단, 권한 가드 CSS 는 Bearer fetch→`<style>` 주입.

#### 디바이스별 별도 구성(반응형 자식 교체)

- `responsive.{키}.children` 자식 완전 교체형 편집 정합 — 모바일/태블릿 보기에서 보이는 구성 요소가 정확히 선택·수정되고(같은 자리 PC 구성 오선택 차단), 분기 출처 배지(모바일 구성), 구성 경계 이동 차단, ComponentPath 가 디바이스 분기를 1급 표현(`responsive.{키}.children.{N}`). 디바이스 전용 구성 분리/해제(기본 구성 복제 시작, 포함 관계 안내), 디바이스 목록 동적 수집(기본 4종 + portable + 사용자 폭 구간 다수), 다른 디바이스 구성 이동 버튼·전용 구성 안내 배지, portable 구간 스타일 표시, 더 좁은 디바이스 전용 분리.

#### 다국어 인라인 편집 / 데이터 칩 / 커스텀 키 관리

- 콘텐츠 로케일 전환(`LocaleSwitcher`, 캔버스 프리뷰만) + 더블클릭 인라인 편집(`useInlineEdit`/`InlineTextEditor`, 평문·기존 `$t:` 키 모두 `$t:custom.*` 자동 생성) + 인라인 서식 툴바(`InlineTextToolbar`, styleControls 선언분만) + 속성 모달 [번역] 탭(`TranslationField`, 전체 로케일 일괄 PUT). 낙관적 즉시 반영(키 생성 왕복 깜빡임 제거) + "모든 언어 편집" 바로가기.
- 텍스트(보간) 데이터 연결 — 평문+다국어+데이터 공존: 평문 부분 다국어 키화(param 정규화, 언어별 어순 보존), 데이터는 드래그 가능한 원자 칩(글자 사이 어디로든 이동, 언어별 독립 위치, 캐럿 미리보기), 인라인 `+데이터`(커서 위치 삽입), 삽입=즉시 키화([번역] 탭 활성), 칩 X 로 전 로케일 해제. 대상 컴포넌트 12종 자동 인식 + capability `textBinding` opt-in/out, [번역] 탭 자리표시 보호 가드.
- 데이터 칩 전면 확대 — 속성 창 텍스트 칸·선택지 라벨·목록 항목·표 셀·"다국어 키 관리" 화면·컴포넌트 속성 전반·페이지 설정 전 탭의 값 입력칸에서 데이터 칩/표현식을 동일하게 다룬다(값 전용 칸은 번역키 미생성). 칩 파서가 논리식(`||`)·파이프 서식(`| date`/`| 숫자`)·중괄호 객체 처리·다중 데이터를 정확 분리, 칩 이름은 핵심 데이터명만 표시. 설정참조(`$core_settings:`/`$module_settings:`/`$plugin_settings:`)도 친화 칩으로 시각화(공용 `inlineBindingUtils` SSoT).
- 커스텀 다국어 키 관리 모달(`CustomTranslationManager`) — 목록·필터(전체/사용중/미사용)·로케일별 일괄 편집(낙관락 PUT, 409 안내)·삭제. 좀비(고아) 키 자동 표시 — 저장 시점 백엔드 리스너(`MarkOrphanedCustomTranslations` + `CustomTranslationUsageScanner`)가 미참조 키를 `orphaned` 전이(런타임 병합 자동 제외), 캔버스 실시간 사용 여부 라이브 배지 병행.
- 텍스트 propControl 동적 다국어 인프라 — `widget:"i18n-text"`+`apply:propValue` 컨트롤을 `I18nTextField`(미리보기 + ko/en/ja 펼침 + 바인딩 읽기전용)로 전수 자동 승격. 공통 SSoT(`useCustomTranslation` `commitText`/`classifyCustomText`)로 인라인·목록·propControl·label_key 통일. children 항목 텍스트도 동일 위젯 승격(공용 `nodeTextPath`).

#### 데이터 바인딩 / 데이터 소스 편집기

- 데이터형 prop ↔ 데이터소스/상태 바인딩 — capability `dataProps`(shape scalar/array/object) 선언분만 [속성] 탭 "데이터 연결" 영역 노출(구조/수치/enum prop 비대상). 🔍 검색형 데이터 피커(친화 명칭·소스·경로·미리보기값 매칭, shape 일치 후보만) + 순수 후보 빌더(`bindingCandidates`, 편집기 샘플 데이터·`_global`·per-state local/query/route·`_computed` 평탄화) + 상태값 명칭 카탈로그(`stateLabels`, `$t:` 키, 로케일 동적 대응). `parseBindingExpression` 이 안전 바인딩(`?.`/`?? []`)을 정규화 인식, `buildBindingExpression` 이 shape별 안전 형태로 재기입. 양 템플릿 전 컴포넌트 dataProps 전수 선언, 입력/선택 계열 19종 보강, audit `editor-datapropspec-shape-valid`.
- 반복(iteration) 데이터 연결 공용 영역(`IterationBindingSection`) — `node.iteration.source` 를 가진 모든 노드의 [속성] 탭 최상단에 "반복 데이터 연결"(array shape 후보, item_var/index_var 읽기전용 힌트).
- 데이터 소스 편집기(`DataSourcesPanel`, 페이지 설정 [데이터] 탭) — 현재 레이아웃 data_sources CRUD(id/label_key/type/endpoint/method/auth/loading/params/fallback, JSON 검증). 자체/상속 분리 저장(`patchDocumentRaw`, `__editor.original` SSoT), 신규 소스 즉시 검색 후보 반영. 양 번들 템플릿 134 data_source + 확장 주입 118 data_source 전수 `label_key` 부여 + 확장 출처 배지(모듈/플러그인), audit `data-source-label-key-coverage`.

#### 노드 에디터(목록 / 표 / 배열)

- 범용 노드 에디터 슬롯(kind-agnostic) — capability `nodeEditor:{kind,params}`/`canvasOverlay:{kind,params}` + 레지스트리(`nodeEditorRegistry`/`canvasOverlayRegistry`) + `registerCoreEditors`. 코어는 kind 만 알고 디스패치(분기 0, 템플릿 재등록 가능), 미등록 안전 디그레이드. 템플릿 확장점 `G7Core.layoutEditor`(registerWidget/registerNodeEditor/registerCanvasOverlay) + ready 큐(`initLayoutEditorStub`, initTemplate 선등록 유실 방지).
- 목록 children 노드 에디터(`ChildrenListControl`) — Ul/Ol/Nav/Form/Li 자식 트리 추가/삭제/정렬, 항목 텍스트 다국어(직접 text + 중첩 텍스트 자손 탐색, 장식 노드 보존), [속성] 탭 배치(스타일 탭=CSS 전용). 폼 항목 라벨+입력칸 묶음 추가·`itemFields`/`childTemplate`/`childLabel` 스펙 선언.
- 표 노드 에디터(`TableEditor`) + 캔버스 인플레이스 오버레이(`TableInplaceOverlay`) — 트리↔논리 grid 어댑터(`tableGridModel`, 병합 고려), 행/열 추가·삭제·이동(밴드=병합 블록 단위, 섹션 경계 가드, 이동 불가 시 비활성+사유), 셀 병합/해제, 2단계 선택(표→셀)+Shift 영역 선택, 셀 테두리/배경색/내부 여백 시각 피커(프리셋 토큰+자유 HEX 인라인 SSoT, 라이트/다크 공용 탭, border-collapse 공유 변 보정), 셀 텍스트 다국어(복합 셀 구조 보존)+인라인 서식 툴바, 전용 거터 레일+빈 셀 최소 크기(편집기 전용 CSS), 속성 패널 미니 미리보기 실테두리 반영.
- 배열 노드 에디터 — `ArrayItemsEditor`(정적 배열 prop 항목 추가/삭제/정렬/필드편집, 위젯 text/i18n-text/select/boolean/icon/number/color/number-list, 원시 `string[]` 지원, 정적-바인딩 가드, `defaultItems` 시드)·`array-group`(다중 배열 prop, BarChart labels+datasets)·`array-cell-tree`(중첩 cellChildren, CardGrid cardColumns). 템플릿 인플레이스 레퍼런스(`registerCanvasOverlay`, `data-editor-item-path` 마커). TagInput 계열 5종 options 편집기 보완.

#### 표시조건 / 동작 / 페이지 상태

- 표시조건 편집(`ConditionBuilder`/`conditionRecipeEngine`) — 친화 조건 카테고리(로그인/권한/데이터 유무·로딩·실패/필드 값/화면 상태/수정·생성/입력 오류) 택1 + "그리고/또는" 결합(단일 표현식 합성). 변종 방어 인프라 4계층(recipe-local alias·specificity 우선 매칭·path-shape 가드+backreference·전역 정규화 위임), audit `condition-recipe-duplicate`.
- 동작(액션) 편집(`ActionRecipeEditor`/`actionRecipeEngine`) — 이벤트별 친화 명칭(이동/메시지/상태 바꾸기/새로고침/서버 호출), apiCall onSuccess/onError 중첩 재귀 조립, 올바른 핸들러 규칙(navigate/apiCall/setState/toast/refetchDataSource, top-level target) 생성. 동작 이벤트 친화 명칭 15종 보강(audit `editor-event-label-coverage`).
- 동적 핸들러 이름 디스패치 — 액션 `handler` 가 `{{...}}` 바인딩이면 `ActionDispatcher.executeAction` 이 컨텍스트로 먼저 해석한 뒤 라우팅한다(`resolveActionRef` 직후, 프리뷰 억제·switch 앞). 백엔드 응답이 호출할 핸들러 풀네임을 내려주는 provider-agnostic 디스패치(결제 진입 `handler: "{{response.data.pg_payment_handler}}"`)를 지원. 빌트인 26종은 리터럴이라 미진입(무영향), nested(conditions/sequence)도 동일 경유로 자동 적용, 프리뷰 억제 판정·미등록 graceful skip 도 해석 이름 기준. 편집기 "결제 진입" recipe(`requestPgPayment`)로 친화 입력(핸들러·결제 데이터 칩, `chipContext='response'`), `actionRecipeEngine.matchAction` 핸들러 비교를 placeholder-aware 로 보강(리터럴은 정확 일치, `{{key}}` 는 `extractValues` 위임).
- 중첩 액션 친화 편집 확대 — apiCall `onSuccess`/`onError` 와 `sequence`/`parallel` 의 actions 를 `advanced` 잠금에서 풀어 친화 중첩 액션 빌더(action-list)로 편집한다(응답 후속·다단 동작을 코드 없이 추가/순서/속성·데이터 칩 편집). 재귀 `ActionListBuilder` 가 동일 recipes·candidatePools 로 펼쳐지며 `summarizeAction` 은 action-list 트리 param 을 카드 요약에서 제외(`[N]` 토큰 누출 방지). `switch.cases` 는 객체맵 구조라 잠금 유지.
- `conditions` 핸들러 친화 recipe + `branch-list` 위젯 신설 — 조건 분기(`[{if, then}]`)를 분기별 실행조건(조건식 데이터 칩)·동작(중첩 액션 빌더, 단일/배열 both) + 분기 추가/삭제/순서로 친화 편집. recipe build 는 `conditions` 를 액션 최상위 키(`{handler:'conditions', conditions:'{{branches}}'}`)로 두어 `handleConditions` 와 정합, sole-binding 통째 캡처로 `then` 구조 무손실 왕복. 이 셋이 합쳐져 `sequence → apiCall.onSuccess → conditions → then` 깊이의 결제 진입까지 코드 없이 편집 가능(특정 템플릿/모듈 비의존, 코어 전역).
- 동작 입력칸 객체값·경로형 setState 표시 정합 — (1) apiCall `body` 위젯을 `data-chip`(스칼라/표현식)에서 `key-value` 로 바꿔 필드 맵(`{temp_order_id, orderer, ...}`)을 키별 데이터 칩 행으로 편집한다(객체를 단일 칩으로 받아 `[object Object]`·JSON 분해 깨짐이 생기던 문제 제거). (2) setState 의 경로형(`{target:'_local.X', value:V}`)을 인식해 `value` 를 상태 키 이름이 아니라 그 경로에 넣을 단일 값으로 표시(타입 보존 `InitialStateValueEditor`). (3) 컴포넌트 [동작] 탭이 `bindingCandidates` 를 동작 입력칸까지 전달하지 못해 데이터 칩 추가(🔍) 가 안 뜨던 회귀를 수정(`PropertyEditorModal`→`ActionRecipeEditor`).
- 페이지 상태 토글 + 시뮬레이션(`PageStateSwitcher`/`pageStateSimulator`) — `editor-spec.states` 의 sampleData 오버라이드·초기 `_local`/`_global`/`query`/`route` 패치·폼 검증 실패를 캔버스에 재시뮬레이션(`_localInit` 권위 주입으로 init_actions 이김). scope 매칭(route glob/base/modal, 실제 path 일치), 번들 템플릿 states.json 전수 작성(profile/edit·settings·users 등). 반복 항목 편집 모드 진입 골격.

#### 버전 히스토리 / 실데이터 미리보기 / 확장·모달 조각 편집

- 버전 히스토리 모달(`VersionHistoryModal`/`useLayoutVersions`) — 저장 버전 목록(번호·시각·저장자·변경량 +N/-N/char_diff·최신 배지) 조회·복원(`reload` 캐시 버스트+activeDocument 재로드, 낙관적 잠금 정합) + 버전 비교 diff(`VersionDiffView`/`lineDiff`, 자체 LCS·Unified diff·외부 라이브러리 0). 실데이터 미리보기(`useLayoutPreview`) — 미저장 문서를 저장 마스킹 후 `storePreview`(30분 TTL)→`/preview/{token}` 새 창, `mod+p` 결선.
- 확장(주입 조각) 시각 편집 — 호스트 레이아웃 전체를 백엔드 평가 상태 그대로 렌더 + 편집 조각만 역스포트라이트, 모달 안 주입 조각(약관/주소 검색/본인인증)도 모달 열어 편집, 화면 상태 전수 정의(배송지 직접 입력·모바일 드로어·쿠키 배너·이니시스 등), 시각 편집 불가 시 코드 편집 안내 디그레이드. 라우트↔모달/확장 연결 목록(정적 매칭 `host_layouts`, 트리 인라인). 확장 버전 기록·복원·트리 버전 배지(`useExtensionDocument`/`VersionTarget` 일반화 + 백엔드 LayoutExtensionVersion*).
- 공통 레이아웃 슬롯 가시화+잠금(점선 "콘텐츠 영역" 라벨, 선택/드롭 전체 잠금), 헤더/푸터 선택 가능(시각적 루트 editorAttrs 전달 + 핸들 클릭 최심 노드 위임).

#### 저장 / 동시성 / 접근 오류 / devtools

- 문서 저장·dirty·동시성(`useLayoutDocument`) — `patchLayout`/`save`(`expected_lock_version` PUT, 활성 확장 재검증, 200/409/422/network 분기), 저장 마스킹(`stripInheritedFromLayoutContent`, base/extension/partial+메타 제거), 라우트 전환 세션 캐시 복원 + 트리 dirty 배지(●) + beforeunload 가드, 레이아웃 초기화(`reload`). `SaveFeedbackBanner`(6종 SaveResult, concurrent 모달). 낙관적 잠금 인프라(`lock_version` 컬럼 + `ConcurrentModificationException` + 409 + 백엔드 `UpdateLayoutContentRequest::prepareForValidation` 마스킹 가드).
- 접근 오류 패널(`AccessErrorPanel`) — kind별(unauthorized/forbidden/not_found/server_error/network/unknown) 아이콘·톤·필요 권한 칩·액션, 401 자동 로그인 redirect(`AuthManager.getLoginRedirectUrl`), 자산/라우트 실패 통합. `access_error.*` 키 17건.
- devtools 트래커 다수 — editor-state/selection/dnd/document/history/sample-data/spec-merge/property-patch/i18n/page-state(메타 키만 적재, 노드 내용물·평문 미적재, 언마운트 clear).
- 공용 모달 인프라(`EditorModalContext`/`EditorModalRoot`/`useEditorModal`) — 코어 `_global.modal` 과 분리(격리 store 충돌 회피), 백드롭/ESC 닫기, depth 무제한 스택. 부유 드롭다운 공용화(`FloatingDropdown`, `position:fixed`+anchor rect 로 flip/clamp 자동 보정, 외부 pointerdown/ESC 닫기) — 데이터 검색 피커·검색 드롭다운 전반 적용.

#### 페이지 설정 모달(8탭)

- 페이지 설정 모달 — 기본 정보·검색엔진·화면 동작·로딩 화면·자동 계산·초기 상태·에러 처리·데이터 8탭, 탭별 고급 항목 배지, 즉시 반영(영속은 툴바 저장). 켬/끔 하위 설정은 숨기지 않고 비활성(회색) 표시, 공용 토글 스위치, 모달 최대 높이 화면 적응 + 내부 스크롤, ESC 닫힘 차단([닫기]/[✕]만).
- 기본 정보 — 페이지 이름·설명·편집기 트리 라벨(다국어+데이터 칩), 메뉴 아이콘 고르개, 접근 권한 태그.
- 검색엔진(SEO) — 노출 켬/끔·페이지 종류·연동 확장/데이터·sitemap 우선순위/주기·검색 제목/설명, 소셜 공유(OG/Twitter, 비운 칸 기본값 출처 배지+잠금, 고급 이미지 옵션), 구조화 데이터(직접 지정 토글, 확장 자동값→연결 칩 출발, JSON-LD 미리보기), 검색 변수(자동/값채움/직접 추가 3그룹), 봇 미리보기(서버 권위 계산). 확장 제공 SEO 자동값을 출처 연결 칩 + [다른 데이터로 바꾸기]로 표시(언어팩 키 기반 명칭).
- 화면 동작 — 핸들러 카탈로그(코어+확장)에서 골라 순서 배치(드래그 손잡이), 친화 요약+코드 보기+출처 배지+실행 조건, 부모 상속 동작 잠금(읽기 전용). 모든 동작 입력칸 데이터 칩·표현식 친화 입력(저장소 키·상태 값·setState 키–값·navigate query 등), 모달 선택 `modal-picker` 위젯(친화 명칭).
- 로딩 화면 — 켬/끔·덮을 범위(전체/특정 영역, 영역 고르개)·표시 방식 5종+옵션·기다릴 데이터, 상속 표시 + [이 화면만 바꾸기], 안내 문구 다국어, 별도 컴포넌트 선택 창.
- 자동 계산 — 친화 보기 + "직접 만들기" 3단계 + 샘플 데이터 결과/타입 미리보기, 부모 계산값 덮어쓰기/되돌리기, 모든 값·경로 칸 데이터 칩·표현식, firstOf 후보·배열 인덱스 평문 유지.
- 초기 상태 — 로컬/전역/격리 시작값(문자/숫자/예아니오/없음/목록/묶음+중첩 블럭 편집), 종류 선택 추가, [코드로]/[블럭으로] JSON 전환(문법 오류 저장 차단), 값 이름 검증(영문 시작), 부모 상속 표시·덮어쓰기.
- 에러 처리 — 상태 코드별 동작 행(표준 401~503 기본 표시, 출처: 이 페이지/상속/템플릿), 7종 동작+오류 정보 데이터 칩, 코드 미리보기, 상속 덮어쓰기 안내.
- 데이터 탭 — 데이터 소스 편집을 종류별 섹션(본문 타입·성공/실패 후속·코드별 오류·조건부 로딩·재진입 재요청·실시간 수신)으로 확장 + 전역 헤더·외부 스크립트 읽기전용.

#### 표현식 분해 트리

- 조건에 따라 달라지는 제목·설명·값을 조각별 분해 편집 — 조건 분기(`A ? B : C`)·기본값 폴백(`A ?? B`/`A || B`)·이어붙이기(`A + B`)를 트리로 풀어 각 분기를 다국어 입력칸(번역 탭·데이터 칩)으로 편집, 중첩 재귀 표현. 한 줄 미리보기+[수정]/[접기], [원본 식 보기] 토글, 친화 빌더 가능한 단순 조건만(복잡 조건 읽기전용으로 원본 무손상). 조각 손잡이 드래그 순서 변경·추가([+조각]/[+값이 없을 때 대신])·삭제, 일반 이름↔표현식 양방향([표현식으로 바꾸기]/[일반 이름으로], 되돌림 미리보기·경고, 첫 결과 데이터 칩 복구). 페이지 이름·설명에서 검색엔진 값 칸·컴포넌트 속성 전반으로 확대.

#### 본인인증(IDV) 인증 대상 선언

- `apiCall` 액션에 **`identity_target`** 선언 속성 신설 — IDV 428 인터셉트 시 인증 코드/링크를 보낼 대상(이메일·전화)을 흐름이 직접 선언한다. `auth_mode`/`errorHandling` 과 동일하게 apiCall 액션 최상위에 두며, `{ email?, phone? }` 형태로 표현식 바인딩을 지원한다. `ActionDispatcher` 가 428 인터셉트 지점에서 이 값을 평가해 `IdentityGuardInterceptor.handle(response, originalRequest, target)` 로 전달하고, launcher 가 `verification.target` 한 곳에서 읽는다. 비로그인(게스트) 흐름의 핵심 — 서버 428 payload 에는 target 이 없고(서버는 화면 입력값을 모름) 흐름이 선언한다. 로그인 사용자는 빈 값이어도 서버 세션이 도출하므로 무방하다. (배경: 비회원 주문 결제 시 본인인증 정책이 켜지면, 주문자·수취인에 이메일·전화를 모두 기재해도 launcher 가 주문자 입력값을 읽지 못해 "인증 대상이 필요합니다" 422 로 막히던 결함. 기존 launcher 는 회원가입/비밀번호 재설정 폼 경로만 하드코딩으로 알았다.)
- `G7Core.api`(axios) 호출 경로도 `config.identity_target` 로 동일하게 IDV 대상을 선언할 수 있다 — `apiCall`(fetch) 경로와 axios 경로 양쪽 모두에서 인증 대상 전달을 지원한다.
- `ensureIdentityVerified` 액션이 `params.target` 으로 선제 가드 시점의 인증 대상을 선언할 수 있다 (apiCall `identity_target` 과 동일 채널).
- 레이아웃 편집기 apiCall 레시피에 `identity_target` email/phone 입력칸 추가([고급] 영역) — 코드 편집 없이 인증 대상 선언을 편집할 수 있다.

#### 레이아웃 편집기 SEO 다국어 데이터 칩

- 레이아웃 편집기 검색엔진 탭(페이지 설정)의 데이터 칩 파서가 **SEO 다국어 추출 함수 `$localized(<경로>)`** 를 단일 바인딩으로 인식하도록 확장. 종전엔 `$localized(product.data.meta_title)` 같은 함수 호출이 `bindingCandidates.parseBindingExpression`·`expressionValueTree` 양쪽에서 복합식(raw)으로 떨어져, SEO 메타값을 입력해도 편집기가 친화 데이터 칩 대신 원시 식 문자열을 노출했다. 이제 `parseBindingExpression` 이 `$localized(<단순경로>)` 래핑(인자 1개·단순 경로)을 흡수해 인자 경로를 단일 바인딩으로 인지하고 `localeFn` 으로 함수명을 보존하며(`bindingChipLabel` 이 인자 경로를 친화 라벨로 표시), `expressionValueTree` 파서가 같은 형태를 단일 바인딩 리프(`{{$localized(path)}}`)로 환원해 `meta 우선 ?? name 폴백` 체인도 fallback 트리로 분해한다. `buildBindingExpression(sourceId, path, shape, localeFn)` 에 옵션 인자를 더해 데이터 교체 시에도 `$localized(<src>.<path>)`(옵셔널 체이닝/폴백 없음) 래핑을 보존한다(래핑이 빠지면 다국어 객체가 현재 로케일 문자열로 추출되지 않아 SEO 메타가 깨짐). 다인자·연산·리터럴 인자, 미등록 함수(`Math.max` 등)는 종전대로 복합식(raw) 폴백이라 손상 0. (배경: 상품·카테고리 SEO 제목/설명 다국어화 후, 사용자가 검색엔진 탭에서 설정한 SEO 메타 항목이 편집기 데이터 칩으로 표시되지 않던 결함.)

### Changed

- 동작 순서 변경 방식을 표현식 편집기와 통일 — 컴포넌트 [동작] 탭·페이지 설정 [화면 동작] 탭·데이터/에러 처리 동작 목록에서 손잡이 드래그 + 파란 삽입선으로 재배치(▲▼ 버튼 제거, 공통 레이아웃 상속 동작은 잠금).
- 코어 JSON 텍스트 편집 입력기를 공용 부품(`JsonBlockField`)으로 통일(데이터 소스 요청 파라미터·확장 주입 속성·초기 상태 [코드로] 동일 동작/오류 안내), 데이터 소스 [기본값]을 중첩 블럭 편집으로 일원화(raw JSON 모드 제거), [요청 파라미터]·[기본값] JSON 미리보기를 [미리보기 ▾] 토글로 전환.
- 데이터 검색 선택기를 모든 진입점에서 부유(`FloatingDropdown`) 상태로 통일(자동 위치 보정), 로딩 화면 기다릴 데이터·검색엔진 연동 데이터 목록을 [데이터] 탭과 동일 표기(표시 명칭+id+확장 출처 배지)로 직관화.
- 페이지 설정 항목 이름을 편집 중인 화면 단어장 우선 해석(관리자 단어장 폴백)으로 정정, `errors/{code}` layout_name 식별자 통일(`TemplateManager` 자동 부착 제거), `ActionDispatcher.handleOpenWindow`/navigate fallback 기본 `_self`(교차 이동 의도치 않은 새 탭 차단), `recipeEngine.applyRecipe`/`reverseResolve` optional scope 인자(기본 BASE_SCOPE 동일 동작), 편집 모드 nesting 컴포넌트 `editorAttrs` 패스스루(layout/composite 시각적 루트 spread, 사용자 페이지 no-op).
- `editorSpecLoader` 가 편집 대상 + 활성 모듈/플러그인 editor-spec 을 단일 병합본으로 합침(record key 병합·palette/states concat·nesting union·sampleData key 병합), `sampleGlobal` 코어 우선 deep merge 체인(충돌 시 코어 값+dev 경고), 라우트 트리 노드에 레이아웃 파일 경로 표시·툴바 템플릿 이름/버전+전환 드롭다운.
- `IdentityGuardInterceptor.handle()` 시그니처에 3번째 인자 `target?: { email?, phone? }` 추가(옵셔널, 하위호환). `VerificationPayload` 에 런타임 필드 `target` 추가, `IdentityVerificationTarget` 타입 export.

### Fixed

- 페이지 설정 [화면 동작] 탭이 기존 동작을 못 읽어 추가·저장 시 기존 동작이 통째로 사라지던 데이터 손실, "설정 저장하기" 저장할 값이 번역 문구용 읽기전용으로 잘못 배정, "화면 상태 바꾸기" 깊은 중첩 묶음이 `[object Object]` 로만 표시·편집 불가, 실행 조건(if) 칸이 평문이라 데이터·표현식 미연결, ≡/🔍/ƒx/?? 버튼 겹침·행 어긋남 등 동작 입력 결함.
- 평문+데이터 칩 혼합 값을 [표현식으로 바꾸기] 승격 시 중괄호 중첩(`{{...'{{route.id}}'...}}`)으로 식이 깨지던 문제 — 데이터 칩을 이어붙이기 식 데이터 항(`'...' + route.id`)으로 보존. [일반 이름으로] 되돌리기 시 첫 결과 데이터 연결이 빈 칸으로 사라지던 문제, 단일 데이터에 불필요한 표현식 편집기 펼침, 검색엔진 데이터 칸 [✓ 완료] 버튼 부재, [✎ 수정] 모드에서 데이터·설정 참조 raw 노출(칩 편집기 유지로 정정).
- 자동 계산 "먼저 있는 값 고르기" 후보 소실·깨진 식 저장·데이터 선택 칸 부재, 검색엔진 SEO 동적 변수 그룹 미분류(확장 정보 미전송), 미리보기 샘플 데이터 미반영·출처 표시 미갱신·상속 값 오표기, 로딩 화면 상속 표시·영역 고르개·구조화 데이터 자동 채움, 에러 처리 표준 상태 코드 행 누락·두 번째 입력칸 입력 불가·타이핑 소실(번들 errorRecipes.json setState 스프레드/openModal target/showErrorPage target 정정 포함), 모달 화면 높이 초과·탭 색 줄 잔존 등 페이지 설정 다수.
- 데이터가 든 다국어 문구 인라인 편집 시 계산식 일부(`|| []).length}}` 등)가 평문 노출·칩 이름 깨짐(관리자 사용자 관리·대시보드·본인인증·언어팩 등 개수/페이지 정보 화면 전반), 객체 형태 계산식·`{{error.errors ?? {}}}` 빈 객체 fallback 미평가, 모달 화면명 키 노출.
- 표 셀·목록 항목에 데이터 칩 끼운 직후 "데이터 영역" 잠금으로 인라인 편집 차단·표 미리보기 격자 키 문자열 노출, 데이터 칩 글자 사이 드래그 시 trailing click 으로 해제·`{p0}` 자리표시 잔존.
- 요소 이동 후 undo 시 복제(중복) 발생, 디바이스별 구성 안 요소 추가·이동·undo 미반영, portable 구간 라벨 "모바일" 오표기·스타일 미표시·전용 분리 불가·분리 해제 시 스타일 동반 삭제.
- 인라인 편집 중 글자색 classToken 실시간 미반영(폴백 인라인 color 가 토큰 색 가림 — 색 출처 없을 때만 적용), apiCall onSuccess 중첩 동작 추가 불가, 동작 카드 드래그 핸들 무동작, 영역 선택(🎯) 모드에서 편집 표식 미숨김·임시 ID 요소 선택 가능·딤 막 클릭 가로채기·고른 요소 잔류 선택.
- flex 노드 파생 판정 stale(DOM computed 고정), 캔버스 잠금 딤이 닫은 뒤 잔존(모달 스택 파생으로 자동 해제), 표시 권한 TagInput 후보 미주입(+추가 영구 비활성), 데이터 바인딩 요소 선택·이동 불가·네비 어포던스 오해 안내, 화살표 함수 `arguments` 부재로 인한 data_source 3번째 인자 판정 결함(단위 테스트 검출).
- 서버 응답 캐시 키와 무효화 경로 정규화 불일치로 저장 후 사용자 간 stale 노출(serve `?v` 정수화, 일반/편집기 `.meta` 키 동시 무효화), 편집기 후보 데이터를 admin 전역 broadcast 가 아닌 가드 엔드포인트 fetch 로 한정.
- `replace:true` navigate(탭 전환·필터 변경 등 같은 화면 내 URL 교체) 경로에서 데이터소스 `if` 조건이 재평가되지 않던 버그 수정. `updateQueryParams` 가 직전 진입 시점에 `if` 로 필터링된 `currentDataSources` 스냅샷을 그대로 refetch 하여, 탭을 클릭으로 전환하면 변경된 `query` 컨텍스트가 반영되지 않고 직전 탭의 데이터소스가 계속 선택되었다. 이제 원본(`if` 필터링 전) 데이터소스를 보존(`currentRawDataSources`)하고, `updateQueryParams` 에서 변경된 `query` + 최신 `_global` 로 `filterByCondition` 을 재평가하여 현재 탭에 맞는 데이터소스만 fetch 한다. (새로고침/URL 직접 진입 경로는 기존에도 정상 — 본 수정은 SPA 탭 클릭 전환 경로 전용.)
- iteration source / if 조건 / 반복 텍스트 바인딩에서 **배열·객체 리터럴**(`{{['a','b']}}`, `{{[{...}]}}`)이 렌더되지 않던 버그 수정. `isComplexExpression`(RenderHelpers.ts) 정규식이 `[`/`]`/`{`/`}` 를 인식하지 못해 리터럴이 "단순 경로"로 오판되어 `resolve()` 경로탐색 → `undefined` 가 되었다. 정규식에 `[]{}` 를 추가하여 리터럴이 `evaluateExpression`(원본 타입 유지) 경로로 라우팅된다. 순수 숫자 대괄호 인덱싱(`items[0]`, `entry[1]`)은 `resolve()`/`evaluateExpression()` 양 경로 결과가 동일함을 회귀 테스트로 입증 — 경로 이동에 따른 동작 변화 없음. (배경: 본인인증 이력 화면의 상태/발생위치 필터 체크박스가 배열 리터럴 source 로 정의되어 전혀 렌더되지 않던 결함.)
- `evaluateExpression`(DataBindingEngine.ts) 에서 `new Set(...)` / `new Map(...)` 가 `Set is not a constructor` 로 실패하던 버그 수정. `extractVariablesFromExpression` 의 `reserved` 화이트리스트에 `Set`/`Map`(및 `WeakSet`/`WeakMap`/`Symbol`/`Promise`/`BigInt`/`Error`)이 없어 이들이 컨텍스트 변수로 오인되어 `undefined` 로 가려졌고, `new Function` 본문에서 `new undefined()` 가 되었다. `Math`/`Date`/`Array` 등과 동일하게 표준 내장 객체로 화이트리스트에 추가한다. `eval`/`Function`/`globalThis`/`window` 등 위험 전역은 의도적으로 제외. (배경: 본인인증 이력 화면의 채널 필터가 `Array.from(new Set(...))` 로 후보를 도출하던 결함.)
- `ApiClient`(`G7Core.api`) response 인터셉터에 **HTTP 428 본인인증(IDV) 중앙 처리** 추가. 기존에는 `apiCall` 핸들러(`ActionDispatcher.handleApiCall`, native fetch) 경로만 `IdentityGuardInterceptor` 로 428 을 자동 인터셉트했고, `G7Core.api`(axios) 직접 호출 경로(모듈 JS 핸들러: 무통장 입금확인·주문 취소 등)는 401 만 처리해 428 이 와도 본인인증 모달이 뜨지 않았다. 그래서 각 모듈 핸들러가 `G7Core.identity.handle` 분기를 수동으로 복제해야 했고, 누락 시 본인인증 가드가 무력화됐다(주문 취소 핸들러 미노출 회귀). 이제 axios 인터셉터가 `428` + `identity_verification_required` 응답을 감지해 본인인증 모달 → verify → 원 요청(헤더/body 재사용) 자동 재실행을 중앙에서 수행한다. `apiCall`(fetch) 경로와는 별개 HTTP 클라이언트라 이중 처리되지 않는다.
- `createChangeEvent`(EventHelpers.ts) 가 checkbox/radio 이벤트의 `target.value` 를 `String(checked)`("true"/"false") 로 문자열화하던 버그 수정. Toggle/Checkbox 가 명시적 `value` 없이 `createChangeEvent({checked})` 로 만든 이벤트가 Form 자동바인딩의 **value 바인딩 경로**(currentValue 가 boolean 이 아닐 때 — 예: 폼 초기값이 아직 채워지지 않은 시점)로 처리되면, boolean 필드에 문자열 `"true"` 가 저장되어 백엔드 boolean 검증이 422 로 거부되었다(예: 이커머스 환경설정 "취소 시 재고 복구" 토글 ON 저장 실패). 이제 checkbox/radio 의 기본 `value` 를 boolean(`checked`) 으로 두어, checked 바인딩 경로(`target.checked`)는 기존과 동일하게 동작하고 value 바인딩 경로도 boolean 을 저장한다. 명시적 `value` 를 받는 호출(PermissionTree, HtmlEditor 의 textarea/multilingual)과 checked 만 읽는 호출(HtmlEditor isHtmlMode)은 영향 없음. (배경: troubleshooting-components-form.md 사례 5 — "엔진이 boolean 을 올바르게 처리, 문자열 변환 우회 불필요" 설계 의도와 정합.)
- 컴포넌트 `setState`(`target: "_local"`)가 canonical source(`_global._local`)에 동기화되지 않아, 검색(`navigate replace:true`) 직후 사용자가 선택한 필터가 풀리던 버그 수정. 목록 화면에서 필터(라디오/체크박스 등)를 선택하면 `ActionDispatcher.handleSetState` 의 COMPONENT path 가 컴포넌트 React 상태(저장소 A: `localDynamicState`)만 갱신하고 `_global._local`(저장소 B)은 갱신하지 않았다. 이후 검색 → `updateQueryParams` refetch → `updateTemplateData` 가 `currentDataContext._local` 을 stale 한 `_global._local`(init 기본값)로 되돌려, 선택한 필터 일부가 검색 직후 초기값으로 풀렸다(새로고침은 `handleRouteChange` 가 `query` 기반으로 `_global._local` 을 재구성하므로 정상). Form 자동바인딩은 이미 `setLocal(render:false)` 로 양쪽 저장소를 동기화하지만 명시적 `setState target:"_local"` 은 그렇지 않던 비대칭이 원인. 이제 COMPONENT path 도 GLOBAL STATE UPDATER path 와 동일하게 `globalStateUpdater({ _local }, { render: false })` 로 `_global._local` 을 동기화한다. `render: false` 이므로 추가 React 렌더는 발생하지 않으며(클릭당 렌더 횟수 불변), `scope: 'parent'|'root'` 및 isolated 타깃은 이 분기에 도달하기 전에 분리 처리되어 모달 상태 오염에 영향이 없다. (배경: 쿠폰·주문·배송정책 등 목록 화면 공통 결함.)
- `emitEvent` 액션의 결과(`_local._eventResult`)가 **같은 sequence 의 후속 액션에 전파되지 않던** 버그 수정. `handleSequence` 는 비-setState 핸들러 실행 후 `currentState` 를 `__g7SequenceLocalSync`(setLocal 이 설정)에서만 갱신하는데, `emitEvent` 는 `globalStateUpdater` 로만 `_local` 을 갱신해 `__g7SequenceLocalSync` 를 비워둔 채였다. 그 결과 emit 직후의 `setState`/`apiCall` 이 `_eventResult` 와 리스너가 갱신한 `_local`(예: 업로드된 `form.images`)을 보지 못하고 emit 이전 stale 스냅샷을 사용했다. 이제 `emitEvent` 가 `globalStateUpdater` 갱신과 동일한 시점에 `__g7SequenceLocalSync` 에 `_eventResult` 를 병합한 `_local` 스냅샷을 실어, `handleSequence` 가 이를 픽업한다. base 는 sequence 가 추적 중인 `context.state` 우선이라 in-flight `setState` 변경(예: `isSaving`)을 보존하며, sequence 밖(standalone emitEvent)에서는 글로벌 `_local` 로 폴백한다. 글로벌 `_local` 갱신 동작 자체는 종전과 동일하게 유지된다. (배경: 상품 수정 화면에서 이미지를 추가하고 저장하면 — 저장 sequence 가 `emitEvent(업로드)` → `apiCall(PUT)` 순서인데 — 업로드는 성공해도 PUT body 의 `form.images` 가 업로드 전 스냅샷이라 백엔드 `syncImages` 가 방금 올린 이미지를 삭제하던 회귀.)
- IME(한글·일본어·중국어) 조합 중 Enter 가 액션 키 필터에 매칭되어 **글자누락·이중제출** 이 발생하던 버그 수정. `ActionDispatcher` 의 key 필터(`action.key` 지정 keydown 액션)는 비교 전에 IME 조합 상태를 전혀 검사하지 않아, 한글 입력 후 Enter 로 조합을 확정하는 순간 그 Enter keydown 이 `key:"Enter"` 액션(검색·제출 등)을 조합 확정 *전* 값으로 발화시켰다. 결과적으로 (1) 조합 중 마지막 글자가 input 에 커밋되기 전 액션이 실행되어 글자가 누락되고, (2) 액션 실행 후 글자가 커밋되며 두 번째 keydown 으로 재실행되어 이중 제출이 일어났다. 이제 `isImeComposing` 헬퍼(`event.isComposing === true` 또는 legacy `event.keyCode === 229` 검사 — 브라우저별 조합 종료 keydown 차이 흡수)로 조합 중 keydown 은 key 필터 매칭에서 제외한다. 가드는 `action.key` 가 지정된 keydown 액션에만 적용되어, key 필터 없는 매 입력 setState 류 액션은 조합 중에도 종전대로 동작한다(회귀 0). 모달 오버레이 ESC 닫기 리스너에도 동일 가드를 적용해 조합 중 ESC 가 모달을 닫지 않도록 일관화했다. (배경: 상품·게시판 검색창에서 한글 검색어 입력 후 Enter 시 마지막 글자가 빠지거나 검색이 두 번 실행되던 결함 — 공개#54.)
- 본인인증(IDV) challenge 가 **부가 목적(성인인증 등) 미달**로 실패할 때 토스트가 **2개 중복 표출**되던 버그 수정. 본인확인 자체는 성공했으나 부가 조건(만 19세 이상)을 충족하지 못해 challenge 가 실패하면, provider 가 "성인 인증이 필요합니다" 같은 고유 사유를 토스트로 표출한다. 그 직후 코어가 원 428 응답을 onError 로 흘려보내, 원 요청(글쓰기 등)의 generic 가드 토스트("본인 확인이 필요합니다")가 한 번 더 떴다. 이제 `IdentityGuardInterceptor` 에 1회성 도메인 안내 신호(`markDomainNoticeShown()` / `consumeDomainNoticeShown()`)를 신설하고, provider 가 "본인확인 성공 + 부가목적 미달" 실패를 안내한 직후 이 신호를 남기면, 코어 `handleToast` 가 동일 사이클의 generic IDV 가드 토스트(error 타입 + `error_code='identity_verification_required'`) 1건을 skip 한다. 일반 본인인증 실패/취소(본인확인 자체 실패)는 신호가 없어 가드 토스트가 그대로 유지된다 — provider 무지식의 범용 신호이므로 부가 목적이 추가되어도 코어 수정 없이 동작한다. onError 정리 액션(`setState{isSaving:false}` 등)은 그대로 실행되어 버튼 잠금 해제 등 후속 처리는 보존된다. `handle()` 진입 시 이전 사이클의 미소비 신호를 정리해 stale skip 을 방지한다. `ErrorContext` 에 `error_code` 필드를 추가하고 onError 컨텍스트에 응답의 `error_code` 를 노출한다. (배경: 성인인증이 필요한 게시판 글쓰기에서 미성년자가 인증 시 "성인 인증이 필요한 서비스입니다"와 "본인 확인이 필요합니다"가 동시에 뜨던 결함.)
- 레이아웃 편집기 **공통(base) 레이아웃 편집 모드**에서 모듈이 슬롯에 주입한 UI(예: 헤더 통화·배송국가 셀렉터)가 **소비처(SlotContainer) 위치가 아니라 주입 앵커 원위치에 표시**되던 결함 수정. `slot` 노드는 SlotContext 활성 시 원위치에서 렌더되지 않고 SlotContainer 가 떙겨 렌더하는데, base 단독 편집 캔버스는 슬롯이 통째로 사라지는 것을 막으려 모든 `slot` 노드를 표시 마커(`__editorSlotName`)로 치환해 원위치에 렌더했다. 주입 앵커는 보통 헤더 밖 최상단 등 SlotContainer 와 다른 자리라, 통화 셀렉터가 헤더 위 별도 박스로 떠 운영 화면과 어긋났다. 이제 변환 로직(`buildBaseEditorComponents`)이 **같은 base 레이아웃 안에 소비처(`SlotContainer` props.slotId) 가 있는 슬롯은 치환하지 않고 `slot` 키를 보존**해 슬롯 메커니즘에 위임한다 → SlotContainer 가 실제 위치(헤더 안)에서 렌더한다. 소비처가 없는 슬롯(자식 라우트 레이아웃이 채우는 `content` 등)만 종전대로 원위치 마커로 치환해 점선 박스로 표시한다. 동일 슬롯을 쓰는 SlotContainer JSON 노드가 하나라도 있으면(데스크톱/모바일 페어 등) 통짜 TSX 컴포넌트 내부 SlotContainer 도 정상 수신하므로, 어떤 템플릿/모듈이 어떤 슬롯에 주입하든 코어 차원에서 동일하게 동작한다. route 편집 모드는 조기 반환이라 영향 0. (배경: 관리자/사용자 템플릿 공통 레이아웃 편집에서 통화·배송국가 선택기가 헤더 위 별도 박스로 분리 표시되던 결함.)
- iteration(반복 렌더링) 안의 노드 `id` 에 쓴 표현식(`id: "item_{{$idx}}"` 등)이 **보간되지 않고 리터럴 그대로 DOM 에 출력**되어, 반복 행마다 같은 HTML id 가 중복되던 결함 수정. 노드의 최상위 `id` 필드는 `props` 가 아니라 props 바인딩 경로를 타지 않아, `DynamicRenderer` 의 두 DOM 출력 지점(Fragment 컨테이너 div / 일반 컴포넌트 props)이 `effectiveComponentDef.id` 를 보간 없이 그대로 내보냈다. 이제 `id` 에 `{{` 가 포함될 때만 iteration 컨텍스트(`$idx`/`item_var` 포함)로 문자열 보간한 `resolvedComponentId` 를 두 DOM 출력 지점이 사용한다(정적 id 는 원본 그대로 — 무영향). slot 등록 키·React remount 키·DevTools 식별자 등 내부 식별에는 원본 `effectiveComponentDef.id` 를 계속 사용해 격리한다. 코드베이스 전역 68개 레이아웃이 id 표현식을 이미 쓰고 있었으나 보간 부재로 깨져 있었고, 본 수정으로 일괄 정상화된다. (배경: 관리자 대시보드의 활동 로그·모듈/플러그인/템플릿 카드 등 반복 목록에서 같은 HTML id 가 행마다 중복 마운트되던 결함.)
- 레이아웃 편집기 "요소 ID" 컨트롤(`CoreIdControl`)이 id 값에 데이터바인딩(`{{...}}`)이 있으면 **읽기전용으로 잠가** 편집할 수 없던 동작을, **데이터 칩 편집 허용**으로 변경. iteration 안에서 `id: "item_{{$idx}}"` 처럼 반복 인덱스/행 키를 붙여 항목별 고유 id 를 만들려는 정당한 용도를 막던 제약이었다. 이제 칩 포함 시 평문+칩 혼합 편집기(`BindingChipTextInput`)를 열고, 정적 id 면 후보가 있을 때 `[🔗 데이터]` 진입점을 노출한다. HTML id 안전 문자 제약은 평문 세그먼트에만 적용하고 `{{...}}` 칩 토큰은 보존한다. 데이터 칩 후보 풀(`buildBindingCandidates`)에 **iteration 변수**(`$idx` 등 반복 인덱스·행 데이터 필드)를 추가해, 반복 목록 안의 노드를 편집할 때 `{{$idx}}`/`{{row.id}}` 를 후보로 골라 고유 식별자를 만들 수 있다.
- 같은 슬롯 컴포넌트가 **여러 SlotContainer**(헤더 데스크톱/모바일 페어)에서 렌더될 때, 슬롯에 주입된 컴포넌트의 정적 root id 가 컨테이너마다 같은 값으로 중복 출력되어 HTML id 유일성을 위반하던 결함 수정. `SlotContainer` 가 주입 컴포넌트 root id 를 컨테이너 고유 id 로 스코프(`{id}__{containerId}`)해 고유화한다(컨테이너 id 또는 컴포넌트 id 가 없으면 무영향). 이로써 이커머스 헤더 통화·배송국가 셀렉터가 관리자/사용자 헤더의 데스크톱·모바일 SlotContainer 양쪽에 마운트되며 같은 id 로 중복되던 문제가 해소된다.
- **placeholder 핸들러 친화 동작(핸들러명을 데이터 칩으로 받는 동작)이 "+동작 추가"·핸들러 변경 시 "알 수 없는 동작"(고급)으로 강등**되던 결함 수정. 핸들러명 자체를 데이터(응답값 등)로 연결하는 동작 레시피(`build.handler` 가 `{{paramKey}}` placeholder)는 빈 값으로 추가하면 `buildAction` 이 그 토큰을 미입력으로 떨궈 `handler` 키 자체가 사라졌고, 핸들러 필드를 다른 데이터 칩으로 바꾸면 구조 식별용 필수 토큰(`params`)까지 함께 사라져 친화 카드 매칭(`matchAction`)이 깨졌다. 그 결과 추가 직후 또는 핸들러를 데이터로 연결한 직후 카드가 [고급]으로 떨어져 코드 편집으로만 수정 가능했다. 이제 `buildAction` 이 ① placeholder 핸들러가 미입력으로 사라지면 build 의 placeholder 토큰을 복원하고 ② placeholder 핸들러 레시피의 **필수(required) 입력 토큰**도 미입력 시 보존하며, `matchAction` 의 placeholder 구조 가드는 **핸들러가 build 의 placeholder 토큰과 글자 그대로 같은 빈 카드**도 인정한다 — 핸들러를 어떤 데이터 칩으로 바꿔도 친화 카드가 유지되고, 저장·새로고침 후에도 친화 카드로 복원된다. 임의의 동적 핸들러 동작(필수 토큰 부재)이 이 레시피로 잘못 흡수되는 것은 그대로 차단된다(greedy 방지 유지). 일반 레시피(리터럴 핸들러)는 무영향(미입력 키 그대로 정리). 데이터/오류/수신 동작 입력의 응답 데이터 칩 후보를 확장 editor-spec(`actionChipCandidates`)이 도메인 응답 필드까지 더할 수 있게 일반화해, apiCall 후속 동작 등에서 확장이 선언한 응답 필드를 데이터 칩으로 연결할 수 있다(코어는 도메인 무지·확장이 선언). (배경: 결제(PG) 진입 동작을 응답이 지정한 핸들러로 dispatch 하도록 만들면서, 핸들러명을 데이터로 연결하는 동작 일반이 편집기에서 친화 편집되지 않던 결함.)

### Removed

- MVP 위지윅 잔재 정리 — 캔버스 상단 페이지 제목 배너(더블클릭 인라인 편집·표현식 고급 배지 폐기, 페이지 설정 모달로 진입점 통합), 동작 카드 ▲▼ 순서 버튼(드래그 손잡이로 대체), 데이터 소스 [기본값] raw JSON 직접 입력 모드(블럭 편집으로 통일).
- 코어 빌트인 icon-picker 위젯·`IconPickerControl`(라이브러리 종속 → 템플릿 소유로 이양), 코어 색/아이콘 토큰 어휘(전부 템플릿 editor-spec 카탈로그 공급).

## [engine-v1.49.3] - 2026-05-22

### Removed

- (engine-v1.49.3) MVP 위지윅 편집기 제거 — `?mode=edit` 쿼리 기반 편집 모드 분기, `renderWithWysiwygEditor`·`checkEditMode`·`getTemplateIdFromUrl` 헬퍼, `G7Core.wysiwyg` 전역 API(`initWysiwygEditorAPI`) 삭제. 신규 레이아웃 편집기로 대체 예정 (template-engine.ts, G7CoreGlobals.ts)
  - `?mode=edit` URL 진입 시 일반 렌더로 폴백. `DynamicRenderer` 의 `componentPath`/`data-editor-path` 범용 편집 인프라는 보존

## [engine-v1.49.2] - 2026-05-07

### Fixed

- (engine-v1.49.2) `_localInit useLayoutEffect` 의 `currentPending` baseline 이 비어있을 때 globalState 의 직전 setState 결과(예: init_actions 가 박은 `tempKey`)를 흡수하지 못해 후속 setLocal mergedPending 의 `pendingState || baseLocal` 분기에서 stale pending 우선 사용 → globalState._local 통째 교체 시 손실 키 영구 누락되던 회귀 수정 (DynamicRenderer)
  - 증상: 게시판 글쓰기 화면(board/form) 직접 URL 진입 또는 강제 새로고침 시 init_actions setState 가 globalState._local 에 박은 `tempKey` 가 사라져 첨부파일 업로드용 `temp_key` 빈 값 평가. 목록 → 글쓰기 navigate 진입은 정상. 3회 중 1회 빈도로 간헐 발생
  - 원인: setState_3 (init_actions tempKey) → globalStateUpdater 경로 → `globalState._local = {form, tempKey}` 정상. 그러나 React 마운트 후 useLayoutEffect 클리어로 `__g7PendingLocalState = null` → _localInit useLayoutEffect 가 발화 시 `currentPending = null || {} = {}` (빈 baseline) → pendingNext = `{form, hasChanges:false}` (tempKey 미포함, stale). 이후 performStateUpdate → setLocal({render:false}) → mergedPending 의 `pendingState || baseLocal` 분기로 stale pending 우선 사용 → globalState._local 통째 교체 시 tempKey 손실
  - 수정: `currentPending` baseline 을 `__g7PendingLocalState || {}` → `{...G7Core.state.get()._local, ...(__g7PendingLocalState || {})}` 로 변경. fresh globalState._local 위에 기존 pending 머지로 baseline 이 진짜 fresh 보장. engine-v1.27.0 의 useLayoutEffect 사전 동기화 의도 보존 + 강화
  - 회귀 테스트: `troubleshooting-state-setstate.test.ts` `[사례 36]` (8개)

## [engine-v1.49.1] - 2026-05-06

### Fixed

- 인라인 `$t:defer:key|...` 가 다른 텍스트와 혼용될 때 (예: `{{id}} — $t:defer:key|x=y`) 키 문자 클래스가 콜론을 미포함해 `$t:defer` 만 매칭되고 나머지가 raw 로 노출되던 회귀 수정 — `TRANSLATION_PATTERN` 에 옵셔널 `(?:defer:)?` 추가 (TranslationEngine)

## [engine-v1.49.0] - 2026-05-05

### Changed

- `TemplateApp.reloadExtensionState()` 가 활성 로케일 목록(`_global.appConfig.supportedLocales`)도 `/api/locales/active` 응답으로 갱신하도록 확장 — 언어팩 설치/활성화/제거 시 `reloadExtensions` 핸들러 호출만으로 사용자 언어 셀렉터(UserProfile 등)가 새로고침 없이 즉시 반영. 기존 cache_version + routes + layout + translations 재로드 단계 뒤에 추가 (TemplateApp)
- `refresh` 핸들러에 `params.delayMs` 옵션 추가 — 선행 토스트/모달 닫힘 애니메이션이 인지된 후 reload 되도록 지연 가능. 기본값 0 으로 기존 호출처 동작 동일 (ActionDispatcher)

### Added

- 신규 공개 API `GET /api/locales/active` — 활성 코어 언어팩 + `config('app.supported_locales')` 합집합 반환 (LocaleController, LanguagePackService::getActiveLocales)

## [engine-v1.48.0] - 2026-04-30

### Changed

- `$locales` 전역 변수가 시스템 활성 언어팩(`_global.appConfig.supportedLocales`)을 우선 반영하도록 의미 변경 — 언어팩 설치/제거 시 사용자 정보 수정·헤더 언어 선택·다국어 입력 탭 등 모든 picker UI 가 즉시 반영. 미초기화 시에만 템플릿 정적 메타데이터(template.json `locales`)로 폴백. 백엔드 `Rule::in(config('app.supported_locales'))` 검증과 정합 (template-engine, G7CoreGlobals)

### Added

- `$templateLocales` 전역 변수 신설 — 현재 템플릿이 자체 번역을 제공하는 언어 목록(template.json `locales`). 템플릿 정적 메타데이터가 필요한 경우 사용 (template-engine)

## [engine-v1.47.1] - 2026-04-30

### Fixed

- `TemplateApp.showRouteError` 의 401 가드가 토큰 보유 여부 판정에서 `apiClient.getToken()` 만 사용해 토큰 만료 사용자에게 안내 토스트가 노출되지 않던 문제 수정 — `LayoutLoader` 가 401 시 토큰을 자동 제거하고 재시도하므로 가드 진입 시점에는 항상 토큰이 null. `LayoutLoader` 가 첫 401 시 토큰 보유 상태였음을 `LayoutLoaderError.details.hadToken=true` 로 마킹해 가드로 전달. 가드는 (현재 토큰 보유 OR `details.hadToken === true`) 일 때 `reason='session_expired'` 부여. 익명 방문자 진입은 마킹이 없어 reason 미부여 (정책 유지: 한 번도 로그인하지 않은 사용자에게 "세션 만료" 안내 차단) ( 후속, LayoutLoader · TemplateApp)
- `apiClient.setOnUnauthorized` 콜백이 데이터소스 401 시 로그인 페이지로 redirect 할 때 `reason` 인자를 전달하지 않아 안내 토스트 트리거가 누락되던 문제 수정 — 콜백 발동은 토큰이 서버에서 거부되었음을 의미하므로 항상 `reason='session_expired'` 부여. layout fetch 401 가드와 데이터소스 401 콜백 두 경로 모두 동일한 안내 흐름으로 통일 ( 후속, TemplateApp)

### Notes

- 본 패치 디버깅 과정에서 발견된 G7 표현식 컨텍스트 규약 명문화: URL query string 은 root 컨텍스트에 `query.xxx` / `query?.xxx` 로 **직접 노출**되며 `route.query` 경로는 존재하지 않음. `route.xxx` 는 path params 만 (예: `/users/:id` → `route.id`). docs/frontend/data-binding.md 에 회귀 차단 가이드 추가

### Notes

- 본 패치는 init_actions/액션의 `if` 표현식 작성 패턴을 명확히 하지는 않으나 관련 회귀 차단 회기에 함께 추가됨: `if` 값은 `ConditionEvaluator.evaluateStringCondition` 이 평가하며, `{{}}` 외부 텍스트는 보간되지 않고 그대로 문자열로 남아 `Boolean()` 판정 시 항상 truthy 가 된다. 비교/논리 연산이 포함된 식은 반드시 **전체를 `{{}}` 한 쌍으로 감싸야** 식으로 평가된다 (예: `"{{x === 'y'}}"`). 이는 docs/frontend/data-binding.md / layout-json-features.md 가이드에 명시되어 있으며, 본 릴리즈에서 문서 측 보강은 진행하지 않음 (audit 룰 후속 advisory)

## [engine-v1.47.0] - 2026-04-29

### Added

- 레이아웃 fetch 401 재시도 실패 시 코어가 로그인 페이지로 자동 리다이렉트 () — 토큰 만료/권한 부족으로 레이아웃을 받지 못한 사용자가 "페이지 로딩 실패" 에러 화면 대신 로그인 화면으로 이동하고 `?reason=session_expired` 쿼리로 안내 토스트가 트리거됨. 인증 타입은 `templateId` 또는 pathname 의 `/admin` prefix 로 결정 (TemplateApp.showRouteError)
- `AuthManager.getLoginRedirectUrl(type, returnUrl, reason?)` 세 번째 옵셔널 인자 — `reason='session_expired'` 등 사유를 쿼리 파라미터로 결합. 기존 호출처는 인자 미지정으로 하위호환 (AuthManager)
- `AuthManager.updateConfig(type, partial)` public setter — 템플릿 부트스트랩에서 `loginPath` 등 인증 설정을 사이트 단위로 커스터마이즈 가능. 보안: `loginPath` 는 동일 origin path-only(`/`로 시작, `//` 금지)만 허용 (open redirect 차단 — 외부 origin/protocol-relative URL 은 throw). 모듈/플러그인 호출은 다른 템플릿 침범 위험으로 가이드 문서에서 금지 (AuthManager)

## [engine-v1.46.1] - 2026-04-28

### Fixed

- (engine-v1.46.1) `IdentityGuardInterceptor.handle()` retry fetch 가 원 요청의 body/headers/credentials 를 보존하도록 수정 — 두 번째 인자 `originalRequest` 추가. 과거 retry 가 빈 body 로 호출되어 회원가입 등 모든 POST 흐름이 IDV verify 통과 후 422 (필수 필드 누락) 로 실패하던 회귀 차단. ActionDispatcher.handleApiCall 가 `options.body/headers/credentials` 를 그대로 전달 (IdentityGuardInterceptor, ActionDispatcher)

## [engine-v1.46.0] - 2026-04-27

### Added

- IDV 공용 타입 모듈 `resources/js/core/identity/types.ts` — `VerificationPayload`, `IdentityResponse428`, `VerificationResult` (4-상태: `verified | pending | cancelled | failed`), `ModalLauncher`, `ResolveIdentityChallengeParams`, `IdentityRedirectStash`, `IDENTITY_REDIRECT_STASH_KEY` 정리. 외부 IDV provider 플러그인이 동일 타입을 import 해 사용
- `resolveIdentityChallenge` 액션 핸들러 — 본인인증 모달 / 풀페이지 / 외부 SDK callback 이 launcher 의 deferred Promise 에 verify 결과를 통보하는 표준 진입점. params 의 `result` 가 `verified|pending|cancelled|failed` 4-상태이며 누락/오타는 안전한 기본값으로 강등 처리 (ActionDispatcher)
- `IdentityGuardInterceptor.createDeferred()` / `resolveDeferred()` — launcher 가 모달 결과를 await 하기 위한 deferred resolver API. 두 launcher 가 동시 활성화되면 이전 resolver 는 자동으로 `cancelled` 처리 (IdentityGuardInterceptor)
- `IdentityGuardInterceptor.redirectExternally()` 헬퍼 — `external_redirect` 흐름에서 sessionStorage 에 stash 후 `window.location.href` 로 이동. stash 키는 코어 상수 `IDENTITY_REDIRECT_STASH_KEY` 로 통일 (IdentityGuardInterceptor)
- `defaultLauncher` — launcher 미등록 외부 템플릿용 폴백. 토스트 발행("본인 확인이 필요합니다") + `/identity/challenge?return=...` navigate. G7Core 미초기화 시 `console.error` + `failed/G7_NOT_READY` 로 강등 (IdentityGuardInterceptor)

### Changed

- `ModalLauncher` 반환 타입을 `Promise<VerificationResult>` 로 확장 (기존 `Promise<boolean>` → 4-상태 객체). PortOne/Stripe Identity 같은 외부 SDK 가 검증 데이터를 함께 돌려주는 케이스 + Stripe webhook 모델 같은 비동기 검증 인터페이스 예약 (IdentityGuardInterceptor)
- `IdentityGuardInterceptor.handle()` 가 verify 성공 시 `return_request.url` 에 `verification_token` 을 query string 으로 자동 부착해 재실행. 회원가입 폼이 이미 사용 중인 `query.verification_token` 패턴과 호환 (IdentityGuardInterceptor)

## [engine-v1.45.0] - 2026-04-24

### Added

- startInterval / stopInterval 액션 핸들러 — `params.id` 기반 setInterval 등록/중단. 카운트다운 타이머 등 주기적 UI 업데이트에 사용. 같은 id 재등록 시 기존 타이머 자동 정리, `stopAllIntervals()` 로 일괄 중단 가능 (ActionDispatcher)

## [engine-v1.44.0] - 2026-04-24

### Added

- IdentityGuardInterceptor — HTTP 428 `identity_verification_required` 응답을 감지해 모달 launcher 호출 후 return_request 자동 재실행. launcher 는 S8 공통 모달 레이아웃이 제공. ActionDispatcher.handleApiCall 응답 후처리 한 곳에 정적 메서드로 직접 위임 — 별도 디스패처 인프라 없이 모든 apiCall 의 choke point 효과 (IdentityGuardInterceptor)

## [engine-v1.43.1] - 2026-04-25

### Fixed

- `responsive.{breakpoint}.iteration` 오버라이드 케이스에서 무한 재귀로 worker OOM 발생 — `renderIteration`이 자식 wrapper 렌더 시 `componentDefWithoutIteration` 에 `iteration: undefined` 만 적용하고 `responsive` 는 유지하여, 자식의 `effectiveComponentDef` 머지에서 `responsive.{bp}.iteration` 이 다시 적용되어 iteration 이 부활하는 무한 루프. `responsive: undefined` 도 함께 제거하여 머지 1회로 한정 (DynamicRenderer)

## [engine-v1.43.0] - 2026-04-22

### Fixed

- Form 자동바인딩 값이 `globalState._local`에 동기화되지 않아 CKEditor5 등 `setLocal({render:false})` 플러그인과 공존하는 폼에서 자동바인딩 값이 누락되던 문제 수정. `performStateUpdate`가 기존 React `localDynamicState` 쓰기와 함께 `G7Core.state.setLocal(..., {render:false})`로 globalState._local에 동기화 기록. 이중 저장소 구조는 성능상 의도적으로 유지하며, 자세한 배경은 DynamicRenderer.tsx `performStateUpdate` 상단 주석 참조 (DynamicRenderer)

### Added

- 자동바인딩 경로 레지스트리 `__g7AutoBindingPaths` — Input 마운트 시 `fullPath`를 reference count 기반으로 등록/해제. iteration 내 중복·React Strict Mode 이중 마운트 대응 (DynamicRenderer)
- `G7Core.state.setLocal(..., {render:false})` 호출이 자동바인딩 경로와 겹치면 엔진이 자동으로 render:true로 승격 — 미래 플러그인이 자동바인딩 대상 필드를 render:false로 쓰더라도 저장소 A↔B 정합성 구조적 보장 (G7CoreGlobals)
- `G7Core.state.setLocal` 옵션 `selfManaged: true` 신설 — 플러그인이 자체 DOM 관리를 의도적으로 선언하는 opt-out 마커. 명시 시 자동 승격 제외하여 render:false 유지(성능 보존). CKEditor5처럼 React 밖에서 DOM을 관리하는 플러그인 전용. 기본값 undefined(=false)는 safe-by-default (G7CoreGlobals)
- SPA 네비게이션 시 `__g7AutoBindingPaths`를 빈 `Map`으로 재초기화 — 이전 페이지 컴포넌트 언마운트와 라우트 전환 경쟁으로 인한 stale 경로 잔존 방지 (TemplateApp)
- `G7DevToolsCore.getDualStorageMismatch()` 진단 메서드 — 저장소 A(localDynamicState) / B(globalState._local) 불일치 leaf 경로 감지. Phase 1 이후 유지보수 중 쓰기 경로 누락 조기 발견을 위한 보조 안전망 (G7DevToolsCore)

## [engine-v1.42.0] - 2026-04-16

### Added

- `render: false` 선택적 리렌더 제어 — 상태 값은 저장하되 React 리렌더를 건너뛰는 옵션. CKEditor 등 자체 DOM을 관리하는 플러그인에서 타이핑 중 전체 폼 리렌더(37,000+ 바인딩 재평가) 방지. `flushPendingDebounceTimers` 실행 시 항상 render: true 강제로 저장 직전 데이터 정합성 보장 (TemplateApp, G7CoreGlobals, ActionDispatcher)
  - `G7Core.state.setLocal(updates, { render: false })` — 로컬 상태 사일런트 업데이트
  - `G7Core.state.set(updates, { render: false })` — 전역 상태 사일런트 업데이트
  - `setState` 핸들러 `render: false` — 레이아웃 JSON 액션 레벨 옵션: `{ "handler": "setState", "render": false }`

## [engine-v1.41.0] - 2026-04-16

### Added

- `G7Core.state.setLocal()` `debounce`/`debounceKey` 옵션 — 프로그래매틱 호출에서 G7 표준 디바운스 사용 가능. ActionDispatcher의 기존 타이머 인프라(자동 정리, flushPendingDebounceTimers 연동)를 활용 (G7CoreGlobals)
- `G7Core.dispatch()` `debounce`/`debounceKey` 옵션 — 액션 시스템 진입점에서도 표준 디바운스 지원 (G7CoreGlobals)
- `ActionDispatcher.debouncedCall()` 공개 메서드 — 프로그래매틱 debounce용 타이머 관리 (ActionDispatcher)

### Fixed

- `setLocal()` 내부 `baseLocal` 계산 시 stale `actionContext.state`의 빈 배열이 `globalLocal`의 정상 API 데이터를 `deepMerge`로 교체하는 오염 경로 차단 — `deepMerge` → `addMissingLeafKeys` 전략으로 변경하여 `globalLocal`(committed 상태)의 기존 값을 보존하면서 `dynamicLocal`(setState 전용 키)만 안전하게 추가. CKEditor 등 플러그인 onMount에서 `setLocal` 호출 시 init_actions 기본값(빈 배열)이 API 데이터를 덮어쓰는 문제 해소 (G7CoreGlobals)
- SPA 네비게이션 시 `_localInit` 미적용 상태에서 stale `dynamicState` 병합 방지 — `lastProcessedInitRef` ref 기반 감지로 `extendedDataContext` 병합에서 stale `dynamicState` 건너뛰기 (DynamicRenderer)

## [engine-v1.40.0] - 2026-04-15

### Added

- `navigate` 핸들러 `params.fallback` 옵션 — 대상 경로가 현재 템플릿의 `routes.json`에 매칭되지 않을 때 대체 핸들러로 분기. **기본값은 `openWindow`**(새 창 열기)로, 관리자 ↔ 사용자 템플릿 간 경로 교차 이동 시 404 페이지 대신 새 창으로 열림. `fallback: false` 로 비활성화 가능, `fallback: "핸들러명"` 또는 `fallback: { handler, params }` 로 커스텀 지정 가능. `replace: true` 분기(쿼리 갱신 전용)에는 미적용. 알림센터에서 알림 클릭 시 교차 템플릿 경로 접근 문제 해결 (ActionDispatcher)

## [engine-v1.39.0] - 2026-04-15

### Changed

- 확장 에셋 로딩 병렬화 — `ModuleAssetLoader.loadActiveExtensionAssets()` 가 JS 번들을 `for...await` 로 직렬 fetch 하던 것을 `Promise.all(map(loadJS))` 병렬 fetch 로 전환. 실행 순서는 `script.async = false` + priority 정렬 순서로 DOM append 되어 HTML 사양에 따라 그대로 보장됨. 사용자 화면 진입 시 5개 IIFE 확장 기준 staircase 로딩이 ~1.3초 → ~350ms 로 단축. 코드베이스 감사 결과 cross-extension 참조·priority 차등·등록 순서 의존성 모두 없음을 확인한 후 적용 (ModuleAssetLoader)

## [engine-v1.38.2] - 2026-04-15

### Fixed

- (engine-v1.38.2) `{{$event.target.checked ? '$t:admin.modules.activate_success' : '$t:admin.modules.deactivate_success'}}` 같은 **조건부 표현식 안의 따옴표 `$t:` 패턴이 raw key 를 토스트로 노출하던 버그** — `DataBindingEngine.preprocessTranslationTokens()` 가 따옴표 안의 `'$t:KEY'` 를 `$t('KEY')` 함수 호출로 변환하고, `$t()` 헬퍼가 `context.$templateId` 를 templateId 로 사용하는데, ActionDispatcher 의 `createHandler()` 가 빌드한 action data context 가 항상 `$templateId` 를 포함하지는 않아 빈 templateId 로 lookup 이 실패하던 문제. `$t()` 가 이제 `context.$templateId` 가 없으면 `window.__templateApp.getConfig()` 로부터 templateId/locale 을 회수한다 (DataBindingEngine). admin_module_list / admin_plugin_list / admin_role_list 등 onSuccess 토스트 메시지가 다시 정상 번역됨

## [engine-v1.38.1] - 2026-04-15

### Fixed

- (engine-v1.38.1) `reloadExtensions` 병렬 블록에서 동시에 실행되는 `toast($t:...)` 가 raw 다국어 키(예: `admin.modules.activate_success`)를 그대로 노출하던 경합 — `TranslationEngine.setCacheVersion()` 내부의 `clearCache()` 호출이 활성 `this.translations` 맵을 비워서, 새 `loadTranslations()` 가 fetch를 완료하기 전에 실행되는 `translate()` 호출이 빈 사전을 만나 폴백 규칙(3번째 단계)에 따라 원본 키를 반환하던 문제. `setCacheVersion()` 이 이제 TTL 캐시(`this.cache`)만 비우고 활성 사전(`this.translations`)은 그대로 유지 — `loadTranslations()` 완료 시점에 `translations.set(cacheKey, dictionary)` 로 원자 교체되므로 레이스 윈도우가 제거됨. `TemplateApp.reloadExtensionState()` 도 명시적 `clearCache()` 호출을 제거. 유사 사례 전수 적용(레이아웃 수정 불요) — 모든 `$t:` 해석 경로가 동일 보호를 받음 (TranslationEngine, TemplateApp)

## [engine-v1.38.0] - 2026-04-15

### Added

- `reloadExtensions` 통합 핸들러 — 확장(모듈/플러그인/템플릿)의 install/activate/deactivate/uninstall 직후 onSuccess 체인에서 호출하여 페이지 전체 새로고침 없이 확장 상태를 원자적으로 재동기화. 내부적으로 `TemplateApp.reloadExtensionState()` 를 호출하여 최신 `cache_version` 획득 → localStorage 반영 → Router routes 재fetch → LayoutLoader 캐시 클리어 → TranslationEngine 재로드까지 일괄 수행. 선택 파라미터 `{ moduleInfo, pluginInfo, action: "add"|"remove" }` 전달 시 `reloadModuleHandlers` / `reloadPluginHandlers` 로직도 통합 실행하여 JS/CSS 에셋을 동적으로 로드/제거 (ActionDispatcher)
- `TemplateApp.reloadExtensionState()` public 메서드 — config.json 에서 새 cache_version 획득 후 Router/LayoutLoader/TranslationEngine 을 순차 갱신. 각 단계는 try/catch 로 격리되어 한 단계 실패가 다른 단계를 막지 않음 (TemplateApp)
- `Router.loadRoutes(cacheVersion?: number)` 파라미터 — 전달 시 `?v=${version}` 쿼리로 부착되어 백엔드 `PublicTemplateController::getRoutes` 의 응답 캐시 버전 키를 일치시킴. 미전달 시 구 버전 동작 유지 (Router)

### Fixed

- 확장 활성화/비활성화 후 전체 새로고침 없이는 새 라우트가 반영되지 않던 버그 — `Router.loadRoutes()` 가 캐시 버전 쿼리 없이 `/api/templates/{id}/routes.json` 을 요청하여 백엔드의 `template.routes.{id}.v0` 캐시 키에 과거 응답이 고정되거나 TTL(1시간) 동안 오염된 상태가 재사용되던 문제. `reloadExtensions` 핸들러가 최신 `cache_version` 으로 fetch 하도록 수정하여 activate API 완료 시점에 즉시 routes 가 반영됨 (Router, TemplateApp, ActionDispatcher)

### Deprecated

- `reloadRoutes` 핸들러 — `reloadExtensions` 로 대체 예정. 현재는 `TemplateApp.reloadExtensionState()` 로 위임하여 하위 호환 유지 (ActionDispatcher)
- `reloadTranslations` 핸들러 — `reloadExtensions` 로 대체 예정. 현재는 `TemplateApp.reloadExtensionState()` 로 위임 (ActionDispatcher)

## [engine-v1.37.0] - 2026-04-14

### Added

- `navigate` 핸들러 `params.scroll` / `params.scrollBehavior` 옵션 — 페이지 이동 후 스크롤 위치를 선언적으로 제어. 지원 값: `"top"` (기본) / `"preserve"` / 숫자 / `{x, y}` / `"#selector"`. `requestAnimationFrame`으로 다음 tick에 적용하여 새 레이아웃 DOM 반영 후 정확한 위치로 이동. `replace: true` 분기(`updateQueryParams`)에도 동일하게 적용. `scrollBehavior` 기본값은 `"instant"` — 템플릿 CSS의 `scroll-behavior: smooth` 전역 설정을 무시하고 페이지 전환 시 즉시 이동하도록 강제. `"smooth"` 명시 시에만 부드러운 스크롤 (ActionDispatcher)
- `replaceUrl` 핸들러 `params.scroll` / `params.scrollBehavior` 옵션 — 기본값은 `"preserve"` (URL만 교체하는 용도이므로 스크롤 유지). 명시적으로 `"top"` 등 지정 가능 (ActionDispatcher)
- `scroll: "top"` 동작 시 `window` 뿐 아니라 `#app` 내부의 모든 스크롤 컨테이너(`overflow-y: auto|scroll` 또는 `overflow-x: auto|scroll`)를 함께 상단으로 리셋 — 관리자 템플릿처럼 `html/body`가 `overflow: hidden`이고 내부 div가 실제 스크롤 컨테이너인 구조에서도 `window.scrollTo`만으로는 효과가 없어 스크롤이 이동하지 않던 문제 해결 (ActionDispatcher)
- `scroll` 확장 객체 문법 — `{ container?, to?, block?, offset? }` 형태로 특정 스크롤 컨테이너 지정, sticky 헤더 오프셋, `scrollIntoView`의 `block` 위치(`start`/`center`/`end`/`nearest`) 선택을 지원. 관리자 템플릿의 `#right_content_area` 같은 내부 스크롤 컨테이너에 대해 Y 좌표 이동, 엘리먼트로 이동(중앙/상단/하단 정렬), 오프셋 보정이 가능 (ActionDispatcher)

### Changed

- **Breaking**: `navigate` 핸들러 기본 스크롤 동작 변경 — 기존에는 페이지 이동 후 이전 스크롤 위치가 그대로 유지되어 일반적인 하이퍼링크 이동 UX와 어긋났음. 이제 기본값 `"top"`으로 이동 시 최상단에서 새 페이지가 시작됨. 스크롤 유지가 필요한 케이스(검색 필터, 페이지네이션 등)는 `scroll: "preserve"` 명시 필요 (ActionDispatcher)

## [engine-v1.36.0] - 2026-04-13

### Added

- `navigate` 핸들러 `params.transition_overlay_target` 옵션 — `replace: true` 로 `updateQueryParams` 경로 진입 시 `transition_overlay.target` 을 호출별로 동적 override. 환경설정 알림 탭 안의 채널 탭 등 **탭 속 서브 탭** 클릭 시 서브 탭 콘텐츠 영역에만 spinner 가 표시되도록 한다. 미지정 시 `transition_overlay.target` (베이스 또는 자식 merge 결과) 사용 (ActionDispatcher, G7CoreGlobals, TemplateApp)
- `G7Core.updateQueryParams(newPath, options?)` — 두 번째 인자 `options.transitionOverlayTarget` 로 호출별 target override 지원 (G7CoreGlobals, TemplateApp)

## [engine-v1.35.0] - 2026-04-13

### Added

- `updateQueryParams` 경로에서 `transition_overlay` spinner/skeleton 자동 트리거 — `navigate replace:true` 로 탭 전환/검색/페이지네이션 시 handleRouteChange 대신 updateQueryParams 경로에 진입할 때도 `blocking` 또는 `wait_for` 에 명시된 progressive 데이터소스가 1개 이상 refetch 대상이면 오버레이 표시. fetch 완료/에러 시 자동 hide. handleRouteChange step 2.5 와 동일 정책 (TemplateApp)

## [engine-v1.34.0] - 2026-04-13

### Added

- `transition_overlay.wait_for` 옵션 — blocking 데이터소스가 없는 페이지에서도 명시된 progressive 데이터소스가 fetch 완료될 때까지 spinner/skeleton 오버레이가 표시되도록 하는 명시적 가드. background/websocket 데이터소스는 의도상 사용자 차단 불가하므로 자동 무시되며 백엔드 검증(UpdateLayoutContentRequest)에서 사전 차단됨 (TemplateApp, LayoutLoader 타입)

### Changed

- `LayoutService::mergeLayouts` 의 `transition_overlay` 병합을 shallow merge 로 변경 — 자식 레이아웃이 `wait_for` 만 명시해도 부모(베이스)의 `enabled/style/target/spinner` 설정이 보존되어 자식이 부분 override 가능. boolean/비배열 케이스는 기존 자식 우선/부모 폴백 유지 (LayoutService)

## [engine-v1.33.1] - 2026-04-10

### Fixed

- WebSocket 리스너 중복 누적 버그 수정 — `WebSocketManager.unsubscribe()`가 `subscriptions` Map에서만 엔트리를 제거할 뿐 Echo 채널의 `listen()` 리스너를 해제하지 않아, route 변경 시 재구독 시 Echo가 동일 채널 인스턴스를 재사용하며 listener가 누적됨. 결과: 단일 route에서 알림 폼 저장 등으로 route가 여러 번 전환되면 N번 중복 수신 (예: 수정 창에서 비밀번호 변경 알림 토스트 8번 실행). `channelInstance.stopListening('.${event}')` 명시 호출로 수정 (WebSocketManager.ts)

## [engine-v1.33.0] - 2026-04-10

### Added

- WebSocket 데이터소스에 `onReceive` 액션 배열 지원 — 메시지 수신 시 정의된 액션들을 순차 실행. `$args[0]` 또는 `$event`로 페이로드 접근 가능. refetchDataSource/toast 등 모든 핸들러 사용 가능. 사용 예시: 알림 수신 시 `notification_unread_count` 자동 refetch + 토스트 표시 (DataSourceManager.ts, TemplateApp.ts)

## [engine-v1.32.5] - 2026-04-09

### Fixed

- `updateQueryParams` 데이터소스 refetch 인덱스 매핑 어긋남 — WebSocket 소스가 `currentDataSources`에 포함된 레이아웃(예: `_admin_base.json`의 `notification_ws`)에서 `navigate replace:true`(탭 전환 등) 호출 시 `fetchDataSourcesWithResults`가 WebSocket을 내부 필터링하여 results 배열이 짧아지는데 호출자는 `autoFetchDataSources[i]`로 매핑해 데이터가 잘못된 키에 기록됨. 증상: 환경설정/알림설정 탭 클릭 시 `_local.form`이 다른 데이터소스 응답으로 초기화되어 탭 내용이 빈 화면 (TemplateApp)
- 원인 1: `updateQueryParams` 가 인덱스 기반 `for (let i = 0; i < results.length; i++) { autoFetchDataSources[i] }` 매핑 사용 → `handleRouteChange` blocking 경로(`results.forEach((r) => blockingData[r.id] = r.data)`)와 일관성 없음
- 수정 1: `updateQueryParams` 를 `result.id` 기반 Map 조회로 변경하여 handleRouteChange 패턴과 통일 (TemplateApp)
- 원인 2: `updateQueryParams` 가 WebSocket 소스를 사전 제외하지 않아 `fetchDataSourcesWithResults` 내부 silent filter와 계약 불일치
- 수정 2: `updateQueryParams` 에서 WebSocket 사전 제외 추가 — handleRouteChange progressive 경로(engine-v1.32.2)와 동일 정책 (TemplateApp)
- 원인 3: `fetchDataSourcesWithResults` 의 내부 WebSocket 필터가 silent — 호출자가 WebSocket을 넘겨도 경고 없이 조용히 제거되어 인덱스 매핑 어긋남 버그가 숨겨짐
- 수정 3: `fetchDataSourcesWithResults` 에서 WebSocket 소스 수신 시 경고 로그 추가 — 내부 필터는 safety net으로 유지하되 호출자 필터 누락을 조기 발견 가능 (DataSourceManager)

## [engine-v1.32.4] - 2026-04-09

### Fixed

- WebSocket 채널 빈 세그먼트 검증 강화 — 표현식이 undefined로 평가되어 빈 문자열로 치환되면 trailing dot/연속 dot이 발생해도 미평가 마커(`{{`)가 없어 방어 로직을 우회. `isInvalidChannel` 헬퍼 추가하여 trailing/leading/연속 빈 세그먼트(`.`, `:`)도 감지 후 구독 건너뜀. 진단을 위해 컨텍스트 키 목록을 경고 로그에 포함 (DataSourceManager)
- WebSocket 구독 직전 컨텍스트 키 디버그 로그 추가 — 표현식 평가 실패 진단용 (TemplateApp)

## [engine-v1.32.3] - 2026-04-09

### Fixed

- WebSocket 채널/이벤트 표현식 평가 누락 — `core.user.notifications.{{current_user.data.id}}` 같은 표현식이 평가 없이 그대로 구독되어 백엔드 채널 패턴 매칭 실패 → broadcasting/auth가 AccessDeniedHttpException 발생. `subscribeWebSockets`에 `bindingContext` 파라미터 추가, channel/event 모두 `resolveExpressionString`으로 평가 (DataSourceManager)
- WebSocket 구독 시점이 progressive fetch 이전이라 fetched 데이터 참조 표현식 평가 불가 — Step 6 WebSocket 구독을 progressive fetch 완료 후(Step 7)로 이동하여 모든 데이터소스가 평가 컨텍스트에 포함되도록 함 (TemplateApp)
- WebSocket 미평가 표현식 방어 로직 — 평가 후에도 `{{` 마커가 남아있으면 구독 건너뛰고 경고 로그 (DataSourceManager)

## [engine-v1.32.2] - 2026-04-09

### Fixed

- WebSocket 데이터소스가 progressive 목록에 포함되어 blur_until_loaded 영구 블러 — WebSocket은 이벤트 리스너이지 데이터 제공자가 아니므로 progressive 초기화에서 제외 (TemplateApp)

## [engine-v1.32.1] - 2026-04-09

### Fixed

- auth_mode: 'required' 데이터소스에서 토큰 없을 때 API 요청 스킵 — 비로그인 상태에서 인증 필수 API 호출 → 401 → onUnauthorized 로그인 리다이렉트 무한 루프 방지 (DataSourceManager)

## [engine-v1.32.0] - 2026-04-08

### Added

- extensionPointCallbacks — extension_point에서 콜백 액션 객체를 props와 분리하여 전달하는 기능 추가 (DynamicRenderer, LayoutExtensionService)
  - `props`: 데이터 전달용 — `resolveObject()`로 표현식 재귀 평가 (일반 props와 동일 수준)
  - `callbacks`: 액션 객체 전달용 — 평가 없이 그대로 전달 (ActionDispatcher 실행 시점 평가)

### Fixed

- extensionPointProps 표현식 미평가 버그 수정 — 호스트가 `"{{route.id}}"` 같은 표현식을 넘기면 평가 없이 raw 문자열로 전달되던 문제 해결 (DynamicRenderer)

## [engine-v1.31.0] - 2026-04-02

### Added

- resolvedProps 참조 안정화 — 바인딩 해석 결과의 값이 이전과 동일하면 이전 객체 참조를 반환하여 하위 컴포넌트의 React.memo가 실제로 작동하도록 개선 (DynamicRenderer)
- ComponentRegistry에서 컴포넌트 등록 시 React.memo 자동 래핑 — props 변경이 없는 컴포넌트의 불필요한 리렌더링 방지 (ComponentRegistry)

### Fixed

- DevTools 캐시 탭 Hit Rate 카드와 프로그레스 바에서 hitRate(0~1)를 백분율 변환하지 않아 0.9%로 표시되던 버그 수정 (CacheTab)

## [engine-v1.30.0] - 2026-04-02

### Added

- SortableItemWrapper에 `as` prop 추가 — wrapper 요소를 지정 가능 (기본: `div`, Table 내부: `tr`)
- DynamicRenderer에서 sortable 설정의 `wrapperElement` 옵션을 SortableItemWrapper에 전달

## [engine-v1.29.2]

### Fixed

- (engine-v1.29.2) `if` 조건에서 `{{true}}`, `{{false}}`, `{{null}}`, `{{undefined}}` 리터럴이 컨텍스트 경로로 해석되어 항상 undefined 반환되는 버그 수정 (ConditionEvaluator, RenderHelpers)
  - 원인: `isComplexExpression` 체크에서 연산자 없는 단순 문자열로 판정 → `resolve("true")` → `context["true"]` → `undefined`
  - 영향 범위: `evaluateStringCondition` (ConditionEvaluator) + `evaluateIfCondition` (RenderHelpers) 양쪽에 동일 버그 존재
  - 수정: ConditionEvaluator에 `resolveLiteral()`, RenderHelpers에 `LITERALS` Map 추가 — `resolve()` 호출 전에 JS 리터럴을 직접 반환
  - SEO 엔진(`ExpressionEvaluator.php`)은 이미 리터럴 체크가 `resolvePath()` 전에 있어 수정 불필요

## [engine-v1.29.1]

### Fixed

- (engine-v1.29.1) 에러 페이지(404 등)에서 로그인 상태가 표시되지 않는 버그 수정 (ErrorPageHandler)
  - 원인: `renderError()`가 data_sources fetch 후 `initGlobal`/`initLocal` 처리를 하지 않아 `_global.currentUser`가 undefined로 남음
  - 수정: `processInitOptions()` 메서드 추가 — fetch된 데이터의 `initGlobal`/`initLocal` 옵션을 처리하여 `_global`/`_local` 상태에 매핑
  - 지원 형태: 문자열(`"currentUser"`), 배열(`["user", "profile"]`), 객체(`{ key, path }`)

## [engine-v1.29.0]

### Added

- transition_overlay `spinner` 스타일 — 커스텀 로딩 컴포넌트 지정 가능 (TemplateApp)
  - 엔진은 빈 컨테이너 + position:relative CSS만 제공 — 비주얼 스타일은 컴포넌트가 전적으로 결정
  - 3단계 fallback chain: target → fallback_target → #app (fullpage)
  - `spinner.component`: 컴포넌트 레지스트리에서 로딩 컴포넌트 조회 (예: PageLoading)
  - 컴포넌트 미지정 시 CSS 커스텀 속성 기반 기본 스피너 폴백
  - renderTemplate 후 `reattachSpinnerOverlay()`로 새 DOM 타겟에 재마운트
- LayoutLoader 타입 정의에 `spinner` 스타일 및 spinner config 타입 추가 (LayoutLoader)
- UpdateLayoutContentRequest에 `spinner` validation 규칙 추가

### Fixed

- (engine-v1.29.0) spinner overlay 번역 미동작 수정 — renderSpinnerOverlay에서 G7Core.t() 사전 해석 후 컴포넌트에 전달 (TemplateApp)
- (engine-v1.29.0) spinner overlay 하드코딩 스타일 제거 — 배경색/z-index/포지셔닝을 엔진에서 제거하고 컴포넌트 책임으로 이전 (TemplateApp)

## [engine-v1.28.1]

### Fixed

- cellChildren 표현식 평가 결과 `$t:` 번역 후처리 누락 수정 (RenderHelpers)
  - 증상: `{{row.published ? '$t:sirsoft-page.admin.page.published_status.published' : '$t:...'}}` 표현식 결과가 번역되지 않고 `$t:key` 문자열 그대로 노출
  - 원인: `renderItemChildren.resolveValue`에서 표현식 평가 후 결과가 `$t:` 접두사 문자열인 경우 `translationEngine.resolveTranslations()` 호출이 없었음 (DynamicRenderer의 `resolveTranslationsDeep`와 달리)
  - 수정: 단일 바인딩 표현식 및 문자열 보간 결과에 `$t:` 패턴 감지 시 번역 처리 추가 (`raw:` 바인딩은 면제)
- `preprocessTranslationTokens` 정규식에서 하이픈(`-`) 포함 모듈키 미인식 수정 (DataBindingEngine)
  - 증상: `$t:sirsoft-page.admin.key` 패턴에서 `sirsoft` 이후 `-page`가 키의 일부로 인식되지 않음
  - 원인: 문자 클래스 `[a-zA-Z0-9_.]`에 하이픈 누락
  - 수정: Step 1(따옴표 내), Step 2(따옴표 외), `preprocessOptionalChaining` $t: 토큰 정규식 3곳에 `\-` 추가

## [engine-v1.28.0]

### Added

- `_changedKeys` 디바운스 병합 프로토콜 — 객체 값 이벤트의 stale closure 키 유실 방지 (ActionDispatcher)
  - 디바운스 대기 중 동일 debounceKey로 들어오는 객체 값의 변경 키만 누적 병합
  - `debounceAccumulatedValues` Map으로 누적, 타이머 fire 시 자동 정리
  - `_changedKeys` 미포함 이벤트는 기존 동작 유지 (하위 호환)
  - `extractEventData`에서 커스텀 이벤트의 `_changedKeys` 메타데이터 보존

### Fixed

- 커스텀 컴포넌트 이벤트(plain object) → synthetic event 변환 시 `_changedKeys` 메타데이터 누락 수정 (ActionDispatcher)
  - `isCustomComponentEvent` 분기에서 synthetic event 생성 시 `_changedKeys`를 복사하지 않아, MultilingualInput의 `_changedKeys` 프로토콜이 실제 환경에서 동작하지 않았음
  - DOM 이벤트(`preventDefault` 포함) 경로에서는 정상이었으나, React 컴포넌트의 plain object 이벤트 경로에서 유실

## [engine-v1.27.0]

### Fixed

- `_localInit` 처리 전 자식 컴포넌트 usgeEffect의 setState가 API 데이터를 stale 기본값으로 덮어쓰는 레이스 컨디션 수정 (DynamicRenderer)
  - 증상: 직접 URL 접근 시 상품 수정 저장 → 422 검증 오류 (category_ids, options 필수 위반). SPA 네비게이션에서는 정상
  - 원인: (1) `_localInit`(useEffect)이 실행되기 전 자식 useEffect(FileUploader `onFilesChange`)가 먼저 발동 → ActionDispatcher가 stale `context.state`(init_actions 빈 배열) 기반 `__g7PendingLocalState` 생성 (2) `handleLocalSetState`에서 `__g7SetLocalOverrideKeys`(init_actions가 설정한 stale 값)가 `__g7PendingLocalState`보다 우선 → `effectivePrev`에 stale 빈 배열 적용
  - 수정: `_localInit` 데이터가 준비되면 useLayoutEffect(모든 useEffect보다 먼저 실행)에서 `__g7PendingLocalState`와 `__7SetLocalOverrideKeys`를 API 데이터로 사전 동기화 — 후속 자식 useEffect의 ActionDispatcher가 정확한 base state 참조

### Added

- `{{raw:expression}}` 바인딩 문법 — 번역 면제 마커 시스템 (DataBindingEngine, DynamicRenderer, RenderHelpers)
  - `raw:` 접두사가 붙은 바인딩 결과는 `resolveTranslationsDeep`에서 번역을 건너뜀
  - 사용자 입력 데이터(게시판 제목, 댓글 등)에 `$t:` 패턴이 포함되어도 원본 보존
  - Unicode Noncharacter (`\uFDD0`, `\uFDD1`) 기반 내부 마커 — 사용자 입력과 충돌 불가
  - 파이프, 복잡한 표현식, 객체/배열 결과, 혼합 보간 모두 지원
- `rawMarkers.ts` 공유 유틸리티 모듈 — `wrapRaw`, `unwrapRaw`, `wrapRawDeep`, `isRawWrapped`, `containsRawMarker`

## [engine-v1.26.1]

### Added

- 프리뷰 모드 지원: `PREVIEW_SUPPRESSED_HANDLERS` 상수 기반 핸들러 억제 — navigate, navigateBack, navigateForward, replaceUrl, refresh, logout (ActionDispatcher)

### Fixed

- JSON 구조 문자열 내부의 `$t:` 번역 토큰이 `resolveTranslationsDeep`에 의해 번역되어 원본 데이터가 손상되는 버그 수정 (DynamicRenderer)
  - 증상: CodeEditor에서 레이아웃 JSON 편집 후 프리뷰 시 `$t:` 토큰이 사라져 다국어가 깨짐
  - 원인: `resolveTranslationsDeep`가 모든 string prop에 적용되어, JSON 문자열 내부의 `$t:` 토큰까지 번역
  - 수정: `{`/`[`로 시작하고 `}`/`]`로 끝나는 JSON 구조 문자열은 번역 건너뛰기
- 프리뷰 모드 레이아웃 기능 억제: `PREVIEW_SUPPRESSED_LAYOUT_FEATURES` 상수 — redirect 등 페이지 이탈 유발 레이아웃 기능 정의 (ActionDispatcher)
- `ActionDispatcher.setPreviewMode()` / `isPreviewMode()` API 추가 — 프리뷰 모드 활성화/비활성화 및 조회
- `ActionDispatcher.getPreviewSuppressedHandlers()` / `getPreviewSuppressedLayoutFeatures()` static 메서드 — 억제 대상 목록 외부 조회용
- `_global.__isPreview` 전역 상태 플래그 추가 — 프리뷰 모드 시 레이아웃 JSON에서 조건부 렌더링에 사용 가능 (TemplateApp)
- 프리뷰 안내 배너: 프리뷰 모드 시 최상단에 고정 배너 표시 — 페이지 이동 비활성화 안내 (SystemBannerManager)
- `SystemBannerManager` 신규 모듈: 범용 시스템 배너 관리자 — show/hide/hideAll API, 다국어 메시지, order 기반 정렬, #app paddingTop 자동 조정
- 프리뷰 모드에서 `blur_until_loaded` 비활성화 — 시각적 확인이 목적이므로 데이터소스 로딩 상태와 무관하게 블러 미적용 (DynamicRenderer)

## [engine-v1.26.0]

### Added

- 시스템 레이아웃 분기 지원: `__preview__` 예약 레이아웃 이름을 감지하여 별도 API 엔드포인트(`/api/layouts/preview/{token}.json`)로 라우팅 (LayoutLoader, TemplateApp)
  - LayoutLoader: `fetchLayout()`에서 `__preview__/` 접두사 감지 시 프리뷰 전용 API URL 구성
  - TemplateApp: `__preview__` 레이아웃 감지 시 route params에서 token을 추출하여 layoutPath에 포함

## [engine-v1.25.1]

### Fixed

- blur_until_loaded 래퍼가 CSS Grid 레이아웃을 깨뜨리는 버그 수정 (DynamicRenderer)
  - blur_until_loaded가 그리드 아이템을 래퍼 div로 감싸면서 col-span-*, row-span-* 등 그리드 클래스가 그리드 컨테이너의 직접 자식이 아니게 되어 적용되지 않음
  - 그리드 아이템 관련 클래스(col-span-*, row-span-*, self-*, order-* 등)를 blur 래퍼로 자동 전달
  - 반응형 접두사(sm:, md:, lg:, xl:, 2xl:) 포함 패턴 지원

## [engine-v1.25.0]

### Added

- $t: 파라미터 값 내 중첩 번역 토큰 지원 (TranslationEngine)
  - `$t:key1|status=$t:key2` 형태에서 파라미터 값 위치의 `$t:key2`를 메인 해석 전에 사전 번역
  - 다중 중첩 대응: 해석 결과에 다시 `=$t:`가 포함되면 변화 없을 때까지 반복 (깊이 제한 5)
  - `=$t:` 패턴이 없으면 사전 해석 단계 자체를 skip (기존 동작 무영향)

## [engine-v1.24.8]

### Fixed

- extends 기반 레이아웃에서 SPA 네비게이션 시 base 컴포넌트(사이드바, 헤더, 로고 등) 불필요 remount로 깜빡이는 버그 수정 (template-engine, DynamicRenderer, LayoutService)
  - engine-v1.24.5의 layout_name key 추가가 모든 최상위 컴포넌트에 적용되어 base 컴포넌트까지 강제 remount
  - LayoutService.replaceSlots()에서 base 컴포넌트에 `_fromBase: true` 자동 마킹
  - `_fromBase` 컴포넌트는 stable key(componentDef.id) 사용 → 페이지 전환 시 보존(update)
  - 슬롯 래퍼(slot 매칭 컴포넌트)는 `_fromBase` 미마킹 → remount 보장 (localDynamicState 초기화)
  - 슬롯 children(페이지 고유 컴포넌트)은 `_fromBase` 미마킹 → 기존 layout_name key → remount 보장
  - non-extends 레이아웃은 replaceSlots 미호출 → `_fromBase` 없음 → 기존 동작 100% 유지
- `_fromBase` 보존 컴포넌트의 localDynamicState가 SPA 네비게이션 시 초기화되지 않아 이전 페이지 상태(visibleFilters 등)가 하위 트리에 전파되는 회귀 수정 (DynamicRenderer)
  - 원인: stable key → React가 컴포넌트 보존 → localDynamicState 잔존 → componentContext.state를 통해 모든 children에 cascading 전파
  - 증상: 주문목록 → 주문상세 이동 시 DataGrid에 컬럼/데이터 미표시 (이전 페이지의 visibleFilters 오염)
  - 수정: layoutKey(= layout_name) 변경 감지 시 `_fromBase` 컴포넌트의 localDynamicState를 `{ loadingActions: {} }`로 초기화
  - sidebar 메뉴 open/close 등 React 컴포넌트 내부 useState는 localDynamicState와 독립 → 보존됨

## [engine-v1.24.7]

### Fixed

- 모달 내부 setLocal() 호출 시 모달 localDynamicState가 globalState._local에 오염되어 페이지 DataGrid 깨지는 버그 수정 (G7CoreGlobals)
  - engine-v1.22.1에서 도입된 actionContext.state 병합이 모달 컨텍스트에서도 적용되어 모달 전용 상태(cancelItems, refundLoading 등)가 페이지 _local에 유입
  - __g7LayoutContextStack 기반 모달 감지: 모달 내부에서는 actionContext.state 병합 제외, 페이지에서는 기존 동작 유지
- init_actions에서 conditions 핸들러 사용 시 conditions 배열이 전달되지 않아 조건 분기가 무시되던 버그 수정 (TemplateApp, LayoutLoader)
  - executeInitActions에서 actionDef 구성 시 conditions 프로퍼티 누락 → handleConditions에서 undefined로 평가 → 경고만 출력하고 리턴
  - InitActionDefinition 타입에 conditions 프로퍼티 추가, actionDef에 conditions 전달 추가

## [engine-v1.24.6]

### Fixed

- 주문 취소 모달 닫기 후 주문상세 DataGrid 깨지는 버그 수정 — _local 상태 교차 오염 방지 (TemplateApp, ActionDispatcher)
  - handleRouteChange에서 `__g7LastSetLocalSnapshot`, `__g7SetLocalOverrideKeys`, `__g7SequenceLocalSync` 3개 전역 변수 미정리 → 이전 페이지 상태 잔존하여 다음 페이지 _local에 축적
  - handleSetState isRealComponentContext 경로에서 deep 모드 시 전체 _local 스냅샷을 context.setState에 전달 → localDynamicState에 전체 상태 축적 → dataContext._local override → SPA 이동 후 stale 필드 잔존
  - 수정: context.setState에는 변경 필드만 전달, __g7PendingLocalState에만 전체 병합 상태 유지

## [engine-v1.24.5]

### Fixed

- SPA 네비게이션 시 DynamicRenderer 내부 useState가 이전 페이지 _local 잔존하여 DataGrid 데이터 깨지는 버그 수정 (template-engine)
  - 동일 base layout 공유 페이지 간 루트 컴포넌트 ID 동일 → engine-v1.24.4 트리 구조 통일 후 React가 컴포넌트 보존(remount 안 함)
  - DynamicRenderer key에 layout_name 포함하여 레이아웃 변경 시 React 강제 remount
  - renderTemplate(), updateTemplateData() 양쪽 모두 적용
  - layout_name 부재 시 기존 동작(componentDef.id만 사용) 유지 — 하위 호환

## [engine-v1.24.4]

### Fixed

- renderTemplate()/updateTemplateData() React 트리 구조 통일 — 이중 렌더링(깜빡임) 해소 (template-engine, DynamicRenderer)
  - `renderTemplate()`은 `ResponsiveProvider → SlotProvider → [children]` 구조로, `updateTemplateData()`는 `ResponsiveProvider → [children]` 구조로 달랐음
  - 데이터소스 완료 시 `updateTemplateData()` 호출 → React가 트리 구조 변경 감지 → 전체 서브트리 언마운트/리마운트
  - `updateTemplateData()`에 외부 SlotProvider 추가하여 양쪽 트리 구조 통일
  - `DynamicRenderer`의 `isRootRenderer` SlotProvider 래핑 제거 (외부에서 제공하므로 이중 래핑 방지)
- SlotProvider `window.__slotContextValue` 전역 변수 설정을 `useEffect` → `useLayoutEffect`로 변경 (SlotContext)
  - 이중 렌더링 해소 후 슬롯 등록 타이밍 이슈 발생: 자식 `useEffect`(슬롯 등록)가 부모 `useEffect`(전역 변수 설정)보다 먼저 실행
  - `useLayoutEffect`는 모든 `useEffect`보다 먼저 실행되므로 전역 변수가 슬롯 등록 시점에 항상 사용 가능

## [engine-v1.24.3]

### Fixed

- 다국어 파이프 파라미터에서 산술 연산자(+, -, *, /, %) 포함 표현식이 단순 경로로 오인되어 빈 문자열 반환되던 버그 수정 (TranslationEngine)
  - `isComplexExpression` 정규식에 산술/비교 연산자 및 공백 패턴 추가
  - 영향 예시: `$t:key|count={{row.options_count - 1}}` → 기존에 count 빈 문자열, 수정 후 정상 평가

## [engine-v1.24.2]

### Added

- `transition_overlay.fallback_target` — 3단계 스켈레톤 타겟팅 지원 (TemplateApp)
  - target DOM 존재 → 해당 영역만 스켈레톤 (페이지 내부 전환, 예: 마이페이지 탭)
  - target 미존재 + fallback_target 존재 → 해당 영역만 스켈레톤 (페이지 전환)
  - 둘 다 미존재 → 전체 페이지 스켈레톤 (초기 로드, `position:fixed; inset:0`)
  - CSS `::after` 가림막도 scope에 따라 적절한 selector 적용
  - fullpage scope 시 전체 컴포넌트 트리를 스켈레톤으로 렌더
  - `LayoutLoader.ts` 타입 정의 + `UpdateLayoutContentRequest` 검증 규칙 추가

## [engine-v1.24.1]

### Fixed

- 초기 페이지 로드 시 스켈레톤 미표시 — target DOM(`#main_content_area` 등)이 `renderTemplate()` 전에 존재하지 않아 opaque fallback 후 시각적 효과 없음 (TemplateApp)
  - target DOM 부재 시 `#app`을 fallback 타겟으로 사용하여 스켈레톤 렌더
  - CSS `::after` 주입도 `#app` selector로 적용
  - 페이지 전환 시에는 기존대로 지정된 target 사용

## [engine-v1.24.0]

### Added

- `transition_overlay` skeleton 스타일 — 레이아웃 JSON 컴포넌트 트리 기반 동적 스켈레톤 UI 렌더링 (TemplateApp)
  - `style: "skeleton"` + `skeleton.component`: 레이아웃에서 단일 스켈레톤 렌더러 컴포넌트 지정
  - 엔진이 `components` 트리 + `options(animation, iteration_count)`를 props로 전달
  - 컴포넌트가 트리를 재귀 순회하여 스켈레톤 플레이스홀더 자동 생성
  - 데이터 로드 완료 후 `renderTemplate()` 호출 시 React reconciliation으로 자동 교체
  - 컴포넌트 미등록/target 미존재 시 opaque 스타일 자동 폴백
  - `skeleton.animation`: pulse / wave / none 선택
  - `skeleton.iteration_count`: iteration 블록 기본 반복 횟수
  - 백엔드 `UpdateLayoutContentRequest` 검증 규칙 동기화

## [engine-v1.23.0]

### Added

- `transition_overlay` 레이아웃 옵션 — 페이지 전환 시 오버레이로 stale flash 방지 (TemplateApp)
  - `true` (축약): opaque 스타일 (document.body에 fixed div 폴백)
  - `{ enabled, style, target }`: opaque / blur / fade 선택 + 타겟 컨테이너 지정 가능
  - `target` 지정 시: CSS `<style>` 태그를 `<head>`에 주입 → `::after` 의사 요소로 해당 영역만 덮음 (React 렌더 트리 외부, 형제 요소 미영향)
  - `target` 미지정 시: `document.body`에 `position:fixed` div 삽입 (폴백)
  - React 렌더 사이클과 독립적 — 동기 DOM/CSS 조작으로 즉시 적용
  - 모든 경로(progressive/non-progressive/취소/에러)에서 오버레이 정리 보장

## [engine-v1.22.1]

### Fixed

- setLocal() 후 openModal 시 dynamicState 값 누락 — actionContext.state를 globalLocal과 deepMerge하여 __g7PendingLocalState에 전체 _local 반영 (G7CoreGlobals)
  - setState(target: "_local")로 설정된 값은 localDynamicState에만 존재하고 globalLocal에 없음
  - setLocal → openModal 시퀀스에서 $parent._local 스냅샷에 dynamicState 값이 포함되지 않는 문제 수정

## [engine-v1.22.0]

### Added

- DevTools 모달 정의 교차 검증 — modalStack에 열린 모달 ID가 레이아웃 modals 섹션에 미정의 시 `missing-definition` 이슈 기록 (G7DevToolsCore)

## [engine-v1.21.2]

### Fixed

- getLocal() await 후 stale 반환 근본 수정 — `__g7LastSetLocalSnapshot` fallback 도입 (G7CoreGlobals)
  - `__g7PendingLocalState`가 useLayoutEffect에서 클리어된 후에도 최신 setLocal 값 반환
  - `dataContext._local` 갱신 시점에 queueMicrotask로 자동 클리어 (DynamicRenderer)
  - `handleLocalSetState`에서는 참조하지 않으므로 기존 stale 오염 방지 로직과 충돌 없음

## [engine-v1.21.1]

### Added

- `condition` 속성을 `if`의 별칭으로 네이티브 지원 — 컴포넌트 정의, renderItemChildren, renderWithIteration 모든 경로에서 동작 (RenderHelpers, DynamicRenderer)
- evaluateIfCondition에서 boolean 타입 직접 처리 — 엔진 prop 사전 해석으로 조건이 boolean이 된 경우 대응 (RenderHelpers)
- ComponentDefinition 인터페이스에 `condition?: string | boolean` 속성 추가 (DynamicRenderer)

## [engine-v1.21.0]

### Added

- suppress 에러 핸들러 — 에러 전파를 의도적으로 방지하는 no-op 핸들러 (ActionDispatcher)
- multipart/form-data contentType 자동 감지 및 FormData 변환 (DataSourceManager)
- errorCondition 기능 — API 200 응답이어도 조건부 에러 처리 (DataSourceManager)
- replaceUrl 핸들러 — refetch 없이 URL만 변경

### Fixed

- SPA 네비게이션 시 _global._local에 이전 페이지 _local 상태 잔존 — 스냅샷 순서 수정 (TemplateApp)
- Form 자동 바인딩 setState 경합 — pendingLocal || context.state 우선 사용 (ActionDispatcher)
- Form 자동 바인딩 bindingType 메타데이터 기반 boolean 바인딩 수정 (DynamicRenderer)
- onChange raw value fallback 과도 적용 회귀 제거 (ActionDispatcher)
- DataSourceManager isMultipart 변수 TDZ(Temporal Dead Zone) — 선언 순서 수정
- errorHandling 레이아웃 병합 누락 및 showErrorPage 안정성 개선
- blocking 데이터소스 + errorHandling 데드락 — fallback 동기 적용, 에러핸들러 비동기 실행
- DataSourceManager fallback/errorHandling 우선순위 — errorHandling 먼저, fallback 후적용
- resolveObject 복잡 표현식 미지원 수정 (DataBindingEngine)
- dispatch 경로 context.data._local stale 버그 수정 (G7CoreGlobals)
- refetchDataSource stale localState 버그 수정 (ActionDispatcher)
- DynamicRenderer _localInit shallow merge — deep merge 적용
- 복수 root DynamicRenderer 전역 플래그 경쟁 조건 수정 (__g7ForcedLocalFields 등)
- sequence 내 커스텀 핸들러 상태 동기화 수정 (ActionDispatcher, G7CoreGlobals)
- setState params 키에 {{}} 표현식 사용 시 경고 출력

## [engine-v1.20.0]

### Added

- debounceFlush 기능 - 대기 중인 디바운스 핸들러 즉시 실행

### Fixed

- 디바운스 액션 레이스 컨디션 — 연속 호출 시 이전 결과 누락 방지 (flush 메커니즘)

## [engine-v1.19.1]

### Fixed

- DataGrid footerCells/footerCardChildren 내부 iteration 패턴 미작동 — 3가지 근본 원인 수정 (DataBindingEngine, DynamicRenderer, RenderHelpers)
  - `resolveObject`가 iteration이 있는 ComponentDefinition을 사전 해석하여 iteration 변수(`currency` 등)가 미존재 상태에서 에러 발생 → iteration 객체 감지 시 선평가 건너뛰기
  - `componentContext`에 데이터소스(`order`, `active_carriers` 등)가 포함되지 않아 `renderItemChildren` 컨텍스트에서 데이터소스 표현식이 빈 값으로 평가 → `parentDataContext` 필드 추가
  - `getEffectiveContext`가 `componentContext.state`(= `_local`)만 병합하고 데이터소스 키 미병합 → `parentDataContext` 키를 최상위 컨텍스트에 병합 (기존 키 우선)

## [engine-v1.19.0]

### Added

- actionRef - named_actions 참조 시스템
- named_actions - 명명된 액션 정의 및 재사용
- sequence 내 setState 후 refetchDataSource 호출 시 마이크로태스크 기반 배칭

## [engine-v1.18.0]

### Added

- DataSource onSuccess 콜백에서 response 객체로 API 응답 데이터 접근
- ErrorHandling 에러 핸들링 시스템

### Fixed

- (engine-v1.18.1) __g7SetLocalOverrideKeys 처리를 별도 useLayoutEffect([dataContext._local])로 이동
- (engine-v1.18.2) __g7ForcedLocalFields 조건부 클리어 (불필요한 클리어 방지)
- (engine-v1.18.3) 전역 플래그 클리어를 queueMicrotask로 지연 처리

## [engine-v1.17.0]

### Fixed

#### 상태 동기화 (setLocal/dispatch)

- 커스텀 핸들러에서 setLocal 후 dispatch 호출 시 최신 로컬 상태 참조
- setLocal 후 즉시 dispatch 호출 시 최신 로컬 상태 참조 지원 (G7CoreGlobals)
- (engine-v1.17.1) 커스텀 핸들러에서 G7Core.state.getLocal() 호출 시 최신 상태 참조 지원
- (engine-v1.17.2) _isDispatchFallbackContext가 true면 전역 폴백(setGlobalState) 처리
- (engine-v1.17.2) sequence 내 연속 setState 시 이전 setState 결과 참조 지원
- (engine-v1.17.3) componentContext + context.data 저장하여 $parent 바인딩 지원
- (engine-v1.17.4) 비동기 콜백에서 setLocal 호출 시 dynamicState stale 값 방지
- (engine-v1.17.4) __g7ForcedLocalFields 처리로 최신 필드 값 우선 적용
- (engine-v1.17.5) dataKey 자동 바인딩 컴포넌트에서 setState 핸들러 호출 시 stale 값 방지
- (engine-v1.17.6) globalLocal + pendingState 2단계 병합
- (engine-v1.17.7) globalLocal 사용 (actionContext.state 사용 안 함)
- (engine-v1.17.7) actionContext 유무와 관계없이 항상 globalLocal 업데이트
- (engine-v1.17.8) isRootRenderer=false일 때 클리어 안 되는 버그 수정
- (engine-v1.17.8) setLocal이 업데이트한 키를 기록하여 ROOT의 localDynamicState에서 제거
- (engine-v1.17.9) resolvedPayload(변경된 필드만) 사용 — finalPayload(전체 상태 스냅샷) 사용 방지
- (engine-v1.17.10) pendingLocal 우선 사용 (Form 자동 바인딩 경합 방지)
- (engine-v1.17.10) __g7PendingLocalState 클리어
- (engine-v1.17.11) 모든 루트급 컴포넌트에서 __g7ForcedLocalFields, __g7PendingLocalState 클리어
- (engine-v1.17.12) 전역 _local 상태도 업데이트 (setLocal과 동일)

#### setState 옵션 및 동작

- setState 얕은 병합이 중첩 객체 덮어쓰기 — merge: "deep" / "replace" 옵션 추가 (ActionDispatcher)
- (engine-v1.17.1) setState 배열 조작 미지원 — arrayMethod 파라미터 추가 (push, filter, splice, map)
- (engine-v1.17.2) setState 동일 값 불필요 리렌더 방지 — shallow equality 검사 (G7CoreGlobals)
- (engine-v1.17.3) setState 동적 키 경로 표현식 미평가 — params key 표현식 평가 추가 (ActionDispatcher)
- (engine-v1.17.3) setState onSuccess 컨텍스트에서 {{response.xxx}} 표현식 미평가 수정
- (engine-v1.17.5) setState `_local` + `_global` 동시 수정 시 배치 업데이트 (sequence 내)
- (engine-v1.17.6) setState 순환 업데이트 감지 — 깊이 10 초과 시 에러 (G7CoreGlobals)
- (engine-v1.17.7) setState _isolated 스코프 지원 (target: "isolated")
- (engine-v1.17.9) setState undefined 값 처리 — no-op (removeKey 별도 액션으로 명시적 삭제)
- (engine-v1.17.9) setState 깊은 중첩 경로(4+ 레벨) 중간 객체/배열 자동 생성 (ActionDispatcher)
- (engine-v1.17.11) setState _local 전역 핸들러에서 target 컴포넌트 ID 스코프 지원
- setState dot notation — 멀티 키 병합 시 이전 키 변경 유실 방지 (ActionDispatcher)

#### initGlobal / initLocal

- initGlobal SPA 네비게이션 시 이미 초기화된 키 덮어쓰기 방지 (TemplateApp)
- (engine-v1.17.1) initGlobal 데이터소스 로드 전 실행 — DS 참조 표현식 지연 평가
- (engine-v1.17.2) initGlobal 배열 deep merge 파괴 방지 — replace 전략 적용
- (engine-v1.17.2) initGlobal 조건 표현식 (route.id ? 'edit' : 'create') 평가 지원
- (engine-v1.17.3) initGlobal dot 경로("settings.display.mode") 중첩 객체 확장
- (engine-v1.17.3) initLocal partial/extends 레이아웃에서 무시되는 문제 수정 (DynamicRenderer)
- (engine-v1.17.4) initGlobal 레이아웃 변경 시 이전 키 클린업 (TemplateApp)
- (engine-v1.17.4) initLocal Form 자동 바인딩 우선순위 충돌 해결 — initLocal 후 적용

#### init_actions 타이밍

- init_actions 컴포넌트 마운트 전 실행 — 첫 렌더 사이클 후 지연 (TemplateApp)
- (engine-v1.17.1) init_actions 조건 토글 시 재실행 — 컴포넌트 ID 기반 run-once 가드 (DynamicRenderer)
- (engine-v1.17.1) init_actions replaceUrl가 history.pushState 사용 — replaceState로 수정
- init_actions sequence 내 apiCall 비동기 대기 미지원 수정 (ActionDispatcher)
- (engine-v1.17.2) init_actions route.id 등 라우트 파라미터 선처리 후 실행 (TemplateApp)
- (engine-v1.17.3) init_actions 모달 내부 실행 미지원 — 모달 마운트 시 처리 추가 (DynamicRenderer)
- (engine-v1.17.4) init_actions HMR 중복 실행 방지 (TemplateApp)
- (engine-v1.17.5) init_actions 부모-자식 실행 순서 미보장 — 부모 완료 후 자식 마운트 (DynamicRenderer)
- (engine-v1.17.7) init_actions blocking 데이터소스 완료 대기 후 실행 (TemplateApp)
- (engine-v1.17.8) init_actions setState `_global` 첫 렌더 전 동기 초기화 경로 (G7CoreGlobals)
- (engine-v1.17.9) init_actions onSuccess 중첩 비동기 액션 대기 수정 (ActionDispatcher)

#### dataKey / Form 자동 바인딩

- (engine-v1.17.3) dataKey 자동 바인딩이 명시적 setState 덮어쓰기 — __g7ForcedLocalFields 추적 (FormContext)
- (engine-v1.17.3) Form 자동 바인딩 명시적 value prop 감지 시 스킵 (DynamicRenderer)
- (engine-v1.17.4) dataKey 중첩 객체 경로 (dot-notation name) 생성 지원 (FormContext)
- (engine-v1.17.4) Form 자동 바인딩 sortable 내 컨텍스트 차단 — parentFormContextProp={undefined} 지원
- (engine-v1.17.5) Form 제출 이중 클릭 방지 — 로딩 상태 기반 차단 (ActionDispatcher)
- (engine-v1.17.6) dataKey 데이터소스 로드 전 빈 구조 생성 방지 — waitForData 대기 (DynamicRenderer)
- (engine-v1.17.7) 동일 페이지 복수 폼 dataKey 스코프 분리 — 폼 ID 기반 컨텍스트 (FormContext)
- (engine-v1.17.8) dataKey iteration 내 인덱스 스코프 적용 (FormContext, DynamicRenderer)
- (engine-v1.17.8) FileUploader File/Blob 타입 감지 — 자동 직렬화 제외 (FormContext)

#### Stale Closure

- (engine-v1.17.5) 비동기 콜백(onSuccess/onError)에서 캡처된 상태 대신 현재 상태 재조회 (ActionDispatcher)
- (engine-v1.17.6) componentContext ref 기반 접근으로 마운트 시점 캡처 방지 (DynamicRenderer)
- (engine-v1.17.6) useCallback 과도한 메모이제이션 제거 — 인라인 함수 전환 (DynamicRenderer)
- (engine-v1.17.6) 이벤트 핸들러 라이브 상태 조회 래핑 (DynamicRenderer)
- (engine-v1.17.7) computed 콜백 스냅샷 대신 라이브 상태 getter 사용 (G7CoreGlobals)
- (engine-v1.17.8) _global setState 레이스 컨디션 — 함수형 업데이터 병합 패턴 (G7CoreGlobals)
- (engine-v1.17.8) _global subscribe 콜백 ref 기반 등록 (G7CoreGlobals)
- (engine-v1.17.9) useControllableState prop 동기화 효과 추가 (useControllableState)

#### 캐시

- (engine-v1.17.1) iteration 표현식 캐시 — 첫 아이템 값만 표시되는 문제 (skipCache 적용, DynamicRenderer)
- (engine-v1.17.2) 상태 의존 경로(_local/_global) 30초 영구 캐시 stale — skipCache 적용 (DataBindingEngine)
- (engine-v1.17.2) if 조건 표현식 캐시 — 상태 변경 후 조건 미토글 (skipCache 적용, DynamicRenderer)
- (engine-v1.17.3) 렌더 캐시 컴포넌트 인스턴스 ID 스코프 분리 (DynamicRenderer)
- (engine-v1.17.4) SPA 네비게이션 시 이전 페이지 캐시 잔존 — 레이아웃 변경 시 전체 캐시 클리어
- (engine-v1.17.4) 데이터소스 캐시 키에 직렬화된 params 해시 포함 (DataSourceManager)
- (engine-v1.17.5) computed 의존성 추적 기반 캐시 무효화 (DataBindingEngine)
- (engine-v1.17.5) 모달 데이터소스 refreshOnOpen 시 캐시 클리어 (ModalDataSourceWrapper)
- (engine-v1.17.6) apiCall 기본 cache: false 설정 — 명시적 opt-in 방식 (ActionDispatcher)
- (engine-v1.17.7) subscribe 알림 캐시 우회 — 라이브 상태 직접 조회 (G7CoreGlobals)
- (engine-v1.17.8) 데이터소스 refreshOn 트리거 시 캐시 버스트 (DataSourceManager)
- (engine-v1.17.9) 프리컴파일 표현식 캐시 키에 컨텍스트 변수명 포함 (RenderHelpers)
- (engine-v1.17.11) _computed prop 캐시 버그 — getComputedAwareOptions() skipCache 적용 (DynamicRenderer)

#### 기타

- (engine-v1.17.1) Form validation 에러 응답 경로 정규화 — error.errors / error.message 통일 (ActionDispatcher)
- (engine-v1.17.2) Button이 Form 내에서 기본 type="submit" — type="button" 기본값 적용 (ComponentRegistry)
- (engine-v1.17.5) iteration item_var 스코프 격리 — 부모 루프 변수 자식에 누출 방지 (DynamicRenderer)
- (engine-v1.17.6) 데이터소스 refreshOn 무한루프 — 리프레시 순환 감지 및 디바운스 (ActionDispatcher)
- (engine-v1.17.6) cellChildren 부모 데이터 변경 시 stale props — 재평가 추가 (DynamicRenderer)
- (engine-v1.17.6) 커스텀 핸들러 등록 타이밍 — 등록 대기 큐, 지연 액션 대기 (ActionDispatcher)
- (engine-v1.17.6) 커스텀 핸들러 async 반환값 sequence 내 자동 await (ActionDispatcher)
- (engine-v1.17.7) computed 순환 의존성 감지 — visited 세트 기반 에러 발생 (DataBindingEngine)
- (engine-v1.17.7) blocking 데이터소스 에러 시 무한 로딩 — fallback/에러 핸들러 트리거
- (engine-v1.17.8) 언마운트된 컴포넌트 setLocal 무시 — no-op 처리 (G7CoreGlobals)
- (engine-v1.17.8) 데이터소스 의존성 체이닝 — dependsOn 실행 순서 보장 (ActionDispatcher)
- (engine-v1.17.9) 데이터소스 params 표현식 캐시 — 상태 변경 후 re-fetch 미실행 방지 (G7CoreGlobals)
- (engine-v1.17.10) __g7PendingLocalState 컴포넌트 마운트 시 flush (DynamicRenderer)
- (engine-v1.17.10) __g7SetLocalOverrideKeys 레이아웃 변경 시 클리어 (G7CoreGlobals)
- (engine-v1.17.10) Input controlled/uncontrolled 전환 방지 — 빈 문자열 fallback
- (engine-v1.17.11) errorHandling + blocking 데드락 — fallback 정의 시 에러 핸들러 비동기 실행

## [engine-v1.16.0]

### Added

- globalHeaders - API 호출 시 패턴 매칭 기반 전역 HTTP 헤더 추가
- setGlobalHeaders, matchesPattern, getMatchingGlobalHeaders 메서드 (ActionDispatcher)
- DataSource globalHeaders - API 데이터 소스 헤더 추가
- parentDataContext - {{$parent._local.xxx}} 바인딩 지원 (DynamicRenderer)
- getParent, setParentLocal, setParentGlobal - 부모 컨텍스트 API (G7CoreGlobals)
- handleParentScopeSetState - $parent._global/._local setState 처리
- 레이아웃 레벨 globalHeaders 설정 (LayoutLoader)
- $parent 바인딩 컨텍스트 (모달 및 중첩 레이아웃)

### Fixed

- DataSourceManager onSuccess에서 openModal 시 $parent._local 접근 불가 수정
- ActionDispatcher 복합 표현식 (삼항 연산자 등) 미평가 수정
- setLocal()이 expandedRows 등 배열 상태를 초기값으로 덮어쓰기 수정 (DynamicRenderer)
- _computed stale closure 및 deepMerge sparse array 수정 (ActionDispatcher, DynamicRenderer, G7CoreGlobals)
- setParentLocal 후 getLocal() stale 데이터 반환 수정 (DynamicRenderer, G7CoreGlobals)
- deepMergeState 배열→객체 잘못된 병합 수정
- 콜백 prop 내 액션 정의 선평가 방지 및 비동기 콜백 상태 참조 수정 (DataBindingEngine, G7CoreGlobals)
- 레이아웃 전환 시 _global._local cleanup 미실행 수정 (TemplateApp)

## [engine-v1.15.0]

### Added

- permissions - 레이아웃 접근 권한 식별자 배열 (401/403 응답)
- extensionPointProps - 확장 영역에서 전달 가능한 props
- isInsideIteration - iteration 캐시 버그 방지 플래그

### Fixed

- expandChildren _computed 상태 동기화 — computedRef 패턴 적용 (DynamicRenderer, G7CoreGlobals)
- `_local` 변경 시 `_computed` 재계산 미발생 수정 (TemplateApp, DynamicRenderer)
- expandChildren 상태 동기화 버그 — stateRef 패턴 적용 (DynamicRenderer, G7CoreGlobals)
- cellChildren 글로벌 상태 접근 불가 수정 (G7CoreGlobals)
- $computed 별칭 미지원 수정 (DataBindingEngine)
- 언어 전환 시 모듈 핸들러 재등록 누락 수정

## [engine-v1.14.0]

### Added

- sortable - @dnd-kit 기반 네이티브 드래그앤드롭 정렬 기능
- SortableContainer, SortableItemWrapper 컴포넌트
- itemTemplate - sortable 내 아이템 렌더링 템플릿
- _isolated - 격리된 상태 바인딩 (성능 최적화)
- isolatedStateId - 격리된 상태 식별자 (DevTools용)
- IsolatedStateContext 시스템

### Fixed

- DataGrid expandChildren 상태 동기화 버그 수정 (DynamicRenderer)
- $event 표현식 캐시로 조건 잘못 평가 수정 (ActionDispatcher)
- _local 경로 캐시로 상태 변경 미반영 수정 (DataBindingEngine)
- DynamicRenderer text prop 파이프 표현식 미처리 수정
- 언어 전환 시 템플릿 핸들러 재등록 누락 수정 (TemplateApp)

## [engine-v1.13.0]

### Added

- classMap - 조건부 CSS 클래스 매핑 (중첩 삼항 연산자 대체)
- componentPath - 경로 기반 컴포넌트 식별 (ID 없는 컴포넌트 편집용)
- WYSIWYG 에디터 지원 (ensureComponentId, moveComponentByPaths, updateComponentByPath)

### Fixed

- onSuccess 배열 내 복수 setState 순차 실행 시 상태 동기화 수정 (ActionDispatcher)
- DataBindingEngine $t: 토큰 처리 개선
- init_actions setGlobalState 비동기 에러 수정 (TemplateApp)
- Form 자동 바인딩 debounce stale 상태 수정 (DynamicRenderer, FormContext, G7CoreGlobals)
- cellChildren remount 리렌더 및 _remountKeys 경로 수정 (ActionDispatcher, DynamicRenderer)
- remount 핸들러 cellChildren ID 표현식 해석 버그 수정 (G7CoreGlobals, RenderHelpers)
- sequence 내 closeModal 후 setState 시 모달 재오픈 수정 (ActionDispatcher)
- setState dot notation 멀티 키 병합 시 이전 키 변경 유실 수정 (ActionDispatcher)

## [engine-v1.12.0]

### Added

- expandChildren - 확장 영역 내 액션에서 부모 상태 업데이트
- _isolated 컨텍스트 시스템 (IsolatedStateContext)
- onDragStart, onDragEnd - 편집기에서 컴포넌트 드래그 지원

### Fixed

- actions 객체 형식 호환성 에러 수정 (DynamicRenderer)
- LayoutLoader 401 에러 시 토큰 삭제 및 재시도 미동작 수정
- SPA navigate 시 DataGrid 빈 화면 렌더링 수정 (TemplateApp)
- setState _global dot notation 시 기존 상태 유실 수정 (ActionDispatcher)
- 커스텀 컴포넌트 change 이벤트 핸들링 버그 수정 (ActionDispatcher)
- style prop CSS 문자열 자동 객체 변환 미지원 수정 (DynamicRenderer)

## [engine-v1.11.0]

### Added

- onComponentEvent - 컴포넌트 이벤트 구독 및 핸들러 실행
- extensionPointProps - 확장 영역 props 전달
- isEditMode, onComponentSelect, onComponentHover - 편집기 모드 지원
- initActions - 동적 표현식 기반 초기값 설정
- initGlobal, initLocal, initComputed - 데이터 바인딩 병합 (LayoutLoader)
- scrollIntoView 핸들러
- 위지윅 레이아웃 편집기 관련 전역 API (G7CoreGlobals)

### Fixed

- navigate/back 재진입 시 init_actions 데이터소스 유실 수정 (TemplateApp)
- sequence 핸들러 _local 상태 동기화 수정
- 배열 쿼리 파라미터 처리 버그 수정 (TemplateApp, ApiClient, Router, ActionDispatcher, DataSourceManager)
- dataKey 바인딩 버그 수정 (TemplateApp)

## [engine-v1.10.0]

### Added

- conditions 속성 - AND/OR 그룹 및 if-else 체인 조건부 렌더링 (DynamicRenderer)
- conditions 액션 - 조건부 액션 실행 (ActionDispatcher)
- conditions 속성 - 조건부 데이터 소스 로딩 (DataSourceManager)
- conditions 속성 - 조건부 레이아웃 로드 (LayoutLoader)
- slotId 동적 결정 - 표현식 지원으로 동적 슬롯 결정
- zIndex 속성 - 렌더링 순서 제어 (기본값: 0)
- SlotContext 시스템 모듈
- 배열 쿼리 파라미터 (navigate 핸들러)

### Fixed

- setState deep merge 및 배열 쿼리스트링 처리 수정
- Slot 컴포넌트 에러 및 검색 편집 모드 에러 수정
- 쿼리 스트링 기반 검색 필터 미설정 수정

## [engine-v1.9.0]

### Added

- _defines - 컴포넌트에서 {{_defines.xxx}}로 접근 가능한 정의 변수
- 파이프 함수 (`|uppercase`, `|lowercase` 등)
- $get 헬퍼 함수 - 안전한 중첩 속성 접근
- $switch 표현식 - 다중 분기 값 선택
- classMap - 조건부 CSS 클래스 (key → variants 매핑)
- computed - 계산된 값 시스템
- switch params.value 지원, default 케이스 지원

### Fixed

- 레이아웃 서빙 시 defines/computed 속성 미포함 수정
- validation 에러 성공 후 미클리어 수정
- 액션 핸들러 캐시 문제 수정 (ActionDispatcher)
- resolveValue 호출 캐시 문제 수정 (ActionDispatcher)

## [engine-v1.8.0]

### Added

- 동적 레이아웃 로드 시스템 (LayoutLoader)
- 외부 스크립트 동적 로드 (scripts 속성)
- if 조건을 사용한 조건부 로드

### Fixed

- dataKey 자동바인딩 버그 수정 (DynamicRenderer)
- data_source refetchOnMount 속성 누락 수정
- iterator 타입 지원 및 에러 수정 (DynamicRenderer, RenderHelpers)
- 에러 객체 deep merge 처리 수정 (ActionDispatcher)

## [engine-v1.7.0]

### Added

- loadScript 핸들러 - 외부 JavaScript 동적 로드
- callExternal 핸들러 - 외부 함수 호출

### Fixed

- 설정 탭 모듈 목록 iteration 버그 수정 (DynamicRenderer)
- 점진적 콘텐츠 에러 핸들링 실패 수정 (TemplateApp, ActionDispatcher, DynamicRenderer)
- refetchDataSource 시 blur_until_loaded 미적용 수정 (TemplateApp)
- blur_until_loaded 개별 DOM 요소 처리 수정

## [engine-v1.6.0]

### Added

- errorHandling - 레이아웃 레벨 에러 핸들링 설정
- showErrorPage 핸들러 - 에러 페이지 표시

## [engine-v1.5.0]

### Added

- blur_until_loaded 표현식 지원 (`{{_global.isSaving}}` 등 동적 조건)

### Fixed

- 복잡한 조건식이 포함된 다국어 문자열 처리 오류 수정 (TranslationEngine)
- 번역 파라미터로 공백 문자열 전달 시 파싱 오류 수정 (TranslationEngine)
- apiCall 액션에 auth_required 옵션 누락 수정 (ActionDispatcher)
- data_source.endpoint 표현식 미처리 수정 (DataSourceManager)

## [engine-v1.4.0]

### Added

- 조건부 데이터 소스 로딩 (if 속성) - 생성/수정 모드 분기

### Fixed

- 데이터그리드 표현식 렌더링 오류 수정
- validation error 미표시 수정

## [engine-v1.2.0]

### Added

- 모달 스택 - 중첩 모달 지원 (_global.modalStack)
- 멀티 모달 지원
- 반복 컨텍스트 바인딩 (iteration 내 표현식)
- text 속성 복합 바인딩

### Fixed

- ModalWrapper 데이터 바인딩 시 캐시 문제 수정 (ModalDataSourceWrapper)
- ModalWrapper 렌더링 시 iteration 미작동 수정 (DynamicRenderer)
- 모달 오픈 시 API 기반 바인딩 미동작 수정 (ModalDataSourceWrapper)
- 모달 클릭 시 API 응답 에러 처리 미개선 수정
- 모달 렌더링 오류 수정 (DynamicRenderer)
- 반복 컨텍스트에서 파라미터가 포함된 다국어 번역 미작동 수정 (DynamicRenderer, RenderHelpers)
- 다국어 파라미터로 데이터 미전달 수정

## [engine-v1.1.0]

### Added

- 다크 모드 지원 (Tailwind dark: variant)
- 반응형 레이아웃 (responsive 속성)
- 전역 상태 관리 (_global, _local)
- 데이터 바인딩 및 표현식 ({{user.name}}, {{route.id}})
- Optional Chaining & Nullish Coalescing 지원

### Fixed

- 언어 변경 후 navigate 핸들러 미작동 수정 (TemplateApp)
- 페이지네이션 오류, DataGrid 렌더링 오류 수정
- 검색어 입력 후 엔터 키 미반응 수정
- 검색 미작동, queryString 미반영 수정
- 체크박스 동작 오류 — preventDefault 누락 수정
- 로그인 시 ActionDispatcher actions 미실행 수정 (TemplateApp, Router)
- 토큰 만료 후 refresh 토큰 / 로그인 리다이렉션 미작동 수정
- 렌더링 오류 수정 (DataBindingEngine)
- 템플릿 엔진 로더/렌더링 오류 (hotfix)
