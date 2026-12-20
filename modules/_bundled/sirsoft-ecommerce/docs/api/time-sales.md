# Time Sales API 레퍼런스

> **소유**: module `sirsoft-ecommerce` · **작성**: 사람이 작성(1.5.0 신규). `php artisan api:docgen --check` 로 라우트 대조, 예시 블록은 `--examples-only` 로만 보강한다.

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
| sold_out_action | string | 예 | end_sale, regular_price | 한정 수량 소진 뒤 |
| per_user_limit | integer | 아니오 | 1~9999 | 1인 한도 |
| allow_guest | boolean | 아니오 | — | 비회원 세일가 |
| badge_text | object | 아니오 | 최대 20자 | 배지 문구 |
| notify_enabled | boolean | 아니오 | — | 시작 알림 신청 받기 |
| rounding[] | array | 아니오 | `unit`·`method`(floor·round·ceil) | 끝자리 처리 |
| products[] | array | 예 | 1개 이상 — `product_id`(삭제 안 된 상품, 중복 불가)·`discount_type`(price·rate·fixed, 생략·null 이면 세일 `discount_type` — 상품별 할인 방식)·`sale_price`(줄 방식 price 필수)·`discount_rate`(줄 방식 rate 필수)·`discount_amount`(줄 방식 fixed 필수, 1개당)·`max_discount_amount`(줄 방식 rate·fixed, 이 상품이 주문 한 건에서 받는 세일 할인의 상한, 생략·null 이면 무제한)·`quota`(limited 필수)·`sort_order` | 상품줄 |

> 이 엔드포인트는 확장이 데이터를 바꿀 수 있습니다 (`sirsoft-ecommerce.time_sale.filter_create_data`, 훅 `time_sale.before_create`/`after_create`).

**응답**: 만든 세일 객체(201). **에러 응답**: 401 · 403 · 422(검증, 기간 겹침 `time_sale_overlap`).

### GET /api/modules/sirsoft-ecommerce/admin/time-sales/overlaps
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.time-sales.overlaps` · **권한**: `time-sales.read`
- 상품 고르기 창의 「다른 세일과 기간 겹침」 배지 값. 기간이 겹치는 다른 세일에 이미 든 상품을 준다.

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| starts_at | query | datetime | 예 | 사이트 시간대 | 기간 시작 |
| ends_at | query | datetime | 예 | starts_at 이후 | 기간 끝 |
| except_id | query | integer | 아니오 | 1 이상(있는지는 보지 않음 — 없는 ID 면 뺄 것이 없다) | 수정 중인 세일(자기 자신 제외) |

**응답**: `products[]`(`product_id`·`time_sale_name`). 401 · 403 · 422.

### PATCH /api/modules/sirsoft-ecommerce/admin/time-sales/bulk-visibility
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.time-sales.bulk-visibility` · **권한**: `time-sales.update`
- **요청**: `ids[]`(1~100, 삭제 안 된 세일)·`is_visible`(boolean). 목록 일괄 변경 「노출 켜기·끄기」.
- **응답**: `count`(바꾼 세일 수). 수정 훅(`time_sale.filter_update_data`·`before_update`·`after_update`)이 세일마다 돈다. 401 · 403 · 422.

### DELETE /api/modules/sirsoft-ecommerce/admin/time-sales/bulk
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.time-sales.bulk-destroy` · **권한**: `time-sales.delete`
- **요청**: `ids[]`(1~100). 목록 일괄 변경 「삭제」 — 세일마다 소프트 삭제. **응답**: `count`. 401 · 403 · 422.

### PATCH /api/modules/sirsoft-ecommerce/admin/time-sales/{id}/visibility
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.time-sales.visibility` · **권한**: `time-sales.update`
- **요청**: `is_visible`(boolean, 필수). 목록 행의 노출 스위치. **응답**: 바뀐 세일 객체. 404 · 422.

### GET /api/modules/sirsoft-ecommerce/admin/time-sales/{id}
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.time-sales.show` · **권한**: `time-sales.read`
- **응답**: 세일 객체(상품줄 포함). 없는 세일 404.

### PUT /api/modules/sirsoft-ecommerce/admin/time-sales/{id}
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.time-sales.update` · **권한**: `time-sales.update`
- **요청**: POST 와 같다(자기 자신은 겹침 검사에서 뺀다). 이미 주문에 쓰인 세일가는 주문 스냅샷이라 바꿔도 기존 주문은 그대로다. 404 · 422.

### DELETE /api/modules/sirsoft-ecommerce/admin/time-sales/{id}
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.time-sales.destroy` · **권한**: `time-sales.delete`
- 소프트 삭제. 404.

---

## 사용자 API

권한 키: 목록·상세는 `sirsoft-ecommerce.user-products.read`(비회원 포함), 알림 신청은 `sirsoft-ecommerce.user-time-sale-subscriptions.manage`(회원).

**세일 객체(공개)**: 관리자 객체에서 이름·설명·배지 문구가 현재 언어 문자열이고, 조건·등급 할인율·상품줄 원본 대신 `subscribed`(내 신청 여부)·`notify_enabled`·`products[]`(상품 카드 — 판매가 할인 견적 `sale_price`·`sale_badges` 포함, 정액이 든 할인은 `sale_discount_display`=amount 와 `sale_discount_amount`(_formatted)로 금액 표기)를 싣는다.

### GET /api/modules/sirsoft-ecommerce/time-sales
- **라우트명**: `api.modules.sirsoft-ecommerce.time-sales.index`
- **요청**: `status`(ongoing·upcoming, 기본 ongoing). **응답**: `data[]`(공개 세일, 최대 50)·`server_time`(응답 순간의 서버 시각 — 화면이 남은 시간을 이 시각으로 센다). 진행 중은 끝나는 순, 예정은 시작 순.

### GET /api/modules/sirsoft-ecommerce/time-sales/{id}
- **라우트명**: `api.modules.sirsoft-ecommerce.time-sales.show`
- **응답**: 공개 세일 객체 + `server_time`. 숨김·없는 세일 404 `time_sale_not_found`. 끝난 세일도 숨기지 않았으면 200 이다(`status` 가 `ended`).

### POST /api/modules/sirsoft-ecommerce/user/time-sales/{id}/subscription
- **라우트명**: `api.modules.sirsoft-ecommerce.user.time-sales.subscribe`
- 예정 세일에만 된다 — 진행 중·종료면 422 `time_sale_not_upcoming`, 시작 알림을 끈 세일이면 422 `time_sale_notify_disabled`(취소는 된다). 숨김·없는 세일 404 `time_sale_not_found`. 같은 세일 재신청은 그대로 성공. 비회원 401.

### DELETE /api/modules/sirsoft-ecommerce/user/time-sales/{id}/subscription
- **라우트명**: `api.modules.sirsoft-ecommerce.user.time-sales.unsubscribe`
- 신청 취소. 신청이 없어도 성공. 숨김·없는 세일 404 `time_sale_not_found`. 비회원 401.

> 상품 상세(`GET products/{id}`)는 그 상품이 든 가장 이른 예정 세일을 `upcoming_time_sale` `{id, name, starts_at, starts_at_display, notify_enabled, subscribed}` 로 싣는다(없으면 null). 진행 중인 한정 수량 세일이 있으면 `time_sale_quota` `{time_sale_id, quota, remaining, sold_out}`(남은 수량 = 세일 수량 − 할인 사용 원장 활성 사용량, 없으면 null)도 싣는다 — 다 팔리면 화면이 「세일 수량이 모두 팔렸어요」 를 보인다.
