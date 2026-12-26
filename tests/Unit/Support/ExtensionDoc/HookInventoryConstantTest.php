<?php

namespace Tests\Unit\Support\ExtensionDoc;

use App\Support\ExtensionDoc\HookInventory;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 확장 문서 생성기의 발행 훅 표가 같은 파일의 문자열 상수로 이름을 넘기는 발행 호출도 싣는지 고정합니다.
 *
 * `HookManager::doAction(self::HOOK, …)` 처럼 훅 이름을 클래스 상수로 두는 서비스가 있다. 리터럴만 찾으면
 * 그 훅이 「동적 호출」로만 세어져 자동 생성 발행 훅 표에서 빠진다(쇼핑몰 판매자 주문 알림 훅).
 */
class HookInventoryConstantTest extends TestCase
{
    /** @var string 임시 확장 루트 */
    private string $root;

    /**
     * 테스트마다 비어 있는 임시 확장 루트를 만듭니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->root = storage_path('framework/testing/hook-inventory-'.bin2hex(random_bytes(4)));
        File::ensureDirectoryExists($this->root.'/src');
    }

    /**
     * 임시 확장 루트를 지웁니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    /**
     * 같은 파일의 문자열 상수로 넘긴 훅은 이름이 풀려 표에 실리고, 풀 수 없는 상수·변수는 동적 호출로 남는다.
     *
     * @scenario name_source=same_file_constant
     *
     * @effects same_file_constant_hook_names_are_listed, unresolvable_names_stay_dynamic
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function self_constant_hook_names_are_resolved(): void
    {
        File::put($this->root.'/src/Notifier.php', <<<'PHP'
<?php
class Notifier
{
    public const HOOK = 'vendor-ext.order.after_seller_notify';
    private const FILTER = 'vendor-ext.order.filter_seller';

    public function run($order, $name): void
    {
        HookManager::doAction(self::HOOK, $order);
        $x = HookManager::applyFilters(static::FILTER, [], $order);
        HookManager::doAction('vendor-ext.order.literal', $order);
        HookManager::doAction(OtherClass::HOOK, $order);
        HookManager::doAction(self::MISSING, $order);
        HookManager::doAction($name, $order);
    }
}
PHP);

        $result = (new HookInventory)->collect(['path' => $this->root, 'entryFile' => null]);
        $names = array_column($result['published'], 'type', 'name');

        $this->assertSame([
            'vendor-ext.order.after_seller_notify' => 'action',
            'vendor-ext.order.filter_seller' => 'filter',
            'vendor-ext.order.literal' => 'action',
        ], $names);
        $this->assertSame(6, $result['publishedSites']);
        $this->assertSame(3, $result['publishedDynamic'], '다른 클래스의 상수·없는 상수·변수는 동적 호출로 센다');

        $site = collect($result['published'])->firstWhere('name', 'vendor-ext.order.after_seller_notify')['sites'][0];
        $this->assertSame(['file' => 'src/Notifier.php', 'line' => 9], $site);
    }
}
