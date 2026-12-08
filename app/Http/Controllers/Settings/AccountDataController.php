<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Privacy\AccountDataExport;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccess;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessKind;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessLog;
use FountainTrade\Core\Contracts\Privacy\PrivacyRequests;
use FountainTrade\Core\Contracts\Privacy\PrivacyRequestType;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final readonly class AccountDataController
{
    public function export(
        Request $request,
        AccountDataExport $export,
        PersonalDataAccessLog $accessLog,
        PrivacyRequests $requests,
    ): Response {
        $user = $request->user() ?? abort(401);
        $sections = $export->for($user);
        $count = array_sum(array_map('count', $sections));

        $accessLog->record(new PersonalDataAccess(
            kind: PersonalDataAccessKind::Exported,
            subjectType: 'user',
            subjectId: $user->getKey(),
            count: $count,
            purpose: 'data_subject_request',
            fields: array_keys($sections),
            actorId: (int) $user->getKey(),
        ));

        $privacyRequest = $requests->open(null, PrivacyRequestType::Portability, 'user', (int) $user->getKey(), 'web', (int) $user->getKey());
        $requests->complete($privacyRequest->id, null, (int) $user->getKey(), ['sections' => array_keys($sections), 'records' => $count]);

        return new Response(
            json_encode($sections, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            200,
            [
                'Content-Type' => 'application/json; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="account-data.json"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'no-store',
            ],
        );
    }
}
