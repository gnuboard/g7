# CKEditor 5 WYSIWYG 에디터 — 프론트엔드

> 레이아웃·액션 핸들러·전역 진입점·에셋 · 진입점: [AGENTS.md](../AGENTS.md)

## 레이아웃

<!-- @generated:layouts START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
레이아웃 2개 (루트: `resources/layouts` — 작성 지점은 `.g7.html`, 짝 `.json` 은 `php artisan layout:decompile <경로> --sync` 굽기 산출).

| 그룹 | 개수 |
|---|---|
| `admin` | 2개 |

| 레이아웃 | 그룹 | 종류 | extends |
|---|---|---|---|
| `ckeditor5_uploads` | `admin` | 화면 | `_admin_base` |
| `plugin_settings` | `admin` | 화면 | `_admin_base` |
<!-- @generated:layouts END -->

### 안내 문구 앞 아이콘

여러 줄이 될 수 있는 안내 줄의 아이콘은 `size` 대신 `ckeditor:text-*` 크기와 첫 줄 가운데 여백을 쓴다(`text-sm` 문구에 `text-xs` 아이콘이면 `mt-1`, `text-base` 아이콘이면 `mt-0.5`). 새 크기를 쓰면 `resources/css/g7-extension.generated.css` 를 변환기로 다시 만든 뒤 빌드한다. 전체 표는 `docs/rules/frontend-actions-binding.md` 「안내 문구 앞 아이콘」 에 있다.

<!-- @intent START -->
관리자 화면 2개뿐입니다 — 업로드 이미지 목록(`ckeditor5_uploads`)과 플러그인 설정
(`plugin_settings`).

**이 플러그인의 실제 UI 는 여기 없습니다.** 편집기는 레이아웃이 아니라 확장점 조각
(`resources/extensions/html-editor.g7.html` · `html-content.g7.html`)으로 다른 화면 안에 들어가므로,
편집기 모양을 바꾸는 작업은 이 두 레이아웃이 아니라 그 조각과 핸들러 쪽입니다.

`plugin_settings.g7.html` 은 **파일 이름이 계약**입니다. 코어가 플러그인 디렉토리의 이 고정
경로를 찾아 설정 화면을 그리므로, 이름을 바꾸면 설정 화면이 사라집니다.

레이아웃 JSON 만 고쳤다면 빌드는 필요 없고 `php artisan plugin:update sirsoft-ckeditor5 --force`
로 반영합니다.

화면 폭에 따라 배치가 바뀌는 곳(설정 화면의 칸 나눔)은 Tailwind 반응형 접두(`ckeditor:md:…` 등) 대신 엔진 `<responsive on="…">` 구간으로 씁니다. 구간 `class` 는 className 을 통째로 바꾸므로, `class` 를 쓰는 구간에는 그 폭에서 살아 있는 클래스를 모두 적습니다. 코어 7.2.1 부터는 `class-merge` 로 바뀐 클래스만 적을 수 있습니다(코어 `docs/frontend/responsive-layout.md` 「바뀐 클래스만 덧붙이기」). 이 플러그인은 코어 7.2.0 부터 지원하므로 지금 레이아웃은 구간 `class` 만 씁니다. `class-merge` 로 옮기려면 `plugin.json` 의 `g7_version` 을 `>=7.2.1` 로 올립니다.

폭 미디어를 품은 의미 클래스 사본(`ckeditor-grid-3col-responsive`·`ckeditor-grid-2col-responsive`·`ckeditor-page-title`·`ckeditor-admin-page-content-responsive` 등)도 쓰지 않습니다. 같은 값을 접두 유틸과 `responsive` 구간으로 적습니다 — 예를 들어 넓은 화면에서 3열이 되는 입력 줄은 `class="ckeditor:grid ckeditor:grid-cols-1 ckeditor:gap-4 ckeditor:items-start"` 에 `<responsive on="1024-" class="ckeditor:grid ckeditor:grid-cols-3 ckeditor:gap-4 ckeditor:items-start"/>` 를 둡니다. 알림 상자 다음 칸 여백처럼 그 클래스에 기대던 형제 규칙은 그 자리에 여백 유틸(`ckeditor:mb-4` 등)을 직접 줍니다.
<!-- @intent END -->

업로드 이미지 목록은 코어 [목록 화면 공통 조작](../../../../docs/frontend/admin-list-filter-convention.md)을 따릅니다. 필터는 `_local` 에 담아 두었다가
[검색]·Enter 에서 한 번에 쿼리로 싣고, [초기화]가 함께 비웁니다. 즉시 바뀌는 것은 정렬·쪽당 개수·쪽 번호뿐입니다. 회원 칸은 표시 이름 한 줄이고
이름을 누르면 회원 메뉴가 열리며, 실명·이메일은 이름의 `title` 과 화면 낭독기용 줄(`sr-only`)에만 둡니다. 올린 회원 조건은 쿼리 `uploader_uuid` 입니다.

## 액션 핸들러

<!-- @generated:handlers START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
핸들러 3개 (정의: `resources/js/index.ts`).

| 핸들러 | 레이아웃에서 부르는 이름 |
|---|---|
| `initEditor` | `sirsoft-ckeditor5.initEditor` |
| `destroyEditor` | `sirsoft-ckeditor5.destroyEditor` |
| `injectContentCss` | `sirsoft-ckeditor5.injectContentCss` |
<!-- @generated:handlers END -->

<!-- @intent START -->
셋뿐이지만 이 플러그인의 동작 대부분이 여기 있습니다.

| 핸들러 | 하는 일 |
|---|---|
| `initEditor` | 컨테이너에 편집기를 붙이고 `form.{name}_mode = 'html'` 설정. **자산 확보 실패 시 평문 입력창 폴백 + 사용자 통지 + 재시도 통로** |
| `destroyEditor` | 화면을 떠날 때 인스턴스 해제 (누수 방지) |
| `injectContentCss` | 읽기 화면에 동봉 본문 CSS(`ckeditor5.css`) 링크 주입 — 보정 규칙은 플러그인 CSS 파일이 맡는다 |

`initEditor` 의 폴백 경로가 이 플러그인에서 가장 조심스러운 코드입니다. 편집기를 못 불러왔을
때 **빈 컨테이너를 남기면 안 되고**(글을 쓸 수 없는데 화면에 설명이 없습니다), 폴백으로 내려간
뒤에도 저장 계약을 지켜야 하며(`{name}_mode = 'text'`), 재시도로 편집기가 뜨면 그때 `_mode` 를
`'html'` 로 되돌리면서 **그 사이에 쓴 내용을 승계**해야 합니다. 이 셋 중 하나라도 빠지면 사용자
입력이 사라집니다.

본체는 두 경로로 실립니다. 조각의 `scripts` 를 코어 레이아웃 스크립트 로더가 먼저 싣고, 그 로드가 끝내
실패하면 `ensureCkeditorGlobal()` 이 한 번 직접 싣습니다. 직접 싣기로 편집기가 서면 코어 로더가 같은 본체에 대해
띄운 실패 안내(`layout-script:ckeditor5_script`)는 사실이 아니므로 걷습니다(회복 직후 늦게 도착한 안내도 몇 초간
살핍니다). 직접 싣기도 실패하면 그 안내는 그대로 두고 플러그인 안내(임시 입력창 전환)가 따로 뜹니다.

`initEditor` 는 이미지 업로드 단추를 **관리자에게만** 붙입니다(1.1.3+). 이 플러그인의 업로드 주소는 관리자 전용
(`auth:sanctum` + `admin`)이라, 사용자 화면에서 비회원·일반 회원에게 단추를 주면 누르는 순간 401·403 으로 실패합니다
(비회원은 종전에 로그인 화면으로 옮겨져 쓰던 글이 사라졌습니다). 판정은 부팅 때 받은 인증 사용자
(`G7Core.AuthManager.getInstance().getUser().is_admin`)를 먼저 보고, 없으면 사용자 템플릿의 `_global.currentUser` 를 봅니다 —
관리자 템플릿은 `_global.currentUser` 를 올리지 않으므로 레이아웃 식으로 가르면 관리자 화면 단추까지 사라집니다.

화면이 확장점 `html_editor` 에 본문 미디어 업로드 계약(`mediaUpload`, 코어 7.1.5 `ContentMediaUploadTarget`)을 넘기면 위 규칙
대신 계약을 따릅니다(1.1.3+). 확장 조각은 `mediaUpload="{{extensionPointProps.mediaUpload ?? null}}"` 를 넘기고, `initEditor`
는 `G7Core.contentMedia.normalizeTarget` 로 정규화한 계약이 있으면 업로드 단추를 계약 정책의 이미지 허용으로, 파일 형식
(`image.upload.types`)을 정책 확장자로 정합니다. 어댑터(`G7UploadAdapter`)는 `validateFile` → `isAtLimit`(문서당 개수) →
`G7Core.contentMedia.upload` 순으로 올립니다 — 업로드 주소·응답 경로는 계약이 정하고 이 플러그인은 읽기만 합니다. 정책이
동영상·오디오를 켜면 `mediaUploadButtons.ts` 가 툴바에 `g7VideoUpload`·`g7AudioUpload` 단추를 더하고, 올린 파일을
`<video controls src>`·`<audio controls src>` 로 넣습니다. 계약이 없거나 형식이 틀리면(복제 템플릿) 종전 규칙입니다.

편집기 경고(업로드 실패 등)는 CKEditor Notification 의 기본 `alert` 대신 `G7Core.toast.error` 로 보냅니다(탭이 멈추지 않습니다).
업로드 어댑터는 토큰 없이 보낸 업로드의 401(`G7Core.api.isAnonymousUnauthorized`)에 서버 문구 대신
`editor.upload_login_required` 안내를 씁니다.

편집기 생성은 비동기라 수 초가 걸릴 수 있습니다. 그 사이 사용자가 다른 화면으로 옮겨 컨테이너가 문서에서 떨어졌으면
`initEditor` 는 만든 편집기를 해제하고 폼에 아무것도 쓰지 않습니다(`_mode`·평문 폴백 모두) — 그때의 `_local` 은 새 화면
것이라, 종전에는 상품 수정 → 목록으로 바로 옮기면 목록 상태에 `form.description_mode` 가 남았습니다.
편집기 등록부 키는 `ckeditor5-{name}` 이라 화면이 달라도 같습니다. 그래서 떠난 화면의 편집기는 등록부가 **자기가 등록한 묶음일 때만** 거둡니다 — 그 사이 같은 이름의 편집기가 있는 화면(상품 수정 → 등록)이 먼저 섰으면 그 등록을 건드리지 않습니다(지우면 그 편집기의 해제·읽기 전용 전환이 닿지 않습니다).

같은 레이아웃 안에서 편집 대상이 바뀌는 이동(글 수정 → 새 글 쓰기, 글 A 수정 → 글 B 수정, 뒤로·앞으로)은
조각을 다시 마운트하지 않으므로 `initEditor` 가 다시 돌지 않습니다. 그래서 편집기와 평문 입력칸은 주소(경로)가
바뀐 것을 보고 폼의 새 값으로 다시 서고(`externalContentSync`), 새 값이 오기 전에는 폼으로 값을 내보내지
않습니다. 「폼이 아직 이전 글 값인가」는 편집기에 보이는 값만으로 판정하지 않습니다 — 편집기는 받은 본문을
다듬어 돌려주므로(평문 → 문단 HTML) 폼에 남은 이전 글 원문과 글자가 다릅니다. 이전 경로에서 마지막으로 본 폼
값과 마지막으로 내보낸 값도 이전 값으로 봅니다. 같은 화면에서 입력하는 동안에는 폼이 디바운스로 뒤처져도
되돌리지 않습니다(글자 손실 금지).

편집기는 마운트 뒤 자산 확보·생성을 기다린 다음에 섭니다(본체를 못 불러와 평문 입력칸으로 내려앉을 때는 몇 초).
그 사이 같은 레이아웃의 다른 경로로 옮기면 마운트 때 받은 본문은 앞 화면 것이므로, `initEditor` 는 주소가 바뀌었으면
지금 폼 값으로 세우고, 그 값이 아직 앞 화면 값과 같으면(새 폼을 받는 중) 재동기화를 앞 화면 경로에 붙여 새 값이
오면 다시 서게 합니다(`seedPath`·`seedValue`).

핸들러 TS 를 고치면 빌드가 필요합니다 — `php artisan plugin:build` 후
`plugin:update --force`. 그리고 프론트엔드 변경은 Playwright 위지윅 spec 을 함께 갱신·실행
합니다. 편집기 장착 회귀는 단위 테스트가 초록인 상태에서도 브라우저에서만 드러납니다.
<!-- @intent END -->

## 전역 진입점

<!-- @generated:frontend-entry START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 항목 | 값 |
|---|---|
| 엔트리 파일 | `resources/js/index.ts` |
| 전역 객체 | `window.__SirsoftCkeditor5` |
| 재등록 진입점 | `initPlugin()` |

로케일 전환 시 코어가 이 진입점을 호출해 핸들러를 다시 등록합니다. 진입점은 핸들러 재등록만 수행하고 1회성 부팅 작업을 포함하지 않습니다.
<!-- @generated:frontend-entry END -->

<!-- @intent START -->
`window.__SirsoftCkeditor5.initPlugin()` 이 재등록 진입점입니다. 로케일을 전환하면 코어가 이
함수를 다시 불러 핸들러를 재등록하는데, 없거나 이름이 다르면 **로케일 전환 직후 편집기가
장착되지 않습니다** — 오류도 토스트도 없이 본문 자리만 비게 됩니다.

진입점은 핸들러 재등록만 수행합니다. 편집기 인스턴스 생성·자산 로드 같은 1회성 작업을 여기
넣으면 로케일을 바꿀 때마다 다시 실행되어 인스턴스가 중복되거나 작성 중인 내용이 날아갑니다.
<!-- @intent END -->

## 에셋

<!-- @generated:assets START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 경로 | 구분 |
|---|---|
| `dist/css/plugin.css` | 빌드 산출물 (커밋 대상) |
| `dist/js/plugin.iife.js` | 빌드 산출물 (커밋 대상) |
| `dist/vendor/ckeditor5/43.3.1` | 동봉 제3자 자산 (자체 제공) |
| `editor-spec.json` | 레이아웃 편집기 스펙 (manifest) |

로딩 설정: `{"strategy":"global","priority":100,"dependencies":[]}`
<!-- @generated:assets END -->

<!-- @intent START -->
화면 스타일 `dist/css/plugin.css`(앞글자 `ckeditor`)는 설정·업로드 관리 화면의 클래스(`ckeditor:` 접두 유틸리티,
`ckeditor-*` 의미 클래스)와 다국어 편집기 탭(`ckeditor-locale-tab*`)·아이콘(`ckeditor-icon--globe`·`--check`, CSS 마스크)·
미디어 미리보기(`ckeditor-embed-preview*`)를 싣습니다. CKEditor 라이브러리 DOM(`.ck-*`·`.ck-content`)을 보정하는 규칙은
라이브러리가 정한 이름이라 앞글자를 붙일 수 없으므로 이 파일에 두지 않고 핸들러가 싣습니다 — `<style>` 요소가 아니라 코어
`G7Core.style.setRules`(생성형 스타일시트)로 싣습니다(아래 「인라인 스타일」). 다크 모드는 템플릿의 `.dark` 가 아니라 코어가 다는
`<html data-g7-color-scheme="dark">` 표식을 봅니다.

항목마다 성격이 다릅니다.

| 경로 | 성격 |
|---|---|
| `dist/js/plugin.iife.js` | 이 플러그인의 빌드 산출물 — 소스(`resources/js/**`)를 고치면 `--production` 으로 다시 굽고 커밋 |
| `dist/css/plugin.css` | 엔트리가 import 하는 `resources/css/main.css` 를 빌드가 뽑아낸 것 — `plugin.json` 의 `assets.css` 가 선언(1.1.4) |
| `dist/vendor/ckeditor5/43.3.1/` | **동봉한 제3자 자산** — CKEditor 5 본체. CDN 이 아니라 여기서 same-origin 으로 서빙 |

동봉 자산이 이 플러그인 설계의 핵심입니다. CDN 도달 실패는 예외도 서버 로그도 남기지 않고
편집기만 사라지므로(폐쇄망·방화벽·광고차단기), 운영자가 원인을 특정할 수 없습니다. 동봉본은
어떤 잠금파일에도 없어 의존성 감사 도구가 원리상 볼 수 없으므로, **버전 상향은 사람이
확인**합니다.

버전을 올릴 때 기재가 여러 곳에 흩어져 있습니다 — 디렉토리명 · `resources/extensions/
html-editor.g7.html` 의 `scripts.src` · 소스 상수 · 테스트 단언. 하나만 어긋나도 그 자산이
404 가 되는데 빌드와 테스트는 통과하므로, 한 벌로 함께 고칩니다.

배포 산출물이므로 `sourceMappingURL` 참조를 남기지 않습니다(`.map` 은 커밋 대상이 아니라
404 가 됩니다). 자산 URL 은 문자열로 조립하지 않고 `G7Core.asset.plugin` 을 씁니다.

**이 플러그인의 코드는 인라인 스타일을 만들지 않습니다(1.1.4).** 엄격한 스타일 정책
(`style-src 'self'; style-src-attr 'none'`)에서 `<style>` 요소, HTML 문자열의 `style="…"`, `setAttribute('style', …)`
가 막히기 때문입니다. 종전에 핸들러가 `<style>` 로 싣던 규칙은 두 곳으로 갈렸습니다 — 이 플러그인이 이름을 정하는
클래스(`ckeditor-*`)는 `resources/css/main.css` 에, 라이브러리 DOM(`.ck-*`)을 꾸미는 규칙은 `resources/js/handlers/initEditor.ts`
의 `LIBRARY_CSS` 에 있고 `applyLibraryStyles()` 가 코어 `G7Core.style.setRules('sirsoft-ckeditor5-library', …)` 로 싣습니다
(확장 CSS 파일은 자기 이름공간 선택자만 싣는다 — 감사 룰 `extension-css-namespace`).

| 종전 | 지금 |
|---|---|
| 읽기 화면 본문 보정 `<style>`(다크·표 너비·목록) | `LIBRARY_CSS` 1·2절(`injectContentCss` 가 싣는다). 읽기 화면 전용 규칙은 `:where(:not(.ck-editor__editable))` 로 편집 영역을 뺀다 |
| 다국어 탭 `<style>` | `main.css` 다국어 탭 절(`ckeditor-locale-tab*`) |
| 편집기 다크 변수 `<style>` + `<html>` 관측자 | `LIBRARY_CSS` 3절 `html[data-g7-color-scheme="dark"]` 스코프 — 관측자 없음 |
| 편집기 높이 `<style id="ckeditor5-height-style-…">` | 컨테이너의 `data-ckeditor5-min-height` 속성 + `--ckeditor5-min-height` 변수(해제 때 걷는다), 규칙은 `LIBRARY_CSS` 4절 |
| 미디어 미리보기 `style="…"` 문자열 | 클래스 `ckeditor-embed-preview`·`ckeditor-embed-preview__frame`, 규칙은 `main.css` |

우선순위: 생성형 스타일시트는 문서의 스타일시트들 뒤에 적용되므로, 편집기·본문이 뜰 때 뒤늦게 실리는 동봉 `ckeditor5.css` 와
같은 우선순위여도 `LIBRARY_CSS` 가 이깁니다. 다크가 아닌 보정 규칙의 `:root ` 접두는 그 위에 한 단계를 더 얹고, CKEditor 변수
덮어쓰기는 동봉 CSS 의 `:root` 선언을 이기도록 `html[data-g7-color-scheme="dark"]`(요소 + 속성)에 둡니다. `main.css` 는 부팅 때
실리므로 동봉 CSS 와 겹치는 미리보기 규칙에는 `:root ` 접두를 붙입니다. 실행 중에 정해지는 값은 `el.style.x = …`·
`el.style.setProperty()` 로 싣습니다(정책이 막지 않습니다).

편집 화면의 서식(정렬·들여쓰기·글자색·배경색·표 테두리·이미지 크기)은 CKEditor 가 요소의 `style` 속성으로 씁니다.
엄격한 정책은 그 속성 쓰기를 막으므로, `resources/js/handlers/editingViewStyle.ts` 의 함수 플러그인이 편집 화면 변환기
(`editor.editing.view.domConverter`)의 `setDomElementAttribute` 를 인스턴스 단위로 덮어써 `style` 만
`el.style.cssText` 로 입힙니다. `initEditor.ts` 가 편집기를 만들 때마다 `extraPlugins` 로 항상 싣습니다. 안전 판정은
CKEditor 원본과 같게 하고 거짓이면 원본으로 넘깁니다. 저장용 변환기와 프로토타입은 건드리지 않아 저장되는 HTML 은
그대로입니다. 동봉 판을 올릴 때는 그 메서드의 이름·인자·안전 판정이 그대로인지 확인합니다.

CKEditor 가 스스로 넣는 스타일 가운데 이 플러그인이 바꾸지 않는 것은 색상 선택기(자기 안에 넣는 `<style>` 요소 —
정책을 강제하면 판이 접힙니다), 끌어 놓기 미리보기 그릇의 `style` 문자열, 저장용 HTML 을 만들 때 보고되는 위반입니다.
<!-- @intent END -->
