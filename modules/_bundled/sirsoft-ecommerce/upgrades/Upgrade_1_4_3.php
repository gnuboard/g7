<?php

namespace Modules\Sirsoft\Ecommerce\Upgrades;

use App\Extension\AbstractUpgradeStep;

/**
 * Ecommerce 모듈 1.4.3 업그레이드 스텝
 *
 * 번호는 data/1.4.3/migrations/ 의 파일 접두 번호와 같다(파일 이름 순으로 실행된다):
 *
 *   01. 관련상품 목록 캐시와 공개 분류 트리 캐시를 비운다
 *
 * 01 번이 필요한 이유 — 1.4.3 부터 사용자 상품 목록이 판매중지 상품을 빼고, 관련상품은 관리자가 직접 고른 상품을 먼저 싣는다.
 * 업데이트 전에 캐시된 관련상품 목록·분류 상품 수에는 판매중지 상품이 섞여 있으므로 비워 새 기준으로 다시 계산되게 한다.
 * 분류 트리 캐시 키 접미사가 `.visible` 에서 `.listable` 로 바뀌어 새 키는 처음부터 새 기준이지만, 옛 키도 함께 지운다.
 *
 * 새 표 9개(관련상품 직접 지정·분류 상품 순서·기획전 7종)는 마이그레이션(`2026_12_12_000001`~`000009`)이 만든다.
 * 새 설정 키(`product_display.related_fill_mode`·`seo.meta_exhibition_*`·`seo.seo_exhibition`)는 런타임이 defaults 로 채우므로
 * 백필이 필요 없다. 새 권한(기획전 관리 4종)과 관리자 메뉴(기획전 관리)는 모듈 갱신의 선언 동기화가 더한다.
 *
 * 모든 비즈니스 로직은 data/1.4.3/migrations/ 로 격리(AbstractUpgradeStep 규약).
 *
 * @upgrade-path A
 */
class Upgrade_1_4_3 extends AbstractUpgradeStep {}
