# Member Grades API 레퍼런스 (관리자)

> **소유**: module `sirsoft-ecommerce` · **작성**: 사람이 쓴 서술(1.5.0 신규)에 `php artisan api:docgen` 생성 블록(실측 기반)을 더했습니다. @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 회원등급 = 구매 실적 기반 쇼핑 등급(최대 10개). 위가 높은 등급(rank 큰 값). 가입 등급 1개는 지울 수 없다
2. 등급 정의(member-grades.*)와 회원 배정(member-grade-assignments.*)은 권한이 나뉜다 — 등급을 못 바꾸는 운영자도 회원 등급은 바꿀 수 있다
3. 지금 산정 = preview(건수만) → run(백그라운드 실행, runs/{runId} 로 진행 조회)
4. 승인제 등급은 변경 대기(pending)에 쌓이고 approve/reject 로 처리한다. 반려된 회원은 다음 산정에 다시 오른다
5. 회원 상세 등급 탭은 users/{userId} — 숫자 id·uuid 둘 다 받는다
```

---

권한 키: 등급 정의 `sirsoft-ecommerce.member-grades.{read|update}`, 회원 배정 `sirsoft-ecommerce.member-grade-assignments.{read|update}`. 모든 응답은 `{success, message, data}` 이다.

**등급 객체**: `id`, `name`(로케일 맵), `localized_name`, `rank`, `badge_color`(#RRGGBB), `badge_icon_spec`(메뉴 아이콘과 같은 `{type, value, …}` 또는 null), `benefit_text`(로케일 맵), `is_signup_default`, `is_invite_only`, `transition_mode`(auto·approval), `condition_logic`(and·or), `conditions`(조건 키별 `{enabled, min}` — 키는 `purchase_amount`·`order_count`·`membership_days`·`review_count`(+`photo_only`)·`last_purchase_within_days`(기준은 `days`)), `earn_bonus_type`(none·percent·fixed)·`earn_bonus_value`, `shipping_benefit_type`(none·free·threshold)·`shipping_benefit_threshold`·`shipping_benefit_overseas`, `periodic_mileage`(`{amount, cycle, cycle_day, expiry_days}`), `promotion_mileage`, `discount_rules[]`(상시할인 규칙), `member_count`·`restricted_product_count`(이 등급 전용 상품 수 — 삭제 확인 창이 보인다)·`sole_target_coupon_count`(이 등급만 대상으로 하는 발급 중 쿠폰 수 — 삭제하면 발급중단, 삭제 확인 창이 경고한다)(목록·순서 변경 응답에만), `created_at`·`updated_at`. 규칙 수는 화면이 `discount_rules` 길이로 센다.

### GET /api/modules/sirsoft-ecommerce/admin/member-grades
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.member-grades.index -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.index`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\MemberGradeController@index`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.member-grades.read|sirsoft-ecommerce.member-grade-assignments.read`

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/member-grades HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_목록 응답: `data.data[]` 배열 항목의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `27` | 기본 키 (내부 식별자) |
| name | object | `{"en":"E2E-1008 Gold","ko":"E2E-1008 골드"}` | 대상의 이름/명칭 (다국어 필드는 로케일별 값 객체) |
| localized_name | string | `E2E-1008 골드` | `name` 의 현재 로케일 해석 값 (다국어 필드를 표시용 문자열로 해석) |
| rank | integer | `2` | 등급 순서 (클수록 높은 등급, 등급마다 고유) |
| badge_color | string | `#d4a017` | 배지 색 (`#RRGGBB`) |
| badge_icon_spec | null | `null` | 배지 아이콘 (코어 메뉴 아이콘과 같은 `{type, value, …}` 구조 — class·image·svg). 없으면 null |
| badge_icon | object\|null | `null` | 화면에 그릴 아이콘(1.5.0) — `badge_icon_spec` 에서 관리 값을 빼고 이미지 표시 주소(`url`)를 채운 값 |
| benefit_text | null | `null` | 고객용 혜택 안내문 (로케일별 값 객체, 마이페이지 등급 카드에 표시). 없으면 null |
| is_signup_default | boolean | `false` | signup default 여부 |
| is_invite_only | boolean | `true` | invite only 여부 |
| transition_mode | string | `auto` | 이 등급으로 오를 때 전환 방식 (`auto`: 자동 / `approval`: 변경 대기에 쌓였다가 운영자 승인 후) |
| condition_logic | string | `and` | 조건 묶음 (`and`: 켜진 조건 모두 만족 / `or`: 하나라도 만족) |
| conditions | null | `null` | 승급 조건 — 키별 `{enabled, min}` (`purchase_amount`·`order_count`·`membership_days`·`review_count`(+`photo_only`)·`last_purchase_within_days`(기준은 `days`)). 없으면 null(초대 전용·가입 등급 등) |
| earn_bonus_type | string | `percent` | 구매 적립 추가 방식 (`none` / `percent`: 결제금액의 % / `fixed`: 주문상품마다 정액, 수량 무관) |
| earn_bonus_value | string | `1.00` | 적립 추가 값 (`percent` 면 %, `fixed` 면 기준 통화 금액 — 소수 2자리 문자열) |
| shipping_benefit_type | string | `free` | 배송비 혜택 (`none` / `free`: 항상 무료 / `threshold`: 무료배송 기준금액 낮추기) |
| shipping_benefit_threshold | null | `null` | 낮춘 무료배송 기준금액 (기준 통화). `threshold` 가 아니면 null |
| shipping_benefit_overseas | boolean | `false` | 해외 배송에도 배송비 혜택을 적용하는지 |
| periodic_mileage | null | `null` | 정기 적립금 `{amount, cycle, cycle_day, expiry_days}`. 없으면 null |
| promotion_mileage | null | `null` | 승급 축하 적립금 (이 등급으로 오를 때 한 번 지급, 기준 통화). 없으면 null |
| member_count | integer | `1` | member 개수 (집계) |
| restricted_product_count | integer | `1` | restricted product 개수 (집계) |
| sole_target_coupon_count | integer | `0` | sole target coupon 개수 (집계) |
| discount_rules | array | `[{"id":12,"grade_id":27,"name":{"en":"E2E-1008 Gold 5%","…` | 등급 상시할인 규칙 목록 (행마다 `id`·`grade_id`·`name`·`discount_type`(rate·fixed)·`discount_value`·`max_discount_amount`·`conditions`·`exclusive`·`rounding`·`is_active`·`sort_order`) |
| created_at | string | `2026-12-19 18:19:33` | 생성 일시 |
| updated_at | string | `2026-12-19 18:19:33` | 최종 수정 일시 |

**응답 예시**

<!-- @probed -->

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "회원등급 정보를 불러왔습니다.",
    "data": {
        "data": [
            {
                "id": 27,
                "name": {
                    "en": "E2E-1008 Gold",
                    "ko": "E2E-1008 골드"
                },
                "localized_name": "E2E-1008 골드",
                "rank": 2,
                "badge_color": "#d4a017",
                "badge_icon_spec": null,
                "benefit_text": null,
                "is_signup_default": false,
                "is_invite_only": true,
                "transition_mode": "auto",
                "condition_logic": "and",
                "conditions": null,
                "earn_bonus_type": "percent",
                "earn_bonus_value": "1.00",
                "shipping_benefit_type": "free",
                "shipping_benefit_threshold": null,
                "shipping_benefit_overseas": false,
                "periodic_mileage": null,
                "promotion_mileage": null,
                "member_count": 1,
                "restricted_product_count": 1,
                "sole_target_coupon_count": 0,
                "discount_rules": [
                    {
                        "id": 12,
                        "grade_id": 27,
                        "name": {
                            "en": "E2E-1008 Gold 5%",
                            "ko": "E2E-1008 골드 5%"
                        },
                        "discount_type": "rate",
                        "discount_value": "5.00",
                        "max_discount_amount": null,
                        "conditions": {
                            "targets": {
                                "product_ids": [
                                    280
                                ]
                            }
                        },
                        "exclusive": false,
                        "rounding": null,
                        "is_active": true,
                        "sort_order": 0
                    }
                ],
                "created_at": "2026-12-19 18:19:33",
                "updated_at": "2026-12-19 18:19:33"
            },
            {
                "id": 1,
                "name": {
                    "en": "Basic",
                    "ja": "一般",
                    "ko": "일반"
                },
                "localized_name": "일반",
                "rank": 1,
                "badge_color": "#6B7280",
                "badge_icon_spec": null,
                "benefit_text": null,
                "is_signup_default": true,
                "is_invite_only": false,
                "transition_mode": "auto",
                "condition_logic": "and",
                "conditions": null,
                "earn_bonus_type": "none",
                "earn_bonus_value": "0.00",
                "shipping_benefit_type": "none",
                "shipping_benefit_threshold": null,
                "shipping_benefit_overseas": false,
                "periodic_mileage": null,
                "promotion_mileage": null,
                "member_count": 104,
                "restricted_product_count": 0,
                "sole_target_coupon_count": 0,
                "discount_rules": [],
                "created_at": "2026-12-19 16:18:11",
                "updated_at": "2026-12-19 16:18:11"
            }
        ],
        "max": 10,
        "pending_count": 0,
        "abilities": {
            "can_update": true,
            "can_assign": true,
            "can_export": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 토큰 없음·만료 |
| 403 | Forbidden | 두 읽기 권한이 다 없음 |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.index`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\MemberGradeController@index`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.member-grades.read` **또는** `sirsoft-ecommerce.member-grade-assignments.read` (회원 목록 등급 필터·등급 변경 창이 등급 목록을 쓴다)

**응답 필드** (`data` 내부)

| 필드 | 타입 | 설명 |
| --- | --- | --- |
| data[] | array | 등급 객체(높은 등급부터) |
| max | integer | 등급 최대 개수(기본 10) — [등급 추가] 비활성 판정 |
| pending_count | integer | 변경 대기 건수 |
| abilities | object | `can_update`(등급 정의 수정)·`can_assign`(회원 등급 변경)·`can_export`(내보내기 요청 + 배정 조회 권한) |

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 토큰 없음·만료 |
| 403 | Forbidden | 두 읽기 권한이 다 없음 |

### POST /api/modules/sirsoft-ecommerce/admin/member-grades
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.member-grades.store -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.store`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\MemberGradeController@store`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.member-grades.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| name | body | array | 예 | — | 대상의 이름/명칭 |
| name.ko | body | string | 예 | max 50 | 대상의 이름/명칭 — `ko` 로케일 값 |
| rank | body | integer | 예 | min 1, max 1000 | 등급 순서 (클수록 높은 등급, 다른 등급과 겹치면 422) |
| badge_color | body | string | 예 | — | 배지 색 (`#RRGGBB` 형식) |
| badge_icon_spec | body | array | 아니오 | — | 배지 아이콘 (코어 메뉴 아이콘 입력과 같은 `{type, value, …}` 구조, 이미지는 `icon-upload` 응답의 `icon_spec`). 비우면 아이콘 없음 |
| benefit_text | body | array | 아니오 | — | 고객용 혜택 안내문 (로케일별 값 객체, 로케일당 최대 500자) |
| is_signup_default | body | boolean | 아니오 | — | signup default 여부 |
| is_invite_only | body | boolean | 아니오 | — | invite only 여부 |
| transition_mode | body | string | 예 | — | 전환 방식 (`auto`: 자동 / `approval`: 이 등급으로 오르는 회원은 변경 대기에 쌓임) |
| condition_logic | body | string | 예 | — | 조건 묶음 (`and`: 켜진 조건 모두 만족 / `or`: 하나라도 만족) |
| conditions | body | array | 아니오 | — | 승급 조건 (키별 `{enabled, min}`) — 초대 전용·가입 등급이 아니면 1개 이상 켜야 함 |
| earn_bonus_type | body | string | 예 | — | 구매 적립 추가 방식 (`none` / `percent`: 결제금액의 % / `fixed`: 주문상품마다 정액, 수량 무관) |
| earn_bonus_value | body | number | 아니오 | min 0, max 999999999 | 적립 추가 값 (`percent` 면 %, `fixed` 면 기준 통화 금액) |
| shipping_benefit_type | body | string | 예 | — | 배송비 혜택 방식 (`none` / `free`: 항상 무료 / `threshold`: 일정 금액 이상 무료) |
| shipping_benefit_threshold | body | number | 아니오 | min 0, max 999999999 | 낮춘 무료배송 기준금액 (기준 통화) — `shipping_benefit_type` 이 `threshold` 면 필수 |
| shipping_benefit_overseas | body | boolean | 아니오 | — | 해외 배송에도 배송비 혜택 적용 여부 (기본 false) |
| periodic_mileage | body | array | 아니오 | — | 정기 적립금 설정 `{amount, cycle, cycle_day, expiry_days}` |
| periodic_mileage.amount | body | number | 아니오 | min 0, max 999999999 | 정기 적립금 지급 금액 (기준 통화, 0 이면 지급 안 함) |
| periodic_mileage.cycle | body | string | 아니오 | — | 지급 주기 (`monthly`: 매월 / `yearly`: 매년 1월) |
| periodic_mileage.cycle_day | body | integer | 아니오 | min 1, max 28 | 지급일 (매월 N일 또는 매년 1월 N일, 1~28) |
| periodic_mileage.expiry_days | body | integer | 아니오 | min 0, max 3650 | 지급 적립금 유효기간(일) — 0·비우면 마일리지 기본 유효기간 |
| promotion_mileage | body | number | 아니오 | min 0, max 999999999 | 승급 축하 적립금 (이 등급으로 오를 때 한 번 지급, 기준 통화). 0·비우면 지급 안 함 |
| discount_rules | body | array | 아니오 | max 20 | 등급 상시할인 규칙 목록 (최대 20개 — 행마다 `name`·`discount_type`(rate·fixed)·`discount_value`(율은 100 이하)·`max_discount_amount`(0 은 무제한)·`conditions`·`exclusive`·`rounding`·`is_active`·`sort_order`) |
| zero_price_check | body | boolean | 아니오 | — | 판매 금액 0 확인 — `true` 를 보내면 저장 전에 판매 금액이 0 이 되는 상품을 찾아, 있으면 저장하지 않고 409 와 `errors.zero_price` 로 답한다. 확인을 받은 뒤에는 이 값 없이 다시 보내 저장한다. 보내지 않으면 확인 없이 저장한다 |
| conditions.purchase_amount | body | array | 아니오 | — | 구매금액 조건 `{enabled, min}` — 실적 기간의 확정 주문 금액(정책 `amount_basis` 기준) |
| conditions.purchase_amount.enabled | body | boolean | 아니오 | — | 사용 여부 |
| conditions.purchase_amount.min | body | number | 아니오 | min 0, max 999999999 | 구매금액 최솟값 (기준 통화, 이상이면 만족) |
| conditions.order_count | body | array | 아니오 | — | 구매 횟수 조건 `{enabled, min}` — 정책 `min_order_amount_for_count` 미만 주문은 세지 않음 |
| conditions.order_count.enabled | body | boolean | 아니오 | — | 사용 여부 |
| conditions.order_count.min | body | number | 아니오 | min 0, max 999999999 | 구매 횟수 최솟값 (이상이면 만족) |
| conditions.membership_days | body | array | 아니오 | — | 가입 기간 조건 `{enabled, min}` |
| conditions.membership_days.enabled | body | boolean | 아니오 | — | 사용 여부 |
| conditions.membership_days.min | body | number | 아니오 | min 0, max 999999999 | 가입 일수 최솟값 (이상이면 만족) |
| conditions.review_count | body | array | 아니오 | — | 리뷰 수 조건 `{enabled, min, photo_only}` |
| conditions.review_count.enabled | body | boolean | 아니오 | — | 사용 여부 |
| conditions.review_count.min | body | number | 아니오 | min 0, max 999999999 | 리뷰 수 최솟값 (이상이면 만족) |
| conditions.last_purchase_within_days | body | array | 아니오 | — | 최근 구매 조건 `{enabled, days}` — 마지막 구매가 `days` 일 안이면 만족 |
| conditions.last_purchase_within_days.enabled | body | boolean | 아니오 | — | 사용 여부 |
| conditions.last_purchase_within_days.min | body | number | 아니오 | min 0, max 999999999 | 이 조건의 판정에는 쓰지 않음 (기준은 `days`) |
| conditions.review_count.photo_only | body | boolean | 아니오 | — | true 면 사진 리뷰만 셈 |
| conditions.last_purchase_within_days.days | body | integer | 아니오 | min 0, max 3650 | 최근 구매 기준 일수 (마지막 구매가 이 일수 안이면 만족) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.member_grade.list_validation_rules`).

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/member-grades HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "name": [
        "예시 이름"
    ],
    "name.ko": "예시 이름",
    "rank": 1,
    "badge_color": "#4F46E5",
    "badge_icon_spec": [
        "예시값"
    ],
    "benefit_text": [
        "예시값"
    ],
    "is_signup_default": true,
    "is_invite_only": true,
    "transition_mode": "예시값",
    "condition_logic": "예시값",
    "conditions": [
        "예시값"
    ],
    "earn_bonus_type": "예시값",
    "earn_bonus_value": 1,
    "shipping_benefit_type": "예시값",
    "shipping_benefit_threshold": 1,
    "shipping_benefit_overseas": true,
    "periodic_mileage": [
        "예시값"
    ],
    "periodic_mileage.amount": 1,
    "periodic_mileage.cycle": "예시값",
    "periodic_mileage.cycle_day": 1,
    "periodic_mileage.expiry_days": 1,
    "promotion_mileage": 1,
    "discount_rules": [
        "예시값"
    ],
    "conditions.purchase_amount": [
        "예시값"
    ],
    "conditions.purchase_amount.enabled": true,
    "conditions.purchase_amount.min": 1,
    "conditions.order_count": [
        "예시값"
    ],
    "conditions.order_count.enabled": true,
    "conditions.order_count.min": 1,
    "conditions.membership_days": [
        "예시값"
    ],
    "conditions.membership_days.enabled": true,
    "conditions.membership_days.min": 1,
    "conditions.review_count": [
        "예시값"
    ],
    "conditions.review_count.enabled": true,
    "conditions.review_count.min": 1,
    "conditions.last_purchase_within_days": [
        "예시값"
    ],
    "conditions.last_purchase_within_days.enabled": true,
    "conditions.last_purchase_within_days.min": 1,
    "conditions.review_count.photo_only": true,
    "conditions.last_purchase_within_days.days": 1
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (만든 등급 — 목록 항목과 같은 등급 객체이나 집계 필드 `member_count`·`restricted_product_count`·`sole_target_coupon_count` 는 없음)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `28` | 등급 ID (기본 키) |
| name | object | `{"ko":"실버","en":"Silver"}` | 등급 이름 (로케일별 값 객체) |
| localized_name | string | `실버` | `name` 의 현재 로케일 해석 값 |
| rank | integer | `3` | 등급 순서 (클수록 높은 등급, 등급마다 고유) |
| badge_color | string | `#9CA3AF` | 배지 색 (`#RRGGBB`) |
| badge_icon_spec | object\|null | `{"type":"class","value":"fas fa-medal"}` | 배지 아이콘 (코어 메뉴 아이콘과 같은 `{type, value, …}` 구조 — class·image·svg). 없으면 null |
| badge_icon | object\|null | `null` | 화면에 그릴 아이콘(1.5.0) — `badge_icon_spec` 에서 관리 값을 빼고 이미지 표시 주소(`url`)를 채운 값 |
| benefit_text | object\|null | `{"ko":"구매 적립 1% 추가"}` | 고객용 혜택 안내문 (로케일별 값 객체). 없으면 null |
| is_signup_default | boolean | `false` | 가입 등급 여부 (전체에서 하나) |
| is_invite_only | boolean | `false` | 초대 전용 여부 (산정 대상 아님, 수동 지정만) |
| transition_mode | string | `auto` | 전환 방식 (`auto`: 자동 / `approval`: 변경 대기에 쌓였다가 운영자 승인 후) |
| condition_logic | string | `and` | 조건 묶음 (`and`: 켜진 조건 모두 만족 / `or`: 하나라도 만족) |
| conditions | object\|null | `{"purchase_amount":{"enabled":true,"min":300000}}` | 승급 조건 — 키별 `{enabled, min}` (`review_count` 는 `photo_only`, `last_purchase_within_days` 는 `days` 추가). 초대 전용이면 빈 값 |
| earn_bonus_type | string | `percent` | 구매 적립 추가 방식 (`none`·`percent`·`fixed`) |
| earn_bonus_value | string | `1.00` | 적립 추가 값 (소수 2자리 문자열 — `percent` 면 %, `fixed` 면 기준 통화 금액) |
| shipping_benefit_type | string | `threshold` | 배송비 혜택 (`none`·`free`·`threshold`) |
| shipping_benefit_threshold | string\|null | `30000.00` | 낮춘 무료배송 기준금액 (기준 통화, 소수 2자리 문자열). `threshold` 가 아니면 null |
| shipping_benefit_overseas | boolean | `false` | 해외 배송에도 배송비 혜택을 적용하는지 |
| periodic_mileage | object\|null | `{"amount":1000,"cycle":"monthly","cycle_day":1,"expiry_days":0}` | 정기 적립금 `{amount, cycle, cycle_day, expiry_days}`. 없으면 null |
| promotion_mileage | string\|null | `1000.00` | 승급 축하 적립금 (기준 통화, 소수 2자리 문자열). 없으면 null |
| discount_rules | array | `[{"id":13,"grade_id":28,"name":{"ko":"실버 3%"},"discount_type":"rate",…}]` | 등급 상시할인 규칙 목록 (행마다 `id`·`grade_id`·`name`·`discount_type`(rate·fixed)·`discount_value`·`max_discount_amount`·`conditions`·`exclusive`·`rounding`·`is_active`·`sort_order`) |
| created_at | string | `2026-12-20 10:15:00` | 생성 일시 (사용자 시간대) |
| updated_at | string | `2026-12-20 10:15:00` | 최종 수정 일시 (사용자 시간대) |

**응답 예시**

```http
HTTP/1.1 201
```

```json
{
    "success": true,
    "message": "등급을 추가했습니다.",
    "data": {
        "id": 28,
        "name": {
            "ko": "실버",
            "en": "Silver"
        },
        "localized_name": "실버",
        "rank": 3,
        "badge_color": "#9CA3AF",
        "badge_icon_spec": {
            "type": "class",
            "value": "fas fa-medal"
        },
        "benefit_text": {
            "ko": "구매 적립 1% 추가"
        },
        "is_signup_default": false,
        "is_invite_only": false,
        "transition_mode": "auto",
        "condition_logic": "and",
        "conditions": {
            "purchase_amount": {
                "enabled": true,
                "min": 300000
            }
        },
        "earn_bonus_type": "percent",
        "earn_bonus_value": "1.00",
        "shipping_benefit_type": "threshold",
        "shipping_benefit_threshold": "30000.00",
        "shipping_benefit_overseas": false,
        "periodic_mileage": {
            "amount": 1000,
            "cycle": "monthly",
            "cycle_day": 1,
            "expiry_days": 0
        },
        "promotion_mileage": "1000.00",
        "discount_rules": [
            {
                "id": 13,
                "grade_id": 28,
                "name": {
                    "ko": "실버 3%"
                },
                "discount_type": "rate",
                "discount_value": "3.00",
                "max_discount_amount": null,
                "conditions": null,
                "exclusive": false,
                "rounding": null,
                "is_active": true,
                "sort_order": 0
            }
        ],
        "created_at": "2026-12-20 10:15:00",
        "updated_at": "2026-12-20 10:15:00"
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.member-grades.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.store`
- **컨트롤러**: `MemberGradeController@store`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.member-grades.update`

**요청 파라미터** (body)

| 이름 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- |
| name | object | 예 | `ko` 필수, 언어별 최대 50자 | 등급 이름 |
| rank | integer | 예 | 1~1000, 다른 등급과 겹치지 않음 | 높낮이(큰 값이 높다) |
| badge_color | string | 예 | `#RRGGBB` | 배지 색 |
| badge_icon_spec | object | 아니오 | 코어 메뉴 아이콘 규칙(class·image·svg). 첨부 아이콘은 `icon-upload` 로 올린 아직 묶이지 않은 첨부이거나 이미 이 등급에 묶인 첨부 | 배지 아이콘 — 저장하면 첨부를 등급에 묶고, 다른 아이콘으로 바꾸면 이전 첨부를 지운다 |
| benefit_text | object | 아니오 | 언어별 최대 500자 | 고객용 혜택 안내 |
| is_signup_default | boolean | 아니오 | — | 가입 등급(하나만) |
| is_invite_only | boolean | 아니오 | — | 초대 전용(산정 대상 아님, 수동 지정만) |
| transition_mode | string | 예 | auto, approval | 산정 결과 반영 방식 |
| condition_logic | string | 예 | and, or | 조건 결합 |
| conditions | object | 아니오 | 키 `purchase_amount`·`order_count`·`membership_days`·`review_count`·`last_purchase_within_days`, 값 `{enabled(boolean), min(0 이상)}` · `review_count.photo_only`(boolean) · `last_purchase_within_days.days`(0~3650) | 승급 조건. 가입 등급도 초대 전용 등급도 아닌 등급은 `enabled: true` 인 조건이 1개 이상 필요(없으면 422 `conditions`) |
| earn_bonus_type / earn_bonus_value | string / number | 예 / 아니오 | none·percent·fixed / 0 이상 | 적립 추가 |
| shipping_benefit_type / shipping_benefit_threshold / shipping_benefit_overseas | string / number / boolean | 예 / 조건부 / 아니오 | none·free·threshold | 등급 배송비 혜택 |
| periodic_mileage | object | 아니오 | amount·cycle(monthly·yearly)·cycle_day(1~28)·expiry_days(0~3650) | 정기 적립금 — monthly 는 매월 cycle_day 일, yearly 는 매년 1월 cycle_day 일에 지급 |
| promotion_mileage | number | 아니오 | 0 이상 | 승급 축하 적립금 |
| discount_rules[] | array | 아니오 | 최대 20 — name.ko·discount_type(rate·fixed)·discount_value·max_discount_amount·conditions·exclusive·rounding·is_active·sort_order | 등급 상시할인 규칙 |

> 이 엔드포인트는 확장이 규칙을 추가할 수 있습니다 (`sirsoft-ecommerce.member_grade.list_validation_rules` — 수정 요청도 같은 필터).

**응답**: 만든 등급 객체(201).

**에러 응답**: 401 · 403 · 422(검증 실패, 11번째 등급 `member_grade_limit_exceeded`, 조건 없는 일반 등급).

### GET /api/modules/sirsoft-ecommerce/admin/member-grades/{id}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.member-grades.show -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.show`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\MemberGradeController@show`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.member-grades.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/member-grades/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (등급 하나 — 할인 규칙 포함, 집계 필드·`abilities` 없음)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `28` | 등급 ID (기본 키) |
| name | object | `{"ko":"실버","en":"Silver"}` | 등급 이름 (로케일별 값 객체) |
| localized_name | string | `실버` | `name` 의 현재 로케일 해석 값 |
| rank | integer | `3` | 등급 순서 (클수록 높은 등급, 등급마다 고유) |
| badge_color | string | `#9CA3AF` | 배지 색 (`#RRGGBB`) |
| badge_icon_spec | object\|null | `{"type":"class","value":"fas fa-medal"}` | 배지 아이콘 (코어 메뉴 아이콘과 같은 `{type, value, …}` 구조 — class·image·svg). 없으면 null |
| badge_icon | object\|null | `null` | 화면에 그릴 아이콘(1.5.0) — `badge_icon_spec` 에서 관리 값을 빼고 이미지 표시 주소(`url`)를 채운 값 |
| benefit_text | object\|null | `{"ko":"구매 적립 1% 추가"}` | 고객용 혜택 안내문 (로케일별 값 객체). 없으면 null |
| is_signup_default | boolean | `false` | 가입 등급 여부 (전체에서 하나) |
| is_invite_only | boolean | `false` | 초대 전용 여부 (산정 대상 아님, 수동 지정만) |
| transition_mode | string | `auto` | 전환 방식 (`auto`: 자동 / `approval`: 변경 대기에 쌓였다가 운영자 승인 후) |
| condition_logic | string | `and` | 조건 묶음 (`and`: 켜진 조건 모두 만족 / `or`: 하나라도 만족) |
| conditions | object\|null | `{"purchase_amount":{"enabled":true,"min":300000}}` | 승급 조건 — 키별 `{enabled, min}` (`review_count` 는 `photo_only`, `last_purchase_within_days` 는 `days` 추가). 초대 전용이면 빈 값 |
| earn_bonus_type | string | `percent` | 구매 적립 추가 방식 (`none`·`percent`·`fixed`) |
| earn_bonus_value | string | `1.00` | 적립 추가 값 (소수 2자리 문자열 — `percent` 면 %, `fixed` 면 기준 통화 금액) |
| shipping_benefit_type | string | `threshold` | 배송비 혜택 (`none`·`free`·`threshold`) |
| shipping_benefit_threshold | string\|null | `30000.00` | 낮춘 무료배송 기준금액 (기준 통화, 소수 2자리 문자열). `threshold` 가 아니면 null |
| shipping_benefit_overseas | boolean | `false` | 해외 배송에도 배송비 혜택을 적용하는지 |
| periodic_mileage | object\|null | `{"amount":1000,"cycle":"monthly","cycle_day":1,"expiry_days":0}` | 정기 적립금 `{amount, cycle, cycle_day, expiry_days}`. 없으면 null |
| promotion_mileage | string\|null | `1000.00` | 승급 축하 적립금 (기준 통화, 소수 2자리 문자열). 없으면 null |
| discount_rules | array | `[{"id":13,"grade_id":28,"name":{"ko":"실버 3%"},"discount_type":"rate",…}]` | 등급 상시할인 규칙 목록 (행마다 `id`·`grade_id`·`name`·`discount_type`(rate·fixed)·`discount_value`·`max_discount_amount`·`conditions`·`exclusive`·`rounding`·`is_active`·`sort_order`) |
| created_at | string | `2026-12-20 10:15:00` | 생성 일시 (사용자 시간대) |
| updated_at | string | `2026-12-20 10:15:00` | 최종 수정 일시 (사용자 시간대) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "회원등급 정보를 불러왔습니다.",
    "data": {
        "id": 28,
        "name": {
            "ko": "실버",
            "en": "Silver"
        },
        "localized_name": "실버",
        "rank": 3,
        "badge_color": "#9CA3AF",
        "badge_icon_spec": {
            "type": "class",
            "value": "fas fa-medal"
        },
        "benefit_text": {
            "ko": "구매 적립 1% 추가"
        },
        "is_signup_default": false,
        "is_invite_only": false,
        "transition_mode": "auto",
        "condition_logic": "and",
        "conditions": {
            "purchase_amount": {
                "enabled": true,
                "min": 300000
            }
        },
        "earn_bonus_type": "percent",
        "earn_bonus_value": "1.00",
        "shipping_benefit_type": "threshold",
        "shipping_benefit_threshold": "30000.00",
        "shipping_benefit_overseas": false,
        "periodic_mileage": {
            "amount": 1000,
            "cycle": "monthly",
            "cycle_day": 1,
            "expiry_days": 0
        },
        "promotion_mileage": "1000.00",
        "discount_rules": [
            {
                "id": 13,
                "grade_id": 28,
                "name": {
                    "ko": "실버 3%"
                },
                "discount_type": "rate",
                "discount_value": "3.00",
                "max_discount_amount": null,
                "conditions": null,
                "exclusive": false,
                "rounding": null,
                "is_active": true,
                "sort_order": 0
            }
        ],
        "created_at": "2026-12-20 10:15:00",
        "updated_at": "2026-12-20 10:15:00"
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.member-grades.read`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.show` · **권한**: `member-grades.read`
- **응답**: 등급 객체(`abilities` 없음 — 수정 권한은 목록 응답의 `abilities.can_update`). 없는 등급 404.

### PUT /api/modules/sirsoft-ecommerce/admin/member-grades/{id}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.member-grades.update -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.update`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\MemberGradeController@update`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.member-grades.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |
| name | body | array | 예 | — | 대상의 이름/명칭 |
| name.ko | body | string | 예 | max 50 | 대상의 이름/명칭 — `ko` 로케일 값 |
| rank | body | integer | 예 | min 1, max 1000 | 등급 순서 (클수록 높은 등급, 다른 등급과 겹치면 422) |
| badge_color | body | string | 예 | — | 배지 색 (`#RRGGBB` 형식) |
| badge_icon_spec | body | array | 아니오 | — | 배지 아이콘 (코어 메뉴 아이콘 입력과 같은 `{type, value, …}` 구조, 이미지는 `icon-upload` 응답의 `icon_spec`). 비우면 아이콘 없음 |
| benefit_text | body | array | 아니오 | — | 고객용 혜택 안내문 (로케일별 값 객체, 로케일당 최대 500자) |
| is_signup_default | body | boolean | 아니오 | — | signup default 여부 |
| is_invite_only | body | boolean | 아니오 | — | invite only 여부 |
| transition_mode | body | string | 예 | — | 전환 방식 (`auto`: 자동 / `approval`: 이 등급으로 오르는 회원은 변경 대기에 쌓임) |
| condition_logic | body | string | 예 | — | 조건 묶음 (`and`: 켜진 조건 모두 만족 / `or`: 하나라도 만족) |
| conditions | body | array | 아니오 | — | 승급 조건 (키별 `{enabled, min}`) — 초대 전용·가입 등급이 아니면 1개 이상 켜야 함 |
| earn_bonus_type | body | string | 예 | — | 구매 적립 추가 방식 (`none` / `percent`: 결제금액의 % / `fixed`: 주문상품마다 정액, 수량 무관) |
| earn_bonus_value | body | number | 아니오 | min 0, max 999999999 | 적립 추가 값 (`percent` 면 %, `fixed` 면 기준 통화 금액) |
| shipping_benefit_type | body | string | 예 | — | 배송비 혜택 방식 (`none` / `free`: 항상 무료 / `threshold`: 일정 금액 이상 무료) |
| shipping_benefit_threshold | body | number | 아니오 | min 0, max 999999999 | 낮춘 무료배송 기준금액 (기준 통화) — `shipping_benefit_type` 이 `threshold` 면 필수 |
| shipping_benefit_overseas | body | boolean | 아니오 | — | 해외 배송에도 배송비 혜택 적용 여부 (기본 false) |
| periodic_mileage | body | array | 아니오 | — | 정기 적립금 설정 `{amount, cycle, cycle_day, expiry_days}` |
| periodic_mileage.amount | body | number | 아니오 | min 0, max 999999999 | 정기 적립금 지급 금액 (기준 통화, 0 이면 지급 안 함) |
| periodic_mileage.cycle | body | string | 아니오 | — | 지급 주기 (`monthly`: 매월 / `yearly`: 매년 1월) |
| periodic_mileage.cycle_day | body | integer | 아니오 | min 1, max 28 | 지급일 (매월 N일 또는 매년 1월 N일, 1~28) |
| periodic_mileage.expiry_days | body | integer | 아니오 | min 0, max 3650 | 지급 적립금 유효기간(일) — 0·비우면 마일리지 기본 유효기간 |
| promotion_mileage | body | number | 아니오 | min 0, max 999999999 | 승급 축하 적립금 (이 등급으로 오를 때 한 번 지급, 기준 통화). 0·비우면 지급 안 함 |
| discount_rules | body | array | 아니오 | max 20 | 등급 상시할인 규칙 목록 (최대 20개 — 행마다 `name`·`discount_type`(rate·fixed)·`discount_value`(율은 100 이하)·`max_discount_amount`(0 은 무제한)·`conditions`·`exclusive`·`rounding`·`is_active`·`sort_order`) |
| zero_price_check | body | boolean | 아니오 | — | 판매 금액 0 확인 — `true` 를 보내면 저장 전에 판매 금액이 0 이 되는 상품을 찾아, 있으면 저장하지 않고 409 와 `errors.zero_price` 로 답한다. 확인을 받은 뒤에는 이 값 없이 다시 보내 저장한다. 보내지 않으면 확인 없이 저장한다 |
| conditions.purchase_amount | body | array | 아니오 | — | 구매금액 조건 `{enabled, min}` — 실적 기간의 확정 주문 금액(정책 `amount_basis` 기준) |
| conditions.purchase_amount.enabled | body | boolean | 아니오 | — | 사용 여부 |
| conditions.purchase_amount.min | body | number | 아니오 | min 0, max 999999999 | 구매금액 최솟값 (기준 통화, 이상이면 만족) |
| conditions.order_count | body | array | 아니오 | — | 구매 횟수 조건 `{enabled, min}` — 정책 `min_order_amount_for_count` 미만 주문은 세지 않음 |
| conditions.order_count.enabled | body | boolean | 아니오 | — | 사용 여부 |
| conditions.order_count.min | body | number | 아니오 | min 0, max 999999999 | 구매 횟수 최솟값 (이상이면 만족) |
| conditions.membership_days | body | array | 아니오 | — | 가입 기간 조건 `{enabled, min}` |
| conditions.membership_days.enabled | body | boolean | 아니오 | — | 사용 여부 |
| conditions.membership_days.min | body | number | 아니오 | min 0, max 999999999 | 가입 일수 최솟값 (이상이면 만족) |
| conditions.review_count | body | array | 아니오 | — | 리뷰 수 조건 `{enabled, min, photo_only}` |
| conditions.review_count.enabled | body | boolean | 아니오 | — | 사용 여부 |
| conditions.review_count.min | body | number | 아니오 | min 0, max 999999999 | 리뷰 수 최솟값 (이상이면 만족) |
| conditions.last_purchase_within_days | body | array | 아니오 | — | 최근 구매 조건 `{enabled, days}` — 마지막 구매가 `days` 일 안이면 만족 |
| conditions.last_purchase_within_days.enabled | body | boolean | 아니오 | — | 사용 여부 |
| conditions.last_purchase_within_days.min | body | number | 아니오 | min 0, max 999999999 | 이 조건의 판정에는 쓰지 않음 (기준은 `days`) |
| conditions.review_count.photo_only | body | boolean | 아니오 | — | true 면 사진 리뷰만 셈 |
| conditions.last_purchase_within_days.days | body | integer | 아니오 | min 0, max 3650 | 최근 구매 기준 일수 (마지막 구매가 이 일수 안이면 만족) |

**요청 예시**

```http
PUT /api/modules/sirsoft-ecommerce/admin/member-grades/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "name": [
        "예시 이름"
    ],
    "name.ko": "예시 이름",
    "rank": 1,
    "badge_color": "#4F46E5",
    "badge_icon_spec": [
        "예시값"
    ],
    "benefit_text": [
        "예시값"
    ],
    "is_signup_default": true,
    "is_invite_only": true,
    "transition_mode": "예시값",
    "condition_logic": "예시값",
    "conditions": [
        "예시값"
    ],
    "earn_bonus_type": "예시값",
    "earn_bonus_value": 1,
    "shipping_benefit_type": "예시값",
    "shipping_benefit_threshold": 1,
    "shipping_benefit_overseas": true,
    "periodic_mileage": [
        "예시값"
    ],
    "periodic_mileage.amount": 1,
    "periodic_mileage.cycle": "예시값",
    "periodic_mileage.cycle_day": 1,
    "periodic_mileage.expiry_days": 1,
    "promotion_mileage": 1,
    "discount_rules": [
        "예시값"
    ],
    "conditions.purchase_amount": [
        "예시값"
    ],
    "conditions.purchase_amount.enabled": true,
    "conditions.purchase_amount.min": 1,
    "conditions.order_count": [
        "예시값"
    ],
    "conditions.order_count.enabled": true,
    "conditions.order_count.min": 1,
    "conditions.membership_days": [
        "예시값"
    ],
    "conditions.membership_days.enabled": true,
    "conditions.membership_days.min": 1,
    "conditions.review_count": [
        "예시값"
    ],
    "conditions.review_count.enabled": true,
    "conditions.review_count.min": 1,
    "conditions.last_purchase_within_days": [
        "예시값"
    ],
    "conditions.last_purchase_within_days.enabled": true,
    "conditions.last_purchase_within_days.min": 1,
    "conditions.review_count.photo_only": true,
    "conditions.last_purchase_within_days.days": 1
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (고친 등급 — 조회 응답과 같은 등급 객체, 집계 필드 없음)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `28` | 등급 ID (기본 키) |
| name | object | `{"ko":"실버","en":"Silver"}` | 등급 이름 (로케일별 값 객체) |
| localized_name | string | `실버` | `name` 의 현재 로케일 해석 값 |
| rank | integer | `3` | 등급 순서 (클수록 높은 등급, 등급마다 고유) |
| badge_color | string | `#9CA3AF` | 배지 색 (`#RRGGBB`) |
| badge_icon_spec | object\|null | `{"type":"class","value":"fas fa-medal"}` | 배지 아이콘 (코어 메뉴 아이콘과 같은 `{type, value, …}` 구조 — class·image·svg). 없으면 null |
| badge_icon | object\|null | `null` | 화면에 그릴 아이콘(1.5.0) — `badge_icon_spec` 에서 관리 값을 빼고 이미지 표시 주소(`url`)를 채운 값 |
| benefit_text | object\|null | `{"ko":"구매 적립 1% 추가"}` | 고객용 혜택 안내문 (로케일별 값 객체). 없으면 null |
| is_signup_default | boolean | `false` | 가입 등급 여부 (전체에서 하나) |
| is_invite_only | boolean | `false` | 초대 전용 여부 (산정 대상 아님, 수동 지정만) |
| transition_mode | string | `auto` | 전환 방식 (`auto`: 자동 / `approval`: 변경 대기에 쌓였다가 운영자 승인 후) |
| condition_logic | string | `and` | 조건 묶음 (`and`: 켜진 조건 모두 만족 / `or`: 하나라도 만족) |
| conditions | object\|null | `{"purchase_amount":{"enabled":true,"min":300000}}` | 승급 조건 — 키별 `{enabled, min}` (`review_count` 는 `photo_only`, `last_purchase_within_days` 는 `days` 추가). 초대 전용이면 빈 값 |
| earn_bonus_type | string | `percent` | 구매 적립 추가 방식 (`none`·`percent`·`fixed`) |
| earn_bonus_value | string | `1.00` | 적립 추가 값 (소수 2자리 문자열 — `percent` 면 %, `fixed` 면 기준 통화 금액) |
| shipping_benefit_type | string | `threshold` | 배송비 혜택 (`none`·`free`·`threshold`) |
| shipping_benefit_threshold | string\|null | `30000.00` | 낮춘 무료배송 기준금액 (기준 통화, 소수 2자리 문자열). `threshold` 가 아니면 null |
| shipping_benefit_overseas | boolean | `false` | 해외 배송에도 배송비 혜택을 적용하는지 |
| periodic_mileage | object\|null | `{"amount":1000,"cycle":"monthly","cycle_day":1,"expiry_days":0}` | 정기 적립금 `{amount, cycle, cycle_day, expiry_days}`. 없으면 null |
| promotion_mileage | string\|null | `1000.00` | 승급 축하 적립금 (기준 통화, 소수 2자리 문자열). 없으면 null |
| discount_rules | array | `[{"id":13,"grade_id":28,"name":{"ko":"실버 3%"},"discount_type":"rate",…}]` | 등급 상시할인 규칙 목록 (행마다 `id`·`grade_id`·`name`·`discount_type`(rate·fixed)·`discount_value`·`max_discount_amount`·`conditions`·`exclusive`·`rounding`·`is_active`·`sort_order`) |
| created_at | string | `2026-12-20 10:15:00` | 생성 일시 (사용자 시간대) |
| updated_at | string | `2026-12-20 10:15:00` | 최종 수정 일시 (사용자 시간대) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "등급을 저장했습니다.",
    "data": {
        "id": 28,
        "name": {
            "ko": "실버",
            "en": "Silver"
        },
        "localized_name": "실버",
        "rank": 3,
        "badge_color": "#9CA3AF",
        "badge_icon_spec": {
            "type": "class",
            "value": "fas fa-medal"
        },
        "benefit_text": {
            "ko": "구매 적립 1% 추가"
        },
        "is_signup_default": false,
        "is_invite_only": false,
        "transition_mode": "auto",
        "condition_logic": "and",
        "conditions": {
            "purchase_amount": {
                "enabled": true,
                "min": 300000
            }
        },
        "earn_bonus_type": "percent",
        "earn_bonus_value": "1.00",
        "shipping_benefit_type": "threshold",
        "shipping_benefit_threshold": "30000.00",
        "shipping_benefit_overseas": false,
        "periodic_mileage": {
            "amount": 1000,
            "cycle": "monthly",
            "cycle_day": 1,
            "expiry_days": 0
        },
        "promotion_mileage": "1000.00",
        "discount_rules": [
            {
                "id": 13,
                "grade_id": 28,
                "name": {
                    "ko": "실버 3%"
                },
                "discount_type": "rate",
                "discount_value": "3.00",
                "max_discount_amount": null,
                "conditions": null,
                "exclusive": false,
                "rounding": null,
                "is_active": true,
                "sort_order": 0
            }
        ],
        "created_at": "2026-12-20 10:15:00",
        "updated_at": "2026-12-21 09:30:00"
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.member-grades.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.update` · **권한**: `member-grades.update`
- **요청**: POST 와 같다(rank 는 자기 자신 제외 유일). **응답**: 고친 등급 객체. 404 · 409(`zero_price_check` 로 물었고 판매 금액이 0 이 되는 상품이 있음 — 저장 안 함) · 422.

### DELETE /api/modules/sirsoft-ecommerce/admin/member-grades/{id}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.member-grades.destroy -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.destroy`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\MemberGradeController@destroy`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.member-grades.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |
| move_to_grade_id | query | integer | 아니오 | — | move to grade 식별자 |

**요청 예시**

```http
DELETE /api/modules/sirsoft-ecommerce/admin/member-grades/{id}?move_to_grade_id=1 HTTP/1.1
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
    "message": "등급을 삭제했습니다.",
    "data": null
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.member-grades.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.destroy` · **권한**: `member-grades.update`

| 이름 | 위치 | 타입 | 필수 | 용도 |
| --- | --- | --- | --- | --- |
| move_to_grade_id | body | integer | 회원이 있으면 예 | 소속 회원을 옮길 등급 (회원이 없으면 보내도 쓰지 않음) |

- 가입 등급 삭제는 422 `member_grade_signup_default_delete`. 회원이 있는데 옮길 등급이 없으면 422 `member_grade_move_target_required`. 이 등급의 상시할인 규칙과 배지 아이콘 첨부도 함께 지운다. 이 등급 전용 상품(최소 등급이 이 등급)은 회원을 옮기면 옮길 등급 전용으로, 회원이 없으면 제한을 풀어 전체 공개로 바꾼다 — 그 수는 목록의 `restricted_product_count` 다. 쿠폰 대상 등급 목록에서는 이 등급을 뺀다. 이 등급만 대상이던 쿠폰은 대상이 비어 모든 회원에게 열리지 않도록 `issue_status` 를 `stopped`(발급중단)로 바꾼다(이미 받은 쿠폰은 그대로 쓴다) — 발급 중인 그런 쿠폰 수는 목록의 `sole_target_coupon_count` 다.

### PUT /api/modules/sirsoft-ecommerce/admin/member-grades/reorder
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.member-grades.reorder -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.reorder`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\MemberGradeController@reorder`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.member-grades.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| ids | body | array | 예 | min 1, max 10 | 대상 리소스 식별자 배열 (대량 작업 대상) |

**요청 예시**

```http
PUT /api/modules/sirsoft-ecommerce/admin/member-grades/reorder HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "ids": [
        "예시값"
    ]
}
```

**응답 필드** (`data` 내부)

_목록 응답: `data.data[]` 배열 항목의 필드 (순서를 바꾼 뒤의 전체 등급 목록, 높은 등급부터 — 목록 조회와 같은 등급 객체)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `28` | 등급 ID (기본 키) |
| name | object | `{"ko":"실버","en":"Silver"}` | 등급 이름 (로케일별 값 객체) |
| localized_name | string | `실버` | `name` 의 현재 로케일 해석 값 |
| rank | integer | `3` | 등급 순서 (클수록 높은 등급, 등급마다 고유) |
| badge_color | string | `#9CA3AF` | 배지 색 (`#RRGGBB`) |
| badge_icon_spec | object\|null | `{"type":"class","value":"fas fa-medal"}` | 배지 아이콘 (코어 메뉴 아이콘과 같은 `{type, value, …}` 구조 — class·image·svg). 없으면 null |
| badge_icon | object\|null | `null` | 화면에 그릴 아이콘(1.5.0) — `badge_icon_spec` 에서 관리 값을 빼고 이미지 표시 주소(`url`)를 채운 값 |
| benefit_text | object\|null | `{"ko":"구매 적립 1% 추가"}` | 고객용 혜택 안내문 (로케일별 값 객체). 없으면 null |
| is_signup_default | boolean | `false` | 가입 등급 여부 (전체에서 하나) |
| is_invite_only | boolean | `false` | 초대 전용 여부 (산정 대상 아님, 수동 지정만) |
| transition_mode | string | `auto` | 전환 방식 (`auto`: 자동 / `approval`: 변경 대기에 쌓였다가 운영자 승인 후) |
| condition_logic | string | `and` | 조건 묶음 (`and`: 켜진 조건 모두 만족 / `or`: 하나라도 만족) |
| conditions | object\|null | `{"purchase_amount":{"enabled":true,"min":300000}}` | 승급 조건 — 키별 `{enabled, min}` (`review_count` 는 `photo_only`, `last_purchase_within_days` 는 `days` 추가). 초대 전용이면 빈 값 |
| earn_bonus_type | string | `percent` | 구매 적립 추가 방식 (`none`·`percent`·`fixed`) |
| earn_bonus_value | string | `1.00` | 적립 추가 값 (소수 2자리 문자열 — `percent` 면 %, `fixed` 면 기준 통화 금액) |
| shipping_benefit_type | string | `threshold` | 배송비 혜택 (`none`·`free`·`threshold`) |
| shipping_benefit_threshold | string\|null | `30000.00` | 낮춘 무료배송 기준금액 (기준 통화, 소수 2자리 문자열). `threshold` 가 아니면 null |
| shipping_benefit_overseas | boolean | `false` | 해외 배송에도 배송비 혜택을 적용하는지 |
| periodic_mileage | object\|null | `{"amount":1000,"cycle":"monthly","cycle_day":1,"expiry_days":0}` | 정기 적립금 `{amount, cycle, cycle_day, expiry_days}`. 없으면 null |
| promotion_mileage | string\|null | `1000.00` | 승급 축하 적립금 (기준 통화, 소수 2자리 문자열). 없으면 null |
| member_count | integer | `12` | 이 등급 회원 수 (등급 배정이 없는 회원은 가입 등급에 셈) |
| restricted_product_count | integer | `0` | 이 등급 전용 상품 수 (삭제 확인 창 안내용) |
| sole_target_coupon_count | integer | `0` | 이 등급만 대상으로 하는 발급 중 쿠폰 수 (삭제하면 발급중단) |
| discount_rules | array | `[{"id":13,"grade_id":28,"name":{"ko":"실버 3%"},"discount_type":"rate",…}]` | 등급 상시할인 규칙 목록 (행마다 `id`·`grade_id`·`name`·`discount_type`(rate·fixed)·`discount_value`·`max_discount_amount`·`conditions`·`exclusive`·`rounding`·`is_active`·`sort_order`) |
| created_at | string | `2026-12-20 10:15:00` | 생성 일시 (사용자 시간대) |
| updated_at | string | `2026-12-20 10:15:00` | 최종 수정 일시 (사용자 시간대) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "등급 순서를 바꿨습니다.",
    "data": {
        "data": [
            {
                "id": 28,
                "name": {
                    "ko": "실버",
                    "en": "Silver"
                },
                "localized_name": "실버",
                "rank": 3,
                "badge_color": "#9CA3AF",
                "badge_icon_spec": {
                    "type": "class",
                    "value": "fas fa-medal"
                },
                "benefit_text": {
                    "ko": "구매 적립 1% 추가"
                },
                "is_signup_default": false,
                "is_invite_only": false,
                "transition_mode": "auto",
                "condition_logic": "and",
                "conditions": {
                    "purchase_amount": {
                        "enabled": true,
                        "min": 300000
                    }
                },
                "earn_bonus_type": "percent",
                "earn_bonus_value": "1.00",
                "shipping_benefit_type": "threshold",
                "shipping_benefit_threshold": "30000.00",
                "shipping_benefit_overseas": false,
                "periodic_mileage": {
                    "amount": 1000,
                    "cycle": "monthly",
                    "cycle_day": 1,
                    "expiry_days": 0
                },
                "promotion_mileage": "1000.00",
                "member_count": 12,
                "restricted_product_count": 0,
                "sole_target_coupon_count": 0,
                "discount_rules": [
                    {
                        "id": 13,
                        "grade_id": 28,
                        "name": {
                            "ko": "실버 3%"
                        },
                        "discount_type": "rate",
                        "discount_value": "3.00",
                        "max_discount_amount": null,
                        "conditions": null,
                        "exclusive": false,
                        "rounding": null,
                        "is_active": true,
                        "sort_order": 0
                    }
                ],
                "created_at": "2026-12-20 10:15:00",
                "updated_at": "2026-12-20 10:15:00"
            },
            {
                "id": 1,
                "name": {
                    "ko": "일반",
                    "en": "Basic"
                },
                "localized_name": "일반",
                "rank": 1,
                "...": "(21개 키 생략)"
            }
        ]
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.member-grades.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.reorder` · **권한**: `member-grades.update`
- **요청**: `ids[]`(위가 높은 등급 순, 전체 등급 id). **응답**: 등급 목록.

### POST /api/modules/sirsoft-ecommerce/admin/member-grades/icon-upload
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.member-grades.icon-upload -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.icon-upload`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\MemberGradeController@uploadIcon`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.member-grades.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| file | body | file | 예 | max 1024 | 업로드 파일 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`core.menu.upload_icon_validation_rules`).

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/member-grades/icon-upload HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: multipart/form-data; boundary=----G7ExampleBoundary

------G7ExampleBoundary
Content-Disposition: form-data; name="file"; filename="example.pdf"
Content-Type: application/octet-stream

(바이너리 파일 내용)
------G7ExampleBoundary--
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (등급 저장 요청의 `badge_icon_spec` 에 그대로 실어 보낼 아이콘)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| icon_spec | object | `{"type":"image","source":"attachment","attachment_id":41,"hash":"…","url":"/api/attachment/…"}` | 구조형 아이콘 — 래스터(PNG·JPG·WEBP)는 아직 등급에 묶이지 않은 첨부(`source: attachment`, `url` 은 표시 주소), SVG 는 파일 없이 정화한 인라인 코드 `{type:"svg",value}` |

**응답 예시**

```http
HTTP/1.1 201
```

```json
{
    "success": true,
    "message": "배지 아이콘을 올렸습니다. 등급을 저장해야 반영됩니다.",
    "data": {
        "icon_spec": {
            "type": "image",
            "source": "attachment",
            "attachment_id": 41,
            "hash": "kL8mN2pQ4rS6",
            "url": "/api/attachment/kL8mN2pQ4rS6"
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.member-grades.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.icon-upload` · **권한**: `member-grades.update`(코어 메뉴 권한 없이 등급 수정 권한으로 받는다)
- **요청**: multipart `file` — 코어 메뉴 아이콘과 같은 검증(PNG·JPG·WEBP·SVG, 1MB). **응답** 201: `icon_spec`(SVG 는 정화한 인라인 값, 그 밖은 아직 등급에 묶이지 않은 첨부) — 폼이 `badge_icon_spec` 으로 그대로 저장하면 그때 첨부를 등급에 묶는다. 형식 오류 422.

### GET /api/modules/sirsoft-ecommerce/admin/member-grades/policy
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.member-grades.policy -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.policy`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\MemberGradeController@policy`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.member-grades.read`

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/member-grades/policy HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| policy | object | `{"amount_basis":"discounted","min_order_amount_for_count"…` | 등급 정책 (`member_grade.*` 설정 — `amount_basis`·`min_order_amount_for_count`·`period`·`timing`·`schedule`·`demotion_mode`·`min_hold_months`·`demotion_requires_approval`·`demotion_notice_days`·`earn_bonus_on_option_value`·`show_grade_price`) |
| next_evaluation_date | string | `2027-01-01` | 다음 정기 산정일 (사이트 날짜 `Y-m-d`, 오늘은 포함하지 않음) |
| abilities | object | `{"can_update":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |

**응답 예시**

<!-- @probed -->

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "회원등급 정보를 불러왔습니다.",
    "data": {
        "policy": {
            "amount_basis": "discounted",
            "min_order_amount_for_count": 0,
            "period": {
                "type": "lifetime",
                "rolling_value": 12,
                "rolling_unit": "month",
                "calendar_unit": "year"
            },
            "timing": "promote_immediately",
            "schedule": {
                "cycle": "monthly",
                "weekday": 1,
                "day": 1,
                "month": 1
            },
            "demotion_mode": "direct",
            "min_hold_months": 0,
            "demotion_requires_approval": false,
            "demotion_notice_days": 7,
            "earn_bonus_on_option_value": true,
            "show_grade_price": true
        },
        "next_evaluation_date": "2027-01-01",
        "abilities": {
            "can_update": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.member-grades.read`)이 없는 경우 |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.policy` · **권한**: `member-grades.read`
- **응답**: `policy`(등급 정책 — `member_grade.*` 설정)·`next_evaluation_date`(다음 정기 산정일, 사이트 날짜 `Y-m-d`)·`abilities.can_update`.

### PUT /api/modules/sirsoft-ecommerce/admin/member-grades/policy
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.member-grades.policy.update -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.policy.update`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\MemberGradeController@updatePolicy`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.member-grades.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| amount_basis | body | string | 아니오 | — | 실적 금액 기준 (`discounted`: 할인 후 상품금액 / `paid`: 실결제금액 / `list`: 정가 합계, 기본 `discounted`) |
| min_order_amount_for_count | body | number | 아니오 | min 0, max 999999999 | 구매 횟수에 셀 최소 주문 금액 (기준 통화, 기본 0) |
| period | body | array | 아니오 | — | 실적 집계 기간 `{type, rolling_value, rolling_unit, calendar_unit}` |
| period.type | body | string | 아니오 | — | 집계 기간 종류 (`lifetime`: 전체 / `rolling`: 최근 N일·N개월 / `calendar`: 직전 달력 기간, 기본 `lifetime`) |
| period.rolling_value | body | integer | 아니오 | min 1, max 3650 | 최근 기간 값 (`rolling` 일 때, 기본 12) |
| period.rolling_unit | body | string | 아니오 | — | 최근 기간 단위 (`day`·`month`, 기본 `month`) |
| period.calendar_unit | body | string | 아니오 | — | 달력 단위 (`year`·`half`·`quarter`·`month`, 기본 `year`) — `calendar` 면 새 기간 첫날에 산정하고 `schedule` 은 쓰지 않음 |
| timing | body | string | 아니오 | — | 산정 시점 (`promote_immediately`: 승급은 구매 확정 즉시·강등은 정기 산정 / `periodic_only`: 정기 산정에서만) |
| schedule | body | array | 아니오 | — | 정기 산정 주기 `{cycle, weekday, day, month}` |
| schedule.cycle | body | string | 아니오 | — | 산정 주기 (`daily`·`weekly`·`monthly`·`yearly`, 기본 `monthly`) |
| schedule.weekday | body | integer | 아니오 | min 1, max 7 | `weekly` 일 때 산정 요일 (1=월요일 ~ 7=일요일) |
| schedule.day | body | integer | 아니오 | min 1, max 28 | `monthly`·`yearly` 일 때 산정 날짜 (1~28) |
| schedule.month | body | integer | 아니오 | min 1, max 12 | `yearly` 일 때 산정 월 (1~12) |
| demotion_mode | body | string | 아니오 | — | 강등 방식 (`direct`: 조건에 맞는 등급으로 바로 / `step`: 한 단계씩, 기본 `direct`) |
| min_hold_months | body | integer | 아니오 | min 0, max 120 | 승급 후 최소 유지 기간(개월) — 이 기간 안에는 정기 산정이 강등하지 않음 (0 이면 제한 없음) |
| demotion_requires_approval | body | boolean | 아니오 | — | true 면 강등은 변경 대기에 쌓여 운영자 승인 후 적용 |
| demotion_notice_days | body | integer | 아니오 | min 0, max 60 | 강등 예고 — 산정일 며칠 전에 강등될 회원에게 알림 (0 이면 안 보냄, 기본 7) |
| earn_bonus_on_option_value | body | boolean | 아니오 | — | 상품별 적립값이 정해진 상품에도 등급 추가 적립을 더할지 (끄면 더하지 않음) |
| show_grade_price | body | boolean | 아니오 | — | 상품 화면에 로그인 회원의 「내 등급가」(등급 상시할인 적용가) 표시 여부 |

**요청 예시**

```http
PUT /api/modules/sirsoft-ecommerce/admin/member-grades/policy HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "amount_basis": "예시값",
    "min_order_amount_for_count": 1,
    "period": [
        "예시값"
    ],
    "period.type": "예시값",
    "period.rolling_value": 1,
    "period.rolling_unit": "예시값",
    "period.calendar_unit": "예시값",
    "timing": "예시값",
    "schedule": [
        "예시값"
    ],
    "schedule.cycle": "예시값",
    "schedule.weekday": 1,
    "schedule.day": 1,
    "schedule.month": 1,
    "demotion_mode": "예시값",
    "min_hold_months": 1,
    "demotion_requires_approval": true,
    "demotion_notice_days": 1,
    "earn_bonus_on_option_value": true,
    "show_grade_price": true
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (저장된 정책 — 보낸 키를 기존 설정에 합친 결과)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| policy | object | `{"amount_basis":"discounted","min_order_amount_for_count":10000,…}` | 등급 정책 (`member_grade.*` 설정 — `amount_basis`·`min_order_amount_for_count`·`period`·`timing`·`schedule`·`demotion_mode`·`min_hold_months`·`demotion_requires_approval`·`demotion_notice_days`·`earn_bonus_on_option_value`·`show_grade_price`, 그 밖의 설정 키는 뒤에 덧붙임) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "등급 정책을 저장했습니다.",
    "data": {
        "policy": {
            "amount_basis": "discounted",
            "min_order_amount_for_count": 10000,
            "period": {
                "type": "rolling",
                "rolling_value": 12,
                "rolling_unit": "month",
                "calendar_unit": "year"
            },
            "timing": "promote_immediately",
            "schedule": {
                "cycle": "monthly",
                "weekday": 1,
                "day": 1,
                "month": 1
            },
            "demotion_mode": "direct",
            "min_hold_months": 3,
            "demotion_requires_approval": false,
            "demotion_notice_days": 7,
            "earn_bonus_on_option_value": true,
            "show_grade_price": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.member-grades.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.policy.update` · **권한**: `member-grades.update`

| 이름 | 타입 | 허용값 | 용도 |
| --- | --- | --- | --- |
| amount_basis | string | discounted, paid, list | 실적 금액 기준 |
| min_order_amount_for_count | number | 0 이상 | 횟수에 넣을 최소 주문 금액 |
| period.type / rolling_value / rolling_unit / calendar_unit | string / int / string / string | lifetime·rolling·calendar / 1~3650 / day·month / year·half·quarter·month | 실적 기간 |
| timing | string | promote_immediately, periodic_only | 승급 시점 |
| schedule.cycle / weekday / day / month | string / int | daily·weekly·monthly·yearly | 정기 산정 주기 |
| demotion_mode | string | direct, step | 강등 방식 |
| min_hold_months | integer | 0~120 | 최소 유지 기간 |
| demotion_requires_approval | boolean | — | 강등 승인제 |
| demotion_notice_days | integer | 0~60 | 강등 예고 일수 |
| earn_bonus_on_option_value | boolean | — | 상품별 적립값이 정해진 상품에도 등급 추가 적립을 더할지(끄면 그 상품에는 더하지 않음) |
| show_grade_price | boolean | — | 상품에 「내 등급가」 표시 |

- 보낸 키만 바꾼다(sometimes). **응답**: `policy`(저장된 정책).

### POST /api/modules/sirsoft-ecommerce/admin/member-grades/evaluate/preview
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.member-grades.evaluate.preview -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.evaluate.preview`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\MemberGradeController@evaluatePreview`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.member-grades.update`

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/member-grades/evaluate/preview HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (「지금 산정」 dry-run 결과 — DB 는 바뀌지 않음)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| evaluated | integer | `120` | 산정한 회원 수 |
| promoted | integer | `8` | 승급 수 |
| demoted | integer | `3` | 강등 수 |
| pending | integer | `2` | 변경 대기(승인제)에 쌓인 수 |
| unchanged | integer | `107` | 등급이 그대로인 수 |
| distribution | object | `{"1":95,"27":13,"28":12}` | 산정 뒤 등급별 인원 (등급 ID → 인원) — 산정한 활성 회원만 |
| excluded | integer | `6` | 산정하지 않는 회원 수 — 탈퇴를 뺀 활성 아닌 회원(비활성·차단·휴면 등). 지금 등급을 그대로 유지한다 |
| excluded_distribution | object | `{"1":5,"27":1}` | `excluded` 의 등급별 인원 (등급 ID → 인원). 미리보기 표의 「산정 후」= `distribution` + 이 값 — 「지금」(등급 목록 회원 수, 탈퇴 제외)과 같은 모집단 |
| active_users | integer | `120` | 활성 회원 수 |
| async | boolean | `false` | 실행하면 큐 작업으로 도는지 (활성 회원이 동기 한도 5,000명을 넘으면 true) |
| basis | object | `{"period_type":"rolling","rolling_value":12,"rolling_unit":"month",…}` | 산정 기준 `{period_type(lifetime·rolling·calendar), rolling_value, rolling_unit(month·day), calendar_unit, from, to, amount_basis(discounted·paid·list)}` — `from`·`to` 는 사이트 날짜, 전체 기간이면 `from` null |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "회원등급 정보를 불러왔습니다.",
    "data": {
        "evaluated": 120,
        "promoted": 8,
        "demoted": 3,
        "pending": 2,
        "unchanged": 107,
        "distribution": {
            "1": 95,
            "27": 13,
            "28": 12
        },
        "excluded": 6,
        "excluded_distribution": {
            "1": 5,
            "27": 1
        },
        "active_users": 120,
        "async": false,
        "basis": {
            "period_type": "rolling",
            "rolling_value": 12,
            "rolling_unit": "month",
            "calendar_unit": "year",
            "from": "2025-12-21",
            "to": "2026-12-21",
            "amount_basis": "discounted"
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.member-grades.update`)이 없는 경우 |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.evaluate.preview` · **권한**: `member-grades.update`
- **응답**: 예정 건수 `evaluated`·`promoted`·`demoted`·`pending`·`unchanged` 와 산정 뒤 등급별 인원 `distribution`(등급 id → 인원, 산정한 활성 회원만), 산정하지 않고 지금 등급을 유지하는 활성 아닌 회원 수 `excluded`·그 등급별 인원 `excluded_distribution`(화면 표의 「산정 후」= 두 분포의 합 — 「지금」 등급 목록 회원 수와 같은 모집단), `active_users`(활성 회원 수)·`async`(실행하면 큐로 도는지). DB 는 바뀌지 않는다. `basis` `{period_type(lifetime·rolling·calendar), rolling_value, rolling_unit(month·day), calendar_unit, from, to, amount_basis(discounted·paid·list)}` — 미리보기 창 「기준: 최근 12개월 · 할인 후 상품금액」 줄의 값(`from`·`to` 는 사이트 날짜, 전체 기간이면 `from` null).

### POST /api/modules/sirsoft-ecommerce/admin/member-grades/evaluate/run
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.member-grades.evaluate.run -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.evaluate.run`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\MemberGradeController@evaluateRun`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.member-grades.update`

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/member-grades/evaluate/run HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (요청 안에서 끝나면 `status: completed` 와 산정 건수, 큐로 넘기면 `status: queued`·`total`·`worker_missing`)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| run_id | string | `3f6c2a9e-8b1d-4e7a-9c5f-2d4b6a8e0c1f` | 실행 ID (UUID) — `evaluate/runs/{runId}` 로 진행 조회 |
| status | string | `completed` | 실행 상태 (`completed`: 요청 안에서 끝남 / `queued`: 큐 작업으로 넘김) |
| total | integer | `8200` | 산정 대상 활성 회원 수 (`queued` 일 때만) |
| worker_missing | boolean | `false` | 그 작업을 받을 큐 워커의 생존 신호가 없거나 낡았으면 true (`queued` 일 때만) |
| evaluated | integer | `120` | 산정한 회원 수 (`completed` 일 때만) |
| promoted | integer | `8` | 승급 수 (`completed` 일 때만) |
| demoted | integer | `3` | 강등 수 (`completed` 일 때만) |
| pending | integer | `2` | 변경 대기(승인제)에 쌓인 수 (`completed` 일 때만) |
| unchanged | integer | `107` | 등급이 그대로인 수 (`completed` 일 때만) |
| distribution | object | `{"1":95,"27":13,"28":12}` | 산정 뒤 등급별 인원 (등급 ID → 인원) (`completed` 일 때만) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "등급 산정을 실행했습니다.",
    "data": {
        "run_id": "3f6c2a9e-8b1d-4e7a-9c5f-2d4b6a8e0c1f",
        "status": "completed",
        "evaluated": 120,
        "promoted": 8,
        "demoted": 3,
        "pending": 2,
        "unchanged": 107,
        "distribution": {
            "1": 95,
            "27": 13,
            "28": 12
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.member-grades.update`)이 없는 경우 |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.evaluate.run` · **권한**: `member-grades.update`
- **응답**: `run_id`·`status`. 활성 회원이 5,000명 이하면 요청 안에서 끝나 `status: completed` 와 건수(`promoted`·`demoted`·`pending` 등)를 함께 주고, 넘으면 큐 작업을 띄워 `status: queued`·`total`·`worker_missing`(그 작업을 받을 큐 워커의 생존 신호가 없거나 낡았으면 true — 큐 드라이버 null 이면 늘 true) 을 준다. 이미 실행 중이면 409 `member_grade_evaluation_running`.

### GET /api/modules/sirsoft-ecommerce/admin/member-grades/evaluate/runs/{runId}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.member-grades.evaluate.state -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.evaluate.state`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\MemberGradeController@evaluateRunState`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.member-grades.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| runId | path | string | 예 | — | 대상 run의 식별자 |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/member-grades/evaluate/runs/{runId} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (산정 실행의 진행 상태)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| status | string | `completed` | 진행 상태 (`queued`·`running`·`completed`·`failed`) |
| total | integer | `8200` | 산정 대상 활성 회원 수 |
| processed | integer | `8200` | 지금까지 처리한 회원 수 |
| updated_at | string | `2026-12-21T03:10:05+00:00` | 상태 기록 시각 (ISO 8601) — `running` 기록이 10분 넘게 멈추면 `failed` 로 알림 |
| summary | object | `{"evaluated":8200,"promoted":310,"demoted":95,…}` | 산정 건수 (`completed` 일 때만 — 실행 응답과 같은 키 `evaluated`·`promoted`·`demoted`·`pending`·`unchanged`·`distribution`) |
| worker_missing | boolean | `false` | 작업을 받을 큐 워커가 없는지 (`queued` 일 때만, 지금 값) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "회원등급 정보를 불러왔습니다.",
    "data": {
        "status": "completed",
        "total": 8200,
        "processed": 8200,
        "summary": {
            "evaluated": 8200,
            "promoted": 310,
            "demoted": 95,
            "pending": 12,
            "unchanged": 7783,
            "distribution": {
                "1": 6900,
                "27": 520,
                "28": 780
            }
        },
        "updated_at": "2026-12-21T03:10:05+00:00"
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.member-grades.update`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.evaluate.state` · **권한**: `member-grades.update`
- **응답**: `status`(queued·running·completed·failed)·`processed`·`total`·`updated_at`, 끝나면 `summary`(건수 — 실행 응답과 같은 키). `failed` 는 큐 작업이 예외나 시간 초과로 끝났거나, `running` 기록이 10분 넘게 멈춘 것(워커가 죽은 실행 — 이 조회가 그렇게 알리면서 실패를 기록하고 그 실행의 동시 실행 잠금을 푼다. 그래서 바로 다시 실행해도 409 가 아니다)이며 이미 바뀐 등급은 되돌리지 않는다. `queued` 면 `worker_missing`(지금 값 — 워커가 뜨면 false)을 함께 준다. 없는 실행 404 `member_grade_run_not_found`.

### POST /api/modules/sirsoft-ecommerce/admin/member-grades/assign
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.member-grades.assign -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.assign`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\MemberGradeController@assign`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.member-grade-assignments.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| user_ids | body | array | 예 | min 1, max 500 | user 식별자 배열 |
| grade_id | body | integer | 예 | — | grade 식별자 |
| lock | body | boolean | 아니오 | — | 등급 고정 — true 면 자동 산정이 이 회원 등급을 바꾸지 않음 (기본 false) |
| locked_until | body | date | 아니오 | — | 고정 끝나는 날 (`Y-m-d`, 오늘 이후) — 비우면 무기한 |
| reason | body | string | 예 | min 1, max 500 | 변경 사유 (등급 이력에 남음) |

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/member-grades/assign HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "user_ids": [
        "예시값"
    ],
    "grade_id": 1,
    "lock": true,
    "locked_until": "2026-01-01",
    "reason": "예시값"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| count | integer | `3` | 등급을 바꾼 회원 수 (지금 등급과 같아 고정 정보만 바꾼 회원도 셈) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "3명의 등급을 바꿨습니다.",
    "data": {
        "count": 3
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.member-grade-assignments.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.assign` · **권한**: `member-grade-assignments.update`

| 이름 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- |
| user_ids[] | array<int> | 예 | 1~500, 있는 회원 | 대상 회원 |
| grade_id | integer | 예 | 있는 등급 | 지정할 등급 |
| lock | boolean | 아니오 | — | 고정(산정이 바꾸지 않음) |
| locked_until | date | 아니오 | Y-m-d, 오늘 이후 | 고정 끝나는 날(없으면 무기한) |
| reason | string | 예 | 1~500자 | 사유(이력에 남는다) |

- **응답**: `count`(바뀐 회원 수). 사유 빈칸 422.

### GET /api/modules/sirsoft-ecommerce/admin/member-grades/pending
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.member-grades.pending -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.pending`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\MemberGradeController@pending`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.member-grade-assignments.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| search | query | string | 아니오 | max 100 | 검색어 (지정한 검색 대상 필드에서 부분 일치) |
| direction | query | string | 아니오 | — | 정렬 방향 (asc / desc) |
| user_uuid | query | uuid | 아니오 | — | 회원 uuid — 지정하면 그 회원의 변경 대기만 조회 |
| per_page | query | integer | 아니오 | min 1, max 100 | 페이지당 항목 수 |
| page | query | integer | 아니오 | min 1 | 조회할 페이지 번호 (1부터 시작) |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/member-grades/pending?search=%EC%98%88%EC%8B%9C%EA%B0%92&direction=%EC%98%88%EC%8B%9C%EA%B0%92&user_uuid=9f8b2c1a-4d3e-4a2b-8c1d-0e1f2a3b4c5d&per_page=1&page=1 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_목록 응답: `data.data[]` 배열 항목의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| user_id | integer | `42` | 회원 ID (행의 키 — 승인·반려 요청의 `ids` 에 보낼 값) |
| grade_id | integer | `1` | 지금 등급 ID |
| pending_grade_id | integer | `28` | 바뀔 등급 ID |
| pending_direction | string | `up` | 변경 방향 (`up`: 승급 / `down`: 강등) |
| pending_since | string | `2026-12-01T00:00:12.000000Z` | 대기 등재 시각 (UTC ISO 8601) |
| pending_since_formatted | string | `2026-12-01` | 대기 등재 날짜 (보는 관리자 시간대, `Y-m-d`) |
| pending_rejected_at | string\|null | `null` | 마지막 반려 시각 (대기 중인 행은 보통 null) |
| pending_metrics | object | `{"purchase_amount":350000,"order_count":5,"review_count":2,…}` | 등재 때의 실적 (`purchase_amount`·`order_count`·`review_count`·`photo_review_count`·`membership_days`·`last_purchase_days`·`period_from`·`period_to`) |
| grade | object | `{"id":1,"name":{"ko":"일반","en":"Basic"},"rank":1,…}` | 지금 등급 (등급 모델 원본 — 시각은 UTC ISO 8601) |
| pending_grade | object | `{"id":28,"name":{"ko":"실버","en":"Silver"},"rank":3,…}` | 바뀔 등급 (등급 모델 원본 — 대기 탭이 `pending_grade.name` 을 그림) |
| user | object | `{"uuid":"9f8b2c1a-…","name":"홍길동","nickname":"길동","email":"user@example.com",…}` | 회원 (`uuid`·`name`·`nickname`·`email`·`status`·`display_name_kind`) |

**응답 예시**

<!-- @probed -->

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "회원등급 정보를 불러왔습니다.",
    "data": {
        "current_page": 1,
        "data": [],
        "first_page_url": "https://api.example.com/api/modules/sirsoft-ecommerce/admin/member-grades/pending?page=1",
        "from": null,
        "last_page": 1,
        "last_page_url": "https://api.example.com/api/modules/sirsoft-ecommerce/admin/member-grades/pending?page=1",
        "links": [
            {
                "url": null,
                "label": "pagination.previous",
                "page": null,
                "active": false
            },
            {
                "url": "https://api.example.com/api/modules/sirsoft-ecommerce/admin/member-grades/pending?page=1",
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
        "path": "https://api.example.com/api/modules/sirsoft-ecommerce/admin/member-grades/pending",
        "per_page": 25,
        "prev_page_url": null,
        "to": null,
        "total": 0
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.member-grade-assignments.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.pending` · **권한**: `member-grade-assignments.read`
- **요청**: `direction`(up·down)·`user_uuid`(회원 한정, 선택)·`per_page`(1~100)·`page`. **응답**: Laravel 쪽 정보 모양(`data`·`current_page`·`last_page`·`per_page`·`total` 등). 대기 행은 `user_id`(행의 키 — 승인·반려가 보낼 값)·`grade_id`·`pending_grade_id`·`pending_direction`·`pending_since`(등재 시각)·`pending_rejected_at`·`pending_metrics` 와 `grade`·`pending_grade`·`user`(`uuid`·이름·닉네임·이메일·상태 — 회원 `id` 는 숨김 속성이라 싣지 않는다. 승인·반려에 보낼 회원 ID 는 행의 `user_id`).

### POST /api/modules/sirsoft-ecommerce/admin/member-grades/pending/approve · /pending/reject
- **라우트명**: `….pending.approve` · `….pending.reject` · **권한**: `member-grade-assignments.update`
- **요청**: `ids[]`(회원 ID — 대기 행의 `user_id`, 1~500)·`reason`(반려 사유, 최대 500자). **응답**: `count`(처리 건수). 반려된 회원은 다음 산정에 다시 오른다.

### POST /api/modules/sirsoft-ecommerce/admin/member-grades/pending/approve
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.member-grades.pending.approve -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.pending.approve`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\MemberGradeController@approve`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.member-grade-assignments.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| ids | body | array | 예 | min 1, max 500 | 대상 리소스 식별자 배열 (대량 작업 대상) |
| reason | body | string | 아니오 | max 500 | 승인 사유 (선택, 등급 이력에 남음) |

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/member-grades/pending/approve HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "ids": [
        "예시값"
    ],
    "reason": "예시값"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| count | integer | `2` | 실제로 등급이 바뀐 회원 수 (이미 그 등급이면 대기만 비우고 세지 않음) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "2건을 승인했습니다.",
    "data": {
        "count": 2
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.member-grade-assignments.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명** 변경 대기 중인 회원의 등급 변경을 승인해 대기해 둔 대상 등급으로 바꾸고 이력(`approved`)을 남긴다. `ids` 는 대기 행의 `user_id`(회원 ID)이며 대기 중이 아닌 회원은 건너뛴다. 응답 `count` 는 실제로 등급이 바뀐 회원 수다(이미 그 등급이면 대기만 비우고 세지 않음).


### POST /api/modules/sirsoft-ecommerce/admin/member-grades/pending/reject
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.member-grades.pending.reject -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.pending.reject`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\MemberGradeController@reject`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.member-grade-assignments.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| ids | body | array | 예 | min 1, max 500 | 대상 리소스 식별자 배열 (대량 작업 대상) |
| reason | body | string | 아니오 | max 500 | 반려 사유 (선택, 반려 이력에 남음) |

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/member-grades/pending/reject HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "ids": [
        "예시값"
    ],
    "reason": "예시값"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| count | integer | `2` | 반려한 대기 건수 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "2건을 반려했습니다.",
    "data": {
        "count": 2
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.member-grade-assignments.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명** 변경 대기 중인 회원의 등급 변경을 반려해 대기를 비우고 반려 이력(`approval_rejected`)을 남긴다 — 등급은 그대로다. 조건을 계속 만족하면 다음 산정에 다시 대기에 오른다. 응답 `count` 는 반려 건수.


### GET /api/modules/sirsoft-ecommerce/admin/member-grades/schedule
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.member-grades.schedule -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.schedule`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\MemberGradeController@schedule`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.member-grades.read`

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/member-grades/schedule HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| next_evaluation_date | string\|null | `2027-01-01` | 다음 정기 산정일 (사이트 표준시 `Y-m-d`) |
| days_left | integer | `10` | 오늘부터 다음 산정일까지 남은 일수 (사이트 표준시) |
| forecast | object\|null | `{"promoted":0,"demoted":0,"calculated_at_formatted":"2026…` | 다음 산정일에 오르고 내릴 예정 회원 수 (`promoted`·`demoted`)와 센 시각(`calculated_at_formatted`, 보는 관리자의 시간대). 아직 세지 않았으면 `null` — 0명과 구분한다 |
| pending_count | integer | `0` | 승인을 기다리는 회원 수 |

**응답 예시**

<!-- @probed -->

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "회원등급 정보를 불러왔습니다.",
    "data": {
        "next_evaluation_date": "2027-01-01",
        "days_left": 10,
        "forecast": {
            "promoted": 0,
            "demoted": 0,
            "calculated_at_formatted": "2026-12-22 20:52"
        },
        "pending_count": 0
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.member-grades.read`)이 없는 경우 |

<!-- @generated:end -->

**설명**

- 대시보드 「등급 산정 예정·변경 대기」 카드가 쓴다 (1.5.0).
- `forecast` 는 다음 정기 산정과 같은 기준 시각·같은 판정으로 세며 저장하지 않는다. 승인을 거칠 변경도 방향대로 넣고, 같은 등급으로 이미 승인을 기다리는 회원은 뺀다. 센 뒤의 구매로 실제 산정 결과는 달라질 수 있다.
- 활성 회원이 `limits.member_grade_evaluate_sync_max` 이하이면 요청할 때 세어 1시간 캐시하고, 등급·정책·회원 등급이 바뀌면 다시 센다. 그보다 많으면 매일 도는 산정 명령이 센 값을 준다.

### GET /api/modules/sirsoft-ecommerce/admin/member-grades/stats
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.member-grades.stats -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.stats`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\MemberGradeController@stats`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.member-grades.read`

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/member-grades/stats HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| grades | array | `[{"id":27,"name":"E2E-1008 골드","color":"#d4a017","member_…` | 등급별 요약 (`id`·`name`(현재 로케일 이름)·`color`(배지 색)·`member_count`) |
| months | array | `["2026-01","2026-02","2026-03","2026-04","2026-05","2026-…` | 최근 12개월 달 키 (`YYYY-MM`, 오래된 달부터) |
| series | array | `[{"month":"2026-11","grade_id":0,"confirmed_amount":33600…` | 달·등급별 구매확정 주문상품 집계 (`month`·`grade_id`(주문 때 등급, 없으면 0)·`confirmed_amount`(결제 금액 합)·`timesale`·`exhibition`·`grade`(각 할인액 합)) |
| generated_at | string | `2026-12-21T02:47:04+00:00` | 매출·할인 집계(`months`·`series`) 시각 — 이 부분만 1시간 캐시한다. `grades[].member_count` 는 캐시하지 않고 요청마다 등급 목록과 같은 출처로 센다 |
| generated_at_formatted | string\|null | `2026-12-21 11:47` | `generated_at` 을 보는 관리자의 시간대(`users.timezone`)로 바꾼 `Y-m-d H:i` 표기 — 화면은 이 값을 쓴다. 캐시 밖에서 요청마다 만든다 |

**응답 예시**

<!-- @probed -->

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "회원등급 정보를 불러왔습니다.",
    "data": {
        "grades": [
            {
                "id": 27,
                "name": "E2E-1008 골드",
                "color": "#d4a017",
                "member_count": 1
            },
            {
                "id": 1,
                "name": "일반",
                "color": "#6B7280",
                "member_count": 104
            }
        ],
        "months": [
            "2026-01",
            "2026-02",
            "2026-03",
            "2026-04",
            "2026-05",
            "2026-06",
            "2026-07",
            "2026-08",
            "2026-09",
            "2026-10",
            "2026-11",
            "2026-12"
        ],
        "series": [
            {
                "month": "2026-11",
                "grade_id": 0,
                "confirmed_amount": 336000,
                "timesale": 0,
                "exhibition": 0,
                "grade": 0
            },
            {
                "month": "2026-12",
                "grade_id": 0,
                "confirmed_amount": 1120730,
                "timesale": 0,
                "exhibition": 0,
                "grade": 0
            }
        ],
        "generated_at": "2026-12-21T02:47:04+00:00",
        "generated_at_formatted": "2026-12-21 11:47"
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.member-grades.read`)이 없는 경우 |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.stats` · **권한**: `member-grades.read`
- **응답**: `grades[]`(`id`·`name`·`color`·`member_count`), `months[]`(최근 12개월 `YYYY-MM`), `series[]`(`month`·`grade_id`·`confirmed_amount`·`timesale`·`exhibition`·`grade` — 구매확정 주문상품 기준), `generated_at`. 매출·할인(`months`·`series`·`generated_at`)만 1시간 캐시하고, 회원 수(`grades[].member_count`)는 요청마다 센다 — 산정·직접 지정 직후에도 등급 목록과 같다(1.5.0).

### GET /api/modules/sirsoft-ecommerce/admin/member-grades/users/{userId}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.member-grades.user -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.user`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\MemberGradeController@userGrade`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.member-grade-assignments.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| userId | path | string | 예 | — | 대상 user의 식별자 |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/member-grades/users/{userId} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (회원 상세 등급 탭)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| user_id | integer | `42` | 숫자 회원 ID (경로에 uuid 를 보내도 숫자로 돌려줌 — 등급 변경 창이 보낼 값) |
| summary | object | `{"grade":{"id":28,"name":"실버",…},"metrics":{…},"progress":{…},…}` | 지금 등급·실적·다음 등급까지·강등 예고·고정·대기 (`grade`·`grades`·`metrics`·`progress`·`next_evaluation_date`·`demotion_forecast`·`locked`·`pending` — 고객용 내 등급 요약과 같은 모양) |
| history | object | `{"current_page":1,"data":[{"id":301,"reason_type":"promoted",…}],…}` | 등급 이력 쪽 정보 (20건씩 — 행마다 `id`·`user_id`·`from_grade_id`·`to_grade_id`·`from_grade_name`·`to_grade_name`·`reason_type`·`reason`·`actor_id`·`created_at`·`created_at_formatted`·`created_date_formatted`) |
| abilities | object | `{"can_assign":true}` | 현재 사용자가 이 회원의 등급을 바꿀 수 있는지 (`member-grade-assignments.update`) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "회원등급 정보를 불러왔습니다.",
    "data": {
        "user_id": 42,
        "summary": {
            "grade": {
                "id": 28,
                "name": "실버",
                "rank": 3,
                "badge_color": "#9CA3AF",
                "badge_icon_spec": null,
                "benefit_text": null,
                "earn_bonus_type": "percent",
                "earn_bonus_value": 1,
                "earn_bonus_value_formatted": "1P",
                "shipping_benefit_type": "threshold",
                "shipping_benefit_threshold": 30000,
                "shipping_benefit_threshold_formatted": "30,000원"
            },
            "grades": [
                {
                    "id": 28,
                    "name": "실버",
                    "rank": 3,
                    "...": "(12개 키 생략)"
                }
            ],
            "metrics": {
                "purchase_amount": 350000,
                "order_count": 5,
                "review_count": 2,
                "photo_review_count": 1,
                "membership_days": 210,
                "last_purchase_days": 6,
                "period_from": "2025-12-21",
                "period_to": "2026-12-21",
                "purchase_amount_formatted": "350,000원"
            },
            "progress": null,
            "next_evaluation_date": "2027-01-01",
            "demotion_forecast": null,
            "locked": false,
            "pending": false
        },
        "history": {
            "current_page": 1,
            "data": [
                {
                    "id": 301,
                    "user_id": 42,
                    "from_grade_id": 1,
                    "to_grade_id": 28,
                    "from_grade_name": {
                        "ko": "일반",
                        "en": "Basic"
                    },
                    "to_grade_name": {
                        "ko": "실버",
                        "en": "Silver"
                    },
                    "reason_type": "promoted",
                    "reason": null,
                    "actor_id": null,
                    "created_at": "2026-12-01T00:00:12.000000Z",
                    "created_at_formatted": "2026-12-01 09:00:12",
                    "created_date_formatted": "2026-12-01"
                }
            ],
            "last_page": 1,
            "per_page": 20,
            "total": 1,
            "...": "(9개 키 생략)"
        },
        "abilities": {
            "can_assign": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.member-grade-assignments.read`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.user` · **권한**: `member-grade-assignments.read`
- **경로**: `userId` = 숫자 회원 id 또는 uuid(관리자 회원 상세 주소).
- **응답**: `user_id`(숫자 — 등급 변경 창이 보낼 값), `summary`(지금 등급·실적·다음 등급까지·고정·대기), `history`(이력 20건 쪽 — 행마다 사용자 시간대 `created_at_formatted`·`created_date_formatted`), `abilities.can_assign`. 없는 회원 404 `member_grade_user_not_found`.

### GET /api/modules/sirsoft-ecommerce/admin/member-grades/{id}/members
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.member-grades.members -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.members`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\MemberGradeController@members`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.member-grade-assignments.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |
| search | query | string | 아니오 | max 100 | 검색어 (지정한 검색 대상 필드에서 부분 일치) |
| direction | query | string | 아니오 | — | 정렬 방향 (asc / desc) |
| user_uuid | query | uuid | 아니오 | — | 이 엔드포인트에서는 쓰지 않음 (변경 대기 목록과 같은 요청 규칙을 공유) |
| per_page | query | integer | 아니오 | min 1, max 100 | 페이지당 항목 수 |
| page | query | integer | 아니오 | min 1 | 조회할 페이지 번호 (1부터 시작) |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/member-grades/{id}/members?search=%EC%98%88%EC%8B%9C%EA%B0%92&direction=%EC%98%88%EC%8B%9C%EA%B0%92&user_uuid=9f8b2c1a-4d3e-4a2b-8c1d-0e1f2a3b4c5d&per_page=1&page=1 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_목록 응답: `data.data[]` 배열 항목의 필드 (그 등급 회원 — 가입 등급은 등급 행이 없는 회원도 포함, 탈퇴 회원 제외)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `42` | 회원 ID |
| uuid | string | `9f8b2c1a-4d3e-4a2b-8c1d-0e1f2a3b4c5d` | 회원 uuid (관리자 회원 상세 주소) |
| name | string | `홍길동` | 회원 이름 |
| nickname | string\|null | `길동` | 닉네임 |
| email | string | `user@example.com` | 이메일 |
| created_at | string | `2026-05-25 04:12:30` | 가입 일시 (DB 원본, UTC) |
| created_at_formatted | string | `2026-05-25` | 가입 날짜 (보는 관리자 시간대, `Y-m-d`) |
| locked | integer\|null | `0` | 등급 고정 여부 (DB 원본 0·1, 등급 행이 없으면 null) |
| locked_until | string\|null | `null` | 고정 끝나는 날 (`Y-m-d`, 무기한이거나 고정이 아니면 null) |
| assigned_at | string\|null | `2026-12-01 00:00:12` | 이 등급이 된 일시 (DB 원본, UTC). 등급 행이 없으면 null |
| assigned_at_formatted | string\|null | `2026-12-01` | 이 등급이 된 날짜 (보는 관리자 시간대, `Y-m-d`) |
| pending_grade_id | integer\|null | `null` | 변경 대기 중이면 바뀔 등급 ID |
| purchase_amount | number | `350000` | 등급 정책 기준 구매 실적 금액 (집계 기간·금액 기준, 산정과 같은 엔진) |
| purchase_amount_formatted | string | `350,000원` | 구매 실적 금액 (기본 통화 표기) |
| order_count | integer | `5` | 등급 정책 기준 구매 횟수 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "회원등급 정보를 불러왔습니다.",
    "data": {
        "current_page": 1,
        "data": [
            {
                "id": 42,
                "uuid": "9f8b2c1a-4d3e-4a2b-8c1d-0e1f2a3b4c5d",
                "name": "홍길동",
                "nickname": "길동",
                "email": "user@example.com",
                "created_at": "2026-05-25 04:12:30",
                "locked": 0,
                "locked_until": null,
                "assigned_at": "2026-12-01 00:00:12",
                "pending_grade_id": null,
                "purchase_amount": 350000,
                "purchase_amount_formatted": "350,000원",
                "order_count": 5
            }
        ],
        "last_page": 1,
        "per_page": 20,
        "total": 1,
        "...": "(9개 키 생략)"
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.member-grade-assignments.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.members` · **권한**: `member-grade-assignments.read`
- **요청**: `search`·`per_page`·`page`. **응답**: Laravel 쪽 정보 모양(`data`·`current_page`·`last_page`·`per_page`·`total` 등). 행은 그 등급 회원(`id`(회원 ID)·`uuid`·`name`·`nickname`·`email`·`created_at`·`locked`·`locked_until`·`assigned_at`·`pending_grade_id`, 실적 `purchase_amount`·`purchase_amount_formatted`·`order_count` — 등급 정책의 집계 기간·금액 기준, 산정과 같은 엔진). 가입 등급은 등급 행이 없는 회원도 포함한다.
