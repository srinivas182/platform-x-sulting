<?php

namespace App\Modules\Billing;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Tells staff that something needs them. Client names stay in HQ. */
class StaffNotice extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $line, public string $path) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->line);
    }

    public function content(): Content
    {
        return new Content(htmlString: '<p>'.e($this->line).'.</p><p><a href="'.e(url($this->path)).'">Open it in HQ</a></p>');
    }
}
