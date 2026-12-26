# Changelog

이 언어팩의 모든 주요 변경사항을 기록합니다.
형식은 [Keep a Changelog](https://keepachangelog.com/ko/1.1.0/)를 따르며,
[Semantic Versioning](https://semver.org/lang/ko/)을 준수합니다.

## [1.2.3] - 2026-12-26

### Added

#### 코어 업데이트와 서버 점검

- 코어 업데이트 서명 확인 방식·검증 불가 차단·업데이트 실패 사유 문구(`extension_integrity.backend.*`·`reasons.verification_disabled`·`errors.package_unverifiable_blocked*`·`errors.package_*_update_failed`·`commands.unverifiable_*`·`commands.retry_command`·`commands.signature_*_line`)의 일본어 번역을 추가했습니다.
- 공간 부족·파일 쓰기 실패 안내(`common.errors.disk_space_insufficient`·`zip_write_failed`·`file_write_failed`), 잔존물 정리 용량 표시(`common.console.storage_prune_leftovers.*_bytes`·`latest_core_backup`), 서버 진단 명령(`common.console.core_doctor.*`, 명령 설명 `core:doctor`)의 일본어 번역을 추가했습니다.
- 명령줄 코어 업데이트의 실행 PHP 줄·PHP_BINARY 불일치 경고·「파일을 바꾸기 전에 멈춤」 안내(`settings.core_update.console.running_php`·`php_binary_mismatch`·`aborted_unchanged*`·`aborted_leftovers`·`manual_no_backup`·`disk_*`)와 안내 명령 꼬리표(`common.php_binary_note`)의 일본어 번역을 추가했습니다.
- 관리자 코어 업데이트 시작 전 점검의 「쓸 수 있는 공간이 남아 있지 않음」 안내와 공간 기준 이름(`settings.core_update.web.preflight_no_space_left`·`disk_source_budget`·`disk_source_disk`)의 일본어 번역을 추가했습니다.
- 서명 확인을 설정으로 끈 서버의 차단 문장과 명령줄 안내(`extension_integrity.errors.package_unverifiable_disabled_blocked*`·`commands.unverifiable_disabled_blocked_hint`)의 일본어 번역을 추가했습니다.
- 레이아웃 등록 전 메모리가 모자라 멈출 때의 안내(`exceptions.layout.memory_budget_insufficient`)와, 여유가 모자라 번들 확장 화면을 짝 .json 으로 등록했을 때의 안내(`extensions.warnings.layout_source_auto_memory`·`layout_source_auto_time`)의 일본어 번역을 추가했습니다.

#### 템플릿과 레이아웃 편집기

- 레이아웃 편집기 검색 봇 미리보기의 「계산하지 못한 식」 경고 문구(`seo.preview.expression_failed`·`expression_failed_unknown`, `layout_editor.page_settings.seo.bot_preview_warnings_title`·`bot_preview_warning_source.*`)의 일본어 번역을 추가했습니다.
- 템플릿 호환성 점검의 명령 출력과 결과 문구(`template_compat.*`, 명령 설명), 로그인 화면이 2단계 인증·비밀번호 변경 단계를 지원하지 않을 때의 안내(`core.compat.login_step_unsupported.*`)의 일본어 번역을 추가했습니다.
- 템플릿 호환성 점검의 라벨별 상품 목록 화면 안내(`template_compat.routes.label`)의 일본어 번역을 추가했습니다.

#### 알림·활동 로그·입력 검증

- 휴대폰 번호만 있는 비회원 알림의 메일 건너뜀 사유 문구를 일본어로 추가했습니다.
- 입력 항목의 제한 값이 서로 어긋날 때의 안내와 날짜·숫자 형식 오류 문구(`fields.validation.*`)의 일본어 번역을 추가했습니다.
- 활동 로그의 알림 정의 항목 이름, 권한이 없을 때의 안내, Cron 식·언어 값 형식 오류 문구의 일본어 번역을 추가했습니다.

#### 확장과 언어팩 관리

- 설치 패키지에 진입 파일이 없을 때의 안내(`modules.errors.entry_file_missing`·`plugins.errors.entry_file_missing`)의 일본어 번역을 추가했습니다.
- 확장 소유 역할 삭제 거절, 언어팩 한꺼번에 켜기, 템플릿 조회·삭제 정보, 활성 언어 목록 등 API 응답 문구의 일본어 번역을 추가했습니다.

### Changed

- `php artisan …` 을 고정으로 적던 안내 문구가 `:command` 자리로 이 서버의 실제 PHP 실행 경로를 보이도록 바꿨습니다. 언어팩·모듈·플러그인·템플릿 제거·업데이트의 확인 생략 예시는 한국어·영어와 같은 `--yes` 를 씁니다.
- 서명 파일 올리기 안내(`extensions.commands.sign.upload_hint`)를 7.2.1 이상이 찾는 이름(`<이름>.sig.json`) 기준으로 바꾸고, 7.2.0 업데이터가 실패하는 `<이름>.zip.sig.json` 짝은 올리지 말라고 안내합니다.
- `settings.core_update.console.manual_no_backup` 을 한국어와 같은 뜻(새 배포본으로 다시 실행하거나 서버 백업에서 되돌리기)으로, `settings.bundled_sources.place_summary` 의 설치 명령을 `:module`·`:plugin`·`:template` 자리로 바꿨습니다.

## [1.2.2] - 2026-12-11

### Added

- Composer 설치가 실패해 번들 vendor 로 넘어갔을 때의 안내 문구(`settings.core_update.vendor_fallback_to_bundle`·`extensions.warnings.composer_bundle_fallback`)의 일본어 번역을 추가했습니다.
- https 주소만 받는 입력에 http 주소를 넣었을 때의 안내(`validation.outbound_url.scheme_not_allowed`) 일본어 번역을 추가했습니다.
- 서버가 대신 보내는 요청의 리다이렉트 재검증 차단 문구(`validation.outbound_url.redirect_not_allowed`·`schedule.url_redirect_not_public`·`language_packs.errors.download_redirect_not_public`·`extension_integrity.errors.signature_redirect_not_public`)의 일본어 번역을 추가했습니다.
- 레이아웃 편집기 속성 패널의 데이터 소스 진입 문구(`layout_editor.binding.data_source_*`)의 일본어 번역을 추가했습니다.
- 방문자 통계의 현재 접속자 공개 설정(`analytics.online.*`·항목 이름 `analytics.attributes.public_online_enabled`) 문구의 일본어 번역을 추가했습니다.
- 레이아웃 저장 시 중첩 깊이 상한 초과 문구(`validation.layout.max_traversal_depth_exceeded`)의 일본어 번역을 추가했습니다.
- 캐시를 별도 프로세스에서 만들다 실패했을 때의 기록 문구(`exceptions.execution.child_failed`)의 일본어 번역을 추가했습니다.
- 대시보드 회원 가입·탈퇴 추이 응답 문구(`dashboard.user_graph_loaded`·`user_graph_failed`)의 일본어 번역을 추가했습니다.
- 썸네일 원천별·범위별 비우기의 결과·검증 문구(`thumbnail.messages.scopes_loaded`·`estimated`, `thumbnail.sources.unclassified`, 항목 이름 `thumbnail.attributes.source`·`scope`·`q`, `validation.settings.thumbnail_scope_unsupported`·`thumbnail_source_location_all`)의 일본어 번역을 추가했습니다.
- 코어 7.2.2 의 새 문구 일본어 번역을 추가했습니다 — 접근 차단 화면(`errors.ip_blocked.*`), 실시간 중복 확인(`auth.availability.*`), 가입 금지 메일 도메인·접근 차단 IP·가입 추가 역할·휴대폰 중복 금지 검증 문구(`validation.auth.email.blocked_domain`·`validation.auth.mobile.taken`·`validation.settings.*`·`validation.attributes.*`), 본인 메일 변경 거부(`user.validation.email_change_not_allowed`), 휴대폰 중복 금지 켜기 거부(`fields.validation.mobile_unique_has_duplicates`), 비상 해제 명령의 차단 항목 수(`common.console.security_ip_restriction.blocked_ips_row`).
- 광고성 메일 끝에 붙는 수신거부 안내 문구(`notification.unsubscribe_footer`, `notification.unsubscribe_link_text`)의 일본어 번역을 추가했습니다.
- 프로필 공개 재변경 기간 오류 문구(`user.validation.profile_visibility_change_interval`)와 환경설정 회원 탭 새 칸 여섯 개의 항목 이름(`validation.attributes.member_*`)의 일본어 번역을 추가했습니다.
- 새 권한 「프로필 이미지 올리기」(`core.profile.avatar.upload`)의 이름과 설명 일본어 번역을 추가했습니다.
- 템플릿 설치·업데이트 검증 경고 문구(`extensions.warnings.settings_css_unscoped`·`preview_isolation_missing`)의 일본어 번역을 추가했습니다.
- 방문자 통계 검색어 관리의 문구 일본어 번역을 추가했습니다 — 검색어 삭제 응답(`analytics.report.labels_delete_success`), 활동 로그의 검색어 삭제 항목(`activity_log.action.analytics.labels_deleted`·`activity_log.analytics.labels_deleted`), 항목 이름(`analytics.attributes.labels`·`also_block`·`public_popular_search_enabled`·`search_blocked_words`·`search_retention_days`), 삭제 거부 문구(`validation.analytics.labels_not_deletable`).
- 공개 인기검색어 API 의 응답·거부 문구(`analytics.popular_search.fetch_success`·`disabled`)와 항목 이름(`analytics.attributes.period`·`limit`)의 일본어 번역을 추가했습니다.
- 확장 업데이트의 설정 병합 요약·판정·사유 문구(`extensions.settings_sync.*`)와 활동 로그 변경 내역 라벨(`activity_log.settings_sync.*`)의 일본어 번역을 추가했습니다. 검수 서버가 병합을 미룬 안내(`extensions.settings_sync.deferred_to_live`)와 검수 반영 1단계 설명(`common.console.stage_apply.step.files`)도 맞췄습니다.

### Changed

- 접근 제한의 일본어 문구를 와일드카드·차단 목록 지원에 맞게 고쳤습니다 — IP 형식 오류(`validation.settings.ip_or_cidr_invalid`)가 IPv4 와일드카드 형식과 IPv6 는 CIDR 로 적는다는 안내를 담고, 명령줄 해제 안내(`common.console.security_ip_restriction.disabled_hint`)가 차단 목록도 함께 풀린다는 것을 알립니다.
- 프로필 이미지 용량 오류 문구가 2MB 고정 대신 사이트 설정 상한(`:size`)을 알립니다(`user.validation.avatar_max`).
- 웹 코어 업데이트 마무리의 확장 오토로드·훅 캐시 재생성 실패 안내(`settings.core_update.web.log_finalize_autoload_failed`) 일본어 번역에, SSH 없이 FTP 로 캐시 파일을 지우는 방법을 원문과 같이 덧붙였습니다.

빌드 스크립트의 번역 API 를 쓸 수 없어 이번 문구는 세션이 같은 팩의 기존 표현에 맞춰 직접 번역했습니다.

## [1.2.1] - 2026-11-27

### Added

- 관리자 메뉴 아이콘(이미지·SVG·업로드) 저장 검증 문구(`validation.menu.icon.format`·`validation.menu.icon_spec.*`·`validation.menu.icon_upload.*`·항목 이름 `validation.menu.attributes.icon_file`)와 업로드 결과·확장 선언 경고 문구(`menu.icon_uploaded`·`menu.icon_upload_failed`·`menu.icon_declaration_invalid`)의 일본어 번역을 추가했습니다.
- 레이아웃 마크업 경고 「폭별 덧붙이기 클래스(`class-merge`)에 폭 변형 클래스가 있음」(`layout_markup_lint.class_merge_breakpoint_variant`)의 일본어 번역을 추가했습니다.
- 본인인증 정책의 등록되지 않은 확장 지점 검증 문구(`validation.identity_policy.custom_target_unregistered`)와 활동 기록 기간 검증 문구(`validation.activity_log.date_range_invalid`)·기간 항목 이름(`validation.attributes.date_from`·`date_to`)의 일본어 번역을 추가했습니다.
- 등록되지 않은 본인인증 확장 지점을 강제하려 할 때의 예외 문구(`identity.errors.checkpoint_not_registered`)의 일본어 번역을 추가했습니다.
- 웹 코어 업데이트 진행 중 선택(새로 들어온 공식 번들 배치·번들 확장·언어팩 업데이트 항목) 문구(`settings.core_update.web.selection_*`·`log_selection_*`·`log_bundled_none_selected`·`selection_kinds.*`·항목 이름 `attributes.ask_bundled_selection`·`selection_*`)의 일본어 번역을 추가했습니다.
- 웹 코어 업데이트 실행 기록의 번들 항목별 결과·대상 요약(`settings.core_update.web.log_bundled_targets*`·`log_bundled_item_*`)과 단계별 세부 기록(`log_extract_done`·`log_integrity_*`·`log_applied_*`·`log_vendor_swapped`·`log_vendor_copied_files`·`log_migrations_*`·`log_upgrade_steps_*`·`log_finalize_*`·`log_list_more`) 문구의 일본어 번역을 추가했습니다.
- 웹 코어 업데이트 마무리의 확장 오토로드·훅 캐시 재생성 결과 문구(`settings.core_update.web.log_finalize_autoload_rebuilt`·`log_finalize_autoload_failed`)와 확장 업데이트 요청 항목 이름(`validation.attributes.update_zip_file`·`update_source`·`update_force`)의 일본어 번역을 추가했습니다.
- 관리자 화면 확장 업데이트의 수동 ZIP·업데이트 소스 검증 문구(`extensions.errors.manual_zip_not_found`·`invalid_manual_zip_name`·`invalid_update_source`)의 일본어 번역을 추가했습니다.
- 언어팩 업데이트에서 고른 가져올 곳(서버 동봉판·GitHub)이 없을 때의 안내 문구(`language_packs.errors.update_source_bundled_unavailable`·`update_source_github_unavailable`)의 일본어 번역을 추가했습니다.

### Changed

- 코어 버전 조건을 만족하지 않는 확장의 거절 문구(`extensions.errors.core_version_mismatch`)를 코어 7.2.1 문구에 맞춰 「コアバージョンの条件 >=7.2.1 が必要です」로 바꿨습니다(조건 뒤에 「以上」가 겹쳐 붙던 표현).
- 번역 파일 안의 개발용 주석을 정리했습니다(화면에 보이는 문구는 바뀌지 않습니다).

## [1.2.0] - 2026-11-20

### Added

#### 환경설정·서버 실행 환경

- 환경설정 > 일반 「레이아웃 편집 단추」 저장 검증 항목 이름(`validation.attributes.layout_edit_button_enabled`)의 일본어 번역을 추가했습니다.
- 환경설정 > 드라이버 「비공개 첨부 저장소」의 선택지 이름(`settings.drivers.private_attachment.*`), 저장 경고(`settings.warnings.*`), 저장 검증 문구와 항목 이름(`validation.settings.private_attachment_disk_invalid`·`validation.attributes.private_attachment_disk`)의 일본어 번역을 추가했습니다.
- 환경설정 > 드라이버 「웹서버 파일 위임」의 선택지 이름(`settings.drivers.file_delegation.*`), 설정 점검 결과 문구(`settings.driver_test.file_delegation.*`), 저장 검증 문구와 항목 이름(`validation.settings.file_delegation_*`·`validation.attributes.file_delegation*`)의 일본어 번역을 추가했습니다.
- 환경설정 「사용자 화면 URL」 검증 문구(`validation.settings.user_screen_url_*`·속성 이름)의 일본어 번역을 추가했습니다.
- PHP 실행 파일 확인 결과에서 서버 명령과 사이트가 서로 다른 PHP 계열로 도는 경우를 알리는 문구의 일본어 번역을 추가했습니다 (`settings.php_probe_ok_web_version_differs`).
- 신뢰 프록시(리버스 프록시) 설정을 화면에서 고를 때의 사전 검사 결과 안내 문구와 신뢰 프록시 목록 검증 문구의 일본어 번역을 추가했습니다 (`settings.trusted_proxy_probe_*` 3건, `validation.settings.trusted_prox*`). 용어는 패키지 글로서리를 따릅니다.
- 실행 모드(자동 판단·항상 CLI 사용·항상 CLI 없이) 라벨과 외부 프로세스 실행 불가 안내의 일본어 번역을 추가했습니다 (`settings.execution_mode.*`, `exceptions.execution.*`).
- 관리자 「시스템」 화면의 실행 방식 조회·재감지 응답 문구 일본어 번역을 추가했습니다 (`settings.execution.*` 4건).
- PHP 실행 파일 확인 결과 안내 문구의 일본어 번역을 추가했습니다 (`settings.php_probe_*` 10건). 외부 명령 실행이 막힌 호스팅에서 확인을 건너뛴 사유도 함께 안내합니다.

#### 코어 업데이트

- 코어 업데이트가 실패해 되돌린 뒤 「파일 적용 단계에서 알린 루트 진입·보호 파일과 서버 설정 조각 안내는 더는 해당하지 않는다」고 알리는 문구(`settings.core_update.rollback_apply_warnings_withdrawn`)의 일본어 번역을 추가했습니다.
- 관리자 화면 코어 업데이트가 사이트를 점검 모드로 둔 동안 다른 브라우저·기기의 관리자가 점검 화면에서 이어 가는 확인 칸 문구(`maintenance.admin_access.*`)의 일본어 번역을 추가했습니다.
- 관리자 화면 코어 업데이트가 끊긴 번들 확장 업데이트 작업을 기다릴 때의 진행 기록(`settings.core_update.web.log_bundled_child_waiting`·`log_bundled_child_finished`·`log_bundled_child_orphaned`·`log_bundled_child_orphan_recovered`)과 기다림 상한 경고(`web.bundled_child_wait_timeout`)의 일본어 번역을 추가했습니다.
- 코어 업데이트가 새 판에서 빠진 번들 파일을 정리했다는 안내와 운영자가 고쳐 남긴 파일 경고, 출하 목록 기록 결과 문구(`settings.core_update.console.bundled_pruned`·`bundled_prune_kept_modified`·`bundled_manifest_seeded`·`bundled_manifest_seed_failed`)의 일본어 번역을 추가했습니다.
- 관리자 화면 코어 업데이트의 번들 항목이 요청 시간 제한으로 끊겼을 때의 문구(완료 여부 확인 안내 `settings.core_update.web.bundled_interrupted_unconfirmed`, 반영 확인 기록 `web.log_bundled_item_interrupted_applied`, 끊김 기록 `web.log_bundled_item_interrupted` 문장 수정)와, 번들 일부 실패 뒤 코어를 되돌린 경우의 경고(`web.bundled_partial_failure_rolled_back`)의 일본어 번역을 추가했습니다.
- 관리자 화면 코어 업데이트가 긴 단계를 여러 요청으로 나눠 이어 갈 때와 요청 시간 제한으로 끊겨 되돌릴 때의 진행 기록 문구(`settings.core_update.web.*` 19개, 끊김 사유 문구는 결과 안내와 분리)의 일본어 번역을 추가했습니다.
- 코어 업데이트가 개발자 custom 패키지 충돌이나 배포본의 예약 자리 파일 때문에 시작 전에 멈출 때의 안내(`settings.core_update.reserved_paths_in_release`·`custom_preflight_blocked`·`custom_conflict_*`)와 `custom:check`·`custom:example`·`custom:vendor-*` 명령 출력, 내부 API 도구 오류(`settings.custom_reserved.*`)의 일본어 번역을 추가했습니다.
- 관리자 화면 코어 업데이트 진행 기록의 공식 번들 배치 판정과 배치 기록 복원 안내(`settings.core_update.web.log_bundled_placement`, `log_bundled_record_restored`)의 일본어 번역을 추가했습니다.
- 코어 업데이트 명령이 공개 파일 사본과 루트 진입 보호 파일 확인 목록 앞에 내는 머리말(`settings.core_update.console.docroot_exposure_header`, `root_files_header`)의 일본어 번역을 추가했습니다.
- 관리자 화면 코어 업데이트 착수 요청의 검증 오류 문구에 쓰는 항목 이름(`settings.core_update.web.attributes.*` 4건)의 일본어 번역을 추가했습니다.
- 코어 업데이트가 문서 루트의 진입·보호 파일을 교체하거나 갱신하지 못했을 때 안내하는 문구의 일본어 번역을 추가했습니다 (`settings.core_update.root_*`, `settings.core_update.rollback_*`).
- 점검 모드 해제 실패·쓰기 권한 부족 안내의 일본어 문구를 FTP 기준 절차로 다시 썼습니다 (`settings.core_update.maintenance_off_failed`, `preflight_not_writable`). 서버 명령을 쓸 수 없는 호스팅이 이 안내를 받는 대상이라 명령어 절차는 조건을 달아 병기합니다.
- 손상된 공개 스토리지 백업이 쌓였을 때의 안내 문구 일본어 번역을 추가했습니다 (`settings.core_update.storage_link_backup_accumulated`).
- 코어 업데이트가 운영자가 수정한 서버 설정 조각(`deploy/`)을 보존하고 새 판본을 `.dist` 로 옆에 두었을 때의 안내 문구 일본어 번역을 추가했습니다 (`settings.core_update.deploy_fragment_preserved`, `deploy_fragment_dist_write_failed`).
- 코어 업데이트가 IIS 루트 보호 파일(`web.config`)을 마커 블록 단위로 갱신할 때의 안내 문구와, 서버 설정 조각의 `.dist.new` 충돌·갱신 기록 쓰기 실패 안내 문구의 일본어 번역을 추가했습니다 (`settings.core_update.root_web_config_*`, `deploy_fragment_dist_conflict`, `deploy_fragment_ledger_write_failed`).
- 관리 블록을 교체한 결과가 온전하지 않아(`web.config` 는 적형 XML 이 아니어서) 갱신을 건너뛰었을 때의 안내 문구 일본어 번역을 추가했습니다 (`settings.core_update.root_htaccess_splice_invalid`, `root_web_config_splice_invalid`).
- 관리자 화면에서 코어를 업데이트하는 웹 동선의 일본어 번역을 추가했습니다 (`settings.core_update.web.*` 65건) — 단계 이름 12개, 진행 기록, 사전 점검 실패 사유, 되돌리기 결과(소유권 복원 실패 안내 포함), 수동 ZIP 안내를 포함합니다.
- 서버 명령이 차단된 환경에서 Composer 실행이 불가능함을 알리는 문구의 일본어 번역을 추가했습니다 (`settings.core_update.composer_unavailable`, `vendor.composer_unavailable`).
- 코어 업데이트 실행·성공·실패 활동 기록 문구의 일본어 번역을 추가했습니다 (`activity_log.description.core_update_*` 3건과 동작 라벨 3건).

#### 확장 설치·업데이트·검수 서버

- 옛 확장 선언을 쥔 프로세스가 훅 캐시 쓰기를 건너뛸 때의 로그 문구(`hooks.cache_write_skipped_stale_declaration`)를 일본어로 추가했습니다.
- 업데이트 잔존물 정리 명령의 「확장 교체가 남긴 옛 클래스 파일」 대상군 이름(`common.console.storage_prune_leftovers.groups.carried_class_files`)을 일본어로 추가했습니다.
- 번들 일괄 업데이트에서 처리하지 못한 항목 목록과 다시 실행 안내(`extensions.commands.bundled_update.item_process_aborted`·`failed_items_header`·`failed_item_labels.*`·`child_aborted`)의 일본어 번역을 추가했습니다.
- 자산 경로에 점(.)으로 시작하는 파일·디렉토리가 포함됐을 때의 거부 안내 문구 일본어 번역을 추가했습니다 (템플릿·모듈·플러그인 경로 3종).
- `template:deactivate` 가 유형의 마지막 활성 템플릿을 끄지 않을 때 `--force` 로 다시 실행하라는 안내(`templates.commands.deactivate.last_active_force_hint`)의 일본어 번역을 추가했습니다.
- 레이아웃 갱신·확장 업데이트 미리보기와 화면별 결정, 덮어쓰기·영구 삭제 직전 기록(활동 로그 `layout.force_deleted`·삭제 사유 등) 문구의 일본어 번역을 추가했습니다.
- 새 명령(`extension:reset-files-from-bundled`·`g7:migrate-plan`·`extension:list`·`storage:paths`·`extension:apply-deferred-cleanup`·`stage-layouts:reset-from-live`)의 설명·출력과 `--yes` 안내, 실행 전 방향·대상 건수 안내(`sync_files.direction`·`targets`·`legacy_name`, `stage_layouts.direction`·`discard_summary`, `apply_deferred_cleanup.about_to_apply`), 업데이트 확인 명령 설명(결과를 업데이트 표시로 저장), 업그레이드 스텝 실행 대장·단독 실행 잠금, 업데이트 확인 실패 사유·종료 코드 75 안내, 다른 서버가 이미 실행한 스텝의 「건너뜀」 안내(`core_execute_upgrade_steps.step_already_run`·`spawn.steps_already_run`), 재개 명령의 PowerShell 형식 안내(`resume_command_powershell`)의 일본어 번역을 추가했습니다.
- 검수 서버(실행 역할 stage) 거절 안내(`errors.stage_role_locked`·사이트맵 전용 `errors.stage_role_locked_sitemap`), 레이아웃 편집기 버전 기록의 저장자 「시스템」(`layout_editor.version_history.system_author`), 알림 받는 사람 「사이트 관리자 이메일」, 레이아웃 갱신 요청 항목 이름(`validation.attributes.layout_strategy`·`decisions`·`pending_token`)의 일본어 번역을 추가했습니다.
- 확장 목록·미뤄 둔 정리 명령의 표 머리글과 상태 이름, 검수 서버 레이아웃 테이블의 DB 드라이버 안내, 업데이트 미리보기의 「활성 파일 없음」 안내, 예외 문구(검수 서버 테이블 쓰기·실행 중인 업그레이드 스텝·허용되지 않은 정리 메서드)의 일본어 번역을 추가했습니다.
- 이 서버에서 끝나지 않은 확장 업데이트를 `--force` 로 이어받으라는 안내(`extensions.commands.update.unfinished_update_needs_force`)의 일본어 번역을 추가했습니다.
- 운영 서버 마무리 명령 `stage:apply-to-live` 의 설명·방향·단계·확인·결과 문구(`common.console.stage_apply.*`, `commands.descriptions.stage:apply-to-live`), 검수 서버의 확장 수명주기 명령 거절 안내(`common.console.runtime_role.lifecycle_stage`), 미뤄 둔 정리의 「기다림」 상태·안내와 정리 종류 이름(`apply_deferred_cleanup.status_labels.waiting`·`waiting_hint`·`waiting_reasons`·`kind_labels`), 코어 선언 재동기화 명령(`commands.descriptions.core:resync-declarations`, `common.console.core_resync_declarations.*`)과 「파일 내용이 다름」 기다림 사유(`waiting_reasons.code_differs`), 정리 실패 예외(`exceptions.deferred_cleanup_target_not_allowed`·`deferred_cleanup_core_resync_failed`·`deferred_cleanup_seeder_failed`)의 일본어 번역을 추가했습니다. 미뤄 둔 정리 명령의 설명·실행 전 안내·결과 요약(「기다림」 건수)·표 머리글은 지울 대상을 운영 서버의 지금 선언으로 다시 정하는 동작에, 파일 맞추기 명령의 설명·종류 안내는 언어팩까지 다루는 동작에 맞춘 번역입니다 (`commands.descriptions.extension:apply-deferred-cleanup`·`extension:reset-files-from-bundled`, `apply_deferred_cleanup.description`·`about_to_apply`·`summary`·`columns`, `sync_files.description`·`invalid_type`).

#### 확장 패키지 서명

- 확장 신뢰 키를 등록하거나 삭제했을 때 활동 로그에 남는 문구(`activity_log.description.extension_trust_key_create`·`extension_trust_key_delete`)의 일본어 번역을 추가했습니다.
- 설치와 업데이트 요청의 「패키지 서명 확인 화면 표식」 검증 문구와 항목 이름(`extension_integrity.validation.integrity_aware_boolean`·`extension_integrity.attributes.integrity_aware`)의 일본어 번역을 추가했습니다.
- 확장 패키지 서명 검증 문구(확장 설치와 업데이트의 서명 상태, 거절 사유, 신뢰 키 관리, `extension_integrity.*`), 서명 명령 설명(`commands.descriptions.extension:keygen`, `extension:sign`, `extension:trust-key`), GitHub 저장소에 태그 릴리스가 없을 때의 오류(`common.errors.github_release_not_found`)의 일본어 번역을 추가했습니다.

#### 예약 작업·큐

- 스케줄 실행이 꺼진 서버·검수 서버의 웹 크론 주소 응답 문구(`schedule.cron.disabled_on_server`·`schedule.cron.disabled_stage`)를 일본어로 추가했습니다.
- 스케줄 실행 이력의 「거절됨」 상태와 거절 사유 3종(`schedule.result.rejected`, `schedule.reject_reason.*`)의 일본어 번역을 추가했습니다.
- 코어 7.2.0 의 예약 작업(스케줄) 관리 문구 — 소유자·상태 조회, 큐로 보내기, 실행 방식·실행 이력·30초 주기, 직접 등록, 검증 오류 문구와 항목 이름 — 의 일본어 번역을 추가했습니다.
- 큐 처리 기록 사용 여부·보관 기간 설정의 검증 문구와 항목 이름, 큐 작업 관리 권한 4종(조회·재시도·삭제), 알림 정의 「예약 작업 실패」와 그 변수 설명(작업 표시 명칭·작업 식별자·소유자·실패 시각·스케줄 관리 화면 URL)의 일본어 번역을 추가했습니다.
- 큐 관리 화면의 응답·검증 문구(대기·실패 작업 조회, 재시도·삭제 결과, 처리 기록 정리)의 일본어 번역을 추가했습니다.
- 코어 예약 작업 32종의 이름과 설명 일본어 번역을 추가했습니다. 스케줄 관리 화면에서 일본어로 표시됩니다.
- 스케줄 보안 정책 조회 응답 문구와 서버 관리자 덮어쓰기 파일(`storage/app/schedule_security.json`) 형식 오류 안내 9종, 큐 대기·실패·처리 기록 목록 정렬 검증 문구와 항목 이름의 일본어 번역을 추가했습니다.
- 코어 스케줄 시딩(`common.console.seeders.core_schedule.*` — 시작·카탈로그 없음·건너뜀·정리·완료)과 개발자 패키지 명령(`custom:vendor-bundle`·`custom:vendor-verify`)의 「custom/composer.json 없음」「custom/vendor-bundle.zip 없음」 안내(`settings.custom_reserved.vendor.no_composer_json`·`no_bundle_zip`) 콘솔 출력의 일본어 번역을 추가했습니다. 없으면 일본어 사이트에서 이 출력이 키 그대로 보입니다.
- 예약 작업을 주소 호출로 실행하는 웹 크론의 안내 문구 일본어 번역을 추가했습니다 (`schedule.cron.*` 12건) — 호출 번호 불일치·허용 주소 밖·최소 간격 미도달·실행 요약을 포함합니다.
- 예약 작업이 며칠째 실행되지 않았을 때의 대시보드 경고와 조치 안내 문구의 일본어 번역을 추가했습니다 (`schedule.alerts.*` 3건). 조치 문구는 서버 환경에 따라 갈립니다.
- 대시보드 예약 미실행 경고에서 조치 화면으로 이동하는 링크 문구의 일본어 번역을 추가했습니다 (`schedule.alerts.not_running_action`).
- 예약 작업 허용 주소 입력의 형식 오류 안내와 시스템 설정 항목명의 일본어 번역을 추가했습니다 (`validation.ip_allow_list.invalid`, `validation.attributes.system.*` 5건).

#### 템플릿 설정

- 템플릿 설치·업데이트 결과의 「첫 화면에 미리 실을 설정(`expose`) 선언」 경고 문구(`extensions.warnings.expose_not_array`·`expose_missing_engine_keys`)의 일본어 번역을 추가했습니다.
- 템플릿 설정 화면 「저장 중」 문구를 일본어로 추가했습니다.
- 템플릿 설정 화면에서 파일을 올리지 못해 저장을 멈췄다는 안내(`template_settings.upload_failed_save_stopped`)를 일본어로 추가했습니다.
- 템플릿 설정 메뉴 칸의 저장 검증 문구(자동 항목 중복·하위 메뉴 깊이·항목 수·주소·역할 선택 등)를 일본어로 추가했습니다.
- 템플릿 설정 메뉴·목록 칸 항목의 검증 오류 표시 이름(「〇〇の2番目の項目(名前)のリンク先」 — `templates.settings.item_attributes`)을 일본어로 추가했습니다.
- 레이아웃 편집기의 「템플릿 설정에 연결된 값」 안내 옆 「설정 열기」 링크와, 템플릿 설정 칸이 파일을 받지 않을 때의 업로드 거부 문구를 일본어로 추가했습니다.
- 템플릿 환경설정 화면(저장하지 않은 변경의 탭 이동 확인 창 포함)·기본값 되돌리기·링크 검증·칸 크기 제한·설치 경고·레이아웃 편집기 「템플릿 설정에 연결된 값」 안내 문구의 일본어 번역을 추가했습니다
- 템플릿 환경설정·파비콘 문구(설정 화면 공통 문구·「템플릿 설정」 권한·검증 항목명·업로드 오류·명령줄 안내·활동 로그)를 일본어로 추가했습니다.
- 템플릿 `template.json` 의 확장 CSS 계약 검증 문구(`templates.color_scheme_*` — 다크 방식 선언, `templates.extension_css_override*` — 확장 CSS 덮기 선언 6종)의 일본어 번역을 추가했습니다.

#### 레이아웃 편집기·마크업 검사

- 검수 서버에서 시각 레이아웃 편집기 머리에 보이는 「검수용 저장」 안내 문구(`layout_editor.chrome.stage_banner`)를 일본어로 추가했습니다.
- 레이아웃 굽기 경고 「한 부품의 반응형 구간에서 열린 구간이 다른 열린 구간이나 프리셋과 같은 폭에 함께 맞음」(`exceptions.layout_markup_lint.responsive_open_range_overlap`)의 일본어 번역을 추가했습니다.
- 레이아웃 편집기 미리보기 줌의 「実際のサイズ」 토글 이름과 안내 문구 2건(`layout_editor.zoom.actual_size`, `actual_size_hint`)의 일본어 번역을 추가했습니다.
- 레이아웃 편집기가 편집기 정보(컴포넌트 목록, 스타일 설정, 상태 전환)를 받지 못했을 때 띄우는 알림과 다시 시도 단추 문구(`layout_editor.chrome.spec_load_error.*` 4건)의 일본어 번역을 추가했습니다.

#### 로그인·외부 인증·비밀번호

- 터미널 비밀번호 재설정(`user:reset-password`)을 이메일 없이 실행해 최고관리자를 고를 때의 안내·확인·취소 문구와, 재설정 뒤에도 회원 상태 때문에 로그인할 수 없다는 경고(`user.commands.reset_password.*` 8개)의 일본어 번역을 추가하고, 명령 설명에 「이메일을 생략하면 최고관리자」를 덧붙였습니다.
- 7.1.x 화면으로 만든 옛 템플릿에서 비밀번호 없는 회원이 정보 수정 진입 확인과 비밀번호 첫 설정을 마칠 때 보이는 안내(`core.compat.*`)의 일본어 번역을 추가했습니다.
- 본인 확인 시작 요청의 「시작한 화면 범위」 항목 이름 일본어 번역을 추가했습니다(`validation.attributes.scope`).
- 소셜 로그인 같은 외부 인증과 비밀번호 없는 회원 문구의 일본어 번역을 추가했습니다 — 로그인 인계 실패 안내(`auth.login_handoff_invalid`·`validation.auth.login_handoff.code_required`), 비밀번호 미설정·본인 재확인 안내(`user.password_not_set`·`user.reauthentication_invalid`·`user.validation.current_password_not_set`), 메일을 받을 수 없는 주소로 알림을 건너뛴 기록(`notification.recipient_email_undeliverable`), 항목 이름(`validation.attributes.verification_token`·`login_handoff_code`), 레이아웃 편집기 「로그인 인계 코드로 로그인」 액션 이름(`layout_editor.action_recipe.login_handoff.*`), 외부 인증이 로그인 수단 이름을 빠뜨렸을 때의 오류(`exceptions.login_method_required`), 최고관리자만 할 수 있는 작업을 다른 관리자가 요청했을 때의 안내(`auth.super_admin_required`).
- 코어 7.2.0 의 외부 인증 확장점 문구 일본어 번역을 추가했습니다 — 로그인 수단 확인·비밀번호 로그인 차단·다음 단계 필요·2단계 인증 수단 없음·로그인 유지 시간 종료 안내(`auth.login_discovery_success`·`password_auth_disabled*`·`external_step_required`·`two_factor_means_required`·`session_cap_reached`), 회원가입 닫힘(`auth.registration_disabled`)과 「일반 회원가입 받기」·「돌아갈 화면 경로」 항목 이름(`validation.attributes.registration_enabled`·`return_path`), 로그인 인계 실측 명령 출력(`auth.handoff_issue_command.*`), 회사 계정이 관리하는 항목·모든 기기 로그아웃·최고관리자 차단 거절·비밀번호 없이 만들기 검증(`user.field_locked`·`sessions_revoked`·`block_super_admin_refused`·`validation.password_prohibited_without_password`), 활동 로그(회원 차단·해제, 모든 기기 로그아웃, 본인인증 정책을 건너뛴 가입), 외부 자격 증명 검증자의 다음 단계 경로 오류(`exceptions.external_step_redirect_not_same_origin`).
- 서버가 안내 문구 없이 요청을 거절했을 때 화면에 띄우는 기본 안내(`core.errors.api_request_failed`)의 일본어 번역을 추가했습니다. 없으면 일본어 사이트에서 이 자리에 일본어가 아닌 문구가 보입니다.
- 서버가 잠깐 답하지 않아 로그인 상태를 다시 확인하는 동안 화면 위쪽에 띄우는 안내(`core.errors.auth_checking`)의 일본어 번역을 추가했습니다.

#### 회원 항목과 표시 이름

- 회원 항목 설정과 닉네임 정책에 쓰는 문구의 일본어 번역을 추가했습니다 — 닉네임 금지어, 중복, 변경 주기 안내(`user.validation.nickname_*`, `validation.forbidden_word`), 회원 설정 항목 이름(`validation.attributes.settings_tab_member`, `member_nickname_*`, `member_display_name_*`), 회원 추가 항목 수정 활동 로그, 코어 회원 항목 시딩 명령 출력, 항목 유형 이름과 항목 검증 문구와 파일 항목 안내(`fields.*`), 회원 목록 필터 항목 이름 2건(`user.list_filter_attributes.nickname_duplicate`, `required_missing`)
- 표시 이름 설정 문구의 일본어 번역을 추가했습니다 — 표시 이름 종류, 영역, 방식 이름과 미리보기 표본, 닉네임 항목 잠금 사유, 항목이 표시 이름으로 쓰이는 곳, 검증 문구(`display_name.*`), 본인인증으로 확인한 항목 잠금 안내와 본인인증 목적 항목 이름(`fields.validation.locked_identity`, `fields.attributes.purpose`), 알림 템플릿의 회원 공통 변수 설명과 없는 변수 경고(`notification.member_variables.*`, `notification.warnings.unknown_variable`), 추가 정보 입력 안내 3건(`user.required_fields_*`), 검증 항목 이름 2건(`validation.attributes.member_nickname_require_existing_members`, `display_name_kind`)
- 코어 회원 항목(이름, 닉네임, 휴대폰, 전화번호, 언어, 국가, 시간대, 홈페이지, 주소, 서명, 자기소개)의 이름과 예시 글의 일본어 번역을 추가했습니다. 가입 화면, 내 정보, 관리자 회원 폼, 환경설정의 가입 항목 표에서 일본어로 보입니다
- 「표시 이름 직접 선택」 권한(`core.profile.display_name.choose`)의 이름과 설명 일본어 번역을 추가했습니다.

#### 알림

- 운영자가 발송 수단을 켜서 만든 빈 알림 템플릿을 내용 없이 켤 때의 거절 안내(받는 사람 먼저, 본문 먼저) 일본어 번역을 추가했습니다.
- 알림 발송 로그 조회 조건(검색 대상·상태·확장 유형 등)의 검증 오류 문구에 쓰는 항목 이름의 일본어 번역을 추가했습니다.

#### 이미지 썸네일

- 이미지 처리 엔진(GD·Imagick) 선택과 썸네일 설정 검증 문구(움직이는 이미지 원본 사용 포함), 썸네일 저장 디스크 이름, 레이아웃 편집기 썸네일 규격 위젯의 일본어 번역을 추가했습니다.
- 썸네일 서버 보호 값 여섯(1분에 새로 만드는 썸네일 수, 생성 대기 시간, 원본 최대 픽셀 수, 한 번에 처리하는 원본 수, 한 번 호출의 시간 예산, 비우기 한 번 호출의 시간 예산)의 검증 항목 이름 일본어 번역을 추가했습니다.
- 이미지 썸네일 관리 API 응답과 명령 출력, 썸네일 명령 설명 2건, 썸네일 정리 스케줄 이름, 단건 저장 거부 문구의 일본어 번역을 추가했습니다.
- 이미지 썸네일 실측 샘플 시더의 콘솔 출력(표 제목, 머리글, 정리 건수 이름)과 실행 거부 사유의 일본어 번역을 추가했습니다 (`common.console.seeders.thumbnail_measure.*`).

#### 명령 출력

- `settings:migrate-to-json` 이 기존 설정 파일을 그대로 둘 때의 안내, 기본값으로 되돌리기 확인·거절·사본 문구(`settings.console.migrate_to_json.existing_kept`·`confirm_reset`·`reset_unavailable`·`reset_unavailable_hint`·`copy_created`·`copy_failed`)와, 명령줄 미서명 거절 문장(`extension_integrity.errors.package_unsigned_cli`·`package_unverifiable_cli` — 화면 단추 안내 없음)의 일본어 번역을 추가했습니다.
- vendor 묶음 명령(`custom:vendor-bundle`, `custom:vendor-verify`, `core:`, `module:`, `plugin:` 의 `vendor-bundle`, `vendor-verify`, `vendor-bundle:build-all`, `vendor-bundle:verify-all`)의 머리말, 결과 줄, 요약 콘솔 출력(`extensions.commands.vendor_bundle_action.title_*`, `built`, `skipped_up_to_date`, `up_to_date`, `verify_ok`, `verify_failed_target`, `summary`)의 일본어 번역을 추가했습니다.
- 코어 명령 9개(`auth:handoff-issue`, `core:deploy-ledger-seed`, `custom:check`, `custom:example`, `custom:vendor-bundle`, `custom:vendor-verify`, `g7:schedule-run`, `playwright:issue-handoff`, `queue:prune-records`)의 설명(`commands.descriptions.*`)의 일본어 번역을 추가했습니다. 없으면 일본어 사이트의 `php artisan list`·`--help` 에서 영어 원문 설명이 보입니다.
- `g7:asset-url-mode` 조회가 큐·콘솔이 쓰는 마운트 접두사와 `APP_URL` 의 경로를 나란히 보여 주고 불일치를 경고하는 문구의 일본어 번역을 추가했습니다 (`asset_url_mode.base_path.*`).
- 명령줄 코어 업데이트(`php artisan core:update`), 확장 업데이트, 제거 명령(`module:`, `plugin:`, `template:` 의 `update`, `uninstall`, `language-pack:uninstall`), 되돌릴 수 없는 운영 명령(`analytics:anonymize`, `analytics:purge`, `analytics:purge-extension`, `hotfix:rollback-stale-files --prune`, `settings:migrate-to-json`)이 확인 질문에 답할 수 없는 실행에서 작업을 시작하지 않을 때 내는 사유와 다시 실행 안내(`settings.core_update.console.confirm_unavailable`, `confirm_unavailable_hint`, `modules`, `plugins`, `templates` 의 `commands.update.*`, `commands.uninstall.*`, `language_packs.commands.uninstall.*`, `analytics.console.anonymize.*`, `purge.*`, `purge_extension.*`, `common.console.hotfix_rollback_stale_files.*`, `settings.console.migrate_to_json.*` 의 같은 이름 키)의 일본어 번역을 추가했습니다.
- 검색 인덱스를 다시 만든 뒤에도 색인 누락이 남은 표의 재구축 안내(`search.index.persistent_stale.*`)의 일본어 번역을 추가했습니다.

### Changed

- 권한이 걸린 이미지 썸네일 저장 위치 검증 문구(`validation.settings.thumbnail_disk_gated_invalid`)를 새 허용 범위(서버 비공개 저장소, Amazon S3, 비공개 첨부 저장소 목록의 디스크, 공개 자산 디스크 불가)에 맞춰 고쳤습니다.
- `g7:asset-url-mode` 의 마운트 접두사 안내 문구 3건(두 값의 출처, 오류 로그로 남는다는 안내)을 갱신했습니다.
- 스케줄 관리의 검증 문구·항목 이름을 화면 용어에 맞췄습니다 — 「識別子」「タスク名」「制限時間」「有効状態」「最近の実行結果」, 작업 유형 표기 「Artisan」「Shell」「URL」「Job」, 복제 → 「コピー」.
- 루트 보호 규칙 파일 쓰기 실패 안내를 「임시 파일은 대상 파일의 디렉토리에 만들며, 심볼릭 링크면 링크 대상의 권한」으로 원인 범위를 넓힌 코어 문구에 맞춰 일본어 번역을 갱신했습니다 (`settings.core_update.root_htaccess_write_failed`).
- 코어 업데이트가 루트 보호 파일의 관리 블록 마커를 찾지 못했을 때의 안내를 「마커를 찾지 못했다(지워졌거나 형태가 바뀌었다)」로 정정한 코어 문구에 맞춰 일본어 번역을 갱신했습니다 (`settings.core_update.root_htaccess_preserved`).
- 코어 업데이트의 압축 해제 실패 안내에서 명령줄 옵션 언급을 걷어낸 코어 문구에 맞춰 일본어 번역을 갱신했습니다 (`settings.core_update.all_extract_methods_failed`) — 이 안내는 관리자 화면에도 그대로 나가므로 명령줄을 쓸 수 없는 호스팅에서는 따를 수 없는 지시였습니다.
- 코어 업데이트의 zip 확장 없음 안내(`settings.core_update.no_extract_method_available`) 일본어 문구에 공유 호스팅(호스팅 업체에 활성화 요청) 안내를 더했습니다.
- 답할 수 없는 실행에서 미서명 패키지로 멈췄을 때의 안내(`extension_integrity.commands.unsigned_noninteractive_hint`)에 「`--yes` 도 미서명 확인을 대신하지 않는다」를 더한 코어 문구에 맞춰 일본어 번역을 갱신했습니다.
- 방문자 통계 삭제·잔존 파일 정리 명령의 답할 수 없는 실행 안내(`analytics.console.purge.confirm_unavailable_hint`, `analytics.console.purge_extension.confirm_unavailable_hint`, `common.console.hotfix_rollback_stale_files.confirm_unavailable_hint`)가 「확인 없이 진행하는 방법 없음」에서 「`--yes` 를 함께 붙여 다시 실행」으로 바뀐 코어 문구에 맞춰 일본어 번역을 갱신했습니다.
- 코어 최소 요구 버전을 7.2.0 으로 상향

### Removed

- 스케줄 관리로 옮겨져 쓰이지 않게 된 사이트맵 생성 주기·시각 설정의 검증 문구 4건을 정리했습니다.
- 코어에서 없앤 점검 모드 저장값의 문구(`settings.core_update.maintenance_mode_active`·`validation.settings.maintenance_mode_boolean`·`validation.attributes.maintenance_mode`)를 뺐습니다.

## [1.1.5] - 2026-11-15

### Added

- 코어 7.1.6 환경설정 > 보안 「콘텐츠 보안 정책」의 스타일 정책 저장 검증 문구(`validation.settings.csp_style_mode_in`·`csp_style_level_in`·`csp_extra_style_hosts_array`·`csp_extra_style_hosts_max`)와 항목명(`validation.attributes.csp_style_mode` 「スタイルポリシーのモード」·`csp_style_level` 「スタイルポリシーの強度」·`csp_extra_style_hosts` 「追加スタイル許可ホスト」)의 일본어 번역을 추가했습니다. 없으면 일본어 화면의 저장 오류에서 이 문구가 키 그대로 보입니다.
- 코어 7.1.6 의 새 문구 일본어 번역을 추가했습니다 — 본인인증 메일 재요청 대기 안내(`identity.errors.challenge_cooldown`), 연결 대상 주소 거부 안내(`settings.connection_target_blocked`, `validation.settings.host_format_invalid`·`host_blocked`·`endpoint_path_not_allowed`), 레이아웃 첨부 형식 안내(`templates.layout_attachments.validation.file_extensions`), 환경설정 새 항목의 검증 문구·항목 이름(`validation.settings.layout_attachment_extensions_required`·`public_asset_extensions_required`·`rate_limit_per_minute_range`, `validation.attributes.layout_attachment_extensions`·`public_asset_extensions`·`password_reset_rate_limit_per_minute`·`register_rate_limit_per_minute`).
- 코어 7.1.6 의 공용 오류 화면 문구(`errors.4xx` 「リクエストを処理できません」·`errors.5xx` 「サーバーエラーが発生しました」 — 요청 한도 초과·세션 만료처럼 전용 화면이 없는 오류)의 일본어 번역을 추가했습니다.
- 코어 7.1.6 의 새 문구 일본어 번역을 추가했습니다 — 확인 질문을 하는 명령을 터미널 없이 `--yes` 없이 실행했을 때의 안내(`common.console.confirm_requires_yes`), `core:update` 가 새 버전 적용 뒤 마무리 단계에서 실패했을 때의 안내와 단계 이름(`settings.core_update.console.post_commit_*`), 복원할 백업이 없을 때의 안내(`restore_skipped_no_backup`).
- 코어 7.1.6 의 본인인증·로그인 보안 강화 문구 일본어 번역을 추가했습니다 — 정책이 지정한 인증 수단만 인정할 때의 안내(`identity.errors.provider_policy_mismatch`·`policy_provider_unavailable`·`purpose_unknown`), 관리자 정책 저장 검증(`validation.identity_policy.purpose_unknown`·`provider_id_unknown`·`provider_purpose_unsupported`), 로그인 2단계 재발송 거부·대기(`auth.two_factor_resend_not_supported`·`two_factor_resend_cooldown`), 비밀번호 재확인 시도 제한(`auth.password_reconfirm_throttled`), 활동 로그 「2段階認証失敗」(`activity_log.description.auth_two_factor_failed`).

### Changed

- 비밀번호 찾기 성공 안내(`auth.password_reset_email_sent`)를 코어 7.1.6 의 새 문구에 맞췄습니다(「登録済みのメールアドレスであれば、パスワード再設定リンクを送信しました。…」).

### Removed

- 코어 7.1.6 에서 쓰이지 않게 된 키(`auth.email_not_registered`, `validation.auth.email.exists`, `templates.layout_attachments.validation.file_image`·`file_mimes`)를 지웠습니다.

## [1.1.4] - 2026-11-10

### Added

- 코어 7.1.5 의 작업 잠금 문구(`extensions.errors.operation_already_running`·`operation_lock_unavailable`, `extensions.commands.bundled_update.lock_unavailable_aborted`, `settings.core_update.console.already_running`·`lock_unavailable`, `seo.console.generate_sitemap.already_running`·`lock_unavailable`, `schedule.already_running`·`run_lock_unavailable`, `privacy.console.lock_unavailable`)의 일본어 번역을 추가했습니다.
- 코어 7.1.5 의 로그인 필요 공용 안내(`core.errors.login_required_for_action` 「この機能を使うにはログインが必要です。…」)의 일본어 번역을 추가했습니다.
- 코어 7.1.5 의 레이아웃 편집기 페이지 설정 [스크롤] 탭(뒤로/앞으로 가기·새로고침 스크롤 복원 — `layout_editor.page_settings.tab.scroll`·`layout_editor.scroll_restoration.*`)과 「다른 페이지로 이동」 동작의 「뒤로 가기로 이 화면에 돌아올 때 스크롤」·「스크롤 애니메이션」·「이탈 확인 묻지 않기」 칸(`layout_editor.action_recipe.navigate.*`) 문구의 일본어 번역을 추가했습니다. 없으면 일본어 편집기에서 이 문구가 키 그대로 보입니다.
- 코어 7.1.5 의 레이아웃 저장 검증에서 스크롤 복원 설정(`meta.scroll_restoration`)의 항목명(`validation.attributes.layout_meta_scroll_restoration*`) 일본어 번역을 추가했습니다. 없으면 일본어 화면의 저장 오류에서 항목명이 키 그대로 보입니다.
- 코어 7.1.5 의 최근 검색어 문구(`search.history.*` — 범위 이름·API 응답·요청 항목명, 개인정보 보유기간 핸들러 `privacy.handlers.search_history`·대상 목록 열, 설정 저장 검증 `validation.settings.privacy_search_history_*`·`validation.attributes.privacy_search_history_*`, 레이아웃 편집기 동작 레시피 `layout_editor.action_recipe.record_search_keyword.*`)의 일본어 번역을 추가했습니다. 없으면 일본어 화면에서 이 문구가 키 그대로 보입니다.
- 코어 7.1.5 의 관리자 브라우저 탭 제목 접미사(`seo.admin_title_suffix` 「 - {site_name} 管理画面」)의 일본어 번역을 추가했습니다.
- 코어 7.1.5 의 확장 설치·활성화 결과 경고에서 최근 검색어 범위 선언·필수 브라우저 저장 항목을 버린 이유(`extensions.warnings.search_scopes_*`·`necessary_storage_*`)와 확장이 고칠 선언이라는 안내(`extensions.warnings.declaration_hint`)의 일본어 번역을 추가했습니다. 없으면 일본어 화면과 명령 출력에서 이 문구가 키 그대로 보입니다.
- 코어 7.1.5 의 본문 미디어 업로드 계약 문구(서버 `attachment.content_media.*` — 종류 이름·파일 검증·문서당 개수 초과·규칙 입력 범위, 화면 `core.content_media.client.*`·`core.content_media.policy.*` — 편집기 사전 판정 안내·「動画を挿入」「音声を挿入」 단추·확장 설정 화면의 「本文メディア」 규칙 칸)의 일본어 번역을 추가했습니다. 없으면 일본어 화면에서 이 문구가 키 그대로 보입니다.
- 코어 7.1.5 환경설정 「본문 콘텐츠」 저장 검증 문구(`validation.settings.embed_provider_*`·`embed_preset_unknown`·`content_custom_tag_*`·`content_custom_tag_reasons.*`)와 외부 영상 서비스 예시 주소 확인·동영상/오디오 업로드 허용 스위치의 항목명(`validation.attributes.embed_provider*`·`content_allow_uploaded_video`·`content_allow_uploaded_audio` 「動画アップロードの許可」「音声アップロードの許可」)의 일본어 번역을 추가했습니다. 확장 설정 화면 「本文メディア」 안내(`core.content_media.policy.follows_attachment`·`core_disabled_hint`)는 켜야 할 환경설정 스위치 이름까지 알려 줍니다.

### Changed

- 코어 7.1.5 에서 본문 미디어 화면 문구(`core.content_media.*`)가 별도 파일로 분리되어, 일본어 번역도 `frontend/partial/content_media.json` 으로 옮겼습니다. 키는 그대로입니다(안내 두 줄의 문구 변경은 위 Added 항목).
- 코어 7.1.5 에서 레이아웃 편집기 「검색 제목」이 검색엔진 제목·방문자 탭 제목으로 쓰이게 되어, 페이지 설정 [검색엔진] 탭 소셜 공유 안내(`layout_editor.page_settings.seo.og_intro`) 일본어 번역을 새 순서에 맞게 고쳤습니다.
- 코어 7.1.5 에서 방문자 브라우저 탭 제목이 검색엔진 제목과 같은 규칙을 쓰게 되어, 레이아웃 편집기 페이지 설정 [검색엔진] 탭 안내(`layout_editor.page_settings.seo.og_intro`·`disabled_note`)의 일본어 문구를 「OG 제목이 탭 제목에도 쓰인다·SEO 를 끈 화면은 라우트 제목 + 사이트 이름」으로 고쳤습니다.

## [1.1.3] - 2026-11-01

### Added

- 코어 7.1.4 의 환경설정 > 보안 「콘텐츠 보안 정책(CSP)」 저장 검증 문구(`validation.settings.csp_source_host_invalid`·`csp_mode_in`·`csp_extra_script_hosts_array`·`csp_extra_script_hosts_max`)와 항목명(`validation.attributes.csp_mode`·`csp_extra_script_hosts`)의 일본어 번역을 추가했습니다. 없으면 일본어 화면의 저장 오류에서 이 문구가 키 그대로 보입니다.
- 코어 7.1.4 의 의존 확장 미충족 사유 문구(미설치·무효·버전 미달 설치 → 요구), 호환성 복구 실패 안내, 의존 대상이 내려가거나 꺼졌을 때 의존 확장에 알리는 안내, `template:activate`·`module:activate`·`plugin:activate` 의 「버전 미달」 라벨과 템플릿 강제 활성화 시 503 안내의 일본어 번역을 추가했습니다.
- 코어 7.1.4 의 선택 연동(`integrations`) 안내 문구의 일본어 번역을 추가했습니다. 확장을 설치·활성화·업데이트했을 때 함께 쓰면 연동되는 확장이 미설치·비활성·버전 미달이라는 안내, 함께 설치하다 실패한 연동 확장 안내, 확장을 끄거나 지울 때 그 확장과 연동 중인 확장을 알리는 명령 출력(표 제목·열 이름·상태 이름)입니다. 없으면 일본어 화면과 명령 출력에서 이 문구가 키 그대로 보입니다.
- 코어 7.1.4 의 `core:bundled-sources prune` 이 켜져 있는 확장의 연동 대상이라 번들을 남길 때 출력하는 안내 문구의 일본어 번역을 추가했습니다.
- 코어 7.1.4 의 확장 설치 요청에서 함께 설치할 의존 확장·연동 확장·언어팩 항목의 검증 오류에 쓰는 필드 이름 일본어 번역을 추가했습니다.
- 코어 7.1.4 의 `layout:check-installed` 가 routes.json 라우트의 `requires` 형식 오류를 알릴 때 쓰는 문구(절 제목·열 이름·문제 설명·안내)의 일본어 번역을 추가했습니다.
- 코어 7.1.4 에서 추가된 터미널 운영 명령(비밀번호 재설정·설정 값 조회·지정·확장 의존 연쇄 설치·`core:install`)의 출력과 오류 문구, 의존 확장 버전 미달 안내, 시스템(CLI) 비밀번호 재설정 활동 로그, `.env` 고정 설정의 단건 저장 거부 문구의 일본어 번역을 추가했습니다. 없으면 일본어 사이트에서 이 문구가 키 그대로 보입니다.
- `php artisan list`·`--help` 에 보이는 코어 artisan 명령 설명 129개와, 확장을 함께 설치한 뒤 본 확장 설치가 실패했을 때 남겨 둔 의존 확장 안내의 일본어 번역을 추가했습니다.
- 코어 7.1.4 의 PHP 확장 요구 안내의 일본어 번역을 추가했습니다 — 확장 설치·활성화가 필요한 PHP 확장이 없어 막힐 때의 안내(`extensions.errors.php_extension_missing`)와 업데이트 경고(`extensions.warnings.php_extension_missing`), 코어 업데이트 사전점검 안내(`settings.core_update.console.php_extension_core_missing`·`php_extension_extension_warning`), 설정 백업·복원의 zip 안내(`settings.errors.zip_extension_required`), 사이트맵 gzip 저장 검증(`validation.settings.sitemap_gzip_requires_zlib`), 압축 해제의 zlib·phar 안내(`common.errors.archive_php_extension_missing`)입니다.
- 코어 7.1.4 의 의존 확장 종류 이름(`extensions.dependency_types` — モジュール・プラグイン・テンプレート), 번들 일괄 업데이트의 종류를 넘는 순환 경고(`extensions.commands.bundled_update.dependency_cycle`), 설치 창의 연동 확장 필수 의존 권한 안내(`extensions.integrations.requires_no_permission`) 일본어 번역을 추가했습니다.
- 코어 7.1.4 의 환경설정 > 고급 > GeoIP [갱신] 결과 문구(`settings.geoip.*` — 갱신 완료·라이선스 키 없음·라이선스 키 오류·연결 실패·갱신 실패)의 일본어 번역을 추가했습니다. 없으면 일본어 화면에서 이 안내가 키 그대로 보입니다.
- 코어 7.1.4 의 사이트맵 「지금 생성」 거절 문구(`seo.sitemap_regenerate_in_progress` — 이미 생성 중, `seo.sitemap_regenerate_locked` — 다른 생성 대기 중이거나 이전 작업의 잠금이 남음)의 일본어 번역을 추가했습니다. 없으면 일본어 화면에서 이 안내가 키 그대로 보입니다.
- 코어 7.1.4 의 `module:install`·`plugin:install`·`template:install` `--with-language-packs=all` 이 같은 언어의 코어 언어팩이 꺼져 있어 설치할 수 없는 언어팩을 건너뛸 때 출력하는 안내(`extensions.commands.cascade.language_pack_skipped`)의 일본어 번역을 추가했습니다.

### Changed

- 압축을 풀 수 없을 때의 안내(`settings.core_update.no_extract_method_available`) 번역을 코어 7.1.4 문구에 맞춰 「--source 로 수동 업데이트할 수 있다」에서 「서버에 zip 확장을 설치한 뒤 다시 시도」로 바꿨습니다.
- 의존 확장 미충족 문구(`modules.dependency_not_active`·`plugins.dependency_not_active`)가 의존 대상의 실제 종류를 부르도록 바꿨습니다 — 「依存する:type ":dependency" がインストールされていないか無効です。」(종전에는 플러그인도 「モジュール」로 표기).

## [1.1.2] - 2026-10-23

### Added

- 코어 7.1.3 의 새 문구(확장 설치 시더 실패·업그레이드 단계 클래스 누락·새 버전 확장 클래스 누락으로 인한 업데이트 중단·안전하지 않은 압축 항목 오류, 압축 경로 정정·경고와 함께 완료 안내, 훅 캐시 경고, 레이아웃 마크업의 `setState` `_global` 대상 경고, 안내만 있는 완료 문구, 확장 제거 때 저장 폴더를 다 지우지 못했다는 경고)의 일본어 번역을 추가했습니다. 없으면 일본어 화면과 명령 출력에서 이 문구가 한국어로 보입니다.

### Changed

- PHP zip 확장이 없을 때의 압축 해제 오류 문구를 코어 7.1.3 문구에 맞춰 「zip 확장이 필요하다」로 바꾸고(종전에는 `unzip` 명령으로도 된다고 안내), 쓰이지 않게 된 `unzip` 실행 실패 문구를 지웠습니다.

## [1.1.1] - 2026-10-21

### Added

#### 레이아웃 편집기·마크업 검사

- 코어 7.1.1 의 레이아웃 편집기 「오류 처리」 칸에서 칸이 다루지 않는 동작을 코드 편집기로 안내하는 문구와, 레이아웃 마크업 저장 검사의 「화면에서 바로 누르는 동작에만 적용되는 키」 경고 문구의 일본어 번역을 추가했습니다
- 레이아웃 편집기의 「다른 페이지로 이동」 동작에 새로 생긴 「주소가 안전하지 않거나 비었을 때 갈 페이지」 입력 칸 이름의 일본어 번역을 추가했습니다. 없으면 일본어 로케일에서 이 칸 이름이 키 그대로 보입니다.

#### 확장 설치·활성화·업데이트

- 코어 7.1.1 의 새 문구 일본어 번역을 추가했습니다. 확장 자동 비활성화를 건너뛰거나 끄지 못했을 때의 기록 문구 2건과, 모듈·플러그인·템플릿 활성화 명령이 함께 꺼진 언어팩을 다시 켤 때 출력하는 문구와 `--without-language-packs` 옵션 설명 4건(명령마다)입니다. 없으면 일본어 로케일에서 이 문구가 키 그대로 보입니다.
- 코어 7.1.1 에서 늘어난 문구의 일본어 번역을 추가했습니다. 없으면 일본어 로케일에서 이 자리에 키가 그대로 노출됩니다.
  - 확장 설치·업데이트·레이아웃 갱신 요청의 레이아웃 설치 소스가 잘못됐을 때의 검증 오류와 그 항목 이름
  - `core:update` 가 번들 확장 일괄 업데이트 실패로 종료 코드 1 을 돌려줄 때의 안내
  - 레이아웃의 굳은 빈 객체를 찾아 되돌리는 `layout:repair-empty-objects` 명령의 출력 문구(표 머리글·합계·미리보기 안내·적용 결과)
- 코어 7.1.1 의 「업데이트 중」에 멈춘 확장 정리 안내 2건(`extensions.errors.operation_stuck`·`extensions.stuck_update_recovered`)과 `core:bundled-sources prune` 의 「배포본에 없는 파일만 다름」 안내 2건의 일본어 번역을 추가했습니다.
- 멈춘 업데이트를 정리한 뒤 다시 켜는 방법 안내(`extensions.stuck_update_activate_hint`)의 일본어 번역을 추가했습니다.
- 코어 7.1.1 에서 언어팩 설치·업데이트가 설치 폴더를 새 파일로 바꾸지 못했을 때 돌려주는 오류 문구(`language_packs.errors.install_directory_replace_failed`)의 일본어 번역을 추가했습니다. 없으면 일본어 로케일에서 이 오류가 키 그대로 보입니다.
- 끝나지 않은 확장 업데이트를 이어서 마치는 방법 안내(`extensions.stuck_update_unfinished_hint`)의 일본어 번역을 추가하고, 멈춘 업데이트 안내(`extensions.errors.operation_stuck`)를 원문 변경에 맞췄습니다.

#### 공식 번들 배치·업데이트 안내

- 코어 업데이트가 설치하지 않은 공식 번들을 배치할지 묻는 질문·완료 요약과 `core:bundled-sources` 명령 출력, 관리자 목록 안내 API 응답 문구의 일본어 번역을 추가했습니다(63건 + 2건).
- 코어 7.1.1 의 업데이트 안내 문구 3건의 일본어 번역을 추가했습니다 — GitHub 에 코어·확장 배포본이 아직 없을 때의 안내 2건과, `core:bundled-sources prune` 이 배포본 없이 정리 대상을 판정하지 못할 때의 안내입니다. 없으면 일본어 로케일에서 이 안내가 키 그대로 보입니다.
- `core:bundled-sources list` 가 배포본 대신 기록 파일로 표를 만들 때 알리는 「기록 파일 기준 미배치 N개」 안내(`settings.bundled_sources.record_unplaced_count`)의 일본어 번역을 추가했습니다.

#### 명령 출력

- 코어 7.1.1 의 정리·통계 명령 문구의 일본어 번역을 추가했습니다 — 잘못된 보관 일수(`--days`)를 거부할 때 출력하는 오류 문구(`common.console.invalid_days_option`), 정리 명령 완료 문구 6건(`common.console.prune_done.*` — 용어를 「保管」 으로 통일), 정리 명령이 `--days=0` 을 최소 보관 1일로 적용했다는 안내(`common.console.retention_floor_applied` — 요청값이 함께 보임)입니다.
- 코어 7.1.1 에서 번역 문구로 바뀐 명령 출력·운영 로그의 일본어 번역을 추가했습니다 — 레이아웃 갱신 명령 3종의 진행·완료·요약 문구(`{modules,plugins,templates}.commands.refresh_layout.*`), 레이아웃 컴파일·역변환·설치본 점검 명령의 안내·요약·표 머리글(`layouts.console.*`), 진행 표시줄 첫 문구(`extensions.progress.starting`), 훅 캐시 읽기·생성 로그 6건(`hooks.cache_*`). 없으면 일본어 로케일에서 이 문구가 한국어로 나옵니다.
- 코어 7.1.1 에서 번역 문구로 바뀐 Artisan 명령·시더 콘솔 출력(코어 업데이트·빌드·확장 빌드·시드·Composer 설치·활성화/비활성화·언어팩·방문 통계·정적 게시 점검·IP 접근 제한·신뢰 프록시·개인정보 보관·휴면 처리 등 805건 — `*.console.*`·`*.commands.*`)의 일본어 번역을 추가했습니다. 없으면 일본어 로케일에서 이 출력이 키 그대로 보입니다.

#### 저장·검색 검증 문구

- 비회원 역할에 권한 범위(본인·소유역할)를 지정해 저장할 때의 검증 오류 문구의 일본어 번역을 추가했습니다. 없으면 일본어 로케일에서 저장 오류가 키 그대로 보입니다.
- 환경설정 → 드라이버 탭 「큐 워커」 등록의 검증 오류 문구(연결·큐 이름 10건)와 항목 이름 3건, 큐 워커 상태 조회 응답 문구의 일본어 번역을 추가했습니다. 없으면 일본어 로케일에서 저장 오류가 키 그대로 보입니다. (#139 @glitter-gim 님께서 건의해주셨습니다.)
- 코어 7.1.1 의 관리자 회원 검색에 생긴 「탈퇴 회원 제외」 옵션(`exclude_withdrawn`)의 검증 항목명 일본어 번역을 추가했습니다. 없으면 일본어 로케일에서 이 옵션의 검증 오류에 내부 키가 그대로 보입니다.
- 코어 7.1.1 의 관리자 회원 검색 요청에서 회원 칸의 표시 이름(`validation.user_search.attributes.uuid` — 「会員」)의 일본어 번역을 추가했습니다. 없으면 일본어 로케일에서 이 칸의 검증 오류에 칸 이름 대신 내부 이름이 보입니다.
- 레이아웃 저장 검증의 항목 이름 8건(`validation.attributes.layout_meta_*`·`layout_seo_*` — 「メニューアイコン」「エディター表示名」「離脱確認条件」「Twitterカード」 등)의 일본어 번역을 추가했습니다. 없으면 일본어 로케일에서 레이아웃 편집기 저장 오류에 칸 이름 대신 내부 이름이 보입니다.

#### 화면 이동

- 코어 7.1.1 에서 저장하지 않은 변경이 있는 화면을 떠날 때 띄우는 기본 확인 문구(`core.navigation.leave_confirm`)의 일본어 번역을 추가했습니다. 없으면 일본어 로케일에서 이 확인 창에 키가 그대로 보입니다.
- 코어 7.1.1 에서 화면 안에서 다시 불러오다 실패했을 때 띄우는 안내(`core.errors.refresh_failed`)의 일본어 번역을 추가했습니다. 없으면 일본어 로케일에서 이 안내가 키 그대로 보입니다.

### Changed

- 코어 7.1.1 에서 바뀐 레이아웃 마크업 저장 검사 문구 2건의 일본어 번역을 원문에 맞췄습니다 — 초기화 액션에 쓸 수 없는 키 안내(「화면에서 직접 누르는 동작에만 적용되는 키」 라는 이유로)와, 효과 없는 debounce 경고의 처방(이벤트 받기·실패 처리·첫 진입 동작도 포함하고, 화면에서 직접 누르는 동작에 달도록)

## [1.1.0] - 2026-10-10

### Added

#### 방문자 통계
- 코어에 새로 들어온 **방문자 통계**의 일본어 번역을 추가했습니다. 없으면 일본어 로케일의 통계 화면에 키가 그대로 노출됩니다.
  - 개인정보 수집 모드 3종·방문자 유형·액션 종류·유입 경로·기기·집계 차원 25종·수집 제외 사유 12종의 라벨
  - 비콘 검증 오류 문구, 통계 관련 활동 로그 문구, 정보주체 요청 3종(조회·삭제·소급 익명화)의 응답 문구
  - 메뉴·권한·알림 시드도 함께 갱신했습니다(관리자 메뉴 「방문자 통계」와 하위 13항목, 권한 3건, 알림 정의 5건).
- 방문자 통계 요청·설정의 검증 항목명 일본어 번역을 추가했습니다(`analytics.attributes` 75키 · `validation.attributes.settings_tab_analytics`).
  없으면 일본어 로케일의 검증 오류 문구에 필드 키(`retention_days` 등)가 그대로 나옵니다.
- 방문자 통계의 **집계·보존·관리자 API** 단계에서 늘어난 문구의 일본어 번역을 추가했습니다. 없으면 일본어 로케일에서 이 자리에 키가 그대로 노출됩니다.
  - 집계가 겹쳐 돌아 건너뛰었을 때와 기간이 잘못됐을 때의 안내
  - 기록이 한계를 넘었을 때 대시보드·메일에 뜨는 경고와 그 조치 링크, IP 로 정보주체를 찾을 때의 한계 안내
  - 조회·저장·삭제의 결과 알림
  - 조회 기간이 너무 길거나(`range_too_long`) 없는 리포트를 부르거나(`report_unknown`) 되돌릴 수 없는 작업에서 확인을 빠뜨렸을 때(`confirm_required`)의 검증 문구
- 방문자 통계 설정 › 보존의 저장 현황 표 이름(`analytics.storage_table.*`, 11종) 일본어 번역을 추가했습니다 — 없으면
  일본어 로케일에서 표 이름(`analytics_visits` 등)이 그대로 보입니다.
- 방문자 통계 집계가 **이미 확정된 날을 건너뛸 때**의 안내 문구 일본어 번역을 추가했습니다
  (`analytics.archive.skipped_finalized`). 없으면 일본어 로케일의 집계 실행 이력에서 그 행만
  번역 키 원문이 보입니다.
- 재집계가 보존 기간이 지난 날을 건너뛸 때의 안내 문구 일본어 번역을 추가했습니다
  (`analytics.archive.skipped_beyond_retention`). 없으면 일본어 로케일의 집계 실행 이력에
  키가 그대로 노출됩니다.
- 꺼진 확장의 커스텀 차원 이름 표시(`analytics.report.inactive_dimension`, 「:key（無効な拡張機能）」)
  일본어 번역을 추가했습니다. 행동 › 커스텀 차원 탭의 선택 목록에 보입니다.
- 방문자 통계 새 리포트 이름(캠페인 매체·검색 탭·이벤트·체류시간 구간·본 페이지 수 구간)과 구간 라벨(「0秒 ~ 10秒」·
  「21ページ以上」 등)·검색 탭 이름, 설정 항목명 4개와 구간 경계 오류 문구(`validation.analytics.bucket_bounds`),
  추이 요청의 「項目」 항목명의 일본어 문구를 채웠습니다.
- 활동 로그 목록 「동작」 칸의 방문자 통계 운영 행위 라벨 일본어 번역을 추가했습니다(`activity_log.action.analytics.*` 9종). 없으면 동작 칸에 `analytics.extension_purged` 같은 원문 키가 보입니다.

#### 개인정보·휴면·동의
- 개인정보 조치 관리자 직권 실행의 코어 문구 일본어 번역을 추가했습니다. 없으면 일본어 관리자 화면에서 직권 실행 결과와 활동 로그가 폴백 문구로 나옵니다.
  - 접수·처리 상태와 결과 안내(`privacy.manual_run.*`), 같은 대상에 작업이 이미 있을 때의 거절 문구(`exceptions.privacy_manual_run_conflict`)
  - 요청 검증 문구와 항목명(`validation.privacy_manual_run.*`·`validation.attributes.skip_waiting`·`targets`·`since`)
  - 접수·완료·실패 활동 로그 문구(`activity_log.*.privacy_manual_run_*`)
  - 휴면 단계 이름(`privacy.manual_run.dormant_stages.*`)은 다른 휴면 문구와 같은 「休眠」 표기로 맞췄습니다.
- 개인정보 조치 대상 명단 창의 코어 문구 일본어 번역을 추가했습니다. 없으면 일본어 로케일에서 환경설정 > 개인정보의 「대상 보기」 창 열 이름이 한국어로 보입니다.
  - 회원 명단의 열 이름(이름·이메일·탈퇴일·마지막 활동일·휴면 전환일, `privacy.targets.columns.*`)
  - 등록되지 않은 처리 대상이나 알 수 없는 휴면 단계를 요청했을 때의 안내(`privacy.targets.unknown_*`)
  - 명단을 쪽 단위로 불러올 때의 검증 문구(`validation.privacy_targets.*`·`validation.attributes.page`·`validation.attributes.per_page`)
  - 휴면은 팩 전체와 같은 「休眠」으로 적었습니다.
- 휴면 계정과 개인정보 보유기간 파기 관련 코어 문구의 일본어 번역을 추가했습니다. 없으면 일본어 로케일에서 이 문구들이 한국어로 남습니다.
  - 휴면 전환·해제·자동 탈퇴가 남는 활동 로그 문구와 설명(`activity_log.action.dormant_*`·`activity_log.description.user_dormant_*`)
  - 휴면 계정이 기존 토큰으로 API 를 부를 때 받는 안내(`auth.account_dormant`), 회원 상태 라벨 「휴면」과 「가입대기」(`user.status.dormant`·`pending_verification`)
  - 환경설정 > 개인정보 탭의 검증 문구와 항목명(`validation.settings.privacy_*`·`validation.attributes.privacy_*`), 파기 처리 대상 이름(`privacy.handlers.user_withdrawn`)
  - 휴면 해제 안내는 코어가 아니라 템플릿 문구(`auth.dormancy_restored`)라 `g7-template-sirsoft-basic-ja` 팩이 담당합니다.
- 휴면 생명주기 알림 3종(전환 사전 안내·전환 완료·탈퇴 예정)의 일본어 메일·사이트내 알림 템플릿을 시드에 추가했습니다. 없으면 일본어 사이트의 회원이 법정 사전 안내와 탈퇴 예고를 한국어로 받습니다.
- 확장 상태 계약 이름 충돌 안내(`extensions.errors.state_contract_conflict`), 방문자 동의 상태 조회 응답 문구(`privacy.consent.fetch_success`), 환경설정 「동의 관리 제공자」 저장 검증 문구와 항목명(`validation.settings.privacy_consent_provider_unknown`·`validation.attributes.privacy_consent_provider`), 레이아웃 편집기 액션 「訪問者の同意状態を再読み込み」(`layout_editor.action_recipe.refresh_consent.label`)의 일본어 번역을 추가했습니다.
- 방문자 동의 상태 조회 응답 문구(`analytics.messages` 동의 확인)와 편집기 설치본 누락 파일 안내(`templates.messages` 파일 없음) 일본어 번역을 추가했습니다.

#### 로그인·비밀번호·보안
- 비밀번호 정책(작성 규칙·재사용 금지·만료·로그인 변경 단계) 문구의 일본어 번역을 추가했습니다.
  - 검증 메시지(`validation.password_policy.*`·보안 설정 항목명·`validation.auth.password_change.*`)
  - 회원 문구(`user.password_expiry_*`·`user.password_change_*`), 로그인 안내(`auth.password_change_*`)
  - 활동 로그(`password_change`·`password_change_postpone`·`password_expiry_logout`), 직권 실행 단계 이름
  - 기능이 꺼져 있어 직권 실행을 거절할 때의 안내(`exceptions.privacy_manual_run_disabled`)
  - 알림 정의 2종(비밀번호 만료 사전 안내·비밀번호 만료)의 메일·사이트 알림 문구
  - `user.validation.password_min` 은 설정한 길이를 보여 주도록 `:min` 으로 바꿨습니다.
- 비밀번호 만료 사전 안내 사이트 알림 본문을 받는 회원 이름으로 시작하는 문구(「{name}様、パスワードは…」)로 맞췄습니다.
- 비밀번호 만료 사전 안내 대상 명단의 날짜 열 이름 「有効期限予定日」(`user.password_expiry_target.column_expires_due`)의 일본어 번역을 추가했습니다. 없으면 일본어 로케일에서 이 열 이름만 한국어(「만료 예정일」)로 보입니다. 만료 처리 명단의 날짜 열은 이미 지난 날짜라 「有効期限切れ日」로 맞췄습니다(`column_expires_at`).
- 본인인증 메일 링크로 확인한 결과를 처음 화면이 받아 갈 때의 안내·오류 문구와 입력 항목 이름의 일본어 번역을 추가했습니다.
- 인증 앱(OTP) 2단계 인증 관련 코어 문구의 일본어 번역을 추가했습니다. 없으면 일본어 로케일에서 이 문구들이 한국어로 남습니다.
  - 인증 앱으로 코드를 받을 때의 로그인 안내(`auth.two_factor_required_app`), 인증 앱 등록이 필요해 로그인이 막혔을 때의 안내(`auth.two_factor_enrollment_required`)
  - 본인인증 채널 「인증 앱」 이름(`identity.channels.app`), 환경설정의 2단계 인증 적용 범위 항목명(`validation.attributes.two_factor_scope`)
- 관리자 2단계 인증 전용 「로그인 인증번호 안내」 메일 번역과, 정책별 문구 추가·삭제·검증 안내, 채널을 쓸 수 없어 보내지 않은 사유 문구의 일본어 번역을 추가했습니다.
- IP 접근 제한 문구의 일본어 번역을 추가했습니다. 없으면 일본어 로케일에서 차단 화면과 저장 오류가 한국어로 남습니다.
  - 허용되지 않은 IP 가 받는 403 화면의 제목·설명·접속 IP 표시(`errors.ip_restricted.*`)
  - 환경설정 > 보안에서 목록·규칙을 저장할 때의 검증 문구와 항목명(`validation.settings.ip_*`·`validation.attributes.*`)
  - 차단과 비상 해제가 남는 활동 로그 문구(`activity_log.action.ip_blocked`·`ip_restriction_disabled`와 그 설명)
- 비밀번호 재설정으로 계정 잠금이 풀렸을 때의 활동 로그 문구(`activity_log.description.auth_account_unlocked_by_password_reset`)를 추가했습니다.
- 첨부파일 업로드에서 파일 내용이 허용 형식과 다를 때의 거부 문구(`attachment.validation.file_mimetype_invalid`)와 빈 파일(0바이트) 거부 문구(`attachment.validation.file_empty`) 일본어 번역을 추가했습니다. 없으면 일본어 로케일에서 이름만 이미지로 바꾼 파일이나 빈 파일을 올렸을 때 안내가 번역되지 않은 채 나옵니다. (KISA 측에서 제보해주셨습니다 — KVE-2026-2366)
- 저장소 경로 거부 안내 문구의 일본어 번역을 추가했습니다(`exceptions.storage.unsafe_path`·`destructive_on_root`·`local_safe_option_package`) — 허용되지 않는 저장 경로나 저장소 최상위 폴더 삭제 요청이 거부될 때, 저장소 디스크 설정에 필요한 패키지가 없을 때의 안내입니다. 없으면 일본어 로케일에서 이 안내가 한국어로 나옵니다.

#### 회원·역할·권한
- 지원 국가 48개의 일본어 이름(「韓国」「アメリカ」「日本」 등)을 추가했습니다. 없으면 일본어 화면의 회원 국가 이름이 한국어로 보입니다.
- 관리자 회원 목록 필터의 요청 검증 문구와 항목명 일본어 번역을 추가했습니다. 없으면 일본어 관리자 화면에서 필터 오류 문구가 한국어로 나옵니다.
  - 계정 상태·권한 그룹·관리자 여부·잠금·최근 로그인·휴면 전환일·상태 변경일·인증 여부·확장 필터 조건이 잘못됐을 때의 안내(`user.validation.list_*`)
  - 오류 문구에 들어가는 항목명(`user.list_filter_attributes.*`)
- 역할↔메뉴 일괄 지정·회원 역할 일괄 변경의 코어 문구 일본어 번역을 추가했습니다.
  - 메뉴 역할 일괄 변경 결과·실패 안내(`menu.bulk_roles_*`·`menu.admin_role_required`)
  - 회원 역할 일괄 변경 결과·권한 상한 거부 안내(`user.bulk_roles_*`)
  - 활동 로그 「ロール一括変更」(`activity_log.action.bulk_roles`·`activity_log.description.user_bulk_roles`)
  - 요청 검증 문구와 항목명(`validation.role.menu_ids.*`·`validation.attributes.menu_ids`·`role_ids`·`mode`·`uuids`)
- 회원 역할 일괄 변경 결과에 「반영済みのため変更なし」 수를 함께 알리는 문구(`user.bulk_roles_updated_with_unchanged`)의 일본어 번역을 추가했습니다.
- 관리 범위 밖의 회원이 섞인 일괄 상태 변경의 제외 사유(`user.bulk_status_out_of_scope`)와, 유형별 마지막 활성 템플릿의 비활성화·삭제 거절 문구(`templates.errors.last_active_deactivate`·`last_active_uninstall`) 일본어 번역을 추가했습니다.
- 메뉴·역할·권한·알림 템플릿 저장의 다국어 필수 문구에 쓰는 칸 이름(`validation.menu.attributes.name` 「メニュー名」, `validation.role.attributes.*` 「ロール名」·「ロールの説明」, `validation.permission.attributes.*` 「権限名」·「権限の説明」, `notification.validation.attributes.*` 「通知の件名」·「通知の本文」)의 일본어 번역을 추가했습니다.
- 코어 권한 2건(`core.system`·`core.system.update`)의 일본어 번역을 추가했습니다 — 일본어 로케일의 역할 수정 화면에서 「시스템 관리」·「코어 업데이트」가 한국어로 남아 있었습니다.
- 확장 공통 권한 2건(`core.extensions`·`core.extensions.custom_assets.manage`)의 일본어 번역을 추가했습니다 — 모듈·플러그인·템플릿에 운영자 CSS·JS·폰트·이미지를 추가하는 권한으로, 일본어 로케일의 역할 수정 화면에서 한국어로 남아 있었습니다.
- 사용자 API 의 내 정보 권한 2종(`core.profile.read` 「マイ情報閲覧」·`core.profile.update` 「マイ情報編集」)과 그 묶음 이름(`core.profile`)의 일본어 번역을 권한 시드에 추가했습니다. 없으면 일본어 관리자 화면의 역할 편집에서 이 권한 이름이 한국어로 보입니다.
- 7.1.0 권한 정비에 맞춘 안내 문구의 일본어 번역을 추가했습니다 — 관리자 화면에서 본인 계정 삭제 거절(`exceptions.cannot_delete_self`), 최고관리자 역할 사용 여부 변경 거절(`exceptions.role_active_state_locked`), 확장 설치 때 함께 설치할 확장·언어팩의 권한 부족 안내(`extensions.errors.cascade_permission_denied`)와 그 종류 이름(`extensions.cascade_types.*` 「モジュール」「プラグイン」「言語パック」)입니다. 없으면 일본어 화면에서 이 안내가 한국어로 보입니다.

#### 알림
- 알림 템플릿 편집 창 「사용 가능한 변수」 설명(`notification.variables.*`)의 일본어 번역을 추가했습니다. 없으면 일본어 화면에서 코어 알림의 변수 설명이 한국어로 보였습니다.
- 알림 발송 이력의 「건너뜀」 사유에 들어가는 수신자 규칙 이름(`notification.recipient_rules.*`)의 일본어 번역을 추가했습니다. 없으면 일본어 화면에서 사유의 규칙 이름이 한국어로 나옵니다.
- 알림 템플릿 수신자 칸 검증 안내의 항목 이름(`notification.validation.attributes.*` — 受信者ルール·受信者の値·関連ユーザーの関係 등)의 일본어 번역을 추가했습니다.
- 알림 템플릿의 역할 수신자 값이 잘못된 형태로 저장되려 할 때 표시되는 안내 문구의 일본어 번역을 추가했습니다.
- 알림이 아무에게도 가지 않아 발송 이력에 「건너뜀」으로 남을 때 표시되는 사유 문구의 일본어 번역을 추가했습니다 — 수신자를 찾지 못한 경우와 비회원 이메일이 비어 있는 경우가 일본어 로케일에서 각각 구분되어 표시됩니다.
- 코어에 새로 생긴 두 안내의 일본어 문구를 채웠습니다 — 본인확인 코드 발송 실패(`identity.errors.challenge_dispatch_failed`) ·
  탈퇴 회원 외부 채널 발송 제외(`notification.skipped.withdrawn_recipient`). 없으면 ja 화면에 원문 키가 그대로 보입니다.
- 「삭제된 회원이라 발송하지 않음」 발송 이력 사유(`notification.skipped.member_account_missing`)의 일본어 문구를 채웠습니다.
- 회원 알림함 관리 기능의 일본어 번역을 추가했습니다. 관리자가 회원에게 나간 알림을 목록으로 보고 지울 때 뜨는 안내 문구(`member_notification.*` 7건)와, 좌측 메뉴 「회원 알림함」, 권한 3종(`core.member-notifications`·`.read`·`.delete`)이 일본어 로케일에서 자연스럽게 표시됩니다.
- 관리자 회원 알림함 목록 조회의 검증 오류 문구에 쓰는 항목 이름(`member_notification.list_attributes.*` 11개) 일본어 번역을 추가했습니다. 없으면 일본어 로케일의 안내 문구에 내부 키가 그대로 나옵니다.

#### 활동 로그·환경설정
- 회원 등록·수정의 역할 변경 활동 로그(`activity_log.action.roles_update`「ロール変更」·`activity_log.description.user_roles_update`)와 활동 로그 보관 기간 설정의 검증 문구·항목명(`validation.settings.activity_log_retention_days_min`·`validation.attributes.activity_log_retention_days`)의 일본어 번역을 추가했습니다. 없으면 일본어 로케일에서 역할 변경 로그와 보관 기간 저장 오류가 한국어로 나옵니다.
- 활동 로그 행위자 라벨 「システム(CLI)」 일본어 번역을 추가했습니다(`common.system_cli`). Artisan 커맨드·스케줄러가 남긴 활동 로그의 행위자 칸에 쓰이며, 없으면 일본어 로케일에서 이 라벨만 한국어로 보입니다.
- 환경설정 저장 오류 문구의 항목명 일본어 번역을 추가했습니다 — 탭 묶음 10건(`validation.attributes.settings_tab*`)과 알림 채널 3건(`validation.attributes.notification_channel_*`)입니다. 없으면 일본어 로케일에서 저장 오류 문구에 화면 라벨 대신 내부 필드 이름이 그대로 나옵니다.

#### 확장 관리
- 확장 업데이트 명령어(`module:update`·`plugin:update`·`template:update`·번들 일괄 업데이트)의 터미널 안내 문구와 설치·업데이트·제거 진행 문구의 일본어 번역을 추가했습니다(`extensions.commands.update.*`·`extensions.commands.bundled_update.*`·`extensions.progress.*`, 71키).
- 확장을 「수정 유지」로 업데이트했을 때의 레이아웃 처리 결과(업데이트 완료 알림 요약, CLI 결과 표, 활동 로그 변경 내용) 일본어 번역을 추가했습니다.
- 확장 업데이트 결과의 레이아웃 처리 요약이 쓰는 「수+단위」 문구(`extensions.layout_sync.counted.*`)의 일본어 번역을 추가했습니다 — 영어 요약이 수마다 단수·복수를 고르려고 새로 둔 키라 코어 원본 키 집합에 맞춘 것이며, 일본어 요약 문장은 그대로입니다.
- 확장 설치·활성화·업데이트가 서버 내부 오류로 실패했을 때의 일반 안내(`extensions.errors.internal_error`)와, 이름 없는 내장 언어팩의 표시 이름(`language_packs.built_in_name`·`language_packs.core_target`)의 일본어 번역을 추가했습니다.
- 켜진 확장이 의존하는 모듈·플러그인을 제거하려 할 때의 거절 문구 일본어 번역을 추가했습니다(`modules.errors.uninstall_blocked_by_dependents`·`plugins.errors.uninstall_blocked_by_dependents`). 없으면 일본어 로케일에서 제거가 막힐 때 이 안내만 한국어로 보입니다.
- 같은 확장의 업데이트가 이미 진행 중일 때의 안내(`extensions.errors.update_already_running`)와 `template:uninstall --delete-data` 확인 안내(`templates.commands.uninstall.delete_data_notice`) 일본어 번역을 추가했습니다. 없으면 일본어 로케일에서 이 두 안내만 한국어로 보입니다.
- 하위 계층이 이미 번역해 둔 실패 사유를 응답 문구로 그대로 쓰는 키(`common.failure_reason`, 값 `:reason`)를 추가했습니다. 확장 설치·업데이트·제거 실패 안내가 이 키를 거칩니다.
- 확인 화면과 확장 아이콘 안내 문구(아이콘 규격 경고 25건)의 일본어 번역을 추가했습니다.
- 확장 업데이트 때 의존 확장 버전이 모자라면 보여 주는 경고 문구, 업데이트가 실패했을 때 실제 결과(되돌리지 못함·새 버전 유지·변경 없음)를 알리는 안내, 번들 일괄 업데이트가 언어팩 단계를 새 작업으로 시작하지 못할 때의 안내 문구의 일본어 번역을 추가했습니다.

#### 레이아웃 편집기
- 화면 편집기 [동작] 탭에서 값을 그대로 넘기는 부품의 칸 위에 바뀐 값을 `{{$args[0]}}` 로 읽는다는 안내의 일본어 문구를 추가했습니다.
- 화면 편집기 [화면 동작] 탭의 「검색어를 입력하면」 항목 이름의 일본어 번역을 추가했습니다.
- 레이아웃 편집기 확인·입력 창의 기본 단추(`layout_editor.dialog.confirm`·`cancel` 「OK」·「キャンセル」), [동작] 탭의 디바운스 혼재 경고(`layout_editor.action.mixed_debounce_warning`), 코드 편집기 검사 경고(`exceptions.layout_markup_lint.mixed_debounce_flushed`)의 일본어 번역을 추가했습니다.
- 레이아웃 편집기의 새 액션 2종(비밀번호 변경 단계 완료·연기 — `layout_editor.action_recipe.login_password_change*`)의 일본어 번역을 추가했습니다.
- 레이아웃 편집기 「다른 페이지로 이동」 폼의 새 칸 이름(`layout_editor.action_recipe.navigate.param_refetch_data_sources` 「再取得するデータソース(カンマ区切り)」)을 일본어로 번역했습니다.
- 확장 카드가 새로 내보내는 동작 3종(주 버튼·보조 버튼·더보기 메뉴)의 편집기 라벨
  일본어 번역을 추가했습니다. 없으면 동작 탭에 키가 그대로 노출됩니다.
- 레이아웃 파일 생성·삭제·이름변경 안내 문구 일본어 번역 추가 (`layouts.messages.*`·`layouts.errors.*`·`layouts.reference_kinds.*`) — 코드 편집기에서 화면 파일을 직접 만들고 지우고 옮길 수 있게 되면서 새로 생긴 안내입니다.
  - 쓸 수 없는 이름(`invalid_name`)·이미 있는 이름(`name_taken`) 같은 입력 오류
  - 지우거나 옮길 수 없는 사유 — 모듈·플러그인이 제공한 원본이라서(`delete_blocked_source_type`·`rename_blocked_source_type`), 다른 화면이 상속·조각으로 참조하고 있어서(`delete_blocked_by_reference`·`rename_blocked_by_reference`)
  - 라우트가 연결된 화면을 지울 때 한 번 더 묻는 안내(`delete_requires_confirmation`)
  - 참조 목록에 붙는 갈래 이름(상속·조각 참조·라우트 연결)도 함께 번역했습니다.
- 커스텀 자산 파일 이름변경 안내 문구 일본어 번역 추가 (`custom_assets.*`) — 확장의 CSS·JS 파일을 편집기에서 옮기고 이름을 바꿀 수 있게 되면서 생긴 안내입니다.
  - 같은 이름이 이미 있을 때(`rename_target_exists`), 현재와 같은 경로를 넣었을 때(`rename_same_path`)의 안내와 성공 알림
  - 확장자를 바꾸려 했을 때(`rename_extension_changed`)의 안내 — 확장자가 바뀌면 그 파일이 더 이상 같은 방식으로 서빙되지 않습니다.
- 커스텀 자산 편집 모달의 새 문구 일본어 번역 추가 (`layout_editor.custom_assets.*`) — 파일을 경로별 트리로 보여 주고 파일명·내용을 검색할 수 있게 되면서 생긴 문구입니다. 검색 입력 안내와 결과 없음 안내, 미저장 표시, 이름변경 버튼과 입력 안내, 대상을 바꿀 때 미저장 편집을 버릴지 묻는 확인, 자동 줄바꿈 토글 라벨입니다.
- 활동 로그 문구 4건 일본어 번역 추가 (`activity_log.description.layout_create`·`layout_rename`·`layout_delete`·`custom_asset_rename`) — 레이아웃 파일 생성·이름변경·삭제와 커스텀 자산 이름변경이 활동 로그에 남게 되면서 생긴 문구입니다.

#### 레이아웃 마크업 검사
- 레이아웃 저장 검사가 조건·순서·결과 처리 안쪽 액션의 `debounce` 가 적용되지 않는다고 알리는 경고(`exceptions.nested_action_debounce_ignored`)의 일본어 번역을 추가했습니다.
- 레이아웃 마크업 컴파일 오류·경고 4건의 일본어 번역을 추가했습니다 — 종류 표기(`layout_markup.invalid_component_type`)·조각 루트 meta 위치(`layout_markup.partial_root_meta_not_allowed`)·종류 불일치(`layout_markup_lint.component_type_mismatch`)·설치되지 않은 확장 컴포넌트(`layout_markup_lint.extension_component_not_installed`) 문구입니다.
- 레이아웃 소스 파일 검사 문구 일본어 번역 추가 — 태그·속성·주석·중첩 규칙 위반을 알려 주는 안내가 줄·열 위치와 함께 일본어로 표시됩니다.
- 레이아웃 확장 정의 검사 문구 일본어 번역 추가 — overlay 확장에 필요한 항목을 알려 주는 안내입니다.
- 레이아웃 코드 편집기의 HTML 저장·변환에서 쓰는 검사 문구 일본어 번역 추가 — 마크업 컴파일 실패(`validation.layout.content.markup_compile_failed`·`validation.layout_extension.content.markup_compile_failed`), 변환 요청의 `markup` 필수 안내, 그리고 `<modal src>` 에 `name` 을 함께 쓴 경우의 안내(`exceptions.layout_markup.modal_name_with_src`)입니다.
- 화면의 일부 조각을 불러오지 못했을 때의 오류 안내 문구 일본어 번역 추가 (`exceptions.layout.invalid_include_markup`) — 조각 파일이 없거나 내용이 깨졌을 때 어느 조각이 왜 실패했는지 알리는 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- 확장이 화면에 끼워 넣는 조각(오버레이)의 검증 안내 문구 일본어 번역 갱신 (`validation.layout_extension.contribution_required`) — 종전에는 주입 목록이 반드시 있어야 한다고 안내했으나, 실제로는 모달·데이터·스크립트·초기 동작 중 하나만 있어도 성립합니다. 안내 문구를 그 기준에 맞춰 바로잡았고, 더 이상 쓰이지 않는 옛 안내는 정리했습니다.
- 아직 공개하지 않은 레이아웃 마크업 형식의 오류 안내 문구 일본어 번역 추가 (`exceptions.layout_markup.*`) — 향후 정식 공개에 대비한 것으로, 작성한 화면 파일에 잘못된 표기가 있을 때 어느 줄을 어떻게 고쳐야 하는지 알리는 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
  - 표기 오류·태그 오타 제안·속성 표기·컴포넌트 목록 오류 안내
  - 확장이 제공하는 컴포넌트를 잘못 선언했을 때의 안내(주인 표기 누락·대체 권한·전용 판본·태그 앞자리 겹침)
  - 화면에서 일어나는 동작(이벤트 연결·조건 분기·확인창·초기화)을 잘못 표기했을 때의 안내
  - 표(그리드)의 셀·확장 주입 지점처럼 정해진 자리에만 두는 조각을 엉뚱한 위치에 놓았을 때의 안내
  - 화면 파일의 종류를 감싸는 바깥 태그와 상단 설정(메타·데이터·초기값 등)을 잘못 놓았을 때의 안내
- 위 레이아웃 마크업 형식의 안전 검사·주의 안내 문구 일본어 번역 추가 (`exceptions.layout_markup.*`, `exceptions.layout_markup_lint.*`) — 작성한 화면 파일의 문제를 일본어 로케일에서 자연스럽게 알립니다.
  - 저장하기 전 걸러 주는 안전 검사: 허용되지 않은 서버 주소 호출·외부 사이트 주소 사용·허용 목록 밖 외부 스크립트 불러오기·화면 로딩 완료를 기다릴 수 없는 데이터를 대기 대상으로 지정한 경우의 거부 안내
  - 막지는 않되 권하지 않는 마크업에 대한 주의 안내: 등록되지 않은 동작 이름·플러그인이 완전한 화면을 정의한 경우·담을 수 없는 위치에 배치·화면 크기 구간을 겹치게 설정·알림/모달을 띄우면서 표시 영역을 두지 않은 경우
- 위 레이아웃 마크업 형식을 설치할 때의 안내 문구 일본어 번역 추가 (`exceptions.layout_markup.registry_not_found`) — 작성한 화면 파일을 설치 시점에 곧바로 변환할 때, 대상 화면틀(템플릿)의 컴포넌트 구성 정보를 찾지 못한 경우 무엇을 확인해야 하는지를 일본어 로케일에서 자연스럽게 안내합니다. (설치는 소스 파일을 설치 시점에 그대로 변환해 반영하므로, 별도의 결과 파일을 두지 않습니다.)
- 화면 파일 설치·업데이트 시의 안내 문구 일본어 번역 추가 (`templates.errors.layout_validation_markup_error`, `modules.errors.layout_validation_markup_error`, `templates.layout_install_source.*`) — 작성한 화면 파일의 변환이 실패했을 때 어느 파일에서 무엇이 잘못됐는지 알리는 안내와, 화면 파일을 어느 형식 기준으로 설치할지 고르는 옵션의 안내(잘못된 값 입력·기존 형식 기준 설치로 전환)가 일본어 로케일에서 자연스럽게 표시됩니다.
- 위 마크업 형식의 주의 안내에 한 종류 추가 (`exceptions.layout_markup_lint.switch_value_not_consumed`) — 화면에서 여러 갈래로 동작을 나눌 때, 갈래를 고르는 기준값을 엔진이 읽지 않는 자리에 적으면 그 사실을 알리고 올바른 표기를 안내합니다.
- 위 마크업 형식의 주의 안내에 두 종류 추가 (`exceptions.layout_markup_lint.action_param_misplaced_key`, `exceptions.layout_markup_lint.hoist_prop_not_supported_by_template`) — 화면에서 일어나는 동작에 조건·이벤트 같은 값을 그 동작이 읽지 않는 자리에 적었을 때 그 사실과 올바른 자리를 알리고, 창(모달)의 아래쪽 버튼줄이나 제목 앞뒤 영역을 그 화면틀(템플릿)이 지원하지 않는데 사용했을 때 작성한 내용이 표시되지 않는다는 사실을 미리 알립니다.
- 위 마크업 형식에서 창(모달)을 불러오는 표기를 잘못된 자리에 적었을 때의 안내 일본어 번역 추가 (`exceptions.layout_markup.modal_src_in_node_position`) — 창을 불러오는 표기는 화면 파일이 창 목록을 선언하는 자리에서만 쓸 수 있는데, 종전에는 다른 자리에 적어도 아무 안내 없이 넘어가 화면에 창이 뜨지 않았습니다. 이제 그 사실과 옮겨야 할 자리를 일본어 로케일에서 자연스럽게 알립니다.
- 위 마크업 형식의 조각 참조 표기 안내 일본어 번역 추가 (`exceptions.layout_markup.partial_src_not_authoring`) — 작성한 화면 파일이 다른 조각을 불러올 때 결과 파일이 아니라 소스 파일을 가리키도록 안내합니다. 잘못된 표기를 적으면 어떻게 고쳐야 하는지를 일본어 로케일에서 자연스럽게 알립니다.
- 위 마크업 형식의 설명(주석) 위치 안내 일본어 번역 추가 (`exceptions.layout_markup.comment_not_attachable`, `exceptions.layout_markup.comment_hint.*`) — 작성한 화면 파일에 남긴 설명이 담길 자리가 없는 위치에 적혀 있으면, 종전에는 아무 안내 없이 사라졌습니다. 이제 그 사실을 알리고 어디로 옮겨 적어야 하는지(동작 설명은 그 동작 바로 앞, 동작이 둘 이상이면 하나로 묶은 뒤 그 앞)를 일본어 로케일에서 자연스럽게 안내합니다.
- 7.0 에서 만든 JSON 레이아웃의 깨진 조각 참조를 빈 자리로 등록할 때 남기는 경고(`exceptions.layout.include_skipped`), 레이아웃 편집기가 저장본에 이미 있던 목록 밖 컴포넌트를 알리는 경고(`exceptions.layout_markup_lint.template_component_kept`), 플러그인 레이아웃 마크업 컴파일 실패(`plugins.errors.layout_validation_markup_error`), 템플릿 레이아웃 검증 실패 요약(`templates.errors.layout_validation_validation_failed`)의 일본어 문구를 추가했습니다.

#### 화면 공통
- 공통 오류 화면 문구(`core.errors.page_load_failed`·`init_failed`·`reload`·`layout_forbidden`·`layout_not_found`) 일본어를 추가했습니다.
- 레이아웃 편집기 번들을 받지 못했을 때의 오류 화면 문구 3건(`core.errors.layout_editor_load_failed`·`layout_editor_bundle_failed`·`layout_editor_init_failed`)과 회원 언어 이름 `user.language.ja`(「日本語」)의 일본어를 추가했습니다.
- 레이아웃 스크립트를 불러오지 못했을 때 안내에 쓰는 일반 이름(`core.assets.layout_script` 「画面機能スクリプト」)의 일본어 번역을 추가했습니다.
- 입력 오류가 두 개 이상일 때 오류 안내 끝에 붙는 나머지 오류 수 문구(`validation.summary_more_error`, `validation.summary_more_errors`)의 일본어 번역을 추가했습니다. 일본어 화면의 오류 안내가 「(and 1 more error)」 대신 「(他 1 件のエラー)」로 끝납니다.

### Changed

- 여러 언어로 적는 입력칸에서 필수 언어(사이트 기본 언어)의 값을 비웠을 때의 오류 문구가 칸 이름과 언어 이름을 함께 알리도록(「:attributeの:language(:locale)の値は必須です。」) 원본과 함께 바꿨습니다. 칸 표시 이름이 없을 때 쓰는 문구(`validation.translatable.current_locale_required_unnamed`「:language(:locale)の値は必須です。」)도 추가했습니다.
- 템플릿 업데이트 때의 덮어쓰기 경고 문구를 레이아웃과 확장 조각을 함께 가리키는 표현으로 바꿨습니다.
- 편집기 빌드 파일 누락 안내(`templates.messages.editor_assets_missing`)를 한국어 원문 변경에 맞춰 다시 번역했습니다.
- 계정 잠김 안내(`auth.account_locked`·`auth.account_locked_permanently`)와 무기한 잠금 활동 로그 문구(`activity_log.description.auth_account_locked_permanently`)가 비밀번호 재설정으로도 풀 수 있음을 알리도록 고쳤습니다 — 코어가 재설정 완료 시 잠금을 풀도록 바뀌었습니다.
- 본인인증 메일 문구의 일본어 번역을 알림 템플릿 번역으로 옮겼습니다(코어 7.1.0 의 본인인증 메일 통합).

### Removed

- 코어 원문에서 사라진 레이아웃 마크업 오류 4건(`unknown_tag`·`unknown_tag_with_suggestion`·`extension_id_tag_collision`·`registry_not_found`)의 번역을 정리했습니다 — 마크업 컴파일이 템플릿과 무관해지며 쓰이지 않습니다.
- 더 이상 사용하지 않는 검사 문구를 정리했습니다 — 항목명이 바뀌었거나 검사 자체가 없어진 자리입니다.
- 방문자 통계 「적재 방식」 라벨 2종(`analytics.dispatch_mode.queue`·`.sync`)의 일본어 번역을
  지웠습니다 — 방문 기록이 언제나 요청 안에서 끝나게 바뀌어 설정 항목 자체가 없어졌습니다.
- 본인인증 메시지 기본 문구와 본인인증 메시지 관리 화면·권한(`core.admin.identity.messages.*`)용 번역 — 코어에서 그 기능이 없어졌습니다.

### Fixed

- 모듈 비활성화 경고(`modules.deactivate_warning`)의 일본어 문구가 의존하는 것이 템플릿뿐인 것처럼 「アクティブなテンプレート」라고 하던 것을 「有効化された拡張」로 바로잡았습니다(코어 원문과 같은 수정).
- 모듈·플러그인 레이아웃 검증 실패 요약(`modules.errors.layout_validation_validation_failed`, `plugins.errors.layout_validation_validation_failed`) 끝의 `: :error` 를 ko 원문에 맞춰 뺐습니다. 호출부가 더 이상 오류 문구를 넘기지 않아 일본어 화면에 `:error` 가 글자 그대로 보였습니다.
- 레이아웃 편집기 커스텀 자산 창의 바이너리 파일 안내 문구(`layout_editor.custom_assets.binary_hint`)의 치환 자리를 `:extension` 에서 `{extension}` 으로 바꿨습니다(코어 원문과 같은 수정). 화면 번역기는 `{이름}` 만 바꿔 넣어, 「このフォーマット(:extension)」처럼 자리 이름이 글자 그대로 보였습니다.
- 활동 로그의 로그인·로그아웃 설명을 관리자 경로와 나눴습니다 — 관리자 로그인·로그아웃은 「管理者ログイン」·「管理者ログアウト」(`activity_log.description.auth_admin_login`·`auth_admin_logout`), 일반 회원과 이전 기록은 「ログイン」·「ログアウト」(`auth_login`·`auth_logout`)입니다. 종전에는 일반 회원의 로그인도 「管理者ログイン」으로 보였습니다.
- 레이아웃 동시 저장 충돌 안내(`exceptions.concurrent_modification`)에서 내부 표기(`:resource`)를 빼고 버전 번호만 보이도록 바꿨습니다.
- 사이트맵 생성 시각 검증 안내(`validation.settings.sitemap_schedule_time_invalid`)가 허용 범위(00:00〜23:59)를 함께 알리도록 고쳤습니다.
- 커스텀 자산 폴더를 만들지 못했을 때의 일본어 안내가 경로만 보여 주고 사유·소유자·권한·실행 계정·조치 방법을 빠뜨리던 문제를 고쳤습니다. 이제 한국어 원문처럼 원인과 조치까지 안내합니다.
- 문자 메시지 플러그인을 쓰는 일본어 사이트에서 회원 가입 축하·비밀번호 재설정·휴면 안내·본인인증 코드 등 회원 알림의 문자·알림톡 제목과 본문이 일본어 없이 남던 문제를 수정했습니다.

## [1.0.10] - 2026-09-09

### Added

- 로그인 시도가 많아 잠시 차단될 때의 안내와, 본인인증 화면에서 로그인용 인증 요청을 처리할 수 없다는 안내의 일본어 번역을 추가했습니다.
- 레이아웃 편집기 [화면 동작] 탭의 「인증번호 확인」·「인증번호 다시 받기」 항목 이름의 일본어 번역을 추가했습니다.
- 레이아웃 편집기에서 환경설정과 연결된 항목에 표시되는 안내와 「직접 지정으로 바꾸기」·「데이터 연결로 되돌리기」 버튼의 일본어 번역을 추가했습니다.
- 레이아웃 편집기 숫자 입력 항목의 입력 자리 표시 문구의 일본어 번역을 추가했습니다.
- 레이아웃 편집기 「확장 편집」 저장이 끼워 넣은 요소를 되돌릴 수 없어 막혔을 때 표시되는 안내의 일본어 번역을 추가했습니다.

## [1.0.9] - 2026-09-06

### Added

- 화면에 필요한 파일을 불러오지 못했을 때 표시되는 안내 문구의 일본어 번역을 추가했습니다 — 안내 제목, 여러 항목이 실패했을 때의 합산 문구, [다시 시도]·[닫기] 버튼과 재시도 실패 안내가 일본어 로케일에서 표시됩니다.
- 운영자가 덧붙인 CSS·JS·글꼴·이미지를 다루는 관리 화면의 일본어 번역을 추가했습니다 — 파일 목록과 본문 편집, 파일 올리기·삭제, 관리 대상 확장 선택, 권한이 없을 때의 안내가 일본어 로케일에서 표시됩니다.
- 레이아웃 편집기 툴바에서 운영자 추가 에셋을 잠시 끄고 켜는 항목의 일본어 번역을 추가했습니다 — 추가한 파일이 화면을 깨뜨렸을 때 그 파일 없이 화면을 다시 여는 안내가 함께 표시됩니다.
- 확장을 제거할 때 운영자가 넣어 둔 파일의 사본을 보관했다는 안내의 일본어 번역을 추가했습니다 — 모듈·플러그인·템플릿 제거 결과 화면에서 보관 경로가 일본어로 표시됩니다.
- 운영자 추가 에셋의 저장·올리기·삭제가 활동 로그에 남을 때 표시되는 문구의 일본어 번역을 추가했습니다.
- 초기 화면 파일 생성이 거듭 실패할 때 관리자 대시보드에 표시되는 안내의 일본어 번역을 추가했습니다 — 폴더 권한·디스크 공간·캐시 저장소 중 어느 쪽이 원인인지에 따라 다른 안내가 일본어 로케일에서 표시됩니다.
- 리버스 프록시 뒤에서 신뢰 프록시가 지정되지 않았을 때 관리자 대시보드에 표시되는 안내의 일본어 번역을 추가했습니다.
- 사이트 설정 문제로 화면 구성 파일이 차단됐을 때 표시되는 안내 문구의 일본어 번역을 추가했습니다 — 방문자 쪽 문제가 아니라는 안내가 일본어 로케일에서 표시됩니다.
- 확장 프로그램의 스타일 묶음을 끝내 불러오지 못했을 때 안내에 표시되는 항목명의 일본어 번역을 추가했습니다 — 종전에는 그 자리에 내부 구분 이름이 그대로 보였고, 이제 「모듈 스타일」·「플러그인 스타일」에 해당하는 일본어가 표시됩니다.
- 관리자 환경설정 > 일반의 「초기 화면 정적 파일」 상태·재작성 결과 안내 문구의 일본어 번역을 추가했습니다.
- 초기 화면 파일 생성 실패 알림의 [다시 만들기] 버튼 라벨과 복구 완료 안내의 일본어 번역을 추가했습니다.
- 운영자 추가 파일을 둘 폴더를 만들지 못했을 때 표시되는 실패 사유(같은 이름의 파일이 있음·상위 폴더에 쓸 수 없음 등)와 조치 안내의 일본어 번역을 추가했습니다.

### Changed

- 코어 업데이트 완료 안내문(`settings.core_update.apply_mode_incremental_prune_hint`)의 일본어 번역을 코어 문구 변경에 맞춰 갱신했습니다 — 성공한 업데이트 뒤에는 동작하지 않는 정리 명령 안내를 걷어내고 `--prune` 재실행 안내만 남깁니다.

## [1.0.8] - 2026-08-24

### Added

- 사이트 기본 공유 이미지(og:image) 설정의 검증 속성 라벨 번역을 추가했습니다.

## [1.0.7] - 2026-08-22

### Added

- 아웃바운드 프록시 설정의 검증 메시지와 항목명 일본어 번역을 추가했습니다 (`settings.outbound_proxy_*`, `attributes.outbound_proxy*`).
- 아웃바운드 프록시 연결 테스트 결과 안내 문구의 일본어 번역을 추가했습니다 (`settings.outbound_proxy_test_*`).
- 브라우저가 지원 범위보다 오래되어 화면 구성 스크립트를 실행하지 못한 경우의 안내 문구 일본어 번역을 추가했습니다 (`errors.bootstrap.incompatible_title`, `errors.bootstrap.incompatible_message`).

### Changed

- 언어팩 관리(조회·설치·활성화·비활성화·제거·업데이트 확인·업데이트·캐시 갱신·manifest 미리보기) 실패 안내에서 오류 원문 노출(`:error`)이 제거된 것에 맞춰, 해당 실패 문구의 일본어 번역을 갱신했습니다 (`language_packs.*_failed`).

## [1.0.6] - 2026-08-19

### Changed

- 회원 관리(생성·수정·삭제·탈퇴) 실패 안내에서 오류 원문 노출(`:error`)이 제거된 것에 맞춰, 해당 실패 문구의 일본어 번역을 재시도 안내 문구로 갱신했습니다 (`user.create_failed`, `user.update_failed`, `user.delete_failed`, `user.withdraw_failed`).
- S3 리전 검증 메시지를 목록 선택 안내에서 형식 안내(소문자 영숫자·하이픈, R2 는 `auto`)로 개정했습니다.

### Added

- 검색엔진 드라이버 라벨 일본어 번역을 추가했습니다 (`settings.drivers.search.*`) — 환경설정 > 드라이버 탭의 검색엔진 선택지가 일본어 로케일에서 표시됩니다.
- S3 호환 스토리지 설정 신설 항목(엔드포인트 URL·Path-style 주소)과 리전 형식 안내의 검증 메시지 일본어 번역 추가 (`validation.settings.s3_endpoint_*`, `s3_use_path_style_boolean`, `s3_region_*`) — 드라이버 설정 저장 시 오류 안내가 일본어 로케일에서 자연스럽게 표시됩니다. (#99 @lyg-kaban 님께서 제보해주셨습니다.)
- 드라이버 사용 불능 안내 문구 일본어 번역 추가 (`validation.settings.driver_unusable`, `settings.driver_unusable_*`, `settings.s3_adapter_missing`) — 필요한 라이브러리·PHP 확장이 없는 드라이버를 저장·테스트할 때의 사유 안내가 일본어 로케일에서 표시됩니다.
- 웹소켓 서버(백엔드 발송용) endpoint 연결 실패 안내 일본어 번역 추가 (`settings.websocket_server_test_failed`).
- 공개 자산 스토리지(공개 이미지 직접 URL 서빙) 설정의 드라이버 라벨과 검증 메시지 일본어 번역을 추가했습니다. 환경설정 > 드라이버 탭의 새 설정이 일본어 로케일에서 자연스럽게 표시됩니다. (#100 @lyg-kaban 님께서 건의해주셨습니다.)
- 설정 항목 단위 저장의 값 형식 안내 일본어 번역을 추가했습니다 (`validation.setting.value.*`) — 켜기/끄기·숫자 설정에 맞지 않는 값을 저장할 때의 안내가 일본어 로케일에서 표시됩니다.
- 슈퍼 관리자 계정·역할 수정 상한 및 권한 부여 상한 위반 시 표시되는 예외 메시지(`cannot_modify_super_admin`, `cannot_grant_unheld_permission`, `cannot_modify_protected_role`)의 일본어 번역을 추가했습니다.
- 레이아웃 저장 시 위험 표현식·외부 리소스 URL 거부 안내(`layout.dangerous_expression`, `layout.external_resource_url`)의 일본어 번역을 추가했습니다.
- 고아 첨부 정리 설정의 검증 메시지와 항목명 일본어 번역을 추가했습니다 (`validation.settings.orphan_*`) — 환경설정 > 업로드의 자동 정리·보존기간을 잘못 저장할 때의 안내가 일본어 로케일에서 항목 이름과 함께 표시됩니다.
- 데이터베이스 백업 미제공 안내 문구의 일본어 번역을 추가했습니다 (`settings.database_backup_unavailable`).
- 셸 예약 작업 허용목록에 인터프리터를 등록했을 때 인라인 명령 실행·안전하지 않은 스크립트 경로를 거부하는 안내 문구의 일본어 번역을 추가했습니다 (`validation.schedule_command.shell_interpreter_denied`).

### Removed

- 참조처가 사라진 S3 리전 선택 검증 메시지(`validation.settings.s3_region_required`)를 원본(ko/en)과 함께 정리했습니다.

### Fixed

- 범용 입력 항목의 검증 문구가 특정 화면 전용 이름(SMTP 비밀번호·기본 언어·기본 통화 등)으로 표시되던 문제를 수정했습니다 — 전역 라벨을 범용 문구로 되돌리고 SMTP·사용자 목록 등 도메인 전용 라벨을 별도 키로 분리했습니다. (#113 @Tuwasduliebst 님께서 제보해주셨습니다.)

## [1.0.5] - 2026-08-10

### Added

- 자산 파일 주소 방식 확인·전환 명령(`g7:asset-url-mode`) 출력 문구 일본어 번역 추가 (`asset_url_mode.*`) — 현재 방식과 서버 진단 안내, 전환 결과 메시지가 일본어 로케일에서 자연스럽게 표시됩니다.
- 데이터베이스 계정 설정 오류 안내 화면의 문구 일본어 번역 추가 (`database_credential.*`) — 최고 권한 계정을 사용하거나 사용자명이 비어 있을 때 표시되는 안내와 복구 방법이 일본어 로케일에서 자연스럽게 표시됩니다.
- 사이트맵 생성이 실패했을 때 표시되는 안내 문구 일본어 번역 추가 (`exceptions.seo.*`) — 사이트맵 파일을 저장하지 못하거나 압축에 실패한 경우의 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- 사이트맵 재생성 예약·준비 중·생성 실패 안내 문구 일본어 번역 추가 (`seo.sitemap_*`) — 재생성을 예약했을 때, 아직 준비 중일 때, 생성에 실패했을 때의 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- SEO 설정의 사이트맵 분할 기준·압축·수집기 상한과 SEO/사이트맵 캐시 유지 시간 항목의 검증 안내 문구 일본어 번역 추가 (`validation.settings.*`) — 잘못된 값을 입력했을 때의 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- SEO 설정의 사이트맵 다국어 대체 링크(hreflang) 항목의 검증 안내 문구 일본어 번역 추가 (`validation.settings.sitemap_hreflang_enabled_boolean`) — 잘못된 값을 입력했을 때의 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- 관리자 사이트맵 수동 재생성 완료·실패 알림 템플릿 일본어 번역 추가 (`sitemap_regenerated`, `sitemap_regenerate_failed`) — 재생성을 실행한 관리자가 받는 앱 내 알림·메일이 일본어 로케일에서 자연스럽게 표시됩니다.
- 알림 채널 선택 항목의 검증 안내 문구 일본어 번역 추가 (`validation.notification_channel.*`) — 사용할 수 없는 알림 채널을 선택했을 때의 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- 계정이 무기한 잠겼을 때의 로그인 안내와 관리자 잠금 해제 안내, 그리고 해당 활동 기록 문구의 일본어 번역 추가.
- 허용되지 않는 파일 형식을 업로드했을 때의 안내 문구 일본어 번역 추가.
- 확장 식별자·메뉴 역할·활동 로그 검색 조건의 안내 문구 일본어 번역 추가 — 잘못된 값을 입력했을 때의 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- 모듈·플러그인 파일 업로드 시 허용되지 않는 파일 형식 안내 문구 일본어 번역 추가.
- 플러그인을 GitHub 주소 또는 ZIP 파일로 설치할 때의 입력 검증 안내 문구 일본어 번역 추가 — 주소 형식이 잘못됐거나 ZIP 이 아닌 파일을 올렸을 때, 파일 용량을 초과했을 때의 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- 회원가입 검증 메시지의 휴대폰·전화번호 항목(`validation.auth.mobile.*`, `validation.auth.phone.*`) 일본어 번역 추가 — 회원가입 시 연락처 형식 오류 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- 환경설정 저장 시 오류 안내에 나오는 항목 이름의 일본어 번역 추가 — 보안·업로드·SEO·고급·드라이버 등 각 설정 항목이 내부 식별자 대신 일본어 항목명으로 표시됩니다.
- 로그인 2단계 인증 안내(인증번호 발송·불일치·요청 만료)와 인증번호 입력 검증 문구의 일본어 번역 추가.
- 검색 인덱스 점검·재생성(`search:index`) 화면 문구 일본어 번역 추가 — 판정 등급(정상/부분적/미반영/판정불가), 점검 결과 표, 재생성 확인·경고 문구가 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 버전 이력의 "더 보기" 버튼과 변경내용이 너무 클 때의 안내 문구 일본어 번역 추가.
- 버전 목록을 한 번에 몇 개까지 가져올지 정하는 값의 입력 안내 문구 일본어 번역 추가.
- 통신이 끊겼을 때 표시되는 네트워크 오류 안내 문구 일본어 번역 추가 — 종전에는 내부 식별 문구가 영문 그대로 노출됐습니다.
- 목록·검색의 총 건수 정확도 안내 문구(`pagination.*`) 일본어 번역 추가 — 총 건수를 상한까지만 센 경우의 "N건 이상" 표기와 검색어를 좁히라는 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- 검색 결과 건수 안내와 검색어 구체화 안내(`search.results_found_at_least`, `search.refine_query_hint`) 일본어 번역 추가.
- 페이지 번호 상한 초과 시의 검증 오류 문구(`validation.page_max`) 일본어 번역 추가.
- 예약 작업에 등록할 수 없는 Artisan 명령·옵션을 안내하는 문구 일본어 번역 추가 — 왜 등록이 거부됐는지(허용 목록 밖 / 형식 오류 / 허용되지 않은 옵션 / 추가 인자 불가)가 사유별로 표시됩니다.
- 언어팩 설치 시 거부 사유를 안내하는 문구 일본어 번역 추가 — 허용되지 않는 파일 형식, 번역 배열이 아닌 PHP 파일(줄 번호 포함), 심볼릭 링크, 그리고 설치 직후 활성화에 필요한 권한 안내입니다.
- 환경설정 고급 탭의 목록 상한 항목명(총 건수 집계 상한·페이지 번호 상한) 일본어 번역 추가 — 값이 범위를 벗어났을 때의 안내에 내부 식별자 대신 항목명이 표시됩니다.
- 공통 응답 메시지 일본어 번역 추가 (`common.created`·`common.updated`·`common.deleted`) — 생성·수정·삭제 성공 응답이 일본어 로케일에서 번역문으로 표시됩니다.
- 본인인증 정책 삭제 제한 안내 메시지 일본어 번역 추가 (`identity.errors.cannot_delete_system_policy`) — 시스템이 선언한 정책은 삭제할 수 없다는 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- 개발자 도구 응답 문구 일본어 번역 추가 — 디버그 모드 접근 거부, 연결 확인, 덤프 데이터 없음 안내, 데이터 삭제 완료 안내가 일본어 로케일에서 번역문으로 표시됩니다. 종전에는 사이트 언어와 무관하게 항상 한국어로만 나왔습니다.

### Changed

- PHP 파일 위치 안내 문구를 실제 허용 위치(`backend/{언어코드}/{그룹}.php`)를 알려주도록 다듬었습니다.

### Removed

- 더 이상 표시되지 않는 코드 패턴 경고 문구를 제거했습니다 — 같은 상황에서 어느 줄이 문제인지 알려주는 안내로 대체됐습니다.

## [1.0.4] - 2026-07-16

### Added

- 화면 구성에 필요한 스크립트를 끝내 불러오지 못했을 때 표시되는 안내 문구 일본어 번역 추가 (`errors.bootstrap.*`) — 네트워크 문제로 페이지를 열지 못한 경우의 안내와 새로고침 버튼이 일본어 로케일에서 자연스럽게 표시됩니다.
- 내부 네트워크 주소 호출 차단 관련 안내 문구 일본어 번역 추가 (`validation.outbound_url.*`, `schedule.url_not_public`, `language_packs.errors.download_url_not_public`, `settings.websocket_invalid_host`) — 예약 작업·언어팩 설치·웹소켓 설정에서 내부 주소가 거부될 때의 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- 아직 공개하지 않은 예약 작업 기능의 쉘·Artisan 명령 실행 제한 안내 문구 일본어 번역 추가 (`schedule.shell_not_allowed`, `schedule.artisan_not_allowed`, `validation.schedule_command.*`) — 향후 정식 공개에 대비한 것으로, 허용되지 않은 쉘 명령이나 위험한 Artisan 명령이 거부될 때의 안내가 일본어 로케일에서 자연스럽게 표시됩니다.

## [1.0.3] - 2026-07-11

### Added

- vendor-bundle 빌드 결과 반영 실패 안내 메시지 일본어 번역 추가 (`exceptions.vendor.bundle_build_promote_failed`) — 빌드 산출물을 최종 경로로 원자적 교체하는 데 실패했을 때의 안내가 일본어 로케일에서 자연스럽게 표시됩니다.

## [1.0.2] - 2026-07-08

### Added

- 코어 업데이트 파일 적용 방식 안내 메시지 일본어 번역 추가 (`settings.core_update.apply_mode_incremental`·`apply_mode_incremental_prune_hint`·`apply_mode_prune`·`apply_mode_fallback`) — 코어가 실제 변경한 파일만 적용하는 기본 방식·`--prune` 전체 덮어쓰기·백업 부재 회귀 안내가 일본어 로케일에서 자연스럽게 표시됩니다.

## [1.0.1] - 2026-07-03

### Added

- 설정 복원 관련 안내 메시지 일본어 번역 추가 (`settings.backup_path_required`·`restore_success`·`restore_failed`·`restore_error`) — 백업 경로 미입력 안내와 설정 복원 성공/실패 결과가 일본어 로케일에서 자연스럽게 표시됩니다.
- 훅 매핑 캐시 관리 안내 메시지 일본어 번역 추가 (`hooks.cache_generated`·`cache_cleared`·`cache_absent`) — 부팅 성능을 위한 훅 캐시 생성·삭제 결과가 일본어 로케일에서 자연스럽게 표시됩니다.

## [1.0.0] - 2026-07-01

### Added

- 비회원 알림 채널 차단 안내 메시지 일본어 번역 추가 (`notification.channel_guest_not_allowed`) — 비회원 발송을 허용하지 않는 채널(사이트내 알림 등)로 발송이 건너뛰어질 때의 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 "요소 ID" 컨트롤의 데이터 칩 연동 안내 문구 일본어 번역 추가 (`layout_editor.core_props.id.add_data` / `binding_hint`) — 반복 목록 항목에 고유 ID 를 부여하는 데이터 칩 안내가 일본어 로케일에서 표시됩니다.
- 레이아웃 편집기 "조건에 따라 분기" 동작 라벨 일본어 번역 추가 (`layout_editor.action_recipe.conditions.*`) — 동작 추가 목록의 분기 동작과 분기별 실행조건·동작·추가/삭제·순서이동 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.

## [1.0.0-beta.4] - 2026-06-14

### Added

- 관리자 대시보드 "최근 알림" 위젯 백엔드 응답 메시지 일본어 번역 추가 (`dashboard.recent_notifications_loaded`·`recent_notifications_failed`) — 최근 발송 알림 조회 성공/실패 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 검색엔진 설정에서 확장 제공 SEO 자동값 연결 칩 안내 문구 일본어 번역 추가 (`layout_editor.page_settings.seo.auto_chip_source`·`auto_chip_replace`) — 확장이 제공하는 공유 이미지·제목 등의 데이터 출처 표시와 "다른 데이터로 변경" 동작이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 [화면 동작] 탭 동작 입력칸 친화화 신규 라벨 일본어 번역 추가 (`layout_editor.action_param.*` 4건 + `layout_editor.init_actions.base_readonly_hint`) — 동작 입력칸의 값·이름 placeholder, "값 추가" 버튼, 공통 레이아웃 동작 읽기 전용 안내가 일본어 로케일에서 표시됩니다.
- "모달 열기" 동작 대상 선택칸 placeholder 일본어 번역 추가 (`layout_editor.recipe.modal_placeholder`).
- 이미 식으로 작성된 복잡한 값의 친화 편집 불가 안내 문구 일본어 번역 추가 (`layout_editor.value_tree.raw_expression_hint`).
- 레이아웃 편집기 [화면 동작] 탭의 본인인증 대상 입력칸·실패 처리 안내 신규 라벨 일본어 번역 추가 (`layout_editor.action_param.identity_target_*`·`param_on_error`) — 본인인증 동작의 이메일/전화 대상 지정과 실패 시 처리 입력이 일본어 로케일에서 표시됩니다.
- 본인인증 정책 우선순위 동률 차단 안내 문구 일본어 번역 추가 (`identity_policy.priority_duplicate`) — 같은 적용 위치에 동일 우선순위의 활성 정책을 저장하려 할 때의 안내가 일본어 로케일에서 표시됩니다.

### Removed

- 제거된 "공통 레이아웃에서 수정" 라벨(`layout_editor.init_actions.edit_in_base`)의 일본어 번역을 정리했습니다.

## [1.0.0-beta.3] - 2026-05-22

### Changed

- 레이아웃 편집기 동작 목록 순서 변경 라벨을 끌어서 순서 변경으로 통일 (`layout_editor.action_list.drag_reorder` 추가, `layout_editor.{action_list,init_actions}.{move_up,move_down}` 제거) — 동작 순서를 ▲▼ 버튼 대신 손잡이를 끌어 바꾸도록 통일하면서, 끌기 손잡이 안내 문구가 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 요소 연결(영역 선택)·검색엔진 데이터 선택 안내 문구 일본어 번역 추가 (`layout_editor.target_picker.needs_id`·`layout_editor.page_settings.seo.data_sources_hint`) — 직접 ID를 부여한 요소만 연결 대상으로 고를 수 있다는 안내와, 검색엔진 변수·구조화 데이터가 참조할 데이터 선택 안내가 일본어 로케일에서 자연스럽게 표시됩니다.

### Added

- 레이아웃 편집기 폼 항목 편집 필드 캡션 일본어 번역 추가 (`layout_editor.list_editor.{item_label,item_placeholder}`) — 폼 속성 편집 목록에서 각 항목의 라벨/안내 문구 입력란 위 캡션이 일본어 로케일에서 자연스럽게 표시됩니다.

- 레이아웃 편집기 라우트 트리 버전 배지·슬롯 영역 라벨 일본어 번역 추가 (`layout_editor.chrome.route_tree.badge.version_tooltip`·`layout_editor.preview.slot_area_label`) — 좌측 트리의 현재 저장 버전 배지 툴팁과 공통 레이아웃 편집 캔버스의 "콘텐츠 영역" 슬롯 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 별도 편집 모드 + 확장 주입 시각 편집 라벨 일본어 번역 추가 (`layout_editor.chrome.route_tree.group.extension`·`layout_editor.chrome.route_tree.badge.{extension_point,overlay,priority,inactive}`·`layout_editor.property_modal.injected_props.*`) — 라우트 트리의 "확장 주입" 그룹·확장 타입/우선순위/비활성 배지와, 호스트 노드 속성 모달의 "확장이 주입한 속성" 섹션 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 속성 패널 텍스트 다국어 위젯·데이터 소스 라벨 일본어 번역 추가 (`layout_editor.prop_i18n.*`·`layout_editor.data_sources.field.label_key*` 등) — 안내 문구·라벨 등 속성 텍스트를 언어별로 편집하는 위젯과 데이터 소스 표시 명칭 입력 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 데이터 연결 라벨 일본어 번역 추가 (`layout_editor.binding.*` — 데이터 연결 섹션·검색·연결 상태·shape(단일값/배열)·필수 표시 등) — 컴포넌트 속성을 데이터소스/상태에 연결할 때의 검색형 피커 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 표(Table) 빌트인 편집기 라벨 일본어 번역 추가 (`layout_editor.table_editor.{title,cell_text,cell_class_placeholder,move_col_left,move_col_right,structural_cell,grid_invalid,select_hint}`) — 속성 탭에서 표의 행/열 추가·삭제·이동, 셀 병합/해제, 셀 테두리, 셀 텍스트 편집 라벨과 그리드 정합성 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 표 캔버스 인플레이스 편집 라벨 일본어 번역 추가 (`layout_editor.table_inplace.*` — 셀 선택·행/열 추가·삭제·이동·병합·해제·영역 선택·테두리 일괄 등) — 캔버스에서 표를 직접 편집할 때의 어포던스 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 표 셀 배경색·내부 여백 컨트롤 라벨 일본어 번역 추가 (`layout_editor.table_editor.{cell_fill,cell_fill_none,cell_fill_custom,cell_padding,cell_padding_custom}`) — 셀 배경색(없음/프리셋/직접 선택)과 내부 여백(단계/직접 px) 컨트롤 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 표 셀 색상 라이트/다크 컨트롤 라벨 일본어 번역 추가 (`layout_editor.table_editor.{cell_color,dark_free_color_hint}`) — 셀 테두리·배경 색상의 라이트/다크 단일 공용 탭 라벨과 다크 모드 자유색 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 동작 탭 이벤트 명칭 일본어 번역 추가 (`layout_editor.action.event.*` — 버튼 클릭·항목 추가/삭제·언어 변경·정렬 변경 등 15종) — 동작 탭 이벤트 슬롯 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 라우트 트리 검색·템플릿 전환 라벨 일본어 번역 추가 (`layout_editor.chrome.route_tree.{search_placeholder,search_clear,search_no_results}`·`layout_editor.chrome.toolbar.switch_template`) — 좌측 화면/라우트 패널의 검색 입력칸과 상단 툴바의 템플릿 전환 드롭다운 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 데이터 정의 빌트인 편집기 라벨 일본어 번역 추가 (`layout_editor.array_editor.number_list_placeholder`·`layout_editor.cell_tree_editor.*`) — 차트 데이터셋의 수치 목록 입력 안내와 카드 그리드 중첩 컬럼/셀 트리 편집 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 텍스트 데이터 연결 라벨 일본어 번역 추가 (`layout_editor.inline_binding.*`·`layout_editor.translation.{token_mismatch,placeholder_mismatch,placeholder_locked}`) — 텍스트에 박힌 데이터를 조각 단위로 교체/해제/추가하는 [속성] 탭 영역과, 번역 시 데이터 자리표시 보호 안내 메시지가 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 버전 기록·미리보기 라벨 일본어 번역 추가 (`layout_editor.version_history.*`·`layout_editor.preview_action.*`·`layout_editor.chrome.toolbar.{previewing,version_history}`) — 툴바 버전 기록 모달(버전 목록·복원·비교 diff)과 실데이터 미리보기 버튼 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 확장 편집·미리보기 검증 메시지 일본어 번역 추가 (`validation.layout_extension.*`)
- 모듈·플러그인 업데이트 커맨드의 레이아웃 전략 안내 메시지 일본어 번역 추가
- 코어 프론트엔드 다국어 자원 일본어 번역 추가 (`core.errors.*`) — 템플릿 엔진 에러 메시지가 일본어 로케일에서 일본어로 노출됩니다.
- 레이아웃 편집기 셸 일본어 번역 추가 (`layout_editor.chrome.*`) — 툴바·라우트 트리·진입 FAB·권한 거부·dirty guard·캔버스 placeholder 가 일본어 로케일에서 자연스럽게 표시됩니다.
- 템플릿 자산 서빙 메시지 일본어 번역 추가 (`templates.messages.editor_*`, `templates.messages.language_*`) — 편집기 자산 매니페스트·다국어 데이터 응답 메시지가 일본어로 노출됩니다.
- 레이아웃 편집기 낙관적 잠금 안내 일본어 번역 추가 (`exceptions.concurrent_modification`, `validation.layout(.layout_extension).expected_lock_version.*`) — 코드 편집기 ↔ 레이아웃 편집기 동시 저장 충돌 시 사용자 안내 메시지가 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 chrome 일본어 번역 추가 (`layout_editor.{palette,insertion,context_menu,overlay,save}.*`) — 요소 추가 팔레트·컨텍스트 메뉴·오버레이 어포던스·저장 안내·동시 저장 충돌 안내 모달이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 여백 방향·정렬 박스 해제·표 라벨 일본어 번역 추가 (`layout_editor.control.spacing.*`, `layout_editor.flex.unmake_flex`, `layout_editor.palette.table.*`) — 여백 측별 편집(일괄/개별·상하좌우)·정렬 박스 해제·표 팔레트 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 페이지 상태 토글 라벨 일본어 번역 추가 (`layout_editor.toolbar.state`) — 캔버스 툴바의 페이지 상태 드롭다운 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 반복 항목 편집 모드 라벨 일본어 번역 추가 (`layout_editor.chrome.toolbar.{exit_iteration_item_edit,mode_badge.iteration_item}`, `layout_editor.overlay.edit_iteration_item`) — 반복 영역의 "반복 항목 편집" 진입·종료·모드 배지가 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 스타일 탭 색 모드·디바이스별 편집 라벨 일본어 번역 추가 (`layout_editor.property_modal.scope.*`, `layout_editor.property_modal.dark_code_only`, `layout_editor.toolbar.color_scheme_*`) — 라이트/다크·기본값/PC/태블릿/모바일·커스텀 크기 세부탭, 기본값 초기화, 다크 읽기전용 안내, 프리뷰 색상 테마 토글이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 색 컨트롤 다크 프리셋 안내 일본어 번역 추가 (`layout_editor.property_modal.dark_preset_only`, `layout_editor.property_modal.scope.reset_to_base`) — 다크 모드에서 자유 색 대신 프리셋 색을 고르라는 안내와 기본값 초기화 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 속성 탭 선택지 목록 편집 라벨 일본어 번역 추가 (`layout_editor.list_editor.{option_value,option_label,bound_degraded}`) — 속성 탭에서 선택지(options) 배열을 값·라벨로 편집하는 입력 라벨과, 데이터에 연결된 목록의 "코드 편집" 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 목록 빌트인(자식 항목 편집) 라벨 일본어 번역 추가 (`layout_editor.list_editor.{items_title,item_text,new_item,add_child,no_child_component}`) — 목록/컨테이너 컴포넌트(Ul/Ol/Nav/Form/Li)의 자식 항목 추가·텍스트 편집 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 겹친 부모 선택 라벨 일본어 번역 추가 (`layout_editor.overlay.select_parent`) — 부모/자식 크기가 같아 겹친 경우 부모 요소를 선택하는 타입 칩 툴팁이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 커스텀 다국어 키 검증 메시지 일본어 번역 추가 (`validation.custom_translation.*`) — 인라인 편집으로 등록하는 동적 다국어 키의 입력 검증 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- 환경설정 로그 드라이버·드라이버 조건부 필수·드라이버 필드명 검증 메시지 일본어 번역 추가 (`validation.settings.{log_*,*_required}`, `validation.attributes.*`) — 로그/스토리지/캐시/세션/웹소켓 드라이버 설정 입력 검증 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 다국어 인라인 편집·콘텐츠 로케일 전환·서식 툴바·번역 탭 라벨 일본어 번역 추가 (`layout_editor.{locale,inline_edit,translation}.*`) — 콘텐츠 언어 전환 토글, 더블클릭 인라인 편집 힌트·서식 툴바(굵기/기울임/밑줄/정렬/크기/색상), 속성 모달 번역 탭의 로케일별 일괄 편집 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 커스텀 다국어 키 관리 모달 라벨 일본어 번역 추가 (`layout_editor.chrome.toolbar.translations`, `layout_editor.translation_manager.*`, `validation.custom_translation.ids.*`) — 상단 🌐 다국어 버튼, 키 목록·상태 필터(전체/사용중/미사용)·미사용 배지·번역 일괄 편집·삭제/일괄 삭제 안내와 일괄 삭제 입력 검증이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 디바이스 분기 편집 라벨 일본어 번역 추가 (`layout_editor.device.portable`·`layout_editor.context_menu.{separate_branch*,merge_branch*,device_portable}`·`layout_editor.overlay.jump_device*`·`layout_editor.property_modal.{scope.device_portable,branch_badge}`) — 디바이스 토글의 "모바일+태블릿" 구간, 디바이스 전용 구성 분리/해제·다른 디바이스 구성으로 이동 버튼과 안내, 특정 디바이스 전용 구성 안내 배지가 일본어 로케일에서 자연스럽게 표시됩니다.

## [1.0.0-beta.2] - 2026-05-12

### Added

- 본인인증 활동 로그 액션 라벨 일본어 번역 추가 (`verify`, `verify_failed`)

### Changed

- 본인인증 관리자 권한 시드를 코어의 조회/수정 분리 정책에 맞춰 갱신
  - `core.admin.identity.manage` → `core.admin.identity.providers.update`
  - `core.admin.identity.policies.manage` → `core.admin.identity.policies.update`
  - `core.admin.identity.providers.read`, `core.admin.identity.policies.read` 신설
- 코어 최소 요구 버전을 `>=7.0.0-beta.5` 로 상향 (신 권한 키가 코어 beta.5 시드에 의존)

## [1.0.0-beta.1] - 2026-05-11

### Added

- 코어의 일본어 번들 언어팩 초기 제공
