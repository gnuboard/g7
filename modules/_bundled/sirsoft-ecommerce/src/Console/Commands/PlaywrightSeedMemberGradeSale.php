<?php

namespace Modules\Sirsoft\Ecommerce\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Modules\Sirsoft\Ecommerce\Database\Factories\ExhibitionFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductOptionFactory;
use Modules\Sirsoft\Ecommerce\Enums\CouponDiscountType;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueMethod;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueStatus;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\Exhibition;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionDiscount;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionProduct;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionSection;
use Modules\Sirsoft\Ecommerce\Models\GradeDiscountRule;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleProduct;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleSubscription;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradeAdminService;

/**
 * Playwright E2E · 회원등급·판매가 할인 실측 시드.
 *
 * 등급 할인 상품·진행 중 타임세일 상품·시작 예정 타임세일 상품·등급 전용 상품·기획전 할인 상품, 골드 등급과
 * 등급 상시할인 규칙, 자동 적용 쿠폰, 골드 회원 1명과 그 회원의 접속 토큰을 만든다.
 *
 * - 토큰은 표준 출력에 찍지 않고 `--out` 파일(권한 600)에만 쓴다.
 * - `--teardown` 은 이 시드가 만든 것만 지운다(이름 표식 `E2E-1008`). 회원 계정은 지우지 않는다 — 계정 삭제가
 *   그 계정의 활동 로그·로그인 이력까지 끌고 갈 수 있으므로 토큰과 등급 행만 거둔다.
 */
class PlaywrightSeedMemberGradeSale extends Command
{
    /** 시드 표식 — 이름·이메일·쿠폰 이름에 붙인다 */
    private const MARK = 'E2E-1008';

    /** 회원 이메일 */
    private const MEMBER_EMAIL = 'e2e-1008-gold@example.test';

    /** 토큰 이름 */
    private const TOKEN_NAME = 'e2e-1008';

    protected $signature = 'playwright:seed-member-grade-sale
        {--teardown : 시드한 것을 지운다 (회원 계정은 남기고 토큰·등급 행만 거둔다)}
        {--out= : 결과 JSON(회원 토큰 포함)을 쓸 파일 경로 (권한 600)}';

    protected $description = 'Playwright E2E · 회원등급·판매가 할인 실측 시드 (CLI + G7_PLAYWRIGHT_BYPASS 가드)';

    /**
     * 가드를 통과하면 시드하거나 정리합니다.
     *
     * @return int 종료 코드
     */
    public function handle(): int
    {
        if (php_sapi_name() !== 'cli') {
            $this->error(__('sirsoft-ecommerce::playwright.guard.cli_only'));

            return self::FAILURE;
        }
        if (env('G7_PLAYWRIGHT_BYPASS') !== '1') {
            $this->error(__('sirsoft-ecommerce::playwright.guard.bypass_required'));

            return self::FAILURE;
        }
        Config::set('app.debug', true);

        $this->teardown();
        if ($this->option('teardown')) {
            $this->line(json_encode(['teardown' => true]));

            return self::SUCCESS;
        }

        $result = $this->seed();
        $out = (string) ($this->option('out') ?? '');
        if ($out !== '') {
            file_put_contents($out, json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
            @chmod($out, 0600);
        }
        unset($result['member']['token']);
        $this->line(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }

    /**
     * 시드합니다.
     *
     * @return array<string, mixed> 만든 것 (회원 토큰 포함)
     */
    private function seed(): array
    {
        $signup = MemberGrade::query()->where('is_signup_default', true)->first()
            ?? MemberGrade::create(['name' => ['ko' => '일반', 'en' => 'Basic'], 'rank' => (int) MemberGrade::max('rank') + 1, 'is_signup_default' => true]);
        $gold = MemberGrade::create([
            'name' => ['ko' => self::MARK.' 골드', 'en' => self::MARK.' Gold'],
            'rank' => (int) MemberGrade::max('rank') + 1,
            'badge_color' => '#d4a017',
            // 조건 없이 손으로 배정하는 등급 — 관리자 폼 검증(초대 전용이 아니면 조건 1개 이상)과 맞추고, 정기 산정에서 강등되지 않게 한다
            'is_invite_only' => true,
            'earn_bonus_type' => 'percent',
            'earn_bonus_value' => 1,
            'shipping_benefit_type' => 'free',
        ]);

        $gradeProduct = $this->product('등급할인 상품', 30000);
        $saleProduct = $this->product('타임세일 상품', 20000);
        $upcomingProduct = $this->product('예정 세일 상품', 25000);
        $lockedProduct = $this->product('골드 전용 상품', 50000, ['min_grade_id' => $gold->id, 'grade_restriction_mode' => 'visible_locked']);
        $exhibitionProduct = $this->product('기획전 할인 상품', 40000);

        GradeDiscountRule::create([
            'grade_id' => $gold->id,
            'name' => ['ko' => self::MARK.' 골드 5%', 'en' => self::MARK.' Gold 5%'],
            'discount_type' => 'rate',
            'discount_value' => 5,
            'conditions' => ['targets' => ['product_ids' => [$gradeProduct->id]]],
        ]);

        $ongoing = TimeSale::create([
            'name' => ['ko' => self::MARK.' 반짝 세일', 'en' => self::MARK.' Flash sale'],
            'starts_at' => now()->subHour(), 'ends_at' => now()->addHours(3), 'is_visible' => true,
            'quota_mode' => 'limited', 'sold_out_action' => 'end_sale', 'per_user_limit' => 2, 'allow_guest' => true, 'exclusive' => false,
        ]);
        TimeSaleProduct::create(['time_sale_id' => $ongoing->id, 'product_id' => $saleProduct->id, 'sale_price' => 15000, 'quota' => 5]);
        // 소진 동작 실측(부채 I): 「목록에서 숨김」 세일의 다 팔린 상품(수량 0)과 「정가로 판매」 세일의 다 팔린 상품
        $hiddenProduct = $this->product('소진 숨김 상품', 18000);
        TimeSaleProduct::create(['time_sale_id' => $ongoing->id, 'product_id' => $hiddenProduct->id, 'sale_price' => 9000, 'quota' => 0, 'sort_order' => 1]);
        $regularProduct = $this->product('소진 정가 상품', 30000);
        $regular = TimeSale::create([
            'name' => ['ko' => self::MARK.' 정가 전환 세일', 'en' => self::MARK.' Regular price sale'],
            'starts_at' => now()->subHour(), 'ends_at' => now()->addHours(3), 'is_visible' => true,
            'quota_mode' => 'limited', 'sold_out_action' => 'regular_price', 'allow_guest' => true, 'exclusive' => false,
        ]);
        TimeSaleProduct::create(['time_sale_id' => $regular->id, 'product_id' => $regularProduct->id, 'sale_price' => 21000, 'quota' => 0]);
        $upcoming = TimeSale::create([
            'name' => ['ko' => self::MARK.' 예정 세일', 'en' => self::MARK.' Upcoming sale'],
            'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2), 'is_visible' => true,
            'discount_type' => 'rate', 'quota_mode' => 'none', 'sold_out_action' => 'end_sale', 'allow_guest' => true, 'exclusive' => false,
        ]);
        TimeSaleProduct::create(['time_sale_id' => $upcoming->id, 'product_id' => $upcomingProduct->id, 'discount_rate' => 20]);

        $exhibition = ExhibitionFactory::new()->create(['title' => ['ko' => self::MARK.' 기획전', 'en' => self::MARK.' Exhibition']]);
        $section = ExhibitionSection::create(['exhibition_id' => $exhibition->id, 'type' => 'products', 'sort_order' => 1, 'scope_key' => Str::lower(Str::random(8))]);
        ExhibitionProduct::create(['exhibition_id' => $exhibition->id, 'exhibition_section_id' => $section->id, 'product_id' => $exhibitionProduct->id, 'sort_order' => 1]);
        ExhibitionDiscount::create(['exhibition_id' => $exhibition->id, 'is_active' => true, 'rates' => [['grade_id' => null, 'rate' => 10]], 'period_mode' => 'follow']);

        $coupon = Coupon::create([
            'name' => ['ko' => self::MARK.' 자동 1,000원', 'en' => self::MARK.' Auto 1,000'],
            'target_type' => CouponTargetType::ORDER_AMOUNT,
            'discount_type' => CouponDiscountType::FIXED,
            'discount_value' => 1000,
            'min_order_amount' => 10000,
            'issue_method' => CouponIssueMethod::AUTO_APPLY,
            'issue_status' => CouponIssueStatus::ISSUING,
            'issue_from' => now()->subDay(),
            'issue_to' => now()->addDays(3),
            'total_quantity' => null,
            'per_user_limit' => 0,
            'target_scope' => CouponTargetScope::ALL,
            'is_combinable' => true,
        ]);

        $member = User::query()->where('email', self::MEMBER_EMAIL)->first() ?? User::factory()->create([
            'email' => self::MEMBER_EMAIL,
            'name' => self::MARK.' 골드회원',
            'password' => Hash::make(Str::random(40)),
        ]);
        // 가입한 회원과 같게 일반 회원 역할을 준다 — 역할이 없으면 주문 생성(user-orders.create)·내 등급 조회가 403 이다
        $userRoleId = Role::query()->where('identifier', 'user')->value('id');
        if ($userRoleId !== null) {
            $member->roles()->syncWithoutDetaching([$userRoleId]);
        }
        UserGrade::query()->updateOrCreate(['user_id' => $member->id], ['grade_id' => $gold->id, 'assigned_at' => now(), 'locked' => false]);
        $token = $member->createToken(self::TOKEN_NAME)->plainTextToken;

        return [
            'grades' => ['signup_id' => $signup->id, 'gold_id' => $gold->id],
            'products' => [
                'grade' => $this->ref($gradeProduct),
                'timesale' => $this->ref($saleProduct),
                'upcoming' => $this->ref($upcomingProduct),
                'gold_only' => $this->ref($lockedProduct),
                'exhibition' => $this->ref($exhibitionProduct),
                'timesale_hidden' => $this->ref($hiddenProduct),
                'timesale_regular' => $this->ref($regularProduct),
            ],
            'time_sales' => ['ongoing_id' => $ongoing->id, 'upcoming_id' => $upcoming->id, 'regular_id' => $regular->id],
            'exhibition' => ['id' => $exhibition->id, 'slug' => $exhibition->slug],
            'coupon_id' => $coupon->id,
            'member' => ['id' => $member->id, 'token' => $token],
        ];
    }

    /**
     * 상품 하나와 기본 옵션을 만듭니다.
     *
     * @param  string  $label  이름 꼬리
     * @param  int  $price  판매가
     * @param  array<string, mixed>  $extra  덮어쓸 칸
     * @return Product 상품
     */
    private function product(string $label, int $price, array $extra = []): Product
    {
        $product = ProductFactory::new()->create(array_merge([
            'name' => ['ko' => self::MARK.' '.$label, 'en' => self::MARK.' '.$label],
            'selling_price' => $price,
            'list_price' => $price,
            'tax_status' => 'taxable',
        ], $extra));
        ProductOptionFactory::new()->forProduct($product)->create(['price_adjustment' => 0, 'stock_quantity' => 100, 'is_default' => true]);

        return $product;
    }

    /**
     * 상품 참조값.
     *
     * @param  Product  $product  상품
     * @return array{id: int, code: string|null} 참조
     */
    private function ref(Product $product): array
    {
        return ['id' => (int) $product->id, 'code' => $product->product_code];
    }

    /**
     * 이 시드가 만든 것을 지웁니다 (회원 계정·주문은 남긴다).
     *
     * @return void 반환값 없음
     */
    private function teardown(): void
    {
        $like = self::MARK.'%';
        $saleIds = TimeSale::query()->where('name->ko', 'like', $like)->pluck('id');
        TimeSaleSubscription::query()->whereIn('time_sale_id', $saleIds)->delete();
        TimeSaleProduct::query()->whereIn('time_sale_id', $saleIds)->delete();
        TimeSale::query()->whereIn('id', $saleIds)->delete();
        GradeDiscountRule::query()->where('name->ko', 'like', $like)->delete();

        $exhibitionIds = Exhibition::query()->where('title->ko', 'like', $like)->pluck('id');
        ExhibitionDiscount::query()->whereIn('exhibition_id', $exhibitionIds)->delete();
        ExhibitionProduct::query()->whereIn('exhibition_id', $exhibitionIds)->delete();
        ExhibitionSection::query()->whereIn('exhibition_id', $exhibitionIds)->delete();
        Exhibition::query()->whereIn('id', $exhibitionIds)->delete();

        // 주문에 쓰인 쿠폰·상품은 기록을 남기려 끄기만 한다
        Coupon::query()->where('name->ko', 'like', $like)->get()->each(function (Coupon $coupon) {
            $coupon->issues()->exists() ? $coupon->update(['issue_status' => CouponIssueStatus::STOPPED]) : $coupon->delete();
        });
        Product::query()->where('name->ko', 'like', $like)->get()->each(fn (Product $p) => $p->delete());

        $member = User::query()->where('email', self::MEMBER_EMAIL)->first();
        if ($member !== null) {
            PersonalAccessToken::query()->where('tokenable_id', $member->id)->where('name', self::TOKEN_NAME)->delete();
            UserGrade::query()->where('user_id', $member->id)->delete();
        }
        // 등급은 운영 삭제와 같은 경로(MemberGradeAdminService::delete)로 지운다 — 모델을 바로 지우면 다른 기획전·타임세일 할인율 표의
        // 그 등급 줄과 상품 최소 등급이 끊긴 채 남아, 그 기획전은 화면에 보이지 않는 줄 때문에 저장이 늘 422 였다(#1008 관문 실측).
        $grades = app(MemberGradeAdminService::class);
        MemberGrade::query()->where('name->ko', 'like', $like)->get()->each(function (MemberGrade $grade) use ($grades) {
            UserGrade::query()->where('grade_id', $grade->id)->exists() ? null : $grades->delete($grade, null, null);
        });
    }
}
