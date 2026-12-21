# Member Grades API 레퍼런스 (관리자)

> **소유**: module `sirsoft-ecommerce` · **작성**: 사람이 작성(1.5.0 신규). `php artisan api:docgen --check` 로 라우트 대조, 예시 블록은 `--examples-only` 로만 보강한다.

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
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.show` · **권한**: `member-grades.read`
- **응답**: 등급 객체(`abilities` 없음 — 수정 권한은 목록 응답의 `abilities.can_update`). 없는 등급 404.

### PUT /api/modules/sirsoft-ecommerce/admin/member-grades/{id}
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.update` · **권한**: `member-grades.update`
- **요청**: POST 와 같다(rank 는 자기 자신 제외 유일). **응답**: 고친 등급 객체. 404 · 422.

### DELETE /api/modules/sirsoft-ecommerce/admin/member-grades/{id}
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.destroy` · **권한**: `member-grades.update`

| 이름 | 위치 | 타입 | 필수 | 용도 |
| --- | --- | --- | --- | --- |
| move_to_grade_id | body | integer | 회원이 있으면 예 | 소속 회원을 옮길 등급 (회원이 없으면 보내도 쓰지 않음) |

- 가입 등급 삭제는 422 `member_grade_signup_default_delete`. 회원이 있는데 옮길 등급이 없으면 422 `member_grade_move_target_required`. 이 등급의 상시할인 규칙과 배지 아이콘 첨부도 함께 지운다. 이 등급 전용 상품(최소 등급이 이 등급)은 회원을 옮기면 옮길 등급 전용으로, 회원이 없으면 제한을 풀어 전체 공개로 바꾼다 — 그 수는 목록의 `restricted_product_count` 다. 쿠폰 대상 등급 목록에서는 이 등급을 뺀다. 이 등급만 대상이던 쿠폰은 대상이 비어 모든 회원에게 열리지 않도록 `issue_status` 를 `stopped`(발급중단)로 바꾼다(이미 받은 쿠폰은 그대로 쓴다) — 발급 중인 그런 쿠폰 수는 목록의 `sole_target_coupon_count` 다.

### PUT /api/modules/sirsoft-ecommerce/admin/member-grades/reorder
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.reorder` · **권한**: `member-grades.update`
- **요청**: `ids[]`(위가 높은 등급 순, 전체 등급 id). **응답**: 등급 목록.

### POST /api/modules/sirsoft-ecommerce/admin/member-grades/icon-upload
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.icon-upload` · **권한**: `member-grades.update`(코어 메뉴 권한 없이 등급 수정 권한으로 받는다)
- **요청**: multipart `file` — 코어 메뉴 아이콘과 같은 검증(PNG·JPG·WEBP·SVG, 1MB). **응답** 201: `icon_spec`(SVG 는 정화한 인라인 값, 그 밖은 아직 등급에 묶이지 않은 첨부) — 폼이 `badge_icon_spec` 으로 그대로 저장하면 그때 첨부를 등급에 묶는다. 형식 오류 422.

### GET /api/modules/sirsoft-ecommerce/admin/member-grades/policy
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.policy` · **권한**: `member-grades.read`
- **응답**: `policy`(등급 정책 — `member_grade.*` 설정)·`next_evaluation_date`(다음 정기 산정일, 사이트 날짜 `Y-m-d`)·`abilities.can_update`.

### PUT /api/modules/sirsoft-ecommerce/admin/member-grades/policy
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
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.evaluate.preview` · **권한**: `member-grades.update`
- **응답**: 예정 건수 `evaluated`·`promoted`·`demoted`·`pending`·`unchanged` 와 산정 뒤 등급별 인원 `distribution`(등급 id → 인원), `active_users`(활성 회원 수)·`async`(실행하면 큐로 도는지). DB 는 바뀌지 않는다. `basis` `{period_type(lifetime·rolling·calendar), rolling_value, rolling_unit(month·day), calendar_unit, from, to, amount_basis(discounted·paid·list)}` — 미리보기 창 「기준: 최근 12개월 · 할인 후 상품금액」 줄의 값(`from`·`to` 는 사이트 날짜, 전체 기간이면 `from` null).

### POST /api/modules/sirsoft-ecommerce/admin/member-grades/evaluate/run
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.evaluate.run` · **권한**: `member-grades.update`
- **응답**: `run_id`·`status`. 활성 회원이 5,000명 이하면 요청 안에서 끝나 `status: completed` 와 건수(`promoted`·`demoted`·`pending` 등)를 함께 주고, 넘으면 큐 작업을 띄워 `status: queued`·`total`·`worker_missing`(그 작업을 받을 큐 워커의 생존 신호가 없거나 낡았으면 true — 큐 드라이버 null 이면 늘 true) 을 준다. 이미 실행 중이면 409 `member_grade_evaluation_running`.

### GET /api/modules/sirsoft-ecommerce/admin/member-grades/evaluate/runs/{runId}
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.evaluate.state` · **권한**: `member-grades.update`
- **응답**: `status`(queued·running·completed·failed)·`processed`·`total`·`updated_at`, 끝나면 `summary`(건수 — 실행 응답과 같은 키). `failed` 는 큐 작업이 예외나 시간 초과로 끝났거나, `running` 기록이 10분 넘게 멈춘 것(워커가 죽은 실행 — 이 조회가 그렇게 알리면서 실패를 기록하고 그 실행의 동시 실행 잠금을 푼다. 그래서 바로 다시 실행해도 409 가 아니다)이며 이미 바뀐 등급은 되돌리지 않는다. `queued` 면 `worker_missing`(지금 값 — 워커가 뜨면 false)을 함께 준다. 없는 실행 404 `member_grade_run_not_found`.

### POST /api/modules/sirsoft-ecommerce/admin/member-grades/assign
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
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.pending` · **권한**: `member-grade-assignments.read`
- **요청**: `direction`(up·down)·`user_uuid`(회원 한정, 선택)·`per_page`(1~100)·`page`. **응답**: Laravel 쪽 정보 모양(`data`·`current_page`·`last_page`·`per_page`·`total` 등). 대기 행은 `user_id`(행의 키 — 승인·반려가 보낼 값)·`grade_id`·`pending_grade_id`·`pending_direction`·`pending_since`(등재 시각)·`pending_rejected_at`·`pending_metrics` 와 `grade`·`pending_grade`·`user`(`id`·`uuid`·이름·닉네임·이메일·상태).

### POST /api/modules/sirsoft-ecommerce/admin/member-grades/pending/approve · /pending/reject
- **라우트명**: `….pending.approve` · `….pending.reject` · **권한**: `member-grade-assignments.update`
- **요청**: `ids[]`(회원 ID — 대기 행의 `user_id`, 1~500)·`reason`(반려 사유, 최대 500자). **응답**: `count`(처리 건수). 반려된 회원은 다음 산정에 다시 오른다.

### GET /api/modules/sirsoft-ecommerce/admin/member-grades/stats
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.stats` · **권한**: `member-grades.read`
- **응답**: `grades[]`(`id`·`name`·`color`·`member_count`), `months[]`(최근 12개월 `YYYY-MM`), `series[]`(`month`·`grade_id`·`confirmed_amount`·`timesale`·`exhibition`·`grade` — 구매확정 주문상품 기준), `generated_at`. 1시간 캐시.

### GET /api/modules/sirsoft-ecommerce/admin/member-grades/users/{userId}
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.user` · **권한**: `member-grade-assignments.read`
- **경로**: `userId` = 숫자 회원 id 또는 uuid(관리자 회원 상세 주소).
- **응답**: `user_id`(숫자 — 등급 변경 창이 보낼 값), `summary`(지금 등급·실적·다음 등급까지·고정·대기), `history`(이력 20건 쪽 — 행마다 사용자 시간대 `created_at_formatted`·`created_date_formatted`), `abilities.can_assign`. 없는 회원 404 `member_grade_user_not_found`.

### GET /api/modules/sirsoft-ecommerce/admin/member-grades/{id}/members
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.member-grades.members` · **권한**: `member-grade-assignments.read`
- **요청**: `search`·`per_page`·`page`. **응답**: Laravel 쪽 정보 모양(`data`·`current_page`·`last_page`·`per_page`·`total` 등). 행은 그 등급 회원(`id`(회원 ID)·`uuid`·`name`·`nickname`·`email`·`created_at`·`locked`·`locked_until`·`assigned_at`·`pending_grade_id`, 실적 `purchase_amount`·`purchase_amount_formatted`·`order_count` — 등급 정책의 집계 기간·금액 기준, 산정과 같은 엔진). 가입 등급은 등급 행이 없는 회원도 포함한다.
