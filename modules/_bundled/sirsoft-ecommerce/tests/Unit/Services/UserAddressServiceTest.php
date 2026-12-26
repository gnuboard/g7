<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Services;

use App\Models\User;
use Modules\Sirsoft\Ecommerce\Models\UserAddress;
use Modules\Sirsoft\Ecommerce\Services\UserAddressService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 사용자 배송지 서비스 테스트
 */
class UserAddressServiceTest extends ModuleTestCase
{
    protected UserAddressService $service;

    /**
     * 시험 준비를 한다.
     *
     * @return void 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(UserAddressService::class);
    }

    /**
     * 회원의 배송지 목록을 돌려준다.
     *
     * @return void 없음
     */
    public function test_get_user_addresses_returns_collection(): void
    {
        $user = User::factory()->create();

        UserAddress::factory()->count(3)->create(['user_id' => $user->id]);

        $addresses = $this->service->getUserAddresses($user->id);

        $this->assertCount(3, $addresses);
    }

    /**
     * 배송지가 없으면 빈 목록을 돌려준다.
     *
     * @return void 없음
     */
    public function test_get_user_addresses_returns_empty_for_no_addresses(): void
    {
        $user = User::factory()->create();

        $addresses = $this->service->getUserAddresses($user->id);

        $this->assertCount(0, $addresses);
    }

    /**
     * 기본 배송지를 돌려준다.
     *
     * @return void 없음
     */
    public function test_get_default_address_returns_default(): void
    {
        $user = User::factory()->create();

        UserAddress::factory()->create(['user_id' => $user->id, 'is_default' => false]);
        $defaultAddress = UserAddress::factory()->create(['user_id' => $user->id, 'is_default' => true]);

        $result = $this->service->getDefaultAddress($user->id);

        $this->assertNotNull($result);
        $this->assertEquals($defaultAddress->id, $result->id);
    }

    /**
     * 기본 배송지가 없으면 null 이다.
     *
     * @return void 없음
     */
    public function test_get_default_address_returns_null_when_no_default(): void
    {
        $user = User::factory()->create();

        UserAddress::factory()->create(['user_id' => $user->id, 'is_default' => false]);

        $result = $this->service->getDefaultAddress($user->id);

        $this->assertNull($result);
    }

    /**
     * 본인 배송지는 돌려준다.
     *
     * @return void 없음
     */
    public function test_get_address_returns_address_for_owner(): void
    {
        $user = User::factory()->create();
        $address = UserAddress::factory()->create(['user_id' => $user->id]);

        $result = $this->service->getAddress($user->id, $address->id);

        $this->assertNotNull($result);
        $this->assertEquals($address->id, $result->id);
    }

    /**
     * 남의 배송지는 null 이다.
     *
     * @return void 없음
     */
    public function test_get_address_returns_null_for_non_owner(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $address = UserAddress::factory()->create(['user_id' => $user1->id]);

        $result = $this->service->getAddress($user2->id, $address->id);

        $this->assertNull($result);
    }

    /**
     * 첫 배송지는 기본 배송지가 된다.
     *
     * @return void 없음
     */
    public function test_create_address_sets_first_as_default(): void
    {
        $user = User::factory()->create();

        $address = $this->service->createAddress([
            'user_id' => $user->id,
            'name' => '집',
            'recipient_name' => '홍길동',
            'recipient_phone' => '010-1234-5678',
            'zipcode' => '12345',
            'address' => '서울시 강남구',
            'address_detail' => '101동 101호',
        ]);

        $this->assertTrue($address->is_default);
    }

    /**
     * 새 배송지가 이미 있는 기본 배송지를 바꾸지 않는다.
     *
     * @return void 없음
     */
    public function test_create_address_does_not_override_existing_default(): void
    {
        $user = User::factory()->create();

        // 첫 번째 배송지 (자동 기본)
        $first = $this->service->createAddress([
            'user_id' => $user->id,
            'name' => '집',
            'recipient_name' => '홍길동',
            'recipient_phone' => '010-1234-5678',
            'zipcode' => '12345',
            'address' => '서울시 강남구',
        ]);

        // 두 번째 배송지 (기본 아님)
        $second = $this->service->createAddress([
            'user_id' => $user->id,
            'name' => '회사',
            'recipient_name' => '홍길동',
            'recipient_phone' => '010-1234-5678',
            'zipcode' => '54321',
            'address' => '서울시 서초구',
        ]);

        $first->refresh();
        $second->refresh();

        $this->assertTrue($first->is_default);
        $this->assertFalse($second->is_default);
    }

    /**
     * 새 배송지를 기본으로 만들면 앞의 기본이 풀린다.
     *
     * @return void 없음
     */
    public function test_create_address_with_is_default_clears_existing(): void
    {
        $user = User::factory()->create();

        $first = $this->service->createAddress([
            'user_id' => $user->id,
            'name' => '집',
            'recipient_name' => '홍길동',
            'recipient_phone' => '010-1234-5678',
            'zipcode' => '12345',
            'address' => '서울시 강남구',
        ]);

        // 두 번째를 기본으로 설정
        $second = $this->service->createAddress([
            'user_id' => $user->id,
            'name' => '회사',
            'recipient_name' => '홍길동',
            'recipient_phone' => '010-1234-5678',
            'zipcode' => '54321',
            'address' => '서울시 서초구',
            'is_default' => true,
        ]);

        $first->refresh();

        $this->assertFalse($first->is_default);
        $this->assertTrue($second->is_default);
    }

    /**
     * 배송지 칸을 고친다.
     *
     * @return void 없음
     */
    public function test_update_address_updates_fields(): void
    {
        $user = User::factory()->create();
        $address = UserAddress::factory()->create([
            'user_id' => $user->id,
            'name' => '집',
        ]);

        $result = $this->service->updateAddress($user->id, $address->id, [
            'name' => '본가',
        ]);

        $this->assertNotNull($result);
        $this->assertEquals('본가', $result->name);
    }

    /**
     * 기본 배송지를 수정하면서 기본 표시를 끈 값이 와도(같은 이름으로 덮어쓰기 포함) 기본 배송지가 사라지지 않는다.
     *
     * @return void 반환값 없음
     */
    public function test_update_address_keeps_current_default_when_flag_is_off(): void
    {
        $user = User::factory()->create();
        $default = UserAddress::factory()->create(['user_id' => $user->id, 'is_default' => true]);
        $other = UserAddress::factory()->create(['user_id' => $user->id, 'is_default' => false]);

        $result = $this->service->updateAddress($user->id, $default->id, ['recipient_name' => '새 이름', 'is_default' => false]);

        $this->assertSame('새 이름', $result->recipient_name);
        $this->assertTrue((bool) $default->fresh()->is_default);

        // 다른 배송지를 기본으로 정하면 옮겨 간다
        $this->service->updateAddress($user->id, $other->id, ['is_default' => true]);
        $this->assertTrue((bool) $other->fresh()->is_default);
        $this->assertFalse((bool) $default->fresh()->is_default);
    }

    /**
     * 남의 배송지는 고치지 못한다.
     *
     * @return void 없음
     */
    public function test_update_address_returns_null_for_non_owner(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $address = UserAddress::factory()->create(['user_id' => $user1->id]);

        $result = $this->service->updateAddress($user2->id, $address->id, [
            'name' => '변경',
        ]);

        $this->assertNull($result);
    }

    /**
     * 배송지를 지운다.
     *
     * @return void 없음
     */
    public function test_delete_address_removes_address(): void
    {
        $user = User::factory()->create();
        $address = UserAddress::factory()->create(['user_id' => $user->id, 'is_default' => false]);

        $result = $this->service->deleteAddress($user->id, $address->id);

        $this->assertTrue($result);
        $this->assertDatabaseMissing('ecommerce_user_addresses', ['id' => $address->id]);
    }

    /**
     * 남의 배송지는 지우지 못한다.
     *
     * @return void 없음
     */
    public function test_delete_address_returns_false_for_non_owner(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $address = UserAddress::factory()->create(['user_id' => $user1->id]);

        $result = $this->service->deleteAddress($user2->id, $address->id);

        $this->assertFalse($result);
        $this->assertDatabaseHas('ecommerce_user_addresses', ['id' => $address->id]);
    }

    /**
     * 기본 배송지를 지우면 다른 배송지가 기본이 된다.
     *
     * @return void 없음
     */
    public function test_delete_default_address_sets_new_default(): void
    {
        $user = User::factory()->create();

        $first = UserAddress::factory()->create([
            'user_id' => $user->id,
            'is_default' => true,
        ]);

        $second = UserAddress::factory()->create([
            'user_id' => $user->id,
            'is_default' => false,
        ]);

        $this->service->deleteAddress($user->id, $first->id);

        $second->refresh();
        $this->assertTrue($second->is_default);
    }

    /**
     * 기본 배송지를 바꾼다.
     *
     * @return void 없음
     */
    public function test_set_default_address_changes_default(): void
    {
        $user = User::factory()->create();

        $first = UserAddress::factory()->create([
            'user_id' => $user->id,
            'is_default' => true,
        ]);

        $second = UserAddress::factory()->create([
            'user_id' => $user->id,
            'is_default' => false,
        ]);

        $result = $this->service->setDefaultAddress($user->id, $second->id);

        $first->refresh();
        $second->refresh();

        $this->assertNotNull($result);
        $this->assertFalse($first->is_default);
        $this->assertTrue($second->is_default);
    }

    /**
     * 남의 배송지를 기본으로 정하지 못한다.
     *
     * @return void 없음
     */
    public function test_set_default_address_returns_null_for_non_owner(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $address = UserAddress::factory()->create(['user_id' => $user1->id]);

        $result = $this->service->setDefaultAddress($user2->id, $address->id);

        $this->assertNull($result);
    }

    // ===== generateUniqueName 테스트 =====

    /**
     * 같은 이름이 없으면 그대로 쓴다.
     *
     * @return void 없음
     */
    public function test_generate_unique_name_returns_base_name_when_no_duplicate(): void
    {
        $user = User::factory()->create();

        $result = $this->service->generateUniqueName($user->id, '새 배송지');

        $this->assertEquals('새 배송지', $result);
    }

    /**
     * 같은 이름이 있으면 번호를 붙인다.
     *
     * @return void 없음
     */
    public function test_generate_unique_name_appends_suffix_when_duplicate_exists(): void
    {
        $user = User::factory()->create();

        UserAddress::factory()->create([
            'user_id' => $user->id,
            'name' => '새 배송지',
        ]);

        $result = $this->service->generateUniqueName($user->id, '새 배송지');

        $this->assertEquals('새 배송지 (2)', $result);
    }

    /**
     * 번호는 차례로 커진다.
     *
     * @return void 없음
     */
    public function test_generate_unique_name_increments_suffix_sequentially(): void
    {
        $user = User::factory()->create();

        UserAddress::factory()->create([
            'user_id' => $user->id,
            'name' => '새 배송지',
        ]);
        UserAddress::factory()->create([
            'user_id' => $user->id,
            'name' => '새 배송지 (2)',
        ]);

        $result = $this->service->generateUniqueName($user->id, '새 배송지');

        $this->assertEquals('새 배송지 (3)', $result);
    }

    /**
     * 다른 회원의 이름은 보지 않는다.
     *
     * @return void 없음
     */
    public function test_generate_unique_name_ignores_other_users(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();

        UserAddress::factory()->create([
            'user_id' => $user1->id,
            'name' => '새 배송지',
        ]);

        $result = $this->service->generateUniqueName($user2->id, '새 배송지');

        $this->assertEquals('새 배송지', $result);
    }
}
