<?php

namespace App\Modules\Sharing\Http;

use App\Modules\Checks\Http\CheckController;
use App\Modules\Checks\Models\Check;
use App\Modules\Identity\Permission;
use App\Modules\Settings\Settings;
use App\Modules\Sharing\CardImage;
use App\Modules\Sharing\Models\Card;
use App\Modules\Sharing\Models\Link;
use App\Modules\Sharing\Programme;
use App\Modules\Sharing\Sharers;
use App\Modules\Website\SiteData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** What a friend sees after opening a shared link. */
class ShareController
{
    /** Programs that fetch a link to draw its preview are not visitors. */
    private const string ROBOTS = '/bot|crawl|spider|facebookexternalhit|whatsapp|preview|embedly|slurp|headless|curl|python/i';

    public function __construct(private SiteData $site, private Programme $programme, private Settings $settings) {}

    public function open(Request $request, CheckController $checks, string $code, ?int $card = null): Response|RedirectResponse
    {
        $link = Link::query()->with(['person', 'user'])->where('code', $code)->first();
        if (! $link) {
            return redirect('/');
        }
        // A withdrawn or unknown card still leads somewhere useful.
        $card = $card ? Card::query()->live()->with('service')->whereKey($card)->first() : null;
        $via = $request->string('v')->value();
        $via = isset(Card::CHANNELS[$via]) ? $via : 'link';
        $mine = (int) $request->user()?->getKey() !== 0;
        if (! $mine && $link->paused_at === null && ! preg_match(self::ROBOTS, (string) $request->userAgent())) {
            $this->remember($request, $link, $card, $via);
        }
        $from = ['name' => $link->firstName(), 'pays' => $this->programme->earns($link), 'days' => $this->days(), 'kept' => $request->cookies->has('ref'), 'code' => $link->code];
        $path = "/s/{$code}".($card ? "/{$card->id}" : '');
        $meta = $card ? [...$this->site->meta($card->headline, $card->line, $path, false), 'image' => url("/cards/{$card->id}.png?".$card->updated_at->getTimestamp())] : $this->site->meta('Free checks', 'A few questions, a clear score and the one thing to look at first.', $path, false);
        $check = $card?->service_id ? Check::query()->live()->with(['service', 'version'])->where('service_id', $card->service_id)->first() : null;
        if ($check) {
            return $checks->page($check, $meta, $from);
        }

        return Inertia::render('site/checks', ['checks' => $this->site->checks(), 'from' => $from, 'meta' => $meta]);
    }

    /** Kept for longer only when the visitor presses the button. */
    public function keep(Request $request): RedirectResponse
    {
        $s = (array) $request->session()->get('source', []);
        if (! empty($s['ref']) && $this->days() > 0) {
            cookie()->queue(cookie('ref', json_encode(array_intersect_key($s, array_flip(['ref', 'card', 'via', 'ref_at'])), JSON_THROW_ON_ERROR), $this->days() * 1440, sameSite: 'lax'));
        }

        return back()->with('success', 'Done. We will remember who sent you, on this device only.');
    }

    public function picture(CardImage $image, string $code, Card $card, string $size): HttpResponse
    {
        $link = Link::query()->with(['person', 'user'])->where('code', $code)->firstOrFail();
        abort_unless(Card::query()->live()->whereKey($card->id)->exists(), 404);

        return $this->png($image->png($card, $size, $size === 'wide' ? null : url("/s/{$code}/{$card->id}?v=qr"), $link->firstName()), "{$card->name} {$size}");
    }

    /** The picture other websites show when a link is pasted. Staff can also see cards that are not live. */
    public function preview(Request $request, CardImage $image, Card $card): HttpResponse
    {
        abort_unless(Card::query()->live()->whereKey($card->id)->exists() || $request->user()?->allows(Permission::ContentView), 404);
        $size = $request->string('size')->value();

        return $this->png($image->png($card, isset(CardImage::SIZES[$size]) ? $size : 'wide', isset(CardImage::SIZES[$size]) && $size !== 'wide' ? url('/') : null), $card->name);
    }

    public function join(): Response
    {
        return Inertia::render('site/join', ['meta' => $this->site->meta('Get your sharing page', 'For people who already know us.', '/refer/join', false)]);
    }

    public function ask(Request $request, Sharers $sharers): RedirectResponse
    {
        $d = $request->validate(['email' => 'required|email|max:190']);
        if (! $request->filled('website')) {
            $sharers->ask(mb_strtolower(trim($d['email'])));
        }

        return back()->with('success', 'Thank you. If we know this address, your link is on its way.');
    }

    private function remember(Request $request, Link $link, ?Card $card, string $via): void
    {
        $s = (array) $request->session()->get('source', ['landed' => '/'.ltrim($request->path(), '/'), 'from' => null, 'campaign' => null, 'channel' => null]);
        // Whoever shared first stays. A later link does not replace them.
        if (empty($s['ref']) || ! Link::query()->where('code', $s['ref'])->whereNull('paused_at')->exists()) {
            $request->session()->put('source', [...$s, 'ref' => $link->code, 'card' => $card ? (string) $card->id : null, 'via' => $via, 'ref_at' => now()->toIso8601String()]);
        }
        $seen = "shared.{$link->id}-".($card->id ?? 0);
        if (! $request->session()->has($seen)) {
            $request->session()->put($seen, true);
            DB::statement('INSERT INTO share_opens (link_id, card_id, channel, day, opens) VALUES (?, ?, ?, ?, 1) ON CONFLICT (link_id, COALESCE(card_id, 0), channel, day) DO UPDATE SET opens = share_opens.opens + 1', [$link->id, $card?->id, $via, now('Africa/Johannesburg')->toDateString()]);
        }
    }

    private function days(): int
    {
        return (int) $this->settings->get('referral.days');
    }

    private function png(string $bytes, string $name): HttpResponse
    {
        return response($bytes, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=86400', 'Content-Disposition' => 'inline; filename="'.str($name)->slug().'.png"']);
    }
}
