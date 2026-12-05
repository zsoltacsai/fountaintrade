<?php

declare(strict_types=1);

return [
    'title' => 'Team members',
    'nav' => 'Team',
    'description' => 'See who has access to this workspace and what they can do.',
    'role_updated' => 'Role updated.',
    'removed' => 'Member removed.',
    'ownership_transferred' => 'Ownership transferred.',
    'you' => 'You',
    'joined' => 'Joined on :date',
    'status' => [
        'active' => 'Active',
        'suspended' => 'Suspended',
    ],
    'empty' => [
        'title' => 'No members yet',
        'description' => 'People who join this workspace will appear here with their role.',
    ],
    'read_only' => 'You can view the members, but only managers and owners can change them.',
    'invitations_hint' => 'To add someone new, send an invitation.',
    'actions' => [
        'change_role' => 'Change role',
        'role' => 'Role',
        'save' => 'Save',
        'cancel' => 'Cancel',
        'remove' => 'Remove',
        'remove_confirm' => 'Remove :name from this workspace? They lose access immediately.',
        'transfer' => 'Transfer ownership',
    ],
    'transfer' => [
        'title' => 'Transfer ownership to :name',
        'description' => 'The new owner gets every permission, including managing other owners. Confirm with your password.',
        'password' => 'Your password',
        'actor_role' => 'Your role afterwards',
        'keep_owner' => 'Stay an owner as well',
        'submit' => 'Transfer ownership',
        'password_invalid' => 'The password is incorrect.',
        'failed' => 'The ownership could not be transferred. Try again.',
    ],
];
