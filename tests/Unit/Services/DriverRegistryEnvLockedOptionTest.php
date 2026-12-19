<?php

namespace Tests\Unit\Services;

use App\Extension\HookManager;
use App\Services\DriverRegistryService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * `.env` 로 잠긴 드라이버 선택칸이 실제 적용값을 보이게 하는 선택지 보충 (브라우저 실측 캠페인 2026-12-18 D5).
 *
 * `.env` 우선 모드에서 `MAIL_MAILER=log` 처럼 화면 선택지(코어·확장 등록 드라이버)에 없는 드라이버가 적용 중이면,
 * 잠긴 선택칸은 값 `log` 를 받아도 맞는 선택지가 없어 엉뚱한 값(첫 선택지·빈 칸)을 보였다 — 운영자는 SMTP 로 보내는 줄 안다.
 * 잠긴 카테고리의 적용값이 선택지에 없을 때만 그 값을 선택지 끝에 붙인다(이름 = 값, `env_only` 표식). 잠기지 않았거나
 * 이미 선택지에 있으면 목록은 그대로다. 잠긴 키는 저장 요청에서 걸러지므로(SaveSettingsRequest) 저장 검증 목록과는 무관하다.
 *
 * @scenario-manifest tests/scenarios/settings-env-priority.yaml
 */
class DriverRegistryEnvLockedOptionTest extends TestCase
{
    /**
     * 시험이 등록한 필터 훅을 지웁니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        HookManager::resetAll();
        parent::tearDown();
    }

    /**
     * 우선 모드를 켜고 지정 env 변수만 명시 상태로 둡니다(개발 머신 `.env` 와 무관하게).
     *
     * @param  array<int, string>  $explicitVars  명시 상태 env 변수
     * @return void 반환값 없음
     */
    private function enableWith(array $explicitVars): void
    {
        config([
            'env-priority.enabled' => true,
            'env-priority.explicit' => array_fill_keys($explicitVars, true),
        ]);
    }

    /**
     * 잠긴 메일러의 적용값(log)이 선택지에 없으면 env_only 선택지로 끝에 붙는다.
     *
     * @scenario key_state=locked_plain, surface=ui_lock
     *
     * @effects locked_select_shows_effective_value
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function locked_mailer_outside_options_is_appended_as_env_only_option(): void
    {
        $this->enableWith(['MAIL_MAILER']);
        config(['mail.default' => 'log']);

        $mail = (new DriverRegistryService)->getAllAvailableDrivers()['mail'];
        $ids = array_column($mail, 'id');

        $this->assertContains('log', $ids);
        $this->assertSame('log', end($ids), '보충 선택지는 등록 드라이버 뒤에 붙는다');
        $appended = $mail[array_search('log', $ids, true)];
        $this->assertTrue($appended['env_only'] ?? false);
        $this->assertSame('log', $appended['label']['ko'] ?? null);
        $this->assertSame(['smtp', 'mailgun', 'ses'], array_slice($ids, 0, 3));
    }

    /**
     * 잠긴 적용값이 이미 선택지에 있으면 겹쳐 붙이지 않는다.
     *
     * @scenario key_state=locked_plain, surface=ui_lock
     *
     * @effects locked_select_options_unchanged
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function locked_value_already_in_options_does_not_duplicate(): void
    {
        $this->enableWith(['MAIL_MAILER', 'CACHE_STORE']);
        config(['mail.default' => 'ses', 'cache.default' => 'redis']);

        $all = (new DriverRegistryService)->getAllAvailableDrivers();

        $this->assertSame(['smtp', 'mailgun', 'ses'], array_column($all['mail'], 'id'));
        $this->assertSame(['file', 'redis'], array_column($all['cache'], 'id'));
    }

    /**
     * 우선 모드가 꺼져 있으면 등록 드라이버만 선택지로 둔다.
     *
     * @scenario switch=off, key_state=unlocked, surface=ui_lock
     *
     * @effects locked_select_options_unchanged
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function unlocked_category_keeps_registered_options_only(): void
    {
        config(['env-priority.enabled' => false, 'mail.default' => 'log']);

        $this->assertSame(['smtp', 'mailgun', 'ses'], array_column((new DriverRegistryService)->getAllAvailableDrivers()['mail'], 'id'));
    }
}
