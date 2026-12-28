<?php

namespace App\Mail;

use App\Models\AdminInvitation;
use App\Services\TimezoneService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content as MailContent;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdminInvitationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly AdminInvitation $invitation,
        public readonly string $acceptUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: '[SIMKONTEN] Undangan Akun Administrator',
        );
    }

    public function content(): MailContent
    {
        $timezoneService = app(TimezoneService::class);
        $expiresAtWita = $timezoneService->formatWita($this->invitation->expires_at, 'd M Y, H:i') . ' WITA';

        return new MailContent(
            view: 'emails.admin-invitation',
            with: [
                'invitation' => $this->invitation,
                'inviterName' => $this->invitation->inviter?->name ?? 'Administrator',
                'acceptUrl' => $this->acceptUrl,
                'expiresAtWita' => $expiresAtWita,
            ],
        );
    }
}
