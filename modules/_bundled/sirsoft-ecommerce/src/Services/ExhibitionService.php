<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Contracts\Extension\CacheInterface;
use App\Extension\HookManager;
use App\Helpers\PermissionHelper;
use App\Seo\BotDetector;
use App\Support\AssetUrl;
use App\Support\LocalizedValue;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Sirsoft\Ecommerce\Enums\ContentMediaOwnerType;
use Modules\Sirsoft\Ecommerce\Enums\ExhibitionSectionType;
use Modules\Sirsoft\Ecommerce\Http\Resources\DownloadableCouponResource;
use Modules\Sirsoft\Ecommerce\Http\Resources\ProductListResource;
use Modules\Sirsoft\Ecommerce\Models\Exhibition;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionSection;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CouponRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExhibitionDiscountRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExhibitionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExhibitionSectionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\Exhibition\ExhibitionContentCompiler;
use Modules\Sirsoft\Ecommerce\Support\BaseMoney;
use Modules\Sirsoft\Ecommerce\Support\EcommerceScreenUrl;
use Modules\Sirsoft\Ecommerce\Traits\ReappliesPermissionScope;

/**
 * 기획전 서비스
 *
 * 관리자 저장(머리 정보·탭·구역·구역의 상품/쿠폰·이미지 연결·본문 스타일 가두기·본문 미디어)과 사용자 조회
 * (목록 카드·상세·탭 구역·더보기·스타일 파일·조회수)를 맡는다. 검증은 요청 클래스가 한다.
 *
 * 저장 순서: 탭 만들기·고치기 → 구역 만들기·고치기(새 탭 ID 로) → 구역의 상품·쿠폰 갈아 끼우기 → 빠진 구역 지우기
 * (이미지 파일·연결까지) → 빠진 탭 지우기. 구역을 먼저 옮긴 뒤 탭을 지워야 「탭 사용 끔」으로 공통으로 옮긴 구역이
 * 탭 삭제와 함께 사라지지 않는다.
 */
class ExhibitionService
{
    /** @var array<int, array<string, mixed>|null> 이번 저장의 구역 할인 입력 */
    private array $sectionDiscounts = [];

    use ReappliesPermissionScope;

    /** 같은 방문자의 조회를 다시 세지 않는 시간 (초) */
    private const VIEW_DEDUPE_SECONDS = 86400;

    /** 목록 카드의 대표 상품 수 */
    private const PREVIEW_PRODUCT_COUNT = 3;

    /**
     * 기획전 서비스가 쓰는 저장소·하위 서비스를 주입받습니다.
     *
     * @param  ExhibitionRepositoryInterface  $repository  기획전 저장소
     * @param  ExhibitionSectionRepositoryInterface  $sections  기획전 구성 저장소
     * @param  ExhibitionImageService  $images  기획전 이미지 서비스
     * @param  ExhibitionContentCompiler  $compiler  본문 정화·스타일 가두기
     * @param  ProductRepositoryInterface  $products  상품 저장소
     * @param  CouponRepositoryInterface  $coupons  쿠폰 저장소
     */
    public function __construct(
        protected ExhibitionRepositoryInterface $repository,
        protected ExhibitionSectionRepositoryInterface $sections,
        protected ExhibitionImageService $images,
        protected ExhibitionContentCompiler $compiler,
        protected ProductRepositoryInterface $products,
        protected CouponRepositoryInterface $coupons,
    ) {}

    // ─── 관리자 ─────────────────────────────────────

    /**
     * 관리자 목록을 조회합니다.
     *
     * @param  array<string, mixed>  $filters  필터
     * @return LengthAwarePaginator 페이지 결과
     */
    public function getList(array $filters): LengthAwarePaginator
    {
        HookManager::doAction('sirsoft-ecommerce.exhibition.before_list', $filters);

        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 20)));
        $result = $this->repository->paginateForAdmin($filters, $perPage);

        HookManager::doAction('sirsoft-ecommerce.exhibition.after_list', $result, $filters);

        return $result;
    }

    /**
     * 관리자 상세(수정 폼)용으로 기획전을 구성과 함께 읽습니다.
     *
     * @param  int  $id  기획전 ID
     * @return Exhibition|null 기획전 (tabs·sections·images 관계 채움)
     */
    public function find(int $id): ?Exhibition
    {
        $exhibition = $this->repository->findById($id, ['category', 'images']);
        if ($exhibition === null) {
            return null;
        }

        $this->assertWithinScope($exhibition, 'sirsoft-ecommerce.exhibitions.read');

        // 응답의 `products_count` 는 목록과 같은 집계(연결 상품 줄 수)다 — 세지 않으면 상세·저장 응답에 늘 0 이 나간다.
        $exhibition->loadCount('productLinks');
        $exhibition->setRelation('tabs', $this->sections->tabsFor($exhibition->id));
        $exhibition->setRelation('sections', $this->sections->sectionsFor($exhibition->id));

        return $exhibition;
    }

    /**
     * 기획전을 만듭니다.
     *
     * @param  array<string, mixed>  $data  검증된 저장 본문
     * @return array{exhibition: Exhibition, dropped_styles: int} 만든 기획전과 정책으로 빠진 스타일 수
     */
    public function create(array $data): array
    {
        HookManager::doAction('sirsoft-ecommerce.exhibition.before_create', $data);
        $data = HookManager::applyFilters('sirsoft-ecommerce.exhibition.filter_create_data', $data);

        $dropped = 0;
        $exhibition = DB::transaction(function () use ($data, &$dropped) {
            $exhibition = $this->repository->create([...$this->headerFields($data), 'created_by' => Auth::id()]);

            if (! empty($data['image_temp_key'])) {
                $this->images->linkTempImages((string) $data['image_temp_key'], (int) $exhibition->id);
            }

            $this->sectionDiscounts = [];
            $dropped = $this->saveComposition($exhibition, $data);
            app(ExhibitionDiscountService::class)->saveFromPayload($exhibition, $data, $this->sectionDiscounts);

            return $exhibition;
        });

        HookManager::doAction('sirsoft-ecommerce.exhibition.after_create', $exhibition);

        return ['exhibition' => $exhibition, 'dropped_styles' => $dropped];
    }

    /**
     * 기획전을 고칩니다.
     *
     * @param  Exhibition  $exhibition  기획전
     * @param  array<string, mixed>  $data  검증된 저장 본문
     * @return array{exhibition: Exhibition, dropped_styles: int} 고친 기획전과 정책으로 빠진 스타일 수
     */
    public function update(Exhibition $exhibition, array $data): array
    {
        $this->assertWithinScope($exhibition, 'sirsoft-ecommerce.exhibitions.update');

        HookManager::doAction('sirsoft-ecommerce.exhibition.before_update', $exhibition, $data);
        $snapshot = $exhibition->toArray();
        $data = HookManager::applyFilters('sirsoft-ecommerce.exhibition.filter_update_data', $data, $exhibition);

        $dropped = 0;
        $exhibition = DB::transaction(function () use ($exhibition, $data, &$dropped) {
            $exhibition = $this->repository->update($exhibition, $this->headerFields($data));

            if (! empty($data['image_temp_key'])) {
                $this->images->linkTempImages((string) $data['image_temp_key'], (int) $exhibition->id);
            }

            $this->sectionDiscounts = [];
            $dropped = $this->saveComposition($exhibition, $data);
            app(ExhibitionDiscountService::class)->saveFromPayload($exhibition, $data, $this->sectionDiscounts);

            return $exhibition->refresh();
        });

        // 바뀐 기획전 id 와 이전 상태 스냅샷 — 나중에 기획전 할인 캐시를 비울 때 이 훅을 구독한다(D15)
        HookManager::doAction('sirsoft-ecommerce.exhibition.after_update', $exhibition, $snapshot);

        return ['exhibition' => $exhibition, 'dropped_styles' => $dropped];
    }

    /**
     * 기획전을 지웁니다 — 이미지 파일·행 → 상품·쿠폰 연결 → 구역 → 탭 → 본문 미디어 → 본체 순으로 명시적으로.
     *
     * @param  Exhibition  $exhibition  기획전
     * @return void 반환값 없음
     */
    public function delete(Exhibition $exhibition): void
    {
        $this->assertWithinScope($exhibition, 'sirsoft-ecommerce.exhibitions.delete');

        HookManager::doAction('sirsoft-ecommerce.exhibition.before_delete', $exhibition);
        $snapshot = $exhibition->toArray();
        $id = (int) $exhibition->id;

        DB::transaction(fn () => $this->purge($exhibition));

        HookManager::doAction('sirsoft-ecommerce.exhibition.after_delete', $id, $snapshot);
    }

    /**
     * 고른 기획전들의 노출 여부를 한 번에 바꿉니다 (목록의 일괄 노출).
     *
     * 값이 이미 같은 기획전은 건드리지 않는다 — 바뀐 기획전만 after 훅의 `changedIds` 로 넘겨 활동 로그·캐시가 그것만 본다.
     *
     * @param  array<int, int>  $ids  기획전 ID 목록 (요청 검증에서 존재 확인)
     * @param  bool  $isVisible  노출 여부
     * @return int 실제로 바뀐 기획전 수
     */
    public function bulkUpdateVisibility(array $ids, bool $isVisible): int
    {
        $targets = $this->repository->findByIds($ids);
        $this->assertAllWithinScope($targets, 'sirsoft-ecommerce.exhibitions.update');

        HookManager::doAction('sirsoft-ecommerce.exhibition.before_bulk_update', $ids, ['is_visible' => $isVisible]);

        $changedIds = $targets->filter(fn (Exhibition $e) => (bool) $e->is_visible !== $isVisible)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        $snapshots = $targets->keyBy('id')->map(fn (Exhibition $e) => $e->toArray())->all();

        $count = DB::transaction(fn () => $this->repository->updateVisibility($ids, $isVisible));

        HookManager::doAction('sirsoft-ecommerce.exhibition.after_bulk_update', $changedIds, ['is_visible' => $isVisible], $snapshots);

        return $count;
    }

    /**
     * 고른 기획전들을 지웁니다 (목록의 일괄 삭제) — 하나씩 단건 삭제와 같은 정리(이미지·구역·탭·연결·본문 미디어·본체)를
     * 한 트랜잭션 안에서 한다. 중간에 하나라도 실패하면 모두 되돌린다.
     *
     * 단건 훅(before/after_delete)이 아니라 일괄 훅을 한 번 낸다 — 활동 로그는 리스너가 기획전마다 한 줄씩 남긴다.
     *
     * @param  array<int, int>  $ids  기획전 ID 목록 (요청 검증에서 존재 확인)
     * @return int 지운 기획전 수
     */
    public function bulkDelete(array $ids): int
    {
        $targets = $this->repository->findByIds($ids);
        $this->assertAllWithinScope($targets, 'sirsoft-ecommerce.exhibitions.delete');

        HookManager::doAction('sirsoft-ecommerce.exhibition.before_bulk_delete', $targets);
        $snapshots = $targets->keyBy('id')->map(fn (Exhibition $e) => $e->toArray())->all();

        DB::transaction(function () use ($targets) {
            foreach ($targets as $exhibition) {
                $this->purge($exhibition);
            }
        });

        $deletedIds = $targets->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        HookManager::doAction('sirsoft-ecommerce.exhibition.after_bulk_delete', $deletedIds, $snapshots);

        return count($deletedIds);
    }

    /**
     * 기획전 하나와 딸린 것을 지웁니다 — 이미지 파일·행 → 상품·쿠폰 연결·구역·탭 → 본문 미디어 → 본체 순.
     * 단건·일괄 삭제가 같은 정리를 쓰도록 한곳에 둔다(트랜잭션은 부르는 쪽이 연다).
     *
     * @param  Exhibition  $exhibition  기획전
     * @return void 반환값 없음
     */
    private function purge(Exhibition $exhibition): void
    {
        $id = (int) $exhibition->id;
        $this->images->deleteForExhibition($id);
        app(ExhibitionDiscountRepositoryInterface::class)->deleteForExhibition($id);
        $this->sections->deleteAllForExhibition($id);
        app(ContentMediaPurger::class)->purgeForOwner(ContentMediaOwnerType::Exhibition, $id);
        $this->repository->delete($exhibition);
    }

    /**
     * 관리자 목록의 「주소 복사」에 쓸 사용자 화면 주소를 만듭니다.
     *
     * @param  Exhibition  $exhibition  기획전
     * @return string 사이트 절대 주소
     */
    public function siteUrl(Exhibition $exhibition): string
    {
        return EcommerceScreenUrl::exhibition((string) $exhibition->slug, absolute: true);
    }

    /**
     * 관리자 수정 화면용 본문을 되살립니다 — 원문 스타일과 접두사 없는 class.
     *
     * @param  ExhibitionSection  $section  본문 구역
     * @return array<string, string> 로케일 => HTML
     */
    public function restoreContent(ExhibitionSection $section): array
    {
        return $this->compiler->restore($section->content, $section->source_css);
    }

    // ─── 사용자 ─────────────────────────────────────

    /**
     * 사용자 기획전 목록을 조회합니다 — 카드마다 대표 상품 3개를 실는다.
     *
     * @param  int|null  $categoryId  기획전 분류 ID
     * @param  int  $perPage  페이지당 개수
     * @return LengthAwarePaginator 페이지 결과 (항목에 preview_products 관계)
     */
    public function getPublicList(?int $categoryId, int $perPage): LengthAwarePaginator
    {
        HookManager::doAction('sirsoft-ecommerce.exhibition.before_public_list', $categoryId);

        $page = $this->repository->paginatePublic($categoryId, $perPage);

        foreach ($page->getCollection() as $exhibition) {
            $exhibition->setRelation('previewProducts', $this->previewProducts($exhibition));
        }
        // 대표 상품의 판매가 할인 견적 — 같은 상품이 여러 기획전에 걸려도 규칙은 한 번에 읽는다
        app(ProductService::class)->attachPriceQuotes($page->getCollection()->flatMap(fn (Exhibition $exhibition) => $exhibition->previewProducts));

        $page = HookManager::applyFilters('sirsoft-ecommerce.exhibition.filter_public_list_result', $page);
        HookManager::doAction('sirsoft-ecommerce.exhibition.after_public_list', $page);

        return $page;
    }

    /**
     * 사용자에게 보이는 기획전을 주소 식별자로 찾습니다.
     *
     * @param  string  $slug  주소 식별자
     * @return Exhibition|null 기획전 (보이지 않으면 null)
     */
    public function findPublicBySlug(string $slug): ?Exhibition
    {
        return $this->repository->findPublicBySlug($slug);
    }

    /**
     * 사용자 상세 응답을 만듭니다 — 공통 구역과 고른 탭(없으면 첫 탭)의 구역, 이동 줄.
     *
     * @param  Exhibition  $exhibition  보이는 기획전
     * @param  int|null  $tabId  고른 탭 ID
     * @param  Request  $request  요청 (보는 회원·로케일)
     * @return array<string, mixed> 상세 값
     */
    public function getPublicDetail(Exhibition $exhibition, ?int $tabId, Request $request): array
    {
        $tabs = $this->sections->tabsFor($exhibition->id);
        $all = $this->sections->sectionsFor($exhibition->id);
        $activeTabId = $this->resolveTab($tabs, $tabId);

        $common = $all->filter(fn (ExhibitionSection $s) => $s->exhibition_tab_id === null)->values();
        $tabbed = $activeTabId === null ? collect() : $all->filter(fn (ExhibitionSection $s) => $s->exhibition_tab_id === $activeTabId)->values();
        $counts = $this->products->countExhibitionSectionProducts($all->where('type', ExhibitionSectionType::PRODUCTS)->pluck('id')->all());

        $commonPayload = $this->withSectionDiscountRates($this->sectionsPayload($common, $counts, $request), $exhibition, $request);
        $tabPayload = $this->withSectionDiscountRates($this->sectionsPayload($tabbed, $counts, $request), $exhibition, $request);

        $images = $exhibition->relationLoaded('images') ? $exhibition->images : $exhibition->images()->get();
        $bannerPc = $images->firstWhere('collection', 'banner_pc');
        $bannerMobile = $images->firstWhere('collection', 'banner_mobile');
        $hasStyle = $all->contains(fn (ExhibitionSection $s) => $s->type === ExhibitionSectionType::CONTENT && ! empty(array_filter((array) $s->content_css)));
        $locale = app()->getLocale();

        return [
            'banner_pc_url' => $bannerPc?->download_url,
            'banner_mobile_url' => ($bannerMobile ?? $bannerPc)?->download_url,
            'stylesheet_url' => $hasStyle
                ? AssetUrl::basePrefix().'/api/modules/sirsoft-ecommerce/exhibitions/'.rawurlencode((string) $exhibition->slug).'/style.css?v='.(int) $exhibition->style_version.'&locale='.rawurlencode($locale)
                : null,
            'tabs' => $tabs->map(fn ($tab) => ['id' => (int) $tab->id, 'name' => $tab->getLocalizedName()])->values()->all(),
            'active_tab_id' => $activeTabId,
            'sections' => $commonPayload,
            'tab_sections' => $tabPayload,
            'nav' => $this->nav($tabs->isNotEmpty(), $commonPayload, $tabPayload),
            // 머리 배지 「기획전 할인 최대 N%」 — 보는 사람 기준, 할인 꺼짐·기간 밖이면 null
            'discount_badge_rate' => $this->discountBadgeRate($exhibition, $request),
            ...$this->discountBadgeAmount($exhibition, $request),
        ];
    }

    /**
     * 보는 사람에게 적용되는 기획전 할인율의 최댓값 — 기본 표와 묶음 덮어쓰기 표를 함께 보고, 표마다 보는 사람의
     * 등급 줄(없으면 「기본」 줄)을 고른다. 할인이 꺼졌거나 할인 기간 밖인 표는 빼고, 남는 것이 없거나 0 이면 null.
     *
     * 상품별 공통 조건(대상·시기·주문)은 보지 않는다 — 머리 배지는 「최대」 안내이고 실제 금액은 상품 카드 견적(S30)이 정한다.
     *
     * @param  Exhibition  $exhibition  기획전
     * @param  Request  $request  요청 (보는 회원)
     * @return float|int|null 최대 할인율(%)
     */
    private function discountBadgeRate(Exhibition $exhibition, Request $request): float|int|null
    {
        $max = 0.0;
        foreach ($this->activeDiscountRates($exhibition, $request) as $row) {
            if ($row !== null && $row['discount_type'] === 'rate') {
                $max = max($max, $row['value']);
            }
        }

        return $this->presentRate($max);
    }

    /**
     * 보는 사람에게 적용되는 기획전 정액 할인(1개당)의 최댓값 (정액은 금액으로 보인다).
     *
     * 율 줄은 `discount_badge_rate` 가, 정액 줄은 이 값이 맡는다(줄마다 율·정액을 섞을 수 있다). 없으면 둘 다 null.
     *
     * @param  Exhibition  $exhibition  기획전
     * @param  Request  $request  요청 (보는 회원)
     * @return array{discount_badge_amount: int|null, discount_badge_amount_formatted: string|null} 최대 정액·표기
     */
    private function discountBadgeAmount(Exhibition $exhibition, Request $request): array
    {
        $max = 0.0;
        foreach ($this->activeDiscountRates($exhibition, $request) as $row) {
            if ($row !== null && $row['discount_type'] === 'fixed') {
                $max = max($max, $row['value']);
            }
        }

        return $this->presentAmount($max, 'discount_badge_amount');
    }

    /**
     * 정액 할인액을 응답 값으로 바꿉니다 — 0 이하면 null, 표기는 쇼핑몰 기준통화.
     *
     * @param  float  $amount  1개당 정액 (기준통화)
     * @param  string  $key  응답 키 (표기는 `{key}_formatted`)
     * @return array<string, int|float|string|null> 금액·표기
     */
    private function presentAmount(float $amount, string $key): array
    {
        if ($amount <= 0) {
            return [$key => null, $key.'_formatted' => null];
        }
        $currency = app(CurrencyConversionService::class);

        $amount = BaseMoney::forBaseCurrency(null, $currency)->floor($amount);

        return [$key => $amount, $key.'_formatted' => $currency->formatPrice($amount, $currency->getDefaultCurrency())];
    }

    /**
     * 상품 묶음 구역마다 보는 사람에게 적용되는 기획전 할인율을 싣습니다.
     *
     * 할인 엔진(ExhibitionDiscountRuleProvider)과 같은 순서로 고른다 — 구역 덮어쓰기 표가 있으면 그 표, 없으면 기획전 기본 표.
     * 고른 표가 꺼졌거나 기간 밖이면 null(기본 표로 내려가지 않는다). 상품별 공통 조건은 보지 않는다(안내 문구, 금액은 카드 견적).
     *
     * @param  array<int, array<string, mixed>>  $payload  구역 공개 값 목록
     * @param  Exhibition  $exhibition  기획전
     * @param  Request  $request  요청 (보는 회원)
     * @return array<int, array<string, mixed>> 상품 묶음 구역에 discount_rate·discount_amount(·_formatted) 를 더한 목록
     */
    private function withSectionDiscountRates(array $payload, Exhibition $exhibition, Request $request): array
    {
        $rates = $this->activeDiscountRates($exhibition, $request, true);

        return array_map(function (array $item) use ($rates) {
            if (($item['type'] ?? null) !== ExhibitionSectionType::PRODUCTS->value) {
                return $item;
            }
            $key = array_key_exists((string) $item['id'], $rates) ? (string) $item['id'] : 'base';
            $row = $rates[$key] ?? null;
            // 고른 줄이 율이면 discount_rate, 1개당 정액이면 discount_amount(금액으로 보인다) — 다른 쪽은 null
            $item['discount_rate'] = $this->presentRate($row !== null && $row['discount_type'] === 'rate' ? $row['value'] : 0.0);
            $item += $this->presentAmount($row !== null && $row['discount_type'] === 'fixed' ? $row['value'] : 0.0, 'discount_amount');

            return $item;
        }, $payload);
    }

    /**
     * 기획전 할인 표마다 보는 사람의 할인 줄을 구합니다 — 등급 줄(없으면 「기본」 줄). 키는 구역 ID, 기본 표는 'base'.
     * 줄은 율 또는 1개당 정액이다(ExhibitionDiscount::ruleFor).
     *
     * @param  Exhibition  $exhibition  기획전
     * @param  Request  $request  요청 (보는 회원)
     * @param  bool  $keepInactive  꺼졌거나 기간 밖인 표도 null 로 남길지 (구역이 기본 표로 내려가지 않게)
     * @return array<string, array{discount_type: string, value: float, max_discount_amount: float|null, grade_id: int|null}|null> 표 키 => 할인 줄 (없으면 null)
     */
    private function activeDiscountRates(Exhibition $exhibition, Request $request, bool $keepInactive = false): array
    {
        $userId = Auth::guard('sanctum')->id() ?? $request->user()?->id;
        // 「상품 화면에 내 등급가 표시」(member_grade.show_grade_price)를 끄면 상품 가격(PriceQuoteService)과 같이 비회원 기준으로 보인다
        $showGradePrice = (bool) module_setting('sirsoft-ecommerce', 'member_grade.show_grade_price', true);
        $gradeId = $userId !== null && $showGradePrice ? app(MemberGradeService::class)->gradeOf((int) $userId)?->id : null;
        $now = now();
        $rates = [];
        foreach (app(ExhibitionDiscountRepositoryInterface::class)->forExhibition((int) $exhibition->id) as $discount) {
            $discount->setRelation('exhibition', $exhibition);
            $key = $discount->exhibition_section_id !== null ? (string) $discount->exhibition_section_id : 'base';
            if (! $discount->isActiveAt($now)) {
                if ($keepInactive) {
                    $rates[$key] = null;
                }

                continue;
            }
            $rates[$key] = $discount->ruleFor($gradeId !== null ? (int) $gradeId : null);
        }

        return $rates;
    }

    /**
     * 할인율을 응답 값으로 바꿉니다 — 0 이하면 null, 정수면 int.
     *
     * @param  float  $rate  할인율
     * @return float|int|null 응답 값
     */
    private function presentRate(float $rate): float|int|null
    {
        if ($rate <= 0) {
            return null;
        }

        return floor($rate) === $rate ? (int) $rate : $rate;
    }

    /**
     * 다른 탭을 눌렀을 때의 탭 구역과 이동 줄을 만듭니다 (조회수를 올리지 않는다).
     *
     * @param  Exhibition  $exhibition  보이는 기획전
     * @param  int  $tabId  탭 ID
     * @param  Request  $request  요청
     * @return array<string, mixed>|null 탭 구역 값 (이 기획전의 탭이 아니면 null)
     */
    public function getPublicTabSections(Exhibition $exhibition, int $tabId, Request $request): ?array
    {
        $tabs = $this->sections->tabsFor($exhibition->id);
        if (! $tabs->contains('id', $tabId)) {
            return null;
        }

        $all = $this->sections->sectionsFor($exhibition->id);
        $tabbed = $all->filter(fn (ExhibitionSection $s) => $s->exhibition_tab_id === $tabId)->values();
        $counts = $this->products->countExhibitionSectionProducts($tabbed->where('type', ExhibitionSectionType::PRODUCTS)->pluck('id')->all());
        $payload = $this->withSectionDiscountRates($this->sectionsPayload($tabbed, $counts, $request), $exhibition, $request);

        return [
            'active_tab_id' => $tabId,
            'tab_sections' => $payload,
            'nav' => $this->nav(true, [], $payload),
        ];
    }

    /**
     * 「더보기」로 상품 묶음의 다음 상품을 이어 받습니다.
     *
     * @param  Exhibition  $exhibition  보이는 기획전
     * @param  int  $sectionId  구역 ID
     * @param  int  $offset  건너뛸 수
     * @param  int  $limit  최대 개수
     * @return array{products: \Illuminate\Database\Eloquent\Collection, has_more: bool, products_count: int}|null 결과 (이 기획전의 상품 묶음이 아니면 null)
     */
    public function getPublicSectionProducts(Exhibition $exhibition, int $sectionId, int $offset, int $limit): ?array
    {
        $section = $this->sections->findSection((int) $exhibition->id, $sectionId);
        if ($section === null || $section->type !== ExhibitionSectionType::PRODUCTS) {
            return null;
        }

        $total = $this->products->countExhibitionSectionProducts([$sectionId])[$sectionId] ?? 0;
        $products = $this->products->getExhibitionSectionProducts($sectionId, $offset, $limit);
        app(ProductService::class)->attachPublicListViewerContext($products);

        return [
            'products' => $products,
            'has_more' => $offset + $products->count() < $total,
            'products_count' => $total,
        ];
    }

    /**
     * 스타일 파일 본문을 만듭니다 — 보이는 기획전의 모든 본문 구역 가둔 스타일을 그 로케일로 이어 붙인다.
     *
     * @param  Exhibition  $exhibition  보이는 기획전
     * @param  string|null  $locale  로케일 (null 이면 현재 로케일)
     * @return string CSS
     */
    public function getPublicStylesheet(Exhibition $exhibition, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $parts = [];

        foreach ($this->sections->sectionsFor($exhibition->id, false) as $section) {
            if ($section->type !== ExhibitionSectionType::CONTENT || empty($section->content_css)) {
                continue;
            }
            $css = LocalizedValue::pick($section->content_css, $locale);
            if (is_string($css) && trim($css) !== '') {
                // 가둔 스타일이 음수 여백·absolute 로 구역 밖을 덮지 않게 감싸개를 기준 상자로 만든다(같은 출처 스타일 파일 본문)
                $parts[] = '.'.$section->scopeClass().'{position:relative;overflow:hidden}';
                $parts[] = $css;
            }
        }

        return implode("\n", $parts);
    }

    /**
     * 공개 상세 조회 때 조회수를 1 올립니다 — 같은 방문자(회원 id, 비회원은 IP)는 24시간에 한 번, 검색 봇은 세지 않는다.
     *
     * @param  Exhibition  $exhibition  기획전
     * @param  Request  $request  요청
     * @return bool 올렸으면 true
     */
    public function recordView(Exhibition $exhibition, Request $request): bool
    {
        if (app(BotDetector::class)->isBot($request)) {
            return false;
        }

        $userId = Auth::guard('sanctum')->id() ?? $request->user()?->id;
        $visitor = $userId !== null ? 'u'.$userId : 'ip'.sha1((string) $request->ip());

        // 같은 방문자 열쇠가 남아 있으면 세지 않는다 — 열쇠는 24시간 뒤 만료된다(캐시 드라이버의 만료 정리)
        $cache = app(CacheInterface::class);
        $dedupeKey = 'exhibition_view.'.$exhibition->id.'.'.$visitor;
        if ($cache->has($dedupeKey)) {
            return false;
        }
        $cache->put($dedupeKey, 1, self::VIEW_DEDUPE_SECONDS);

        $this->repository->incrementViewCount((int) $exhibition->id);
        $exhibition->view_count = (int) $exhibition->view_count + 1;

        return true;
    }

    /**
     * 상품마다 그 상품이 들어 있는, 노출이 켜진 진행 중 기획전 ID 를 찾습니다 (기획전 할인 확장 대비, D15 — 이번 호출처 없음).
     *
     * @param  array<int, int>  $productIds  상품 ID
     * @return array<int, array<int, int>> 상품 ID => 기획전 ID 목록
     */
    public function ongoingFor(array $productIds): array
    {
        return $this->repository->ongoingExhibitionIdsByProduct($productIds);
    }

    // ─── 내부 ─────────────────────────────────────

    /**
     * 저장 본문에서 기획전 머리 칸만 골라 냅니다.
     *
     * @param  array<string, mixed>  $data  저장 본문
     * @return array<string, mixed> 칸 값
     */
    private function headerFields(array $data): array
    {
        $fields = [];
        foreach (['slug', 'exhibition_category_id', 'title', 'subtitle', 'starts_at', 'ends_at', 'after_end', 'is_visible'] as $key) {
            if (array_key_exists($key, $data)) {
                $fields[$key] = $data[$key];
            }
        }

        return $fields;
    }

    /**
     * 탭과 구역(구역의 상품·쿠폰·이미지·본문)을 저장 본문대로 맞춥니다.
     *
     * @param  Exhibition  $exhibition  기획전
     * @param  array<string, mixed>  $data  저장 본문 (tabs·sections 가 없으면 건드리지 않는다)
     * @return int 정책으로 빠진 스타일 수
     */
    private function saveComposition(Exhibition $exhibition, array $data): int
    {
        if (! array_key_exists('tabs', $data) && ! array_key_exists('sections', $data)) {
            return 0;
        }

        $exhibitionId = (int) $exhibition->id;

        // 1) 탭 — 기존 탭(열쇠 = ID)은 고치고 새 탭은 만든다. 지우는 일은 구역을 옮긴 뒤에 한다
        $existingTabs = $this->sections->tabsFor($exhibitionId)->keyBy('id');
        $tabMap = [];
        foreach (array_values((array) ($data['tabs'] ?? [])) as $index => $tab) {
            $key = (string) ($tab['key'] ?? '');
            $tabId = ctype_digit($key) && $existingTabs->has((int) $key) ? (int) $key : null;
            $saved = $this->sections->saveTab($exhibitionId, $tabId, ['name' => $tab['name'] ?? [], 'sort_order' => $index]);
            $tabMap[$key] = (int) $saved->id;
        }

        // 2) 구역 — 열쇠가 이 기획전의 기존 구역 ID 면 그 줄을 고치고(가둠 열쇠·이미지 유지), 아니면 새로 만든다
        $existing = $this->sections->sectionsFor($exhibitionId, false)->keyBy('id');
        $keep = [];
        $counters = [];
        $dropped = 0;
        $styleChanged = false;
        $contents = [];

        foreach (array_values((array) ($data['sections'] ?? [])) as $input) {
            $key = (string) ($input['key'] ?? '');
            $type = ExhibitionSectionType::from((string) $input['type']);
            $section = ctype_digit($key) ? $existing->get((int) $key) : null;
            $tabKey = isset($input['tab_key']) && $input['tab_key'] !== null && $input['tab_key'] !== '' ? (string) $input['tab_key'] : null;
            $tabId = $tabKey !== null ? ($tabMap[$tabKey] ?? null) : null;
            $position = $tabId ?? 'common';
            $counters[$position] = ($counters[$position] ?? -1) + 1;

            $payload = [
                'exhibition_tab_id' => $tabId,
                'type' => $type->value,
                'sort_order' => $counters[$position],
                'title' => $type === ExhibitionSectionType::PRODUCTS ? ($input['title'] ?? null) : null,
                'initial_count' => $type === ExhibitionSectionType::PRODUCTS ? (int) ($input['initial_count'] ?? 10) : 10,
                'link_url' => $type === ExhibitionSectionType::IMAGE ? (($input['link_url'] ?? null) ?: null) : null,
                'link_new_window' => $type === ExhibitionSectionType::IMAGE && (bool) ($input['link_new_window'] ?? false),
            ];
            $scopeKey = $section?->scope_key ?: Str::lower(Str::random(12));
            $payload['scope_key'] = $scopeKey;

            if ($type === ExhibitionSectionType::CONTENT) {
                $compiled = $this->compiler->compile(is_array($input['content'] ?? null) ? $input['content'] : [], $scopeKey);
                $dropped += $compiled['dropped'];
                $payload['content'] = $compiled['content'];
                $payload['content_css'] = $compiled['content_css'] === [] ? null : $compiled['content_css'];
                $payload['source_css'] = $compiled['source_css'] === [] ? null : $compiled['source_css'];
                if (json_encode($payload['content_css']) !== json_encode($section?->content_css ?: null)) {
                    $styleChanged = true;
                }
            } else {
                $payload['content'] = null;
                $payload['content_css'] = null;
                $payload['source_css'] = null;
            }

            $saved = $this->sections->saveSection($exhibitionId, $section, $payload);
            $keep[] = (int) $saved->id;
            // 묶음 할인 덮어쓰기 — 키가 있을 때만 다룬다 (null = 덮어쓰기 해제)
            if (array_key_exists('discount', $input)) {
                $this->sectionDiscounts[(int) $saved->id] = is_array($input['discount']) && ! empty($input['discount']['override']) ? $input['discount'] : null;
            }

            if ($type === ExhibitionSectionType::PRODUCTS) {
                $this->sections->replaceSectionProducts($exhibitionId, (int) $saved->id, (array) ($input['product_ids'] ?? []));
            } elseif ($type === ExhibitionSectionType::COUPONS) {
                $this->sections->replaceSectionCoupons($exhibitionId, (int) $saved->id, (array) ($input['coupon_ids'] ?? []));
            } elseif ($type === ExhibitionSectionType::IMAGE && $section === null && $key !== '') {
                $this->images->linkSectionImages($exhibitionId, $key, (int) $saved->id);
            }

            if ($type === ExhibitionSectionType::CONTENT) {
                foreach ((array) $saved->content as $locale => $html) {
                    $contents['s'.$saved->id.':'.$locale] = $html;
                }
            }
        }

        // 3) 빠진 구역 — 이미지 파일과 상품·쿠폰 연결까지 지운다
        $removed = $existing->keys()->map(fn ($id) => (int) $id)->diff($keep)->values()->all();
        if ($removed !== []) {
            if ($existing->only($removed)->contains(fn ($s) => $s->type === ExhibitionSectionType::CONTENT && ! empty($s->content_css))) {
                $styleChanged = true;
            }
            $this->images->deleteForSections($removed);
            app(ExhibitionDiscountRepositoryInterface::class)->deleteForSections($removed);
            $this->sections->deleteSections($removed);
        }

        // 4) 빠진 탭
        $this->sections->deleteTabsExcept($exhibitionId, array_values($tabMap));

        if ($styleChanged) {
            $this->repository->update($exhibition, ['style_version' => (int) $exhibition->style_version + 1]);
        }

        $this->syncContentMedia($exhibition, $contents, $data);

        return $dropped;
    }

    /**
     * 모든 본문 구역의 글을 합쳐 본문 미디어 연결을 맞춥니다 (소유 단위는 기획전 하나).
     *
     * @param  Exhibition  $exhibition  기획전
     * @param  array<string, mixed>  $contents  `s{구역ID}:{로케일}` => HTML
     * @param  array<string, mixed>  $data  저장 본문 (content_media_temp_key)
     * @return void 반환값 없음
     */
    private function syncContentMedia(Exhibition $exhibition, array $contents, array $data): void
    {
        $result = app(ContentMediaService::class)->syncWithContent(
            ContentMediaOwnerType::Exhibition,
            (int) $exhibition->id,
            $contents === [] ? '' : $contents,
            true,
            isset($data['content_media_temp_key']) && is_string($data['content_media_temp_key']) ? $data['content_media_temp_key'] : null
        );

        // 다른 소유자의 본문 미디어를 복제했으면 바뀐 본문을 구역마다 다시 저장한다
        if (($result['cloned'] ?? 0) > 0 && is_array($result['content'] ?? null)) {
            $bySection = [];
            foreach ($result['content'] as $key => $html) {
                if (preg_match('/^s(\d+):(.+)$/', (string) $key, $m) === 1) {
                    $bySection[(int) $m[1]][$m[2]] = $html;
                }
            }
            foreach ($bySection as $sectionId => $content) {
                $section = $this->sections->findSection((int) $exhibition->id, $sectionId);
                if ($section !== null) {
                    $this->sections->saveSection((int) $exhibition->id, $section, ['content' => $content]);
                }
            }
        }
    }

    /**
     * 고른 탭 ID 를 정합니다 — 이 기획전의 탭이 아니면 첫 탭.
     *
     * @param  Collection  $tabs  탭
     * @param  int|null  $tabId  고른 탭 ID
     * @return int|null 탭 ID (탭이 없으면 null)
     */
    private function resolveTab(Collection $tabs, ?int $tabId): ?int
    {
        if ($tabs->isEmpty()) {
            return null;
        }

        return $tabId !== null && $tabs->contains('id', $tabId) ? $tabId : (int) $tabs->first()->id;
    }

    /**
     * 구역 목록의 공개 응답을 만듭니다 — 보일 것이 없는 구역은 뺀다.
     *
     * @param  Collection  $sections  구역 (순서대로)
     * @param  array<int, int>  $counts  상품 묶음별 보이는 상품 수
     * @param  Request  $request  요청
     * @return array<int, array<string, mixed>> 구역 값
     */
    private function sectionsPayload(Collection $sections, array $counts, Request $request): array
    {
        $payload = [];
        foreach ($sections as $section) {
            $item = $this->sectionPayload($section, $counts, $request);
            if ($item !== null) {
                $payload[] = $item;
            }
        }

        return $payload;
    }

    /**
     * 구역 하나의 공개 응답을 만듭니다.
     *
     * @param  ExhibitionSection  $section  구역
     * @param  array<int, int>  $counts  상품 묶음별 보이는 상품 수
     * @param  Request  $request  요청
     * @return array<string, mixed>|null 구역 값 (보일 것이 없으면 null)
     */
    private function sectionPayload(ExhibitionSection $section, array $counts, Request $request): ?array
    {
        $base = ['id' => (int) $section->id, 'type' => $section->type->value];

        return match ($section->type) {
            ExhibitionSectionType::CONTENT => $this->contentPayload($section, $base),
            ExhibitionSectionType::IMAGE => $this->imagePayload($section, $base),
            ExhibitionSectionType::PRODUCTS => $this->productsPayload($section, $base, $counts[(int) $section->id] ?? 0, $request),
            ExhibitionSectionType::COUPONS => $this->couponsPayload($section, $base, $request),
        };
    }

    /**
     * 본문 구역 공개 값 — 빈 본문이면 null.
     *
     * @param  ExhibitionSection  $section  구역
     * @param  array<string, mixed>  $base  공통 값
     * @return array<string, mixed>|null 값
     */
    private function contentPayload(ExhibitionSection $section, array $base): ?array
    {
        $html = (string) (LocalizedValue::pick($section->content, app()->getLocale()) ?? '');
        $visible = trim(strip_tags($html, '<img><video><audio><iframe><oembed><table><hr>')) !== '';
        if (! $visible) {
            return null;
        }

        return [...$base, 'html' => $html, 'scope_class' => $section->scopeClass()];
    }

    /**
     * 이미지 구역 공개 값 — PC 이미지가 없으면 null.
     *
     * @param  ExhibitionSection  $section  구역
     * @param  array<string, mixed>  $base  공통 값
     * @return array<string, mixed>|null 값
     */
    private function imagePayload(ExhibitionSection $section, array $base): ?array
    {
        $images = $section->relationLoaded('images') ? $section->images : $section->images()->get();
        $pc = $images->firstWhere('collection', 'section_pc');
        if ($pc === null) {
            return null;
        }
        $mobile = $images->firstWhere('collection', 'section_mobile');

        return [
            ...$base,
            'image_pc_url' => $pc->download_url,
            'image_mobile_url' => ($mobile ?? $pc)->download_url,
            'link_url' => $section->link_url,
            'link_new_window' => (bool) $section->link_new_window,
        ];
    }

    /**
     * 상품 묶음 공개 값 — 보이는 상품이 없으면 null.
     *
     * @param  ExhibitionSection  $section  구역
     * @param  array<string, mixed>  $base  공통 값
     * @param  int  $count  보이는 상품 수
     * @param  Request  $request  요청
     * @return array<string, mixed>|null 값
     */
    private function productsPayload(ExhibitionSection $section, array $base, int $count, Request $request): ?array
    {
        if ($count === 0) {
            return null;
        }

        $initial = (int) $section->initial_count;
        $take = $initial === 0 ? $count : min($initial, $count);
        $products = $this->products->getExhibitionSectionProducts((int) $section->id, 0, $take);
        app(ProductService::class)->attachPublicListViewerContext($products);

        return [
            ...$base,
            'title' => $section->getLocalizedTitle(),
            'initial_count' => $initial,
            'products_count' => $count,
            'has_more' => $products->count() < $count,
            'products' => ProductListResource::collection($products)->resolve($request),
        ];
    }

    /**
     * 쿠폰 구역 공개 값 — 지금 받을 수 있는 쿠폰이 없으면 null.
     *
     * @param  ExhibitionSection  $section  구역
     * @param  array<string, mixed>  $base  공통 값
     * @param  Request  $request  요청
     * @return array<string, mixed>|null 값
     */
    private function couponsPayload(ExhibitionSection $section, array $base, Request $request): ?array
    {
        $links = $section->relationLoaded('couponLinks') ? $section->couponLinks : $section->couponLinks()->get();
        $userId = Auth::guard('sanctum')->id() ?? $request->user()?->id;
        $service = app(UserCouponService::class);
        // 대상 등급이 정해진 쿠폰은 그 등급 회원에게만 보인다 — 쿠폰존과 같은 기준
        $coupons = $this->coupons->getDownloadableCouponsByIds(
            $links->pluck('coupon_id')->all(),
            $service->viewerGradeId($userId !== null ? (int) $userId : null),
        );
        if ($coupons->isEmpty()) {
            return null;
        }

        return [
            ...$base,
            'coupons' => $coupons->map(fn ($coupon) => (new DownloadableCouponResource($service->decorateDownloadableCoupon($coupon, $userId !== null ? (int) $userId : null)))->resolve($request))->values()->all(),
        ];
    }

    /**
     * 따라오는 이동 줄 값을 만듭니다 — 항목은 제목 있는 상품 묶음.
     *
     * 탭이 있으면 탭 구역의 묶음이 항목이고 이동 줄은 탭 줄과 함께 탭 구역 앞에 놓인다(before_index = null).
     * 탭이 없으면 공통 구역의 묶음이 항목이고 before_index 는 제목 있는 첫 상품 묶음의 순번이다. 항목이 1개 이하이고 탭이 없으면 그리지 않는다.
     *
     * @param  bool  $hasTabs  탭 사용 여부
     * @param  array<int, array<string, mixed>>  $common  공통 구역 값
     * @param  array<int, array<string, mixed>>  $tabbed  탭 구역 값
     * @return array{show: bool, before_index: int|null, items: array<int, array{section_id: int, title: string}>} 이동 줄
     */
    private function nav(bool $hasTabs, array $common, array $tabbed): array
    {
        $source = $hasTabs ? $tabbed : $common;
        $items = [];
        $first = null;
        foreach ($source as $index => $section) {
            if (($section['type'] ?? null) === ExhibitionSectionType::PRODUCTS->value && trim((string) ($section['title'] ?? '')) !== '') {
                $items[] = ['section_id' => (int) $section['id'], 'title' => (string) $section['title']];
                $first ??= $index;
            }
        }

        return [
            'show' => $hasTabs || count($items) >= 2,
            'before_index' => $hasTabs ? null : $first,
            'items' => $items,
        ];
    }

    /**
     * 목록 카드의 대표 상품 — 공통 구역 → 첫 탭 구역 순으로 훑어 보이는 상품 앞 3개.
     *
     * @param  Exhibition  $exhibition  기획전
     * @return \Illuminate\Database\Eloquent\Collection 상품
     */
    private function previewProducts(Exhibition $exhibition): \Illuminate\Database\Eloquent\Collection
    {
        $sections = $this->sections->sectionsFor((int) $exhibition->id, false)->where('type', ExhibitionSectionType::PRODUCTS);
        $firstTabId = $this->sections->tabsFor((int) $exhibition->id)->first()?->id;

        $ordered = [
            ...$sections->whereNull('exhibition_tab_id')->pluck('id')->all(),
            ...($firstTabId !== null ? $sections->where('exhibition_tab_id', $firstTabId)->pluck('id')->all() : []),
        ];

        return $this->products->firstListableInSections($ordered, self::PREVIEW_PRODUCT_COUNT);
    }

    /**
     * 관리자 목록 권한 범위를 쿼리에 적용할 때 쓰는 권한 식별자 (저장소가 쓴다).
     *
     * @return string 권한 식별자
     */
    public static function readPermission(): string
    {
        return 'sirsoft-ecommerce.exhibitions.read';
    }

    /**
     * 범위 권한 검사를 거친 단건 조회 (관리자 수정·삭제 라우트용).
     *
     * @param  int  $id  기획전 ID
     * @return Exhibition|null 기획전
     */
    public function findForAdmin(int $id): ?Exhibition
    {
        $exhibition = $this->repository->findById($id);
        if ($exhibition !== null && ! PermissionHelper::checkScopeAccess($exhibition, self::readPermission())) {
            return null;
        }

        return $exhibition;
    }
}
