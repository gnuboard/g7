# 페이지 — 데이터 모델

> 모델·소유 테이블·마이그레이션·Enum · 진입점: [AGENTS.md](../AGENTS.md)

## 모델

<!-- @generated:models START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 모델 | 테이블 | fillable | 관계 | 특성 |
|---|---|---|---|---|
| `Page` | `pages` | 11 | creator→User, updater→User, versions→PageVersion, attachments→PageAttachment, contentMedia→PageAttachment | 검색 색인 |
| `PageAttachment` | `page_attachments` | 13 | page→Page, creator→User | - |
| `PagePlacement` | `page_placements` | 10 | page→Page | - |
| `PageVersion` | `page_versions` | 8 | page→Page, creator→User | - |
<!-- @generated:models END -->

<!-- @intent START -->
모델의 관계는 `Page` ─1:N─ `PageVersion` / `PageAttachment` / `PagePlacement` 하나뿐입니다.

- **`Page`** — `slug` 가 사실상의 주소이고 `current_version` 이 이력의 현재 위치입니다.
  `title` 과 `content` 는 `AsUnicodeJson` 캐스팅이라 다국어 값을 담습니다(로케일별 문자열
  맵). `content_thumbnail_url` 은 본문에서 뽑은 대표 이미지를 **저장해 둔 것**이라, 본문을
  고치면 함께 갱신되어야 합니다.
- **`PageVersion`** — 저장 시점의 `title`/`content`/`content_mode`/`seo_meta` 스냅샷입니다.
  복원은 이 값을 현재 페이지에 쓰고 `current_version` 을 **또 1 올린** 뒤 스냅샷을 한 번 더
  남깁니다.
- **`PageAttachment`** — 공개 서빙은 순번 ID 가 아니라 **해시**로 합니다. 부모 페이지의 발행
  상태가 곧 첨부의 공개 여부이며, 내려받기와 미리보기 **두 경로가 각자** 그 판정을 합니다.

- **`PagePlacement`**(1.4.0) — 운영자가 페이지를 사이트 화면의 자리에 올린 한 줄입니다. `position` 은 자리 키(사용자
  템플릿 확장점 이름)이고 **자리 레지스트리에 등록되지 않은 값도 남습니다** — 자리를 더한 확장을 꺼도 올린 목록이
  사라지지 않게 FK·Enum 으로 묶지 않았습니다. `sort_order` 는 자리 안 순서(작을수록 앞), `is_active` 는 운영자 스위치,
  `show_title`·`show_more_link`·`max_height`(px, `null` 은 제한 없음)·`empty_locale` 은 항목마다 고르는 표시 설정입니다.
  한 페이지는 한 자리에 한 번만 올라갑니다(`unique(position, page_id)`).

넷 다 **SoftDeletes 를 쓰지 않습니다.** `Page` 의 소프트 삭제는 마이그레이션
`2026_06_29_000001` 이, `PageAttachment` 는 `2026_06_29_000002` 가 걷어냈습니다. 삭제된
페이지가 보이지 않게 남아 있으면 같은 slug 를 다시 쓸 수 없기 때문이며, 되돌리기의 책임은
버전 이력이 집니다.

`Page` 만 검색 색인 대상입니다. 색인에 실리는 컬럼과 가중치는 모델의 `searchableColumns()` ·
`searchableWeights()` 가 선언하고, 다시 태울지 여부는 `searchIndexShouldBeUpdated()` 와
`search.page.index_should_update` 필터가 정합니다.
`page_attachments.collection = content_media`(1.2.2, `PageAttachment::RESERVED_COLLECTIONS`)는 편집기 본문에 넣은 미디어입니다. 파일은 처음부터
`content-media/Y/m/d/` 에 두고, 페이지에 잇기 전까지 `page_id = null` + `temp_key` 입니다. `Page::attachments()`·첨부 연결(파일 이동)·첨부
개수는 본문 미디어를 빼고, `Page::contentMedia()` 가 따로 봅니다. 일반 첨부 업로드는 이 컬렉션 이름을 쓸 수 없습니다.

흐름(업로드·저장 동기화·서명·서빙·영구 삭제·정리)은 코어 골격 `AbstractContentMediaService` 를 상속한 `PageContentMediaFlow` 가 돌리고,
페이지 몫은 어댑터 `Services/ContentMedia/PageContentMediaStore`(코어 계약 `ContentMediaStore`)가 답합니다. 호출자는 기존
진입점 `PageContentMediaService` 를 그대로 씁니다. 페이지 저장 트랜잭션 안에서 본문(로케일마다)을 **연결 → 복제 → 제거** 순서로 맞춥니다.

- 연결: 본문이 참조한 임시 행 중 같은 임시 키 + 올린 관리자 본인 것만 잇습니다.
- 복제: 본문이 **다른 페이지**의 본문 미디어 주소(또는 요청자가 다른 임시 키로 올린 임시 행)를 쓰면, 원본을 볼 수 있을 때(발행된 페이지 또는
  열람권 `sirsoft-page.pages.read`)만 파일을 복사해 이 페이지 소유의 새 행·새 해시를 만들고 본문을 바꿔 다시 저장합니다. 볼 수 없으면 주소를
  그대로 둡니다. 다시 저장해도 활동 로그·버전·`after_*` 훅은 한 번입니다.
- 제거: 본문에서 빠진 행은 **어느 버전 본문도 그 해시를 참조하지 않을 때만** 행·파일을 영구 삭제합니다(`PageVersionRepository::referencesHash`
  — 버전 본문은 배열 캐스트 JSON 이라 주소의 `/` 가 `\/` 로 저장되므로 12자 해시로 찾습니다). 참조하면 페이지에 붙인 채 두어 그 버전으로
  복원했을 때 서빙됩니다. 버전 스냅샷은 동기화 뒤에 찍히므로 직전 버전이 늘 옛 본문을 가져, 뺀 미디어는 사실상 페이지를 지울 때 함께
  지워집니다(버전 보존 한도는 두지 않습니다).

버전 복원도 복원 본문을 정규화·동기화한 뒤 스냅샷을 남깁니다 — 다른 페이지 소유 미디어가 섞인 버전은 그때 볼 수 있으면 복제됩니다.
응답 본문(미발행)은 그 페이지가 소유한 해시만 서명합니다. 페이지를 지우면 버전이 참조해 남겨 둔 것까지 본문 미디어를 모두 영구 삭제합니다
(`PageContentMediaService::deleteContentMediaForPage()` → 골격 `purgeRows` — 파일은 커밋된 뒤, 행마다 `core.content_media.before_delete`).
끝내 잇지 않은 임시 행은 `sirsoft-page:prune-temp-attachments` 가 지웁니다. 서빙·복제 원본 읽기·삭제·정리는 모두 행에 기록된 디스크(`disk`)에서
하고, 새 파일(업로드·복제 사본)만 모듈 기본 디스크에 씁니다.

본문 이미지의 서빙 주소(`pages/content-media/{hash}`)에 `?size={규격}`·`?w={숫자}` 가 붙으면 코어 골격이 게이트(발행 또는 열람권 또는 서명)를
지난 뒤 썸네일로 냅니다(1.3.0). 서빙 컨트롤러는 서명을 `size`·`w` 를 빼고 검증하고, `ThumbnailServingListener` 가 이 주소를 썸네일 서빙 경로에
올립니다. 본문 미디어 이미지는 첨부와 같은 표, 같은 저장 위치에 있어
첨부 썸네일 원본 제공자(`Support\AttachmentThumbnailSourceProvider`)가 함께 맡습니다 — 썸네일 캐시 집계, 비우기, 「기존 이미지 썸네일 만들기」에
한 번만 들어가고, 본문 미디어용 제공자를 따로 두지 않습니다. 발행된 페이지의 본문 이미지도 썸네일은 권한 원본으로 다뤄 비공개 저장 위치에 둡니다
(발행을 취소할 수 있기 때문입니다).
<!-- @intent END -->

## 소유 테이블

<!-- @generated:tables START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 테이블 | 모델 |
|---|---|
| `page_attachments` | `PageAttachment` |
| `page_placements` | `PagePlacement` |
| `page_versions` | `PageVersion` |
| `pages` | `Page` |
<!-- @generated:tables END -->

<!-- @intent START -->
네 테이블 모두 모델과 1:1 이며 피벗이 없습니다(`page_placements` 는 자리 키와 페이지를 잇지만 자리는 테이블이 아니라 레지스트리입니다). 접두사가 `page_` 로 짧은 것은 이 모듈이
코어에 가까운 기본 기능이라는 초기 판단 때문이며, 다른 확장이 같은 이름을 쓰지 않도록
주의합니다.

`pages` 에는 FULLTEXT 인덱스(`2026_04_01_000004`)와 발행 정렬 인덱스(`2026_08_02_000001`)가
따로 붙어 있습니다. 목록·검색 쿼리를 새로 만들 때 이 두 인덱스를 쓰는 형태인지 확인합니다 —
컬럼에 함수를 씌우거나(`whereDate` 등) 정렬 컬럼을 바꾸면 인덱스가 쓰이지 않습니다.

삭제는 **DB CASCADE 에 맡기지 않습니다.** 페이지를 지울 때 `PageService` 가 첨부를 하나씩
`PageAttachmentService::deleteAttachment()` 로 지웁니다 — 물리 파일 삭제와 훅 발행이 함께
일어나야 하는데, CASCADE 로 지우면 그 둘이 통째로 건너뛰어지고 아무 오류도 남지 않습니다.
`page_placements.page_id` 에도 CASCADE 가 걸려 있지만 안전망일 뿐이고, `PageService::deletePage()` 가 버전 이력 다음에
배치를 명시적으로 지웁니다(`PagePlacementRepository::deleteByPageId`).

`page_placements` 의 인덱스 `(position, is_active, sort_order)` 는 공개 조회(자리 하나의 켜진 항목을 순서대로)가 쓰는
형태입니다. 자리당 항목이 상한(기본 5, 최대 20)으로 묶여 있어 표가 커지지 않습니다.
<!-- @intent END -->

## 마이그레이션

<!-- @generated:migrations START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
마이그레이션 9개.

| 파일 | 생성 테이블 | 변경 테이블 | down() |
|---|---|---|---|
| `2026_04_01_000001_create_pages_table.php` | `pages` | `pages` | ✅ |
| `2026_04_01_000002_create_page_versions_table.php` | `page_versions` | `page_versions` | ✅ |
| `2026_04_01_000003_create_page_attachments_table.php` | `page_attachments` | `page_attachments` | ✅ |
| `2026_04_01_000004_add_fulltext_indexes_to_pages_table.php` | - | `pages` | ✅ |
| `2026_06_29_000001_drop_soft_deletes_from_pages_table.php` | - | `pages` | ✅ |
| `2026_06_29_000002_drop_soft_deletes_from_page_attachments_table.php` | - | `page_attachments` | ✅ |
| `2026_08_02_000001_add_published_sort_index_to_pages_table.php` | - | - | ✅ |
| `2026_08_22_000001_add_content_thumbnail_url_to_pages_table.php` | - | `pages` | ✅ |
| `2026_12_06_000001_create_page_placements_table.php` | `page_placements` | `page_placements` | ✅ |
<!-- @generated:migrations END -->

<!-- @intent START -->
8개 중 3개가 초기 스키마이고 5개는 이후의 변경입니다. 그 5개가 이 모듈이 겪은 설계 변경을
그대로 보여줍니다:

| 마이그레이션 | 무엇이 바뀌었나 |
|---|---|
| `add_fulltext_indexes_to_pages_table` | 통합 검색 편입을 위해 FULLTEXT 인덱스 추가 |
| `drop_soft_deletes_from_pages_table` · `..._page_attachments_table` | 소프트 삭제 철회 — slug 재사용을 막기 때문 |
| `add_published_sort_index_to_pages_table` | 발행 목록 정렬의 인덱스 확보 |
| `add_content_thumbnail_url_to_pages_table` | 본문 대표 이미지를 조회 때마다 뽑지 않고 저장 |

새 컬럼을 더할 때 초기 `create_*` 파일을 고치지 않습니다 — 이미 설치된 사이트는 그 파일을
다시 실행하지 않으므로 반영되지 않습니다. 컬럼 기본값·comment·데이터 형태를 바로잡는 변경은
마이그레이션과 함께 `upgrades/` 의 업그레이드 스텝 백필이 필요합니다.

한국어 `comment` 와 `down()` 은 필수이고, FK 컬럼의 `->comment()` 는 `->constrained()` **앞**에
둡니다(뒤에 두면 comment 가 FK 정의에 붙어 조용히 사라집니다).
<!-- @intent END -->

## Enum

<!-- @generated:enums START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| Enum | backing | case 수 | case |
|---|---|---|---|
| `PlacementEmptyLocale` | `string` | 2 | `hide`, `fallback` |
<!-- @generated:enums END -->

<!-- @intent START -->
페이지 자체에는 없습니다. 이 도메인의 상태는 `published` 불리언 하나뿐이라 분류 어휘가 생기지 않았습니다.

`PlacementEmptyLocale`(1.4.0)은 화면 노출 항목의 「현재 언어 본문이 비면」 처리입니다 — `hide`(그 항목을 숨김, 기본)와
`fallback`(사이트 기본 언어 본문으로 대신, 그것도 비면 숨김). 글자가 없어도 그림·동영상·표가 있으면 빈 본문이 아닙니다.

`content_mode` 는 문자열 컬럼입니다 — 편집기(위지윅/평문)가 무엇을 저장했는지를 나타내며,
편집기 확보에 실패했을 때의 폴백 계약(`text`)과 짝을 이룹니다. 값의 가짓수가 늘어나
분기가 생기기 시작하면 그때 Enum 으로 올리는 것이 맞습니다.
<!-- @intent END -->

## Repository

<!-- @generated:repositories START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 클래스 | 종류 | 설명 |
|---|---|---|
| `PageAttachmentRepository` | 구현 | 페이지 첨부파일 Repository |
| `PageAttachmentRepositoryInterface` | 인터페이스 | 페이지 첨부파일 Repository 인터페이스 |
| `PagePlacementRepository` | 구현 | 페이지 화면 노출 배치 Repository |
| `PagePlacementRepositoryInterface` | 인터페이스 | 페이지 화면 노출 배치 Repository 인터페이스 |
| `PageRepository` | 구현 | 페이지 Repository |
| `PageRepositoryInterface` | 인터페이스 | 페이지 Repository 인터페이스 |
| `PageVersionRepository` | 구현 | 페이지 버전 Repository |
| `PageVersionRepositoryInterface` | 인터페이스 | 페이지 버전 Repository 인터페이스 |
<!-- @generated:repositories END -->

<!-- @intent START -->
네 Repository 모두 인터페이스와 1:1 이며 서비스는 **인터페이스만 주입**받습니다(구체 클래스
타입힌트 금지).

이 모듈에서 특히 걸리는 것 둘:

- **버전 조회는 반드시 페이지 스코프로.** `PageVersionRepository::findForPage($pageId, $versionId)`
  처럼 상위 리소스 ID 를 where 절에 반영합니다. 버전 ID 만으로 찾으면 다른 페이지의 버전을
  현재 페이지에 복원할 수 있는 교차 접근 경로가 생기는데, 정상 응답이 나가므로 오류도 로그도
  남지 않습니다.
- **목록 쿼리의 컬럼 프루닝과 정렬 화이트리스트.** 페이지 본문은 큰 컬럼이라 목록에 실으면
  오버플로 페이지 읽기가 발생합니다. 정렬은 `PageService::SEARCH_SORT_MAP` 이 닫힌 집합을
  정하며, 화면 정렬 옵션 ⊆ 검증 게이트 ⊆ 이 선언 순서로 포함 관계가 유지되어야 합니다.
- **배치 조회는 본문을 읽는 길과 안 읽는 길이 갈립니다.** 관리 화면용(`forPosition`·`forPage`·`findMany`)은 페이지에서
  `id, slug, title, published, created_by` 만 읽고, 사이트용(`exposedForPosition`)만 본문까지 읽습니다. 관리 목록에 본문을
  실으면 자리 탭을 열 때마다 큰 컬럼을 읽습니다.
<!-- @intent END -->
