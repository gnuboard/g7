<?php

/**
 * Ecommerce Module Enum Labels
 *
 * Multilingual labels for enum values
 */
return [
    'coupon_issue_source' => [
        'download' => 'Download',
        'direct' => 'Direct issue',
        'signup' => 'Signup',
        'first_purchase' => 'First purchase',
        'birthday' => 'Birthday',
        'grade_periodic' => 'Grade periodic',
        'grade_promotion' => 'Grade promotion',
        'auto_apply' => 'Auto apply',
    ],
    'coupon_first_purchase_trigger' => [
        'payment_complete' => 'Payment complete',
        'preparing' => 'Preparing',
        'shipping' => 'Shipping',
        'delivered' => 'Delivered',
        'confirmed' => 'Purchase confirmed',
    ],
    // Mileage transaction type (matches MileageTransactionTypeEnum values)
    'mileage_transaction_type' => [
        'purchase_earn' => 'Purchase Earn',
        'admin_earn' => 'Admin Grant',
        'order_use' => 'Order Use',
        'admin_deduct' => 'Admin Deduct',
        'expired' => 'Expired',
        'refund_restore' => 'Refund Restore',
        'order_cancel_restore' => 'Order Cancel Restore',
        'earn_cancel' => 'Earn Cancel',
        'refund_credit' => 'Refund Credit',
        'signup_earn' => 'Signup Bonus',
        'personal_payment_earn' => 'Personal payment earn',
        'personal_payment_use' => 'Personal payment use',
        'personal_payment_use_restore' => 'Personal payment use restored',
        'personal_payment_earn_cancel' => 'Personal payment earn reclaimed',
        'grade_earn' => 'Grade Benefit',
    ],

    // Mileage earn trigger (matches MileageEarnTriggerEnum values)
    'mileage_earn_trigger' => [
        'delivered' => 'Delivered',
        'confirmed' => 'Order Confirmed',
    ],

    'sales_status' => [
        'on_sale' => 'On Sale',
        'suspended' => 'Suspended',
        'sold_out' => 'Sold Out',
        'coming_soon' => 'Coming Soon',
    ],
    'display_status' => [
        'visible' => 'Visible',
        'hidden' => 'Hidden',
    ],
    'tax_status' => [
        'taxable' => 'Taxable',
        'tax_free' => 'Tax Free',
        'zero_rated' => 'Zero-rated',
    ],
    'image_collection' => [
        'main' => 'Main Image',
        'detail' => 'Detail Image',
        'additional' => 'Additional Image',
    ],
    'target_screen' => [
        'products' => 'Products',
        'orders' => 'Orders',
        'customers' => 'Customers',
        'claims' => 'Claims',
        'personal_payments' => 'Personal payments',
    ],
    'date_type' => [
        'created_at' => 'Created Date',
        'updated_at' => 'Updated Date',
    ],
    'price_type' => [
        'selling_price' => 'Selling Price',
        'supply_price' => 'Supply Price',
        'list_price' => 'List Price',
    ],

    // Order Status (matches OrderStatusEnum values)
    'grade_change_reason' => [
        'promoted' => 'Promoted',
        'demoted' => 'Demoted',
        'manual' => 'Set by admin',
        'approved' => 'Approved',
        'approval_rejected' => 'Rejected',
        'grade_deleted' => 'Moved by grade deletion',
        'lock_expired' => 'Lock expired',
        'initial' => 'Initial evaluation',
    ],
    'confirm_source' => [
        'user' => 'Member',
        'guest' => 'Guest',
        'admin' => 'Admin',
        'auto' => 'Auto confirmation',
    ],
    'discount_usage_kind' => [
        'member_month_cap' => 'Monthly cap per member',
        'timesale_quota' => 'Time sale limited quantity',
        'timesale_per_user' => 'Time sale per-customer limit',
    ],
    'grade_restriction_mode' => [
        'visible_locked' => 'Visible but locked',
        'hidden' => 'Hidden',
    ],
    'time_sale_status' => [
        'upcoming' => 'Upcoming',
        'ongoing' => 'Ongoing',
        'ended' => 'Ended',
    ],
    'order_status' => [
        'pending_order' => 'Pending Order',
        'pending_payment' => 'Pending Payment',
        'payment_complete' => 'Payment Complete',
        'shipping_hold' => 'Shipping Hold',
        'preparing' => 'Preparing',
        'shipping_ready' => 'Ready to Ship',
        'shipping' => 'Shipping',
        'delivered' => 'Delivered',
        'confirmed' => 'Confirmed',
        'cancelled' => 'Cancelled',
        'exchange_in_progress' => 'Exchange in Progress',
        'return_in_progress' => 'Return in Progress',
        'exchanged' => 'Exchanged',
        'returned' => 'Returned',
    ],

    // 주문 상태 합산 카운터 라벨 — 마이페이지 목록 상단 건수 칸(OrderStatusEnum::statisticsFilterGroups)
    'order_status_groups' => [
        'preparing' => 'Preparing · Ready to Ship',
    ],

    // Payment Status (matches PaymentStatusEnum values)
    'payment_status' => [
        'ready' => 'Pending',
        'in_progress' => 'In Progress',
        'waiting_deposit' => 'Awaiting Deposit',
        'paid' => 'Paid',
        'partial_cancelled' => 'Partially Cancelled',
        'cancelled' => 'Cancelled',
        'failed' => 'Failed',
        'expired' => 'Expired',
    ],

    // Payment Method (matches PaymentMethodEnum values)
    'payment_method' => [
        'card' => 'Credit Card',
        'vbank' => 'Virtual Account',
        'dbank' => 'Bank Deposit',
        'bank' => 'Bank Transfer',
        'phone' => 'Mobile Payment',
        'point' => 'Points',
        'deposit' => 'Store Credit',
        'free' => 'Free',
    ],

    // Shipping Status
    'shipping_status' => [
        'pending' => 'Pending',
        'preparing' => 'Preparing',
        'ready' => 'Ready to Ship',
        'shipped' => 'Shipped',
        'in_transit' => 'In Transit',
        'out_for_delivery' => 'Out for Delivery',
        'delivered' => 'Delivered',
        'failed' => 'Failed',
        'returned' => 'Returned',
        'pickup_ready' => 'Ready for Pickup',
        'pickup_complete' => 'Picked Up',
    ],

    // Option Status
    'option_status' => [
        'ordered' => 'Ordered',
        'confirmed' => 'Confirmed',
        'preparing' => 'Preparing',
        'shipped' => 'Shipped',
        'delivered' => 'Delivered',
        'cancelled' => 'Cancelled',
        'refund_requested' => 'Refund Requested',
        'refund_complete' => 'Refunded',
        'return_requested' => 'Return Requested',
        'return_complete' => 'Returned',
        'exchange_requested' => 'Exchange Requested',
        'exchange_complete' => 'Exchanged',
    ],

    // Order Date Type
    'order_date_type' => [
        'ordered_at' => 'Order Date',
        'paid_at' => 'Payment Date',
        'confirmed_at' => 'Confirmation Date',
        'delivered_at' => 'Delivery Date',
        'cancelled_at' => 'Cancellation Date',
    ],

    // Device Type
    'device_type' => [
        'pc' => 'PC',
        'mobile' => 'Mobile',
        'app_ios' => 'iOS App',
        'app_android' => 'Android App',
        'admin' => 'Admin',
        'api' => 'API',
    ],

    // Coupon Target Type (matches CouponTargetType Enum values)
    'coupon_target_type' => [
        'product_amount' => 'Product Amount',
        'order_amount' => 'Order Amount',
        'shipping_fee' => 'Shipping Fee',
    ],

    // Coupon Target Type Short Labels (for dropdown display)
    'coupon_target_type_short' => [
        'product_amount' => 'Product',
        'order_amount' => 'Order',
        'shipping_fee' => 'Shipping',
    ],

    // Coupon Discount Type (matches CouponDiscountType Enum values)
    'coupon_discount_type' => [
        'fixed' => 'Fixed',
        'rate' => 'Rate',
    ],

    // Coupon Issue Status (matches CouponIssueStatus Enum values)
    'coupon_issue_status' => [
        'issuing' => 'Active',
        'stopped' => 'Stopped',
    ],

    // Coupon Issue Method (matches CouponIssueMethod Enum values)
    'coupon_issue_method' => [
        'direct' => 'Direct Issue',
        'download' => 'Download',
        'auto' => 'Auto issue',
        'auto_apply' => 'Auto apply',
    ],

    // Coupon Issue Condition (matches CouponIssueCondition Enum values)
    'coupon_issue_condition' => [
        'manual' => 'Manual',
        'signup' => 'Sign Up',
        'first_purchase' => 'First Purchase',
        'birthday' => 'Birthday',
        'grade_periodic' => 'Grade periodic',
        'grade_promotion' => 'Grade promotion',
    ],

    // Coupon Target Scope (matches CouponTargetScope Enum values)
    'coupon_target_scope' => [
        'all' => 'All Products',
        'products' => 'Specific Products',
        'categories' => 'Specific Categories',
    ],

    // Coupon Issue Record Status (matches CouponIssueRecordStatus Enum values)
    'coupon_issue_record_status' => [
        'available' => 'Available',
        'used' => 'Used',
        'expired' => 'Expired',
        'cancelled' => 'Cancelled',
    ],

    // Charge Policy
    'charge_policy' => [
        'free' => 'Free',
        'fixed' => 'Fixed',
        'conditional_free' => 'Conditional Free',
        'range_amount' => 'Range by Amount',
        'range_quantity' => 'Range by Quantity',
        'range_weight' => 'Range by Weight',
        'range_volume' => 'Range by Volume',
        'range_volume_weight' => 'Range by Volume+Weight',
        'api' => 'Calculation API',
        'per_quantity' => 'Per Quantity',
        'per_weight' => 'Per Weight',
        'per_volume' => 'Per Volume',
        'per_volume_weight' => 'Per Volume Weight',
        'per_amount' => 'Per Amount',
    ],

    // Order Option Status — unified with OrderStatusEnum (see order_status key)

    // Order Option Source Type (OrderOptionSourceTypeEnum)
    'order_option_source_type' => [
        'order' => 'Original Order',
        'exchange' => 'Exchange',
        'split' => 'Quantity Split',
    ],

    // Tax Invoice Status (matches TaxInvoiceStatusEnum values)
    'tax_invoice_status' => [
        'pending' => 'Pending',
        'processing' => 'Processing',
        'issued' => 'Issued',
        'failed' => 'Failed',
        'cancelled' => 'Cancelled',
    ],

    // Shipping Country
    'shipping_country' => [
        'KR' => 'Korea',
        'US' => 'USA',
        'CN' => 'China',
        'JP' => 'Japan',
    ],

    // Cancel Type (matches CancelTypeEnum values)
    'cancel_type' => [
        'full' => 'Full Cancel',
        'partial' => 'Partial Cancel',
    ],

    // Cancel Status (matches CancelStatusEnum values)
    'cancel_status' => [
        'requested' => 'Cancel Requested',
        'completed' => 'Cancel Completed',
    ],

    // Claim Reason Fault Type (matches ClaimReasonFaultTypeEnum values)
    'claim_reason_fault_type' => [
        'customer' => 'Customer',
        'seller' => 'Seller',
        'carrier' => 'Carrier',
    ],

    // Claim Reason Type (matches ClaimReasonTypeEnum values)
    'claim_reason_type' => [
        'refund' => 'Refund/Cancel',
        'exchange' => 'Exchange',
        'return' => 'Return',
    ],

    // Order Adjustment Type (matches AdjustmentType values)
    'adjustment_type' => [
        'cancel' => 'Cancel',
        'exchange' => 'Exchange',
        'order_return' => 'Return',
    ],

    // Claim Type (matches ClaimTypeEnum values)
    'claim_type' => [
        'exchange' => 'Exchange',
        'return' => 'Return',
        'refund' => 'Refund',
        'cancel' => 'Cancel',
    ],

    // Claim attachment uploader (matches ClaimImageUploaderTypeEnum values)
    'claim_image_uploader_type' => [
        'customer' => 'Customer',
        'admin' => 'Staff',
        'unknown' => 'Unknown',
    ],

    // Claim Charge Method (matches ClaimChargeMethodEnum values)
    'claim_charge_method' => [
        'pay_on_request' => 'Pay on Request',
        'pay_on_approval' => 'Pay after Approval',
        'deduct_from_refund' => 'Deduct from Refund',
    ],

    // Claim Payment Status (matches ClaimPaymentStatusEnum values)
    'claim_payment_status' => [
        'pending' => 'Payment Pending',
        'paid' => 'Paid',
        'failed' => 'Payment Failed',
        'cancelled' => 'Payment Cancelled',
        'refunded' => 'Refunded',
    ],

    // Claim Shipping Fee Mode (matches ClaimShippingFeeModeEnum values)
    'claim_shipping_fee_mode' => [
        'fixed' => 'Fixed Amount',
        'original_policy' => 'Recalculate by Original Policy',
    ],

    // Exchange Status (matches ExchangeStatusEnum values)
    'exchange_status' => [
        'requested' => 'Exchange Requested',
        'payment_pending' => 'Exchange Payment Pending',
        'paid' => 'Exchange Payment Completed',
        'approved' => 'Exchange Approved',
        'on_hold' => 'Exchange On Hold',
        'rejected' => 'Exchange Rejected',
        'collection_ready' => 'Exchange Pickup Ready',
        'collecting' => 'Exchange Pickup in Transit',
        'collected' => 'Exchange Pickup Arrived',
        'redelivery_ready' => 'Exchange Reshipment Ready',
        'redelivering' => 'Exchange Reshipment in Transit',
        'redelivered' => 'Exchange Reshipment Delivered',
        'completed' => 'Exchange Completed',
        'withdrawn' => 'Exchange Withdrawn',
    ],

    // Return Status (matches ReturnStatusEnum values)
    'return_status' => [
        'requested' => 'Return Requested',
        'payment_pending' => 'Return Payment Pending',
        'paid' => 'Return Payment Completed',
        'approved' => 'Return Approved',
        'on_hold' => 'Return On Hold',
        'rejected' => 'Return Rejected',
        'collection_ready' => 'Return Pickup Ready',
        'collecting' => 'Return Pickup in Transit',
        'collected' => 'Return Pickup Arrived',
        'completed' => 'Return Completed',
        'withdrawn' => 'Return Withdrawn',
    ],

    // Cancel Option Status (matches CancelOptionStatusEnum values)
    'cancel_option_status' => [
        'requested' => 'Cancel Requested',
        'completed' => 'Completed',
    ],

    // Refund Status (matches RefundStatusEnum values)
    'refund_status' => [
        'requested' => 'Refund Requested',
        'approved' => 'Refund Approved',
        'processing' => 'Refund Processing',
        'on_hold' => 'Refund On Hold',
        'completed' => 'Refund Completed',
        'rejected' => 'Refund Rejected',
        'withdrawn' => 'Refund Withdrawn',
    ],

    // Refund Source Type (matches RefundSourceTypeEnum values)
    'refund_source_type' => [
        'cancel' => 'From order cancellation',
        'return' => 'From return',
        'exchange' => 'Exchange difference',
        'direct' => 'Customer request',
        'admin' => 'Filed by operator',
    ],

    // Refund Method (matches RefundMethodEnum values)
    'refund_method' => [
        'pg' => 'PG Refund',
        'bank' => 'Bank Transfer Refund',
        'points' => 'Refund as mileage',
    ],

    // Refund Priority (matches RefundPriorityEnum values)
    // Request origin (plan 676 — source badge).
    'request_source' => [
        'customer' => 'Customer request',
        'guest' => 'Guest request',
        'admin' => 'Filed by seller',
    ],

    'refund_priority' => [
        'pg_first' => 'Refund payment method (PG) first',
        'points_first' => 'Refund points first',
    ],

    // Claim tracking direction (matches ClaimTrackingDirectionEnum values)
    'claim_tracking_direction' => [
        'collection' => 'Collection',
        'redelivery' => 'Redelivery',
    ],

    // Exchange mode (matches ExchangeModeEnum values)
    'exchange_mode' => [
        'standard' => 'Standard exchange',
        'advance' => 'Advance exchange',
    ],

    // Claim item collection state (matches ClaimItemCollectionStateEnum values)
    'claim_item_collection_state' => [
        'pending' => 'Awaiting collection',
        'in_transit' => 'Collecting',
        'collected' => 'Collected',
        'unreturned' => 'Not returned',
    ],

    // Review Status (ReviewStatus values)
    'review_status' => [
        'visible' => 'Visible',
        'hidden' => 'Hidden',
        'pending' => 'Pending Approval',
        'rejected' => 'Rejected',
    ],

    // Review Reply Status
    'has_reply' => [
        'replied' => 'Replied',
        'not_replied' => 'Not Replied',
    ],

    // Shipping calculation API request fields (matches ShippingApiRequestField)
    'shipping_api_request_field' => [
        'policy_id' => 'Shipping policy ID',
        'country_code' => 'Country code',
        'items' => 'Order items',
        'group_total' => 'Group total amount',
        'total_quantity' => 'Total quantity',
    ],

    // Shipping calculation API HTTP method (matches ShippingApiHttpMethod)
    'shipping_api_http_method' => [
        'GET' => 'GET',
        'POST' => 'POST',
    ],

    // Shipping calculation API auth type (matches ShippingApiAuthType)
    'shipping_api_auth_type' => [
        'none' => 'No authentication',
        'bearer' => 'Bearer token',
        'custom_header' => 'Custom header',
    ],

    // Shipping calculation API response type (matches ShippingApiResponseType)
    'shipping_api_response_type' => [
        'json' => 'JSON',
        'text' => 'Text',
    ],

    // Delivery memo preset (matches DeliveryMemoPresetEnum)
    'delivery_memo_preset' => [
        'door' => 'Leave at door',
        'security' => 'Leave with security',
        'parcel_box' => 'Leave in parcel box',
        'call' => 'Please call before delivery',
    ],
    // 내보내기
    'export_status' => [
        'pending' => 'Pending',
        'processing' => 'Processing',
        'completed' => 'Completed',
        'failed' => 'Failed',
        'expired' => 'Expired',
    ],
    'export_type' => [
        'member_grades' => 'Member grade status',
        'orders' => 'Orders',
        'products' => 'Products',
        'mileage' => 'Mileage history',
        'personal_payments' => 'Personal Payments',
    ],
    'related_fill_mode' => [
        'manual_then_auto' => 'Picked first, then fill automatically',
        'manual_only' => 'Picked products only',
    ],
    'exhibition_status' => [
        'scheduled' => 'Scheduled',
        'ongoing' => 'Ongoing',
        'ended' => 'Ended',
    ],
    'exhibition_after_end' => [
        'show_ended' => 'Keep with an "Ended" mark',
        'hide' => 'Hide',
    ],
    'exhibition_section_type' => [
        'content' => 'Content',
        'image' => 'Image',
        'products' => 'Product group',
        'coupons' => 'Coupons',
    ],
    'personal_payment_status' => [
        'pending' => 'Awaiting payment',
        'waiting_deposit' => 'Awaiting deposit',
        'paid' => 'Paid',
        'partial_refunded' => 'Partially refunded',
        'refunded' => 'Refunded',
        'expired' => 'Expired',
        'cancelled' => 'Cancelled',
    ],
    'personal_payment_transaction_status' => [
        'in_progress' => 'In progress',
        'waiting_deposit' => 'Awaiting deposit',
        'paid' => 'Paid',
        'failed' => 'Failed',
        'cancelled' => 'Cancelled',
        'expired' => 'Expired',
    ],
    'personal_payment_refund_status' => [
        'pending' => 'Processing',
        'completed' => 'Completed',
        'failed' => 'Failed',
    ],
    'personal_payment_refund_method' => [
        'pg' => 'PG cancellation',
        'manual_transfer' => 'Bank transfer',
        'mileage' => 'Mileage restore',
    ],
    'personal_payment_tax_type' => [
        'taxable' => 'Taxable',
        'tax_free' => 'Tax-free',
    ],
];
