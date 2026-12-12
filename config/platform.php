<?php

declare(strict_types=1);

$configured = env('PLATFORM_ADMINS', '');
$admins = [];

if (is_string($configured)) {
    foreach (explode(',', $configured) as $email) {
        $email = mb_strtolower(trim($email));

        if ($email !== '') {
            $admins[] = $email;
        }
    }
}

return [
    'admins' => $admins,
    'support_email' => env('SUPPORT_EMAIL'),
];
