<!doctype html>
<html lang="{{ app()->getLocale() }}">
<body style="font-family: Arial, Helvetica, sans-serif; color: #1a1a1a; line-height: 1.5;">
    <h1 style="font-size: 20px; margin: 0 0 4px;">{{ $merchantName }}</h1>
    <p style="margin: 0 0 16px; color: #555;">{{ __('pos::mail.receipt.number', ['number' => $receiptNumber]) }} · {{ $completedAt }}</p>

    <table style="width: 100%; border-collapse: collapse;">
        @foreach ($lines as $line)
            <tr>
                <td style="padding: 4px 0;">{{ $line['name'] }} × {{ $line['quantity'] }}</td>
                <td style="padding: 4px 0; text-align: right;">{{ $line['total'] }}</td>
            </tr>
        @endforeach
        <tr>
            <td style="padding: 8px 0 0; border-top: 1px solid #ddd; color: #555;">{{ __('pos::mail.receipt.net') }}</td>
            <td style="padding: 8px 0 0; border-top: 1px solid #ddd; text-align: right; color: #555;">{{ $totals['net'] }}</td>
        </tr>
        <tr>
            <td style="color: #555;">{{ __('pos::mail.receipt.vat') }}</td>
            <td style="text-align: right; color: #555;">{{ $totals['vat'] }}</td>
        </tr>
        @if ($totals['rounding'] !== null)
            <tr>
                <td style="color: #555;">{{ __('pos::mail.receipt.rounding') }}</td>
                <td style="text-align: right; color: #555;">{{ $totals['rounding'] }}</td>
            </tr>
        @endif
        <tr>
            <td style="padding-top: 4px; font-weight: bold;">{{ __('pos::mail.receipt.payable') }}</td>
            <td style="padding-top: 4px; text-align: right; font-weight: bold;">{{ $totals['payable'] }}</td>
        </tr>
    </table>

    <p style="margin: 20px 0 8px;">{{ __('pos::mail.receipt.link_intro') }}</p>
    <p style="margin: 0;"><a href="{{ $receiptUrl }}">{{ __('pos::mail.receipt.link') }}</a></p>
    <p style="margin: 24px 0 0; font-size: 12px; color: #777;">{{ __('pos::mail.receipt.footer') }}</p>
</body>
</html>
