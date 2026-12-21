# Exhibitions API 레퍼런스

> **소유**: module `sirsoft-ecommerce` · **작성**: 사람이 작성(1.4.3 신규). `php artisan api:docgen --check` 로 라우트 대조, 예시 블록은 `--examples-only` 로만 보강한다.

---

## TL;DR (5초 요약)

```text
1. 기획전 = 머리 정보(제목·부제·기간·조회수) + 배너 + 운영자가 쌓는 구역 목록(본문·이미지·상품 묶음·쿠폰). 구역 위치는 공통 또는 탭 하나
2. 관리자: admin/exhibitions (목록·상세·등록·수정·삭제·이미지·일괄 노출·일괄 삭제), admin/exhibition-categories (분류 관리 창)
3. 사용자: exhibitions (목록·상세·탭 구역·더보기·style.css), exhibition-categories, exhibition-image/{hash}
4. 보이지 않는 기획전(예정·노출 끔·종료 후 숨김)은 공개 API 에서 404. 종료 표시로 남긴 기획전은 status=ended 로 보인다
5. 본문 구역의 <style> 은 저장 때 떼어 구역 안으로 가두고(class 접두사 gx-, 선택자 .gxs-{열쇠}), 같은 출처 style.css 로 낸다(페이지 안 <style> 없음 — CSP)
```

---

## 관리자 API

권한 키: `sirsoft-ecommerce.exhibitions.{read|create|update|delete}` (범위 권한 `owner_key = created_by`). 모든 응답은 `{success, message, data}` 이다.

### GET /api/modules/sirsoft-ecommerce/admin/exhibitions
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.exhibitions.index -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.exhibitions.index`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ExhibitionController@index`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.exhibitions.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| status | query | string | 아니오 | scheduled, ongoing, ended | 기간으로 계산한 상태 필터 |
| is_visible | query | string | 아니오 | 0, 1, true, false | 노출 여부 |
| exhibition_category_id | query | integer | 아니오 | — | 기획전 분류 |
| search | query | string | 아니오 | 최대 200자 | 검색어 (아래 `search_field` 칸에서 포함 검색) |
| search_field | query | string | 아니오 | all, title, slug | 검색 대상 — all(기본)은 제목·주소 이름 둘 다 |
| after_end | query | string | 아니오 | show_ended, hide | 종료 후 처리 |
| date_type | query | string | 아니오 | created_at, starts_at, ends_at | 기간 필터 기준 칸 (기본 created_at) |
| start_date | query | date | 아니오 | Y-m-d | 기간 시작일 — 사이트 시간대 하루 시작부터 |
| end_date | query | date | 아니오 | Y-m-d, start_date 이후 | 기간 종료일 — 사이트 시간대 하루 끝까지 |
| sort_by | query | string | 아니오 | created_at, starts_at, ends_at, view_count | 정렬 칸 (기본 created_at) |
| sort_order | query | string | 아니오 | asc, desc | 정렬 방향 (기본 desc) |
| per_page | query | integer | 아니오 | 1~100 | 쪽당 개수 (기본 20) |
| page | query | integer | 아니오 | 1 이상 | 쪽 번호 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.exhibition.list_validation_rules`).

**응답 필드** (`data` 내부)

| 필드 | 타입 | 설명 |
| --- | --- | --- |
| data[] | array | 행 — 아래 「기획전 행」 |
| abilities | object | `can_create`·`can_update`·`can_delete` |
| pagination | object | `current_page`·`last_page`·`per_page`·`total`·`from`·`to`·`has_more_pages` |

**기획전 행**: `id`, `slug`, `exhibition_category_id`, `category_name`, `title`(로케일 맵), `title_localized`, `subtitle`, `subtitle_localized`, `starts_at`·`ends_at`(사이트 시간대 `Y-m-d\TH:i` 또는 null), `starts_at_formatted`·`ends_at_formatted`, `after_end`(show_ended·hide), `after_end_label`, `is_visible`, `status`(scheduled·ongoing·ended), `status_label`, `view_count`, `sections_count`, `products_count`(상품 연결 줄 수), `thumbnail_url`, `images`(`thumbnail`·`banner_pc`·`banner_mobile` 이미지 객체 또는 null), `site_url`(사용자 화면 절대 주소 — 「주소 복사」), `created_at`, `abilities`(`can_update`·`can_delete`).

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 토큰 없음·만료 |
| 403 | Forbidden | `sirsoft-ecommerce.exhibitions.read` 없음 |
| 422 | Unprocessable Entity | 필터 값이 허용값 밖 |
| 500 | Internal Server Error | 처리 중 예기치 않은 예외가 난 경우 (`messages.exhibitions.fetch_failed` — 「기획전을 조회하지 못했습니다.」) |
<!-- @generated:end -->

**설명** 관리자 기획전 목록입니다. 상태는 저장하지 않고 기간과 지금 시각으로 계산합니다(예정 = 시작 전, 종료 = 종료일이 지남). 범위 권한이 「본인」이면 본인이 등록한 기획전만 보입니다. 기간 필터의 날짜는 목록이 등록일·시작/종료 일시를 그리는 사이트 시간대의 하루로 자릅니다(예: 사이트가 Asia/Seoul 이면 `start_date=2026-03-10` 은 2026-03-09 15:00 UTC 부터).

### POST /api/modules/sirsoft-ecommerce/admin/exhibitions
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.exhibitions.store -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.exhibitions.store`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ExhibitionController@store`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.exhibitions.create`

**요청 파라미터** (body, JSON)

| 이름 | 타입 | 필수 | 허용값·한도 | 용도 |
| --- | --- | --- | --- | --- |
| slug | string | 예 | `^[a-z0-9]+(?:-[a-z0-9]+)*$`, 최대 100, 중복 불가 | 사용자 주소 `{상점}/exhibition/{slug}` |
| exhibition_category_id | integer | 아니오 | 존재하는 기획전 분류 | 분류 |
| title | object | 예 | 사이트 기본 언어 필수, 최대 200자 | 제목(로케일 맵) |
| subtitle | object | 아니오 | 최대 200자 | 부제 한 줄 |
| starts_at / ends_at | string | 아니오 | 사이트 시간대 `Y-m-d\TH:i`, `ends_at` > `starts_at` | 기간(비우면 즉시·상시) |
| after_end | string | 예 | show_ended, hide | 종료 후 처리 |
| is_visible | boolean | 아니오 | — | 노출 |
| image_temp_key | string | 아니오 | UUID | 등록 화면에서 올린 이미지 묶음 |
| content_media_temp_key | string | 아니오 | UUID | 본문 미디어 임시 키 |
| tabs[] | array | 아니오 | 최대 20 | `{key, name}` — key 는 기존 탭 ID 또는 폼의 임시 열쇠, name 은 기본 언어 필수 |
| sections[] | array | 아니오 | 최대 40 (상품 묶음 30·본문 15·이미지 15·쿠폰 3) | 구역 — 배열 순서가 같은 위치 안의 순서 |
| sections[].key | string | 예 | 최대 40, 중복 불가 | 기존 구역은 그 ID(고침), 아니면 새 구역 |
| sections[].tab_key | string | 아니오 | `tabs[].key` 중 하나 | 위치(null = 공통) |
| sections[].type | string | 예 | content, image, products, coupons | 종류(기존 구역은 바꿀 수 없음) |
| sections[].title | object | 아니오 | 최대 100자 | 상품 묶음 제목(비우면 제목 줄 없음) |
| sections[].content | object | 아니오 | 로케일당 200KB, 스타일 50KB | 본문 구역 HTML(`<style>`·class 허용) |
| sections[].initial_count | integer | 아니오 | 0~200 | 상품 묶음 처음 보일 개수(0 = 전부, 기본 10) |
| sections[].product_ids[] | array | 아니오 | 묶음당 200, 기획전 전체 1,000, 묶음 안 중복 불가 | 상품(배열 순서가 진열 순서) |
| sections[].coupon_ids[] | array | 아니오 | 구역당 10, 다운로드·수동 발급 쿠폰만 | 쿠폰 |
| sections[].link_url | string | 아니오 | `/` 로 시작하는 사이트 주소 또는 http(s) | 이미지 구역 링크 |
| sections[].link_new_window | boolean | 아니오 | — | 새 창 |
| discount | object\|null | 아니오 | 권한 `exhibitions.discount` 가 있을 때만 반영(없으면 키 무시), null = 해제 | 기획전 할인 — `is_active`·`rates[]`·`period_mode`(follow·custom)·`starts_at`·`ends_at`·`conditions`·`exclusive`·`coupon_blocked`·`rounding` |
| discount.rates[] | array | 아니오 | 최대 20 — `grade_id`(null = 기본 줄)·`discount_type`(rate·fixed, 생략 시 rate)·`rate`(0~100) 또는 `amount`(1개당, 0 이상)·`max_discount_amount`(0 이상, 생략·null 이면 무제한) | 등급별 할인 표 — 줄마다 율·1개당 정액 혼합. 정액은 수량만큼 곱하고 줄 합계(옵션 단가 × 수량)를 넘으면 0원까지만, 최대 할인액은 이 할인으로 주문 한 건에서 받는 상한. 율 줄은 옛 모양 `{grade_id, rate}` 로 저장된다 |
| sections[].discount | object\|null | 아니오 | 상품 묶음만, `override` + discount 와 같은 모양 | 묶음 덮어쓰기 할인(null = 해제) |

> 확장 필터: `sirsoft-ecommerce.exhibition.store_validation_rules`(수정은 `update_validation_rules`). 종류에 맞지 않는 칸(예: 본문 구역의 `product_ids`)은 무시합니다.

**응답 필드** (`data` 내부) — 「기획전 상세」(아래 GET 상세와 같음) + `warnings`: null 또는 `{dropped_styles, message}`(정책으로 빠진 스타일 규칙·선언 수).

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 등록 권한 없음 |
| 422 | Unprocessable Entity | 키: `slug`(형식·중복), `ends_at`, `title`, `tabs`, `sections`(종류별 한도·전체 상품 1,000), `sections.N.tab_key`(없는 탭), `sections.N.type`(종류 변경), `sections.N.product_ids`(묶음 안 중복·200 초과), `sections.N.coupon_ids.M`(다운로드 쿠폰 아님), `sections.N.initial_count`, `sections.N.link_url`, `sections.N.image_pc`(이미지 구역 PC 이미지 없음), `sections.N.content.{로케일}`(크기) |
| 500 | Internal Server Error | 처리 중 예기치 않은 예외가 난 경우 (`messages.exhibitions.create_failed` — 「기획전을 등록하지 못했습니다.」) |
<!-- @generated:end -->

**설명** 저장은 한 트랜잭션입니다 — 탭을 만들고 고친 뒤 구역을 저장(새 탭 ID 로)하고, 구역의 상품·쿠폰을 갈아 끼우고, 보낸 목록에 없는 구역은 이미지 파일·연결까지 지운 다음 빠진 탭을 지웁니다. 본문 구역은 `<style>` 을 떼어 원문(`source_css`)으로 보관하고, 허용 규칙만 `.gxs-{열쇠}` 아래로 가둔 결과(`content_css`)를 따로 둡니다. `@import`·`@font-face`·`@keyframes`·id 선택자·`html`/`body`/`*` 만으로 된 선택자·`position: fixed`·`url()`·`expression()`·역슬래시·`z-index` 0~10 밖·허용 밖 속성은 버리고, `!important` 는 지웁니다. 스타일이 바뀌면 `style_version` 이 1 오릅니다.

### GET /api/modules/sirsoft-ecommerce/admin/exhibitions/{exhibition}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.exhibitions.show -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.exhibitions.show`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ExhibitionController@show`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.exhibitions.read`

**응답 필드** (`data` 내부) — 「기획전 행」 + 다음:

| 필드 | 설명 |
| --- | --- |
| tabs[] | `{key(문자열 ID), id, name(로케일 맵)}` 순서대로 |
| sections[] | `{key, id, tab_key, type, type_label, title, content, initial_count, link_url, link_new_window, product_ids[], products[], coupon_ids[], coupons[], images{section_pc, section_mobile}}` — 위치·순서대로. `content` 는 운영자가 쓴 모양(원문 `<style>` + 접두사 없는 class)으로 되살린 HTML, `products[]` 는 `{product_id, product_code, name, thumbnail_url, selling_price, sales_status, sales_status_label, display_status, is_listable}`, `coupons[]` 는 `{coupon_id, name, benefit_formatted, issue_status}` |

이미지 객체: `{id, hash, collection, original_filename, mime_type, size, download_url, preview_url, is_image}`.

**에러 응답** — 403(권한·범위 — 범위 밖은 `auth.scope_denied`), 404(없는 기획전).
<!-- @generated:end -->

### PUT /api/modules/sirsoft-ecommerce/admin/exhibitions/{exhibition}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.exhibitions.update -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.exhibitions.update`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ExhibitionController@update`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.exhibitions.update`

요청·응답은 등록과 같습니다(주소 이름 중복 검사에서 자신은 빠짐). `tabs`·`sections` 키를 둘 다 보내지 않으면 구성은 그대로 둡니다. 에러: 403(권한·범위 — 범위 밖은 `auth.scope_denied`)·404·422·500(`messages.exhibitions.update_failed` — 「기획전을 수정하지 못했습니다.」).
<!-- @generated:end -->

### DELETE /api/modules/sirsoft-ecommerce/admin/exhibitions/{exhibition}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.exhibitions.destroy -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.exhibitions.destroy`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ExhibitionController@destroy`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.exhibitions.delete`

이미지 파일·행 → 상품·쿠폰 연결 → 구역 → 탭 → 본문 미디어 → 본체 순으로 지웁니다. 응답 `data.id`. 에러: 403(권한·범위 — 범위 밖은 `auth.scope_denied`)·404·500(`messages.exhibitions.delete_failed` — 「기획전을 삭제하지 못했습니다.」).
<!-- @generated:end -->

### PATCH /api/modules/sirsoft-ecommerce/admin/exhibitions/bulk-visibility
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.exhibitions.bulk-visibility -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.exhibitions.bulk-visibility`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ExhibitionController@bulkUpdateVisibility`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.exhibitions.update`

**요청 본문**

| 이름 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- |
| ids | integer[] | 예 | 1~100개, 서로 다른 기획전 ID | 바꿀 기획전 |
| is_visible | boolean | 예 | true, false | 노출 켬/끔 |

> 확장이 규칙을 더할 수 있습니다 (`sirsoft-ecommerce.exhibition.bulk_visibility_validation_rules`).

**응답 필드** (`data` 내부)

| 필드 | 타입 | 설명 |
| --- | --- | --- |
| updated | integer | 실제로 값이 바뀐 기획전 수 (이미 같은 값이던 기획전은 세지 않는다) |

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | `sirsoft-ecommerce.exhibitions.update` 없음, 또는 고른 기획전 중 범위 권한 밖이 있음(전부 거부) (`auth.scope_denied`) |
| 422 | Unprocessable Entity | `ids` 비었음·100개 초과·없는 ID, `is_visible` 없음 |
| 500 | Internal Server Error | 처리 중 예기치 않은 예외가 난 경우 (`messages.exhibitions.bulk_visibility_failed` — 「기획전 노출 여부를 바꾸지 못했습니다.」) |
<!-- @generated:end -->

**설명** 목록에서 체크한 기획전의 노출을 한 번에 바꿉니다. 바뀐 기획전마다 활동 로그(`exhibition.bulk_update`)가 남고 사용자 기획전 화면·사이트맵 캐시가 비워집니다. 훅: `sirsoft-ecommerce.exhibition.before_bulk_update`(ids, 바꿀 칸)·`after_bulk_update`(바뀐 ids, 바꿀 칸, 이전 스냅샷).

### POST /api/modules/sirsoft-ecommerce/admin/exhibitions/bulk-delete
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.exhibitions.bulk-delete -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.exhibitions.bulk-delete`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ExhibitionController@bulkDestroy`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.exhibitions.delete`

**요청 본문**

| 이름 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- |
| ids | integer[] | 예 | 1~100개, 서로 다른 기획전 ID | 지울 기획전 |

> 확장이 규칙을 더할 수 있습니다 (`sirsoft-ecommerce.exhibition.bulk_delete_validation_rules`).

**응답 필드** (`data` 내부)

| 필드 | 타입 | 설명 |
| --- | --- | --- |
| deleted | integer | 지운 기획전 수 |

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | `sirsoft-ecommerce.exhibitions.delete` 없음, 또는 고른 기획전 중 범위 권한 밖이 있음(전부 거부) (`auth.scope_denied`) |
| 422 | Unprocessable Entity | `ids` 비었음·100개 초과·없는 ID (아무것도 지우지 않는다) |
| 500 | Internal Server Error | 처리 중 예기치 않은 예외가 난 경우 (`messages.exhibitions.bulk_delete_failed` — 「기획전을 삭제하지 못했습니다.」) |
<!-- @generated:end -->

**설명** 목록에서 체크한 기획전을 한 번에 지웁니다. 기획전마다 단건 삭제와 같은 정리(이미지 파일·행 → 상품·쿠폰 연결 → 구역 → 탭 → 본문 미디어 → 본체)를 한 트랜잭션 안에서 하므로 하나라도 실패하면 모두 되돌립니다. 기획전마다 활동 로그(`exhibition.bulk_delete`)가 남고 사용자 기획전 화면·사이트맵 캐시가 비워집니다. 훅: `sirsoft-ecommerce.exhibition.before_bulk_delete`(대상 컬렉션)·`after_bulk_delete`(지운 ids, 이전 스냅샷). 단건 삭제 훅(`before/after_delete`)은 내지 않습니다.

### POST /api/modules/sirsoft-ecommerce/admin/exhibitions/images
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.exhibitions.images.upload -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.exhibitions.images.upload`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ExhibitionController@uploadImage`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.exhibitions.create|sirsoft-ecommerce.exhibitions.update`(OR)

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| file | body(multipart) | file | 예 | jpeg·png·gif·webp, 10MB | 이미지 |
| collection | body | string | 예 | thumbnail, banner_pc, banner_mobile, section_pc, section_mobile | 자리(자리마다 1장 — 같은 자리의 앞 이미지는 지움) |
| exhibition_id | body | integer | 수정 화면 | 존재하는 기획전 | 기획전 |
| temp_key | body | string(UUID) | 등록 화면 | — | `image_temp_key` 로 저장 때 잇는다 |
| section_key | body | string | 이미지 구역 | `[A-Za-z0-9_-]`, 최대 40 | 구역 열쇠(기존 구역은 ID) |

응답(201): 이미지 객체 + `temp_key`·`section_key`. 에러: 403·422·500(`messages.exhibitions.image_upload_failed` — 「이미지를 올리지 못했습니다.」).
<!-- @generated:end -->

### DELETE /api/modules/sirsoft-ecommerce/admin/exhibitions/images/{id}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.exhibitions.images.delete -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.exhibitions.images.delete`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ExhibitionController@deleteImage`
- **인증/권한**: `auth:sanctum` + 등록 또는 수정 권한(OR)

파일과 행을 지웁니다. 에러: 404(없는 이미지).
<!-- @generated:end -->

### GET /api/modules/sirsoft-ecommerce/admin/exhibition-categories
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.exhibition-categories.index -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.exhibition-categories.index`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ExhibitionCategoryController@index`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.exhibitions.read`

응답 `data[]`: `{id, name(로케일 맵), name_localized, sort_order, is_active, exhibitions_count}` — 사용 끔 포함, 순서대로.
<!-- @generated:end -->

### POST /api/modules/sirsoft-ecommerce/admin/exhibition-categories
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.exhibition-categories.store -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.exhibition-categories.store`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ExhibitionCategoryController@store`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.exhibitions.update`

본문 `{name(기본 언어 필수, 최대 50자), is_active?}` — 맨 끝 순서로 추가. 응답(201) 분류 객체. 확장 필터 `sirsoft-ecommerce.exhibition_category.validation_rules`.
<!-- @generated:end -->

### PUT /api/modules/sirsoft-ecommerce/admin/exhibition-categories/order
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.exhibition-categories.reorder -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.exhibition-categories.reorder`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ExhibitionCategoryController@reorder`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.exhibitions.update`

본문 `{ids: [..]}` — 배열 순서가 탭 순서. 응답 `data[]` 저장 뒤 목록.
<!-- @generated:end -->

### PUT /api/modules/sirsoft-ecommerce/admin/exhibition-categories/{category}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.exhibition-categories.update -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.exhibition-categories.update`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ExhibitionCategoryController@update`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.exhibitions.update`

본문 `{name?, is_active?}`. 에러 404·422.
<!-- @generated:end -->

### DELETE /api/modules/sirsoft-ecommerce/admin/exhibition-categories/{category}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.exhibition-categories.destroy -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.exhibition-categories.destroy`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ExhibitionCategoryController@destroy`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.exhibitions.update`

그 분류의 기획전은 분류 없음(null)이 됩니다. 에러 404.
<!-- @generated:end -->

---

## 사용자 API

공개 라우트는 `optional.sanctum` + `permission:user,sirsoft-ecommerce.user-products.read` 이다.

### GET /api/modules/sirsoft-ecommerce/exhibition-categories
<!-- @generated:start:api.modules.sirsoft-ecommerce.exhibition-categories.index -->
- **라우트명**: `api.modules.sirsoft-ecommerce.exhibition-categories.index`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Public\ExhibitionController@categories`

사용 중인 분류만 순서대로. `data[]` 는 관리자 분류 객체와 같은 모양.
<!-- @generated:end -->

### GET /api/modules/sirsoft-ecommerce/exhibitions
<!-- @generated:start:api.modules.sirsoft-ecommerce.exhibitions.index -->
- **라우트명**: `api.modules.sirsoft-ecommerce.exhibitions.index`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Public\ExhibitionController@index`

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| category_id | query | integer | 아니오 | — | 기획전 분류 |
| page | query | integer | 아니오 | 1 이상 | 쪽 |
| per_page | query | integer | 아니오 | 1~50 | 쪽당 개수(기본 12) |

응답 `data.data[]` 카드: `{id, slug, title, subtitle, thumbnail_url, starts_at, ends_at(보는 사람 시간대 ISO), starts_on, ends_on(사이트 날짜), status, status_label, is_ended, view_count, preview_products[]}` — `preview_products` 는 공통 구역 → 첫 탭 구역 순으로 훑은 보이는 상품 앞 3개 `{id, product_code, name, thumbnail_url, selling_price, selling_price_formatted, sale_price, sale_price_formatted, is_phone_inquiry}`(`sale_price` 는 판매가 할인 후 1개 가격이고 할인이 없으면 판매가와 같다. 전화 문의 상품은 가격 칸이 모두 null). `data.pagination`. 순서: 진행 중(시작일 최근순) 먼저, 그 뒤 종료(종료일 최근순).

에러: 422(`category_id`·`page`·`per_page` 검증), 500(`messages.exhibitions.fetch_failed` — 「기획전을 조회하지 못했습니다.」).
<!-- @generated:end -->

### GET /api/modules/sirsoft-ecommerce/exhibitions/{slug}
<!-- @generated:start:api.modules.sirsoft-ecommerce.exhibitions.show -->
- **라우트명**: `api.modules.sirsoft-ecommerce.exhibitions.show`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Public\ExhibitionController@show`

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| tab | query | integer | 아니오 | — | 고른 탭(없거나 이 기획전의 탭이 아니면 첫 탭) |

응답 `data`: 카드 필드 + `discount_badge_rate`(이 기획전 할인 가운데 지금 보는 사람 등급에 걸리는 가장 큰 할인율(「등급가 보여주기」를 끄면 비회원 기준), 기간 밖·꺼진 할인 제외, 없으면 null — 머리 배지 「기획전 할인 최대 N%」 — 율 줄만 본다), `discount_badge_amount`·`discount_badge_amount_formatted`(같은 기준으로 정액 줄 가운데 가장 큰 1개당 금액, 없으면 null — 머리 배지 「기획전 할인 최대 N원」, 정액 할인 추가), `banner_pc_url`, `banner_mobile_url`(없으면 PC 배너), `stylesheet_url`(가둔 스타일이 있을 때만 — `…/style.css?v={style_version}&locale=`), `tabs[]{id, name}`, `active_tab_id`, `sections[]`(공통 구역), `tab_sections[]`(고른 탭의 구역), `nav{show, before_index, items[]{section_id, title}}`.

구역 모양 — 본문 `{id, type:'content', html, scope_class}` · 이미지 `{id, type:'image', image_pc_url, image_mobile_url, link_url, link_new_window}` · 상품 묶음 `{id, type:'products', title, initial_count, products_count, has_more, discount_rate, discount_amount, discount_amount_formatted, products[](상품 목록 카드 모양)}`(`discount_rate` — 그 묶음에 걸리는 기획전 할인율, 보는 사람 기준. 그 등급 줄이 1개당 정액이면 `discount_rate` 는 null 이고 `discount_amount`(_formatted)에 금액이 실린다. 구역 덮어쓰기 표가 있으면 그 표, 없으면 기획전 기본 표. 고른 표가 꺼졌거나 기간 밖이면 null — 묶음 제목 옆 할인 안내) · 쿠폰 `{id, type:'coupons', coupons[](쿠폰존 카드 모양, 회원은 is_downloaded)}`(대상 등급이 정해진 쿠폰은 그 등급 회원에게만 — 1.5.0). 보일 것이 없는 구역(상품 0, 받을 쿠폰 0, 빈 본문, PC 이미지 없음)은 빠집니다. 상품은 판매중지·숨김을 빼고 품절은 남깁니다.

이동 줄: 항목은 제목 있는 상품 묶음. 탭이 있으면 탭 구역 묶음이 항목이고 `before_index` 는 null, 탭이 없으면 공통 구역 묶음이 항목이고 `before_index` 는 제목 있는 첫 묶음의 순번. 항목이 1개 이하이고 탭이 없으면 `show` 는 false.

이 호출이 조회수를 올립니다(같은 방문자 — 회원 ID, 비회원은 IP — 24시간에 한 번, 검색 봇 제외, 수정 시각 불변). 에러: 404(보이지 않는 기획전).
<!-- @generated:end -->

### GET /api/modules/sirsoft-ecommerce/exhibitions/{slug}/tabs/{tab}/sections
<!-- @generated:start:api.modules.sirsoft-ecommerce.exhibitions.tab-sections -->
- **라우트명**: `api.modules.sirsoft-ecommerce.exhibitions.tab-sections`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Public\ExhibitionController@tabSections`

응답 `data{active_tab_id, tab_sections[], nav}`. 조회수를 올리지 않습니다. 에러 404(보이지 않는 기획전·이 기획전의 탭이 아님).
<!-- @generated:end -->

### GET /api/modules/sirsoft-ecommerce/exhibitions/{slug}/sections/{section}/products
<!-- @generated:start:api.modules.sirsoft-ecommerce.exhibitions.section-products -->
- **라우트명**: `api.modules.sirsoft-ecommerce.exhibitions.section-products`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Public\ExhibitionController@sectionProducts`

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| offset | query | integer | 아니오 | 0~1000 | 건너뛸 수 |
| limit | query | integer | 아니오 | 1~60 | 가져올 수(기본 20) |

응답 `data{products[], has_more, products_count}`. 에러 404(다른 기획전의 구역·상품 묶음 아님), 422(limit 초과).
<!-- @generated:end -->

### GET /api/modules/sirsoft-ecommerce/exhibitions/{slug}/style.css
<!-- @generated:start:api.modules.sirsoft-ecommerce.exhibitions.stylesheet -->
- **라우트명**: `api.modules.sirsoft-ecommerce.exhibitions.stylesheet` (확장자 없는 `…/style` 은 `.extensionless`)
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Public\ExhibitionController@stylesheet`

| 이름 | 위치 | 타입 | 필수 | 용도 |
| --- | --- | --- | --- | --- |
| locale | query | string | 아니오 | 그 로케일의 가둔 스타일(없으면 기본 언어 순서로 대체) |
| v | query | integer | 아니오 | 판 번호 — 있으면 1년 immutable 캐시 |

`Content-Type: text/css; charset=utf-8`, `X-Content-Type-Options: nosniff`. 모든 본문 구역의 가둔 스타일을 이어 붙이고, 구역 감싸개마다 `position:relative;overflow:hidden` 을 앞에 둡니다. 스타일이 없으면 빈 본문 200. 조회수를 올리지 않습니다. 에러 404.
<!-- @generated:end -->

### GET /api/modules/sirsoft-ecommerce/exhibition-image/{hash}
<!-- @generated:start:api.modules.sirsoft-ecommerce.exhibition-image.download -->
- **라우트명**: `api.modules.sirsoft-ecommerce.exhibition-image.download`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Public\ExhibitionImageController@download`

분류 이미지와 같은 해시 주소 공개 서빙입니다(`?size=`·`?w=` 썸네일, 304·ETag). 에러 404(`messages.exhibitions.image_not_found`), 500(파일 서빙 중 예외 — 같은 메시지 키 `messages.exhibitions.image_not_found` 로 500 을 낸다).
<!-- @generated:end -->

---

## 확장 대비 — 진행 중 기획전 조회

`ExhibitionService::ongoingFor(array $productIds)` 는 상품마다 그 상품이 들어 있는, 노출이 켜진 진행 중 기획전 ID 목록을 돌려줍니다(종료 표시로 남은 기획전은 포함하지 않음). 기획전 할인을 붙일 때 쓰도록 둔 것이며 1.4.3 에는 호출처가 없습니다.
