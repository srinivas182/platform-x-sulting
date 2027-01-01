<?php

namespace App\Modules\Billing;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Integrations\Connection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Online payment. A notice or a return to our page is only a hint: money counts after Paystack confirms it to our own question. */
final class Paystack
{
    private const string API = 'https://api.paystack.co';

    public function on(): bool
    {
        return $this->keys() !== null;
    }

    /** Starts a payment for what is still owed and returns Paystack's own page. */
    public function start(Invoice $i): string
    {
        $keys = $this->keys() ?? throw ValidationException::withMessages(['pay' => 'Online payment is not available right now. Please pay by bank transfer.']);
        $p = Payment::create(['invoice_id' => $i->id, 'method' => 'card', 'amount_cents' => $i->balance_cents, 'reference' => "{$i->number}-".Str::upper(Str::random(12))]);
        try {
            $r = Http::timeout(15)->withToken($keys['secret_key'])->post(self::API.'/transaction/initialize', ['email' => $i->bill_to['email'] ?? '', 'amount' => $p->amount_cents, 'currency' => 'ZAR', 'reference' => $p->reference, 'callback_url' => url("/invoices/{$i->token}/back")]);
        } catch (ConnectionException) {
            $r = null;
        }
        $url = $r?->ok() ? (string) $r->json('data.authorization_url') : '';
        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || parse_url($url, PHP_URL_HOST) !== 'checkout.paystack.com') {
            $p->update(['status' => 'failed', 'note' => 'Paystack did not open a payment page.']);
            throw ValidationException::withMessages(['pay' => 'We could not open the payment page. Try again in a minute, or pay by bank transfer.']);
        }

        return $url;
    }

    /** Asks Paystack what happened, and counts the money only if everything matches. */
    public function confirm(string $reference, Ledger $ledger): string
    {
        $p = Payment::query()->where('reference', $reference)->where('method', 'card')->where('kind', 'payment')->first();
        $keys = $this->keys();
        if ($p === null || $keys === null) {
            return 'unknown';
        }
        if ($p->cleared_at !== null) {
            return 'cleared';
        }
        $r = Http::timeout(15)->withToken($keys['secret_key'])->get(self::API.'/transaction/verify/'.rawurlencode($reference))->throw();
        $status = (string) $r->json('data.status');
        if ($status !== 'success') {
            if (in_array($status, ['failed', 'abandoned', 'reversed'], true)) {
                $p->update(['status' => $status === 'abandoned' ? 'started' : 'failed', 'note' => $status === 'abandoned' ? null : 'Paystack says this payment did not go through.']);
            }

            return $status === 'failed' ? 'failed' : 'waiting';
        }
        if ($r->json('data.reference') !== $reference || (int) $r->json('data.amount') !== $p->amount_cents || $r->json('data.currency') !== 'ZAR') {
            $p->update(['status' => 'check', 'note' => 'Paystack shows '.$r->json('data.currency').' '.number_format(((int) $r->json('data.amount')) / 100, 2, '.', ',').'. We expected '.Sums::exact($p->amount_cents).'. Check it in Paystack.']);

            return 'check';
        }
        $ledger->clear($p, now('Africa/Johannesburg'), 'Paystack');

        return 'cleared';
    }

    /** Accepts Paystack's current signature and the older one it still sends. */
    public function genuine(string $body, ?string $new, ?string $old): bool
    {
        $keys = $this->keys();
        if ($keys === null) {
            return false;
        }
        $secret = $keys['webhook_secret'] ?? '';
        if ($new !== null && $secret !== '') {
            $time = null;
            $given = [];
            foreach (explode(',', $new) as $part) {
                [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
                $k === 't' ? $time = $v : ($k === 'v1' ? $given[] = Str::after($v, ':') : null);
            }
            if ($time === null || ! ctype_digit($time) || abs(now()->getTimestamp() - (int) $time) > 300) {
                return false;
            }
            $mine = hash_hmac('sha512', "{$time}.{$body}", $secret);

            return array_any($given, fn (string $g): bool => hash_equals($mine, $g));
        }

        return $old !== null && hash_equals(hash_hmac('sha512', $body, $keys['secret_key']), $old);
    }

    /** @return array<string, string>|null */
    private function keys(): ?array
    {
        return Connection::query()->where('provider', 'paystack')->where('status', 'on')->first()?->credentials;
    }
}
