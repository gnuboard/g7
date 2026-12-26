<?php

return [
    'board_group' => [
        'slug_required' => 'The group address is required.',
        'slug_format' => 'The group address may contain only lowercase letters, numbers and hyphens, and must start with a lowercase letter.',
        'slug_unique' => 'This group address is already in use.',
        'name_required' => 'The group name is required.',
        'description_no_html' => 'HTML is not allowed in the group description.',
        'access_users_max' => 'Up to 500 members can be on the access list.',
        'access_role_invalid' => 'Only active roles can be selected (the guest role is excluded).',
        'board_invalid' => 'That board does not exist. Reload the list and choose again.',
        'reorder_stale' => 'The group list has changed. Close the window and open it again.',
        'boards_action_invalid' => 'Choose what to do with the boards in this group.',
        'target_group_required' => 'Choose the group to move the boards to.',
        'target_group_invalid' => 'The target group must be different from the group being deleted.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Board Validation Messages
    |--------------------------------------------------------------------------
    */

    // bulk apply fields validation messages
    'fields_invalid' => 'The selected :value field is not allowed.',

    // Bulk apply of board settings validation messages
    'bulk_apply' => [
        'fields.required' => 'Please select at least one setting to apply.',
        'fields.min' => 'Please select at least one setting to apply.',
        'apply_all.required' => 'Please specify whether to apply to all boards.',
        'board_ids.required_if' => 'Please select target boards when not applying to all boards.',
        'board_ids.*.exists' => 'Board does not exist.',
    ],

    // slug validation messages
    'slug' => [
        'required' => 'Board slug is required.',
        'format' => 'Board slug must start with a lowercase letter and can only contain lowercase letters, numbers, and hyphens.',
        'unique' => 'Board slug is already in use.',
        'reserved' => ':value is a reserved slug. Please use a different name.',
        'max' => 'Board slug cannot exceed :max characters.',
    ],

    // name validation messages
    'name' => [
        'required' => 'Board name is required.',
        'string' => 'Board name must be a string.',
        'max' => 'Board name cannot exceed :max characters.',
    ],

    // type validation messages
    'type' => [
        'required' => 'Board type is required.',
    ],

    // list settings validation messages
    'per_page' => [
        'required' => 'Posts per page is required.',
        'min' => 'Posts per page must be at least :min.',
        'max' => 'Posts per page cannot exceed :max.',
    ],
    'per_page_mobile' => [
        'required' => 'Posts per page (mobile) is required.',
        'min' => 'Posts per page (mobile) must be at least :min.',
        'max' => 'Posts per page (mobile) cannot exceed :max.',
    ],

    // sort settings validation messages
    'order_by' => [
        'required' => 'Sort order is required.',
        'in' => 'This value cannot be used as a sort option.',
    ],
    'order_field_key' => [
        'required_if' => 'Choose a field to sort by.',
        'in' => 'This field cannot be used for sorting. Choose an enabled field.',
    ],

    // Extra post field management messages
    'post_fields' => [
        'max_files' => 'You can upload up to :max file.|You can upload up to :max files.',
        'not_file_field' => 'This field does not accept files.',
        'max_fields' => 'Each board can have up to :max extra post fields.',
        'max_list_fields' => 'Up to :max fields can be shown in the post list.',
    ],
    'order_direction' => [
        'required' => 'Sort direction is required.',
        'in' => 'Sort direction must be either ASC or DESC.',
    ],

    // categories validation messages
    'categories' => [
        'array' => 'Categories must be an array.',
        'max' => 'You can add up to :max categories.',
        'item_max' => 'Category name cannot exceed :max characters.',
        'item_required' => 'Category name cannot be empty.',
    ],

    // feature settings validation messages
    'show_view_count' => [
        'required' => 'Show view count is required.',
    ],
    'secret_mode' => [
        'required' => 'Secret mode is required.',
        'in' => 'Secret mode must be one of: disabled, enabled, always.',
    ],
    'use_comment' => [
        'required' => 'Comment usage is required.',
    ],
    'use_reply' => [
        'required' => 'Reply usage is required.',
    ],
    'use_report' => [
        'required' => 'Report feature usage is required.',
    ],

    // file upload validation messages
    'use_file_upload' => [
        'required' => 'File upload usage is required.',
    ],
    'max_file_size' => [
        'min' => 'Maximum file size must be at least :min MB.',
        'max' => 'Maximum file size cannot exceed :max MB.',
    ],
    'max_file_count' => [
        'min' => 'Maximum file count must be at least :min.',
        'max' => 'Maximum file count cannot exceed :max.',
    ],
    'link_count' => [
        'integer' => 'The number of links must be a number.',
        'min' => 'The number of links must be at least :min.',
        'max' => 'The number of links cannot exceed :max.',
    ],
    'links' => [
        'array' => 'The links are not in a valid format.',
        'max' => 'You can add up to :max links.',
        'url_required' => 'Please enter a link address.',
        'url_invalid' => 'Please enter a valid address starting with http or https.',
        'url_max' => 'A link address cannot exceed :max characters.',
        'title_max' => 'A link name cannot exceed :max characters.',
        'title_invalid' => 'A link name must be text.',
    ],
    'attachment_descriptions' => [
        'array' => 'The file descriptions are not in a valid format.',
        'max' => 'A file description cannot exceed :max characters.',
        'invalid' => 'A file description must be text.',
    ],
    'allowed_extensions' => [
        'min' => 'At least one allowed file extension is required.',
    ],

    // permissions validation messages
    'permissions' => [
        'required' => 'Permissions are required.',
        'roles_required' => 'Each permission requires at least one role. Please set roles for: :permissions',
        'roles' => [
            'required' => 'Please select roles for this permission.',
            'min' => 'Please select at least one role for this permission.',
            'exists' => 'Role does not exist.',
        ],
        'mode' => [
            'required' => 'Please select a permission mode.',
            'in' => 'Invalid permission mode.',
        ],
    ],

    // reply/comment depth validation messages
    'max_reply_depth' => [
        'min' => 'Max reply depth must be at least :min.',
        'max' => 'Max reply depth can be up to :max.',
    ],
    'max_comment_depth' => [
        'min' => 'Max comment depth must be at least :min.',
        'max' => 'Max comment depth can be up to :max.',
    ],

    // notification settings validation messages
    'notify_admin_on_post' => [
        'required' => 'Admin notification on post is required.',
    ],
    'notify_author' => [
        'required' => 'Author email notification is required.',
    ],
    // title length limit validation messages
    'min_title_length' => [
        'min' => 'Minimum title length must be at least :min characters.',
        'max' => 'Minimum title length cannot exceed :max characters.',
    ],
    'max_title_length' => [
        'min' => 'Maximum title length must be at least :min characters.',
        'max' => 'Maximum title length cannot exceed :max characters.',
        'gte_min' => 'Maximum title length cannot be less than the minimum title length.',
    ],

    // content length limit validation messages
    'min_content_length' => [
        'min' => 'Minimum content length must be at least :min characters.',
        'max' => 'Minimum content length cannot exceed :max characters.',
    ],
    'max_content_length' => [
        'min' => 'Maximum content length must be at least :min characters.',
        'max' => 'Maximum content length cannot exceed :max characters.',
        'gte_min' => 'Maximum content length cannot be less than the minimum content length.',
    ],

    // comment length limit validation messages
    'min_comment_length' => [
        'min' => 'Minimum comment length must be at least :min characters.',
        'max' => 'Minimum comment length cannot exceed :max characters.',
    ],
    'max_comment_length' => [
        'min' => 'Maximum comment length must be at least :min characters.',
        'max' => 'Maximum comment length cannot exceed :max characters.',
        'gte_min' => 'Maximum comment length cannot be less than the minimum comment length.',
    ],

    // security settings validation messages
    'blocked_keywords' => [
        'string' => 'Blocked keywords must be a string.',
        'max' => 'Blocked keywords cannot exceed :max characters.',
    ],

    // cooldown validation messages
    'cooldown_required' => 'Please wait :time before posting again.',
    'cooldown_required_report' => 'Reports can be submitted at :time intervals. Please try again later.',
    'cooldown_duration' => [
        // Read per unit with trans_choice (singular|plural) and joined with a space — e.g. "1 hour 30 minutes".
        'seconds' => ':seconds second|:seconds seconds',
        'minutes' => ':minutes minute|:minutes minutes',
        'hours' => ':hours hour|:hours hours',
    ],

    // Board validation (backward compatibility)
    'board' => [
        'not_found' => 'Board not found.',
        'display_name_setting' => [
            'kind_unavailable' => 'This display name type is not available now. Please choose again.',
        ],
        'name' => [
            'required' => 'Board name is required.',
            'string' => 'Board name must be a string.',
            'max' => 'Board name cannot exceed :max characters.',
        ],
        'slug' => [
            'required' => 'Board slug is required.',
            'string' => 'Board slug must be a string.',
            'max' => 'Board slug cannot exceed :max characters.',
            'alpha_dash' => 'Board slug may only contain letters, numbers, dashes, and underscores.',
            'unique' => 'Board slug is already in use.',
            'regex' => 'Board slug must start with a letter.',
        ],
        'type' => [
            'required' => 'Board type is required.',
            'in' => 'Invalid board type.',
        ],
        'description' => [
            'string' => 'Board description must be a string.',
            'max' => 'Board description cannot exceed :max characters.',
        ],
        'per_page' => [
            'integer' => 'Posts per page must be an integer.',
            'min' => 'Posts per page must be at least :min.',
            'max' => 'Posts per page cannot exceed :max.',
        ],
        'per_page_mobile' => [
            'integer' => 'Posts per page (mobile) must be an integer.',
            'min' => 'Posts per page (mobile) must be at least :min.',
            'max' => 'Posts per page (mobile) cannot exceed :max.',
        ],
        'secret_mode' => [
            'in' => 'Invalid secret mode.',
        ],
    ],

    // Post validation
    'post' => [
        // 본문 HTML 사용 권한(1.3.3, posts.use-html)
        'content_mode' => [
            'html_denied' => 'You do not have permission to use HTML',
        ],
        'search_field' => [
            'in' => 'Invalid search target.',
        ],
        'bulk' => [
            'ids' => [
                'required' => 'Post IDs are required.',
                'array' => 'Post IDs must be an array.',
                'min' => 'Select at least one post.',
                'max' => 'You can select up to :max posts at a time.',
                'integer' => 'Post ID must be an integer.',
                'distinct' => 'Post IDs must not be duplicated.',
            ],
            'reason' => [
                'max' => 'Reason cannot exceed :max characters.',
            ],
        ],
        'relocate' => [
            'action' => 'Choose move or copy.',
            'targets' => [
                'required' => 'Choose a target board.',
                'move_one' => 'Posts can be moved to one board only.',
                'copy_max' => 'You can choose up to :max target boards.',
                'distinct' => 'The same board cannot be chosen twice.',
                'same_board' => 'The current board cannot be the target.',
            ],
            'missing_category' => [
                'not_in_board' => 'Choose a category that exists on the target board.',
            ],
        ],
        'title' => [
            'required' => 'Title is required.',
            'string' => 'Title must be a string.',
            'min' => 'Title must be at least :min characters.',
            'max' => 'Title cannot exceed :max characters.',
        ],
        'content' => [
            'required' => 'Content is required.',
            'string' => 'Content must be a string.',
            'min' => 'Content must be at least :min characters.',
            'max' => 'Content cannot exceed :max characters.',
        ],
        'category' => [
            'max' => 'Category cannot exceed :max characters.',
        ],
        'category_id' => [
            'exists' => 'Category does not exist.',
        ],
        'is_secret' => [
            'boolean' => 'Secret flag must be true or false.',
        ],
        'secret_password' => [
            'required_if' => 'Secret password is required.',
            'string' => 'Secret password must be a string.',
            'min' => 'Secret password must be at least :min characters.',
            'max' => 'Secret password cannot exceed :max characters.',
        ],
        'parent_id' => [
            'exists' => 'Parent post does not exist.',
            'not_found' => 'Parent post not found.',
            'blinded' => 'Cannot create reply on blinded post.',
            'deleted' => 'Cannot create reply on deleted post.',
            'secret' => 'Cannot create reply on a secret post you are not allowed to view.',
            'depth_exceeded' => 'This board allows replies up to :max level only.|This board allows replies up to :max levels only.',
            'notice_not_allowed' => 'Replies cannot be created on notice posts.',
        ],
        'reply_not_allowed' => 'Reply feature is disabled for this board.',
        'delete' => [
            'has_replies' => 'Posts with replies cannot be deleted. Please delete the replies first.',
        ],
        'status' => [
            'in' => 'Invalid post status.',
        ],
        'user_id' => [
            'exists' => 'User does not exist.',
        ],
        'author_name' => [
            'required' => 'Guest users must enter author name.',
            'max' => 'Author name cannot exceed :max characters.',
        ],
        'password' => [
            'required' => 'Guest users must enter password.',
            'min' => 'Password must be at least :min characters.',
        ],
        'is_notice' => [
            'guest_not_allowed' => 'Guest users cannot create notice posts.',
        ],
        'blocked_keyword' => 'Content contains blocked keyword: ":keyword".',
        'files' => [
            'array' => 'Attachments must be an array.',
            'max' => 'You can upload up to :max file only.|You can upload up to :max files only.',
            'file' => 'Invalid file.',
            'file_max' => 'File size exceeds the allowed limit.',
            'mimes' => 'File type is not allowed.',
        ],
    ],

    // 게시판 표시 순서 저장 (관리자 게시판 목록 「순서 변경」)
    'boards' => [
        'reorder_stale' => 'The board list has changed. Close the reorder window and open it again.',
    ],

    // Field attributes
    // New posts and RSS setting field names — referenced explicitly per request so validation
    // messages never expose raw field keys (the shared setting label map is resolved dynamically)
    'new_rss_attributes' => [
        'new_secret_visibility' => 'Secret Posts in New Posts List',
        'new_retention_days' => 'New Posts Retention Days',
        'use_rss' => 'RSS Feed',
        'rss_include_content' => 'Include Content in RSS',
        'rss_item_count' => 'RSS Item Count',
        'rss_content_length' => 'RSS content length',
        'rss_cache_ttl' => 'RSS Cache TTL',
        'rss_feed_limit_total' => 'Combined RSS Item Limit',
    ],

    // Board setting sub-options — shared labels across the four board requests
    'board_option_attributes' => [
        'comment_lock_modify_count' => 'Comment Count Edit Lock',
        'comment_lock_delete_count' => 'Comment Count Delete Lock',
        'reply_order' => 'Reply Order',
        'use_list_view' => 'Post List Below Post View',
        'use_signature' => 'Show Author Signature',
        'content_tail' => 'Board Footer Content',
        'use_ip_view' => 'Show Author IP',
        'ip_view_mask_octets' => 'Masked IP Octets',
        'ip_view_targets' => 'IP Display Targets',
        'show_relocation_history' => 'Show Move/Copy History',
        'use_search' => 'Include in Site Search',
        'allow_post_template_choice' => 'Allow Members to Pick a Template',
        // Source board id echoed back by the copy form (used to clone templates)
        'copy_from_board_id' => 'Source Board to Copy',
        'copy_mode' => 'Copy Scope',
    ],

    // Board post templates
    'post_template' => [
        'max' => 'A board can have at most :max templates.',
    ],

    'post_template_attributes' => [
        'name' => 'Template Name',
        'content' => 'Template Content',
        'content_mode' => 'Template Mode',
        'is_default' => 'Default Template',
        'is_active' => 'Active',
        'sort_order' => 'Sort Order',
    ],

    'attributes' => [
        // Board group (1.3.3)
        'board_group' => [
            'slug' => 'group address',
            'name' => 'group name',
            'description' => 'group description',
            'display_order' => 'order',
            'access_users' => 'access list members',
            'access_roles' => 'access list roles',
            'admins' => 'group admins',
            'boards' => 'group boards',
            'is_active' => 'active',
            'use_access_restriction' => 'access restriction',
            'search' => 'search term',
            'boards_action' => 'member board handling',
            'target_group_id' => 'target group',
            'group_ids' => 'group order',
        ],
        // 글 이동·복사 요청
        'post_relocate' => [
            'action' => 'action',
            'ids' => 'selected posts',
            'targets' => 'target board',
            'missing_category' => 'category handling',
        ],
        // New posts list and bulk delete query fields
        'board_new' => [
            'view' => 'Type',
            'board' => 'Board',
            'user' => 'Author',
            'from' => 'Start date',
            'to' => 'End date',
            'page' => 'Page',
            'per_page' => 'page size',
            'items' => 'Selected items',
            'item_type' => 'Item type',
            'item_id' => 'Item ID',
        ],
        'content_media' => [
            'file' => 'content media file',
            'temp_key' => 'temporary key',
            'post_id' => 'post number',
        ],
        // Content media policy sub-fields — :kind is the core media kind name (Image, Video, Audio)
        'content_media_policy' => [
            'policy' => 'Content Media Policy',
            'max_per_document' => 'Max Content Media per Document',
            'kind' => ':kind Content Media Settings',
            'enabled' => ':kind Content Media Enabled',
            'max_size_mb' => ':kind Max File Size (MB)',
            'extensions' => ':kind Allowed Extensions',
        ],
        'board_ids' => 'board order',
        'bulk_members' => [
            'apply_all' => 'Target Boards Scope',
            'board_ids' => 'Target Boards',
            'user_uuids' => 'Members',
            'member_type' => 'Type',
            'mode' => 'Action',
        ],
        'report_my' => [
            'search_field' => 'Search Field',
            'target_type' => 'Target Type',
            'status' => 'Status',
        ],
        'reaction_type' => [
            'id' => 'Reaction Type',
            'icon' => 'Icon Image',
        ],
        'reaction' => [
            'ids' => 'Reaction IDs',
            'search_field' => 'Search Field',
            'target_type' => 'Target Type',
            'reaction_type_id' => 'Reaction Type',
        ],
        'use_comment_reaction' => 'Comment Reaction Usage',
        'scrap' => [
            'ids' => 'Scrap IDs',
            'search_field' => 'Search target',
        ],
        'settings' => [
            // basic_defaults
            'basic_defaults.type' => 'Board Type',
            'basic_defaults.per_page' => 'Posts Per Page',
            'basic_defaults.per_page_mobile' => 'Posts Per Page (Mobile)',
            'basic_defaults.order_by' => 'Sort By',
            'basic_defaults.order_field_key' => 'Sort Field',
            'basic_defaults.order_direction' => 'Sort Direction',
            'basic_defaults.secret_mode' => 'Secret Mode',
            'basic_defaults.use_comment' => 'Use Comment',
            'basic_defaults.use_reply' => 'Use Reply',
            'basic_defaults.max_reply_depth' => 'Max Reply Depth',
            'basic_defaults.reply_delete_policy' => 'Reply Delete Policy',
            'basic_defaults.secret_reply_visibility' => 'Secret Reply Visibility',
            'basic_defaults.max_comment_depth' => 'Max Comment Depth',
            'basic_defaults.comment_order' => 'Comment Order',
            'basic_defaults.show_view_count' => 'Show View Count',
            'basic_defaults.use_report' => 'Use Report',
            'basic_defaults.use_reaction' => 'Use Reaction',
            'basic_defaults.use_comment_reaction' => 'Comment Reaction Usage',
            'basic_defaults.reaction_types' => 'Reaction Types',
            'basic_defaults.reaction_types.*.code' => 'Reaction Type Code',
            'basic_defaults.reaction_types.*.name' => 'Reaction Type Name',
            'basic_defaults.reaction_types.*.name.ko' => 'Reaction Type Name (Korean)',
            'basic_defaults.reaction_types.*.icon_attachment_id' => 'Reaction Type Icon',
            'basic_defaults.reaction_types.*.display_order' => 'Reaction Type Display Order',
            'basic_defaults.reaction_types.*.is_active' => 'Reaction Type Active',
            'basic_defaults.active_reaction_types' => 'Active Reaction Types',
            'basic_defaults.min_title_length' => 'Min Title Length',
            'basic_defaults.max_title_length' => 'Max Title Length',
            'basic_defaults.min_content_length' => 'Min Content Length',
            'basic_defaults.max_content_length' => 'Max Content Length',
            'basic_defaults.min_comment_length' => 'Min Comment Length',
            'basic_defaults.max_comment_length' => 'Max Comment Length',
            'basic_defaults.use_file_upload' => 'Use File Upload',
            'basic_defaults.max_file_size' => 'Max File Size',
            'basic_defaults.max_file_count' => 'Max File Count',
            'basic_defaults.allowed_extensions' => 'Allowed Extensions',
            'basic_defaults.notify_admin_on_post' => 'Notify Admin on Post',
            'basic_defaults.notify_author' => 'Notify Author',
            'basic_defaults.new_display_hours' => 'New Display Hours',
            'basic_defaults.new_secret_visibility' => 'Secret Posts in New Posts List',
            'basic_defaults.new_retention_days' => 'New Posts Retention Days',
            'basic_defaults.use_rss' => 'RSS Feed',
            'basic_defaults.rss_include_content' => 'Include Content in RSS',
            'basic_defaults.rss_item_count' => 'RSS Item Count',
            'basic_defaults.rss_content_length' => 'RSS content length',
            'basic_defaults.rss_cache_ttl' => 'RSS Cache TTL',
            'basic_defaults.rss_feed_limit_total' => 'Combined RSS Item Limit',
            // Board setting sub-options — same wording as the shared board_option_attributes group
            'basic_defaults.comment_lock_modify_count' => 'Comment Count Edit Lock',
            'basic_defaults.comment_lock_delete_count' => 'Comment Count Delete Lock',
            'basic_defaults.reply_order' => 'Reply Order',
            'basic_defaults.use_list_view' => 'Post List Below Post View',
            'basic_defaults.use_signature' => 'Show Author Signature',
            'basic_defaults.content_tail' => 'Board Footer Content',
            'basic_defaults.use_ip_view' => 'Show Author IP',
            'basic_defaults.ip_view_mask_octets' => 'Masked IP Octets',
            'basic_defaults.ip_view_targets' => 'IP Display Targets',
            'basic_defaults.show_relocation_history' => 'Show Move/Copy History',
            'basic_defaults.use_search' => 'Include in Site Search',
            'basic_defaults.allow_post_template_choice' => 'Allow Members to Pick a Template',
            'basic_defaults.show_download_count' => 'Show Download Count',
            'basic_defaults.use_file_description' => 'Use File Descriptions',
            'basic_defaults.use_link' => 'Use Links',
            'basic_defaults.link_count' => 'Number of Links',
            'basic_defaults.default_board_permissions' => 'Default Board Permissions',
            // report_policy
            'report_policy.auto_hide_threshold' => 'Auto Hide Threshold',
            'report_policy.auto_hide_target' => 'Auto Hide Target',
            'report_policy.daily_report_limit' => 'Daily Report Limit',
            'report_policy.rejection_limit_count' => 'Rejection Limit Count',
            'report_policy.rejection_limit_days' => 'Rejection Limit (Days)',
            // report_permissions
            'report_permissions.view_roles' => 'Report View Permission Roles',
            'report_permissions.manage_roles' => 'Report Manage Permission Roles',
            // spam_security
            'spam_security.blocked_keywords' => 'Blocked Keywords',
            'spam_security.post_cooldown_seconds' => 'Post Cooldown (Seconds)',
            'spam_security.comment_cooldown_seconds' => 'Comment Cooldown (Seconds)',
            'spam_security.report_cooldown_seconds' => 'Report Cooldown (Seconds)',
            'spam_security.view_count_cache_ttl' => 'View Count Cache TTL (Seconds)',
            'spam_security.link_download_dedupe_minutes' => 'Link Click and Download Duplicate Window (Minutes)',
            // Groups and remaining fields — screen names so fallback messages never show field keys
            '_tab' => 'Settings Tab',
            'basic_defaults' => 'Board Settings',
            'basic_defaults.use_scrap' => 'Enable Scrap',
            'basic_defaults.blocked_keywords' => 'Blocked Keywords',
            'basic_defaults.reaction_types.*.id' => 'Reaction Type',
            'report_policy' => 'Report Policy',
            'report_policy.notify_admin_on_report' => 'Report Received Admin Notification',
            'report_policy.notify_admin_on_report_scope' => 'Notification Scope',
            'report_policy.notify_author_on_report_action' => 'Report Action Notification',
            'report_permissions' => 'Report Management Permissions',
            'spam_security' => 'Security Settings',
            'notifications' => 'Notification Settings',
            'notifications.channels' => 'Notification Channels',
            'notifications.channels.*.id' => 'Notification Channel',
            'notifications.channels.*.is_active' => 'Notification Channel Enabled',
            'notifications.channels.*.sort_order' => 'Notification Channel Order',
            'display' => 'Display Settings',
            'display.date_display_format' => 'Date Display Format',
            'seo' => 'SEO Settings',
            'seo.meta_boards_title' => 'Board List Page Meta Title',
            'seo.meta_boards_description' => 'Board List Page Meta Description',
            'seo.meta_board_title' => 'Board Posts Page Meta Title',
            'seo.meta_board_description' => 'Board Posts Page Meta Description',
            'seo.meta_board_group_title' => 'Board Group Main Page Meta Title',
            'seo.meta_board_group_description' => 'Board Group Main Page Meta Description',
            'seo.meta_post_title' => 'Post Detail Page Meta Title',
            'seo.meta_post_description' => 'Post Detail Page Meta Description',
            'seo.seo_boards' => 'Board List Page SEO',
            'seo.seo_board' => 'Board Posts Page SEO',
            'seo.seo_post_detail' => 'Post Detail Page SEO',
            'attachment_settings.purge_enabled' => 'Permanent Cleanup Of Deleted Attachments',
            'attachment_settings.purge_retention_days' => 'Deleted Attachment Retention Period',
        ],
        'post' => [
            'title' => 'Title',
            'content' => 'Content',
            'category' => 'Category',
            'is_notice' => 'Notice',
            'is_secret' => 'Secret',
            'content_mode' => 'Content Mode',
            'status' => 'Status',
            'user_id' => 'User ID',
            'author_name' => 'Author Name',
            'password' => 'Password',
            'parent_id' => 'Parent Post',
            'files' => 'Attachments',
            'file' => 'Attachment',
            'links' => 'Links',
            'link_url' => 'Link Address',
            'link_title' => 'Link Name',
            'attachment_descriptions' => 'File Descriptions',
        ],
        'comment' => [
            'content' => 'Comment Content',
            'author_name' => 'Author Name',
            'password' => 'Password',
            'is_secret' => 'Secret Comment',
            'parent_id' => 'Parent Comment',
            'user_id' => 'User ID',
            'ip_address' => 'IP Address',
            'status' => 'Status',
        ],
        'report' => [
            'reason_type' => 'Report Type',
            'reason_detail' => 'Detailed Reason',
            'status' => 'Report Status',
            'process_note' => 'Process Note',
            'ids' => 'Report IDs',
        ],
        'blind' => [
            'reason' => 'Blind Reason',
        ],
        'restore' => [
            'reason' => 'Restore Reason',
        ],
        'board' => [
            'name' => 'Board Name',
            'display_name_setting' => 'Author display name',
            'display_name_mode' => 'Author display name mode',
            'display_name_kind' => 'Author display name type',
            'guest_author_fields' => 'Guest author fields',
            'guest_author_field' => 'Guest author field setting',
            'guest_author_field_post' => 'Guest author field post setting',
            'guest_author_field_post_enabled' => 'Guest author field use on posts',
            'guest_author_field_post_required' => 'Guest author field required on posts',
            'guest_author_field_comment' => 'Guest author field comment setting',
            'guest_author_field_comment_enabled' => 'Guest author field use on comments',
            'guest_author_field_comment_required' => 'Guest author field required on comments',
            'description' => 'Board Description',
            'add_to_menu' => 'Show in admin menu',
            'blocked_keywords' => 'Blocked Keywords',
        ],
        // Board type — multilingual name field (used as the field name in the core required-locale message)
        'board_type' => [
            'name' => 'Board Type Name',
        ],
        // Bulk apply of board settings
        'bulk_apply' => [
            'fields' => 'Target Settings',
            'fields.*' => 'Target Settings',
            'apply_all' => 'Apply to All Boards',
            'board_ids' => 'Target Boards',
            'board_ids.*' => 'Target Boards',
            'group_ids' => 'Target Groups',
            'group_ids.*' => 'Target Groups',
            'override_values' => 'Override Values',
            // Column labels for override values — mirror the settings group (shown on range errors)
            'override_values.per_page' => 'Posts Per Page',
            'override_values.per_page_mobile' => 'Posts Per Page (Mobile)',
            'override_values.max_reply_depth' => 'Max Reply Depth',
            'override_values.reply_delete_policy' => 'Reply Delete Policy',
            'override_values.secret_reply_visibility' => 'Secret Reply Visibility',
            'override_values.max_comment_depth' => 'Max Comment Depth',
            'override_values.min_title_length' => 'Min Title Length',
            'override_values.max_title_length' => 'Max Title Length',
            'override_values.min_content_length' => 'Min Content Length',
            'override_values.max_content_length' => 'Max Content Length',
            'override_values.min_comment_length' => 'Min Comment Length',
            'override_values.max_comment_length' => 'Max Comment Length',
            'override_values.max_file_size' => 'Max File Size',
            'override_values.max_file_count' => 'Max File Count',
            'override_values.new_display_hours' => 'New Display Hours',
            'override_values.link_count' => 'Number of Links',
            'override_values.use_link' => 'Use Links',
            'override_values.show_download_count' => 'Show Download Count',
            'override_values.use_file_description' => 'Use File Descriptions',

            // attachment_settings
            'attachment_settings.purge_enabled' => 'Permanent Cleanup Of Deleted Attachments',
            'attachment_settings.purge_retention_days' => 'Deleted Attachment Retention Period',
        ],
    ],

    // Blind validation messages
    'blind' => [
        'reason' => [
            'required' => 'Blind reason is required.',
            'min' => 'Blind reason must be at least :min characters.',
            'max' => 'Blind reason cannot exceed :max characters.',
            'string' => 'Blind reason must be a string.',
        ],
    ],

    // Restore validation messages
    'restore' => [
        'reason' => [
            'required' => 'Restore reason is required.',
            'min' => 'Restore reason must be at least :min characters.',
            'max' => 'Restore reason cannot exceed :max characters.',
            'string' => 'Restore reason must be a string.',
        ],
    ],

    // Comment validation
    'comment' => [
        'content' => [
            'required' => 'Comment content is required.',
            'string' => 'Comment content must be a string.',
            'min' => 'Comment content must be at least :min characters.',
            'max' => 'Comment content cannot exceed :max characters.',
        ],
        'post_id' => [
            'not_found' => 'Post not found.',
            'blinded' => 'Cannot create comment on blinded post.',
            'deleted' => 'Cannot create comment on deleted post.',
            'secret' => 'Cannot create comment on a secret post you are not allowed to view.',
        ],
        'parent_id' => [
            'exists' => 'Parent comment does not exist.',
            'integer' => 'Parent comment ID must be an integer.',
            'not_found' => 'Parent comment not found.',
            'blinded' => 'Cannot create reply on blinded comment.',
            'deleted' => 'Cannot create reply on deleted comment.',
        ],
        'depth' => [
            'integer' => 'Comment depth must be an integer.',
            'min' => 'Comment depth must be at least :min.',
            'max' => 'Replies can only be nested up to :max level.|Replies can only be nested up to :max levels.',
            'exceeded' => 'This board allows replies up to :max level only.|This board allows replies up to :max levels only.',
        ],
        'user_id' => [
            'exists' => 'User does not exist.',
        ],
        'author_name' => [
            'required' => 'Guest users must enter an author name.',
            'max' => 'Author name cannot exceed :max characters.',
        ],
        'password' => [
            'required' => 'Please enter a password.',
            'min' => 'Password must be at least :min characters.',
        ],
        'blocked_keyword' => 'Content contains blocked keyword: ":keyword".',
        'status' => [
            'in' => 'Invalid comment status.',
        ],
    ],

    // Attachment validation
    'content_media' => [
        'temp_key_required' => 'Uploading content media requires a temporary key (UUID). Reload the page and try again.',
    ],

    'attachment' => [
        'file' => [
            'required' => 'File is required.',
            'file' => 'Invalid file.',
            'max' => 'File size cannot exceed :max KB.',
            'mimes' => 'File type is not allowed.',
        ],
        // Flat keys for FormRequest messages()
        'file_required' => 'File is required.',
        'file_invalid' => 'Invalid file.',
        'file_max' => 'File size cannot exceed :max MB.',
        'file_mimes' => 'File type is not allowed.',
        'post_id_required' => 'Post ID is required.',
        'post_id_invalid' => 'Invalid post ID.',
        'collection_reserved' => 'Files cannot be uploaded to this attachment collection.',
        'max_count_exceeded' => 'Maximum number of files (:max) exceeded.',
        'extension_not_allowed' => 'File extension is not allowed: :extension',
        // Reorder validation messages
        'orders_required' => 'Order information is required.',
        'orders_array' => 'Order information must be an array.',
        'order_id_required' => 'Attachment ID is required.',
        'order_id_integer' => 'Attachment ID must be an integer.',
        'order_value_required' => 'Order value is required.',
        'order_value_integer' => 'Order value must be an integer.',
    ],

    // Category validation
    'category' => [
        'name' => [
            'required' => 'Category name is required.',
            'string' => 'Category name must be a string.',
            'max' => 'Category name cannot exceed :max characters.',
        ],
        'max_count_exceeded' => 'Maximum number of categories (:max) exceeded.',
    ],

    // manager settings validation messages
    'board_manager_ids' => [
        'required' => 'Board manager is required.',
        'min' => 'At least :min board manager must be assigned.',
    ],

    // Custom Rule messages
    'category_in_use' => 'The ":category" category is currently in use by :count post.|The ":category" category is currently in use by :count posts.',
    'board_type_invalid' => 'Invalid board type. Available types: :types',

    // Board type management validation
    'board_type' => [
        'slug_required' => 'Slug is required.',
        'slug_format' => 'Slug must start with a lowercase letter and contain only lowercase letters, numbers, and hyphens.',
        'slug_unique' => 'This slug is already in use.',
        'name_required' => 'Type name is required.',
        'name_ko_required' => 'Korean type name is required.',
    ],

    // Multilingual field validation
    'multilingual_default_locale_required' => 'The :locale language value is required.',

    // Permission validation
    'permission' => [
        'invalid_role' => 'Invalid role: :role',
    ],

    // Permission names (for validation messages)
    'permission_names' => [
        'admin' => [
            'posts' => [
                'read' => 'View Posts (Admin)',
                'write' => 'Create/Edit/Delete Posts (Admin)',
                'read-secret' => 'View Secret Posts (Admin)',
            ],
            'comments' => [
                'read' => 'View Comments (Admin)',
                'write' => 'Create/Edit/Delete Comments (Admin)',
            ],
            'manage' => 'Manage Others\' Posts/Comments (Admin)',
            'attachments' => [
                'upload' => 'Upload Files (Admin)',
                'download' => 'Download Files (Admin)',
            ],
        ],
        'posts' => [
            'list' => 'View List',
            'read' => 'Read Posts',
            'write' => 'Create Posts',
            'write-reply' => 'Write Replies',
            'read-secret' => 'View Secret Posts',
            'write-notice' => 'Create Notice Posts',
            'write-link' => 'Add Links',
            'use-html' => 'Use HTML',
        ],
        'comments' => [
            'read' => 'View Comments',
            'write' => 'Create Comments',
        ],
        'attachments' => [
            'upload' => 'Upload Files',
            'download' => 'Download Files',
        ],
        'manager' => 'Board Manager',
    ],

    // Permission field attribute suffix
    'role_field_suffix' => 'Roles',

    // Report permissions settings validation messages
    'report_permissions' => [
        'view_roles' => [
            'required_with' => 'Please select at least one role for report view permission.',
            'min' => 'Please select at least :min role for report view permission.',
        ],
        'manage_roles' => [
            'required_with' => 'Please select at least one role for report manage permission.',
            'min' => 'Please select at least :min role for report manage permission.',
        ],
    ],

    // Report validation messages
    'reaction' => [
        'reaction_type_id' => [
            'required' => 'The reaction type is required.',
            'integer' => 'The reaction type must be an integer.',
            'exists' => 'The reaction type does not exist.',
        ],
        'ids' => [
            'required' => 'Reaction IDs are required.',
            'array' => 'Reaction IDs must be an array.',
            'min' => 'Please select at least one reaction.',
            'max' => 'You can select up to :max at a time.',
            'integer' => 'Reaction IDs must be integers.',
            'distinct' => 'Reaction IDs must be unique.',
            'exists' => 'The reaction does not exist.',
        ],
        'search_field' => [
            'in' => 'Invalid search field.',
        ],
        'target_type' => [
            'in' => 'Invalid target type.',
        ],
    ],
    'report' => [
        'invalid_status_transition' => 'The report cannot be changed to that status from its current status.',
        'status' => [
            'required' => 'Report status is required.',
            'in' => 'Invalid report status.',
        ],
        'process_note' => [
            'max' => 'Process note cannot exceed :max characters.',
        ],
        'ids' => [
            'required' => 'Report ID is required.',
            'array' => 'Report IDs must be an array.',
            'min' => 'At least one report must be selected.',
            'integer' => 'Report ID must be an integer.',
            'exists' => 'Report does not exist.',
        ],
        'reason_type' => [
            'required' => 'Report reason is required.',
            'in' => 'Invalid report reason.',
        ],
        'reason_detail' => [
            'required' => 'Report detail is required.',
            'min' => 'Report detail must be at least :min characters.',
            'max' => 'Report detail cannot exceed :max characters.',
        ],
        'daily_limit_exceeded' => 'You have exceeded the daily report limit (:limit report).|You have exceeded the daily report limit (:limit reports).',
        'rejection_limit_exceeded' => 'Reporting is restricted due to :count rejection in the last :days-day period. Please try again later.|Reporting is restricted due to :count rejections in the last :days-day period. Please try again later.',
    ],

    // Scrap validation messages
    'scrap' => [
        'ids' => [
            'required' => 'Scrap IDs are required.',
            'array' => 'Scrap IDs must be an array.',
            'min' => 'Select at least one scrap.',
            'max' => 'You can select up to :max scraps at a time.',
            'integer' => 'Scrap ID must be an integer.',
            'distinct' => 'Scrap IDs must not be duplicated.',
            'exists' => 'The scrap does not exist.',
        ],
        'search_field' => [
            'in' => 'Invalid search target.',
        ],
    ],

    // Reaction type validation messages
    'reaction_type' => [
        'code' => [
            'regex' => 'The code must start with a lowercase letter and contain only lowercase letters, numbers, and underscores (2-50 characters).',
            'distinct' => 'Reaction type codes must be unique.',
            'unique' => 'This code is already in use.',
        ],
        'name' => [
            'ko' => [
                'required' => 'Please enter the name in the default language.',
            ],
        ],
        'icon_attachment_id' => [
            'exists' => 'Invalid icon image.',
        ],
        'icon' => [
            'required' => 'Please select an icon image.',
            'image' => 'The icon must be an image file.',
            'mimes' => 'The icon must be a JPG, PNG, GIF, or WEBP file.',
            'max' => 'The icon image must be 1MB or smaller.',
        ],
    ],

    // My reports (mypage) validation messages
    'report_my' => [
        'search_field' => [
            'in' => 'Invalid search field.',
        ],
        'target_type' => [
            'in' => 'Invalid target type.',
        ],
        'status' => [
            'in' => 'Invalid status.',
        ],
    ],
    // 개인정보 보유기간 설정 필드 라벨 — StoreBoardSettingsRequest::attributes() 가 키별로 읽는다
    'privacy_retention_attributes' => [
        'enabled' => 'Automatic Privacy Retention Processing',
        'ip_retention_days' => 'Author IP Retention Period',
        'guest_retention_days' => 'Guest Author Information Retention Period',
        'guest_mode' => 'Guest Post Processing Mode',
    ],

    // Shared fallback messages for board requests (Concerns\ProvidesFallbackRuleMessages) — used for rules
    // a request does not word itself
    'fallback' => [
        'in' => 'The selected :attribute is invalid.',
        'not_in' => 'The selected :attribute is not allowed.',
        'enum' => 'The selected :attribute is invalid.',
        'exists' => 'The selected :attribute does not exist.',
        'unique' => 'The :attribute has already been taken.',
        'required_if' => 'The :attribute field is required when :other is :value.',
        'required_with' => 'The :attribute field is required when :values is present.',
        'required_without' => 'The :attribute field is required when :values is not present.',
        'same' => 'The :attribute field must match :other.',
        'different' => 'The :attribute field and :other must be different.',
    ],

    // Shared field names for board requests (Concerns\ProvidesFallbackRuleMessages) — used for fields the
    // request does not name in attributes(). Array items (key.*) inherit the parent field name.
    'fallback_attributes' => [
        'board_group' => 'board group',
        'action' => 'Action',
        'targets' => 'Target Boards',
        'target_board_ids' => 'Target Boards',
        'missing_category' => 'Missing Category Handling',
        'ids' => 'Selected Items',
        'reason' => 'Reason',
        'limit' => 'Number Of Items',
        'period' => 'Period',
        'type' => 'Board Type',
        'name' => 'Name',
        'slug' => 'Slug',
        'is_active' => 'Active',
        'search' => 'Search Keyword',
        'search_field' => 'Search Field',
        'sort' => 'Sort Order',
        'sort_by' => 'Sort By',
        'sort_order' => 'Sort Direction',
        'filters' => 'Search Filters',
        'filters.*.field' => 'Search Field',
        'filters.*.value' => 'Search Keyword',
        'filters.*.operator' => 'Search Operator',
        'board_id' => 'Board',
        'board_slug' => 'Board',
        'boards' => 'Boards',
        'group' => 'Group by board',
        'user_uuid' => 'Member',
        'post_id' => 'Post',
        'parent_id' => 'Parent Post',
        'reaction_type_id' => 'Reaction Type',
        'target_type' => 'Target Type',
        'target_status' => 'New Status',
        'reacted_at_from' => 'Reacted From',
        'reacted_at_to' => 'Reacted To',
        'scrapped_at_from' => 'Scrapped From',
        'scrapped_at_to' => 'Scrapped To',
        'reported_at_from' => 'Reported From',
        'reported_at_to' => 'Reported To',
        'verification_token' => 'Verification Token',
        'force_delete' => 'Permanent Delete',
        'collection' => 'Attachment Collection',
        'temp_key' => 'Temporary Upload Key',
        'order' => 'Attachment Order',
        'order.*.id' => 'Attachment',
        'order.*.order' => 'Attachment Position',
        'categories' => 'Categories',
        'board_manager_ids' => 'Board Manager',
        'board_step_ids' => 'Board Staff',
        'permissions' => 'Permissions',
        'permissions.*.roles' => 'Permission Roles',
        'reply_delete_policy' => 'Reply Delete Policy',
        'secret_reply_visibility' => 'Secret Reply Visibility',
        'attachment_ids' => 'Attachments',
        'password' => 'Password',
    ],

    // Identity policy tab validation messages
    'identity_policy' => [
        'target_not_owned' => 'Board identity policies can only target board points. Hook and custom scopes must start with "sirsoft-board.", and the route scope must start with "api.modules.sirsoft-board.".',
        'nothing_to_update' => 'There is nothing to update.',
    ],
];
