<?php

/**
 * 이커머스 모듈 Enum 라벨
 *
 * Enum 값의 다국어 라벨
 */
return [
    'coupon_issue_source' => [
        'download' => '다운로드',
        'direct' => '직접발급',
        'signup' => '가입',
        'first_purchase' => '첫구매',
        'birthday' => '생일',
        'grade_periodic' => '등급 정기 지급',
        'grade_promotion' => '승급 축하',
        'auto_apply' => '자동 적용',
    ],
    'coupon_first_purchase_trigger' => [
        'payment_complete' => '결제완료',
        'preparing' => '상품준비중',
        'shipping' => '배송중',
        'delivered' => '배송완료',
        'confirmed' => '구매확정',
    ],
    // 마일리지 거래 유형 (MileageTransactionTypeEnum 값과 일치)
    'mileage_transaction_type' => [
        'purchase_earn' => '구매 적립',
        'admin_earn' => '관리자 지급',
        'order_use' => '주문 사용',
        'admin_deduct' => '관리자 차감',
        'expired' => '소멸',
        'refund_restore' => '환불 복원',
        'order_cancel_restore' => '주문취소 복원',
        'earn_cancel' => '적립 회수',
        'refund_credit' => '환불 지급',
        'signup_earn' => '가입 적립',
        'personal_payment_earn' => '개인결제 적립',
        'personal_payment_use' => '개인결제 사용',
        'personal_payment_use_restore' => '개인결제 사용 복원',
        'personal_payment_earn_cancel' => '개인결제 적립 회수',
        'grade_earn' => '등급 혜택 적립',
    ],

    // 마일리지 적립 시점 (MileageEarnTriggerEnum 값과 일치)
    'mileage_earn_trigger' => [
        'delivered' => '배송완료',
        'confirmed' => '구매확정',
    ],

    'sales_status' => [
        'on_sale' => '판매중',
        'suspended' => '판매중지',
        'sold_out' => '품절',
        'coming_soon' => '출시예정',
    ],
    'display_status' => [
        'visible' => '전시',
        'hidden' => '숨김',
    ],
    'tax_status' => [
        'taxable' => '과세',
        'tax_free' => '면세',
        'zero_rated' => '영세',
    ],
    'image_collection' => [
        'main' => '대표 이미지',
        'detail' => '상세 이미지',
        'additional' => '추가 이미지',
    ],
    'target_screen' => [
        'products' => '상품 목록',
        'orders' => '주문 목록',
        'customers' => '고객 목록',
        'claims' => '취소/반품/교환 목록',
        'personal_payments' => '개인결제 목록',
    ],
    'date_type' => [
        'created_at' => '등록일',
        'updated_at' => '수정일',
    ],
    'price_type' => [
        'selling_price' => '판매가',
        'supply_price' => '공급가',
        'list_price' => '정가',
    ],

    // 주문상태 (OrderStatusEnum 값과 일치)
    'grade_change_reason' => [
        'promoted' => '승급',
        'demoted' => '강등',
        'manual' => '관리자 지정',
        'approved' => '승인',
        'approval_rejected' => '반려',
        'grade_deleted' => '등급 삭제로 이동',
        'lock_expired' => '고정 만료',
        'initial' => '도입 산정',
    ],
    'confirm_source' => [
        'user' => '회원',
        'guest' => '비회원',
        'admin' => '관리자',
        'auto' => '자동 구매확정',
    ],
    'discount_usage_kind' => [
        'member_month_cap' => '회원별 월 한도',
        'timesale_quota' => '타임세일 한정 수량',
        'timesale_per_user' => '타임세일 1인 한도',
    ],
    'grade_restriction_mode' => [
        'visible_locked' => '보이되 구매 불가',
        'hidden' => '숨기기',
    ],
    'time_sale_status' => [
        'upcoming' => '예정',
        'ongoing' => '진행 중',
        'ended' => '종료',
    ],
    'order_status' => [
        'pending_order' => '주문대기',
        'pending_payment' => '결제대기',
        'payment_complete' => '결제완료',
        'shipping_hold' => '배송보류',
        'preparing' => '상품준비중',
        'shipping_ready' => '배송준비중',
        'shipping' => '배송중',
        'delivered' => '배송완료',
        'confirmed' => '구매확정',
        'cancelled' => '주문취소',
        'exchange_in_progress' => '교환진행중',
        'return_in_progress' => '반품진행중',
        'exchanged' => '교환완료',
        'returned' => '반품완료',
    ],

    // 주문 상태 합산 카운터 라벨 — 마이페이지 목록 상단 건수 칸(OrderStatusEnum::statisticsFilterGroups)
    'order_status_groups' => [
        'preparing' => '상품준비·배송준비',
    ],

    // 결제상태 (PaymentStatusEnum 값과 일치)
    'payment_status' => [
        'ready' => '결제대기',
        'in_progress' => '결제진행중',
        'waiting_deposit' => '입금대기',
        'paid' => '결제완료',
        'partial_cancelled' => '부분취소',
        'cancelled' => '결제취소',
        'failed' => '결제실패',
        'expired' => '기한만료',
    ],

    // 결제수단 (PaymentMethodEnum 값과 일치)
    'payment_method' => [
        'card' => '신용카드',
        'vbank' => '가상계좌',
        'dbank' => '무통장입금',
        'bank' => '계좌이체',
        'phone' => '휴대폰결제',
        'point' => '포인트결제',
        'deposit' => '예치금결제',
        'free' => '무료',
    ],

    // 배송상태
    'shipping_status' => [
        'pending' => '배송대기',
        'preparing' => '상품준비중',
        'ready' => '배송준비중',
        'shipped' => '배송중',
        'in_transit' => '이동중',
        'out_for_delivery' => '배송출발',
        'delivered' => '배송완료',
        'failed' => '배송실패',
        'returned' => '반송',
        'pickup_ready' => '방문수령대기',
        'pickup_complete' => '방문수령완료',
    ],

    // 옵션상태
    'option_status' => [
        'ordered' => '주문완료',
        'confirmed' => '확인완료',
        'preparing' => '준비중',
        'shipped' => '발송완료',
        'delivered' => '배송완료',
        'cancelled' => '취소',
        'refund_requested' => '환불요청',
        'refund_complete' => '환불완료',
        'return_requested' => '반품요청',
        'return_complete' => '반품완료',
        'exchange_requested' => '교환요청',
        'exchange_complete' => '교환완료',
    ],

    // 주문 날짜 유형
    'order_date_type' => [
        'ordered_at' => '주문일',
        'paid_at' => '결제일',
        'confirmed_at' => '확인일',
        'delivered_at' => '배송완료일',
        'cancelled_at' => '취소일',
    ],

    // 디바이스 유형
    'device_type' => [
        'pc' => 'PC',
        'mobile' => '모바일',
        'app_ios' => 'iOS 앱',
        'app_android' => 'Android 앱',
        'admin' => '관리자',
        'api' => 'API',
    ],

    // 쿠폰 적용대상 (CouponTargetType Enum 값과 일치)
    'coupon_target_type' => [
        'product_amount' => '상품금액',
        'order_amount' => '주문금액',
        'shipping_fee' => '배송비',
    ],

    // 쿠폰 적용대상 짧은 라벨 (드롭다운 표시용)
    'coupon_target_type_short' => [
        'product_amount' => '상품',
        'order_amount' => '주문',
        'shipping_fee' => '배송비',
    ],

    // 쿠폰 할인유형 (CouponDiscountType Enum 값과 일치)
    'coupon_discount_type' => [
        'fixed' => '정액할인',
        'rate' => '정율할인',
    ],

    // 쿠폰 발급상태 (CouponIssueStatus Enum 값과 일치)
    'coupon_issue_status' => [
        'issuing' => '발급중',
        'stopped' => '발급중단',
    ],

    // 쿠폰 발급방법 (CouponIssueMethod Enum 값과 일치)
    'coupon_issue_method' => [
        'direct' => '직접발급',
        'download' => '다운로드',
        'auto' => '자동 발급',
        'auto_apply' => '자동 적용',
    ],

    // 쿠폰 발급조건 (CouponIssueCondition Enum 값과 일치)
    'coupon_issue_condition' => [
        'manual' => '수동발급',
        'signup' => '회원가입',
        'first_purchase' => '첫구매',
        'birthday' => '생일',
        'grade_periodic' => '등급 정기 지급',
        'grade_promotion' => '승급 축하',
    ],

    // 쿠폰 적용 범위 (CouponTargetScope Enum 값과 일치)
    'coupon_target_scope' => [
        'all' => '전체상품',
        'products' => '특정상품',
        'categories' => '특정카테고리',
    ],

    // 쿠폰 발급 내역 상태 (CouponIssueRecordStatus Enum 값과 일치)
    'coupon_issue_record_status' => [
        'available' => '사용가능',
        'used' => '사용완료',
        'expired' => '기간만료',
        'cancelled' => '취소됨',
    ],

    // 과금정책
    'charge_policy' => [
        'free' => '무료',
        'fixed' => '고정',
        'conditional_free' => '조건부 무료',
        'range_amount' => '구간별(금액)',
        'range_quantity' => '구간별(수량)',
        'range_weight' => '구간별(무게)',
        'range_volume' => '구간별(부피)',
        'range_volume_weight' => '구간별(부피+무게)',
        'api' => '계산 API',
        'per_quantity' => '수량당',
        'per_weight' => '무게당',
        'per_volume' => '부피당',
        'per_volume_weight' => '부피무게당',
        'per_amount' => '금액당',
    ],

    // 주문 옵션 상태 — OrderStatusEnum으로 통일 (order_status 키 참조)

    // 주문 옵션 생성 원인 (OrderOptionSourceTypeEnum 값과 일치)
    'order_option_source_type' => [
        'order' => '최초 주문',
        'exchange' => '교환',
        'split' => '수량 분할',
    ],

    // 세금계산서 발급 상태 (TaxInvoiceStatusEnum 값과 일치)
    'tax_invoice_status' => [
        'pending' => '발급대기',
        'processing' => '발급처리중',
        'issued' => '발급완료',
        'failed' => '발급실패',
        'cancelled' => '발급취소',
    ],

    // 배송국가
    'shipping_country' => [
        'KR' => '한국',
        'US' => '미국',
        'CN' => '중국',
        'JP' => '일본',
    ],

    // 취소유형 (CancelTypeEnum 값과 일치)
    'cancel_type' => [
        'full' => '전체취소',
        'partial' => '부분취소',
    ],

    // 취소상태 (CancelStatusEnum 값과 일치)
    'cancel_status' => [
        'requested' => '취소신청',
        'completed' => '취소완료',
    ],

    // 클레임 사유 귀책 유형 (ClaimReasonFaultTypeEnum 값과 일치)
    'claim_reason_fault_type' => [
        'customer' => '고객 귀책',
        'seller' => '판매자 귀책',
        'carrier' => '배송사 귀책',
    ],

    // 클레임 사유 유형 (ClaimReasonTypeEnum 값과 일치)
    'claim_reason_type' => [
        'refund' => '환불/취소',
        'exchange' => '교환',
        'return' => '반품',
    ],

    // 주문 변경 유형 (AdjustmentType 값과 일치)
    'adjustment_type' => [
        'cancel' => '취소',
        'exchange' => '교환',
        'order_return' => '반품',
    ],

    // 클레임 유형 (ClaimTypeEnum 값과 일치)
    'claim_type' => [
        'exchange' => '교환',
        'return' => '반품',
        'refund' => '환불',
        'cancel' => '취소',
    ],

    // 클레임 첨부 업로드 주체 (ClaimImageUploaderTypeEnum 값과 일치)
    'claim_image_uploader_type' => [
        'customer' => '고객',
        'admin' => '운영자',
        'unknown' => '미상',
    ],

    // 클레임 청구 방식 (ClaimChargeMethodEnum 값과 일치)
    'claim_charge_method' => [
        'pay_on_request' => '신청 시 결제',
        'pay_on_approval' => '승인 후 결제',
        'deduct_from_refund' => '환불액에서 차감',
    ],

    // 클레임 추가결제 상태 (ClaimPaymentStatusEnum 값과 일치)
    'claim_payment_status' => [
        'pending' => '결제대기',
        'paid' => '결제완료',
        'failed' => '결제실패',
        'cancelled' => '결제취소',
        'refunded' => '환급완료',
    ],

    // 클레임 배송비 산정 모드 (ClaimShippingFeeModeEnum 값과 일치)
    'claim_shipping_fee_mode' => [
        'fixed' => '고정 금액',
        'original_policy' => '원래 배송정책 재계산',
    ],

    // 교환상태 (ExchangeStatusEnum 값과 일치)
    'exchange_status' => [
        'requested' => '교환신청',
        'payment_pending' => '교환결제대기',
        'paid' => '교환결제완료',
        'approved' => '교환승인',
        'on_hold' => '교환보류',
        'rejected' => '교환반려',
        'collection_ready' => '교환회수준비중',
        'collecting' => '교환회수중',
        'collected' => '교환회수도착',
        'redelivery_ready' => '교환발송준비중',
        'redelivering' => '교환발송중',
        'redelivered' => '교환발송도착',
        'completed' => '교환완료',
        'withdrawn' => '교환철회',
    ],

    // 반품상태 (ReturnStatusEnum 값과 일치)
    'return_status' => [
        'requested' => '반품신청',
        'payment_pending' => '반품결제대기',
        'paid' => '반품결제완료',
        'approved' => '반품승인',
        'on_hold' => '반품보류',
        'rejected' => '반품반려',
        'collection_ready' => '반품회수준비중',
        'collecting' => '반품회수중',
        'collected' => '반품회수도착',
        'completed' => '반품완료',
        'withdrawn' => '반품철회',
    ],

    // 취소옵션상태 (CancelOptionStatusEnum 값과 일치)
    'cancel_option_status' => [
        'requested' => '취소신청',
        'completed' => '처리완료',
    ],

    // 환불상태 (RefundStatusEnum 값과 일치)
    'refund_status' => [
        'requested' => '환불신청',
        'approved' => '환불승인',
        'processing' => '환불처리중',
        'on_hold' => '환불보류',
        'completed' => '환불완료',
        'rejected' => '환불반려',
        'withdrawn' => '환불철회',
    ],

    // 환불 발생 출처 유형 (RefundSourceTypeEnum 값과 일치)
    'refund_source_type' => [
        'cancel' => '주문 취소 발',
        'return' => '반품 발',
        'exchange' => '교환 차액',
        'direct' => '고객 신청',
        'admin' => '운영자 접수',
    ],

    // 환불수단 (RefundMethodEnum 값과 일치)
    'refund_method' => [
        'pg' => 'PG사 환불',
        'bank' => '계좌이체 환불',
        'points' => '마일리지로 환불',
    ],

    // 환불 우선순위 (RefundPriorityEnum 값과 일치)
    // 신청 출처 (계획 676 — 출처 뱃지). 운영자는 셋을 다르게 대한다 — 고객 건은 연락처가
    // 계정에 있고, 비회원 건은 주문서 연락처뿐이며, 대리 접수 건은 고객이 철회·수정할 수 없다.
    'request_source' => [
        'customer' => '고객 신청',
        'guest' => '비회원 신청',
        // 고객에게도 보이는 라벨이다 — 「운영자」 는 쇼핑몰 안쪽 말이라 고객 화면에서는 판매자로 부른다(D8).
        'admin' => '판매자 접수',
    ],

    'refund_priority' => [
        'pg_first' => '결제수단(PG) 먼저 환불',
        'points_first' => '포인트 먼저 환불',
    ],

    // 클레임 송장 방향 (ClaimTrackingDirectionEnum 값과 일치)
    'claim_tracking_direction' => [
        'collection' => '회수',
        'redelivery' => '재발송',
    ],

    // 교환 진행 방식 (ExchangeModeEnum 값과 일치)
    'exchange_mode' => [
        'standard' => '일반 교환',
        'advance' => '선교환',
    ],

    // 신청 상품 회수 진행 (ClaimItemCollectionStateEnum 값과 일치)
    'claim_item_collection_state' => [
        'pending' => '회수 대기',
        'in_transit' => '회수중',
        'collected' => '회수 도착',
        'unreturned' => '미회수',
    ],

    // 리뷰 상태 (ReviewStatus 값과 일치)
    'review_status' => [
        'visible' => '전시중',
        'hidden' => '숨김',
        'pending' => '승인 대기',
        'rejected' => '반려',
    ],

    // 리뷰 답변 여부
    'has_reply' => [
        'replied' => '답변완료',
        'not_replied' => '미답변',
    ],

    // 배송 계산 API 요청 참고 필드 (ShippingApiRequestField 값과 일치)
    'shipping_api_request_field' => [
        'policy_id' => '배송정책 ID',
        'country_code' => '국가 코드',
        'items' => '주문 항목',
        'group_total' => '그룹 합계 금액',
        'total_quantity' => '총 수량',
    ],

    // 배송 계산 API HTTP 메서드 (ShippingApiHttpMethod 값과 일치)
    'shipping_api_http_method' => [
        'GET' => 'GET',
        'POST' => 'POST',
    ],

    // 배송 계산 API 인증 방식 (ShippingApiAuthType 값과 일치)
    'shipping_api_auth_type' => [
        'none' => '인증 없음',
        'bearer' => 'Bearer 토큰',
        'custom_header' => '커스텀 헤더',
    ],

    // 배송 계산 API 응답 형식 (ShippingApiResponseType 값과 일치)
    'shipping_api_response_type' => [
        'json' => 'JSON',
        'text' => '텍스트',
    ],

    // 배송 메모 프리셋 (DeliveryMemoPresetEnum 값과 일치)
    'delivery_memo_preset' => [
        'door' => '문 앞에 놓아주세요',
        'security' => '경비실에 맡겨주세요',
        'parcel_box' => '택배함에 넣어주세요',
        'call' => '배송 전 연락 부탁드립니다',
    ],
    // 내보내기
    'export_status' => [
        'pending' => '대기',
        'processing' => '진행중',
        'completed' => '완료',
        'failed' => '실패',
        'expired' => '만료',
    ],
    'export_type' => [
        'member_grades' => '회원 등급 현황',
        'orders' => '주문내역',
        'products' => '상품내역',
        'mileage' => '마일리지 내역',
        'personal_payments' => '개인결제 내역',
    ],
    'related_fill_mode' => [
        'manual_then_auto' => '직접 고른 것 먼저 + 남은 칸 자동',
        'manual_only' => '직접 고른 것만',
    ],
    'exhibition_status' => [
        'scheduled' => '예정',
        'ongoing' => '진행 중',
        'ended' => '종료',
    ],
    'exhibition_after_end' => [
        'show_ended' => '「종료」 표시로 남김',
        'hide' => '숨김',
    ],
    'exhibition_section_type' => [
        'content' => '본문',
        'image' => '이미지',
        'products' => '상품 묶음',
        'coupons' => '쿠폰',
    ],
    'personal_payment_status' => [
        'pending' => '결제 대기',
        'waiting_deposit' => '입금 대기',
        'paid' => '결제 완료',
        'partial_refunded' => '부분 환불',
        'refunded' => '환불 완료',
        'expired' => '기한 만료',
        'cancelled' => '취소',
    ],
    'personal_payment_transaction_status' => [
        'in_progress' => '결제 진행 중',
        'waiting_deposit' => '입금 대기',
        'paid' => '결제 완료',
        'failed' => '실패',
        'cancelled' => '취소',
        'expired' => '기한 만료',
    ],
    'personal_payment_refund_status' => [
        'pending' => '처리 중',
        'completed' => '완료',
        'failed' => '실패',
    ],
    'personal_payment_refund_method' => [
        'pg' => 'PG 결제 취소',
        'manual_transfer' => '계좌 송금',
        'mileage' => '마일리지 복원',
    ],
    'personal_payment_tax_type' => [
        'taxable' => '과세',
        'tax_free' => '면세',
    ],
];
