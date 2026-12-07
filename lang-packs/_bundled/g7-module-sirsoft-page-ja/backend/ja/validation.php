<?php

return [
    'slug' => [
        'required' => 'ページスラッグは必須です。',
        'format' => 'ページスラッグは英小文字、数字、ハイフン(-)のみ使用できます。',
        'unique' => '既に使用中のスラッグです。',
        'max' => 'スラッグは:max文字を超えることはできません。',
    ],
    'title' => [
        'required' => 'ページタイトルは必須です。',
        'max' => 'ページタイトルは:max文字を超えることはできません。',
        'locale_required' => 'デフォルト言語(:locale)のタイトルは必須です。',
    ],
    'content' => [
        'max' => 'ページ本文が長すぎます。',
    ],
    'content_mode' => [
        'in' => '本文形式はhtmlまたはtextのいずれかである必要があります。',
    ],
    'published' => [
        'boolean' => '発行の可否はtrueまたはfalseである必要があります。',
        'required' => '発行の可否は必須です。',
    ],
    'ids' => [
        'required' => '処理するページを選択してください。',
        'array' => 'ページリスト形式が正しくありません。',
        'min' => '最小:min個以上のページを選択してください。',
        'integer' => 'ページIDは整数である必要があります。',
        'exists' => '選択したページの中に存在しない項目があります。',
    ],
    'per_page' => [
        'integer' => 'ページあたりの項目数は数字である必要があります。',
        'min' => 'ページあたりの項目数は最小:min個以上である必要があります。',
        'max' => 'ページあたりの項目数は最大:max個を超えることはできません。',
    ],
    'search' => [
        'max' => '検索語は最大:max文字まで入力可能です。',
    ],
    'search_field' => [
        'in' => '検索フィールドはall、title、slugのいずれかである必要があります。',
    ],
    'sort_by' => [
        'in' => '並べ替え基準はcreated_at、published_atのいずれかである必要があります。',
    ],
    'sort_order' => [
        'in' => '並べ替え方向はascまたはdescである必要があります。',
    ],
    'temp_key' => [
        'string' => '一時キー形式が正しくありません。',
        'max' => '一時キーは:max文字を超えることはできません。',
    ],
    'attachment' => [
        'file' => [
            'required' => 'ファイルを選択してください。',
            'file' => '正しいファイル形式ではありません。',
            'max' => 'ファイルサイズは:maxKBを超えることはできません。',
            'mimes' => '許可されていないファイル形式です。',
            'mimetypes' => '許可されていないファイル形式です。',
        ],
        'order' => [
            'required' => '順序情報は必須です。',
            'array' => '順序情報の形式が正しくありません。',
        ],
    ],
    'placement' => [
        'position_required' => '表示位置を選択してください。',
        'position_unregistered' => '登録されていない表示位置です。この位置には新しく掲載したり並べ替えたりできません。',
        'page_required' => '掲載するページを選択してください。',
        'page_exists' => '選択したページが見つかりません。',
        'duplicate' => 'このページはすでにその位置に掲載されています。',
        'limit_exceeded' => 'この位置には:limit件まで掲載できます。',
        'max_height_range' => '折りたたみ高さは:min~:maxの数値で入力してください。',
        'empty_locale_in' => '未翻訳時の処理の値が正しくありません。',
        'ids_required' => '変更する項目を選択してください。',
        'ids_exists' => '選択した項目の中に見つからないものがあります。',
        'ids_max' => '一度に変更できるのは:max件までです。',
        'action_in' => '一括変更の操作が正しくありません。',
        'placements_required' => '表示位置の指定リストの形式が正しくありません。',
    ],
    'availability' => [
        'paths_required' => '確認するアドレスを送信してください。',
        'paths_max' => 'アドレスは一度に:max件まで確認できます。',
    ],
    'attributes' => [
        'placement' => [
            'position' => '表示位置',
            'page_id' => 'ページ',
            'is_active' => '表示状態',
            'show_title' => 'タイトル表示',
            'show_more_link' => '「もっと見る」リンク',
            'max_height' => '折りたたみ高さ',
            'empty_locale' => '未翻訳時の処理',
            'ids' => '選択項目',
            'action' => '一括変更の操作',
            'placements' => '表示位置の指定リスト',
            'paths' => 'アドレスリスト',
        ],
        'content_media' => [
            'file' => '本文メディアファイル',
            'temp_key' => '一時キー',
        ],
        'search' => '検索ワード',
        'temp_key' => '一時添付キー',
        'title' => 'ページタイトル',
        'content' => 'ページ本文',
    ],
];
