<?php

namespace App\Mail;

use App\Models\Content;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content as MailContent;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ContentNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Notification $notification,
        public readonly ?Content $content = null,
        public readonly ?User $recipient = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "[SIMKONTEN] {$this->notification->title}",
        );
    }

    public function content(): MailContent
    {
        return new MailContent(
            view: 'emails.notification',
            with: [
                'notification' => $this->notification,
                'content' => $this->content ?? $this->notification->content,
                'recipient' => $this->recipient ?? $this->notification->user,
                'typeLabel' => $this->getTypeLabel($this->notification->type),
                'actionUrl' => $this->notification->content_id
                    ? route('admin.contents.show', $this->notification->content_id)
                    : route('admin.notifications.index'),
            ],
        );
    }

    private function getTypeLabel(string $type): string
    {
        return match ($type) {
            'deadline_reminder' => 'Pengingat Jadwal Tayang',
            'deadline_day' => 'Jadwal Tayang Hari Ini (H-0)',
            'overdue' => 'Melewati Jadwal Tayang (Overdue)',
            'publication_success' => 'Publikasi Berhasil',
            default => ucfirst(str_replace('_', ' ', $type)),
        };
    }
}
