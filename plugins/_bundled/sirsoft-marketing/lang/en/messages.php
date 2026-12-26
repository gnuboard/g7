<?php

return [
    'channels_saved' => 'Channels saved successfully.',
    'channel_key_duplicate' => 'Duplicate channel key found.',
    'channel_system_protected' => 'The is_system flag of a system channel cannot be changed.',
    'channel_system_cannot_delete' => 'System channel (:key) cannot be deleted.',
    'channel_has_consents' => 'Channel (:key) has :count consented member and cannot be deleted.|Channel (:key) has :count consented members and cannot be deleted.',
    'channel_key_invalid' => 'The :attribute may only contain lowercase letters, numbers, and underscores (_).',
    'unsubscribe_invalid' => 'This link is invalid or has expired.',
    'unsubscribe_done' => 'You have been unsubscribed.',
    'unsubscribe_already' => 'You are already unsubscribed.',
    // 활성 템플릿에 수신 거부 화면이 없을 때 쓰는 단독 화면
    'unsubscribe_page' => [
        'title' => 'Unsubscribe from marketing emails',
        'confirm_body' => 'We will stop sending marketing emails to this address. Other consents, such as text messages, stay as they are.',
        'address' => 'Email address',
        'target' => 'Unsubscribing from',
        'target_email' => 'Marketing emails',
        'submit' => 'Unsubscribe',
        'to_site' => 'Back to the site',
        'resubscribe' => 'To receive them again, sign in and turn on marketing consent in My Page.',
        'done_title' => 'You have been unsubscribed.',
        'done_body' => 'As of :time, we no longer send marketing emails to this address.',
        'already_title' => 'This address is already unsubscribed.',
        'already_body' => 'There is nothing more to do. We do not send marketing emails to this address.',
        'invalid_title' => 'This link is invalid or has expired.',
        'invalid_body' => 'Please use the unsubscribe link in the email again. If the problem continues, contact the site.',
    ],
    'unsubscribe_attributes' => [
        'u' => 'member identifier',
        'c' => 'channel',
        'sig' => 'signature',
    ],
    'attributes' => [
        'channel_key' => 'channel ":key" key',
        'channel_label' => 'channel ":key" name',
        'channel_page_slug' => 'channel ":key" terms page slug',
    ],
];
