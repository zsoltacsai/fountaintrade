<?php

declare(strict_types=1);

return [
    'errors' => [
        'audit_not_supported' => 'There is no tax authority audit export for this country profile.',
        'export_in_progress' => 'An export of this type is already being prepared; wait for it to finish.',
        'number_not_found' => 'No document with the given number was found.',
        'series_mismatch' => 'The first and the last number are not from the same series.',
        'invalid_range' => 'The range is not valid: the start must not be after the end, and dates use the YYYY-MM-DD format.',
    ],
    'ui' => [
        'title' => 'Data export and user guide',
        'intro' => 'Audit data export and bulk PDF download for the documents of the built-in invoicer. A finished package can be downloaded for 7 days.',
        'guide' => 'Download the user guide',
        'form' => [
            'type' => 'Export type',
            'range' => 'Range by',
            'range_date' => 'Issue date',
            'range_number' => 'Document number',
            'from_date' => 'Start date',
            'to_date' => 'End date',
            'from_number' => 'First number',
            'to_number' => 'Last number',
            'submit' => 'Start export',
            'private_data' => 'Include the name and address of private-person buyers',
        ],
        'type' => [
            'tax_audit' => 'Tax authority audit data export',
            'pdf_bundle' => 'Bulk PDF export',
        ],
        'problem' => [
            'incomplete' => 'Enter both ends of the range.',
            'order' => 'The start date must not be after the end date.',
            'format' => 'Use the YYYY-MM-DD format and a real day.',
        ],
        'confirm' => [
            'title' => 'Start the export?',
            'body' => ':type, range: :from – :to.',
            'privacy_audit_with' => 'The package contains buyer data, including the name and address of private-person buyers. Only share it with someone entitled to receive it; the download link stays valid for 7 days.',
            'privacy_audit_without' => 'The package contains buyer data without the name and address of private-person buyers. Only share it with someone entitled to receive it; the download link stays valid for 7 days.',
            'privacy_pdf' => 'The PDFs contain buyer data (name, address, tax number). Only share them with someone entitled to receive them; the download link stays valid for 7 days.',
            'cancel' => 'Cancel',
            'accept' => 'Start export',
        ],
        'notice' => [
            'created' => 'The export has started. You can download it here when it is ready.',
        ],
        'list' => [
            'empty' => 'There are no exports yet.',
            'range' => 'Range: :from – :to',
            'documents' => 'Documents: :count',
            'failed' => 'Documents that could not be produced: :count',
            'created' => 'Started: :at',
            'expires' => 'Available until: :at',
            'download' => 'Download the package',
        ],
        'status' => [
            'queued' => 'Queued',
            'running' => 'In progress',
            'ready' => 'Ready',
            'failed' => 'Failed',
            'expired' => 'Expired',
        ],
        'download' => [
            'expired' => 'This export has expired in the meantime and can no longer be downloaded. Start a new one.',
            'not_ready' => 'The export is not ready yet; try again when it is done.',
            'failed' => 'The download cannot be started right now; try again later.',
        ],
        'error' => [
            'too_many_documents' => 'There are too many documents in the range; narrow it down.',
            'generation_failed' => 'The export could not be produced; try again.',
            'generic' => 'The export could not be started; try again later.',
            'throttled' => 'Too many requests; wait a minute and try again.',
            'forbidden' => 'You are not allowed to use this export, or the feature is not available.',
            'load' => 'The list of exports cannot be loaded right now.',
        ],
    ],
];
