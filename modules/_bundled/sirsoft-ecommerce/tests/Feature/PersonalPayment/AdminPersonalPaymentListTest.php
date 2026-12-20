<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\PersonalPayment;

use App\Models\User;
use Carbon\Carbon;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTransactionStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsPersonalPayments;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 개인결제 관리자 목록(D9) — 결제수단·날짜 3종·검색 6종·정렬 5종·쪽 크기·최대 금액·내보내기 능력
 *
 * 시나리오 매니페스트: `tests/scenarios/admin-personal-payment.yaml`
 */
class AdminPersonalPaymentListTest extends ModuleTestCase
{
    use BuildsPersonalPayments;

    private const BASE = '/api/modules/sirsoft-ecommerce/admin/personal-payments';

    private User $admin;

    /**
     * 설정·관리자를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPersonalPaymentSettings();
        $this->admin = $this->personalPaymentAdmin();
    }

    /**
     * 목록 번호를 응답 순서대로 돌려줍니다.
     *
     * @param  string  $query  쿼리 문자열
     * @return array<int, string> 번호
     */
    private function numbers(string $query = ''): array
    {
        return array_column($this->actingAs($this->admin)->getJson(self::BASE.($query !== '' ? '?'.$query : ''))->assertOk()->json('data.data'), 'payment_number');
    }

    /**
     * 결제 완료 거래를 붙입니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  string  $method  수단
     * @param  Carbon|null  $paidAt  결제 시각
     * @return void 반환값 없음
     */
    private function markPaid(PersonalPayment $payment, string $method, ?Carbon $paidAt = null): void
    {
        $paidAt ??= now();
        PersonalPaymentTransaction::create([
            'personal_payment_id' => $payment->id, 'payment_method' => $method, 'pg_provider' => $this->pg,
            'status' => PersonalPaymentTransactionStatusEnum::PAID, 'amount' => $payment->amount, 'pg_amount' => $payment->amount, 'paid_at' => $paidAt,
        ]);
        $payment->forceFill(['status' => PersonalPaymentStatusEnum::PAID, 'paid_amount' => $payment->amount, 'paid_at' => $paidAt])->save();
    }

    /**
     * 결제수단 필터 — 결제 완료 건은 실제 결제한 수단, 결제 전 건은 허용 목록으로 본다 (D9)
     *
     * @scenario list_filter=payment_method
     *
     * @effects personal_payment_list_filters_and_counts
     *
     * @return void 반환값 없음
     */
    public function test_payment_method_filter(): void
    {
        [$cardOnly] = $this->makePersonalPayment(['allowed_payment_methods' => ['card']]);
        [$dbankOnly] = $this->makePersonalPayment(['allowed_payment_methods' => ['dbank']]);
        [$paidPhone] = $this->makePersonalPayment(['allowed_payment_methods' => ['card', 'phone']]);
        $this->markPaid($paidPhone, 'phone');

        $this->assertSame([$cardOnly->payment_number], $this->numbers('payment_method[]=card'));
        $this->assertSame([$dbankOnly->payment_number], $this->numbers('payment_method[]=dbank'));
        $this->assertSame([$paidPhone->payment_number], $this->numbers('payment_method[]=phone'));
        $this->assertEqualsCanonicalizing([$cardOnly->payment_number, $dbankOnly->payment_number], $this->numbers('payment_method[]=card&payment_method[]=dbank'));
    }

    /**
     * 날짜 종류 3종(created_at·expires_at·paid_at) — 고른 종류의 칸으로만 범위를 건다 (D9)
     *
     * @scenario list_filter=date_created_at|date_expires_at|date_paid_at
     *
     * @effects personal_payment_list_date_type_filters
     *
     * @return void 반환값 없음
     */
    public function test_date_type_filters(): void
    {
        [$created] = $this->makePersonalPayment();
        [$expires] = $this->makePersonalPayment();
        [$paid] = $this->makePersonalPayment();
        PersonalPayment::whereKey($created->id)->update(['created_at' => Carbon::parse('2025-01-15 03:00:00', 'UTC')]);
        $expires->forceFill(['expires_at' => Carbon::parse('2030-03-15 03:00:00', 'UTC')])->save();
        $this->markPaid($paid, 'card', Carbon::parse('2025-06-15 03:00:00', 'UTC'));

        $this->assertSame([$created->payment_number], $this->numbers('date_type=created_at&start_date=2025-01-14&end_date=2025-01-16'));
        $this->assertSame([$expires->payment_number], $this->numbers('date_type=expires_at&start_date=2030-03-14&end_date=2030-03-16'));
        $this->assertSame([$paid->payment_number], $this->numbers('date_type=paid_at&start_date=2025-06-14&end_date=2025-06-16'));
        // 같은 범위라도 종류가 다르면 걸리지 않는다
        $this->assertSame([], $this->numbers('date_type=paid_at&start_date=2025-01-14&end_date=2025-01-16'));
        $this->assertSame([], $this->numbers('date_type=created_at&start_date=2030-03-14&end_date=2030-03-16'));
    }

    /**
     * 검색 필드 6종 — 번호·받는 사람 이름·휴대폰(숫자만 대조)·이메일(받는 사람·회원)·결제 내용·원 주문 번호 (D9)
     *
     * @scenario list_filter=search_payment_number|search_recipient_name|search_recipient_phone|search_member_email|search_title|search_order_number
     *
     * @effects personal_payment_list_search_fields
     *
     * @return void 반환값 없음
     */
    public function test_search_fields(): void
    {
        $member = User::factory()->create(['email' => 'pp930-member@example.com']);
        $order = Order::factory()->create();
        [$a] = $this->makePersonalPayment(['recipient_name' => '김가나', 'recipient_phone' => '010-1111-2222', 'title' => '[pp930] 제주 추가 배송비']);
        [$b] = $this->makePersonalPayment(['recipient_type' => 'member', 'user_uuid' => $member->uuid, 'recipient_name' => '이다라', 'recipient_phone' => '010-3333-4444', 'title' => '[pp930] 사이즈 차액', 'order_number' => $order->order_number]);
        [$c] = $this->makePersonalPayment(['recipient_name' => '박마바', 'recipient_phone' => '010-5555-6666', 'recipient_email' => 'guest930@example.com', 'title' => '[pp930] 각인 비용']);

        $this->assertSame([$a->payment_number], $this->numbers('search_field=payment_number&search_keyword='.$a->payment_number));
        $this->assertSame([$b->payment_number], $this->numbers('search_field=recipient_name&search_keyword=이다'));
        $this->assertSame([$c->payment_number], $this->numbers('search_field=recipient_phone&search_keyword=5555-66'));
        $this->assertSame([$b->payment_number], $this->numbers('search_field=member_email&search_keyword=pp930-member'));
        $this->assertSame([$c->payment_number], $this->numbers('search_field=member_email&search_keyword=guest930'));
        $this->assertSame([$a->payment_number], $this->numbers('search_field=title&search_keyword=제주'));
        $this->assertSame([$b->payment_number], $this->numbers('search_field=order_number&search_keyword='.$order->order_number));

        // 필드를 고르면 다른 칸의 값으로는 걸리지 않는다
        $this->assertSame([], $this->numbers('search_field=title&search_keyword=김가나'));
        $this->assertSame([], $this->numbers('search_field=recipient_name&search_keyword=제주'));
    }

    /**
     * 정렬 5종 — created_at 오름·내림, amount 오름·내림, expires_at 오름 (D9)
     *
     * @scenario list_filter=sort_created_at_desc|sort_created_at_asc|sort_amount_desc|sort_amount_asc|sort_expires_at_asc
     *
     * @effects personal_payment_list_sorts
     *
     * @return void 반환값 없음
     */
    public function test_sorts(): void
    {
        [$first] = $this->makePersonalPayment(['amount' => 3000]);
        [$second] = $this->makePersonalPayment(['amount' => 9000]);
        [$third] = $this->makePersonalPayment(['amount' => 6000]);
        PersonalPayment::whereKey($first->id)->update(['created_at' => now()->subDays(3), 'expires_at' => now()->addDays(2)]);
        PersonalPayment::whereKey($second->id)->update(['created_at' => now()->subDays(2), 'expires_at' => now()->addDays(9)]);
        PersonalPayment::whereKey($third->id)->update(['created_at' => now()->subDay(), 'expires_at' => now()->addDays(5)]);
        [$f, $s, $t] = [$first->payment_number, $second->payment_number, $third->payment_number];

        $this->assertSame([$t, $s, $f], $this->numbers(), '기본은 최근 생성 순');
        $this->assertSame([$t, $s, $f], $this->numbers('sort=created_at_desc'));
        $this->assertSame([$f, $s, $t], $this->numbers('sort=created_at_asc'));
        $this->assertSame([$s, $t, $f], $this->numbers('sort=amount_desc'));
        $this->assertSame([$f, $t, $s], $this->numbers('sort=amount_asc'));
        $this->assertSame([$f, $t, $s], $this->numbers('sort=expires_at_asc'));
        $this->actingAs($this->admin)->getJson(self::BASE.'?sort=title_asc')->assertStatus(422);
    }

    /**
     * 쪽 크기 — per_page 만큼만 싣고 페이지 정보가 그 수를 말한다, 허용 밖 값은 422 (D9)
     *
     * @scenario list_filter=per_page
     *
     * @effects personal_payment_list_page_size
     *
     * @return void 반환값 없음
     */
    public function test_page_size(): void
    {
        for ($i = 0; $i < 21; $i++) {
            $this->makePersonalPayment(['amount' => 1000 + $i]);
        }
        $this->actingAs($this->admin);

        $page = $this->getJson(self::BASE.'?per_page=20')->assertOk();
        $this->assertCount(20, $page->json('data.data'));
        $this->assertSame(20, $page->json('data.pagination.per_page'));
        $this->assertSame(21, $page->json('data.pagination.total'));
        $this->assertSame(2, $page->json('data.pagination.last_page'));

        $this->assertCount(10, $this->getJson(self::BASE.'?per_page=10')->json('data.data'));
        $this->assertCount(1, $this->getJson(self::BASE.'?per_page=20&page=2')->json('data.data'));
        $this->getJson(self::BASE.'?per_page=7')->assertStatus(422);
    }

    /**
     * 금액 상한 — max_amount 이하만 (min_amount 와 함께 범위) (D9)
     *
     * @scenario list_filter=max_amount
     *
     * @effects personal_payment_list_filters_and_counts
     *
     * @return void 반환값 없음
     */
    public function test_max_amount(): void
    {
        [$low] = $this->makePersonalPayment(['amount' => 3000]);
        [$mid] = $this->makePersonalPayment(['amount' => 6000]);
        [$high] = $this->makePersonalPayment(['amount' => 9000]);

        $this->assertEqualsCanonicalizing([$low->payment_number, $mid->payment_number], $this->numbers('max_amount=6000'));
        $this->assertSame([$mid->payment_number], $this->numbers('min_amount=4000&max_amount=8000'));
        $this->assertNotContains($high->payment_number, $this->numbers('max_amount=8999'));
    }

    /**
     * abilities.can_export — 내보내기 요청 권한이 있으면 참, 없으면 거짓 (D6·D9)
     *
     * @scenario list_filter=can_export
     *
     * @effects personal_payment_list_export_ability
     *
     * @return void 반환값 없음
     */
    public function test_can_export_ability(): void
    {
        $this->makePersonalPayment();

        $this->assertFalse($this->actingAs($this->admin)->getJson(self::BASE)->assertOk()->json('data.abilities.can_export'));

        $exporter = $this->createAdminUser(['sirsoft-ecommerce.personal-payments.read', 'sirsoft-ecommerce.exports.create']);
        $this->app['auth']->forgetGuards();
        $this->assertTrue($this->actingAs($exporter)->getJson(self::BASE)->assertOk()->json('data.abilities.can_export'));
    }
}
