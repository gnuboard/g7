# Member Grade API 레퍼런스 (회원)

> **소유**: module `sirsoft-ecommerce` · **작성**: 사람이 쓴 서술(1.5.0 신규)에 `php artisan api:docgen` 생성 블록(실측 기반)을 더했습니다. @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 마이페이지 「내 등급」 화면이 쓴다 — 지금 등급·다음 등급까지 남은 실적·강등 예고·등급표·이력
2. 등급 행이 없는 회원은 가입 등급으로 읽는다
3. 비회원은 401
```

---

권한 키: `sirsoft-ecommerce.user-member-grade.read`(회원 역할 기본 부여).

### GET /api/modules/sirsoft-ecommerce/user/member-grade
<!-- @generated:start:api.modules.sirsoft-ecommerce.user.member-grade.show -->
- **라우트명**: `api.modules.sirsoft-ecommerce.user.member-grade.show`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\User\UserMemberGradeController@show`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.user-member-grade.read`

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/user/member-grade HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| grade | object | `{"id":1,"name":"일반","rank":1,"badge_color":"#6B7280","bad…` | 지금 등급(`id`·`name`·`badge_color`·`badge_icon_spec`·`benefit_text`·혜택 요약, `earn_bonus_value_formatted`(포인트 표기)·`shipping_benefit_threshold_formatted`(기본 통화 표기)) |
| grades | array | `[{"id":1,"name":"일반","rank":1,"badge_color":"#6B7280","ba…` | 등급표(초대 전용 등급은 빼되, 본인이 속한 초대 전용 등급은 넣는다) — 행마다 `conditions`·`condition_logic`·`purchase_amount_min_formatted`(구매확정 금액 조건 하한, 기본 통화 표기) |
| metrics | object | `{"purchase_amount":0,"order_count":0,"review_count":0,"ph…` | 실적 기간·금액·횟수, `purchase_amount_formatted`(기본 통화 표기) |
| progress | null | `null` | `next_grade`(없으면 null — 최고 등급)·남은 금액·남은 횟수, `remaining_amount_formatted`·`target_amount_formatted`(기본 통화 표기, 금액 조건이 꺼져 있으면 null)·`target_count`(주문 횟수 조건, 꺼져 있으면 null), `requires_approval`(다음 등급이 승인제면 true — 화면 「관리자 확인 뒤 바뀌어요」) |
| demotion_forecast | null | `null` | 강등 예고 `{grade, date, requires_approval}` — 정기 산정과 같은 규칙(최소 유지 기간·step 강등·고정)으로 다음 산정일에 내려가면 그 등급. 승인제면 `requires_approval: true`(운영자 승인 뒤 바뀜) |
| locked | boolean | `false` | 지금 고정 중인지(고정 끝 날짜가 지났으면 false) |
| pending | boolean | `false` | 운영자 승인을 기다리는 등급 변경이 있는지(화면 「승인 대기」 배지) |
| next_evaluation_date | string | `2027-01-01` | 다음 정기 산정일(사이트 날짜 `Y-m-d`) |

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
        "grade": {
            "id": 1,
            "name": "일반",
            "rank": 1,
            "badge_color": "#6B7280",
            "badge_icon_spec": null,
            "benefit_text": null,
            "earn_bonus_type": "none",
            "earn_bonus_value": 0,
            "earn_bonus_value_formatted": "0P",
            "shipping_benefit_type": "none",
            "shipping_benefit_threshold": null,
            "shipping_benefit_threshold_formatted": null
        },
        "grades": [
            {
                "id": 1,
                "name": "일반",
                "rank": 1,
                "badge_color": "#6B7280",
                "badge_icon_spec": null,
                "benefit_text": null,
                "earn_bonus_type": "none",
                "earn_bonus_value": 0,
                "earn_bonus_value_formatted": "0P",
                "shipping_benefit_type": "none",
                "shipping_benefit_threshold": null,
                "shipping_benefit_threshold_formatted": null,
                "conditions": null,
                "condition_logic": "and",
                "purchase_amount_min_formatted": "0원"
            }
        ],
        "metrics": {
            "purchase_amount": 0,
            "order_count": 0,
            "review_count": 0,
            "photo_review_count": 0,
            "membership_days": 4,
            "last_purchase_days": null,
            "period_from": null,
            "period_to": "2026-12-21",
            "purchase_amount_formatted": "0원"
        },
        "progress": null,
        "next_evaluation_date": "2027-01-01",
        "demotion_forecast": null,
        "locked": false,
        "pending": false
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.user-member-grade.read`)이 없는 경우 |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.user.member-grade.show`
- **인증/권한**: `auth:sanctum` + `permission:user,sirsoft-ecommerce.user-member-grade.read`

**응답 필드** (`data` 내부)

| 필드 | 타입 | 설명 |
| --- | --- | --- |
| grade | object | 지금 등급(`id`·`name`·`badge_color`·`badge_icon_spec`·`benefit_text`·혜택 요약, `earn_bonus_value_formatted`(포인트 표기)·`shipping_benefit_threshold_formatted`(기본 통화 표기)) |
| metrics | object | 실적 기간·금액·횟수, `purchase_amount_formatted`(기본 통화 표기) |
| progress | object\|null | `next_grade`(없으면 null — 최고 등급)·남은 금액·남은 횟수, `remaining_amount_formatted`·`target_amount_formatted`(기본 통화 표기, 금액 조건이 꺼져 있으면 null)·`target_count`(주문 횟수 조건, 꺼져 있으면 null), `requires_approval`(다음 등급이 승인제면 true — 화면 「관리자 확인 뒤 바뀌어요」) |
| demotion_forecast | object\|null | 강등 예고 `{grade, date, requires_approval}` — 정기 산정과 같은 규칙(최소 유지 기간·step 강등·고정)으로 다음 산정일에 내려가면 그 등급. 승인제면 `requires_approval: true`(운영자 승인 뒤 바뀜) |
| locked | boolean | 지금 고정 중인지(고정 끝 날짜가 지났으면 false) |
| pending | boolean | 운영자 승인을 기다리는 등급 변경이 있는지(화면 「승인 대기」 배지) |
| next_evaluation_date | string | 다음 정기 산정일(사이트 날짜 `Y-m-d`) |
| grades[] | array | 등급표(초대 전용 등급은 빼되, 본인이 속한 초대 전용 등급은 넣는다) — 행마다 `conditions`·`condition_logic`·`purchase_amount_min_formatted`(구매확정 금액 조건 하한, 기본 통화 표기) |
| grade.discounts[]·grades[].discounts[] | array | 그 등급이 받는 상시할인(1.5.0) — `label`(규칙 이름)·`discount_type`(rate·fixed)·`value`·`value_formatted`(「5%」 또는 금액)·`conditional`(대상 상품·결제수단·최소 수량 등 조건이 있으면 true). 꺼진 규칙과 기간이 끝난 규칙은 뺀다 |

**에러 응답**: 401(비회원) · 403(권한 없음).

### GET /api/modules/sirsoft-ecommerce/user/member-grade/history
<!-- @generated:start:api.modules.sirsoft-ecommerce.user.member-grade.history -->
- **라우트명**: `api.modules.sirsoft-ecommerce.user.member-grade.history`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\User\UserMemberGradeController@history`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.user-member-grade.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| page | query | integer | 아니오 | min 1 | 조회할 페이지 번호 (1부터 시작) |
| per_page | query | integer | 아니오 | min 1, max 50 | 페이지당 항목 수 |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/user/member-grade/history?page=1&per_page=1 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_목록 응답: `data.data[]` 배열 항목의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `301` | 이력 ID |
| user_id | integer | `42` | 회원 ID (본인) |
| from_grade_id | integer\|null | `1` | 이전 등급 ID (첫 배정이면 null) |
| to_grade_id | integer\|null | `28` | 바뀐(반려면 바뀌려던) 등급 ID |
| from_grade_name | object\|null | `{"ko":"일반","en":"Basic"}` | 이전 등급 이름 (기록 당시 로케일별 값 — 등급이 지워져도 남음) |
| to_grade_name | object\|null | `{"ko":"실버","en":"Silver"}` | 바뀐 등급 이름 (기록 당시 로케일별 값) |
| reason_type | string | `promoted` | 변경 사유 종류 (`promoted`·`demoted`·`manual`·`approved`·`approval_rejected`·`grade_deleted`·`lock_expired`·`initial`) |
| reason | string\|null | `null` | 운영자가 남긴 사유 (수동 지정·승인·반려). 없으면 null |
| actor_id | integer\|null | `null` | 처리한 관리자 ID (자동 산정이면 null) |
| created_at | string | `2026-12-01T00:00:12.000000Z` | 변경 일시 (UTC 원본 — 화면은 `*_formatted` 를 씀) |
| created_at_formatted | string | `2026-12-01 09:00:12` | 변경 일시 (사용자 시간대 `Y-m-d H:i:s`) |
| created_date_formatted | string | `2026-12-01` | 변경 날짜 (사용자 시간대 `Y-m-d`) |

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
        "first_page_url": "https://api.example.com/api/modules/sirsoft-ecommerce/user/member-grade/history?page=1",
        "from": null,
        "last_page": 1,
        "last_page_url": "https://api.example.com/api/modules/sirsoft-ecommerce/user/member-grade/history?page=1",
        "links": [
            {
                "url": null,
                "label": "pagination.previous",
                "page": null,
                "active": false
            },
            {
                "url": "https://api.example.com/api/modules/sirsoft-ecommerce/user/member-grade/history?page=1",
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
        "path": "https://api.example.com/api/modules/sirsoft-ecommerce/user/member-grade/history",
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
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.user-member-grade.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명**

- **라우트명**: `api.modules.sirsoft-ecommerce.user.member-grade.history` · 권한 같음
- **요청**: `page`·`per_page`. **응답**: 이력 행(`from_grade_name`·`to_grade_name`·`reason_type`·`reason`·`created_at`(UTC 원본)·`created_at_formatted`(사용자 시간대 `Y-m-d H:i:s`)·`created_date_formatted`(사용자 시간대 `Y-m-d`))과 쪽 정보. 화면은 `*_formatted` 를 그린다 — `created_at` 을 잘라 쓰면 한국 시각 0~9시 이력이 전날로 보인다.
