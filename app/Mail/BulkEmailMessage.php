<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/** One person's copy of a bulk email: plain text from the admin, a footer to unsubscribe. */
class BulkEmailMessage extends Mailable
{
    public function __construct(
        public string $subjectLine,
        public string $bodyText,
        public string $unsubscribeUrl,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.bulk',
            text: 'emails.bulk-text',
            with: ["html" => self::toHtml($this->bodyText), "text" => $this->bodyText],
        );
    }

    public function headers(): Headers
    {
        return new Headers(text: ['List-Unsubscribe' => '<'.$this->unsubscribeUrl.'>']);
    }

    /** Escaped, with line breaks and clickable web addresses. */
    public static function toHtml(string $text): string
    {
        $safe = e($text);
        $safe = preg_replace('~(https?://[^\s<]+)~i', '<a href="$1">$1</a>', $safe) ?? $safe;

        return nl2br($safe, false);
    }

    /** {name} becomes the first name. */
    public static function personalise(string $text, ?string $name): string
    {
        $first = trim((string) strtok(trim((string) $name), ' '));

        return str_replace('{name}', $first !== '' ? $first : 'there', $text);
    }
}
