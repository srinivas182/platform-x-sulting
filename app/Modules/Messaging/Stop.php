<?php

namespace App\Modules\Messaging;

use App\Modules\Audit\Audit;
use App\Modules\Crm\Models\Person;

/** Takes a permission away. It works at once, for everything that is still waiting to go. */
final class Stop
{
    public static function now(Person $p, string $channel, string $how): void
    {
        [$field, $note] = $channel === 'email' ? ['may_market', 'permission_note'] : ['may_whatsapp', 'whatsapp_note'];
        $p->update([$field => false, $note => 'Asked us to stop on '.now('Africa/Johannesburg')->format('j F Y')." ({$how})."]);
        Audit::record('Clients', 'stopped', 'Someone asked us to stop '.($channel === 'email' ? 'marketing emails' : 'WhatsApp messages'), $p);
    }
}
