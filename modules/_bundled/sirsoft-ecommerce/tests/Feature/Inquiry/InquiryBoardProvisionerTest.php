<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Inquiry;

use App\Extension\HookManager;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Database\Seeders\InquiryBoardLinkSeeder;
use Modules\Sirsoft\Ecommerce\Listeners\EnsureInquiryBoardOnModuleActivateListener;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\InquiryBoardProvisioner;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 상품 문의 게시판 자동 연결
 */
class InquiryBoardProvisionerTest extends ModuleTestCase
{
    private const API = '/api/modules/sirsoft-ecommerce/admin/inquiry/ensure-board';

    /** @var array<int, array> 게시판 쪽 응답자가 받은 요청 값 */
    private array $asked = [];

    /** @var callable|null 붙인 응답자 */
    private $responder = null;

    /**
     * 게시판 모듈을 대신하는 응답자를 뗍니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        if ($this->responder !== null) {
            HookManager::removeFilter(InquiryBoardProvisioner::HOOK, $this->responder);
        }
        parent::tearDown();
    }

    /**
     * 게시판 모듈을 대신해 주소 이름으로 답합니다.
     *
     * @return void 반환값 없음
     */
    private function boardAnswers(): void
    {
        $this->responder = function ($carry, array $options = []) {
            $this->asked[] = $options;

            return $options['slug'];
        };
        HookManager::addFilter(InquiryBoardProvisioner::HOOK, $this->responder);
    }

    /**
     * 저장된 연결을 읽습니다.
     *
     * @return string|null 주소 이름
     */
    private function linked(): ?string
    {
        app()->forgetInstance(EcommerceSettingsService::class);

        return app(EcommerceSettingsService::class)->getSetting('inquiry.board_slug');
    }

    /**
     * 답하는 게시판이 없으면 아무것도 바꾸지 않고, 있으면 설정에 연결한다. 이미 연결돼 있으면 묻지 않는다.
     *
     * @scenario step=inquiry_board
     *
     * @effects inquiry_board_linked_when_empty, inquiry_board_link_not_overwritten
     *
     * @return void 반환값 없음
     */
    public function test_links_only_when_empty_and_answered(): void
    {
        $this->assertNull(app(InquiryBoardProvisioner::class)->ensure());
        $this->assertEmpty($this->linked());

        $this->boardAnswers();
        $this->assertSame('product-inquiry', app(InquiryBoardProvisioner::class)->ensure());
        $this->assertSame('product-inquiry', $this->linked());

        app(EcommerceSettingsService::class)->setSetting('inquiry.board_slug', 'my-qna');
        $this->assertSame('my-qna', app(InquiryBoardProvisioner::class)->ensure());
        $this->assertSame([['slug' => 'product-inquiry']], $this->asked);
    }

    /**
     * 게시판이나 이커머스가 켜질 때만 연결을 살핀다.
     *
     * @scenario step=inquiry_board
     *
     * @effects inquiry_board_linked_on_module_activation
     *
     * @return void 반환값 없음
     */
    public function test_activation_of_either_module_links_board(): void
    {
        $this->boardAnswers();
        $listener = new EnsureInquiryBoardOnModuleActivateListener;

        $listener->onModuleActivated('sirsoft-page', []);
        $this->assertSame([], $this->asked);

        $listener->onModuleActivated('sirsoft-board', []);
        $this->assertSame('product-inquiry', $this->linked());
        $this->assertTrue(EnsureInquiryBoardOnModuleActivateListener::getSubscribedHooks()['core.modules.after_activate']['sync']);
    }

    /**
     * 상품이 있는 상점에서 게시판·이커머스를 다시 켜도 운영자가 비운 연결을 되살리지 않는다(설치 시더와 같은 기준).
     * 관리자 단추는 상품이 있어도 연결한다.
     *
     * @scenario step=inquiry_board
     *
     * @effects reactivation_keeps_cleared_inquiry_link
     *
     * @return void 반환값 없음
     */
    public function test_reactivation_keeps_link_cleared_by_operator(): void
    {
        $this->boardAnswers();
        ProductFactory::new()->create();

        (new EnsureInquiryBoardOnModuleActivateListener)->onModuleActivated('sirsoft-board', []);
        (new EnsureInquiryBoardOnModuleActivateListener)->onModuleActivated('sirsoft-ecommerce', []);
        $this->assertEmpty($this->linked());
        $this->assertSame([], $this->asked);

        $this->assertSame('product-inquiry', app(InquiryBoardProvisioner::class)->ensure());
    }

    /**
     * 관리자 단추 — 권한이 없으면 403, 게시판이 답하지 않으면 안내와 함께 422, 성공하면 주소 이름을 돌려준다.
     *
     * @scenario step=inquiry_board
     *
     * @effects ensure_board_button_requires_settings_permission, ensure_board_button_reports_failure
     *
     * @return void 반환값 없음
     */
    public function test_button_api(): void
    {
        $this->actingAs($this->createAdminUser(['sirsoft-ecommerce.settings.read']), 'sanctum')->postJson(self::API)->assertStatus(403);

        $admin = $this->createAdminUser(['sirsoft-ecommerce.settings.read', 'sirsoft-ecommerce.settings.update']);
        $this->actingAs($admin, 'sanctum')->postJson(self::API)->assertStatus(422)->assertJsonPath('success', false);

        $this->boardAnswers();
        $this->actingAs($admin, 'sanctum')->postJson(self::API)->assertOk()->assertJsonPath('data.board_slug', 'product-inquiry');
        $this->assertSame('product-inquiry', $this->linked());
    }

    /**
     * 설치 시더는 언어팩 설치처럼 컨테이너 없이 불러도 게시판을 연결한다.
     *
     * @scenario step=inquiry_board
     *
     * @effects inquiry_board_linked_when_empty
     *
     * @return void 반환값 없음
     */
    public function test_install_seeder_links_board_without_container(): void
    {
        $this->boardAnswers();
        // 언어팩을 켜며 다시 도는 경우 — 설정 파일은 이미 있다
        app(EcommerceSettingsService::class)->setSetting('inquiry.board_slug', null);

        (new InquiryBoardLinkSeeder)->__invoke();

        $this->assertSame(InquiryBoardProvisioner::DEFAULT_SLUG, $this->linked());
    }

    /**
     * 새로 설치할 때(설정 파일이 아직 없을 때) 시더는 설정을 쓰지 않는다 — 시더가 설정 파일 생성보다 먼저 돌아, 여기서 파일을
     * 하나 만들면 코어가 나머지 설정 파일을 만들지 않는다. 연결은 모듈을 켤 때 한다.
     *
     * @scenario step=inquiry_board
     *
     * @effects install_seeder_does_not_preempt_settings_files
     *
     * @return void 반환값 없음
     */
    public function test_install_seeder_does_not_write_before_settings_exist(): void
    {
        $this->boardAnswers();
        $this->assertFalse(app(EcommerceSettingsService::class)->hasStoredSettings());

        (new InquiryBoardLinkSeeder)->__invoke();

        $this->assertFalse(app(EcommerceSettingsService::class)->hasStoredSettings());
        $this->assertSame([], $this->asked);

        (new EnsureInquiryBoardOnModuleActivateListener)->onModuleActivated('sirsoft-ecommerce', []);
        $this->assertSame(InquiryBoardProvisioner::DEFAULT_SLUG, $this->linked());
    }

    /**
     * 상품이 있는 상점에서는 시더가 다시 돌아도 운영자가 비운 연결을 되살리지 않는다.
     *
     * @scenario step=inquiry_board
     *
     * @effects install_seeder_keeps_cleared_inquiry_link
     *
     * @return void 반환값 없음
     */
    public function test_install_seeder_keeps_link_cleared_by_operator(): void
    {
        $this->boardAnswers();
        ProductFactory::new()->create();
        app(EcommerceSettingsService::class)->setSetting('inquiry.board_slug', null);

        (new InquiryBoardLinkSeeder)->__invoke();

        $this->assertEmpty($this->linked());
        $this->assertSame([], $this->asked);
    }

    /**
     * 설치 시더가 처음 만드는 설정 폴더와 파일은 부모 폴더의 소유권을 물려받는다.
     *
     * 명령줄 root 로 설치하면 그 파일을 웹 서버 계정이 쓰지 못한다. 시험 계정은 소유자를 바꿀 수 없어
     * 코어의 설정 폴더 소유권 시험과 같이 소스의 상속 호출을 잰다.
     *
     * @scenario step=inquiry_board
     *
     * @effects settings_written_by_install_seeder_inherit_ownership
     *
     * @return void 반환값 없음
     */
    public function test_settings_written_at_install_inherit_ownership(): void
    {
        $method = new \ReflectionMethod(EcommerceSettingsService::class, 'saveCategorySettings');
        $source = implode('', array_slice(file($method->getFileName()), $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));

        $this->assertMatchesRegularExpression('/makeDirectory\(\$storagePath.*?inheritOwnershipFromParent\(\$storagePath\).*?File::put\(\$path.*?inheritOwnershipFromParent\(\$path\)/s', $source);
    }
}
