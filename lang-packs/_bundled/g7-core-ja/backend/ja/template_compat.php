<?php

/**
 * サイトテンプレート互換性点検の文言 — コマンド `template:check-compat` と管理画面のテンプレート詳細が共用します。
 *
 * 項目(`items`)・確認が必要(`catalog`)は title(何が違うか)・symptom(画面で何が起きるか)・fix(直す場所)の3文です。
 */
return [
    'and_more' => ':first ほか:countか所',

    'levels' => [
        'error' => 'エラー',
        'warning' => '警告',
        'notice' => 'お知らせ',
        'review' => '確認が必要',
    ],

    'types' => [
        'user' => 'ユーザー',
        'admin' => '管理者',
    ],

    'messages' => [
        'checked' => '互換性の点検が完了しました。',
        'failed' => 'テンプレートを点検できませんでした: :error',
        'not_installed' => 'インストールされていないテンプレートです: :identifier',
    ],

    'items' => [
        'login_step_unhandled_both' => [
            'title' => 'ログイン画面が2段階認証・パスワード変更の手順に対応していません',
            'symptom' => '2段階認証を有効にした場合や、管理者がパスワードを設定した会員は、ログインボタンを押してもログインできません。画面にはログインできないという案内だけが表示されます。',
            'fix' => 'ログインアクションの成功分岐に :steps の処理を入れてください。標準テンプレートのログイン画面に同じ分岐があります。',
        ],
        'login_step_unhandled_two_factor' => [
            'title' => 'ログイン画面が2段階認証の手順に対応していません',
            'symptom' => '2段階認証を有効にしたサイトで会員がログインできません。画面にはログインできないという案内だけが表示されます。',
            'fix' => 'ログインアクションの成功分岐に :steps の処理を入れてください。標準テンプレートのログイン画面に同じ分岐があります。',
        ],
        'login_step_unhandled_password_change' => [
            'title' => 'ログイン画面がパスワード変更の手順に対応していません',
            'symptom' => '管理者がパスワードを設定した会員や、パスワードの期限が切れた会員がログインできません。画面にはログインできないという案内だけが表示されます。',
            'fix' => 'ログインアクションの成功分岐に :steps の処理を入れてください。標準テンプレートのログイン画面に同じ分岐があります。',
        ],
        'component_missing' => [
            'title' => ':component コンポーネントがこのテンプレートにありません',
            'symptom' => 'このコンポーネントを使う場所が、中の内容ごと空白になります。',
            'fix' => 'components.json とコンポーネントのソースに :component を追加し、テンプレートを再ビルドしてください。',
        ],
        'api_missing' => [
            'title' => '呼び出すサーバーアドレスがありません',
            'symptom' => ':layouts 画面でこのリクエストが404で失敗します。',
            'fix' => ':call を現在のアドレスに変更してください。移動したアドレスはアップグレード案内とAPI文書にあります。',
        ],
        'manifest_core_range' => [
            'title' => '現在のコアがこのテンプレートの要求範囲外です',
            'symptom' => 'コア :core はこのテンプレートが宣言した範囲(:range)に入らないため、テンプレートが自動的に無効になることがあります。',
            'fix' => 'このコアで画面が正常に動くことを確認してから、template.json の g7_version の範囲を直してください。',
        ],
        'manifest_declaration' => [
            'title' => 'テンプレートの宣言を確認してください',
            'symptom' => ':reason',
            'fix' => 'テンプレートの宣言またはビルド設定を直して再ビルドしてください。インストール・更新時に出る警告と同じ検査です。',
        ],
        'manifest_error_handling' => [
            'title' => '追加情報の入力要求に対応していません',
            'symptom' => '「既存会員にも入力を求める」を有効にした会員項目があります。その項目が空の会員が投稿や保存をすると、エラー文だけが表示され、入力画面へ進めません。',
            'fix' => 'template.json の errorHandling 403 に required_fields_pending の処理を入れ、追加情報の入力画面へ案内してください。',
        ],
        'manifest_color_scheme_default' => [
            'title' => 'ダークモードの宣言がないため .dark クラス方式とみなしています',
            'symptom' => 'エディターなど拡張の画面は <html> の .dark クラスに合わせて暗くなります。',
            'fix' => 'システム設定や別のクラスでダークにするテンプレートの場合は、template.json に features.color_scheme を宣言してください。.dark を使う場合はそのままで構いません。',
        ],
        'manifest_hard_dependencies' => [
            'title' => '拡張:count個を必須の依存として宣言しています',
            'symptom' => ':extensions のいずれかを無効にすると、サイト全体が503になります。',
            'fix' => 'なくてもよい拡張は template.json の dependencies から integrations へ移してください。',
        ],
        'slot_dropped' => [
            'title' => ':extensions が入る場所(:slot)がありません',
            'symptom' => ':symptom',
            'fix' => ':layout レイアウトに :slot の場所を置いてください。置く位置は文書の表と、標準テンプレートの同じ画面に従ってください。',
        ],
        'slot_dropped_layout' => [
            'title' => ':extensions が使う画面(:layout)がありません',
            'symptom' => 'この画面に入る拡張の表示と動作が抜けます。',
            'fix' => 'この画面を使うサイトなら、:layout レイアウトとルートを追加してください。使わない画面ならそのままで構いません。',
        ],
        'slot_dropped_shimmed' => [
            'title' => ':extensions の場所(:slot)をコアの互換処理で補っています',
            'symptom' => '今も画面に表示されています。画面を大きく変更すると、場所が見つからず消えることがあります。',
            'fix' => ':layout レイアウトに :slot の場所を直接置くと、互換処理なしで表示されます。',
        ],
        'slot_contract_missing' => [
            'title' => '拡張が使う場所 :slot がありません',
            'symptom' => '現在有効な拡張は使っていません。この場所を使う拡張を有効にすると: :symptom',
            'fix' => ':layout レイアウトに :slot の場所をあらかじめ置いてください。',
        ],
        'slot_props_missing' => [
            'title' => ':slot の場所に :prop を渡していません',
            'symptom' => ':symptom',
            'fix' => ':layouts の :slot 拡張ポイントに :prop 属性を渡してください。標準テンプレートの同じ画面に例があります。',
        ],
        'route_missing' => [
            'title' => ':screen の画面がありません',
            'symptom' => ':symptom',
            'fix' => 'routes.json に :paths のルートとそのレイアウトを追加してください。',
        ],
        'route_missing_self_served' => [
            'title' => ':screen の画面がないため、拡張の単独画面で開きます',
            'symptom' => ':symptom',
            'fix' => 'サイトのデザインで表示するには、routes.json に :paths のルートとそのレイアウトを追加してください。',
        ],
        'i18n_missing' => [
            'title' => '翻訳キー:count個がなく、文字がそのまま表示されます',
            'symptom' => ':places にキーの名前がそのまま表示されます。',
            'fix' => 'テンプレートの lang にキーを追加してください: :keys',
        ],
        'deprecation_handler' => [
            'title' => '存在しないハンドラー :handler を使っています',
            'symptom' => 'この名前のハンドラーは登録されていないため、押しても画面を開いてもその動作が実行されません。後に続く動作も止まります。',
            'fix' => ':replacement ハンドラーに変更してください。',
        ],
        'deprecation_component' => [
            'title' => ':component コンポーネントは提供していません',
            'symptom' => '本文の入力欄が書式エディターになりません。',
            'fix' => ':replacement コンポーネントまたは html_editor 拡張ポイントに変更してください。',
        ],
        'deprecation_responsive_prefix' => [
            'title' => '画面幅の接頭クラス(md: など)を使うレイアウトが:count個あります',
            'symptom' => 'このテンプレートは自分のCSSをビルドするため、今はそのまま表示されます。標準テンプレートのCSSを改めて取り込むと、そのクラスがなくなり配置が変わることがあります。',
            'fix' => '標準テンプレートのレイアウトを移すときは <responsive> と class-merge(7.2.1以上)で書いてください。変換ツール(scripts/layout-classmerge)は <responsive class> を class-merge に変えるもので、接頭クラスは変えません。',
        ],
        'override_unconstrained' => [
            'title' => ':extension の画面部品をバージョン範囲なしで置き換えています',
            'symptom' => 'その拡張が更新されてもテンプレートの古い部品が覆い続け、新しい機能が表示されないことがあります。',
            'fix' => '部品の先頭の version-constraint に、合わせた拡張のバージョン範囲を書いてください。',
        ],
        'component_lint_unregistered_handler' => [
            'title' => '登録されていないハンドラー :handler を呼び出しています',
            'symptom' => '押しても画面を開いてもその動作が実行されず、後に続く動作も止まります。',
            'fix' => 'テンプレートの src/handlers に登録するか、今あるハンドラーに変更してください。',
        ],
        'component_lint_hoist_prop_not_supported_by_template' => [
            'title' => ':component が :prop に対応していません',
            'symptom' => 'その属性で渡した内容が画面に表示されません(ウィンドウ下部のボタンなど)。',
            'fix' => 'このテンプレートの :component に :prop を実装し、components.json に書いてください。',
        ],
        'component_lint_component_type_mismatch' => [
            'title' => ':component の種類がコンポーネント一覧と異なります',
            'symptom' => 'レイアウトには :written、一覧には :declared と書かれているため、エディターで誤って扱われることがあります。',
            'fix' => 'レイアウトの type を :declared に合わせてください。',
        ],
        'component_lint_extension_component_not_installed' => [
            'title' => 'インストールされていない拡張コンポーネント :name を使っています',
            'symptom' => 'その場所が空白になります。',
            'fix' => ':extension 拡張をインストールするか、使わない場合はその場所をレイアウトから外してください。',
        ],
        'component_lint_class_merge_breakpoint_variant' => [
            'title' => 'class-merge に画面幅の接頭クラスを使っています',
            'symptom' => '画面幅を変えても、そのクラスが期待した幅で適用されません。',
            'fix' => '幅ごとに <responsive> の区間を分け、接頭なしのクラスを書いてください。',
        ],
    ],

    'slots' => [
        'unknown' => 'この場所に入る拡張の表示が画面に出ません。',
        'user' => [
            'mypage_order_payment_provider_slot' => '注文詳細に仮想口座の入金案内(口座・金額・期限)と領収書のリンクが表示されません。',
            'mypage_order_cash_receipt_slot' => '注文詳細に現金領収書のカードが表示されません。',
            'withdraw_warnings' => '退会の確認ウィンドウで「返金で受け取ったマイレージも消滅」の警告が抜けます。',
            'shop_checkout_cash_receipt_slot' => '注文書で現金領収書を申請できません。',
            'shop_checkout_extensions' => '決済が失敗または取り消されても案内ウィンドウが出ません。',
            'address_search_slot' => '住所の入力欄に住所検索ボタンがありません。',
            'html_content' => 'エディターで書いた本文の書式が抜けて表示されます。',
            'html_editor' => '本文の入力欄が書式エディターではなく基本の入力欄になります。',
            'attachment_uploader' => 'アップローダープラグインを有効にしても、添付欄が基本のアップローダーのままです。',
            'identity_provider_ui_provider' => '本人認証のウィンドウに認証ボタンがありません。',
            'home_hero' => 'サイトのホーム上部のバナーが表示されません。',
            'home_content_top' => '運営者がページ › 画面表示で「ホーム本文の上」に載せたページがホームに出ません。',
            'home_content_bottom' => '運営者がページ › 画面表示で「ホーム本文の下」に載せたページがホームに出ません。',
            'shop_hero' => 'ショップのメイン上部のバナーが表示されません。',
            'board_hero' => '掲示板一覧の上部のバナーが表示されません。',
            'product_hero' => '商品詳細の上部のバナーが表示されません。',
            'category_hero' => '商品分類の上部のバナーが表示されません。',
            'user_global_overlay' => 'Cookie同意バナーとお知らせポップアップが出ません。',
            'user_global_footer' => 'フッター下のショップ事業者情報(商号・事業者番号・通信販売業届出番号)が表示されません。',
            'board_post_row_badges' => '投稿一覧のタイトル横に拡張の表示が付きません。',
            'board_post_header_badges' => '投稿詳細のタイトル横に拡張の表示が付きません。',
            'board_comment_row_badges' => 'コメント投稿者の横に拡張の表示が付きません。',
            'board_post_form_top' => '投稿画面の上部に拡張の入力欄が出ません。',
            'board_post_form_bottom' => '投稿画面の下部に拡張の入力欄や同意文が出ません。',
            'auth_login_extensions' => 'ログイン画面にソーシャル・会社アカウントのログインボタンがありません。',
            'auth_register_extensions' => '登録画面にソーシャル登録ボタンがありません。',
            'mypage_reauth_methods' => 'パスワードのない会員が、情報変更の前に「ソーシャルアカウントで再確認」を利用できません。',
            'mypage_change_password_reauth' => 'パスワードのない会員が、最初のパスワード設定前の再確認ボタンを利用できません。',
            'member_field_input' => '拡張が追加した種類の会員項目に入力欄がありません。',
            'register_extension_fields' => '登録画面に拡張の入力欄が出ません。',
            'register_privacy_agreement' => '登録画面の個人情報同意の行の後に拡張の行が付きません。',
            'profile_bio_card' => '会員情報の変更画面に拡張のカードが付きません。',
            'profile_view_bio_card' => '会員情報画面に連携アカウント・個人情報・会社アカウント・本人認証のカードが表示されません。',
            'profile_security_card' => '会員情報画面に2段階認証の登録カードがないため、認証アプリの登録を必須にすると会員が登録できません。',
            'mypage_tab_content' => '会員情報画面にマイレージ・配送先のカードが表示されず、タブを切り替えると画面全体が覆われます。',
            'order_complete_payment_summary' => '注文完了画面に決済の領収書・入金案内が表示されません。',
            'header_currency_inject_anchor' => 'ヘッダーに通貨・配送国の選択が表示されません。',
        ],
        'admin' => [
            'admin_dashboard_quick_menu' => 'ダッシュボードのショートカットに拡張の項目が出ません。',
            'admin_dashboard_commerce' => '以前の方式で作られたショップ拡張のダッシュボード領域が表示されません。',
            'admin_dashboard_community' => '以前の方式で作られたコミュニティ拡張のダッシュボード領域が表示されません。',
            'admin_user_list_filters' => '会員一覧に拡張のフィルター(マイレージ・会社アカウントなど)が出ません。',
            'identity_provider_ui_provider' => '管理画面の本人認証ウィンドウに認証ボタンがありません。',
            'notification_definition_row_footer' => '通知設定の各行に拡張の設定(通知トークなど)が出ません。',
            'notification_template_form_sections' => '通知テンプレートの編集ウィンドウに拡張の入力欄が出ません。',
            'notification_template_form_footer_actions' => '通知テンプレートの編集ウィンドウ下部に拡張のボタンが出ません。',
            'html_editor' => '管理画面の本文入力欄が書式エディターではなく基本の入力欄になります。',
            'attachment_uploader' => 'アップローダープラグインを有効にしても、サイトロゴなどのアップロード欄が基本のアップローダーのままです。',
            'address_search_slot' => '会員編集画面の住所欄に住所検索ボタンがありません。',
            'admin_login_extensions' => '管理者ログイン画面に会社アカウントのログインボタンがありません。',
            'member_field_input' => '拡張が追加した種類の会員項目に入力欄がありません。',
            'member_field_type_options' => '環境設定 › 会員の項目追加ウィンドウで、拡張の種類のオプションを設定できません。',
            'dashboard_tabs' => 'ダッシュボード上部のタブに拡張のタブが出ません。',
            'dashboard_extension_tab_content' => 'ダッシュボードに掲示板・ショップなど拡張の領域が表示されません。',
            'header_currency_inject_anchor' => '管理画面のヘッダーに通貨の選択が表示されません。',
            'users_data_grid' => '会員一覧の表に拡張の列(ソーシャル・会社アカウントの連携)が出ません。',
            'column_selector' => '会員一覧の列の選択に拡張の列が出ません。',
            'user_detail_tabs' => '会員詳細に拡張のタブ(掲示板・ショップ・マーケティング同意など)が出ません。',
            'extension_tab_content' => '会員詳細で拡張のタブを押しても内容が空です。',
            'user_form_tabs' => '会員の登録・編集に拡張のタブが出ません。',
            'extension_form_content' => '会員の登録・編集で拡張のタブの内容が空です。',
            'notif_channel_content' => '環境設定の通知チャンネルのタブに拡張チャンネルの案内が出ません。',
            'notification_log_datagrid' => '通知の送信履歴に拡張の列(送信結果など)が出ません。',
        ],
    ],

    'slot_props' => [
        'html_editor' => [
            'mediaUpload' => '会員が投稿の本文に画像をアップロードできません。',
        ],
        'html_content' => [
            'ugcLinks' => '会員が書いた投稿のリンクに検索エンジン向けの表示(ugc・nofollow)が付かず、スパムリンクがそのまま評価されます。',
        ],
        'attachment_uploader' => [
            'uploader' => 'アップローダープラグインを有効にすると、その添付欄でファイルをアップロードできません。',
        ],
        'member_field_input' => [
            'field' => '拡張が追加した種類の会員項目がどの項目か分からず、入力欄が空になります。',
        ],
    ],

    'routes' => [
        'home' => ['name' => 'ホーム', 'symptom' => '本人認証ウィンドウなどからホームへ戻るリンクが404で開きます。'],
        'login' => ['name' => 'ログイン', 'symptom' => '登録のお礼・休眠案内メールのログインリンクが404で開きます。'],
        'password' => ['name' => 'パスワードの再設定・変更', 'symptom' => 'パスワード再設定メールとパスワード期限切れ案内のリンクが404で開きます。'],
        'profile' => ['name' => '会員情報', 'symptom' => '2段階認証の案内メールのリンクが404で開きます。'],
        'required_info' => ['name' => '追加情報の入力', 'symptom' => '追加情報の入力を求められた会員が進む画面がなく、404で開きます。'],
        'identity_verify' => ['name' => '本人確認', 'symptom' => '本人確認メールの「確認」リンクが404で開きます。'],
        'board' => ['name' => '掲示板', 'symptom' => 'コメント・返信の通知と検索結果の投稿リンクが404で開きます。'],
        'page' => ['name' => 'ページ', 'symptom' => '利用規約・プライバシーポリシーと検索結果のページリンクが404で開きます。'],
        'shop' => ['name' => '商品', 'symptom' => '検索結果とサイトマップの商品リンクが404で開きます。'],
        'label' => ['name' => 'ラベル別商品一覧', 'symptom' => '管理画面でコピーしたラベルのアドレスとサイトマップのラベルのアドレスが404で開きます。'],
        'exhibition' => ['name' => '企画展', 'symptom' => '企画展のリンクとサイトマップの企画展アドレスが404で開きます。'],
        'checkout' => ['name' => '注文書・注文完了', 'symptom' => '決済を終えた後や取り消した後に戻る画面が404で開きます。'],
        'order' => ['name' => '注文照会', 'symptom' => '注文・配送の通知の注文確認リンクが404で開きます。'],
        'claim' => ['name' => '取消・交換・返品', 'symptom' => '取消・交換・返品の通知の確認リンクが404で開きます。'],
        'inquiry' => ['name' => '商品の問い合わせ', 'symptom' => '商品の問い合わせ回答の通知のリンクが404で開きます。'],
        'mileage' => ['name' => 'マイレージ', 'symptom' => 'マイレージの付与・消滅の通知のリンクが404で開きます。'],
        'coupon' => ['name' => 'クーポン', 'symptom' => 'クーポンの発行・期限切れの通知のリンクが404で開きます。'],
        'review' => ['name' => 'マイレビュー', 'symptom' => 'レビュー作成の案内のリンクが404で開きます。'],
        'unsubscribe' => ['name' => '配信停止', 'symptom' => '広告メールの配信停止リンクがマーケティングプラグインの単独画面で開きます。配信停止はできますが、サイトのデザインとは異なります。'],
        'unsubscribe_unserved' => ['name' => '受信拒否', 'symptom' => '広告メールの受信拒否リンクが 404 で開くことがあります。画面アドレスを変更したサイトや「ユーザー画面 URL」を使うサイトでは、マーケティングプラグインの単独画面が代わりに開きません。別サイトの画面を使う場合は、そのサイトにこのアドレスがあるか確認してください。'],
    ],

    'catalog' => [
        'admin_link_props' => [
            'title' => 'リンクの無効化・条件維持の属性 (コア :since)',
            'symptom' => '押せないはずのリンクが押せたり、一覧からリンクで移動すると検索・フィルター条件が消えたりします。',
            'fix' => 'A コンポーネントが disabled と mergeQuery を受け取るか確認し、なければ標準の管理者テンプレートの A を参考に移してください。',
        ],
        'admin_badge_props' => [
            'title' => 'バッジの色・アイコンの属性 (コア :since)',
            'symptom' => '拡張が決めたバッジの色とアイコンが出ず、基本の形で表示されます。',
            'fix' => 'Badge コンポーネントが customColor と icon を受け取るか確認してください。',
        ],
        'admin_button_lock' => [
            'title' => 'ボタンの連続クリック防止 (コア :since)',
            'symptom' => '保存・実行ボタンを素早く2回押すと、リクエストが2回送られます。',
            'fix' => 'Button コンポーネントが lockRepeatClick を受け取るか確認してください。',
        ],
        'admin_list_links' => [
            'title' => '一覧・ページ番号のリンクアドレス (コア :since)',
            'symptom' => '一覧の項目とページ番号を新しいタブで開いたり、アドレスをコピーしたりできません。',
            'fix' => 'DataGrid・CardGrid・Pagination が pageHref を、SortableMenuList が itemHref を受け取るか確認してください。',
        ],
        'admin_modal_props' => [
            'title' => 'ウィンドウの下部ボタン・サイズの属性 (コア :since)',
            'symptom' => '拡張画面のウィンドウで下部のボタンが消えたり、幅が合わなかったりします。',
            'fix' => 'Modal コンポーネントが footer と size を受け取るか確認してください。',
        ],
        'admin_accessible_names' => [
            'title' => '入力欄のスクリーンリーダー用の名前 (コア :since)',
            'symptom' => 'スクリーンリーダーが入力欄・トグル・行の選択欄の名前を読めません。',
            'fix' => 'MultilingualInput・MultilingualTagInput・SearchableDropdown・TagInput・Toggle の ariaLabel と DataGrid の rowLabelField を確認してください。',
        ],
        'admin_selected_count' => [
            'title' => '選択リストの件数の文言 (コア :since)',
            'symptom' => '複数選択のリストに、拡張が決めた件数の文言ではなく基本の文言が出ます。',
            'fix' => 'SearchableDropdown が selectedCountLabel を受け取るか確認してください。',
        ],
        'role_guest_scope' => [
            'title' => '非会員ロールの権限範囲 (コア :since)',
            'symptom' => 'ロールの編集で、非会員ロールの権限に範囲を選んで保存すると保存されません。',
            'fix' => 'ロールの編集画面で、非会員ロールの場合は範囲の選択を隠してください。',
        ],
        'schedule_extension_delete' => [
            'title' => '拡張が登録したスケジュールの削除 (コア :since)',
            'symptom' => 'スケジュール一覧で、拡張が登録したスケジュールの削除ボタンを押すと「削除できない」エラーが出ます。',
            'fix' => 'スケジュール一覧で、拡張が登録した項目には削除ボタンを隠してください。',
        ],
        'identity_policy_provider' => [
            'title' => '本人認証ポリシーの手段の選択 (コア :since)',
            'symptom' => 'ポリシーのウィンドウで目的に対応していない手段を選ぶと、案内なしに保存されません。',
            'fix' => 'ポリシーのウィンドウで目的に合う手段だけを表示し、手段の欄の下にエラー文を表示してください。',
        ],
        'order_payment_methods' => [
            'title' => '顧客が選べない決済手段 (コア :since)',
            'symptom' => '積立金のように顧客が選べない手段を有効にしておくと、注文書でその手段を選んだ注文が失敗します。',
            'fix' => '注文書の決済手段の一覧に、顧客が選べる手段だけを表示してください。',
        ],
        'board_menu_members' => [
            'title' => '会員専用掲示板のメニュー (コア :since)',
            'symptom' => 'ログインした会員にも会員専用の掲示板がメニューに出ません。',
            'fix' => '掲示板メニューのデータソースにログイン情報を一緒に送ってください(auth_mode="optional")。',
        ],
        'engine_behavior_71' => [
            'title' => '画面の動作ルールの変更 (コア :since)',
            'symptom' => '画面を移るときに残っていた値が空になったり、リンクを Ctrl で押したときの動作などが変わったりすることがあります。',
            'fix' => 'アップグレード案内の「テンプレートエンジンの動作変更」の表を、直接直した画面と照らし合わせてください。',
        ],
        'public_settings_api' => [
            'title' => '公開設定APIが返す値 (コア :since)',
            'symptom' => '標準テンプレートが読んでいなかったショップ設定の値を画面で読んでいた場合、空の値になります。',
            'fix' => 'ショップ設定APIから読む値が今も届くか確認してください。',
        ],
        'member_fields_screen' => [
            'title' => '運営者が追加した会員項目 (コア :since)',
            'symptom' => '環境設定 › 会員で追加した項目と拡張が宣言した項目が、登録・情報変更の画面に出ません。既存の項目はそのまま保存されます。',
            'fix' => '会員項目をサーバーが渡した一覧のとおりに表示するよう登録・情報変更の画面を移し、保存時に fields_version を一緒に送ってください。',
        ],
        'required_fields_denied' => [
            'title' => '追加情報の入力が必要な会員への拒否案内 (コア :since)',
            'symptom' => '必須の会員項目が空の会員 (ソーシャル・会社アカウントで初めて来た会員を含む) が投稿などをすると、拒否の案内だけが表示され、追加情報入力画面に移動しません。',
            'fix' => 'template.json の errorHandling 403 に required_fields_pending の処理を追加し、追加情報入力画面 (/mypage/required-info) があるか確認してください。',
        ],
        'pending_required_fields' => [
            'title' => 'ログイン後の追加情報入力への案内 (コア :since)',
            'symptom' => '必須項目が空の会員がログインしても、追加情報の入力画面へ進みません。',
            'fix' => 'ログイン応答の pending_required_fields を見て、追加情報の入力画面へ移動させてください。',
        ],
        'error_layouts_default' => [
            'title' => 'その他のエラー画面 (コア :since)',
            'symptom' => 'リクエスト過多(429)などのエラーで、サイトのデザインではない基本のエラー画面が出ます。',
            'fix' => 'template.json の error_config.layouts に default のエラー画面を追加してください。',
        ],
        'img_thumb_lazy' => [
            'title' => '一覧画像のサムネイル・遅延読み込み (コア :since)',
            'symptom' => '一覧の画像が原寸で一度に読み込まれ、最初の画面が遅くなります。',
            'fix' => '標準テンプレートの Img(thumbPreset · loading) を参考に移してください。',
        ],
        'product_code_route' => [
            'title' => '商品詳細アドレスの商品コード (コア :since)',
            'symptom' => '商品詳細のルートが :id になっていると、最近見た商品が空になることがあります。',
            'fix' => '商品詳細のルートのパラメーターを :product_code に合わせてください。',
        ],
        'social_signup_modals' => [
            'title' => 'ソーシャル・会社アカウントの登録ウィンドウ (コア :since)',
            'symptom' => 'ソーシャル・会社アカウントで初めて来た会員の登録ウィンドウに、運営者が追加した項目が出ません。',
            'fix' => '標準テンプレートの extensions/sirsoft-social_login · extensions/sirsoft-sso の部品を参考に移してください。',
        ],
        'editor_page_blocks' => [
            'title' => 'レイアウトエディターのページブロック設定 (コア :since)',
            'symptom' => 'レイアウトエディターで紹介ページのブロックの属性を変更できません。サイトの画面には影響しません。',
            'fix' => '標準テンプレートの editor-spec からページブロックの仕様を移してください。',
        ],
        'bundle_identifier' => [
            'title' => 'バンドル内のテンプレート識別子 (コア :since)',
            'symptom' => 'テンプレートをコピーしたときにソースの識別子を変えないと、テンプレートのハンドラーが登録されず、ログイン後の移動やカートなどの動作が途中で止まります。',
            'fix' => 'src/index.ts の TEMPLATE_IDENTIFIER と vite 設定のグローバル名をこのテンプレートの識別子に変え、再ビルドしてください。',
        ],
    ],

    'docs' => [
        'template-basics' => 'テンプレートの基礎',
        'user-template-contract' => 'ユーザーテンプレートの契約',
        'admin-template-contract' => '管理者テンプレートの契約',
        'layout-extensions' => 'レイアウト拡張ポイント',
        'components' => 'コンポーネント開発規則',
        'layout-json' => 'レイアウトの作成',
        'data-binding-i18n' => '多言語',
        'actions-handlers' => 'アクションハンドラー',
        'editors' => 'エディターコンポーネント',
        'responsive-layout' => 'レスポンシブレイアウト',
        '7_2_x-patches' => '7.2.x パッチ版アップグレード案内',
        '7_1_x-to-7_2_0' => '7.1.x → 7.2.0 アップグレード案内',
        '7_0_x-to-7_1_0' => '7.0.x → 7.1.0 アップグレード案内',
        'thumbnails' => 'サムネイル',
    ],

    'console' => [
        'header' => ':identifier (:type · v:version · コア下限 :base) — コア :core 基準',
        'base_unknown' => '不明',
        'clean' => '問題は見つかりませんでした。',
        'clean_detail' => '有効な拡張:extensions個が入る場所・使うコンポーネント・呼び出すアドレスを、すべてこのテンプレートで確認しました。',
        'base_unknown_notice' => 'このテンプレートのコア下限が分からないため(g7_version: ":constraint")、確認が必要な項目をすべて表示します。',
        'headers' => [
            'item' => '項目',
            'location' => '位置',
            'symptom' => '症状',
            'fix' => '直す場所',
        ],
        'docs_hint' => '詳しい文書: :doc',
        'none_active' => '有効なテンプレートがありません。',
        'list_hint' => 'インストール済みテンプレートの一覧: php artisan template:list',
        'failed' => ':identifier テンプレートを点検できませんでした: :error',
        'update_hint' => '標準テンプレートをコピーして作ったテンプレートを使っている場合は、php artisan template:check-compat で抜けている場所がないか確認してください。',
    ],
];
