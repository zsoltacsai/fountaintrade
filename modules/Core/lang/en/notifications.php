<?php

declare(strict_types=1);

return [
    'welcome' => [
        'title' => 'Welcome to Vendolum',
        'body' => 'Your workspace :tenant is ready. You are the owner of it.',
    ],
    'lifecycle' => [
        'export_ready' => [
            'title' => 'Workspace export is ready',
            'body' => 'You can download it for :days days from the Workspace data page.',
        ],
        'deletion_scheduled' => [
            'title' => 'Workspace deletion scheduled',
            'body' => 'The personal data of the workspace will be erased on :date. The owner can cancel it until then.',
        ],
        'deletion_cancelled' => [
            'title' => 'Workspace deletion cancelled',
            'body' => 'The scheduled deletion of the workspace was cancelled.',
        ],
    ],
    'privacy_deadline' => [
        'due_soon' => [
            'title' => 'A data subject request is due soon',
            'body' => 'A :type request must be answered by :date. Open the privacy requests page to handle it.',
        ],
        'overdue' => [
            'title' => 'A data subject request is overdue',
            'body' => 'The deadline of a :type request passed on :date. Handle it as soon as possible.',
        ],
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
