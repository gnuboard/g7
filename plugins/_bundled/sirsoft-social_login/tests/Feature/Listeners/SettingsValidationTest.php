<?php

namespace Plugins\Sirsoft\SocialLogin\Tests\Feature\Listeners;

use App\Extension\HookManager;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Laravel\Sanctum\Sanctum;
use Plugins\Sirsoft\SocialLogin\Tests\PluginTestCase;

/**
 * 정책 설정 저장 검증 — 코어 설정 저장 필터에 이 플러그인일 때만 규칙을 더하고, 범위·열거값 밖은 거절한다.
 *
 * @since 1.0.0
 */
class SettingsValidationTest extends PluginTestCase
{
    /**
     * 범위 안은 통과, 원본 프로필 보존 91일·모르는 정책 값·문자 불리언은 거절. 다른 플러그인 저장에는 규칙을 더하지 않는다.
     *
     * @scenario input=valid|out_of_range|bad_enum|other_plugin
     *
     * @effects valid_settings_pass, out_of_range_refused, bad_enum_refused, other_plugin_untouched
     *
     * @return void 반환값 없음
     */
    public function test_rules(): void
    {
        $rules = fn (string $identifier, array $input) => HookManager::applyFilters('core.plugin_settings.update_validation_rules', [], $identifier, $input);

        $valid = ['profile_raw_retention_days' => 14, 'email_conflict_policy' => 'verify_link', 'two_factor_enabled' => true, 'state_ttl_minutes' => 10];
        $this->assertFalse(Validator::make($valid, $rules('sirsoft-social_login', $valid))->fails());

        foreach ([
            ['profile_raw_retention_days' => 91],
            ['state_ttl_minutes' => 2],
            ['custom_provider_limit' => 11],
            ['email_conflict_policy' => 'merge_everything'],
            ['webhook_unlink_policy' => 'delete'],
            ['two_factor_enabled' => 'maybe'],
        ] as $bad) {
            $this->assertTrue(Validator::make($bad, $rules('sirsoft-social_login', $bad))->fails(), json_encode($bad));
        }

        $this->assertSame([], $rules('sirsoft-other', ['profile_raw_retention_days' => 999]));
    }

    /**
     * 보안 정책 3칸(이메일 충돌 처리, 2단계 인증, 관리자 허용)은 최고관리자만 바꾼다. 화면이 폼 전체를 다시 보내므로 값이 같으면
     * 통과하고(문자열·정수 불리언 포함), 다른 칸은 그대로 바꿀 수 있다. 로그인한 요청자가 없는 서버 콘솔은 제한하지 않는다.
     *
     * @scenario case=policy_change_refused_for_non_super
     *
     * @effects policy_change_refused_for_non_super, same_value_resubmit_passes, other_fields_editable, super_can_change_policy
     *
     * @return void 반환값 없음
     */
    public function test_policy_fields_are_super_only(): void
    {
        $this->setPluginSettings(['email_conflict_policy' => 'verify_link', 'two_factor_enabled' => true, 'allow_admin_social_login' => false]);
        $errors = function (array $input): array {
            $rules = HookManager::applyFilters('core.plugin_settings.update_validation_rules', [], 'sirsoft-social_login', $input);

            return Validator::make($input, $rules)->errors()->toArray();
        };
        $message = __('sirsoft-social_login::exceptions.admin.super_only');
        $changes = [
            ['email_conflict_policy' => 'auto_link_verified'],
            ['two_factor_enabled' => false],
            ['two_factor_enabled' => '0'],
            ['allow_admin_social_login' => true],
            ['allow_admin_social_login' => '1'],
        ];

        $this->actingAs($this->makeAdminUser(['email' => $this->uniqueEmail('policy')], ['core.plugins.update']));
        foreach ($changes as $input) {
            $this->assertSame([array_key_first($input) => [$message]], $errors($input), json_encode($input));
        }
        $this->assertSame([], $errors(['email_conflict_policy' => 'verify_link', 'two_factor_enabled' => '1', 'allow_admin_social_login' => 0, 'state_ttl_minutes' => 12]));

        $super = User::factory()->create(['email' => $this->uniqueEmail('policy-super')]);
        $super->forceFill(['is_super' => true])->save();
        $this->actingAs($super);
        foreach ($changes as $input) {
            $this->assertSame([], $errors($input), json_encode($input));
        }

        $this->app['auth']->forgetGuards();
        $this->assertSame([], $errors(['two_factor_enabled' => false]), '서버 콘솔(로그인한 요청자 없음)은 종전대로');
    }

    /**
     * 실제 저장 요청도 같다 — 일반 관리자가 정책 3칸을 바꾸면 각각 422, 같은 값 전체 재전송과 다른 칸은 200, 최고관리자는 200 이다.
     *
     * @scenario case=policy_change_refused_for_non_super
     *
     * @effects policy_save_request_status
     *
     * @return void 반환값 없음
     */
    public function test_policy_save_request_status(): void
    {
        Storage::fake('plugins');
        $current = ['email_conflict_policy' => 'verify_link', 'two_factor_enabled' => true, 'allow_admin_social_login' => false];
        $this->setPluginSettings($current);
        $url = '/api/admin/plugins/sirsoft-social_login/settings';
        $changes = [['email_conflict_policy' => 'auto_link_verified'], ['two_factor_enabled' => false], ['allow_admin_social_login' => true]];

        Sanctum::actingAs($this->makeAdminUser(['email' => $this->uniqueEmail('policy-http')], ['core.plugins.update']));
        foreach ($changes as $input) {
            $this->putJson($url, $input + $current)->assertStatus(422)->assertJsonValidationErrors([array_key_first($input)]);
        }
        $this->putJson($url, $current)->assertOk();
        $this->putJson($url, ['state_ttl_minutes' => 12] + $current)->assertOk();

        $super = $this->makeAdminUser(['email' => $this->uniqueEmail('policy-http-super')], ['core.plugins.update']);
        $super->forceFill(['is_super' => true])->save();
        Sanctum::actingAs($super);
        foreach ($changes as $input) {
            $this->putJson($url, $input + $current)->assertOk();
        }
    }
}
