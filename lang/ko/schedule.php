<?php

return [
    // 메시지
    'fetch_success' => '스케줄 목록을 조회했습니다.',
    'fetch_failed' => '스케줄 목록 조회에 실패했습니다.',
    'already_running' => '이 스케줄이 이미 실행 중입니다(중복 실행 방지). 끝난 뒤 다시 실행하세요.',
    'run_lock_unavailable' => '스케줄 실행 잠금 저장소(캐시)를 쓸 수 없어 실행하지 않았습니다.',
    'create_success' => '스케줄이 생성되었습니다.',
    'create_failed' => '스케줄 생성에 실패했습니다.',
    'update_success' => '스케줄이 수정되었습니다.',
    'update_failed' => '스케줄 수정에 실패했습니다.',
    'delete_success' => '스케줄이 삭제되었습니다.',
    'delete_failed' => '스케줄 삭제에 실패했습니다.',
    'run_success' => '스케줄이 실행되었습니다.',
    'run_failed' => '스케줄 실행에 실패했습니다.',
    'duplicate_success' => '스케줄이 복사되었습니다.',
    'duplicate_failed' => '스케줄 복사에 실패했습니다.',
    'bulk_status_updated' => '선택한 스케줄의 상태가 변경되었습니다.',
    'bulk_update_status_failed' => '스케줄 상태 일괄 변경에 실패했습니다.',
    'bulk_delete_success' => '선택한 스케줄이 삭제되었습니다.',
    'bulk_delete_failed' => '스케줄 일괄 삭제에 실패했습니다.',
    'statistics_success' => '스케줄 통계를 조회했습니다.',
    'statistics_failed' => '스케줄 통계 조회에 실패했습니다.',
    'history_fetch_success' => '실행 이력을 조회했습니다.',
    'history_fetch_failed' => '실행 이력 조회에 실패했습니다.',
    'history_delete_success' => '실행 이력이 삭제되었습니다.',
    'history_delete_failed' => '실행 이력 삭제에 실패했습니다.',
    'history_not_found' => '실행 이력을 찾을 수 없습니다.',
    'copy' => '복사본',
    'shell_command_failed' => 'Shell 명령 실행에 실패했습니다.',
    'http_request_failed' => 'HTTP 요청 실패 (상태: :status)',
    'url_not_public' => '내부 네트워크 주소(사설 IP·localhost 등)는 호출할 수 없습니다. 사내 주소를 호출해야 한다면 환경설정 > 보안에서 "내부 네트워크 주소 호출 허용"을 켜주세요.',
    'url_redirect_not_public' => '호출한 주소가 허용되지 않는 주소로 넘겨(리다이렉트) 호출을 중단했습니다. 사내 주소로 넘기는 호출이 정상이라면 환경설정 > 보안에서 "내부 네트워크 주소 호출 허용"을 켜주세요.',
    'shell_not_allowed' => '허용되지 않은 Shell 명령입니다. 서버에 등록된 실행 파일만 스케줄로 실행할 수 있습니다.',
    'artisan_not_allowed' => '이 Artisan 명령은 보안상 스케줄로 실행할 수 없습니다.',
    'owned_not_deletable' => '코어·확장이 등록한 작업은 삭제할 수 없습니다. 실행을 멈추려면 비활성으로 바꾸세요.',
    'owner_inactive' => '이 스케줄을 소유한 확장이 비활성 상태라 실행할 수 없습니다. 확장을 활성화한 뒤 다시 시도하세요.',
    'job_not_found' => 'Job 클래스를 찾을 수 없습니다: :class',
    'artisan_command_failed' => 'Artisan 명령이 종료 코드 :code 로 끝났습니다.',
    'job_not_allowed' => '허용되지 않은 Job 클래스입니다. 보안 허용목록에 등록된 Job 만 스케줄로 실행할 수 있습니다.',
    'owners_fetch_success' => '스케줄 소유자 목록을 조회했습니다.',
    'owners_fetch_failed' => '스케줄 소유자 목록 조회에 실패했습니다.',
    'status_fetch_success' => '스케줄러 상태를 조회했습니다.',
    'status_fetch_failed' => '스케줄러 상태 조회에 실패했습니다.',
    'run_queued' => '스케줄을 큐에 넣었습니다. 워커가 처리하면 실행 이력에 기록됩니다.',
    'security_fetch_success' => '스케줄 보안 정책을 조회했습니다.',
    'security_fetch_failed' => '스케줄 보안 정책 조회에 실패했습니다.',

    // 보안 정책 덮어쓰기 파일(storage/app/schedule_security.json) 형식 오류 — 파일 전체를 무시한다
    'security' => [
        'override_error' => [
            'invalid_json' => '보안 정책 덮어쓰기 파일이 올바른 JSON 이 아닙니다(:detail). 파일 전체를 무시하고 기본 정책만 적용합니다.',
            'not_object' => '보안 정책 덮어쓰기 파일의 「:key」 항목은 객체({ })여야 합니다. 파일 전체를 무시하고 기본 정책만 적용합니다.',
            'unknown_key' => '보안 정책 덮어쓰기 파일에 알 수 없는 항목 「:key」가 있습니다. 파일 전체를 무시하고 기본 정책만 적용합니다.',
            'not_overridable' => '「:key」 항목은 덮어쓰기 파일로 바꿀 수 없습니다(Shell 은 .env 의 SCHEDULE_SHELL_ENABLED·SCHEDULE_SHELL_ALLOWED_BINARIES 로 설정). 파일 전체를 무시하고 기본 정책만 적용합니다.',
            'invalid_command' => '허용목록의 명령 이름 「:command」 형식이 올바르지 않습니다. 파일 전체를 무시하고 기본 정책만 적용합니다.',
            'invalid_allowlist_entry' => '허용목록 「:command」 항목은 options(옵션 이름 배열)·max_arguments(0~10 정수)만 가질 수 있습니다. 파일 전체를 무시하고 기본 정책만 적용합니다.',
            'invalid_list' => '「:key」 항목은 올바른 형식의 문자열 배열이어야 합니다. 파일 전체를 무시하고 기본 정책만 적용합니다.',
            'too_large' => '보안 정책 덮어쓰기 파일이 너무 큽니다(최대 :max 바이트). 파일 전체를 무시하고 기본 정책만 적용합니다.',
            'unreadable' => '보안 정책 덮어쓰기 파일을 읽을 수 없습니다. 파일 권한을 확인하세요. 기본 정책만 적용합니다.',
        ],
    ],

    // 작업 유형
    'type' => [
        'artisan' => 'Artisan',
        'shell' => 'Shell',
        'url' => 'URL',
        'job' => 'Job',
    ],

    // 실행 주기
    'frequency' => [
        'everyThirtySeconds' => '30초마다',
        'everyMinute' => '매분',
        'hourly' => '매시간',
        'daily' => '매일',
        'weekly' => '매주',
        'monthly' => '매월',
        'custom' => '사용자 정의',
    ],

    // 실행 방식
    'dispatch_mode' => [
        'sync' => '바로 실행',
        'queue' => '큐로 보내기',
    ],

    // 실행 이력 기록
    'history_mode' => [
        'all' => '모든 실행 기록',
        'failures_only' => '실패만 기록',
    ],

    // 소유자
    'owner' => [
        'custom' => '직접 등록',
    ],

    // 실행 결과
    'result' => [
        'success' => '성공',
        'failed' => '실패',
        'running' => '실행 중',
        'never' => '미실행',
        'rejected' => '거절됨',
    ],

    // 거절 사유 (큐로 보낸 수동 실행을 시작하지 않은 이유 — 실행 이력의 「거절됨」 행)
    'reject_reason' => [
        'already_running' => '앞선 실행이 아직 끝나지 않아 실행하지 않았습니다(중복 실행 방지).',
        'run_lock_unavailable' => '실행 잠금 저장소(캐시)를 쓸 수 없어 실행하지 않았습니다.',
        'owner_inactive' => '이 스케줄을 소유한 확장이 비활성 상태라 실행하지 않았습니다.',
    ],

    // 트리거 유형
    'trigger_type' => [
        'scheduled' => '예약 실행',
        'manual' => '수동 실행',
    ],

    // 소요 시간
    'duration' => [
        'seconds' => '초',
        'minutes' => '분',
    ],

    // 검증 메시지
    'validation' => [
        'page_integer' => '페이지 번호는 정수여야 합니다.',
        'page_min' => '페이지 번호는 1 이상이어야 합니다.',
        'per_page_integer' => '페이지당 항목 수는 정수여야 합니다.',
        'per_page_min' => '페이지당 항목 수는 1 이상이어야 합니다.',
        'per_page_max' => '페이지당 항목 수는 100 이하여야 합니다.',
        'type_invalid' => '유효하지 않은 작업 유형입니다.',
        'frequency_invalid' => '유효하지 않은 실행 주기입니다.',
        'status_invalid' => '유효하지 않은 상태입니다.',
        'last_result_invalid' => '유효하지 않은 실행 결과입니다.',
        'history_status_invalid' => '유효하지 않은 이력 상태입니다.',
        'trigger_type_invalid' => '유효하지 않은 트리거 유형입니다.',
        'created_from_invalid' => '시작일 형식이 올바르지 않습니다.',
        'created_to_invalid' => '종료일 형식이 올바르지 않습니다.',
        'created_to_after_from' => '종료일은 시작일 이후여야 합니다.',
        'started_from_invalid' => '시작일 형식이 올바르지 않습니다.',
        'started_to_invalid' => '종료일 형식이 올바르지 않습니다.',
        'started_to_after_from' => '종료일은 시작일 이후여야 합니다.',
        'sort_by_invalid' => '유효하지 않은 정렬 기준입니다.',
        'sort_order_invalid' => '유효하지 않은 정렬 순서입니다.',
        'name_required' => '식별자는 필수입니다.',
        'name_max' => '식별자는 255자 이하여야 합니다.',
        'type_required' => '작업 유형은 필수입니다.',
        'command_required' => '명령은 필수입니다.',
        'command_max' => '명령은 2000자 이하여야 합니다.',
        'expression_required' => 'Cron 표현식은 필수입니다.',
        'expression_max' => 'Cron 표현식은 100자 이하여야 합니다.',
        'expression_invalid' => 'Cron 표현식이 올바르지 않습니다. 「분 시 일 월 요일」 순서로 입력해 주세요. 예: 0 4 * * *',
        'frequency_required' => '실행 주기는 필수입니다.',
        'timeout_integer' => '제한 시간은 정수여야 합니다.',
        'timeout_min' => '제한 시간은 1초 이상이어야 합니다.',
        'timeout_max' => '제한 시간은 86400초(24시간) 이하여야 합니다.',
        'ids_required' => 'ID 목록은 필수입니다.',
        'ids_array' => 'ID 목록은 배열이어야 합니다.',
        'ids_min' => '최소 1개 이상의 ID가 필요합니다.',
        'id_integer' => 'ID는 정수여야 합니다.',
        'id_exists' => '존재하지 않는 스케줄입니다.',
        'id_exists_or_owned' => '존재하지 않거나 삭제할 수 없는(코어·확장이 등록한) 스케줄입니다.',
        'is_active_required' => '활성 여부는 필수입니다.',
        'is_active_boolean' => '활성 여부는 참/거짓이어야 합니다.',
        'label_required' => '작업명은 필수입니다.',
        'dispatch_mode_invalid' => '유효하지 않은 실행 방식입니다.',
        'history_mode_invalid' => '유효하지 않은 이력 기록 방식입니다.',
        'without_overlapping_integer' => '중복 실행 방지 시간은 분 단위 정수여야 합니다.',
        'without_overlapping_range' => '중복 실행 방지 시간은 0(끔)부터 :max분 사이여야 합니다.',
        'queue_connection_max' => '큐 연결 이름은 50자 이하여야 합니다.',
        'queue_name_max' => '큐 이름은 100자 이하여야 합니다.',
        'timezone_invalid' => '유효하지 않은 시간대입니다.',
        'field_not_editable' => '이 항목은 화면에서 지정할 수 없습니다.',
        'owned_field_locked' => '코어·확장이 등록한 작업은 이 항목을 바꿀 수 없습니다.',
        'job_not_allowed' => '허용되지 않은 Job 클래스입니다. 보안 허용목록에 등록된 Job 만 스케줄로 실행할 수 있습니다.',
        'search_field_invalid' => '유효하지 않은 검색 대상입니다.',
        'extension_type_invalid' => '유효하지 않은 소유 구분입니다.',
        'overlap_invalid' => '유효하지 않은 중복 실행 방지 조건입니다.',
    ],

    // 검증 필드 표시 이름
    'attributes' => [
        'page' => '페이지',
        'per_page' => '페이지당 항목 수',
        'search_field' => '검색 대상',
        'search_keyword' => '검색어',
        'filters' => '검색 조건',
        'filters_operator' => '검색 방식',
        'owner' => '소유',
        'owner_identifier' => '소유 확장',
        'type' => '작업 유형',
        'status' => '상태',
        'last_result' => '최근 실행 결과',
        'frequency' => '실행 주기',
        'dispatch_mode' => '실행 방식',
        'without_overlapping' => '중복 실행 방지',
        'history_mode' => '실행 이력',
        'run_in_maintenance' => '점검 모드 실행',
        'created_start_date' => '등록일 시작',
        'created_end_date' => '등록일 끝',
        'sort_by' => '정렬 기준',
        'sort_order' => '정렬 순서',
        'name' => '식별자',
        'label' => '작업명',
        'description' => '설명',
        'command' => '명령',
        'expression' => 'Cron 표현식',
        'timeout' => '제한 시간',
        'is_active' => '활성 여부',
        'on_one_server' => '한 서버에서만 실행',
        'notify_on_failure' => '실패 알림',
        'queue_connection' => '큐 연결',
        'queue_name' => '큐 이름',
        'timezone' => '시간대',
        'enabled_condition' => '실행 조건',
        'command_class' => '명령 클래스',
    ],

    // 웹 크론 (예약 작업 주소 호출)
    'cron' => [
        'invalid_token' => '호출 번호가 올바르지 않습니다.',
        'ip_not_allowed' => '허용되지 않은 주소에서의 호출입니다.',
        'disabled' => '예약 작업이 서버 크론 전용으로 설정되어 있어 주소 호출로는 실행하지 않습니다.',
        'disabled_on_server' => '이 서버는 스케줄 실행이 꺼져 있어(G7_SCHEDULER=off) 주소 호출로 실행하지 않았습니다. 스케줄을 돌리는 서버의 주소로 호출하세요.',
        'disabled_stage' => '검수 서버(G7_RUNTIME_ROLE=stage)라 주소 호출로 실행하지 않았습니다. 스케줄은 운영 서버에서만 실행합니다.',
        'throttled' => '최소 호출 간격이 지나지 않아 이번 호출은 실행하지 않았습니다. 밀린 작업은 다음 호출에서 함께 처리됩니다.',
        'completed' => '예약 작업 실행을 마쳤습니다.',
        'run_failed' => '예약 작업 실행에 실패했습니다.',
        'token_fetch_success' => '호출 주소를 조회했습니다.',
        'token_fetch_failed' => '호출 주소 조회에 실패했습니다.',
        'token_rotated' => '호출 번호를 재발급했습니다. 기존 주소는 즉시 무효가 됩니다.',
        'token_rotate_failed' => '호출 번호 재발급에 실패했습니다.',
        'console_summary' => '예약 작업 :due건 중 :executed건 실행, :failed건 실패, :skipped건 건너뜀 (:duration ms)',
        'console_truncated' => '실행 시간 상한에 걸려 남은 작업은 다음 호출로 넘겼습니다.',
    ],

    // 대시보드 경고 (예약 작업 미실행)
    'alerts' => [
        'not_running_title' => '예약 작업이 :days일째 실행되지 않았습니다',
        'not_running_guidance_web' => '환경설정 > 시스템에서 호출 주소를 복사해 호스팅 관리자 페이지의 예약 실행에 등록해 주세요.',
        'not_running_guidance_cron' => '서버에 등록한 예약 실행(crontab)이 정상 동작하는지 확인해 주세요.',
        'not_running_action' => '예약 작업 설정 열기',
    ],

    // 권한
    'permissions' => [
        'read' => '스케줄 조회',
        'create' => '스케줄 생성',
        'update' => '스케줄 수정',
        'delete' => '스케줄 삭제',
        'run' => '스케줄 실행',
    ],
];
