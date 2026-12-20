<?php

namespace Modules\Sirsoft\Board\Upgrades;

use App\Extension\AbstractUpgradeStep;

/**
 * Board 모듈 1.3.4 업그레이드 스텝
 *
 * data/1.3.4/migrations/ 의 파일 접두 번호와 같다(파일 이름 순으로 실행된다):
 *
 *   01. 기존 게시판 관리자 역할(`sirsoft-board.{slug}.manager`)과 그룹 관리자 역할(`sirsoft-board.groups.{slug}.admin`)에
 *       사이트 알림 조회·읽음 처리 코어 권한을 붙인다
 *
 * 01 번이 필요한 이유 — 게시판 관리자는 새 글·신고 관리자 알림의 기본 수신자이고 1.3.4 부터 그룹 관리자도 새 글 관리자 알림을
 * 받을 수 있는데, 두 역할에는 알림 목록·읽지 않은 수 API 가 요구하는 코어 권한이 없어 종 아이콘에서 볼 수 없었고 관리자 화면을
 * 열 때마다 알림 요청 두 건이 403 으로 끝났다. 새로 만드는 역할은 역할을 만드는 서비스가 붙인다.
 *
 * 게시판 그룹의 테이블·컬럼은 마이그레이션이, 권한 카테고리·알림 정의의 새 관계는 코어 동기화가 넣으므로 그 몫의 스텝은 없다.
 * 같은 번호(1.3.4 → 1.3.4) 강제 업데이트에서 다시 돈다 — 멱등이다.
 * 모든 비즈니스 로직은 data/1.3.4/migrations/ 로 격리(AbstractUpgradeStep 규약).
 *
 * @upgrade-path A
 */
class Upgrade_1_3_4 extends AbstractUpgradeStep {}
