<?php

namespace Plugins\Sirsoft\Marketing\Tests\Feature;

use App\Enums\UserStatus;
use App\Extension\HookManager;
use App\Models\User;
use App\Services\PluginSettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Plugins\Sirsoft\Marketing\Models\MarketingConsent;
use Plugins\Sirsoft\Marketing\Models\MarketingConsentHistory;
use Plugins\Sirsoft\Marketing\Repositories\MarketingConsentRepository;
use Plugins\Sirsoft\Marketing\Services\MarketingConsentService;
use Plugins\Sirsoft\Marketing\Support\UnsubscribeSignature;
use Plugins\Sirsoft\Marketing\Tests\PluginTestCase;

/**
 * 광고 메일 수신거부 공개 API (1.1.6)
 *
 * 메일 앱의 헤더 원클릭(RFC 8058)과 사용자 화면의 [수신거부] 버튼이 `POST /api/plugins/sirsoft-marketing/unsubscribe` 를 부른다.
 * 이메일 수신 채널만 철회하고(마케팅 수신 동의 전체는 그대로) 이력 출처는 `unsubscribe_link` 다. GET 은 상태를 바꾸지 않고
 * 확인 화면으로 302 한다. 실패 사유(서명, 회원 없음, 탈퇴, 형식)는 모두 같은 403 이다. 상태 갱신과 이력 적재는 한 트랜잭션이고
 * 철회 훅은 커밋 뒤에 나간다.
 */
class UnsubscribeTest extends PluginTestCase
{
    /** 수신거부 API 경로 */
    private const URL = '/api/plugins/sirsoft-marketing/unsubscribe';

    /** 시험 채널 (기본 시스템 채널 + 운영자 채널) */
    private const CHANNELS = [
        ['key' => 'email_subscription', 'label' => ['ko' => '광고성 이메일 수신', 'en' => 'Email Marketing'], 'page_slug' => '', 'enabled' => true, 'is_system' => true],
        ['key' => 'sms_subscription', 'label' => ['ko' => 'SMS 수신', 'en' => 'SMS'], 'page_slug' => '', 'enabled' => true, 'is_system' => false],
    ];

    /**
     * 철회 훅이 불린 항목 키 목록
     *
     * @var array<int, string>
     */
    private array $unsubscribedKeys = [];

    /**
     * 동의 테이블이 있으면 테스트 DB 재생성 없이 트랜잭션으로 격리합니다.
     *
     * @return void 반환값 없음
     */
    public function refreshDatabase(): void
    {
        if (! Schema::hasTable('user_marketing_consents') || ! Schema::hasTable('user_marketing_consent_histories')) {
            parent::refreshDatabase();

            return;
        }

        $this->beginDatabaseTransaction();
    }

    /**
     * 채널 설정을 고정한 동의 서비스를 컨테이너에 넣고 철회 훅 호출을 기록합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(MarketingConsentService::class, $this->makeService(new MarketingConsentRepository));

        $this->unsubscribedKeys = [];
        HookManager::addAction('sirsoft-marketing.user.unsubscribed', function ($consent, string $key): void {
            $this->unsubscribedKeys[] = $key;
        });
    }

    /**
     * 채널 설정을 고정한 동의 서비스를 만듭니다.
     *
     * @param  MarketingConsentRepository  $repository  저장소
     * @return MarketingConsentService 서비스
     */
    private function makeService(MarketingConsentRepository $repository): MarketingConsentService
    {
        $settings = $this->createMock(PluginSettingsService::class);
        $settings->method('get')->willReturnCallback(
            static fn (string $id, string $key, mixed $default = null) => $key === 'channels'
                ? json_encode(self::CHANNELS)
                : ($default ?? true)
        );

        return new MarketingConsentService($repository, $settings);
    }

    /**
     * 마케팅 동의와 이메일 수신에 동의한 회원을 만듭니다.
     *
     * @return User 회원
     */
    private function consentingMember(): User
    {
        $user = User::factory()->create();
        app(MarketingConsentService::class)->updateConsents((int) $user->id, [
            'marketing_consent' => true,
            'email_subscription' => true,
        ], 'register');
        $this->unsubscribedKeys = [];

        return $user;
    }

    /**
     * 회원의 유효한 수신거부 쿼리를 만듭니다.
     *
     * @param  User  $user  회원
     * @return array{u: string, c: string, sig: string} 쿼리
     */
    private function validQuery(User $user): array
    {
        return [
            'u' => (string) $user->uuid,
            'c' => 'email_subscription',
            'sig' => UnsubscribeSignature::sign((string) $user->uuid, 'email_subscription'),
        ];
    }

    /**
     * 회원의 한 항목 동의 상태를 읽습니다.
     *
     * @param  User  $user  회원
     * @param  string  $key  동의 항목 키
     * @return bool 동의 여부
     */
    private function consented(User $user, string $key): bool
    {
        return (bool) (MarketingConsent::where('user_id', $user->id)->where('consent_key', $key)->value('is_consented') ?? false);
    }

    /**
     * 헤더 원클릭(쿼리 + 폼 본문)으로 이메일 수신만 철회되고, 출처 unsubscribe_link 의 철회 이력 1행이 남는다.
     *
     * @scenario case=one_click_revokes_email_only
     *
     * @effects unsubscribe_revokes_email_subscription_only
     *
     * @return void 반환값 없음
     */
    public function test_one_click_post_revokes_email_subscription_only(): void
    {
        $user = $this->consentingMember();
        $before = MarketingConsentHistory::where('user_id', $user->id)->count();

        $this->post(self::URL.'?'.http_build_query($this->validQuery($user)), ['List-Unsubscribe' => 'One-Click'])
            ->assertOk()
            ->assertJsonPath('data.already', false);

        $this->assertFalse($this->consented($user, 'email_subscription'));
        $this->assertTrue($this->consented($user, 'marketing_consent'), '마케팅 수신 동의(전체)는 그대로');
        $this->assertSame($before + 1, MarketingConsentHistory::where('user_id', $user->id)->count());

        $history = MarketingConsentHistory::where('user_id', $user->id)->orderByDesc('id')->first();
        $this->assertSame('email_subscription', $history->channel_key);
        $this->assertSame('revoked', $history->action);
        $this->assertSame('unsubscribe_link', $history->source);
        $this->assertSame('unsubscribe_link', MarketingConsent::where('user_id', $user->id)->where('consent_key', 'email_subscription')->value('last_source'));
        $this->assertSame(['email_subscription'], $this->unsubscribedKeys);
    }

    /**
     * 확인 화면이 보내는 JSON 본문으로도 철회되고, 두 번째부터는 already:true 에 이력이 늘지 않는다.
     *
     * @scenario case=already_unsubscribed
     *
     * @effects unsubscribe_is_idempotent
     *
     * @return void 반환값 없음
     */
    public function test_json_body_and_repeat_returns_already(): void
    {
        $user = $this->consentingMember();
        $query = $this->validQuery($user);

        $this->postJson(self::URL, $query)->assertOk()->assertJsonPath('data.already', false);
        $count = MarketingConsentHistory::where('user_id', $user->id)->count();

        $this->postJson(self::URL, $query)->assertOk()->assertJsonPath('data.already', true);
        $this->postJson(self::URL, $query)->assertOk()->assertJsonPath('data.already', true);

        $this->assertSame($count, MarketingConsentHistory::where('user_id', $user->id)->count());
        $this->assertSame(['email_subscription'], $this->unsubscribedKeys);
    }

    /**
     * 서명 변조, 다른 회원 uuid, 탈퇴 회원, 형식 오류, 누락은 모두 같은 403 과 같은 본문이고 아무것도 바뀌지 않는다.
     *
     * @scenario case=invalid_same_forbidden
     *
     * @effects unsubscribe_invalid_responses_identical
     *
     * @return void 반환값 없음
     */
    public function test_invalid_requests_share_one_forbidden_body(): void
    {
        $user = $this->consentingMember();
        $other = User::factory()->create();
        $withdrawn = $this->consentingMember();
        $withdrawn->forceFill(['status' => UserStatus::Withdrawn->value, 'withdrawn_at' => now()])->save();

        $valid = $this->validQuery($user);
        $lastChar = substr($valid['sig'], -1);
        $tampered = [...$valid, 'sig' => substr($valid['sig'], 0, -1).($lastChar === 'a' ? 'b' : 'a')];

        $cases = [
            'tampered_signature' => $tampered,
            'other_uuid_with_signature' => [...$valid, 'u' => (string) $other->uuid],
            'unknown_uuid' => [...$valid, 'u' => '00000000-0000-4000-8000-000000000000', 'sig' => UnsubscribeSignature::sign('00000000-0000-4000-8000-000000000000', 'email_subscription')],
            'withdrawn_member' => $this->validQuery($withdrawn),
            'malformed_uuid' => [...$valid, 'u' => 'not-a-uuid'],
            'other_channel' => [...$valid, 'c' => 'sms_subscription', 'sig' => UnsubscribeSignature::sign((string) $user->uuid, 'sms_subscription')],
            'short_signature' => [...$valid, 'sig' => 'abc'],
            'missing_signature' => ['u' => $valid['u'], 'c' => $valid['c']],
            'empty' => [],
        ];

        $bodies = [];
        foreach ($cases as $name => $query) {
            $response = $this->postJson(self::URL.'?'.http_build_query($query));
            $this->assertSame(403, $response->status(), $name);
            $bodies[$name] = $response->getContent();
        }

        $this->assertCount(1, array_unique($bodies), '실패 사유마다 본문이 달라지면 회원 존재를 캐낼 수 있다');
        $this->assertStringContainsString(
            (string) json_encode(__('sirsoft-marketing::messages.unsubscribe_invalid'), JSON_UNESCAPED_UNICODE),
            (string) reset($bodies)
        );
        $this->assertTrue($this->consented($user, 'email_subscription'));
        $this->assertTrue($this->consented($withdrawn, 'email_subscription'));
        $this->assertSame([], $this->unsubscribedKeys);
    }

    /**
     * 헤더 주소를 GET 으로 열면 상태를 바꾸지 않고 같은 쿼리로 확인 화면에 302 한다.
     *
     * @scenario case=get_redirects
     *
     * @effects unsubscribe_get_redirects_without_change
     *
     * @return void 반환값 없음
     */
    public function test_get_redirects_to_confirm_screen_without_change(): void
    {
        config(['app.url' => 'https://site.example.test', 'g7_settings.core.general.user_screen_url' => '']);
        $user = $this->consentingMember();
        $query = $this->validQuery($user);
        $count = MarketingConsentHistory::where('user_id', $user->id)->count();

        $response = $this->get(self::URL.'?'.http_build_query($query));

        $response->assertStatus(302);
        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://site.example.test/unsubscribe?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $forwarded);
        $this->assertSame($query, $forwarded);

        $this->assertTrue($this->consented($user, 'email_subscription'));
        $this->assertSame($count, MarketingConsentHistory::where('user_id', $user->id)->count());
        $this->assertSame([], $this->unsubscribedKeys);
    }

    /**
     * 같은 IP 에서 1분에 30번까지는 통과하고 31번째는 429 다.
     *
     * @scenario case=throttle
     *
     * @effects unsubscribe_throttled_per_ip
     *
     * @return void 반환값 없음
     */
    public function test_thirty_first_request_is_throttled(): void
    {
        $server = ['REMOTE_ADDR' => '203.0.113.96'];

        for ($i = 1; $i <= 30; $i++) {
            $this->withServerVariables($server)->postJson(self::URL)->assertStatus(403);
        }

        $this->withServerVariables($server)->postJson(self::URL)->assertStatus(429);
    }

    /**
     * 이력 적재가 실패하면 상태 갱신도 되돌아가고 철회 훅도 나가지 않는다 (상태와 이력은 한 트랜잭션).
     *
     * @scenario case=history_failure_rolls_back
     *
     * @effects consent_update_is_transactional
     *
     * @return void 반환값 없음
     */
    public function test_history_failure_rolls_back_state(): void
    {
        $user = $this->consentingMember();

        $failing = new class extends MarketingConsentRepository
        {
            /**
             * 이력 적재 실패를 흉내 냅니다.
             *
             * @param  array<string, mixed>  $data  이력 데이터
             * @return MarketingConsentHistory 반환하지 않는다
             *
             * @throws \RuntimeException 언제나
             */
            public function createHistory(array $data): MarketingConsentHistory
            {
                throw new \RuntimeException('history write failed');
            }
        };

        $service = $this->makeService($failing);

        try {
            $service->updateConsent((int) $user->id, 'email_subscription', false, 'unsubscribe_link');
            $this->fail('이력 적재 실패가 전파되어야 한다');
        } catch (\RuntimeException $e) {
            $this->assertSame('history write failed', $e->getMessage());
        }

        $this->assertTrue($this->consented($user, 'email_subscription'), '이력 없이 철회만 남으면 안 된다');
        $this->assertSame([], $this->unsubscribedKeys, '되돌린 변경의 훅이 나가면 외부 도구가 잘못 동기화된다');
    }

    /**
     * 바깥 트랜잭션 안에서 부르면 동의와 철회 훅은 그 트랜잭션이 커밋된 뒤에 나간다.
     *
     * @scenario case=hooks_after_commit
     *
     * @effects consent_hooks_fire_after_commit
     *
     * @return void 반환값 없음
     */
    public function test_hooks_fire_after_outer_commit(): void
    {
        $user = $this->consentingMember();
        $insideTransaction = null;

        DB::transaction(function () use ($user, &$insideTransaction): void {
            app(MarketingConsentService::class)->updateConsent((int) $user->id, 'email_subscription', false, 'unsubscribe_link');
            $insideTransaction = $this->unsubscribedKeys;
        });

        $this->assertSame([], $insideTransaction, '커밋 전에는 훅이 나가지 않는다');
        $this->assertSame(['email_subscription'], $this->unsubscribedKeys, '커밋 뒤에 한 번 나간다');
    }
}
