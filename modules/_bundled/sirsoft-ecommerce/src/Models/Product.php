<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use App\Casts\AsUnicodeJson;
use App\Extension\HookManager;
use App\Search\Contracts\FulltextSearchable;
use App\Support\HtmlImageExtractor;
use App\Support\LocalizedValue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use Laravel\Scout\Searchable;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Enums\ProductDisplayStatus;
use Modules\Sirsoft\Ecommerce\Enums\ProductSalesStatus;
use Modules\Sirsoft\Ecommerce\Enums\ProductTaxStatus;
use Modules\Sirsoft\Ecommerce\Enums\ReviewStatus;
use Modules\Sirsoft\Ecommerce\Services\MemberGradeService;
use Modules\Sirsoft\Ecommerce\Support\LocalizedText;

/**
 * 상품 모델
 */
class Product extends Model implements FulltextSearchable
{
    use HasFactory;
    use Searchable;
    use SoftDeletes;

    /** @var array<string, array> 활동 로그 추적 필드 */
    public static array $activityLogFields = [
        'sales_status' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.sales_status', 'type' => 'enum', 'enum' => ProductSalesStatus::class],
        'display_status' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.display_status', 'type' => 'enum', 'enum' => ProductDisplayStatus::class],
        'tax_status' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.tax_status', 'type' => 'enum', 'enum' => ProductTaxStatus::class],
        'tax_rate' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.tax_rate', 'type' => 'number'],
        'list_price' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.list_price', 'type' => 'currency'],
        'selling_price' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.selling_price', 'type' => 'currency'],
        'stock_quantity' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.stock_quantity', 'type' => 'number'],
        'safe_stock_quantity' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.safe_stock_quantity', 'type' => 'number'],
        'has_options' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.has_options', 'type' => 'boolean'],
        'brand_id' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.brand_id', 'type' => 'number'],
        'shipping_policy_id' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.shipping_policy_id', 'type' => 'number'],
        'common_info_id' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.common_info_id', 'type' => 'number'],
        'use_default_common_info' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.use_default_common_info', 'type' => 'boolean'],
        'min_purchase_qty' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.min_purchase_qty', 'type' => 'number'],
        'max_purchase_qty' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.max_purchase_qty', 'type' => 'number'],
        'is_phone_inquiry' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.is_phone_inquiry', 'type' => 'boolean'],
        'seller_email' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.seller_email', 'type' => 'text'],
        'admin_memo' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.product_admin_memo', 'type' => 'text'],
        'short_description' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.short_description', 'type' => 'text'],
        'manufacturer' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.manufacturer', 'type' => 'text'],
        'origin' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.origin', 'type' => 'text'],
        'model_name' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.model_name', 'type' => 'text'],
    ];

    /**
     * 이 모델의 팩토리 인스턴스를 반환합니다.
     *
     * @return untyped
     */
    protected static function newFactory()
    {
        return ProductFactory::new();
    }

    /**
     * 라우트 모델 바인딩 시 ID 또는 product_code로 상품을 조회합니다.
     *
     * @param  mixed  $value  라우트 파라미터 값 (ID 또는 product_code)
     * @param  string|null  $field  검색할 필드명
     * @return Model|null
     */
    public function resolveRouteBinding($value, $field = null)
    {
        if ($field) {
            return $this->where($field, $value)->firstOrFail();
        }

        if (is_numeric($value)) {
            return $this->where('id', $value)->firstOrFail();
        }

        return $this->where('product_code', $value)->firstOrFail();
    }

    protected $table = 'ecommerce_products';

    protected $fillable = [
        'name',
        'short_description',
        'product_code',
        'sales_product_code',
        'sku',
        'brand_id',
        'list_price',
        'selling_price',
        'currency_code',
        'stock_quantity',
        'safe_stock_quantity',
        'sales_status',
        'display_status',
        'is_phone_inquiry',
        'tax_status',
        'tax_rate',
        'shipping_policy_id',
        'common_info_id',
        'use_default_common_info',
        'seller_email',
        'admin_memo',
        'description',
        'description_mode',
        'content_thumbnail_url',
        'meta_title',
        'meta_description',
        'meta_keywords',
        'seo_sync_title',
        'seo_sync_description',
        'has_options',
        'option_groups',
        'min_purchase_qty',
        'max_purchase_qty',
        'purchase_restriction',
        'allowed_roles',
        'barcode',
        'hs_code',
        'manufacturer',
        'origin',
        'model_name',
        'exclude_grade_discount',
        'min_grade_id',
        'grade_restriction_mode',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'name' => AsUnicodeJson::class,
        'short_description' => AsUnicodeJson::class,
        'is_phone_inquiry' => 'boolean',
        'description' => AsUnicodeJson::class,
        'meta_title' => AsUnicodeJson::class,
        'meta_description' => AsUnicodeJson::class,
        'meta_keywords' => 'array',
        'seo_sync_title' => 'boolean',
        'use_default_common_info' => 'boolean',
        'seo_sync_description' => 'boolean',
        'option_groups' => 'array',
        'allowed_roles' => 'array',
        'has_options' => 'boolean',
        'list_price' => 'decimal:2',
        'selling_price' => 'decimal:2',
        'stock_quantity' => 'integer',
        'safe_stock_quantity' => 'integer',
        'min_purchase_qty' => 'integer',
        'max_purchase_qty' => 'integer',
        'tax_rate' => 'decimal:2',
        'sales_status' => ProductSalesStatus::class,
        'display_status' => ProductDisplayStatus::class,
        'tax_status' => ProductTaxStatus::class,
        'exclude_grade_discount' => 'boolean',
        'min_grade_id' => 'integer',
    ];

    /**
     * 모델 이벤트 등록
     *
     * 설명 첫 내부 이미지 URL 캐시(content_thumbnail_url)는 저장 시점에만 계산한다 —
     * 목록 쿼리는 description 을 SELECT 하지 않으므로 조회 시점 파싱이 불가하다.
     * 시더·테스트의 Product::create() 직접 호출까지 커버되는 유일 지점이 모델
     * saving 이벤트다 (공개 이슈 #22 동종 — board 와 동형).
     *
     * @return void
     */
    protected static function booted(): void
    {
        static::saving(function (Product $product) {
            if ($product->exists
                && ! $product->isDirty('description')
                && ! $product->isDirty('description_mode')) {
                return;
            }

            // text 모드 설명은 이스케이프 렌더(이미지 미표시) — 캐시하지 않는다
            if ($product->description_mode !== 'html') {
                $product->content_thumbnail_url = null;

                return;
            }

            // description 은 다국어 JSON — 기본 로케일 우선, 없으면 배열 순서대로
            // 첫 내부 이미지가 나올 때까지 시도 (레거시 평문 문자열도 수용)
            $extracted = null;
            $candidates = [];
            $description = $product->description;
            $htmls = is_array($description)
                ? array_values(array_filter(
                    [$description[config('app.locale')] ?? null, ...array_values($description)],
                    fn ($html) => is_string($html) && $html !== ''
                ))
                : (is_string($description) && $description !== '' ? [$description] : []);

            foreach ($htmls as $html) {
                $candidates = array_merge($candidates, HtmlImageExtractor::candidates($html));
                $extracted ??= HtmlImageExtractor::firstInternal($html);

                if ($extracted !== null) {
                    break;
                }
            }

            // 확장이 후보를 대체(CDN prefix 승격 등)하거나 차단(null)할 수 있는 필터 훅.
            // 특정 에디터 확장에 의존하지 않는다 — 페이로드는 일반 HTML 파싱 결과뿐이다.
            $value = HookManager::applyFilters(
                'sirsoft-ecommerce.product.filter_content_thumbnail',
                $extracted,
                $product,
                $candidates
            );

            // 필터 반환값 방어 — 비문자열/빈 값/컬럼 상한 초과는 null(후보 없음)로 강등
            $product->content_thumbnail_url = is_string($value) && $value !== '' && mb_strlen($value) <= 1000
                ? $value
                : null;
        });
    }

    /**
     * 전시 중인 상품만 남깁니다 (display_status = visible).
     *
     * 「숨김」은 운영자가 상품을 사용자 표면에서 내린 상태다. **목록에 남아 있으면 안 되는**
     * 축이라 결과 집합에서 빼야 한다. 공개 목록들이 이 조건을 각자 리터럴로 적고 있어 한 곳만
     * 빠뜨리면 그 경로로 숨긴 상품이 그대로 새어나간다 — 판정을 모델 스코프 한 곳에 둔다.
     *
     * 사용자 상품 **목록**(분류·전체·인기·신상품·최근 본·관련·검색·기획전)은 판매중지까지 빼는
     * {@see self::scopeListable()} 을 쓴다. 이 스코프는 상세·찜·사이트맵처럼 판매중지 상품도
     * 열려 있어야 하는 경로가 쓴다.
     *
     * @param  Builder  $query  대상 쿼리
     * @return Builder 전시 상품으로 좁혀진 쿼리
     */
    public function scopeVisible(Builder $query): Builder
    {
        // 조인이 붙은 쿼리에서도 모호하지 않게 상품 테이블 소속을 밝힌다
        return $query->where($this->qualifyColumn('display_status'), ProductDisplayStatus::VISIBLE->value);
    }

    /**
     * 사용자 상품 목록에 실릴 상품만 남깁니다 (전시 중이고 판매중지가 아님).
     *
     * 판매중지는 구매만 막는 상태가 아니라 사용자 목록 전부에서 빠지는 상태다(1.4.3). 품절·출시예정은
     * 목록에 남는다. 상세 주소 직접 진입은 {@see self::scopeVisible()} 기준이라 그대로 열린다.
     * 목록 경로가 이 조건을 각자 적으면 한 곳만 어긋나도 판매중지 상품이 새므로 판정을 이 한 곳에 둔다.
     *
     * @param  Builder  $query  대상 쿼리
     * @return Builder 목록 대상 상품으로 좁혀진 쿼리
     */
    public function scopeListable(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('display_status'), ProductDisplayStatus::VISIBLE->value)
            ->where($this->qualifyColumn('sales_status'), '!=', ProductSalesStatus::SUSPENDED->value)
            ->visibleToViewer();
    }

    /**
     * 「숨기기」로 둔 등급 전용 상품을 등급이 모자란 보는 사람에게서 뺍니다.
     *
     * 최소 등급이 없거나 「보이되 구매 불가」면 그대로 둔다. 「숨기기」면 보는 사람(로그인 회원)의 등급 순위가 최소 등급
     * 순위 이상일 때만 남는다. 비회원·검색봇은 숨김 상품을 보지 못한다. 상세 주소 직접 진입은 이 스코프를 쓰지 않는다.
     *
     * @param  Builder  $query  대상 쿼리
     * @param  int|null  $viewerId  보는 회원 ID (기본: 로그인 회원, 0 = 비회원으로 고정)
     * @return Builder 좁혀진 쿼리
     */
    public function scopeVisibleToViewer(Builder $query, ?int $viewerId = null): Builder
    {
        $viewerId ??= Auth::id() !== null ? (int) Auth::id() : null;
        // 0 이하(사이트맵·검색봇)는 비회원으로 본다 — 가입 등급을 물려받지 않는다
        $allowedGradeIds = $viewerId !== null && $viewerId > 0 ? app(MemberGradeService::class)->gradeIdsAtOrBelow($viewerId) : [];
        $minGrade = $this->qualifyColumn('min_grade_id');
        $mode = $this->qualifyColumn('grade_restriction_mode');

        return $query->where(fn (Builder $q) => $q->whereNull($minGrade)
            ->orWhere($mode, '!=', 'hidden')
            ->when($allowedGradeIds !== [], fn (Builder $w) => $w->orWhereIn($minGrade, $allowedGradeIds)));
    }

    /**
     * 품절이 아닌 상품만 남깁니다.
     *
     * 품절 판정 기준은 이 스코프 한 곳에 둔다 — 판매상태가 「품절」이거나 활성 옵션의 재고가
     * 모두 0 이면 품절이다(옵션 없는 상품도 기본 옵션 한 개를 가지므로 같은 식으로 판정된다).
     * 목록·검색이 이 조건을 각자 적으면 한 곳만 어긋나도 화면마다 품절 상품이 다르게 보인다.
     *
     * @param  Builder  $query  대상 쿼리
     * @return Builder 품절이 아닌 상품으로 좁혀진 쿼리
     */
    public function scopeInStock(Builder $query): Builder
    {
        return $query
            ->where($this->qualifyColumn('sales_status'), '!=', ProductSalesStatus::SOLD_OUT->value)
            ->whereHas('activeOptions', fn (Builder $option) => $option->where('stock_quantity', '>', 0));
    }

    /**
     * 이 상품의 옵션 관계 (color/size 등 가변 옵션 정의).
     *
     * @return HasMany ProductOption 컬렉션 관계
     */
    public function options(): HasMany
    {
        return $this->hasMany(ProductOption::class, 'product_id');
    }

    /**
     * 이 상품의 활성 옵션만 sort_order 정렬로 반환합니다 (`is_active=true`).
     *
     * @return HasMany 활성 ProductOption 컬렉션 관계
     */
    public function activeOptions(): HasMany
    {
        return $this->options()->where('is_active', true)->orderBy('sort_order');
    }

    /**
     * 이 상품의 모든 이미지 관계 (sort_order 정렬).
     *
     * @return HasMany ProductImage 컬렉션 관계
     */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class, 'product_id')->orderBy('sort_order');
    }

    /**
     * 이 상품의 대표 이미지 관계 (`is_thumbnail=true`).
     *
     * @return HasMany 대표 ProductImage 관계
     */
    public function thumbnail(): HasMany
    {
        return $this->images()->where('is_thumbnail', true);
    }

    /**
     * 대표 이미지의 썸네일용 서빙 URL 을 반환합니다 — 목록·og·주문 스냅샷용.
     *
     * 대표 이미지(`is_thumbnail=true`) 가 없으면 첫 번째 이미지로 폴백.
     *
     * 항상 API 서빙 경로(`preview_url`)를 낸다. 공개 자산 디스크(CDN)에 올라간 이미지라도
     * 직접 URL 은 썸네일 파이프(`thumbPreset`·`?size=`)의 대상이 아니라서, 직접 URL 을
     * 내면 목록·og 가 원본 한 장을 그대로 받는다. 원본 파일 자체가 필요한 자리(내보내기)는
     * {@see getThumbnailDownloadUrl()} 을 쓴다.
     *
     * `images` 가 이미 eager load 된 경우(목록 화면)는 로드된 컬렉션에서 고른다. 관계 빌더를
     * 다시 태우면 행마다 쿼리가 1~2회 더 나가 eager load 가 무의미해진다. 로드된 컬렉션은
     * 관계 정의의 `sort_order` 정렬을 그대로 가지므로 선택 결과는 재쿼리와 동일하다.
     *
     * @return string|null 대표 이미지 preview_url(API), 이미지가 없으면 설명 첫 이미지 캐시, 둘 다 없으면 null
     */
    public function getThumbnailUrl(): ?string
    {
        // 상품 이미지가 없으면 설명 첫 내부 이미지 캐시로 폴백 (공개 이슈 #22 동종).
        // 추가 쿼리 없음 — 이미 로드된 속성 읽기만 (쿼리 수 잠금 테스트 준수)
        return $this->pickThumbnailImage()?->preview_url ?? ($this->content_thumbnail_url ?: null);
    }

    /**
     * 대표 이미지의 원본 URL 을 반환합니다 — 내보내기처럼 파일 자체가 필요한 자리용.
     *
     * `download_url` 을 낸다(행 disk 가 직접 URL 을 낼 수 있으면 CDN 주소, 아니면 API 서빙 경로).
     * 대표 이미지 선택 규칙·설명 첫 이미지 폴백은 {@see getThumbnailUrl()} 과 같다.
     *
     * @return string|null 대표 이미지 download_url, 이미지가 없으면 설명 첫 이미지 캐시, 둘 다 없으면 null
     */
    public function getThumbnailDownloadUrl(): ?string
    {
        return $this->pickThumbnailImage()?->download_url ?? ($this->content_thumbnail_url ?: null);
    }

    /**
     * 대표 이미지(없으면 첫 이미지)를 고릅니다.
     *
     * @return ProductImage|null 대표 이미지 모델 또는 이미지가 없으면 null
     */
    protected function pickThumbnailImage(): ?ProductImage
    {
        if ($this->relationLoaded('images')) {
            return $this->images->firstWhere('is_thumbnail', true)
                ?? $this->images->first();
        }

        return $this->images()->where('is_thumbnail', true)->first()
            ?? $this->images()->first();
    }

    /**
     * 이 상품과 카테고리의 다대다 관계 (`ecommerce_product_categories` 피벗, is_primary 포함).
     *
     * @return BelongsToMany Category 다대다 관계
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(
            Category::class,
            'ecommerce_product_categories',
            'product_id',
            'category_id'
        )->withPivot('is_primary');
    }

    /**
     * 이 상품의 대표 카테고리만 반환합니다 (피벗 `is_primary=true`).
     *
     * @return BelongsToMany 대표 Category 다대다 관계
     */
    public function primaryCategory(): BelongsToMany
    {
        return $this->categories()->wherePivot('is_primary', true);
    }

    /**
     * 구매 가능 최소 등급 관계 (등급 전용 상품)
     *
     * @return BelongsTo 등급
     */
    public function minGrade(): BelongsTo
    {
        return $this->belongsTo(MemberGrade::class, 'min_grade_id');
    }

    /**
     * 브랜드 관계
     *
     * @return BelongsTo 브랜드 모델과의 관계
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }

    /**
     * 공통정보 관계
     *
     * @return BelongsTo 공통정보 모델과의 관계
     */
    public function commonInfo(): BelongsTo
    {
        return $this->belongsTo(ProductCommonInfo::class, 'common_info_id');
    }

    /**
     * 고객에게 보일 공통정보를 반환합니다.
     *
     * 「기본값 따라가기」를 켠 상품은 저장된 번호가 아니라 지금의 기본 공통정보를 보인다 — 기본값을 바꾸면 상품도 따라간다.
     * 기본 공통정보가 없으면 없다(null).
     *
     * @return ProductCommonInfo|null 보일 공통정보
     */
    public function effectiveCommonInfo(): ?ProductCommonInfo
    {
        if (! $this->use_default_common_info) {
            return $this->commonInfo;
        }

        return ProductCommonInfo::query()->default()->orderBy('id')->first();
    }

    /**
     * 배송정책 관계
     *
     * @return BelongsTo 배송정책 모델과의 관계
     */
    public function shippingPolicy(): BelongsTo
    {
        return $this->belongsTo(ShippingPolicy::class, 'shipping_policy_id');
    }

    /**
     * 추가옵션 관계
     *
     * @return HasMany 추가옵션 모델과의 관계
     */
    public function additionalOptions(): HasMany
    {
        return $this->hasMany(ProductAdditionalOption::class, 'product_id')
            ->orderBy('sort_order');
    }

    /**
     * 관리자가 직접 고른 관련상품 줄 관계
     *
     * @return HasMany 관련상품 지정 줄과의 관계
     */
    public function manualRelations(): HasMany
    {
        return $this->hasMany(ProductRelation::class, 'product_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * 라벨 할당 관계
     *
     * @return HasMany 라벨 할당 모델과의 관계
     */
    public function labelAssignments(): HasMany
    {
        return $this->hasMany(ProductLabelAssignment::class, 'product_id');
    }

    /**
     * 현재 활성인 라벨 할당만 조회
     *
     * @return HasMany 활성 라벨 할당과의 관계
     */
    public function activeLabelAssignments(): HasMany
    {
        return $this->labelAssignments()->currentlyActive();
    }

    /**
     * 사용자 화면에 보일 라벨 뱃지를 돌려줍니다 (목록·상세·통합검색·찜이 함께 쓰는 단일 판정).
     *
     * 오늘 유효한 연결 중 사용 중인 라벨만, 라벨 순서대로 싣는다. 같은 라벨이 여러 줄로 붙어 있어도 한 번만 나온다.
     * `activeLabelAssignments.label` 을 미리 실은 뒤 부른다.
     *
     * @return array<int, array{slug: string|null, name: string, color: string|null}> 뱃지 목록
     */
    public function publicLabels(): array
    {
        return $this->activeLabelAssignments
            ->map(fn (ProductLabelAssignment $assignment) => $assignment->label)
            ->filter(fn (?ProductLabel $label) => $label !== null && $label->is_active)
            ->unique('id')
            ->sortBy([['sort_order', 'asc'], ['id', 'asc']])
            ->map(fn (ProductLabel $label) => [
                'slug' => $label->slug,
                'name' => $label->getLocalizedName(),
                'color' => $label->color,
            ])
            ->values()
            ->all();
    }

    /**
     * 상품정보제공고시 관계
     *
     * @return HasOne 상품정보제공고시 모델과의 관계
     */
    public function notice(): HasOne
    {
        return $this->hasOne(ProductNotice::class, 'product_id');
    }

    /**
     * 상품 찜 관계
     *
     * @return HasMany 찜 모델과의 관계
     */
    public function wishlists(): HasMany
    {
        return $this->hasMany(ProductWishlist::class, 'product_id');
    }

    /**
     * 현재 로그인 사용자의 찜 관계 (eager loading용)
     *
     * @return HasMany 현재 사용자의 찜 관계
     */
    public function currentUserWishlist(): HasMany
    {
        return $this->hasMany(ProductWishlist::class, 'product_id')
            ->where('user_id', Auth::id());
    }

    /**
     * 상품 리뷰 관계
     *
     * @return HasMany ProductReview 컬렉션 관계
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(ProductReview::class, 'product_id');
    }

    /**
     * 전시중(visible) 리뷰만 조회 (withCount/withAvg eager loading용)
     *
     * @return HasMany 전시중 ProductReview 컬렉션 관계
     */
    public function visibleReviews(): HasMany
    {
        return $this->reviews()->where('status', ReviewStatus::VISIBLE->value);
    }

    /**
     * 검색엔진 색인용 — 직접 카테고리 ID 와 그 모든 상위(ancestor) 카테고리 ID 의 합집합을 반환합니다.
     *
     * Category 의 `path` 필드(예: `"1/5/23"`) 를 분해하여 조상 ID 를 포함시킵니다.
     *
     * @return array<int, int> 직접/상위 카테고리 ID 의 unique 배열
     */
    public function getAllCategoryIds(): array
    {
        $categoryIds = [];

        foreach ($this->categories as $category) {
            // 현재 카테고리 ID
            $categoryIds[] = $category->id;

            // path에서 상위 카테고리 ID 추출 (예: "1/5/23" → [1, 5, 23])
            if (! empty($category->path)) {
                $ancestorIds = array_map('intval', explode('/', $category->path));
                $categoryIds = array_merge($categoryIds, $ancestorIds);
            }
        }

        return array_unique($categoryIds);
    }

    /**
     * 현재 로케일의 상품명을 반환합니다 (다국어 fallback chain 적용).
     *
     * @param  string|null  $locale  반환할 로케일. null 이면 현재 앱 로케일 사용
     * @return string 로케일별 상품명, 누락 시 fallback 로케일/첫 번째 키 순으로 시도
     */
    public function getLocalizedName(?string $locale = null): string
    {
        $locale = $locale ?? app()->getLocale();
        $name = $this->name;

        return LocalizedText::pick($name, $locale);
    }

    /**
     * 현재 로케일의 상세 설명을 반환합니다 (다국어 fallback chain 적용).
     *
     * @param  string|null  $locale  반환할 로케일. null 이면 현재 앱 로케일 사용
     * @return string|null 로케일별 상세 설명, description 이 비어있으면 null
     */
    public function getLocalizedDescription(?string $locale = null): ?string
    {
        if (empty($this->description)) {
            return null;
        }

        $locale = $locale ?? app()->getLocale();
        $desc = $this->description;

        return LocalizedValue::pick($desc, $locale);
    }

    /**
     * 현재 로케일의 옵션 그룹 반환
     *
     * @param  string|null  $locale  로케일 (null이면 현재 로케일)
     * @return array 로컬라이즈된 옵션 그룹 배열
     */
    public function getLocalizedOptionGroups(?string $locale = null): array
    {
        $locale = $locale ?? app()->getLocale();
        $groups = $this->option_groups;

        if (! is_array($groups) || empty($groups)) {
            return [];
        }

        $result = [];
        foreach ($groups as $group) {
            $name = $group['name'] ?? '';
            $values = $group['values'] ?? [];

            // name이 다국어 객체인 경우
            $localizedName = is_array($name) ? LocalizedText::pick($name, $locale) : $name;

            // values가 다국어 객체 배열인 경우
            $localizedValues = [];
            foreach ($values as $value) {
                $localizedValues[] = is_array($value) ? LocalizedText::pick($value, $locale) : $value;
            }

            $result[] = [
                'name' => $localizedName,
                'values' => $localizedValues,
            ];
        }

        return $result;
    }

    /**
     * 옵션 그룹을 API 응답용으로 변환 (다국어 원본 + localized 필드 포함)
     *
     * @param  string|null  $locale  로케일 (null이면 현재 로케일)
     * @return array API 응답용 옵션 그룹 배열
     */
    public function getOptionGroupsForApi(?string $locale = null): array
    {
        $locale = $locale ?? app()->getLocale();
        $groups = $this->option_groups;

        if (! is_array($groups) || empty($groups)) {
            return [];
        }

        $result = [];
        foreach ($groups as $group) {
            $name = $group['name'] ?? '';
            $values = $group['values'] ?? [];

            // name_localized
            $nameLocalized = is_array($name) ? LocalizedText::pick($name, $locale) : $name;

            // values_localized
            $valuesLocalized = [];
            foreach ($values as $value) {
                $valuesLocalized[] = is_array($value) ? LocalizedText::pick($value, $locale) : $value;
            }

            $result[] = [
                'name' => $name,
                'name_localized' => $nameLocalized,
                'values' => $values,
                'values_localized' => $valuesLocalized,
            ];
        }

        return $result;
    }

    /**
     * 옵션 재고 합계를 계산합니다.
     *
     * 옵션이 있는 상품(`has_options=true`)은 활성 옵션 재고 합계를, 그 외는 상품 자체 재고를 반환.
     *
     * @return int 옵션 재고 합 또는 단일 재고 수량
     */
    public function calculateOptionStockSum(): int
    {
        // 옵션 없는 상품도 기본 옵션 한 개가 재고를 갖는다. 옵션 행이 아예 없을 때만 상품 재고 칸을 그대로 쓴다
        if (! $this->has_options && ! $this->options()->exists()) {
            return $this->stock_quantity;
        }

        return (int) $this->options()->where('is_active', true)->sum('stock_quantity');
    }

    /**
     * 상품 본체 재고 와 옵션 재고 합이 일치하는지 검증합니다.
     *
     * 옵션 없는 상품은 항상 true. 옵션 있는 상품은 합산이 상품 재고와 같아야 true.
     *
     * @return bool 일치하면 true
     */
    public function isStockConsistent(): bool
    {
        if (! $this->has_options) {
            return true;
        }

        return $this->stock_quantity === $this->calculateOptionStockSum();
    }

    /**
     * 현재 재고가 안전재고 임계값 이하인지 검사합니다.
     *
     * @return bool stock_quantity <= safe_stock_quantity 면 true
     */
    public function isBelowSafeStock(): bool
    {
        return $this->stock_quantity <= $this->safe_stock_quantity;
    }

    /**
     * 상품이 현재 구매 가능한 상태인지 반환합니다.
     *
     * 담기/합계/체크아웃의 판매상태 판정을 한 곳으로 통일하는 단일 기준(SSoT).
     * 판매중(on_sale) + 전시중(visible) + 전화 문의 상품이 아님 — 세 조건을 모두 만족해야 구매 가능합니다.
     *
     * @return bool 판매중(on_sale) + 전시중(visible) 이고 전화 문의 상품이 아니면 true
     */
    public function isPurchasable(): bool
    {
        return $this->sales_status === ProductSalesStatus::ON_SALE
            && $this->display_status === ProductDisplayStatus::VISIBLE
            && ! $this->is_phone_inquiry;
    }

    /**
     * 살 수 없는 이유를 구매 불가 안내(`unavailable_items[].reason`)의 값으로 돌려줍니다.
     *
     * 판매·전시 상태가 먼저다 — 판매중지된 전화 문의 상품에 「전화로 문의하라」고 안내하지 않는다.
     *
     * @return string|null `status`(판매·전시 상태), `phone_inquiry`(전화 문의 상품), 살 수 있으면 null
     */
    public function purchaseBlockReason(): ?string
    {
        if ($this->isPurchasable()) {
            return null;
        }

        return $this->sales_status === ProductSalesStatus::ON_SALE && $this->display_status === ProductDisplayStatus::VISIBLE
            ? 'phone_inquiry'
            : 'status';
    }

    /**
     * 이 상품이 사용자 상품 목록에 실리는 상태인지 반환합니다.
     *
     * 이미 읽어 온 상품 묶음(쿠폰 적용 상품 등)을 화면에 이름으로 낼 때 쓴다. 판정은 쿼리 스코프
     * {@see self::scopeListable()} 과 같다 — 전시 중이고 판매중지가 아니다.
     *
     * @return bool 전시 중이고 판매중지가 아니면 true
     */
    public function isListable(): bool
    {
        return $this->display_status === ProductDisplayStatus::VISIBLE
            && $this->sales_status !== ProductSalesStatus::SUSPENDED;
    }

    /**
     * 정가 대비 판매가의 할인율(%) 을 소수 1자리로 반환합니다.
     *
     * @return float 할인율(%) — 정가가 0 이하면 0
     */
    public function getDiscountRate(): float
    {
        if ($this->list_price <= 0) {
            return 0;
        }

        return round((1 - $this->selling_price / $this->list_price) * 100, 1);
    }

    /**
     * 주문 스냅샷용 배열 반환
     *
     * 주문 생성 시점의 상품 정보를 스냅샷으로 저장하기 위한 데이터
     *
     * @return array 스냅샷 데이터
     */
    public function toSnapshotArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'product_code' => $this->product_code,
            'sku' => $this->sku,
            'brand_id' => $this->brand_id,
            'list_price' => $this->list_price,
            'selling_price' => $this->selling_price,
            'currency_code' => $this->currency_code,
            'stock_quantity' => $this->stock_quantity,
            'tax_status' => $this->tax_status?->value,
            'tax_rate' => $this->tax_rate,
            'has_options' => $this->has_options,
            'option_groups' => $this->option_groups,
            'thumbnail_url' => $this->getThumbnailUrl(),
        ];
    }

    // ─── FulltextSearchable 구현 ─────────────────────────

    /**
     * FULLTEXT 검색 대상 컬럼 목록을 반환합니다.
     *
     * @return array<string>
     */
    public function searchableColumns(): array
    {
        return ['name', 'description'];
    }

    /**
     * 컬럼별 검색 가중치를 반환합니다.
     *
     * @return array<string, float>
     */
    public function searchableWeights(): array
    {
        return [
            'name' => 2.0,
            'description' => 1.0,
        ];
    }

    /**
     * 검색 인덱스용 배열을 반환합니다.
     *
     * @return array<string, mixed>
     */
    public function toSearchableArray(): array
    {
        return [
            'name' => $this->name,
            'description' => $this->description,
        ];
    }

    /**
     * MySQL FULLTEXT 엔진에서는 인덱스 업데이트가 불필요합니다.
     *
     * @return bool 인덱스 갱신 필요 여부 (항상 false)
     */
    public function searchIndexShouldBeUpdated(): bool
    {
        $default = config('scout.driver') !== 'mysql-fulltext';

        return HookManager::applyFilters(
            'sirsoft-ecommerce.search.product.index_should_update',
            $default,
            $this
        );
    }
}
