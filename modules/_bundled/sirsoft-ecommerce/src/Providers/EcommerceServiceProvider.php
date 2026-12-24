<?php

namespace Modules\Sirsoft\Ecommerce\Providers;

use App\Extension\AbstractModule;
use App\Extension\BaseModuleServiceProvider;
use App\Helpers\ResponseHelper;
use App\Seo\SitemapGenerator;
use App\Support\ContentMedia\ContentMediaRegistrar;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Sirsoft\Ecommerce\Console\Commands\AggregateEcommerceStatsCommand;
use Modules\Sirsoft\Ecommerce\Console\Commands\AuditCouponApplicationsCommand;
use Modules\Sirsoft\Ecommerce\Console\Commands\AuditOrderAmountsCommand;
use Modules\Sirsoft\Ecommerce\Console\Commands\AutoConfirmPurchasesCommand;
use Modules\Sirsoft\Ecommerce\Console\Commands\CancelOrphanClaimPaymentsCommand;
use Modules\Sirsoft\Ecommerce\Console\Commands\CancelPendingPaymentOrdersCommand;
use Modules\Sirsoft\Ecommerce\Console\Commands\EarnMileageCommand;
use Modules\Sirsoft\Ecommerce\Console\Commands\EvaluateMemberGradesCommand;
use Modules\Sirsoft\Ecommerce\Console\Commands\ExpireGradeLocksCommand;
use Modules\Sirsoft\Ecommerce\Console\Commands\ExpireMileageCommand;
use Modules\Sirsoft\Ecommerce\Console\Commands\ExpirePersonalPaymentsCommand;
use Modules\Sirsoft\Ecommerce\Console\Commands\GrantGradeBenefitsCommand;
use Modules\Sirsoft\Ecommerce\Console\Commands\IssueBirthdayCouponsCommand;
use Modules\Sirsoft\Ecommerce\Console\Commands\NotifyAutoConfirmCommand;
use Modules\Sirsoft\Ecommerce\Console\Commands\NotifyExpiringCouponsCommand;
use Modules\Sirsoft\Ecommerce\Console\Commands\NotifyExpiringMileageCommand;
use Modules\Sirsoft\Ecommerce\Console\Commands\NotifyGradeDemotionCommand;
use Modules\Sirsoft\Ecommerce\Console\Commands\NotifyOverdueCollectionsCommand;
use Modules\Sirsoft\Ecommerce\Console\Commands\PlaywrightSeedClaimDetail;
use Modules\Sirsoft\Ecommerce\Console\Commands\PlaywrightSeedMemberData;
use Modules\Sirsoft\Ecommerce\Console\Commands\PlaywrightSeedMemberGradeSale;
use Modules\Sirsoft\Ecommerce\Console\Commands\PlaywrightSeedOrderRetention;
use Modules\Sirsoft\Ecommerce\Console\Commands\PlaywrightSeedSiteDayOrders;
use Modules\Sirsoft\Ecommerce\Console\Commands\ProcessSaleTransitionsCommand;
use Modules\Sirsoft\Ecommerce\Console\Commands\PruneExpiredCartsCommand;
use Modules\Sirsoft\Ecommerce\Console\Commands\PruneExpiredTempOrdersCommand;
use Modules\Sirsoft\Ecommerce\Console\Commands\PruneExportsCommand;
use Modules\Sirsoft\Ecommerce\Console\Commands\PrunePendingClaimImagesCommand;
use Modules\Sirsoft\Ecommerce\Console\Commands\PruneTempCategoryImagesCommand;
use Modules\Sirsoft\Ecommerce\Console\Commands\PruneTempProductImagesCommand;
use Modules\Sirsoft\Ecommerce\Console\Commands\ReconcileMileageBalanceCommand;
use Modules\Sirsoft\Ecommerce\Contracts\Catalog\CategoryDirectory;
use Modules\Sirsoft\Ecommerce\Contracts\Catalog\OptionStock;
use Modules\Sirsoft\Ecommerce\Contracts\Catalog\ProductDirectory;
use Modules\Sirsoft\Ecommerce\Contracts\Catalog\ProductProvisioner;
use Modules\Sirsoft\Ecommerce\Contracts\Currency\ExchangeRateGateway;
use Modules\Sirsoft\Ecommerce\Contracts\Currency\PriceFormatter;
use Modules\Sirsoft\Ecommerce\Contracts\MemberGradeDirectory;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\ClaimPaymentLookup;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\OrderAccess;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\PaymentGatewayBridge;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\PaymentLifecycle;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\PaymentLookup;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\PaymentSampleProvisioner;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\PersonalPaymentLookup;
use Modules\Sirsoft\Ecommerce\Enums\ClaimTypeEnum;
use Modules\Sirsoft\Ecommerce\Exports\ExportFormatRegistry;
use Modules\Sirsoft\Ecommerce\Exports\ExportTypeRegistry;
use Modules\Sirsoft\Ecommerce\Models\OrderCancel;
use Modules\Sirsoft\Ecommerce\Models\OrderExchange;
use Modules\Sirsoft\Ecommerce\Models\OrderRefund;
use Modules\Sirsoft\Ecommerce\Models\OrderReturn;
use Modules\Sirsoft\Ecommerce\Models\ShippingType;
use Modules\Sirsoft\Ecommerce\Repositories\BirthdayMemberRepository;
use Modules\Sirsoft\Ecommerce\Repositories\BrandRepository;
use Modules\Sirsoft\Ecommerce\Repositories\CartRepository;
use Modules\Sirsoft\Ecommerce\Repositories\CategoryImageRepository;
use Modules\Sirsoft\Ecommerce\Repositories\CategoryProductOrderRepository;
use Modules\Sirsoft\Ecommerce\Repositories\CategoryRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ClaimActivityLogRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ClaimImageRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ClaimPaymentRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ClaimReasonRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ContentMediaRepository;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\BirthdayMemberRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\BrandRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CartRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CategoryImageRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CategoryProductOrderRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CategoryRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ClaimActivityLogRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ClaimImageRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ClaimPaymentRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ClaimReasonRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ContentMediaRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CouponIssueRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CouponRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\DiscountUsageRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\EcommerceStatRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\EcommerceUserProfileRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExhibitionCategoryRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExhibitionDiscountRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExhibitionImageRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExhibitionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExhibitionSectionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExportDownloadRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExportRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExtraFeeTemplateRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\MemberGradeRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\MileageBalanceRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\MileageTransactionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OptionStockAdjustmentRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderCancelOptionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderCancelRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderCashReceiptRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderExchangeOptionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderExchangeRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderOptionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderPaymentRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderPrivacyRetentionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderRefundOptionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderRefundRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderReturnOptionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderReturnRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderShippingRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\PaymentGatewayRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\PersonalPaymentRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductAdditionalOptionValueRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductCommonInfoRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductImageRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductInquiryRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductLabelRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductNoticeTemplateRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductOptionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductRelationRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductReviewImageRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductReviewRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductWishlistRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\SaleDiscountSourceRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\SearchPresetRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\SequenceRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ShippingCarrierRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ShippingPolicyClaimAddressRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ShippingPolicyRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ShippingTypeRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\TempOrderRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\TimeSaleRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\UserAddressRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\UserGradeRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\UserGradeRewardRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\CouponIssueRepository;
use Modules\Sirsoft\Ecommerce\Repositories\CouponRepository;
use Modules\Sirsoft\Ecommerce\Repositories\DiscountUsageRepository;
use Modules\Sirsoft\Ecommerce\Repositories\EcommerceStatRepository;
use Modules\Sirsoft\Ecommerce\Repositories\EcommerceUserProfileRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ExhibitionCategoryRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ExhibitionDiscountRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ExhibitionImageRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ExhibitionRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ExhibitionSectionRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ExportDownloadRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ExportRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ExtraFeeTemplateRepository;
use Modules\Sirsoft\Ecommerce\Repositories\MemberGradeRepository;
use Modules\Sirsoft\Ecommerce\Repositories\MileageBalanceRepository;
use Modules\Sirsoft\Ecommerce\Repositories\MileageTransactionRepository;
use Modules\Sirsoft\Ecommerce\Repositories\OptionStockAdjustmentRepository;
use Modules\Sirsoft\Ecommerce\Repositories\OrderCancelOptionRepository;
use Modules\Sirsoft\Ecommerce\Repositories\OrderCancelRepository;
use Modules\Sirsoft\Ecommerce\Repositories\OrderCashReceiptRepository;
use Modules\Sirsoft\Ecommerce\Repositories\OrderExchangeOptionRepository;
use Modules\Sirsoft\Ecommerce\Repositories\OrderExchangeRepository;
use Modules\Sirsoft\Ecommerce\Repositories\OrderOptionRepository;
use Modules\Sirsoft\Ecommerce\Repositories\OrderPaymentRepository;
use Modules\Sirsoft\Ecommerce\Repositories\OrderPrivacyRetentionRepository;
use Modules\Sirsoft\Ecommerce\Repositories\OrderRefundOptionRepository;
use Modules\Sirsoft\Ecommerce\Repositories\OrderRefundRepository;
use Modules\Sirsoft\Ecommerce\Repositories\OrderRepository;
use Modules\Sirsoft\Ecommerce\Repositories\OrderReturnOptionRepository;
use Modules\Sirsoft\Ecommerce\Repositories\OrderReturnRepository;
use Modules\Sirsoft\Ecommerce\Repositories\OrderShippingRepository;
use Modules\Sirsoft\Ecommerce\Repositories\PaymentGatewayRepository;
use Modules\Sirsoft\Ecommerce\Repositories\PersonalPaymentRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ProductAdditionalOptionValueRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ProductCommonInfoRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ProductImageRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ProductInquiryRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ProductLabelRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ProductNoticeTemplateRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ProductOptionRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ProductRelationRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ProductRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ProductReviewImageRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ProductReviewRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ProductWishlistRepository;
use Modules\Sirsoft\Ecommerce\Repositories\SaleDiscountSourceRepository;
use Modules\Sirsoft\Ecommerce\Repositories\SearchPresetRepository;
use Modules\Sirsoft\Ecommerce\Repositories\SequenceRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ShippingCarrierRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ShippingPolicyClaimAddressRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ShippingPolicyRepository;
use Modules\Sirsoft\Ecommerce\Repositories\ShippingTypeRepository;
use Modules\Sirsoft\Ecommerce\Repositories\TempOrderRepository;
use Modules\Sirsoft\Ecommerce\Repositories\TimeSaleRepository;
use Modules\Sirsoft\Ecommerce\Repositories\UserAddressRepository;
use Modules\Sirsoft\Ecommerce\Repositories\UserGradeRepository;
use Modules\Sirsoft\Ecommerce\Repositories\UserGradeRewardRepository;
use Modules\Sirsoft\Ecommerce\Seo\EcommerceSitemapContributor;
use Modules\Sirsoft\Ecommerce\Services\Bridge\EcommerceCategoryDirectory;
use Modules\Sirsoft\Ecommerce\Services\Bridge\EcommerceExchangeRateGateway;
use Modules\Sirsoft\Ecommerce\Services\Bridge\EcommerceOptionStock;
use Modules\Sirsoft\Ecommerce\Services\Bridge\EcommercePaymentGatewayBridge;
use Modules\Sirsoft\Ecommerce\Services\Bridge\EcommercePaymentSampleProvisioner;
use Modules\Sirsoft\Ecommerce\Services\Bridge\EcommercePriceFormatter;
use Modules\Sirsoft\Ecommerce\Services\Bridge\EcommerceProductDirectory;
use Modules\Sirsoft\Ecommerce\Services\Bridge\EcommerceProductProvisioner;
use Modules\Sirsoft\Ecommerce\Services\CategoryImageService;
use Modules\Sirsoft\Ecommerce\Services\ClaimAttachmentService;
use Modules\Sirsoft\Ecommerce\Services\ContentMedia\EcommerceContentMediaService;
use Modules\Sirsoft\Ecommerce\Services\ContentMedia\EcommerceContentMediaStore;
use Modules\Sirsoft\Ecommerce\Services\CurrencyConversionService;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\ExhibitionImageService;
use Modules\Sirsoft\Ecommerce\Services\ExportService;
use Modules\Sirsoft\Ecommerce\Services\MemberGradeService;
use Modules\Sirsoft\Ecommerce\Services\PaymentMethodResolver;
use Modules\Sirsoft\Ecommerce\Services\ProductImageService;
use Modules\Sirsoft\Ecommerce\Services\ProductReviewImageService;
use Modules\Sirsoft\Ecommerce\Services\ProductReviewService;
use Modules\Sirsoft\Ecommerce\Services\ShippingPolicyResolver;
use Modules\Sirsoft\Ecommerce\Services\Stock\StockChangeRecorder;
use Modules\Sirsoft\Ecommerce\Support\CurrencySettingsCache;
use Modules\Sirsoft\Ecommerce\Support\PersonalPaymentReturnTicket;

/**
 * Ecommerce 모듈 서비스 프로바이더
 *
 * Repository 인터페이스와 구현체 바인딩을 담당합니다.
 */
class EcommerceServiceProvider extends BaseModuleServiceProvider
{
    /**
     * 모듈 식별자
     */
    protected string $moduleIdentifier = 'sirsoft-ecommerce';

    /**
     * StorageInterface가 필요한 서비스 목록
     *
     * @var array<int, class-string>
     */
    protected array $storageServices = [
        ProductReviewService::class,
    ];

    /**
     * 카테고리별 StorageInterface가 필요한 서비스 매핑 (클래스 ⇒ 카테고리)
     *
     * 이미지 서비스는 getStorageDiskFor('images') 가 결정한 디스크(공개 자산 디스크
     * 설정 반영)를 주입받아, put/getDisk() 행 기록이 자동으로 카테고리 디스크를 따릅니다.
     *
     * 권한 검사가 걸린 첨부는 여기에 등록하지 않습니다 (위 `$storageServices` 주석 참조).
     *
     * @var array<class-string, string>
     */
    protected array $storageCategoryServices = [
        CategoryImageService::class => 'images',
        ExhibitionImageService::class => 'images',
        ProductImageService::class => 'images',
        ProductReviewImageService::class => 'images',
        // 아래 셋은 권한 게이트 뒤 서버가 내려주는 비공개 원본이라 공개 자산 디스크(CDN)에 올리지 않는다 — 직접 URL 은
        // 서버 서빙 경로의 권한 검사를 우회한다(`storage-driver.md` "보안 전제"). 관리자가 고른 「비공개 첨부 저장소」 디스크
        // (「기본」이면 `modules`)를 따른다. 저장 경로 카테고리는 서비스가 넘기는 값(`images`·`exports`)이 그대로 정하므로
        // 기존 행의 경로는 바뀌지 않고, 기존 행은 행 disk 로 서빙·삭제한다.
        // 클레임 첨부 — 신청자 본인과 운영자만 볼 수 있다
        ClaimAttachmentService::class => AbstractModule::PRIVATE_ATTACHMENT_BINDING,
        // 내보내기 파일 — 개인정보가 담길 수 있어 권한을 다시 보는 일회용 주소로만 내보낸다
        ExportService::class => AbstractModule::PRIVATE_ATTACHMENT_BINDING,
        // 본문 미디어 — 미공개 상품이면 서명·관리자 게이트가 걸린다. 업로드·서빙·복제·정리·소유자 삭제가 모두 이 골격 서비스를 지난다
        EcommerceContentMediaService::class => AbstractModule::PRIVATE_ATTACHMENT_BINDING,
    ];

    /**
     * 모듈 캐시(CacheInterface)가 필요한 서비스 목록
     *
     * 내보내기 일회용 다운로드 토큰을 모듈 캐시 영역에 둔다 — 코어 도메인 캐시와 키가 섞이지 않는다.
     *
     * @var array<int, class-string>
     */
    protected array $cacheServices = [
        ExportService::class,
    ];

    /**
     * Repository 인터페이스와 구현체 매핑
     *
     * @var array<class-string, class-string>
     */
    protected array $repositories = [
        BirthdayMemberRepositoryInterface::class => BirthdayMemberRepository::class,
        BrandRepositoryInterface::class => BrandRepository::class,
        MemberGradeRepositoryInterface::class => MemberGradeRepository::class,
        UserGradeRepositoryInterface::class => UserGradeRepository::class,
        UserGradeRewardRepositoryInterface::class => UserGradeRewardRepository::class,
        DiscountUsageRepositoryInterface::class => DiscountUsageRepository::class,
        TimeSaleRepositoryInterface::class => TimeSaleRepository::class,
        SaleDiscountSourceRepositoryInterface::class => SaleDiscountSourceRepository::class,
        ExhibitionDiscountRepositoryInterface::class => ExhibitionDiscountRepository::class,
        CartRepositoryInterface::class => CartRepository::class,
        CategoryRepositoryInterface::class => CategoryRepository::class,
        CategoryImageRepositoryInterface::class => CategoryImageRepository::class,
        CouponIssueRepositoryInterface::class => CouponIssueRepository::class,
        CouponRepositoryInterface::class => CouponRepository::class,
        EcommerceStatRepositoryInterface::class => EcommerceStatRepository::class,
        ExtraFeeTemplateRepositoryInterface::class => ExtraFeeTemplateRepository::class,
        ClaimActivityLogRepositoryInterface::class => ClaimActivityLogRepository::class,
        ClaimImageRepositoryInterface::class => ClaimImageRepository::class,
        ClaimPaymentRepositoryInterface::class => ClaimPaymentRepository::class,
        PersonalPaymentRepositoryInterface::class => PersonalPaymentRepository::class,
        OrderCancelRepositoryInterface::class => OrderCancelRepository::class,
        OrderCancelOptionRepositoryInterface::class => OrderCancelOptionRepository::class,
        OrderCashReceiptRepositoryInterface::class => OrderCashReceiptRepository::class,
        OrderOptionRepositoryInterface::class => OrderOptionRepository::class,
        OrderPaymentRepositoryInterface::class => OrderPaymentRepository::class,
        OrderRefundRepositoryInterface::class => OrderRefundRepository::class,
        OrderRefundOptionRepositoryInterface::class => OrderRefundOptionRepository::class,
        OrderExchangeRepositoryInterface::class => OrderExchangeRepository::class,
        OrderExchangeOptionRepositoryInterface::class => OrderExchangeOptionRepository::class,
        OrderPrivacyRetentionRepositoryInterface::class => OrderPrivacyRetentionRepository::class,
        OrderRepositoryInterface::class => OrderRepository::class,
        OrderReturnRepositoryInterface::class => OrderReturnRepository::class,
        OrderReturnOptionRepositoryInterface::class => OrderReturnOptionRepository::class,
        OrderShippingRepositoryInterface::class => OrderShippingRepository::class,
        // 결제사 플러그인 계약(PaymentGatewayBridge) 구현 전용 — 조회·잠금·갱신
        PaymentGatewayRepositoryInterface::class => PaymentGatewayRepository::class,
        ProductInquiryRepositoryInterface::class => ProductInquiryRepository::class,
        ProductRepositoryInterface::class => ProductRepository::class,
        ProductImageRepositoryInterface::class => ProductImageRepository::class,
        ContentMediaRepositoryInterface::class => ContentMediaRepository::class,
        ProductCommonInfoRepositoryInterface::class => ProductCommonInfoRepository::class,
        ProductLabelRepositoryInterface::class => ProductLabelRepository::class,
        ProductNoticeTemplateRepositoryInterface::class => ProductNoticeTemplateRepository::class,
        ProductOptionRepositoryInterface::class => ProductOptionRepository::class,
        ProductAdditionalOptionValueRepositoryInterface::class => ProductAdditionalOptionValueRepository::class,
        ProductReviewRepositoryInterface::class => ProductReviewRepository::class,
        ProductReviewImageRepositoryInterface::class => ProductReviewImageRepository::class,
        ClaimReasonRepositoryInterface::class => ClaimReasonRepository::class,
        SearchPresetRepositoryInterface::class => SearchPresetRepository::class,
        SequenceRepositoryInterface::class => SequenceRepository::class,
        ShippingCarrierRepositoryInterface::class => ShippingCarrierRepository::class,
        ShippingPolicyRepositoryInterface::class => ShippingPolicyRepository::class,
        ShippingPolicyClaimAddressRepositoryInterface::class => ShippingPolicyClaimAddressRepository::class,
        ShippingTypeRepositoryInterface::class => ShippingTypeRepository::class,
        TempOrderRepositoryInterface::class => TempOrderRepository::class,
        ProductRelationRepositoryInterface::class => ProductRelationRepository::class,
        CategoryProductOrderRepositoryInterface::class => CategoryProductOrderRepository::class,
        ExhibitionRepositoryInterface::class => ExhibitionRepository::class,
        ExhibitionSectionRepositoryInterface::class => ExhibitionSectionRepository::class,
        ExhibitionCategoryRepositoryInterface::class => ExhibitionCategoryRepository::class,
        ExhibitionImageRepositoryInterface::class => ExhibitionImageRepository::class,
        ProductWishlistRepositoryInterface::class => ProductWishlistRepository::class,
        UserAddressRepositoryInterface::class => UserAddressRepository::class,
        EcommerceUserProfileRepositoryInterface::class => EcommerceUserProfileRepository::class,
        MileageTransactionRepositoryInterface::class => MileageTransactionRepository::class,
        MileageBalanceRepositoryInterface::class => MileageBalanceRepository::class,
        ExportRepositoryInterface::class => ExportRepository::class,
        ExportDownloadRepositoryInterface::class => ExportDownloadRepository::class,
        OptionStockAdjustmentRepositoryInterface::class => OptionStockAdjustmentRepository::class,
    ];

    /**
     * 등록할 Artisan 커맨드 목록
     *
     * @var array<int, class-string>
     */
    protected array $commands = [
        AggregateEcommerceStatsCommand::class,
        AuditCouponApplicationsCommand::class,
        AuditOrderAmountsCommand::class,
        CancelOrphanClaimPaymentsCommand::class,
        ExpirePersonalPaymentsCommand::class,
        CancelPendingPaymentOrdersCommand::class,
        EarnMileageCommand::class,
        ExpireMileageCommand::class,
        IssueBirthdayCouponsCommand::class,
        NotifyExpiringCouponsCommand::class,
        AutoConfirmPurchasesCommand::class,
        NotifyAutoConfirmCommand::class,
        EvaluateMemberGradesCommand::class,
        ExpireGradeLocksCommand::class,
        GrantGradeBenefitsCommand::class,
        ProcessSaleTransitionsCommand::class,
        NotifyGradeDemotionCommand::class,
        NotifyExpiringMileageCommand::class,
        NotifyOverdueCollectionsCommand::class,
        // E2E·실측 시드 — 3중 가드(CLI · G7_PLAYWRIGHT_BYPASS · APP_DEBUG)가 커맨드 안에 있다.
        PlaywrightSeedClaimDetail::class,
        PlaywrightSeedMemberData::class,
        PlaywrightSeedOrderRetention::class,
        PlaywrightSeedSiteDayOrders::class,
        PlaywrightSeedMemberGradeSale::class,
        PruneExpiredCartsCommand::class,
        PruneExpiredTempOrdersCommand::class,
        PrunePendingClaimImagesCommand::class,
        PruneTempProductImagesCommand::class,
        PruneTempCategoryImagesCommand::class,
        PruneExportsCommand::class,
        ReconcileMileageBalanceCommand::class,
    ];

    /**
     * 서비스 등록
     *
     * @return void 반환값 없음
     */
    public function register(): void
    {
        parent::register();

        // 아래 4종은 요청·큐 작업 수명 동안 1회 캐시한다(scoped). 싱글톤이면 큐 워커가 재시작될 때까지
        // 옛 값을 쓴다 — 워커는 작업마다 scoped 인스턴스만 비운다(코어 선례).

        // CurrencyConversionService (요청·작업 내 통화 설정 캐시 유지)
        $this->app->scoped(CurrencyConversionService::class);

        // ShippingPolicyResolver (요청·작업 내 기본 배송정책 조회 1회 캐시)
        $this->app->scoped(ShippingPolicyResolver::class);

        // PaymentMethodResolver (요청·작업 내 결제수단 카탈로그 조회 1회 캐시)
        $this->app->scoped(PaymentMethodResolver::class);

        // EcommerceSettingsService (공개 #116)
        // 위 3종과 달리 미등록이라 주입 지점마다 별개 인스턴스가 만들어졌고, 각자 자기 설정
        // 캐시를 들고 있었다. 공유 리졸버가 비공유 설정 서비스를 captive 로 보유하는
        // 비대칭도 함께 생긴다. 같은 요청(작업) 안에서만 공유한다 — 쓰기 메서드가 모두 자기 캐시를
        // 무효화하므로 요청 안 공유는 안전하고, 작업 경계에서는 새로 만들어 저장된 설정을 다시 읽는다.
        $this->app->scoped(EcommerceSettingsService::class);

        // 내보내기 유형·형식 레지스트리 — 확장 필터 훅을 요청(작업)당 한 번만 해석한다
        // 회원 등급 조회 — 요청(작업) 안 회원별 캐시 공유, 공개 읽기 창구(S31)도 같은 인스턴스
        $this->app->scoped(MemberGradeService::class);
        $this->app->scoped(MemberGradeDirectory::class, fn ($app) => $app->make(MemberGradeService::class));

        $this->app->scoped(ExportTypeRegistry::class);
        $this->app->scoped(ExportFormatRegistry::class);

        // 재고 변동 수집기 — 한 요청(작업) 안의 재고 쓰기를 묶어 stock.after_change 를 가장 바깥 작업 끝에 한 번 낸다.
        // 열린 작업 묶음을 들고 있으므로 요청·작업 사이에서 공유하면 안 된다(scoped).
        $this->app->scoped(StockChangeRecorder::class);

        // 다른 확장에 공개하는 계약(module.json public_api) — 구현은 내부 서비스·저장소에 위임만 한다
        $this->app->bind(ProductDirectory::class, EcommerceProductDirectory::class);
        $this->app->bind(CategoryDirectory::class, EcommerceCategoryDirectory::class);
        $this->app->bind(ExchangeRateGateway::class, EcommerceExchangeRateGateway::class);
        $this->app->bind(PriceFormatter::class, EcommercePriceFormatter::class);
        $this->app->bind(ProductProvisioner::class, EcommerceProductProvisioner::class);
        $this->app->bind(OptionStock::class, EcommerceOptionStock::class);
        $this->app->bind(PaymentSampleProvisioner::class, EcommercePaymentSampleProvisioner::class);

        // 결제사 플러그인 계약 — 전용 저장소(조회·잠금·갱신, $repositories 에 바인딩)를 거친다.
        // 묶음 하나를 singleton 으로 두고 하위 인터페이스는 같은 인스턴스를 가리킨다.
        // 구현은 상태 없는 저장소만 붙잡고 서비스는 호출 때마다 해석하므로 singleton 이어도 설정 캐시를 붙잡지 않는다.
        $this->app->singleton(PaymentGatewayBridge::class, EcommercePaymentGatewayBridge::class);
        $this->app->alias(PaymentGatewayBridge::class, PaymentLookup::class);
        $this->app->alias(PaymentGatewayBridge::class, OrderAccess::class);
        $this->app->alias(PaymentGatewayBridge::class, ClaimPaymentLookup::class);
        $this->app->alias(PaymentGatewayBridge::class, PersonalPaymentLookup::class);
        $this->app->alias(PaymentGatewayBridge::class, PaymentLifecycle::class);
    }

    /**
     * 서비스 부트스트랩
     *
     * @return void 반환값 없음
     */
    public function boot(): void
    {
        parent::boot();

        $this->registerClaimMorphMap();

        // 개인결제 복귀 표는 앱 키로 직접 암호화한다 — 코어 쿠키 암호화 미들웨어가 다시 풀다 지우지 않게 예외로 둔다.
        EncryptCookies::except(PersonalPaymentReturnTicket::COOKIE);

        // 본문 미디어 서빙 라우트를 미디어 출처 허용 패턴 원천으로 등록한다 — 없으면 상품 설명·공통 정보의 업로드 동영상·오디오가
        // 저장 정화·표시에서 지워진다. 모듈이 꺼져 라우트가 없으면 패턴 생성이 이 이름을 건너뛴다
        if (class_exists(ContentMediaRegistrar::class)) {
            ContentMediaRegistrar::register(EcommerceContentMediaStore::SERVE_ROUTE);
        }

        // 요청·큐 처리에 끼어드는 부수효과는 활성일 때만 건다
        if (! method_exists($this, 'isExtensionActive') || $this->isExtensionActive()) {
            $this->registerRateLimiters();
            $this->registerQueueJobScopeReset();
        }

        // Artisan 커맨드 등록
        if ($this->app->runningInConsole()) {
            $this->commands($this->commands);
        }

        // 요청 기기 유형(iOS) 감지 미들웨어(DetectDevice)는 코어 self-gate 방식으로 이관됨.
        // Module::getMiddleware() 가 targets=['/'](무명 User SSR 셸 URI 패턴)로 선언하고,
        // 코어 ExtensionMiddlewareGate 가 요청 시점에 실행한다. (SP Kernel 직접 조작 제거)

        // Sitemap 기여자 등록 — 생성기를 처음 해석할 때(사이트맵 생성·SEO 화면) 붙는다. 이미 해석돼 있으면 바로
        // 붙는다. 부팅마다 생성기·기여자·리포지토리를 만들지 않는다. 비활성이면 걸지 않는다.
        if (! method_exists($this, 'isExtensionActive') || $this->isExtensionActive()) {
            $this->callAfterResolving(SitemapGenerator::class, function (SitemapGenerator $generator): void {
                try {
                    // Repository 주입을 위해 컨테이너로 해석합니다.
                    $generator->registerContributor($this->app->make(EcommerceSitemapContributor::class));
                } catch (\Throwable $e) {
                    report($e);
                }
            });
        }
    }

    /**
     * 큐 작업이 시작될 때마다 요청 단위 static 캐시를 비웁니다.
     *
     * scoped 로 만들 수 없는 static 캐시(통화 설정·배송유형 코드)는 작업 시작마다 비운다 — 큐 워커는 프로세스가
     * 끝날 때까지 static 을 들고 있어, 관리자가 통화·배송유형을 바꿔도 재시작 전까지 옛 값을 쓴다.
     * sync 연결 작업은 웹 요청 안에서 돌므로 그 요청의 캐시를 비우지 않는다.
     *
     * @return void 반환값 없음
     */
    protected function registerQueueJobScopeReset(): void
    {
        Queue::before(function (JobProcessing $event) {
            if ($event->connectionName === 'sync') {
                return;
            }

            CurrencySettingsCache::clear();
            ShippingType::clearCodeCache();
        });
    }

    /**
     * 비회원 공개 경로의 이름 있는 요청 빈도 리미터를 등록합니다.
     *
     * 라우트에 `throttle:N,1` 처럼 **이름 없이** 상한을 걸면 키가 요청자(IP) 하나로 정해져,
     * 같은 IP 에서 나간 모든 이름 없는 throttle 라우트가 한 카운터를 나눠 쓴다. 비회원 클레임
     * 블록(분당 120)·첨부 업로드(분당 20)·주문 조회 인증(분당 20)이 그렇게 섞여, 미리보기를
     * 스무 번 부르면 업로드와 조회 인증까지 429 가 됐다. 리미터마다 이름을 주면 키에 이름이
     * 들어가 카운터가 갈린다.
     *
     * 429 응답은 로그인 리미터와 같은 다국어 문구(`auth.too_many_attempts`)로 낸다 — 기본 응답은
     * 영문 "Too Many Attempts." 라 화면이 그대로 노출한다.
     *
     * @return void 반환값 없음
     */
    protected function registerRateLimiters(): void
    {
        $limits = [
            // 비회원 주문 조회 인증 — 무차별 대입 방어선
            'sirsoft-ecommerce.guest-order-verify' => 20,
            // 비회원 클레임 블록 전체 — 신청·미리보기·목록·상세·수정·철회·첨부 삭제·추가결제
            'sirsoft-ecommerce.guest-claims' => 120,
            // 비회원 첨부 업로드 — 블록에서 유일한 파일 쓰기라 블록 상한 위에 좁은 상한을 겹친다
            'sirsoft-ecommerce.guest-claim-uploads' => 20,
            // 비회원 쿠폰존 목록 — 로그인 없이 부르는 공개 목록이라 IP 단위로 센다
            'sirsoft-ecommerce.public-coupons' => 60,
        ];

        foreach ($limits as $name => $perMinute) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute($perMinute)
                ->by((string) $request->ip())
                ->response($this->tooManyRequestsResponse()));
        }

        // 내보내기 — 로그인한 운영자 단위로 센다(사무실 하나가 IP 를 공유해도 서로 막지 않게).
        $userLimits = [
            'sirsoft-ecommerce.export-estimate' => 60,
            'sirsoft-ecommerce.export-request' => 5,
            // 일회용 다운로드 주소 — 토큰을 추측하는 시도를 막는다(정상 사용은 파일당 1회)
            'sirsoft-ecommerce.export-file' => 30,
        ];

        foreach ($userLimits as $name => $perMinute) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute($perMinute)
                ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
                ->response($this->tooManyRequestsResponse()));
        }

        // 장바구니 쓰기·체크아웃·비회원 주문 변경 — 한도는 모듈 설정(`rate_limits`)에서 요청 시점에 읽는다.
        // 로그인 회원은 회원 단위로, 비회원은 IP 단위로 센다 — 사내망처럼 여러 회원이 한 IP 를 쓰는 곳에서
        // 서로의 한도를 깎지 않고, 한 회원이 IP 를 바꿔 가며 한도를 늘리지 못한다.
        $bundles = [
            'sirsoft-ecommerce.cart-write' => ['cart_write', 120],
            'sirsoft-ecommerce.checkout' => ['checkout', 30],
            'sirsoft-ecommerce.guest-order-write' => ['guest_order_write', 20],
            // 회원 쓰기 — 쿠폰 받기(단건·일괄 공유)·찜·상품 문의·상품 후기
            'sirsoft-ecommerce.coupon-download' => ['coupon_download', 20],
            'sirsoft-ecommerce.wishlist-write' => ['wishlist_write', 60],
            'sirsoft-ecommerce.inquiry-write' => ['inquiry_write', 5],
            'sirsoft-ecommerce.review-write' => ['review_write', 5],
        ];

        foreach ($bundles as $name => [$configKey, $default]) {
            RateLimiter::for($name, function (Request $request) use ($configKey, $default) {
                $perMinute = (int) config("sirsoft-ecommerce.rate_limits.{$configKey}", $default);
                if ($perMinute < 1) {
                    $perMinute = $default;
                }

                // 요청 제한 미들웨어는 라우트의 선택적 인증(`optional.sanctum`)보다 먼저 돈다(프레임워크의
                // 미들웨어 우선순위). 기본 가드로 물으면 늘 비회원으로 보이므로 토큰 가드에 직접 묻는다.
                $userId = $request->user('sanctum')?->getAuthIdentifier();

                return Limit::perMinute($perMinute)
                    ->by($userId !== null ? 'user:'.$userId : 'ip:'.$request->ip())
                    ->response($this->tooManyRequestsResponse());
            });
        }
    }

    /**
     * 요청 제한 초과(429) 응답을 만드는 함수를 반환합니다 — 로그인 제한과 같은 다국어 문구로 낸다.
     *
     * @return \Closure(Request, array<string, mixed>): mixed 응답 생성 함수
     */
    private function tooManyRequestsResponse(): \Closure
    {
        return fn (Request $request, array $headers) => ResponseHelper::error(
            'auth.too_many_attempts',
            429,
            null,
            // `count` 로 「1 second」/「2 seconds」 를 고른다.
            ['seconds' => (int) ($headers['Retry-After'] ?? 60), 'count' => (int) ($headers['Retry-After'] ?? 60)]
        )->withHeaders($headers);
    }

    /**
     * 클레임 다형 관계의 morph map 을 등록합니다.
     *
     * 클레임 첨부(`ecommerce_claim_images.claimable_type`)와 추가결제
     * (`ecommerce_claim_payments.payable_type`)는 FQCN 대신 ClaimTypeEnum 값
     * (exchange/return/refund)을 저장한다. 저장값이 짧고 읽히며, 네임스페이스가
     * 바뀌어도 기존 행이 깨지지 않는다.
     *
     * enforceMorphMap 이 아니라 morphMap 을 쓴다 — 코어·타 확장이 등록하는 다형
     * 관계까지 이 목록으로 한정하면 그쪽이 조용히 깨진다.
     *
     * ## 별칭이 범용 단어다 — 충돌은 조용히 넘기지 않는다
     *
     * morph map 은 프로세스 전역 하나다. 다른 확장이 같은 별칭(`refund` 등)을 다른 모델로 먼저
     * 등록해 두었다면 나중 등록이 덮어써 **한쪽의 다형 관계가 오류 없이 엉뚱한 모델을 가리킨다.**
     * 별칭을 네임스페이스형으로 바꾸려면 저장된 모든 행(첨부·추가결제·환불 출처·활동로그)을
     * 이관해야 하는데, 1.3.0 은 미출시라 공개판 데이터에는 이 별칭이 아직 없다(1.2.x 는 이 네
     * 모델을 다형 대상으로 저장한 적이 없다). 그래서 별칭은 유지하고, 충돌하면 등록 시점에
     * 오류 로그로 드러낸다 — 어느 확장과 부딪혔는지가 로그에 남아야 운영자가 원인을 찾는다.
     *
     * @return void 반환값 없음
     */
    protected function registerClaimMorphMap(): void
    {
        $map = [
            ClaimTypeEnum::EXCHANGE->value => OrderExchange::class,
            ClaimTypeEnum::RETURN->value => OrderReturn::class,
            ClaimTypeEnum::REFUND->value => OrderRefund::class,
            // 취소 축도 등록한다(F9). 빠져 있으면 활동로그가 `loggable_type` 을 FQCN 으로
            // 저장하는데 클레임 상세의 활동로그 탭은 morph 별칭(`cancel`)으로 조회하므로,
            // 줄은 쌓이는데 화면은 **구조적으로 언제나 빈 표**가 된다.
            ClaimTypeEnum::CANCEL->value => OrderCancel::class,
        ];

        foreach ($map as $alias => $class) {
            $registered = Relation::getMorphedModel($alias);

            if ($registered !== null && $registered !== $class) {
                Log::error('[ecommerce] 클레임 morph 별칭이 다른 모델과 충돌합니다 — 나중 등록이 덮어씁니다', [
                    'alias' => $alias,
                    'registered' => $registered,
                    'ecommerce' => $class,
                ]);
            }
        }

        Relation::morphMap($map);
    }
}
