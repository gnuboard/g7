<?php

return [
    // Action labels (last segment).
    // ActivityLog::getActionLabelAttribute resolves module-origin labels from the module's lang first.
    'action' => [
        'create' => 'Created',
        'delete' => 'Deleted',
        'publish' => 'Published',
        'reorder' => 'Reorder',
        'restore' => 'Restored',
        'unpublish' => 'Unpublished',
        'update' => 'Updated',
        'upload' => 'Uploaded',
    ],

    'description' => [
        // Page management
        'page_index' => 'Page list viewed',
        'page_show' => 'Page details viewed (:title)',
        'page_create' => 'Page created (:title)',
        'page_update' => 'Page updated (:title)',
        'page_delete' => 'Page deleted (:title)',
        'page_publish' => 'Page published (:title)',
        'page_unpublish' => 'Page unpublished (:title)',
        'page_restore' => 'Page restored (:title)',

        // Page attachments
        'page_attachment_upload' => 'Page attachment uploaded (Page: :title)',
        'page_attachment_delete' => 'Page attachment deleted (Page: :title)',
        'page_attachment_reorder' => 'Page attachment order changed (Page: :title)',

        // Screen placement
        'page_placement_create' => 'Placed page on screen (:title, slot: :position)',
        'page_placement_update' => 'Updated placement settings (:title, slot: :position)',
        'page_placement_delete' => 'Removed page from screen (:title, slot: :position)',
        'page_placement_reorder' => 'Reordered placements (slot: :position)',
    ],

    // ChangeDetector field labels
    'fields' => [
        'title' => 'Title',
        'content' => 'Content',
        'slug' => 'Slug',
        'content_mode' => 'Content Mode',
        'published' => 'Published',
        'published_at' => 'Published At',
        'placement_is_active' => 'Shown',
        'placement_show_title' => 'Show title',
        'placement_show_more_link' => 'Read more link',
        'placement_max_height' => 'Collapsed height',
        'placement_empty_locale' => 'Empty translation handling',
    ],
];
