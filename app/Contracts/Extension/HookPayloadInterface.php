<?php

namespace App\Contracts\Extension;

/**
 * 훅 인자로 쓰는 공개 DTO 의 큐 직렬화 계약.
 *
 * 큐 리스너는 별도 프로세스라 훅 인자를 `HookArgumentSerializer` 로 실어 보낸다. 모델·컬렉션·enum·날짜 말고 일반 객체는
 * 실을 수 없어 큐 리스너가 `null` 을 받았다. 훅 인자로 쓰는 공개 DTO 가 이 인터페이스를 구현하면 직렬화기가
 * `['__hook_payload__' => 클래스, 'data' => toHookPayload()]` 로 싣고, 워커에서 `fromHookPayload()` 로 되살린다.
 *
 * - `toHookPayload()` 의 값은 다시 직렬화기를 지난다 — 안의 모델·enum·날짜·이 인터페이스를 구현한 DTO 도 그대로 실린다.
 * - 되살릴 때는 클래스가 있고 이 인터페이스를 구현한 경우에만 `fromHookPayload()` 를 부른다(임의 클래스는 만들지 않는다).
 * - 비밀값(토큰·소유 증명 해시 등)은 싣지 않는다 — 큐 작업 표(`jobs`·`failed_jobs`)에 사본이 남는다.
 *
 * @since 7.2.2
 */
interface HookPayloadInterface
{
    /**
     * 큐로 실을 값을 돌려줍니다.
     *
     * @return array<string, mixed> 되살리는 데 필요한 값 (비밀값 제외)
     */
    public function toHookPayload(): array;

    /**
     * 실린 값으로 객체를 되살립니다.
     *
     * @param  array<string, mixed>  $data  `toHookPayload()` 가 돌려준 값 (직렬화기가 복원한 뒤)
     * @return static 되살린 객체
     */
    public static function fromHookPayload(array $data): static;
}
