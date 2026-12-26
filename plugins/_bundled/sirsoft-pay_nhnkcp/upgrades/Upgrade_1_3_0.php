<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNhnkcp\Upgrades;

use App\Extension\AbstractUpgradeStep;

/**
 * v1.3.0 업그레이드 스텝
 *
 * 1.3.0 부터 KCP 연동 방식(`api_mode`)을 고를 수 있고 신규 설치의 기본값은 REST 다. 기존 설치는
 * REST 에 필요한 서비스 인증서·개인키가 아직 없으므로, 업데이트만으로 연동 방식이 바뀌어 결제가 멈추지
 * 않도록 기존 방식(`legacy`)을 명시해 둔다. 운영자가 인증 자료를 등록한 뒤 설정 화면에서 REST 로 바꾼다.
 *
 * 이커머스가 1.5.0 미만이면 맨 앞(`00_`)에서 멈춘다 — 이 버전의 환불 경로가 1.5.0 의 결제 조회 계약을 쓴다.
 *
 * 모든 비즈니스 로직은 data/1.3.0/migrations/ 로 격리(AbstractUpgradeStep 규약).
 *
 * @upgrade-path B
 */
class Upgrade_1_3_0 extends AbstractUpgradeStep {}
