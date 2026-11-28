<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('core::invitations.mail.subject', ['tenant' => $tenantName]) }}</title>
</head>
<body>
    <p>{{ __('core::invitations.mail.greeting') }}</p>
    <p>{{ __('core::invitations.mail.body', ['tenant' => $tenantName, 'role' => __('core::invitations.roles.'.$role)]) }}</p>
    <p>
        <a href="{{ $acceptUrl }}">{{ __('core::invitations.mail.action') }}</a>
    </p>
    <p>{{ __('core::invitations.mail.expires', ['date' => app(\FountainTrade\Core\Contracts\I18n\IntlFormatter::class)->formatDateTime($expiresAt)]) }}</p>
    <p>{{ __('core::invitations.mail.fallback') }}</p>
    <p>{{ $acceptUrl }}</p>
</body>
</html>
