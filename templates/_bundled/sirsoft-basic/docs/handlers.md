# Basic — 핸들러

> 템플릿 전용 핸들러와 부트스트랩 · 진입점: [AGENTS.md](../AGENTS.md)

## 템플릿 전용 핸들러

<!-- @generated:handlers START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
핸들러 46개 (정의: `src/handlers/index.ts`).

| 핸들러 | 레이아웃에서 부르는 이름 |
|---|---|
| `addSelectedItemIfComplete` | `sirsoft-basic.addSelectedItemIfComplete` |
| `updateSelectedItemQuantity` | `sirsoft-basic.updateSelectedItemQuantity` |
| `removeSelectedItem` | `sirsoft-basic.removeSelectedItem` |
| `updateNoOptionQuantity` | `sirsoft-basic.updateNoOptionQuantity` |
| `setNoOptionAdditionalOption` | `sirsoft-basic.setNoOptionAdditionalOption` |
| `setBlockAdditionalOption` | `sirsoft-basic.setBlockAdditionalOption` |
| `quickAddToCart` | `sirsoft-basic.quickAddToCart` |
| `openQuickOption` | `sirsoft-basic.openQuickOption` |
| `toggleWishlistQuick` | `sirsoft-basic.toggleWishlistQuick` |
| `getDisplayPrice` | `sirsoft-basic.getDisplayPrice` |
| `formatCurrency` | `sirsoft-basic.formatCurrency` |
| `getCurrencySymbol` | `sirsoft-basic.getCurrencySymbol` |
| `loadPreferredCurrency` | `sirsoft-basic.loadPreferredCurrency` |
| `savePreferredCurrency` | `sirsoft-basic.savePreferredCurrency` |
| `setTheme` | (템플릿 전용 — 네임스페이스 없음) |
| `initTheme` | (템플릿 전용 — 네임스페이스 없음) |
| `redirectToLoginWithReturn` | (템플릿 전용 — 네임스페이스 없음) |
| `downloadAttachment` | (템플릿 전용 — 네임스페이스 없음) |
| `markLocalOnce` | `sirsoft-basic.markLocalOnce` |
| `scrollToLocationHash` | `sirsoft-basic.scrollToLocationHash` |
| `printPage` | `sirsoft-basic.printPage` |
| `rememberIdentityClaim` | `sirsoft-basic.rememberIdentityClaim` |
| `restoreIdentityTarget` | `sirsoft-basic.restoreIdentityTarget` |
| `stashIdentityTarget` | `sirsoft-basic.stashIdentityTarget` |
| `toggleCartItemSelection` | (템플릿 전용 — 네임스페이스 없음) |
| `selectAllCartItems` | (템플릿 전용 — 네임스페이스 없음) |
| `setCartOption` | (템플릿 전용 — 네임스페이스 없음) |
| `openCartDeleteModal` | (템플릿 전용 — 네임스페이스 없음) |
| `openCartOptionModal` | (템플릿 전용 — 네임스페이스 없음) |
| `recalculateCart` | (템플릿 전용 — 네임스페이스 없음) |
| `findMatchingOption` | (템플릿 전용 — 네임스페이스 없음) |
| `initCartOptionSelection` | (템플릿 전용 — 네임스페이스 없음) |
| `initCartKey` | (템플릿 전용 — 네임스페이스 없음) |
| `ensureCartKey` | (템플릿 전용 — 네임스페이스 없음) |
| `getCartKey` | (템플릿 전용 — 네임스페이스 없음) |
| `clearCartKey` | (템플릿 전용 — 네임스페이스 없음) |
| `regenerateCartKey` | (템플릿 전용 — 네임스페이스 없음) |
| `saveToStorage` | (템플릿 전용 — 네임스페이스 없음) |
| `loadFromStorage` | (템플릿 전용 — 네임스페이스 없음) |
| `initGuestOrderToken` | (템플릿 전용 — 네임스페이스 없음) |
| `saveGuestOrderToken` | (템플릿 전용 — 네임스페이스 없음) |
| `clearGuestOrderToken` | (템플릿 전용 — 네임스페이스 없음) |
| `clearGuestTokenOnEntry` | (템플릿 전용 — 네임스페이스 없음) |
| `initSecretViewToken` | (템플릿 전용 — 네임스페이스 없음) |
| `saveSecretViewToken` | (템플릿 전용 — 네임스페이스 없음) |
| `clearSecretViewToken` | (템플릿 전용 — 네임스페이스 없음) |
<!-- @generated:handlers END -->

<!-- @intent START -->
37개가 **두 종류로 갈립니다** — 네임스페이스를 붙여 등록한 12개(`sirsoft-basic.*`)와 붙이지
않은 25개. 레이아웃에서 부를 때 전자는 전체 이름을 그대로 써야 하고, 후자는 이름만 씁니다.

| 무리 | 예 | 무엇을 하는가 |
|---|---|---|
| 상품 옵션 (`sirsoft-basic.*` 5) | `addSelectedItemIfComplete` · `updateSelectedItemQuantity` · `removeSelectedItem` · `updateNoOptionQuantity` · `setBlockAdditionalOption` | 상품 상세에서 옵션 조합이 완성될 때마다 선택 목록을 갱신 |
| 통화 (`sirsoft-basic.*` 5) | `getDisplayPrice` · `formatCurrency` · `getCurrencySymbol` · `loadPreferredCurrency` · `savePreferredCurrency` | 표시 통화 전환과 금액 포맷 |
| 테마 2 | `setTheme` · `initTheme` | 다크/라이트 전환 (관리자 템플릿과 **같은 localStorage 키**를 공유) |
| 장바구니 8 | `toggleCartItemSelection` · `setCartOption` · `recalculateCart` · `findMatchingOption` 등 | 선택·옵션 변경·재계산 |
| 저장소 6 | `initCartKey` · `getCartKey` · `saveToStorage` 등 | 비회원 장바구니 키 관리(localStorage + API 발급) |
| 비회원 주문 4 | `initGuestOrderToken` · `saveGuestOrderToken` · `clearGuestOrderToken` · `clearGuestTokenOnEntry` | 비회원 주문 조회 토큰 보관·폐기 |
| 비밀글 열람 3 | `initSecretViewToken` · `saveSecretViewToken` · `clearSecretViewToken` | 비밀번호로 연 비밀글의 열람 토큰을 탭 세션에 보관·복원·폐기 |
| 기타 2 | `redirectToLoginWithReturn` · `downloadAttachment` | 로그인 후 원래 자리 복귀, 첨부 내려받기 |
| 가드 (`sirsoft-basic.*` 1) | `markLocalOnce` | 데이터소스 onSuccess 를 화면 진입마다 한 번만 돌게 한다 |

**`sirsoft-basic.markLocalOnce` 는 데이터소스 onSuccess 전용 가드입니다.** onSuccess 컨텍스트에는
`response` 만 실리고 `_local` 이 없어, 레이아웃 표현식으로는 「이미 했는가」 를 판정할 수 없습니다.
이 핸들러가 **현재** 로컬 상태를 읽어 `params.key` 플래그가 참이 아니면 참으로 세우고 `true` 를,
이미 참이면 `false` 를 돌려주므로 같은 sequence 의 다음 액션에서 `{{$prev === true}}` 로 받습니다.
주문서의 기본 배송지 채움이 이 가드를 씁니다 — 배송지 관리 창이 목록을 다시 받을 때마다 채움이 돌면
구매자가 고른 배송지를 기본 배송지로 덮습니다. 플래그는 레이아웃 initLocal 이 진입마다 `false` 로 세웁니다.

**비회원 토큰 4종이 이 템플릿에서 가장 조심스러운 자리입니다.** 그 토큰이 곧 신원이므로
(서버측 `VerifyGuestOrderToken` 이 그것만 보고 주문을 엽니다), 브라우저에 남아 있으면 다음
사용자가 남의 주문을 열 수 있습니다. `clearGuestTokenOnEntry` 가 진입 시점에 정리하는 것이
그 방어입니다.

**비밀글 열람 토큰 3종도 같은 이유로 탭 세션(sessionStorage)에만 둡니다.** 비밀번호로 비밀글을
연 사실은 서버가 토큰 하나에 글별로 기록하고, 화면은 그 토큰을 `X-Board-Secret-View-Token` 헤더로
싣습니다. 메모리에만 두면 답변 링크(전체 이동)·새로고침에서 사라져 같은 스레드의 답변이 다시 잠기고,
localStorage 에 두면 탭을 닫아도 남습니다. 로그인·로그아웃 경계에서는 인증 경계 정리
(`authBoundaryStorage`)가 함께 지웁니다 — 서버가 토큰을 발급한 신원에 묶기 때문입니다.

`setLocale` 은 이 템플릿의 핸들러가 아닙니다 — 엔진(`ActionDispatcher`) 빌트인이라 등록이
필요 없습니다.

### 핸들러 시그니처는 `(action, context)` 입니다

엔진은 등록된 핸들러를 `handler(action, context)` 로 부르고, 레이아웃이 선언한 값은
`action.params` 에 해석되어 들어옵니다. 첫 인자를 params 로 받는 형태로 작성하면 레이아웃이
넘긴 값이 전부 `undefined` 가 되는데, 오류가 나지 않아 드러나지 않습니다. 타입 정의는
`src/types/index.ts` 의 `HandlerFunction` · `TemplateActionDefinition` 이 정본입니다.

상태 조회·설정 API 는 컨텍스트가 아니라 전역 `G7Core` 가 제공합니다:

| 하는 일 | 쓰는 것 |
|---|---|
| 전역 상태 읽기/쓰기 | `G7Core.state.get()` / `G7Core.state.set()` |
| 로컬(`_local`) 상태 읽기/쓰기 | `G7Core.state.getLocal()` / `G7Core.state.setLocal()` |
| 현재 사용자 | `AuthManager.getInstance().getUser()` |

`context.setState(updates)` 는 **객체 하나**를 받습니다. 스코프 인자를 앞에 두는
`setState('global', {...})` 형태로 부르면 문자열 `'global'` 이 로컬 상태에 전개되어,
오류 없이 상태만 오염됩니다.
<!-- @intent END -->

## 부트스트랩

<!-- @generated:frontend-entry START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 항목 | 값 |
|---|---|
| 엔트리 파일 | `src/index.ts` |
| 전역 객체 | `window.G7TemplateHandlers` |
| 재등록 진입점 | `initTemplate()` |

템플릿 핸들러는 `window.G7TemplateHandlers` 맵으로 노출되어, 로케일 전환 시 코어가 그 맵을 다시 등록합니다.
<!-- @generated:frontend-entry END -->

<!-- @intent START -->
전역 객체가 **미노출**입니다. 모듈·플러그인은 `window.__[Name].initModule/initPlugin` 을 고정
이름으로 노출해야 하지만(로케일 전환 후 코어가 그것을 다시 부릅니다), 템플릿은 코어가 부트스트랩
경로를 직접 알고 있어 전역 노출이 필요하지 않습니다.

`initTemplate()` 이 그 진입점이며 모듈 로드 시점에 스스로 실행됩니다. 하는 일이 셋입니다:

1. **핸들러 등록** — `handlerMap` 전량을 `ActionDispatcher` 에 올립니다. 개별 등록이 아니라
   맵을 순회하므로, 핸들러를 추가할 때 등록 코드를 함께 고칠 필요가 없습니다.
2. **IDV launcher 등록** — `window.G7Core.identity.setLauncher()` 로 본인인증 화면을 여는
   방법을 코어에 알립니다. 이것이 없으면 428 응답을 받은 화면이 인증 창을 띄우지 못합니다.
   모달을 쓸 수 없어 `/identity/challenge` 화면으로 폴백할 때는 `return_url` 에 현재 경로+쿼리만
   넘깁니다(절대 주소·해시 제외) — 챌린지 레이아웃이 읽는 이름이 `return_url` 입니다.
   challenge 요청에는 428 이 알려 준 `policy_key` 를 함께 실어 서버가 운영자의 정책별 문구를 고르게 합니다.
   지금 화면 경로(`return_path`, 같은 출처 경로+쿼리 — 해시·지난 왕복의 `verification_token`·`social_reauth`·`social_error` 제외)도
   싣습니다 — 서버가 외부 화면을 거치는 수단(회사 계정·소셜 다시 로그인)을 고르면 확인 뒤 이 화면으로 돌아옵니다.
   **링크 방식**(비밀번호 재설정 목적)은 확인을 메일 링크가 하므로(다른 기기일 수 있음), 시작 응답의 일회용
   `claim_secret` 으로 3초마다 `POST /api/identity/challenges/{id}/claim` 을 물어 토큰을 받으면 원래 요청을
   이어 갑니다. 비밀값은 처리기 모듈 안에만 두고 전역 상태에 쓰지 않습니다 — 인증 창의 [다시 보내기]가 받은 새 건의
   비밀값은 `sirsoft-basic.rememberIdentityClaim` 핸들러로 넘깁니다. 메일 링크(`/identity/verify?challenge=…&token=…`)는 `auth/identity_verify` 착지 화면이 받아
   확인만 하고 결과를 알립니다.
3. **iOS 판정 보정** — 서버 UA 판정이 놓치는 iPadOS(데스크탑 UA)를 클라이언트 신호로 바로잡아
   `appConfig.isIos` 에 반영합니다. 체크아웃의 애플페이 노출이 이 값을 봅니다.

**`ActionDispatcher` 가용을 기다리는 재시도 루프**(100ms × 최대 50회)가 들어 있습니다.
`window.load` 이후에 시작하며, 그 안에서 세 작업이 함께 일어납니다.

**다른 템플릿 페이지에 실렸을 때는 아무것도 등록하지 않습니다.** 관리자 > 템플릿 관리의 레이아웃 편집기는
관리자 템플릿이 떠 있는 페이지에 이 번들을 함께 싣습니다(캔버스 컴포넌트와 편집기 위젯용). 그때 위 세 작업과
`window.G7TemplateHandlers` 노출이 돌면 관리자 템플릿의 같은 이름 핸들러(`setTheme`·`initTheme`·
`downloadAttachment`)와 본인인증 launcher 를 이 템플릿 것으로 덮습니다 — 관리자 화면의 테마 선택 표시·
POST 다운로드·본인인증 창이 달라지고, 엔진은 핸들러 소유권 경고를 냅니다. 그래서 `initTemplate()` 과 맵
노출은 페이지 루트 `#app[data-template-id]` 가 이 템플릿일 때만(표식이 없으면 종전대로) 동작합니다
(`src/support/pageTemplate.ts`). 편집기 캔버스는 격리 dispatcher 를 쓰므로 이 등록이 필요 없습니다.

레이아웃 편집기 위젯 등록만은 **이 함수 밖**에서 모듈 로드 즉시 실행됩니다. 편집기 URL 을 직접
하드로드한 경로에서는 `window.load` 게이트를 기다리면 등록이 편집기 셸 마운트보다 늦어 위젯이
누락되기 때문입니다("Unsupported control"). 진입 경로와 무관하게 결정적이어야 하는 등록은 이
자리에 둡니다.

이 템플릿은 `AuthManager.updateConfig()` 를 부르지 않습니다 — 코어 기본값을 그대로 씁니다.
호출이 필요해지면 **템플릿 부트스트랩에서만** 하고(모듈·플러그인에서 부르면 안 됩니다),
`loginPath` 는 `/` 로 시작하는 동일 origin 경로여야 합니다. `//` 로 시작하거나 외부 origin 을
주면 open redirect 가 됩니다.
<!-- @intent END -->

## 이관 원문 상세

> 아래는 코어 `docs/frontend/templates/sirsoft-basic/handlers.md` 에 있던 원문을 이 문서로 옮긴 것입니다. 이관 시점 그대로
> 보존하되, **코드가 SSoT 인 값과 어긋나는 부분에는 정정 주석**을 달았습니다.

### sirsoft-basic 핸들러

> **템플릿 식별자**: `sirsoft-basic` (type: user)
> **관련 문서**: [액션 핸들러 개요](../../../../docs/frontend/actions-handlers.md) | [컴포넌트](components.md) | [레이아웃](layouts.md)

---

### TL;DR (5초 요약)

```text
1. setTheme/initTheme: 다크/라이트 모드 전환 (admin과 동일 키 공유)
2. 장바구니 6종: 선택/옵션/삭제/재계산 핸들러
3. 상품 옵션 2종: 옵션 완료 시 자동 추가/수량 변경
4. 다중 통화 5종: 가격 표시/포맷/통화 기호/선호 통화 로드/저장
5. 스토리지 6종: 비회원 장바구니 키 관리 (localStorage + API 발급)
```

---

### 목차

1. [테마 핸들러](#테마-핸들러)
2. [장바구니 핸들러](#장바구니-핸들러)
3. [장바구니 옵션 변경 핸들러](#장바구니-옵션-변경-핸들러)
4. [상품 옵션 핸들러](#상품-옵션-핸들러)
5. [다중 통화 핸들러](#다중-통화-핸들러)
6. [스토리지 핸들러](#스토리지-핸들러)
7. [핸들러 등록 맵](#핸들러-등록-맵)

---

### 테마 핸들러

**소스**: `src/handlers/setThemeHandler.ts`

sirsoft-admin_basic과 동일한 localStorage 키(`g7_color_scheme`)를 사용하여 테마 설정을 공유합니다.

#### setTheme

테마 값은 액션 **top-level `target`** 으로 넘깁니다. 핸들러는 `params` 를 읽지 않으므로
`params.theme` 으로 넘기면 콘솔 경고 한 줄만 남기고 아무 것도 하지 않습니다.

```html
<on type="click">
  <action handler="setTheme" target="dark"/>
</on>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "click",
  "handler": "setTheme",
  "target": "dark"
}
```

| 위치 | 타입 | 필수 | 설명 |
|------|------|------|------|
| `target` | string | ✅ | `"light"`, `"dark"`, `"auto"` (시스템 설정 따름) |

#### initTheme

앱 시작 시 `init_actions`에서 호출합니다. `target` 은 선택이며, 유효한 테마 값이면 그 값을,
없거나 유효하지 않으면 localStorage 저장값(없으면 `auto`)을 적용합니다.

```html
<init>
  <action handler="initTheme"/>
</init>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "init_actions": [
    { "handler": "initTheme" }
  ]
}
```

---

### 장바구니 핸들러

**소스**: `src/handlers/cartHandlers.ts`

장바구니 페이지에서 상품 선택, 옵션 변경, 삭제 등을 처리합니다.

#### toggleCartItemSelection

장바구니 아이템 선택/해제를 토글합니다.

```html
<on type="click">
  <action handler="toggleCartItemSelection" itemId="{{item.id}}"/>
</on>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "handler": "toggleCartItemSelection",
  "params": {
    "itemId": "{{item.id}}"
  }
}
```

#### selectAllCartItems

모든 장바구니 아이템을 선택/해제합니다.

```html
<on type="click">
  <action handler="selectAllCartItems" :selected="true"/>
</on>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "handler": "selectAllCartItems",
  "params": {
    "selected": true
  }
}
```

#### setCartOption

장바구니 아이템의 옵션을 변경합니다.

```html
<on type="click">
  <action handler="setCartOption" itemId="{{item.id}}" optionId="{{selectedOption.id}}"/>
</on>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "handler": "setCartOption",
  "params": {
    "itemId": "{{item.id}}",
    "optionId": "{{selectedOption.id}}"
  }
}
```

#### openCartDeleteModal

장바구니 삭제 확인 모달을 엽니다.

```html
<on type="click">
  <action handler="openCartDeleteModal" itemId="{{item.id}}"/>
</on>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "handler": "openCartDeleteModal",
  "params": {
    "itemId": "{{item.id}}"
  }
}
```

#### openCartOptionModal

장바구니 옵션 변경 모달을 엽니다.

```html
<on type="click">
  <action handler="openCartOptionModal" itemId="{{item.id}}"/>
</on>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "handler": "openCartOptionModal",
  "params": {
    "itemId": "{{item.id}}"
  }
}
```

#### recalculateCart

장바구니 합계를 재계산합니다.

```html
<on type="click">
  <action handler="recalculateCart"/>
</on>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "handler": "recalculateCart"
}
```

#### 장바구니 핸들러 요약

| 핸들러 | params | 설명 |
|--------|--------|------|
| `toggleCartItemSelection` | `{ itemId }` | 아이템 선택 토글 |
| `selectAllCartItems` | `{ selected }` | 전체 선택/해제 |
| `setCartOption` | `{ itemId, optionId }` | 옵션 변경 |
| `openCartDeleteModal` | `{ itemId }` | 삭제 모달 열기 |
| `openCartOptionModal` | `{ itemId }` | 옵션 변경 모달 열기 |
| `recalculateCart` | 없음 | 합계 재계산 |

---

### 장바구니 옵션 변경 핸들러

**소스**: `src/handlers/cartOptionChange.ts`

장바구니 옵션 변경 모달에서 옵션 선택 및 매칭을 처리합니다.

#### findMatchingOption

선택한 옵션 값들로 매칭되는 상품 옵션을 찾습니다.

```html
<on type="click">
  <action handler="findMatchingOption" options="{{_local.options}}" selection="{{_local.optionSelection}}"/>
</on>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "handler": "findMatchingOption",
  "params": {
    "options": "{{_local.options}}",
    "selection": "{{_local.optionSelection}}"
  }
}
```

#### initCartOptionSelection

옵션 변경 모달 초기화 시 현재 선택된 옵션을 설정합니다.

```html
<on type="click">
  <action handler="initCartOptionSelection" currentOption="{{item.option}}"/>
</on>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "handler": "initCartOptionSelection",
  "params": {
    "currentOption": "{{item.option}}"
  }
}
```

---

### 상품 옵션 핸들러

**소스**: `src/handlers/productOptions.ts`

상품 상세 페이지에서 옵션 선택 및 수량 변경을 처리합니다.

#### addSelectedItemIfComplete (sirsoft-basic.addSelectedItemIfComplete)

모든 옵션 그룹 선택 완료 시 선택 아이템 목록에 자동 추가합니다.

줄을 담거나(같은 조합·맞는 옵션 없음으로 거절해도) 옵션 선택 `currentSelection` 을 **null 로 먼저 지우고 `{}` 로** 비웁니다.
engine-v1.81.2 이전 엔진은 커스텀 핸들러의 쓰기를 `setLocal` 로 승격한 뒤 렌더러 상태에 깊게 다시 병합해, `{}` 한 번으로는
앞 선택이 화면에 남았습니다 — 그러면 다음에 윗칸만 골라도 옛 아랫칸 값과 합쳐져 줄이 저절로 담겼고, 담긴 줄의
수량·삭제·추가옵션을 바꾸면 `getLocal()` 의 옵션 선택까지 앞 선택으로 되살아났습니다(7.1.1). engine-v1.81.2 부터는 엔진이
shallow 쓰기를 그대로 지켜 `{}` 한 번으로 비워집니다. null 선행은 이전 엔진과의 호환과 이중 안전장치로 남겨 둡니다.

```html
<on type="click">
  <action handler="sirsoft-basic.addSelectedItemIfComplete" newGroupName="{{groupName}}" newValue="{{selectedValue}}" optionGroups="{{product?.data?.option_groups}}" options="{{product?.data?.options}}"/>
</on>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "handler": "sirsoft-basic.addSelectedItemIfComplete",
  "params": {
    "newGroupName": "{{groupName}}",
    "newValue": "{{selectedValue}}",
    "optionGroups": "{{product?.data?.option_groups}}",
    "options": "{{product?.data?.options}}"
  }
}
```

#### updateSelectedItemQuantity (sirsoft-basic.updateSelectedItemQuantity)

선택된 아이템의 수량을 변경합니다.

```html
<on type="click">
  <action handler="sirsoft-basic.updateSelectedItemQuantity" optionId="{{option.id}}" quantity="{{newQuantity}}"/>
</on>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "handler": "sirsoft-basic.updateSelectedItemQuantity",
  "params": {
    "optionId": "{{option.id}}",
    "quantity": "{{newQuantity}}"
  }
}
```

---

### 다중 통화 핸들러

#### getDisplayPrice (sirsoft-basic.getDisplayPrice)

**소스**: `src/handlers/getDisplayPrice.ts`

사용자 선호 통화에 맞는 가격을 반환합니다.

```html
<on type="click">
  <action handler="sirsoft-basic.getDisplayPrice" product="{{product.data}}" priceField="selling_price"/>
</on>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "handler": "sirsoft-basic.getDisplayPrice",
  "params": {
    "product": "{{product.data}}",
    "priceField": "selling_price"
  }
}
```

| 필드 | 타입 | 필수 | 설명 |
|------|------|------|------|
| `product` | object | ✅ | 상품 객체 |
| `priceField` | string | ✅ | `"selling_price"` 또는 `"list_price"` |
| `currencyCode` | string | ❌ | 통화 코드 (미지정 시 전역 설정 사용) |

#### formatCurrency (sirsoft-basic.formatCurrency)

**소스**: `src/handlers/formatCurrency.ts`

숫자 값을 통화 형식 문자열로 변환합니다.

```html
<on type="click">
  <action handler="sirsoft-basic.formatCurrency" :value="10000" currencyCode="KRW"/>
</on>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "handler": "sirsoft-basic.formatCurrency",
  "params": {
    "value": 10000,
    "currencyCode": "KRW"
  }
}
```

| 필드 | 타입 | 필수 | 설명 |
|------|------|------|------|
| `value` | number | ✅ | 포맷팅할 숫자 값 |
| `currencyCode` | string | ❌ | 통화 코드 (미지정 시 표시 통화 → 기본 통화 순) |
| `locale` | string | ❌ | 로케일 (미지정 시 브라우저 로케일) |

원화(KRW·₩)는 보는 언어의 접두·접미를 이커머스 번역 키 `sirsoft-ecommerce.currency.krw_prefix`·`krw_suffix` 에서 읽어
붙인다 — ko 「10,000원」·en 「₩10,000」·ja 「10,000ウォン」. 서버 금액 표기(`*_formatted`)와 같은 규칙이라 한 화면에서
섞이지 않는다. 번역을 읽지 못하면 종전 표기(금액 뒤 「원」)로 돌아간다. 레이아웃 표현식에서 원화 금액을 직접 이어 붙일
때도 `$t('sirsoft-ecommerce.currency.krw_prefix') + 금액 + $t('sirsoft-ecommerce.currency.krw_suffix')` 로 적고 고정 「원」을 쓰지 않는다.

통화 표기는 **쇼핑몰 설정**(`language_currency.currencies`)의 기호와 소수 자릿수를 따릅니다.
고정 통화표를 두지 않으므로 운영자가 추가한 통화도 그대로 표기됩니다.

#### getCurrencySymbol (sirsoft-basic.getCurrencySymbol)

통화 기호를 반환합니다.

#### loadPreferredCurrency (sirsoft-basic.loadPreferredCurrency)

**소스**: `src/handlers/loadPreferredCurrency.ts`

localStorage에서 선호 통화를 로드하여 전역 상태(`_global.preferredCurrency`)에 설정합니다.

```html
<init>
  <action handler="sirsoft-basic.loadPreferredCurrency" defaultCurrency="KRW"/>
</init>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "init_actions": [
    {
      "handler": "sirsoft-basic.loadPreferredCurrency",
      "params": { "defaultCurrency": "KRW" }
    }
  ]
}
```

#### savePreferredCurrency (sirsoft-basic.savePreferredCurrency)

선호 통화를 localStorage에 저장합니다.

```html
<on type="click">
  <action handler="sirsoft-basic.savePreferredCurrency" currencyCode="{{selectedCurrency}}"/>
</on>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "handler": "sirsoft-basic.savePreferredCurrency",
  "params": {
    "currencyCode": "{{selectedCurrency}}"
  }
}
```

---

### 스토리지 핸들러

**소스**: `src/handlers/storageHandlers.ts`

비로그인 사용자의 장바구니 키 등 클라이언트 스토리지를 관리합니다.

**인증 경계 정리**(`src/handlers/authBoundaryStorage.ts`, 핸들러가 아니라 템플릿 초기화가 설치): 로그아웃(인증 → 비인증)이면
장바구니 키와 비회원 주문 조회 토큰을 지우고, 실제 로그인(코어 `login` 이벤트 — 로그인 폼·2단계 인증 완료)이면 비회원 토큰을
지우고 장바구니 키를 새로 발급합니다. 부팅 시 인증 복원(새로고침)은 로그인이 아니므로 키를 다시 받지 않습니다 — 템플릿
초기화가 부팅 인증 확인보다 먼저 설치될 수 있어 `authStateChange` 에 재발급을 걸면 새로고침마다 키가 바뀝니다.

#### initCartKey

장바구니 키를 초기화합니다. localStorage에 있으면 로드, 없으면 API를 통해 발급합니다.

발급 응답은 올 때까지 기다린다(대기 상한 없음, 설계 확정 2026-11-10). 저장된 키가 없고 쇼핑몰 모듈이 켜져 있으면 발급 요청은 템플릿 번들이 실릴 때(`prefetchCartKey()`, `src/index.ts`) 먼저 시작되고, 이 핸들러는 새 요청 없이 그 결과를 기다려 저장한다 — 레이아웃 요청과 겹쳐 첫 화면 전 PHP 왕복 한 단계가 줄어든다. 미리 시작한 발급이 실패하면 이 핸들러가 종전처럼 다시 발급하고, 그것도 실패하면 키 없이 끝나 담기·바로 구매의 `ensureCartKey` 가 다시 요청한다. 미리 시작한 결과는 한 번만 쓴다(키를 지운 뒤 다시 부르면 새로 발급). 다른 템플릿 페이지(레이아웃 편집기)에 실린 번들은 미리 발급하지 않는다.

```html
<init>
  <action handler="initCartKey"/>
</init>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "init_actions": [
    { "handler": "initCartKey" }
  ]
}
```

#### getCartKey / clearCartKey / regenerateCartKey

```html
<on type="click">
  <action handler="getCartKey"/>
</on>
<on type="click">
  <action handler="clearCartKey"/>
</on>
<on type="click">
  <action handler="regenerateCartKey"/>
</on>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{ "handler": "getCartKey" }
{ "handler": "clearCartKey" }
{ "handler": "regenerateCartKey" }
```

#### saveToStorage / loadFromStorage

범용 localStorage 저장/로드 핸들러입니다.

```html
<on type="click">
  <action handler="saveToStorage" key="g7_some_setting" value="{{_local.settingValue}}"/>
</on>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "handler": "saveToStorage",
  "params": {
    "key": "g7_some_setting",
    "value": "{{_local.settingValue}}"
  }
}
```

```html
<on type="click">
  <action handler="loadFromStorage" key="g7_some_setting" stateKey="savedSetting"/>
</on>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "handler": "loadFromStorage",
  "params": {
    "key": "g7_some_setting",
    "stateKey": "savedSetting"
  }
}
```

#### 스토리지 핸들러 요약

| 핸들러 | params | 설명 |
|--------|--------|------|
| `initCartKey` | 없음 | 장바구니 키 초기화 (localStorage + API) |
| `getCartKey` | 없음 | 현재 장바구니 키 반환 |
| `clearCartKey` | 없음 | 장바구니 키 삭제 |
| `regenerateCartKey` | 없음 | 장바구니 키 재발급 |
| `saveToStorage` | `{ key, value }` | localStorage 저장 |
| `loadFromStorage` | `{ key, stateKey }` | localStorage 로드 → 상태에 설정 |

---

### 핸들러 등록 맵

> **정정**: 아래 표는 이관 시점 값(23개)입니다. 코드 실측은 **32개**이며 위 「템플릿 전용
> 핸들러」 블록이 SSoT 입니다. 아래 표에 없는 9개는
> `sirsoft-basic.removeSelectedItem` · `sirsoft-basic.updateNoOptionQuantity` ·
> `sirsoft-basic.setBlockAdditionalOption` · `redirectToLoginWithReturn` ·
> `downloadAttachment` · `initGuestOrderToken` · `saveGuestOrderToken` ·
> `clearGuestOrderToken` · `clearGuestTokenOnEntry` 입니다.

**소스**: `src/handlers/index.ts`

| 등록 키 | 소스 파일 | 설명 |
|---------|----------|------|
| `setTheme` | setThemeHandler.ts | 테마 변경 |
| `initTheme` | setThemeHandler.ts | 테마 초기화 |
| `toggleCartItemSelection` | cartHandlers.ts | 장바구니 아이템 선택 |
| `selectAllCartItems` | cartHandlers.ts | 장바구니 전체 선택 |
| `setCartOption` | cartHandlers.ts | 장바구니 옵션 변경 |
| `openCartDeleteModal` | cartHandlers.ts | 삭제 모달 열기 |
| `openCartOptionModal` | cartHandlers.ts | 옵션 모달 열기 |
| `recalculateCart` | cartHandlers.ts | 장바구니 재계산 |
| `findMatchingOption` | cartOptionChange.ts | 매칭 옵션 검색 |
| `initCartOptionSelection` | cartOptionChange.ts | 옵션 선택 초기화 |
| `sirsoft-basic.addSelectedItemIfComplete` | productOptions.ts | 옵션 완료 시 자동 추가 |
| `sirsoft-basic.updateSelectedItemQuantity` | productOptions.ts | 수량 변경 |
| `sirsoft-basic.getDisplayPrice` | getDisplayPrice.ts | 통화별 가격 표시 |
| `sirsoft-basic.formatCurrency` | formatCurrency.ts | 통화 포맷팅 |
| `sirsoft-basic.getCurrencySymbol` | formatCurrency.ts | 통화 기호 |
| `sirsoft-basic.loadPreferredCurrency` | loadPreferredCurrency.ts | 선호 통화 로드 |
| `sirsoft-basic.savePreferredCurrency` | loadPreferredCurrency.ts | 선호 통화 저장 |
| `initCartKey` | storageHandlers.ts | 장바구니 키 초기화 |
| `getCartKey` | storageHandlers.ts | 장바구니 키 조회 |
| `clearCartKey` | storageHandlers.ts | 장바구니 키 삭제 |
| `regenerateCartKey` | storageHandlers.ts | 장바구니 키 재발급 |
| `saveToStorage` | storageHandlers.ts | localStorage 저장 |
| `loadFromStorage` | storageHandlers.ts | localStorage 로드 |

---

### 주의사항

```text
이 핸들러들은 sirsoft-basic 템플릿에서만 등록됨
sirsoft-basic. 접두사 핸들러는 풀네임으로 호출해야 함
setLocale은 엔진 레벨(ActionDispatcher) 빌트인 — 별도 등록 불필요
✅ 범용 핸들러(navigate, apiCall, setState 등)는 actions-handlers.md 참조
```

---

### 관련 문서

- [액션 핸들러 개요](../../../../docs/frontend/actions-handlers.md)
- [sirsoft-basic 컴포넌트](components.md)
- [sirsoft-basic 레이아웃](layouts.md)
- [sirsoft-admin_basic 핸들러](../../sirsoft-admin_basic/docs/handlers.md)
