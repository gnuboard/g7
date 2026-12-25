<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayKginicis\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use App\Services\PluginSettingsService;
use Illuminate\Validation\ValidationException;

/**
 * 실사용(운영) 모드로 저장할 때 라이브 상점 식별값(`live_mid`)이 비어 있으면 저장을 막는다.
 *
 * 비어 있으면 저장은 되지만 첫 결제에서 실패한다. 운영자가 설정 화면에서 바로 알 수 있게 저장 전에 거절한다.
 * 이번 요청에 없는 칸은 저장된 값으로 본다.
 */
class RequireLiveMerchantIdListener implements HookListenerInterface
{
    private const PLUGIN_IDENTIFIER = 'sirsoft-pay_kginicis';

    /**
     * 구독할 훅 매핑을 반환합니다.
     *
     * @return array<string, array<string, mixed>> 훅 구독 설정
     */
    public static function getSubscribedHooks(): array
    {
        return [
            'core.plugin_settings.before_save' => [
                'method' => 'validateBeforeSave',
                'priority' => 10,
                // 저장을 막는 검사 — 큐로 넘어가면 예외가 워커 안에서 죽고 저장이 그대로 진행된다
                'sync' => true,
            ],
        ];
    }

    /**
     * 기본 핸들러 (미사용).
     *
     * @param  mixed  ...$args  훅 인자
     * @return void 반환값 없음
     */
    public function handle(...$args): void {}

    /**
     * 실사용 모드에서 라이브 상점 식별값이 비었으면 422 로 거절합니다.
     *
     * @param  string  $identifier  저장 대상 플러그인 식별자
     * @param  array<string, mixed>  $settings  저장 요청 설정값
     * @return void 반환값 없음
     *
     * @throws ValidationException 실사용 모드인데 `live_mid` 가 비었을 때
     */
    public function validateBeforeSave(string $identifier, array $settings): void
    {
        if ($identifier !== self::PLUGIN_IDENTIFIER) {
            return;
        }

        $settings += app(PluginSettingsService::class)->get($identifier) ?? [];

        if (filter_var($settings['is_test_mode'] ?? true, FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        // 일본 결제(CBT)만 쓰는 상점은 일본 상점 ID 를 따로 쓴다 — 그 필수 검사는 ValidateCbtSettingsListener 가 한다
        if (filter_var($settings['japan_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        if (trim((string) ($settings['live_mid'] ?? '')) === '') {
            throw ValidationException::withMessages([
                'live_mid' => [__('sirsoft-pay_kginicis::messages.settings_validation.live_mid_required')],
            ]);
        }
    }
}
