<?php

declare(strict_types=1);

return [
    'title' => 'Team invitations',
    'sent' => 'Invitation sent.',
    'revoked' => 'Invitation revoked.',
    'accepted' => 'Invitation accepted.',
    'mail' => [
        'subject' => 'You have been invited to join :tenant',
        'greeting' => 'Hello,',
        'body' => 'You have been invited to join :tenant with the :role role.',
        'action' => 'Accept invitation',
        'expires' => 'This invitation expires on :date.',
        'fallback' => 'If the button does not work, copy and paste this link into your browser:',
    ],
    'errors' => [
        'not_found' => 'This invitation link is invalid.',
        'expired' => 'This invitation has expired.',
        'already_accepted' => 'This invitation has already been used.',
        'already_member' => 'This email address already belongs to a member of this workspace.',
        'email_mismatch' => 'This invitation was sent to a different email address.',
        'authentication_required' => 'Please log in with the invited email address to accept this invitation.',
        'forbidden' => 'You are not allowed to manage invitations for this workspace.',
    ],
];
