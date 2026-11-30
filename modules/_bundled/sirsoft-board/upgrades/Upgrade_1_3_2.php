<?php

namespace Modules\Sirsoft\Board\Upgrades;

use App\Extension\AbstractUpgradeStep;

/**
 * Board 모듈 1.3.2 업그레이드 스텝
 *
 * 1.3.2 는 게시판 사용자 권한에 링크 입력(posts.write-link)을 신설한다(게시글 링크 기능). 번호는
 * data/1.3.2/migrations/ 의 파일 접두 번호와 같다(파일 이름 순으로 실행된다):
 *
 *   01. 저장된 게시판 기본 권한 설정(basic_defaults.json 의 default_board_permissions)에 링크 입력 권한
 *       기본 역할(admin, user)을 기입한다 — 카테고리 1단계 병합은 중첩 배열에 새 키를 채우지 못한다
 *   02. 기존 게시판마다 링크 입력 권한 행(sirsoft-board.{slug}.posts.write-link)을 만들고 admin·user 와
 *       그 게시판의 관리자·스텝 역할을 붙인다 — 게시판 권한 행은 게시판 생성·수정 때만 만들어진다
 *
 * 새 스칼라 기본값(basic_defaults 의 use_link·link_count·show_download_count·use_file_description,
 * spam_security.link_download_dedupe_minutes)은 카테고리 1단계 병합으로 자동으로 들어가므로 스텝이 없다.
 * 새 게시판 컬럼은 모두 꺼짐(false)·기존 첨부 다운로드 횟수는 0 으로 마이그레이션이 추가한다.
 *
 * 같은 번호(1.3.2 → 1.3.2) 강제 업데이트에서 다시 돈다 — 두 단계 모두 멱등이다.
 * 모든 비즈니스 로직은 data/1.3.2/migrations/ 로 격리(AbstractUpgradeStep 규약).
 *
 * @upgrade-path A
 */
class Upgrade_1_3_2 extends AbstractUpgradeStep {}
