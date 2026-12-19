<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Notifications;

use Illuminate\Notifications\Notification;

final class ProposalNotice extends Notification
{
    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{title: string, body: string, kind: string, url: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => __('ai::ai.notifications.proposal_created.title'),
            'body' => __('ai::ai.notifications.proposal_created.body'),
            'kind' => 'ai_proposal_created',
            'url' => '/app/ai/actions',
        ];
    }
}
