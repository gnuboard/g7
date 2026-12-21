# Admin Basic — 레이아웃

> 레이아웃 목록과 라우트 매핑 · 진입점: [AGENTS.md](../AGENTS.md)

## 레이아웃 목록

<!-- @generated:layouts START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
레이아웃 230개 (루트: `layouts` — 작성 지점은 `.g7.html`, 짝 `.json` 은 `php artisan layout:decompile <경로> --sync` 굽기 산출).

| 그룹 | 개수 |
|---|---|
| `(root)` | 42개 |
| `auth` | 1개 |
| `errors` | 7개 |
| `partials` | 180개 |

| 레이아웃 | 그룹 | 종류 | extends |
|---|---|---|---|
| `_admin_base` | `(root)` | partial | - |
| `admin_activity_log_list` | `(root)` | 화면 | `_admin_base` |
| `admin_analytics_actions` | `(root)` | 화면 | `_admin_base` |
| `admin_analytics_bots` | `(root)` | 화면 | `_admin_base` |
| `admin_analytics_diagnostics` | `(root)` | 화면 | `_admin_base` |
| `admin_analytics_environment` | `(root)` | 화면 | `_admin_base` |
| `admin_analytics_overview` | `(root)` | 화면 | `_admin_base` |
| `admin_analytics_pages` | `(root)` | 화면 | `_admin_base` |
| `admin_analytics_patterns` | `(root)` | 화면 | `_admin_base` |
| `admin_analytics_privacy_requests` | `(root)` | 화면 | `_admin_base` |
| `admin_analytics_realtime` | `(root)` | 화면 | `_admin_base` |
| `admin_analytics_referrers` | `(root)` | 화면 | `_admin_base` |
| `admin_analytics_regions` | `(root)` | 화면 | `_admin_base` |
| `admin_analytics_settings` | `(root)` | 화면 | `_admin_base` |
| `admin_analytics_visitor_detail` | `(root)` | 화면 | `_admin_base` |
| `admin_analytics_visitors` | `(root)` | 화면 | `_admin_base` |
| `admin_dashboard` | `(root)` | 화면 | `_admin_base` |
| `admin_forgot_password` | `(root)` | 화면 | - |
| `admin_home` | `(root)` | 화면 | `_admin_base` |
| `admin_identity_logs` | `(root)` | 화면 | `_admin_base` |
| `admin_language_pack_list` | `(root)` | 화면 | `_admin_base` |
| `admin_language_packs` | `(root)` | 화면 | `admin_language_pack_list` |
| `admin_login` | `(root)` | 화면 | - |
| `admin_member_notification_list` | `(root)` | 화면 | `_admin_base` |
| `admin_menu_list` | `(root)` | 화면 | `_admin_base` |
| `admin_module_language_packs` | `(root)` | 화면 | `admin_language_pack_list` |
| `admin_module_list` | `(root)` | 화면 | `_admin_base` |
| `admin_notification_log_list` | `(root)` | 화면 | `_admin_base` |
| `admin_plugin_language_packs` | `(root)` | 화면 | `admin_language_pack_list` |
| `admin_plugin_list` | `(root)` | 화면 | `_admin_base` |
| `admin_reset_password` | `(root)` | 화면 | - |
| `admin_role_form` | `(root)` | 화면 | `_admin_base` |
| `admin_role_list` | `(root)` | 화면 | `_admin_base` |
| `admin_schedule_list` | `(root)` | 화면 | `_admin_base` |
| `admin_settings` | `(root)` | 화면 | `_admin_base` |
| `admin_template_language_packs` | `(root)` | 화면 | `admin_language_pack_list` |
| `admin_template_layout_edit` | `(root)` | 화면 | `_admin_base` |
| `admin_template_list` | `(root)` | 화면 | `_admin_base` |
| `admin_user_detail` | `(root)` | 화면 | `_admin_base` |
| `admin_user_form` | `(root)` | 화면 | `_admin_base` |
| `admin_user_list` | `(root)` | 화면 | `_admin_base` |
| `identity_challenge` | `auth` | 화면 | `_admin_base` |
| `401` | `errors` | 화면 | `_admin_base` |
| `403` | `errors` | 화면 | `_admin_base` |
| `404` | `errors` | 화면 | `_admin_base` |
| `500` | `errors` | 화면 | `_admin_base` |
| `503` | `errors` | 화면 | `_admin_base` |
| `default` | `errors` | 화면 | `_admin_base` |
| `maintenance` | `errors` | 화면 | `_admin_base` |
| `_identity_challenge_modal` | `partials` | partial | - |
| `_modal_changelog` | `partials` | partial | - |
| `_modal_license` | `partials` | partial | - |
| `_modal_lifecycle_warnings` | `partials` | partial | - |
| `_modal_notification_delete_all_confirm` | `partials` | partial | - |
| `_package_integrity_notice` | `partials` | partial | - |
| `_extension_update_advanced` | `partials` | partial | - |
| `_extension_update_status` | `partials` | partial | - |
| `_layout_sync_preview` | `partials` | partial | - |
| `_modal_extension_update_result` | `partials` | partial | - |
| `_partial_datagrid` | `partials` | partial | - |
| `_partial_filter` | `partials` | partial | - |
| `_modal_label_delete` | `partials` | partial | - |
| `_modal_purge_all` | `partials` | partial | - |
| `_modal_reaggregate` | `partials` | partial | - |
| `_modal_retro_anonymize` | `partials` | partial | - |
| `_modal_row_trend` | `partials` | partial | - |
| `_modal_subject_delete` | `partials` | partial | - |
| `_partial_kpi_row` | `partials` | partial | - |
| `_partial_notification_definitions` | `partials` | partial | - |
| `_partial_period_bar` | `partials` | partial | - |
| `_partial_realtime_bar` | `partials` | partial | - |
| `_partial_report_grid` | `partials` | partial | - |
| `_partial_status_alerts` | `partials` | partial | - |
| `_analytics_widget` | `partials` | partial | - |
| `_content` | `partials` | partial | - |
| `_modal_log_detail` | `partials` | partial | - |
| `_modal_purge_confirm` | `partials` | partial | - |
| `_partial_datagrid` | `partials` | partial | - |
| `_partial_filter` | `partials` | partial | - |
| `_content` | `partials` | partial | - |
| `_drawer_manifest_preview` | `partials` | partial | - |
| `_modal_detail` | `partials` | partial | - |
| `_modal_install` | `partials` | partial | - |
| `_modal_install_bundled` | `partials` | partial | - |
| `_modal_refresh_cache` | `partials` | partial | - |
| `_modal_slot_conflict` | `partials` | partial | - |
| `_modal_uninstall` | `partials` | partial | - |
| `_modal_update` | `partials` | partial | - |
| `_partial_datagrid` | `partials` | partial | - |
| `_partial_filter` | `partials` | partial | - |
| `_modal_bulk_roles_confirm` | `partials` | partial | - |
| `_modal_delete` | `partials` | partial | - |
| `_modal_editing_confirm` | `partials` | partial | - |
| `_panel_bulk_roles` | `partials` | partial | - |
| `_panel_detail` | `partials` | partial | - |
| `_panel_form` | `partials` | partial | - |
| `_panel_menu_list` | `partials` | partial | - |
| `_panel_view` | `partials` | partial | - |
| `_drawer_manifest_preview` | `partials` | partial | - |
| `_modal_deactivate_integrations` | `partials` | partial | - |
| `_modal_detail` | `partials` | partial | - |
| `_modal_extension_license` | `partials` | partial | - |
| `_modal_force_activate` | `partials` | partial | - |
| `_modal_force_deactivate` | `partials` | partial | - |
| `_modal_install` | `partials` | partial | - |
| `_modal_manual_install` | `partials` | partial | - |
| `_modal_reactivate_language_packs` | `partials` | partial | - |
| `_modal_refresh_layouts` | `partials` | partial | - |
| `_modal_uninstall` | `partials` | partial | - |
| `_modal_update` | `partials` | partial | - |
| `_modal_log_detail` | `partials` | partial | - |
| `_partial_datagrid` | `partials` | partial | - |
| `_partial_filter` | `partials` | partial | - |
| `_drawer_manifest_preview` | `partials` | partial | - |
| `_modal_deactivate_integrations` | `partials` | partial | - |
| `_modal_detail` | `partials` | partial | - |
| `_modal_extension_license` | `partials` | partial | - |
| `_modal_force_activate` | `partials` | partial | - |
| `_modal_force_deactivate` | `partials` | partial | - |
| `_modal_install` | `partials` | partial | - |
| `_modal_manual_install` | `partials` | partial | - |
| `_modal_reactivate_language_packs` | `partials` | partial | - |
| `_modal_refresh_layouts` | `partials` | partial | - |
| `_modal_uninstall` | `partials` | partial | - |
| `_modal_update` | `partials` | partial | - |
| `_modal_delete` | `partials` | partial | - |
| `_modal_bulk_status` | `partials` | partial | - |
| `_modal_delete` | `partials` | partial | - |
| `_modal_duplicate` | `partials` | partial | - |
| `_modal_form` | `partials` | partial | - |
| `_modal_history` | `partials` | partial | - |
| `_modal_queue_confirm` | `partials` | partial | - |
| `_modal_queue_job_detail` | `partials` | partial | - |
| `_modal_run` | `partials` | partial | - |
| `_modal_security` | `partials` | partial | - |
| `_partial_filter_section` | `partials` | partial | - |
| `_partial_schedule_datagrid` | `partials` | partial | - |
| `_queue_failed_grid` | `partials` | partial | - |
| `_queue_logs_grid` | `partials` | partial | - |
| `_queue_pending_grid` | `partials` | partial | - |
| `_status_card` | `partials` | partial | - |
| `_tab_queue` | `partials` | partial | - |
| `_tab_schedules` | `partials` | partial | - |
| `_modal_cache_delete` | `partials` | partial | - |
| `_modal_core_changelog` | `partials` | partial | - |
| `_modal_core_update_guide` | `partials` | partial | - |
| `_modal_core_update_result` | `partials` | partial | - |
| `_modal_cron_token_rotate` | `partials` | partial | - |
| `_modal_embed_provider_form` | `partials` | partial | - |
| `_modal_extension_trust_key_add` | `partials` | partial | - |
| `_modal_extension_trust_key_delete` | `partials` | partial | - |
| `_modal_identity_policy_delete` | `partials` | partial | - |
| `_modal_identity_policy_form` | `partials` | partial | - |
| `_modal_ip_restriction_rule_form` | `partials` | partial | - |
| `_modal_member_field_delete` | `partials` | partial | - |
| `_modal_member_field_form` | `partials` | partial | - |
| `_modal_member_field_required` | `partials` | partial | - |
| `_modal_notification_channel_off_confirm` | `partials` | partial | - |
| `_modal_notification_definition_reset` | `partials` | partial | - |
| `_modal_notification_identity_definition_add` | `partials` | partial | - |
| `_modal_notification_identity_definition_delete` | `partials` | partial | - |
| `_modal_notification_template_form` | `partials` | partial | - |
| `_modal_notification_template_preview` | `partials` | partial | - |
| `_modal_password_confirm` | `partials` | partial | - |
| `_modal_password_expiry_run` | `partials` | partial | - |
| `_modal_privacy_run` | `partials` | partial | - |
| `_modal_privacy_targets` | `partials` | partial | - |
| `_modal_static_cache_republish` | `partials` | partial | - |
| `_modal_thumbnail_pregenerate` | `partials` | partial | - |
| `_modal_thumbnail_purge` | `partials` | partial | - |
| `_modal_unsaved_tab_switch` | `partials` | partial | - |
| `_tab_advanced` | `partials` | partial | - |
| `_tab_content` | `partials` | partial | - |
| `_tab_drivers` | `partials` | partial | - |
| `_tab_general` | `partials` | partial | - |
| `_tab_identity` | `partials` | partial | - |
| `_tab_identity_basic` | `partials` | partial | - |
| `_tab_identity_messages` | `partials` | partial | - |
| `_tab_identity_policies` | `partials` | partial | - |
| `_tab_identity_providers` | `partials` | partial | - |
| `_tab_info` | `partials` | partial | - |
| `_tab_language_packs` | `partials` | partial | - |
| `_tab_mail` | `partials` | partial | - |
| `_tab_member` | `partials` | partial | - |
| `_tab_member_avatar` | `partials` | partial | - |
| `_tab_member_display_name` | `partials` | partial | - |
| `_tab_member_fields` | `partials` | partial | - |
| `_tab_member_fields_cards` | `partials` | partial | - |
| `_tab_member_nickname` | `partials` | partial | - |
| `_tab_member_profile` | `partials` | partial | - |
| `_tab_notification_definitions` | `partials` | partial | - |
| `_tab_privacy` | `partials` | partial | - |
| `_tab_security` | `partials` | partial | - |
| `_tab_security_activity_log` | `partials` | partial | - |
| `_tab_security_csp` | `partials` | partial | - |
| `_tab_security_extension_trust` | `partials` | partial | - |
| `_tab_security_ip_restriction` | `partials` | partial | - |
| `_tab_security_password_policy` | `partials` | partial | - |
| `_tab_seo` | `partials` | partial | - |
| `_tab_system` | `partials` | partial | - |
| `_tab_update` | `partials` | partial | - |
| `_tab_upload` | `partials` | partial | - |
| `_modal_extension_preview_layout` | `partials` | partial | - |
| `_modal_extension_version_history` | `partials` | partial | - |
| `_modal_file_delete_confirm` | `partials` | partial | - |
| `_modal_file_form` | `partials` | partial | - |
| `_modal_version_history` | `partials` | partial | - |
| `_compat_check_section` | `partials` | partial | - |
| `_drawer_manifest_preview` | `partials` | partial | - |
| `_modal_activate` | `partials` | partial | - |
| `_modal_deactivate` | `partials` | partial | - |
| `_modal_detail` | `partials` | partial | - |
| `_modal_extension_license` | `partials` | partial | - |
| `_modal_force_activate` | `partials` | partial | - |
| `_modal_install` | `partials` | partial | - |
| `_modal_manual_install` | `partials` | partial | - |
| `_modal_reactivate_language_packs` | `partials` | partial | - |
| `_modal_refresh_layouts` | `partials` | partial | - |
| `_modal_uninstall` | `partials` | partial | - |
| `_modal_update` | `partials` | partial | - |
| `_tab_admin` | `partials` | partial | - |
| `_tab_user` | `partials` | partial | - |
| `_modal_bulk_roles` | `partials` | partial | - |
| `_partial_filter_section` | `partials` | partial | - |
| `_member_fields` | `partials` | partial | - |
| `_member_fields_view` | `partials` | partial | - |
| `_content_section` | `partials` | partial | - |
| `_header_section` | `partials` | partial | - |
| `_info_card` | `partials` | partial | - |
| `template_partial_test` | `(root)` | 화면 | `_admin_base` |
<!-- @generated:layouts END -->

<!-- @intent START -->
그룹은 "이 파일이 독립된 화면 URL을 갖는가"로 나뉩니다 — `(root)`/`auth`/`errors`/`overrides` 는
라우트에 직접 매핑되는 화면이고, `partials`(110개, 전체의 76%)는 화면에 `extends`/포함되는
조각(탭·모달·패널)이라 그 자체로는 URL이 없습니다. partial 비중이 압도적으로 큰 것은 관리자
화면 하나가 보통 탭 여러 개 + 모달 여러 개로 구성되기 때문입니다(예: 확장 관리 화면 하나가
설치/삭제/업데이트/강제활성화 등 모달을 5~10개씩 갖습니다).

이 목록은 코드에서 실측되므로 구체적인 개수·파일명을 프로즈에 하드코딩해 반복하지 않습니다
— 과거 버전 문서가 손으로 그린 전체 페이지 트리(약 20개 화면 기준)는 이미 145개로 늘어난
현재 상태와 크게 어긋나 있었습니다. 전체 목록은 항상 위 생성 표를 신뢰합니다.

### 화면 유형별 구성 패턴

새 관리자 화면을 만들 때 아래 패턴 중 가장 가까운 것을 참고합니다(구체적 파일명이 아니라
**구조**를 재사용하는 것이 목적입니다 — 실제 예시 파일은 위 표에서 비슷한 이름을 찾습니다).

**목록 화면**: `extends: _admin_base`, `slots.content` 에 `PageHeader`(제목·액션) →
`FilterGroup`(선택) → `DataGrid`/`CardGrid`(목록) → `Pagination`. data_sources 는
`auto_fetch: true` + `params`에 `_local.page`/`per_page` 바인딩. 삭제·상태변경은 `apiCall`,
상세/수정 이동은 `navigate`, 필터·페이지네이션은 `setState`. 목록 컨텍스트 왕복 규약
(`mergeQuery`)을 지킵니다(§코어 AGENTS.md).

**상세 화면**: `extends: _admin_base`, `data_sources`에 `route.id` 기반 상세 API,
`slots.content`에 `PageHeader` + `Card` 여러 개(기본 정보/활동 내역/권한 정보 등 섹션별 분리).

**폼 화면(생성/수정 겸용)**: `route.id` 존재 여부로 생성/수정을 분기, `Form` 안에
`FormField`+`Input`/`Select`/`Toggle` 조합. `Button` 은 `type="button"` 명시(submit 방지),
서버 검증 에러는 `FormField` 의 `error` prop 으로 표시.

**설정(탭) 화면**: `TabNavigation` + `activeTab` 상태에 따라 `_tab_*.json` partial 을
조건부 렌더링. 탭 전환은 `setState`, 저장은 `apiCall`, 파괴적 동작 확인은 `openModal`.

**확장 관리 화면**(모듈/플러그인/템플릿 목록): `DataGrid`/`CardGrid` + `StatusBadge`(상태) +
`ActionMenu`(설치/활성화/비활성화/삭제/업데이트) + `ExtensionBadge`. 설치·삭제·업데이트마다
전용 확인 모달(`_modal_install`/`_modal_uninstall`/`_modal_update` 등)을 개별 파일로 분리 —
한 모달에 여러 동작을 조건 분기로 몰아넣지 않습니다(모달마다 문구·부작용이 다릅니다).
업데이트 모달의 성공 토스트는 서버 응답 문구(`response.message`)를 띄웁니다 — 업데이트할 것이 없었으면
「업데이트할 내용이 없습니다」가 옵니다. 실패 분기는 409(같은 확장의 업데이트가 이미 진행 중 — 버튼 연속 클릭,
Artisan 커맨드와 동시 실행)를 오류 상자 없이 안내 토스트로 보여 주고 진행 표시를 풉니다. 커맨드가 업데이트하는
동안 409 를 받고도 진행 표시를 켜 두면 취소 버튼까지 잠겨 창을 닫을 수 없기 때문입니다.
업데이트 모달의 「레이아웃 전략」 라디오는 `layout_strategy` 를 요청 본문에 싣습니다. 「수정 유지(keep)」 는 운영자가
고친 레이아웃·확장 조각을 통째로 두는 것이 아니라 고친 부분은 유지하고 손대지 않은 부분에 새 버전을 병합하므로, 설명·
목록 제목·안내 문구(`layout_strategy_keep_desc`·`modified_layouts_list_title`·`modified_layouts_keep_notice`)도 그 뜻으로
씁니다. 목록은 유지를 골랐고 수정본이 있을 때만 보이며, 병합 결과 요약은 서버가 성공 문구 뒤에 붙여 보내므로 모달 마크업이
따로 그리지 않습니다(규칙: 코어 `docs/extension/extension-update-system.md` §10).
설치·업데이트·레이아웃 갱신 창(템플릿·모듈·플러그인 9개)에는 기본 접힌 「고급 설정」이 있고, 그 안의 라디오가 레이아웃 설치
소스(`자동(권장)` = auto / `원본 JSON 우선(문제 해결용)` = json)를 `layout_source` 로 요청 본문에 싣습니다. 값과 접힘은
`_global.{template|module|plugin}LayoutSource`·`…LayoutSourceOpen` 에 두고, **창을 여는 모든 지점과 성공 뒤 초기화**에서
auto·접힘으로 되돌립니다 — 한 곳이라도 빠지면 직전에 고른 json 이 다음 확장의 창으로 샙니다(1.1.1~, 코어 7.1.1 필요).

**본인인증 메일 문구**(7.1.0~): 별도 편집 화면 없이 「알림 설정」 탭의 분류 칩 「본인인증」에서 일반 알림과 같은 카드·
편집 모달로 다룹니다. 본인인증 탭의 「메시지」 하위 구획(`_tab_identity_messages`)은 그 자리로 가는 안내 상자만 남습니다.

**본인인증 정책 목록의 검색·필터·쪽 넘김**(7.1.0~): `_tab_identity_policies` 의 목록 조작은 모두 `navigate`(replace)에 `refetch_data_sources="policies"` 를 붙여 정책 목록 소스만 다시 받습니다. 붙이지 않으면 쿼리 갱신이 설정 본체(`settings`, initLocal)까지 다시 받아 같은 탭 위쪽에서 고친 칸이 저장된 값으로 돌아가고 「변경 있음」이 풀립니다. 새 목록 조작을 더할 때도 같은 속성을 붙이고, 레이아웃 테스트 `admin-settings-unsaved-tab-confirm.test.ts` 가 이를 잠급니다.

**본인인증 정책 편집 창의 「인증 수단」**(7.1.6~): 정책의 `provider_id` 는 **인정할 수단**입니다 — 지정하면 그 수단으로 받은 본인인증만 인정하고, 빈 선택지(`admin.identity.policies.form.use_default_provider` 「(지정 안 함 — 모든 수단 인정)」)면 어떤 수단이든 인정합니다. 선택 상자 아래 안내(`provider_id_desc`)가 이 뜻을 알리고, 서버가 등록되지 않은 수단·목적 미지원 수단을 422 로 거부하면 `errors.provider_id[0]` 을 그 아래에 보입니다. 모듈판 정책 창(게시판·이커머스 환경설정)도 같은 키·같은 구조를 씁니다.

**전체 화면 본인인증의 [다시 보내기] 는 정책·수단을 싣는다**(관리자 화면, 코어 7.1.6~): `auth/identity_challenge` 는 상태 조회(`GET /api/identity/challenges/{id}`) 성공 시 응답의 `provider_id`·`policy_key` 를 `_local.provider_id`·`_local.policy_key` 에 담고, 재전송 요청 본문 2곳(코드 입력형·링크형)에 함께 싣습니다. 코어 7.1.6 은 정책이 지정한 수단으로 받은 인증만 인정하고 정책 키가 있으면 그 수단으로만 발급하므로(다른 수단이면 422), 이 두 값을 빼면 다시 보낸 인증이 기본 수단(메일)으로 발급되어 정책을 통과하지 못합니다. 잠금: `__tests__/layouts/identity-challenge-target-and-policy.test.ts`.

**에러 화면**(`errors/*.json`): `_admin_base` 를 extends 하고 content 슬롯만 채운다(사이드바·머리글은 베이스가 그린다).
`Div`(중앙 정렬) 안에 `Icon`+`H1`(코드)+`H2`(제목)+`P`(메시지)+`A`(홈 이동). `errors/default` 는 코드별 레이아웃이 없는
코드(400·422·429·502·504 등)를 맡는 공통 오류 화면으로 `template.json` 의 `error_config.layouts.default` 에 등록돼 있다 —
코드를 박지 않고 엔진이 넘기는 `{{errorCode}}` 를 보이며 새로고침(`refresh`) 단추를 홈 단추 앞에 둔다. 이 등록이 없으면 엔진 내장
오류 화면이 사이드바와 머리글까지 덮는다.

### `_admin_base.g7.html` 에 대한 정정

과거 버전 문서는 `_admin_base.g7.html` 이 `init_actions: [initTheme, initMenuFromUrl]` 를 갖는다고
적었으나, 현재 `_admin_base.g7.html` 에는 `init_actions` 키 자체가 없습니다 — 두 핸들러는 현재
`_admin_base` 를 상속하지 않는 인증 화면(`admin_login`/`admin_forgot_password`/
`admin_reset_password`)에서만 호출됩니다. 사이드바 접힘 상태 복원(`initSidebar`)은 레이아웃이
아니라 템플릿 부트스트랩(`src/index.ts`)에서 직접 호출됩니다. `_admin_base` 를 고칠 때 이
문서의 낡은 구조를 그대로 믿지 말고 실제 JSON 을 확인하세요.

### 외부 인증과 관리자 화면 (코어 7.2.0)

코어 7.2.0 이 연 외부 인증 확장점을 관리자 화면이 받는 자리입니다. 확장이 없으면 모두 지금 화면 그대로입니다.

- `admin_login` — 로그인 성공 분기를 이름 붙은 액션 `applyAdminLoginResult` 하나로 모았습니다. 폼 제출(`login`)과
  `<init>` 의 로그인 인계 교환(`?login_handoff={코드}` → `loginHandoff`, 관리자 경로)이 같은 분기를 씁니다 — 두 곳에 복제하지
  않습니다. 인계 교환은 상태 초기화 **뒤**에 하고, 코드는 한 번만 통하므로 주소에서 지웁니다.
- 같은 화면의 나머지 분기: 이메일 칸을 벗어날 때 `POST /api/auth/admin/login/discover` 로 수단을 묻고 외부 수단이면 비밀번호 칸 대신
  「… 계정으로 계속」(`_global.adminLoginDiscovery`·`adminLoginDiscoveryFor` — 폼 저장소 `_local` 과 분리해, 판정 요청 중 친 비밀번호가 응답 처리에 지워지지 않게 한다) / 403 `auth.password_auth_disabled` 는 오류 아래 그 수단으로 가는 버튼(`_local.loginAlternate*`) /
  409 `auth.external_step_required` 는 그 주소로 이동 / 칸 종류는 `_global.appConfig.auth.login_identifier.admin` / 자동 이동은
  `_global.appConfig.auth.auto_redirect.admin`(쿼리 `local`·`login_handoff`·`sso_error`·`sso_pending`·`sso_link` 가 있으면 멈춤 — 오류로 돌아온
  화면이 다시 떠나면 무한 왕복이 된다), 켜진 사이트면 하단에 `?local=1` 링크(비상 계정 진입로).
- 판정이 외부 수단이면 「… 계정으로 계속」 위에 「… 계정으로 로그인하는 이메일입니다」 안내(`login_discovery_notice`)를, `?local=1` 로 들어오면 폼 위에 비상 계정 로그인 화면 안내(`login_local_notice`)를 보입니다.
- 오류 안내 데이터는 `error.errors.*`(`code`, `redirect_url`, `method_label`)로 읽습니다 — `error.data` 는 audit 규칙이 막습니다.
- 확장점 `admin_login_extensions` — 로그인 폼 아래 빈 슬롯. 다른 관리자 로그인 수단(회사 계정 버튼 등)을 확장이 붙입니다.
- `admin_user_form` — 등록 화면 「비밀번호 없이 만들기」(`create_without_password`, 켜면 비밀번호 두 칸을 숨기고 이미 적은 값도 비운다).
  수정 화면은 응답 `locked_fields` 에 든 칸을 `disabled` 로 두고 안내를 붙입니다(서버도 다른 값이면 422 `user.field_locked`).
  회원 상세의 `password_status.can_set` 이 false 면(비밀번호 인증 정책이 막는 회원 — 회사 계정 로그인 강제 등) 비밀번호 칸·규칙·본인 확인 자리 대신
  `password_status.set_blocked_message` 안내(`password_unsettable_notice`)를 보입니다. 저장 403 은 서버 문구를, 없을 때만 「권한이 없습니다」 를 보입니다(7.2.0).
- `admin_user_detail` — 상단 「모든 기기에서 로그아웃」 + 확인 모달 → `POST /api/admin/users/{uuid}/sessions/revoke`.
- 보안 탭 첫 카드 「회원가입」 — 「일반 회원가입 받기」(`security.registration_enabled`).
- 재확인 관문(회원 수정 화면의 본인 비밀번호 첫 설정, 앱 키 재생성 모달)은 수단을 고정하지 않습니다 — 응답이 `render_hint=external_redirect`
  면 그 주소로 갔다가 `?verification_token=` 을 들고 돌아옵니다(`admin_user_form` 의 `<init>` 이 폼 값으로 옮긴다).
  428 을 받은 본인인증 launcher 도 challenge 요청에 지금 화면 경로(`return_path`)를 실어, 외부 수단을 거친 뒤 같은 관리자 화면으로 돌아옵니다.
- `admin_forgot_password`·`admin_reset_password` — 비밀번호 인증이 막힌 계정은 오류 아래 그 수단으로 가는 버튼(`forgotAlternate*`·`resetAlternate*`).
  재설정 화면의 막힘 안내는 일반 오류 상자와 나뉜 상자(`reset_blocked_notice`, 문구 `resetBlockedMessage`)입니다 — 링크 검증(blocking)의
  오류 처리기는 화면 `<init>` 보다 먼저 돌아서, `<init>` 이 비우는 일반 오류 키(`resetError`)에 담으면 화면에 닿기 전에 지워집니다.
  두 화면 모두 요청에 `redirect_prefix=admin` 을 실어 다른 수단 주소가 관리자 로그인(`guard=admin`)으로 옵니다.
- 회원 목록 열은 확장이 오버레이 `inject_props` `_append` 로 늘립니다 — 대상은 표 `users_data_grid` 의 `columns` 와 열 선택기
  **`column_selector`**(`id="admin_user_list_columns"` 는 저장 키 prop 이라 대상이 아니다)의 `columns`·`defaultColumns`.

### `admin_login.json` 의 2단계 인증(인증번호) 단계

보안 설정에서 2단계 인증을 켠 사이트에서는 관리자 로그인 응답도 두 형태로 갈립니다 — 정상
로그인과 인증번호 요구(challenge)입니다. `admin_login.json` 은 그 둘을 같은 카드 안에서 단계
전환으로 처리합니다. 이 화면은 `_admin_base` 를 상속하지 않는 독립 레이아웃이라 모달을 쓸 수
없고, Toast 호스트도 이 레이아웃이 직접 마운트합니다.

- 2단계(인증번호) 블록은 `if: "{{_local.twoFactor?.required}}"` 이고, 1단계(이메일·비밀번호) 블록은 그 부정형에
  비밀번호 변경 단계의 부정까지 더합니다(아래 「비밀번호 변경 단계」 절). 단계 `if` 는 언제나 상보여야 합니다. 상태는 `_global` 이 아니라 **`_local`** 입니다.
- 제출 시퀀스의 `login` 과 `loginTwoFactor` 도 같은 쌍으로 상호배타입니다. `loginTwoFactor` 쪽
  `if` 가 빠지면 인증번호 단계에서 Enter 를 눌렀을 때 새 challenge 가 발급되어 흐름이 끊깁니다.
- 인증번호 입력은 controlled 입니다(`value` + `onChange` 의 `setState` 쌍). `events: {}` 래퍼는
  쓰지 않습니다.
- 화면 진입 시 `init_actions` 의 `setState` 가 `twoFactor` 를 `null` 로 되돌립니다.
- 관리자가 아닌 계정이 인증번호를 맞춰도 서버가 403(`auth.admin_required`)으로 거부하고 이미
  발급한 토큰을 회수합니다. 그 문구는 `loginTwoFactor` 의 `onError` 가 인증번호 오류 자리에 그대로
  싣습니다 — 별도 분기를 두지 않습니다.
- 만료 시각은 정적 표기입니다(`| datetime`). 카운트다운을 쓰지 않습니다.
- **인증 수단(`provider_id`)에 따라 화면이 갈립니다.** challenge 응답의 `provider_id` 를
  `_local.twoFactor` 에 실어 두고 그 값으로 분기합니다.
  - `'totp'`(인증 앱): 서버가 **아무것도 보내지 않습니다**. 그래서 「인증번호를 보냈습니다」
    안내 대신 앱 코드 안내를 띄우고 **「인증번호 다시 받기」 버튼을 감춥니다** — 남겨 두면
    눌러도 아무 일이 없는 것처럼 보입니다. 백업 코드(`xxxxx-xxxxx`)도 같은 칸에 받으므로
    `maxLength` 를 넓히고 안내 문구를 함께 바꿉니다.
  - 그 외(메일 등): 종전 화면 그대로입니다.
  - 분기 기준은 **provider 목록을 늘려도 따라오도록** 코어가 내려주는 값을 그대로 씁니다 —
    수단이 추가될 때마다 화면에 조건을 덧대지 않습니다.

### `admin_login.json` 의 비밀번호 변경 단계 (engine-v1.77.0)

비밀번호가 만료됐거나 관리자가 정해 준 비밀번호면 로그인·인증번호 확인 응답이 토큰 대신 변경 단계를 돌려줍니다
(`response.password_change_required`). 2단계 인증과 같은 짜임의 **3단계**로 처리합니다(상태 `_local.passwordChange`).

- 세 단계의 블록 `if` 와 제출 액션(`login`·`loginTwoFactor`·`loginPasswordChange`)의 `if` 는 상호배타입니다 — 1단계는
  `!twoFactor.required && !passwordChange.required`. `init` 이 `passwordChange` 를 `null` 로 둡니다.
- 성공 분기는 `response.password_change_required` 를 먼저 봅니다(이동·휴면 토스트는 그 응답이 아닐 때만).
- 노랑 안내 상자의 사유는 응답대로 — 만료(변경해야 로그인) / 만료(다음에 변경 허용 — `postpone_days` 일 뒤 다시 안내) / 관리자 지정.
  「다음에 변경」은 `can_postpone` 일 때만 그립니다.
- 422 `errors.challenge_id`(시간 초과·무효)는 단계를 비우고 1단계 오류 자리에 「처음부터 다시 로그인」 안내를 싣습니다. 규칙 위반·같은 값·
  재사용은 칸 아래, 잠금(423)·관리자 아님(403)은 단계 상단 오류에 싣습니다.
- 켜진 비밀번호 규칙은 `_global.settings.security.*` 로 한 줄 안내합니다(관리자 화면에는 `PasswordInput` 이 없다). 관리자 재설정
  화면(`admin_reset_password`)·회원 등록/수정 화면도 같은 줄을 씁니다.
- 휴면 해제 토스트는 모든 최종 성공 지점에 있습니다 — engine-v1.76.0 전에는 엔진이 `dormancy_restored` 를 버려 뜨지 않았습니다.

### 보안 탭 「비밀번호 정책」·「비밀번호 만료」 카드

`partials/admin_settings/_tab_security_password_policy` 조각이 보안 설정 카드 뒤·접근 제한 카드 앞에 들어갑니다(최소 길이·특수문자 칸도
이 조각으로 옮겼다 — data-ref 유지). 체크박스는 자동 바인딩을 끄고 change 로 직접 담고, 조건부 칸은 느슨하게 참 판정합니다. 숫자 칸의
min/max 는 `_meta.limits.security_*` 바인딩입니다. 만료 대상 두 행(사전 안내·만료 처리)은 개인정보 탭 휴면 행과 같은 모양이고 꺼져 있어도
보입니다 — 건수(`passwordExpiryPreview`)·「대상 보기」(개인정보 명단 창 재사용, 명단 권한이 있으면 0명이어도)·「지금 실행」(전용 확인 창
`_modal_password_expiry_run`, 저장 안 한 변경·처리 중·**저장된 만료 꺼짐**이면 잠김 — 서버도 409)·마지막 실행 결과 줄
(`passwordExpiryManualRuns`, 진행 중이면 3초 폴링). 저장 성공 시 보안 탭이면 건수를 다시 받습니다. 확인 창의 「전체 대상 N명 중 이번 실행 M명」은 창을 열 때 받은 미리보기 응답(`preview.total`·`preview.batch_size`·`count`)으로 셉니다 — 페이지를 열 때의 배지 값과 섞지 않습니다(#1008 B3, 응답에 없으면 배지 값으로 대체).

### 보안 탭 「활동 로그(접속기록) 보관」 카드

`partials/admin_settings/_tab_security_activity_log` 조각이 접근 제한 카드 뒤·앱 키 카드 앞에 들어갑니다. 보관 기간 숫자 칸 하나
(`security.activity_log_retention_days`, min/max 는 `_meta.limits.security_activity_log_retention_days_*` — 하한 365일은 법정 최소)와
법정 안내 상자(접속기록 1·2년, 권한·역할 변경 기록은 이 값과 관계없이 3년)입니다. 저장은 보안 탭 공용 저장 버튼이 함께 보냅니다.
반응형 프리셋은 쓰지 않습니다.

### 보안 탭 앱 키 재생성 확인 창

`partials/admin_settings/_modal_password_confirm` 은 최고관리자 비밀번호로 확인한 뒤 앱 키를 다시 만듭니다. 비밀번호가 없는
관리자(외부 인증으로만 가입, `current_user.data.has_password === false`)에게는 비밀번호 칸 대신 이메일 인증번호 칸
(`app_key_reauth_section`, 코어 본인인증 `sensitive_action`)이 보이고, 창 제목도 「비밀번호 확인」 대신 「본인 확인」
(`admin.settings.modals.identity_confirm_title`)입니다. 관리자 화면에는 `_global.currentUser` 가 없으므로 판정은 관리자 기반 레이아웃의
데이터소스 `current_user` 를 읽습니다. 수단은 서버가 고르며(7.2.0), 메일을 받을 수 없는 관리자(`current_user.data.email_deliverable === false`)에게는
「이메일로 받은 인증번호」 안내 대신 일반 안내(`reauth_notice_other`)와 「본인 확인 시작」(`reauth_start`)이 보입니다. 자기 정보 수정의
비밀번호 첫 설정(`admin_user_form` `password_reauth_verification`)도 같은 규칙입니다.

### 드라이버 탭 「공개 자산 스토리지」 카드의 보호 규칙 경고 두 가지 (코어 7.1.6)

`partials/admin_settings/_tab_drivers` 의 카드 끝에 경고 두 줄이 따로 있습니다. 둘 다 설정 메타 `_meta.public_disk_hardening` 을 읽습니다.

- `public_disk_hardening_warning` — `ok === false`: `/storage` 직접 주소 응답에 보호 헤더가 없음(웹서버가 규칙을 읽지 않음). 설치 문서 링크가 붙습니다.
- `public_disk_rules_write_failed_warning` — `rules_written === false`: 저장 때 규칙 파일(`.htaccess`)을 지금 설정으로 쓰지 못함(권한).
  헤더는 옛 규칙 파일로도 붙으므로 `ok` 와 상관없이 보입니다. 값이 없는 옛 결과는 경고하지 않습니다.

### 회원 등록·수정·상세 / 역할 폼의 비밀번호 칸

- 회원 수정에서 **본인** 계정의 새 비밀번호를 입력하면 「현재 비밀번호」 칸이 나타납니다(서버도 같은 확인·재사용 검사). **다른 회원**의
  비밀번호를 정하면(등록 포함) 「다음 로그인 때 비밀번호를 바꿔야 한다」 안내가 뜹니다.
- 상세의 「비밀번호」 구획(마지막 변경·만료 예정·다음 로그인 때 변경 필요·연기 종료·만료 개별 설정)과 같은 자리·같은 순서로 수정 화면에도
  「비밀번호」 구획이 섭니다(상세↔수정 정합). 기록 칸은 잠긴 글자이고 「비밀번호 만료」(따름/적용/제외) 선택만 고칩니다.
- 역할 폼의 「비밀번호 만료」(사이트 설정 따름/적용/제외)는 저장 본문에 `password_expiry_policy` 로 실립니다.

**금지 — 같은 시퀀스·onSuccess 안에서 방금 저장한 상태를 다시 읽지 않습니다**

`setState` 직후 형제 액션의 `if` 나 값으로 그 상태를 재독하면 갱신 이전 값을 읽습니다. 그 자리에서는
`{{response.*}}` 만 씁니다. 오류도 경고도 남지 않고 분기만 조용히 어긋납니다.
<!-- @intent END -->

## 라우트 매핑

<!-- @generated:layout-map START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 경로 | 레이아웃 | 이름 |
|---|---|---|
| `*/admin` | `admin_home` | - |
| `*/admin/login` | `admin_login` | - |
| `*/admin/forgot-password` | `admin_forgot_password` | - |
| `*/admin/reset-password` | `admin_reset_password` | - |
| `*/admin/dashboard` | `admin_dashboard` | - |
| `*/admin/users` | `admin_user_list` | - |
| `*/admin/users/create` | `admin_user_form` | - |
| `*/admin/users/:id` | `admin_user_detail` | - |
| `*/admin/users/:id/edit` | `admin_user_form` | - |
| `*/admin/modules` | `admin_module_list` | - |
| `*/admin/settings/language-packs` | `-` | - |
| `*/admin/modules/:identifier/language-packs` | `admin_module_language_packs` | - |
| `*/admin/plugins/:identifier/language-packs` | `admin_plugin_language_packs` | - |
| `*/admin/templates/:identifier/language-packs` | `admin_template_language_packs` | - |
| `*/admin/plugins` | `admin_plugin_list` | - |
| `*/admin/menus` | `admin_menu_list` | - |
| `*/admin/templates` | `-` | - |
| `*/admin/templates/:identifier/edit` | `admin_template_layout_edit` | - |
| `*/admin/templates/:type` | `admin_template_list` | - |
| `*/admin/template/partial` | `template_partial_test` | - |
| `*/admin/activity-logs` | `admin_activity_log_list` | - |
| `*/admin/analytics` | `admin_analytics_overview` | - |
| `*/admin/analytics/pages` | `admin_analytics_pages` | - |
| `*/admin/analytics/referrers` | `admin_analytics_referrers` | - |
| `*/admin/analytics/environment` | `admin_analytics_environment` | - |
| `*/admin/analytics/regions` | `admin_analytics_regions` | - |
| `*/admin/analytics/patterns` | `admin_analytics_patterns` | - |
| `*/admin/analytics/actions` | `admin_analytics_actions` | - |
| `*/admin/analytics/realtime` | `admin_analytics_realtime` | - |
| `*/admin/analytics/visitors` | `admin_analytics_visitors` | - |
| `*/admin/analytics/visitors/:key` | `admin_analytics_visitor_detail` | - |
| `*/admin/analytics/bots` | `admin_analytics_bots` | - |
| `*/admin/analytics/diagnostics` | `admin_analytics_diagnostics` | - |
| `*/admin/analytics/privacy-requests` | `admin_analytics_privacy_requests` | - |
| `*/admin/analytics/settings` | `admin_analytics_settings` | - |
| `*/admin/member-notifications` | `admin_member_notification_list` | - |
| `*/admin/notification-logs` | `admin_notification_log_list` | - |
| `*/admin/settings` | `admin_settings` | - |
| `*/admin/roles` | `admin_role_list` | - |
| `*/admin/roles/create` | `admin_role_form` | - |
| `*/admin/roles/:id/edit` | `admin_role_form` | - |
| `*/admin/schedules/queue` | `admin_schedule_list` | - |
| `*/admin/schedules` | `admin_schedule_list` | - |
| `*/admin/identity/logs` | `admin_identity_logs` | - |
| `*/admin/identity/challenge` | `auth/identity_challenge` | - |
<!-- @generated:layout-map END -->

<!-- @intent START -->
`레이아웃` 열이 `-` 인 행(`*/admin/settings/language-packs` 등)은 레이아웃이 없다는 뜻이 아니라
**다른 라우트로 리다이렉트되는 진입점**입니다. `*/admin` 은 리다이렉트가 아니라 첫 화면 레이아웃
`admin_home` 을 그립니다 — 로그인하지 않았으면 `/admin/login` 으로 가고, 로그인했으면 대시보드 권한이
있을 때 `/admin/dashboard`, 없을 때 사이드바 메뉴의 첫 화면으로 넘깁니다(확장이 준 역할만 가진 관리자가
대시보드 403 화면에 갇히지 않게). 로그인 화면은 복귀 주소가 없으면 이 첫 화면으로 보냅니다.
새 화면을 추가할 때 이 표에 라우트를 등록하는 것만으로 끝나지 않습니다 — 사이드바 메뉴에서
그 화면으로 이동하는 진입점도 함께 추가해야 실제로 도달 가능해집니다(라우트만 있고 메뉴
항목이 없으면 URL을 직접 입력해야만 닿는 화면이 됩니다).
<!-- @intent END -->

## 알림 템플릿 편집 모달 — 채널이 정하는 편집기와 수신자 규칙

<!-- @intent START -->
`_modal_notification_template_form.json` 은 세 갈래로 분기합니다. 분기의 근거는 전부
**서버가 준 값**이며, 화면은 판정을 복제하지 않습니다 — 복제하면 같은 모달의 3벌(코어·게시판·
이커머스) 중 한쪽만 고쳐졌을 때 그 화면만 다르게 동작합니다.

| 축 | 읽는 값 | 분기 |
|---|---|---|
| 본문 편집기 | 채널 메타 `template_editor` | `rich` = 확장점 `html_editor`(CKEditor, 없으면 기존 입력 폴백) · `plain` = 평문 입력 · `none` = 기본 편집기를 통째로 감춤(확장이 폼 슬롯에서 대신한다) |
| 미리보기 HTML 해석 | 같은 값 | `rich` 일 때만 HTML 로 그립니다. 사이트내 알림은 알림센터가 평문으로 그리므로, 여기서만 HTML 로 해석하면 관리자가 본 문구와 사용자가 받는 문구가 다릅니다 |
| 「관련 사용자」 선택지 | 정의의 `relations` | 선언이 비면 타입 드롭다운에서 그 항목 자체를 감춥니다 — 지원하지 않는 관계를 고르면 수신자가 **0명**이 되고 예외도 로그도 남지 않습니다 |
| 역할 선택 | `recipients[].value` (서버가 언제나 배열로 정규화) | 다중 선택. 표시 이름은 `display_names` 가 **저장 순서 그대로** 나릅니다 |
| 특정 회원 검색 | `GET /api/admin/users/search?keyword=…&exclude_withdrawn=1` | 탈퇴 회원은 결과에서 뺍니다(7.1.1) — 연락처가 익명화되고 바깥 채널 발송이 막혀 수신자로 골라도 받지 못합니다. 게시판·이커머스·GDPR·수출입은행 알림 문안 창도 같은 값을 싣습니다. 활동 로그 「회원」 필터처럼 기록을 찾는 자리는 싣지 않습니다 |

`rich` 편집기는 상태를 `_global` 네임스페이스에 두므로 확장점 props 로 `writeScope: "global"`
과 활성 언어까지 포함한 `writePath` 를 넘깁니다. 노드 `id` 에 활성 언어를 넣어 언어 탭을 바꿀
때 편집기가 다시 서게 합니다 — 같은 인스턴스를 유지하면 언어를 바꾼 뒤의 입력이 **이전 언어**
로 저장됩니다.

종전 채널 메타 `hidden_template_editor: true` 는 서버가 `template_editor: 'none'` 으로
정규화하므로 화면은 한 값만 읽습니다.

수신자 카드 목록은 `stack-tight`(세로 gap)로 감쌉니다. 카드는 유틸리티 `p-3` 을 가져 `row-stack` 의 자식 패딩
규칙보다 우선하므로, `row-stack` 으로 감싸면 구분선만 생기고 카드 사이 간격은 0 이 되어 테두리가 맞붙습니다.
이 모달은 게시판·이커머스·수출입은행 플러그인에도 사본이 있어 간격도 네 벌을 함께 맞춥니다.

`row-stack` 직속 자식으로 테두리 상자(`border`·`admin-card`)를 두지 않습니다. `row-stack` 이 자식에 주는
세로 패딩(`py-2`, 첫 자식 `pt-0`, 마지막 자식 `pb-0`)이 테두리 **안쪽**에 들어가 상자 첫 행이 8px 내려앉고,
`admin-card` 의 자체 패딩은 위 8 / 아래 0 으로 덮어써집니다. 상자 하나면 테두리 없는 `<div>` 래퍼로 감싸고
(조건·반복 속성은 래퍼로), 상자 묶음이면 `stack-tight`·`card-stack`·`stack-flush`, 단순 세로 쌓기면
`flex flex-col gap-*` 를 씁니다. `<responsive on="portable" class="… row-stack"/>` 처럼 모바일에서만 class 를
통째로 바꾸는 자리는 PC 화면에서 드러나지 않으므로 특히 주의합니다(정적 검사가 이 형태를 잡습니다).
<!-- @intent END -->

## 알림 설정 — 분류 칩 · 본인인증 문구 · 메일 채널 끄기 확인

<!-- @intent START -->
`_tab_notification_definitions` 은 분류 칩(전체 · 일반 알림 · 본인인증)을 `?category=` 쿼리로 들고, 목록 데이터 소스
`notificationDefinitions` 에 그대로 넘깁니다(`extension_type="core"` — 코어 선언과 운영자가 추가한 정책별 문구가 함께
옵니다). 본인인증 카드(`category === 'identity'`)는 일반 알림과 세 가지가 다릅니다.

**템플릿이 없는 수단(7.2.0)** 수단 하위 탭에서 그 수단 template 이 없는 정의는 「이 채널에 대한 템플릿이 없습니다」 옆에 꺼진 「템플릿 만들기」 스위치가 선다. 켜면 그 수단을 정의 `channels` 에 더해 바로 `PUT` 하고 코어가 빈 template(꺼짐, `is_user_created`)을 만든다(코어 `docs/backend/notification-system.md` 「운영자가 켠 발송 수단의 빈 템플릿」). 다시 받은 목록에는 template 스위치와 [편집], 「빈 템플릿이 만들어졌습니다…」 안내(`admin.settings.notification_definitions.user_template_inactive`)가 선다. template 켜기가 422 로 거절되면 `notif_definitions_list` 를 `remount` 해 눌린 스위치를 되돌린다.

| 축 | 본인인증 카드 | 이유 |
|---|---|---|
| 수신자 | 수신자 규칙 영역을 감추고 「인증을 요청한 사람에게만」 고정 문구 | 인증 메일의 받는 사람은 요청자 하나뿐이라 규칙을 고르면 의미 없는 값만 쌓입니다 |
| 기본값 복원 | 운영자가 추가한 정의(`extension_identifier === 'admin'`)는 감춤 | 되돌릴 선언 기본값이 없습니다 — 대신 [삭제] 를 씁니다 |
| 삭제 | 서버가 준 `abilities.can_delete` 일 때만 | 판정(운영자 추가 · 본인인증 · 기본 아님)은 서버 몫입니다. 화면이 복제하면 둘이 갈립니다 |

[정책별 문구 추가] 는 분류가 「본인인증」 이고 서버가 `abilities.can_create` 를 줄 때만 보입니다. 정책 선택지는
`adminIdentityPolicies` 에서 이미 문구가 있는 정책(`identityPolicyDefinitions` — 분류·페이지가 안 걸린 별도 목록)을 뺀
것입니다. 목록 데이터 소스로 거르면 다른 페이지에 있는 정의가 빠져 이미 있는 정책을 또 고르게 됩니다.

탭 [저장] 은 메일 채널을 켜짐 → 꺼짐으로 바꿔 저장할 때만 `_modal_notification_channel_off_confirm` 을 띄웁니다
(7.1.0 부터 본인인증·관리자 2단계 인증 메일도 이 토글을 따릅니다). 창은 부모 화면 `_local` 을 읽지 못하므로 저장할 채널
목록을 `_global.notification_channel_off_modal.channels` 에 담아 넘기고, [취소] 는 `$parent._local.form.notifications.channels`
의 메일 항목을 켜짐으로 되돌립니다.

고급 탭의 GeoIP 「최근 갱신」 칸은 `advanced.geoip_last_updated_at_formatted`(서버가 보는 사람 시간대로 만든 문자열)를
씁니다. 저장값(`geoip_last_updated_at`)은 ISO8601 원문이라 그대로 보이면 오프셋이 붙은 UTC 시각이 됩니다. [갱신] 성공
응답의 `last_updated_at_formatted` 로 같은 칸을 다시 채웁니다.
<!-- @intent END -->

## 확장 오버라이드

<!-- @generated:template-overrides START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
_오버라이드하는 레이아웃 확장 조각이 없습니다._
<!-- @generated:template-overrides END -->

<!-- @intent START -->
이 템플릿은 현재 어떤 모듈/플러그인의 레이아웃 확장 조각도 오버라이드하지 않습니다 —
`sirsoft-basic` 템플릿과 달리 관리자 화면은 확장이 끼워 넣는 조각(예: 이커머스 문의 설정,
GDPR 배너)을 코어 대시보드 위젯 형태로만 받고, 이 템플릿이 그 조각을 대체할 필요가 아직
없었기 때문입니다. 특정 확장의 관리자 UI 를 이 템플릿에서만 다르게 보이게 하려면
`extensions/{module-identifier}/*.json` 을 신설합니다(§docs/extension/layout-extensions.md
"템플릿 오버라이드").
<!-- @intent END -->

## 대시보드 구역과 바로가기 탭

대시보드는 모든 구역을 한 화면에 그리고, 위쪽 바로가기 탭(`dashboard_tabs`, 스크롤 추적형 `TabNavigationScroll`)을 누르면
그 구역(DOM id `dashboard_section_{탭 id}`)으로 부드럽게 스크롤합니다(코어 7.2.2). 스크롤하면 지금 보이는 구역의 탭이 켜집니다.

| 순서 | 구역(탭 id) | 내용 | 보이는 조건 |
| --- | --- | --- | --- |
| 1 | `overview` 개요 | 바로가기(`admin_dashboard_quick_menu`) · 탭을 모르는 예전 확장의 자리(`admin_dashboard_commerce`·`admin_dashboard_community`) | 늘 |
| 2 | `members` 회원 | 요약 다섯 칸(`dashboard_stats.total_users`) · 최근 7일 가입·탈퇴 그래프(`GET /api/admin/dashboard/user-graph`) · 최근 가입 회원 5명 | `core.users.read` |
| 3 | `analytics` 방문자 통계 | 방문자 통계 카드(`admin_dashboard_analytics`) | `core.analytics.read` |
| 4 | 확장 구역 자리 `dashboard_extension_tab_content` | 확장이 붙이는 구역(게시판 `community`, 이커머스 `commerce`) | 확장이 정함 |
| 5 | (탭 없음) 운영 현황 | 최근 알림·활동 · 설치 현황 칩 · 확장 상태 · 시스템 상태 | 카드별 권한 |

확장은 오버레이로 구역과 탭을 더합니다 — `dashboard_tabs` 의 `tabs` 에 `inject_props` append 로 항목(`id`·`label`·`if`)을 넣고,
구역은 `dashboard_extension_tab_content` 에 `append_child` 로 붙여 DOM id 를 `dashboard_section_<탭 id>` 로 줍니다. 탭은 목록
끝에 붙으므로 구역도 코어 구역 뒤(확장 구역 자리)에 둡니다 — 탭 순서와 구역 순서가 같아야 스크롤 추적이 맞습니다. 탭 id 와
구역 id 가 짝이라 한쪽만 고치면 탭을 눌러도 갈 곳이 없습니다. 탭 자리가 없는 7.2.1 복사본에는 코어 호환 심이 구역 자리만
채웁니다(구역은 그려지고 탭만 없다).

## 방문자 통계 화면의 확장 지점

방문자 통계 화면 11면은 본문 맨 아래에 확장이 조각을 붙이는 `extension-point` 를 둡니다 —
이름은 `analytics_{화면}_widgets` 입니다(`admin_analytics_{화면}` 의 `{화면}` 그대로). 대시보드
통계 카드는 `admin_dashboard_analytics` 로 감싸 있습니다. 조각의 데이터는 확장 자기 API 로 읽고,
수집 진단 화면의 조각은 진단 응답의 `extensions.{식별자}`(코어 필터 `core.analytics.diagnostics_sections`)를
읽습니다. 설정·정보주체 요청·방문자 상세 세 화면은 운영 도구라 두지 않았습니다.

| 화면 | 확장 지점 |
| --- | --- |
| 개요 | `analytics_overview_widgets` |
| 페이지 · 유입 경로 · 환경 · 지역 · 요일/시간대 | `analytics_pages_widgets` · `analytics_referrers_widgets` · `analytics_environment_widgets` · `analytics_regions_widgets` · `analytics_patterns_widgets` |
| 검색어·다운로드·전환 · 실시간 · 봇 · 방문자 · 수집 진단 | `analytics_actions_widgets` · `analytics_realtime_widgets` · `analytics_bots_widgets` · `analytics_visitors_widgets` · `analytics_diagnostics_widgets` |

「검색어·다운로드·전환」 화면의 「커스텀 차원」 탭은 `GET /api/admin/analytics/registered` 로 활성 확장이
선언한 차원을 받아 고르게 합니다(데이터 소스 `analytics_registered`, 차원 탭에서만 요청). 선언이 없으면
안내만 보이고, 편집기 미리보기는 `editor-spec/sampleData.json` 의 같은 이름 샘플을 씁니다.

## 이관 원문 상세

> 아래는 코어 `docs/frontend/templates/sirsoft-admin_basic/layouts.md` 에 있던 원문을
> 이 문서로 옮긴 것입니다. 페이지 맵 트리와 화면 유형별 패턴 상세가 여기에 있습니다.
> 이관 시점 그대로 보존하되, 현재 코드와 어긋나는 부분에는 정정 주석을 달았습니다 —
> 레이아웃·라우트의 SSoT 는 위 「레이아웃 목록」·「라우트 매핑」 블록입니다.

> **마크업 형식**: 아래 파일 트리는 소스 SSoT 인 `.g7.html`([레이아웃 마크업](../../../../docs/frontend/layout-markup.md)) 기준입니다. 설치 시 서버가 각 `.g7.html` 을 메모리로 JSON 컴파일해 DB(`template_layouts`)에 등록합니다. 산출 JSON 키 계약은 [layout-json.md](../../../../docs/frontend/layout-json.md) 가 SSoT 이며 불변입니다. 디스크에는 진단·복구용 짝 `.json` 이 병존합니다.

> **요약**(현행 디스크 실측 — 총 149개):
> 1. 베이스: `_admin_base.g7.html` (사이드바 + 헤더 + 콘텐츠 슬롯)
> 2. 코어 페이지 26개(layouts 직속, `_admin_base` 제외): 대시보드, 사용자, 역할, 설정, 확장 관리, 언어팩, 로그, 2단계 인증 등
> 3. `auth/` 1개 · `errors/` 7개(코드 6종 + 공통 `default`)
> 4. Partial 115개: 탭, 모달, 패널, 필터, 드로어 등

### 페이지 맵 (트리 구조)

```text
_admin_base.g7.html (베이스 레이아웃)
│
├── admin_home.g7.html (첫 화면 `/admin` — 본문 없이 볼 수 있는 화면으로 넘김: 대시보드 권한이 있으면 대시보드, 없으면 사이드바 메뉴의 첫 화면, 열 화면이 없으면 안내)
├── admin_dashboard.g7.html (대시보드)
├── admin_login.g7.html (로그인 — _admin_base 미상속)
│
├── 방문자 통계
│   ├── admin_analytics_overview.g7.html (개요 — KPI·추이·상위 3열·실시간 한 줄)
│   ├── admin_analytics_pages.g7.html (페이지 — 인기·진입·이탈 탭)
│   ├── admin_analytics_referrers.g7.html (유입 경로 — 유형·사이트·검색어·캠페인 탭)
│   │   └── 사이트 탭에서 도메인 행을 누르면 그 도메인의 전체 유입 주소 목록(같은 화면, `host` 질의)
│   ├── admin_analytics_environment.g7.html (환경 — 브라우저·OS·기기·해상도·언어·로케일 탭)
│   ├── admin_analytics_regions.g7.html (지역 — 국가·지역·도시 탭)
│   ├── admin_analytics_patterns.g7.html (요일·시간대 — 지표 선택은 `metric` 질의)
│   ├── admin_analytics_actions.g7.html (행동 — 검색어·내려받기·외부 링크·전환·확장 차원 탭)
│   ├── admin_analytics_realtime.g7.html (실시간 — 창 크기는 `minutes` 질의)
│   ├── admin_analytics_visitors.g7.html (방문자 목록 — 회원 칸의 행위자 메뉴 포함)
│   ├── admin_analytics_visitor_detail.g7.html (방문자 상세 — 방문 아코디언·액션 타임라인)
│   ├── admin_analytics_bots.g7.html (봇·크롤러 — 봇별 집계 + 최근 요청)
│   ├── admin_analytics_diagnostics.g7.html (수집 진단 — 실패 로그·집계 실행 이력·구간 재집계)
│   ├── admin_analytics_privacy_requests.g7.html (정보주체 요청)
│   ├── admin_analytics_settings.g7.html (설정 — 수집·개인정보·봇/제외·보존/용량·리포트 탭. 개인정보 탭의 「동의 출처」는 코어가 주는 `provider`·`filter`·`none` 값만 해석한다 — 특정 동의 관리 확장의 이름을 알지 않는다)
│   └── partials/admin_analytics/
│       ├── _partial_period_bar.g7.html (공통 기간 바 — 프리셋 8·달력·단위·제외·CSV)
│       ├── _partial_report_grid.g7.html (공통 리포트 표 — 검색·정렬·쪽·부가 열)
│       ├── _partial_status_alerts.g7.html (공통 상단 경고 — 수집 꺼짐·동의 폴백·큐 적체)
│       ├── _partial_kpi_row.g7.html (KPI 카드 4)
│       ├── _partial_realtime_bar.g7.html (실시간 한 줄)
│       ├── _partial_notification_definitions.g7.html (설정>리포트 탭의 알림 정의 상태)
│       ├── _modal_row_trend.g7.html (한 항목 추이 — 리포트 표 행 끝의 추이 아이콘이 연다)
│       ├── _modal_reaggregate.g7.html (구간 재집계)
│       ├── _modal_label_delete.g7.html (검색어 한 단어 삭제 — 리포트 표 행의 삭제 단추가 연다. 범위·지워질 건수를 보이고 「노출 금지어에도 넣기」를 함께 고른다)
│       ├── _modal_purge_all.g7.html (전체 삭제)
│       ├── _modal_retro_anonymize.g7.html (소급 익명화)
│       └── _modal_subject_delete.g7.html (정보주체 삭제)
│       └── 대시보드 카드는 partials/admin_dashboard/_analytics_widget.g7.html
│
├── 사용자 관리
│   ├── admin_user_list.g7.html (목록)
│   ├── admin_user_form.g7.html (생성/수정)
│   ├── admin_user_detail.g7.html (상세 — 회원이 고른 프로필 공개 여부를 읽기 전용 배지로 보임, 관리자는 바꾸지 않음)
│   ├── partials/admin_user_list/
│   │   ├── _partial_filter_section.g7.html (필터 카드 — 기본/상세 슬롯·검색편집·빠른 기간·확장 필터 자리)
│   │   └── _modal_bulk_roles.g7.html (선택 회원 역할 일괄 추가·제거 창)
│   └── partials/member/
│       ├── _member_fields.g7.html (회원 항목 입력 반복 조각 — 회원 추가와 수정 화면이 구획마다 `data-each="memberFieldGroup in …"` 안에서 부름)
│       └── _member_fields_view.g7.html (회원 항목 보기 조각 — 회원 상세가 같은 방식으로 부르고 `display_value` 를 보임, 값이 없으면 「-」)
│
├── 역할 관리
│   ├── admin_role_list.g7.html (목록)
│   │   └── partials/admin_role_list/_modal_delete.g7.html
│   └── admin_role_form.g7.html (생성/수정)
│
├── 메뉴 관리
│   └── admin_menu_list.g7.html (3패널 레이아웃)
│       └── partials/admin_menu_list/
│           ├── _panel_menu_list.g7.html (좌측: 메뉴 트리)
│           ├── _panel_form.g7.html (중앙: 편집 폼)
│           ├── _panel_detail.g7.html (중앙: 상세 보기)
│           ├── _panel_view.g7.html (우측: 미리보기)
│           ├── _panel_bulk_roles.g7.html (여러 개 선택 모드: 고른 메뉴에 역할 일괄 추가·제거)
│           ├── _modal_bulk_roles_confirm.g7.html (역할 일괄 적용 확인)
│           ├── _modal_editing_confirm.g7.html (편집 중 다른 메뉴를 고를 때 이탈 확인)
│           └── _modal_delete.g7.html
│
├── 환경 설정
│   └── admin_settings.g7.html (탭 네비게이션 · 설정 조회 외 권한이 필요한 목록·링크는 계산값 canReadLanguagePacks·canReadIdentityProviders·canReadIdentityPolicies·canReadSchedules 로 가리고, 그 데이터소스의 403 은 조용히 넘김)
│       └── partials/admin_settings/
│           ├── _tab_general.g7.html (일반)
│           ├── _tab_mail.g7.html (메일 발송 SMTP 설정)
│           ├── _tab_notification_definitions.g7.html (알림 정의)
│           ├── _tab_security.g7.html (보안)
│           ├── _tab_security_ip_restriction.g7.html (보안 > IP 접근 제한 카드)
│           ├── _tab_security_password_policy.g7.html (보안 > 비밀번호 정책 카드 — 작성 규칙·재사용 금지·만료)
│           ├── _modal_password_expiry_run.g7.html (보안 — 비밀번호 만료 지금 실행 확인 창)
│           ├── _tab_security_activity_log.g7.html (보안 > 활동 로그(접속기록) 보관 카드)
│           ├── _tab_security_csp.g7.html (보안 > 콘텐츠 보안 정책(CSP) 카드 — 모드·추가 호스트·자동 포함 호스트·정책 미리보기)
│           ├── _tab_security_extension_trust.g7.html (보안 > 확장 신뢰 키 카드 — 내장 키 읽기 전용, 제작자 키 목록·추가·삭제, 「미서명 패키지 차단」 스위치는 탭 저장. 7.2.3 — 신뢰 키 API 의 `signature_backend` 로 경고 카드(`none`)·순수 PHP 정보 줄(`compat`, 확장이 있는데 설정으로 고른 서버는 `compat_forced_info`)을 가른다)
│           ├── _modal_extension_trust_key_add.g7.html (보안 — 제작자 키 추가 창, 공개키·서명자 이름·신뢰 vendor 와 비밀번호 재확인)
│           ├── _modal_extension_trust_key_delete.g7.html (보안 — 제작자 키 삭제 확인 창, 비밀번호 재확인)
│           ├── _tab_privacy.g7.html (개인정보 — 보유기간 파기·휴면 계정, 조치 대상은 대상마다 한 행: 건수 · 대상 보기 · 지금 실행 · 결과 줄)
│           ├── _modal_privacy_targets.g7.html (개인정보 — 조치 대상 명단 창, 무한 스크롤 · 0건이면 빈 명단 안내)
│           ├── _modal_privacy_run.g7.html (개인정보 — 직권 실행 확인 창, 건수 재조회 · 휴면 전환·탈퇴의 대기기간 생략)
│           ├── _tab_upload.g7.html (업로드 — 썸네일 규격 표의 확장 행은 등록 이름 `label`(로케일 맵, `$localized`)을 위에, 식별자를 아래 작게. 본문·비우기 규격 select 도 같은 이름, 없으면 식별자. 썸네일 카드 끝 「고급 — 서버 보호 값」 숫자 칸 여섯(`upload.thumbnail_{generate_per_minute, lock_wait_seconds, max_source_pixels, pregenerate_batch, pregenerate_time_budget, purge_time_budget}`)은 비우면 `_meta.thumbnail_server_defaults` 를 placeholder 로 보이고, `.env` 가 정한 칸은 다른 탭과 같이 `_computed.envLocked` 로 배지·잠금)
│           ├── _modal_thumbnail_pregenerate.g7.html (업로드 — 기존 이미지 썸네일 만들기 창, 걸음 액션 thumbnailPregenerateStep 이 다음 커서가 없을 때까지 이어 부르고 멈춤·다시 시작·닫으면 멈춤)
│           ├── _modal_thumbnail_purge.g7.html (업로드 — 썸네일 비우기 통합 확인 창. 위치 줄 [비우기]·원천별 비우기·두 곳 모두 비우기가 `_global.thumbnailPurge` 에 범위(위치·규격·원천·범위)를 깔고 연다. 열 때 `GET /api/admin/thumbnails/estimate` 로 예상 개수·용량을 받아 보이고(원격은 「셀 수 없음」, 0개면 [비우기] 잠금), [비우기]는 걸음 액션 thumbnailPurgeStep 이 다음 커서가 없을 때까지 이어 부른다)
│           ├── _tab_drivers.g7.html (드라이버)
│           ├── _tab_seo.g7.html (SEO)
│           ├── _tab_content.g7.html (본문 콘텐츠 — 허용 기능(그림 설명·동영상/오디오 업로드 허용·외부 영상 삽입)·추가 태그·외부 영상 서비스(프리셋 3종 유튜브·비메오·틱톡 — 공식 퍼가기 플레이어 주소가 있는 서비스만·확장 제공 `_meta.embed_extension_providers`·직접 추가)·미디어 주소 유효 시간, 코어 7.1.5)
│           ├── _modal_embed_provider_form.g7.html (본문 콘텐츠 — 외부 영상 서비스 추가·수정 창. 폼의 `content.embed_custom_providers` 만 고치고 저장은 하단 「저장」, 예시 주소 확인은 `POST /api/admin/settings/content/embed-preview`. 「예시 주소 확인」 단추는 응답을 기다리는 동안(`_global.embed_provider_form_modal.previewing`) 잠기고 회전 표시를 보이며 성공과 실패 양쪽에서 풀린다. 2열 그리드는 `<responsive on="768-">` 로 넓은 화면에서만 2열이 되고, 경고 띠는 빈 칸 안내가 없을 때 아래 그리드와 간격을 둔다. 같은 화면의 `_tab_content`(프리셋, 확장 제공 서비스 그리드)와 `_tab_privacy`(최근 검색어 범위 행, 조치 대상 행)도 반응형 접두 클래스 대신 `<responsive on="…">` 로 화면 폭별 class 를 바꾼다)
│           ├── _tab_advanced.g7.html (고급)
│           ├── _tab_info.g7.html (시스템 정보 — PHP 확장 카드: 필수·선택(코어 SSoT)과 「확장이 요구하는 모듈」(`php_extensions.requested_by`))
│           ├── _tab_system.g7.html (시스템 — 긴 작업의 실행 방식(별도 프로세스 또는 요청 안)과 웹 크론 예약 작업 호출 주소)
│           ├── _modal_cron_token_rotate.g7.html (시스템 — 웹 크론 호출 주소 재발급 확인 창, 성공하면 부모 화면의 주소칸을 새 주소로 바꿈)
│           ├── _tab_update.g7.html (업데이트 — 명령줄 없이 화면에서 코어 업데이트, 대기 → 진행 중 → 완료 또는 실패의 4상태, 코어 업데이트 권한이 있을 때만 보임. 7.2.3 — 서명 배지 3상태와 확인 방식 줄(`signature_verifiable`·`signature_backend`), 실패 화면의 「미서명으로 계속해 다시 시작」·차단 설정 링크·「바뀐 것 없음」(`rollback.files_were_applied=false`), 안내 명령은 상태 응답 `commands` 를 먼저 쓴다)
│           ├── _modal_ip_restriction_rule_form.g7.html (IP 접근 제한 규칙 추가·수정)
│           ├── _modal_cache_delete.g7.html
│           ├── _modal_core_changelog.g7.html
│           ├── _modal_core_update_guide.g7.html
│           ├── _modal_core_update_result.g7.html (정보 탭 「업데이트 확인」 결과 창 — 새 버전이 있으면 코어 업데이트 권한자에게 [업데이트 탭으로] 버튼으로 웹 업데이트 탭을 연결)
│           ├── _modal_notification_template_form.g7.html
│           ├── _modal_notification_template_preview.g7.html
│           ├── _modal_password_confirm.g7.html
│           ├── _modal_static_cache_republish.g7.html
│           ├── _modal_unsaved_tab_switch.g7.html (저장하지 않은 변경이 있는 채 다른 탭을 누르면 여는 확인 창 — 게시판·이커머스 환경설정도 같은 창)
│           ├── _tab_identity.g7.html (2단계 인증 — 하위 탭 허브)
│           ├── _tab_identity_basic.g7.html (기본 정책)
│           ├── _tab_identity_messages.g7.html (인증 메시지 — 알림 설정으로 옮겨졌다는 안내와 이동 링크)
│           ├── _tab_identity_policies.g7.html (인증 정책 — 정책 조회 권한이 없으면 목록 대신 권한 안내)
│           ├── _tab_identity_providers.g7.html (인증 수단 — 프로바이더 설정 조회 권한이 없으면 목록 대신 권한 안내)
│           ├── _tab_language_packs.g7.html (언어팩 — 언어팩 조회 권한이 없으면 탭 항목 숨김, 직접 진입은 권한 안내)
│           ├── _tab_member.g7.html (회원 — 가입 항목, 표시 이름, 닉네임 정책, 프로필 공개, 프로필 이미지 다섯 구획을 담는 껍데기. 하위 탭 막대는 부모 화면 고정 머리에 있고 `member_section_*` 구획으로 스크롤)
│           ├── _tab_member_fields.g7.html (회원 > 가입 항목 표 — 스위치와 순서는 즉시 저장, 설정 폼과 「변경 있음」은 건드리지 않음)
│           ├── _tab_member_fields_cards.g7.html (회원 > 가입 항목의 768px 미만 카드 판 — 표와 같은 배선에 「위로」「아래로」 순서 단추)
│           ├── _tab_member_display_name.g7.html (회원 > 표시 이름 — 고를 수 있는 종류, 회원 기본 종류(아래에 이 값을 쓰는 영역, computed `memberDefaultKindUsage`), 자리별 방식(따름, 고정, 회원 선택), 최대 글자 수(`member.display_name_max_length`, 0~50, 표본 이름을 잘라 보이는 미리보기). 하단 「저장」으로 보냄)
│           ├── _tab_member_nickname.g7.html (회원 > 닉네임 정책 — 중복 금지, 금지어, 변경 주기. 하단 「저장」으로 보내고 중복 금지를 켤 때 겹치는 닉네임을 먼저 확인)
│           ├── _tab_member_profile.g7.html (회원 > 프로필 공개 — 공개 설정 재변경 기간(일, `member.profile_visibility_change_interval_days`, 0 이면 제한 없음). 구획 `member_section_profile`)
│           ├── _tab_member_avatar.g7.html (회원 > 프로필 이미지 — 이름 옆 프로필 이미지 표시, 최대 용량(KB), 최대 가로, 세로(px, 0 이면 업로드 설정을 따름), 올릴 역할은 「프로필 이미지 올리기」 권한으로 정한다는 안내와 역할 관리 링크. 구획 `member_section_avatar`)
│           ├── _modal_member_field_form.g7.html (회원 항목 추가, 수정, 보기 겸용 창 — 추가는 유형 고르기 다음 내용 적기의 두 단계. 「공개 프로필 노출」 도움말은 회원이 프로필을 비공개로 하면 보이지 않는다고 알림. 글·비회원 작성자·주문서 항목 창의 원본이라 고친 뒤 `node scripts/field-modal/sync-field-modals.mjs --write` 를 돌린다)
│           ├── _modal_member_field_delete.g7.html (회원 항목 삭제 확인 — 값이 있는 회원 수를 보이고 확인 체크 뒤에 삭제, 표시 이름 종류로 쓰이면 서버가 409 로 막음)
│           ├── _modal_member_field_required.g7.html (회원 항목을 필수로 바꿀 때 비어 있는 기존 회원에게 언제 입력을 요구할지 고르는 창)
│           ├── _modal_notification_identity_definition_add.g7.html (알림 설정 > 본인인증 — 정책별 문구 추가)
│           ├── _modal_notification_identity_definition_delete.g7.html (알림 설정 > 본인인증 — 정책별 문구 삭제)
│           ├── _modal_notification_channel_off_confirm.g7.html (알림 설정 [저장] — 메일 채널 끄기 확인)
│           ├── _modal_identity_policy_delete.g7.html
│           ├── _modal_identity_policy_form.g7.html (본인인증 정책 창 — 사용자 지정 대상은 확장 지점 목록, 미선언 현재 대상은 「연결된 확장 지점 없음 (키)」)
│           └── _modal_notification_definition_reset.g7.html
│
├── 모듈 관리
│   └── admin_module_list.g7.html
│       └── partials/admin_module_list/
│           ├── _modal_detail.g7.html
│           ├── _modal_install.g7.html (설치 확인 — 의존 확장·「함께 쓰면 연동되는 확장(선택)」·언어팩 체크 목록. 설치 뒤 연동 안내 토스트는 함께 설치하다 실패한 연동의 사유(`failure_reason`)를 「이름 (상태: 사유)」로 보인다. 연동 항목 아래 「함께 설치」 줄은 그 연동이 필수로 요구하는 확장(미리보기 `integrations[].requires`), 고를 수 없으면 사유 배지)
│           ├── _modal_manual_install.g7.html
│           ├── _modal_uninstall.g7.html
│           ├── _modal_update.g7.html
│           ├── _modal_deactivate_integrations.g7.html (끄려는 모듈을 다른 활성 확장이 연동으로 쓸 때의 안내 창 — 막지 않고 알리고 진행)
│           ├── _modal_force_activate.g7.html
│           ├── _modal_force_deactivate.g7.html
│           ├── _modal_extension_license.g7.html
│           └── _modal_refresh_layouts.g7.html
│
├── 플러그인 관리
│   └── admin_plugin_list.g7.html
│       └── partials/admin_plugin_list/
│           ├── (모듈과 동일 구조 — 모달 구성은 모듈 쪽 목록 참고)
│           ├── _modal_deactivate_integrations.g7.html (플러그인판 연동 안내 창)
│           └── ...
│
├── 템플릿 관리
│   ├── admin_template_list.g7.html
│   │   └── partials/admin_template_list/
│   │       ├── _tab_admin.g7.html (Admin 템플릿 탭)
│   │       ├── _tab_user.g7.html (User 템플릿 탭)
│   │       ├── _modal_detail.g7.html
│   │       ├── _compat_check_section.g7.html (상세 창의 「호환성 점검」 구획)
│   │       ├── _modal_install.g7.html
│   │       ├── _modal_manual_install.g7.html
│   │       ├── _modal_uninstall.g7.html
│   │       ├── _modal_update.g7.html
│   │       ├── _modal_activate.g7.html
│   │       ├── _modal_deactivate.g7.html
│   │       ├── _modal_force_activate.g7.html
│   │       ├── _modal_extension_license.g7.html
│   │       ├── _modal_refresh_layouts.g7.html
│   │       ├── _modal_reactivate_language_packs.g7.html
│   │       └── _drawer_manifest_preview.g7.html
│   ├── ../settings/template_settings.g7.html (이 템플릿 설정 화면 — `layouts/` 밖. 코어가 켜진 관리자 템플릿마다 `sirsoft-admin_basic.template_settings` 로 교차 등록, 화면은 설정 묶음 부품 `sirsoft-admin_basic.TemplateSettingsScreen`)
│   └── admin_template_layout_edit.g7.html (레이아웃 편집기)
│       └── partials/admin_template_layout_edit/
│           ├── _modal_version_history.g7.html
│           ├── _modal_extension_preview_layout.g7.html
│           ├── _modal_extension_version_history.g7.html
│           ├── _modal_file_delete_confirm.g7.html
│           └── _modal_file_form.g7.html
│
├── 스케줄 관리 (스케줄·큐 경로 탭 — `/admin/schedules`, `/admin/schedules/queue?view=pending|failed|logs`)
│   └── admin_schedule_list.g7.html (탭별 데이터소스 조건 · 명명 액션 searchSchedules/resetSchedules · 큐 검색 · 큐 작업 조회 권한이 없으면 큐 탭 숨김·직접 진입 권한 안내·큐 요청 생략 — 판정은 베이스가 current_user 로 올린 `_global.adminQueueJobsReadable`)
│       └── partials/admin_schedule_list/
│           ├── _status_card.g7.html (스케줄러 하트비트·큐 요약 — 좁은 화면은 한 줄 요약 + 자세히)
│           ├── _tab_schedules.g7.html (스케줄 탭 — 필터·표 partial 을 담는 틀)
│           ├── _partial_filter_section.g7.html (쿠폰 목록형 필터 — 검색대상·기본/상세 슬롯·검색편집·빠른 기간)
│           ├── _partial_schedule_datagrid.g7.html (스케줄 표 — 정렬·쪽 크기·일괄 활성/비활성/삭제)
│           ├── _modal_form.g7.html
│           ├── _modal_delete.g7.html
│           ├── _modal_duplicate.g7.html
│           ├── _modal_history.g7.html (실행 이력 창 — 회차별 상태·출력. 큐로 보낸 「즉시 실행」의 거절은 `status === 'rejected'` 표시와 서버가 실어 준 `status_label`·`reject_reason_label` 로 보인다)
│           ├── _modal_run.g7.html
│           ├── _modal_bulk_status.g7.html (일괄 활성·비활성 확인)
│           ├── _modal_security.g7.html (보안 정책 — 읽기 전용, 서버 관리자 덮어쓰기 파일 상태 포함)
│           ├── _tab_queue.g7.html (큐 탭 — 대기/실패/처리 기록 하위 탭·비 database 드라이버 안내·현황을 받지 못하면 카드 대신 실패 안내)
│           ├── _queue_pending_grid.g7.html (세 하위 탭 표 공통: 목록을 받지 못하면 「0건·없습니다」 대신 권한 없음·불러오지 못함 안내)
│           ├── _queue_failed_grid.g7.html (단건·일괄 재시도·삭제)
│           ├── _queue_logs_grid.g7.html
│           ├── _modal_queue_job_detail.g7.html
│           └── _modal_queue_confirm.g7.html (재시도·삭제 확인 — 건별 결과)
│
├── 언어팩 관리
│   ├── admin_language_pack_list.g7.html (허브 — 아래 3화면이 이것을 extends)
│   │   └── partials/admin_language_pack_list/
│   │       ├── _content.g7.html (목록 본문 — extends 화면이 공유)
│   │       ├── _modal_install_bundled.g7.html
│   │       ├── _modal_refresh_cache.g7.html
│   │       └── _modal_slot_conflict.g7.html
│   ├── admin_language_packs.g7.html (코어 언어팩)
│   ├── admin_module_language_packs.g7.html (모듈 언어팩)
│   ├── admin_plugin_language_packs.g7.html (플러그인 언어팩)
│   └── admin_template_language_packs.g7.html (템플릿 언어팩)
│       └── partials/admin_extension_language_packs/_content.g7.html
│
├── 활동·알림 로그
│   ├── admin_activity_log_list.g7.html (활동 로그)
│   │   └── partials/admin_activity_log_list/
│   │       ├── _partial_datagrid.g7.html
│   │       └── _partial_filter.g7.html
│   ├── admin_member_notification_list.g7.html (회원 알림)
│   │   └── partials/admin_member_notification_list/
│   │       ├── _partial_datagrid.g7.html
│   │       └── _partial_filter.g7.html
│   └── admin_notification_log_list.g7.html (알림 발송 로그)
│       └── partials/admin_notification_log_list/
│           ├── _partial_datagrid.g7.html
│           ├── _partial_filter.g7.html
│           └── _modal_log_detail.g7.html
│
├── 2단계 인증
│   ├── auth/identity_challenge.g7.html (인증 챌린지 화면)
│   ├── admin_identity_logs.g7.html (인증 로그)
│   │   └── partials/admin_identity_logs/_modal_purge_confirm.g7.html
│   ├── admin_forgot_password.g7.html (비밀번호 찾기 — _admin_base 미상속)
│   └── admin_reset_password.g7.html (비밀번호 재설정 — _admin_base 미상속)
│
├── 공통 Partial
│   ├── partials/_modal_changelog.g7.html
│   ├── partials/_modal_license.g7.html
│   ├── partials/_modal_lifecycle_warnings.g7.html (확장 설치·활성화·업데이트·레이아웃 갱신이 일부 항목 실패·안내를 남긴 결과 창. 단계 이름은 번역이 있으면 그 이름, 지금 언어에 없으면 대체 언어 이름, 어느 언어에도 없으면 원문 키. `cause: declaration` 항목(확장 manifest 선언 형식 오류)은 「확장 개발자가 고칠 선언」 안내를 붙이고, 실패가 모두 그런 항목이면 제목·요약도 「확장 선언에 틀린 값이 있습니다」·버린 선언 건수(`declaration_title`·`declaration_summary`)로 바꾸고 「다시 실행」 대신 개발자에게 알리라는 문구 — 모듈·플러그인·템플릿·언어팩 목록·대시보드·환경설정이 연다)
│   ├── partials/_identity_challenge_modal.g7.html (2단계 인증 재확인 모달)
│   ├── partials/_package_integrity_notice.g7.html (패키지 서명 확인 결과·미서명 경고 패널 — 모듈·플러그인·템플릿 설치·업데이트 창과 언어팩 설치·업데이트 창이 공유, 닫히면 결과 전역값을 지움. 서버의 큰 문구가 사유 문장을 이미 품으면 사유 문단을 다시 그리지 않는다. 막힌 경우의 안내는 상태·사유별 — 미서명 `blocked_hint`, 검증 불가 `blocked_hint_unverifiable`, 확인을 설정으로 끈 서버(`reason=verification_disabled`) `blocked_hint_unverifiable_disabled`)
│   ├── partials/_modal_lifecycle_warnings.g7.html (확장 설치·활성화·업데이트 부분 실패 경고 결과 창 — 대시보드·모듈·플러그인·언어팩·환경설정 공유)
│   ├── partials/_shared/_layout_sync_preview.g7.html (화면별 처리 미리보기 — 모듈·플러그인·템플릿 목록의 레이아웃 갱신·업데이트 창 공용. 처리 방식(수정 유지·모두 교체)과 화면별 결정을 고르고, 판정은 서버 미리보기 API 결과를 그대로 그린다)
│   ├── partials/_shared/_extension_update_advanced.g7.html (확장 업데이트 창의 「고급 설정」 접이식 안 카드 — 터미널 업데이트 명령과 같은 선택지: PHP 라이브러리 설치 방식(모듈·플러그인만), 소스, ZIP, 강제. 모듈·플러그인·템플릿·언어팩 업데이트 창 공용, 7.2.1)
│   ├── partials/_shared/_extension_update_status.g7.html (확장 업데이트·설치 창 공용 진행·실패 안내 — 진행 중 시작 시각과 경과, 실패 응답의 outcome 별 지금 상태와 할 일. 필드 없는 옛 서버 응답이면 그리지 않는다, 7.2.1)
│   ├── partials/_shared/_modal_extension_update_result.g7.html (확장 업데이트 결과 창 — 이전 판에서 새 판, 화면별 레이아웃 처리 결과, 깨진 조각과 의존 경고. 모듈·플러그인·템플릿·언어팩 목록과 환경설정이 연다, 7.2.1)
│   └── partials/_modal_notification_delete_all_confirm.g7.html
│
├── 에러 페이지
│   └── errors/
│       ├── 401.g7.html (인증 필요)
│       ├── 403.g7.html (접근 거부)
│       ├── 404.g7.html (페이지 없음)
│       ├── 500.g7.html (서버 오류)
│       ├── 503.g7.html (서비스 불가)
│       ├── maintenance.g7.html (점검 중)
│       └── default.g7.html (공통 오류 화면 — 코드별 레이아웃이 없는 코드, `{{errorCode}}` 표시)
│
└── 테스트
    └── template_partial_test.g7.html
        └── partials/template_partial_test/
            ├── _content_section.g7.html
            ├── _header_section.g7.html
            └── _info_card.g7.html
```

---

### 카테고리별 가이드

#### 목록 페이지 패턴

**대표**: `admin_user_list.g7.html`, `admin_role_list.g7.html`

**구성**:
```text
extends: _admin_base
slots.content:
  └── PageHeader (제목, 액션 버튼)
  └── FilterGroup (선택적)
  └── DataGrid (columns, data, pagination)
  └── Pagination
```

**data_sources**:
```html
<data-source id="users" endpoint="/api/admin/users" method="GET" :auto_fetch="true">
  <params page="{{_local.page ?? 1}}" per_page="{{_local.per_page ?? 15}}"/>
</data-source>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "id": "users",
  "endpoint": "/api/admin/users",
  "method": "GET",
  "auto_fetch": true,
  "params": { "page": "{{_local.page ?? 1}}", "per_page": "{{_local.per_page ?? 15}}" }
}
```

**핸들러 패턴**:
- `apiCall` — 삭제, 상태 변경
- `navigate` — 상세/수정 페이지 이동
- `setState` — 필터, 페이지네이션 상태

**Partial 구조**: 모달 (삭제 확인, 상세 보기 등)

---

#### 상세 페이지 패턴

**대표**: `admin_user_detail.g7.html`

**구성**:
```text
extends: _admin_base
data_sources: [상세 API (route.id 기반)]
slots.content:
  └── PageHeader
  └── Card (기본 정보 섹션)
  └── Card (활동 내역 섹션)
  └── Card (권한 정보 섹션)
```

**data_sources**:
```html
<data-source id="user" endpoint="/api/admin/users/{{route.id}}" method="GET" :auto_fetch="true"/>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "id": "user",
  "endpoint": "/api/admin/users/{{route.id}}",
  "method": "GET",
  "auto_fetch": true
}
```

**핸들러 패턴**:
- `apiCall` — 상태 변경 (활성화/비활성화, 역할 변경)
- `navigate` — 목록으로 이동, 수정 페이지 이동

---

#### 폼 페이지 패턴

**대표**: `admin_user_form.g7.html`, `admin_role_form.g7.html`

**구성**:
```text
extends: _admin_base
data_sources: [상세 API (수정 시), 참조 데이터 (Select 옵션)]
slots.content:
  └── PageHeader
  └── Form
      ├── FormField + Input (텍스트)
      ├── FormField + Select (선택)
      ├── FormField + Toggle (토글)
      └── Button (저장/취소)
```

**핸들러 패턴**:
- `apiCall` — 생성 (POST) / 수정 (PUT)
- `navigate` — 성공 후 목록/상세로 이동

**주의사항**:
```text
✅ Form 내 Button에 type="button" 명시 (submit 방지)
✅ 수정 폼은 route.id 존재 여부로 생성/수정 구분
✅ FormField에 error prop으로 서버 검증 에러 표시
✅ 모듈이 주입한 칸도 같은 폼 상태에 실어 저장 요청 한 번으로 보낸다 (아래)
```

**모듈이 주입한 칸의 저장**: `admin_user_form` 의 [저장]은 코어 회원 저장 요청 **한 번**입니다
(`_local.form` 전체가 본문). 이커머스의 결제 통화·배송국가처럼 모듈이 `extension_form_content` 에 주입한
칸도 `name` 바인딩으로 같은 `_local.form` 에 실리고, 그 모듈이 코어 훅으로 같은 요청 안에서 검증·저장합니다.
검증 오류는 필드 이름 키로 `_local.errors` 에 담겨 주입 칸 아래에 뜹니다. 저장 성공 뒤 모듈 전용 엔드포인트를
따로 부르지 않습니다 — 저장이 두 요청으로 갈라지면 한쪽만 실패한 채 저장 완료가 뜨는 상태가 생깁니다.

---

#### 설정 페이지 패턴

**대표**: `admin_settings.g7.html`

**구성**:
```text
extends: _admin_base
data_sources: [설정 API]
slots.content:
  └── PageHeader
  └── TabNavigation (tabs)
  └── Div (탭별 partial 조건부 렌더링)
      ├── if: activeTab === 'general' → partial: _tab_general.g7.html
      ├── if: activeTab === 'mail' → partial: _tab_mail.g7.html
      ├── if: activeTab === 'security' → partial: _tab_security.g7.html
      └── ...
```

**Partial 구조**: `partials/admin_settings/_tab_*.g7.html` (9개 탭)

**핸들러 패턴**:
- `setState` — 탭 전환
- `apiCall` — 설정 저장
- `openModal` — 확인 다이얼로그

**일반 탭 「레이아웃 편집 단추」 카드** (코어 7.2.0): `general.layout_edit_button_enabled` 토글 하나. 끄면 운영 화면 오른쪽 아래의
레이아웃 편집 단추(코어 엔진이 그린다)가 숨는다. 저장 성공 갈래의 `set-state target="global" settings="{{result.data.frontend_settings}}"`
가 `_global.settings` 를 바꾸고 엔진이 그 값을 읽으므로 새로고침 없이 바로 반영된다 — 이 저장 갈래에서 `_global.settings` 갱신을 빼면 단추가
새로고침 전까지 남는다.

**상태 배지 색**: 정적 파일 상태(일반 탭)·사이트맵 진행(SEO 탭) 배지처럼 값에 따라 색을 바꾸는 배지는 `<class-map key="{{…}}">` 안에
`<variant when="값">클래스</variant>` 로 적는다. 굽기 결과는 노드 최상위 `classMap` 이고 엔진은 그 자리만 읽는다 — 컴포넌트 속성으로
`classMap` 을 넘기면 색이 적용되지 않고 DOM 에 `classmap="[object Object]"` 로 샌다(두 배지를 이렇게 바로잡음).

**사이트맵 진행 폴링·「지금 생성」**: 실시간 연결이 없으면 `sitemap_status` 데이터 소스가 진행 중(`queued`·`running`·`writing`)일 때만
3초 폴링을 켜고, **그 밖의 모든 값**(완료·실패·진행상황 없음 `null`)에서 끈다. 「완료/실패일 때만 끔」으로 두면 상태 캐시가 만료돼
진행상황이 비었을 때 화면을 떠날 때까지 폴링이 계속된다. 「지금 생성」은 다른 요청 버튼처럼 클릭 시 `_local.isRegeneratingSitemap`
을 켜서 스피너·「생성 중…」·잠김을 보이고, 성공·실패 양쪽에서 끈다(즉시 실행 큐는 응답까지 생성 시간만큼 걸린다). 성공 토스트는 서버 메시지(`response?.message`)를 먼저 쓴다 —
즉시 실행 큐면 서버가 생성을 끝내고 「완료」를 돌려주고, 비동기 큐면 「시작했습니다」를 돌려준다. 진행 중·잠금 남음(409)은 실패 토스트가
`error.message` 를 그대로 보여 준다.

**언어팩 탭의 빌려 온 창**: 언어팩 탭은 언어팩 관리 화면의 목록 조각(`admin_language_pack_list/_content`)을 그대로 쓰므로,
그 조각이 여는 창도 `admin_settings.g7.html` 이 같은 조각 파일(`partials/admin_language_pack_list/_modal_*`)을 `<modal>` 로
선언해야 동작이 이어진다(사본을 두지 않는다). 같은 로케일 자리를 두 언어팩이 다툴 때 스위치의 409 갈래가 여는
`_modal_slot_conflict` 도 여기에 포함된다 — 이 선언이 빠져 있어 환경설정에서는 충돌 때 아무 창도 뜨지 않았다.
목록 조각이 여는 창을 늘리면 이 화면의 선언도 함께 늘린다.

---

#### 확장 관리 패턴

**대표**: `admin_module_list.g7.html`, `admin_plugin_list.g7.html`, `admin_template_list.g7.html`

**구성**:
```text
extends: _admin_base
data_sources: [확장 목록 API]
slots.content:
  └── PageHeader (새로고침, 수동 설치 버튼)
  └── DataGrid/CardGrid (확장 목록)
      ├── StatusBadge (상태)
      ├── ActionMenu (설치/활성화/비활성화/삭제/업데이트)
      └── ExtensionBadge (모듈 식별)
modals:
  ├── _modal_detail.g7.html (상세 정보)
  ├── _modal_install.g7.html (설치 확인 — 의존·연동·언어팩 함께 설치, 연동의 필수 의존 「함께 설치」 줄)
  ├── _modal_uninstall.g7.html (삭제 확인)
  ├── _modal_update.g7.html (업데이트)
  └── _modal_force_activate.g7.html 등
```

**핸들러 패턴**:
- `apiCall` — 설치, 활성화, 비활성화, 삭제, 업데이트
- `openModal` — 확인 다이얼로그
- `setState` — 선택된 확장 정보 저장

**상단 안내 배너** (모듈·플러그인 목록):
- 자동 비활성화된 확장(`auto_deactivated_banner` 데이터 소스의 `items`)
- 미배치 공식 번들(`unplaced_bundled_notice`)
- 캐시 미생성 경고(코어 7.2.2) — 같은 `auto_deactivated_banner` 응답의 `bootstrap_cache.unavailable` 이 비어 있지 않을 때만 그린다. 메모리가 모자라거나 굽기가 실패해 라우트·설정 캐시가 없는 상태이며, 항목마다 사유(`insufficient_memory` 면 한도를 넣은 `$t('…reason_insufficient_memory', {limit})`, 그 밖은 `reason_other`)와 서버에서 한 번 실행할 명령(`copyMarkupToClipboard` 로 복사)을 보인다. 닫기 단추는 없다 — 캐시가 다시 구워지거나 운영자가 안내된 명령을 실행하면 서버가 표식을 지워 사라진다. 좁은 화면(`portable`)에서는 명령 칸이 한 줄을 다 쓰고(`class-merge="flex-none w-full"`) 「복사」가 아래로 내려간다. 두 목록 화면이 같은 배선을 쓴다(쌍둥이)

**특수사항**:
- 템플릿 관리는 Admin/User 탭 분리 (`_tab_admin.g7.html`, `_tab_user.g7.html`)
- 레이아웃 편집기 (`admin_template_layout_edit.g7.html`)는 CodeEditor + 실시간 미리보기
- 목록 격자는 `ExtensionCardGrid` 다(언어팩 목록 `admin_language_pack_list/_content` 도 같다).
- **「숨김 항목 포함」 체크는 주소(`query.include_hidden`)가 원천이다.** 목록 `params` 는
  `include_hidden="{{query.include_hidden === '1' ? 1 : 0}}"` 로 읽고, 체크 `change` 는
  `<navigate path="…" :mergeQuery="true"><query include_hidden="{{$event.target.checked ? '1' : undefined}}" :page="1"/></navigate>`
  로 주소만 바꾼다(주소가 바뀌면 목록을 다시 받으므로 따로 `refetch-data-source` 하지 않는다). 종전의
  `_local.showHidden` 은 페이지를 넘기면 풀려 체크는 켜진 채 숨김을 뺀 목록을 받았고, `set-state` 직후 재조회가
  이전 값으로 나가 한 박자 늦게 반영됐다. 이 값을 화면 상태로 되돌리지 않는다.
- 템플릿 관리의 종류 탭 전환(`tab_navigation` 의 `change`)은 다른 주소(`/admin/templates/{type}`)로의 이동이라 쿼리를
  넘기지 않지만, `include_hidden` 만은 `<query include_hidden="{{query.include_hidden === '1' ? '1' : undefined}}"/>` 로
  이어 준다 — 보는 방식이지 목록 상태가 아니기 때문이다. 검색어·쪽은 탭마다 다른 목록이라 넘기지 않는다.
- 설치·제거·업데이트·레이아웃 갱신·비활성화·강제 활성화 확인 창의 성공 갈래는 **`<close-modal/>` 을 먼저 하고 그 뒤에**
  `selectedModule`·`selectedPlugin`·`selectedTemplate` 를 비운다. 순서를 거꾸로 두면 목록 재조회·확장 재로딩이 끝날 때까지
  닫히는 창 문구의 확장 이름 자리가 빈 표시로 남았다. 회귀 고정: `__tests__/layouts/admin-extension-modal-close-keeps-name.test.ts`.
- 레이아웃 편집기의 미리보기(레이아웃 파일·덮어쓰기형 확장 조각·주입형 조각 대상 고르는 창)는 서버가 템플릿 종류에 맞춰 내주는
  `response.data.preview_url`(관리자 템플릿 `/admin/preview/{token}`, 사용자 템플릿 `/preview/{token}`)을 연다. 주소를
  `/preview/{token}` 으로 고정하면 관리자 템플릿 레이아웃이 사용자 셸에서 활성 사용자 템플릿 자원으로 그려진다.
- 이 체크는 최고관리자 전용이며 `data-if="{{current_user?.data?.is_super === true}}"` 로 가린다 — 관리자 로그인
  응답 전역 이름은 `current_user` 이고 값은 `data` 아래에 있다. 존재하지 않는 `currentUser` 를 읽어 최고관리자에게도
  체크가 보이지 않던 것을 바로잡았다.
- 체크는 모듈·플러그인·템플릿(사용자/관리자 탭 각각) 화면 모두 **툴바 안** [보기 전환, 체크, 검색] 순서다. 툴바는
  `flex flex-wrap items-center gap-x-4 gap-y-3` 한 줄 구조이고, PC 는 보기 전환의 `mr-auto` 가 체크와 검색을 오른쪽으로
  밀어 체크가 검색칸 바로 왼쪽(16px)에 붙는다. 모바일(portable)은 보기 전환에서 `mr-auto` 를 빼 체크가 보기 전환 바로
  오른쪽에 오고 검색이 전폭으로 다음 줄에 내려간다. 검색칸 너비는 래퍼(`search_bar_box`: PC `w-64`, 모바일 `w-full`)가
  맡는다 — `SearchBar` 는 받은 class 를 안쪽 input 에만 걸어 바깥 div 가 내용 폭이 되기 때문이다. 종전처럼 툴바를
  `justify-between` 에 자식 셋으로 두면 체크가 남는 폭 정중앙에 뜨고, 모바일 class 를 `row-stack` 으로 바꾸면 보기 전환
  상자 안에 8px 이 들어가 아래가 빈다.
- 켜기/끄기 스위치는 격자의 `resyncKey="{{_global.extensionToggleResync ?? 0}}"` 계약을 따른다
  (§[components.md](components.md) `ExtensionCardGrid` 스위치 재동기). 토글 요청의 `fail` 과 409(의존 충돌 창)
  갈래에서 `_global.extensionToggleResync` 를 1 올린다 — 409 는 `fail` 을 거치지 않으므로 그 갈래에서도 목록을
  다시 받는다. 템플릿은 확인 창을 여는 시점에 올려, 창이 답을 받을 때까지 스위치를 서버 값에 둔다.
- 버튼 잠금은 서버가 422 로 거절하는 상태와 맞춘다: 코어 요구 버전 미충족(`core_compatible === false`)이면 설치와
  켜기를, `installing`·`uninstalling`·`updating` 진행 중이면 스위치·삭제·업데이트를 잠근다.
- PHP 확장 배지(코어 7.1.4+): 행의 `php_extensions.missing_required` 가 있으면 「PHP 확장 필요: 이름(미설치)」(danger),
  `missing_suggested` 가 있으면 「권장 PHP 확장: 이름(미설치)」(warning, title 에 composer.json 의 사유)를 단다. 상세 창은
  `php_extensions_section` 에 선언된 확장마다 필수/권장과 설치 여부를 보인다(선언이 없으면 절을 그리지 않는다). 필수 미충족이면
  서버가 설치·활성화를 422 `php_extension_missing` 으로 거절한다 — 배지는 그 이유를 미리 보이는 표시다. 옛 코어는 필드를 싣지
  않으므로 `?.`·`?? []` 로 읽어 아무것도 그리지 않는다.
- 모듈·플러그인·템플릿을 다시 켜면 서버가 함께 꺼졌던 언어팩(`pending_language_packs`)을 한 번만 실어 주므로, 활성
  성공 갈래(모듈·플러그인은 스위치 요청, 템플릿은 `_modal_activate`·`_modal_force_activate`)가 `_global.reactivateLanguagePacksData` 에 담고 언어팩 관리 권한(`core.language_packs.manage`)이 있을
  때만 `_modal_reactivate_language_packs` 를 연다. 각 목록 레이아웃이 이 창을 `<modal>` 로 선언해 둔다.

---

#### 에러 페이지 패턴

**대표**: `errors/404.g7.html`

**구성**:
```text
extends: _admin_base (content 슬롯만 채운다 — 사이드바·머리글은 베이스가 그린다)
slots.content:
  └── Div (본문 중앙 정렬)
      ├── Icon (에러 아이콘)
      ├── H1 (에러 코드 — 코드 레이아웃은 숫자를 박고, default 는 {{errorCode}})
      ├── H2 (제목)
      ├── P (에러 메시지)
      └── A (홈으로 이동 — default 는 새로고침 Button 을 앞에 둔다)
```

**핸들러 패턴**:
- `navigate` — 대시보드/홈으로 이동
- `refresh` — 새로고침 (`errors/default`)

---

### 베이스 레이아웃 구조

#### _admin_base.g7.html

모든 관리자 페이지의 공통 구조를 정의합니다.

```text
_admin_base.g7.html
├── init_actions: [initTheme, initMenuFromUrl]
├── data_sources: [admin_menu, notifications]
├── components:
│   ├── AdminSidebar (menu: admin_menu.data)
│   ├── AdminHeader (user, notifications)
│   ├── Toast
│   ├── PageTransitionIndicator
│   └── Div (content area)
│       └── slot: "content" (← 하위 레이아웃이 채움)
└── AdminFooter
```

**슬롯**:
- `content` — 각 페이지의 메인 콘텐츠가 삽입되는 위치

**머리 알림과 알림 조회 권한**: 로그인 관리자(`current_user`)를 받으면 알림 조회 권한(`core.notifications.read`) 보유 여부를
전역 `adminNotificationsReadable` 에 올리고, 거짓이면 알림 목록·안 읽은 수 데이터소스와 종 아이콘(데스크톱·모바일)을 두지 않습니다.
판정은 로그인 관리자 응답이 와야 서므로, 새로 연 탭·새로고침·주소 직접 진입·로그인 직후의 첫 화면에서는 두 요청이 한 번 나갑니다.
그때 권한이 없어 나는 403 은 두 데이터소스가 조용히 넘기고(`errorHandling` 403 `suppress`), 401·500 같은 다른 오류는 종전 처리 그대로입니다.

---

### 관련 문서

활동 로그 목록은 `admin_activity_log_list.g7.html`, 본인인증 이력 목록은 `admin_identity_logs.g7.html`에서 필터와 상세 조회를 제공하며, 조각 `partials/admin_identity_logs/_partial_datagrid.g7.html`·`_partial_filter.g7.html`·`_modal_log_detail.g7.html`·`_modal_purge_confirm.g7.html`(기간 일괄 삭제 확인) 네 벌로 나뉩니다.

활동 로그 목록의 행위자 칸(`templates/_bundled/sirsoft-admin_basic/layouts/partials/admin_activity_log_list/_partial_datagrid.g7.html`)은 `row.user.uuid` 유무로 회원 메뉴(회원 정보 보기·이 사람으로 검색)를 가릅니다. 회원이 없는 로그(시스템·CLI)도 API 가 `user` 객체(`uuid: null`, `name`: "시스템" / "시스템(CLI)")를 주므로, `user` 유무로 가르면 시스템 로그에 회원 메뉴가 그려집니다.

- [sirsoft-admin_basic 컴포넌트](components.md)
- [sirsoft-admin_basic 핸들러](handlers.md)
- [레이아웃 JSON 스키마](../../../../docs/frontend/layout-json.md)
- [레이아웃 상속](../../../../docs/frontend/layout-json-inheritance.md)
- [sirsoft-basic 레이아웃](../../sirsoft-basic/docs/layouts.md)

## 레이아웃 주석

새 이벤트 블록(`<on>`)·모달 참조(`<modal src>`)를 만들면 같은 변경에서 설명 주석을 단다 — 이벤트 블록은 `<on>` 앞이 아니라 **첫 액션 앞**에 쓴다(`<on>` 앞 주석은 컴파일 에러). 주석 주입(S21)이 완료로 선언된 뒤라 빈 자리가 생기면 `CommentAnchorStageLedgerTest` 가 red 가 된다. 주석은 산출 JSON 의 `comment` 키로만 들어가고 공개 서빙에서 제거되므로 화면 동작은 바뀌지 않는다.
