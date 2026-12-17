<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Enum Translations (English)
    |--------------------------------------------------------------------------
    */

    // Secret Mode
    'secret_mode' => [
        'disabled' => 'Disabled',
        'enabled' => 'Optional',
        'always' => 'Always Required',
    ],

    // 답글 삭제 정책
    // Reply order — flips sibling replies only; replies stay attached to the original post
    'reply_order' => [
        'oldest' => 'Oldest first',
        'newest' => 'Newest first',
    ],

    // Post template content mode
    'post_template_content_mode' => [
        'text' => 'Plain text',
        'html' => 'HTML',
    ],

    'reply_delete_policy' => [
        'block' => 'Block deletion (cannot delete posts with replies)',
        'cascade' => 'Delete together (replies are deleted with the post)',
    ],

    // 비밀 답변 열람 범위
    'secret_reply_visibility' => [
        'thread_path' => 'Thread path (default)',
        'descendants_only' => 'Descendants only',
        'per_post' => 'Per post',
    ],

    // Secret post visibility in the new posts list
    'new_secret_visibility' => [
        'title' => 'Show title',
        'hidden' => 'Hide from list',
    ],

    // Order Direction
    'order_direction' => [
        'asc' => 'Ascending',
        'desc' => 'Descending',
    ],

    // Board Order By
    'board_order_by' => [
        'created_at' => 'Created At',
        'view_count' => 'View Count',
        'title' => 'Title',
        'author' => 'Author',
        'field' => 'Extra Post Field',
    ],

    // Report Type
    'report_type' => [
        'post' => 'Post',
        'comment' => 'Comment',
    ],

    // Report Reason Type
    'report_reason_type' => [
        'abuse' => 'Abuse/Harassment',
        'hate_speech' => 'Hate Speech',
        'spam' => 'Spam/Advertisement',
        'copyright' => 'Copyright Infringement',
        'privacy' => 'Privacy Violation',
        'misinformation' => 'Misinformation',
        'sexual' => 'Sexual Content',
        'violence' => 'Violent Content',
        'other' => 'Other',
    ],

    // Report Status
    'report_status' => [
        'pending' => 'Received',
        'review' => 'Review',
        'rejected' => 'Rejected',
        'suspended' => 'Suspended',
        'deleted' => 'Permanently Deleted',
    ],

    // Trigger Type
    'trigger_type' => [
        'report' => 'Report Action',
        'admin' => 'Admin Manual',
        'system' => 'System',
        'auto_hide' => 'Auto Hide',
        'user' => 'User Deleted',
        'cascade' => 'Post Deleted',
    ],

    // Post Status
    'post_status' => [
        'published' => 'Published',
        'blinded' => 'Blinded',
        'deleted' => 'Deleted',
    ],
];
