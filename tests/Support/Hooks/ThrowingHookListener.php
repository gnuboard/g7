<?php

namespace Tests\Support\Hooks;

/**
 * 훅 리스너 격리 시험용 — 구독한 훅마다 던지는 리스너 (공개 #170).
 *
 * `HookListenerRegistrar::registerFromCache()` 로 출처(확장 식별자)를 붙여 등록하면, 실패 기록이 「어느 확장의
 * 어느 리스너」를 말하는지 잴 수 있다. 메서드는 구독 종류별로 둔다 — 필터는 값을 받고, 액션은 인자만 받는다.
 */
class ThrowingHookListener
{
    /**
     * 던지는 예외 문구
     */
    public const MESSAGE = 'vendor bug';

    /**
     * 필터 구독 — 값을 돌려주지 않고 던집니다.
     *
     * @param  mixed  $value  필터 값
     * @param  mixed  ...$args  추가 인자
     * @return mixed 돌려주지 않음
     *
     * @throws \RuntimeException 항상
     */
    public function filter(mixed $value, mixed ...$args): mixed
    {
        throw new \RuntimeException(self::MESSAGE);
    }

    /**
     * 액션 구독 — 던집니다.
     *
     * @param  mixed  ...$args  훅 인자
     * @return void 반환값 없음
     *
     * @throws \RuntimeException 항상
     */
    public function action(mixed ...$args): void
    {
        throw new \RuntimeException(self::MESSAGE);
    }

    /**
     * 액션 구독 — `Error` 계열(타입 오류)을 던집니다. `\Throwable` 전체를 잡는지 잰다.
     *
     * @param  mixed  ...$args  훅 인자
     * @return void 반환값 없음
     */
    public function typeError(mixed ...$args): void
    {
        $value = 'x';
        $value += [];
    }
}
