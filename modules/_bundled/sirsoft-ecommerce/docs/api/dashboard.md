# Dashboard API 레퍼런스

> **소유**: module `sirsoft-ecommerce` · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 이 문서는 실제 API 호출로 실측한 Dashboard 엔드포인트 레퍼런스입니다
2. 각 엔드포인트: 메서드/URI/권한 + 요청 파라미터 표 + 요청 예시(curl) + 실측 응답 필드 표 + 응답 예시(envelope)
3. 응답 필드의 예시값·응답 예시 JSON 은 실제 호출 응답에서 관측된 값입니다
4. 갱신: 코드 변경 후 php artisan api:docgen 재실행
5. 설명(TODO) 칸은 사람이 채웁니다
```

---


### GET /api/modules/sirsoft-ecommerce/admin/dashboard/overview
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.dashboard.overview -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.dashboard.overview`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\DashboardController@overview`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.dashboard.view`

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/dashboard/overview HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| pending_payment | integer | `0` | 오늘(사이트 하루) 결제대기 주문 수 |
| payment_complete | integer | `0` | 오늘 결제완료 주문 수 |
| preparing | integer | `0` | 오늘 상품준비중 주문 수 (주문 목록 상태 필터처럼 배송준비중 주문 포함) |
| shipping_ready | integer | `0` | 오늘 배송준비중 주문 수 |
| shipping | integer | `0` | 오늘 배송중 주문 수 |
| cancellations | integer | `0` | 오늘 주문취소 주문 수 (주문 전체가 취소된 주문 — 일부 취소 주문은 진행 단계 칸에 남는다) |
| returns | integer | `0` | 오늘 반품 완료 신청서가 있는 주문 수 |
| pending_reviews | integer | `0` | 승인을 기다리는 후기 수 (오늘과 무관한 전체, 지금 관리자의 후기 조회 범위 안) |
| warnings | object | `{"no_default_shipping_policy":false}` | 운영자가 바로잡아야 할 상태 |
| warnings.no_default_shipping_policy | boolean | `false` | 사용 중인 기본 배송정책이 하나도 없으면 `true` — 정책을 고르지 않은 상품의 배송비가 0원이 된다 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "대시보드 데이터를 조회했습니다.",
    "data": {
        "pending_payment": 0,
        "payment_complete": 0,
        "preparing": 0,
        "shipping_ready": 0,
        "shipping": 0,
        "cancellations": 0,
        "returns": 0,
        "pending_reviews": 0,
        "warnings": {
            "no_default_shipping_policy": false
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.dashboard.view`)이 없는 경우 |

<!-- @generated:end -->

**설명** 관리자 대시보드 상단의 "오늘 주문 현황" 배지를 채우는 조회 엔드포인트입니다. `auth:sanctum` + admin + `sirsoft-ecommerce.dashboard.view` 권한이 필요하며, `EcommerceDashboardService::getOverview()`가 오늘자 주문을 상태별(결제대기/결제완료/상품준비중/배송준비/배송중/취소/반품)로 세어 각 **주문 수**를 반환합니다(옵션 수량이 아닙니다). 「오늘」은 사이트 기본 시간대의 하루이고, 각 값은 그 배지를 눌러 여는 관리자 주문 목록(`GET /admin/orders` 에 같은 상태 조건 + `date_type=ordered_at` + `date_basis=site` + 시작·종료일 = 사이트 오늘)의 총 건수와 같습니다 — 목록과 같은 필터로 주문 표에서 바로 세므로 매시 집계를 기다리지 않습니다. 목록과 같은 조회 범위도 겁니다 — 주문 조회 권한(`sirsoft-ecommerce.orders.read`)이 본인·역할 범위로 좁혀진 관리자는 그 범위 안의 주문만 셉니다(전체 권한이면 전체). 반품은 `claim_return_statuses[]=completed` 조건입니다. 관리자가 처리해야 할 주문 흐름을 한눈에 파악하는 용도입니다.


### GET /api/modules/sirsoft-ecommerce/admin/dashboard/pending-inquiries
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.dashboard.pending-inquiries -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.dashboard.pending-inquiries`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\DashboardController@pendingInquiries`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.dashboard.view`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| limit | query | integer | 아니오 | min 1, max 50 | 반환할 최대 항목 수 |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/dashboard/pending-inquiries?limit=1 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| items | array | `[{"id":60,"product_id":1732,"inquirable_id":284,"product_…` | 미답변 상품문의 목록 (최신순, PendingInquiryResource — 문의 id/상품/작성자/게시판 글 id 등) |
| total | integer | `22` | 전체 개수 (집계) |
| board_slug | string | `inquiry` | 문의가 저장된 연동 게시판의 slug (관리자 문의 상세 링크용, 미연동 시 null) |
| board_active | boolean | `true` | 게시판 모듈(선택 연동)이 활성인지. `false` 면 items 는 빈 배열·total 0·board_slug null 이다 (1.3.3+) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "대시보드 데이터를 조회했습니다.",
    "data": {
        "items": [
            {
                "id": 60,
                "product_id": 1732,
                "inquirable_id": 284,
                "product_name": "면 손수건 3매입 #1",
                "author_name": "",
                "created_at": "2026-07-31 21:41:56"
            },
            {
                "id": 59,
                "product_id": 1732,
                "inquirable_id": 283,
                "product_name": "면 손수건 3매입 #1",
                "author_name": "",
                "created_at": "2026-07-31 21:41:54"
            },
            {
                "id": 58,
                "product_id": 1732,
                "inquirable_id": 282,
                "product_name": "면 손수건 3매입 #1",
                "author_name": "",
                "created_at": "2026-07-31 21:41:50"
            },
            {
                "id": 21,
                "product_id": 1732,
                "inquirable_id": 225,
                "product_name": "면 손수건 3매입 #1",
                "author_name": "최고관리자",
                "created_at": "2026-07-30 21:20:03"
            },
            {
                "id": 23,
                "product_id": 1732,
                "inquirable_id": 227,
                "product_name": "면 손수건 3매입 #1",
                "author_name": "최고관리자",
                "created_at": "2026-07-28 21:06:03"
            }
        ],
        "total": 22,
        "board_slug": "inquiry",
        "board_active": true
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.dashboard.view`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명** 전체 상품에 달린 미답변 상품문의 목록과 총 건수를 조회합니다. `auth:sanctum` + admin + `sirsoft-ecommerce.dashboard.view` 권한이 필요하며, `EcommerceDashboardService::getPendingInquiries()`가 답변 대기 문의를 최신순으로 조회해 `items`(문의 목록)·`total`(전체 미답변 건수)·`board_slug`(연동 게시판 slug, 미연동 시 null)·`board_active`(게시판 모듈 활성 여부)를 반환합니다. 상품 문의는 게시판 모듈의 글이므로 게시판 모듈이 꺼져 있거나 설치되지 않았으면 항목을 내지 않습니다(`board_active=false`, 빈 목록). `limit` 쿼리로 표시 건수를 1~50 사이에서 조정할 수 있고, 미지정 시 모듈 설정 `dashboard.recent_limit`(기본 5) 값이 적용됩니다.


### GET /api/modules/sirsoft-ecommerce/admin/dashboard/recent-reviews
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.dashboard.recent-reviews -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.dashboard.recent-reviews`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\DashboardController@recentReviews`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.dashboard.view`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| limit | query | integer | 아니오 | min 1, max 50 | 반환할 최대 항목 수 |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/dashboard/recent-reviews?limit=1 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `99` | 기본 키 (내부 식별자) |
| product_id | integer | `320` | product 식별자 (연관 리소스 참조) |
| product_name | string | `API 문서 샘플 상품` | 리뷰 대상 상품의 현재 로케일 상품명 (product 관계 파생) |
| rating | integer | `5` | 리뷰 평점 (별점 정수) |
| author_name | string | `API 문서 샘플 사용자` | 리뷰 작성자 표시 이름 — 회원 후기는 관리자 영역의 표시 이름(설정을 바꾸지 않았으면 회원 이름), 회원 없이 등록한 후기(다른 쇼핑몰에서 이관)는 저장된 이름 |
| created_at | string | `2026-07-07 14:47:31` | 생성 일시 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "대시보드 데이터를 조회했습니다.",
    "data": []
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.dashboard.view`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명** 전체 상품에 등록된 최신 노출 리뷰를 조회해 대시보드 "최신 리뷰" 카드를 채웁니다. `auth:sanctum` + admin + `sirsoft-ecommerce.dashboard.view` 권한이 필요하며, `EcommerceDashboardService::getRecentReviews()`가 노출 상태의 리뷰를 최신순으로 가져와 `RecentReviewResource`로 상품명·평점·작성자명·작성일시 등을 반환합니다. `limit` 쿼리로 1~50 건 범위에서 표시 개수를 지정할 수 있으며, 미지정 시 모듈 설정 `dashboard.recent_limit`(기본 5)이 적용됩니다.


### GET /api/modules/sirsoft-ecommerce/admin/dashboard/sales-graph
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.dashboard.sales-graph -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.dashboard.sales-graph`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\DashboardController@salesGraph`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.dashboard.view`

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/dashboard/sales-graph HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| days | array | `[{"date":"2026-07-30","sales_quantity":0,"sales_amount":0…` | 일자별 판매 집계 배열 (각 항목 `{date, sales_quantity, sales_amount}` — 그래프 막대 데이터) |
| total_quantity | integer | `0` | 표시 기간 판매 수량 합계 |
| total_sales | integer | `0` | 표시 기간 순매출 합계 (기본 통화 자릿수로 라운딩) |
| quantity_change | number | `-16.8` | 직전 동일 기간 대비 판매 수량 증감율(%) (직전 합계 0 이면 null) |
| sales_change | number | `-6.1` | 직전 동일 기간 대비 순매출 증감율(%) (직전 합계 0 이면 null) |
| updated_at | string | `2026-11-01T01:46:48+00:00` | 최종 수정 일시 |
| updated_at_display | string | `` | 집계 마지막 갱신 시각의 사용자 타임존 HH:mm 캡션 (갱신 이력 없으면 빈 문자열) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "대시보드 데이터를 조회했습니다.",
    "data": {
        "days": [
            {
                "date": "2026-07-30",
                "sales_quantity": 0,
                "sales_amount": 0
            },
            {
                "date": "2026-07-31",
                "sales_quantity": 0,
                "sales_amount": 0
            },
            {
                "date": "2026-08-01",
                "sales_quantity": 0,
                "sales_amount": 0
            },
            {
                "date": "2026-08-02",
                "sales_quantity": 0,
                "sales_amount": 0
            },
            {
                "date": "2026-08-03",
                "sales_quantity": 0,
                "sales_amount": 0
            },
            {
                "date": "2026-08-04",
                "sales_quantity": 0,
                "sales_amount": 0
            },
            {
                "date": "2026-08-05",
                "sales_quantity": 0,
                "sales_amount": 0
            }
        ],
        "total_quantity": 0,
        "total_sales": 0,
        "quantity_change": null,
        "sales_change": null,
        "updated_at": null,
        "updated_at_display": ""
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.dashboard.view`)이 없는 경우 |

<!-- @generated:end -->

**설명** 최근 N일간의 판매 추세 막대 그래프 데이터를 조회합니다. `auth:sanctum` + admin + `sirsoft-ecommerce.dashboard.view` 권한이 필요하며, `EcommerceDashboardService::getSalesGraph()`가 일자별 판매 수량·금액(`days`)과 기간 합계(`total_quantity`, `total_sales`), 직전 기간 대비 변화율(`quantity_change`, `sales_change`)을 반환합니다. 그래프 표시 일수는 모듈 설정 `dashboard.graph_days`(기본 7일)로 결정되며 별도 파라미터는 받지 않습니다.


