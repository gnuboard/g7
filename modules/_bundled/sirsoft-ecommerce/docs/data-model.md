# 이커머스 — 데이터 모델

> 모델·소유 테이블·마이그레이션·Enum · 진입점: [AGENTS.md](../AGENTS.md)

## 모델

<!-- @generated:models START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 모델 | 테이블 | fillable | 관계 | 특성 |
|---|---|---|---|---|
| `Brand` | `ecommerce_brands` | 7 | creator→User, updater→User, products→Product | SoftDeletes, 검색 색인 |
| `Cart` | `ecommerce_carts` | 7 | user→User, product→Product, productOption→ProductOption | - |
| `Category` | `ecommerce_categories` | 12 | parent→self, children→self, descendants→self, images→CategoryImage, products→Product, managers→User | 검색 색인 |
| `CategoryImage` | `ecommerce_category_images` | 15 | category→Category, creator→User | SoftDeletes |
| `CategoryProductOrder` | `ecommerce_category_product_orders` | 3 | category→Category, product→Product | - |
| `ClaimImage` | `ecommerce_claim_images` | 13 | claimable→?, creator→User | - |
| `ClaimPayment` | `ecommerce_claim_payments` | 18 | payable→?, order→Order, mileageTransactions→MileageTransaction | - |
| `ClaimReason` | `ecommerce_claim_reasons` | 10 | creator→User, updater→User | HasUserOverrides |
| `ContentMedia` | `ecommerce_attachments` | - | - | - |
| `Coupon` | `ecommerce_promotion_coupons` | 30 | issues→CouponIssue, products→Product, includedProducts→Product, excludedProducts→Product, categories→Category, includedCategories→Category, 외 2개 | SoftDeletes, 검색 색인 |
| `CouponIssue` | `ecommerce_promotion_coupon_issues` | 13 | coupon→Coupon, user→User, sourceOrder→Order, order→Order | - |
| `DiscountUsage` | `ecommerce_discount_usages` | 12 | - | - |
| `EcommerceAttachment` | `ecommerce_attachments` | 14 | - | SoftDeletes |
| `EcommerceStat` | `ecommerce_stats` | 8 | - | - |
| `EcommerceUserProfile` | `ecommerce_user_profiles` | 3 | user→User | - |
| `Exhibition` | `ecommerce_exhibitions` | 11 | category→ExhibitionCategory, tabs→ExhibitionTab, sections→ExhibitionSection, productLinks→ExhibitionProduct, images→ExhibitionImage | - |
| `ExhibitionCategory` | `ecommerce_exhibition_categories` | 3 | exhibitions→Exhibition | - |
| `ExhibitionCoupon` | `ecommerce_exhibition_coupons` | 4 | coupon→Coupon | - |
| `ExhibitionDiscount` | `ecommerce_exhibition_discounts` | 13 | exhibition→Exhibition | - |
| `ExhibitionImage` | `ecommerce_exhibition_images` | 17 | exhibition→Exhibition | SoftDeletes |
| `ExhibitionProduct` | `ecommerce_exhibition_products` | 4 | product→Product, exhibition→Exhibition, section→ExhibitionSection | - |
| `ExhibitionSection` | `ecommerce_exhibition_sections` | 12 | exhibition→Exhibition, tab→ExhibitionTab, productLinks→ExhibitionProduct, couponLinks→ExhibitionCoupon, images→ExhibitionImage | - |
| `ExhibitionTab` | `ecommerce_exhibition_tabs` | 3 | exhibition→Exhibition, sections→ExhibitionSection | - |
| `Export` | `ecommerce_exports` | 31 | requester→User, downloads→ExportDownload | SoftDeletes |
| `ExportDownload` | `ecommerce_export_downloads` | 6 | export→Export, user→User | - |
| `ExtraFeeTemplate` | `ecommerce_shipping_policy_extra_fee_templates` | 7 | creator→User, updater→User | - |
| `GradeDiscountRule` | `ecommerce_grade_discount_rules` | 10 | grade→MemberGrade | - |
| `HasDirectAssetUrl` | (규약) | - | - | - |
| `MemberGrade` | `ecommerce_member_grades` | 17 | discountRules→GradeDiscountRule | - |
| `MileageBalance` | `ecommerce_mileage_balances` | 9 | user→User | - |
| `MileageTransaction` | `ecommerce_mileage_transactions` | 21 | user→User, order→Order, claimPayment→ClaimPayment, personalPayment→PersonalPayment, orderOption→OrderOption, grantedByUser→User, 외 1개 | - |
| `OptionStockAdjustment` | `ecommerce_option_stock_adjustments` | 5 | - | - |
| `Order` | `ecommerce_orders` | 80 | user→User, options→OrderOption, firstOption→OrderOption, addresses→OrderAddress, shippingAddress→OrderAddress, billingAddress→OrderAddress, 외 11개 | SoftDeletes |
| `OrderAddress` | `ecommerce_order_addresses` | 23 | order→Order | - |
| `OrderCancel` | `ecommerce_order_cancels` | 12 | order→Order, cancelOptions→OrderCancelOption, refund→OrderRefund, cancelledByUser→User | - |
| `OrderCancelOption` | `ecommerce_order_cancel_options` | 11 | orderCancel→OrderCancel, order→Order, orderOption→OrderOption, processedByUser→User | - |
| `OrderCashReceipt` | `ecommerce_order_cash_receipts` | 18 | order→Order, payment→OrderPayment | - |
| `OrderExchange` | `ecommerce_order_exchanges` | 45 | order→Order, exchangeOptions→OrderExchangeOption, refunds→OrderRefund, images→ClaimImage, claimPayments→ClaimPayment, requestedByUser→User, 외 4개 | - |
| `OrderExchangeOption` | `ecommerce_order_exchange_options` | 30 | orderExchange→OrderExchange, order→Order, orderOption→OrderOption, newProductOption→ProductOption, newOrderOption→OrderOption, collectionCarrier→ShippingCarrier, 외 2개 | - |
| `OrderOption` | `ecommerce_order_options` | 70 | order→Order, parentOption→self, childOptions→self, splitOptions→self, product→Product, productOption→ProductOption, 외 4개 | - |
| `OrderPayment` | `ecommerce_order_payments` | 58 | order→Order, taxInvoices→OrderTaxInvoice, cashReceipts→OrderCashReceipt | - |
| `OrderRefund` | `ecommerce_order_refunds` | 41 | order→Order, orderCancel→OrderCancel, images→ClaimImage, requestedByUser→User, refundOptions→OrderRefundOption, processedByUser→User | - |
| `OrderRefundOption` | `ecommerce_order_refund_options` | 13 | orderRefund→OrderRefund, order→Order, orderOption→OrderOption, processedByUser→User | - |
| `OrderReturn` | `ecommerce_order_returns` | 36 | order→Order, returnOptions→OrderReturnOption, images→ClaimImage, claimPayments→ClaimPayment, refunds→OrderRefund, sourcedRefunds→OrderRefund, 외 4개 | - |
| `OrderReturnOption` | `ecommerce_order_return_options` | 19 | orderReturn→OrderReturn, order→Order, orderOption→OrderOption, collectionCarrier→ShippingCarrier, refund→OrderRefund, processedByUser→User | - |
| `OrderShipping` | `ecommerce_order_shippings` | 28 | order→Order, orderOption→OrderOption, shippingPolicy→ShippingPolicy, carrier→ShippingCarrier | - |
| `OrderTaxInvoice` | `ecommerce_order_tax_invoices` | 21 | order→Order, payment→OrderPayment | - |
| `PersonalPayment` | `ecommerce_personal_payments` | 33 | transactions→PersonalPaymentTransaction, refunds→PersonalPaymentRefund, cashReceipts→PersonalPaymentCashReceipt, mileageTransactions→MileageTransaction, order→Order, user→User, 외 1개 | SoftDeletes |
| `PersonalPaymentCashReceipt` | `ecommerce_personal_payment_cash_receipts` | 18 | personalPayment→PersonalPayment | - |
| `PersonalPaymentRefund` | `ecommerce_personal_payment_refunds` | 18 | personalPayment→PersonalPayment, transaction→PersonalPaymentTransaction, processor→User | - |
| `PersonalPaymentTransaction` | `ecommerce_personal_payment_transactions` | 25 | personalPayment→PersonalPayment | - |
| `Product` | `ecommerce_products` | 45 | options→ProductOption, images→ProductImage, categories→Category, minGrade→MemberGrade, brand→Brand, commonInfo→ProductCommonInfo, 외 8개 | SoftDeletes, 검색 색인 |
| `ProductAdditionalOption` | `ecommerce_product_additional_options` | 4 | product→Product, values→ProductAdditionalOptionValue | - |
| `ProductAdditionalOptionValue` | `ecommerce_product_additional_option_values` | 8 | additionalOption→ProductAdditionalOption | - |
| `ProductCommonInfo` | `ecommerce_product_common_infos` | 6 | products→Product | 검색 색인 |
| `ProductImage` | `ecommerce_product_images` | 16 | product→Product, creator→User | SoftDeletes |
| `ProductInquiry` | `ecommerce_product_inquiries` | 7 | product→Product, user→User, inquirable→? | SoftDeletes |
| `ProductLabel` | `ecommerce_product_labels` | 5 | assignments→ProductLabelAssignment | - |
| `ProductLabelAssignment` | `ecommerce_product_label_assignments` | 4 | product→Product, label→ProductLabel | - |
| `ProductNotice` | `ecommerce_product_notices` | 2 | product→Product | - |
| `ProductNoticeTemplate` | `ecommerce_product_notice_templates` | 6 | - | - |
| `ProductOption` | `ecommerce_product_options` | 19 | product→Product | - |
| `ProductRelation` | `ecommerce_product_relations` | 4 | product→Product, relatedProduct→Product | - |
| `ProductReview` | `ecommerce_product_reviews` | 16 | product→Product, orderOption→OrderOption, user→User, replyAdmin→User, images→ProductReviewImage | SoftDeletes |
| `ProductReviewImage` | `ecommerce_product_review_images` | 15 | review→ProductReview, creator→User | SoftDeletes |
| `ProductWishlist` | `ecommerce_product_wishlists` | 2 | user→User, product→Product | - |
| `SearchPreset` | `ecommerce_search_presets` | 6 | user→User | - |
| `Sequence` | `ecommerce_sequences` | 12 | - | - |
| `SequenceCode` | `ecommerce_sequence_codes` | 2 | - | - |
| `ShippingCarrier` | `ecommerce_shipping_carriers` | 9 | creator→User, updater→User | HasUserOverrides |
| `ShippingPolicy` | `ecommerce_shipping_policies` | 6 | countrySettings→ShippingPolicyCountrySetting, claimAddresses→ShippingPolicyClaimAddress, listCountrySettings→ShippingPolicyCountrySetting | - |
| `ShippingPolicyClaimAddress` | `ecommerce_shipping_policy_claim_addresses` | 8 | shippingPolicy→ShippingPolicy | - |
| `ShippingPolicyCountrySetting` | `ecommerce_shipping_policy_country_settings` | 20 | shippingPolicy→ShippingPolicy | - |
| `ShippingType` | `ecommerce_shipping_types` | 8 | creator→User, updater→User | HasUserOverrides |
| `TempOrder` | `ecommerce_temp_orders` | 6 | user→User | - |
| `TimeSale` | `ecommerce_time_sales` | 20 | products→TimeSaleProduct, subscriptions→TimeSaleSubscription | SoftDeletes |
| `TimeSaleProduct` | `ecommerce_time_sale_products` | 9 | timeSale→TimeSale, product→Product | - |
| `TimeSaleSubscription` | `ecommerce_time_sale_subscriptions` | 4 | timeSale→TimeSale, user→User | - |
| `UserAddress` | `ecommerce_user_addresses` | 16 | user→User | - |
| `UserGrade` | `ecommerce_user_grades` | 14 | user→User, grade→MemberGrade, pendingGrade→MemberGrade | - |
| `UserGradeHistory` | `ecommerce_user_grade_histories` | 10 | - | - |
| `UserGradeReward` | `ecommerce_user_grade_rewards` | 6 | - | - |
<!-- @generated:models END -->

<!-- @intent START -->
47개 모델은 다섯 계열로 읽습니다.

| 계열 | 모델 | 읽는 요령 |
|---|---|---|
| 카탈로그 | `Product` · `ProductOption` · `ProductAdditionalOption(Value)` · `ProductImage` · `Category` · `CategoryImage` · `Brand` · `ProductLabel(Assignment)` · `ProductCommonInfo` · `ProductNotice(Template)` | 판매 단위는 `Product` 가 아니라 **`ProductOption`** 입니다. 재고·가격·주문 연결이 전부 옵션에 걸립니다 |
| 주문 | `Order` · `OrderOption` · `OrderAddress` · `OrderPayment` · `OrderShipping` · `OrderCashReceipt` · `OrderTaxInvoice` | `Order` fillable 65 · `OrderOption` 57 · `OrderPayment` 58 — 이 셋이 큰 이유는 **주문 시점의 값을 전부 스냅샷으로 복사**하기 때문입니다. 상품명·가격·배송정책·통화 정보가 원본을 참조하지 않고 복제됩니다 |
| 취소·환불 | `OrderCancel(Option)` · `OrderRefund(Option)` · `ClaimReason` | 단위가 주문이 아니라 **옵션**입니다. `*Option` 쪽이 실제 처리 단위이고 상위는 묶음입니다. 두 신청서는 같은 사건의 두 사본이 아니라 **다른 사실**을 기록합니다 — `OrderRefund` 는 환불의 경과, `OrderCancel` 은 그 환불로 주문에서 금액이 빠진 사실입니다 |
| 클레임 | `OrderExchange(Option)` · `OrderReturn(Option)` · `ClaimPayment` · `ClaimImage` · `ShippingPolicyClaimAddress` | 교환·반품은 유형별 신청서이고 환불신청서는 `OrderRefund` 를 그대로 씁니다(출처는 `refund_source_type/id`). `ClaimPayment`(추가결제 · `CP` 채번)와 `ClaimImage`(첨부)만 polymorphic 으로 세 유형을 함께 받습니다 |
| 프로모션·적립 | `Coupon` · `CouponIssue` · `MileageTransaction` · `MileageBalance` | `MileageTransaction` 이 원장(SSoT), `MileageBalance` 는 단방향 파생 캐시입니다 |
| 배송·회원·기타 | `ShippingPolicy(CountrySetting)` · `ShippingCarrier` · `ShippingType` · `ExtraFeeTemplate` · `UserAddress` · `Cart` · `TempOrder` · `ProductWishlist` · `ProductReview(Image)` · `ProductInquiry` · `SearchPreset` · `Sequence(Code)` · `EcommerceStat` · `EcommerceUserProfile` | `TempOrder` 는 결제창 왕복 동안만 사는 임시 저장소이며 스케줄이 정리합니다 |

### 취소신청서(`ecommerce_order_cancels`)가 만들어지는 시점

`OrderCancel` 은 **환불이 집행되는 순간** 생깁니다. "주문이 취소됐다" 가 아니라 **"환불이
집행되어 주문에서 금액이 빠졌다"** 를 기록하는 문서이기 때문입니다. 만드는 지점은
`OrderCancellationService::recordCancellation()` 하나이며, 그 메서드가 주문 장부 확정
(합계 재계산 · 누적 컬럼 · 상품 상태 전이 · 결제행 정리)까지 함께 맡습니다.

| 출처 | 상품 상태 | 취소신청서 |
|---|---|---|
| 취소·환불 신청 · 관리자 주문취소 | `cancelled` 로 전이 | 환불완료 시 생성 |
| 반품 | `returned` 유지 | 환불완료 시 생성 |
| 교환(차액 환불) | `exchanged` 유지 | 환불완료 시 생성 |
| 미결제·0원 취소 | `cancelled` 로 전이 | 즉시 생성 (환불신청서 없음) |

따라오는 성질이 몇 가지 있습니다.

- **계좌 환불은 승인에서 멈추므로 그때는 취소신청서도 없습니다.** 운영자가 송금을 마치고
  [환불하기]를 눌러야 생깁니다 — 그 전에 만들면 장부는 "돈이 빠졌다" 고 말하는데 실제로는
  아직 아무것도 나가지 않은 상태가 됩니다.
- **환불이 반려·철회로 끝나면 취소신청서는 만들어지지 않습니다.** 상품은 선점만 풀립니다.
- **부분 환불이 여러 번이면 취소신청서도 여러 건**이고 `cancellation_count` 가 그만큼 늡니다.
- 취소신청서 번호(`CN…`)의 날짜는 신청일이 아니라 **환불완료일**입니다 — 모델의 당연한
  결과이며 결함이 아닙니다.
- 취소 문서도 `requested → completed` 로 **전이**합니다. 최종 상태를 바로 기록하면 활동
  로그가 한 줄만 남아 이 취소가 어떤 경로로 확정됐는지 되짚을 수 없습니다.

### 환불신청서의 출처(`refund_source_type`)

| 값 | 뜻 | 수량 선점 | 구매자 수정·철회 |
|---|---|---|---|
| `direct` | 고객이 낸 취소·환불 신청 | O | O |
| `admin` | 운영자가 대리 접수 | O | **X** |
| `return` · `exchange` | 반품·교환 완료가 만든 환불 | X | X |
| `cancel` | 구형 취소 파이프라인이 만든 환불 | X | X |

`admin` 이 따로 있는 이유는 `requested_by` 로 가릴 수 없기 때문입니다 — 비회원 신청도 그
값이 `null` 이라 "운영자 생성" 과 구분되지 않습니다. 두 값을 합쳐 두면 **고객이 운영자의 취소
조치를 철회**할 수 있습니다.

`cancel` 은 구형 행 해석용으로만 남습니다. 새 행은 `direct`/`admin` 으로 생기며, 출처와
무관하게 구매자·운영자 양쪽의 환불 목록에 표시됩니다.

`HasDirectAssetUrl` 은 모델이 아니라 **규약(trait)** 입니다 — 이미지 계열 모델이 저장소 종류에
관계없이 같은 방식으로 자산 URL 을 내도록 묶습니다. 표에 모델처럼 잡힌 것은 수집기가 클래스
파일 단위로 세기 때문이며, 테이블이 `(규약)` 인 것이 그 표식입니다.

이 규약은 **권한 검사가 걸린 자산에는 배선하지 않는 것이 원칙**입니다 — 직접 URL 은 서버
스트리밍 경로의 검사를 우회합니다. 예외가 하나 있습니다: `ProductReviewImage` 는 이 규약을
씁니다. 리뷰 노출 상태는 리소스 층에서 걸러지므로 숨김 리뷰의 이미지는 응답에 실리지
않지만, 공개 자산 디스크를 켠 상태에서 **이미 발급된 직접 URL 을 아는 쪽은 노출→숨김 전환
이후에도 그 파일에 접근할 수 있습니다.** 노출 상태를 접근 차단 수단으로 써야 하는 운용이라면
그 카테고리에 공개 자산 디스크를 적용하지 않아야 합니다.

이 규약은 주소를 둘 냅니다 — `download_url`(원본: 행 disk 의 직접 주소, 없으면 API 서빙 주소)과
`preview_url`(썸네일 기준: 항상 API 서빙 주소). 직접 주소는 썸네일(`?size=`) 대상이 아니므로 목록·미리보기는
`preview_url` 에 규격을 겁니다. 직접 주소는 행에 기록된 disk 만 봅니다 — 운영자가 공개 자산 디스크 설정을 끈
뒤에도 그 디스크에 남은 행은 계속 직접 주소를 내고, 그 파일도 계속 열립니다.

**`HasUserOverrides` 를 쓰는 셋**(`ClaimReason` · `ShippingCarrier` · `ShippingType`)은 시더가
기본값을 넣지만 운영자가 고칠 수 있는 테이블입니다. 시더를 다시 돌려도 운영자 수정분은
보존되므로, 이 셋의 기본 데이터를 바꿀 때는 시더만 고쳐서는 기설치본에 반영되지 않습니다.

**검색 색인 대상**은 `Product` · `Category` · `Brand` · `Coupon` · `ProductCommonInfo` 다섯이며,
색인 갱신은 서비스가 아니라 `SearchProductsListener` 가 훅으로 받아 처리합니다.

### 과세 종류와 세금 장부 (1.3.3)

과세 종류(`ProductTaxStatus`)는 과세·면세·영세 셋입니다. 상품 기본값은 `products.tax_status`, 옵션별 지정은
`product_options.tax_status` 이고 옵션 값 `null` 은 「상품 따름」입니다. 주문 시점에 실제로 적용한 값(옵션 ?? 상품)은
`order_options.tax_status` 에 남고, 클레임 재계산은 그 값을 옵션 스냅샷에 덮어 같은 갈래로 다시 나눕니다.

| 주문 컬럼 | 뜻 |
|---|---|
| `total_tax_amount` | 과세표준 — 과세 + **영세** (부가세 포함) |
| `total_vat_amount` | 부가세 — 과세분에서만 (영세분 0) |
| `total_zero_rated_amount` | 그중 영세 몫 |
| `total_tax_free_amount` | 면세 |

영세는 세무상 과세 대상이라 과세표준에 들지만 부가세가 없으므로, 결제사·현금영수증에는 면세에 합산해 넘깁니다
(`Order::pgTaxFreeAmount()` = 면세 + 영세, `Order::pgTaxableAmount()` = 과세표준 − 영세). 그래서 결제사 매출 내역에는
영세가 면세로 보이며, 세무 신고의 영세 매출은 쇼핑몰의 `total_zero_rated_amount` 를 기준으로 합니다. 영세를 파는 상점은
결제사와 복합과세(또는 영세율) 계약이 필요합니다 — 면세 상품을 파는 조건과 같습니다.

내보내기(1.4.0)는 이 장부를 그대로 싣습니다 — 주문 파일에 `total_zero_rated_amount`(영세율 금액 합계, 합계 행 대상), 주문 옵션과
상품 옵션 파일에 `tax_status`(과세 종류)가 항목으로 있습니다. 주문 옵션의 `tax_status` 는 주문 시점에 기록한 값이라 그 칸이 없던
시절의 행은 비어 있고, 상품 옵션의 `tax_status` 는 비어 있으면 상품 값을 따른다는 뜻입니다. 모델에 컬럼을 더하면 내보내기 선언
(`Exports\Declarations\*Declaration`)의 `fields()` 나 `excluded()` 에도 반드시 함께 적습니다(선언 누락은 시험이 잡습니다).
내보내기 파일 자체는 모듈 저장소 카테고리 `exports` 에 두며, 디스크는 환경설정 > 드라이버 「비공개 첨부 저장소」를 따릅니다(「기본」이면 `modules`).
`ecommerce_exports.disk`(`2026_11_15_000001_add_disk_to_ecommerce_exports_table`)는 파일을 저장할 때의 디스크이고 `file_path` 처럼 화면·API 에
싣지 않습니다(모델 hidden). 내려받기·삭제·만료 정리·모듈 제거는 지금 디스크가 아니라 이 컬럼의 디스크로 가므로, 저장소를 바꿔도 그 전에 만든 파일에
닿습니다. 이 컬럼 전에 만든 행은 기본값 `modules` 로 채워집니다(그때는 언제나 `modules` 에 저장했으므로 백필 없음). 컬럼 값이 config 에서 사라진
디스크면 주입 저장소로 대신해 「파일 없음」(404)이 됩니다 — 500 이 나지 않습니다.
본문 미디어(1.3.4, `ContentMedia`)는 상품 설명·상품 공통 정보 편집기 본문에 넣은 이미지·동영상·오디오입니다. 이 모듈의 **범용 첨부 표
`ecommerce_attachments`**(게시판 `board_attachments`·페이지 `page_attachments` 와 같은 모양)에 `collection = content_media` 로 둡니다 —
`EcommerceAttachment` 가 그 표의 범용 모델이고, `ContentMedia` 는 본문 미디어 컬렉션만 보는 범위 모델입니다(다른 쓰임새가 생기면 컬렉션을 나눠
같은 표를 씁니다). 소유 종류(product|common_info)는 `attachmentable_type`(상품·공통 정보 모델), 소유자는 `attachmentable_id`, 종류(image·video·audio)는
`mime_type` 으로 판정합니다. 저장 전에는 `attachmentable_id` null + `temp_key` 이고, 저장 트랜잭션 안에서 본문(로케일마다)이 참조한 것을 연결 →
(다른 소유자 미디어) 복제 → 빠진 것 소프트 삭제 순서로 맞춥니다(코어 골격 `AbstractContentMediaService`). 상품 이미지 테이블을 쓰지 않는 이유는 동영상에
맞지 않는 크기·썸네일 의미가 있고 공통 정보에는 첨부 저장소가 없기 때문이고, 코어 공용 첨부 표(`attachments`)를 쓰지 않는 이유는 코어 표가 확장의
임시 업로드·소유 규칙을 몰라야 하기 때문입니다. 개발 중 전용 표 `ecommerce_content_media` 는 1.3.4 업그레이드 단계가 해시·디스크·경로째 옮기고
지웁니다(빈 표는 `2026_11_10_000002_drop_ecommerce_content_media_table` 이 지움). 파일은 모듈 저장소 카테고리 `content-media`(기본 디스크 — 미공개 상품은
서명·관리자 게이트가 걸려 공개 자산 디스크에 올리지 않음)이고, 행 `path` 는 그 카테고리 기준 경로(`{owner_type}/Y/m/d/{uuid}.ext`)입니다.
「데이터도 삭제」 제거는 `2026_11_10_000001_create_ecommerce_attachments_table` 의 down 이 표째 지웁니다.

### 현금영수증 활성 발급 슬롯·후기 중복 방지 (1.3.5)

주문 하나에 살아 있는 현금영수증 발급은 하나뿐이고, 발급 하나를 취소하는 진행 중·완료 취소도 하나뿐입니다. 이 규칙은 조회로 확인하지
않고 **DB 유니크가 동시 두 번째를 거부**하게 둡니다 — 같은 주문에 발급 요청이 동시에 두 번 오면 둘 다 「활성 없음」을 읽고 결제사에
두 번 발급하던 문제(KVE-2026-3191)를 막기 위해서입니다.

| `ecommerce_order_cash_receipts` 컬럼 | 뜻 |
|---|---|
| `slot_released_at` | 발급 행이 활성 슬롯을 내려놓은 시각 — 취소 완료·영수증 번호 없는 완료·과거 중복 정리 때 채움 |
| `cancel_target_id` | 취소 행이 취소하는 발급 행 id |
| `active_issue_order_key` (가상 생성, 유니크) | 발급 행이고 처리 중·완료이며 슬롯을 쥔 동안만 `order_id`, 그 밖은 NULL |
| `open_cancel_target_key` (가상 생성, 유니크) | 취소 행이고 처리 중·완료인 동안만 `cancel_target_id`, 그 밖은 NULL |

발급·취소는 **처리 중(IN_PROGRESS) 예약 행을 먼저 넣고** 결제사를 부른 뒤(트랜잭션 밖), 예약 행을 조건부 갱신(`updateIfStatus`)으로
완료·실패 처리합니다. 예약이 유니크에 막히면 슬롯을 쥔 행을 돌려줍니다 — 완료면 그 행, 10분 넘은 처리 중이면 실패
(`IN_PROGRESS_STALE`)로 바꾸되 **자동 재발급은 하지 않고**(결제사에서는 발급됐을 수 있음 — 관리자가 결제사 화면을 확인한 뒤 재발급),
그 밖의 처리 중이면 409(`ISSUE_IN_PROGRESS`·`CANCEL_IN_PROGRESS`)입니다. 1.3.5 업그레이드 마이그레이션은 과거 데이터에서 슬롯을 쥔
발급이 둘 이상인 주문을 최신 1건만 남기고 나머지 슬롯을 내려놓습니다(행·화면은 그대로, 주문·행 id 는 로그 warning — 결제사 쪽 중복은
수동 취소).

`ecommerce_product_reviews.active_order_option_key`(가상 생성, 유니크)는 지워지지 않은 후기의 `order_option_id` 입니다 — 주문 옵션
하나에 살아 있는 후기는 하나뿐이고, 지운 뒤에는 다시 쓸 수 있습니다. 과거 활성 중복은 가장 먼저 쓴 1건만 남기고 소프트 삭제합니다(id 는
로그). 이 제약 때문에 나뉜 주문 옵션 두 줄에 후기가 하나씩 있으면 두 줄을 합치지 않습니다(`OrderOptionService` 병합 가드).

### 쿠폰 자동발급 (1.4.1)

가입·첫구매·생일 자동발급의 「회원당 한 번(생일은 해마다 한 번)」은 조회가 아니라 **DB 유니크** `uq_coupon_issue_auto_key(coupon_id, user_id, auto_issue_key)` 가 정합니다 — 같은 회원의 가입 훅 두 개·동시 주문이 겹쳐도 두 번째 발급은 유니크 위반으로 막히고, 발급 서비스는 그 위반을 「이미 받음」으로 흡수합니다. NULL 은 서로 다른 값이라 다운로드·직접발급 행(키 null)은 이 제약에 걸리지 않습니다.

| 테이블 · 컬럼 | 뜻 |
|---|---|
| `ecommerce_promotion_coupons.first_purchase_trigger_status` | 첫구매 쿠폰의 발급 시점 주문 상태(`CouponFirstPurchaseTrigger`). null 이면 구매확정으로 본다 |
| `ecommerce_promotion_coupons.notify_enabled` · `notify_marketing_only` | 발급 알림 사용 · 광고성 안내. 알림을 켠 쿠폰마다 알림 종류 `coupon_issued.{id}` 가 따로 있다(채널·문구는 알림 템플릿에 저장). 1.4.2 부터 광고성 안내를 켠 쿠폰의 발급 알림 data 에는 코어 예약 키 `GenericNotification::MARKETING_KEY`(`_marketing` = true)가 실려, 마케팅 플러그인이 켜져 있으면 메일에 원클릭 수신거부 헤더와 본문 수신거부 안내가 붙는다. 템플릿 변수 `{unsubscribe_url}`(수신거부 화면 주소)을 본문에 넣으면 그 자리에 들어가고, 넣지 않으면 메일 끝에 안내가 자동으로 붙는다. 정보성 발급 알림에는 싣지 않는다 |
| `ecommerce_promotion_coupon_issues.issue_source` | 발급 경로(`CouponIssueSource`). 1.4.1 이전 행은 null 이고 화면은 코드 접두(DL/DR)로 추정한다. 자동발급 코드는 `AU-` |
| `ecommerce_promotion_coupon_issues.auto_issue_key` | `signup` · `first_purchase` · `birthday:{연도}`. 첫구매 쿠폰을 회수(원천 주문 전체 취소·반품)하면 null 로 바꿔 다음 주문이 다시 받을 수 있게 한다 |
| `ecommerce_promotion_coupon_issues.source_order_id` | 첫구매 쿠폰을 발급하게 한 주문(FK, 주문 삭제 시 null). 쿠폰을 쓴 주문 `order_id` 와 다르다 |
| `ecommerce_promotion_coupon_issues.expiry_notified_at` | 만료 임박 알림을 보낸 시각 — 한 발급 건에 한 번만 알린다 |

자동발급 쿠폰의 `per_user_limit` 은 0 으로 고정합니다(횟수는 위 키가 정한다). 자동발급 쿠폰을 직접발급하면 같은 키로 발급해 한도를 공유합니다 — 이미 자동으로 받은 회원은 사유 `auto_issue_already_issued` 로 건너뜁니다.
### 관련상품 직접 지정·분류 상품 순서 (1.4.3)

- `ecommerce_product_relations` — 상품(`product_id`)에 관리자가 고른 관련상품(`related_product_id`)·진열 순서(`sort_order`)·「서로 연결」(`is_mutual`). 상품당 최대 20줄. 「서로 연결」로 상대 상품에 자동으로 붙은 줄도 `is_mutual = 1` 이라, 체크를 풀면 그 줄만 지운다. 상품을 지우면 양쪽 줄을 지운다.
- `ecommerce_category_product_orders` — 분류(`category_id`)마다 「기본순」 맨 앞에 세울 상품과 순서. 상품–분류 연결 표(`ecommerce_product_categories`)는 저장 때마다 떼고 다시 붙여서 순서 칸을 둘 수 없어 별도 표다. 분류를 옮긴 상품의 줄은 남을 수 있으나 조회는 지금 그 분류(하위 포함)에 속한 상품만 돌려준다.
- 사용자 목록 판정은 `Product::scopeListable()`(전시 중이고 판매중지가 아님) 한 곳이다. `scopeVisible()` 은 상세·찜·사이트맵처럼 판매중지도 열려 있어야 하는 경로가 쓴다.

### 운영 소항목 컬럼 (1.4.3)

| 표 | 컬럼 | 뜻 | 그누보드5 대응 |
|---|---|---|---|
| `ecommerce_orders` | `desired_delivery_date` | 희망배송일 | `od_hope_date` |
| `ecommerce_products` | `short_description`(다국어 JSON) | 기본설명 | `it_basic` |
| `ecommerce_products` | `is_phone_inquiry` | 전화 문의 상품 | `it_tel_inq` |
| `ecommerce_products` | `seller_email` | 판매자 이메일 | `it_sell_email` |
| `ecommerce_products` | `admin_memo` | 상점 메모 (사용자용 응답에 싣지 않는다) | `it_shop_memo` |
| `ecommerce_products` | `manufacturer` · `origin` · `model_name` | 제조사 · 원산지 · 모델명. 상세에 보이고 제조사·모델명은 상품 검색(사용자 목록·통합검색·관리자 「전체」 검색)에 걸리며, 구조화 데이터(`manufacturer`·`countryOfOrigin`·`model`)에 실린다 | `it_maker` · `it_origin` · `it_model` |
| `ecommerce_products` | `view_count` | 조회수. 상세를 볼 때 센다(검색봇 제외, 같은 회원·IP 는 24시간에 한 번). 수정 시각·활동 로그는 건드리지 않는다. 고객 응답은 `product_display.show_view_count` 를 켰을 때만 싣는다 | `it_hit` |
| `ecommerce_products` | `use_default_common_info` | 공통정보 「기본값 따라가기」. 켠 상품은 상세가 그때그때의 기본 공통정보를 보이고, `common_info_id` 는 저장 때의 기본값 기록이다 | — |
| `ecommerce_categories` | `seller_email` · `default_stock_quantity` | 대표 분류의 판매자 이메일 · 새 상품 기본 재고 | `ca_sell_email` · `ca_stock_qty` |
| 공용 값 테이블 `field_values` (소유자 종류 `ecommerce_category`) | 항목 키별 값 | 분류 추가 항목 — 상점 전체 한 벌(집합 `sirsoft-ecommerce.category`, 「환경설정 > 상품 진열」에서 운영자가 만든다). 새 컬럼 없이 코어 추가 항목 엔진에 저장하고, 분류를 지우면 값도 지운다 | `ca_1_subj`~`ca_10_subj` · `ca_1`~`ca_10` |
| `ecommerce_category_managers` (새 테이블) | `category_id` · `user_id` | 분류 담당 회원(여러 명). 「본인만」 범위 관리자가 담당 분류와 하위 분류의 상품·그 상품이 든 주문을 보고 고친다. 분류·회원이 지워지면 줄도 지운다 | `ca_mb_id` |
| `ecommerce_product_reviews` | `status`(기존 — 값 `pending`·`rejected` 추가) · `reject_reason` · `moderated_at` | 노출 상태 · 반려 사유 · 마지막 처리 시각 | `is_confirm` |
| `ecommerce_product_notice_templates` | `code` | 기본 품목군의 고정 이름. 운영자가 만든 템플릿은 비어 있다 | — |

`desired_delivery_date` 는 모델에서 날짜로 변환하지 않고 `Y-m-d` 문자열로 둔다 — 시각이 없는 값을 날짜 객체로 바꾸면 보는 사람의 시간대에 따라
하루가 밀릴 수 있다. 기본 품목군은 `database/seeders/data/product_notice_templates.json` 이 원천이고, 업그레이드 스텝은 그 시점의 사본을 따로 들고 있다.

### 상품 라벨 (1.4.3)

- `ecommerce_product_labels.slug` — 라벨의 주소 이름(유일, 최대 100자, 소문자·숫자·하이픈). 사용자 라벨 목록 주소와 목록 필터 `label` 이 이 값을 쓴다. 기존 라벨은 업데이트할 때 `label-{번호}` 로 채운다.
- 사용자 화면의 라벨은 `Product::publicLabels()` 한 곳에서 고른다 — 켜져 있고 오늘 유효한 연결만, 라벨 순서대로. 관리자 화면은 종료·예정·꺼진 연결까지 모두 본다.
- 상품 저장은 보낸 라벨 연결 전체를 그대로 저장한다. 예정이거나 끝난 연결도 지우지 않는다.
- 라벨 순서는 관리자 목록·뱃지·라벨 칩이 모두 `ProductLabel::scopeOrdered`(`sort_order` → `id`)를 쓴다. 순서를 주지 않은 새 라벨은 `ProductLabelRepository::create()` 가 맨 끝 번호를 준다.

### 기획전 (1.4.3)

기획전 하나 = `ecommerce_exhibitions`(머리 정보·기간·종료 후 처리·노출·조회수·스타일 판) + 탭(`ecommerce_exhibition_tabs`) + 구역(`ecommerce_exhibition_sections`, 종류 content·image·products·coupons, 위치는 공통 또는 탭 하나) + 구역의 상품 연결(`ecommerce_exhibition_products`)·쿠폰 연결(`ecommerce_exhibition_coupons`) + 이미지(`ecommerce_exhibition_images`, 자리 thumbnail·banner_pc·banner_mobile·section_pc·section_mobile) + 분류(`ecommerce_exhibition_categories`, 목록 탭용 이름표 — 상품 분류와 무관).

- 본문 구역은 정화한 HTML(`content`, class 에 `gx-` 접두사), 구역 감싸개 `.gxs-{scope_key}` 아래로 가둔 스타일(`content_css`), 운영자가 쓴 원래 스타일(`source_css`, 관리자 수정 화면 복원용)을 로케일별로 둔다. 두 스타일 칸은 모델 직렬화에서 숨긴다.
- 노출 판정은 둘로 나눈다 — 사용자에게 보이는가(`scopePubliclyVisible`: 노출 켬 · 시작함 · 끝나지 않았거나 종료 표시로 남김)와 지금 진행 중인가(`scopeOngoing`·`isOngoingAt`: 시작했고 끝나지 않음).
- **기획전 할인 대비**: 상품 연결 표는 `id` 를 가진 독립 행이라 나중에 할인 칸을 이 표에 더하거나, 대상(기획전·구역·상품 줄)을 가리키는 별도 할인 표를 만들 수 있다. 계산 쪽에는 이미 빈 골격 `DTO\EventApplication` 과 `AppliedPromotions::addEvent()` 가 있다 — 기획전 할인을 붙일 때 이 자리에 `event_id` = 기획전 ID 로 싣고, 대상 판정은 `ExhibitionService::ongoingFor()`(노출 켠 진행 중 기획전만, 한 상품이 여러 기획전에 속하면 목록)를 쓴다. 종료 표시로 남은 기획전은 사용자에게 보여도 진행 중이 아니므로 할인이 이어지지 않는다. `exhibition.after_update`·`after_delete` 훅은 기획전 ID 와 이전 상태 스냅샷을 넘긴다 — 할인 캐시를 비울 때 이 훅을 구독한다.


### 회원등급 · 판매가 할인 · 자동 적용 쿠폰 · 자동 구매확정 (1.5.0)

**회원등급**: 등급 정의 `ecommerce_member_grades`(이름 다국어·순위 `rank`·배지 색·가입 등급 표시 `is_signup_default`·승급 조건·혜택 칸) + 회원별 현재 등급 `ecommerce_user_grades`(회원당 한 행, 고정 `locked`·`locked_until`, 승인 대기, 강등을 예고한 산정일 `demotion_notified_for` — 같은 산정일은 한 번만 알림) + 변경 이력 `ecommerce_user_grade_histories`(이전·다음 등급 ID 와 동결한 이름, 사유 `reason_type` — Enum `GradeChangeReason`: promoted·demoted·manual·approved·approval_rejected·grade_deleted·lock_expired·initial, 변경자, 변경 때 실적) + 혜택 지급 기록 `ecommerce_user_grade_rewards`(정기 쿠폰·정기 적립금·승급 축하를 주기 키로 한 번만) + 등급 상시할인 규칙 `ecommerce_grade_discount_rules`(등급·대상·정액/정률·공통 조건).

- **행이 없는 회원은 가입 등급이다.** 등급 행은 바뀔 때 생긴다 — 목록·필터·내보내기는 `COALESCE(ug.grade_id, 가입 등급 ID)` 로 읽는다.
- 주문은 주문 당시 등급을 `ecommerce_orders.user_grade_id` 와 `user_grade_snapshot`(ID·이름·순위·배지 색·혜택 스냅숏)으로 남긴다. 등급 이름을 바꾸거나 지워도 과거 주문 표기는 그대로다.
- 상품 칸: `exclude_grade_discount`(등급 할인 제외), `min_grade_id`·`grade_restriction_mode`(`visible_locked`·`hidden`, 등급 전용 상품).
- 탈퇴·삭제한 회원의 등급 행·이력·혜택 기록과 타임세일 알림 신청은 `UserDataPurgeService` 가 지운다.

**판매가 할인**: 타임세일 `ecommerce_time_sales`(기간·노출·비회원 허용·쿠폰 병행·소진 처리) + 대상 상품 `ecommerce_time_sale_products`(줄 할인 방식 `discount_type` — null 이면 세일 방식, 정액·정율·지정가, 한정 수량 `quota`·`quota_mode`, 1인 한도 `per_user_limit`, 등급별 추가 할인율 `grade_rates`) + 알림 신청 `ecommerce_time_sale_subscriptions`. 기획전 할인 `ecommerce_exhibition_discounts`(기획전 기본 또는 구역 하나 대상). 사용 원장 `ecommerce_discount_usages`(종류 `timesale_quota`·`timesale_per_user`·`member_month_cap`, 주문상품 단위 활성/해제 — 부분 취소·반품 때 해제).

- 주문상품 칸: `timesale_discount_amount`·`exhibition_discount_amount`·`grade_discount_amount`·`sale_discount_amount`(셋의 합), `subtotal_zero_rated_amount`, 다통화 `mc_*` 짝, 줄별 할인 내역은 `promotions_applied_snapshot.sale_discounts`(규칙 ID·종류·기준(basis)·값·금액, 타임세일은 줄 방식 `line_discount_type` — 재계산은 규칙이 지워져도 이 동결값을 쓴다). 주문 칸: 종류별 합계 `total_*_discount_amount`·`total_sale_discount_amount`·`total_grade_shipping_discount_amount`.
- 계산 판: 새 주문은 `order_meta.calculation_version=2`. 판이 없는 주문의 재계산은 판 1 그대로다.
- 장바구니 `quoted_unit_price`: 담을 때의 할인 뒤 단가. 지금 단가와 다르면 조회 응답 줄에 `price_changed`.

**자동 적용 쿠폰**: `ecommerce_promotion_coupons.issue_method=auto_apply` + 대상 등급 칸. 주문서에서는 저장하지 않은 임시 발급(키 `auto:{coupon_id}`)으로 계산하고, 주문 생성 때 발급 행(`issue_source=auto_apply`, `status=used`)을 만든다 — 그래서 발급 행의 `user_id` 가 비회원 주문에서 비어 있을 수 있다(nullable).

**자동 구매확정**: 주문상품 `confirm_source`(`user`·`guest`·`admin`·`auto`, Enum `ConfirmSource`)와 예고 발송 시각 `auto_confirm_notified_at`(내부용, 내보내기 제외). `backfilled_timestamps`(내부용) 는 1.5.0 업그레이드 백필이 채운 시각 칸 이름(`delivered_at`·`confirmed_at`, 쉼표 구분) — 지연 적립과 즉시 적립 모두 그 칸을 기준으로 하는 행을 건너뛰어 적립금을 소급 지급하지 않는다(S37). 표식이 다른 두 행은 상태가 같아져도 한 행으로 합치지 않는다.

<!-- @intent END -->

## 소유 테이블

<!-- @generated:tables START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 테이블 | 모델 |
|---|---|
| `ecommerce_attachments` | `ContentMedia`, `EcommerceAttachment` |
| `ecommerce_brands` | `Brand` |
| `ecommerce_carts` | `Cart` |
| `ecommerce_categories` | `Category` |
| `ecommerce_category_images` | `CategoryImage` |
| `ecommerce_category_managers` | - |
| `ecommerce_category_product_orders` | `CategoryProductOrder` |
| `ecommerce_claim_images` | `ClaimImage` |
| `ecommerce_claim_payments` | `ClaimPayment` |
| `ecommerce_claim_reasons` | `ClaimReason` |
| `ecommerce_discount_usages` | `DiscountUsage` |
| `ecommerce_exhibition_categories` | `ExhibitionCategory` |
| `ecommerce_exhibition_coupons` | `ExhibitionCoupon` |
| `ecommerce_exhibition_discounts` | `ExhibitionDiscount` |
| `ecommerce_exhibition_images` | `ExhibitionImage` |
| `ecommerce_exhibition_products` | `ExhibitionProduct` |
| `ecommerce_exhibition_sections` | `ExhibitionSection` |
| `ecommerce_exhibition_tabs` | `ExhibitionTab` |
| `ecommerce_exhibitions` | `Exhibition` |
| `ecommerce_export_downloads` | `ExportDownload` |
| `ecommerce_exports` | `Export` |
| `ecommerce_grade_discount_rules` | `GradeDiscountRule` |
| `ecommerce_mail_templates` | - |
| `ecommerce_member_grades` | `MemberGrade` |
| `ecommerce_mileage_balances` | `MileageBalance` |
| `ecommerce_mileage_transactions` | `MileageTransaction` |
| `ecommerce_option_stock_adjustments` | `OptionStockAdjustment` |
| `ecommerce_order_addresses` | `OrderAddress` |
| `ecommerce_order_cancel_options` | `OrderCancelOption` |
| `ecommerce_order_cancels` | `OrderCancel` |
| `ecommerce_order_cash_receipts` | `OrderCashReceipt` |
| `ecommerce_order_exchange_options` | `OrderExchangeOption` |
| `ecommerce_order_exchanges` | `OrderExchange` |
| `ecommerce_order_options` | `OrderOption` |
| `ecommerce_order_payments` | `OrderPayment` |
| `ecommerce_order_refund_options` | `OrderRefundOption` |
| `ecommerce_order_refunds` | `OrderRefund` |
| `ecommerce_order_return_options` | `OrderReturnOption` |
| `ecommerce_order_returns` | `OrderReturn` |
| `ecommerce_order_shippings` | `OrderShipping` |
| `ecommerce_order_tax_invoices` | `OrderTaxInvoice` |
| `ecommerce_orders` | `Order` |
| `ecommerce_personal_payment_cash_receipts` | `PersonalPaymentCashReceipt` |
| `ecommerce_personal_payment_refunds` | `PersonalPaymentRefund` |
| `ecommerce_personal_payment_transactions` | `PersonalPaymentTransaction` |
| `ecommerce_personal_payments` | `PersonalPayment` |
| `ecommerce_product_additional_option_values` | `ProductAdditionalOptionValue` |
| `ecommerce_product_additional_options` | `ProductAdditionalOption` |
| `ecommerce_product_categories` | - |
| `ecommerce_product_common_infos` | `ProductCommonInfo` |
| `ecommerce_product_images` | `ProductImage` |
| `ecommerce_product_inquiries` | `ProductInquiry` |
| `ecommerce_product_label_assignments` | `ProductLabelAssignment` |
| `ecommerce_product_labels` | `ProductLabel` |
| `ecommerce_product_logs` | - |
| `ecommerce_product_notice_templates` | `ProductNoticeTemplate` |
| `ecommerce_product_notices` | `ProductNotice` |
| `ecommerce_product_options` | `ProductOption` |
| `ecommerce_product_relations` | `ProductRelation` |
| `ecommerce_product_review_images` | `ProductReviewImage` |
| `ecommerce_product_reviews` | `ProductReview` |
| `ecommerce_product_wishlists` | `ProductWishlist` |
| `ecommerce_products` | `Product` |
| `ecommerce_promotion_coupon_categories` | - |
| `ecommerce_promotion_coupon_issues` | `CouponIssue` |
| `ecommerce_promotion_coupon_products` | - |
| `ecommerce_promotion_coupons` | `Coupon` |
| `ecommerce_search_presets` | `SearchPreset` |
| `ecommerce_sequence_codes` | `SequenceCode` |
| `ecommerce_sequences` | `Sequence` |
| `ecommerce_shipping_carriers` | `ShippingCarrier` |
| `ecommerce_shipping_policies` | `ShippingPolicy` |
| `ecommerce_shipping_policy_claim_addresses` | `ShippingPolicyClaimAddress` |
| `ecommerce_shipping_policy_country_settings` | `ShippingPolicyCountrySetting` |
| `ecommerce_shipping_policy_extra_fee_templates` | `ExtraFeeTemplate` |
| `ecommerce_shipping_types` | `ShippingType` |
| `ecommerce_stats` | `EcommerceStat` |
| `ecommerce_temp_orders` | `TempOrder` |
| `ecommerce_time_sale_products` | `TimeSaleProduct` |
| `ecommerce_time_sale_subscriptions` | `TimeSaleSubscription` |
| `ecommerce_time_sales` | `TimeSale` |
| `ecommerce_user_addresses` | `UserAddress` |
| `ecommerce_user_grade_histories` | `UserGradeHistory` |
| `ecommerce_user_grade_rewards` | `UserGradeReward` |
| `ecommerce_user_grades` | `UserGrade` |
| `ecommerce_user_profiles` | `EcommerceUserProfile` |
<!-- @generated:tables END -->

<!-- @intent START -->
51개 테이블은 전부 `ecommerce_` 접두사를 갖습니다. 모델 열이 `-` 인 다섯은 각각 이유가 있습니다:

| 테이블 | 왜 모델이 없는가 |
|---|---|
| `ecommerce_product_categories` | 상품↔카테고리 다대다 피벗 (관계로만 접근) |
| `ecommerce_promotion_coupon_products` · `ecommerce_promotion_coupon_categories` | 쿠폰의 적용/제외 대상 피벗 — 한 쿠폰이 포함·제외 두 방향을 함께 갖습니다 |
| `ecommerce_product_logs` | 상품 변경 이력 적재 전용 (읽기는 집계 쿼리로) |
| `ecommerce_mail_templates` | 초기 설계의 메일 템플릿 테이블 — 코어 알림 시스템(`notification_templates`) 통합 뒤 `drop_ecommerce_mail_templates_table`(2026-04-13)이 드롭해 이름만 마이그레이션 이력에 남았습니다. 알림 본문(본인인증 문구 `identity.purpose.checkout_verification`·고객 메일 `order_custom_email` 포함)은 `getNotificationDefinitions()` 선언이 코어 `notification_definitions`·`notification_templates` 에 동기화됩니다. 신규 코드에서 이 이름을 참조하지 않습니다 |

테이블을 추가·변경할 때 **DB CASCADE 에 삭제를 맡기지 않습니다.** 주문·상품 삭제는 훅 발행·
파일 정리·활동 로그가 함께 일어나야 하므로 Service 가 명시적으로 지웁니다 — CASCADE 로 지우면
그 부가 처리가 통째로 건너뛰어지고 아무 오류도 남지 않습니다.

주문 계열(`ecommerce_orders` · `ecommerce_order_*`)과 상품·리뷰·문의 계열은 SoftDeletes 를
씁니다. 목록 쿼리를 새로 만들 때 `withTrashed()` 를 습관적으로 붙이면 취소·삭제된 행이 매출
집계에 섞이므로 주의합니다.

**개인정보 보유기간 처리의 흔적**: 익명화된 주문은 `order_meta` 에 `privacy_anonymized_at`
(ISO 8601)을 남깁니다 — 스키마를 바꾸지 않고 멱등 표지로 쓰며, 주소 테이블의 NOT NULL 칸에는
`***` 가 들어갑니다. 교환·반품·환불 신청서의 환불 계좌 명의·번호·상세 사유·관리자 메모도 NULL 이 되고, 교환의
`redelivery_address_snapshot` 은 모양을 유지한 채 같은 기준으로 가려집니다 — 받는 분·연락처·우편번호·주소는 치환값, 상세 주소와 해외 주소의 도시·주(`city`·`state`)는 NULL(주문 주소의 `address_detail`·`intl_city`·`intl_state` 와 같은 처리). 삭제 모드는 주문과 참조 행을 **영구 삭제**합니다(소프트 삭제가 아님). 이때
지우는 테이블 전수: `ecommerce_claim_images`(행 — 파일은 커밋 뒤, 임시 첨부 포함) · `ecommerce_claim_payments` ·
`ecommerce_order_exchange_options` · `_exchanges` · `_return_options` · `_returns` · `ecommerce_order_shippings` · `_refund_options` · `_refunds` · `_cancel_options` ·
`_cancels` · `_tax_invoices` · `_cash_receipts` · `_payments` · `_options` · `_addresses` · `ecommerce_orders`,
그리고 주문 옵션에 묶인 `ecommerce_product_reviews`·`_review_images`(파일 포함 — 주문 없이 등록한 후기는 `order_option_id` 가 NULL 이라 대상이 아님). `ecommerce_promotion_coupon_issues`
·`ecommerce_mileage_transactions` 는 행을 남기고 `order_id`(마일리지는 `claim_payment_id`·`order_refund_id` 도)만
NULL 로 끊습니다(nullOnDelete 와 같은 결과를 명시적으로). 새 테이블이 `ecommerce_orders`·`ecommerce_order_options` 를 참조하면 `OrderPrivacyRetentionService::purge()`
의 이 목록에도 더해야 합니다 — 빠지면 삭제가 FK 오류로 그 주문에서 멈춥니다(건별 격리로 다른 주문은 계속됨).

클레임 테이블은 `ecommerce_order_exchanges(_options)` · `ecommerce_order_returns(_options)` ·
`ecommerce_claim_payments` · `ecommerce_claim_images` · `ecommerce_shipping_policy_claim_addresses`
입니다. 주문옵션은 하드 삭제이므로 클레임 상품 행을 CASCADE 에 맡기면 금액을 든 신청서 헤더가
상품 0개로 남습니다 — `OrderService::delete()` 가 클레임 계열(결제·교환·반품·취소·환불)을 명시
삭제하고, 첨부는 수집 → DB 정리 → 파일 삭제 순으로 지웁니다.
<!-- @intent END -->

## 마이그레이션

<!-- @generated:migrations START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
마이그레이션 183개.

| 파일 | 생성 테이블 | 변경 테이블 | down() |
|---|---|---|---|
| `2026_04_01_000001_create_ecommerce_categories_table.php` | `ecommerce_categories` | - | ✅ |
| `2026_04_01_000002_create_ecommerce_category_images_table.php` | `ecommerce_category_images` | - | ✅ |
| `2026_04_01_000003_create_ecommerce_brands_table.php` | `ecommerce_brands` | - | ✅ |
| `2026_04_01_000004_create_ecommerce_search_presets_table.php` | `ecommerce_search_presets` | - | ✅ |
| `2026_04_01_000005_create_ecommerce_products_table.php` | `ecommerce_products` | `ecommerce_products` | ✅ |
| `2026_04_01_000006_create_ecommerce_product_images_table.php` | `ecommerce_product_images` | - | ✅ |
| `2026_04_01_000007_create_ecommerce_product_options_table.php` | `ecommerce_product_options` | - | ✅ |
| `2026_04_01_000008_create_ecommerce_product_additional_options_table.php` | `ecommerce_product_additional_options` | - | ✅ |
| `2026_04_01_000009_create_ecommerce_product_labels_table.php` | `ecommerce_product_labels` | - | ✅ |
| `2026_04_01_000010_create_ecommerce_product_label_assignments_table.php` | `ecommerce_product_label_assignments` | - | ✅ |
| `2026_04_01_000011_create_ecommerce_product_logs_table.php` | `ecommerce_product_logs` | - | ✅ |
| `2026_04_01_000012_create_ecommerce_product_notice_templates_table.php` | `ecommerce_product_notice_templates` | - | ✅ |
| `2026_04_01_000013_create_ecommerce_product_notices_table.php` | `ecommerce_product_notices` | - | ✅ |
| `2026_04_01_000014_create_ecommerce_product_common_infos_table.php` | `ecommerce_product_common_infos` | - | ✅ |
| `2026_04_01_000015_create_ecommerce_product_categories_table.php` | `ecommerce_product_categories` | - | ✅ |
| `2026_04_01_000016_create_ecommerce_product_wishlists_table.php` | `ecommerce_product_wishlists` | - | ✅ |
| `2026_04_01_000017_create_ecommerce_orders_table.php` | `ecommerce_orders` | - | ✅ |
| `2026_04_01_000018_create_ecommerce_order_options_table.php` | `ecommerce_order_options` | - | ✅ |
| `2026_04_01_000019_create_ecommerce_order_addresses_table.php` | `ecommerce_order_addresses` | - | ✅ |
| `2026_04_01_000020_create_ecommerce_order_payments_table.php` | `ecommerce_order_payments` | - | ✅ |
| `2026_04_01_000021_create_ecommerce_order_shippings_table.php` | `ecommerce_order_shippings` | - | ✅ |
| `2026_04_01_000022_create_ecommerce_order_tax_invoices_table.php` | `ecommerce_order_tax_invoices` | - | ✅ |
| `2026_04_01_000023_create_ecommerce_carts_table.php` | `ecommerce_carts` | - | ✅ |
| `2026_04_01_000024_create_ecommerce_temp_orders_table.php` | `ecommerce_temp_orders` | - | ✅ |
| `2026_04_01_000025_create_ecommerce_shipping_policies_table.php` | `ecommerce_shipping_policies` | - | ✅ |
| `2026_04_01_000026_create_ecommerce_shipping_policy_extra_fee_templates_table.php` | `ecommerce_shipping_policy_extra_fee_templates` | - | ✅ |
| `2026_04_01_000027_create_ecommerce_shipping_policy_country_settings_table.php` | `ecommerce_shipping_policy_country_settings` | - | ✅ |
| `2026_04_01_000028_create_ecommerce_shipping_carriers_table.php` | `ecommerce_shipping_carriers` | - | ✅ |
| `2026_04_01_000029_create_ecommerce_promotion_coupons_table.php` | `ecommerce_promotion_coupons` | - | ✅ |
| `2026_04_01_000030_add_vat_amount_to_ecommerce_orders_table.php` | - | `ecommerce_orders` | ✅ |
| `2026_04_01_000031_create_ecommerce_promotion_coupon_issues_table.php` | `ecommerce_promotion_coupon_issues` | - | ✅ |
| `2026_04_01_000032_create_ecommerce_promotion_coupon_products_table.php` | `ecommerce_promotion_coupon_products` | - | ✅ |
| `2026_04_01_000033_create_ecommerce_promotion_coupon_categories_table.php` | `ecommerce_promotion_coupon_categories` | - | ✅ |
| `2026_04_01_000034_create_ecommerce_sequences_table.php` | `ecommerce_sequences` | - | ✅ |
| `2026_04_01_000035_create_ecommerce_sequence_codes_table.php` | `ecommerce_sequence_codes` | - | ✅ |
| `2026_04_01_000036_create_ecommerce_user_addresses_table.php` | `ecommerce_user_addresses` | - | ✅ |
| `2026_04_01_000037_create_ecommerce_mail_templates_table.php` | `ecommerce_mail_templates` | - | ✅ |
| `2026_04_01_000038_change_ecommerce_user_addresses_name_to_string.php` | - | `ecommerce_user_addresses` | ✅ |
| `2026_04_01_000039_create_ecommerce_product_reviews_table.php` | `ecommerce_product_reviews` | `ecommerce_product_reviews` | ✅ |
| `2026_04_01_000040_create_ecommerce_product_review_images_table.php` | `ecommerce_product_review_images` | `ecommerce_product_review_images` | ✅ |
| `2026_04_01_000041_create_ecommerce_order_cancels_table.php` | `ecommerce_order_cancels` | - | ✅ |
| `2026_04_01_000042_create_ecommerce_order_cancel_options_table.php` | `ecommerce_order_cancel_options` | - | ✅ |
| `2026_04_01_000043_create_ecommerce_order_refunds_table.php` | `ecommerce_order_refunds` | - | ✅ |
| `2026_04_01_000044_create_ecommerce_order_refund_options_table.php` | `ecommerce_order_refund_options` | - | ✅ |
| `2026_04_01_000045_add_cancellation_columns_to_ecommerce_orders_and_options.php` | - | `ecommerce_orders`, `ecommerce_order_options` | ✅ |
| `2026_04_01_000046_add_mc_refund_columns_to_ecommerce_order_refunds_table.php` | - | `ecommerce_order_refunds` | ✅ |
| `2026_04_01_000047_modify_i18n_columns_in_ecommerce_order_options_table.php` | - | `ecommerce_order_options` | ✅ |
| `2026_04_01_000048_create_ecommerce_claim_reasons_table.php` | `ecommerce_claim_reasons` | - | ✅ |
| `2026_04_01_000049_add_confirmed_at_to_ecommerce_order_options_table.php` | - | `ecommerce_order_options` | ✅ |
| `2026_04_01_000050_drop_ecommerce_product_logs_table.php` | `ecommerce_product_logs` | - | ✅ |
| `2026_04_01_000051_remove_url_from_ecommerce_product_images_and_review_images_table.php` | - | `ecommerce_product_images`, `ecommerce_product_review_images` | ✅ |
| `2026_04_01_000052_create_ecommerce_product_inquiries_table.php` | `ecommerce_product_inquiries` | `ecommerce_product_inquiries` | ✅ |
| `2026_04_01_000053_add_indexes_to_ecommerce_products_table.php` | - | `ecommerce_products` | ✅ |
| `2026_04_01_000054_add_indexes_to_ecommerce_orders_table.php` | - | `ecommerce_orders` | ✅ |
| `2026_04_01_000055_add_indexes_to_ecommerce_order_addresses_table.php` | - | `ecommerce_order_addresses` | ✅ |
| `2026_04_01_000056_drop_carrier_name_from_ecommerce_order_shippings_table.php` | - | `ecommerce_order_shippings` | ✅ |
| `2026_04_01_000057_add_fulltext_indexes_to_ecommerce_products_table.php` | - | `ecommerce_products` | ✅ |
| `2026_04_01_000058_add_fulltext_indexes_to_ecommerce_categories_table.php` | - | `ecommerce_categories` | ✅ |
| `2026_04_01_000059_add_fulltext_indexes_to_ecommerce_brands_table.php` | - | `ecommerce_brands` | ✅ |
| `2026_04_01_000060_add_fulltext_indexes_to_ecommerce_promotion_coupons_table.php` | - | `ecommerce_promotion_coupons` | ✅ |
| `2026_04_01_000061_add_fulltext_indexes_to_ecommerce_product_common_infos_table.php` | - | `ecommerce_product_common_infos` | ✅ |
| `2026_04_01_000062_create_ecommerce_shipping_types_table.php` | `ecommerce_shipping_types` | - | ✅ |
| `2026_04_01_000063_add_custom_shipping_name_to_country_settings.php` | - | `ecommerce_shipping_policy_country_settings` | ✅ |
| `2026_04_13_000001_drop_ecommerce_mail_templates_table.php` | `ecommerce_mail_templates` | - | ✅ |
| `2026_04_13_000002_add_user_overrides_to_ecommerce_claim_reasons_table.php` | - | `ecommerce_claim_reasons` | ✅ |
| `2026_04_19_000000_add_user_overrides_to_ecommerce_shipping_types_table.php` | - | `ecommerce_shipping_types` | ✅ |
| `2026_04_20_000001_add_user_overrides_to_ecommerce_shipping_carriers_table.php` | - | `ecommerce_shipping_carriers` | ✅ |
| `2026_05_16_000001_add_unique_index_to_transaction_id_on_ecommerce_order_payments_table.php` | - | - | ✅ |
| `2026_06_02_000001_add_guest_lookup_password_hash_to_ecommerce_orders_table.php` | - | `ecommerce_orders` | ✅ |
| `2026_06_11_000001_create_ecommerce_mileage_transactions_table.php` | `ecommerce_mileage_transactions` | - | ✅ |
| `2026_06_11_000002_add_delivered_at_to_ecommerce_order_options_table.php` | - | `ecommerce_order_options` | ✅ |
| `2026_06_11_000003_add_mc_subtotal_earned_points_amount_to_ecommerce_order_options_table.php` | - | `ecommerce_order_options` | ✅ |
| `2026_06_11_000004_create_ecommerce_mileage_balances_table.php` | `ecommerce_mileage_balances` | - | ✅ |
| `2026_06_16_000001_add_is_mileage_deducted_to_ecommerce_orders_table.php` | - | `ecommerce_orders` | ✅ |
| `2026_06_16_000001_create_ecommerce_stats_table.php` | `ecommerce_stats` | - | ✅ |
| `2026_06_22_000001_add_api_config_to_ecommerce_shipping_policy_country_settings_table.php` | - | `ecommerce_shipping_policy_country_settings` | ✅ |
| `2026_06_22_000001_add_cancelled_at_to_ecommerce_orders_table.php` | - | `ecommerce_orders` | ✅ |
| `2026_06_23_000001_add_seo_sync_flags_to_ecommerce_products_table.php` | - | `ecommerce_products` | ✅ |
| `2026_06_24_000001_convert_seo_meta_to_multilingual_json.php` | - | - | ✅ |
| `2026_06_24_000001_create_ecommerce_user_profiles_table.php` | `ecommerce_user_profiles` | - | ✅ |
| `2026_06_24_000010_create_ecommerce_product_additional_option_values_table.php` | `ecommerce_product_additional_option_values` | - | ✅ |
| `2026_06_24_000011_add_additional_option_selections_to_ecommerce_carts_table.php` | - | `ecommerce_carts` | ✅ |
| `2026_06_24_000012_add_additional_options_columns_to_ecommerce_order_options_table.php` | - | `ecommerce_order_options` | ✅ |
| `2026_06_25_000001_add_preferred_shipping_country_to_ecommerce_user_profiles_table.php` | - | `ecommerce_user_profiles` | ✅ |
| `2026_06_25_000001_change_ecommerce_product_prices_to_decimal.php` | - | `ecommerce_products`, `ecommerce_product_options` | ✅ |
| `2026_06_25_000002_add_shipping_snapshot_to_ecommerce_order_cancels_table.php` | - | `ecommerce_order_cancels` | ✅ |
| `2026_06_25_000013_add_allow_custom_text_to_ecommerce_product_additional_option_values_table.php` | - | `ecommerce_product_additional_option_values` | ✅ |
| `2026_06_26_000001_add_delivery_memo_label_to_ecommerce_order_addresses_table.php` | - | `ecommerce_order_addresses` | ✅ |
| `2026_06_26_000002_add_orderer_locale_to_ecommerce_order_addresses_table.php` | - | `ecommerce_order_addresses` | ✅ |
| `2026_07_09_000001_create_ecommerce_order_cash_receipts_table.php` | `ecommerce_order_cash_receipts` | - | ✅ |
| `2026_07_09_000002_add_cash_equivalent_amount_to_ecommerce_orders_table.php` | - | `ecommerce_orders`, `ecommerce_order_options` | ✅ |
| `2026_07_09_000003_add_cash_receipt_identifier_encrypted_to_ecommerce_order_payments_table.php` | - | `ecommerce_order_payments` | ✅ |
| `2026_07_09_000004_add_cash_receipt_identifier_type_to_ecommerce_order_payments_table.php` | - | `ecommerce_order_payments` | ✅ |
| `2026_07_27_000001_add_mileage_policy_snapshot_to_ecommerce_orders_table.php` | - | `ecommerce_orders` | ✅ |
| `2026_07_30_000001_add_created_at_indexes_to_ecommerce_product_reviews_table.php` | - | `ecommerce_product_reviews` | ✅ |
| `2026_07_31_000001_add_shipped_at_index_to_ecommerce_order_shippings_table.php` | - | `ecommerce_order_shippings` | ✅ |
| `2026_08_01_000001_add_list_sort_indexes_to_ecommerce_tables.php` | - | - | ✅ |
| `2026_08_02_000001_add_storefront_indexes_to_ecommerce_tables.php` | - | - | ✅ |
| `2026_08_11_000001_fix_weight_volume_unit_comments_in_ecommerce_order_tables.php` | - | `ecommerce_orders`, `ecommerce_order_options` | ✅ |
| `2026_08_17_000001_add_soft_deletes_to_ecommerce_product_inquiries_table.php` | - | `ecommerce_product_inquiries` | ✅ |
| `2026_08_20_000001_create_ecommerce_order_exchanges_table.php` | `ecommerce_order_exchanges` | - | ✅ |
| `2026_08_20_000002_create_ecommerce_order_exchange_options_table.php` | `ecommerce_order_exchange_options` | - | ✅ |
| `2026_08_20_000003_create_ecommerce_order_returns_table.php` | `ecommerce_order_returns` | - | ✅ |
| `2026_08_20_000004_create_ecommerce_order_return_options_table.php` | `ecommerce_order_return_options` | - | ✅ |
| `2026_08_20_000005_create_ecommerce_claim_images_table.php` | `ecommerce_claim_images` | - | ✅ |
| `2026_08_20_000006_create_ecommerce_claim_payments_table.php` | `ecommerce_claim_payments` | - | ✅ |
| `2026_08_20_000007_create_ecommerce_shipping_policy_claim_addresses_table.php` | `ecommerce_shipping_policy_claim_addresses` | - | ✅ |
| `2026_08_20_000008_add_claim_columns_to_existing_tables.php` | - | `ecommerce_order_cancels`, `ecommerce_shipping_policy_country_settings`, `ecommerce_order_refunds` | ✅ |
| `2026_08_21_000001_add_unique_purchase_earn_lot_to_ecommerce_mileage_transactions_table.php` | - | - | ✅ |
| `2026_08_22_000001_add_content_thumbnail_url_to_ecommerce_products_table.php` | - | `ecommerce_products` | ✅ |
| `2026_08_29_000001_widen_cancel_reason_code_columns.php` | - | - | ✅ |
| `2026_08_30_000001_widen_order_shipping_type_column.php` | - | - | ✅ |
| `2026_08_31_000001_add_refund_bank_to_claim_tables.php` | - | - | ✅ |
| `2026_09_11_000001_add_calculation_snapshots_to_claim_tables.php` | - | - | ✅ |
| `2026_09_11_000002_add_rejected_at_to_ecommerce_order_refunds_table.php` | - | - | ✅ |
| `2026_09_14_000001_add_uploader_type_to_ecommerce_claim_images_table.php` | - | `ecommerce_claim_images` | ✅ |
| `2026_09_14_000002_add_option_status_index_to_ecommerce_order_refund_options_table.php` | - | - | ✅ |
| `2026_09_23_000001_add_refund_priority_to_claim_tables.php` | - | - | ✅ |
| `2026_09_25_000001_add_tracking_columns_to_claim_option_tables.php` | - | - | ✅ |
| `2026_09_25_000002_add_item_level_columns_to_claim_tables.php` | - | - | ✅ |
| `2026_09_25_000003_move_claim_tracking_to_option_rows.php` | - | - | ✅ |
| `2026_09_25_000004_drop_dormant_claim_tracking_from_order_shippings.php` | - | - | ✅ |
| `2026_10_05_000001_make_user_id_nullable_on_ecommerce_mileage_transactions_table.php` | - | - | ✅ |
| `2026_10_05_000002_add_exchange_difference_refunds_to_ecommerce_order_refunds_table.php` | - | `ecommerce_order_refunds` | ✅ |
| `2026_10_05_000003_add_refund_method_overridden_to_ecommerce_order_refunds_table.php` | - | `ecommerce_order_refunds` | ✅ |
| `2026_10_05_000010_add_reactivation_columns_to_ecommerce_order_cancels_table.php` | - | `ecommerce_order_cancels`, `ecommerce_order_cancel_options` | ✅ |
| `2026_10_19_000001_create_ecommerce_exports_table.php` | `ecommerce_exports` | - | ✅ |
| `2026_10_19_000002_create_ecommerce_export_downloads_table.php` | `ecommerce_export_downloads` | - | ✅ |
| `2026_10_26_000001_add_tax_status_to_ecommerce_product_options_table.php` | - | `ecommerce_product_options` | ✅ |
| `2026_10_26_000002_add_tax_status_to_ecommerce_order_options_table.php` | - | `ecommerce_order_options` | ✅ |
| `2026_10_26_000003_add_total_zero_rated_amount_to_ecommerce_orders_table.php` | - | `ecommerce_orders` | ✅ |
| `2026_11_02_000001_update_imported_review_fields_in_ecommerce_product_reviews_table.php` | - | - | ✅ |
| `2026_11_10_000001_create_ecommerce_attachments_table.php` | `ecommerce_attachments` | `ecommerce_attachments` | ✅ |
| `2026_11_10_000002_drop_ecommerce_content_media_table.php` | - | - | ✅ |
| `2026_11_13_000001_add_active_slot_keys_to_ecommerce_order_cash_receipts_table.php` | - | - | ✅ |
| `2026_11_13_000002_add_unique_active_review_per_order_option_to_ecommerce_product_reviews_table.php` | - | - | ✅ |
| `2026_11_15_000001_add_disk_to_ecommerce_exports_table.php` | - | `ecommerce_exports` | ✅ |
| `2026_11_21_000001_add_auto_issue_columns_to_ecommerce_promotion_coupons_table.php` | - | - | ✅ |
| `2026_11_21_000002_add_auto_issue_columns_to_ecommerce_promotion_coupon_issues_table.php` | - | - | ✅ |
| `2026_12_07_000001_create_ecommerce_option_stock_adjustments_table.php` | `ecommerce_option_stock_adjustments` | `ecommerce_option_stock_adjustments` | ✅ |
| `2026_12_12_000001_create_ecommerce_product_relations_table.php` | `ecommerce_product_relations` | `ecommerce_product_relations` | ✅ |
| `2026_12_12_000002_create_ecommerce_category_product_orders_table.php` | `ecommerce_category_product_orders` | `ecommerce_category_product_orders` | ✅ |
| `2026_12_12_000003_create_ecommerce_exhibition_categories_table.php` | `ecommerce_exhibition_categories` | `ecommerce_exhibition_categories` | ✅ |
| `2026_12_12_000004_create_ecommerce_exhibitions_table.php` | `ecommerce_exhibitions` | `ecommerce_exhibitions` | ✅ |
| `2026_12_12_000005_create_ecommerce_exhibition_tabs_table.php` | `ecommerce_exhibition_tabs` | `ecommerce_exhibition_tabs` | ✅ |
| `2026_12_12_000006_create_ecommerce_exhibition_sections_table.php` | `ecommerce_exhibition_sections` | `ecommerce_exhibition_sections` | ✅ |
| `2026_12_12_000007_create_ecommerce_exhibition_products_table.php` | `ecommerce_exhibition_products` | `ecommerce_exhibition_products` | ✅ |
| `2026_12_12_000008_create_ecommerce_exhibition_coupons_table.php` | `ecommerce_exhibition_coupons` | `ecommerce_exhibition_coupons` | ✅ |
| `2026_12_12_000009_create_ecommerce_exhibition_images_table.php` | `ecommerce_exhibition_images` | `ecommerce_exhibition_images` | ✅ |
| `2026_12_12_100001_add_slug_to_ecommerce_product_labels_table.php` | - | `ecommerce_product_labels` | ✅ |
| `2026_12_17_000001_add_desired_delivery_date_to_ecommerce_orders_table.php` | - | `ecommerce_orders` | ✅ |
| `2026_12_17_000002_add_phone_inquiry_and_seller_fields_to_ecommerce_products_table.php` | - | `ecommerce_products` | ✅ |
| `2026_12_17_000003_add_seller_email_and_default_stock_to_ecommerce_categories_table.php` | - | `ecommerce_categories` | ✅ |
| `2026_12_17_000004_add_moderation_columns_to_ecommerce_product_reviews_table.php` | - | `ecommerce_product_reviews` | ✅ |
| `2026_12_17_000005_add_code_to_ecommerce_product_notice_templates_table.php` | - | `ecommerce_product_notice_templates` | ✅ |
| `2026_12_18_000001_update_status_comment_on_ecommerce_product_reviews_table.php` | - | `ecommerce_product_reviews` | ✅ |
| `2026_12_18_000002_add_use_default_common_info_to_ecommerce_products_table.php` | - | `ecommerce_products` | ✅ |
| `2026_12_18_000003_add_view_count_to_ecommerce_products_table.php` | - | `ecommerce_products` | ✅ |
| `2026_12_18_000004_add_maker_origin_model_to_ecommerce_products_table.php` | - | `ecommerce_products` | ✅ |
| `2026_12_18_000005_create_ecommerce_category_managers_table.php` | `ecommerce_category_managers` | - | ✅ |
| `2026_12_19_000010_create_ecommerce_member_grade_tables.php` | `ecommerce_member_grades`, `ecommerce_user_grades`, `ecommerce_user_grade_histories`, `ecommerce_user_grade_rewards`, `ecommerce_grade_discount_rules` | - | ✅ |
| `2026_12_19_000011_create_ecommerce_exhibition_discounts_table.php` | `ecommerce_exhibition_discounts` | - | ✅ |
| `2026_12_19_000012_create_ecommerce_time_sale_tables.php` | `ecommerce_time_sales`, `ecommerce_time_sale_products`, `ecommerce_time_sale_subscriptions` | - | ✅ |
| `2026_12_19_000013_create_ecommerce_discount_usages_table.php` | `ecommerce_discount_usages` | - | ✅ |
| `2026_12_19_000014_add_sale_discount_columns_to_ecommerce_order_options_table.php` | - | `ecommerce_order_options` | ✅ |
| `2026_12_19_000015_add_sale_discount_columns_to_ecommerce_orders_table.php` | - | `ecommerce_orders` | ✅ |
| `2026_12_19_000016_add_member_grade_columns_to_ecommerce_products_table.php` | - | `ecommerce_products` | ✅ |
| `2026_12_19_000017_add_auto_apply_columns_to_ecommerce_promotion_coupons_table.php` | - | `ecommerce_promotion_coupons` | ✅ |
| `2026_12_19_000018_make_user_id_nullable_on_ecommerce_promotion_coupon_issues_table.php` | - | `ecommerce_promotion_coupon_issues` | ✅ |
| `2026_12_19_000019_add_quoted_unit_price_to_ecommerce_carts_table.php` | - | `ecommerce_carts` | ✅ |
| `2026_12_19_000020_add_backfilled_timestamps_to_ecommerce_order_options_table.php` | - | `ecommerce_order_options` | ✅ |
| `2026_12_20_000001_create_ecommerce_personal_payments_table.php` | `ecommerce_personal_payments` | - | ✅ |
| `2026_12_20_000002_create_ecommerce_personal_payment_transactions_table.php` | `ecommerce_personal_payment_transactions` | - | ✅ |
| `2026_12_20_000003_create_ecommerce_personal_payment_refunds_table.php` | `ecommerce_personal_payment_refunds` | - | ✅ |
| `2026_12_20_000004_create_ecommerce_personal_payment_cash_receipts_table.php` | `ecommerce_personal_payment_cash_receipts` | - | ✅ |
| `2026_12_20_000005_add_personal_payment_columns_to_ecommerce_mileage_transactions_table.php` | - | `ecommerce_mileage_transactions` | ✅ |
| `2026_12_20_000006_add_personal_payment_columns_to_ecommerce_stats_table.php` | - | `ecommerce_stats` | ✅ |
| `2026_12_20_000019_add_fixed_discount_columns_to_ecommerce_time_sale_products_table.php` | - | `ecommerce_time_sale_products` | ✅ |
| `2026_12_20_000020_add_discount_type_to_ecommerce_time_sale_products_table.php` | - | `ecommerce_time_sale_products` | ✅ |
| `2026_12_21_000001_change_price_adjustment_to_decimal_on_ecommerce_product_additional_option_values_table.php` | - | `ecommerce_product_additional_option_values` | ✅ |
| `2026_12_22_000001_add_show_in_product_price_to_ecommerce_promotion_coupons_table.php` | - | `ecommerce_promotion_coupons` | ✅ |
| `2026_12_22_000002_add_used_at_index_to_ecommerce_promotion_coupon_issues_table.php` | - | - | ✅ |
| `2026_12_25_000001_add_expiry_notice_marks_to_ecommerce_tables.php` | - | `ecommerce_mileage_transactions`, `ecommerce_user_grades` | ✅ |
<!-- @generated:migrations END -->

<!-- @intent START -->
위 마이그레이션 목록은 초기 스키마 한 벌이 아니라 **누적된 변경 이력**입니다. 새 컬럼을 추가할 때 초기
`create_*` 파일을 고치는 것이 아니라 새 `add_*`/`change_*` 파일을 더합니다 — 이미 설치된
사이트는 초기 마이그레이션을 다시 실행하지 않기 때문입니다.

같은 이유로 **소스만 고쳐서는 기설치본이 낫지 않습니다.** 컬럼 기본값·comment·데이터 형태를
바로잡는 변경은 마이그레이션과 함께 `upgrades/` 의 업그레이드 스텝에 백필을 써야 이미 운영
중인 사이트에 반영됩니다.

작성 규칙 셋(코어 공통이지만 이 모듈에서 특히 자주 걸립니다):

- 모든 컬럼에 한국어 `comment` 와 `down()` 구현
- FK 컬럼의 `->comment()` 는 `->constrained()` **앞**에 둡니다 (뒤에 두면 comment 가 컬럼이
  아니라 FK 정의에 붙어 조용히 사라집니다)
- 데이터를 순회하며 그 행을 갱신·삭제하는 백필은 `chunkById()` — `chunk()` 계열은 OFFSET
  기반이라 처리된 행이 필터에서 이탈한 만큼 커서가 밀려 미처리 행을 조용히 건너뜁니다

1.3.0 의 데이터 전환은 `upgrades/data/1.3.0/migrations/` 에 있습니다 — 기존 환불 이력의 발생
출처 백필(`refund_source_*`) · 교환/반품 사유 시드 · `claim` 설정 카테고리 병합(즉시취소 가능
상태는 기존 `order_settings.cancellable_statuses` 를 승계) · 구형 주문 배송지 스냅샷 백필 ·
클레임 채번 시퀀스 3종(EX/RT/CP) 시드 · 저장된 `mc_*` 금액의 절사 잔차 정규화 · 배송 API 요청
필드 정리. 시퀀스 시드가 여기 있는 이유는 `SequenceSeeder` 가 신규 설치에서만 돌기 때문입니다.
`total_refunded_amount` 는 의도적으로 백필하지 않습니다 — 과거 취소분은 이미 `total_paid_amount`
에 반영돼 있어, 더하면 잔여 환불 한도가 같은 금액을 두 번 뺍니다.

1.3.1 의 데이터 전환은 `upgrades/data/1.3.1/migrations/` 에 있습니다 — 탈퇴 회원에게 남은 마일리지를
탈퇴 때와 같은 계약(`UserMileageService::forfeitForWithdrawal` — 「탈퇴로 소멸」 거래 기록, 거래 행 보존)으로
소멸 기록합니다. 1.3.0 의 관리자 수동 지급이 탈퇴 회원을 거르지 않아 생긴 잔액이며, 탈퇴 회원은 로그인할 수
없어 쓸 길이 없습니다. 다시 돌려도 대상이 0명인 멱등 스텝입니다.
<!-- @intent END -->

## Enum

<!-- @generated:enums START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| Enum | backing | case 수 | case |
|---|---|---|---|
| `AdjustmentType` | `string` | 3 | `cancel`, `exchange`, `order_return` |
| `CancelOptionStatusEnum` | `string` | 2 | `requested`, `completed` |
| `CancelStatusEnum` | `string` | 2 | `requested`, `completed` |
| `CancelTypeEnum` | `string` | 2 | `full`, `partial` |
| `CashReceiptIdentifierType` | `string` | 3 | `phone`, `card`, `business` |
| `CashReceiptIssueStatus` | `string` | 3 | `IN_PROGRESS`, `COMPLETED`, `FAILED` |
| `CashReceiptTransactionType` | `string` | 2 | `issue`, `cancel` |
| `CashReceiptType` | `string` | 2 | `income`, `expense` |
| `ChargePolicyEnum` | `string` | 14 | `free`, `fixed`, `conditional_free`, `range_amount`, `range_quantity`, `range_weight`, `range_volume`, `range_volume_weight`, `외 6개` |
| `ClaimChargeMethodEnum` | `string` | 3 | `pay_on_request`, `pay_on_approval`, `deduct_from_refund` |
| `ClaimImageUploaderTypeEnum` | `string` | 3 | `customer`, `admin`, `unknown` |
| `ClaimItemCollectionStateEnum` | `string` | 4 | `pending`, `in_transit`, `collected`, `unreturned` |
| `ClaimPaymentStatusEnum` | `string` | 5 | `pending`, `paid`, `failed`, `cancelled`, `refunded` |
| `ClaimReasonFaultTypeEnum` | `string` | 3 | `customer`, `seller`, `carrier` |
| `ClaimReasonTypeEnum` | `string` | 3 | `refund`, `exchange`, `return` |
| `ClaimShippingFeeModeEnum` | `string` | 2 | `fixed`, `original_policy` |
| `ClaimTrackingDirectionEnum` | `string` | 2 | `collection`, `redelivery` |
| `ClaimTypeEnum` | `string` | 4 | `exchange`, `return`, `refund`, `cancel` |
| `ConfirmSource` | `string` | 4 | `user`, `guest`, `admin`, `auto` |
| `ContentMediaOwnerType` | `string` | 3 | `product`, `common_info`, `exhibition` |
| `CouponDiscountType` | `string` | 2 | `fixed`, `rate` |
| `CouponFirstPurchaseTrigger` | `string` | 5 | `payment_complete`, `preparing`, `shipping`, `delivered`, `confirmed` |
| `CouponIssueCondition` | `string` | 6 | `manual`, `signup`, `first_purchase`, `birthday`, `grade_periodic`, `grade_promotion` |
| `CouponIssueMethod` | `string` | 4 | `direct`, `download`, `auto`, `auto_apply` |
| `CouponIssueRecordStatus` | `string` | 4 | `available`, `used`, `expired`, `cancelled` |
| `CouponIssueSource` | `string` | 8 | `download`, `direct`, `signup`, `first_purchase`, `birthday`, `grade_periodic`, `grade_promotion`, `auto_apply` |
| `CouponIssueStatus` | `string` | 2 | `issuing`, `stopped` |
| `CouponTargetScope` | `string` | 3 | `all`, `products`, `categories` |
| `CouponTargetType` | `string` | 3 | `product_amount`, `order_amount`, `shipping_fee` |
| `DeliveryMemoPresetEnum` | `string` | 4 | `door`, `security`, `parcel_box`, `call` |
| `DeviceTypeEnum` | `string` | 6 | `pc`, `mobile`, `app_ios`, `app_android`, `admin`, `api` |
| `DiscountUsageKind` | `string` | 3 | `member_month_cap`, `timesale_quota`, `timesale_per_user` |
| `ExchangeModeEnum` | `string` | 2 | `standard`, `advance` |
| `ExchangeStatusEnum` | `string` | 14 | `requested`, `payment_pending`, `paid`, `approved`, `on_hold`, `rejected`, `collection_ready`, `collecting`, `외 6개` |
| `ExhibitionAfterEnd` | `string` | 2 | `show_ended`, `hide` |
| `ExhibitionSectionType` | `string` | 4 | `content`, `image`, `products`, `coupons` |
| `ExhibitionStatus` | `string` | 3 | `scheduled`, `ongoing`, `ended` |
| `ExportStatusEnum` | `string` | 5 | `pending`, `processing`, `completed`, `failed`, `expired` |
| `ExportTypeEnum` | `string` | 5 | `orders`, `products`, `mileage`, `personal_payments`, `member_grades` |
| `GradeChangeReason` | `string` | 8 | `promoted`, `demoted`, `manual`, `approved`, `approval_rejected`, `grade_deleted`, `lock_expired`, `initial` |
| `GradeRestrictionMode` | `string` | 2 | `visible_locked`, `hidden` |
| `MileageEarnTriggerEnum` | `string` | 2 | `delivered`, `confirmed` |
| `MileageTransactionTypeEnum` | `string` | 15 | `purchase_earn`, `admin_earn`, `order_use`, `admin_deduct`, `expired`, `refund_restore`, `order_cancel_restore`, `earn_cancel`, `외 7개` |
| `OrderDateTypeEnum` | `string` | 5 | `ordered_at`, `paid_at`, `confirmed_at`, `delivered_at`, `cancelled_at` |
| `OrderOptionSourceTypeEnum` | `string` | 3 | `order`, `exchange`, `split` |
| `OrderStatusEnum` | `string` | 14 | `pending_order`, `pending_payment`, `payment_complete`, `shipping_hold`, `preparing`, `shipping_ready`, `shipping`, `delivered`, `외 6개` |
| `PaymentMethodEnum` | `string` | 8 | `card`, `vbank`, `dbank`, `bank`, `phone`, `point`, `deposit`, `free` |
| `PaymentStatusEnum` | `string` | 8 | `ready`, `in_progress`, `waiting_deposit`, `paid`, `partial_cancelled`, `cancelled`, `failed`, `expired` |
| `PersonalPaymentRefundMethodEnum` | `string` | 3 | `pg`, `manual_transfer`, `mileage` |
| `PersonalPaymentRefundStatusEnum` | `string` | 3 | `pending`, `completed`, `failed` |
| `PersonalPaymentStatusEnum` | `string` | 7 | `pending`, `waiting_deposit`, `paid`, `partial_refunded`, `refunded`, `expired`, `cancelled` |
| `PersonalPaymentTaxTypeEnum` | `string` | 2 | `taxable`, `tax_free` |
| `PersonalPaymentTransactionStatusEnum` | `string` | 6 | `in_progress`, `waiting_deposit`, `paid`, `failed`, `cancelled`, `expired` |
| `ProductDateType` | `string` | 2 | `created_at`, `updated_at` |
| `ProductDisplayStatus` | `string` | 2 | `visible`, `hidden` |
| `ProductImageCollection` | `string` | 3 | `main`, `detail`, `additional` |
| `ProductPriceType` | `string` | 3 | `selling_price`, `supply_price`, `list_price` |
| `ProductSalesStatus` | `string` | 4 | `on_sale`, `suspended`, `sold_out`, `coming_soon` |
| `ProductTaxStatus` | `string` | 3 | `taxable`, `tax_free`, `zero_rated` |
| `RefundMethodEnum` | `string` | 3 | `pg`, `bank`, `points` |
| `RefundPriorityEnum` | `string` | 2 | `pg_first`, `points_first` |
| `RefundSourceTypeEnum` | `string` | 5 | `cancel`, `return`, `exchange`, `direct`, `admin` |
| `RefundStatusEnum` | `string` | 7 | `requested`, `approved`, `processing`, `on_hold`, `completed`, `rejected`, `withdrawn` |
| `RelatedFillMode` | `string` | 2 | `manual_then_auto`, `manual_only` |
| `RelatedProductOrder` | `string` | 4 | `random`, `sales`, `reviews`, `latest` |
| `ReturnStatusEnum` | `string` | 11 | `requested`, `payment_pending`, `paid`, `approved`, `on_hold`, `rejected`, `collection_ready`, `collecting`, `외 3개` |
| `ReviewStatus` | `string` | 4 | `visible`, `hidden`, `pending`, `rejected` |
| `SaleDiscountKind` | `string` | 3 | `timesale`, `exhibition`, `grade` |
| `SearchPresetTargetScreen` | `string` | 5 | `products`, `orders`, `customers`, `claims`, `personal_payments` |
| `SequenceAlgorithm` | `string` | 5 | `hybrid`, `sequential`, `daily`, `timestamp`, `nanoid` |
| `SequenceType` | `string` | 9 | `product`, `order`, `shipping`, `cancel`, `refund`, `exchange`, `order_return`, `claim_payment`, `외 1개` |
| `ShippingApiAuthType` | `string` | 3 | `none`, `bearer`, `custom_header` |
| `ShippingApiHttpMethod` | `string` | 2 | `GET`, `POST` |
| `ShippingApiRequestField` | `string` | 5 | `policy_id`, `country_code`, `items`, `group_total`, `total_quantity` |
| `ShippingApiResponseType` | `string` | 2 | `json`, `text` |
| `ShippingCountryEnum` | `string` | 4 | `KR`, `US`, `CN`, `JP` |
| `ShippingFeeTaxPolicy` | `string` | 3 | `proportional`, `taxable`, `follow_main_item` |
| `ShippingStatusEnum` | `string` | 11 | `pending`, `preparing`, `ready`, `shipped`, `in_transit`, `out_for_delivery`, `delivered`, `failed`, `외 3개` |
| `StockChangeDirection` | `string` | 3 | `deduct`, `restore`, `set` |
| `StockChangeReason` | `string` | 16 | `order`, `payment`, `manual_paid`, `reactivate`, `cancel`, `partial_cancel`, `refund`, `return`, `외 8개` |
| `TaxInvoiceStatusEnum` | `string` | 5 | `pending`, `processing`, `issued`, `failed`, `cancelled` |
<!-- @generated:enums END -->

<!-- @intent START -->
Enum 49종이 이 도메인의 **어휘 전체**입니다. 상태·분류를 문자열 리터럴로 비교하는 코드가 있으면
그 자리는 Enum 으로 바꿔야 하는 신호입니다 — 화면 필터 옵션·검증 게이트·실제 기록 값 셋이
같은 Enum 에서 파생되지 않으면, 빠진 값으로 기록된 행이 어떤 필터로도 도달할 수 없게 됩니다.

먼저 읽어야 하는 것들:

| Enum | 왜 중요한가 |
|---|---|
| `OrderStatusEnum` (10) | 주문 상태 전이의 SSoT. 어느 상태까지 취소를 허용할지는 설정(`cancellable_statuses`)이 이 케이스 이름으로 정합니다 |
| `PaymentStatusEnum` (8) · `PaymentMethodEnum` (8) | 결제 상태와 **코어 기본 결제수단**. 플러그인이 추가하는 결제수단(`kginicis_naverpay` 등)은 여기에 없고 카탈로그 선언으로만 존재합니다 — 이 Enum 을 결제수단의 전체 목록으로 오해하지 않습니다 |
| `ChargePolicyEnum` (14) | 배송비 산정 방식. 무료·정액·조건부무료·금액/수량/무게/부피 구간 등 국가별 요금 규칙이 전부 이 하나로 표현됩니다 |
| `MileageTransactionTypeEnum` (9) | 원장 기록의 종류. 적립·사용·소멸·환불복원·취소복원·환불금 마일리지 지급(`refund_credit`)이 모두 별개 케이스라 원장만 보고 잔액을 재구성할 수 있습니다 |
| `RefundMethodEnum` (3) · `RefundPriorityEnum` (2) | 환불을 어디로 돌려줄지와 그 우선순위 |
| `SequenceType` (5) · `SequenceAlgorithm` (5) | 채번 대상과 방식. 주문번호·상품코드 형식을 바꾸는 자리입니다 |
| `ShippingStatusEnum` (11) · `ShippingCountryEnum` (4) | 배송 진행 상태와 기본 제공 국가 |

`ShippingCountryEnum` 이 4개뿐인 것은 **기본 제공 목록**이기 때문입니다. 취급 국가는 환경설정과
배송정책 국가별 설정이 정하므로, 나라를 늘리는 것은 이 Enum 을 고치는 일이 아닙니다.

클레임 상태는 유형별 Enum 이 소유합니다 — `ExchangeStatusEnum` 14종(회수 3단계 + 재발송 3단계)
· `ReturnStatusEnum` 11종(재발송 없음) · `RefundStatusEnum`(기존 6종 + `withdrawn`). 셋 다
`payment_pending → paid → approved` 를 **항상 경유**합니다 — 자동승인이 켜져 있어도 결제
확정 시각과 승인 시각을 이력에서 구분하기 위해서입니다. 원 주문옵션 쪽은 세밀 상태를 넣지 않고
코스 4종(`EXCHANGE_IN_PROGRESS` · `RETURN_IN_PROGRESS` · `EXCHANGED` · `RETURNED`)만
`OrderStatusEnum` 에 더했습니다. 분류 어휘는 `ClaimTypeEnum` · `ClaimChargeMethodEnum`(신청 시
결제 · 승인 후 결제 · 환불금 차감) · `ClaimPaymentStatusEnum` · `ClaimShippingFeeModeEnum` ·
`ClaimReasonTypeEnum` / `ClaimReasonFaultTypeEnum` 이며, 화면 필터의 허용 어휘와 라벨 키는 전부
여기서 파생합니다.
<!-- @intent END -->

## Repository

<!-- @generated:repositories START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 클래스 | 종류 | 설명 |
|---|---|---|
| `BirthdayMemberRepository` | 구현 | 생일 회원 조회 Repository 구현체 |
| `BirthdayMemberRepositoryInterface` | 인터페이스 | 생일 회원 조회 Repository 인터페이스 |
| `BrandRepository` | 구현 | 브랜드 Repository 구현체 |
| `BrandRepositoryInterface` | 인터페이스 | 브랜드 Repository 인터페이스 |
| `BuildsOptionStatusSyncColumns` | 구현 | 주문상품 상태 동기화 갱신 컬럼 공용 트레이트 |
| `CartRepository` | 구현 | 장바구니 Repository 구현체 |
| `CartRepositoryInterface` | 인터페이스 | 장바구니 Repository 인터페이스 |
| `CategoryImageRepository` | 구현 | 카테고리 이미지 Repository 구현체 |
| `CategoryImageRepositoryInterface` | 인터페이스 | 카테고리 이미지 Repository 인터페이스 |
| `CategoryProductOrderRepository` | 구현 | 분류 안 상품 수동 정렬 Repository 구현체 |
| `CategoryProductOrderRepositoryInterface` | 인터페이스 | 분류 안 상품 수동 정렬 Repository 인터페이스 |
| `CategoryRepository` | 구현 | 카테고리 Repository 구현체 |
| `CategoryRepositoryInterface` | 인터페이스 | 카테고리 Repository 인터페이스 |
| `ClaimActivityLogRepository` | 구현 | 클레임 활동 로그 Repository 구현체 |
| `ClaimActivityLogRepositoryInterface` | 인터페이스 | 클레임 활동 로그 Repository 인터페이스 |
| `ClaimImageRepository` | 구현 | 클레임 첨부 이미지 리포지토리 구현체 |
| `ClaimImageRepositoryInterface` | 인터페이스 | 클레임 첨부 이미지 리포지토리 인터페이스 |
| `ClaimPaymentRepository` | 구현 | 클레임 추가결제 리포지토리 구현체 |
| `ClaimPaymentRepositoryInterface` | 인터페이스 | 클레임 추가결제 리포지토리 인터페이스 |
| `ClaimReasonRepository` | 구현 | 클레임 사유 Repository 구현체 |
| `ClaimReasonRepositoryInterface` | 인터페이스 | 클레임 사유 Repository 인터페이스 |
| `ContentMediaRepository` | 구현 | 이커머스 본문 미디어 Repository 구현체 |
| `ContentMediaRepositoryInterface` | 인터페이스 | 이커머스 본문 미디어 Repository 인터페이스 |
| `CouponIssueRepository` | 구현 | 쿠폰 발급 Repository 구현체 |
| `CouponIssueRepositoryInterface` | 인터페이스 | 쿠폰 발급 Repository 인터페이스 |
| `CouponRepository` | 구현 | 쿠폰 Repository 구현체 |
| `CouponRepositoryInterface` | 인터페이스 | 쿠폰 Repository 인터페이스 |
| `DiscountUsageRepository` | 구현 | 판매가 할인 사용 원장 저장소. |
| `DiscountUsageRepositoryInterface` | 인터페이스 | 판매가 할인 사용 원장 저장소 — 회원별 월 한도·타임세일 한정 수량·1인 한도. |
| `EcommerceStatRepository` | 구현 | 이커머스 일별 판매 집계 Repository |
| `EcommerceStatRepositoryInterface` | 인터페이스 | 이커머스 일별 판매 집계 Repository 계약 |
| `EcommerceUserProfileRepository` | 구현 | 이커머스 사용자 프로필 Repository 구현체 (A3) |
| `EcommerceUserProfileRepositoryInterface` | 인터페이스 | 이커머스 사용자 프로필 Repository 인터페이스 (A3) |
| `ExhibitionCategoryRepository` | 구현 | 기획전 분류 Repository 구현체 |
| `ExhibitionCategoryRepositoryInterface` | 인터페이스 | 기획전 분류 Repository 인터페이스 |
| `ExhibitionDiscountRepository` | 구현 | 기획전 할인 저장소. |
| `ExhibitionDiscountRepositoryInterface` | 인터페이스 | 기획전 할인 저장소. |
| `ExhibitionImageRepository` | 구현 | 기획전 이미지 Repository 구현체 |
| `ExhibitionImageRepositoryInterface` | 인터페이스 | 기획전 이미지 Repository 인터페이스 |
| `ExhibitionRepository` | 구현 | 기획전 Repository 구현체 |
| `ExhibitionRepositoryInterface` | 인터페이스 | 기획전 Repository 인터페이스 |
| `ExhibitionSectionRepository` | 구현 | 기획전 구성 Repository 구현체 |
| `ExhibitionSectionRepositoryInterface` | 인터페이스 | 기획전 구성(탭·구역·구역의 상품·쿠폰 연결) Repository 인터페이스 |
| `ExportDownloadRepository` | 구현 | 내보내기 다운로드 이력 Repository |
| `ExportDownloadRepositoryInterface` | 인터페이스 | 내보내기 다운로드 이력 Repository 인터페이스 |
| `ExportRepository` | 구현 | 내보내기 작업 Repository |
| `ExportRepositoryInterface` | 인터페이스 | 내보내기 작업 Repository 인터페이스 |
| `ExtraFeeTemplateRepository` | 구현 | 추가배송비 템플릿 Repository 구현체 |
| `ExtraFeeTemplateRepositoryInterface` | 인터페이스 | 추가배송비 템플릿 Repository 인터페이스 |
| `FiltersAdminClaimList` | 구현 | 관리자 클레임 목록 필터 공용 트레이트 |
| `MemberGradeRepository` | 구현 | 회원 등급 저장소 구현. |
| `MemberGradeRepositoryInterface` | 인터페이스 | 회원 등급 저장소. |
| `MileageBalanceRepository` | 구현 | 마일리지 잔액 캐시 Repository 구현체 (단방향 파생 — 원장/옵션 → 캐시) |
| `MileageBalanceRepositoryInterface` | 인터페이스 | 마일리지 잔액 캐시 Repository 인터페이스 (파생 캐시) |
| `MileageTransactionRepository` | 구현 | 마일리지 거래(원장) Repository 구현체 |
| `MileageTransactionRepositoryInterface` | 인터페이스 | 마일리지 거래(원장) Repository 인터페이스 |
| `OptionStockAdjustmentRepository` | 구현 | 옵션 재고 외부 조정 멱등 기록 저장소 |
| `OptionStockAdjustmentRepositoryInterface` | 인터페이스 | 옵션 재고 외부 조정 멱등 기록 저장소 |
| `OrderCancelOptionRepository` | 구현 | 주문 취소 옵션 리포지토리 구현체 |
| `OrderCancelOptionRepositoryInterface` | 인터페이스 | 주문 취소 옵션 리포지토리 인터페이스 |
| `OrderCancelRepository` | 구현 | 주문 취소 리포지토리 구현체 |
| `OrderCancelRepositoryInterface` | 인터페이스 | 주문 취소 리포지토리 인터페이스 |
| `OrderCashReceiptRepository` | 구현 | 주문 현금영수증 이력 Repository 구현체 |
| `OrderCashReceiptRepositoryInterface` | 인터페이스 | 주문 현금영수증 이력 Repository 인터페이스 |
| `OrderExchangeOptionRepository` | 구현 | 교환 신청 상품 리포지토리 구현체 |
| `OrderExchangeOptionRepositoryInterface` | 인터페이스 | 교환 신청 상품 리포지토리 인터페이스 |
| `OrderExchangeRepository` | 구현 | 교환 신청서 리포지토리 구현체 |
| `OrderExchangeRepositoryInterface` | 인터페이스 | 교환 신청서 리포지토리 인터페이스 |
| `OrderOptionRepository` | 구현 | 주문 옵션 리포지토리 |
| `OrderOptionRepositoryInterface` | 인터페이스 | 주문 옵션 리포지토리 인터페이스 |
| `OrderPaymentRepository` | 구현 | 주문 결제 Repository 구현체 |
| `OrderPaymentRepositoryInterface` | 인터페이스 | 주문 결제 Repository 인터페이스 |
| `OrderPrivacyRetentionRepository` | 구현 | 종결 주문 개인정보 보유기간 처리 Repository |
| `OrderPrivacyRetentionRepositoryInterface` | 인터페이스 | 종결 주문 개인정보 보유기간 처리 Repository 인터페이스 |
| `OrderRefundOptionRepository` | 구현 | 주문 환불 옵션 리포지토리 구현체 |
| `OrderRefundOptionRepositoryInterface` | 인터페이스 | 주문 환불 옵션 리포지토리 인터페이스 |
| `OrderRefundRepository` | 구현 | 주문 환불 리포지토리 구현체 |
| `OrderRefundRepositoryInterface` | 인터페이스 | 주문 환불 리포지토리 인터페이스 |
| `OrderRepository` | 구현 | 주문 Repository 구현체 |
| `OrderRepositoryInterface` | 인터페이스 | 주문 Repository 인터페이스 |
| `OrderReturnOptionRepository` | 구현 | 반품 신청 상품 리포지토리 구현체 |
| `OrderReturnOptionRepositoryInterface` | 인터페이스 | 반품 신청 상품 리포지토리 인터페이스 |
| `OrderReturnRepository` | 구현 | 반품 신청서 리포지토리 구현체 |
| `OrderReturnRepositoryInterface` | 인터페이스 | 반품 신청서 리포지토리 인터페이스 |
| `OrderShippingRepository` | 구현 | 주문 배송 리포지토리 구현체 |
| `OrderShippingRepositoryInterface` | 인터페이스 | 주문 배송 리포지토리 인터페이스 |
| `PaginatesBuyerClaimList` | 구현 | 구매자 클레임 목록 페이지네이션 공용 트레이트 (회원 신청내역 · 비회원 주문상세 섹션) |
| `PaymentGatewayRepository` | 구현 | 결제사 플러그인 공개 계약 구현 전용 저장소 |
| `PaymentGatewayRepositoryInterface` | 인터페이스 | 결제사 플러그인 공개 계약(PaymentGatewayBridge) 구현 전용 저장소 |
| `PersonalPaymentRepository` | 구현 | 개인결제 Repository |
| `PersonalPaymentRepositoryInterface` | 인터페이스 | 개인결제 Repository 인터페이스 |
| `ProductAdditionalOptionValueRepository` | 구현 | 상품 추가옵션 선택지 Repository 구현체 |
| `ProductAdditionalOptionValueRepositoryInterface` | 인터페이스 | 상품 추가옵션 선택지 Repository 인터페이스 |
| `ProductCommonInfoRepository` | 구현 | 공통정보 Repository 구현체 |
| `ProductCommonInfoRepositoryInterface` | 인터페이스 | 공통정보 Repository 인터페이스 |
| `ProductImageRepository` | 구현 | 상품 이미지 Repository 구현체 |
| `ProductImageRepositoryInterface` | 인터페이스 | 상품 이미지 Repository 인터페이스 |
| `ProductInquiryRepository` | 구현 | 상품 1:1 문의 Repository 구현체 |
| `ProductInquiryRepositoryInterface` | 인터페이스 | 상품 1:1 문의 Repository 인터페이스 |
| `ProductLabelRepository` | 구현 | 상품 라벨 Repository 구현체 |
| `ProductLabelRepositoryInterface` | 인터페이스 | 상품 라벨 Repository 인터페이스 |
| `ProductNoticeTemplateRepository` | 구현 | 상품정보제공고시 템플릿 Repository 구현체 |
| `ProductNoticeTemplateRepositoryInterface` | 인터페이스 | 상품정보제공고시 템플릿 Repository 인터페이스 |
| `ProductOptionRepository` | 구현 | 상품 옵션 Repository 구현체 |
| `ProductOptionRepositoryInterface` | 인터페이스 | 상품 옵션 Repository 인터페이스 |
| `ProductRelationRepository` | 구현 | 상품 관련상품 수동 지정 Repository 구현체 |
| `ProductRelationRepositoryInterface` | 인터페이스 | 상품 관련상품 수동 지정 Repository 인터페이스 |
| `ProductRepository` | 구현 | 상품 Repository 구현체 |
| `ProductRepositoryInterface` | 인터페이스 | 상품 Repository 인터페이스 |
| `ProductReviewImageRepository` | 구현 | 상품 리뷰 이미지 Repository 구현체 |
| `ProductReviewImageRepositoryInterface` | 인터페이스 | 상품 리뷰 이미지 Repository 인터페이스 |
| `ProductReviewRepository` | 구현 | 상품 리뷰 Repository 구현체 |
| `ProductReviewRepositoryInterface` | 인터페이스 | 상품 리뷰 Repository 인터페이스 |
| `ProductWishlistRepository` | 구현 | 상품 찜 Repository 구현체 |
| `ProductWishlistRepositoryInterface` | 인터페이스 | 상품 찜 Repository 인터페이스 |
| `SaleDiscountSourceRepository` | 구현 | 판매가 할인 원천 저장소. |
| `SaleDiscountSourceRepositoryInterface` | 인터페이스 | 판매가 할인 공급자·조건 평가기가 읽는 원천 — 서비스가 모델을 직접 질의하지 않게 모은다. |
| `SearchPresetRepository` | 구현 | 검색 프리셋 Repository 구현체 |
| `SearchPresetRepositoryInterface` | 인터페이스 | 검색 프리셋 Repository 인터페이스 |
| `SequenceRepository` | 구현 | 시퀀스 Repository 구현체 |
| `SequenceRepositoryInterface` | 인터페이스 | 시퀀스 Repository 인터페이스 |
| `ShippingCarrierRepository` | 구현 | 배송사 Repository 구현체 |
| `ShippingCarrierRepositoryInterface` | 인터페이스 | 배송사 Repository 인터페이스 |
| `ShippingPolicyClaimAddressRepository` | 구현 | 배송정책 클레임 회수지 리포지토리 구현체 |
| `ShippingPolicyClaimAddressRepositoryInterface` | 인터페이스 | 배송정책 클레임 회수지 리포지토리 인터페이스 |
| `ShippingPolicyRepository` | 구현 | 배송정책 Repository 구현체 |
| `ShippingPolicyRepositoryInterface` | 인터페이스 | 배송정책 Repository 인터페이스 |
| `ShippingTypeRepository` | 구현 | 배송유형 Repository 구현체 |
| `ShippingTypeRepositoryInterface` | 인터페이스 | 배송유형 Repository 인터페이스 |
| `TempOrderRepository` | 구현 | 임시 주문 Repository 구현체 |
| `TempOrderRepositoryInterface` | 인터페이스 | 임시 주문 Repository 인터페이스 |
| `TimeSaleRepository` | 구현 | 타임세일 저장소. |
| `TimeSaleRepositoryInterface` | 인터페이스 | 타임세일 저장소. |
| `UserAddressRepository` | 구현 | 사용자 배송지 Repository 구현체 |
| `UserAddressRepositoryInterface` | 인터페이스 | 사용자 배송지 Repository 인터페이스 |
| `UserGradeRepository` | 구현 | 회원 등급 배정·이력·실적 저장소 구현. |
| `UserGradeRepositoryInterface` | 인터페이스 | 회원 등급 배정·이력·실적 저장소. |
| `UserGradeRewardRepository` | 구현 | 등급 보상 지급 기록 저장소 구현. |
| `UserGradeRewardRepositoryInterface` | 인터페이스 | 등급 보상 지급 기록 저장소 (주기 중복 방지·승급 축하 1회). |
<!-- @generated:repositories END -->

<!-- @intent START -->
Repository 는 인터페이스와 구현이 1:1 로 짝을 이루며, 서비스는 **인터페이스만 주입**받습니다
(구체 클래스 타입힌트 금지). 바인딩은 모듈 서비스 프로바이더가 담당합니다.

이 모듈에서 Repository 를 손댈 때 특히 걸리는 것 셋:

- **목록 쿼리의 컬럼 프루닝** — `paginate()` 에 컬럼 목록을 주고, 목록이 실제로 그리는 것만
  싣습니다. 상품 목록에 옵션 전체를 실으면 상품 100건 × 옵션 20건이 한 응답에 나갑니다.
- **정렬 컬럼 화이트리스트** — 요청에서 온 정렬 컬럼을 그대로 `orderBy` 에 넘기지 않습니다.
  화면의 정렬 옵션 ⊆ FormRequest 게이트 ⊆ Repository 화이트리스트 순서로 포함 관계가
  유지되어야 하며, 어긋나면 422 뒤에 직전 목록이 남아 **정렬된 것처럼 보입니다.**
- **마일리지 두 Repository 의 역할 차이** — `MileageTransactionRepository` 는 원장이고
  `MileageBalanceRepository` 는 파생 캐시입니다. 차감 가능 여부 판정은 반드시 원장
  `FOR UPDATE` 로 하고, 캐시는 같은 트랜잭션 마지막에 재계산합니다. 캐시를 근거로 차감하면
  동시 요청에서 잔액이 음수가 됩니다.

`EcommerceStatRepository` 만 성격이 다릅니다 — 대시보드용 일별 집계 테이블을 읽고 쓰며, 원본
주문에서 매번 집계하지 않기 위한 자리입니다. 집계를 채우는 것은 `aggregate-stats` 스케줄입니다. 판매 추세 그래프
(수량·순매출)가 이 표를 읽습니다. 「오늘」 상태 배지는 이 표의 상태별 수량 기록(`option_status_counts`, 옵션 수량)을
읽지 않고, 배지 링크가 여는 주문 목록과 같은 필터로 사이트 오늘의 **주문 수**를 주문 표에서 바로 셉니다
(`OrderRepository::countWithListFilters` — 목록 필터 단일 출처, 목록과 같은 주문 조회 권한 범위) — 배지 숫자 = 배지로 연 목록 건수.
행 하나는 **사이트 기본 시간대의 하루**입니다 — 모든 운영자가 같은 행을 읽으므로 보는 사람마다 경계를 달리할 수
없고, UTC 자정으로 자르면 한국 시간 새벽 주문이 전날로 묶입니다. 저장 시각(`orders.ordered_at`)은 UTC 그대로이고
집계할 때 사이트 하루를 UTC 범위로 바꿔 셉니다(`EcommerceDashboardService::siteToday()`). 주문 통계의 오늘·이번 달
수치와 상품 라벨 기간(`ProductLabelAssignment::siteToday()`) 판정도 같은 사이트 기준입니다.
관리자 주문 목록의 날짜 필터는 보는 사람의 하루가 기본이고, `date_basis=site` 를 받았을 때만(대시보드 「오늘」 배지
링크) 사이트 기본 시간대의 하루로 거릅니다(`OrderRepository` 의 목록 필터) — 배지가 센 주문이 목록에 그대로 나오게
하기 위해서입니다.

클레임 저장소(`OrderExchangeRepository` · `OrderReturnRepository` · `OrderRefundRepository` ·
`ClaimPaymentRepository`)는 `findForUpdate()` 를 갖습니다 — 신청서 전이는 그 행을 잠근 채
수행합니다. `OrderRepository::findForUpdate()` 는 클레임 수량 잠금과 부분취소 누적 컬럼 갱신이
함께 쓰는 **하나의** 잠금 메서드입니다(같은 일을 하는 메서드를 둘 두지 않습니다). 관리자 통합
목록은 유형별 테이블을 UNION 으로 합쳐 내며, 운영자가 지울 수 있는 필터 어휘(통화·결제수단)는
`hasRecorded*()` 로 실제 기록값까지 확인합니다.
<!-- @intent END -->
