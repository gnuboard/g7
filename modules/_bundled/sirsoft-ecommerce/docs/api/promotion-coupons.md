# Promotion Coupons API 레퍼런스

> **소유**: module `sirsoft-ecommerce` · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 이 문서는 실제 API 호출로 실측한 Promotion Coupons 엔드포인트 레퍼런스입니다
2. 각 엔드포인트: 메서드/URI/권한 + 요청 파라미터 표 + 요청 예시(curl) + 실측 응답 필드 표 + 응답 예시(envelope)
3. 응답 필드의 예시값·응답 예시 JSON 은 실제 호출 응답에서 관측된 값입니다
4. 갱신: 코드 변경 후 php artisan api:docgen 재실행
5. 설명(TODO) 칸은 사람이 채웁니다
```

---


### GET /api/modules/sirsoft-ecommerce/admin/promotion-coupons
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.promotion-coupons.index -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.promotion-coupons.index`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CouponController@index`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:admin,sirsoft-ecommerce.promotion-coupon.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| page | query | integer | 아니오 | min 1 | 조회할 페이지 번호 (1부터 시작) |
| per_page | query | integer | 아니오 | min 1, max 100 | 페이지당 항목 수 |
| sort_by | query | string | 아니오 | `created_at`, `name`, `discount_value`, `issued_count`, `valid_to` | 정렬 기준 필드명 (그 외 값은 422). `valid_to` 는 유효기간 종료일 |
| sort_order | query | string | 아니오 | `asc`, `desc` | 정렬 방향 (asc 오름차순 / desc 내림차순) |
| search_field | query | string | 아니오 | `all`, `name`, `description`, `created_by` | 검색 대상 필드명 (검색어를 적용할 컬럼) |
| search_keyword | query | string | 아니오 | max 255 | 검색 키워드 (부분 일치) |
| target_type | query | string | 아니오 | `all`, `product_amount`, `order_amount`, `shipping_fee` | 적용대상(할인 기준) 필터: 상품금액/주문금액/배송비 (`all`=전체) |
| discount_type | query | string | 아니오 | `all`, `fixed`, `rate` | 혜택유형 필터: fixed(정액), rate(정률%) (`all`=전체) |
| issue_status | query | string | 아니오 | `all`, `issuing`, `stopped` | 발급상태 필터: issuing(발급중), stopped(발급중단) (`all`=전체) |
| issue_method | query | string | 아니오 | `all`, `direct`, `download`, `auto`, `auto_apply` | 발급방법 필터: direct(직접발급), download(다운로드), auto(자동 발급 — 가입·첫구매·생일·등급 조건에 맞으면 쿠폰함에 넣어 준다), auto_apply(자동 적용 — 다운로드·발급 없이 조건이 맞는 주문서에 저절로 붙는다, 1.5.0) (`all`=전체) |
| issue_condition | query | string | 아니오 | `all`, `manual`, `signup`, `first_purchase`, `birthday`, `grade_periodic`, `grade_promotion` | 발급조건 필터: manual(수동), signup(회원가입), first_purchase(첫구매), birthday(생일), grade_periodic(등급 정기 지급, 1.5.0), grade_promotion(승급 축하, 1.5.0) (`all`=전체) |
| min_benefit_amount | query | number | 아니오 | min 0 | 혜택값(할인 금액/율) 하한 필터 |
| max_benefit_amount | query | number | 아니오 | min 0 | 혜택값(할인 금액/율) 상한 필터 |
| min_order_amount | query | number | 아니오 | min 0 | 최소 주문금액 하한 필터 |
| created_start_date | query | date | 아니오 | — | 생성일시 범위 시작 |
| created_end_date | query | date | 아니오 | — | 생성일시 범위 종료 (시작일 이후) |
| valid_start_date | query | date | 아니오 | — | 유효기간 범위 시작 |
| valid_end_date | query | date | 아니오 | — | 유효기간 범위 종료 (시작일 이후) |
| issue_start_date | query | date | 아니오 | — | 발급기간 범위 시작 |
| issue_end_date | query | date | 아니오 | — | 발급기간 범위 종료 (시작일 이후) |
| created_by | query | uuid | 아니오 | — | 등록자(생성한 관리자) UUID 필터 |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/promotion-coupons?page=1&per_page=1&sort_by=created_at&sort_order=asc&search_field=all&search_keyword=%EC%98%88%EC%8B%9C%EA%B0%92&target_type=all&discount_type=all&issue_status=all&issue_method=all&issue_condition=all&min_benefit_amount=1&max_benefit_amount=1&min_order_amount=1&created_start_date=2026-01-01&created_end_date=2026-01-01&valid_start_date=2026-01-01&valid_end_date=2026-01-01&issue_start_date=2026-01-01&issue_end_date=2026-01-01&created_by=9f8b2c1a-4d3e-4a2b-8c1d-0e1f2a3b4c5d HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_목록 응답: `data.data[]` 배열 항목의 필드 + `data.pagination`._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `110` | 기본 키 (내부 식별자) |
| name | object | `{"ko":"설날 무료배송 (예정)","en":"Lunar New Year Free Shipping (…` | 대상의 이름/명칭 (다국어 필드는 로케일별 값 객체) |
| localized_name | string | `설날 무료배송 (예정)` | `name` 의 현재 로케일 해석 값 (다국어 필드를 표시용 문자열로 해석) |
| description | object | `{"ko":"설날 특별 무료배송 예정","en":"Upcoming Lunar New Year free …` | 설명 (다국어 필드는 로케일별 값 객체) |
| localized_description | string | `설날 특별 무료배송 예정` | `description` 의 현재 로케일 해석 값 (다국어 필드를 표시용 문자열로 해석) |
| target_type | string | `shipping_fee` | 적용대상(할인 기준): product_amount(상품금액), order_amount(주문금액), shipping_fee(배송비) |
| target_type_label | string | `배송비` | `target_type` 값의 사람이 읽는 라벨 (현지화/Enum 파생) |
| target_type_badge_color | string | `orange` | `target_type` 배지 색상 (상품금액=teal, 주문금액=blue, 배송비=orange) |
| discount_type | string | `fixed` | 혜택유형: fixed(정액 금액 할인), rate(정률 % 할인) |
| discount_type_label | string | `정액할인` | `discount_type` 값의 사람이 읽는 라벨 (현지화/Enum 파생) |
| discount_value | integer | `5000` | 혜택값 (정액이면 할인 금액, 정률이면 할인율 %). 정액은 기본 통화 자릿수로 정규화 |
| discount_max_amount | integer | `2000` | 최대 할인액 (정률·정액 공통 상한 금액 — 미설정 시 null) |
| min_order_amount | integer | `20000` | 쿠폰 적용 최소 주문금액 (0=제한 없음) |
| benefit_formatted | string | `¥5,000 할인` | `benefit` 값의 표시용 포맷 문자열 (통화/용량/일시 등 로케일·단위 포맷) |
| multi_currency_discount_value | object | `{"KRW":{"price":5000,"formatted":"5,000원","is_default":tr…` | 정액 할인 금액의 통화별 환산 맵 (정률은 통화 무관이라 null) |
| multi_currency_min_order_amount | object | `{"KRW":{"price":20000,"formatted":"20,000원","is_default":…` | 최소 주문금액의 통화별 환산 맵 (0이면 null) |
| multi_currency_discount_max_amount | object | `{"KRW":{"price":2000,"formatted":"2,000원","is_default":tr…` | 최대 할인액의 통화별 환산 맵 (미설정 시 null) |
| issue_method | string | `direct` | 발급방법: direct(직접발급), download(다운로드), auto(자동 발급 — 가입·첫구매·생일·등급 조건에 맞으면 쿠폰함에 넣어 준다), auto_apply(자동 적용 — 다운로드·발급 없이 조건이 맞는 주문서에 저절로 붙는다, 1.5.0) |
| issue_method_label | string | `직접발급` | `issue_method` 값의 사람이 읽는 라벨 (현지화/Enum 파생) |
| issue_method_badge_color | string | `gray` | `issue_method` 배지 색상 (직접발급=gray, 다운로드=teal, 자동 발급=blue, 자동 적용=purple) |
| issue_condition | string | `manual` | 발급조건: manual(수동), signup(회원가입), first_purchase(첫구매), birthday(생일), grade_periodic(등급 정기 지급, 1.5.0), grade_promotion(승급 축하, 1.5.0) |
| issue_condition_label | string | `수동발급` | `issue_condition` 값의 사람이 읽는 라벨 (현지화/Enum 파생) |
| issue_condition_badge_color | string | `orange` | `issue_condition` 배지 색상 (수동=orange, 회원가입=blue, 첫구매=teal, 생일=pink, 등급 정기 지급=indigo, 승급 축하=amber) |
| issue_status | string | `issuing` | 발급상태: issuing(발급중), stopped(발급중단) |
| target_grade_ids | integer[] | `[]` | 대상 등급 ID(1.5.0, 비면 모든 회원·비회원) |
| target_grade_badges | array | `[]` | 대상 등급의 엠블럼 값(1.5.0) — `{name, badge_color, badge_icon_spec}` 목록, 누구나 쓰면 빈 배열 |
| conditions | object\|null | `null` | 공통 사용 조건(1.5.0) |
| allow_on_sale_discounted | boolean | `true` | 판매가 할인 상품에도 쓸 수 있는지(1.5.0) |
| show_in_product_price | boolean | `true` | 상품 화면의 쿠폰 적용가에 넣는지(1.5.0) |
| periodic_cycle | object\|null | `null` | 등급 정기 지급 주기(1.5.0) |
| issue_status_label | string | `발급중` | `issue_status` 값의 사람이 읽는 라벨 (현지화/Enum 파생) |
| issue_status_badge_color | string | `blue` | `issue_status` 배지 색상 (발급중=blue, 발급중단=orange) |
| total_quantity | integer | `3000` | 총 발급 수량 (null=무제한) |
| issued_count | integer | `59` | issued 개수 (집계) |
| per_user_limit | integer | `1` | 회원 1인당 발급 제한 수량 (0=무제한) |
| issue_count_formatted | string | `59/3000` | `issue_count` 값의 표시용 포맷 문자열 (통화/용량/일시 등 로케일·단위 포맷) |
| valid_type | string | `period` | 유효기간 유형: period(기간 지정), days_from_issue(발급일로부터 N일) |
| valid_days | integer | `7` | 발급일로부터 유효 일수 (valid_type=days_from_issue 일 때) |
| valid_from | string | `2026-08-14` | 유효기간 시작일 (사이트 타임존 기준 날짜 문자열) |
| valid_to | string | `2026-09-13` | 유효기간 종료일 (사이트 타임존 기준 날짜 문자열) |
| valid_period_formatted | string | `2026-08-14 ~ 2026-09-13` | `valid_period` 값의 표시용 포맷 문자열 (통화/용량/일시 등 로케일·단위 포맷) |
| issue_from | string | `2026-08-14T23:36` | 발급기간 시작 일시 (datetime-local 입력 호환 문자열) |
| issue_to | string | `2026-08-29T23:36` | 발급기간 종료 일시 (datetime-local 입력 호환 문자열) |
| issue_period_formatted | string | `2026-08-14 ~ 2026-08-29` | `issue_period` 값의 표시용 포맷 문자열 (통화/용량/일시 등 로케일·단위 포맷) |
| is_combinable | boolean | `true` | combinable 여부 |
| target_scope | string | `all` | 적용 범위: all(전체 상품), products(특정 상품), categories(특정 카테고리) |
| target_scope_label | string | `전체상품` | `target_scope` 값의 사람이 읽는 라벨 (현지화/Enum 파생) |
| first_purchase_trigger_status | string | `confirmed` | 첫구매 쿠폰의 발급 시점 주문 상태(1.4.1) — `payment_complete`·`preparing`·`shipping`·`delivered`·`confirmed`. `issue_condition=first_purchase` 가 아니면 null |
| first_purchase_trigger_label | string | `구매확정` | `first_purchase_trigger` 값의 사람이 읽는 라벨 (현지화/Enum 파생) |
| notify_enabled | boolean | `false` | 발급 알림 사용 여부(1.4.1). 켜져 있으면 이 쿠폰 전용 알림 종류 `coupon_issued.{id}` 로 발급 알림을 보낸다 |
| notify_marketing_only | boolean | `false` | 광고성 안내 여부(1.4.1). 켜져 있으면 제목에 「(광고) 」가 붙고 메일·문자·알림톡은 마케팅 수신 동의 회원에게만 간다 |
| notification_type | string | `coupon_issued.112` | 이 쿠폰 전용 발급 알림 종류 키 (`coupon_issued.{쿠폰 ID}`, 저장 전이면 null) |
| birthday_field_configured | boolean | `false` | 쇼핑몰 설정의 「생일로 쓸 회원 항목」(`promotion.birthday_field_key`)이 쓸 수 있는 항목으로 지정되어 있는지 — 생일 쿠폰 폼 경고·목록 배지 근거 |
| is_issuable | boolean | `false` | issuable 여부 |
| created_at | string | `2026-07-30 23:36:17` | 생성 일시 |
| updated_at | string | `2026-07-31 07:42:40` | 최종 수정 일시 |
| created_by | string | `a26f0fb0-8b47-4bb9-835a-685b76efc963` | 등록자(생성한 관리자) UUID (creator 관계 로드 시) |
| created_by_name | string | `-` | 등록자 이름 (creator 미로드/미설정 시 `-`) |
| created_by_email | string | `user@example.com` | 등록자 이메일 (creator 관계 파생) |
| creator | object | `{"uuid":"a26f0fb0-8b47-4bb9-835a-685b76efc963","name":"관리자"}` | 생성자 정보 객체 (uuid/name/email — creator 관계 파생) |
| issues_count | integer | `0` | issues 개수 (집계) |
| abilities | object | `{"can_create":true,"can_update":true,"can_delete":true,"can_auto_apply":false}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반). `can_auto_apply`(1.5.0) = 자동 적용 쿠폰 설정 권한 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "쿠폰 목록을 조회했습니다.",
    "data": {
        "data": [
            {
                "id": 110,
                "name": {
                    "ko": "설날 무료배송 (예정)",
                    "en": "Lunar New Year Free Shipping (Upcoming)"
                },
                "localized_name": "설날 무료배송 (예정)",
                "description": {
                    "ko": "설날 특별 무료배송 예정",
                    "en": "Upcoming Lunar New Year free shipping"
                },
                "localized_description": "설날 특별 무료배송 예정",
                "...": "(45개 키 생략, 총 50개)"
            },
            {
                "id": 109,
                "name": {
                    "ko": "배송비 30% 할인 (종료)",
                    "en": "Shipping 30% Off (Ended)"
                },
                "localized_name": "배송비 30% 할인 (종료)",
                "description": {
                    "ko": "배송비 30% 할인 이벤트 종료",
                    "en": "Shipping 30% off event ended"
                },
                "localized_description": "배송비 30% 할인 이벤트 종료",
                "...": "(45개 키 생략, 총 50개)"
            },
            "... (총 25건 중 2건 표시)"
        ],
        "abilities": {
            "can_create": true,
            "can_update": true,
            "can_delete": true
        },
        "pagination": {
            "current_page": 1,
            "last_page": 2,
            "per_page": 25,
            "total": 50,
            "from": 1,
            "...": "(2개 키 생략, 총 7개)"
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.promotion-coupon.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명** 관리자가 프로모션 쿠폰(쿠폰 정의/마스터) 목록을 검색·필터·정렬·페이지네이션으로 조회합니다. `permission:sirsoft-ecommerce.promotion-coupon.read` 권한이 필요하며, 이름/설명/생성자 검색, 적용대상·혜택유형·발급상태·발급방법·발급조건 필터, 혜택금액·주문금액·생성/유효/발급 기간 범위 필터를 지원합니다. `CouponService::getCoupons()`가 조회하고 `CouponCollection`으로 직렬화하며, 각 항목은 다국어 라벨·배지 색상·다중통화 혜택값 등 관리자 UI 표시용 파생 필드를 포함합니다.


### GET /api/modules/sirsoft-ecommerce/admin/promotion-coupons/summary
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.promotion-coupons.summary -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.promotion-coupons.summary`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CouponController@summary`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.promotion-coupon.read`

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/promotion-coupons/summary HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| active_count | integer | `55` | 진행 중 쿠폰 수 — 발급중이고 발급·유효 기간 안이며 수량이 남은 쿠폰 |
| issued_today | integer | `12` | 오늘(사이트 표준시 하루) 발급한 장수. 회수한 발급은 뺀다 |
| used_today | integer | `1` | 오늘 쓴 장수. 주문 취소로 되돌린 쿠폰은 뺀다 |
| running_out_count | integer | `0` | 소진 임박 쿠폰 수 — 진행 중이고 남은 수량이 총 수량의 20% 이하 (수량 무제한 제외) |
| running_out | array | `[]` | 소진 임박 쿠폰 최대 3개, 남은 비율이 적은 순 (`id`·`name`(현재 로케일)·`remaining`(남은 수량)·`total`(총 수량)) |

**응답 예시**

<!-- @probed -->

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "쿠폰 목록을 조회했습니다.",
    "data": {
        "active_count": 55,
        "issued_today": 12,
        "used_today": 1,
        "running_out_count": 0,
        "running_out": []
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.promotion-coupon.read`)이 없는 경우 |

<!-- @generated:end -->

**설명**

- 대시보드 「쿠폰 현황」 카드가 쓴다 (1.5.0).
- 쿠폰 목록과 같은 조회 범위를 적용한다 — 「본인만」 범위 관리자에게는 본인이 만든 쿠폰과 그 발급 내역만 센다.

### POST /api/modules/sirsoft-ecommerce/admin/promotion-coupons
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.promotion-coupons.store -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.promotion-coupons.store`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CouponController@store`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:admin,sirsoft-ecommerce.promotion-coupon.create`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| name | body | array | 예 | — | 대상의 이름/명칭 |
| description | body | array | 아니오 | — | 설명 |
| target_type | body | string | 예 | `product_amount`, `order_amount`, `shipping_fee` | 적용대상(할인 기준): 상품금액/주문금액/배송비 |
| discount_type | body | string | 예 | `fixed`, `rate` | 혜택유형: fixed(정액 금액), rate(정률 %) |
| discount_value | body | number | 예 | min 1 | 혜택값 (정액이면 할인 금액, 정률이면 1~100 할인율 %) |
| discount_max_amount | body | number | 아니오 | min 0 | 최대 할인액 (정률·정액 공통 상한 금액, 비우면 무제한) |
| min_order_amount | body | number | 아니오 | min 0 | 쿠폰 적용 최소 주문금액 (미입력 시 0=제한 없음) |
| issue_method | body | string | 예 | `direct`, `download`, `auto`, `auto_apply` | 발급방법: direct(직접발급), download(다운로드), auto(자동 발급 — 가입·첫구매·생일·등급 조건에 맞으면 쿠폰함에 넣어 준다), auto_apply(자동 적용 — 다운로드·발급 없이 조건이 맞는 주문서에 저절로 붙는다, 1.5.0). `auto_apply` 로 만들거나 바꾸려면 권한 `sirsoft-ecommerce.promotion-coupon.auto-apply` 가 있어야 하며(없으면 422 `issue_method`), 이때 발급조건은 `manual`, 유효기간은 적용 기간(`period`)으로 채워지고 발급 알림은 꺼진다 |
| issue_condition | body | string | 예 | `manual`, `signup`, `first_purchase`, `birthday`, `grade_periodic`, `grade_promotion` | 발급조건: manual(수동), signup(회원가입), first_purchase(첫구매), birthday(생일), grade_periodic(등급 정기 지급, 1.5.0), grade_promotion(승급 축하, 1.5.0). `grade_periodic` 은 `periodic_cycle` 이 있어야 한다 |
| target_grade_ids | body | integer[] | 아니오 | 최대 20개, 회원 등급 ID | 대상 등급(1.5.0). 비우면 `null` = 모든 회원·비회원. 다운로드·사용·자동 적용 판정에 쓴다 |
| conditions | body | object | 아니오 | — | 공통 사용 조건(1.5.0) — 자동 적용·일반 쿠폰 모두 주문이 이 조건에 맞을 때만 쓴다 |
| allow_on_sale_discounted | body | boolean | 아니오 | — | 판매가 할인(타임세일·기획전·등급)이 걸린 상품에도 쓸 수 있는지(1.5.0, 기본 true). false 면 그 줄에 상품쿠폰이 붙지 않는다 |
| show_in_product_price | body | boolean | 아니오 | — | 상품 화면의 쿠폰 적용가에 넣을지(1.5.0, 기본 true). false 여도 주문서에서는 쓸 수 있다 |
| periodic_cycle | body | object | 아니오 | — | 등급 정기 지급 주기(1.5.0). `type` = `monthly_day`(매월 `day` 일, 1~31) · `weekday`(매주 `day` 요일, 1~7) · `quarter_first`(분기 첫날, `day` 불필요) |
| first_purchase_trigger_status | body | string | 아니오 | `payment_complete`, `preparing`, `shipping`, `delivered`, `confirmed` | 첫구매 쿠폰의 발급 시점 주문 상태(1.4.1). `issue_condition=first_purchase` 일 때만 의미가 있고, 등록에서 비우면 `confirmed` 로 채운다. 다른 조건이면 null 로 바뀐다 |
| notify_enabled | body | boolean | 아니오 | — | 발급 알림 사용(1.4.1). 켜면 이 쿠폰 전용 알림 종류 `coupon_issued.{id}` 를 만든다. `issue_method=download` 면 false 로 바뀐다. 문자열 `"true"`/`"1"` 도 수용 |
| notify_marketing_only | body | boolean | 아니오 | — | 광고성 안내(1.4.1). 켜면 제목에 「(광고) 」가 붙고 메일·문자·알림톡은 마케팅 수신 동의 회원에게만 간다(미동의 회원은 사이트 알림만). 1.4.2 부터 이 쿠폰의 발급 메일은 광고성 메일로 표시되어 원클릭 수신거부 헤더와 본문 수신거부 안내가 붙는다(마케팅 플러그인이 켜져 있을 때, 템플릿 변수 `{unsubscribe_url}`) |
| issue_status | body | string | 예 | `issuing`, `stopped` | 발급상태: issuing(발급중), stopped(발급중단) |
| total_quantity | body | integer | 아니오 | min 1 | 총 발급 수량 (미입력 시 무제한) |
| per_user_limit | body | integer | 예 | min 0 | 회원 1인당 발급 제한 수량 (0=무제한) |
| valid_type | body | string | 예 | `period`, `days_from_issue` | 유효기간 유형: period(기간 지정, valid_from/valid_to 필수), days_from_issue(발급일로부터 N일, valid_days 필수) |
| valid_days | body | integer | 아니오 | min 1 | 발급일로부터 유효 일수 (valid_type=days_from_issue 시 필수) |
| valid_from | body | date | 아니오 | — | 유효기간 시작일 (valid_type=period 시 필수) |
| valid_to | body | date | 아니오 | — | 유효기간 종료일 (valid_type=period 시 필수, valid_from 이후) |
| conditions.targets | body | array | 아니오 | — | 적용 대상 묶음(1.5.0) — 상품·카테고리(하위 포함)·기획전(진행 중)·브랜드·라벨 ID. 여러 종류가 차 있으면 하나라도 맞으면 대상(OR), 모두 비면 전체 상품 |
| conditions.targets.product_ids | body | array | 아니오 | max 500 | product 식별자 배열 |
| conditions.targets.category_ids | body | array | 아니오 | max 500 | category 식별자 배열 |
| conditions.targets.exhibition_ids | body | array | 아니오 | max 500 | exhibition 식별자 배열 |
| conditions.targets.brand_ids | body | array | 아니오 | max 500 | brand 식별자 배열 |
| conditions.targets.label_ids | body | array | 아니오 | max 500 | label 식별자 배열 |
| conditions.excludes | body | array | 아니오 | — | 제외 대상 묶음(1.5.0) — 상품·카테고리(하위 포함)·브랜드 ID. 대상에 들어도 여기 맞으면 뺀다 |
| conditions.excludes.product_ids | body | array | 아니오 | max 500 | product 식별자 배열 |
| conditions.excludes.category_ids | body | array | 아니오 | max 500 | category 식별자 배열 |
| conditions.excludes.brand_ids | body | array | 아니오 | max 500 | brand 식별자 배열 |
| conditions.exclude_already_discounted | body | boolean | 아니오 | — | 이미 할인 중인 상품 제외(1.5.0). 켜면 정가보다 싼 판매가이거나 판매가 할인을 받은 줄에는 쓰지 않는다 |
| conditions.period | body | array | 아니오 | — | 적용 기간 `{from, to}`(1.5.0, 사이트 시간대). 비운 쪽은 제한 없음 |
| conditions.period.from | body | date | 아니오 | — | 조회 시작 값 (기간/범위 하한) |
| conditions.period.to | body | date | 아니오 | — | 조회 종료 값 (기간/범위 상한) |
| conditions.recurrence | body | array | 아니오 | — | 반복 적용 조건 `{type, days}`(1.5.0) |
| conditions.recurrence.type | body | string | 아니오 | — | 반복 방식 — `none`(반복 없음, 기본)·`monthly_days`(매월 `days` 의 날짜)·`weekdays`(매주 `days` 의 요일, 1=월~7=일) |
| conditions.recurrence.days | body | array | 아니오 | max 31 | 반복 날짜 목록 — `monthly_days` 면 날짜(1~31), `weekdays` 면 ISO 요일(1~7). 비우면 반복 제한 없음 |
| conditions.time_window | body | array | 아니오 | — | 적용 시간대 `{from, to}`(1.5.0, `H:i`, 사이트 시간대). 둘 다 있을 때만 보며 `from` > `to` 면 자정을 넘는 구간 |
| conditions.time_window.from | body | date | 아니오 | — | 조회 시작 값 (기간/범위 하한) |
| conditions.time_window.to | body | date | 아니오 | — | 조회 종료 값 (기간/범위 상한) |
| conditions.birthday_month | body | boolean | 아니오 | — | 생일 달 회원만(1.5.0). 켜면 회원의 생일 달에만 쓸 수 있다(비회원·생일 미등록은 불충족) |
| conditions.min_amount | body | number | 아니오 | min 0, max 999999999 | 최소 주문 금액(1.5.0) — 조건 대상 줄의 소계 합 기준. 0·비우면 제한 없음 |
| conditions.min_quantity | body | integer | 아니오 | min 0, max 100000 | 최소 주문 수량(1.5.0) — 조건 대상 줄의 수량 합 기준. 0·비우면 제한 없음 |
| conditions.max_discount_per_order | body | number | 아니오 | min 0, max 999999999 | 주문당 최대 할인 금액(1.5.0). 0·비우면 무제한(저장 전 null 로 바뀐다) |
| conditions.max_discount_per_member_month | body | number | 아니오 | min 0, max 999999999 | 회원 월 최대 할인 금액(1.5.0) — 한 회원이 이 쿠폰으로 한 달(사이트 시간대)에 받는 할인 합계 상한. 0·비우면 무제한 |
| conditions.payment_methods | body | array | 아니오 | max 50 | 결제수단 조건(1.5.0) — 등록된 결제수단 ID 목록. 비우면 무관, 결제수단을 고르기 전에는 불충족 |
| conditions.shipping_countries | body | array | 아니오 | max 300 | 배송 국가 조건(1.5.0) — 2자리 국가 코드 목록. 비우면 무관 |
| conditions.devices | body | array | 아니오 | max 3 | 기기 조건(1.5.0) — `desktop`·`mobile`·`tablet` 중 선택. 비우면 무관 |
| issue_from | body | date | 아니오 | — | 발급기간 시작 일시 (미입력 시 상시발급) |
| issue_to | body | date | 아니오 | — | 발급기간 종료 일시 (issue_from 이후) |
| is_combinable | body | boolean | 아니오 | — | 다른 쿠폰과 중복 사용 가능 여부. 문자열 `"true"`/`"false"`/`"1"`/`"0"` 도 수용해 boolean 으로 정규화한다 (해석 불가값은 422) |
| target_scope | body | string | 아니오 | `all`, `products`, `categories` | 적용 범위: all(전체 상품), products(특정 상품), categories(특정 카테고리) |
| products | body | array | 아니오 | — | 적용 상품 목록 (`target_scope=products`), 항목별 `{id, type: include\|exclude}` |
| categories | body | array | 아니오 | — | 적용 카테고리 목록 (`target_scope=categories`), 항목별 `{id, type: include\|exclude}` |
| periodic_cycle.type | body | string | 아니오 | `monthly_day`, `weekday`, `quarter_first` | 등급 정기 지급 주기 종류(1.5.0) — `monthly_day`(매월 `day` 일)·`weekday`(매주 `day` 요일)·`quarter_first`(분기 첫날 1·4·7·10월 1일). `issue_condition=grade_periodic` 이면 필수 |
| periodic_cycle.day | body | integer | 아니오 | min 1, max 31 | 지급일 — `monthly_day` 면 날짜(1~31, 그 달에 없으면 말일), `weekday` 면 ISO 요일(1=월~7=일). `quarter_first` 는 불필요 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.coupon.create_validation_rules`).

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/promotion-coupons HTTP/1.1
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
    "target_type": "product_amount",
    "discount_type": "fixed",
    "discount_value": 1,
    "discount_max_amount": 1,
    "min_order_amount": 1,
    "issue_method": "direct",
    "issue_condition": "manual",
    "issue_status": "issuing",
    "total_quantity": 1,
    "per_user_limit": 1,
    "valid_type": "period",
    "valid_days": 1,
    "valid_from": "2026-01-01",
    "valid_to": "2026-01-01",
    "issue_from": "2026-01-01",
    "issue_to": "2026-01-01",
    "is_combinable": true,
    "target_scope": "all",
    "products": [
        "예시값"
    ],
    "categories": [
        "예시값"
    ]
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (생성된 쿠폰 = `CouponResource`, 상세 조회(show)와 동일한 필드 집합)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 생성된 쿠폰의 기본 키 |
| name | object | `{"ko":"신규가입 쿠폰","en":"Signup Coupon"}` | 쿠폰명 (로케일별 값 객체) |
| localized_name | string | `신규가입 쿠폰` | `name` 의 현재 로케일 해석 값 |
| description | object\|null | `null` | 쿠폰 설명 (로케일별 값 객체) |
| localized_description | string\|null | `null` | `description` 의 현재 로케일 해석 값 |
| target_type | string | `order_amount` | 적용대상: product_amount(상품금액), order_amount(주문금액), shipping_fee(배송비) |
| target_type_label | string | `주문금액` | `target_type` 의 다국어 라벨 |
| target_type_badge_color | string | `blue` | `target_type` 배지 색상 (상품금액=teal, 주문금액=blue, 배송비=orange) |
| discount_type | string | `fixed` | 혜택유형: fixed(정액), rate(정률 %) |
| discount_type_label | string | `정액할인` | `discount_type` 의 다국어 라벨 |
| discount_value | number | `1000` | 혜택값 (정액=할인 금액, 정률=할인율 %) |
| discount_max_amount | number\|null | `null` | 최대 할인액 (정률·정액 공통 상한, 미설정 null) |
| min_order_amount | number | `0` | 쿠폰 적용 최소 주문금액 (0=제한 없음) |
| benefit_formatted | string | `1,000원 할인` | 혜택 표시용 포맷 문자열 |
| multi_currency_discount_value | object\|null | `{"KRW":{"price":1000,"formatted":"1,000원","is_default":true,"editable":true}}` | 정액 할인 금액의 통화별 환산 맵 (정률은 null) |
| multi_currency_min_order_amount | object\|null | `null` | 최소 주문금액의 통화별 환산 맵 (0이면 null) |
| multi_currency_discount_max_amount | object\|null | `null` | 최대 할인액의 통화별 환산 맵 (미설정 시 null) |
| issue_method | string | `download` | 발급방법: direct(직접발급), download(다운로드), auto(자동 발급 — 가입·첫구매·생일·등급 조건에 맞으면 쿠폰함에 넣어 준다), auto_apply(자동 적용 — 다운로드·발급 없이 조건이 맞는 주문서에 저절로 붙는다, 1.5.0) |
| issue_method_label | string | `다운로드` | `issue_method` 의 다국어 라벨 |
| issue_method_badge_color | string | `teal` | `issue_method` 배지 색상 (직접발급=gray, 다운로드=teal, 자동 발급=blue, 자동 적용=purple) |
| issue_condition | string | `manual` | 발급조건: manual(수동), signup(회원가입), first_purchase(첫구매), birthday(생일), grade_periodic(등급 정기 지급, 1.5.0), grade_promotion(승급 축하, 1.5.0) |
| issue_condition_label | string | `수동발급` | `issue_condition` 의 다국어 라벨 |
| issue_condition_badge_color | string | `orange` | `issue_condition` 배지 색상 (수동=orange, 회원가입=blue, 첫구매=teal, 생일=pink, 등급 정기 지급=indigo, 승급 축하=amber) |
| issue_status | string | `issuing` | 발급상태: issuing(발급중), stopped(발급중단) |
| target_grade_ids | integer[] | `[]` | 대상 등급 ID(1.5.0, 비면 모든 회원·비회원) |
| target_grade_badges | array | `[]` | 대상 등급의 엠블럼 값(1.5.0) — `{name, badge_color, badge_icon_spec}` 목록, 누구나 쓰면 빈 배열 |
| conditions | object\|null | `null` | 공통 사용 조건(1.5.0) |
| allow_on_sale_discounted | boolean | `true` | 판매가 할인 상품에도 쓸 수 있는지(1.5.0) |
| show_in_product_price | boolean | `true` | 상품 화면의 쿠폰 적용가에 넣는지(1.5.0) |
| periodic_cycle | object\|null | `null` | 등급 정기 지급 주기(1.5.0) |
| issue_status_label | string | `발급중` | `issue_status` 의 다국어 라벨 |
| issue_status_badge_color | string | `blue` | `issue_status` 배지 색상 (발급중=blue, 발급중단=orange) |
| total_quantity | integer\|null | `null` | 총 발급 수량 (null=무제한) |
| issued_count | integer | `0` | 현재까지 발급된 수량 (생성 직후 0) |
| per_user_limit | integer | `1` | 회원 1인당 발급 제한 수량 (0=무제한) |
| issue_count_formatted | string | `0/무제한` | 발급 수량 표시용 포맷 문자열 |
| valid_type | string | `period` | 유효기간 유형: period(기간 지정), days_from_issue(발급일로부터 N일) |
| valid_days | integer\|null | `null` | 발급일로부터 유효 일수 (valid_type=days_from_issue) |
| valid_from | string\|null | `2026-07-01` | 유효기간 시작일 |
| valid_to | string\|null | `2026-07-31` | 유효기간 종료일 |
| valid_period_formatted | string | `-` | 유효기간 표시용 포맷 문자열 |
| issue_from | string\|null | `null` | 발급기간 시작 일시 (datetime-local 호환) |
| issue_to | string\|null | `null` | 발급기간 종료 일시 (datetime-local 호환) |
| issue_period_formatted | string | `상시발급` | 발급기간 표시용 포맷 문자열 |
| is_combinable | boolean | `false` | 다른 쿠폰과 중복 사용 가능 여부 |
| target_scope | string | `all` | 적용 범위: all(전체 상품), products(특정 상품), categories(특정 카테고리) |
| target_scope_label | string | `전체상품` | `target_scope` 의 다국어 라벨 |
| is_issuable | boolean | `true` | 현재 발급 가능 상태인지 여부 |
| created_at | string | `2026-07-08 10:44:49` | 생성 일시 |
| updated_at | string | `2026-07-08 10:44:49` | 최종 수정 일시 |
| created_by | string\|null | `a1e0a91a-fba6-491c-a53e-7285a5686857` | 등록자(생성한 관리자) 식별자 |
| created_by_name | string | `관리자` | 등록자 이름 (미설정 시 `-`) |
| created_by_email | string\|null | `admin@example.com` | 등록자 이메일 (creator 관계 파생) |
| creator | object\|null | `{"uuid":"a1e0a91a-…","name":"관리자"}` | 생성자 정보 객체 |
| included_products | array | `[]` | 적용 대상 포함 상품 목록 (target_scope=products) |
| excluded_products | array | `[]` | 적용 제외 상품 목록 |
| included_categories | array | `[]` | 적용 대상 포함 카테고리 목록 (target_scope=categories) |
| excluded_categories | array | `[]` | 적용 제외 카테고리 목록 |
| issues_count | integer | `0` | 발급 내역 건수 (집계) |
| abilities | object | `{"can_create":true,"can_update":true,"can_delete":true,"can_auto_apply":false}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵. `can_auto_apply`(1.5.0) = 자동 적용 쿠폰 설정 권한 |

**응답 예시**

```http
HTTP/1.1 201
```

```json
{
    "success": true,
    "message": "쿠폰이 등록되었습니다.",
    "data": {
        "id": 2,
        "name": {
            "ko": "신규가입 쿠폰",
            "en": "Signup Coupon"
        },
        "localized_name": "신규가입 쿠폰",
        "description": null,
        "localized_description": null,
        "target_type": "order_amount",
        "target_type_label": "주문금액",
        "target_type_badge_color": "blue",
        "discount_type": "fixed",
        "discount_type_label": "정액할인",
        "discount_value": 1000,
        "discount_max_amount": null,
        "min_order_amount": 0,
        "benefit_formatted": "1,000원 할인",
        "multi_currency_discount_value": {
            "KRW": {
                "price": 1000,
                "formatted": "1,000원",
                "is_default": true,
                "editable": true
            }
        },
        "multi_currency_min_order_amount": null,
        "multi_currency_discount_max_amount": null,
        "issue_method": "download",
        "issue_method_label": "다운로드",
        "issue_method_badge_color": "teal",
        "issue_condition": "manual",
        "issue_condition_label": "수동발급",
        "issue_condition_badge_color": "orange",
        "issue_status": "issuing",
        "issue_status_label": "발급중",
        "issue_status_badge_color": "blue",
        "total_quantity": null,
        "issued_count": 0,
        "per_user_limit": 1,
        "issue_count_formatted": "0/무제한",
        "valid_type": "period",
        "valid_days": null,
        "valid_from": "2026-07-01",
        "valid_to": "2026-07-31",
        "valid_period_formatted": "2026-07-01 ~ 2026-07-31",
        "issue_from": null,
        "issue_to": null,
        "issue_period_formatted": "상시발급",
        "is_combinable": false,
        "target_scope": "all",
        "target_scope_label": "전체상품",
        "is_issuable": true,
        "created_at": "2026-07-08 10:44:49",
        "updated_at": "2026-07-08 10:44:49",
        "created_by": "a1e0a91a-fba6-491c-a53e-7285a5686857",
        "created_by_name": "관리자",
        "created_by_email": "admin@example.com",
        "creator": {
            "uuid": "a1e0a91a-fba6-491c-a53e-7285a5686857",
            "name": "관리자"
        },
        "included_products": [],
        "excluded_products": [],
        "included_categories": [],
        "excluded_categories": [],
        "issues_count": 0,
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
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.promotion-coupon.create`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명** 관리자가 새 프로모션 쿠폰(정의)을 생성합니다. `permission:sirsoft-ecommerce.promotion-coupon.create` 권한이 필요하며, 다국어 쿠폰명(`name`), 적용대상·혜택유형·혜택값, 발급방법/조건/상태, 유효기간·발급기간, 회원당 한도, 적용 범위(`target_scope`: all·products·categories)와 그에 따른 상품/카테고리 배열을 받아 `CouponService::createCoupon()`이 저장하고 생성된 쿠폰을 201로 반환합니다. `target_scope` 가 products/categories 일 때만 각 배열이 의미를 가지며, 확장은 `sirsoft-ecommerce.coupon.create_validation_rules` 필터로 검증 규칙을 추가할 수 있습니다. 다국어 `name` 에서 사이트 기본 언어(환경설정 「기본 언어」) 값을 비우면 422 오류가 칸 이름과 언어 이름을 함께 알립니다(「쿠폰명의 한국어(ko) 값은 필수입니다.」 / "The English (en) value of the Coupon Name field is required."). 자동 발급(`issue_method=auto`, 1.5.0 에서 이름을 「자동발급」→「자동 발급」으로 바꿈)은 조건이 `signup`·`first_purchase`·`birthday`·`grade_periodic`·`grade_promotion` 이어야 하고 직접·다운로드·자동 적용(`auto_apply`)은 `manual` 이어야 하며(어긋나면 422), 자동 적용 쿠폰을 만들거나 바꾸려면 권한 `sirsoft-ecommerce.promotion-coupon.auto-apply` 가 필요하고(없으면 422 `issue_method`), `grade_periodic` 은 `periodic_cycle` 이 없으면 422 이며, 자동 발급의 `per_user_limit` 은 0 으로 고정된다(1.4.1). 응답에는 `first_purchase_trigger_status`·`notify_enabled`·`notify_marketing_only`·`notification_type`(`coupon_issued.{id}`)·`birthday_field_configured`(생일 항목 지정 여부)가 실린다 — 회원용 응답에는 이 칸들이 실리지 않는다.


### PATCH /api/modules/sirsoft-ecommerce/admin/promotion-coupons/bulk-status
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.promotion-coupons.bulk-status -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.promotion-coupons.bulk-status`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CouponController@bulkUpdateStatus`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:admin,sirsoft-ecommerce.promotion-coupon.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| ids | body | array | 예 | min 1 | 대상 리소스 식별자 배열 (대량 작업 대상) |
| issue_status | body | string | 예 | `issuing`, `stopped` | 일괄 적용할 발급상태: issuing(발급중), stopped(발급중단) |

**요청 예시**

```http
PATCH /api/modules/sirsoft-ecommerce/admin/promotion-coupons/bulk-status HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "ids": [
        "예시값"
    ],
    "issue_status": "issuing"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| updated_count | integer | `3` | 발급상태가 실제로 변경된 쿠폰 건수 (`CouponService::bulkUpdateIssueStatus()` 반환값) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "3개 쿠폰의 발급상태가 변경되었습니다.",
    "data": {
        "updated_count": 3
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.promotion-coupon.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명** 관리자가 여러 쿠폰의 발급상태(`issue_status`: issuing·stopped)를 한 번에 변경합니다. `permission:sirsoft-ecommerce.promotion-coupon.update` 권한이 필요하고 `ids` 로 대상 쿠폰들을 지정하며, `CouponService::bulkUpdateIssueStatus()`가 일괄 갱신 후 변경된 건수(`updated_count`)를 반환합니다. 쿠폰 목록에서 여러 항목을 선택해 발급을 일괄 중단/재개할 때 사용합니다.


### DELETE /api/modules/sirsoft-ecommerce/admin/promotion-coupons/{id}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.promotion-coupons.destroy -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.promotion-coupons.destroy`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CouponController@destroy`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:admin,sirsoft-ecommerce.promotion-coupon.delete`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |

**요청 예시**

```http
DELETE /api/modules/sirsoft-ecommerce/admin/promotion-coupons/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| coupon_id | integer | `52` | 삭제된 쿠폰(정의)의 ID |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "쿠폰이 삭제되었습니다.",
    "data": {
        "coupon_id": 52
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 400 | Bad Request | `{id}` 에 해당하는 쿠폰이 없는 경우 (`CouponOperationException` — 메시지 `exceptions.operation_failed`: "작업 처리 중 오류가 발생했습니다.") |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.promotion-coupon.delete`)이 없거나, 대상 쿠폰이 요청자의 **스코프 밖**인 경우 (`auth.scope_denied`) |
| 500 | Internal Server Error | 서버 내부 오류 — 도메인 규칙 위반이 아닌 예외(인프라 장애·코드 결함)는 4xx 로 뭉개지 않고 500 으로 구분한다 |

<!-- @generated:end -->

**설명** 관리자가 프로모션 쿠폰(정의) 1건을 삭제합니다. `permission:sirsoft-ecommerce.promotion-coupon.delete` 권한이 필요하며, `CouponService::deleteCoupon()`이 삭제를 수행합니다(쿠폰 모델은 소프트 삭제 대상). 대상 쿠폰이 없으면 400(`exceptions.operation_failed`)으로 응답합니다 — 발급 내역이 있어도 삭제는 막지 않으며, 연결된 상품·카테고리·기획전 쿠폰 구역 연결을 함께 지웁니다.


### GET /api/modules/sirsoft-ecommerce/admin/promotion-coupons/{id}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.promotion-coupons.show -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.promotion-coupons.show`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CouponController@show`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:admin,sirsoft-ecommerce.promotion-coupon.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/promotion-coupons/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (`CouponResource`) — 생성(`POST /admin/promotion-coupons`) 201 응답의 `data` 와 동일 스키마이므로 필드 표는 그 절을 참조합니다._

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "쿠폰 정보를 조회했습니다.",
    "data": {
        "id": 2,
        "name": "신규가입 쿠폰",
        "discount_type": "fixed",
        "discount_value": 5000,
        "issue_status": "issuing",
        "is_combinable": false,
        "target_scope": "all",
        "abilities": {
            "can_create": true,
            "can_update": true,
            "can_delete": true
        }
    }
}
```

_예시는 대표 필드만 발췌한 축약본입니다. 전체 필드는 생성 201 응답 예시와 동일합니다._

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.promotion-coupon.read`)이 없거나, 대상 쿠폰이 요청자의 **스코프 밖**인 경우 (`auth.scope_denied`) |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명** 관리자가 프로모션 쿠폰 1건의 상세 정보를 조회합니다. `permission:sirsoft-ecommerce.promotion-coupon.read` 권한이 필요하며, `CouponService::getCoupon()`이 쿠폰 정의와 함께 적용 범위(included/excluded products·categories)까지 로드해 `CouponResource`로 반환합니다. 목록(index)보다 상세한 필드(적용 대상 상품/카테고리 목록 등)를 포함하며, 해당 쿠폰이 없으면 404 를 반환합니다.


### PUT /api/modules/sirsoft-ecommerce/admin/promotion-coupons/{id}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.promotion-coupons.update -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.promotion-coupons.update`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CouponController@update`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:admin,sirsoft-ecommerce.promotion-coupon.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |
| name | body | array | 아니오 (보내면 필수값) | — | 대상의 이름/명칭 |
| description | body | array | 아니오 | — | 설명 |
| target_type | body | string | 아니오 (보내면 필수값) | `product_amount`, `order_amount`, `shipping_fee` | 적용대상(할인 기준): 상품금액/주문금액/배송비 |
| discount_type | body | string | 아니오 (보내면 필수값) | `fixed`, `rate` | 혜택유형: fixed(정액 금액), rate(정률 %) |
| discount_value | body | number | 아니오 (보내면 필수값) | min 1 | 혜택값 (정액이면 할인 금액, 정률이면 1~100 할인율 %) |
| discount_max_amount | body | number | 아니오 | min 0 | 최대 할인액 (정률·정액 공통 상한 금액, 비우면 무제한) |
| min_order_amount | body | number | 아니오 | min 0 | 쿠폰 적용 최소 주문금액 (미입력 시 0=제한 없음) |
| issue_method | body | string | 아니오 (보내면 필수값) | `direct`, `download`, `auto`, `auto_apply` | 발급방법: direct(직접발급), download(다운로드), auto(자동 발급 — 가입·첫구매·생일·등급 조건에 맞으면 쿠폰함에 넣어 준다), auto_apply(자동 적용 — 다운로드·발급 없이 조건이 맞는 주문서에 저절로 붙는다, 1.5.0). `auto_apply` 로 만들거나 바꾸려면 권한 `sirsoft-ecommerce.promotion-coupon.auto-apply` 가 있어야 하며(없으면 422 `issue_method`), 이때 발급조건은 `manual`, 유효기간은 적용 기간(`period`)으로 채워지고 발급 알림은 꺼진다 |
| issue_condition | body | string | 아니오 (보내면 필수값) | `manual`, `signup`, `first_purchase`, `birthday`, `grade_periodic`, `grade_promotion` | 발급조건: manual(수동), signup(회원가입), first_purchase(첫구매), birthday(생일), grade_periodic(등급 정기 지급, 1.5.0), grade_promotion(승급 축하, 1.5.0). `grade_periodic` 은 `periodic_cycle` 이 있어야 한다 |
| target_grade_ids | body | integer[] | 아니오 | 최대 20개, 회원 등급 ID | 대상 등급(1.5.0). 비우면 `null` = 모든 회원·비회원. 다운로드·사용·자동 적용 판정에 쓴다 |
| conditions | body | object | 아니오 | — | 공통 사용 조건(1.5.0) — 자동 적용·일반 쿠폰 모두 주문이 이 조건에 맞을 때만 쓴다 |
| allow_on_sale_discounted | body | boolean | 아니오 | — | 판매가 할인(타임세일·기획전·등급)이 걸린 상품에도 쓸 수 있는지(1.5.0, 기본 true). false 면 그 줄에 상품쿠폰이 붙지 않는다 |
| show_in_product_price | body | boolean | 아니오 | — | 상품 화면의 쿠폰 적용가에 넣을지(1.5.0, 기본 true). false 여도 주문서에서는 쓸 수 있다 |
| periodic_cycle | body | object | 아니오 | — | 등급 정기 지급 주기(1.5.0). `type` = `monthly_day`(매월 `day` 일, 1~31) · `weekday`(매주 `day` 요일, 1~7) · `quarter_first`(분기 첫날, `day` 불필요) |
| first_purchase_trigger_status | body | string | 아니오 | `payment_complete`, `preparing`, `shipping`, `delivered`, `confirmed` | 첫구매 쿠폰의 발급 시점 주문 상태(1.4.1). `issue_condition=first_purchase` 일 때만 의미가 있고, 등록에서 비우면 `confirmed` 로 채운다. 다른 조건이면 null 로 바뀐다 |
| notify_enabled | body | boolean | 아니오 | — | 발급 알림 사용(1.4.1). 켜면 이 쿠폰 전용 알림 종류 `coupon_issued.{id}` 를 만든다. `issue_method=download` 면 false 로 바뀐다. 문자열 `"true"`/`"1"` 도 수용 |
| notify_marketing_only | body | boolean | 아니오 | — | 광고성 안내(1.4.1). 켜면 제목에 「(광고) 」가 붙고 메일·문자·알림톡은 마케팅 수신 동의 회원에게만 간다(미동의 회원은 사이트 알림만). 1.4.2 부터 이 쿠폰의 발급 메일은 광고성 메일로 표시되어 원클릭 수신거부 헤더와 본문 수신거부 안내가 붙는다(마케팅 플러그인이 켜져 있을 때, 템플릿 변수 `{unsubscribe_url}`) |
| issue_status | body | string | 아니오 (보내면 필수값) | `issuing`, `stopped` | 발급상태: issuing(발급중), stopped(발급중단) |
| total_quantity | body | integer | 아니오 | min 1 | 총 발급 수량 (미입력 시 무제한) |
| per_user_limit | body | integer | 아니오 (보내면 필수값) | min 0 | 회원 1인당 발급 제한 수량 (0=무제한) |
| valid_type | body | string | 아니오 (보내면 필수값) | `period`, `days_from_issue` | 유효기간 유형: period(기간 지정, valid_from/valid_to 필수), days_from_issue(발급일로부터 N일, valid_days 필수) |
| valid_days | body | integer | 아니오 | min 1 | 발급일로부터 유효 일수 (valid_type=days_from_issue 시 필수) |
| valid_from | body | date | 아니오 | — | 유효기간 시작일 (valid_type=period 시 필수) |
| valid_to | body | date | 아니오 | — | 유효기간 종료일 (valid_type=period 시 필수, valid_from 이후) |
| conditions.targets | body | array | 아니오 | — | 적용 대상 묶음(1.5.0) — 상품·카테고리(하위 포함)·기획전(진행 중)·브랜드·라벨 ID. 여러 종류가 차 있으면 하나라도 맞으면 대상(OR), 모두 비면 전체 상품 |
| conditions.targets.product_ids | body | array | 아니오 | max 500 | product 식별자 배열 |
| conditions.targets.category_ids | body | array | 아니오 | max 500 | category 식별자 배열 |
| conditions.targets.exhibition_ids | body | array | 아니오 | max 500 | exhibition 식별자 배열 |
| conditions.targets.brand_ids | body | array | 아니오 | max 500 | brand 식별자 배열 |
| conditions.targets.label_ids | body | array | 아니오 | max 500 | label 식별자 배열 |
| conditions.excludes | body | array | 아니오 | — | 제외 대상 묶음(1.5.0) — 상품·카테고리(하위 포함)·브랜드 ID. 대상에 들어도 여기 맞으면 뺀다 |
| conditions.excludes.product_ids | body | array | 아니오 | max 500 | product 식별자 배열 |
| conditions.excludes.category_ids | body | array | 아니오 | max 500 | category 식별자 배열 |
| conditions.excludes.brand_ids | body | array | 아니오 | max 500 | brand 식별자 배열 |
| conditions.exclude_already_discounted | body | boolean | 아니오 | — | 이미 할인 중인 상품 제외(1.5.0). 켜면 정가보다 싼 판매가이거나 판매가 할인을 받은 줄에는 쓰지 않는다 |
| conditions.period | body | array | 아니오 | — | 적용 기간 `{from, to}`(1.5.0, 사이트 시간대). 비운 쪽은 제한 없음 |
| conditions.period.from | body | date | 아니오 | — | 조회 시작 값 (기간/범위 하한) |
| conditions.period.to | body | date | 아니오 | — | 조회 종료 값 (기간/범위 상한) |
| conditions.recurrence | body | array | 아니오 | — | 반복 적용 조건 `{type, days}`(1.5.0) |
| conditions.recurrence.type | body | string | 아니오 | — | 반복 방식 — `none`(반복 없음, 기본)·`monthly_days`(매월 `days` 의 날짜)·`weekdays`(매주 `days` 의 요일, 1=월~7=일) |
| conditions.recurrence.days | body | array | 아니오 | max 31 | 반복 날짜 목록 — `monthly_days` 면 날짜(1~31), `weekdays` 면 ISO 요일(1~7). 비우면 반복 제한 없음 |
| conditions.time_window | body | array | 아니오 | — | 적용 시간대 `{from, to}`(1.5.0, `H:i`, 사이트 시간대). 둘 다 있을 때만 보며 `from` > `to` 면 자정을 넘는 구간 |
| conditions.time_window.from | body | date | 아니오 | — | 조회 시작 값 (기간/범위 하한) |
| conditions.time_window.to | body | date | 아니오 | — | 조회 종료 값 (기간/범위 상한) |
| conditions.birthday_month | body | boolean | 아니오 | — | 생일 달 회원만(1.5.0). 켜면 회원의 생일 달에만 쓸 수 있다(비회원·생일 미등록은 불충족) |
| conditions.min_amount | body | number | 아니오 | min 0, max 999999999 | 최소 주문 금액(1.5.0) — 조건 대상 줄의 소계 합 기준. 0·비우면 제한 없음 |
| conditions.min_quantity | body | integer | 아니오 | min 0, max 100000 | 최소 주문 수량(1.5.0) — 조건 대상 줄의 수량 합 기준. 0·비우면 제한 없음 |
| conditions.max_discount_per_order | body | number | 아니오 | min 0, max 999999999 | 주문당 최대 할인 금액(1.5.0). 0·비우면 무제한(저장 전 null 로 바뀐다) |
| conditions.max_discount_per_member_month | body | number | 아니오 | min 0, max 999999999 | 회원 월 최대 할인 금액(1.5.0) — 한 회원이 이 쿠폰으로 한 달(사이트 시간대)에 받는 할인 합계 상한. 0·비우면 무제한 |
| conditions.payment_methods | body | array | 아니오 | max 50 | 결제수단 조건(1.5.0) — 등록된 결제수단 ID 목록. 비우면 무관, 결제수단을 고르기 전에는 불충족 |
| conditions.shipping_countries | body | array | 아니오 | max 300 | 배송 국가 조건(1.5.0) — 2자리 국가 코드 목록. 비우면 무관 |
| conditions.devices | body | array | 아니오 | max 3 | 기기 조건(1.5.0) — `desktop`·`mobile`·`tablet` 중 선택. 비우면 무관 |
| issue_from | body | date | 아니오 | — | 발급기간 시작 일시 (미입력 시 상시발급) |
| issue_to | body | date | 아니오 | — | 발급기간 종료 일시 (issue_from 이후) |
| is_combinable | body | boolean | 아니오 | — | 다른 쿠폰과 중복 사용 가능 여부. 문자열 `"true"`/`"false"`/`"1"`/`"0"` 도 수용해 boolean 으로 정규화한다 (해석 불가값은 422) |
| target_scope | body | string | 아니오 | `all`, `products`, `categories` | 적용 범위: all(전체 상품), products(특정 상품), categories(특정 카테고리) |
| products | body | array | 아니오 | — | 적용 상품 목록 (`target_scope=products`), 항목별 `{id, type: include\|exclude}` |
| categories | body | array | 아니오 | — | 적용 카테고리 목록 (`target_scope=categories`), 항목별 `{id, type: include\|exclude}` |
| periodic_cycle.type | body | string | 아니오 | `monthly_day`, `weekday`, `quarter_first` | 등급 정기 지급 주기 종류(1.5.0) — `monthly_day`(매월 `day` 일)·`weekday`(매주 `day` 요일)·`quarter_first`(분기 첫날 1·4·7·10월 1일). `issue_condition=grade_periodic` 이면 필수 |
| periodic_cycle.day | body | integer | 아니오 | min 1, max 31 | 지급일 — `monthly_day` 면 날짜(1~31, 그 달에 없으면 말일), `weekday` 면 ISO 요일(1=월~7=일). `quarter_first` 는 불필요 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.coupon.update_validation_rules`).

**요청 예시**

```http
PUT /api/modules/sirsoft-ecommerce/admin/promotion-coupons/{id} HTTP/1.1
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
    "target_type": "product_amount",
    "discount_type": "fixed",
    "discount_value": 1,
    "discount_max_amount": 1,
    "min_order_amount": 1,
    "issue_method": "direct",
    "issue_condition": "manual",
    "issue_status": "issuing",
    "total_quantity": 1,
    "per_user_limit": 1,
    "valid_type": "period",
    "valid_days": 1,
    "valid_from": "2026-01-01",
    "valid_to": "2026-01-01",
    "issue_from": "2026-01-01",
    "issue_to": "2026-01-01",
    "is_combinable": true,
    "target_scope": "all",
    "products": [
        "예시값"
    ],
    "categories": [
        "예시값"
    ]
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (수정된 쿠폰 = `CouponResource`, 상세 조회(show)와 동일한 필드 집합)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 수정된 쿠폰의 기본 키 |
| name | object | `{"ko":"API 문서 샘플 쿠폰(수정)","en":"API Doc Sample Coupon (edited)"}` | 쿠폰명 (로케일별 값 객체) |
| localized_name | string | `API 문서 샘플 쿠폰(수정)` | `name` 의 현재 로케일 해석 값 |
| description | object\|null | `null` | 쿠폰 설명 (로케일별 값 객체) |
| localized_description | string\|null | `null` | `description` 의 현재 로케일 해석 값 |
| target_type | string | `order_amount` | 적용대상: product_amount, order_amount, shipping_fee |
| target_type_label | string | `주문금액` | `target_type` 의 다국어 라벨 |
| target_type_badge_color | string | `blue` | `target_type` 배지 색상 |
| discount_type | string | `fixed` | 혜택유형: fixed(정액), rate(정률 %) |
| discount_type_label | string | `정액할인` | `discount_type` 의 다국어 라벨 |
| discount_value | number | `2000` | 혜택값 (정액=할인 금액, 정률=할인율 %) |
| discount_max_amount | number\|null | `null` | 최대 할인액 (정률·정액 공통 상한) |
| min_order_amount | number | `0` | 쿠폰 적용 최소 주문금액 (0=제한 없음) |
| benefit_formatted | string | `2,000원 할인` | 혜택 표시용 포맷 문자열 |
| multi_currency_discount_value | object\|null | `{"KRW":{"price":2000,"formatted":"2,000원","is_default":true,"editable":true}}` | 정액 할인 금액의 통화별 환산 맵 (정률은 null) |
| multi_currency_min_order_amount | object\|null | `null` | 최소 주문금액의 통화별 환산 맵 (0이면 null) |
| multi_currency_discount_max_amount | object\|null | `null` | 최대 할인액의 통화별 환산 맵 (미설정 시 null) |
| issue_method | string | `download` | 발급방법: direct(직접발급), download(다운로드), auto(자동 발급 — 가입·첫구매·생일·등급 조건에 맞으면 쿠폰함에 넣어 준다), auto_apply(자동 적용 — 다운로드·발급 없이 조건이 맞는 주문서에 저절로 붙는다, 1.5.0) |
| issue_method_label | string | `다운로드` | `issue_method` 의 다국어 라벨 |
| issue_method_badge_color | string | `teal` | `issue_method` 배지 색상 (직접발급=gray, 다운로드=teal, 자동 발급=blue, 자동 적용=purple) |
| issue_condition | string | `manual` | 발급조건: manual(수동), signup(회원가입), first_purchase(첫구매), birthday(생일), grade_periodic(등급 정기 지급, 1.5.0), grade_promotion(승급 축하, 1.5.0) |
| issue_condition_label | string | `수동발급` | `issue_condition` 의 다국어 라벨 |
| issue_condition_badge_color | string | `orange` | `issue_condition` 배지 색상 (수동=orange, 회원가입=blue, 첫구매=teal, 생일=pink, 등급 정기 지급=indigo, 승급 축하=amber) |
| issue_status | string | `issuing` | 발급상태: issuing(발급중), stopped(발급중단) |
| target_grade_ids | integer[] | `[]` | 대상 등급 ID(1.5.0, 비면 모든 회원·비회원) |
| target_grade_badges | array | `[]` | 대상 등급의 엠블럼 값(1.5.0) — `{name, badge_color, badge_icon_spec}` 목록, 누구나 쓰면 빈 배열 |
| conditions | object\|null | `null` | 공통 사용 조건(1.5.0) |
| allow_on_sale_discounted | boolean | `true` | 판매가 할인 상품에도 쓸 수 있는지(1.5.0) |
| show_in_product_price | boolean | `true` | 상품 화면의 쿠폰 적용가에 넣는지(1.5.0) |
| periodic_cycle | object\|null | `null` | 등급 정기 지급 주기(1.5.0) |
| issue_status_label | string | `발급중` | `issue_status` 의 다국어 라벨 |
| issue_status_badge_color | string | `blue` | `issue_status` 배지 색상 |
| total_quantity | integer\|null | `null` | 총 발급 수량 (null=무제한) |
| issued_count | integer | `0` | 현재까지 발급된 수량 |
| per_user_limit | integer | `1` | 회원 1인당 발급 제한 수량 (0=무제한) |
| issue_count_formatted | string | `0/무제한` | 발급 수량 표시용 포맷 문자열 |
| valid_type | string | `period` | 유효기간 유형: period, days_from_issue |
| valid_days | integer\|null | `null` | 발급일로부터 유효 일수 |
| valid_from | string\|null | `2026-07-01` | 유효기간 시작일 |
| valid_to | string\|null | `2026-07-31` | 유효기간 종료일 |
| valid_period_formatted | string | `2026-07-01 ~ 2026-07-31` | 유효기간 표시용 포맷 문자열 |
| issue_from | string\|null | `null` | 발급기간 시작 일시 |
| issue_to | string\|null | `null` | 발급기간 종료 일시 |
| issue_period_formatted | string | `상시발급` | 발급기간 표시용 포맷 문자열 |
| is_combinable | boolean | `false` | 다른 쿠폰과 중복 사용 가능 여부 |
| target_scope | string | `all` | 적용 범위: all, products, categories |
| target_scope_label | string | `전체상품` | `target_scope` 의 다국어 라벨 |
| is_issuable | boolean | `true` | 현재 발급 가능 상태인지 여부 |
| created_at | string | `2026-07-08 10:44:49` | 생성 일시 |
| updated_at | string | `2026-07-08 11:02:13` | 최종 수정 일시 (수정 반영) |
| created_by | string\|null | `a1e0a91a-fba6-491c-a53e-7285a5686857` | 등록자 식별자 |
| created_by_name | string | `관리자` | 등록자 이름 (미설정 시 `-`) |
| created_by_email | string\|null | `admin@example.com` | 등록자 이메일 |
| creator | object\|null | `{"uuid":"a1e0a91a-…","name":"관리자"}` | 생성자 정보 객체 |
| included_products | array | `[]` | 적용 대상 포함 상품 목록 (수정 시 동기화 결과) |
| excluded_products | array | `[]` | 적용 제외 상품 목록 |
| included_categories | array | `[]` | 적용 대상 포함 카테고리 목록 |
| excluded_categories | array | `[]` | 적용 제외 카테고리 목록 |
| issues_count | integer | `0` | 발급 내역 건수 (집계) |
| abilities | object | `{"can_create":true,"can_update":true,"can_delete":true,"can_auto_apply":false}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵. `can_auto_apply`(1.5.0) = 자동 적용 쿠폰 설정 권한 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "쿠폰이 수정되었습니다.",
    "data": {
        "id": 1,
        "name": {
            "ko": "API 문서 샘플 쿠폰(수정)",
            "en": "API Doc Sample Coupon (edited)"
        },
        "localized_name": "API 문서 샘플 쿠폰(수정)",
        "description": null,
        "localized_description": null,
        "target_type": "order_amount",
        "target_type_label": "주문금액",
        "target_type_badge_color": "blue",
        "discount_type": "fixed",
        "discount_type_label": "정액할인",
        "discount_value": 2000,
        "discount_max_amount": null,
        "min_order_amount": 0,
        "benefit_formatted": "2,000원 할인",
        "multi_currency_discount_value": {
            "KRW": {
                "price": 2000,
                "formatted": "2,000원",
                "is_default": true,
                "editable": true
            }
        },
        "multi_currency_min_order_amount": null,
        "multi_currency_discount_max_amount": null,
        "issue_method": "download",
        "issue_method_label": "다운로드",
        "issue_method_badge_color": "teal",
        "issue_condition": "manual",
        "issue_condition_label": "수동발급",
        "issue_condition_badge_color": "orange",
        "issue_status": "issuing",
        "issue_status_label": "발급중",
        "issue_status_badge_color": "blue",
        "total_quantity": null,
        "issued_count": 0,
        "per_user_limit": 1,
        "issue_count_formatted": "0/무제한",
        "valid_type": "period",
        "valid_days": null,
        "valid_from": "2026-07-01",
        "valid_to": "2026-07-31",
        "valid_period_formatted": "2026-07-01 ~ 2026-07-31",
        "issue_from": null,
        "issue_to": null,
        "issue_period_formatted": "상시발급",
        "is_combinable": false,
        "target_scope": "all",
        "target_scope_label": "전체상품",
        "is_issuable": true,
        "created_at": "2026-07-08 10:44:49",
        "updated_at": "2026-07-08 11:02:13",
        "created_by": "a1e0a91a-fba6-491c-a53e-7285a5686857",
        "created_by_name": "관리자",
        "created_by_email": "admin@example.com",
        "creator": {
            "uuid": "a1e0a91a-fba6-491c-a53e-7285a5686857",
            "name": "관리자"
        },
        "included_products": [],
        "excluded_products": [],
        "included_categories": [],
        "excluded_categories": [],
        "issues_count": 0,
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
| 400 | Bad Request | 수정 처리 중 예외 발생 시 (`exceptions.operation_failed`: "작업 처리 중 오류가 발생했습니다.") — 대상 쿠폰 미존재도 이 경로로 응답 |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.promotion-coupon.update`)이 없거나, 대상 쿠폰이 요청자의 **스코프 밖**인 경우 (`auth.scope_denied`) |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 500 | Internal Server Error | 서버 내부 오류 — 도메인 규칙 위반이 아닌 예외(인프라 장애·코드 결함)는 4xx 로 뭉개지 않고 500 으로 구분한다 |

<!-- @generated:end -->

**설명** 관리자가 기존 프로모션 쿠폰(정의)의 내용을 수정합니다. `permission:sirsoft-ecommerce.promotion-coupon.update` 권한이 필요하며, 생성과 동일한 필드 집합(쿠폰명·혜택·발급 조건·유효/발급 기간·적용 범위 등)을 받아 `CouponService::updateCoupon()`이 갱신합니다 — 필수 칸도 `sometimes` 규칙이라 보낸 칸만 검증·반영하며, 보낸 칸은 비울 수 없습니다. `target_scope` 변경 시 그에 맞는 상품/카테고리 배열을 함께 보내야 하며, 대상 쿠폰이 없거나 도메인 규칙 위반이면 400(`exceptions.operation_failed`)을 반환합니다. 확장은 `sirsoft-ecommerce.coupon.update_validation_rules` 필터로 검증 규칙을 추가할 수 있습니다. 다국어 `name` 에서 사이트 기본 언어(환경설정 「기본 언어」) 값을 비우면 422 오류가 칸 이름과 언어 이름을 함께 알립니다(「쿠폰명의 한국어(ko) 값은 필수입니다.」 / "The English (en) value of the Coupon Name field is required."). 자동 발급(`issue_method=auto`, 1.5.0 에서 이름을 「자동발급」→「자동 발급」으로 바꿈)은 조건이 `signup`·`first_purchase`·`birthday`·`grade_periodic`·`grade_promotion` 이어야 하고 직접·다운로드·자동 적용(`auto_apply`)은 `manual` 이어야 하며(어긋나면 422), 자동 적용 쿠폰을 만들거나 바꾸려면 권한 `sirsoft-ecommerce.promotion-coupon.auto-apply` 가 필요하고(없으면 422 `issue_method`), `grade_periodic` 은 `periodic_cycle` 이 없으면 422 이며, 자동 발급의 `per_user_limit` 은 0 으로 고정된다(1.4.1). 응답에는 `first_purchase_trigger_status`·`notify_enabled`·`notify_marketing_only`·`notification_type`(`coupon_issued.{id}`)·`birthday_field_configured`(생일 항목 지정 여부)가 실린다 — 회원용 응답에는 이 칸들이 실리지 않는다.


### POST /api/modules/sirsoft-ecommerce/admin/promotion-coupons/{id}/issue-direct
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.promotion-coupons.issue-direct -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.promotion-coupons.issue-direct`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CouponController@issueDirect`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:admin,sirsoft-ecommerce.promotion-coupon.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |
| user_uuids | body | array | 예 | min 1 | 쿠폰을 직접 발급할 대상 회원 UUID 배열 (내부 회원 ID 로 해석 후 발급). 탈퇴 회원이 하나라도 있으면 요청 전체가 422(`user_uuids.{n}`: 「탈퇴한 회원에게는 쿠폰을 발급할 수 없습니다.」) |

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/promotion-coupons/{id}/issue-direct HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "user_uuids": [
        "예시값"
    ]
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (`CouponService::issueDirectly()` 반환 구조)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| issued | integer | `2` | 실제로 발급에 성공한 회원 수 |
| skipped | array | `[{"user_id":15,"reason":"download_limit_exceeded","message":"쿠폰 다운로드 제한 횟수를 초과했습니다."}]` | 발급이 건너뛰어진 회원 목록 (전체 롤백 없이 회원 단위로 누적) |
| skipped[].user_id | integer | `15` | 건너뛴 회원의 내부 회원 ID |
| skipped[].reason | string | `download_limit_exceeded` | 건너뛴 사유 코드 (`CouponNotIssuableException` 사유 식별자 — 쿠폰 일괄 받기와 같은 체계. 그 밖의 예외는 `operation_failed`) |
| skipped[].message | string | `쿠폰 다운로드 제한 횟수를 초과했습니다.` | 건너뛴 사유 문구 (예외 메시지) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "2명에게 발급했습니다. (1명은 발급 조건 미충족으로 제외)",
    "data": {
        "issued": 2,
        "skipped": [
            {
                "user_id": 15,
                "reason": "download_limit_exceeded",
                "message": "쿠폰 다운로드 제한 횟수를 초과했습니다."
            }
        ]
    }
}
```

> 건너뛴 회원이 없으면 메시지는 `messages.coupons.direct_issued`(`":issued명에게 쿠폰을 발급했습니다."`)이고 `skipped` 는 `[]` 입니다.

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 400 | Bad Request | 쿠폰 미존재(`CouponOperationException` — `exceptions.operation_failed`), 또는 쿠폰 자체가 발급 불가 상태(발급중단/기간 외/수량 소진 등)여서 전원 차단된 경우(`CouponNotIssuableException` — 사유별 `messages.coupon.{사유}` 문구) |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.promotion-coupon.update`)이 없거나, 대상 쿠폰이 요청자의 **스코프 밖**인 경우 (`auth.scope_denied`) |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 500 | Internal Server Error | 서버 내부 오류 — 도메인 규칙 위반이 아닌 예외(인프라 장애·코드 결함)는 4xx 로 뭉개지 않고 500 으로 구분한다 |

<!-- @generated:end -->

**설명** 관리자가 지정한 회원들에게 특정 쿠폰을 즉시 직접 발급합니다. `permission:sirsoft-ecommerce.promotion-coupon.update` 권한이 필요하고 대상 회원은 `user_uuids`(uuid 배열)로 지정하며, FormRequest 가 uuid 를 내부 회원 ID 로 해석한 뒤 `CouponService::issueDirectly()`가 발급합니다. 응답에는 실제 발급 건수(`issued`)와 이미 보유/한도 초과 등으로 건너뛴 목록(`skipped`)이 포함되고, 건너뛴 건이 있으면 별도 안내 메시지 키가 사용됩니다. 탈퇴 회원에게는 발급하지 않습니다(7.1.1) — 요청 검증이 422 로 막고, 서비스를 바로 부르는 경로는 `UserCouponService::issueDirectlyToUser()` 가 사유 `user_withdrawn` 으로 거절합니다(배치에서는 `skipped[].reason`).


### GET /api/modules/sirsoft-ecommerce/admin/promotion-coupons/{id}/issues
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.promotion-coupons.issues -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.promotion-coupons.issues`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CouponController@issues`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:admin,sirsoft-ecommerce.promotion-coupon.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |
| user_id | query | uuid | 아니오 | — | user 식별자 |
| status | query | string | 아니오 | `available`, `used`, `expired`, `cancelled` | 상태 필터 (해당 상태의 항목만 조회) |
| per_page | query | integer | 아니오 | min 1, max 100 | 페이지당 항목 수 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.coupon.issues_list_validation_rules`).

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/promotion-coupons/{id}/issues?user_id=9f8b2c1a-4d3e-4a2b-8c1d-0e1f2a3b4c5d&status=available&per_page=1 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_목록 응답: `data.data[]` 배열 항목의 필드 (`CouponIssueResource`) + `data.pagination`._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 발급 내역 ID (기본 키) |
| coupon_id | integer | `1` | 발급된 쿠폰(정의) ID |
| user_id | string\|null | `a1e0a91a-fba6-491c-a53e-7285a5686857` | 발급 대상 회원의 UUID (내부 정수 ID 대신 UUID 노출) |
| coupon_code | string\|null | `WELCOME2026` | 쿠폰 코드 (다운로드 쿠폰 시 발급되는 코드, 없으면 null) |
| status | string | `available` | 발급 내역 상태: available(사용가능), used(사용완료), expired(만료), cancelled(취소) |
| status_label | string | `사용가능` | `status` 의 다국어 라벨 (사용가능/사용완료/기간만료/취소됨) |
| status_badge_color | string | `blue` | `status` 배지 색상 (available=blue, used=green, expired=gray, cancelled=red) |
| issued_at | string\|null | `2026-07-08 10:50:11` | 발급 일시 (사용자 타임존 포맷) |
| expired_at | string\|null | `2026-07-31 23:59:59` | 만료 일시 (사용자 타임존 포맷, 없으면 null) |
| used_at | string\|null | `null` | 사용 일시 (미사용 시 null) |
| order_id | integer\|null | `null` | 쿠폰이 사용된 주문 ID (미사용 시 null) |
| order_number | string\|null | `20260708-1017395602` | 사용된 주문의 주문번호 (order 관계 로드 시) |
| discount_amount | number\|null | `null` | 실제 적용된 할인 금액 (기본 통화 자릿수로 반올림, 미사용 시 null) |
| is_used | boolean | `false` | 사용 완료 여부 (`status === 'used'`) |
| is_expired | boolean | `false` | 만료 여부 |
| is_usable | boolean | `true` | 현재 사용 가능 여부 |
| is_cancellable | boolean | `true` | 관리자 취소 가능 여부 (available 이면서 미만료일 때만 true) |
| user_name | string | `홍길동` | 발급 대상 회원의 표시 이름 (user 관계 로드 시). 실명은 조건이 맞는 관리자 응답에만 `user_real_name` 으로 더해진다([회원 이름과 표시 이름](README.md#회원-이름과-표시-이름)) |

`data.pagination` 은 `current_page`, `last_page`, `per_page`, `total`, `from`, `to`, `has_more_pages` 를 포함합니다.

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "쿠폰 발급 내역을 조회했습니다.",
    "data": {
        "data": [
            {
                "id": 1,
                "coupon_id": 1,
                "user_id": "a1e0a91a-fba6-491c-a53e-7285a5686857",
                "coupon_code": "WELCOME2026",
                "status": "available",
                "status_label": "사용가능",
                "status_badge_color": "blue",
                "issued_at": "2026-07-08 10:50:11",
                "expired_at": "2026-07-31 23:59:59",
                "used_at": null,
                "order_id": null,
                "order_number": null,
                "discount_amount": null,
                "is_used": false,
                "is_expired": false,
                "is_usable": true,
                "is_cancellable": true,
                "user_name": "홍길동"
            }
        ],
        "pagination": {
            "current_page": 1,
            "last_page": 1,
            "per_page": 20,
            "total": 1,
            "from": 1,
            "to": 1,
            "has_more_pages": false
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 400 | Bad Request | `{id}` 에 해당하는 쿠폰이 없는 경우 (`sirsoft-ecommerce::exceptions.coupon_not_found`) |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.promotion-coupon.read`)이 없거나, 대상 쿠폰이 요청자의 **스코프 밖**인 경우 (`auth.scope_denied`) |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 500 | Internal Server Error | 서버 내부 오류 — 도메인 규칙 위반이 아닌 예외(인프라 장애·코드 결함)는 4xx 로 뭉개지 않고 500 으로 구분한다 |

<!-- @generated:end -->

**설명** 관리자가 특정 쿠폰의 회원별 발급 내역을 회원(`user_id`)·상태(available·used·expired·cancelled)로 필터링해 페이지네이션으로 조회합니다. `permission:sirsoft-ecommerce.promotion-coupon.read` 권한이 필요하며, `CouponService::getCouponIssues()`가 조회하고 `CouponIssueCollection`으로 직렬화합니다. 어떤 회원이 이 쿠폰을 받아 언제 사용/만료/취소했는지 추적하는 발급 원장 화면에 사용됩니다.


### DELETE /api/modules/sirsoft-ecommerce/admin/promotion-coupons/{id}/issues/{issueId}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.promotion-coupons.issues.cancel -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.promotion-coupons.issues.cancel`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CouponController@cancelIssue`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:admin,sirsoft-ecommerce.promotion-coupon.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |
| issueId | path | integer | 예 | — | 대상 issue의 식별자 |

**요청 예시**

```http
DELETE /api/modules/sirsoft-ecommerce/admin/promotion-coupons/{id}/issues/{issueId} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (취소 처리된 발급 내역 = `CouponIssueResource`)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 취소된 발급 내역 ID |
| coupon_id | integer | `1` | 발급된 쿠폰(정의) ID |
| user_id | string\|null | `a1e0a91a-fba6-491c-a53e-7285a5686857` | 발급 대상 회원의 UUID |
| coupon_code | string\|null | `WELCOME2026` | 쿠폰 코드 (다운로드 쿠폰 시) |
| status | string | `cancelled` | 취소 처리 후 상태 (항상 `cancelled`) |
| status_label | string | `취소됨` | `status` 의 다국어 라벨 |
| status_badge_color | string | `red` | `status` 배지 색상 (cancelled=red) |
| issued_at | string\|null | `2026-07-08 10:50:11` | 발급 일시 |
| expired_at | string\|null | `2026-07-31 23:59:59` | 만료 일시 |
| used_at | string\|null | `null` | 사용 일시 (미사용 건만 취소 가능하므로 항상 null) |
| order_id | integer\|null | `null` | 사용된 주문 ID (미사용이므로 null) |
| discount_amount | number\|null | `null` | 실제 적용된 할인 금액 (미사용이므로 null) |
| is_used | boolean | `false` | 사용 완료 여부 |
| is_expired | boolean | `false` | 만료 여부 |
| is_usable | boolean | `false` | 현재 사용 가능 여부 (취소되었으므로 false) |
| is_cancellable | boolean | `false` | 추가 취소 가능 여부 (이미 취소되어 false) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "쿠폰 발급이 취소되었습니다.",
    "data": {
        "id": 1,
        "coupon_id": 1,
        "user_id": "a1e0a91a-fba6-491c-a53e-7285a5686857",
        "coupon_code": "WELCOME2026",
        "status": "cancelled",
        "status_label": "취소됨",
        "status_badge_color": "red",
        "issued_at": "2026-07-08 10:50:11",
        "expired_at": "2026-07-31 23:59:59",
        "used_at": null,
        "order_id": null,
        "discount_amount": null,
        "is_used": false,
        "is_expired": false,
        "is_usable": false,
        "is_cancellable": false
    }
}
```

> `order_number` / `user_name` 은 관계가 로드된 경우에만 포함됩니다 (취소 응답에서는 관계를 별도 로드하지 않으므로 생략될 수 있음).

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 400 | Bad Request | 발급 내역 미존재(쿠폰-발급 조합 불일치 포함) 또는 미사용(available) 상태가 아니어서 취소 불가한 경우. 사유 문구("쿠폰 발급 내역을 찾을 수 없습니다." / "미사용 상태의 발급 건만 취소할 수 있습니다.")가 `message` 에 담긴다 (`errors` 없음) |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.promotion-coupon.update`)이 없거나, 대상 쿠폰이 요청자의 **스코프 밖**인 경우 (`auth.scope_denied`) |
| 500 | Internal Server Error | 서버 내부 오류 — 도메인 규칙 위반이 아닌 예외(인프라 장애·코드 결함)는 4xx 로 뭉개지 않고 500 으로 구분한다 |

<!-- @generated:end -->

**설명** 관리자가 특정 쿠폰의 발급 내역 1건을 취소 처리합니다. 대상은 쿠폰 ID(`id`)와 발급 내역 ID(`issueId`) 조합으로 지정하고 `permission:sirsoft-ecommerce.promotion-coupon.update` 권한이 필요하며, `CouponService::cancelIssue()`가 미사용 발급 건만 취소합니다. 이미 사용된 발급 건 등 취소 불가 사유는 예외의 메시지 키로 번역한 문구가 응답 `message` 에 담겨 400 으로 응답합니다.


