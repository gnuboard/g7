<?php

return [
    'board_group' => [
        'fetch_success' => 'Board groups retrieved.',
        'created' => 'Board group created.',
        'updated' => 'Board group updated.',
        'deleted' => 'Board group deleted. Boards and posts are kept.',
        'reordered' => 'Board group order saved.',
        'access_saved' => 'Access list saved.',
        'admins_saved' => 'Group admins saved.',
        'escalation_denied' => 'You cannot grant permissions wider than your own. Only admins holding every permission of the boards can assign group admins or add boards to a group.',
        'boards_escalation_denied' => 'You cannot add the ":board" board to this group because you do not hold every permission of that board. Adding a board delegates all of its permissions to the group admins, so only admins holding them all can do it. Nothing was saved.',
        'board_copy_in_progress' => 'Posts are still being copied into the ":board" board. You can change or delete its group after the copy finishes.',
        'reorder_forbidden' => 'Only admins with full-scope group update permission can change the group order.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Board Messages
    |--------------------------------------------------------------------------
    */

    // Board post template messages
    'post_templates' => [
        'list_success' => 'Templates retrieved.',
        'create_success' => 'Template added.',
        'update_success' => 'Template saved.',
        'delete_success' => 'Template deleted.',
        'not_found' => 'Template not found.',
    ],

    // Board operation messages
    'boards' => [
        // 글 포함 복사(1.3.3)
        'copy_with_posts_denied' => 'You cannot copy post data because you do not have full view permission on the source board',
        'copy_summary_retrieved' => 'Retrieved the size of the source board.',
        'copy_jobs_retrieved' => 'Retrieved board copy jobs.',
        'copy_job_dismissed' => 'Dismissed the copy failure notice.',
        'copy_job_not_found' => 'Copy job not found.',
        'copy_in_progress' => 'Posts are still being copied into this board. It cannot be edited until the copy finishes.',
        'copy_in_progress_delete' => 'Posts are still being copied into this board. It cannot be deleted until the copy finishes.',
        'copy_in_progress_copy' => 'Posts are still being copied into this board. You can copy it once that finishes.',
        'copy_failed' => 'Copying ":name" failed: :reason The copied board and its files were deleted.',
        'copy_failed_left_behind' => 'Copying ":name" failed: :reason The copied board could not be deleted. Delete it from the list.',
        'copy_failed_reasons' => [
            'source_deleted' => 'The source board was deleted.',
            'stalled' => 'Copying stopped because it made no progress for over 30 minutes. Check that the queue worker is running.',
            'copy_error' => 'An error occurred while copying (a file could not be copied).',
            'queue_error' => 'The copy job could not be started. Check the queue settings.',
        ],
        'reorder_success' => 'Board order saved.',
        'reorder_failed' => 'Failed to save the board order.',
        'not_found' => 'Board not found.',
        'already_exists' => 'Board slug already exists.',
        'has_posts' => 'Cannot delete board with posts.',
        'fetch_success' => 'Board information retrieved.',
        'fetch_failed' => 'Failed to retrieve boards.',
        'create_success' => 'Board has been created.',
        'update_success' => 'Board has been updated.',
        'delete_success' => 'Board has been deleted.',
        'copy_success' => 'Board has been copied.',
        'bulk_members_success' => 'Updated member lists of :count board. (:skipped skipped, :unchanged unchanged)|Updated member lists of :count boards. (:skipped skipped, :unchanged unchanged)',
        'bulk_members_failed' => 'Failed to assign board managers/staff in bulk.',
        'config_retrieved' => 'Board configuration retrieved.',
        'types_retrieved' => 'Board types retrieved.',
        'form_data_retrieved' => 'Board form data retrieved.',
        'form_data_failed' => 'Failed to retrieve board form data.',
        'copy_data_retrieved' => 'Board copy data retrieved.',
        'create_failed' => 'Failed to create board.',
        'update_failed' => 'Failed to update board.',
        'delete_failed' => 'Failed to delete board.',
        'table_creation_failed' => 'Failed to create board tables.',
        'validation_failed' => 'Validation failed.',
        'menu_added_success' => 'Added to admin menu.',
        'menu_add_failed' => 'Failed to add to menu.',
        'menu_already_exists' => 'Menu already exists.',
        'menu_name_suffix' => 'Board',
        'module_not_found' => 'Board module not found.',
        'error_404' => 'Board not found: :slug',
    ],

    // Post operation messages
    'post' => [
        'not_found' => 'Post not found.',
        'permission_denied' => 'You do not have permission for this post.',
        'secret_password_required' => 'Secret post password is required.',
        'secret_password_incorrect' => 'Secret post password is incorrect.',
        // Secret post filtering messages
        'secret_post_content' => 'This is a secret post. Please enter the password to view the content.',
        'secret_post_title' => 'Secret post',
        'deleted_post_title' => 'Deleted post',
        'deleted_post_content' => 'This post has been deleted.',
        'blinded_post_content' => 'This post has been blinded by administrator.',
        // Post type labels
        'notice' => 'Notice',
        'reply' => 'Reply',
        // Action labels (for action_logs)
        'action' => [
            'blind' => 'Blinded',
            'delete' => 'Deleted',
            'restore' => 'Restored',
        ],
    ],

    // Posts management messages (admin)
    'users' => [
        'profile_private' => 'This member has not made their profile public.',
    ],
    'posts' => [
        'fetch_success' => 'Posts retrieved.',
        'fetch_failed' => 'Failed to retrieve posts.',
        'form_data_retrieved' => 'Post form data retrieved.',
        'form_data_failed' => 'Failed to retrieve post form data.',
        'form_meta_retrieved' => 'Post form meta data retrieved.',
        'form_meta_failed' => 'Failed to retrieve post form meta data.',
        'create_success' => 'Post has been created.',
        'create_failed' => 'Failed to create post.',
        'update_success' => 'Post has been updated.',
        'update_failed' => 'Failed to update post.',
        'delete_success' => 'Post has been deleted.',
        'delete_failed' => 'Failed to delete post.',
        'blind_success' => 'Post has been blinded.',
        'blind_failed' => 'Failed to blind post.',
        'blind_deleted_not_allowed' => 'A deleted post cannot be blinded. Restore it first, then blind it.',
        'restore_success' => 'Post has been restored.',
        'restore_failed' => 'Failed to restore post.',
        'blinded_post_access_denied' => 'This post has been blinded.',
        'deleted_post_access_denied' => 'This post has been deleted.',
        'secret_post_access_denied' => 'You do not have permission to view this secret post.',
        'guest_read_not_allowed' => 'Guest reading is not allowed on this board.',
        'guest_write_not_allowed' => 'Guest posting is not allowed on this board.',
        'file_upload_not_allowed' => 'File upload is not allowed on this board.',
        'guest_upload_not_allowed' => 'Guest file upload is not allowed on this board.',
        'secret_post_not_allowed' => 'Secret posts are not available on this board.',
        'modify_permission_denied' => 'You do not have permission to modify this post.',
        // Comment count lock — attachment and inline image additions use the edit threshold too
        'comment_lock_modify_denied' => 'This post has :count comment, so it can no longer be edited (locked at :threshold or more).|This post has :count comments, so it can no longer be edited (locked at :threshold or more).',
        'comment_lock_delete_denied' => 'This post has :count comment, so it can no longer be deleted (locked at :threshold or more).|This post has :count comments, so it can no longer be deleted (locked at :threshold or more).',
        'delete_permission_denied' => 'You do not have permission to delete this post.',
        'error_404' => 'Post not found.',
        // Password verification messages
        'password_verified' => 'Password verified successfully.',
        'password_verify_failed' => 'Failed to verify password.',
        'password_required' => 'Please enter the password.',
        'password_incorrect' => 'The password is incorrect.',
        'password_verify_not_allowed' => 'Password verification is not available for member posts.',
        'no_password_set' => 'No password has been set for this post.',
        'thread_password_verified' => 'Original post password verified.',
        'thread_password_not_applicable' => 'This reply cannot be opened with an original post password.',
    ],

    // Comment operation messages
    'comment' => [
        'not_found' => 'Comment not found.',
        'permission_denied' => 'You do not have permission for this comment.',
        'create_success' => 'Comment has been created.',
        'create_failed' => 'Failed to create comment.',
        'update_success' => 'Comment has been updated.',
        'update_failed' => 'Failed to update comment.',
        'delete_success' => 'Comment has been deleted.',
        'delete_failed' => 'Failed to delete comment.',
        'update_forbidden' => 'You do not have permission to update this comment.',
        'delete_forbidden' => 'You do not have permission to delete this comment.',
        'blind_success' => 'Comment has been blinded.',
        'blind_failed' => 'Failed to blind comment.',
        'blind_deleted_not_allowed' => 'A deleted comment cannot be blinded. Restore it first, then blind it.',
        'restore_parent_deleted' => 'The post this comment belongs to is deleted. Restore the post first.',
        'restore_success' => 'Comment has been restored.',
        'restore_failed' => 'Failed to restore comment.',
        'blinded_comment_content' => 'This comment has been hidden according to the community guidelines.',
        'deleted_comment_content' => 'This comment has been deleted.',
        // Guest comment password verification
        'not_guest_comment' => 'This is not a guest comment.',
        'invalid_password' => 'The password does not match.',
        'password_verified' => 'Password verified.',
        'verify_password_failed' => 'Failed to verify the password.',
        // Comment availability
        'post_blinded' => 'You cannot comment on a blinded post.',
        'post_deleted' => 'You cannot comment on a deleted post.',
        'post_secret' => 'You cannot comment on a secret post you are not allowed to view.',
    ],

    // Reaction (recommend/not recommend) messages
    'reaction' => [
        'list_success' => 'Reaction types have been retrieved.',
        'add_success' => 'Your reaction has been added.',
        'change_success' => 'Your reaction has been changed.',
        'remove_success' => 'Your reaction has been removed.',
        'failed' => 'Failed to process the reaction.',
        'disabled' => 'Reactions are disabled for this board.',
        'inactive_type' => 'This reaction type is not available on this board.',
        'self_post' => 'You cannot react to your own post.',
        'secret_denied' => 'You cannot react to a secret post you are not allowed to view.',
        'login_required' => 'You need to sign in to use this feature.',
        'target_unavailable' => 'You cannot react to a deleted or hidden target.',
        'self_comment' => 'You cannot react to your own comment.',
        'retrieved' => 'Reactions retrieved successfully.',
        'retrieve_failed' => 'Failed to retrieve reactions.',
        'removed' => 'The reaction has been removed.',
        'bulk_removed' => ':count reaction has been removed.|:count reactions have been removed.',
        'not_found' => 'Reaction not found.',
        'delete_failed' => 'Failed to remove the reaction.',
        'admin' => [
            'retrieved' => 'Reactions retrieved successfully.',
            'retrieve_failed' => 'Failed to retrieve reactions.',
            'removed' => 'The reaction has been deleted.',
            'bulk_removed' => ':count reaction has been deleted.|:count reactions have been deleted.',
            'bulk_delete_failed' => 'Failed to delete reactions in bulk.',
            'permission_denied' => 'You do not have permission to manage reactions.',
        ],
    ],

    'reaction_type' => [
        'in_use' => 'This type has :count reaction and cannot be deleted (:name). You can only deactivate it.|This type has :count reactions and cannot be deleted (:name). You can only deactivate it.',
        'code_taken' => 'This code is already in use.',
        'icon_upload_success' => 'The icon has been uploaded.',
        'icon_upload_failed' => 'Failed to upload the icon.',
        'icon_deleted' => 'The icon has been deleted.',
        'icon_delete_failed' => 'Failed to delete the icon.',
        'icon_not_found' => 'Icon not found.',
    ],

    'report' => [
        'my_retrieved' => 'Your reports have been retrieved.',
        'my_retrieve_failed' => 'Failed to retrieve your reports.',
        'cancelled' => 'The report has been cancelled.',
        'cancel_failed' => 'Failed to cancel the report.',
        'cancel_not_allowed' => 'Reports can only be cancelled while pending (current: :status).',
        'log_not_found' => 'Report not found.',
    ],

    // Additional comment messages
    'comments' => [
        'comments_disabled' => 'Comments are disabled for this board.',
        'index_success' => 'Comments retrieved.',
        'index_failed' => 'Failed to retrieve comments.',
    ],

    // Attachment operation messages
    'content_media' => [
        'upload_success' => 'Content media uploaded.',
        'upload_failed' => 'Failed to upload content media.',
        'target_success' => 'Content media upload settings retrieved.',
    ],

    // Post link click counting
    'links' => [
        'click_recorded' => 'The link click was recorded.',
        'not_found' => 'The link could not be found.',
        'forbidden' => 'You do not have permission to view this link.',
    ],

    'attachment' => [
        'uploaded' => 'File has been uploaded.',
        'upload_success' => 'File has been uploaded.',
        'upload_failed' => 'Failed to upload file.',
        'upload_disabled' => 'File upload is disabled for this board.',
        'deleted' => 'File has been deleted.',
        'delete_success' => 'File has been deleted.',
        'delete_failed' => 'Failed to delete file.',
        'delete_forbidden' => 'You do not have permission to delete this file.',
        'not_found' => 'File not found.',
        'file_not_found' => 'File not found.',
        'download_started' => 'File download has started.',
        'download_failed' => 'Failed to download file.',
        'permission_denied' => 'You do not have permission for this file.',
        'not_image' => 'Only image files can be previewed.',
        'preview_failed' => 'Failed to preview the image.',
        'reorder_success' => 'Attachment order has been updated.',
        'reorder_failed' => 'Failed to update attachment order.',
        // Source name in Settings > Upload "Generate thumbnails for existing images"
        'thumbnail_source' => 'Board attachment and content images',
    ],

    // Permission messages (Role-Permission System)
    'permission' => [
        // General permission messages
        'denied' => 'Access denied.',
        'insufficient_permission' => 'Insufficient permission.',
        'login_required' => 'Login is required for this action.',

        // Post permissions
        'posts_read_denied' => 'You do not have permission to read this post',
        'posts_list_denied' => 'You do not have permission to view the post list.',
        'posts_write_denied' => 'You do not have permission to create posts.',
        'posts_update_denied' => 'You do not have permission to update posts.',
        'posts_delete_denied' => 'You do not have permission to delete posts.',
        'posts_manage_others_denied' => 'You do not have permission to manage others\' posts.',
        'posts_secret_read_denied' => 'You do not have permission to view secret posts.',
        'notice_denied' => 'You do not have permission to mark posts as notice.',

        // Comment permissions
        'comments_read_denied' => 'You do not have permission to view comments.',
        'comments_write_denied' => 'You do not have permission to create comments.',
        'comments_update_denied' => 'You do not have permission to update comments.',
        'comments_delete_denied' => 'You do not have permission to delete comments.',
        'comments_manage_others_denied' => 'You do not have permission to manage others\' comments.',

        // Attachment permissions
        'attachments_upload_denied' => 'You do not have permission to upload files.',
        'attachments_download_denied' => 'You do not have permission to download files.',

        // Board management permissions (module level)
        'boards_read_denied' => 'You do not have permission to view boards.',
        'boards_create_denied' => 'You do not have permission to create boards.',
        'boards_update_denied' => 'You do not have permission to update boards.',
        'boards_delete_denied' => 'You do not have permission to delete boards.',

        // Report management permissions (module level)
        'reports_view_denied' => 'You do not have permission to view reports.',
        'reports_manage_denied' => 'You do not have permission to manage reports.',
    ],

    // Confirmation messages
    'confirm' => [
        'delete_board' => 'Are you sure you want to delete this board? This action cannot be undone.',
        'delete_post' => 'Are you sure you want to delete this post?',
        'delete_comment' => 'Are you sure you want to delete this comment?',
        'delete_attachment' => 'Are you sure you want to delete this file?',
    ],

    // Info messages
    'info' => [
        'no_posts' => 'No posts found.',
        'no_comments' => 'No comments found.',
        'no_attachments' => 'No attachments found.',
        'login_required' => 'Login is required.',
        'secret_post' => 'This is a secret post.',
        'deleted_post' => 'This post has been deleted.',
        'deleted_comment' => 'This comment has been deleted.',
    ],

    // Error messages
    'error' => [
        'unexpected' => 'An unexpected error occurred.',
        'table_creation_failed' => 'Failed to create board table.',
        'table_deletion_failed' => 'Failed to delete board table.',
    ],

    // Exception messages
    'errors' => [
        'table_creation_failed' => 'Failed to create board table (:table): :error',
        'category_in_use' => 'Category :category is in use by :count post.|Category :category is in use by :count posts.',
        'board_not_found' => 'Board not found.',
        'attachment_limit_exceeded' => 'You can attach up to :limit file. (requested: :attempted)|You can attach up to :limit files. (requested: :attempted)',
        'post_not_found' => 'Post not found.',
        'permission_denied' => 'Permission denied.',
        'validation_failed' => 'Validation failed.',
        'duplicate_report' => 'You have already reported this content.',
        'operation_failed' => 'An error occurred while processing the operation.',
    ],

    // Warning messages
    'warnings' => [
        'category_removal_attempted' => 'Attempted to remove category in use.',
    ],

    // Report operation messages
    'reports' => [
        'permission_denied' => 'You do not have permission to view reports.',
        'fetch_success' => 'Reports retrieved.',
        'fetch_failed' => 'Failed to retrieve reports.',
        'show_success' => 'Report details retrieved.',
        'show_failed' => 'Failed to retrieve report details.',
        'not_found' => 'Report not found.',
        'no_reports_selected' => 'No reports selected.',
        'status_counts_success' => 'Status counts retrieved.',
        'status_counts_failed' => 'Failed to retrieve status counts.',
        'status_updated' => 'Report status has been updated.',
        'status_update_failed' => 'Failed to update report status.',
        'bulk_status_updated' => 'Selected reports status has been updated.',
        'bulk_status_updated_with_count' => 'Changed :count report to :status.|Changed :count reports to :status.',
        'manual_blind_restored_notice' => ':count manually blinded item was also restored.|:count manually blinded items were also restored.',
        'bulk_status_update_failed' => 'Failed to update bulk status.',
        'bulk_status_change_blocked' => 'Some reports cannot be changed to the selected status.',
        'delete_failed' => 'Failed to delete report.',
        'delete_success' => 'Report has been deleted.',
        'create_failed' => 'Failed to submit report.',
        'create_success' => 'Report has been submitted.',
        'duplicate_report' => 'You have already reported this content.',
        'report_disabled' => 'Report feature is disabled for this board.',
        'target_not_reportable' => 'This content cannot be reported.',
        'cannot_report_own' => 'You cannot report your own content.',
        'post_not_found' => 'Post not found.',
        'comment_not_found' => 'Comment not found.',
        'error_404' => 'Report not found.',
        'cannot_change_to_same_status' => 'Already in this status.',
        'invalid_status_transition_with_labels' => 'Cannot change from :from to :to.',
        'cannot_change_deleted_status' => 'Cannot change status of permanently deleted reports.',
        // Report undo messages
        'undo_success' => 'Status change has been undone.',
        'undo_failed' => 'Failed to undo status change.',
        'no_history_to_undo' => 'No history available to undo.',
        'already_undone' => 'This action has already been undone.',
        'undo_reason' => 'Restored from :from to :to',
        // Report reason format
        'reason_count_format' => '{reason} {count}',
        'reason_others_format' => '+ {count} more',
        // Content status change reasons by report processing
        'restore_by_report' => 'Restored by report processing',
        'blind_by_report' => 'Blinded by report processing',
        'blind_by_auto_hide' => 'Automatically blinded due to accumulated reports.',
        // Modal notice messages
        'blinded_will_be_public' => '{count} blinded item will be made public.|{count} blinded items will be made public.',
        'already_reported' => 'You have already reported this content.',
    ],

    // Scrap (bookmark) messages
    'scrap' => [
        'added' => 'Post scrapped.',
        'removed' => 'Scrap removed.',
        'toggle_failed' => 'Failed to process scrap.',
        'retrieved' => 'Scrap list retrieved.',
        'retrieve_failed' => 'Failed to retrieve scrap list.',
        'delete_failed' => 'Failed to delete scrap.',
        'not_found' => 'Scrap not found.',
        'scrap_disabled' => 'Scrap is disabled for this board.',
        'post_not_found' => 'Post not found.',
        'content_locked' => "You can't scrap a post whose content you can't view.",
        'bulk_removed' => ':count scrap removed.|:count scraps removed.',
        'admin' => [
            'retrieved' => 'Scrap list retrieved.',
            'retrieve_failed' => 'Failed to retrieve scrap list.',
            'removed' => 'Scrap deleted.',
            'bulk_removed' => ':count scrap deleted.|:count scraps deleted.',
            'bulk_delete_failed' => 'Failed to delete scraps in bulk.',
            'permission_denied' => 'You do not have permission to manage scraps.',
        ],
    ],

    // Post bulk action messages
    'posts_bulk' => [
        'delete_success' => ':count post deleted. (:skipped skipped)|:count posts deleted. (:skipped skipped)',
        'blind_success' => ':count post blinded. (:skipped skipped)|:count posts blinded. (:skipped skipped)',
        'restore_success' => ':count post restored. (:skipped skipped)|:count posts restored. (:skipped skipped)',
        'action_failed' => 'Failed to process posts in bulk.',
        // Reasons for skipped items — shown per post in the bulk result dialog
        'skip_reasons' => [
            'already_deleted' => 'Already deleted',
            'has_replies' => 'Has replies (the reply deletion policy blocks deleting it)',
            'already_blinded' => 'Already blinded',
            'already_published' => 'Already published',
            'not_found' => 'Post not found in this board',
            'unknown_action' => 'Unknown action',
            'error' => 'An error occurred while processing',
        ],
    ],

    // Post move/copy messages
    'posts_relocate' => [
        'targets_success' => 'Target boards retrieved.',
        'preflight_success' => 'Move/copy check completed.',
        'move_success' => 'Moved :count post. (:skipped skipped)|Moved :count posts. (:skipped skipped)',
        'copy_success' => 'Copied :count post. (:skipped skipped)|Copied :count posts. (:skipped skipped)',
        // Reasons shown per post in the move/copy dialog and the result dialog
        'skip_reasons' => [
            'not_found' => 'Not found on this board',
            'reply_only' => 'A reply cannot be moved or copied on its own (select the original post)',
            'secret_not_allowed' => 'The target board does not allow secret posts',
            'deleted' => 'Deleted posts cannot be copied',
            'blocked' => 'Linked to another feature',
            'error' => 'Error while processing',
        ],
        // Mismatches with the target board settings — reported only, posts are processed as they are
        'warnings' => [
            'attachment_count_exceeded' => 'Posts over the attachment limit (:max) — kept as they are',
            'attachment_size_exceeded' => 'Posts with a file over the size limit (:maxMB) — kept as they are',
            'attachment_extension_not_allowed' => 'Posts with a file type the target board does not accept — kept as they are',
            'file_upload_disabled' => 'The target board does not use attachments — existing files stay',
            'comments_disabled' => 'The target board does not use comments — comments will not be shown',
            'replies_disabled' => 'The target board does not use replies — existing replies stay',
            'reply_depth_exceeded' => 'Replies deeper than the target board allows — kept as they are',
            'links_disabled' => 'The target board does not use links — links will not be shown',
            'title_length' => 'Posts whose title length does not fit the target board — kept as they are',
            'content_length' => 'Posts whose content length does not fit the target board — kept as they are',
            'secret_forced' => 'Every post on the target board is secret — they will become secret posts',
            'category_missing' => 'Posts using a category the target board does not have',
            'fields_unavailable' => 'Posts with extra fields the target board does not have — those values will not be shown',
            'reactions_disabled' => 'The target board does not use reactions — reactions will not be shown',
            'scraps_disabled' => 'The target board does not use scraps — existing scraps stay',
            'reports_disabled' => 'The target board does not use reports — report history stays',
        ],
    ],

    // Board type management messages
    'board_type' => [
        'list' => 'Board types retrieved.',
        'created' => 'Board type has been created.',
        'updated' => 'Board type has been updated.',
        'deleted' => 'Board type has been deleted.',
        'not_found' => 'Board type not found.',
        'delete_in_use' => 'Cannot delete board type in use by :count board.|Cannot delete board type in use by :count boards.',
        'delete_is_default' => 'Cannot delete the default board type.',
    ],

    // User activities messages
    // RSS feed
    'feed' => [
        'combined_description' => 'New posts from the boards on this site.',
    ],

    // New posts list (shared response messages for user and admin screens)
    'board_new' => [
        'fetch_success' => 'Fetched the new posts list.',
        'fetch_failed' => 'Failed to fetch the new posts list.',
        'delete_success' => 'Deleted the selected posts and comments.',
        'delete_failed' => 'Failed to delete the selected posts and comments.',
    ],

    'user_activities' => [
        'fetch_success' => 'User activities fetched successfully.',
        'fetch_failed' => 'Failed to fetch user activities.',
        'stats_success' => 'Activity statistics fetched successfully.',
        'stats_failed' => 'Failed to fetch activity statistics.',
    ],

    // Board settings messages
    //
    // Referenced by BoardSettingsController via ResponseHelper::moduleSuccess/moduleError.
    // If these exist only in the frontend language pack, __() cannot resolve them and the raw
    // key leaks into the API response message.
    'settings' => [
        'fetch_success' => 'Settings loaded successfully.',
        'fetch_failed' => 'Failed to load settings.',
        'save_success' => 'Settings saved successfully.',
        'save_failed' => 'Failed to save settings.',
        'save_error' => 'An error occurred while saving settings.',
        'bulk_apply_success' => 'Settings applied to :count board.|Settings applied to :count boards.',
        'bulk_apply_aborted' => 'An error occurred during bulk apply. All changes have been rolled back.',
        'bulk_apply_failed' => 'Failed to bulk apply settings.',
        'clear_cache_success' => 'Settings cache cleared successfully.',
        'clear_cache_error' => 'An error occurred while clearing settings cache.',
    ],

    // Table related messages
    'invalid_slug_format' => 'Invalid slug format. Must start with lowercase letter and contain only lowercase letters, numbers, and hyphens. (slug: :slug)',
    'invalid_slug_length' => 'Invalid slug length. Must be between 1-50 characters. (slug: :slug)',
    'table_already_exists' => 'Table already exists. (table: :table)',
    'posts_table_not_found' => 'Posts table not found. (table: :table)',
    'table_creation_failed' => 'Failed to create table. (table: :table, error: :error)',
    'table_drop_failed' => 'Failed to drop table. (slug: :slug, error: :error)',

    // Common
    'common' => [
        'guest' => 'Guest',
        // Display name when the processor is the system (automated)
        'system' => 'System',
        'status' => [
            'published' => 'Published',
            'blinded' => 'Blinded',
            'deleted' => 'Deleted',
        ],
        'blind_type' => [
            'auto' => 'Auto',
            'manual' => 'Manual',
        ],
        // Display convention for FormatsBoardDate — shared across post/comment lists, dashboard captions.
        // Counted phrases are read with trans_choice: singular|plural.
        'relative_time' => [
            'just_now' => 'just now',
            'minutes_ago' => ':count minute ago|:count minutes ago',
            'hours_ago' => ':count hour ago|:count hours ago',
            'days_ago' => ':count day ago|:count days ago',
            'months_ago' => ':count month ago|:count months ago',
            'years_ago' => ':count year ago|:count years ago',
        ],
    ],
    'inquiry' => [
        'default_title' => 'Product Inquiry',
        // 이커머스 문의 연동 훅(sirsoft-ecommerce.inquiry.*)에 답할 때 게시판이 던지는 실패 사유
        'board_changed' => 'The board configuration has changed and the post could not be found. Please contact the administrator.',
        'update_failed' => 'Failed to update inquiry.',
        'delete_failed' => 'Failed to delete inquiry.',
        'reply_not_found' => 'Reply not found.',
        'reply_update_failed' => 'Failed to update reply.',
        'reply_delete_failed' => 'Failed to delete reply.',
    ],
    // 개인정보 보유기간 처리 — 코어 보유기간 커맨드·미리보기가 핸들러 이름으로 쓴다
    'privacy_retention' => [
        'target_columns' => [
            'title' => 'Title',
            'author' => 'Author',
            'board' => 'Board · Type',
            'created_at' => 'Written on',
        ],
        'target_kinds' => [
            'post' => 'Post',
            'comment' => 'Comment',
        ],
        'handlers' => [
            'ip' => 'Board author IP addresses',
            'guest' => 'Board guest author information',
        ],
    ],
    'dashboard' => [
        'fetch_success' => 'Dashboard data retrieved successfully.',
    ],
    // Relation names for the "related user" recipient rule — shown on the notification settings screen instead of keys.
    'notification_relations' => [
        'post_author' => 'Post author',
        'parent_comment_author' => 'Parent comment author',
        'original_post_author' => 'Original post author',
        'board_managers' => 'Board managers',
        'board_group_managers' => 'Group admins',
    ],
    // Notification template editor "Available variables" descriptions — common: default per variable key, by_type: variables whose meaning differs for that notification. Missing keys fall back to the declared string.
    // 알림 본문 가림(1.3.3 S19) — 받는 사람이 글·댓글을 읽을 수 없을 때 댓글 내용 자리에 싣는다
    'notification_content_hidden' => '(The comment is not shown because you do not have permission to read the post.)',

    // 받는 사람이 목록을 볼 수 없을 때 글 제목 자리(1.3.3 S19)
    'notification_title_hidden' => 'a post',

    'notification_variables' => [
        'common' => [
            'name' => 'Recipient name',
            'app_name' => 'Site name',
            'board_name' => 'Board name',
            'post_title' => 'Post title',
            'comment_author' => 'Comment author',
            'comment_content' => 'Comment content (200 characters)',
            'post_url' => 'Post URL',
            'site_url' => 'Site URL',
            'action_type' => 'Action type (blind/delete/restore)',
            'target_type' => 'Action target (post/comment)',
            'post_author' => 'Post author',
            'reason_type' => 'Report reason',
            'report_url' => 'Report management page URL',
        ],
        'by_type' => [
            'reply_comment' => [
                'comment_author' => 'Reply author',
                'comment_content' => 'Reply content (200 characters)',
            ],
            'new_post_admin' => [
                'name' => 'Recipient name (administrator)',
            ],
            'report_received_admin' => [
                'post_title' => 'Title of the reported post',
                'target_type' => 'Reported item type (post/comment)',
            ],
        ],
    ],
    // Console command output
    'console' => [
        'playwright_seed' => [
            'cli_only' => 'This command can only be run from the CLI.',
            'bypass_required' => 'The G7_PLAYWRIGHT_BYPASS=1 environment variable is required.',
        ],
        'seed_board_posts' => [
            'invalid_tag' => '--tag must be 1-40 lowercase letters, digits, or hyphens (required for seeding).',
        ],
        'aggregate_stats' => [
            'done' => 'Board stats aggregation complete (days covered: :days, rows updated: :rows)',
            'dry_run_header' => 'Aggregation target (days covered: :days, not saved):',
            'headers' => [
                'date' => 'Date',
                'posts' => 'Posts',
                'comments' => 'Comments',
            ],
        ],
        'prune_attachments' => [
            'temp_retention_disabled' => 'Temporary attachment cleanup was skipped because the temporary attachment retention period is less than 1 day.',
            'temp_dry_run' => 'Unlinked temporary attachments past retention (days: :days): :count',
            'temp_done' => 'Deleted :deleted of :scanned temporary attachments past retention (days: :days). (Failed: :failed)',
            'purge_disabled' => 'Permanent cleanup of deleted attachments is turned off, so it was not run. (attachment_settings.purge_enabled = false)',
            'purge_retention_disabled' => 'Permanent cleanup was skipped because the deleted attachment retention period is less than 1 day.',
            'purge_dry_run' => 'Deleted attachments past retention (days: :days): :count',
            'purge_done' => 'Permanently deleted :deleted of :scanned deleted attachments past retention (days: :days). (Failed: :failed)',
        ],
        'recount' => [
            'headers' => [
                'board' => 'Board',
                'posts' => 'Posts',
                'comments' => 'Comments',
            ],
            'dry_run_done' => 'Boards checked: :total · would change: :changed (nothing was saved).',
            'done' => 'Boards checked: :total · corrected: :changed.',
        ],
        'new_prune' => [
            'retention_disabled' => 'New posts retention is set to keep forever (0), so there is nothing to delete.',
            'dry_run' => 'New posts rows past retention (days: :days): :count (nothing was saved)',
            'done' => 'Deleted new posts rows past retention (days: :days): :count',
        ],
    ],
    // Board module seeder console output
    'seeders' => [
        'board_permission_name' => [
            'synced' => 'Synced :count board permission names.',
        ],
        'issue162_measure' => [
            'guard' => 'The browser measurement seeder runs only from the CLI with G7_PLAYWRIGHT_BYPASS=1.',
            'member' => '  Member :email / :password',
            'board_exists' => '  - :slug already exists',
            'board_created' => '  - :slug created',
            'posts' => '  - Sample posts ready: :count (guest password of newly created posts: :password)',
            'media_posts' => '  - Content media sample posts created: :count (guest password: :password)',
            'done' => 'Browser measurement data is ready',
            'cleanup_done' => 'Browser measurement data cleaned up — :counts',
        ],
        'activity_log_sample' => [
            'skip_no_admin' => 'No admin user found; skipping the board activity log seeder.',
            'skip_no_boards' => 'No sample boards; skipping board activity logs.',
            'done' => 'Board activity logs created: :count',
            'cleaned' => 'Previous sample report activity logs cleaned up (marked rows only): :count',
            'unmarked_kept' => 'Unmarked board activity logs kept as production logs: :count (samples created by earlier seeder versions have no marker either, so they are not cleaned up).',
        ],
        'board_reaction_type' => [
            'synced' => 'Synced reaction type \':code\' (user edits preserved).',
            'created' => 'Created reaction type \':code\'.',
        ],
        'board_type' => [
            'synced' => 'Synced board type \':slug\' (user edits preserved).',
            'created' => 'Created board type \':slug\'.',
        ],
        'database' => [
            'start' => 'Board module seeders started',
            'install_types' => '[Install] Creating board types / reaction types',
            'sample_start' => 'Running board sample seeders',
            'steps' => [
                'boards' => 'Creating sample boards',
                'posts' => 'Creating sample posts/comments',
                'reactions_scraps' => 'Creating sample reactions/scraps',
                'reports' => 'Creating sample reports',
                'notification_logs' => 'Creating sample notification delivery history',
                'identity_logs' => 'Creating sample identity verification history',
                'activity_logs' => 'Creating sample activity logs',
            ],
            'done' => 'Board module seeders finished!',
        ],
        'board_sample' => [
            'start' => 'Creating sample board data...',
            'no_admin_role_user' => 'No user has the admin role. board_manager_ids will be empty.',
            'exists_skip' => 'Board :slug already exists. Skipping.',
            'created' => 'Created board :slug (including table and permissions)',
            'failed' => 'Failed to create board :slug: :error',
            'done' => 'Sample board data created: :count',
        ],
        'identity_verification_log' => [
            'scope_label' => 'Board',
        ],
        'notification_log' => [
            'scope_label' => 'Board',
        ],
        'post_sample' => [
            'start' => 'Creating sample post/comment data...',
            'stats_aggregated' => 'Dashboard aggregates (board_stats) refreshed (days covered: :days)',
            'stats_failed' => 'Dashboard aggregation failed (seeding continues): :error',
            'no_active_users' => 'No active members. Run DummyUserSeeder first.',
            'users_count' => 'Members used for posts/comments: :count',
            'admin_user' => 'Admin: :name (ID: :id)',
            'step_user' => 'Staff: :name (ID: :id)',
            'scaling' => 'Post count scaling: default :base → requested :requested (ratio: :ratio)',
            'board_start' => 'Processing board :slug',
            'board_done' => 'Finished board :slug (posts :posts, reply posts :replies, comments :comments)',
            'board_error' => 'Error while processing board :slug: :error',
            'done' => 'Sample post/comment data created — totals (posts :posts, reply posts :replies, comments :comments)',
            'counts_syncing' => 'Syncing denormalized count columns...',
            'counts_synced' => 'Post, comment, and board count columns updated',
            'images_creating' => 'Creating sample image files...',
            'images_skipped_no_gd' => 'The PHP gd extension is not available — continuing without sample images and attachments.',
            'image_created' => 'Sample image #:index: :path',
            'posts_exist_skip' => 'Board :slug already has posts (:count). Skipping.',
            'board_summary' => ':slug: created (posts :posts, reply posts :replies, comments :comments)',
            'badge_creating' => ':slug: creating posts that cover every badge case...',
            'badge_done' => ':slug: badge-case posts created (posts :posts, replies :replies)',
            'attachment_failed' => 'Failed to create attachment record (Post :post_id): :error',
        ],
        'reaction_scrap_sample' => [
            'start' => 'Creating sample reaction/scrap data...',
            'skip_no_boards' => 'No sample boards; skipping reaction/scrap samples.',
            'skip_exists' => 'Sample boards already have reactions/scraps. Skipping.',
            'skip_few_users' => 'At least 2 active members are required. Skipping reaction/scrap samples.',
            'done' => 'Sample reactions/scraps created (reactions :reactions, scraps :scraps; reaction_counts/scrap_count recalculated)',
        ],
        'report_sample' => [
            'start' => 'Creating sample report data...',
            'skip_no_posts' => 'No sample posts were created in this run; skipping report samples (previous sample reports are left as they are).',
            'no_boards' => 'No sample board has reporting enabled.',
            'few_users' => 'At least 2 active members are required. Run DummyUserSeeder first.',
            'done' => 'Report cases created: :count',
            'status_distribution' => 'Distribution by status (samples):',
            'status_count' => ':status: :count',
            'cleaned' => 'Previous sample reports cleaned up (marked cases only): :count',
            'unmarked_kept' => 'Unmarked reports kept as production data: :count (samples created by earlier seeder versions have no marker either, so they are not cleaned up).',
            'guest_start' => 'Creating report data for guest-authored content...',
            'guest_done' => 'Report cases for guest-authored content created: :count',
            'multi_start' => 'Creating multi-reporter cases...',
            'target_reporters' => '[:slug] :type #:id: reporters: :count',
            'multi_done' => 'Multi-reporter cases created: :count',
            'bulk_start' => 'Creating mass-reporter cases...',
            'bulk_no_targets' => 'No posts or comments are left to build mass-reporter cases on.',
            'bulk_done' => 'Mass-reporter cases created: :count (auto-blind threshold — reporters: :threshold)',
            'resubmit_start' => 'Creating re-submitted cases...',
            'scenario_labels' => [
                'a' => 'Re-submitted after rejection (current: pending)',
                'b' => 'Re-submitted after rejection, then rejected again',
                'c' => 'Re-submitted after suspension (current: pending)',
                'd' => 'Suspended after re-submission',
            ],
            'scenario_no_target' => 'Scenario :key: no target (skipped)',
            'scenario_created' => 'Scenario :key [:slug] :type #:id: :label',
            'scenario_e' => 'Scenario E: creating report cases left behind after board deletion',
            'resubmit_done' => 'Re-submitted/special cases created: :count',
        ],
        // Image thumbnail measure seeders (Sample\ThumbnailMeasureSeeder, ThumbnailMeasureCleanupSeeder)
        'thumbnail_measure' => [
            'start' => 'Creating board thumbnail measure data.',
            'done' => 'Board thumbnail measure data created.',
            'cleanup_start' => 'Cleaning up board thumbnail measure data.',
            'cleanup_done' => 'Board thumbnail measure data cleaned up.',
            'previous_removed' => 'Removed board measure data from the previous run: :counts',
            'data_title' => 'Board measure data',
            'data_headers' => [
                'board' => 'Board',
                'kind' => 'Kind',
                'post_id' => 'Post ID',
                'attachment_id' => 'Attachment ID',
                'hash' => 'Hash',
                'mime' => 'MIME',
                'size' => 'Size',
                'preview_url' => 'Preview URL',
            ],
            'kinds' => [
                'general' => 'General post',
                'secret' => 'Secret post',
                'blinded' => 'Blinded post',
                'variants' => 'Image variants post',
                'reply_parent' => 'Post with a reply',
                'reply' => 'Reply',
                'gallery' => 'Gallery post',
            ],
            'boards' => 'Boards: :card (ID :card_id), :gallery (ID :gallery_id)',
            'cleanup_title' => 'Board measure data cleanup',
            'cleanup_headers' => [
                'boards' => 'Boards',
                'posts' => 'Posts',
                'attachments' => 'Attachments',
                'attachment_files_failed' => 'Attachment file deletions failed',
                'temp_attachments' => 'Temporary attachments',
                'activity_logs' => 'Activity logs',
            ],
        ],
    ],
    // Recent search scope name (module.json search_scopes.posts.label — admin Settings > Privacy "Recent searches" card)
    'search_history' => [
        'scope_posts' => 'Post search',
    ],
];
