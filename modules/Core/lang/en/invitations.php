<?php

declare(strict_types=1);

return [
    'title' => 'Team invitations',
    'nav' => 'Invitations',
    'description' => 'Invite team members to join this workspace',
    'sent' => 'Invitation sent.',
    'revoked' => 'Invitation revoked.',
    'accepted' => 'Invitation accepted.',
    'status' => [
        'pending' => 'Pending',
        'expired' => 'Expired',
        'accepted' => 'Accepted',
    ],
    'dates' => [
        'pending' => 'Expires on :date',
        'expired' => 'Expired on :date',
        'accepted' => 'Accepted on :date',
    ],
    'empty' => [
        'title' => 'No invitations yet',
        'description' => 'Invitations you send will appear here with their status.',
    ],
    'form' => [
        'email' => 'Email address',
        'email_placeholder' => 'colleague@example.com',
        'role' => 'Role',
        'submit' => 'Send invitation',
        'revoke' => 'Revoke',
    ],
    'accept' => [
        'title' => 'Accept invitation',
        'description' => 'Join your workspace using the invitation below',
        'invited_email' => 'Invited email address:',
        'role' => 'Role:',
        'existing_account' => 'An account with this email address already exists. Please log in to accept the invitation.',
        'login' => 'Log in to accept',
        'submit' => 'Accept invitation',
        'name' => 'Name',
        'name_placeholder' => 'Full name',
        'password' => 'Password',
        'confirm_password' => 'Confirm password',
        'register' => 'Create account and join',
        'plan_note' => 'You join :tenant under its existing plan. You do not choose a plan or create a workspace of your own.',
        'terms_accepted' => 'I accept the Terms of Service (version :version)',
        'privacy_accepted' => 'I acknowledge the Privacy Policy (version :version)',
    ],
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
        'role_unavailable' => 'The role in this invitation no longer exists. Ask for a new invitation.',
        'user_limit_reached' => 'The current plan\'s user limit is reached. Change plan, or remove a member or invitation.',
        'inviter_no_longer_allowed' => 'This invitation is no longer valid because the person who sent it can no longer give this role. Ask for a new invitation.',
    ],
];
