<?php

namespace App\Mail;

use App\Models\Company;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Generic branded e-mail: heading, paragraphs, optional button and PDF attachments. */
class BrandedMail extends Mailable
{
    /**
     * @param  string[]  $lines
     * @param  array<int, array{name:string, data:string, mime?:string}>  $pdfs  attachments (PDF unless `mime` is given)
     */
    public function __construct(
        public ?Company $company,
        public string $subjectLine,
        public string $heading,
        public array $lines = [],
        public ?string $buttonUrl = null,
        public ?string $buttonLabel = null,
        public array $pdfs = [],
        public ?string $qrSvg = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.branded');
    }

    public function attachments(): array
    {
        return array_map(fn ($p) => Attachment::fromData(fn () => $p['data'], $p['name'])->withMime($p['mime'] ?? 'application/pdf'), $this->pdfs);
    }
}
