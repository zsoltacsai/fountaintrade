<?php

declare(strict_types=1);

return [
    'mail' => [
        'subject' => ':issuer – invoice :number',
        'heading' => ':issuer sent you an invoice',
        'intro' => 'The invoice is attached to this e-mail as a PDF file.',
        'number' => 'Invoice number',
        'amount' => 'Amount due',
        'due_date' => 'Due date',
        'attachment' => 'You will find the invoice in the attachment.',
        'footer' => 'This e-mail was sent at the request of the invoice issuer. If you have a question, reply to this e-mail and it will reach the issuer.',
    ],
    'sent' => 'The invoice is being sent.',
    'quota_warning' => 'You have exceeded the invoice e-mail allowance of your plan this month. The e-mail was sent, but consider changing your plan.',
    'statuses' => [
        'queued' => 'Queued',
        'sending' => 'Sending',
        'sent' => 'Sent',
        'delayed' => 'Delayed',
        'delivered' => 'Delivered',
        'failed' => 'Failed',
        'suppressed' => 'Blocked address',
        'bounced' => 'Bounced',
        'complained' => 'Marked as spam',
    ],
    'errors' => [
        'invoice_not_sendable' => 'Only issued invoices can be sent.',
        'pdf_missing' => 'The invoice PDF is not available, so it cannot be sent.',
        'pdf_too_large' => 'The invoice PDF exceeds the 10 MB attachment limit.',
        'no_recipients' => 'Enter at least one e-mail address.',
        'too_many_recipients' => 'You can send to at most three recipients at once.',
        'invalid_recipient' => 'One of the e-mail addresses is not valid.',
        'message_too_long' => 'The message is too long.',
        'message_invalid' => 'The message must be plain text: links, e-mail addresses and HTML are not allowed.',
        'recipient_blocked' => 'Delivery to this address failed before, or the recipient marked the e-mail as spam. Correct the address or enter another one.',
        'recipient_suppressed' => 'The platform does not send e-mail to this address.',
        'rate_limited' => 'You started too many e-mails in a short time. Try again later.',
        'delivery_in_progress' => 'This delivery is still in progress.',
        'recipient_cleared' => 'The address was deleted because the retention period expired, so it cannot be resent. Enter the address again.',
    ],
];
