<?php

namespace Modules\Sirsoft\Board\Upgrades;

use App\Extension\AbstractUpgradeStep;

/**
 * Board 모듈 1.3.3 업그레이드 스텝
 *
 * data/1.3.3/migrations/ 의 파일 접두 번호와 같다(파일 이름 순으로 실행된다):
 *
 *   01. 지워진 글·댓글을 가리키는 주인 없는 반응 행을 지운다 — 1.3.2 까지 게시판 삭제가 반응을 정리하지 않아
 *       게시판 번호가 빈 행으로 남았다
 *
 * 새 게시판 컬럼(order_field_key, show_relocation_history)과 새 테이블(board_post_relocations)은 마이그레이션이 만들고,
 * 「이동·복사 기록 표시」의 기본값(꺼짐)은 설정 기본값 병합으로 들어가므로 스텝이 없다.
 *
 * 같은 번호(1.3.3 → 1.3.3) 강제 업데이트에서 다시 돈다 — 멱등이다.
 * 모든 비즈니스 로직은 data/1.3.3/migrations/ 로 격리(AbstractUpgradeStep 규약).
 *
 * @upgrade-path A
 */
class Upgrade_1_3_3 extends AbstractUpgradeStep {}
