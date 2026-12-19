# 컴포넌트 Props 레퍼런스

> **중요**: 레이아웃 JSON 작성 시 반드시 이 문서에서 지원되는 props를 확인하세요.

---

## 목차

1. [핵심 원칙](#핵심-원칙)
2. [Select 컴포넌트](#select-컴포넌트)
3. [Input 컴포넌트](#input-컴포넌트)
4. [Button 컴포넌트](#button-컴포넌트)
5. [DataGrid 컴포넌트](#datagrid-컴포넌트)
6. [HtmlEditor 컴포넌트](#htmleditor-컴포넌트)
7. [CodeEditor 컴포넌트](#codeeditor-컴포넌트)
8. [Modal 컴포넌트](#modal-컴포넌트)
9. [LoadingSpinner 컴포넌트](#loadingspinner-컴포넌트)
10. [A · Pagination 링크](#a--pagination-링크)
11. [관련 문서](#관련-문서)

---

## 핵심 원칙

```
필수: 레이아웃 JSON 작성 전 이 문서에서 props 확인 (문서에 없는 props 사용 금지)
필수: 작성 후 /validate frontend 스킬로 검증
```

### props 사용 전 확인 체크리스트

레이아웃 JSON에서 컴포넌트 props 작성 시:

1. **이 문서에서 해당 컴포넌트의 지원 props 확인**
2. **props 타입과 기본값 확인**
3. **레이아웃 JSON 작성**
4. **`/validate frontend` 스킬로 검증**

---

## Select 컴포넌트

**타입**: `basic` | **템플릿**: `sirsoft-admin_basic`, `sirsoft-basic`

**파일**: `templates/*/src/components/basic/Select.tsx`

### Props 인터페이스

```typescript
export interface SelectOption {
  value: string | number;      // 옵션 값 (필수)
  label: string;               // 표시될 라벨 (필수)
  description?: string;        // 목록에서 라벨 아래 작은 글자로 보이는 설명 (options 모드만, 두 템플릿 공통)
  iconClass?: string;          // 라벨 앞에 그릴 그림의 클래스(국기 등) — 목록과 닫힌 상자 양쪽 (options 모드만, 두 템플릿 공통)
  disabled?: boolean;          // 옵션 비활성화 여부
}

export interface SelectProps extends React.SelectHTMLAttributes<HTMLSelectElement> {
  // 커스텀 Props
  options?: SelectOption[] | string[];  // 옵션 배열
  label?: string;                        // 레이블 텍스트 (상위 컴포넌트에서 처리)
  error?: string;                        // 에러 메시지 (상위 컴포넌트에서 처리)
  searchable?: boolean;                  // 드롭다운 내 검색 input 활성화 (engine-v1.40.0+)
  searchPlaceholder?: string;            // 검색 input placeholder (searchable=true일 때)
  placeholder?: string;                  // 값이 비었을 때 버튼에 흐리게 보이는 안내 글자(버튼 읽기 이름도 됨)

  // HTML Select 표준 Props (모두 지원)
  value?: string | number;              // 선택된 값 (제어 컴포넌트)
  defaultValue?: string | number;       // 기본 선택값 (비제어 컴포넌트)
  name?: string;                        // 폼 필드명
  id?: string;                          // 요소 ID
  disabled?: boolean;                   // 비활성화
  required?: boolean;                   // 필수 입력
  className?: string;                   // CSS 클래스
  multiple?: boolean;                   // 다중 선택 (children 모드만)
  size?: number;                        // 표시 행 수 (children 모드만)
}
```

### 지원 Props 요약

| Props | 타입 | 필수 | 기본값 | 설명 |
|-------|------|------|--------|------|
| `options` | `SelectOption[]` \| `string[]` | ❌ | - | 드롭다운 옵션 배열 |
| `value` | `string` \| `number` | ❌ | - | 선택된 값 (제어 컴포넌트) |
| `defaultValue` | `string` \| `number` | ❌ | - | 기본 선택값 (비제어 컴포넌트) |
| `name` | `string` | ❌ | - | 폼 필드명 |
| `disabled` | `boolean` | ❌ | `false` | 비활성화 |
| `required` | `boolean` | ❌ | `false` | 필수 입력 |
| `className` | `string` | ❌ | - | CSS 클래스 |
| `placeholder` | `string` | ❌ | - | 값이 비었을 때(고른 옵션이 없을 때) 버튼에 흐리게 보이는 안내 글자. 화면 낭독기도 이 글자를 버튼 이름으로 읽는다 |
| `aria-label` | `string` | ❌ | - | 칸 이름. 목록형(options 모드) 버튼은 「{이름} {현재 값}」(예: 「정렬 기준 최신순」)으로 읽힌다 — 이름이 고른 값을 덮지 않는다. 고른 값이 없으면 단추에 보이는 `placeholder` 는 값으로 잇지 않고 이름만 읽힌다. children 모드는 `<select>` 의 이름. 바깥 상자에 달리지 않는다 |
| `aria-labelledby` | `string` | ❌ | - | 이름이 될 요소 id. 목록형 버튼은 「{그 요소 글자} {현재 값}」으로 읽힌다. 바깥 상자가 아니라 버튼(children 모드는 `<select>`)에 닿는다 |
| `searchable` | `boolean` | ❌ | `false` | 드롭다운 내 검색 input 활성화 (label/value 부분일치 필터링, engine-v1.40.0+) |
| `searchPlaceholder` | `string` | ❌ | `'Search...'` | 검색 input placeholder (searchable=true일 때) |

### 렌더링 모드

Select 컴포넌트는 두 가지 모드로 동작합니다:

1. **Options 모드** (권장): `options` prop 제공 시 커스텀 드롭다운
2. **Children 모드**: `options` 없이 children으로 `<option>` 제공 시 기본 HTML select

### 레이아웃 JSON 사용 예시

#### 기본 사용 (제어 컴포넌트)

```html
<select name="category" value="{{_local.category}}" class="w-full">
  <options>
    <option value="">선택하세요</option>
    <option value="1">카테고리 1</option>
    <option value="2">카테고리 2</option>
  </options>
  <on type="change">
    <set-state target="_local" category="{{$event.target.value}}"/>
  </on>
</select>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "basic",
  "name": "Select",
  "props": {
    "name": "category",
    "value": "{{_local.category}}",
    "className": "w-full",
    "options": [
      { "value": "", "label": "선택하세요" },
      { "value": "1", "label": "카테고리 1" },
      { "value": "2", "label": "카테고리 2" }
    ]
  },
  "actions": [
    {
      "type": "change",
      "handler": "setState",
      "params": {
        "target": "_local",
        "category": "{{$event.target.value}}"
      }
    }
  ]
}
```

#### 기본값 설정 (defaultValue 사용)

```html
<select name="status" defaultValue="active">
  <options>
    <option value="active">활성</option>
    <option value="inactive">비활성</option>
  </options>
</select>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "basic",
  "name": "Select",
  "props": {
    "name": "status",
    "defaultValue": "active",
    "options": [
      { "value": "active", "label": "활성" },
      { "value": "inactive", "label": "비활성" }
    ]
  }
}
```

#### 공란 방지 패턴 (권장)

**방법 1: 로컬 상태 초기값 설정** (권장)

```html
<init-local>
  <field name="salesStatus" value="on_sale"/>
</init-local>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "initLocal": {
    "salesStatus": "on_sale"
  }
}
```

```html
<select name="salesStatus" value="{{_local.salesStatus}}">
  <options>
    <option value="on_sale">판매중</option>
    <option value="sold_out">품절</option>
  </options>
</select>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "basic",
  "name": "Select",
  "props": {
    "name": "salesStatus",
    "value": "{{_local.salesStatus}}",
    "options": [
      { "value": "on_sale", "label": "판매중" },
      { "value": "sold_out", "label": "품절" }
    ]
  }
}
```

**방법 2: defaultValue 사용**

```html
<select name="status" value="{{_local.status}}" defaultValue="on_sale">
  <options>
    <option value="on_sale">판매중</option>
    <option value="sold_out">품절</option>
  </options>
</select>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "basic",
  "name": "Select",
  "props": {
    "name": "status",
    "value": "{{_local.status}}",
    "defaultValue": "on_sale",
    "options": [
      { "value": "on_sale", "label": "판매중" },
      { "value": "sold_out", "label": "품절" }
    ]
  }
}
```

### 주의사항

```
value 타입 일치: value와 option.value 타입을 맞춰야 함
공란 방지: state 초기값 또는 defaultValue 설정 필수
✅ options 배열: 첫 번째 항목이 기본 선택됨 (value가 일치할 때)
```

### 선택지 그림(iconClass)

`Select`(두 템플릿)와 관리자 템플릿 `SearchableDropdown` 의 선택지에 `iconClass` 를 주면 라벨 앞에 그 클래스의 그림을 그린다. 장식이라 읽기 프로그램에는 읽히지 않으며, 없으면 종전처럼 글자만 그린다.

국가를 고르거나 보이는 화면은 국기를 함께 그린다.

| 화면 | 국기 클래스 |
| --- | --- |
| 템플릿 레이아웃·컴포넌트 | `fi fi-{소문자 두 글자}` (템플릿 동봉 flag-icons) |
| 이커머스 모듈 레이아웃·확장 조각 | `ecommerce-flag ecommerce-flag-{소문자 두 글자}` (모듈 동봉 — 다른 템플릿에서도 보인다) |

```html
<select options="{{countries.map(c => ({ value: c.code, label: c.name, iconClass: 'fi fi-' + c.code.toLowerCase() }))}}"/>
<span><span class="{{'fi fi-' + (row.country_code ?? '').toLowerCase() + ' mr-1.5'}}"/><span>{{row.country_name}}</span></span>
```

- 이모지 국기(`currency.flag`, `country_flag`, `countries_display`)를 화면에 글자로 쓰지 않는다. Windows 글꼴에는 국기 이모지가 없어 「KR」 같은 글자로 보인다. 이 값들은 API 호환을 위해 남아 있다.
- 통화의 국기는 통화 응답의 `flag_code` 를 쓴다(표에 없는 통화는 빈 값 — 그리지 않는다). 통화 코드를 잘라 쓰지 않는다.
- 언어 표시에는 국기를 쓰지 않는다([확장 아이콘](../extension/extension-icons.md)).
- 감사 규칙 `country-flag-rendering` 이 이모지 국기, `iconClass` 없는 국가 선택지, 국기 없는 국가명을 검사한다.
---

## Input 컴포넌트

**타입**: `basic` | **템플릿**: `sirsoft-admin_basic`, `sirsoft-basic`

**파일**: `templates/*/src/components/basic/Input.tsx`

### Props 인터페이스

```typescript
export interface InputProps extends React.InputHTMLAttributes<HTMLInputElement> {
  label?: string;           // 레이블 텍스트
  error?: string;           // 에러 메시지
  helperText?: string;      // 도움말 텍스트
}
```

### 지원 Props 요약

| Props | 타입 | 필수 | 기본값 | 설명 |
|-------|------|------|--------|------|
| `type` | `string` | ❌ | `"text"` | input 타입 (text, email, password, number, date 등) |
| `value` | `string` \| `number` | ❌ | - | 입력값 (제어 컴포넌트) |
| `defaultValue` | `string` \| `number` | ❌ | - | 기본값 (비제어 컴포넌트) |
| `name` | `string` | ❌ | - | 폼 필드명 |
| `placeholder` | `string` | ❌ | - | 플레이스홀더 |
| `disabled` | `boolean` | ❌ | `false` | 비활성화 |
| `required` | `boolean` | ❌ | `false` | 필수 입력 |
| `readOnly` | `boolean` | ❌ | `false` | 읽기 전용 |
| `className` | `string` | ❌ | - | CSS 클래스 |
| `min` | `string` \| `number` | ❌ | - | 최소값 (number, date) |
| `max` | `string` \| `number` | ❌ | - | 최대값 (number, date) |
| `step` | `string` \| `number` | ❌ | - | 증가 단위 (number) |
| `maxLength` | `number` | ❌ | - | 최대 길이 |
| `pattern` | `string` | ❌ | - | 정규식 패턴 |

### IME 처리 (한글/CJK 입력)

Input 컴포넌트는 한글 등 IME 조합 입력을 올바르게 처리합니다:

- IME 조합 중에는 외부 `onChange`를 호출하지 않음 (내부 `localValue`로 즉시 시각적 피드백 제공)
- 조합 완료 후 최종 값으로 `onChange` 호출
- 조합 중에는 `onKeyPress` 이벤트도 발생하지 않음

**디바운스와 IME 조합 상호작용**:

```
디바운스가 설정된 Input에서 한글 입력 시:
- 조합 중에는 디바운스 타이머가 시작되지 않음
- 조합 완료 시점에 onChange 호출 → 디바운스 타이머 시작
- 빠른 타이핑 시 조합 완료 + 디바운스 지연이 합산됨

✅ localValue 패턴:
- Input은 내부 localValue 상태로 즉시 화면에 반영 (시각적 지연 없음)
- 외부 상태(_local)와 내부 상태(localValue)가 일시적으로 불일치 가능
- 디바운스 완료 시 외부 상태와 동기화됨
```

### 레이아웃 JSON 사용 예시

```html
<input type="text" name="searchKeyword" placeholder="$t:common.search_placeholder" class="input w-full" value="{{_local.searchKeyword}}">
  <on type="change">
    <set-state target="_local" searchKeyword="{{$event.target.value}}"/>
  </on>
  <on type="keypress" key="Enter">
    <refetch-data-source dataSourceId="products"/>
  </on>
</input>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "basic",
  "name": "Input",
  "props": {
    "type": "text",
    "name": "searchKeyword",
    "placeholder": "$t:common.search_placeholder",
    "className": "input w-full",
    "value": "{{_local.searchKeyword}}"
  },
  "actions": [
    {
      "type": "change",
      "handler": "setState",
      "params": {
        "target": "_local",
        "searchKeyword": "{{$event.target.value}}"
      }
    },
    {
      "type": "keypress",
      "key": "Enter",
      "handler": "refetchDataSource",
      "params": {
        "dataSourceId": "products"
      }
    }
  ]
}
```

---

## Button 컴포넌트

**타입**: `basic` | **템플릿**: `sirsoft-admin_basic`, `sirsoft-basic`

**파일**: `templates/*/src/components/basic/Button.tsx`

### Props 인터페이스

```typescript
export interface ButtonProps extends React.ButtonHTMLAttributes<HTMLButtonElement> {
  variant?: 'primary' | 'secondary' | 'danger' | 'success' | 'outline' | 'ghost';
  size?: 'sm' | 'md' | 'lg';
}
```

### 지원 Props 요약

| Props | 타입 | 필수 | 기본값 | 설명 |
|-------|------|------|--------|------|
| `type` | `"button"` \| `"submit"` \| `"reset"` | ❌ | `"button"` | 버튼 타입 |
| `disabled` | `boolean` | ❌ | `false` | 비활성화 |
| `className` | `string` | ❌ | - | CSS 클래스 |
| `variant` | `string` | ❌ | `"primary"` | 버튼 스타일 |
| `size` | `string` | ❌ | `"md"` | 버튼 크기 |

기본 Button은 `loading` 속성으로 스피너를 자동 표시하지 않습니다. 비동기 버튼은 기존 레이아웃처럼 처리 상태를 `disabled`에 연결하고, 자식 `Icon(name: "spinner")`을 같은 상태로 조건부 표시합니다. 성공·실패 모두 처리 상태를 해제해야 합니다. 부분 조회 탭처럼 포커스를 유지해야 하는 컨트롤은 `aria-disabled`와 액션 실행 조건을 함께 사용합니다.

### className 규약 — 베이스 `btn` 과 색 변형은 **함께** 쓴다

`btn` 이 베이스이고(`inline-flex` · `gap-2` · `px-4 py-2` · `text-sm` · `font-medium` ·
`rounded-lg` · transition · disabled 처리), `btn-primary` 계열은 **색만** 갖는다
(background / text / border). 그래서 베이스를 빼고 변형만 달면 padding·모서리·굵기가
통째로 빠진 **브라우저 기본 버튼**이 그대로 나간다.

| className | 베이스 필요 | 이유 |
|---|---|---|
| `btn-primary` `btn-secondary` `btn-outline` `btn-ghost` `btn-neutral` `btn-success` `btn-danger` `btn-warning` `btn-info` | **필요** | 색만 갖는다 |
| `btn-icon` `btn-preset` `btn-date` `btn-badge` | 불필요 | padding·모서리를 스스로 갖는다 |
| `btn-sm` | `btn` 과 함께 | 크기 수정자(`px-3 py-1.5`)일 뿐 색이 없다 |

```json
"className": "btn btn-secondary"      // ✅
"className": "btn-secondary"          // ❌ padding 0 · radius 0 · font-weight 400
```

삼항식도 **가지마다** 베이스를 넣는다 — `{{cond ? 'btn btn-primary' : 'btn btn-outline'}}`.

오류가 나지 않고 클릭도 되므로 테스트·콘솔이 잡지 못한다. 정적 룰
`layout-button-variant-needs-base-class` 가 커밋 전에 막는다.

### 레이아웃 JSON 사용 예시

```html
<button type="button" class="btn btn-primary">
  <on type="click">
    <refetch-data-source dataSourceId="products"/>
  </on>
  $t:common.search
</button>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "basic",
  "name": "Button",
  "props": {
    "type": "button",
    "className": "btn btn-primary"
  },
  "text": "$t:common.search",
  "actions": [
    {
      "type": "click",
      "handler": "refetchDataSource",
      "params": {
        "dataSourceId": "products"
      }
    }
  ]
}
```

---

## DataGrid 컴포넌트

**타입**: `composite` | **템플릿**: `sirsoft-admin_basic`

**파일**: `templates/sirsoft-admin_basic/src/components/composite/DataGrid.tsx`

### Props 인터페이스

```typescript
export interface DataGridColumn {
  field: string;                    // 필드명 (필수)
  header: string;                   // 컬럼 헤더 텍스트 (필수)
  width?: string;                   // 컬럼 너비 (예: "100px", "auto")
  sortable?: boolean;               // 정렬 가능 여부
  hidden?: boolean;                 // 컬럼 숨김 (컬럼 선택기 기본 해제)
  required?: boolean;               // 컬럼 선택기에서 해제 불가
  cellChildren?: DataGridCellChild[]; // 셀 커스텀 — 작성에서는 <cell> 자식
}

export interface DataGridProps {
  data: any[];                      // 데이터 배열 (필수)
  columns: DataGridColumn[];        // 컬럼 정의 (필수)
  idField?: string;                 // 행 고유 키 필드 (기본: 'id')
  selectable?: boolean;             // 행 선택 기능
  selectedIds?: (string | number)[]; // 선택된 행 ID 배열
  selectionScope?: 'page' | 'free'; // 선택의 유효 범위 (아래 "선택의 유효 범위" 참조)
  nonSelectableIds?: (string | number)[]; // 선택할 수 없는 행 ID (체크박스 비활성, 전체 선택 제외)
  className?: string;               // CSS 클래스

  // 정렬 (외부 제어)
  sortField?: string | null;        // 정렬 기준 필드
  sortDirection?: 'asc' | 'desc';   // 정렬 방향

  // 페이지네이션
  pagination?: boolean;             // 페이지네이션 활성화
  pageSize?: number;                // 페이지당 행 수
  pageHref?: string;                // 페이지 주소 틀 — {page} 자리에 번호. 주면 페이지 번호가 링크
  pageHrefMergeQuery?: boolean;     // 페이지 주소에 현재 쿼리 합치기

  // 컬럼 표시/숨김
  showColumnSelector?: boolean;     // 컬럼 선택기 노출
  visibleColumns?: string[];        // 표시할 컬럼 field 목록

  // 행 액션 메뉴
  rowActions?: ActionMenuItem[];    // 행별 액션 메뉴 항목 (항목 href → 링크, 행마다 평가)
  rowClassName?: string;            // 데이터 행에 덧붙일 CSS 클래스 (행 표현식 가능, 식 안에서 $selected = 그 행 선택 여부)

  // SubRow Props (engine-v1.6.0+)
  subRowChildren?: ComponentDefinition[];  // 서브 행 컴포넌트 배열
  subRowCondition?: string;                // 서브 행 표시 조건 표현식
  subRowClassName?: string;                // 서브 행 CSS 클래스

  // Footer Row Props
  footerCells?: DataGridFooterCell[];   // 합계 행 셀 정의 (field별 매핑)
  footerClassName?: string;             // 합계 행 CSS 클래스
  footerCardChildren?: ComponentDefinition[];  // 모바일 카드 뷰 합계 커스텀

  // Responsive Props
  responsiveBreakpoint?: number;    // 반응형 전환점 (기본: 768)
}
```

### 지원 Props 요약

| Props | 타입 | 필수 | 기본값 | 설명 |
|-------|------|------|--------|------|
| `data` | `any[]` | ✅ | - | 테이블에 표시할 데이터 배열 |
| `columns` | `DataGridColumn[]` | ✅ | - | 컬럼 정의 배열 |
| `idField` | `string` | ❌ | `'id'` | 행 고유 키로 사용할 필드명 |
| `rowLabelField` | `string` | ❌ | - | 행 이름으로 쓸 필드(점 경로, 다국어 객체면 현재 언어 값). 셀 문맥 `$rowLabel` 과 행 선택 체크박스 이름(「{행 이름} 선택」)에 쓰인다. 이 prop 을 **주지 않았을 때만** 첫 표시 열의 글자 값(숫자·날짜 모양은 제외)을 쓰고, 그것도 없으면 「N번째 행」. 주었는데 그 행의 값이 비면 첫 열로 넘어가지 않고 바로 「N번째 행」이다(첫 열의 날짜 원문이 이름이 되지 않게). 행 선택(`selectable`)을 켜거나 셀에서 `$rowLabel` 을 쓰면 사람이 읽는 식별자(이름·제목·주문번호)로 지정한다 |
| `selectable` | `boolean` | ❌ | `false` | 체크박스 선택 기능 활성화 |
| `selectedIds` | `(string\|number)[]` | ❌ | `[]` | 선택된 행 ID 배열 |
| `selectionScope` | `'page' \| 'free'` | ❌ | `'free'` | 선택의 유효 범위 (아래 참조) |
| `nonSelectableIds` | `(string\|number)[]` | ❌ | - | 선택할 수 없는 행 ID. 체크박스가 비활성으로 그려지고 전체 선택·전체 선택 여부 판정에서 빠지며, `selectionScope: 'page'` 면 남아 있던 선택도 버린다. 서버가 일괄 요청 전체를 거절하는 대상(예: 회원 일괄 상태 변경의 로그인한 본인)에 쓴다 |
| `sortField` | `string \| null` | ❌ | - | 정렬 기준 필드 (외부 제어) |
| `sortDirection` | `'asc' \| 'desc'` | ❌ | - | 정렬 방향 |
| `pagination` | `boolean` | ❌ | `false` | 페이지네이션 활성화 |
| `pageSize` | `number` | ❌ | - | 페이지당 행 수 |
| `pageHref` | `string` | ❌ | - | 내장 페이지 번호의 주소 틀 — `{page}` 자리에 번호(예: `/admin/users?page={page}`). 주면 페이지 번호가 `<a href>` 가 되어 새 탭으로 열 수 있다. 보통 클릭은 `onPageChange` 그대로([Pagination](#pagination)) |
| `pageHrefMergeQuery` | `boolean` | ❌ | `false` | 페이지 주소에 현재 주소의 쿼리(검색·정렬)를 합친다 |
| `showColumnSelector` | `boolean` | ❌ | `false` | 컬럼 선택기 노출 |
| `visibleColumns` | `string[]` | ❌ | - | 표시할 컬럼 `field` 목록 |
| `rowActions` | `ActionMenuItem[]` | ❌ | - | 행별 액션 메뉴 항목. 항목에 `href`(예: `/admin/users/{{row.uuid}}/edit`)를 주면 `<a role="menuitem" href>` 로 그려 가운데 클릭·Ctrl+클릭으로 새 탭에서 열린다. 보통 클릭은 `onRowAction` 그대로. `href` 는 **DataGrid 가 행마다 평가**한다 — `components.json` 의 `skipBindingKeys` 에 `href` 가 있어 엔진이 행 문맥 없이 먼저 풀지 않으므로 `{{row.…}}` 를 그대로 쓴다(`$t:defer:` 불필요). `href` 없는 항목(삭제 등)은 종전 단추. 보통 클릭이 목록 조건을 넘기는 항목은 `:mergeQuery="true"` 를 함께 달아 새 탭에도 현재 쿼리를 합친다 |
| `className` | `string` | ❌ | - | CSS 클래스 |

> **`rowKey` / `selectedRows` / `loading` 은 존재한 적이 없는 prop 이다** (실측 —
> `DataGrid.tsx` grep 각 **0건**). 종전 이 표는 셋을 정식 prop 으로 적었고 아래 마크업 예시에도
> 실었으나, 엔진은 그 키를 읽지 않으므로 전량 무시된다. 실물 이름은 `idField` · `selectedIds`
> 이고 로딩 상태는 `DataGrid` 가 받지 않는다(데이터소스 `loading` 을 상위 노드의 `if` 로 가른다).

### 선택의 유효 범위 (selectionScope)

체크박스 선택은 컴포넌트 밖(전역/로컬 상태)에 저장된다. 그래서 검색·필터·페이지 이동으로 행이 목록에서 빠져도 그 행의 선택은 남는다. 그 상태에서 일괄 처리를 실행하면 사용자가 보고 있지도, 체크하지도 않은 행이 대상이 된다 — 확인 모달은 건수만 말하므로 실행 전에 알아챌 방법이 없고, 처리는 정상 성공하므로 오류도 남지 않는다.

`onSelectionChange` 를 배선하는 DataGrid 는 둘 중 하나를 반드시 명시한다 (기본값에 기대지 않는다).

| 값 | 동작 | 쓰는 곳 |
|----|------|--------|
| `"page"` | 지금 그려진 행에 없는 선택을 버린다. 대상은 언제나 "보이고 체크된 행" | 일괄 처리 버튼이 달린 목록 화면 |
| `"free"` | 선택을 컴포넌트가 건드리지 않는다 | 선택 자체가 저장 대상인 폼(적용 대상 고르기 등) — 여러 페이지에 걸쳐 고르는 선택기 포함 |

```html
<data-grid :selectable="true" selectionScope="page" selectedIds="{{_global.selectedIds_admin_users || []}}">
  <on type="change" event="onSelectionChange">
    <set-state target="global" selectedIds_admin_users="{{$args[0]}}"/>
  </on>
</data-grid>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "composite",
  "name": "DataGrid",
  "props": {
    "selectable": true,
    "selectionScope": "page",
    "selectedIds": "{{_global.selectedIds_admin_users || []}}"
  },
  "actions": [
    {
      "event": "onSelectionChange",
      "type": "change",
      "handler": "setState",
      "params": { "target": "global", "selectedIds_admin_users": "{{$args[0]}}" }
    }
  ]
}
```

값은 리터럴로 고정한다. 표현식으로 분기하면 분기마다 보존 여부가 갈려 한쪽이 조용히 대상 밖 행을 싣는다. `selectable` 이 꺼진 화면이라고 안전한 것도 아니다 — 체크박스가 없으면 남은 선택이 더 안 보이므로, 범위 판정은 `selectable` 과 무관하게 적용된다.

### SubRow Props (engine-v1.6.0+)

행 아래에 추가 정보를 표시하는 서브 행 기능입니다.

| Props | 타입 | 필수 | 기본값 | 설명 |
|-------|------|------|--------|------|
| `rowClassName` | `string` | ❌ | `''` | 데이터 행에 덧붙일 CSS 클래스. 행 유형을 배경색으로 구분할 때 쓰며, 마크업에서 행 표현식을 넘기면 엔진은 원문 그대로 넘기고(components.json `skipBindingKeys`) DataGrid 가 행마다 엔진 바인딩 해석기로 푼다 (예: `rowClassName="{{row.row_type === 'notice' ? 'bg-blue-50 dark:bg-blue-900/20' : ''}}"`). 선택 행 강조보다 먼저 놓여 선택 상태가 덮어쓴다. 식 안에서 `$selected`(그 행이 선택됐는지 — 표 보기 행만, 카드 보기는 선택 강조 색이 없어 늘 거짓)를 읽을 수 있다 — 확장 앞글자 클래스는 선택 강조를 늘 이기므로 선택 색을 직접 고를 때 쓴다(예: `{{row.row_type === 'notice' ? ($selected ? 'board:bg-blue-50/50' : 'board:bg-blue-50') : ''}}`) |
| `subRowChildren` | `ComponentDefinition[]` | ❌ | - | 서브 행에 렌더링할 컴포넌트 배열 |
| `subRowCondition` | `string` | ❌ | - | 서브 행 표시 조건 (예: `"{{row.status !== 'free'}}"`) |
| `subRowClassName` | `string` | ❌ | - | 서브 행 CSS 클래스 |

**subRowCondition 컨텍스트 변수**:
- `row`: 현재 행 데이터 객체
- `$index`: 현재 행 인덱스

### Footer Row Props

테이블 하단에 합계 행을 표시하는 기능입니다.

| Props | 타입 | 필수 | 기본값 | 설명 |
|-------|------|------|--------|------|
| `footerCells` | `DataGridFooterCell[]` | ❌ | - | 합계 행 셀 정의 (컬럼 field별 매핑) |
| `footerClassName` | `string` | ❌ | - | 합계 행 CSS 클래스 |
| `footerCardChildren` | `ComponentDefinition[]` | ❌ | - | 모바일 카드 뷰 합계 커스텀 렌더링 |

**FooterCell 구조**:
- `field`: 매핑할 컬럼 field (해당 컬럼 위치에 렌더링)
- `children`: 셀 내부 컴포넌트 정의 (`condition` 속성으로 조건부 표시 가능)

### 레이아웃 JSON 사용 예시

#### 기본 사용

```html
<data-grid data="{{products?.data?.data || []}}" idField="id" :selectable="true" selectedIds="{{_local.selectedItems || []}}">
  <column field="name" header="$t:product.table.name" :sortable="true" width="200px"/>
  <column field="price" header="$t:product.table.price" :sortable="true" width="100px"/>
  <on type="change" event="onSelectionChange">
    <set-state target="_local" selectedItems="{{$args[0]}}"/>
  </on>
</data-grid>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "composite",
  "name": "DataGrid",
  "props": {
    "data": "{{products?.data?.data || []}}",
    "idField": "id",
    "selectable": true,
    "selectedIds": "{{_local.selectedItems || []}}",
    "columns": [
      {
        "field": "name",
        "header": "$t:product.table.name",
        "sortable": true,
        "width": "200px"
      },
      {
        "field": "price",
        "header": "$t:product.table.price",
        "sortable": true,
        "width": "100px"
      }
    ]
  },
  "actions": [
    {
      "event": "onSelectionChange",
      "type": "change",
      "handler": "setState",
      "params": {
        "target": "_local",
        "selectedItems": "{{$args[0]}}"
      }
    }
  ]
}
```

#### SubRow 사용 (배송비 요약 표시)

```json
{
  "type": "composite",
  "name": "DataGrid",
  "props": {
    "data": "{{shipping_policies?.data?.data || []}}",
    "idField": "id",
    "subRowCondition": "{{row.charge_policy !== 'free'}}",
    "subRowClassName": "px-6 py-2 bg-gray-50 dark:bg-gray-800/50 text-sm text-gray-600 dark:text-gray-400",
    "columns": [...],
    "subRowChildren": [
      {
        "type": "layout",
        "name": "Div",
        "props": {
          "className": "flex items-center gap-2"
        },
        "children": [
          {
            "type": "basic",
            "name": "Icon",
            "props": {
              "name": "truck",
              "className": "text-base text-gray-400"
            }
          },
          {
            "type": "basic",
            "name": "Span",
            "props": {
              "className": "text-gray-500 dark:text-gray-400"
            },
            "text": "$t:module::admin/entity.fee_summary.label"
          },
          {
            "type": "basic",
            "name": "Span",
            "props": {
              "className": "font-medium text-gray-700 dark:text-gray-300"
            },
            "text": "{{row.fee_summary}}"
          }
        ]
      }
    ]
  }
}
```

#### 컬럼 템플릿 사용

```html
<data-grid>
  <column field="status" header="$t:common.status" width="100px">
    <cell>
      <span class="{{$row.status === 'active' ? 'text-green-600' : 'text-gray-400'}}">{{$row.status_label}}</span>
    </cell>
  </column>
</data-grid>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "columns": [
    {
      "field": "status",
      "header": "$t:common.status",
      "width": "100px",
      "cellChildren": [{
        "type": "basic",
        "name": "Span",
        "props": {
          "className": "{{$row.status === 'active' ? 'text-green-600' : 'text-gray-400'}}"
        },
        "text": "{{$row.status_label}}"
      }]
    }
  ]
}
```

> 셀 커스텀 키는 `cellChildren`(배열)이다 — `template` 은 `DataGridColumn` 에 존재한 적이 없다
> (실측: `DataGrid.tsx` 에 `template?:` **0건**). 마크업 표기는 `<column><cell>…</cell></column>`.

**컬럼 셀 컨텍스트 변수**:
- `$row`: 현재 행 데이터 객체
- `$index`: 현재 행 인덱스
- `$value`: 현재 셀 값 (field에 해당하는 값)

### 주의사항

```
subRowChildren vs subRowCondition
- subRowChildren만 설정: 모든 행에 서브 행 표시
- subRowCondition 함께 설정: 조건 만족하는 행만 서브 행 표시

컨텍스트 변수 차이
- columns.template 내부: $row, $index, $value 사용
- subRowChildren 내부: row, $index 사용 ($ 없이 row)

✅ 다크 모드: subRowClassName에 dark: 클래스 쌍으로 지정
```

### cellChildren — 셀 내 커스텀 컴포넌트 (engine-v1.8.0+)

컬럼 `template` 대신 셀 단위로 커스텀 컴포넌트를 렌더링합니다. 조건부 렌더링과 다중 컴포넌트 배치를 지원합니다.

```typescript
interface DataGridCellChild {
  column: string;                    // 대상 컬럼 field명 (필수)
  condition?: string;                // 표시 조건 (예: "{{row.status === 'active'}}")
  children: ComponentDefinition[];   // 셀에 렌더링할 컴포넌트 배열
}
```

| Props | 타입 | 필수 | 기본값 | 설명 |
|-------|------|------|--------|------|
| `cellChildren` | `DataGridCellChild[]` | ❌ | - | 셀 내 커스텀 컴포넌트 배열 |

**cellChildren 컨텍스트 변수**:
- `row`: 현재 행 데이터 객체
- `value` / `$value`: 현재 셀 값 (column.field에 해당)
- `$index`: 현재 행 인덱스
- `$rowLabel`: 행 이름 — `rowLabelField` 를 주면 그 값(비면 「N번째 행」), 주지 않으면 첫 표시 열의 글자 값(숫자·날짜 모양 제외, 없으면 「N번째 행」)
- `$rowNumber`: 1부터 세는 행 번호
- `$column`: 그 열의 (번역된) 머리 글자

표 안 입력칸은 이 셋으로 「{행} {열}」 이름을 단다 — `aria-label="$t:defer:common.row_cell|row={{$rowLabel}}|column={{$column}}"`(셀 문맥이 생긴 뒤 번역하도록 `$t:defer:`). 768px 미만 카드 보기도 같은 문맥을 받는다. 펼침 영역(`expandChildren`)도 셀과 같이 행 문맥 없이 먼저 번역되므로, 펼침 안에서 `row` 를 쓰는 이름도 `$t:defer:` 로 쓴다.

```json
{
  "cellChildren": [
    {
      "column": "actions",
      "children": [
        {
          "type": "basic",
          "name": "Button",
          "props": {
            "type": "button",
            "className": "btn btn-sm btn-outline"
          },
          "text": "$t:common.edit",
          "actions": [
            {
              "type": "click",
              "handler": "navigate",
              "params": { "path": "/admin/products/{{row.id}}/edit" }
            }
          ]
        }
      ]
    },
    {
      "column": "status",
      "condition": "{{row.status === 'draft'}}",
      "children": [
        {
          "type": "basic",
          "name": "Span",
          "props": { "className": "text-yellow-600 dark:text-yellow-400" },
          "text": "$t:common.draft"
        }
      ]
    }
  ]
}
```

### expandChildren — 확장 가능한 행 (engine-v1.10.0+)

행을 클릭하여 추가 콘텐츠를 펼치는 확장 행 기능입니다.

| Props | 타입 | 필수 | 기본값 | 설명 |
|-------|------|------|--------|------|
| `expandable` | `boolean` | ❌ | `false` | 확장 기능 활성화 |
| `expandedRowIds` | `any[]` | ❌ | `[]` | 현재 펼쳐진 행 ID 배열 |
| `expandChildren` | `ComponentDefinition[]` | ❌ | - | 확장 영역에 렌더링할 컴포넌트 배열 |
| `expandContext` | `object` | ❌ | - | 확장 영역에 추가 전달할 컨텍스트 |

**expandChildren 컨텍스트 변수**:
- `__componentContext`: 확장 행에 자동 전달되는 컨텍스트 (현재 행 데이터 포함)
- `row`: 현재 행 데이터 객체
- iteration 지원: expandChildren 내에서 `iteration` 속성으로 하위 데이터 반복 렌더링 가능

```json
{
  "type": "composite",
  "name": "DataGrid",
  "props": {
    "data": "{{orders?.data?.data || []}}",
    "rowKey": "id",
    "expandable": true,
    "expandedRowIds": "{{_local.expandedRows ?? []}}",
    "columns": [...],
    "expandChildren": [
      {
        "type": "layout",
        "name": "Div",
        "props": { "className": "p-4 bg-gray-50 dark:bg-gray-800" },
        "children": [
          {
            "type": "basic",
            "name": "H3",
            "props": { "className": "text-sm font-medium mb-2" },
            "text": "$t:order.items"
          },
          {
            "type": "basic",
            "name": "Span",
            "text": "{{row.item_count}} $t:common.items"
          }
        ]
      }
    ]
  },
  "actions": [
    {
      "event": "onExpandChange",
      "type": "change",
      "handler": "setState",
      "params": {
        "target": "_local",
        "expandedRows": "{{$args[0]}}"
      }
    }
  ]
}
```

### disabledField — 행별 액션 비활성화 (engine-v1.14.0+)

`rowActions`의 개별 버튼을 행 데이터 기반으로 비활성화합니다. 권한(abilities) 연동에 주로 사용됩니다.

| Props | 타입 | 필수 | 기본값 | 설명 |
|-------|------|------|--------|------|
| `disabledField` | `string` | ❌ | - | 행 데이터 내 비활성화 판단 경로 (dot notation). falsy 값이면 비활성화 |
| `disabledReason` | `string` | ❌ | - | 잠긴 항목 아래(와 `title`)에 보일 안내. 고정 문구(`$t:키`) 또는 행 표현식 — 엔진은 원문을 넘기고(`skipBindingKeys`) DataGrid 가 행마다 푼다. 막힌 까닭이 행마다 다르면(권한 없음·소유 잠김 등) 서버가 사유 값을 싣고 식으로 고른다 |

```json
{
  "columns": [...],
  "rowActions": [
    {
      "label": "$t:common.edit",
      "handler": "navigate",
      "params": { "path": "/admin/items/{{row.id}}/edit" },
      "disabledField": "abilities.can_update"
    },
    {
      "label": "$t:common.delete",
      "handler": "apiCall",
      "params": { "endpoint": "/api/admin/items/{{row.id}}", "method": "DELETE" },
      "disabledField": "abilities.can_delete",
      "confirm": "$t:common.confirm_delete"
    }
  ]
}
```

```
disabledField 동작
- disabledField 경로의 값이 falsy (false, null, undefined, 0, '') → 버튼 비활성화
- truthy → 버튼 활성화
- 경로가 존재하지 않으면 undefined → 비활성화

✅ abilities 패턴: API Resource에서 abilities 객체 반환 → disabledField로 참조
```

막힌 까닭이 둘 이상이면 고정 안내 하나로 묶지 않는다 — 삭제 권한이 없는 운영자에게 「직접 등록한 작업만 삭제할 수 있습니다.」처럼 사실과 다른 안내가 나온다. 리소스가 사유 값(예: 스케줄 행의 `delete_blocked_reason`: `owned`·`permission`·`null`)을 싣고 안내를 행 표현식으로 고른다.

```json
{
  "id": "delete",
  "disabledField": "abilities.can_delete",
  "disabledReason": "{{row.delete_blocked_reason === 'owned' ? $t('admin.schedules.action.delete_disabled_reason') : $t('auth.permission_denied')}}"
}
```

### 잔여 Props (위 절에서 다루지 않은 것 — 이 표로 §DataGrid 가 전수가 된다)

`DataGridProps` 공개 표면 전건이 이 문서에 등재되어야 한다. 아래는 위 주제별 절에 속하지 않는 나머지다.

| Prop | 타입 | 필수 | 기본값 | 설명 |
|------|------|------|--------|------|
| `emptyMessage` | `string` | ❌ | - | 데이터 0건일 때 표시할 문구 |
| `loadErrorMessage` | `string` | ❌ | - | 로딩 실패 시 표시할 문구 |
| `style` | `CSSProperties` | ❌ | - | 인라인 스타일 |
| `onRowClick` | `(row) => void` | ❌ | - | 행 클릭 콜백 |
| `onRowAction` | `(action, row) => void` | ❌ | - | 행 액션 버튼 콜백 |
| `onSortChange` | `(field, order) => void` | ❌ | - | **서버 정렬 연결점** — 지정 시 클라이언트 재정렬을 하지 않고 서버 응답 순서를 그대로 출력한다 |
| `onPageChange` | `(page) => void` | ❌ | - | 페이지 변경 콜백 |
| `onColumnVisibilityChange` | `(visible[]) => void` | ❌ | - | 컬럼 표시 변경 콜백 |
| `serverSidePagination` | `boolean` | ❌ | `false` | 서버 페이지네이션 사용 |
| `serverCurrentPage` | `number` | ❌ | - | 서버 페이지네이션 현재 페이지 |
| `serverTotalPages` | `number \| null` | ❌ | - | 서버 페이지네이션 총 페이지 (총 건수를 모르면 `null` 그대로 — 1 로 채우면 "1페이지뿐" 으로 잘못 말한다) |
| `serverHasMorePages` | `boolean` | ❌ | - | 다음 페이지 존재 여부 — 총 건수를 모르는 목록에서 "다음" 이동을 끝까지 열어 두는 신호 |
| `alwaysShowPagination` | `boolean` | ❌ | `false` | 1페이지여도 페이지네이션 노출 |
| `showFirstLast` | `boolean` | ❌ | - | 처음/마지막 페이지 버튼 노출 |
| `prevText` / `nextText` | `string` | ❌ | - | 이전/다음 버튼 라벨 |
| `selectedCountText` | `string` | ❌ | - | 선택 건수 표시 문구 |
| `requiredText` | `string` | ❌ | - | 필수 표시 문구 |
| `columnSelectorText` | `string` | ❌ | - | 컬럼 선택기 라벨 |
| `actionsColumnHeader` | `string` | ❌ | - | 액션 컬럼 헤더 라벨 |
| `dynamicColumns` | `DataGridColumn[]` | ❌ | - | 런타임 주입 컬럼 |
| `dynamicColumnsInsertAfter` | `string` | ❌ | - | 주입 컬럼을 삽입할 기준 컬럼 field |
| `cardRenderer` | `ComponentDefinition[]` | ❌ | - | 모바일 카드 뷰 커스텀 렌더링 |
| `subRowRender` | `ComponentDefinition[]` | ❌ | - | 하위 행 렌더링 |
| `expandedRowRender` | `ComponentDefinition[]` | ❌ | - | 확장 영역 렌더링(= `expandChildren` 의 별칭 표면) |
| `expandConditionField` | `string` | ❌ | - | 확장 가능 여부 판단 경로 |
| `expandColumnWidth` | `string` | ❌ | - | 확장 토글 컬럼 너비 |
| `expandIconExpanded` / `expandIconCollapsed` | `string` | ❌ | - | 확장/축소 아이콘 |

> **`editorAttrs` 는 편집기 내부 표면이라 작성 대상이 아니다** — 레이아웃 소스에 직접 적지 않는다.

> 이 절은 **전수**다 — `DataGridProps` 인터페이스가 선언한 공개 prop 과 이 문서의 언급 집합이 일치하는지 계약 표면 커버리지 검사가 기계로 대조한다.

---

## HtmlEditor 컴포넌트

**타입**: `composite` | **템플릿**: `sirsoft-admin_basic`, `sirsoft-basic`

**파일**: `templates/sirsoft-admin_basic/src/components/composite/HtmlEditor.tsx`

### Props 인터페이스

```typescript
export interface HtmlEditorProps {
  content?: string;                    // 콘텐츠 값
  onChange?: (event: { target: { name: string; value: string } }) => void;
  isHtml?: boolean;                    // HTML 모드 여부
  onIsHtmlChange?: (event: { target: { name: string; checked: boolean } }) => void;
  rows?: number;                       // Textarea 행 수 (기본: 15)
  placeholder?: string;
  label?: string;
  showHtmlModeToggle?: boolean;        // HTML 모드 체크박스 표시 (기본: true)
  contentClassName?: string;           // HtmlContent 미리보기 클래스
  purifyConfig?: any;                  // DOMPurify 설정
  className?: string;
  name?: string;                       // 콘텐츠 필드명 (기본: 'content')
  htmlFieldName?: string;              // HTML 모드 필드명 (기본: 'content_mode')
  readOnly?: boolean;
}
```

### 지원 Props 요약

| Props | 타입 | 필수 | 기본값 | 설명 |
|-------|------|------|--------|------|
| `content` | `string` | ❌ | `''` | 콘텐츠 값 |
| `onChange` | `function` | ❌ | - | 콘텐츠 변경 콜백 |
| `isHtml` | `boolean` | ❌ | `false` | HTML 모드 여부 |
| `onIsHtmlChange` | `function` | ❌ | - | HTML 모드 변경 콜백 |
| `rows` | `number` | ❌ | `15` | Textarea 행 수 |
| `placeholder` | `string` | ❌ | `''` | 플레이스홀더 |
| `label` | `string` | ❌ | - | 라벨 텍스트 |
| `showHtmlModeToggle` | `boolean` | ❌ | `true` | HTML 모드 체크박스 표시 |
| `name` | `string` | ❌ | `'content'` | 콘텐츠 필드명 |
| `htmlFieldName` | `string` | ❌ | `'content_mode'` | HTML 모드 필드명 |
| `readOnly` | `boolean` | ❌ | `false` | 읽기 전용 |

### 레이아웃 JSON 사용 예시

```html
<html-editor content="{{_local.form?.content ?? ''}}" isHtml="{{(_local.form?.content_mode ?? 'text') === 'html'}}" :rows="15" placeholder="$t:board.form.content_placeholder" label="$t:board.form.content" name="content" htmlFieldName="content_mode">
  <on type="change" event="onChange">
    <set-state target="local">
      <field name="form">
        <field name="content" value="{{$args[0].target.value}}"/>
      </field>
    </set-state>
  </on>
  <on type="change" event="onIsHtmlChange">
    <set-state target="local">
      <field name="form">
        <field name="content_mode" value="{{$args[0].target.checked ? 'html' : 'text'}}"/>
      </field>
    </set-state>
  </on>
</html-editor>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "composite",
  "name": "HtmlEditor",
  "props": {
    "content": "{{_local.form?.content ?? ''}}",
    "isHtml": "{{(_local.form?.content_mode ?? 'text') === 'html'}}",
    "rows": 15,
    "placeholder": "$t:board.form.content_placeholder",
    "label": "$t:board.form.content",
    "name": "content",
    "htmlFieldName": "content_mode"
  },
  "actions": [
    {
      "event": "onChange",
      "type": "change",
      "handler": "setState",
      "params": {
        "target": "local",
        "form": { "content": "{{$args[0].target.value}}" }
      }
    },
    {
      "event": "onIsHtmlChange",
      "type": "change",
      "handler": "setState",
      "params": {
        "target": "local",
        "form": { "content_mode": "{{$args[0].target.checked ? 'html' : 'text'}}" }
      }
    }
  ]
}
```

---

## CodeEditor 컴포넌트

**타입**: `composite` | **템플릿**: `sirsoft-admin_basic`

**파일**: `templates/sirsoft-admin_basic/src/components/composite/CodeEditor.tsx`

### Props 인터페이스

```typescript
export interface CodeEditorProps {
  value: string;                       // 에디터 값 (필수)
  onChange?: (value: string) => void;  // 값 변경 콜백
  language?: string;                   // 언어 (기본: 'json')
  height?: string;                     // 높이 (기본: '100%')
  readOnly?: boolean;
  theme?: 'vs-dark' | 'vs-light';      // 테마 (기본: 'vs-dark')
}
```

### 지원 Props 요약

| Props | 타입 | 필수 | 기본값 | 설명 |
|-------|------|------|--------|------|
| `value` | `string` | ✅ | - | 에디터 값 |
| `onChange` | `function` | ❌ | - | 값 변경 콜백 |
| `language` | `string` | ❌ | `'json'` | 언어 (json, javascript, html, css 등) |
| `height` | `string` | ❌ | `'100%'` | 에디터 높이 |
| `readOnly` | `boolean` | ❌ | `false` | 읽기 전용 |
| `theme` | `string` | ❌ | `'vs-dark'` | 에디터 테마 |

### 레이아웃 JSON 사용 예시

```html
<code-editor value="{{_local.jsonContent ?? '{}'}}" language="json" height="400px" theme="vs-dark">
  <on type="change" event="onChange">
    <set-state target="local" jsonContent="{{$args[0]}}"/>
  </on>
</code-editor>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "composite",
  "name": "CodeEditor",
  "props": {
    "value": "{{_local.jsonContent ?? '{}'}}",
    "language": "json",
    "height": "400px",
    "theme": "vs-dark"
  },
  "actions": [
    {
      "event": "onChange",
      "type": "change",
      "handler": "setState",
      "params": {
        "target": "local",
        "jsonContent": "{{$args[0]}}"
      }
    }
  ]
}
```

### 주의사항

```
HtmlEditor vs CodeEditor onChange 차이
- HtmlEditor: { target: { name, value } } 이벤트 객체 전달
- CodeEditor: 문자열 직접 전달 ($args[0]가 문자열)
```

---

## Modal 컴포넌트

**타입**: `composite` | **템플릿**: `sirsoft-admin_basic`, `sirsoft-basic`

**파일**: `templates/*/src/components/composite/Modal.tsx`

### Props 인터페이스

```typescript
export interface ModalProps {
  isOpen: boolean;                    // 모달 열림 상태 (템플릿 엔진이 자동 주입)
  onClose: () => void;                // 모달 닫기 콜백 (템플릿 엔진이 자동 주입)
  title?: string;                     // 모달 타이틀
  titlePrefix?: ComponentDefinition[]; // 타이틀 앞 컴포넌트 배열 (sirsoft-admin_basic만)
  titleSuffix?: ComponentDefinition[]; // 타이틀 뒤 컴포넌트 배열 (sirsoft-admin_basic만)
  footer?: ComponentDefinition[];     // 본문 스크롤 밖 고정 하단 영역 (두 번들 템플릿, sirsoft-basic 은 7.2.0 부터)
  icon?: string;                      // 타이틀 옆 아이콘 (sirsoft-basic만)
  iconClassName?: string;             // 아이콘 색상 클래스 (sirsoft-basic만)
  closeOnBackdropClick?: boolean;     // 배경 클릭 시 닫기 (기본: true)
  closeOnOverlayClick?: boolean;      // closeOnBackdropClick 별칭 (레이아웃 JSON 호환)
  showCloseButton?: boolean;          // 닫기 버튼 표시 (기본: true)
  closeOnEscape?: boolean;            // ESC 키로 닫기 (기본: true)
  size?: 'sm' | 'small' | 'md' | 'medium' | 'lg' | 'large' | 'xl' | '2xl'; // 이름 있는 너비 단계
  width?: string;                     // 모달 너비 (기본: '500px', size 보다 우선)
  className?: string;                 // CSS 클래스
  style?: React.CSSProperties;        // 인라인 스타일
  children?: React.ReactNode;         // 모달 내용
}
```

### 지원 Props 요약

| Props | 타입 | 필수 | 기본값 | 설명 |
|-------|------|------|--------|------|
| `isOpen` | `boolean` | ✅ | - | 모달 열림 상태 (템플릿 엔진 자동 주입) |
| `onClose` | `function` | ✅ | - | 모달 닫기 콜백 (템플릿 엔진 자동 주입) |
| `title` | `string` | ❌ | - | 모달 타이틀 |
| `titlePrefix` | `ComponentDefinition[]` | ❌ | - | 타이틀 **앞**에 렌더링할 컴포넌트 배열 (sirsoft-admin_basic) |
| `titleSuffix` | `ComponentDefinition[]` | ❌ | - | 타이틀 **뒤**에 렌더링할 컴포넌트 배열 (sirsoft-admin_basic) |
| `footer` | `ComponentDefinition[]` | ❌ | - | 본문 스크롤 **밖** 고정 하단 영역 — 취소/확인 버튼 자리 (두 번들 템플릿, 640px 이하 세로 쌓기) |
| `icon` | `string` | ❌ | - | 타이틀 옆 아이콘 (sirsoft-basic) |
| `iconClassName` | `string` | ❌ | `'text-gray-500'` | 아이콘 색상 클래스 |
| `closeOnBackdropClick` | `boolean` | ❌ | `true` | 배경 클릭 시 닫기 |
| `closeOnOverlayClick` | `boolean` | ❌ | `true` | closeOnBackdropClick 별칭 |
| `showCloseButton` | `boolean` | ❌ | `true` | 헤더 닫기 버튼 표시 |
| `closeOnEscape` | `boolean` | ❌ | `true` | ESC 키로 닫기 허용 |
| `size` | `string` | ❌ | - | 이름 있는 너비 단계 — `sm`/`small` 400px · `md`/`medium` 500px · `lg`/`large` 720px · `xl` 900px · `2xl` 1120px. 모르는 값은 기본 500px |
| `width` | `string` | ❌ | `'500px'` | 모달 너비 (**`size` 보다 우선**) |
| `className` | `string` | ❌ | - | CSS 클래스 |

### 서브트리 Props 는 템플릿마다 다르다

`footer` 는 **두 번들 템플릿 `Modal` 모두**가 같은 계약으로 그린다(본문 스크롤 밖 `modal-footer-bar`, 본문 자식과 같은
데이터 컨텍스트, 렌더 폭 640px 이하 세로 쌓기 — `sirsoft-basic` 은 7.2.0 부터). `titlePrefix`/`titleSuffix` 두 표면은
**`sirsoft-admin_basic` 의 `Modal` 에만 구현**되어 있다([Modal.tsx](../../templates/_bundled/sirsoft-admin_basic/src/components/composite/Modal.tsx) `ModalProps`).
`sirsoft-basic` 의 `Modal` 은 그 둘을 받지 않으므로 사용자 템플릿 모달에 넘기면 **조용히 렌더되지 않는다**.

`.g7.html` 마크업 표기는 `<title-prefix>`/`<title-suffix>`/`<footer>` 이며 `Modal` 자식일 때만 해당 props 로 hoist 된다
([layout-markup.md §6 임베딩](layout-markup.md)). 관리자 모달의 footer 배치 규칙은 [modal-usage.md](modal-usage.md) 참조.

### 회피 불가 모달 설정

사용자가 닫기 버튼, 배경 클릭, ESC 키로 모달을 회피할 수 없도록 설정:

```json
{
  "type": "composite",
  "name": "Modal",
  "props": {
    "title": "$t:common.error",
    "showCloseButton": false,
    "closeOnOverlayClick": false,
    "closeOnEscape": false
  },
  "children": [...]
}
```

### 레이아웃 JSON 사용 예시

#### modals 섹션에 정의 (권장)

```html
<modal>
  <modal data-ref="confirm_modal" title="$t:common.confirm" width="400px">
    <p>$t:common.confirm_message</p>
    <button type="button">
      <on type="click">
        <close-modal/>
      </on>
      $t:common.ok
    </button>
  </modal>
</modal>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "modals": [
    {
      "id": "confirm_modal",
      "type": "composite",
      "name": "Modal",
      "props": {
        "title": "$t:common.confirm",
        "width": "400px"
      },
      "children": [
        {
          "type": "basic",
          "name": "P",
          "text": "$t:common.confirm_message"
        },
        {
          "type": "basic",
          "name": "Button",
          "props": { "type": "button" },
          "text": "$t:common.ok",
          "actions": [
            {
              "type": "click",
              "handler": "closeModal"
            }
          ]
        }
      ]
    }
  ]
}
```

#### 모달 열기/닫기

앞은 모달 열기, 뒤는 모달 닫기다.

```html
<on type="click">
  <open-modal target="confirm_modal"/>
</on>
<on type="click">
  <close-modal/>
</on>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
// 모달 열기
{
  "handler": "openModal",
  "target": "confirm_modal"
}

// 모달 닫기
{
  "handler": "closeModal"
}
```

### 주의사항

```
isOpen/onClose는 템플릿 엔진이 자동 주입 - 직접 설정 불필요
modals 섹션은 반드시 배열 형식 (객체 형식 사용 시 렌더링 안 됨)
각 모달에 고유한 id 필수
✅ 회피 불가 모달: showCloseButton, closeOnOverlayClick, closeOnEscape 모두 false
```

---

## LoadingSpinner 컴포넌트

**타입**: `composite` | **템플릿**: `sirsoft-admin_basic`

**파일**: `templates/sirsoft-admin_basic/src/components/composite/LoadingSpinner.tsx`

### Props 인터페이스

```typescript
export type SpinnerSize = 'sm' | 'md' | 'lg' | 'xl';

export interface LoadingSpinnerProps {
  id?: string;               // 요소 ID (engine-v1.11.0+)
  size?: SpinnerSize;        // 스피너 크기 (기본: 'md')
  color?: string;            // 색상 클래스 (기본: 'text-blue-600')
  fullscreen?: boolean;      // 전체 화면 모드 (기본: false)
  text?: string;             // 로딩 텍스트
  className?: string;        // CSS 클래스
}
```

### 지원 Props 요약

| Props | 타입 | 필수 | 기본값 | 설명 |
|-------|------|------|--------|------|
| `id` | `string` | ❌ | - | 요소 ID (DOM selector 사용 시 필요) |
| `size` | `'sm'` \| `'md'` \| `'lg'` \| `'xl'` | ❌ | `'md'` | 스피너 크기 |
| `color` | `string` | ❌ | `'text-blue-600'` | Tailwind 색상 클래스 |
| `fullscreen` | `boolean` | ❌ | `false` | 전체 화면 모드 |
| `text` | `string` | ❌ | - | 로딩 텍스트 ($t: 다국어 지원) |
| `className` | `string` | ❌ | `''` | 추가 CSS 클래스 |

### size별 스피너 크기

| Size | 스피너 | 텍스트 |
|------|--------|--------|
| `sm` | `w-4 h-4 border-2` | `text-xs` |
| `md` | `w-8 h-8 border-2` | `text-sm` |
| `lg` | `w-12 h-12 border-3` | `text-base` |
| `xl` | `w-16 h-16 border-4` | `text-lg` |

### 레이아웃 JSON 사용 예시

#### 기본 사용

```html
<loading-spinner size="md" text="$t:common.loading"/>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "composite",
  "name": "LoadingSpinner",
  "props": {
    "size": "md",
    "text": "$t:common.loading"
  }
}
```

#### id 지정 (scrollIntoView 등 DOM selector 사용 시)

```html
<loading-spinner data-ref="loading_indicator" data-if="{{_global.infiniteScroll.isLoadingMore}}" size="sm" text="$t:common.loading" color="text-blue-600" class="py-3"/>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "id": "loading_indicator",
  "type": "composite",
  "name": "LoadingSpinner",
  "if": "{{_global.infiniteScroll.isLoadingMore}}",
  "props": {
    "size": "sm",
    "text": "$t:common.loading",
    "color": "text-blue-600",
    "className": "py-3"
  }
}
```

렌더링 결과:

```html
<div id="loading_indicator" class="flex items-center justify-center p-4" aria-live="polite" aria-busy="true">
  <div class="flex flex-col items-center justify-center gap-3 py-3">
    <div class="w-4 h-4 border-2 border-gray-200 dark:border-gray-700 border-t-current rounded-full animate-spin text-blue-600" role="status"></div>
    <span class="text-xs text-blue-600 font-medium">로딩 중...</span>
  </div>
</div>
```

#### 전체 화면 모드

```html
<loading-spinner data-if="{{_global.isLoading}}" :fullscreen="true" size="lg" text="$t:common.loading"/>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "composite",
  "name": "LoadingSpinner",
  "if": "{{_global.isLoading}}",
  "props": {
    "fullscreen": true,
    "size": "lg",
    "text": "$t:common.loading"
  }
}
```

### 주의사항

```
id prop 사용: scrollIntoView 등 DOM selector로 접근해야 할 때 필수 지정
✅ 다크 모드: 자동 지원 (border-gray-200 dark:border-gray-700)
✅ 접근성: role="status", aria-label, aria-live="polite" 자동 설정
```

---

## A · Pagination 링크

**템플릿**: `sirsoft-admin_basic`, `sirsoft-basic` (두 템플릿의 prop 이름·뜻이 같다)

화면을 옮기는 자리는 `<a href>` 로 그려야 가운데 클릭·Ctrl+클릭·우클릭 「새 탭에서 열기」가 된다(SPA 는 클릭 때 주소를 정하므로 단추로 그리면 새 탭이 없다). 보통 클릭(왼쪽 단추·수정키 없음·`target` 없음·`download` 없음)만 지금처럼 SPA 로 옮기고, 나머지는 브라우저에 맡긴다. 보통 클릭인지는 엔진 `G7Core.navigation.isPlainLeftClick` 한 곳이 판정한다 — 컴포넌트는 그 결과만 쓰고 규칙을 따로 두지 않는다. 판정 API 가 없는 옛 엔진에서는 종전처럼 SPA 로 옮긴다.

**코어 API 사용 (코어 7.1.3 · engine-v1.83.0)**: 링크 컴포넌트는 쿼리 구독·내부 링크 판정·새 창 rel 을 직접 구현하지 않고 코어를 부른다 — 쿼리 구독은 `G7Core.navigation.useLocationSearch(enabled)`(쿼리가 바뀌면 다시 그리는 React 훅), 「보통 클릭을 SPA 로 옮겨도 되는 내부 링크인가」는 `G7Core.navigation.resolveInternalHref(href)`(같은 출처 내부 링크면 경로+쿼리+해시, 아니면 `null` — `//host`·같은 출처 `//경로`·백슬래시 변형·실행 스킴은 거부), 새 창 rel 은 `G7Core.navigation.mergeRelForTarget(rel, target)`. 이 API 가 없는 옛 코어에서는 훅 대신 코어 `G7Core.navigation.subscribeLocationSearch`(7.1.2)로 구독하고 그마저 없을 때만 `popstate` 를 구독하며, 내부 링크 판정은 `href.startsWith('/') && !href.startsWith('//')` 로 대신한다. 상세·예시: [화면 이동을 링크로 쓰는 법](actions-handlers-navigation.md#링크-컴포넌트는-코어-api-를-쓴다-코어-713--engine-v1830).

### A

| Prop | 타입 | 기본값 | 설명 |
| ---- | ---- | ------ | ---- |
| `href` | string | - | 이동할 주소. 비었거나 `#` 이면 이동 없음 |
| `disabled` | boolean | `false` | 참이면 `href` 를 빼고 `aria-disabled="true"` · `tabindex="-1"` 로 그린다. 클릭해도 아무 일도 하지 않는다. `<a>` 에는 `disabled` 속성이 없으므로 꾸밈은 `disabled:` 가 아니라 **`aria-disabled:`** 변형으로 쓴다 |
| `target` | string | - | `_blank` 면 새 창. `rel` 은 코어 `G7Core.navigation.mergeRelForTarget(rel, target)` 로 정한다 — `noopener`·`noreferrer` 중 빠진 것만 덧붙이고 기존 `rel` 토큰은 지킨다. 레이아웃에서 `rel` 을 따로 적지 않아도 새 창이 `window.opener` 로 이 화면을 조작하지 못한다 |
| `mergeQuery` | boolean | `false` | 렌더할 때 현재 주소의 쿼리를 `href` 에 합친다(`G7Core.navigation.mergeQueryIntoHref` — 같은 키는 `href` 쪽이 이긴다). 새 탭도 같은 목록 조건(검색·정렬·쪽)으로 열린다. 같은 화면에서 쿼리만 바뀌어도 코어 훅 `G7Core.navigation.useLocationSearch(true)` 로 주소 변경을 구독해 `href` 를 다시 그린다 — 훅이 없는 7.1.2 코어에서는 코어 `G7Core.navigation.subscribeLocationSearch` 로 같은 화면 쿼리 교체까지 따르고, 그마저 없는 옛 코어에서만 `popstate` 를 구독해 뒤로/앞으로만 따른다. DOM 속성으로 새지 않는다 |
| `fallbackHref` | string | - | **`sirsoft-basic` 만.** 대체 주소 — `href` 가 이 사이트 주소가 아니면(실행 주소·다른 사이트·`//host`) 대신 이 주소를 `href` 로 단다. 바깥에서 정해지는 `href`(알림 이동 주소 등)가 새 탭으로 그대로 열리지 않게 하며, 보통 클릭의 `navigate` `fallbackPath` 와 같은 착지점을 적는다. 빈 `href` 는 그대로. DOM 속성으로 새지 않는다 |

| 클릭 | 동작 |
| ---- | ---- |
| 액션(`<on type="click">`) 없음 · 같은 출처 `href` · 보통 클릭 | A 가 기본 이동을 막고 SPA 로 옮긴다(문서 전체를 다시 부르지 않는다) |
| 액션 있음 | A 는 관여하지 않고 엔진이 판정한다 — 링크의 보통 클릭만 막고 실행, 수정키 클릭은 막지도 실행하지도 않는다. `path` 없는 `<navigate/>` 는 클릭한 링크의 `href` 로 간다(같은 출처만). 새 탭을 막아야 하는 링크는 진입점에 `:preventDefault="true"` |
| Ctrl·Meta·Shift·Alt · 가운데 단추 · `target="_blank"` · 바깥 주소 | 브라우저 기본(새 탭·새 창) |

```html
<!-- 목록 행의 수정 링크 — 주소는 href 한 곳, 새 탭도 같은 목록 조건 -->
<a href="/admin/users/{{row.uuid}}/edit" :mergeQuery="true"
   disabled="{{row.abilities?.can_update !== true}}"
   class="text-blue-600 dark:text-blue-400 aria-disabled:opacity-50 aria-disabled:cursor-not-allowed"
   text="$t:common.edit">
  <on type="click"><navigate :mergeQuery="true"/></on>
</a>
```

단추 겉모습을 유지해야 하는 자리(`<button>` → `<a>`)는 `class` 에 `button` 을 함께 둔다 — 관리자 템플릿 `main.css` `.button` 이 inline-flex·커서를 준다. 관리자 템플릿의 단추형 클래스(`.button` · `.btn` · `.btn-base` · `.dialog-btn-*` · `.disabled-state`)는 `disabled:` 꾸밈과 같은 `aria-disabled:` 꾸밈을 함께 가져, `<a class="button btn btn-primary" disabled="…">` 처럼 링크가 된 단추도 비활성일 때 흐려진다. 단추형 클래스를 쓰지 않는 링크는 `aria-disabled:opacity-50 aria-disabled:cursor-not-allowed` 를 직접 적는다.

### Pagination

| Prop | 타입 | 기본값 | 설명 |
| ---- | ---- | ------ | ---- |
| `pageHref` | string | - | 페이지 주소 틀. `{page}` 자리(한 겹 중괄호 — 바인딩 아님)에 쪽 번호가 들어간다. 예: `/admin/users?page={page}`. 주면 번호·이전·다음·처음·끝이 `<a href>` 가 되고 현재 쪽은 `aria-current="page"`, 갈 수 없는 이전·다음은 `href` 없는 `aria-disabled`. 보통 클릭은 `onPageChange` 그대로. 없으면 종전처럼 단추 |
| `pageHrefMergeQuery` | boolean | `false` | 페이지 주소에 현재 주소의 쿼리(검색·정렬 조건)를 합친다 |

사용자 템플릿(`sirsoft-basic`) Pagination 도 같은 두 prop 을 받는다. DataGrid · CardGrid · ExtensionCardGrid(관리자 템플릿)의 `pageHref` · `pageHrefMergeQuery` 는 내장 페이지 번호에 그대로 넘어간다([DataGrid 지원 Props 요약](#지원-props-요약) · [메뉴 · 카드 · 바로가기 링크](component-props-composite.md#메뉴--카드--바로가기-링크)). 쪽 번호를 그리는 관리자 합성 컴포넌트는 이 넷이 전부다.

---

## 관련 문서

- [컴포넌트 개발 규칙](components.md) - basic, composite, layout 컴포넌트
- [레이아웃 JSON 스키마](layout-json.md) - 컴포넌트를 레이아웃 JSON에서 사용하는 방법
- [sirsoft-admin_basic 컴포넌트](../../templates/_bundled/sirsoft-admin_basic/docs/components.md) - Admin 컴포넌트 목록
- [sirsoft-basic 컴포넌트](../../templates/_bundled/sirsoft-basic/docs/components.md) - User 컴포넌트 목록 (확장 소유)
- [에디터 컴포넌트](editors.md) - HtmlEditor, CodeEditor 상세 가이드
- [데이터 바인딩](data-binding.md) - `{{}}` 표현식, `$t:` 다국어
