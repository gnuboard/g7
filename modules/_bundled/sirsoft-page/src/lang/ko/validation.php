<?php

return [
    /*
    |--------------------------------------------------------------------------
    | 페이지 검증 메시지
    |--------------------------------------------------------------------------
    */

    // slug 검증 메시지
    'slug' => [
        'required' => '페이지 슬러그는 필수입니다.',
        'format' => '페이지 슬러그는 영문 소문자, 숫자, 하이픈(-)만 사용할 수 있습니다.',
        'unique' => '이미 사용 중인 슬러그입니다.',
        'max' => '슬러그는 :max자를 초과할 수 없습니다.',
    ],

    // title 검증 메시지
    'title' => [
        'required' => '페이지 제목은 필수입니다.',
        'max' => '페이지 제목은 :max자를 초과할 수 없습니다.',
        'locale_required' => '기본 언어(:locale)의 제목은 필수입니다.',
    ],

    // content 검증 메시지
    'content' => [
        'max' => '페이지 본문이 너무 깁니다.',
    ],

    // content_mode 검증 메시지
    'content_mode' => [
        'in' => '본문 형식은 html 또는 text 중 하나여야 합니다.',
    ],

    // published 검증 메시지
    'published' => [
        'boolean' => '발행 여부는 true 또는 false여야 합니다.',
        'required' => '발행 여부는 필수입니다.',
    ],

    // ids 검증 메시지 (일괄 처리)
    'ids' => [
        'required' => '처리할 페이지를 선택해 주세요.',
        'array' => '페이지 목록 형식이 올바르지 않습니다.',
        'min' => '최소 :min개 이상의 페이지를 선택해 주세요.',
        'integer' => '페이지 ID는 정수여야 합니다.',
        'exists' => '선택한 페이지 중 존재하지 않는 항목이 있습니다.',
    ],

    // per_page 검증 메시지
    'per_page' => [
        'integer' => '페이지당 항목 수는 숫자여야 합니다.',
        'min' => '페이지당 항목 수는 최소 :min개 이상이어야 합니다.',
        'max' => '페이지당 항목 수는 최대 :max개를 초과할 수 없습니다.',
    ],

    // search 검증 메시지
    'search' => [
        'max' => '검색어는 최대 :max자까지 입력 가능합니다.',
    ],

    // 검증 오류에 표시할 사용자 친화적 필드명
    'attributes' => [
        'placement' => [
            'position' => '노출 자리',
            'page_id' => '페이지',
            'is_active' => '노출 여부',
            'show_title' => '제목 보이기',
            'show_more_link' => '더 보기 링크',
            'max_height' => '접는 높이',
            'empty_locale' => '빈 번역 처리',
            'ids' => '선택 항목',
            'action' => '일괄 변경 동작',
            'placements' => '자리 지정 목록',
            'paths' => '주소 목록',
        ],
        'content_media' => [
            'file' => '본문 미디어 파일',
            'temp_key' => '임시 키',
        ],
        'search' => '검색어',
        'temp_key' => '임시 첨부 키',
        'title' => '페이지 제목',
        'content' => '페이지 본문',
    ],

    // search_field 검증 메시지
    'search_field' => [
        'in' => '검색 필드는 all, title, slug 중 하나여야 합니다.',
    ],

    // sort_by 검증 메시지
    'sort_by' => [
        'in' => '정렬 기준은 created_at, published_at 중 하나여야 합니다.',
    ],

    // sort_order 검증 메시지
    'sort_order' => [
        'in' => '정렬 방향은 asc 또는 desc여야 합니다.',
    ],

    // temp_key 검증 메시지
    'temp_key' => [
        'string' => '임시 키 형식이 올바르지 않습니다.',
        'max' => '임시 키는 :max자를 초과할 수 없습니다.',
    ],

    /*
    |--------------------------------------------------------------------------
    | 첨부파일 검증 메시지
    |--------------------------------------------------------------------------
    */

    'attachment' => [
        'file' => [
            'required' => '파일을 선택해 주세요.',
            'file' => '올바른 파일 형식이 아닙니다.',
            'max' => '파일 크기는 :maxKB를 초과할 수 없습니다.',
            'mimes' => '허용되지 않는 파일 형식입니다.',
            'mimetypes' => '허용되지 않는 파일 형식입니다.',
        ],
        'order' => [
            'required' => '순서 정보는 필수입니다.',
            'array' => '순서 정보 형식이 올바르지 않습니다.',
        ],
    ],

    // 화면 노출 검증 메시지
    'placement' => [
        'position_required' => '노출 자리를 골라 주세요.',
        'position_unregistered' => '등록되지 않은 노출 자리입니다. 이 자리에는 새로 올리거나 순서를 바꿀 수 없습니다.',
        'page_required' => '올릴 페이지를 골라 주세요.',
        'page_exists' => '고른 페이지를 찾을 수 없습니다.',
        'duplicate' => '이 페이지는 이미 그 자리에 올라가 있습니다.',
        'limit_exceeded' => '이 자리에는 :limit개까지만 올릴 수 있습니다.',
        'max_height_range' => '접는 높이는 :min~:max 사이의 숫자로 입력해 주세요.',
        'empty_locale_in' => '빈 번역 처리 값이 올바르지 않습니다.',
        'ids_required' => '변경할 항목을 골라 주세요.',
        'ids_exists' => '고른 항목 중 찾을 수 없는 항목이 있습니다.',
        'ids_max' => '한 번에 :max개까지만 변경할 수 있습니다.',
        'action_in' => '일괄 변경 동작이 올바르지 않습니다.',
        'placements_required' => '자리 지정 목록 형식이 올바르지 않습니다.',
    ],

    // 주소 열람 가능 여부 검증 메시지
    'availability' => [
        'paths_required' => '확인할 주소를 보내 주세요.',
        'paths_max' => '주소는 한 번에 :max개까지만 확인할 수 있습니다.',
    ],
];
