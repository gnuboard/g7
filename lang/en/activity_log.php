<?php

return [
    // Activity log messages
    'fetch_success' => 'Activity log information retrieved successfully.',
    'fetch_failed' => 'Failed to retrieve activity log information.',
    'delete_success' => 'Activity log has been deleted.',
    'bulk_delete_success' => 'Selected activity logs have been deleted.',
    'delete_failed' => 'Failed to delete activity log.',

    // Validation messages
    'validation' => [
        'ids_required' => 'Please select activity logs to delete.',
        'ids_min' => 'Please select at least one activity log to delete.',
        'id_not_found' => 'The selected activity log was not found.',
        'log_type_invalid' => 'The selected log type is invalid.',
        'date_range_invalid' => 'The end date must be the same as or after the start date.',
        'per_page_min' => 'Items per page must be at least 1.',
        'per_page_max' => 'Items per page must not exceed 100.',
    ],

    // Log type labels
    'type' => [
        'admin' => 'Admin',
        'user' => 'User',
        'system' => 'System',
    ],

    // Action labels (last segment based)
    'action' => [
        'force_deleted' => 'Permanently deleted (recorded)',
        'sync_deleted' => 'Deleted by declaration sync (recorded)',
        'created' => 'Created',
        'create' => 'Created',
        'updated' => 'Updated',
        'update' => 'Updated',
        'fields_update' => 'Extra fields updated',
        'rename' => 'Renamed',
        'deleted' => 'Deleted',
        'delete' => 'Deleted',
        'login' => 'Login',
        'logout' => 'Logout',
        'login_failed' => 'Login failed',
        'account_locked' => 'Account locked',
        'account_unlocked' => 'Account unlocked',
        'request' => 'Request',
        'expired' => 'Expired',
        'verify' => 'Identity verified',
        'verify_failed' => 'Identity verification failed',
        'export' => 'Export',
        'import' => 'Import',
        'index' => 'List Viewed',
        'show' => 'Details Viewed',
        'search' => 'Search',
        'install' => 'Installed',
        'activate' => 'Activated',
        'deactivate' => 'Deactivated',
        'uninstall' => 'Uninstalled',
        'save' => 'Saved',
        'run' => 'Executed',
        'duplicate' => 'Duplicated',
        'upload' => 'Uploaded',
        'toggle_status' => 'Status Toggled',
        'bulk_update' => 'Bulk Updated',
        'bulk_delete' => 'Bulk Deleted',
        'bulk_update_status' => 'Bulk Status Changed',
        'bulk_roles' => 'Roles Bulk Changed',
        'refund' => 'Refunded',
        'publish' => 'Published',
        'register' => 'Registered',
        'reset_password' => 'Password Reset',
        'forgot_password' => 'Password Recovery',
        'record_consents' => 'Consent Recorded',
        'check' => 'Checked',
        'sync_permissions' => 'Permissions Synchronized',
        'sync_roles' => 'Roles Synchronized',
        'reply' => 'Replied',
        'toggle' => 'Toggled',
        // Additional actions
        'withdraw' => 'Withdrawn',
        'update_order' => 'Order Changed',
        'refresh_layouts' => 'Layouts Refreshed',
        'version_update' => 'Version Updated',
        'version_restore' => 'Version Restored',
        'reset' => 'Reset',
        // Core update
        'started' => 'Started',
        'completed' => 'Completed',
        'failed' => 'Failed',

        // IP access restriction (security.*) — compound words that do not collide with existing segments
        // (so the 4th-stage "last segment" lookup never attaches an unrelated label)
        'ip_blocked' => 'IP Access Blocked',
        'ip_restriction_disabled' => 'IP Restriction Disabled',

        // Dormant accounts (user.dormant_*)
        'dormant_restored' => 'Dormancy Lifted',
        'dormant_converted' => 'Marked Dormant',
        'dormant_withdrawn' => 'Dormant Account Withdrawn',
        // External authentication extension points (7.2.0)
        'register_identity_policy_skipped' => 'Sign-up Without Identity Policy',
        'block' => 'Member Blocked',
        'unblock' => 'Member Unblocked',
        'sessions_revoked' => 'Signed Out of All Devices',

        // Password policy (auth.password_*) — compound words that do not collide with existing segments
        'password_change' => 'Password Changed',
        'password_change_postpone' => 'Password Change Postponed',
        'password_expiry_logout' => 'Signed Out on Password Expiry',

        // Role change from the user create/edit form (user.roles_update) — a compound distinct from bulk_roles
        'roles_update' => 'Roles Changed',

        // Privacy manual run (privacy.manual_run_*) — compound words that do not collide with common segments
        'manual_run_queued' => 'Privacy action manual run queued',
        'manual_run_finished' => 'Privacy action manual run finished',

        // Ecommerce/Board common

        // Analytics operations (analytics.*) — label for the list "Action" column, separate from the description text
        'analytics' => [
            'settings_updated' => 'Analytics settings updated',
            'privacy_mode_changed' => 'Analytics privacy mode changed',
            'data_purged' => 'All analytics data purged',
            'anonymized' => 'Analytics anonymized retroactively',
            'subject_exported' => 'Data subject visits exported',
            'subject_deleted' => 'Data subject visits deleted',
            'opt_out_changed' => 'Analytics opt-out changed',
            'archive_requested' => 'Analytics archived manually',
            'extension_purged' => 'Extension analytics cleaned up',
            'labels_deleted' => 'Analytics search terms deleted',
        ],
    ],

    // Description templates (used as description_key)
    'description' => [
        'layout_force_deleted' => 'Recorded before permanent layout deletion: :name (:template, :reason)',
        'layout_extension_force_deleted' => 'Recorded before permanent layout fragment deletion: :name (:template, :reason)',
        'template_custom_translation_deleted' => 'Recorded before template custom translation deletion: :key',
        'notification_definition_sync_deleted' => 'Recorded before notification definition cleanup: :key (:extension)',
        'notification_template_sync_deleted' => 'Recorded before notification template cleanup: :key (:channel)',
        'menu_sync_deleted' => 'Recorded before admin menu cleanup: :key (:extension)',
        'permission_sync_deleted' => 'Recorded before permission cleanup: :key (:extension)',
        'role_sync_deleted' => 'Recorded before role cleanup: :key (:extension)',
        'identity_policy_sync_deleted' => 'Recorded before identity verification policy cleanup: :key (:extension)',
        'entity_sync_deleted' => 'Recorded before :entity seed data cleanup: :key (:extension)',
        'schedule_sync_deleted' => 'Recorded before schedule cleanup: :key (:extension)',
        // User management
        'user_index' => 'User list viewed',
        'user_create' => 'User created (ID: :user_id)',
        'user_show' => 'User details viewed (ID: :user_id)',
        'user_update' => 'User updated (ID: :user_id)',
        'user_fields_update' => 'Updated member extra fields (ID: :user_id)',
        'user_delete' => 'User deleted (ID: :user_id)',
        'user_withdraw' => 'User withdrawn (ID: :user_id)',
        'user_statistics' => 'User statistics viewed',
        'user_recent' => 'Recent users viewed',
        'user_search' => 'User search performed',
        'user_check_email' => 'Email duplication checked',
        'user_update_language' => 'User language setting changed',
        'user_bulk_update_status' => 'Users status bulk updated (:count item)|Users status bulk updated (:count items)',
        'user_bulk_roles' => 'User roles bulk changed (ID: :user_id)',
        'user_roles_update' => 'User roles changed (ID: :user_id, added: :added, removed: :removed)',

        // Member notification inbox (admin deleting a member's received notifications)
        'member_notification_bulk_delete' => 'Member notifications bulk deleted (:count item)|Member notifications bulk deleted (:count items)',

        // Role management
        'role_index' => 'Role list viewed',
        'role_active' => 'Active role list viewed',
        'role_show' => 'Role details viewed (ID: :role_id)',
        'role_create' => 'Role created (ID: :role_id)',
        'role_update' => 'Role updated (ID: :role_id)',
        'role_delete' => 'Role deleted (ID: :role_id)',
        'role_toggle_status' => 'Role status toggled (ID: :role_id)',
        'role_sync_permissions' => 'Role permissions synchronized (ID: :role_id)',

        // Permission management
        'permission_index' => 'Permission list viewed',

        // Menu management
        'menu_index' => 'Menu list viewed',
        'menu_hierarchy' => 'Menu hierarchy viewed',
        'menu_active' => 'Active menu list viewed',
        'menu_show' => 'Menu details viewed (ID: :menu_id)',
        'menu_create' => 'Menu created (ID: :menu_id)',
        'menu_update' => 'Menu updated (ID: :menu_id)',
        'menu_delete' => 'Menu deleted (ID: :menu_id)',
        'menu_update_order' => 'Menu order changed',
        'menu_toggle_status' => 'Menu status toggled (ID: :menu_id)',
        'menu_sync_roles' => 'Menu roles synchronized (ID: :menu_id)',
        'menu_get_by_extension' => 'Menus by extension viewed (:extension_type: :extension_identifier)',

        // Core update
        'core_update_started' => 'Core update started (:from -> :to)',
        'core_update_completed' => 'Core update completed (:from -> :to)',
        'core_update_failed' => 'Core update failed (:from -> :to) - step: :step / rollback: :rollback',

        // Settings management
        'settings_index' => 'Settings list viewed',
        'settings_save' => 'Settings saved',
        'extension_trust_key_create' => 'Extension trust key added (:key_id, vendor: :vendors)',
        'extension_trust_key_delete' => 'Extension trust key deleted (:key_id, vendor: :vendors)',
        'settings_show' => 'Setting viewed',
        'settings_update' => 'Setting updated',
        'settings_system_info' => 'System information viewed',
        'settings_clear_cache' => 'Cache cleared',
        'settings_optimize_system' => 'System optimized',
        'settings_backup_database' => 'Database backed up',
        'settings_get_app_key' => 'App key viewed',
        'settings_app_key_regenerated' => 'App key regenerated',
        'settings_backup' => 'Backup created',
        'settings_restore' => 'Backup restored',
        'settings_test_mail' => 'Mail sending tested',
        'settings_test_driver_connection' => 'Driver connection tested',

        // Authentication
        'auth_login' => 'Login',
        'auth_admin_login' => 'Admin login',
        'auth_logout' => 'Logout',
        'auth_admin_logout' => 'Admin logout',
        'auth_register' => 'User registered',
        'auth_forgot_password' => 'Password reset requested',
        'auth_reset_password' => 'Password reset',
        'auth_reset_password_by_console' => 'The system (CLI) reset a member password (ID: :user_id)',
        'auth_record_consents' => 'Consent recorded',
        'auth_login_failed' => 'Login failed (:email)',
        'auth_two_factor_failed' => 'Two-factor verification failed (:email)',
        'auth_account_locked' => 'Account locked (:attempts attempt, :minutes min lockout)|Account locked (:attempts attempts, :minutes min lockout)',
        'auth_account_locked_permanently' => 'Account locked permanently (:attempts attempt, administrator unlock or password reset required)|Account locked permanently (:attempts attempts, administrator unlock or password reset required)',
        'auth_account_unlocked' => 'Account unlocked (:email)',
        'auth_account_unlocked_by_password_reset' => 'Account unlocked by password reset (:email)',
        'auth_password_change_self' => 'Password changed (by the member)',
        'auth_password_change_by_admin' => 'Administrator set a member password (ID: :user_id)',
        'auth_password_change_on_login_expired' => 'Password changed at sign-in (expired)',
        'auth_password_change_on_login_admin_assigned' => 'Password changed at sign-in (set by an administrator)',
        'auth_password_change_postpone' => 'Password change postponed (until :until)',
        'auth_password_expiry_logout' => 'Signed out on password expiry (ID: :user_id, :count device)|Signed out on password expiry (ID: :user_id, :count devices)',

        // Security — IP access restriction
        'security_ip_blocked' => 'IP access blocked (:ip → :path)',
        'user_dormant_restored' => 'Dormancy lifted by sign-in (ID: :user_id)',
        'user_dormant_converted' => 'Marked dormant after long inactivity (ID: :user_id)',
        'user_dormant_withdrawn' => 'Withdrawn after the dormancy period (ID: :user_id)',
        'user_register_identity_policy_skipped' => 'Signed up without the identity verification policy (ID: :user_id, reason: :reason)',
        'user_block' => 'Member blocked (ID: :user_id, reason: :reason)',
        'user_unblock' => 'Member unblocked (ID: :user_id, reason: :reason)',
        'user_sessions_revoked' => 'Member signed out of all devices (ID: :user_id, :count tokens)',
        'privacy_manual_run_queued' => 'Privacy action manual run queued (:target)',
        'privacy_manual_run_queued_skip_waiting' => 'Privacy action manual run queued — waiting period skipped (:target)',
        'privacy_manual_run_completed' => 'Privacy action manual run completed (:target, :count item)|Privacy action manual run completed (:target, :count items)',
        'privacy_manual_run_failed' => 'Privacy action manual run failed (:target)',
        'security_ip_restriction_disabled' => 'IP access restriction emergency-disabled (console)',

        // Schedule management
        'schedule_index' => 'Schedule list viewed',
        'schedule_show' => 'Schedule details viewed (ID: :schedule_id)',
        'schedule_create' => 'Schedule created (ID: :schedule_id)',
        'schedule_update' => 'Schedule updated (ID: :schedule_id)',
        'schedule_delete' => 'Schedule deleted (ID: :schedule_id)',
        'schedule_run' => 'Schedule manually executed (ID: :schedule_id)',
        'schedule_duplicate' => 'Schedule duplicated',
        'schedule_bulk_update_status' => 'Schedule status bulk updated (:count item)|Schedule status bulk updated (:count items)',
        'schedule_bulk_delete' => 'Schedules bulk deleted (:count item)|Schedules bulk deleted (:count items)',
        'schedule_statistics' => 'Schedule statistics viewed',
        'schedule_history' => 'Schedule execution history viewed (ID: :schedule_id)',
        'schedule_delete_history' => 'Schedule history deleted',

        // Dashboard
        'dashboard_stats' => 'Dashboard statistics viewed',
        'dashboard_resources' => 'Dashboard resources viewed',
        'dashboard_activities' => 'Dashboard activities viewed',
        'dashboard_alerts' => 'Dashboard alerts viewed',

        // Attachment management
        'attachment_upload' => 'File uploaded',
        'attachment_upload_batch' => 'Files batch uploaded',
        'attachment_delete' => 'File deleted',
        'attachment_bulk_delete' => 'Files bulk deleted',
        'attachment_reorder' => 'File order changed',

        // Layout management
        'layout_index' => 'Layout list viewed',
        'layout_show' => 'Layout details viewed (:layout_path)',
        'layout_update' => 'Layout updated (:layout_path)',
        'layout_versions_index' => 'Layout versions viewed (:layout_path)',
        'layout_version_show' => 'Layout version viewed (:layout_path)',
        'layout_version_restore' => 'Layout version restored (:layout_path)',
        'layout_create' => 'Layout file created (:layout_path)',
        'layout_rename' => 'Layout file renamed (:layout_path → :new_path)',
        'layout_delete' => 'Layout file deleted (:layout_path)',

        // Mail template management
        'mail_template_update' => 'Mail template updated (:template_name)',
        'mail_template_toggle_active' => 'Mail template status toggled (:template_name)',

        // Module management
        'module_index' => 'Module list viewed',
        'module_installed' => 'Installed module list viewed',
        'module_uninstalled' => 'Uninstalled module list viewed',
        'module_show' => 'Module details viewed (:module_name)',
        'module_install' => 'Module installed (:module_name)',
        'module_activate' => 'Module activated (:module_name)',
        'module_deactivate' => 'Module deactivated (:module_name)',
        'module_uninstall' => 'Module uninstalled (:module_name)',
        'module_uninstall_info' => 'Module uninstall info viewed (Module: :module_name)',
        'module_check_updates' => 'Module updates checked',
        'module_update' => 'Module updated (:module_name)',
        'module_refresh_layouts' => 'Module layouts refreshed (:module_name)',
        'module_dependent_templates' => 'Module dependent templates viewed',
        'module_install_from_file' => 'Module installed from file',
        'module_install_from_github' => 'Module installed from GitHub',

        // Module settings
        'module_settings_save' => 'Module settings saved (:module_name)',
        'module_settings_reset' => 'Module settings reset (:module_name)',

        // Plugin management
        'plugin_index' => 'Plugin list viewed',
        'plugin_installed' => 'Installed plugin list viewed',
        'plugin_show' => 'Plugin details viewed (:plugin_name)',
        'plugin_install' => 'Plugin installed (:plugin_name)',
        'plugin_activate' => 'Plugin activated (:plugin_name)',
        'plugin_deactivate' => 'Plugin deactivated (:plugin_name)',
        'plugin_uninstall' => 'Plugin uninstalled (:plugin_name)',
        'plugin_uninstall_info' => 'Plugin uninstall info viewed (Plugin: :plugin_name)',
        'plugin_check_updates' => 'Plugin updates checked',
        'plugin_update' => 'Plugin updated (:plugin_name)',
        'plugin_refresh_layouts' => 'Plugin layouts refreshed (:plugin_name)',
        'plugin_dependent_templates' => 'Plugin dependent templates viewed',

        // Plugin settings
        'plugin_settings_save' => 'Plugin settings saved (:plugin_name)',
        'plugin_settings_reset' => 'Plugin settings reset (:plugin_name)',
        'template_settings_save' => 'Template settings saved (:template_name)',
        'template_settings_reset' => 'Template settings restored to defaults (:template_name)',

        // Template management
        'template_index' => 'Template list viewed',
        'template_show' => 'Template details viewed (:template_name)',
        'template_install' => 'Template installed (:template_name)',
        'template_activate' => 'Template activated (:template_name)',
        'template_deactivate' => 'Template deactivated (:template_name)',
        'template_uninstall' => 'Template uninstalled (:template_name)',
        'template_check_updates' => 'Template updates checked',
        'template_check_modified_layouts' => 'Template modified layouts checked (:template_name)',
        'template_update' => 'Template updated (:template_name)',
        'template_version_update' => 'Template version updated (:template_name)',
        'template_install_from_file' => 'Template installed from file',
        'template_install_from_github' => 'Template installed from GitHub',
        'template_refresh_layouts' => 'Template layouts refreshed (:template_name)',
        'custom_asset_save' => 'Custom asset saved (:identifier — :path)',
        'custom_asset_upload' => 'Custom asset uploaded (:identifier — :path)',
        'custom_asset_delete' => 'Custom asset deleted (:identifier — :path)',
        'custom_asset_rename' => 'Custom asset renamed (:identifier — :path)',

        // Core update
        'core_update_check' => 'Core update checked',
        'core_update_update' => 'Core update executed',

        // Activity log
        'activity_log_index' => 'Activity log list viewed',
        'activity_log_delete' => 'Activity log deleted (ID: :log_id)',
        'activity_log_bulk_delete' => 'Activity logs bulk deleted (:count entry)|Activity logs bulk deleted (:count entries)',
    ],

    // ChangeDetector field labels
    'fields' => [
        'description' => 'Description',
        'channels' => 'Channels',
        'hooks' => 'Hooks',
        'recipients' => 'Recipients',
        // User
        'name' => 'Name',
        'nickname' => 'Nickname',
        'email' => 'Email',
        'language' => 'Language',
        'timezone' => 'Timezone',
        'country' => 'Country',
        'status' => 'Status',
        'is_super' => 'Super Admin',
        'homepage' => 'Homepage',
        'mobile' => 'Mobile',
        'phone' => 'Phone',
        'zipcode' => 'Zip Code',
        'address' => 'Address',
        'address_detail' => 'Address Detail',
        'bio' => 'Bio',
        'admin_memo' => 'Admin Memo',

        // Role
        'identifier' => 'Identifier',
        'is_active' => 'Active',

        // Menu
        'url' => 'URL',
        'icon' => 'Icon',
        'parent_id' => 'Parent',
        'order' => 'Order',

        // Schedule
        'command' => 'Command',
        'expression' => 'Expression',
        'without_overlapping' => 'Without Overlapping',
        'run_in_maintenance' => 'Run in Maintenance',
        'timeout' => 'Timeout',

        // MailTemplate
        'subject' => 'Subject',
        'body' => 'Body',
        'is_default' => 'Default',
    ],

    // Analytics operations
    'analytics' => [
        'settings_updated' => 'Analytics settings updated',
        'privacy_mode_changed' => 'Analytics privacy mode changed (:mode)',
        'data_purged' => 'All analytics data purged',
        'anonymized' => 'Analytics data anonymized retroactively',
        'subject_exported' => 'Data subject visits exported (:subject)',
        'subject_deleted' => 'Data subject visits deleted (:subject)',
        'opt_out_changed' => 'Administrator opt-out setting changed',
        'archive_requested' => 'Analytics archiving run manually (:run_type)',
        'extension_purged' => 'Extension analytics data cleaned up (:identifier)',
        'labels_deleted' => 'Analytics search terms deleted (:count)',
    ],
    // 확장 업데이트 레이아웃 병합 결과의 변경 내역 라벨
    'layout_sync' => [
        'operator_modified' => 'Operator-modified',
    ],
    // 확장 업데이트 설정 병합 결과의 변경 내역 라벨
    'settings_sync' => [
        'operator_saved' => 'Operator-saved value',
        'applied' => 'New-version item applied',
    ],
    'deletion_reason' => [
        'uninstall' => 'extension uninstalled',
        'refresh_overwrite_removed' => 'not in the new version (overwrite refresh)',
        'orphan_override' => 'orphan override cleanup',
        'settings_layout_removed' => 'settings screen file removed',
        'template_uninstall' => 'template uninstalled',
        'declaration_removed' => 'removed from the new version declaration',
    ],
];
