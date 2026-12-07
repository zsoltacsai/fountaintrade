<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class UpdateNotice extends Notification
{
    private const array SUBJECTS = [
        'available' => 'admin.updates.mail.available.subject',
        'failed' => 'admin.updates.mail.failed.subject',
    ];

    private const array LINES = [
        'available' => 'admin.updates.mail.available.line',
        'failed' => 'admin.updates.mail.failed.line',
    ];

    public function __construct(
        public readonly string $kind,
        public readonly string $version,
        public readonly string $detail,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__(self::SUBJECTS[$this->kind], ['version' => $this->version]))
            ->line(__(self::LINES[$this->kind], ['version' => $this->version]))
            ->line($this->detail)
            ->action(__('admin.updates.mail.action'), route('admin.updates.index'));
    }
}
