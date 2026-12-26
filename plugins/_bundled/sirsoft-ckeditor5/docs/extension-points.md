# CKEditor 5 WYSIWYG 에디터 — 확장점

> 발행/구독 훅·미들웨어·채널·스케줄 · 진입점: [AGENTS.md](../AGENTS.md)

## 발행 훅

<!-- @generated:hooks-published START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
발행 훅 4종 / 호출 지점 4곳.

| 훅 이름 | 유형 | 설명 | 발행 위치 |
|---|---|---|---|
| `sirsoft-ckeditor5.image.after_upload` | action | 에디터 이미지 업로드 기록 생성 후 발화 | `src/Services/ImageUploadService.php:92` |
| `sirsoft-ckeditor5.image.before_upload` | action | 에디터 이미지 업로드 직전 발화 (본인인증·쿼터 등 확장 지점) | `src/Services/ImageUploadService.php:47` |
| `sirsoft-ckeditor5.image.filter_reference_sources` | filter | 에디터 이미지 참조 스캔 대상 테이블/컬럼 목록에 확장 콘텐츠를 추가 | `src/Services/ImageReferenceScanService.php:133` |
| `sirsoft-ckeditor5.image.filter_upload_file` | filter | 업로드 파일 변형 지점 (압축·리사이즈 등) | `src/Services/ImageUploadService.php:52` |
<!-- @generated:hooks-published END -->

<!-- @intent START -->
4종 중 셋은 업로드 파이프라인(`before_upload` → `filter_upload_file` → `after_upload`)이고,
나머지 하나가 이 플러그인에서 가장 중요한 훅입니다.

**`image.filter_reference_sources`** — 업로드 이미지가 어느 콘텐츠에서 쓰이는지 판정할 때
훑을 테이블·컬럼 목록을 만드는 자리입니다. 본문에 이미지를 담는 확장(게시판 글·상품 설명·
페이지 내용)은 **반드시 자기 테이블·컬럼을 여기에 등록**합니다. 등록하지 않으면 그 확장의
콘텐츠가 판정에서 통째로 빠지고, 화면에 멀쩡히 보이는 이미지가 "미참조" 로 분류되어 정리
대상이 됩니다 — 오류 없이 이미지가 깨지는 형태로만 드러납니다.

등록 시 **로그 사본 테이블을 소스로 삼지 않습니다.** 알림 발송 로그·메일 로그·신고 스냅샷·
레이아웃 미리보기는 자체 보존기간으로 지워지는 사본이라, 소스로 넣으면 "로그가 지워지는 순간
이미지가 고아가 되는" 역전이 생깁니다. 코어가 그 넷을 명시적으로 제외한 이유입니다.

`before_upload` 는 본인인증 강제·업로드 쿼터 같은 게이트를 붙이는 자리이고,
`filter_upload_file` 은 저장 직전 압축·리사이즈·형식 변환 자리입니다. `after_upload` 는 기록
생성 후이므로 외부 저장소 미러링처럼 사후 처리에 씁니다.
<!-- @intent END -->

## 구독 훅

<!-- @generated:hooks-subscribed START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 훅 이름 | 유형 | 리스너 | 메서드 | 우선순위 |
|---|---|---|---|---|
| `core.thumbnail.filter_source_providers` | filter | `ThumbnailRegistrationListener` | `addSourceProvider` | 10 |
| `core.thumbnail.filter_url_patterns` | filter | `ThumbnailRegistrationListener` | `addUrlPattern` | 10 |
<!-- @generated:hooks-subscribed END -->

<!-- @intent START -->
코어 이미지 썸네일 필터 2개만 구독합니다. 그 밖에는 다른 확장의 흐름에 개입하지 않고, 자기
확장점 안에서만 동작합니다.

| 훅 | 더하는 것 | 빠지면 |
|---|---|---|
| `core.thumbnail.filter_url_patterns` | 본문 이미지 서빙 경로 `/api/plugins/sirsoft-ckeditor5/images/*` | 화면·SEO 가 본문 이미지 주소에 `?size=` 를 붙이지 않아, 본문 이미지 규격과 srcset 이 이 주소를 건너뛰고 원본이 나간다 |
| `core.thumbnail.filter_source_providers` | 본문 이미지 원본 제공자(`ImageThumbnailSourceProvider`, 공개) | 환경설정 > 업로드 탭의 썸네일 캐시 집계·비우기와 「기존 이미지 썸네일 만들기」가 본문 이미지를 모른다 |

서빙 라우트(`images/{hash}`)를 바꾸면 경로 패턴도 같이 바꿉니다. 어긋나도 오류는 나지 않고 원본만
나갑니다.

공개 자산 디스크(CDN)에 저장되는 본문 이미지는 `<img src>` 에 직접 주소가 박혀 이 패턴을 지나지 않습니다.
그 이미지는 업로드 응답의 반응형 후보 `urls`(`default`·원본 가로 후보 = 직접 주소, 원본 가로 이하 숫자 규격 = 사이트 절대 API 서빙 주소
+ `?size=`)를 편집기가 본문 `<img srcset sizes width>` 로 저장해 썸네일을 받습니다(`ImageUploadService::responsiveUrls()`).
직접 주소가 없는 이미지는 본문 렌더가 API 주소에 srcset 을 붙이므로 `urls` 를 싣지 않습니다. 이 동작 전에 저장된
본문의 직접 주소 이미지는 원본 그대로입니다. 관리 목록 응답도 `download_url`(원본)과 `preview_url`(항상 API
서빙 주소)을 함께 내고, 목록 그림 칸은 `preview_url` 에 규격을 겁니다.

관계는 반대 방향으로 흐릅니다 — 다른 확장이 **이 플러그인의 훅을 구독**합니다. 게시판·페이지·
이커머스가 `image.filter_reference_sources` 에 자기 콘텐츠 테이블을 등록하는 것이 그
예입니다. 그래서 이 플러그인의 훅 이름을 바꾸면 그 확장들의 등록이 예외 없이 조용히 끊기고,
결과는 "쓰이는 이미지가 정리 대상이 되는" 형태로 나타납니다.
<!-- @intent END -->

## 훅 리스너

<!-- @generated:listeners START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 리스너 | 구독 훅 | 등록 방식 | HookListenerInterface | 파일 |
|---|---|---|---|---|
| `ThumbnailRegistrationListener` | 2개 | 명시 등록 | ✅ | `src/Listeners/ThumbnailRegistrationListener.php` |
<!-- @generated:listeners END -->

<!-- @intent START -->
`ThumbnailRegistrationListener` 하나입니다. 위의 썸네일 필터 2개를 등록하며, 플러그인이 꺼지면
리스너도 등록되지 않아 두 목록에서 함께 빠집니다. 제공자(`ImageThumbnailSourceProvider`)는 필터를 부를
때마다 새로 만들지 않고 컨테이너에 공유 바인딩으로 묶어 다시 씁니다.

제공자는 `sirsoft-ckeditor5/images/…` 경로(업로드 서비스가 쓰는 `images` 카테고리)만 본문 이미지 원본으로
분류합니다. 다른 카테고리를 더하면 공개 원본으로 저절로 분류되지 않으므로, 공개로 낼 카테고리면 제공자의
`matches()` 도 함께 고칩니다. 서빙 컨트롤러는 `?size=`·`?w=` 요청에서 원본 파일이 저장소에 있는지를 썸네일
판정보다 먼저 확인합니다 — 원본만 지워진 행은 남은 파생본이 있어도 무파라미터 요청과 같은 404 입니다.

이미지 정리는 훅이 아니라 **스케줄 커맨드**가 수행합니다. 콘텐츠 변경마다 반응하는 것이 아니라
주기적으로 전체를 훑는 방식인데, 본문에서 이미지 주소가 빠지는 사건을 훅으로 잡으려면 본문을
가진 모든 확장이 그 사실을 발행해야 하기 때문입니다. 주기 검사는 그 협조 없이도 성립합니다.
<!-- @intent END -->

## 레이아웃 확장

<!-- @generated:layout-extensions START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 대상 | 설명 |
|---|---|
| `resources/extensions/html-content.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 확장점 `html_content` |
| `resources/extensions/html-editor.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 확장점 `html_editor` |
<!-- @generated:layout-extensions END -->

<!-- @intent START -->
두 조각이 이 플러그인의 **본체**입니다. 백엔드가 아니라 이 조각들이 편집기를 화면에 올립니다.

| 조각 | 확장점 | 하는 일 |
|---|---|---|
| `html-editor.g7.html` | `html_editor` | 동봉 CKEditor 5 UMD 를 로드하고 컨테이너 `onMount` 에서 `initEditor` 실행 |
| `html-content.g7.html` | `html_content` | 저장된 본문을 읽기 화면에 렌더 |

`html_editor` 를 쓰는 쪽은 `props` 로 `name` · `content` · `multilingual` · `placeholder` ·
`readOnly` 를 선언합니다. 여기에 **`trackChanges`(기본 `true`)** 가 있습니다 — 이 편집기의 입력을
"폼이 변경됨"(`_local.hasChanges`)으로 칠지 여부입니다.

**`mediaUpload`**(코어 7.1.5+, 기본 `null`)는 화면이 넘기는 본문 미디어 업로드 계약입니다(`docs/extension/content-media.md`). 있으면 이 편집기는 플러그인 고유 업로드 대신 그 계약의 주소·규칙으로 이미지를 올리고(비회원·일반 회원 포함 — 권한은 확장 서버가 판정), 규칙이 켜면 「동영상 넣기」「오디오 넣기」 단추를 더합니다. 편집기는 **처음 세워질 때의 계약만** 쓰므로, 계약을 데이터소스에서 읽는 화면은 그 소스를 받은 뒤(`{{소스 !== undefined}}`)에 확장점을 그려야 합니다. 없으면 종전대로 관리자만 플러그인 업로드를 씁니다.

저장 대상이 아닌 편집기(설정 화면의 미리보기처럼 시험용으로 두는 자리)는 `false` 로 선언합니다.
그러지 않으면 운영자가 시험 삼아 글자만 쳐도 [저장] 버튼이 켜져, 바뀐 것이 없는데 바뀐 것처럼
보입니다. 어느 편집기가 저장 대상인지는 **레이아웃만 압니다** — 그래서 핸들러가 필드명으로
알아보지 않고 선언으로 받습니다. 필드명을 알아보게 만들면 다른 확장이 같은 미리보기 패턴을
쓸 때 그대로 재발합니다.

저장 대상이 아닌 편집기는 **저장 요청 body 에서도 그 필드를 빼야** 합니다. 자동바인딩은
`trackChanges` 와 무관하게 값을 `_local.form` 에 쌓으므로, body 를 `_local.form` 통째로 보내면
미리보기 입력이 설정으로 저장됩니다. 서버는 200 을 돌려주므로 화면에는 아무 이상이 없습니다.

`readOnly`(그리고 화면의 `_computed.isReadOnly`)는 편집기를 만든 뒤에도 따라갑니다. 권한 확인처럼
로드 뒤에 값이 바뀌는 화면이 있어서입니다. `html-editor` 조각은 같은 식으로 컨테이너에 상태 표식
`data-readonly="true|false"` 를 두고, 핸들러가 이 속성 변화를 지켜보다 편집기(와 평문 폴백)의 읽기
전용을 켜고 끕니다. 표식은 스타일이 아니라 상태이므로 클래스로 두지 않습니다. 클래스로 두면 템플릿
CSS 어휘 검사에서 스타일 없는 이름으로 잡힙니다. 이 조각을 대체하는 쪽도 같은 속성을 두면
따라가고, 두지 않으면 마운트 때 받은 `readOnly` 로 고정됩니다.

컨테이너에는 클래스가 없습니다. 핸들러는 컨테이너를 id `ckeditor5-{name}`(본문이면 `ckeditor5-content`)로
찾으므로, 이 조각을 대체하는 쪽도 같은 id 를 두어야 편집기가 붙습니다. 예전에 붙어 있던 `ckeditor5-wrapper`
클래스는 어느 CSS 에도 규칙이 없어 뺐습니다. 사이트 CSS 로 편집기 칸을 고를 때도 이 id 를 씁니다.

## 쓰기 대상 — `writeScope` · `writePath`

편집 결과는 기본적으로 **`_local.form.{name}`** 에 쌓입니다(다국어 편집기는 `.{locale}` 이
덧붙습니다). 상태를 `_global` 네임스페이스에 두는 화면이 이 확장점을 그대로 쓰면, **타이핑은
되는데 저장 payload 가 빕니다** — 편집기가 쓴 자리를 그 화면이 읽지 않기 때문입니다. 오류도
경고도 없습니다.

그래서 쓰는 쪽이 위치를 선언할 수 있습니다.

| props | 기본값 | 뜻 |
|---|---|---|
| `writeScope` | `local` | `local` = `_local`, `global` = `_global` |
| `writePath` | `form.{name}` | 점 표기 경로. 다국어 편집기는 여기에 `.{locale}` 이 덧붙습니다 |

`global` 로 쓰면 `form.{name}_mode` 는 함께 보내지 않습니다 — 그 키는 `_local.form` 계약의
일부라, 남의 저장소에 남기면 저장 payload 에 정체 모를 필드가 섞입니다.

**활성 언어가 경로에 박히는 화면**(알림 템플릿 편집 모달처럼 모달이 자체 언어 탭을 가진
경우)은 확장점을 설치 언어마다 하나씩 두고 편집 중인 언어의 것만 세웁니다 — `$locales` 를 도는
반복 안에 확장점을 넣고 `data-if` 로 활성 언어만 남기며, `content`·`writePath` 와 편집기 이름(`name`)에
반복 변수를 씁니다(예: 코어 `_modal_notification_template_form.g7.html`). 편집기는 마운트 때 본문과
쓰기 경로를 한 번만 받으므로, 한 인스턴스를 언어 사이에 돌려 쓰면 언어를 바꾼 뒤에도 이전 언어 본문이
보이고 입력이 **이전 언어** 로 저장됩니다. 노드 `id` 에 언어를 넣는 것으로는 다시 서지 않습니다 —
엔진은 자식 key 를 바인딩 전 원문 `id` 로 잡습니다(7.1.0 브라우저 실측). 이름을 언어별로 두는 것은
내려가는 편집기와 새로 서는 편집기가 같은 컨테이너(`ckeditor5-{name}`)를 두고 다투지 않게 하려는
것입니다.

선언하지 않으면 종전 동작 그대로입니다 — 게시판·상품·페이지 등 기존 사용처는 영향이 없습니다.

## 툴바·허용 태그 — `toolbar` · `allowTags`

| props | 기본값 | 뜻 |
|---|---|---|
| `toolbar` | 플러그인 설정(`standard`) | `full` 이면 HTML(소스) 편집 단추가 있는 툴바 |
| `allowTags` | `[]` | 본문 규칙의 금지 태그 중 이 편집기만 받을 태그 이름 배열. 영문·숫자·하이픈 이름만 받습니다 |

본문 규칙이 금지한 태그(`<style>` 등)는 편집기도 받지 않습니다. 서버가 그 태그를 따로 처리하는 화면만
`allowTags` 로 풀어 줍니다 — 예: 쇼핑몰 기획전 본문 구역은 `toolbar="full"` 과 `allowTags=["style"]` 을 넘기고,
저장 때 서버가 `<style>` 을 떼어 그 구역 안으로 가둡니다. 넘기지 않으면 종전 그대로입니다.

둘 다 `mode: replace` 입니다 — 확장점 자리를 비우고 대신 들어갑니다. 같은 확장점을 노리는
다른 편집기 플러그인이 함께 활성화되면 어느 쪽이 이기는지가 설치 순서에 좌우되므로, 편집기
플러그인은 하나만 켭니다.

조각 안의 `scripts.src` 에 **동봉 자산의 버전 경로가 문자열로 박혀 있습니다.** CKEditor 5
버전을 올릴 때 디렉토리명만 바꾸고 이 값을 빠뜨리면 그 자산이 404 가 되는데, 빌드도 테스트도
통과합니다. 버전 기재는 디렉토리명 · 이 조각 · 소스 상수 · 테스트 단언이 **한 벌**로 움직여야
합니다.
<!-- @intent END -->

## 미들웨어

<!-- @generated:middleware START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
_등록하는 미들웨어가 없습니다._
<!-- @generated:middleware END -->

<!-- @intent START -->
없습니다. 업로드·서빙 라우트는 코어 인증 미들웨어만 씁니다.

업로드 게이트가 필요하면 미들웨어가 아니라 `image.before_upload` 훅을 잡습니다 — 그 편이
확장에 열려 있고, 미들웨어 부착 대상(targets) 선언을 늘리지 않아도 됩니다.
<!-- @intent END -->

## 브로드캐스트 채널

<!-- @generated:channels START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
_등록하는 브로드캐스트 채널이 없습니다._
<!-- @generated:channels END -->

<!-- @intent START -->
없습니다. 편집기 동작은 각 사용자의 브라우저 안에서 끝나므로 서버가 다른 접속자에게 알릴
사건이 없습니다.

여러 사람이 같은 문서를 동시에 편집하는 협업 기능은 CKEditor 5 상용 부가 기능의 영역이며 이
플러그인의 범위 밖입니다.
<!-- @intent END -->

## 스케줄

<!-- @generated:schedules START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 스케줄 | 주기 | 설명 |
|---|---|---|
| `prune-unused-images` | `0 0 * * *` | 미참조 에디터 이미지 정리 |
<!-- @generated:schedules END -->

<!-- @intent START -->
하나뿐입니다. `prune-unused-images --scheduled` 는 어느 콘텐츠에서도 참조되지 않고 보존기간
(`unusedImageRetentionDays`, 기본 30일)이 지난 업로드 이미지를 정리합니다.

**기본값이 꺼짐**(`unusedImageCleanup: false`)인 것이 이 스케줄의 핵심입니다. 잘못 지운
이미지는 되돌릴 수 없고, 참조 판정은 다른 확장들의 협조(훅 등록)에 의존하므로 사이트마다
정확도가 다를 수 있습니다. 운영자가 자기 사이트에서 무엇이 정리되는지 확인한 뒤 켜는 것이
전제입니다.

켜져 있어도 **비활성 설치 모듈이나, 이 훅을 구독하는 비활성 플러그인이 하나라도 있으면 판정을 중단**합니다. 그 모듈의 콘텐츠가
소스 목록에 등록되지 않아 실제로 쓰이는 이미지를 미참조로 오판하기 때문입니다.
<!-- @intent END -->

## 알림 정의

<!-- @generated:notifications START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
_등록하는 알림 정의가 없습니다._
<!-- @generated:notifications END -->

<!-- @intent START -->
없습니다. 편집기 사용은 알릴 사건이 아니고, 이미지 정리는 운영자가 설정으로 켠 배치 작업이라
그 결과는 커맨드 출력과 로그로 남습니다.

정리된 건수를 운영자에게 통지해야 한다면 `prune-unused-images` 를 감싸는 별도 확장에서
코어 `GenericNotification` 으로 보내는 것이 맞습니다 — 수신자 범위를 이 플러그인이 정할 수
없습니다.
<!-- @intent END -->
