<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayKginicis\Upgrades;

use App\Extension\AbstractUpgradeStep;

/**
 * v1.4.0 업그레이드 스텝
 *
 * 「INIpay PRO 결제창 사용」 설정을 새로 둔다. 신규 설치의 기본값은 켜짐이지만, 1.4.0 으로 올리는 기존 상점은
 * 지금까지 쓰던 결제창(PC 표준결제창·모바일 결제창)을 그대로 쓰도록 꺼짐으로 기록한다 — 업데이트만으로 결제창이 바뀌지 않는다.
 *
 * 모든 비즈니스 로직은 data/1.4.0/migrations/ 로 격리(AbstractUpgradeStep 규약).
 *
 * @upgrade-path B
 */
class Upgrade_1_4_0 extends AbstractUpgradeStep {}
