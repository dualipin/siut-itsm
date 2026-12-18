<?php

namespace App\Mail;

use App\Enums\VoluntarySavingsStatus;
use App\Models\VoluntarySavingsEnrollment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class VoluntarySavingsStatusMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public VoluntarySavingsEnrollment $enrollment) {}

    public function envelope(): Envelope
    {
        $fiscalYear = $this->enrollment->cycle?->fiscal_year ?? '';
        $subject = match ($this->enrollment->status) {
            VoluntarySavingsStatus::Approved => "Caja de Ahorro Voluntario {$fiscalYear}: Documentos aprobados",
            VoluntarySavingsStatus::Rejected => "Caja de Ahorro Voluntario {$fiscalYear}: Documentos con observaciones",
            default => "Actualización de Caja de Ahorro Voluntario {$fiscalYear}",
        };

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.voluntary-savings.status_updated',
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
