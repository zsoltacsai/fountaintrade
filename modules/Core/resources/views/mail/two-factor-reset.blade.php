<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('core::members.two_factor_mail.subject') }}</title>
</head>
<body>
    <p>{{ __('core::members.two_factor_mail.greeting') }}</p>
    <p>{{ __('core::members.two_factor_mail.body', ['tenant' => $tenantName]) }}</p>
    <p>{{ __('core::members.two_factor_mail.warning') }}</p>
</body>
</html>
