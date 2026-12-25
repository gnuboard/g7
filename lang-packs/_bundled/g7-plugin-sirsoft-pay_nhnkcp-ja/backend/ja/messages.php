<?php

return [
    'refund' => [
        'missing_tid' => '取引番号(tno)がないため返金を進めることができません。',
        'default_reason' => '購入者返金リクエスト',
        'pg_failed' => '決済代行会社との通信中にエラーが発生しました。しばらくしてからもう一度お試しください。',
        'in_progress' => 'NHN KCP 返金はすでに処理中です。',
        'escrow_partial_not_supported' => 'エスクロー決済は部分取消ができません。全額取消のみ可能です。',
        'vbank_requires_bank_transfer' => '入金済みの仮想口座決済は NHN KCP で自動返金できません。返金方法を口座返金に変更し、お客様の口座へ直接送金してください。',
    ],
    'escrow' => [
        'invoice_required' => '送り状番号を入力してください。',
        'courier_required' => '配送業者を選択してください。',
    ],
    'errors' => [
        'payment_failed' => '決済処理に失敗しました。しばらく後にもう一度お試しください。',
        'vbank_issuance_incomplete' => '仮想口座の発行情報がないため、発行を確認できませんでした。もう一度お支払いを行ってください。',
        'wsdl_missing' => 'KCP WSDL ファイルがありません: :file',
        'approval_key_error' => 'KCP 承認キーエラー [:code]: :message',
        'soap_error' => 'KCP SOAP 連携エラー: :message',
        'mobile_payment_unavailable' => '現在モバイル決済をご利用いただけません。別の決済手段を選択するか、ショップにお問い合わせください。',
        'cli_binary_missing' => 'KCP CLIバイナリ不足: :path',
        'cli_binary_not_executable' => 'KCP CLIバイナリ実行権限不足 — 管理者の対応が必要です (sudo chmod 755 :path)',
        'escrow_delivery_rejected' => 'NHN KCPがエスクロー配送登録を拒否しました。',
        'cancel_rejected' => 'NHN KCPが決済キャンセルを拒否しました。',
        'escrow_delivery_failed' => 'エラーが発生したため、エスクロー配送登録を完了できませんでした。しばらくしてからもう一度お試しください。失敗が続く場合はサーバーログを確認してください。',
        'rest' => [
            'request_invalid' => 'KCP に送信するリクエスト値が正しくないため、リクエストを送信しませんでした。注文·キャンセル情報を確認してください。',
            'tran_cd_missing' => '決済画面応答にリクエストコードがないため、承認を送信しませんでした。決済をやり直してください。',
            'unsupported_method' => 'この決済方法は KCP REST API で承認できません。',
            'partial_amount_invalid' => '部分返金金額が返金可能金額または税込·税抜区分と一致しないため、リクエストを送信しませんでした。',
            'trade_registration_unexpected' => 'KCP 取引登録応答の承認キーまたは決済画面アドレスが正しくないため、モバイル決済画面を開きませんでした。',
            'credentials_unusable' => 'KCP サービス認証書·秘密鍵を使用できません: :reasons。プラグイン設定の「KCP 連携方式」で認証資料を確認してください。',
            'result_unknown' => 'KCP の処理結果を確認できませんでした。再試行する前に KCP ショップ管理画面で注文番号から結果を確認してください。',
        ],
    ],
    'claim' => [
        'invalid_callback' => 'クレーム決済承認に必要なコールバックパラメーターがありません。',
        'window_failed' => '決済ウィンドウ認証が完了していません。',
        'currency_not_supported' => 'NHN KCP クレーム決済はKRW決済のみサポートしています。',
        'deposit_not_supported' => 'クレーム追加決済は入金待機方式(仮想口座)をサポートしていません。',
        'compensation_cancel_reason' => 'クレーム決済承認拒否に伴う自動キャンセル',
        'amount_mismatch' => '決済金額が請求額と一致しないか請求額を確認できないため、決済を確定しませんでした(承認済みの金額は取り消されます)。申請書から決済をやり直してください。',
    ],
    'health' => [
        'checked' => 'システム点検が完了しました。',
        'source' => [
            'public_outbound' => '公開送信IP',
            'server_variable' => 'サーバーIP候補',
            'unavailable' => '確認が必要',
        ],
        'exec' => [
            'label' => 'PHP exec() 関数',
            'ok' => 'CLI 呼び出し可能',
            'disabled' => 'php.ini の disable_functions で exec がブロックされています。',
            'disabled_remediation' => 'php.ini の disable_functions の一覧から \'exec\' を削除し、PHP-FPM(または Apache)を再起動してください。
例: sudo sed -i \'s/disable_functions = .*exec.*/disable_functions =/\' /etc/php/8.x/fpm/php.ini && sudo systemctl restart php8.x-fpm',
        ],
        'bin_dir' => [
            'label' => 'CLI バイナリディレクトリ',
            'ok' => 'ディレクトリあり',
            'missing' => 'bin ディレクトリがありません: :path',
            'missing_remediation' => 'プラグインを再インストールするか、KCP が提供する CLI バイナリを bin/ にコピーしてください。',
        ],
        'cli' => [
            'label' => 'CLI バイナリ (:arch) — :filename',
            'missing' => 'ファイルがありません: :path',
            'missing_remediation' => '現在の OS(:arch)に対応する KCP CLI バイナリを bin/ にコピーしてください。(テスト環境はプラグインに同梱)',
            'windows' => 'Windows バイナリ — 実行権限チェックを省略',
            'executable' => '実行権限 OK (:mode)',
            'fixed' => '実行権限を自動復旧しました: :before → 0755',
            'not_executable' => '実行権限なし (:before) — 自動復旧に失敗',
            'not_executable_no_permission' => '実行権限なし (:before) — プラグイン設定を変更する権限がないため、自動復旧を行いませんでした',
            'not_executable_remediation' => 'このファイルに実行権限を付与してください:
  chmod 755 :path
ファイルの所有者でない場合は先頭に sudo を付けてください。',
        ],
        'pub_key' => [
            'label' => 'KCP 公開鍵 (pub.key)',
            'ok' => 'ファイルあり',
            'missing' => 'pub.key ファイルがありません: :path',
            'missing_remediation' => 'KCP から提供された pub.key ファイルを bin/ にコピーしてください。(テスト環境はプラグインに同梱)',
        ],
        'soap' => [
            'label' => 'PHP SOAP 拡張',
            'ok' => 'SoapClient 使用可能',
            'missing' => 'モバイル決済 (SmartPhone Pay) が動作しません。',
            'missing_remediation' => 'PHP SOAP 拡張をインストールし、PHP-FPM を再起動してください:
Ubuntu/Debian: sudo apt install php8.x-soap && sudo systemctl restart php8.x-fpm
RHEL/CentOS:   sudo yum install php-soap && sudo systemctl restart php-fpm
確認: php -m | grep soap',
        ],
        'wsdl' => [
            'label' => 'WSDL ファイル',
            'ok' => 'テスト/ライブ WSDL がすべてあり',
            'missing' => '不足: :files',
            'missing_remediation' => 'KCP から提供された WSDL ファイルを bin/ にコピーしてください。(テスト/ライブ用に各1つ)',
        ],
        'curl' => [
            'label' => 'PHP cURL 拡張 (TLS 1.2)',
            'ok' => 'cURL と TLS 1.2 が利用可能',
            'missing' => 'KCP REST API と通信できません。',
            'missing_remediation' => 'PHP cURL 拡張をインストールして PHP-FPM を再起動してください:
Ubuntu/Debian: sudo apt install php8.x-curl && sudo systemctl restart php8.x-fpm
確認: php -m | grep curl',
        ],
        'openssl' => [
            'label' => 'PHP OpenSSL 拡張',
            'ok' => 'OpenSSL が利用可能',
            'missing' => 'サービス証明書を読むか、取消リクエストに署名できません。',
            'missing_remediation' => 'PHP OpenSSL 拡張を有効にして PHP-FPM を再起動してください。(php.ini の extension=openssl)',
        ],
        'rest_credentials' => [
            'label' => 'サービス証明書·秘密鍵 (REST)',
            'ok' => '利用可能 — :valid_to まで (:days日残っています)',
            'invalid' => '決済·取消を送信できません: :reasons',
            'invalid_remediation' => '以下の「KCP 連携方式」エリアに現在のモード(テスト/ライブ)のサービス証明書·秘密鍵·パスワードを入力して保存してください。本運用用は KCP パートナー管理者 → 技術管理センター → 認証センター → KCP-PG API から発行します。',
            'expiring' => ':valid_to に有効期限が切れます (:days日残っています)。',
            'expiring_remediation' => 'KCP パートナー管理者からサービス証明書を再発行してもらい変更してください。有効期限が切れると決済·取消が停止します。',
            'public_test_label' => 'KCP公開テストの認証書を使用中です',
            'ok_public_test' => ':label — :valid_to までの (:days日残り)。テストモードはプラグインに含まれている KCP 公開テスト認証書·秘密鍵を使用します。ライブに変更する前に、店舗認証書·秘密鍵を登録してください。',
        ],
        'legacy' => [
            'label' => 'KCP 連携方式 — 従来の方式',
            'deprecated' => 'サーバーで実行ファイル(pp_cli)と SOAP で通信する従来の方式は 2.0.0 で削除されます。',
            'deprecated_remediation' => 'KCP からサービス証明書·秘密鍵を発行してもらい、以下の「KCP 連携方式」エリアから REST API に変更してください。REST はサーバーに実行ファイルは不要です。',
        ],
    ],
    'settings' => [
        'redirect_url_format' => '決済後の移動先アドレスは {shopBase}、/ または http(s):// で始まり、空白を含めることはできません。他サイトへ送る //アドレス と javascript: は使用できません。',
        'rest_credentials_invalid' => 'REST API に切り替えるには、現在のモードのサービス証明書と秘密鍵が必要です: :reasons',
        'credential_errors' => [
            'cert_missing' => 'サービス証明書がありません',
            'cert_invalid' => 'サービス証明書の形式が正しくありません',
            'cert_expired' => 'サービス証明書の有効期限が切れています',
            'cert_not_yet_valid' => 'サービス証明書の使用開始日がまだ到達していません',
            'key_missing' => '秘密鍵がありません',
            'key_invalid' => '秘密鍵を開くことができません(パスワードを確認してください)',
            'key_not_rsa' => '秘密鍵が RSA キーではありません',
            'key_mismatch' => '秘密鍵がサービス証明書と一致していません',
        ],
    ],
    'kcp_frame' => [
        'sdk' => '決済ウィンドウ SDK の URL',
    ],
    'vbank_close_reason' => '入金前の注文キャンセル',
    // 決済画面・決済代行会社連携 API のエラー応答メッセージ
    'responses' => [
        'amount_mismatch' => '決済金額が注文金額と一致しません。',
        'claim_amount_mismatch' => '決済金額が請求決済の金額と一致しません。',
        'personal_payment_not_found' => '個人決済が見つかりません。',
        'personal_payment_not_payable' => '決済待ちの個人決済ではないため、決済を進められません。',
        'claim_approval_forbidden' => 'この請求決済の NHN KCP 承認キーはリクエストできません。',
        'order_approval_forbidden' => 'この注文の NHN KCP 承認キーはリクエストできません。',
        'approval_key_failed' => 'NHN KCP の決済を準備できませんでした。:reason',
        'claim_deposit_not_supported' => 'クレーム追加決済は入金待ち方式(仮想口座)に対応していません。',
        'claim_payment_not_found' => '請求決済が見つかりません。',
        'claim_payment_not_payable' => 'この請求決済は決済できません。',
        'currency_not_chargeable' => '決済通貨で請求額を計算できません。',
        'guest_verification_failed' => '非会員注文の確認に失敗しました。',
        'krw_only' => 'NHN KCP はウォン建ての決済のみ対応しています。',
        'order_not_found' => '注文が見つかりません。',
        'order_not_retryable' => 'この注文は再決済できません。',
        // 이커머스가 고객 안내 사유(쿠폰 사용 불가·할인 한도 소진)로 재결제를 막았을 때 — 이커머스의 안내 문구를 그대로 싣는다
        'retry_blocked' => ':message',
        'ownership_verification_failed' => '注文の所有者確認に失敗しました。',
        'too_many_requests' => 'リクエストが多すぎます。しばらくしてから再度お試しください。',
        'vbank_session_failed' => '仮想口座決済を準備できませんでした。しばらくしてから再度お試しください。',
    ],
    'settings_validation' => [
        'live_site_cd_required' => '本番モードでは本番のサイトコードを入力してください。',
    ],
];
