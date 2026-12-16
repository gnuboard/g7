# 레이아웃 확장 시스템 (Layout Extensions)

> 모듈/플러그인이 기존 레이아웃에 동적으로 UI를 주입하는 시스템입니다.

## 목차

- [개요](#개요)
- [핵심 원칙](#핵심-원칙)
- [확장 타입](#확장-타입)
- [Extension 파일 위치](#extension-파일-위치)
- [Overlay 확장](#overlay-확장)
- [Extension Point 확장](#extension-point-확장)
- [템플릿 오버라이드](#템플릿-오버라이드)
- [모듈 활성화/비활성화 동작](#모듈-활성화비활성화-동작)
- [우선순위](#우선순위)
- [데이터 소스 병합](#데이터-소스-병합)
- [모달 병합](#모달-병합)
- [Overlay 레이아웃 섹션 병합](#overlay-레이아웃-섹션-병합)
- [관련 파일](#관련-파일)
- [문제 해결](#문제-해결)

---

## 개요

Layout Extension 시스템은 모듈/플러그인이 코어 또는 다른 확장의 레이아웃에 UI 컴포넌트를 동적으로 주입할 수 있게 해줍니다.

**주요 특징**:
- 코어 레이아웃 수정 없이 UI 확장
- 모듈 비활성화 시 자동으로 확장 UI 숨김
- 템플릿에서 모듈 확장 오버라이드 가능
- 우선순위 기반 렌더링 순서 제어
- 관리자가 레이아웃 시각 편집기로 확장 조각을 직접 편집 (아래 "시각 편집" 참조)

### 시각 편집 (레이아웃 편집기)

레이아웃 시각 편집기(`/admin/layout-editor/{templateId}`)의 라우트 트리에 `[확장 주입]`
그룹(출처별 하위그룹)이 표시되며, 확장 항목을 선택하면 확장 편집 모드로 진입해 확장 조각
(extension_point=`content.components`, overlay=각 injection 의 `components`)을 일반 레이아웃과
동등하게 시각 편집한다. 저장은 해당 확장 행(layout-extensions API)으로 적재되어 버전 관리·수정
감지·`--layout-strategy=keep` 병합(고친 부분 유지 + 새 버전 반영)이 동작한다.

`inject_props` 주입은 편집할 컴포넌트 트리가 없으므로, 그 호스트 노드를 라우트/공통 레이아웃
편집 중 선택해 **속성 모달의 "확장이 주입한 속성" 섹션**(출처 배지)에서 편집한다 — 편집 결과는
호스트 레이아웃이 아니라 그 확장 행으로 교차 저장된다. 라우트/공통 레이아웃 편집 중 확장이 주입한
영역은 잠금 표시되며 "확장 편집" 어포던스로 확장 편집 모드에 진입할 수 있다.

확장점의 **내용**은 확장 소유지만 그 **자리**가 화면 어디에 놓이는가는 확장점을 품은 레이아웃의 구조다.
그래서 편집 중인 레이아웃이 가진 확장점(그 레이아웃 파일에 적힌 `extension_point`)은 그 위를 끌어
**자리째**(주입 내용과 함께) 옮길 수 있고, 저장하면 그 레이아웃에 새 위치가 남는다. 공통 레이아웃에서
물려받거나 조각(partial)에서 온 확장점, 다른 확장 조각 안에 다시 열린 확장점(`html_content` 등), 반복
영역 안의 확장점은 옮기지 않는다. 확장점의 속성·복제·삭제는 열지 않는다 — 같은 이름의 확장점이 둘이면
그 확장 내용이 두 번 주입되고, 지우면 확장이 놓일 곳이 사라진다. 확장 내용이나 확장점 기본 내용(`<default>`)을
고른 뒤 「요소 추가」(+)는 확장점 **바깥**(레이아웃 소유 부모의 자식)에 넣는다. 주입 내용이 그려지지 않은
확장점(주입하는 확장이 없거나 조건이 거짓)은 화면에 영역이 없으므로 잡을 수 없다 — 코드 편집으로 옮긴다.

편집기로 확장점을 옮긴 레이아웃은 템플릿 업데이트의 「수정 유지」(`--layout-strategy=keep`)에서 다른 운영자
수정과 같은 규칙으로 병합된다. 새 판이 같은 확장점을 다른 조각으로 옮겨 병합 결과에 같은 이름의 확장점이 늘면
그 결과를 쓰지 않고 운영자 판을 남긴 채 충돌(`extension_point_duplicated`)로 보고한다. 「모두 교체」는 새 판으로
덮어쓰므로 옮긴 위치도 새 판 위치로 돌아간다.

#### 주입 kind × 편집기 대응

확장이 호스트에 주입하는 모든 kind 와 편집기의 대응 방식은 아래 표가 기준이다. 새 주입 방법을
추가할 때는 이 표에 편집기 대응을 함께 정의해야 한다.

| 주입 kind | 주입 경로 | 편집기 대응 |
| --- | --- | --- |
| extension_point `components` (mode: replace/append/prepend) | 호스트 EP 노드 자리 (components·modals 트리 모두 순회) | 확장 편집 모드 시각 편집. 게이트(`if`) 뒤면 editor-spec `states` 로 상태 시뮬레이션, 미정의 시 디그레이드 안내. 호스트 레이아웃 편집 중에는 그 레이아웃이 가진 EP 를 자리째 이동, 「요소 추가」는 EP 바깥 |
| overlay `injections[].components` (position: prepend/append/prepend_child/append_child/replace) | 호스트 `target_id` 노드 기준 | 동일 — 확장 편집 모드 시각 편집 |
| overlay `injections[].position: inject_props` | 호스트 `target_id` 노드 props 병합 | 라우트/공통 편집 중 속성 모달 "확장이 주입한 속성" 섹션에서 편집 (확장 행으로 교차 저장) |
| 호스트 **모달 내부** EP 주입 (예: 회원가입 약관 모달의 `html_content`) | 호스트 `modals[]` 안 EP 노드 | 확장 편집 모드가 그 모달 노드를 표시용 `isOpen=true` 로 캔버스에 함께 렌더해 시각 편집 (모달 편집 모드와 동형) |
| `content.modals` (확장이 모달을 통째로 기여) | 호스트 `modals[]` 끝에 병합 | 시각 편집 비대상 — 트리에는 노출되고, 진입 시 "코드 편집 이용" 디그레이드 안내 |
| `content.data_sources` | 호스트 `data_sources` 병합 | 데이터 소스 모달에 출처 배지로 표시 (시각 편집 비대상) |
| `content.scripts` | 호스트 `scripts` 병합 (중복 제거) | 캔버스에 로드만 (CKEditor CDN 등) — 편집은 코드 편집 |
| `content.init_actions` (overlay) | 호스트 `init_actions` 끝에 병합 | 시각 편집 비대상 — 진입 시 "코드 편집 이용" 디그레이드 안내 |

트리 노출 판별(백엔드 `getExtensionHostLayouts`)은 "주입이 성립하는가"(overlay: 실재 `target_id`
injection 또는 modals/data_sources/scripts/init_actions 보유, EP: 병합할 payload 보유 + 확장점 실재)만 본다.
시각 편집 가능 여부의 정밀 판정은 진입 시 프론트(editability 판정 + 렌더 검증 + 폴백 안내)가
수행한다 — 시각 조각이 없는 확장도 숨기지 않고 디그레이드 안내로 코드 편집을 유도한다.

---

## 핵심 원칙

```text
필수: layout_extensions 통한 동적 주입 사용 (코어 레이아웃에 모듈 UI 하드코딩 금지)
필수: Layout Extension 시스템을 통한 동적 UI 주입
필수: 모듈 비활성화 시 관련 UI 자동 숨김
✅ 필수: 확장 컴포넌트에 ExtensionBadge 표시 (관리자 UI)
필수: 플러그인이 자기 화면을 가질 때 라우트는 plugins/{identifier}/ 네임스페이스 안에 선언
   (다른 확장이 소유한 경로를 선언하면 설치 순서에 따라 화면이 조용히 바뀐다)
필수: 다른 확장의 화면에 UI 를 끼워 넣을 때는 확장 지점(layout_extensions) 사용
필수: 다른 모듈·플러그인의 화면을 target_layout 으로 지목하면 그 확장을 manifest dependencies 또는 integrations 에 선언
필수: 남의 화면에 끼우는 조각이 쓰는 전역 키는 자기 접두 또는 자기 state_contracts 이름 (아래 접두 규칙)
```

### 대상 화면이 없을 때와 선언

대상 화면이 없는 설치에서 코어는 그 조각을 **건너뛸 뿐 오류를 내지 않습니다**(아래 「템플릿 대상 판정」). 그래서 조각은 대상 확장이 없어도
안전하지만, 그 사실이 **선언을 생략해도 된다는 뜻은 아닙니다.** 다른 모듈·플러그인이 소유한 화면을 `target_layout` 으로 지목하면 그 확장을
`integrations`(있으면 연동, 없어도 동작) 또는 `dependencies`(없으면 동작 불가)에 선언합니다 — 선언이 없으면 운영자와 상대 확장 개발자가 그
결합을 알 수 없고, 상대가 화면 이름을 바꾸면 조각이 조용히 사라집니다. 정적 검사가 조각의
`target_layout` 을 소유 확장으로 되돌려 확인합니다. 템플릿의 화면(`admin_settings` 등 코어 화면 계약)은 어느 템플릿이든 같은 이름이라
선언 대상이 아닙니다. 선언 형식은 [플러그인 개발 — 의존성](plugin-development.md#2-의존성-dependency)과 [선택 연동](plugin-development.md#선택-연동-integrations)에 있습니다.

`integrations` 로 선언한 확장의 API 를 조각이 부른다면(예: 회원가입 화면에 끼운 동의 조각의 약관 「보기」 단추가 페이지 모듈을 호출)
그 단추·데이터소스에 `{{_global.activeModules?.includes('{식별자}') ?? true}}` 를 함께 걸어, 대상 확장이 꺼진 사이트에서 빈 창·404 알림이
남지 않게 합니다(코어 7.1.4+, 옛 코어에서는 늘 참) — [전역 상태 — 시스템 주입 속성](../frontend/state-management.md#시스템-주입-속성).

### 조각의 전역 상태 키 접두 규칙

조각은 **남의 화면**에 끼워집니다. 그 화면도 전역 상태(`_global`)를 쓰므로, 조각이 무접두 이름(`grantTarget`, `cashReceiptForm` 등)을 쓰면 화면
주인이나 같은 화면의 다른 조각이 같은 이름을 쓰는 순간 서로의 값을 덮습니다 — 오류 없이 화면만 틀립니다.

조각이 쓰는 전역 키는 다음 중 하나여야 합니다.

| 허용 | 예 |
| --- | --- |
| 자기 접두 + 대문자 또는 `_` | `gdprGrantTargetKey`, `ecommerceCashReceiptForm` |
| 자기 manifest `state_contracts` 에 선언한 이름 | 쇼핑몰의 `preferredCurrency` |
| 코어 `plugins`·`modules` 의 자기 식별자 하위 | `plugins.sirsoft-ckeditor5` |

접두는 식별자의 vendor 뒤 이름에서 분류어(`pay_`, `message_`, `verification_`)를 뗀 camelCase 입니다(`sirsoft-gdpr` → `gdpr`,
`sirsoft-pay_kginicis` → `kginicis`). 이미 관례가 있는 확장은 그 접두를 씁니다(나이스페이먼츠 `nicepay`, 토스페이먼츠 `toss`,
비즈뿌리오 `bz`). 정적 검사가 조각 마크업(`resources/extensions/*.g7.html`)을 확인합니다. 다른 확장이 읽어야 하는
값이면 접두 대신 `state_contracts` 로 공개 계약을 선언합니다 — [전역 상태 공개 계약](plugin-development.md#전역-상태-공개-계약-state_contracts).

---

## 확장 타입

| 타입 | 키 | 설명 | 사용 시점 |
|------|-----|------|----------|
| **Overlay** | `target_layout` | 기존 레이아웃의 특정 컴포넌트 ID를 찾아 주입 | 특정 위치에 삽입/추가 |
| **Extension Point** | `extension_point` | 레이아웃에 사전 정의된 확장 포인트에 주입 | 확장용 영역이 미리 정의된 경우 |

---

## Extension 파일 위치

### 모듈

```
modules/
└── vendor-module/
    └── resources/
        └── extensions/           ← 확장 정의 디렉토리
            └── *.g7.html         ← 확장 소스 파일 (소스 SSoT · 문서 루트 <extension>)
```

### 플러그인

```
plugins/
└── vendor-plugin/
    └── resources/
        └── extensions/
            └── *.g7.html
```

### 템플릿 오버라이드

```
templates/
└── vendor-template/
    └── extensions/
        └── {module-identifier}/    ← 오버라이드 대상 확장
            └── *.g7.html           ← 오버라이드 소스 파일 (문서 루트 <extension>)
```

확장 주입 fragment 를 템플릿 판본으로 대체하는 것이므로 문서 루트는 원본과 같은 `<extension>` 입니다. `<override>` 는 **레이아웃** 대체(`layouts/overrides/`) 전용 루트입니다 ([layout-markup.md](../frontend/layout-markup.md) §문서 루트).

세 등록 경로(모듈 · 플러그인 · 템플릿 오버라이드)는 모두 같은 소스 선택 규약을 씁니다 — `.g7.html` 소스가 있으면 등록 시점에 메모리로 컴파일하고, 짝 마크업이 없는 `.json` 만 직접 읽습니다(`CollectsFragmentSources`).

---

## Overlay 확장

기존 레이아웃의 특정 컴포넌트를 찾아 UI를 주입합니다.

### JSON 스키마

```html
<extension target-layout="admin_user_form" priority="100">
  <inject target-id="section_marketing_consent" position="append"/>
</extension>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "target_layout": "admin_user_form",
  "injections": [
    {
      "target_id": "section_marketing_consent",
      "position": "append",
      "components": [...]
    }
  ],
  "data_sources": [...],
  "priority": 100
}
```

### 필드 설명

| 필드 | 필수 | 타입 | 설명 |
|------|------|------|------|
| `target_layout` | ✅ | string | 확장할 대상 레이아웃 이름 |
| `injections` | ✅ | array | 주입 정의 배열 |
| `injections[].target_id` | ✅ | string | 주입 대상 컴포넌트 ID |
| `injections[].position` | ✅ | string | 주입 위치 (아래 참조) |
| `injections[].components` | ✅ | array | 주입할 컴포넌트 배열 |
| `data_sources` | ❌ | array | 추가 데이터 소스 (선택) |
| `init_actions` | ❌ | array | 호스트 레이아웃 `init_actions` 뒤에 추가할 초기화 액션 배열 (선택). 모듈이 호스트가 모르는 `_global` 초기화(예: 모듈별 표시 통화 복원)를 기여할 때 사용. 호스트는 추가 단계의 존재/모듈을 모른다 |
| `priority` | ❌ | number | 우선순위 (기본값: 100, 낮을수록 먼저) |

> `init_actions` 병합은 **overlay(`target_layout`)** 확장에서 지원한다. 호스트 `init_actions` 배열 끝에 확장의 `init_actions` 가 순서대로 추가되므로, 호스트 초기화가 모두 끝난 뒤 확장 초기화가 실행된다. 모듈 비활성 시 그 확장 행 자체가 비활성화되어 추가 단계도 사라진다(호스트 레이아웃 수정 0). 모듈이 호출하는 핸들러는 모듈 소유 네임스페이스(`{module-id}.handlerName`)를 사용해 모듈 미설치 시 미등록 핸들러로 무동작하게 하는 것을 권장한다.

### 상속(extends) 체인 전파 — base 레이아웃 타겟 overlay

`target_layout` 이 다른 화면이 `extends` 로 상속하는 **공통/베이스 레이아웃**(예: `_user_base`, `_admin_base`)인 overlay 는, 그 base 를 상속하는 모든 자식 레이아웃(`home`, `shop/index` 등)을 서빙할 때도 적용된다.

서빙 파이프라인은 `extends` 를 해소해 자식 문서를 만들 때 상속한 base 이름들을 내부 메타로 보존하고, overlay 매칭 시 `[자식 레이아웃명] + 상속 체인` 전체를 대상으로 한다. 따라서 `_user_base` 를 `target_layout` 으로 하는 overlay(예: 헤더 슬롯 주입, `init_actions` 통화 복원)는 base 를 직접 서빙하지 않아도 자식 화면에 정상 주입된다. 다단계 상속(`A extends B extends _user_base`)도 체인 끝까지 전파된다.

```text
overlay(target_layout=_user_base) 주입
    ↓ (home extends _user_base 서빙 시)
home 화면에 _user_base 타겟 overlay 가 적용됨 (슬롯·init_actions 포함)
```

- Extension Point 는 병합된 컴포넌트 트리를 직접 스캔하므로 상속과 무관하게 항상 동작한다(이 전파는 overlay 매칭에만 해당).
- 같은 overlay 가 중복 적용되지 않도록 매칭 결과는 확장 ID 기준으로 합집합 후 `priority` 로 재정렬된다.
- 편집기에서 자식 라우트 레이아웃을 편집할 때, base 타겟 overlay 가 주입한 영역은 확장 출처 메타가 부여되어 확장 잠금 영역으로 표시된다(해당 overlay 자체의 편집 호스트는 base 레이아웃).

### partial 재사용은 전파되지 않는다 — 여러 화면이 쓰는 카드에는 슬롯을 쓴다

앞 절의 전파는 **`extends` 상속 체인**에만 해당한다. `partial` 로 마운트되는 공유 조각은
그 체인에 들어가지 않으므로, overlay 가 겨냥한 `target_id` 노드가 partial 안에 있으면
**그 partial 을 쓰는 다른 레이아웃에서는 주입이 일어나지 않는다.**

증상이 조용하다. 카드 자체는 정상으로 뜨고 주입 블록만 빠진 채 열리며, 매칭 실패는 브라우저에
오류도 경고도 콘솔 로그도 남기지 않는다(서버 로그에만 `Layout extension target not found` 경고가 남는다).
두 화면을 나란히 놓고 보기 전에는 드러나지 않는다.

**같은 파일을 한 화면의 여러 갈래에 include 해도 같다.** overlay 는 트리에서 `target_id` 가 일치하는 **첫 노드 하나**에만
들어간다. `sirsoft-basic` 의 글쓰기·글 상세는 같은 조각을 게시판 유형별 갈래(basic·gallery·card) 세 곳에 include 하므로,
그 안의 `parent_post_card`·`content_section`·`parent_post_html_content` 를 겨냥한 overlay 는 **basic 게시판에만** 들어간다.
글쓰기에는 `board_post_form_top`·`board_post_form_bottom`, 상세에는 `board_post_header_badges` 확장점을 쓴다 — 확장점은 같은
이름의 모든 자리를 채운다. 목록도 세 유형 파일이 한 화면에 함께 있으므로 행에는 `board_post_row_badges` 를 쓴다.
목록 검색 줄의 `board_search_field_select` 도 세 유형 파일에 같은 이름으로 있어, 이를 겨냥한 overlay 는 basic 목록에만 들어간다.

**찾는 범위**: overlay 는 레이아웃 `components` 트리를 먼저 찾고, 없을 때만 `modals` 갈래 창을 찾는다. 두 트리 모두 노드의 `children` 과 Modal 의 고정 하단(`props.footer`), 제목 앞뒤 붙임(`titlePrefix`, `titleSuffix`)까지 걷는다. 같은 `id` 가 두 트리에 함께 있으면 `components` 쪽 첫 노드 하나에만 들어간다.

반복 행이나 여러 자리에 들어가는 조각에 **고정 `data-ref` 를 쓰지 않는다.** 자리 수(행 수 × 갈래 수)만큼 같은 DOM id 가 생긴다.
id 가 필요하면 반복 문맥 값을 보간한다(예: `my_badge_{{extensionPointProps.context}}_{{extensionPointProps.postId}}`).
basic 목록과 마이페이지 스크랩은 PC·모바일 두 자리라 조각이 행마다 두 번 렌더되고 화면 폭에 따라 한쪽만 보인다.
카드·갤러리 목록은 카드 전체를 덮는 링크(`z-10`)가 위에 있으므로, 누를 수 있어야 하는 조각은 `relative z-20` 으로 올린다.

| 상황 | 방식 |
| --- | --- |
| 한 레이아웃(또는 그 상속 체인)에만 붙이는 주입 | overlay (`target_layout` + `target_id`) |
| **여러 레이아웃이 partial 로 공유하는 카드**에 붙이는 주입 | partial 안에 `type: extension_point` 슬롯을 두고 `extension_point` 로 주입 |

슬롯은 병합된 컴포넌트 트리를 직접 스캔하므로 그 카드가 서는 곳이면 어디든 함께 선다.
호스트 템플릿이 슬롯을 아직 두지 않았다면, 주입 대상을 늘리기 전에 그 partial 에 슬롯을
먼저 신설한다(내용을 복제해 화면마다 별도 주입 파일을 두면, 한쪽을 고칠 때 다른 쪽만 낡는다).

overlay 를 슬롯으로 **전환**할 때는 기설치본을 함께 본다. 확장 갱신은 등록과 "적용 불가"
정리만 하고 파일이 더 이상 선언하지 않는 대상의 행은 지우지 않으므로, 전환 뒤 구 overlay 행이
남아 원래 화면에 블록이 **두 번** 뜬다. 구행을 지우는 업그레이드 스텝을 함께 작성한다.

### position 옵션

| 값 | 설명 | 다이어그램 |
|-----|------|----------|
| `prepend` | 타겟 **앞에** 형제로 삽입 | `[NEW] [TARGET] [siblings...]` |
| `append` | 타겟 **뒤에** 형제로 삽입 | `[TARGET] [NEW] [siblings...]` |
| `prepend_child` | 타겟 children **맨 앞에** 삽입 | `TARGET { [NEW] [children...] }` |
| `append_child` | 타겟 children **맨 뒤에** 삽입 | `TARGET { [children...] [NEW] }` |
| `replace` | 타겟 **완전 교체** | `[NEW]` (기존 타겟 제거) |
| `inject_props` | 타겟 컴포넌트의 **props에 값 주입** | `TARGET.props ← injection.props` |

### inject_props 상세

`inject_props`는 기존 컴포넌트의 props에 값을 주입하는 특수 position입니다. `components` 필드 대신 `props` 필드를 사용합니다.

#### 병합 전략

| 전략 | 설명 | 예시 |
|------|------|------|
| `_append` | 배열 끝에 추가 | `tabs._append: [newTab]` → 기존 tabs 뒤에 추가 |
| `_prepend` | 배열 앞에 추가 | `tabs._prepend: [newTab]` → 기존 tabs 앞에 추가 |
| `_merge` | 객체 병합 (shallow) | `style._merge: {color: 'red'}` → 기존 style에 병합 |
| `_patch` | **목록 중 지목한 항목만** 교체 | `columns._patch: {by, items}` → 그 항목만 손대고 나머지는 보존 |
| (직접 값) | 스칼라 덮어쓰기 | `disabled: true` → 기존 값 대체 |

#### `_patch` — 목록에서 한 항목만 고치기

목록형 prop(`columns` · `tabs` 등)에서 **한 항목만** 바꿀 때 씁니다. 이것이 없으면 확장은
목록 전체를 복사해야 하는데, 그 복사본은 **만든 시점에 얼어붙습니다** — 호스트가 나중에
항목을 더해도 확장의 낡은 복사본이 그것을 덮어써 조용히 지웁니다.

```json
"columns": {
  "_patch": {
    "by": "field",
    "items": [{ "field": "payment_method", "width": "140px" }]
  }
}
```

- `by` 로 항목을 식별합니다. 값이 같은 항목에 **shallow 병합**되어 적지 않은 키는 보존됩니다.
- `by` 값이 기존에 없으면 목록 **끝에 추가**됩니다. 이때도 항목 안의 `_append`·중첩 `_patch` 는
  빈 대상에 적용한 결과로 풀려 들어갑니다(`{"_append": [a]}` → `[a]`) — 지시자 객체가 그대로 남지 않습니다.
- 항목 안 `_append`·`_patch` 의 대상이 표현식 문자열이면 덮어쓰지 않고 경고 로그만 남기고 건너뜁니다.
- 손대지 않은 항목은 그대로 남고 **순서와 개수도 보존**됩니다.
- 형식이 어긋나면(`by` 누락 등) **원본 목록을 그대로 둡니다.** 잘못 쓴 패치가 목록을 비우면
  그 화면이 통째로 사라지기 때문입니다.

##### 여러 확장이 같은 항목을 고칠 때 — `_append` 와 중첩 `_patch`

항목 안의 값을 그냥 적으면 **덮어쓰기**입니다. 그래서 확장 둘 이상이 같은 항목의 같은 키를
쓰면 **priority 가 가장 높은 하나만 남습니다.** 이때는 값을 `{"_append": [ … ]}` 로 적어
기존 배열 뒤에 덧붙이세요. 한 겹 더 들어가야 하면 값에 `_patch` 를 다시 씁니다.

```json
"columns": {
  "_patch": {
    "by": "field",
    "items": [{
      "field": "payment_method",
      "cellChildren": {
        "_patch": {
          "by": "id",
          "items": [{
            "id": "payment_method_cell",
            "children": { "_append": [ { "type": "basic", "name": "Span", "text": "…" } ] }
          }]
        }
      }
    }]
  }
}
```

> **호스트가 래퍼를 소유하게 하세요.** 확장이 각자 래퍼를 만들어 통째로 넣으면 서로 지웁니다.
> 호스트 레이아웃이 래퍼와 기본 내용을 갖고 확장은 그 안에 `_append` 만 하면, 확장이 몇 개든
> 공존합니다. 이때 확장이 지목하는 `id` 는 **공개 앵커**이므로 호스트가 함부로 바꾸면 안 됩니다.
>
> 실제로 결제 플러그인 3종이 주문목록 「결제수단」 칸에 각자 배지를 달았는데, 덮어쓰기 탓에
> 하나만 남아 그 하나가 나머지 몫까지 대신 그려 주는 우회가 생겼습니다. 그 우회는 남의
> 플러그인이 선언한 데이터소스를 참조해야 해서, 그 플러그인이 없는 사이트에서는 미정의
> 참조가 됐습니다.

#### inject_props 예시: 탭에 항목 추가

```html
<extension target-layout="admin_user_detail" priority="100">
  <inject target-id="user_detail_tabs" position="inject_props">
    <props>
      <prop name="tabs">
        <append>
          <item id="ext_verification" label="$t:admin.users.form.sections.verification_info" iconName="shield"/>
        </append>
      </prop>
    </props>
  </inject>
  <inject target-id="extension_tab_content" position="append_child">
    <div data-ref="ext_verification_content" data-if="{{(_global.activeUserDetailTab || query.tab || 'basic') === 'ext_verification'}}"/>
  </inject>
</extension>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "target_layout": "admin_user_detail",
  "injections": [
    {
      "target_id": "user_detail_tabs",
      "position": "inject_props",
      "props": {
        "tabs": {
          "_append": [
            {
              "id": "ext_verification",
              "label": "$t:admin.users.form.sections.verification_info",
              "iconName": "shield"
            }
          ]
        }
      }
    },
    {
      "target_id": "extension_tab_content",
      "position": "append_child",
      "components": [
        {
          "id": "ext_verification_content",
          "type": "basic",
          "name": "Div",
          "if": "{{(_global.activeUserDetailTab || query.tab || 'basic') === 'ext_verification'}}",
          "children": [...]
        }
      ]
    }
  ],
  "priority": 100
}
```

#### 주의사항

- `inject_props`일 때 `components` 필드는 무시됩니다
- 대상 prop이 표현식 문자열인 경우 `_append`/`_prepend`/`_merge`/`_patch` 적용이 불가하며, 경고 로그가 기록됩니다
- `_append`와 `_merge` 등 여러 전략을 하나의 prop에 혼합 사용할 수 없습니다 (첫 번째 매칭 전략 우선)
- 목록형 prop을 통째로 적어 넣지 마세요 — 그 복사본은 만든 시점에 얼어붙어, 호스트가 나중에
  더한 항목을 조용히 지웁니다. 한 항목만 고칠 때는 `_patch` 를 쓰세요
- 여러 확장이 같은 자리를 함께 쓸 수 있는 곳(셀 배지 등)이면 덮어쓰기 대신 `_append` 를 쓰고,
  래퍼는 호스트가 소유하게 하세요 (위 「여러 확장이 같은 항목을 고칠 때」 참고)

### 예시: 사용자 폼에 알림 설정 추가

> 아래는 Overlay 주입 문법을 보이는 예시다. 회원 폼(가입, 내 정보, 관리자 회원 폼)에 **입력 칸을 더하는 용도**라면 조각을 붙이지 말고 회원 항목으로 선언한다([field-sets.md](field-sets.md)). 선언한 항목은 조각 없이 네 화면에 그려지고 검증과 저장도 코어가 맡는다. 번들 게시판의 알림 설정도 7.2.0 부터 조각이 아니라 항목 선언이다.

> 예시의 클래스는 게시판 모듈 앞글자(`assets.css.namespace: "board"`)를 붙인 접두 빌드 클래스(`board:…`)다. 확장이 주입하는 조각도 확장 화면이므로 템플릿 CSS 가 아니라 확장 자기 CSS 로 그린다 — [확장 CSS 자기 공급 규약](module-assets.md#확장-css-자기-공급-규약).

```html
<extension target-layout="admin_user_form" priority="100">
  <inject target-id="section_marketing_consent" position="append">
    <div data-ref="section_notification_settings" class="board:bg-white board:dark:bg-gray-800 board:border board:border-gray-200 board:dark:border-gray-700 board:rounded-lg board:p-6 board:mb-6">
      <div class="board:flex board:items-center board:justify-between board:mb-4">
        <h3 class="board:text-lg board:font-semibold board:text-gray-900 board:dark:text-white">$t:sirsoft-board.admin.users.form.sections.notification_settings</h3>
        <extension-badge type="module" identifier="sirsoft-board" installedModules="{{_global.installedModules}}"/>
      </div>
      <input type="checkbox" name="notify_post_complete" checked="{{_local.form?.notify_post_complete ?? false}}"/>
    </div>
  </inject>
</extension>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "target_layout": "admin_user_form",
  "injections": [
    {
      "target_id": "section_marketing_consent",
      "position": "append",
      "components": [
        {
          "id": "section_notification_settings",
          "type": "basic",
          "name": "Div",
          "props": {
            "className": "board:bg-white board:dark:bg-gray-800 board:border board:border-gray-200 board:dark:border-gray-700 board:rounded-lg board:p-6 board:mb-6"
          },
          "children": [
            {
              "type": "basic",
              "name": "Div",
              "props": {
                "className": "board:flex board:items-center board:justify-between board:mb-4"
              },
              "children": [
                {
                  "type": "basic",
                  "name": "H3",
                  "props": {
                    "className": "board:text-lg board:font-semibold board:text-gray-900 board:dark:text-white"
                  },
                  "text": "$t:sirsoft-board.admin.users.form.sections.notification_settings"
                },
                {
                  "type": "composite",
                  "name": "ExtensionBadge",
                  "props": {
                    "type": "module",
                    "identifier": "sirsoft-board",
                    "installedModules": "{{_global.installedModules}}"
                  }
                }
              ]
            },
            {
              "type": "basic",
              "name": "Input",
              "props": {
                "type": "checkbox",
                "name": "notify_post_complete",
                "checked": "{{_local.form?.notify_post_complete ?? false}}"
              }
            }
          ]
        }
      ]
    }
  ],
  "priority": 100
}
```

---

## Extension Point 확장

레이아웃에 미리 정의된 확장 포인트에 컴포넌트를 주입합니다.

### 지원 위치

Extension Point는 레이아웃의 다음 섹션에서 사용할 수 있습니다:

| 위치           | 지원 | 설명                                 |
|----------------|------|--------------------------------------|
| `components`   | ✅   | 메인 컴포넌트 트리 (기본)            |
| `modals`       | ✅   | 모달 내부 컴포넌트 트리 (v1.17.0+)   |
| 반복 렌더 템플릿 | ✅ | DataGrid·CardGrid 의 셀 템플릿(`props.columns[].cellChildren`·`props.cardColumns[].cellChildren`), 확장 행·하위 행 템플릿(`props.expandChildren`·`props.subRowChildren`) (7.1.0+) |
| 끌어 정렬 행 템플릿 | ✅ | `<sortable>` 의 `<item-template>`(노드의 `itemTemplate`) (7.2.0+) |

```text
v1.17.0 이전: modals 내부의 extension_point는 처리되지 않았음
✅ v1.17.0+: components와 modals 양쪽 모두 재귀적으로 extension_point 처리
✅ 7.1.0+: 셀·확장 행 템플릿(props 안에 실리는 트리) 안의 extension_point 도 처리
✅ engine-v1.73.0+: 프런트 반복 렌더러(renderItemChildren)가 셀 안 확장점을 행 컨텍스트로 그린다
   (호스트 <div> 규칙은 DynamicRenderer 와 공용 — 그 이전 엔진은 「컴포넌트를 찾을 수 없습니다」 로 버렸다)
```

#### 템플릿이 열어 두어야 하는 확장점

번들 모듈·플러그인의 조각은 아래 확장점에 붙는다. 템플릿을 직접 만들거나 고칠 때 이 자리를 지우면 그 조각은 등록 단계에서
빠지고 화면에는 오류 없이 그 표시만 사라진다. 이름은 바꾸지 않는다. 관리자 템플릿의 자리는
[admin-template-contract.md](admin-template-contract.md#조각-앵커) 에 따로 정리했다.

사용자 템플릿(기준 구현 `sirsoft-basic`):

| 확장점 | 놓는 곳 | 붙는 확장 | 빠지면 |
| --- | --- | --- | --- |
| `mypage_order_payment_provider_slot` (7.1.0+) | 내 주문·비회원 주문·신청서 상세의 결제 정보 카드 | 결제 플러그인 4종(KG이니시스·NHN KCP·나이스페이먼츠·토스페이먼츠) | 가상계좌 입금 안내(계좌·금액·기한)·매출전표·영수증 링크가 보이지 않는다 |
| `mypage_order_cash_receipt_slot` | 같은 결제 정보 카드 | 이커머스 | 현금영수증 카드가 보이지 않는다 |
| `withdraw_warnings` (7.1.0+) | 회원 탈퇴 확인 창의 경고 목록 | 이커머스 | 「환불로 받은 마일리지도 탈퇴하면 소멸」 경고가 빠진다 |
| `shop_checkout_cash_receipt_slot` | 주문서 결제 영역 | 이커머스 | 주문서에서 현금영수증을 신청할 수 없다 |
| `shop_checkout_extensions` | 주문서 화면(모달 자리) | 토스페이먼츠 | 결제 실패·취소 안내 창이 뜨지 않는다 |
| `address_search_slot` | 배송지·회원정보의 주소 입력 칸(5곳) | 다음 우편번호 | 주소 검색 단추가 없다 |
| `html_content` | 페이지 본문·약관·개인정보 창, 게시글 본문·원글·답글, 글쓰기의 원글 미리보기 | 편집기 플러그인(CKEditor5) | 편집기 본문 서식(`ck-content`)이 빠진 채 기본 HTML 로 보인다. 대체 조각은 호스트가 넘긴 표시 옵션(`content`·`isHtml`·`purifyConfig`·`imageSizes`·`ugcLinks`)을 빠짐없이 `extensionPointProps` 로 받아 넘긴다 — `ugcLinks` 를 빠뜨리면 회원 본문 링크의 rel 정리가 꺼진다 |
| `html_editor` | 글쓰기 본문 입력 칸 | 편집기 플러그인(CKEditor5) | 본문이 서식 편집기 대신 기본 입력 칸으로 나온다 |
| `attachment_uploader` (7.2.0+) | 게시판 글쓰기 첨부, 마이페이지 클레임 신청 사진·리뷰 작성 사진(선택형). 속성 `uploader`(업로더 계약)와 기본 업로더 이벤트와 같은 콜백을 넘긴다 | 업로더 플러그인(번들 사용처 없음) | 업로더 플러그인을 켜도 그 칸은 기본 업로더 그대로다. 계약은 [attachment-uploader.md](attachment-uploader.md) |
| `identity_provider_ui:provider` | 본인인증 요구 창(`_user_base` 모달) | 본인인증 플러그인 2종(KG이니시스·NHN KCP) | 본인인증 창에 제공자 인증 단추가 없다 |
| `home_hero` (7.2.0+) | 사이트 홈 본문 맨 위(본문 상자 밖 전폭 슬롯 `page_top`). 본문 상자 클래스를 속성 `contentClass`·`contentClassTablet`·`contentClassDesktop` 으로 넘긴다 | 히어로섹션 | 사이트 홈 상단 배너 슬라이더가 보이지 않는다 |
| `home_content_top` (7.2.2+) | 사이트 홈 본문 상자 **안** 맨 앞(환영 카드 위). 본문 상자 안이므로 본문 상자 클래스 속성은 넘기지 않는다 | 페이지(화면 노출) | 운영자가 「홈 본문 위」에 올린 페이지 본문이 보이지 않는다. 관리자 「페이지 › 화면 노출」에는 「지금 쓰는 사이트 템플릿에서 이 자리를 찾지 못했습니다」가 뜬다 |
| `home_content_bottom` (7.2.2+) | 사이트 홈 본문 상자 안 맨 뒤(방문자 카운터 앞) | 페이지(화면 노출) | 「홈 본문 아래」에 올린 페이지 본문이 보이지 않는다 |
| `shop_hero` (7.2.0+) | 쇼핑몰 메인 본문 맨 위(본문 상자 밖 전폭 슬롯 `page_top`). 속성은 `home_hero` 와 같다 | 히어로섹션 | 쇼핑몰 메인 상단 배너 슬라이더가 보이지 않는다 |
| `board_hero` (7.2.0+) | 게시판 목록 본문 맨 위(본문 상자 밖 전폭 슬롯 `page_top`). 속성은 `home_hero` 와 같다 | 히어로섹션 | 게시판별로 정한 배너가 보이지 않는다 |
| `product_hero` (7.2.0+) | 상품 상세 본문 맨 위(같은 슬롯). 속성은 `home_hero` 와 같다 | 히어로섹션 | 상품별로 정한 배너가 보이지 않는다 |
| `category_hero` (7.2.0+) | 쇼핑몰 카테고리 본문 맨 위(같은 슬롯). 속성은 `home_hero` 와 같다 | 히어로섹션 | 카테고리별로 정한 배너가 보이지 않는다 |
| `user_global_overlay` | `_user_base` 끝 | GDPR · 팝업 | 쿠키 동의 배너·공지 팝업 레이어가 뜨지 않는다 |
| `user_global_footer` | `_user_base` 푸터 바로 뒤 | 쇼핑몰(사업자 정보 — 상호·사업자번호·통신판매업 신고번호 등 법정 표시) | 쇼핑몰 사업자 정보 등 푸터 아래 정보 영역을 붙일 곳이 없다 |
| `board_post_row_badges` (7.1.1+) | 글이 보이는 모든 목록의 제목 바로 뒤 — 게시판 목록 세 유형(basic 은 PC·모바일 두 자리), 홈 최근 글·게시판 요약, 인기글, 통합 검색(전체·글 탭), 회원 글·회원 프로필, 마이페이지 내 글·스크랩(PC·모바일) | (번들 사용처 없음 — 확장 공용 자리) | 글마다 표시(언어·상태 배지 등)를 붙일 곳이 없다 |
| `board_post_header_badges` (7.1.1+) | 글 상세 제목 바로 뒤(게시판 유형 세 갈래 모두) | (번들 사용처 없음) | 상세 제목 옆 표시를 붙일 곳이 없다 |
| `board_comment_row_badges` (7.1.1+) | 글 상세 댓글 머리 줄(작성자·시각 옆), 마이페이지 내 댓글의 원글 제목 뒤 | (번들 사용처 없음) | 댓글마다 표시를 붙일 곳이 없다 |
| `board_post_form_top` (7.1.1+) | 글쓰기 폼 맨 위(검증 오류 상자 아래, 작성자 정보 앞) | (번들 사용처 없음) | 글쓰기에 입력칸을 더할 곳이 없다 |
| `board_post_form_bottom` (7.1.1+) | 글쓰기 폼 맨 아래(취소·저장 단추 바로 위) | (번들 사용처 없음) | 동의 문구·부가 입력칸을 더할 곳이 없다 |
| `auth_login_extensions` (7.2.0+) | 로그인 화면, 로그인 폼 바로 뒤 | 소셜 로그인, SSO | 로그인 화면에 소셜·회사 계정 로그인 단추가 없다 (옛 템플릿은 [호환 심](#옛-템플릿-호환-심-720)이 채운다) |
| `auth_register_extensions` (7.2.0+) | 가입 화면, 가입 폼 바로 앞 | 소셜 로그인 | 가입 화면에 소셜 가입 단추가 없다 (호환 심이 채운다) |
| `mypage_reauth_methods` (7.2.0+) | 정보 수정 진입 확인, 비밀번호 없는 회원의 재확인 안내 자리 | 소셜 로그인 | 메일을 받을 수 없는 비밀번호 없는 회원이 「소셜 계정으로 다시 확인」을 못 본다 (호환 심이 채운다) |
| `mypage_change_password_reauth` (7.2.0+) | 비밀번호 변경, 비밀번호 없는 회원의 첫 설정 재확인 안내 자리 | 소셜 로그인 | 같은 회원이 비밀번호 첫 설정 전 재확인 단추를 못 본다 (호환 심이 채운다) |
| `member_field_input` | 회원 항목을 그리는 조각(가입, 내 정보, 추가 정보 입력, 소셜과 SSO 가입 창, 게시판 비회원 입력, 주문서 추가 입력)에서 `renderer` 가 `extension` 인 항목 자리. 속성 `field`, `error`, `disabled`, `formKey` 를 넘긴다 | (번들 사용처 없음. 회원 항목 유형을 더한 확장의 자리) | 확장이 더한 유형의 항목에 입력칸이 없다. 계약은 [user-template-contract.md](user-template-contract.md#회원-항목-확장점-2종) |

- `html_editor` 의 props(7.1.5): `name`·`content`/`value`·`isHtml`·`multilingual`·`placeholder`·`label`·`rows`·`disabled`/`readOnly`·`showHtmlModeToggle`, 그리고 **`mediaUpload`** — 본문 미디어 업로드 계약(`ContentMediaUploadTarget` 또는 `null`). 편집기 플러그인은 이 값을 읽기만 하고, 없으면 종전 동작이다. 형식·서버 도구는 [본문 미디어 업로드 계약](content-media.md).
- `attachment_uploader` 의 props(7.2.0): **`uploader`** — 첨부 업로더 계약(버전 1: 업로드 주소·정책·컬렉션·초기 파일·업로드 신호 이름 등). 기본 업로더는 `default` 에 있고, 업로더 플러그인은 `mode="replace"` 로 바꾼다. 관리자 템플릿의 같은 자리(환경설정 일반·SEO)와 모듈·플러그인 화면 전체 목록, 플러그인 규약은 [첨부 업로더 확장점](attachment-uploader.md).
- 페이지 노출 자리(`home_content_top`·`home_content_bottom`) 목록은 고정이 아니다 — 확장이 필터 `sirsoft-page.placement.registered_positions` 로 자리를 더하고, 화면 레이아웃에 그 자리 키와 같은 이름의 빈 확장점을 두면 페이지 모듈이 내장 자리와 같은 출력으로 채운다. 쇼핑몰 메인이나 게시판 목록 본문에 같은 자리가 필요하면 같은 모양으로 연다. 7.2.1 이전 기본 템플릿을 복사해 만든 템플릿에는 이 자리가 없어 올린 페이지가 오류 없이 보이지 않을 뿐이며, 홈 레이아웃 본문 맨 앞과 맨 뒤에 위 확장점을 넣으면 된다(호환 심은 없다). 계약은 페이지 모듈 문서 「다른 확장이 자리를 더할 때」.
- 슬롯형 확장점은 `<extension-point name="…"><default/></extension-point>` 로 둔다. 주입이 없으면 아무것도 그리지 않는다.
- 메뉴 겹침(`home_hero`·`shop_hero` 를 여는 템플릿 선택 계약, 7.2.0+): 맨 위 배너가 `<html data-header-overlay="dark|light">`(배너 바탕 밝기)를 달면 템플릿은 보이는 헤더 높이를 `--g7-header-height`(px)로 문서 뿌리에 알리고, 배너 자리를 그만큼 위로 당겨 헤더를 배너 위에 투명하게 겹친다(글자는 dark → 흰색, light → 검은색, 스크롤하면 원래 배경). 배너는 이 값만큼 문구를 아래에서 시작한다. 지원하지 않는 템플릿은 아무것도 하지 않으면 된다 — 변수가 없어 배너가 겹침 없이 그려진다. sirsoft-basic 구현: `templates/_bundled/sirsoft-basic/src/support/headerOverlay.ts`·`templates/_bundled/sirsoft-basic/src/styles/main.css`.
- 모달 안의 목록(예: 탈퇴 경고)은 노드 id 를 겨냥하는 Overlay 가 닿지 않으므로 확장점으로 연다.
- 표시 분기(결제수단·PG·발급 상태 등)는 주입하는 쪽이 조건으로 처리한다 — 템플릿은 자리만 둔다.

##### 사용자 템플릿의 표준 앵커 id

확장점이 아니라 노드 id(`target_id`)로 겨냥하는 자리다. 가입·내 정보 화면에 여섯 개, 주문 완료와 머리글에 하나씩 있고, 사용자 템플릿이 이 id 의 노드를 두지 않으면 그 자리에 붙는 조각이 빠진다. 조건으로 감춰도 노드는 트리에 남겨 둔다. 화면별 문맥과 회원 항목을 그리는 약속은 [user-template-contract.md](user-template-contract.md) 에 정리했다.

| 앵커 id | 대상 화면 | 놓는 곳 | 붙는 확장 | 빠지면 |
| --- | --- | --- | --- | --- |
| `register_extension_fields` | `auth/register` | 가입 폼의 회원 항목 뒤, 약관 동의 줄 앞 | (번들 사용처 없음. 확장 공용 자리) | 가입 폼에 칸을 더할 곳이 없다 |
| `register_privacy_agreement` | `auth/register` | 가입 폼의 개인정보 동의 줄 | (번들 사용처 없음) | 동의 줄 뒤에 줄을 더할 곳이 없다 |
| `profile_bio_card` | `mypage/profile-edit` | 내 정보 수정의 서명과 자기소개 카드 | (번들 사용처 없음) | 내 정보 수정에 카드를 더할 곳이 없다 |
| `profile_view_bio_card` | `mypage/profile` | 내 정보 보기의 서명과 자기소개 카드 | 소셜 로그인, GDPR, SSO, 본인인증 플러그인 2종(KG이니시스, NHN KCP) | 연결 계정, 개인정보, 회사 계정, 본인인증 카드가 보이지 않는다 |
| `mypage_tab_content` | 마이페이지 탭 화면 전부 | 탭 내비게이션 아래 본문 | 이커머스(`mypage/profile` 의 마일리지 카드, 배송지 카드) | 마일리지와 배송지 카드가 보이지 않는다. 탭 전환 표시가 본문 대신 화면 전체를 덮는다 |
| `profile_security_card` (7.2.1+) | `mypage/profile` | 내 정보 보기의 보안 카드(비밀번호) | 2단계 인증(TOTP. 카드 안 맨 뒤 자식으로) | 2단계 인증 등록 카드가 보이지 않는다. 등록을 필수로 정한 사이트에서는 회원이 로그인을 마칠 수 없다 |
| `order_complete_payment_summary` (7.1.0+) | `shop/order_complete` | 주문 완료의 결제 금액 요약(조각은 마지막 자식으로 붙는다) | 결제 플러그인 3종(KG이니시스·NHN KCP·나이스페이먼츠) | 주문 완료 화면에 영수증·매출전표·가상계좌 안내가 보이지 않는다 |
| `header_currency_inject_anchor` | `_user_base` | 본문 최상위의 빈 노드. 여기 붙은 통화 선택은 슬롯 `header_currency` 로 등록되어 머리글과 모바일 서랍이 그린다 | 이커머스 | 머리글에 통화·배송 국가 선택이 보이지 않는다 |

회원 한 사람에게 딸린 값을 받으려는 확장은 이 앵커에 조각을 붙이는 대신 회원 항목으로 선언한다. 선언한 항목은 가입, 내 정보, 관리자 회원 화면에 함께 나타난다. 번들 확장의 게시판 알림 수신, 이커머스 결제 통화와 배송 국가, 마케팅 동의가 이 방식으로 옮겨졌다.

##### 옛 템플릿 호환 심 (7.2.0+)

7.1.x 기본 템플릿을 복사해 만든 템플릿에는 위 표의 7.2.0 확장점과 로그인 인계 교환(`loginHandoff` 초기화)이 없다. 그대로면
소셜 로그인·SSO 단추가 안 그려지고, 외부 인증이 돌려보낸 `?login_handoff=` 를 교환하지 못해 로그인이 끝나지 않으며, 비밀번호 없는
회원이 정보 수정 진입 확인·비밀번호 첫 설정에서 막힌다. 코어(`App\Support\LayoutCompat\LegacyContractShim`)가 서빙 때 그 화면에만
빠진 자리를 채운다. 원본 레이아웃(파일·DB)은 바꾸지 않고, 편집 모드 응답에는 적용하지 않는다.

| 화면 | 판별(없을 때만) | 기준 폼(구조로 찾음) | 채우는 것 |
| --- | --- | --- | --- |
| `auth/login`·`admin_login` | 확장점·`loginHandoff` | `login` 액션을 가진 Form | 폼 뒤 확장점, 초기화 끝에 인계 교환(응답 분기는 그 폼의 `login` 분기를 빌린다) |
| `auth/register` | `auth_register_extensions` | `dataKey`/`id` 가 `registerForm` 인 Form | 폼 앞 확장점 |
| `mypage/profile-edit` | `mypage_reauth_methods` | `/api/me/verify-password` 를 부르는 Form | 그 폼은 비밀번호 있는 회원에게만, 비밀번호 없는 회원에게 「본인 확인 계속하기」와 확장점, `?verification_token=` 교환 초기화 |
| `mypage/change-password` | `mypage_change_password_reauth` | `/api/me/password` 를 부르는 Form | 비밀번호 없는 회원에게 현재 비밀번호 칸을 숨기고, 폼 앞에 첫 설정 안내와 확장점 |
| `admin_dashboard` (7.2.2+) | 노드 `dashboard_extension_tab_content` | 옛 확장점 `admin_dashboard_commerce`·`admin_dashboard_community` | 그 확장점 앞에 확장 구역 자리 — 탭 자리가 없는 7.2.1 복사본에서도 구역 자리로 옮긴 확장 구역(게시판·이커머스)을 전처럼 그린다. 바로가기 탭 항목은 붙을 곳이 없어 생략. 옛 확장점이 없는 대시보드는 건드리지 않는다 |

- 확장 조각 등록 판정은 이 확장점들에 한해 호스트 화면(위 표)이 있으면 확장점이 없어도 등록한다 — 서빙 때 심이 만든 자리에 붙는다.
- 기준 폼을 못 찾으면(크게 고친 복사 템플릿) 넣지 않고 경고 로그를 (템플릿, 화면, 앵커)마다 한 번 남긴다. 화면은 오늘과 같다.
- 이 보완을 원하지 않는 템플릿은 그 확장점을 직접 둔다(예: `<extension-point name="auth_login_extensions" data-if="{{false}}"/>`).
- 안내 문구는 어느 템플릿에서나 보이는 코어 키 `core.compat.*` 를 쓴다.
- 회원 항목 조각(`partials/member/_member_fields`)과 그 확장점(`member_field_input`, 관리자 `member_field_type_options`)은 심이 채우지 않는다. 대신 서버가 회원 폼 요청(가입, 내 정보 수정, 관리자 회원 추가와 수정)에 정의 버전 `fields_version` 이 없으면 옛 화면으로 보고, 그 화면에 입력칸이 없던 항목(운영자 추가 항목, 확장 선언 항목, 7.1.x 화면에 없던 기본 항목)의 필수 규칙을 값을 보냈을 때만 건다. 추가 정보 입력 대기 표시는 남기지 않는다. 표는 [user-template-contract.md](user-template-contract.md#옛-화면-호환-71x-템플릿).

##### 게시판 확장 자리 5종의 props

게시판 자리는 화면마다 반복 변수 이름(`post`·`item`·`comment`)과 응답 모양이 다르다. 그래서 확장점이 **정규화한 props** 를
넘기고, 조각은 화면을 몰라도 같은 이름으로 읽는다(`{{extensionPointProps.postId}}`).

| 확장점 | props | `context` 값 |
| --- | --- | --- |
| `board_post_row_badges` | `post`(행 원본) · `postId` · `boardSlug` · `context` | `board_list`(목록 세 유형 공통) · `popular` · `home_recent` · `home_board_summary` · `user_posts` · `user_profile_recent` · `mypage_posts` · `mypage_scrap` · `search_all` · `search_posts` |
| `board_post_header_badges` | `post`(상세 응답의 `data`) · `postId` · `boardSlug` · `context` | `board_show` |
| `board_comment_row_badges` | `commentData`(행 원본) · `commentId` · `postId` · `boardSlug` · `context` | `board_show_comment` · `mypage_comments` |
| `board_post_form_top` · `board_post_form_bottom` | `mode`(`create`·`reply`·`edit`) · `boardSlug` · `postId`(새 글은 `null`) · `board`(글쓰기 틀 응답의 게시판) | — |

- 마이페이지 스크랩의 행 원본 `id` 는 스크랩 번호다. 글 번호는 `postId` 로 읽는다. 내 댓글 목록의 글 번호도 `postId` 로 읽는다.
- 댓글 행 원본은 `comment` 가 아니라 `commentData` 다 — 화면 응답은 props 의 `comment` 키를 개발자 주석으로 보고 지운다.
- 글쓰기 자리에 끼운 입력칸이 이름(`name`)으로 값을 쓰면 글쓰기 폼 상태(`_local.form`)에 들어가고, 저장 요청 본문에 함께 실린다.
  서버에 저장하는 것은 게시판 모듈 훅의 몫이다(모르는 키는 저장하지 않고 무시한다).
- 호스트는 `<div class="contents" data-extension-point="이름">` 로 렌더된다. 상자를 만들지 않으므로 제목 줄 흐름을 깨지 않고,
  주입이 없을 때 행 높이도 그대로다. 자리를 CSS·테스트로 찾을 때는 `[data-extension-point="이름"]` 을 쓴다(검색 봇 화면의
  HTML 에는 이 표지가 실리지 않는다).

#### 셀 템플릿 안의 확장점

목록의 한 칸에 확장이 표시를 덧붙여야 할 때(예: 주문 목록 결제수단 칸의 결제 플러그인 배지), 컬럼 배열을
`inject_props` 로 통째로 덮지 말고 호스트가 그 칸에 확장점을 연다. 컬럼 배열을 덮으면 확장이 컬럼 전체의
사본을 들고 있어야 하고, 호스트가 컬럼을 고치면 그 사본에 묻혀 화면에서 사라진다. 여러 확장이 같은 배열을
덮으면 우선순위가 가장 높은 하나만 남는다.

```html
<column field="payment_method" header="$t:sirsoft-ecommerce.admin.order.column.payment_method">
  <cell>
    <div class="ecommerce-stack-flush">
      <span>{{row.payment?.payment_method_label}}</span>
      <extension-point name="admin_order_list_payment_method_badges"/>
    </div>
  </cell>
</column>
```

- 셀 템플릿은 행마다 렌더되므로 주입 컴포넌트는 `row` 문맥을 그대로 읽는다(`{{my_map.data?.[row.order_number]}}`).
- 주입 조각의 `data_sources` 는 셀이 아니라 레이아웃에 한 번 병합된다 — 행마다 다시 부르지 않는다.
- 확장점 호스트는 빈 `<div>` 로 렌더된다. 주입이 없는 행에서도 자리를 차지하지 않도록 간격·구분선은
  호스트 셀이 아니라 주입 컴포넌트 쪽에 둔다.
- 여러 확장이 같은 칸에 붙으므로 주입 컴포넌트는 자기 행에서만 보이게 조건(`data-if`)을 건다.

### 레이아웃에서 Extension Point 정의

```html
<layout name="admin_user_form" version="1.0.0">
  <div data-ref="user_form_container">
    <extension-point name="user_form_additional_fields" data-ref="ext_user_form_additional_fields">
      <prop name="readOnlyFields">
        <item>zipcode</item>
        <item>address</item>
      </prop>
      <default/>
      <callback name="onAddressSelect">
        <set-state target="local" form.zipcode="{{$event.zipcode}}"/>
      </callback>
    </extension-point>
  </div>
</layout>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "layout_name": "admin_user_form",
  "components": [
    {
      "id": "user_form_container",
      "type": "basic",
      "name": "Div",
      "children": [
        {
          "id": "ext_user_form_additional_fields",
          "type": "extension_point",
          "name": "user_form_additional_fields",
          "default": [],
          "props": {
            "readOnlyFields": ["zipcode", "address"]
          },
          "callbacks": {
            "onAddressSelect": { "handler": "setState", "params": { "target": "local", "form.zipcode": "{{$event.zipcode}}" } }
          }
        }
      ]
    }
  ]
}
```

#### Extension Point 데이터 전달 (engine-v1.28.0+)

| 필드 | 타입 | 설명 |
|------|------|------|
| `props` | object | 주입 컴포넌트에 전달할 데이터. 표현식 평가됨. 플러그인에서 `{{extensionPointProps.xxx}}`로 접근 |
| `callbacks` | object | 주입 컴포넌트에 전달할 액션 객체. 평가 없이 그대로 전달. 플러그인에서 `{{extensionPointCallbacks.xxx}}`로 접근 |

전달된 값은 주입 컴포넌트와 그 **자손 전체**에서 참조할 수 있습니다.

#### 검색 봇 화면에서의 동작

일반 화면과 봇용 화면(SEO)은 같은 레이아웃을 각각 렌더합니다. 확장 포인트 데이터 전달의 지원 범위는 두 화면이 다릅니다. 봇 화면의 `props` 해석은 **7.0.6** 부터 동작합니다 — 그 이전 버전에서는 확장이 교체한 영역이 봇에게 빈 요소로 나갔습니다.

| 항목 | 일반 화면 | 봇 화면 |
|------|----------|--------|
| `{{extensionPointProps.xxx}}` | 해석됨 | 해석됨 |
| `{{extensionPointCallbacks.xxx}}` | 해석됨 | **해석되지 않음** |

봇 화면에는 액션 실행기가 없으므로 콜백은 의도적으로 전달하지 않습니다. **검색 결과에 노출되어야 할 내용을 콜백 경유로 만들지 마세요** — 봇에게는 빈 값이 됩니다. 본문·제목처럼 색인되어야 하는 값은 `props` 로 전달합니다.

사용자 작성 콘텐츠를 넘기는 확장 포인트라면 콘텐츠와 함께 **평문/HTML 판정 값(`isHtml`)도 전달**하세요. 두 화면 모두 이 값에 따라 평문으로 이스케이프하거나 위험 요소를 제거한 뒤 출력합니다. 판정 값을 넘기지 않으면 HTML 로 간주됩니다.

봇 화면의 노드 문법 지원 범위 전체는 [seo-system.md "SEO 렌더러 지원 노드 키"](../backend/seo-system.md)를, 정화 규칙은 같은 문서의 "봇 화면의 HTML 정화" 를 참조하세요.

### 모듈에서 Extension Point에 주입

```html
<extension extension-point="user_form_additional_fields" mode="replace" priority="100">
  <div data-ref="custom_field_section"/>
</extension>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "extension_point": "user_form_additional_fields",
  "mode": "replace",
  "components": [
    {
      "id": "custom_field_section",
      "type": "basic",
      "name": "Div",
      "children": [...]
    }
  ],
  "data_sources": [...],
  "priority": 100
}
```

#### 확장점 호스트 id 와 조각의 DOM id (engine-v1.99.0+)

확장점 호스트에는 비어 있지 않은 노드 id(`data-ref`)를 반드시 답니다. 반복 안의 확장점이면 그 반복의 변수로 보간합니다(`data-ref="ext_board_post_row_badges_{{post.id}}"`). 감사 규칙이 호스트 id 누락을 오류로 막습니다.

같은 조각이 한 화면의 여러 확장점에 주입될 수 있으므로(게시글 본문과 답글마다의 확장점, 목록 행마다의 확장점), 엔진은 **조각의 정적 노드 id 를 DOM 에서 `{원래 id}__{호스트 id}` 로 출력합니다.** 위 예시의 `custom_field_section` 은 DOM 에서 `custom_field_section__ext_user_form_additional_fields` 가 됩니다.

- 보간한 노드 id(`{{…}}`)와 조각이 직접 지정한 `id` 속성(마크업 `id="…"`)은 바뀌지 않습니다.
- 서버의 `target_id` 주입, 슬롯 등록, 레이아웃 편집기는 원본 id 를 씁니다.
- 조각 요소를 DOM 으로 찾아야 하면 접두어 셀렉터(`[id^="custom_field_section__"]`)를 쓰거나, 화면에 한 번만 나오는 요소라면 조각이 `id` 속성을 직접 지정합니다. 예: 팝업 플러그인이 위치를 재는 GDPR 쿠키 배너는 `id="gdpr_cookie_banner"` 를 직접 답니다.
- `target_layout` 조각(Overlay 주입·모달)은 확장점 호스트 아래가 아니므로 바뀌지 않습니다.
- 확장점의 기본 내용(`default`, 주입이 없을 때 그려지는 레이아웃 쪽 노드)도 호스트 아래에서 그려지므로 같은 규칙이 적용됩니다. 예: 첨부 업로더 확장점 기본 내용의 `pc_image_uploader` 는 DOM 에서 `pc_image_uploader__pc_image_uploader_slot` 입니다.

### JSON 스키마

| 필드 | 필수 | 타입 | 설명 |
|------|------|------|------|
| `extension_point` | ✅ | string | 확장 포인트 이름 |
| `mode` | ❌ | string | 주입 모드 (아래 참조, 기본값: `append`) |
| `components` | ❌ | array | 주입할 컴포넌트 배열 |
| `data_sources` | ❌ | array | 추가 데이터 소스 |
| `modals` | ❌ | array | 호스트 레이아웃에 병합할 모달 배열 |
| `scripts` | ❌ | array | 추가 스크립트 |
| `priority` | ❌ | number | 우선순위 (기본값: 100) |

### mode 옵션

| 값 | 설명 | 동작 |
| ----- | ------ | ------ |
| `append` | default **뒤에** 추가 (기본값) | `[default...] [NEW]` |
| `prepend` | default **앞에** 추가 | `[NEW] [default...]` |
| `replace` | default **완전 교체** | `[NEW]` (default 제거) |

### 예시: 관리자 회원 목록 필터에 행 추가

관리자 템플릿의 회원 목록은 상세검색 아래에 `admin_user_list_filters` 확장점을 연다. 이 자리에 붙은 행은
「검색편집」의 기본/상세 이동 대상이 아니고(코어가 모르는 키라 `visibleFilters` 순서에 넣을 수 없다),
상세검색을 펼쳤을 때만 보인다.

```html
<extension extension-point="admin_user_list_filters" mode="append" priority="200">
  <div data-ref="ext_vendor_point_filter_row" class="vendormodule:flex vendormodule:flex-col vendormodule:gap-2">
    <responsive on="768-" class-merge="vendormodule:flex-row vendormodule:items-center"/>
    <permissions>
      <permission>vendor-module.points.read</permission>
    </permissions>
    <span class="vendormodule:block vendormodule:mb-2 vendormodule:w-32 vendormodule:text-sm vendormodule:text-gray-600 vendormodule:dark:text-gray-400 vendormodule:shrink-0">
      <responsive on="768-" class-merge="vendormodule:mb-0"/>
      $t:vendor-module.admin.user_filter.points
    </span>
    <input type="number" name="vendorPointMin" class="vendor-module-input vendormodule:w-32" value="{{((_local.userFilterExtraQuery || []).find(e => e.startsWith('vendor-module.point_min=')) || '').slice('vendor-module.point_min='.length)}}">
      <on type="change">
        <!-- 값은 URL 에 직접 싣지 않는다 — 이 모듈의 핸들러가 확장 값 배열을 갱신하고, 확장점을 연 관리자 템플릿의 검색 버튼이 ext_filters[] 로 보낸다. -->
        <sequence>
          <action handler="vendor-module.setUserFilterExt" key="vendor-module.point_min" value="{{$event.target.value}}" current="{{_local.userFilterExtraQuery || []}}"/>
          <set-state target="_local" userFilterExtraQuery="{{$prev}}"/>
        </sequence>
      </on>
    </input>
  </div>
</extension>
```

- 클래스는 모두 이 모듈의 앞글자를 붙여 모듈 자기 CSS 로 싣는다 — 이 예는 `assets.css.namespace` 를 `vendor-module` 로 선언한 경우로, 접두 빌드 클래스는 `vendormodule:…`, 손으로 쓴 의미 클래스는 `vendor-module-input` 이다. 템플릿의 `input` 같은 의미 클래스나 앞글자 없는 Tailwind 클래스는 그 템플릿 CSS 에 있을 때만 그려진다([확장 CSS 자기 공급 규약](module-assets.md#확장-css-자기-공급-규약)). 화면 폭에 따른 배치는 Tailwind 반응형 접두(`md:flex-row` 등) 대신 `<responsive on="768-" class-merge="…">` 구간에 그 폭에서 바뀌는 클래스만 둔다(코어 7.2.1, [바뀐 클래스만 덧붙이기](../frontend/responsive-layout.md#바뀐-클래스만-덧붙이기-class-merge)). 반복되는 흐린 글자, 버튼, 카드 묶음은 의미 클래스의 확장 사본으로 쓴다([레이아웃 의미 클래스](../frontend/semantic-classes.md)). 관리자 템플릿의 필터 행 클래스(`filter-row`·`filter-field-label`)는 그 템플릿 CSS 에만 있어, 다른 관리자 템플릿에 주입되면 행 배치가 무너진다.
- 값 조립 핸들러는 모듈이 자기 네임스페이스로 등록한다(`vendor-module.setUserFilterExt` — 같은 키 교체, 빈 값 제거, `{확장id}.{키}={값}` 원소). 관리자 템플릿의 `setUserFilterExt` 는 그 템플릿 화면용이라 다른 관리자 템플릿에는 없다 — 조각이 부르면 그 템플릿에서 값이 검색에 실리지 않는다. 구현 예: `modules/_bundled/sirsoft-ecommerce/resources/js/handlers/userListFilterExtHandlers.ts`.
- 표시값은 같은 배열(`_local.userFilterExtraQuery`)에서 되읽는다 — 새로고침·뒤로가기에서 URL 의 `ext_filters[]` 로 복원된다.
- 코어의 필터 초기화는 이 배열을 비운다.
- 서버 쪽 검증·조건은 [훅 문서의 관리자 회원 목록 확장 필터 훅](hooks.md#관리자-회원-목록-확장-필터-훅) 을 본다.

### 확장 병합 칸 (주입 폼의 값을 템플릿 API 요청에 실어 보내기)

슬롯에 주입한 폼이 입력값을 서버로 보내려면, 그 값이 **템플릿이 소유한 apiCall 의 `params.body`** 에 도달해야 한다. 그런데 확장에는 body 에 키를 추가할 수단이 없다.

- 결제 버튼처럼 `id` 가 없는 노드는 overlay `target_id` 로 잡을 수 없다
- `inject_props` 는 컴포넌트 props 병합 전용이라 `actions[].params.body` 에 닿지 않는다 (`_merge` 는 shallow)

그래서 템플릿이 **확장 병합 칸**을 하나 열어 둔다. 규약은 이렇다.

**템플릿 쪽** — body 를 통짜 표현식으로 만들고 말미에 확장 칸을 spread 한다.

```json
{
  "handler": "apiCall",
  "target": "/api/modules/sirsoft-ecommerce/user/orders",
  "params": {
    "body": "{{ ({ temp_order_id: _local.tempOrderId, payment_method: _computed.selectedPaymentMethod, ...(_local.checkoutExtraPayload ?? {}) }) }}"
  }
}
```

**확장 쪽** — 자기 필드를 그 칸에 setState 한다.

```html
<on type="change">
  <set-state target="local" checkoutExtraPayload.cash_receipt_requested="{{$event.target.checked}}"/>
</on>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "change",
  "handler": "setState",
  "params": {
    "target": "local",
    "checkoutExtraPayload.cash_receipt_requested": "{{$event.target.checked}}"
  }
}
```

지켜야 할 것:

- 확장은 **자기 도메인 키만** 쓴다. spread 가 뒤에 오므로 템플릿의 기존 키를 덮어쓸 수 있다
- 폼을 접거나 신청을 해제하면 칸에서 **자기 키를 지운다.** 남겨 두면 서버가 신청으로 오인한다. `setState` 기본은 깊은 병합이라
  `{}` 를 넣으면 아무 키도 지워지지 않는다 — `merge: "shallow"` 로 최상위 칸을 바꾸되, 값은 기존 칸에서 자기 접두 키만 걸러 낸
  객체로 만든다(다른 확장의 키 보존). 예: `Object.fromEntries(Object.entries(_local.checkoutExtraPayload ?? {}).filter(e => !e[0].startsWith('cash_receipt_')))`
- 칸의 주인은 호스트다 — 호스트는 자기 사정으로 칸을 통째로 갈아끼울 수 있다(결제수단 전환 등). 그러니 확장의 **표시 상태를 자기 스크래치 키만으로 파생하지 않는다.** 호스트가 칸을 비워도 그 키는 남아 있어, 화면은 신청 켜짐인데 제출 내용은 비어 있는 상태가 만들어진다. 표시·렌더 게이트는 자기 키와 **칸의 값을 함께** 보고 판정하고, 다시 신청할 때의 기본값도 스크래치가 아니라 칸에서 읽는다
- 표시 게이트와 입력 영역 게이트가 나뉘어 있으면 **두 판정식이 같은지** 테스트로 고정한다. 한쪽만 열리면 빈 칸이 뜨거나 보이지 않는 값이 제출된다
- 템플릿이 소유한 필드(예: 환불계좌)는 칸을 경유하지 않고 body 에 직접 기재한다
- body 를 통짜 표현식으로 전환할 때는 **전환 전후 산출값이 동일한지** 회귀 테스트로 고정한다 (`DataBindingEngine.evaluateExpression` 으로 실제 평가)

현재 열려 있는 칸:

| 칸 이름 | 위치 | 소비처 |
|---------|------|--------|
| `_local.checkoutExtraPayload` | `sirsoft-basic` 주문서 (`_checkout_summary.g7.html`) | 주문 생성 `POST /user/orders` |

---

## 템플릿 오버라이드

템플릿은 모듈/플러그인의 확장을 오버라이드하여 커스터마이징할 수 있습니다.

### 디렉토리 구조

```
templates/_bundled/sirsoft-basic/
└── extensions/
    └── sirsoft-daum_postcode/            ← 오버라이드 대상 확장
        └── user-address-search.g7.html   ← 오버라이드 파일 (소스 SSoT)
```

### 오버라이드 매칭 규칙

오버라이드는 **파일명으로 짝지어지지 않습니다**. `registerTemplateOverride()` 가 쓰는 키는 다음 두 가지입니다.

| 키 | 출처 |
| --- | --- |
| `override_target` | 상위 **디렉토리명** (= 대상 확장 식별자) |
| `target_name` | 파일 내용의 `extension_point` 또는 `target_layout` |

파일명은 가독성 관례일 뿐이라 원본과 달라도 됩니다. 소스 SSoT 는 `.g7.html`, 문서 루트는 원본과 같은 `<extension>` 입니다.

```
확장 원본:      plugins/_bundled/sirsoft-daum_postcode/resources/extensions/ecommerce-address-search.g7.html
                (extension_point: address_search_slot, priority 100)
템플릿 오버라이드: templates/_bundled/sirsoft-basic/extensions/sirsoft-daum_postcode/user-address-search.g7.html
                (같은 extension_point, priority 50 — 파일명은 다름)
```

### 오버라이드 우선순위

```
1. 템플릿 오버라이드 (source_type = Template)  ← 가장 높은 우선순위
2. 플러그인 확장 (source_type = Plugin)
3. 모듈 확장 (source_type = Module)            ← 가장 낮은 우선순위
```

### 대체 범위와 버전 제약 (`version-constraint`)

오버라이드는 **파일 단위로 원본 조각을 대체**합니다. 같은 대상(`target-layout` 또는 `extension-point`)에 붙은 대상 확장의 조각은 초기 액션, 모달, 데이터소스까지 통째로 가려지므로, 원본이 가진 것 가운데 남길 것은 오버라이드 파일에 모두 옮겨 적어야 합니다. 확장 조각은 `<include>` 를 풀지 않으므로 템플릿의 공용 조각을 끌어다 쓸 수 없고, 필요한 마크업은 파일 안에 직접 적습니다.

원본을 옮겨 적은 판본은 대상 확장이 원본을 고쳐도 따라가지 않습니다. `<extension>` 봉투에 `version-constraint` 로 **대상 확장의 버전 제약**(Composer 표기)을 적어 두면, 설치된 대상 확장의 버전이 제약에 맞지 않을 때 코어가 오버라이드 대신 원본 조각을 그립니다(코어 7.2.0+).

```html
<extension target-layout="auth/register" priority="100" version-constraint="~1.0.0">
  <init>
    <toast message="$t:auth.welcome"/>
  </init>
</extension>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "target_layout": "auth/register",
  "priority": 100,
  "init_actions": [
    { "handler": "toast", "params": { "message": "$t:auth.welcome" } }
  ],
  "version_constraint": "~1.0.0"
}
```

| 상황 | 그려지는 것 |
| --- | --- |
| `version-constraint` 를 적지 않음 | 늘 오버라이드 |
| 대상 확장 버전이 제약에 맞음 | 오버라이드 |
| 대상 확장 버전이 제약에 맞지 않음 | 원본 조각 (관리자 화면에 비호환 경고) |
| 제약 문자열을 해석하지 못함, 대상 확장의 버전을 알 수 없음 | 오버라이드 (로그에 남김) |

- 템플릿 오버라이드에서만 뜻이 있습니다. 모듈, 플러그인이 자기 조각에 적으면 무시됩니다.
- 제약은 「이 판본이 확인한 원본의 범위」로 적습니다(예: 원본 1.0.x 를 옮겨 적었으면 `~1.0.0`). 대상 확장을 올린 뒤에는 원본과 대조해 판본을 고치고 제약을 넓힙니다.
- 원본으로 되돌아가도 화면이 깨지지 않게, 오버라이드가 서버에 보내는 요청은 원본이 보내는 요청과 함께 받아들여지는 모양이어야 합니다.

### 오버라이드 예시

모듈의 기본 확장을 템플릿에서 스타일 변경:

```html
<extension target-layout="admin_user_form" priority="100">
  <inject target-id="section_marketing_consent" position="append">
    <div data-ref="section_notification_settings" class="bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-700 rounded-lg p-6 mb-6"/>
  </inject>
</extension>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "target_layout": "admin_user_form",
  "injections": [
    {
      "target_id": "section_marketing_consent",
      "position": "append",
      "components": [
        {
          "id": "section_notification_settings",
          "type": "basic",
          "name": "Div",
          "props": {
            "className": "bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-700 rounded-lg p-6 mb-6"
          },
          "children": [...]
        }
      ]
    }
  ],
  "priority": 100
}
```

---

## 모듈 활성화/비활성화 동작

### 활성화 시

1. `resources/extensions/` 스캔 — `.g7.html` 소스 우선(등록 시점 메모리 컴파일), 짝 마크업이 없는 `.json` 은 직접 읽음
2. **템플릿과 무관하게 컴파일** — 이름은 태그 표기 규칙, 종류는 `data-type` 으로 정해지므로 어느 템플릿에 붙든 산출이 같다(JSON 조각과 같음). 그 템플릿에 해당 컴포넌트가 있는지는 렌더러가 판정한다(없으면 그리지 않는다). 그래서 조각은 **한 번만** 읽고 그 결과를 모든 템플릿에 쓴다. 읽지 못한 조각(마크업 오류·JSON 형식 오류)은 그 파일만 건너뛰고, 한 요청 안에서 **파일마다 ERROR 한 줄**(소유 확장·원인의 행·열)로 알린다 — 템플릿 수만큼 되풀이하지 않는다. 파일을 고치면 다음 읽기에서 다시 컴파일된다
3. **대상 템플릿 적용 가능 여부 판별** (아래 "템플릿 대상 판정" 참조)
4. `template_layout_extensions` 테이블에 등록 (또는 기존 레코드 복원 — 붙을 자리가 있는 활성 템플릿의 행만) — 행의 고유 키는 대상 5축 + **`fragment_key`**
5. 활성 확장 전부의 조각을 모든 활성 템플릿에 **다시 등록**(멱등) — 이 확장이 가져온 호스트 레이아웃을 겨냥하던 다른 확장의 조각이 이제 붙는다
6. 레이아웃 캐시 무효화

### 조각 식별자 `fragment_key`

`fragment_key` 는 조각 소스 파일의 기본 이름에서 `.g7.html`/`.json` 을 뗀 문자열이다(`admin-user-list-filter-address.g7.html` → `admin-user-list-filter-address`). 같은 확장이 **같은 대상에 조각을 둘** 보낼 수 있으므로(예: 회원 목록 필터에 주소 필터와 마일리지 필터) DB 행은 대상만으로 갈리지 않고, 이 키가 행을 가른다. 짝(`x.g7.html`·`x.json`)은 같은 논리 조각이라 같은 키다. 관리자 레이아웃 편집기의 확장 목록은 대상 이름 아래 이 키를 작게 표시해 같은 대상의 두 행을 구분한다.

확장이 `LayoutExtensionService::registerExtension()` 을 직접 부르는 자리는 여섯 번째 인자로 이 키를 넘긴다. 업데이트 뒤 조각 재등록은 코어 업데이트 절차가 하므로(켜진 템플릿 가운데 붙을 자리가 있는 곳에만) 확장이 업데이트 완료 훅에서 조각을 따로 다시 등록할 필요는 없다 — 그렇게 하면 꺼 둔 템플릿에까지 행을 만들기 쉽다. 넘기지 않으면 같은 대상의 기존 행이 하나일 때 그 키를 잇고, 둘 이상이면 어느 조각인지 알 수 없어 처리하지 않는다(경고 로그).

#### 7.0 에서 올라온 조각 행

7.0.x 의 행은 대상 단위로 하나였고, 이 키를 더할 때 기존 행은 대상 이름으로 채워졌다. 코어 7.1.0 업데이트는 그 행을 소스 파일 키로 옮긴다 — 같은 대상을 겨냥한 파일이 하나면 그 파일 키로, 여럿이면 등록 당시 원본 해시가 같은 파일의 키로 옮긴다. 이미 파일 키 행이 있으면 운영자가 고친 쪽을 남긴다. 템플릿 오버라이드(`templates/{식별자}/extensions/{대상}/`) 행도 같은 규칙이다. 어느 조각이었는지 정할 수 없는 고친 행은 손대지 않고 업데이트 기록에 경고로 남기므로, 운영자가 레이아웃 편집기에서 확인해 정리한다.

#### 편집기에서 연 7.0 조각 행

7.0 은 조각을 모든 활성 템플릿에 등록해, 그 템플릿의 컴포넌트 목록에 없는 컴포넌트를 쓴 행이 남아 있을 수 있다. 레이아웃 편집기는 그런 행을 저장할 수 있도록 **저장본에 이미 있던** 목록 밖 템플릿 컴포넌트를 그 개수까지 허용하고 경고(`template_component_kept`)로 알린다. 새로 적은 목록 밖 컴포넌트는 종전대로 오류(`component_not_in_registry`)다. 그런 행이 붙을 자리가 없는 템플릿에 있으면 다음 동기화가 정리한다(아래 「템플릿 대상 판정」).

### 템플릿 대상 판정

모듈/플러그인 확장은 admin·user 등 모든 활성 템플릿에 동기화되지만, 확장이 **대상으로 하는 레이아웃이 실제 존재하는 템플릿에만 등록**된다. 확장 활성화·템플릿 활성화·확장 갱신 세 경로가 모두 같은 판정을 거친다.

- **Overlay**: `target_layout` 이 그 템플릿에 레이아웃으로 존재해야 한다. 모듈 레이아웃은 `{모듈}.{layout_name}` 으로 저장되므로 논리 이름(`layout_name`)으로 대조한다.
- **Extension Point**: `extension_point`(확장점명)이 그 템플릿의 어느 레이아웃 `content` 에 `type: extension_point` 노드로 정의되어 있어야 한다.

판정은 `LayoutExtensionService::isExtensionApplicableToTemplate()` 이 수행한다. 대상이 없는 템플릿(예: admin 레이아웃 대상 확장 ↔ user 템플릿)에는 등록하지 않으며, 과거 무차별 등록으로 잘못 생성된 행은 다음 동기화 시 `removeInapplicableExtension()` 으로 정리(soft delete)되고, 소스 디렉토리에서 사라진 조각의 행도 같은 동기화가 정리한다. 호스트 레이아웃이 나중에 설치되는 경우는 확장 활성화·업데이트가 활성 확장 전부의 조각을 전 템플릿에 다시 등록해 메운다.

**재활성화 복원**: 확장을 다시 켜면 비활성화 때 숨긴 행 가운데 **템플릿이 켜져 있고 그 템플릿에 붙을 자리가 있는 행만** 되살린다. 대상 부재로 일부러 숨긴 행(예: 관리자 화면 조각 ↔ 사용자 템플릿)과 꺼진 템플릿의 행은 숨긴 시각 그대로 둔다 — 재활성화마다 되살았다가 다시 숨겨지지 않는다. 운영자가 고친 본문은 행과 함께 그대로 돌아온다. 꺼진 템플릿에 남은 행은 그 템플릿을 켤 때의 동기화가 정리한다.

**화면에 실제로 적용될 행**: 같은 대상(오버레이의 화면 · 확장점)에 붙은 행 가운데 화면에 적용될 행은 한 판정이 정한다 — ① 출처가 꺼진 행은 빠진다(템플릿 오버라이드는 오버라이드 **대상** 확장이 켜져 있어야 한다) ② 대상별로 호환 오버라이드가 있으면 첫 호환 오버라이드만 남고 그 대상의 원본 조각은 가려진다 ③ 버전이 맞지 않는 오버라이드뿐이면 오버라이드 대신 원본 조각이 그 자리를 채운다. 오버레이와 확장점이 같은 판정을 쓰므로 확장점도 비호환 오버라이드 때문에 빈 자리가 되지 않는다. 관리자 레이아웃 편집기의 확장 트리도 같은 판정으로 보여 주므로, 트리에 있는 항목이 곧 화면에 나오는 항목이다(대상 확장을 끈 오버라이드는 트리에서 빠졌다가, 켜면 다시 나타난다).

설치본 전량의 정합성은 `php artisan layout:check-installed` 로 점검한다(템플릿에 **자리가 없어** 등록되지 않은 조각은 보고하지 않는다 — 그쪽은 [`template:check-compat`](template-commands.md#templatecheck-compat)) — 행마다 역변환→프로덕션 컴파일→왕복 대조에 더해 부적합 등록·소실·고아·**읽기 실패** 조각을 보고하고, 하나라도 있으면 종료 코드 1 이다. 읽지 못한 조각 소스는 템플릿 수와 무관하게 출처당 1행(`unreadable`, 원인의 행·열 포함)이다. 꺼진 템플릿은 켤 때 등록되므로 소실로 세지 않는다. 플러그인 사용자 화면이 어느 사용자 템플릿 라우트에도 연결되지 않았으면 정보로 함께 보여 준다(종료 코드에는 반영하지 않는다 — [플러그인 개발](plugin-development.md#플러그인-사용자-화면과-라우트) 참조).

업데이트 백업(이전 판)의 조각을 읽지 못하면 그 조각만 비교 기준 없이 진행하고, 업데이트 한 번에 WARNING 한 줄로 못 읽은 파일과 원인을 모아 알린다.

조각 원본이 `{}` 인데 저장본이 `[]` 로 굳은 행(7.1.0 까지 편집기 저장·버전 복원·`.json` 단독 조각 등록이 연관 배열로 읽어 다시 쓴 결과)은 동기화로는 고쳐지지 않는다 — 동기화기는 `{}`·`[]` 를 같은 문서로 본다. `php artisan layout:repair-empty-objects` 로 레이아웃·확장 조각·두 버전 테이블을 원본 기준으로 확인하고(기본 미리보기), `--apply` 로 그 자리만 `{}` 로 되돌린다. 노드 목록은 `id` 로 짝을 맞추므로 운영자가 끼워 넣은 노드나 고친 값은 그대로 남는다.

### 비활성화 시

1. 해당 모듈의 확장 레코드 Soft Delete
2. **렌더링 시 비활성화된 모듈의 확장 자동 스킵**
3. 레이아웃 캐시 무효화

### 템플릿 오버라이드와 모듈 비활성화

**중요**: 모듈이 비활성화되면, 해당 모듈을 오버라이드하는 템플릿 확장도 함께 숨김 처리됩니다.

```
sirsoft-board 모듈 비활성화
    ↓
sirsoft-board의 모든 확장 숨김
    ↓
sirsoft-board를 오버라이드하는 템플릿 확장도 숨김
```

---

## 우선순위

### priority 필드

- 기본값: 100
- 낮을수록 먼저 렌더링
- 같은 위치에 여러 확장이 있을 경우 순서 결정

```html
<extension target-layout="admin_user_form" priority="50">
  <inject target-id="target_node" position="append_child">…</inject>
</extension>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "target_layout": "admin_user_form",
  "priority": 50,
  "injections": [...]
}
```

### 우선순위 가이드라인

| 범위 | 용도 | 예시 |
|------|------|------|
| 1-25 | 필수 정보 | 보안 경고, 중요 알림 |
| 50-75 | 주요 기능 | 핵심 모듈 UI |
| 100 | 기본값 | 일반 확장 |
| 150+ | 보조 정보 | 분석, 통계 |

---

## 데이터 소스 병합

확장에서 정의한 `data_sources`는 호스트 레이아웃의 데이터 소스에 병합됩니다.

```html
<extension target-layout="admin_user_form">
  <data-source id="notification_settings" type="api" method="GET" endpoint="/api/modules/sirsoft-board/admin/users/{{route.id}}/notification-settings" :auto_fetch="true" :auth_required="true"/>
</extension>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "target_layout": "admin_user_form",
  "injections": [...],
  "data_sources": [
    {
      "id": "notification_settings",
      "type": "api",
      "method": "GET",
      "endpoint": "/api/modules/sirsoft-board/admin/users/{{route.id}}/notification-settings",
      "auto_fetch": true,
      "auth_required": true
    }
  ]
}
```

---

## 모달 병합

Extension Point 확장에서 정의한 `modals`는 호스트 레이아웃의 `modals` 배열에 자동 병합됩니다.

### 왜 modals 섹션을 사용해야 하는가?

Extension Point의 children으로 주입된 인라인 Modal(`show` prop 기반)은 정상 동작하지 않습니다. 그누보드7 Modal 시스템에서 안정적으로 동작하려면 `modals` 섹션에 등록하고 `openModal`/`closeModal` 핸들러로 제어해야 합니다.

> 상세 모달 규칙: [modal-usage.md](../frontend/modal-usage.md)

### Extension JSON에서 modals 정의

```html
<extension extension-point="shop_checkout_extensions" priority="100">
  <modal>
    <modal data-ref="payment_error_modal" title="$t:plugin.payment_error_title" size="small"/>
  </modal>
</extension>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "extension_point": "shop_checkout_extensions",
  "modals": [
    {
      "id": "payment_error_modal",
      "type": "composite",
      "name": "Modal",
      "props": {
        "title": "$t:plugin.payment_error_title",
        "size": "small"
      },
      "children": [...]
    }
  ],
  "priority": 100
}
```

### 핸들러에서 모달 열기

Extension으로 병합된 모달은 커스텀 핸들러에서 `G7Core.modal.open()`으로 열 수 있습니다:

```typescript
const G7Core = (window as any).G7Core;
G7Core?.modal?.open?.('payment_error_modal');
```

또는 레이아웃 JSON 액션에서:

```html
<on type="click">
  <open-modal target="payment_error_modal"/>
</on>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "click",
  "handler": "openModal",
  "target": "payment_error_modal"
}
```

### 병합 동작

- 여러 확장의 `modals`가 하나의 호스트 레이아웃에 모두 병합됩니다
- 호스트 레이아웃에 기존 `modals`가 있으면 확장 모달이 뒤에 추가됩니다
- 확장에 `modals`가 없으면 호스트 레이아웃에 영향 없음 (하위 호환)

### 주의사항

```text
modals 섹션 모달에 show prop 사용 금지 (무시됨)
모달 ID는 호스트 레이아웃의 기존 모달과 중복되지 않도록 플러그인 prefix 사용 권장
✅ 모달 닫기 시 setState → closeModal 순서 유지 (순서 중요)
```

---

## Overlay 레이아웃 섹션 병합

Overlay 확장에서 `computed`, `state`, `modals` 섹션을 정의하면 호스트 레이아웃에 자동 병합됩니다.

### 지원 섹션

| 섹션 | Extension Point | Overlay | 설명 |
|------|:---:|:---:|------|
| `data_sources` | ✅ | ✅ | API 데이터 소스 추가 |
| `scripts` | ✅ | ✅ | 커스텀 핸들러 스크립트 추가 |
| `modals` | ✅ | ✅ | 모달 컴포넌트 추가 |
| `computed` | ✅ | ✅ | 계산된 값 추가 |
| `state` | ✅ | ✅ | 초기 상태 추가 |

### 예시: Overlay에서 computed와 state 추가

```html
<extension target-layout="admin_user_detail" priority="100">
  <modal>
    <modal data-ref="ext_verification_modal" title="인증 이력"/>
  </modal>
</extension>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "target_layout": "admin_user_detail",
  "injections": [...],
  "computed": {
    "verificationStatus": "{{user?.data?.identity_verified ? 'verified' : 'pending'}}"
  },
  "initLocal": {
    "showVerificationHistory": false
  },
  "modals": [
    {
      "id": "ext_verification_modal",
      "type": "composite",
      "name": "Modal",
      "props": { "title": "인증 이력" },
      "children": [...]
    }
  ],
  "priority": 100
}
```

### 병합 동작

- 여러 overlay의 같은 섹션은 priority 오름차순으로 순차 병합됩니다
- 동일 키 충돌 시 후순위 overlay가 덮어씁니다
- 해당 섹션이 없는 overlay는 기존 레이아웃에 영향 없음 (하위 호환)

---

## 레이아웃 오버라이드 vs 확장 오버라이드

| 구분 | 레이아웃 오버라이드 | 확장 오버라이드 |
|------|-------------------|---------------|
| 대상 | 모듈이 등록한 완전한 레이아웃 | 확장 지점/Overlay로 주입된 UI |
| 위치 | `templates/{t}/layouts/overrides/{module}/*.g7.html` | `templates/{t}/extensions/{module}/*.g7.html` |
| 문서 루트 | `<override>` | `<extension>` |
| DB 테이블 | `template_layouts` | `template_layout_extensions` |
| 해석 서비스 | `LayoutResolverService` | `LayoutExtensionService` |
| version_constraint | 지원 | 지원 |

---

## 레이아웃 확장 편집 및 버전 관리

관리자는 모듈/플러그인이 주입한 레이아웃 확장을 일반 레이아웃과 동등한 수준으로 편집·버전관리·복구·미리보기할 수 있다.

### 관리자 편집

레이아웃 편집 화면(`admin_template_layout_edit`)의 좌측 트리에서 확장 항목을 선택하면 해당 확장의 `content` JSON 을 편집할 수 있다. 편집 권한은 일반 레이아웃과 동일한 `core.templates.layouts.edit` 를 사용한다.

확장 편집 API 는 `{extensionId}` 정수 PK 로 식별한다 — 동일 `target_name` 에 여러 source 의 확장이 존재할 수 있기 때문이다.

#### 좌측 트리는 오버라이드 해석 결과만 노출한다

편집 화면 좌측 트리(`GET .../layout-extensions`)는 화면 렌더링 경로와 동일한 오버라이드 해석을 적용한다. 동일 `(extension_type, target_name)` 범위에서 템플릿 오버라이드(`source_type = Template`)가 특정 모듈/플러그인을 오버라이드하면, 그 모듈/플러그인의 원본 확장은 화면에 적용되지 않으므로 트리에서도 제외된다.

이는 관리자가 "저장은 되지만 화면에 반영되지 않는" 가려진 확장 행을 편집하는 것을 막기 위함이다. 트리에는 항상 해당 템플릿에서 실제로 적용되는 확장(템플릿 오버라이드 + 오버라이드되지 않은 모듈/플러그인 확장)만 표시된다.

해석 로직은 `LayoutExtensionService::resolveApplicableExtensions()` 단일 출처를 사용하며, 렌더링 경로(확장점·오버레이)와 편집 트리가 동일한 가시성 기준을 공유한다 — 출처(오버라이드는 그 대상 확장)가 꺼진 행은 빠지고, 버전 비호환 오버라이드만 있는 대상은 원본 확장이 대신 쓰인다(「템플릿 대상 판정」 절 참조).

| 메서드 | 라우트 |
| ------ | ------ |
| `GET` | `/api/admin/templates/{templateName}/layout-extensions` (출처별 그룹핑) |
| `GET` | `.../layout-extensions/{extensionId}` |
| `PUT` | `.../layout-extensions/{extensionId}` |
| `GET` | `.../layout-extensions/{extensionId}/versions` |
| `GET` | `.../layout-extensions/{extensionId}/versions/{version}` |
| `POST` | `.../layout-extensions/{extensionId}/versions/{versionId}/restore` |
| `POST` | `.../layout-extensions/{extensionId}/preview` |

### 버전 이력

확장을 편집·저장하면 `template_layout_extension_versions` 테이블에 버전 스냅샷이 쌓인다. 일반 레이아웃의 `template_layout_versions` 와 동일한 구조이며, 이전 버전으로 복구할 수 있다. 버전 diff 계산 로직은 `App\Repositories\Concerns\CalculatesJsonContentDiff` trait 으로 일반 레이아웃과 공유한다.

### 사용자 수정 감지 (`original_content_hash`)

`template_layout_extensions` 의 `original_content`(원본 본문 — `keep` 병합의 기준, API 응답에서 숨김) / `original_content_hash` / `original_content_size` 컬럼은 모듈/플러그인이 등록한 원본 확장 콘텐츠의 정규화 해시를 보존한다. 관리자가 확장을 편집해도 이 원본 해시는 변경되지 않는다 — 현재 `content` 해시와 원본 해시를 비교하여 "사용자가 수정한 확장"을 판별한다.

수정된 확장 목록이 필요하면 `ModuleManager::hasModifiedLayouts($identifier)`·`PluginManager::hasModifiedLayouts()` 결과의 `modified_layouts` 중 `kind === 'extension'` 항목을 쓴다. `LayoutExtensionService::getModifiedExtensionsBySource()` 는 7.1.0 부터 사용 중단 예정이며(코어 안 호출처 없음) 다음 메이저에서 제거한다.

### 모듈/플러그인 업데이트 시 충돌 전략

`module:update` / `plugin:update` 의 `--layout-strategy` 옵션이 확장에도 적용된다 (일반 레이아웃과 동일한 수준):

- `overwrite` (기본): 파일 내용으로 확장 `content` 를 무조건 덮어쓴다. 관리자가 편집한 확장이 있으면 업데이트 전 경고를 출력한다.
- `keep`: 관리자가 편집한 확장 조각에도 일반 레이아웃과 같은 3자 병합을 쓴다 — 기준은 `original_content`(등록 당시 원본), 고친 부분은 운영자 것, 손대지 않은 부분은 새 버전, 겹치면 운영자 것 유지. 결과는 업데이트 보고의 `kind: extension` 행으로 남는다(규칙: [extension-update-system.md §10](extension-update-system.md#10-레이아웃-충돌-전략-3종-공통)).
- 다른 모듈·플러그인을 켜거나 끄면 확장 조각이 다시 등록되는데, 이때도 `keep` 병합을 써서 **관리자가 고친 조각이 원본으로 돌아가지 않는다**.

### 미리보기

확장 편집 중 미리보기는 편집 중인 `content` 를 대표 레이아웃에 임시 적용하여 렌더링한다.

- `overlay` 타입: `target_layout` 자체가 대표 레이아웃이므로 별도 선택이 불필요하다.
- `extension_point` 타입: 하나의 확장점이 여러 레이아웃에서 사용될 수 있으므로, 미리볼 대표 레이아웃을 선택하는 모달이 노출된다.

미리보기 URL 은 일반 레이아웃과 동일한 `/api/layouts/preview/{token}.json` 을 재사용하며, `preview_type` 컬럼으로 일반/확장 미리보기를 분기한다.

---

## 관련 파일

### 백엔드

| 파일 | 설명 |
|------|------|
| `app/Services/LayoutExtensionService.php` | 확장 적용·편집·버전관리 핵심 서비스 |
| `app/Models/LayoutExtension.php` | 확장 모델 (DB 테이블) |
| `app/Models/TemplateLayoutExtensionVersion.php` | 확장 버전 이력 모델 |
| `app/Repositories/LayoutExtensionRepository.php` | 확장 Repository |
| `app/Repositories/LayoutExtensionVersionRepository.php` | 확장 버전 Repository |
| `app/Repositories/Concerns/CalculatesJsonContentDiff.php` | JSON diff 계산 trait (일반 레이아웃과 공유) |
| `app/Http/Controllers/Api/Admin/LayoutExtensionController.php` | 확장 편집/버전관리 admin 컨트롤러 |
| `app/Enums/LayoutExtensionType.php` | 확장 타입 Enum (ExtensionPoint, Overlay) |
| `app/Enums/LayoutSourceType.php` | 출처 타입 Enum (Module, Plugin, Template) |

### 데이터베이스

| 테이블 | 설명 |
|--------|------|
| `template_layout_extensions` | 확장 등록 정보 저장 |

### 주요 컬럼

```
template_layout_extensions
├── template_id            # 템플릿 ID
├── extension_type         # ExtensionPoint | Overlay
├── target_name            # 확장 포인트명 또는 대상 레이아웃명
├── source_type            # Module | Plugin | Template
├── source_identifier      # 모듈/플러그인/템플릿 식별자
├── override_target        # 오버라이드 대상 (템플릿 오버라이드 시)
├── content                # 확장 JSON 내용
├── original_content_hash  # 원본 확장 콘텐츠 SHA-256 해시 (사용자 수정 감지용)
├── original_content_size  # 원본 확장 콘텐츠 바이트 크기
├── priority               # 우선순위
├── is_active              # 활성 상태
└── deleted_at             # Soft Delete

template_layout_extension_versions
├── extension_id     # 레이아웃 확장 ID (FK, cascadeOnDelete)
├── version          # 버전 번호 (자동 증가)
├── content          # 확장 정의 JSON 스냅샷
├── changes_summary  # 변경 요약 JSON (added/removed/modified/char_diff)
└── created_by       # 저장자 ID
```

---

## 문제 해결

### 확장이 표시되지 않음

**확인 사항**:
1. 모듈/플러그인이 활성화되어 있는지 확인
2. `target_layout` 또는 `extension_point` 이름이 정확한지 확인
3. `target_id`가 대상 레이아웃에 존재하는지 확인
4. JSON 문법 오류 확인

**캐시 초기화**:
```bash
php artisan cache:clear
```

### 오버라이드가 적용되지 않음

**확인 사항**:
1. 템플릿 오버라이드 파일 경로 확인
   - `templates/{template}/extensions/{module-identifier}/{filename}.{g7.html,json}`
2. 디렉토리명이 대상 확장 식별자와 일치하는지, 내용의 `extension_point`/`target_layout` 이 원본과 같은지 확인
3. `template_layout_extensions` 테이블에서 `source_type = 'template'` 레코드 확인

### 모듈 비활성화 후에도 확장 표시됨

**원인**: 캐시 문제

**해결**:
```bash
php artisan cache:clear
```

### 여러 확장의 순서가 예상과 다름

**해결**: `priority` 값 조정 (낮을수록 먼저 렌더링)

---

## 관련 문서

- [module-layouts.md](module-layouts.md) - 모듈 레이아웃 등록
- [hooks.md](hooks.md) - 훅 시스템
- [layout-json.md](../frontend/layout-json.md) - 레이아웃 JSON 스키마
- [components.md](../frontend/components.md) - 컴포넌트 개발 규칙
