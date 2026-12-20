<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNhnkcp\Support;

use App\Contracts\Extension\CacheInterface;

/**
 * 개인결제(PP 채번) 모바일 가상계좌 세션 nonce 저장소.
 *
 * KCP 모바일(SmartPhone Pay) 가상계좌는 계좌번호를 브라우저 평문 POST 로만 돌려준다. 주문은 결제 meta 에 nonce 를
 * 남기지만 개인결제에는 그 자리가 없어, 승인키 발급 때 만든 1회용 nonce 를 결제번호 키로 확장 캐시에 둔다.
 * 콜백이 `param_opt_2` 로 되돌려준 값과 timing-safe 로 대조하고, 맞으면 지운다(재사용 불가).
 */
class PersonalMobileVbankState
{
    /**
     * nonce 유효 시간(초) — 승인키 발급 → 결제창 → 발급 콜백까지.
     */
    private const TTL_SECONDS = 10800;

    /**
     * @param  CacheInterface  $cache  확장 캐시 (코어 캐시 드라이버 래퍼)
     */
    public function __construct(
        private readonly CacheInterface $cache,
    ) {}

    /**
     * 결제번호 단위 nonce 를 발급해 저장합니다.
     *
     * @param  string  $paymentNumber  개인결제 번호
     * @param  bool  $escrow  서버가 결제창에 에스크로를 실었는지
     * @param  string  $siteCd  서버가 결제창에 실은 site_cd
     * @return string|null 발급된 nonce, 저장 실패 시 null
     */
    public function issue(string $paymentNumber, bool $escrow = false, string $siteCd = ''): ?string
    {
        $nonce = bin2hex(random_bytes(16));

        $stored = $this->cache->put($this->key($paymentNumber), [
            'nonce' => $nonce,
            'escrow' => $escrow,
            'site_cd' => $siteCd,
        ], self::TTL_SECONDS);

        return $stored ? $nonce : null;
    }

    /**
     * 되돌아온 값이 저장된 nonce 와 같은지 확인하고, 같으면 지웁니다.
     *
     * @param  string  $paymentNumber  개인결제 번호
     * @param  string|null  $echoedState  콜백이 되돌려준 param_opt_2
     * @return bool 일치 여부
     */
    public function consume(string $paymentNumber, ?string $echoedState): bool
    {
        if (! is_string($echoedState) || $echoedState === '') {
            return false;
        }

        $state = $this->cache->get($this->key($paymentNumber));
        $stored = is_array($state) ? ($state['nonce'] ?? null) : null;

        if (! is_string($stored) || $stored === '' || ! hash_equals($stored, $echoedState)) {
            return false;
        }

        $this->cache->forget($this->key($paymentNumber));

        return true;
    }

    /**
     * 캐시 키
     *
     * @param  string  $paymentNumber  개인결제 번호
     * @return string 캐시 키
     */
    private function key(string $paymentNumber): string
    {
        return 'pp_mobile_vbank_state:'.$paymentNumber;
    }
}
