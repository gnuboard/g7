<?php

namespace App\Analytics;

use App\Extension\HookManager;

/**
 * 확장 필터 격리 — 리스너 하나가 던지면 그 리스너의 기여만 빼고 이어 갑니다.
 *
 * 판정표·등록부·제외 규칙·분류 값 필터는 수집 요청 안에서 동기로 돕니다. 여기서 난 예외가 밖으로 나가면
 * 수집 경로의 catch 가 데이터베이스 오류로 분류하고 방문까지 버립니다. 호출 전체를 감싸 대체값으로 넘어가도
 * 같은 훅을 구독한 **다른 확장의 기여까지** 함께 버려집니다(공개 #170). 그래서 리스너 단위로 격리합니다 —
 * 던진 리스너는 건너뛰고, 다음 리스너는 그 직전까지의 값을 받습니다. 리스너가 모두 던지면 코어 기본값입니다.
 *
 * 실패는 수집 경로가 요청 단위 실패 목록(`listener_exception`)으로 옮길 수 있게 「훅 · 확장 식별자(리스너):
 * 예외 문구」 줄로 모아 둡니다({@see self::takeFailures()}). 애플리케이션 로그 경고는 HookManager 가 (훅·출처·
 * 리스너·예외 종류) 단위로 프로세스에 한 번 남깁니다.
 */
final class ExtensionFilter
{
    /**
     * 꺼내 가기 전까지 모아 두는 실패 최대 건수
     */
    private const MAX_PENDING = 20;

    /**
     * 아직 수집 경로가 가져가지 않은 필터 실패
     *
     * @var array<int, array{hook: string, message: string}>
     */
    private static array $failures = [];

    /**
     * 필터를 리스너 단위로 격리해 적용합니다.
     *
     * @param  string  $hook  필터 이름
     * @param  mixed  $value  코어 기본값
     * @param  mixed  ...$args  추가 인자
     * @return mixed 필터 결과 (던진 리스너의 기여만 빠진 값, 모두 던지면 코어 기본값)
     */
    public static function apply(string $hook, mixed $value, mixed ...$args): mixed
    {
        $failures = [];
        $result = HookManager::applyFiltersIsolated($hook, $value, $args, $failures);

        foreach ($failures as $failure) {
            // 수집 밖(집계·리포트)에서 난 실패는 아무도 꺼내 가지 않으므로 쌓이지 않게 자른다.
            if (count(self::$failures) >= self::MAX_PENDING) {
                break;
            }

            self::$failures[] = ['hook' => $hook, 'message' => $failure['label'].': '.$failure['message']];
        }

        return $result;
    }

    /**
     * 모인 필터 실패를 꺼내고 비웁니다.
     *
     * `message` 는 「훅 · 누구(리스너): 예외 문구」 한 줄이다 — 실패 원장에 그대로 남긴다.
     *
     * @return array<int, array{hook: string, message: string}> 필터 실패 목록
     */
    public static function takeFailures(): array
    {
        $failures = self::$failures;
        self::$failures = [];

        return $failures;
    }
}
