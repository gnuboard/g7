<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Listeners;

use App\Extension\HookManager;
use Modules\Sirsoft\Ecommerce\Listeners\ProvideNecessaryStorageKeysListener;
use Tests\PureTestCase;

/**
 * 개인정보 동의 플러그인에 필수 저장 키를 제공하는 리스너 검증
 *
 * 동의 플러그인은 동의 전에는 허용목록 밖의 저장 키를 부팅마다 지우고, 어떤 확장이 있는지 모른다.
 * 이 확장이 자기 키를 그 플러그인의 필터 훅에 덧붙이지 않으면 장바구니 키·비회원 주문 조회 토큰이 지워지면 비회원 장바구니가 비고 결제 실패 보고가 소유 확인에서 거절된다 — 오류도 로그도 남지 않는다.
 * 반대로 키 이름이 실제 저장 코드와 어긋나면 제공해도 아무것도 지켜지지 않으므로 원문과 대조한다.
 *
 * @scenario scope=localStorage, consent_plugin=installed
 *
 * 효과 요약(마커 아님 — 평문): 필터 훅 구독, 다른 키를 지우지 않고 덧붙이기, 저장 코드와 키 이름 일치,
 *   동의 플러그인 클래스 미참조. 각 효과는 그 효과를 재는 메서드 docblock 에 마킹한다.
 */
class ProvideNecessaryStorageKeysListenerTest extends PureTestCase
{
    /** @var string 동의 플러그인이 소유한 계약 훅 */
    private const HOOK = 'sirsoft-gdpr.necessary_storage.filter_provided_keys';

    /** @var array<string, array<int, string>> 이 확장이 제공해야 하는 키 */
    private const EXPECTED = [
        'localStorage' => [
            'g7_cart_key',
            'g7_order_*',
            'g7_preferred_currency',
            'g7_preferred_shipping_country',
        ],
        'sessionStorage' => [
            'g7_guest_order_token',
            'g7_guest_order_number',
            'g7_guest_order_expires_at',
        ],
        'cookie' => [
            'g7_pp_return',
        ],
    ];

    /** @var array<string, string> 키 => 그 키를 실제로 저장하는 소스 (이 확장 루트 기준) */
    private const WRITERS = [
        'g7_cart_key' => '../../../templates/_bundled/sirsoft-basic/src/handlers/storageHandlers.ts',
        // 관리자 주문 목록 표시 열 — `g7_order_visible_columns_{관리자 uuid}` 로 저장한다(앞부분 매칭, 1.3.2)
        'g7_order_*' => 'resources/js/handlers/orderHandlers.ts',
        // 헤더의 통화·배송 국가 선택기가 고른 값을 저장한다
        'g7_preferred_currency' => 'resources/extensions/header-currency-selector-user.g7.html',
        'g7_preferred_shipping_country' => 'resources/extensions/header-currency-selector-user.g7.html',
        'g7_guest_order_token' => '../../../templates/_bundled/sirsoft-basic/src/handlers/storageHandlers.ts',
        'g7_guest_order_number' => '../../../templates/_bundled/sirsoft-basic/src/handlers/storageHandlers.ts',
        'g7_guest_order_expires_at' => '../../../templates/_bundled/sirsoft-basic/src/handlers/storageHandlers.ts',
        // 개인결제 복귀 표 — 결제 시작 응답이 심는 HttpOnly 쿠키
        'g7_pp_return' => 'src/Support/PersonalPaymentReturnTicket.php',
    ];

    /**
     * 훅을 filter 로 구독합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario scope=localStorage, consent_plugin=installed
     *
     * @effects provider_subscribes_to_consent_plugin_filter_hook
     */
    public function test_subscribes_to_the_consent_plugin_filter_hook(): void
    {
        $hooks = ProvideNecessaryStorageKeysListener::getSubscribedHooks();

        $this->assertArrayHasKey(self::HOOK, $hooks);
        $this->assertSame('filter', $hooks[self::HOOK]['type']);
        $this->assertSame('provide', $hooks[self::HOOK]['method']);
    }

    /**
     * 자기 키를 덧붙이되 앞선 리스너가 모은 키는 그대로 두고 중복은 만들지 않습니다.
     *
     * @return void 반환값 없음
     *
     * @scenario scope=localStorage, consent_plugin=installed
     *
     * @effects provider_appends_own_keys_without_dropping_others
     */
    public function test_appends_own_keys_without_dropping_others(): void
    {
        $firstKey = self::EXPECTED['localStorage'][0];
        $input = [
            'localStorage' => ['other_ext_key'],
            'sessionStorage' => ['other_ext.pending'],
            'cookie' => ['other_cookie'],
        ];
        $input['localStorage'][] = $firstKey;

        $result = (new ProvideNecessaryStorageKeysListener)->provide($input);

        foreach (self::EXPECTED as $scope => $keys) {
            foreach ($keys as $key) {
                $this->assertContains($key, $result[$scope]);
            }
        }
        $this->assertContains('other_ext_key', $result['localStorage']);
        $this->assertContains('other_ext.pending', $result['sessionStorage']);
        $this->assertContains('other_cookie', $result['cookie']);
        $this->assertSame(1, count(array_keys($result['localStorage'], $firstKey, true)));
    }

    /**
     * 배열이 아닌 값을 받아도 자기 키만 담은 배열을 돌려줍니다.
     *
     * @return void 반환값 없음
     *
     * @scenario scope=localStorage, consent_plugin=installed
     *
     * @effects provider_appends_own_keys_without_dropping_others
     */
    public function test_tolerates_non_array_input(): void
    {
        $result = (new ProvideNecessaryStorageKeysListener)->provide(null);

        foreach (self::EXPECTED as $scope => $keys) {
            $this->assertSame($keys, $result[$scope]);
        }
    }

    /**
     * 리스너를 훅 체인에 걸면 키가 체인 결과에 실립니다.
     *
     * @return void 반환값 없음
     *
     * @scenario scope=sessionStorage, consent_plugin=installed
     *
     * @effects provider_appends_own_keys_without_dropping_others
     */
    public function test_keys_arrive_through_the_hook_chain(): void
    {
        $callback = [new ProvideNecessaryStorageKeysListener, 'provide'];
        HookManager::addFilter(self::HOOK, $callback);

        try {
            $result = HookManager::applyFilters(self::HOOK, ['localStorage' => [], 'sessionStorage' => [], 'cookie' => []]);
        } finally {
            HookManager::removeFilter(self::HOOK, $callback);
        }

        foreach (self::EXPECTED as $scope => $keys) {
            foreach ($keys as $key) {
                $this->assertContains($key, $result[$scope]);
            }
        }
    }

    /**
     * 제공 키가 그 키를 실제로 저장하는 코드의 문자열과 같습니다 (어긋나면 제공해도 지켜지지 않는다).
     *
     * @return void 반환값 없음
     *
     * @scenario scope=localStorage, consent_plugin=installed
     *
     * @effects provider_keys_match_the_storage_writing_code
     */
    public function test_keys_match_the_storage_writing_code(): void
    {
        $root = dirname(__DIR__, 3);
        $provided = array_values(array_unique(array_merge(...array_values(self::EXPECTED))));

        $this->assertSame(array_keys(self::WRITERS), $provided);

        foreach (self::WRITERS as $key => $relative) {
            $source = file_get_contents($root.'/'.$relative);
            $this->assertIsString($source, $relative.' 를 읽지 못했습니다.');
            // 끝 `*` 는 앞부분 매칭 — 저장 코드는 그 접두로 시작하는 문자열을 쓴다
            $pattern = str_ends_with($key, '*')
                ? '/[\'"`]'.preg_quote(rtrim($key, '*'), '/').'/'
                : '/[\'"]'.preg_quote($key, '/').'[\'"]/';
            $this->assertMatchesRegularExpression(
                $pattern,
                $source,
                "{$key} 가 {$relative} 의 저장 키 문자열과 어긋납니다."
            );
        }
    }

    /**
     * 리스너가 동의 플러그인의 클래스를 참조하지 않습니다 (미설치여도 이 확장이 선다).
     *
     * @return void 반환값 없음
     *
     * @scenario scope=localStorage, consent_plugin=absent
     *
     * @effects provider_does_not_reference_consent_plugin_classes
     */
    public function test_does_not_reference_consent_plugin_classes(): void
    {
        $source = file_get_contents(dirname(__DIR__, 3).'/src/Listeners/ProvideNecessaryStorageKeysListener.php');

        $this->assertStringNotContainsString('Plugins\\Sirsoft\\Gdpr', $source);
        $this->assertStringNotContainsString('class_exists', $source);
    }
}
