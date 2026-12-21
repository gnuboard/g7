# Admin Claims API 레퍼런스

> **소유**: 모듈 `sirsoft-ecommerce` · 손으로 쓰는 흐름 안내 문서 (생성 블록 없음).
> 이 문서는 관리자 클레임(취소/반품/교환 관리)의 여러 경로에 걸친 계약을 다룹니다. **경로별 레퍼런스(파라미터·응답·오류·흐름)의 정본은 [claims.md](claims.md#엔드포인트-목록)** 입니다 — `api:docgen` 이 관리자 클레임 경로를 그 문서에 싣습니다.
> 회원 경로는 [claims.md](claims.md), 비회원 경로는 [guest.md](guest.md), 추가결제는 [claim-payments.md](claim-payments.md), 사유 카탈로그는 [claim-reasons.md](claim-reasons.md) 를 보세요.
> 응답 리소스의 공통 필드 표(ClaimResource/ClaimItemResource/ClaimPaymentResource/ClaimImageResource)는 [claims.md](claims.md#공통-리소스) 가 정본입니다.

## TL;DR (5초 요약)

```text
1. 목록은 유형 서브탭 단위 — type 파라미터(기본 exchange)로 한 유형만 받고, counts 로 4유형 건수 뱃지를 함께 준다
2. 유형 스코프 경로는 /admin/{exchanges|returns|refunds}/{id} — 취소(cancel)는 전이 대상이 아니다. 관리자 상세 화면은 번호로 들어온다: /admin/claims/{claimNumber}(+/logs) 가 유형을 해석하고 화면이 쓰는 봉투(세그먼트·능력·완료 기본값·진행단계·택배사)를 함께 준다. 취소 번호(CN…)도 같은 경로로 열리며 조회 전용 봉투(세그먼트 null · 택배사/청구 방식/환불 수단 빈 배열 · 정산/취소 가능 금액 null)를 받는다
3. 상태 쓰기 어휘는 유형별 adminAssignableValues() — requested/paid/withdrawn 직접 지정 불가 (환불은 approved/on_hold/rejected 만). 미수납 승인은 pay_on_approval 결제 요청 우회 / pay_on_request 422
4. 완료 전이(status=completed)는 completion 객체 필수 — 모달이 실행 전에 보여줄 값은 claims/completion-preview 가 SSoT (D26)
5. 금액 수정({claimType}/{id}/amounts)·환불 실행(refunds/{id}/execute)의 상한은 취소 가능 금액(D19) — 초과는 저장·실행 모두 422, 재실행은 409, 근거는 orders/{order}/cancellable-amount 가 같은 식으로 답한다
6. 관리자 [주문취소](POST /admin/orders/{order}/cancel)는 **환불신청서를 만든다** — 즉시 취소하지 않는다. auto_advance_refund 를 켜야 승인·환불완료까지 한 번에 간다
7. 송장은 **상품 행**마다 있다 — 「송장만 저장」 은 PATCH {claimType}/{id}/options/tracking(상태 불변), 운송장 단위 도착은 POST {claimType}/{id}/tracking/deliver. 헤더 송장 API(collection-tracking·redelivery-tracking)는 없앴다
8. 관리자 직권 접수 — POST /admin/orders/{order}/{exchanges|returns|cancel-refund} (claims.create). 게이트는 물리 게이트 하나, 신청 기간·신청 가능 상태 설정은 따르지 않는다
```

## 관리자 [주문취소]의 결과 계약

`POST /api/modules/sirsoft-ecommerce/admin/orders/{order}/cancel` 은 취소를 **즉시 확정하지 않는다**.
이 경로는 [관리자 직권 접수](#관리자-직권-접수-교환반품취소환불)의 취소·환불 분기로 위임된다 — 게이트도
물리 게이트(아직 보내지 않은 상품)이며 `order_settings.cancellable_statuses` 를 보지 않는다.
운영자 대리 접수(`refund_source_type=admin`)로 환불신청서를 만들고, 금액확인 → 승인 → 환불완료를
운영자가 하나씩 밟는 것이 기본 운영이다.

| 요청 필드 | 기본 | 동작 |
| --- | --- | --- |
| `auto_advance_refund` | `false` | 켜면 승인·환불완료까지 자동 전이한다. 끄면 환불신청서만 만들고 멈춘다 |

응답 `data.claim` 이 그 결과를 말한다.

| 키 | 뜻 |
| --- | --- |
| `branch` | `auto`(자동 전이) / `request`(접수에서 정지) |
| `claim_number` | 만들어진 신청서 번호 — 화면은 이 번호로 상세로 이동한다 |
| `cancelled` | 취소가 **확정**됐는지. 취소신청서는 환불이 집행된 순간에만 생기므로, 계좌 환불처럼 사람이 송금해야 하는 수단은 운영자가 [환불하기]를 누를 때까지 `false` 다 |

응답 `message` 도 같은 사실을 따른다 — `cancelled=true` 이면 `messages.orders.cancelled`(주문이
취소되었습니다), 신청서만 생겼으면 `messages.orders.cancel_refund_requested`(환불신청서가
접수되었습니다. 환불이 완료되면 주문이 취소됩니다)다. 예전에는 두 경우 모두 "취소되었습니다" 로 답해
운영자가 방금 만든 신청서를 보지 않았다.

신청 자격 위반(`OrderClaimException`)의 `422` 는 `message` 가 `messages.orders.cancel_failed`, 사유가
`errors.detail` 이다(사유 키+치환 파라미터로 다시 만든 문장).

> `cancel_pg` 파라미터는 없앴다. 끈 채로 카드 취소를 하면 PG 를 부르지 않고도 환불이 완료로
> 찍혀 **고객 카드는 그대로인데 장부만 환불완료**가 됐다. "PG 없이 장부만" 이 필요하면 환불수단을
> 계좌 환불로 바꿔 수동 처리한다.

## 관리자 직권 접수 (교환·반품·취소·환불)

운영자가 주문 상세에서 고객을 대신해 접수합니다(§3-11). 입구는 주문 상세 상품 표의 선택 바 하나이고,
종전 [주문취소](`POST /admin/orders/{order}/cancel`)는 [취소·환불 접수]로 흡수됐습니다 — 두 경로는 같은
서비스(`AdminClaimRequestService`)를 탑니다.

| 메서드 | URI | 라우트명 | 권한 |
| --- | --- | --- | --- |
| GET | /api/modules/sirsoft-ecommerce/admin/orders/{order}/claims/request-context | `api.modules.sirsoft-ecommerce.admin.orders.claims.request-context` | `claims.create` |
| POST | /api/modules/sirsoft-ecommerce/admin/orders/{order}/claims/preview | `api.modules.sirsoft-ecommerce.admin.orders.claims.preview` | `claims.create` |
| POST | /api/modules/sirsoft-ecommerce/admin/orders/{order}/exchanges | `api.modules.sirsoft-ecommerce.admin.orders.exchanges.store` | `claims.create` |
| POST | /api/modules/sirsoft-ecommerce/admin/orders/{order}/returns | `api.modules.sirsoft-ecommerce.admin.orders.returns.store` | `claims.create` |
| POST | /api/modules/sirsoft-ecommerce/admin/orders/{order}/cancel-refund | `api.modules.sirsoft-ecommerce.admin.orders.cancel-refund.store` | `claims.create` |

**게이트 — 물리 게이트 하나(D5).** 신청 기간(`claim.request_period_days`)·신청 가능 상태·취소 가능 상태
(`order_settings.cancellable_statuses`) 설정은 고객 축이라 따르지 않습니다. 주문 상품 상태로만 판정합니다.

| 유형 | 받는 주문 상품 상태 |
| --- | --- |
| 교환·반품 | `shipping` · `delivered` · `confirmed` |
| 취소·환불 | `pending_order` · `pending_payment` · `payment_complete` · `shipping_hold` · `preparing` · `shipping_ready` |

반대쪽 상태면 `422`(`claim_*_not_requestable`). 다른 신청서가 잡은 수량(수량 잠금)은 그대로 적용됩니다.

**교환·반품 본문**

| 파라미터 | 타입 | 필수 | 설명 |
| --- | --- | --- | --- |
| items[].order_option_id / items[].quantity | integer | 예 | 대상 주문 상품과 수량 |
| items[].new_product_option_id | integer | 아니오 | 교환 옵션 (교환만) |
| reason_code | string | 예 | 사유 — 판매자 귀책(고객 화면 비노출) 사유도 받는다 |
| reason_detail | string | 아니오 | 상세 사유 (max 1000) |
| charge_method | string | 아니오 | `pay_on_request` / `pay_on_approval` / `deduct_from_refund` / `free`(배송비 0, 청구 방식 없음 — D7) |
| claim_shipping_fee | numeric | 아니오 | 사유로 자동 계산한 배송비를 덮어쓴다 (min 0) |
| refund_priority · refund_bank | — | 아니오 | 고객 신청과 같다 |
| redelivery_address | object | 아니오 | 교환 재발송지 — 고객 신청과 같은 칸(해외 주문의 도시·주 `city`·`state` 포함) |
| approve | boolean | 아니오 | 「접수와 함께 승인」(기본 `true`, D6). 추가결제가 필요한 건은 승인 대신 결제대기로 간다 |

**응답 `201`**: `data.claim`(ClaimResource) · `data.claim_number` · `data.payment_requested` ·
`data.approval_skipped`(승인이 막혔으면 `{reason}` — 접수는 남는다). 신청서에는 `requested_by_admin` 이
남고 `requested_by` 는 비어 있습니다. 고객은 판매자 접수 건을 철회·수정할 수 없고(`claim_admin_requested_not_editable`),
접수 알림에 「판매자가 고객님을 대신해 접수했습니다」(`request_origin_notice`)가 붙습니다(D8). 접수 훅은
기존 `claim.{type}.requested` 에 세 번째 인자 `['source' => 'admin']` 이 실립니다.

**취소·환불 본문**은 종전 주문취소와 같습니다(`type` full/partial · `reason` · `items[].cancel_quantity` ·
`auto_advance_refund` · `refund_priority` · `refund_bank`). 결과는 `refund_source_type = admin` 인
환불신청서이고, 응답은 `data.branch` · `data.claim_number` · `data.cancelled` 입니다.

**접수 문맥**(`claims/request-context`)은 주문 상세 선택 바와 접수 창이 읽는 선택지입니다(DB 변경 없음).
응답 `data`: `order_id` · `gates`(`exchange`·`return`·`refund` → 받는 주문 상품 상태 목록 — 위 게이트 표와 같은 값,
화면은 고른 상품의 상태를 이 목록과 대조해 버튼을 켜고 끈다) · `reasons`(`exchange`·`return` → `{value, label,
fault_type}` 목록, 판매자 귀책 사유 포함) · `charge_methods`(`{value, label}` 목록 — 설정의 청구 방식 + `free`).
`claims.create` 권한이 없으면 `403` 이고, 화면은 이때 버튼 셋을 꺼 둔 채 권한 안내를 세웁니다.

**미리보기**(`claims/preview`)는 `type`(`exchange`/`return`/`refund`)과 위 본문으로 청구·환불 예정액을
계산합니다(DB 변경 없음). 사유는 입력 중일 수 있어 선택입니다.

## 인증·권한

전 엔드포인트 `auth:sanctum` + 관리자(admin) 미들웨어. 세부 권한:

| 권한 | 대상 |
| --- | --- |
| `sirsoft-ecommerce.claims.read` | 목록·상세 조회·취소 가능 금액 |
| `sirsoft-ecommerce.claims.create` | 관리자 직권 접수 (교환·반품·취소·환불 — 주문 상세 선택 바) |
| `sirsoft-ecommerce.claims.update-status` | 전이(단건·일괄·상품 단위)·송장·도착 처리·진행 방식·첨부·완료 미리보기·환불신청서 수동 접수·재고 복구·대리 철회·신청 내용 수정 |
| `sirsoft-ecommerce.claims.update-amounts` | 금액 수정 (D18) |
| `sirsoft-ecommerce.claims.execute-refund` | 환불 실행 ('환불하기') |

### 권한 스코프 — 주문 스코프를 물려받는다

`claims` 권한은 `orders` 와 같은 스코프 축(`resource_route_key = order` · `owner_key = user_id`)을
선언한다. 역할의 `scope_type` 이 `self`·`role` 이면 **그 신청서가 속한 주문**이 운영자의 스코프 안에
있을 때만 다룰 수 있다 — 주문을 볼 수 없는 운영자가 신청서로 같은 주문의 내용·환불 계좌를 보거나
환불을 실행하지 못하게 한다.

판정은 **그 라우트의 클레임 권한 범위와 운영자의 주문 조회(`sirsoft-ecommerce.orders.read`) 범위의
교집합**이다. 주문 조회를 `self` 로 묶은 운영자는 클레임 권한을 전체(null)로 두어도 자기 주문 조회 범위
밖 신청서를 아래 어느 경로로도 다루지 못한다. 주문 조회 권한을 **보유하지 않은** 운영자(클레임 전담
역할)는 클레임 권한 범위만으로 판정한다 — 보유하지 않은 권한은 범위 진술이 아니다.

| 경로 | 판정 지점 | 스코프 밖일 때 |
| --- | --- | --- |
| `GET /admin/claims` (목록·`counts`) | 저장소가 쿼리에 조건을 건다 | 행·건수에서 빠진다 |
| `/admin/{claimType}/{id}/…`, `/admin/claims/{claimNumber}(/logs)`, `/admin/refunds/{id}/execute` 등 단건 | 신청서를 찾은 뒤 **그 라우트의 권한 식별자**로 판정 | `403 auth.scope_denied` |
| `POST /admin/claims/bulk-status`, `POST /admin/claims/completion-preview` | 목록과 같은 조건으로 대상 전부를 센다 | 하나라도 밖이면 전량 `403` |
| `/admin/orders/{order}/claims`, `/admin/orders/{order}/cancellable-amount` | 권한 미들웨어가 바인딩된 주문으로 클레임 권한을, 컨트롤러가 주문 조회 범위를 판정 | `403 auth.scope_denied` |
| `/admin/orders/{order}/claims/request-context`, `…/claims/preview`, `…/exchanges`, `…/returns`, `…/cancel-refund` (직권 접수) | 위와 같다(`claims.create` + 주문 조회 범위) | `403 auth.scope_denied` |

클레임 권한과 주문 조회 모두 범위가 전체(null)인 역할에는 아무 조건도 붙지 않는다.

### 500 응답

관리자 클레임 엔드포인트의 `500` 은 `message` 가 `messages.claims.operation_failed` 이고 원인 요약이
`errors.detail` 에 실린다 — 운영자가 서버 로그 없이도 조치 방향을 알 수 있게 한다. 회원·비회원 경로의
`500` 에는 이 값이 없다.

## 엔드포인트 목록

경로를 누르면 [claims.md](claims.md) 의 그 절로 갑니다. `{claimType}` 은 `exchanges` / `returns` / `refunds` 중 하나입니다 (표기된 예외 제외).

| 메서드 | URI | 라우트명 |
| --- | --- | --- |
| GET | [/api/modules/sirsoft-ecommerce/admin/claims](claims.md#get-apimodulessirsoft-ecommerceadminclaims) | `api.modules.sirsoft-ecommerce.admin.claims.index` |
| POST | [/api/modules/sirsoft-ecommerce/admin/claims/bulk-status](claims.md#post-apimodulessirsoft-ecommerceadminclaimsbulk-status) | `api.modules.sirsoft-ecommerce.admin.claims.bulk-status` |
| GET | [/api/modules/sirsoft-ecommerce/admin/claims/{claimNumber}](claims.md#get-apimodulessirsoft-ecommerceadminclaimsclaimnumber) | `api.modules.sirsoft-ecommerce.admin.claims.show-by-number` |
| GET | [/api/modules/sirsoft-ecommerce/admin/claims/{claimNumber}/logs](claims.md#get-apimodulessirsoft-ecommerceadminclaimsclaimnumberlogs) | `api.modules.sirsoft-ecommerce.admin.claims.logs` |
| GET | [/api/modules/sirsoft-ecommerce/admin/{claimType}/{id}](claims.md#get-apimodulessirsoft-ecommerceadminclaimtypeid) | `api.modules.sirsoft-ecommerce.admin.claims.show` |
| PATCH | [/api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/status](claims.md#patch-apimodulessirsoft-ecommerceadminclaimtypeidstatus) | `api.modules.sirsoft-ecommerce.admin.claims.status` |
| POST | [/api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/images](claims.md#post-apimodulessirsoft-ecommerceadminclaimtypeidimages) | `api.modules.sirsoft-ecommerce.admin.claims.images.store` |
| DELETE | [/api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/images](claims.md#delete-apimodulessirsoft-ecommerceadminclaimtypeidimages) | `api.modules.sirsoft-ecommerce.admin.claims.images.clear` |
| DELETE | [/api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/images/{image}](claims.md#delete-apimodulessirsoft-ecommerceadminclaimtypeidimagesimage) | `api.modules.sirsoft-ecommerce.admin.claims.images.destroy` |
| PATCH | [/api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/options/bulk-status](claims.md#patch-apimodulessirsoft-ecommerceadminclaimtypeidoptionsbulk-status) | `api.modules.sirsoft-ecommerce.admin.claims.options.bulk-status` (교환·반품·환불) |
| PATCH | [/api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/options/tracking](claims.md#patch-apimodulessirsoft-ecommerceadminclaimtypeidoptionstracking) | `api.modules.sirsoft-ecommerce.admin.claims.options.tracking` (교환·반품만) |
| POST | [/api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/tracking/deliver](claims.md#post-apimodulessirsoft-ecommerceadminclaimtypeidtrackingdeliver) | `api.modules.sirsoft-ecommerce.admin.claims.tracking.deliver` (교환·반품만) |
| PUT | [/api/modules/sirsoft-ecommerce/admin/exchanges/{id}/exchange-mode](claims.md#put-apimodulessirsoft-ecommerceadminexchangesidexchange-mode) | `api.modules.sirsoft-ecommerce.admin.claims.exchange-mode` (교환만) |
| POST | [/api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/items/restore-stock](claims.md#post-apimodulessirsoft-ecommerceadminclaimtypeiditemsrestore-stock) | `api.modules.sirsoft-ecommerce.admin.claims.items.restore-stock` (교환·반품만) |
| POST | [/api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/withdraw](claims.md#post-apimodulessirsoft-ecommerceadminclaimtypeidwithdraw) | `api.modules.sirsoft-ecommerce.admin.claims.withdraw` |
| PATCH | [/api/modules/sirsoft-ecommerce/admin/{claimType}/{id}](claims.md#patch-apimodulessirsoft-ecommerceadminclaimtypeid) | `api.modules.sirsoft-ecommerce.admin.claims.update` |
| PUT | [/api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/amounts](claims.md#put-apimodulessirsoft-ecommerceadminclaimtypeidamounts) | `api.modules.sirsoft-ecommerce.admin.claims.amounts` |
| POST | [/api/modules/sirsoft-ecommerce/admin/claims/completion-preview](claims.md#post-apimodulessirsoft-ecommerceadminclaimscompletion-preview) | `api.modules.sirsoft-ecommerce.admin.claims.completion-preview` (교환·반품만) |
| POST | [/api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/refund-request](claims.md#post-apimodulessirsoft-ecommerceadminclaimtypeidrefund-request) | `api.modules.sirsoft-ecommerce.admin.claims.refund-request` (교환·반품만) |
| POST | [/api/modules/sirsoft-ecommerce/admin/refunds/{id}/execute](claims.md#post-apimodulessirsoft-ecommerceadminrefundsidexecute) | `api.modules.sirsoft-ecommerce.admin.claims.refunds.execute` (환불만) |
| POST | [/api/modules/sirsoft-ecommerce/admin/claim-payments/{paymentNumber}/resolve-refund-result](claims.md#post-apimodulessirsoft-ecommerceadminclaim-paymentspaymentnumberresolve-refund-result) | `api.modules.sirsoft-ecommerce.admin.claims.claim-payments.resolve-refund-result` (추가결제 환급 결과 불명 처리, 1.4.3) |
| GET | [/api/modules/sirsoft-ecommerce/admin/orders/{order}/cancellable-amount](claims.md#get-apimodulessirsoft-ecommerceadminordersordercancellable-amount) | `api.modules.sirsoft-ecommerce.admin.claims.cancellable-amount` |
| GET | [/api/modules/sirsoft-ecommerce/admin/orders/{order}/claims](claims.md#get-apimodulessirsoft-ecommerceadminordersorderclaims) | `api.modules.sirsoft-ecommerce.admin.claims.order-claims` |

오류 응답의 두 형태(요청 검증 422 는 `errors` 동반 / 도메인 거절 422 는 `message` 만)는
[claims.md](claims.md#오류-응답의-두-형태-422) 와 같은 계약입니다.
