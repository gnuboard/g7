<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Page Validation Messages
    |--------------------------------------------------------------------------
    */

    // slug validation messages
    'slug' => [
        'required' => 'The page slug is required.',
        'format' => 'The page slug may only contain lowercase letters, numbers, and hyphens.',
        'unique' => 'The slug is already in use.',
        'max' => 'The slug must not exceed :max characters.',
    ],

    // title validation messages
    'title' => [
        'required' => 'The page title is required.',
        'max' => 'The page title must not exceed :max characters.',
        'locale_required' => 'The title for the default language (:locale) is required.',
    ],

    // content validation messages
    'content' => [
        'max' => 'The page content is too long.',
    ],

    // content_mode validation messages
    'content_mode' => [
        'in' => 'The content mode must be either html or text.',
    ],

    // published validation messages
    'published' => [
        'boolean' => 'The published field must be true or false.',
        'required' => 'The published field is required.',
    ],

    // ids validation messages (bulk operations)
    'ids' => [
        'required' => 'Please select pages to process.',
        'array' => 'The page list format is invalid.',
        'min' => 'Please select at least :min page.',
        'integer' => 'Page ID must be an integer.',
        'exists' => 'Some selected pages do not exist.',
    ],

    // per_page validation messages
    'per_page' => [
        'integer' => 'The per page value must be an integer.',
        'min' => 'The per page value must be at least :min.',
        'max' => 'The per page value must not exceed :max.',
    ],

    // search validation messages
    'search' => [
        'max' => 'The search query must not exceed :max characters.',
    ],

    // user-friendly attribute names shown in validation errors
    'attributes' => [
        'placement' => [
            'position' => 'placement slot',
            'page_id' => 'page',
            'is_active' => 'shown',
            'show_title' => 'show title',
            'show_more_link' => 'read more link',
            'max_height' => 'collapsed height',
            'empty_locale' => 'empty translation handling',
            'ids' => 'selected items',
            'action' => 'bulk action',
            'placements' => 'placement list',
            'paths' => 'address list',
        ],
        'content_media' => [
            'file' => 'content media file',
            'temp_key' => 'temporary key',
        ],
        'search' => 'search query',
        'temp_key' => 'temporary attachment key',
        'title' => 'page title',
        'content' => 'page content',
    ],

    // search_field validation messages
    'search_field' => [
        'in' => 'The search field must be one of: all, title, slug.',
    ],

    // sort_by validation messages
    'sort_by' => [
        'in' => 'The sort field must be one of: created_at, published_at.',
    ],

    // sort_order validation messages
    'sort_order' => [
        'in' => 'The sort direction must be either asc or desc.',
    ],

    // temp_key validation messages
    'temp_key' => [
        'string' => 'The temp key format is invalid.',
        'max' => 'The temp key must not exceed :max characters.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Attachment Validation Messages
    |--------------------------------------------------------------------------
    */

    'attachment' => [
        'file' => [
            'required' => 'Please select a file.',
            'file' => 'The file format is invalid.',
            'max' => 'The file size must not exceed :maxKB.',
            'mimes' => 'The file type is not allowed.',
            'mimetypes' => 'The file type is not allowed.',
        ],
        'order' => [
            'required' => 'Order information is required.',
            'array' => 'The order format is invalid.',
        ],
    ],

    // Screen placement validation messages
    'placement' => [
        'position_required' => 'Please choose a placement slot.',
        'position_unregistered' => 'This placement slot is not registered. You cannot add to or reorder it.',
        'page_required' => 'Please choose a page to place.',
        'page_exists' => 'The selected page could not be found.',
        'duplicate' => 'This page is already placed in that slot.',
        'limit_exceeded' => 'This slot can hold up to :limit items.',
        'max_height_range' => 'Collapsed height must be a number between :min and :max.',
        'empty_locale_in' => 'The empty translation handling value is invalid.',
        'ids_required' => 'Please select items to change.',
        'ids_exists' => 'Some of the selected items could not be found.',
        'ids_max' => 'You can change up to :max items at a time.',
        'action_in' => 'The bulk action is invalid.',
        'placements_required' => 'The placement list format is invalid.',
    ],

    // Address availability validation messages
    'availability' => [
        'paths_required' => 'Please send the addresses to check.',
        'paths_max' => 'You can check up to :max addresses at a time.',
    ],
];
