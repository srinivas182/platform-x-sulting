<?php

namespace App\Modules\Health;

use App\Modules\Api\Models\ApiKey;
use App\Modules\Api\Models\Hook;
use App\Modules\Booking\Models\Host;
use App\Modules\Files\Scanner;
use App\Modules\Integrations\Connection;
use App\Modules\Integrations\Provider;
use App\Modules\Messaging\Models\Outbox;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/** How the platform feels, in plain words. Each line says what to do when something is wrong. */
final class Health
{
    public function __construct(private Scanner $scanner) {}

    /** @return list<array{id: string, label: string, state: string, text: string, fix: string|null, href: string|null}> */
    public function all(): array
    {
        $out = [];
        $add = function (string $id, string $label, string $state, string $text, ?string $fix = null, ?string $href = null) use (&$out): void {
            $out[] = compact('id', 'label', 'state', 'text', 'fix', 'href');
        };
        $tech = 'Ask your technical person to look at it today.';
        $live = app()->isProduction();

        $age = fn (string $k): ?int => ($t = Cache::get($k)) === null ? null : max(0, now()->getTimestamp() - (int) $t);
        $clock = $age('beat:schedule');
        $add('clock', 'Timed work', $clock !== null && $clock < 300 ? 'good' : 'bad', $clock !== null && $clock < 300 ? 'Reminders, invoices and workflows start on time.' : 'Reminders, invoices and workflows do not start.', 'The scheduler is not running. '.$tech);
        $queue = $age('beat:queue');
        $add('queue', 'Messages going out', $queue !== null && $queue < 600 ? 'good' : 'bad', $queue !== null && $queue < 600 ? 'Emails and background work are moving.' : 'Emails and background work are waiting. Nothing is lost.', 'The worker is not running. '.$tech);

        $failed = DB::table('failed_jobs')->count();
        $add('failed', 'Work that did not finish', $failed === 0 ? 'good' : 'warn', $failed === 0 ? 'Nothing is stuck.' : ($failed === 1 ? 'One piece of work' : "{$failed} pieces of work").' did not finish after several tries.', 'See the list below. Fix the cause, then try again.');
        $lost = Outbox::query()->where('status', 'failed')->where('updated_at', '>=', now()->subDays(7))->count();
        $add('messages', 'Campaign and workflow messages', $lost === 0 ? 'good' : 'warn', $lost === 0 ? 'None failed in the last 7 days.' : ($lost === 1 ? 'One message' : "{$lost} messages").' could not be sent in the last 7 days.', 'Check the address or the connection, then send again by hand.', '/hq/integrations');

        $c = Connection::query()->get()->keyBy('provider');
        foreach (Provider::cases() as $p) {
            $s = $c->get($p->value)?->status;
            if ($s !== 'on' && ($p === Provider::Email || $s !== null)) {
                $add("link-{$p->value}", $p->label(), $p === Provider::Email ? 'bad' : 'warn', $s === null ? "Not connected. {$p->without()}" : "The connection has a problem. {$p->without()}", 'Open integrations and test it again.', '/hq/integrations');
            }
        }
        if (Host::query()->where('active', true)->get()->contains(fn (Host $h): bool => $h->stale())) {
            $add('calendar', 'Linked calendar', 'warn', 'One person’s calendar stopped working, so nobody can book them.', 'Copy the private calendar link again.', '/hq/meetings');
        }

        $paused = Hook::query()->where('paused_why', 'like', 'A message failed%')->pluck('name')->all();
        $stuck = Hook::query()->whereNull('paused_at')->whereHas('deliveries', fn ($q) => $q->where('status', 'waiting')->where('tries', '>', 2))->pluck('name')->all();
        if ($paused || $stuck) {
            $add('outside', 'Messages to other systems', $paused ? 'bad' : 'warn', implode(', ', [...$paused, ...$stuck]).($paused ? ' does not accept our messages, so we stopped sending them.' : ' does not answer. We keep trying.'), 'Ask the people who run that system. Then start it again.', '/hq/outside');
        }
        $ending = ApiKey::query()->whereNull('ended_at')->whereBetween('expires_on', [now('Africa/Johannesburg')->toDateString(), now('Africa/Johannesburg')->addDays(14)->toDateString()])->pluck('name')->all();
        if ($ending) {
            $add('keys', 'Keys that end soon', 'warn', implode(', ', $ending).' cannot reach us after its key ends.', 'Make a new key and give it to them before that day.', '/hq/outside');
        }

        $scan = $this->scanner->on() ? $this->scanner->answers() : null;
        $add('virus', 'Virus check on files', $scan ? 'good' : ($live || $scan === false ? 'bad' : 'warn'), $scan ? 'Every uploaded file is checked.' : ($live || $scan === false ? 'Files cannot be checked, so nobody can upload.' : 'Not set up on this copy. Files are accepted without a check.'), 'The virus scanner is not running. '.$tech);

        $backup = $age('backup:last');
        $add('backup', 'Backups', $backup !== null && $backup < 93600 ? 'good' : ($live ? 'bad' : 'warn'), $backup === null ? 'No backup has been reported yet.' : 'The last full backup is '.($backup < 7200 ? 'less than two hours' : round($backup / 3600).' hours').' old.', 'A full backup must run every night. '.$tech);
        $tried = Cache::get('backup:tested');
        $add('restore', 'Restore test', $tried && now()->getTimestamp() - (int) $tried < 92 * 86400 ? 'good' : 'warn', $tried ? 'The last restore test was on '.now()->setTimestamp((int) $tried)->timezone('Africa/Johannesburg')->format('j F Y').'.' : 'Nobody has tried to bring back a backup yet.', 'Try it every three months. The steps are in docs/operations.md.');

        $errors = Trouble::today('error');
        $add('errors', 'Errors', $errors === 0 ? 'good' : ($errors < 20 ? 'warn' : 'bad'), $errors === 0 ? 'None in the last 24 hours.' : ($errors === 1 ? 'One page or job failed' : "{$errors} pages or jobs failed").' in the last 24 hours.', $tech);
        $speed = Timer::day();
        $share = $speed['all'] > 0 ? $speed['slow'] / $speed['all'] : 0;
        $add('speed', 'Speed', $share <= 0.05 ? 'good' : 'warn', $speed['all'] === 0 ? 'No pages opened yet.' : ($share <= 0.05 ? 'At least 95% of pages opened within one second.' : round($share * 100).'% of pages took longer than one second.'), 'See which pages below. '.$tech);
        $signin = Trouble::today('signin');
        $add('signin', 'Sign-in attempts', $signin < 1 ? 'good' : 'warn', $signin < 1 ? 'Nothing unusual in the last 24 hours.' : 'Someone tried many wrong passwords in the last 24 hours. Two-step sign-in kept them out.', 'Ask staff if it was them. Open history to see who signed in.', '/hq/history?area=Sign-in');

        $free = @disk_free_space(storage_path());
        $size = @disk_total_space(storage_path());
        $room = $free && $size ? $free / $size : 1;
        $add('disk', 'Space for files', $room > 0.15 ? 'good' : ($room > 0.05 ? 'warn' : 'bad'), round($room * 100).'% is free.', 'Add space before it is full. '.$tech);
        $add('pages', 'Ready pages for search engines', $this->renderer() ? 'good' : 'warn', $this->renderer() ? 'Visitors and search engines get finished pages.' : 'Pages still open, but more slowly, and search engines see less.', 'The page renderer is not running. '.$tech);

        foreach ($out as &$o) {
            if ($o['state'] === 'good') {
                $o['fix'] = $o['href'] = null;
            }
        }
        usort($out, fn (array $a, array $b): int => array_search($a['state'], ['bad', 'warn', 'good'], true) <=> array_search($b['state'], ['bad', 'warn', 'good'], true));

        return $out;
    }

    private ?bool $renders = null;

    private function renderer(): bool
    {
        try {
            return $this->renders ??= ! config('inertia.ssr.enabled') || Http::timeout(2)->get(rtrim((string) config('inertia.ssr.url'), '/').'/health')->ok();
        } catch (Throwable) {
            return $this->renders = false;
        }
    }
}
