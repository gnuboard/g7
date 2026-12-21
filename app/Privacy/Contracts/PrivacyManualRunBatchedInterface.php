<?php

namespace App\Privacy\Contracts;

/**
 * 한 번 실행에 상한이 있는 직권 실행 대상의 표지
 *
 * {@see PrivacyManualRunnerInterface::count()} 는 이번 실행 건수(상한 적용)만 센다. 확인 창이 「전체 N명 중 이번 M명」과
 * 남은 인원을 보이려면 전체 대상 수와 상한도 **같은 응답에서** 세어야 한다 — 페이지를 열 때 받은 다른 건수와 섞으면
 * 그 사이 대상이 바뀐 만큼 남은 인원이 틀린다(#1008 B3). 이 표지를 단 대상은 확인 창 건수 응답에 `total`·`batch_size`
 * 를 함께 싣는다. 기존 계약을 구현한 확장은 영향이 없다.
 *
 * @since 7.1.0
 */
interface PrivacyManualRunBatchedInterface
{
    /**
     * 상한을 적용하기 전 전체 대상 수를 셉니다.
     *
     * @param  bool  $skipWaiting  대기기간 생략 (지원하지 않는 대상은 무시)
     * @return int 전체 대상 수
     */
    public function total(bool $skipWaiting = false): int;

    /**
     * 한 번 실행의 처리 상한을 돌려줍니다.
     *
     * @return int 상한 (0 = 상한 없음)
     */
    public function batchSize(): int;
}
