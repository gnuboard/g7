<?php

namespace App\Upgrades;

use App\Extension\AbstractUpgradeStep;

/**
 * 코어 7.2.2 업그레이드 스텝
 *
 * 모든 비즈니스 로직은 본 클래스 파일이 아닌 `upgrades/data/7.2.2/` 안에 격리된다:
 *
 *   - migrations/
 *       01_ClearSeoPageCacheAfterTranslationPass.php
 *         봇용 페이지 캐시를 1회 전량 무효화한다. 7.2.2 봇 렌더러는 컴포넌트에 넘긴 값의 번역 토큰(`$t:키`)을
 *         자리와 관계없이 번역하는데, 7.2.1 렌더러가 여러 자리에서 키 글자 그대로 저장한 결과물이 캐시 수명
 *         동안 계속 서빙되는 것을 막는다.
 *
 * 본 클래스는 `AbstractUpgradeStep` 의 default `run()` 에 위임 — 별도 override 없음.
 *
 * @upgrade-path 7.2.1 → 7.2.2
 *
 * 의존성 제약: 본 스텝은 변환을 `data/7.2.2/migrations/` 의 버전 namespace 클래스에 위임한다. 미래 버전에서
 * *그 디렉토리는 동결* (수정 금지) 되어 "각 스텝별 동작 100% 동일 보장" invariant 가 성립.
 *
 * 상세: docs/extension/upgrade-step-guide.md §13 "버전별 데이터 스냅샷"
 */
class Upgrade_7_2_2 extends AbstractUpgradeStep
{
    // 모든 로직 위임 — data/7.2.2/ 가 SSoT.
}
