<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Dashboard Language Lines
    |--------------------------------------------------------------------------
    |
    | Strings used in dashboard API responses and messages.
    |
    */

    // API response messages
    'stats_loaded' => 'Dashboard statistics loaded successfully.',
    'stats_failed' => 'Failed to load dashboard statistics.',
    'user_graph_loaded' => 'Member join and withdrawal trend loaded.',
    'user_graph_failed' => 'Failed to load the member join and withdrawal trend.',
    'resources_loaded' => 'System resources loaded successfully.',
    'resources_failed' => 'Failed to load system resources.',
    'activities_loaded' => 'Recent activities loaded successfully.',
    'activities_failed' => 'Failed to load recent activities.',
    'alerts_loaded' => 'System alerts loaded successfully.',
    'alerts_failed' => 'Failed to load system alerts.',
    'recent_notifications_loaded' => 'Recent notifications loaded successfully.',
    'recent_notifications_failed' => 'Failed to load recent notifications.',

    // Stats card
    'stats' => [
        'status_normal' => 'Normal',
        'status_warning' => 'Warning',
    ],

    // Recent activities
    'activities' => [
        'user_registered' => ':name has registered.',
    ],
    // `dashboard:*` command output
    'console' => [
        'broadcast_resources' => [
            'done' => 'System resource information has been broadcast.',
        ],
    ],
];
