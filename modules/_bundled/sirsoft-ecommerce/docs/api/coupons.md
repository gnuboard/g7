# Coupons API 레퍼런스

> **소유**: module `sirsoft-ecommerce` · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 이 문서는 실제 API 호출로 실측한 Coupons 엔드포인트 레퍼런스입니다
2. 각 엔드포인트: 메서드/URI/권한 + 요청 파라미터 표 + 요청 예시(curl) + 실측 응답 필드 표 + 응답 예시(envelope)
3. 응답 필드의 예시값·응답 예시 JSON 은 실제 호출 응답에서 관측된 값입니다
4. 갱신: 코드 변경 후 php artisan api:docgen 재실행
5. 설명(TODO) 칸은 사람이 채웁니다
```

---


### GET /api/modules/sirsoft-ecommerce/coupons/downloadable
<!-- @generated:start:api.modules.sirsoft-ecommerce.coupons.downloadable -->
- **라우트명**: `api.modules.sirsoft-ecommerce.coupons.downloadable`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Public\PublicCouponController@zone`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-ecommerce.user-products.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| page | query | integer | 아니오 | min 1 | 쪽 번호 |
| per_page | query | integer | 아니오 | min 1, max 48 | 쪽당 항목 수 (기본 12) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.coupon.public_zone_validation_rules`).

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/coupons/downloadable?page=1&per_page=1 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_목록 응답: `data.data[]` 배열 항목의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id · coupon_id | integer | `41` | 쿠폰 식별자 (받기 API 에 쓰는 값) |
| localized_name · localized_description | string | `주말 5% 할인` | 현재 로케일의 쿠폰명·설명 |
| target_type · target_type_short_label · target_scope | string | `product_amount` · `상품` · `all` | 적용 대상과 범위 |
| discount_type · discount_value · discount_max_amount | string·number | `rate` · `5` · `5000` | 혜택 |
| min_order_amount · min_order_amount_formatted | number·string | `0` · `0원` | 최소 주문금액 |
| benefit_formatted · multi_currency_* | string·object | `5% 할인` | 혜택 문구와 통화별 환산 맵 (회원용 받기 목록과 같은 모양) |
| id | integer | `97` | 기본 키 (내부 식별자) |
| coupon_id | integer | `97` | coupon 식별자 (연관 리소스 참조) |
| localized_name | string | `카테고리 배송비 3,000원 할인` | `name` 의 현재 로케일 해석 값 (다국어 필드를 표시용 문자열로 해석) |
| localized_description | string | `특정 카테고리 배송비 할인` | `description` 의 현재 로케일 해석 값 (다국어 필드를 표시용 문자열로 해석) |
| target_type | string | `shipping_fee` | 할인 적용 대상 (product_amount=상품금액, order_amount=주문금액, shipping_fee=배송비) |
| target_type_short_label | string | `배송비` | `target_type_short` 값의 사람이 읽는 라벨 (현지화/Enum 파생) |
| target_scope | string | `categories` | 적용 범위 (all=전체 상품, products=특정 상품, categories=특정 카테고리). 주문금액·배송비 쿠폰은 주문 전체에 적용되어 새로 저장하면 늘 `all` 이다 |
| discount_type | string | `fixed` | 혜택 유형 (fixed=정액 할인, rate=정률(%) 할인) |
| discount_value | string | `3000.00` | 혜택값 (정액이면 할인 금액, 정률이면 할인율 %) |
| discount_max_amount | string | `3000.00` | 정률 할인 시 최대 할인 금액 상한 (없으면 null) |
| min_order_amount | string | `20000.00` | 쿠폰 적용 최소 주문금액 (미만 주문에는 사용 불가) |
| min_order_amount_formatted | string | `20,000원` | `min_order_amount` 값의 표시용 포맷 문자열 (통화/용량/일시 등 로케일·단위 포맷) |
| benefit_formatted | string | `3,000원 할인` | `benefit` 값의 표시용 포맷 문자열 (통화/용량/일시 등 로케일·단위 포맷) |
| multi_currency_benefit_formatted | object | `{"KRW":"3,000원 할인","USD":"$2.55 할인","JPY":"¥345 할인","CNY"…` | `multi_currency_benefit` 값의 표시용 포맷 문자열 (통화/용량/일시 등 로케일·단위 포맷) |
| multi_currency_discount_value | object | `{"KRW":{"price":3000,"formatted":"3,000원","is_default":tr…` | 정액 할인 금액의 통화별 환산 맵 `{통화: {price, formatted, is_default}}` (정률이면 null) |
| multi_currency_min_order_amount | object | `{"KRW":{"price":20000,"formatted":"20,000원","is_default":…` | 최소 주문금액의 통화별 환산 맵 (최소 주문금액이 0 이면 null) |
| multi_currency_discount_max_amount | object | `{"KRW":{"price":3000,"formatted":"3,000원","is_default":tr…` | 최대 할인 금액의 통화별 환산 맵 (상한이 없으면 null) |
| is_combinable | boolean | `true` | 다른 쿠폰과 함께 쓸 수 있는지 |
| valid_type · valid_days · valid_to · valid_period_formatted | string·number | `period` · `null` · `2026-12-31T…` · `~ 2026-12-31` | 사용 기한 |
| valid_type | string | `period` | 유효기간 유형 (period=기간지정, days_from_issue=발급일로부터 N일) |
| valid_days | integer | `14` | 발급일로부터 유효한 일수 (valid_type=days_from_issue 인 경우) |
| valid_to | string | `2027-02-08T07:20:44+00:00` | 유효기간 종료 시각 (ISO 8601, 기간지정 쿠폰) |
| valid_period_formatted | string | `2026-12-10 ~ 2027-02-08` | `valid_period` 값의 표시용 포맷 문자열 (통화/용량/일시 등 로케일·단위 포맷) |
| remaining_quantity | integer\|null | `120` | 남은 발급 수량 (무제한이면 null) |
| is_downloaded · user_issued_count | boolean·integer | `false` · `0` | **토큰을 실은 로그인 회원 응답에만** — 이미 받았는지·받은 수 |
| is_downloaded | boolean | `false` | downloaded 여부 |
| user_issued_count | integer | `0` | user issued 개수 (집계) |

**응답 예시**

<!-- @probed -->

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "쿠폰존 목록을 불러왔습니다.",
    "data": {
        "current_page": 1,
        "data": [
            {
                "id": 97,
                "coupon_id": 97,
                "localized_name": "카테고리 배송비 3,000원 할인",
                "localized_description": "특정 카테고리 배송비 할인",
                "target_type": "shipping_fee",
                "...": "(20개 키 생략, 총 25개)"
            },
            {
                "id": 93,
                "coupon_id": 93,
                "localized_name": "배송비 50% 할인",
                "localized_description": "배송비 반값 할인",
                "target_type": "shipping_fee",
                "...": "(20개 키 생략, 총 25개)"
            },
            "... (총 11건 중 2건 표시)"
        ],
        "first_page_url": "https://api.example.com/api/modules/sirsoft-ecommerce/coupons/downloadable?page=1",
        "from": 1,
        "last_page": 1,
        "...": "(8개 키 생략, 총 13개)"
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthorized | 비회원이고 guest 역할에 요구 권한(`sirsoft-ecommerce.user-products.read`)이 없는 경우 (`auth.guest_permission_denied`) |
| 403 | Forbidden | 로그인 회원에게 요구 권한(`sirsoft-ecommerce.user-products.read`)이 없는 경우 (`auth.permission_denied`) |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 429 | Too Many Requests | 분당 요청 제한(`throttle:sirsoft-ecommerce.public-coupons`)을 넘은 경우 |
| 500 | Internal Server Error | 처리 중 예기치 않은 예외가 난 경우 (`messages.coupon.zone_fetch_failed` — 「쿠폰존 목록을 불러오지 못했습니다.」) |

<!-- @generated:end -->

- **라우트명**: `api.modules.sirsoft-ecommerce.coupons.downloadable`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Public\PublicCouponController@zone`
- **인증/권한**: `optional.sanctum` (비회원도 호출) + `throttle:sirsoft-ecommerce.public-coupons`(분당 60회) + `permission:user,sirsoft-ecommerce.user-products.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| page | query | integer | 아니오 | min 1 | 쪽 번호 |
| per_page | query | integer | 아니오 | min 1, max 48 | 쪽당 항목 수 (기본 12) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.coupon.public_zone_validation_rules`).

**응답 필드** (`data` 내부)

_목록 응답(paginator): `data.data[]` 항목은 허용 목록 리소스(`DownloadableCouponResource`)가 정한 표시 칸만 싣는다 — 등록자·발급 수·발급 알림 설정 같은 내부 칸은 없다._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id · coupon_id | integer | `41` | 쿠폰 식별자 (받기 API 에 쓰는 값) |
| localized_name · localized_description | string | `주말 5% 할인` | 현재 로케일의 쿠폰명·설명 |
| target_type · target_type_short_label · target_scope | string | `product_amount` · `상품` · `all` | 적용 대상과 범위 |
| discount_type · discount_value · discount_max_amount | string·number | `rate` · `5` · `5000` | 혜택 |
| min_order_amount · min_order_amount_formatted | number·string | `0` · `0원` | 최소 주문금액 |
| benefit_formatted · multi_currency_* | string·object | `5% 할인` | 혜택 문구와 통화별 환산 맵 (회원용 받기 목록과 같은 모양) |
| is_combinable | boolean | `true` | 다른 쿠폰과 함께 쓸 수 있는지 |
| valid_type · valid_days · valid_to · valid_period_formatted | string·number | `period` · `null` · `2026-12-31T…` · `~ 2026-12-31` | 사용 기한 |
| remaining_quantity | integer\|null | `120` | 남은 발급 수량 (무제한이면 null) |
| is_downloaded · user_issued_count | boolean·integer | `false` · `0` | **토큰을 실은 로그인 회원 응답에만** — 이미 받았는지·받은 수 |

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthorized | 비회원이고 guest 역할에 요구 권한(`sirsoft-ecommerce.user-products.read`)이 없는 경우 (`auth.guest_permission_denied`) |
| 403 | Forbidden | 로그인 회원에게 요구 권한(`sirsoft-ecommerce.user-products.read`)이 없는 경우 (`auth.permission_denied`) |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 429 | Too Many Requests | 분당 요청 제한(`throttle:sirsoft-ecommerce.public-coupons`)을 넘은 경우 |
| 500 | Internal Server Error | 처리 중 예기치 않은 예외가 난 경우 (`messages.coupon.zone_fetch_failed` — 「쿠폰존 목록을 불러오지 못했습니다.」) |

**설명**

로그인한 회원에게는 응답 `data.receivable_count` 에 아직 받지 않은 쿠폰의 전체 수가 실리며, 쪽과 무관합니다. 쿠폰존 화면이 쓰는 받을 수 있는 쿠폰 목록(1.4.1). 회원용 `user/coupons/downloadable` 과 같은 쿠폰(다운로드·수동 조건·발급중·발급기간 안)·같은 정렬이다. 비회원이면 받은 여부 없이, 토큰을 실은 로그인 회원이면 받은 여부(`is_downloaded`)를 함께 준다 — 쿠폰존 화면은 로그인 확인 전후로 주소를 바꾸지 않고 이 한 주소를 `auth_mode=optional` 로 부른다. 받기는 회원용 `POST user/coupons/{couponId}/download` 다. 1.5.0 부터 대상 등급(`target_grade_ids`)이 정해진 쿠폰은 그 등급 회원에게만 실린다 — 다른 등급 회원과 비회원의 목록에는 없다.

### GET /api/modules/sirsoft-ecommerce/user/coupons
<!-- @generated:start:api.modules.sirsoft-ecommerce.user.coupons.index -->
- **라우트명**: `api.modules.sirsoft-ecommerce.user.coupons.index`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\User\UserCouponController@index`
- **인증/권한**: `auth:sanctum`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| status | query | string | 아니오 | `available`, `upcoming`, `used`, `expired` | 상태 필터 (해당 상태의 항목만 조회). `upcoming` 은 받았지만 사용 시작일이 오지 않은 쿠폰이며 `available` 에는 나오지 않는다 |
| per_page | query | integer | 아니오 | min 1, max 50 | 페이지당 항목 수 (기본 10) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.coupon.user_list_validation_rules`).

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/user/coupons?status=available&per_page=1 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| coupons | object | `{"data":[{"id":2512,"coupon_id":107,"user_id":"a26219fc-9…` | 회원이 발급받은 쿠폰(발급 내역) 페이지네이션 객체 (`data[]` 발급 건 + `pagination` — UserCouponIssueCollection 직렬화, 쿠폰 정의가 아닌 회원별 발급 건) |
| coupons.data[].issue_source · issue_source_label | string\|null | `signup` · `가입` | 발급 경로 (download·direct·signup·first_purchase·birthday, 1.4.1) |
| coupons.data[].expires_in_days | integer\|null | `5` | 만료까지 남은 날 수 — 사이트 날짜 기준, 오늘 만료면 0, 기한 없으면 null (1.4.1) |
| coupons.data[].is_upcoming | boolean | `false` | 사용 시작일이 아직 오지 않은 쿠폰이면 `true` — 이때 `is_usable` 은 `false` 다 (1.5.0) |
| coupons.data[].starts_at | string\|null | `null` | 사용 시작 일시(회원 표시 형식). `is_upcoming` 이 아니면 `null` (1.5.0) |
| coupons.data[].coupon | object\|null | `{"id":31,"localized_name":"가입 축하 쿠폰",…}` | 쿠폰함 카드용 쿠폰 블록 — 혜택·적용 대상·적용 상품/분류 이름(각 3개까지)과 개수·사용 기한. 쿠폰이 지워졌으면 null (1.4.1) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "쿠폰 목록을 조회했습니다.",
    "data": {
        "coupons": {
            "data": [
                {
                    "id": 2512,
                    "coupon_id": 107,
                    "user_id": "a26219fc-94a0-4f63-9404-04c2a6ac99e4",
                    "coupon_code": "DL-ORG8PPAH",
                    "status": "used",
                    "...": "(12개 키 생략, 총 17개)"
                },
                {
                    "id": 2513,
                    "coupon_id": 61,
                    "user_id": "a26219fc-94a0-4f63-9404-04c2a6ac99e4",
                    "coupon_code": "DR-WC3RLEDB",
                    "status": "used",
                    "...": "(12개 키 생략, 총 17개)"
                },
                {
                    "id": 2514,
                    "coupon_id": 62,
                    "user_id": "a26219fc-94a0-4f63-9404-04c2a6ac99e4",
                    "coupon_code": "DR-VHQFNYRR",
                    "status": "used",
                    "...": "(12개 키 생략, 총 17개)"
                },
                {
                    "id": 2515,
                    "coupon_id": 63,
                    "user_id": "a26219fc-94a0-4f63-9404-04c2a6ac99e4",
                    "coupon_code": "DR-4QRXNXAI",
                    "status": "used",
                    "...": "(12개 키 생략, 총 17개)"
                },
                {
                    "id": 2516,
                    "coupon_id": 64,
                    "user_id": "a26219fc-94a0-4f63-9404-04c2a6ac99e4",
                    "coupon_code": "DR-IT4CCTSM",
                    "status": "used",
                    "...": "(12개 키 생략, 총 17개)"
                },
                "... (총 25건 중 5건 표시)"
            ],
            "pagination": {
                "current_page": 1,
                "last_page": 2,
                "per_page": 25,
                "total": 41,
                "from": 1,
                "...": "(2개 키 생략, 총 7개)"
            }
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 500 | Internal Server Error | 처리 중 예기치 않은 예외가 난 경우 (`messages.coupon.list_fetch_failed` — 「쿠폰 목록 조회에 실패했습니다.」) |

<!-- @generated:end -->

**설명** 로그인한 회원이 마이페이지 쿠폰함에서 자신이 발급받은 쿠폰(발급 내역)을 페이지네이션으로 조회합니다. `auth:sanctum` 인증이 필요하며, `status` 필터(available·used·expired)로 사용 가능/사용 완료/만료 쿠폰을 구분합니다. `UserCouponService::getUserCoupons()`가 조회하고 `UserCouponIssueCollection`으로 직렬화되므로, 여기의 항목은 쿠폰 정의(마스터)가 아니라 회원별 발급 건입니다.

**적용 상품 이름 (1.4.3)**: 쿠폰 블록의 `included_product_names`·`included_product_count` 는 사용자에게 보이는 상품(전시 중·판매중지 아님)만 셉니다. 쿠폰의 실제 적용 범위·할인 계산은 바뀌지 않습니다.

**등급 전용 쿠폰·적용 범위 (1.5.0)**: 쿠폰함·쿠폰존·상품별 받기 목록의 쿠폰은 `target_grade_names`(등급 전용이면 그 등급 이름 목록, 누구나 쓰면 빈 배열)와 `target_grade_badges`(같은 등급의 `{name, badge_color, badge_icon_spec}` 목록 — 등급 엠블럼을 그리는 값)를 싣습니다. 상품별 받기 목록은 `discount_type`·`discount_value`·`discount_max_amount` 와 통화별 환산 맵(`multi_currency_discount_value`·`multi_currency_discount_max_amount`)도 싣습니다. 받기 목록에도 쿠폰함과 같은 `included_product_names`(최대 3개)·`included_product_count`·`included_category_names`·`included_category_count` 가 있습니다.


### GET /api/modules/sirsoft-ecommerce/user/coupons/available
<!-- @generated:start:api.modules.sirsoft-ecommerce.user.coupons.available -->
- **라우트명**: `api.modules.sirsoft-ecommerce.user.coupons.available`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\User\UserCouponController@available`
- **인증/권한**: `auth:sanctum`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| product_ids | query | array | 아니오 | — | product 식별자 배열 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.coupon.user_available_validation_rules`).

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/user/coupons/available?product_ids=%EC%98%88%EC%8B%9C%EA%B0%92 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| coupons | array | `[{"id":2534,"coupon_id":85,"user_id":1209,"coupon_code":"…` | 현재 장바구니 상품에 적용 가능한 보유 쿠폰(발급 건) 배열 (상품/카테고리 범위·최소 주문금액·유효기간을 만족해 주문에 곧바로 선택 가능한 후보만) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "사용 가능한 쿠폰 목록을 조회했습니다.",
    "data": {
        "coupons": [
            {
                "id": 2534,
                "coupon_id": 85,
                "user_id": 1209,
                "coupon_code": "DR-PDZ7HT4G",
                "status": "available",
                "...": "(8개 키 생략, 총 13개)"
            },
            {
                "id": 2542,
                "coupon_id": 94,
                "user_id": 1209,
                "coupon_code": "DR-ROQPOOED",
                "status": "available",
                "...": "(8개 키 생략, 총 13개)"
            },
            {
                "id": 2552,
                "coupon_id": 106,
                "user_id": 1209,
                "coupon_code": "DR-XBLQUABC",
                "status": "available",
                "...": "(8개 키 생략, 총 13개)"
            },
            {
                "id": 2529,
                "coupon_id": 79,
                "user_id": 1209,
                "coupon_code": "DR-90IO2SWI",
                "status": "available",
                "...": "(8개 키 생략, 총 13개)"
            },
            {
                "id": 2532,
                "coupon_id": 83,
                "user_id": 1209,
                "coupon_code": "DR-FEKYVAFT",
                "status": "available",
                "...": "(8개 키 생략, 총 13개)"
            },
            "... (총 27건 중 5건 표시)"
        ]
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 500 | Internal Server Error | 처리 중 예기치 않은 예외가 난 경우 (`messages.coupon.available_fetch_failed` — 「사용 가능한 쿠폰 조회에 실패했습니다.」) |

<!-- @generated:end -->

**설명** 체크아웃 화면에서 회원이 현재 장바구니 상품에 실제로 적용할 수 있는 보유 쿠폰만 추려서 반환합니다. `auth:sanctum` 인증이 필요하고 `product_ids` 로 대상 상품을 전달하면, `UserCouponService::getAvailableCoupons()`가 보유 쿠폰 중 상품/카테고리 적용 범위·최소 주문금액·유효기간 등을 만족하는 것만 필터링해 내려줍니다. 쿠폰함 목록(index)과 달리 주문에 곧바로 선택 가능한 후보만 반환하는 점이 다릅니다.


### GET /api/modules/sirsoft-ecommerce/user/coupons/downloadable
<!-- @generated:start:api.modules.sirsoft-ecommerce.user.coupons.downloadable -->
- **라우트명**: `api.modules.sirsoft-ecommerce.user.coupons.downloadable`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\User\UserCouponController@downloadable`
- **인증/권한**: `auth:sanctum`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| per_page | query | integer | 아니오 | min 1, max 50 | 페이지당 항목 수 (기본 8) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.coupon.user_downloadable_validation_rules`).

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/user/coupons/downloadable?per_page=1 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_목록 응답: `data.data[]` 배열 항목의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `107` | 기본 키 (내부 식별자) |
| name | object | `{"ko":"카테고리 배송비 3,000원 할인","en":"Category Shipping 3,000 …` | 대상의 이름/명칭 (다국어 필드는 로케일별 값 객체) |
| description | object | `{"ko":"특정 카테고리 배송비 할인","en":"Shipping discount on categor…` | 설명 (다국어 필드는 로케일별 값 객체) |
| target_type | string | `shipping_fee` | 할인 적용 대상 (product_amount=상품금액, order_amount=주문금액, shipping_fee=배송비) |
| discount_type | string | `fixed` | 혜택 유형 (fixed=정액 할인, rate=정률(%) 할인) |
| discount_value | string | `3000.00` | 혜택값 (정액이면 할인 금액, 정률이면 할인율 %) |
| discount_max_amount | string | `3000.00` | 정률 할인 시 최대 할인 금액 상한 (없으면 null) |
| min_order_amount | string | `20000.00` | 쿠폰 적용 최소 주문금액 (미만 주문에는 사용 불가) |
| issue_method | string | `download` | 발급 방법 (direct=직접발급, download=다운로드, auto=자동 발급, auto_apply=자동 적용 — 1.5.0, 다운로드 없이 주문서에 저절로 붙는다) |
| issue_condition | string | `manual` | 발급 조건 (manual=수동, signup=회원가입, first_purchase=첫구매, birthday=생일) |
| issue_status | string | `issuing` | 발급 상태 (issuing=발급중, stopped=발급중단) |
| total_quantity | integer | `300` | 총 발급 수량 상한 (null=무제한) |
| issued_count | integer | `1` | issued 개수 (집계) |
| per_user_limit | integer | `1` | 회원 1인당 발급 제한 수량 |
| valid_type | string | `period` | 유효기간 유형 (period=기간지정, days_from_issue=발급일로부터 N일) |
| valid_days | integer | `14` | 발급일로부터 유효한 일수 (valid_type=days_from_issue 인 경우) |
| valid_from | string | `2026-07-23T14:36:17.000000Z` | 유효기간 시작일 (쿠폰 사용 가능 시작 시각) |
| valid_to | string | `2026-09-21T14:36:17.000000Z` | 유효기간 종료일 (쿠폰 사용 가능 종료 시각) |
| issue_from | string | `2026-07-23T14:36:17.000000Z` | 발급기간 시작일 (다운로드 가능 시작 시각) |
| issue_to | string | `2026-08-29T14:36:17.000000Z` | 발급기간 종료일 (다운로드 가능 종료 시각) |
| is_combinable | boolean | `true` | combinable 여부 |
| target_scope | string | `categories` | 적용 범위 (all=전체 상품, products=특정 상품, categories=특정 카테고리) |
| created_by | integer | `1` | 쿠폰 등록자(관리자) 식별자 (users 참조, 삭제 시 null) |
| created_at | string | `2026-07-30T14:36:17.000000Z` | 생성 일시 |
| updated_at | string | `2026-07-31T12:51:54.000000Z` | 최종 수정 일시 |
| deleted_at | null | `null` | 소프트 삭제 일시 (미삭제 시 null) |
| target_grade_ids | null | `null` | target grade 식별자 배열 (연관 리소스 참조) |
| conditions | null | `null` | 공통 할인 조건 (대상·제외·시기·주문 맥락 — 없으면 null) |
| periodic_cycle | null | `null` | 등급 정기 지급 주기 `{type: monthly_day\|weekday\|quarter_first, day}` (정기 지급이 아니면 null) |
| allow_on_sale_discounted | boolean | `true` | 판매가 할인(타임세일·기획전·등급)을 받은 상품에도 사용 가능 여부 (기본 true) |
| show_in_product_price | boolean | `true` | 상품 화면의 쿠폰 적용가에 넣는지(1.5.0) |
| is_downloaded | boolean | `true` | downloaded 여부 |
| user_issued_count | integer | `1` | user issued 개수 (집계) |
| coupon_id | integer | `107` | coupon 식별자 (연관 리소스 참조) |
| localized_name | string | `카테고리 배송비 3,000원 할인` | `name` 의 현재 로케일 해석 값 (다국어 필드를 표시용 문자열로 해석) |
| localized_description | string | `특정 카테고리 배송비 할인` | `description` 의 현재 로케일 해석 값 (다국어 필드를 표시용 문자열로 해석) |
| target_type_short_label | string | `배송비` | `target_type_short` 값의 사람이 읽는 라벨 (현지화/Enum 파생) |
| valid_period_formatted | string | `2026-07-23 ~ 2026-09-21` | `valid_period` 값의 표시용 포맷 문자열 (통화/용량/일시 등 로케일·단위 포맷) |
| min_order_amount_formatted | string | `¥20,000` | `min_order_amount` 값의 표시용 포맷 문자열 (통화/용량/일시 등 로케일·단위 포맷) |
| remaining_quantity | integer | `299` | 잔여 발급 가능 수량 (total_quantity − issued_count, 무제한이면 null) |
| benefit_formatted | string | `¥3,000 할인` | `benefit` 값의 표시용 포맷 문자열 (통화/용량/일시 등 로케일·단위 포맷) |
| multi_currency_benefit_formatted | object | `{"KRW":"3,000원 할인","USD":"$2.25 할인"}` | 혜택 문구의 통화별 맵(통화코드 => 문구). 정액 할인액·정률 최대 할인액을 그 통화로 환산해 쓴다 |
| multi_currency_discount_value | object\|null | `{"KRW":{"price":3000,"formatted":"3,000원","is_default":true},…}` | 정액 할인액의 통화별 환산 맵(상품 가격과 같은 `{price, formatted, is_default}` 모양). 정률 쿠폰은 null |
| multi_currency_min_order_amount | object\|null | `{"KRW":{"price":20000,"formatted":"20,000원","is_default":true},…}` | 최소 주문금액의 통화별 환산 맵 (0이면 null) |
| multi_currency_discount_max_amount | object\|null | `null` | 정률 최대 할인 금액의 통화별 환산 맵 (없으면 null) |
| included_products | array | `[]` | 적용 대상 포함 상품 목록 (target_scope=products 시 이 상품에만 적용) |
| excluded_products | array | `[]` | 적용 제외 상품 목록 (해당 상품은 쿠폰 적용에서 제외) |
| included_categories | array | `[{"id":32,"name":{"ko":"바지","en":"Pants"},"description":{…` | 적용 대상 포함 카테고리 목록 (target_scope=categories 시 이 카테고리에만 적용) |
| excluded_categories | array | `[]` | 적용 제외 카테고리 목록 (해당 카테고리는 쿠폰 적용에서 제외) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "다운로드 가능한 쿠폰 목록을 불러왔습니다.",
    "data": {
        "current_page": 1,
        "data": [
            {
                "id": 107,
                "name": {
                    "ko": "카테고리 배송비 3,000원 할인",
                    "en": "Category Shipping 3,000 KRW Off"
                },
                "description": {
                    "ko": "특정 카테고리 배송비 할인",
                    "en": "Shipping discount on categories"
                },
                "target_type": "shipping_fee",
                "discount_type": "fixed",
                "discount_value": "3000.00",
                "discount_max_amount": null,
                "min_order_amount": "20000.00",
                "issue_method": "download",
                "issue_condition": "manual",
                "issue_status": "issuing",
                "total_quantity": 300,
                "issued_count": 1,
                "per_user_limit": 1,
                "valid_type": "period",
                "valid_days": null,
                "valid_from": "2026-07-23T14:36:17.000000Z",
                "valid_to": "2026-09-21T14:36:17.000000Z",
                "issue_from": "2026-07-23T14:36:17.000000Z",
                "issue_to": "2026-08-29T14:36:17.000000Z",
                "is_combinable": true,
                "target_scope": "categories",
                "created_by": null,
                "created_at": "2026-07-30T14:36:17.000000Z",
                "updated_at": "2026-07-31T12:51:54.000000Z",
                "deleted_at": null,
                "is_downloaded": true,
                "user_issued_count": 1,
                "coupon_id": 107,
                "localized_name": "카테고리 배송비 3,000원 할인",
                "target_type_short_label": "배송비",
                "valid_period_formatted": "2026-07-23 ~ 2026-09-21",
                "min_order_amount_formatted": "¥20,000",
                "remaining_quantity": 299,
                "benefit_formatted": "¥3,000 할인",
                "multi_currency_benefit_formatted": {
                    "KRW": "3,000원 할인",
                    "USD": "$2.25 할인"
                },
                "multi_currency_discount_value": {
                    "KRW": {
                        "price": 3000,
                        "formatted": "3,000원",
                        "is_default": true
                    },
                    "USD": {
                        "price": 2.25,
                        "formatted": "$2.25",
                        "is_default": false,
                        "exchange_rate": 0.75
                    }
                },
                "multi_currency_min_order_amount": {
                    "KRW": {
                        "price": 20000,
                        "formatted": "20,000원",
                        "is_default": true
                    },
                    "USD": {
                        "price": 15,
                        "formatted": "$15.00",
                        "is_default": false,
                        "exchange_rate": 0.75
                    }
                },
                "multi_currency_discount_max_amount": null,
                "included_products": [],
                "excluded_products": [],
                "included_categories": [
                    {
                        "id": 32,
                        "name": {
                            "ko": "바지",
                            "en": "Pants"
                        },
                        "description": {
                            "ko": "다양한 스타일의 바지",
                            "en": "Various styles of pants"
                        },
                        "parent_id": 30,
                        "path": "29/30/32",
                        "depth": 2,
                        "sort_order": 1,
                        "is_active": true,
                        "slug": "men-pants",
                        "meta_title": null,
                        "meta_description": null,
                        "created_at": "2026-07-30T14:35:47.000000Z",
                        "updated_at": "2026-07-30T14:35:47.000000Z",
                        "pivot": {
                            "coupon_id": 107,
                            "category_id": 32
                        }
                    },
                    {
                        "id": 42,
                        "name": {
                            "ko": "노트북",
                            "en": "Laptops"
                        },
                        "description": {
                            "ko": "노트북 컴퓨터",
                            "en": "Laptop computers"
                        },
                        "parent_id": 38,
                        "path": "38/42",
                        "depth": 1,
                        "sort_order": 1,
                        "is_active": true,
                        "slug": "laptops",
                        "meta_title": null,
                        "meta_description": null,
                        "created_at": "2026-07-30T14:35:47.000000Z",
                        "updated_at": "2026-07-30T14:35:47.000000Z",
                        "pivot": {
                            "coupon_id": 107,
                            "category_id": 42
                        }
                    }
                ],
                "excluded_categories": []
            },
            {
                "id": 103,
                "name": {
                    "ko": "배송비 50% 할인",
                    "en": "Shipping 50% Off"
                },
                "description": {
                    "ko": "배송비 반값 할인",
                    "en": "50% off shipping fee"
                },
                "target_type": "shipping_fee",
                "discount_type": "rate",
                "discount_value": "50.00",
                "discount_max_amount": "3000.00",
                "min_order_amount": "20000.00",
                "issue_method": "download",
                "issue_condition": "manual",
                "issue_status": "issuing",
                "total_quantity": 1000,
                "issued_count": 62,
                "per_user_limit": 1,
                "valid_type": "days_from_issue",
                "valid_days": 14,
                "valid_from": null,
                "valid_to": null,
                "issue_from": "2026-07-25T14:36:17.000000Z",
                "issue_to": "2026-09-28T14:36:17.000000Z",
                "is_combinable": true,
                "target_scope": "all",
                "created_by": null,
                "created_at": "2026-07-30T14:36:17.000000Z",
                "updated_at": "2026-07-31T12:52:41.000000Z",
                "deleted_at": null,
                "is_downloaded": true,
                "user_issued_count": 1,
                "coupon_id": 103,
                "localized_name": "배송비 50% 할인",
                "target_type_short_label": "배송비",
                "valid_period_formatted": "발급일로부터 14일",
                "min_order_amount_formatted": "¥20,000",
                "remaining_quantity": 938,
                "benefit_formatted": "50.00% 할인 (최대 ¥3,000)",
                "multi_currency_benefit_formatted": {
                    "KRW": "50.00% 할인 (최대 3,000원)",
                    "USD": "50.00% 할인 (최대 $2.25)"
                },
                "multi_currency_discount_value": null,
                "multi_currency_min_order_amount": {
                    "KRW": {
                        "price": 20000,
                        "formatted": "20,000원",
                        "is_default": true
                    },
                    "USD": {
                        "price": 15,
                        "formatted": "$15.00",
                        "is_default": false,
                        "exchange_rate": 0.75
                    }
                },
                "multi_currency_discount_max_amount": {
                    "KRW": {
                        "price": 3000,
                        "formatted": "3,000원",
                        "is_default": true
                    },
                    "USD": {
                        "price": 2.25,
                        "formatted": "$2.25",
                        "is_default": false,
                        "exchange_rate": 0.75
                    }
                },
                "included_products": [],
                "excluded_products": [],
                "included_categories": [],
                "excluded_categories": []
            },
            "... (총 11건 중 2건 표시)"
        ],
        "first_page_url": "https://api.example.com/api/modules/sirsoft-ecommerce/user/coupons/downloadable?page=1",
        "from": 1,
        "last_page": 1,
        "last_page_url": "https://api.example.com/api/modules/sirsoft-ecommerce/user/coupons/downloadable?page=1",
        "links": [
            {
                "url": null,
                "label": "pagination.previous",
                "page": null,
                "active": false
            },
            {
                "url": "https://api.example.com/api/modules/sirsoft-ecommerce/user/coupons/downloadable?page=1",
                "label": "1",
                "page": 1,
                "active": true
            },
            {
                "url": null,
                "label": "pagination.next",
                "page": null,
                "active": false
            }
        ],
        "next_page_url": null,
        "path": "https://api.example.com/api/modules/sirsoft-ecommerce/user/coupons/downloadable",
        "per_page": 25,
        "prev_page_url": null,
        "to": 11,
        "total": 11
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 500 | Internal Server Error | 처리 중 예기치 않은 예외가 난 경우 (`messages.coupon.downloadable_fetch_failed` — 「다운로드 가능한 쿠폰 목록 조회에 실패했습니다.」) |

<!-- @generated:end -->

**설명** 로그인한 회원이 지금 다운로드해 발급받을 수 있는 쿠폰(다운로드형) 목록을 페이지네이션으로 조회합니다. 1.5.0 부터 대상 등급이 정해진 쿠폰은 그 등급 회원에게만 실리며, 일괄 받기도 같은 기준입니다. 응답 `data.receivable_count` 는 아직 받지 않은 쿠폰의 전체 수로, 쪽과 무관합니다. `auth:sanctum` 인증이 필요하며, `UserCouponService::getDownloadableCoupons()`가 발급기간·수량·회원당 한도를 만족하는 다운로드형 쿠폰을 반환하고 각 항목에 `is_downloaded`·`user_issued_count`로 이미 받았는지 여부를 표시합니다. 여기 항목은 아직 발급 전이므로 쿠폰 정의(마스터) 기준이며, 실제 발급은 download 엔드포인트로 수행합니다. 주문서의 쿠폰 받기 창이 선택 통화로 보이도록 정액 할인액·최소 주문금액·정률 최대 할인액의 통화별 환산 맵(`multi_currency_*`, 상품 가격과 같은 모양)과 혜택 문구 맵(`multi_currency_benefit_formatted`)을 함께 싣습니다 — 상품 상세 목록(`products/{product}/downloadable-coupons`)과 같은 계약입니다.


### POST /api/modules/sirsoft-ecommerce/user/coupons/{couponId}/download
<!-- @generated:start:api.modules.sirsoft-ecommerce.user.coupons.download -->
- **라우트명**: `api.modules.sirsoft-ecommerce.user.coupons.download`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\User\UserCouponController@download`
- **인증/권한**: `auth:sanctum`, `throttle:sirsoft-ecommerce.coupon-download`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| couponId | path | integer | 예 | 숫자만 | 받을 쿠폰 식별자. `DownloadCouponRequest` 가 이 값을 `coupon_id` 로 옮겨 검증(존재·미삭제 쿠폰)한다 — 본문에 `coupon_id` 를 보내도 경로 값으로 덮어쓴다 |

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/user/coupons/{couponId}/download HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (생성된 쿠폰 발급 내역 `CouponIssue` 모델 직렬화 — 전용 Resource 를 거치지 않고 모델의 컬럼/캐스트가 그대로 노출됩니다)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `8611` | 발급 내역 ID (기본 키) |
| coupon_id | integer | `157` | 발급된 쿠폰 정의(마스터)의 식별자 |
| user_id | integer | `1` | 발급받은 회원 식별자 |
| coupon_code | string | `DL-8QK2ZX4M` | 발급 시 생성된 쿠폰 코드 (다운로드 발급은 `DL-` + 8자리 랜덤 대문자) |
| status | string | `available` | 발급 건 상태 (available=사용가능, used=사용완료, expired=만료, cancelled=취소) |
| issued_at | string | `2026-07-14T02:24:18.000000Z` | 발급일시 (발급 처리 시각) |
| expired_at | string \| null | `2026-08-07T02:24:18.000000Z` | 만료일시 (valid_type=period 이면 쿠폰의 `valid_to`, days_from_issue 이면 발급일 + `valid_days`, 둘 다 아니면 null) |
| used_at | null | `null` | 사용일시 (발급 직후에는 항상 null) |
| order_id | null | `null` | 사용된 주문 식별자 (발급 직후에는 항상 null) |
| discount_amount | string \| null | `null` | 실제 적용된 할인 금액 (사용 전에는 null, decimal(15,2)) |
| created_at | string | `2026-07-14T02:24:18.000000Z` | 생성 일시 |
| updated_at | string | `2026-07-14T02:24:18.000000Z` | 최종 수정 일시 |

**응답 예시**

```http
HTTP/1.1 201
```

```json
{
    "success": true,
    "message": "쿠폰이 다운로드되었습니다.",
    "data": {
        "coupon_id": 157,
        "user_id": 1,
        "coupon_code": "DL-8QK2ZX4M",
        "status": "available",
        "issued_at": "2026-07-14T02:24:18.000000Z",
        "expired_at": "2026-08-07T02:24:18.000000Z",
        "updated_at": "2026-07-14T02:24:18.000000Z",
        "created_at": "2026-07-14T02:24:18.000000Z",
        "id": 8611
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 400 | 쿠폰 다운로드 제한 횟수를 초과했습니다. | 회원 1인당 발급 제한(`per_user_limit`) 을 이미 채운 경우 |
| 400 | Bad Request | 발급 불가 사유(한도 초과·발급기간 종료·중복 발급 등). 사유 식별자에 대응하는 `messages.coupon.*` 문구가 `message` 에 담긴다 |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 404 | Not Found | `couponId` 가 숫자가 아니라 라우트가 맞지 않는 경우 (`where('couponId', '[0-9]+')`) |
| 422 | Unprocessable Entity | `couponId` 에 해당하는 쿠폰이 없거나 삭제된 경우 (`errors.coupon_id` 에 메시지) |
| 500 | Internal Server Error | 서버 내부 오류 — 도메인 규칙 위반이 아닌 예외(인프라 장애·코드 결함)는 4xx 로 뭉개지 않고 500 으로 구분한다 |

<!-- @generated:end -->

**설명** 로그인한 회원이 다운로드형 쿠폰 1건을 실제로 발급받습니다. `auth:sanctum` 인증이 필요하고 대상 쿠폰은 `couponId`(경로)로 지정하며, `UserCouponService::downloadCoupon()`이 발급기간·수량·회원당 한도·중복 발급 여부를 검증한 뒤 발급 내역을 생성해 201로 반환합니다. 한도 초과·발급기간 종료 등 발급 불가 사유는 사유 식별자에 대응하는 다국어 키(`messages.coupon.*`)로 해석되어 `400` 으로 응답합니다.

### POST /api/modules/sirsoft-ecommerce/user/coupons/bulk-download
<!-- @generated:start:api.modules.sirsoft-ecommerce.user.coupons.bulk-download -->
- **라우트명**: `api.modules.sirsoft-ecommerce.user.coupons.bulk-download`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\User\UserCouponController@bulkDownload`
- **인증/권한**: `auth:sanctum`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| coupon_ids | body | array | 아니오 | 1~50개 | 받을 쿠폰 번호 목록. 주지 않으면 이 회원이 받을 수 있는 쿠폰 전체(최대 50장)가 대상입니다 |
| coupon_ids.* | body | integer | 아니오 | min 1, 중복 불가 | 쿠폰 번호 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.user_coupon.bulk_download_validation_rules`).

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/user/coupons/bulk-download HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "coupon_ids": [
        "예시값"
    ]
}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| results | array | — | 쿠폰별 결과 |
| results[].coupon_id | integer | `107` | 쿠폰 번호 |
| results[].status | string | `issued` | `issued`(받음) 또는 `skipped`(받지 못함) |
| results[].reason_code | string\|null | `already_downloaded` | 받지 못한 사유 코드. `already_downloaded`·`download_limit_exceeded`·`quantity_exhausted`·`issue_period_expired`·`expired`·`not_downloadable`·`grade_not_eligible`·`validity_not_configured`·`operation_failed`. 받았으면 `null` |
| issued_count | integer | `1` | 새로 받은 장수 |
| skipped_count | integer | `2` | 받지 못한 장수 |

**응답 예시**

```json
{
    "success": true,
    "message": "쿠폰 1장을 받았습니다. 2장은 받지 못했습니다.",
    "data": {
        "results": [
            { "coupon_id": 107, "status": "issued", "reason_code": null },
            { "coupon_id": 108, "status": "skipped", "reason_code": "already_downloaded" },
            { "coupon_id": 109, "status": "skipped", "reason_code": "quantity_exhausted" }
        ],
        "issued_count": 1,
        "skipped_count": 2
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 429 | Too Many Requests | 회원당 요청 제한(`throttle:sirsoft-ecommerce.coupon-download`)을 넘은 경우 |
| 500 | Internal Server Error | 처리 중 예기치 않은 예외가 난 경우 (`exceptions.operation_failed` — 「작업 처리 중 오류가 발생했습니다.」) |

<!-- @generated:end -->

- **라우트명**: `api.modules.sirsoft-ecommerce.user.coupons.bulk-download`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\User\UserCouponController@bulkDownload`
- **인증/권한**: `auth:sanctum`, `throttle:sirsoft-ecommerce.coupon-download`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| coupon_ids | body | array | 아니오 | 1~50개 | 받을 쿠폰 번호 목록. 주지 않으면 이 회원이 받을 수 있는 쿠폰 전체(최대 50장)가 대상입니다 |
| coupon_ids.* | body | integer | 아니오 | min 1, 중복 불가 | 쿠폰 번호 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.user_coupon.bulk_download_validation_rules`).

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/user/coupons/bulk-download HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "coupon_ids": [107, 108, 109]
}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| results | array | — | 쿠폰별 결과 |
| results[].coupon_id | integer | `107` | 쿠폰 번호 |
| results[].status | string | `issued` | `issued`(받음) 또는 `skipped`(받지 못함) |
| results[].reason_code | string\|null | `already_downloaded` | 받지 못한 사유 코드. `already_downloaded`·`download_limit_exceeded`·`quantity_exhausted`·`issue_period_expired`·`expired`·`not_downloadable`·`grade_not_eligible`·`validity_not_configured`·`operation_failed`. 받았으면 `null` |
| issued_count | integer | `1` | 새로 받은 장수 |
| skipped_count | integer | `2` | 받지 못한 장수 |

**응답 예시**

```json
{
    "success": true,
    "message": "쿠폰 1장을 받았습니다. 2장은 받지 못했습니다.",
    "data": {
        "results": [
            { "coupon_id": 107, "status": "issued", "reason_code": null },
            { "coupon_id": 108, "status": "skipped", "reason_code": "already_downloaded" },
            { "coupon_id": 109, "status": "skipped", "reason_code": "quantity_exhausted" }
        ],
        "issued_count": 1,
        "skipped_count": 2
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 429 | Too Many Requests | 회원당 요청 제한(`throttle:sirsoft-ecommerce.coupon-download`)을 넘은 경우 |
| 500 | Internal Server Error | 처리 중 예기치 않은 예외가 난 경우 (`exceptions.operation_failed` — 「작업 처리 중 오류가 발생했습니다.」) |

**설명** 로그인한 회원이 받을 수 있는 쿠폰을 한 번에 받습니다. 쿠폰마다 단건 받기와 같은 검사(발급 방법·발급 기간·수량·회원당 한도)를 거치며, 한 장이 실패해도 나머지는 받습니다. 받은 장이 없어도 `200` 으로 답하고 쿠폰별 사유 코드를 싣습니다. 이미 한 장 이상 받은 쿠폰은 회원당 한도가 남아 있어도 더 받지 않습니다(`already_downloaded`). 없는 쿠폰 번호는 `not_downloadable` 로 답합니다. 단건 받기와 같은 요청 제한(회원당 분당 한도)을 나눠 쓰며, 넘으면 `429` 입니다.
