# 전역 상태 관리

> **버전**: engine-v1.1.0+
> **관련 문서**: [components.md](components.md) | [data-binding.md](data-binding.md) | [README.md](README.md)

---

## TL;DR (5초 요약)

```text
1. 전역 상태: _global.속성명 (앱 전체 공유, 페이지 이동 시 유지)
2. 로컬 상태: _local.속성명 (레이아웃 전체, 레이아웃 전환 시 초기화, 같은 레이아웃 재진입 시 유지)
3. 격리 상태: _isolated.속성명 (컴포넌트 영역, 성능 최적화용) (engine-v1.14.0+)
4. 바인딩: {{_global.xxx}}, {{_local.xxx}}, {{_isolated.xxx}}
5. 변경: setState 핸들러 (target: "global"|"local"|"isolated")
6. setState params 의 키에 {{}} 사용 금지 — 키는 정적 경로만 (값에만 바인딩)
7. await 뒤에는 캡처해 둔 상태 값을 쓰지 않는다 → G7Core.state.getLocal() 로 재조회
```

---

## 분리된 문서

이 문서는 가독성을 위해 다음과 같이 분리되었습니다:

| 문서 | 내용 |
|------|------|
| **state-management.md** (현재) | 개요, 전역 상태 특징, _global, _local, 주의사항 |
| [state-management-forms.md](state-management-forms.md) | 로컬 상태 초기화, 폼 자동 바인딩, setState 액션, 깊은 병합, payload 표현식 |
| [state-management-advanced.md](state-management-advanced.md) | 예약된 전역 상태, 사용 사례, 조건부 렌더링, 모듈 동기화, G7Core.state API |

---

## 목차

1. [개요](#개요)
2. [상태 계층 구조](#상태-계층-구조)
3. [전역 상태 특징](#전역-상태-특징)
4. [_global 예약 경로](#_global-예약-경로)
5. [_local 로컬 상태](#_local-로컬-상태)
6. [_isolated 격리된 상태](#_isolated-격리된-상태)
7. [주의사항](#주의사항)

---

## 개요

그누보드7 템플릿 엔진은 레이아웃 JSON 전체에서 공유되는 **전역 상태(Global State)**를 지원합니다. 전역 상태를 활용하면 여러 컴포넌트 간 상태 공유와 UI 상태 관리가 가능합니다.

---

## 상태 계층 구조

> **버전**: engine-v1.14.0+

그누보드7 템플릿 엔진은 4-layer 상태 계층 구조를 지원합니다:

| 레이어 | 범위 | 라이프사이클 | 용도 |
|--------|------|--------------|------|
| `_global` | 앱 전체 | 페이지 이동 시 유지 | 사용자 인증, 사이드바, 설정 |
| `_local` | 현재 레이아웃 | 레이아웃 전환 시 초기화 (같은 레이아웃 재진입 시 유지) | 폼 데이터, 필터, 페이지네이션 |
| `_isolated` | 격리된 컴포넌트 | 컴포넌트 언마운트 시 소멸 | 독립적 UI 영역 (성능 최적화) |
| `_computed` | 계산된 값 | 상태가 바뀔 때 상태 범위(페이지 루트·반복 항목·모달·격리 영역)마다 한 번 재계산, 같은 범위의 컴포넌트는 값을 공유 (engine-v1.74.0+) | 두 곳 이상에서 쓰는 파생 데이터 |

### 리렌더링 범위 비교

```text
_global 변경    → 전체 앱 리렌더링 (사이드바, 헤더 등)
_local 변경     → 전체 레이아웃 리렌더링
_isolated 변경  → 해당 격리된 영역만 리렌더링 ✅ 성능 최적화
_computed 변경  → 자동 재계산 (상태 변경 아님 — 상태 범위마다 한 번 계산해 자식이 공유)
```

---

## 전역 상태 특징

| 특징 | 설명 |
|------|------|
| **모든 컴포넌트 접근** | 레이아웃 내 어떤 컴포넌트에서든 접근 가능 |
| **`_global` 예약 경로** | `_global.속성명` 형식으로 접근 |
| **자동 재렌더링** | 상태 변경 시 관련 컴포넌트 자동 재렌더링 |
| **페이지 새로고침 시 초기화** | 영구 저장되지 않음 (휘발성) |

---

## _global 예약 경로

전역 상태에 접근하려면 `_global` 예약 경로를 사용합니다.

### 시스템 주입 속성

G7이 자동으로 주입하는 `_global` 속성입니다. 레이아웃에서 읽기 전용으로 사용합니다.

| 속성 | 설명 | 출처 |
|------|------|------|
| `_global.settings` | 관리자 환경설정 (defaults.json 기반 영속 설정) | `G7Config.settings` → `TemplateApp.loadG7Config()` |
| `_global.appConfig` | 시스템 설정 (config/frontend.php 기반 정적 config 값) | `G7Config.appConfig` → `TemplateApp.loadG7Config()` |
| `_global.activeModules` | 활성 모듈 식별자 배열 (예: `['sirsoft-board', 'sirsoft-page']`). 켜진 모듈이 없으면 `[]`. 서버가 목록을 구하지 못하면 키가 없다(가드는 「켜짐」으로 읽는다). **코어 7.1.4+** (engine-v1.84.0) — 옛 코어에는 키가 없다 | `G7Config.activeModules`(메타 객체 배열)의 `identifier` → `TemplateApp.loadG7Config()` |
| `_global.activePlugins` | 활성 플러그인 식별자 배열. 나머지는 `activeModules` 와 같다 | `G7Config.activePlugins` 의 `identifier` → `TemplateApp.loadG7Config()` |

#### 모듈이 켜져 있는지 판정하기 (`activeModules` / `activePlugins`)

게시판·쇼핑몰처럼 사이트가 고를 수 있는 모듈의 링크·메뉴·데이터소스는 아래 **한 모양**으로 가린다. 검색봇 화면(SEO)도 같은 식을 같은 답으로 평가한다.

```json
{ "if": "{{_global.activeModules?.includes('sirsoft-board') ?? true}}" }
{ "if": "{{!(_global.activeModules?.includes('sirsoft-board') ?? true)}}" }
{ "readOnly": "{{_global.activePlugins?.includes('sirsoft-daum_postcode') ?? true}}" }
```

- `?? true` 는 빼지 않는다 — 이 키가 없는 옛 코어(7.1.3 이하)에서 「켜짐」으로 읽어 지금처럼 보이게 한다.
- `_global.modules` 는 공개 설정이 있는 활성 모듈만 담으므로 「켜져 있나」 판정에 쓰지 않는다.
- 값은 페이지를 처음 열 때 정해진다. 관리자에서 모듈을 켜고 끈 결과는 새로 고침한 뒤 반영된다.
- 모듈 API 를 부르는 데이터소스는 가드와 함께 `"errorHandling": {"404": {"handler": "suppress"}}` 를 단다 — 옛 코어에서 가드가 늘 참이어도 꺼진 모듈의 404 알림이 뜨지 않게.
- 꺼진 모듈의 라우트 자체는 routes.json 의 `requires` 로 숨긴다 ([template-routing.md](../extension/template-routing.md#requires--모듈이-꺼지면-라우트-숨기기)).

```html
<!-- appConfig 활용 예시 - 동적 Select 옵션 (타임존) --><div options="{{_global.appConfig?.supportedTimezones ?? []}}" :searchable="true">본문</div>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "comment": "appConfig 활용 예시 - 동적 Select 옵션 (타임존)",
  "props": {
    "options": "{{_global.appConfig?.supportedTimezones ?? []}}",
    "searchable": true
  }
}
```

> `_global.appConfig.supportedTimezones`는 `[{value: 'Asia/Seoul', label: '(UTC+09:00) Asia/Seoul'}, ...]` 형식의 `{value, label}` 객체 배열입니다(오프셋 오름차순 정렬). 백엔드 `SettingsService::buildTimezoneOptions()`가 매 요청 시점에 UTC 오프셋을 계산하여 라벨을 생성하므로 DST 전환이 자동 반영됩니다. 별도 `.map()` 변환 없이 Select `options`에 직접 바인딩합니다.

### 기본 사용법

```html
<div data-if="{{_global.isLoading}}" class="{{_global.sidebarOpen ? 'open' : 'closed'}}">{{_global.currentTheme}}</div>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "props": {
    "className": "{{_global.sidebarOpen ? 'open' : 'closed'}}"
  },
  "text": "{{_global.currentTheme}}",
  "if": "{{_global.isLoading}}"
}
```

### 사용 가능한 위치

- `props` 내 값
- `if` 조건
- `actions`의 `payload` 표현식
- 데이터 바인딩 표현식 (`{{}}`)

---

## _local 로컬 상태

레이아웃 내에서 컴포넌트 간 공유되는 **로컬 상태**입니다. `_global`과 달리 레이아웃 단위로 관리됩니다.

### 핵심 원칙

```text
✅ 레이아웃 전체에서 공유: 같은 레이아웃 내 모든 컴포넌트에서 접근 가능
✅ setState로 업데이트: target: "local" 또는 기본값으로 업데이트
✅ iteration 내부 접근: 반복 렌더링 내부에서도 _local 상태 접근 가능
✅ API 에러 저장: onError 핸들러에서 에러 데이터 저장에 활용
```

### 이중 저장소 구조 (engine-v1.43.0+)

```text
⚠️ CRITICAL (엔진 유지보수자 필독): _local은 내부적으로 두 저장소로 관리된다.
   이 구조는 "단일화 시도 실패" 이력의 결과이며 엔진 설계 전제이다.
   변경 제안 전 반드시 과거 경로 기반 구독 시스템 롤백 이력 검토.
```

| 저장소 | 실체 | 쓰는 곳 | 읽는 곳 |
| ------ | ---- | ------- | ------- |
| **A** | React `localDynamicState` (useState) | Form 자동바인딩 (Input/Textarea onChange) | DOM value, 부분 리렌더 |
| **B** | `globalState._local` (TemplateApp 싱글톤) | `G7Core.state.setLocal/getLocal` | apiCall body 바인딩, 플러그인 동기화 |

레이아웃 JSON·일반 플러그인 개발자는 이 구조를 **의식할 필요가 없다**. 엔진이 양방향 동기화를 자동 처리한다.

**엔진 자동 동기화 메커니즘 (요약)**:

- **A→B 방향**: 자동바인딩 `performStateUpdate`가 A에 쓸 때 B에도 `setLocal({render:false})`로 동기 기록
- **B→A 방향**: 자동바인딩 활성 경로를 `__g7AutoBindingPaths: Map<string, number>`에 추적. 플러그인이 `setLocal({render:false})`로 그 경로를 건드리면 엔진이 **자동으로 `render:true`로 승격**
- **예외**: `selfManaged: true` 명시한 호출은 자동 승격 제외 (CKEditor5 등 자체 DOM 관리 플러그인 전용)
- **pending 스냅샷**: 자동바인딩은 `__g7PendingLocalState` 에 "지금 화면과 같은 전체 스냅샷" 을 싣는다. 이 값이 뒤이은 `setLocal` 의 base 가 되므로, 저장소 A 스냅샷을 그대로 실으면 B 에만 있던 값(selfManaged 플러그인이 쓴 편집기 본문 등)이 사라진다. 그래서 렌더러가 화면을 만드는 순서(`dataContext._local → dynamicState → __g7ForcedLocalFields`)를 그대로 따라 합성한다 (engine-v1.63.4)

### 엔진 수정 시 금지 사항 (CRITICAL)

```text
❌ _local에 쓰는 새 경로를 추가하면서 A 또는 B 한쪽만 갱신
❌ `parentFormContext.setState`를 직접 호출하는 우회 경로 추가 (자동바인딩 내부 API)
❌ `__g7AutoBindingPaths` 레지스트리를 건드리지 않고 자동바인딩 변형 구현
❌ setLocal의 `render:false` 자동 승격 분기를 임의로 제거하거나 조건 완화
❌ 자동바인딩의 pending 스냅샷을 저장소 A 값만으로 구성 (B 전용 값이 조용히 사라진다)
❌ 저장소 A 에만 쓰는 `_local` 쓰기 경로 추가 (`context.setState(payload)` 단독 호출)
❌ 키가 **존재하는** 것만 확인하고 그 값이 **최신인지** 보지 않기 (존재 ≠ 신선도)
❌ 테스트에서 `globalState._local` 을 손으로 채워 발산 상황을 위조 (실 writer 를 거치지 않으면 결함이 시험에 등장하지 않는다)
❌ 구독 기반 선택적 리렌더 재시도 (과거에 도입 후 롤백된 실패 경로 — 반드시 검토 후 논의)
❌ 보존 컴포넌트(`_fromBase`)의 저장소 A 초기화를 `useEffect`/`useLayoutEffect` 에 두기 — 새 페이지의 첫 렌더와 자식 마운트 콜백보다 늦어 되쓰기가 B 에 고정된다 (engine-v1.72.1)
❌ 저장소 A 초기화 조건을 레이아웃 이름만으로 판정 — 한 레이아웃이 여러 경로(수정·등록)를 겸하면 앞 화면 폼이 A 를 거쳐 되살아난다. 라우트 경로도 함께 본다 (engine-v1.79.0)
❌ 언어 전환 재진입에 레이아웃 init·initLocal 을 다시 적용 — 저장하지 않은 입력이 사라진다 (engine-v1.79.0)
❌ React 루트가 살아 있는 컨테이너를 엔진 밖 DOM(`innerHTML`·`ErrorDisplay`)으로 덮기 — 먼저 `releaseTemplateRoot()` 로 루트를 반납한다. 반납 중 업데이트를 큐에 남기면 떠난 화면의 `_local` 이 다음 화면에 흘러든다 (engine-v1.79.0)
❌ `_global.*` dataKey 폼의 자동바인딩 쓰기에 렌더 시점 `_global` 스냅샷 사본을 통째로 넘기기 — 쓰기 시점 전역을 받는 함수형 갱신(`prev => setNestedValue(prev, 경로, 값)`)으로 그 칸 경로만 쓴다. 사본에는 `_local` 도 들어 있어 저장소 B 까지 되돌린다 (engine-v1.81.1)
❌ 지역 상태 캐시 `__g7PendingLocalState` 에 `_global` 사본 싣기 — 뒤이은 지역 setState 가 전역 키를 `_local` 에 보충한다 (engine-v1.81.1)
❌ setState 의 빈 객체 `{}` 비우기를 병합 함수 한 곳에서만 바꾸기 — 저장소 A(렌더 병합에서 이김)가 옛 값을 지키므로 선행 `null` 쓰기와 본 쓰기 병합(`emptyObjectReplaces`)을 함께 둔다. 범용 병합(`deepMergeState`·`setLocal`·렌더 병합)에 `{}` 교체를 넣지 않는다 — 렌더 병합의 A 쪽 `{}` 가 B 의 서버 값을 지운다 (engine-v1.81.1)
❌ 병합 방식(shallow·replace)을 밝힌 함수형 갱신의 결과를 저장소 A writer 가 다시 깊게 병합 — 함수에 `__g7MergeMode` 표지를 달고 writer(`handleLocalSetState`)는 표지가 있으면 결과를 그대로 쓴다. 표지 없는 함수형 갱신(자동바인딩·플러그인)은 종전대로 깊게 병합 (engine-v1.81.2)
❌ 렌더 사본(`dataContext._local`)에만 남은 키를 「A 에 없다」 는 이유만으로 지우기 — 지울 키는 A 의 그 객체에도 **지금의 B(정본)** 의 그 객체에도 없는 키뿐이다(`dropLaggingRenderBaseKeys`). 정본 B 에 있는 키는 서버 값·selfManaged 플러그인 값이다 (engine-v1.81.2)
❌ 사용자 입력의 디바운스 쓰기를 디스패처 flush 레지스트리 밖(지역 `setTimeout`)에 두기 — 비디바운스 액션(저장 등) 직전 flush 가 그 쓰기를 몰라 액션이 옛 값을 보낸다. `actionDispatcher.debouncedCall` 로 예약한다 (engine-v1.81.2)
❌ 경로 이동으로 디바운스 대기 값을 버리면서 칸을 다시 마운트하지 않고 칸 컴포넌트의 지역 표시값(Input·Textarea 의 `localValue`)을 남기기 — 상태는 비었는데 앞 화면 글자가 보인다. 버린 값이 새 화면 표시 값과 다르면(객체 값은 내용으로 비교) 다시 마운트 차례를 올려 `<Component>` 를 새로 잡는다 (engine-v1.81.2)
❌ 쓰기를 마친 대기 값까지 다시 마운트 대상으로 기록하기 — 기록은 타이머가 아직 대기 중인 값만 남기고, 새 입력이 오면 지운다. 끝난 쓰기까지 기록하면 새 화면에서 다시 칠 때 칸이 까닭 없이 다시 마운트된다 (engine-v1.81.2)
❌ 렌더 결과를 바꾸는 ref(다시 마운트 차례 등)를 렌더(useMemo) 안에서 올리기 — 끊겨 버려진 전환 렌더의 증가가 남는다. 렌더는 판정만 하고 커밋된 렌더의 판정을 useLayoutEffect 에서 반영한다 (engine-v1.81.2)
❌ `window.location.pathname` 문자열만으로 「다른 화면」 을 가르기 — `navigate replace:true`·`replaceUrl` 은 경로가 바뀌어도 같은 화면이다(`helpers/urlOnlyPathChange` 별칭) (engine-v1.81.2)
❌ 디바운스 표시 대기 값을 「상태가 대기 값과 같아질 때까지」 무기한 유지하기 — change 동작이 같은 칸을 다시 쓰면 영영 같아지지 않는다. 정본 B·대기 중 본 값으로 「다시 쓰임」 을 가른다 (engine-v1.81.2)
❌ 자동바인딩 칸 자신의 저장소 B 쓰기(`performStateUpdate` 의 `setLocal(patch, { render: false })`)에 `selfManaged: true` 를 줘 승격을 빼기 — 승격된 루트 다시 그리기가 다른 루트 렌더러에 새 B 를 싣고 override 키·forced 필드를 비운다. 빼면 다른 루트가 친 값·hasChanges 를 못 보고, 같은 화면 다시 받기 뒤 칸이 앞서 친 값으로 덮이며(화면 ≠ 상태), 다음 칸 입력이 그 앞 값을 B 에 되쓴다 (engine-v1.99.4 검토에서 시도 후 되돌림)
❌ 렌더러 화면 문맥 `_local` 의 중첩 객체를 제자리에서 바꾸기(`componentContext.state.form.x = …`, `__componentContext.state.list.push(…)`, `stateRef.current.form.x = …` 등) — 깊이 2 이상 렌더러는 같은 다시 그리기 안에서 그 객체를 함께 쓴다. 바꾸려면 setState·setLocal 로 새 객체를 쓴다 (engine-v1.99.4)
```

### 엔진 수정 시 필수 확인 사항

```text
✅ _local 쓰기 경로 추가 시 A+B 양쪽 동기화 확인
✅ 새 `setLocal({render:false})` 사용처가 자동바인딩 경로와 겹치는지 확인 (겹치면 selfManaged 필요)
✅ pending 에 쓰는 값이 렌더러가 만드는 `_local` 과 같은 합성 순서인지 확인
✅ DynamicRenderer의 레지스트리 useEffect 조건 변경 시 iteration/Strict Mode 이중 마운트 영향 검토
✅ SPA 네비게이션 시 레지스트리 재초기화 (new Map()) 유지
✅ 미러는 그 쓰기를 **지배하는 분기 안**에 둔다 (형제 분기의 미러는 이 분기를 면죄하지 않는다)
✅ 계약 테스트는 경로마다 A→B / B→A **양방향 쌍**으로 둔다 (한 방향만 두면 반대 방향 회귀가 초록으로 통과한다)
✅ 테스트는 실제 writer(`G7Core.state.setLocal` · 자동바인딩 · `ActionDispatcher`)를 거친다
✅ `describe.skip` 은 커버리지가 아니다 — 꺼진 시험은 한 번도 돌지 않는다
✅ 수정 후 이중 저장소 동기화 관련 회귀 테스트 전수 통과 확인
✅ SPA 레이아웃 전환 시 보존 컴포넌트의 저장소 A 는 **렌더 단계**에서 비운다 (`appliedLayoutKey` 패턴) — 새 페이지의 자식이 stale A 가 병합된 컨텍스트를 한 번도 받지 않아야 한다. 검수는 시크릿 창(목록 컬럼·필터 저장값 없음)에서 한다
✅ 엔진 파일 수정은 회귀 절차(코드 전수조사 → 사례 전수 대조 → fail-first 잠금 → 브라우저·성능 실측)를 거친다
✅ 렌더 사본(`dataContext._local`)은 `render:false` 쓰기 뒤 B 보다 늦다 — 키를 지우거나 줄이는 쓰기(shallow·replace·`{}`)가 화면에 닿는지 「쓰기 → 다른 전역 쓰기로 루트 다시 그리기 → 비우기」 순서의 실물 렌더 시험으로 확인한다 (engine-v1.81.2)
✅ flush 는 사용자 동작 직전에만 일어난다 — 대기 쓰기가 끝나며 부르는 동작(자동바인딩 칸의 change 동작)은 `runWithoutDebounceFlush` 안에서 실행해 다른 칸의 디바운스를 깨지 않는다. flush 루프는 안쪽 flush 가 이미 실행한 항목을 건너뛴다. flush 뒤 액션의 `_local` 은 렌더러와 **같은 병합 함수**(`deepMergeState`, `helpers/StateMerge`)로 flush 가 쓴 덧칠(`__g7ForcedLocalFields`)을 얹는다 (engine-v1.81.2)
✅ 표시용 대기 값(입력칸이 미뤄진 렌더를 기다리는 값)의 해제 판정은 「상태가 입력 전 값이면 렌더가 늦은 것」 하나로 하지 않는다 — 바깥이 입력 전 값으로 되돌린 경우와 같아 보인다. 쓰기 정본이 입력 전 값·이 칸이 쓴 값으로 돌아갔는지 함께 본다 (engine-v1.81.1)
✅ 칸 다시 마운트 key 는 차례가 0 이면 붙이지 않는다(`key={undefined}` — 종전과 같은 요소). 차례를 올린 렌더에서만 key 가 바뀌어 한 번 다시 마운트된다 (engine-v1.81.2)
✅ 액션 밖(`__g7ActionContext` 없음) shallow·replace setLocal 은 저장소 A 를 고칠 writer 가 없다 — 교체 키 표지(`__g7SetLocalReplacedKeys`)로 페이지 루트가 정본 B 값을 그리고, 렌더 사본이 따라온 뒤 A 에서 그 키를 지운다. 새 「액션 밖 쓰기」 경로를 더하면 이 표지 경로를 거치는지 확인한다 (engine-v1.81.2)
✅ 모달의 부모 스코프 쓰기(`$parent._local`·`$root._local`·`setLocal({scope})`)는 대상이 페이지(스택 맨 아래)면 페이지 `_local` 쓰기다 — 쓴 키만 저장소 B 에도 얹는다(모달 자신의 상태는 넣지 않는다, 사례 29). 대상이 중첩 모달이면 B 를 쓰지 않는다 (engine-v1.81.2)
```

- 상세 설명: [`docs/extension/plugin-development.md`](../extension/plugin-development.md) "폼 상태 정합성" 섹션
- 구현 참고: [`DynamicRenderer.tsx`](../../resources/js/core/template-engine/DynamicRenderer.tsx) `performStateUpdate` 상단 주석 (~50줄)

### `_localInit` 은 단일 슬롯이 아니다 (engine-v1.52.2+)

데이터소스의 `initLocal` 이 만든 초기화 payload 는 `dataContext._localInit` 한 키로 전달된다.
생산부는 `updateTemplateData`(3개 write site), 소비부는 `DynamicRenderer` 의 `_localInit` useEffect 다.

소비는 React commit **이후**에 일어난다. progressive 데이터소스는 응답이 오는 대로 각자 독립적으로
`updateTemplateData({ _localInit })` 를 호출하므로, `initLocal` 을 가진 progressive 소스가 둘 이상이면
두 호출이 같은 commit 사이에 들어올 수 있다. 이때 슬롯을 교체하면 먼저 도착한 payload 가
한 번도 관측되지 않고 사라진다.

`_localInit` 슬롯 병합과 `__g7LocalInitTracking` 레지스트리의 단일 소유자는
[`localInitSlot.ts`](../../resources/js/core/template-engine/localInitSlot.ts) 다.

```text
❌ updateTemplateData 에서 _localInit 을 얕은 스프레드(...data)로 교체
❌ 소비 여부와 무관하게 _localInit 을 무조건 누적 병합
   (소비가 끝난 payload 가 refetchDataSource 시 재적용되어 사용자 폼 편집을 되돌린다)
❌ 소비 여부 판정을 위해 해시 계산식을 생산부에 복제
   (생산·소비 양쪽의 판정 기준이 어긋난다 — 슬롯 참조 비교를 쓴다)
❌ __g7LocalInitTracking 을 레이아웃 전환 시 리셋하지 않음
   (_local 은 비웠는데 추적 해시가 남아 새 레이아웃의 동일 payload 가 "이미 적용됨" 으로 건너뛰어진다)
```

```text
✅ 아직 관측되지 않은(unconsumed) 슬롯만 누적 병합 — mergeLocalInitSlot()
✅ 관측 시 슬롯 참조 기록 — markLocalInitConsumed(). 적용/건너뜀 여부와 무관하게 호출
✅ 레이아웃 전환으로 _local 을 리셋할 때 추적 레지스트리도 함께 초기화 — resetLocalInitTracking()
✅ _forceLocalInit 은 한쪽에만 있으면 보존, 양쪽에 있으면 최신 타임스탬프 (refetchOnMount 강제 초기화 유실 방지)
✅ 소비부는 A(setLocalDynamicState)/B(_globalSetState) 양쪽을 갱신 — 이 대칭을 깨지 않는다
```

> 이 결함은 정상 CPU 에서 간헐적이라 놓치기 쉽다. CPU 스로틀링(6배 이상)으로 commit 을 지연시켜야
> 경합 창이 결정적으로 열린다.

### 라이프사이클 (SPA 네비게이션)

SPA navigate 시 `_local` 상태는 **레이아웃 기준으로 선택적 초기화**됩니다. 레이아웃이 같은지는 레이아웃 이름과 라우트의 레이아웃 키(확장 접두 포함)로 가립니다 — 플러그인 설정처럼 이름이 같아도 확장이 다르면 다른 레이아웃입니다 (engine-v1.81.2):

| 전환 유형 | 동작 | 예시 |
| -------- | ---- | --- |
| **다른 레이아웃 전환** | `_local = {}` 완전 초기화 후 새 initLocal 적용. blocking 응답의 initLocal 은 앞 화면 `_local` 과 병합하지 않는다 (engine-v1.81.2) | 주문관리 → 배송정책, 플러그인 A 설정 → B 설정 |
| **같은 레이아웃 재진입** | 기존 `_local` 유지, undefined 키만 initLocal에서 채움 | 상품목록 → 상품수정 → 상품목록 |
| **같은 레이아웃, 다른 경로** | `_local` 은 유지(레이아웃이 init 에서 정리), 상태 소유 루트의 내부 저장소(A)만 비움 (engine-v1.79.0). blocking 응답의 initLocal 은 앞 경로의 `_local` 과 병합하지 않는다 — 수정 화면의 `id`·첨부가 등록 폼에 남지 않는다 (engine-v1.81.2). 컴포넌트는 다시 마운트하지 않는다(입력 중 칸의 포커스 유지). 새 화면 폼을 blocking initLocal 로 채우는 이동이면 받는 동안 앞 화면 내용(덮개 대상)이 흐림·입력 잠금(`inert`)이다 — 그 폼은 응답으로 통째로 바뀌므로 그사이 친 글자는 남지 않는다 (engine-v1.82.0) | 게시판 수정 → 게시판 등록, 글 수정 → 새 글 |
| **쿼리만 변경** (탭·검색·쪽 번호) | `_local`·내부 저장소 유지. 다시 받은 데이터의 initLocal 은 편집 중이어도 적용되어 폼이 서버 값으로 돌아감 — 탭마다 그 탭 구획만 저장하는 화면에서 다른 탭의 미저장 편집이 남지 않게 하는 계약. 미저장 변경이 사라진다는 안내는 레이아웃이 탭 전환 전에 확인 창으로 한다 | 환경설정 탭 전환 |
| **언어 전환** | 같은 경로로 다시 그리되 전환 직전 `_local` 을 그대로 쓰고 initLocal 을 적용하지 않음. 데이터 소스는 새 언어로 다시 받음 (engine-v1.79.0) | 작성 화면에서 언어 변경 |

```text
다른 레이아웃 전환 시 이전 _local 키가 잔존하지 않음 (완전 초기화)
✅ 같은 레이아웃 재진입 시 필터, 컬럼 설정 등 사용자 상태 보존
✅ 같은 레이아웃이라도 경로가 바뀌면 앞 화면의 폼 값이 내부 저장소를 거쳐 되살아나지 않음 — 화면에 남길 값은 레이아웃이 init 에서 직접 정한다
✅ 언어 전환은 저장하지 않은 입력을 지우지 않음. 컴포넌트 안에만 있는 저장 전 상태(업로더 대기 파일 등)는 G7Core.locale.handoff 로 넘긴다
```

### 상태 공유 메커니즘

그누보드7 템플릿 엔진은 `parentComponentContext`를 통해 레이아웃 전체에서 `_local` 상태를 공유합니다:

```text
최상위 DynamicRenderer (state 소유)
    ↓ parentComponentContext 전달
  자식 DynamicRenderer (부모 state 사용)
    ↓ parentComponentContext 전달
  손자 DynamicRenderer (부모 state 사용)
    ↓ ...
```

이 메커니즘 덕분에:

- 버튼의 `onError`에서 `setState`로 설정한 에러 데이터가
- 형제 컴포넌트인 에러 표시 영역에서도 `{{_local.errors}}`로 접근 가능

### 로컬 상태 기본 사용법

```html
<div data-if="{{_local.errors &amp;&amp; Object.keys(_local.errors).length > 0}}" class="{{_local.activeTab === 'basic' ? 'active' : ''}}" value="{{_local.searchQuery}}">본문</div>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "props": {
    "className": "{{_local.activeTab === 'basic' ? 'active' : ''}}",
    "value": "{{_local.searchQuery}}"
  },
  "if": "{{_local.errors && Object.keys(_local.errors).length > 0}}"
}
```

### setState로 로컬 상태 업데이트

```html
<on type="click">
  <set-state target="local" activeTab="settings"/>
</on>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "actions": [
    {
      "type": "click",
      "handler": "setState",
      "params": {
        "target": "local",
        "activeTab": "settings"
      }
    }
  ]
}
```

> **참고**: `target`을 생략하면 기본값으로 `"local"`이 사용됩니다.

> **빈 객체 값** (engine-v1.81.1+): 기본(deep) 병합에서 값이 빈 객체 `{}` 인 자리는 기존 값을 비운다 — `:filters="{}"` 는 앞서 고른 필터를 지운다. 비어 있지 않은 객체는 종전대로 깊은 병합이라 payload 에 없는 하위 키가 남는다(키를 줄여 쓰려면 `null` 을 먼저 쓰거나 `merge="replace"`). 이 규칙은 setState 액션에만 적용되고 `G7Core.state.setLocal`·`G7Core.state.set` 의 `{}` 는 여전히 아무것도 바꾸지 않는다.

### API 에러 처리 예시

API 호출 실패 시 에러 데이터를 `_local`에 저장하고 화면에 표시:

```html
<button data-ref="save_button">
  <on type="click">
    <api-call target="/api/users" method="POST">
      <fail>
        <set-state target="local" errors="{{response?.errors}}"/>
      </fail>
    </api-call>
  </on>
  저장
</button>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "id": "save_button",
  "type": "basic",
  "name": "Button",
  "text": "저장",
  "actions": [
    {
      "type": "click",
      "handler": "apiCall",
      "target": "/api/users",
      "params": { "method": "POST" },
      "onError": [
        {
          "handler": "setState",
          "params": {
            "target": "local",
            "errors": "{{response?.errors}}"
          }
        }
      ]
    }
  ]
}
```

에러 표시 컴포넌트:

```html
<div data-ref="validation_error" data-if="{{_local.errors &amp;&amp; Object.keys(_local.errors).length > 0}}" class="bg-red-50 border border-red-200 rounded-lg p-4">
  <ul data-each="message in Object.entries(_local.errors ?? {}).flatMap(([field, msgs]) => msgs)">
    <li>{{message}}</li>
  </ul>
</div>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "id": "validation_error",
  "type": "basic",
  "name": "Div",
  "if": "{{_local.errors && Object.keys(_local.errors).length > 0}}",
  "props": {
    "className": "bg-red-50 border border-red-200 rounded-lg p-4"
  },
  "children": [
    {
      "type": "basic",
      "name": "Ul",
      "iteration": {
        "source": "Object.entries(_local.errors ?? {}).flatMap(([field, msgs]) => msgs)",
        "item_var": "message"
      },
      "children": [
        {
          "type": "basic",
          "name": "Li",
          "text": "{{message}}"
        }
      ]
    }
  ]
}
```

### iteration 내부에서 _local 접근

반복 렌더링 내부에서도 `_local` 상태에 접근할 수 있습니다:

```json
{
  "iteration": {
    "source": "_local.items",
    "item_var": "item"
  },
  "children": [
    {
      "type": "basic",
      "name": "Div",
      "props": {
        "className": "{{_local.selectedId === item.id ? 'bg-blue-100' : 'bg-white'}}"
      },
      "text": "{{item.name}}"
    }
  ]
}
```

### _global vs _local 비교

| 항목 | `_global` | `_local` |
|------|-----------|----------|
| 범위 | 전체 애플리케이션 | 현재 레이아웃 |
| 용도 | 사이드바, 테마, 모달 | 폼 상태, 탭, 에러 |
| 접근 방식 | `{{_global.xxx}}` | `{{_local.xxx}}` |
| setState target | `"global"` | `"local"` (기본값) |
| 페이지 이동 시 | 유지 | 다른 레이아웃: 초기화 / 같은 레이아웃: 유지 |

### 사용 시점

| 사용 O | 사용 X |
|--------|--------|
| 폼 입력값 임시 저장 | 전역 UI 상태 (사이드바) |
| 탭/아코디언 상태 | 여러 페이지에서 공유할 데이터 |
| API 에러 메시지 | 영구 저장이 필요한 데이터 |
| 검색 필터 상태 | 비즈니스 로직 데이터 |

> **상세 문서**: 로컬 상태 초기화, 폼 자동 바인딩은 [state-management-forms.md](state-management-forms.md) 참조

---

## _isolated 격리된 상태

> **버전**: engine-v1.14.0+

`_isolated`는 특정 컴포넌트 영역 내에서만 유효한 격리된 상태입니다. 해당 영역의 상태 변경이 전체 레이아웃을 리렌더링하지 않아 **성능이 향상**됩니다.

### _local vs _isolated 사용 기준

| 기준 | `_local` 사용 | `_isolated` 사용 |
|------|---------------|------------------|
| **리렌더링 범위** | 전체 레이아웃 | 격리된 영역만 |
| **상태 공유** | 레이아웃 내 다른 컴포넌트와 공유 | 해당 영역 내에서만 사용 |
| **성능 최적화** | 불필요 | 빈번한 상호작용 영역 |
| **예시** | 폼 전체 데이터, 필터 설정 | 카테고리 선택, 드래그 상태 |

### 레이아웃에서 정의

`isolatedState` 속성으로 격리된 상태를 정의합니다:

```html
<div>
  <isolated-state scope-id="item-selector">
    <field name="selectedItems" :value="[]"/>
    <field name="currentStep" :value="1"/>
  </isolated-state>
</div>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "basic",
  "name": "Div",
  "isolatedState": {
    "selectedItems": [],
    "currentStep": 1
  },
  "isolatedScopeId": "item-selector",
  "children": [...]
}
```

| 속성 | 타입 | 설명 |
|------|------|------|
| `isolatedState` | `object` | 격리된 상태 초기값 |
| `isolatedScopeId` | `string` | (선택) DevTools 식별용 스코프 ID |

### 액션에서 업데이트

`setState` 핸들러에서 `target: "isolated"` 사용:

```html
<on type="click">
  <set-state target="isolated" :currentStep="2">
    <field name="selectedItems">
      <item>{{item.id}}</item>
    </field>
  </set-state>
</on>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "handler": "setState",
  "params": {
    "target": "isolated",
    "currentStep": 2,
    "selectedItems": ["{{item.id}}"]
  }
}
```

### 바인딩에서 접근

```html
<div data-if="{{_isolated.currentStep === 2}}" selected="{{_isolated.selectedItems.includes(item.id)}}">{{_isolated.selectedItems.length}}개 선택됨</div>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "text": "{{_isolated.selectedItems.length}}개 선택됨",
  "if": "{{_isolated.currentStep === 2}}",
  "props": {
    "selected": "{{_isolated.selectedItems.includes(item.id)}}"
  }
}
```

### _isolated 라이프사이클

```text
1. 생성: isolatedState 속성이 있는 컴포넌트 마운트 시
2. 업데이트: setState target:"isolated" 또는 isolatedContext.mergeState()
3. 소멸: 해당 컴포넌트 언마운트 시
4. 페이지 이동: 초기화됨
5. 모달 열기/닫기: 모달 내 isolated는 독립, 부모 isolated 유지
```

### 사용 예시: 카테고리 선택

```html
<div>
  <isolated-state>
    <field name="selectedCategories" :value="[null,null,null,null]"/>
    <field name="currentLevel" :value="0"/>
  </isolated-state>
  <div :level="0" selected="{{_isolated.selectedCategories[0]}}">
    <on type="click">
      <set-state target="isolated" selectedCategories="{{[..._isolated.selectedCategories.slice(0, 0), $event.id, null, null, null]}}" :currentLevel="1"/>
    </on>
  </div>
</div>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "basic",
  "name": "Div",
  "isolatedState": {
    "selectedCategories": [null, null, null, null],
    "currentLevel": 0
  },
  "children": [
    {
      "type": "basic",
      "name": "Div",
      "props": {
        "level": 0,
        "selected": "{{_isolated.selectedCategories[0]}}"
      },
      "actions": [
        {
          "type": "click",
          "handler": "setState",
          "params": {
            "target": "isolated",
            "selectedCategories": "{{[..._isolated.selectedCategories.slice(0, 0), $event.id, null, null, null]}}",
            "currentLevel": 1
          }
        }
      ]
    }
  ]
}
```

### _global vs _local vs _isolated 비교

| 항목 | `_global` | `_local` | `_isolated` |
|------|-----------|----------|-------------|
| 범위 | 전체 앱 | 현재 레이아웃 | 격리된 컴포넌트 |
| 용도 | 사이드바, 테마 | 폼 데이터, 필터 | 독립 UI 영역 |
| 접근 | `{{_global.xxx}}` | `{{_local.xxx}}` | `{{_isolated.xxx}}` |
| target | `"global"` | `"local"` | `"isolated"` |
| 리렌더링 | 전체 앱 | 전체 레이아웃 | 해당 영역만 |
| 페이지 이동 | 유지 | 레이아웃 전환: 초기화 / 같은 레이아웃: 유지 | 초기화 |

### 언제 _isolated를 사용할까?

| 사용 O | 사용 X |
|--------|--------|
| 카테고리/태그 선택 UI | 폼 전체 데이터 |
| 드래그 앤 드롭 상태 | 다른 컴포넌트와 공유할 상태 |
| 아코디언 열림/닫힘 | API 호출 결과 |
| 멀티 셀렉트 체크박스 | 에러 메시지 |
| 자주 변경되는 임시 상태 | 필터/정렬 설정 |

> **주의**: `target: "isolated"`는 `isolatedState` 속성이 정의된 컴포넌트 내에서만 동작합니다. 격리 스코프 외부에서 호출 시 `_local`로 폴백되며 경고 로그가 출력됩니다.

---

## 주의사항

### 권장 사항 (DO)

| 항목 | 설명 |
|------|------|
| ✅ UI 상태 관리 전용 | 전역 상태는 UI 상태 관리에만 사용 |
| ✅ 비즈니스 로직은 API | 비즈니스 로직은 API에서 처리 |
| ✅ target 명확히 지정 | `"global"` 사용 시 `_global.속성`으로 접근 |
| ✅ 표현식은 DataBindingEngine | payload 표현식은 DataBindingEngine이 평가 |
| ✅ 자동 재렌더링 활용 | 상태 변경 시 자동 재렌더링 |

### 주의 사항 (CAUTION)

| 항목 | 설명 |
|------|------|
| 캐싱 안 됨 | 전역 상태는 캐싱되지 않음 (항상 최신 값) |
| 과도한 사용 지양 | 너무 많은 전역 상태는 성능에 영향 |
| 컴포넌트 로컬 우선 | 가능하면 컴포넌트 로컬 상태 사용 |
| 영향 범위 인지 | 전역 상태는 모든 컴포넌트에 영향 |

### 언제 전역 상태를 사용할까?

| 사용 O | 사용 X |
|--------|--------|
| 사이드바 열림/닫힘 | 폼 입력값 |
| 다크모드 상태 | 단일 컴포넌트 토글 |
| 전역 로딩 표시 | API 응답 데이터 |
| 모달 열림 상태 | 비즈니스 로직 상태 |

---

## 관련 문서

- [폼 자동 바인딩 및 setState](state-management-forms.md) - FormContext, 깊은 병합, payload 표현식
- [고급 상태 관리](state-management-advanced.md) - 예약 상태, G7Core.state API, 사용 사례
- [g7core-api.md](g7core-api.md) - G7Core 전역 API 레퍼런스
- [components.md](components.md) - 컴포넌트 개발 규칙
- [data-binding.md](data-binding.md) - 데이터 바인딩 문법
- [layout-json.md](layout-json.md) - 레이아웃 JSON 스키마 (모달 시스템 포함)
- [responsive-layout.md](responsive-layout.md) - 반응형 레이아웃 (전역 상태 활용)
