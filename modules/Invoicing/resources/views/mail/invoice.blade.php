<!doctype html>
<html lang="{{ app()->getLocale() }}">
<body style="font-family: Arial, Helvetica, sans-serif; color: #1a1a1a; line-height: 1.5;">
    <h1 style="font-size: 20px; margin: 0 0 12px;">{{ __('invoicing::delivery.mail.heading', ['issuer' => $issuerName]) }}</h1>
    <p style="margin: 0 0 12px;">{{ __('invoicing::delivery.mail.intro') }}</p>

    <table style="border-collapse: collapse;">
        <tr>
            <td style="padding: 2px 16px 2px 0; color: #555;">{{ __('invoicing::delivery.mail.number') }}</td>
            <td style="padding: 2px 0; font-weight: bold;">{{ $invoiceNumber }}</td>
        </tr>
        <tr>
            <td style="padding: 2px 16px 2px 0; color: #555;">{{ __('invoicing::delivery.mail.amount') }}</td>
            <td style="padding: 2px 0; font-weight: bold;">{{ $amount }}</td>
        </tr>
        @if ($dueDate !== null)
            <tr>
                <td style="padding: 2px 16px 2px 0; color: #555;">{{ __('invoicing::delivery.mail.due_date') }}</td>
                <td style="padding: 2px 0;">{{ $dueDate }}</td>
            </tr>
        @endif
    </table>

    @if ($note !== null)
        <p style="margin: 16px 0 0; white-space: pre-line;">{{ $note }}</p>
    @endif

    <p style="margin: 20px 0 0;">{{ __('invoicing::delivery.mail.attachment') }}</p>
    <p style="margin: 24px 0 0; font-size: 12px; color: #777;">{{ __('invoicing::delivery.mail.footer') }}</p>
</body>
</html>
