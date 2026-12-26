<?php

namespace App\Upgrades;

use App\Extension\AbstractUpgradeStep;

/**
 * 코어 7.2.3 업그레이드 스텝
 *
 * 모든 비즈니스 로직은 본 클래스 파일이 아닌 `upgrades/data/7.2.3/` 안에 격리된다:
 *
 *   - migrations/
 *       01_ClearSeoPageCacheAfterExpressionParity.php
 *         봇용 페이지 캐시를 1회 전량 무효화한다. 7.2.3 봇 렌더러는 레이아웃 식을 브라우저와 같은 결과로 계산하는데
 *         (괄호·대괄호 뒤 접근, 형 변환, 백틱 문자열, 화면 초기값의 형, 참거짓, 메서드), 7.2.2 렌더러가 빈 값·빠진 묶음·
 *         비워진 본문으로 저장한 결과물이 캐시 수명 동안 계속 서빙되는 것을 막는다(공개 #168).
 *       02_PruneStaleBundledFiles.php
 *         7.2.3 에서 지운 번들 파일이 남아 있으면 지운다. 출하 목록이 없거나 다른 판의 것인 사이트(다시 설치한 사이트 등)에서는
 *         업데이트의 목록 대조가 빗나가 옛 화면 파일이 남는다. 고친 파일은 남긴다.
 *   - stale_bundled_files.snapshot.json — 위 스텝이 읽는 동결 목록(경로 → 본문 해시)
 *
 * 본 클래스는 `AbstractUpgradeStep` 의 default `run()` 에 위임 — 별도 override 없음.
 *
 * @upgrade-path 7.2.2 → 7.2.3
 *
 * 의존성 제약: 본 스텝은 변환을 `data/7.2.3/migrations/` 의 버전 namespace 클래스에 위임한다. 미래 버전에서
 * *그 디렉토리는 동결* (수정 금지) 되어 "각 스텝별 동작 100% 동일 보장" invariant 가 성립.
 *
 * 상세: docs/extension/upgrade-step-guide.md §13 "버전별 데이터 스냅샷"
 */
class Upgrade_7_2_3 extends AbstractUpgradeStep
{
    // 모든 로직 위임 — data/7.2.3/ 가 SSoT.
}
