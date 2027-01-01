<?php

namespace App\Modules\Messaging;

use App\Modules\Billing\BillingMail;
use App\Modules\Crm\Models\Person;
use Illuminate\Mail\Events\MessageSent;

/** Every email we send to a client shows on their story, by its subject only. */
final class MailStory
{
    public function handle(MessageSent $e): void
    {
        // Proposals and invoices already have their own lines.
        if (($e->data['__laravel_mailable'] ?? null) === BillingMail::class) {
            return;
        }
        foreach ($e->message->getTo() as $to) {
            $p = Person::query()->withEmail($to->getAddress())->first();
            if ($p) {
                SendMessage::note($p->id, 'sent', (string) $e->message->getSubject());
            }
        }
    }
}
