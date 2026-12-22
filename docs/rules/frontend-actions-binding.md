# 프론트엔드 액션·바인딩·상태 규칙

루트 AGENTS.md 의 절대 금지 패턴 중 **프론트엔드 액션·바인딩·상태 규칙** 영역. 표의 왼쪽은 금지, 오른쪽이 올바른 사용이다.

## TL;DR (5초 요약)

```text
1. 프론트엔드 핵심 원칙
2. API/핸들러 호출
3. 데이터 바인딩
4. iteration/반복 렌더링
5. 컴포넌트 Props
```

> 원본: 이 규칙들은 2026-09-10 까지 루트 AGENTS.md 「CRITICAL RULES」 에 있었다. 제목·표는 그대로 옮겼고 앵커는 바뀌지 않았다. 색인: [docs/rules/README.md](README.md)

## 프론트엔드 핵심 원칙

> 상세: [docs/frontend/](../frontend/)

```text
필수: 기본 컴포넌트만 사용 (Div, Button, H2 등 — HTML 태그 직접 사용 금지)
필수: 집합 컴포넌트 재사용 우선
필수: 다크 모드 light/dark variant 함께 지정 — 변형까지 맞춘다(`hover:bg-gray-50` 에는 `dark:hover:bg-gray-700`), 라이트 바탕 없는 `dark:bg-*` 단독 금지
필수: 확장(모듈·플러그인) CSS 의 다크 규칙은 `<html data-g7-color-scheme>` 표식만 본다 — `.dark` 선택자 금지, 접두 빌드는 `{letters}:dark:…` ([dark-mode.md](../frontend/dark-mode.md#확장은-중립-표식을-쓴다))
필수: 화면 글자는 `$t:` 키 — 레이아웃 글자·속성·식 안 표시 문자열·라우트 meta.title 에 한국어 금지(견본 화면 예시 값 포함)
필수: HtmlEditor 사용 (RichTextEditor 미구현)
```

## API/핸들러 호출

| 금지 | 올바른 사용 |
|------|------------|
| `G7Core.actions.execute` | `G7Core.dispatch` |
| `G7Core.api.call` | `G7Core.dispatch({ handler: 'apiCall', ... })` |
| `handler: "api"` | `handler: "apiCall"` |
| `handler: "nav"` | `handler: "navigate"` |
| `handler: "setLocalState"` | `handler: "setState"` + `target: "local"` |
| `navigate` + `replace: true` (URL만 변경 시) | `handler: "replaceUrl"` |
| `navigate` `params.path: "back"` (동작 키워드로 착각) | `handler: "navigateBack"` — path 는 주소로 해석되어 조용히 `/back` 으로 이동한다 |
| `navigate` `params.url` / `href` / `to` 로 목적지 전달 | `params.path` (또는 액션 `target`) — 엔진은 이 둘과, 링크(`<a href>`) 클릭에서 시작한 액션에서 path·target **키가 없을 때만** 클릭한 링크의 같은 출처 `href` 를 읽는다(engine-v1.80.1). 다른 이름은 무시되어 목적지가 `undefined` 가 되고, 예외도 404 도 없이 버튼만 동작하지 않는다 |
| 다른 화면으로 옮기는 단추(메뉴·목록 행 보기/수정·등록/목록/상세 이동·쪽 번호·탭)를 `<button>` + `navigate` `path` 로 작성 — 가운데 클릭·Ctrl+클릭·우클릭 「새 탭에서 열기」가 안 된다 | `<a href="…">` + path 없는 `<navigate/>`(주소는 href 한 곳, 목록 문맥은 `:mergeQuery="true"`, 비활성은 A `disabled`). 합성 컴포넌트는 `rowActions[].href`·`pageHref`·탭 `href`. 바꾸지 않는 자리: 저장 뒤 자동 이동·확인 창 이동·비회원 주문 조회 화면·이동 뒤 주소가 지금과 같은 새로고침·필터·검색 — 그중 `<a>` 인데 새 탭을 막을 곳은 `:preventDefault="true"`. 확장마다 `navigation-links.test.ts` 가 잠근다 |
| 쿼리·서버 값(`{{query.redirect}}`·응답의 복귀 주소·알림 이동 주소)으로 이동하는 `navigate` 를 대체 경로 없이 작성하거나 식으로 직접 거름(`?? '/'`·람다 검사) — 거부된 주소(실행 스킴·다른 사이트·`//host`)는 이동하지 않아 화면에 머문다 | `<navigate path="{{query.redirect}}" fallbackPath="/"/>`(JSON `params.fallbackPath`) — path 가 비었거나 거부되면 엔진이 같은 판정으로 대체 경로를 고른다(engine-v1.80.1). 미등록 라우트 핸들러 `fallback` 과 다른 인자 |
| 에러 전파 방지를 위한 무의미한 `setState` | `{ "handler": "suppress" }` |
| apiCall `params.target` (params 내부) | `target` 은 액션 top-level. params 내부 위치 시 URL 미해석 |
| apiCall `params.onSuccess` / `params.onError` (params 내부) | 액션 top-level. params 내부면 무시됨 |
| `refetchDataSource` `params.id` | `params.dataSourceId` 사용 |
| `handler: "showToast"` | `handler: "toast"` |
| 모달 안에서 부모 `_local.*` 참조 | 데이터소스 응답 필드 또는 `_global` 사용 (모달은 별도 컨텍스트) |

## 브로드캐스팅/이벤트

| 금지 | 올바른 사용 |
|------|------------|
| `broadcast(new SpecificEvent(...))` | `HookManager::broadcast($channel, $eventName, $payload)` |
| 개별 Event 클래스 직접 생성 (`app/Events/`) | `HookManager::broadcast()` 사용 (GenericBroadcastEvent는 내부 구현) |
| `CoreServiceProvider`에 특정 리스너 하드코딩 | 리스너에 `registerDynamicHooks()` 메서드 구현 (자동 발견) |
| 채널명에 확장 프리픽스 미사용 | 코어: `core.*`, 모듈: `module.{id}.*`, 플러그인: `plugin.{id}.*` |
| `routes/channels.php`에 모듈/플러그인 채널 하드코딩 | `getChannels()` 오버라이드 (자동 등록) |

## 데이터 바인딩

| 금지 | 올바른 사용 |
|------|------------|
| `{{products.data}}` | `{{products?.data?.data}}` (배열 경로 확인) |
| `{{value}}` | `{{value ?? ''}}` (fallback 필수) |
| `{{error.data}}` | `{{error.errors}}` (API 응답 구조) |
| `{{error.data?.errors ?? {}}}` | `{{error.errors}}` (`{}}}` 파서 모호성 회피) |
| `$value` (이벤트 값) | `$event.target.value` |
| 기본 요소(Input·Select·Button 등)의 이벤트에서 `$args[0].target.value` | `$event.target.value` — `$args` 는 컴포넌트가 콜백 인자를 넘기는 이벤트·`<callback>` 에만 있다. 기본 요소 이벤트에서 읽으면 값이 비어 오류 없이 빠진다 |
| `{{props.xxx}}` (Partial) | data_sources ID 직접 참조 |
| `{{$response.xxx}}` (onSuccess) | `{{response.xxx}}` ($ 접두사 없음) |
| `if: "{{x}} === 'y'"` (보간 + 비교) | `if: "{{x === 'y'}}"` (식 전체를 `{{}}` 로 감싸기) |
| `if: "x === 'y'"` (`{{}}` 없음) | `if: "{{x === 'y'}}"` (`{{}}` 없으면 원본 문자열 그대로 → 항상 truthy) |
| `{{route.query.xxx}}` / `{{route?.query?.xxx}}` | `{{query.xxx}}` / `{{query?.xxx}}` (query 가 root 직접 노출, `route.query` 경로 부재) |
| `{{x?.[_global.locale]}}` (엔진이 심지 않는 죽은 바인딩) | `{{x?.[$locale]}}` — 현재 로케일은 전역 변수 `$locale` 로만 노출된다 |

> **`if` 표현식 평가 규칙** (engine-v1.47.1 명문화): `ConditionEvaluator.evaluateStringCondition` 은 `{{...}}` **단일 바인딩 형태**만 식으로 평가한다 (`evaluateExpression`). 그 외 형태(보간 텍스트 / `{{}}` 없는 식)는 `resolveBindings` 로 문자열 보간만 수행하고 결과 문자열을 `Boolean()` 캐스팅하므로 비-빈 문자열은 항상 truthy. 비교/논리/옵셔널체이닝 등 연산자가 포함된 식은 반드시 전체를 `{{...}}` 한 쌍 안에 넣어야 한다.

> **G7 컨텍스트의 `route` vs `query`** (engine-v1.47.1 명문화): URL query string 은 `query.xxx` / `query?.xxx` 로 root 컨텍스트에 직접 노출된다. `route.xxx` 는 path params 만 (예: `/users/:id` → `route.id`). `route.query.xxx` 경로는 존재하지 않으며, 표현식이 항상 `undefined` → 비교 결과 false 가 된다.

## 프론트 다국어 문구의 치환 자리

값을 끼워 넣는 문구의 자리표시자는 **`{{name}}`**(또는 `{name}`)로 적는다. 백엔드(Laravel)의
`:name` 은 프론트 엔진이 치환하지 않는다 — 번역기가 읽는 형태가 그 둘뿐이다. `:name` 을 쓰면
값이 정상 전달돼도 **자리표시자가 문장 그대로 화면에 나가고**, 오류도 경고도 콘솔 로그도
남지 않는다. 레이아웃 JSON 구조를 보는 검사는 전부 초록이라 그 화면을 실제로 그려 보기
전에는 드러나지 않는다.

| 금지 | 올바른 사용 |
|------|------------|
| 프론트 lang 에 `"현재 버전은 :version 입니다."` | `"현재 버전은 {{version}} 입니다."` |
| 문장 조립을 레이아웃이 `$t('키').replace(':step', …)` 로 수행 | 조각을 전부 파라미터로 넘기고 **문장 조립은 언어 파일이 소유**한다(`$t:키\|step={{…}}\|detail={{…}}`) — 로케일마다 어순·구두점이 다르다 |
| `$t:키\|param={{…}}` 뒤에 다른 바인딩을 이어 붙이기 | 그 바인딩이 파라미터를 삼켜 값이 사라진다 — 이어 붙일 것도 파라미터로 넘긴다 |

백엔드 lang(`lang/**/*.php`)은 대상이 아니다 — 그쪽은 `:name` 이 정상이다.

> 상세: [data-binding-i18n.md](../frontend/data-binding-i18n.md) "다국어 처리 기본"
> 정적 검사가 프론트 lang 전수를 대조한다.

## iteration/반복 렌더링

| 금지 | 올바른 사용 |
|------|------------|
| `"item"`, `"index"` | `"item_var"`, `"index_var"` |
| iteration 내 if 순서 무시 | if가 iteration보다 먼저 평가됨 |
| 사용자 화면에서 `data-each="item in list ?? []"` (연산자 든 식을 중괄호 없이) | `data-each="item in {{list ?? []}}"` — 검색엔진(봇) 화면은 `{{ }}` 식과 단순 점 경로만 읽어, 중괄호 없는 식은 봇 화면에서 행이 하나도 나오지 않는다 |

## 컴포넌트 Props

| 금지 | 올바른 사용 |
|------|------------|
| `Icon className="w-4 h-4"` | `className="text-base"` (아래 등가표) 또는 `size` prop |
| 레이아웃 클래스에 Tailwind 반응형 변형(`sm:`·`md:`·`lg:`·`xl:`·`2xl:`·`min-[..]:`·`max-[..]:`, 확장 접두 포함) 사용 | 화면 폭 분기는 엔진 `responsive` 구간 값(`<responsive on="768-" class="…"/>`)으로 폭마다 클래스 전체를 둔다. 폭 미디어를 품은 의미 클래스(`filter-row`·`page-title` 등)도 쓰지 않는다. 부품 소스는 `G7Core.useResponsive()` 폭으로 고른다. 정적 검사가 막는다 — [responsive-layout.md](../frontend/responsive-layout.md#2-tailwind-반응형-접두를-쓰지-않는다) |
| `Select valueKey/labelKey` | `{ value, label }` 로 변환 — 두 곳 이상에서 쓰면 computed, 한 곳뿐이면 `options` 식에서 바로 `.map()` |
| `Button` type 없음 (폼 안·밖 모두) | 누르기만 하는 단추는 `type="button"`, 제출은 `type="submit"` 명시 — 기본값이 submit 이고, 파셜·확장점 조각은 어느 화면의 폼 안에 포함될지 파일만 보고는 알 수 없다 |
| 링크(`<a href>`) 안에 단추·다른 링크·입력·메뉴(`UserInfo` 등)·HTML 본문(`HtmlContent`)·click 액션 요소 | 카드·행 전체 링크는 덮는 링크(stretched link)로 그리고 안쪽 조작은 링크 밖에 형제로 둔다 — `<a>` 안 대화형 요소는 HTML 위반이고 낭독기 이름·키보드 초점·클릭이 겹친다 |
| 비활성 링크(`<a disabled="…">`)의 꾸밈을 `disabled:` 변형으로 | `aria-disabled:` 변형 — `<a>` 에는 `:disabled` 가 없어 `disabled:opacity-50` 이 걸리지 않는다(단추를 링크로 바꿀 때 클래스를 그대로 옮기면 잠긴 링크가 멀쩡해 보인다) |
| `options={{options}}` | `options={{options ?? []}}` (fallback) |
| boolean 필드를 `RadioGroup`/`Select` 의 `name` 자동바인딩만으로 폼에 묶기 | `autoBinding: false` + `value: "{{String(_local.form?.필드 ?? 기본값)}}"` + `change` 액션 `"{{$event.target.value === 'true'}}"` 캐스팅. 자동바인딩 value 경로는 `e.target.value` 문자열을 그대로 저장해 서버 `boolean` 규칙에서 422 가 된다 (표시만 보면 정상이라 저장 시점에야 드러남) |
| `options` 지정 커스텀 `Select`(composite) 에 `defaultValue` | `value: "{{상태 ?? 기본값}}"` + `change` 액션 + 열기 지점 상태 시드 — 커스텀 Select 는 value-제어 전용이라 `defaultValue` 는 렌더되지 않고(빈 표시) 숨은 input 도 없어 값이 조용히 미전송된다 (options 없는 네이티브 렌더 경로만 defaultValue 유효) |
| 폼 밖 제출 버튼 `props.form: "X"` 만 선언 | 참조 대상 `Form` 에 `props.id: "X"` 동반 필수 — id 가 없으면 버튼이 어떤 폼에도 연결되지 않아 클릭이 무반응이 된다 (오류 없음) |

Icon 은 `<i>` 글리프라 박스 크기가 곧 `font-size` 다. `w-N h-N` 은 박스만 정하고 글리프는 부모 `font-size` 를 상속하므로 어긋난다. 기존 `w-N h-N` 을 옮길 때는 아래 등가표를 쓴다 (Chrome 실측).

| `w-N h-N` | px | 등가 `className` |
|---|---|---|
| `w-2.5 h-2.5` | 10 | `text-[10px]` |
| `w-3 h-3` | 12 | `text-xs` |
| `w-3.5 h-3.5` | 14 | `text-sm` |
| `w-4 h-4` | 16 | `text-base` |
| `w-5 h-5` | 20 | `text-xl` |
| `w-6 h-6` | 24 | `text-2xl` |
| `w-8 h-8` | 32 | `text-[2rem]` |
| `w-10 h-10` | 40 | `text-[2.5rem]` |
| `w-12 h-12` | 48 | `text-5xl` |
| `w-16 h-16` | 64 | `text-[4rem]` |
| `w-24 h-24` | 96 | `text-8xl` |

표준 스케일에 같은 px 이 없는 크기는 **임의값**(`text-[2rem]` 등)으로 둔다 — 근사한 표준 클래스로 바꾸면 화면이 조용히 달라진다. 임의값은 평문 safelist 파일에서 추출되지 않으므로 템플릿 `main.css` 의 `@source inline(...)` 에 있어야 한다.

템플릿 CSS 는 템플릿이 자기 소스만 훑어 만든다. 모듈·플러그인 화면(레이아웃·조각·컴포넌트)의 크기 클래스는 템플릿 CSS 에 기대지 않고 **자기 앞글자를 붙여**(`{letters}:text-sm`·`{namespace}-…`) **확장 자기 CSS 로 싣는다** — 확장 CSS 에 그 클래스가 없으면 크기가 사라진다. 규약: [module-assets.md 「확장 CSS 자기 공급 규약」](../extension/module-assets.md#확장-css-자기-공급-규약).

`size` prop 은 Font Awesome `fa-*` 클래스로 매핑되며 등가가 아니다 — `size="sm"` → `fa-sm` → `font-size: 0.875em`(상대값) + `line-height` 붕괴로 16px 이 12.25×0.88px 이 된다. 새 아이콘에는 써도 되지만, 기존 `w-N h-N` 의 치환용으로는 쓰지 않는다.

### 안내 문구 앞 아이콘 — 글자 첫 줄에 맞추기

문구가 여러 줄이 될 수 있는 안내 줄(`flex` + `items-start`, 또는 정렬을 정하지 않은 `flex`)의 아이콘에는 `size` prop 을 쓰지 않는다. `line-height` 가 무너져 글자 첫 줄보다 6~8px 위로 뜬다. `text-*` 로 크기를 정하고 `mt` 를 **(글자 줄 높이 − 아이콘 크기) ÷ 2** 로 준다. 아이콘의 줄 높이는 글자 크기와 같다(`.fas` 의 `line-height: 1`).

| 문구 | 아이콘 | 여백 |
|------|--------|------|
| `text-xs`(줄 16px) | `text-[10px]` / `text-xs` | `mt-[3px]` / `mt-0.5` |
| `text-sm`(줄 20px) | `text-xs` / `text-sm` / `text-base` / `text-xl` | `mt-1` / `mt-[3px]` / `mt-0.5` / 없음 |
| `text-base`(줄 24px) | `text-base` / `text-xl` | `mt-1` / `mt-0.5` |

상자가 `items-center` 를 품은 클래스(`alert-*` 등)이고 문구가 길면 아이콘에 `self-start` 를 함께 준다. 한 줄짜리 짧은 줄은 `items-center` 나 `items-baseline` 이면 된다.

상자 크기를 준 아이콘(`w-5 h-5` 등)은 두 기본 템플릿의 공용 스타일이 글리프를 상자 가운데에 둔다. `flex items-center` 를 아이콘에 직접 달아도 듣지 않는다(`.fas` 의 `display` 가 이긴다).

확장 레이아웃에서 아이콘에 새 `text-*` 크기를 쓰면 `node scripts/extension-css/convert-layout-classes.mjs <확장 경로>` 를 다시 돌린 뒤 빌드한다. 확장 CSS 의 아이콘 줄 높이 목록에 그 크기가 없으면 글자 크기 유틸리티의 줄 높이가 아이콘에 걸려 4px 아래로 처진다.

## 상태 관리

| 금지 | 올바른 사용 |
|------|------------|
| 스냅샷 기반 setState | 함수형 업데이트 또는 `stateRef.current` |
| closeModal 후 setState | setState 후 closeModal (순서 중요) |
| sortable 내 폼 자동바인딩 | `parentFormContextProp={undefined}` |
| await 후 캡처된 상태 사용 | await 후 `G7Core.state.getLocal()` 재조회 |
| setState params 키에 `{{}}` 사용 | 키는 정적 경로만, 배열 조작은 `.map()`/`.filter()` |

## 저장소 B 통째 교체 금지

엔진은 폼 상태를 React `localDynamicState`(저장소 A)와 `globalState._local`(저장소 B)에 이중 저장한다. `TemplateApp.setGlobalState` 는 최상위 키를 **얕게** 병합하므로 `setGlobalState({ _local: X })` 는 B 를 patch 가 아니라 **통째 교체**한다. X 가 A 계열 스냅샷이면, A 가 아직 받지 못한 값이 조용히 사라진다.

| 금지 | 올바른 사용 |
|------|------------|
| `globalStateUpdater({ _local: <A 계열 스냅샷> })` (저장소 B 통째 교체) | live B(`getGlobalState()._local`)를 base 로 변경 키만 얹기 |
| sequence 반환값을 stale base 로 구성 | 반환값도 live B 기반 + `addMissingLeafKeys` 로 A 전용 키 보충 |
| 두 쓰기 경로(B 쓰기 / 반환값)에 서로 다른 병합 규칙 | 같은 규칙 — 갈라지면 나중에 소비자가 생길 때 어느 경로를 탔느냐로 결과가 달라진다 |
| `__g7ForcedLocalFields` 오버레이가 있으니 `context.state` 도 최신이라고 가정 | 그 오버레이는 `extendedDataContext` **useMemo 안에서 읽는 window 전역**이라 deps 가 아니다 — memo 가 재계산되지 않으면 실리지 않는다 |
| 자동바인딩이 `__g7PendingLocalState` 에 저장소 A 스냅샷을 그대로 대입 | 렌더러와 같은 순서로 `__g7ForcedLocalFields` 를 얹고 방금 입력한 경로를 다시 적용 — pending 은 `getLocal()` 이 읽는 "화면과 같은 전체 스냅샷" 이다 |
| 저장소 A 에만 쓰는 `_local` 경로 (`context.setState(payload)` 단독) | 같은 지배 분기 안에서 B 도 갱신 — `G7Core.state.setLocal(payload, { render: false })`. B 에 이미 키가 있으면 보충 대상에서 빠져 A 의 값이 조용히 유실된다 |
| 미러를 **형제 분기**에 두고 이 분기도 지켜진다고 간주 | 미러는 그 쓰기를 **지배하는 분기 안**에 둔다 — 긴 함수를 통째로 보면 한 분기의 미러가 다른 분기를 면죄한다 |

A 가 값을 못 받는 대표 경로는 `setLocal({ render: false, selfManaged: true })`(CKEditor 등 자체 DOM 관리 플러그인)다. `render:false` 는 `updateTemplateData` 앞에서 조기 return 하고 액션 밖이라 `__g7ActionContext` 도 없으므로 **React 렌더가 0회** — memo 가 재계산되지 않아 `context.state` 가 입력 이전 스냅샷으로 고정된다. 여기에 폭 변경 리렌더가 `__g7PendingLocalState` 를 null 로 지우면(의존성 배열 없는 `useLayoutEffect`) base 가 stale A 로 떨어진다.

pending 은 저장소 B 의 base 가 된다 — `setLocal` 이 `currentSnapshot = pendingState || baseLocal` 로 pending 을 우선 채택하기 때문이다. 그래서 A 스냅샷을 그대로 실으면 위와 같은 통째 교체가 **저장 클릭 전, 키입력 시점에** 일어난다. 방아쇠는 memo deps 와 무관한 리렌더(폭 변경 등)가 선행하는 것이고, 그것이 없으면 성립하지 않는다.

이 결함군은 예외도 콘솔 에러도 남기지 않는다 — 화면에는 본문이 그대로 보이는데 요청 body 만 비어 나가고(작성 화면 422), 수정 화면에서는 성공 토스트와 함께 **직전 본문이 저장되어 편집분이 사라진다**. 자동 검증이 `_local` 동기화 호출의 base 를 검사한다.

## 핸들러 정의

| 금지 | 올바른 사용 |
|------|------------|
| `{{handler()}}` (표현식에서 호출) | `actions: [{ handler: "xxx" }]` |

## globalHeaders 사용 (engine-v1.16.0+)

| 금지 | 올바른 사용 |
|------|------------|
| `"globalHeaders": { "X-Key": "value" }` | `"globalHeaders": [{ "pattern": "*", "headers": {...} }]` |
| 모든 API에 개별 headers 설정 | globalHeaders로 공통 헤더 정의 |
| pattern 없이 헤더 정의 | pattern 필수 (`*`, `/api/shop/*` 등) |

## 낙관적 선택과 서버 재계산의 왕복

화면이 선택을 즉시 바꾸고, 그 선택으로 서버가 요약·금액을 다시 계산해 돌려주는 왕복이 있다(완료 처리 모달, 취소 금액 미리보기 등). 선택은 로컬에서 앞서 나가고 응답은 나중에 오므로 그 사이에 어긋날 창이 생긴다 — 화면은 옛 요약을 그리는데 실행은 새 선택으로 나가거나, 그 반대가 된다. 예외도 오류도 남지 않고 처리도 정상 성공하므로, 어긋났다는 사실이 화면에도 로그에도 나타나지 않는다.

| ❌ 금지 | ✅ 올바른 사용 |
|--------|---------------|
| 재계산 실패 경로에 되돌리기 없음 (catch 가 토스트만) | catch 에서 **화면이 지금 그리는 값** 기준으로 선택을 되돌린다 — 실행값만 앞서 나간 채 버튼이 살아 있으면 어긋난 채 실행된다 |
| 되돌리기 기준을 "직전 선택" 으로 | "화면이 지금 그리는 값" — 중간에 한 번 성공한 요청이 있으면 직전 값으로 되돌리는 것이 반대 방향의 불일치를 만든다 |
| 응답을 도착 순서대로 무조건 반영 | 요청마다 세대 번호를 붙여 **최신 요청의 응답만** 반영(성공·실패 양 경로). 세대는 새 요청·화면 재진입·상태 초기화에서 올린다 |
| 제어 입력의 `checked`/`value` 를 **서버 응답**에서 읽음 | 사용자의 **선택 상태**에서 읽는다 — 서버가 정하는 것은 요약과 금액이지 체크 표시가 아니다. 응답을 기다리면 왕복 동안 표시가 옛 값으로 되돌아가 클릭이 먹지 않는 것으로 보인다 |
| 토글마다 요청 발사 | debounce + 화면을 닫을 때 대기 중 타이머·세대 정리 (진입 첫 조회는 즉시) |
| 한 화면의 두 컨트롤이 서로 다른 상태 규칙 | 통일 — 전역을 직접 읽는 컨트롤과 응답을 거쳐 읽는 컨트롤이 섞이면 실패 경로에서만 갈라진다 |

"화면이 예고하는 것 = 실행하는 것" 이 이 왕복의 계약이다. 미리보기와 실행이 같은 식을 쓰기로 한 화면에서 이 계약이 깨지면 결과는 옳고 예고만 틀리거나, 예고는 옳고 결과만 틀린다.
