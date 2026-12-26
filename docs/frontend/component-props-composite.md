# 컴포넌트 Props 레퍼런스 - Composite

> **관련 문서**: [컴포넌트 Props (Basic/DataGrid/Modal)](component-props.md) | [컴포넌트 개발 규칙](components.md) | [sirsoft-admin_basic 컴포넌트](../../templates/_bundled/sirsoft-admin_basic/docs/components.md)

---

## TL;DR (5초 요약)

```text
1. FileUploader: autoUpload, uploadTriggerEvent, imageCompression, apiEndpoints 커스터마이징
2. DynamicFieldList: columns 정의, enableDrag, errors 자동 매핑 (fields.0.name.ko → per-row)
3. TagInput: creatable, delimiters, splitOnPaste, isMulti, tagVariants 색상 맵핑
4. MultilingualInput: layout('inline'|'tabs'|'compact'), availableLocales, inputType
5. Toggle: size('sm'|'md'|'lg'), description 텍스트 | RadioGroup: inline 가로 배치
6. HtmlContent: isHtml prop으로 HTML/텍스트 분기 — DB *_mode 필드 → isHtml 연동 패턴 필수 숙지
```

---

## 목차

1. [FileUploader](#fileuploader)
2. [DynamicFieldList](#dynamicfieldlist)
3. [TagInput](#taginput)
4. [MultilingualInput](#multilingualinput)
5. [Toggle](#toggle)
6. [Checkbox](#checkbox)
7. [RadioGroup](#radiogroup)
8. [SearchBar](#searchbar)
9. [HtmlContent](#htmlcontent)
10. [SearchableDropdown](#searchabledropdown)
11. [TabNavigation · TabNavigationScroll](#tabnavigation--tabnavigationscroll)
12. [메뉴 · 카드 · 바로가기 링크](#메뉴--카드--바로가기-링크)

---

## FileUploader

**템플릿**: `sirsoft-admin_basic`, `sirsoft-basic`

파일/이미지 업로드 컴포넌트. 드래그앤드롭, 이미지 압축, 병렬 업로드, 대표 이미지 선택을 지원합니다.

### Props

| Prop | 타입 | 기본값 | 설명 |
| ---- | ---- | ------ | ---- |
| `uploadTriggerEvent` | string | - | 업로드 트리거 이벤트명 (emitEvent와 연동) |
| `attachmentableType` | string | - | 첨부 대상 모델 타입 (예: `'Product'`) |
| `attachmentableId` | number | - | 첨부 대상 모델 ID |
| `collection` | string | `'default'` | 컬렉션명 |
| `maxFiles` | number | `10` | 최대 첨부 개수 |
| `maxSize` | number | `10` | 파일당 최대 크기 (MB) |
| `maxConcurrentUploads` | number | `1` | 동시 업로드 수. 1 이면 고른 순서대로 하나씩 올린다. 2 이상이면 서버가 도착 순서로 번호를 매기는 경우 저장 순서가 완료 순서가 된다(화면 목록·완료 콜백·저장 목록은 어느 값이든 고른 순서를 지킨다) |
| `accept` | string | - | 허용 확장자 (예: `"image/*"`, `".jpg,.png,.pdf"`) |
| `imageCompression` | object | - | 이미지 압축 옵션 `{ maxSizeMB, maxWidthOrHeight }` |
| `autoUpload` | boolean | `true` | 파일 선택 시 즉시 업로드 여부 |
| `uploadParams` | object | - | 업로드 시 추가 FormData 파라미터 |
| `initialFiles` | Attachment[] | - | 초기 첨부파일 목록 |
| `disabled` | boolean | `false` | 비활성화 (읽기 전용) |
| `roleIds` | number[] | - | 접근 가능 역할 ID 배열 |
| `enablePrimarySelection` | boolean | `false` | 대표 파일 선택 기능 활성화 |
| `primaryFileId` | number \| null | - | 현재 대표 파일 ID |
| `confirmBeforeRemove` | boolean | `false` | 삭제 전 확인 모달 표시 |
| `confirmRemoveTitle` | string | - | 삭제 확인 모달 제목 |
| `confirmRemoveMessage` | string | - | 삭제 확인 모달 메시지 |
| `apiEndpoints` | object | - | API 엔드포인트 커스터마이징 |
| `enableDescription` | boolean | `false` | 첨부마다 한 줄 설명 칸 (7.2.2). 결과 항목에 `description`(앞뒤 공백 제거, 비면 `null`)이 실린다. 꺼져 있으면 칸도 키도 없다(종전 모양) |
| `descriptionMaxLength` | number | `255` | 설명 칸 최대 글자 수 |
| `descriptionPlaceholder` | string | `$t:attachment.description_placeholder` | 설명 칸 안내 문구 |
| `className` | string | - | 추가 CSS 클래스 |

설명을 저장하는 화면은 `description` 키가 **있는** 항목만 저장 본문에 싣는다 — 이 키를 모르는 대체 업로더의 항목까지 `null` 로 실으면 저장된 설명이 지워진다. 계약: [attachment-uploader.md](../extension/attachment-uploader.md) 「첨부 설명」.

### apiEndpoints 구조

```json
{
  "apiEndpoints": {
    "upload": "/api/admin/sirsoft-ecommerce/products/attachments",
    "delete": "/api/admin/sirsoft-ecommerce/products/attachments/:id",
    "reorder": "/api/admin/sirsoft-ecommerce/products/attachments/reorder"
  }
}
```

### imageCompression 구조

```json
{
  "imageCompression": {
    "maxSizeMB": 1,
    "maxWidthOrHeight": 1920
  }
}
```

### 콜백 이벤트

| 이벤트 | $args[0] 값 | 설명 |
| ------ | ----------- | ---- |
| `onUploadComplete` | Attachment[] | 업로드 완료 시 |
| `onUploadError` | `{ error, file }` | 업로드 에러 시 |
| `onRemove` | number (파일 ID) | 파일 삭제 시 |
| `onFilesChange` | PendingFile[] | 대기 파일을 더하거나 뺐을 때. 처음 그려질 때(빈 목록)는 부르지 않는다 — 「변경 있음」(`hasChanges`)을 켜는 데 그대로 써도 화면을 열자마자 켜지지 않는다 (admin_basic 1.1.0·basic 1.2.0) |
| `onPrimaryChange` | number \| null | 대표 파일 변경 시 |

### 사용 예시

```html
<file-uploader attachmentableType="Product" attachmentableId="{{route.id}}" collection="images" :maxFiles="10" :maxSize="10" accept="image/*" initialFiles="{{product?.data?.attachments ?? []}}" :enablePrimarySelection="true" primaryFileId="{{_local.featuredImageId}}">
  <prop name="imageCompression">
    <field name="maxSizeMB" :value="1"/>
    <field name="maxWidthOrHeight" :value="1920"/>
  </prop>
</file-uploader>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "composite",
  "name": "FileUploader",
  "props": {
    "attachmentableType": "Product",
    "attachmentableId": "{{route.id}}",
    "collection": "images",
    "maxFiles": 10,
    "maxSize": 10,
    "accept": "image/*",
    "imageCompression": { "maxSizeMB": 1, "maxWidthOrHeight": 1920 },
    "initialFiles": "{{product?.data?.attachments ?? []}}",
    "enablePrimarySelection": true,
    "primaryFileId": "{{_local.featuredImageId}}"
  }
}
```

### 수동 업로드 패턴

```html
<file-uploader :autoUpload="false" uploadTriggerEvent="upload:product_images">
  <prop name="uploadParams">
    <field name="temp_key" value="{{_local.ui.imageTempKey}}"/>
  </prop>
</file-uploader>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "composite",
  "name": "FileUploader",
  "props": {
    "autoUpload": false,
    "uploadTriggerEvent": "upload:product_images",
    "uploadParams": { "temp_key": "{{_local.ui.imageTempKey}}" }
  }
}
```

> 저장 버튼에서 `emitEvent` 핸들러로 `"upload:product_images"` 이벤트를 발행하면 업로드가 시작됩니다.

---

## DynamicFieldList

**템플릿**: `sirsoft-admin_basic`

동적 필드 목록 컴포넌트. 행 추가/삭제, 드래그 정렬, 다국어 입력, 검증 에러 매핑을 지원합니다.

### Props

| Prop | 타입 | 기본값 | 설명 |
| ---- | ---- | ------ | ---- |
| `items` | object[] | - | 데이터 항목 배열 |
| `columns` | DynamicFieldColumn[] | - | 컬럼 정의 |
| `enableDrag` | boolean | `true` | 드래그앤드롭 정렬 활성화 |
| `showIndex` | boolean | `true` | 순번 표시 |
| `minItems` | number | `0` | 최소 항목 수 (이하 삭제 불가) |
| `maxItems` | number | - | 최대 항목 수 (이상 추가 불가) |
| `addLabel` | string | `'항목 추가'` | 추가 버튼 라벨 |
| `emptyMessage` | string | `'항목이 없습니다.'` | 빈 상태 메시지 |
| `readOnly` | boolean | `false` | 읽기 전용 모드 |
| `errors` | object | - | 검증 에러 객체 |
| `itemIdKey` | string | `'_id'` | 항목별 고유 ID 키 |
| `rowActions` | RowAction[] | - | 행 액션 정의 |
| `name` | string | - | 폼 필드 이름 |
| `className` | string | - | 테이블 className |
| `headerClassName` | string | - | 헤더 className |
| `rowClassName` | string | - | 행 className |

### DynamicFieldColumn 구조

| 필드 | 타입 | 설명 |
| ---- | ---- | ---- |
| `key` | string | 데이터 필드명 |
| `label` | string | 컬럼 라벨 |
| `type` | string | `'input'` \| `'number'` \| `'select'` \| `'textarea'` \| `'multilingual'` \| `'custom'` |
| `width` | string | 컬럼 너비 (Tailwind 클래스, 예: `'w-48'`) |
| `placeholder` | string | 플레이스홀더 |
| `required` | boolean | 필수 여부 (헤더에 * 표시) |
| `options` | array | Select 옵션 (`type: 'select'`일 때) |
| `min` / `max` / `step` | number | 숫자 범위 (`type: 'number'`일 때) |
| `readOnly` | boolean | 컬럼별 읽기 전용 |
| `readOnlyCondition` | string | 조건부 읽기 전용 (필드명, `!` prefix로 부정) |

### 검증 에러 매핑

서버 검증 에러를 행별로 자동 추출합니다.

```text
서버 응답: { "fields.0.name.ko": ["필수 항목입니다"], "fields.1.content.ko": ["너무 깁니다"] }
                ↓ 자동 변환
행 0 에러: { "name.ko": ["필수 항목입니다"] }
행 1 에러: { "content.ko": ["너무 깁니다"] }
```

```html
<dynamic-field-list errors="{{_local.errors ?? {}}}"/>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "composite",
  "name": "DynamicFieldList",
  "props": {
    "errors": "{{_local.errors ?? {}}}"
  }
}
```

### 콜백 이벤트

| 이벤트 | $args[0] 값 | 설명 |
| ------ | ----------- | ---- |
| `onChange` | object[] | 데이터 변경 시 (전체 items 배열) |
| `onAddItem` | - | 항목 추가 시 |
| `onRemoveItem` | `{ index, item }` | 항목 삭제 시 |
| `onReorder` | object[] | 순서 변경 시 (정렬된 items) |

### 사용 예시

```html
<dynamic-field-list items="{{_local.fields ?? []}}" :enableDrag="true" :minItems="1" :maxItems="10" errors="{{_local.errors ?? {}}}">
  <prop name="columns">
    <item key="label" label="$t:common.label" type="multilingual" :required="true"/>
    <item key="value" label="$t:common.value" type="input"/>
    <item key="count" label="$t:common.count" type="number" :min="0"/>
  </prop>
</dynamic-field-list>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "composite",
  "name": "DynamicFieldList",
  "props": {
    "items": "{{_local.fields ?? []}}",
    "columns": [
      { "key": "label", "label": "$t:common.label", "type": "multilingual", "required": true },
      { "key": "value", "label": "$t:common.value", "type": "input" },
      { "key": "count", "label": "$t:common.count", "type": "number", "min": 0 }
    ],
    "enableDrag": true,
    "minItems": 1,
    "maxItems": 10,
    "errors": "{{_local.errors ?? {}}}"
  }
}
```

---

## TagInput

**템플릿**: `sirsoft-admin_basic`

태그 선택/생성 컴포넌트. 자동완성, 새 태그 생성, 붙여넣기 분할, 그룹화를 지원합니다.

### Props

| Prop | 타입 | 기본값 | 설명 |
| ---- | ---- | ------ | ---- |
| `value` | array \| string \| number | - | 선택된 값. `null`·`undefined` 는 빈 값이다. 빈 문자열·공백만 있는 항목은 태그로 그리지 않고 값에서 뺀다 — 폼 자동 바인딩은 상태 값이 `null` 인 칸에 `''` 를 넘긴다. 단 `''` 가 `options` 의 값이면(단일 선택의 「전체」 등) 고른 값으로 둔다(sirsoft-admin_basic 1.2.1) |
| `options` | TagOption[] | - | 선택 가능한 옵션 목록 |
| `creatable` | boolean | `false` | 새 항목 추가 가능 여부 |
| `isMulti` | boolean | `true` | 다중 선택 여부 |
| `isClearable` | boolean | `true` | 선택 해제 가능 (싱글 모드) |
| `isSearchable` | boolean | `true` | 검색 가능 여부 |
| `maxItems` | number | - | 최대 선택 개수 (멀티 모드) |
| `delimiters` | string[] | `[',']` | 태그 구분자 (creatable 모드) |
| `splitOnPaste` | boolean | `true` | 붙여넣기 시 자동 분리 |
| `onInputChange` | action | - | 검색어가 바뀔 때마다(키 입력마다) 부르는 콜백. 주면 서버 검색 칸으로 동작한다 — 검색어로 서버에서 선택지를 받아 `options` 로 넘긴다 |
| `searchResultsFor` | string | - | 지금 `options` 의 (고르지 않은) 후보가 어느 검색어의 결과인지. 주면 입력칸의 검색어와 같은 검색어의 결과만 보이고, 그 결과가 아직 없으면 「받는 중」으로 보인다. 아직 검색한 적이 없거나 결과를 비웠으면 빈 문자열. 주지 않으면 선택지가 바뀔 때까지 라벨로 거른다 |
| `placeholder` | string | - | 입력창 placeholder |
| `noOptionsMessage` | string | - | 검색 결과 없을 때 메시지 |
| `formatCreateLabel` | string | - | 새 항목 추가 라벨 |
| `createLabelSuffix` | string | - | 새 항목 추가 접미사. 넘기면 값 뒤에 붙인다. 생략하면 화면 언어 문장 `common.tag_input.create_label`(값 자리 `{{value}}`, 없으면 `Add {값}`)이 어순을 정한다 |
| `disabled` | boolean | `false` | 비활성화 |
| `tagVariants` | object | - | 태그 값별 색상 맵핑 |
| `defaultVariant` | string | - | 기본 태그 색상 |
| `name` | string | - | 폼 필드 이름 |
| `className` | string | - | 추가 CSS 클래스 |
| `aria-label` | string | - | 입력칸 접근 가능한 이름. 있으면 곁 라벨을 잇지 않는다. 보이는 제목이 없는 자리에서는 반드시 준다 |
| `aria-labelledby` | string | - | 입력칸 이름이 될 요소 id |

> 서버 검색 칸은 결과와 함께 그 결과를 부른 검색어를 상태에 담아 넘긴다(`options` 와 `searchResultsFor` 를 한 번에 갱신) — 검색어를 넘기지 않으면 새 결과가 오기 전까지 앞 검색의 결과가 지금 검색어의 결과처럼 보인다.

> **MultilingualTagInput** 도 같은 `aria-label`·`aria-labelledby` 를 받는다. 이름 차례는 `aria-label` → `aria-labelledby` → 곁 라벨(`form-label` 등) → (마지막 수단) `placeholder` 다 — placeholder 는 입력하면 사라지므로 곁 라벨이 없는 자리에서는 `aria-label` 을 준다.

### TagOption 구조

| 필드 | 타입 | 설명 |
| ---- | ---- | ---- |
| `value` | string \| number | 옵션 값 |
| `label` | string | 표시 라벨 |
| `count` | number | 카운트 표시 (선택사항) |
| `isDisabled` | boolean | 비활성화 |
| `group` | string | 그룹명 (드롭다운 그룹 헤더) |
| `description` | string | 상세 설명 (옵션 아래 표시) |

### tagVariants 색상

사용 가능한 variant: `'blue'`, `'green'`, `'amber'`, `'red'`, `'purple'`, `'gray'`

```json
{
  "tagVariants": {
    "active": "green",
    "inactive": "gray",
    "pending": "amber"
  },
  "defaultVariant": "blue"
}
```

### 콜백 이벤트

| 이벤트 | $args[0] 값 | 설명 |
| ------ | ----------- | ---- |
| `onChange` | (string \| number)[] | 값 변경 시 (태그 배열) |
| `onCreateOption` | string | 새 옵션 생성 시 (입력값) |
| `onInputChange` | string | 검색 입력 변경 시 (비동기 검색용) |
| `onBeforeRemove` | TagOption | 삭제 전 확인 (true: 허용) |

### 사용 예시

```html
<tag-input value="{{_local.selectedTags ?? []}}" options="{{$computed.tagOptions ?? []}}" :creatable="true" :maxItems="10" :splitOnPaste="true" placeholder="$t:common.select_tags">
  <prop name="delimiters">
    <item>,</item>
    <item>;</item>
  </prop>
  <on event="onChange">
    <set-state target="local" selectedTags="{{$args[0]}}"/>
  </on>
</tag-input>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "composite",
  "name": "TagInput",
  "props": {
    "value": "{{_local.selectedTags ?? []}}",
    "options": "{{$computed.tagOptions ?? []}}",
    "creatable": true,
    "maxItems": 10,
    "delimiters": [",", ";"],
    "splitOnPaste": true,
    "placeholder": "$t:common.select_tags"
  },
  "actions": [
    {
      "event": "onChange",
      "handler": "setState",
      "params": { "target": "local", "selectedTags": "{{$args[0]}}" }
    }
  ]
}
```

---

## MultilingualInput

**템플릿**: `sirsoft-admin_basic`

다국어 입력 컴포넌트. 인라인/탭/컴팩트 레이아웃으로 로케일별 텍스트를 입력합니다.

### Props

| Prop | 타입 | 기본값 | 설명 |
| ---- | ---- | ------ | ---- |
| `value` | object | - | 다국어 값 (`{ ko: "...", en: "..." }`) |
| `inputType` | string | `'text'` | 입력 타입: `'text'` \| `'textarea'` |
| `layout` | string | `'inline'` | 레이아웃: `'inline'` \| `'tabs'` \| `'compact'` |
| `availableLocales` | LocaleOption[] | - | 사용 가능한 언어 목록 |
| `defaultLocale` | string | - | 기본(필수 `*`) 언어 코드. 생략하면 사이트 기본 언어(`_global.appConfig.siteLocale`) — 보는 사람의 언어가 아니다(서버 필수 규칙과 같은 값) |
| `placeholder` | string | - | 입력창 placeholder |
| `required` | boolean | `false` | 필수 입력 여부 |
| `disabled` | boolean | `false` | 비활성화 |
| `maxLength` | number | - | 최대 길이 |
| `rows` | number | - | textarea 행 수 (`inputType: 'textarea'`일 때) |
| `error` | string | - | 에러 메시지 |
| `name` | string | - | 폼 필드 이름 |
| `showCodeOnMobile` | boolean | `false` | 모바일에서 언어 코드로 표시 |
| `stacked` | boolean | `false` | `compact` 배치에서 언어 단추 줄 아래에 입력칸을 놓는다 — 표 칸처럼 좁은 자리에서 입력칸이 칸 너비를 다 쓴다 |
| `className` | string | - | 추가 CSS 클래스 |
| `ariaLabel` | string | - | 입력칸 접근 가능한 이름(`aria-label` 로 줘도 같다). 켜진 언어가 둘 이상이면 각 언어 칸이 「{이름} ({언어명})」, 하나면 「{이름}」으로 읽힌다. 없으면 컴포넌트 바깥 곁의 라벨(`form-label` 등)을 잇는다 — 표 안처럼 곁 라벨이 없는 자리에서는 반드시 준다 |

### 레이아웃 모드

| 모드 | 설명 |
| ---- | ---- |
| `inline` | 모든 언어를 수직으로 나열 (기본) |
| `tabs` | 탭으로 언어 전환 |
| `compact` | 탭과 입력 필드가 한 줄에 표시 |

### LocaleOption 구조

```json
{ "code": "ko", "name": "Korean", "nativeName": "한국어" }
```

### availableLocales 정책

`availableLocales` prop 은 활성 코어 언어팩을 따라가도록 **동적 바인딩** 합니다. 정적 배열 (`[{code:"ko", ...}, {code:"en", ...}]`) 로 작성하면 ja 등 추가 언어팩이 활성화돼도 입력 탭이 노출되지 않아 데이터 입력이 거부됩니다.

```json
// ✅ DO: _global.appConfig.supportedLocales 기반 동적 매핑
"availableLocales": "{{(_global.appConfig?.supportedLocales ?? ['ko', 'en']).map(l => ({ code: l, name: _global.appConfig?.localeNames?.[l] ?? l, nativeName: _global.appConfig?.localeNames?.[l] ?? l }))}}"

// ❌ DON'T: ko/en 정적 하드코딩 — 활성 언어팩 ja 미반영
"availableLocales": [
  { "code": "ko", "name": "한국어", "nativeName": "한국어" },
  { "code": "en", "name": "English", "nativeName": "English" }
]
```

prop 미지정 시 컴포넌트가 `G7Core.locale.supported()` 로 자동 폴백 — **prop 자체를 생략해도 무방** 합니다 (가장 권장).

### 사용 예시

```html
<multilingual-input value="{{_local.form.name ?? {}}}" layout="tabs" inputType="text" placeholder="$t:common.enter_name" :required="true"/>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "composite",
  "name": "MultilingualInput",
  "props": {
    "value": "{{_local.form.name ?? {}}}",
    "layout": "tabs",
    "inputType": "text",
    "placeholder": "$t:common.enter_name",
    "required": true
  }
}
```

---

## Toggle

**템플릿**: `sirsoft-admin_basic`

토글 스위치 컴포넌트. 세 가지 크기와 선택적 라벨/설명을 지원합니다.

### Props

| Prop | 타입 | 기본값 | 설명 |
| ---- | ---- | ------ | ---- |
| `checked` | boolean | - | 체크 상태 |
| `value` | boolean | - | 체크 상태 (`checked`의 대체) |
| `size` | string | `'md'` | 크기: `'sm'` \| `'md'` \| `'lg'` |
| `label` | string | - | 라벨 텍스트 |
| `ariaLabel` | string | - | 보이는 라벨 없이 스위치에만 붙이는 접근 가능한 이름. 라벨이 스위치 밖(표 열 머리글·행 제목)에 있을 때 쓴다. 없으면 `label` → 곁 제목(`aria-labelledby` 자동 연결) → `name` 순 |
| `description` | string | - | 설명 텍스트 (라벨 아래 작은 글씨) |
| `disabled` | boolean | `false` | 비활성화 |
| `name` | string | - | 폼 필드 이름 |
| `className` | string | - | 추가 CSS 클래스 |

### 크기 비교

| 크기 | 사용 시점 |
| ---- | --------- |
| `sm` | 테이블 셀, 밀집 UI |
| `md` | 일반 폼 필드 (기본) |
| `lg` | 강조가 필요한 설정 |

### 사용 예시

```html
<toggle checked="{{_local.form.is_active ?? false}}" size="md" label="$t:common.active" description="$t:admin.settings.active_description">
  <on type="change">
    <set-state target="local" form.is_active="{{$event.target.checked}}"/>
  </on>
</toggle>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "composite",
  "name": "Toggle",
  "props": {
    "checked": "{{_local.form.is_active ?? false}}",
    "size": "md",
    "label": "$t:common.active",
    "description": "$t:admin.settings.active_description"
  },
  "actions": [
    {
      "type": "change",
      "handler": "setState",
      "params": { "target": "local", "form.is_active": "{{$event.target.checked}}" }
    }
  ]
}
```

---

## Checkbox

**템플릿**: `sirsoft-admin_basic`, `sirsoft-basic`

체크박스 컴포넌트. `indeterminate` 상태로 부분 선택을 표현합니다.

> **참고**: Checkbox는 Basic 컴포넌트이지만, `indeterminate` prop이 특수하므로 여기에 포함합니다.

### 추가 Props

| Prop | 타입 | 기본값 | 설명 |
| ---- | ---- | ------ | ---- |
| `indeterminate` | boolean | `false` | 부분 선택 상태 (HTML 속성이 아닌 DOM 프로퍼티) |
| `label` | string | - | 라벨 텍스트 |

> 표준 HTML input 속성(`checked`, `disabled`, `name`, `value`, `className` 등)을 모두 지원합니다.

### indeterminate 사용 예시

```html
<checkbox checked="{{$computed.allSelected}}" indeterminate="{{$computed.someSelected &amp;&amp; !$computed.allSelected}}"/>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "basic",
  "name": "Checkbox",
  "props": {
    "checked": "{{$computed.allSelected}}",
    "indeterminate": "{{$computed.someSelected && !$computed.allSelected}}"
  }
}
```

---

## RadioGroup

**템플릿**: `sirsoft-admin_basic`

라디오 버튼 그룹 컴포넌트. 수직/수평 배치와 옵션별 비활성화를 지원합니다.

### Props

| Prop | 타입 | 기본값 | 설명 |
| ---- | ---- | ------ | ---- |
| `name` | string | - | 그룹 이름 (필수) |
| `value` | string | - | 현재 선택된 값 |
| `options` | RadioOption[] | - | 라디오 옵션 배열 |
| `inline` | boolean | `false` | 인라인(가로) 배치 |
| `disabled` | boolean | `false` | 전체 비활성화 |
| `size` | string | `'md'` | 크기: `'sm'` \| `'md'` \| `'lg'` |
| `label` | string | - | 그룹 라벨 |
| `error` | string | - | 에러 메시지 |
| `className` | string | - | 추가 CSS 클래스 |

### RadioOption 구조

| 필드 | 타입 | 설명 |
| ---- | ---- | ---- |
| `value` | string | 옵션 값 |
| `label` | string | 옵션 라벨 |
| `disabled` | boolean | 개별 옵션 비활성화 |

### 사용 예시

```html
<radio-group name="shipping_type" value="{{_local.form.shipping_type ?? 'standard'}}" :inline="true">
  <prop name="options">
    <item value="standard" label="$t:common.standard"/>
    <item value="express" label="$t:common.express"/>
    <item value="pickup" label="$t:common.pickup" :disabled="true"/>
  </prop>
  <on type="change">
    <set-state target="local" form.shipping_type="{{$event.target.value}}"/>
  </on>
</radio-group>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "composite",
  "name": "RadioGroup",
  "props": {
    "name": "shipping_type",
    "value": "{{_local.form.shipping_type ?? 'standard'}}",
    "options": [
      { "value": "standard", "label": "$t:common.standard" },
      { "value": "express", "label": "$t:common.express" },
      { "value": "pickup", "label": "$t:common.pickup", "disabled": true }
    ],
    "inline": true
  },
  "actions": [
    {
      "type": "change",
      "handler": "setState",
      "params": { "target": "local", "form.shipping_type": "{{$event.target.value}}" }
    }
  ]
}
```

---

## SearchBar

**템플릿**: `sirsoft-admin_basic`, `sirsoft-basic`

검색 바 컴포넌트. 자동완성 제안과 검색 버튼을 지원합니다.

### Props

| Prop | 타입 | 기본값 | 설명 |
| ---- | ---- | ------ | ---- |
| `value` | string | - | 검색어 |
| `placeholder` | string | - | 플레이스홀더 |
| `showButton` | boolean | `false` | 검색 버튼 표시 |
| `suggestions` | SearchSuggestion[] | - | 자동완성 제안 목록 |
| `showSuggestions` | boolean | - | 제안 목록 표시 여부 |
| `name` | string | - | 폼 필드 이름 |
| `className` | string | - | 추가 CSS 클래스 |
| `style` | object | - | 인라인 스타일 |

### SearchSuggestion 구조

```json
{ "id": 1, "text": "검색어 제안" }
```

### 콜백 이벤트

| 이벤트 | $args[0] 값 | 설명 |
| ------ | ----------- | ---- |
| `onChange` | ChangeEvent | 검색어 변경 시 (DOM 이벤트) |
| `onSubmit` | FormEvent | 검색 제출 시 |
| `onSuggestionClick` | SearchSuggestion | 제안 항목 클릭 시 |

### 사용 예시

```html
<search-bar value="{{_local.searchKeyword ?? ''}}" placeholder="$t:common.search" :showButton="true">
  <on type="change">
    <set-state target="local" searchKeyword="{{$event.target.value}}"/>
  </on>
</search-bar>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "composite",
  "name": "SearchBar",
  "props": {
    "value": "{{_local.searchKeyword ?? ''}}",
    "placeholder": "$t:common.search",
    "showButton": true
  },
  "actions": [
    {
      "type": "change",
      "handler": "setState",
      "params": { "target": "local", "searchKeyword": "{{$event.target.value}}" }
    }
  ]
}
```

---

## HtmlContent

HTML 콘텐츠와 일반 텍스트를 안전하게 렌더링하는 컴포넌트입니다.

### Props

| Prop | 타입 | 필수 | 기본값 | 설명 |
|------|------|------|--------|------|
| `content` | `string` | ❌ | `''` | 렌더링할 콘텐츠 (HTML 또는 텍스트) |
| `text` | `string` | ❌ | - | 레이아웃 JSON용 콘텐츠 (`content`보다 우선) |
| `isHtml` | `boolean` | ❌ | `true` | HTML 렌더링 여부 |
| `className` | `string` | ❌ | `''` | 컨테이너 CSS 클래스 |
| `purifyConfig` | `object` | ❌ | - | DOMPurify 커스텀 설정 (isHtml=true 시만) |
| `imageSizes` | `string` | ❌ | `"(min-width: 1024px) 768px, 100vw"` | 본문 이미지 srcset 의 `sizes` 값 (isHtml=true 시만) |
| `ugcLinks` | `boolean` | ❌ | `false` | 회원 작성 본문의 링크 rel 정리 (7.2.2, isHtml=true 시만). 다른 호스트 http(s) 링크 → `noopener noreferrer nofollow ugc`, 같은 사이트·상대 주소는 작성자 rel 을 지우고 `target="_blank"` 면 `noopener noreferrer` 만. 게시판 글·답글·리뷰처럼 회원이 쓴 본문에서만 켠다. 봇 화면 짝: `HtmlSanitizer::sanitizeContent(..., ugcLinks: true)` |

### 본문 이미지 표시

저장된 본문은 바꾸지 않고 표시 직전에만 고친다. 봇 화면(`HtmlSanitizer::sanitizeContent`)도 같은 규칙이다.

| 대상 | 처리 |
|------|------|
| 서빙 경로 이미지(같은 출처 + 등록 패턴) | `src` → 본문 이미지 규격(환경설정 「본문 이미지 규격」, 기본 `lg`), `srcset` → 이미지에 정수 `width` 가 있으면 그 가로 이하의 숫자 요청 대상 규격(`640w`·`1280w`·`1920w` 중)만, 모르면 넣지 않음, `sizes` → `srcset` 을 넣을 때만 `imageSizes`(작성자가 적지 않았을 때만), `loading="lazy"`·`decoding="async"`(작성자가 적지 않았을 때만) |
| 외부·`/storage/...`·`data:` 이미지 | 변경 없음 |
| 링크(`<a>`) 밖 이미지 | `role="button"`·`tabindex="0"`·다국어 `aria-label`. 클릭·Enter·Space 로 확대 보기(ImageGallery)가 원본 주소로 열리고, 슬라이드는 같은 본문의 확대 대상 이미지 전부, 시작은 누른 이미지 |
| 링크 안 이미지 | 링크 이동 (확대 보기 없음) |
| 편집 캔버스(`editorAttrs` 주입) | 썸네일만, 확대 보기 표식 없음 |

### isHtml에 따른 렌더링 분기

| `isHtml` | 렌더링 방식 | 스타일 |
|----------|-----------|--------|
| `true` | `dangerouslySetInnerHTML` + DOMPurify 정화 | `prose dark:prose-invert` (Tailwind Typography) |
| `false` | React 텍스트 노드 (이스케이프됨) | `whitespace-pre-wrap` (줄바꿈 보존) |

### DB `*_mode` 필드 → `isHtml` 연동 패턴 (CRITICAL)

G7에서는 콘텐츠의 렌더링 모드를 DB의 `*_mode` 컬럼(`'text'` / `'html'`)으로 관리합니다.
이 값이 API를 거쳐 프론트엔드 `isHtml` prop으로 변환되는 전체 흐름을 이해해야 합니다.

#### 데이터 흐름

```text
1. DB 컬럼        → description_mode: 'text' | 'html'
2. API Resource   → 'description_mode' => $this->description_mode
3. 레이아웃 JSON  → "isHtml": "{{(product.data?.description_mode ?? 'text') === 'html'}}"
4. HtmlContent    → isHtml=true → HTML 렌더링 / isHtml=false → 텍스트 렌더링
```

#### 적용 사례

| 기능 | DB 컬럼 | API Resource 필드 | 레이아웃 표현식 |
|------|---------|-------------------|----------------|
| 상품 설명 | `products.description_mode` | `description_mode` | `{{(product.data?.description_mode ?? 'text') === 'html'}}` |
| 게시글 본문 | `posts.content_mode` | `content_mode` | `{{(post?.data?.content_mode ?? 'text') === 'html'}}` |
| 페이지 콘텐츠 | `pages.content_mode` | `content_mode` | `{{(page?.data?.content_mode ?? 'html') === 'html'}}` |
| 공통정보 | `common_infos.content_mode` | `common_info.content_mode` | `{{product.data?.common_info?.content_mode === 'html'}}` |

#### 레이아웃 JSON 사용 예시

```html
<html-content content="{{product.data?.description_localized ?? ''}}" isHtml="{{(product.data?.description_mode ?? 'text') === 'html'}}" class="prose dark:prose-invert max-w-none"/>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "type": "composite",
  "name": "HtmlContent",
  "props": {
    "content": "{{product.data?.description_localized ?? ''}}",
    "isHtml": "{{(product.data?.description_mode ?? 'text') === 'html'}}",
    "className": "prose dark:prose-invert max-w-none"
  }
}
```

#### 주의사항

```text
1. API Resource에 *_mode 필드 누락 시 → 프론트엔드 기본값('text')으로 fallback → HTML 미렌더링
2. Admin Resource와 Public Resource 양쪽 모두에 *_mode 필드 포함 필수
3. 기본값은 기능별로 다름: 상품/게시글은 'text', 페이지는 'html'
4. isHtml=true 시 DOMPurify 자동 적용 — 별도 sanitize 불필요
5. 백엔드에서도 description_mode='html'일 때 HTMLPurifier로 서버 사이드 정화
```

### 보안

- `isHtml=true`: DOMPurify FORBID 방식 — `script`, `iframe`, `form` 등 위험 태그 차단, 나머지 허용
- 외부 링크(`http://`, `https://`)에 `rel="noopener noreferrer"` 자동 추가
- `purifyConfig`로 커스터마이징 가능하나, 보안 기본값(`FORBID_TAGS`, `FORBID_ATTR`)은 항상 유지

---

## SearchableDropdown

**템플릿**: `sirsoft-admin_basic`

검색어로 옵션을 좁혀 고르는 드롭다운(단일·다중). 트리거 단추는 「{이름} {현재 값}」으로 읽힌다.

### 접근 가능한 이름

| Prop | 타입 | 기본값 | 설명 |
| ---- | ---- | ------ | ---- |
| `aria-label` | string | - | 트리거 단추 이름. 단추는 「{이름} {현재 값}」(예: 「작성자 홍길동」)으로 읽힌다. 고른 값이 없으면(값이 빈 문자열이거나 옵션에 없는 값도 포함) 안내 글자(`triggerLabel`)는 잇지 않고 이름만 읽힌다 |
| `aria-labelledby` | string | - | 이름이 될 요소 id. 단추는 「{그 요소 글자} {현재 값}」으로 읽힌다 |

선택지에 `iconClass` 를 주면 목록과 단추(고른 값이 하나일 때)의 라벨 앞에 국기 등 그림을 그린다 — [선택지 그림(iconClass)](component-props.md#선택지-그림iconclass).

둘 다 없으면 단추 앞의 곁 라벨(`form-label`·`filter-field-label` 등)을 이름으로 잇고 현재 값을 뒤에 붙인다. 곁 라벨도 없으면 고른 값만 읽혀 무엇을 고르는 칸인지 알 수 없으므로, 라벨 없는 자리에서는 `aria-label` 을 준다. 펼친 목록의 검색칸은 「검색」으로 읽힌다.

---

## TabNavigation · TabNavigationScroll

**템플릿**: `sirsoft-admin_basic`

넓은 화면에서는 탭 단추, 좁은 화면(반응형 기준 미만)에서는 선택 상자 하나로 그린다. 좁은 화면 선택 상자는 「{이름} {현재 탭}」으로 읽힌다.

| Prop | 타입 | 기본값 | 설명 |
| ---- | ---- | ------ | ---- |
| `aria-label` | string | 「섹션 이동」 | 좁은 화면 선택 상자의 이름. 없으면 공용 문구 「섹션 이동」(`common.section_navigation`)이 이름이 된다 — 이름이 없으면 현재 탭 글자만 읽혀 무엇을 고르는 칸인지 알 수 없다 |
| `tabs[].href` | string | - | 탭이 가리키는 주소(예: `/admin/settings?tab=mail`). 주면 넓은 화면 탭을 `<a role="tab" href>` 로 그려 가운데 클릭·Ctrl+클릭으로 새 탭에서 열린다. 보통 클릭은 지금처럼 `onTabChange`(저장 안 한 변경 확인 흐름 유지), TabNavigationScroll 은 종전 스크롤 이동. 비활성 탭은 종전 단추 |

사용자 템플릿(`sirsoft-basic`) TabNavigation 도 `tabs[].href` 를 받는다 — 주면 그 탭이 `<a role="tab" aria-selected href>`, 묶음은 `role="tablist"`(화살표 키 이동·좁은 화면 선택 상자는 없다). 사용자 템플릿에만 있는 prop:

| Prop | 타입 | 기본값 | 설명 |
| ---- | ---- | ------ | ---- |
| `tabHrefMergeQuery` | boolean | `false` | 탭 주소(`tabs[].href`)에 현재 주소의 쿼리를 합친다(탭 주소 자신의 키가 이긴다). 같은 화면 안에서 쿼리만 바꾸는 탭(예: 상품 상세 `?tab=`)이 목록 문맥을 이고 갈 때 |

---

## 메뉴 · 카드 · 바로가기 링크

**템플릿**: `sirsoft-admin_basic`, `sirsoft-basic`(표의 「사용자 템플릿」 행)

화면을 옮기는 항목에 주소를 주면 `<a href>` 로 그려 가운데 클릭·Ctrl+클릭·우클릭 「새 탭에서 열기」가 된다. 보통 클릭은 지금처럼 각 컴포넌트의 콜백으로 간다. 보통 클릭 판정은 엔진 `G7Core.navigation.isPlainLeftClick` 한 곳이다([A · Pagination 링크](component-props.md#a--pagination-링크)). 현재 쿼리를 합치는 항목(페이지 번호·행 메뉴·탭 등)은 주소 변경을 구독해(`G7Core.navigation.subscribeLocationSearch`) 쿼리만 바뀌어도 `href` 를 다시 그린다(engine-v1.82.1). 바깥 주소(다른 출처 `http(s)://`)는 `target="_blank" rel="noopener noreferrer"` 로 그리고 SPA 이동을 하지 않는다. 실행 스킴(`javascript:`)·`#`·빈 값은 링크로 그리지 않는다.

| 컴포넌트 | prop / 데이터 | 렌더 · 보통 클릭 |
| -------- | ------------- | ---------------- |
| ActionMenu | `items[].href` · `items[].mergeQuery` · `items[].target` | `<a role="menuitem" href>`. 보통 클릭은 `onItemClick` 그대로. `target: "_blank"` 면 새 창 링크(`rel="noopener noreferrer"`)로 그리고 보통 클릭도 브라우저가 새 창으로 연다 — 항목 동작은 부르지 않으므로 종전 `openWindow` 항목을 이것으로 바꾼다. 메뉴에서 Ctrl·Shift+Enter 도 새 탭. `mergeQuery: true` 면 현재 주소 쿼리를 href 에 합친다 — 보통 클릭이 목록 조건을 넘기는(navigate `:mergeQuery`) 항목은 새 탭도 같은 조건이 가도록 함께 켠다. DataGrid `rowActions` 항목도 같다(`<item href="/admin/users/{{row.uuid}}/edit" :mergeQuery="true"/>`) |
| SortableMenuList | `itemHref` · `:itemHrefMergeQuery` | 항목 편집 주소(행 식, 예: `/admin/menus?id={{row.id}}&mode=edit` — `skipBindingKeys` 에 등록돼 항목마다 평가). 주면 항목 이름이 행 전체를 덮는 링크(보통 클릭은 `onSelect` 그대로, 수정키 클릭은 새 탭에서 그 항목 편집 화면). 끌기 손잡이·펼침 단추·스위치는 링크 밖 위층이고 링크 자체는 끌리지 않는다(끌어 옮기기는 손잡이로만). 여러 개 선택 모드에서는 링크를 그리지 않는다 |
| FileTreePicker · FileTree | `nodes[].href` · `:hrefMergeQuery` | 노드에 그 파일을 여는 주소(예: 레이아웃 편집 화면 `?route=…`)를 주면 이름이 행을 덮는 링크 — 보통 클릭은 `onSelect` 그대로(저장 안 한 편집 흐름 유지), 수정키 클릭은 새 탭에서 그 파일. 트리 방향키·Enter 는 그대로이고 링크는 탭 순서 밖, 이름 바꾸기·삭제는 링크 밖 위층. 주소로 가리킬 수 없는 항목(부분 레이아웃·확장 조각)은 `href` 를 비워 링크가 아니다 |
| DropdownMenuItem | `href` | `<a role="menuitem" href>`. 보통 클릭은 `onClick`(없으면 SPA 이동) |
| CardGrid | `cardHref` · `cardLinkLabel` | 카드는 `div` 그대로이고 카드 전체를 덮는 링크를 내용 아래층에 깐다 — 링크 안에 단추·스위치가 들어가지 않고, 카드 빈 곳·글자를 누르면 링크, 안쪽 단추·스위치·메뉴는 그 요소만 동작한다. 행 식(`/admin/x/{{row.id}}`) — `skipBindingKeys` 에 등록돼 카드마다 평가된다. 링크 이름은 `cardLinkLabel`(행 식, 예: `{{row.name}} 편집`), 없으면 카드 글자 전체. 카드가 쌓임 맥락을 만들므로 카드 안 펼침 요소는 포털로 그린다 |
| CardGrid · ExtensionCardGrid | `pageHref` · `:pageHrefMergeQuery` | 내장 쪽 번호가 `<a href>`(`{page}` 자리에 번호 — 예: `/admin/boards?page={page}`). 보통 클릭은 `onPageChange` 그대로([Pagination](component-props.md#pagination)) |
| ExtensionCardGrid | `items[].href` · `items[].secondaryAction.href` · `items[].actions[].href` | 카드·목록 행은 `div` 그대로이고 확장 이름이 카드 전체를 덮는 링크다(보통 클릭은 `onItemClick`). 제어부(단추·스위치·메뉴)는 링크 위층이라 링크 안에 들어가지 않는다. 보조 단추(레이아웃 편집 등)는 `secondaryAction.href` 로 링크(보통 클릭은 `onSecondaryAction`, 비활성이면 종전 단추), 메뉴 항목은 `actions[].href` 로 `<a role="menuitem">`(보통 클릭은 `onAction`) |
| PageHeader | `actions[].href` | 바로가기 단추가 `<a>`(`disabled` 면 종전 단추). 보통 클릭은 `onClick`(없으면 SPA 이동) |
| Breadcrumb · PageHeader | `items[].href` · `items[].onClick` (PageHeader 는 `breadcrumbItems`) | `href` 가 있는 항목은 `<a href>`(`onClick` 도 있으면 보통 클릭만 `onClick`, 수정키 클릭은 새 탭). `href` 없이 `onClick` 만 있는 항목은 단추 — 주소 없는 `<a href="#">` 는 그리지 않는다 |
| AdminSidebar | 메뉴 데이터 `url` | 레이아웃 변경 없음 — 메뉴를 `<a href>` 로 그리고 현재 메뉴는 `aria-current="page"` |
| UserProfile | `user.uuid` | 레이아웃 변경 없음 — 드롭다운의 이름·이메일 칸이 `/admin/users/{uuid}`, 정보 수정 항목이 `/admin/users/{uuid}/edit` 링크 |
| NotificationCenter | 알림 `url` · `onNotificationRead` | 알림 본문이 링크(삭제 단추는 링크 밖 형제). 보통 클릭은 `onNotificationClick`(이동 + 읽음). Ctrl·Meta·Shift·가운데 클릭이나 바깥 주소처럼 브라우저가 새 탭에서 연 안 읽은 알림은 `onNotificationClick` 대신 `onNotificationRead`(알림 객체)로 읽음 처리만 알리고 목록은 열어 둔다(`canUpdate` 가 false 면 부르지 않음) |
| ProductCard (사용자 템플릿) | 새 prop 없음 · `preserveListQuery` | `onClick` 이 없으면 카드 전체가 상품 상세 주소 링크, `preserveListQuery` 면 현재 목록 쿼리를 href 에도 합친다. `onClick` 을 주면 종전 단추 |
| NotificationCenter (사용자 템플릿) | 알림 `notifications[].url` | 관리자 템플릿과 같은 계약 — `url` 이 있으면 알림 아이콘·본문이 `<a href>`(바깥 주소면 새 창), 보통 클릭은 `onNotificationClick`, 삭제 단추는 링크 밖 형제 |
| Header · MobileNav · Footer · UserInfo (사용자 템플릿) | 새 prop 없음 | 데이터 주소(메뉴 `url` · `linkGroups[].links[].href` · `profilePath` · 메뉴 `path`)를 `<a href>` 로 그린다 |

---

## 관련 문서

- [컴포넌트 Props (Basic/DataGrid/Modal)](component-props.md)
- [컴포넌트 개발 규칙](components.md)
- [컴포넌트 고급 기능](components-advanced.md)
- [sirsoft-admin_basic 컴포넌트](../../templates/_bundled/sirsoft-admin_basic/docs/components.md)
- [액션 핸들러 - 커스텀 콜백](actions.md#커스텀-이벤트-event-필드)
- [보안 가이드 - HTML 렌더링](security.md#htmlcontent--htmleditor-html-렌더링이-필요한-경우)
- [에디터 컴포넌트](editors.md)
