<?php

declare(strict_types=1);

return [
    'title' => 'Data processing agreement',
    'description' => 'The agreement under which the platform processes your workspace\'s personal data on your behalf.',
    'draft_notice' => 'Draft: this text is a template and is not legally binding until a lawyer has approved it.',
    'header' => [
        'effective' => 'Effective',
        'draft' => 'Draft dated',
    ],
    'untranslated_notice' => 'This text is shown in its original language.',
    'owner_only' => 'Only the owner of the workspace can accept the data processing agreement.',
    'accepted' => 'The data processing agreement has been accepted.',
    'status' => [
        'accepted' => 'Accepted: version :version on :date',
        'pending' => 'Version :version has not been accepted yet.',
    ],
    'actions' => [
        'accept' => 'Accept the agreement',
        'download' => 'Download a copy',
        'owner_hint' => 'Only the owner can accept the agreement.',
    ],
    'history' => [
        'title' => 'Acceptance history',
        'row' => 'Version :version, accepted on :date (:annex annex)',
    ],
    'banner' => [
        'message' => 'The data processing agreement (version :version) needs to be accepted.',
        'action' => 'Review and accept',
    ],
    'download' => [
        'accepted' => 'Accepted: version :version, :date, text fingerprint (SHA-256): :hash',
    ],
];
