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
