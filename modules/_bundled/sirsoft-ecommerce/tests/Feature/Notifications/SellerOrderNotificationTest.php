<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Notifications;

use App\Extension\Helpers\NotificationSyncHelper;
use App\Extension\HookListenerRegistrar;
use App\Extension\HookManager;
use App\Listeners\NotificationHookListener;
use App\Models\NotificationDefinition;
use App\Services\NotificationDefinitionService;
use Modules\Sirsoft\Ecommerce\Enums\DeliveryMemoPresetEnum;
use Modules\Sirsoft\Ecommerce\Listeners\EcommerceNotificationDataListener;
use Modules\Sirsoft\Ecommerce\Listeners\NotifySellersOnNewOrderListener;
use Modules\Sirsoft\Ecommerce\Models\Category;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderAddress;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Module;
use Modules\Sirsoft\Ecommerce\Services\SellerOrderNotifier;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use Tests\Support\Concerns\CapturesSentMail;

/**
 * 판매자 주문 알림 — 판매자별로 묶어 자기 상품만 알린다
 */
class SellerOrderNotificationTest extends ModuleTestCase
{
    use CapturesSentMail;

    /**
     * 판매자 이메일과 대표 분류를 정해 주문 상품을 더합니다.
     *
     * @param  Order  $order  주문
     * @param  string  $name  상품명
     * @param  int  $price  단가 (수량 2)
     * @param  string|null  $email  상품의 판매자 이메일
     * @param  string|null  $categoryEmail  대표 분류의 판매자 이메일 (null 이면 분류 없음)
     * @return OrderOption 주문 상품
     */
    private function line(Order $order, string $name, int $price, ?string $email, ?string $categoryEmail = null): OrderOption
    {
        $product = Product::factory()->onSale()->create(['name' => ['ko' => $name], 'seller_email' => $email]);
        if ($categoryEmail !== null) {
            $category = Category::create([
                'name' => ['ko' => '분류'], 'slug' => 'seller-'.uniqid(), 'is_active' => true, 'depth' => 0, 'sort_order' => 1, 'path' => '', 'seller_email' => $categoryEmail,
            ]);
            $product->categories()->attach($category->id, ['is_primary' => true]);
        }

        return OrderOption::factory()->forOrder($order)->create([
            'product_id' => $product->id, 'product_name' => ['ko' => $name], 'quantity' => 2, 'unit_price' => $price, 'subtotal_price' => $price * 2,
        ]);
    }

    /**
     * 주소는 상품 → 대표 분류 순으로 찾고, 같은 주소는 대소문자·공백과 관계없이 한 묶음이다. 주소가 없거나 지워진 상품, 지워진 분류의 주소는 빠진다.
     *
     * @scenario case=group
     *
     * @effects seller_address_resolved_product_first, same_seller_grouped_once, product_without_seller_skipped
     *
     * @return void 반환값 없음
     */
    public function test_groups_by_seller_address(): void
    {
        $order = Order::factory()->create();
        $a = $this->line($order, '가', 1000, 'a@example.test', 'cat@example.test');
        $a2 = $this->line($order, '나', 1000, ' A@Example.test ');
        $b = $this->line($order, '다', 1000, null, 'cat@example.test');
        $this->line($order, '라', 1000, null);
        $gone = $this->line($order, '마', 1000, 'gone@example.test');
        $gone->product->delete();
        // 지워진 분류의 주소로는 보내지 않는다
        $this->line($order, '바', 1000, null, 'gone-cat@example.test')->product->categories()->first()->delete();

        $this->assertSame(
            ['a@example.test' => [$a->id, $a2->id], 'cat@example.test' => [$b->id]],
            app(SellerOrderNotifier::class)->groupBySeller($order->fresh()),
        );
    }

    /**
     * 판매자마다 훅을 한 번 내고, 메일 자료에는 자기 상품과 그 합계만 있다. 받는 사람은 그 주소 하나다.
     *
     * @scenario case=data
     *
     * @effects seller_hook_fires_once_per_seller, seller_sees_only_own_items, seller_mail_goes_to_address
     *
     * @return void 반환값 없음
     */
    public function test_each_seller_gets_only_own_items(): void
    {
        $order = Order::factory()->create(['total_amount' => 98765432]);
        $this->line($order, '사과 상자', 1000, 'a@example.test');
        $this->line($order, '배 상자', 3000, 'b@example.test');
        $this->line($order, '주인 없는 상품', 5000, null);

        $calls = [];
        $spy = function (...$args) use (&$calls): void {
            $calls[] = $args;
        };
        HookManager::addAction(SellerOrderNotifier::HOOK, $spy, 1);
        try {
            $this->assertSame(2, app(SellerOrderNotifier::class)->notify($order->fresh()));
        } finally {
            HookManager::removeAction(SellerOrderNotifier::HOOK, $spy);
        }
        $this->assertSame(['a@example.test', 'b@example.test'], array_column($calls, 1));

        $listener = app(EcommerceNotificationDataListener::class);
        $result = $listener->extractData(['notifiable' => null, 'notifiables' => null, 'data' => [], 'context' => []], 'new_order_seller', $calls[0]);
        $this->assertStringContainsString('사과 상자', $result['data']['items_summary']);
        $this->assertStringContainsString('2,000', $result['data']['items_total_amount']);

        $json = json_encode($result['data'], JSON_UNESCAPED_UNICODE);
        foreach (['배 상자', '주인 없는 상품', '98765432', '98,765,432', 'b@example.test'] as $other) {
            $this->assertStringNotContainsString($other, $json);
        }

        $recipients = collect($result['context']['related_users'])->flatten(1);
        $this->assertSame(['a@example.test'], $recipients->map(fn ($recipient) => $recipient->routeNotificationFor('mail') ?? $recipient->email)->values()->all());
    }

    /**
     * 판매자 이메일이 하나도 없는 상점은 훅이 나지 않는다.
     *
     * @scenario case=none
     *
     * @effects no_hook_without_seller_address
     *
     * @return void 반환값 없음
     */
    public function test_no_seller_no_hook(): void
    {
        $order = Order::factory()->create();
        $this->line($order, '사과', 1000, null);
        $this->assertSame(0, app(SellerOrderNotifier::class)->notify($order->fresh()));
    }

    /**
     * 주문서에서 고른 배송 메모는 저장된 코드가 아니라 고객이 본 문구로 나가고, 직접 쓴 메모는 그대로 나간다.
     *
     * @scenario case=data
     *
     * @effects seller_mail_shows_delivery_memo_label
     *
     * @return void 반환값 없음
     */
    public function test_delivery_memo_is_readable(): void
    {
        $order = Order::factory()->create();
        $this->line($order, '사과', 1000, 'a@example.test');
        $address = OrderAddress::factory()->forOrder($order)->create(['address_type' => 'shipping', 'delivery_memo' => DeliveryMemoPresetEnum::DOOR->value]);
        $memo = fn (): string => app(EcommerceNotificationDataListener::class)->extractData(
            ['notifiable' => null, 'notifiables' => null, 'data' => [], 'context' => []],
            'new_order_seller',
            [$order->fresh(), 'a@example.test', $order->options()->pluck('id')->all()],
        )['data']['shipping_memo'];

        $this->assertSame(__('sirsoft-ecommerce::enums.delivery_memo_preset.door'), $memo());
        $address->update(['delivery_memo' => '경비실 옆 무인함']);
        $this->assertSame('경비실 옆 무인함', $memo());
    }

    /**
     * 고객이 고른 추가옵션과 직접 적은 글이 상품 줄에 나온다. 적은 글의 태그와 줄바꿈은 걷는다. 추가옵션이 없으면 줄 모양이 그대로다.
     *
     * @scenario case=data
     *
     * @effects seller_mail_shows_additional_options
     *
     * @return void 반환값 없음
     */
    public function test_additional_options_are_listed(): void
    {
        $order = Order::factory()->create();
        $line = $this->line($order, '머그컵', 1000, 'a@example.test');
        $line->update(['option_name' => ['ko' => '흰색'], 'additional_options_snapshot' => [
            ['additional_option_id' => 1, 'value_id' => 2, 'name' => ['ko' => '각인', 'en' => 'Engraving'], 'price_adjustment' => 5000, 'custom_text' => "HAPPY <a href=\"https://evil.example\">DAY</a>\n둘째 줄"],
            ['additional_option_id' => 3, 'value_id' => 4, 'name' => ['ko' => '선물 포장'], 'price_adjustment' => 0],
        ]]);
        $plain = $this->line($order, '접시', 1000, 'a@example.test');
        $plain->update(['option_name' => ['ko' => '파랑'], 'additional_options_snapshot' => null]);

        $summary = app(EcommerceNotificationDataListener::class)->extractData(
            ['notifiable' => null, 'notifiables' => null, 'data' => [], 'context' => []],
            'new_order_seller',
            [$order->fresh(), 'a@example.test', [$line->id, $plain->id]],
        )['data']['items_summary'];

        [$first, $second] = explode("\n", $summary);
        $this->assertStringStartsWith('머그컵 / 흰색 (각인: HAPPY DAY 둘째 줄, 선물 포장) × 2 — ', $first);
        $this->assertStringStartsWith('접시 / 파랑 × 2 — ', $second);
    }

    /**
     * 새 주문 훅이 나면 판매자마다 메일이 한 통씩 자기 상품만 담겨 나간다. 템플릿을 끄거나 주소가 없으면 나가지 않는다.
     *
     * @scenario case=mail
     *
     * @effects one_mail_per_seller_with_own_items, disabled_template_sends_nothing
     *
     * @return void 반환값 없음
     */
    public function test_one_mail_per_seller_is_delivered(): void
    {
        $definition = $this->syncSellerDefinition();
        $order = Order::factory()->create(['total_amount' => 98765432]);
        OrderAddress::factory()->forOrder($order)->create(['recipient_name' => '받는이', 'delivery_memo' => 'door']);
        $this->line($order, '사과 상자', 1000, 'a@example.test');
        $this->line($order, '배 상자', 3000, 'b@example.test');

        HookManager::doAction('sirsoft-ecommerce.order.after_admin_notify', $order->fresh());
        $mails = collect($this->sentMails())->sortBy('to')->values();
        $this->assertSame(['a@example.test', 'b@example.test'], $mails->pluck('to')->all());
        $this->assertStringContainsString($order->order_number, $mails[0]['subject']);
        foreach (['사과 상자', '2,000', '받는이', __('sirsoft-ecommerce::enums.delivery_memo_preset.door')] as $shown) {
            $this->assertStringContainsString($shown, $mails[0]['html']);
        }
        foreach (['배 상자', '98,765,432', 'b@example.test'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $mails[0]['html']);
        }

        $none = Order::factory()->create();
        $this->line($none, '주인 없는 상품', 1000, null);
        HookManager::doAction('sirsoft-ecommerce.order.after_admin_notify', $none->fresh());
        $this->assertCount(2, $this->sentMails());

        $definition->templates()->update(['is_active' => false]);
        app(NotificationDefinitionService::class)->invalidateAllCache();
        HookManager::doAction('sirsoft-ecommerce.order.after_admin_notify', $order->fresh());
        $this->assertCount(2, $this->sentMails());
    }

    /**
     * 판매자 메일은 주문한 고객의 화면 언어가 아니라 사이트 기본 언어로 나간다. 보낸 뒤 요청 언어는 그대로다.
     *
     * @scenario case=mail
     *
     * @effects seller_mail_uses_site_default_locale
     *
     * @return void 반환값 없음
     */
    public function test_seller_mail_uses_site_default_locale_not_buyer_locale(): void
    {
        $this->syncSellerDefinition();
        config(['app.site_locale' => 'ko']);
        $order = Order::factory()->create();
        OrderAddress::factory()->forOrder($order)->create();
        $line = $this->line($order, '사과 상자', 1000, 'a@example.test');
        $line->update(['product_name' => ['ko' => '사과 상자', 'en' => 'Apple box']]);

        app()->setLocale('en');
        HookManager::doAction('sirsoft-ecommerce.order.after_admin_notify', $order->fresh());

        $mail = collect($this->sentMails())->firstWhere('to', 'a@example.test');
        $this->assertNotNull($mail);
        $this->assertStringContainsString('주문이 접수되었습니다', $mail['subject']);
        $this->assertStringContainsString('사과 상자', $mail['html']);
        $this->assertStringNotContainsString('Apple box', $mail['html']);
        $this->assertSame('en', app()->getLocale(), '알림을 만든 뒤 요청 언어를 되돌려야 한다');
    }

    /**
     * 판매자 알림 정의를 넣고, 새 주문 훅에서 메일 전송까지의 구독을 실제처럼 잇습니다.
     *
     * @return NotificationDefinition 판매자 알림 정의
     */
    private function syncSellerDefinition(): NotificationDefinition
    {
        $data = collect((new Module)->getNotificationDefinitions())->firstWhere('type', 'new_order_seller')
            + ['extension_type' => 'module', 'extension_identifier' => 'sirsoft-ecommerce'];
        $helper = app(NotificationSyncHelper::class);
        $definition = $helper->syncDefinition($data);
        foreach ($data['templates'] as $template) {
            $helper->syncTemplate($definition->id, $template);
        }
        app(NotificationDefinitionService::class)->invalidateAllCache();
        HookListenerRegistrar::register(EcommerceNotificationDataListener::class, 'sirsoft-ecommerce');
        HookListenerRegistrar::register(NotifySellersOnNewOrderListener::class, 'sirsoft-ecommerce');
        app(NotificationHookListener::class)->registerDynamicHooks();
        $this->useArrayMailer();

        return $definition;
    }
}
