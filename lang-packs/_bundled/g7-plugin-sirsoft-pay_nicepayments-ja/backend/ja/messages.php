<?php

return [
    'errors' => [
        'tid_required' => 'TIDを入力してください。',
        'order_not_found' => '注文が見つかりません。',
        'invalid_request' => '無効なリクエストです。',
        // 이커머스가 고객 안내 사유(쿠폰 사용 불가·할인 한도 소진)로 재결제를 막았을 때 — 이커머스의 안내 문구를 그대로 싣는다
        'retry_blocked' => ':message',
        'invalid_amount' => 'リクエスト金額が有効ではありません。',
        'vbank_completed_requires_bank_info' => '仮想口座入金完了の場合は返金口座情報が必要です。管理者APIを通じて返金を進めてください。',
        'invalid_refund_amount' => '返金金額が有効ではありません。(リクエスト::amount)',
        'vbank_refund_order_not_found' => '返金する注文が見つかりません。',
        'vbank_refund_invalid_payment' => '返金可能なNICEペイメンツ仮想口座入金完了決済ではありません。',
        'vbank_refund_amount_mismatch' => '要求された返金金額がDBのキャンセル可能金額と一致していません。',
        'vbank_refund_already_processing' => '既に仮想口座返金処理が進行中です。',
        'escrow_delivery_rejected' => 'NICEペイメンツがエスクロー配送登録を拒否しました。',
        'cancel_rejected' => 'NICEペイメンツが決済キャンセルを拒否しました。',
        'escrow_delivery_failed' => 'エラーが発生したため、エスクロー配送登録を完了できませんでした。しばらくしてからもう一度お試しください。失敗が続く場合はサーバーログを確認してください。',
    ],
    'refund' => [
        'missing_tid' => '取引ID(TID)がないため返金を進めることができません。',
        'default_reason' => '購入者返金リクエスト',
        'pg_failed' => '決済代行会社との通信中にエラーが発生しました。しばらくしてからもう一度お試しください。',
    ],
    'defaults' => [
        'vbank_refund_msg' => '仮想口座返金',
    ],
    'vbank_close_reason' => '入金前の注文キャンセル',
    'fields' => [
        'tid' => '取引ID(TID)',
        'moid' => '注文番号',
        'cancel_amt' => 'キャンセル金額',
        'cancel_msg' => 'キャンセル事由',
        'refund_acct_no' => '返金口座番号',
        'refund_bank_cd' => '返金銀行コード',
        'refund_acct_nm' => '返金口座名義人',
    ],
    'claim' => [
        'invalid_callback' => 'クレーム決済承認に必要なコールバックパラメーターがありません。',
        'window_failed' => '決済画面認証が完了していません。',
        'mid_mismatch' => 'コールバックの店舗ID(MID)が設定と一致しません。',
        'signature_mismatch' => 'コールバック署名検証に失敗しました。',
        'deposit_not_supported' => 'クレーム追加決済は入金待機方式(仮想口座)をサポートしていません。',
        'invalid_refund_amount' => '返金金額が正しくありません。',
        'amount_mismatch' => '決済金額が請求額と一致しないか請求額を確認できないため、決済を確定しませんでした(承認済みの金額は取り消されます)。申請書から決済をやり直してください。',
        'order_id_mismatch' => '承認応答の注文番号が承認対象のクレーム決済番号と一致しません。',
        'compensation_cancel_reason' => 'クレーム決済承認拒否に伴う自動キャンセル',
    ],
    'settings' => [
        'redirect_url_format' => '決済後の移動先アドレスは {shopBase}、/ または http(s):// で始まり、空白を含めることはできません。他サイトへ送る //アドレス と javascript: は使用できません。',
    ],
    // 決済画面・決済代行会社連携 API のエラー応答メッセージ
    'responses' => [
        'amount_mismatch' => '決済金額が注文金額と一致しません。',
        'currency_not_chargeable' => '決済通貨で請求額を計算できません。',
        'escrow_payment_not_found' => '指定した取引番号のエスクロー決済が見つかりません。',
        'order_not_found' => '注文が見つかりません。',
        'ownership_verification_failed' => '注文の所有者確認に失敗しました。',
        'too_many_requests' => 'リクエストが多すぎます。しばらくしてから再度お試しください。',
    ],
    'settings_validation' => [
        'live_mid_required' => '本番モードでは本番の加盟店ID(MID)を入力してください。',
    ],
];
