<?php

namespace App\Modules\Checks;

use App\Modules\Checks\Models\CheckResult;
use App\Modules\Settings\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

/** Sends the person their own report. The job carries only an id, never answers. */
class ReportMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public int $result) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [15, 60, 300];
    }

    public function envelope(): Envelope
    {
        $s = app(Settings::class);

        return new Envelope(subject: 'Your '.$this->find()->version->check->name.' report', replyTo: [new Address($s->text('brand.email'), $s->text('brand.name'))]);
    }

    public function content(): Content
    {
        $r = $this->find();

        return new Content(view: 'mail.report', with: ['brand' => app(Settings::class)->text('brand.name'), 'person' => Str::before($r->enquiry->name ?? 'there', ' '), 'check' => $r->version->check->name, 'gap' => $r->result['gap'], 'url' => url("/results/{$r->token}")]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        $r = $this->find();

        return [Attachment::fromData(fn (): string => app(Report::class)->pdf($r), Str::slug($r->version->check->name).'-report.pdf')->withMime('application/pdf')];
    }

    private function find(): CheckResult
    {
        return CheckResult::query()->with(['version.check.service', 'enquiry'])->findOrFail($this->result);
    }
}
