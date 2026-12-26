# 이커머스 — 확장점

> 발행/구독 훅·미들웨어·채널·스케줄 · 진입점: [AGENTS.md](../AGENTS.md)

## 발행 훅

<!-- @generated:hooks-published START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
발행 훅 813종 / 호출 지점 953곳. 이 중 733종은 `getHooks()` 선언에 없어 소스에서 자동 감지한 것입니다 — 선언에 추가하면 유형과 설명이 함께 실립니다. 훅 이름이 상수·변수로 조립된 호출이 24곳 있어 호출 위치가 표에 다 실리지 않을 수 있습니다.

| 훅 이름 | 유형 | 설명 | 발행 위치 |
|---|---|---|---|
| `core.module_settings.after_save` | action | — | `src/Http/Controllers/Admin/EcommerceSettingsController.php:197` 외 2곳 |
| `core.module_settings.before_save` | action | — | `src/Http/Controllers/Admin/EcommerceSettingsController.php:141` 외 2곳 |
| `core.module_settings.filter_save_data` | filter | — | `src/Http/Controllers/Admin/EcommerceSettingsController.php:142` 외 1곳 |
| `core.notification_definition.after_delete` | action | — | `src/Services/CouponNotificationDefinitionService.php:222` |
| `core.notification_definition.before_delete` | action | — | `src/Services/CouponNotificationDefinitionService.php:213` |
| `sirsoft-ecommerce.adjustment.filter_restore_promotions` | filter | — | `src/Services/OrderAdjustmentService.php:1017` |
| `sirsoft-ecommerce.admin.user_currency.changed` | action | — | `src/Services/UserCurrencyService.php:72` |
| `sirsoft-ecommerce.admin.user_shipping_country.changed` | action | — | `src/Services/UserShippingCountryService.php:74` |
| `sirsoft-ecommerce.admin_claim.update_on_behalf_validation_rules` | filter | — | `src/Http/Requests/Admin/UpdateClaimRequestOnBehalfRequest.php:52` |
| `sirsoft-ecommerce.admin_exchange.store_validation_rules` | filter | — | `src/Http/Requests/Admin/AdminStoreExchangeRequest.php:55` |
| `sirsoft-ecommerce.brand.after_create` | action | — | `src/Services/BrandService.php:108` |
| `sirsoft-ecommerce.brand.after_delete` | action | — | `src/Services/BrandService.php:224` |
| `sirsoft-ecommerce.brand.after_list` | action | — | `src/Services/BrandService.php:50` |
| `sirsoft-ecommerce.brand.after_show` | action | — | `src/Services/BrandService.php:76` |
| `sirsoft-ecommerce.brand.after_toggle_status` | action | — | `src/Services/BrandService.php:183` |
| `sirsoft-ecommerce.brand.after_update` | action | — | `src/Services/BrandService.php:150` |
| `sirsoft-ecommerce.brand.before_create` | action | — | `src/Services/BrandService.php:91` |
| `sirsoft-ecommerce.brand.before_delete` | action | — | `src/Services/BrandService.php:217` |
| `sirsoft-ecommerce.brand.before_list` | action | — | `src/Services/BrandService.php:39` |
| `sirsoft-ecommerce.brand.before_show` | action | — | `src/Services/BrandService.php:64` |
| `sirsoft-ecommerce.brand.before_toggle_status` | action | — | `src/Services/BrandService.php:174` |
| `sirsoft-ecommerce.brand.before_update` | action | — | `src/Services/BrandService.php:131` |
| `sirsoft-ecommerce.brand.create_validation_rules` | filter | — | `src/Http/Requests/Admin/StoreBrandRequest.php:44` |
| `sirsoft-ecommerce.brand.filter_create_data` | filter | — | `src/Services/BrandService.php:94` |
| `sirsoft-ecommerce.brand.filter_list_query` | filter | — | `src/Services/BrandService.php:42` |
| `sirsoft-ecommerce.brand.filter_list_result` | filter | — | `src/Services/BrandService.php:47` |
| `sirsoft-ecommerce.brand.filter_show_result` | filter | — | `src/Services/BrandService.php:73` |
| `sirsoft-ecommerce.brand.filter_update_data` | filter | — | `src/Services/BrandService.php:137` |
| `sirsoft-ecommerce.brand.update_validation_rules` | filter | — | `src/Http/Requests/Admin/UpdateBrandRequest.php:42` |
| `sirsoft-ecommerce.calculation.after_final_result` | filter | — | `src/Services/OrderCalculationService.php:563` |
| `sirsoft-ecommerce.calculation.after_item_subtotals` | filter | — | `src/Services/OrderCalculationService.php:279` |
| `sirsoft-ecommerce.calculation.after_order_discount` | filter | — | `src/Services/OrderCalculationService.php:445` |
| `sirsoft-ecommerce.calculation.after_payment_amount` | filter | — | `src/Services/OrderCalculationService.php:472` |
| `sirsoft-ecommerce.calculation.after_points_earning` | filter | — | `src/Services/OrderCalculationService.php:516` |
| `sirsoft-ecommerce.calculation.after_points_usage` | filter | — | `src/Services/OrderCalculationService.php:487` |
| `sirsoft-ecommerce.calculation.after_product_discount` | filter | — | `src/Services/OrderCalculationService.php:360` |
| `sirsoft-ecommerce.calculation.after_sale_discount` | filter | — | `src/Services/OrderCalculationService.php:289` |
| `sirsoft-ecommerce.calculation.after_shipping_discount` | filter | — | `src/Services/OrderCalculationService.php:422` |
| `sirsoft-ecommerce.calculation.after_shipping_fee` | filter | — | `src/Services/OrderCalculationService.php:395` |
| `sirsoft-ecommerce.calculation.after_tax_classification` | filter | — | `src/Services/OrderCalculationService.php:370` |
| `sirsoft-ecommerce.calculation.after_tax_finalization` | filter | — | `src/Services/OrderCalculationService.php:499` |
| `sirsoft-ecommerce.calculation.before_final_result` | filter | — | `src/Services/OrderCalculationService.php:527` |
| `sirsoft-ecommerce.calculation.before_item_subtotals` | filter | — | `src/Services/OrderCalculationService.php:272` |
| `sirsoft-ecommerce.calculation.before_order_discount` | filter | — | `src/Services/OrderCalculationService.php:432` |
| `sirsoft-ecommerce.calculation.before_payment_amount` | filter | — | `src/Services/OrderCalculationService.php:459` |
| `sirsoft-ecommerce.calculation.before_product_discount` | filter | — | `src/Services/OrderCalculationService.php:345` |
| `sirsoft-ecommerce.calculation.before_sale_discount` | filter | — | `src/Services/SaleDiscount/SalePriceDiscountEngine.php:286` |
| `sirsoft-ecommerce.calculation.before_shipping_discount` | filter | — | `src/Services/OrderCalculationService.php:410` |
| `sirsoft-ecommerce.calculation.before_shipping_fee` | filter | — | `src/Services/OrderCalculationService.php:379` |
| `sirsoft-ecommerce.calculation.filter_promotions_snapshot` | filter | — | `src/Services/OrderAdjustmentService.php:1850` 외 1곳 |
| `sirsoft-ecommerce.cart.after_add` | action | — | `src/Services/CartService.php:317` |
| `sirsoft-ecommerce.cart.after_bulk_delete` | action | — | `src/Services/CartService.php:1436` |
| `sirsoft-ecommerce.cart.after_change_option` | action | — | `src/Services/CartService.php:615` |
| `sirsoft-ecommerce.cart.after_delete` | action | — | `src/Services/CartService.php:648` |
| `sirsoft-ecommerce.cart.after_delete_all` | action | — | `src/Services/CartService.php:1074` |
| `sirsoft-ecommerce.cart.after_delete_multiple` | action | — | `src/Services/CartService.php:680` 외 1곳 |
| `sirsoft-ecommerce.cart.after_list` | action | — | `src/Services/CartService.php:118` |
| `sirsoft-ecommerce.cart.after_merge` | action | — | `src/Services/CartService.php:875` |
| `sirsoft-ecommerce.cart.after_reorder` | action | — | `src/Services/CartService.php:975` |
| `sirsoft-ecommerce.cart.after_update_quantity` | action | — | `src/Services/CartService.php:522` |
| `sirsoft-ecommerce.cart.before_add` | action | — | `src/Services/CartService.php:244` |
| `sirsoft-ecommerce.cart.before_bulk_delete` | action | — | `src/Services/CartService.php:1432` |
| `sirsoft-ecommerce.cart.before_change_option` | action | — | `src/Services/CartService.php:594` |
| `sirsoft-ecommerce.cart.before_delete` | action | — | `src/Services/CartService.php:642` |
| `sirsoft-ecommerce.cart.before_delete_all` | action | — | `src/Services/CartService.php:1062` |
| `sirsoft-ecommerce.cart.before_delete_multiple` | action | — | `src/Services/CartService.php:663` 외 1곳 |
| `sirsoft-ecommerce.cart.before_list` | action | — | `src/Services/CartService.php:106` |
| `sirsoft-ecommerce.cart.before_merge` | action | — | `src/Services/CartService.php:757` |
| `sirsoft-ecommerce.cart.before_reorder` | action | — | `src/Services/CartService.php:908` |
| `sirsoft-ecommerce.cart.before_update_quantity` | action | — | `src/Services/CartService.php:516` |
| `sirsoft-ecommerce.cart.bulk_add_validation_rules` | filter | — | `src/Http/Requests/Public/BulkAddToCartRequest.php:51` |
| `sirsoft-ecommerce.cart.change_option_validation_rules` | filter | — | `src/Http/Requests/Public/ChangeCartOptionRequest.php:46` |
| `sirsoft-ecommerce.cart.delete_items_validation_rules` | filter | — | `src/Http/Requests/Public/DeleteCartItemsRequest.php:35` |
| `sirsoft-ecommerce.cart.filter_add_data` | filter | — | `src/Services/CartService.php:246` |
| `sirsoft-ecommerce.cart.filter_list_result` | filter | — | `src/Services/CartService.php:116` |
| `sirsoft-ecommerce.cart.get_validation_rules` | filter | — | `src/Http/Requests/Public/GetCartRequest.php:35` |
| `sirsoft-ecommerce.cart.update_quantity_validation_rules` | filter | — | `src/Http/Requests/Public/UpdateCartQuantityRequest.php:37` |
| `sirsoft-ecommerce.cash_receipt.cancel` | filter | — | `src/Services/CashReceiptService.php:310` |
| `sirsoft-ecommerce.cash_receipt.issue` | filter | — | `src/Services/CashReceiptService.php:186` |
| `sirsoft-ecommerce.cash_receipt.registered_providers` | filter | — | `src/Services/EcommerceSettingsService.php:1437` |
| `sirsoft-ecommerce.category-image.after_delete` | action | — | `src/Services/CategoryImageService.php:305` 외 1곳 |
| `sirsoft-ecommerce.category-image.after_reorder` | action | — | `src/Services/CategoryImageService.php:421` |
| `sirsoft-ecommerce.category-image.after_update` | action | — | `src/Services/CategoryImageService.php:497` |
| `sirsoft-ecommerce.category-image.after_upload` | action | — | `src/Services/CategoryImageService.php:147` |
| `sirsoft-ecommerce.category-image.before_delete` | action | — | `src/Services/CategoryImageService.php:281` 외 1곳 |
| `sirsoft-ecommerce.category-image.before_reorder` | action | — | `src/Services/CategoryImageService.php:416` |
| `sirsoft-ecommerce.category-image.before_update` | action | — | `src/Services/CategoryImageService.php:484` |
| `sirsoft-ecommerce.category-image.before_upload` | action | — | `src/Services/CategoryImageService.php:72` |
| `sirsoft-ecommerce.category-image.filter_reorder_validation_rules` | filter | — | `src/Http/Requests/Admin/ReorderCategoryImagesRequest.php:36` |
| `sirsoft-ecommerce.category-image.filter_update_data` | filter | — | `src/Services/CategoryImageService.php:487` |
| `sirsoft-ecommerce.category-image.filter_upload_file` | filter | — | `src/Services/CategoryImageService.php:75` |
| `sirsoft-ecommerce.category-image.filter_upload_validation_rules` | filter | — | `src/Http/Requests/Admin/UploadCategoryImageRequest.php:66` |
| `sirsoft-ecommerce.category.after_create` | action | — | `src/Services/CategoryService.php:253` |
| `sirsoft-ecommerce.category.after_delete` | action | — | `src/Services/CategoryService.php:384` |
| `sirsoft-ecommerce.category.after_list` | action | — | `src/Services/CategoryService.php:127` |
| `sirsoft-ecommerce.category.after_public_list` | action | — | `src/Services/CategoryService.php:148` |
| `sirsoft-ecommerce.category.after_public_show` | action | — | `src/Services/CategoryService.php:172` |
| `sirsoft-ecommerce.category.after_reorder` | action | — | `src/Services/CategoryService.php:540` |
| `sirsoft-ecommerce.category.after_show` | action | — | `src/Services/CategoryService.php:200` |
| `sirsoft-ecommerce.category.after_toggle_status` | action | — | `src/Services/CategoryService.php:487` |
| `sirsoft-ecommerce.category.after_update` | action | — | `src/Services/CategoryService.php:320` |
| `sirsoft-ecommerce.category.after_update_product_order` | action | — | `src/Services/CategoryService.php:94` |
| `sirsoft-ecommerce.category.before_create` | action | — | `src/Services/CategoryService.php:215` |
| `sirsoft-ecommerce.category.before_delete` | action | — | `src/Services/CategoryService.php:359` |
| `sirsoft-ecommerce.category.before_list` | action | — | `src/Services/CategoryService.php:108` |
| `sirsoft-ecommerce.category.before_public_list` | action | — | `src/Services/CategoryService.php:141` |
| `sirsoft-ecommerce.category.before_public_show` | action | — | `src/Services/CategoryService.php:161` |
| `sirsoft-ecommerce.category.before_reorder` | action | — | `src/Services/CategoryService.php:501` |
| `sirsoft-ecommerce.category.before_show` | action | — | `src/Services/CategoryService.php:187` |
| `sirsoft-ecommerce.category.before_toggle_status` | action | — | `src/Services/CategoryService.php:480` |
| `sirsoft-ecommerce.category.before_update` | action | — | `src/Services/CategoryService.php:275` |
| `sirsoft-ecommerce.category.before_update_product_order` | action | — | `src/Services/CategoryService.php:86` |
| `sirsoft-ecommerce.category.create_validation_rules` | filter | — | `src/Http/Requests/Admin/CreateCategoryRequest.php:95` |
| `sirsoft-ecommerce.category.filter_create_data` | filter | — | `src/Services/CategoryService.php:218` |
| `sirsoft-ecommerce.category.filter_list_query` | filter | — | `src/Services/CategoryService.php:111` |
| `sirsoft-ecommerce.category.filter_list_result` | filter | — | `src/Services/CategoryService.php:124` |
| `sirsoft-ecommerce.category.filter_public_list_result` | filter | — | `src/Services/CategoryService.php:146` |
| `sirsoft-ecommerce.category.filter_public_show_result` | filter | — | `src/Services/CategoryService.php:171` |
| `sirsoft-ecommerce.category.filter_show_result` | filter | — | `src/Services/CategoryService.php:197` |
| `sirsoft-ecommerce.category.filter_update_data` | filter | — | `src/Services/CategoryService.php:283` |
| `sirsoft-ecommerce.category.product_order_validation_rules` | filter | — | `src/Http/Requests/Admin/UpdateCategoryProductOrderRequest.php:53` |
| `sirsoft-ecommerce.category.reorder_validation_rules` | filter | — | `src/Http/Requests/Admin/ReorderCategoriesRequest.php:50` |
| `sirsoft-ecommerce.category.update_validation_rules` | filter | — | `src/Http/Requests/Admin/UpdateCategoryRequest.php:106` |
| `sirsoft-ecommerce.checkout.before_payment` | action | — | `src/Http/Controllers/Traits/HandlesOrderCreation.php:90` |
| `sirsoft-ecommerce.checkout.filter_payment_methods_for_currency` | filter | 결제 통화에서 고를 수 있는 결제수단 (뺄 수만 있음) | `src/Services/CheckoutPaymentMethodFilter.php:48` |
| `sirsoft-ecommerce.checkout.filter_response_data` | filter | — | `src/Services/CheckoutDataService.php:203` |
| `sirsoft-ecommerce.checkout.update_validation_rules` | filter | — | `src/Http/Requests/Public/UpdateCheckoutRequest.php:66` |
| `sirsoft-ecommerce.checkout.validation_rules` | filter | — | `src/Http/Requests/Public/CheckoutRequest.php:74` |
| `sirsoft-ecommerce.claim-image.after_delete` | action | — | `src/Services/ClaimAttachmentService.php:353` |
| `sirsoft-ecommerce.claim-image.after_upload` | action | — | `src/Services/ClaimAttachmentService.php:768` |
| `sirsoft-ecommerce.claim-image.before_upload` | action | — | `src/Services/ClaimAttachmentService.php:705` |
| `sirsoft-ecommerce.claim-image.filter_upload_file` | filter | — | `src/Services/ClaimAttachmentService.php:713` |
| `sirsoft-ecommerce.claim.` | action | — | `src/Services/ClaimPaymentService.php:807` 외 2곳 |
| `sirsoft-ecommerce.claim.cancel.option_status_changed` | action | — | `src/Services/OrderCancellationService.php:859` |
| `sirsoft-ecommerce.claim.cancel.requested` | action | — | `src/Services/OrderCancellationService.php:704` |
| `sirsoft-ecommerce.claim.cancel.status_changed` | action | — | `src/Services/OrderCancellationService.php:840` |
| `sirsoft-ecommerce.claim.exchange.after_mode_change` | action | — | `src/Services/OrderExchangeService.php:1169` |
| `sirsoft-ecommerce.claim.exchange.after_tracking_deliver` | action | — | `src/Services/OrderExchangeService.php:1351` |
| `sirsoft-ecommerce.claim.exchange.before_complete` | action | — | `src/Services/OrderExchangeService.php:1896` |
| `sirsoft-ecommerce.claim.exchange.before_mode_change` | action | — | `src/Services/OrderExchangeService.php:1140` |
| `sirsoft-ecommerce.claim.exchange.before_option_status_change` | action | — | `src/Services/OrderExchangeService.php:877` |
| `sirsoft-ecommerce.claim.exchange.before_request` | action | — | `src/Services/OrderExchangeService.php:317` |
| `sirsoft-ecommerce.claim.exchange.before_status_change` | action | — | `src/Services/OrderExchangeService.php:623` 외 1곳 |
| `sirsoft-ecommerce.claim.exchange.before_update_request` | action | — | `src/Services/OrderExchangeService.php:4343` |
| `sirsoft-ecommerce.claim.exchange.before_withdraw` | action | — | `src/Services/OrderExchangeService.php:514` |
| `sirsoft-ecommerce.claim.exchange.collection_overdue` | action | — | `src/Services/OrderExchangeService.php:1225` |
| `sirsoft-ecommerce.claim.exchange.filter_complete_options` | filter | — | `src/Services/OrderExchangeService.php:1898` |
| `sirsoft-ecommerce.claim.exchange.filter_request_data` | filter | — | `src/Services/OrderExchangeService.php:320` |
| `sirsoft-ecommerce.claim.exchange.filter_status_change_data` | filter | — | `src/Services/OrderExchangeService.php:626` 외 1곳 |
| `sirsoft-ecommerce.claim.exchange.filter_update_request_data` | filter | — | `src/Services/OrderExchangeService.php:4346` |
| `sirsoft-ecommerce.claim.exchange.option_status_changed` | action | — | `src/Services/OrderExchangeService.php:1032` 외 2곳 |
| `sirsoft-ecommerce.claim.exchange.request_updated` | action | — | `src/Services/OrderExchangeService.php:4478` |
| `sirsoft-ecommerce.claim.exchange.requested` | action | — | `src/Services/OrderExchangeService.php:432` |
| `sirsoft-ecommerce.claim.exchange.status_changed` | action | — | `src/Services/OrderExchangeService.php:3386` |
| `sirsoft-ecommerce.claim.payment_cancelled` | action | — | `src/Services/ClaimPaymentService.php:1281` |
| `sirsoft-ecommerce.claim.preview_validation_rules` | filter | — | `src/Http/Requests/User/ClaimPreviewRequest.php:70` |
| `sirsoft-ecommerce.claim.refund.before_complete` | action | — | `src/Services/OrderRefundRequestService.php:1272` |
| `sirsoft-ecommerce.claim.refund.before_option_status_change` | action | — | `src/Services/OrderRefundRequestService.php:2470` |
| `sirsoft-ecommerce.claim.refund.before_request` | action | — | `src/Services/OrderRefundRequestService.php:353` |
| `sirsoft-ecommerce.claim.refund.before_status_change` | action | — | `src/Services/OrderRefundRequestService.php:2300` 외 1곳 |
| `sirsoft-ecommerce.claim.refund.before_update_request` | action | — | `src/Services/OrderRefundRequestService.php:1010` |
| `sirsoft-ecommerce.claim.refund.before_withdraw` | action | — | `src/Services/OrderRefundRequestService.php:980` |
| `sirsoft-ecommerce.claim.refund.completed` | action | — | `src/Services/OrderRefundRequestService.php:1313` |
| `sirsoft-ecommerce.claim.refund.filter_request_data` | filter | — | `src/Services/OrderRefundRequestService.php:356` |
| `sirsoft-ecommerce.claim.refund.filter_status_change_data` | filter | — | `src/Services/OrderRefundRequestService.php:2303` 외 1곳 |
| `sirsoft-ecommerce.claim.refund.filter_update_request_data` | filter | — | `src/Services/OrderRefundRequestService.php:1013` |
| `sirsoft-ecommerce.claim.refund.option_status_changed` | action | — | `src/Services/OrderRefundRequestService.php:1297` 외 3곳 |
| `sirsoft-ecommerce.claim.refund.request_updated` | action | — | `src/Services/OrderRefundRequestService.php:1059` |
| `sirsoft-ecommerce.claim.refund.requested` | action | — | `src/Services/OrderExchangeService.php:4073` 외 2곳 |
| `sirsoft-ecommerce.claim.refund.status_changed` | action | — | `src/Services/OrderRefundRequestService.php:1306` 외 2곳 |
| `sirsoft-ecommerce.claim.return.after_tracking_deliver` | action | — | `src/Services/OrderReturnService.php:1130` |
| `sirsoft-ecommerce.claim.return.before_complete` | action | — | `src/Services/OrderReturnService.php:1550` |
| `sirsoft-ecommerce.claim.return.before_option_status_change` | action | — | `src/Services/OrderReturnService.php:835` |
| `sirsoft-ecommerce.claim.return.before_request` | action | — | `src/Services/OrderReturnService.php:340` |
| `sirsoft-ecommerce.claim.return.before_status_change` | action | — | `src/Services/OrderReturnService.php:617` 외 1곳 |
| `sirsoft-ecommerce.claim.return.before_update_request` | action | — | `src/Services/OrderReturnService.php:3268` |
| `sirsoft-ecommerce.claim.return.before_withdraw` | action | — | `src/Services/OrderReturnService.php:519` |
| `sirsoft-ecommerce.claim.return.filter_complete_options` | filter | — | `src/Services/OrderReturnService.php:1552` |
| `sirsoft-ecommerce.claim.return.filter_request_data` | filter | — | `src/Services/OrderReturnService.php:343` |
| `sirsoft-ecommerce.claim.return.filter_status_change_data` | filter | — | `src/Services/OrderReturnService.php:620` 외 1곳 |
| `sirsoft-ecommerce.claim.return.filter_update_request_data` | filter | — | `src/Services/OrderReturnService.php:3271` |
| `sirsoft-ecommerce.claim.return.option_status_changed` | action | — | `src/Services/OrderReturnService.php:985` 외 2곳 |
| `sirsoft-ecommerce.claim.return.request_updated` | action | — | `src/Services/OrderReturnService.php:3376` |
| `sirsoft-ecommerce.claim.return.requested` | action | — | `src/Services/OrderReturnService.php:425` |
| `sirsoft-ecommerce.claim.return.status_changed` | action | — | `src/Services/OrderReturnService.php:2568` |
| `sirsoft-ecommerce.claim.update_validation_rules` | filter | — | `src/Http/Requests/User/UpdateClaimRequest.php:117` |
| `sirsoft-ecommerce.claim_payment.approve` | filter | — | `src/Services/ClaimPaymentService.php:434` |
| `sirsoft-ecommerce.claim_payment.refund` | filter | — | `src/Services/ClaimPaymentService.php:1469` |
| `sirsoft-ecommerce.claim_payment.void_approval` | filter | — | `src/Services/ClaimPaymentService.php:546` |
| `sirsoft-ecommerce.claim_reason.after_create` | action | — | `src/Services/ClaimReasonService.php:184` 외 1곳 |
| `sirsoft-ecommerce.claim_reason.after_delete` | action | — | `src/Services/ClaimReasonService.php:382` 외 1곳 |
| `sirsoft-ecommerce.claim_reason.after_list` | action | — | `src/Services/ClaimReasonService.php:93` |
| `sirsoft-ecommerce.claim_reason.after_show` | action | — | `src/Services/ClaimReasonService.php:112` |
| `sirsoft-ecommerce.claim_reason.after_toggle_status` | action | — | `src/Services/ClaimReasonService.php:274` |
| `sirsoft-ecommerce.claim_reason.after_update` | action | — | `src/Services/ClaimReasonService.php:245` 외 1곳 |
| `sirsoft-ecommerce.claim_reason.before_create` | action | — | `src/Services/ClaimReasonService.php:171` 외 1곳 |
| `sirsoft-ecommerce.claim_reason.before_delete` | action | — | `src/Services/ClaimReasonService.php:380` 외 1곳 |
| `sirsoft-ecommerce.claim_reason.before_list` | action | — | `src/Services/ClaimReasonService.php:85` |
| `sirsoft-ecommerce.claim_reason.before_show` | action | — | `src/Services/ClaimReasonService.php:106` |
| `sirsoft-ecommerce.claim_reason.before_toggle_status` | action | — | `src/Services/ClaimReasonService.php:266` |
| `sirsoft-ecommerce.claim_reason.before_update` | action | — | `src/Services/ClaimReasonService.php:206` 외 1곳 |
| `sirsoft-ecommerce.claim_reason.filter_create_data` | filter | — | `src/Services/ClaimReasonService.php:173` 외 1곳 |
| `sirsoft-ecommerce.claim_reason.filter_list_query` | filter | — | `src/Services/ClaimReasonService.php:87` |
| `sirsoft-ecommerce.claim_reason.filter_list_result` | filter | — | `src/Services/ClaimReasonService.php:91` |
| `sirsoft-ecommerce.claim_reason.filter_show_result` | filter | — | `src/Services/ClaimReasonService.php:111` |
| `sirsoft-ecommerce.claim_reason.filter_update_data` | filter | — | `src/Services/ClaimReasonService.php:208` 외 1곳 |
| `sirsoft-ecommerce.coupon.after_auto_issue` | action | 쿠폰 자동발급 후 (커밋 뒤) | `src/Services/CouponAutoIssueService.php:121` |
| `sirsoft-ecommerce.coupon.after_auto_issue_revoke` | action | 첫구매 쿠폰 회수 후 (원천 주문 전체 취소·반품) | `src/Services/CouponAutoIssueService.php:228` |
| `sirsoft-ecommerce.coupon.after_bulk_status` | action | — | `src/Services/CouponService.php:369` |
| `sirsoft-ecommerce.coupon.after_create` | action | — | `src/Services/CouponService.php:188` |
| `sirsoft-ecommerce.coupon.after_delete` | action | — | `src/Services/CouponService.php:322` |
| `sirsoft-ecommerce.coupon.after_direct_issue` | action | 관리자 직접발급 1건 후 (회원별 트랜잭션 안) | `src/Services/CouponService.php:421` |
| `sirsoft-ecommerce.coupon.after_direct_issue_batch` | action | — | `src/Services/CouponService.php:438` |
| `sirsoft-ecommerce.coupon.after_issue_cancel` | action | — | `src/Services/CouponService.php:518` |
| `sirsoft-ecommerce.coupon.after_issues_list` | action | — | `src/Services/CouponService.php:547` |
| `sirsoft-ecommerce.coupon.after_list` | action | — | `src/Services/CouponService.php:99` |
| `sirsoft-ecommerce.coupon.after_reclaim` | action | 취소된 주문·상품을 되살리면서 쿠폰을 다시 그 주문의 「사용됨」으로 회수한 뒤 (쿠폰 복원 coupon.restore 의 반대 방향, 1.4.2) | `src/Services/OrderReactivationService.php:213` |
| `sirsoft-ecommerce.coupon.after_show` | action | — | `src/Services/CouponService.php:131` |
| `sirsoft-ecommerce.coupon.after_update` | action | — | `src/Services/CouponService.php:278` |
| `sirsoft-ecommerce.coupon.before_bulk_status` | action | — | `src/Services/CouponService.php:359` |
| `sirsoft-ecommerce.coupon.before_create` | action | — | `src/Services/CouponService.php:146` |
| `sirsoft-ecommerce.coupon.before_delete` | action | — | `src/Services/CouponService.php:300` |
| `sirsoft-ecommerce.coupon.before_direct_issue` | action | — | `src/Services/CouponService.php:396` |
| `sirsoft-ecommerce.coupon.before_issue_cancel` | action | — | `src/Services/CouponService.php:502` |
| `sirsoft-ecommerce.coupon.before_issues_list` | action | — | `src/Services/CouponService.php:542` |
| `sirsoft-ecommerce.coupon.before_list` | action | — | `src/Services/CouponService.php:88` |
| `sirsoft-ecommerce.coupon.before_show` | action | — | `src/Services/CouponService.php:113` |
| `sirsoft-ecommerce.coupon.before_update` | action | — | `src/Services/CouponService.php:237` |
| `sirsoft-ecommerce.coupon.create_validation_rules` | filter | — | `src/Http/Requests/Admin/StoreCouponRequest.php:166` |
| `sirsoft-ecommerce.coupon.filter_auto_apply_candidates` | filter | — | `src/Services/AutoCouponResolver.php:105` |
| `sirsoft-ecommerce.coupon.filter_auto_issue_eligible` | filter | 자동발급 직전 대상 판정 (true 가 아니면 발급하지 않음) | `src/Services/CouponAutoIssueService.php:81` |
| `sirsoft-ecommerce.coupon.filter_best_candidates` | filter | — | `src/Services/BestCouponSelector.php:61` |
| `sirsoft-ecommerce.coupon.filter_create_data` | filter | — | `src/Services/CouponService.php:149` |
| `sirsoft-ecommerce.coupon.filter_list_query` | filter | — | `src/Services/CouponService.php:91` |
| `sirsoft-ecommerce.coupon.filter_list_result` | filter | — | `src/Services/CouponService.php:96` |
| `sirsoft-ecommerce.coupon.filter_show_result` | filter | — | `src/Services/CouponService.php:128` |
| `sirsoft-ecommerce.coupon.filter_update_data` | filter | — | `src/Services/CouponService.php:243` |
| `sirsoft-ecommerce.coupon.issues_list_validation_rules` | filter | — | `src/Http/Requests/Admin/CouponIssuesListRequest.php:37` |
| `sirsoft-ecommerce.coupon.notify_expiring` | action | 쿠폰 만료 임박 알림 발송 (회원별 1회) | `src/Console/Commands/NotifyExpiringCouponsCommand.php:107` |
| `sirsoft-ecommerce.coupon.notify_issued.{쿠폰ID}` | action | 쿠폰 발급 알림 발송 (쿠폰마다 따로 있는 훅 — 알림 종류 coupon_issued.{쿠폰ID} 가 구독) | 선언 (호출 위치 미확인) |
| `sirsoft-ecommerce.coupon.public_zone_validation_rules` | filter | — | `src/Http/Requests/Public/PublicCouponZoneRequest.php:37` |
| `sirsoft-ecommerce.coupon.restore` | action | — | `src/Services/OrderProcessingService.php:2585` 외 2곳 |
| `sirsoft-ecommerce.coupon.update_validation_rules` | filter | — | `src/Http/Requests/Admin/UpdateCouponRequest.php:168` |
| `sirsoft-ecommerce.coupon.use` | action | — | `src/Services/OrderProcessingService.php:321` 외 1곳 |
| `sirsoft-ecommerce.coupon.user_available_validation_rules` | filter | — | `src/Http/Requests/User/UserCouponAvailableRequest.php:35` |
| `sirsoft-ecommerce.coupon.user_downloadable_validation_rules` | filter | — | `src/Http/Requests/User/UserCouponDownloadableRequest.php:34` |
| `sirsoft-ecommerce.coupon.user_list_validation_rules` | filter | — | `src/Http/Requests/User/UserCouponListRequest.php:35` |
| `sirsoft-ecommerce.currency.after_apply_rates` | action | 환율 적용 후 | `src/Services/EcommerceSettingsService.php:1408` |
| `sirsoft-ecommerce.currency.registered_rate_providers` | filter | 환율 제공자 목록 | `src/Services/EcommerceSettingsService.php:1339` |
| `sirsoft-ecommerce.exchange.store_validation_rules` | filter | — | `src/Http/Requests/User/StoreExchangeRequest.php:106` |
| `sirsoft-ecommerce.exhibition-image.after_delete` | action | — | `src/Services/ExhibitionImageService.php:127` |
| `sirsoft-ecommerce.exhibition-image.after_upload` | action | — | `src/Services/ExhibitionImageService.php:107` |
| `sirsoft-ecommerce.exhibition-image.before_delete` | action | — | `src/Services/ExhibitionImageService.php:125` |
| `sirsoft-ecommerce.exhibition-image.before_upload` | action | — | `src/Services/ExhibitionImageService.php:61` |
| `sirsoft-ecommerce.exhibition-image.filter_upload_file` | filter | — | `src/Services/ExhibitionImageService.php:62` |
| `sirsoft-ecommerce.exhibition-image.upload_validation_rules` | filter | — | `src/Http/Requests/Admin/UploadExhibitionImageRequest.php:44` |
| `sirsoft-ecommerce.exhibition.after_bulk_delete` | action | — | `src/Services/ExhibitionService.php:254` |
| `sirsoft-ecommerce.exhibition.after_bulk_update` | action | — | `src/Services/ExhibitionService.php:225` |
| `sirsoft-ecommerce.exhibition.after_create` | action | — | `src/Services/ExhibitionService.php:144` |
| `sirsoft-ecommerce.exhibition.after_delete` | action | — | `src/Services/ExhibitionService.php:201` |
| `sirsoft-ecommerce.exhibition.after_list` | action | — | `src/Services/ExhibitionService.php:90` |
| `sirsoft-ecommerce.exhibition.after_public_list` | action | — | `src/Services/ExhibitionService.php:320` |
| `sirsoft-ecommerce.exhibition.after_update` | action | — | `src/Services/ExhibitionService.php:180` |
| `sirsoft-ecommerce.exhibition.before_bulk_delete` | action | — | `src/Services/ExhibitionService.php:244` |
| `sirsoft-ecommerce.exhibition.before_bulk_update` | action | — | `src/Services/ExhibitionService.php:218` |
| `sirsoft-ecommerce.exhibition.before_create` | action | — | `src/Services/ExhibitionService.php:126` |
| `sirsoft-ecommerce.exhibition.before_delete` | action | — | `src/Services/ExhibitionService.php:195` |
| `sirsoft-ecommerce.exhibition.before_list` | action | — | `src/Services/ExhibitionService.php:85` |
| `sirsoft-ecommerce.exhibition.before_public_list` | action | — | `src/Services/ExhibitionService.php:309` |
| `sirsoft-ecommerce.exhibition.before_update` | action | — | `src/Services/ExhibitionService.php:160` |
| `sirsoft-ecommerce.exhibition.bulk_delete_validation_rules` | filter | — | `src/Http/Requests/Admin/BulkDeleteExhibitionsRequest.php:42` |
| `sirsoft-ecommerce.exhibition.bulk_visibility_validation_rules` | filter | — | `src/Http/Requests/Admin/BulkUpdateExhibitionVisibilityRequest.php:43` |
| `sirsoft-ecommerce.exhibition.filter_create_data` | filter | — | `src/Services/ExhibitionService.php:127` |
| `sirsoft-ecommerce.exhibition.filter_public_list_result` | filter | — | `src/Services/ExhibitionService.php:319` |
| `sirsoft-ecommerce.exhibition.filter_update_data` | filter | — | `src/Services/ExhibitionService.php:162` |
| `sirsoft-ecommerce.exhibition.list_validation_rules` | filter | — | `src/Http/Requests/Admin/ExhibitionListRequest.php:51` |
| `sirsoft-ecommerce.exhibition.public_list_validation_rules` | filter | — | `src/Http/Requests/Public/PublicExhibitionListRequest.php:36` |
| `sirsoft-ecommerce.exhibition.public_show_validation_rules` | filter | — | `src/Http/Requests/Public/PublicExhibitionShowRequest.php:36` |
| `sirsoft-ecommerce.exhibition.section_products_validation_rules` | filter | — | `src/Http/Requests/Public/PublicExhibitionSectionProductsRequest.php:35` |
| `sirsoft-ecommerce.exhibition.store_validation_rules` | filter | — | `src/Http/Requests/Admin/StoreExhibitionRequest.php:166` |
| `sirsoft-ecommerce.exhibition.update_validation_rules` | filter | — | `src/Http/Requests/Admin/StoreExhibitionRequest.php:169` |
| `sirsoft-ecommerce.exhibition_category.after_create` | action | — | `src/Services/ExhibitionCategoryService.php:66` |
| `sirsoft-ecommerce.exhibition_category.after_delete` | action | — | `src/Services/ExhibitionCategoryService.php:113` |
| `sirsoft-ecommerce.exhibition_category.after_reorder` | action | — | `src/Services/ExhibitionCategoryService.php:128` |
| `sirsoft-ecommerce.exhibition_category.after_update` | action | — | `src/Services/ExhibitionCategoryService.php:92` |
| `sirsoft-ecommerce.exhibition_category.before_create` | action | — | `src/Services/ExhibitionCategoryService.php:61` |
| `sirsoft-ecommerce.exhibition_category.before_delete` | action | — | `src/Services/ExhibitionCategoryService.php:105` |
| `sirsoft-ecommerce.exhibition_category.before_reorder` | action | — | `src/Services/ExhibitionCategoryService.php:124` |
| `sirsoft-ecommerce.exhibition_category.before_update` | action | — | `src/Services/ExhibitionCategoryService.php:80` |
| `sirsoft-ecommerce.exhibition_category.filter_create_data` | filter | — | `src/Services/ExhibitionCategoryService.php:62` |
| `sirsoft-ecommerce.exhibition_category.filter_update_data` | filter | — | `src/Services/ExhibitionCategoryService.php:82` |
| `sirsoft-ecommerce.exhibition_category.reorder_validation_rules` | filter | — | `src/Http/Requests/Admin/ReorderExhibitionCategoriesRequest.php:37` |
| `sirsoft-ecommerce.exhibition_category.validation_rules` | filter | — | `src/Http/Requests/Admin/StoreExhibitionCategoryRequest.php:37` |
| `sirsoft-ecommerce.exhibition_discount.after_` | action | — | `src/Services/ExhibitionDiscountService.php:118` |
| `sirsoft-ecommerce.exhibition_discount.after_save` | action | — | `src/Services/ExhibitionDiscountService.php:63` |
| `sirsoft-ecommerce.export.after_complete` | action | 내보내기 파일 생성 완료 후 (완료 알림 발송) | `src/Services/ExportService.php:720` |
| `sirsoft-ecommerce.export.after_delete` | action | 내보내기 작업 삭제 후 | `src/Services/ExportService.php:1094` |
| `sirsoft-ecommerce.export.after_download` | action | 내보내기 파일 다운로드 후 | `src/Services/ExportService.php:1066` |
| `sirsoft-ecommerce.export.after_expire` | action | 보관 기간 만료로 파일 삭제 후 | `src/Services/ExportService.php:1198` |
| `sirsoft-ecommerce.export.after_fail` | action | 내보내기 파일 생성 실패 후 (실패 알림 발송) | `src/Services/ExportService.php:762` |
| `sirsoft-ecommerce.export.after_request` | action | 내보내기 요청 접수 후 | `src/Services/ExportService.php:457` |
| `sirsoft-ecommerce.export.after_retry` | action | 실패 작업 다시 요청 후 | `src/Services/ExportService.php:1170` |
| `sirsoft-ecommerce.export.after_start` | action | 내보내기 파일 생성 시작 후 | `src/Services/ExportService.php:618` |
| `sirsoft-ecommerce.export.after_view_downloads` | action | 다운로드 이력 조회 후 | `src/Services/ExportService.php:1018` |
| `sirsoft-ecommerce.export.before_request` | action | 내보내기 요청 저장 전 | `src/Services/ExportService.php:393` |
| `sirsoft-ecommerce.export.bulk_delete_validation_rules` | filter | 선택 삭제 검증 규칙 | `src/Http/Requests/Admin/ExportBulkDeleteRequest.php:38` |
| `sirsoft-ecommerce.export.catalog_validation_rules` | filter | 창 카탈로그 검증 규칙 | `src/Http/Requests/Admin/ExportCatalogRequest.php:50` |
| `sirsoft-ecommerce.export.declarations` | filter | 모델 내보내기 선언 추가·교체 | `src/Exports/Declarations/ModelDeclarationRegistry.php:62` |
| `sirsoft-ecommerce.export.destroy_validation_rules` | filter | 삭제 검증 규칙 | `src/Http/Requests/Admin/DestroyExportRequest.php:33` |
| `sirsoft-ecommerce.export.download_by_token_validation_rules` | filter | 일회용 다운로드 주소 검증 규칙 | `src/Http/Requests/DownloadByTokenRequest.php:43` |
| `sirsoft-ecommerce.export.download_validation_rules` | filter | 파일 다운로드 검증 규칙 | `src/Http/Requests/Admin/DownloadExportRequest.php:33` |
| `sirsoft-ecommerce.export.downloads_validation_rules` | filter | 다운로드 이력 검증 규칙 | `src/Http/Requests/Admin/ExportDownloadHistoryRequest.php:33` |
| `sirsoft-ecommerce.export.filter_request_data` | filter | 요청 본문 가공(저장 전) | `src/Services/ExportService.php:394` |
| `sirsoft-ecommerce.export.filter_row` | filter | 파일 한 행의 셀 가공 | `src/Services/ExportService.php:663` |
| `sirsoft-ecommerce.export.list_validation_rules` | filter | 관리 목록 검증 규칙 | `src/Http/Requests/Admin/ExportListRequest.php:69` |
| `sirsoft-ecommerce.export.member_grades.fields` | filter | — | `src/Exports/Types/MemberGradeExportType.php:132` |
| `sirsoft-ecommerce.export.mileage.fields` | filter | 마일리지 내역 내보내기 필드 추가 | `src/Exports/Types/MileageExportType.php:125` |
| `sirsoft-ecommerce.export.orders.fields` | filter | 주문내역 내보내기 필드 추가 | `src/Exports/Types/OrderExportType.php:180` |
| `sirsoft-ecommerce.export.personal_payments.fields` | filter | — | `src/Exports/Types/PersonalPaymentExportType.php:138` |
| `sirsoft-ecommerce.export.products.fields` | filter | 상품내역 내보내기 필드 추가 | `src/Exports/Types/ProductExportType.php:158` |
| `sirsoft-ecommerce.export.registered_formats` | filter | 파일 형식 추가 (예: XLSX 플러그인) | `src/Exports/ExportFormatRegistry.php:38` |
| `sirsoft-ecommerce.export.registered_types` | filter | 내보내기 유형 추가 | `src/Exports/ExportTypeRegistry.php:46` |
| `sirsoft-ecommerce.export.request_denied` | action | 내보내기 요청 거부 | `src/Http/Controllers/Admin/ExportController.php:110` 외 1곳 |
| `sirsoft-ecommerce.export.request_validation_rules` | filter | 내보내기 요청·예상 건수 검증 규칙 | `src/Http/Requests/Admin/StoreExportRequest.php:145` |
| `sirsoft-ecommerce.export.retry_validation_rules` | filter | 다시 요청 검증 규칙 | `src/Http/Requests/Admin/RetryExportRequest.php:38` |
| `sirsoft-ecommerce.export.show_validation_rules` | filter | 작업 상세 검증 규칙 | `src/Http/Requests/Admin/ShowExportRequest.php:33` |
| `sirsoft-ecommerce.extra_fee_template.after_bulk_create` | action | — | `src/Services/ExtraFeeTemplateService.php:301` |
| `sirsoft-ecommerce.extra_fee_template.after_bulk_delete` | action | — | `src/Services/ExtraFeeTemplateService.php:227` |
| `sirsoft-ecommerce.extra_fee_template.after_bulk_toggle_active` | action | — | `src/Services/ExtraFeeTemplateService.php:255` |
| `sirsoft-ecommerce.extra_fee_template.after_create` | action | — | `src/Services/ExtraFeeTemplateService.php:127` |
| `sirsoft-ecommerce.extra_fee_template.after_delete` | action | — | `src/Services/ExtraFeeTemplateService.php:179` |
| `sirsoft-ecommerce.extra_fee_template.after_read` | action | — | `src/Services/ExtraFeeTemplateService.php:89` |
| `sirsoft-ecommerce.extra_fee_template.after_toggle_active` | action | — | `src/Services/ExtraFeeTemplateService.php:200` |
| `sirsoft-ecommerce.extra_fee_template.after_update` | action | — | `src/Services/ExtraFeeTemplateService.php:158` |
| `sirsoft-ecommerce.extra_fee_template.before_bulk_create` | action | — | `src/Services/ExtraFeeTemplateService.php:289` |
| `sirsoft-ecommerce.extra_fee_template.before_bulk_delete` | action | — | `src/Services/ExtraFeeTemplateService.php:222` |
| `sirsoft-ecommerce.extra_fee_template.before_bulk_toggle_active` | action | — | `src/Services/ExtraFeeTemplateService.php:250` |
| `sirsoft-ecommerce.extra_fee_template.before_create` | action | — | `src/Services/ExtraFeeTemplateService.php:115` |
| `sirsoft-ecommerce.extra_fee_template.before_delete` | action | — | `src/Services/ExtraFeeTemplateService.php:174` |
| `sirsoft-ecommerce.extra_fee_template.before_toggle_active` | action | — | `src/Services/ExtraFeeTemplateService.php:195` |
| `sirsoft-ecommerce.extra_fee_template.before_update` | action | — | `src/Services/ExtraFeeTemplateService.php:144` |
| `sirsoft-ecommerce.extra_fee_template.filter_bulk_create_data` | filter | — | `src/Services/ExtraFeeTemplateService.php:292` |
| `sirsoft-ecommerce.extra_fee_template.filter_create_data` | filter | — | `src/Services/ExtraFeeTemplateService.php:118` |
| `sirsoft-ecommerce.extra_fee_template.filter_list_params` | filter | — | `src/Services/ExtraFeeTemplateService.php:39` |
| `sirsoft-ecommerce.extra_fee_template.filter_update_data` | filter | — | `src/Services/ExtraFeeTemplateService.php:150` |
| `sirsoft-ecommerce.guest_order.shipping_address_validation_rules` | filter | — | `src/Http/Requests/Public/GuestUpdateShippingAddressRequest.php:63` |
| `sirsoft-ecommerce.guest_order.verify_validation_rules` | filter | — | `src/Http/Requests/Public/VerifyGuestOrderRequest.php:40` |
| `sirsoft-ecommerce.inquiry.count_replies` | filter | — | `src/Listeners/ProductInquiryBoardListener.php:142` 외 1곳 |
| `sirsoft-ecommerce.inquiry.create` | filter | — | `src/Services/ProductInquiryService.php:294` 외 1곳 |
| `sirsoft-ecommerce.inquiry.delete` | filter | — | `src/Services/ProductInquiryService.php:497` 외 2곳 |
| `sirsoft-ecommerce.inquiry.delete_reply` | filter | — | `src/Services/ProductInquiryService.php:579` |
| `sirsoft-ecommerce.inquiry.ensure_board` | filter | — | `src/Services/InquiryBoardProvisioner.php:68` 외 1곳 |
| `sirsoft-ecommerce.inquiry.get_by_ids` | filter | — | `src/Services/ProductInquiryService.php:216` 외 1곳 |
| `sirsoft-ecommerce.inquiry.get_settings` | filter | — | `src/Listeners/ProductInquiryBoardListener.php:386` 외 3곳 |
| `sirsoft-ecommerce.inquiry.purge_sample_posts` | filter | — | `database/seeders/Sample/Concerns/PurgesProductInquiries.php:39` |
| `sirsoft-ecommerce.inquiry.seed_sample_post` | filter | — | `database/seeders/Sample/ProductInquirySeeder.php:237` |
| `sirsoft-ecommerce.inquiry.store_validation_messages` | filter | — | `src/Http/Requests/Public/StoreInquiryRequest.php:77` |
| `sirsoft-ecommerce.inquiry.store_validation_rules` | filter | — | `src/Http/Requests/Public/StoreInquiryRequest.php:61` |
| `sirsoft-ecommerce.inquiry.sync_secret` | filter | — | `src/Listeners/ProductInquiryBoardListener.php:253` |
| `sirsoft-ecommerce.inquiry.update` | filter | — | `src/Services/ProductInquiryService.php:455` |
| `sirsoft-ecommerce.inquiry.update_reply` | filter | — | `src/Services/ProductInquiryService.php:538` |
| `sirsoft-ecommerce.inquiry.update_validation_rules` | filter | — | `src/Http/Requests/User/UpdateInquiryRequest.php:40` |
| `sirsoft-ecommerce.label.after_create` | action | — | `src/Services/ProductLabelService.php:134` |
| `sirsoft-ecommerce.label.after_delete` | action | — | `src/Services/ProductLabelService.php:283` |
| `sirsoft-ecommerce.label.after_list` | action | — | `src/Services/ProductLabelService.php:47` |
| `sirsoft-ecommerce.label.after_reorder` | action | — | `src/Services/ProductLabelService.php:228` |
| `sirsoft-ecommerce.label.after_show` | action | — | `src/Services/ProductLabelService.php:70` |
| `sirsoft-ecommerce.label.after_toggle_status` | action | — | `src/Services/ProductLabelService.php:209` |
| `sirsoft-ecommerce.label.after_update` | action | — | `src/Services/ProductLabelService.php:178` |
| `sirsoft-ecommerce.label.before_create` | action | — | `src/Services/ProductLabelService.php:116` |
| `sirsoft-ecommerce.label.before_delete` | action | — | `src/Services/ProductLabelService.php:276` |
| `sirsoft-ecommerce.label.before_list` | action | — | `src/Services/ProductLabelService.php:36` |
| `sirsoft-ecommerce.label.before_reorder` | action | — | `src/Services/ProductLabelService.php:224` |
| `sirsoft-ecommerce.label.before_show` | action | — | `src/Services/ProductLabelService.php:61` |
| `sirsoft-ecommerce.label.before_toggle_status` | action | — | `src/Services/ProductLabelService.php:200` |
| `sirsoft-ecommerce.label.before_update` | action | — | `src/Services/ProductLabelService.php:157` |
| `sirsoft-ecommerce.label.filter_create_data` | filter | — | `src/Services/ProductLabelService.php:119` |
| `sirsoft-ecommerce.label.filter_list_query` | filter | — | `src/Services/ProductLabelService.php:39` |
| `sirsoft-ecommerce.label.filter_list_result` | filter | — | `src/Services/ProductLabelService.php:44` |
| `sirsoft-ecommerce.label.filter_public_list_result` | filter | — | `src/Services/ProductLabelService.php:93` |
| `sirsoft-ecommerce.label.filter_show_result` | filter | — | `src/Services/ProductLabelService.php:67` |
| `sirsoft-ecommerce.label.filter_update_data` | filter | — | `src/Services/ProductLabelService.php:163` |
| `sirsoft-ecommerce.label.reorder_validation_rules` | filter | — | `src/Http/Requests/Admin/ReorderProductLabelsRequest.php:37` |
| `sirsoft-ecommerce.member_grade.after_change` | action | — | `src/Services/MemberGrade/MemberGradeEvaluator.php:404` |
| `sirsoft-ecommerce.member_grade.after_create` | action | — | `src/Services/MemberGrade/MemberGradeAdminService.php:198` |
| `sirsoft-ecommerce.member_grade.after_delete` | action | — | `src/Services/MemberGrade/MemberGradeAdminService.php:317` |
| `sirsoft-ecommerce.member_grade.after_pending` | action | — | `src/Services/MemberGrade/MemberGradeEvaluator.php:330` |
| `sirsoft-ecommerce.member_grade.after_reorder` | action | — | `src/Services/MemberGrade/MemberGradeAdminService.php:260` |
| `sirsoft-ecommerce.member_grade.after_update` | action | — | `src/Services/MemberGrade/MemberGradeAdminService.php:240` |
| `sirsoft-ecommerce.member_grade.before_change` | action | — | `src/Services/MemberGrade/MemberGradeEvaluator.php:376` |
| `sirsoft-ecommerce.member_grade.before_create` | action | — | `src/Services/MemberGrade/MemberGradeAdminService.php:180` |
| `sirsoft-ecommerce.member_grade.before_delete` | action | — | `src/Services/MemberGrade/MemberGradeAdminService.php:287` |
| `sirsoft-ecommerce.member_grade.before_update` | action | — | `src/Services/MemberGrade/MemberGradeAdminService.php:220` |
| `sirsoft-ecommerce.member_grade.demotion_notice` | action | — | `src/Console/Commands/NotifyGradeDemotionCommand.php:102` |
| `sirsoft-ecommerce.member_grade.export_list_validation_rules` | filter | — | `src/Http/Requests/Admin/MemberGradeExportListRequest.php:30` |
| `sirsoft-ecommerce.member_grade.filter_create_data` | filter | — | `src/Services/MemberGrade/MemberGradeAdminService.php:181` |
| `sirsoft-ecommerce.member_grade.filter_update_data` | filter | — | `src/Services/MemberGrade/MemberGradeAdminService.php:221` |
| `sirsoft-ecommerce.member_grade.list_validation_rules` | filter | — | `src/Http/Requests/Admin/StoreMemberGradeRequest.php:121` |
| `sirsoft-ecommerce.member_grade.resolve` | filter | — | `src/Services/MemberGradeService.php:120` |
| `sirsoft-ecommerce.member_grade.resolve_target` | filter | — | `src/Services/MemberGrade/MemberGradeEvaluator.php:136` |
| `sirsoft-ecommerce.mileage.after_admin_deduct` | action | 관리자 마일리지 차감 후 | `src/Services/UserMileageService.php:1155` |
| `sirsoft-ecommerce.mileage.after_balance_change` | action | 마일리지 잔액이 바뀐 거래 1건마다 (적립·사용·복원·소멸·차감·관리자 조정 전부, 커밋 뒤) — 장부 연동용, 알림 없음 | `src/Services/UserMileageService.php:1265` |
| `sirsoft-ecommerce.mileage.after_earn` | action | 마일리지 적립 확정 후 (구매·관리자 지급·가입, 탈퇴 소멸 경로 제외) | `src/Services/UserMileageService.php:1201` |
| `sirsoft-ecommerce.mileage.after_expire` | action | 마일리지 유효기간 소멸 후 (적립 묶음 1건마다, 탈퇴·회원 삭제 몰수 제외) — 고객 알림 mileage_expired | `src/Services/UserMileageService.php:1337` |
| `sirsoft-ecommerce.mileage.after_restore` | action | 마일리지 복원 후 (취소·환불 복원, 환불의 마일리지 지급, 결제 실패 복원, 클레임 추가결제 환급) — 고객 알림 mileage_restored | `src/Services/UserMileageService.php:1296` |
| `sirsoft-ecommerce.mileage.earn` | action | — | `src/Services/OrderProcessingService.php:462` 외 1곳 |
| `sirsoft-ecommerce.mileage.max_usable_validation_rules` | filter | — | `src/Http/Requests/User/UserMileageMaxUsableRequest.php:36` |
| `sirsoft-ecommerce.mileage.notify_expiring` | action | — | `src/Console/Commands/NotifyExpiringMileageCommand.php:102` |
| `sirsoft-ecommerce.mileage.refund_credit` | action | — | `src/Services/RefundExecutionService.php:920` |
| `sirsoft-ecommerce.mileage.restore` | action | — | `src/Services/RefundExecutionService.php:871` |
| `sirsoft-ecommerce.mileage.use` | action | — | `src/Services/OrderProcessingService.php:3203` 외 1곳 |
| `sirsoft-ecommerce.option.after_bulk_update` | action | — | `src/Services/ProductOptionService.php:391` |
| `sirsoft-ecommerce.option.before_bulk_update` | action | — | `src/Services/ProductOptionService.php:275` |
| `sirsoft-ecommerce.option.bulk_update_validation_rules` | filter | — | `src/Http/Requests/Admin/BulkUpdateOptionsRequest.php:73` |
| `sirsoft-ecommerce.option.filter_bulk_update_data` | filter | — | `src/Services/ProductOptionService.php:278` |
| `sirsoft-ecommerce.order-option.after_confirm` | action | — | `src/Services/OrderOptionService.php:413` 외 1곳 |
| `sirsoft-ecommerce.order-option.before_confirm` | action | — | `src/Services/PurchaseConfirmationService.php:60` |
| `sirsoft-ecommerce.order.after_admin_notify` | action | — | `src/Services/OrderProcessingService.php:364` 외 2곳 |
| `sirsoft-ecommerce.order.after_anonymize` | action | — | `src/Services/OrderPrivacyRetentionService.php:149` |
| `sirsoft-ecommerce.order.after_auto_confirm` | action | — | `src/Services/AutoPurchaseConfirmationService.php:170` |
| `sirsoft-ecommerce.order.after_bulk_shipping_update` | action | — | `src/Services/OrderService.php:957` 외 1곳 |
| `sirsoft-ecommerce.order.after_bulk_status_update` | action | — | `src/Services/OrderService.php:954` 외 1곳 |
| `sirsoft-ecommerce.order.after_bulk_update` | action | — | `src/Services/OrderService.php:950` |
| `sirsoft-ecommerce.order.after_cancel` | action | 주문 전체 취소 확정 후 | 선언 (호출 위치 미확인) |
| `sirsoft-ecommerce.order.after_confirm` | action | — | `src/Services/OrderProcessingService.php:470` 외 1곳 |
| `sirsoft-ecommerce.order.after_create` | action | — | `src/Services/OrderProcessingService.php:356` |
| `sirsoft-ecommerce.order.after_delete` | action | — | `src/Services/OrderPrivacyRetentionService.php:288` 외 1곳 |
| `sirsoft-ecommerce.order.after_deposit_recorded` | action | — | `src/Services/OrderProcessingService.php:2421` |
| `sirsoft-ecommerce.order.after_manual_paid_effects` | action | — | `src/Services/OrderOptionService.php:980` 외 1곳 |
| `sirsoft-ecommerce.order.after_partial_cancel` | action | 주문 부분 취소 확정 후 | 선언 (호출 위치 미확인) |
| `sirsoft-ecommerce.order.after_payment_complete` | action | — | `src/Services/OrderProcessingService.php:469` 외 2곳 |
| `sirsoft-ecommerce.order.after_prune` | action | — | `src/Privacy/OrderRetentionHandler.php:259` |
| `sirsoft-ecommerce.order.after_purchase_confirmed` | action | — | `src/Services/AutoPurchaseConfirmationService.php:166` 외 2곳 |
| `sirsoft-ecommerce.order.after_reactivation_restored` | action | — | `src/Services/OrderOptionService.php:988` 외 1곳 |
| `sirsoft-ecommerce.order.after_read` | action | — | `src/Services/OrderService.php:338` 외 1곳 |
| `sirsoft-ecommerce.order.after_reset_guest_password` | action | — | `src/Services/OrderService.php:1559` |
| `sirsoft-ecommerce.order.after_seller_notify` | action | — | `src/Services/SellerOrderNotifier.php:57` |
| `sirsoft-ecommerce.order.after_send_email` | action | — | `src/Services/OrderService.php:1316` |
| `sirsoft-ecommerce.order.after_status_change` | action | — | `src/Services/OrderCancellationService.php:802` 외 8곳 |
| `sirsoft-ecommerce.order.after_status_sync` | action | — | `src/Services/OrderOptionService.php:1564` 외 1곳 |
| `sirsoft-ecommerce.order.after_update` | action | — | `src/Services/OrderService.php:563` |
| `sirsoft-ecommerce.order.after_update_extra_fields` | action | — | `src/Services/OrderService.php:1514` |
| `sirsoft-ecommerce.order.after_update_shipping_address` | action | — | `src/Services/OrderService.php:574` 외 1곳 |
| `sirsoft-ecommerce.order.auto_confirm_notice` | action | — | `src/Services/AutoPurchaseConfirmationService.php:221` |
| `sirsoft-ecommerce.order.before_bulk_shipping_update` | action | — | `src/Services/OrderService.php:874` 외 1곳 |
| `sirsoft-ecommerce.order.before_bulk_status_update` | action | — | `src/Services/OrderService.php:871` 외 1곳 |
| `sirsoft-ecommerce.order.before_bulk_update` | action | — | `src/Services/OrderService.php:867` |
| `sirsoft-ecommerce.order.before_cancel` | action | — | `src/Services/OrderCancellationService.php:353` |
| `sirsoft-ecommerce.order.before_create` | action | — | `src/Services/OrderProcessingService.php:172` |
| `sirsoft-ecommerce.order.before_delete` | action | — | `src/Services/OrderService.php:631` |
| `sirsoft-ecommerce.order.before_payment_complete` | action | — | `src/Services/OrderProcessingService.php:458` 외 1곳 |
| `sirsoft-ecommerce.order.before_prune` | action | — | `src/Privacy/OrderRetentionHandler.php:235` |
| `sirsoft-ecommerce.order.before_reset_guest_password` | action | — | `src/Services/OrderService.php:1553` |
| `sirsoft-ecommerce.order.before_update` | action | — | `src/Services/OrderService.php:379` |
| `sirsoft-ecommerce.order.before_update_extra_fields` | action | — | `src/Services/OrderService.php:1508` |
| `sirsoft-ecommerce.order.before_update_shipping_address` | action | — | `src/Services/OrderService.php:1423` |
| `sirsoft-ecommerce.order.create_validation_rules` | filter | — | `src/Http/Requests/Public/CreateOrderRequest.php:192` |
| `sirsoft-ecommerce.order.deposit_after_cancel` | action | — | `src/Services/DepositAfterCancelRecorder.php:80` |
| `sirsoft-ecommerce.order.extra_fields_validation_rules` | filter | — | `src/Http/Requests/Concerns/ValidatesOrderExtraFields.php:44` |
| `sirsoft-ecommerce.order.filter_create_data` | filter | — | `src/Services/OrderProcessingService.php:825` |
| `sirsoft-ecommerce.order.filter_export_params` | filter | — | `src/Exports/Types/OrderExportType.php:292` 외 1곳 |
| `sirsoft-ecommerce.order.filter_list_params` | filter | — | `src/Services/OrderService.php:258` |
| `sirsoft-ecommerce.order.filter_payment_method_display_label` | filter | 주문 결제수단 표시 라벨 (관리자 주문 목록·주문 상세·마이페이지 주문 상세) | `src/Models/OrderPayment.php:259` |
| `sirsoft-ecommerce.order.filter_statement` | filter | — | `src/Services/OrderStatementService.php:112` |
| `sirsoft-ecommerce.order.filter_update_data` | filter | — | `src/Services/OrderService.php:385` |
| `sirsoft-ecommerce.order.list_validation_messages` | filter | — | `src/Http/Requests/Admin/OrderListRequest.php:243` |
| `sirsoft-ecommerce.order.list_validation_rules` | filter | — | `src/Http/Requests/Admin/OrderListRequest.php:151` |
| `sirsoft-ecommerce.order.payment_failed` | action | — | `src/Services/OrderProcessingService.php:2600` |
| `sirsoft-ecommerce.order.payment_retry_restored` | action | — | `src/Services/OrderProcessingService.php:3745` |
| `sirsoft-ecommerce.order.shipping_address_validation_rules` | filter | — | `src/Http/Requests/User/UpdateOrderShippingAddressRequest.php:71` |
| `sirsoft-ecommerce.order.tax_invoice_stale_after_cancel` | action | — | `src/Services/OrderCancellationService.php:584` |
| `sirsoft-ecommerce.order.update_validation_rules` | filter | — | `src/Http/Requests/Admin/UpdateOrderRequest.php:61` |
| `sirsoft-ecommerce.order_option.after_bulk_status_change` | action | — | `src/Services/OrderOptionService.php:850` |
| `sirsoft-ecommerce.order_option.after_status_change` | action | — | `src/Services/OrderOptionService.php:400` |
| `sirsoft-ecommerce.order_option.after_sync_status` | action | — | `src/Services/OrderExchangeService.php:3533` 외 3곳 |
| `sirsoft-ecommerce.order_option.before_bulk_status_change` | action | — | `src/Services/OrderOptionService.php:778` |
| `sirsoft-ecommerce.order_option.before_status_change` | action | — | `src/Services/OrderOptionService.php:178` |
| `sirsoft-ecommerce.order_shipping.tracking_updated` | action | — | `src/Services/OrderOptionService.php:673` |
| `sirsoft-ecommerce.payment.before_approve` | action | — | `src/Services/OrderService.php:884` 외 1곳 |
| `sirsoft-ecommerce.payment.before_cancel` | action | — | `src/Services/OrderCancellationService.php:998` |
| `sirsoft-ecommerce.payment.before_confirm_deposit` | action | — | `src/Services/OrderProcessingService.php:2299` |
| `sirsoft-ecommerce.payment.close_vbank` | filter | — | `src/Services/UnpaidVbankCloser.php:74` |
| `sirsoft-ecommerce.payment.get_client_config` | filter | — | `src/Http/Controllers/Shop/PaymentConfigController.php:26` |
| `sirsoft-ecommerce.payment.refund` | filter | — | `src/Services/RefundExecutionService.php:720` |
| `sirsoft-ecommerce.payment.registered_pg_providers` | filter | — | `src/Services/Bridge/EcommercePaymentGatewayBridge.php:1256` 외 2곳 |
| `sirsoft-ecommerce.payment.supports_partial_cancel` | filter | — | `src/Services/PaymentMethodResolver.php:71` |
| `sirsoft-ecommerce.personal_payment.after_bulk` | action | 일괄 처리 뒤 | `src/Services/PersonalPaymentService.php:972` |
| `sirsoft-ecommerce.personal_payment.after_cancel` | action | 결제 전 취소 뒤 | `src/Services/PersonalPaymentService.php:602` |
| `sirsoft-ecommerce.personal_payment.after_cash_receipt` | action | 현금영수증 발급·취소 뒤 | `src/Services/PersonalPaymentCashReceiptService.php:351` 외 1곳 |
| `sirsoft-ecommerce.personal_payment.after_confirm_deposit` | action | 무통장 입금 확인 뒤 | `src/Services/PersonalPaymentCheckoutService.php:922` |
| `sirsoft-ecommerce.personal_payment.after_create` | action | 개인결제 만든 뒤 | `src/Services/PersonalPaymentService.php:304` |
| `sirsoft-ecommerce.personal_payment.after_delete` | action | 삭제 뒤 | `src/Services/PersonalPaymentService.php:674` |
| `sirsoft-ecommerce.personal_payment.after_deposit_after_close` | action | 기한·취소 뒤 입금이 들어왔을 때 | `src/Services/PersonalPaymentCheckoutService.php:878` |
| `sirsoft-ecommerce.personal_payment.after_deposit_awaiting` | action | 가상계좌 발급·무통장 선택 뒤 (입금 대기) | `src/Services/PersonalPaymentCheckoutService.php:319` 외 1곳 |
| `sirsoft-ecommerce.personal_payment.after_expire` | action | 기한 만료 처리 뒤 (상태가 바뀐 순간 1회) | `src/Services/PersonalPaymentService.php:1092` |
| `sirsoft-ecommerce.personal_payment.after_payment_complete` | action | 결제 완료 뒤 | `src/Services/PersonalPaymentCheckoutService.php:620` |
| `sirsoft-ecommerce.personal_payment.after_payment_start` | action | 고객이 결제를 시작한 뒤 | `src/Services/PersonalPaymentCheckoutService.php:304` |
| `sirsoft-ecommerce.personal_payment.after_refund` | action | 환불 완료 뒤 | `src/Services/PersonalPaymentRefundService.php:219` |
| `sirsoft-ecommerce.personal_payment.after_refund_failed` | action | PG 환불 실패 뒤 | `src/Services/PersonalPaymentRefundService.php:162` |
| `sirsoft-ecommerce.personal_payment.after_regenerate_link` | action | 결제 링크를 다시 만든 뒤 | `src/Services/PersonalPaymentService.php:734` |
| `sirsoft-ecommerce.personal_payment.after_send` | action | 결제 링크를 보낸 뒤 (채널별 결과) | `src/Services/PersonalPaymentService.php:849` |
| `sirsoft-ecommerce.personal_payment.after_update` | action | 개인결제 고친 뒤 (바뀐 칸 전→후) | `src/Services/PersonalPaymentService.php:369` 외 1곳 |
| `sirsoft-ecommerce.personal_payment.after_update_memo` | action | 관리 메모를 고친 뒤 | `src/Services/PersonalPaymentService.php:755` |
| `sirsoft-ecommerce.personal_payment.after_void_approval` | action | 승인 취소(이중 승인·금액 불일치) 뒤 | `src/Services/PersonalPaymentCheckoutService.php:663` |
| `sirsoft-ecommerce.personal_payment.approve` | filter | PG 승인 (결제 플러그인 구현) | `src/Services/PersonalPaymentCheckoutService.php:462` |
| `sirsoft-ecommerce.personal_payment.before_create` | action | 개인결제 만들기 전 | `src/Services/PersonalPaymentService.php:287` |
| `sirsoft-ecommerce.personal_payment.before_payment_complete` | action | 결제 완료 직전 (잠금 안, 예외를 던지면 완료를 되돌림) | `src/Services/PersonalPaymentCheckoutService.php:576` |
| `sirsoft-ecommerce.personal_payment.before_update` | action | 개인결제 고치기 전 | `src/Services/PersonalPaymentService.php:324` |
| `sirsoft-ecommerce.personal_payment.cash_receipt_cancel` | filter | 현금영수증 취소 (공급자 플러그인 구현) | `src/Services/PersonalPaymentCashReceiptService.php:405` |
| `sirsoft-ecommerce.personal_payment.cash_receipt_issue` | filter | 현금영수증 발급 (공급자 플러그인 구현) | `src/Services/PersonalPaymentCashReceiptService.php:324` |
| `sirsoft-ecommerce.personal_payment.close_vbank` | filter | 가상계좌 닫기 (결제 플러그인 구현) | `src/Services/PersonalPaymentService.php:626` |
| `sirsoft-ecommerce.personal_payment.list_validation_rules` | filter | 목록 검증 규칙 | `src/Http/Requests/Admin/PersonalPayment/PersonalPaymentListRequest.php:47` |
| `sirsoft-ecommerce.personal_payment.refund` | filter | PG 환불 (결제 플러그인 구현) | `src/Services/PersonalPaymentRefundService.php:239` |
| `sirsoft-ecommerce.personal_payment.store_validation_rules` | filter | 만들기 검증 규칙 | `src/Http/Requests/Admin/PersonalPayment/StorePersonalPaymentRequest.php:33` |
| `sirsoft-ecommerce.personal_payment.supports_partial_cancel` | filter | 부분 취소 가능 여부 | `src/Services/PersonalPaymentRefundService.php:324` |
| `sirsoft-ecommerce.personal_payment.supports_vbank_refund` | filter | 가상계좌 PG 환불 지원 여부 | `src/Services/PersonalPaymentRefundService.php:300` |
| `sirsoft-ecommerce.personal_payment.update_validation_rules` | filter | 수정 검증 규칙 | `src/Http/Requests/Admin/PersonalPayment/UpdatePersonalPaymentRequest.php:33` |
| `sirsoft-ecommerce.personal_payment.void_approval` | filter | 승인 뒤 거절한 결제의 PG 취소 (결제 플러그인 구현) | `src/Services/PersonalPaymentCheckoutService.php:641` |
| `sirsoft-ecommerce.preset.after_create` | action | — | `src/Services/SearchPresetService.php:60` |
| `sirsoft-ecommerce.preset.after_delete` | action | — | `src/Services/SearchPresetService.php:118` |
| `sirsoft-ecommerce.preset.after_update` | action | — | `src/Services/SearchPresetService.php:93` |
| `sirsoft-ecommerce.preset.before_create` | action | — | `src/Services/SearchPresetService.php:52` |
| `sirsoft-ecommerce.preset.before_delete` | action | — | `src/Services/SearchPresetService.php:113` |
| `sirsoft-ecommerce.preset.before_update` | action | — | `src/Services/SearchPresetService.php:85` |
| `sirsoft-ecommerce.preset.filter_create_data` | filter | — | `src/Services/SearchPresetService.php:55` |
| `sirsoft-ecommerce.preset.filter_update_data` | filter | — | `src/Services/SearchPresetService.php:88` |
| `sirsoft-ecommerce.preset.store_validation_rules` | filter | — | `src/Http/Requests/Admin/StoreSearchPresetRequest.php:51` |
| `sirsoft-ecommerce.preset.update_validation_rules` | filter | — | `src/Http/Requests/Admin/UpdateSearchPresetRequest.php:54` |
| `sirsoft-ecommerce.price_quote.filter_result` | filter | — | `src/Services/PriceQuoteService.php:110` |
| `sirsoft-ecommerce.price_quote.preload` | action | — | `src/Services/PriceQuoteService.php:93` |
| `sirsoft-ecommerce.product-common-info.after_create` | action | — | `src/Services/ProductCommonInfoService.php:141` |
| `sirsoft-ecommerce.product-common-info.after_delete` | action | — | `src/Services/ProductCommonInfoService.php:288` |
| `sirsoft-ecommerce.product-common-info.after_list` | action | — | `src/Services/ProductCommonInfoService.php:52` |
| `sirsoft-ecommerce.product-common-info.after_list_paginated` | action | — | `src/Services/ProductCommonInfoService.php:75` |
| `sirsoft-ecommerce.product-common-info.after_show` | action | — | `src/Services/ProductCommonInfoService.php:98` |
| `sirsoft-ecommerce.product-common-info.after_update` | action | — | `src/Services/ProductCommonInfoService.php:192` |
| `sirsoft-ecommerce.product-common-info.before_create` | action | — | `src/Services/ProductCommonInfoService.php:113` |
| `sirsoft-ecommerce.product-common-info.before_delete` | action | — | `src/Services/ProductCommonInfoService.php:274` |
| `sirsoft-ecommerce.product-common-info.before_list` | action | — | `src/Services/ProductCommonInfoService.php:41` 외 1곳 |
| `sirsoft-ecommerce.product-common-info.before_show` | action | — | `src/Services/ProductCommonInfoService.php:89` |
| `sirsoft-ecommerce.product-common-info.before_update` | action | — | `src/Services/ProductCommonInfoService.php:164` |
| `sirsoft-ecommerce.product-common-info.create_validation_rules` | filter | — | `src/Http/Requests/Admin/StoreProductCommonInfoRequest.php:46` |
| `sirsoft-ecommerce.product-common-info.filter_create_data` | filter | — | `src/Services/ProductCommonInfoService.php:116` |
| `sirsoft-ecommerce.product-common-info.filter_list_query` | filter | — | `src/Services/ProductCommonInfoService.php:44` 외 1곳 |
| `sirsoft-ecommerce.product-common-info.filter_list_result` | filter | — | `src/Services/ProductCommonInfoService.php:49` |
| `sirsoft-ecommerce.product-common-info.filter_show_result` | filter | — | `src/Services/ProductCommonInfoService.php:95` |
| `sirsoft-ecommerce.product-common-info.filter_update_data` | filter | — | `src/Services/ProductCommonInfoService.php:170` |
| `sirsoft-ecommerce.product-common-info.update_validation_rules` | filter | — | `src/Http/Requests/Admin/UpdateProductCommonInfoRequest.php:46` |
| `sirsoft-ecommerce.product-image.after_delete` | action | — | `src/Services/ProductImageService.php:363` |
| `sirsoft-ecommerce.product-image.after_reorder` | action | — | `src/Services/ProductImageService.php:385` |
| `sirsoft-ecommerce.product-image.after_upload` | action | — | `src/Services/ProductImageService.php:176` |
| `sirsoft-ecommerce.product-image.before_delete` | action | — | `src/Services/ProductImageService.php:341` |
| `sirsoft-ecommerce.product-image.before_reorder` | action | — | `src/Services/ProductImageService.php:380` |
| `sirsoft-ecommerce.product-image.before_upload` | action | — | `src/Services/ProductImageService.php:96` |
| `sirsoft-ecommerce.product-image.filter_reorder_validation_rules` | filter | — | `src/Http/Requests/Admin/ReorderProductImagesRequest.php:36` |
| `sirsoft-ecommerce.product-image.filter_upload_file` | filter | — | `src/Services/ProductImageService.php:99` |
| `sirsoft-ecommerce.product-image.filter_upload_validation_rules` | filter | — | `src/Http/Requests/Admin/UploadProductImageRequest.php:72` |
| `sirsoft-ecommerce.product-notice-template.after_copy` | action | — | `src/Services/ProductNoticeTemplateService.php:247` |
| `sirsoft-ecommerce.product-notice-template.after_create` | action | — | `src/Services/ProductNoticeTemplateService.php:120` |
| `sirsoft-ecommerce.product-notice-template.after_delete` | action | — | `src/Services/ProductNoticeTemplateService.php:216` |
| `sirsoft-ecommerce.product-notice-template.after_list` | action | — | `src/Services/ProductNoticeTemplateService.php:42` |
| `sirsoft-ecommerce.product-notice-template.after_list_paginated` | action | — | `src/Services/ProductNoticeTemplateService.php:65` |
| `sirsoft-ecommerce.product-notice-template.after_show` | action | — | `src/Services/ProductNoticeTemplateService.php:88` |
| `sirsoft-ecommerce.product-notice-template.after_toggle_active` | action | — | `src/Services/ProductNoticeTemplateService.php:185` |
| `sirsoft-ecommerce.product-notice-template.after_update` | action | — | `src/Services/ProductNoticeTemplateService.php:158` |
| `sirsoft-ecommerce.product-notice-template.before_copy` | action | — | `src/Services/ProductNoticeTemplateService.php:240` |
| `sirsoft-ecommerce.product-notice-template.before_create` | action | — | `src/Services/ProductNoticeTemplateService.php:103` |
| `sirsoft-ecommerce.product-notice-template.before_delete` | action | — | `src/Services/ProductNoticeTemplateService.php:209` |
| `sirsoft-ecommerce.product-notice-template.before_list` | action | — | `src/Services/ProductNoticeTemplateService.php:31` 외 1곳 |
| `sirsoft-ecommerce.product-notice-template.before_show` | action | — | `src/Services/ProductNoticeTemplateService.php:79` |
| `sirsoft-ecommerce.product-notice-template.before_update` | action | — | `src/Services/ProductNoticeTemplateService.php:143` |
| `sirsoft-ecommerce.product-notice-template.create_validation_rules` | filter | — | `src/Http/Requests/Admin/StoreProductNoticeTemplateRequest.php:45` |
| `sirsoft-ecommerce.product-notice-template.filter_create_data` | filter | — | `src/Services/ProductNoticeTemplateService.php:106` |
| `sirsoft-ecommerce.product-notice-template.filter_list_query` | filter | — | `src/Services/ProductNoticeTemplateService.php:34` 외 1곳 |
| `sirsoft-ecommerce.product-notice-template.filter_list_result` | filter | — | `src/Services/ProductNoticeTemplateService.php:39` |
| `sirsoft-ecommerce.product-notice-template.filter_show_result` | filter | — | `src/Services/ProductNoticeTemplateService.php:85` |
| `sirsoft-ecommerce.product-notice-template.filter_update_data` | filter | — | `src/Services/ProductNoticeTemplateService.php:149` |
| `sirsoft-ecommerce.product-notice-template.update_validation_rules` | filter | — | `src/Http/Requests/Admin/UpdateProductNoticeTemplateRequest.php:45` |
| `sirsoft-ecommerce.product-review.after_bulk_delete` | action | — | `src/Services/ProductReviewService.php:733` |
| `sirsoft-ecommerce.product-review.after_create` | action | — | `src/Services/ProductReviewService.php:202` |
| `sirsoft-ecommerce.product-review.after_delete` | action | — | `src/Services/ProductReviewService.php:582` |
| `sirsoft-ecommerce.product-review.after_import` | action | — | `src/Services/ProductReviewService.php:276` |
| `sirsoft-ecommerce.product-review.after_reply` | action | 관리자 리뷰 답글 저장 후 (등록·수정 모두) | `src/Services/ProductReviewService.php:528` |
| `sirsoft-ecommerce.product-review.after_user_list` | action | — | `src/Services/ProductReviewService.php:499` |
| `sirsoft-ecommerce.product-review.before_bulk_delete` | action | — | `src/Services/ProductReviewService.php:711` |
| `sirsoft-ecommerce.product-review.before_create` | action | — | `src/Services/ProductReviewService.php:173` |
| `sirsoft-ecommerce.product-review.before_delete` | action | — | `src/Services/ProductReviewService.php:562` |
| `sirsoft-ecommerce.product-review.before_user_list` | action | — | `src/Services/ProductReviewService.php:493` |
| `sirsoft-ecommerce.product-review.filter_user_list_result` | filter | — | `src/Services/ProductReviewService.php:497` |
| `sirsoft-ecommerce.product-review.user_list_validation_rules` | filter | — | `src/Http/Requests/User/UserReviewListRequest.php:35` |
| `sirsoft-ecommerce.product.after_bulk_label_update` | action | — | `src/Services/ProductService.php:1042` |
| `sirsoft-ecommerce.product.after_bulk_price_update` | action | — | `src/Services/ProductService.php:1009` |
| `sirsoft-ecommerce.product.after_bulk_stock_update` | action | — | `src/Services/ProductService.php:1131` |
| `sirsoft-ecommerce.product.after_bulk_update` | action | — | `src/Services/ProductService.php:974` 외 1곳 |
| `sirsoft-ecommerce.product.after_create` | action | — | `src/Services/ProductService.php:602` |
| `sirsoft-ecommerce.product.after_delete` | action | — | `src/Services/ProductService.php:830` |
| `sirsoft-ecommerce.product.after_label_list` | action | — | `src/Services/ProductService.php:262` |
| `sirsoft-ecommerce.product.after_new_list` | action | — | `src/Services/ProductService.php:368` |
| `sirsoft-ecommerce.product.after_options_sync` | action | — | `src/Services/ProductService.php:1426` |
| `sirsoft-ecommerce.product.after_popular_list` | action | — | `src/Services/ProductService.php:283` |
| `sirsoft-ecommerce.product.after_public_list` | action | — | `src/Services/ProductService.php:235` |
| `sirsoft-ecommerce.product.after_read` | action | — | `src/Services/ProductService.php:504` |
| `sirsoft-ecommerce.product.after_recent_list` | action | — | `src/Services/ProductService.php:404` |
| `sirsoft-ecommerce.product.after_related_list` | action | — | `src/Services/ProductService.php:347` |
| `sirsoft-ecommerce.product.after_stock_sync` | action | — | `src/Listeners/SyncProductFromOptionListener.php:111` 외 1곳 |
| `sirsoft-ecommerce.product.after_update` | action | — | `src/Services/ProductService.php:702` |
| `sirsoft-ecommerce.product.before_bulk_label_update` | action | — | `src/Services/ProductService.php:1034` |
| `sirsoft-ecommerce.product.before_bulk_price_update` | action | — | `src/Services/ProductService.php:1000` |
| `sirsoft-ecommerce.product.before_bulk_stock_update` | action | — | `src/Services/ProductService.php:1098` |
| `sirsoft-ecommerce.product.before_bulk_update` | action | — | `src/Services/ProductService.php:966` 외 1곳 |
| `sirsoft-ecommerce.product.before_create` | action | — | `src/Services/ProductService.php:521` |
| `sirsoft-ecommerce.product.before_create_commit` | action | — | `src/Services/ProductService.php:596` |
| `sirsoft-ecommerce.product.before_delete` | action | — | `src/Services/ProductService.php:759` |
| `sirsoft-ecommerce.product.before_label_list` | action | — | `src/Services/ProductService.php:252` |
| `sirsoft-ecommerce.product.before_new_list` | action | — | `src/Services/ProductService.php:362` |
| `sirsoft-ecommerce.product.before_popular_list` | action | — | `src/Services/ProductService.php:277` |
| `sirsoft-ecommerce.product.before_public_list` | action | — | `src/Services/ProductService.php:229` |
| `sirsoft-ecommerce.product.before_recent_list` | action | — | `src/Services/ProductService.php:398` |
| `sirsoft-ecommerce.product.before_related_list` | action | — | `src/Services/ProductService.php:308` |
| `sirsoft-ecommerce.product.before_update` | action | — | `src/Services/ProductService.php:621` |
| `sirsoft-ecommerce.product.before_update_commit` | action | — | `src/Services/ProductService.php:696` |
| `sirsoft-ecommerce.product.bulk_label_validation_rules` | filter | — | `src/Http/Requests/Admin/BulkUpdateProductLabelsRequest.php:46` |
| `sirsoft-ecommerce.product.bulk_price_validation_rules` | filter | — | `src/Http/Requests/Admin/BulkUpdatePriceRequest.php:42` |
| `sirsoft-ecommerce.product.bulk_status_validation_rules` | filter | — | `src/Http/Requests/Admin/BulkUpdateStatusRequest.php:52` |
| `sirsoft-ecommerce.product.bulk_stock_validation_rules` | filter | — | `src/Http/Requests/Admin/BulkUpdateStockRequest.php:40` |
| `sirsoft-ecommerce.product.bulk_update_validation_rules` | filter | — | `src/Http/Requests/Admin/BulkUpdateProductsRequest.php:106` |
| `sirsoft-ecommerce.product.filter_bulk_update_data` | filter | — | `src/Services/ProductService.php:1160` |
| `sirsoft-ecommerce.product.filter_content_thumbnail` | filter | — | `src/Models/Product.php:220` |
| `sirsoft-ecommerce.product.filter_create_data` | filter | — | `src/Services/ProductService.php:524` |
| `sirsoft-ecommerce.product.filter_label_list_result` | filter | — | `src/Services/ProductService.php:260` |
| `sirsoft-ecommerce.product.filter_list_params` | filter | — | `src/Services/ProductService.php:196` |
| `sirsoft-ecommerce.product.filter_new_list_result` | filter | — | `src/Services/ProductService.php:366` |
| `sirsoft-ecommerce.product.filter_popular_list_result` | filter | — | `src/Services/ProductService.php:281` |
| `sirsoft-ecommerce.product.filter_public_list_params` | filter | — | `src/Services/ProductService.php:231` |
| `sirsoft-ecommerce.product.filter_recent_list_result` | filter | — | `src/Services/ProductService.php:402` |
| `sirsoft-ecommerce.product.filter_related_list_result` | filter | — | `src/Services/ProductService.php:345` |
| `sirsoft-ecommerce.product.filter_update_data` | filter | — | `src/Services/ProductService.php:632` |
| `sirsoft-ecommerce.product.list_validation_messages` | filter | — | `src/Http/Requests/Admin/ProductListRequest.php:203` |
| `sirsoft-ecommerce.product.list_validation_rules` | filter | — | `src/Http/Requests/Admin/ProductListRequest.php:136` |
| `sirsoft-ecommerce.product.logs_validation_rules` | filter | — | `src/Http/Requests/Admin/ProductLogsRequest.php:39` |
| `sirsoft-ecommerce.product.public_label_products_validation_rules` | filter | — | `src/Http/Requests/Public/PublicLabelProductsRequest.php:44` |
| `sirsoft-ecommerce.product.public_list_validation_messages` | filter | — | `src/Http/Requests/Public/PublicProductListRequest.php:135` |
| `sirsoft-ecommerce.product.public_list_validation_rules` | filter | — | `src/Http/Requests/Public/PublicProductListRequest.php:56` |
| `sirsoft-ecommerce.product.public_new_validation_rules` | filter | — | `src/Http/Requests/Public/PublicProductNewRequest.php:37` |
| `sirsoft-ecommerce.product.public_popular_validation_rules` | filter | — | `src/Http/Requests/Public/PublicProductPopularRequest.php:37` |
| `sirsoft-ecommerce.product.public_recent_validation_rules` | filter | — | `src/Http/Requests/Public/PublicProductRecentRequest.php:37` |
| `sirsoft-ecommerce.product.related_validation_rules` | filter | — | `src/Http/Requests/Public/PublicProductRelatedRequest.php:37` |
| `sirsoft-ecommerce.product.show_for_copy_validation_rules` | filter | — | `src/Http/Requests/Admin/ProductShowForCopyRequest.php:58` |
| `sirsoft-ecommerce.product.store_validation_rules` | filter | — | `src/Http/Requests/Admin/StoreProductRequest.php:223` |
| `sirsoft-ecommerce.product.update_validation_rules` | filter | — | `src/Http/Requests/Admin/UpdateProductRequest.php:77` |
| `sirsoft-ecommerce.product_inquiry.after_bulk_delete` | action | — | `src/Services/ProductInquiryService.php:862` |
| `sirsoft-ecommerce.product_inquiry.after_create` | action | — | `src/Services/ProductInquiryService.php:330` |
| `sirsoft-ecommerce.product_inquiry.after_reply` | action | — | `src/Services/ProductInquiryService.php:763` |
| `sirsoft-ecommerce.product_inquiry.before_bulk_delete` | action | — | `src/Services/ProductInquiryService.php:850` |
| `sirsoft-ecommerce.product_option.after_bulk_price_update` | action | — | `src/Services/ProductOptionService.php:149` |
| `sirsoft-ecommerce.product_option.after_bulk_stock_update` | action | — | `src/Services/ProductOptionService.php:201` 외 1곳 |
| `sirsoft-ecommerce.product_option.before_bulk_price_update` | action | — | `src/Services/ProductOptionService.php:139` |
| `sirsoft-ecommerce.product_option.before_bulk_stock_update` | action | — | `src/Services/ProductOptionService.php:191` |
| `sirsoft-ecommerce.product_option.bulk_price_validation_rules` | filter | — | `src/Http/Requests/Admin/BulkUpdateOptionPriceRequest.php:49` |
| `sirsoft-ecommerce.product_option.bulk_stock_validation_rules` | filter | — | `src/Http/Requests/Admin/BulkUpdateOptionStockRequest.php:46` |
| `sirsoft-ecommerce.review-image.after_delete` | action | — | `src/Services/ProductReviewImageService.php:201` |
| `sirsoft-ecommerce.review-image.after_upload` | action | — | `src/Services/ProductReviewImageService.php:139` |
| `sirsoft-ecommerce.review-image.before_delete` | action | — | `src/Services/ProductReviewImageService.php:186` |
| `sirsoft-ecommerce.review-image.before_upload` | action | — | `src/Services/ProductReviewImageService.php:77` |
| `sirsoft-ecommerce.review-image.filter_upload_file` | filter | — | `src/Services/ProductReviewImageService.php:80` |
| `sirsoft-ecommerce.review.after_status_change` | action | — | `src/Services/ProductReviewImageService.php:169` 외 1곳 |
| `sirsoft-ecommerce.review.bulk_validation_messages` | filter | — | `src/Http/Requests/Admin/BulkReviewRequest.php:66` |
| `sirsoft-ecommerce.review.bulk_validation_rules` | filter | — | `src/Http/Requests/Admin/BulkReviewRequest.php:42` |
| `sirsoft-ecommerce.review.list_validation_messages` | filter | — | `src/Http/Requests/Admin/AdminReviewListRequest.php:104` |
| `sirsoft-ecommerce.review.list_validation_rules` | filter | — | `src/Http/Requests/Admin/AdminReviewListRequest.php:66` |
| `sirsoft-ecommerce.review.public_feed_validation_rules` | filter | — | `src/Http/Requests/Public/PublicReviewFeedRequest.php:42` |
| `sirsoft-ecommerce.review.public_list_validation_messages` | filter | — | `src/Http/Requests/Public/PublicReviewListRequest.php:63` |
| `sirsoft-ecommerce.review.public_list_validation_rules` | filter | — | `src/Http/Requests/Public/PublicReviewListRequest.php:42` |
| `sirsoft-ecommerce.review.store_reply_validation_messages` | filter | — | `src/Http/Requests/Admin/StoreReviewReplyRequest.php:52` |
| `sirsoft-ecommerce.review.store_reply_validation_rules` | filter | — | `src/Http/Requests/Admin/StoreReviewReplyRequest.php:35` |
| `sirsoft-ecommerce.review.store_validation_messages` | filter | — | `src/Http/Requests/User/StoreReviewRequest.php:66` |
| `sirsoft-ecommerce.review.store_validation_rules` | filter | — | `src/Http/Requests/User/StoreReviewRequest.php:41` |
| `sirsoft-ecommerce.review.update_status_validation_messages` | filter | — | `src/Http/Requests/Admin/UpdateReviewStatusRequest.php:55` |
| `sirsoft-ecommerce.review.update_status_validation_rules` | filter | — | `src/Http/Requests/Admin/UpdateReviewStatusRequest.php:38` |
| `sirsoft-ecommerce.sale_discount.providers` | filter | — | `src/Services/SaleDiscount/SalePriceDiscountEngine.php:244` |
| `sirsoft-ecommerce.search.brand.index_should_update` | filter | — | `src/Models/Brand.php:151` |
| `sirsoft-ecommerce.search.category.index_should_update` | filter | — | `src/Models/Category.php:661` |
| `sirsoft-ecommerce.search.coupon.index_should_update` | filter | — | `src/Models/Coupon.php:639` |
| `sirsoft-ecommerce.search.product.index_should_update` | filter | — | `src/Models/Product.php:914` |
| `sirsoft-ecommerce.search.product_common_info.index_should_update` | filter | — | `src/Models/ProductCommonInfo.php:179` |
| `sirsoft-ecommerce.search_preset.list_validation_rules` | filter | — | `src/Http/Requests/Admin/SearchPresetListRequest.php:40` |
| `sirsoft-ecommerce.sequence.after_generate` | action | — | `src/Services/SequenceService.php:63` 외 1곳 |
| `sirsoft-ecommerce.sequence.before_generate` | action | — | `src/Services/SequenceService.php:50` |
| `sirsoft-ecommerce.settings.after_save` | action | — | `src/Http/Controllers/Admin/EcommerceSettingsController.php:194` |
| `sirsoft-ecommerce.settings.filter_available_payment_methods` | filter | — | `src/Services/EcommerceSettingsService.php:1326` |
| `sirsoft-ecommerce.shipping.calculate_fee` | filter | — | `src/Services/OrderCalculationService.php:2733` |
| `sirsoft-ecommerce.shipping_carrier.after_create` | action | — | `src/Services/ShippingCarrierService.php:156` |
| `sirsoft-ecommerce.shipping_carrier.after_delete` | action | — | `src/Services/ShippingCarrierService.php:343` |
| `sirsoft-ecommerce.shipping_carrier.after_list` | action | — | `src/Services/ShippingCarrierService.php:73` |
| `sirsoft-ecommerce.shipping_carrier.after_show` | action | — | `src/Services/ShippingCarrierService.php:92` |
| `sirsoft-ecommerce.shipping_carrier.after_toggle_status` | action | — | `src/Services/ShippingCarrierService.php:222` |
| `sirsoft-ecommerce.shipping_carrier.after_update` | action | — | `src/Services/ShippingCarrierService.php:193` |
| `sirsoft-ecommerce.shipping_carrier.before_create` | action | — | `src/Services/ShippingCarrierService.php:143` |
| `sirsoft-ecommerce.shipping_carrier.before_delete` | action | — | `src/Services/ShippingCarrierService.php:337` |
| `sirsoft-ecommerce.shipping_carrier.before_list` | action | — | `src/Services/ShippingCarrierService.php:65` |
| `sirsoft-ecommerce.shipping_carrier.before_show` | action | — | `src/Services/ShippingCarrierService.php:86` |
| `sirsoft-ecommerce.shipping_carrier.before_toggle_status` | action | — | `src/Services/ShippingCarrierService.php:214` |
| `sirsoft-ecommerce.shipping_carrier.before_update` | action | — | `src/Services/ShippingCarrierService.php:178` |
| `sirsoft-ecommerce.shipping_carrier.create_validation_rules` | filter | — | `src/Http/Requests/Admin/StoreShippingCarrierRequest.php:44` |
| `sirsoft-ecommerce.shipping_carrier.filter_create_data` | filter | — | `src/Services/ShippingCarrierService.php:145` |
| `sirsoft-ecommerce.shipping_carrier.filter_list_query` | filter | — | `src/Services/ShippingCarrierService.php:67` |
| `sirsoft-ecommerce.shipping_carrier.filter_list_result` | filter | — | `src/Services/ShippingCarrierService.php:71` |
| `sirsoft-ecommerce.shipping_carrier.filter_show_result` | filter | — | `src/Services/ShippingCarrierService.php:91` |
| `sirsoft-ecommerce.shipping_carrier.filter_update_data` | filter | — | `src/Services/ShippingCarrierService.php:183` |
| `sirsoft-ecommerce.shipping_carrier.update_validation_rules` | filter | — | `src/Http/Requests/Admin/UpdateShippingCarrierRequest.php:46` |
| `sirsoft-ecommerce.shipping_policy.after_bulk_delete` | action | — | `src/Services/ShippingPolicyService.php:562` |
| `sirsoft-ecommerce.shipping_policy.after_bulk_toggle_active` | action | — | `src/Services/ShippingPolicyService.php:590` |
| `sirsoft-ecommerce.shipping_policy.after_create` | action | — | `src/Services/ShippingPolicyService.php:180` |
| `sirsoft-ecommerce.shipping_policy.after_delete` | action | — | `src/Services/ShippingPolicyService.php:506` |
| `sirsoft-ecommerce.shipping_policy.after_read` | action | — | `src/Services/ShippingPolicyService.php:126` |
| `sirsoft-ecommerce.shipping_policy.after_set_default` | action | — | `src/Services/ShippingPolicyService.php:630` |
| `sirsoft-ecommerce.shipping_policy.after_toggle_active` | action | — | `src/Services/ShippingPolicyService.php:527` |
| `sirsoft-ecommerce.shipping_policy.after_update` | action | — | `src/Services/ShippingPolicyService.php:246` 외 1곳 |
| `sirsoft-ecommerce.shipping_policy.before_bulk_delete` | action | — | `src/Services/ShippingPolicyService.php:550` |
| `sirsoft-ecommerce.shipping_policy.before_bulk_toggle_active` | action | — | `src/Services/ShippingPolicyService.php:585` |
| `sirsoft-ecommerce.shipping_policy.before_create` | action | — | `src/Services/ShippingPolicyService.php:141` |
| `sirsoft-ecommerce.shipping_policy.before_delete` | action | — | `src/Services/ShippingPolicyService.php:487` |
| `sirsoft-ecommerce.shipping_policy.before_set_default` | action | — | `src/Services/ShippingPolicyService.php:616` |
| `sirsoft-ecommerce.shipping_policy.before_toggle_active` | action | — | `src/Services/ShippingPolicyService.php:522` |
| `sirsoft-ecommerce.shipping_policy.before_update` | action | — | `src/Services/ShippingPolicyService.php:197` 외 1곳 |
| `sirsoft-ecommerce.shipping_policy.bulk_delete_validation_rules` | filter | — | `src/Http/Requests/Admin/ShippingPolicyBulkDeleteRequest.php:38` |
| `sirsoft-ecommerce.shipping_policy.bulk_toggle_active_validation_rules` | filter | — | `src/Http/Requests/Admin/ShippingPolicyBulkToggleActiveRequest.php:39` |
| `sirsoft-ecommerce.shipping_policy.filter_create_data` | filter | — | `src/Services/ShippingPolicyService.php:144` |
| `sirsoft-ecommerce.shipping_policy.filter_list_params` | filter | — | `src/Services/ShippingPolicyService.php:48` 외 1곳 |
| `sirsoft-ecommerce.shipping_policy.filter_update_data` | filter | — | `src/Services/ShippingPolicyService.php:203` |
| `sirsoft-ecommerce.shipping_policy.list_validation_messages` | filter | — | `src/Http/Requests/Admin/ShippingPolicyListRequest.php:142` |
| `sirsoft-ecommerce.shipping_policy.list_validation_rules` | filter | — | `src/Http/Requests/Admin/ShippingPolicyListRequest.php:109` |
| `sirsoft-ecommerce.shipping_policy.store_validation_rules` | filter | — | `src/Http/Requests/Admin/StoreShippingPolicyRequest.php:122` |
| `sirsoft-ecommerce.shipping_policy.update_validation_rules` | filter | — | `src/Http/Requests/Admin/UpdateShippingPolicyRequest.php:24` |
| `sirsoft-ecommerce.shipping_type.after_create` | action | — | `src/Services/ShippingTypeService.php:129` 외 1곳 |
| `sirsoft-ecommerce.shipping_type.after_delete` | action | — | `src/Services/ShippingTypeService.php:286` 외 1곳 |
| `sirsoft-ecommerce.shipping_type.after_list` | action | — | `src/Services/ShippingTypeService.php:44` |
| `sirsoft-ecommerce.shipping_type.after_show` | action | — | `src/Services/ShippingTypeService.php:66` |
| `sirsoft-ecommerce.shipping_type.after_update` | action | — | `src/Services/ShippingTypeService.php:171` 외 1곳 |
| `sirsoft-ecommerce.shipping_type.before_create` | action | — | `src/Services/ShippingTypeService.php:113` 외 1곳 |
| `sirsoft-ecommerce.shipping_type.before_delete` | action | — | `src/Services/ShippingTypeService.php:283` 외 1곳 |
| `sirsoft-ecommerce.shipping_type.before_list` | action | — | `src/Services/ShippingTypeService.php:36` |
| `sirsoft-ecommerce.shipping_type.before_show` | action | — | `src/Services/ShippingTypeService.php:60` |
| `sirsoft-ecommerce.shipping_type.before_update` | action | — | `src/Services/ShippingTypeService.php:154` 외 1곳 |
| `sirsoft-ecommerce.shipping_type.filter_create_data` | filter | — | `src/Services/ShippingTypeService.php:115` 외 1곳 |
| `sirsoft-ecommerce.shipping_type.filter_list_query` | filter | — | `src/Services/ShippingTypeService.php:38` |
| `sirsoft-ecommerce.shipping_type.filter_list_result` | filter | — | `src/Services/ShippingTypeService.php:42` |
| `sirsoft-ecommerce.shipping_type.filter_show_result` | filter | — | `src/Services/ShippingTypeService.php:65` |
| `sirsoft-ecommerce.shipping_type.filter_update_data` | filter | — | `src/Services/ShippingTypeService.php:158` 외 1곳 |
| `sirsoft-ecommerce.stock.after_change` | action | — | `src/Services/Stock/StockChangeRecorder.php:240` |
| `sirsoft-ecommerce.stock.after_deduct` | action | — | `src/Services/Stock/StockChangeRecorder.php:249` 외 1곳 |
| `sirsoft-ecommerce.stock.after_restore` | action | — | `src/Services/Stock/StockChangeRecorder.php:248` 외 1곳 |
| `sirsoft-ecommerce.stock.before_deduct` | action | — | `src/Services/Stock/StockChangeRecorder.php:141` 외 1곳 |
| `sirsoft-ecommerce.stock.before_restore` | action | — | `src/Services/Stock/StockChangeRecorder.php:140` 외 1곳 |
| `sirsoft-ecommerce.temp_order.after_cleanup` | action | — | `src/Services/TempOrderService.php:700` |
| `sirsoft-ecommerce.temp_order.after_create` | action | — | `src/Services/TempOrderService.php:148` |
| `sirsoft-ecommerce.temp_order.after_delete` | action | — | `src/Services/TempOrderService.php:658` 외 1곳 |
| `sirsoft-ecommerce.temp_order.after_update` | action | — | `src/Services/TempOrderService.php:537` |
| `sirsoft-ecommerce.temp_order.before_cleanup` | action | — | `src/Services/TempOrderService.php:696` |
| `sirsoft-ecommerce.temp_order.before_create` | action | — | `src/Services/TempOrderService.php:93` |
| `sirsoft-ecommerce.temp_order.before_delete` | action | — | `src/Services/TempOrderService.php:654` 외 1곳 |
| `sirsoft-ecommerce.temp_order.before_update` | action | — | `src/Services/TempOrderService.php:439` |
| `sirsoft-ecommerce.time_sale.` | action | — | `src/Services/TimeSaleService.php:473` |
| `sirsoft-ecommerce.time_sale.after_create` | action | — | `src/Services/TimeSaleService.php:101` |
| `sirsoft-ecommerce.time_sale.after_delete` | action | — | `src/Services/TimeSaleService.php:153` |
| `sirsoft-ecommerce.time_sale.after_update` | action | — | `src/Services/TimeSaleService.php:137` 외 1곳 |
| `sirsoft-ecommerce.time_sale.before_create` | action | — | `src/Services/TimeSaleService.php:91` |
| `sirsoft-ecommerce.time_sale.before_delete` | action | — | `src/Services/TimeSaleService.php:151` |
| `sirsoft-ecommerce.time_sale.before_update` | action | — | `src/Services/TimeSaleService.php:117` 외 1곳 |
| `sirsoft-ecommerce.time_sale.filter_create_data` | filter | — | `src/Services/TimeSaleService.php:90` |
| `sirsoft-ecommerce.time_sale.filter_update_data` | filter | — | `src/Services/TimeSaleService.php:116` 외 1곳 |
| `sirsoft-ecommerce.time_sale.notify_started` | action | — | `src/Services/TimeSaleService.php:452` |
| `sirsoft-ecommerce.time_sale.store_validation_rules` | filter | — | `src/Http/Requests/Admin/StoreTimeSaleRequest.php:103` |
| `sirsoft-ecommerce.time_sale.update_validation_rules` | filter | — | `src/Http/Requests/Admin/UpdateTimeSaleRequest.php:21` |
| `sirsoft-ecommerce.user_address.after_bulk_delete` | action | — | `src/Services/UserAddressService.php:418` |
| `sirsoft-ecommerce.user_address.after_create` | action | — | `src/Services/UserAddressService.php:157` |
| `sirsoft-ecommerce.user_address.after_delete` | action | — | `src/Services/UserAddressService.php:225` |
| `sirsoft-ecommerce.user_address.after_set_default` | action | — | `src/Services/UserAddressService.php:251` |
| `sirsoft-ecommerce.user_address.after_update` | action | — | `src/Services/UserAddressService.php:191` |
| `sirsoft-ecommerce.user_address.before_bulk_delete` | action | — | `src/Services/UserAddressService.php:414` |
| `sirsoft-ecommerce.user_address.before_create` | action | — | `src/Services/UserAddressService.php:125` |
| `sirsoft-ecommerce.user_address.before_delete` | action | — | `src/Services/UserAddressService.php:211` |
| `sirsoft-ecommerce.user_address.before_set_default` | action | — | `src/Services/UserAddressService.php:245` |
| `sirsoft-ecommerce.user_address.before_update` | action | — | `src/Services/UserAddressService.php:178` |
| `sirsoft-ecommerce.user_address.store_validation_rules` | filter | — | `src/Http/Requests/User/StoreUserAddressRequest.php:77` |
| `sirsoft-ecommerce.user_address.update_validation_rules` | filter | — | `src/Http/Requests/User/UpdateUserAddressRequest.php:93` |
| `sirsoft-ecommerce.user_coupon.after_available` | action | — | `src/Services/UserCouponService.php:93` |
| `sirsoft-ecommerce.user_coupon.after_download` | action | — | `src/Services/UserCouponService.php:411` |
| `sirsoft-ecommerce.user_coupon.after_downloadable_list` | action | — | `src/Services/UserCouponService.php:290` |
| `sirsoft-ecommerce.user_coupon.after_list` | action | — | `src/Services/UserCouponService.php:73` |
| `sirsoft-ecommerce.user_coupon.after_public_downloadable_list` | action | — | `src/Services/UserCouponService.php:314` |
| `sirsoft-ecommerce.user_coupon.before_available` | action | — | `src/Services/UserCouponService.php:87` |
| `sirsoft-ecommerce.user_coupon.before_download` | action | — | `src/Services/UserCouponService.php:388` |
| `sirsoft-ecommerce.user_coupon.before_downloadable_list` | action | — | `src/Services/UserCouponService.php:281` |
| `sirsoft-ecommerce.user_coupon.before_list` | action | — | `src/Services/UserCouponService.php:67` |
| `sirsoft-ecommerce.user_coupon.before_public_downloadable_list` | action | — | `src/Services/UserCouponService.php:307` |
| `sirsoft-ecommerce.user_coupon.bulk_download_validation_rules` | filter | — | `src/Http/Requests/User/BulkDownloadCouponRequest.php:41` |
| `sirsoft-ecommerce.user_coupon.filter_available_result` | filter | — | `src/Services/UserCouponService.php:91` |
| `sirsoft-ecommerce.user_coupon.filter_downloadable_result` | filter | — | `src/Services/UserCouponService.php:288` |
| `sirsoft-ecommerce.user_coupon.filter_list_result` | filter | — | `src/Services/UserCouponService.php:71` |
| `sirsoft-ecommerce.user_coupon.filter_product_downloadable_result` | filter | — | `src/Services/UserCouponService.php:810` |
| `sirsoft-ecommerce.user_coupon.filter_public_downloadable_result` | filter | — | `src/Services/UserCouponService.php:312` |
| `sirsoft-ecommerce.user_grade.after_assign` | action | — | `src/Services/MemberGrade/MemberGradeAdminService.php:387` |
| `sirsoft-ecommerce.user_grade.before_assign` | action | — | `src/Services/MemberGrade/MemberGradeAdminService.php:366` |
| `sirsoft-ecommerce.user_mileage.after_balance` | action | — | `src/Services/UserMileageService.php:174` |
| `sirsoft-ecommerce.user_mileage.before_balance` | action | — | `src/Services/UserMileageService.php:156` |
| `sirsoft-ecommerce.user_mileage.filter_balance` | filter | — | `src/Services/UserMileageService.php:172` |
| `sirsoft-ecommerce.wishlist.after_bulk_delete` | action | — | `src/Services/ProductWishlistService.php:208` |
| `sirsoft-ecommerce.wishlist.after_toggle` | action | — | `src/Services/ProductWishlistService.php:43` |
| `sirsoft-ecommerce.wishlist.before_bulk_delete` | action | — | `src/Services/ProductWishlistService.php:204` |
| `sirsoft-ecommerce.wishlist.before_toggle` | action | — | `src/Services/ProductWishlistService.php:39` |
| `sirsoft-ecommerce.wishlist.toggle_validation_rules` | filter | — | `src/Http/Requests/Public/ToggleWishlistRequest.php:64` |
| `sirsoft-marketing.consent.is_consented` | filter | — | `src/Support/MarketingConsentGate.php:75` |
<!-- @generated:hooks-published END -->

<!-- @intent START -->
508종이라는 수에 압도될 필요는 없습니다. 도메인 하나가 같은 4종을 반복하기 때문입니다 —
`before_{동작}`(action) → `filter_{동작}_data`(filter) → 실행 → `after_{동작}`(action), 그리고
FormRequest 쪽 `{동작}_validation_rules`(filter). `brand.*` 19종을 한 번 읽으면 `product` 44 ·
`order` 35 · `coupon` 32 · `category` 28 · `cart` 25 · `shipping_policy` 24 · `brand` 19 ·
`shipping_carrier` 19 · `extra_fee_template` 19 · `label` 17 · `claim_reason` 17 ·
`shipping_type` 15 에 그대로 적용됩니다.

`claim_reason` 은 상세 REST 경로와 환경설정 탭의 일괄 저장 경로가 **같은 훅**을 쏩니다. `shipping_type` 은
상세 REST 경로가 없고 환경설정 탭의 일괄 저장만 생성·수정·삭제 훅을 쏩니다. 일괄 저장은 실제로 바뀐 행에만
`before_update` → `filter_update_data` → `after_update` 를 쏘고(아무것도 고치지 않은 저장은 훅도 쓰기도 없다),
`after_*` 는 트랜잭션이 커밋된 뒤에 나갑니다.

`shipping_type` 의 단건 조회 훅 `before_show`·`after_show`·`filter_show_result` 는 **현재 발화하지 않습니다**(1.4.2 사용 중단) —
위 훅 표에 발화 위치가 실려 있지만 그 메서드를 부르는 경로가 없습니다. 배송유형 목록은 `before_list`·`filter_list_result`·`after_list` 로 받습니다.

상품 저장에는 트랜잭션 **안** 훅이 둘 있습니다(1.3.4, 코어 7.1.5) — `sirsoft-ecommerce.product.before_create_commit(Product, data)`·
`before_update_commit(Product, data, snapshot)`. 트랜잭션 클로저 안 마지막 저장 뒤에 돕니다. 리스너는 `'sync' => true` 로
구독하고, 예외는 상품 저장 전체(옵션·이미지 연결·옮긴 파일 포함)를 되돌립니다. 기존 `after_*` 는 커밋 뒤 그대로입니다.

상품 설명·공통 정보 편집기 **본문 미디어**(1.3.4)는 이 모듈 훅을 따로 두지 않고 코어 공용 훅 `core.content_media.*` 를 씁니다 —
업로드 1건마다 `before_upload`·`filter_upload_file`·`after_upload`, 영구 삭제(소유자 삭제·보존기간 뒤 정리) 직전에만 `before_delete`.
리스너는 두 번째 인자 `ContentMediaContext` 의 `extension = sirsoft-ecommerce`, `documentType = product|common_info` 로 이 모듈의
미디어를 가립니다. 본문에서 빠져 소프트 삭제될 때는 발화하지 않습니다.

그 패턴에서 벗어나는 것이 이 모듈 고유의 확장점입니다:

| 훅 무리 | 수 | 무엇을 열어 주는가 |
|---|---|---|
| `calculation.*` | 18 | 9단계 금액 계산의 단계 사이. 옵션 소계·배송비·쿠폰 적용·최종 결과에 개입할 수 있습니다 |
| `adjustment.filter_restore_promotions` | 1 | 취소 시 이미 적용된 쿠폰·마일리지를 되돌리는 안분 규칙 |
| `payment.*` | 6 | 결제 승인·취소·입금 확인 전후. 본인인증 정책 3종이 이 훅을 target 으로 삼습니다 |
| `checkout.*` | 4 | 주문서 조립과 결제 직전. `checkout.before_payment` 이 구매자측 본인인증 게이트 지점입니다 |
| `stock.*` | 5 | 재고 차감·복원·변동(전 경로) — `stock.after_change` 가 모든 재고 변경을 줄 단위로 알린다. 아래 「재고 변동 이벤트」 참조 |
| `mileage.*` · `user_mileage.*` | 11 | 마일리지 적립·차감·복원·소멸. 장부 연동은 `mileage.after_balance_change(MileageBalanceChange)` 하나로 잔액을 바꾼 거래 1건마다(적립·사용·복원·소멸·차감·관리자 조정·적립 증액, 커밋 뒤, 멱등 재호출·롤백 제외) 받는다(1.4.2). 고객 알림 훅 `mileage.after_restore`(취소·환불 복원, 환불 마일리지 지급, 결제 실패 복원, 추가결제 환급 — 알림 `mileage_restored`)·`mileage.after_expire`(유효기간 소멸만 — 알림 `mileage_expired`, 탈퇴 몰수·회원 삭제는 알리지 않음). 종전 문구의 「소멸」 알림 훅은 없었다 |
| `search.*` · `preset.*` · `search_preset.*` | 12 | 상품 검색 술어와 관리자 검색 프리셋 |
| `claim.exchange.*` · `claim.return.*` · `claim.refund.*` · `claim.cancel.*` | — | 네 유형 신청서의 접수·결제 확정·승인·전이·완료·철회·반려·금액 수정. 전이는 `status_changed` 한 축으로 기록되고, 승인·반려·철회·완료는 구체 훅이 함께 발화합니다 |
| `claim.{type}.before_*` · `claim.{type}.filter_*` | 29 | 신청·수정·전이·철회·상품 단위 전이·완료를 쓰기 **전에** 막거나(action) 입력을 바꾸는(filter) 자리. 아래 「클레임 before·filter 훅」 참조 |
| `claim.{type}.option_status_changed` | 4 | 신청서의 **상품 단위** 전이. 헤더가 따라 움직이지 않는 조합이 있어 층이 다른 사실로 따로 냅니다 — 헤더가 함께 움직인 회차는 두 줄이 남으며 이중 기록이 아닙니다 |
| `order_option.after_sync_status` | 1 | 주문 상태 동기화가 **끌고 간** 상품 전이. 이 경로는 관계 빌더의 raw update 라 `order_option.after_status_change` 를 지나지 않습니다 |
| `order_shipping.tracking_updated` | 1 | 운송장 기록·정정. 전이를 동반하지 않는 정정은 어떤 전이 훅도 지나지 않습니다 |
| `order.tax_invoice_stale_after_cancel` | 1 | 취소가 일어났는데 발급 완료 세금계산서가 남아 있는 상태. 국세청 연동 자동 취소는 코어 범위 밖이라 **누락을 드러내는** 자리입니다 |
| `payment.supports_partial_cancel` | 1 | 이 결제가 부분취소를 지원하는가(filter). 제약을 아는 자리는 PG 플러그인이므로 코어가 수단·PG 조합표를 들지 않습니다 |
| `claim_payment.approve` · `claim_payment.refund` · `claim_payment.void_approval` | 3 | 클레임 추가결제(`CP` 채번)의 PG 승인·환급, 그리고 PG 는 승인했지만 모듈이 금액 불일치로 거절한 승인의 망취소 보상(`void_approval` — 선택 구현, `ClaimPaymentService`) — 결제 플러그인이 구현하는 필터. 계약(인자·반환 키·멱등 규칙)의 단일 출처는 `modules/_bundled/sirsoft-ecommerce/docs/api/claim-payments.md` |
| `claim-image.*` | 3 | 첨부 업로드 파일 검사(filter)와 업로드·삭제 후처리 |
| `personal_payment.*` | 31 | 개인결제(`PP` 채번)의 작성·발송·결제·환불·현금영수증·만료 액션 20개, 검증 규칙 필터 3개, 그리고 결제 플러그인이 구현하는 PG 필터 8개(`approve`·`void_approval`·`refund`·`close_vbank`·`supports_partial_cancel`·`supports_vbank_refund`·`cash_receipt_issue`·`cash_receipt_cancel`). 계약(인자·반환 키·멱등 규칙)의 단일 출처는 `modules/_bundled/sirsoft-ecommerce/docs/api/personal-payments.md` |

### 재고 변동 이벤트 — `stock.after_change` (1.4.2)

재고를 바꾸는 **모든** 경로가 `sirsoft-ecommerce.stock.after_change(array<StockChangeLine> $lines, array $context)` 를 한 작업당
한 번 냅니다. 외부 재고 연동(창고·오프라인 매장·마켓플레이스)이 이 훅 하나로 재고 장부를 맞출 수 있습니다. 종전에는 부분취소·
반품/교환 회수·교환 재발송·재활성·관리자 편집 경로가 재고를 바꾸고도 훅을 내지 않았습니다.

**줄(`Contracts\Catalog\Data\StockChangeLine`, 읽기 전용)**

| 필드 | 뜻 |
|---|---|
| `productOptionId` · `productId` | 식별자. 옵션 id 는 평소 재사용되지 않지만, 데이터를 지우고 다시 설치하면 처음부터 다시 매겨진다 |
| `optionSku` | **변경 시점의 현재 옵션 SKU**(주문 시점 사본이 아님). 비어 있으면 null 이고 유일하지 않다 — 대조용으로만 쓴다 |
| `delta` · `stockAfter` | 부호 있는 변동량(감소는 음수)과 변경 직후 옵션 재고 |
| `direction` | `StockChangeDirection` — deduct · restore · set(관리자·외부가 값을 정함) |
| `reason` | `StockChangeReason` 16종(아래 표) |
| `orderNumber` · `orderOptionId` · `claimType` · `claimId` | 주문·클레임 경로일 때만 |
| `eventKey` | 멱등 키 — 같은 변동을 두 번 처리하지 않도록 구독자가 쓴다 |

| 사유 | 경로 | 멱등 키 |
|---|---|---|
| `order` · `payment` · `manual_paid` · `reactivate` | 주문 생성·결제 완료 차감, 관리자 결제완료 전이, 취소된 주문·줄 되살림, 반품·교환 반려·철회로 원 상태에 돌아간 재고 미차감 줄(지시 1회당 한 묶음) | `{reason}:{uuid}` |
| `cancel` · `partial_cancel` | 전체·부분 취소 복원(취소 신청서), 줄 단위 상태 변경 취소 | 신청서 있음 `cancel:{취소 id}:{주문 옵션 id}`, 없음 `option:{주문 옵션 id}:{uuid}` |
| `refund` | 환불 신청 실행 복원 | `refund:{환불 id}:{주문 옵션 id}` |
| `return` · `exchange_collect` · `claim_manual_restore` | 반품·교환 회수 완료, 관리자 수동 재고 복구 | `claim:{type}:{품목 id}:restore` |
| `exchange_reship` | 교환 재발송 차감(승인 시점) | `exchange_reship:{품목 id}` |
| `admin_create` · `admin_edit` · `admin_delete` · `admin_bulk` | 상품 등록·편집(저장 전 값 대비)·옵션/상품 삭제(삭제 전 재고만큼 감소)·일괄 재고 | `{reason}:{uuid}` |
| `external_adjust` | 다른 확장의 `OptionStock::adjust()` | 그 호출의 멱등 키 |

- **문맥**: `reason`(작업 사유)·`orderId`·`orderNumber`, 외부 조정이면 `externalReason`(호출 확장이 준 사유).
- **시점**: 가장 바깥 작업이 끝날 때, 상품 재고 동기화 **뒤**, 호출부 트랜잭션 **안**. 옵션 여러 개를 바꾼 취소도 훅은 한 번이다.
  변동이 0 이면(이미 차감한 줄의 재차감, 0 에서 멈춘 감소 등) 줄을 만들지 않고, 줄이 없으면 훅을 내지 않는다.
- **sync 와 큐**: `'sync' => true` 구독은 같은 트랜잭션에서 돌아 예외가 그 주문·환불·편집을 되돌린다(쿠폰·마일리지 훅과 같은 규약).
  큐 구독(기본)은 커밋 뒤에만 실리고 롤백되면 실리지 않는다. 큐 리스너도 `StockChangeLine` 객체를 받는다(코어 7.2.2 공개 DTO 직렬화).
- **복원·차감 생애 훅**: 복원 경로는 `stock.before_restore(Order, [], reason)`·`stock.after_restore(Order, lines, reason)` 를 주문당 한 번,
  차감 경로는 `stock.before_deduct(Order, [], reason)`·`stock.after_deduct(Order, lines, reason)` 를 냅니다. 두 번째·세 번째 인자는
  1.4.2 에서 뒤에 더했습니다(첫 인자만 받는 기존 리스너는 그대로 동작). before 의 줄 자리는 쓰기 전이라 늘 빈 배열입니다.
  `StockService::restoreStock(Order)`·`restoreOptionStock()` 은 운영 호출처가 없어 deprecated 입니다.
- 상품 재고는 **활성 옵션 재고 합**입니다. 상품 재고 칸만 바꾸는 일괄 변경(`PATCH admin/products/bulk-stock`)은 활성 옵션이 1개인 상품만
  그 옵션 재고를 바꾸고(admin_bulk 줄), 여러 개인 상품이 섞이면 아무것도 바꾸지 않고 422 를 돌려줍니다.

### 주문 상태 전이 훅 — `order.after_status_change` (1.4.2)

`sirsoft-ecommerce.order.after_status_change(Order $order, ?string $previous, string $target, array $context = [])` 는 주문 상태를 옮기는
모든 경로에서 납니다. 1.4.2 에서 결제 완료(PG·무통장·0원)·결제 실패·전체 취소 경로가 더해졌습니다.

- 4번째 인자 `context` 는 뒤에 더한 선택 인자입니다(3개만 받는 기존 리스너는 그대로 동작). 결제 완료 경로는 `['notified' => true]` 를
  실어 보냅니다 — 그 경로는 결제완료 알림(`order.after_confirm`)을 이미 직접 냈으므로, 상태를 알림으로 바꾸는 구독자는 이 값을 보고
  건너뜁니다(코어 번들의 상태 알림 리스너가 그렇게 합니다).
- 결제 실패는 `order.payment_failed` 앞에, 전체 취소는 `order.after_cancel` 뒤에 `→ cancelled` 로 냅니다. 이미 취소였던 주문은 내지 않습니다.
- 관리자가 결제 전 주문을 결제완료로 옮기면(단건·일괄) 주문마다 `order.after_payment_complete(Order, 전이 전 스냅샷)` 도 냅니다 —
  현금영수증 자동 발급처럼 결제 완료에 붙은 구독자가 관리자 경로에서도 동작합니다.

### 취소·환불 축의 훅 계약

`claim.refund.status_changed` 는 **네 번째 인수로 컨텍스트 배열**을 받습니다. 자동 전이는 한
번의 취소로 `접수 → 승인 → 완료` 세 단계를 실제로 밟는데, 그때마다 알림을 보내면 고객이 문자
3통을 받습니다. 그래서 중간 전이는 `suppress_notification` 을 실어 알림만 끄고 활동 로그는
그대로 남깁니다 — 알림 리스너만 그 플래그를 읽고, 활동 로그 리스너는 읽지 않습니다.
기존 3인수 구독자는 그대로 두어도 됩니다(PHP 는 유저 함수에 인수가 더 넘어와도 오류를 내지
않습니다 — 모자랄 때만 `ArgumentCountError`).

`mileage.restore`·`mileage.refund_credit`·`coupon.restore` 는 환불 실행 트랜잭션 안에서 **PG 환불보다
먼저** 동기 실행되며, 리스너 예외는 삼키지 않고 `OrderCancellationException` 으로 환불 전체를
롤백합니다(PG 는 부르지 않습니다). `mileage.refund_credit`(인자: 금액, 주문, 환불신청서 ID)은 환불
수단이 `points` 일 때 현금 환불액(`refund_amount`)을 회원 원장에 무기한 lot(`refund_credit`)으로
지급하며, 지급 기록이 원장에 남지 않으면 응답한 리스너가 없는 것으로 보고 실패시킵니다. 구독자는
반드시 `'sync' => true` 로 구독합니다.

### 수동 결제 처리·재활성 훅

관리자가 결제 전 주문을 결제완료 이후로 직접 올리거나 취소 주문·상품을 되살리면, 확인 창의 세 항목(재고
차감·사용 마일리지 차감·결제금액 기록)과 재활성 복원이 상태 변경과 **같은 트랜잭션**에서 적용됩니다.

- `mileage.use` 는 재활성 차감일 때 세 번째 인자 `['reason' => 'reactivation']` 를 넘깁니다. 이 차감은
  원장에 `metadata.reason=reactivation` 으로 남아 다음 재활성의 회수 가능액에서 빠집니다. 기존 2인수
  구독자는 그대로 두어도 됩니다. 마일리지 리스너는 `'sync' => true` 로 구독해야 잔액 부족이 상태 변경까지
  되돌립니다.
- `order.after_manual_paid_effects`(인자: 주문, 적용 보고 배열, 복원 전 주문 스냅샷 또는 null)는 **커밋 뒤**,
  해당 항목이 하나라도 있었던 주문마다 1회 발화합니다. 보고에는 진입 경로(`trigger`), 전이 분류, 운영자가
  고른 세 값, 항목별 해당·적용 여부와 금액, 끈 항목(`skipped`), 경고가 실립니다.
- `order.after_reactivation_restored`(인자: 주문, 복원 보고 — 되살린 상품·합계 전후·회수한 쿠폰)는 복원이
  적용된 주문마다 1회 발화합니다. 코어 구독자는 없습니다 — 취소 때 사용 횟수를 돌려준 프로모션 플러그인이
  재활성 때 다시 차감하는 지점입니다.

`payment.refund` 리스너는 결제행 누적·상태가 **이미 저장된** 상태에서 호출됩니다(트랜잭션의 마지막
단계). 리스너 안의 자체 저장(메타 기록 등)은 실패해도 예외를 던지지 마세요 — 돈은 이미 나간 뒤라
예외가 장부만 롤백시킵니다.

PG 가 취소했는지 알 수 없을 때(시간 초과, 응답 대조 불일치)는 `success=false` 와 함께 `error_code` 에
`RefundExecutionService::PG_RESULT_UNKNOWN`(문자열 `PG_RESULT_UNKNOWN`, 1.4.3)을 돌려주세요. 이커머스는 환불을 롤백한 뒤
신청서에 결과 불명 표식을 남기고, 운영자가 PG 관리 화면에서 확인해 「장부만 확정」·「다시 환불」을 고를 때까지 같은
신청서로 PG 를 다시 부르지 않습니다. 다른 실패 코드는 지금처럼 다시 시도할 수 있는 실패입니다. 문자열로 비교하므로
1.4.3 미만 이커머스에서도 리스너는 로드되고, 그 판은 일반 실패로 다룹니다.

### 클레임 훅은 커밋 뒤에 발화합니다

교환·반품·환불신청 서비스와 관리자 클레임 서비스가 내는 `claim.{type}.*` 훅(접수·상태 전이·
상품 단위 전이·금액 수정·상품 단위 처리 안내)과 교환 재발송의 `order_option.after_sync_status` 는
**트랜잭션 커밋 뒤**에 발화합니다(`DB::afterCommit()` — 열린 트랜잭션이 없으면 즉시). 그래서:

- 구독자는 **커밋된 상태**를 읽습니다. 리스너가 던져도 이미 끝난 전이는 되돌아가지 않습니다 —
  그 예외는 호출자에게 전파되지만 도메인 쓰기는 남습니다.
- 뒤이은 쓰기가 실패해 롤백된 전이의 훅은 **발화하지 않습니다**.
- 한 트랜잭션 안의 훅은 등록 순서대로 나갑니다 — 상품 축(`option_status_changed`)이 헤더 축
  (`status_changed`)보다 먼저입니다.

호출자 트랜잭션과 **함께 되돌아가야 하는** 구독(금전 복원 — `'sync' => true`)은 이 훅들이 아니라
금액·쿠폰·마일리지 축의 훅에 붙습니다. 클레임 훅에 롤백 연동이 필요한 쓰기를 걸지 마세요.

### 클레임 before·filter 훅 — 막고 바꾸는 자리

위 after 훅과 반대로, 아래 훅은 **쓰기 전에 동기로** 발화합니다(트랜잭션·잠금 전. 헤더 동기화만
상품 전이 트랜잭션 안). before 리스너가 예외를 던지면 그 동작은 아무것도 쓰지 않고 끝납니다.
막을 때는 `OrderClaimException::blockedByExtension('vendor-name::messages.키', [...])` 를 던지세요 —
도메인 거절이라 화면은 422 와 그 문구를 받고, 일괄 전이는 그 건만 skip 으로 보고하며, 접수 직후의
청구 0원 자동 승인은 접수를 살린 채 신청 상태로 남습니다. 다른 예외는 그 경로들에서 500·일반
실패 문구가 됩니다. `{type}` 은 `exchange` · `return` · `refund` 입니다.

| 훅 | 유형 | 인자 | 발화 지점 / 용도 |
|----|------|------|-----------------|
| `claim.{type}.before_request` | action | `(Order $order, array $payload)` | 신청 접수 직전(`requestExchange`·`requestReturn`·`OrderRefundRequestService::request`). 신청 자격을 확장이 더 좁힌다. 환불 접수는 환불할 돈이 없으면 취소신청서로 끝나지만 입구가 하나라 `claim.refund.*` 한 벌입니다 |
| `claim.{type}.filter_request_data` | filter | `(array $payload, Order $order)` → `array` | 신청 입력 변형. **허용 키**: `items` · `reason_code` · `reason_detail` · `redelivery_address`(교환) |
| `claim.{type}.before_update_request` | action | `($claim, array $payload)` | 승인 전 신청 수정 직전(`updateRequest`) |
| `claim.{type}.filter_update_request_data` | filter | `(array $payload, $claim)` → `array` | 수정 입력 변형. **허용 키**: `reason_code` · `reason_detail` · `redelivery_address`(교환) |
| `claim.{type}.before_status_change` | action | `($claim, ?string $from, string $to, array $context)` | 헤더 전이 직전 — 직접 전이·일괄 전이(건마다)·결제가 잇는 전이·송장 등록이 끄는 전이·**상품이 끌고 간 헤더 동기화**(단계마다, `$context['source'] = 'option_sync'`). `$from` 은 호출 시점 값이고 전이 판정은 잠금 안에서 다시 합니다. 헤더 동기화에서 막으면 그 회차의 상품 전이도 함께 되돌아갑니다 |
| `claim.{type}.filter_status_change_data` | filter | `(array $context, $claim, ?string $from, string $to)` → `array` | 전이 컨텍스트 변형. **허용 키**: `admin_memo` · `reject_reason`. 헤더 동기화 경로에는 없습니다 |
| `claim.{type}.before_withdraw` | action | `($claim)` | 신청자 철회 직전(철회 가능 판정 뒤). 이어지는 전이가 `before_status_change` 를 한 번 더 냅니다 |
| `claim.{type}.before_option_status_change` | action | `($claim, array $items, string $to, array $context)` | 상품 단위 전이 직전. `$items` 는 `[{id, quantity}]`(수량 미지정이면 `null`) |
| `claim.{exchange\|return}.before_complete` | action | `($claim, array $itemIds, ClaimCompletionOptions $options, ?int $processedBy)` | 교환·반품 완료 직전(`completeExchange`·`completeReturn`). `$itemIds` 가 비면 신청서 전체 |
| `claim.{exchange\|return}.filter_complete_options` | filter | `(ClaimCompletionOptions $options, $claim, array $itemIds, ?int $processedBy)` → `ClaimCompletionOptions` | 완료 옵션(상품별 재고 복구 · 환불신청서 접수 여부) 변형. 다른 형을 돌려주면 무시합니다 |
| `claim.refund.before_complete` | action | `(OrderRefund $refund, array $overrides, ?int $processedBy)` | 환불 실행 직전(`executeRefund` — 잠금·PG 호출 전). 막으면 돈이 나가지 않습니다 |

**filter 가 바꿀 수 없는 값.** 필터 결과에서는 허용 키만 가져오고 나머지는 원래 값으로 되돌립니다
(필터가 새로 넣은 키도 버립니다 — `Services/Concerns/GuardsClaimFilterResults`). 되돌리는 값과 이유:

- 신청자(`requested_by`)·처리자(`processed_by`) — 소유권과 행위자 기록. 바뀌면 비회원 신청이 회원
  소유로 넘어가거나 활동 로그의 처리자가 달라집니다.
- 접수 창구 축(`refund_source_type` · `branch` · `gate_statuses` · `user_selectable_reason_only` ·
  `pg_already_settled` · `auto_advance`) — 고객 창구 접수가 운영자 축으로 자격을 넓히거나 PG 왕복을
  건너뜁니다.
- 돈의 경로(`charge_method` · `refund_priority` · `refund_bank`) — 청구·환불 수단과 송금 계좌.
- 목표 상태 — 호출층이 미수납 게이트(승인 → 결제 요청 우회)·종결 정산(반려·철회 → 돈 닫기)을 그
  값으로 이미 판정했습니다. 필터 인자로 넘기지만 바꾸게 두지 않습니다. 알림 억제 플래그도 되돌립니다.
- 금액 — 입력으로 받지 않고 서버가 대상·사유로 계산합니다. 환불 실행 본문(`$overrides`)은 금액
  그 자체라 `claim.refund.before_complete` 에 필터를 두지 않았습니다.

허용 키도 무검증으로 쓰이지 않습니다 — 필터 **뒤에** 고객 입력과 같은 검증(사유 해석, 잠금 안 수량
가드, 재발송지 국가 불변, 배송비·회수비 재산정)을 그대로 지납니다. 그래서 필터가 사유를 판매자
귀책으로 바꾸면 청구액도 그 사유로 다시 산정됩니다.

상품 단위 전이(`before_option_status_change`)·철회·헤더 동기화·환불 실행에 필터가 없는 것은 바꿀 자유
입력이 없거나(대상 행·목표 상태는 운영자 판단이자 게이트가 잰 값) 바꾸면 헤더와 상품이 갈리기
때문입니다. 취소신청서(`claim.cancel.*`)의 막는 자리는 취소 파이프라인의 `order.before_cancel` 과
위 `claim.refund.before_request` 입니다. 교환·반품 완료가 스스로 접수하는 차액·환불 신청서는
`claim.refund.before_request` 를 지나지 않습니다 — 그 자리는 `claim.{exchange|return}.before_complete` 입니다.

### 상품 행 송장·선교환·판매자 접수 훅

송장은 **상품 행마다** 있습니다(교환 행은 회수·재발송, 반품 행은 회수). 헤더 송장 칸은 없습니다 —
`order_exchanges`·`order_returns` 의 송장 컬럼을 읽던 확장은 행(`order_exchange_options`·
`order_return_options` 의 `{collection|redelivery}_carrier_id`·`_tracking_number`)을 읽어야 합니다.
`{type}` 은 `exchange` · `return` 이고, `$direction` 은 `collection` · `redelivery`(교환만) 입니다.

| 훅 | 유형 | 인자 | 발화 지점 / 용도 |
|----|------|------|-----------------|
| `claim.{type}.before_tracking_update` | action | `($claim, string $direction, array $items, array $tracking)` | 「송장만 저장」·전이 본문 송장 쓰기 직전(잠금 전, 동기). `$items` 는 `[{id, quantity}]`, `$tracking` 은 `{carrier_id, tracking_number}`. 막으면 아무 행도 쓰지 않습니다 |
| `claim.{type}.filter_tracking_update_data` | filter | `(array $input, $claim, string $direction)` → `array` | 송장 값 변형. **허용 키**: `carrier_id` · `tracking_number`. 필터 뒤에 반쪽 송장·길이·회수지 혼합 검증을 그대로 지납니다 |
| `claim.{type}.after_tracking_update` | action | `($claim, string $direction, array $changes, array $context)` | 커밋 뒤. `$changes` 는 송장이 새로 생기거나 바뀐 행. 송장 등록 알림(`{type}_{direction}_tracking_registered`)이 여기서 나가며, 같은 요청에서 헤더가 회수중·발송중으로 바뀌면 상태 알림이 운송장 줄을 싣고 이 알림은 억제됩니다. 운송장 줄은 운송장마다 「택배사 · 운송장 · 상품명(옵션) × 수량」 한 줄입니다 |
| `claim.{type}.after_tracking_deliver` | action | `($claim, string $direction, int $carrierId, string $trackingNumber, array $result)` | 운송장 단위 [도착 처리] 커밋 뒤. `$result` 는 `{succeeded: int[], skipped: int[]}` |
| `claim.exchange.before_mode_change` | action | `(OrderExchange $exchange, string $from, string $to)` | 일반 교환 ↔ 선교환 전환 직전(동기). 막으면 방식이 바뀌지 않습니다. 바꿀 값이 방식 하나라 filter 는 두지 않았습니다 |
| `claim.exchange.after_mode_change` | action | `(OrderExchange $exchange, string $from, string $to, ?int $by)` | 전환 커밋 뒤 |
| `claim.exchange.collection_overdue` | action | `(OrderExchange $exchange, int $overdueDays)` | 선교환 반송 기한을 넘긴 신청서마다 **한 번**(배치 `sirsoft-ecommerce:claims:notify-overdue-collections`). 관리자 알림이 여기서 나갑니다. 돈 청구는 쇼핑몰 밖 일입니다 |
| `claim.{type}.after_stock_restore` | action | `($claim, array $restored, ?int $processedBy)` | 완료 뒤 뒤늦은 재고 복구(관리자 [재고 복구]) 커밋 뒤. `$restored` 는 `[{id, quantity}]`(복구한 행과 수량) |
| `claim.{exchange\|return\|refund}.request_updated` | action | `($claim, array $changes, array $context)` | 신청 내용 수정(고객 수정 · 운영자 대리 수정 S15) 커밋 뒤, **실제로 바뀐 항목이 있을 때만**. `$changes` 는 `[필드 => {before, after}]` — `reason_code` · `fault_type` · `reason_detail` · `claim_shipping_fee` · `total_charge_amount` · `charge_method`. 환불 계좌(`refund_bank`)·교환 재발송지(`redelivery_address`)는 개인정보라 `{before: null, after: null, masked: true}` 로 바뀐 사실만 싣습니다. `$context` 는 `{operator: bool, processed_by: ?int}`(운영자 대리 수정 여부 · 인증 사용자 ID). 활동 로그(`claim_{type}.request_update`)가 여기서 남습니다 |

**접수 출처 컨텍스트.** `claim.{exchange|return}.requested` 는 세 번째 인수로 `['source' => 'admin'|'customer']`
를 받습니다. 판매자가 주문 상세에서 대신 접수한 신청서(`requested_by_admin`)는 `admin` 입니다 — 이 신청서는
고객이 고치거나 철회할 수 없고, 접수 알림 본문에 `request_origin_notice` 가 실립니다. 관리자 취소·환불
접수는 환불신청서의 `refund_source_type = admin` 으로 구분합니다(`claim.refund.requested` 의 인수는 그대로).
기존 2인수 구독자는 고치지 않아도 됩니다.

### 결제수단 능력 선언 — `settings.filter_available_payment_methods`

이 필터로 결제수단을 등록하는 플러그인은 `defaults` 에 **능력 키**를 함께 선언합니다. 코어 builtin
8종은 `PaymentMethodEnum` 에서 파생하지만 확장 수단은 enum case 가 없어 능력을 물을 곳이 카탈로그
선언뿐입니다. 능력 질의의 단일 출처는 `PaymentMethodResolver` 이며 폴백은
`카탈로그 선언 → enum(builtin) → 안전한 기본값` 순입니다.

| 능력 키 | 뜻 | 미선언 시 기본값 |
|---|---|---|
| `needs_pg` | PG 결제창이 필요한가 | `true` (오판 비용이 반대 방향에서 더 큼) |
| `pg_locked` | 관리자가 다른 PG 로 바꿀 수 없는가 | `false` |
| `refund_method` | 대응 환불 수단 (`pg` · `bank` · `points`) | PG 필요 여부로 판정 |
| `customer_selectable` | 고객이 주문서에서 직접 고를 수 있는가 | `point`·`deposit`·`free` 외 `true` |
| `cash_equivalent` | 현금영수증 발급 대상인가 | enum 규칙 |
| `auto_approve_refund` | **사람의 개입 없이 환불이 집행되는가** | `false` |
| `embedded_pg_provider` | 이 결제수단으로 결제하면 결제 행 `embedded_pg_provider` 에 남는 **간편결제사 이름** (문자열, 예: `카카오페이`). 결제수단 칸이 코어 값으로 저장되는 PG 별칭(`core_payment_method` 선언 수단)의 간편결제에만 선언 | 없음 (1.4.1) |

**결제할 것이 없는 주문의 결제수단** — 남은 결제액이 0 이고 적립금으로 충당한 것도 없는 주문(0원 상품·전액
할인)은 주문서가 보낸 수단(기본 선택 카드 등)과 무관하게 서버가 `free` 로 기록합니다(1.3.5). 적립금으로 전액
낸 주문은 고른 수단을 그대로 둡니다 — 환불 수단 판정(`refund_method`)이 그 값을 씁니다.

`auto_approve_refund` 의 기본값만 `needs_pg` 와 반대 방향입니다 — 오판의 비용이 비대칭이기
때문입니다. 자동으로 잘못 완료하면 돈이 나가기 전에 "환불 완료" 가 찍혀 이중 환불로 이어지고,
반대로 멈추면 운영자가 승인 버튼을 한 번 더 누르면 됩니다. PG 결제취소 API 가 그 자리에서 환불을
끝내는 수단(카드·간편결제)만 `true` 로 선언하고, 고객 환불계좌를 받아 사람이 송금해야 끝나는
수단(가상계좌·계좌이체·휴대폰·편의점 등)은 선언하지 않거나 `false` 로 둡니다.

선언한 수단은 관리자 환경설정 > 클레임 정책 탭의 '환불 자동 승인 결제수단' 목록에 `PG 즉시 환불`
배지와 함께 나타나고, 운영자가 아직 결정한 적 없으면 목록에 자동 합류합니다(`modules/_bundled/sirsoft-ecommerce/docs/settings.md`
의 `claim.auto_approve_refund_payment_methods` 참조). 선언하지 않으면 그 수단의 환불은 결제완료
상품이라도 `requested` 에서 멈춰 운영자 승인을 기다립니다 — 돈이 새지는 않지만 자동 전이가 없으므로,
즉시 환불이 가능한 수단이라면 반드시 선언합니다.

**관리자 주문 목록 결제수단 필터와 PG 별칭 (1.4.1)** — PG 별칭(카탈로그에 있고 `core_payment_method` 가 id 와 다르며
`pg_provider` 가 있는 수단, 예: `toss_kakaopay`)은 주문 생성 때 코어 값(`card`)으로 저장되므로 id 로는 찾을 수 없습니다.
`PaymentMethodResolver::orderListFilterClauses()` 가 선택 id 를 결제 행 조건으로 풉니다 — 간편결제 별칭은
`payment_method = core AND pg_provider = P AND embedded_pg_provider = E`, 비간편결제 별칭은 `payment_method = core AND
pg_provider = P` 에서 같은 코어의 **활성** 간편결제 별칭이 찾는 주문을 빼고, 코어 값·확장 자기 id 는 `payment_method = id`
에서 같은 방식으로 뺍니다. 비활성 별칭의 주문은 코어 값 필터에 남아 반드시 어느 선택지로든 찾을 수 있습니다. 목록·건수·엑셀
내보내기가 같은 조건입니다. 간편결제 구분은 실제 결제 결과 기준이라, 통합결제창에서 카카오페이로 결제한 카드 별칭 주문도
카카오페이 별칭으로 찾아집니다.

`claim.cancel.*` 3종은 활동 로그 리스너에만 등록합니다. **알림 리스너에는 등록하지 않습니다** —
같은 사건을 환불 알림이 이미 대표하므로, 등록하면 한 건에 알림이 두 번 갑니다.

`core.module_settings.after_save` 는 이 모듈이 발행하지만 **코어 이름공간**입니다 — 환경설정
저장 후 캐시를 비우는 리스너들이 이 훅으로 붙습니다.

훅 이름이 상수·변수로 조립되는 호출이 5곳 있어 표에 위치가 다 실리지 않습니다. 그 자리를 정확히
알아야 하면 소스에서 `HookManager::` 호출부를 직접 확인합니다.

`sirsoft-ecommerce.order.before_prune`(보존일) / `.after_prune`(보존일, 건수)는 종결 주문 개인정보
보유기간 핸들러가 코어 prune 훅 규약(7.0.7)에 따라 발행합니다. **`--dry-run` 에서는
발행하지 않습니다.** 삭제 방식이면 주문을 영구 삭제한 뒤(트랜잭션 커밋 후) 주문마다 관리자 삭제와 같은
`sirsoft-ecommerce.order.after_delete`(주문 모델)를 발행합니다 — 주문 활동 로그가 「주문 삭제」를 남기고,
주문 삭제에 반응하는 확장은 같은 훅으로 자기 자료를 정리합니다. 구독자가 받는 시점에 주문 행은 이미
없으므로 모델은 메모리 값으로만 읽습니다. `order.before_delete` 는 발행하지 않습니다 — 관리자 요청을
전제한 사전 검사를 무인 배치에 걸지 않습니다(게시판 보유기간 삭제와 같은 판단). 익명화 방식은 주문마다
`sirsoft-ecommerce.order.after_anonymize`(주문 ID)를 익명화와 같은 트랜잭션 안에서 발행합니다.

**관리자 주문 목록 결제수단 칸**은 결제 플러그인에게 두 접합면을 엽니다. 이 모듈은 PG 를 모르므로
컬럼을 넘겨주지 않습니다 — 플러그인이 컬럼 배열을 `inject_props` 로 덮으면 이 모듈의 컬럼 개선이
그 사본에 묻혀 사라지고, 여러 플러그인이 덮으면 우선순위가 가장 높은 하나만 남습니다.

| 접합면 | 종류 | 쓰임 |
|---|---|---|
| `admin_order_list_payment_method_badges` | 레이아웃 확장점 (셀 템플릿 안) | 라벨 아래 덧붙이는 표시(테스트 결제 배지). 주입 컴포넌트는 `row` 를 읽고 자기 주문에만 보이게 조건을 건다 |
| `sirsoft-ecommerce.order.filter_payment_method_display_label` | filter (`?string $label, OrderPayment $payment`) | 간편결제 원 수단처럼 PG 만 아는 결제수단 이름. 주문 목록 응답과 주문 상세 결제 응답(관리자 주문 상세·관리자 클레임 상세의 주문 결제 카드·마이페이지 주문 상세, 1.4.1)의 `payment_method_display_label` 이 되고, 화면은 없으면 `payment_method_label` 을 쓴다. 해석은 `OrderPayment::paymentMethodDisplayLabel()` 한 곳 |

필터 구독자는 자기 결제(`pg_provider`)가 아니거나 앞선 구독자가 이미 채운 값이면 받은 값을 그대로
돌려줘야 합니다 — 한 목록에 여러 PG 의 주문이 섞입니다.

**상품 문의 게시판 위임(`inquiry.*`)** 은 이 모듈이 정의하고 게시판 모듈이 답하는 계약입니다. 두 모듈은
서로를 의존성으로 선언하지 않으므로 이 모듈은 게시판의 번역 키·모델·클래스 이름을 쓰지 않습니다 —
필요한 값은 훅 반환값으로 받습니다(글 ID·글 모델 타입 `inquirable_type`·게시판 설정·비밀글 열람 판정
`can_view_secret`). 비밀 문의의 제목 자리 문구도 자기 문구(`inquiries.secret_post_title`)를 씁니다.
운영 경로 9개 외에 샘플 시더 전용 2개가 있습니다 — 시더가 게시판 글을 직접 만들지 않도록 게시판이 답합니다.

문의의 비밀 여부가 바뀌면 `sync_secret` 으로 답변도 맞추라고 요청합니다. 상품 문의 화면과 게시판 글 수정 화면이 모두
이 경로를 지납니다. 게시판 대신 다른 저장소로 문의를 받는 확장도 답변을 맞추려면 이 필터에 답해야 합니다.

| 훅 | 인자 | 동작 |
|---|---|---|
| `sirsoft-ecommerce.inquiry.sync_secret` | `null, int $postId, bool $isSecret, ?string $previousTitle` | 비밀로 바뀌면 하위 글을 모두 비밀로, 공개로 바뀌면 상품 화면에 보이는 답변 1건만 공개로 바꾼다. 문의 제목을 이어받은 `Re:` 제목은 새 제목으로 맞춘다(`$previousTitle` 은 바뀌기 전 제목). 바꾼 답변 수를 돌려준다. 글 수정 트랜잭션 안에서 불리므로 예외를 던지면 문의 수정까지 되돌아간다 — 실패를 삼키면 비밀 문의의 답변이 공개로 남는다 |

| 샘플 시더 훅 | 인자 | 기대 반환 |
|---|---|---|
| `inquiry.seed_sample_post` | `(null, string $slug, array $question, ?array $reply)` — question: title·content·user_id·author_name·password(평문)·is_secret·created_at / reply: content·user_id·created_at | `['post_id' => int, 'inquirable_type' => string]` (`inquiry.create` 와 같은 모양) · 생성 뒤 게시판 글 수와 질문의 답변 수를 다시 센다 |
| `inquiry.purge_sample_posts` | `(0, string $slug, array<string, int[]> $inquirables)` — 피벗에 기록된 타입별 글 ID 묶음 | 영구 삭제한 글 수 — 넘겨받은 게시판 글 타입의 글과 그 글의 답변만(같은 게시판 안). 그 글들의 댓글·첨부(저장소 파일 포함)·반응·스크랩도 지우고 게시판 글·댓글 수를 다시 센다. 운영자가 실제 문의에 단 답변은 남는다 |

**비회원 주문 알림의 수신 전화번호**: 주문 알림 6종(`order_confirmed`·`order_pending_deposit`·`order_shipped`·
`order_delivered`·`order_completed`·`order_cancelled`)은 비회원 주문이면 주문자 연락처를 extract_data 의
data 에 코어 표준 키(`GenericNotification::RECIPIENT_PHONE_KEY`)로 싣습니다. 문자·알림톡 채널은 이 모듈의
주문 모델을 읽지 않고 그 키만 읽습니다. 연락처가 없거나 회원 주문이면 키를 넣지 않습니다.

### 내보내기 — 형식·유형·항목을 더하는 방법

내보내기는 「무엇을(유형·항목)」과 「어떻게 쓰는가(형식)」를 나눠 둡니다. 기본은 CSV 한 형식과 주문내역·상품내역·마일리지
내역 세 유형이고, 다른 확장(플러그인)은 아래 필터로 더하거나 바꿉니다. 이 모듈의 코드를 고칠 필요가 없습니다.

```text
ExportService ──► ExportTypeRegistry ──► Order/Product/MileageExportType ──► 각 Repository::newExportQuery(요청자 범위)
     │        └─► ExportFormatRegistry ──► CsvExportFormat ──► CsvExportWriter (BOM·CRLF·수식 무력화)
     │        └─► ModelDeclarationRegistry ──► Declarations\*Declaration (컬럼 → 값 종류·개인정보·합계 / 제외 사유)
     ▼
GenerateExportJob(큐) 가 행을 청크로 읽어 작성기에 한 줄씩 넘긴다 — 메모리에 쌓지 않는다
```

**새 파일 형식(예: XLSX)** — `Exports\Contracts\ExportFormatInterface` 를 구현하고 `sirsoft-ecommerce.export.registered_formats`
필터에서 `[키 => 형식 인스턴스]` 배열에 더합니다. 형식은 키·라벨 키·확장자·MIME·형식 버전과 `createWriter($absolutePath)` 만
책임지고, 작성기(`ExportWriterInterface`)는 머리 줄·행·합계 행을 **받는 즉시** 파일에 씁니다(10만 행도 메모리가 일정해야 한다 —
`ExportScaleTest`). 열·값·개인정보 가림은 엔진이 정해 넘기므로 형식은 셀 값을 바꾸지 않습니다. 등록되면 내보내기 창의 「파일
형식」 선택지와 요청 검증(`format`)에 자동으로 나타납니다. `ExportFormatInterface` 가 아닌 값은 경고 로그를 남기고 무시합니다.

```php
// 플러그인 리스너 — HookListenerInterface::getSubscribedHooks()
'sirsoft-ecommerce.export.registered_formats' => ['method' => 'addXlsx', 'type' => 'filter'],

public function addXlsx(array $formats): array
{
    $xlsx = new XlsxExportFormat;           // implements ExportFormatInterface
    $formats[$xlsx->key()] = $xlsx;

    return $formats;
}
```

**새 유형** — `Exports\Contracts\ExportTypeInterface`(공통 구현은 `Exports\Types\AbstractExportType`)를 구현해
`sirsoft-ecommerce.export.registered_types` 필터로 더합니다. 유형은 「어떤 행을, 어떤 필드로」를 책임지며, 행을 고르는
조건(`query()`)은 그 유형의 **목록 화면과 같은 필터·권한 범위**여야 합니다 — 어긋나면 화면 건수와 파일 행 수가 조용히
달라집니다. 기본 세 유형은 각 Repository 의 `newExportQuery($filters, $ids, $requester)` 를 부릅니다(큐 작업에는 로그인
사용자가 없어 범위를 요청자로 판정한다). `readPermission()` 은 파일을 받을 때도 다시 보는 원본 조회 권한입니다.

**새 모델 선언·항목** — 내보낼 컬럼은 모델이 아니라 선언 클래스(`Exports\Declarations\ModelDeclaration` 구현)가 갖습니다.
`fields()` 는 컬럼 → `type`(string·integer·money·datetime·translatable…)·`personal`(개인정보 여부)·`summable`, `excluded()` 는
내보내지 않는 컬럼 → 사유이고, 모델의 모든 컬럼은 둘 중 한 곳에만 있어야 합니다(스키마 동기화 테스트가 잡는다). 다른 확장의
모델은 `sirsoft-ecommerce.export.declarations` 필터로 선언 클래스를 더하고, 이미 있는 유형에 항목만 더하려면
`sirsoft-ecommerce.export.{orders|products|mileage}.fields`(인자: 필드 배열·행 단위) 필터에서 `ExportField` 를 덧붙입니다.
`personal: true` 항목은 개인정보 권한이 있는 운영자에게만 보이고, 고르면 다운로드 사유가 필수입니다.
다국어 항목은 실행 문맥(`ExportRunContext`)의 언어로 고르고, 그 언어 값이 비면 문맥의 대체 언어 — 사이트 기본 언어(`app.site_locale`, 데이터 언어에 없으면 첫 데이터 언어) — 값으로 채웁니다. 번역 문구용 `app.fallback_locale` 은 쓰지 않습니다.

**행 가공·요청 가공** — `sirsoft-ecommerce.export.filter_row`(파일 한 행의 셀)와 `filter_request_data`(저장 전 요청 본문)로
값을 바꿀 수 있고, 생애주기는 `export.after_*` 액션(요청·시작·완료·실패·다운로드·삭제·만료·다시 요청)으로 받습니다. 이
모듈의 활동 로그와 완료·실패 알림도 같은 액션을 구독해 붙입니다.

**주문 내보내기 조건 바꾸기** — `sirsoft-ecommerce.order.filter_export_params`(1.4.2) 는 주문내역 유형이 행을 고르기 직전에
목록 검색 조건 배열을 넘겨 받습니다(결제수단 조건 풀이보다 앞). 건수 추정(estimate)과 내보내기 작업 생성 때 **각 1회씩**
불리므로, 같은 입력에 같은 값을 돌려주는 멱등 필터로 작성합니다 — 두 번 불렸을 때 조건이 두 번 덧붙으면 추정 건수와
파일 행 수가 어긋납니다. 1.4.1 까지는 부르는 곳이 없는 `OrderService::getForExport()` 에서만 났습니다.

### 주문서 항목 집합 — 주문서에 항목을 더하는 방법

주문서에서 받는 주문자와 배송지 항목은 항목 집합 `sirsoft-ecommerce.order_contact` 에 모입니다. 운영자는 이커머스 환경설정의
주문 설정 탭에서 이 집합의 표를 보고 사용과 필수를 바꾸며, 항목을 직접 추가할 수도 있습니다. 표는 코어 공용 항목 API
(`/api/admin/field-sets/sirsoft-ecommerce.order_contact/fields`)를 그대로 쓰고 권한만 이커머스 설정 권한
(`sirsoft-ecommerce.settings.read`, `sirsoft-ecommerce.settings.update`)입니다.

| 갈래 | 항목 | 사용과 필수 |
|---|---|---|
| 잠긴 항목 | 주문자 이름과 연락처, 수령인 이름과 연락처, 배송 주소 | 늘 사용, 늘 필수. 운영자도 다른 확장도 바꿀 수 없습니다 |
| 설정 가능한 기본 항목 | 주문자 이메일(`orderer.email`), 상세 주소(`shipping.address_detail`), 배송 메모(`shipping_memo`) | 운영자가 정합니다. 비회원 주문의 주문자 이메일은 설정과 무관하게 늘 필수입니다 |
| 추가 항목 | 운영자가 추가한 항목, 다른 확장이 기여한 항목 | 운영자가 정합니다. 기여한 확장이 `locks` 로 잠근 속성은 사유와 함께 잠깁니다 |

**다른 확장이 항목을 기여하려면** 자기 `getFields()` 에 `field_set` 을 이 집합으로 적어 선언합니다. manifest 의 `dependencies` 에
`sirsoft-ecommerce` 를 적어야 하며, 이커머스가 꺼져 있으면 그 항목은 만들어지지 않습니다.

```php
public function getFields(): array
{
    return [[
        'field_set' => 'sirsoft-ecommerce.order_contact',
        'key' => 'giftwrap_message',            // 자기 확장 식별자의 밑줄 표기로 시작
        'type' => 'text',                        // 파일과 이미지를 뺀 유형
        'storage' => 'value',                    // 공용 값 테이블. 자기 저장소에 두려면 'handler' + storage_target
        'name' => ['ko' => '선물 포장 문구', 'en' => 'Gift wrap message'],
        'enabled' => true,
        'required' => false,
        'ui' => ['group' => 'orderer'],          // 'orderer' 면 주문자 구획, 그 밖은 배송지 구획
    ]];
}
```

| 무엇 | 약속 |
|---|---|
| 요청 키 | `extra_fields.{항목 키}` (주소 유형은 그 아래 하위 키). 기여 확장이 따로 요청 키를 만들지 않습니다 |
| 검증 | 주문 생성 요청이 항목 엔진의 규칙을 합칩니다. 필수 누락은 422 이고 오류 키가 `extra_fields.{항목 키}` 입니다 |
| 저장 | 주문 저장과 같은 트랜잭션에서 저장합니다. 공용 값 테이블의 소유자 종류는 `ecommerce_order`, 소유자 ID 는 주문 ID 입니다 |
| 화면 | 주문서 응답의 `order_fields.orderer`, `order_fields.shipping` 에 항목 계약으로 실려 주문서가 그립니다. 값은 주문 응답의 `extra_fields`(`[{ key, label, section, display_value }]`)로 나가 주문 완료, 주문 상세, 관리자 주문 상세가 보입니다 |
| 지운 항목 | 운영자가 항목을 지우면 값 행도 지워지지만, 주문을 저장할 때 주문 행 `order_meta.extra_fields_snapshot` 에 남긴 이름(언어별)과 보기용 글자로 지난 주문의 `extra_fields` 에 계속 나옵니다 |
| 주문 뒤의 수정 | 배송 전(`OrderStatusEnum::isBeforeShipping()`)까지 관리자, 주문한 회원, 주문 조회로 확인한 비회원이 `PUT …/extra-fields` 로 고칩니다. 규칙은 주문서와 같고 필터 `sirsoft-ecommerce.order.extra_fields_validation_rules` 로 더할 수 있습니다. 수정 칸의 값은 주문 응답의 `extra_fields_form` 입니다. 앞뒤로 훅 `sirsoft-ecommerce.order.before_update_extra_fields`(주문, 입력)·`after_update_extra_fields`(주문, 바뀐 값)가 납니다 |
| 주문 내보내기 | 항목마다 열 `extra_fields.{항목 키}` 가 생깁니다. 손님이 적은 값이라 모두 개인정보 열입니다. 이미 지운 항목의 열은 없습니다 |
| 파기 | 주문 보유기간 처리(익명화, 삭제)와 주문 삭제가 값 테이블의 값과 그 스냅숏을 함께 지웁니다. 핸들러 저장이면 핸들러의 `purge()` 가 불립니다 |
| 요청 시점 조정 | 필터 `core.field.filter_definitions` 에서 집합 식별자가 이 집합이고 문맥의 `surface` 가 `checkout` 일 때 항목 사본을 더하거나 빼거나 고칠 수 있습니다. 문맥의 `extra.is_guest` 가 비회원 주문인지 알립니다 |

잠긴 항목은 기여나 필터로 사용과 필수를 바꿀 수 없습니다. 주문 요청의 고정 규칙이기 때문입니다. 규칙을 더하려면 기존 검증 필터
`sirsoft-ecommerce.order.create_validation_rules` 를 씁니다. 이 필터는 항목 규칙이 합쳐진 뒤에 돕니다.

### 주문과 클레임 요청의 검증 필터 8개

훅이 없던 요청 8개가 `rules()` 끝에서 자기 필터를 부릅니다. 인자는 `(array $rules, FormRequest $request)` 이고 규칙 배열을 돌려줍니다.

| 요청 | 필터 |
|---|---|
| 비회원 주문 조회 | `sirsoft-ecommerce.guest_order.verify_validation_rules` |
| 비회원 배송지 수정 | `sirsoft-ecommerce.guest_order.shipping_address_validation_rules` |
| 교환 신청 | `sirsoft-ecommerce.exchange.store_validation_rules` |
| 클레임 수정 | `sirsoft-ecommerce.claim.update_validation_rules` |
| 클레임 미리보기 | `sirsoft-ecommerce.claim.preview_validation_rules` |
| 관리자 교환 접수 | `sirsoft-ecommerce.admin_exchange.store_validation_rules` |
| 관리자 클레임 대리 수정 | `sirsoft-ecommerce.admin_claim.update_on_behalf_validation_rules` |
| 관리자 주문 수정 | `sirsoft-ecommerce.order.update_validation_rules` |

### 후기 승인·판매자 알림·문의 게시판 훅 (1.4.3)

| 훅 | 형태 | 인자 | 언제 |
|---|---|---|---|
| `sirsoft-ecommerce.review.after_status_change` | action | `ProductReview $review, string $old, string $new, array $context` | 후기 상태가 **실제로 바뀐** 뒤 후기마다 한 번. `$context['source']` 는 관리자 처리면 `admin`, 승인된 후기에 사진을 더해 승인 대기로 돌아가면 `photo_added`. 이관으로 들어온 후기에는 나지 않는다 |
| `sirsoft-ecommerce.order.after_seller_notify` | action | `Order $order, string $email, int[] $orderOptionIds` | 새 주문에서 판매자 이메일마다 한 번. 관리자 신규주문 알림(`order.after_admin_notify`)과 같은 시점이다. `$orderOptionIds` 는 그 판매자의 주문 상품만 담는다 |
| `sirsoft-ecommerce.inquiry.ensure_board` | filter | `?string $slug, array $options` (`slug` = 권장 주소 이름 `product-inquiry`) | 상품 문의 게시판 연결이 비었을 때. 쓸 게시판의 주소 이름을 돌려주면 설정에 저장한다. 답하는 확장이 없거나 만들지 못하면 `null` |

### 추가 정보를 입력하지 않은 회원에게 열어 두는 쓰기 라우트

코어는 비어 있는 필수 회원 항목이 있는 회원의 쓰기 요청을 403 `required_fields_pending` 으로 거부합니다. 이 모듈은 필터
`core.required_fields.filter_exempt_routes` 로 결제 취소 기록(`orders.cancel-payment`), 클레임 추가 결제 승인
(`user.claim-payments.approve`), 결제 통화 전환(`user.currency.update`), 배송국가 전환(`user.shipping-country.update`)을
열어 둡니다. 주문, 장바구니, 리뷰, 문의, 클레임 신청과 결제 시작처럼 새 거래를 만드는 요청은 막힙니다.
결제 플러그인은 자기 결제 결과 처리 라우트를 같은 필터로 보탭니다.
<!-- @intent END -->

## 구독 훅

<!-- @generated:hooks-subscribed START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 훅 이름 | 유형 | 리스너 | 메서드 | 우선순위 |
|---|---|---|---|---|
| `core.activity_log.filter_description_params` | filter | `ActivityLogDescriptionResolver` | `resolveDescriptionParams` | 10 |
| `core.activity_log.filter_description_params` | filter | `ExportActivityLogDescriptionResolver` | `resolveDescriptionParams` | 10 |
| `core.auth.after_login` | action (미선언) | `MergeCartOnLoginListener` | `handle` | 20 |
| `core.auth.after_register` | action (미선언) | `AssignDefaultCurrencyOnRegisterListener` | `handleRegister` | 20 |
| `core.auth.after_register` | action (미선언) | `AssignDefaultShippingCountryOnRegisterListener` | `handleRegister` | 20 |
| `core.auth.after_register` | action (미선언) | `GrantSignupCouponListener` | `handleRegister` | 30 |
| `core.auth.after_register` | action (미선언) | `GrantSignupMileageListener` | `handleRegister` | 30 |
| `core.auth.after_register_activated` | action (미선언) | `GrantSignupCouponListener` | `handleActivated` | 30 |
| `core.auth.after_register_activated` | action (미선언) | `GrantSignupMileageListener` | `handleActivated` | 30 |
| `core.field.filter_definitions` | filter | `UserPreferenceFieldDefinitionListener` | `fillPreferenceOptions` | 20 |
| `core.frontend.filter_app_config` | filter | `InjectAppConfigDeviceListener` | `injectDeviceFlags` | 20 |
| `core.module_settings.after_save` | action (미선언) | `SeoSettingsCacheListener` | `onModuleSettingsSave` | 20 |
| `core.module_settings.before_save` | action (미선언) | `SeoSettingsCacheListener` | `rememberSitemapToggles` | 20 |
| `core.module_settings.filter_frontend_settings` | filter | `StripBusinessInfoWhenHiddenListener` | `filterFrontendSettings` | 10 |
| `core.modules.after_activate` | action (미선언) | `EnsureInquiryBoardOnModuleActivateListener` | `onModuleActivated` | 50 |
| `core.notification.filter_default_definitions` | filter | `EcommerceNotificationDataListener` | `contributeDefaultDefinitions` | 20 |
| `core.notification_definition.filter_hidden_type_prefixes` | filter | `EcommerceNotificationDataListener` | `hideCouponIssuedTypes` | 20 |
| `core.permission.filter_self_scope_access` | filter | `CategoryManagerScopeListener` | `allows` | 10 |
| `core.permission.filter_self_scope_query` | filter | `CategoryManagerScopeListener` | `extendQuery` | 10 |
| `core.permission.scope_enforcement_ledger` | filter | `EcommerceScopeLedgerListener` | `addLedgerEntries` | 10 |
| `core.privacy.notice_sections` | filter | `PrivacyRetentionListener` | `addOrderNoticeSection` | 20 |
| `core.privacy.retention_handlers` | filter | `PrivacyRetentionListener` | `addOrderHandler` | 20 |
| `core.required_fields.filter_exempt_routes` | filter | `ExemptRequiredFieldsRoutesListener` | `exemptRoutes` | 10 |
| `core.search.build_response` | filter | `SearchProductsListener` | `buildProductsResponse` | 20 |
| `core.search.index_validation_rules` | filter | `SearchProductsListener` | `addValidationRules` | 20 |
| `core.search.results` | filter | `SearchProductsListener` | `searchProducts` | 20 |
| `core.thumbnail.filter_source_providers` | filter | `ThumbnailSourcesListener` | `addSourceProviders` | 20 |
| `core.thumbnail.filter_url_patterns` | filter | `ThumbnailSourcesListener` | `addUrlPatterns` | 20 |
| `core.user.after_create` | action (미선언) | `AssignDefaultCurrencyOnRegisterListener` | `handleAdminCreate` | 20 |
| `core.user.after_create` | action (미선언) | `AssignDefaultShippingCountryOnRegisterListener` | `handleAdminCreate` | 20 |
| `core.user.before_delete` | action (미선언) | `UserMileageCleanupListener` | `handleUserDelete` | 10 |
| `core.user.before_withdraw` | action (미선언) | `UserMileageCleanupListener` | `handleUserWithdraw` | 10 |
| `core.user.display_name_changed` | action (미선언) | `SeoMemberDisplayNameCacheListener` | `onUserDisplayNameChanged` | 20 |
| `core.user.filter_list_rows` | filter | `UserListGradeColumnListener` | `addColumn` | 30 |
| `core.user.filter_resource_data` | filter | `UserCurrencyInfoListener` | `injectPreferredCurrency` | 25 |
| `core.user.filter_resource_data` | filter | `UserEcommerceDataInfoListener` | `injectEcommerceData` | 21 |
| `core.user.filter_resource_data` | filter | `UserGradeInfoListener` | `injectGrade` | 20 |
| `core.user.filter_resource_data` | filter | `UserMileageInfoListener` | `injectMileageTotal` | 20 |
| `core.user.filter_resource_data` | filter | `UserShippingCountryInfoListener` | `injectPreferredShippingCountry` | 26 |
| `core.user.list_query_extensions` | filter | `UserListAddressFilterListener` | `addQueryExtension` | 21 |
| `core.user.list_query_extensions` | filter | `UserListGradeFilterListener` | `addQueryExtension` | 20 |
| `core.user.list_query_extensions` | filter | `UserListMileageFilterListener` | `addQueryExtension` | 20 |
| `core.user.list_validation_attributes` | filter | `UserListAddressFilterListener` | `addValidationAttributes` | 21 |
| `core.user.list_validation_attributes` | filter | `UserListGradeFilterListener` | `addValidationAttributes` | 20 |
| `core.user.list_validation_attributes` | filter | `UserListMileageFilterListener` | `addValidationAttributes` | 20 |
| `core.user.list_validation_rules` | filter | `UserListAddressFilterListener` | `addValidationRules` | 21 |
| `core.user.list_validation_rules` | filter | `UserListGradeFilterListener` | `addValidationRules` | 20 |
| `core.user.list_validation_rules` | filter | `UserListMileageFilterListener` | `addValidationRules` | 20 |
| `hook.context.capture` | filter | `SystemActorContextListener` | `markSystemScope` | 20 |
| `hook.context.restore` | action (미선언) | `SystemActorContextListener` | `restoreSystemScope` | 20 |
| `sirsoft-board.board.posts.before_force_delete` | action (미선언) | `ProductInquiryBoardListener` | `handleBoardPostsForceDeleting` | 20 |
| `sirsoft-board.group.filter_restriction_block_reason` | filter | `ProductInquiryBoardListener` | `blockInquiryBoardRestriction` | 10 |
| `sirsoft-board.post.after_delete` | action (미선언) | `ProductInquiryBoardListener` | `handlePostDeleted` | 20 |
| `sirsoft-board.post.after_restore` | action (미선언) | `ProductInquiryBoardListener` | `handlePostRestored` | 20 |
| `sirsoft-board.post.before_update_commit` | action (미선언) | `ProductInquiryBoardListener` | `handlePostUpdating` | 20 |
| `sirsoft-board.post.filter_relocate_block_reason` | filter | `ProductInquiryBoardListener` | `blockInquiryRelocation` | 10 |
| `sirsoft-ckeditor5.image.filter_reference_sources` | filter | `Ckeditor5ReferenceSourcesListener` | `addEcommerceSources` | 10 |
| `sirsoft-ecommerce.admin.user_currency.changed` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleUserCurrencyChanged` | 20 |
| `sirsoft-ecommerce.admin.user_shipping_country.changed` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleUserShippingCountryChanged` | 20 |
| `sirsoft-ecommerce.brand.after_create` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleBrandAfterCreate` | 20 |
| `sirsoft-ecommerce.brand.after_delete` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleBrandAfterDelete` | 20 |
| `sirsoft-ecommerce.brand.after_toggle_status` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleBrandAfterToggleStatus` | 20 |
| `sirsoft-ecommerce.brand.after_update` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleBrandAfterUpdate` | 20 |
| `sirsoft-ecommerce.cart.after_add` | action (미선언) | `EcommerceUserActivityLogListener` | `handleCartAfterAdd` | 20 |
| `sirsoft-ecommerce.cart.after_bulk_delete` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleCartAfterBulkDelete` | 20 |
| `sirsoft-ecommerce.cart.after_change_option` | action (미선언) | `EcommerceUserActivityLogListener` | `handleCartAfterChangeOption` | 20 |
| `sirsoft-ecommerce.cart.after_delete` | action (미선언) | `EcommerceUserActivityLogListener` | `handleCartAfterDelete` | 20 |
| `sirsoft-ecommerce.cart.after_delete_all` | action (미선언) | `EcommerceUserActivityLogListener` | `handleCartAfterDeleteAll` | 20 |
| `sirsoft-ecommerce.cart.after_update_quantity` | action (미선언) | `EcommerceUserActivityLogListener` | `handleCartAfterUpdateQuantity` | 20 |
| `sirsoft-ecommerce.category.after_create` | action (미선언) | `CategoryActivityLogListener` | `handleAfterCreate` | 20 |
| `sirsoft-ecommerce.category.after_create` | action (미선언) | `SeoCategoryCacheListener` | `onCategoryChange` | 20 |
| `sirsoft-ecommerce.category.after_delete` | action (미선언) | `CategoryActivityLogListener` | `handleAfterDelete` | 20 |
| `sirsoft-ecommerce.category.after_delete` | action (미선언) | `SeoCategoryCacheListener` | `onCategoryDelete` | 20 |
| `sirsoft-ecommerce.category.after_reorder` | action (미선언) | `CategoryActivityLogListener` | `handleAfterReorder` | 20 |
| `sirsoft-ecommerce.category.after_toggle_status` | action (미선언) | `CategoryActivityLogListener` | `handleAfterToggleStatus` | 20 |
| `sirsoft-ecommerce.category.after_update` | action (미선언) | `CategoryActivityLogListener` | `handleAfterUpdate` | 20 |
| `sirsoft-ecommerce.category.after_update` | action (미선언) | `SeoCategoryCacheListener` | `onCategoryChange` | 20 |
| `sirsoft-ecommerce.category.after_update_product_order` | action (미선언) | `CategoryActivityLogListener` | `handleAfterUpdateProductOrder` | 20 |
| `sirsoft-ecommerce.category.after_update_product_order` | action (미선언) | `SeoCategoryCacheListener` | `onProductOrderChange` | 20 |
| `sirsoft-ecommerce.claim-image.after_delete` | action (미선언) | `ClaimActivityLogListener` | `handleImageDeleted` | 20 |
| `sirsoft-ecommerce.claim-image.after_upload` | action (미선언) | `ClaimActivityLogListener` | `handleImageUploaded` | 20 |
| `sirsoft-ecommerce.claim.cancel.option_status_changed` | action (미선언) | `ClaimActivityLogListener` | `handleOptionStatusChanged` | 20 |
| `sirsoft-ecommerce.claim.cancel.requested` | action (미선언) | `ClaimActivityLogListener` | `handleCancelRequested` | 20 |
| `sirsoft-ecommerce.claim.cancel.status_changed` | action (미선언) | `ClaimActivityLogListener` | `handleStatusChanged` | 20 |
| `sirsoft-ecommerce.claim.exchange.after_mode_change` | action (미선언) | `ClaimActivityLogListener` | `handleExchangeModeChanged` | 20 |
| `sirsoft-ecommerce.claim.exchange.after_stock_restore` | action (미선언) | `ClaimActivityLogListener` | `handleStockRestored` | 20 |
| `sirsoft-ecommerce.claim.exchange.after_tracking_deliver` | action (미선언) | `ClaimActivityLogListener` | `handleTrackingDelivered` | 20 |
| `sirsoft-ecommerce.claim.exchange.after_tracking_update` | action (미선언) | `ClaimActivityLogListener` | `handleTrackingUpdated` | 20 |
| `sirsoft-ecommerce.claim.exchange.after_tracking_update` | action (미선언) | `ClaimStatusNotificationListener` | `handleTrackingUpdated` | 10 |
| `sirsoft-ecommerce.claim.exchange.amounts_updated` | action (미선언) | `ClaimActivityLogListener` | `handleAmountsUpdated` | 20 |
| `sirsoft-ecommerce.claim.exchange.collection_overdue` | action (미선언) | `ClaimStatusNotificationListener` | `handleCollectionOverdue` | 10 |
| `sirsoft-ecommerce.claim.exchange.option_status_changed` | action (미선언) | `ClaimActivityLogListener` | `handleOptionStatusChanged` | 20 |
| `sirsoft-ecommerce.claim.exchange.payment_completed` | action (미선언) | `ClaimActivityLogListener` | `handlePaymentCompleted` | 20 |
| `sirsoft-ecommerce.claim.exchange.payment_completed` | action (미선언) | `ClaimStatusNotificationListener` | `handlePaymentCompleted` | 10 |
| `sirsoft-ecommerce.claim.exchange.payment_refunded` | action (미선언) | `ClaimActivityLogListener` | `handlePaymentRefunded` | 20 |
| `sirsoft-ecommerce.claim.exchange.request_updated` | action (미선언) | `ClaimActivityLogListener` | `handleRequestUpdated` | 20 |
| `sirsoft-ecommerce.claim.exchange.requested` | action (미선언) | `ClaimActivityLogListener` | `handleExchangeRequested` | 20 |
| `sirsoft-ecommerce.claim.exchange.requested` | action (미선언) | `ClaimStatusNotificationListener` | `handleExchangeRequested` | 10 |
| `sirsoft-ecommerce.claim.exchange.status_changed` | action (미선언) | `ClaimActivityLogListener` | `handleStatusChanged` | 20 |
| `sirsoft-ecommerce.claim.exchange.status_changed` | action (미선언) | `ClaimStatusNotificationListener` | `handleStatusChange` | 10 |
| `sirsoft-ecommerce.claim.payment_cancelled` | action (미선언) | `ClaimActivityLogListener` | `handlePaymentCancelled` | 20 |
| `sirsoft-ecommerce.claim.refund.amounts_updated` | action (미선언) | `ClaimActivityLogListener` | `handleAmountsUpdated` | 20 |
| `sirsoft-ecommerce.claim.refund.completed` | action (미선언) | `ClaimActivityLogListener` | `handleRefundExecuted` | 20 |
| `sirsoft-ecommerce.claim.refund.option_status_changed` | action (미선언) | `ClaimActivityLogListener` | `handleOptionStatusChanged` | 20 |
| `sirsoft-ecommerce.claim.refund.request_updated` | action (미선언) | `ClaimActivityLogListener` | `handleRequestUpdated` | 20 |
| `sirsoft-ecommerce.claim.refund.requested` | action (미선언) | `ClaimActivityLogListener` | `handleRefundRequested` | 20 |
| `sirsoft-ecommerce.claim.refund.requested` | action (미선언) | `ClaimStatusNotificationListener` | `handleRefundRequested` | 10 |
| `sirsoft-ecommerce.claim.refund.status_changed` | action (미선언) | `ClaimActivityLogListener` | `handleStatusChanged` | 20 |
| `sirsoft-ecommerce.claim.refund.status_changed` | action (미선언) | `ClaimStatusNotificationListener` | `handleStatusChange` | 10 |
| `sirsoft-ecommerce.claim.return.after_stock_restore` | action (미선언) | `ClaimActivityLogListener` | `handleStockRestored` | 20 |
| `sirsoft-ecommerce.claim.return.after_tracking_deliver` | action (미선언) | `ClaimActivityLogListener` | `handleTrackingDelivered` | 20 |
| `sirsoft-ecommerce.claim.return.after_tracking_update` | action (미선언) | `ClaimActivityLogListener` | `handleTrackingUpdated` | 20 |
| `sirsoft-ecommerce.claim.return.after_tracking_update` | action (미선언) | `ClaimStatusNotificationListener` | `handleTrackingUpdated` | 10 |
| `sirsoft-ecommerce.claim.return.amounts_updated` | action (미선언) | `ClaimActivityLogListener` | `handleAmountsUpdated` | 20 |
| `sirsoft-ecommerce.claim.return.option_status_changed` | action (미선언) | `ClaimActivityLogListener` | `handleOptionStatusChanged` | 20 |
| `sirsoft-ecommerce.claim.return.payment_completed` | action (미선언) | `ClaimActivityLogListener` | `handlePaymentCompleted` | 20 |
| `sirsoft-ecommerce.claim.return.payment_completed` | action (미선언) | `ClaimStatusNotificationListener` | `handlePaymentCompleted` | 10 |
| `sirsoft-ecommerce.claim.return.payment_refunded` | action (미선언) | `ClaimActivityLogListener` | `handlePaymentRefunded` | 20 |
| `sirsoft-ecommerce.claim.return.request_updated` | action (미선언) | `ClaimActivityLogListener` | `handleRequestUpdated` | 20 |
| `sirsoft-ecommerce.claim.return.requested` | action (미선언) | `ClaimActivityLogListener` | `handleReturnRequested` | 20 |
| `sirsoft-ecommerce.claim.return.requested` | action (미선언) | `ClaimStatusNotificationListener` | `handleReturnRequested` | 10 |
| `sirsoft-ecommerce.claim.return.status_changed` | action (미선언) | `ClaimActivityLogListener` | `handleStatusChanged` | 20 |
| `sirsoft-ecommerce.claim.return.status_changed` | action (미선언) | `ClaimStatusNotificationListener` | `handleStatusChange` | 10 |
| `sirsoft-ecommerce.claim_reason.after_create` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleClaimReasonAfterCreate` | 20 |
| `sirsoft-ecommerce.claim_reason.after_delete` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleClaimReasonAfterDelete` | 20 |
| `sirsoft-ecommerce.claim_reason.after_toggle_status` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleClaimReasonAfterToggleStatus` | 20 |
| `sirsoft-ecommerce.claim_reason.after_update` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleClaimReasonAfterUpdate` | 20 |
| `sirsoft-ecommerce.coupon.after_auto_issue` | action (미선언) | `CouponActivityLogListener` | `handleAfterAutoIssue` | 20 |
| `sirsoft-ecommerce.coupon.after_auto_issue` | action (미선언) | `CouponIssueNotificationListener` | `handleAutoIssue` | 30 |
| `sirsoft-ecommerce.coupon.after_auto_issue_revoke` | action (미선언) | `CouponActivityLogListener` | `handleAfterAutoIssueRevoke` | 20 |
| `sirsoft-ecommerce.coupon.after_bulk_status` | action (미선언) | `CouponActivityLogListener` | `handleAfterBulkStatus` | 20 |
| `sirsoft-ecommerce.coupon.after_create` | action (미선언) | `CouponActivityLogListener` | `handleAfterCreate` | 20 |
| `sirsoft-ecommerce.coupon.after_delete` | action (미선언) | `CouponActivityLogListener` | `handleAfterDelete` | 20 |
| `sirsoft-ecommerce.coupon.after_direct_issue` | action (미선언) | `CouponActivityLogListener` | `handleAfterDirectIssue` | 20 |
| `sirsoft-ecommerce.coupon.after_direct_issue` | action (미선언) | `CouponIssueNotificationListener` | `handleDirectIssue` | 30 |
| `sirsoft-ecommerce.coupon.after_issue_cancel` | action (미선언) | `CouponActivityLogListener` | `handleAfterIssueCancel` | 20 |
| `sirsoft-ecommerce.coupon.after_update` | action (미선언) | `CouponActivityLogListener` | `handleAfterUpdate` | 20 |
| `sirsoft-ecommerce.coupon.restore` | action (미선언) | `CouponRestoreListener` | `restoreCouponsByIds` | 10 |
| `sirsoft-ecommerce.coupon.restore` | action (미선언) | `OrderActivityLogListener` | `handleCouponRestore` | 20 |
| `sirsoft-ecommerce.coupon.use` | action (미선언) | `CouponUseListener` | `markCouponsUsed` | 10 |
| `sirsoft-ecommerce.coupon.use` | action (미선언) | `OrderActivityLogListener` | `handleCouponUse` | 20 |
| `sirsoft-ecommerce.exhibition.after_bulk_delete` | action (미선언) | `ExhibitionActivityLogListener` | `handleAfterBulkDelete` | 20 |
| `sirsoft-ecommerce.exhibition.after_bulk_update` | action (미선언) | `ExhibitionActivityLogListener` | `handleAfterBulkUpdate` | 20 |
| `sirsoft-ecommerce.exhibition.after_create` | action (미선언) | `ExhibitionActivityLogListener` | `handleAfterCreate` | 20 |
| `sirsoft-ecommerce.exhibition.after_delete` | action (미선언) | `ExhibitionActivityLogListener` | `handleAfterDelete` | 20 |
| `sirsoft-ecommerce.exhibition.after_update` | action (미선언) | `ExhibitionActivityLogListener` | `handleAfterUpdate` | 20 |
| `sirsoft-ecommerce.exhibition_category.after_create` | action (미선언) | `ExhibitionActivityLogListener` | `handleCategoryAfterCreate` | 20 |
| `sirsoft-ecommerce.exhibition_category.after_delete` | action (미선언) | `ExhibitionActivityLogListener` | `handleCategoryAfterDelete` | 20 |
| `sirsoft-ecommerce.exhibition_category.after_reorder` | action (미선언) | `ExhibitionActivityLogListener` | `handleCategoryAfterReorder` | 20 |
| `sirsoft-ecommerce.exhibition_category.after_update` | action (미선언) | `ExhibitionActivityLogListener` | `handleCategoryAfterUpdate` | 20 |
| `sirsoft-ecommerce.exhibition_discount.after_end` | action (미선언) | `SeoProductCacheListener` | `onSaleTransition` | 20 |
| `sirsoft-ecommerce.exhibition_discount.after_start` | action (미선언) | `SeoProductCacheListener` | `onSaleTransition` | 20 |
| `sirsoft-ecommerce.export.after_complete` | action (미선언) | `ExportActivityLogListener` | `handleAfterComplete` | 20 |
| `sirsoft-ecommerce.export.after_delete` | action (미선언) | `ExportActivityLogListener` | `handleAfterDelete` | 20 |
| `sirsoft-ecommerce.export.after_download` | action (미선언) | `ExportActivityLogListener` | `handleAfterDownload` | 20 |
| `sirsoft-ecommerce.export.after_expire` | action (미선언) | `ExportActivityLogListener` | `handleAfterExpire` | 20 |
| `sirsoft-ecommerce.export.after_fail` | action (미선언) | `ExportActivityLogListener` | `handleAfterFail` | 20 |
| `sirsoft-ecommerce.export.after_request` | action (미선언) | `ExportActivityLogListener` | `handleAfterRequest` | 20 |
| `sirsoft-ecommerce.export.after_retry` | action (미선언) | `ExportActivityLogListener` | `handleAfterRetry` | 20 |
| `sirsoft-ecommerce.export.after_start` | action (미선언) | `ExportActivityLogListener` | `handleAfterStart` | 20 |
| `sirsoft-ecommerce.export.after_view_downloads` | action (미선언) | `ExportActivityLogListener` | `handleAfterViewDownloads` | 20 |
| `sirsoft-ecommerce.export.request_denied` | action (미선언) | `ExportActivityLogListener` | `handleRequestDenied` | 20 |
| `sirsoft-ecommerce.extra_fee_template.after_bulk_create` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleExtraFeeAfterBulkCreate` | 20 |
| `sirsoft-ecommerce.extra_fee_template.after_bulk_delete` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleExtraFeeAfterBulkDelete` | 20 |
| `sirsoft-ecommerce.extra_fee_template.after_bulk_toggle_active` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleExtraFeeAfterBulkToggleActive` | 20 |
| `sirsoft-ecommerce.extra_fee_template.after_create` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleExtraFeeAfterCreate` | 20 |
| `sirsoft-ecommerce.extra_fee_template.after_delete` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleExtraFeeAfterDelete` | 20 |
| `sirsoft-ecommerce.extra_fee_template.after_toggle_active` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleExtraFeeAfterToggleActive` | 20 |
| `sirsoft-ecommerce.extra_fee_template.after_update` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleExtraFeeAfterUpdate` | 20 |
| `sirsoft-ecommerce.inquiry.store_validation_rules` | filter | `ProductInquiryBoardListener` | `injectBoardValidationRules` | 10 |
| `sirsoft-ecommerce.inquiry.update_validation_rules` | filter | `ProductInquiryBoardListener` | `injectBoardValidationRules` | 10 |
| `sirsoft-ecommerce.label.after_create` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleLabelAfterCreate` | 20 |
| `sirsoft-ecommerce.label.after_delete` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleLabelAfterDelete` | 20 |
| `sirsoft-ecommerce.label.after_reorder` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleLabelAfterReorder` | 20 |
| `sirsoft-ecommerce.label.after_toggle_status` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleLabelAfterToggleStatus` | 20 |
| `sirsoft-ecommerce.label.after_update` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleLabelAfterUpdate` | 20 |
| `sirsoft-ecommerce.member_grade.after_change` | action (미선언) | `MemberGradePromotionRewardListener` | `handleChange` | 20 |
| `sirsoft-ecommerce.mileage.earn` | action (미선언) | `OrderActivityLogListener` | `handleMileageEarn` | 20 |
| `sirsoft-ecommerce.mileage.refund_credit` | action (미선언) | `MileageTransactionListener` | `handleRefundCredit` | 10 |
| `sirsoft-ecommerce.mileage.restore` | action (미선언) | `MileageTransactionListener` | `handleRestore` | 10 |
| `sirsoft-ecommerce.mileage.restore` | action (미선언) | `OrderActivityLogListener` | `handleMileageRestore` | 20 |
| `sirsoft-ecommerce.mileage.use` | action (미선언) | `MileageTransactionListener` | `handleUse` | 10 |
| `sirsoft-ecommerce.mileage.use` | action (미선언) | `OrderActivityLogListener` | `handleMileageUse` | 20 |
| `sirsoft-ecommerce.notification.extract_data` | filter | `ClaimNotificationDataListener` | `extractData` | 25 |
| `sirsoft-ecommerce.notification.extract_data` | filter | `EcommerceNotificationDataListener` | `extractData` | 20 |
| `sirsoft-ecommerce.notification.extract_data` | filter | `ExportNotificationDataListener` | `extractData` | 25 |
| `sirsoft-ecommerce.notification.personalize_data` | filter | `ClaimNotificationDataListener` | `personalizeClaimData` | 25 |
| `sirsoft-ecommerce.notification.personalize_data` | filter | `EcommerceNotificationDataListener` | `personalizeOrderData` | 20 |
| `sirsoft-ecommerce.option.after_bulk_update` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleOptionAfterBulkUpdate` | 20 |
| `sirsoft-ecommerce.option.after_bulk_update` | action (미선언) | `SyncOptionGroupsListener` | `syncOptionGroupsFromBulkUpdate` | 10 |
| `sirsoft-ecommerce.option.after_bulk_update` | action (미선언) | `SyncProductFromOptionListener` | `syncProductStockFromBulkUpdate` | 10 |
| `sirsoft-ecommerce.order-option.after_confirm` | action (미선언) | `EcommerceUserActivityLogListener` | `handleOrderOptionAfterConfirm` | 20 |
| `sirsoft-ecommerce.order-option.after_confirm` | action (미선언) | `MemberGradeImmediatePromotionListener` | `handleConfirm` | 30 |
| `sirsoft-ecommerce.order-option.after_confirm` | action (미선언) | `MileageTransactionListener` | `handleAfterConfirm` | 10 |
| `sirsoft-ecommerce.order-option.after_confirm` | action (미선언) | `OrderActivityLogListener` | `handleOrderOptionAfterConfirm` | 20 |
| `sirsoft-ecommerce.order.after_admin_notify` | action (미선언) | `NotifySellersOnNewOrderListener` | `handleNewOrder` | 30 |
| `sirsoft-ecommerce.order.after_bulk_update` | action (미선언) | `OrderActivityLogListener` | `handleOrderAfterBulkUpdate` | 20 |
| `sirsoft-ecommerce.order.after_cancel` | action (미선언) | `CloseUnpaidVbankOnCancelListener` | `closeVbank` | 30 |
| `sirsoft-ecommerce.order.after_cancel` | action (미선언) | `CouponRestoreListener` | `restoreCoupons` | 10 |
| `sirsoft-ecommerce.order.after_cancel` | action (미선언) | `FirstPurchaseCouponListener` | `handleCancel` | 40 |
| `sirsoft-ecommerce.order.after_cancel` | action (미선언) | `OrderActivityLogListener` | `handleOrderAfterCancel` | 20 |
| `sirsoft-ecommerce.order.after_create` | action (미선언) | `EcommerceUserActivityLogListener` | `handleOrderAfterCreate` | 20 |
| `sirsoft-ecommerce.order.after_create` | action (미선언) | `OrderActivityLogListener` | `handleOrderAfterCreate` | 20 |
| `sirsoft-ecommerce.order.after_delete` | action (미선언) | `OrderActivityLogListener` | `handleOrderAfterDelete` | 20 |
| `sirsoft-ecommerce.order.after_deposit_recorded` | action (미선언) | `IssueCashReceiptOnDepositListener` | `handleDeposit` | 50 |
| `sirsoft-ecommerce.order.after_deposit_recorded` | action (미선언) | `OrderActivityLogListener` | `handleOrderAfterDepositRecorded` | 20 |
| `sirsoft-ecommerce.order.after_manual_paid_effects` | action (미선언) | `OrderActivityLogListener` | `handleOrderManualPaidEffects` | 20 |
| `sirsoft-ecommerce.order.after_partial_cancel` | action (미선언) | `OrderActivityLogListener` | `handleOrderAfterPartialCancel` | 20 |
| `sirsoft-ecommerce.order.after_payment_complete` | action (미선언) | `FirstPurchaseCouponListener` | `handleOrder` | 40 |
| `sirsoft-ecommerce.order.after_payment_complete` | action (미선언) | `IssueCashReceiptOnDepositListener` | `handleDeposit` | 50 |
| `sirsoft-ecommerce.order.after_payment_complete` | action (미선언) | `OrderActivityLogListener` | `handleOrderAfterPaymentComplete` | 20 |
| `sirsoft-ecommerce.order.after_purchase_confirmed` | action (미선언) | `FirstPurchaseCouponListener` | `handleOrder` | 40 |
| `sirsoft-ecommerce.order.after_purchase_confirmed` | action (미선언) | `PurgeCashReceiptIdentifierListener` | `purgeIdentifier` | 50 |
| `sirsoft-ecommerce.order.after_reset_guest_password` | action (미선언) | `OrderActivityLogListener` | `handleOrderAfterResetGuestPassword` | 20 |
| `sirsoft-ecommerce.order.after_send_email` | action (미선언) | `OrderActivityLogListener` | `handleOrderAfterSendEmail` | 20 |
| `sirsoft-ecommerce.order.after_status_change` | action (미선언) | `FirstPurchaseCouponListener` | `handleStatusChange` | 40 |
| `sirsoft-ecommerce.order.after_status_change` | action (미선언) | `OrderStatusNotificationListener` | `handleStatusChange` | 10 |
| `sirsoft-ecommerce.order.after_status_sync` | action (미선언) | `OrderActivityLogListener` | `handleOrderStatusSync` | 20 |
| `sirsoft-ecommerce.order.after_update` | action (미선언) | `OrderActivityLogListener` | `handleOrderAfterUpdate` | 20 |
| `sirsoft-ecommerce.order.after_update_extra_fields` | action (미선언) | `OrderActivityLogListener` | `handleOrderAfterUpdateExtraFields` | 20 |
| `sirsoft-ecommerce.order.after_update_shipping_address` | action (미선언) | `OrderActivityLogListener` | `handleOrderAfterUpdateShippingAddress` | 20 |
| `sirsoft-ecommerce.order.payment_failed` | action (미선언) | `OrderActivityLogListener` | `handleOrderAfterPaymentFailed` | 20 |
| `sirsoft-ecommerce.order.payment_retry_restored` | action (미선언) | `OrderActivityLogListener` | `handleOrderPaymentRetryRestored` | 20 |
| `sirsoft-ecommerce.order.tax_invoice_stale_after_cancel` | action (미선언) | `OrderActivityLogListener` | `handleTaxInvoiceStaleAfterCancel` | 20 |
| `sirsoft-ecommerce.order_option.after_bulk_status_change` | action (미선언) | `MileageTransactionListener` | `handleAfterBulkStatusChange` | 10 |
| `sirsoft-ecommerce.order_option.after_bulk_status_change` | action (미선언) | `OrderActivityLogListener` | `handleOrderOptionAfterBulkStatusChange` | 20 |
| `sirsoft-ecommerce.order_option.after_status_change` | action (미선언) | `MileageTransactionListener` | `handleAfterStatusChange` | 10 |
| `sirsoft-ecommerce.order_option.after_status_change` | action (미선언) | `OrderActivityLogListener` | `handleOrderOptionAfterStatusChange` | 20 |
| `sirsoft-ecommerce.order_option.after_sync_status` | action (미선언) | `OrderActivityLogListener` | `handleOrderOptionAfterSyncStatus` | 20 |
| `sirsoft-ecommerce.order_shipping.tracking_updated` | action (미선언) | `OrderActivityLogListener` | `handleOrderShippingTrackingUpdated` | 20 |
| `sirsoft-ecommerce.personal_payment.after_cancel` | action (미선언) | `PersonalPaymentActivityLogListener` | - | - |
| `sirsoft-ecommerce.personal_payment.after_cash_receipt` | action (미선언) | `PersonalPaymentActivityLogListener` | - | - |
| `sirsoft-ecommerce.personal_payment.after_confirm_deposit` | action (미선언) | `PersonalPaymentActivityLogListener` | - | - |
| `sirsoft-ecommerce.personal_payment.after_create` | action (미선언) | `PersonalPaymentActivityLogListener` | - | - |
| `sirsoft-ecommerce.personal_payment.after_delete` | action (미선언) | `PersonalPaymentActivityLogListener` | - | - |
| `sirsoft-ecommerce.personal_payment.after_deposit_after_close` | action (미선언) | `PersonalPaymentActivityLogListener` | - | - |
| `sirsoft-ecommerce.personal_payment.after_deposit_awaiting` | action (미선언) | `PersonalPaymentActivityLogListener` | - | - |
| `sirsoft-ecommerce.personal_payment.after_expire` | action (미선언) | `PersonalPaymentActivityLogListener` | - | - |
| `sirsoft-ecommerce.personal_payment.after_payment_complete` | action (미선언) | `PersonalPaymentActivityLogListener` | - | - |
| `sirsoft-ecommerce.personal_payment.after_payment_start` | action (미선언) | `PersonalPaymentActivityLogListener` | - | - |
| `sirsoft-ecommerce.personal_payment.after_refund` | action (미선언) | `PersonalPaymentActivityLogListener` | - | - |
| `sirsoft-ecommerce.personal_payment.after_refund_failed` | action (미선언) | `PersonalPaymentActivityLogListener` | - | - |
| `sirsoft-ecommerce.personal_payment.after_regenerate_link` | action (미선언) | `PersonalPaymentActivityLogListener` | - | - |
| `sirsoft-ecommerce.personal_payment.after_send` | action (미선언) | `PersonalPaymentActivityLogListener` | - | - |
| `sirsoft-ecommerce.personal_payment.after_update` | action (미선언) | `PersonalPaymentActivityLogListener` | - | - |
| `sirsoft-ecommerce.personal_payment.after_update_memo` | action (미선언) | `PersonalPaymentActivityLogListener` | - | - |
| `sirsoft-ecommerce.personal_payment.after_void_approval` | action (미선언) | `PersonalPaymentActivityLogListener` | - | - |
| `sirsoft-ecommerce.product-common-info.after_create` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleCommonInfoAfterCreate` | 20 |
| `sirsoft-ecommerce.product-common-info.after_delete` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleCommonInfoAfterDelete` | 20 |
| `sirsoft-ecommerce.product-common-info.after_update` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleCommonInfoAfterUpdate` | 20 |
| `sirsoft-ecommerce.product-image.after_delete` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleImageAfterDelete` | 20 |
| `sirsoft-ecommerce.product-image.after_reorder` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleImageAfterReorder` | 20 |
| `sirsoft-ecommerce.product-image.after_upload` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleImageAfterUpload` | 20 |
| `sirsoft-ecommerce.product-notice-template.after_copy` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleNoticeTemplateAfterCopy` | 20 |
| `sirsoft-ecommerce.product-notice-template.after_create` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleNoticeTemplateAfterCreate` | 20 |
| `sirsoft-ecommerce.product-notice-template.after_delete` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleNoticeTemplateAfterDelete` | 20 |
| `sirsoft-ecommerce.product-notice-template.after_toggle_active` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleNoticeTemplateAfterToggleActive` | 20 |
| `sirsoft-ecommerce.product-notice-template.after_update` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleNoticeTemplateAfterUpdate` | 20 |
| `sirsoft-ecommerce.product-review.after_bulk_delete` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleReviewAfterBulkDelete` | 20 |
| `sirsoft-ecommerce.product-review.after_create` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleReviewAfterCreate` | 20 |
| `sirsoft-ecommerce.product-review.after_create` | action (미선언) | `MemberGradeImmediatePromotionListener` | `handleReview` | 30 |
| `sirsoft-ecommerce.product-review.after_delete` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleReviewAfterDelete` | 20 |
| `sirsoft-ecommerce.product.after_bulk_label_update` | action (미선언) | `ProductActivityLogListener` | `handleProductAfterBulkLabelUpdate` | 20 |
| `sirsoft-ecommerce.product.after_bulk_price_update` | action (미선언) | `ProductActivityLogListener` | `handleProductAfterBulkPriceUpdate` | 20 |
| `sirsoft-ecommerce.product.after_bulk_stock_update` | action (미선언) | `ProductActivityLogListener` | `handleProductAfterBulkStockUpdate` | 20 |
| `sirsoft-ecommerce.product.after_bulk_update` | action (미선언) | `ProductActivityLogListener` | `handleProductAfterBulkUpdate` | 20 |
| `sirsoft-ecommerce.product.after_bulk_update` | action (미선언) | `SeoProductCacheListener` | `onProductBulkUpdate` | 20 |
| `sirsoft-ecommerce.product.after_create` | action (미선언) | `ProductActivityLogListener` | `handleProductAfterCreate` | 20 |
| `sirsoft-ecommerce.product.after_create` | action (미선언) | `SeoProductCacheListener` | `onProductCreate` | 20 |
| `sirsoft-ecommerce.product.after_create` | action (미선언) | `SeoProductDetailRegenerateListener` | `onProductCreate` | 20 |
| `sirsoft-ecommerce.product.after_delete` | action (미선언) | `ProductActivityLogListener` | `handleProductAfterDelete` | 20 |
| `sirsoft-ecommerce.product.after_delete` | action (미선언) | `SeoProductCacheListener` | `onProductDelete` | 20 |
| `sirsoft-ecommerce.product.after_options_sync` | action (미선언) | `SyncOptionGroupsListener` | `syncOptionGroupsFromOptions` | 10 |
| `sirsoft-ecommerce.product.after_stock_sync` | action (미선언) | `ProductActivityLogListener` | `handleProductAfterStockSync` | 20 |
| `sirsoft-ecommerce.product.after_update` | action (미선언) | `ProductActivityLogListener` | `handleProductAfterUpdate` | 20 |
| `sirsoft-ecommerce.product.after_update` | action (미선언) | `SeoProductCacheListener` | `onProductUpdate` | 20 |
| `sirsoft-ecommerce.product.after_update` | action (미선언) | `SeoProductDetailRegenerateListener` | `onProductUpdate` | 20 |
| `sirsoft-ecommerce.product_inquiry.after_bulk_delete` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleProductInquiryAfterBulkDelete` | 20 |
| `sirsoft-ecommerce.product_option.after_bulk_price_update` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleOptionAfterBulkPriceUpdate` | 20 |
| `sirsoft-ecommerce.product_option.after_bulk_stock_update` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleOptionAfterBulkStockUpdate` | 20 |
| `sirsoft-ecommerce.product_option.after_bulk_stock_update` | action (미선언) | `SyncProductFromOptionListener` | `syncProductStockFromOptions` | 10 |
| `sirsoft-ecommerce.review.after_status_change` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleReviewAfterStatusChange` | 20 |
| `sirsoft-ecommerce.review.after_status_change` | action (미선언) | `SeoProductCacheListener` | `onReviewStatusChange` | 20 |
| `sirsoft-ecommerce.settings.after_save` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleSettingsAfterSave` | 20 |
| `sirsoft-ecommerce.shipping_carrier.after_create` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleCarrierAfterCreate` | 20 |
| `sirsoft-ecommerce.shipping_carrier.after_delete` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleCarrierAfterDelete` | 20 |
| `sirsoft-ecommerce.shipping_carrier.after_toggle_status` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleCarrierAfterToggleStatus` | 20 |
| `sirsoft-ecommerce.shipping_carrier.after_update` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleCarrierAfterUpdate` | 20 |
| `sirsoft-ecommerce.shipping_policy.after_bulk_delete` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleShippingPolicyAfterBulkDelete` | 20 |
| `sirsoft-ecommerce.shipping_policy.after_bulk_toggle_active` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleShippingPolicyAfterBulkToggleActive` | 20 |
| `sirsoft-ecommerce.shipping_policy.after_create` | action (미선언) | `ShippingPolicyActivityLogListener` | `handleAfterCreate` | 20 |
| `sirsoft-ecommerce.shipping_policy.after_delete` | action (미선언) | `ShippingPolicyActivityLogListener` | `handleAfterDelete` | 20 |
| `sirsoft-ecommerce.shipping_policy.after_set_default` | action (미선언) | `ShippingPolicyActivityLogListener` | `handleAfterSetDefault` | 20 |
| `sirsoft-ecommerce.shipping_policy.after_toggle_active` | action (미선언) | `ShippingPolicyActivityLogListener` | `handleAfterToggleActive` | 20 |
| `sirsoft-ecommerce.shipping_policy.after_update` | action (미선언) | `ShippingPolicyActivityLogListener` | `handleAfterUpdate` | 20 |
| `sirsoft-ecommerce.time_sale.after_end` | action (미선언) | `SeoProductCacheListener` | `onSaleTransition` | 20 |
| `sirsoft-ecommerce.time_sale.after_start` | action (미선언) | `SeoProductCacheListener` | `onSaleTransition` | 20 |
| `sirsoft-ecommerce.user_address.after_bulk_delete` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleUserAddressAfterBulkDelete` | 20 |
| `sirsoft-ecommerce.user_coupon.after_download` | action (미선언) | `EcommerceUserActivityLogListener` | `handleUserCouponAfterDownload` | 20 |
| `sirsoft-ecommerce.wishlist.after_bulk_delete` | action (미선언) | `EcommerceAdminActivityLogListener` | `handleWishlistAfterBulkDelete` | 20 |
| `sirsoft-ecommerce.wishlist.after_toggle` | action (미선언) | `EcommerceUserActivityLogListener` | `handleWishlistAfterToggle` | 20 |
| `sirsoft-gdpr.necessary_storage.filter_provided_keys` | filter | `ProvideNecessaryStorageKeysListener` | `provide` | 10 |
<!-- @generated:hooks-subscribed END -->

<!-- @intent START -->
142개 구독 중 119개는 **자기 자신이 발행한 훅**입니다 — Service 가 발행하고 리스너가 받는
내부 레인이며, 이것이 이 모듈의 부가효과(활동 로그·검색 색인·SEO 캐시·카운트 동기화)를 Service
바깥에 두는 방식입니다.

바깥을 향한 구독은 23개뿐이고, 그 셋이 이 모듈이 다른 확장과 맞물리는 전부입니다:

| 상대 | 수 | 무엇을 위해 |
|---|---|---|
| `core.*` | 19 | 로그인 시 비회원 장바구니 병합 · 회원가입 시 기본 통화/배송국가 배정과 그 검증 규칙 주입 · 활동 로그 설명 변수 해석 · 앱 설정에 기기 유형 주입 · 회원 탈퇴 시 마일리지 소멸 기록·원장 보존 |
| `sirsoft-board.*` | 3 | 문의 글이 삭제·복원·일괄 삭제될 때 상품↔글 피벗 정리 (`'sync' => true` — 큐 워커가 없는 환경에서도 누락되지 않도록). 일괄 삭제(`board.posts.before_force_delete`)는 게시판이 셋째 인자로 싣는 글 모델 타입으로 피벗을 가립니다 — 타입이 없으면(이전 판 게시판) 지우지 않습니다 |
| `sirsoft-ckeditor5.*` | 1 | 편집기가 참조할 수 있는 이커머스 리소스 목록 제공 |

`sirsoft-board` · `sirsoft-ckeditor5` 는 **manifest 의존에 없습니다.** 훅 구독은 상대가 없으면
발화하지 않을 뿐이라, 게시판이나 편집기 플러그인이 없어도 이 모듈은 정상 동작하고 그 기능만
비어 있습니다. 반대로 말하면 이 세 훅 이름이 상대 확장에서 바뀌면 **예외 없이 조용히** 연동이
끊기므로, 상대 확장의 `docs/extension-points.md` 와 함께 확인해야 합니다.

**쿠키 동의 연동 — `sirsoft-gdpr.necessary_storage.filter_provided_keys`**: 개인정보 동의 플러그인이 있으면
`ProvideNecessaryStorageKeysListener` 가 쿠키 미동의 방문자에게도 필요한 이 모듈의 브라우저 저장 키를 제공합니다.
이 플러그인도 manifest 의존이 아니며, 클래스를 참조하지 않고 훅 이름과 배열 모양만 씁니다.

| 저장소 | 키 | 용도 |
|---|---|---|
| `localStorage` | `g7_cart_key` | 비회원 장바구니 식별 키 |
| `localStorage` | `g7_order_*` | 관리자 주문 목록 표시 열(`g7_order_visible_columns_{관리자 uuid}`) — 1.3.2 부터 이 모듈이 제공 (예전에는 동의 플러그인 출하 목록에 있었고, 동의 플러그인 1.1.2 업그레이드가 운영자 목록에서 걷어냄) |
| `sessionStorage` | `g7_guest_order_token` · `g7_guest_order_number` · `g7_guest_order_expires_at` | 비회원 주문 조회 토큰·주문번호·만료 시각 |

키 이름은 사용자 화면 템플릿의 저장 핸들러와 같아야 합니다 — 한쪽만 바꾸면 그 키는 동의 전에 지워집니다.
<!-- @intent END -->

### 이미지 주소 두 축 — `download_url` 과 `preview_url` (`core.thumbnail.filter_url_patterns`)

`ThumbnailSourcesListener` 가 코어 썸네일 목록에 더하는 경로 패턴은 이 모듈의 **API 서빙 주소**
(`/api/modules/sirsoft-ecommerce/{product,category,review,claim}-image/*`)뿐입니다. 공개 자산 디스크(CDN)에
올라간 상품·카테고리·리뷰 이미지의 직접 주소는 이 패턴 밖이라 `thumbPreset`·`?size=` 가 붙지 않습니다 —
직접 주소 접두를 패턴에 넣어도 서버가 주소에서 해시를 거꾸로 찾을 수 없어 효과가 없습니다.

그래서 이미지 응답은 용도가 다른 두 주소를 함께 냅니다.

| 필드 | 값 | 쓰는 자리 |
|---|---|---|
| `download_url` | 원본 한 장 — 행 disk 가 직접 주소를 낼 수 있으면 그 주소(CDN), 아니면 API 서빙 주소 | 확대 창·다운로드·내보내기 |
| `preview_url` | 썸네일 기준 — 항상 API 서빙 주소 | 목록·미리보기 칸의 `thumbPreset`, 업로더 미리보기 |
| `thumbnail_url` (대표 이미지 하나) | 항상 API 서빙 주소(대표 이미지의 `preview_url`) | 상품 목록·카드·검색·og:image·주문 스냅샷·장바구니·공개 카테고리 상세 |

API 서빙 주소에 `?size=` 를 붙이면 서버가 썸네일을 만들고, 공개 썸네일 저장 위치가 공개 자산 디스크면
그 주소로 `302` 합니다 — 상품·카테고리 썸네일은 CDN 에서 나갑니다. 리뷰 이미지 썸네일은 노출·서명 게이트가
있어 원본이 공개 자산 디스크에 있어도 비공개 썸네일 디스크에서 `private` 캐시로 스트리밍합니다. 직접 주소가 없는 행(로컬 디스크·훅 차단)은 두
주소가 같습니다. 숨김 리뷰의 관리자 응답(서명 모드)은 두 주소 모두 서명된 API 주소입니다.

화면·확장이 이 응답을 쓸 때는 미리보기 자리에 `preview_url ?? download_url`(예전 응답 호환)을 쓰고,
원본이 필요한 자리만 `download_url` 을 씁니다. 상품 내보내기의 「대표 이미지 URL」은 파일 자체가 필요한
자리라 원본(`Product::getThumbnailDownloadUrl()`)을 냅니다. 이 전환 전에 저장된 주문 스냅샷의
`thumbnail_url` 은 저장 당시 값(직접 주소일 수 있음) 그대로입니다.

### 회원 응답에 얹는 필드 — `core.user.filter_resource_data`

이 모듈은 코어 회원 응답에 아래 두 가지를 덧붙입니다. **둘은 서로 다른 경로에 실립니다** —
관리자 회원 상세(`/api/admin/users/{uuid}`)와 프로필(`/api/me`) 이 같은 리소스를 쓰지만
얹는 것이 다르므로, 확장이 둘을 같은 모양으로 기대하면 한쪽에서 빈 값을 봅니다.

| 키 | 실리는 경로 | 모양 | 비는 조건 |
|---|---|---|---|
| `ecommerce_data` | 관리자 응답만 | `{ wishlist_count, cart_count, address_count, inquiry_count, inquiry_pending_count, addresses[] }` | 관리자 경로가 아니면 키 자체가 없음 |
| `ecommerce_default_address` | 프로필(`/api/me`)만 | 요약 줄 1건 또는 `null` | 기본 배송지가 없으면 `null` |

`addresses[]` 와 `ecommerce_default_address` 의 요약 줄은 같은 모양입니다 —
`{ id, label, recipient_name, recipient_phone, country_code, address_summary, is_default }`.
`address_summary` 는 서버가 국내/해외 컬럼을 합쳐 만든 완성 문자열이므로 화면에서 다시
조립하지 않습니다(합치는 규칙이 두 벌이 되면 한쪽만 고쳐져 어긋납니다).

건수는 관리자 응답에만 싣습니다 — 프로필은 부팅 경로라 COUNT 를 네 번 돌리면 모든 화면이
그만큼 느려지고, 사용자 화면은 각 탭이 자기 목록 API 로 같은 값을 더 정확하게 냅니다.
기본 배송지 한 줄만 예외인 것은 인덱스 단일 행 조회 한 건이기 때문입니다.

## 훅 리스너

<!-- @generated:listeners START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 리스너 | 구독 훅 | 등록 방식 | HookListenerInterface | 파일 |
|---|---|---|---|---|
| `ActivityLogDescriptionResolver` | 1개 | 명시 등록 | ✅ | `src/Listeners/ActivityLogDescriptionResolver.php` |
| `AssignDefaultCurrencyOnRegisterListener` | 2개 | 명시 등록 | ✅ | `src/Listeners/AssignDefaultCurrencyOnRegisterListener.php` |
| `AssignDefaultShippingCountryOnRegisterListener` | 2개 | 명시 등록 | ✅ | `src/Listeners/AssignDefaultShippingCountryOnRegisterListener.php` |
| `BuildsEnumFieldChange` | 0개 | 자동 발견 | ❌ | `src/Listeners/Concerns/BuildsEnumFieldChange.php` |
| `CategoryActivityLogListener` | 6개 | 명시 등록 | ✅ | `src/Listeners/CategoryActivityLogListener.php` |
| `CategoryManagerScopeListener` | 2개 | 명시 등록 | ✅ | `src/Listeners/CategoryManagerScopeListener.php` |
| `CategoryTreeCacheListener` | 0개 | 명시 등록 | ✅ | `src/Listeners/CategoryTreeCacheListener.php` |
| `Ckeditor5ReferenceSourcesListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/Ckeditor5ReferenceSourcesListener.php` |
| `ClaimActivityLogListener` | 33개 | 명시 등록 | ✅ | `src/Listeners/ClaimActivityLogListener.php` |
| `ClaimNotificationDataListener` | 2개 | 명시 등록 | ✅ | `src/Listeners/ClaimNotificationDataListener.php` |
| `ClaimStatusNotificationListener` | 11개 | 명시 등록 | ✅ | `src/Listeners/ClaimStatusNotificationListener.php` |
| `CloseUnpaidVbankOnCancelListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/CloseUnpaidVbankOnCancelListener.php` |
| `CouponActivityLogListener` | 8개 | 명시 등록 | ✅ | `src/Listeners/CouponActivityLogListener.php` |
| `CouponIssueNotificationListener` | 2개 | 명시 등록 | ✅ | `src/Listeners/CouponIssueNotificationListener.php` |
| `CouponRestoreListener` | 2개 | 명시 등록 | ✅ | `src/Listeners/CouponRestoreListener.php` |
| `CouponUseListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/CouponUseListener.php` |
| `EcommerceAdminActivityLogListener` | 51개 | 명시 등록 | ✅ | `src/Listeners/EcommerceAdminActivityLogListener.php` |
| `EcommerceNotificationDataListener` | 4개 | 명시 등록 | ✅ | `src/Listeners/EcommerceNotificationDataListener.php` |
| `EcommerceScopeLedgerListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/EcommerceScopeLedgerListener.php` |
| `EcommerceUserActivityLogListener` | 9개 | 명시 등록 | ✅ | `src/Listeners/EcommerceUserActivityLogListener.php` |
| `EnsureInquiryBoardOnModuleActivateListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/EnsureInquiryBoardOnModuleActivateListener.php` |
| `ExemptRequiredFieldsRoutesListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/ExemptRequiredFieldsRoutesListener.php` |
| `ExhibitionActivityLogListener` | 9개 | 명시 등록 | ✅ | `src/Listeners/ExhibitionActivityLogListener.php` |
| `ExportActivityLogDescriptionResolver` | 1개 | 명시 등록 | ✅ | `src/Listeners/ExportActivityLogDescriptionResolver.php` |
| `ExportActivityLogListener` | 10개 | 명시 등록 | ✅ | `src/Listeners/ExportActivityLogListener.php` |
| `ExportNotificationDataListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/ExportNotificationDataListener.php` |
| `FirstPurchaseCouponListener` | 4개 | 명시 등록 | ✅ | `src/Listeners/FirstPurchaseCouponListener.php` |
| `GrantSignupCouponListener` | 2개 | 명시 등록 | ✅ | `src/Listeners/GrantSignupCouponListener.php` |
| `GrantSignupMileageListener` | 2개 | 명시 등록 | ✅ | `src/Listeners/GrantSignupMileageListener.php` |
| `InjectAppConfigDeviceListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/InjectAppConfigDeviceListener.php` |
| `IssueCashReceiptOnDepositListener` | 2개 | 명시 등록 | ✅ | `src/Listeners/IssueCashReceiptOnDepositListener.php` |
| `MemberGradeImmediatePromotionListener` | 2개 | 명시 등록 | ✅ | `src/Listeners/MemberGradeImmediatePromotionListener.php` |
| `MemberGradePromotionRewardListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/MemberGradePromotionRewardListener.php` |
| `MergeCartOnLoginListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/MergeCartOnLoginListener.php` |
| `MileageTransactionListener` | 6개 | 명시 등록 | ✅ | `src/Listeners/MileageTransactionListener.php` |
| `NotifySellersOnNewOrderListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/NotifySellersOnNewOrderListener.php` |
| `OrderActivityLogListener` | 27개 | 명시 등록 | ✅ | `src/Listeners/OrderActivityLogListener.php` |
| `OrderStatusNotificationListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/OrderStatusNotificationListener.php` |
| `PersonalPaymentActivityLogListener` | 17개 | 명시 등록 | ✅ | `src/Listeners/PersonalPaymentActivityLogListener.php` |
| `PrivacyRetentionListener` | 2개 | 명시 등록 | ✅ | `src/Listeners/PrivacyRetentionListener.php` |
| `ProductActivityLogListener` | 8개 | 명시 등록 | ✅ | `src/Listeners/ProductActivityLogListener.php` |
| `ProductInquiryBoardListener` | 8개 | 명시 등록 | ✅ | `src/Listeners/ProductInquiryBoardListener.php` |
| `ProvideNecessaryStorageKeysListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/ProvideNecessaryStorageKeysListener.php` |
| `PurgeCashReceiptIdentifierListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/PurgeCashReceiptIdentifierListener.php` |
| `ResolvesClaimIdentity` | 0개 | 자동 발견 | ❌ | `src/Listeners/Concerns/ResolvesClaimIdentity.php` |
| `SearchProductsListener` | 3개 | 명시 등록 | ✅ | `src/Listeners/SearchProductsListener.php` |
| `SeoCategoryCacheListener` | 4개 | 명시 등록 | ✅ | `src/Listeners/SeoCategoryCacheListener.php` |
| `SeoExhibitionCacheListener` | 0개 | 명시 등록 | ✅ | `src/Listeners/SeoExhibitionCacheListener.php` |
| `SeoMemberDisplayNameCacheListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/SeoMemberDisplayNameCacheListener.php` |
| `SeoProductCacheListener` | 9개 | 명시 등록 | ✅ | `src/Listeners/SeoProductCacheListener.php` |
| `SeoProductDetailRegenerateListener` | 2개 | 명시 등록 | ✅ | `src/Listeners/SeoProductDetailRegenerateListener.php` |
| `SeoProductLabelCacheListener` | 0개 | 명시 등록 | ✅ | `src/Listeners/SeoProductLabelCacheListener.php` |
| `SeoSettingsCacheListener` | 2개 | 명시 등록 | ✅ | `src/Listeners/SeoSettingsCacheListener.php` |
| `ShippingPolicyActivityLogListener` | 5개 | 명시 등록 | ✅ | `src/Listeners/ShippingPolicyActivityLogListener.php` |
| `ShippingPolicyCacheListener` | 0개 | 명시 등록 | ✅ | `src/Listeners/ShippingPolicyCacheListener.php` |
| `StripBusinessInfoWhenHiddenListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/StripBusinessInfoWhenHiddenListener.php` |
| `SyncOptionGroupsListener` | 2개 | 명시 등록 | ✅ | `src/Listeners/SyncOptionGroupsListener.php` |
| `SyncProductFromOptionListener` | 2개 | 명시 등록 | ✅ | `src/Listeners/SyncProductFromOptionListener.php` |
| `SystemActorContextListener` | 2개 | 명시 등록 | ✅ | `src/Listeners/SystemActorContextListener.php` |
| `ThumbnailSourcesListener` | 2개 | 명시 등록 | ✅ | `src/Listeners/ThumbnailSourcesListener.php` |
| `UserCurrencyInfoListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/UserCurrencyInfoListener.php` |
| `UserEcommerceDataInfoListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/UserEcommerceDataInfoListener.php` |
| `UserGradeInfoListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/UserGradeInfoListener.php` |
| `UserListAddressFilterListener` | 3개 | 명시 등록 | ✅ | `src/Listeners/UserListAddressFilterListener.php` |
| `UserListGradeColumnListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/UserListGradeColumnListener.php` |
| `UserListGradeFilterListener` | 3개 | 명시 등록 | ✅ | `src/Listeners/UserListGradeFilterListener.php` |
| `UserListMileageFilterListener` | 3개 | 명시 등록 | ✅ | `src/Listeners/UserListMileageFilterListener.php` |
| `UserMileageCleanupListener` | 2개 | 명시 등록 | ✅ | `src/Listeners/UserMileageCleanupListener.php` |
| `UserMileageInfoListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/UserMileageInfoListener.php` |
| `UserPreferenceFieldDefinitionListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/UserPreferenceFieldDefinitionListener.php` |
| `UserShippingCountryInfoListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/UserShippingCountryInfoListener.php` |
<!-- @generated:listeners END -->

<!-- @intent START -->
45개 리스너는 전부 `HookListenerInterface` 를 구현하고 `getSubscribedHooks()` 로 자기 구독을
선언합니다(명시 등록). 역할별로 네 무리입니다:

- **활동 로그 6종** (`EcommerceAdminActivityLogListener` 41훅 · `OrderActivityLogListener` 21 ·
  `EcommerceUserActivityLogListener` 9 · `Product`/`Coupon`/`Category`/`ShippingPolicy` 각 5~7):
  관리자·구매자 행위를 코어 `activity_logs` 단일 테이블에 기록합니다. 신규 `logActivity()` 를
  추가하면 코어 `lang/{ko,en}/activity_log.php` 의 action 라벨과 description 본문, 그리고
  번들 ja 팩까지 함께 정의해야 합니다.
- **캐시·색인 7종** (`SearchProductsListener` · `SeoProductCacheListener` · `SeoProductDetailRegenerateListener` ·
  `SeoCategoryCacheListener` · `SeoSettingsCacheListener` · `CategoryTreeCacheListener` ·
  `ShippingPolicyCacheListener`): 도메인 변경 시 검색 색인과 봇 화면 캐시를 무효화합니다.
  SEO·카테고리 트리·배송정책 캐시 비우기는 `'sync' => true` 로 저장한 요청 안에서 돌고(본문은
  `DB::afterCommit` 으로 커밋 뒤에 비움), 상품 상세를 미리 다시 그리는 무거운 일만
  `SeoProductDetailRegenerateListener` 가 큐에서 맡습니다 — 비우기가 큐로 가면 워커가 돌 때까지 옛 화면이 보입니다.
- **금전·정합 5종** (`MileageTransactionListener` · `CouponUseListener` · `CouponRestoreListener` ·
  `UserMileageCleanupListener` · `IssueCashReceiptOnDepositListener`): 호출자 트랜잭션과 함께
  되돌아가야 하므로 `'sync' => true` 로 구독합니다.
- **클레임 활동 로그** (`ClaimActivityLogListener`): 교환·반품·환불 신청서와 클레임 추가결제·첨부의
  전 상태 변경을 기록합니다. 행위자(`user_id`)는 코어 `ActivityLogProcessor` 가 자동 주입하므로
  신청서 테이블에 `*_by` 컬럼을 새로 만들지 않습니다. 전이는 `status_changed` 한 축으로만
  기록합니다 — 승인·반려·철회·완료는 `claim.{type}.approved` 같은 구체 훅도 함께 발화하는데,
  양쪽을 구독하면 한 번의 전이가 두 줄로 남습니다. 구체 훅은 알림 리스너
  (`ClaimStatusNotificationListener`)의 몫입니다. 모델에서 값을 읽는 구독(접수 · 상품 단위 전이 ·
  추가결제 수납/환급)과 알림 매핑 리스너 전체는 `'sync' => true` 입니다 — 큐 워커가 신청서를 다시
  읽으면 그 사이 옮겨 간 "지금" 상태가 과거 사건의 기록·알림에 실리기 때문입니다.
- **연동·주입 나머지**: 장바구니 병합 · 가입 시 통화/배송국가 배정 · 문의 피벗 정리 · 옵션↔상품
  대표값 동기화 · 회원 정보 화면에 마일리지/통화/배송국가 주입. 가입 배정과 옵션↔상품 동기화는 저장 응답에
  바로 보여야 하므로 `'sync' => true` 입니다.

요청 단위로 한 번 읽어 들고 있는 서비스(`CurrencyConversionService` · `ShippingPolicyResolver` ·
`PaymentMethodResolver` · `EcommerceSettingsService`)는 `scoped` 로 등록합니다 — 큐 워커는 작업마다
scoped 인스턴스만 비우므로 싱글톤이면 재시작 전까지 옛 값을 씁니다. scoped 로 만들 수 없는 static 캐시
(`CurrencySettingsCache` · `ShippingType` 코드 캐시)는 큐 작업 시작마다 비웁니다.

구독 수가 0인 두 리스너(`CategoryTreeCacheListener` · `ShippingPolicyCacheListener`)는 훅
이름을 상수·변수로 조립해 정적 수집에 잡히지 않을 뿐 실제로는 등록되어 있습니다.

리스너에서 `Model::query()` · `DB::table()` · `$row->save()` 를 직접 부르지 않습니다 — 데이터
접근은 Repository 인터페이스 주입으로만 합니다.

`ClaimActivityLogListener` 의 훅 ↔ action 매핑(훅별 action 키·행위자·loggable)은 아래 「활동 로그 훅」 절의
`ClaimActivityLogListener (19훅)` 소절에 있습니다 — 그 절의 표가 리스너의 실제 구독과 일치하는지를 코어
계약 테스트가 고정하므로, 클레임 훅을 더하거나 뺄 때는 그 표를 함께 고칩니다.

**클레임 훅 페이로드 스키마**

같은 훅을 확장이 구독할 수 있으므로 인자 순서와 형이 계약이다. `$previous`/`$target` 은 **전이 시점에 캡처된 스칼라**이며, 큐 지연 중 재전이된 모델의 현재 상태와 다를 수 있다 — 매핑·기록의 기준은 언제나 이 인자다.

| 훅 | 인자 |
|----|------|
| `claim.{exchange\|return}.requested` | `($claim, Order $order)` |
| `claim.refund.requested` | `(OrderRefund $refund, Order $order, array $context = [])` — 환불 접수 경로는 `$context['suppress_notification']`(bool)를 싣는다. 접수 직후 자동 전이가 승인·완료까지 밟는 건이면 true 이고, 알림 리스너는 마지막 상태에서 1건만 보낸다. 반품·교환 완료가 만든 환불 접수는 세 번째 인자 없이 발화한다 |
| `claim.cancel.requested` | `(OrderCancel $cancel, Order $order)` — 취소신청서는 환불이 완료되는 순간에 생긴다 |
| `claim.{exchange\|return\|cancel}.status_changed` | `($claim, ?string $previousStatus, ?string $targetStatus)` |
| `claim.refund.status_changed` | `(OrderRefund $refund, ?string $previousStatus, ?string $targetStatus, array $context = [])` — `$context['suppress_notification']` 는 자동 전이의 중간 단계 알림만 끈다(활동 로그는 끄지 않는다) |
| `claim.{exchange\|return\|refund}.amounts_updated` | `($claim, array $before, array $after, ?int $processedBy)` — 스냅샷 키는 교환·반품 `claim_shipping_fee`/`total_charge_amount`/`charge_method`/`admin_memo`, 환불 `refund_amount`/`refund_points_amount`/`refund_method` |
| `claim.refund.completed` | `(OrderRefund $refund)` — 환불 **실행 확정**(돈이 나간 사건). 같은 순간의 `approved → completed` 전이는 `status_changed` 가 따로 낸다 |
| `claim.{exchange\|return}.payment_completed` | `($claim, ClaimPayment $payment)` — 청구액이 **전액 수납**됐을 때만, 그리고 결제대기 건이면 신청서를 `paid` 로 옮긴 **뒤에** 발화한다. 보류에서 [승인]으로 요청한 추가결제처럼 결제대기를 거치지 않은 건은 그 상태 그대로 발화하며, 알림 리스너는 이때(신청서가 `paid` 가 아닐 때)만 `notify_payment_completed` 를 보낸다 — `paid` 전이가 이미 같은 알림을 냈기 때문이다 |
| `claim.{exchange\|return}.payment_refunded` | `($claim, ClaimPayment $payment, float $refundAmount)` |
| `claim.{exchange\|return\|refund\|cancel}.option_status_changed` | `($claim, array $changes, ?string $targetStatus, ?int $processedBy)` — `$changes` 는 `{option_id, previous, new}` 목록이며 **실제로 옮겨진 상품만** 담는다(건너뛴 상품은 빠진다). 옮긴 것이 없으면 훅 자체가 발화하지 않는다. 그 회차에 **수량 분할**이 일어난 행은 `quantity`(전이분)와 `remainder_option_id`(잔여 행 ID)가 함께 실린다 — 분할 사실을 계보 컬럼으로 두지 않으므로 이 두 값이 유일한 흔적이다. 발행 측이 `remainder_quantity`(분할 직후 잔여 수량)를 함께 실으면 활동 로그는 그 값을 쓴다 |
| `claim.items_transitioned` | `($claim, array $result, string $target)` — 상품 단위 전이 [일괄 적용] 1회가 끝났다는 **도메인 사실**. `$result` 는 `{succeeded: int[], skipped: array}` 다. 부분 처리 안내를 보낼지는 알림 리스너가 판정한다 |
| `claim.{exchange\|return\|refund}.notify_{key}` · `claim.notify_withdrawn` · `claim.notify_withdrawn_on_behalf` | `($claim, array $snapshot)` — 알림 전용 훅. `$snapshot` 은 **발행 시점에 캡처한 스칼라**다: `status`(그 알림이 알리는 상태 값), 교환·반품은 `outstanding_amount`(미수납 청구액, 기준 통화). 알림 발송은 큐에서 돌므로 본문 값은 이 스냅샷에서 만든다 — 신청서를 다시 읽으면 과거 사건의 알림에 지금 값이 실린다 |
| `claim.notify_partially_processed` | `($claim, array $summary)` — `$summary` 는 이번 회차의 건수·결정 표기·상품 줄(`total_count`·`processed_count`·`remaining_count`·`approved_count`·`rejected_count`·`decision_label`·`item_lines`) 문자열 맵이며, 발행 시점의 헤더 상태 값 `status` 가 함께 실린다(본문 변수로는 쓰지 않고 상태 라벨을 만드는 재료다) |
| `claim.payment_cancelled` | `(ClaimPayment $payment, OrderExchange\|OrderReturn\|null $claim, string $reason)` — `$reason` 은 `ClaimPaymentService::CANCEL_REASON_*`(`claim_finalized` / `charge_settled` / `orphan_reaped`). 대상은 언제나 **미수납 대기 행**이라 돈이 오간 사건이 아니다 |
| `claim-image.before_upload` | `(UploadedFile $file, string $claimableType, int $claimableId, string $uploaderType)` — 저장 전 거절 지점(예외를 던지면 파일도 행도 남지 않는다). `$claimableType` 은 신청서 morph 별칭(`exchange`/`return`/`refund`) 또는 미귀속(`pending`, 이때 `$claimableId` 는 주문 ID), `$uploaderType` 은 `customer`/`admin` |
| `claim-image.filter_upload_file` | `(UploadedFile $file)` — 변형본을 돌려주면 저장 파일명·MIME·크기가 그 파일 기준이 된다 |
| `claim-image.after_upload` / `after_delete` | `(ClaimImage $image)` |
| `order_option.after_sync_status` | `(array $changes, string $newStatus, string $source)` — 주문 상태 동기화가 raw update 로 함께 옮긴 주문상품. `$changes` 는 `{order_option_id, order_id, previous, new}` 목록, `$source` 는 `order_status_sync`(결제완료·결제실패 등 처리 서비스) / `bulk_update`(관리자 주문 수정·일괄 상태변경) |

**클레임 훅의 이름이 표준 패턴(`{entity}.{before|after}_{action}`)을 따르지 않는 이유**

클레임 도메인 훅은 `claim.{type}.requested` · `status_changed` · `payment_completed` 처럼 **과거형 사건 이름**을 쓴다. 표준 패턴의 `after_*` 와 뜻이 같지만(모두 일이 끝난 뒤 발화한다) 이름을 바꾸지 않는 이유는 둘이다.

- 한 동작이 여러 사건을 낸다 — 승인 한 번에 `status_changed` 와 `approved` 가 함께 발화하고, 상품이 갈리면 `option_status_changed` 가 따로 선다. `after_approve` 한 줄로는 「전이」와 「승인」 두 층을 나눌 수 없다.
- 알림 전용 훅(`notify_*`)은 도메인 사건과 **다른 축**이다 — 자동 전이의 중간 단계처럼 사건은 있었으나 알리지 않는 조합이 있어 이름으로 구분한다(`ClaimNotificationHooks`).

첨부 훅(`claim-image.*`)은 다른 업로드 지점(`product-image` · `review-image`)과 같은 하이픈 표기와 업로드 트라이어드(`before_upload` → `filter_upload_file` → `after_upload`)를 따른다. `order_option.after_sync_status` · `order_shipping.tracking_updated` 는 전이 훅을 지나지 않는 경로의 사실을 알리는 보조 훅이다.

**발행되지만 활동 로그가 구독하지 않는 클레임 훅**

확장이 쓸 수 있도록 함께 적는다. 활동 로그가 구독하지 않는 이유는 위 "전이는 한 축으로만" 규칙이거나, 알림 전용 훅이기 때문이다.

| 훅 | 인자 | 발행 지점 / 용도 |
|----|------|-----------------|
| `claim.exchange.{approved,rejected,withdrawn,completed}` | `($exchange)` | `OrderExchangeService::fireStatusHooks` — 특정 전이만 구독하려는 확장용 |
| `claim.return.{approved,rejected,withdrawn,completed}` | `($return)` | `OrderReturnService::fireStatusHooks` |
| `claim.refund.{approved,rejected,withdrawn,on_hold}` | `($refund)` | `OrderRefundRequestService::transitionRefund` |
| `claim.{exchange\|return\|refund}.notify_{상태}` (29종) | `($claim)` | `ClaimStatusNotificationListener` — 알림 정의 전용. 상태마다 고유 훅이어야 그 상태의 알림만 나간다 운영자 수신 「신청 접수」(`{유형}_requested_admin`)는 고객이 낸 신청에만 나간다 — 직권 접수(`requested_by_admin`)·반품/교환/취소 발 환불·대리 접수(`admin`) 환불은 추출 단계에서 `context.skip` |
| `claim.notify_withdrawn` | `($claim)` | 철회 관리자 알림(유형 3종 공용) |
| `claim.notify_withdrawn_on_behalf` | `($claim, array $snapshot)` | 대리 철회 안내(고객 수신, 유형 3종 공용 — `claim_withdrawn_on_behalf`). 운영자가 고객 요청으로 대신 철회(`withdrawn_by_admin` 기록)했을 때만 `claim.notify_withdrawn` 과 함께 나간다. 고객 스스로 철회면 나가지 않는다 |
| `claim.items_transitioned` | `($claim, array $result, string $target)` | `AdminClaimService` — 상품 단위 전이가 끝났다는 **도메인 사실**. 「알릴 것인가」를 정하지 않는다 |
| `claim.notify_partially_processed` | `($claim, array $variables)` | 부분 처리 안내(고객 수신). 판정·집계는 `ClaimStatusNotificationListener` 가 위 사실 훅을 받아 단독으로 한다 — 발화 규칙이 두 곳에 생기지 않게 |
| `claim-image.filter_upload_file` (filter) | `(UploadedFile $file)` | 업로드 직전 파일 가공 |
| `claim_payment.{approve,refund,void_approval}` (filter) | 결제 플러그인 연동 계약 | `modules/_bundled/sirsoft-ecommerce/docs/api/claim-payments.md` "결제 플러그인 연동 계약" 이 정본 |

---
<!-- @intent END -->

## 레이아웃 확장

<!-- @generated:layout-extensions START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 대상 | 설명 |
|---|---|
| `resources/extensions/admin-user-ecommerce-data-tab.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 대상 레이아웃 `admin_user_detail` |
| `resources/extensions/admin-user-grade-tab.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 대상 레이아웃 `admin_user_detail` |
| `resources/extensions/admin-user-list-filter-address.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 확장점 `admin_user_list_filters` |
| `resources/extensions/admin-user-list-filter-grade.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 확장점 `admin_user_list_filters` |
| `resources/extensions/admin-user-list-filter-mileage.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 확장점 `admin_user_list_filters` |
| `resources/extensions/admin-user-list-grade-column.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 대상 레이아웃 `admin_user_list` |
| `resources/extensions/admin-user-mileage-tab.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 대상 레이아웃 `admin_user_detail` |
| `resources/extensions/admin_dashboard_commerce.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 대상 레이아웃 `admin_dashboard` |
| `resources/extensions/admin_dashboard_quick_menu.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 확장점 `admin_dashboard_quick_menu` |
| `resources/extensions/checkout_cash_receipt.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 확장점 `shop_checkout_cash_receipt_slot` |
| `resources/extensions/header-currency-selector-admin.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 대상 레이아웃 `_admin_base` |
| `resources/extensions/header-currency-selector-user.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 대상 레이아웃 `_user_base` |
| `resources/extensions/mypage-profile-address-card.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 대상 레이아웃 `mypage/profile` |
| `resources/extensions/mypage-profile-mileage-card.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 대상 레이아웃 `mypage/profile` |
| `resources/extensions/mypage-withdraw-refund-credit-notice.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 확장점 `withdraw_warnings` |
| `resources/extensions/mypage_order_cash_receipt.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 확장점 `mypage_order_cash_receipt_slot` |
| `resources/extensions/register-preference-defaults.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 대상 레이아웃 `auth/register` |
| `resources/extensions/user-account-preference-sync.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 대상 레이아웃 `_user_base` |
| `resources/extensions/user-global-footer-business-info.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 확장점 `user_global_footer` |
<!-- @generated:layout-extensions END -->

<!-- @intent START -->
12개 조각은 전부 **다른 확장·템플릿이 소유한 화면에 끼워 넣는** 것입니다. 이 모듈이 코어나
템플릿 레이아웃을 직접 고치지 않기 위한 장치이며, 대상별로 세 무리입니다:

- **관리자 회원 화면**: 통화·배송국가 필드와 마일리지 탭 (`admin-user-*`)
- **관리자 대시보드**: 커머스 요약 위젯과 빠른 메뉴 (`admin_dashboard_*`). 1.4.2(코어 7.2.2)부터 커머스 요약은 개요 구역의
  옛 확장점 `admin_dashboard_commerce` 가 아니라 대상 레이아웃 `admin_dashboard` 에 overlay 로 붙는다 — 구역 바로가기
  탭 목록(`dashboard_tabs`)에 「커머스」 항목을 덧붙이고(`inject_props` append), 구역은 확장 구역 자리
  (`dashboard_extension_tab_content`)에 DOM id `dashboard_section_commerce` 로 붙인다(늘 보이고, 탭을 누르면 그리로 스크롤).
  탭과 구역은 대시보드 API 와 같은 권한(`sirsoft-ecommerce.dashboard.view`)이 있을 때만 보인다. 빠른 메뉴는 개요 구역의
  `admin_dashboard_quick_menu` 그대로다
- **템플릿 사용자 화면**: 헤더 통화 선택기 · 회원가입 폼의 통화/배송국가 필드 · 마이페이지
  마일리지 카드 · 주문서와 마이페이지의 현금영수증 영역. 회원가입 통화 필드는 고를 수 있는 통화(기본 통화 또는
  환율이 잡힌 통화)가 둘 이상일 때만 그린다 — 하나뿐이면 묻지 않고 가입 뒤 기본 통화 지정 리스너가 정한다

끼워 넣는 대상 화면을 소유한 쪽이 그 자리(슬롯)를 없애면 조각은 **오류 없이 사라집니다.**
그래서 대상 확장을 업그레이드한 뒤에는 이 조각들이 여전히 화면에 나타나는지 눈으로 확인해야
합니다. 반대로 새 조각을 추가할 때는 대상 화면이 그 자리를 제공하는지 먼저 확인합니다.

주문서 현금영수증 조각은 신청 내용을 주문서와 함께 쓰는 확장 칸(`checkoutExtraPayload`)에 싣습니다.
이 칸을 비울 때는 `merge="shallow"`(또는 `replace`)로 쓴다 — 상태 저장의 기본인 깊은 병합으로 빈
객체를 넣으면 기존 키가 하나도 지워지지 않아, 신청을 풀거나 결제수단을 바꿔도 주문 본문에 신청이 남습니다.
<!-- @intent END -->

### 이 모듈 관리자 화면의 첨부 업로더 자리 (1.4.0)

관리자 화면의 업로더 3곳 — 카테고리 이미지(`_panel_form`), 클레임 상세의 운영자 대리 업로드(`_partial_claim_reason`), 상품 이미지
(`_partial_image_upload`) — 는 코어 확장점 `attachment_uploader` 의 기본 업로더(default)다. 업로더 플러그인이 `mode="replace"` 로 바꿀 수 있다.
계약 `uploader` 의 `context.owner` 는 `sirsoft-ecommerce`, `purpose` 는 `category_image`·`admin_claim_images`·`product_images` 다.

- 상품 이미지는 저장 버튼의 `upload:product_images` 신호로 올리고, 저장 흐름이 결과의 `allFiles` 를 이미지 목록으로 쓴다(대체 업로더도
  올릴 파일이 없을 때 `allFiles` 를 채워야 한다). 대표 이미지 지정은 `onPrimaryChange` 콜백, 새 상품은 임시 키·정렬 주소 `null`.
- 카테고리 이미지·클레임 대리 업로드는 고르는 즉시 올리고 정렬 API 가 없어 정렬 주소가 `null` 이다. 클레임 대리 업로드는 동시 업로드 1
  (`policy.maxConcurrentUploads`)을 지켜야 한다 — 서버가 개수 상한을 잠금 없이 판정한다.
- 사용자 화면의 클레임 신청 사진·리뷰 작성 사진은 사용자 템플릿이 같은 확장점을 선택형(`mode: 'select'`)으로 연다.

계약과 규약은 코어 문서 `docs/extension/attachment-uploader.md`.

### PG 플러그인이 결제 정보 카드에 붙일 때의 약속

주문 상세·신청서 상세의 결제 정보 카드에 영수증·입금 안내를 붙이는 PG 플러그인은 아래를 지킨다.

- **카드는 id 로만 찾는다.** 템플릿은 결제 정보 카드에 `id="order_payment_info_panel"` 을 단다(sirsoft-basic 의
  `partials/mypage/orders/_payment` — 회원·비회원 주문 상세와 신청서 상세가 함께 쓴다). 플러그인은 이 id 로만 카드를 찾고,
  화면 제목 글자(「결제 정보」 등)로 찾지 않는다 — 제목은 언어마다 다르다. id 가 없는 템플릿에서는 붙이지 않는다.
- **주문 완료 화면은 결제 금액 요약 id 에 붙인다.** 템플릿은 주문 완료 화면(`shop/order_complete`)의 결제 금액 요약 칸에
  `id="order_complete_payment_summary"` 를 단다. 영수증·매출전표·가상계좌 안내 조각은 이 id 에 `append_child` 로 붙이고,
  화면 주소(`/shop/orders/…/complete`)를 글자로 맞춰 끼우는 스크립트를 쓰지 않는다 — 쇼핑몰 경로를 바꾼 설치본에서 조용히
  빠진다(번들 PG 세 플러그인은 조각으로 옮김).
- **결제 방법 행의 간편결제 이름은 표시 라벨 훅으로 채운다(1.4.1).** 결제 방법 값은 주문 결제 응답의
  `payment_method_display_label ?? payment_method_label` 이다 — 사용자 화면은 템플릿이 단 `id="order_payment_method_row"`(같은
  `_payment` 조각의 결제 방법 행), 관리자 주문 상세는 이 모듈이 단 `id="payment_method_block_{결제 순번}"`, 관리자 클레임 상세 주문 결제
  카드는 `id="cp_payment_method_{결제 순번}"` 이 그 값을 그린다. 플러그인은 필터 `sirsoft-ecommerce.order.filter_payment_method_display_label`
  로 자기 결제에만 이름(「카카오페이 (토스페이먼츠)」)을 채우고, 행 글자를 DOM 으로 고쳐 쓰지 않는다. 두 id 는 플러그인 조각이 별도 줄을
  붙이는 자리로 남겨 둔다 — 행 이름 글자(「결제 방법」「결제수단」)로 찾지 않고, id 가 없으면 붙이지 않는다.
- **날짜는 표시용 값을 그대로 쓴다.** 결제 정보의 입금 기한은 `vbank_due_at_formatted`(사용자 언어·시간대로 서식을 입힌 값)를
  보여 주고, 원시 값(`vbank_due_at`, ISO8601)에 플러그인이 다시 서식을 입히지 않는다. 날짜 서식은 이 모듈(서버)의 책임이다.
  번들 PG 세 플러그인은 모두 표시용 값만 쓴다(나이스페이먼츠 마이페이지 입금 안내도 레이아웃 조각이 `vbank_due_at_formatted` 를 쓴다).

### PG 플러그인이 결제창에 과세 구분을 실을 때의 약속

주문 생성 응답의 `pg_payment_data` 는 면세분이 있는 주문에만 과세 구분 세 값을 싣는다 — `tax_free_amount`(면세, 청구액
`amount` 이하로 자른 값), `tax_amount`(과세 합계, 부가세 포함), `vat_amount`(부가세). 셋 다 청구액과 같은 스냅샷 환산 규칙의
최소 화폐단위 정수이고, 면세분이 없으면 모두 `null` 이다([api/orders.md](api/orders.md) 「pg_payment_data 하위 필드」).

- **면세분이 없으면 과세 구분을 보내지 않는다.** 복합과세는 결제사마다 상점 계약으로 켜는 옵션이라(나이스 「과세 및 면세 지정
  옵션」, KG이니시스 「부가세 업체정함」, KCP `tax_flag=TG03`) 계약 없는 상점에 보내면 결제·취소가 실패할 수 있다.
- **결제 금액 안에서 나눈다.** 면세 합계는 쿠폰 할인 뒤·마일리지 차감 전 값이다. 결제창에는 면세 = `min(tax_free_amount, amount)`,
  과세분 = 나머지, 부가세 = 과세분 × `vat_amount / tax_amount` 로 나눠 합이 결제 금액과 같게 한다(`tax_amount` 가 0 이면 부가세 0,
  키가 없는 구버전 응답이면 기본 세율 10%). 번들 PG(나이스·KCP·KG이니시스)가 같은 규칙을 쓴다. 토스처럼 면세 금액만 받는
  결제사는 면세 금액만 넘긴다.
- **승인 때 실은 구분과 취소 때 실는 구분을 맞춘다.** 승인에 없던 구분을 부분취소에만 실으면 결제사가 거절하고, 승인에 실은
  구분을 취소에서 빼면 면세 상품 환불이 과세분 잔액을 넘을 때 거절된다. 부분취소에 구분을 싣는 플러그인은 승인 때 실었는지를
  결제 기록에 남기고(KG이니시스 `payment_meta.tax_split`), 회차별 면세 몫이 승인 면세액을 넘지 않게 한다(토스 승인 스냅샷 상한).
- **영세(세율 0%)는 면세로 넘긴다(1.3.3).** 상품·옵션의 과세 종류에 영세가 생겼다. 영세는 쇼핑몰 장부에서는 과세표준
  (`total_tax_amount`)에 들고 그중 영세 몫을 `total_zero_rated_amount` 로 따로 기록하지만, 결제사·현금영수증에는 부가세가 없는
  금액이므로 면세에 합산해 넘긴다. `pg_payment_data` 의 `tax_free_amount` 는 면세 + 영세, `tax_amount` 는 과세 합계 − 영세다.
  플러그인이 주문 장부로 직접 나눌 때(부분취소·모바일 승인)는 컬럼을 조합하지 말고 `Order::pgTaxFreeAmount()`(면세 + 영세)와
  `Order::pgTaxableAmount()`(과세 합계 − 영세, 부가세 포함)를 쓴다 — 두 값의 합은 마일리지 차감 전 합계와 같다. 1.3.3 미만과 함께
  돌 수 있는 플러그인은 메서드가 없을 때 면세·과세 합계 컬럼으로 떨어진다(그때는 영세가 없다).

### 현금영수증 발급 페이로드의 면세·부가세 (1.3.3)

필터 `sirsoft-ecommerce.cash_receipt.issue` 의 `$payload` 는 `amount`(발급 총액, 결제 통화)·`tax_free_amount`(그중 면세 몫 — 면세
+ 영세)·`vat_amount`(과세 몫에 든 부가세)를 싣는다. `vat_amount` 는 주문 부가세를 과세 몫(영세 제외) 비율로 나눈 값이라 5% 세율
상품이나 영세가 섞여도 맞는다 — 공급가액·부가세를 나눠 받는 프로바이더는 과세 몫/11 로 다시 계산하지 말고 이 값을 쓴다(KG이니시스).
면세 금액만 받는 프로바이더(토스)는 무시한다. 현금영수증 이력 행의 `tax_free_amount` 도 같은 뜻(면세 + 영세)이다.

### 판매가 할인 · 과세 확정 훅 (계산 판 2, 1.5.0)

새 주문(`order_meta.calculation_version=2`)의 계산은 단계 1-b 판매가 할인과 7-b 과세 확정을 더 지난다. 판이 없는 기존 주문의 재계산은 두 단계를 건너뛴다.

| 훅 | 종류 | 인자 | 쓰는 자리 |
| --- | --- | --- | --- |
| `sirsoft-ecommerce.sale_discount.providers` | filter | 공급자 배열(`SaleDiscountRuleProvider` 구현체: 타임세일·기획전·등급) | 새 판매가 할인 종류를 더한다. 구현체가 아닌 값은 버린다 |
| `sirsoft-ecommerce.calculation.before_sale_discount` | filter | 상품별 후보 규칙, 줄, 할인 문맥(회원·등급·결제수단·국가·기기·견적 여부) | 엔진이 규칙을 고르기 전에 후보를 빼거나 더한다. 상세·목록 견적에서도 발화한다 |
| `sirsoft-ecommerce.calculation.after_sale_discount` | filter | 줄별 소계(`sale_discount`·`sale_discounts`·`coupon_blocked` 포함), 준비된 줄, 계산 입력 | 판매가 할인 결과를 고친다. 계산기에서만 발화(견적 아님) |
| `sirsoft-ecommerce.calculation.after_tax_finalization` | filter | 과세 분류, 준비된 줄, 주문쿠폰 뒤 줄, 적립금 사용 결과, 계산 입력 | 모든 공제 뒤 과세·면세·영세 금액과 부가세가 확정된 자리 |

**상품 가격도 같은 계산기를 지난다.** 목록·검색·상세의 가격은 기본 옵션 1개짜리 주문을 계산기에 넣은 결과라, 위 훅과 `calculation.*` 훅이 모두 상품 가격에도 걸린다(상품마다, 쿠폰 조합을 견줄 때는 조합마다 여러 번). 상품 가격 계산인지는 할인 문맥의 `isQuote()` 나 계산 입력의 `priceOnly` 로 가른다. 훅 안에서 상품마다 조회하지 말고 `$input->reads->remember('확장식별자.키', fn () => …)` 로 한 번만 읽는다. 상품 가격 계산(`$input->priceOnly`)의 결과에는 통화별 표기(`multiCurrency`)가 없다(null) — 훅에서 읽기 전에 확인한다.

| 훅 | 종류 | 인자 | 쓰는 자리 |
| --- | --- | --- | --- |
| `sirsoft-ecommerce.price_quote.preload` | action | 자료 보관함(`CalculationReads`), 상품 컬렉션, 보는 회원 ID | 상품 가격을 계산하기 전에 확장 자료를 한 번에 읽어 보관함에 담는다 |
| `sirsoft-ecommerce.coupon.filter_best_candidates` | filter | 회원이 가진 발급 배열, 계산 입력 | 쿠폰 적용가와 주문서 미리 선택의 후보를 빼거나 더한다 |
| `sirsoft-ecommerce.price_quote.filter_result` | filter | 견적 배열, 상품, 계산 결과, 보는 회원 ID | 상품에 붙는 견적을 고친다. 금액을 바꾸려면 이 훅이 아니라 계산기 훅을 쓴다 — 여기서 바꾼 금액은 주문서에 반영되지 않는다 |

결제수단 조건·최소 수량 조건을 단 할인 규칙을 공급자로 더하면 상품 상세의 결제수단별·수량별 금액 줄도 따라 생긴다.

**판 2 에서 `calculation.after_tax_classification` 의 금액은 잠정값이다.** 2-b 는 과세 종류만 정하고, 금액은 7-b 가 「소계 − 판매가 할인 − 상품쿠폰 − 주문쿠폰 몫 − 적립금 몫」으로 다시 낸다. 과세 금액을 고치는 리스너는 `after_tax_finalization` 으로 옮긴다. `calculation.after_points_usage` 로 적립금 뒤에 공제(예치금 등)를 더하는 확장은 그 금액이 7-b 에 들어가지 않으므로 `after_tax_finalization` 에서 과세 금액도 함께 줄여야 한다 — 그렇지 않으면 현금영수증·PG 과세 구분이 실제 결제보다 크게 나간다.

### 구매확정 훅의 확정 문맥 (1.5.0)

`sirsoft-ecommerce.order-option.after_confirm` 은 네 번째 인자로 확정 문맥 `['source' => 'user'|'guest'|'admin'|'auto', 'actor_id' => ?int]` 를 받는다(세 인자만 받는 기존 리스너는 그대로 동작한다). 고객·관리자·자동 확정이 모두 같은 경로를 지나므로 확정 뒤 처리(적립금·등급 즉시 승급·활동 로그)는 이 훅 하나에 건다. 자동 확정은 주문마다 `sirsoft-ecommerce.order.after_auto_confirm`(주문, 확정한 주문상품 목록, 확정 문맥)을 한 번 더 내고, 예고는 `sirsoft-ecommerce.order.auto_confirm_notice` 로 나간다.

### 회원등급 · 타임세일 · 거래명세서 훅 (1.5.0)

- `sirsoft-ecommerce.member_grade.resolve`(filter): 회원의 지금 등급을 정하는 자리 — 외부 등급 체계와 잇는다. `member_grade.resolve_target`(filter)은 산정 결과 대상 등급을 바꾼다.
- `sirsoft-ecommerce.member_grade.before_change`(action): 등급이 바뀌기 직전(회원 ID, 이전·다음 등급, 사유, 문맥 `{direction, actor_id, reason}`) — 아직 이전 등급 행이 그대로다. 같은 등급 재지정(고정만 걸기)은 변경이 아니라 나지 않는다.
- `sirsoft-ecommerce.member_grade.after_change`(action): 등급이 실제로 바뀐 뒤(이전·다음 등급, 사유). 알림·혜택 지급이 이 훅을 구독한다. 승인 대기로 남으면 `after_pending`. 같은 등급 재지정은 나지 않는다.
- `sirsoft-ecommerce.user_grade.before_assign`·`after_assign`: 관리자 수동 지정 전후.
- `sirsoft-ecommerce.time_sale.after_start`·`after_end`, `exhibition_discount.after_start`·`after_end`: 전환 명령이 시작·종료를 처리한 뒤(가격 캐시·SEO 비움에 쓴다). `time_sale.notify_started`(action)는 알림을 신청한 회원마다 한 번(세일, 회원) 나간다 — 시작 알림이 이 훅을 구독한다.
- `sirsoft-ecommerce.coupon.filter_auto_apply_candidates`(filter): 주문서에 붙일 자동 적용 쿠폰 후보.
- `sirsoft-ecommerce.order.filter_statement`(filter): 거래명세서 응답 배열(공급자·줄·합계·할인 내역)을 고친다.

### 과세 분류 결과 필터의 값 (1.3.3)

필터 `sirsoft-ecommerce.calculation.after_tax_classification` 이 받는 옵션별 분류 행은 `taxable_amount`(과세표준 — 영세 포함)·
`tax_free_amount`·`tax_rate`·`vat_amount` 에 더해 `zero_rated_amount`(그중 영세 몫)와 `tax_status`(실제 적용한 과세 종류 —
옵션 지정 ?? 상품 기본값: `taxable`·`tax_free`·`zero_rated`)를 싣는다. 행을 고쳐 돌려주는 리스너는 두 키를 함께 맞춘다 — 빠지면
합계는 영세 0, 주문상품 행의 과세 종류는 옵션·상품 설정으로 다시 정해진다.

### PG 플러그인이 주문서 결제수단 칸을 볼 때의 약속

주문서의 결제수단 칸은 템플릿이 `id="checkout_payment_method_section"` 을 달고, 결제수단 버튼마다 `data-payment-method`
(결제수단 id — 이 모듈의 결제수단 카탈로그 id)를 단다(sirsoft-basic `partials/shop/_checkout_payment`). 칸을 찾는 플러그인은
이 id·표식으로만 찾고, 칸 제목이나 버튼 이름 글자로 찾지 않는다 — 글자는 언어마다 다르다. 표식이 없는 버튼은 건드리지 않는다.

**결제 통화에 따라 고를 수 없는 수단은 버튼을 숨기지 말고 서버 훅으로 뺀다.** 필터 훅
`sirsoft-ecommerce.checkout.filter_payment_methods_for_currency(array $methodIds, string $currency): array` 에 답하면,
이 모듈이 그 판정을 두 곳에 쓴다.

| 쓰는 곳 | 결과 |
|---|---|
| 주문서 조회·갱신 응답 `allowed_payment_methods` | 템플릿이 결제수단 버튼과 기본 선택을 이 목록으로 거른다 |
| 주문 생성 검증(`CreateOrderRequest` 의 `payment_method`) | 목록 밖 수단을 직접 제출하면 422(`payment_method_not_allowed_for_currency`) |

- 훅은 **뺄 수만** 있다. 원래 목록에 없던 id 를 돌려줘도 무시한다(`CheckoutPaymentMethodFilter`).
- 자기 소유가 아닌 결제수단 id 는 건드리지 않는다 — 여러 PG 플러그인이 같은 훅에 답한다.
- 카탈로그 훅 `sirsoft-ecommerce.settings.filter_available_payment_methods` 는 「어떤 수단이 존재하는가」이고, 이 훅은
  「이 통화에서 고를 수 있는가」다. 통화 제한을 카탈로그 훅에 넣으면 통화를 바꿔도 목록이 따라오지 않는다.
- 예전처럼 주문서 응답을 브라우저에서 고치거나(`window.fetch` 덮어쓰기) 그려진 버튼을 숨기면, 직접 POST 하는 주문을 막지 못하고
  쇼핑몰 경로가 바뀌면 동작하지 않는다. KG이니시스 엔화 제한이 그 방식이었다가 이 훅으로 옮겼다.

### PG 플러그인이 관리자 결제수단 설정 항목을 볼 때의 약속

관리자 쇼핑몰 설정의 결제수단 목록(`admin_ecommerce_settings/_payment_methods_list`·`_payment_methods_cards` — 넓은 화면 표와
좁은 화면 카드)은 항목 루트마다 `data-payment-method`(결제수단 id)를 단다. 브랜드 배지·안내를 붙이는 PG 플러그인(KG이니시스·
NHN KCP·나이스페이먼츠·토스페이먼츠)은 이 표식으로만 항목을 찾고, 이름 글자나 클래스 모양으로 찾지 않는다 — 관리자 언어·화면
폭마다 다르다. 표식이 없는 항목은 건드리지 않는다.

### 다른 확장이 읽는 전역 상태 (상태 계약)

이 모듈은 아래 전역 상태(`_global`) 키를 매니페스트 `state_contracts` 로 공개한다. 결제 플러그인·템플릿 조각처럼 다른 확장이
쇼핑몰 값을 읽어야 하면 이 키만 읽고, 여기 없는 쇼핑몰 화면의 전역 키(목록 필터·모달 상태 등)에는 기대지 않는다 — 내부 값이라 예고
없이 바뀐다. 브라우저에서는 `G7Core.stateContracts.get('<이름>')` 으로 소유자·모양을 확인할 수 있다.

| 키 | 값 | 쓰는 주체 | 읽는 쪽 |
|---|---|---|---|
| `preferredCurrency` | 방문자가 고른 표시 통화 코드(문자열, 예: `KRW`·`JPY`) | 활성 템플릿(`@template`) | 템플릿·이 모듈 화면의 가격 표시, 헤더·회원가입 통화 선택 조각 |
| `availableCurrencies` | 고를 수 있는 통화 목록(배열) | 활성 템플릿 | 통화 선택 조각 |
| `defaultCurrency` | 쇼핑몰 기본 통화 코드(문자열) | 활성 템플릿 | 가격 표시, 통화 선택 조각 |
| `preferredShippingCountry` | 방문자가 고른 배송 국가 코드(문자열) | 활성 템플릿 | 회원정보 수정·배송지 관리·주문서의 배송 국가 필드 |
| `availableShippingCountries` | 고를 수 있는 배송 국가 목록(배열) | 활성 템플릿 | 회원정보 수정·배송지 관리·주문서의 배송 국가 필드 |
| `guestOrderToken` | 비회원 주문 조회 토큰(문자열 또는 `null`) | 활성 템플릿(조회 화면이 발급) | 결제 플러그인의 비회원 영수증·입금 안내 조회 |
| `activeEcommerceSettingsTab` | 쇼핑몰 환경설정 화면의 현재 탭(문자열) | 이 모듈만 | 그 화면에 끼운 다른 확장의 조각(게시판의 쇼핑몰 문의 설정 등) |

- 결제 플러그인은 비회원 토큰을 브라우저 저장소에서 직접 읽지 않고 `_global.guestOrderToken` 하나만 읽는다. 로그아웃하면 템플릿이
  이 값을 비운다.
- 결제 요청의 통화는 이 표의 `preferredCurrency` 가 아니라 주문 생성 응답(`pg_payment_data.currency`)을 쓴다 — 표시 통화는 주문
  뒤에 바뀔 수 있어 청구 통화와 어긋난다.
- 쓰기 허용이 없는 확장이 이 키에 쓰면 정적 검사가 막는다. 키를 바꾸거나 없앨 때는 위 「읽는 쪽」
  확장과 함께 확인한다.

## PG 플러그인 공개 PHP 계약

1.4.0 부터 결제사(PG) 플러그인은 이 모듈의 Model, Service, Repository, 테이블을 직접 쓰지 않고 아래 PHP 계약만 쓴다.
계약은 매니페스트 `public_api` 가 공개하는 `Modules\Sirsoft\Ecommerce\Contracts` 네임스페이스에 있고, 서비스 컨테이너로 주입받는다.
메서드가 늘어도 계약 판(`VERSION`)은 그대로이고, 구현은 이 모듈만 한다.

### 계약 목록

| 계약 | 하는 일 | 주요 메서드 |
|---|---|---|
| `Contracts\Payment\PaymentGatewayBridge` | 아래 다섯 계약(`PaymentLookup`·`OrderAccess`·`ClaimPaymentLookup`·`PaymentLifecycle`·`PersonalPaymentLookup`)을 묶은 것. 보통 이것 하나를 주입받는다 | (하위 계약 전부) |
| `Contracts\Payment\PaymentLookup` | 결제 행 조회와 금액 계산 | `isTransactionPaid`, `findPaymentByTransactionId`, `findPaymentByOrderNumber`, `listEscrowPayments`, `listPaymentsByProvider`, `listPaymentBriefsByProvider`, `findReceiptPayment`, `latestRefund`, `resolveChargeAmount`, `pgTaxSplit`, `earliestRefundTaxSplit`(1.4.3), `describePayment`, `defaultPgProvider` |
| `Contracts\Payment\OrderAccess` | 주문 조회, 구매자 연락처, 비회원 조회 토큰, 관리자 권한 범위 판정 | `findOrderByNumber`, `findOrderModel`, `getShippingAddress`, `findBuyerContact`, `getOrderMeta`, `verifyGuestOrderToken`, `issueGuestOrderToken`, `isOrderWithinScope`, `isTransactionWithinScope`, `orderNumbersWithinScope` |
| `Contracts\Payment\ClaimPaymentLookup` | 클레임(교환, 반품) 추가 결제 건 조회 | `isClaimPaymentNumber`, `findClaimPayment`, `findClaimPaymentModel`, `describeClaimPayment`, `resolveClaimCharge`, `claimPaymentTotals` |
| `Contracts\Payment\PersonalPaymentLookup` | 개인결제(`PP` 채번) 조회와 입금·결제창 닫힘 기록 — 계약은 [api/personal-payments.md](api/personal-payments.md#결제-플러그인-연동-계약) | `isPersonalPaymentNumber`, `findPersonalPaymentModel`, `describePersonalPayment`, `resolvePersonalPaymentCharge`, `recordPersonalPaymentDeposit`, `recordPersonalPaymentDepositAfterClose`, `markPersonalPaymentWindowClosed` |
| `Contracts\Payment\PaymentLifecycle` | 결제 상태 쓰기 | `completePayment`, `failPayment`, `recordPaymentCancellation`, `recordPaymentFailure`, `markPaymentWindowClosed`, `onVbankAccountIssued`, `expireAwaitingDeposit`, `recordDepositAfterCancel`, `cancelOrderForVbankRefund`, `restoreForRetry`, `recordPgAttributes`, `mergePaymentMeta`, `mutatePaymentMetaWithLock`, `scrubPaymentMetaKeys`, `mutateOrderMetaWithLock` |
| `Contracts\Payment\PaymentSampleProvisioner` | API 문서 실측용 샘플 주문과 결제 행 생성(개발 환경 전용) | `ensureSamplePayment` |
| `Contracts\Currency\PriceFormatter` | 쇼핑몰 통화 설정대로 금액 문자열 만들기 | `format` |
| `Contracts\Catalog\ProductProvisioner` | 기본 옵션 1개짜리 상품 만들기(시험 상품 등) | `createSimpleProduct` |

값은 `Contracts\Payment\Data` 와 `Contracts\Catalog\Data` 의 읽기 전용 객체(`PaymentRecord`, `OrderRecord`, `ShippingAddress`,
`RefundRecord`, `ClaimPaymentRecord`, `ClaimPaymentTotals`, `PersonalPaymentRecord`, `ChargeAmount`, `TaxSplit`, `PaymentFilters`, `ReceiptRequester`,
`PaymentCompletion`, `PaymentOutcome`, `PaymentFailure`, `WindowClosure`, `VbankIssuance`, `RetryRestoreRequest`, `RetryRestoreResult`,
`SamplePaymentSpec`, `SimpleProductSpec`, `ProvisionedProduct`, `PaymentBrief`, `BuyerContact`, 열거 `MetaEncoding`)로 주고받는다. 이 객체의 `fromModel()` 같은
생성 도우미는 이 모듈 내부용이라 쓰지 않는다. 공개 예외 메시지는 이 모듈 언어 파일(`exceptions.payment_contract.*`)의 문구이며 로그용이다 —
화면에 보일 문구는 결제사 플러그인이 자기 번역 키로 만든다.

- `listPaymentBriefsByProvider(pg, since, requireMeta)` 는 `listPaymentsByProvider` 와 같은 범위와 조건으로 결제 행을 주문번호, 거래번호,
  결제 meta 세 칸(`PaymentBrief`)으로만 돌려준다. 관리자 주문 목록의 테스트 결제 배지처럼 몇 칸만 보는 목록은 이것을 쓴다 — 결제 행 전체를
  올리지 않아 결제 행이 많아도 메모리가 칸 수만큼만 는다.
- `findBuyerContact(orderNumber)` 는 칸마다 결제 행 구매자 값을, 비어 있으면(null) 배송지 주문자 값을 돌려준다(`BuyerContact`: `name`,
  `email`, `phone`). 결제사 범위를 걸지 않는다 — 현금영수증처럼 주문을 어느 결제사가 받았는지와 무관하게 구매자에게 하는 일에 쓴다.

### 결제 완료 훅의 결제 정보 인자

`sirsoft-ecommerce.order.before_payment_complete` 는 `(Order $order, array $paymentData)` 로 발화한다(결제 금액 0원 주문은 빈 배열).
1.4.0 부터 결제사 플러그인이 `completePayment` 로 결제를 완료하면 `$paymentData` 에 `pg_provider`(결제 행에 기록할 결제사 id,
`takeOverProvider` 를 끈 호출이면 없음)와 `is_escrow`(에스크로 여부)가 함께 실린다. 값이 없는 칸은 그 뒤 결제 행 기록에서 빠진다.

### 공개 예외

| 예외 | 던지는 때 |
|---|---|
| `Contracts\Payment\Exceptions\PaymentNotFound` | 쓰기 대상 주문(또는 결제 행)이 없을 때 |
| `Contracts\Payment\Exceptions\ProviderMismatch` | 다른 결제사가 이미 결제(발급)한 결제 행을 쓰려 할 때 |
| `Contracts\Payment\Exceptions\InvalidPaymentTransition` | 재결제 복구 대상에 결제 완료 이력이나 부분 취소 이력이 있을 때(`reason` 에 사유) |
| `Contracts\Payment\Exceptions\ChargeNotResolvable` | 주문 결제 통화의 환율이 없어 청구액을 계산할 수 없을 때. `InvalidArgumentException` 하위라 그 형으로 잡아도 된다 |
| `Exceptions\PaymentAmountMismatchException` | 결제 완료 처리에서 결제사 승인 금액이 주문 금액과 다를 때(기존 공개 예외 그대로) |

### 결제 행 범위와 결제사 id

- 메서드의 `$pg` 는 호출 결제사 id 다(예: `nhnkcp`). 조회 메서드는 목록도 받는다 — 첫 값이 자기 id, 나머지는 자기 옛 id 다.
- 조회는 자기 결제사 결제 행만 돌려준다(관리자 거래 조회 포함). 단 주문번호로 한 건을 찾을 때 거래번호 조건이 없으면 아직 결제 전인
  행도 보인다 — 주문을 만들 때 쇼핑몰 기본 결제사 id 가 들어가므로, 다른 결제사로 결제하는 콜백도 자기 주문을 찾아야 한다.
- 쓰기는 결제 전 행(대기, 진행 중, 실패, 결제 흔적 없는 취소)이면 결제사 id 가 달라도 진행한다. `takeOverProvider` 를 켠 호출만
  결제 행 결제사 id 를 호출 결제사로 기록한다. 결제(발급) 뒤의 행이 다른 결제사 것이면 `ProviderMismatch` 다.
- 결제사 id 를 바꾼 적이 있으면 `sirsoft-ecommerce.payment.registered_pg_providers` 등록 항목에 `legacy_ids`(옛 id 목록)를 함께 넣는다.
  옛 id 로 남은 결제(발급) 뒤 행도 그 결제사의 쓰기(입금 통보, 환불 장부 등)를 받는다. 선언하지 않으면 옛 행은 `ProviderMismatch` 다.

### 잠금과 처리 단위

- 잠그는 순서는 언제나 주문 → 결제 행이다.
- `completePayment`, `markPaymentWindowClosed`, `onVbankAccountIssued` 에 판정 클로저(`$guard`)를 넘기면 「잠금 → 판정 → 쓰기」가
  한 트랜잭션이 된다. 클로저가 문자열을 돌려주면 그 사유로 아무것도 쓰지 않는다(`PaymentOutcome.applied = false`).
- 판정 클로저가 없으면 결제 완료와 결제 실패 처리는 지금까지와 같은 처리 단위로 돈다 — 결제 완료 훅
  (`order.after_payment_complete` 등)은 커밋 뒤에 발화한다.
- 기존 meta 에 기대는 누적, 이력 덧붙임, 중복 차단은 `mutatePaymentMetaWithLock` 으로 잠금 안에서 한다. 단순 병합은
  `mergePaymentMeta` 다. 결제 meta 를 통째로 바꾸는 결제 완료, 가상계좌 발급은 넘긴 배열로 교체한다.

### 재결제 복구 (`restoreForRetry`)

결제창을 닫아 취소된 주문을 다시 결제할 수 있게 되돌린다. 되돌릴지는 결제사가 판정하고, 이 모듈은 아래만 한다.

- 결제 완료 이력(결제 시각)이나 부분 취소 이력(누적 취소액, 주문 상품 취소 수량)이 있으면 `InvalidPaymentTransition`.
  결제창 닫힘이 남긴 결제 취소 이력은 막지 않는다.
- 결제 실패는 주문에 쓴 쿠폰을 「사용 가능」으로 돌려준다(1.4.2). 복구 때 그 쿠폰을 다시 사용 처리하고(같은 트랜잭션), 다시 쓸 수
  없으면(만료·회수·다른 주문이 사용) 복구 자체를 막는다 — 사유 `coupon_unavailable`(`InvalidPaymentTransition::COUPON_UNAVAILABLE`).
  쿠폰 할인이 든 금액 그대로 재결제가 승인된 뒤에 쿠폰 예외로 돈만 빠지는 상태를 막기 위해서다. 1.4.2 전에 실패해 쿠폰이 이 주문의
  「사용됨」으로 남은 주문은 그대로 복구된다. 예외 문구의 사유는 사람이 읽는 문장이고, 코드는 `reason` 속성에 있다.
- 결제 실패는 주문이 잡은 판매가 할인 원장(타임세일 한정 수량·1인 한도·월 한도)도 푼다. 복구 때 같은 규칙으로 다시 잡는데, 그사이
  다른 주문이 한도를 가져가 다 다시 잡지 못하면 복구 자체를 막는다 — 사유 `discount_limit_exhausted`
  (`InvalidPaymentTransition::DISCOUNT_LIMIT_EXHAUSTED`, 1.5.0). 한도 밖에서 할인가로 결제되지 않게 하기 위해서다.
- 고객이 할 일이 있는 사유(`coupon_unavailable`·`discount_limit_exhausted`)는 `InvalidPaymentTransition::customerMessage()` 가
  고객에게 보일 안내(쿠폰 없이·일반가로 새로 주문)를 돌려준다(그 밖의 사유는 null, 1.5.0). 결제사는 재결제 준비 실패 응답에 그 문구를
  실어 결제 화면이 보이게 한다.
- 주문은 결제 취소 → 주문 대기, 결제 행은 대기로 되돌리고, 결제 실패 처리가 취소로 바꾼 주문 상품도 주문 대기로 되돌린다
  (되돌리지 않으면 재결제가 성공해도 상품이 취소로 남는다).
- 주문 meta 에 `{metaPrefix}_retry_failures`(직전 실패 최근 5건), `{metaPrefix}_retry_count`, `{metaPrefix}_retry_started_at` 를,
  결제 meta 에 `retry_count`, `retry_started_at` 을 남기고 실패 키를 지운다. `metaPrefix` 는 호출 결제사 id 와 같아야 한다.
- 커밋 뒤 `sirsoft-ecommerce.order.after_status_change`(이전 `cancelled`, 이후 `pending_order`),
  `sirsoft-ecommerce.order_option.after_sync_status`(되돌린 상품, 출처 `payment_retry_restore`),
  `sirsoft-ecommerce.order.payment_retry_restored`(주문, 결제사 id, 복구 전 주문)를 발화하고 활동 로그 `order.payment_retry_restored` 를 남긴다.

### 훅으로 받은 Model

결제 훅(`payment.refund`, `payment.close_vbank`, `claim_payment.*` 등)은 지금처럼 `Order`, `OrderPayment`, `ClaimPayment`, `OrderRefund`
Model 을 넘긴다(매니페스트 `public_api.readonly_models`). 플러그인은 그 Model 을 타입힌트와 속성 읽기로만 쓰고, 판정 값(가상계좌 여부,
취소 가능액 등)은 `describePayment()`, `describeClaimPayment()`, `pgTaxSplit()` 로 읽는다. 승인 때 과세 구성을 남기지 않은 옛 결제는 `earliestRefundTaxSplit()`(세금 값을 담은 가장 이른 환불의 취소 전 값)로 판정한다 — 훅으로 받은 주문의 `refunds()` 관계를 직접 조회하지 않는다. 쓰기는 주문번호로 `PaymentLifecycle` 를 부른다.
플러그인 자기 공개 훅이나 공개 Support 클래스(`ClaimPaymentCallback`, `ClaimPaymentRedirect`)에 Model 을 넘겨야 할 때는
`findOrderModel()`, `findClaimPaymentModel()` 로 받는다 — 읽기 전용이며 그 Model 로 쓰기나 조회를 하지 않는다.

### PG 가 아닌 확장이 쓰는 계약 (상품·카테고리 조회, 환율 반영)

배너 위치처럼 상품·카테고리를 고르는 확장과 환율 제공 확장도 같은 원칙으로 아래 계약만 쓴다(1.4.0). 상품·카테고리 Model,
Repository, 설정 서비스(`EcommerceSettingsService`)는 이 모듈 내부다.

| 계약 | 하는 일 | 주요 메서드 |
|---|---|---|
| `Contracts\Catalog\ProductDirectory` | 상품 찾기와 이름, 주소 | `findByCode`, `findById`, `findByIds`, `labelsByCodes`, `search`(전시 중인 상품만, 최근 등록 순) |
| `Contracts\Catalog\CategoryDirectory` | 카테고리 찾기와 경로 이름, 주소 | `findBySlug`, `findById`, `findByIds`, `pathLabelsBySlugs`, `search`(깊이와 정렬 순서 순) |
| `Contracts\Currency\ExchangeRateGateway` | 통화 설정 읽기와 환율 반영 | `getCurrencySettings`, `applyExchangeRates(rates, source)` |
| `Contracts\Catalog\OptionStock` (1.4.2) | 옵션 재고 읽기와 멱등 증감 | `get(optionId)`, `adjust(optionId, delta, idempotencyKey, reason, ?expectedSku)` |

- 값은 읽기 전용 객체 `Contracts\Catalog\Data\ProductSummary`(`id`, `code`, `label`, `url`), `CategorySummary`(`id`, `slug`, `label`,
  `pathLabel`, `url`), `Contracts\Currency\Data\CurrencySettings`(`defaultCurrency`, `rateProvider`, `currencies`),
  `ExchangeRateApplyResult`(`applied`, `unchanged`, `skipped`)다. `fromModel()` 은 이 모듈 내부용이다.
- `applyExchangeRates` 는 `source` 가 언어/통화 설정에서 고른 환율 제공자와 다르면 아무것도 저장하지 않고 빈 결과를 돌려준다.
  바뀐 통화가 있을 때만 저장하고 `sirsoft-ecommerce.currency.after_apply_rates` 를 발화한다. 저장이 실패하면 공개 예외
  `Exceptions\ExchangeRateSaveException`(매니페스트 `public_api.classes`)을 던지므로 호출하는 쪽이 잡아 자기 실패 기록으로 남긴다.
- `OptionStock::adjust()` 는 한 트랜잭션에서 멱등 기록 조회 → 옵션 잠금 → 기대 SKU 대조 → 음수 거부 → 멱등 기록 → 증감 → 상품 재고
  동기화 → `stock.after_change`(사유 `external_adjust`, 줄 `eventKey` = 넘긴 멱등 키, 문맥 `externalReason` = 넘긴 사유) 순으로 한다.
  같은 키로 다시 부르면 반영하지 않고 첫 결과를 `replayed = true` 로 돌려준다. **멱등 키는 이커머스 전체에서 유일**하므로 호출 확장이
  자기 식별자를 앞에 붙인다(`acme-pos:sale:20261207-0001`, 최대 191자). 사유는 1~100자 자유 문자열이다.
- 거부: 기대 SKU 가 현재 SKU 와 다르면 `Exceptions\OptionStockMismatchException`, 결과가 음수면 `Exceptions\InsufficientStockException`
  (둘 다 매니페스트 `public_api.classes`), 옵션이 없거나 키·사유 형식이 틀리면 `InvalidArgumentException`. 거부된 호출은 멱등 기록을
  남기지 않아 고친 값으로 같은 키를 다시 쓸 수 있다.
- SKU 는 비어 있을 수 있고 유일하지 않다 — 식별자는 옵션 id 다. 자기 상품 코드 ↔ 옵션 id 대응을 들고 있는 확장은 `expectedSku` 로
  엇갈린 대응을 걸러낸다. 호출 확장도 자기 증감의 `stock.after_change` 를 받으므로 멱등 키로 자기 변동을 가려낸다.
- 이 계약에 기대는 확장은 `dependencies`(또는 버전 제약형 `integrations`)에 `sirsoft-ecommerce: ">=1.4.0"`(`OptionStock` 은 `>=1.4.2`) 을 적는다. 선택 연동이면
  계약이 바인딩됐는지(`app()->bound(ProductDirectory::class)`)도 함께 보고 기능을 켠다.

### 시험 상품의 통화 (`ProductProvisioner`)

쇼핑몰 상품 가격은 언제나 기본 통화로 저장되고, 표시와 결제 때 환율로 환산된다(상품마다 다른 통화 가격을 두지 않는다).
`SimpleProductSpec.currency` 에 기본 통화가 아닌 통화(예: `JPY`)를 주면, 지금 환율로 그 통화로 환산했을 때 정확히 같은 금액이 되는
기본 통화 가격을 골라 저장한다. 환율이 바뀌면 환산 금액도 따라 바뀐다. 통화 설정에 없거나 환율이 없는 통화는 `InvalidArgumentException` 이다.

## 미들웨어

<!-- @generated:middleware START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 미들웨어 | 부착 대상(targets) | 우선순위 |
|---|---|---|
| `DetectDevice` | `everything` | - |
| `ResolveShippingCountry` | `api.modules.sirsoft-ecommerce.products.*`, `api.modules.sirsoft-ecommerce.cart.*`, `api.modules.sirsoft-ecommerce.checkout.*`, `api.modules.sirsoft-ecommerce.user.orders.store` | - |
| `EnsureGuestPurchaseAllowed` | `api.modules.sirsoft-ecommerce.cart.store`, `api.modules.sirsoft-ecommerce.cart.update-quantity`, `api.modules.sirsoft-ecommerce.cart.change-option`, `api.modules.sirsoft-ecommerce.checkout.store`, `api.modules.sirsoft-ecommerce.checkout.show`, `api.modules.sirsoft-ecommerce.checkout.update`, `api.modules.sirsoft-ecommerce.user.orders.store` | - |
| `VerifyGuestOrderToken` | `api.modules.sirsoft-ecommerce.guest.orders.cancel`, `api.modules.sirsoft-ecommerce.guest.orders.estimate-refund`, `api.modules.sirsoft-ecommerce.guest.orders.update-shipping-address`, `api.modules.sirsoft-ecommerce.guest.orders.update-extra-fields`, `api.modules.sirsoft-ecommerce.guest.orders.confirm-option`, `api.modules.sirsoft-ecommerce.guest.orders.cash-receipt.*`, `api.modules.sirsoft-ecommerce.guest.orders.claimable-options`, `api.modules.sirsoft-ecommerce.guest.orders.claims.*`, `api.modules.sirsoft-ecommerce.guest.orders.exchanges.*`, `api.modules.sirsoft-ecommerce.guest.orders.returns.*`, `api.modules.sirsoft-ecommerce.guest.orders.refund-requests.*`, `api.modules.sirsoft-ecommerce.guest.orders.claim-images.*`, `api.modules.sirsoft-ecommerce.guest.orders.claim-payments.*` | - |
<!-- @generated:middleware END -->

<!-- @intent START -->
네 미들웨어 모두 `getMiddleware()` 로 **부착 대상을 스스로 선언**합니다(self-gate). 커널
미들웨어 그룹을 직접 조작하거나 라우트 파일에 FQCN 을 붙이지 않습니다.

| 미들웨어 | 왜 필요한가 | 대상 |
|---|---|---|
| `DetectDevice` | 주문에 기기 유형(`DeviceTypeEnum`)을 남겨 매출을 채널별로 볼 수 있게 합니다 | 전역(`/`) — 유일한 광역 타게팅이며, 판정 결과를 요청에 실을 뿐 흐름을 바꾸지 않습니다 |
| `ResolveShippingCountry` | 배송 국가가 정해져야 배송비와 취급 통화가 결정됩니다. 상품·장바구니·체크아웃 응답이 국가에 따라 달라지는 이유입니다 | 상품·장바구니·체크아웃·주문 생성 라우트 |
| `VerifyGuestOrderToken` | 비회원 주문 조회·취소는 로그인 대신 발급된 토큰으로 신원을 증명합니다 | 비회원 주문 라우트 5종 |
| `EnsureGuestPurchaseAllowed` | 비회원 장바구니·구매를 끈 상점에서 비회원의 담기·주문서·주문 생성을 403(`guest_cart_disabled`·`guest_checkout_disabled`)으로 막습니다. 판정은 `GuestPurchasePolicy` 한 곳이고 로그인한 요청은 그대로 통과합니다 | 장바구니 담기·수량·옵션 변경, 주문서 생성·조회·다시 계산, 주문 생성 라우트 |

`VerifyGuestOrderToken` 이 붙은 라우트를 새로 추가할 때는 **그 라우트 이름을 이 선언에 함께
추가**해야 합니다. 빠뜨리면 인증 없이 남의 주문에 접근할 수 있는 경로가 생기는데, 정상 응답이
나가므로 오류도 로그도 남지 않습니다.

비회원 클레임 라우트(`guest/orders/{orderNumber}/claims/…` 계열)도 `VerifyGuestOrderToken`
대상입니다 — 주문 조회 토큰이 곧 신원이므로 비회원은 신청·수정·철회·결제·첨부까지 같은 토큰으로
합니다. 새 비회원 클레임 라우트를 추가하면 그 이름을 이 선언에 함께 넣어야 합니다.
<!-- @intent END -->

## 브로드캐스트 채널

<!-- @generated:channels START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
_등록하는 브로드캐스트 채널이 없습니다._
<!-- @generated:channels END -->

<!-- @intent START -->
0개입니다. 이 모듈은 WebSocket 실시간 반영을 제공하지 않습니다 — 주문 알림은 전부 코어
`GenericNotification`(mail/database) 경유이고, 관리자 화면의 새 주문 표시는 화면 재조회로
갱신됩니다.

실시간이 필요하면 이 모듈이 발행하는 `order.*` action 훅을 구독해 소비하는 쪽에서
`HookManager::broadcast()` 로 자기 채널에 내보냅니다. 이 모듈에 채널을 추가하는 것이 아니라
그 방향이 맞습니다 — 상점마다 실시간이 필요한 화면이 다르기 때문입니다.
<!-- @intent END -->

## 스케줄

<!-- @generated:schedules START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 스케줄 | 주기 | 설명 |
|---|---|---|
| `cancel-pending-orders` | `0 0 * * *` | 입금 기한 만료 주문 취소 |
| `auto-confirm-purchases` | `0 * * * *` | 자동 구매확정 |
| `notify-auto-confirm` | `0 9 * * *` | 자동 구매확정 예고 |
| `expire-grade-locks` | `0 3 * * *` | 회원등급 고정 만료 |
| `process-sale-transitions` | `*/5 * * * *` | 판매가 할인 시작·종료 처리 |
| `grant-grade-benefits` | `20 0 * * *` | 회원등급 정기 혜택 지급 |
| `evaluate-member-grades` | `30 3 * * *` | 회원등급 정기 산정 |
| `notify-grade-demotion` | `0 10 * * *` | 등급 강등 예고 |
| `prune-expired-carts` | `0 0 * * *` | 만료 장바구니 삭제 |
| `prune-temp-product-images` | `0 0 * * *` | 임시 상품 이미지 삭제 |
| `prune-temp-category-images` | `0 0 * * *` | 임시 카테고리 이미지 삭제 |
| `prune-temp-orders` | `0 * * * *` | 만료 임시 주문 삭제 |
| `earn-mileage` | `0 * * * *` | 지연 마일리지 적립 |
| `expire-mileage` | `0 0 * * *` | 마일리지 소멸 |
| `notify-expiring-mileage` | `0 0 * * *` | 소멸 예정 마일리지 알림 |
| `issue-birthday-coupons` | `5 0 * * *` | 생일 쿠폰 발급 |
| `notify-expiring-coupons` | `10 0 * * *` | 쿠폰 만료 임박 알림 |
| `reconcile-mileage-balance` | `0 0 * * *` | 마일리지 잔액 교정 |
| `aggregate-stats` | `0 * * * *` | 판매 현황 집계 |
| `prune-pending-claim-images` | `0 0 * * *` | 클레임 임시 첨부 삭제 |
| `cancel-orphan-claim-payments` | `0 0 * * *` | 고아 클레임 결제 취소 |
| `expire-personal-payments` | `*/10 * * * *` | 개인결제 기한 만료 |
| `notify-overdue-collections` | `0 0 * * *` | 회수 지연 알림 |
| `prune-exports` | `0 * * * *` | 내보내기 파일 정리 |
<!-- @generated:schedules END -->

<!-- @intent START -->
14개 스케줄이 이 모듈의 **시간 축 동작 전부**입니다(7.2.0 부터 설치·업데이트 때 코어 스케줄 관리에 등록되고, 운영자는 관리자 > 스케줄 관리 또는 이커머스 설정의 「스케줄」 탭에서 켜고 끕니다). 이 중 5개는 실행 조건(`enabled_condition`, `module_setting` · `truthy`)이 모듈 설정 토글에 묶여 있어 그 설정이 꺼져 있으면 실행되지 않습니다 —
`cancel-pending-orders`(주문 설정의 미입금 자동취소) · 마일리지 4종(마일리지 사용/소멸/소멸
알림/잔액 교정). `aggregate-stats`(대시보드 집계)는 설정 화면이 없는 config 값 `dashboard.scheduler_enabled` 를 커맨드 안에서만 확인하고 스케줄 조건은 두지 않습니다. 임시 데이터 정리 4종과 클레임 정리 3종은 조건 없이 상시 동작하며 보존
기간을 커맨드 안에서 판정합니다. 조건이 가리키는 설정 키가 없으면 선언한 `default`(이 모듈은 `true`)로 **켜진 것으로
간주**되므로, 새 토글을 도입할 때는 설정 기본값을 먼저 넣어야 의도한 초기 상태가 됩니다.

| 커맨드 | 없으면 생기는 일 |
|---|---|
| `cancel-pending-orders` | 입금하지 않은 주문이 재고를 계속 점유합니다 |
| `prune-expired-carts` · `prune-temp-orders` · `prune-temp-product-images` | 임시 데이터가 무한히 쌓입니다 (`prune-temp-product-images` 는 이름과 달리 저장하지 않았거나 본문에서 빠진 본문 미디어도 같은 보존기간으로 지웁니다) |
| `prune-temp-category-images` | 새 카테고리 폼에서 올리고 저장하지 않은 임시 이미지(행·파일·썸네일)가 무한히 쌓입니다 |
| `earn-mileage` | "배송완료 N일 후 적립" 같은 지연 적립이 영영 이루어지지 않습니다 |
| `expire-mileage` · `notify-expiring-mileage` | 소멸 기한이 지난 마일리지가 계속 사용 가능하고, 사전 안내가 나가지 않습니다. 사전 안내는 적립 묶음마다 한 번입니다(`expiry_notified_at`) |
| `reconcile-mileage-balance` | 표시용 잔액 캐시가 원장과 어긋난 채 남습니다 (원장이 SSoT 이므로 금전 판정 자체는 안전합니다) |
| `aggregate-stats` | 대시보드 판매 현황이 갱신되지 않습니다 |
| `prune-pending-claim-images` | 신청서에 붙지 못한 채 남은 첨부 임시 파일이 무한히 쌓입니다 |
| `cancel-orphan-claim-payments` | 결제창에서 돌아오지 않은 클레임 추가결제 건이 결제 대기로 영영 남아 그 신청서가 다음 단계로 못 갑니다 |

이 중 **재고와 금전에 직접 영향을 주는 것은 `cancel-pending-orders` 와 마일리지 3종**입니다.
서버에 스케줄러가 등록되지 않은 설치에서는 이 넷이 침묵하는 것이 유일한 증상이며, 오류가 나지
않으므로 운영자가 알아채기 어렵습니다.

**이미 쌓인 임시 카테고리 이미지(1.4.0 이전 업로드)**: `prune-temp-category-images` 는 1.4.0 에서 생겼으므로 그 전에
새 카테고리 폼에서 올리고 저장하지 않은 이미지가 남아 있을 수 있습니다. 업데이트 뒤 첫 자정 실행부터 보존기간(2일)이 지난
것을 한 회차에 500건씩 오래된 순으로 지우고, 남은 것은 다음 날 이어 지웁니다. 쌓인 양은
`php artisan sirsoft-ecommerce:prune-temp-category-images --dry-run` 으로 먼저 보고, 하루씩 기다리지 않고 한 번에 비우려면
`--limit` 을 늘려 직접 실행합니다(예: `--limit=5000`). 대상은 `temp_key` 가 남고 `category_id` 가 빈 행(폼에서 뺀 소프트 삭제
행 포함)뿐이라 저장된 카테고리의 이미지는 건드리지 않습니다. 파일은 저장소 드라이버로 지우므로 그 이미지의 썸네일도 함께 지워집니다.

새 스케줄을 추가할 때는 `command` 와 함께 **`schedule` 키를 반드시 선언**합니다 — 이 키가
없으면 코어 스케줄 등록부가 그 항목을 건너뛰는데, 예외도 경고도 남지 않아 "등록했는데 돌지
않는다"가 됩니다.
<!-- @intent END -->

## 알림 정의

### 배포 절차 — 신설 정의가 실제로 발화하려면

**템플릿이 없는 수단(7.2.0)** 쇼핑몰 환경설정 알림 탭의 수단 하위 탭에서 그 수단 template 이 없는 정의에는 「템플릿 만들기」 스위치가 선다. 켜면 수단을 정의에 더해 저장하고 코어가 빈 template(꺼짐)을 만든다(코어 `docs/backend/notification-system.md` 「운영자가 켠 발송 수단의 빈 템플릿」). 안내 문구와 거절 시 되돌림(`ecommerce_notif_definitions_list` remount)은 코어 화면과 같다.

알림 정의는 선언형 산출물이라 `module:update` 가 돌 때 동기화된다. 그런데 **정의 목록은
캐시된다** — 새 `type` 을 선언만 하고 배포하면 캐시가 옛 목록을 계속 들고 있어 그 알림이
**아무 오류 없이 안 나간다**. 훅은 발화하는데 받을 정의가 없어 조용히 끝난다.

배포 순서:

1. `php artisan module:update sirsoft-ecommerce --force` — 선언형 산출물(권한·메뉴·알림) 동기화
2. `php artisan optimize:clear` — 정의 캐시 비우기. **이 단계를 빼면 신설 알림이 조용히 안 나간다**
3. 확인: 환경설정 › 알림 설정 목록에 새 `type` 이 보이는가
   (자동 확인은 `modules/_bundled/sirsoft-ecommerce/tests/Feature/Notifications/StaffNotificationDefinitionsSeedTest.php` 가 같은 축을 잰다)

기존 정의의 **수신자·링크를 바꾼 경우**는 한 가지가 더 있다. 운영자가 그 템플릿을 관리
화면에서 한 번이라도 고쳤으면 그 값이 `user_overrides` 로 보존되어 새 기본값이 반영되지
않는다 — 대상 알림을 릴리스 노트에 적고, 운영자가 [기본값 복원]을 실행하도록 안내한다.

<!-- @generated:notifications START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 알림 키 | 채널 |
|---|---|
| `order_confirmed` | `mail`, `database` |
| `order_pending_deposit` | `mail`, `database` |
| `order_shipped` | `mail`, `database` |
| `order_delivered` | `mail`, `database` |
| `order_completed` | `mail`, `database` |
| `order_cancelled` | `mail`, `database` |
| `new_order_admin` | `mail`, `database` |
| `new_order_seller` | `mail` |
| `order_confirmed_admin` | `mail`, `database` |
| `order_completed_admin` | `mail`, `database` |
| `deposit_after_cancel_admin` | `mail`, `database` |
| `inquiry_received` | `mail`, `database` |
| `inquiry_replied` | `mail`, `database` |
| `mileage_expiring_soon` | `mail`, `database` |
| `coupon_expiring_soon` | `mail`, `database` |
| `mileage_earned` | `mail`, `database` |
| `mileage_deducted` | `mail`, `database` |
| `mileage_restored` | `mail`, `database` |
| `mileage_expired` | `mail`, `database` |
| `order_partially_cancelled` | `mail`, `database` |
| `review_replied` | `mail`, `database` |
| `review_approved` | `mail`, `database` |
| `review_rejected` | `mail`, `database` |
| `order_custom_email` | `mail` |
| `identity.purpose.checkout_verification` | `mail` |
| `order_auto_confirm_notice` | `mail`, `database` |
| `order_auto_confirmed` | `mail`, `database` |
| `member_grade_promoted` | `mail`, `database` |
| `member_grade_demoted` | `mail`, `database` |
| `member_grade_demotion_notice` | `mail`, `database` |
| `time_sale_started` | `mail`, `database` |
| `export_completed` | `database` |
| `export_failed` | `database` |
| `exchange_requested` | `mail`, `database` |
| `exchange_requested_admin` | `mail`, `database` |
| `exchange_payment_requested` | `mail`, `database` |
| `exchange_payment_completed` | `mail`, `database` |
| `exchange_payment_completed_admin` | `mail`, `database` |
| `exchange_approved` | `mail`, `database` |
| `exchange_on_hold` | `mail`, `database` |
| `exchange_rejected` | `mail`, `database` |
| `exchange_collection_ready` | `mail`, `database` |
| `exchange_collecting` | `mail`, `database` |
| `exchange_collected` | `mail`, `database` |
| `exchange_redelivery_ready` | `mail`, `database` |
| `exchange_redelivering` | `mail`, `database` |
| `exchange_redelivered` | `mail`, `database` |
| `exchange_completed` | `mail`, `database` |
| `return_requested` | `mail`, `database` |
| `return_requested_admin` | `mail`, `database` |
| `return_payment_requested` | `mail`, `database` |
| `return_payment_completed` | `mail`, `database` |
| `return_payment_completed_admin` | `mail`, `database` |
| `return_approved` | `mail`, `database` |
| `return_on_hold` | `mail`, `database` |
| `return_rejected` | `mail`, `database` |
| `return_collection_ready` | `mail`, `database` |
| `return_collecting` | `mail`, `database` |
| `return_collected` | `mail`, `database` |
| `return_completed` | `mail`, `database` |
| `refund_requested` | `mail`, `database` |
| `refund_requested_admin` | `mail`, `database` |
| `refund_approved` | `mail`, `database` |
| `refund_on_hold` | `mail`, `database` |
| `refund_rejected` | `mail`, `database` |
| `refund_completed` | `mail`, `database` |
| `claim_withdrawn` | `mail`, `database` |
| `claim_withdrawn_on_behalf` | `mail`, `database` |
| `claim_partially_processed` | `mail`, `database` |
| `exchange_collection_tracking_registered` | `mail`, `database` |
| `exchange_redelivery_tracking_registered` | `mail`, `database` |
| `return_collection_tracking_registered` | `mail`, `database` |
| `exchange_collection_overdue` | `mail`, `database` |
| `personal_payment_requested` | `mail`, `database` |
| `personal_payment_awaiting_deposit` | `mail`, `database` |
| `personal_payment_paid` | `mail`, `database` |
| `personal_payment_paid_admin` | `mail`, `database` |
| `personal_payment_refunded` | `mail`, `database` |
| `personal_payment_expired` | `mail`, `database` |
| `personal_payment_expired_admin` | `mail`, `database` |
<!-- @generated:notifications END -->

<!-- @intent START -->
39종 모두 코어 `GenericNotification` 을 쓰며 개별 Notification 클래스를 두지 않습니다. 채널은
전부 `mail` + `database` 이고, 어느 채널로 보낼지는 환경설정 "알림" 탭에서 운영자가 정합니다.

수신자는 셋으로 갈립니다 — 구매자에게 가는 것(`order_confirmed` · `order_pending_deposit` ·
`order_shipped` · `order_delivered` · `order_completed` · `order_cancelled` ·
`mileage_expiring_soon` · `inquiry_replied`), 운영자에게 가는 것(`new_order_admin` ·
`inquiry_received`)입니다.

**비회원 주문도 알림을 받습니다.** 이때 리스너는 `trigger_user_id` 대신 context 표준 키
`guest_recipient: {email, name, locale}` 만 채우고, 수신자 해석·채널 게이트·발송은 전적으로
코어가 담당합니다. 채널별 비회원 발송 허용은 코어 `config/notification.php` 의 채널 메타
`allow_guest` 가 정하므로, 새 채널을 쓰려면 그 선언을 먼저 확인해야 합니다.

새 알림을 추가할 때는 이 선언과 함께 메일 템플릿(`ecommerce_mail_templates`)과 다국어 키가
필요합니다 — 선언만 추가하면 발송은 되지만 본문이 비어 나갑니다.

클레임(교환·반품·환불) 알림은 **고객이 볼 수 있는 상태 전이 전수**에 하나씩 대응합니다 —
접수 · 결제 요청 · 결제 완료 · 승인 · 보류 · 반려 · 회수 단계 · 재발송 단계 · 완료 · 철회. 발송은
`ClaimStatusNotificationListener` 가 `claim.*` 훅을 받아 수행하고, 비회원 신청서는 위와 같은
`guest_recipient` 규약을 씁니다. 상태를 하나 더하면 알림 정의도 하나 더해야 합니다 — 정의가 없는
상태는 전이는 되는데 알림만 조용히 빠집니다.

환불 완료(`refund_completed`) 본문은 실제로 돈이 간 수단을 말합니다. 변수 `refund_breakdown` 은 현금 줄과
마일리지 줄을 합친 여러 줄 문자열(빈 줄 없음)이고, 낱개 변수 `refund_method_label`(현금 0 이면 마일리지 라벨) ·
`refund_cash_amount` · `refund_points_amount` 도 함께 실립니다. 「마일리지로 환불」은 현금분도 마일리지로 지급되므로
마일리지 한 줄로 합쳐집니다.
<!-- @intent END -->

### 주문 알림의 판매가 할인 변수 (1.5.0)

주문 알림(입금 안내·결제 완료·구매 확정과 운영자용 신규 주문·결제완료·구매확정·취소 주문 입금)은 판매가 할인(타임세일·기획전·회원등급)을
받은 주문에 `sale_discount_amount`(결제 통화로 적은 할인 합계)와 `sale_discount_note`(받는 사람 언어의 안내 문구)를 싣는다.
할인이 없으면 둘 다 빈 값이다. 안내 문구는 앞에 공백이 붙어 있어 `{total_amount}{sale_discount_note}` 처럼 금액 바로 뒤에 붙여 쓴다 —
따로 줄을 만들면 할인이 없는 주문에 빈 줄이 남는다. 모듈을 업데이트해도 운영자가 고친 본문은 바뀌지 않으므로, 고친 본문에는 변수를
직접 넣는다.

### 알림 변수의 날짜·시각은 사이트 시간대

알림 본문에 들어가는 날짜·시각 변수(입금 기한 `deposit_due_at`, 반송 기한 `collection_due_date`, 선교환 안내의 날짜,
마일리지 소멸일 `expires_date`, 회수 지연 일수 `overdue_days`)는 **사이트 기본 시간대**(관리자 › 환경설정 › 일반의
시간대)로 만든다. 보는 사람 시간대(`TimezoneHelper::toUser*`)를 쓰지 않는 이유는, 알림 데이터가 **그 알림을 일으킨
요청** 안에서 만들어지기 때문이다 — 관리자가 배송·교환을 처리하면 관리자 시간대가, 큐·콘솔이면 사이트 시간대가 들어가
같은 알림이 경로마다 달라진다. DB 의 UTC 값을 그대로 `->format()` 하면 사이트 시각과 시간대 차이만큼 어긋난다.

```php
// 날짜만
'collection_due_date' => TimezoneHelper::toSiteDateString($exchange->collection_due_at) ?? '',
// 기존 템플릿과 형식(Y-m-d H:i)을 맞춰야 할 때
'deposit_due_at' => $dueAt?->copy()->setTimezone(TimezoneHelper::getSiteTimezone())->format('Y-m-d H:i') ?? '',
```

외부 확장이 이 모듈의 알림 훅을 직접 쏘면서 날짜 인자를 넘길 때도 같은 기준으로 문자열을 만든다.

## 활동 로그 훅

> 이 확장이 코어 활동 로그(`activity_logs`)에 기록을 남기기 위해 구독하는 훅 **181종**(등록 183건)입니다
> (등록이 2건 많은 것은 `order.after_create` 와 `order-option.after_confirm` 을 관리자 관점과
> 구매자 관점 두 리스너가 각각 구독하기 때문입니다).
> 코어 `docs/backend/activity-log-hooks.md` 에 있던 목록을 이 확장 소유로 옮긴 것입니다 —
> 확장이 훅을 더할 때 코어 문서를 고쳐야 하던 역방향 의존을 없애기 위해서입니다. 코어 문서에는
> 총계와 이 문서로의 링크만 남습니다.

> 새 항목을 추가하면 action 라벨과 description 본문을 이 모듈의 `src/lang/{ko,en}/activity_log.php`
> 와 번들 일본어 팩에 함께 정의합니다. description 은 리스너가 `sirsoft-ecommerce::activity_log.description.*`
> 키로 남기므로 모듈 lang 에서 해석되고, action 라벨은 **모듈 lang 을 먼저** 찾은 뒤 없을 때만 코어
> `lang/{ko,en}/activity_log.php` 로 내려갑니다.

### 이커머스 모듈 훅

**모듈**: `sirsoft-ecommerce`
**등록 183건 / 훅 181종** (11개 Listener)

#### PersonalPaymentActivityLogListener (17훅)

**파일**: `modules/_bundled/sirsoft-ecommerce/src/Listeners/PersonalPaymentActivityLogListener.php`

개인결제 — 관리자 작업은 관리자, 고객 결제·PG 통보·스케줄은 그 주체로 남는다(`ResolvesActivityLogType`). 휴대폰·이메일은 가린 값만 남긴다.

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.personal_payment.after_create` | `handleCreated` | `personal_payment.create` | 요청 주체 | PersonalPayment |
| `sirsoft-ecommerce.personal_payment.after_update` | `handleUpdated` | `personal_payment.update` | 요청 주체 | PersonalPayment |
| `sirsoft-ecommerce.personal_payment.after_update_memo` | `handleMemoUpdated` | `personal_payment.memo_update` | 요청 주체 | PersonalPayment |
| `sirsoft-ecommerce.personal_payment.after_regenerate_link` | `handleLinkRegenerated` | `personal_payment.regenerate_link` | 요청 주체 | PersonalPayment |
| `sirsoft-ecommerce.personal_payment.after_send` | `handleSent` | `personal_payment.send` | 요청 주체 | PersonalPayment |
| `sirsoft-ecommerce.personal_payment.after_cancel` | `handleCancelled` | `personal_payment.cancel` | 요청 주체 | PersonalPayment |
| `sirsoft-ecommerce.personal_payment.after_delete` | `handleDeleted` | `personal_payment.delete` | 요청 주체 | PersonalPayment |
| `sirsoft-ecommerce.personal_payment.after_payment_start` | `handlePaymentStarted` | `personal_payment.payment_start` | 요청 주체 | PersonalPayment |
| `sirsoft-ecommerce.personal_payment.after_deposit_awaiting` | `handleDepositAwaiting` | `personal_payment.deposit_awaiting` | 요청 주체 | PersonalPayment |
| `sirsoft-ecommerce.personal_payment.after_payment_complete` | `handlePaid` | `personal_payment.paid` | 요청 주체 | PersonalPayment |
| `sirsoft-ecommerce.personal_payment.after_confirm_deposit` | `handleDepositConfirmed` | `personal_payment.deposit_confirm` | 요청 주체 | PersonalPayment |
| `sirsoft-ecommerce.personal_payment.after_deposit_after_close` | `handleDepositAfterClose` | `personal_payment.deposit_after_close` | 요청 주체 | PersonalPayment |
| `sirsoft-ecommerce.personal_payment.after_void_approval` | `handleVoided` | `personal_payment.void` · `personal_payment.void_failed` | 요청 주체 | PersonalPayment |
| `sirsoft-ecommerce.personal_payment.after_refund` | `handleRefunded` | `personal_payment.refund` | 요청 주체 | PersonalPayment |
| `sirsoft-ecommerce.personal_payment.after_refund_failed` | `handleRefundFailed` | `personal_payment.refund_failed` | 요청 주체 | PersonalPayment |
| `sirsoft-ecommerce.personal_payment.after_cash_receipt` | `handleCashReceipt` | `personal_payment.cash_receipt_` | 요청 주체 | PersonalPayment |
| `sirsoft-ecommerce.personal_payment.after_expire` | `handleExpired` | `personal_payment.expire` | 요청 주체 | PersonalPayment |

#### OrderActivityLogListener (27훅)

**파일**: `modules/_bundled/sirsoft-ecommerce/src/Listeners/OrderActivityLogListener.php`

##### OrderService (8훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.order.after_update` | `handleOrderAfterUpdate` | `order.update` | Admin | Order |
| `sirsoft-ecommerce.order.after_delete` | `handleOrderAfterDelete` | `order.delete` | Admin | Order |
| `sirsoft-ecommerce.order.after_bulk_update` | `handleOrderAfterBulkUpdate` | `order.bulk_update` | Admin | - |
| `sirsoft-ecommerce.order.after_update_shipping_address` | `handleOrderAfterUpdateShippingAddress` | `order.update_shipping_address` | Admin | Order |
| `sirsoft-ecommerce.order.after_update_extra_fields` | `handleOrderAfterUpdateExtraFields` | `order.update_extra_fields` | 요청 주체 | Order |
| `sirsoft-ecommerce.order.after_send_email` | `handleOrderAfterSendEmail` | `order.send_email` | Admin | - |
| `sirsoft-ecommerce.order.after_reset_guest_password` | `handleOrderAfterResetGuestPassword` | `order.reset_guest_password` | Admin | Order |
| `sirsoft-ecommerce.order.after_deposit_recorded` | `handleOrderAfterDepositRecorded` | `order.deposit_record` | 요청 주체 | Order |

##### OrderOptionService (2훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.order_option.after_status_change` | `handleOrderOptionAfterStatusChange` | `order_option.status_change` | Admin | OrderOption |
| `sirsoft-ecommerce.order_option.after_bulk_status_change` | `handleOrderOptionAfterBulkStatusChange` | `order_option.bulk_status_change` | Admin | - |

##### OrderCancellationService (4훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.order.after_cancel` | `handleOrderAfterCancel` | `order.cancel` | Admin | Order |
| `sirsoft-ecommerce.order.after_partial_cancel` | `handleOrderAfterPartialCancel` | `order.partial_cancel` | Admin | Order |
| `sirsoft-ecommerce.coupon.restore` | `handleCouponRestore` | `coupon.restore` | Admin | Order |
| `sirsoft-ecommerce.mileage.restore` | `handleMileageRestore` | `mileage.restore` | Admin | Order |

##### OrderService (구매확인) (1훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.order-option.after_confirm` | `handleOrderOptionAfterConfirm` | `order_option.confirm` | Admin | OrderOption |

##### OrderProcessingService (7훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.order.after_create` | `handleOrderAfterCreate` | `order.create` | **User** | Order |
| `sirsoft-ecommerce.order.after_payment_complete` | `handleOrderAfterPaymentComplete` | `order.payment_complete` | 요청 주체 | Order |
| `sirsoft-ecommerce.order.payment_failed` | `handleOrderAfterPaymentFailed` | `order.payment_failed` | **User** | Order |
| `sirsoft-ecommerce.order.payment_retry_restored` | `handleOrderPaymentRetryRestored` | `order.payment_retry_restored` | **User** | Order |
| `sirsoft-ecommerce.coupon.use` | `handleCouponUse` | `coupon.use` | **User** | Order |
| `sirsoft-ecommerce.mileage.use` | `handleMileageUse` | `mileage.use` | **User** | Order |
| `sirsoft-ecommerce.mileage.earn` | `handleMileageEarn` | `mileage.earn` | **User** | Order |

`order.after_payment_complete` 는 1.4.2 부터 관리자가 주문 상태를 결제완료로 옮길 때(주문 상세 단건 저장·주문 목록 일괄 변경)도
`OrderService` 에서 난다. 그 경로는 관리자 화면 요청이라 Admin 으로 남고, 결제완료로 옮긴 주문마다
`order.update`(단건)·`order.bulk_update`(일괄) 줄과 함께 `order.payment_complete` 줄이 하나 더 남는다.

`mileage.earn` 은 결제 완료 때 발행되지만 마일리지는 적립 시점(구매확정 등)에 원장에 지급됩니다. 그래서 이 기록의
설명 키는 지급을 뜻하는 「적립」이 아니라 `mileage_earn_scheduled`(「마일리지 적립 예정 (:amount) — 적립 시점에 지급」)입니다.

##### 상태 동기화 · 수동 결제 처리 · 송장 · 세금계산서 (5훅)

상품 상태가 바뀌어 주문 상태가 따라 움직였을 때(`status_sync`), 일괄 상태 변경으로 상품 상태가
맞춰졌을 때(`sync_status`), 수동 결제 처리 확인 창의 적용 결과(`manual_paid_effects` — 끈 항목까지),
송장이 바뀌었을 때, 취소로 이미 발행된 세금계산서가 낡았을 때를 남긴다.

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.order.after_status_sync` | `handleOrderStatusSync` | `order.status_sync` | Admin | Order |
| `sirsoft-ecommerce.order.after_manual_paid_effects` | `handleOrderManualPaidEffects` | `order.manual_paid_effects` | Admin | Order |
| `sirsoft-ecommerce.order_option.after_sync_status` | `handleOrderOptionAfterSyncStatus` | `order_option.sync_status` | Admin | Order |
| `sirsoft-ecommerce.order_shipping.tracking_updated` | `handleOrderShippingTrackingUpdated` | `order_shipping.tracking_update` | Admin | OrderOption |
| `sirsoft-ecommerce.order.tax_invoice_stale_after_cancel` | `handleTaxInvoiceStaleAfterCancel` | `order.tax_invoice_stale` | Admin | Order |

#### ProductActivityLogListener (8훅)

**파일**: `modules/_bundled/sirsoft-ecommerce/src/Listeners/ProductActivityLogListener.php`

> 이 리스너는 코어 표준 패턴(`ResolvesActivityLogType` + `ChangeDetector`)을 씁니다.
> 수정 전 스냅샷은 이 리스너가 `before_*` 훅으로 직접 잡지 않고, **Service 가 잡아
> `after_*` 훅의 인자로 넘깁니다**(`ProductService::update()` → `product.after_update`).
> 그래서 이 표에 `before_*` 훅이 없습니다 — `before_*` 는 발행되지만 이 리스너의
> 구독 대상이 아니며, 그 목록은 위 「발행 훅」 절에 있습니다.

| 훅 이름 | Listener 메서드 | Priority | 비고 |
|---------|----------------|----------|------|
| `sirsoft-ecommerce.product.after_create` | `handleProductAfterCreate` | 50 | 상품 생성 로그 |
| `sirsoft-ecommerce.product.after_update` | `handleProductAfterUpdate` | 50 | 변경사항 비교 후 로그 |
| `sirsoft-ecommerce.product.after_delete` | `handleProductAfterDelete` | 20 | 삭제 후 로그 |
| `sirsoft-ecommerce.product.after_bulk_update` | `handleProductAfterBulkUpdate` | 20 | 일괄 수정 로그 |
| `sirsoft-ecommerce.product.after_bulk_price_update` | `handleProductAfterBulkPriceUpdate` | 20 | 일괄 가격 수정 로그 |
| `sirsoft-ecommerce.product.after_bulk_stock_update` | `handleProductAfterBulkStockUpdate` | 20 | 일괄 재고 수정 로그 |
| `sirsoft-ecommerce.product.after_stock_sync` | `handleProductAfterStockSync` | 20 | 재고 동기화 로그 |
| `sirsoft-ecommerce.product.after_bulk_label_update` | `handleProductAfterBulkLabelUpdate` | 20 | 일괄 라벨 붙이기·떼기 로그(상품마다 `product.bulk_label_attach`·`product.bulk_label_detach`) |

#### CouponActivityLogListener (8훅)

**파일**: `modules/_bundled/sirsoft-ecommerce/src/Listeners/CouponActivityLogListener.php`

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.coupon.after_create` | `handleAfterCreate` | `coupon.create` | Admin | Coupon |
| `sirsoft-ecommerce.coupon.after_update` | `handleAfterUpdate` | `coupon.update` | Admin | Coupon |
| `sirsoft-ecommerce.coupon.after_delete` | `handleAfterDelete` | `coupon.delete` | Admin | - |
| `sirsoft-ecommerce.coupon.after_bulk_status` | `handleAfterBulkStatus` | `coupon.bulk_status` | Admin | - |
| `sirsoft-ecommerce.coupon.after_direct_issue` | `handleAfterDirectIssue` | `coupon.direct_issue` | Admin | CouponIssue |
| `sirsoft-ecommerce.coupon.after_issue_cancel` | `handleAfterIssueCancel` | `coupon.issue_cancel` | Admin | CouponIssue |
| `sirsoft-ecommerce.coupon.after_auto_issue` | `handleAfterAutoIssue` | `coupon.auto_issue` | System (큐 작업) | CouponIssue |
| `sirsoft-ecommerce.coupon.after_auto_issue_revoke` | `handleAfterAutoIssueRevoke` | `coupon.auto_issue_revoke` | System (큐 작업) | CouponIssue |

#### ShippingPolicyActivityLogListener (5훅)

**파일**: `modules/_bundled/sirsoft-ecommerce/src/Listeners/ShippingPolicyActivityLogListener.php`

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.shipping_policy.after_create` | `handleAfterCreate` | `shipping_policy.create` | Admin | ShippingPolicy |
| `sirsoft-ecommerce.shipping_policy.after_update` | `handleAfterUpdate` | `shipping_policy.update` | Admin | ShippingPolicy |
| `sirsoft-ecommerce.shipping_policy.after_delete` | `handleAfterDelete` | `shipping_policy.delete` | Admin | - |
| `sirsoft-ecommerce.shipping_policy.after_toggle_active` | `handleAfterToggleActive` | `shipping_policy.toggle_active` | Admin | ShippingPolicy |
| `sirsoft-ecommerce.shipping_policy.after_set_default` | `handleAfterSetDefault` | `shipping_policy.set_default` | Admin | ShippingPolicy |

#### CategoryActivityLogListener (6훅)

**파일**: `modules/_bundled/sirsoft-ecommerce/src/Listeners/CategoryActivityLogListener.php`

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.category.after_create` | `handleAfterCreate` | `category.create` | Admin | Category |
| `sirsoft-ecommerce.category.after_update` | `handleAfterUpdate` | `category.update` | Admin | Category |
| `sirsoft-ecommerce.category.after_delete` | `handleAfterDelete` | `category.delete` | Admin | - |
| `sirsoft-ecommerce.category.after_toggle_status` | `handleAfterToggleStatus` | `category.toggle_status` | Admin | Category |
| `sirsoft-ecommerce.category.after_reorder` | `handleAfterReorder` | `category.reorder` | Admin | - |
| `sirsoft-ecommerce.category.after_update_product_order` | `handleAfterUpdateProductOrder` | `category.update_product_order` | Admin | Category |

#### ExhibitionActivityLogListener (9훅)

**파일**: `modules/_bundled/sirsoft-ecommerce/src/Listeners/ExhibitionActivityLogListener.php`

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.exhibition.after_create` | `handleAfterCreate` | `exhibition.create` | Admin | Exhibition |
| `sirsoft-ecommerce.exhibition.after_update` | `handleAfterUpdate` | `exhibition.update` | Admin | Exhibition |
| `sirsoft-ecommerce.exhibition.after_delete` | `handleAfterDelete` | `exhibition.delete` | Admin | - |
| `sirsoft-ecommerce.exhibition.after_bulk_update` | `handleAfterBulkUpdate` | `exhibition.bulk_update` | Admin | Exhibition |
| `sirsoft-ecommerce.exhibition.after_bulk_delete` | `handleAfterBulkDelete` | `exhibition.bulk_delete` | Admin | - |
| `sirsoft-ecommerce.exhibition_category.after_create` | `handleCategoryAfterCreate` | `exhibition_category.create` | Admin | ExhibitionCategory |
| `sirsoft-ecommerce.exhibition_category.after_update` | `handleCategoryAfterUpdate` | `exhibition_category.update` | Admin | ExhibitionCategory |
| `sirsoft-ecommerce.exhibition_category.after_delete` | `handleCategoryAfterDelete` | `exhibition_category.delete` | Admin | - |
| `sirsoft-ecommerce.exhibition_category.after_reorder` | `handleCategoryAfterReorder` | `exhibition_category.reorder` | Admin | - |

#### EcommerceAdminActivityLogListener (50훅)

**파일**: `modules/_bundled/sirsoft-ecommerce/src/Listeners/EcommerceAdminActivityLogListener.php`

##### Brand (4훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.brand.after_create` | `handleBrandAfterCreate` | `brand.create` | Admin | Brand |
| `sirsoft-ecommerce.brand.after_update` | `handleBrandAfterUpdate` | `brand.update` | Admin | Brand |
| `sirsoft-ecommerce.brand.after_delete` | `handleBrandAfterDelete` | `brand.delete` | Admin | Brand |
| `sirsoft-ecommerce.brand.after_toggle_status` | `handleBrandAfterToggleStatus` | `brand.toggle_status` | Admin | Brand |

##### ProductLabel (5훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.label.after_create` | `handleLabelAfterCreate` | `label.create` | Admin | ProductLabel |
| `sirsoft-ecommerce.label.after_update` | `handleLabelAfterUpdate` | `label.update` | Admin | ProductLabel |
| `sirsoft-ecommerce.label.after_delete` | `handleLabelAfterDelete` | `label.delete` | Admin | ProductLabel |
| `sirsoft-ecommerce.label.after_toggle_status` | `handleLabelAfterToggleStatus` | `label.toggle_status` | Admin | ProductLabel |
| `sirsoft-ecommerce.label.after_reorder` | `handleLabelAfterReorder` | `label.reorder` | Admin | - |

##### ProductCommonInfo (3훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.product-common-info.after_create` | `handleCommonInfoAfterCreate` | `common_info.create` | Admin | ProductCommonInfo |
| `sirsoft-ecommerce.product-common-info.after_update` | `handleCommonInfoAfterUpdate` | `common_info.update` | Admin | ProductCommonInfo |
| `sirsoft-ecommerce.product-common-info.after_delete` | `handleCommonInfoAfterDelete` | `common_info.delete` | Admin | ProductCommonInfo |

##### ProductNoticeTemplate (5훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.product-notice-template.after_create` | `handleNoticeTemplateAfterCreate` | `notice_template.create` | Admin | ProductNoticeTemplate |
| `sirsoft-ecommerce.product-notice-template.after_update` | `handleNoticeTemplateAfterUpdate` | `notice_template.update` | Admin | ProductNoticeTemplate |
| `sirsoft-ecommerce.product-notice-template.after_delete` | `handleNoticeTemplateAfterDelete` | `notice_template.delete` | Admin | ProductNoticeTemplate |
| `sirsoft-ecommerce.product-notice-template.after_copy` | `handleNoticeTemplateAfterCopy` | `notice_template.copy` | Admin | ProductNoticeTemplate |
| `sirsoft-ecommerce.product-notice-template.after_toggle_active` | `handleNoticeTemplateAfterToggleActive` | `product_notice_template.toggle_active` | Admin | ProductNoticeTemplate |

##### ExtraFeeTemplate (7훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.extra_fee_template.after_create` | `handleExtraFeeAfterCreate` | `extra_fee_template.create` | Admin | ExtraFeeTemplate |
| `sirsoft-ecommerce.extra_fee_template.after_update` | `handleExtraFeeAfterUpdate` | `extra_fee_template.update` | Admin | ExtraFeeTemplate |
| `sirsoft-ecommerce.extra_fee_template.after_delete` | `handleExtraFeeAfterDelete` | `extra_fee_template.delete` | Admin | ExtraFeeTemplate |
| `sirsoft-ecommerce.extra_fee_template.after_toggle_active` | `handleExtraFeeAfterToggleActive` | `extra_fee_template.toggle_active` | Admin | ExtraFeeTemplate |
| `sirsoft-ecommerce.extra_fee_template.after_bulk_delete` | `handleExtraFeeAfterBulkDelete` | `extra_fee_template.bulk_delete` | Admin | - |
| `sirsoft-ecommerce.extra_fee_template.after_bulk_toggle_active` | `handleExtraFeeAfterBulkToggleActive` | `extra_fee_template.bulk_toggle_active` | Admin | - |
| `sirsoft-ecommerce.extra_fee_template.after_bulk_create` | `handleExtraFeeAfterBulkCreate` | `extra_fee_template.bulk_create` | Admin | - |

##### ShippingCarrier (4훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.shipping_carrier.after_create` | `handleCarrierAfterCreate` | `shipping_carrier.create` | Admin | ShippingCarrier |
| `sirsoft-ecommerce.shipping_carrier.after_update` | `handleCarrierAfterUpdate` | `shipping_carrier.update` | Admin | ShippingCarrier |
| `sirsoft-ecommerce.shipping_carrier.after_delete` | `handleCarrierAfterDelete` | `shipping_carrier.delete` | Admin | ShippingCarrier |
| `sirsoft-ecommerce.shipping_carrier.after_toggle_status` | `handleCarrierAfterToggleStatus` | `shipping_carrier.toggle_status` | Admin | ShippingCarrier |

##### ProductImage (3훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.product-image.after_upload` | `handleImageAfterUpload` | `product_image.upload` | Admin | ProductImage |
| `sirsoft-ecommerce.product-image.after_delete` | `handleImageAfterDelete` | `product_image.delete` | Admin | ProductImage |
| `sirsoft-ecommerce.product-image.after_reorder` | `handleImageAfterReorder` | `product_image.reorder` | Admin | - |

##### ShippingPolicy Bulk (2훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.shipping_policy.after_bulk_delete` | `handleShippingPolicyAfterBulkDelete` | `shipping_policy.bulk_delete` | Admin | - |
| `sirsoft-ecommerce.wishlist.after_bulk_delete` | `handleWishlistAfterBulkDelete` | `wishlist.bulk_delete` | Admin | ProductWishlist |
| `sirsoft-ecommerce.cart.after_bulk_delete` | `handleCartAfterBulkDelete` | `cart.bulk_delete` | Admin | Cart |
| `sirsoft-ecommerce.user_address.after_bulk_delete` | `handleUserAddressAfterBulkDelete` | `user_address.bulk_delete` | Admin | UserAddress |
| `sirsoft-ecommerce.product_inquiry.after_bulk_delete` | `handleProductInquiryAfterBulkDelete` | `product_inquiry.bulk_delete` | Admin | ProductInquiry |
| `sirsoft-ecommerce.shipping_policy.after_bulk_toggle_active` | `handleShippingPolicyAfterBulkToggleActive` | `shipping_policy.bulk_toggle_active` | Admin | - |

##### ProductOption (3훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.product_option.after_bulk_price_update` | `handleOptionAfterBulkPriceUpdate` | `product_option.bulk_price_update` | Admin | - |
| `sirsoft-ecommerce.product_option.after_bulk_stock_update` | `handleOptionAfterBulkStockUpdate` | `product_option.bulk_stock_update` | Admin | - |
| `sirsoft-ecommerce.option.after_bulk_update` | `handleOptionAfterBulkUpdate` | `product_option.bulk_update` | Admin | - |

##### ClaimReason (4훅)

환경설정 > 클레임 탭의 교환·반품·환불 사유 카탈로그 변경을 남긴다. 사유를 지우면 모델이 사라지므로 삭제 줄은 대상 없이
사유 코드·유형을 `properties` 로 남긴다.

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.claim_reason.after_create` | `handleClaimReasonAfterCreate` | `claim_reason.create` | Admin | ClaimReason |
| `sirsoft-ecommerce.claim_reason.after_update` | `handleClaimReasonAfterUpdate` | `claim_reason.update` | Admin | ClaimReason |
| `sirsoft-ecommerce.claim_reason.after_delete` | `handleClaimReasonAfterDelete` | `claim_reason.delete` | Admin | - |
| `sirsoft-ecommerce.claim_reason.after_toggle_status` | `handleClaimReasonAfterToggleStatus` | `claim_reason.toggle_status` | Admin | ClaimReason |

##### ProductReview (4훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.product-review.after_create` | `handleReviewAfterCreate` | `review.create` | Admin | ProductReview |
| `sirsoft-ecommerce.review.after_status_change` | `handleReviewAfterStatusChange` | `product_review.approve`·`product_review.reject`·`product_review.status_change` | Admin | ProductReview |
| `sirsoft-ecommerce.product-review.after_delete` | `handleReviewAfterDelete` | `review.delete` | Admin | ProductReview |
| `sirsoft-ecommerce.product-review.after_bulk_delete` | `handleReviewAfterBulkDelete` | `product_review.bulk_delete` | Admin | - |

##### 설정 · 회원 기준값 (3훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.settings.after_save` | `handleSettingsAfterSave` | `ecommerce_settings.update` | Admin | - |
| `sirsoft-ecommerce.admin.user_currency.changed` | `handleUserCurrencyChanged` | `user_currency.change` | Admin | User |
| `sirsoft-ecommerce.admin.user_shipping_country.changed` | `handleUserShippingCountryChanged` | `user_shipping_country.change` | Admin | User |

#### EcommerceUserActivityLogListener (9훅)

**파일**: `modules/_bundled/sirsoft-ecommerce/src/Listeners/EcommerceUserActivityLogListener.php`

##### Cart (5훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.cart.after_add` | `handleCartAfterAdd` | `cart.add` | **User** | Cart |
| `sirsoft-ecommerce.cart.after_update_quantity` | `handleCartAfterUpdateQuantity` | `cart.update_quantity` | **User** | Cart |
| `sirsoft-ecommerce.cart.after_change_option` | `handleCartAfterChangeOption` | `cart.change_option` | **User** | Cart |
| `sirsoft-ecommerce.cart.after_delete` | `handleCartAfterDelete` | `cart.delete` | **User** | - |
| `sirsoft-ecommerce.cart.after_delete_all` | `handleCartAfterDeleteAll` | `cart.delete_all` | **User** | - |

##### Wishlist (1훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.wishlist.after_toggle` | `handleWishlistAfterToggle` | `wishlist.add` / `wishlist.remove` | **User** | Product |

##### User Coupon (1훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.user_coupon.after_download` | `handleUserCouponAfterDownload` | `user_coupon.download` | **User** | CouponIssue |

##### 주문 (구매자 관점) (2훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.order.after_create` | `handleOrderAfterCreate` | `order.create` | **User** | Order |
| `sirsoft-ecommerce.order-option.after_confirm` | `handleOrderOptionAfterConfirm` | `order_option.confirm` | **User** | OrderOption |

#### ClaimActivityLogListener (33훅)

**파일**: `modules/_bundled/sirsoft-ecommerce/src/Listeners/ClaimActivityLogListener.php`

교환·반품·환불 신청서와 클레임 추가결제·첨부의 전 상태 변경을 기록한다. 행위자(`user_id`)는 코어 `ActivityLogProcessor` 가 자동 주입하므로 신청서 테이블에 `*_by` 컬럼을 새로 만들지 않는다.

**전이는 `status_changed` 한 축으로만 기록한다.** 승인·반려·철회·완료는 `claim.{type}.approved` 같은 구체 훅도 함께 발화하는데, 양쪽을 구독하면 한 번의 전이가 두 줄로 남는다. 목표 상태는 `properties.new_status` 로 싣는다.

##### 신청 접수 (4훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.claim.exchange.requested` | `handleExchangeRequested` | `claim_exchange.request` | User | OrderExchange |
| `sirsoft-ecommerce.claim.return.requested` | `handleReturnRequested` | `claim_return.request` | User | OrderReturn |
| `sirsoft-ecommerce.claim.refund.requested` | `handleRefundRequested` | `claim_refund.request` | User | OrderRefund |
| `sirsoft-ecommerce.claim.cancel.requested` | `handleCancelRequested` | `claim_cancel.request` | User | OrderCancel |

**상태 전이 (4훅 — 전 상태 전수)**

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.claim.exchange.status_changed` | `handleStatusChanged` | `claim_exchange.status_change` | Admin | OrderExchange |
| `sirsoft-ecommerce.claim.return.status_changed` | `handleStatusChanged` | `claim_return.status_change` | Admin | OrderReturn |
| `sirsoft-ecommerce.claim.refund.status_changed` | `handleStatusChanged` | `claim_refund.status_change` | Admin | OrderRefund |
| `sirsoft-ecommerce.claim.cancel.status_changed` | `handleStatusChanged` | `claim_cancel.status_change` | Admin | OrderCancel |

**상품 단위 전이 (4훅 — D25)**

헤더 전이와 **층이 다른 사실**이라 따로 남긴다. `syncHeaderFromOptions` 는 살아 있는 상품이 한 상태로 모일 때만 헤더를 옮기므로, 상품 상태가 갈리는 조합에서는 헤더 줄이 아예 생기지 않는다 — 이 훅이 없으면 운영자가 한 상태 변경의 흔적이 전혀 남지 않는다. 헤더가 따라 움직인 회차는 두 줄이 함께 남으며 그것은 이중 기록이 아니다.

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.claim.exchange.option_status_changed` | `handleOptionStatusChanged` | `claim_exchange.option_status_change` | Admin | OrderExchange |
| `sirsoft-ecommerce.claim.return.option_status_changed` | `handleOptionStatusChanged` | `claim_return.option_status_change` | Admin | OrderReturn |
| `sirsoft-ecommerce.claim.refund.option_status_changed` | `handleOptionStatusChanged` | `claim_refund.option_status_change` | Admin | OrderRefund |
| `sirsoft-ecommerce.claim.cancel.option_status_changed` | `handleOptionStatusChanged` | `claim_cancel.option_status_change` | Admin | OrderCancel |

##### 금액 수정 / 환불 실행 (4훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.claim.exchange.amounts_updated` | `handleAmountsUpdated` | `claim_exchange.update_amounts` | Admin | OrderExchange |
| `sirsoft-ecommerce.claim.return.amounts_updated` | `handleAmountsUpdated` | `claim_return.update_amounts` | Admin | OrderReturn |
| `sirsoft-ecommerce.claim.refund.amounts_updated` | `handleAmountsUpdated` | `claim_refund.update_amounts` | Admin | OrderRefund |
| `sirsoft-ecommerce.claim.refund.completed` | `handleRefundExecuted` | `claim_refund.execute` | Admin | OrderRefund |

##### 송장 · 진행 방식 · 재고 복구 · 신청 내용 수정 (10훅)

LogType 은 요청 주체로 정해진다(관리자 화면이면 Admin, 고객 화면이면 User, 배송 추적 자동 완료 같은 무요청 경로면 System — 코어 `ResolvesActivityLogType`). 신청 내용 수정은 운영자 대리 수정 여부를 `properties.operator` 로 싣는다. 송장·배송 완료는 `$direction`(회수 `collection`·교환 재발송 `redelivery`) 마다 설명 키가 갈리고, 재고 복원·신청서 수정은 처리 주체(운영자 대리 수정이면 `request_update_on_behalf` 설명)를 `properties` 에 싣는다. 바뀐 것이 없으면(`$changes === []`) 남기지 않는다.

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.claim.exchange.after_tracking_update` | `handleTrackingUpdated` | `claim_exchange.tracking_update` | 요청 주체 | OrderExchange |
| `sirsoft-ecommerce.claim.return.after_tracking_update` | `handleTrackingUpdated` | `claim_return.tracking_update` | 요청 주체 | OrderReturn |
| `sirsoft-ecommerce.claim.exchange.after_tracking_deliver` | `handleTrackingDelivered` | `claim_exchange.tracking_deliver` | 요청 주체 | OrderExchange |
| `sirsoft-ecommerce.claim.return.after_tracking_deliver` | `handleTrackingDelivered` | `claim_return.tracking_deliver` | 요청 주체 | OrderReturn |
| `sirsoft-ecommerce.claim.exchange.after_mode_change` | `handleExchangeModeChanged` | `claim_exchange.mode_change` | 요청 주체 | OrderExchange |
| `sirsoft-ecommerce.claim.exchange.after_stock_restore` | `handleStockRestored` | `claim_exchange.stock_restore` | 요청 주체 | OrderExchange |
| `sirsoft-ecommerce.claim.return.after_stock_restore` | `handleStockRestored` | `claim_return.stock_restore` | 요청 주체 | OrderReturn |
| `sirsoft-ecommerce.claim.exchange.request_updated` | `handleRequestUpdated` | `claim_exchange.request_update` | 요청 주체 | OrderExchange |
| `sirsoft-ecommerce.claim.return.request_updated` | `handleRequestUpdated` | `claim_return.request_update` | 요청 주체 | OrderReturn |
| `sirsoft-ecommerce.claim.refund.request_updated` | `handleRequestUpdated` | `claim_refund.request_update` | 요청 주체 | OrderRefund |

##### 클레임 추가결제 (5훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.claim.exchange.payment_completed` | `handlePaymentCompleted` | `claim_payment.complete` | User | ClaimPayment |
| `sirsoft-ecommerce.claim.return.payment_completed` | `handlePaymentCompleted` | `claim_payment.complete` | User | ClaimPayment |
| `sirsoft-ecommerce.claim.exchange.payment_refunded` | `handlePaymentRefunded` | `claim_payment.refund` | Admin | ClaimPayment |
| `sirsoft-ecommerce.claim.return.payment_refunded` | `handlePaymentRefunded` | `claim_payment.refund` | Admin | ClaimPayment |
| `sirsoft-ecommerce.claim.payment_cancelled` | `handlePaymentCancelled` | `claim_payment.cancel` | Admin | ClaimPayment (유형 세그먼트 없음 — 신청서가 사라진 고아 건도 취소 대상이라 유형을 항상 알 수 없다) |

##### 첨부 (2훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.claim-image.after_upload` | `handleImageUploaded` | `claim_image.upload` | User | ClaimImage |
| `sirsoft-ecommerce.claim-image.after_delete` | `handleImageDeleted` | `claim_image.delete` | User | ClaimImage (`loggable_type`/`loggable_id` 직접 지정 — 행이 이미 삭제됨) |


#### ExportActivityLogListener (10훅)

**파일**: `modules/_bundled/sirsoft-ecommerce/src/Listeners/ExportActivityLogListener.php`

상품·주문·마일리지 내보내기. 작업 행이 지워진 뒤에도 해석되도록 `loggable_type`/`loggable_id` 와 파일 이름을 직접 남긴다.

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-ecommerce.export.after_request` | `handleAfterRequest` | `export.request` | 요청 주체 | Export |
| `sirsoft-ecommerce.export.request_denied` | `handleRequestDenied` | `export.request_denied` | 요청 주체 | - |
| `sirsoft-ecommerce.export.after_start` | `handleAfterStart` | `export.start` | System (큐 작업) | Export |
| `sirsoft-ecommerce.export.after_complete` | `handleAfterComplete` | `export.complete` | System (큐 작업) | Export |
| `sirsoft-ecommerce.export.after_fail` | `handleAfterFail` | `export.fail` | System (큐 작업) | Export |
| `sirsoft-ecommerce.export.after_download` | `handleAfterDownload` | `export.download` | 요청 주체 | Export |
| `sirsoft-ecommerce.export.after_view_downloads` | `handleAfterViewDownloads` | `export.view_downloads` | 요청 주체 | Export |
| `sirsoft-ecommerce.export.after_delete` | `handleAfterDelete` | `export.delete` | 요청 주체 | Export |
| `sirsoft-ecommerce.export.after_expire` | `handleAfterExpire` | `export.expire` | System (정리 스케줄) | Export |
| `sirsoft-ecommerce.export.after_retry` | `handleAfterRetry` | `export.retry` | 요청 주체 | Export (새 작업) |
