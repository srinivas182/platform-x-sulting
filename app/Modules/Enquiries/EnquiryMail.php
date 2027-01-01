<?php

namespace App\Modules\Enquiries;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Tells the team to look in HQ. Personal details stay out of the email. */
class EnquiryMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $enquiry) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'A new enquiry is waiting');
    }

    public function content(): Content
    {
        return new Content(htmlString: '<p>Someone has asked for help on the website.</p><p><a href="'.e(route('hq.enquiries')).'">Open the enquiry in HQ</a></p>');
    }
}
