<?php

namespace Vigil\Relay\Sensors;

use Illuminate\Mail\Events\MessageSent;
use Illuminate\Notifications\Events\NotificationSent;
use Vigil\Relay\Telemetry;

class MessagingSensor
{
    public function __construct(private readonly Telemetry $telemetry) {}

    public function mailSent(MessageSent $event): void
    {
        $message = $event->sent->getOriginalMessage();
        $subject = method_exists($message, 'getSubject') ? (string) $message->getSubject() : null;

        $this->telemetry->record('mail', [
            'subject' => $subject,
            'mailer' => $event->data['mailer'] ?? null,
        ]);
    }

    public function notificationSent(NotificationSent $event): void
    {
        $this->telemetry->record('notification', [
            'notification' => $event->notification::class,
            'channel' => $event->channel,
        ]);
    }
}
