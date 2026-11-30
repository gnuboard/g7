<?php

namespace Plugins\Sirsoft\Marketing\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use App\Models\User;
use Plugins\Sirsoft\Marketing\Services\UnsubscribeService;

/**
 * 광고 메일 수신거부 주소 발급 리스너.
 *
 * 코어가 광고성 메일(알림 data 의 `_marketing` 이 true)을 회원에게 보낼 때 필터
 * `core.mail.filter_unsubscribe_url(?array $urls, User $user, string $type, array $data)` 로 수신거부 주소를 묻는다.
 * 이 리스너가 `{header, page}` 를 돌려주면 코어가 메일 헤더(`List-Unsubscribe`, `List-Unsubscribe-Post`)와
 * 본문 수신거부 안내를 붙인다. 이메일 수신 채널이 꺼져 있으면 답하지 않는다(앞선 값 그대로).
 *
 * @since 1.1.6
 */
class UnsubscribeUrlListener implements HookListenerInterface
{
    /**
     * @param  UnsubscribeService  $service  수신거부 서비스
     */
    public function __construct(
        private UnsubscribeService $service,
    ) {}

    /**
     * 구독할 훅 목록 반환
     *
     * @return array<string, array{method: string, priority: int, type: string, sync: bool}> 훅 매핑
     */
    public static function getSubscribedHooks(): array
    {
        return [
            'core.mail.filter_unsubscribe_url' => [
                'method' => 'provideUrls',
                'priority' => 10,
                'type' => 'filter',
                'sync' => true,
            ],
        ];
    }

    /**
     * 기본 핸들러 (method 매핑 사용 — 직접 호출되지 않음)
     *
     * @param  mixed  ...$args  훅 인수
     * @return void 반환값 없음
     */
    public function handle(...$args): void {}

    /**
     * 수신 회원의 수신거부 주소 두 개를 돌려줍니다.
     *
     * @param  mixed  $urls  앞선 구독자의 답 (기본 null)
     * @param  mixed  $user  수신 회원
     * @param  mixed  $type  알림 유형
     * @param  mixed  $data  알림 데이터
     * @return array{header: string, page: string}|mixed 주소 묶음 (답할 수 없으면 앞선 답 그대로)
     */
    public function provideUrls(mixed $urls = null, mixed $user = null, mixed $type = null, mixed $data = []): mixed
    {
        if (! $user instanceof User) {
            return $urls;
        }

        return $this->service->urlsFor($user) ?? $urls;
    }
}
