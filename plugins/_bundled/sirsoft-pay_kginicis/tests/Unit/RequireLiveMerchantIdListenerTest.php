<?php

namespace Plugins\Sirsoft\PayKginicis\Tests\Unit;

use App\Services\PluginSettingsService;
use Illuminate\Validation\ValidationException;
use Plugins\Sirsoft\PayKginicis\Listeners\RequireLiveMerchantIdListener;
use Plugins\Sirsoft\PayKginicis\Tests\PluginTestCase;

/**
 * 실사용 모드로 저장할 때 라이브 상점 식별값을 요구하는지 확인합니다.
 */
class RequireLiveMerchantIdListenerTest extends PluginTestCase
{
    /**
     * 실사용인데 비었으면 그 칸 이름으로 거절하고, 테스트 모드·채운 값·다른 플러그인 저장은 막지 않는다.
     *
     * @scenario case=live_mode
     *
     * @effects live_mode_requires_merchant_id
     *
     * @return void 반환값 없음
     */
    public function test_live_mode_requires_the_live_merchant_id(): void
    {
        $this->assertSame(['live_mid'], $this->errorsFor(['is_test_mode' => false, 'live_mid' => ' ']));
        $this->assertSame([], $this->errorsFor(['is_test_mode' => true, 'live_mid' => '']));
        $this->assertSame([], $this->errorsFor(['is_test_mode' => false, 'live_mid' => 'shop-1']));
        $this->assertSame([], $this->errorsFor(['is_test_mode' => false, 'live_mid' => ''], [], 'sirsoft-other'));

        // 일본 결제만 쓰는 상점은 일본 상점 ID 검사(ValidateCbtSettingsListener)가 맡는다
        $this->assertSame([], $this->errorsFor(['is_test_mode' => false, 'live_mid' => '', 'japan_enabled' => true]));
    }

    /**
     * 요청에 없는 칸은 저장된 값으로 본다 (다른 칸만 보내는 저장).
     *
     * @scenario case=saved_fallback
     *
     * @effects missing_keys_use_saved_settings
     *
     * @return void 반환값 없음
     */
    public function test_missing_keys_fall_back_to_saved_settings(): void
    {
        $this->assertSame([], $this->errorsFor(['use_escrow' => false], ['is_test_mode' => false, 'live_mid' => 'shop-1']));
        $this->assertSame(['live_mid'], $this->errorsFor(['is_test_mode' => false], ['is_test_mode' => true, 'live_mid' => '']));
    }

    /**
     * 리스너가 플러그인에 등록돼 있고 저장 전에 동기로 돈다.
     *
     * @scenario case=registration
     *
     * @effects merchant_id_check_runs_before_save
     *
     * @return void 반환값 없음
     */
    public function test_listener_is_registered_and_runs_synchronously(): void
    {
        $this->assertStringContainsString('Listeners\RequireLiveMerchantIdListener::class', (string) file_get_contents(dirname(__DIR__, 2).'/plugin.php'));
        $this->assertTrue(RequireLiveMerchantIdListener::getSubscribedHooks()['core.plugin_settings.before_save']['sync']);
    }

    /**
     * 저장 검사를 돌려 오류가 난 칸 이름을 돌려줍니다.
     *
     * @param  array<string, mixed>  $input  이번 요청 값
     * @param  array<string, mixed>  $saved  저장된 설정
     * @param  string  $identifier  저장 대상 플러그인
     * @return array<int, string> 오류 칸 이름
     */
    private function errorsFor(array $input, array $saved = [], string $identifier = 'sirsoft-pay_kginicis'): array
    {
        $this->mock(PluginSettingsService::class)->shouldReceive('get')->andReturn($saved);

        try {
            (new RequireLiveMerchantIdListener)->validateBeforeSave($identifier, $input);
        } catch (ValidationException $e) {
            return array_keys($e->errors());
        }

        return [];
    }
}
