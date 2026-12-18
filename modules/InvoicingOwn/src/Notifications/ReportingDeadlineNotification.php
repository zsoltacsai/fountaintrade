<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Notifications;

use FountainTrade\InvoicingOwn\Deadlines\DeadlineLevel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class ReportingDeadlineNotification extends Notification
{
    public function __construct(
        private readonly DeadlineLevel $level,
        private readonly string $documentNumber,
        private readonly int $amount,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /**
     * @return array{title: string, body: string, kind: string, url: string, level: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title(),
            'body' => $this->body(),
            'kind' => 'invoicing-own.reporting.'.$this->level->value,
            'url' => '/app/invoicing',
            'level' => $this->level->value,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title())
            ->line($this->body())
            ->action(__('invoicing-own::deadlines.mail.action'), url('/app/invoicing'));
    }

    private function title(): string
    {
        return match ($this->level) {
            DeadlineLevel::Stuck => __('invoicing-own::deadlines.stuck.title'),
            DeadlineLevel::Blocking => __('invoicing-own::deadlines.blocking.title'),
            DeadlineLevel::Urgent => __('invoicing-own::deadlines.urgent.title'),
            DeadlineLevel::Manual => __('invoicing-own::deadlines.manual.title'),
            DeadlineLevel::Waiting => __('invoicing-own::deadlines.waiting.title'),
        };
    }

    private function body(): string
    {
        $replace = ['document' => $this->documentNumber, 'hours' => $this->amount, 'days' => $this->amount];

        return match ($this->level) {
            DeadlineLevel::Stuck => __('invoicing-own::deadlines.stuck.body', $replace),
            DeadlineLevel::Blocking => __('invoicing-own::deadlines.blocking.body', $replace),
            DeadlineLevel::Urgent => __('invoicing-own::deadlines.urgent.body', $replace),
            DeadlineLevel::Manual => __('invoicing-own::deadlines.manual.body', $replace),
            DeadlineLevel::Waiting => __('invoicing-own::deadlines.waiting.body', $replace),
        };
    }
}
