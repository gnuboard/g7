# 보안 및 검증

> 이 문서는 그누보드7 프론트엔드 템플릿 시스템의 보안 및 검증 규칙을 설명합니다.
> 전체 보안 아키텍처 및 공격 방어 전략은 [SECURITY.md](../SECURITY.md) 참조.

---

## TL;DR (5초 요약)

```text
1. 레이아웃 JSON: FormRequest + Custom Rule 10종 검증 (서버 사전 차단)
2. XSS 방지: React 자동 이스케이프 + dangerouslySetInnerHTML 금지 + HtmlContent만 허용
3. 표현식 보안: Optional Chaining + fallback 필수 ({{value ?? ''}})
4. 상태/설정 노출: _global에 민감정보 금지 + FiltersFrontendSchema로 G7Config 최소화
5. 인증: Bearer 토큰 전용 + 401 자동 갱신 + 로그아웃 상태 정리
6. 에셋 보안: 확장자 화이트리스트 + 디렉토리 탈출 방지
```

---

## 목차

- [레이아웃 JSON 서버 검증](#레이아웃-json-서버-검증)
- [XSS 방지](#xss-방지)
- [표현식 평가 보안](#표현식-평가-보안)
- [외부 스크립트 신뢰 출처 허용목록](#외부-스크립트-신뢰-출처-허용목록)
- [인증/토큰 프론트엔드 보안](#인증토큰-프론트엔드-보안)
- [상태 관리 및 데이터 노출 보안](#상태-관리-및-데이터-노출-보안)
- [렌더링 오류 방어](#렌더링-오류-방어)
- [템플릿 에셋 보안](#템플릿-에셋-보안)
- [의존성 검증](#의존성-검증)
- [보안 체크리스트](#보안-체크리스트)
- [관련 문서](#관련-문서)

---

## 레이아웃 JSON 서버 검증

레이아웃 JSON은 저장 전 서버에서 **10가지 Custom Rule**로 사전 검증됩니다.
프론트엔드 개발자는 이를 인지하되, 검증 로직을 프론트엔드에서 재구현할 필요가 없습니다.

### 검증 시점

| 시점 | FormRequest | 설명 |
|------|-------------|------|
| 레이아웃 생성 | `StoreLayoutRequest` | 기본 4개 Rule |
| 레이아웃 수정 | `UpdateLayoutRequest` | 기본 4개 Rule (sometimes) |
| 콘텐츠만 수정 | `UpdateLayoutContentRequest` | 가장 엄격 — 8개 Rule |
| 상속 레이아웃 생성/수정 | `Store/UpdateLayoutInheritanceRequest` | 상속 전용 3개 Rule |

### Custom Rule 요약

| 검증 영역 | Rule | 핵심 |
|----------|------|------|
| JSON 구조 | ValidLayoutStructure | 필수 필드, 깊이 10단계 제한, 타입 검증 |
| 컴포넌트 | ComponentExists | components.json 매니페스트 대조 (확장 컴포넌트 `식별자.이름` 은 제외 — 편집기 검사가 설치 확장 선언으로 경고) |
| API 엔드포인트 | WhitelistedEndpoint | `/api/(admin\|auth\|public)/` 패턴만 허용 |
| 외부 URL | NoExternalUrls | http, data, javascript 등 7개 위험 스킴 차단. 사이트 자기 host·선언된 공개 자산 디스크 host 의 http(s) 절대 URL 은 외부가 아니다(서버가 발급하는 첨부 주소). 컴포넌트 prop 의 입력 안내 문구(`placeholder`)·링크(`href`)와 액션 요청 본문(`params.body`)은 http(s) 웹 주소 허용(실행 스킴·`//`·`ftp:` 는 차단, 자리로 판정). 확장 조각 `injections[].components`·`props` 도 같은 규칙 |
| 상속 | ValidParentLayout | 순환 참조 방지, 상속 깊이 10 제한 |
| 슬롯 | ValidSlotStructure | 부모에서 정의된 슬롯만 허용 |
| 데이터소스 | ValidDataSourceMerge | 상속 체인 ID 고유성 |
| 권한 | ValidPermissionStructure | or/and 구조 + 깊이 3 제한 |
| 경로 | SafeTemplatePath | Path Traversal 13패턴 차단 |
| 파일 타입 | AllowedTemplateFileType | 14개 확장자 화이트리스트 |

> 상세: [SECURITY.md - Custom Validation Rules](../SECURITY.md#custom-validation-rules)

---

## XSS 방지

### 다층 방어 전략

| 계층 | 방어 방식 | 담당 |
|------|----------|------|
| 저장 시 | 레이아웃 JSON 검증 | Custom Rule |
| 렌더링 시 | 자동 이스케이프 | React |
| URL 검증 | 외부 URL 차단 | NoExternalUrls Rule |

### React 자동 이스케이프

React는 JSX에서 출력되는 모든 값을 자동으로 이스케이프합니다:

```jsx
// React가 자동으로 HTML 엔티티로 변환
<div>{userInput}</div>  // "<script>" → "&lt;script&gt;"
```

### dangerouslySetInnerHTML 금지

```
필수: 텍스트 출력 시 React의 기본 렌더링 사용
금지: dangerouslySetInnerHTML 직접 사용
```

### HtmlContent / HtmlEditor (HTML 렌더링이 필요한 경우)

HTML을 렌더링해야 하는 경우 (게시판 본문, 상품 설명 등) **반드시 지정된 컴포넌트만** 사용합니다:

| 컴포넌트 | 용도 | 비고 |
|----------|------|------|
| `HtmlContent` | HTML 콘텐츠 읽기 전용 렌더링 | 서버에서 sanitize된 데이터만 사용 |
| `HtmlEditor` | HTML 편집기 (WYSIWYG) | 내부적으로 안전한 렌더링 처리 |

```json
// ✅ HtmlContent 컴포넌트로 안전한 HTML 렌더링
{
  "type": "composite",
  "name": "HtmlContent",
  "props": {
    "html": "{{post?.data?.content ?? ''}}"
  }
}

// ❌ 임의 컴포넌트에서 dangerouslySetInnerHTML 사용 금지
```

> 상세: [editors.md](editors.md)

### Translation 키 보안

`$t:key` 값은 다국어 파일에서만 로드되며, 사용자 입력 키를 직접 사용할 수 없습니다.

---

## 표현식 평가 보안

### 엔진 파서 메커니즘

템플릿 엔진은 `{{expression}}` 내부를 **화이트리스트 AST 평가기**(`SafeExpressionEvaluator`)로 해석합니다. `new Function()`·`with(ctx)` 를 사용하지 않으므로, `''.constructor.constructor('code')()` 같은 프로토타입 체인 우회로 임의 코드를 실행할 수 없습니다.

평가기는 프로퍼티/옵셔널체이닝 접근, 산술·비교·논리·삼항·nullish, 배열/객체/문자열 리터럴, 화살표 함수·템플릿 리터럴·스프레드, 그리고 화이트리스트 전역(`Math`/`JSON`/`Date`/`Array`/`Object`/`Number`/`String`/`encodeURIComponent` 등)만 허용합니다. `constructor`/`__proto__`/`prototype` 프로퍼티 접근, `Function(`/`eval(`/`import(` 는 파싱·평가 양쪽에서 거부됩니다.

### 표현식 샌드박스 우회 토큰

레이아웃 표현식 문자열에는 다음 토큰을 넣지 않습니다 — 저장 시점 검증과 자동 검증이 함께 차단합니다.

| 차단 대상 | 이유 |
|----------|------|
| `.constructor` / `['constructor']` | `Function` 도달 경로 (프로토타입 체인 우회) |
| `.__proto__` / `__proto__` | 프로토타입 오염/우회 |
| `.prototype` | 프로토타입 체인 접근 |
| `Function(` / `eval(` | 함수 생성·임의 코드 실행 |
| `import(` | 동적 모듈 로드·원격 코드 실행 |

화살표 함수(`=>`)와 템플릿 리터럴(백틱)은 정상 표현식에서 널리 쓰이므로 차단하지 않습니다 — 평가기가 인터프리터로 안전하게 해석합니다.

호스트 객체 그래프도 같은 이유로 막힙니다. `ownerDocument`·`defaultView`·`XMLHttpRequest`·`fetch(`·`localStorage.getItem(` 같은
저장소 호출은 저장 시점에 거부됩니다(`localStorage` 단어 자체는 설정 키 이름으로 쓰이므로 호출 형태만 봅니다).

### 호스트 객체 타입 경계

금지 이름 목록만으로는 DOM 요소에서 출발해 `.ownerDocument.defaultView.localStorage` 로 브라우저 창에 닿는 경로를
막을 수 없습니다. 평가기는 이름이 아니라 **값의 종류**로 막습니다.

- 표현식이 식별자·프로퍼티 읽기·함수 호출 결과로 **브라우저 객체**(화면 요소·문서·창·저장소·주소·방문 기록·Promise 등)를 쥐는
  순간 평가를 거부합니다. 호출 없는 경로 바인딩(`{{a.b.c}}`)과 `$get(obj, [경로])` 도우미도 경로 한 단계마다 같은 기준으로
  끊겨, 중간의 브라우저 객체를 건너뛰어 값을 꺼낼 수 없습니다(폴백 값을 돌려줌).
- 함수는 **순수 계산 함수만** 호출합니다 — 평가기가 만든 화살표 함수, 문자열·숫자·배열·날짜·Map/Set 메서드,
  `Math`/`JSON`/`Number`/`String`/`Array`/`Date`/`Object` 의 정적 함수, 엔진이 컨텍스트에 넣는 도우미(`$t`·`$get` 등).
  `call`/`apply`/`bind`, 리플렉션, 브라우저 API 는 호출되지 않습니다.

### 표현식에 전달되는 이벤트·오류·콜백 값

액션 표현식의 `$event`·`error`·`$args` 는 원본 객체가 아니라 **값 사본**입니다.

| 값 | 담기는 것 |
|----|----------|
| `$event` | 이벤트 종류·키·좌표 같은 값, `target` 의 `value`·`checked`·`name`·`type`·`tagName`·`id`·`dataset`·`files`·`selectedOptions`(scroll 이벤트면 스크롤 위치, 폼 제출이면 이름 있는 입력칸 `target.<이름>.value`). 합성 컴포넌트가 넘긴 데이터는 그대로 복사 |
| `error` | `message`·`name` 과 오류에 실린 필드(`status`·`errors`·`response`·`code` 등). 스택은 담지 않음 |
| `$args` | 콜백 인자의 사본. 인자 속 이벤트·화면 요소는 위 형태로, 브라우저 객체는 `null` |

화면 요소의 메서드 호출이나 요소를 거친 탐색(`$event.target.closest(...)`)은 되지 않습니다. 원본 이벤트가 필요한 처리는
**동작 처리기(핸들러)** 에서 하세요 — 처리기는 종전대로 원본 이벤트를 받습니다.

### 이동 주소 검증

같은 탭 이동(`navigate` 의 라우트 미매칭 폴백, `openWindow` `target: '_self'`, `redirect`)은 **사이트 안의 절대 경로**만 따라갑니다.
같은 사이트의 전체 주소(`https://이 사이트/board/free/14` — 서버가 알림 이동 주소를 이 꼴로 준다)는 경로로 바꿔 따라가고,
`navigate` 는 그 경로로 화면 전환 없이 이동합니다(engine-v1.80.1). 판정은 브라우저 URL 파서의 출처 비교라
`https://이 사이트@다른곳/`·다른 스킴·다른 포트는 다른 출처입니다.
외부 주소·`//host`·`javascript:` 같은 실행 스킴은 **이동하지 않습니다**(engine-v1.80.1 — 종전에는 첫 화면 `/` 로 문서 전체 이동했다).
주소가 비어 있을 때만 기본 경로로 갑니다. 로그인 후 복귀 경로는 어디든 가야 하므로 거부된 값이면 그 화면의 기본 경로로 갑니다.
새 창(`openWindow` 기본)과 화면에 그려지는 링크(`href`)·폼 제출 주소는 정상 외부 링크가 있으므로 실행 스킴만 무해화합니다.
검색 로봇용 화면(SEO 렌더링)이 `navigate`·`openWindow` 에서 만드는 링크도 같은 판정입니다 — 같은 탭 이동은 같은 출처만
링크로 만들고(같은 출처 전체 주소는 경로로), 새 창 링크는 같은 출처 또는 https 외부 주소만 `rel="noopener noreferrer"` 와 함께 만듭니다.
`query` 로 받은 주소를 이동에 쓰는 화면을 만들 때도 이 기준에 기대면 되지만, 외부 origin 으로 같은 탭 이동이 필요한 흐름은
처리기에서 허용 대상을 명시해 다루세요. 거부되면 화면에 머무르므로, 로그인 복귀처럼 반드시 어딘가로 가야 하는 자리는
`navigate` 에 대체 경로 `fallbackPath` 를 적습니다(`<navigate path="{{query.redirect}}" fallbackPath="/"/>` — 대체 경로도 같은 판정).
표현식으로 주소를 직접 거르지 마세요. 우회 변형(대소문자 스킴·백슬래시·제어문자)을 화면마다 다시 짜야 합니다.

### API 호출의 인증 정보

`apiCall` 은 로그인 토큰(`Authorization: Bearer`)과 CSRF 헤더(`X-XSRF-TOKEN`)를 **사이트와 같은 출처의 주소**로 보낼 때만
싣습니다(`auth_required`·`auth_mode` 를 지정해도 마찬가지). 요청 주소는 표현식으로 만들 수 있어 저장 시점 검사가 모든 외부 주소를
잡지 못하므로, 보내는 자리에서 판정합니다. 외부 API 호출 자체는 막지 않지만 토큰은 실리지 않습니다 — 외부 서비스 인증이
필요하면 서버 API 를 거치세요. 데이터 소스도 같은 원칙입니다. 레이아웃 저장 시에는 이동·호출 대상(`target`·`params.path`·
`params.url`)의 외부 주소를 화면 정의의 어느 위치에 있든 거부합니다.

외부 주소의 **응답**도 인증 흐름을 움직이지 못합니다. 외부 주소가 돌려준 428(본인인증 필요)은 본인인증 창을 열지 않고,
401 은 토큰 갱신·재시도·로그아웃 처리를 일으키지 않습니다. 응답이 지정한 주소로 토큰을 싣거나 갱신한 토큰을 같은 외부
주소로 다시 보내던 경로입니다.

확장 컴포넌트·처리기가 `fetch` 로 직접 요청하면서 `G7Core.api.getToken()` 을 실을 때도 같은 원칙을 지키세요. 대상 주소가
prop 이나 응답 본문처럼 바깥에서 정해지는 값이면, `G7Core.api.isSameOriginUrl(url)` 이 true 일 때만 토큰을 싣습니다.
prop 으로 받은 주소로 직접 이동(`location.href`)할 때도 같은 판정을 거치세요.

### 레이아웃 밖에서 저장되는 표현식

표현식을 평가하는 것은 레이아웃 JSON 만이 아닙니다. 커스텀 번역 문구, 알림 템플릿(본인인증 알림 포함)처럼 **레이아웃보다 낮은 권한으로 저장되는 콘텐츠**도 최종적으로 같은 엔진 평가 경로(`DataBindingEngine.evaluateExpression`)에 도달합니다.

이 경로의 방어는 **런타임 평가기 한 겹**입니다.

| 계층 | 레이아웃 JSON | 레이아웃 밖 편집 콘텐츠 |
|------|--------------|----------------------|
| 저장 시점 위험 토큰 검증 | 적용 | **미적용** (레이아웃 스키마가 아니므로 레이아웃 검증 규칙의 대상이 아님) |
| 런타임 AST 화이트리스트 평가 | 적용 | **적용** |

저장측 규칙을 이 콘텐츠까지 넓히지 않는 이유는, 그 규칙이 레이아웃 트리 구조(`components`/`computed`/`scripts`/`data_sources`)를 전제로 순회하기 때문입니다. 자유 텍스트에 붙이면 정상 문구의 오탐과 검증 누수가 동시에 생깁니다. 방어의 본질은 화이트리스트 평가기이고, 저장측 토큰 검증은 레이아웃에 한정된 보조 방어입니다.

새로 표현식을 평가하는 저장 경로를 추가할 때는 그 값이 반드시 `SafeExpressionEvaluator` 를 거치게 하고, 자체 평가기(`new Function`·`eval`)를 두지 않습니다.

### 안전한 데이터 접근 (필수)

데이터 로드 전에 렌더링이 시작되므로, **Optional Chaining + fallback**이 없으면 런타임 에러가 발생합니다:

```json
// ❌ 위험: 데이터 로드 전 undefined 에러
{ "text": "{{user.profile.name}}" }

// ✅ 안전: 단계적 확인 + fallback
{ "text": "{{user?.profile?.name ?? ''}}" }
```

### 필수 fallback 패턴

| 데이터 유형 | 패턴 | 예시 |
|------------|------|------|
| 텍스트 | `?? ''` | `{{user?.name ?? ''}}` |
| 배열 | `?? []` | `{{options ?? []}}` |
| 객체 | `?? {}` | `{{config ?? {}}}` |
| 숫자 | `?? 0` | `{{count ?? 0}}` |
| API 응답 | `?.data` | `{{products?.data?.data}}` |
| 에러 응답 | `.errors` | `{{error.errors}}` (`error.data` 아님) |

### 파서 모호성 회피

`{{}}` 내부에서 객체 리터럴 `{}`의 닫는 중괄호가 표현식 종료 `}}`와 충돌할 수 있습니다:

```json
// ❌ 파서 모호성: {}}} — 어디가 표현식 끝인지 불명확
{ "value": "{{error.data?.errors ?? {}}}" }

// ✅ 안전: API 응답 구조에 맞는 정확한 경로 사용
{ "value": "{{error.errors}}" }
```

> 상세: [data-binding.md](data-binding.md)

---

## 외부 스크립트 신뢰 출처 허용목록

레이아웃의 `scripts[].src` 와 `data_sources[].endpoint` 는 기본적으로 **same-origin 절대 경로**(`/` 로 시작)만 허용합니다. `//`(protocol-relative)·scheme 포함 외부 URL 은 원격 코드 로드 경로이므로 런타임 스크립트 로더가 차단합니다.

이 판정은 레이아웃 `scripts[]` 에만 적용되는 것이 아닙니다. **브라우저에 새 `<script>` 를 만들어 붙이는 모든 경로**가 같은 게이트를 경유합니다 — 한 곳만 게이트를 건너뛰면 저장측 검증이 통째로 무의미해지기 때문입니다.

| 주입 경로 | 게이트 실패 시 |
|----------|---------------|
| 레이아웃 `scripts[].src` | skip + 경고 (나머지 스크립트는 계속 로드) |
| `loadScript` 액션 | 액션 실패 (`onError`·`errorHandling` 오류 채널로 전달) |
| `reloadModuleHandlers` / `reloadPluginHandlers` 의 `assets.js` · `assets.css` | 액션 실패 |
| 편집기 프리뷰 캔버스 | skip + 콘솔 경고 (런타임과 같은 판정·같은 결과) |
| `G7Core.asset.loadScript` (확장이 자기 자산을 직접 로드하는 seam) | reject |
| 결제 플러그인의 PG SDK 주입 | 결제 중단 (fail-closed) |

`G7Core.asset.isAllowedScriptSrc(url)` 로 같은 판정을 직접 물어볼 수 있습니다. 로더를 쓸 수 없는 주입(iframe `document.write` 등)은 이 함수로 같은 게이트를 재사용합니다.

구동에 필요한 자산은 확장이 함께 담아 자체 제공하는 것이 원칙입니다. 자체 제공이 불가능한 경우 — 라이브러리가 아니라 그 회사 서버와 통신하는 **서비스 SDK**(예: Daum 우편번호 → `t1.kakaocdn.net`) — 에만 외부 호스트를 씁니다. 이런 확장은 자신의 manifest 에 신뢰 호스트를 **선언**하고, 코어가 활성 확장 전수에서 이 목록을 집계해 `window.G7Config.trustedScriptHosts` 로 노출합니다. 런타임 로더·저장측 검증·자동 검증은 모두 이 목록에 속한 호스트만 예외로 허용합니다.

```json
// 확장 manifest (module.json / plugin.json / template.json)
{
  "trusted_script_hosts": ["t1.kakaocdn.net"],
  "trusted_script_hosts_reason": {
    "t1.kakaocdn.net": "카카오가 운영하는 서비스 SDK 라 자체 호스팅해도 동작하지 않는다."
  }
}
```

| 입력 자리 | 허용 판정 |
|----------|----------|
| 편집기로 저장하는 레이아웃 | same-origin 경로 + 신뢰 호스트만 (임의 외부 origin 차단) |
| 확장이 커밋한 레이아웃 파일 | 확장이 선언한 신뢰 호스트 허용 |
| 미선언 외부 origin | 항상 차단 (예외도 경고 토스트도 없이 skip) |

신뢰 경계: 신뢰 호스트로 허용되는 것은 **확장이 코드로 선언한 호스트**뿐이며, 편집기 저장분에 임의의 원격 스크립트를 넣을 수는 없습니다. 새 CDN 을 쓰려면 그 확장 manifest 의 `trusted_script_hosts` 에 호스트를 추가해야 합니다.

### same-origin 판정은 브라우저 URL 파서와 같아야 한다

`//` 로 시작하는지, scheme 이 있는지, `/` 로 시작하는지만 문자열로 확인하는 판정은 **authority 우회를 막지 못합니다.** 브라우저(WHATWG URL)는 파싱 전에 ASCII tab·개행을 제거하고, http/https 에서 백슬래시를 슬래시와 동등하게 처리하기 때문입니다.

| 입력 | 문자열 접두 검사 | 브라우저 해석 |
|------|----------------|--------------|
| `/api/widget.js` | same-origin | `https://내도메인/api/widget.js` (same-origin) |
| `//evil.com/x.js` | 차단 | `https://evil.com/x.js` |
| `/\/evil.com/x.js` | **same-origin 으로 오판** | `https://evil.com/x.js` |
| `/\evil.com/x.js` | **same-origin 으로 오판** | `https://evil.com/x.js` |
| `/{tab}/evil.com/x.js` | **same-origin 으로 오판** | `https://evil.com/x.js` |
| `/\/cdn.신뢰.com/x.js` | **차단으로 오판** | `https://cdn.신뢰.com/x.js` (신뢰 출처 — 차단하면 과차단) |
| `///evil.com/x.js` | 차단(호스트 추출 실패) | `https://evil.com/x.js` |
| `/js/a\b.js` | same-origin | `https://내도메인/js/a/b.js` (same-origin — 차단하면 과차단) |

판정 전에 **tab·LF·CR 를 제거하고, 백슬래시를 슬래시로 바꾸고, 선행 슬래시 런을 접은** 뒤 접두 검사를 적용합니다. 브라우저는 선행 슬래시가 몇 개든 authority 시작으로 접습니다(`///host` ≡ `//host`, `https:///host` ≡ `https://host`). 경로 중간의 백슬래시·탭·연속 슬래시는 authority 를 만들지 않으므로 그대로 통과합니다.

이 정규화는 런타임 로더·저장측 검증·자동 검증 **세 계층이 공유**해야 합니다. 런타임 쪽 구현은 한 곳(`resources/js/core/support/scriptSrcPolicy.ts`)에 있고 위 표의 주입 경로가 모두 그것을 씁니다 — 사본이 생기면 그 차집합이 그대로 우회로가 됩니다. 세 계층이 같은 판정 로직을 쓰므로, 한쪽만 고치면 나머지가 우회로로 남고 반대로 한 형태로 셋이 함께 뚫립니다. 새 URL 검증 지점을 추가할 때 접두 검사를 직접 작성하지 말고 기존 정규화를 경유하세요.

**same-origin 판정과 신뢰 출처 판정도 같은 정규화를 씁니다.** 두 판정은 한 조건문에서 이어집니다("내 사이트 경로인가, 아니면 신뢰 출처인가"). 한쪽만 정규화하면 신뢰 출처 이름을 userinfo 자리에 끼워 넣은 주소(`https://evil.com\@cdn.신뢰.com/x.js`)가 저장 단계에서만 신뢰 출처로 보여 통과하고, 반대로 브라우저가 신뢰 출처로 읽는 형태를 저장 단계만 거부하는 과차단도 생깁니다. 호스트 추출은 반드시 정규화를 경유하세요.

> manifest 필드 스펙(값 형식·`g7_version` 제약·모듈/플러그인/템플릿 공통)은 [extension/module-assets.md](../extension/module-assets.md#trusted_script_hosts--외부-스크립트-신뢰-호스트) 참조.

---

## 인증/토큰 프론트엔드 보안

### 인증 원칙

| 원칙 | 설명 |
|------|------|
| **토큰 전용** | Bearer 토큰만 사용 (세션 쿠키 의존 금지) |
| **자동 갱신** | 401 응답 시 AuthManager가 토큰 갱신 시도 |
| **실패 시 정리** | 갱신 실패 → 로그아웃 + 토큰 삭제 + 상태 초기화 + 로그인 페이지 리다이렉트 |

### 401 응답 처리 흐름

```
API 요청 → 401 응답
    ↓
AuthManager.refreshToken()
    ├── 성공 → 원래 요청 재시도
    └── 실패 → logout()
              ├── 토큰 삭제
              ├── _global 인증 상태 초기화
              └── 로그인 페이지 리다이렉트
```

### 로그아웃 시 클라이언트 필수 정리

1. 토큰 삭제 (Authorization 헤더 제거)
2. AuthManager 상태 초기화
3. 서버의 세션 쿠키 자동 만료 (서버가 401 응답 시 `Set-Cookie` 만료 헤더 전송)

> 상세: [auth-system.md](auth-system.md), [백엔드 인증](../backend/authentication.md)

---

## 상태 관리 및 데이터 노출 보안

### _global 상태 민감 정보 금지

`_global` 상태는 브라우저 DevTools(React DevTools, 콘솔)로 **누구나 조회** 가능합니다.

```
❌ _global에 저장 금지: API 토큰, 비밀번호, 개인정보, 내부 시스템 경로
✅ _global 적합 대상: UI 상태 (사이드바 열림, 테마), 공개 설정값, 인증 여부 (boolean)
```

#### 예외 — 창 고유 이름 공간은 창을 닫을 때 비우면 허용

`modals` 섹션 창은 부모 `_local` 을 읽지 못해, 편집 창의 입력값·편집 대상은 창별 고유 `_global` 이름 공간에 두는 것이 표준이다([modal-usage.md 「편집 모달의 form 데이터」](modal-usage.md#편집-모달의-form-데이터--_global-namespace-패턴)). 그 창이 다루는 값이 개인정보(배송지·받는 분·연락처·계좌·현금영수증 식별번호 등)나 비밀값(재확인 비밀번호·한시 서명 URL 등)이어도, 아래를 모두 지키면 허용한다.

- 이름 공간은 그 창만 읽는다(창 밖 화면이 표현식으로 참조하지 않는다).
- 여는 쪽이 매번 `null` 로 먼저 비운 뒤 채운다.
- **창이 닫히는 모든 갈래에서 비운다** — 닫기 단추·취소·바깥 클릭·Esc·저장 성공·선택. 창 머리 닫기·바깥 클릭·Esc 는 엔진이 주입한 `closeModal` 로만 이어져 레이아웃 동작을 타지 않으므로, 창이 열려 있는 동안 내내 붙어 있는 본문 노드(조건·반복 밖)의 `lifecycle.onUnmount` 에서 비운다. 방법은 [modal-usage.md 「창을 닫을 때 이름 공간 비우기」](modal-usage.md#창을-닫을-때-이름-공간-비우기) 참조.
- 창을 닫지 않고 폼만 접는 동작(저장 뒤 목록으로 돌아가기 등)은 그 폼의 값(편집 대상)을 비운다.
- 창이 닫힌 뒤 도착한 응답(검색 자동완성·상세 조회)이 이름 공간을 다시 만들지 않는다 — 응답 콜백은 이름 공간이 `null` 이면 `null` 을 그대로 쓴다([modal-usage.md 「창을 닫을 때 이름 공간 비우기」](modal-usage.md#창을-닫을-때-이름-공간-비우기)).

창이 닫힌 뒤에도 써야 하는 값(검증을 마친 비회원 비밀번호처럼 다음 요청에 실리는 값)은 이 예외가 아니다 — 창 이름 공간에 두지 않는다. 그런 값은 아래 두 예외 중 하나에 들어야 한다.

#### 예외 — 진행 중인 작업의 확인 값은 작업이 끝나는 모든 갈래에서 비우면 허용

비밀번호 확인 창이 검증한 값을 이어지는 한 번의 요청에 실어야 할 때(비회원 댓글 수정의 `verifiedGuestPassword`), 그 값은 작업(수정 모드)이 이어지는 동안만 둔다.

- 작업이 끝나는 모든 갈래에서 비운다 — 저장 성공·취소, 그리고 저장·취소 없이 작업 화면이 내려갈 때(다른 글·화면으로 이동). 마지막 갈래는 작업 폼 노드의 `lifecycle.onUnmount` 가 「지금 작업 대상 = 이 폼의 대상」 일 때 비운다(다른 대상의 작업으로 넘어가며 내려갈 때는 새 값을 지킨다 — 비교는 값 식의 최신 `_global` 로).
- 같은 값을 쓰지 않는 다른 작업으로 바로 넘어가는 진입(회원 댓글·관리자 수정)은 앞 값을 비운다.
- 화면 사이를 건너가지 않는다(이동하면 위 갈래로 비워진다).

#### 예외 — 화면 간 소유 증명 토큰

서버가 발급한 한시 토큰을 여러 화면이 요청 헤더로 실어야 할 때는 `_global` 에 둔다. 해당 키와 근거:

| 키 | 쓰는 화면 | 화면 간에 필요한 이유 | 비우는 때 |
| --- | --- | --- | --- |
| `guestOrderToken`(이커머스 공개 상태 계약) | 주문 완료·비회원 주문 조회·비회원 클레임 신청/조회·결제 플러그인 영수증·결제창 닫힘 보고 | 비회원은 계정이 없어 이 토큰이 주문 소유 증명이다. 주문 완료 → 조회 → 클레임 화면을 건너가며 같은 토큰을 헤더(`X-Guest-Order-Token`)로 싣고, 결제 플러그인은 브라우저 저장소 대신 이 공개 상태 하나만 읽는다 | 서버 유효기간(30분) 만료·로그인·로그아웃(템플릿 인증 경계 처리기), 탭 세션 저장소와 함께 |
| `secretViewToken` | 게시판 화면 전체(전역 요청 헤더 `X-Board-Secret-View-Token`) | 비밀번호로 연 비밀글의 열람 증명이다. 답글 링크(전체 이동)·새로고침 뒤에도 같은 글을 다시 열 수 있어야 해 탭 세션 저장소에서 되살린다 | 서버 유효기간 만료·로그인·로그아웃(토큰은 발급한 신원에 묶여 경계를 넘으면 쓸모가 없다), 탭 세션 저장소와 함께 |

이 표에 없는 토큰·비밀번호는 화면 간 예외가 아니다. 새 키를 더하려면 이 표에 화면·이유·비우는 때를 함께 적는다.

### initGlobal 서버 주입 범위 제한

`initGlobal`로 서버에서 주입하는 데이터는 최소한으로 제한합니다:

```json
// ✅ 필요한 최소 데이터만 주입
{
  "initGlobal": {
    "siteName": "{{settings.site_name}}",
    "isDebug": "{{settings.debug_mode}}"
  }
}

// ❌ 민감 데이터 주입 금지
{
  "initGlobal": {
    "dbPassword": "{{settings.db_password}}",
    "apiSecret": "{{settings.api_key}}"
  }
}
```

### window.G7Config 설정 노출 제어

서버 설정이 `window.G7Config`를 통해 브라우저에 불필요하게 노출되지 않도록 `defaults.json`의 `frontend_schema` 섹션에서 필드 레벨로 제어합니다.

#### FiltersFrontendSchema 트레이트 (`app/Traits/FiltersFrontendSchema.php`)

코어/모듈/플러그인 설정의 프론트엔드 노출 필터링을 담당하는 공통 트레이트:

| 메서드 | 역할 |
|--------|------|
| `loadFrontendSchema($path)` | `defaults.json`에서 `frontend_schema` 섹션 로드 |
| `filterByFrontendSchema($settings, $schema)` | `expose: true`인 카테고리/필드만 필터링 |

**필터링 규칙**:

| 조건 | 동작 |
|------|------|
| 카테고리 `expose: false` | 해당 카테고리 전체 미노출 |
| 카테고리 `expose: true` + `fields` 미정의 | 카테고리 전체 노출 (하위 호환) |
| 카테고리 `expose: true` + `fields: {}` (빈 객체) | 아무 필드도 노출하지 않음 (안전 기본값) |
| 필드 `expose: false` | 해당 필드만 미노출 |
| 필드 `sensitive: true` | 해당 필드 미노출 (비밀번호, 토큰 등) |

#### 노출 차단·제한 카테고리

| 카테고리 | expose | 사유 |
|----------|--------|------|
| `security` | `true` + `fields` 10키 | 비밀번호 작성·재사용 규칙 10키(`password_min_length`·`require_password_special_char`·`password_require_char_types`·`password_block_*`·`password_*_chars_length`·`password_reuse_*`)만 노출 — 가입·변경·재설정 화면이 실제 정책대로 안내하기 위함. 로그인 시도 제한·잠금·비밀번호 만료·IP 제한·2단계 인증·토큰 키는 `fields` 에 선언하지 않아 내보내지 않는다(공격자 정보 제공 위험) |
| `general` | `true` + `fields` | `site_url`·`admin_email`·`language` 는 필드 `expose: false`(프론트 미참조). `timezone` 은 노출한다 — 관리자 화면의 빠른 기간 버튼·통계 기간이 「오늘」을 계정 시간대(회원 시간대 → 없으면 이 값)·사이트 표준시로 정하는 데 쓴다(민감 정보 아님). 값은 저장된 설정값이라 `.env` 우선 모드(`G7_ENV_PRIORITY`)로 시간대가 잠긴 설치에서는 서버가 쓰는 유효값과 다를 수 있다 |
| `mail` | `false` | SMTP password, API secret 포함 |
| `seo` | `false` | 프론트엔드 미참조 (관리자 환경설정은 API 데이터 기반) |
| `drivers` | `false` | S3 secret, Redis password 등 인프라 자격증명 포함 |

#### defaults.json 설정 예시

```json
{
  "frontend_schema": {
    "general": {
      "expose": true,
      "fields": {
        "site_name": { "type": "string", "sensitive": false },
        "site_url": { "type": "string", "sensitive": false, "expose": false },
        "admin_email": { "type": "string", "sensitive": false, "expose": false }
      }
    },
    "security": {
      "expose": true,
      "_comment": "비밀번호 작성·재사용 규칙만 노출(예시는 10키 중 2개) — 만료·IP·2FA·토큰·잠금 키는 fields 에 선언하지 않아 내보내지 않는다",
      "fields": {
        "password_min_length": { "type": "integer", "sensitive": false },
        "require_password_special_char": { "type": "boolean", "sensitive": false }
      }
    },
    "mail": {
      "expose": false,
      "_comment": "mail 설정은 password 포함으로 프론트엔드에 노출하지 않음"
    }
  }
}
```

#### 확장(모듈/플러그인)의 설정 노출 제어

모듈/플러그인도 각자의 `defaults.json`에 `frontend_schema` 섹션을 정의하여 동일한 패턴으로 노출을 제어합니다:

```json
// modules/_bundled/vendor-module/config/defaults.json
{
  "defaults": { },
  "frontend_schema": {
    "some_category": {
      "expose": true,
      "fields": {
        "public_field": { "type": "string", "sensitive": false },
        "secret_field": { "type": "string", "sensitive": true }
      }
    },
    "internal_category": {
      "expose": false
    }
  }
}
```

- `ModuleSettingsService`와 `PluginSettingsService`는 `FiltersFrontendSchema` 트레이트를 사용
- 각 확장의 `defaults.json`에서 `frontend_schema`를 로드하여 `filterByFrontendSchema()`로 필터링
- `frontend_schema`가 없는 플러그인은 하위 호환을 위해 기존 동작 유지

### globalHeaders 민감 헤더 관리

데이터 소스의 `globalHeaders`에 민감 헤더를 설정할 때는 pattern으로 범위를 제한합니다:

```json
// ✅ 특정 API 경로에만 민감 헤더 적용
{
  "globalHeaders": [
    {
      "pattern": "/api/admin/*",
      "headers": { "X-Admin-Token": "{{_global.adminToken}}" }
    }
  ]
}

// ❌ 모든 요청에 민감 헤더 전송 (외부 요청에도 노출 위험)
{
  "globalHeaders": [
    {
      "pattern": "*",
      "headers": { "X-Secret-Key": "{{_global.secretKey}}" }
    }
  ]
}
```

> 상세: [state-management.md](state-management.md), [data-sources-advanced.md](data-sources-advanced.md)

#### 관련 코드

| 파일 | 역할 |
|------|------|
| `app/Traits/FiltersFrontendSchema.php` | 공통 필터링 트레이트 |
| `app/Services/SettingsService.php` | 코어 `getFrontendSettings()` |
| `app/Services/ModuleSettingsService.php` | 모듈 `getAllActiveSettings()` |
| `app/Services/PluginSettingsService.php` | 플러그인 `getAllActiveSettings()` |
| `app/Http/View/Composers/TemplateComposer.php` | Admin 뷰 설정 바인딩 |
| `app/Http/View/Composers/UserTemplateComposer.php` | User 뷰 설정 바인딩 |
| `config/settings/defaults.json` | 코어 설정 스키마 정의 |

---

## 렌더링 오류 방어

백엔드에서 잘못된 데이터가 전달되더라도 프론트엔드가 완전히 깨지지 않도록 방어 로직이 필요합니다.

### 문제 상황

Laravel API에서 빈 객체 `{}`가 반환되면 React에서 다음 오류가 발생합니다:

```text
Error #31: Objects are not valid as a React child
```

**원인**: Laravel Resource의 `$this->when()`이 `MissingValue` 객체를 반환하고, 커스텀 메서드에서는 이 객체가 필터링되지 않아 빈 객체로 JSON에 포함됨

### 방어 전략

| 계층 | 방어 방식 | 위치 |
|------|----------|------|
| 백엔드 | 삼항 연산자 사용 | Resource 커스텀 메서드 |
| 컴포넌트 | safeRenderValue() | DataGrid 등 |
| 렌더러 | ErrorBoundary | DynamicRenderer |

### 1. safeRenderValue() 패턴

셀 값을 안전하게 렌더링 가능한 형태로 변환합니다:

```typescript
const safeRenderValue = (value: any): React.ReactNode => {
  // null, undefined는 빈 문자열로
  if (value === null || value === undefined) {
    return '';
  }

  // 원시 타입은 그대로 반환
  if (typeof value === 'string' || typeof value === 'number' || typeof value === 'boolean') {
    return String(value);
  }

  // 배열인 경우 각 요소를 안전하게 변환 후 조인
  if (Array.isArray(value)) {
    return value.map((v) => safeRenderValue(v)).join(', ');
  }

  // 객체인 경우
  if (typeof value === 'object') {
    // React 엘리먼트는 그대로 반환
    if (React.isValidElement(value)) {
      return value;
    }

    // MissingValue나 빈 객체 처리
    if (Object.keys(value).length === 0) {
      return '';
    }

    // 일반 객체는 JSON 문자열로 변환 시도
    try {
      return JSON.stringify(value);
    } catch {
      return '[Object]';
    }
  }

  return String(value);
};
```

**적용 대상**: 데이터를 직접 렌더링하는 모든 컴포넌트

### 2. ComponentErrorBoundary 패턴

컴포넌트 렌더링 중 오류가 발생해도 전체 페이지가 깨지지 않도록 합니다:

```typescript
class ComponentErrorBoundary extends Component<Props, State> {
  static getDerivedStateFromError(error: Error): State {
    return { hasError: true, error };
  }

  render(): React.ReactNode {
    if (this.state.hasError) {
      return (
        <div className="p-4 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-red-800 dark:text-red-400">
          <div className="font-semibold">컴포넌트 로드 실패</div>
          <div className="text-xs">
            {this.props.componentName && `[${this.props.componentName}] `}
            데이터를 표시할 수 없습니다.
          </div>
          {this.state.error && (
            <details className="mt-2">
              <summary>상세 정보</summary>
              <div>{this.state.error.message}</div>
            </details>
          )}
        </div>
      );
    }
    return this.props.children;
  }
}
```

**적용 위치**: `DynamicRenderer.tsx`에서 각 컴포넌트를 ErrorBoundary로 래핑

**다시 그리기 (engine-v1.94.0)**: 오류 상태의 경계는 화면의 경로·쿼리(렌더 문맥 `route`·`query`)가 오류 때와 달라지면 풀리고 자식을 다시 그린다. 같은 레이아웃 안에서 쿼리만 바꾸는 탭 전환이나 같은 레이아웃의 다른 경로로 옮기면 노드가 다시 마운트되지 않으므로, 이 재설정이 없으면 박스가 새로고침 전까지 남는다. 정상 경계는 다시 마운트하지 않는다. 다시 그리기는 렌더 중이 아니라 커밋 뒤에 하고, 화면이 데이터를 받는 중이면 받기가 끝난 뒤에 한다(그 렌더는 앞 화면 값을 이어 그린 렌더일 수 있다). 받기가 끝난 뒤에도 실패하면 다음 경로·쿼리 변경 전까지 박스를 유지한다. 같은 경로·쿼리에서 데이터만 바뀌는 경우는 재설정하지 않으므로, 데이터 변경에 따라 스스로 복구해야 하는 확장 컴포넌트는 자체 경계를 둔다.

### 컴포넌트 개발 시 체크리스트

- [ ] API 데이터를 직접 렌더링하는 경우 `safeRenderValue()` 사용
- [ ] 빈 객체 `{}`가 들어와도 에러가 발생하지 않는지 확인
- [ ] null, undefined 값 처리가 되어 있는지 확인

### 관련 백엔드 규정

백엔드에서의 원인과 해결책은 다음 문서 참조:

- [api-resources.md - $this->when() 사용 주의사항](../backend/api-resources.md#this-when-사용-주의사항)

---

## 템플릿 에셋 보안

템플릿의 빌드된 에셋(JS, CSS, 폰트, 이미지)은 API를 통해 동적으로 제공됩니다.

### 보안 메커니즘

| 단계 | 검증 | 방어 대상 |
|------|------|----------|
| 1 | 템플릿 활성화 여부 확인 (비활성 템플릿은 미리보기·편집기 허가 쿠키가 그 템플릿을 가리킬 때만, [레이아웃 API](../backend/api/layouts.md)) | 비활성 템플릿 에셋 접근 차단 |
| 2 | 파일 확장자 화이트리스트 | 실행 파일(.php, .sh) 접근 차단 |
| 3 | `realpath()` + `str_starts_with()` | 디렉토리 탈출 공격 방지 (`../../etc/passwd`) |
| 4 | MIME 타입 명시적 설정 | 콘텐츠 스니핑 방지 |

### 허용 확장자 (화이트리스트)

| 카테고리 | 확장자 |
|----------|--------|
| 스크립트 | `js`, `mjs`, `js.map` |
| 스타일 | `css`, `css.map` |
| 폰트 | `woff`, `woff2`, `ttf`, `otf`, `eot` |
| 이미지 | `png`, `jpg`, `jpeg`, `svg`, `webp`, `gif` |
| 데이터 | `json` |

### 금지 확장자 (절대 추가 금지)

| 카테고리 | 확장자 |
|----------|--------|
| PHP 실행 파일 | `.php`, `.phar` |
| 실행 스크립트 | `.sh`, `.bat`, `.exe` |
| 설정 파일 | `.env`, `.htaccess`, `.conf` |
| 데이터베이스 파일 | `.sql`, `.db` |
| 압축 파일 | `.zip`, `.tar`, `.gz` |

> 상세: [template-security.md](../extension/template-security.md)

---

## 의존성 검증

### 검증 대상

`template.json`의 `dependencies` 섹션에 정의된 모듈/플러그인

### 검증 시점

| 시점 | 동작 |
|------|------|
| 템플릿 활성화 시 | 의존성 설치 여부 확인 |
| 미설치 의존성 발견 | 활성화 차단 |

### template.json 예시

```json
{
  "name": "sirsoft-admin_basic",
  "version": "1.0.0",
  "dependencies": {
    "modules": ["sirsoft-core"],
    "plugins": ["sirsoft-auth"]
  }
}
```

### API 의존성 검증

템플릿 활성화 API 호출 시:
1. `dependencies.modules` 설치 확인
2. `dependencies.plugins` 설치 확인
3. 모두 설치된 경우에만 활성화 진행
4. 미설치 항목이 있으면 오류 반환

---

## 보안 체크리스트

### 레이아웃 JSON 작성 시

- [ ] 모든 데이터 바인딩에 Optional Chaining + fallback 적용 (`{{value ?? ''}}`)
- [ ] 외부 URL이 포함되지 않았는가?
- [ ] 사용한 컴포넌트가 `components.json`에 등록되어 있는가?
- [ ] `dangerouslySetInnerHTML` 사용이 없는가? (HTML 필요 시 HtmlContent 사용)
- [ ] 파서 모호성 패턴 (`{}}}`)이 없는가?
- [ ] 검증 메시지가 다국어(`__()`)로 처리되는가?

### 상태 관리 시

- [ ] `_global`에 민감 정보(토큰, 비밀번호, 개인정보)를 저장하지 않았는가?
- [ ] `initGlobal` 서버 주입 데이터가 최소한인가?
- [ ] 새 설정 필드 추가 시 `frontend_schema`에 `expose` 여부를 정의했는가?
- [ ] `sensitive: true` 필드(비밀번호, 토큰)가 노출되지 않는가?
- [ ] globalHeaders의 민감 헤더가 pattern으로 범위 제한되었는가?

### 컴포넌트 개발 시

- [ ] API 데이터를 직접 렌더링할 때 `safeRenderValue()` 사용했는가?
- [ ] 빈 객체 `{}`, null, undefined 처리가 되어 있는가?
- [ ] ErrorBoundary로 래핑되어 있는가?

### 인증 관련

- [ ] Bearer 토큰만 사용하는가? (세션 쿠키 의존 금지)
- [ ] 401 응답 시 토큰 갱신 및 실패 시 로그아웃이 처리되는가?
- [ ] 로그아웃 시 클라이언트 상태가 완전히 정리되는가?

### 코드 리뷰 시

- [ ] `dangerouslySetInnerHTML` 사용 여부
- [ ] 검증 메시지 하드코딩 여부
- [ ] Custom Rule 적용 여부
- [ ] 모듈/플러그인 `defaults.json`에 `frontend_schema` 정의 여부

---

## 관련 문서

### 보안 전체

- [SECURITY.md](../SECURITY.md) - 전체 보안 아키텍처, 공격 방어 전략
- [template-security.md](../extension/template-security.md) - 템플릿 시스템 보안 정책, 에셋 서빙 규칙

### 프론트엔드

- [data-binding.md](data-binding.md) - 데이터 바인딩 문법 및 표현식
- [auth-system.md](auth-system.md) - 프론트엔드 인증 시스템 (AuthManager)
- [state-management.md](state-management.md) - 상태 관리 규칙
- [editors.md](editors.md) - HtmlEditor/HtmlContent 컴포넌트
- [data-sources-advanced.md](data-sources-advanced.md) - globalHeaders 등 데이터 소스 고급 기능

### 백엔드

- [authentication.md](../backend/authentication.md) - Sanctum 토큰 인증
- [validation.md](../backend/validation.md) - FormRequest 패턴
- [api-resources.md](../backend/api-resources.md) - API 리소스 규칙
- [middleware.md](../backend/middleware.md) - 미들웨어 등록 규칙

### 확장 시스템

- [permissions.md](../extension/permissions.md) - 권한 시스템
- [layout-json.md](layout-json.md) - 레이아웃 JSON 스키마
- [data-sources.md](data-sources.md) - API 엔드포인트 규칙
