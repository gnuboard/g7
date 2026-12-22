<?php

return [
    // Action labels (last segment).
    // ActivityLog::getActionLabelAttribute resolves module-origin labels from the module's lang first.
    'action' => [
        'access_change' => 'Access list change',
        'admins_change' => 'Group admin change',
        'group_change' => 'Group change',
        'reorder' => 'Reordered',
        'add' => 'Reaction Added',
        'add_to_menu' => 'Added to Menu',
        'blind' => 'Blinded',
        'change' => 'Reaction Changed',
        'blind_content' => 'Content Blinded',
        'bulk_apply' => 'Bulk Applied',
        'bulk_apply_aborted' => 'Bulk Apply Aborted',
        'bulk_update_status' => 'Bulk Status Changed',
        'cancel' => 'Cancelled',
        'copy' => 'Copy',
        'copy_failed' => 'Copy failed',
        'create' => 'Created',
        'delete' => 'Deleted',
        'delete_content' => 'Content Deleted',
        'download' => 'Downloaded',
        'move' => 'Move',
        'remove' => 'Reaction Removed',
        'remove_from_menu' => 'Removed from Menu',
        'restore' => 'Restored',
        'restore_content' => 'Content Restored',
        'scrap' => 'Scrapped',
        'unscrap' => 'Scrap Removed',
        'update' => 'Updated',
        'update_status' => 'Status Updated',
        'upload' => 'Uploaded',
    ],

    'description' => [
        'board_group_create' => 'Board group created (:group_name)',
        'board_group_update' => 'Board group updated (:group_name)',
        'board_group_delete' => 'Board group deleted (:group_name)',
        'board_group_access_change' => 'Board group access list changed (:group_name)',
        'board_group_admins_change' => 'Board group admins changed (:group_name)',
        'board_group_change' => 'Board group changed (:board_name: :from → :to)',
        // Board management (Admin)
        'board_index' => 'Board list viewed',
        'board_show' => 'Board details viewed (:board_name)',
        'board_create' => 'Board created (:board_name)',
        'board_update' => 'Board updated (:board_name)',
        'board_delete' => 'Board deleted (:board_name)',
        'board_copy' => 'Board copied (:board_name)',
        'board_copy_settings' => 'Board copied (:source_name → :board_name, settings only)',
        'board_copy_with_posts' => 'Board copied (:source_name → :board_name, :posts posts)',
        'board_copy_failed' => 'Board copy with posts failed (:board_name, reason: :reason)',
        'board_add_to_menu' => 'Board added to menu (:board_name)',
        'board_remove_from_menu' => 'Board removed from menu (:board_name)',
        'board_reorder' => 'Reordered boards (:count)',

        // Board type (Admin)
        'board_type_index' => 'Board type list viewed',
        'board_type_show' => 'Board type viewed (:type_name)',
        'board_type_create' => 'Board type created (:type_name)',
        'board_type_update' => 'Board type updated (:type_name)',
        'board_type_delete' => 'Board type deleted (:type_name)',

        // Posts
        'post_create' => 'Post created (Board: :board_name, Title: :title)',
        'post_update' => 'Post updated (Board: :board_name, Title: :title)',
        'post_delete' => 'Post deleted (Board: :board_name, ID: :post_id)',
        'post_blind' => 'Post blinded (Board: :board_name, ID: :post_id)',
        'post_restore' => 'Post restored (Board: :board_name, ID: :post_id)',
        'post_move' => 'Post moved (:board_name → :target_board_name, ID: :post_id)',
        'post_copy' => 'Post copied (:board_name → :target_board_name, ID: :post_id)',

        // Comments
        'comment_create' => 'Comment created (Board: :board_name, Post: :post_id)',
        'comment_update' => 'Comment updated (ID: :comment_id)',
        'comment_delete' => 'Comment deleted (ID: :comment_id)',
        'comment_blind' => 'Comment blinded (ID: :comment_id)',
        'comment_restore' => 'Comment restored (ID: :comment_id)',

        // Attachments
        'board_attachment_upload' => 'Attachment uploaded (Post: :post_id)',
        'board_attachment_delete' => 'Attachment deleted (Post: :post_id)',
        'board_attachment_download' => 'Attachment downloaded (Post: :post_id)',
        'board_attachment_reorder' => 'Attachment order changed (Post: :post_id)',

        // Report management (Admin)
        'report_create' => 'Report created (ID: :report_id)',
        'report_update_status' => 'Report status changed (ID: :report_id)',
        'report_bulk_update_status' => 'Report statuses bulk changed (:count item)|Report statuses bulk changed (:count items)',
        'report_delete' => 'Report deleted (ID: :report_id)',
        'report_restore_content' => 'Report content restored (ID: :report_id)',
        'report_blind_content' => 'Report content blinded (ID: :report_id)',
        'report_delete_content' => 'Report content deleted (ID: :report_id)',
        'report_cancel' => 'Report cancelled (ID: :report_id)',

        // Scrap
        'scrap_add' => 'Post scrapped (ID: :post_id)',
        'scrap_remove' => 'Post scrap removed (ID: :post_id)',
        // Reaction (recommend/not recommend)
        'reaction_add' => 'Reaction added (Board: :board_name, Title: :title, Type: :reaction_type)',
        'reaction_change' => 'Reaction changed (Board: :board_name, Title: :title, Type: :reaction_type)',
        'reaction_remove' => 'Reaction removed (Board: :board_name, Title: :title)',
        'comment_reaction_add' => 'Comment reaction added (Board: :board_name, Post ID: :post_id, Comment ID: :comment_id, Type: :reaction_type)',
        'comment_reaction_change' => 'Comment reaction changed (Board: :board_name, Post ID: :post_id, Comment ID: :comment_id, Type: :reaction_type)',
        'comment_reaction_remove' => 'Comment reaction removed (Board: :board_name, Post ID: :post_id, Comment ID: :comment_id)',

        // Board settings
        'board_settings_index' => 'Board settings viewed',
        'board_settings_bulk_apply' => 'Board settings bulk applied',
        'board_settings_bulk_apply_aborted' => 'Board settings bulk apply aborted (full rollback, failed board: :failed_board_name, :failed_at/:total)',
    ],

    // ChangeDetector field labels
    'fields' => [
        // BoardGroup (1.3.4)
        'use_access_restriction' => 'Access restriction',
        'display_order' => 'Order',
        'board_group_id' => 'Group',
        // Board
        'name' => 'Board Name',
        'is_active' => 'Active',
        'per_page' => 'Posts Per Page',
        'per_page_mobile' => 'Posts Per Page (Mobile)',
        'order_by' => 'Order By',
        'order_field_key' => 'Sort Field',
        'order_direction' => 'Order Direction',
        'type' => 'Board Type',
        'show_view_count' => 'Show View Count',
        'secret_mode' => 'Secret Mode',
        'use_comment' => 'Use Comments',
        'use_reply' => 'Use Replies',
        'max_reply_depth' => 'Max Reply Depth',
        'reply_delete_policy' => 'Reply Delete Policy',
        'secret_reply_visibility' => 'Secret Reply Visibility',
        'new_secret_visibility' => 'Secret Posts in New Posts List',
        'use_rss' => 'RSS Feed',
        'rss_include_content' => 'Include Content in RSS',
        'rss_item_count' => 'RSS Item Count',
        'rss_content_length' => 'RSS content length',
        'use_report' => 'Use Reports',
        'use_scrap' => 'Use Scrap',
        'use_comment_reaction' => 'Use Comment Reaction',
        'use_file_upload' => 'Use File Upload',
        'max_file_size' => 'Max File Size',
        'max_file_count' => 'Max File Count',
        'use_link' => 'Use Links',
        'link_count' => 'Number of Links',
        'show_download_count' => 'Show Download Count',
        'use_file_description' => 'Use File Descriptions',

        // Board option sub-items — labels for the 9 fields registered in Board::$activityLogFields.
        // Registering a field without a label shows the raw translation key in the activity log.
        'comment_lock_modify_count' => 'Comment Count Edit Lock',
        'comment_lock_delete_count' => 'Comment Count Delete Lock',
        'reply_order' => 'Reply Order',
        'use_list_view' => 'Show List Below Post',
        'use_signature' => 'Show Author Signature',
        'use_ip_view' => 'Show Author IP',
        'ip_view_mask_octets' => 'IP Masked Octets',
        'show_relocation_history' => 'Show Move/Copy History',
        'use_search' => 'Include in Site Search',
        'allow_post_template_choice' => 'Allow Member Template Choice',

        // BoardType
        'slug' => 'Slug',

        // Post
        'category' => 'Category',
        'title' => 'Title',
        'content_mode' => 'Content Mode',
        'is_notice' => 'Notice',
        'is_secret' => 'Secret',
        'status' => 'Status',

        // Comment
        'content' => 'Content',
    ],
];
