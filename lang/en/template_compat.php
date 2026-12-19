<?php

/**
 * Site template compatibility check texts — shared by the `template:check-compat` command and the template detail dialog.
 *
 * Every item (`items`) and review entry (`catalog`) has a title (what differs), a symptom (what happens on screen) and a fix.
 */
return [
    'and_more' => ':first and :count more',

    'levels' => [
        'error' => 'Error',
        'warning' => 'Warning',
        'notice' => 'Notice',
        'review' => 'Needs review',
    ],

    'types' => [
        'user' => 'user',
        'admin' => 'admin',
    ],

    'messages' => [
        'checked' => 'The compatibility check is complete.',
        'failed' => 'The template could not be checked: :error',
        'not_installed' => 'This template is not installed: :identifier',
    ],

    'items' => [
        'login_step_unhandled_both' => [
            'title' => 'The login screen does not handle the two-factor and password change steps',
            'symptom' => 'Members cannot log in when two-factor authentication is on or an administrator has set their password. The screen only tells them that login cannot be finished.',
            'fix' => 'Handle :steps in the success branch of the login action. The login screen of the default template has the same branch.',
        ],
        'login_step_unhandled_two_factor' => [
            'title' => 'The login screen does not handle the two-factor step',
            'symptom' => 'Members cannot log in on a site that uses two-factor authentication. The screen only tells them that login cannot be finished.',
            'fix' => 'Handle :steps in the success branch of the login action. The login screen of the default template has the same branch.',
        ],
        'login_step_unhandled_password_change' => [
            'title' => 'The login screen does not handle the password change step',
            'symptom' => 'Members whose password was set by an administrator or has expired cannot log in. The screen only tells them that login cannot be finished.',
            'fix' => 'Handle :steps in the success branch of the login action. The login screen of the default template has the same branch.',
        ],
        'component_missing' => [
            'title' => 'This template has no :component component',
            'symptom' => 'Every place that uses it appears empty, including its contents.',
            'fix' => 'Add :component to components.json and the component source, then rebuild the template.',
        ],
        'api_missing' => [
            'title' => 'A server address it calls does not exist',
            'symptom' => 'On the :layouts screen this request fails with 404.',
            'fix' => 'Change :call to the current address. Moved addresses are listed in the upgrade guide and the API documents.',
        ],
        'manifest_core_range' => [
            'title' => 'The current core is outside the range this template requires',
            'symptom' => 'Core :core is not in the range this template declares (:range), so the template may be turned off automatically.',
            'fix' => 'Check that the screens work on this core, then update the g7_version range in template.json.',
        ],
        'manifest_declaration' => [
            'title' => 'Check a template declaration',
            'symptom' => ':reason',
            'fix' => 'Fix the declaration or the build settings of the template and rebuild it. This is the same check that warns during install and update.',
        ],
        'manifest_error_handling' => [
            'title' => 'It does not handle requests for additional information',
            'symptom' => 'A member field has "Require existing members to fill it in" turned on. When a member with that field empty writes or saves something, only an error message appears and there is no way to the input screen.',
            'fix' => 'Handle required_fields_pending in errorHandling 403 of template.json and send the member to the additional information screen.',
        ],
        'manifest_color_scheme_default' => [
            'title' => 'No dark mode declaration, so the .dark class is assumed',
            'symptom' => 'Extension screens such as the editor turn dark when <html> has the .dark class.',
            'fix' => 'If your template turns dark by the system setting or another class, declare features.color_scheme in template.json. If it uses .dark, you can leave it as it is.',
        ],
        'manifest_hard_dependencies' => [
            'title' => 'Extensions declared as required: :count',
            'symptom' => 'Turning off any of :extensions makes the whole site answer 503.',
            'fix' => 'Move extensions you can do without from dependencies to integrations in template.json.',
        ],
        'slot_dropped' => [
            'title' => 'There is no place (:slot) for :extensions',
            'symptom' => ':symptom',
            'fix' => 'Put the :slot slot in the :layout layout. Follow the table in the document and the same screen of the default template for its position.',
        ],
        'slot_dropped_layout' => [
            'title' => 'The screen :extensions uses (:layout) does not exist',
            'symptom' => 'What the extension shows and does on this screen is missing.',
            'fix' => 'If your site uses this screen, add the :layout layout and its route. If not, you can leave it as it is.',
        ],
        'slot_dropped_shimmed' => [
            'title' => 'The core fills the place (:slot) for :extensions',
            'symptom' => 'It is visible now. If the screen is changed a lot, the place may no longer be found and it disappears.',
            'fix' => 'Put the :slot slot in the :layout layout yourself to draw it without the compatibility handling.',
        ],
        'slot_contract_missing' => [
            'title' => 'The place :slot that extensions use is missing',
            'symptom' => 'No active extension uses it now. When you turn on one that does: :symptom',
            'fix' => 'Put the :slot slot in the :layout layout in advance.',
        ],
        'slot_props_missing' => [
            'title' => 'The :slot slot does not receive :prop',
            'symptom' => ':symptom',
            'fix' => 'Pass :prop to the :slot extension point in :layouts. The same screen of the default template has an example.',
        ],
        'route_missing' => [
            'title' => 'There is no screen for :screen',
            'symptom' => ':symptom',
            'fix' => 'Add the :paths route and its layout to routes.json.',
        ],
        'route_missing_self_served' => [
            'title' => 'There is no screen for :screen, so the extension shows its own page',
            'symptom' => ':symptom',
            'fix' => 'To show it in your site design, add the :paths route and its layout to routes.json.',
        ],
        'i18n_missing' => [
            'title' => 'Translation keys missing and shown as they are: :count',
            'symptom' => 'Key names appear as text in :places.',
            'fix' => 'Add these keys to the template language files: :keys',
        ],
        'deprecation_handler' => [
            'title' => 'It uses the handler :handler, which does not exist',
            'symptom' => 'No handler is registered under this name, so the action does not run when you click or open the screen. The actions after it stop as well.',
            'fix' => 'Change it to the :replacement handler.',
        ],
        'deprecation_component' => [
            'title' => 'The :component component is not provided',
            'symptom' => 'The body field does not become a rich text editor.',
            'fix' => 'Change it to the :replacement component or the html_editor extension point.',
        ],
        'deprecation_responsive_prefix' => [
            'title' => 'Layouts using width-prefixed classes (md: and others): :count',
            'symptom' => 'This template builds its own CSS, so it looks the same for now. If you take the CSS of the default template again, those classes are gone and the layout may change.',
            'fix' => 'When you move layouts from the default template, write them with <responsive> and class-merge (7.2.1 or later). The conversion tool (scripts/layout-classmerge) changes <responsive class> to class-merge; it does not change prefixed classes.',
        ],
        'override_unconstrained' => [
            'title' => 'It replaces a screen fragment of :extension without a version range',
            'symptom' => 'Even after the extension is updated, the old fragment in the template keeps covering it, so new features may not appear.',
            'fix' => 'Write the extension version range you matched in version-constraint at the top of the fragment.',
        ],
        'component_lint_unregistered_handler' => [
            'title' => 'It calls the handler :handler, which is not registered',
            'symptom' => 'The action does not run when you click or open the screen, and the actions after it stop as well.',
            'fix' => 'Register it in src/handlers of the template, or change it to an existing handler.',
        ],
        'component_lint_hoist_prop_not_supported_by_template' => [
            'title' => ':component does not support :prop',
            'symptom' => 'What is passed through that property does not appear on screen (buttons at the bottom of a dialog, for example).',
            'fix' => 'Implement :prop in :component of this template and write it in components.json.',
        ],
        'component_lint_component_type_mismatch' => [
            'title' => 'The kind of :component differs from the component list',
            'symptom' => 'The layout says :written and the list says :declared, so the layout editor may handle it wrongly.',
            'fix' => 'Change the type in the layout to :declared.',
        ],
        'component_lint_extension_component_not_installed' => [
            'title' => 'It uses the extension component :name, which is not installed',
            'symptom' => 'That place appears empty.',
            'fix' => 'Install the :extension extension, or remove that place from the layout if you do not use it.',
        ],
        'component_lint_class_merge_breakpoint_variant' => [
            'title' => 'class-merge contains width-prefixed classes',
            'symptom' => 'Those classes do not apply at the width you expect.',
            'fix' => 'Split the <responsive> ranges by width and write classes without a prefix.',
        ],
    ],

    'slots' => [
        'unknown' => 'What the extension shows in this place does not appear on screen.',
        'user' => [
            'mypage_order_payment_provider_slot' => 'The order detail does not show virtual account details (account, amount, due date) or receipt links.',
            'mypage_order_cash_receipt_slot' => 'The order detail does not show the cash receipt card.',
            'withdraw_warnings' => 'The account deletion dialog does not warn that mileage received as a refund is also lost.',
            'shop_checkout_cash_receipt_slot' => 'Customers cannot request a cash receipt at checkout.',
            'shop_checkout_extensions' => 'No notice appears when a payment fails or is cancelled.',
            'address_search_slot' => 'Address fields have no address search button.',
            'html_content' => 'Text written in the editor appears without its formatting.',
            'html_editor' => 'The body field is a plain field instead of the rich text editor.',
            'attachment_uploader' => 'The attachment field stays the default uploader even when an uploader plugin is on.',
            'identity_provider_ui_provider' => 'The identity verification dialog has no verification button.',
            'home_hero' => 'The banner at the top of the site home does not appear.',
            'home_content_top' => 'Pages placed at "Above home content" in Pages › Placement do not appear on the home screen.',
            'home_content_bottom' => 'Pages placed at "Below home content" in Pages › Placement do not appear on the home screen.',
            'shop_hero' => 'The banner at the top of the shop main screen does not appear.',
            'board_hero' => 'The banner at the top of board lists does not appear.',
            'product_hero' => 'The banner at the top of product details does not appear.',
            'category_hero' => 'The banner at the top of product categories does not appear.',
            'user_global_overlay' => 'The cookie consent banner and notice popups do not appear.',
            'user_global_footer' => 'The shop business information below the footer (name, registration numbers) does not appear.',
            'board_post_row_badges' => 'Extensions cannot add marks next to post titles in lists.',
            'board_post_header_badges' => 'Extensions cannot add marks next to the post title.',
            'board_comment_row_badges' => 'Extensions cannot add marks next to comment authors.',
            'board_post_form_top' => 'Extension fields do not appear at the top of the post form.',
            'board_post_form_bottom' => 'Extension fields or agreements do not appear at the bottom of the post form.',
            'auth_login_extensions' => 'The login screen has no social or company account buttons.',
            'auth_register_extensions' => 'The sign-up screen has no social sign-up buttons.',
            'mypage_reauth_methods' => 'Members without a password do not see "Confirm with a social account" before editing their information.',
            'mypage_change_password_reauth' => 'Members without a password do not see the confirmation button before setting their first password.',
            'member_field_input' => 'Member fields of a type added by an extension have no input.',
            'register_extension_fields' => 'Extension fields do not appear on the sign-up screen.',
            'register_privacy_agreement' => 'Extension lines do not appear after the privacy agreement on the sign-up screen.',
            'profile_bio_card' => 'Extension cards do not appear on the edit information screen.',
            'profile_view_bio_card' => 'The my information screen does not show linked accounts, privacy, company account or identity verification cards.',
            'profile_security_card' => 'The my information screen has no two-factor registration card, so members cannot register when an authenticator app is required.',
            'mypage_tab_content' => 'The my information screen does not show mileage and address cards, and changing tabs covers the whole screen.',
            'order_complete_payment_summary' => 'The order complete screen does not show payment receipts or deposit details.',
            'header_currency_inject_anchor' => 'The header has no currency or shipping country selector.',
        ],
        'admin' => [
            'admin_dashboard_quick_menu' => 'Extension shortcuts do not appear on the dashboard.',
            'admin_dashboard_commerce' => 'The dashboard area of shop extensions made the old way does not appear.',
            'admin_dashboard_community' => 'The dashboard area of community extensions made the old way does not appear.',
            'admin_user_list_filters' => 'Extension filters (mileage, company account and others) do not appear in the member list.',
            'identity_provider_ui_provider' => 'The identity verification dialog of admin screens has no verification button.',
            'notification_definition_row_footer' => 'Extension settings (message templates and others) do not appear in the notification list.',
            'notification_template_form_sections' => 'Extension sections do not appear in the notification template dialog.',
            'notification_template_form_footer_actions' => 'Extension buttons do not appear at the bottom of the notification template dialog.',
            'html_editor' => 'Admin body fields are plain fields instead of the rich text editor.',
            'attachment_uploader' => 'Upload fields such as the site logo stay the default uploader even when an uploader plugin is on.',
            'address_search_slot' => 'The address fields of the member edit screen have no address search button.',
            'admin_login_extensions' => 'The admin login screen has no company account button.',
            'member_field_input' => 'Member fields of a type added by an extension have no input.',
            'member_field_type_options' => 'Options of extension field types cannot be set in Settings › Members.',
            'dashboard_tabs' => 'Extension tabs do not appear at the top of the dashboard.',
            'dashboard_extension_tab_content' => 'Extension areas such as boards and shop do not appear on the dashboard.',
            'header_currency_inject_anchor' => 'The admin header has no currency selector.',
            'users_data_grid' => 'Extension columns (social and company account links) do not appear in the member list.',
            'column_selector' => 'Extension columns do not appear in the column selector of the member list.',
            'user_detail_tabs' => 'Extension tabs (boards, shop, marketing consent and others) do not appear in the member detail.',
            'extension_tab_content' => 'Extension tabs of the member detail are empty.',
            'user_form_tabs' => 'Extension tabs do not appear in the member form.',
            'extension_form_content' => 'Extension tabs of the member form are empty.',
            'notif_channel_content' => 'The guide of extension channels does not appear in the notification channel settings.',
            'notification_log_datagrid' => 'Extension columns (delivery result and others) do not appear in the notification log.',
        ],
    ],

    'slot_props' => [
        'html_editor' => [
            'mediaUpload' => 'Members cannot upload images into the post body.',
        ],
        'html_content' => [
            'ugcLinks' => 'Links written by members do not get the search engine marks (ugc, nofollow), so spam links count as your own.',
        ],
        'attachment_uploader' => [
            'uploader' => 'Files cannot be uploaded in that field when an uploader plugin is on.',
        ],
        'member_field_input' => [
            'field' => 'Member fields of a type added by an extension appear empty because the field is unknown.',
        ],
    ],

    'routes' => [
        'home' => ['name' => 'the home screen', 'symptom' => 'Links back to the home screen, such as the one in the identity verification window, open a 404 page.'],
        'login' => ['name' => 'login', 'symptom' => 'Login links in welcome and dormant account mails open a 404 page.'],
        'password' => ['name' => 'password reset and change', 'symptom' => 'Links in password reset and password expiry mails open a 404 page.'],
        'profile' => ['name' => 'my information', 'symptom' => 'Links in two-factor authentication mails open a 404 page.'],
        'required_info' => ['name' => 'additional information', 'symptom' => 'Members who are asked for additional information have no screen to go to and see a 404 page.'],
        'identity_verify' => ['name' => 'identity confirmation', 'symptom' => 'The confirmation link in identity verification mails opens a 404 page.'],
        'board' => ['name' => 'boards', 'symptom' => 'Post links in comment and reply notifications and in search results open a 404 page.'],
        'page' => ['name' => 'pages', 'symptom' => 'Links to the terms, the privacy policy and pages in search results open a 404 page.'],
        'shop' => ['name' => 'products', 'symptom' => 'Product links in search results and the sitemap open a 404 page.'],
        'label' => ['name' => 'products by label', 'symptom' => 'Label addresses copied from the admin and those in the sitemap open a 404 page.'],
        'exhibition' => ['name' => 'exhibitions', 'symptom' => 'Exhibition links and their sitemap addresses open a 404 page.'],
        'checkout' => ['name' => 'checkout and order complete', 'symptom' => 'The screen customers return to after paying or cancelling opens a 404 page.'],
        'order' => ['name' => 'order lookup', 'symptom' => 'Order links in order and delivery notifications open a 404 page.'],
        'claim' => ['name' => 'cancellation, exchange and return', 'symptom' => 'Links in cancellation, exchange and return notifications open a 404 page.'],
        'inquiry' => ['name' => 'product inquiries', 'symptom' => 'Links in product inquiry answer notifications open a 404 page.'],
        'mileage' => ['name' => 'mileage', 'symptom' => 'Links in mileage notifications open a 404 page.'],
        'coupon' => ['name' => 'coupons', 'symptom' => 'Links in coupon issue and expiry notifications open a 404 page.'],
        'review' => ['name' => 'my reviews', 'symptom' => 'Links that ask for a review open a 404 page.'],
        'unsubscribe' => ['name' => 'unsubscribe', 'symptom' => 'The unsubscribe link in marketing mails opens the marketing plugin page. Unsubscribing works, but the page does not follow your site design.'],
        'unsubscribe_unserved' => ['name' => 'Unsubscribe', 'symptom' => 'The unsubscribe link in marketing emails may open a 404 page. On a site that changes screen addresses or uses the "User screen URL" setting, the marketing plugin does not open its standalone page instead. If your screens are on another site, check that this address exists there.'],
    ],

    'catalog' => [
        'admin_link_props' => [
            'title' => 'Link properties for disabled links and kept conditions (core :since)',
            'symptom' => 'Links that should be disabled can be clicked, or search and filter conditions are lost when you follow a link in a list.',
            'fix' => 'Check that the A component accepts disabled and mergeQuery. If not, take them from A of the default admin template.',
        ],
        'admin_badge_props' => [
            'title' => 'Badge color and icon properties (core :since)',
            'symptom' => 'Badge colors and icons set by extensions do not appear; the default look is used.',
            'fix' => 'Check that the Badge component accepts customColor and icon.',
        ],
        'admin_button_lock' => [
            'title' => 'Blocking repeated button clicks (core :since)',
            'symptom' => 'Clicking a save or run button twice quickly sends the request twice.',
            'fix' => 'Check that the Button component accepts lockRepeatClick.',
        ],
        'admin_list_links' => [
            'title' => 'Link addresses of lists and page numbers (core :since)',
            'symptom' => 'List items and page numbers cannot be opened in a new tab and their address cannot be copied.',
            'fix' => 'Check that DataGrid, CardGrid and Pagination accept pageHref and SortableMenuList accepts itemHref.',
        ],
        'admin_modal_props' => [
            'title' => 'Dialog footer and size properties (core :since)',
            'symptom' => 'Dialogs of extension screens lose their bottom buttons or have the wrong width.',
            'fix' => 'Check that the Modal component accepts footer and size.',
        ],
        'admin_accessible_names' => [
            'title' => 'Screen reader names of inputs (core :since)',
            'symptom' => 'Screen readers cannot read the names of inputs, toggles and row checkboxes.',
            'fix' => 'Check ariaLabel of MultilingualInput, MultilingualTagInput, SearchableDropdown, TagInput and Toggle, and rowLabelField of DataGrid.',
        ],
        'admin_selected_count' => [
            'title' => 'Count text of multi-select lists (core :since)',
            'symptom' => 'Multi-select lists show the default count text instead of the one set by the extension.',
            'fix' => 'Check that SearchableDropdown accepts selectedCountLabel.',
        ],
        'role_guest_scope' => [
            'title' => 'Permission scope of the guest role (core :since)',
            'symptom' => 'Saving the guest role with a scope selected for a permission does not work.',
            'fix' => 'Hide the scope selector for the guest role on the role edit screen.',
        ],
        'schedule_extension_delete' => [
            'title' => 'Deleting schedules registered by extensions (core :since)',
            'symptom' => 'Clicking delete on a schedule registered by an extension shows an error that it cannot be deleted.',
            'fix' => 'Hide the delete button for schedules registered by extensions.',
        ],
        'identity_policy_provider' => [
            'title' => 'Choosing a provider in identity policies (core :since)',
            'symptom' => 'Choosing a provider that does not support the purpose is not saved and no reason is shown.',
            'fix' => 'Show only the providers that support the purpose, and show the error below the provider field.',
        ],
        'order_payment_methods' => [
            'title' => 'Payment methods customers cannot choose (core :since)',
            'symptom' => 'If a method customers cannot choose, such as points, is turned on, ordering with it fails at checkout.',
            'fix' => 'Show only the methods customers can choose in the payment method list at checkout.',
        ],
        'board_menu_members' => [
            'title' => 'Members-only boards in the menu (core :since)',
            'symptom' => 'Members-only boards do not appear in the menu even after logging in.',
            'fix' => 'Send the login information with the board menu data source (auth_mode="optional").',
        ],
        'engine_behavior_71' => [
            'title' => 'Changed screen behavior rules (core :since)',
            'symptom' => 'Values that used to remain may be cleared when you move between screens, and Ctrl-clicking links may behave differently.',
            'fix' => 'Compare the screens you edited with the "Template engine behavior changes" table in the upgrade guide.',
        ],
        'public_settings_api' => [
            'title' => 'Values returned by the public settings API (core :since)',
            'symptom' => 'If a screen reads shop settings that the default template did not use, they are now empty.',
            'fix' => 'Check that the values you read from the shop settings API still arrive.',
        ],
        'member_fields_screen' => [
            'title' => 'Member fields added by the operator (core :since)',
            'symptom' => 'Fields added in Settings › Members and fields declared by extensions do not appear on the sign-up and edit screens. Existing fields are saved as before.',
            'fix' => 'Change the sign-up and edit screens to draw fields from the list the server sends, and send fields_version when saving.',
        ],
        'required_fields_denied' => [
            'title' => 'Notice for members who must add information (core :since)',
            'symptom' => 'When a member with empty required fields (including one who first came through a social or company account) tries to post, only a refusal message appears and the additional information screen does not open.',
            'fix' => 'Handle required_fields_pending under errorHandling 403 in template.json, and check that the additional information screen (/mypage/required-info) exists.',
        ],
        'pending_required_fields' => [
            'title' => 'Moving to additional information after login (core :since)',
            'symptom' => 'Members with empty required fields are not taken to the additional information screen after login.',
            'fix' => 'Read pending_required_fields in the login response and move to the additional information screen.',
        ],
        'error_layouts_default' => [
            'title' => 'Screen for other errors (core :since)',
            'symptom' => 'Errors such as too many requests (429) show the default error screen instead of your site design.',
            'fix' => 'Add a default error screen to error_config.layouts in template.json.',
        ],
        'img_thumb_lazy' => [
            'title' => 'Thumbnails and lazy loading of list images (core :since)',
            'symptom' => 'List images are downloaded in full size all at once, so the first screen is slow.',
            'fix' => 'Take thumbPreset and loading from Img of the default template.',
        ],
        'product_code_route' => [
            'title' => 'Product code in product addresses (core :since)',
            'symptom' => 'If the product route uses :id, recently viewed products may be empty.',
            'fix' => 'Name the parameter of the product route :product_code.',
        ],
        'social_signup_modals' => [
            'title' => 'Sign-up dialogs for social and company accounts (core :since)',
            'symptom' => 'Fields added by the operator do not appear in the sign-up dialog for people who come with a social or company account.',
            'fix' => 'Take the extensions/sirsoft-social_login and extensions/sirsoft-sso fragments from the default template.',
        ],
        'editor_page_blocks' => [
            'title' => 'Page block settings in the layout editor (core :since)',
            'symptom' => 'Properties of introduction page blocks cannot be edited in the layout editor. Site screens are not affected.',
            'fix' => 'Take the page block specification from editor-spec of the default template.',
        ],
        'bundle_identifier' => [
            'title' => 'Template identifier inside the bundle (core :since)',
            'symptom' => 'If the identifier in the source was not changed when the template was copied, the template handlers are not registered, and actions such as moving after login or the cart stop halfway.',
            'fix' => 'Change TEMPLATE_IDENTIFIER in src/index.ts and the global name in the vite config to this template, then rebuild.',
        ],
    ],

    'docs' => [
        'template-basics' => 'Template basics',
        'user-template-contract' => 'User template contract',
        'admin-template-contract' => 'Admin template contract',
        'layout-extensions' => 'Layout extension points',
        'components' => 'Component rules',
        'layout-json' => 'Writing layouts',
        'data-binding-i18n' => 'Translations',
        'actions-handlers' => 'Action handlers',
        'editors' => 'Editor components',
        'responsive-layout' => 'Responsive layout',
        '7_2_x-patches' => '7.2.x patch upgrade guide',
        '7_1_x-to-7_2_0' => '7.1.x → 7.2.0 upgrade guide',
        '7_0_x-to-7_1_0' => '7.0.x → 7.1.0 upgrade guide',
        'thumbnails' => 'Thumbnails',
    ],

    'console' => [
        'header' => ':identifier (:type · v:version · core lower bound :base) — checked against core :core',
        'base_unknown' => 'unknown',
        'clean' => 'No problems were found.',
        'clean_detail' => 'Every place, component and address needed by active extensions exists in this template (active extensions: :extensions).',
        'base_unknown_notice' => 'The core lower bound of this template is unknown (g7_version: ":constraint"), so every entry that needs review is shown.',
        'headers' => [
            'item' => 'Item',
            'location' => 'Location',
            'symptom' => 'Symptom',
            'fix' => 'Fix',
        ],
        'docs_hint' => 'Details: :doc',
        'none_active' => 'No template is active.',
        'list_hint' => 'Installed templates: php artisan template:list',
        'failed' => 'The template :identifier could not be checked: :error',
        'update_hint' => 'If you use a template copied from the default one, run php artisan template:check-compat to see whether anything is missing.',
    ],
];
