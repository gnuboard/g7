<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\PersonalPayment;

use App\Enums\PermissionType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsPersonalPayments;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 마이페이지 개인결제(I) — GET user/personal-payments 는 본인(회원 받는 사람) 건만, 같은 휴대폰의 비회원 받는 사람 건은 보이지 않는다
 *
 * 시나리오 매니페스트: `tests/scenarios/personal-payment-checkout.yaml`
 */
class MypagePersonalPaymentTest extends ModuleTestCase
{
    use BuildsPersonalPayments;

    private const URL = '/api/modules/sirsoft-ecommerce/user/personal-payments';

    /**
     * 설정과 회원 역할의 「내 개인결제 조회」 권한을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPersonalPaymentSettings();
        $this->createDefaultRoles();
        $permission = Permission::firstOrCreate(
            ['identifier' => 'sirsoft-ecommerce.user-personal-payments.read'],
            ['name' => ['ko' => '내 개인결제 조회', 'en' => 'Read My Personal Payments'], 'type' => PermissionType::User],
        );
        Role::where('identifier', 'user')->firstOrFail()->permissions()->syncWithoutDetaching([$permission->id]);
    }

    /**
     * 본인 건만 — 다른 회원 건, 같은 휴대폰·같은 이름의 비회원 받는 사람 건은 목록에 없다 (I·S13)
     *
     * @scenario mypage=own_only|guest_same_phone_hidden
     *
     * @effects mypage_lists_only_own_member_payments
     *
     * @return void 반환값 없음
     */
    public function test_lists_only_own_member_payments(): void
    {
        $me = $this->createUser();
        $me->forceFill(['mobile' => '01012345678'])->save();
        $other = $this->createUser();
        [$mine] = $this->makePersonalPayment(['recipient_type' => 'member', 'user_uuid' => $me->uuid, 'title' => '[pp930] 내 건']);
        $this->makePersonalPayment(['recipient_type' => 'member', 'user_uuid' => $other->uuid, 'title' => '[pp930] 남의 건']);
        $this->makePersonalPayment(['recipient_type' => 'guest', 'recipient_name' => $me->name, 'recipient_phone' => '010-1234-5678', 'title' => '[pp930] 같은 휴대폰 비회원 건']);

        $response = $this->actingAs($me)->getJson(self::URL)->assertOk();

        $this->assertSame([$mine->payment_number], array_column($response->json('data.data'), 'payment_number'));
        $this->assertSame(1, $response->json('data.pagination.total'));
        $this->assertStringContainsString('/personal-payment/', (string) $response->json('data.data.0.link_url'));
    }

    /**
     * 비로그인은 목록을 볼 수 없다 (I)
     *
     * @scenario mypage=guest_viewer
     *
     * @effects mypage_lists_only_own_member_payments
     *
     * @return void 반환값 없음
     */
    public function test_guest_cannot_list(): void
    {
        $this->makePersonalPayment();

        $status = $this->getJson(self::URL)->getStatusCode();
        $this->assertContains($status, [401, 403]);
    }
}
