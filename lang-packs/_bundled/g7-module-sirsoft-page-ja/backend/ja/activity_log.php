<?php

return [
    // アクションラベル (最後のセグメント基準)
    'action' => [
        'create' => '作成',
        'delete' => '削除',
        'publish' => '公開',
        'reorder' => '並べ替え',
        'restore' => '復元',
        'unpublish' => '公開キャンセル',
        'update' => '編集',
        'upload' => 'アップロード',
    ],

    'description' => [
        'page_index' => 'ページ一覧の閲覧',
        'page_show' => 'ページの詳細閲覧 (:title)',
        'page_create' => 'ページの作成 (:title)',
        'page_update' => 'ページの編集 (:title)',
        'page_delete' => 'ページの削除 (:title)',
        'page_publish' => 'ページの公開 (:title)',
        'page_unpublish' => 'ページの公開キャンセル (:title)',
        'page_restore' => 'ページの復元 (:title)',
        'page_attachment_upload' => 'ページ添付ファイルのアップロード (ページ: :title)',
        'page_attachment_delete' => 'ページ添付ファイルの削除 (ページ: :title)',
        'page_attachment_reorder' => 'ページ添付ファイルの並べ替え (ページ: :title)',
        'page_placement_create' => 'ページを画面に掲載 (:title、位置: :position)',
        'page_placement_update' => '画面表示設定の編集 (:title、位置: :position)',
        'page_placement_delete' => 'ページを画面から外す (:title、位置: :position)',
        'page_placement_reorder' => '画面表示の並べ替え (位置: :position)',
    ],
    'fields' => [
        'title' => 'タイトル',
        'content' => '内容',
        'slug' => 'スラッグ',
        'content_mode' => 'コンテンツモード',
        'published' => '公開状態',
        'published_at' => '公開日',
        'placement_is_active' => '表示状態',
        'placement_show_title' => 'タイトル表示',
        'placement_show_more_link' => '「もっと見る」リンク',
        'placement_max_height' => '折りたたみ高さ',
        'placement_empty_locale' => '未翻訳時の処理',
    ],
];
