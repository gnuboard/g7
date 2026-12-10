<?php

return [
    'unsubscribe_invalid' => '無効または期限切れのリンクです。',
    'unsubscribe_done' => '受信拒否しました。',
    'unsubscribe_already' => 'すでに受信拒否されています。',
    'unsubscribe_attributes' => [
        'u' => '会員識別子',
        'c' => '受信チャンネル',
        'sig' => '署名',
    ],
    'channels_saved' => 'チャネルが保存されました。',
    'channel_key_duplicate' => 'チャネルキーが重複しています。',
    'channel_system_protected' => 'システムチャネルのis_system値は変更できません。',
    'channel_system_cannot_delete' => 'システムチャネル(:key)は削除できません。',
    'channel_has_consents' => 'チャネル(:key)に同意した会員が:count名いるため削除できません。',
    'channel_key_invalid' => ':attributeには英小文字、数字、アンダースコア(_)のみ使用できます。',
    'attributes' => [
        'channel_key' => 'チャネル「:key」のキー',
        'channel_label' => 'チャネル「:key」の項目名',
        'channel_page_slug' => 'チャネル「:key」の約款ページslug',
    ],
];
