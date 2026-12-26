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
    // 활성 템플릿에 수신 거부 화면이 없을 때 쓰는 단독 화면
    'unsubscribe_page' => [
        'title' => '광고 메일 수신 거부',
        'confirm_body' => '이 주소로 보내는 광고 메일을 더 받지 않도록 합니다. 문자 등 다른 수신 동의는 그대로입니다.',
        'address' => '받는 주소',
        'target' => '끊는 것',
        'target_email' => '이메일 광고 수신',
        'submit' => '수신 거부',
        'to_site' => '사이트로 돌아가기',
        'resubscribe' => '다시 받으려면 로그인한 뒤 마이페이지에서 광고 수신 동의를 켜세요.',
        'done_title' => '수신 거부를 마쳤습니다.',
        'done_body' => ':time 부터 이 주소로 광고 메일을 보내지 않습니다.',
        'already_title' => '이미 수신 거부된 주소입니다.',
        'already_body' => '더 할 일은 없습니다. 이 주소로 광고 메일을 보내지 않습니다.',
        'invalid_title' => '링크가 올바르지 않거나 만료되었습니다.',
        'invalid_body' => '받은 메일의 수신 거부 링크를 다시 눌러 주세요. 계속되면 사이트 고객센터에 알려 주세요.',
    ],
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
