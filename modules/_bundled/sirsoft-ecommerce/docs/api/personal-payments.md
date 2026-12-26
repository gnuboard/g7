# Personal Payments API 레퍼런스

> **소유**: 모듈 `sirsoft-ecommerce` · **생성**: `php artisan api:docgen` (실측 기반).
> 이 문서는 개인결제(운영자가 만든 결제 요청, `PP` 채번) 엔드포인트와 결제 플러그인 연동 계약을 다룹니다.
> 도메인 설명(상태·데이터 모델·설정·알림·스케줄)은 [../personal-payments.md](../personal-payments.md) 를 보세요.
> 엔드포인트별 파라미터·응답 표는 `api:docgen` 이 아래에 굽습니다. 이 머리말과 「결제 플러그인 연동 계약」 절은 사람이 씁니다.

## TL;DR (5초 요약)

```text
1. 운영자가 관리자 API 로 개인결제(PP…)를 만들면 결제 링크 토큰이 생긴다. 고객은 로그인 없이 그 링크로 결제한다
2. 공개 API 의 권한은 링크 토큰 하나다 — 토큰 추측 방지로 분당 30회 제한, 로그인은 선택(마일리지 사용 시 받는 회원 본인이어야 함)
3. pay 응답의 결제 진입 4키(requires_pg_payment / pg_provider / pg_payment_handler / pg_payment_data)는 주문·추가결제와 같은 계약이다
4. PG 승인·이중 승인 취소·환불·가상계좌 닫기·현금영수증은 결제 플러그인이 personal_payment.* 필터로 구현한다 (모듈은 PG 를 모른다)
5. 금액 대조는 이 시도의 PG 청구액(마일리지를 뺀 몫, 결제 통화 최소 단위 정수)이다 — 브리지 resolvePersonalPaymentCharge() 가 계산한다
```

## 엔드포인트 목록

### 관리자 (`auth:sanctum` + `admin`)

| 메서드 | URI (`/api/modules/sirsoft-ecommerce` 뒤) | 라우트명 (`api.modules.sirsoft-ecommerce.` 뒤) | 권한 |
| --- | --- | --- | --- |
| GET | /admin/personal-payments | `admin.personal-payments.index` | `personal-payments.read` |
| GET | /admin/personal-payments/form-meta | `admin.personal-payments.form-meta` | `personal-payments.update` |
| GET | /admin/personal-payments/mileage-earn-preview | `admin.personal-payments.mileage-earn-preview` | `personal-payments.update` |
| POST | /admin/personal-payments | `admin.personal-payments.store` | `personal-payments.update` |
| POST | /admin/personal-payments/bulk/delete | `admin.personal-payments.bulk-delete` | `personal-payments.delete` |
| POST | /admin/personal-payments/bulk/{action} (`send`·`cancel`·`extend`) | `admin.personal-payments.bulk` | `personal-payments.update` |
| GET | /admin/personal-payments/{paymentNumber} | `admin.personal-payments.show` | `personal-payments.read` |
| PUT | /admin/personal-payments/{paymentNumber} | `admin.personal-payments.update` | `personal-payments.update` |
| DELETE | /admin/personal-payments/{paymentNumber} | `admin.personal-payments.destroy` | `personal-payments.delete` |
| POST | /admin/personal-payments/{paymentNumber}/cancel | `admin.personal-payments.cancel` | `personal-payments.update` |
| POST | /admin/personal-payments/{paymentNumber}/regenerate-link | `admin.personal-payments.regenerate-link` | `personal-payments.update` |
| GET | /admin/personal-payments/{paymentNumber}/send-channels | `admin.personal-payments.send-channels` | `personal-payments.read` |
| POST | /admin/personal-payments/{paymentNumber}/send | `admin.personal-payments.send` | `personal-payments.update` |
| PATCH | /admin/personal-payments/{paymentNumber}/memo | `admin.personal-payments.memo` | `personal-payments.update` |
| POST | /admin/personal-payments/{paymentNumber}/confirm-deposit | `admin.personal-payments.confirm-deposit` | `personal-payments.update` |
| GET | /admin/personal-payments/{paymentNumber}/refund-estimate | `admin.personal-payments.refund-estimate` | `personal-payments.refund` |
| POST | /admin/personal-payments/{paymentNumber}/refunds | `admin.personal-payments.refunds.store` | `personal-payments.refund` |
| POST | /admin/personal-payments/{paymentNumber}/cash-receipt | `admin.personal-payments.cash-receipt.store` | `personal-payments.update` |
| DELETE | /admin/personal-payments/{paymentNumber}/cash-receipt | `admin.personal-payments.cash-receipt.destroy` | `personal-payments.update` |
| POST | /admin/personal-payments/{paymentNumber}/cash-receipt/reissue | `admin.personal-payments.cash-receipt.reissue` | `personal-payments.update` |
| GET | /admin/personal-payments/{paymentNumber}/logs | `admin.personal-payments.logs` | `personal-payments.read` |
| GET | /admin/orders/{order}/personal-payments | `admin.orders.personal-payments` | `personal-payments.read` |

권한 이름은 모두 `sirsoft-ecommerce.` 접두가 붙습니다. 마지막 행(주문 상세의 연결 개인결제 목록)은 라우트 도메인이 `orders` 라 생성기는 [orders.md](orders.md) 에 둡니다.

### 결제 링크 (공개 — `optional.sanctum` + `throttle:30,1,sirsoft-ecommerce.personal-payment-link`)

| 메서드 | URI | 라우트명 | 용도 |
| --- | --- | --- | --- |
| GET | /personal-payments/{token} | `personal-payments.show` | 결제 화면 데이터 (지금 고를 수 있는 결제수단 등 — 보는 사람의 로그인 여부를 반영) |
| POST | /personal-payments/{token}/pay | `personal-payments.pay` | 결제 시작 — 결제 진입 4키 반환 |
| POST | /personal-payments/{token}/cash-receipt | `personal-payments.cash-receipt` | 결제 완료 뒤 고객의 현금영수증 신청 |
| POST | /personal-payments/{token}/window-closed | `personal-payments.window-closed` | 결제창 닫힘 보고 — 그 시도만 닫고 보류 마일리지를 돌려준다 (결제 플러그인 결제창 스크립트가 부른다) |

`{token}` 은 `[A-Za-z0-9_-]{16,128}` 입니다. 서버는 토큰 원문이 아니라 sha256 해시로 건을 찾습니다(`link_token_hash`). 링크를 다시 만들면(`regenerate-link`) 이전 토큰은 즉시 404 입니다.

### 회원 (`auth:sanctum`)

| 메서드 | URI | 라우트명 | 권한 |
| --- | --- | --- | --- |
| GET | /user/personal-payments | `user.personal-payments.index` | `sirsoft-ecommerce.user-personal-payments.read` |

마이페이지 개인결제 탭 목록입니다. 받는 사람이 로그인한 회원 본인인 건만 보입니다.

## 요청 규칙 요약

| 엔드포인트 | 본문 키 | 비고 |
| --- | --- | --- |
| `pay` | `payment_method`(선택), `expected_amount`(필수), `mileage_amount`(선택, 정수), `cash_receipt.{type,identifier_type,identifier}`(선택), `depositor_name`·`bank_account`(무통장), `guest_privacy_agreed`·`guest_privacy_text`(비회원 개인결제 동의 — 결제 화면 `guest_privacy_consent` 가 있을 때 필수) | `expected_amount` 가 지금 청구액과 다르면 `amount_changed`(409) — 결제 화면을 연 사이 운영자가 금액을 고친 경우. 동의를 받는 건에서 `guest_privacy_agreed` 가 참이 아니거나 `guest_privacy_text` 가 지금 문구와 다르면 422(칸 오류 `guest_privacy_agreed`) — 비회원 주문 `POST /user/orders` 와 같은 규칙. 고른 `bank_account` 가 지금 쓰는 계좌가 아니면 `bank_account_not_available`(422, 칸 오류 `bank_account`), 비우면 기본 계좌 |
| `cash-receipt` (공개) | `type`(`income`·`expense`), `identifier_type`(`phone`·`business`·`card`), `identifier` | 결제 완료 건만 |
| `send` | `channels[]`(`mail`·`sms`·`alimtalk`), `is_updated` | `is_updated=true` 면 알림 머리줄에 「요청 내용이 바뀌었습니다.」 |
| `confirm-deposit` | `amount`(필수), `depositor_name` | 무통장(`dbank`) 입금 대기 건만. 금액이 청구액과 다르면 `deposit_amount_mismatch` |
| `refunds` | `amount`(필수), `mileage_restore_amount`, `reason`, `method`(`pg`·`manual_transfer`), `refund_bank_*`, `confirm_transferred` | 남은 환불 가능액 안에서. 수동 송금은 `confirm_transferred=true` 필수 |
| `cash-receipt` (관리자) | `type`, `identifier`, `identifier_type` | 활성 발급은 건당 1건. 취소(DELETE)는 발급된 건에만 된다 — 발급 실패만 있거나 이미 취소한 건이면 422 `cash_receipt_not_issued` |

만들기·수정·목록 검증 규칙은 필터 `sirsoft-ecommerce.personal_payment.{store,update,list}_validation_rules(rules, request)` 로 바꿀 수 있습니다.

## 응답 메타 요약

| 엔드포인트 | 키 | 내용 |
| --- | --- | --- |
| 목록 `GET /admin/personal-payments` | `meta.status_counts` | 상태 칩 숫자(`all` + 상태 7종) |
| 목록 | `meta.payment_methods[]` | 결제수단 필터(TagInput) 선택지 — 고객이 고를 수 있는 수단 전부(`id`·`name`·`is_active`). 꺼진 수단·개인결제 설정에서 뺀 수단도 지난 건을 찾을 수 있게 남고, 화면은 꺼진 수단 이름 뒤에 「(꺼짐)」을 붙인다. 주문 목록 `data.payment_methods` 와 같은 값이다. 쇼핑몰 설정 권한이 없어도 받는다 |
| 목록 | `abilities.can_export` | [내보내기] 버튼 노출 |
| 결제 화면 `GET /personal-payments/{token}` | `data.payment_methods[]` | 지금 고를 수 있는 수단 — `id`·`name`·`icon`·`brand_mark`·`description`(다국어 원본)·`requires_ios`(bool — iOS 전용 수단, 애플페이)·`cash_receipt`. 아이콘·브랜드 마크·설명은 주문서 결제수단 카드와 같은 공개 결제 설정 값이라 두 화면의 수단 카드가 같은 모양이다. 화면은 주문서처럼 `requires_ios` 가 참인 수단을 iOS 가 아닌 기기에서 뺀다 |
| 결제 화면 | `data.guest_privacy_consent` | 비회원 개인결제의 개인정보 수집·이용 동의 — `{ required: true, text }`. 받는 사람이 비회원이고 운영자가 「비회원 주문 개인정보 수집·이용 동의」 문구를 적어 둔 상점에서 결제할 수 있을 때만 싣고, 그 밖(회원 개인결제·문구 없음·결제 불가 상태)은 `null`. 비회원 주문서 응답의 같은 키와 같은 모양이다 |
| 상세 `GET /admin/personal-payments/{paymentNumber}` | `mileage.use_status` | 사용 마일리지 상태 — `held`(입금 대기 보류)·`confirmed`(결제 완료)·`restored`(돌려줌) |
| 상세 | `mileage.earn_skipped_reason` | 적립하지 않은 사유 — `no_earn_payment_method`·`points_used`(결제 완료 건, 적립 예정 > 0 인데 적립 0 일 때) |
| 상세 | `mileage.transactions[].category`·`date` | 회원 마일리지 내역 화면으로 거르는 값 |

## 결제 플러그인 연동 계약

개인결제는 클레임 추가결제([claim-payments.md](claim-payments.md#결제-플러그인-연동-계약-필터-훅) 「결제 플러그인 연동 계약 (필터 훅)」)와 같은 모양입니다. 모듈은 PG 를 모르고, 결제 플러그인이 아래 필터를 구현합니다. **모든 필터는 첫 인자로 기본 결과를 받고, 자기 PG 의 거래가 아니면(`$transaction->pg_provider !== 자기 id`) 받은 값을 그대로 돌려줘야 합니다** — 여러 PG 플러그인이 같은 필터를 구독하기 때문입니다.

**복귀 표 (서명 없는 경로 보호)**: 결제 시작 응답(`POST /personal-payments/{token}/pay`)은 결제를 시작한 브라우저에 암호화 쿠키 `g7_pp_return`(HttpOnly·Secure·SameSite=None, 60분)을 심습니다. 실패·취소 복귀 주소(`PersonalPaymentRedirect::fail`·`cancelled`)와 브리지 `markPersonalPaymentWindowClosed` 는 이 표가 그 결제 번호와 맞을 때만 결제 링크(토큰이 든 주소)를 돌려주거나 진행 중 시도를 닫습니다 — 표가 없으면 마이페이지 개인결제 탭 주소를 주고 아무것도 바꾸지 않습니다. 개인결제 번호는 짐작할 수 있으므로, 인증·서명이 없는 PG 복귀(GET 실패 주소)나 공용 닫힘 보고가 번호만으로 링크 토큰을 얻거나 남의 결제를 끊지 못하게 하려는 것입니다. 플러그인은 따로 할 일이 없습니다(같은 브라우저의 복귀에 쿠키가 실립니다). 성공 복귀(`success`)는 PG 승인 검증을 거치므로 표를 보지 않습니다.

### 공개 PHP 계약 — `PersonalPaymentLookup`

`Modules\Sirsoft\Ecommerce\Contracts\Payment\PersonalPaymentLookup` (계약 판 `VERSION = 1`). `PaymentGatewayBridge` 가 이 계약을 함께 확장하므로 브리지를 주입받은 플러그인은 그대로 씁니다. 컨테이너에 `PersonalPaymentLookup` 별칭으로도 묶여 있습니다.

| 메서드 | 쓰는 자리 |
| --- | --- |
| `isPersonalPaymentNumber(string $number): bool` | 콜백·웹훅의 주문번호가 PP 번호인지 가를 때 |
| `findPersonalPaymentModel(string $number, string\|array $pg): ?PersonalPayment` | 콜백에서 건을 찾을 때. 그 PG 로 시도한 건이거나 아직 시도가 없는 건만 돌려준다(읽기 전용) |
| `describePersonalPayment(PersonalPayment): PersonalPaymentRecord` | 상태·금액·최근 거래 ID(`latestTransactionId`) 등 읽기 전용 DTO |
| `resolvePersonalPaymentCharge(PersonalPayment, ?PersonalPaymentTransaction = null): ChargeAmount` | **승인 전 금액 대조**. 이 시도의 PG 청구액(마일리지 제외)을 결제 통화 최소 단위 정수(`minorUnitAmount`)로 준다 |
| `recordPersonalPaymentDeposit(number, pg, amount, transactionId, depositorName): bool` | 가상계좌 입금 통보. `amount` 는 기준 통화 금액. 이미 반영했으면 `true`(멱등) |
| `recordPersonalPaymentDepositAfterClose(...)` | 기한 만료·취소 뒤 들어온 입금. 결제 완료로 바꾸지 않고 기록·운영진 알림만 한다 |
| `markPersonalPaymentWindowClosed(number, pg, code): bool` | 결제창 닫힘·실패. 그 시도만 닫고 건은 결제 대기로 남는다 |

콜백 컨트롤러는 PP 번호를 판별한 뒤 공개 Support `Modules\Sirsoft\Ecommerce\Support\PersonalPaymentCallback::approveAndRedirect(PersonalPayment, array $callback)` 에 승인을 맡깁니다. 이 메서드가 `personal_payment.approve` 필터를 부르고, 실패 코드를 바꾸고, 결제 링크 화면으로 돌려보냅니다(`ClaimPaymentCallback` 과 같은 자리).

`pay` 응답의 `pg_payment_data` 는 주문 결제와 같은 키에 더해 `payment_context = personal_payment`, `return_url`(닫힘·실패 시 돌아갈 결제 링크 화면), `close_report_url`(위 `window-closed` 주소)을 싣습니다. `order_number` 자리에는 **PP 번호**가 들어가므로 PG 의 가맹점 주문번호가 곧 PP 번호입니다. 가상계좌면 `vbank_due_at`(Asia/Seoul ISO 8601)이 함께 갑니다.

### 필터 훅

| 필터 | 인자 (첫 인자 = 기본 결과) | 반환 |
| --- | --- | --- |
| `sirsoft-ecommerce.personal_payment.approve` | `array $result, PersonalPayment $payment, PersonalPaymentTransaction $transaction, array $callback` | `handled`·`success`·`status`(`paid`\|`waiting_deposit`)·`transaction_id`·`paid_amount`(최소 단위 정수)·`approval_number`·`card_name`·`card_number_masked`·`installment_months`·`vbank{bank_name,account_number,account_holder,due_at}`·`receipt_url`·`raw_response`·`error_code`·`error_message` |
| `sirsoft-ecommerce.personal_payment.void_approval` | `array $result, PersonalPayment, PersonalPaymentTransaction, array $callback, array $approveResult` | `handled`·`success`·`error_code`·`error_message` |
| `sirsoft-ecommerce.personal_payment.refund` | `array $result, PersonalPayment, PersonalPaymentTransaction, float $amount, ?string $reason, string $idempotencyKey, ?PersonalPaymentRefund $refund` | `handled`·`success`·`transaction_id`·`error_code`·`error_message` |
| `sirsoft-ecommerce.personal_payment.close_vbank` | `array $result, PersonalPayment, PersonalPaymentTransaction` | `handled`·`success`·`error_code`·`error_message` |
| `sirsoft-ecommerce.personal_payment.supports_partial_cancel` | `bool $supported, PersonalPaymentTransaction, PersonalPayment` | `bool` |
| `sirsoft-ecommerce.personal_payment.supports_vbank_refund` | `bool $supported, PersonalPayment, PersonalPaymentTransaction` | `bool` |
| `sirsoft-ecommerce.personal_payment.cash_receipt_issue` | `array $result, PersonalPayment, string $providerId, array $payload` | `success`·`receipt_key`·`receipt_url`·`issue_number`·`error_code`·`error_message`·`raw_response` |
| `sirsoft-ecommerce.personal_payment.cash_receipt_cancel` | `array $result, PersonalPayment, string $providerId, string $receiptKey` | `success`·`receipt_key`·`error_code`·`error_message`·`raw_response` |

필터별 규칙:

- **`approve`** — `handled=false` 로 돌아오면 모듈은 `payment_provider_unavailable`(422)로 거절합니다. `success=false` 면 시도를 실패로 닫고 `payment_failed` 입니다. 성공이면 모듈이 `paid_amount` 를 이 시도의 PG 청구액(`resolvePersonalPaymentCharge()->minorUnitAmount`)과 **한 번 더** 대조하고, 다르면 `void_approval` 로 되돌린 뒤 `amount_mismatch` 로 거절합니다. 그러므로 플러그인은 승인 API 를 부르기 **전에** 콜백 금액을 같은 값과 대조해 승인 뒤 거절(망취소 왕복)을 줄여야 합니다. `status=waiting_deposit` 이면 가상계좌 발급으로 기록하고(입금 대기), 그 밖에는 결제 완료입니다. `vbank.due_at` 이 없으면 모듈이 기본 입금 기한을 씁니다.
- **`void_approval`** — 금액 불일치·이중 승인(같은 건을 다른 시도가 먼저 끝낸 경우)으로 모듈이 승인 뒤 거절할 때 부릅니다. 실패해도 흐름은 멈추지 않고, 오류 로그와 활동 로그 「PG 관리 화면에서 직접 취소 필요」가 남습니다. 결과는 액션 `after_void_approval` 로 나갑니다.
- **`refund`** — `amount` 는 **기준 통화의 PG 몫**(마일리지 몫 제외)입니다. 결제 통화 최소 단위로 바꿀 때는 `amount × (청구액 minorUnitAmount ÷ 거래 pg_amount)` 비율을 씁니다. `idempotencyKey` 는 환불 번호이며 PG 의 멱등 키로 넘깁니다. 가상계좌 환불처럼 고객 계좌가 필요한 PG 는 `$refund` 의 `refund_bank_*` 를 읽습니다. 예외를 던지면 모듈이 `PG_EXCEPTION` 실패로 기록합니다.
- **`close_vbank`** — 입금 전 가상계좌를 닫습니다(결제 전 취소·기한 만료). `handled=true, success=false` 면 취소는 `pg_close_failed`(422)로 거절되고, 만료 스케줄은 그 건만 남겨 다음 회차에 다시 시도합니다. 거래 ID 가 아직 없으면 닫을 계좌가 없으니 성공으로 돌려줍니다.
- **`supports_partial_cancel`** — 기본값은 휴대폰 결제만 `false`, 나머지 `true`(무통장·마일리지는 필터를 부르지 않고 항상 가능). PG 고유 제약(예: 휴대폰은 결제한 달에만)은 플러그인이 정합니다. `false` 면 남은 금액 전액 환불만 받습니다(`partial_refund_not_supported`).
- **`supports_vbank_refund`** — 기본 `false`. 가상계좌 결제의 기본 환불 방식이 수동 송금이 되며, 플러그인이 `true` 를 돌려줘야 PG 환불이 기본이 됩니다.
- **`cash_receipt_issue`·`cash_receipt_cancel`** — 주문 현금영수증 필터와 같은 모양입니다. `$providerId` 가 자기 공급자 id 가 아니면 그대로 돌려줍니다. `payload` 키: `type`(`income`·`expense`)·`identifier`·`identifier_type`·`amount`·`tax_free_amount`·`vat_amount`(정수)·`order_name`·`order_number`(**PP 번호**)·`issue_sequence`(같은 건의 몇 번째 발급인지 — 재발급 때 PG 주문번호 중복을 피하는 데 쓴다)·`buyer_name`·`buyer_email`·`buyer_phone`(받는 사람 스냅숏 — 개인결제에는 주문 구매자 연락처가 없다). 활성 발급은 건당 1건이며(DB 유일 키), 동시 요청은 PG 를 두 번 부르지 않습니다.

### 번들 결제 플러그인의 구현 현황

| 플러그인 | approve · void_approval | refund · close_vbank · supports_partial_cancel | 가상계좌 입금 통보 | 현금영수증 |
| --- | --- | --- | --- | --- |
| `sirsoft-tosspayments` | 구현 | 구현 | 웹훅 → 결제 조회 API 로 입금 확인 후 기록 | 구현 |
| `sirsoft-pay_kginicis` | 구현 (해외 CBT 결제는 거절) | 구현 | 구현 | 구현 |
| `sirsoft-pay_nhnkcp` | 구현 | 구현 | 구현 | 미구현 |
| `sirsoft-pay_nicepayments` | 구현 | 구현 | 구현 | 미구현 |

번들 플러그인 중 `supports_vbank_refund` 를 구현한 것은 없습니다 — 가상계좌 결제의 환불 기본값은 수동 송금입니다.

## 발행 액션 훅

모두 `sirsoft-ecommerce.personal_payment.` 접두입니다.

| 훅 | 인자 | 언제 |
| --- | --- | --- |
| `before_create` | `array $data` | 만들기 전 (검증된 입력) |
| `after_create` | `PersonalPayment` | 만든 뒤 |
| `before_update` | `PersonalPayment, array $data` | 고치기 전 |
| `after_update` | `PersonalPayment, array $changes` (`[{field, old, new}]`) | 고친 뒤 (기한 연장 포함) |
| `after_update_memo` | `PersonalPayment, ?int $adminId` | 관리 메모 저장 뒤 |
| `after_regenerate_link` | `PersonalPayment, ?int $adminId` | 결제 링크를 다시 만든 뒤 |
| `after_send` | `PersonalPayment, array $results, bool $isUpdated, ?int $adminId` | 결제 링크를 보낸 뒤 (채널별 결과) |
| `after_cancel` | `PersonalPayment, ?int $adminId` | 결제 전 취소 뒤 |
| `after_delete` | `PersonalPayment, ?int $adminId` | 삭제 뒤 |
| `after_bulk` | `string $action, int $processed, array $skipped, ?int $adminId` | 일괄 처리 뒤 |
| `after_payment_start` | `PersonalPayment, PersonalPaymentTransaction` | 고객이 결제를 시작한 뒤 |
| `after_deposit_awaiting` | `PersonalPayment, PersonalPaymentTransaction` | 가상계좌 발급·무통장 선택 뒤 (입금 대기) |
| `before_payment_complete` | `PersonalPayment, PersonalPaymentTransaction, array $result` (승인 결과) | 결제 완료 직전 — 잠금 안, 이미 결제된 건이면 나가지 않는다. 예외를 던지면 완료가 되돌아간다 |
| `after_payment_complete` | `PersonalPayment, PersonalPaymentTransaction, array $extra` (`deposit_after_close`·`mileage_earned`·`mileage_earn_skipped_reason`) | 결제 완료 뒤 |
| `after_confirm_deposit` | `PersonalPayment, PersonalPaymentTransaction, ?int $adminId` | 무통장 입금 확인 뒤 |
| `after_deposit_after_close` | `PersonalPayment, array $info` (`provider`·`amount`·`transaction_id`·`depositor_name`) | 기한·취소 뒤 입금이 들어왔을 때 |
| `after_void_approval` | `PersonalPayment, PersonalPaymentTransaction, bool $success, ?string $transactionId` | 승인 뒤 거절의 PG 취소 뒤 |
| `after_refund` | `PersonalPayment, PersonalPaymentRefund, array $extra` (`mileage_restored`·`mileage_reclaimed`·`mileage_reclaim_shortfall`) | 환불 완료 뒤 |
| `after_refund_failed` | `PersonalPayment, PersonalPaymentRefund` | PG 환불 실패 뒤 |
| `after_cash_receipt` | `PersonalPayment, PersonalPaymentCashReceipt, string $kind` (`issue`\|`cancel`), `bool $success` | 현금영수증 발급·취소 뒤 |
| `after_expire` | `PersonalPayment` | 기한 만료 처리 뒤 — 상태가 바뀐 순간 1회만 (스케줄을 다시 돌려도 두 번 나가지 않는다) |

활동 로그는 `PersonalPaymentActivityLogListener` 가 이 훅들을 구독해 남깁니다. 알림 7종의 발화 훅은 [../personal-payments.md](../personal-payments.md#알림) 를 보세요.
