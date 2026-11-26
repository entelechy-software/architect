<?php

declare(strict_types=1);

namespace Entelechy\Architect\Queues\Exports;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** "Your export is ready": sent by Laravel's notification system, on the channels the table names. */
final class ExportReady extends Notification
{
    /** @param  list<string>  $channels */
    public function __construct(private readonly QueuedExport $export, private readonly string $label, private readonly array $channels) {}

    /** @return list<string> */
    public function via(mixed $notifiable): array
    {
        return $this->channels;
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        $days = $this->export->expires_at !== null ? (int) ceil(now()->diffInDays($this->export->expires_at, true)) : null;

        return (new MailMessage)
            ->subject($this->label.' is ready')
            ->line($this->export->row_count.' rows are ready to download.')
            ->action('Download', route('architect.exports.download', ['export' => $this->export->id]))
            ->line($days !== null ? "You will need to be signed in. The file is kept for {$days} more days." : 'You will need to be signed in.');
    }

    /** @return array<string, mixed> */
    public function toArray(mixed $notifiable): array
    {
        return ['export' => $this->export->id, 'label' => $this->label, 'rows' => $this->export->row_count, 'url' => route('architect.exports.download', ['export' => $this->export->id])];
    }
}
