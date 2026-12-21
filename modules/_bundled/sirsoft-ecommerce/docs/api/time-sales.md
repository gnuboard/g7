# Time Sales API 레퍼런스

> **소유**: module `sirsoft-ecommerce` · **작성**: 사람이 쓴 서술(1.5.0 신규)에 `php artisan api:docgen` 생성 블록(실측 기반)을 더했습니다. @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 타임세일 = 기간 + 상품줄(세일가 또는 할인율) + 선택 조건(등급 추가 할인율·한정 수량·1인 한도·비회원 허용·쿠폰 차단)
2. 같은 상품을 기간이 겹치는 두 세일에 넣을 수 없다(422)
3. 관리자: admin/time-sales (목록·상세·등록·수정·삭제·노출 스위치·일괄 노출/삭제·기간 겹침 상품). 목록 행은 한정 수량 세일의 quota_total·quota_remaining, 알림 신청자 수 subscriptions_count 와 행 abilities 를 싣는다
4. 사용자: time-sales (진행 중·예정 목록, 상세), user/time-sales/{id}/subscription (예정 세일 시작 알림 신청·취소)
5. 시작·종료 전환은 스케줄 process-sale-transitions(5분)이 처리하고 알림 신청자에게 time_sale_started 를 보낸다
```

---

## 관리자 API

권한 키: `sirsoft-ecommerce.time-sales.{read|create|update|delete}`. 모든 응답은 `{success, message, data}` 이다.

**세일 객체(관리자)**: `id`, `name`(로케일 맵), `name_localized`, `description`, `starts_at`·`ends_at`(ISO 8601), `starts_at_display`·`ends_at_display`(사이트 시간대), `status`(upcoming·ongoing·ended), `status_label`, `remaining_seconds`(진행 중이면 끝날 때까지 남은 초, 그 밖에는 null — 목록 상태 칸 「남은 시간」), `badge_text`, `quota_mode`(none·limited), `quota_total`·`quota_remaining`(목록에서 한정 수량 세일만, 그 밖에는 null), `per_user_limit`, `allow_guest`, `products_count`, `subscriptions_count`(목록 — 시작 알림 신청자 수, 그 밖에는 null), `is_visible`, `discount_type`(price·rate·fixed), `grade_rates[]`(`grade_id`·`discount_type`(rate·fixed, 없으면 rate)·`rate` 또는 `amount`·`max_discount_amount`), `conditions`, `exclusive`, `coupon_blocked`, `sold_out_action`(end_sale·regular_price), `notify_enabled`, `rounding`, `products[]`(상세 — `product_id`·`discount_type`(줄 방식 price·rate·fixed, null 이면 세일 방식)·`name`·`product_code`·`thumbnail_url`·`selling_price`·`sale_price`·`discount_rate`·`discount_amount`·`max_discount_amount`·`quota`·`sort_order`), `abilities`(`can_update`·`can_delete`·`can_create`).

### GET /api/modules/sirsoft-ecommerce/admin/time-sales
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.time-sales.index -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.time-sales.index`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\TimeSaleController@index`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.time-sales.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| status | query | string | 아니오 | upcoming, ongoing, ended | 상태 필터 |
| search | query | string | 아니오 | 최대 100자 | 이름 검색 |
| per_page | query | integer | 아니오 | 1~100 | 쪽당 개수(기본 20) |
| page | query | integer | 아니오 | 1 이상 | 쪽 번호 |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/time-sales?status=%EC%98%88%EC%8B%9C%EA%B0%92&search=%EC%98%88%EC%8B%9C%EA%B0%92&per_page=1&page=1 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_목록 응답: `data.data[]` 배열 항목의 필드 + `data.pagination`._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `23` | 기본 키 (내부 식별자) |
| name | object | `{"en":"E2E-1008 Upcoming sale","ko":"E2E-1008 예정 세일"}` | 대상의 이름/명칭 (다국어 필드는 로케일별 값 객체) |
| name_localized | string | `E2E-1008 예정 세일` | `name` 의 현재 로케일 해석 값 (다국어 필드를 표시용 문자열로 해석) |
| description | object\|null | `{"ko":"하루 한정 특가","en":"One-day special"}` | 설명 (로케일별 값 객체 `{로케일: 문구}`, 없으면 `null`) |
| starts_at | string | `2026-12-20T09:19:00+00:00` | starts 일시 |
| ends_at | string | `2026-12-21T09:19:00+00:00` | ends 일시 |
| starts_at_display | string | `2026-12-20 18:19:00` | 시작 일시의 사이트 시간대 표시값 (`Y-m-d H:i:s`) |
| ends_at_display | string | `2026-12-21 18:19:00` | 종료 일시의 사이트 시간대 표시값 (`Y-m-d H:i:s`) |
| status | string | `ongoing` | 상태 값 (도메인별 상태 집합 — 사람이 읽는 라벨은 status_label, UI 변형은 status_variant 참조) |
| status_label | string | `진행 중` | 상태의 사람이 읽는 라벨 (상태 Enum label() 산물) |
| remaining_seconds | integer | `21724` | 진행 중(`ongoing`)일 때 종료까지 남은 초. 그 밖의 상태는 `null` |
| badge_text | object\|null | `{"ko":"반짝특가","en":"Flash deal"}` | 배지 문구 (로케일별 값 객체 `{로케일: 문구}`, 없으면 `null`) |
| quota_mode | string | `none` | 수량 방식 (`none` 제한 없음 · `limited` 한정 수량) |
| quota_total | integer | `5` | 한정 수량 세일의 전체 수량 (상품 줄 `quota` 합). 관리자 목록에서만 계산하며 그 밖에는 `null` |
| quota_remaining | integer | `5` | 한정 수량 남은 수량 (전체 − 활성 사용 수량, 0 미만 없음). 관리자 목록에서만 계산하며 그 밖에는 `null` |
| per_user_limit | integer | `2` | 1인 구매 한도(개, 세일 전체 수량 합). `null` 이면 제한 없음 |
| allow_guest | boolean | `true` | 비회원 구매 허용 여부 (`false` 면 비회원에게 세일가 미적용) |
| products_count | integer | `1` | products 개수 (집계) |
| is_visible | boolean | `true` | visible 여부 |
| subscriptions_count | integer | `0` | subscriptions 개수 (집계) |
| discount_type | string | `rate` | 세일 기본 할인 방식 (`price` 세일가 · `rate` 정율 · `fixed` 1개당 정액) — 상품 줄 방식이 비면 이 방식 |
| grade_rates | array | `[]` | 등급별 추가 할인 줄 `[{grade_id, discount_type, rate, amount, max_discount_amount}]` (없으면 빈 배열) |
| conditions | null | `null` | 공통 할인 조건 묶음 (대상·제외·기간·반복·시간대·금액·결제수단·배송 국가·기기). 조건이 없으면 `null` |
| exclusive | boolean | `false` | 다른 할인과 중복 불가 여부 (`true` 면 기획전 할인과 함께 적용하지 않음) |
| coupon_blocked | boolean | `false` | 쿠폰 사용 제한 여부 (`true` 면 세일 적용 줄에 쿠폰 불가) |
| sold_out_action | string | `end_sale` | 한정 수량 소진 시 동작 (`end_sale` 목록에서 숨김 — 다 팔린 상품을 공개 세일 목록·상세 상품 카드에서 빼고 세일가 중단 · `regular_price` 정가로 판매 — 목록에 두고 원래 가격으로 판매) |
| notify_enabled | boolean | `true` | 시작 알림 신청 받기 여부 |
| rounding | null | `null` | 통화별 할인 금액 절사 규칙 `{통화코드: {unit, method}}`. `null` 이면 통화 설정의 끝자리 규칙 |
| abilities | object | `{"can_update":true,"can_delete":true,"can_create":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |

**응답 예시**

<!-- @probed -->

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "타임세일을 불러왔습니다.",
    "data": {
        "data": [
            {
                "id": 23,
                "name": {
                    "en": "E2E-1008 Upcoming sale",
                    "ko": "E2E-1008 예정 세일"
                },
                "name_localized": "E2E-1008 예정 세일",
                "description": [],
                "starts_at": "2026-12-20T09:19:00+00:00",
                "ends_at": "2026-12-21T09:19:00+00:00",
                "starts_at_display": "2026-12-20 18:19:00",
                "ends_at_display": "2026-12-21 18:19:00",
                "status": "ongoing",
                "status_label": "진행 중",
                "remaining_seconds": 21724,
                "badge_text": [],
                "quota_mode": "none",
                "quota_total": null,
                "quota_remaining": null,
                "per_user_limit": null,
                "allow_guest": true,
                "products_count": 1,
                "is_visible": true,
                "subscriptions_count": 0,
                "discount_type": "rate",
                "grade_rates": [],
                "conditions": null,
                "exclusive": false,
                "coupon_blocked": false,
                "sold_out_action": "end_sale",
                "notify_enabled": true,
                "rounding": null,
                "abilities": {
                    "can_update": true,
                    "can_delete": true,
                    "can_create": true
                }
            },
            {
                "id": 22,
                "name": {
                    "en": "E2E-1008 Flash sale",
                    "ko": "E2E-1008 반짝 세일"
                },
                "name_localized": "E2E-1008 반짝 세일",
                "description": null,
                "starts_at": "2026-12-19T08:19:33+00:00",
                "ends_at": "2026-12-19T12:19:33+00:00",
                "starts_at_display": "2026-12-19 17:19:33",
                "ends_at_display": "2026-12-19 21:19:33",
                "status": "ended",
                "status_label": "종료",
                "remaining_seconds": null,
                "badge_text": null,
                "quota_mode": "limited",
                "quota_total": 5,
                "quota_remaining": 5,
                "per_user_limit": 2,
                "allow_guest": true,
                "products_count": 1,
                "is_visible": true,
                "subscriptions_count": 0,
                "discount_type": "price",
                "grade_rates": [],
                "conditions": null,
                "exclusive": false,
                "coupon_blocked": false,
                "sold_out_action": "end_sale",
                "notify_enabled": true,
                "rounding": null,
                "abilities": {
                    "can_update": true,
                    "can_delete": true,
                    "can_create": true
                }
            },
            "... (총 3건 중 2건 표시)"
        ],
        "pagination": {
            "current_page": 1,
            "last_page": 1,
            "per_page": 25,
            "total": 3
        },
        "abilities": {
            "can_create": true,
            "can_update": true,
            "can_delete": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.time-sales.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.admin.time-sales.index`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\TimeSaleController@index`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.time-sales.read`

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| status | query | string | 아니오 | upcoming, ongoing, ended | 상태 필터 |
| search | query | string | 아니오 | 최대 100자 | 이름 검색 |
| per_page | query | integer | 아니오 | 1~100 | 쪽당 개수(기본 20) |
| page | query | integer | 아니오 | 1 이상 | 쪽 번호 |

**응답 필드** (`data` 내부): `data[]`(세일 객체, 시작 늦은 순), `pagination`(`current_page`·`last_page`·`per_page`·`total`), `abilities`(`can_create`·`can_update`·`can_delete`).

**에러 응답**: 401 · 403(읽기 권한 없음) · 422(필터 값이 허용값 밖).

### POST /api/modules/sirsoft-ecommerce/admin/time-sales
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.time-sales.store -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.time-sales.store`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\TimeSaleController@store`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.time-sales.create`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| name | body | array | 예 | — | 대상의 이름/명칭 |
| description | body | array | 아니오 | — | 설명 |
| starts_at | body | date | 예 | — | starts 일시 |
| ends_at | body | date | 예 | — | ends 일시 |
| is_visible | body | boolean | 아니오 | — | visible 여부 |
| discount_type | body | string | 예 | — | 세일 기본 할인 방식 (`price` 세일가 · `rate` 정율 · `fixed` 1개당 정액). 상품 줄의 `discount_type` 이 비면 이 방식을 따른다 |
| grade_rates | body | array | 아니오 | max 20 | 등급별 추가 할인 줄 `[{grade_id, discount_type, rate, amount, max_discount_amount}]` (`discount_type` 은 `rate`·`fixed`, 정율이면 `rate` 0~100, 정액이면 `amount` 필수, `max_discount_amount` 0·빈칸은 무제한) |
| exclusive | body | boolean | 아니오 | — | 다른 할인과 중복 불가. 켜면 같은 상품에 기획전 할인과 함께 적용하지 않는다 |
| coupon_blocked | body | boolean | 아니오 | — | 쿠폰 사용 제한. 켜면 이 세일이 적용된 상품 줄에는 쿠폰을 쓸 수 없다 |
| quota_mode | body | string | 예 | — | 수량 방식 (`none` 제한 없음 · `limited` 한정 수량 — 상품 줄마다 `quota` 필수) |
| sold_out_action | body | string | 예 | — | 한정 수량 소진 시 동작 (`end_sale` 목록에서 숨김 — 다 팔린 상품을 공개 세일 목록·상세 상품 카드에서 빼고 세일가 중단 · `regular_price` 정가로 판매 — 목록에 두고 원래 가격으로 판매) |
| per_user_limit | body | integer | 아니오 | min 1, max 9999 | 1인 구매 한도(개, 세일 전체 수량 합). 비우면 제한 없음. 비회원은 비회원 키 기준으로 센다 |
| allow_guest | body | boolean | 아니오 | — | 비회원 구매 허용. 끄면 비회원에게는 세일가를 적용하지 않는다 |
| badge_text | body | array | 아니오 | — | 상품에 붙는 배지 문구 (다국어, 언어별 최대 20자) |
| notify_enabled | body | boolean | 아니오 | — | 시작 알림 신청 받기 여부 (켜면 공개 화면에서 시작 알림을 신청할 수 있다) |
| rounding | body | array | 아니오 | — | 통화별 할인 금액 절사 규칙 `{통화코드: {unit, method}}` (`method` 는 `floor`·`round`·`ceil`). 비우면 통화 설정의 끝자리 규칙을 따른다 |
| products | body | array | 예 | min 1, max 500 | 세일 상품 줄 `[{product_id, discount_type, sale_price, discount_rate, discount_amount, max_discount_amount, quota, sort_order}]`. 줄 방식(비면 세일 방식)에 맞는 값이 있어야 하며, 기간이 겹치는 다른 세일과 같은 상품은 422 |
| conditions | body | array | 아니오 | — | 공통 할인 조건 묶음 (비우면 조건 없이 세일 상품 전체에 적용) |
| conditions.targets | body | array | 아니오 | — | 적용 대상. 모두 비면 전체 상품, 여러 종류를 채우면 하나라도 맞으면 대상(OR), 카테고리는 하위 카테고리 포함 |
| conditions.targets.product_ids | body | array | 아니오 | max 500 | product 식별자 배열 |
| conditions.targets.category_ids | body | array | 아니오 | max 500 | category 식별자 배열 |
| conditions.targets.exhibition_ids | body | array | 아니오 | max 500 | exhibition 식별자 배열 |
| conditions.targets.brand_ids | body | array | 아니오 | max 500 | brand 식별자 배열 |
| conditions.targets.label_ids | body | array | 아니오 | max 500 | label 식별자 배열 |
| conditions.excludes | body | array | 아니오 | — | 제외 대상 (상품·카테고리·브랜드). 대상에 해당해도 여기에 맞으면 뺀다 |
| conditions.excludes.product_ids | body | array | 아니오 | max 500 | product 식별자 배열 |
| conditions.excludes.category_ids | body | array | 아니오 | max 500 | category 식별자 배열 |
| conditions.excludes.brand_ids | body | array | 아니오 | max 500 | brand 식별자 배열 |
| conditions.exclude_already_discounted | body | boolean | 아니오 | — | 이미 할인 중인 상품(정가 > 판매가) 제외 |
| conditions.period | body | array | 아니오 | — | 적용 기간 `{from, to}` (사이트 시간대, `to` 는 `from` 이후) |
| conditions.period.from | body | date | 아니오 | — | 조회 시작 값 (기간/범위 하한) |
| conditions.period.to | body | date | 아니오 | — | 조회 종료 값 (기간/범위 상한) |
| conditions.recurrence | body | array | 아니오 | — | 반복 조건 `{type, days}` |
| conditions.recurrence.type | body | string | 아니오 | — | 반복 방식 (`none` 반복 없음 · `monthly_days` 매월 지정일 · `weekdays` 지정 요일) |
| conditions.recurrence.days | body | array | 아니오 | max 31 | 반복 날짜. `monthly_days` 는 일(1~31), `weekdays` 는 ISO 요일(1 월요일 ~ 7 일요일) |
| conditions.time_window | body | array | 아니오 | — | 적용 시간대 `{from, to}` (`H:i`, 사이트 시간대, 종료 시각 미포함, 자정을 넘는 구간 허용) |
| conditions.time_window.from | body | date | 아니오 | — | 조회 시작 값 (기간/범위 하한) |
| conditions.time_window.to | body | date | 아니오 | — | 조회 종료 값 (기간/범위 상한) |
| conditions.birthday_month | body | boolean | 아니오 | — | 켜면 생일 달 회원에게만 적용 (비회원 제외) |
| conditions.min_amount | body | number | 아니오 | min 0, max 999999999 | 최소 주문 금액. 대상 줄의 판매가 할인 전 소계 합으로 판정하며, 목록·상세 가격 견적에는 적용하지 않는다 |
| conditions.min_quantity | body | integer | 아니오 | min 0, max 100000 | 최소 주문 수량. 대상 줄의 수량 합으로 판정하며, 목록·상세 가격 견적에는 적용하지 않는다 |
| conditions.max_discount_per_order | body | number | 아니오 | min 0, max 999999999 | 주문당 최대 할인 금액 (0·빈칸은 무제한) |
| conditions.max_discount_per_member_month | body | number | 아니오 | min 0, max 999999999 | 회원 월 최대 할인 금액 (회원별 한 달 누적 할인 상한, 0·빈칸은 무제한) |
| conditions.payment_methods | body | array | 아니오 | max 50 | 결제수단 조건 (결제수단 ID 목록). 결제수단을 고르기 전과 목록·상세 가격 견적에서는 불충족 |
| conditions.shipping_countries | body | array | 아니오 | max 300 | 배송 국가 조건 (ISO 2자리 국가 코드). 목록·상세 가격 견적에서는 불충족 |
| conditions.devices | body | array | 아니오 | max 3 | 기기 조건 (`desktop`·`mobile`·`tablet`) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.time_sale.store_validation_rules`).

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/time-sales HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "name": [
        "예시 이름"
    ],
    "description": [
        "예시 내용입니다."
    ],
    "starts_at": "2026-01-01",
    "ends_at": "2026-01-01",
    "is_visible": true,
    "discount_type": "예시값",
    "grade_rates": [
        "예시값"
    ],
    "exclusive": true,
    "coupon_blocked": true,
    "quota_mode": "예시값",
    "sold_out_action": "예시값",
    "per_user_limit": 1,
    "allow_guest": true,
    "badge_text": [
        "예시값"
    ],
    "notify_enabled": true,
    "rounding": [
        "예시값"
    ],
    "products": [
        "예시값"
    ],
    "conditions": [
        "예시값"
    ],
    "conditions.targets": [
        "예시값"
    ],
    "conditions.targets.product_ids": [
        "예시값"
    ],
    "conditions.targets.category_ids": [
        "예시값"
    ],
    "conditions.targets.exhibition_ids": [
        "예시값"
    ],
    "conditions.targets.brand_ids": [
        "예시값"
    ],
    "conditions.targets.label_ids": [
        "예시값"
    ],
    "conditions.excludes": [
        "예시값"
    ],
    "conditions.excludes.product_ids": [
        "예시값"
    ],
    "conditions.excludes.category_ids": [
        "예시값"
    ],
    "conditions.excludes.brand_ids": [
        "예시값"
    ],
    "conditions.exclude_already_discounted": true,
    "conditions.period": [
        "예시값"
    ],
    "conditions.period.from": "2026-01-01",
    "conditions.period.to": "2026-01-01",
    "conditions.recurrence": [
        "예시값"
    ],
    "conditions.recurrence.type": "예시값",
    "conditions.recurrence.days": [
        "예시값"
    ],
    "conditions.time_window": [
        "예시값"
    ],
    "conditions.time_window.from": "2026-01-01",
    "conditions.time_window.to": "2026-01-01",
    "conditions.birthday_month": true,
    "conditions.min_amount": 1,
    "conditions.min_quantity": 1,
    "conditions.max_discount_per_order": 1,
    "conditions.max_discount_per_member_month": 1,
    "conditions.payment_methods": [
        "예시값"
    ],
    "conditions.shipping_countries": [
        "KR"
    ],
    "conditions.devices": [
        "예시값"
    ]
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (만든 세일 객체 — 상품 줄 포함, 상태 201). 전체 필드는 GET `admin/time-sales/{id}` 응답 필드 표 와 같고 여기서는 주요 필드만 적습니다._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `24` | 타임세일 ID (기본 키) |
| name | object | `{"ko":"연말 반짝 세일","en":"Year-end flash sale"}` | 이름 (로케일별 값 객체) |
| starts_at / ends_at | string | `2026-12-24T01:00:00+00:00` | 기간 (ISO 8601) — 표시값은 `starts_at_display`·`ends_at_display` |
| status | string | `upcoming` | 상태 (`upcoming`·`ongoing`·`ended`) — 라벨은 `status_label` |
| is_visible | boolean | `true` | 공개 목록 노출 여부 |
| discount_type | string | `rate` | 세일 기본 할인 방식 (`price`·`rate`·`fixed`) |
| products | array | `[{"product_id":282,…}]` | 상품 줄 목록 — 줄 필드는 상세(GET `admin/time-sales/{id}`) 표 참조 |
| abilities | object | `{"can_update":true,"can_delete":true,"can_create":true}` | 현재 사용자가 이 세일에 수행 가능한 작업 불리언 맵 |

**응답 예시**

```http
HTTP/1.1 201
```

```json
{
    "success": true,
    "message": "타임세일을 만들었습니다.",
    "data": {
        "id": 24,
        "name": {
            "ko": "연말 반짝 세일",
            "en": "Year-end flash sale"
        },
        "name_localized": "연말 반짝 세일",
        "description": {
            "ko": "하루 한정 특가",
            "en": "One-day special"
        },
        "starts_at": "2026-12-24T01:00:00+00:00",
        "ends_at": "2026-12-25T01:00:00+00:00",
        "starts_at_display": "2026-12-24 10:00:00",
        "ends_at_display": "2026-12-25 10:00:00",
        "status": "upcoming",
        "status_label": "예정",
        "remaining_seconds": null,
        "badge_text": {
            "ko": "반짝특가",
            "en": "Flash"
        },
        "quota_mode": "limited",
        "quota_total": null,
        "quota_remaining": null,
        "per_user_limit": 2,
        "allow_guest": true,
        "products_count": 1,
        "is_visible": true,
        "subscriptions_count": null,
        "discount_type": "rate",
        "grade_rates": [
            {
                "grade_id": 3,
                "discount_type": "rate",
                "rate": 5,
                "max_discount_amount": null
            }
        ],
        "conditions": null,
        "exclusive": false,
        "coupon_blocked": true,
        "sold_out_action": "end_sale",
        "notify_enabled": true,
        "rounding": null,
        "products": [
            {
                "product_id": 282,
                "name": "겨울 니트 머플러",
                "product_code": "GGK6A9N8PXNR35OQ",
                "thumbnail_url": "/api/modules/sirsoft-ecommerce/product-image/7df7761cdf16",
                "selling_price": "29000.00",
                "discount_type": null,
                "sale_price": null,
                "discount_rate": "20.00",
                "discount_amount": null,
                "max_discount_amount": null,
                "quota": 50,
                "sort_order": 0
            }
        ],
        "abilities": {
            "can_update": true,
            "can_delete": true,
            "can_create": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.time-sales.create`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.admin.time-sales.store` · **권한**: `time-sales.create`

| 이름 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- |
| name | object | 예 | 기본 언어 필수, 최대 100자 | 이름 |
| description | object | 아니오 | 최대 500자 | 설명 |
| starts_at / ends_at | datetime | 예 | ends_at > starts_at | 기간 — 사이트 시간대로 읽어 UTC 로 저장한다(`Y-m-d\TH:i` 또는 `Y-m-d H:i:s`). 오프셋이 붙은 값은 그 오프셋대로 읽는다. 수정 화면은 `starts_at_display`·`ends_at_display` 를 되보낸다 |
| is_visible | boolean | 아니오 | — | 공개 목록 노출 |
| discount_type | string | 예 | price, rate, fixed | 기본 방식 — 줄 방식(`products[].discount_type`)이 없는 상품줄이 따른다. 세일가 · 정율 · 1개당 정액 |
| grade_rates[] | array | 아니오 | 최대 20 — `grade_id`(있는 등급)·`discount_type`(rate·fixed, 생략 시 rate)·`rate`(0~100, rate 필수)·`amount`(0 이상, fixed 필수)·`max_discount_amount`(0 이상, 생략·null 이면 무제한) | 등급 추가 할인 — 줄마다 율·1개당 정액 혼합. 최대 할인액은 그 등급이 주문 한 건에서 받는 추가 할인의 상한 |
| conditions | object | 아니오 | 판매가 할인 공통 조건 | 대상·제외·요일·시간대·결제수단 등 |
| exclusive | boolean | 아니오 | — | 다른 판매가 할인과 중복 불가 |
| coupon_blocked | boolean | 아니오 | — | 쿠폰 사용 차단 |
| quota_mode | string | 예 | none, limited | 한정 수량 |
| sold_out_action | string | 예 | end_sale, regular_price | 한정 수량 소진 뒤 — `end_sale` 은 다 팔린 상품을 공개 세일 목록·상세의 `products` 에서 뺀다(목록에서 숨김), `regular_price` 는 남기고 원래 가격으로 견적한다 |
| per_user_limit | integer | 아니오 | 1~9999 | 1인 한도 |
| allow_guest | boolean | 아니오 | — | 비회원 세일가 |
| badge_text | object | 아니오 | 최대 20자 | 배지 문구 |
| notify_enabled | boolean | 아니오 | — | 시작 알림 신청 받기 |
| rounding[] | array | 아니오 | `unit`·`method`(floor·round·ceil) | 끝자리 처리 |
| products[] | array | 예 | 1개 이상 — `product_id`(삭제 안 된 상품, 중복 불가)·`discount_type`(price·rate·fixed, 생략·null 이면 세일 `discount_type` — 상품별 할인 방식)·`sale_price`(줄 방식 price 필수)·`discount_rate`(줄 방식 rate 필수)·`discount_amount`(줄 방식 fixed 필수, 1개당)·`max_discount_amount`(줄 방식 rate·fixed, 이 상품이 주문 한 건에서 받는 세일 할인의 상한, 생략·null 이면 무제한)·`quota`(limited 필수)·`sort_order` | 상품줄 |

> 이 엔드포인트는 확장이 데이터를 바꿀 수 있습니다 (`sirsoft-ecommerce.time_sale.filter_create_data`, 훅 `time_sale.before_create`/`after_create`).

**응답**: 만든 세일 객체(201). **에러 응답**: 401 · 403 · 422(검증, 기간 겹침 `time_sale_overlap`).

### GET /api/modules/sirsoft-ecommerce/admin/time-sales/overlaps
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.time-sales.overlaps -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.time-sales.overlaps`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\TimeSaleController@overlaps`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.time-sales.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| starts_at | query | datetime | 예 | 사이트 시간대 | 기간 시작 |
| ends_at | query | datetime | 예 | starts_at 이후 | 기간 끝 |
| except_id | query | integer | 아니오 | 1 이상(있는지는 보지 않음 — 없는 ID 면 뺄 것이 없다) | 수정 중인 세일(자기 자신 제외) |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/time-sales/overlaps?starts_at=2026-01-01&ends_at=2026-01-01&except_id=1 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (기간이 겹치는 다른 세일에 이미 든 상품 — 없으면 `products` 가 빈 배열)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| products | array | `[{"product_id":282,"time_sale_name":"연말 반짝 세일"}]` | 겹치는 상품 목록 |
| products[].product_id | integer | `282` | 상품 ID |
| products[].time_sale_name | string | `연말 반짝 세일` | 그 상품이 든 겹치는 세일의 이름 (현재 로케일) — 상품 고르기 창 「다른 세일과 기간 겹침」 배지 값 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "타임세일을 불러왔습니다.",
    "data": {
        "products": [
            {
                "product_id": 282,
                "time_sale_name": "연말 반짝 세일"
            },
            {
                "product_id": 291,
                "time_sale_name": "주말 특가"
            }
        ]
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.time-sales.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.admin.time-sales.overlaps` · **권한**: `time-sales.read`
- 상품 고르기 창의 「다른 세일과 기간 겹침」 배지 값. 기간이 겹치는 다른 세일에 이미 든 상품을 준다.

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| starts_at | query | datetime | 예 | 사이트 시간대 | 기간 시작 |
| ends_at | query | datetime | 예 | starts_at 이후 | 기간 끝 |
| except_id | query | integer | 아니오 | 1 이상(있는지는 보지 않음 — 없는 ID 면 뺄 것이 없다) | 수정 중인 세일(자기 자신 제외) |

**응답**: `products[]`(`product_id`·`time_sale_name`). 401 · 403 · 422.

### PATCH /api/modules/sirsoft-ecommerce/admin/time-sales/bulk-visibility
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.time-sales.bulk-visibility -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.time-sales.bulk-visibility`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\TimeSaleController@bulkVisibility`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.time-sales.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| ids | body | array | 예 | min 1, max 100 | 대상 리소스 식별자 배열 (대량 작업 대상) |
| is_visible | body | boolean | 예 | — | visible 여부 |

**요청 예시**

```http
PATCH /api/modules/sirsoft-ecommerce/admin/time-sales/bulk-visibility HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "ids": [
        "예시값"
    ],
    "is_visible": true
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (노출 여부를 바꾼 건수)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| count | integer | `3` | 노출 여부를 바꾼 세일 수 (메시지의 `:count` 에도 쓰인다) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "타임세일 3건의 노출 여부를 바꿨습니다.",
    "data": {
        "count": 3
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.time-sales.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.admin.time-sales.bulk-visibility` · **권한**: `time-sales.update`
- **요청**: `ids[]`(1~100, 삭제 안 된 세일)·`is_visible`(boolean). 목록 일괄 변경 「노출 켜기·끄기」.
- **응답**: `count`(바꾼 세일 수). 수정 훅(`time_sale.filter_update_data`·`before_update`·`after_update`)이 세일마다 돈다. 401 · 403 · 422.

### DELETE /api/modules/sirsoft-ecommerce/admin/time-sales/bulk
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.time-sales.bulk-destroy -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.time-sales.bulk-destroy`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\TimeSaleController@bulkDestroy`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.time-sales.delete`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| ids | query | array | 예 | min 1, max 100 | 대상 리소스 식별자 배열 (대량 작업 대상) |

**요청 예시**

```http
DELETE /api/modules/sirsoft-ecommerce/admin/time-sales/bulk?ids=%EC%98%88%EC%8B%9C%EA%B0%92 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (삭제한 건수)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| count | integer | `2` | 소프트 삭제한 세일 수 (메시지의 `:count` 에도 쓰인다) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "타임세일 2건을 삭제했습니다.",
    "data": {
        "count": 2
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.time-sales.delete`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.admin.time-sales.bulk-destroy` · **권한**: `time-sales.delete`
- **요청**: `ids[]`(1~100). 목록 일괄 변경 「삭제」 — 세일마다 소프트 삭제. **응답**: `count`. 401 · 403 · 422.

### PATCH /api/modules/sirsoft-ecommerce/admin/time-sales/{id}/visibility
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.time-sales.visibility -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.time-sales.visibility`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\TimeSaleController@updateVisibility`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.time-sales.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |
| is_visible | body | boolean | 예 | — | visible 여부 |

**요청 예시**

```http
PATCH /api/modules/sirsoft-ecommerce/admin/time-sales/{id}/visibility HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "is_visible": true
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (노출 여부를 바꾼 뒤 다시 읽은 세일 객체 — 상품 줄 포함). 전체 필드는 GET `admin/time-sales/{id}` 응답 필드 표 와 같고 여기서는 주요 필드만 적습니다._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `24` | 타임세일 ID (기본 키) |
| name | object | `{"ko":"연말 반짝 세일","en":"Year-end flash sale"}` | 이름 (로케일별 값 객체) |
| starts_at / ends_at | string | `2026-12-24T01:00:00+00:00` | 기간 (ISO 8601) — 표시값은 `starts_at_display`·`ends_at_display` |
| status | string | `upcoming` | 상태 (`upcoming`·`ongoing`·`ended`) — 라벨은 `status_label` |
| is_visible | boolean | `false` | 바뀐 공개 목록 노출 여부 |
| discount_type | string | `rate` | 세일 기본 할인 방식 (`price`·`rate`·`fixed`) |
| products | array | `[{"product_id":282,…}]` | 상품 줄 목록 — 줄 필드는 상세(GET `admin/time-sales/{id}`) 표 참조 |
| abilities | object | `{"can_update":true,"can_delete":true,"can_create":true}` | 현재 사용자가 이 세일에 수행 가능한 작업 불리언 맵 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "타임세일 노출 여부를 바꿨습니다.",
    "data": {
        "id": 24,
        "name": {
            "ko": "연말 반짝 세일",
            "en": "Year-end flash sale"
        },
        "name_localized": "연말 반짝 세일",
        "description": {
            "ko": "하루 한정 특가",
            "en": "One-day special"
        },
        "starts_at": "2026-12-24T01:00:00+00:00",
        "ends_at": "2026-12-25T01:00:00+00:00",
        "starts_at_display": "2026-12-24 10:00:00",
        "ends_at_display": "2026-12-25 10:00:00",
        "status": "upcoming",
        "status_label": "예정",
        "remaining_seconds": null,
        "badge_text": {
            "ko": "반짝특가",
            "en": "Flash"
        },
        "quota_mode": "limited",
        "quota_total": null,
        "quota_remaining": null,
        "per_user_limit": 2,
        "allow_guest": true,
        "products_count": 1,
        "is_visible": false,
        "subscriptions_count": null,
        "discount_type": "rate",
        "grade_rates": [
            {
                "grade_id": 3,
                "discount_type": "rate",
                "rate": 5,
                "max_discount_amount": null
            }
        ],
        "conditions": null,
        "exclusive": false,
        "coupon_blocked": true,
        "sold_out_action": "end_sale",
        "notify_enabled": true,
        "rounding": null,
        "products": [
            {
                "product_id": 282,
                "name": "겨울 니트 머플러",
                "product_code": "GGK6A9N8PXNR35OQ",
                "thumbnail_url": "/api/modules/sirsoft-ecommerce/product-image/7df7761cdf16",
                "selling_price": "29000.00",
                "discount_type": null,
                "sale_price": null,
                "discount_rate": "20.00",
                "discount_amount": null,
                "max_discount_amount": null,
                "quota": 50,
                "sort_order": 0
            }
        ],
        "abilities": {
            "can_update": true,
            "can_delete": true,
            "can_create": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.time-sales.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.admin.time-sales.visibility` · **권한**: `time-sales.update`
- **요청**: `is_visible`(boolean, 필수). 목록 행의 노출 스위치. **응답**: 바뀐 세일 객체. 404 · 422.

### GET /api/modules/sirsoft-ecommerce/admin/time-sales/{id}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.time-sales.show -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.time-sales.show`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\TimeSaleController@show`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.time-sales.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/time-sales/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (세일 객체 — 상품 줄 `products[]` 포함. 목록 전용 값 `quota_total`·`quota_remaining`·`subscriptions_count` 는 `null`)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `24` | 타임세일 ID (기본 키) |
| name | object | `{"ko":"연말 반짝 세일","en":"Year-end flash sale"}` | 이름 (로케일별 값 객체) |
| name_localized | string | `연말 반짝 세일` | `name` 의 현재 로케일 해석 값 |
| description | object\|null | `{"ko":"하루 한정 특가","en":"One-day special"}` | 설명 (로케일별 값 객체, 없으면 `null`) |
| starts_at | string | `2026-12-24T01:00:00+00:00` | 시작 일시 (ISO 8601) |
| ends_at | string | `2026-12-25T01:00:00+00:00` | 종료 일시 (ISO 8601) |
| starts_at_display | string | `2026-12-24 10:00:00` | 시작 일시의 사이트 시간대 표시값 (`Y-m-d H:i:s`) — 수정 화면이 그대로 되보낸다 |
| ends_at_display | string | `2026-12-25 10:00:00` | 종료 일시의 사이트 시간대 표시값 (`Y-m-d H:i:s`) |
| status | string | `upcoming` | 상태 (`upcoming` 예정 · `ongoing` 진행 중 · `ended` 종료) |
| status_label | string | `예정` | 상태 라벨 |
| remaining_seconds | integer\|null | `null` | 진행 중(`ongoing`)일 때 종료까지 남은 초. 그 밖의 상태는 `null` |
| badge_text | object\|null | `{"ko":"반짝특가","en":"Flash"}` | 배지 문구 (로케일별 값 객체, 없으면 `null`) |
| quota_mode | string | `limited` | 수량 방식 (`none` 제한 없음 · `limited` 한정 수량) |
| quota_total | null | `null` | 관리자 목록에서만 계산 — 한 건 응답에서는 늘 `null` (줄별 수량은 `products[].quota`) |
| quota_remaining | null | `null` | 관리자 목록에서만 계산 — 한 건 응답에서는 늘 `null` |
| per_user_limit | integer\|null | `2` | 1인 구매 한도(개, 세일 전체 수량 합). `null` 이면 제한 없음 |
| allow_guest | boolean | `true` | 비회원 구매 허용 여부 (`false` 면 비회원에게 세일가 미적용) |
| products_count | integer | `1` | 상품 줄 수 |
| is_visible | boolean | `true` | 공개 목록 노출 여부 |
| subscriptions_count | null | `null` | 알림 신청자 수 — 관리자 목록에서만 센다. 한 건 응답에서는 `null` |
| discount_type | string | `rate` | 세일 기본 할인 방식 (`price` 세일가 · `rate` 정율 · `fixed` 1개당 정액) — 상품 줄 방식이 비면 이 방식 |
| grade_rates | array | `[{"grade_id":3,"discount_type":"rate","rate":5,"max_discount_amount":null}]` | 등급별 추가 할인 줄 (`grade_id`·`discount_type`·`rate` 또는 `amount`·`max_discount_amount`), 없으면 빈 배열 |
| conditions | object\|null | `null` | 공통 할인 조건 묶음 (대상·제외·기간·반복·시간대·금액·결제수단·배송 국가·기기). 없으면 `null` |
| exclusive | boolean | `false` | 다른 판매가 할인과 중복 불가 여부 |
| coupon_blocked | boolean | `true` | 세일 적용 줄의 쿠폰 사용 차단 여부 |
| sold_out_action | string | `end_sale` | 한정 수량 소진 시 동작 (`end_sale` 목록에서 숨김 — 다 팔린 상품을 공개 세일 목록·상세 상품 카드에서 빼고 세일가 중단 · `regular_price` 정가로 판매 — 목록에 두고 원래 가격으로 판매) |
| notify_enabled | boolean | `true` | 시작 알림 신청 받기 여부 |
| rounding | object\|null | `null` | 통화별 할인 금액 절사 규칙 `{통화코드: {unit, method}}`. `null` 이면 통화 설정의 끝자리 규칙 |
| products | array | `[{"product_id":282,…}]` | 상품 줄 목록 (정렬 순서 → ID 순) |
| products[].product_id | integer | `282` | 상품 ID |
| products[].name | string\|null | `겨울 니트 머플러` | 상품명 (현재 로케일) |
| products[].product_code | string\|null | `GGK6A9N8PXNR35OQ` | 상품 코드 |
| products[].thumbnail_url | string\|null | `/api/modules/sirsoft-ecommerce/product-image/7df7761cdf16` | 대표 이미지 URL |
| products[].selling_price | string\|null | `29000.00` | 상품 판매가 (소수 2자리 문자열) |
| products[].discount_type | string\|null | `null` | 줄 할인 방식 (`price`·`rate`·`fixed`), `null` 이면 세일 `discount_type` |
| products[].sale_price | string\|null | `null` | 세일가 (줄 방식 `price`) |
| products[].discount_rate | string\|null | `20.00` | 할인율 % (줄 방식 `rate`) |
| products[].discount_amount | string\|null | `null` | 1개당 할인액 (줄 방식 `fixed`) |
| products[].max_discount_amount | string\|null | `null` | 이 상품이 주문 한 건에서 받는 세일 할인 상한 (`null` 무제한) |
| products[].quota | integer\|null | `50` | 한정 수량 (`quota_mode=limited` 일 때) |
| products[].sort_order | integer | `0` | 줄 순서 |
| abilities | object | `{"can_update":true,"can_delete":true,"can_create":true}` | 현재 사용자가 이 세일에 수행 가능한 작업 불리언 맵 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "타임세일을 불러왔습니다.",
    "data": {
        "id": 24,
        "name": {
            "ko": "연말 반짝 세일",
            "en": "Year-end flash sale"
        },
        "name_localized": "연말 반짝 세일",
        "description": {
            "ko": "하루 한정 특가",
            "en": "One-day special"
        },
        "starts_at": "2026-12-24T01:00:00+00:00",
        "ends_at": "2026-12-25T01:00:00+00:00",
        "starts_at_display": "2026-12-24 10:00:00",
        "ends_at_display": "2026-12-25 10:00:00",
        "status": "upcoming",
        "status_label": "예정",
        "remaining_seconds": null,
        "badge_text": {
            "ko": "반짝특가",
            "en": "Flash"
        },
        "quota_mode": "limited",
        "quota_total": null,
        "quota_remaining": null,
        "per_user_limit": 2,
        "allow_guest": true,
        "products_count": 1,
        "is_visible": true,
        "subscriptions_count": null,
        "discount_type": "rate",
        "grade_rates": [
            {
                "grade_id": 3,
                "discount_type": "rate",
                "rate": 5,
                "max_discount_amount": null
            }
        ],
        "conditions": null,
        "exclusive": false,
        "coupon_blocked": true,
        "sold_out_action": "end_sale",
        "notify_enabled": true,
        "rounding": null,
        "products": [
            {
                "product_id": 282,
                "name": "겨울 니트 머플러",
                "product_code": "GGK6A9N8PXNR35OQ",
                "thumbnail_url": "/api/modules/sirsoft-ecommerce/product-image/7df7761cdf16",
                "selling_price": "29000.00",
                "discount_type": null,
                "sale_price": null,
                "discount_rate": "20.00",
                "discount_amount": null,
                "max_discount_amount": null,
                "quota": 50,
                "sort_order": 0
            }
        ],
        "abilities": {
            "can_update": true,
            "can_delete": true,
            "can_create": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.time-sales.read`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.admin.time-sales.show` · **권한**: `time-sales.read`
- **응답**: 세일 객체(상품줄 포함). 없는 세일 404.

### PUT /api/modules/sirsoft-ecommerce/admin/time-sales/{id}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.time-sales.update -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.time-sales.update`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\TimeSaleController@update`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.time-sales.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |
| name | body | array | 예 | — | 대상의 이름/명칭 |
| description | body | array | 아니오 | — | 설명 |
| starts_at | body | date | 예 | — | starts 일시 |
| ends_at | body | date | 예 | — | ends 일시 |
| is_visible | body | boolean | 아니오 | — | visible 여부 |
| discount_type | body | string | 예 | — | 세일 기본 할인 방식 (`price` 세일가 · `rate` 정율 · `fixed` 1개당 정액). 상품 줄의 `discount_type` 이 비면 이 방식을 따른다 |
| grade_rates | body | array | 아니오 | max 20 | 등급별 추가 할인 줄 `[{grade_id, discount_type, rate, amount, max_discount_amount}]` (`discount_type` 은 `rate`·`fixed`, 정율이면 `rate` 0~100, 정액이면 `amount` 필수, `max_discount_amount` 0·빈칸은 무제한) |
| exclusive | body | boolean | 아니오 | — | 다른 할인과 중복 불가. 켜면 같은 상품에 기획전 할인과 함께 적용하지 않는다 |
| coupon_blocked | body | boolean | 아니오 | — | 쿠폰 사용 제한. 켜면 이 세일이 적용된 상품 줄에는 쿠폰을 쓸 수 없다 |
| quota_mode | body | string | 예 | — | 수량 방식 (`none` 제한 없음 · `limited` 한정 수량 — 상품 줄마다 `quota` 필수) |
| sold_out_action | body | string | 예 | — | 한정 수량 소진 시 동작 (`end_sale` 목록에서 숨김 — 다 팔린 상품을 공개 세일 목록·상세 상품 카드에서 빼고 세일가 중단 · `regular_price` 정가로 판매 — 목록에 두고 원래 가격으로 판매) |
| per_user_limit | body | integer | 아니오 | min 1, max 9999 | 1인 구매 한도(개, 세일 전체 수량 합). 비우면 제한 없음. 비회원은 비회원 키 기준으로 센다 |
| allow_guest | body | boolean | 아니오 | — | 비회원 구매 허용. 끄면 비회원에게는 세일가를 적용하지 않는다 |
| badge_text | body | array | 아니오 | — | 상품에 붙는 배지 문구 (다국어, 언어별 최대 20자) |
| notify_enabled | body | boolean | 아니오 | — | 시작 알림 신청 받기 여부 (켜면 공개 화면에서 시작 알림을 신청할 수 있다) |
| rounding | body | array | 아니오 | — | 통화별 할인 금액 절사 규칙 `{통화코드: {unit, method}}` (`method` 는 `floor`·`round`·`ceil`). 비우면 통화 설정의 끝자리 규칙을 따른다 |
| products | body | array | 예 | min 1, max 500 | 세일 상품 줄 `[{product_id, discount_type, sale_price, discount_rate, discount_amount, max_discount_amount, quota, sort_order}]`. 줄 방식(비면 세일 방식)에 맞는 값이 있어야 하며, 기간이 겹치는 다른 세일과 같은 상품은 422 |
| conditions | body | array | 아니오 | — | 공통 할인 조건 묶음 (비우면 조건 없이 세일 상품 전체에 적용) |
| conditions.targets | body | array | 아니오 | — | 적용 대상. 모두 비면 전체 상품, 여러 종류를 채우면 하나라도 맞으면 대상(OR), 카테고리는 하위 카테고리 포함 |
| conditions.targets.product_ids | body | array | 아니오 | max 500 | product 식별자 배열 |
| conditions.targets.category_ids | body | array | 아니오 | max 500 | category 식별자 배열 |
| conditions.targets.exhibition_ids | body | array | 아니오 | max 500 | exhibition 식별자 배열 |
| conditions.targets.brand_ids | body | array | 아니오 | max 500 | brand 식별자 배열 |
| conditions.targets.label_ids | body | array | 아니오 | max 500 | label 식별자 배열 |
| conditions.excludes | body | array | 아니오 | — | 제외 대상 (상품·카테고리·브랜드). 대상에 해당해도 여기에 맞으면 뺀다 |
| conditions.excludes.product_ids | body | array | 아니오 | max 500 | product 식별자 배열 |
| conditions.excludes.category_ids | body | array | 아니오 | max 500 | category 식별자 배열 |
| conditions.excludes.brand_ids | body | array | 아니오 | max 500 | brand 식별자 배열 |
| conditions.exclude_already_discounted | body | boolean | 아니오 | — | 이미 할인 중인 상품(정가 > 판매가) 제외 |
| conditions.period | body | array | 아니오 | — | 적용 기간 `{from, to}` (사이트 시간대, `to` 는 `from` 이후) |
| conditions.period.from | body | date | 아니오 | — | 조회 시작 값 (기간/범위 하한) |
| conditions.period.to | body | date | 아니오 | — | 조회 종료 값 (기간/범위 상한) |
| conditions.recurrence | body | array | 아니오 | — | 반복 조건 `{type, days}` |
| conditions.recurrence.type | body | string | 아니오 | — | 반복 방식 (`none` 반복 없음 · `monthly_days` 매월 지정일 · `weekdays` 지정 요일) |
| conditions.recurrence.days | body | array | 아니오 | max 31 | 반복 날짜. `monthly_days` 는 일(1~31), `weekdays` 는 ISO 요일(1 월요일 ~ 7 일요일) |
| conditions.time_window | body | array | 아니오 | — | 적용 시간대 `{from, to}` (`H:i`, 사이트 시간대, 종료 시각 미포함, 자정을 넘는 구간 허용) |
| conditions.time_window.from | body | date | 아니오 | — | 조회 시작 값 (기간/범위 하한) |
| conditions.time_window.to | body | date | 아니오 | — | 조회 종료 값 (기간/범위 상한) |
| conditions.birthday_month | body | boolean | 아니오 | — | 켜면 생일 달 회원에게만 적용 (비회원 제외) |
| conditions.min_amount | body | number | 아니오 | min 0, max 999999999 | 최소 주문 금액. 대상 줄의 판매가 할인 전 소계 합으로 판정하며, 목록·상세 가격 견적에는 적용하지 않는다 |
| conditions.min_quantity | body | integer | 아니오 | min 0, max 100000 | 최소 주문 수량. 대상 줄의 수량 합으로 판정하며, 목록·상세 가격 견적에는 적용하지 않는다 |
| conditions.max_discount_per_order | body | number | 아니오 | min 0, max 999999999 | 주문당 최대 할인 금액 (0·빈칸은 무제한) |
| conditions.max_discount_per_member_month | body | number | 아니오 | min 0, max 999999999 | 회원 월 최대 할인 금액 (회원별 한 달 누적 할인 상한, 0·빈칸은 무제한) |
| conditions.payment_methods | body | array | 아니오 | max 50 | 결제수단 조건 (결제수단 ID 목록). 결제수단을 고르기 전과 목록·상세 가격 견적에서는 불충족 |
| conditions.shipping_countries | body | array | 아니오 | max 300 | 배송 국가 조건 (ISO 2자리 국가 코드). 목록·상세 가격 견적에서는 불충족 |
| conditions.devices | body | array | 아니오 | max 3 | 기기 조건 (`desktop`·`mobile`·`tablet`) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.time_sale.update_validation_rules`).

**요청 예시**

```http
PUT /api/modules/sirsoft-ecommerce/admin/time-sales/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "name": [
        "예시 이름"
    ],
    "description": [
        "예시 내용입니다."
    ],
    "starts_at": "2026-01-01",
    "ends_at": "2026-01-01",
    "is_visible": true,
    "discount_type": "예시값",
    "grade_rates": [
        "예시값"
    ],
    "exclusive": true,
    "coupon_blocked": true,
    "quota_mode": "예시값",
    "sold_out_action": "예시값",
    "per_user_limit": 1,
    "allow_guest": true,
    "badge_text": [
        "예시값"
    ],
    "notify_enabled": true,
    "rounding": [
        "예시값"
    ],
    "products": [
        "예시값"
    ],
    "conditions": [
        "예시값"
    ],
    "conditions.targets": [
        "예시값"
    ],
    "conditions.targets.product_ids": [
        "예시값"
    ],
    "conditions.targets.category_ids": [
        "예시값"
    ],
    "conditions.targets.exhibition_ids": [
        "예시값"
    ],
    "conditions.targets.brand_ids": [
        "예시값"
    ],
    "conditions.targets.label_ids": [
        "예시값"
    ],
    "conditions.excludes": [
        "예시값"
    ],
    "conditions.excludes.product_ids": [
        "예시값"
    ],
    "conditions.excludes.category_ids": [
        "예시값"
    ],
    "conditions.excludes.brand_ids": [
        "예시값"
    ],
    "conditions.exclude_already_discounted": true,
    "conditions.period": [
        "예시값"
    ],
    "conditions.period.from": "2026-01-01",
    "conditions.period.to": "2026-01-01",
    "conditions.recurrence": [
        "예시값"
    ],
    "conditions.recurrence.type": "예시값",
    "conditions.recurrence.days": [
        "예시값"
    ],
    "conditions.time_window": [
        "예시값"
    ],
    "conditions.time_window.from": "2026-01-01",
    "conditions.time_window.to": "2026-01-01",
    "conditions.birthday_month": true,
    "conditions.min_amount": 1,
    "conditions.min_quantity": 1,
    "conditions.max_discount_per_order": 1,
    "conditions.max_discount_per_member_month": 1,
    "conditions.payment_methods": [
        "예시값"
    ],
    "conditions.shipping_countries": [
        "KR"
    ],
    "conditions.devices": [
        "예시값"
    ]
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (저장한 뒤 다시 읽은 세일 객체 — 상품 줄 포함). 전체 필드는 GET `admin/time-sales/{id}` 응답 필드 표 와 같고 여기서는 주요 필드만 적습니다._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `24` | 타임세일 ID (기본 키) |
| name | object | `{"ko":"연말 반짝 세일","en":"Year-end flash sale"}` | 이름 (로케일별 값 객체) |
| starts_at / ends_at | string | `2026-12-24T01:00:00+00:00` | 기간 (ISO 8601) — 표시값은 `starts_at_display`·`ends_at_display` |
| status | string | `upcoming` | 상태 (`upcoming`·`ongoing`·`ended`) — 라벨은 `status_label` |
| is_visible | boolean | `true` | 공개 목록 노출 여부 |
| discount_type | string | `rate` | 세일 기본 할인 방식 (`price`·`rate`·`fixed`) |
| products | array | `[{"product_id":282,…}]` | 상품 줄 목록 — 줄 필드는 상세(GET `admin/time-sales/{id}`) 표 참조 |
| abilities | object | `{"can_update":true,"can_delete":true,"can_create":true}` | 현재 사용자가 이 세일에 수행 가능한 작업 불리언 맵 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "타임세일을 저장했습니다.",
    "data": {
        "id": 24,
        "name": {
            "ko": "연말 반짝 세일",
            "en": "Year-end flash sale"
        },
        "name_localized": "연말 반짝 세일",
        "description": {
            "ko": "하루 한정 특가",
            "en": "One-day special"
        },
        "starts_at": "2026-12-24T01:00:00+00:00",
        "ends_at": "2026-12-25T01:00:00+00:00",
        "starts_at_display": "2026-12-24 10:00:00",
        "ends_at_display": "2026-12-25 10:00:00",
        "status": "upcoming",
        "status_label": "예정",
        "remaining_seconds": null,
        "badge_text": {
            "ko": "반짝특가",
            "en": "Flash"
        },
        "quota_mode": "limited",
        "quota_total": null,
        "quota_remaining": null,
        "per_user_limit": 2,
        "allow_guest": true,
        "products_count": 1,
        "is_visible": true,
        "subscriptions_count": null,
        "discount_type": "rate",
        "grade_rates": [
            {
                "grade_id": 3,
                "discount_type": "rate",
                "rate": 5,
                "max_discount_amount": null
            }
        ],
        "conditions": null,
        "exclusive": false,
        "coupon_blocked": true,
        "sold_out_action": "end_sale",
        "notify_enabled": true,
        "rounding": null,
        "products": [
            {
                "product_id": 282,
                "name": "겨울 니트 머플러",
                "product_code": "GGK6A9N8PXNR35OQ",
                "thumbnail_url": "/api/modules/sirsoft-ecommerce/product-image/7df7761cdf16",
                "selling_price": "29000.00",
                "discount_type": null,
                "sale_price": null,
                "discount_rate": "20.00",
                "discount_amount": null,
                "max_discount_amount": null,
                "quota": 50,
                "sort_order": 0
            }
        ],
        "abilities": {
            "can_update": true,
            "can_delete": true,
            "can_create": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.time-sales.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.admin.time-sales.update` · **권한**: `time-sales.update`
- **요청**: POST 와 같다(자기 자신은 겹침 검사에서 뺀다). 이미 주문에 쓰인 세일가는 주문 스냅샷이라 바꿔도 기존 주문은 그대로다. 404 · 422.

### DELETE /api/modules/sirsoft-ecommerce/admin/time-sales/{id}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.time-sales.destroy -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.time-sales.destroy`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\TimeSaleController@destroy`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.time-sales.delete`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |

**요청 예시**

```http
DELETE /api/modules/sirsoft-ecommerce/admin/time-sales/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_`data` 는 `null` 입니다 — 성공 여부는 `success`·`message` 로 판단합니다._

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "타임세일을 삭제했습니다.",
    "data": null
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.time-sales.delete`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.admin.time-sales.destroy` · **권한**: `time-sales.delete`
- 소프트 삭제. 404.

---

## 사용자 API

권한 키: 목록·상세는 `sirsoft-ecommerce.user-products.read`(비회원 포함), 알림 신청은 `sirsoft-ecommerce.user-time-sale-subscriptions.manage`(회원).

**세일 객체(공개)**: 관리자 객체에서 이름·설명·배지 문구가 현재 언어 문자열이고, 조건·등급 할인율·상품줄 원본 대신 `subscribed`(내 신청 여부)·`notify_enabled`·`products[]`(상품 카드 — 판매가 할인 견적 `sale_price`·`sale_badges` 포함, 정액이 든 할인은 `sale_discount_display`=amount 와 `sale_discount_amount`(_formatted)로 금액 표기)를 싣는다.

### GET /api/modules/sirsoft-ecommerce/time-sales
<!-- @generated:start:api.modules.sirsoft-ecommerce.time-sales.index -->
- **라우트명**: `api.modules.sirsoft-ecommerce.time-sales.index`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Public\TimeSaleController@index`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-ecommerce.user-products.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| status | query | string | 아니오 | — | 상태 필터 (해당 상태의 항목만 조회) |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/time-sales?status=%EC%98%88%EC%8B%9C%EA%B0%92 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_목록 응답: `data.data[]` 배열 항목의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `23` | 기본 키 (내부 식별자) |
| name | string | `E2E-1008 예정 세일` | 대상의 이름/명칭 (다국어 필드는 로케일별 값 객체) |
| name_localized | string | `E2E-1008 예정 세일` | `name` 의 현재 로케일 해석 값 (다국어 필드를 표시용 문자열로 해석) |
| description | null | `null` | 설명 (다국어 필드는 로케일별 값 객체) |
| starts_at | string | `2026-12-20T09:19:00+00:00` | starts 일시 |
| ends_at | string | `2026-12-21T09:19:00+00:00` | ends 일시 |
| starts_at_display | string | `2026-12-20 18:19:00` | 시작 일시의 사이트 시간대 표시값 (`Y-m-d H:i:s`) |
| ends_at_display | string | `2026-12-21 18:19:00` | 종료 일시의 사이트 시간대 표시값 (`Y-m-d H:i:s`) |
| status | string | `ongoing` | 상태 값 (도메인별 상태 집합 — 사람이 읽는 라벨은 status_label, UI 변형은 status_variant 참조) |
| status_label | string | `진행 중` | 상태의 사람이 읽는 라벨 (상태 Enum label() 산물) |
| remaining_seconds | integer | `21724` | 진행 중(`ongoing`)일 때 종료까지 남은 초. 그 밖의 상태는 `null` |
| badge_text | null | `null` | 배지 문구의 현재 로케일 값 (없으면 `null`) |
| quota_mode | string | `none` | 수량 방식 (`none` 제한 없음 · `limited` 한정 수량) |
| quota_total | null | `null` | 한정 수량 세일의 전체 수량 (상품 줄 `quota` 합). 관리자 목록에서만 계산하며 그 밖에는 `null` |
| quota_remaining | null | `null` | 한정 수량 남은 수량 (전체 − 활성 사용 수량, 0 미만 없음). 관리자 목록에서만 계산하며 그 밖에는 `null` |
| per_user_limit | null | `null` | 1인 구매 한도(개, 세일 전체 수량 합). `null` 이면 제한 없음 |
| allow_guest | boolean | `true` | 비회원 구매 허용 여부 (`false` 면 비회원에게 세일가 미적용) |
| products_count | integer | `1` | products 개수 (집계) |
| subscribed | boolean | `false` | 현재 회원의 시작 알림 신청 여부 (비회원은 `false`) |
| notify_enabled | boolean | `true` | 시작 알림 신청 받기 여부 |
| products | array | `[{"id":282,"name":{"ko":"E2E-1008 예정 세일 상품","en":"E2E-100…` | 세일 상품 카드 목록 (상품 목록 응답과 같은 형식, 세일을 반영한 가격 견적 포함) 소진 동작이 `end_sale`(목록에서 숨김)인 세일은 한정 수량이 다 팔린 상품을 빼고, `regular_price`(정가로 판매)는 남겨 원래 가격으로 견적한다. |

**응답 예시**

<!-- @probed -->

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "타임세일을 불러왔습니다.",
    "data": {
        "data": [
            {
                "id": 23,
                "name": "E2E-1008 예정 세일",
                "name_localized": "E2E-1008 예정 세일",
                "description": null,
                "starts_at": "2026-12-20T09:19:00+00:00",
                "...": "(16개 키 생략, 총 21개)"
            },
            {
                "id": 24,
                "name": "[1008-정액] 시험 타임세일",
                "name_localized": "[1008-정액] 시험 타임세일",
                "description": null,
                "starts_at": "2026-12-18T19:40:00+00:00",
                "...": "(16개 키 생략, 총 21개)"
            }
        ],
        "server_time": "2026-12-21T03:16:55+00:00"
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.user-products.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.time-sales.index`
- **요청**: `status`(ongoing·upcoming, 기본 ongoing). **응답**: `data[]`(공개 세일, 최대 50)·`server_time`(응답 순간의 서버 시각 — 화면이 남은 시간을 이 시각으로 센다). 진행 중은 끝나는 순, 예정은 시작 순.

### GET /api/modules/sirsoft-ecommerce/time-sales/{id}
<!-- @generated:start:api.modules.sirsoft-ecommerce.time-sales.show -->
- **라우트명**: `api.modules.sirsoft-ecommerce.time-sales.show`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Public\TimeSaleController@show`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-ecommerce.user-products.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/time-sales/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (공개 세일 객체 + `server_time`)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `24` | 타임세일 ID (기본 키) |
| name | string | `연말 반짝 세일` | 이름 (현재 로케일 문자열) |
| name_localized | string | `연말 반짝 세일` | `name` 과 같은 현재 로케일 해석 값 |
| description | string\|null | `하루 한정 특가` | 설명 (현재 로케일 문자열, 없으면 `null`) |
| starts_at | string | `2026-12-24T01:00:00+00:00` | 시작 일시 (ISO 8601) |
| ends_at | string | `2026-12-25T01:00:00+00:00` | 종료 일시 (ISO 8601) |
| starts_at_display | string | `2026-12-24 10:00:00` | 시작 일시의 사이트 시간대 표시값 (`Y-m-d H:i:s`) |
| ends_at_display | string | `2026-12-25 10:00:00` | 종료 일시의 사이트 시간대 표시값 (`Y-m-d H:i:s`) |
| status | string | `upcoming` | 상태 (`upcoming` 예정 · `ongoing` 진행 중 · `ended` 종료 — 숨기지 않은 끝난 세일도 200) |
| status_label | string | `예정` | 상태 라벨 |
| remaining_seconds | integer\|null | `null` | 진행 중일 때 종료까지 남은 초. 그 밖의 상태는 `null` |
| badge_text | string\|null | `반짝특가` | 배지 문구 (현재 로케일 문자열, 없으면 `null`) |
| quota_mode | string | `limited` | 수량 방식 (`none` 제한 없음 · `limited` 한정 수량) |
| quota_total | null | `null` | 관리자 목록 전용 — 공개 응답에서는 `null` |
| quota_remaining | null | `null` | 관리자 목록 전용 — 공개 응답에서는 `null` |
| per_user_limit | integer\|null | `2` | 1인 구매 한도(개). `null` 이면 제한 없음 |
| allow_guest | boolean | `true` | 비회원 구매 허용 여부 (`false` 면 비회원에게 세일가 미적용) |
| products_count | integer | `1` | 상품 줄 수 |
| subscribed | boolean | `false` | 현재 회원의 시작 알림 신청 여부 (비회원은 `false`) |
| notify_enabled | boolean | `true` | 시작 알림 신청 받기 여부 |
| products | array | `[{"id":282,"name":{"ko":"겨울 니트 머플러",…}]` | 세일 상품 카드 (상품 목록 응답과 같은 형식, 세일을 반영한 가격 견적 `sale_price`·`sale_badges` 등 포함, 목록 노출 불가·등급 숨김 상품 제외) 소진 동작이 `end_sale`(목록에서 숨김)인 세일은 한정 수량이 다 팔린 상품을 빼고, `regular_price`(정가로 판매)는 남겨 원래 가격으로 견적한다. |
| server_time | string | `2026-12-21T03:16:55+00:00` | 응답 순간의 서버 시각 (ISO 8601) — 화면이 남은 시간을 이 시각으로 센다 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "타임세일을 불러왔습니다.",
    "data": {
        "id": 24,
        "name": "연말 반짝 세일",
        "name_localized": "연말 반짝 세일",
        "description": "하루 한정 특가",
        "starts_at": "2026-12-24T01:00:00+00:00",
        "ends_at": "2026-12-25T01:00:00+00:00",
        "starts_at_display": "2026-12-24 10:00:00",
        "ends_at_display": "2026-12-25 10:00:00",
        "status": "upcoming",
        "status_label": "예정",
        "remaining_seconds": null,
        "badge_text": "반짝특가",
        "quota_mode": "limited",
        "quota_total": null,
        "quota_remaining": null,
        "per_user_limit": 2,
        "allow_guest": true,
        "products_count": 1,
        "subscribed": false,
        "notify_enabled": true,
        "products": [
            {
                "id": 282,
                "name": {
                    "ko": "겨울 니트 머플러",
                    "en": "Winter knit muffler"
                },
                "name_localized": "겨울 니트 머플러",
                "product_code": "GGK6A9N8PXNR35OQ",
                "thumbnail_url": "/api/modules/sirsoft-ecommerce/product-image/7df7761cdf16",
                "selling_price": 29000,
                "selling_price_formatted": "29,000원",
                "sale_price": 23200,
                "sale_price_formatted": "23,200원",
                "...": "(상품 카드 나머지 키 생략)"
            }
        ],
        "server_time": "2026-12-21T03:16:55+00:00"
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.user-products.read`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.time-sales.show`
- **응답**: 공개 세일 객체 + `server_time`. 숨김·없는 세일 404 `time_sale_not_found`. 끝난 세일도 숨기지 않았으면 200 이다(`status` 가 `ended`).

### POST /api/modules/sirsoft-ecommerce/user/time-sales/{id}/subscription
<!-- @generated:start:api.modules.sirsoft-ecommerce.user.time-sales.subscribe -->
- **라우트명**: `api.modules.sirsoft-ecommerce.user.time-sales.subscribe`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\User\TimeSaleSubscriptionController@store`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.user-time-sale-subscriptions.manage`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/user/time-sales/{id}/subscription HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (신청 결과)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| subscribed | boolean | `true` | 시작 알림 신청 상태 — 신청은 늘 `true` (같은 세일 재신청도 그대로 성공) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "시작 알림을 신청했어요.",
    "data": {
        "subscribed": true
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.user-time-sale-subscriptions.manage`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.user.time-sales.subscribe`
- 예정 세일에만 된다 — 진행 중·종료면 422 `time_sale_not_upcoming`, 시작 알림을 끈 세일이면 422 `time_sale_notify_disabled`(취소는 된다). 숨김·없는 세일 404 `time_sale_not_found`. 같은 세일 재신청은 그대로 성공. 비회원 401.

### DELETE /api/modules/sirsoft-ecommerce/user/time-sales/{id}/subscription
<!-- @generated:start:api.modules.sirsoft-ecommerce.user.time-sales.unsubscribe -->
- **라우트명**: `api.modules.sirsoft-ecommerce.user.time-sales.unsubscribe`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\User\TimeSaleSubscriptionController@destroy`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.user-time-sale-subscriptions.manage`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |

**요청 예시**

```http
DELETE /api/modules/sirsoft-ecommerce/user/time-sales/{id}/subscription HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (취소 결과)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| subscribed | boolean | `false` | 시작 알림 신청 상태 — 취소는 늘 `false` (신청이 없어도 성공) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "시작 알림 신청을 취소했어요.",
    "data": {
        "subscribed": false
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.user-time-sale-subscriptions.manage`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.user.time-sales.unsubscribe`
- 신청 취소. 신청이 없어도 성공. 숨김·없는 세일 404 `time_sale_not_found`. 비회원 401.

> 상품 상세(`GET products/{id}`)는 그 상품이 든 가장 이른 예정 세일을 `upcoming_time_sale` `{id, name, starts_at, starts_at_display, notify_enabled, subscribed}` 로 싣는다(없으면 null). 진행 중인 한정 수량 세일이 있으면 `time_sale_quota` `{time_sale_id, quota, remaining, sold_out}`(남은 수량 = 세일 수량 − 할인 사용 원장 활성 사용량, 없으면 null)도 싣는다 — 다 팔리면 화면이 「세일 수량이 모두 팔렸어요」 를 보인다.
