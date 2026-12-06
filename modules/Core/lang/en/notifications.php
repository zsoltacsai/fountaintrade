<?php

declare(strict_types=1);

return [
    'welcome' => [
        'title' => 'Welcome to Vendolum',
        'body' => 'Your workspace :tenant is ready. You are the owner of it.',
    ],
    'title' => 'Notifications',
    'description' => 'Your notifications for this workspace. Only you can see them.',
    'bell' => [
        'label' => 'Notifications',
        'label_unread' => 'Notifications, :count unread',
    ],
    'filters' => [
        'all' => 'All',
        'unread' => 'Unread',
    ],
    'unread_count' => 'Unread: :count',
    'unread_badge' => 'New',
    'mark_read' => 'Mark as read',
    'mark_all_read' => 'Mark all as read',
    'open' => 'Open',
    'empty' => [
        'title' => 'No notifications',
        'description' => 'When something concerns you, you will see it here.',
    ],
    'empty_unread' => [
        'title' => 'No unread notifications',
        'description' => 'You are all caught up.',
    ],
    'pagination' => [
        'page' => 'Page :page',
        'previous' => 'Newer',
        'next' => 'Older',
    ],
];
