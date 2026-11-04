<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNhnkcp\Upgrades;

use App\Extension\AbstractUpgradeStep;

/**
 * v1.2.2 업그레이드 스텝
 *
 * 1.2.2 부터 KCP 서버 통신 방식(`api_mode`)을 고를 수 있고 신규 설치의 기본값은 REST 다. 기존 설치는
 * REST 에 필요한 서비스 인증서·개인키가 아직 없으므로, 업데이트만으로 통신 방식이 바뀌어 결제가 멈추지
 * 않도록 기존 방식(`legacy`)을 명시해 둔다. 운영자가 인증 자료를 등록한 뒤 설정 화면에서 REST 로 바꾼다.
 *
 * 모든 비즈니스 로직은 data/1.2.2/migrations/ 로 격리(AbstractUpgradeStep 규약).
 */
class Upgrade_1_2_2 extends AbstractUpgradeStep {}
