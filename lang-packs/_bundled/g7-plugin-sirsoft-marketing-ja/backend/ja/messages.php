<?php

return [
    'unsubscribe_invalid' => '無効または期限切れのリンクです。',
    'unsubscribe_done' => '受信拒否しました。',
    'unsubscribe_already' => 'すでに受信拒否されています。',
    // 활성 템플릿에 수신 거부 화면이 없을 때 쓰는 단독 화면
    'unsubscribe_page' => [
        'title' => '広告メールの受信拒否',
        'confirm_body' => 'このアドレスへの広告メールの送信を停止します。SMSなど他の受信同意はそのままです。',
        'address' => '宛先アドレス',
        'target' => '停止するもの',
        'target_email' => 'メール広告の受信',
        'submit' => '受信拒否',
        'to_site' => 'サイトに戻る',
        'resubscribe' => '再び受け取るには、ログイン後にマイページで広告受信の同意をオンにしてください。',
        'done_title' => '受信拒否が完了しました。',
        'done_body' => ':time から、このアドレスに広告メールを送信しません。',
        'already_title' => 'すでに受信拒否されているアドレスです。',
        'already_body' => 'これ以上の操作は不要です。このアドレスに広告メールは送信されません。',
        'invalid_title' => 'リンクが正しくないか、期限切れです。',
        'invalid_body' => '受信したメールの受信拒否リンクをもう一度押してください。解決しない場合はサイトのカスタマーセンターにご連絡ください。',
    ],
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
