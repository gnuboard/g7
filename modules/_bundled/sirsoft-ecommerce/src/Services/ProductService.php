<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Contracts\Extension\CacheInterface;
use App\Extension\HookManager;
use App\Helpers\TimezoneHelper;
use App\Search\SearchPagePolicy;
use App\Seo\BotDetector;
use App\Support\LocalizedValue;
use App\Support\Query\BoundedCount;
use App\Support\Query\BoundedPage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Enums\ContentMediaOwnerType;
use Modules\Sirsoft\Ecommerce\Enums\ProductDisplayStatus;
use Modules\Sirsoft\Ecommerce\Enums\ProductSalesStatus;
use Modules\Sirsoft\Ecommerce\Enums\ProductTaxStatus;
use Modules\Sirsoft\Ecommerce\Enums\RelatedFillMode;
use Modules\Sirsoft\Ecommerce\Enums\RelatedProductOrder;
use Modules\Sirsoft\Ecommerce\Enums\SequenceType;
use Modules\Sirsoft\Ecommerce\Enums\StockChangeReason;
use Modules\Sirsoft\Ecommerce\Exceptions\OptionHasOrderHistoryException;
use Modules\Sirsoft\Ecommerce\Exceptions\ProductHasOrderHistoryException;
use Modules\Sirsoft\Ecommerce\Exceptions\ProductPriceRelationException;
use Modules\Sirsoft\Ecommerce\Exceptions\ProductStockRequiresOptionEditException;
use Modules\Sirsoft\Ecommerce\Exceptions\StockMismatchException;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductAdditionalOption;
use Modules\Sirsoft\Ecommerce\Models\ProductLabel;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CategoryProductOrderRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CouponRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExhibitionSectionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderOptionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductAdditionalOptionValueRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductCommonInfoRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductLabelRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductOptionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductRelationRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductWishlistRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\TimeSaleRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\Concerns\PurifiesHtml;
use Modules\Sirsoft\Ecommerce\Services\Stock\StockChangeRecorder;
use Modules\Sirsoft\Ecommerce\Support\VatCalculator;
use Modules\Sirsoft\Ecommerce\Traits\ReappliesPermissionScope;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * 상품 서비스
 */
class ProductService
{
    use PurifiesHtml;
    use ReappliesPermissionScope;

    /**
     * 검색 정렬 이름 → [실제 컬럼, 방향] 선언
     *
     * 코어({@see SearchPagePolicy})가 이 선언을 읽어 커서 적용 여부를 판정한다.
     * 여기에 없는 정렬 이름(관련도순 등)은 커서로 처리하지 않고 offset 을 유지한다.
     */
    public const SEARCH_SORT_MAP = [
        'latest' => ['created_at', 'desc'],
        'oldest' => ['created_at', 'asc'],
        'price_asc' => ['selling_price', 'asc'],
        'price_desc' => ['selling_price', 'desc'],
        'views' => ['view_count', 'desc'],
    ];

    /**
     * 커서(키셋) 경계로 쓸 수 있는 실제 컬럼 선언
     *
     * 판매가는 넣지 않는다 — 커서 문자열에 경계 상품의 판매가가 그대로 들어가 전화 문의 상품의 가격이 드러난다.
     * 가격순 검색은 offset 으로 응답하고 총 건수 상한이 깊은 페이지를 막는다.
     */
    public const SEARCH_CURSOR_COLUMNS = ['created_at'];

    /** 같은 방문자의 상품 조회를 한 번으로 세는 시간(초) — 기획전 조회수와 같다 */
    private const VIEW_DEDUPE_SECONDS = 86400;

    /**
     * 관련 상품 ID 캐시 태그 — 순서·만료 설정을 바꾸면 이 태그로 한꺼번에 비운다.
     *
     * @var string
     */
    public const RELATED_CACHE_TAG = 'sirsoft-ecommerce.related_products';

    /**
     * 상품 하나에 직접 지정할 수 있는 관련상품 수 상한 — 화면 자리는 8칸, 공개 개수 상한은 50.
     *
     * @var int
     */
    public const MANUAL_RELATION_LIMIT = 20;

    /**
     * 직전 저장에서 「서로 연결」 상대 줄을 만들지 못한 상품 ID (상한 초과)
     *
     * @var array<int, int>
     */
    protected array $lastMutualRelationSkipped = [];

    /**
     * 시스템 기본통화 코드 조회
     *
     * @return string 통화 코드 (기본값: KRW)
     */
    protected function getCurrencyCode(): string
    {
        return g7_module_settings('sirsoft-ecommerce', 'language_currency')['default_currency'] ?? 'KRW';
    }

    /**
     * 상품 서비스가 사용하는 저장소·하위 서비스를 주입받습니다.
     *
     * @param  ProductRepositoryInterface  $repository  상품 저장소
     * @param  ProductImageService  $productImageService  상품 이미지 파일 관리 서비스
     * @param  SequenceService  $sequenceService  상품 코드 채번 서비스
     * @param  OrderOptionRepositoryInterface  $orderOptionRepository  주문 옵션 저장소 (옵션 삭제 시 주문 이력 확인용)
     * @param  ProductLabelRepositoryInterface  $productLabelRepository  상품 라벨 저장소
     * @param  ProductAdditionalOptionValueRepositoryInterface  $additionalOptionValueRepository  추가옵션 선택지 저장소
     * @param  ProductInquiryService  $inquiryService  상품 문의 서비스
     * @param  CartService|null  $cartService  장바구니 서비스 (상품·옵션 삭제 시 담긴 행 정리, null 이면 늦게 해석)
     * @param  ProductWishlistRepositoryInterface|null  $wishlistRepository  찜 저장소 (null 이면 늦게 해석)
     * @param  CouponRepositoryInterface|null  $couponRepository  쿠폰 저장소 (적용 상품 연결 정리, null 이면 늦게 해석)
     * @param  ProductReviewService|null  $reviewService  리뷰 서비스 (리뷰·이미지 파일 정리, null 이면 늦게 해석)
     */
    public function __construct(
        protected ProductRepositoryInterface $repository,
        protected ProductImageService $productImageService,
        protected SequenceService $sequenceService,
        protected OrderOptionRepositoryInterface $orderOptionRepository,
        protected ProductLabelRepositoryInterface $productLabelRepository,
        protected ProductAdditionalOptionValueRepositoryInterface $additionalOptionValueRepository,
        protected ProductInquiryService $inquiryService,
        protected ?CartService $cartService = null,
        protected ?ProductWishlistRepositoryInterface $wishlistRepository = null,
        protected ?CouponRepositoryInterface $couponRepository = null,
        protected ?ProductReviewService $reviewService = null,
    ) {}

    /**
     * 장바구니 서비스를 늦게 해석합니다. (기존 7인수 생성 호출부 호환)
     *
     * @return CartService 장바구니 서비스
     */
    private function carts(): CartService
    {
        return $this->cartService ??= app(CartService::class);
    }

    /**
     * 찜 저장소를 늦게 해석합니다. (기존 7인수 생성 호출부 호환)
     *
     * @return ProductWishlistRepositoryInterface 찜 저장소
     */
    private function wishlists(): ProductWishlistRepositoryInterface
    {
        return $this->wishlistRepository ??= app(ProductWishlistRepositoryInterface::class);
    }

    /**
     * 쿠폰 저장소를 늦게 해석합니다. (기존 7인수 생성 호출부 호환)
     *
     * @return CouponRepositoryInterface 쿠폰 저장소
     */
    private function coupons(): CouponRepositoryInterface
    {
        return $this->couponRepository ??= app(CouponRepositoryInterface::class);
    }

    /**
     * 리뷰 서비스를 늦게 해석합니다. (기존 7인수 생성 호출부 호환)
     *
     * @return ProductReviewService 리뷰 서비스
     */
    private function reviews(): ProductReviewService
    {
        return $this->reviewService ??= app(ProductReviewService::class);
    }

    /**
     * 관리자 상품 목록을 페이지네이션으로 조회합니다 (filter_list_params 훅 적용).
     *
     * @param  array<string, mixed>  $filters  필터/정렬 조건 (per_page 포함)
     * @return LengthAwarePaginator 페이지네이션된 상품 목록
     */
    public function getList(array $filters): LengthAwarePaginator
    {
        // 필터 데이터 가공 훅
        $filters = HookManager::applyFilters('sirsoft-ecommerce.product.filter_list_params', $filters);

        $perPage = (int) ($filters['per_page'] ?? 20);

        return $this->repository->getListWithFilters($filters, $perPage);
    }

    /**
     * 여러 상품의 옵션을 상품 ID 로 묶어 한 번에 조회합니다 (비활성 옵션 포함).
     *
     * 상품 목록에서 펼친 행들의 옵션을 채우기 위한 배치 조회입니다. 상품 수와 무관하게
     * 쿼리 2개(허용 ID 확정 + 옵션 조회)로 끝납니다.
     *
     * @param  array<int, int|string>  $productIds  조회할 상품 ID 목록
     * @return array{product_ids: array<int, int>, options: \Illuminate\Support\Collection|array<int, mixed>}
     *                                                                                                        스코프를 통과한 상품 ID 와 상품 ID 로 그룹핑된 옵션
     */
    public function getOptionsByProductIds(array $productIds): array
    {
        return $this->repository->getOptionsGroupedByProductIds($productIds);
    }

    /**
     * 사용자(공개) 페이지용 상품 목록을 페이지네이션으로 조회합니다.
     *
     * before/after_public_list 훅과 filter_public_list_params 훅을 발화합니다.
     *
     * @param  array<string, mixed>  $filters  필터 조건 (category_id, search, sort, min_price, max_price, brand_id)
     * @param  int  $perPage  페이지당 개수
     * @return LengthAwarePaginator 페이지네이션된 공개 상품 목록
     */
    public function getPublicList(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        HookManager::doAction('sirsoft-ecommerce.product.before_public_list', $filters);

        $filters = HookManager::applyFilters('sirsoft-ecommerce.product.filter_public_list_params', $filters);

        $result = $this->repository->getPublicList($filters, $perPage);

        HookManager::doAction('sirsoft-ecommerce.product.after_public_list', $result);

        return $result;
    }

    /**
     * 라벨 하나와 그 라벨이 붙은 상품을 함께 조회합니다 (「라벨 상품 진열」 블록).
     *
     * 라벨을 비웠거나 꺼졌거나 없으면 `label` 이 null 이고 상품이 비어 있다 — 「상품 0개」와 「라벨이 정해지지 않음」을 가른다.
     *
     * @param  string|null  $slug  라벨 주소 이름
     * @param  string  $sort  정렬 (공개 목록과 같은 값)
     * @param  int  $limit  최대 개수
     * @return array{label: ProductLabel|null, products: Collection<int, Product>} 라벨과 상품
     */
    public function getLabelProducts(?string $slug, string $sort, int $limit): array
    {
        HookManager::doAction('sirsoft-ecommerce.product.before_label_list', $slug, $sort, $limit);

        $label = filled($slug) ? $this->productLabelRepository->findActiveBySlug($slug) : null;
        $result = [
            'label' => $label,
            'products' => $label ? $this->repository->getLabelProducts((string) $label->slug, $sort, $limit) : new Collection,
        ];

        $result = HookManager::applyFilters('sirsoft-ecommerce.product.filter_label_list_result', $result, $slug);

        HookManager::doAction('sirsoft-ecommerce.product.after_label_list', $result);

        return $result;
    }

    /**
     * 최근 30일 판매량 기준 인기 상품 컬렉션을 조회합니다.
     *
     * before/after_popular_list 훅과 filter_popular_list_result 훅을 발화합니다.
     *
     * @param  int  $limit  조회 개수
     * @return Collection<int, Product> 인기 상품 컬렉션
     */
    public function getPopularProducts(int $limit = 10): Collection
    {
        HookManager::doAction('sirsoft-ecommerce.product.before_popular_list');

        $products = $this->repository->getPopularProducts($limit);

        $products = HookManager::applyFilters('sirsoft-ecommerce.product.filter_popular_list_result', $products);

        HookManager::doAction('sirsoft-ecommerce.product.after_popular_list', $products);

        return $products;
    }

    /**
     * 관련 상품(상품 상세 「이 상품은 어떠세요?」)을 조회합니다.
     *
     * 관리자가 상품 수정 화면에서 직접 고른 관련상품을 먼저 싣고, 환경설정 `product_display.related_fill_mode`
     * 가 「직접 고른 것만」이 아니면(또는 고른 상품이 없으면) 남은 칸을 자동 산정으로 채운다.
     * 자동 산정은 대표 분류 → 그 상위 분류 → … 단계로 채우고, 단계 안 순서는 환경설정 `product_display.related_order`
     * (기본 무작위)를 따른다. 고른 ID 는 `product_display.related_cache_hours`(기본 24시간, 0 이면 캐시 안 함) 동안
     * 코어 캐시 드라이버에 둔다 — 무작위여도 그 사이에는 같은 목록이다. 상품 정보는 캐시하지 않고 매번 읽으므로
     * 그 사이 숨기거나 판매중지한 상품은 빠지고 가격·재고는 지금 값이다.
     *
     * @param  Product  $product  기준 상품
     * @param  int  $limit  최대 개수
     * @return Collection<int, Product> 관련 상품 컬렉션
     */
    public function getRelatedProducts(Product $product, int $limit = 8): Collection
    {
        $order = RelatedProductOrder::fromSetting(g7_module_settings('sirsoft-ecommerce', 'product_display.related_order', RelatedProductOrder::RANDOM->value));
        $hours = max(0, (int) g7_module_settings('sirsoft-ecommerce', 'product_display.related_cache_hours', 24));
        $fillMode = RelatedFillMode::fromSetting(g7_module_settings('sirsoft-ecommerce', 'product_display.related_fill_mode', RelatedFillMode::MANUAL_THEN_AUTO->value));

        HookManager::doAction('sirsoft-ecommerce.product.before_related_list', $product);

        // 1) 관리자가 직접 고른 관련상품(목록 대상만, 진열 순서) — 매번 읽으므로 지정·판매상태 변경이 바로 반영된다
        $manualIds = array_slice($this->relations()->listableRelatedIds((int) $product->id), 0, max(0, $limit));

        // 2) 「직접 고른 것만」이고 고른 상품이 있으면 거기서 끝. 고른 상품이 없으면 자동으로 채운다(자리가 비지 않게)
        if ($fillMode === RelatedFillMode::MANUAL_ONLY && $manualIds !== []) {
            $ids = $manualIds;
        } else {
            // 3) 남은 칸을 자동 산정으로 채운다 — 캐시 키에 수동 지정 목록을 넣어 지정이 바뀌면 키가 바뀐다.
            // 자동 산정은 보는 사람 등급이 볼 수 있는 상품만 고르므로(「숨기기」 등급 전용 상품, S28) 등급 집합도 키에 넣는다
            $remaining = $limit - count($manualIds);
            $resolve = fn () => $remaining > 0
                ? $this->repository->getRelatedProductIds($product, $order, $remaining, $manualIds)
                : [];
            $autoIds = $hours > 0
                ? app(CacheInterface::class)->remember(
                    sprintf(
                        'related_products.%d.%s.%d.%s.%s',
                        $product->id,
                        $order->value,
                        $limit,
                        md5(implode(',', $manualIds)),
                        app(MemberGradeService::class)->viewerScopeKey(auth()->id() !== null ? (int) auth()->id() : null)
                    ),
                    $resolve,
                    $hours * 3600,
                    [self::RELATED_CACHE_TAG]
                )
                : $resolve();

            $ids = [...$manualIds, ...array_values(array_diff(array_map('intval', (array) $autoIds), $manualIds))];
        }

        $products = $this->repository->findByIds($ids);

        // 결과 훅은 캐시(상품 번호 목록)를 읽은 뒤에 돈다 — 확장이 바꾼 결과는 캐시에 굳지 않는다
        $products = HookManager::applyFilters('sirsoft-ecommerce.product.filter_related_list_result', $products, $product);

        HookManager::doAction('sirsoft-ecommerce.product.after_related_list', $products, $product);

        return $products;
    }

    /**
     * 최신 등록순으로 신상품 컬렉션을 조회합니다.
     *
     * before/after_new_list 훅과 filter_new_list_result 훅을 발화합니다.
     *
     * @param  int  $limit  조회 개수
     * @return Collection<int, Product> 신상품 컬렉션
     */
    public function getNewProducts(int $limit = 10): Collection
    {
        HookManager::doAction('sirsoft-ecommerce.product.before_new_list');

        $products = $this->repository->getNewProducts($limit);

        $products = HookManager::applyFilters('sirsoft-ecommerce.product.filter_new_list_result', $products);

        HookManager::doAction('sirsoft-ecommerce.product.after_new_list', $products);

        return $products;
    }

    /**
     * ID 배열로 상품 컬렉션을 조회합니다 ('최근 본 상품' 등에 사용).
     *
     * @param  array<int, int>  $ids  조회할 상품 ID 배열
     * @return Collection<int, Product> 상품 컬렉션 (빈 입력 시 빈 컬렉션)
     */
    public function getProductsByIds(array $ids): Collection
    {
        if (empty($ids)) {
            return new Collection;
        }

        return $this->repository->findByIds($ids);
    }

    /**
     * 최근 본 상품 컬렉션을 조회합니다.
     *
     * before/after_recent_list 훅과 filter_recent_list_result 훅을 발화합니다.
     *
     * @param  array<int, int>  $ids  최근 본 상품 ID 배열 (본 순서)
     * @return Collection<int, Product> 상품 컬렉션 (빈 입력 시 빈 컬렉션)
     */
    public function getRecentProducts(array $ids): Collection
    {
        HookManager::doAction('sirsoft-ecommerce.product.before_recent_list', $ids);

        $products = $this->getProductsByIds($ids);

        $products = HookManager::applyFilters('sirsoft-ecommerce.product.filter_recent_list_result', $products, $ids);

        HookManager::doAction('sirsoft-ecommerce.product.after_recent_list', $products, $ids);

        return $products;
    }

    /**
     * 공개 상품 목록에 보는 사람 기준 값(찜 여부)과 카드 단추용 집계(활성 옵션 수·추가옵션 유무)를 붙입니다.
     *
     * 응답당 정해진 수의 쿼리만 쓴다 — 활성 옵션 수 1회, 추가옵션 유무 1회, 로그인 회원이면 찜 1회.
     * 비회원은 찜 표를 조회하지 않는다. 결과 필터 훅이 모델 컬렉션이 아닌 것으로 바꿔 끼웠으면 건너뛴다.
     * 결과 필터 훅 **뒤**에 불러야 확장이 바꾼 결과에도 값이 붙는다.
     *
     * @param  mixed  $products  상품 컬렉션 또는 페이지네이터
     * @return void 반환값 없음
     */
    public function attachPublicListViewerContext(mixed $products): void
    {
        $collection = $products instanceof AbstractPaginator ? $products->getCollection() : $products;

        if (! $collection instanceof Collection || $collection->isEmpty()) {
            return;
        }

        $collection->loadCount(['activeOptions as options_count']);
        $collection->loadExists(['additionalOptions as has_additional_options']);

        if (Auth::id() !== null) {
            $collection->load('currentUserWishlist');
        }

        $this->attachPriceQuotes($collection);
    }

    /**
     * 공개 응답용 판매가 할인 견적·등급 제한을 붙입니다.
     *
     * 등급 가격은 로그인 회원에게만 싣는다(S29) — 비회원·검색봇은 비회원 가격만.
     *
     * @param  Collection  $products  상품 컬렉션
     * @param  bool  $withVariants  결제수단별·수량별 금액도 싣는다 (상품 상세)
     * @return void 반환값 없음
     */
    public function attachPriceQuotes(\Illuminate\Support\Collection $products, bool $withVariants = false): void
    {
        app(PriceQuoteService::class)->attach($products, Auth::id() !== null ? (int) Auth::id() : null, $withVariants);
    }

    /**
     * 상품 상세에 곧 시작할 타임세일을 붙입니다 — `upcoming_time_sale` {id, starts_at, starts_at_display, notify_enabled, subscribed}.
     *
     * 진행 중인 세일이 있어도 다음 예정 세일은 따로 보인다(알림 신청은 예정 세일에만 된다). 없으면 null.
     * 진행 중인 한정 수량 세일의 수량 상태 `time_sale_quota` {time_sale_id, quota, remaining, sold_out}(없으면 null)도 붙인다 —
     * 다 팔리면 세일가가 빠지고 「세일 수량이 모두 팔렸어요」를 보인다(V9).
     *
     * @param  Product  $product  상품
     * @return void
     */
    public function attachUpcomingTimeSale(Product $product): void
    {
        $product->setAttribute('time_sale_quota', app(TimeSaleService::class)->quotaStatusFor([(int) $product->id])[(int) $product->id] ?? null);
        $repo = app(TimeSaleRepositoryInterface::class);
        $sale = $repo->findUpcomingForProduct((int) $product->id, now());
        if ($sale === null) {
            $product->setAttribute('upcoming_time_sale', null);

            return;
        }
        $userId = Auth::id();
        $product->setAttribute('upcoming_time_sale', [
            'id' => (int) $sale->id,
            'name' => $sale->getLocalizedName(),
            'starts_at' => $sale->starts_at?->toIso8601String(),
            'starts_at_display' => TimezoneHelper::toSiteDateTimeString($sale->starts_at),
            'notify_enabled' => (bool) $sale->notify_enabled,
            'subscribed' => $userId !== null && in_array((int) $sale->id, $repo->subscribedSaleIds((int) $userId, [(int) $sale->id]), true),
        ]);
    }

    /**
     * 상품 통계 조회
     *
     * @return array 상품 통계 데이터
     */
    public function getStatistics(): array
    {
        return $this->repository->getStatistics();
    }

    /**
     * 상품 상세를 옵션과 함께 조회합니다 (after_read 훅 발화).
     *
     * @param  int  $id  상품 ID
     * @param  bool  $includeInactive  비활성 옵션 포함 여부 (관리자 화면에서만 true)
     * @return Product|null 상품 모델 또는 부재 시 null
     */
    public function getDetail(int $id, bool $includeInactive = false): ?Product
    {
        $product = $this->repository->findWithOptions($id, $includeInactive);

        if ($product) {
            HookManager::doAction('sirsoft-ecommerce.product.after_read', $product);
        }

        return $product;
    }

    /**
     * 상품을 생성합니다 (트랜잭션 + 카테고리/옵션/이미지/라벨 동기화 + before/after_create 훅).
     *
     * description XSS sanitize, currency_code 자동 설정, 생성자 ID 기록을 포함합니다.
     *
     * @param  array<string, mixed>  $data  상품 fillable + 관계 데이터 (options/category_ids/images/label_assignments 등)
     * @return Product 생성된 상품 모델
     */
    public function create(array $data): Product
    {
        // 생성 전 훅
        HookManager::doAction('sirsoft-ecommerce.product.before_create', $data);

        // 데이터 가공 훅
        $data = HookManager::applyFilters('sirsoft-ecommerce.product.filter_create_data', $data);

        // XSS 방어: HTML 설명 정화(본문 미디어 서명 주소 정리 포함 — sanitizeDescription)
        $data = $this->sanitizeDescription($data);

        // SEO 동기화 플래그 적용 (서버 SSoT — ON 이면 name/description 으로 meta_* 채움)
        $data = $this->applySeoSync($data);

        // 「기본값 따라가기」면 저장 번호를 지금의 기본 공통정보로 맞춘다 (고객 화면은 늘 그때의 기본값을 읽는다)
        $data = $this->applyDefaultCommonInfo($data);

        // 통화 코드 자동 설정
        $data['currency_code'] = $this->getCurrencyCode();

        // 생성자 정보 추가
        $data['created_by'] = Auth::id();
        $data['updated_by'] = Auth::id();

        $product = DB::transaction(function () use ($data) {
            $productData = collect($data)->except([
                'options', 'category_ids', 'images', 'label_assignments',
                'notice_items', 'additional_options', 'image_temp_key', 'related_products',
            ])->toArray();
            $product = $this->repository->create($productData);

            // 카테고리 동기화
            if (! empty($data['category_ids']) && is_array($data['category_ids'])) {
                $this->syncCategories($product, $data['category_ids'], $data['primary_category_id'] ?? null);
            }

            // 옵션 생성
            if (! empty($data['options']) && is_array($data['options'])) {
                $this->createOptions($product, $data['options']);
            }

            // 이미지 생성
            if (! empty($data['images']) && is_array($data['images'])) {
                $this->createImages($product, $data['images']);
            }

            // 임시 이미지 연결 (신규 등록 시 FileUploader로 업로드된 이미지)
            if (! empty($data['image_temp_key'])) {
                $this->productImageService->linkTempImages(
                    $data['image_temp_key'],
                    $product->id,
                    $product->product_code
                );
            }

            // 라벨 할당
            if (! empty($data['label_assignments']) && is_array($data['label_assignments'])) {
                $this->syncLabels($product, $data['label_assignments']);
            }

            // 추가옵션 생성
            if (! empty($data['additional_options']) && is_array($data['additional_options'])) {
                $this->createAdditionalOptions($product, $data['additional_options']);
            }

            // 상품정보제공고시 동기화 (템플릿은 UI용, 저장하지 않음)
            $this->syncNotice($product, $data['notice_items'] ?? null);

            // 관련상품 직접 지정 — 키가 없으면 건드리지 않는다
            $this->syncManualRelations($product, $data['related_products'] ?? null);

            $product = $product->load(['activeOptions', 'categories', 'images', 'additionalOptions']);

            // 상품 설명이 참조한 본문 미디어만 잇는다 — 문서당 최대 개수를 넘으면 422 로 저장 전체를 되돌린다
            $this->syncDescriptionMedia($product, $data);

            // 훅: before_create_commit — 트랜잭션 안·상품 ID 확정·마지막 저장 뒤. 확장이 같은 트랜잭션에서 자기 데이터를
            // 저장하는 자리다(sync 리스너만, 예외는 저장 전체를 되돌린다, 파일은 StorageTransaction).
            HookManager::doAction('sirsoft-ecommerce.product.before_create_commit', $product, $data);

            return $product;
        });

        // 생성 후 훅
        HookManager::doAction('sirsoft-ecommerce.product.after_create', $product);

        return $product;
    }

    /**
     * 상품을 수정합니다 (트랜잭션 + 카테고리/옵션/이미지/라벨 재동기화 + before/after_update 훅).
     *
     * 변경 감지를 위한 toArray 스냅샷을 캡처하여 활동 로그용 후속 처리에 활용합니다.
     *
     * @param  Product  $product  수정 대상 상품 모델
     * @param  array<string, mixed>  $data  수정할 fillable + 관계 데이터
     * @return Product 갱신된 상품 모델
     */
    public function update(Product $product, array $data): Product
    {
        $this->assertWithinScope($product, 'sirsoft-ecommerce.products.update');

        // 수정 전 훅
        HookManager::doAction('sirsoft-ecommerce.product.before_update', $product, $data);

        // 스냅샷 캡처 (활동 로그 변경 감지용)
        $snapshot = $product->toArray();

        // 관련상품 직접 지정을 보낸 수정이면 수정 전 요약을 함께 남긴다 — 활동 로그 리스너가 바뀐 내용을 기록한다
        if (array_key_exists('related_products', $data)) {
            $snapshot['related_products'] = $this->relations()->logSummaryForProduct((int) $product->id);
        }

        // 데이터 가공 훅
        $data = HookManager::applyFilters('sirsoft-ecommerce.product.filter_update_data', $data, $product);

        // XSS 방어: HTML 설명 정화 — 요청에 모드가 없으면 저장된 모드로 판정
        $data = $this->sanitizeDescription($data, (string) ($product->description_mode ?? 'text'));

        // SEO 동기화 플래그 적용 (서버 SSoT — 필드 미전송 시 기존 상품값으로 폴백)
        $data = $this->applySeoSync($data, $product);

        // 「기본값 따라가기」면 저장 번호를 지금의 기본 공통정보로 맞춘다 (고객 화면은 늘 그때의 기본값을 읽는다)
        $data = $this->applyDefaultCommonInfo($data);

        // 수정자 정보 추가
        $data['updated_by'] = Auth::id();

        $product = DB::transaction(function () use ($product, $data, $snapshot) {
            $productData = collect($data)->except([
                'options', 'category_ids', 'images', 'label_assignments',
                'notice_items', 'additional_options', 'related_products',
            ])->toArray();
            $product = $this->repository->update($product, $productData);

            // 카테고리 동기화
            if (isset($data['category_ids']) && is_array($data['category_ids'])) {
                $this->syncCategories($product, $data['category_ids'], $data['primary_category_id'] ?? null);
            }

            // 옵션 동기화
            if (isset($data['options']) && is_array($data['options'])) {
                $this->syncOptions($product, $data['options']);
            }

            // 이미지 동기화
            if (isset($data['images']) && is_array($data['images'])) {
                $this->syncImages($product, $data['images'], $data['thumbnail_hash'] ?? null);
            }

            // 라벨 동기화
            if (array_key_exists('label_assignments', $data)) {
                $this->syncLabels($product, $data['label_assignments'] ?? []);
            }

            // 추가옵션 동기화
            if (array_key_exists('additional_options', $data)) {
                $this->syncAdditionalOptions($product, $data['additional_options'] ?? []);
            }

            // 상품정보제공고시 동기화 (템플릿은 UI용, 저장하지 않음)
            if (array_key_exists('notice_items', $data)) {
                $this->syncNotice($product, $data['notice_items'] ?? null);
            }

            // 관련상품 직접 지정 — 키가 없으면 건드리지 않는다
            if (array_key_exists('related_products', $data)) {
                $this->syncManualRelations($product, $data['related_products'] ?? []);
            }

            $product = $product->load(['activeOptions', 'categories', 'images', 'additionalOptions']);

            // 본문 미디어 동기화 — 설명을 보낸 수정만
            if (array_key_exists('description', $data)) {
                $this->syncDescriptionMedia($product, $data);
            }

            // 훅: before_update_commit — 트랜잭션 안·마지막 저장 뒤 (생성의 before_create_commit 과 같은 규약)
            HookManager::doAction('sirsoft-ecommerce.product.before_update_commit', $product, $data, $snapshot);

            return $product;
        });

        // 수정 후 훅 (스냅샷 전달)
        HookManager::doAction('sirsoft-ecommerce.product.after_update', $product, $snapshot);

        return $product;
    }

    /**
     * 상품 삭제 가능 여부를 확인합니다.
     *
     * 주문 이력이 있는 상품은 삭제할 수 없습니다.
     *
     * @param  Product  $product  확인할 상품
     * @return array{canDelete: bool, reason: string|null, relatedData: array} 삭제 가능 여부·불가 사유·연관 데이터 건수
     */
    public function checkCanDelete(Product $product): array
    {
        $ordersCount = $this->orderOptionRepository->countByProductId($product->id);

        return [
            'canDelete' => $ordersCount === 0,
            'reason' => $ordersCount > 0
                ? trans_choice('sirsoft-ecommerce::messages.products.has_order_history', $ordersCount)
                : null,
            'relatedData' => [
                'orders' => $ordersCount,
                'images' => $product->images()->count(),
                'options' => $product->options()->count(),
                'additionalOptions' => $product->additionalOptions()->count(),
                'labelAssignments' => $product->labelAssignments()->count(),
                'manualRelations' => $this->relations()->countForProduct((int) $product->id),
                'exhibitions' => app(ExhibitionSectionRepositoryInterface::class)->countExhibitionsByProductId((int) $product->id),
            ],
        ];
    }

    /**
     * 상품을 삭제합니다.
     *
     * 그누보드7 규정에 따라 DB CASCADE에 의존하지 않고 어플리케이션에서 명시적으로 삭제합니다.
     * 이는 삭제 순서 제어, 훅 실행, 로깅, 파일 삭제 등을 보장하기 위함입니다.
     *
     * @param  Product  $product  삭제할 상품
     * @return bool 삭제 성공 여부
     *
     * @throws \Exception 삭제 실패 시
     */
    public function delete(Product $product): bool
    {
        $this->assertWithinScope($product, 'sirsoft-ecommerce.products.delete');

        // 도메인 가드: 주문 이력이 있는 상품은 삭제 불가 (컨트롤러 우회·bulk 경로 방어)
        // DB FK restrictOnDelete 가 거부하기 전에 사유가 명확한 예외로 차단한다.
        $ordersCount = $this->orderOptionRepository->countByProductId($product->id);
        if ($ordersCount > 0) {
            throw new ProductHasOrderHistoryException($ordersCount);
        }

        // 삭제 전 훅
        HookManager::doAction('sirsoft-ecommerce.product.before_delete', $product);

        // 상품 문의 스레드 정리 — 트랜잭션 진입 전 실행 (게시판 훅이 자체 트랜잭션과
        // after_delete Action 훅을 내부에서 발행하므로 바깥 트랜잭션에 묶지 않는다).
        // 종전에는 피벗이 FK 캐스케이드로만 소멸해 질문·답변 Post 가 공개 상태로 잔존했다.
        $this->inquiryService->deleteInquiriesForProduct($product->id);

        return DB::transaction(function () use ($product) {
            // 1. 이미지 파일 물리적 삭제 (Storage)
            $this->deleteProductImageFiles($product);

            // 2. 이미지 레코드 삭제
            $product->images()->delete();

            // 2-1. 이 상품을 담은 장바구니 행 삭제 (소유자 무관, 장바구니 선택 삭제 훅 발화) — 옵션보다 먼저
            $this->carts()->purgeForProduct($product->id);

            // 2-2. 찜 삭제
            $this->wishlists()->deleteByProductId($product->id);

            // 2-3. 쿠폰 적용·제외 상품 목록에서 이 상품 연결 삭제
            $this->coupons()->detachProductFromAll($product->id);

            // 2-4. 리뷰 삭제 — 이미지 행·파일 포함, 파일은 커밋 뒤 (주문 이력이 있으면 위 가드가 막으므로 이관 후기만 대상)
            $this->reviews()->purgeForProduct($product->id);

            // 3. 옵션 삭제 — 삭제 전에 읽은 재고만큼 admin_delete 줄을 남긴다(공개 #174)
            $recorder = app(StockChangeRecorder::class);
            $recorder->capture(StockChangeReason::ADMIN_DELETE, null, function () use ($product, $recorder) {
                $deletedOptions = app(ProductOptionRepositoryInterface::class)->getByProductId((int) $product->id);
                $product->options()->delete();
                foreach ($deletedOptions as $deleted) {
                    $recorder->recordSet((int) $deleted->id, (int) $deleted->product_id, $deleted->sku, -1 * (int) $deleted->stock_quantity, 0, StockChangeReason::ADMIN_DELETE);
                }
            });

            // 4. 추가 옵션 삭제 (선택지 → 그룹 순서로 명시적 삭제)
            $this->additionalOptionValueRepository->deleteByAdditionalOptionIds(
                $product->additionalOptions()->pluck('id')->all()
            );
            $product->additionalOptions()->delete();

            // 4-1. 관련상품 직접 지정 줄 삭제 — 이 상품이 기준이거나 관련상품인 줄 모두(양방향)
            $this->relations()->deleteByProductId((int) $product->id);

            // 4-2. 분류 안 상품 수동 순서 줄 삭제
            app(CategoryProductOrderRepositoryInterface::class)->deleteByProductId((int) $product->id);

            // 4-3. 기획전 상품 묶음에서 이 상품 연결 삭제
            app(ExhibitionSectionRepositoryInterface::class)->deleteProductLinksByProductId((int) $product->id);

            // 4-4. 타임세일 상품 연결 삭제 (세일 본체는 남는다)
            app(TimeSaleRepositoryInterface::class)->deleteProductLinksByProductId((int) $product->id);

            // 5. 라벨 할당 삭제
            $product->labelAssignments()->delete();

            // 6. 공지사항 삭제
            $product->notice()->delete();

            // 7. 카테고리 연결 해제 (중간 테이블)
            $product->categories()->detach();

            // 7-1. 상품 설명 본문 미디어 영구 삭제 — 본문에서 빠져 소프트 삭제된 것 포함, 파일은 커밋 뒤
            app(ContentMediaPurger::class)->purgeForOwner(ContentMediaOwnerType::Product, $product->id);

            // 8. 상품 레코드 완전 삭제 (SoftDeletes 무시)
            // 모든 연관 데이터가 완전 삭제되었으므로 상품도 완전 삭제합니다.
            $result = $this->repository->forceDelete($product);

            // 삭제 후 훅
            HookManager::doAction('sirsoft-ecommerce.product.after_delete', $product);

            return $result;
        });
    }

    /**
     * 관련상품 직접 지정 저장소를 해석합니다.
     *
     * @return ProductRelationRepositoryInterface 관련상품 지정 저장소
     */
    protected function relations(): ProductRelationRepositoryInterface
    {
        return app(ProductRelationRepositoryInterface::class);
    }

    /**
     * 관리자가 직접 고른 관련상품을 저장합니다.
     *
     * 이 상품의 줄을 보낸 순서로 전부 갈아 끼운다. 「서로 연결」을 체크한 줄은 상대 상품의 끝에도 이 상품을 붙이고
     * (이미 있으면 그대로), 이번 저장으로 빠졌거나 체크가 풀린 상대 줄 중 「서로 연결」로 붙은 것만 지운다.
     * 상대 상품이 이미 상한(20개)이면 상대 줄은 만들지 않고 건너뛴다. `$rows` 가 null 이면 아무것도 하지 않는다.
     *
     * @param  Product  $product  기준 상품
     * @param  array<int, array{product_id: int|string, is_mutual?: bool|int|string}>|null  $rows  보낸 관련상품 줄 (배열 순서가 진열 순서)
     * @return array<int, int> 상한 때문에 상대 줄을 만들지 못한 상품 ID
     */
    protected function syncManualRelations(Product $product, ?array $rows): array
    {
        if ($rows === null) {
            return [];
        }

        $productId = (int) $product->id;
        $repository = $this->relations();

        $previous = $repository->getForProduct($productId)
            ->mapWithKeys(fn ($row) => [(int) $row->related_product_id => (bool) $row->is_mutual])
            ->all();

        $next = [];
        foreach ($rows as $row) {
            $relatedId = (int) ($row['product_id'] ?? 0);
            if ($relatedId <= 0 || $relatedId === $productId || isset($next[$relatedId])) {
                continue;
            }
            $next[$relatedId] = filter_var($row['is_mutual'] ?? false, FILTER_VALIDATE_BOOLEAN);
        }

        $repository->replaceForProduct($productId, array_map(
            fn (int $id, bool $mutual) => ['product_id' => $id, 'is_mutual' => $mutual],
            array_keys($next),
            array_values($next),
        ));

        // 상대 줄 붙이기 — 체크한 줄마다 (상대 → 이 상품) 줄이 없으면 상대 목록 끝에 넣는다
        $skipped = [];
        foreach ($next as $relatedId => $mutual) {
            if (! $mutual || $repository->findPair($relatedId, $productId) !== null) {
                continue;
            }
            if ($repository->countForProduct($relatedId) >= self::MANUAL_RELATION_LIMIT) {
                $skipped[] = $relatedId;

                continue;
            }
            $repository->appendForProduct($relatedId, $productId, true);
        }

        // 상대 줄 지우기 — 빠졌거나 체크가 풀린 줄의 상대 줄 중 「서로 연결」로 붙은 것만
        foreach ($previous as $relatedId => $wasMutual) {
            if (($next[$relatedId] ?? false) === true) {
                continue;
            }
            $repository->deleteMutualPair($relatedId, $productId);
        }

        $this->lastMutualRelationSkipped = $skipped;

        return $skipped;
    }

    /**
     * 관리자가 직접 고른 관련상품 줄을 상품에 실어 둡니다 (관리자 상세 응답용).
     *
     * @param  Product  $product  상품
     * @return Product 관련상품 줄 관계(manualRelations)가 채워진 상품
     */
    public function loadManualRelations(Product $product): Product
    {
        return $product->setRelation('manualRelations', $this->relations()->getForProduct((int) $product->id));
    }

    /**
     * 직전 저장에서 상한(20개) 때문에 「서로 연결」 상대 줄을 만들지 못한 상품 ID 를 반환합니다.
     *
     * 컨트롤러가 저장 응답의 안내 문구를 만들 때 읽는다.
     *
     * @return array<int, int> 상대 상품 ID
     */
    public function lastMutualRelationSkipped(): array
    {
        return $this->lastMutualRelationSkipped;
    }

    /**
     * 상품 이미지 파일을 Storage에서 물리적으로 삭제합니다.
     *
     * ProductImageService에 위임하여 상품 이미지 폴더 전체를 삭제합니다.
     *
     * @param  Product  $product  상품
     * @return void 반환값 없음
     */
    private function deleteProductImageFiles(Product $product): void
    {
        $this->productImageService->deleteByProductId($product->id);
    }

    /**
     * 다수 상품의 단일 상태 필드를 일괄 변경합니다 (활동 로그용 스냅샷 캡처 포함).
     *
     * before/after_bulk_update 훅을 발화하여 활동 로그 리스너가 변경 감지를 수행할 수 있게 합니다.
     *
     * @param  array<int, int>  $ids  대상 상품 ID 배열
     * @param  string  $field  변경할 상태 필드명 (sales_status/display_status/tax_status 등)
     * @param  string  $value  새 값
     * @return array{updated_count: int, requested_count: int} 갱신/요청 건수
     */
    public function bulkUpdateStatus(array $ids, string $field, string $value): array
    {
        $this->assertAllWithinScope($this->repository->findByIdsKeyed($ids), 'sirsoft-ecommerce.products.update');

        // 스냅샷 캡처 (활동 로그 변경 감지용)
        $snapshots = $this->repository->getSnapshotsByIds($ids);

        // 일괄 수정 전 훅
        HookManager::doAction('sirsoft-ecommerce.product.before_bulk_update', $ids, [
            'field' => $field,
            'value' => $value,
        ]);

        $updatedCount = $this->repository->bulkUpdateStatus($ids, $field, $value);

        // 일괄 수정 후 훅 (스냅샷 전달)
        HookManager::doAction('sirsoft-ecommerce.product.after_bulk_update', $ids, $updatedCount, $snapshots);

        return [
            'updated_count' => $updatedCount,
            'requested_count' => count($ids),
        ];
    }

    /**
     * 다수 상품의 가격을 일괄 변경합니다 (활동 로그용 스냅샷 캡처 포함).
     *
     * before/after_bulk_price_update 훅을 발화합니다.
     *
     * @param  array<int, int>  $ids  대상 상품 ID 배열
     * @param  string  $method  변경 방식 ('set' | 'increase' | 'decrease')
     * @param  float  $value  변경 값 (단위 의존, 소수 통화 대응)
     * @param  string  $unit  변경 단위 ('amount' | 'percent')
     * @return array{updated_count: int, requested_count: int} 갱신/요청 건수
     */
    public function bulkUpdatePrice(array $ids, string $method, float $value, string $unit): array
    {
        $this->assertAllWithinScope($this->repository->findByIdsKeyed($ids), 'sirsoft-ecommerce.products.update');

        // 스냅샷 캡처 (활동 로그 변경 감지용)
        $snapshots = $this->repository->getSnapshotsByIds($ids);

        HookManager::doAction('sirsoft-ecommerce.product.before_bulk_price_update', $ids, [
            'method' => $method,
            'value' => $value,
            'unit' => $unit,
        ]);

        $updatedCount = $this->repository->bulkUpdatePrice($ids, $method, $value, $unit);

        // 스냅샷 전달
        HookManager::doAction('sirsoft-ecommerce.product.after_bulk_price_update', $ids, $updatedCount, $snapshots);

        return [
            'updated_count' => $updatedCount,
            'requested_count' => count($ids),
        ];
    }

    /**
     * 다수 상품에 라벨을 일괄로 붙이거나 뗍니다.
     *
     * before/after_bulk_label_update 훅을 발화합니다. 상품 저장의 라벨 처리(전부 지우고 다시 만들기)와 달리 고르지
     * 않은 라벨은 건드리지 않습니다. 이미 붙은 라벨은 이번 기간으로 덮어씁니다.
     *
     * @param  array{ids: array<int, int>, action: string, label_ids: array<int, int>, start_date?: string|null, end_date?: string|null}  $data  요청 데이터
     * @return array{attached: int, updated: int, detached: int, requested_count: int} 붙임·기간 변경·뗀 쌍의 수와 요청 상품 수
     */
    public function bulkUpdateLabels(array $data): array
    {
        $ids = array_values(array_unique(array_map('intval', $data['ids'])));
        $labelIds = array_values(array_unique(array_map('intval', $data['label_ids'])));
        $action = $data['action'];

        $this->assertAllWithinScope($this->repository->findByIdsKeyed($ids), 'sirsoft-ecommerce.products.update');

        HookManager::doAction('sirsoft-ecommerce.product.before_bulk_label_update', $ids, $action, $labelIds, $data);

        $counts = DB::transaction(fn () => $action === 'detach'
            ? ['detached' => $this->productLabelRepository->detachFromProducts($ids, $labelIds)]
            : $this->productLabelRepository->attachToProducts($ids, $labelIds, $data['start_date'] ?? null, $data['end_date'] ?? null));

        $result = [...['attached' => 0, 'updated' => 0, 'detached' => 0], ...$counts, 'requested_count' => count($ids)];

        HookManager::doAction('sirsoft-ecommerce.product.after_bulk_label_update', $ids, $action, $labelIds, $result);

        return $result;
    }

    /**
     * 다수 상품의 재고를 일괄 변경합니다 (활동 로그용 스냅샷 캡처 포함).
     *
     * before/after_bulk_stock_update 훅을 발화합니다.
     *
     * 상품 재고는 활성 옵션 재고의 합이다(1.4.2). 그래서 상품 재고 칸만 바꾸지 않는다:
     *  - 활성 옵션이 1개인 상품 → 그 옵션 재고를 바꾸고 상품 합을 다시 센다(admin_bulk 재고 변동 줄)
     *  - 옵션 행이 없는 상품 → 종전처럼 상품 재고 칸을 바꾼다(합계를 셀 옵션이 없다)
     *  - 활성 옵션이 2개 이상이거나 옵션은 있는데 활성 옵션이 없는 상품 → 어느 옵션을 바꿀지 정할 수 없으므로
     *    하나도 바꾸지 않고 그 상품들을 모아 `ProductStockRequiresOptionEditException`(422)으로 거부한다
     *
     * @param  array<int, int>  $ids  대상 상품 ID 배열
     * @param  string  $method  변경 방식 ('set' | 'increase' | 'decrease')
     * @param  int  $value  변경 수량
     * @return array{updated_count: int, requested_count: int} 갱신/요청 건수
     *
     * @throws ProductStockRequiresOptionEditException 옵션 재고로 바꿔야 하는 상품이 있을 때
     */
    public function bulkUpdateStock(array $ids, string $method, int $value): array
    {
        $products = $this->repository->findByIdsKeyed($ids);
        $this->assertAllWithinScope($products, 'sirsoft-ecommerce.products.update');

        // 상품별 처리 방식 판정 — 거부 대상이 하나라도 있으면 아무것도 바꾸지 않는다
        $optionRepository = app(ProductOptionRepositoryInterface::class);
        $singleOption = [];
        $columnOnly = [];
        $rejected = [];
        foreach ($ids as $id) {
            $product = $products->get($id);
            if (! $product) {
                continue;
            }
            $productOptions = $optionRepository->getByProductId((int) $id);
            $active = $productOptions->where('is_active', true)->values();
            if ($productOptions->isEmpty()) {
                $columnOnly[] = (int) $id;
            } elseif ($active->count() === 1) {
                $singleOption[(int) $id] = $active->first();
            } else {
                $rejected[] = ['id' => (int) $id, 'name' => (string) $product->getLocalizedName()];
            }
        }

        if ($rejected !== []) {
            throw new ProductStockRequiresOptionEditException($rejected);
        }

        // 스냅샷 캡처 (활동 로그 변경 감지용)
        $snapshots = $this->repository->getSnapshotsByIds($ids);

        HookManager::doAction('sirsoft-ecommerce.product.before_bulk_stock_update', $ids, [
            'method' => $method,
            'value' => $value,
        ]);

        $updatedCount = DB::transaction(function () use ($columnOnly, $singleOption, $method, $value, $optionRepository) {
            $count = $columnOnly !== [] ? $this->repository->bulkUpdateStock($columnOnly, $method, $value) : 0;

            $recorder = app(StockChangeRecorder::class);
            $recorder->capture(StockChangeReason::ADMIN_BULK, null, function () use ($singleOption, $method, $value, $optionRepository, $recorder, &$count) {
                foreach ($singleOption as $productId => $option) {
                    $locked = $optionRepository->findWithLock((int) $option->id);
                    if (! $locked) {
                        continue;
                    }
                    $before = (int) $locked->stock_quantity;
                    $after = match ($method) {
                        'increase' => max(0, $before + $value),
                        'decrease' => max(0, $before - $value),
                        'set' => max(0, $value),
                        default => $before,
                    };
                    $optionRepository->update((int) $locked->id, ['stock_quantity' => $after]);
                    $this->repository->syncStockFromOptions((int) $productId);
                    $count++;
                    $recorder->recordSet((int) $locked->id, (int) $productId, $locked->sku, $after - $before, $after, StockChangeReason::ADMIN_BULK);
                }
            });

            return $count;
        });

        // 스냅샷 전달
        HookManager::doAction('sirsoft-ecommerce.product.after_bulk_stock_update', $ids, $updatedCount, $snapshots);

        return [
            'updated_count' => $updatedCount,
            'requested_count' => count($ids),
        ];
    }

    /**
     * 상품 통합 일괄 업데이트 (일괄 변경 + 개별 인라인 수정 동시 처리)
     *
     * 일괄 변경 조건이 설정된 필드는 우선 적용되며, 나머지는 개별 수정이 적용됩니다.
     * 옵션 처리는 ProductOptionService에 위임합니다.
     *
     * @param  array  $data  업데이트 데이터 (ids, bulk_changes, items, option_bulk_changes, option_items)
     * @return array 업데이트 결과 (products_updated, options_updated)
     */
    public function bulkUpdate(array $data): array
    {
        $this->assertAllWithinScope($this->repository->findByIdsKeyed($data['ids'] ?? []), 'sirsoft-ecommerce.products.update');

        // 스냅샷 캡처 (활동 로그 변경 감지용)
        $ids = $data['ids'] ?? [];
        $snapshots = $this->repository->getSnapshotsByIds($ids);

        // 1. before 훅 실행
        HookManager::doAction('sirsoft-ecommerce.product.before_bulk_update', $data);

        // 2. filter 훅으로 데이터 변형 허용
        $data = HookManager::applyFilters('sirsoft-ecommerce.product.filter_bulk_update_data', $data);

        $productsUpdated = 0;
        $optionsUpdated = 0;

        $result = DB::transaction(function () use ($data, &$productsUpdated, &$optionsUpdated) {
            $ids = $data['ids'] ?? [];
            $bulkChanges = $data['bulk_changes'] ?? [];
            $items = $data['items'] ?? [];
            $optionBulkChanges = $data['option_bulk_changes'] ?? [];
            $optionItems = $data['option_items'] ?? [];

            // 3. 상품 일괄 변경 처리 (bulk_changes)
            if (! empty($bulkChanges)) {
                $validBulkChanges = array_filter($bulkChanges, fn ($v) => $v !== null);
                if (! empty($validBulkChanges)) {
                    $this->repository->bulkUpdateFields($ids, $validBulkChanges);
                    $productsUpdated = count($ids);
                }
            }

            // 4. 상품 개별 인라인 수정 처리 (bulk_changes 필드 제외)
            if (! empty($items)) {
                foreach ($items as $item) {
                    $productId = $item['id'] ?? null;
                    if (! $productId || ! in_array($productId, $ids)) {
                        continue;
                    }

                    $updateData = $this->filterBulkFields($item, $bulkChanges);
                    if (! empty($updateData)) {
                        $product = $this->repository->find($productId);
                        if ($product) {
                            $this->assertPriceRelation($product, $updateData);
                            $updateData['updated_by'] = Auth::id();
                            $this->repository->update($product, $updateData);
                            $productsUpdated++;
                        }
                    }
                }
            }

            // 5. 옵션 처리 (ProductOptionService에 위임)
            if (! empty($optionBulkChanges) || ! empty($optionItems)) {
                $optionService = app(ProductOptionService::class);
                $optionResult = $optionService->bulkUpdate([
                    'product_ids' => $ids,
                    'bulk_changes' => $optionBulkChanges,
                    'items' => $optionItems,
                ]);
                $optionsUpdated = $optionResult['options_updated'] ?? 0;
            }

            return [
                'products_updated' => $productsUpdated,
                'options_updated' => $optionsUpdated,
            ];
        });

        // 6. after 훅 실행 (스냅샷 전달)
        HookManager::doAction('sirsoft-ecommerce.product.after_bulk_update', $result, $data, $snapshots);

        return $result;
    }

    /**
     * 상품과 그 옵션의 활동 로그를 합쳐 조회합니다.
     *
     * @param  Product  $product  대상 상품
     * @param  array  $filters  조회 필터 (per_page, sort_order)
     * @return LengthAwarePaginator 활동 로그 페이지네이터
     */
    public function getActivityLogs(Product $product, array $filters = []): LengthAwarePaginator
    {
        return $this->repository->getActivityLogsForProduct($product, $filters);
    }

    /**
     * 실제로 적용될 가격 조합이 판매가 ≤ 정가를 지키는지 확인합니다.
     *
     * 일괄 수정은 정가/판매가 중 한쪽만 보내는 부분 전송이 흔해 FormRequest 는 두 값이 모두
     * 전송된 경우에만 비교합니다. 한쪽만 온 경우 나머지 한쪽은 DB 에 남아 있던 값이 그대로
     * 적용되므로, 단일 필드 전송으로 판매가를 정가 위로 올리는 우회로가 열립니다.
     * 저장 직전에 DB 기존값과 합쳐 확정된 조합으로 다시 판정합니다.
     *
     * @param  Product  $product  대상 상품 (DB 기존값)
     * @param  array  $updateData  적용될 수정 데이터
     * @return void 반환값 없음
     *
     * @throws ProductPriceRelationException 판매가가 정가를 초과하는 경우
     */
    protected function assertPriceRelation(Product $product, array $updateData): void
    {
        $incoming = static fn (string $key) => array_key_exists($key, $updateData)
            && $updateData[$key] !== null
            && $updateData[$key] !== '';

        if (! $incoming('list_price') && ! $incoming('selling_price')) {
            return;
        }

        $listPrice = $incoming('list_price')
            ? (float) $updateData['list_price']
            : (float) $product->list_price;

        $sellingPrice = $incoming('selling_price')
            ? (float) $updateData['selling_price']
            : (float) $product->selling_price;

        if ($sellingPrice > $listPrice) {
            throw new ProductPriceRelationException((int) $product->id);
        }
    }

    /**
     * bulk_changes에 설정된 필드를 제외한 데이터 반환
     *
     * @param  array  $item  개별 수정 데이터
     * @param  array  $bulkChanges  일괄 변경 조건
     * @return array bulk_changes 필드가 제외된 데이터
     */
    private function filterBulkFields(array $item, array $bulkChanges): array
    {
        $filtered = $item;
        unset($filtered['id']);

        // bulk_changes에 null이 아닌 값으로 설정된 필드 제외
        foreach ($bulkChanges as $field => $value) {
            if ($value !== null) {
                unset($filtered[$field]);
            }
        }

        return $filtered;
    }

    /**
     * 재고 일치 검증
     *
     * @param  Product  $product  상품 모델
     * @return void 반환값 없음
     *
     * @throws StockMismatchException
     */
    public function validateStockConsistency(Product $product): void
    {
        if (! $product->isStockConsistent()) {
            throw new StockMismatchException(
                $product->id,
                $product->stock_quantity,
                $product->calculateOptionStockSum()
            );
        }
    }

    /**
     * 옵션 생성
     *
     * @param  Product  $product  상품 모델
     * @param  array  $options  옵션 데이터 배열
     * @return void 반환값 없음
     */
    protected function createOptions(Product $product, array $options): void
    {
        $recorder = app(StockChangeRecorder::class);

        // 등록한 옵션의 첫 재고를 admin_create 줄로 남긴다 — 상품 재고 동기화 뒤 stock.after_change 한 번(공개 #174)
        $recorder->capture(StockChangeReason::ADMIN_CREATE, null, function () use ($product, $options, $recorder) {
            $currencyCode = $this->getCurrencyCode();

            foreach ($options as $index => $optionData) {
                $optionData['product_id'] = $product->id;
                $optionData['sort_order'] = $optionData['sort_order'] ?? $index;
                $optionData['option_name'] = $optionData['option_name']
                    ?? $this->generateMultilingualOptionName($optionData['option_values'] ?? []);
                $optionData['currency_code'] = $currencyCode;

                $option = $product->options()->create($optionData);
                $recorder->recordSet((int) $option->id, (int) $product->id, $option->sku, (int) $option->stock_quantity, (int) $option->stock_quantity, StockChangeReason::ADMIN_CREATE);
            }

            // 옵션 재고 합계로 상품 재고 업데이트
            $this->syncProductStock($product);
        });
    }

    /**
     * 옵션 동기화
     *
     * @param  Product  $product  상품 모델
     * @param  array  $options  옵션 데이터 배열
     * @return void 반환값 없음
     */
    protected function syncOptions(Product $product, array $options): void
    {
        // 편집에서 바뀐 옵션 재고를 줄로 남긴다 — 수정은 admin_edit(저장 전 값 대비), 새 옵션은 admin_create,
        // 지운 옵션은 admin_delete(삭제 전에 읽은 재고만큼 감소). 상품 재고 동기화 뒤 stock.after_change 한 번(공개 #174)
        app(StockChangeRecorder::class)->capture(StockChangeReason::ADMIN_EDIT, null, fn () => $this->syncOptionsWithStockLines($product, $options));
    }

    /**
     * 옵션을 동기화하며 재고 변동 줄을 남깁니다.
     *
     * @param  Product  $product  상품 모델
     * @param  array  $options  옵션 데이터 배열
     * @return void 반환값 없음
     */
    protected function syncOptionsWithStockLines(Product $product, array $options): void
    {
        $recorder = app(StockChangeRecorder::class);
        $existingIds = $product->options()->pluck('id')->toArray();
        $newIds = [];
        $currencyCode = $this->getCurrencyCode();
        $createdCount = 0;
        $updatedCount = 0;

        foreach ($options as $index => $optionData) {
            if (! empty($optionData['id'])) {
                // 기존 옵션 수정
                $option = $product->options()->find($optionData['id']);
                if ($option) {
                    // 변동량은 저장 **전에** 읽은 값 대비다
                    $stockBefore = (int) $option->stock_quantity;
                    $option->update($optionData);
                    $newIds[] = $option->id;
                    $updatedCount++;
                    $recorder->recordSet((int) $option->id, (int) $product->id, $option->sku, (int) $option->stock_quantity - $stockBefore, (int) $option->stock_quantity, StockChangeReason::ADMIN_EDIT);
                }
            } else {
                // 새 옵션 생성
                $optionData['product_id'] = $product->id;
                $optionData['sort_order'] = $optionData['sort_order'] ?? $index;
                $optionData['option_name'] = $optionData['option_name']
                    ?? $this->generateMultilingualOptionName($optionData['option_values'] ?? []);
                $optionData['currency_code'] = $currencyCode;
                $option = $product->options()->create($optionData);
                $newIds[] = $option->id;
                $createdCount++;
                $recorder->recordSet((int) $option->id, (int) $product->id, $option->sku, (int) $option->stock_quantity, (int) $option->stock_quantity, StockChangeReason::ADMIN_CREATE);
            }
        }

        // 삭제된 옵션 제거
        $deleteIds = array_diff($existingIds, $newIds);
        $deletedCount = 0;
        if (! empty($deleteIds)) {
            // 주문 이력이 있는 옵션은 삭제 불가
            $this->validateOptionsDeletion($deleteIds);
            $deletedCount = count($deleteIds);
            // 사라질 옵션을 담은 장바구니 행을 먼저 명시적으로 지운다 (DB CASCADE 비의존, 장바구니 선택 삭제 훅 발화)
            $this->carts()->purgeForProductOptions(array_values($deleteIds));
            // 삭제 전에 재고를 읽어 두어야 사라지는 재고를 줄로 남길 수 있다
            $deletedOptions = app(ProductOptionRepositoryInterface::class)->findByIds(array_values($deleteIds));
            $product->options()->whereIn('id', $deleteIds)->delete();
            foreach ($deletedOptions as $deleted) {
                $recorder->recordSet((int) $deleted->id, (int) $deleted->product_id, $deleted->sku, -1 * (int) $deleted->stock_quantity, 0, StockChangeReason::ADMIN_DELETE);
            }
        }

        // 옵션 재고 합계로 상품 재고 업데이트
        $this->syncProductStock($product);

        // 기본 옵션 판매가를 상품 판매가로 동기화 (프론트 우회 시 안전망)
        $this->syncProductSellingPriceFromDefaultOption($product);

        // 옵션 동기화 완료 훅 호출 (option_groups 동기화용)
        HookManager::doAction(
            'sirsoft-ecommerce.product.after_options_sync',
            $product,
            $createdCount,
            $updatedCount,
            $deletedCount
        );
    }

    /**
     * 상품 재고를 옵션 재고 합계로 동기화
     *
     * @param  Product  $product  상품 모델
     * @return void 반환값 없음
     */
    protected function syncProductStock(Product $product): void
    {
        // 옵션 없는 상품도 기본 옵션 한 개가 재고를 갖는다 — 옵션 행이 있으면 같은 식(활성 옵션 재고 합)으로 맞춘다
        if ($product->has_options || $product->options()->exists()) {
            $stockSum = (int) $product->options()->where('is_active', true)->sum('stock_quantity');
            $product->update(['stock_quantity' => $stockSum]);
        }
    }

    /**
     * 상품 판매가를 기본 옵션 판매가로 동기화 (프론트 우회 시 안전망)
     *
     * 기본 옵션은 정의상 상품 판매가 = 기본 옵션 판매가이므로,
     * 옵션 보유 상품에서 기본 옵션이 존재하면 상품 selling_price 를 일치시킵니다.
     *
     * @param  Product  $product  상품 모델
     * @return void 반환값 없음
     */
    protected function syncProductSellingPriceFromDefaultOption(Product $product): void
    {
        if (! $product->has_options) {
            return;
        }

        $defaultOption = $product->options()->where('is_default', true)->first();

        if ($defaultOption === null) {
            return;
        }

        if ((float) $product->selling_price !== (float) $defaultOption->selling_price) {
            $product->update(['selling_price' => $defaultOption->selling_price]);
        }
    }

    /**
     * 옵션 데이터를 기반으로 option_groups 재생성
     *
     * 옵션의 option_values에서 그룹명과 값 목록을 추출하여 option_groups 형식으로 변환합니다.
     * 옵션 삭제/수정/추가 후 option_groups와 실제 옵션 간 동기화에 사용됩니다.
     *
     * @param  Product  $product  상품 모델
     * @return void 반환값 없음
     */
    public function rebuildOptionGroups(Product $product): void
    {
        $options = $product->options()->where('is_active', true)->get();

        if ($options->isEmpty()) {
            $product->update(['option_groups' => []]);

            return;
        }

        // 옵션 값에서 그룹 추출
        $groupedValues = [];

        foreach ($options as $option) {
            $optionValues = $option->option_values ?? [];

            // option_values가 배열 형식인지 확인 (다국어 대응 시 배열 형식)
            if ($this->isOptionValuesArrayFormat($optionValues)) {
                // 배열 형식: [{"key": "색상", "value": "빨강"}, ...]
                foreach ($optionValues as $item) {
                    $key = $item['key'] ?? null;
                    $value = $item['value'] ?? null;

                    if ($key !== null && $value !== null) {
                        $normalizedKey = $this->normalizeOptionKey($key);
                        if (! isset($groupedValues[$normalizedKey])) {
                            $groupedValues[$normalizedKey] = [
                                'name' => $key,
                                'values' => [],
                            ];
                        }

                        $normalizedValue = $this->normalizeOptionValue($value);
                        $existingNormalized = array_map([$this, 'normalizeOptionValue'], $groupedValues[$normalizedKey]['values']);
                        if (! in_array($normalizedValue, $existingNormalized)) {
                            $groupedValues[$normalizedKey]['values'][] = $value;
                        }
                    }
                }
            } else {
                // 객체 형식: {"색상": "빨강", "사이즈": "M"}
                foreach ($optionValues as $key => $value) {
                    if (! isset($groupedValues[$key])) {
                        $groupedValues[$key] = [
                            'name' => $key,
                            'values' => [],
                        ];
                    }

                    if (! in_array($value, $groupedValues[$key]['values'])) {
                        $groupedValues[$key]['values'][] = $value;
                    }
                }
            }
        }

        // option_groups 형식으로 변환
        $optionGroups = array_values($groupedValues);

        $product->update(['option_groups' => $optionGroups]);
    }

    /**
     * option_values가 배열 형식인지 확인
     *
     * @param  mixed  $optionValues  옵션 값
     * @return bool 옵션 값이 비어 있지 않은 배열 형식이면 true
     */
    protected function isOptionValuesArrayFormat($optionValues): bool
    {
        if (! is_array($optionValues) || empty($optionValues)) {
            return false;
        }

        $firstItem = reset($optionValues);

        return is_array($firstItem) && (isset($firstItem['key']) || isset($firstItem['value']));
    }

    /**
     * option_values에서 다국어 옵션명 생성
     *
     * 새 배열 형식: [{"key": {"ko": "색상"}, "value": {"ko": "빨강"}}] → {"ko": "빨강/M", "en": "Red/M"}
     * 레거시 형식: {"색상": "빨강"} → {"ko": "빨강/M"} (ko만)
     *
     * @param  array  $optionValues  옵션 값 배열
     * @return array 다국어 옵션명
     */
    protected function generateMultilingualOptionName(array $optionValues): array
    {
        if (empty($optionValues)) {
            return [];
        }

        // 배열 형식 확인 (다국어 대응)
        if ($this->isOptionValuesArrayFormat($optionValues)) {
            // 새 형식: [{"key": {"ko": "색상"}, "value": {"ko": "빨강"}}, ...]
            $locales = config('app.supported_locales', ['ko', 'en']);
            $result = [];

            foreach ($locales as $locale) {
                $parts = [];
                foreach ($optionValues as $item) {
                    $value = $item['value'] ?? [];
                    $localizedValue = is_array($value) ? (LocalizedValue::pick($value, $locale, anyAsLast: false) ?? '') : $value;
                    if ($localizedValue !== '') {
                        $parts[] = $localizedValue;
                    }
                }
                $result[$locale] = implode('/', $parts);
            }

            return $result;
        }

        // 레거시 형식: {"색상": "빨강"} → {"ko": "빨강/M"} (ko로만)
        return ['ko' => implode('/', array_values($optionValues))];
    }

    /**
     * 다국어 객체 또는 문자열을 정규화된 키로 변환
     *
     * @param  mixed  $key  키 (문자열 또는 다국어 객체)
     * @return string 정규화된 옵션 키 (다국어 객체면 ko 값 우선)
     */
    protected function normalizeOptionKey($key): string
    {
        if (is_array($key)) {
            return $key['ko'] ?? reset($key) ?? '';
        }

        return (string) $key;
    }

    /**
     * 다국어 객체 또는 문자열을 정규화된 값으로 변환
     *
     * @param  mixed  $value  값 (문자열 또는 다국어 객체)
     * @return string 정규화된 옵션 값 (다국어 객체면 ko 값 우선)
     */
    protected function normalizeOptionValue($value): string
    {
        if (is_array($value)) {
            return $value['ko'] ?? reset($value) ?? '';
        }

        return (string) $value;
    }

    /**
     * 추가옵션 생성
     *
     * @param  Product  $product  상품 모델
     * @param  array  $additionalOptions  추가옵션 데이터 배열
     * @return void 반환값 없음
     */
    protected function createAdditionalOptions(Product $product, array $additionalOptions): void
    {
        foreach ($additionalOptions as $index => $optionData) {
            $group = $product->additionalOptions()->create([
                'name' => $optionData['name'],
                'is_required' => $optionData['is_required'] ?? false,
                'sort_order' => $optionData['sort_order'] ?? $index,
            ]);

            $this->createAdditionalOptionValues($group, $optionData['values'] ?? []);
        }
    }

    /**
     * 추가옵션 그룹의 선택지 생성
     *
     * @param  ProductAdditionalOption  $group  추가옵션 그룹 모델
     * @param  array  $values  선택지 데이터 배열
     * @return void 반환값 없음
     */
    protected function createAdditionalOptionValues(ProductAdditionalOption $group, array $values): void
    {
        foreach ($values as $index => $valueData) {
            $group->values()->create([
                'name' => $valueData['name'],
                'price_adjustment' => max(0, (float) ($valueData['price_adjustment'] ?? 0)),
                'is_default' => $valueData['is_default'] ?? false,
                'is_active' => $valueData['is_active'] ?? true,
                'allow_custom_text' => $valueData['allow_custom_text'] ?? false,
                'sort_order' => $valueData['sort_order'] ?? $index,
            ]);
        }
    }

    /**
     * 추가옵션 동기화
     *
     * 기존 추가옵션과 새 추가옵션을 비교하여 추가/수정/삭제합니다.
     * 향후 추가옵션에 주문 참조가 생기면 삭제 검증 로직 추가 예정입니다.
     *
     * @param  Product  $product  상품 모델
     * @param  array  $additionalOptions  추가옵션 데이터 배열
     * @return void 반환값 없음
     */
    protected function syncAdditionalOptions(Product $product, array $additionalOptions): void
    {
        $existingIds = $product->additionalOptions()->pluck('id')->toArray();
        $newIds = collect($additionalOptions)->pluck('id')->filter()->toArray();

        // 삭제 대상 ID 계산
        $deleteIds = array_diff($existingIds, $newIds);

        // 주문 이력 검증 (향후 추가옵션 주문 참조 시 활성화)
        // if (! empty($deleteIds)) {
        //     $this->validateAdditionalOptionsDeletion($deleteIds);
        // }

        // 삭제 대상 옵션 제거 — 선택지 → 그룹 순서로 명시적으로 지운다 (DB CASCADE 비의존)
        if (! empty($deleteIds)) {
            $this->additionalOptionValueRepository->deleteByAdditionalOptionIds(array_values($deleteIds));
            $product->additionalOptions()->whereIn('id', $deleteIds)->delete();
        }

        // 새 옵션 추가 및 기존 옵션 업데이트
        foreach ($additionalOptions as $index => $optionData) {
            if (isset($optionData['id']) && in_array($optionData['id'], $existingIds)) {
                // 업데이트
                $group = $product->additionalOptions()->find($optionData['id']);
                if ($group) {
                    $group->update([
                        'name' => $optionData['name'],
                        'is_required' => $optionData['is_required'] ?? false,
                        'sort_order' => $optionData['sort_order'] ?? $index,
                    ]);
                    $this->syncAdditionalOptionValues($group, $optionData['values'] ?? []);
                }
            } else {
                // 생성
                $group = $product->additionalOptions()->create([
                    'name' => $optionData['name'],
                    'is_required' => $optionData['is_required'] ?? false,
                    'sort_order' => $optionData['sort_order'] ?? $index,
                ]);
                $this->createAdditionalOptionValues($group, $optionData['values'] ?? []);
            }
        }
    }

    /**
     * 추가옵션 그룹의 선택지 동기화
     *
     * 기존 선택지와 새 선택지를 비교하여 추가/수정/삭제합니다.
     * 정의에서 빠진 선택지는 명시적으로 지우며(DB CASCADE 비의존), 과거 주문은 스냅샷으로 보존됩니다.
     *
     * @param  ProductAdditionalOption  $group  추가옵션 그룹 모델
     * @param  array  $values  선택지 데이터 배열
     * @return void 반환값 없음
     */
    protected function syncAdditionalOptionValues(ProductAdditionalOption $group, array $values): void
    {
        $existingIds = $group->values()->pluck('id')->toArray();
        $newIds = [];

        foreach ($values as $index => $valueData) {
            $payload = [
                'name' => $valueData['name'],
                'price_adjustment' => max(0, (float) ($valueData['price_adjustment'] ?? 0)),
                'is_default' => $valueData['is_default'] ?? false,
                'is_active' => $valueData['is_active'] ?? true,
                'allow_custom_text' => $valueData['allow_custom_text'] ?? false,
                'sort_order' => $valueData['sort_order'] ?? $index,
            ];

            if (! empty($valueData['id']) && in_array($valueData['id'], $existingIds)) {
                $group->values()->where('id', $valueData['id'])->update($payload);
                $newIds[] = (int) $valueData['id'];
            } else {
                $value = $group->values()->create($payload);
                $newIds[] = $value->id;
            }
        }

        // 정의에서 제거된 선택지 삭제 (과거 주문은 스냅샷으로 표시 - D8)
        $deleteIds = array_diff($existingIds, $newIds);
        if (! empty($deleteIds)) {
            $group->values()->whereIn('id', $deleteIds)->delete();
        }
    }

    /**
     * 상품 옵션 삭제 가능 여부를 검증합니다.
     *
     * 주문 이력이 있는 옵션은 삭제할 수 없습니다.
     *
     * @param  array  $optionIds  삭제 대상 옵션 ID 배열
     * @return void 반환값 없음
     *
     * @throws OptionHasOrderHistoryException 주문 이력이 있는 경우
     */
    protected function validateOptionsDeletion(array $optionIds): void
    {
        $hasOrders = $this->orderOptionRepository->existsByProductOptionIds($optionIds);

        if ($hasOrders) {
            throw new OptionHasOrderHistoryException(
                __('sirsoft-ecommerce::messages.options.has_order_history')
            );
        }
    }

    /**
     * 이미지 생성
     *
     * @param  Product  $product  상품 모델
     * @param  array  $images  이미지 데이터 배열
     * @return void 반환값 없음
     */
    protected function createImages(Product $product, array $images): void
    {
        foreach ($images as $index => $imageData) {
            $sortOrder = $imageData['sort_order'] ?? $index;
            $isThumbnail = $imageData['is_thumbnail'] ?? ($index === 0);

            // hash가 있으면 복사 모드 — 원본 이미지 파일을 복사하여 새 레코드 생성
            if (! empty($imageData['hash'])) {
                $this->productImageService->copyFromSource(
                    $imageData['hash'],
                    $product->id,
                    $product->product_code,
                    (bool) $isThumbnail,
                    $sortOrder
                );

                continue;
            }

            // hash가 없으면 기존 동작 (직접 레코드 생성)
            $imageData['product_id'] = $product->id;
            $imageData['sort_order'] = $sortOrder;

            if ($index === 0 && ! isset($imageData['is_thumbnail'])) {
                $imageData['is_thumbnail'] = true;
            }

            $product->images()->create($imageData);
        }
    }

    /**
     * 이미지 동기화
     *
     * @param  Product  $product  상품 모델
     * @param  array  $images  이미지 데이터 배열
     * @param  string|null  $thumbnailHash  대표 이미지로 지정할 이미지 hash (null 이면 기존 대표 유지, 없으면 첫 이미지)
     * @return void 반환값 없음
     */
    protected function syncImages(Product $product, array $images, ?string $thumbnailHash = null): void
    {
        $existingIds = $product->images()->pluck('id')->toArray();
        $newIds = [];

        foreach ($images as $index => $imageData) {
            // 배열 순서를 sort_order의 SSoT로 사용 (이미지 데이터의 sort_order 값은 stale일 수 있음)
            $imageData['sort_order'] = $index + 1;

            if (! empty($imageData['id'])) {
                // 기존 이미지 수정
                $image = $product->images()->find($imageData['id']);
                if ($image) {
                    $image->update($imageData);
                    $newIds[] = $image->id;
                }
            } else {
                // 새 이미지 생성
                $imageData['product_id'] = $product->id;
                $image = $product->images()->create($imageData);
                $newIds[] = $image->id;
            }
        }

        // 삭제된 이미지 제거
        $deleteIds = array_diff($existingIds, $newIds);
        if (! empty($deleteIds)) {
            $product->images()->whereIn('id', $deleteIds)->delete();
        }

        // 대표 이미지 설정 (thumbnail_hash 기준)
        if ($thumbnailHash) {
            // 전체 해제 후 해당 hash 이미지를 대표로 설정
            $product->images()->update(['is_thumbnail' => false]);
            $product->images()->where('hash', $thumbnailHash)->update(['is_thumbnail' => true]);
        }

        // 대표 이미지가 없으면 첫 번째를 대표로 설정
        if (! $product->images()->where('is_thumbnail', true)->exists()) {
            $product->images()->orderBy('sort_order')->first()?->update(['is_thumbnail' => true]);
        }
    }

    /**
     * 라벨 할당 동기화
     *
     * 기존 할당을 삭제하고 새 할당을 생성합니다.
     * name/color는 모달에서 이미 API로 저장되므로 여기서는 할당 관계만 처리합니다.
     *
     * @param  Product  $product  상품 모델
     * @param  array  $labelAssignments  라벨 할당 데이터 배열
     * @return void 반환값 없음
     */
    protected function syncLabels(Product $product, array $labelAssignments): void
    {
        $product->labelAssignments()->delete();

        foreach ($labelAssignments as $assignment) {
            $labelId = $assignment['label_id'] ?? null;
            if (! $labelId) {
                continue;
            }

            // label_id 유효성 확인
            if (! $this->productLabelRepository->exists($labelId)) {
                continue;
            }

            $product->labelAssignments()->create([
                'label_id' => $labelId,
                'start_date' => $assignment['start_date'] ?? null,
                'end_date' => $assignment['end_date'] ?? null,
            ]);
        }
    }

    /**
     * 상품 설명이 참조한 본문 미디어를 맞춥니다 — 저장 트랜잭션 안.
     *
     * @param  Product  $product  저장된 상품
     * @param  array  $data  요청 데이터 (`content_media_temp_key`)
     * @return void 반환값 없음
     */
    protected function syncDescriptionMedia(Product $product, array $data): void
    {
        $result = app(ContentMediaService::class)->syncWithContent(
            ContentMediaOwnerType::Product,
            (int) $product->id,
            $product->description,
            ($product->description_mode ?? 'text') === 'html',
            isset($data['content_media_temp_key']) && is_string($data['content_media_temp_key']) ? $data['content_media_temp_key'] : null
        );

        // 다른 상품·공통 정보의 본문 미디어를 이 상품 소유로 복제했으면 바뀐 설명을 다시 저장한다 — 같은 인스턴스를 갱신해
        // 불러 둔 관계(옵션·분류·이미지)를 유지한다
        if (($result['cloned'] ?? 0) > 0 && array_key_exists('content', $result) && $result['content'] !== $product->description) {
            $this->repository->update($product, ['description' => $result['content']]);
        }
    }

    /**
     * 상품 설명 HTML을 정화합니다.
     *
     * 모드는 요청의 `description_mode` 를 따르고, 요청에 없으면 저장된 모드를 따른다 — 모드를 보내지 않은 수정이 HTML 상품의 설명을
     * 정화 없이 저장하지 않도록(공통 정보 `sanitizeContent` 와 같은 판정).
     *
     * @param  array  $data  상품 데이터
     * @param  string  $currentMode  저장된 설명 모드 (요청에 `description_mode` 가 없을 때 — 생성은 기본값 text)
     * @return array 정화된 상품 데이터
     */
    protected function sanitizeDescription(array $data, string $currentMode = 'text'): array
    {
        $mode = isset($data['description_mode']) && is_string($data['description_mode']) ? $data['description_mode'] : $currentMode;
        if (! isset($data['description']) || $mode !== 'html') {
            return $data;
        }

        if (! is_array($data['description'])) {
            return $data;
        }

        // 편집 폼이 받은 본문 미디어 서명 주소는 정식 주소로 되돌린 뒤 정화한다 — 생성·수정 공통, 정화기가 쿼리의 & 를 바꾸기 전에
        $data['description'] = app(ContentMediaService::class)->normalizeContent($data['description']);

        foreach ($data['description'] as $locale => $content) {
            if (is_string($content) && ! empty($content)) {
                // 상품 설명은 게시판과 같은 「본문 콘텐츠」 규칙 — 그림 캡션·업로드 동영상·외부 영상이 남는다
                $data['description'][$locale] = $this->purifyHtml($content, 'content');
            }
        }

        return $data;
    }

    /**
     * SEO 동기화 플래그를 적용합니다 (서버 SSoT).
     *
     * - seo_sync_title 이 truthy 면 meta_title 을 상품명(name) 기본 로케일 값으로 채웁니다(입력 무시).
     * - seo_sync_description 이 truthy 면 meta_description 을 상품 설명(description) 기본 로케일 값(160자)으로 채웁니다.
     * - 플래그 미지정(null) 시 마이그레이션 default(true) 와 정합되도록 기본 ON 으로 간주합니다.
     * - update 시 name/description 이 미전송이면 기존 상품값으로 폴백합니다.
     *
     * @param  array<string, mixed>  $data  상품 데이터
     * @param  Product|null  $existing  기존 상품 (update 폴백용)
     * @return array<string, mixed> meta_* 가 반영된 데이터
     */
    protected function applySeoSync(array $data, ?Product $existing = null): array
    {
        $syncTitle = array_key_exists('seo_sync_title', $data)
            ? (bool) $data['seo_sync_title']
            : ($existing?->seo_sync_title ?? true);
        $syncDescription = array_key_exists('seo_sync_description', $data)
            ? (bool) $data['seo_sync_description']
            : ($existing?->seo_sync_description ?? true);

        // 정규화하여 컬럼에 일관 저장
        $data['seo_sync_title'] = $syncTitle;
        $data['seo_sync_description'] = $syncDescription;

        if ($syncTitle) {
            // 상품명(다국어)을 SEO 제목에 로케일별 그대로 미러 — 언어별 SEO 분기 지원
            $name = $data['name'] ?? $existing?->name ?? null;
            $data['meta_title'] = $this->localizedAll($name);
        }

        if ($syncDescription) {
            // 상품 설명(다국어)을 로케일별로 각자 strip_tags 후 160자 절단하여 미러
            $description = $data['description'] ?? $existing?->description ?? null;
            $data['meta_description'] = $this->localizedTruncatedPlain($description, 160);
        }

        return $data;
    }

    /**
     * 다국어 값을 로케일별 문자열 배열로 정규화합니다.
     *
     * 문자열이면 기본 로케일 키 단일 항목 배열로 감싸고, 다국어 배열이면 문자열 항목만 보존합니다.
     *
     * @param  mixed  $value  다국어 배열 또는 문자열
     * @return array<string, string> 로케일 → 문자열 배열 (빈 입력은 빈 배열)
     */
    protected function localizedAll($value): array
    {
        if (is_string($value)) {
            return $value === '' ? [] : [config('app.locale', 'ko') => $value];
        }

        if (! is_array($value)) {
            return [];
        }

        $result = [];
        foreach ($value as $locale => $localized) {
            if (is_string($localized)) {
                $result[$locale] = $localized;
            }
        }

        return $result;
    }

    /**
     * 다국어 값을 로케일별로 strip_tags 후 지정 길이로 절단한 배열로 반환합니다.
     *
     * @param  mixed  $value  다국어 배열 또는 문자열
     * @param  int  $limit  로케일별 최대 글자 수
     * @return array<string, string> 로케일 → 절단된 평문 배열
     */
    protected function localizedTruncatedPlain($value, int $limit): array
    {
        $normalized = $this->localizedAll($value);

        $result = [];
        foreach ($normalized as $locale => $localized) {
            $plain = trim(strip_tags($localized));
            $result[$locale] = mb_substr($plain, 0, $limit);
        }

        return $result;
    }

    /**
     * 다국어 값에서 기본 로케일(폴백 포함) 문자열을 추출합니다.
     *
     * @param  mixed  $value  다국어 배열 또는 문자열
     * @return string 기본 로케일 값 (없으면 빈 문자열)
     */
    protected function localizedPrimary($value): string
    {
        if (is_string($value)) {
            return $value;
        }

        if (! is_array($value)) {
            return '';
        }

        // 사이트 언어 → 사이트 기본 언어 → 영어 → 첫 비어 있지 않은 값 (공개 #148)
        return LocalizedValue::pick($value, (string) config('app.locale', 'ko')) ?? '';
    }

    /**
     * 상품정보제공고시 동기화
     *
     * 기존 데이터를 삭제 후 재등록합니다.
     * 템플릿은 UI용 도구일 뿐, 저장하지 않습니다.
     *
     * @param  Product  $product  상품 모델
     * @param  array|null  $noticeItems  고시 항목 데이터
     * @return void 반환값 없음
     */
    protected function syncNotice(Product $product, ?array $noticeItems): void
    {
        // 기존 데이터 삭제
        $product->notice()->delete();

        // 데이터가 없으면 종료
        if (empty($noticeItems)) {
            return;
        }

        // 새로 생성 (template_id 없이)
        $product->notice()->create([
            'values' => $noticeItems,
        ]);
    }

    /**
     * 카테고리 동기화 (다대다)
     *
     * @param  Product  $product  상품 모델
     * @param  array  $categoryIds  카테고리 ID 배열
     * @param  int|null  $primaryCategoryId  대표 카테고리 ID
     * @return void 반환값 없음
     */
    protected function syncCategories(Product $product, array $categoryIds, ?int $primaryCategoryId = null): void
    {
        // 기존 카테고리 연결 해제
        $product->categories()->detach();

        if (empty($categoryIds)) {
            return;
        }

        // 새 카테고리 연결
        $syncData = [];
        foreach ($categoryIds as $categoryId) {
            $syncData[$categoryId] = [
                'is_primary' => ($categoryId === $primaryCategoryId),
            ];
        }

        // 대표 카테고리가 지정되지 않았으면 첫 번째를 대표로 설정
        if ($primaryCategoryId === null && ! empty($categoryIds)) {
            $firstCategoryId = reset($categoryIds);
            $syncData[$firstCategoryId]['is_primary'] = true;
        }

        $product->categories()->attach($syncData);
    }

    /**
     * `product_code` 컬럼으로 상품을 조회합니다.
     *
     * @param  string  $code  상품코드 (vendor_code/sku 등 외부 식별자)
     * @return Product|null 일치 상품 또는 부재 시 null
     */
    public function findByCode(string $code): ?Product
    {
        return $this->repository->findByProductCode($code);
    }

    /**
     * 문자열 식별자로 상품을 조회합니다 — 숫자면 ID 우선, 미발견/비숫자는 product_code 폴백.
     *
     * URL 라우트에서 `id` 와 `product_code` 어느 것이 들어와도 동일하게 처리하기 위한 헬퍼.
     *
     * @param  string  $identifier  상품 ID 숫자 문자열 또는 product_code
     * @return Product|null 일치 상품 또는 부재 시 null
     */
    public function findByIdOrCode(string $identifier): ?Product
    {
        // 숫자인 경우 먼저 ID로 조회 시도
        if (ctype_digit($identifier)) {
            $product = $this->repository->find((int) $identifier);
            if ($product) {
                return $product;
            }
        }

        // ID로 찾지 못하면 product_code로 조회
        return $this->repository->findByProductCode($identifier);
    }

    /**
     * 관리자 상세 조회용으로 상품을 찾고 `products.read` 스코프를 단언합니다.
     *
     * 관리자 상세 라우트는 `{identifier}`·`by-code/{code}` 라 권한의 `resource_route_key`(`product`)와
     * 이름이 달라 미들웨어 스코프 검사가 돌지 않는다. 공개 상세가 함께 쓰는 `getDetail()` 에 넣으면
     * 방문자 경로까지 관리자 스코프에 묶이므로 관리자 전용 진입점을 따로 둔다.
     *
     * @param  string  $identifier  상품 ID 숫자 문자열 또는 product_code
     * @param  bool  $codeOnly  true 면 product_code 로만 찾는다 (by-code 라우트)
     * @return Product|null 일치 상품 또는 부재 시 null
     *
     * @throws AccessDeniedHttpException 스코프 밖 상품인 경우
     */
    public function findForAdminRead(string $identifier, bool $codeOnly = false): ?Product
    {
        $product = $codeOnly ? $this->findByCode($identifier) : $this->findByIdOrCode($identifier);

        if ($product) {
            $this->assertWithinScope($product, 'sirsoft-ecommerce.products.read');
        }

        return $product;
    }

    /**
     * 「기본값 따라가기」를 켠 저장 요청의 공통정보 번호를 지금의 기본 공통정보로 맞춥니다.
     *
     * 번호는 켠 때의 기본값 기록일 뿐이고 고객 화면은 늘 그때의 기본값을 읽는다({@see Product::effectiveCommonInfo()}).
     * 기본 공통정보가 없으면 보낸 번호를 그대로 둔다.
     *
     * @param  array<string, mixed>  $data  저장할 값
     * @return array<string, mixed> 맞춘 값
     */
    private function applyDefaultCommonInfo(array $data): array
    {
        if (! empty($data['use_default_common_info'])) {
            $default = app(ProductCommonInfoRepositoryInterface::class)->findDefault()?->id;
            if ($default !== null) {
                $data['common_info_id'] = $default;
            }
        }

        return $data;
    }

    /**
     * 상품 상세를 본 것을 조회수로 셉니다.
     *
     * 검색봇은 세지 않고, 같은 방문자(로그인했으면 회원, 아니면 IP)는 24시간에 한 번만 센다 — 기획전 조회수와 같은 규칙이다.
     * 조회수는 상품 수정이 아니므로 수정 시각·활동 로그·검색 색인을 건드리지 않는다.
     *
     * @param  Product  $product  본 상품
     * @param  Request  $request  HTTP 요청
     * @return bool 셌으면 true
     */
    public function recordView(Product $product, Request $request): bool
    {
        if (app(BotDetector::class)->isBot($request)) {
            return false;
        }

        $userId = Auth::guard('sanctum')->id() ?? $request->user()?->id;
        $visitor = $userId !== null ? 'u'.$userId : 'ip'.sha1((string) $request->ip());

        // 같은 방문자 열쇠가 남아 있으면 세지 않는다 — 열쇠는 24시간 뒤 만료된다
        $cache = app(CacheInterface::class);
        $dedupeKey = 'product_view.'.$product->id.'.'.$visitor;
        if ($cache->has($dedupeKey)) {
            return false;
        }
        $cache->put($dedupeKey, 1, self::VIEW_DEDUPE_SECONDS);

        $this->repository->incrementViewCount((int) $product->id);
        $product->view_count = (int) $product->view_count + 1;

        return true;
    }

    /**
     * 상품 수정 폼의 초기 데이터를 위한 모든 관계 포함 배열을 반환합니다.
     *
     * `findWithAllRelations` 결과를 폼 모델에 맞게 직렬화한 형태입니다.
     *
     * @param  int  $id  상품 ID
     * @return array<string, mixed>|null 폼용 직렬화 데이터 또는 부재 시 null
     */
    public function getDetailForForm(int $id): ?array
    {
        $product = $this->repository->findWithAllRelations($id);

        if (! $product) {
            return null;
        }

        return [
            'id' => $product->id,
            'name' => $product->name,
            'short_description' => $product->short_description,
            'product_code' => $product->product_code,
            'sales_product_code' => $product->sales_product_code,
            'sku' => $product->sku,
            'brand_id' => $product->brand_id,
            // 등급 칸 — 복사 화면이 그대로 등록 요청에 싣는다
            'exclude_grade_discount' => (bool) $product->exclude_grade_discount,
            'min_grade_id' => $product->min_grade_id,
            'grade_restriction_mode' => $product->grade_restriction_mode instanceof \BackedEnum ? $product->grade_restriction_mode->value : $product->grade_restriction_mode,
            'category_ids' => $product->categories->pluck('id')->toArray(),
            'primary_category_id' => $product->categories->where('pivot.is_primary', true)->first()?->id,
            // 화면 값 — 보는 사람 시간대 (상품 수정·복사 화면)
            'created_at' => TimezoneHelper::toUserDateTimeString($product->created_at),
            'updated_at' => TimezoneHelper::toUserDateTimeString($product->updated_at),

            'list_price' => $product->list_price,
            'selling_price' => $product->selling_price,
            'stock_quantity' => $product->stock_quantity,
            'safe_stock_quantity' => $product->safe_stock_quantity,
            'tax_status' => $product->tax_status->value ?? $product->tax_status,
            // 세율도 싣는다 — 빠지면 복사 화면이 세율 없이 등록 요청을 보내 복사한 상품이 기본 세율로 바뀐다
            'tax_rate' => $product->tax_rate,
            'sales_status' => $product->sales_status->value ?? $product->sales_status,
            'display_status' => $product->display_status->value ?? $product->display_status,
            'is_phone_inquiry' => (bool) $product->is_phone_inquiry,

            'options' => $product->options->map(fn ($opt) => [
                'id' => $opt->id,
                'option_code' => $opt->option_code,
                'option_name' => $opt->option_name,
                'option_values' => $opt->option_values,
                'list_price' => $opt->list_price ?? $product->list_price,
                'selling_price' => $opt->selling_price ?? $product->selling_price,
                // 옵션별 과세 종류 — null 은 상품 기본값을 따른다
                'tax_status' => $opt->tax_status?->value,
                'stock_quantity' => $opt->stock_quantity,
                'safe_stock_quantity' => $opt->safe_stock_quantity,
                'sku' => $opt->sku,
                'weight' => $opt->weight,
                'volume' => $opt->volume,
                'mileage_value' => $opt->mileage_value,
                'mileage_type' => $opt->mileage_type,
                'is_default' => $opt->is_default,
                'is_active' => $opt->is_active,
                'sort_order' => $opt->sort_order,
            ])->toArray(),

            'additional_options' => $product->additionalOptions?->map(fn ($opt) => [
                'id' => $opt->id,
                'name' => $opt->name,
                'is_required' => $opt->is_required,
                'sort_order' => $opt->sort_order,
                'values' => $opt->values?->sortBy('sort_order')->map(fn ($val) => [
                    'id' => $val->id,
                    'name' => $val->name,
                    'price_adjustment' => $val->price_adjustment,
                    'is_default' => $val->is_default,
                    'is_active' => $val->is_active,
                    // 직접입력 허용 — 빠지면 복사한 상품의 선택지가 구매자의 글을 받지 못한다
                    'allow_custom_text' => (bool) $val->allow_custom_text,
                    'sort_order' => $val->sort_order,
                ])->values()->toArray() ?? [],
            ])->toArray() ?? [],

            'images' => $product->images->map(fn ($img) => [
                'id' => $img->id,
                'hash' => $img->hash,
                'url' => $img->url,
                'original_filename' => $img->original_filename,
                'download_url' => $img->download_url,
                'preview_url' => $img->preview_url,
                'file_size' => $img->file_size,
                'size' => $img->file_size,
                'size_formatted' => $this->formatFileSize($img->file_size),
                'mime_type' => $img->mime_type,
                'is_image' => str_starts_with($img->mime_type ?? '', 'image/'),
                'is_thumbnail' => $img->is_thumbnail,
                'sort_order' => $img->sort_order,
                'order' => $img->sort_order,
                'width' => $img->width,
                'height' => $img->height,
            ])->toArray(),

            'thumbnail_hash' => $product->images->firstWhere('is_thumbnail', true)?->hash,

            'description' => $product->description,
            'description_mode' => $product->description_mode ?? 'text',

            // 상품정보제공고시 (템플릿은 UI용 도구일 뿐 저장하지 않음)
            'notice_items' => $product->notice?->values,

            'shipping_policy_id' => $product->shipping_policy_id,
            // 현재 부여된 배송정책 객체 (비활성 포함) — 수정폼에서 활성 목록에 없을 때 union 표시용
            'shipping_policy' => $product->shippingPolicy ? [
                'id' => $product->shippingPolicy->id,
                'name' => $product->shippingPolicy->name,
                'is_active' => $product->shippingPolicy->is_active,
                'is_default' => $product->shippingPolicy->is_default,
                'fee_summary' => $product->shippingPolicy->getFeeSummary(),
                'country_settings' => $product->shippingPolicy->country_settings,
            ] : null,
            'common_info_id' => $product->use_default_common_info ? $product->effectiveCommonInfo()?->id : $product->common_info_id,
            'use_default_common_info' => (bool) $product->use_default_common_info,

            'label_assignments' => $product->labelAssignments?->map(fn ($la) => [
                'label_id' => $la->label_id,
                // audit:allow datetime-display-user-timezone reason: 날짜 전용 컬럼(사이트 날짜) 원값 — 변환 대상 아님
                'start_date' => $la->start_date?->format('Y-m-d'),
                // audit:allow datetime-display-user-timezone reason: 날짜 전용 컬럼(사이트 날짜) 원값 — 변환 대상 아님
                'end_date' => $la->end_date?->format('Y-m-d'),
            ])->toArray() ?? [],

            'min_purchase_qty' => $product->min_purchase_qty ?? 1,
            'max_purchase_qty' => $product->max_purchase_qty ?? 0,
            'purchase_restriction' => $product->purchase_restriction ?? 'none',
            'allowed_roles' => $product->allowed_roles ?? [],

            'meta_title' => $product->meta_title,
            'meta_description' => $product->meta_description,
            // 폼의 검색 키워드 칸은 meta_keywords 를 읽는다 (seo_tags 는 종전 응답 키로 함께 남긴다)
            'meta_keywords' => $product->meta_keywords ?? [],
            'seo_tags' => $product->meta_keywords ?? [],
            // SEO 동기화 의도 복원 (재로드 시 토글 상태 유지)
            'seo_sync_title' => (bool) $product->seo_sync_title,
            'seo_sync_description' => (bool) $product->seo_sync_description,

            'barcode' => $product->barcode,
            'hs_code' => $product->hs_code,
            'manufacturer' => $product->manufacturer,
            'origin' => $product->origin,
            'model_name' => $product->model_name,

            'seller_email' => $product->seller_email,
            'admin_memo' => $product->admin_memo,
        ];
    }

    /**
     * 상품 복사용 데이터 조회 (ID 제외, 옵션별 필터링)
     *
     * @param  int  $id  상품 ID
     * @param  array  $copyOptions  복사 옵션 (각 섹션별 true/false)
     * @return array|null 복사용 데이터 또는 null
     */
    public function getDetailForCopy(int $id, array $copyOptions = []): ?array
    {
        $data = $this->getDetailForForm($id);

        if (! $data) {
            return null;
        }

        // ID 필드들 제거
        unset($data['id']);
        $data['product_code'] = $this->generateUniqueCode();

        // 가격 — 복사 화면은 이 값을 그대로 등록 요청에 싣는다. DB `decimal:2` 문자열("30000.00")을
        // 그대로 내리면 소수 0자리 통화(원화)의 등록 규칙 `integer` 에 걸려 고치지 않은 복사 상품이 422 가 된다.
        $data = $this->roundCopyPricesToBaseCurrency($data);

        // 이미지 — id 제거 (원본 이미지 삭제 방지, hash 기반으로 식별)
        if ($copyOptions['images'] ?? true) {
            foreach ($data['images'] as &$image) {
                unset($image['id']);
            }
            unset($image);
        } else {
            $data['images'] = [];
        }

        // 상품 옵션
        if ($copyOptions['options'] ?? true) {
            foreach ($data['options'] as &$option) {
                unset($option['id']);
            }
            unset($option);
            foreach ($data['additional_options'] as &$option) {
                unset($option['id']);
            }
            unset($option);
        } else {
            $data['options'] = [];
            $data['additional_options'] = [];
        }

        // 카테고리
        if (! ($copyOptions['categories'] ?? true)) {
            $data['category_ids'] = [];
            $data['primary_category_id'] = null;
        }

        // 판매 정보
        if (! ($copyOptions['sales_info'] ?? true)) {
            $data['list_price'] = 0;
            $data['selling_price'] = 0;
            $data['stock_quantity'] = 0;
            $data['safe_stock_quantity'] = 0;
            // 판매 정보 미복사 = 새 상품의 기본값. 판매 상태 'active' 는 존재하지 않는 값이었다.
            $data['tax_status'] = ProductTaxStatus::TAXABLE->value;
            $data['tax_rate'] = VatCalculator::DEFAULT_RATE;
            $data['sales_status'] = ProductSalesStatus::ON_SALE->value;
            $data['display_status'] = ProductDisplayStatus::VISIBLE->value;
            $data['is_phone_inquiry'] = false;
            // 옵션 과세 종류도 판매 정보다 — 지정을 지우고 상품 기본값(과세)을 따르게 한다
            foreach ($data['options'] as &$option) {
                $option['tax_status'] = null;
            }
            unset($option);
        }

        // 상품 설명
        if (! ($copyOptions['description'] ?? true)) {
            $data['description'] = null;
        }

        // 상품정보제공고시
        if (! ($copyOptions['notice'] ?? true)) {
            $data['notice_items'] = null;
        }

        // 공통 정보
        if (! ($copyOptions['common_info'] ?? true)) {
            $data['common_info_id'] = null;
            $data['use_default_common_info'] = false;
        }

        // 기타 정보 (라벨, 구매제한, 판매자 이메일, 상점 메모)
        if (! ($copyOptions['other_info'] ?? true)) {
            $data['label_assignments'] = [];
            $data['min_purchase_qty'] = 1;
            $data['max_purchase_qty'] = 0;
            $data['purchase_restriction'] = 'none';
            $data['allowed_roles'] = [];
            $data['seller_email'] = null;
            $data['admin_memo'] = null;
        }

        // 배송 정책
        if (! ($copyOptions['shipping'] ?? true)) {
            $data['shipping_policy_id'] = null;
        }

        // SEO 설정
        if (! ($copyOptions['seo'] ?? false)) {
            $data['meta_title'] = null;
            $data['meta_description'] = null;
            $data['meta_keywords'] = [];
            $data['seo_tags'] = [];
            // SEO 미복사 시 동기화 의도는 기본 ON 으로 리셋 (복사 상품이 상품명 기준 자동 채움)
            $data['seo_sync_title'] = true;
            $data['seo_sync_description'] = true;
        }
        // copy_seo=1 이면 seo_sync_* 도 원본 의도 그대로 복사됨 (getDetailForForm 반환값 유지)

        // 식별 코드 (SKU, 바코드 등)
        if (! ($copyOptions['identification'] ?? true)) {
            $data['sku'] = null;
            $data['barcode'] = null;
            $data['hs_code'] = null;
            $data['sales_product_code'] = null;
        }

        // 날짜 필드 제거 (새 상품이므로)
        unset($data['created_at'], $data['updated_at']);

        return $data;
    }

    /**
     * 복사 데이터의 가격 필드를 기본 통화의 소수 자릿수로 맞춥니다.
     *
     * 수정 화면이 받는 상품 응답(ProductResource)과 같은 형태 — 0자리 통화는 정수, 그 외는 그 자릿수의 숫자.
     *
     * @param  array  $data  getDetailForForm() 결과
     * @return array 가격 필드를 맞춘 데이터
     */
    private function roundCopyPricesToBaseCurrency(array $data): array
    {
        $currencyService = app(CurrencyConversionService::class);
        $decimalPlaces = $currencyService->getDecimalPlaces($currencyService->getDefaultCurrency());
        $round = static function ($price) use ($decimalPlaces) {
            if ($price === null || $price === '') {
                return $price;
            }
            $rounded = round((float) $price, $decimalPlaces);

            return $decimalPlaces === 0 ? (int) $rounded : $rounded;
        };

        foreach (['list_price', 'selling_price'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = $round($data[$field]);
            }
        }
        foreach ($data['options'] ?? [] as $i => $option) {
            foreach (['list_price', 'selling_price'] as $field) {
                if (array_key_exists($field, $option)) {
                    $data['options'][$i][$field] = $round($option[$field]);
                }
            }
        }
        foreach ($data['additional_options'] ?? [] as $i => $option) {
            foreach ($option['values'] ?? [] as $j => $value) {
                if (array_key_exists('price_adjustment', $value)) {
                    $data['additional_options'][$i]['values'][$j]['price_adjustment'] = $round($value['price_adjustment']);
                }
            }
        }

        return $data;
    }

    /**
     * 파일 크기를 읽기 쉬운 형식으로 변환
     *
     * @param  int|null  $bytes  바이트 크기
     * @return string 단위(B·KB·MB·GB)가 붙은 파일 크기 문자열
     */
    private function formatFileSize(?int $bytes): string
    {
        if ($bytes === null || $bytes === 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, 2).' '.$units[$i];
    }

    /**
     * 고유 상품코드 생성
     *
     * 시퀀스 서비스를 사용하여 원자적으로 고유 코드를 생성합니다.
     *
     * @return string 10자리 숫자 상품코드
     */
    public function generateUniqueCode(): string
    {
        return $this->sequenceService->generateCode(SequenceType::PRODUCT);
    }

    // =========================================================================
    // 통합 검색 메서드
    // =========================================================================

    /**
     * 정렬 옵션을 DB 컬럼/방향으로 변환합니다.
     *
     * @param  string  $sort  정렬 옵션 (latest, oldest, price_asc, price_desc, relevance 등)
     * @return array{0: string, 1: string} [컬럼명, 방향]
     */
    public function resolveSortColumn(string $sort): array
    {
        return match ($sort) {
            'latest' => ['created_at', 'desc'],
            'oldest' => ['created_at', 'asc'],
            'price_asc' => ['selling_price', 'asc'],
            'price_desc' => ['selling_price', 'desc'],
            'views' => ['view_count', 'desc'],
            default => ['created_at', 'desc'],
        };
    }

    /**
     * 키워드로 공개 상품을 검색합니다.
     *
     * @param  string  $keyword  검색 키워드
     * @param  string  $sort  정렬 옵션
     * @param  int|null  $categoryId  카테고리 필터
     * @param  int  $offset  오프셋
     * @param  int  $limit  조회할 최대 항목 수
     * @param  array  $filters  추가 필터 (exclude_sold_out)
     * @return BoundedPage 페이지 결과 (총 건수 정확도 포함)
     */
    public function searchByKeyword(string $keyword, string $sort = 'latest', ?int $categoryId = null, int $offset = 0, int $limit = 10, array $filters = []): BoundedPage
    {
        [$orderBy, $direction] = $this->resolveSortColumn($sort);

        return $this->repository->searchByKeyword($keyword, $orderBy, $direction, $categoryId, $offset, $limit, $filters);
    }

    /**
     * 키워드로 상품을 커서(키셋)로 검색합니다.
     *
     * 커서 적용 가능 여부는 코어({@see SearchPagePolicy})가 판정한다. 이 서비스는
     * 정렬 선언({@see self::SEARCH_SORT_MAP})만 제공하고 규칙을 다시 쓰지 않는다.
     *
     * @param  string  $keyword  검색 키워드
     * @param  string  $sort  정렬 옵션
     * @param  int|null  $categoryId  카테고리 필터
     * @param  int  $perPage  페이지당 항목 수
     * @param  string|null  $cursor  인코딩된 커서 (첫 페이지면 null)
     * @param  int  $page  요청 페이지 번호 (커서 없이 깊은 페이지를 지목했는지 판정용)
     * @param  array  $filters  추가 필터 (exclude_sold_out)
     * @return CursorPaginator|null 커서 페이지 결과 (커서 적용 불가 시 null)
     */
    public function searchByKeywordWithCursor(
        string $keyword,
        string $sort = 'latest',
        ?int $categoryId = null,
        int $perPage = 10,
        ?string $cursor = null,
        int $page = 1,
        array $filters = []
    ): ?CursorPaginator {
        $sortKeys = SearchPagePolicy::sortKeys($sort, self::SEARCH_SORT_MAP);

        if (! SearchPagePolicy::usesCursor($cursor, $sortKeys, self::SEARCH_CURSOR_COLUMNS, $page)) {
            return null;
        }

        return $this->repository->searchByKeywordWithCursor($keyword, $sortKeys, $categoryId, $perPage, $cursor, $filters);
    }

    /**
     * 키워드와 일치하는 공개 상품 수를 조회합니다.
     *
     * @param  string  $keyword  검색 키워드
     * @param  int|null  $categoryId  카테고리 필터
     * @param  array  $filters  추가 필터 (exclude_sold_out)
     * @return BoundedCount 일치하는 상품 수 (정확도 포함)
     */
    public function countByKeyword(string $keyword, ?int $categoryId = null, array $filters = []): BoundedCount
    {
        return $this->repository->countByKeyword($keyword, $categoryId, $filters);
    }
}
