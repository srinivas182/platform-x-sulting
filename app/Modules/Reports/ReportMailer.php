<?php

namespace App\Modules\Reports;

use App\Models\User;
use App\Modules\Settings\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The report someone asked for, as a PDF. */
class ReportMailer extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $user, public string $view_, public string $every) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your '.mb_strtolower(Numbers::NAMES[$this->view_]).' report');
    }

    public function content(): Content
    {
        $u = User::query()->findOrFail($this->user);

        return new Content(view: 'mail.billing', with: ['brand' => app(Settings::class)->text('brand.name'), 'person' => explode(' ', $u->name)[0], 'lines' => ['Your report is attached. It shows totals only. Open it in HQ to see the records behind each number.', 'You can stop these emails on the same page.'], 'button' => 'Open the report', 'url' => url('/hq/reports?view='.$this->view_)]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        $p = Period::of($this->every === 'month' ? 'before' : '30');

        return [Attachment::fromData(fn (): string => app(ReportPaper::class)->make($this->view_, $p), "{$this->view_}-report.pdf")->withMime('application/pdf')];
    }
}
