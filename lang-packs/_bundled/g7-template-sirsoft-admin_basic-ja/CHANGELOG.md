# Changelog

이 언어팩의 모든 주요 변경사항을 기록합니다.
형식은 [Keep a Changelog](https://keepachangelog.com/ko/1.1.0/)를 따르며,
[Semantic Versioning](https://semver.org/lang/ko/)을 준수합니다.

## [1.2.3] - 2026-12-26

### Added

- 템플릿 상세 창의 「호환성 점검」과 업데이트 뒤 점검 안내 문구(`templates.compat.*`)의 일본어 번역을 추가했습니다.
- 업데이트 탭의 서명 확인 방식·검증 불가 배지, 실패 화면의 「미서명으로 계속해 다시 시작」·차단 설정 바로가기·「바뀐 것 없음」 안내, 보안 탭의 순수 PHP 서명 확인 안내, 확장 업데이트 미리보기의 패키지 서명 줄(`package_integrity.*`·`settings.core_update.*`·`settings.security.extension_trust.compat_info`·`extension_update.integrity_*`)의 일본어 번역을 추가했습니다.
- 서명 확인을 설정으로 끈 서버의 차단 안내(`package_integrity.blocked_hint_unverifiable_disabled`)와 설정으로 순수 PHP 확인을 고른 서버의 안내(`settings.security.extension_trust.compat_forced_info`)의 일본어 번역을 추가했습니다.
- 레이아웃 편집기 「상태」 고르개의 쇼핑몰 환경설정 「개인결제」 탭 상태 이름(`editor.state.tab.personal_payment` 「個人決済タブ」)의 일본어 번역을 추가했습니다.
- 보호된 언어팩의 잠긴 까닭(`language_packs.messages.protected_hint`)의 일본어 번역을 추가했습니다.
- 역할 일괄 제거에서 본인의 관리자 역할이 제외된 사유의 일본어 번역을 추가했습니다.

### Changed

- 항목 창의 날짜 제한 「오늘 이후」를 오늘을 뺀다는 뜻이 드러나는 「今日より後」로 바꾸고, 가장 늦은 날에 쓰는 「今日より前」을 추가했습니다.
- 서명 파일 이름 안내를 `<ZIP이름>.sig.json`, 없으면 `<.zip 을 뺀 이름>.sig.json` 기준으로 고치고, 업데이트 안내 명령에서 `sudo` 를 뺐습니다. 안내 창의 명령 위 주석(`settings.info.update_guide_cmd_comment`)도 관리자 권한 실행 권장 대신 앱 루트에서 실행한다는 안내로 바꿨습니다.


## [1.2.2] - 2026-12-11

### Added

- 모듈·플러그인 관리 화면의 캐시 미생성 경고(`extensions.bootstrap_cache_banner.*`) 문구의 일본어 번역을 추가했습니다.
- 방문자 통계의 「지난 12개월」·「전체 기간」 프리셋(`presets.12m`·`all`), 「추이 표」(`trend_table.*`), 「사용자 화면에 현재 접속자 수 표시」 설정(`public_online`·`public_online_hint`), 방문자 상세 「마지막으로 화면을 본 시각」(`visitor_detail.visit_info.last_seen`) 문구의 일본어 번역을 추가했습니다.
- 환경설정 › 업로드의 썸네일 비우기 확인 창(`purge_modal.*`)과 원천·범위별 비우기 줄 문구(`storage.source_*`·`scope*`·`modal_label`)의 일본어 번역을 추가했습니다.
- 대시보드 구역 바로가기 탭(`dashboard.tabs.*`)·「회원 현황」 구역(`dashboard.members.*`)·회원 현황 요약 칸(`users.summary.*`)과 편집기 데이터 소스 이름(`data_source.dashboard_user_graph`·`dashboard_recent_users`)의 일본어 번역을 추가했습니다.
- 레이아웃 편집기에서 페이지 모듈 「화면 노출」 관리 화면을 열 때 상태 전환기에 보이는 상태 이름(올린 항목 있음·없음, 상한에 닿음, 등록되지 않은 위치, 창 세 개)의 일본어 번역을 추가했습니다.
- 관리자 템플릿 1.2.2 의 새 문구 일본어 번역을 추가했습니다 — 회원가입 카드(가입 추가 역할·가입 금지 메일 도메인·중복 확인 요청 제한), 접근 제한 카드(접근 차단 IP·차단 우선 안내·입력 형식 안내), 회원 항목 편집 창의 휴대폰 중복 금지 안내.
- 환경설정 > 회원 탭의 「프로필 공개」「프로필 이미지」 구획, 표시 이름 「최대 글자 수」 칸, 회원 항목 창의 「공개 프로필 노출」 도움말, 회원 상세의 「프로필 공개」 배지 문구의 일본어 번역을 추가했습니다.
- 업로더 첨부 설명 칸(`attachment.description_placeholder`·`description_label`)과 레이아웃 편집기 컨트롤(본문 링크 rel 정리·파일 설명 칸) 문구의 일본어 번역을 추가했습니다.
- 방문자 통계 검색어 삭제 확인 창(`analytics.label_delete.*`·`modal_label.analytics.label_delete_modal`), 환경설정 › 방문자 통계의 「인기검색어 노출 금지어」·「사용자 화면 인기검색어 표시」·「검색어 집계 보존」 문구, 편집기 데이터 소스 이름(`data_source.analytics_label_count`)의 일본어 번역을 추가했습니다. 범위 라디오와 본문은 집계·원본 검색 기록과 그 검색어가 주소에 실린 검색 화면의 페이지 기록까지 지운다고 적었습니다. — 집계만 지우면 재집계가 원본에서 되살리므로 원본까지 함께 지웁니다.
- 확장 업데이트 결과 창의 경고 단계 이름 「설정 병합」(`settings_refresh`)의 일본어 번역을 추가했습니다.

### Changed

- 접근 제한 카드의 일본어 문구를 와일드카드·차단 목록 지원에 맞게 고쳤습니다 — IP 입력 칸 안내(`settings.security.ip_restriction.ip_placeholder`)에 와일드카드 예시(`10.1.2.*`)를 더하고, 스위치 설명(`enabled_desc`)에 접근 차단 IP 도 이 스위치를 따른다는 문장을 더했습니다.
- 회원가입 추가 역할을 쓸 수 없을 때의 안내(`settings.security.registration.extra_role_unusable`)가 「관리자 권한이 부여되지 않았는지」로 뜻이 반대로 번역돼 있던 것을 「부여되었는지」로 바로잡았습니다.
- 썸네일 저장소 안내(`storage.desc`) 일본어 번역을 원천별 비우기에 맞게 고쳤습니다.

### Removed

- 하나로 합친 썸네일 「전체 비우기」 확인 창의 문구(`purge_all_modal.*`) 번역을 뺐습니다.

빌드 스크립트의 번역 API 를 쓸 수 없어 이번 문구는 세션이 같은 팩의 기존 표현에 맞춰 직접 번역했습니다.


## [1.2.1] - 2026-11-27

### Added

- 메뉴 관리 아이콘 칸의 탭·미리보기·직접 입력·업로드·SVG 코드 안내 문구(`admin.menus.icon_field.*`)와 확장 작업 결과 창의 「메뉴 아이콘」 단계 이름(`extensions.lifecycle_warnings.steps.menu_icon`)의 일본어 번역을 추가했습니다.
- 본인인증 정책 창의 「사용자 지정」 범위·확장 지점 선택 문구의 일본어 번역을 추가했습니다.
- 환경설정 › 업데이트 탭의 진행 중 선택 창(새로 들어온 공식 번들 배치·업데이트할 번들 확장·언어팩 선택, `admin.settings.core_update.selection.*`) 문구의 일본어 번역을 추가하고, 「번들 확장·언어팩 함께 업데이트」·확장별 레이아웃 안내 문구(`together_bundled_hint`·`layout_per_extension_hint`) 번역을 새 동작에 맞게 고쳤습니다.
- 환경설정 › 업데이트 탭 진행 화면의 「지금 처리 중」·번들 항목 위치 문구(`admin.settings.core_update.now_processing`·`current_item_position`)와 단계 안 진행 수치(`step_progress.*` — 파일·항목·작업 수, 「n개 확인」)의 일본어 번역을 추가했습니다.
- 환경설정 › 업데이트 탭의 결과 요약·번들 실패 표(`result.*`)·복구 안내(`recovery.*`)·점검 모드 남음 경고(`maintenance_left_on`)·되돌리는 중(`rolling_back_*`)·끊김 대기·자동 멈춤·다른 관리자 표시(`live.*`)·선택 충돌 안내(`selection.taken_elsewhere`) 문구의 일본어 번역을 추가했습니다.
- 모듈·플러그인·템플릿·언어팩 업데이트 창의 고급 설정·진행 안내·실패 결과 안내, 업데이트 결과 창, 목록 행의 「끝나지 않은 업데이트」·[다시 업데이트(강제)]·[다시 설치] 문구(`admin.extension_update.*`)의 일본어 번역을 추가했습니다.

### Changed

- 환경설정 › 정보 탭 「업데이트 확인」 창의 새 버전 안내 문구(`admin.settings.info.update_available_message`) 일본어 번역을 「업데이트」 탭 안내로 고치고, [업데이트 탭으로] 버튼 이름(`admin.settings.info.go_to_update_tab`)의 일본어 번역을 추가했습니다.
- 환경설정 › 업데이트 탭의 직접 올린 ZIP 안내(`admin.settings.core_update.manual_zip_hint`) 일본어 번역에, 같은 이름의 서명 파일을 함께 올리면 자동으로 검증한다는 문장을 더했습니다.

## [1.2.0] - 2026-11-20

### Added

#### 환경설정

- 환경설정 > 일반 「레이아웃 편집 단추」 카드(제목·설명·켜기 칸 이름과 도움말, `admin.settings.general.layout_edit_button*`)의 일본어 번역을 추가했습니다.
- 환경설정 > 드라이버 「웹서버 파일 위임」 카드(위임 방식·내부 위치 접두사·Apache/nginx 설정 안내·설정 점검(nginx 매핑 표시 포함)·실제 전송 확인(위임 없이 PHP 가 보낸 사유 포함)·복구 안내, `admin.settings.drivers.file_delegation.*`)의 일본어 번역을 추가했습니다.
- 알림 설정의 「빈 템플릿이 만들어졌습니다」 안내와 「빈 템플릿을 만들었습니다」 알림 문구 일본어 번역을 추가했습니다.
- 환경설정 → 일반 탭 「사용자 화면 URL」 칸의 이름·도움말과, 코어 업데이트 확인 창의 custom 사전 검사 중단 영역(충돌 표·예약 파일·해결 순서) 문구의 일본어 번역을 추가했습니다.
- 환경설정 SEO 탭의 타이틀 접미사·메타 키워드 칸 예시 문구 2건의 일본어 번역을 추가했습니다.
- 환경설정 > 고급의 신뢰 프록시 편집 화면 문구 일본어 번역을 추가했습니다 (`settings.advanced.trusted_proxy_*` 19건) — 신뢰 범위 3모드·주소 목록 입력·위조 경고·저장 전 검사 결과를 포함하며, 용어는 패키지 글로서리를 따릅니다.
- 환경설정 > 정보 탭에서 메모리·디스크 사용량을 측정할 수 없을 때 표시되는 「측정 불가」 문구의 일본어 번역을 추가했습니다 (`settings.info.not_measurable`).
- 환경설정 > 일반 탭 사이트 URL 안내 문구의 일본어 번역을 추가했습니다 (`settings.general.site_url_help`).

#### 확장 관리·레이아웃 갱신·검수 서버

- [업데이트 확인]에서 GitHub 최신 판을 확인하지 못한 확장·언어팩을 알리는 경고 문구(`extensions.alerts.check_updates_github_failed`·`admin.language_packs.messages.check_updates_github_failed`)를 일본어로 추가했습니다.
- 확장 설치와 업데이트의 패키지 무결성 안내 패널(`package_integrity.*`), 환경설정 > 보안 탭 「신뢰 키」 구획과 키 추가 및 삭제 창(`settings.security.extension_trust.*`, `settings.extension_trust_key_modal.*`, `modal_label.admin_settings.extension_trust_key_*`), 언어팩 설치 창의 URL 탭(`language_packs.install_modal.*`), 스케줄 편집 창의 `--allow-unsigned` 도움말(`schedules.form.allow_unsigned_hint`), 편집기 데이터 소스 이름(`data_source.extensionTrustKeys`)의 일본어 번역을 추가했습니다.
- 확장 상세 창 「공개 API」 칸(`extension_public_api.*`)과 환경설정 > 드라이버 「비공개 첨부 저장소」 카드(`settings.drivers.private_attachment.*`)의 일본어 번역을 추가했습니다.
- 레이아웃 갱신·업데이트 창 화면별 결정의 「겹치지 않는 곳만 반영 (권장)」 선택지와 세 선택지의 설명(`admin.layout_sync_preview.decision_merge`·`decision_merge_hint`·`decision_keep_ours_hint`·`decision_take_theirs_hint`), 활동 로그 필터 「삭제 직전 기록만 보기」(`admin.activity_log.filter.deletion_snapshot_*`), 버전 이력의 동기화 판 저장자 「시스템」(`admin.templates.modals.version_history.saved_by_system`) 일본어 번역을 추가했습니다.
- 레이아웃 갱신·확장 업데이트 창의 미리보기·화면별 결정, 활동 로그의 삭제 직전 기록 펼쳐 보기, 정보 탭 확장 카드, 알림 받는 사람 「사이트 관리자 이메일」, HTTPS 강제 적용 주의 문구의 일본어 번역을 추가했습니다.
- 검수 서버 안내 띠·편집기 「검수용 저장」 안내·잠긴 단추 안내(`stage_role.*`)와 예약 작업 카드의 스케줄 꺼짐 안내(`settings.system.scheduler_off_on_this_server`) 일본어 번역을 추가했습니다.
- 업데이트 창의 판정 건너뜀 안내(꺼 둔 확장·활성 파일 없음)와 판정 요약 항목별 문구의 일본어 번역을 추가했습니다(옛 한 줄 요약 문구는 뺐습니다).
- 레이아웃 편집 화면 버전 이력 창의 판 출처 문구 8건(덮기 전 운영자 판·병합 결과, `admin.templates.modals.version_history.source_labels.*`)의 일본어 번역을 추가했습니다.

#### 업로드·썸네일·공통 화면 요소

- 환경설정 > 업로드 「저장 위치」에서 권한이 걸린 이미지 썸네일과 공개 자산 디스크가 둘 다 Amazon S3 일 때 나오는 같은 버킷 경고(`admin.settings.upload.thumbnail.storage.same_bucket_warning`)의 일본어 번역을 추가했습니다.
- 태그 입력 칸의 기본 안내(「検索または入力...」), 결과 없음, 새 항목 추가 문장(「{값}を追加」) 문구를 일본어로 추가했습니다.
- 환경설정 썸네일 카드(움직이는 이미지 원본 사용 스위치 포함)·썸네일 규격 표·이미지 처리 카드, 본문 이미지 확대 보기 버튼 이름, 편집기 썸네일 규격 선택·썸네일 저장 위치별 사용량 데이터 소스 이름의 일본어 번역을 추가했습니다.
- 환경설정 업로드 탭 썸네일 카드의 「고급 — 서버 보호 값」 칸 여섯(라벨, 안내, 단위)과 설명 문구 일본어 번역을 추가했습니다.
- 업로더의 이미지 압축 실패 안내와 업로드 실패로 저장을 멈췄다는 안내(`attachment.compression_failed`, `attachment.upload_failed_save_stopped`)의 일본어 번역을 추가했습니다.
- 공통 오류 화면(전용 오류 화면이 없는 400·422·429·502·504 등)의 제목·안내·새로고침 단추 일본어 번역을 추가했습니다(`errors.default.*`).

#### 템플릿 설정

- 이 템플릿 설정 화면의 목록 칸 문구를 설정 화면 묶음(`settings.screen.fields`)으로 옮겼습니다.
- 템플릿 목록 「설정」 메뉴의 「설정 (읽기 전용)」 표시와 설정 화면을 열 수 없을 때의 사유 문구를 일본어로 추가했습니다.
- 템플릿 설정(포인트 색·기본 화면 모드·관리자 로고)과 설정 화면 목록 행 단추의 일본어 번역을 추가했습니다
- 환경설정 일반 탭 파비콘 칸·우선순위 안내, 템플릿 목록 「설정」, 템플릿 환경설정 파비콘 칸 문구를 일본어로 추가했습니다.

#### 시스템 탭·예약 작업·큐

- 큐 모니터링·환경설정 권한 안내 일본어 번역을 추가했습니다 — 「큐 작업 조회」 권한이 없을 때의 안내(`admin.schedules.queue.notice.no_permission`), 목록·상태를 불러오지 못했을 때의 안내(`admin.schedules.queue.errors.list_load_failed`·`status_load_failed`), 언어팩·본인인증 구획을 볼 권한이 없을 때의 안내(`admin.settings.permission_required.*`).
- 모듈·플러그인 제거 창의 「함께 지워지는 공유 데이터」에 예약 작업(スケジュール) 항목 이름의 일본어 번역을 추가했습니다.
- 환경설정 > 알림 정의의 새 알림 유형 「예약 작업 실패」(予約タスク失敗) 이름의 일본어 번역을 추가했습니다.
- 스케줄 관리 화면의 새 문구(검색 틀·소유 필터·상태 카드·편집 창의 실행 방식/실행 이력/잠금 시간/실패 알림·즉시 실행 창 안내 등 73건)와 편집기 데이터 소스 이름 6건의 일본어 번역을 추가했습니다.
- 스케줄 관리 > 큐 탭(대기·실패·처리 기록, 재시도·삭제 확인 창, 작업 상세)과 환경설정 SEO 탭의 스케줄 관리 안내·드라이버 탭의 처리 기록 설정 문구의 일본어 번역을 추가했습니다.
- 스케줄 관리 상태 카드의 휴대폰 요약 줄(마지막 실행·워커·실패 건수)과 자세히/접기 문구 4건의 일본어 번역을 추가했습니다.
- 스케줄 관리 화면의 상태 일괄 변경 확인 창·스케줄 보안 정책(읽기 전용) 창·큐 탭 정렬과 현황 카드, 환경설정 탭의 「스케줄 관리에서 변경」 안내(다음 실행 일시·비활성 안내)와 편집기 데이터 소스 이름의 일본어 번역을 추가했습니다.
- 예약 작업 편집 창의 제한 시간 자리 표시 「デフォルト」와, 비워 둘 때 작업 유형과 실행 방식별 실제 기본값 안내 5종(`admin.schedules.form.timeout_placeholder`, `admin.schedules.form.timeout_default.*`)의 일본어 번역을 추가했습니다.
- 환경설정 「시스템」 탭의 일본어 번역을 추가했습니다 (`settings.system.*` 46건) — 실행 방식 판정·재감지, 예약 작업 호출 주소·허용 주소·최소 간격·방문 트리거 폴백·마지막 실행 표시를 포함합니다.
- 호출 번호 재발급 확인 모달의 일본어 번역을 추가했습니다 (`modal_label.admin_settings.cron_token_rotate_modal`).
- 탭 이름과 복사 버튼, 실행 방식·예약 작업 상태 데이터소스 라벨의 일본어 번역을 추가했습니다 (`settings.tabs.system`, `common.copy`, `editor.data_source.system_status`).
- 예약 작업 실행 이력 목록과 실행 기록 저장 실패 안내의 일본어 번역을 추가했습니다 (`settings.system.cron_history*`, `cron_state_persist_failed` 5건).

#### 로그인·외부 인증·비밀번호 없는 관리자

- 회원 상세 「비밀번호」 배지(`admin.users.detail.password.state`·`set`·`not_set`·`not_set_hint`)와, 비밀번호 없는 관리자의 이메일 인증번호 확인 문구(앱 키 재생성 창 `admin.settings.modals.reauth_*`, 자기 정보 수정 `admin.users.form.password_policy.reauth_*`)의 일본어 번역을 추가했습니다.
- 비밀번호 없는 관리자에게 보이는 앱 키 재생성 창 제목(`admin.settings.modals.identity_confirm_title`)의 일본어 번역을 추가했습니다.
- 외부 인증(회사 계정 로그인)과 회원 관리 문구의 일본어 번역을 추가했습니다 — 관리자 로그인 화면의 이메일 먼저 입력·「{수단}(으)로 계속」(`auth.login.external.*`), 회원 추가 「비밀번호 없이 만들기」(`admin.users.form.fields.create_without_password*`), 회사 계정이 관리하는 항목 안내(`admin.users.form.fields.locked_by_company`), 환경설정 > 보안 「회원가입」 카드(`admin.settings.security.registration.*`), 회원 상세 「모든 기기에서 로그아웃」과 확인 창(`admin.users.detail.revoke_sessions.*`).
- 외부 수단으로 본인을 확인하는 관리자의 안내 일본어 번역을 추가했습니다 — 본인 확인 화면으로 이동하지 못했을 때(`admin.settings.modals.reauth_external_failed`·`admin.users.form.password_policy.reauth_external_failed`), 확인을 마치고 앱 키 재생성 창으로 돌아왔을 때(`admin.settings.modals.reauth_verified`).
- 이메일로 인증번호를 받을 수 없는 비밀번호 없는 관리자가 회사 계정 등 다른 수단으로 본인 확인을 시작하는 버튼과 안내의 일본어 번역을 추가했습니다(앱 키 재생성 창 `admin.settings.modals.reauth_start`·`reauth_notice_other`·`reauth_code_sent_generic`, 자기 정보 수정 `admin.users.form.password_policy.` 같은 세 키).
- 관리자 로그인 화면의 회사 계정 이메일 판정 안내와 비상 계정 로그인(`?local=1`) 안내 일본어 번역을 추가했습니다(`auth.login.external.discovered_notice`·`auth.login.external.discovered_notice_company`·`auth.login.external.local_notice`).

#### 코어 업데이트

- 환경설정 「업데이트」 탭의 일본어 번역을 추가했습니다 (`settings.core_update.*` 48건) — 버전 표시, 함께 처리할 항목, 레이아웃 처리 방식, 진행률·기록, 실패와 되돌리기 결과, 사전 조건 진단·확인 실패 안내·조치 방법 보기, 고급 접기의 수동 ZIP·명령어 안내를 포함합니다.
- 탭 이름과 업데이트 상태 데이터소스 라벨의 일본어 번역을 추가했습니다 (`settings.tabs.update`, `editor.data_source.core_update_status`).
- 되돌리기 실패 시의 수동 복구 안내 일본어 문구를 FTP 기준 절차로 다시 썼습니다 (`settings.core_update.rollback_manual`). 명령어 절차는 SSH 를 쓸 수 있는 경우로 조건을 달아 병기합니다.
- [조치 방법 보기] 안내 모달의 일본어 제목·머리말을 「コマンドでアップデート (SSH がある場合)」로 다시 썼습니다 (`settings.info.update_guide_title`, `update_guide_warning`). 종전 문구는 명령줄이 유일한 수단이라고 단정해, 관리자 화면 업데이트가 실패한 운영자가 그 창에서 길이 끊겼습니다.

#### 회원 항목과 표시 이름

- 환경설정 「회원」 탭의 일본어 번역을 추가했습니다 — 가입 항목 표와 항목 추가, 수정, 삭제, 필수 전환 확인 창(`admin.settings.member.fields.*`), 닉네임 정책(`admin.settings.member.nickname.*`), 창 이름 3건과 편집기 데이터 소스 이름 2건, 회원 폼과 회원 상세의 회원 항목 문구(`admin.users.member_fields.*` — 범위와 잠금 안내, 파일 추가와 삭제, 「추가 항목」과 「확장 항목」 구획, 닉네임 변경 정보, 비어 있는 필수 항목), 회원 목록의 「미입력」 열과 「필수 항목 미입력」, 「닉네임 중복」 필터(`admin.users.list_member_fields.*`), 편집기의 「회원 항목 입력칸」 이름
- 환경설정 「회원」 탭 「표시 이름」 설정의 일본어 번역을 추가했습니다 — 회원이 고를 수 있는 종류와 회원 기본 종류, 영역별 방식 표, 닉네임 고정 안내와 「로그인 시 닉네임 입력 요구」, 항목 삭제를 막는 사용처 안내(`admin.settings.member.display_name.*`), 회원 상세의 표시 이름 정보 7건(`admin.users.member_fields.status.display_name_*`), 회원 목록 「보이는 이름」 열, 「실명」 표기 2건(`admin.common.real_name.*`), 알림 템플릿 편집 창의 회원 항목 변수 안내와 없는 변수 경고 5건(`admin.settings.notification_definitions.edit_modal.*`)
- 「표시 이름」 구획의 회원 기본 종류를 쓰는 영역 안내(`admin.settings.member.display_name.member_default_kind_usage`·`member_default_kind_usage_more`·`member_default_kind_unused`)의 일본어 번역을 추가했습니다.

### Changed

- 환경설정 > 업데이트 탭 완료 알림 문구(`admin.settings.core_update.completed_desc`)를 「現在のバージョンは … です」에서 「… へのアップデートが完了しました」로 바꿨습니다 — 그 뒤 명령줄로 더 올린 사이트에서 지난 업데이트의 판을 현재 판이라 말하지 않습니다.
- 스타일 정책 강제 경고(`admin.settings.security.csp.style.known_issues_basic`·`known_issues_strict`)에서 태그 입력·복수 선택 칸 항목을 걷어 냈습니다. 원문(관리자 템플릿 1.2.0)에서 고쳐져 더 이상 깨지지 않습니다.
- 신뢰 프록시 설명에서 「값은 .env 로만 변경할 수 있습니다」 문장을 걷어냈습니다. 화면에서 저장할 수 있게 되어 더 이상 사실이 아닙니다.
- 스케줄 검색 대상 「名称」과 편집 창 「識別名」의 번역을 바뀐 원문에 맞췄습니다.
- 스케줄·큐 화면의 용어를 바뀐 원문에 맞췄습니다(タスク名·識別子·コマンド·制限時間·未実行·有効/無効·コピー·一括適用·選択削除·キュージョブ·「~日時」 등). 환경설정의 비밀번호 만료·활동 로그·GeoIP·탈퇴 회원 파기·고아 첨부·처리 기록, 방문자 통계 리포트 안내에서 고정 실행 시각을 뺐습니다.
- 환경설정 SEO 탭의 타이틀 접미사·메타 키워드 자리표시자 번역이 두 번 선언돼 있던 것을 하나로 정리했습니다. 화면에 보이는 값(「グヌボード7」)은 그대로입니다.
- 환경설정 > 드라이버의 세션·큐 Redis 공유 안내(`admin.settings.drivers.session.redis_shared_notice`·`queue.redis_shared_notice`) 번역을 바뀐 원문(접속 정보와 연결 테스트는 캐시 카드에 있음)에 맞추고, 세션·큐가 Redis 일 때 캐시 카드 접속 칸 위에 붙는 안내(`admin.settings.drivers.cache.redis_shared_hint`)의 일본어 번역을 추가했습니다.

### Removed

- 삭제된 모듈 비활성화 경고 창에서만 쓰던 문구 2건(영향받는 템플릿 안내·편집기 창 이름)을 정리했습니다.
- 스케줄 관리 화면에서 없어진 문구 10건(옛 통계 카드·모듈 필터·점검 모드 필터·일괄 실행 등)을 정리했습니다.
- 환경설정 SEO 탭에서 없어진 사이트맵 생성 주기·시각 입력 문구 6건을 정리했습니다.
- 스케줄 관리 화면에서 쓰지 않게 된 문구(옛 필터 이름공간·일괄 버튼·쪽당 개수 개별 키 등)와 SEO 탭의 옛 사이트맵 링크 문구를 정리했습니다.
- 회원 등록, 수정, 상세 화면이 회원 항목 계약으로 칸을 그리게 되면서 쓰지 않게 된 칸 이름 10건(이름, 닉네임, 휴대폰, 전화, 홈페이지, 국가, 언어, 시간대, 서명, 자기소개, `admin.users.form.fields.*`)과 회원 상세의 게시판 알림 사용 여부 표시 2건(`admin.users.detail.enabled`, `disabled`)을 정리했습니다

## [1.1.5] - 2026-11-15

### Added

- 관리자 기본 템플릿 1.1.6 의 환경설정 > 보안 「콘텐츠 보안 정책(CSP)」 카드 「스타일 정책」 구획 문구(`admin.settings.security.csp.style.*` 18개 — 「スタイルポリシー」·적용 모드·차단 강도(「基本」·「厳格」)·강제 경고·강제 시 깨지는 화면 안내·`.env` 우선 안내·추가 허용 호스트·자동 포함 호스트·정책 미리보기)의 일본어 번역을 추가했습니다. 없으면 일본어 화면에서 이 구획 문구가 키 그대로 보입니다.
- 관리자 기본 템플릿 1.1.6 의 환경설정 새 입력칸 문구(`admin.settings.upload.layout_attachment_extensions`·`_hint`, `admin.settings.drivers.public_asset.extensions`·`extensions_hint`·`hardening_warning`·`hardening_rules_write_failed`, `admin.settings.security.password_reset_rate_limit_per_minute`·`register_rate_limit_per_minute`·`rate_limit_per_minute_hint`)의 일본어 번역을 추가했습니다.

- 관리자 기본 템플릿 1.1.6 의 본인인증 정책 편집 창 「인증 수단」 안내(`admin.identity.policies.form.provider_id_desc` — 지정한 수단으로 받은 인증만 인정하고, 비우면 모든 수단을 인정한다는 설명)의 일본어 번역을 추가했습니다.

### Changed

- 관리자 비밀번호 찾기 성공 안내(`auth.forgot_password.success`)를 관리자 기본 템플릿 1.1.6 의 새 문구에 맞췄습니다.
- 본인인증 정책 편집 창의 인증 수단 빈 선택지(`admin.identity.policies.form.use_default_provider`)를 「（指定なし — すべての手段を受け入れる）」로 바꿨습니다(관리자 기본 템플릿 1.1.6 원문 변경).
- 스타일 정책 강제 경고(`admin.settings.security.csp.style.known_issues_basic`·`known_issues_strict`)의 글쓰기 편집기 항목을 관리자 기본 템플릿 1.1.6 의 원문에 맞춰 고쳤습니다 — 편집 화면 서식은 이제 보이므로 빼고, 색상 선택기가 접힌다는 안내(「投稿エディター (CKEditor) のカラーピッカー …」)로 바꿨습니다.
- 「자동으로 포함되는 스타일 호스트」 안내(`admin.settings.security.csp.style.auto_hosts`·`auto_hosts_empty`)를 원문에 맞춰 「有効なテンプレート・拡張機能の宣言」으로 고쳤습니다 — 확장이 선언한 스타일 호스트도 자동으로 들어갑니다.

## [1.1.4] - 2026-11-10

### Added

- 관리자 기본 템플릿 1.1.5 의 레이아웃 편집기 상태 이름 「상품 진열 탭」(`editor.state.tab.product_display` 「商品陳列タブ」)의 일본어 번역을 추가했습니다.
- 관리자 기본 템플릿 1.1.5 의 환경설정 > 개인정보 「최근 검색어」 카드 문구(`admin.settings.privacy.search_history.*`, 대상 행·창 제목 `targets.rows|title.search_history`)와 확장 경고 단계 이름(`search_scopes`)의 일본어 번역을 추가했습니다.
- 회원 상세·수정 「최근 검색어」 구획 문구(`users.detail.tabs.search_history_info`·`users.detail.search_history.*` 「最近の検索語」 등)의 일본어 번역을 추가했습니다.
- 관리자 기본 템플릿 1.1.5 의 확장 작업 경고 결과 창에서 확장 선언 오류를 알리는 문구(`admin.extensions.lifecycle_warnings.declaration_title`·`declaration_summary`·`declaration_description`·`declaration_hint`)의 일본어 번역을 추가했습니다.
- 관리자 기본 템플릿 1.1.5 의 모듈·플러그인·템플릿 업데이트 창 「새 버전이 요구하는 확장을 먼저 확인하세요」 경고 상자 문구(`extensions.update_modal.requirements_*`)의 일본어 번역을 추가했습니다.
- 관리자 기본 템플릿 1.1.5 의 사진 확대 창 화면 읽기 이름(`common.lightbox.*` — 창 이름 「画像の拡大表示」·닫기·이전·다음·확대·전체 화면·「{total}枚中{index}枚目」)의 일본어 번역을 추가했습니다.
- 관리자 기본 템플릿 1.1.5 의 환경설정 「본문 콘텐츠」 탭 문구(`admin.settings.tabs.content` 「本文コンテンツ」·`admin.settings.content.*` — 허용 기능(「許可する機能」 — 「動画アップロードの許可」·「音声アップロードの許可」 등)·추가 태그·외부 영상 서비스·서비스 추가 창·주소 유효 시간, 레이아웃 편집기 모달 이름 `admin.modal_label.admin_settings.embed_provider_form_modal` 「外部動画サービスの追加・編集」)의 일본어 번역을 추가했습니다.

### Changed

- 관리자 기본 템플릿 1.1.5 의 환경설정 > SEO 「타이틀 접미사」 안내(`admin.settings.seo.meta_title_suffix_hint`) 일본어 문구를 코어 7.1.5 제목 규칙(검색엔진·브라우저 탭 공통, `{site_name}`, 빈 값이면 「 - サイト名」)에 맞게 고쳤습니다.

## [1.1.3] - 2026-11-01

### Added

- 관리자 기본 템플릿 1.1.4 의 환경설정 > 보안 「콘텐츠 보안 정책(CSP)」 카드 문구(`admin.settings.security.csp.*` 16개 — 적용 모드·추가 허용 호스트·자동 포함 호스트·정책 미리보기·강제 경고·`.env` 우선 안내)의 일본어 번역을 추가했습니다.
- 템플릿 1.1.4 의 「함께 쓰면 연동되는 확장」 문구 — 상세 창의 요구·설치 버전과 「버전 미달」, 설치 창의 「함께 쓰면 연동되는 확장(선택)」 목록, 모듈·플러그인 끄기와 삭제·템플릿 끄기 창의 「연동 중인 확장」 안내, 설치·활성화 결과의 연동 안내 알림, 새 안내 창 이름의 일본어 번역을 추가했습니다.
- 관리자 기본 템플릿 1.1.4 의 강제 활성화 창 「버전 미달」 표시(모듈·플러그인 2건)의 일본어 번역을 추가했습니다.
- 관리자 기본 템플릿 1.1.4 의 PHP 확장 표시 일본어 번역을 추가했습니다 — 모듈·플러그인 목록 배지(「PHP 拡張が必要」·「推奨 PHP 拡張」)와 상세 창 「必要な PHP 拡張」 절(`extensions.php_extensions.*`), 환경설정 > 정보 탭의 「拡張(モジュール・プラグイン)が要求するモジュール」 목록(`admin.settings.info.requested_modules`·`requested_by_line`·`level_require`·`level_suggest`)입니다.
- 관리자 기본 템플릿 1.1.4 의 템플릿 강제 활성화 창 503 경고(사용자·관리자 템플릿), 목록 카드 미충족 의존 사유, 503 안내 화면의 항목별 사유 문구의 일본어 번역을 추가했습니다.
- 관리자 기본 템플릿 1.1.4 설치 창의 연동 확장 「함께 설치」 줄(`admin.extension_integrations.requires_label`·`requires_hint`·`requires_hint_unselected`·`requires_no_permission`) 일본어 번역을 추가했습니다.
- 관리자 기본 템플릿 1.1.4 의 확장 작업 결과 창 「자세히 보기」 단계 이름(`admin.extensions.lifecycle_warnings.steps.*`, 25개) 일본어 번역을 추가했습니다. 없으면 일본어 화면에서 `dependents` 같은 단계 키가 그대로 보입니다.
- 관리자 기본 템플릿 1.1.4 대시보드 확장 상태 칸의 「외 N개 더 있음」 문구(`admin.dashboard.extension_status.more_count`) 일본어 번역을 추가했습니다.

### Changed

- 환경설정 > 정보 > [코어 업데이트 안내] 창의 수동 업데이트 제목·설명(`admin.settings.info.manual_update_title`·`manual_update_desc`) 번역을 템플릿 1.1.4 문구에 맞춰 「zip 확장 미설치 환경」에서 「GitHub 에서 받기 어려운 환경 — 이 방법도 zip 확장 필요」로 바꿨습니다.
- 503 안내 화면의 제목·안내 일본어 문구를 「필요한 확장 기능의 조건이 맞지 않습니다」·「설치·활성화하거나 업데이트해 주세요」 뜻으로 바꿨습니다(종전 「활성화되지 않았습니다」).
- 모듈·플러그인·템플릿 상세·설치 창의 의존 확장 버전 배지(`dependency_unmet_version`) 번역을 템플릿 1.1.4 문구에 맞춰 「バージョン不一致」에서 「バージョン不足」로 바꿨습니다.

## [1.1.2] - 2026-10-23

### Added

- 확장 작업 결과 창의 「일부 항목이 실패했습니다」 경고 목록 문구(제목·요약·설명·자세히 보기)와 안내만 있을 때의 문구(제목·요약·설명), 그 창 이름의 일본어 번역을 추가했습니다.

### Changed

- 환경설정 > 코어 업데이트의 수동 업데이트 안내 번역을 템플릿 1.1.3 문구에 맞춰 「PHP zip 확장이나 unzip 명령어가 없는 경우」에서 「PHP zip 확장이 없는 경우」로 바꿨습니다.

## [1.1.1] - 2026-10-21

### Added

- 확장(템플릿·모듈·플러그인) 설치·업데이트·레이아웃 갱신 창의 「詳細設定」(레이아웃 설치 소스 — 自動(推奨) / 元の JSON を優先(トラブルシューティング用)) 문구의 일본어 번역을 추가했습니다.
- 모듈·플러그인·템플릿 관리 화면과 환경설정 > 언어팩 탭의 「배치하지 않은 공식 번들」 안내 문구(제목 4종·설명·배치 명령 이름·닫기 단추)와 편집기 데이터 소스 이름의 일본어 번역을 추가했습니다. 없으면 일본어 화면에서 이 안내가 한국어로 보입니다.
- 환경설정 → 드라이버 탭 「큐 워커」 구역의 문구(연결·큐 등록, 큐별 상태 표, 경고 배지, 긴 작업 전용 워커, Supervisor 실행 명령, 기본값으로 대신 보낸 작업 안내 — 40건)와 편집기 데이터 소스 이름의 일본어 번역을 추가했습니다. 없으면 일본어 화면에서 이 구역이 한국어로 보입니다. (#139 @glitter-gim 님께서 건의해주셨습니다.)
- 역할 수정 화면에서 비회원 역할의 권한 범위를 고를 수 없는 이유를 알리는 안내(`admin.roles.form.guest_scope_unsupported_hint`)의 일본어 번역을 추가했습니다. 없으면 일본어 화면에서 이 안내가 한국어로 보입니다.
- 권한 관리(역할 목록) 화면 「구분」 선택 상자 문구(`admin.roles.filters.*` 6건 — 区分·すべての区分·システム·モジュール·プラグイン·直接追加)의 일본어 번역을 추가했습니다.
- 화면 읽기 프로그램이 읽는 입력칸 이름(「{{row}} {{column}}」·「{{n}}行目」·「{{n}}行目を選択」·「{{name}}をすべて選択」·「{{name}} 使用」·「{{name}}の適用範囲」·「並び順」·「1ページの表示件数」·「検索対象」·「{{label}}（{{language}}）」·「言語」·「セクション移動」)의 일본어 번역을 추가했습니다. 없으면 일본어 화면에서 이 이름들이 한국어로 읽힙니다.
- 멈춘 업데이트 카드의 「업데이트 멈춤」 표시·「정리 후 다시 업데이트」 단추·안내 문구 12개(`admin.{modules,plugins,templates}.status.stuck_update`·`actions.recover_update`·`stuck_update_hint`·`stuck_update_reactivate_hint`)의 일본어 번역을 추가했습니다. 없으면 일본어 화면에서 이 문구가 한국어로 보입니다.
- 메뉴 관리 편집 중 다른 메뉴를 고를 때 뜨는 확인 창 문구 5개(`admin.menus.modals.editing_*`)의 일본어 번역을 추가했습니다. 없으면 일본어 화면에서 이 창이 한국어로 보입니다.
- 관리자 템플릿 1.1.1 에서 번역 문구로 바뀐 화면 문구의 일본어 번역을 추가했습니다 — 사이트 이름을 정하지 않았을 때의 이름(`admin.brand_name`)과 이름이 없는 관리자의 표시 이름(`admin.default_user_name`), 환경설정 SEO 입력칸 예시(`admin.settings.seo.meta_title_suffix_placeholder`·`meta_keywords_placeholder`), 템플릿 조각 확인 화면 문구(`admin.template_partial_test.*`). 종전에는 일본어 화면에서도 한국어로 보였습니다.

## [1.1.0] - 2026-10-10

### Added

#### 공통 화면 요소
- 목록 필터 기간 칸의 읽기 이름 「{{label}} 開始日」·「{{label}} 終了日」(`common.range_start`·`common.range_end`)의 일본어 번역을 추가했습니다.
- 화면 읽기 프로그램이 읽는 공통 단추·영역 이름과 컴포넌트 기본 문구의 일본어 번역을 추가했습니다. 없으면 일본어 화면에서 화면 읽기 프로그램이 이 이름들을 한국어로 읽습니다.
  - 머리글 테마 전환 단추(`common.theme_select` — 「画面テーマ」), 알림 삭제 단추(`common.delete_notification` — 「通知を削除」), 안내 메시지 닫기 단추(`common.close_alert` — 「メッセージを閉じる」), 현재 위치 경로 영역(`common.breadcrumb` — 「パンくずリスト」), 태그 지우기 단추(`common.tag_input.remove` — 「{{label}}を削除」)
  - 전체 선택·행 선택·더보기·선택 지우기·사용자 메뉴·값 보기와 숨기기·파일 고르개·언어 삭제·수신자 규칙 삭제 단추 이름
  - 컴포넌트 기본 문구(파일 선택, 로그아웃 중, 검색어 입력 안내, 빈 화면 그림, 로고, 선택한 항목 없음)
- 아이콘 버튼의 읽기 이름 「外す」(`common.remove` — 칩·선택 해제)의 일본어 번역을 추가했습니다.
- 화면 이동 중 로딩 막대의 읽기 이름 「ページ読み込み中」(`common.page_loading`)의 일본어 번역을 추가했습니다.
- 다국어 입력칸 언어 제거 버튼의 읽기 이름 「{{language}} の入力を削除」(`common.remove_language`)의 일본어 번역을 추가했습니다.
- 다국어 태그 칸의 태그 제거 버튼 읽기 이름 「{{tag}} を外す」(`common.remove_tag`)의 일본어 번역을 추가했습니다.
- 권한이 없는 관리자 화면에 뜨는 안내 문구 「権限がありません。」(`auth.permission_denied`)의 일본어 번역을 추가했습니다. 한국어·영어에는 있었으나 일본어에만 빠져 있어, 일본어 로케일에서는 그 자리에 키가 그대로 노출됐습니다. 회원 알림함을 비롯해 이 문구를 쓰는 관리자 화면 5벌에 함께 적용됩니다.
- 관리자 기본 레이아웃 페이지 제목(`admin.base_layout_title`)과 언어팩 manifest 미리보기 실패 안내(`admin.language_packs.messages.preview_failed`)의 일본어 번역을 추가했습니다.
- 상태 뱃지의 기본 라벨 10종(「成功」·「警告」·「エラー」 등)과 코드 편집기의 이름·로딩 문구(「コードエディター」·「エディターを読み込み中...」)의 일본어 번역을 추가했습니다. 종전에는 이 문구들이 컴포넌트 안에 한국어로 박혀 있어 일본어 관리자 화면에도 한국어가 떴습니다.
- 관리자 첨부 업로더가 고른 파일을 거절하거나 업로드 응답을 해석하지 못할 때의 안내 문구를 일본어로 번역했습니다 — 0바이트 파일(`attachment.empty_file`)·용량 초과(`attachment.file_too_large`)·허용되지 않는 형식(`attachment.type_not_allowed`)·업로드 응답 해석 실패(`attachment.upload_response_invalid`). 없으면 일본어 화면에서 이 안내만 영어로 보입니다.

#### 환경설정·보안
- 환경설정의 탭 전환 확인 창 문구(`admin.settings.unsaved_tab_modal.*` — 제목, 본문, 「이 탭에 머무르기」, 「저장하지 않고 이동」)의 일본어 번역을 추가했습니다.
- 보안 탭 「활동 로그(접속기록) 보관」 카드 문구(`admin.settings.security.activity_log_retention.*` — 제목·설명·보관 기간 칸·법정 최소 안내)의 일본어 번역을 추가했습니다. 없으면 일본어 관리자 화면에서 이 카드만 한국어로 보입니다.
- 보안 탭 「비밀번호 정책」·「비밀번호 만료」 카드와 직권 실행 확인 창, 관리자 로그인 비밀번호 변경 단계, 회원 등록/수정·상세·역할 수정의 비밀번호 칸 문구(`admin.settings.security.password_policy.*`·`password_expiry.*`·`admin.users.form.password_policy.*`·`admin.users.detail.password.*`·`admin.roles.form.password_expiry*`·`auth.login.password_change.*`·`auth.password_rules.*`·편집기 데이터 소스 이름 2종)를 일본어로 번역했습니다.
- 환경설정 > 보안의 「IP 접근 제한」 카드와 규칙 편집 창 문구를 일본어로 번역했습니다(`settings.security.ip_restriction.*`·`modal_label.admin_settings.ip_restriction_rule_form_modal`). 없으면 일본어 로케일의 보안 탭에 한국어가 섞여 보입니다.
  - 카드 제목·설명, 신뢰 프록시 경고, 현재 접속 IP 뱃지와 「현재 IP 추가」, 허용 IP 입력 안내
  - 규칙 표의 열 이름과 빈 목록 안내, 외부 콜백 주의와 서버 해제 안내, 규칙 창의 입력 라벨·도움말·오류 문구
  - 편집기 상태 목록의 「보안 탭 — IP 접근 제한」 미리보기 이름(`editor.state.settings_security_ip_restriction`)
- 관리자 로그인의 인증 앱(OTP) 단계와 환경설정 > 보안의 2단계 인증 적용 범위 문구를 일본어로 번역했습니다 — 앱 코드 입력 안내·라벨·입력 예시·백업 코드 안내(`login.two_factor.*`)와 범위 선택 항목(`settings.security.two_factor_scope*`) 입니다. 없으면 일본어 로케일의 관리자 로그인 화면과 보안 설정에 한국어가 섞여 보입니다.
- 환경설정 > 개인정보 탭의 「동의 관리 제공자」 카드 문구(`settings.privacy.consent_provider.*` — 제목·설명·자동 선택·제공자 2개 이상/선택 제공자 비활성/제공자 없음/동의 수집 꺼짐 안내), 확장 상세 창의 「함께 쓰면 연동되는 확장」 절(`extension_integrations.*`), 방문자 통계 설정의 「제공자 선택 필요」·「개인정보 탭에서 고르기」(`analytics.settings.privacy.consent_source_needs_selection`·`consent_source_choose`)의 일본어 번역을 추가했습니다.
- 정보 탭 「Write Only」 값(`admin.settings.info.write_only`)을 「Write 単一」 로 번역했습니다.

#### 개인정보·휴면
- 레이아웃 편집기에 쓰이는 개인정보 조치 대상·직권 실행 창 이름의 일본어 번역을 추가했습니다.
- 레이아웃 편집기 「화면 상태」 고르개의 「개인정보 보유기간 탭」 항목 이름(`editor.state.tab.privacy_retention`, 「個人情報の保有期間タブ」)의 일본어 번역을 추가했습니다.
- 환경설정 > 개인정보 탭의 「지금 실행」 버튼(탈퇴 회원 잔여정보 파기·휴면 4단계)과 직권 실행 창 문구의 일본어 번역을 추가했습니다.
  - 직권 실행 확인 창(대상 건수·처리 방식·대기기간 생략 체크·되돌릴 수 없음 경고)·진행 상태 줄 문구(`admin.settings.privacy.manual_run.*`), 편집기 데이터 소스 이름
  - 조치 대상을 단계마다 한 줄로 정리하면서 줄 이름(`admin.settings.privacy.targets.rows.*`, 「休眠転換事前通知」 등)과 공용 「対象を表示」(`targets.view`)를 더하고, 쓰지 않게 된 단계별 보기 버튼·합산 배지 문구는 뺐습니다.
- 환경설정 > 개인정보 탭의 「대상 보기」 버튼과 조치 대상 명단 창 문구를 일본어로 번역했습니다. 휴면은 같은 화면의 다른 문구와 같은 「休眠」으로 적었습니다.
  - 탈퇴 회원 잔여정보 파기와 휴면 4단계(사전 안내·전환·탈퇴 예고·자동 탈퇴)별 버튼과 창 제목
  - 안내·합계·빈 목록·불러오는 중·닫기(`settings.privacy.targets.*`), 레이아웃 편집기의 데이터 소스 이름(`editor.data_source.privacyTargets`)
- 관리자 로그인에서 휴면이 풀렸을 때 뜨는 안내 문구를 일본어로 번역했습니다(`dormancy_restored`). 관리자 계정도 휴면 전환 대상이라 이 화면으로 돌아옵니다.
  - 같은 문구를 이미 쓰고 있는 사용자 템플릿 팩(`g7-template-sirsoft-basic-ja`)과 표기를 맞췄습니다 — 두 화면이 다른 말을 하면 같은 사건이 다른 일처럼 읽힙니다.
- 「휴면 후 자동 탈퇴」 옆 처리 대상 건수 뱃지 문구를 일본어로 번역했습니다
  (`settings.privacy.dormant.withdraw_stage_counts`). 없으면 일본어 로케일에서 그 뱃지만 한국어로 남습니다.
- 환경설정의 「개인정보」 탭 문구를 일본어로 번역했습니다(`settings.tabs.privacy`·`settings.privacy.*`). 없으면 일본어 로케일의 개인정보 탭에 한국어가 섞여 보입니다.
  - 탭 이름, 켜기 전 처리방침 선행 고지, 탈퇴 회원 잔여정보 파기 카드와 휴면 계정 카드의 제목·설명·토글·기간 입력 안내, 되돌릴 수 없다는 경고, 처리 대상 건수 뱃지 문구
  - 회원 상세의 「휴면 전환일」과 회원 수정 폼의 상태 항목 「휴면」·「가입대기」
  - 레이아웃 편집기의 개인정보 미리보기 데이터 이름(`editor.data_source.privacyPreview`)

#### 회원·역할·메뉴
- 회원 목록 역할 일괄 변경 창의 「변경 없음」 결과 줄·사유(`admin.users.bulk_roles.result_unchanged`·`reason_already_assigned`·`reason_not_assigned`)와 제거 창 안내(`remove_hint`), 검색편집 체크박스 읽기 이름(`admin.users.filter.show_in_basic`), 태그 입력 화면 읽기 안내문(`common.tag_input.*`)의 일본어 번역을 추가했습니다.
- 회원관리 목록의 새 필터 영역 문구를 일본어로 번역했습니다. 상태 이름은 코어 팩(`user.status.*`)과 같은 표기로 맞췄습니다.
  - 필터 행 이름 12개(계정 상태·권한 그룹·가입일·최근 로그인·관리자 여부·계정 잠금·휴면 전환일·상태 변경일·언어·국가·이메일 인증·본인인증, `admin.users.filter.*`)와 선택지
  - 빠른 기간 버튼, 권한 그룹 검색 안내 문구, 상세 영역 제목, 상세검색·검색편집·초기화 버튼
  - 새 검색 대상(휴대폰/전화·회원번호/고유ID·관리자 메모), 계정 상태 4종(ブロック·退会·登録待機中·休眠)
  - 새 열 이름(닉네임·이메일 인증일·본인인증일)과 이름 정렬
- 회원 일괄 상태 변경의 일부·전부 실패 안내, 회원 등록 폼의 기본 역할 안내, 보호 역할 안내, 본인인증 메시지 「정의 추가」 창의 정책 소진 안내, 모듈·플러그인·템플릿을 다시 켤 때 함께 꺼졌던 언어팩을 되살리는 창(제목·본문·성공·실패), 편집기 데이터 소스 이름(`editor.data_source.identityMessagePolicyScopes`)의 일본어 번역을 추가했습니다.
- 역할 편집 「접근 가능 메뉴」(「アクセス可能なメニュー」) 카드, 메뉴 관리 「여러 개 선택」(「複数選択」) 일괄 역할 판·확인 창, 메뉴 목록 행 역할 배지(「付与されたロール」「他{{count}}件」「ロールなし」), 회원 목록 「역할 추가·제거」(「ロール追加」「ロール削除」) 창·결과 문구와 편집기 라벨의 일본어 번역을 추가했습니다(`admin.roles.form.menus_*`·`admin.menus.bulk.*`·`admin.menus.list_roles_*`·`admin.users.bulk_roles.*` 등).
- 회원 목록 정렬 선택 칸의 이메일, 국가, 언어, 상태 오름차순과 내림차순 항목(`admin.users.sort.*` 8개) 일본어 번역을 추가했습니다.
- 레이아웃 편집기 회원 수정 화면의 상태 이름 「退会の確認」(`editor.state.withdraw_confirm`)를 추가했습니다. 탈퇴 확인 창을 편집기에서 미리 보는 상태입니다.
- 역할 목록의 보호 역할 안내(`admin.roles.protected_roles_hint`)만 「役割」 로 쓰던 용어를 다른 역할 화면 문구와 같은 「ロール」 로 맞췄습니다.
- 회원 알림함 관리 화면의 일본어 번역 50건을 추가했습니다. 목록 제목과 설명, 읽음/안읽음 필터와 검색 대상(수신자·제목·본문), 표 머리글, 알림 상세 펼침의 본문·링크·종류 라벨, 삭제와 일괄 삭제 확인 모달이 일본어로 표시됩니다. 회원 상세의 알림 탭(전체·안읽음 건수, 알림함으로 이동)도 함께 번역했습니다.
- 7.1.0 권한 정비에 맞춘 안내 문구의 일본어 번역을 추가했습니다 — 대시보드 경고 처리 권한 없음(`admin.dashboard.alert_action_no_permission`), 회원 목록 삭제 단추가 꺼진 사유(`admin.users.actions.delete_disabled_reason`), 모듈·플러그인·템플릿 설치 창에서 함께 설치할 항목의 「権限なし」 표시와 안내(`admin.{modules,plugins,templates}.modals.cascade_no_permission`·`cascade_no_permission_hint`), 최고관리자 역할 사용 여부 잠금 안내(`admin.roles.form.is_active_locked_hint`), 편집기 데이터 소스 이름 「会員登録権限の確認」(`editor.data_source.user_check`)입니다.

#### 알림
- 상한에 걸린 총 건수 표시(`admin.member_notification.total_at_least`·`admin.notification_log.total_at_least`·`admin.identity.logs.total_at_least`·`admin.users.total_at_least` 「合計{{count}}件以上」)와 알림 템플릿 수신자 칩 빼기 단추 이름(`admin.settings.notification_definitions.recipients.remove_selected`)의 일본어 번역을 추가했습니다.
- 알림 정의 목록의 새 알림 이름 2종(비밀번호 만료 사전 안내·비밀번호 만료, `admin.settings.notification_definitions.types.*`)을 일본어로 번역했습니다.
- 알림 설정 화면의 휴면 알림 3종 제목을 일본어로 번역했습니다 — 「休眠転換事前通知」·「休眠転換完了」·「休眠アカウント退会予定通知」(`settings.notification_definitions.types.dormant_*`).
  - 없으면 일본어 로케일의 알림 설정 목록에서 이 세 줄만 제목 자리에 내부 키 문자열이 그대로 보입니다.
  - 코어 알림 정의의 일본어 이름과 같은 표기를 씁니다.
- 알림 설정의 분류 칩·본인인증 카드 안내·정책별 문구 추가·삭제 창·메일 채널 끄기 확인 창, 본인인증 탭의 「알림 설정으로 옮겨졌다」 안내의 일본어 번역을 추가했습니다.
- 알림 템플릿 수정 창에서 역할을 검색했을 때 일치하는 역할이 없음을 알리는 문구의 일본어 번역을 추가했습니다.
- 알림 템플릿 수정 창의 수신자 규칙 문구 4종의 일본어 번역을 추가했습니다 — 관련 사용자 관계 선택 안내(「関係を選択してください」), 이 알림이 지원하지 않는 관계를 알리는 경고, 역할·회원을 여럿 골랐을 때의 선택 수 표시(「{count}件のロールを選択」·「{count}名選択」).

#### 방문자 통계
- 방문자 통계의 「마스킹 전 기록」 표시(`admin.analytics.common.ip_not_masked`)와 봇 「최근 요청」 기간 안내(`admin.analytics.bots.recent_hint`)의 일본어 번역을 추가했습니다.
- 방문자 통계의 집계 신선도(기간 줄 「마지막 집계」·스케줄러 미가동/집계 멈춤/상한 초과 경고·「지금 집계」), 한 항목 추이 창,
  신규·재방문 선과 카드, 새 탭 다섯(캠페인 매체·검색 탭·이벤트·체류시간 구간·본 페이지 수 구간), 설정 「집계」 묶음,
  진단의 스케줄러 표시·실행 주체 「화면 열 때」 문구(`admin.analytics.freshness.*`·`alerts.*`·`row_trend.*` 등)의 일본어
  번역을 추가했습니다. 없으면 ja 화면에 원문 키가 그대로 보입니다.
- 방문자 통계 정보주체 요청 화면에서 검색 전에 보이는 안내 카드 문구(`analytics.privacy_requests.prompt_title`·`prompt_description`)를 일본어로 번역했습니다.
  없으면 일본어 로케일에서 이 카드만 번역되지 않은 채 보입니다.
- 방문자 통계 화면이 저장 코드 대신 보일 이름의 일본어 번역을 추가했습니다 — 집계 실행 주체(`analytics.diagnostics.run_triggers.*`)·
  큐 연결(`analytics.diagnostics.queue_connections.*`)·봇 캐시 상태(`analytics.bots.cache_statuses.*`).
- 수집 진단 화면의 확장 선언 경고 줄(`analytics.diagnostics.declaration_warnings_title`·`declaration_warnings_description`)과
  검색어 탭 안내(`analytics.referrers.keywords_https_hint`)의 일본어 번역을 추가했습니다.
- 행동 화면 「커스텀 차원」 탭에 등록된 차원이 없을 때의 안내 2종(`analytics.actions.dimensions_none_title`·`dimensions_none_description`)과 편집기 데이터 소스 이름표 「登録済みの拡張ディメンション・コンバージョン」(`data_source.analytics_registered`)의 일본어 번역을 추가했습니다.
- 수집 진단·설정 화면의 시간대 안내 배지(`analytics.common.site_timezone_badge`) 일본어 번역을
  더했습니다 — 보는 사람의 시간대가 사이트와 다를 때 시각의 기준을 알립니다.
- 통계 설정 화면의 큐 적체 배지(`analytics.common.queue_backlog_badge`) 일본어 문구를 더했습니다.
- 방문자 통계 화면의 결함을 고치면서 생긴 문구 6종의 일본어 번역을 추가했습니다 — 수집 진단의 TrustedProxy 「警告」 배지, 설정 › 개인정보의 「確認権限なし」 배지, 개요의 「訪問者(ユニーク)は日別ユニーク訪問者の合計です」 설명, 리포트 빈 표의 「収集診断を開く」 버튼, 개요 TOP 목록의 「リストの展開・折りたたみ」, 방문자 상세 카드의 「会員」·「再訪問」(「再訪問」/「初回訪問」)입니다.
- 방문자 통계 화면에 이번에 생긴 문구 15종의 일본어 번역을 추가했습니다 — 유입 경로의 「{{host}} の流入アドレス」 목록(제목·돌아가기·열 이름·안내·빈 상태), 방문자 목록의 「会員」 칸과 「会員情報を表示」·「この会員で検索」 메뉴, 방문자 상세의 「流入アドレス」, 그리고 알림 설정에서 키가 그대로 보이던 방문자 통계 알림 다섯 종의 이름입니다. 편집기의 데이터 소스 라벨 1종도 함께 넣었습니다.
- 관리자 **방문자 통계** 화면 열넷과 대시보드 통계 카드의 일본어 번역을 추가했습니다. 지표명·차원명·기간 프리셋·상태 안내·모달 문구가 일본어 로케일에서 그대로 나옵니다.
  - 화면: 개요·페이지·유입 경로·환경·지역·이용 패턴·행동·실시간·방문자·방문자 상세·봇·진단·정보주체·설정
  - 레이아웃 편집기의 선 차트·기간 프리셋 핸들러 라벨과 대시보드 알림의 「바로 가기」 버튼 문구도 함께 번역했습니다.

#### 확장 관리
- 확장 설치 창에서 함께 고른 언어팩을 설치하지 못했을 때의 경고 문구(`extensions.alerts.language_pack_install_failed`)를 일본어로 번역했습니다.
- 확장 설치 창에서 함께 고른 언어팩이 꺼진 채 설치됐을 때의 안내(`extensions.alerts.language_pack_awaiting_host`)와 언어팩 관리 번들 설치 창의 「대상 확장이 꺼져 있어 꺼진 채 설치됨」 안내(`admin.language_packs.modals.install_notice_target_inactive`)를 일본어로 번역했습니다. 이 안내로 바뀐 옛 설치 차단 문구(`install_blocked_target_inactive`)의 번역은 지웠습니다.
- 확장 목록을 새 카드 그리드로 바꾸면서 생긴 편집기 속성 라벨 5종(보기 방식·카드 최소 폭·
  최대 열 수·페이지네이션·컴포넌트 이름)의 일본어 번역을 추가했습니다.
- 확장 관리 화면의 갤러리, 목록 보기 전환과 아이콘 관련 문구의 일본어 번역을 추가했습니다.
- 모듈·플러그인을 켜거나 템플릿을 설치할 때 7.0 JSON 레이아웃의 찾을 수 없는 조각 참조 건수를 알리는 경고 문구(`extensions.alerts.layout_include_skipped`)를 일본어로 번역했습니다.

#### 레이아웃 편집기
- 코드 편집기 경고·오류 항목의 줄 이동 안내(`admin.templates.layout_edit.go_to_line` 「{{line}} 行目へ移動」)와 휴대폰 폭 파일 정보 펼치기·접기(`info_toggle_show`·`info_toggle_hide`)의 일본어 번역을 추가했습니다.
- 레이아웃 편집기 「화면 상태」 고르개의 새 항목 이름 3건(「제거 완료」·「일반 게시글」·「첨부·답글 펼침」, `editor.state.*`)을 일본어로 번역했습니다.
- 코드 편집기 탭 닫기 창의 「저장하고 닫기」 실패 안내(`admin.templates.layout_edit.draft.close_failed`)의 일본어 번역을 추가했습니다.
- 미저장 탭 닫기 3지선다 창(제목·질문·「保存して閉じる」·「保存せずに閉じる」·「キャンセル」·저장 중 안내)과 충돌 안내의 「差分を見る」 창(제목·범례·닫기) 문구 10종의 일본어 번역을 추가했습니다.
- 라우트가 걸린 파일의 삭제 확인 2단계 버튼 「それでも削除」(`file.delete_anyway`)와 글자 크기 단축키 도움말 「文字を大きく」·「文字を小さく」(`shortcuts.font_size_up`·`font_size_down`) 3종의 일본어 번역을 추가했습니다.
- 없어진 파일의 편집분을 다루는 새 문구 6종의 일본어 번역을 추가했습니다 — 「このファイルが見つかりません」(안내 제목·토스트), 탭의 「存在しないファイル」 표시, 읽기 전용 안내문, 그리고 [新しい名前で保存]·[破棄] 버튼입니다.
- 레이아웃 코드 편집기 개편에 따른 새 문구의 일본어 번역을 추가했습니다 — 파일 목록이 평면 목록에서 **폴더 트리**로 바뀌고, **열린 파일 탭**과 **파일 생성·삭제·이름변경**, **파일명·내용 검색**, **단축키**가 들어오면서 생긴 문구입니다.
  - 트리(목록 이름표·미저장 표시와 개수·빈 폴더·「편집 가능한 레이아웃이 없습니다」·폭 조절), 탭(목록 이름표·닫기)
  - 검색(입력 안내·결과 요약·결과 없음·지우기·해당 줄로 이동)
  - 파일 조작(새 파일·새 폴더·이름변경·삭제와 각 확인 문구, 그리고 모듈 원본이거나 다른 화면이 참조 중이라 막혔을 때의 사유 안내)
  - 단축키 20종의 이름과 도움말 제목
  - 미저장 초안 복원 배너(복원·버리기·이탈 경고·판본 되돌리기 전 경고), 서버 본문이 더 새로울 때의 충돌 바(「내 것 유지」·「서버 것으로」), 자동 줄바꿈 토글
  - 새 모달 2종(파일 만들기·이름변경, 삭제 확인)의 제목
- 레이아웃 코드 편집기의 HTML(`.g7.html`) 기본화에 따른 새 문구(HTML/JSON 서브탭, JSON 읽기 전용 안내와 「오래됨」 배지, 컴파일 오류·경고 패널 제목, 설치본 편집 안내, `.g7.html` 내려받기·복사 버튼과 결과 알림, 조각 식별자 라벨)의 일본어 번역을 추가했습니다.
- 파일명·내용 검색이 쓰는 데이터 소스 이름표(`data_source.layout_search`)의 일본어 번역을 추가했습니다.
- 레이아웃 편집기의 데이터소스 목록에 「회원 알림함」(`data_source.memberNotifications`) 이름을 추가했습니다.
- 레이아웃 편집기 「화면 상태」 고르개의 새 항목 이름 41건을 일본어로 번역했습니다(`editor.state.*`). 없으면 일본어 로케일의 편집기 상태 목록에 한국어가 섞여 보입니다.
  - 비즈뿌리오 탭·템플릿 작성 창, 수출입은행 설정·이력 탭, GDPR 정책 이력·쿠키 분류 펼침, CKEditor5 업로드 선택·삭제 확인
  - 마케팅 채널 창, 인증 앱 등록 단계, 우편번호 표시 방식, 페이지 버전 미리보기
  - 공통 항목인 「창 내용 채움」·「화면 상태 채움」

### Changed

- 모듈·플러그인·템플릿의 설치·제거·업데이트·레이아웃 갱신·활성화·비활성화 확인 문구가 이름 뒤에 종류 단어를 붙이지 않고 이름을 「」로 묶습니다(`admin.{modules,plugins,templates}.modals.*_confirm`). 이름에 종류가 들어 있는 확장이 「Hello モジュールモジュール」처럼 겹쳐 보였습니다. 업데이트 창 코어 호환 경고(`extensions.update_modal.compat_warning_message`)도 제약식 뒤에 「以上」을 붙이지 않습니다.
- 업데이트 화면의 「수정 유지」 설명, 수정한 레이아웃 목록 제목, 안내 문구를 수정한 부분만 남기고 새 버전의 변경을 반영하는 실제 동작에 맞게 바꿨습니다.
- 관리자 로그인 화면의 무기한 잠김 안내(`auth.login.locked_permanent`)가 비밀번호 재설정으로도 풀 수 있음을 알리도록 고쳤습니다.
- 메뉴 편집의 역할 안내(`admin.menus.form.roles_hint`)를 「선택하지 않으면 모든 역할이 접근」 에서 「관리자 역할은 항상 포함」(「管理者ロールは常に含まれます」)으로 바꿨고, 더 이상 쓰지 않는 「すべてのロール」(`admin.menus.info.all_roles`)를 지우고 「ロール未指定」(`admin.menus.info.no_roles`)를 추가했습니다 — 메뉴 역할 저장 시 관리자 역할이 항상 남도록 바뀐 동작에 맞췄습니다.
- 레이아웃 편집 화면 설명(`admin.templates.layout_edit.description`·`page_description`)을 「JSONファイルを編集して…」에서 「画面マークアップ（.g7.html）を編集して…」로 고쳤습니다 — 코드 편집기가 마크업을 열고 저장하며 JSON 은 읽기 전용 산출물이 된 동작에 맞췄습니다.
- 확장 관리 > 플러그인 정보 창 「훅」·「필터」 칸의 설명과 빈 상태 문구(`admin.plugins.modals.hooks_description`·`no_hooks`·`filters_description`·`no_filters`)를 「다른 확장에 제공하는 훅」 뜻에 맞춰 고쳐 번역했습니다.
- 역할 수정 화면의 사용 여부 안내(`admin.roles.form.is_active_hint`)를 「끄면 이 역할로 받은 권한이 즉시 회수되고 새 사용자에게 할당할 수 없다」는 뜻으로 고쳐 번역했습니다 — 역할을 끄면 그 역할의 권한이 바로 빠지도록 바뀐 동작에 맞췄습니다.

### Removed

- 쓰이지 않던 옛 메일 템플릿 편집 창의 레이아웃 편집기 이름(`admin.modal_label.admin_settings.modal_mail_template_form`)
  일본어 번역을 지웠습니다 — 원본 언어 파일에서 같은 키가 빠졌습니다(그 창 조각이 제거됐습니다).
- 방문자 목록의 쓰이지 않는 열 이름(`analytics.visitors.columns.timeline`) 일본어 번역을 지웠습니다 — 원본
  언어 파일에서 같은 키가 빠졌습니다(방문자 목록에 그 열이 없습니다).
- 통계 설정 「적재 방식」 항목의 일본어 번역 4종(`analytics.settings.collection.dispatch_mode`·
  `.dispatch_mode_hint`·`.dispatch_modes.queue`·`.dispatch_modes.sync`)을 지웠습니다 — 설정 항목
  자체가 없어졌습니다.
- 본인인증 메시지 전용 창 5개의 번역 — 관리자 템플릿에서 그 창이 없어졌습니다.

## [1.0.9] - 2026-09-09

### Added

- 관리자 로그인 화면의 2단계 인증(인증번호 입력·다시 받기·처음부터·유효 시각)과 계정 잠금 해제 시각 안내의 일본어 번역을 추가했습니다.
- 환경설정 > 드라이버 「공개 자산 스토리지」 설명에 추가된 문장(레이아웃 배경 이미지 포함, 켠 뒤 올린 파일만 직접 주소로 발급)의 일본어 번역을 갱신했습니다.

## [1.0.8] - 2026-09-06

### Added

- 확장 제거 시 표시되는 「운영자 파일 사본 보관」 안내 제목·설명의 일본어 번역을 추가했습니다 — 모듈·플러그인·템플릿 제거 결과 화면에서 보관 경로 안내가 일본어 로케일로 표시됩니다.
- 확장 제거가 끝난 뒤 결과 화면 제목(「모듈 제거 완료」·「플러그인 제거 완료」·「템플릿 제거 완료」)의 일본어 번역을 추가했습니다 — 종전에는 결과 화면인데 제목이 「제거 확인」으로 남아 있었습니다.
- 환경설정 > 고급의 리버스 프록시 진단 항목(라벨·상태·안내 문구)의 일본어 번역을 추가했습니다.
- 레이아웃 편집기 「필터 보이기/숨기기」·「필터 표시 초기화」 동작의 저장 키·필터 ID 입력 항목 이름을 일본어로 추가했습니다.
- 사이드바 하위 메뉴 펼치기/접기 버튼의 화면 낭독기 라벨을 일본어로 추가했습니다.
- 환경설정 화면의 `.env` 우선 모드 안내와 「`.env` 고정」 배지 문구의 일본어 번역을 추가했습니다.
- 환경설정 > 일반의 「초기 화면 정적 파일」 카드 전체(제목·설명, 게시됨·미게시·비활성·개발 모드 상태 배지, 버전·파일 수·마지막 게시 시각·실행 계정·실패 사유 행, 「지금 다시 만들기」 버튼과 확인 모달)의 일본어 번역을 추가했습니다.
- 레이아웃 편집기의 「초기 화면 정적 파일 상태」 데이터 항목 이름을 일본어로 추가했습니다.

### Changed

- 레이아웃 편집기 「기간 빠르게 선택」의 마지막 선택지 표기를 「今年」에서 「直近1年」으로 바꿨습니다 — 실제 계산 범위가 올해가 아니라 최근 1년이었습니다.

## [1.0.7] - 2026-08-24

### Added

- 환경설정 SEO 탭의 기본 공유 이미지(og:image) 라벨·설명 번역을 추가했습니다.
- 알림 설정 화면의 「사이트맵 재생성 완료」・「사이트맵 재생성 실패」 알림 이름 번역을 추가했습니다.

## [1.0.6] - 2026-08-22

### Added

- 환경설정 > 고급의 아웃바운드 프록시 설정 항목명·설명·입력 안내와 연결 테스트 버튼 라벨의 일본어 번역을 추가했습니다.

## [1.0.5] - 2026-08-19

### Added

- 환경설정 > 드라이버 > 파일 스토리지의 S3 신설 항목 일본어 번역 추가 (`settings.drivers.storage.s3_endpoint*`, `s3_use_path_style*`, `s3_region_desc`) — 엔드포인트 URL·Path-style 토글·리전 입력 도움말이 일본어 로케일에서 자연스럽게 표시됩니다. (#99 @lyg-kaban 님께서 제보해주셨습니다.)
- 환경설정 드라이버 탭의 "공개 자산 스토리지" 카드 문구 일본어 번역을 추가했습니다. (#100 @lyg-kaban 님께서 건의해주셨습니다.)
- 회원 정보 수정 화면의 탈퇴 확인 창 문구 일본어 번역 추가 (`admin.users.modals.withdraw_confirm_*`) — 되돌릴 수 없는 처리라는 안내와 함께 처리되는 항목 목록이 일본어 로케일에서 표시됩니다. (#112 @Tuwasduliebst 님께서 제보해주셨습니다.)

- 드라이버 선택란에 저장된 값이 현재 사용할 수 없는 값일 때 표시되는 안내 문구 일본어 번역을 추가했습니다.
- 환경설정 > 업로드 탭의 「고아 첨부 정리」 카드 문구 일본어 번역을 추가했습니다 (`settings.upload.orphan_cleanup*`, `orphan_retention_days*`) — 자동 정리 토글과 보존기간 입력의 라벨·도움말이 일본어 로케일에서 표시됩니다.

### Changed

- S3 URL 항목의 이름·설명을 공개 URL(CDN) 용도로 명확히 한 문구 개정을 반영했습니다.

### Removed

- 리전 목록 선택 라벨(`settings.drivers.storage.regions.*`) 5종 제거 — 리전이 자유 입력으로 바뀌어 더 이상 사용되지 않습니다.
- 검색엔진 선택 옵션 라벨(`settings.drivers.search_engine.options.*`) 제거 — 검색엔진 목록이 서버 제공 목록으로 바뀌어 더 이상 사용되지 않습니다.

## [1.0.4] - 2026-08-10

### Added

- 확장 업데이트 모달의 "수정 여부 확인 실패" 안내 문구 일본어 번역 추가 (`{modules,plugins,templates}.modals.modified_layouts_check_failed`) — 네트워크 오류로 수정 여부를 확인하지 못했을 때의 경고와 '수정 유지' 권장 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- 공용 문구 3종 일본어 번역 추가 (`common.refresh`, `common.activate`, `common.skip`) — 게시판·상품 카테고리 목록의 새로고침 버튼과 언어팩 재활성화 안내에서 번역되지 않은 내부 문구가 보이던 문제가 해소됩니다.
- 환경설정 > 보안의 2단계 인증 항목 문구 일본어 번역 추가 (`settings.security.two_factor_auth*`) — 항목 이름과 설명이 일본어 로케일에서 자연스럽게 표시됩니다.
- 회원 상세의 계정 잠금 상태 표시와 잠금 해제 버튼 문구 일본어 번역 추가 (`users.detail.unlock*`, `users.detail.lock_status`) — 무기한 잠금·기한부 잠금·정상 상태 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- 언어팩 관리 목록의 "파일 없음" 배지와 다시 설치 버튼 문구 일본어 번역 추가 (`language_packs.badge.files_missing`, `language_packs.actions.reinstall`).
- 일반 설정의 에셋 파일 서빙 방식 항목 문구 일본어 번역 추가 (`settings.general.asset_url_mode*`) — 항목 이름과 설명, 선택지, 자동 감지 결과(확장자를 가로채는 서버 규칙 안내 포함)가 일본어 로케일에서 자연스럽게 표시됩니다.
- 대시보드의 에셋 파일 서빙 방식 불일치 안내 문구 일본어 번역 추가 (`dashboard.asset_url_mode_drift_*`) — 안내 제목과 설명, 환경설정 이동 문구가 일본어 로케일에서 자연스럽게 표시됩니다.
- 환경설정 > 정보 화면에 추가된 OPcache 상태 항목과 비활성 안내 문구 일본어 번역 추가 — 상태 표시와 성능 저하 안내가 일본어 로케일에서도 올바르게 표시됩니다. 비활성 상태 문구는 성능 저하의 체감 정도가 드러나도록 보강했습니다.
- 환경설정 > SEO 화면에 추가된 Sitemap 분할 기준(파일당 URL 수)·Sitemap 압축 항목의 이름·설명 일본어 번역 추가 — 새 항목이 일본어 로케일에서도 올바르게 표시됩니다.
- 환경설정 > SEO 화면에 추가된 Sitemap 다국어 대체 링크(hreflang) 항목의 이름·설명 일본어 번역 추가 — 새 항목이 일본어 로케일에서도 올바르게 표시됩니다.
- 고급 설정에 추가된 Sitemap 캐시 유지 시간 항목의 이름·설명 일본어 번역 추가 — 새 항목이 일본어 로케일에서도 올바르게 표시됩니다.
- 환경설정 > SEO 화면의 Sitemap 생성 진행 상황 표시(대기·생성 중·파일 작성 중·완료·실패 단계, 현재 처리 항목, 누적 URL 수, 실시간/주기 확인 안내) 일본어 번역 추가 — 진행 상황 화면이 일본어 로케일에서도 올바르게 표시됩니다.
- 역할 관리 목록의 「권한 수」 열 제목 일본어 번역 추가.
- 확장 업데이트 모달의 「검색 인덱스 재생성」 선택 항목 문구 일본어 번역 추가 — 항목 이름과 설명(재생성 시 인덱스 잠금·재색인 안내)이 일본어 로케일에서 자연스럽게 표시됩니다.
- 관리자 목록의 총 건수 정확도 표기와 고급 환경설정의 목록 한계값 항목 문구 일본어 번역 추가 — 총 건수를 상한까지만 센 경우의 "N건 이상" 표기와 상한 설정 항목이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 버전 이력의 「이전 버전 더 보기」 버튼 문구 일본어 번역 추가 — 기본 표시 개수를 넘는 오래된 버전을 여는 버튼이 일본어 로케일에서도 정상 표기됩니다.

### Changed

- 환경설정 > SEO 화면의 캐시 항목(SEO 캐시 활성화·캐시 유지 시간, Sitemap 캐시 유지 시간) 안내 문구 일본어 번역을 갱신했습니다 — 비워두면 고급 설정의 값을 따르고 값을 넣으면 그 값이 우선한다는 새 동작을 일본어 로케일에서도 올바르게 안내합니다.

## [1.0.3] - 2026-07-14

### Added

- 환경설정 > 보안 화면의 "내부 네트워크 주소 호출 허용" 항목명·설명 일본어 번역 추가 — 새로 추가된 보안 설정이 일본어 로케일에서도 올바르게 표시됩니다.
- 역할 관리 화면 새로고침 버튼의 일본어 번역 추가 — 일본어 로케일에서도 버튼 설명이 올바르게 표시됩니다.

## [1.0.2] - 2026-07-10

### Added

- 레이아웃 편집기의 페이지 상태 선택 항목(기본 / 모바일 메뉴 펼침) 일본어 번역 추가 — 관리자 베이스 레이아웃을 편집할 때 모바일 메뉴가 펼쳐진 상태를 미리 보며 편집할 수 있고, 그 선택지가 일본어 로케일에서도 올바르게 표시됩니다.

## [1.0.1] - 2026-07-08

### Added

- 관리자 헤더의 "사이트 보기" 링크와 접근 가능한 메뉴 부재 안내(`view_site`·`no_accessible_menus`) 일본어 번역 추가 — 관리자에서 사용자 사이트로 이동하는 링크와 메뉴 접근 권한이 없을 때의 안내가 일본어 로케일에서 자연스럽게 표시됩니다.

### Changed

- 첨부 개수 초과 안내 문구(`attachment.upload_limit_exceeded`)를 이미지 전용 표현에서 일반 파일에도 맞는 범용 표현으로 갱신했습니다 — 한국어/영어 원문 변경에 맞춰 일본어 번역을 동기화했습니다.

## [1.0.0] - 2026-07-01

### Added

- 관리자 대시보드 개편 신규 텍스트 일본어 번역 추가 — 상단 배지의 활성 템플릿/활성 언어팩 수 라벨(`stats.active_templates`·`active_language_packs`), "최근 알림" 위젯(`recent_notifications.*`), 데이터 소스 선택 라벨(`data_source.dashboard_recent_notifications`)이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 트리의 모달 화면명 일본어 번역 추가 (`modal_label.*` — 회원 삭제 확인·언어팩 설치·플러그인 상세·매니페스트 미리보기 등) — 위지윅 편집기 트리의 모달 노드가 영문 식별자 대신 일본어 화면명으로 표시됩니다.
- 레이아웃 편집기 데이터 소스·편집기 라벨 일본어 번역 동기화 (`editor.data_source.*` 등 신규/누락 키) — 속성 패널의 데이터 소스 표시 명칭 등 편집기 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 배열 항목 편집기·인플레이스 라벨 일본어 번역 추가 (`editor.array_item.*`·`editor.array_field.*`·탭/메뉴/컬럼/액션/카드/차트 항목 라벨 등) — 탭 네비게이션·메뉴·표 컬럼 등 배열 prop 의 항목 단위 편집 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 관리자 컴포넌트 속성 컨트롤·컴포넌트 라벨 일본어 번역 추가 (`editor.control.*`·`editor.component.*` — 관리자 템플릿 컴포넌트 전수 속성 편집 충실화에 따른 신규 라벨) — 속성/동작 탭 컨트롤과 팔레트 컴포넌트명이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 표 셀 배경색·내부 여백 카탈로그 및 표 셀(Td/Th) 컴포넌트 라벨 일본어 번역 추가 (`editor.cell_fill.*`·`editor.cell_padding.*`·`editor.component.{td,th}`) — 셀 배경색 프리셋 색·내부 여백 단계 라벨과 표 셀 컴포넌트명이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 데이터 정의 빌트인(차트 데이터/다중 배열/중첩 컬럼) 편집 라벨 일본어 번역 추가 (`editor.array_group.*`·`editor.col_type.*`·`editor.array_field.{chart_name,chart_value,chart_color,chart_series,chart_data,col_type,placeholder}`·`editor.array_item.{chart_slice,chart_dataset,card_column}`) — 차트 데이터셋·도넛 데이터·동적 필드 컬럼 등 구조적 데이터 편집 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 관리자 대시보드 및 템플릿 정보 모달의 신규 텍스트 일본어 번역 추가 (대시보드 배지·차트·외부 리소스 섹션 등).
- 공통 "목록" 버튼 라벨 일본어 번역 추가 (`一覧`).
- 레이아웃 편집 화면 트리 구조 및 확장 버전 히스토리·미리보기 모달의 신규 텍스트 일본어 번역 추가.
- 레이아웃 확장 항목의 오버라이드 표시 뱃지 텍스트 일본어 번역 추가.
- 템플릿 관리 화면의 `[코드 편집]` 과 `[레이아웃 편집]` 2버튼 분리에 따른 신규 라벨 일본어 번역 추가.
- 레이아웃 편집기 표(Table) 컴포넌트 라벨 일본어 번역 추가 (`editor.component.table`)
- 레이아웃 편집기 정렬 박스 on/off 라벨 일본어 번역 추가 (`editor.control.flex_enable.{on,off}`) — 디바이스별 정렬 박스 적용/해제 2상태 선택 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 색 컨트롤 프리셋 색 라벨 일본어 번역 추가 (`editor.control.color_preset.*`) — 글자색·배경색 컨트롤의 프리셋 색(회색 단계·흰색·파랑·빨강·초록) 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 신규 스타일 컨트롤 라벨 일본어 번역 추가 (`editor.control.{box_shadow,border_style,border_color,border_radius,opacity,overflow,font_bold,font_italic,text_underline,whitespace,toggle}.*` + `text_align.justify` + `color_preset.gray_300`) — 그림자·테두리·모서리 둥글기·투명도·스크롤·굵게/기울임/밑줄·줄바꿈·양쪽 정렬 컨트롤 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 페이지 상태 토글 라벨 일본어 번역 추가 (`editor.state.*`) — 캔버스 툴바의 페이지 상태(로그인/검증 실패·서브탭·신규 작성 모드·페이지 상세 기본/첨부 펼침 등) 미리보기 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 속성 탭 컨트롤 라벨 일본어 번역 추가 (`editor.control.{icon_name,img_src,img_alt,link_href,link_target,input_type,input_placeholder,input_name,input_required,input_disabled,field_label,field_error,field_helper,html_for,textarea_rows,elem_id,select_placeholder,select_options,component_size,button_variant,component_disabled}.*`) — 아이콘·이미지·링크·입력 필드·선택지 등 비-스타일 속성 편집 컨트롤 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 파일 업로더 이미지 개수 상한 초과 안내(`attachment.upload_limit_exceeded`) 일본어 번역 추가 — 이미지 첨부가 상한을 초과하면 일본어 로케일에서 안내 문구가 자연스럽게 표시됩니다.
- 회원 목록 일괄 작업 영역의 "상태 변경" 라벨(`users.bulk_status_change`) 일본어 번역 추가 — 회원 목록 일괄 작업 바의 상태 변경 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 신규 컴포넌트 속성 컨트롤·컴포넌트 라벨 일본어 번역 추가 (`editor.control.{as_*,af_*,tt_*,nc_*,cs_*,sh_*}` + `editor.component.section_header` + `layout_editor.*.section_header`) — 관리자 사이드바·푸터·테마 토글·알림 센터·컬럼 선택기·섹션 헤더 컴포넌트의 속성 편집 컨트롤과 팔레트 컴포넌트명·섹션 헤더 기본 문구가 일본어 로케일에서 자연스럽게 표시됩니다.

### Changed

- 본인인증 정책 편집 안내 문구(`declared_policy_notice`)의 일본어 번역을 호스트 템플릿 변경에 맞춰 정정 — 편집 가능 범위가 "키·강제 시점·강제 위치만 변경 불가, 그 외 자유 편집"으로 갱신됨에 따라 일본어 안내도 동일하게 반영
- 관리자 대시보드 게시판 영역이 게시판 모듈로 이전됨에 따라 옛 게시판 라벨(상단 빠른 진입 버튼·통계 카드)을 정리하고, 다른 영역의 일본어 번역도 호스트 템플릿 기준으로 재동기화

### Removed

- 템플릿 관리 화면의 위지윅 편집 버튼 라벨 번역 제거 (코어에서 MVP 위지윅 편집기 제거에 동기화).
- 대시보드에서 제거된 "시스템 리소스" 데이터 소스 라벨(`data_source.dashboard_resources`·`dashboard_resources_ws`)의 일본어 번역을 정리했습니다.

## [1.0.0-beta.2] - 2026-05-15

### Added

- 코어 업데이트 안내 모달의 신규 텍스트 5건에 대한 일본어 번역 추가 (`sudo` 권장 안내 / 외부 업그레이드 가이드 링크 라벨 등).

## [1.0.0-beta.1] - 2026-05-11

### Added

- 기본 관리자 템플릿(sirsoft-admin_basic)의 일본어 번들 언어팩 초기 제공
