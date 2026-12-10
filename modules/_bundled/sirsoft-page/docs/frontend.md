# 페이지 — 프론트엔드

> 레이아웃·액션 핸들러·전역 진입점·에셋 · 진입점: [AGENTS.md](../AGENTS.md)

## 레이아웃

<!-- @generated:layouts START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
레이아웃 4개 (루트: `resources/layouts` — 작성 지점은 `.g7.html`, 짝 `.json` 은 `php artisan layout:decompile <경로> --sync` 굽기 산출).

| 그룹 | 개수 |
|---|---|
| `admin` | 4개 |

| 레이아웃 | 그룹 | 종류 | extends |
|---|---|---|---|
| `admin_page_detail` | `admin` | 화면 | `_admin_base` |
| `admin_page_form` | `admin` | 화면 | `_admin_base` |
| `admin_page_list` | `admin` | 화면 | `_admin_base` |
| `admin_page_placements` | `admin` | 화면 | `_admin_base` |
<!-- @generated:layouts END -->

<!-- @intent START -->
레이아웃은 전부 관리자 화면입니다 — 목록(`admin_page_list`), 작성/수정(`admin_page_form`),
상세(`admin_page_detail`), 화면 노출(`admin_page_placements`, 1.4.0). 부분 레이아웃이 없을 만큼 화면이 단순합니다.

방문자가 보는 페이지 상세 화면은 여기에 없습니다. 템플릿(`sirsoft-basic`)이 `GET /pages/{slug}` 를
호출해 그리므로, 페이지 상세의 **보이는 모습**을 바꾸는 작업은 이 모듈이 아니라 그 템플릿 쪽입니다.
다만 1.4.0 부터 이 모듈은 운영자가 고른 페이지 본문을 **다른 화면의 자리**에 내보냅니다(아래 「화면 노출」).

### 화면 노출 (1.4.0)

운영자가 페이지를 사이트 화면의 자리에 올리는 기능의 프런트 몫은 넷입니다.

| 무엇 | 어디 | 하는 일 |
|---|---|---|
| 자리 조각 | `resources/extensions/home_content_top.g7.html`, `home_content_bottom.g7.html` | 사용자 템플릿의 같은 이름 확장점에 덧붙어, 그 자리에 올린 항목을 공개 API(`GET placements?position=`)로 받아 순서대로 그립니다 |
| 틀 컴포넌트 | `resources/js/components/composite/PageSection.tsx` (`sirsoft-page.PageSection`) | 항목 하나의 틀 — 제목, 접는 높이와 펼쳐 보기, 더 보기 링크. 편집기 팔레트로 놓았을 때는 슬러그만 받아 스스로 조회합니다 |
| 관리 화면 | `admin_page_placements` (`/admin/pages/placements`) | 자리 탭, 항목 목록(끌거나 화살표로 순서 변경), 일괄 변경, 페이지 올리기 창, 항목 설정 창 |
| 수정 화면 카드 | `admin_page_form` 의 `section_placements` | 그 페이지를 어느 자리에 내보낼지와 표시 설정. 바꾸는 즉시 저장합니다 |

**조각은 다른 자리의 원본입니다.** 다른 확장이 자리를 더하면 서버가 `home_content_top` 조각을 읽어 데이터 소스 id
(`pagePlacementsTop` → `pagePlacements_{자리 키}`)와 자리 키만 글자 그대로 바꿔 그 자리의 조각을 만듭니다. 그래서 조각을
고칠 때 지킬 것이 셋입니다.

- 조각 안의 모든 노드 id(`data-ref`)는 데이터 소스 id 로 시작합니다(`pagePlacementsTop_list`, `pagePlacementsTop_item_{{item.id}}`).
- `home_content_top` 과 `pagePlacementsTop` 두 글자는 자리 키와 데이터 소스 id 를 뜻하는 곳에만 씁니다(주석 제외).
- 두 파일은 그 두 글자와 주석 말고는 같아야 합니다. 한쪽만 고치면 `placement_extensions.test.tsx` 가 잡습니다.

본문 틀 노드의 이름은 `sirsoft-page.PageSection` 이어야 합니다 — 서버가 「이 자리에 이미 조각이 있다」를 그 이름으로 판정합니다.

조각은 올린 항목이 0건이거나 받기에 실패하면 **아무 노드도 그리지 않습니다**(빈 상자와 여백 없음). 목록 래퍼가 1건 이상일 때만
그려지고, 본문이 빈 항목은 틀이 스스로 그리지 않습니다. 받는 동안 자리 높이를 미리 잡지 않습니다 — 0건일 수 있기 때문입니다.

**본문이 그려지는 길은 둘이고 서식이 다를 수 있습니다.** 자리 조각은 본문을 본문 표시 확장점(`html_content`)으로 넘기므로
편집기 플러그인(CKEditor5)이 켜져 있으면 그 본문 서식으로 그려집니다. 플러그인이 없을 때의 기본값과, 레이아웃 편집기 팔레트로
놓은 블록은 틀이 스스로 걸러(`G7Core.contentPolicy` + DOMPurify) 이 모듈의 기본 서식(`page-section__content`)으로 그립니다.
기본값을 템플릿의 본문 컴포넌트가 아니라 이 틀(`bodyOnly`)로 둔 것은 어느 사용자 템플릿에서든 같은 결과를 내기 위해서입니다.

**관리 화면의 자리 전환은 탭입니다.** 목록 위 선택 상자는 이 제품에서 일괄 변경이나 필터 자리라, 거기에 자리 전환을 두면
운영자가 일괄 변경으로 읽습니다. 탭은 레이아웃에 박지 않고 `GET admin/placements/positions` 응답으로 그립니다 — 확장이 자리를
더하면 같은 줄에 늘고, 자리를 더한 확장이 꺼지면 올린 항목이 남은 자리가 「등록되지 않은 위치」 탭으로 줄 끝에 붙습니다. 보는
자리는 주소(`?position=`)가 정본이라 새로고침해도 같은 자리가 열립니다. 페이지 목록 화면과 이 화면 위에는 [목록][화면 노출]
탭 줄(`page_section_tabs`)이 있고, 관리자 메뉴는 늘리지 않았습니다.

저장 가능 여부는 서버가 준 값으로만 정합니다 — 화면 전체는 자리 목록 응답의 `abilities.can_update`, 행의 스위치와 설정과
빼기는 항목마다의 `abilities.can_update`(그 페이지를 고칠 수 있는지까지 본 값)입니다. 상한에 닿았거나 등록되지 않은 자리의
올리기 단추는 `disabled` 속성과 함께 흐림 클래스(`page-placement-disabled`)를 달고 사유를 글로 보입니다.

수정 화면 카드는 본문 폼과 **따로 저장합니다**. 스위치나 설정을 바꿀 때마다 `PUT admin/pages/{page}/placements` 로 그 페이지의
자리 지정 전체를 보내며(보내지 않은 등록된 자리에서는 빠지므로 올라가 있는 자리는 늘 함께 싣습니다), 폼 상태(`_local.form`)와
「고친 것 있음」 표시는 건드리지 않습니다. 카드의 자리 스위치는 「올라가 있고 켜짐」을 뜻합니다 — 끄면 사이트에서 내려가고 순서와
설정은 남으며, 자리에서 아예 빼는 것과 순서 변경은 관리 화면에서 합니다. 새 페이지 작성 화면에서는 안내 문구만 보입니다.

레이아웃 JSON 만 고쳤다면 빌드는 필요 없고 `php artisan module:update sirsoft-page --force`
로 반영합니다. 기존 레이아웃에 없던 클래스(`page:` 유틸리티·`page-*`)를 새로 쓰면 이 모듈 CSS 에 아직 없으므로
`module:build` 로 다시 만듭니다(아래 「에셋」).

작성 화면의 첨부 업로더는 한도를 서버 공개 설정(`attachmentSettings` = `publicLimits()`)에서 그대로 받습니다.
개수 상한이 없으면 서버가 `max_count: null` 을 내므로 `maxFiles` 를 비워(`?? undefined`) 컴포넌트 기본값을 쓰고,
허용 형식이 비면 빈 `accept` 가 모든 형식을 열므로 `||` 로 기본 목록에 떨어뜨립니다. `??` 로 숫자 기본값을 주면
"제한 없음" 이 그 숫자 상한으로 바뀝니다.

본문 편집기(`html_editor` 확장점)의 업로드 계약 `mediaUpload` 는 데이터 소스 `contentMediaTarget`
(`GET admin/content-media/target`, 표준 계약 엔드포인트)에서 받아 폼 임시 키를 `fields.temp_key` 에
더합니다. 편집기는 처음 세워질 때의 계약만 쓰므로 이 소스를 받기(실패 포함 — 실패하면 `null`) 전에는 세우지
않습니다. 받는 종류가 없거나 등록·수정 권한이 없으면 `null` 이라 편집기는 업로드 단추 없이 종전대로 동작합니다.
첨부 설정 응답의 `content_media` 는 서버가 호환으로 계속 싣지만 화면은 더 읽지 않습니다.

### 운영자가 쓴 글자의 바인딩

페이지 제목과 본문은 운영자가 쓴 글자입니다. 렌더러는 바인딩을 값으로 바꾼 뒤 그 문자열의 `$t:키` 를 번역하므로
(글자 노드와 컴포넌트 props 모두), 이 값을 묶는 자리에는 `raw:` 접두사를 붙입니다 — 붙이지 않으면 제목에
`$t:common.save` 라고 적은 페이지가 「저장」 으로 보이고, 보는 사람 언어마다 다른 글자가 됩니다.

| 자리 | 묶는 방법 |
|---|---|
| 글자 노드, 컴포넌트 prop (홈 조각의 `title`·`content`, 폼의 제목·SEO 입력과 기본 본문 편집기의 `value`) | `{{raw:item.title ?? ''}}` |
| 표가 받는 줄 데이터 (페이지 목록 `DataGrid` 의 `data`) | `{{raw:pages?.data?.data}}` — 칸의 `raw:` 보다 앞에서 prop 단계가 먼저 번역한다 |
| 제목을 문구 인자로 넣는 이름표 (행 단추의 `aria-label`, 빼기 확인 문구) | `{{raw:$t('…', {name: row.page?.title})}}` — `$t()` 호출은 그대로 번역되고 결과 안의 제목만 보호된다 |

레이아웃이 적은 `$t:` 문구와 운영자 값이 한 배열에 섞인 식에는 `raw:` 를 걸지 않습니다(문구 번역까지 멈춘다). 그런 식은
문구를 `$t()` 호출로 바꾼 뒤 겁니다. 폼 입력의 `value` 도 같은 단계를 거칩니다 — 묶지 않으면 입력 칸에 번역된 글자가 보이고,
운영자가 그 위에 고쳐 쓴 값이 그대로 저장됩니다. 다만 편집기 플러그인에 넘기는 확장점(`html_editor`)의 `value` 는 묶지
않습니다 — 그 길은 번역 단계가 없고, 묶으면 번역 면제 표식이 붙은 채 플러그인에 넘어갑니다. 회귀 시험: `resources/js/__tests__/layouts/page-user-text-raw.test.tsx`.
<!-- @intent END -->

## 액션 핸들러

<!-- @generated:handlers START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
핸들러 1개 (정의: `resources/js/handlers/index.ts`).

| 핸들러 | 레이아웃에서 부르는 이름 |
|---|---|
| `downloadAttachment` | `sirsoft-page.downloadAttachment` |
<!-- @generated:handlers END -->

<!-- @intent START -->
하나뿐입니다 — 관리자 페이지 상세의 첨부 카드가 부르는 `sirsoft-page.downloadAttachment`.
나머지 화면 동작은 코어 엔진의 기본 핸들러(`apiCall` · `navigate` · `setState` 등)로 충분합니다.

이 핸들러를 모듈이 직접 두는 이유는 둘입니다. 첨부 내려받기 주소는 미발행 페이지의 첨부를 읽기
권한이 있는 운영자에게만 내주므로 `<a href>` 로는 받을 수 없고(로그인 토큰이 실리지 않음) 코어
ApiClient 로 blob 을 받아야 합니다. 그런데 코어에는 내려받기 핸들러가 없고, 같은 이름의 핸들러를
관리자 템플릿(`sirsoft-admin_basic`)이 등록해 두었지만 이 화면은 **어느 관리자 템플릿으로
그려지든** 같게 동작해야 하므로 특정 템플릿의 핸들러에 기대지 않습니다. 핸들러는 실패하면 예외를
던지고, 안내 문구는 레이아웃의 `onError` 가 띄웁니다.

핸들러를 더하거나 고치면 셋이 함께 움직입니다 — `resources/js/handlers/index.ts` 등록,
`window.__SirsoftPage.initModule()` 재등록 진입점, `--production` 으로 구운 `dist/` 커밋.
진입점을 빠뜨리면 로케일 전환 직후 그 핸들러들이 오류 없이 무반응이 됩니다.
<!-- @intent END -->

## 전역 진입점

<!-- @generated:frontend-entry START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 항목 | 값 |
|---|---|
| 엔트리 파일 | `resources/js/index.ts` |
| 전역 객체 | `window.__SirsoftPage` |
| 재등록 진입점 | `initModule()` |

로케일 전환 시 코어가 이 진입점을 호출해 핸들러를 다시 등록합니다. 진입점은 핸들러 재등록만 수행하고 1회성 부팅 작업을 포함하지 않습니다.
<!-- @generated:frontend-entry END -->

<!-- @intent START -->
`resources/js/index.ts` 가 핸들러를 `sirsoft-page.{이름}` 으로 등록하고 `window.__SirsoftPage` 에
`initModule()` 을 노출합니다. 컴포넌트 `sirsoft-page.PageSection` 은 번들이 실릴 때 코어 컴포넌트 레지스트리에 한 번
등록합니다(`registerExtensionComponent`) — 레지스트리는 로케일 전환에도 그대로라 재등록 대상이 아닙니다.

이 진입점은 **필수**입니다. 코어는 로케일 전환 시 확장의 재등록
진입점을 다시 부르는데, 그 함수가 없거나 이름이 다르면 전환 직후 그 확장의 액션이 전부
무반응이 되고 오류도 토스트도 남지 않습니다. 진입점은 핸들러 재등록만 수행하고 1회성 부팅
작업을 포함하지 않습니다.
<!-- @intent END -->

## 에셋

<!-- @generated:assets START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 경로 | 구분 |
|---|---|
| `dist/css/module.css` | 빌드 산출물 (커밋 대상) |
| `dist/js/module.iife.js` | 빌드 산출물 (커밋 대상) |
| `editor-spec.json` | 레이아웃 편집기 스펙 (manifest) |

로딩 설정: `{"strategy":"global","priority":100,"dependencies":[]}`
<!-- @generated:assets END -->

<!-- @intent START -->
JS 번들 `dist/js/module.iife.js` 는 액션 핸들러와 컴포넌트 `sirsoft-page.PageSection` 을 담은 IIFE 입니다.
React 는 번들에 넣지 않고 코어가 페이지에 실어 둔 것을 씁니다(`vite.config.ts` 의 external — 번들이 자기 사본을 품으면
훅 호출이 다른 인스턴스에 걸립니다). 본문 정화에 쓰는 DOMPurify 는 번들에 함께 담습니다.
화면 스타일은 이 모듈 자기 CSS 입니다 — `resources/css/main.css` 를 JS 엔트리가 불러와 빌드가 `dist/css/module.css` 로
냅니다(module.json `assets.css`, 앞글자 `namespace: page`). 템플릿 CSS 라이브러리에 기대지 않습니다.
배치·색 유틸리티는 `page:` 접두 Tailwind(이 모듈의 작성 도구, preflight 없음)가 레이아웃에 쓰인 것만 만들고,
템플릿 의미 클래스는 `page-*` 사본(`resources/css/g7-extension.generated.css`, 가장 낮은 칸 `@layer g7-extension`)을
씁니다. 이 모듈 고유의 호버·다크 짝과 의미 색(`page-tone-*`)은 생성 블록 아래 손 CSS 이고, 다크 모드는 템플릿의
`.dark` 가 아니라 코어 중립 표식(`data-g7-color-scheme`)을 봅니다. 레이아웃에 새 클래스를 쓰면
`php artisan module:build sirsoft-page --production` 으로 CSS 를 다시 만듭니다(규약: 코어 문서
`docs/extension/module-assets.md` 「확장 CSS 자기 공급 규약」).

폭 미디어를 품은 의미 클래스 사본(`page-grid-3col-responsive`·`page-grid-2col-responsive`·`page-page-title`·`page-admin-page-content-responsive` 등)도 쓰지 않습니다. 같은 값을 접두 유틸과 `responsive` 구간으로 적습니다 — 예를 들어 넓은 화면에서 3열이 되는 입력 줄은 `class="page:grid page:grid-cols-1 page:gap-4 page:items-start"` 에 `<responsive on="1024-" class="page:grid page:grid-cols-3 page:gap-4 page:items-start"/>` 를 둡니다. 알림 상자 다음 칸 여백처럼 그 클래스에 기대던 형제 규칙은 그 자리에 여백 유틸(`page:mb-4` 등)을 직접 줍니다.

소스는 `resources/js/` 이고 `php artisan module:build sirsoft-page --production` 으로 굽습니다
(소스맵을 남기지 않는 배포용 빌드). 굽고 나면 `dist/`(`dist/css/` 포함)를 함께 커밋합니다.

사용자 화면에 나가는 페이지 섹션의 클래스(`page-section*`)는 손 CSS 입니다. 색과 테두리는 의미 칸(`@layer g7-extension`)에
`--page-section-*` 변수로 두어 템플릿이 덮기 파일에서 바꿀 수 있고, 접기와 흐림, 44px 누름 영역 같은 배치는 층 밖에 둡니다.
좁은 화면(768px 미만) 모양은 CSS 폭 미디어가 아니라 컴포넌트가 엔진 반응형 폭으로 붙이는 `page-section--compact` 로 가릅니다 —
레이아웃 편집기의 기기 미리보기 폭을 그대로 따르고, 폭 미디어를 품은 의미 클래스를 막는 정적 검사와도 맞습니다.

`editor-spec.json` 은 레이아웃 편집기가 이 모듈의 화면을 편집할 때 쓰는 팔레트와 표본 데이터
선언이며, 실행 코드가 아니라 manifest 입니다. `components.json` 은 빌드가 컴포넌트의 `PageSectionProps` 선언에서 뽑아
만듭니다(손으로 고치지 않습니다).

로딩 설정(`strategy: global`, `priority: 100`)은 이 번들을 모든 화면에서 앱 초기화 때 싣습니다.
다른 확장의 전역·핸들러에 기대지 않으므로 순서에 민감하지 않습니다.

`editor-spec.json` 을 고친 뒤에는 빌드 없이 `php artisan module:update sirsoft-page --force`
만 실행합니다. 편집기는 활성 디렉토리 기준으로 서빙하므로 `_bundled` 만 고치면 반영되지
않습니다.
<!-- @intent END -->
