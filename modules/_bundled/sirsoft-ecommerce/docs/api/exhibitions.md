# Exhibitions API 레퍼런스

> **소유**: module `sirsoft-ecommerce` · **작성**: 사람이 쓴 서술(1.4.3 신규)에 `php artisan api:docgen` 생성 블록(실측 기반)을 더했습니다. @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 기획전 = 머리 정보(제목·부제·기간·조회수) + 배너 + 운영자가 쌓는 구역 목록(본문·이미지·상품 묶음·쿠폰). 구역 위치는 공통 또는 탭 하나
2. 관리자: admin/exhibitions (목록·상세·등록·수정·삭제·이미지·일괄 노출·일괄 삭제). 분류 관리 창(admin/exhibition-categories)은 exhibition-categories.md
3. 사용자: exhibitions (목록·상세·탭 구역·더보기·style.css). 공개 분류 목록은 exhibition-categories.md, 이미지 주소(exhibition-image/{hash})는 exhibition-image.md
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
| abilities | object | `can_create`·`can_update`·`can_delete`·`can_edit_discount`(기획전 할인 편집 권한) |
| pagination | object | `current_page`·`last_page`·`per_page`·`total`·`from`·`to`·`has_more_pages` |

**기획전 행**: `id`, `slug`, `exhibition_category_id`, `category_name`, `title`(로케일 맵), `title_localized`, `subtitle`, `subtitle_localized`, `starts_at`·`ends_at`(사이트 시간대 `Y-m-d\TH:i` 또는 null), `starts_at_formatted`·`ends_at_formatted`, `after_end`(show_ended·hide), `after_end_label`, `is_visible`, `status`(scheduled·ongoing·ended), `status_label`, `view_count`, `sections_count`, `products_count`(상품 연결 줄 수), `thumbnail_url`, `images`(`thumbnail`·`banner_pc`·`banner_mobile` 이미지 객체 또는 null), `site_url`(사용자 화면 절대 주소 — 「주소 복사」), `created_at`, `abilities`(`can_update`·`can_delete`·`can_edit_discount`).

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
| zero_price_check | boolean | 아니오 | — | 판매 금액 0 확인 — `true` 를 보내면 저장 전에 판매 금액이 0 이 되는 상품을 찾아, 있으면 저장하지 않고 409 와 `errors.zero_price` 로 답한다. 확인을 받은 뒤에는 이 값 없이 다시 보내 저장한다. 보내지 않으면 확인 없이 저장한다 |
| starts_at | date | 아니오 | — | starts 일시 |
| ends_at | date | 아니오 | — | ends 일시 |
| tabs | array | 아니오 | — | 탭 목록 `[{key, name}]` — key 는 기존 탭 ID 또는 폼 임시 열쇠(최대 40자, 중복 불가), name 은 기본 언어 필수(50자). `tabs`·`sections` 를 둘 다 빼면 구성 유지 |
| sections | array | 아니오 | — | 구역 목록 `[{key, tab_key, type, …}]` — 배열 순서가 같은 위치 안의 순서, 종류별 한도 상품 묶음 30·본문 15·이미지 15·쿠폰 3 |
| discount.override | boolean | 아니오 | — | 묶음 덮어쓰기 여부 — `sections[].discount` 에서만 의미(true 일 때만 묶음 할인 저장), 기획전 기본 할인에서는 무시 |
| discount.is_active | boolean | 아니오 | — | 활성 여부 (true 활성 / false 비활성) |
| discount.rates | array | 아니오 | — | 등급별 할인 표 `[{grade_id, discount_type, rate·amount, max_discount_amount}]` — `grade_id` null = 기본 줄, 줄마다 율(0~100)·1개당 정액 혼합 |
| discount.period_mode | string | 아니오 | — | 할인 기간 방식 (`follow`=기획전 기간을 따름(기본), `custom`=`starts_at`·`ends_at` 직접 지정·필수) |
| discount.starts_at | date | 아니오 | — | starts 일시 |
| discount.ends_at | date | 아니오 | — | ends 일시 |
| discount.exclusive | boolean | 아니오 | — | 타임세일과 중복 불가 — true 면 타임세일과 함께 적용하지 않고 고객에게 유리한 쪽 하나만 쓴다. 회원등급 할인과는 함께 적용된다(등급 규칙이 「중복 불가」면 그쪽이 배제) (기본 true) |
| discount.coupon_blocked | boolean | 아니오 | — | 쿠폰 사용 제한 — true 면 이 할인이 적용된 줄에는 쿠폰을 쓸 수 없음 (기본 false) |
| discount.rounding | array | 아니오 | — | 통화별 끝자리 규칙 `{통화: {unit, method}}` — method 는 `floor`·`round`·`ceil`, 기준 통화 항목만 읽고 없으면 통화 설정의 끝자리 규칙 |
| discount.conditions | array | 아니오 | — | 공통 할인 조건 (대상·제외·시기·주문 맥락) — 비우면 조건 없음 |
| discount.conditions.targets | array | 아니오 | — | 적용 대상 `{product_ids, category_ids, exhibition_ids, brand_ids, label_ids}` — 모두 비면 전체 상품, 여러 종류는 OR(분류는 하위 분류 포함) |
| discount.conditions.targets.product_ids | array | 아니오 | — | product 식별자 배열 |
| discount.conditions.targets.category_ids | array | 아니오 | — | category 식별자 배열 |
| discount.conditions.targets.exhibition_ids | array | 아니오 | — | exhibition 식별자 배열 |
| discount.conditions.targets.brand_ids | array | 아니오 | — | brand 식별자 배열 |
| discount.conditions.targets.label_ids | array | 아니오 | — | label 식별자 배열 |
| discount.conditions.excludes | array | 아니오 | — | 제외 대상 `{product_ids, category_ids, brand_ids}` — 적용 대상에서 뺌 |
| discount.conditions.excludes.product_ids | array | 아니오 | — | product 식별자 배열 |
| discount.conditions.excludes.category_ids | array | 아니오 | — | category 식별자 배열 |
| discount.conditions.excludes.brand_ids | array | 아니오 | — | brand 식별자 배열 |
| discount.conditions.exclude_already_discounted | boolean | 아니오 | — | 이미 할인 중인 상품(정가 > 판매가) 제외 |
| discount.conditions.period | array | 아니오 | — | 조건 적용 기간 `{from, to}` (`to` ≥ `from`, 비운 끝은 무제한) |
| discount.conditions.period.from | date | 아니오 | — | 조회 시작 값 (기간/범위 하한) |
| discount.conditions.period.to | date | 아니오 | — | 조회 종료 값 (기간/범위 상한) |
| discount.conditions.recurrence | array | 아니오 | — | 반복 `{type, days}` — 지정한 날짜·요일에만 적용 |
| discount.conditions.recurrence.type | string | 아니오 | — | 반복 방식 (`none`=반복 없음(기본), `monthly_days`=매월 지정일, `weekdays`=지정 요일) |
| discount.conditions.recurrence.days | array | 아니오 | — | 반복 날짜 — `monthly_days` 면 일(1~31), `weekdays` 면 ISO 요일(1=월~7=일) |
| discount.conditions.time_window | array | 아니오 | — | 하루 중 적용 시간대 `{from, to}` (`H:i`, 사이트 시간대 — `from` > `to` 면 자정을 넘는 구간) |
| discount.conditions.time_window.from | date | 아니오 | — | 조회 시작 값 (기간/범위 하한) |
| discount.conditions.time_window.to | date | 아니오 | — | 조회 종료 값 (기간/범위 상한) |
| discount.conditions.birthday_month | boolean | 아니오 | — | 생일 달 회원만 적용 (비회원·생일 미등록 회원 제외) |
| discount.conditions.min_amount | number | 아니오 | — | 최소 주문 금액 — 이 할인 대상 줄의 판매가 할인 전 소계 합 기준, 0 = 제한 없음 |
| discount.conditions.min_quantity | integer | 아니오 | — | 최소 주문 수량 — 이 할인 대상 줄의 수량 합 기준, 0 = 제한 없음 |
| discount.conditions.max_discount_per_order | number | 아니오 | — | 주문당 최대 할인 금액 — 넘으면 줄별 할인액 비율로 줄임, 0·비움 = 무제한 |
| discount.conditions.max_discount_per_member_month | number | 아니오 | — | 회원 월 최대 할인 금액 — 같은 회원이 한 달(사이트 시간대)에 이 할인으로 받는 총액 상한 |
| discount.conditions.payment_methods | array | 아니오 | — | 결제수단 ID 목록 — 비우면 무관, 결제수단을 고르기 전(목록 가격)에는 불충족 |
| discount.conditions.shipping_countries | array | 아니오 | — | 배송 국가 ISO 2자리 코드 목록 — 비우면 무관 |
| discount.conditions.devices | array | 아니오 | — | 기기 (`desktop`·`mobile`·`tablet`) — 비우면 무관 |

> 확장 필터: `sirsoft-ecommerce.exhibition.store_validation_rules`(수정은 `update_validation_rules`). 종류에 맞지 않는 칸(예: 본문 구역의 `product_ids`)은 무시합니다.

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/exhibitions HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "slug": "example-key",
    "exhibition_category_id": 1,
    "title": [
        "예시 제목"
    ],
    "subtitle": [
        "예시 제목"
    ],
    "starts_at": "2026-01-01",
    "ends_at": "2026-01-01",
    "after_end": "예시값",
    "is_visible": true,
    "image_temp_key": "예시값",
    "content_media_temp_key": "예시 내용입니다.",
    "tabs": [
        "예시값"
    ],
    "sections": [
        "예시값"
    ],
    "discount": [
        "예시값"
    ],
    "discount.override": true,
    "discount.is_active": true,
    "discount.rates": [
        "예시값"
    ],
    "discount.period_mode": "예시값",
    "discount.starts_at": "2026-01-01",
    "discount.ends_at": "2026-01-01",
    "discount.exclusive": true,
    "discount.coupon_blocked": true,
    "discount.rounding": [
        "예시값"
    ],
    "discount.conditions": [
        "예시값"
    ],
    "discount.conditions.targets": [
        "예시값"
    ],
    "discount.conditions.targets.product_ids": [
        "예시값"
    ],
    "discount.conditions.targets.category_ids": [
        "예시값"
    ],
    "discount.conditions.targets.exhibition_ids": [
        "예시값"
    ],
    "discount.conditions.targets.brand_ids": [
        "예시값"
    ],
    "discount.conditions.targets.label_ids": [
        "예시값"
    ],
    "discount.conditions.excludes": [
        "예시값"
    ],
    "discount.conditions.excludes.product_ids": [
        "예시값"
    ],
    "discount.conditions.excludes.category_ids": [
        "예시값"
    ],
    "discount.conditions.excludes.brand_ids": [
        "예시값"
    ],
    "discount.conditions.exclude_already_discounted": true,
    "discount.conditions.period": [
        "예시값"
    ],
    "discount.conditions.period.from": "2026-01-01",
    "discount.conditions.period.to": "2026-01-01",
    "discount.conditions.recurrence": [
        "예시값"
    ],
    "discount.conditions.recurrence.type": "예시값",
    "discount.conditions.recurrence.days": [
        "예시값"
    ],
    "discount.conditions.time_window": [
        "예시값"
    ],
    "discount.conditions.time_window.from": "2026-01-01",
    "discount.conditions.time_window.to": "2026-01-01",
    "discount.conditions.birthday_month": true,
    "discount.conditions.min_amount": 1,
    "discount.conditions.min_quantity": 1,
    "discount.conditions.max_discount_per_order": 1,
    "discount.conditions.max_discount_per_member_month": 1,
    "discount.conditions.payment_methods": [
        "예시값"
    ],
    "discount.conditions.shipping_countries": [
        "KR"
    ],
    "discount.conditions.devices": [
        "예시값"
    ]
}
```

**응답 필드** (`data` 내부) — 「기획전 상세」(아래 GET 상세와 같음) + `warnings`: null 또는 `{dropped_styles, message}`(정책으로 빠진 스타일 규칙·선언 수).

**응답 예시**

```http
HTTP/1.1 201
```

```json
{
    "success": true,
    "message": "기획전이 등록되었습니다.",
    "data": {
        "id": 15,
        "slug": "summer-sale",
        "exhibition_category_id": 2,
        "category_name": "시즌 기획",
        "title": {
            "ko": "여름 시즌 기획전"
        },
        "title_localized": "여름 시즌 기획전",
        "starts_at": "2026-07-01T00:00",
        "ends_at": "2026-07-31T23:59",
        "after_end": "show_ended",
        "is_visible": true,
        "status": "scheduled",
        "status_label": "예정",
        "sections_count": 2,
        "products_count": 1,
        "site_url": "https://example.com/shop/exhibition/summer-sale",
        "tabs": [
            {
                "key": "7",
                "id": 7,
                "name": {
                    "ko": "상의"
                }
            }
        ],
        "sections": [
            {
                "key": "101",
                "id": 101,
                "tab_key": null,
                "type": "content",
                "...": "(구역 키 생략 — 상세와 같은 모양)"
            },
            {
                "key": "102",
                "id": 102,
                "tab_key": "7",
                "type": "products",
                "...": "(구역 키 생략 — 상세와 같은 모양)"
            }
        ],
        "discount": {
            "override": false,
            "is_active": true,
            "rates": [
                {
                    "grade_id": null,
                    "rate": 10
                }
            ],
            "period_mode": "follow",
            "starts_at": null,
            "ends_at": null,
            "conditions": null,
            "exclusive": true,
            "coupon_blocked": false,
            "rounding": null
        },
        "can_edit_discount": true,
        "abilities": {
            "can_update": true,
            "can_delete": true,
            "can_edit_discount": true
        },
        "...": "(images·subtitle·*_formatted 등 상세와 같은 나머지 키 생략)",
        "warnings": {
            "dropped_styles": 2,
            "message": "스타일 2개가 정책에 따라 빠졌습니다."
        }
    }
}
```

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

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| exhibition | path | integer | 예 | — | 대상 exhibition의 식별자 |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/exhibitions/{exhibition} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부) — 「기획전 행」 + 다음:

| 필드 | 설명 |
| --- | --- |
| tabs[] | `{key(문자열 ID), id, name(로케일 맵)}` 순서대로 |
| sections[] | `{key, id, tab_key, type, type_label, title, content, initial_count, link_url, link_new_window, product_ids[], products[], coupon_ids[], coupons[], images{section_pc, section_mobile}}` — 위치·순서대로. `content` 는 운영자가 쓴 모양(원문 `<style>` + 접두사 없는 class)으로 되살린 HTML, `products[]` 는 `{product_id, product_code, name, thumbnail_url, selling_price, sales_status, sales_status_label, display_status, is_listable}`, `coupons[]` 는 `{coupon_id, name, benefit_formatted, target_type, issue_status}` |

이미지 객체: `{id, hash, collection, original_filename, mime_type, size, download_url, preview_url, is_image}`.

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "기획전을 조회했습니다.",
    "data": {
        "id": 15,
        "slug": "summer-sale",
        "exhibition_category_id": 2,
        "category_name": "시즌 기획",
        "title": {
            "ko": "여름 시즌 기획전"
        },
        "title_localized": "여름 시즌 기획전",
        "subtitle": {
            "ko": "시원한 여름 준비"
        },
        "subtitle_localized": "시원한 여름 준비",
        "starts_at": "2026-07-01T00:00",
        "ends_at": "2026-07-31T23:59",
        "starts_at_formatted": "2026-07-01 00:00:00",
        "ends_at_formatted": "2026-07-31 23:59:00",
        "after_end": "show_ended",
        "after_end_label": "「종료」 표시로 남김",
        "is_visible": true,
        "status": "scheduled",
        "status_label": "예정",
        "view_count": 0,
        "sections_count": 2,
        "products_count": 1,
        "thumbnail_url": "/api/modules/sirsoft-ecommerce/exhibition-image/3fa9c2d17be0",
        "images": {
            "thumbnail": {
                "id": 41,
                "hash": "3fa9c2d17be0",
                "collection": "thumbnail",
                "original_filename": "summer-thumb.jpg",
                "mime_type": "image/jpeg",
                "size": 184220,
                "download_url": "/api/modules/sirsoft-ecommerce/exhibition-image/3fa9c2d17be0",
                "preview_url": "/api/modules/sirsoft-ecommerce/exhibition-image/3fa9c2d17be0",
                "is_image": true
            },
            "banner_pc": {
                "id": 42,
                "hash": "8b1e04c6a95d",
                "collection": "banner_pc",
                "original_filename": "summer-banner.jpg",
                "mime_type": "image/jpeg",
                "size": 402113,
                "download_url": "/api/modules/sirsoft-ecommerce/exhibition-image/8b1e04c6a95d",
                "preview_url": "/api/modules/sirsoft-ecommerce/exhibition-image/8b1e04c6a95d",
                "is_image": true
            },
            "banner_mobile": null
        },
        "site_url": "https://example.com/shop/exhibition/summer-sale",
        "created_at": "2026-06-20 14:05:11",
        "tabs": [
            {
                "key": "7",
                "id": 7,
                "name": {
                    "ko": "상의"
                }
            }
        ],
        "sections": [
            {
                "key": "101",
                "id": 101,
                "tab_key": null,
                "type": "content",
                "type_label": "본문",
                "title": null,
                "content": {
                    "ko": "<style>.intro{color:#1d4ed8}</style><p class=\"intro\">여름 한정 특가를 만나 보세요.</p>"
                },
                "initial_count": 10,
                "link_url": null,
                "link_new_window": false,
                "discount": null,
                "product_ids": [],
                "products": [],
                "coupon_ids": [],
                "coupons": [],
                "images": {
                    "section_pc": null,
                    "section_mobile": null
                }
            },
            {
                "key": "102",
                "id": 102,
                "tab_key": "7",
                "type": "products",
                "type_label": "상품 묶음",
                "title": {
                    "ko": "추천 상품"
                },
                "content": null,
                "initial_count": 10,
                "link_url": null,
                "link_new_window": false,
                "discount": null,
                "product_ids": [
                    286
                ],
                "products": [
                    {
                        "product_id": 286,
                        "product_code": "D9G6J06TAYOPMG3F",
                        "name": "린넨 반팔 셔츠",
                        "thumbnail_url": null,
                        "selling_price": "20000.00",
                        "sales_status": "on_sale",
                        "sales_status_label": "판매중",
                        "display_status": "visible",
                        "is_listable": true
                    }
                ],
                "coupon_ids": [],
                "coupons": [],
                "images": {
                    "section_pc": null,
                    "section_mobile": null
                }
            }
        ],
        "discount": {
            "override": false,
            "is_active": true,
            "rates": [
                {
                    "grade_id": null,
                    "rate": 10
                }
            ],
            "period_mode": "follow",
            "starts_at": null,
            "ends_at": null,
            "conditions": null,
            "exclusive": true,
            "coupon_blocked": false,
            "rounding": null
        },
        "can_edit_discount": true,
        "abilities": {
            "can_update": true,
            "can_delete": true,
            "can_edit_discount": true
        }
    }
}
```

**에러 응답** — 403(권한·범위 — 범위 밖은 `auth.scope_denied`), 404(없는 기획전).



<!-- @generated:end -->

### PUT /api/modules/sirsoft-ecommerce/admin/exhibitions/{exhibition}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.exhibitions.update -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.exhibitions.update`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ExhibitionController@update`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.exhibitions.update`

요청·응답은 등록과 같습니다(주소 이름 중복 검사에서 자신은 빠짐). `tabs`·`sections` 키를 둘 다 보내지 않으면 구성은 그대로 둡니다. 에러: 403(권한·범위 — 범위 밖은 `auth.scope_denied`)·404·422·500(`messages.exhibitions.update_failed` — 「기획전을 수정하지 못했습니다.」).

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| exhibition | path | integer | 예 | — | 대상 exhibition의 식별자 |
| slug | body | string | 예 | max 100 | URL 친화 식별자 (slug) |
| exhibition_category_id | body | integer | 아니오 | — | exhibition category 식별자 |
| title | body | array | 예 | — | 제목 |
| subtitle | body | array | 아니오 | — | 부제 한 줄 (로케일 맵, 최대 200자) |
| starts_at | body | date | 아니오 | — | starts 일시 |
| ends_at | body | date | 아니오 | — | ends 일시 |
| after_end | body | string | 예 | — | 종료 후 처리 (`show_ended`=「종료」 표시로 남김, `hide`=숨김 — 목록 제외·상세 404) |
| is_visible | body | boolean | 아니오 | — | visible 여부 |
| image_temp_key | body | string | 아니오 | — | 폼에서 미리 올린 이미지 묶음의 임시 키(UUID) — 저장 때 이 기획전에 연결 |
| content_media_temp_key | body | string | 아니오 | — | 본문 구역에 올린 미디어의 임시 키(UUID) — 저장 때 이 기획전에 연결 |
| tabs | body | array | 아니오 | max 20 | 탭 목록 `[{key, name}]` — key 는 기존 탭 ID 또는 폼 임시 열쇠(최대 40자, 중복 불가), name 은 기본 언어 필수(50자). `tabs`·`sections` 를 둘 다 빼면 구성 유지 |
| sections | body | array | 아니오 | max 40 | 구역 목록 `[{key, tab_key, type, …}]` — 배열 순서가 같은 위치 안의 순서, 종류별 한도 상품 묶음 30·본문 15·이미지 15·쿠폰 3 |
| discount | body | array | 아니오 | — | 기획전 할인 `{is_active, rates[], period_mode, starts_at, ends_at, conditions, exclusive, coupon_blocked, rounding}` — 권한 `exhibitions.discount` 가 있을 때만 반영, null = 해제 |
| discount.override | body | boolean | 아니오 | — | 묶음 덮어쓰기 여부 — `sections[].discount` 에서만 의미(true 일 때만 묶음 할인 저장), 기획전 기본 할인에서는 무시 |
| discount.is_active | body | boolean | 아니오 | — | 활성 여부 (true 활성 / false 비활성) |
| discount.rates | body | array | 아니오 | max 20 | 등급별 할인 표 `[{grade_id, discount_type, rate·amount, max_discount_amount}]` — `grade_id` null = 기본 줄, 줄마다 율(0~100)·1개당 정액 혼합 |
| discount.period_mode | body | string | 아니오 | — | 할인 기간 방식 (`follow`=기획전 기간을 따름(기본), `custom`=`starts_at`·`ends_at` 직접 지정·필수) |
| discount.starts_at | body | date | 아니오 | — | starts 일시 |
| discount.ends_at | body | date | 아니오 | — | ends 일시 |
| discount.exclusive | body | boolean | 아니오 | — | 타임세일과 중복 불가 — true 면 타임세일과 함께 적용하지 않고 고객에게 유리한 쪽 하나만 쓴다. 회원등급 할인과는 함께 적용된다(등급 규칙이 「중복 불가」면 그쪽이 배제) (기본 true) |
| discount.coupon_blocked | body | boolean | 아니오 | — | 쿠폰 사용 제한 — true 면 이 할인이 적용된 줄에는 쿠폰을 쓸 수 없음 (기본 false) |
| discount.rounding | body | array | 아니오 | — | 통화별 끝자리 규칙 `{통화: {unit, method}}` — method 는 `floor`·`round`·`ceil`, 기준 통화 항목만 읽고 없으면 통화 설정의 끝자리 규칙 |
| discount.conditions | body | array | 아니오 | — | 공통 할인 조건 (대상·제외·시기·주문 맥락) — 비우면 조건 없음 |
| discount.conditions.targets | body | array | 아니오 | — | 적용 대상 `{product_ids, category_ids, exhibition_ids, brand_ids, label_ids}` — 모두 비면 전체 상품, 여러 종류는 OR(분류는 하위 분류 포함) |
| discount.conditions.targets.product_ids | body | array | 아니오 | max 500 | product 식별자 배열 |
| discount.conditions.targets.category_ids | body | array | 아니오 | max 500 | category 식별자 배열 |
| discount.conditions.targets.exhibition_ids | body | array | 아니오 | max 500 | exhibition 식별자 배열 |
| discount.conditions.targets.brand_ids | body | array | 아니오 | max 500 | brand 식별자 배열 |
| discount.conditions.targets.label_ids | body | array | 아니오 | max 500 | label 식별자 배열 |
| discount.conditions.excludes | body | array | 아니오 | — | 제외 대상 `{product_ids, category_ids, brand_ids}` — 적용 대상에서 뺌 |
| discount.conditions.excludes.product_ids | body | array | 아니오 | max 500 | product 식별자 배열 |
| discount.conditions.excludes.category_ids | body | array | 아니오 | max 500 | category 식별자 배열 |
| discount.conditions.excludes.brand_ids | body | array | 아니오 | max 500 | brand 식별자 배열 |
| discount.conditions.exclude_already_discounted | body | boolean | 아니오 | — | 이미 할인 중인 상품(정가 > 판매가) 제외 |
| discount.conditions.period | body | array | 아니오 | — | 조건 적용 기간 `{from, to}` (`to` ≥ `from`, 비운 끝은 무제한) |
| discount.conditions.period.from | body | date | 아니오 | — | 조회 시작 값 (기간/범위 하한) |
| discount.conditions.period.to | body | date | 아니오 | — | 조회 종료 값 (기간/범위 상한) |
| discount.conditions.recurrence | body | array | 아니오 | — | 반복 `{type, days}` — 지정한 날짜·요일에만 적용 |
| discount.conditions.recurrence.type | body | string | 아니오 | — | 반복 방식 (`none`=반복 없음(기본), `monthly_days`=매월 지정일, `weekdays`=지정 요일) |
| discount.conditions.recurrence.days | body | array | 아니오 | max 31 | 반복 날짜 — `monthly_days` 면 일(1~31), `weekdays` 면 ISO 요일(1=월~7=일) |
| discount.conditions.time_window | body | array | 아니오 | — | 하루 중 적용 시간대 `{from, to}` (`H:i`, 사이트 시간대 — `from` > `to` 면 자정을 넘는 구간) |
| discount.conditions.time_window.from | body | date | 아니오 | — | 조회 시작 값 (기간/범위 하한) |
| discount.conditions.time_window.to | body | date | 아니오 | — | 조회 종료 값 (기간/범위 상한) |
| discount.conditions.birthday_month | body | boolean | 아니오 | — | 생일 달 회원만 적용 (비회원·생일 미등록 회원 제외) |
| discount.conditions.min_amount | body | number | 아니오 | min 0, max 999999999 | 최소 주문 금액 — 이 할인 대상 줄의 판매가 할인 전 소계 합 기준, 0 = 제한 없음 |
| discount.conditions.min_quantity | body | integer | 아니오 | min 0, max 100000 | 최소 주문 수량 — 이 할인 대상 줄의 수량 합 기준, 0 = 제한 없음 |
| discount.conditions.max_discount_per_order | body | number | 아니오 | min 0, max 999999999 | 주문당 최대 할인 금액 — 넘으면 줄별 할인액 비율로 줄임, 0·비움 = 무제한 |
| discount.conditions.max_discount_per_member_month | body | number | 아니오 | min 0, max 999999999 | 회원 월 최대 할인 금액 — 같은 회원이 한 달(사이트 시간대)에 이 할인으로 받는 총액 상한 |
| discount.conditions.payment_methods | body | array | 아니오 | max 50 | 결제수단 ID 목록 — 비우면 무관, 결제수단을 고르기 전(목록 가격)에는 불충족 |
| discount.conditions.shipping_countries | body | array | 아니오 | max 300 | 배송 국가 ISO 2자리 코드 목록 — 비우면 무관 |
| discount.conditions.devices | body | array | 아니오 | max 3 | 기기 (`desktop`·`mobile`·`tablet`) — 비우면 무관 |

**요청 예시**

```http
PUT /api/modules/sirsoft-ecommerce/admin/exhibitions/{exhibition} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "slug": "example-key",
    "exhibition_category_id": 1,
    "title": [
        "예시 제목"
    ],
    "subtitle": [
        "예시 제목"
    ],
    "starts_at": "2026-01-01",
    "ends_at": "2026-01-01",
    "after_end": "예시값",
    "is_visible": true,
    "image_temp_key": "예시값",
    "content_media_temp_key": "예시 내용입니다.",
    "tabs": [
        "예시값"
    ],
    "sections": [
        "예시값"
    ],
    "discount": [
        "예시값"
    ],
    "discount.override": true,
    "discount.is_active": true,
    "discount.rates": [
        "예시값"
    ],
    "discount.period_mode": "예시값",
    "discount.starts_at": "2026-01-01",
    "discount.ends_at": "2026-01-01",
    "discount.exclusive": true,
    "discount.coupon_blocked": true,
    "discount.rounding": [
        "예시값"
    ],
    "discount.conditions": [
        "예시값"
    ],
    "discount.conditions.targets": [
        "예시값"
    ],
    "discount.conditions.targets.product_ids": [
        "예시값"
    ],
    "discount.conditions.targets.category_ids": [
        "예시값"
    ],
    "discount.conditions.targets.exhibition_ids": [
        "예시값"
    ],
    "discount.conditions.targets.brand_ids": [
        "예시값"
    ],
    "discount.conditions.targets.label_ids": [
        "예시값"
    ],
    "discount.conditions.excludes": [
        "예시값"
    ],
    "discount.conditions.excludes.product_ids": [
        "예시값"
    ],
    "discount.conditions.excludes.category_ids": [
        "예시값"
    ],
    "discount.conditions.excludes.brand_ids": [
        "예시값"
    ],
    "discount.conditions.exclude_already_discounted": true,
    "discount.conditions.period": [
        "예시값"
    ],
    "discount.conditions.period.from": "2026-01-01",
    "discount.conditions.period.to": "2026-01-01",
    "discount.conditions.recurrence": [
        "예시값"
    ],
    "discount.conditions.recurrence.type": "예시값",
    "discount.conditions.recurrence.days": [
        "예시값"
    ],
    "discount.conditions.time_window": [
        "예시값"
    ],
    "discount.conditions.time_window.from": "2026-01-01",
    "discount.conditions.time_window.to": "2026-01-01",
    "discount.conditions.birthday_month": true,
    "discount.conditions.min_amount": 1,
    "discount.conditions.min_quantity": 1,
    "discount.conditions.max_discount_per_order": 1,
    "discount.conditions.max_discount_per_member_month": 1,
    "discount.conditions.payment_methods": [
        "예시값"
    ],
    "discount.conditions.shipping_countries": [
        "KR"
    ],
    "discount.conditions.devices": [
        "예시값"
    ]
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (수정 뒤 다시 읽은 「기획전 상세」 + `warnings`, 등록 응답과 같은 모양)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `15` | 기획전 ID (기본 키) |
| slug | string | `summer-sale` | 사용자 주소 이름 `{상점}/exhibition/{slug}` |
| exhibition_category_id | integer | `2` | 기획전 분류 ID (분류 없음이면 null) |
| category_name | string | `시즌 기획` | 분류 이름 (현재 로케일, 분류 없음이면 null) |
| title | object | `{"ko":"여름 시즌 기획전"}` | 제목 (로케일 맵) |
| title_localized | string | `여름 시즌 기획전` | 제목 (현재 로케일 해석 값) |
| subtitle | object | `{"ko":"시원한 여름 준비"}` | 부제 (로케일 맵, 없으면 null) |
| subtitle_localized | string | `시원한 여름 준비` | 부제 (현재 로케일 해석 값) |
| starts_at | string | `2026-07-01T00:00` | 시작 일시 (사이트 시간대 `Y-m-d\TH:i`, 상시면 null) — 폼 입력값 모양 |
| ends_at | string | `2026-07-31T23:59` | 종료 일시 (사이트 시간대 `Y-m-d\TH:i`, 상시면 null) |
| starts_at_formatted | string | `2026-07-01 00:00:00` | 시작 일시 표시용 (사이트 시간대 `Y-m-d H:i:s`) |
| ends_at_formatted | string | `2026-07-31 23:59:00` | 종료 일시 표시용 (사이트 시간대 `Y-m-d H:i:s`) |
| after_end | string | `show_ended` | 종료 후 처리 (`show_ended`·`hide`) |
| after_end_label | string | `「종료」 표시로 남김` | 종료 후 처리 라벨 |
| is_visible | boolean | `true` | 노출 여부 |
| status | string | `scheduled` | 기간으로 계산한 상태 (`scheduled`·`ongoing`·`ended`) |
| status_label | string | `예정` | 상태 라벨 |
| view_count | integer | `0` | 조회수 |
| sections_count | integer | `2` | 구역 수 |
| products_count | integer | `1` | 상품 연결 줄 수 (기획전 전체의 상품 묶음 구역에 연결한 상품 줄 합 — 목록 행·상세·저장 응답이 같은 값) |
| thumbnail_url | string | `/api/modules/sirsoft-ecommerce/exhibition-image/3fa9c2d17be0` | 썸네일 미리보기 주소 (없으면 null) |
| images | object | `{"thumbnail":{…},"banner_pc":{…},"banner_mobile":null}` | 자리별 이미지 객체 `{id, hash, collection, original_filename, mime_type, size, download_url, preview_url, is_image}` 또는 null |
| site_url | string | `https://example.com/shop/exhibition/summer-sale` | 사용자 화면 절대 주소 |
| created_at | string | `2026-06-20 14:05:11` | 등록 일시 (사이트 시간대) |
| tabs | array | `[{"key":"7","id":7,"name":{"ko":"상의"}}]` | 탭 목록 `{key, id, name}` (순서대로) |
| sections | array | `[{"key":"101","id":101,"type":"content",…}]` | 구역 목록 — 상세(GET)의 `sections[]` 와 같은 모양, 묶음 덮어쓰기 할인은 `discount` |
| discount | object | `{"override":false,"is_active":true,"rates":[{"grade_id":null,"rate":10}],…}` | 기획전 기본 할인 폼 값 (없으면 null) |
| can_edit_discount | boolean | `true` | 할인 편집 권한(`sirsoft-ecommerce.exhibitions.discount`) 보유 여부 |
| abilities | object | `{"can_update":true,"can_delete":true,"can_edit_discount":true}` | 현재 사용자의 행 단위 능력 |
| warnings | object | `null` | 정책으로 빠진 스타일이 있을 때만 `{dropped_styles, message}`, 없으면 null |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "기획전이 수정되었습니다.",
    "data": {
        "id": 15,
        "slug": "summer-sale",
        "exhibition_category_id": 2,
        "category_name": "시즌 기획",
        "title": {
            "ko": "여름 시즌 기획전"
        },
        "title_localized": "여름 시즌 기획전",
        "starts_at": "2026-07-01T00:00",
        "ends_at": "2026-07-31T23:59",
        "after_end": "show_ended",
        "is_visible": true,
        "status": "ongoing",
        "status_label": "진행 중",
        "sections_count": 2,
        "products_count": 1,
        "site_url": "https://example.com/shop/exhibition/summer-sale",
        "tabs": [
            {
                "key": "7",
                "id": 7,
                "name": {
                    "ko": "상의"
                }
            }
        ],
        "sections": [
            {
                "key": "101",
                "id": 101,
                "tab_key": null,
                "type": "content",
                "...": "(구역 키 생략 — 상세와 같은 모양)"
            },
            {
                "key": "102",
                "id": 102,
                "tab_key": "7",
                "type": "products",
                "...": "(구역 키 생략 — 상세와 같은 모양)"
            }
        ],
        "discount": {
            "override": false,
            "is_active": true,
            "rates": [
                {
                    "grade_id": null,
                    "rate": 10
                }
            ],
            "period_mode": "follow",
            "starts_at": null,
            "ends_at": null,
            "conditions": null,
            "exclusive": true,
            "coupon_blocked": false,
            "rounding": null
        },
        "can_edit_discount": true,
        "abilities": {
            "can_update": true,
            "can_delete": true,
            "can_edit_discount": true
        },
        "...": "(images·subtitle·*_formatted 등 상세와 같은 나머지 키 생략)",
        "warnings": null
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.exhibitions.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

### DELETE /api/modules/sirsoft-ecommerce/admin/exhibitions/{exhibition}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.exhibitions.destroy -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.exhibitions.destroy`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ExhibitionController@destroy`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.exhibitions.delete`

이미지 파일·행 → 상품·쿠폰 연결 → 구역 → 탭 → 본문 미디어 → 본체 순으로 지웁니다. 응답 `data.id`. 에러: 403(권한·범위 — 범위 밖은 `auth.scope_denied`)·404·500(`messages.exhibitions.delete_failed` — 「기획전을 삭제하지 못했습니다.」).

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| exhibition | path | integer | 예 | — | 대상 exhibition의 식별자 |

**요청 예시**

```http
DELETE /api/modules/sirsoft-ecommerce/admin/exhibitions/{exhibition} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (지운 기획전의 ID 만 돌려준다)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `15` | 삭제한 기획전 ID (경로의 `{exhibition}` 값) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "기획전이 삭제되었습니다.",
    "data": {
        "id": 15
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.exhibitions.delete`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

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

응답(201): 이미지 객체 + `temp_key`·`section_key`. 에러: 403·422·500(`messages.exhibitions.image_upload_failed` — 「이미지를 올리지 못했습니다.」).

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| file | body | file | 예 | jpeg·jpg·png·gif·webp, max 10240(10MB) | 이미지 |
| collection | body | string | 예 | thumbnail, banner_pc, banner_mobile, section_pc, section_mobile | 자리(자리마다 1장 — 같은 자리의 앞 이미지는 지움) |
| exhibition_id | body | integer | 수정 화면 | 존재하는 기획전 | 기획전 |
| temp_key | body | string(UUID) | 등록 화면 | — | `image_temp_key` 로 저장 때 잇는다 |
| section_key | body | string | 이미지 구역 | `[A-Za-z0-9_-]`, 최대 40 | 구역 열쇠(기존 구역은 ID) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.exhibition-image.upload_validation_rules`).

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/exhibitions/images HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: multipart/form-data; boundary=----G7ExampleBoundary

------G7ExampleBoundary
Content-Disposition: form-data; name="file"; filename="example.pdf"
Content-Type: application/octet-stream

(바이너리 파일 내용)
------G7ExampleBoundary
Content-Disposition: form-data; name="collection"

예시값
------G7ExampleBoundary
Content-Disposition: form-data; name="exhibition_id"

1
------G7ExampleBoundary
Content-Disposition: form-data; name="temp_key"

예시값
------G7ExampleBoundary
Content-Disposition: form-data; name="section_key"

예시값
------G7ExampleBoundary--
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (올린 이미지 한 장 — 이미지 객체 + `temp_key`·`section_key`)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `43` | 이미지 ID (삭제 API `images/{id}` 의 대상) |
| hash | string | `c71d5e9a20f4` | 공개 주소용 해시 (12자) |
| collection | string | `banner_pc` | 자리 (`thumbnail`·`banner_pc`·`banner_mobile`·`section_pc`·`section_mobile`) |
| original_filename | string | `summer-banner.jpg` | 올린 파일 원래 이름 |
| mime_type | string | `image/jpeg` | 파일 MIME 유형 |
| size | integer | `402113` | 파일 크기 (바이트) |
| download_url | string | `/api/modules/sirsoft-ecommerce/exhibition-image/c71d5e9a20f4` | 원본 주소 — 공개 자산 디스크면 직접 주소(CDN), 아니면 API 서빙 경로 |
| preview_url | string | `/api/modules/sirsoft-ecommerce/exhibition-image/c71d5e9a20f4` | 썸네일 기준 주소 — 항상 API 서빙 경로 |
| is_image | boolean | `true` | 이미지 여부 (업로드 응답은 늘 true) |
| temp_key | string | `9b2f6c1e-4d7a-4e3b-8a51-2c0f9d6e7b13` | 등록 화면 임시 키 — 저장 때 `image_temp_key` 로 보낸다 (수정 화면에서 `exhibition_id` 로 올리면 null) |
| section_key | string | `null` | 이미지 구역 열쇠 (`section_pc`·`section_mobile` 자리에서만, 그 밖은 null) |

**응답 예시**

```http
HTTP/1.1 201
```

```json
{
    "success": true,
    "message": "이미지를 올렸습니다.",
    "data": {
        "id": 43,
        "hash": "c71d5e9a20f4",
        "collection": "banner_pc",
        "original_filename": "summer-banner.jpg",
        "mime_type": "image/jpeg",
        "size": 402113,
        "download_url": "/api/modules/sirsoft-ecommerce/exhibition-image/c71d5e9a20f4",
        "preview_url": "/api/modules/sirsoft-ecommerce/exhibition-image/c71d5e9a20f4",
        "is_image": true,
        "temp_key": "9b2f6c1e-4d7a-4e3b-8a51-2c0f9d6e7b13",
        "section_key": null
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.exhibitions.create\|sirsoft-ecommerce.exhibitions.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

### DELETE /api/modules/sirsoft-ecommerce/admin/exhibitions/images/{id}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.exhibitions.images.delete -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.exhibitions.images.delete`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ExhibitionController@deleteImage`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.exhibitions.create|sirsoft-ecommerce.exhibitions.update`

파일과 행을 지웁니다. 에러: 404(없는 이미지).

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |

**요청 예시**

```http
DELETE /api/modules/sirsoft-ecommerce/admin/exhibitions/images/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (지운 이미지의 ID 만 돌려준다)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `43` | 삭제한 이미지 ID (경로의 `{id}` 값) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "이미지를 지웠습니다.",
    "data": {
        "id": 43
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.exhibitions.create\|sirsoft-ecommerce.exhibitions.update`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

---

## 사용자 API

공개 라우트는 `optional.sanctum` + `permission:user,sirsoft-ecommerce.user-products.read` 이다.

### GET /api/modules/sirsoft-ecommerce/exhibitions
<!-- @generated:start:api.modules.sirsoft-ecommerce.exhibitions.index -->
- **라우트명**: `api.modules.sirsoft-ecommerce.exhibitions.index`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Public\ExhibitionController@index`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-ecommerce.user-products.read`

응답 `data.data[]` 카드: `{id, slug, title, subtitle, thumbnail_url, starts_at, ends_at(보는 사람 시간대 ISO), starts_on, ends_on(사이트 날짜), status, status_label, is_ended, view_count, preview_products[]}` — `preview_products` 는 공통 구역 → 첫 탭 구역 순으로 훑은 보이는 상품 앞 3개 `{id, product_code, name, thumbnail_url, selling_price, selling_price_formatted, sale_price, sale_price_formatted, is_phone_inquiry}`(`sale_price` 는 판매가 할인 후 1개 가격이고 할인이 없으면 판매가와 같다. 전화 문의 상품은 가격 칸이 모두 null). `data.pagination`. 순서: 진행 중(시작일 최근순) 먼저, 그 뒤 종료(종료일 최근순).

에러: 422(`category_id`·`page`·`per_page` 검증), 500(`messages.exhibitions.fetch_failed` — 「기획전을 조회하지 못했습니다.」).

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| category_id | query | integer | 아니오 | — | 기획전 분류 |
| page | query | integer | 아니오 | 1 이상 | 쪽 |
| per_page | query | integer | 아니오 | 1~50 | 쪽당 개수(기본 12) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.exhibition.public_list_validation_rules`).

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/exhibitions?category_id=1&page=1&per_page=1 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_목록 응답: `data.data[]` 배열 항목의 필드 + `data.pagination`._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `12` | 기본 키 (내부 식별자) |
| slug | string | `t1008-fixed-exhibition` | URL 친화 식별자 (slug) |
| title | string | `[1008-정액] 시험 기획전` | 제목 |
| subtitle | string | `` | 부제 (현재 로케일 해석 값, 없으면 빈 문자열) |
| thumbnail_url | null | `null` | thumbnail URL |
| starts_at | string | `2026-12-18T18:19:33+09:00` | starts 일시 |
| ends_at | string | `2026-12-29T18:19:33+09:00` | ends 일시 |
| starts_on | string | `2026-12-18` | 시작일 (사이트 시간대 날짜 `Y-m-d`, 상시면 null) |
| ends_on | string | `2026-12-29` | 종료일 (사이트 시간대 날짜 `Y-m-d`, 상시면 null) |
| status | string | `ongoing` | 상태 값 (도메인별 상태 집합 — 사람이 읽는 라벨은 status_label, UI 변형은 status_variant 참조) |
| status_label | string | `진행 중` | 상태의 사람이 읽는 라벨 (상태 Enum label() 산물) |
| is_ended | boolean | `false` | ended 여부 |
| view_count | integer | `2` | view 개수 (집계) |
| preview_products | array | `[{"id":286,"product_code":"D9G6J06TAYOPMG3F","name":"[100…` | 카드 대표 상품 최대 3개 — 공통 구역 → 첫 탭 구역 순으로 보이는 상품 `{id, product_code, name, thumbnail_url, is_phone_inquiry, selling_price(_formatted), sale_price(_formatted)}` (전화 문의 상품은 가격 null) |

**응답 예시**

<!-- @probed -->

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "기획전을 조회했습니다.",
    "data": {
        "data": [
            {
                "id": 12,
                "slug": "t1008-fixed-exhibition",
                "title": "[1008-정액] 시험 기획전",
                "subtitle": "",
                "thumbnail_url": null,
                "starts_at": null,
                "ends_at": null,
                "starts_on": null,
                "ends_on": null,
                "status": "ongoing",
                "status_label": "진행 중",
                "is_ended": false,
                "view_count": 2,
                "preview_products": [
                    {
                        "id": 286,
                        "product_code": "D9G6J06TAYOPMG3F",
                        "name": "[1008-정액] 시험 상품 B",
                        "thumbnail_url": null,
                        "is_phone_inquiry": false,
                        "selling_price": "20000.00",
                        "selling_price_formatted": "20,000원",
                        "sale_price": 18000,
                        "sale_price_formatted": "18,000원"
                    }
                ]
            },
            {
                "id": 11,
                "slug": "ex-onakvetfky",
                "title": "E2E-1008 기획전",
                "subtitle": "부제",
                "thumbnail_url": null,
                "starts_at": "2026-12-18T18:19:33+09:00",
                "ends_at": "2026-12-29T18:19:33+09:00",
                "starts_on": "2026-12-18",
                "ends_on": "2026-12-29",
                "status": "ongoing",
                "status_label": "진행 중",
                "is_ended": false,
                "view_count": 1,
                "preview_products": [
                    {
                        "id": 284,
                        "product_code": "PQDB3KF8UO3PK7IT",
                        "name": "E2E-1008 기획전 할인 상품",
                        "thumbnail_url": null,
                        "is_phone_inquiry": false,
                        "selling_price": "40000.00",
                        "selling_price_formatted": "40,000원",
                        "sale_price": 36000,
                        "sale_price_formatted": "36,000원"
                    }
                ]
            }
        ],
        "pagination": {
            "current_page": 1,
            "last_page": 1,
            "per_page": 25,
            "total": 2
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.user-products.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

### GET /api/modules/sirsoft-ecommerce/exhibitions/{slug}
<!-- @generated:start:api.modules.sirsoft-ecommerce.exhibitions.show -->
- **라우트명**: `api.modules.sirsoft-ecommerce.exhibitions.show`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Public\ExhibitionController@show`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-ecommerce.user-products.read`

응답 `data`: 카드 필드 + `discount_badge_rate`(이 기획전 할인 가운데 지금 보는 사람 등급에 걸리는 가장 큰 할인율(「등급가 보여주기」를 끄면 비회원 기준), 기간 밖·꺼진 할인 제외, 없으면 null — 머리 배지 「기획전 할인 최대 N%」 — 율 줄만 본다), `discount_badge_amount`·`discount_badge_amount_formatted`(같은 기준으로 정액 줄 가운데 가장 큰 1개당 금액, 없으면 null — 머리 배지 「기획전 할인 최대 N원」, 정액 할인 추가), `banner_pc_url`, `banner_mobile_url`(없으면 PC 배너), `stylesheet_url`(가둔 스타일이 있을 때만 — `…/style.css?v={style_version}&locale=`), `tabs[]{id, name}`, `active_tab_id`, `sections[]`(공통 구역), `tab_sections[]`(고른 탭의 구역), `nav{show, before_index, items[]{section_id, title}}`.

구역 모양 — 본문 `{id, type:'content', html, scope_class}` · 이미지 `{id, type:'image', image_pc_url, image_mobile_url, link_url, link_new_window}` · 상품 묶음 `{id, type:'products', title, initial_count, products_count, has_more, discount_rate, discount_amount, discount_amount_formatted, products[](상품 목록 카드 모양)}`(`discount_rate` — 그 묶음에 걸리는 기획전 할인율, 보는 사람 기준. 그 등급 줄이 1개당 정액이면 `discount_rate` 는 null 이고 `discount_amount`(_formatted)에 금액이 실린다. 구역 덮어쓰기 표가 있으면 그 표, 없으면 기획전 기본 표. 고른 표가 꺼졌거나 기간 밖이면 null — 묶음 제목 옆 할인 안내) · 쿠폰 `{id, type:'coupons', coupons[](쿠폰존 카드 모양, 회원은 is_downloaded)}`(대상 등급이 정해진 쿠폰은 그 등급 회원에게만 — 1.5.0). 보일 것이 없는 구역(상품 0, 받을 쿠폰 0, 빈 본문, PC 이미지 없음)은 빠집니다. 상품은 판매중지·숨김을 빼고 품절은 남깁니다.

이동 줄: 항목은 제목 있는 상품 묶음. 탭이 있으면 탭 구역 묶음이 항목이고 `before_index` 는 null, 탭이 없으면 공통 구역 묶음이 항목이고 `before_index` 는 제목 있는 첫 묶음의 순번. 항목이 1개 이하이고 탭이 없으면 `show` 는 false.

이 호출이 조회수를 올립니다(같은 방문자 — 회원 ID, 비회원은 IP — 24시간에 한 번, 검색 봇 제외, 수정 시각 불변). 에러: 404(보이지 않는 기획전).

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | URL 친화 식별자 (slug) |
| tab | query | integer | 아니오 | min 1 | 고른 탭(없거나 이 기획전의 탭이 아니면 첫 탭) |
| locale | query | string | 아니오 | max 10 | 로케일 코드 (표시 언어/지역) |
| v | query | integer | 아니오 | min 0 | 스타일 판(`style_version`) — 상세에서는 쓰지 않음(같은 요청 규칙을 스타일 파일과 공유) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.exhibition.public_show_validation_rules`).

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/exhibitions/{slug}?tab=1&locale=ko&v=1 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (목록 카드 필드(단 `preview_products` 는 싣지 않는다) + 상세 구성 — 구역 모양은 위 설명)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `15` | 기획전 ID |
| slug | string | `summer-sale` | 주소 이름 |
| title | string | `여름 시즌 기획전` | 제목 (현재 로케일) |
| subtitle | string | `시원한 여름 준비` | 부제 (현재 로케일, 없으면 빈 문자열) |
| thumbnail_url | string | `/api/modules/sirsoft-ecommerce/exhibition-image/3fa9c2d17be0` | 썸네일 주소 (없으면 null) |
| starts_at | string | `2026-07-01T00:00:00+09:00` | 시작 일시 (보는 사람 시간대 ISO 8601, 상시면 null) |
| ends_at | string | `2026-07-31T23:59:00+09:00` | 종료 일시 (보는 사람 시간대 ISO 8601, 상시면 null) |
| starts_on | string | `2026-07-01` | 시작일 (사이트 시간대 `Y-m-d`, 상시면 null) |
| ends_on | string | `2026-07-31` | 종료일 (사이트 시간대 `Y-m-d`, 상시면 null) |
| status | string | `ongoing` | 상태 (`ongoing`·`ended` — 예정은 404) |
| status_label | string | `진행 중` | 상태 라벨 |
| is_ended | boolean | `false` | 종료 표시로 남은 기획전 여부 |
| view_count | integer | `128` | 조회수 |
| banner_pc_url | string | `/api/modules/sirsoft-ecommerce/exhibition-image/8b1e04c6a95d` | PC 배너 주소 (없으면 null) |
| banner_mobile_url | string | `/api/modules/sirsoft-ecommerce/exhibition-image/8b1e04c6a95d` | 모바일 배너 주소 (없으면 PC 배너) |
| stylesheet_url | string | `/api/modules/sirsoft-ecommerce/exhibitions/summer-sale/style.css?v=3&locale=ko` | 본문 스타일 파일 주소 (가둔 스타일이 없으면 null) |
| tabs | array | `[{"id":7,"name":"상의"}]` | 탭 목록 `{id, name}` (탭이 없으면 빈 배열) |
| active_tab_id | integer | `7` | 고른 탭 ID (탭이 없으면 null) |
| sections | array | `[{"id":101,"type":"content","html":"…","scope_class":"gxs-k3m9q2"}]` | 공통 구역 (보일 것이 없는 구역은 빠짐) |
| tab_sections | array | `[{"id":102,"type":"products","title":"추천 상품",…}]` | 고른 탭의 구역 |
| nav | object | `{"show":true,"before_index":null,"items":[{"section_id":102,"title":"추천 상품"}]}` | 이동 줄 `{show, before_index, items[]}` |
| discount_badge_rate | integer | `10` | 보는 사람에게 걸리는 기획전 할인율 최댓값 (율 줄만, 없으면 null) |
| discount_badge_amount | integer | `null` | 정액 줄 1개당 금액 최댓값 (없으면 null) |
| discount_badge_amount_formatted | string | `null` | 위 금액 표기 (없으면 null) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "기획전을 조회했습니다.",
    "data": {
        "id": 15,
        "slug": "summer-sale",
        "title": "여름 시즌 기획전",
        "subtitle": "시원한 여름 준비",
        "thumbnail_url": "/api/modules/sirsoft-ecommerce/exhibition-image/3fa9c2d17be0",
        "starts_at": "2026-07-01T00:00:00+09:00",
        "ends_at": "2026-07-31T23:59:00+09:00",
        "starts_on": "2026-07-01",
        "ends_on": "2026-07-31",
        "status": "ongoing",
        "status_label": "진행 중",
        "is_ended": false,
        "view_count": 128,
        "banner_pc_url": "/api/modules/sirsoft-ecommerce/exhibition-image/8b1e04c6a95d",
        "banner_mobile_url": "/api/modules/sirsoft-ecommerce/exhibition-image/8b1e04c6a95d",
        "stylesheet_url": "/api/modules/sirsoft-ecommerce/exhibitions/summer-sale/style.css?v=3&locale=ko",
        "tabs": [
            {
                "id": 7,
                "name": "상의"
            }
        ],
        "active_tab_id": 7,
        "sections": [
            {
                "id": 101,
                "type": "content",
                "html": "<p class=\"gx-intro\">여름 한정 특가를 만나 보세요.</p>",
                "scope_class": "gxs-k3m9q2"
            }
        ],
        "tab_sections": [
            {
                "id": 102,
                "type": "products",
                "title": "추천 상품",
                "initial_count": 10,
                "products_count": 1,
                "has_more": false,
                "products": [
                    {
                        "id": 286,
                        "name": {
                            "ko": "린넨 반팔 셔츠"
                        },
                        "name_localized": "린넨 반팔 셔츠",
                        "product_code": "D9G6J06TAYOPMG3F",
                        "thumbnail_url": null,
                        "list_price": 25000,
                        "list_price_formatted": "25,000원",
                        "selling_price": 20000,
                        "selling_price_formatted": "20,000원",
                        "discount_rate": 20,
                        "sale_price": 18000,
                        "sale_price_formatted": "18,000원",
                        "sales_status": "on_sale",
                        "sales_status_label": "판매중",
                        "is_phone_inquiry": false,
                        "...": "(상품 목록 카드의 나머지 키 생략)"
                    }
                ],
                "discount_rate": 10,
                "discount_amount": null,
                "discount_amount_formatted": null
            }
        ],
        "nav": {
            "show": true,
            "before_index": null,
            "items": [
                {
                    "section_id": 102,
                    "title": "추천 상품"
                }
            ]
        },
        "discount_badge_rate": 10,
        "discount_badge_amount": null,
        "discount_badge_amount_formatted": null
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.user-products.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

### GET /api/modules/sirsoft-ecommerce/exhibitions/{slug}/tabs/{tab}/sections
<!-- @generated:start:api.modules.sirsoft-ecommerce.exhibitions.tab-sections -->
- **라우트명**: `api.modules.sirsoft-ecommerce.exhibitions.tab-sections`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Public\ExhibitionController@tabSections`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-ecommerce.user-products.read`

응답 `data{active_tab_id, tab_sections[], nav}`. 조회수를 올리지 않습니다. 에러 404(보이지 않는 기획전·이 기획전의 탭이 아님).

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | URL 친화 식별자 (slug) |
| tab | path | integer | 예 | — | 대상 tab의 식별자 |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/exhibitions/{slug}/tabs/{tab}/sections HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (고른 탭의 구역과 이동 줄 — 구역 모양은 상세와 같다)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| active_tab_id | integer | `8` | 고른 탭 ID (경로의 `{tab}` 값) |
| tab_sections | array | `[{"id":105,"type":"products","title":"하의 추천",…}]` | 그 탭의 구역 (보일 것이 없는 구역은 빠짐, 상품 묶음에는 `discount_rate`·`discount_amount`(_formatted)) |
| nav | object | `{"show":true,"before_index":null,"items":[…]}` | 이동 줄 — 탭이 있으므로 `show` 는 true, `before_index` 는 null |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "기획전을 조회했습니다.",
    "data": {
        "active_tab_id": 8,
        "tab_sections": [
            {
                "id": 105,
                "type": "products",
                "title": "하의 추천",
                "initial_count": 10,
                "products_count": 12,
                "has_more": true,
                "products": [
                    {
                        "id": 291,
                        "name": {
                            "ko": "와이드 린넨 팬츠"
                        },
                        "name_localized": "와이드 린넨 팬츠",
                        "product_code": "K2H8Q4ZP0WLM7RTA",
                        "thumbnail_url": null,
                        "list_price": 25000,
                        "list_price_formatted": "25,000원",
                        "selling_price": 20000,
                        "selling_price_formatted": "20,000원",
                        "discount_rate": 20,
                        "sale_price": 18000,
                        "sale_price_formatted": "18,000원",
                        "sales_status": "on_sale",
                        "sales_status_label": "판매중",
                        "is_phone_inquiry": false,
                        "...": "(상품 목록 카드의 나머지 키 생략)"
                    }
                ],
                "discount_rate": 10,
                "discount_amount": null,
                "discount_amount_formatted": null
            }
        ],
        "nav": {
            "show": true,
            "before_index": null,
            "items": [
                {
                    "section_id": 105,
                    "title": "하의 추천"
                }
            ]
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.user-products.read`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

### GET /api/modules/sirsoft-ecommerce/exhibitions/{slug}/sections/{section}/products
<!-- @generated:start:api.modules.sirsoft-ecommerce.exhibitions.section-products -->
- **라우트명**: `api.modules.sirsoft-ecommerce.exhibitions.section-products`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Public\ExhibitionController@sectionProducts`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-ecommerce.user-products.read`

응답 `data{products[], has_more, products_count}`. 에러 404(다른 기획전의 구역·상품 묶음 아님), 422(limit 초과).

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | URL 친화 식별자 (slug) |
| section | path | integer | 예 | — | 대상 section의 식별자 |
| offset | query | integer | 아니오 | 0~1000 | 건너뛸 수 |
| limit | query | integer | 아니오 | 1~60 | 가져올 수(기본 20) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.exhibition.section_products_validation_rules`).

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/exhibitions/{slug}/sections/{section}/products?offset=1&limit=1 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (상품 묶음의 다음 상품 — `products[]` 는 상품 목록 카드 모양)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| products | array | `[{"id":291,"name_localized":"와이드 린넨 팬츠",…}]` | `offset` 부터 최대 `limit` 개 상품 카드 (판매중지·숨김 제외, 품절 포함) |
| has_more | boolean | `true` | 이 뒤에 더 받을 상품이 있는지 (`offset` + 받은 수 < `products_count`) |
| products_count | integer | `12` | 이 묶음의 보이는 상품 총수 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "기획전을 조회했습니다.",
    "data": {
        "products": [
            {
                "id": 291,
                "name": {
                    "ko": "와이드 린넨 팬츠"
                },
                "name_localized": "와이드 린넨 팬츠",
                "product_code": "K2H8Q4ZP0WLM7RTA",
                "thumbnail_url": null,
                "list_price": 25000,
                "list_price_formatted": "25,000원",
                "selling_price": 20000,
                "selling_price_formatted": "20,000원",
                "discount_rate": 20,
                "sale_price": 18000,
                "sale_price_formatted": "18,000원",
                "sales_status": "on_sale",
                "sales_status_label": "판매중",
                "is_phone_inquiry": false,
                "...": "(상품 목록 카드의 나머지 키 생략)"
            }
        ],
        "has_more": true,
        "products_count": 12
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.user-products.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

### GET /api/modules/sirsoft-ecommerce/exhibitions/{slug}/style
<!-- @generated:start:api.modules.sirsoft-ecommerce.exhibitions.stylesheet.extensionless -->
- **라우트명**: `api.modules.sirsoft-ecommerce.exhibitions.stylesheet.extensionless`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Public\ExhibitionController@stylesheet`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-ecommerce.user-products.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | URL 친화 식별자 (slug) |
| tab | query | integer | 아니오 | min 1 | 탭 — 스타일 파일에서는 쓰지 않음(모든 본문 구역 스타일을 싣는다, 상세와 같은 요청 규칙) |
| locale | query | string | 아니오 | max 10 | 로케일 코드 (표시 언어/지역) |
| v | query | integer | 아니오 | min 0 | 스타일 판(`style_version`, 캐시 키) — 있으면 `Cache-Control: immutable` 1년, 없으면 5분 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.exhibition.public_show_validation_rules`).

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/exhibitions/{slug}/style?tab=1&locale=ko&v=1 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_JSON 봉투가 아닌 CSS 본문을 낸다: `Content-Type: text/css; charset=utf-8`·`X-Content-Type-Options: nosniff`, `Cache-Control` 은 `v` 가 있으면 `public, max-age=31536000, immutable`, 없으면 `public, max-age=300` (ETag·304 없음). 모든 본문 구역의 가둔 스타일을 요청 로케일로 이어 붙이며, 스타일이 없으면 빈 본문 200, 보이지 않는 기획전은 JSON 404._

**응답 예시**

```http
HTTP/1.1 200
Content-Type: text/css; charset=utf-8
X-Content-Type-Options: nosniff
Cache-Control: public, max-age=31536000, immutable
```

```css
.gxs-k3m9q2{position:relative;overflow:hidden}
.gxs-k3m9q2 .gx-intro{color:#1d4ed8;font-size:18px}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.user-products.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명** `…/style.css` 와 같은 본문 스타일 파일을 확장자 없이 내주는 주소입니다(같은 `stylesheet` 메서드, 응답·캐시 헤더 동일). 웹서버가 `.css` 요청을 정적 파일로 가로채는 환경을 위한 대체 경로이며, 상세 응답의 `stylesheet_url` 은 `.css` 형태를 씁니다.


### GET /api/modules/sirsoft-ecommerce/exhibitions/{slug}/style.css
<!-- @generated:start:api.modules.sirsoft-ecommerce.exhibitions.stylesheet -->
- **라우트명**: `api.modules.sirsoft-ecommerce.exhibitions.stylesheet`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Public\ExhibitionController@stylesheet`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-ecommerce.user-products.read`

`Content-Type: text/css; charset=utf-8`, `X-Content-Type-Options: nosniff`. 모든 본문 구역의 가둔 스타일을 이어 붙이고, 구역 감싸개마다 `position:relative;overflow:hidden` 을 앞에 둡니다. 스타일이 없으면 빈 본문 200. 조회수를 올리지 않습니다. 에러 404.

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | URL 친화 식별자 (slug) |
| tab | query | integer | 아니오 | min 1 | 탭 — 스타일 파일에서는 쓰지 않음(모든 본문 구역 스타일을 싣는다, 상세와 같은 요청 규칙) |
| locale | query | string | 아니오 | max 10 | 로케일 코드 (표시 언어/지역) |
| v | query | integer | 아니오 | min 0 | 스타일 판(`style_version`, 캐시 키) — 있으면 `Cache-Control: immutable` 1년, 없으면 5분 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.exhibition.public_show_validation_rules`).

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/exhibitions/{slug}/style.css?tab=1&locale=ko&v=1 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_JSON 봉투가 아닌 CSS 본문을 낸다: `Content-Type: text/css; charset=utf-8`·`X-Content-Type-Options: nosniff`, `Cache-Control` 은 `v` 가 있으면 `public, max-age=31536000, immutable`, 없으면 `public, max-age=300` (ETag·304 없음). 모든 본문 구역의 가둔 스타일을 요청 로케일로 이어 붙이며, 스타일이 없으면 빈 본문 200, 보이지 않는 기획전은 JSON 404._

**응답 예시**

```http
HTTP/1.1 200
Content-Type: text/css; charset=utf-8
X-Content-Type-Options: nosniff
Cache-Control: public, max-age=31536000, immutable
```

```css
.gxs-k3m9q2{position:relative;overflow:hidden}
.gxs-k3m9q2 .gx-intro{color:#1d4ed8;font-size:18px}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.user-products.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

---

## 확장 대비 — 진행 중 기획전 조회

`ExhibitionService::ongoingFor(array $productIds)` 는 상품마다 그 상품이 들어 있는, 노출이 켜진 진행 중 기획전 ID 목록을 돌려줍니다(종료 표시로 남은 기획전은 포함하지 않음). 기획전 할인을 붙일 때 쓰도록 둔 것이며 1.4.3 에는 호출처가 없습니다.
