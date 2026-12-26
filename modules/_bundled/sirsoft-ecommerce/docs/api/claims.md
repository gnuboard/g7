# Claims API 레퍼런스

> **소유**: 모듈 `sirsoft-ecommerce` · **생성**: `php artisan api:docgen` (실측 기반).
> 이 문서는 회원의 클레임(교환/반품/취소·환불) 신청내역 엔드포인트와, 클레임 응답 리소스의 공통 필드 표를 다룹니다.
> 주문 단위 신청 경로(`user/orders/{id}/…`)는 [orders.md](orders.md#클레임-신청-주문-단위), 비회원 경로는 [guest.md](guest.md), 추가결제는 [claim-payments.md](claim-payments.md), 첨부 서빙은 [claim-image.md](claim-image.md), 관리자 경로는 [admin-claims.md](admin-claims.md) 를 보세요.

## TL;DR (5초 요약)

```text
1. 클레임 4종(교환 exchange / 반품 return / 환불신청 refund / 취소 cancel)은 한 응답 형태(ClaimResource)로 통일되고 claim_type 으로 구분한다
2. 신청내역 목록은 유형 서브탭 단위 페이지네이션 — type 파라미터 하나로 한 유형만 받는다 (기본 exchange)
3. 상세·수정·철회는 claim_number 로 찾고, 남의 신청서는 존재 여부를 드러내지 않고 404
4. 수정(PATCH)은 승인 전(is_editable)에만 — 사유·상세·청구 방식·첨부·재발송지·환불 계좌. 배송비가 바뀌면 차액 결제 건을 새로 만들거나 초과분을 환급한다
5. 철회는 대기 중인 결제 건을 닫고 이미 낸 추가결제를 환급한다
6. 취소·환불 접수는 **언제나 환불신청서를 만든다** — 응답의 `branch` 는 그 신청서를 어떻게 전이시킬지만 말한다 (`auto` 자동 완료 / `request` 접수에서 정지)
```

## 취소·환불 접수의 결과 계약 (`branch`)

접수 응답(`POST .../orders/{orderNumber}/refund-requests`, 비회원 동일)은 `data.branch` 를 함께 싣는다.
값은 **두 가지뿐이고, 둘 다 환불신청서를 만든다** — 다른 것은 전이 방식뿐이다.

| `branch` | 뜻 | 접수 직후 상태 |
| --- | --- | --- |
| `auto` | 승인·환불완료까지 자동 전이 | 결제수단이 **환불 자동 승인 목록**에 있으면 `completed`, 목록 밖이면 `requested` 에서 정지 |
| `request` | 접수에서 멈춘다 | `requested` (자동승인 설정 대상이고 결제수단이 목록에 있으면 `approved`) |

`branch` 는 **어느 입구로 들어왔는가**(상품 상태)를 말하고, 접수 직후 상태는 **돈이 사람 손
없이 돌아가는가**(결제수단)가 정한다. 둘은 다른 축이라 무통장 결제완료 주문은 `branch=auto`
이면서 `requested` 로 접수된다 — 화면은 `branch` 로 안내 문구를, 상태로 진행 단계를 그린다.

자동 승인 목록은 `claim.auto_approve_refund_payment_methods` 설정이며 기본값은
`card · point · free` 다. 무통장입금·가상계좌·계좌이체·휴대폰·예치금처럼 **사람이 송금해야
끝나는 수단**은 목록 밖이라 결제완료 상품이라도 `requested` 에서 멈추고, 운영자가 승인한 뒤
[환불하기]로 송금을 마친다. 자동 전이가 없으므로 그 건의 고객 알림은 `refund_requested`
1통이 정상이다(자동 전이 건은 마지막 상태에서 1통).

### 접수 시 환불 계좌 요건

**돈이 계좌로 돌아가는 주문은 `refund_bank` 없이 접수되지 않는다** — 무통장입금처럼 사람이
송금하는 수단과 입금이 끝난 가상계좌 둘 다다. 취소·환불뿐 아니라 **반품 신청**과 **돌려줄 차액이 있는
교환 신청**(저가 교환 — 미리보기의 `refund_product_amount > 0`)도 같은 게이트를 지나고, 승인 전 **수정**
(`PATCH …/claims/{claimNumber}`)도 신청서에 계좌가 남지 않게 되면 같은 이유로 거절한다. 같은 가격·
고가 교환은 돌려줄 돈이 없어 계좌를 묻지 않는다. 비면 `422` 이고 오류 키는 `refund_bank`,
문구는 가상계좌면 `validation.order.refund_bank_required_for_vbank`, 그 밖(무통장 등 사람이 송금하는
수단, PG 플러그인이 빠져 계좌 환불로 떨어진 결제 포함)이면
`validation.order.refund_bank_required_for_manual_transfer` 다(관리자 [주문취소]와 같은 두 벌).

**등록 계좌 프리필은 가린 모양이다.** `claimable-options` 의 `refund_account.prefill` 은 주문 시점 등록
계좌를 `account_number` 뒤 4자리·`holder` 첫 글자만 남기고 가려 싣는다(`masked: true`) — 이 응답은 비회원
조회 토큰을 가진 누구에게나 나가므로 원문을 싣지 않는다. 화면이 그 값을 손대지 않고 제출하면
(`refund_bank` 세 값이 가린 모양과 정확히 같으면) 서버가 등록 계좌 원문으로 되돌려 저장한다. 한 칸이라도
고치면 제출값을 그대로 쓰되, 그 제출값의 계좌번호·예금주에 가린 글자(`*`)가 남아 있으면(예금주만 바꿨거나
가린 계좌번호에 덧붙인 경우) `422 refund_bank`(`validation.claims.refund_bank.masked`)로 거절한다 — 별표째
저장되지 않게 한다. 승인 전 수정은 그 신청서에 적힌 계좌를 가린 모양 그대로 되돌려 보내는 것도 "바꾸지 않음" 으로 받는다.
세 칸 중 일부만 채우면 `validation.claims.refund_bank.incomplete` 로 거절된다. 주문 시점에 등록해 둔 계좌
(`order_payments.refund_bank_code`)가 있으면 그것으로 충분해 요청에 다시 싣지 않아도 된다.

판정은 `claimable-options` 응답의 `refund_account.required` 와 **같은 술어**
(`OrderRefundRequestService::refundsToBankAccount()` AND `hasCashToReturn()`)다. 화면은 그 값으로 계좌 칸을 세우므로,
칸이 선 주문은 반드시 이 게이트를 지나고 칸이 없는 주문은 이 게이트에 걸리지 않는다.

**돌려줄 현금이 없는 주문(마일리지로 전액 결제)은 계좌를 묻지 않는다.** 결제수단이 무통장·가상계좌라도
`refund_account.required = false` 이고, 환불신청서는 「마일리지로 환불」(`points`)로 기록되며, 계좌 송금이
없으므로 결제수단 자동승인 게이트를 거치지 않는다(`refund_auto_approved = true` — 즉시 취소 대상 상품이면
접수와 함께 완료되고 쓴 마일리지가 돌아온다). 현금과 마일리지를 함께 쓴 주문은 종전과 같다.

막지 않으면 계좌가 빈 채로 승인·[환불하기]까지 지나 **돈은 나가지 않았는데 장부만
`completed`** 로 닫힌다(2026-09-22 실측).

**돈이 수납된 주문은 예외 없이 환불신청서를 거친다.** 환불할 돈이 없는 주문(미결제·0원)만
환불신청서 없이 취소신청서가 즉시 생기고, 그때는 `data.claim` 이 취소신청서(`CN…`)다.

**취소신청서는 환불이 집행된 순간에만 생긴다.** 사람이 송금해야 하는 수단은 운영자가
[환불하기]를 누를 때까지 취소신청서가 없다 — 취소가 안 된 것이 아니라 환불신청서 단계에 있는
것이며, 진행 상황은 그 신청서가 말한다.

> 구 값 `cancel`/`refund` 는 더 쓰지 않는다. `cancel` 은 "환불신청서 없이 즉시 취소" 를 뜻했고
> 그 경로 자체가 사라졌다 — 지금의 `auto` 는 **신청서를 만들되 자동으로 전이시킨다**는 뜻이다.

## 오류 응답의 두 형태 (422)

클레임 경로의 422 는 **두 층**에서 나오고 본문 형태가 다르다. 화면은 두 형태를 모두 다뤄야 한다.

| 층 | 언제 | 본문 | 화면 처리 |
| --- | --- | --- | --- |
| 요청 형태 검증 | 필수 누락·타입·길이·허용 목록 위반 | `{"success":false,"message":"<첫 오류 문장>","errors":{"필드":["메시지"]}}` | `errors` 로 필드 인라인 표시 |
| 도메인 규칙 | 수량 초과·수량 잠금·사유 사용 불가·첨부 자격·수정 불가·결제 상태 | `{"success":false,"message":"<안내 문장>"}` — **`errors` 없음** | `message` 를 폼 상단/토스트로 표시 |

`message` 는 두 층 모두 사용자에게 그대로 보여도 되는 문장이다. 필드 정보는 `errors` 에만 있으므로,
`errors` 가 없다고 해서 실패를 삼키면 안 된다(도메인 거절이 조용히 사라진다).

요청 형태 검증 문구는 필드를 **키가 아니라 화면의 칸 이름**으로 가리킨다 — 예: `redelivery_address.recipient_name`
이 50자를 넘으면 「받는 분 필드는 50자를 초과하면 안 됩니다」다(`errors` 의 키는 그대로 필드 키). 클레임 요청마다
`attributes()` 가 규칙 키(목록 항목은 `items.*.quantity` 같은 와일드카드)에 라벨을 주고, 문구는 언어 파일
`validation.request_attributes` 에 있다. 주문 목록의 클레임 필터·배송정책의 반품·교환 배송비·주문서의 배송지 저장
요청도 같은 그룹을 쓰고, 환경설정 클레임 정책은 설정 화면 라벨과 같은 문구(`validation.claim_settings_attributes`)를 쓴다.
관리자 직권 접수(미리보기·교환·반품)와 상태 변경(단건·일괄·상품 단위)은 규칙 일부를 트레이트에서 받는다 — 그 키의 라벨은
트레이트의 `adminClaimAttributes()`·`completionAttributes()`·`transitionTrackingAttributes()` 가 주고 요청의
`attributes()` 가 합친다.

404 와 500 도 같은 봉투(`success`/`message`)를 쓰며 `errors` 는 없다. 500 의 `message` 는 항상 고정
문구이고 예외 원문·PG 원문은 담기지 않는다(원문은 서버 로그에만 남는다).

즉시 취소 분기(`auto`)는 「결제 취소」 본인인증 정책(`sirsoft-ecommerce.payment.cancel`)이 켜져 있고 인증 전이면 `428`(`identity_verification_required`)이고 신청서도 남지 않는다. 비회원은 주문자 이메일로 인증한다. 관리자 [주문취소]의 「환불까지 한 번에」(`auto_advance_refund`)도 같다. 심사 분기(`request`)는 막지 않는다.

취소·환불 신청(`refund-requests`)이 자동 전이 중 거절되면 `422` 다. 사유 키가 있는 거절(수량 잠금·상태
자격 등)은 그 사유 문장이 `message` 이고, PG 가 환불을 거절한 경우는 `exceptions.order_cancel_failed`
고정 문구다 — **PG 가 돌려준 원문(가맹점 설정·내부 코드)은 `errors.detail` 에도 싣지 않는다.** 회원·비회원
주문 취소(`…/cancel`)도 같은 규칙이다. PG 원문은 서버 로그와 관리자 경로의 `errors.detail` 에만 있다.

## 엔드포인트 목록

관리자 클레임 경로(`api.modules.sirsoft-ecommerce.admin.claims.*`)도 이 문서가 정본입니다 — 경로별 파라미터·응답·오류와 흐름·상태 전이 설명이 각 절에 함께 있습니다. 여러 경로에 걸친 관리자 계약(주문취소 결과, 직권 접수, 권한 스코프, 500 응답)은 [admin-claims.md](admin-claims.md) 에 있습니다. `{claimType}` 은 `exchanges` / `returns` / `refunds` 중 하나입니다.

| 메서드 | URI | 라우트명 |
| --- | --- | --- |
| GET | /api/modules/sirsoft-ecommerce/user/claims | `api.modules.sirsoft-ecommerce.user.claims.index` |
| GET | /api/modules/sirsoft-ecommerce/user/claims/{claimNumber} | `api.modules.sirsoft-ecommerce.user.claims.show` |
| PATCH | /api/modules/sirsoft-ecommerce/user/claims/{claimNumber} | `api.modules.sirsoft-ecommerce.user.claims.update` |
| POST | /api/modules/sirsoft-ecommerce/user/claims/{claimNumber}/withdraw | `api.modules.sirsoft-ecommerce.user.claims.withdraw` |
| DELETE | /api/modules/sirsoft-ecommerce/user/claims/images/{image} | `api.modules.sirsoft-ecommerce.user.claims.images.destroy` |
| GET | /api/modules/sirsoft-ecommerce/admin/claims | `api.modules.sirsoft-ecommerce.admin.claims.index` |
| POST | /api/modules/sirsoft-ecommerce/admin/claims/bulk-status | `api.modules.sirsoft-ecommerce.admin.claims.bulk-status` |
| POST | /api/modules/sirsoft-ecommerce/admin/claims/completion-preview | `api.modules.sirsoft-ecommerce.admin.claims.completion-preview` |
| GET | /api/modules/sirsoft-ecommerce/admin/claims/{claimNumber} | `api.modules.sirsoft-ecommerce.admin.claims.show-by-number` |
| GET | /api/modules/sirsoft-ecommerce/admin/claims/{claimNumber}/logs | `api.modules.sirsoft-ecommerce.admin.claims.logs` |
| PUT | /api/modules/sirsoft-ecommerce/admin/exchanges/{id}/exchange-mode | `api.modules.sirsoft-ecommerce.admin.claims.exchange-mode` |
| GET | /api/modules/sirsoft-ecommerce/admin/orders/{order}/cancellable-amount | `api.modules.sirsoft-ecommerce.admin.claims.cancellable-amount` |
| GET | /api/modules/sirsoft-ecommerce/admin/orders/{order}/claims | `api.modules.sirsoft-ecommerce.admin.claims.order-claims` |
| POST | /api/modules/sirsoft-ecommerce/admin/refunds/{id}/execute | `api.modules.sirsoft-ecommerce.admin.claims.refunds.execute` |
| GET | /api/modules/sirsoft-ecommerce/admin/{claimType}/{id} | `api.modules.sirsoft-ecommerce.admin.claims.show` |
| PATCH | /api/modules/sirsoft-ecommerce/admin/{claimType}/{id} | `api.modules.sirsoft-ecommerce.admin.claims.update` |
| PUT | /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/amounts | `api.modules.sirsoft-ecommerce.admin.claims.amounts` |
| DELETE | /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/images | `api.modules.sirsoft-ecommerce.admin.claims.images.clear` |
| POST | /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/images | `api.modules.sirsoft-ecommerce.admin.claims.images.store` |
| DELETE | /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/images/{image} | `api.modules.sirsoft-ecommerce.admin.claims.images.destroy` |
| POST | /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/items/restore-stock | `api.modules.sirsoft-ecommerce.admin.claims.items.restore-stock` |
| PATCH | /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/options/bulk-status | `api.modules.sirsoft-ecommerce.admin.claims.options.bulk-status` |
| PATCH | /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/options/tracking | `api.modules.sirsoft-ecommerce.admin.claims.options.tracking` |
| POST | /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/refund-request | `api.modules.sirsoft-ecommerce.admin.claims.refund-request` |
| PATCH | /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/status | `api.modules.sirsoft-ecommerce.admin.claims.status` |
| POST | /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/tracking/deliver | `api.modules.sirsoft-ecommerce.admin.claims.tracking.deliver` |
| POST | /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/withdraw | `api.modules.sirsoft-ecommerce.admin.claims.withdraw` |

---

## 공통 리소스

<a id="claim-resource"></a>

### ClaimResource (신청서)

교환·반품·환불신청·취소 4종을 같은 형태로 내보냅니다. 공통 필드 뒤에 유형별 블록이 붙고, 상세 응답의 교환·반품에는 결제 블록이 더 붙습니다.

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `31` | 신청서 기본 키 |
| claim_number | string | `RT20260823-1402331875` | 클레임 번호 (교환 `EX…`, 반품 `RT…`, 환불신청 `RF…`, 취소 `CN…`) |
| claim_type | string | `return` | 클레임 유형 (`exchange`, `return`, `refund`, `cancel`) |
| claim_type_label | string | `반품` | 유형 라벨 |
| order_id | integer | `120` | 주문 ID |
| order_number | string\|null | `20260823-1130558472` | 주문번호 (`order` 관계 로드 시) |
| status | string | `requested` | 유형별 상태 값 (교환 `ExchangeStatusEnum`, 반품 `ReturnStatusEnum`, 환불신청 `RefundStatusEnum`, 취소 `CancelStatusEnum`) |
| status_label | string\|null | `반품신청` | 상태 라벨 (유형 접두가 붙는다 — 교환 `교환신청`, 반품 `반품신청`, 환불 `환불신청`) |
| status_variant | string\|null | `info` | 상태 뱃지 variant |
| status_icon | string\|null | `status-pickup` | 상태를 상징하는 **아이콘 의미 토큰** (아이콘 라이브러리 중립 — 어휘는 [관리자 번호 상세](#get-apimodulessirsoft-ecommerceadminclaimsclaimnumber) "아이콘 의미 토큰 어휘" 참조). 상태 Enum 의 `icon()` 단일 출처이며, 토큰을 실제 글리프로 바꾸는 표는 템플릿의 Icon 컴포넌트가 가진다. 상태 뱃지와 진행단계 스텝퍼가 같은 그림을 그린다 |
| is_final | boolean | `false` | 종결 상태인지 (철회·반려·완료) |
| is_withdrawable | boolean | `true` | 구매자가 철회할 수 있는지 — 승인 전 **이고** 출처가 고객 신청(`refund_source_type=direct`)일 때만 `true`. 반품·교환에서 이어진 환불과 운영자가 대리 접수한 건(`admin`)은 `false` 다: 서버가 그 조작을 거절하므로 버튼만 서면 누를 때마다 422 가 된다 |
| is_editable | boolean | `true` | 구매자가 수정할 수 있는지 — 철회 가능 경계와 같고(출처 축 포함), 취소(`cancel`)는 항상 `false` |
| reason_code | string\|null | `changed_mind` | 사유 코드 (취소는 `cancel_reason_type`) |
| reason_label | string\|null | `단순 변심` | 사유 라벨 |
| reason_detail | string\|null | `사이즈가 작아요` | 사유 상세 (취소는 `cancel_reason`) |
| fault_type | string\|null | `customer` | 귀책 구분 (`customer`, `seller`, `carrier`) |
| fault_type_label | string\|null | `고객 귀책` | 귀책 라벨 |
| reject_reason | string\|null | `null` | 반려 사유 |
| requested_by | integer\|null | `7` | 신청 회원 ID (비회원 신청은 `null`) |
| is_guest_request | boolean | `false` | 비회원 신청인지 |
| refund_priority | string\|null | `pg_first` | 접수 때 고른 환불 우선순위(`pg_first` / `points_first`) — 교환·반품·환불신청서의 `refund_priority` 컬럼 저장값이다(고르지 않았으면 접수 계산에 쓴 `pg_first`). 수정 화면이 이 값을 그대로 세운다. 컬럼 도입 전 신청서·취소신청서는 `null` 이며 화면은 종전 추측으로 떨어진다 |
| requester_user_uuid | string\|null | `9b1c…` | (관리자 확장 필드) 신청자 링크의 대상 — **주문의 주인** 회원 uuid. 관리자 회원 화면은 uuid 로 연다(`requester_user_id` 는 숫자 id 라 링크에 쓰면 404). 비회원 주문은 `null` |
| currency_code | string\|null | `KRW` | 금액 통화 (주문 통화 스냅샷의 기본 통화) |
| items | array | — | 신청 상품 행 ([ClaimItemResource](#claim-item-resource)) |
| images | array | — | 첨부 이미지 ([ClaimImageResource](#claim-image-resource), 취소는 항상 빈 배열) |
| requested_at | string\|null | `2026-08-23T13:40:11+09:00` | 신청 일시 (ISO 8601) |
| requested_at_formatted | string\|null | `2026-08-23 13:40` | 신청 일시 (사용자 타임존 표기) |
| approved_at_formatted | string\|null | `null` | 승인 일시 |
| rejected_at_formatted | string\|null | `null` | 반려 일시 |
| withdrawn_at_formatted | string\|null | `null` | 철회 일시 |
| completed_at_formatted | string\|null | `null` | 완료(환불·취소) 일시 |

**교환·반품 공통 블록** (`claim_type` = `exchange` / `return`)

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| charge_method | string\|null | `pay_on_request` | 배송비 청구 방식 (`deduct_from_refund`, `pay_on_request`, `pay_on_approval` — 환경설정 `claim.allowed_charge_methods`). 청구액이 0 이면 `null` |
| charge_method_label | string\|null | `신청 시 결제` | 청구 방식 라벨 |
| shipping_fee_mode | string\|null | `fixed` | 배송비 산정 모드 (`fixed` 고정액, `original_policy` 원 배송정책 재계산) |
| claim_shipping_fee | number | `3000` | 클레임 배송비 (반품 편도 / 교환 왕복) |
| claim_shipping_fee_formatted | string | `3,000원` | 클레임 배송비 표기 |
| mc_claim_shipping_fee | object | `{"KRW":{"amount":3000,"formatted":"3,000원"}}` | 배송비 다중 통화 스냅샷 (값이 없으면 `null` 이 아니라 빈 객체 `{}` — 모든 `mc_*` 가 같다) |
| shipping_fee_snapshot | object\|null | — | 배송비 산정 근거 스냅샷 (`ClaimShippingFee`) |
| total_charge_amount | number | `3000` | 사용자에게 청구하는 총액 (배송비 + 교환 옵션 차액 중 양수) |
| total_charge_amount_formatted | string | `3,000원` | 총 청구액 표기 |
| mc_total_charge_amount | object | — | 총 청구액 다중 통화 스냅샷 |
| requires_additional_payment | boolean | `true` | 추가결제가 필요한 건인지 (청구액 > 0 이고 청구 방식이 결제형) |
| return_address_snapshot | object\|null | — | 회수지(반송지) 대표값 스냅샷 (첫 상품의 정책). 상품마다 정책이 다르면 `return_addresses` 가 주소별로 묶어 준다(S4) |
| return_addresses | array | `[{"address_snapshot":{…},"claim_item_ids":[44,45]}]` | 상품 행 회수지의 고유값 목록 — 회수지가 둘 이상이면 화면이 주소별로 나눠 안내한다 |
| collection_completed_at_formatted | string\|null | `null` | **신청서 전체**의 회수 완료 일시 — 헤더가 회수도착에 도달했거나 완료될 때만 찍힌다(S2). 상품별 도착은 행 `collected_at_formatted` |
| is_admin_requested | boolean | `false` | 판매자가 고객을 대신해 접수한 신청인지(D8). `true` 면 구매자 수정·철회가 서지 않는다 (`request_source` 도 `admin`) |
| tracking_summary | object | `{"collection":{"first":"CJ-1","count":2},…}` | (목록) 방향별 서로 다른 운송장 수와 첫 번호 |
| tracking_groups | object\|null | — | (상세) 방향별 운송장 묶음 — [관리자 번호 상세](#get-apimodulessirsoft-ecommerceadminclaimsclaimnumber) 봉투의 `tracking_groups` 와 같은 형태. 구매자 응답은 관리자 전용 필드(`can_deliver`·`blocked_reason`)가 빠진다 |
| refund_bank_code | string\|null | `004` | 구매자가 이 신청서에 적어 낸 환불 계좌 은행 코드. 계좌 이체로 환불되는 주문에서만 실린다 (교환은 저가 옵션 교환으로 차액이 돌아올 때) |
| refund_bank_name | string\|null | `국민은행` | 그 은행 코드의 이름. 운영자가 주문설정에 등록한 목록에서 서버가 해석한다 — 화면이 그 코드표를 읽으려면 설정 데이터소스가 필요한데 그 게이트는 클레임 화면의 라우트 권한보다 좁다 |
| refund_bank_account | string\|null | `*******7890` | 환불 계좌번호. 열람자가 관리자 권한 `sirsoft-ecommerce.orders.read`·`claims.read`·`claims.update-status`·`claims.update-amounts`·`claims.execute-refund` 중 하나도 없으면 뒤 4자리만 남는다 (회원 본인 응답도 마스킹) |
| refund_bank_holder | string\|null | `홍*` | 환불 계좌 예금주. 같은 게이트로 마스킹된다 |

**교환 전용 블록** (`claim_type` = `exchange`)

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| additional_product_amount | number | `0` | 옵션 변경으로 추가되는 상품 금액 (차액 합 중 양수) |
| additional_product_amount_formatted | string | `0원` | 추가 상품 금액 표기 |
| refund_product_amount | number | `0` | 옵션 변경으로 돌려줄 상품 금액 (차액 합 중 음수) |
| refund_product_amount_formatted | string | `0원` | 환불 상품 금액 표기 |
| mc_additional_product_amount | object\|null | `{"KRW":3000,"USD":2.25}` | 추가 상품 금액의 보조 통화 맵. 신청 상품 행에 박제된 차액(`mc_price_difference`)을 부호별로 갈라 **서버가 합산**한 값이다 — 화면이 통화별 금액을 직접 더하면 그 규칙이 화면마다 갈리고 환율을 다시 보게 된다. 신청 상품 관계가 로드되지 않은 응답에서는 근거가 없어 `null` 이며 화면은 그 줄을 세우지 않는다 |
| mc_refund_product_amount | object\|null | `{"KRW":1000,"USD":0.75}` | 환불 상품 금액의 보조 통화 맵. 기준 통화 줄이 `−` 를 앞에 붙여 그리므로 **절대값**으로 낸다 |
| redelivery_address_snapshot | object\|null | — | 재발송지 스냅샷 (`recipient_name`, `phone`, `zipcode`, `address1`, `address2`, `city`, `state`, `country_code`, `changed_by_user`). 해외 주문은 국내 칸이 비어 있어 `zipcode`·`address1`·`address2` 를 해외 우편번호·거리 주소 두 줄로 채우고 도시·주를 `city`·`state` 에 담는다(국내 주문은 두 칸 `null`). 두 칸이 생기기 전에 저장된 스냅샷에는 키가 없다 |
| redelivered_at_formatted | string\|null | `null` | **신청서 전체**의 재발송 완료 일시 (S2 — 상품별은 행 `redelivered_at_formatted`) |
| exchange_mode / exchange_mode_label / is_advance_exchange | string / string / boolean | `advance` / `선교환` / `true` | 진행 방식 — 선교환은 새 물건을 먼저 보내고 헌 물건을 나중에 회수한다 |
| collection_due_at_formatted | string\|null | `2026-10-09` | 선교환 헌 물건 반송 기한 (발송이 시작되면 잡힌다) |
| is_collection_overdue / collection_overdue_days | boolean / integer | `false` / `0` | 반송 기한 경과 여부·경과 일수 |

> 송장 필드(`collection_*`·`redelivery_*`)는 헤더에서 **상품 행**([ClaimItemResource](#claim-item-resource))으로 옮겼습니다 —
> 한 신청서 안에서 상품마다 다른 택배로 오갈 수 있습니다.

**환불신청 전용 블록** (`claim_type` = `refund`)

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| refund_source_type | string\|null | `direct` | 환불 발생 출처 — `direct` 고객 신청 / `admin` 운영자 대리 접수 / `return`·`exchange` 반품·교환 발 / `cancel` **구형 취소 파이프라인이 남긴 과거 행**(새로 만들지 않는다). `direct` 만 구매자가 수정·철회할 수 있다 |
| refund_method | string\|null | `pg` | 환불 수단 (`pg`, `bank`, `points`) |
| refund_method_label | string\|null | `PG사 환불` | 환불 수단 라벨 |
| refund_amount | number | `29000` | PG 환불 금액 |
| refund_amount_formatted | string | `29,000원` | PG 환불 금액 표기 |
| refund_points_amount | number | `0` | 마일리지 환불 금액 |
| refund_points_amount_formatted | string | `0원` | 사용 마일리지 반환 표기 |
| points_not_deducted | boolean | `false` | 주문의 사용 마일리지가 회원 잔액에서 차감되지 않아 마일리지 몫을 0 으로 낸 것인지 — 참이면 `refund_points_amount` 는 0 이고 화면은 「0 (차감되지 않은 마일리지)」로 이유를 보인다 |
| refund_mileage_credit_amount | number | `0` | 「마일리지로 환불」로 완료돼 회원 마일리지로 지급된 현금 환불액 (완료 전·다른 수단이면 0) |
| refund_mileage_credit_amount_formatted | string | `0원` | `refund_mileage_credit_amount` 표기 |
| exchange_difference_refund_total | number | `5000` | 교환으로 받은 상품의 환불이면 그 교환 때 낸 상위 옵션 차액 중 이 환불이 돌려주는 몫의 합계(카드·마일리지 합, 없으면 0) |
| exchange_difference_refund_total_formatted | string | `5,000원` | `exchange_difference_refund_total` 표기 |
| exchange_difference_refunds_formatted | string\|null | `5,000원 (신용카드)` | 합계와 낸 수단 표기. 수단이 둘이면 `5,000원 (신용카드 3,000원 · 마일리지 2,000원)`. 상세에서만 채우고 목록·차액 없음은 `null` |
| pg_settled_pending_ledger | boolean | `false` | PG 승인 뒤 장부 반영이 실패해 표식만 남은 승인 신청서인지 — 참이면 [환불하기]가 PG 를 부르지 않고 장부만 확정한다 |
| pg_result_unknown | boolean | `false` | PG 가 환불 결과를 알려 주지 않아 롤백된 승인 신청서인지(결과 불명 표식, 1.4.3) — 참이면 실행에 `pg_result_resolution`(`settled`·`not_refunded`)이 있어야 한다 |
| refund_shipping_amount | number | `0` | 환불 배송비 |
| refund_shipping_amount_formatted | string | `0원` | 환불 배송비 표기 |
| refund_total | number | `29000` | PG + 마일리지 환불 합계 |
| refund_total_formatted | string | `29,000원` | 환불 합계 표기 |
| mc_refund_amount | object | `{"USD":{"amount":22.5,"formatted":"$22.50"}}` | **PG 환불분만**의 다중 통화 스냅샷 (마일리지 제외) |
| mc_refund_total | object | `{"USD":{"amount":26.25,"formatted":"$26.25"}}` | **PG + 마일리지 합계**의 다중 통화 표기. `refund_total_formatted` 와 같은 금액의 다른 표기다 — 화면이 두 값을 같은 자리에 나란히 그리므로 보조 통화 줄은 이 필드를 읽는다(`mc_refund_amount` 를 읽으면 마일리지가 섞인 환불에서 위아래 두 줄이 다른 금액이 되는데 둘 다 정상 서식이라 흔적이 남지 않는다). 저장된 두 스냅샷을 통화별로 더한 값이며 환율을 다시 보지 않는다. 통화 스냅샷이 없는 주문은 빈 객체 |
| mc_refund_shipping_amount | object | `{"USD":{"amount":2.55,"formatted":"$2.55"}}` | 환불 배송비(`refund_shipping_amount_formatted`)의 다중 통화 표기. 상세의 배송비 대비 행은 교환·반품에서 `mc_claim_shipping_fee` 를 병기하므로, 환불 분기도 같은 자리에서 이 필드를 읽는다. 통화 스냅샷이 없는 주문은 빈 객체 |
| refund_bank_code | string\|null | `004` | 이 환불이 나갈 계좌의 은행 코드. 직접 환불신청은 구매자 입력분이고, 교환·반품에서 넘어온 환불은 그 신청서의 값을 이어받는다 |
| refund_bank_name | string\|null | `국민은행` | 그 은행 코드의 이름 (서버 해석) |
| refund_bank_account | string\|null | `*********3456` | 환불 계좌번호 (마스킹) |
| refund_bank_holder | string\|null | `null` | 환불 계좌 예금주 |
| refunded_at_formatted | string\|null | `null` | 환불 완료 일시 |

**취소 전용 블록** (`claim_type` = `cancel`)

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| cancel_type | string\|null | `partial` | 취소 유형 (`full`, `partial`) |
| cancel_type_label | string\|null | `부분취소` | 취소 유형 라벨 |
| refund_amount | number\|null | `29000` | 연결 환불 건의 PG 환불 금액 (`refund` 관계 로드 시) |
| refund_amount_formatted | string\|null | `29,000원` | PG 환불 금액 표기 |
| refund_points_amount | number\|null | `0` | 연결 환불 건의 마일리지 환불 금액 |
| mc_refund_amount | object | `{"USD":{"amount":13.5,"formatted":"$13.50"}}` | 연결 환불 건의 PG 환불분 다중 통화 표기. 취소의 기준 통화 줄이 `refund_amount_formatted`(현금분)이므로 여기도 현금분이다 — 합계를 실으면 화면의 위아래 두 줄이 다른 금액이 된다. 연결 환불이 없으면 빈 객체 |
| refund_status | string\|null | `completed` | 연결 환불 건의 상태 |
| refund_status_label | string\|null | `환불완료` | 환불 상태 라벨 |
| cancelled_at_formatted | string\|null | `2026-08-23 13:41` | 취소 일시 |

**결제 블록** (상세·신청·수정·철회 응답의 교환·반품에만)

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| payments | array | — | 이 신청서의 결제 건 목록 ([ClaimPaymentResource](#claim-payment-resource)) |
| outstanding_amount | number | `3000` | 아직 수납되지 않은 청구액 (총 청구액 − 순수납액) |
| outstanding_amount_formatted | string | `3,000원` | 미수납액 표기 |
| pending_payment | object\|null | — | 결제 대기 중인 건 (없으면 `null`) |
| payment_entry | object\|null | — | 결제 대기 건이 있으면 결제 진입 4키(`requires_pg_payment`, `pg_provider`, `pg_payment_handler`, `pg_payment_data`) — [claim-payments.md](claim-payments.md) 참조 |
| available_payment_methods | array | `["card", "point"]` | 대기 건을 **지금 낼 수 있는** 결제 수단 값 목록. 허용 목록 `claim.charge_payment_methods` 를 신청자 자격(비회원은 마일리지 제외)으로 거른 것으로 `pay()` 와 같은 게이트다. 대기 건이 없으면 `[]`. 대기 건의 수단을 더는 낼 수 없게 됐을 때(마일리지 잔액 부족·운영자가 수단을 내림) 화면이 다른 수단을 골라 `pay` 에 `payment_method` 로 싣는 근거다 |
| available_payment_method_labels | object | `{"card": "신용카드", "bank": "계좌이체"}` | `available_payment_methods` 의 값마다 현재 언어 표시명(결제수단 카탈로그 이름). 화면은 `card`·`point` 를 자체 문구로, 그 밖의 수단은 이 이름으로 그린다. 대기 건이 없으면 빈 객체 |

**주문금액 비교 블록** (상세 응답 전용 — 목록 행에는 키 자체가 없다)

상세의 "주문금액 비교(전/후)" 표는 **접수 시점**에 동결한 재계산 스냅샷을 그린다. 환불신청서·반품·교환은 자기 행의
`original_calculation_snapshot`/`recalculated_snapshot` 을, 취소는 취소 발 환불 행의 것을 읽는다. 다통화 줄은 저장하지 않고
읽을 때 주문의 동결 환율로 다시 만든다(미리보기 `adjustment.mc_*_snapshot` 과 같은 출처). 두 스냅샷이 없는 구형 신청서
(이 컬럼이 생기기 전에 접수된 반품·교환)는 블록 전체가 `null` 이며 화면은 "접수 시점 비교표가 없습니다" 로 그린다.

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| calculation_comparison | object\|null | — | 아래 다섯 키를 가진 객체. 스냅샷이 없으면 `null` |
| calculation_comparison.original | object | `{"subtotal_amount":58000,"item_count":2,"base_currency":"KRW","formatted":{"subtotal_amount":"58,000원",…},…}` | 재계산 **전** 주문 금액 스냅샷. 미리보기의 `adjustment.original_snapshot` 과 같은 형태(금액 줄 + `base_currency` + 기준 통화 포맷 `formatted`) |
| calculation_comparison.recalculated | object | `{"subtotal_amount":29000,"item_count":1,…}` | 재계산 **후** 스냅샷 (같은 형태). 교환은 옵션 치환을 반영한 "교환 후" 값이다 |
| calculation_comparison.{original,recalculated}.total_earned_points_amount_formatted | string | `1,234P` | 적립 마일리지의 **포인트 표기**(`formatted` 맵은 기준 통화 표기라 적립 줄에 쓰면 「원」이 붙는다). 단위 글자는 다국어 키 `messages.mileage.points_format` 이 정한다. 이 키가 없던 때 접수된 스냅샷도 읽을 때 채운다 |
| calculation_comparison.mc_original | object\|null | `{"mc_total_paid_amount_formatted":{"KRW":"58,000원","USD":"$58.00"},…}` | 원 열의 다통화 줄(정가·판매가·실결제). 통화 스냅샷이 없는 주문은 `null` |
| calculation_comparison.mc_recalculated | object\|null | — | 후 열의 다통화 줄 (같은 형태) |
| calculation_comparison.substituted_items | array | `[{"order_option_id":310,"quantity":1,"product_option_id":77,"unit_price":29000,"new_unit_price":32000,"line_key":-310,"option_label":"색상: 블랙, 사이즈: L"}]` | 교환의 옵션 치환 근거 행(상품별 old→new). 교환이 아니거나 치환이 없으면 `[]` |

<a id="claim-item-resource"></a>

### ClaimItemResource (신청 상품 행)

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `44` | 상품 행 기본 키 |
| order_option_id | integer | `310` | 대상 주문 옵션 ID |
| quantity | integer | `1` | 신청 수량 |
| original_quantity | integer\|null | `2` | 신청 전 주문 옵션 수량 (부분 수량이면 분할 전 값) |
| status | string\|null | `requested` | 상품 행 상태 (유형별 옵션 상태 Enum) |
| status_label | string\|null | `반품신청` | 상태 라벨 (헤더와 같은 유형별 어휘) |
| status_variant | string\|null | `info` | 상태 뱃지 variant |
| unit_price | number | `29000` | 상품 1개 금액. 취소·반품·환불 행은 추가옵션을 포함한다(1.5.0 전에 접수한 행은 뺀 값이 저장돼 있다). 교환 행은 추가옵션을 뺀 단가다 |
| unit_price_formatted | string | `29,000원` | 단가 표기 |
| mc_unit_price | object | `{"USD":{"amount":21.75,"formatted":"$21.75"}}` | 단가의 통화별 표기. **거래 시점에 동결된 통화별 단가**(`unit_price` 가 추가옵션을 포함하면 동결된 추가옵션 금액을 더하고, 차액을 돌려준 교환품처럼 주문 단가와 다르면 같은 비율로 맞춘다)이며 수량을 곱하지 않는다(그건 `mc_subtotal_amount`). 화면은 `unit_price_formatted` 아래에 이 값을 병기하므로 둘은 같은 금액의 다른 표기여야 한다 — 이 키가 없으면 그 자리가 **다른 필드의 보조 통화로 흘러가** 단가 줄에 교환 차액이 찍힌다(2026-09-15 실측: `28,000원` 줄에 `$-3.00`). 주문 옵션이 함께 로드되지 않은 응답에서는 빈 객체 |
| subtotal_amount | number | `29000` | 단가 × 수량 |
| subtotal_amount_formatted | string | `29,000원` | 소계 표기 |
| mc_subtotal_amount | object | `{"USD":{"amount":21.75,"formatted":"$21.75"}}` | 소계의 통화별 표기. **거래 시점에 동결된 통화별 단가 × 클레임 수량**이며 환율을 다시 보지 않는다. 화면은 `subtotal_amount_formatted` 와 이 값을 같은 자리에 나란히 그리므로 둘은 같은 금액의 다른 표기여야 한다 — 차액(`mc_price_difference`)은 교환 행에만 있는 별개 축이다. 주문 옵션이 함께 로드되지 않은 응답에서는 빈 객체 |
| product_name | string\|null | `반팔 티셔츠` | 상품명 (현재 로케일) |
| product_option_name | string\|null | `화이트 / M` | 상품 옵션명 |
| option_name | string\|null | `화이트 / M` | 옵션 표시명 |
| thumbnail_url | string\|null | `/storage/products/1/thumb.jpg` | 상품 썸네일 |
| product_id | integer\|null | `12` | 상품 ID |
| product_option_id | integer\|null | `55` | 상품 옵션 ID |
| completed_at | string\|null | `null` | 상품 행 완료 일시 |
| is_splittable | boolean | `true` | 이 행을 **수량으로 나눠** 일부만 전이·송장 기록할 수 있는지. `false` 면 화면이 그 행의 수량 입력을 잠근다 — 종결된 행이다. 교환에서 후속 주문옵션이 이미 만들어진 행도 쪼갤 수 있다 — 후속 주문옵션이 같은 수량으로 함께 쪼개진다(R10). 취소 행에는 전이 축이 없어 **키가 나오지 않는다** |
| reject_reason | string\|null | `개봉 상품입니다.` | 이 상품의 반려 사유(S3) — 상품 단위 반려는 행에 남고, 신청서 헤더 `reject_reason` 은 신청서 전체가 반려될 때만 채워진다 |
| collection_carrier_id / collection_carrier_name | integer / string\|null | `3` / `CJ대한통운` | (교환·반품 행) 회수 택배사 |
| collection_tracking_number / collection_tracking_url | string\|null | `651234567890` / `https://…` | (교환·반품 행) 회수 운송장과 추적 URL(택배사 템플릿으로 서버가 조립 — 둘 중 하나라도 없거나 추적 주소가 없으면 `null`) |
| collection_shipped_at_formatted / collected_at_formatted | string\|null | — | (교환·반품 행) 회수 송장 기록·도착 시각 |
| collection_state / collection_state_label / collection_state_variant | string | `in_transit` / `회수중` / `info` | (교환·반품 행) 회수 진행 — `pending`·`in_transit`·`collected`·`unreturned` |
| is_stock_restored | boolean | `true` | (교환·반품 행) 이 행의 재고를 복구했는지(S6) |
| return_address_snapshot | object\|null | — | (교환·반품 행) 이 상품의 회수지(S4 — 자기 배송정책) |
| redelivery_carrier_id / redelivery_carrier_name / redelivery_tracking_number / redelivery_tracking_url | — | — | (교환 행) 재발송 택배사·운송장·추적 URL |
| redelivery_shipped_at_formatted / redelivered_at_formatted | string\|null | — | (교환 행) 재발송 송장 기록·도착 시각 |
| is_unreturned / unreturned_at_formatted / unreturned_reason | boolean / string\|null / string\|null | `false` / `null` / `null` | (선교환 행) 헌 물건이 오지 않아 「미회수로 완료」 됐는지와 그 사유 |
| refund_amount | number | `29000` | (환불신청 행 전용) 행 단위 환불 금액 — 취소 행에는 이 컬럼이 없어 두 키가 **응답에 나오지 않는다**. 취소의 환불액은 헤더 `refund_amount` 를 읽는다 |
| refund_amount_formatted | string | `29,000원` | 행 환불 금액 표기 |
| is_option_change | boolean | `true` | (교환 행) 다른 옵션으로의 교환인지 |
| new_product_option_id | integer\|null | `56` | (교환 행) 교환 대상 상품 옵션 ID (동일 옵션 교환이면 `null`) |
| new_option_snapshot | object\|null | — | (교환 행) 교환 대상 옵션 스냅샷. 옵션 자체(`option_name` · `option_value`)와 함께, 이 교환에 얹은 추가옵션이 신청 시점 이름·추가금으로 동결된다(`additional_options_snapshot` · `additional_options_total`) |
| new_option_label | string\|null | `색상: 화이트, 사이즈: XL` | (교환 행) 교환 대상 옵션 표시명. 스냅샷의 `option_value`(항목명까지)를 우선 읽고, 그 키가 없는 구형 스냅샷은 짧은 `option_name`(`화이트/XL`)으로 떨어진다 |
| new_additional_options | array | `[{"name":"프리미엄 포장","price_adjustment":5000,"price_adjustment_formatted":"5,000원","custom_text":""}]` | (교환 행) 이 교환에 얹은 추가옵션. 신청 시점 동결값이라 운영자가 나중에 선택지를 고치거나 지워도 바뀌지 않는다. 고르지 않았으면 빈 배열 |
| new_additional_options_total | number | `5000` | (교환 행) 추가옵션 **단위당** 합계. 이 값은 `price_difference` 에 이미 반영되어 있다 |
| new_additional_options_total_formatted | string | `5,000원` | 추가옵션 합계 표기 |
| new_unit_price | number | `31000` | (교환 행) 교환 대상 단가 |
| new_unit_price_formatted | string | `31,000원` | 교환 대상 단가 표기 |
| new_subtotal_amount | number | `72000` | (교환 행) 교환 대상 소계 (`new_unit_price × quantity`). 원 금액 자리가 소계(`subtotal_amount`)이므로 화면은 이 값을 짝으로 그린다 — 단가를 그리면 수량 1 에서는 같아 보이고 수량 2 이상에서만 좌우가 다른 단위를 말한다 |
| new_subtotal_amount_formatted | string | `72,000원` | 교환 대상 소계 표기 |
| price_difference | number | `2000` | (교환 행) 차액 (양수면 추가 결제, 음수면 환불). `((신규 옵션가 + 새로 고른 추가옵션 단위합계) − (원 옵션가 + 원 주문의 추가옵션 단위합계)) × 신청 수량` — 추가옵션을 빼고 교환하면 그만큼이 음수로 돌아온다 |
| price_difference_formatted | string | `2,000원` | 차액 표기 |
| mc_price_difference | object | — | 차액 다중 통화 스냅샷 |
| new_order_option_id | integer\|null | `null` | (교환 행) 교환 완료 후 생성된 새 주문 옵션 ID |

<a id="claim-payment-resource"></a>

### ClaimPaymentResource (추가결제 건)

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `12` | 결제 건 기본 키 |
| payment_number | string | `CP20260823-1435226549` | 결제번호 (`CP` 접두사 — PG 결제창의 주문번호 자리에 쓰인다) |
| payable_type | string | `return` | 결제 대상 클레임 유형 (`exchange`, `return`) |
| payable_id | integer | `31` | 결제 대상 클레임 ID |
| payment_method | string\|null | `card` | 결제 수단 (`card`, `point`, … 환경설정 `claim.charge_payment_methods`) |
| payment_method_label | string\|null | `신용카드` | 결제 수단 라벨 |
| pg_provider | string\|null | `kginicis` | PG provider id |
| payment_status | string | `pending` | 결제 상태 (`pending`, `paid`, `failed`, `cancelled`, `refunded`) |
| payment_status_label | string\|null | `결제대기` | 상태 라벨 |
| payment_status_variant | string\|null | `warning` | 상태 뱃지 variant |
| amount | number | `3000` | PG 청구액 |
| amount_formatted | string | `3,000원` | PG 청구액 표기 |
| points_amount | number | `0` | 마일리지 결제액 |
| points_amount_formatted | string | `0원` | 마일리지 결제액 표기 |
| total_amount | number | `3000` | 청구 총액 (PG + 마일리지) |
| total_amount_formatted | string | `3,000원` | 청구 총액 표기 |
| refunded_amount | number | `0` | 부분 환급 누적액 (전액 환급은 `payment_status=refunded`) |
| refunded_amount_formatted | string | `0원` | 환급 누적액 표기 |
| net_paid_amount | number | `0` | 순수납액 (수납 총액 − 환급 누적액, 미결제면 0) |
| net_paid_amount_formatted | string | `0원` | 순수납액 표기 |
| currency_code | string\|null | `KRW` | 결제 통화 |
| mc_amount | object | — | 청구액 다중 통화 스냅샷 |
| transaction_id | string\|null | `null` | PG 거래번호 (승인 후) |
| pg_error_code | string\|null | `null` | 마지막 PG 오류 코드 |
| is_pending | boolean | `true` | 결제 대기 중인지 |
| is_paid | boolean | `false` | 결제 완료인지 |
| paid_at | string\|null | `null` | 결제 완료 일시 (ISO 8601) |
| paid_at_formatted | string\|null | `null` | 결제 완료 일시 (사용자 타임존) |
| refunded_at | string\|null | `null` | 마지막 환급 일시 (ISO 8601) |
| refunded_at_formatted | string\|null | `null` | 마지막 환급 일시 (사용자 타임존) |
| created_at | string\|null | `2026-08-23 13:40` | 생성 일시 |

<a id="claim-image-resource"></a>

### ClaimImageResource (첨부 이미지)

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `9` | 첨부 기본 키 |
| hash | string | `a1B2c3D4e5F6` | 서빙용 해시 (12자) |
| claimable_type | string | `return` | 귀속 대상 (`pending` 은 신청서 작성 중 임시 업로드, 그 밖에 `exchange`, `return`, `refund`) |
| claimable_id | integer | `31` | 귀속 대상 ID (`pending` 이면 주문 ID) |
| original_name | string\|null | `defect.jpg` | 원본 파일명 |
| original_filename | string\|null | `defect.jpg` | `original_name` 의 별칭 (공용 업로더 컴포넌트가 읽는 이름) |
| mime_type | string\|null | `image/jpeg` | MIME 타입 |
| size | integer\|null | `183204` | 바이트 크기 |
| size_formatted | string | `178.91 KB` | 사람이 읽는 크기 |
| is_image | boolean | `true` | 이미지 파일 여부 |
| width | integer\|null | `800` | 가로 픽셀 |
| height | integer\|null | `600` | 세로 픽셀 |
| sort_order | integer | `1` | 정렬 순서 |
| order | integer | `1` | `sort_order` 의 별칭 (공용 업로더 호환) |
| uploader_type | string\|null | `customer` | 업로드 주체 (`customer` 고객 / `admin` 운영자 / `unknown` 미상). 분쟁 시 어느 쪽이 낸 증거인지를 가른다 |
| uploader_type_label | string\|null | `고객` | 주체 표시 라벨. `unknown` 이면 `null` — 화면은 뱃지를 그리지 않는다(조용한 거짓 대신 공백) |
| uploader_name | string\|null | `홍길동` | 업로더 이름. 관계를 함께 읽은 응답에만 실린다 |
| download_url | string | `/api/modules/sirsoft-ecommerce/claim-image/a1B2c3D4e5F6?expires=…&signature=…` | 한시 서명 URL (30분) — [claim-image.md](claim-image.md) |
| created_at | string\|null | `2026-08-23 13:39` | 업로드 일시 |

---

### POST /api/modules/sirsoft-ecommerce/admin/claim-payments/{paymentNumber}/resolve-refund-result
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.claims.claim-payments.resolve-refund-result -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.claims.claim-payments.resolve-refund-result`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ClaimController@resolveClaimPaymentRefundResult`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.claims.execute-refund`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| paymentNumber | path | string | 예 | — | 추가결제 건의 결제번호 (`CP…`) |
| resolution | body | string | 예 | — | 결과 불명 처리 (`settled` PG 관리 화면에서 취소 확인 — PG 를 부르지 않고 시도 금액을 환급으로 기록(환급 거래 ID 없음) · `not_refunded` 취소 안 됨 — 표식만 지워 다음 환급 때 PG 를 다시 부름). 그 밖 값은 422(`validation.claims.pg_result_resolution.in`) |

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/claim-payments/{paymentNumber}/resolve-refund-result HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "resolution": "예시값"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (결과 불명 표식을 닫은 결제 건). `claim_payment` 의 필드 전체는 [ClaimPaymentResource](#claim-payment-resource) 표와 같습니다._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| claim_payment | object | `{"id":12,"payment_number":"CP20261215-1435226549",…}` | 처리된 추가결제 건 ([ClaimPaymentResource](#claim-payment-resource)) |
| claim_payment.payment_number | string | `CP20261215-1435226549` | 결제번호 (경로의 `paymentNumber`) |
| claim_payment.payment_status | string | `refunded` | 처리 뒤 결제 상태 — `settled` 로 전액 환급이 기록되면 `refunded`, 일부면 `paid`, `not_refunded` 면 그대로 |
| claim_payment.refunded_amount | number | `3000` | 환급 누적액 — `settled` 면 시도 금액(순수납액 한도)만큼 늘어난다 |
| claim_payment.net_paid_amount | number | `0` | 순수납액 (수납 총액 − 환급 누적액) |
| claim_payment.pg_error_code | string\|null | `null` | 결과 불명 표식 — 처리 뒤에는 늘 `null` |
| claim_payment.refunded_at | string\|null | `2026-12-21T02:10:04+00:00` | 마지막 환급 일시 (ISO 8601) — `settled` 로 환급이 기록될 때 갱신 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "추가결제 환급 결과를 처리했습니다.",
    "data": {
        "claim_payment": {
            "id": 12,
            "payment_number": "CP20261215-1435226549",
            "payable_type": "return",
            "payable_id": 31,
            "payment_method": "card",
            "payment_method_label": "신용카드",
            "pg_provider": "kginicis",
            "payment_status": "refunded",
            "payment_status_label": "환급완료",
            "payment_status_variant": "info",
            "amount": 3000,
            "amount_formatted": "3,000원",
            "points_amount": 0,
            "points_amount_formatted": "0원",
            "total_amount": 3000,
            "total_amount_formatted": "3,000원",
            "refunded_amount": 3000,
            "refunded_amount_formatted": "3,000원",
            "net_paid_amount": 0,
            "net_paid_amount_formatted": "0원",
            "currency_code": "KRW",
            "mc_amount": {
                "KRW": 3000
            },
            "transaction_id": "StdpayCARDINIpayTest20261215143522",
            "pg_error_code": null,
            "is_pending": false,
            "is_paid": false,
            "paid_at": "2026-12-15T05:35:22+00:00",
            "paid_at_formatted": "2026-12-15 14:35",
            "refunded_at": "2026-12-21T02:10:04+00:00",
            "refunded_at_formatted": "2026-12-21 11:10",
            "created_at": "2026-12-15 14:34"
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.claims.execute-refund`)이 없거나, 결제 건의 신청서가 운영자의 권한 범위 밖인 경우 (`auth.scope_denied`) |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우(`resolution`, `errors` 에 필드별 메시지), 또는 결과 불명 표식이 없는 결제 건(`exceptions.claim_payment_refund_result_not_unknown`) |
| 404 | Not Found | 결제 건 또는 그 신청서가 없는 경우 |
| 500 | Internal Server Error | 처리 중 예외 (`messages.claims.operation_failed`, 원인 요약은 `errors.detail`) |

<!-- @generated:end -->

**설명**

클레임 추가결제 건(교환·반품 배송비 등)의 PG 환급이 결과 불명으로 끝나 표식이 남았을 때, 운영자가 PG 관리 화면에서 확인한 결과(`resolution`)로 표식을 닫습니다. 권한 범위는 결제 건의 신청서로 판정합니다.

결제 플러그인이 `claim_payment.refund` 결과 `error_code` 로 `PG_RESULT_UNKNOWN` 을 돌려주면 결제 건에 `pg_error_code = PG_RESULT_UNKNOWN` 표식과 시도 금액이 남습니다(바깥 트랜잭션이 롤백돼도 남습니다). 그 뒤로는 철회, 반려, 차액 정산, 주문 환불의 교환 차액 몫 어느 경로의 환급도 PG 를 다시 부르지 않고 422(`exceptions.claim_payment_refund_result_unknown`)로 막습니다. 운영자는 PG 관리 화면에서 확인한 뒤 이 API 로 처리를 고릅니다.

- **`settled`** — 취소를 확인했다: 표식에 남은 시도 금액(순수납액 한도)을 PG 없이 환급으로 기록합니다(환급 거래 ID 없음). 기록된 금액이 0 보다 크면 커밋 뒤 `sirsoft-ecommerce.claim.{유형}.payment_refunded` 훅이 발화합니다. 주문 환불의 교환 차액 몫이었다면 같은 환불의 재실행은 그 몫을 다시 돌려주지 않습니다.
- **`not_refunded`** — 취소되지 않았다: 표식만 지워 다음 환급이 PG 를 부르게 합니다.

표식이 없는 결제 건이면 도메인 오류로 거절되며, 성공하면 `data.claim_payment` 에 처리된 결제 건을 돌려줍니다.


### GET /api/modules/sirsoft-ecommerce/admin/claims
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.claims.index -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.claims.index`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ClaimController@index`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.claims.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| type | query | string | 아니오 | — | 조회 유형 (`exchange`, `return`, `refund`, `cancel`, 기본 `exchange`). 해당 유형의 항목만 조회 |
| statuses | query | array | 아니오 | — | 상태 다중 필터 (`statuses[]`). 어휘는 조회 유형(`type`)의 상태 Enum 전체(교환 14, 반품 11, 환불 7, 취소 2)이며 다른 유형의 상태 값은 422 |
| from | query | date | 아니오 | — | 신청일 시작. 조회자 시간대 기준 그날 00:00:00 부터 |
| to | query | date | 아니오 | — | 신청일 끝. 조회자 시간대 기준 그날 23:59:59 까지. `from` 과 같거나 이후여야 한다(422) |
| search_field | query | string | 아니오 | `claim_number`, `order_number`, `requester`, `product_name` | 검색 대상 필드명 (검색어를 적용할 컬럼) |
| search_keyword | query | string | 아니오 | max 200 | 검색 키워드 (부분 일치) |
| fault_types | query | array | 아니오 | — | 귀책 필터 (`customer`, `seller`, `carrier`). `type=cancel` 이면 보낼 수 없다(422) |
| charge_methods | query | array | 아니오 | — | 청구 방식 필터 (`pay_on_request`, `pay_on_approval`, `deduct_from_refund`). `type` 이 `cancel`, `refund` 이면 보낼 수 없다(422) |
| reason_code | query | string | 아니오 | max 50 | 사유 코드 (취소는 취소 사유 유형 `cancel_reason_type` 과 대조) |
| requester_type | query | string | 아니오 | `member`, `guest` | 회원 구분 (`member` 회원 신청, `guest` 비회원 신청) |
| requester_uuid | query | string | 아니오 | — | 신청 회원 UUID — 그 회원 주문의 클레임만 조회 (UUID 형식, 회원 메뉴 「이 회원으로 검색」). 그런 회원이 없으면 빈 결과 |
| request_source | query | string | 아니오 | `admin`, `customer` | 접수 출처 (`admin` 판매자 접수, `customer` 고객 신청). 교환, 반품은 판매자 접수 기록(`requested_by_admin`) 유무로, 환불은 `refund_source_type` 이 `admin` 인지로 가른다. `type=cancel` 이면 보낼 수 없다(422) |
| collection_overdue | query | boolean | 아니오 | — | 선교환 반송 기한 경과 건만 — 반송 기한(`collection_due_at`)이 지났고, 끝나지 않은 상품 행 중 회수 송장, 회수 도착, 미회수 표시가 모두 없는 행이 있는 선교환. `type=exchange` 전용 (그 밖 422) |
| pending_refund | query | boolean | 아니오 | — | 환불 미접수(D9) — 완료됐는데 살아 있는 환불신청서가 연결되지 않은 상품이 있는 신청서만 (반품은 완료 행에 환불신청서가 없거나 연결된 환불신청서가 반려, 철회된 경우, 교환은 저가 차액 완료 행이 있는데 살아 있는 차액 환불신청서가 없는 경우). 금액 0 판정은 상세의 `pending_refund` 가 한다. `type` 이 `exchange`, `return` 일 때만 (그 밖 422) |
| min_amount | query | number | 아니오 | min 0 | 금액 하한. 목록 금액 칸과 같은 값으로 비교한다 (교환, 반품은 총 청구액, 환불은 환불액과 환불 마일리지 합, 취소는 연결된 환불신청서의 같은 합계 — 환불신청서가 아직 없는 취소는 금액 필터를 걸면 빠진다) |
| max_amount | query | number | 아니오 | min 0 | 금액 상한. `min_amount` 를 함께 보냈을 때만 그 값 이상이어야 한다(422). 상한만 보내는 조합은 정상이다 |
| currency_code | query | string | 아니오 | max 10 | 통화 필터. 상점 등록 통화(`language_currency.currencies[].code`)와 운영자가 내린 기본 제공 통화(`language_currency.removed_default_currencies`)를 받고, 그 밖의 코드는 그 유형의 신청서에 실제로 기록돼 있을 때만 받는다 (교환, 반품은 자기 `currency_code`, 환불, 취소는 주문 통화). 어디에도 쓰인 적 없는 코드는 422 |
| charge_payment_methods | query | array | 아니오 | — | 추가결제 결제수단 필터. `type` 이 `exchange`, `return` 일 때만 (`cancel`, `refund` 는 422). 어휘는 클레임 설정 `claim.charge_payment_methods` 이고, 그 밖의 값은 실제 추가결제 기록이 있을 때만 받는다 (쓰인 적 없는 값은 422) |
| page | query | integer | 아니오 | min 1, max 1000 | 조회할 페이지 번호 (1부터 시작). 상한은 코어 `PaginationLimits::maxPage('ecommerce.claims')` 설정값 |
| per_page | query | integer | 아니오 | min 1, max 100 | 페이지당 항목 수 (기본 20) |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/claims?type=%EC%98%88%EC%8B%9C%EA%B0%92&statuses=%EC%98%88%EC%8B%9C%EA%B0%92&from=2026-01-01&to=2026-01-01&search_field=claim_number&search_keyword=%EC%98%88%EC%8B%9C%EA%B0%92&fault_types=%EC%98%88%EC%8B%9C%EA%B0%92&charge_methods=%EC%98%88%EC%8B%9C%EA%B0%92&reason_code=%EC%98%88%EC%8B%9C%EA%B0%92&requester_type=member&request_source=admin&collection_overdue=1&pending_refund=1&min_amount=1&max_amount=1&currency_code=%EC%98%88%EC%8B%9C%EA%B0%92&charge_payment_methods=%EC%98%88%EC%8B%9C%EA%B0%92&page=1&per_page=1&requester_uuid=%EC%98%88%EC%8B%9C%EA%B0%92 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_목록 응답: `data.data[]` 배열 항목의 필드 + `data.pagination`._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `17` | 기본 키 (내부 식별자) |
| claim_number | string | `EX20261010-0819150226` | 클레임 번호 (유형 접두 + 일자 + 일련번호) |
| claim_type | string | `exchange` | 신청 유형 (`exchange`, `return`, `refund`, `cancel`) |
| claim_type_label | string | `교환` | `claim_type` 값의 사람이 읽는 라벨 (현지화/Enum 파생) |
| order_id | integer | `470` | order 식별자 (연관 리소스 참조) |
| order_number | string | `20261010-0819090090` | 원 주문 번호 |
| requester_name | string | `조은서` | 신청자 표기 (주문자명, 비회원 신청도 값이 있다) |
| requester_uuid | string | `a37b1f46-7c34-42f9-b364-ef57627140aa` | 주문 회원 UUID (신청자 메뉴 「회원 정보 보기」·「이 회원으로 검색」의 근거, 비회원 주문이면 `null`) |
| requested_by | integer | `3967` | 신청 회원 ID (비회원 신청과 판매자 접수는 `null`, 취소는 취소 처리자) |
| is_guest_request | boolean | `false` | 비회원 신청 여부 |
| status | string | `withdrawn` | 상태 값 (도메인별 상태 집합 — 사람이 읽는 라벨은 status_label, UI 변형은 status_variant 참조) |
| status_label | string | `교환철회` | 상태의 사람이 읽는 라벨 (상태 Enum label() 산물) |
| status_variant | string | `secondary` | 상태 표시 색상/스타일 변형 키 (상태 Enum variant() 산물 — UI 배지용) |
| is_final | boolean | `true` | 종결 여부 |
| reason_code | string | `color_mismatch` | 신청 사유 코드 |
| reason_label | string | `색상/디자인이 마음에 들지 않음` | `reason` 값의 사람이 읽는 라벨 (현지화/Enum 파생) |
| fault_type | string | `customer` | 귀책 (`customer`, `seller`, `carrier`, 취소는 `null`) |
| fault_type_label | string | `고객 귀책` | `fault_type` 값의 사람이 읽는 라벨 (현지화/Enum 파생) |
| currency_code | string | `JPY` | 금액 통화 (신청 시점 주문 통화 스냅샷) |
| item_summary | object | `{"product_name":"코튼 후드티 #12","item_count":1,"total_quanti…` | 상품 요약 `{product_name, product_code, item_count, total_quantity}` (첫 상품명, 그 상품의 상품코드, 상품 행 수, 수량 합계). 상품코드를 찾을 수 없으면 `null` |
| requested_at | string | `2026-10-03T20:33:09+00:00` | requested 일시 |
| requested_at_formatted | string | `2026-10-04 05:33:09` | `requested_at` 값의 표시용 포맷 문자열 (통화/용량/일시 등 로케일·단위 포맷) |
| completed_at_formatted | string | `2026-10-07 08:51:08` | 종결 일시의 표시용 문자열 (`completed_at`, 환불은 `refunded_at`, 취소는 `cancelled_at` 기준, 조회자 시간대). 끝나지 않았으면 `null` |
| charge_method | string | `pay_on_approval` | 청구 방식 (`pay_on_request` 신청 시 결제, `pay_on_approval` 승인 후 결제, `deduct_from_refund` 환불금 차감). 교환, 반품만 |
| charge_method_label | string | `승인 후 결제` | `charge_method` 값의 사람이 읽는 라벨 (현지화/Enum 파생) |
| total_charge_amount | integer | `6000` | 고객에게 청구하는 총액 (클레임 배송비와 교환 차액 합). 교환, 반품만 |
| total_charge_amount_formatted | string | `¥6,000` | `total_charge_amount` 값의 표시용 포맷 문자열 (통화/용량/일시 등 로케일·단위 포맷) |
| outstanding_amount | integer | `0` | 아직 수납하지 않은 청구액. 미수납 판정은 상태 라벨이 아니라 이 값으로 한다 (분할 수납 건은 결제대기 라벨 그대로다). 교환, 반품만 |
| outstanding_amount_formatted | string | `¥0` | `outstanding_amount` 값의 표시용 포맷 문자열 (통화/용량/일시 등 로케일·단위 포맷) |
| tracking_summary | object | `{"collection":{"first":null,"count":0},"redelivery":{"fir…` | 방향별(`collection` 회수, `redelivery` 재발송) 서로 다른 운송장 수와 첫 번호 `{first, count}`. 목록 「송장」 칸이 「첫 번호 외 N건」으로 그린다. 교환, 반품만 |
| tracking_prefill | object | `{"collection":null,"redelivery":null}` | 회수중, 발송중 일괄 전이 창의 미리 채움 송장. 살아 있는 행이 모두 같은 송장일 때만 `{carrier_id, tracking_number}`, 아니면 `null`. 교환, 반품만 (반품의 `redelivery` 는 늘 `null`) |
| is_admin_requested | boolean | `false` | 판매자 접수(D8) 여부 — 목록 「판매자 접수」 뱃지. 교환, 반품만 |
| has_pending_refund | boolean | `false` | 환불 미접수(D9) 뱃지 여부. 목록 필터 `pending_refund` 와 같은 판정이다 (금액 0 판정은 상세가 한다). 교환, 반품만 |
| refund_progress | null | `null` | 이 신청서에서 생긴 최신 환불신청서의 진행 상태 `{claim_number, status, status_label, status_variant, status_icon, count}` (`count` 는 그 신청서에서 생긴 환불신청서 전체 수). 환불이 없으면 `null`. 페이지 단위로 한 번에 실어 온다 (교환, 반품만) |
| exchange_mode | string | `standard` | 교환 진행 방식 (`standard` 일반 교환, `advance` 선교환). 교환만 |
| exchange_mode_label | string | `일반 교환` | `exchange_mode` 값의 사람이 읽는 라벨 (현지화/Enum 파생) |
| is_advance_exchange | boolean | `false` | 선교환 여부. 교환만 |
| is_collection_overdue | boolean | `false` | 선교환 반송 기한 경과 여부. 교환만 |
| collection_overdue_days | integer | `0` | 선교환 반송 기한을 넘긴 일수 (기한 안이면 0). 교환만 |

**응답 예시**

<!-- @probed -->

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "신청 내역을 조회했습니다.",
    "data": {
        "data": [
            {
                "id": 17,
                "claim_number": "EX20261010-0819150226",
                "claim_type": "exchange",
                "claim_type_label": "교환",
                "order_id": 470,
                "...": "(33개 키 생략, 총 38개)"
            },
            {
                "id": 16,
                "claim_number": "EX20261010-0819148305",
                "claim_type": "exchange",
                "claim_type_label": "교환",
                "order_id": 473,
                "...": "(33개 키 생략, 총 38개)"
            },
            "... (총 7건 중 2건 표시)"
        ],
        "counts": {
            "exchange": 7,
            "return": 6,
            "refund": 11,
            "cancel": 16
        },
        "complete_defaults": {
            "create_refund_request": true,
            "restore_stock": true
        },
        "carriers": [
            {
                "value": 1,
                "label": "CJ대한통운",
                "code": "cj",
                "type": "domestic",
                "tracking_url": "https://trace.cjlogistics.com/next/tracking.html?wblNo={tracking_number}"
            },
            {
                "value": 2,
                "label": "한진택배",
                "code": "hanjin",
                "type": "domestic",
                "tracking_url": "https://www.hanjin.com/kor/CMS/DeliveryMgr/WaybillResult.do?wblnb={tracking_number}"
            },
            {
                "value": 3,
                "label": "롯데택배",
                "code": "lotte",
                "type": "domestic",
                "tracking_url": "https://www.lotteglogis.com/home/reservation/tracking/link498?InvNo={tracking_number}"
            },
            {
                "value": 4,
                "label": "로젠택배",
                "code": "logen",
                "type": "domestic",
                "tracking_url": "https://www.ilogen.com/web/personal/trace/{tracking_number}"
            },
            {
                "value": 5,
                "label": "UPS",
                "code": "ups",
                "type": "international",
                "tracking_url": "https://www.ups.com/track?tracknum={tracking_number}"
            },
            "... (총 12건 중 5건 표시)"
        ],
        "abilities": {
            "can_create": true,
            "can_update_status": true,
            "can_update_amounts": true,
            "can_execute_refund": true
        },
        "...": "(1개 키 생략, 총 6개)"
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.claims.read`)이 없거나, 신청서가 속한 주문이 운영자의 권한 범위 밖인 경우 (`auth.scope_denied`) |
| 422 | Unprocessable Entity | 유형에 맞지 않는 필터를 보낸 경우(예: `type=cancel` 에 `fault_types`), 다른 유형의 상태 값, 어휘 밖 통화나 청구 결제수단, `from` 보다 이른 `to`, `min_amount` 보다 작은 `max_amount` 등 (`errors` 에 필드별 메시지) |
| 500 | Internal Server Error | 처리 중 예외 (`messages.claims.operation_failed`, 원인 요약은 `errors.detail`) |

<!-- @generated:end -->

**설명**

클레임 통합 목록을 유형 서브탭 단위로 조회합니다. `type`(기본 `exchange`)으로 한 유형만 받고, `data.counts` 로 네 유형의 건수 뱃지를 함께 받습니다. 목록 행은 축소 표현이라 상세의 `items`, `images`, 결제 배열은 싣지 않습니다.

권한 범위(본인만, 소유 역할)는 신청서가 속한 주문 기준으로 쿼리에 걸려, 범위 밖 신청서는 행과 건수에서 빠집니다.

**유형별로 달라지는 행 필드**

위 응답 필드 표는 교환 탭 실측이라 교환, 반품 전용 필드까지 실려 있습니다. 환불, 취소 탭의 행에는 교환, 반품 전용 필드(`charge_method` ~ `refund_progress`, 선교환 필드) 대신 다음이 실립니다.

| 필드 | 유형 | 설명 |
| --- | --- | --- |
| `refund_source_type` / `refund_source_type_label` | 환불 | 환불 출처와 목록 출처 뱃지 라벨 — `direct` 고객 신청, `admin` 운영자 대리 접수, `return`·`exchange` 반품·교환 발, `cancel` 취소 발. `direct` 만 구매자가 수정·철회할 수 있다 |
| `refund_total` / `refund_total_formatted` | 환불, 취소 | 환불 합계 (환불액 + 환불 마일리지, 차감된 적 없는 사용 마일리지는 더하지 않는다). 취소는 연결된 환불신청서가 없으면 `null` |
| `cancel_type` / `cancel_type_label` | 취소 | 취소 구분 (`full` 전체취소 등) |
| `refund_status` / `refund_status_label` | 취소 | 취소 발 환불신청서의 상태 (없으면 `null`) |
| `reactivated_at_formatted` | 취소 | 이 취소로 빠진 상품을 나중에 다시 판매 상태로 되살린 가장 최근 시각 — 목록 「재활성됨」 뱃지. 기록 이전의 재활성은 `null` |
| `is_partially_reactivated` | 취소 | 취소 수량 중 일부만 되살렸는지 — `true` 면 「일부 재활성됨」 뱃지 |

**`counts` — 서브탭 뱃지 건수**

`counts` 는 유형 공통 필터(기간, 검색, 회원구분, 회원 지정 `requester_uuid`, 금액, 통화)만 반영합니다. 상태, 귀책, 청구, 사유, 청구 결제수단, 접수 출처 필터는 유형마다 어휘가 달라 다른 탭 건수에 적용할 수 없습니다. 관리자 목록 화면은 서브탭을 바꿀 때 이 공통 필터를 그대로 이어 보내므로, 다른 탭의 뱃지 숫자가 곧 그 탭을 눌렀을 때 보이는 건수입니다. 현재 탭의 뱃지만 유형 종속 필터까지 반영한 목록 건수로 맞춥니다.

**`carriers` — 일괄 송장 모달의 택배사 선택지**

`carriers` 는 회수중, 발송중 일괄 전이 모달의 택배사 선택지입니다(교환, 반품 탭만, 그 밖은 빈 배열). 배송사 엔드포인트는 `sirsoft-ecommerce.settings.read` 게이트라 클레임 권한만 가진 운영자에게는 이 응답이 유일한 통로입니다. 모달의 송장 미리 채움은 행의 `tracking_prefill` 이 맡습니다.

**`complete_defaults` — 완료 처리 모달의 초기 선택값**

`complete_defaults` 는 완료 처리 모달의 **초기 선택값**입니다(설정 `claim.complete_defaults`). 설정 조회 엔드포인트는 `sirsoft-ecommerce.settings.read` 게이트라 클레임 권한만 가진 관리자에게는 열리지 않으므로, 이 목록 응답이 그 값의 전달 통로입니다. 설정이 비어 있어도 두 키(`create_refund_request`, `restore_stock`)는 항상 실립니다(기본값은 둘 다 `true`). 초기 선택값일 뿐이며 완료 처리를 자동으로 수행하지 않습니다.

**`currency_code` 어휘를 설정에만 묶지 않는 이유**

이 필터가 거르는 값은 거래 시점에 동결된 통화라, 운영자가 그 통화를 설정에서 내려도 그 값으로 기록된 신청서는 계속 조회할 수 있어야 합니다. 기본 제공 통화의 삭제는 설정에 흔적(`removed_default_currencies`)이 남지만 관리자가 직접 추가했다 삭제한 통화는 흔적이 없으므로, 실제 기록이 마지막 근거입니다. 청구 결제수단(`charge_payment_methods`)도 같은 규칙입니다 — 운영자가 수단을 내려도 그 수단으로 청구된 건은 남습니다.


### POST /api/modules/sirsoft-ecommerce/admin/claims/bulk-status
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.claims.bulk-status -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.claims.bulk-status`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ClaimController@bulkStatus`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.claims.update-status`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| type | body | string | 예 | — | 신청 유형 (`exchange`, `return`, `refund`). 취소는 전이 대상이 아니다 |
| ids | body | array | 예 | min 1, max 100 | 신청서 ID 배열 (정수). 상한은 무제한 루프 방어 — 신청서마다 개별 트랜잭션을 돈다 |
| status | body | string | 예 | — | 목표 상태. 단건 전이와 같은 유형별 관리자 어휘 ([단건 전이](#patch-apimodulessirsoft-ecommerceadminclaimtypeidstatus) 참조) |
| reject_reason | body | string | 아니오 | max 2000 | `status=rejected` 일 때 필수. 반려 사유 (고른 신청서 전부에 같은 사유가 들어간다) |
| admin_memo | body | string | 아니오 | max 2000 | 관리자 메모 (교환, 반품만 저장된다. 단건 전이와 같다) |
| trackings | body | array | 아니오 | max 100 | `status` 가 회수중, 발송중(`collecting`, `redelivering`)이면 필수. 신청서별 송장 `[{id, carrier_id, tracking_number}]` — `carrier_id` 는 있는 택배사, `tracking_number` 는 50자 이하. `ids` 의 **모든** 신청서가 한 줄씩 있어야 하며 빠지거나 중복이면 422(`trackings`). 송장은 신청서마다 달라 한 쌍을 여러 건에 나눠 쓰지 않는다 |
| completion | body | array | 아니오 | — | `status=completed` 일 때 필수. 완료 처리 옵션 객체 — 단건 전이와 같은 계약이며, `restore_stock_by_item` 은 전 신청서의 상품 행 ID 를 한 맵에 싣는다 |
| completion.restore_stock_by_item | body | array | 아니오 | — | 신청 상품 행 ID 에서 재고 복구 여부로 가는 맵 (`{"55": true}`). 맵에 없는 행은 복구하지 않는다 |
| completion.create_refund_request | body | boolean | 아니오 | — | `completion` 과 함께 필수. 환불신청서를 지금 접수할지 (`false` 면 만들지 않는다) |
| completion.unreturned | body | array | 아니오 | — | 선교환 「미회수로 완료」. 행 ID 에서 사유(필수, 2000자 이하)로 가는 맵. 그 행은 재고를 복구하지 않는다 |

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/claims/bulk-status HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "type": "예시값",
    "ids": [
        "예시값"
    ],
    "status": "예시값",
    "reject_reason": "예시값",
    "admin_memo": "예시값",
    "trackings": [
        "예시값"
    ],
    "completion": [
        "예시값"
    ],
    "completion.restore_stock_by_item": [
        "예시값"
    ],
    "completion.create_refund_request": true,
    "completion.unreturned": [
        "예시값"
    ]
}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| succeeded | array | `[31]` | 전이에 성공한 신청서 ID |
| payment_requested | array | `[34]` | 승인 지시가 추가결제 요청으로 우회된 신청서 ID (승인 후 결제 방식의 미수납 건) |
| skipped | array | `[{"id":35,"claim_number":"RT20260825-0947115036","message":"…"}]` | 건너뛴 신청서 `{id, claim_number, message}`. 없는 ID 는 `claim_number` 가 `null`. 도메인 거절은 그 사유 문구, 예상하지 못한 건별 실패(PG 환급, 완료 부수효과 복원 실패 등)는 일반 문구(`exceptions.claim_bulk_item_failed`)가 실린다 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "일괄 상태 변경을 처리했습니다.",
    "data": {
        "succeeded": [
            31
        ],
        "payment_requested": [
            34
        ],
        "skipped": [
            {
                "id": 35,
                "claim_number": "RT20260825-0947115036",
                "message": "반품반려 에서 반품승인 로는 상태를 변경할 수 없습니다."
            },
            {
                "id": 999999,
                "claim_number": null,
                "message": "해당 신청서를 찾을 수 없습니다."
            }
        ]
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.claims.update-status`)이 없거나, 대상 중 하나라도 권한 범위 밖인 경우 (`auth.scope_denied`, 전량 거부) |
| 422 | Unprocessable Entity | 요청 검증 실패 (어휘 밖 상태, `ids` 1~100건 위반, 송장 누락이나 중복, 완료 옵션 누락 등 — `errors`). 건별 전이 실패는 422 가 아니라 200 의 `skipped` 로 보고된다 |
| 500 | Internal Server Error | 처리 중 예외 (`messages.claims.operation_failed`, 원인 요약은 `errors.detail`) |

<!-- @generated:end -->

**설명**

여러 신청서를 한 번에 전이합니다. 게이트에 막힌 건은 건너뛰고 `skipped` 에 사유와 함께 보고합니다 — 하나가 막혀도 나머지는 되돌리지 않는 부분 성공 계약입니다. 부분 성공 계약은 예상하지 못한 건별 실패(반려 직후의 PG 환급, 완료 처리 중 쿠폰·재고·마일리지 복원 실패, 리스너 장애 등)에도 적용되어, 그 건은 일반 문구로 `skipped` 에 실리고 원인은 서버 로그에 남습니다. 앞서 처리된 건의 결과를 운영자가 잃지 않게 하려는 것입니다.

권한 범위는 목록과 같은 조건으로 먼저 셉니다 — 목록에 보이지 않는 신청서를 일괄로 건드리지 못하며, 하나라도 범위 밖이면 전량 403 입니다.

`payment_requested` 는 승인 지시가 결제 요청으로 우회된 신청서 목록입니다 — 승인됨과 결제 요청됨은 운영자에게 다른 결과라 따로 보고합니다. 전이 규칙(송장 요구, 단계 건너뛰기, 승인과 추가결제의 상호작용, 완료 분기)은 [단건 전이](#patch-apimodulessirsoft-ecommerceadminclaimtypeidstatus)와 같습니다.


### POST /api/modules/sirsoft-ecommerce/admin/claims/completion-preview
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.claims.completion-preview -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.claims.completion-preview`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ClaimController@completionPreview`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.claims.update-status`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| claim_type | body | string | 예 | — | 신청 유형 (`exchange`, `return` — 완료 처리 창은 교환, 반품 전용. 환불, 취소는 각자 다른 파이프라인이 소유한다) |
| create_refund_request | body | boolean | 예 | — | 창의 환불신청서 선택 상태 (지금 접수 `true`, 접수하지 않음 `false`). 기본값 없음(D26) |
| claims | body | array | 예 | min 1, max 100 | 대상 신청서 `[{id, item_ids?, restore_stock_by_item?, unreturned_item_ids?}]` (1~100건). `id` 정수 필수. `item_ids` 는 이번 라운드 완료 대상 상품 행(200건 이하, 그 신청서 소속만, 없으면 전체 — 상품 단위 진입점만 보낸다). `restore_stock_by_item` 은 상품 행 ID 에서 재고 복구 체크 상태(boolean)로 가는 맵. `unreturned_item_ids` 는 선교환 「미회수로 완료」로 고른 행(200건 이하) — 실행과 같게 완료 대상에 넣고 재고 복구 수에서는 빼며, 그 신청서의 후보(`unreturned_eligible_items`)가 아닌 ID 는 조용히 버린다 |

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/claims/completion-preview HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "claim_type": "예시값",
    "create_refund_request": true,
    "claims": [
        "예시값"
    ]
}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| claims | array | `[{"id":26,"claim_number":"RT20261010-0819150734","completable_item_ids":[16],…}]` | 신청서별 요약 `{id, claim_number, currency_code, completable_item_ids, completable_item_count, has_stock_restore_target, stock_restore_count, stock_discard_count, earn_recovery, coupon_restore, refund, unreturned_eligible_items}`. 금액은 원시값과 표기 문자열(`*_formatted`)을 함께 싣고, 표기 통화는 신청서 통화(없으면 주문 스냅샷 기준 통화)다. 필드별 규칙은 아래 설명 |
| claims[].refund | object | `{"applicable":true,"already_filed":false,"blocked_reason":null,"refund_amount":7500,…}` | 환불 접수 예고. `applicable` 은 `create_refund_request=true` 이고 접수가 성립할 때만 참. 거짓이면 `blocked_reason`(`claim_refund_request_exists` 이미 접수됨, `claim_refund_not_applicable` 환불 대상 없음 — 동일가 교환, 순추가 신청서, 완료 가능·완료된 상품이 없는 반품 등)으로 사유를 가른다 (교환, 반품 모두) |
| skipped | array | `[]` | 완료 가능으로 예고하지 않는 신청서 `{id, message}` — 찾지 못한 신청서(목록 일괄 선택과 실제 조회 사이의 시차), 그리고 받아야 할 청구액이 남은 미수납 신청서(완료 실행이 `claim_completion_payment_outstanding` 으로 거절하므로 같은 문구로 건너뛴다, 1.5.0). 오류가 아니라 보고다 |
| totals | object | `{"claim_count":1,"completable_item_count":1,"refund_amount_total":7500,…}` | 합계. 대상이 한 통화로 모일 때만 `currency_code` 와 표기 문자열이 서고, 섞이면 `null`(화면은 합계 표기를 접고 건별 금액만 보인다). `deducted_shipping_fee_total` 은 실제로 접수되는(`refund.applicable`) 신청서의 회수배송비 차감 합계 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "완료 처리 요약을 계산했습니다.",
    "data": {
        "claims": [
            {
                "id": 26,
                "claim_number": "RT20261010-0819150734",
                "currency_code": "JPY",
                "completable_item_ids": [
                    16
                ],
                "completable_item_count": 1,
                "has_stock_restore_target": false,
                "stock_restore_count": 0,
                "stock_discard_count": 1,
                "earn_recovery": false,
                "coupon_restore": false,
                "refund": {
                    "applicable": true,
                    "already_filed": false,
                    "blocked_reason": null,
                    "refund_amount": 7500,
                    "refund_points_amount": 0,
                    "deducted_shipping_fee": 3000,
                    "refund_amount_formatted": "¥7,500",
                    "refund_points_amount_formatted": "¥0",
                    "deducted_shipping_fee_formatted": "¥3,000"
                },
                "unreturned_eligible_items": []
            }
        ],
        "skipped": [],
        "totals": {
            "claim_count": 1,
            "completable_item_count": 1,
            "refund_amount_total": 7500,
            "refund_points_amount_total": 0,
            "currency_code": "JPY",
            "refund_amount_total_formatted": "¥7,500",
            "refund_points_amount_total_formatted": "¥0",
            "deducted_shipping_fee_total": 3000,
            "deducted_shipping_fee_total_formatted": "¥3,000"
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.claims.update-status`)이 없거나, 대상 중 하나라도 권한 범위 밖인 경우 (`auth.scope_denied`) |
| 422 | Unprocessable Entity | `claim_type` 이 교환, 반품이 아님(`validation.claims.type.in`), `claims` 누락이나 빈 배열(`preview_claims.required`), 100건 초과(`preview_claims.max`), `item_ids` 200건 초과(`items.max`)나 그 신청서 소속이 아닌 행(`items.not_in_claim`), `create_refund_request` 누락(`completion.create_refund_request_required`) (`errors`). 없는 신청서 ID 라도 `item_ids` 를 함께 실으면 소속 검증이 먼저 걸려 422 |
| 500 | Internal Server Error | 처리 중 예외 (`messages.claims.operation_failed`, 원인 요약은 `errors.detail`) |

<!-- @generated:end -->

**설명**

완료 처리 창(D26)이 실행 전에 보여 줄 값 — 건별 환불 예정액, 재고 복구와 폐기 건수, 적립 회수, 쿠폰 복원 여부 — 을 계산하는 단일 출처입니다. DB 를 바꾸지 않습니다. 목록 일괄, 상품 단위, 상세 버튼 세 입구가 같은 창을 열고 이 응답을 씁니다.

- **표기 통화**: 신청서의 통화(교환, 반품 `currency_code`)이고, 없으면 주문 스냅샷의 기준 통화입니다 — 소수 자릿수, 절사도 스냅샷이 정합니다(행마다 `currency_code` 로 확인할 수 있습니다).
- **`totals.deducted_shipping_fee_total`**: 이번 라운드에 실제로 접수되는 신청서의 회수배송비 차감 합계로, 창의 「함께 실행되는 처리」 요약이 이 값을 그립니다. `create_refund_request=false` 면 접수가 없으므로 0 이고 표기는 `null` 입니다.
- **`has_stock_restore_target`**: 요청의 체크 상태 기준으로 「이 신청서에 재고를 복구할 상품이 하나라도 있는가」를 답합니다. 실제 복구는 완료 실행이 이번 라운드 대상만 수행합니다. 창의 「함께 실행되는 처리」 요약은 이 값이 아니라 건수(`stock_restore_count`, `stock_discard_count`)를 그리고, 그 줄의 노출은 `completable_item_count` 합이 0 보다 큰지로 판정합니다 — 전건을 해제해도 「0복구 N폐기」가 남아야 폐기 예고가 화면에서 사라지지 않기 때문입니다. `has_stock_restore_target` 은 목록 창이 소비하지 않으며, 신청서 단위로 재고 축을 접을지 판단해야 하는 화면(상세)이 씁니다.
- **재고 맵 두 번 호출**: `claims[].restore_stock_by_item` 의 키는 상품 행 ID 이고, 그 목록은 이 응답의 `completable_item_ids` 에만 있습니다. 없는 키는 「복구 안 함」으로 읽으므로, 상품 행을 아직 모르는 첫 호출은 빈 맵으로 보내고 응답을 받은 뒤 실제 체크 상태로 한 번 더 호출해야 요약이 화면의 체크와 일치합니다.
- **환불 불성립 사유를 가르는 이유**: 사유 없이 `applicable: true` + `refund_amount: 0` 으로 답하면 창은 「0원 접수」를 예고하는데 실제 접수는 422 가 되어 미리보기와 실행이 갈립니다.
- **교환의 환불 예정액**: 완료됐다고 가정한 상품까지 포함해 접수 산식과 같은 식으로 계산합니다 — 창 금액과 실제 접수액이 갈리지 않습니다.
- **없는 신청서**: 오류가 아니라 `skipped` 로 보고합니다. 예: `"skipped": [{"id": 999999, "message": "해당 신청서를 찾을 수 없습니다."}]`
- **미수납 신청서**: 추가결제 방식인데 받아야 할 청구액이 남았으면 완료 실행(`complete`)이 거절하므로, 미리보기도 `claims` 에 넣지 않고 `skipped` 에 같은 거절 문구로 보고합니다(1.5.0). 예: `"skipped": [{"id": 35, "message": "미수납 청구액이 남아 있어 완료할 수 없습니다. 결제 완료 후 다시 완료해 주세요."}]`


### GET /api/modules/sirsoft-ecommerce/admin/claims/{claimNumber}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.claims.show-by-number -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.claims.show-by-number`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ClaimController@showByNumber`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.claims.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| claimNumber | path | string | 예 | — | 클레임 번호 (`EX…` 교환, `RT…` 반품, `RF…` 환불, `CN…` 취소. 접두는 운영자 설정을 따르며 유형 해석은 서버가 한다) |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/claims/{claimNumber} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: 상세 화면 봉투 (`data` 직속)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| claim | object | `{"id":26,"claim_number":"RT20261010-0819150734",…}` | 신청서 상세 ([ClaimResource](#claim-resource) 상세 표현에 관리자 확장 필드와 교환, 반품 결제 블록을 더한 것 — 유형 스코프 상세 `GET {claimType}/{id}` 의 `claim` 과 같은 표현. 취소는 취소 표현) |
| claim_path_segment | string\|null | `returns` | 유형 스코프 API 경로 세그먼트 (`exchanges`, `returns`, `refunds`, 취소는 `null`). 화면이 상태 전이, 송장, 금액 요청 URL 을 만들 때 이 값을 쓴다 |
| abilities | object | `{"can_create":true,"can_update_status":true,"can_update_amounts":true,"can_execute_refund":true}` | 화면 버튼 게이트 (목록 응답과 같은 매핑) |
| complete_defaults | object | `{"create_refund_request":true,"restore_stock":true}` | 완료 처리 창(D26)의 초기 선택값 (설정 `claim.complete_defaults`). 완료 처리를 자동으로 수행하지 않는다 |
| progress_steps | array | `[{"value":"requested","label":"반품신청","state":"done","icon":"status-request","variant":"secondary"}]` | 진행단계 칸 `{value, label, state, icon, variant}`. `state` 는 `done` 지나감, `current` 현재, `upcoming` 남음, `off_path` 이탈(보류, 반려, 철회). `icon` 은 상태 Enum `icon()` 의 아이콘 의미 토큰(상태 뱃지 `status_icon` 과 같은 값), `variant` 는 상태 뱃지와 같은 색 팔레트. 칸 구성 규칙과 토큰 어휘는 아래 설명 |
| collection_lane | array\|null | `null` | 선교환의 「회수」 줄 — 수량 기준 회수 진행(송장마다 행이 갈려도 개수로 센다), 반송 기한, 지연 (일반 교환, 반품은 `null`) |
| redelivery_address_differs | boolean\|null | `null` | 최종 재발송지가 주문 배송지와 다른지(D14 「배송지 다름」 뱃지). 저장된 두 주소의 비교로 도출하며 별도 컬럼이 없다. 스냅샷에 없는 칸(도시, 주 칸이 생기기 전에 저장된 신청서의 `city`, `state`)은 비교하지 않는다. 재발송 축이 없는 유형은 `null` — `false`(같다)와 구분된다 |
| carriers | array | `[{"value":1,"label":"CJ대한통운","code":"cj","type":"domestic","tracking_url":"…"}]` | 회수, 재발송 송장의 택배사 선택지. 형태는 `admin/shipping-carriers/active` 와 같다 (환불, 취소는 빈 배열) |
| order | object\|null | `{"id":472,"order_number":"20261010-0819091587",…}` | 결제 정보 섹션(D17-③)이 그리는 원 주문의 결제 축 (결제수단 카드, 금액 행 세트). 주문 옵션, 배송, 주소는 싣지 않는다 — 실리는 키는 아래 설명의 order 축 표 |
| settlement | object\|null | `{"refund_amount":7500,"deducted_shipping_fee":3000,…}` | 「이 클레임의 정산」의 지금 완료 처리하면 접수될 환불 예정. 완료 처리 창 미리보기와 같은 경로에서 계산한다 (교환, 반품만. 환불신청서는 자기 금액이 헤더 컬럼이라, 취소는 이미 실행된 환불이라 `null`). 키는 아래 설명의 settlement 축 표 |
| pending_refund | object\|null | `null` | 「환불 미접수」(D9) — 완료됐는데 환불신청서가 없고 환불액이 0 보다 클 때만 `{amount, amount_formatted, item_count}`. 상단 배너, 완료 카드, [환불신청서 접수] 버튼이 같은 값을 읽는다 |
| linked_claims | object | `{"source":null,"refunds":[],"latest_refund":null,"result_cancel":null}` | 연결 신청서 (원 신청서 `source`, 후속 환불신청서 `refunds`, 최신 환불 `latest_refund`, 처리 결과 취소 내역 `result_cancel`). 같은 주문의 신청서만 싣는다. 유형별 채움과 항목 키는 아래 설명 |
| reason_options | array | `[{"value":"changed_mind","label":"단순 변심","fault_type":"customer"}]` | 신청 내용 수정의 사유 선택지 (그 유형의 활성 사유 전부, 판매자 귀책 포함) |
| on_behalf | object | `{"can_withdraw":false,"can_edit":false}` | 고객 요청 대리 철회(S14)와 신청 내용 수정(S15) 버튼의 게이트. 단계 경계는 고객 철회와 같고 출처(판매자 접수)는 보지 않는다 — `claim.is_withdrawable`, `claim.is_editable` 은 구매자 게이트라 운영자 버튼에 쓰지 않는다 (취소는 둘 다 `false`) |
| transition_options | array | `[]` | 「신청서 상태 변경」 칸의 선택지 `{value, label}`. 심사 어휘(결제 요청, 승인, 보류, 반려) 중 지금 상태에서 갈 수 있는 것만이고, 교환, 반품은 그중 눌러도 거절될 값을 싣지 않는다 — 고객이 낼 돈이 없는 신청서의 `payment_pending`(→ `claim_payment_not_required`), 승인 후 결제가 아닌 미수납 건의 `approved`(→ `claim_payment_outstanding`), 상품 행 상태가 막는 전이(예: 상품 일부가 신청서보다 앞선 건의 `rejected` → `claim_transition_not_allowed`). 회수, 발송 단계는 상품 칸, 완료는 [완료 처리] 가 입구라 여기 서지 않는다. 취소는 빈 배열 |
| completable_item_count | integer | `1` | 지금 완료할 수 있는 신청 상품 수 — 완료 절차가 대상으로 삼는 상품과 같은 판정(반품은 회수중, 회수도착, 교환은 발송중, 발송도착). [완료 처리] 버튼은 이 값이 0 이면 꺼지고(선교환은 `unreturned_eligible_count` 가 있으면 켜진다) 안내 건수도 이 값이다. 환불, 취소는 0 |
| unreturned_eligible_count | integer | `0` | 선교환에서 「미회수로 완료」 할 수 있는 행 수. 완료할 행이 0 이어도 이 값이 있으면 [완료 처리] 가 켜진다(D3) |
| exchange_mode_abilities | object\|null | `null` | 「진행 방식」 줄의 전환 버튼 게이트 `{can_set_advance, can_set_standard, blocked_reason, advance_enabled, collection_due_days}`. 서비스가 실제로 거절하는 조건과 같은 판정이다 (교환이 아니면 `null`) |
| charge_methods | array | `[{"value":"pay_on_request","label":"신청 시 결제"}]` | 청구 방식 선택지(D18). 허용 목록은 설정 `claim.allowed_charge_methods` 가 정한다 (환불, 취소는 빈 배열) |
| refund_methods | array | `[]` | 환불 수단 선택지(`RefundMethodEnum`, 환불신청서에만 있고 그 밖은 빈 배열). 그 주문에서 쓸 수 없는 수단은 뺀다 — PG 환불이 불가능한 주문은 `pg`, 비회원 주문과 마일리지 기능이 꺼진 상점의 현금 환불(이 신청서의 `refund_amount` > 0)은 `points`(「마일리지로 환불」) |
| cancellable | object\|null | `null` | 취소 가능 금액 산정 결과(D19). 환불신청서에만 있으며 그 신청서 문맥(자기 자신을 선점 집계에서 제외)으로 계산한다. 형태는 [cancellable-amount](#get-apimodulessirsoft-ecommerceadminordersordercancellable-amount) 응답의 `cancellable` 과 같다 — 두 응답이 같은 지점에서 만들어진다 |
| attachment_settings | object\|null | `{"max_images":5,"image_max_size_kb":2048,…}` | 첨부 상한과 허용 확장자. 화면이 리터럴로 적으면 운영자가 설정을 바꾼 순간 화면과 서버가 갈려 이유 없는 422 만 남으므로 이 값을 읽는다 (취소는 첨부 축이 없어 `null`) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "신청서를 조회했습니다.",
    "data": {
        "claim": {
            "id": 26,
            "claim_number": "RT20261010-0819150734",
            "claim_type": "return",
            "claim_type_label": "반품",
            "order_id": 472,
            "order_number": "20261010-0819091587",
            "status": "collecting",
            "status_label": "반품회수중",
            "status_variant": "primary",
            "status_icon": "status-pickup",
            "is_final": false,
            "is_withdrawable": false,
            "is_editable": false,
            "can_pay": true,
            "reason_code": "size_mismatch",
            "reason_label": "사이즈가 맞지 않음",
            "...": "(55개 키 생략, 총 71개)"
        },
        "claim_path_segment": "returns",
        "abilities": {
            "can_create": true,
            "can_update_status": true,
            "can_update_amounts": true,
            "can_execute_refund": true
        },
        "complete_defaults": {
            "create_refund_request": true,
            "restore_stock": true
        },
        "progress_steps": [
            {
                "value": "requested",
                "label": "반품신청",
                "state": "done",
                "icon": "status-request",
                "variant": "secondary"
            },
            {
                "value": "approved",
                "label": "반품승인",
                "state": "done",
                "icon": "status-approved",
                "variant": "info"
            },
            "... (총 6건 중 2건 표시)"
        ],
        "collection_lane": null,
        "redelivery_address_differs": null,
        "carriers": [
            {
                "value": 1,
                "label": "CJ대한통운",
                "code": "cj",
                "type": "domestic",
                "tracking_url": "https://trace.cjlogistics.com/next/tracking.html?wblNo={tracking_number}"
            },
            {
                "value": 2,
                "label": "한진택배",
                "code": "hanjin",
                "type": "domestic",
                "tracking_url": "https://www.hanjin.com/kor/CMS/DeliveryMgr/WaybillResult.do?wblnb={tracking_number}"
            },
            "... (총 12건 중 2건 표시)"
        ],
        "order": {
            "id": 472,
            "order_number": "20261010-0819091587",
            "base_currency": "JPY",
            "payment_currency": "JPY",
            "is_cross_currency": false,
            "...": "(28개 키 생략, 총 33개)"
        },
        "settlement": {
            "refund_amount": 7500,
            "refund_amount_formatted": "¥7,500",
            "refund_points_amount": 0,
            "refund_points_amount_formatted": "¥0",
            "deducted_shipping_fee": 3000,
            "...": "(10개 키 생략, 총 15개)"
        },
        "pending_refund": null,
        "linked_claims": {
            "source": null,
            "refunds": [],
            "latest_refund": null,
            "result_cancel": null
        },
        "reason_options": [
            {
                "value": "changed_mind",
                "label": "단순 변심",
                "fault_type": "customer"
            },
            {
                "value": "size_mismatch",
                "label": "사이즈가 맞지 않음",
                "fault_type": "customer"
            },
            "... (총 9건 중 2건 표시)"
        ],
        "on_behalf": {
            "can_withdraw": false,
            "can_edit": false
        },
        "transition_options": [],
        "completable_item_count": 1,
        "unreturned_eligible_count": 0,
        "exchange_mode_abilities": null,
        "charge_methods": [
            {
                "value": "pay_on_request",
                "label": "신청 시 결제"
            },
            {
                "value": "pay_on_approval",
                "label": "승인 후 결제"
            },
            "... (총 3건 중 2건 표시)"
        ],
        "refund_methods": [],
        "cancellable": null,
        "attachment_settings": {
            "max_images": 5,
            "image_max_size_kb": 2048,
            "image_max_size_mb": 2,
            "allowed_extensions": [
                "jpeg",
                "jpg",
                "... (총 5건 중 2건 표시)"
            ],
            "accept": ".jpeg,.jpg,.png,.gif,.webp"
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.claims.read`)이 없거나, 신청서가 속한 주문이 운영자의 권한 범위 밖인 경우 (`auth.scope_denied`) |
| 404 | Not Found | 그 번호의 신청서가 없는 경우 (`exceptions.claim_not_found`). 교환, 반품, 환불, 취소 네 유형을 모두 찾으므로 취소 번호는 404 가 아니다 |
| 500 | Internal Server Error | 처리 중 예외 (`messages.claims.operation_failed`, 원인 요약은 `errors.detail`) |

<!-- @generated:end -->

**설명**

클레임 번호로 신청서 상세를 조회합니다. 관리자 상세 화면(`/admin/ecommerce/claims/{claimNumber}`)의 진입 경로이며, 번호에서 유형을 읽어내는 일은 서버가 합니다 — 채번 접두는 운영자가 바꿀 수 있어 화면이 추측하면 규칙의 두 번째 출처가 됩니다. `data.claim` 은 유형 스코프 상세(`GET {claimType}/{id}`)와 같은 표현이고(관리자 확장 필드는 [그 절](#get-apimodulessirsoft-ecommerceadminclaimtypeid)), 그 위에 상세 화면이 쓰는 봉투 축이 더해집니다.

이 봉투가 그 값들의 전달 통로인 이유는 게이트 폭입니다. 설정 조회와 배송사 목록은 `sirsoft-ecommerce.settings.read`, 주문 상세는 `sirsoft-ecommerce.orders.read` 게이트라, 클레임 권한만 가진 관리자(기본 역할 `manager`)가 화면에서 직접 부르면 403 이 되어 값이 조용히 빕니다(완료 기본값은 계약 기본값으로 되돌아가고, 택배사 드롭다운과 결제 정보 탭이 빈 채로 열립니다).

**취소 번호(`CN…`)**

취소도 같은 경로로 열립니다 — 주문 상세 클레임 내역과 클레임 목록 취소 탭의 신청번호가 이 화면으로 이어집니다. 취소에는 전이, 송장, 청구, 환불 실행 축이 없어 봉투의 그 자리가 빕니다(`claim_path_segment: null`, `carriers`·`charge_methods`·`refund_methods`·`transition_options` 빈 배열, `settlement`·`cancellable`·`attachment_settings` `null`, `on_behalf` 둘 다 `false`). `data.claim` 은 취소 표현(`cancel_type`, `refund_status`, `refund_amount`, `cancelled_at_formatted` — 환불 축은 취소 발 환불 행에서 읽는다)이고 `progress_steps` 는 취소 상태 Enum 의 두 칸(신청 → 완료)입니다. 활동 로그(`/logs`)는 취소 행 자신의 이력에 취소 발 환불 행의 이력을 합쳐 돌려줍니다(추가결제, 첨부 축은 없다).

취소 상품을 나중에 다시 판매 상태로 되살렸으면(주문, 상품 재활성) `data.claim` 에 재활성 축이 더해집니다 — `reactivated_at`(ISO), `reactivated_at_formatted`, `reactivated_quantity`(되살린 수량), `total_cancel_quantity`(이 취소로 빠진 수량), `is_partially_reactivated`. 취소, 환불 기록은 지우지 않습니다. 이 축은 관리자 응답에만 실리고 구매자 신청서 상세(`user/claims/{claimNumber}`)에는 없습니다.

**운송장 묶음 (`data.claim.tracking_groups`)**

배송 정보 탭의 운송장 묶음입니다. 방향(`collection`, `redelivery`)마다 `[{key, direction, no_tracking, carrier_id, carrier_name, tracking_number, tracking_url, items[{claim_item_id, product_name, option_name, quantity, status_label, arrived}], all_arrived, can_deliver, blocked_reason}]` 이고, 송장 없이 도착한 행은 `no_tracking: true` 묶음으로 섭니다. 환불, 취소는 `null` 입니다. 구매자 응답에는 관리자 전용 필드(`can_deliver`, `blocked_reason`)가 빠집니다.

**order 축 (`data.order`)**

결제 정보 섹션이 그리는 축과 주문 식별, 통화 축만 싣습니다. 값은 `OrderResource` 가 만든 것을 그대로 옮기므로 주문 상세와 같은 문자열로 보입니다.

| 필드 | 설명 |
| --- | --- |
| `order_status` · `is_partially_cancelled` | 적립예정 행의 노출 조건 |
| `id` · `order_number` | 주문 식별. 결제 정보 섹션은 읽지 않으며, 이 봉투를 소비하는 화면이 원 주문을 가리킬 때 쓴다 |
| `base_currency` · `payment_currency` · `is_cross_currency` | 주문 레벨 통화. 결제 통화 병기 여부는 결제행 단위(`payments[].is_cross_currency`)가 판정하므로 결제 카드는 이 세 값을 읽지 않는다 |
| `payments` | 결제수단 카드 ([OrderPaymentResource](orders.md)) |
| `subtotal_amount_formatted` · `total_shipping_amount_formatted` · `total_discount_amount(_formatted)` · `total_product_coupon_discount_amount(_formatted)` · `total_order_coupon_discount_amount(_formatted)` · `shipping_discount_amount(_formatted)` · `total_code_discount_amount(_formatted)` · `total_points_used_amount(_formatted)` · `total_deposit_used_amount(_formatted)` · `total_paid_amount_formatted` | 금액 행 세트. 주문 쿠폰, 배송비 쿠폰 할인 줄이 없으면 내역이 최종 결제금액과 맞지 않는다 |
| `total_cancelled_amount(_formatted)` · `total_refunded_amount(_formatted)` · `total_refunded_points_amount(_formatted)` · `total_refunded_mileage_credit_amount(_formatted)` | 누적 취소, 환불 블록. 환불 행은 **클레임 발 환불에서만** 0 을 넘는다 (취소 발은 취소금액 행이 담당). `total_refunded_mileage_credit_amount` 는 현금 환불 중 「마일리지로 환불」로 지급한 몫(결제 정보의 「그중」 줄) |
| `total_tax_amount_formatted` · `total_vat_amount_formatted` · `total_earned_points_amount` · `total_earned_points_amount_formatted` | 과세, 부가세, 적립예정. 적립 표기(`…_formatted`, 예 `1,234P`)는 주문 응답과 같은 공용 포맷터가 만들며 단위 글자는 다국어 키를 따른다 — 화면이 숫자에 'P' 를 붙이지 않는다 |

**settlement 축 (`data.settlement`)**

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| refund_amount / refund_amount_formatted | number / string | `55000` / `55,000원` | 지금 완료 처리하면 접수될 환불 예정액 |
| refund_points_amount / refund_points_amount_formatted | number / string | `0` / `0원` | 환불 예정 마일리지 (주문 때 쓴 마일리지 반환분 — 화면 문구 「사용 마일리지 반환」) |
| deducted_shipping_fee / deducted_shipping_fee_formatted | number / string | `3000` / `3,000원` | 환불금 차감 방식일 때 환불액에서 이미 빠진 회수배송비 |
| refund_product_amount / refund_product_amount_formatted | number\|null / string\|null | `41000` / `41,000원` | 환불 예정액의 상품 몫 (반품만 — 교환은 `null`). 합계만으로는 그 금액의 근거를 알 수 없어 가산 축을 함께 낸다 |
| refund_shipping_amount / refund_shipping_amount_formatted | number\|null / string\|null | `0` / `0원` | 환불 예정액의 배송비 몫 (반품만 — 교환은 `null`) |
| blocked_reason | string\|null | `claim_refund_request_exists` | 접수 불가 사유. `claim_refund_request_exists` 이미 접수됨, `claim_refund_not_applicable` 환불 대상 없음 — 둘은 뜻이 달라 화면이 구분해 알린다 |
| already_filed | boolean | `false` | 이 신청서에 살아 있는 환불신청서가 있는지 |
| earn_recovery | boolean | `true` | 완료 시 적립 예정분이 사라지는지 — 회원 주문이고, 완료 대상 중 **아직 적립이 나가지 않은** 주문옵션이 있을 때만 `true`. 이미 적립된 상품은 완료해도 되돌리지 않으므로 `false` |
| restored_coupons | array\|null | `[]` | 지금 완료 처리하면 고객 쿠폰함으로 돌아갈 쿠폰 `[{coupon_name, target_type, discount_amount, discount_amount_formatted, …}]`. 이 주문에 쓰인 쿠폰만 담고, 다른 주문에 쓴 쿠폰·만료된 쿠폰·자동 적용 쿠폰은 뺀다. 일부만 반품해 돌아갈 쿠폰이 없으면 빈 배열, 교환이거나 접수할 환불이 없으면(`blocked_reason` 있음) `null` |
| currency_code | string | `KRW` | 표기 통화 (거래 시점 동결) |

**linked_claims 채움**

교환, 반품은 이 신청서에서 생긴 환불신청서 전부(출처 축 `refund_source_type`, `refund_source_id` — 반려, 철회 후 재접수 이력 포함, id 오름차순)를 `refunds` 에 싣습니다. 환불은 원 신청서(`source` — 반품, 교환, 구형 취소 출처일 때)와 처리 결과 취소 내역(`result_cancel`)을, 취소는 원 신청서(= 환불신청서)를 싣습니다. 항목 키는 `claim_type`, `claim_type_label`, `claim_number`, `status`, `status_label`, `status_variant`, `status_icon`, `is_live`(반려, 철회된 환불이면 `false`), `requested_at_formatted`, `detail_url` 이고, 환불이면 `refund_method`, `refund_method_label`, `refund_total`, `refund_total_formatted`, `mc_refund_total`, `refunded_at_formatted` 가 더해집니다. `detail_url` 은 보는 사람에 맞는 경로입니다(관리자 `/admin/ecommerce/claims/…`, 회원 `/mypage/claims/…`, 비회원 `{shop}/guest/claims/…`). 목록 응답에는 싣지 않습니다(행마다 쿼리가 늘어난다).

예:

```json
{"source": null, "refunds": [{"claim_number": "RF…", "status": "completed", "is_live": true, "detail_url": "…", "refund_method_label": "PG사 환불", "refund_total_formatted": "24,000원"}], "latest_refund": {"…": "…"}, "result_cancel": null}
```

**progress_steps 칸 구성**

순서는 유형별 상태 Enum 이 소유합니다(교환 11칸, 반품 8칸, 환불 4칸이 최대). 두 가지가 그 순서를 신청서에 맞게 추립니다.

- **결제 두 칸**(`payment_pending`, `paid`)은 **결제형 청구**(신청 시 결제, 승인 후 결제)에서만 실립니다. 청구액이 있어도 환불금 차감이면 결제 창이 열리지 않으므로 그 두 칸이 빠집니다 — 금액만 보면 배송비 차감 건에 영영 지나가지 않는 칸이 남습니다.
- **보류, 반려, 철회**는 순서 안에 없습니다. 흐름을 따라가는 단계가 아니라 멈추는 사건이라 마지막에 `state: "off_path"` 칸 하나로 붙고, 그때 순서 안에는 `current` 가 없습니다.

도달 지점은 현재 상태의 위치와 신청서가 박아 둔 시각(승인, 회수도착, 재발송도착, 완료) 중 더 나아간 쪽입니다 — 이탈 상태에서는 현재 상태만으로 어디까지 갔는지 알 수 없기 때문입니다. `variant` 는 `success`, `warning`, `info`, `primary`, `secondary`, `danger`, `dark` 중 하나이고 화면은 칸 색을 이 값으로만 고릅니다. `label` 은 표시 시점 로케일입니다.

이 배열은 회원, 비회원 상세(`user/claims/{claimNumber}`, `guest/orders/{orderNumber}/claims/{claimNumber}`)도 **같은 자리(`data.progress_steps`)에 같은 규칙으로** 받습니다 — 한 곳(`ClaimProgressSteps`)이 만듭니다.

**아이콘 의미 토큰 어휘**

클레임 상태 Enum 4종과 주문 상태 Enum(`OrderStatusEnum::icon()`, [orders.md](orders.md) 의 `order_status_icon`, `progress_steps`, `option_status_icon`, `status_summary`)이 함께 쓰는 어휘입니다(21종 — 클레임 15 + 주문 전용 6). 백엔드는 아이콘 라이브러리를 알지 않습니다. 토큰을 실제 글리프로 바꾸는 표는 아이콘 세트를 소유한 템플릿의 Icon 컴포넌트가 가지며(번들 템플릿은 Font Awesome 6 Free 로 해석), 어휘 밖 토큰이나 표가 없는 템플릿에서는 그 자리가 빈 네모로 그려집니다.

| 토큰 | 단계 | 번들 템플릿 글리프 |
| --- | --- | --- |
| `status-request` | 신청 접수 | `file-lines` |
| `status-payment-pending` | 결제 대기 | `credit-card` |
| `status-paid` | 결제 완료 | `money-bill` |
| `status-approved` | 승인 | `thumbs-up` |
| `status-on-hold` | 보류 | `pause` |
| `status-rejected` | 반려 | `ban` |
| `status-pickup-ready` | 회수 준비 | `box-open` |
| `status-pickup` | 회수 중 | `truck` |
| `status-received` | 회수 도착 | `warehouse` |
| `status-dispatch-ready` | 재발송 준비 | `box` |
| `status-dispatch` | 재발송 중 | `truck-fast` |
| `status-delivered` | 재발송 도착 | `house` |
| `status-completed` | 완료 | `circle-check` |
| `status-withdrawn` | 철회 | `rotate-left` |
| `status-processing` | 처리 중(환불 PG 요청) | `hourglass-half` |
| `status-preparing` | 상품준비중 (주문) | `boxes-packing` |
| `status-cancelled` | 주문취소 (주문) | `circle-xmark` |
| `status-exchange` | 교환진행중 (주문) | `right-left` |
| `status-return` | 반품진행중 (주문) | `reply` |
| `status-exchanged` | 교환완료 (주문) | `arrows-rotate` |
| `status-returned` | 반품완료 (주문) | `box-archive` |


### GET /api/modules/sirsoft-ecommerce/admin/claims/{claimNumber}/logs
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.claims.logs -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.claims.logs`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ClaimController@logs`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.claims.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| claimNumber | path | string | 예 | — | 클레임 번호 (교환, 반품, 환불, 취소. 유형 해석은 서버가 한다) |
| per_page | query | integer | 아니오 | min 1, max 100 | 페이지당 항목 수 (기본 10) |
| sort_order | query | string | 아니오 | — | 정렬 방향 (`asc`, `desc` — 기본 `desc`) |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/claims/{claimNumber}/logs?per_page=1&sort_order=%EC%98%88%EC%8B%9C%EA%B0%92 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_목록 응답: 코어 `ActivityLogResource` 컬렉션 (`data.data[]` + `data.links` + `data.meta`)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `207040` | 활동 로그 ID |
| log_type | string | `admin` | 로그 분류 (`admin`, `user`, `system`) |
| log_type_label | string | `관리자` | 로그 분류 라벨 |
| loggable_type | string | `return` | 로그 대상 (신청서 유형, 추가결제, 첨부). 신청서는 morph map 의 짧은 값(`exchange`, `return`, `refund`, `cancel`), 추가결제와 첨부는 map 에 없어 클래스 전체 이름으로 저장된다 |
| loggable_type_display | string | `return` | 로그 대상 표시 이름 |
| loggable_id | integer | `26` | 로그 대상 ID |
| action | string | `claim_return.status_change` | 활동 키 (`{대상}.{행위}`) |
| action_label | string | `상태 변경` | 활동 라벨 |
| localized_description | string | `반품 신청서 상태 변경 (RT20261010-0819150734)` | 현재 로케일로 해석한 설명 |
| description_key | string | `sirsoft-ecommerce::activity_log.description.claim_return_status_change` | 설명 문구의 다국어 키 |
| properties | object | `{"claim_type":"return","previous_status":"requested","new_status":"collecting"}` | 활동 시점의 부가 정보 (활동마다 키가 다르다) |
| changes | array\|null | `null` | 단건 수정의 변경 내역 `[{field, old, new}]` |
| bulk_changes | array\|null | `null` | 일괄 수정의 변경 내역 |
| has_changes | boolean | `false` | 변경 내역이 있는지 |
| actor_name | string | `관리자` | 작업자 이름. 사람이 누르지 않은 자동 전이는 「시스템」 |
| user | object | `{"uuid":null,"name":"시스템"}` | 작업자 `{uuid, name, email}` |
| ip_address | string\|null | `10.10.10.1` | 요청 IP |
| created_at | string | `2026-10-10 17:19:15` | 기록 일시 (보는 사람 시간대) |
| is_owner | boolean | `false` | 보는 사람이 작업자 본인인지 |
| abilities | object | `{"can_read":true,"can_delete":true}` | 로그 단위 동작 권한 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "활동 로그를 조회했습니다.",
    "data": {
        "data": [
            {
                "id": 207040,
                "log_type": "admin",
                "log_type_label": "관리자",
                "loggable_type": "return",
                "loggable_type_display": "return",
                "loggable_id": 26,
                "action": "claim_return.status_change",
                "action_label": "상태 변경",
                "localized_description": "반품 신청서 상태 변경 (RT20261010-0819150734)",
                "description_key": "sirsoft-ecommerce::activity_log.description.claim_return_status_change",
                "properties": {
                    "claim_type": "return",
                    "previous_status": "requested",
                    "new_status": "collecting"
                },
                "changes": null,
                "bulk_changes": null,
                "has_changes": false,
                "actor_name": "관리자",
                "user": {
                    "uuid": "a2ee133d-646e-471c-8d18-df6ceafa834a",
                    "name": "관리자",
                    "email": "admin@example.com"
                },
                "ip_address": "10.10.10.1",
                "created_at": "2026-10-10 17:19:15",
                "is_owner": false,
                "abilities": {
                    "can_read": true,
                    "can_delete": true
                }
            },
            {
                "id": 207039,
                "log_type": "user",
                "log_type_label": "사용자",
                "loggable_type": "return",
                "loggable_type_display": "return",
                "loggable_id": 26,
                "action": "claim_return.request",
                "action_label": "신청 접수",
                "localized_description": "반품 신청 접수 (RT20261010-0819150734)",
                "description_key": "sirsoft-ecommerce::activity_log.description.claim_return_request",
                "properties": {
                    "claim_type": "return",
                    "status": "requested"
                },
                "changes": null,
                "bulk_changes": null,
                "has_changes": false,
                "actor_name": "시스템",
                "user": {
                    "uuid": null,
                    "name": "시스템"
                },
                "ip_address": "10.0.0.5",
                "created_at": "2026-10-08 13:43:09",
                "is_owner": false,
                "abilities": {
                    "can_read": true,
                    "can_delete": true
                }
            }
        ],
        "links": {
            "first": "https://api.example.com/api/modules/sirsoft-ecommerce/admin/claims/RT20261010-0819150734/logs?page=1",
            "last": "https://api.example.com/api/modules/sirsoft-ecommerce/admin/claims/RT20261010-0819150734/logs?page=1",
            "prev": null,
            "next": null
        },
        "meta": {
            "current_page": 1,
            "from": 1,
            "last_page": 1,
            "links": [
                {
                    "url": null,
                    "label": "pagination.previous",
                    "page": null,
                    "active": false
                },
                {
                    "url": "https://api.example.com/api/modules/sirsoft-ecommerce/admin/claims/RT20261010-0819150734/logs?page=1",
                    "label": "1",
                    "page": 1,
                    "active": true
                },
                "... (총 3건 중 2건 표시)"
            ],
            "path": "https://api.example.com/api/modules/sirsoft-ecommerce/admin/claims/RT20261010-0819150734/logs",
            "per_page": 2,
            "to": 2,
            "total": 2
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.claims.read`)이 없거나, 신청서가 속한 주문이 운영자의 권한 범위 밖인 경우 (`auth.scope_denied`) |
| 422 | Unprocessable Entity | `per_page` 가 1~100 밖이거나 `sort_order` 가 `asc`, `desc` 가 아닌 경우 (`errors`) |
| 404 | Not Found | 그 번호의 신청서가 없는 경우 (`exceptions.claim_not_found`) |
| 500 | Internal Server Error | 처리 중 예외 (`messages.claims.operation_failed`, 원인 요약은 `errors.detail`) |

<!-- @generated:end -->

**설명**

신청서 한 건의 활동 로그를 조회합니다. 신청서 자신뿐 아니라 그 신청서의 **추가결제, 첨부**에 남은 로그까지 한 목록으로 합칩니다 — 운영자에게는 셋이 같은 신청서의 이력입니다. 환불신청서는 추가결제 축이 없어 첨부만 합치고, 취소 번호면 추가결제, 첨부 축 대신 취소 발 환불 행의 이력(환불 실행, 완료)을 합칩니다. 항목 구조는 [활동 로그 시스템](../../../../../docs/backend/activity-log.md) 과 같습니다.

첨부 로그는 지금 남은 첨부뿐 아니라 **이미 지워진 첨부**의 업로드, 삭제 로그도 포함합니다 — 삭제 로그의 `properties`(`claimable_type`, `claimable_id`, 삭제 시점의 귀속)로 그 첨부를 되찾습니다. 지운 첨부를 빼면 운영자가 고객 증빙을 지운 사실이 이 신청서의 이력에서만 보이지 않게 됩니다.

상세와 같은 번호 축을 쓰므로, 상세 화면의 두 데이터소스가 같은 URL 파라미터만 읽습니다(로그 조회가 상세 응답의 도착을 기다리지 않습니다).

**자동 전이의 작업자 표기**

사람이 누르지 않은 전이 — 환불 자동 진행(승인, 완료), 청구 0원 자동 승인, 결제 뒤 자동 승인 — 는 작업자(`user_id`)가 비어 있고 화면은 그것을 시스템으로 읽습니다. 작업자는 코어가 `Auth::id()` 로 채우므로 모듈은 이 전이들을 `Support\SystemActor::run()` 안에서 실행합니다. 접수 줄과 결제 확정은 고객이 한 일이라 고객이 작업자입니다. 운영자가 [주문취소] 로 시작한 자동 진행은 그 운영자가 작업자입니다. 이 범위에서 발화해 큐로 간 훅은 `SystemActorContextListener` 가 컨텍스트에 표지를 실어(`hook.context.capture`) 워커가 복원할 때 작업자를 비웁니다(`hook.context.restore`).


### PUT /api/modules/sirsoft-ecommerce/admin/exchanges/{id}/exchange-mode
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.claims.exchange-mode -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.claims.exchange-mode`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ClaimController@updateExchangeMode`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.claims.update-status`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 교환 신청서 ID |
| mode | body | string | 예 | — | 진행 방식 (`standard` 일반 교환, `advance` 선교환 — 헌 물건 회수 전에 새 물건을 먼저 보낸다) |

**요청 예시**

```http
PUT /api/modules/sirsoft-ecommerce/admin/exchanges/{id}/exchange-mode HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "mode": "예시값"
}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| claim | object | `{"id":17,"exchange_mode":"advance",…}` | 바뀐 교환 신청서 상세 ([ClaimResource](#claim-resource) 상세 표현과 관리자 확장 필드) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "진행 방식을 바꿨습니다.",
    "data": {
        "claim": {
            "id": 17,
            "claim_number": "EX20261010-0819150226",
            "claim_type": "exchange",
            "claim_type_label": "교환",
            "status": "approved",
            "status_label": "교환승인",
            "exchange_mode": "advance",
            "exchange_mode_label": "선교환",
            "is_advance_exchange": true,
            "...": "ClaimResource 상세 표현 (관리자 확장 필드 포함)"
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.claims.update-status`)이 없거나, 신청서가 속한 주문이 운영자의 권한 범위 밖인 경우 (`auth.scope_denied`) |
| 422 | Unprocessable Entity | `mode` 가 어휘 밖인 경우 (`errors`), 선교환으로 바꾸려는데 설정 `claim.advance_exchange_enabled` 가 꺼진 경우 (`claim_advance_exchange_disabled` — 이미 선교환인 건은 꺼져 있어도 되돌릴 수 있다), 지금과 같은 방식이거나 신청서 또는 살아 있는 상품이 승인 뒤 단계로 갔거나 재발송 송장이 붙은 행이 있는 경우 (`claim_exchange_mode_not_changeable`), 회수 송장이나 회수 시각(`collected_at`)이 붙은 행이 있는 선교환을 일반으로 되돌리려는 경우 (`claim_exchange_mode_locked_by_collection`) |
| 404 | Not Found | 그 ID 의 교환 신청서가 없는 경우 (`exceptions.claim_not_found`) |
| 500 | Internal Server Error | 처리 중 예외 (`messages.claims.operation_failed`, 원인 요약은 `errors.detail`) |

<!-- @generated:end -->

**설명**

교환의 진행 방식을 일반 교환(`standard`)과 선교환(`advance`) 사이에서 바꿉니다. 바꿀 수 있는지는 상세 봉투의 `exchange_mode_abilities` 가 같은 판정으로 미리 알려 줍니다. 선교환에서 일반으로 되돌리면 반송 기한과 지연 알림 기록을 비웁니다.

선교환은 전이표가 다릅니다 — 승인에서 곧바로 발송준비중, 발송중, 발송도착으로 가고, 회수는 상태가 아니라 행 송장과 `collected_at` 으로 추적합니다. 발송이 시작되면 반송 기한(`collection_due_at` = 발송일 + `claim.advance_exchange_collection_due_days`)이 잡히고, 기한이 지나면 일 배치 `sirsoft-ecommerce:claims:notify-overdue-collections` 가 관리자에게 한 번 알립니다(`claim.exchange.collection_overdue`). 완료 조건은 「발송중, 발송도착 **그리고** 회수 이동중, 도착」 이며, 끝내 오지 않은 물건은 완료 본문 `completion.unreturned` 로 「미회수로 완료」 합니다(재고 불변).

훅: `sirsoft-ecommerce.claim.exchange.before_mode_change`(쓰기 전, 막기) · `sirsoft-ecommerce.claim.exchange.after_mode_change`(커밋 뒤).


### GET /api/modules/sirsoft-ecommerce/admin/orders/{order}/cancellable-amount
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.claims.cancellable-amount -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.claims.cancellable-amount`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ClaimController@cancellableAmount`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.claims.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| order | path | string | 예 | — | 주문 ID |
| refund_id | query | integer | 아니오 | — | 환불신청서 문맥. 그 신청서의 출처별 산식(직접=취소 재계산, 반품=반품 재계산, 교환=동결 차액 잔여)으로 계산하고 선점 집계에서 자기 자신을 뺀다. `items` 와 함께 보낼 수 없다 (422, `refund_id` 필드에 `claims.items.prohibited_with_refund`). 다른 주문의 신청서면 404. 빈 값(`?refund_id=`)은 보내지 않은 것으로 취급한다 |
| items | query | array | 아니오 | max 200 | 대상 상품 `[{order_option_id, cancel_quantity}]` (최대 200, `cancel_quantity` 는 1 이상). 주문 소속이 아닌 옵션은 422 (`claims.items.not_in_order`). 빈 값은 보내지 않은 것으로 취급한다 |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/orders/{order}/cancellable-amount?refund_id=1&items=%EC%98%88%EC%8B%9C%EA%B0%92 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| cancellable | object | `{"amount":212000,"domain_refundable":212000,"payment_capa…` | 취소 가능 금액 산정 결과. `amount = max(0, min(domain_refundable, payment_capacity))` 이고 `reserved` 는 한도를 깎지 않는 참고 값. `binding` 은 한도를 정한 축(`domain_refundable`, `payment_capacity` 둘 중 하나 — `reserved` 는 나오지 않는다), `methods` 는 수단별 잔여 한도(결제 통화 원값 `remaining_local` 병기), `reserved_claims` 는 진행 중인 다른 신청서와 그 환불 예정액. `*_formatted` 와 라벨(`binding_label`, `method_label`, `type_label`)은 서버가 만든다 |

**응답 예시**

<!-- @probed -->

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "취소 가능 금액을 산정했습니다.",
    "data": {
        "cancellable": {
            "amount": 212000,
            "domain_refundable": 212000,
            "payment_capacity": 212000,
            "reserved": 0,
            "binding": "domain_refundable",
            "binding_label_key": "sirsoft-ecommerce::messages.claims.cancellable_binding.domain_refundable",
            "methods": [
                {
                    "type": "payment",
                    "payment_id": 358,
                    "method": "card",
                    "currency": "JPY",
                    "remaining_local": 212000,
                    "remaining_base": 212000,
                    "method_label": "신용카드",
                    "remaining_base_formatted": "¥212,000",
                    "remaining_local_formatted": "¥212,000"
                }
            ],
            "reserved_claims": [],
            "currency": "JPY",
            "mc_amount": {
                "KRW": 201400,
                "USD": 180.2,
                "JPY": 212000,
                "CNY": 1229.6,
                "EUR": 165.36
            },
            "amount_formatted": "¥212,000",
            "domain_refundable_formatted": "¥212,000",
            "payment_capacity_formatted": "¥212,000",
            "reserved_formatted": "¥0",
            "binding_label": "환불 대상 금액이 한도입니다."
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.claims.read`)이 없거나, 주문이 운영자의 주문 조회 범위 밖인 경우 (`auth.scope_denied`) |
| 422 | Unprocessable Entity | `refund_id` 와 `items` 를 함께 보낸 경우 (`errors.refund_id` — `claims.items.prohibited_with_refund`), 주문 소속이 아닌 옵션이 섞인 경우 (`errors` — `claims.items.not_in_order`) |
| 404 | Not Found | 주문이 없거나, `refund_id` 가 그 주문의 환불신청서가 아닌 경우 (`exceptions.claim_not_found`) |
| 500 | Internal Server Error | 처리 중 예외 (`messages.claims.operation_failed`, 원인 요약은 `errors.detail`) |

<!-- @generated:end -->

**설명**

주문의 취소 가능 금액(D19)을 산정합니다. 환불 상세 화면의 근거 표와 주문 상세 환불 창이 함께 쓰고, 서버는 환불 저장과 실행 직전에 **같은 식**으로 다시 계산하므로 이 응답이 보여 준 한도와 실행 가드의 한도는 같은 값입니다.

```text
amount = max(0, min(domain_refundable, payment_capacity))
```

한도를 강제하는 것은 이 둘이고, 진행 중인 다른 신청서의 환불 예정액(`reserved`)은 **한도에서 빼지 않는 참고 값**입니다. 실지급 가능액은 `payment_capacity` 가 이미 실제 취소 누적을 뺀 값이고 같은 상품을 다시 신청하는 경로는 신청 단계에서 막히므로, 예정액까지 빼면 승인조차 되지 않은 다른 신청서가 이 건의 정당한 환불을 0 원으로 막습니다. 그래서 `reserved` 는 `binding` 으로 나오지 않고, `reserved` 와 `reserved_claims` 는 「진행 중인 다른 신청서가 앞으로 얼마를 환불할 예정인가」를 운영자에게 알리는 데만 씁니다. `methods` 의 수단별 잔여 한도는 금액 수정 화면(D18)의 수단별 한도입니다.

`refund_id` 와 `items` 를 둘 다 보내지 않으면 미취소 옵션 전량 기준으로 계산합니다. 두 문맥은 **배타**입니다. 한쪽을 조용히 버리면 화면은 선택 상품 기준이라 믿는 자리에 신청서 기준 한도가 표시되기 때문에 함께 보내면 422 로 거절합니다.

금액의 표기 문자열(`*_formatted`)과 라벨(`binding_label`, `method_label`, `type_label`)은 서버가 만듭니다. 통화 기호와 소수 자릿수는 설정과 **거래 시점 스냅샷**이 정하므로, 화면이 조립하면 기본 통화가 원이 아닌 상점에서 값은 맞고 단위만 틀린 금액이 나갑니다. `binding_label_key` 는 백엔드 네임스페이스 키라 화면이 해석할 수 없어 표시 문자열을 함께 싣습니다. 이 페이로드는 클레임 상세 응답의 `data.cancellable` 과 **같은 지점**에서 만들어져 두 화면이 같은 문자열을 봅니다.

결제수단 잔여 한도가 한도를 정하고 진행 중인 다른 환불신청서가 있는 경우의 응답 예 (원화 주문):

```json
{
  "success": true,
  "message": "취소 가능 금액을 산정했습니다.",
  "data": {
    "cancellable": {
      "amount": 24000,
      "amount_formatted": "24,000원",
      "domain_refundable": 29000,
      "domain_refundable_formatted": "29,000원",
      "payment_capacity": 24000,
      "payment_capacity_formatted": "24,000원",
      "reserved": 5000,
      "reserved_formatted": "5,000원",
      "binding": "payment_capacity",
      "binding_label_key": "sirsoft-ecommerce::messages.claims.cancellable_binding.payment_capacity",
      "binding_label": "결제수단 잔여 한도가 한도입니다.",
      "methods": [
        {"type": "payment", "payment_id": 88, "method": "card", "method_label": "신용카드", "currency": "KRW", "remaining_local": 24000, "remaining_base": 24000, "remaining_local_formatted": "24,000원", "remaining_base_formatted": "24,000원"}
      ],
      "reserved_claims": [
        {"type": "refund", "type_label": "환불", "id": 12, "number": "RF20260825-1006538924", "amount": 5000, "amount_formatted": "5,000원"}
      ],
      "currency": "KRW",
      "mc_amount": {"KRW": 24000}
    }
  }
}
```


### GET /api/modules/sirsoft-ecommerce/admin/orders/{order}/claims
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.claims.order-claims -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.claims.order-claims`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ClaimController@orderClaims`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.claims.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| order | path | string | 예 | — | 주문 ID |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/orders/{order}/claims HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| counts | object | `{"exchange":0,"return":0,"refund":0,"cancel":0}` | 유형별 건수 `{exchange, return, refund, cancel}` (환불 축은 출처로 거르지 않는다) |
| claims | array | `[]` | 그 주문의 전 유형 신청서 평면 배열 (신청 역순, 결과 상한은 코어 `resultCap('ecommerce.claims')`). [ClaimResource](#claim-resource) 상세 표현에 관리자 확장 필드(`requester_name`, `admin_memo`, `processed_by` 등)와 `detail_url`(관리자 상세 앱 내 경로 `/admin/ecommerce/claims/{claim_number}`, origin 없음 — 취소도 번호가 있으면 경로가 실린다), `has_pending_refund`(완료됐는데 환불신청서가 연결되지 않은 상품이 있는지), 상품 행 금액 정규화 값(`items[].amount`, `amount_formatted`, `amount_type`), `source_claim_number`(반품, 교환에서 파생된 환불 행의 원 신청서 번호, 아니면 `null`)를 더한 형태 |

**응답 예시**

<!-- @probed -->

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "신청 내역을 조회했습니다.",
    "data": {
        "counts": {
            "exchange": 0,
            "return": 0,
            "refund": 0,
            "cancel": 0
        },
        "claims": []
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.claims.read`)이 없는 경우 (`auth.permission_denied`), 권한은 있으나 주문이 운영자의 주문 조회 범위 밖인 경우 (`auth.scope_denied`) |
| 404 | Not Found | 주문이 없는 경우 (라우트 모델 바인딩) |
| 500 | Internal Server Error | 처리 중 예외 (`messages.claims.operation_failed`, 원인 요약은 `errors.detail`) |

<!-- @generated:end -->

**설명**

주문 상세의 「클레임 내역」 섹션(D20)이 쓰는 주문 단위 클레임 목록입니다. 요청 파라미터 없이 그 주문의 전 유형을 한 번에 돌려줍니다. 응답은 유형 서브탭 뱃지용 `counts` 와, **신청서가 상품 배열을 품는 그룹 구조**의 `claims` 하나입니다. 화면이 `claim_type` 으로 서브탭을 거르고, PC 는 1열 `rowSpan={items.length}` 병합, 모바일은 신청서 단위 카드를 **같은 응답**으로 그립니다 (별도 데이터소스 없음).

`counts` 의 환불 축은 **출처로 거르지 않습니다**. 취소신청서와 환불신청서는 같은 사건의 두 사본이 아니라 다른 사실을 기록하는 별개 문서이므로 한쪽이 다른 쪽을 대표하지 않습니다. 그래서 반품 1건이 반품, 환불, 취소 세 탭에 모두 뜨는 것이 정상입니다.

`detail_url` 은 [클레임 신청서 조회하기] 새 창 진입 경로입니다. 이 경로 규칙(회원, 비회원, 관리자 3종)은 클레임 결제 콜백 리다이렉트와 클레임 알림 링크도 함께 쓰므로 서버가 한 곳에서 만듭니다. 응답 값을 화면에서 다시 조립하지 마세요.

`source_claim_number` 는 클레임 내역의 환불 행 옆 「원 신청서」 표시용이며, 목록 전체에 대해 한 번에 채워 추가 쿼리가 없습니다.

`items[].amount`, `amount_formatted`, `amount_type` 은 네 유형의 금액 축을 한 컬럼으로 그리기 위한 정규화 값입니다. 출처는 교환=옵션 차액 소계, 반품과 취소=대상 금액(단가×수량), 환불=행 환불액입니다. **`amount` 는 언제나 크기(0 이상)이고 방향은 `amount_type` 이 단독으로 나릅니다** — `charge`(추가 청구), `refund`(환불, 대상 금액), `none`(0원). 저가 교환처럼 차액이 음수인 경우에도 `amount` 는 양수이고 `amount_type` 이 `refund` 가 됩니다. 화면은 유형 분기 없이 `amount_type` 으로 색과 부호를 그리면 됩니다. `amount` 의 소수 자릿수는 주문 통화 스냅샷이 정합니다(0자리 통화는 정수). 부호가 필요하면 원본 필드(`price_difference`, `subtotal_amount`, `refund_amount`)를 읽으세요 — 그대로 남습니다. 배송비는 신청서 단위 축이라 행에 안분하지 않으므로 신청서 레벨 `claim_shipping_fee`, `total_charge_amount` 를 함께 읽으세요.

교환 1건과 취소 1건이 있는 주문의 응답 예 (발췌):

```json
{
  "success": true,
  "message": "신청 내역을 조회했습니다.",
  "data": {
    "counts": {"exchange": 1, "return": 0, "refund": 0, "cancel": 1},
    "claims": [
      {
        "id": 4,
        "claim_number": "EX20260825-1012238374",
        "claim_type": "exchange",
        "status": "collecting",
        "status_label": "교환회수중",
        "requested_at_formatted": "2026-08-25 10:12",
        "requester_name": "김지은",
        "reason_label": "단순 변심",
        "fault_type": "customer",
        "reject_reason": null,
        "detail_url": "/admin/ecommerce/claims/EX20260825-1012238374",
        "claim_shipping_fee": 6000,
        "total_charge_amount": 9000,
        "items": [
          {
            "product_name": "프리미엄 코튼 티셔츠",
            "product_option_name": "차콜/M",
            "quantity": 1,
            "original_quantity": 2,
            "unit_price": 29000,
            "new_option_label": "블랙/L",
            "new_unit_price": 32000,
            "price_difference": 3000,
            "amount": 3000,
            "amount_formatted": "3,000원",
            "amount_type": "charge",
            "status": "collecting",
            "status_label": "교환회수중"
          }
        ]
      },
      {
        "id": 2,
        "claim_number": "CN20260825-0938517265",
        "claim_type": "cancel",
        "status": "completed",
        "status_label": "취소완료",
        "detail_url": "/admin/ecommerce/claims/CN20260825-0938517265",
        "items": [
          {"product_name": "소프트 터치 니트", "quantity": 1, "amount": 45000, "amount_type": "refund"}
        ]
      }
    ]
  }
}
```


### POST /api/modules/sirsoft-ecommerce/admin/refunds/{id}/execute
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.claims.refunds.execute -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.claims.refunds.execute`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ClaimController@executeRefund`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.claims.execute-refund`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 환불신청서 ID |
| refund_amount | body | number | 아니오 | min 0 | 이번에 실행할 PG(현금) 환불액 (기본 통화). 금액 수정과 같은 검증을 거쳐 이 값으로 실행한다(저장 없이 실행 가능). 생략하면 저장된 값으로 실행 |
| refund_points_amount | body | number | 아니오 | min 0 | 마일리지 환불액 (비회원 주문은 422) |
| refund_method | body | string | 아니오 | — | 환불 수단 (`pg`, `bank`, `points`). 금액 수정과 같은 선택지 게이트(상세 봉투의 `refund_methods` 와 같은 판정)를 거치며, 쓸 수 없는 수단이면 422 (`errors.refund_method`) |
| refund_bank | body | array | 아니오 | — | 실행하며 적어 넣는 환불 계좌 `{bank_code, account_number, holder}`. 세 값이 함께 와야 하며 일부만 실으면 422 (`errors.refund_bank` — `validation.claims.refund_bank.incomplete`). 실행과 같은 트랜잭션에서 신청서에 저장되므로 「계좌는 저장됐는데 실행은 실패한」 반쪽 상태가 생기지 않는다 |
| refund_bank.bank_code | body | string | 아니오 | max 10 | 은행 코드 |
| refund_bank.account_number | body | string | 아니오 | max 50 | 계좌 번호 |
| refund_bank.holder | body | string | 아니오 | max 50 | 예금주 |
| force_without_refund_bank | body | boolean | 아니오 | — | 계좌 없이 완료로 기록하겠다는 명시 동의 (참이면 계좌 게이트를 통과하고 송금 없이 신청서만 닫힌다). 이미 다른 경로로 송금했거나 지급하지 않기로 한 건을 위한 길 |
| pg_result_resolution | body | string | 아니오 | — | PG 결과 불명 표식 처리 (`settled` PG 취소 확인 — 장부만 확정 · `not_refunded` 취소 안 됨 — PG 다시 호출). 앞선 실행이 결과 불명으로 끝난 신청서(상세 `claim.pg_result_unknown = true`)는 이 값 없이 실행하면 422 (`exceptions.claim_refund_pg_result_unknown`). 두 값 밖은 검증 422. 표식 없는 신청서에서는 무시한다 |

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/refunds/{id}/execute HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "refund_amount": 1,
    "refund_points_amount": 1,
    "refund_method": "예시값",
    "refund_bank": [
        "예시값"
    ],
    "refund_bank.bank_code": "예시값",
    "refund_bank.account_number": "예시값",
    "refund_bank.holder": "예시값",
    "force_without_refund_bank": true,
    "pg_result_resolution": "예시값"
}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| claim | object | `{"id":41,"status":"completed",…}` | 실행 뒤 환불신청서 상세 ([ClaimResource](#claim-resource) 상세 표현과 관리자 확장 필드) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "환불을 실행했습니다.",
    "data": {
        "claim": {
            "id": 41,
            "claim_number": "RF20261029-0304368688",
            "claim_type": "refund",
            "claim_type_label": "환불",
            "status": "completed",
            "status_label": "환불완료",
            "refund_method": "bank",
            "refund_method_label": "계좌이체 환불",
            "...": "ClaimResource 상세 표현 (관리자 확장 필드 포함)"
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.claims.execute-refund`)이 없거나, 신청서가 속한 주문이 운영자의 권한 범위 밖인 경우 (`auth.scope_denied`) |
| 422 | Unprocessable Entity | 계좌 환불인데 계좌도 동의도 없음 (`errors.refund_bank`), 일부만 실린 계좌 (`errors.refund_bank` — `validation.claims.refund_bank.incomplete`), 승인 전 상태 (`claim_transition_not_allowed`), 취소 가능 금액 초과 (`claim_refund_exceeds_cancellable` — 실행 직전 재계산 가드), 그 주문에서 쓸 수 없는 환불 수단 (본문 수단은 `errors.refund_method`, 저장 수단은 `claim_refund_method_unavailable`, PG 플러그인이 꺼진 PG 결제는 `pg_provider_inactive`), 비회원 주문의 마일리지 환불 (`claim_refund_points_requires_member`), PG 결과 불명 표식이 있는데 처리 선택이 없음 (`claim_refund_pg_result_unknown`), 마일리지와 쿠폰과 재고 복원 실패나 PG 거절, PG 결과 불명 (`messages.claims.refund_execute_failed`, 원인은 `errors.detail` — 관리자 전용 면의 조치 근거) |
| 404 | Not Found | 그 ID 의 환불신청서가 없는 경우 (`exceptions.claim_not_found`) |
| 409 | Conflict | 이미 실행됐거나 실행 중인 경우 (`exceptions.claim_refund_already_executed` — 더블클릭). 화면은 새로고침을 안내한다 |
| 500 | Internal Server Error | 처리 중 예외 (`messages.claims.operation_failed`, 원인 요약은 `errors.detail`) |

<!-- @generated:end -->

**설명**

승인된 환불신청서의 환불을 실행합니다 (「환불하기」 — D18). 본문에 금액이 실려 있으면 [금액 수정](#put-apimodulessirsoft-ecommerceadminclaimtypeidamounts)과 같은 검증을 거쳐 **화면에 입력된 값으로 실행**합니다(저장 없이 실행 가능). 본문 파라미터는 전부 선택이며, 없으면 저장된 환불액으로 실행합니다.

출처 제한은 없습니다. 구형 취소 파이프라인이 남긴 행(`refund_source_type=cancel`)도 운영자가 완료 처리할 수 있습니다 — 막아 두면 그 행들을 완료로 옮길 API 가 저장소 어디에도 없어 `approved` 에서 영구 정지합니다.

한 트랜잭션에서 수행됩니다: (직접 환불신청서) 선점 수량의 취소 분할·전이 + 재고 복원(설정 준수) + 쿠폰 조건 소멸 복원 → PG 환불 + 주문 환불 누적(`total_refunded_amount`)·결제행 취소 누적 → 사용 마일리지 환급(`order_refund_id` 멱등) → 신청서·상품 행 완료 확정. 비-PG 환불 수단(무통장·마일리지 전액)은 PG 호출 없이 완료로 확정됩니다 — 운영자의 [환불하기]가 곧 수동 송금 완료 선언입니다.

#### 환불 수단 게이트 — [금액 수정]과 같은 강도

`refund_method` 는 [금액 수정](#put-apimodulessirsoft-ecommerceadminclaimtypeidamounts)과 **같은 선택지**로 받습니다(상세 봉투의 `refund_methods` 와 같은 판정). 「마일리지로 환불」(`points`)은 회원 주문에서만, 현금을 마일리지로 돌려줄 때는 마일리지 기능이 켜진 상점에서만 받습니다(본문 `refund_amount` 가 있으면 그 값으로 판정). 저장된 수단이 `points` 인데 본문 없이 실행해도 같은 판정을 거치며, 이때 비회원 주문은 `exceptions.claim_refund_points_requires_member`, 기능 꺼짐은 `exceptions.claim_refund_method_unavailable` 입니다. 본문에 수단을 실어 보내면 요청 검증이 먼저 거절해 `errors.refund_method` 에 사유 문장이 실립니다. PG 결제창을 쓰지 않은 주문(무통장 등)의 `pg` 는 `exceptions.claim_refund_method_unavailable` 로 거절하고, PG 플러그인이 빠져 계좌 환불로 떨어진 주문의 `pg` 도 막습니다(응답할 리스너가 없습니다). 이때는 카드처럼 PG 를 거친 결제이므로 거절 사유가 일반 문장이 아니라 `exceptions.pg_provider_inactive`(그 결제 플러그인이 꺼져 있으니 켜거나 환불 수단을 계좌 환불로 바꾸라는 안내)입니다 — [금액 수정] 저장도 같은 문장입니다. 반대로 플러그인이 꺼진 동안 계좌로 폴백 접수된 카드 신청서는 플러그인이 돌아오면 상세의 `refund_method` 가 실행 때 쓰일 수단(`pg`)을 보이고, 운영자가 그와 다른 수단을 고른 때만 그 선택이 고정됩니다. **카드 주문의 계좌 수동 환불(`bank`)은 받습니다** — PG 취소가 불가능한 상황에서 운영자가 계좌로 돌려주고 장부를 닫는 운영 경로이며, 그 대신 아래 계좌 게이트가 계좌를 요구합니다. 예전에는 실효 수단과 다른 값을 전부 `payment_mismatch` 로 막아, [금액 수정]으로 저장한 계좌 수동 환불을 실행할 길이 없었습니다.

#### 실행 순서와 실패 처리 (D2 · P-D5)

실행은 한 트랜잭션에서 「되돌릴 수 있는 것은 모두 앞에, PG 는 맨 뒤에」 순서로 갑니다 — 쓴 마일리지 반환 → (`points` 면) 현금 환불액 마일리지 지급(유효기간 없음) → 재고·쿠폰 복원 → 장부·상품 행·취소신청서·결제행 → PG. 마일리지·쿠폰·재고 처리가 실패하면 PG 를 부르지 않고 전체를 되돌린 뒤 `422`(`messages.claims.refund_execute_failed`, `errors.detail` 에 원인 문장 — `exceptions.mileage_refund_failed` / `coupon_restore_failed` / `stock_restore_failed`)로 답합니다.

결제수단과 다른 수단(마일리지·계좌 송금)으로 돌려준 환불은 결제행의 상태·취소 누적을 바꾸지 않고, 결제행 취소 이력에만 `refund_method`·`settled_on_payment=false` 와 실제 집행 금액을 남깁니다. 실제로 차감된 적 없는 사용 마일리지는 반환하지 않고 신청서의 `refund_points_amount` 도 0 으로 확정합니다.

PG 가 승인한 직후 장부 확정이 실패하면 신청서는 `approved` 로 되돌아가되 `pg_transaction_id` 와 `pg_error_code = LEDGER_COMMIT_FAILED` 표식이 남고(상세 `claim.pg_settled_pending_ledger = true`), 다음 [환불하기]는 PG 를 다시 부르지 않고 장부만 확정합니다.

#### 결과 불명 표식 (1.4.3)

결제 플러그인이 `payment.refund` 결과의 `error_code` 로 `PG_RESULT_UNKNOWN`(시간 초과·응답 대조 불일치처럼 PG 가 취소했는지 알 수 없을 때)을 돌려주면 환불은 롤백되고 `422`(`messages.claims.refund_execute_failed`, `errors.detail` 에 `exceptions.pg_refund_result_unknown`)로 답합니다. 그때 신청서는 `approved` 로 남되 `pg_error_code = PG_RESULT_UNKNOWN` 표식이 남고(상세 `claim.pg_result_unknown = true`, critical 로그), 다음 실행은 운영자가 PG 관리 화면에서 확인해 `pg_result_resolution` 을 고를 때까지 PG 를 부르지 않습니다. `settled` 는 장부만 확정하고 환불 수단을 `pg` 로 고정하며(계좌 게이트를 묻지 않음), `not_refunded` 는 PG 를 다시 부릅니다. 완료되면 표식은 지워지고, 그 실행이 다시 실패하면 표식이 그대로 남습니다.

두 표식(`LEDGER_COMMIT_FAILED`·`PG_RESULT_UNKNOWN`)은 저장 수단과 관계없이 지킵니다 — PG 플러그인이 꺼져 있을 때 계좌로 접수된 카드 신청서는 실행 안에서 PG 로 되돌린 뒤 PG 를 부르므로, 롤백되면 저장 수단이 다시 `bank` 입니다. 장부 확정 실패 표식(`LEDGER_COMMIT_FAILED`)이 있으면 본문 수단이 `bank` 여도 PG 를 다시 부르지 않고 `pg` 로 장부를 닫습니다.

접수와 같은 트랜잭션에서 실행되는 자동 전이는 신청서가 함께 롤백되므로 표식 없이 critical 로그만 남습니다.

「결제 취소」 본인인증 정책이 켜져 있고 유예가 지났으면 실행하지 않고 `428` 로 본인 확인을 요구합니다(1.5.0). 신청서 상태는 그대로이며, 확인을 마친 뒤 같은 요청을 다시 보내면 실행됩니다.

#### 환불 계좌 게이트 (T2-D6)

**계좌로 송금해야 끝나는 환불은 보낼 계좌가 있어야 실행됩니다.** 없으면 `422` 이고 오류 키는 `refund_bank` 입니다. 세 조건을 모두 만족할 때만 요구합니다.

1. 신청서에 계좌가 아직 없다 (`refund_bank_code` 가 비었다)
2. 계좌로 나갈 **현금이 있다** (`refund_amount` > 0 — 마일리지로만 돌려주는 환불은 회원 원장으로 들어가 보낼 계좌가 없습니다)
3. 그 현금이 계좌로 나간다 — 실행 수단(본문 `refund_method`, 없으면 저장값)이 `bank` 면 그렇고 (카드 주문의 계좌 수동 환불 포함), `points` 면 아니며, 그 밖에는 이 주문이 계좌로 환불되는 주문인지(구매자 접수·신청 화면과 같은 술어 `refundsToBankAccount()` — 무통장·입금된 가상계좌)로 정합니다

같은 판정을 상세 응답이 `claim.refund_account_required`(저장된 수단 기준)로 미리 답해 주므로, 화면은 결제수단 코드로 규칙을 재현하지 않습니다. 운영자는 상세에서 환불 수단을 바꾼 뒤 실행하므로, 상세 응답은 같은 술어를 **수단마다** 판정한 `claim.refund_account_by_method` 도 함께 냅니다(목록 행은 `null`).

```json
"refund_account_by_method": {
    "pg":     { "used": true,  "required": true,  "required_if_cash": true },
    "bank":   { "used": true,  "required": true,  "required_if_cash": true },
    "points": { "used": false, "required": false, "required_if_cash": false }
}
```

`used` 는 그 수단으로 실행하면 현금이 고객 계좌로 나가는가(위 3번 — 계좌 유무·금액과 무관), `required` 는 위 1~3을 모두 만족해 계좌를 받아야 실행되는가(저장된 현금액 기준), `required_if_cash` 는 2번을 빼고 1·3만 본 값(현금이 있다면 계좌가 필요한가)입니다. 실행 게이트는 본문 `refund_amount` 로 2번을 판정하므로, 환불 실행 확인 창은 지금 고른 수단의 `used` 로 저장 계좌 줄을, `required_if_cash` 와 **지금 입력한 현금액**(> 0)으로 계좌 입력 칸과 실행 버튼 잠금을 정합니다(저장하지 않은 금액으로 실행해도 창과 서버가 같은 판정을 냅니다) — 「마일리지로 환불」·카드 취소에서는 저장 계좌가 있어도 줄이 서지 않고, 입금된 가상계좌의 PG 환불은 PG 가 고객 계좌로 송금하므로 줄과 칸이 섭니다.

막지 않던 동안에는 계좌가 빈 채로 실행돼 **돈은 나가지 않았는데 신청서만 `completed` 로 닫혔고**, 그 뒤에는 되돌릴 경로도 계좌를 적을 자리도 없었습니다(2026-09-22 실측).


### GET /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.claims.show -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.claims.show`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ClaimController@show`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.claims.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| claimType | path | string | 예 | — | 유형 경로 세그먼트 (`exchanges`, `returns`, `refunds`). 취소는 세그먼트가 없어 이 경로로 열 수 없다 — 번호 기반 상세를 쓴다 |
| id | path | integer | 예 | — | 신청서 ID |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/{claimType}/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: 상세 화면 봉투 (`data` 직속)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| claim | object | `{"id":17,"claim_number":"EX20261010-0819150226",…}` | 신청서 상세 ([ClaimResource](#claim-resource) 상세 표현에 관리자 확장 필드와 교환, 반품 결제 블록을 더한 것). 관리자 확장 필드는 아래 설명 |
| claim_path_segment | string\|null | `exchanges` | 유형 스코프 API 경로 세그먼트 (`exchanges`, `returns`, `refunds`, 취소는 `null`) |
| abilities | object | `{"can_create":true,"can_update_status":true,"can_update_amounts":true,"can_execute_refund":true}` | 화면 버튼 게이트 (목록 응답과 같은 매핑) |
| complete_defaults | object | `{"create_refund_request":true,"restore_stock":true}` | 완료 처리 창의 초기 선택값 (설정 `claim.complete_defaults`) |
| progress_steps | array | `[{"value":"requested","label":"반품신청","state":"done","icon":"status-request","variant":"secondary"}]` | 진행단계 칸 `{value, label, state, icon, variant}`. `state` 는 `done`, `current`, `upcoming`, `off_path` |
| collection_lane | array\|null | `null` | 선교환의 「회수」 줄 (일반 교환, 반품은 `null`) |
| redelivery_address_differs | boolean\|null | `null` | 최종 재발송지가 주문 배송지와 다른지. 재발송 축이 없는 유형은 `null` |
| carriers | array | `[{"value":1,"label":"CJ대한통운","code":"cj","type":"domestic","tracking_url":"…"}]` | 회수, 재발송 송장의 택배사 선택지 (환불, 취소는 빈 배열) |
| order | object\|null | `{"id":472,"order_number":"20261010-0819091587",…}` | 결제 정보 섹션이 그리는 원 주문의 결제 축 (결제수단 카드, 금액 행 세트) |
| settlement | object\|null | `{"refund_amount":7500,"deducted_shipping_fee":3000,…}` | 지금 완료 처리하면 접수될 환불 예정 (교환, 반품만. 환불신청서는 `null`) |
| pending_refund | object\|null | `null` | 완료됐는데 환불신청서가 없고 환불액이 0 보다 클 때만 `{amount, amount_formatted, item_count}` |
| linked_claims | object | `{"source":null,"refunds":[],"latest_refund":null,"result_cancel":null}` | 연결 신청서 (원 신청서, 후속 환불신청서, 처리 결과 취소 내역) |
| reason_options | array | `[{"value":"changed_mind","label":"단순 변심","fault_type":"customer"}]` | 신청 내용 수정의 사유 선택지 (그 유형의 활성 사유 전부, 판매자 귀책 포함) |
| on_behalf | object | `{"can_withdraw":false,"can_edit":false}` | 고객 요청 대리 철회와 신청 내용 수정 버튼의 게이트 (취소는 둘 다 `false`) |
| transition_options | array | `[]` | 「신청서 상태 변경」 칸의 선택지 `{value, label}` (지금 상태에서 갈 수 있고 거절되지 않을 심사 상태만) |
| completable_item_count | integer | `1` | 지금 완료할 수 있는 신청 상품 수 (환불, 취소는 0) |
| unreturned_eligible_count | integer | `0` | 선교환에서 「미회수로 완료」 할 수 있는 행 수 |
| exchange_mode_abilities | object\|null | `null` | 진행 방식 전환 버튼 게이트 `{can_set_advance, can_set_standard, blocked_reason, advance_enabled, collection_due_days}` (교환이 아니면 `null`) |
| charge_methods | array | `[{"value":"pay_on_request","label":"신청 시 결제"}]` | 청구 방식 선택지 (환불, 취소는 빈 배열) |
| refund_methods | array | `[]` | 환불 수단 선택지 (환불신청서에만 있다) |
| cancellable | object\|null | `null` | 취소 가능 금액 산정 결과 (환불신청서에만, `cancellable-amount` 응답의 `cancellable` 과 같은 형태) |
| attachment_settings | object\|null | `{"max_images":5,"image_max_size_kb":2048,…}` | 첨부 상한과 허용 확장자 (취소는 `null`) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "신청서를 조회했습니다.",
    "data": {
        "claim": {
            "id": 17,
            "claim_number": "EX20261010-0819150226",
            "claim_type": "exchange",
            "claim_type_label": "교환",
            "order_id": 470,
            "order_number": "20261010-0819090090",
            "status": "withdrawn",
            "status_label": "교환철회",
            "status_variant": "secondary",
            "status_icon": "status-withdrawn",
            "is_final": true,
            "is_withdrawable": false,
            "is_editable": false,
            "can_pay": true,
            "reason_code": "color_mismatch",
            "reason_label": "색상/디자인이 마음에 들지 않음",
            "...": "(71개 키 생략, 총 87개)"
        },
        "claim_path_segment": "exchanges",
        "abilities": {
            "can_create": true,
            "can_update_status": true,
            "can_update_amounts": true,
            "can_execute_refund": true
        },
        "complete_defaults": {
            "create_refund_request": true,
            "restore_stock": true
        },
        "progress_steps": [
            {
                "value": "requested",
                "label": "교환신청",
                "state": "done",
                "icon": "status-request",
                "variant": "secondary"
            },
            {
                "value": "approved",
                "label": "교환승인",
                "state": "upcoming",
                "icon": "status-approved",
                "variant": "info"
            },
            "... (총 10건 중 2건 표시)"
        ],
        "collection_lane": null,
        "redelivery_address_differs": false,
        "carriers": [
            {
                "value": 1,
                "label": "CJ대한통운",
                "code": "cj",
                "type": "domestic",
                "tracking_url": "https://trace.cjlogistics.com/next/tracking.html?wblNo={tracking_number}"
            },
            {
                "value": 2,
                "label": "한진택배",
                "code": "hanjin",
                "type": "domestic",
                "tracking_url": "https://www.hanjin.com/kor/CMS/DeliveryMgr/WaybillResult.do?wblnb={tracking_number}"
            },
            "... (총 12건 중 2건 표시)"
        ],
        "order": {
            "id": 470,
            "order_number": "20261010-0819090090",
            "base_currency": "JPY",
            "payment_currency": "JPY",
            "is_cross_currency": false,
            "...": "(28개 키 생략, 총 33개)"
        },
        "settlement": {
            "refund_amount": 0,
            "refund_amount_formatted": "¥0",
            "refund_points_amount": 0,
            "refund_points_amount_formatted": "¥0",
            "deducted_shipping_fee": 0,
            "...": "(10개 키 생략, 총 15개)"
        },
        "pending_refund": null,
        "linked_claims": {
            "source": null,
            "refunds": [],
            "latest_refund": null,
            "result_cancel": null
        },
        "reason_options": [
            {
                "value": "size_mismatch",
                "label": "사이즈가 맞지 않음",
                "fault_type": "customer"
            },
            {
                "value": "color_mismatch",
                "label": "색상/디자인이 마음에 들지 않음",
                "fault_type": "customer"
            },
            "... (총 8건 중 2건 표시)"
        ],
        "on_behalf": {
            "can_withdraw": false,
            "can_edit": false
        },
        "transition_options": [],
        "completable_item_count": 0,
        "unreturned_eligible_count": 0,
        "exchange_mode_abilities": {
            "can_set_advance": false,
            "can_set_standard": false,
            "blocked_reason": "쇼핑몰 설정에서 선교환이 꺼져 있습니다.",
            "advance_enabled": false,
            "collection_due_days": 14
        },
        "charge_methods": [
            {
                "value": "pay_on_request",
                "label": "신청 시 결제"
            },
            {
                "value": "pay_on_approval",
                "label": "승인 후 결제"
            },
            "... (총 3건 중 2건 표시)"
        ],
        "refund_methods": [],
        "cancellable": null,
        "attachment_settings": {
            "max_images": 5,
            "image_max_size_kb": 2048,
            "image_max_size_mb": 2,
            "allowed_extensions": [
                "jpeg",
                "jpg",
                "... (총 5건 중 2건 표시)"
            ],
            "accept": ".jpeg,.jpg,.png,.gif,.webp"
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.claims.read`)이 없거나, 신청서가 속한 주문이 운영자의 권한 범위 밖인 경우 (`auth.scope_denied`) |
| 404 | Not Found | 해당 유형에 그 ID 의 신청서가 없는 경우 (`exceptions.claim_not_found`). `claimType` 이 세 세그먼트 밖이거나 `id` 가 숫자가 아니면 라우트가 맞지 않아 404 |
| 500 | Internal Server Error | 처리 중 예외 (`messages.claims.operation_failed`, 원인 요약은 `errors.detail`) |

<!-- @generated:end -->

**설명**

유형과 ID 로 신청서 상세를 조회합니다. 응답은 번호 기반 상세(`GET /admin/claims/{claimNumber}`)와 같은 봉투이며, 봉투 각 축의 구성과 규칙(order·settlement 축, 진행단계, 아이콘 토큰 어휘, 운송장 묶음, 연결 신청서)은 [그 절](#get-apimodulessirsoft-ecommerceadminclaimsclaimnumber)에 있습니다.

`data.claim` 은 [ClaimResource](#claim-resource) 전체 표현에 관리자 확장 필드가 **추가**된 것이고(유저 응답 키는 그대로), 교환, 반품은 결제 블록(`payments`, `outstanding_amount`, `pending_payment`, `payment_entry`)이 함께 실립니다. 상세 표현에는 유저 상세와 같은 주문금액 비교 블록 `calculation_comparison`(`original`, `recalculated`, `mc_original`, `mc_recalculated`, `substituted_items`, 스냅샷이 없는 구형 신청서는 `null`)이 들어 있어 「이 클레임의 정산」 카드와 취소 신청서 카드가 그 표를 그립니다. 형태는 [ClaimResource 의 주문금액 비교 블록](#claim-resource)이 정본입니다.

환불 계좌(`refund_bank_account`, `refund_bank_holder`)는 열람자가 `sirsoft-ecommerce.orders.read`, `claims.read`, `claims.update-status`, `claims.update-amounts`, `claims.execute-refund` 중 하나라도 가지면 원문이고 아니면 마스킹됩니다. 이 경로는 `claims.read` 를 요구하므로 여기서는 원문이 내려갑니다.

**관리자 확장 필드** (`data.claim` 에 더해진다)

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| admin_memo | string\|null | `회수 후 재검수 필요` | 관리자 메모 — 교환, 반품 전용 (환불, 취소는 저장 컬럼이 없어 항상 `null`) |
| processed_by | integer\|null | `1` | 마지막 처리 관리자 ID |
| requester_name | string\|null | `홍길동` | 신청자 표기 (주문자명 — 비회원 신청도 주문에서 이름을 가져온다) |
| requester_user_id | integer\|null | `7` | 신청자 링크의 대상인 **주문의 주인** 회원 ID (`requested_by` 가 아니다 — 운영자 대리 접수 건은 `requested_by` 가 그 운영자다). 비회원 주문은 `null` |
| requester_user_uuid | string\|null | `9b1c…` | 같은 회원의 UUID. 관리자 회원 화면은 UUID 로 연다. 비회원 주문은 `null` |
| requested_by_admin_name | string\|null | `김운영` | 판매자 접수(`requested_by_admin`, D8)를 한 운영자 이름 — 교환, 반품 전용, 고객이 낸 신청이면 `null`. 고객 응답에는 실리지 않는다 |
| withdrawn_by_admin_name | string\|null | `김운영` | 고객 요청으로 대신 철회(`withdrawn_by_admin`, S14)한 운영자 이름 — 교환, 반품 전용, 대리 철회가 아니면 `null`. 고객 응답에는 실리지 않는다 |

취소신청서에는 관리자 응답에만 재활성 축(`reactivated_at` 등)이 더해지지만 이 경로로는 취소를 열 수 없으므로 번호 기반 상세에서 받습니다.


### PATCH /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.claims.update -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.claims.update`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ClaimController@updateRequest`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.claims.update-status`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| claimType | path | string | 예 | — | 유형 경로 세그먼트 (`exchanges`, `returns`, `refunds`) |
| id | path | integer | 예 | — | 신청서 ID |
| reason_code | body | string | 아니오 | max 50 | 사유 코드 (그 유형의 활성 사유, 고객에게 보이지 않는 판매자 귀책 사유 포함) |
| reason_detail | body | string | 아니오 | max 1000 | 상세 사유 |
| charge_method | body | string | 아니오 | `pay_on_request`, `pay_on_approval`, `deduct_from_refund` | 배송비 청구가 없던 신청의 사유를 고쳐 청구가 새로 생길 때의 청구 방식 (환경설정 `claim.allowed_charge_methods` 안의 값) |
| redelivery_address | body | array | 아니오 | — | 교환 재발송지 객체 (국가는 바꿀 수 없다) |
| redelivery_address.recipient_name | body | string | 아니오 | max 50 | 수령인 이름 |
| redelivery_address.phone | body | string | 아니오 | max 20 | 전화번호 |
| redelivery_address.zipcode | body | string | 아니오 | max 20 | 우편번호 |
| redelivery_address.address1 | body | string | 아니오 | max 255 | 기본 주소 |
| redelivery_address.address2 | body | string | 아니오 | max 255 | 상세 주소 |
| redelivery_address.city | body | string | 아니오 | max 100 | 도시 (해외 주문) |
| redelivery_address.state | body | string | 아니오 | max 100 | 주, 도 (해외 주문) |
| redelivery_address.country_code | body | string | 아니오 | — | 국가 코드 (ISO 3166-1 alpha-2) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.admin_claim.update_on_behalf_validation_rules`).

**요청 예시**

```http
PATCH /api/modules/sirsoft-ecommerce/admin/{claimType}/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "reason_code": "예시값",
    "reason_detail": "예시값",
    "redelivery_address": [
        "서울특별시 강남구 테헤란로 1"
    ],
    "redelivery_address.recipient_name": "예시 이름",
    "redelivery_address.phone": "010-1234-5678",
    "redelivery_address.zipcode": "06234",
    "redelivery_address.address1": "서울특별시 강남구 테헤란로 1",
    "redelivery_address.address2": "서울특별시 강남구 테헤란로 1",
    "redelivery_address.city": "서울특별시 강남구 테헤란로 1",
    "redelivery_address.state": "서울특별시 강남구 테헤란로 1",
    "redelivery_address.country_code": "KR"
}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| claim | object | `{"id":26,"reason_code":"defective_product",…}` | 고친 신청서 상세 ([ClaimResource](#claim-resource) 상세 표현과 관리자 확장 필드) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "신청 내용을 수정했습니다.",
    "data": {
        "claim": {
            "id": 26,
            "claim_number": "RT20261010-0819150734",
            "claim_type": "return",
            "claim_type_label": "반품",
            "status": "requested",
            "status_label": "반품신청",
            "reason_code": "defective_product",
            "reason_label": "상품 불량/파손",
            "fault_type": "seller",
            "...": "ClaimResource 상세 표현 (관리자 확장 필드 포함)"
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.claims.update-status`)이 없거나, 신청서가 속한 주문이 운영자의 권한 범위 밖인 경우 (`auth.scope_denied`) |
| 422 | Unprocessable Entity | 요청 검증 실패 (`errors`), 수정할 수 없는 단계 (`claim_not_editable`), 그 유형에 없거나 비활성인 사유 (`claim_reason_unavailable`) |
| 404 | Not Found | 해당 유형에 그 ID 의 신청서가 없는 경우 (`exceptions.claim_not_found`) |
| 500 | Internal Server Error | 처리 중 예외 (`messages.claims.operation_failed`, 원인 요약은 `errors.detail`) |

<!-- @generated:end -->

**설명**

신청 내용(사유, 상세 사유, 교환 재발송지)을 운영자가 고칩니다 (교환, 반품, 환불 — S15). 고객 수정과 같은 경로를 운영자 축으로 쓰므로 판매자 귀책 사유도 고를 수 있고 판매자가 접수한 건도 고칠 수 있습니다. 수정 가능 단계는 고객 수정과 같습니다. 사유가 바뀌어 배송비가 다시 계산되면 결제 대기 건과 기수납액을 그 값에 맞춥니다.


### PUT /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/amounts
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.claims.amounts -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.claims.amounts`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ClaimController@updateAmounts`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.claims.update-amounts`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| claimType | path | string | 예 | — | 유형 경로 세그먼트 (`exchanges`, `returns`, `refunds`) |
| id | path | integer | 예 | — | 신청서 ID |
| claim_shipping_fee | body | number | 아니오 | min 0 | 클레임 배송비 (교환, 반품 — 반품 편도, 교환 왕복). 총 청구액과 다통화 표기(주문 스냅샷의 동결 환율)가 함께 다시 계산되고, 산정 근거 스냅샷에 `admin_adjusted` 가 남는다. 청구액이 0 이 되면 청구 방식은 자동으로 비워진다 |
| charge_method | body | string | 아니오 | — | 청구 방식 (교환, 반품 — `pay_on_request`, `pay_on_approval`, `deduct_from_refund`). 운영자 허용 목록(`claim.allowed_charge_methods`)에 있는 값만 받는다. 접수 때 청구 0원(청구 방식 없음)이던 신청서의 배송비를 양수로 올릴 때는 함께 보내야 한다 |
| admin_memo | body | string | 아니오 | max 2000 | 관리자 메모 (교환, 반품 — 보낸 요청만 갱신) |
| refund_amount | body | number | 아니오 | min 0 | PG 환불액 (환불신청서만, 숫자, 0 이상, 기본 통화). 다통화 표기는 주문 스냅샷의 동결 환율로 다시 계산된다 |
| refund_points_amount | body | number | 아니오 | min 0 | 마일리지 환불액 (환불신청서만, 숫자, 0 이상, 비회원 주문은 422) |
| refund_method | body | string | 아니오 | — | 환불 수단 (환불신청서만 — `pg`, `bank`, `points`). 이 주문의 결제수단이 지원하는 수단이어야 한다 |

**요청 예시**

```http
PUT /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/amounts HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "claim_shipping_fee": 1,
    "charge_method": "예시값",
    "admin_memo": "예시값",
    "refund_amount": "예시값",
    "refund_points_amount": "예시값",
    "refund_method": "예시값"
}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| claim | object | `{"id":41,"refund_amount":15000,…}` | 금액을 고친 신청서 상세 ([ClaimResource](#claim-resource) 상세 표현과 관리자 확장 필드) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "금액을 수정했습니다.",
    "data": {
        "claim": {
            "id": 41,
            "claim_number": "RF20261029-0304368688",
            "claim_type": "refund",
            "claim_type_label": "환불",
            "status": "approved",
            "status_label": "환불승인",
            "refund_amount": 15000,
            "refund_points_amount": 3000,
            "refund_method": "pg",
            "...": "ClaimResource 상세 표현 (관리자 확장 필드 포함)"
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.claims.update-amounts`)이 없거나, 신청서가 속한 주문이 운영자의 권한 범위 밖인 경우 (`auth.scope_denied`) |
| 422 | Unprocessable Entity | 다른 유형의 축을 보낸 경우 (`errors` 에 필드별 사유), 음수 금액이나 알 수 없는 청구 방식·환불 수단 (`errors`, 서비스 방어 검사는 `claim_amount_invalid`), 종결(취소·완료·반려·철회)된 신청서나 `processing` 환불신청서 (`claim_amounts_not_editable`), 청구 0원 신청서의 배송비를 올리면서 청구 방식을 함께 보내지 않은 경우 (`claim_charge_method_required`), 허용 목록 밖 청구 방식 (`claim_charge_method_not_allowed`), 이미 결제한 청구를 환불금 차감으로 바꾸는 경우 (`claim_charge_method_deduct_after_payment`), 환불액 합이 취소 가능 금액 초과 (`claim_refund_exceeds_cancellable`), 비회원 주문의 마일리지 환불 (`claim_refund_points_requires_member`), 결제수단이 지원하지 않는 환불 수단 (`claim_refund_method_unavailable`, PG 플러그인이 꺼진 경우 `pg_provider_inactive`) |
| 404 | Not Found | 해당 유형에 그 ID 의 신청서가 없는 경우 (`exceptions.claim_not_found`) |
| 500 | Internal Server Error | 처리 중 예외 (`messages.claims.operation_failed`, 원인 요약은 `errors.detail`) |

<!-- @generated:end -->

**설명**

신청서 금액을 고칩니다 (D18). 교환, 반품은 배송비와 청구 방식과 메모를, 환불신청서는 환불액과 환불 수단을 받습니다. 다른 유형의 축을 보내면 조용히 버리지 않고 요청 검증 422(`errors` 동반)로 명시 거절합니다. 환불신청서는 출처를 가리지 않아 구형 취소에서 온 행도 수정하고 실행할 수 있습니다.

접수 때 청구 0원(청구 방식 없음)이던 신청서의 배송비를 양수로 올릴 때 `charge_method` 를 함께 실어야 하는 것은 결제할 수 없는 청구가 남는 것을 막기 위해서입니다. 반대로 청구액이 0 이 되면 청구 방식은 자동으로 비워집니다.

환불액의 합(`refund_amount + refund_points_amount`)은 [취소 가능 금액(D19)](#get-apimodulessirsoft-ecommerceadminordersordercancellable-amount) 을 넘을 수 없습니다. 저장과 실행 모두 같은 식으로 다시 계산해 검사합니다.

교환, 반품의 청구액을 고치면 **아직 내지 않은 결제 대기 건**이 그 금액을 따라갑니다. 올리면 차액 대기 건이 생기고, 내리면 대기 건 금액이 줄거나 닫힙니다. **이미 낸 결제 건은 자동 환급하지 않습니다**(초과 수납은 운영이 처리). 받은 뒤 이미 낸 금액 이하로 내리면 남아 있던 차액 대기 건만 닫힙니다(`charge_settled`).

수정 전후 금액과 작업자는 `sirsoft-ecommerce.claim.{type}.amounts_updated` 훅으로 발행되어 활동 로그의 기록 근거가 됩니다.


### DELETE /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/images
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.claims.images.clear -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.claims.images.clear`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ClaimController@destroyImages`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.claims.update-status`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| claimType | path | string | 예 | — | 유형 경로 세그먼트 (`exchanges`, `returns`, `refunds`) |
| id | path | integer | 예 | — | 신청서 ID |

**요청 예시**

```http
DELETE /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/images HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| deleted | integer | `2` | 지운 첨부 수 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "첨부 이미지를 모두 삭제했습니다.",
    "data": {
        "deleted": 2
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.claims.update-status`)이 없거나, 신청서가 속한 주문이 운영자의 권한 범위 밖인 경우 (`auth.scope_denied`) |
| 404 | Not Found | 해당 유형에 그 ID 의 신청서가 없는 경우 (`exceptions.claim_not_found`) |
| 500 | Internal Server Error | 처리 중 예외 (`messages.claims.operation_failed`, 원인 요약은 `errors.detail`) |

<!-- @generated:end -->

**설명**

신청서의 첨부를 파일까지 모두 지웁니다 (반려, 종결 건 정리). 되돌릴 수 없습니다. 한 장만 지우려면 `DELETE …/images/{image}` 를 씁니다.


### POST /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/images
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.claims.images.store -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.claims.images.store`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ClaimController@storeImage`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.claims.update-status`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| claimType | path | string | 예 | — | 유형 경로 세그먼트 (`exchanges`, `returns`, `refunds`) |
| id | path | integer | 예 | — | 신청서 ID |
| file | body | file | 예 | max 2048 | 이미지 파일 (multipart). `image` 이름(종전 계약의 별칭)으로 보내도 받는다 — 둘 중 하나만 보내며, 둘 다 오면 `image` 쪽을 쓴다. 허용 확장자와 최대 용량은 상세 봉투의 `attachment_settings` 를 따른다 |

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/images HTTP/1.1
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

_단건 응답: 올린 첨부 하나 ([ClaimImageResource](#claim-image-resource)) 와 같은 값을 담은 별칭 `image`._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `12` | 첨부 ID (한 장 삭제가 받는 값) |
| hash | string | `a1b2c3d4e5f6` | 내려받기 경로 식별자 |
| claimable_type | string | `return` | 귀속 신청서 유형 |
| claimable_id | integer | `26` | 귀속 신청서 ID |
| original_name | string | `evidence.jpg` | 올린 파일 이름 (`original_filename` 은 같은 값의 별칭) |
| mime_type | string | `image/jpeg` | 파일 형식 |
| size | integer | `184320` | 파일 크기 (바이트, 표기는 `size_formatted`) |
| is_image | boolean | `true` | 이미지인지 |
| width | integer\|null | `1200` | 가로 픽셀 |
| height | integer\|null | `900` | 세로 픽셀 |
| sort_order | integer | `1` | 정렬 순서 (`order` 는 같은 값의 별칭) |
| uploader_type | string | `admin` | 올린 쪽. 이 경로는 늘 `admin`(운영자 업로드) |
| uploader_type_label | string\|null | `운영자` | 올린 쪽 라벨 |
| download_url | string | `/api/modules/sirsoft-ecommerce/claim-image/{hash}?expires=…&signature=…` | 서명된 임시 내려받기 주소 |
| created_at | string | `2026-11-01 10:15:00` | 올린 일시 |
| image | object | `{"id":12,"hash":"a1b2c3d4e5f6",…}` | 같은 첨부의 별칭 (종전 계약 호환) |

**응답 예시**

```http
HTTP/1.1 201
```

```json
{
    "success": true,
    "message": "이미지를 첨부했습니다.",
    "data": {
        "id": 12,
        "hash": "a1b2c3d4e5f6",
        "claimable_type": "return",
        "claimable_id": 26,
        "original_name": "evidence.jpg",
        "original_filename": "evidence.jpg",
        "mime_type": "image/jpeg",
        "size": 184320,
        "size_formatted": "180 KB",
        "is_image": true,
        "width": 1200,
        "height": 900,
        "sort_order": 1,
        "order": 1,
        "uploader_type": "admin",
        "uploader_type_label": "운영자",
        "download_url": "/api/modules/sirsoft-ecommerce/claim-image/a1b2c3d4e5f6?expires=…&signature=…",
        "created_at": "2026-11-01 10:15:00",
        "image": {
            "id": 12,
            "hash": "a1b2c3d4e5f6",
            "...": "(위와 같은 첨부 표현)"
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.claims.update-status`)이 없거나, 신청서가 속한 주문이 운영자의 권한 범위 밖인 경우 (`auth.scope_denied`) |
| 422 | Unprocessable Entity | 파일 형식, 용량 위반 (`errors`), 첨부 장수 상한(`claim.max_images`) 초과 |
| 404 | Not Found | 해당 유형에 그 ID 의 신청서가 없는 경우 (`exceptions.claim_not_found`) |
| 500 | Internal Server Error | 처리 중 예외 (`messages.claims.operation_failed`, 원인 요약은 `errors.detail`) |

<!-- @generated:end -->

**설명**

이미 귀속된 신청서에 운영자가 첨부를 더합니다 (예: 회수 상품 검수 사진). 올린 첨부는 운영자 업로드(`uploader_type = admin`)로 기록되는데, 분쟁 때 어느 쪽이 낸 증빙인지가 판정을 가르기 때문입니다. 응답은 첨부 하나를 `data` 에 그대로 싣고, `data.image` 는 종전 계약 호출부를 위한 같은 값의 별칭입니다.


### DELETE /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/images/{image}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.claims.images.destroy -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.claims.images.destroy`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ClaimController@destroyImage`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.claims.update-status`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| claimType | path | string | 예 | — | 유형 경로 세그먼트 (`exchanges`, `returns`, `refunds`) |
| id | path | integer | 예 | — | 신청서 ID |
| image | path | integer | 예 | — | 첨부 ID (그 신청서에 귀속된 첨부여야 한다) |

**요청 예시**

```http
DELETE /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/images/{image} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| deleted | integer | `1` | 지운 첨부 수 (늘 1) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "첨부 이미지를 삭제했습니다.",
    "data": {
        "deleted": 1
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.claims.update-status`)이 없거나, 신청서가 속한 주문이 운영자의 권한 범위 밖인 경우 (`auth.scope_denied`) |
| 404 | Not Found | 신청서가 없는 경우 (`exceptions.claim_not_found`), 그 신청서의 첨부가 아닌 경우 (`exceptions.claim_image_not_found`) |
| 500 | Internal Server Error | 처리 중 예외 (`messages.claims.operation_failed`, 원인 요약은 `errors.detail`) |

<!-- @generated:end -->

**설명**

첨부 한 장을 파일까지 지웁니다. 개인정보가 찍힌 사진 한 장 때문에 정상 증빙까지 잃지 않게 하는 경로이며 되돌릴 수 없습니다. 권한 게이트는 「클레임을 다룰 수 있다」만 말하고 소유를 말하지 않으므로, 첨부가 그 신청서 것인지 따로 확인합니다 — 그러지 않으면 아무 신청서 상세에서나 남의 첨부 ID 를 넣어 지울 수 있습니다.


### POST /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/items/restore-stock
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.claims.items.restore-stock -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.claims.items.restore-stock`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ClaimController@restoreStock`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.claims.update-status`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| claimType | path | string | 예 | — | 유형 경로 세그먼트 (`exchanges`, `returns` — 환불은 이 축이 없다) |
| id | path | integer | 예 | — | 신청서 ID |
| items | body | array | 아니오 | max 200 | 복구할 신청 상품 행 ID 목록 (정수 배열, 비우면 복구 가능한 행 전부) |

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/items/restore-stock HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "items": [
        "예시값"
    ]
}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| claim | object | `{"id":26,"status":"completed",…}` | 복구 뒤 신청서 상세 ([ClaimResource](#claim-resource) 상세 표현과 관리자 확장 필드) |
| restored | array | `[{"id":16,"quantity":1}]` | 이번에 재고를 복구한 행 `{id, quantity}` |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "재고를 복구했습니다.",
    "data": {
        "claim": {
            "id": 26,
            "claim_number": "RT20261010-0819150734",
            "claim_type": "return",
            "claim_type_label": "반품",
            "status": "completed",
            "status_label": "반품완료",
            "...": "ClaimResource 상세 표현 (관리자 확장 필드 포함)"
        },
        "restored": [
            {
                "id": 16,
                "quantity": 1
            }
        ]
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.claims.update-status`)이 없거나, 신청서가 속한 주문이 운영자의 권한 범위 밖인 경우 (`auth.scope_denied`) |
| 422 | Unprocessable Entity | `items` 형식 위반 (`errors`), 복구할 행이 없는 경우 (`claim_stock_restore_not_eligible`) |
| 404 | Not Found | 해당 유형에 그 ID 의 신청서가 없는 경우 (`exceptions.claim_not_found`) |
| 500 | Internal Server Error | 처리 중 예외 (`messages.claims.operation_failed`, 원인 요약은 `errors.detail`) |

<!-- @generated:end -->

**설명**

완료됐지만 재고를 복구하지 않은 상품 행의 재고를 뒤늦게 복구합니다 (교환, 반품 — S13). 완료 모달에서 복구를 끄거나 잊은 뒤의 입구입니다. 멱등합니다 — 행을 잠근 뒤 `is_stock_restored` 를 다시 읽어 이미 복구된 행은 건너뛰므로 여러 번 불러도 결과가 같습니다. 선교환에서 「미회수로 완료」 한 행은 대상이 아닙니다.

훅: `sirsoft-ecommerce.claim.{exchange|return}.after_stock_restore`(신청서, 복구 행, 처리자 — 커밋 뒤).


### PATCH /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/options/bulk-status
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.claims.options.bulk-status -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.claims.options.bulk-status`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ClaimController@bulkOptionStatus`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.claims.update-status`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| claimType | path | string | 예 | — | 유형 경로 세그먼트 (`exchanges`, `returns`, `refunds`) |
| id | path | integer | 예 | — | 신청서 ID |
| items | body | array | 예 | min 1, max 200 | 전이 지시 `[{id, quantity?}]` (1~200건). 객체 한 모양만 받는다 — 스칼라 배열(`[55, 56]`)은 422. `id` 는 이 신청서의 상품 행이어야 하고 같은 `id` 를 두 줄로 보내도 422. `quantity` 는 1 이상이며 생략하면 전량이다. 행 수량보다 적게 주면 그 행이 갈라져 전이분은 원래 행에 남고 잔여가 새 행으로 나간다 |
| status | body | string | 예 | — | 목표 상태. 유형별 관리자 어휘에서 `payment_pending` 을 뺀 값 (결제는 신청서 단위 축) |
| reject_reason | body | string | 아니오 | max 2000 | `status=rejected` 일 때 필수. 반려 사유. 상품 행에는 사유 칸이 없어 신청서의 `reject_reason` 한 칸에 남는다 — 상품 전부를 반려해 신청서가 따라 반려될 때도, 일부만 반려해 신청서가 그대로일 때도 |
| carrier_id | body | integer | 아니오 | — | 택배사 ID. `status` 가 `collecting`(회수중), `redelivering`(발송중) 이면 필수. 전이하는 상품 행에 적힌다 (회수중은 회수 송장, 발송중은 재발송 송장). 회수도착, 발송도착 전이에는 선택으로 함께 실을 수 있다 |
| tracking_number | body | string | 아니오 | max 50 | 운송장 번호. `carrier_id` 와 같은 규칙 (`collecting`, `redelivering` 이면 필수) |
| completion | body | array | 아니오 | — | `status=completed` 일 때 필수. 완료 처리 옵션 객체로 단건 전이(`{id}/status`)와 같은 계약이다. 고른 상품만 이번 라운드에 완료한다 (부분 완료). 환불신청서의 완료는 환불 실행의 소유라 422 |
| completion.restore_stock_by_item | body | array | 아니오 | — | 신청 상품 행 ID 에서 재고 복구 여부로 가는 맵 (`{"55": true}`). 맵에 없는 행은 복구하지 않는다 |
| completion.create_refund_request | body | boolean | 아니오 | — | `completion` 과 함께 필수. 환불신청서를 지금 접수할지 (`false` 면 만들지 않는다) |
| completion.unreturned | body | array | 아니오 | — | 선교환 「미회수로 완료」. 행 ID 에서 사유(필수, 2000자 이하)로 가는 맵. 그 행은 재고를 복구하지 않는다 |

**요청 예시**

```http
PATCH /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/options/bulk-status HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "items": [
        "예시값"
    ],
    "status": "예시값",
    "reject_reason": "예시값",
    "carrier_id": 1,
    "tracking_number": "예시값",
    "completion": [
        "예시값"
    ],
    "completion.restore_stock_by_item": [
        "예시값"
    ],
    "completion.create_refund_request": true,
    "completion.unreturned": [
        "예시값"
    ]
}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| succeeded | array | `[55]` | 전이한 상품 행 ID |
| skipped | array | `[{"id":56,"message":"…"}]` | 건너뛴 행 `{id, message}` |
| split | array | `[{"id":55,"quantity":2,"remainder_id":91,"remainder_quantity":1}]` | 이번 지시로 갈라진 행 (`id` 는 전이된 쪽으로 운영자가 체크한 행 ID 그대로, `remainder_id` 는 신청 상태로 남은 새 행). 표가 한 줄 늘어난 까닭을 운영자가 스스로 해석하지 않게 알려 준다 |
| payment_requested | boolean | `true` | 승인 지시가 추가결제 요청으로 우회된 경우에만 실린다 (그때 `succeeded` 는 빈 배열) |
| claim | object | `{"id":26,"status":"collecting",…}` | 전이 뒤 신청서 상세. 헤더 상태는 살아 있는 상품이 모두 같은 상태에 도달했을 때 따라간다 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "신청 상품 상태 변경을 처리했습니다.",
    "data": {
        "succeeded": [
            55
        ],
        "skipped": [
            {
                "id": 56,
                "message": "반품반려 에서 반품회수중 로는 상태를 변경할 수 없습니다."
            }
        ],
        "split": [
            {
                "id": 55,
                "quantity": 2,
                "remainder_id": 91,
                "remainder_quantity": 1
            }
        ],
        "claim": {
            "id": 26,
            "claim_number": "RT20261010-0819150734",
            "claim_type": "return",
            "claim_type_label": "반품",
            "status": "collecting",
            "status_label": "반품회수중",
            "...": "ClaimResource 상세 표현 (관리자 확장 필드 포함)"
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.claims.update-status`)이 없거나, 신청서가 속한 주문이 운영자의 권한 범위 밖인 경우 (`auth.scope_denied`) |
| 422 | Unprocessable Entity | 요청 검증 실패 (스칼라 배열, 다른 신청서의 행, 중복 행, 어휘 밖 상태 — `errors`), 환불신청서의 완료 지시 (`claim_completion_flow_required`), 쿠폰, 재고, 마일리지 복원 실패 (`messages.claims.side_effect_failed`) |
| 404 | Not Found | 신청서가 없거나 취소신청서인 경우 (`exceptions.claim_not_found`) |
| 500 | Internal Server Error | 처리 중 예외 (`messages.claims.operation_failed`, 원인 요약은 `errors.detail`) |

<!-- @generated:end -->

**설명**

체크한 상품 행 단위로 상태를 일괄 전이합니다 (D25 — 체크한 상품 배열. 교환, 반품, 환불). 취소신청서는 이 축이 없습니다 — 생성이 곧 확정이라 옮길 상태가 없습니다.

스칼라 배열을 하위호환으로 남기지 않은 이유: 두 모양을 받으면 `items` 의 상위 스코프 검사가 둘로 갈라져 「다른 신청서의 행이 통과」 하는 결함이 되살아나고, 배포 중 두 형태가 섞여도 아무 데도 드러나지 않습니다. 스칼라가 오면 `422` 로 드러나야 합니다.

상품 단위 전이에는 메모 파라미터가 없습니다 — 상품 행에는 저장 지점이 없고, 신청서(헤더) 메모는 단건 전이(`{id}/status`)가 담당합니다. 반려 사유는 받습니다 — 구매자 화면은 신청서의 `reject_reason` 칸이 차 있으면 신청서 상태와 무관하게 보여 줍니다(예전에는 받지 않아 상품을 모두 반려하면 신청서가 사유 없이 반려됐습니다).

부분 수량 전이 요청 예:

```json
{
  "items": [{"id": 55, "quantity": 2}, {"id": 56}],
  "status": "rejected",
  "reject_reason": "상품 상태 확인 결과 반품 사유에 해당하지 않습니다."
}
```

헤더 상태는 살아 있는 상품이 모두 같은 상태에 도달했을 때 따라갑니다(`claim` 으로 확인). 다만 환불신청서의 헤더는 `processing`, `completed` 로는 따라가지 않습니다 — 둘 다 환불 실행이 소유하는 상태라, 따라가면 돈이 움직이지 않았는데 신청서가 처리중으로 보입니다.

환불신청서에서 상품이 반려되면 신청서 환불액이 **반려분만큼** 다시 계산되고(D18 저장 경로를 그대로 탑니다 — 활동로그에 전/후가 남습니다), 반려 행의 `refund_amount` 는 0 이 됩니다.


### PATCH /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/options/tracking
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.claims.options.tracking -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.claims.options.tracking`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ClaimController@updateItemTracking`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.claims.update-status`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| claimType | path | string | 예 | — | 유형 경로 세그먼트 (`exchanges`, `returns` — 환불은 이 축이 없다) |
| id | path | integer | 예 | — | 신청서 ID |
| direction | body | string | 예 | — | 송장 방향 (`collection` 회수, `redelivery` 재발송 — 교환만. 반품에 재발송이면 422 `claim_tracking_direction_not_allowed`) |
| carrier_id | body | integer | 아니오 | — | 택배사 ID (`ecommerce_shipping_carriers`). `tracking_number` 와 둘 다 보내거나 둘 다 비운다 (둘 다 비우면 송장을 지운다) |
| tracking_number | body | string | 아니오 | max 50 | 운송장 번호 (50자는 DB 칸 길이). `carrier_id` 와 짝으로만 받는다 (하나만 오면 422 `claim_tracking_incomplete`) |
| items | body | array | 예 | min 1, max 200 | 대상 상품 행 `[{id, quantity?}]` (1~200건). `id` 가 이 신청서의 행이 아니면 404 (다른 신청서의 행이 있다는 사실을 422 로 드러내지 않는다). 수량을 행보다 적게 주면 그 행을 쪼개 지정 수량 행에만 적고, 잔여 행은 원래 송장을 그대로 가진다 |

**요청 예시**

```http
PATCH /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/options/tracking HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "direction": "예시값",
    "carrier_id": 1,
    "tracking_number": "예시값",
    "items": [
        "예시값"
    ]
}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| claim | object | `{"id":26,"items":[…],…}` | 송장을 적은 뒤 신청서 상세 (행마다 `collection_*`, `redelivery_*` 송장 필드 갱신) |
| split | array | `[{"id":16,"quantity":1,"remainder_id":92,"remainder_quantity":2}]` | 쪼갠 행 `{id, quantity, remainder_id, remainder_quantity}` |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "운송장 정보를 저장했습니다.",
    "data": {
        "claim": {
            "id": 26,
            "claim_number": "RT20261010-0819150734",
            "claim_type": "return",
            "claim_type_label": "반품",
            "status": "approved",
            "status_label": "반품승인",
            "...": "ClaimResource 상세 표현 (관리자 확장 필드 포함)"
        },
        "split": []
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.claims.update-status`)이 없거나, 신청서가 속한 주문이 운영자의 권한 범위 밖인 경우 (`auth.scope_denied`) |
| 422 | Unprocessable Entity | 택배사와 운송장 중 하나만 온 경우 (`claim_tracking_incomplete`), 반품에 재발송 방향 (`claim_tracking_direction_not_allowed`), 송장을 쓸 수 없는 행 상태 (`claim_tracking_item_not_eligible`), 회수지가 다른 상품을 한 운송장으로 묶은 경우 (`claim_tracking_mixed_return_address`), 회수중, 발송중 행의 송장을 지우려는 경우 (`claim_tracking_required`) |
| 404 | Not Found | 신청서가 없는 경우 (`exceptions.claim_not_found`), 이 신청서의 상품 행이 아닌 경우 (`exceptions.claim_item_not_found`) |
| 500 | Internal Server Error | 처리 중 예외 (`messages.claims.operation_failed`, 원인 요약은 `errors.detail`) |

<!-- @generated:end -->

**설명**

「송장만 저장」 입니다. 고른 상품 행에 한 방향 송장을 적고 상태는 옮기지 않습니다 (교환, 반품 — R7). 송장은 상품 행마다 있어 한 신청서 안에서 상품마다 다른 택배로 오갈 수 있고(다중 송장), 한 행을 고쳐도 같은 운송장을 쓰는 다른 행은 바뀌지 않습니다(R3). 수량을 지정하면 그 행을 먼저 쪼갭니다(R4). 둘 다 비우고 저장하면 그 행의 송장을 지우지만, 회수중, 발송중 행의 송장은 지울 수 없습니다(R6, R7).

쓸 수 있는 행 상태(R5) — 밖이면 `422 claim_tracking_item_not_eligible` 입니다.

| 유형, 방향 | 쓸 수 있는 행 상태 |
| --- | --- |
| 반품 회수 | 승인, 회수준비중, 회수중 |
| 교환 회수 (일반) | 승인, 회수준비중, 회수중 |
| 교환 회수 (선교환) | 승인, 발송준비중, 발송중, 발송도착 |
| 교환 재발송 (일반) | 회수도착, 발송준비중, 발송중 |
| 교환 재발송 (선교환) | 승인, 발송준비중, 발송중 |

한 상자는 한 회수지로 가므로, 한 회수 운송장에 묶이는 행은 이번에 쓰는 행끼리는 물론 같은 신청서에서 이미 같은 운송장을 가진 다른 행과도 회수지가 같아야 합니다(R8).

발송중 행의 재발송 송장을 고치면 그 행의 교환품 새 주문상품 배송 행 송장도 함께 바뀝니다(R11). 그 새 배송 행은 원 배송 행의 정책, 송장만 승계하고 **배송비 칸은 0** 입니다 — 배송비는 원 행에 남습니다(재발송은 고객이 낸 배송이 아닙니다).

훅: `sirsoft-ecommerce.claim.{exchange|return}.before_tracking_update` → `filter_tracking_update_data`(`carrier_id`, `tracking_number` 만 조정) → 커밋 뒤 `after_tracking_update`(행별 전/후 변경 목록).


### POST /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/refund-request
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.claims.refund-request -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.claims.refund-request`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ClaimController@storeRefundRequest`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.claims.update-status`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| claimType | path | string | 예 | — | 유형 경로 세그먼트 (`exchanges`, `returns` — 환불은 이 축이 없다) |
| id | path | integer | 예 | — | 신청서 ID |

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/refund-request HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| refund | object | `{"id":42,"claim_number":"RF…","claim_type":"refund","status":"requested",…}` | 새로 접수한 환불신청서 ([ClaimResource](#claim-resource) 와 관리자 확장 필드) |

**응답 예시**

```http
HTTP/1.1 201
```

```json
{
    "success": true,
    "message": "환불신청서를 접수했습니다.",
    "data": {
        "refund": {
            "id": 42,
            "claim_number": "RF20261101-1015001234",
            "claim_type": "refund",
            "claim_type_label": "환불",
            "status": "requested",
            "status_label": "환불신청",
            "...": "ClaimResource 표현 (관리자 확장 필드 포함)"
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.claims.update-status`)이 없거나, 신청서가 속한 주문이 운영자의 권한 범위 밖인 경우 (`auth.scope_denied`) |
| 404 | Not Found | 해당 유형에 그 ID 의 신청서가 없는 경우 (`exceptions.claim_not_found`) |
| 422 | Unprocessable Entity | 완료된 상품이 없는 경우 (`claim_completion_items_invalid`), 이미 모두 접수된 경우 (`claim_refund_request_exists`), 환불 대상이 없는 경우 (`claim_refund_not_applicable`) |
| 500 | Internal Server Error | 처리 중 예외 (`messages.claims.operation_failed`, 원인 요약은 `errors.detail`) |

<!-- @generated:end -->

**설명**

완료 때 접수하지 않은 신청서의 환불신청서를 수동으로 접수합니다 (D26 — 교환, 반품). 반품은 신청서당 한 건으로 완료된 상품 전체를 담고, 교환은 완료 라운드마다 접수할 수 있어 완료됐으나 아직 접수되지 않은 저가 상품을 모아 한 건을 만듭니다. 화면은 이미 접수됨과 환불 대상 없음을 구분해 안내합니다.


### PATCH /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/status
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.claims.status -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.claims.status`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ClaimController@updateStatus`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.claims.update-status`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| claimType | path | string | 예 | — | 유형 경로 세그먼트 (`exchanges`, `returns`, `refunds`) |
| id | path | integer | 예 | — | 신청서 ID |
| status | body | string | 예 | — | 목표 상태. 유형별 관리자 어휘(`adminAssignableValues()`) — 교환, 반품은 `requested`, `paid`, `withdrawn` 을 뺀 전체(교환 11종, 반품 8종), 환불은 `approved`, `on_hold`, `rejected` 3종 |
| reject_reason | body | string | 아니오 | max 2000 | `status=rejected` 일 때 필수(비우면 422). 구매자 화면에 그대로 안내되는 반려 사유. `status=completed` 에는 적용되지 않는다 |
| admin_memo | body | string | 아니오 | max 2000 | 관리자 메모 (교환, 반품만 저장 — 환불은 저장 컬럼이 없어 반영되지 않는다. 보낸 요청만 갱신하고 빠지면 기존값 유지). `status=completed` 에는 적용되지 않는다 |
| carrier_id | body | integer | 아니오 | — | 택배사 ID. 회수중, 발송중, 회수도착, 발송도착 전이가 싣는 송장은 옮겨지는 상품 행에 쓰인다 |
| tracking_number | body | string | 아니오 | max 50 | 운송장 번호 (상한은 DB 칸 길이). 회수중, 발송중은 송장이 있어야 들어간다 (요청에 없으면 각 행이 이미 가진 송장) |
| completion | body | array | 아니오 | — | `status=completed` 일 때 필수. 완료 처리 옵션 객체 (D26 완료 처리 창) |
| completion.restore_stock_by_item | body | array | 아니오 | — | 신청 상품 행 ID 에서 재고 복구 여부로 가는 맵 (`{"55": true}`). 맵에 없는 행은 복구하지 않는다 |
| completion.create_refund_request | body | boolean | 아니오 | — | `completion` 과 함께 필수. 환불신청서를 지금 접수할지 (`false` 면 만들지 않는다). 반품은 **회차마다** 환불이 연결되지 않은 완료 상품으로 접수한다(S7) |
| completion.unreturned | body | array | 아니오 | — | 선교환 「미회수로 완료」. 행 ID 에서 `{reason}`(필수, 2000자 이하)으로 가는 맵. 그 행은 재고를 복구하지 않고 `unreturned_at`, `unreturned_reason` 이 남는다 |

**요청 예시**

```http
PATCH /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/status HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "status": "예시값",
    "reject_reason": "예시값",
    "admin_memo": "예시값",
    "carrier_id": 1,
    "tracking_number": "예시값",
    "completion": [
        "예시값"
    ],
    "completion.restore_stock_by_item": [
        "예시값"
    ],
    "completion.create_refund_request": true,
    "completion.unreturned": [
        "예시값"
    ]
}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| claim | object | `{"id":26,"status":"approved",…}` | 전이 뒤 신청서 상세 ([ClaimResource](#claim-resource) 상세 표현과 관리자 확장 필드) |
| payment_requested | boolean | `false` | 승인 지시가 추가결제 요청으로 우회됐는지 (참이면 메시지도 「추가결제를 요청했습니다」) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "신청 상태가 변경되었습니다.",
    "data": {
        "claim": {
            "id": 26,
            "claim_number": "RT20261010-0819150734",
            "claim_type": "return",
            "claim_type_label": "반품",
            "status": "approved",
            "status_label": "반품승인",
            "...": "ClaimResource 상세 표현 (관리자 확장 필드 포함)"
        },
        "payment_requested": false
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.claims.update-status`)이 없거나, 신청서가 속한 주문이 운영자의 권한 범위 밖인 경우 (`auth.scope_denied`) |
| 422 | Unprocessable Entity | 요청 검증 실패 (어휘 밖 상태, 반려 사유나 완료 옵션 누락 — `errors`), 도메인 거절 (`message` 만): 전이 게이트 위반 (`claim_transition_not_allowed`), 미수납 승인 (`claim_payment_outstanding`), 청구 없는 결제 요청 (`claim_payment_not_required`), 송장 없는 회수중, 발송중 (`claim_tracking_required`), 완료 절차 밖 완료 (`claim_completion_flow_required`). 쿠폰, 재고, 마일리지 복원 실패로 되돌린 경우 (`messages.claims.side_effect_failed`, 원인은 `errors.detail`) |
| 404 | Not Found | 해당 유형에 그 ID 의 신청서가 없는 경우 (`exceptions.claim_not_found`) |
| 500 | Internal Server Error | 처리 중 예외 (`messages.claims.operation_failed`, 원인 요약은 `errors.detail`) |

<!-- @generated:end -->

**설명**

신청서 한 건의 상태를 옮깁니다. 완료(`status=completed`)는 `completion` 객체가 있어야 하고 완료 분기는 `completion` 만 처리합니다 — `reject_reason`, `admin_memo` 는 완료 전이에 적용되지 않습니다(완료 처리 창 D26 에도 해당 입력이 없다).

**회수중, 발송중은 송장이 있어야 들어갑니다.** 택배가 물건을 싣고 가는 중이라는 사실이라, 송장 없이 들어가면 고객 알림의 운송장 칸이 빈 채로 나갑니다. 판정은 **옮겨지는 상품 행마다**입니다 — 요청이 송장을 싣지 않으면 각 행이 이미 가진 자기 송장이 있어야 하고, 다른 행의 송장을 빌려 쓰지 않습니다. 세 입구(이 API, 목록 일괄, 상품 단위)가 같은 규칙이며 서비스(`RecordsClaimTracking`)도 한 번 더 막습니다(`claim_tracking_required`).

**회수, 재발송 단계는 앞으로 건너뛸 수 있습니다** — 승인 → 회수준비중, 회수중, 회수도착 / 회수준비중 → 회수중, 회수도착 / 교환 회수도착 → 발송준비중, 발송중, 발송도착 / 발송준비중 → 발송중, 발송도착. 승인은 건너뛰지 않습니다(추가결제 확인, 교환품 재고 차감). 건너뛴 단계의 기록(회수도착, 발송도착 시각)과 부수효과(교환품 새 주문상품 생성, 배송완료)는 목표 단계가 수행하고, 고객 알림은 목표 상태 한 통입니다.

**승인과 추가결제의 상호작용**

| 신청서 상태 | 요청 | 결과 |
| --- | --- | --- |
| 미수납 청구 있음 + `pay_on_approval` | `status=approved` | 승인 대신 **결제 요청** — 결제 건(CP) 생성 + 결제대기 전이, 응답 `payment_requested=true`. 결제 확정 시 `paid` 를 거쳐 자동 승인 |
| 미수납 청구 있음 + `pay_on_request` | `status=approved` | `422` `claim_payment_outstanding` — 결제 완료 후 다시 승인 |
| 청구 없음(전액 수납, 환불금 차감 포함) | `status=payment_pending` | `422` `claim_payment_not_required` |
| 청구 있음 | `status=payment_pending` | 결제 건 생성(없으면) + 결제대기 전이, `payment_requested=true` |
| 결제 건 있음(대기, 결제완료) | `status=rejected` | 반려 전이 직후 **구매자 철회와 같은 정리** — 대기 건은 취소(`cancelled`), 결제된 건은 환급한다(`ClaimPaymentService::refundPaymentsForClaim()`). 반려된 신청서에 결제가 열린 채 남지 않게 하는 계약이다. 환급이 PG 를 거치면 응답이 그 왕복만큼 늦어지고, 환급이 실패하면 신청서는 반려된 채 오류가 돌아온다(철회와 같은 설계) |


### POST /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/tracking/deliver
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.claims.tracking.deliver -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.claims.tracking.deliver`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ClaimController@deliverTracking`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.claims.update-status`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| claimType | path | string | 예 | — | 유형 경로 세그먼트 (`exchanges`, `returns` — 환불은 이 축이 없다) |
| id | path | integer | 예 | — | 신청서 ID |
| direction | body | string | 예 | — | 송장 방향 (`collection` 회수, `redelivery` 재발송) |
| carrier_id | body | integer | 예 | — | 택배사 ID |
| tracking_number | body | string | 예 | max 50 | 도착 처리할 운송장 번호 (이 운송장에 묶인 상품 행 전부가 대상) |

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/tracking/deliver HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "direction": "예시값",
    "carrier_id": 1,
    "tracking_number": "예시값"
}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| claim | object | `{"id":26,"status":"collected",…}` | 도착 처리 뒤 신청서 상세 |
| succeeded | array | `[16]` | 도착 처리한 상품 행 ID |
| skipped | array | `[{"id":17,"message":"…"}]` | 건너뛴 행 `{id, message}` (이미 도착, 전이 불가) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "운송장의 상품을 도착 처리했습니다.",
    "data": {
        "claim": {
            "id": 26,
            "claim_number": "RT20261010-0819150734",
            "claim_type": "return",
            "claim_type_label": "반품",
            "status": "collected",
            "status_label": "반품회수도착",
            "...": "ClaimResource 상세 표현 (관리자 확장 필드 포함)"
        },
        "succeeded": [
            16
        ],
        "skipped": []
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.claims.update-status`)이 없거나, 신청서가 속한 주문이 운영자의 권한 범위 밖인 경우 (`auth.scope_denied`) |
| 422 | Unprocessable Entity | 요청 검증 실패 (`errors`), 그 운송장을 가진 행이 없는 경우 (`claim_tracking_not_found`) |
| 404 | Not Found | 해당 유형에 그 ID 의 신청서가 없는 경우 (`exceptions.claim_not_found`) |
| 500 | Internal Server Error | 처리 중 예외 (`messages.claims.operation_failed`, 원인 요약은 `errors.detail`) |

<!-- @generated:end -->

**설명**

운송장 한 개에 묶인 상품 행을 한꺼번에 도착 처리합니다 (교환, 반품 — 배송 정보 탭의 [도착 처리], R9). 일반 흐름은 행을 회수도착(`collected`)이나 발송도착(`redelivered`)으로 옮기고, 선교환의 회수 방향은 상태를 옮기지 않고 행의 `collected_at` 만 찍습니다. 옮길 수 없는 행(이미 도착, 전이 불가)은 건너뛰고 사유와 함께 `skipped` 로 돌려줍니다.


### POST /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/withdraw
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.claims.withdraw -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.claims.withdraw`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ClaimController@withdrawOnBehalf`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.claims.update-status`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| claimType | path | string | 예 | — | 유형 경로 세그먼트 (`exchanges`, `returns`, `refunds`) |
| id | path | integer | 예 | — | 신청서 ID |
| reason | body | string | 예 | max 2000 | 철회 사유 (신청서 `withdraw_reason` 에 남고 철회자는 운영자로 `withdrawn_by_admin` 에 기록된다) |

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/{claimType}/{id}/withdraw HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "reason": "예시값"
}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| claim | object | `{"id":26,"status":"withdrawn",…}` | 철회 뒤 신청서 상세 ([ClaimResource](#claim-resource) 상세 표현과 관리자 확장 필드) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "고객 요청으로 신청을 철회했습니다.",
    "data": {
        "claim": {
            "id": 26,
            "claim_number": "RT20261010-0819150734",
            "claim_type": "return",
            "claim_type_label": "반품",
            "status": "withdrawn",
            "status_label": "반품철회",
            "withdrawn_by_admin_name": "관리자",
            "...": "ClaimResource 상세 표현 (관리자 확장 필드 포함)"
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.claims.update-status`)이 없거나, 신청서가 속한 주문이 운영자의 권한 범위 밖인 경우 (`auth.scope_denied`) |
| 422 | Unprocessable Entity | `reason` 누락이나 2000자 초과 (`errors`), 철회할 수 없는 단계 (`claim_not_withdrawable`) |
| 404 | Not Found | 해당 유형에 그 ID 의 신청서가 없는 경우 (`exceptions.claim_not_found`) |
| 500 | Internal Server Error | 처리 중 예외 (`messages.claims.operation_failed`, 원인 요약은 `errors.detail`) |

<!-- @generated:end -->

**설명**

고객 요청으로 신청을 대신 철회합니다 (교환, 반품, 환불 — S14). 예전에는 운영자가 반려만 할 수 있어 고객에게 「반려되었습니다」 가 나갔습니다. 철회할 수 있는 단계는 고객 철회와 같고(`isWithdrawable()`) 판매자가 접수한 건도 거둘 수 있습니다. 결제 환급은 기존 철회 경로를 그대로 타고, 고객 알림에는 「고객님 요청으로 판매자가 철회했습니다」(`withdraw_origin_notice`)가 붙습니다.


### GET /api/modules/sirsoft-ecommerce/user/claims
<!-- @generated:start:api.modules.sirsoft-ecommerce.user.claims.index -->
- **라우트명**: `api.modules.sirsoft-ecommerce.user.claims.index`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\User\ClaimController@index`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.user-claims.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| type | query | string | 아니오 | `exchange`, `return`, `refund`, `cancel` | 조회할 클레임 유형 (서브탭). 미전달 시 `exchange` |
| status | query | string | 아니오 | 해당 `type` 의 상태 값 (교환 14 / 반품 11 / 환불 7 / 취소 2종) | 상태 필터. 그 유형에 없는 값이면 422 |
| from | query | date | 아니오 | — | 신청일 시작 (포함) |
| to | query | string | 아니오 | 날짜, `from` 이후 | 신청일 끝. 시각이 붙어 있어도 그날 23:59:59.999999 까지로 해석합니다 |
| page | query | integer | 아니오 | min 1, 운영 설정의 페이지 상한 이하 | 페이지 번호 (상한은 초대형 OFFSET 남용 차단용이며 기본 1000. 정상 탐색은 `pagination.last_page` 범위 안에서 열려 있다) |
| per_page | query | integer | 아니오 | min 1, max 50 | 페이지당 건수 (기본 20) |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/user/claims?type=return&page=1&per_page=20 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_목록 응답: `data` 배열의 각 항목은 [ClaimResource](#claim-resource)(결제 블록 없음), `pagination` 은 페이지 정보._

**목록은 화면이 그 행에서 그리는 것만 싣습니다.** 아래 필드는 목록 표현에서 언제나 `null`(첨부는 빈 배열)로 내려갑니다 — 값 자체는 상세(`GET user/claims/{claimNumber}`)에서 읽습니다. `per_page` 상한이 50 이고 신청서 하나가 상품 200줄까지 가질 수 있어, 그대로 실으면 한 페이지를 여는 것만으로 수천 줄이 응답에 실립니다.

| 목록에서 빠지는 필드 | 대신 읽는 곳 |
| --- | --- |
| `images` (빈 배열) | 상세 |
| `reason_detail` · `reject_reason` | 상세 |
| `shipping_fee_snapshot` · `return_address_snapshot` · `redelivery_address_snapshot` | 상세 |
| `refund_bank_code` · `refund_bank_name` · `refund_bank_account` · `refund_bank_holder` | 상세 |

상품 행(`items`)은 목록에도 실립니다 — 신청내역 화면이 상품마다 썸네일·옵션·수량·금액을 그리기 때문입니다.

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| data | array | — | 신청서 목록 (최신순) |
| pagination.current_page | integer | `1` | 현재 페이지 |
| pagination.last_page | integer\|null | `1` | 마지막 페이지. **총 건수가 상한에 잘리면 `null`** 입니다 — 그때는 마지막 페이지로 바로 뛸 수 없고 `has_more_pages` 로 다음 장 유무만 판단합니다 |
| pagination.per_page | integer | `20` | 페이지당 건수 |
| pagination.total | integer | `2` | 총 건수. `total_relation` 이 함께 오면 그 값이 정확한 수인지 "이상" 인지를 알려 줍니다 |
| pagination.has_more_pages | boolean | `false` | 다음 페이지 존재 여부. `last_page` 가 `null` 일 때 페이지 이동의 유일한 근거입니다 |
| pagination.from | integer\|null | `1` | 이 페이지 첫 항목의 전체 순번 (빈 페이지면 `null`) |
| pagination.to | integer\|null | `2` | 이 페이지 마지막 항목의 전체 순번 (빈 페이지면 `null`) |

**응답 예시**

```json
{
    "success": true,
    "message": "신청 내역을 조회했습니다.",
    "data": {
        "data": [
            {
                "id": 31,
                "claim_number": "RT20260823-1402331875",
                "claim_type": "return",
                "status": "requested",
                "status_label": "반품신청",
                "is_withdrawable": true,
                "is_editable": true,
                "reason_label": "단순 변심",
                "total_charge_amount": 3000,
                "total_charge_amount_formatted": "3,000원",
                "items": [
                    { "order_option_id": 310, "quantity": 1, "product_name": "반팔 티셔츠", "option_name": "화이트 / M" }
                ],
                "images": [],
                "reason_detail": null,
                "reject_reason": null,
                "shipping_fee_snapshot": null,
                "return_address_snapshot": null,
                "refund_bank_code": null,
                "requested_at_formatted": "2026-08-23 13:40"
            }
        ],
        "pagination": { "current_page": 1, "last_page": 1, "per_page": 20, "total": 1 }
    }
}
```

**오류 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.user-claims.read`)이 없는 경우 |
| 422 | Unprocessable Entity | `type` 이 4종 밖(`claims.type.in`), `status` 가 그 유형의 상태 어휘 밖(`claims.status.in`), `per_page` 가 50 초과, `page` 가 페이지 상한 초과 등 검증 위반 |
| 500 | Server Error | 조회 중 예기치 못한 오류 |

<!-- @generated:end -->

**설명** 마이페이지 신청내역 화면의 유형 서브탭 단위 목록입니다. 한 번에 한 유형만 받고(`type`), 취소 탭은 취소 이력(`OrderCancel`)을 같은 형태로 돌려줍니다 — 취소 이력의 `claim_number` 는 취소번호이고 `is_editable`/`is_withdrawable` 은 항상 `false` 입니다. 환불 탭에는 **출처와 무관하게 그 주문의 모든 환불신청서**가 실립니다 — 고객이 직접 낸 신청(`direct`), 운영자가 대리 접수한 건(`admin`), 반품·교환에서 파생된 건, 구형 취소 파이프라인이 만든 건(`cancel`)이 함께 보입니다. 취소신청서와 환불신청서는 같은 사건의 두 사본이 아니라 **다른 사실**을 기록하는 별개 문서이므로 한쪽이 다른 쪽을 대표하지 않습니다 — 그래서 반품 1건이 반품·환불·취소 세 탭에 모두 뜨는 것이 정상입니다. 예전에는 취소 발 환불을 이 목록에서 뺐고, 그래서 결제완료 상품을 환불한 고객에게 환불 이력이 아예 보이지 않았습니다. 목록 항목에는 결제 블록이 없으므로 미수납액·결제 진입은 상세(`GET user/claims/{claimNumber}`)에서 읽습니다.

---

### GET /api/modules/sirsoft-ecommerce/user/claims/{claimNumber}
<!-- @generated:start:api.modules.sirsoft-ecommerce.user.claims.show -->
- **라우트명**: `api.modules.sirsoft-ecommerce.user.claims.show`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\User\ClaimController@show`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.user-claims.read`
- **권한 메모(1.3.0)**: `claim.is_withdrawable`·`claim.is_editable` 은 각 권한(`user-claims.withdraw`·`user-claims.request`)을 함께 반영하고, `claim.can_pay` 는 `user-claims.pay` 다.

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| claimNumber | path | string | 예 | — | 클레임 번호 (교환 `EX…` / 반품 `RT…` / 환불신청 `RF…` / 취소 `CN…`. 접두사는 유형을 내포하지만 서버는 접두사를 파싱하지 않고 교환→반품→환불→취소 순으로 조회한다) |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/user/claims/RT20260823-1402331875 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| claim | object | — | 신청서 상세 ([ClaimResource](#claim-resource)) — 교환·반품은 결제 블록(`payments`, `outstanding_amount`, `pending_payment`, `payment_entry`, `available_payment_methods`, `available_payment_method_labels`) 포함 |
| progress_steps | array | — | 진행단계 스텝퍼. 관리자 상세(`admin/claims/{claimNumber}`)와 **같은 배열**을 같은 규칙으로 만든다 — 항목 필드는 [관리자 번호 상세](#get-apimodulessirsoft-ecommerceadminclaimsclaimnumber) "progress_steps 항목" 참조 (`value` / `label` / `state` / `icon` / `variant`). 취소는 신청 → 완료 두 칸 |
| linked_claims | object | — | 연결 신청서(보완 5 · Q8) — 관리자 상세와 같은 구조([관리자 번호 상세](#get-apimodulessirsoft-ecommerceadminclaimsclaimnumber) 봉투의 `linked_claims`). `detail_url` 은 회원이면 `/mypage/claims/…`, 비회원 조회면 `{shop}/guest/claims/…` 다. 비회원 조회(`guest/orders/{orderNumber}/claims/{claimNumber}`)도 같은 봉투다 |

**응답 예시**

```json
{
    "success": true,
    "message": "신청서를 조회했습니다.",
    "data": {
        "claim": {
            "id": 31,
            "claim_number": "RT20260823-1402331875",
            "claim_type": "return",
            "order_number": "20260823-1130558472",
            "status": "payment_pending",
            "status_label": "반품결제대기",
            "status_icon": "status-payment-pending",
            "is_editable": true,
            "charge_method": "pay_on_request",
            "total_charge_amount": 3000,
            "requires_additional_payment": true,
            "items": [ { "order_option_id": 310, "quantity": 1 } ],
            "images": [ { "id": 9, "hash": "a1B2c3D4e5F6", "download_url": "/api/modules/sirsoft-ecommerce/claim-image/a1B2c3D4e5F6?expires=1787000000&signature=0f3c" } ],
            "payments": [ { "payment_number": "CP20260823-1435226549", "payment_status": "pending", "total_amount": 3000 } ],
            "outstanding_amount": 3000,
            "outstanding_amount_formatted": "3,000원",
            "pending_payment": { "payment_number": "CP20260823-1435226549", "payment_status": "pending" },
            "payment_entry": {
                "requires_pg_payment": true,
                "pg_provider": "sirsoft-kginicis",
                "pg_payment_handler": "sirsoft-pay_kginicis.requestPayment",
                "pg_payment_data": { "order_number": "CP20260823-1435226549", "amount": 3000, "currency": "KRW" }
            }
        },
        "progress_steps": [
            { "value": "requested", "label": "반품신청", "state": "done", "icon": "status-request", "variant": "secondary" },
            { "value": "payment_pending", "label": "반품결제대기", "state": "current", "icon": "status-payment-pending", "variant": "warning" },
            { "value": "paid", "label": "반품결제완료", "state": "upcoming", "icon": "status-paid", "variant": "success" }
        ]
    }
}
```

**오류 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.user-claims.read`)이 없는 경우 |
| 404 | Not Found | 번호에 해당하는 신청서가 없거나 본인 주문의 신청서가 아닌 경우 (`claim_not_found` — 두 경우를 구분하지 않는다) |
| 500 | Server Error | 조회 중 예기치 못한 오류 |

<!-- @generated:end -->

**설명** 클레임 번호 하나로 4종 어느 신청서든 조회합니다. 교환·반품 상세에는 결제 블록이 붙어 결제 대기 건이 있으면 `payment_entry` 로 바로 결제창을 열 수 있습니다(주문 결제와 같은 4키 계약). 다른 회원의 신청서는 404 이며 존재 여부를 드러내지 않습니다.

`progress_steps` 는 관리자 상세와 같은 지점(`ClaimProgressSteps`)에서 만들어집니다 — 화면이 순서를 다시 적으면 그 사본이 어휘의 두 번째 출처가 되어 회원 화면만 낡은 채 남습니다. 비회원 조회(`guest/orders/{orderNumber}/claims/{claimNumber}`)도 같은 봉투입니다.

상세 응답은 상품 행의 **원 주문옵션**(`product_name`·`product_option_name`·`thumbnail_url`)과 **행마다의 회수·재발송 배송사**(`items[].collection_carrier_name`·`items[].collection_tracking_url`·`items[].redelivery_carrier_name`·`items[].redelivery_tracking_url`)를 함께 싣고, 운송장 묶음(`claim.tracking_groups`)과 선교환의 회수 줄(`collection_lane`)이 봉투에 더해집니다. 목록과 달리 첨부(`images`)와 사유 상세·반려 사유·주소/배송비 스냅샷·환불 계좌도 모두 실립니다 — 신청서 상세 화면이 그리는 값들입니다.

---

### PATCH /api/modules/sirsoft-ecommerce/user/claims/{claimNumber}
<!-- @generated:start:api.modules.sirsoft-ecommerce.user.claims.update -->
- **라우트명**: `api.modules.sirsoft-ecommerce.user.claims.update`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\User\ClaimController@update`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.user-claims.request`

**요청 파라미터** (보낸 키만 반영 — 생략한 항목은 그대로 둔다)

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| claimNumber | path | string | 예 | — | 클레임 번호 (교환·반품·환불신청만 — 취소는 수정 불가) |
| reason_code | body | string | 아니오 | max 50, 그 유형의 활성·사용자 선택 가능 사유 | 사유 코드 (해당 유형의 활성·사용자 선택 가능 사유). 귀책 구분이 함께 바뀐다 |
| reason_detail | body | string | 아니오 | max 1000 | 사유 상세 |
| charge_method | body | string | 아니오 | 환경설정 `claim.allowed_charge_methods` | 배송비 청구 방식 (교환·반품) |
| add_image_ids | body | integer[] | 아니오 | max = 환경설정 `claim.max_images`(기본 5) | 귀속시킬 임시 업로드(`pending`) 첨부 ID 목록 |
| remove_image_ids | body | integer[] | 아니오 | max = 환경설정 `claim.max_images`(기본 5) | 떼어낼 첨부 ID 목록 (이 신청서 소속만). 이 신청서 소속이 아닌 ID 는 조용히 무시된다. **고객이 올린 첨부만** 뗄 수 있다 — 운영자·주체 미상 첨부가 섞이면 아무것도 바꾸지 않고 422(`claim_image_not_removable`) |
| redelivery_address | body | object | 아니오 | — | (교환) 재발송지 — `recipient_name`(max 50), `phone`(max 20), `zipcode`(max 20), `address1`/`address2`(max 255), `city`/`state`(max 100, 해외 주문의 도시·주), `country_code`(2자, 원 배송지와 같은 국가만), `changed_by_user`(boolean) |
| refund_bank | body | object | 아니오 | 세 값이 **함께** 와야 한다 | 환불 계좌 — `bank_code`(max 10), `account_number`(max 50), `holder`(max 50) — 접수(POST)와 같은 키·같은 상한이다. 셋 중 일부만 채워 보내면 `validation.claims.refund_bank.incomplete` 로 거절된다 (은행만 바뀌고 계좌번호가 옛 값으로 남으면 운영자가 없는 계좌로 이체한다). 셋이 다 빈 채로 보내면 **기록된 계좌를 지우지 않고 그대로 둔다** — 표시 응답은 마스킹된 값이라 화면이 원문을 되돌려 보낼 수 없기 때문이다. 실제 송금 대상(주문 결제행)은 여기서 바뀌지 않는다 |

**요청 예시**

```http
PATCH /api/modules/sirsoft-ecommerce/user/claims/RT20260823-1402331875 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "reason_code": "defective_product",
    "reason_detail": "봉제가 터져 있습니다",
    "add_image_ids": [11],
    "remove_image_ids": [9]
}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| claim | object | — | 수정된 신청서 상세 ([ClaimResource](#claim-resource), 결제 블록 포함) |
| payment | object | — | (있을 때만) 차액 정산으로 새로 만들어진 결제 건 ([ClaimPaymentResource](#claim-payment-resource)) |
| requires_pg_payment | boolean | `true` | (새 결제 건이 있을 때만) 결제창을 열어야 하는지 |
| pg_provider | string\|null | `sirsoft-kginicis` | (새 결제 건이 있을 때만) PG provider id — 결제 진입 페이로드는 `sirsoft-` 접두를 붙인다(리소스 컬럼은 접두 없는 raw id) |
| pg_payment_handler | string\|null | `sirsoft-pay_kginicis.requestPayment` | (새 결제 건이 있을 때만) 결제창 핸들러 |
| pg_payment_data | object\|null | — | (새 결제 건이 있을 때만) 결제창 파라미터 |

**응답 예시**

```json
{
    "success": true,
    "message": "신청 내용이 수정되었습니다.",
    "data": {
        "claim": {
            "claim_number": "RT20260823-1402331875",
            "reason_code": "defective_product",
            "fault_type": "seller",
            "charge_method": null,
            "total_charge_amount": 0,
            "requires_additional_payment": false,
            "outstanding_amount": 0,
            "pending_payment": null,
            "payment_entry": null
        }
    }
}
```

**오류 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.user-claims.request`)이 없는 경우 |
| 404 | Not Found | 번호에 해당하는 신청서가 없거나 본인 신청서가 아닌 경우 (`claim_not_found`) |
| 422 | Unprocessable Entity | 검증 위반, 승인 뒤라 수정 불가(`claim_not_editable` — 취소 이력도 동일), 사유 사용 불가(`claim_reason_unavailable`), 청구 방식 불허(`claim_charge_method_not_allowed`), 재발송지 국가 변경(`claim_redelivery_country_change_not_allowed`), 첨부 부재·타 신청서 소속(`claim_image_not_found`), 고객이 올리지 않은 첨부 삭제 시도(`claim_image_not_removable`), 첨부 장수 초과(`claim_image_limit_exceeded`), 주문의 거래 시점 통화 스냅샷을 읽을 수 없어 차액 결제의 결제 통화 기준을 세울 수 없는 경우(`claim_payment_currency_unavailable`) |
| 500 | Server Error | 수정 처리 중 예기치 못한 오류 |

<!-- @generated:end -->

**설명** 승인 전(`is_editable=true`)에만 신청 내용을 고칩니다. 사유를 바꾸면 귀책 구분이 따라 바뀌고, 교환·반품은 배송비를 다시 계산해 총 청구액을 갱신합니다. 청구액이 달라지면 서버가 **차액을 정산**합니다 — 늘어난 만큼은 새 결제 건(`payment` + 결제 진입 4키)을 만들어 응답 최상위에 싣고, 이미 낸 금액이 새 청구액보다 크면 그 초과분을 결제 건에서 환급합니다(환급 결과는 `claim.payments` 의 `refunded_amount` 로 드러난다). 청구액이 0 이 되면 `charge_method` 는 `null` 로 비워지고 대기 중이던 결제 건은 취소됩니다. 재발송지는 원 배송지와 같은 국가 안에서만 바꿀 수 있습니다(국가가 바뀌면 배송비 산정 근거가 달라지므로 거절). `redelivery_address` 를 **`null` 로 보내면** 고객이 지정했던 재발송지를 지우고 주문 배송지로 되돌립니다(`changed_by_user=false`) — 수정 화면의 [원 배송지로 되돌리기] 가 이 값을 보냅니다. 키를 아예 보내지 않으면 저장된 재발송지를 그대로 둡니다. 화면은 재발송지를 손대지 않은 저장에서 이 키를 싣지 않습니다(저장값을 다시 보내면 「고객 지정」 표시가 붙기 때문).

---

### POST /api/modules/sirsoft-ecommerce/user/claims/{claimNumber}/withdraw
<!-- @generated:start:api.modules.sirsoft-ecommerce.user.claims.withdraw -->
- **라우트명**: `api.modules.sirsoft-ecommerce.user.claims.withdraw`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\User\ClaimController@withdraw`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.user-claims.withdraw`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| claimNumber | path | string | 예 | — | 클레임 번호 (교환·반품·환불신청) |

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/user/claims/RT20260823-1402331875/withdraw HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| claim | object | — | 철회된 신청서 상세 ([ClaimResource](#claim-resource), `status=withdrawn`, `is_final=true`) |

**응답 예시**

```json
{
    "success": true,
    "message": "신청이 철회되었습니다.",
    "data": {
        "claim": {
            "claim_number": "RT20260823-1402331875",
            "status": "withdrawn",
            "status_label": "반품철회",
            "is_final": true,
            "is_withdrawable": false,
            "is_editable": false,
            "withdrawn_at_formatted": "2026-08-23 14:10",
            "payments": [ { "payment_number": "CP20260823-1435226549", "payment_status": "cancelled" } ],
            "outstanding_amount": 0
        }
    }
}
```

**오류 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.user-claims.withdraw`)이 없는 경우 |
| 404 | Not Found | 번호에 해당하는 신청서가 없거나 본인 신청서가 아닌 경우 (`claim_not_found`) |
| 422 | Unprocessable Entity | 철회할 수 없는 상태(`claim_not_withdrawable` — 교환·반품·환불신청 전 유형이 같은 키를 씁니다. 취소 이력은 철회 대상이 아니라 같은 키로 거절됩니다), 추가결제 환급 실패(`claim_payment_refund_failed`) |
| 500 | Server Error | 철회 처리 중 예기치 못한 오류 |

<!-- @generated:end -->

**설명** 승인 전 신청서를 사용자가 거둬들입니다. 교환·반품은 상품 행을 원 상태로 되돌리고(수량 분할이 있었으면 병합), 결제 대기 중인 추가결제 건은 닫고 이미 낸 추가결제는 전액 환급합니다 — 마일리지 결제분은 마일리지로, PG 결제분은 `sirsoft-ecommerce.claim_payment.refund` 훅을 통해 PG 로 돌아갑니다. 환급이 실패하면 422 로 거절되지만 **철회 자체는 이미 반영된 뒤입니다** — 신청서는 철회 상태로, 결제 건은 `paid` 로 남아 운영자가 환급을 마저 처리해야 합니다. 환불신청은 상품 행을 반려 처리하고 수량 잠금을 풀어 같은 상품을 다시 신청할 수 있게 합니다.

---

### DELETE /api/modules/sirsoft-ecommerce/user/claims/images/{image}
<!-- @generated:start:api.modules.sirsoft-ecommerce.user.claims.images.destroy -->
- **라우트명**: `api.modules.sirsoft-ecommerce.user.claims.images.destroy`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\User\ClaimImageController@destroy`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.user-claims.request`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| image | path | integer | 예 | — | 첨부 ID (`ClaimImageResource.id`) |

**요청 예시**

```http
DELETE /api/modules/sirsoft-ecommerce/user/claims/images/9 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| deleted | boolean | `true` | 삭제 결과 |

**응답 예시**

```json
{
    "success": true,
    "message": "첨부 이미지를 삭제했습니다.",
    "data": { "deleted": true }
}
```

**오류 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.user-claims.request`)이 없는 경우 |
| 404 | Not Found | 첨부가 없거나, 본인이 올린 첨부가 아니거나, 이미 신청서에 붙은 첨부인 경우 (`claim_image_not_found`) |
| 500 | Server Error | 파일 삭제 중 예기치 못한 오류 |

<!-- @generated:end -->

**설명** 작성 화면에서 **아직 신청서에 붙지 않은**(임시 업로드) 본인 첨부만 지웁니다. 스토리지 파일과 행을 함께 지우며, 다른 회원의 첨부와 이미 신청서에 붙은 첨부는 존재 여부를 드러내지 않고 404 입니다. 신청서에 붙은 첨부는 신청서 수정(`remove_image_ids`)으로만 뗄 수 있고, 그 경로는 편집 가능 경계(승인 전)와 업로더(고객이 올린 것만)를 함께 봅니다 — 접수가 끝난 신청서의 증빙과 운영자가 올린 사진이 고객 손에 사라지지 않게 하기 위해서입니다.
