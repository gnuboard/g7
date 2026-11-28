<?php

return [
    /*
    |--------------------------------------------------------------------------
    | 대시보드 언어 파일
    |--------------------------------------------------------------------------
    |
    | 대시보드 API 응답 및 메시지에 사용되는 문자열입니다.
    |
    */

    // API 응답 메시지
    'stats_loaded' => '대시보드 통계를 성공적으로 조회했습니다.',
    'stats_failed' => '대시보드 통계 조회에 실패했습니다.',
    'user_graph_loaded' => '회원 가입·탈퇴 추이를 조회했습니다.',
    'user_graph_failed' => '회원 가입·탈퇴 추이를 불러오지 못했습니다.',
    'resources_loaded' => '시스템 리소스 정보를 성공적으로 조회했습니다.',
    'resources_failed' => '시스템 리소스 정보 조회에 실패했습니다.',
    'activities_loaded' => '최근 활동을 성공적으로 조회했습니다.',
    'activities_failed' => '최근 활동 조회에 실패했습니다.',
    'alerts_loaded' => '시스템 알림을 성공적으로 조회했습니다.',
    'alerts_failed' => '시스템 알림 조회에 실패했습니다.',
    'recent_notifications_loaded' => '최근 알림을 성공적으로 조회했습니다.',
    'recent_notifications_failed' => '최근 알림 조회에 실패했습니다.',

    // 통계 카드
    'stats' => [
        'status_normal' => '정상',
        'status_warning' => '경고',
    ],

    // 최근 활동
    'activities' => [
        'user_registered' => ':name 님이 가입했습니다.',
    ],
    // `dashboard:*` 명령 출력
    'console' => [
        'broadcast_resources' => [
            'done' => '시스템 리소스 정보가 브로드캐스트되었습니다.',
        ],
    ],
];
