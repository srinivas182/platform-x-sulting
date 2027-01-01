<?php

namespace App\Modules\Integrations\Http;

use App\Modules\Audit\Audit;
use App\Modules\Integrations\Connection;
use App\Modules\Integrations\Provider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class IntegrationController
{
    public function index(): Response
    {
        $saved = Connection::all()->keyBy('provider');

        return Inertia::render('hq/integrations', [
            'providers' => array_map(function (Provider $p) use ($saved): array {
                /** @var Connection|null $c */
                $c = $saved->get($p->value);

                return [
                    'id' => $p->value, 'label' => $p->label(), 'purpose' => $p->purpose(), 'without' => $p->without(),
                    // Secrets never leave the server again. The screen only learns that one is saved.
                    'fields' => array_map(fn (array $f): array => [...$f, 'saved' => isset($c?->credentials[$f['name']]), 'value' => $f['secret'] ? '' : ($c->credentials[$f['name']] ?? '')], $p->fields()),
                    'status' => $c->status ?? 'off', 'message' => $c?->last_message, 'tested' => $c?->last_tested_at?->toIso8601String(),
                ];
            }, Provider::cases()),
        ]);
    }

    public function save(Request $request, Provider $provider): RedirectResponse
    {
        $current = Connection::query()->where('provider', $provider->value)->first();
        $rules = $names = [];
        foreach ($provider->fields() as $f) {
            $keep = $f['secret'] && isset($current?->credentials[$f['name']]);
            $rules[$f['name']] = [$keep || ! empty($f['optional']) ? 'nullable' : 'required', ...match ($f['name']) {
                'port' => ['integer', 'in:25,465,587,2525'], 'from' => ['email'], default => ['string'],
            }, 'max:1000'];
            $names[$f['name']] = mb_strtolower($f['label']);
        }
        if (isset($rules['port'])) {
            $rules['port'] = ['required', 'in:25,465,587,2525'];
        }
        $data = array_filter($request->validate($rules, ['required' => 'Add the :attribute.'], $names), fn ($v): bool => $v !== null);
        $credentials = array_map(fn ($v): string => trim((string) $v), $data) + ($current->credentials ?? []);

        $result = $provider->test($credentials);
        Connection::updateOrCreate(['provider' => $provider->value], [
            'credentials' => $credentials, 'status' => $result['ok'] ? 'on' : 'problem', 'last_message' => $result['message'],
            'last_tested_at' => now(), 'updated_by' => $request->user()?->getKey(),
        ]);
        Audit::record('Integrations', 'saved', "Saved {$provider->label()} details. ".($result['ok'] ? 'Test passed.' : 'Test failed.'));

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function test(Provider $provider): RedirectResponse
    {
        $c = Connection::query()->where('provider', $provider->value)->firstOrFail();
        $result = $provider->test($c->credentials);
        $c->update(['status' => $result['ok'] ? 'on' : 'problem', 'last_message' => $result['message'], 'last_tested_at' => now()]);

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function disconnect(Provider $provider): RedirectResponse
    {
        Connection::query()->where('provider', $provider->value)->firstOrFail()->delete();
        Audit::record('Integrations', 'disconnected', "Disconnected {$provider->label()} and deleted its keys");

        return back()->with('success', "{$provider->label()} is disconnected and its keys are deleted.");
    }
}
