<?php

return [
    'cache_cleared_all' => 'SEO キャッシュがすべて削除されました。',
    'cache_cleared_layout' => ':layout レイアウトの SEO キャッシュ :count 件が削除されました。',
    'warmup_started' => 'SEO キャッシュ ウォーミングアップを開始します。',
    'warmup_started_layout' => ':layout レイアウトの SEO キャッシュ ウォーミングアップを開始します。',
    'warmup_dispatched' => 'SEO キャッシュ ウォーミングアップが開始されました。',
    'sitemap_regenerated' => 'Sitemap 再生成が完了しました。',
    'sitemap_regenerate_dispatched' => 'Sitemap 再生成を開始しました。完了まで時間がかかる場合があります。',
    'sitemap_regenerate_failed' => 'Sitemap 再生成に失敗しました。',
    'sitemap_regenerate_in_progress' => 'Sitemap はすでに生成中です。完了後に再度お試しください。',
    'sitemap_regenerate_locked' => '別の Sitemap 生成ジョブが待機中か、以前のジョブのロックが残っています。しばらく後に再度お試しいただくか、サーバーで `php artisan cache:clear` を実行してから再度お試しください。',
    'sitemap_disabled' => 'Sitemap 生成が無効化されています。',
    'sitemap_not_ready' => 'Sitemap を準備中です。しばらく後に再度お試しください。',
    'sitemap_generate_failed' => 'Sitemap 生成に失敗しました: :error',
    'stats_period' => '最近 :days 日間の SEO キャッシュ統計',
    'stats_overall' => '全体統計',
    'stats_metric' => '項目',
    'stats_value' => '値',
    'stats_total_entries' => '総キャッシュ項目',
    'stats_hits' => 'キャッシュ ヒット',
    'stats_misses' => 'キャッシュ ミス',
    'stats_hit_rate' => 'ヒット率',
    'stats_avg_response_time' => '平均応答時間',
    'stats_by_layout' => 'レイアウト別統計',
    'stats_layout_name' => 'レイアウト',
    'stats_total' => '合計',
    'stats_by_module' => 'モジュール別統計',
    'stats_module_identifier' => 'モジュール',
    // `seo:generate-sitemap` コマンド出力
    'console' => [
        'generate_sitemap' => [
            'already_running' => 'サイトマップをすでに生成中のため、今回の実行はスキップします。',
            'lock_unavailable' => 'サイトマップ生成のロックストア（キャッシュ）が使用できないため、実行しませんでした。',
            'invalid_mode' => '無効なモードです。許可: :allowed',
            'generated' => 'サイトマップを生成しました。(モード: :mode)',
            'dispatched' => 'サイトマップ生成をキューにディスパッチしました。(モード: :mode)',
        ],
    ],

    // 管理画面のブラウザタブタイトル接尾辞 — 画面タイトルの後ろに付く({site_name} はサイト名)
    'admin_title_suffix' => ' - {site_name} 管理画面',

    // エディターのボットプレビュー — 評価できなかった式の警告 (7.2.3)
    'preview' => [
        'expression_failed' => ':source の式 :expression を評価できなかったため、ボット画面ではこの値が空になります。',
        'expression_failed_unknown' => '式 :expression を評価できなかったため、ボット画面ではこの値が空になります。',
    ],
];
