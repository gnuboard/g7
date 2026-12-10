<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Review;

use App\DisplayName\DisplayNameAreaRegistry;
use App\DisplayName\DisplayNameTruncator;
use App\DisplayName\NicknameRequirement;
use App\Enums\PermissionType;
use App\Enums\UserStatus;
use App\Extension\HookManager;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Modules\Sirsoft\Ecommerce\Enums\ReviewStatus;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductInquiry;
use Modules\Sirsoft\Ecommerce\Models\ProductReview;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 공개 후기·문의 작성자 이름의 가림과 「최대 글자 수」 자르기 순서 (코어 7.2.2)
 *
 * 실명 가림은 표시 이름 안에서 실명 문자열을 찾아 바꾼다. 먼저 자르면 잘린 이름 안에 실명 전체가 없어 가림이
 * 풀리고 실명 앞부분이 그대로 나간다. 그래서 가린 다음에 자른다. 탈퇴 문구는 자르지 않는다.
 * 회원 행이 지워진 뒤 남은 문의 글의 이름도 가린 다음에 자른다. 공개 후기 `user` 블록에는 `profile_public` 을 싣는다.
 *
 * @scenario-manifest modules/_bundled/sirsoft-ecommerce/tests/scenarios/public-review-name-mask-truncate.yaml
 */
class PublicReviewNameMaskTruncateTest extends ModuleTestCase
{
    private const BASE = '/api/modules/sirsoft-ecommerce';

    /** 9자 실명 — 최대 글자 수 8 에서 잘린다 */
    private const LONG_REAL_NAME = '남궁가나다라마바사';

    /** 위 실명을 가린 값 (첫 글자와 끝 글자만 남긴다) */
    private const MASKED_FULL = '남*******사';

    /** 가린 값을 8자로 자른 값 */
    private const MASKED_TRUNCATED = '남*******'.DisplayNameTruncator::ELLIPSIS;

    private Product $product;

    /**
     * 공개 상품 조회 권한, 표시 이름 기본 설정, 상품을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        // 탈퇴 문구를 한국어로 고정한다.
        $this->withHeader('Accept-Language', 'ko');

        $permission = Permission::firstOrCreate(
            ['identifier' => 'sirsoft-ecommerce.user-products.read'],
            ['name' => ['ko' => '상품 조회', 'en' => 'Read Products'], 'type' => PermissionType::User]
        );
        Role::where('identifier', 'user')->first()?->permissions()->syncWithoutDetaching([$permission->id]);
        Role::where('identifier', 'guest')->first()?->permissions()->syncWithoutDetaching([$permission->id]);

        $this->memberSettings([
            'display_name_areas' => null,
            'display_name_selectable_kinds' => ['name'],
            'display_name_member_default_kind' => 'name',
            'display_name_max_length' => 0,
        ]);

        // 후기 이름 가림은 기본값(가운데 가림)을 명시한다.
        app(EcommerceSettingsService::class)->setSetting('review_settings.author_name_masking', 'middle');

        $this->product = Product::factory()->onSale()->create();

        // 다른 모듈이 붙여 둔 문의 훅이 남아 테스트의 가짜 글과 섞이지 않게 비운다.
        foreach (['sirsoft-ecommerce.inquiry.get_settings', 'sirsoft-ecommerce.inquiry.get_by_ids'] as $hook) {
            HookManager::clearFilter($hook);
        }
    }

    /**
     * 회원 탭의 표시 이름 설정을 바꿉니다.
     *
     * @param  array<string, mixed>  $member  설정 키 => 값
     * @return void 반환값 없음
     */
    private function memberSettings(array $member): void
    {
        foreach ($member as $key => $value) {
            config(["g7_settings.core.member.{$key}" => $value]);
        }
        app(DisplayNameAreaRegistry::class)->flush();
        app(NicknameRequirement::class)->flush();
    }

    /**
     * 이름과 닉네임을 정한 회원을 만듭니다.
     *
     * @param  string  $name  이름
     * @param  string|null  $nickname  닉네임
     * @return User 회원
     */
    private function member(string $name, ?string $nickname = null): User
    {
        $user = $this->createUser();
        $user->forceFill(['name' => $name, 'nickname' => $nickname])->save();

        return $user->refresh();
    }

    /**
     * 노출 상태 후기를 하나 만듭니다 (주문옵션당 활성 후기 1건 제약 때문에 후기마다 새 주문옵션).
     *
     * @param  User|null  $user  작성 회원 (null 이면 회원 없는 이관 후기)
     * @param  array<string, mixed>  $overrides  덮어쓸 속성
     * @return ProductReview 후기
     */
    private function review(?User $user, array $overrides = []): ProductReview
    {
        return ProductReview::factory()->create(array_merge([
            'product_id' => $this->product->id,
            'user_id' => $user?->id,
            'order_option_id' => $user === null
                ? null
                : OrderOption::factory()->create(['product_id' => $this->product->id])->id,
            'status' => ReviewStatus::VISIBLE->value,
            // 본문은 고정한다 — 무작위 본문이 실명 조각 검사에 우연히 걸리지 않게
            'content' => 'review body',
        ], $overrides));
    }

    /**
     * 공개 후기 목록을 후기 ID 로 묶어 돌려줍니다.
     *
     * @return array<int, array<string, mixed>> 후기 ID => 행
     */
    private function publicReviews(): array
    {
        $response = $this->getJson(self::BASE."/products/{$this->product->id}/reviews")->assertOk();

        return collect($response->json('data.reviews.data'))->keyBy('id')->all();
    }

    /**
     * 후기 행 전체를 유니코드 그대로 글로 바꿉니다 (실명 조각 검사용).
     *
     * @param  array<string, mixed>  $row  후기 행
     * @return string 행 전체 글
     */
    private function rowText(array $row): string
    {
        return (string) json_encode($row, JSON_UNESCAPED_UNICODE);
    }

    /**
     * 상품 문의 글을 돌려주는 가짜 게시판 훅을 걸고 문의 연결 행을 만듭니다.
     *
     * @param  array<int, array{user_id: int|null, author_name: string|null}>  $posts  글 작성자 목록
     * @return array<int, int> 문의 ID 목록 (입력 순서)
     */
    private function inquiries(array $posts): array
    {
        app(EcommerceSettingsService::class)->setSetting('inquiry.board_slug', 'test-board');

        $payload = [];
        $ids = [];
        foreach ($posts as $index => $post) {
            $userExists = $post['user_id'] !== null && User::whereKey($post['user_id'])->exists();
            $pivot = ProductInquiry::create([
                'product_id' => $this->product->id,
                'inquirable_type' => 'board_post',
                'inquirable_id' => 9100 + $index,
                // 연결 행의 회원 FK 는 실재하는 회원만 받는다 — 지워진 회원은 글에만 번호가 남은 상태로 만든다.
                'user_id' => $userExists ? $post['user_id'] : null,
            ]);
            $ids[] = $pivot->id;
            $payload[] = [
                'id' => $pivot->inquirable_id,
                'user_id' => $post['user_id'],
                'author_name' => $post['author_name'],
                'title' => '문의 '.$index,
                'is_secret' => false,
            ];
        }

        HookManager::addFilter('sirsoft-ecommerce.inquiry.get_settings', fn ($defaults) => $defaults, priority: 1);
        HookManager::addFilter('sirsoft-ecommerce.inquiry.get_by_ids', fn () => $payload, priority: 1);

        return $ids;
    }

    /**
     * 공개 문의 목록의 문의 ID => 작성자 이름을 돌려줍니다.
     *
     * @return array<int, string|null> 문의 ID => 작성자 이름
     */
    private function publicInquiryAuthors(): array
    {
        $response = $this->getJson(self::BASE."/products/{$this->product->id}/inquiries")->assertOk();

        return collect($response->json('data.items'))->mapWithKeys(fn ($item) => [(int) $item['id'] => $item['author_name']])->all();
    }

    /**
     * 글에 실명의 두 글자 이상 부분 문자열이 하나도 없는지 확인합니다.
     *
     * @param  string  $realName  실명
     * @param  string  $haystack  검사할 글
     * @param  string  $where  위치 설명 (실패 메시지용)
     * @return void 반환값 없음
     */
    private function assertNoRealNameFragment(string $realName, string $haystack, string $where): void
    {
        $chars = mb_str_split($realName);
        $count = count($chars);
        for ($length = 2; $length <= $count; $length++) {
            for ($start = 0; $start + $length <= $count; $start++) {
                $fragment = implode('', array_slice($chars, $start, $length));
                $this->assertStringNotContainsString($fragment, $haystack, "{$where}에 실명 일부 「{$fragment}」가 나갔다");
            }
        }
    }

    // ==========================================
    // 공개 후기
    // ==========================================

    /**
     * 가림을 켜고 최대 글자 수 8 이면 회원 후기 이름은 가린 값을 자른 값이고, 응답 어디에도 실명 부분 문자열이 없다.
     *
     * 먼저 자르면 「남궁가나다라마바…」가 되어 실명 전체를 찾지 못해 가림이 풀린다 — 그 회귀를 잡는다.
     *
     * @scenario case=member_review_masked_then_truncated
     *
     * @effects review_member_name_is_truncated_masked_value, review_user_name_matches_author_name, review_response_has_no_real_name_fragment
     *
     * @return void 반환값 없음
     */
    public function test_member_review_name_is_masked_before_truncation(): void
    {
        $author = $this->member(self::LONG_REAL_NAME);
        $review = $this->review($author);

        $this->memberSettings(['display_name_max_length' => 8]);

        $row = $this->publicReviews()[$review->id] ?? null;
        $this->assertNotNull($row, '공개 후기 목록에 후기가 나와야 한다');

        $this->assertSame(self::MASKED_TRUNCATED, $row['author_name']);
        $this->assertSame(self::MASKED_TRUNCATED, $row['user']['name'] ?? null);
        $this->assertNoRealNameFragment(self::LONG_REAL_NAME, $this->rowText($row), '공개 후기 행');
    }

    /**
     * 이름(닉네임) 종류여도 실명 부분만 가린 다음 자른다 — 닉네임이 뒤에 붙어 길어진 이름에서도 실명이 새지 않는다.
     *
     * @scenario case=member_review_name_nickname_masked_then_truncated
     *
     * @effects review_member_name_is_truncated_masked_value, review_response_has_no_real_name_fragment
     *
     * @return void 반환값 없음
     */
    public function test_name_nickname_review_masks_the_real_name_before_truncation(): void
    {
        $author = $this->member(self::LONG_REAL_NAME, '별명');
        $review = $this->review($author);

        $this->memberSettings([
            'display_name_areas' => ['sirsoft-ecommerce:review' => ['mode' => 'fixed', 'kind' => 'name_nickname']],
        ]);

        // 자르지 않으면 「남*******사(별명)」이다 — 가림이 실명 부분에만 걸렸는지 먼저 본다.
        $this->assertSame(self::MASKED_FULL.'(별명)', $this->publicReviews()[$review->id]['author_name'] ?? null);

        $this->memberSettings(['display_name_max_length' => 8]);
        $row = $this->publicReviews()[$review->id] ?? [];
        $this->assertSame(self::MASKED_TRUNCATED, $row['author_name'] ?? null);
        $this->assertSame(self::MASKED_TRUNCATED, $row['user']['name'] ?? null);
        $this->assertNoRealNameFragment(self::LONG_REAL_NAME, $this->rowText($row), '공개 후기 행');
    }

    /**
     * 회원 없는 이관 후기의 저장된 이름도 가린 다음 자른다.
     *
     * @scenario case=imported_review_masked_then_truncated
     *
     * @effects imported_review_name_is_truncated_masked_value, review_response_has_no_real_name_fragment
     *
     * @return void 반환값 없음
     */
    public function test_imported_review_name_is_masked_before_truncation(): void
    {
        $review = $this->review(null, ['author_name' => self::LONG_REAL_NAME]);

        $this->memberSettings(['display_name_max_length' => 8]);

        $row = $this->publicReviews()[$review->id] ?? [];
        $this->assertSame(self::MASKED_TRUNCATED, $row['author_name'] ?? null);
        $this->assertNoRealNameFragment(self::LONG_REAL_NAME, $this->rowText($row), '이관 후기 행');
    }

    /**
     * 탈퇴 회원의 후기는 최대 글자 수가 탈퇴 문구보다 짧아도 탈퇴 문구를 자르지 않는다.
     *
     * @scenario case=withdrawn_phrase_not_truncated
     *
     * @effects review_withdrawn_phrase_not_truncated, inquiry_withdrawn_phrase_not_truncated
     *
     * @return void 반환값 없음
     */
    public function test_withdrawn_phrase_is_not_truncated(): void
    {
        $member = $this->member('홍길동_탈퇴_20261127', '길동이_탈퇴_1');
        $member->forceFill(['status' => UserStatus::Withdrawn->value, 'withdrawn_at' => now()])->save();
        $review = $this->review($member);
        $ids = $this->inquiries([['user_id' => $member->id, 'author_name' => null]]);
        $phrase = __('user.withdrawn_user', [], 'ko');

        // 탈퇴 문구보다 짧은 최대 글자 수
        $this->memberSettings(['display_name_max_length' => 3]);
        $this->assertGreaterThan(3, mb_strlen($phrase), '탈퇴 문구가 최대 글자 수보다 길어야 이 시험이 뜻이 있다');

        $rows = $this->publicReviews();
        $this->assertSame($phrase, $rows[$review->id]['author_name'] ?? null);
        $this->assertSame($phrase, $rows[$review->id]['user']['name'] ?? null);

        $this->assertSame($phrase, $this->publicInquiryAuthors()[$ids[0]] ?? null);
    }

    /**
     * 공개 후기 `user` 블록은 공개 회원 true, 비공개 회원 false, 탈퇴 회원 false 를 싣는다.
     *
     * @scenario case=review_user_profile_public
     *
     * @effects review_user_public_member_true, review_user_private_member_false, review_user_withdrawn_false
     *
     * @return void 반환값 없음
     */
    public function test_review_user_block_carries_profile_public(): void
    {
        $public = $this->member('공개회원');
        $private = $this->member('비공개회원');
        $private->forceFill(['profile_public' => false])->save();
        $withdrawn = $this->member('탈퇴회원_탈퇴_1');
        $withdrawn->forceFill(['status' => UserStatus::Withdrawn->value, 'withdrawn_at' => now()])->save();

        $publicReview = $this->review($public);
        $privateReview = $this->review($private);
        $withdrawnReview = $this->review($withdrawn);

        $rows = $this->publicReviews();
        $this->assertTrue($rows[$publicReview->id]['user']['profile_public'] ?? null, '공개 회원 후기의 user 블록이 공개가 아니다');
        $this->assertFalse($rows[$privateReview->id]['user']['profile_public'] ?? null, '비공개 회원 후기의 user 블록이 공개로 나갔다');
        $this->assertFalse($rows[$withdrawnReview->id]['user']['profile_public'] ?? null, '탈퇴 회원 후기의 user 블록이 공개로 나갔다');
    }

    // ==========================================
    // 상품 문의
    // ==========================================

    /**
     * 회원 행이 지워진 뒤 남은 문의 글의 작성 당시 이름은 가린 다음 최대 글자 수로 자른다.
     *
     * 최대 글자 수 0 이면 지금처럼 가린 값 그대로다. 같은 길이 실명의 현재 회원 문의(영역 기본 「가린 이름」)와 같은 값이 된다.
     *
     * @scenario case=deleted_member_inquiry_masked_then_truncated
     *
     * @effects deleted_member_inquiry_name_is_truncated_masked_value, deleted_member_inquiry_name_unchanged_when_zero, deleted_member_inquiry_matches_member_inquiry
     *
     * @return void 반환값 없음
     */
    public function test_deleted_member_inquiry_name_is_masked_before_truncation(): void
    {
        $member = $this->member(self::LONG_REAL_NAME);
        $deletedUserId = (int) User::max('id') + 1000;
        $this->assertFalse(User::whereKey($deletedUserId)->exists());

        $ids = $this->inquiries([
            ['user_id' => $deletedUserId, 'author_name' => self::LONG_REAL_NAME],
            ['user_id' => $member->id, 'author_name' => null],
        ]);

        $authors = $this->publicInquiryAuthors();
        $this->assertSame(self::MASKED_FULL, $authors[$ids[0]] ?? null, '최대 글자 수 0 에서 지워진 회원 문의 이름이 바뀌었다');

        $this->memberSettings(['display_name_max_length' => 8]);

        $authors = $this->publicInquiryAuthors();
        $this->assertSame(self::MASKED_TRUNCATED, $authors[$ids[0]] ?? null);
        $this->assertSame(self::MASKED_TRUNCATED, $authors[$ids[1]] ?? null, '현재 회원 문의와 지워진 회원 문의의 자르기가 다르다');
        $this->assertNoRealNameFragment(self::LONG_REAL_NAME, (string) $authors[$ids[0]], '지워진 회원 문의 이름');
    }
}
