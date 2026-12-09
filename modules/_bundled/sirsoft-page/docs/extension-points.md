# 페이지 — 확장점

> 발행/구독 훅·미들웨어·채널·스케줄 · 진입점: [AGENTS.md](../AGENTS.md)

## 발행 훅

<!-- @generated:hooks-published START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
발행 훅 38종 / 호출 지점 40곳. 이 중 38종은 `getHooks()` 선언에 없어 소스에서 자동 감지한 것입니다 — 선언에 추가하면 유형과 설명이 함께 실립니다.

| 훅 이름 | 유형 | 설명 | 발행 위치 |
|---|---|---|---|
| `sirsoft-page.attachment.after_delete` | action | — | `src/Services/PageAttachmentService.php:358` |
| `sirsoft-page.attachment.after_reorder` | action | — | `src/Services/PageAttachmentService.php:488` |
| `sirsoft-page.attachment.after_upload` | action | — | `src/Services/PageAttachmentService.php:238` |
| `sirsoft-page.attachment.before_delete` | action | — | `src/Services/PageAttachmentService.php:343` |
| `sirsoft-page.attachment.before_reorder` | action | — | `src/Services/PageAttachmentService.php:484` |
| `sirsoft-page.attachment.before_upload` | action | — | `src/Services/PageAttachmentService.php:177` |
| `sirsoft-page.attachment.filter_upload_file` | filter | — | `src/Services/PageAttachmentService.php:179` |
| `sirsoft-page.page.after_create` | action | — | `src/Services/PageService.php:130` |
| `sirsoft-page.page.after_delete` | action | — | `src/Services/PageService.php:237` |
| `sirsoft-page.page.after_publish` | action | — | `src/Services/PageService.php:270` 외 1곳 |
| `sirsoft-page.page.after_restore` | action | — | `src/Services/PageService.php:377` |
| `sirsoft-page.page.after_update` | action | — | `src/Services/PageService.php:195` |
| `sirsoft-page.page.before_create` | action | — | `src/Services/PageService.php:90` |
| `sirsoft-page.page.before_delete` | action | — | `src/Services/PageService.php:216` |
| `sirsoft-page.page.before_publish` | action | — | `src/Services/PageService.php:256` 외 1곳 |
| `sirsoft-page.page.before_update` | action | — | `src/Services/PageService.php:154` |
| `sirsoft-page.page.filter_content_thumbnail` | filter | — | `src/Models/Page.php:133` |
| `sirsoft-page.page.filter_create_data` | filter | — | `src/Services/PageService.php:92` |
| `sirsoft-page.page.filter_list_query` | filter | — | `src/Services/PageService.php:73` |
| `sirsoft-page.page.filter_update_data` | filter | — | `src/Services/PageService.php:158` |
| `sirsoft-page.placement.after_create` | action | — | `src/Services/PagePlacementService.php:195` |
| `sirsoft-page.placement.after_delete` | action | — | `src/Services/PagePlacementService.php:241` |
| `sirsoft-page.placement.after_reorder` | action | — | `src/Services/PagePlacementService.php:261` |
| `sirsoft-page.placement.after_update` | action | — | `src/Services/PagePlacementService.php:219` |
| `sirsoft-page.placement.before_create` | action | — | `src/Services/PagePlacementService.php:173` |
| `sirsoft-page.placement.before_delete` | action | — | `src/Services/PagePlacementService.php:236` |
| `sirsoft-page.placement.before_reorder` | action | — | `src/Services/PagePlacementService.php:257` |
| `sirsoft-page.placement.before_update` | action | — | `src/Services/PagePlacementService.php:213` |
| `sirsoft-page.placement.bulk_validation_rules` | filter | — | `src/Http/Requests/Admin/BulkPagePlacementsRequest.php:39` |
| `sirsoft-page.placement.filter_create_data` | filter | — | `src/Services/PagePlacementService.php:174` |
| `sirsoft-page.placement.filter_public_items` | filter | — | `src/Services/PagePlacementService.php:357` |
| `sirsoft-page.placement.filter_update_data` | filter | — | `src/Services/PagePlacementService.php:214` |
| `sirsoft-page.placement.registered_positions` | filter | — | `src/Services/PlacementPositionRegistry.php:92` |
| `sirsoft-page.placement.reorder_validation_rules` | filter | — | `src/Http/Requests/Admin/ReorderPagePlacementsRequest.php:41` |
| `sirsoft-page.placement.store_validation_rules` | filter | — | `src/Http/Requests/Admin/StorePagePlacementRequest.php:43` |
| `sirsoft-page.placement.sync_validation_rules` | filter | — | `src/Http/Requests/Admin/SavePagePlacementsForPageRequest.php:43` |
| `sirsoft-page.placement.update_validation_rules` | filter | — | `src/Http/Requests/Admin/UpdatePagePlacementRequest.php:33` |
| `sirsoft-page.search.page.index_should_update` | filter | — | `src/Models/Page.php:290` |
<!-- @generated:hooks-published END -->

<!-- @intent START -->
`page.*` 와 `attachment.*` 두 도메인은 3단 패턴이 대부분입니다 —
`before_{동작}`(action) → `filter_{동작}_data`(filter) → `after_{동작}`(action) 을 반복합니다.
CRUD 동작을 바꾸고 싶으면 이 셋 중 하나를 잡습니다.

`placement.*`(화면 노출, 1.4.0)는 모양이 조금 다릅니다. 저장 값 필터 대신 요청별 검증 규칙 필터를 엽니다.

| 훅 | 유형 | 인자 | 쓰임 |
|---|---|---|---|
| `placement.before_create` · `after_create` | action | `Page $page, array $data` · `PagePlacement $placement, array $data` | 페이지를 자리에 올릴 때 |
| `placement.before_update` · `after_update` | action | `PagePlacement $placement, array $data` (+ `after` 는 `array $snapshot`) | 표시 설정·켜짐을 바꿀 때(일괄 켜기·끄기도 항목마다 발화) |
| `placement.before_delete` · `after_delete` | action | `PagePlacement $placement` (+ `after` 는 `array $snapshot`) | 자리에서 뺄 때(일괄 빼기도 항목마다 발화) |
| `placement.before_reorder` · `after_reorder` | action | `string $position, array $ids` | 자리 안 순서를 바꿀 때 |
| `placement.filter_public_items` | filter | `array $items, string $position, string $locale` | 사이트에 내보낼 항목을 바꿀 때. 캐시를 읽은 **뒤**에 걸리므로 요청마다 돕니다 |
| `placement.registered_positions` | filter | `array $positions` | **공개 확장 계약** — 자리 목록. 아래 「다른 확장이 자리를 더할 때」 |
| `placement.{store,update,reorder,bulk,sync}_validation_rules` | filter | `array $rules, FormRequest $request` | 요청별 검증 규칙 추가 |
| `placement.filter_create_data` / `placement.filter_update_data` | filter | `array $data, Page $page` / `array $data, PagePlacement $placement` | 배치 생성과 수정 값을 저장 직전에 고친다(`before_*` 뒤, 저장 전) |

패턴에서 벗어나는 셋이 페이지·첨부 도메인 고유의 확장점입니다:

| 훅 | 무엇을 열어 주는가 |
|---|---|
| `page.filter_content_thumbnail` | 본문에서 대표 이미지를 뽑는 규칙. 본문 형식이 특이한 사이트가 자기 방식으로 바꿉니다 (모델에서 발행되므로 조회 경로 전체에 걸립니다) |
| `search.page.index_should_update` | 어떤 변경에 검색 색인을 다시 태울지. 색인 비용이 큰 설치가 조건을 좁히는 자리입니다 |
| `attachment.filter_upload_file` | 저장 직전 파일 가공(리사이즈·형식 변환) |

`page.after_restore` 는 소프트 삭제 복원이 아니라 **버전 복원**입니다. 이 모듈은 소프트 삭제를
쓰지 않으므로 "복원" 이라는 말이 나오면 언제나 버전 이력 쪽입니다.

**편집기 본문 미디어(`collection = content_media`)는 `attachment.*` 훅을 발화하지 않습니다.** 업로드와
영구 삭제는 코어 골격이 공용 훅 `core.content_media.before_upload`·`filter_upload_file`·`after_upload`·
`before_delete` 를 발화하고, 리스너는 문맥(`ContentMediaContext` — 확장 `sirsoft-page`, 문서 `page`,
페이지 ID)으로 페이지 본문 미디어인지 압니다(코어 [본문 미디어 계약](../../../../docs/extension/content-media.md)).
첨부 훅까지 발화하면 첨부 리스너(활동 로그 등)가 본문 미디어를 첨부로 오인합니다. `before_delete` 는
영구 삭제 직전에만 옵니다 — 본문에서 빠졌어도 버전이 참조해 남겨 두는 동안에는 오지 않고, 페이지 삭제·
임시 정리 때 옵니다.

발행 훅이 `getHooks()` 선언에 없어 소스에서 자동 감지된 상태입니다. 선언에 추가하면 유형과
설명이 표에 함께 실리며, 이 모듈처럼 훅 수가 적은 확장은 선언을 채우는 비용이 낮습니다.
<!-- @intent END -->

## 구독 훅

<!-- @generated:hooks-subscribed START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 훅 이름 | 유형 | 리스너 | 메서드 | 우선순위 |
|---|---|---|---|---|
| `core.activity_log.filter_description_params` | filter | `ActivityLogDescriptionResolver` | `resolveDescriptionParams` | 10 |
| `core.layout_extension.after_apply` | filter | `PlacementOutputListener` | `fill` | 50 |
| `core.search.build_response` | filter | `SearchPagesListener` | `buildPagesResponse` | 10 |
| `core.search.index_validation_rules` | filter | `SearchPagesListener` | `addValidationRules` | 10 |
| `core.search.results` | filter | `SearchPagesListener` | `searchPages` | 10 |
| `core.thumbnail.filter_source_providers` | filter | `ThumbnailServingListener` | `addSourceProviders` | 10 |
| `core.thumbnail.filter_url_patterns` | filter | `ThumbnailServingListener` | `addUrlPatterns` | 10 |
| `sirsoft-ckeditor5.image.filter_reference_sources` | filter | `Ckeditor5ReferenceSourcesListener` | `addPageSources` | 10 |
| `sirsoft-page.attachment.after_delete` | action (미선언) | `PageActivityLogListener` | `handleAttachmentAfterDelete` | 20 |
| `sirsoft-page.attachment.after_upload` | action (미선언) | `PageActivityLogListener` | `handleAttachmentAfterUpload` | 20 |
| `sirsoft-page.page.after_create` | action (미선언) | `PageActivityLogListener` | `handlePageAfterCreate` | 20 |
| `sirsoft-page.page.after_create` | action (미선언) | `SeoPageCacheListener` | `onPageChange` | 20 |
| `sirsoft-page.page.after_delete` | action (미선언) | `PageActivityLogListener` | `handlePageAfterDelete` | 20 |
| `sirsoft-page.page.after_delete` | action (미선언) | `PlacementCacheListener` | `onPageDeleted` | - |
| `sirsoft-page.page.after_delete` | action (미선언) | `SeoPageCacheListener` | `onPageDelete` | 20 |
| `sirsoft-page.page.after_publish` | action (미선언) | `PageActivityLogListener` | `handlePageAfterPublish` | 20 |
| `sirsoft-page.page.after_publish` | action (미선언) | `PlacementCacheListener` | `onPageChanged` | - |
| `sirsoft-page.page.after_publish` | action (미선언) | `SeoPageCacheListener` | `onPageChange` | 20 |
| `sirsoft-page.page.after_restore` | action (미선언) | `PageActivityLogListener` | `handlePageAfterRestore` | 20 |
| `sirsoft-page.page.after_restore` | action (미선언) | `PlacementCacheListener` | `onPageChanged` | - |
| `sirsoft-page.page.after_restore` | action (미선언) | `SeoPageCacheListener` | `onPageChange` | 20 |
| `sirsoft-page.page.after_update` | action (미선언) | `PageActivityLogListener` | `handlePageAfterUpdate` | 20 |
| `sirsoft-page.page.after_update` | action (미선언) | `PlacementCacheListener` | `onPageChanged` | - |
| `sirsoft-page.page.after_update` | action (미선언) | `SeoPageCacheListener` | `onPageChange` | 20 |
| `sirsoft-page.placement.after_create` | action (미선언) | `PageActivityLogListener` | `handlePlacementAfterCreate` | 20 |
| `sirsoft-page.placement.after_create` | action (미선언) | `PlacementCacheListener` | `onPlacementChanged` | - |
| `sirsoft-page.placement.after_delete` | action (미선언) | `PageActivityLogListener` | `handlePlacementAfterDelete` | 20 |
| `sirsoft-page.placement.after_delete` | action (미선언) | `PlacementCacheListener` | `onPlacementChanged` | - |
| `sirsoft-page.placement.after_reorder` | action (미선언) | `PageActivityLogListener` | `handlePlacementAfterReorder` | 20 |
| `sirsoft-page.placement.after_reorder` | action (미선언) | `PlacementCacheListener` | `onReorder` | - |
| `sirsoft-page.placement.after_update` | action (미선언) | `PageActivityLogListener` | `handlePlacementAfterUpdate` | 20 |
| `sirsoft-page.placement.after_update` | action (미선언) | `PlacementCacheListener` | `onPlacementChanged` | - |
<!-- @generated:hooks-subscribed END -->

<!-- @intent START -->
17개 중 12개는 자기 훅입니다(활동 로그 7 + SEO 캐시 5). 바깥을 향한 5개가 이 모듈이 다른
확장과 맞물리는 전부입니다:

| 상대 훅 | 리스너 | 무엇을 위해 |
|---|---|---|
| `core.search.results` · `core.search.build_response` · `core.search.index_validation_rules` | `SearchPagesListener` | 사이트 통합 검색 결과에 페이지를 섞고, 검색 요청의 검증 규칙에 페이지 축을 더합니다 |
| `core.activity_log.filter_description_params` | `ActivityLogDescriptionResolver` | 활동 로그 문장의 치환 변수(페이지 제목 등)를 ID 에서 표시명으로 해석합니다 |
| `sirsoft-ckeditor5.image.filter_reference_sources` | `Ckeditor5ReferenceSourcesListener` | 편집기가 이미지를 고를 때 페이지 첨부를 출처 목록에 더합니다 |

`sirsoft-ckeditor5` 는 **manifest 의존에 없습니다.** 훅 구독은 상대가 없으면 발화하지 않으므로
편집기 플러그인이 없어도 이 모듈은 정상 동작하고 그 기능만 비어 있습니다. 대신 상대가 훅
이름을 바꾸면 예외 없이 조용히 끊기므로, 코어 검색이나 ckeditor5 를 손댈 때 이 구독이 함께
확인 대상입니다.

리스너에서 `Model::query()` · `DB::table()` · `$row->save()` 를 직접 부르지 않습니다 — 데이터
접근은 Repository 인터페이스 주입으로만 합니다.

통합 검색 결과의 `published_at` 은 **보는 사람 시간대의 날짜**(`Y-m-d`)입니다. 검색은 웹 요청이라
`TimezoneHelper::toUserDateString()` 으로 만들며, DB 의 UTC 값을 그대로 자르면 한국 시간 새벽에
발행한 페이지가 전날로 보입니다.
<!-- @intent END -->

## 훅 리스너

<!-- @generated:listeners START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 리스너 | 구독 훅 | 등록 방식 | HookListenerInterface | 파일 |
|---|---|---|---|---|
| `ActivityLogDescriptionResolver` | 1개 | 명시 등록 | ✅ | `src/Listeners/ActivityLogDescriptionResolver.php` |
| `BuiltinPlacementPositionListener` | 0개 | 명시 등록 | ✅ | `src/Listeners/BuiltinPlacementPositionListener.php` |
| `Ckeditor5ReferenceSourcesListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/Ckeditor5ReferenceSourcesListener.php` |
| `PageActivityLogListener` | 11개 | 명시 등록 | ✅ | `src/Listeners/PageActivityLogListener.php` |
| `PlacementCacheListener` | 8개 | 명시 등록 | ✅ | `src/Listeners/PlacementCacheListener.php` |
| `PlacementOutputListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/PlacementOutputListener.php` |
| `SearchPagesListener` | 3개 | 명시 등록 | ✅ | `src/Listeners/SearchPagesListener.php` |
| `SeoPageCacheListener` | 5개 | 명시 등록 | ✅ | `src/Listeners/SeoPageCacheListener.php` |
| `ThumbnailServingListener` | 2개 | 명시 등록 | ✅ | `src/Listeners/ThumbnailServingListener.php` |
<!-- @generated:listeners END -->

<!-- @intent START -->
6개 전부 `HookListenerInterface` 를 구현하고 `getSubscribedHooks()` 로 자기 구독을 선언합니다.

| 리스너 | 역할 |
|---|---|
| `PageActivityLogListener` | 페이지·첨부 변경을 코어 `activity_logs` 에 기록 |
| `ActivityLogDescriptionResolver` | 그 기록의 설명 변수(ID → 표시명) 해석 |
| `SeoPageCacheListener` | 내용이 바뀌면 봇 화면 캐시 무효화 |
| `SearchPagesListener` | 코어 통합 검색에 페이지 결과 편입 |
| `Ckeditor5ReferenceSourcesListener` | 편집기 이미지 출처에 페이지 첨부 제공 |
| `ThumbnailServingListener` | 첨부 미리보기 경로와 첨부 원본 제공자(권한 원본)를 코어 썸네일 목록에 더함. 제공자는 필터마다 새로 만들지 않고 컨테이너에 공유 바인딩으로 묶어 다시 씀 |

새 활동 로그 항목을 더할 때는 코어 `lang/{ko,en}/activity_log.php` 의 action 라벨과 description
본문이 함께 필요합니다 — **모듈 lang 파일에 넣으면 해석되지 않습니다.** 번들 일본어 팩도 같은
작업 단위에서 동기화합니다.
<!-- @intent END -->

## 레이아웃 확장

<!-- @generated:layout-extensions START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 대상 | 설명 |
|---|---|
| `resources/extensions/home_content_bottom.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 확장점 `home_content_bottom` |
| `resources/extensions/home_content_top.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 확장점 `home_content_top` |
<!-- @generated:layout-extensions END -->

<!-- @intent START -->
**1.4.0 에서 방침이 바뀌었습니다.** 1.3.x 까지 이 모듈은 다른 확장·템플릿의 화면에 조각을 주입하지 않았고, 이 문서는
"그 화면을 소유한 쪽이 공개 API 를 호출하는 것이 맞는 방향" 이라고 적고 있었습니다. 그 방식으로는 운영자가 홈에
페이지 한 칸을 넣는 데에도 템플릿 소스를 고쳐야 해서, 1.4.0 부터 **운영자가 관리자 화면에서 지정한 자리에 한해** 이
모듈이 조각을 주입합니다.

| 조각 | 확장점(자리 키) | 놓이는 곳 | 그리는 것 |
|---|---|---|---|
| `resources/extensions/home_content_top` | `home_content_top` | 사이트 홈 본문 상자 맨 앞 | 그 자리에 올린 페이지들(데이터 소스 `pagePlacementsTop`) |
| `resources/extensions/home_content_bottom` | `home_content_bottom` | 사이트 홈 본문 상자 맨 뒤 | 같은 조각, 자리 키와 데이터 소스 id(`pagePlacementsBottom`)만 다름 |

- 조각은 데이터 소스를 함께 주입합니다. 호스트(홈 레이아웃)는 이 모듈을 몰라도 됩니다 — 빈 확장점만 둡니다.
- 올린 항목이 0건이거나 받기에 실패하면 아무것도 그리지 않습니다(빈 상자와 여백 없음). 모듈을 끄면 조각과 공개 API 가 함께 빠집니다.
- 템플릿에 그 확장점이 없으면 조각은 등록 단계에서 빠지고 화면에는 오류 없이 아무것도 보이지 않습니다. 관리 탭에는 「지금 쓰는 사이트 템플릿에서 이 자리를 찾지 못했습니다」가 뜹니다.
- 본문은 조각 안의 `html_content` 확장점으로 넘깁니다. 편집기 플러그인(CKEditor5)이 켜져 있으면 그 서식(`ck-content`)으로, 없으면 이 모듈이 스스로 정화해 그립니다(`sirsoft-page.PageSection` 의 `bodyOnly`).
- 같은 본문 틀을 레이아웃 편집기 팔레트에서 꺼내 원하는 줄에 놓을 수도 있습니다(`sirsoft-page.PageSection`, 페이지 주소 이름을 고름). 이 경로는 확장점을 거치지 않아 **편집기 플러그인 서식이 붙지 않고 모듈 기본 서식으로 그려집니다.** 운영자가 정한 순서·켜짐·상한과도 무관합니다 — 놓은 그 페이지 하나를 그립니다.

**공개 목록 API 금지와의 구분.** 이 모듈은 페이지를 두루 훑는 공개 목록 API 를 두지 않습니다(목록은 게시판의 몫입니다).
화면 노출 공개 API(`GET /placements?position=`)는 자리 키 하나를 받아 **운영자가 그 자리에 골라 올린, 켜져 있고 발행된
항목만** 돌려줍니다. 검색·쪽나눔·전체 조회가 없고, 미발행 페이지는 조회 권한자에게도 내지 않습니다.

### 다른 확장이 자리를 더할 때 — 사이트 화면까지

자리 목록은 닫혀 있지 않습니다. 필터 **`sirsoft-page.placement.registered_positions`**(인자 `array $positions`)가 공개
계약이고, 내장 2자리도 같은 필터로 등록합니다.

| 필드 | 필수 | 설명 |
|---|---|---|
| `key` | ✅ | 자리 키 = 그 자리를 여는 확장점 이름. `/^[a-z][a-z0-9_]{1,49}$/` |
| `label` | ✅ | 관리 탭 이름 — 화면 문구 키(문자열) 또는 언어별 객체(`{"ko": …, "en": …}`) |
| `order` | | 탭 순서(작을수록 앞, 기본 1000). 내장은 10·20 |
| `limit` | | 그 자리에 올릴 수 있는 항목 수(기본 5, 최대 20) |

필터 등록은 **자리를 선언하는 일**이고, 사이트에서 페이지가 보일 **자리는 화면이 엽니다**. 자리를 더한 확장이 하는
일은 둘이며, 이 모듈 코드를 고치거나 조각을 복사하지 않습니다.

1. **자리 선언** — 위 필터로 `key`·`label` 을 더합니다.

   ```php
   public static function getSubscribedHooks(): array
   {
       return ['sirsoft-page.placement.registered_positions' => ['method' => 'register', 'type' => 'filter']];
   }

   public function register(array $positions): array
   {
       $positions[] = ['key' => 'acme_event_content', 'label' => ['ko' => '이벤트 본문', 'en' => 'Event body'], 'order' => 200, 'limit' => 3];

       return $positions;
   }
   ```

2. **자리 열기** — 페이지가 붙을 화면 레이아웃(자기 확장의 화면이면 그 레이아웃, 템플릿 화면이면 템플릿)이나, 남의 화면에
   붙는 자기 레이아웃 조각(`resources/extensions/*.json` 의 `components` 안) 에 자리 키와 같은 이름의 확장점을 둡니다.
   관리 화면의 「찾지 못했습니다」 판정은 활성 사용자 템플릿 레이아웃과 그 템플릿에 붙은 켜진 조각을 함께 봅니다.
   조각은 한 번에 다 싣지 않고 묶음으로 흘려 읽으며 등록된 자리마다 열렸는지만 남깁니다 — 조각이 많은 사이트에서도
   관리 화면이 메모리 한도에 걸리지 않게 하기 위해서입니다.

   ```html
   <extension-point name="acme_event_content" data-ref="acme_event_content_slot"><default/></extension-point>
   ```

   이 모듈이 켜져 있으면 레이아웃을 낼 때 이 자리에 내장 자리와 같은 출력 조각을 붙입니다 — 공개 API 조회(데이터 소스
   `pagePlacements_{자리 키}`), 0건·실패 숨김, 제목·더 보기·높이 제한, 본문 확장점(편집기 플러그인 서식)까지 같습니다.
   조각은 내장 조각 파일(`home_content_top`)이 원본이라 내장 자리를 고치면 함께 바뀝니다.

관리 탭, 순서 변경, 항목 설정, 상한, 권한, 캐시는 내장 자리와 **같습니다** — 확장이 따로 만들 화면이 없습니다.

자리를 채우지 않는 경우 — 이미 페이지 본문 틀(`sirsoft-page.PageSection`)이 든 자리(내장 자리, 확장이 자기 조각을 둔
자리), 레이아웃에 같은 id(`pagePlacements_{자리 키}`)의 데이터 소스가 이미 있는 자리(경고 로그), 레이아웃 편집기에서 연
화면(붙인 노드가 편집 저장으로 레이아웃에 섞이지 않게), 등록되지 않은 자리(확장을 껐을 때). 이 모듈을 끄면 채우는
처리도 빠져 자리는 빕니다.

어긋난 정의는 **그것만** 버리고 경고 로그(`페이지 노출 자리 정의를 버렸습니다`)를 남깁니다 — 다른 자리와 화면은 그대로입니다.
키 형식 위반, 이미 등록된 키(먼저 온 쪽이 이깁니다. 내장이 맨 앞에 들어가므로 내장 키를 가로챌 수 없습니다), 이름 없음,
그리고 **`target` 이 든 정의**가 그 대상입니다. 히어로섹션의 위치와 달리 페이지 배치에는 대상(게시판마다·상품마다) 축이
없습니다 — 「어떤 페이지를 어느 자리에」가 전부라, 대상 정의를 조용히 받아 주지 않습니다.

| 관리자에서 보이는 것 | 뜻 | 할 일 |
|---|---|---|
| 자리 탭이 있음 | 자리가 등록됨(자리를 더한 확장이 켜져 있음) | — |
| 「지금 쓰는 사이트 템플릿에서 이 자리를 찾지 못했습니다」 | 활성 사용자 템플릿의 레이아웃에도, 그 템플릿에 붙은 켜진 레이아웃 확장 조각에도 그 이름의 확장점이 없음 | 화면 레이아웃이나 자기 조각에 자리를 연다(2단계) |
| 「등록되지 않은 위치」 탭 | 자리를 더한 확장이 꺼짐 — 올린 항목은 남아 있고 사이트에 나가지 않음. 확인과 빼기만 됨 | 확장을 다시 켜면 그대로 보인다 |
| 「＋ 페이지 올리기」가 흐리게 비활성 | 그 자리의 상한에 닿음(또는 등록되지 않은 위치) | 항목을 빼거나 정의의 `limit` 을 올린다 |

그 밖의 의무:

- **의존 선언** — 이 모듈 없이는 의미가 없는 화면이면 `dependencies` 에, 있을 때만 페이지를 붙이는 선택 기능이면 `integrations` 에 `sirsoft-page`(`>=1.4.0`)를 적습니다.
- **이름** — `label` 을 언어별 객체로 주면 서버가 현재 언어로 골라 줍니다. 화면 문구 키(문자열)로 주면 그 키가 관리자 화면에 실리는 문구 묶음에 있어야 번역됩니다.
- **자기 조각을 둘 때** — 출력 모양을 바꾸려면 자기 확장의 `resources/extensions/` 에 그 확장점을 겨냥한 조각을 두고 `sirsoft-page.PageSection` 으로 그립니다. 그 자리에 본문 틀이 있으면 이 모듈은 채우지 않습니다.
<!-- @intent END -->

### 이 모듈 화면이 여는 자리 — 첨부 업로더 (7.2.0)

<!-- @intent START -->
페이지 등록·수정 화면(`admin_page_form`)의 첨부 업로더는 코어 확장점 `attachment_uploader` 의 기본 업로더(default)다. 업로더 플러그인이
`mode="replace"` 로 주입하면 이 자리의 업로더가 바뀐다. 계약 `uploader` 는 `context { owner: 'sirsoft-page', purpose: 'page_attachments' }`,
업로드 신호 `upload:page_attachments`(저장 버튼이 보내고 `_eventResult` 의 `failedCount` 로 저장을 멈춘다), 새 페이지는 임시 키(`fields.temp_key`)로
올리고 정렬 주소가 `null` 이다. 콜백은 `onUploadComplete`·`onReorder`·`onRemove`·`onUploadError` 로 기본 업로더와 같은 일을 한다.
계약과 플러그인 규약은 코어 문서 `docs/extension/attachment-uploader.md`.
<!-- @intent END -->

## 미들웨어

<!-- @generated:middleware START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
_등록하는 미들웨어가 없습니다._
<!-- @generated:middleware END -->

<!-- @intent START -->
없습니다. 이 모듈의 라우트는 코어가 제공하는 인증 미들웨어(`auth:sanctum` ·
`optional.sanctum`)와 요율 제한만 씁니다.

발행 상태·열람 권한 판정은 미들웨어가 아니라 **컨트롤러 안에서** 이루어집니다. 페이지 본문과
첨부 두 종류의 응답에 서로 다른 판정이 필요하고(첨부 미리보기는 서명 링크도 인정), 그 차이를
미들웨어 하나로 표현하면 어느 쪽이든 과하거나 모자라기 때문입니다. 그 대신 **경로마다 게이트를
재적용해야 한다**는 의무가 생깁니다.
<!-- @intent END -->

## 브로드캐스트 채널

<!-- @generated:channels START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
_등록하는 브로드캐스트 채널이 없습니다._
<!-- @generated:channels END -->

<!-- @intent START -->
없습니다. 페이지는 실시간 갱신이 필요한 콘텐츠가 아닙니다 — 발행 시점이 운영자의 조작이고,
방문자는 그 시점 이후의 접속에서 새 내용을 봅니다.

실시간이 필요한 화면이 생기면 이 모듈에 채널을 더하는 것이 아니라, `page.after_publish` 를
구독하는 쪽에서 자기 채널로 내보냅니다.
<!-- @intent END -->

## 스케줄

<!-- @generated:schedules START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 스케줄 | 주기 | 설명 |
|---|---|---|
| `prune-temp-attachments` | `0 0 * * *` | 임시 페이지 첨부 삭제 |
<!-- @generated:schedules END -->

<!-- @intent START -->
하나뿐입니다. `prune-temp-attachments` 는 **업로드했지만 페이지 저장까지 이어지지 않은 파일**을
정리합니다 — 편집 중 창을 닫은 세션의 부산물이라 운영 데이터가 아니며, 그래서 설정 토글 없이
상시 동작합니다(보존 기간은 커맨드 옵션). 편집기 본문에 올리고 저장하지 않은 본문 미디어
(`collection = content_media` 임시 행)도 같은 기준으로 함께 지웁니다 — 본문 미디어는 코어 골격의 정리
(`pruneStale`)가 행 디스크에서 지우고 행마다 `core.content_media.before_delete` 를 발화하며, 비워진 날짜
디렉터리(`content-media/Y/m/d`)도 그 디스크에서 지웁니다. 출력 건수는 둘을 합친 값입니다.

이미 페이지에 연결된 첨부는 이 스케줄의 대상이 아닙니다. 페이지를 지우면 그 첨부와 본문 미디어(버전이
참조해 남겨 둔 것 포함)는 삭제 흐름 안에서 함께 정리됩니다(파일은 커밋 뒤).
<!-- @intent END -->

## 알림 정의

<!-- @generated:notifications START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
_등록하는 알림 정의가 없습니다._
<!-- @generated:notifications END -->

<!-- @intent START -->
없습니다. 페이지 발행은 특정 수신자를 향한 사건이 아니라 사이트 전체에 대한 게시라, 누구에게
보내야 할지가 정해지지 않습니다.

약관 개정 안내처럼 발행을 계기로 알림을 보내야 한다면 `page.after_publish` 를 구독해 코어
`GenericNotification` 으로 발송하는 리스너를 **그 알림을 필요로 하는 확장 쪽에** 둡니다.
수신자 범위가 사이트마다 다르므로 이 모듈이 정할 수 없습니다.
<!-- @intent END -->

## 활동 로그 훅

> 이 확장이 코어 활동 로그(`activity_logs`)에 기록을 남기기 위해 구독하는 훅 11개입니다.
> 코어 `docs/backend/activity-log-hooks.md` 에 있던 목록을 이 확장 소유로 옮긴 것입니다 —
> 확장이 훅을 더할 때 코어 문서를 고쳐야 하던 역방향 의존을 없애기 위해서입니다. 코어 문서에는
> 총계와 이 문서로의 링크만 남습니다.

> 새 항목을 추가하면 코어 `lang/{ko,en}/activity_log.php` 의 action 라벨과 description 본문,
> 그리고 번들 일본어 팩까지 함께 정의해야 합니다 — **모듈 lang 파일에 넣으면 해석되지
> 않습니다.**

### 페이지 모듈 훅 (PageActivityLogListener)

**파일**: `modules/_bundled/sirsoft-page/src/Listeners/PageActivityLogListener.php`
**총 11훅**

> 이 표에 `before_*` 훅이 없는 것은 누락이 아닙니다. 수정 전 스냅샷은 이 리스너가
> `before_*` 훅으로 직접 잡지 않고 **Service 가 잡아 `after_*` 훅의 인자로 넘깁니다**
> (`ChangeDetector::detect($model, $snapshot)`). `before_*` 훅 자체는 발행되며 그 목록은
> 위 「발행 훅」 절에 있습니다.

#### Page (5훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-page.page.after_create` | `handlePageAfterCreate` | `page.create` | Admin | Page |
| `sirsoft-page.page.after_update` | `handlePageAfterUpdate` | `page.update` | Admin | Page |
| `sirsoft-page.page.after_delete` | `handlePageAfterDelete` | `page.delete` | Admin | Page |
| `sirsoft-page.page.after_publish` | `handlePageAfterPublish` | `page.publish` / `page.unpublish` | Admin | Page |
| `sirsoft-page.page.after_restore` | `handlePageAfterRestore` | `page.restore` | Admin | Page |

#### PageAttachment (2훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-page.attachment.after_upload` | `handleAttachmentAfterUpload` | `page_attachment.upload` | Admin | PageAttachment |
| `sirsoft-page.attachment.after_delete` | `handleAttachmentAfterDelete` | `page_attachment.delete` | Admin | PageAttachment |

#### PagePlacement — 화면 노출 (4훅, 1.4.0)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-page.placement.after_create` | `handlePlacementAfterCreate` | `page_placement.create` | Admin | PagePlacement |
| `sirsoft-page.placement.after_update` | `handlePlacementAfterUpdate` | `page_placement.update` | Admin | PagePlacement |
| `sirsoft-page.placement.after_delete` | `handlePlacementAfterDelete` | `page_placement.delete` | Admin | PagePlacement |
| `sirsoft-page.placement.after_reorder` | `handlePlacementAfterReorder` | `page_placement.reorder` | Admin | (없음 — 자리 키와 새 순서를 properties 에 싣는다) |

일괄 켜기·끄기·빼기와 페이지 수정 화면의 일괄 저장은 항목마다 위 훅을 발화하므로 로그도 항목마다 남습니다.
설명 문구는 페이지 제목과 자리 키를 함께 싣습니다(`화면 노출 설정 수정 (회사 소개, 자리: home_content_top)`).
