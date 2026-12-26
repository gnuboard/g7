<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature;

require_once __DIR__.'/../ModuleTestCase.php';

use App\Contracts\Repositories\FieldDefinitionRepositoryInterface;
use App\Fields\FieldSetRegistry;
use App\Models\ActivityLog;
use App\Models\FieldDefinition;
use App\Models\User;
use App\Services\FieldDefinitionService;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Exports\ExportField;
use Modules\Sirsoft\Ecommerce\Exports\ExportTypeRegistry;
use Modules\Sirsoft\Ecommerce\Fields\OrderContactFields;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Services\GuestOrderAuthService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * 주문 뒤의 주문서 추가 항목 — 수정(관리자, 주문한 회원, 비회원)과 주문 내보내기의 열
 *
 * @scenario-manifest tests/scenarios/order-extra-fields-update.yaml
 */
#[Group('ecommerce')]
#[Group('fields')]
class OrderExtraFieldsUpdateTest extends ModuleTestCase
{
    private const BASE = '/api/modules/sirsoft-ecommerce';

    /**
     * 항목 선언을 동기화합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->createDefaultRoles();
        app(FieldSetRegistry::class)->flush();
        $this->syncMemberFieldDeclarations();
    }

    /**
     * 항목 정의 메모를 비웁니다 (롤백된 행이 다음 테스트에 남지 않게).
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        app(FieldDefinitionRepositoryInterface::class)->forgetMemo();
        app(FieldSetRegistry::class)->flush();

        parent::tearDown();
    }

    /**
     * 운영자가 주문서에 추가한 항목을 만듭니다.
     *
     * @param  string  $key  항목 키
     * @param  array<string, mixed>  $attributes  덮어쓸 속성
     * @return FieldDefinition 만든 항목
     */
    private function custom(string $key, array $attributes = []): FieldDefinition
    {
        $definition = FieldDefinition::create(array_merge([
            'field_set' => OrderContactFields::SET,
            'key' => $key,
            'type' => 'text',
            'source_type' => 'custom',
            'source_identifier' => 'custom',
            'storage' => 'value',
            'name' => ['ko' => $key.' 이름', 'en' => $key.' name'],
            'enabled' => true,
            'required' => false,
            'sort_order' => 500,
        ], $attributes));
        app(FieldDefinitionRepositoryInterface::class)->forgetMemo();

        return $definition->refresh();
    }

    /**
     * 추가 항목 값이 든 주문을 만듭니다.
     *
     * @param  User|null  $user  주문한 회원 (비회원이면 null)
     * @param  array<string, mixed>  $values  항목 키 => 값
     * @param  OrderStatusEnum  $status  주문 상태
     * @return Order 주문
     */
    private function order(?User $user, array $values, OrderStatusEnum $status = OrderStatusEnum::PAYMENT_COMPLETE): Order
    {
        $order = Order::factory()->create(['user_id' => $user?->id, 'order_status' => $status, 'ordered_at' => now()]);
        app(OrderContactFields::class)->store($order, $values, $user);

        return $order->refresh();
    }

    /**
     * 주문에 저장된 글 값을 항목 키로 반환합니다.
     *
     * @param  Order  $order  주문
     * @return array<string, string|null> 항목 키 => 값
     */
    private function stored(Order $order): array
    {
        return DB::table('field_values')
            ->join('field_definitions', 'field_definitions.id', '=', 'field_values.field_definition_id')
            ->where('field_values.owner_type', OrderContactFields::OWNER_TYPE)
            ->where('field_values.owner_id', $order->id)
            ->pluck('field_values.value_text', 'field_definitions.key')
            ->all();
    }

    /**
     * 주문한 회원이 배송 전에 값을 고치고, 응답과 저장값과 주문 기록이 함께 바뀐다.
     *
     * @scenario case=member_update
     *
     * @effects order_extra_fields_updated
     *
     * @return void 반환값 없음
     */
    public function test_member_updates_own_order_before_shipping(): void
    {
        $this->custom('engraving', ['required' => true]);
        $this->custom('note');
        $member = $this->createUser();
        $order = $this->order($member, ['engraving' => '사랑해오', 'note' => '메모']);

        $this->actingAs($member)->getJson(self::BASE.'/user/orders/'.$order->id)
            ->assertOk()
            ->assertJsonPath('data.extra_fields_form.editable', true)
            ->assertJsonPath('data.extra_fields_form.fields.0.name', 'extra_fields.engraving')
            ->assertJsonPath('data.extra_fields_form.values.engraving', '사랑해오');

        $this->actingAs($member)
            ->putJson(self::BASE.'/user/orders/'.$order->id.'/extra-fields', ['extra_fields' => ['engraving' => '사랑해요', 'note' => null]])
            ->assertOk()
            ->assertJsonPath('data.order.extra_fields.0.display_value', '사랑해요');

        $this->assertSame(['engraving' => '사랑해요'], $this->stored($order));
        $this->assertSame('사랑해요', $order->refresh()->order_meta[OrderContactFields::SNAPSHOT_META_KEY][0]['display_value']);
        $this->assertCount(1, $order->order_meta[OrderContactFields::SNAPSHOT_META_KEY]);
    }

    /**
     * 주문서와 같은 검증을 건다 — 필수 항목을 비우면 422 이고 값은 그대로다.
     *
     * @scenario case=required
     *
     * @effects order_extra_fields_validated
     *
     * @return void 반환값 없음
     */
    public function test_required_field_cannot_be_cleared(): void
    {
        $this->custom('engraving', ['required' => true]);
        $member = $this->createUser();
        $order = $this->order($member, ['engraving' => '원래 값']);

        $this->actingAs($member)
            ->putJson(self::BASE.'/user/orders/'.$order->id.'/extra-fields', ['extra_fields' => ['engraving' => '']])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['extra_fields.engraving']);

        $this->assertSame(['engraving' => '원래 값'], $this->stored($order));
    }

    /**
     * 남의 주문은 찾을 수 없다고 답한다.
     *
     * @scenario case=other_member
     *
     * @effects order_extra_fields_denied
     *
     * @return void 반환값 없음
     */
    public function test_other_member_gets_not_found(): void
    {
        $this->custom('engraving');
        $order = $this->order($this->createUser(), ['engraving' => '원래 값']);

        $this->actingAs($this->createUser())
            ->putJson(self::BASE.'/user/orders/'.$order->id.'/extra-fields', ['extra_fields' => ['engraving' => '침입']])
            ->assertNotFound();

        $this->assertSame(['engraving' => '원래 값'], $this->stored($order));
    }

    /**
     * 배송 전이 아닌 상태의 예.
     *
     * @return array<string, array{0: OrderStatusEnum}> 이름 => 상태
     */
    public static function lockedStatuses(): array
    {
        return [
            '배송 중' => [OrderStatusEnum::SHIPPING],
            '배송 완료' => [OrderStatusEnum::DELIVERED],
            '취소' => [OrderStatusEnum::CANCELLED],
        ];
    }

    /**
     * 배송이 시작됐거나 취소된 주문은 손님도 관리자도 고칠 수 없다.
     *
     * @scenario case=locked
     *
     * @effects order_extra_fields_locked_after_shipping
     *
     * @param  OrderStatusEnum  $status  주문 상태
     * @return void 반환값 없음
     */
    #[DataProvider('lockedStatuses')]
    public function test_locked_after_shipping_starts(OrderStatusEnum $status): void
    {
        $this->custom('engraving');
        $member = $this->createUser();
        $order = $this->order($member, ['engraving' => '원래 값'], $status);
        $body = ['extra_fields' => ['engraving' => '늦은 수정']];

        $this->actingAs($member)->getJson(self::BASE.'/user/orders/'.$order->id)
            ->assertOk()->assertJsonPath('data.extra_fields_form.editable', false);
        $this->actingAs($member)->putJson(self::BASE.'/user/orders/'.$order->id.'/extra-fields', $body)->assertStatus(422);

        $admin = $this->createAdminUser(['sirsoft-ecommerce.orders.read', 'sirsoft-ecommerce.orders.update']);
        $this->actingAs($admin, 'sanctum')->putJson(self::BASE.'/admin/orders/'.$order->id.'/extra-fields', $body)->assertStatus(422);

        $this->assertSame(['engraving' => '원래 값'], $this->stored($order));
    }

    /**
     * 비회원은 주문 조회로 확인한 자기 주문만 고친다.
     *
     * @scenario case=guest_update
     *
     * @effects order_extra_fields_updated
     *
     * @return void 반환값 없음
     */
    public function test_guest_updates_with_order_token_only(): void
    {
        $this->custom('engraving');
        $order = $this->order(null, ['engraving' => '원래 값']);
        $url = self::BASE.'/guest/orders/'.$order->order_number.'/extra-fields';
        $body = ['extra_fields' => ['engraving' => '비회원 수정']];

        // 토큰이 없으면 주문이 있는지도 알리지 않는다
        $this->putJson($url, $body)->assertNotFound();
        $this->assertSame(['engraving' => '원래 값'], $this->stored($order));

        $token = app(GuestOrderAuthService::class)->issueForOrder($order)['token'];
        $this->putJson($url, $body, ['X-Guest-Order-Token' => $token])
            ->assertOk()
            ->assertJsonPath('data.extra_fields.0.display_value', '비회원 수정')
            ->assertJsonPath('data.extra_fields_form.values.engraving', '비회원 수정');

        $this->assertSame(['engraving' => '비회원 수정'], $this->stored($order));
    }

    /**
     * 관리자는 수정 권한이 있을 때만 고치고, 활동 기록에는 바뀐 항목의 이름만 남는다(값은 남기지 않는다).
     *
     * @scenario case=admin_update
     *
     * @effects order_extra_fields_updated, order_extra_fields_logged_without_values
     *
     * @return void 반환값 없음
     */
    public function test_admin_updates_and_log_has_names_without_values(): void
    {
        $this->custom('engraving');
        $this->custom('note');
        $order = $this->order($this->createUser(), ['engraving' => '원래 값', 'note' => '그대로']);
        $url = self::BASE.'/admin/orders/'.$order->id.'/extra-fields';
        $body = ['extra_fields' => ['engraving' => '관리자 수정', 'note' => '그대로']];

        $reader = $this->createAdminUser(['sirsoft-ecommerce.orders.read']);
        $this->actingAs($reader, 'sanctum')->putJson($url, $body)->assertForbidden();

        $admin = $this->createAdminUser(['sirsoft-ecommerce.orders.read', 'sirsoft-ecommerce.orders.update']);
        $this->actingAs($admin, 'sanctum')->putJson($url, $body)
            ->assertOk()
            ->assertJsonPath('data.extra_fields.0.display_value', '관리자 수정');

        $log = ActivityLog::query()->where('action', 'order.update_extra_fields')->latest('id')->firstOrFail();
        $this->assertEquals(['engraving' => ['ko' => 'engraving 이름', 'en' => 'engraving name']], $log->properties['field_names']);
        $this->assertStringNotContainsString('관리자 수정', json_encode($log->toArray(), JSON_UNESCAPED_UNICODE));
        foreach (['ko' => 'engraving 이름', 'en' => 'engraving name'] as $locale => $name) {
            app()->setLocale($locale);
            $this->assertStringContainsString($name, $log->fresh()->localized_description);
        }
    }

    /**
     * 운영자가 이미 지운 항목의 주문 기록은 다른 항목을 고쳐도 남는다.
     *
     * @scenario case=deleted_field
     *
     * @effects deleted_field_snapshot_kept
     *
     * @return void 반환값 없음
     */
    public function test_update_keeps_snapshot_of_deleted_field(): void
    {
        $this->custom('engraving');
        $gone = $this->custom('gone', ['sort_order' => 510]);
        $member = $this->createUser();
        $order = $this->order($member, ['engraving' => '원래 값', 'gone' => '지운 항목 값']);
        app(FieldDefinitionService::class)->delete($gone);
        app(FieldDefinitionRepositoryInterface::class)->forgetMemo();

        $response = $this->actingAs($member)
            ->putJson(self::BASE.'/user/orders/'.$order->id.'/extra-fields', ['extra_fields' => ['engraving' => null]])
            ->assertOk();

        $this->assertSame(['gone'], collect($response->json('data.order.extra_fields'))->pluck('key')->all());
        $this->assertSame('지운 항목 값', $response->json('data.order.extra_fields.0.display_value'));
    }

    /**
     * 주문 내보내기에 추가 항목마다 개인정보 열이 생기고, 값은 주문 묶음마다 한 번만 읽는다.
     *
     * @scenario case=export
     *
     * @effects order_export_has_extra_field_columns
     *
     * @return void 반환값 없음
     */
    public function test_export_has_a_personal_column_per_extra_field(): void
    {
        $this->custom('engraving');
        $this->custom('gift', ['type' => 'choice', 'sort_order' => 510, 'options' => [
            ['value' => 'yes', 'label' => ['ko' => '선물 포장', 'en' => 'Gift wrap']],
        ]]);
        $first = $this->order($this->createUser(), ['engraving' => '하나', 'gift' => 'yes']);
        $second = $this->order(null, ['engraving' => '둘']);

        $type = app(ExportTypeRegistry::class)->find('orders');
        foreach (['order', 'order_option'] as $unit) {
            $fields = $type->fields($unit);
            $this->assertArrayHasKey('extra_fields.engraving', $fields);
            $this->assertTrue($fields['extra_fields.engraving']->personal);
            $this->assertSame('engraving 이름', $fields['extra_fields.engraving']->label());
            $this->assertArrayNotHasKey('extra_fields.orderer_email', $fields);
        }

        DB::enableQueryLog();
        $values = [];
        $fields = $type->fields('order');
        foreach ($type->rows(Order::query()->whereIn('id', [$first->id, $second->id]), 'order') as [$row]) {
            $values[$row->id] = [($fields['extra_fields.engraving']->resolver)($row), ($fields['extra_fields.gift']->resolver)($row)];
        }
        $reads = collect(DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], 'field_values'))->count();
        DB::disableQueryLog();

        $this->assertSame([$second->id => ['둘', null], $first->id => ['하나', '선물 포장']], $values);
        $this->assertSame(1, $reads);
    }

    /**
     * 추가 항목이 없는 사이트의 내보내기 열은 종전과 같고 값 테이블을 읽지 않는다.
     *
     * @scenario case=export
     *
     * @effects order_export_unchanged_without_extra_fields
     *
     * @return void 반환값 없음
     */
    public function test_export_is_unchanged_without_extra_fields(): void
    {
        $order = $this->order(null, []);
        $type = app(ExportTypeRegistry::class)->find('orders');

        $this->assertSame([], array_filter(array_keys($type->fields('order')), fn (string $key) => str_starts_with($key, 'extra_fields.')));
        $this->assertContainsOnlyInstancesOf(ExportField::class, $type->fields('order'));

        DB::enableQueryLog();
        iterator_to_array($type->rows(Order::query()->whereKey($order->id), 'order'), false);
        $reads = collect(DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], 'field_values'))->count();
        DB::disableQueryLog();
        $this->assertSame(0, $reads);
    }

    /**
     * 「오늘부터」로 받은 날짜가 지난 주문도 다른 항목을 고칠 수 있고, 겹침 금지 항목은 자기 값과 부딪치지 않는다.
     *
     * @scenario case=member_update
     *
     * @effects order_extra_fields_updated, passed_relative_date_does_not_block_update
     *
     * @return void 반환값 없음
     */
    public function test_unchanged_values_do_not_block_editing(): void
    {
        $this->custom('wish_date', ['type' => 'date', 'constraints' => ['min' => 'today']]);
        $this->custom('coupon_no', ['constraints' => ['unique' => true]]);
        $this->custom('note');
        $member = $this->createUser();
        $order = $this->order($member, ['wish_date' => '2020-01-01', 'coupon_no' => 'A-1', 'note' => '전']);
        $url = self::BASE.'/user/orders/'.$order->id.'/extra-fields';

        $this->actingAs($member)->putJson($url, ['extra_fields' => ['wish_date' => '2020-01-01', 'coupon_no' => 'A-1', 'note' => '후']])->assertOk();
        $this->assertSame('후', $this->stored($order)['note']);
        $this->putJson($url, ['extra_fields' => ['wish_date' => '2020-01-02']])
            ->assertStatus(422)->assertJsonValidationErrors(['extra_fields.wish_date']);
    }
}
