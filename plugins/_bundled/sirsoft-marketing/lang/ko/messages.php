<?php

return [
    'channels_saved' => '채널이 저장되었습니다.',
    'channel_key_duplicate' => '채널 키가 중복되었습니다.',
    'channel_system_protected' => '시스템 채널의 is_system 값은 변경할 수 없습니다.',
    'channel_system_cannot_delete' => '시스템 채널(:key)은 삭제할 수 없습니다.',
    'channel_has_consents' => '채널(:key)에 동의한 회원이 :count명 있어 삭제할 수 없습니다.',
    'channel_key_invalid' => ':attribute에는 영문 소문자, 숫자, 밑줄(_)만 쓸 수 있습니다.',
    'unsubscribe_invalid' => '유효하지 않거나 만료된 링크입니다.',
    'unsubscribe_done' => '수신거부되었습니다.',
    'unsubscribe_already' => '이미 수신거부된 상태입니다.',
    'unsubscribe_attributes' => [
        'u' => '회원 식별자',
        'c' => '수신 채널',
        'sig' => '서명',
    ],
    'attributes' => [
        'channel_key' => '채널 「:key」 키',
        'channel_label' => '채널 「:key」 항목명',
        'channel_page_slug' => '채널 「:key」 약관 페이지 slug',
    ],
];
