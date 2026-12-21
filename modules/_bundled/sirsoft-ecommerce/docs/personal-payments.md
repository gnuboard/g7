# 개인결제 (PP)

> modules/_bundled/sirsoft-ecommerce · 기능 문서

운영자가 금액과 내용을 정해 고객 한 사람에게 결제 링크를 보내고, 고객은 그 링크에서 로그인 없이 결제하는 기능입니다.
주문서·장바구니를 거치지 않으며, 재고·배송·쿠폰과 무관합니다. 번호는 `PP` 접두 채번(`SequenceType::PERSONAL_PAYMENT`)이고,
이 번호가 그대로 PG 의 가맹점 주문번호가 됩니다.

API·결제 플러그인 계약·발행 훅은 [api/personal-payments.md](api/personal-payments.md) 에 있습니다.

## TL;DR (5초 요약)

```text
1. 개인결제 1건 = 받는 사람 1명(회원 또는 비회원 이름·휴대폰·이메일 스냅숏) + 금액 + 결제 기한 + 허용 결제수단
2. 결제 시도마다 거래 행이 생긴다 — 결제창 닫힘·실패는 그 시도만 닫고 건은 결제 대기로 남는다
3. 결제수단은 세 겹으로 거른다: 설정(개인결제 카드) → 작성 화면 → 결제 화면(지금의 설정으로 다시)
4. 환불은 PG 몫과 마일리지 몫을 나눠 부분·전액으로 하고, 적립 마일리지는 환불 비율만큼 회수한다
5. 기한이 지나면 10분마다 도는 스케줄이 만료 처리하고 알림을 보낸다 (결제 진행 중 10분 이내 건은 미룬다)
```

## 상태

`PersonalPaymentStatusEnum`

| 값 | 뜻 | 들어오는 경로 |
| --- | --- | --- |
| `pending` | 결제 대기 | 만들기, 결제창 닫힘·실패 |
| `waiting_deposit` | 입금 대기 | 가상계좌 발급(PG 승인 결과 `waiting_deposit`) 또는 무통장 선택 |
| `paid` | 결제 완료 | PG 승인, 가상계좌 입금 통보, 무통장 입금 확인, 마일리지 전액 결제 |
| `partial_refunded` | 부분 환불 | 환불 누적액 < 결제액 |
| `refunded` | 환불 완료 | 환불 누적액 = 결제액 |
| `expired` | 기한 만료 | 스케줄 `expire-personal-payments` |
| `cancelled` | 취소 | 운영자의 결제 전 취소 |

- 수정은 결제 대기 건만, 기한 연장은 결제 대기 건만(오늘부터 최대 90일), 보내기는 결제 대기·입금 대기 건만 됩니다.
- 결제 기록(거래 행)이 있는 건은 삭제할 수 없고 취소나 환불로 닫습니다. 고객이 결제창을 연 지 10분 이내면(`payment_started_at`) 삭제·만료를 미룹니다.
- 가상계좌 입금 대기 건을 취소·만료할 때는 먼저 PG 에 계좌 닫기(`close_vbank`)를 요청합니다. 닫지 못하면 취소는 거절되고, 만료는 그 건만 다음 회차로 넘깁니다.
- 기한이 지났거나 취소된 뒤 입금이 들어오면 결제 완료로 바꾸지 않고 기록·운영진 알림만 합니다(`after_deposit_after_close`, 관리자 알림 「기한 후 입금」 표시). 운영자가 환불 등으로 직접 처리합니다.
- 결제 링크를 다시 만들면 이전 링크는 더 이상 열리지 않습니다. 토큰 원문은 암호화해 보관하고(관리자 재복사용), 조회는 sha256 해시로 합니다.

## 데이터 모델

마이그레이션 `database/migrations/2026_12_20_000001` ~ `000006`.

| 테이블 | 모델 | 내용 |
| --- | --- | --- |
| `ecommerce_personal_payments` | `PersonalPayment` | 건 본체 — 번호·상태·결제 내용·금액·통화·과세 구분, 받는 사람 스냅숏(`user_id`·`recipient_name`·`recipient_phone`(필수)·`recipient_email`·`recipient_locale`), 연결 원 주문(`order_id`), 허용 결제수단(JSON), 결제 기한, 링크 토큰(해시·암호문), 관리 메모, 결제·환불 누적액과 시각, 마일리지 칸(사용 허용·적립 예정·사용·실제 적립·회수·복원). 소프트 삭제 |
| `ecommerce_personal_payment_transactions` | `PersonalPaymentTransaction` | 결제 시도 — 결제수단·PG id(무통장 `manual`, 마일리지 전액 `none`)·상태(`in_progress`·`waiting_deposit`·`paid`·`failed`·`cancelled`·`expired`)·요청액·PG 몫(`pg_amount` = 요청액 − 마일리지)·보류 마일리지·PG 거래 ID(유일 — 멱등 축)·카드·가상계좌·입금자·PG 오류·원응답(민감값 제외)·고객이 신청한 현금영수증(식별번호 암호화) |
| `ecommerce_personal_payment_refunds` | `PersonalPaymentRefund` | 환불 — 환불 번호(멱등 키)·금액·PG 몫·마일리지 복원 몫·적립 회수 몫·사유·방식(`pg`·`manual_transfer`·`mileage`)·상태(`pending`·`completed`·`failed`)·환불 계좌(암호화)·PG 취소 거래 ID |
| `ecommerce_personal_payment_cash_receipts` | `PersonalPaymentCashReceipt` | 현금영수증 이력 — 공급자·영수증 키·발급/취소·소득공제/지출증빙·금액·면세액·가린 식별번호·상태(`IN_PROGRESS`·`COMPLETED`·`FAILED`). 파생 키 `active_issue_key` 유일 인덱스로 건당 활성 발급 1건을 DB 가 강제 |

기존 테이블에 더한 칸:

| 테이블 | 칸 | 용도 |
| --- | --- | --- |
| `ecommerce_mileage_transactions` | `personal_payment_id`(FK), `personal_payment_refund_id` | 개인결제 마일리지 거래의 출처. 환불 ID 는 회수·복원의 멱등 기준 |
| `ecommerce_stats` | `personal_payment_count`·`personal_payment_amount`·`personal_payment_refund_amount`·`personal_payment_mileage_used` | 대시보드 판매 현황 집계 (결제 시각·환불 완료 시각 기준) |

마일리지 거래 유형은 `personal_payment_earn`·`personal_payment_use`·`personal_payment_use_restore`(결제 실패·창 닫힘·만료·취소·환불)·`personal_payment_earn_cancel` 넷이 늘었습니다.

## 설정

쇼핑몰 환경설정 「주문설정」 탭의 「개인결제」 카드 — 키 `order_settings.personal_payment`.

| 키 | 기본값 | 뜻 |
| --- | --- | --- |
| `payment_methods` | `["card","bank","vbank","dbank","phone"]` | 개인결제에 허용할 결제수단. 주문 결제수단 중 고객이 고를 수 있는 것만 후보이며 마일리지·예치금·무료는 뺀다 |
| `default_expire_days` | `7` | 새 개인결제의 기본 결제 기한(일). 1~90 |

결제수단은 세 겹으로 거릅니다(`PersonalPaymentMethodPolicy`). ① 위 설정 ② 작성 화면 — ① ∩ 지금 켜진 주문 결제수단 ③ 결제 화면 — 건별 저장값 ∩ **지금의** ② ∩ 통화 허용 ∩ 수단별 최소 금액. ③ 이 저장값이 아니라 지금의 설정으로 다시 거르므로, 운영자가 수단을 끄면 이미 보낸 링크에서도 빠집니다.

개인정보 보유기간은 주문과 같은 설정(`privacy_retention.enabled`·`retention_years`)을 씁니다. 종결된 건은 보유기간이 지나면 받는 사람 이름·휴대폰·이메일·현금영수증 식별번호·환불 계좌·입금자명을 가리고, 금액·번호·상태(결제 장부)는 남깁니다(`PersonalPaymentRetentionHandler`).

## 권한과 메뉴

| 권한 | 기본 역할 |
| --- | --- |
| `sirsoft-ecommerce.personal-payments.read` | admin, manager, `sirsoft-ecommerce.manager` |
| `sirsoft-ecommerce.personal-payments.update` (만들기·수정·취소·보내기·입금 확인·현금영수증) | admin, manager, `sirsoft-ecommerce.manager` |
| `sirsoft-ecommerce.personal-payments.delete` | admin |
| `sirsoft-ecommerce.personal-payments.refund` | admin, manager, `sirsoft-ecommerce.manager` |
| `sirsoft-ecommerce.user-personal-payments.read` (마이페이지 개인결제 탭) | 모든 역할 |

관리자 메뉴 「개인결제 관리」(`sirsoft-ecommerce-personal-payments`, `/admin/ecommerce/personal-payment`)는 이커머스 메뉴에서 「주문 관리」 바로 다음 자리입니다.

## 마일리지

- **사용** — 건별로 `allow_mileage_use` 를 켠 경우, 받는 회원 본인으로 로그인했을 때만 씁니다. 결제를 시작하면 보류(차감)하고, 결제창 닫힘·실패·만료·취소면 돌려줍니다.
- **적립** — 운영자가 건별로 적립액(`mileage_earn_amount`, 결제 금액 이하)을 정합니다. 기본값 계산은 `mileage-earn-preview` 가 합니다. 결제 완료 때 적립합니다.
- **환불** — 환불액을 PG 몫과 마일리지 복원 몫으로 나누고(`mileage_restore_amount`), 적립 마일리지는 환불 비율만큼 회수합니다. 잔액이 모자라 다 회수하지 못하면 `after_refund` 의 `mileage_reclaim_shortfall` 로 알립니다.

## 알림

알림 정의 7종(`module.php` `personalPaymentNotificationDefinitions()`). 채널은 메일·사이트 알림이며, 문자·알림톡은 문자 플러그인이 채널을 붙입니다.

| 유형 | 대상 | 발화 | 비고 |
| --- | --- | --- | --- |
| `personal_payment_requested` | 고객 | 훅 없음 — 관리자 [보내기](`send`)가 직접 보낸다 | 결제 링크 `{payment_link}`. 수정 뒤 다시 보내면 머리줄 `{updated_notice}` |
| `personal_payment_awaiting_deposit` | 고객 | `after_deposit_awaiting` | 입금 계좌·기한, 결제 링크 |
| `personal_payment_paid` | 고객 | `after_payment_complete` | |
| `personal_payment_paid_admin` | 운영진 | `after_payment_complete`, `after_deposit_after_close` | `{deposit_after_close}` = 기한·취소 뒤 입금이면 Y |
| `personal_payment_refunded` | 고객 | `after_refund` | |
| `personal_payment_expired` | 고객 | `after_expire` | 운영자 취소 건에는 보내지 않는다 |
| `personal_payment_expired_admin` | 운영진 | `after_expire` | **기본 꺼짐** — 건수가 많을 수 있어 운영자가 알림 관리에서 켠다 |

받는 사람이 회원이면 그 회원(`trigger_user_id`), 비회원이면 코어 표준 키 `guest_recipient{email, phone, name, locale}` 로 보냅니다. 받는 사람 휴대폰은 필수이고 이메일은 선택이므로, **이메일 없는 비회원**은 메일 채널만 「건너뜀」(`notification.channel_guest_email_empty`)으로 기록되고 문자·알림톡은 휴대폰으로 나갑니다 — 코어 `GuestNotifiable` 의 휴대폰 수신([코어 알림 시스템](../../../../docs/backend/notification-system.md#비회원게스트-알림-발송) 참조).

알림톡은 **카카오에 승인된 알림톡 템플릿**이 있어야 나갑니다. 승인 전에는 보내기 창에서 알림톡을 고르지 못하거나 발송이 실패하므로, 메일·문자로 보내거나 링크를 복사해 직접 전달합니다(설정 「개인결제」 카드 하단 안내와 같은 내용).

## 운영자 안내

화면 기준의 짧은 사용법입니다. 메뉴는 관리자 「개인결제 관리」입니다.

1. **만들기** — 목록의 [개인결제 만들기]에서 받는 사람(회원 검색 또는 비회원 이름·휴대폰·이메일), 결제 내용·금액, 결제 기한, 허용 결제수단을 정하고 저장합니다. 필요하면 원 주문을 연결합니다. 고를 수 있는 결제수단은 쇼핑몰 환경설정 「주문설정」 탭의 「개인결제」 카드에서 정합니다. 기존 건을 [복제해서 새로 만들기]로 시작할 수도 있습니다.
2. **보내기** — 상세 화면의 [보내기](또는 목록 행 작업·일괄 동작 「링크 보내기」)에서 메일·문자·알림톡 중 보낼 채널을 골라 바로 발송합니다. 쓸 수 없는 채널은 이유와 함께 잠깁니다. 채널이 없으면 결제 링크 [복사]로 주소를 직접 전달합니다. 링크를 [다시 만들기]하면 이미 보낸 링크는 더 이상 열리지 않습니다. 알림톡은 카카오에 승인된 알림톡 템플릿이 있어야 나갑니다.
3. **결제 확인** — 카드·간편결제 등 PG 결제는 자동으로 결제 완료가 됩니다. 무통장 입금은 통장을 확인한 뒤 상세 화면 결제 정보의 [입금 확인]에서 실제 입금액을 적으면 결제 완료로 바뀌고 고객에게 알림이 갑니다.
4. **환불** — 결제 완료 건의 상세 화면 [환불]에서 금액을 정합니다. 전액·부분 모두 되며, 마일리지로 낸 몫은 마일리지로 돌려주고 적립 마일리지는 환불 비율만큼 회수합니다. 무통장 입금 건(또는 PG 가 환불을 거절한 건)은 환불 방식 「수동 송금」을 골라 고객 계좌로 직접 보낸 뒤 기록합니다.
5. **결제 전 정리** — 결제 대기 건은 수정·기한 연장·취소할 수 있고, 결제 기록이 없는 건만 삭제할 수 있습니다. 기한이 지나면 스케줄이 만료 처리합니다.

## 스케줄

| 이름 | 명령 | 주기 | 동작 |
| --- | --- | --- | --- |
| `expire-personal-payments` | `sirsoft-ecommerce:expire-personal-payments {--dry-run} {--limit=500}` | 10분마다 (`without_overlapping` 30분, 실패만 이력) | 기한이 지난 결제 대기·입금 대기 건을 만료 처리하고 열린 시도를 닫는다(가상계좌는 PG 계좌 닫기, 보류 마일리지 복원). 결과 `만료 n건 · 미룸 n건 · 실패 n건` |

결제 진행 중(결제 시작 10분 이내)인 건은 미루고, 계좌 닫기에 실패한 건은 실패로 세고 다음 회차에 다시 시도합니다. 상태가 `expired` 로 바뀐 그 순간에만 `after_expire` 를 내므로 다시 돌려도 알림이 두 번 나가지 않습니다.

## 내보내기·검색 프리셋

- 내보내기 유형 `personal_payments`(개인결제 1건 = 1행). 기간 기준은 생성일·결제일·결제 기한.
- 관리자 검색 프리셋 대상 화면 `personal_payments`(개인결제 목록).
