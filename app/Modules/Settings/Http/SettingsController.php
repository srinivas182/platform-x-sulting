<?php

namespace App\Modules\Settings\Http;

use App\Models\User;
use App\Modules\Settings\Definition;
use App\Modules\Settings\Models\SettingValue;
use App\Modules\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController
{
    public function index(Settings $settings): Response
    {
        return Inertia::render('hq/settings', [
            'settings' => array_values(array_map(fn (Definition $d): array => [
                'key' => $d->key, 'group' => $d->group, 'label' => $d->label, 'help' => $d->help, 'type' => $d->type, 'money' => $d->money,
                'value' => $d->type === 'money' ? ((int) $settings->get($d->key)) / 100 : $settings->get($d->key),
                'shown' => $settings->isSet($d->key) ? $d->show($settings->get($d->key)) : 'Not set yet',
                'set' => $settings->isSet($d->key),
                'sample' => $settings->isSample($d->key),
                'history' => $settings->history($d->key)->map(fn (SettingValue $r): array => [
                    'id' => $r->id, 'shown' => $d->show($r->value), 'starts' => $r->starts_at->toIso8601String(), 'future' => $r->starts_at->isFuture(),
                    'by' => $r->author->name ?? 'System', 'reason' => $r->reason,
                ]),
            ], $settings->definitions())),
        ]);
    }

    public function update(Request $request, Settings $settings, string $key): RedirectResponse
    {
        abort_unless(array_key_exists($key, $settings->definitions()), 404);
        $definition = $settings->definition($key);
        $changed = $definition->money && $definition->store($request->input('value')) !== $settings->get($key);
        $data = $request->validate([
            'value' => $definition->rules(),
            'starts_on' => ['nullable', 'date_format:Y-m-d', 'after:today'],
            'reason' => [$changed ? 'required' : 'nullable', 'string', 'max:200'],
        ], ['reason.required' => 'Add a short reason. It is kept in the history.', 'starts_on.after' => 'Choose a date after today, or start now.']);
        /** @var User $by */
        $by = $request->user();
        $start = empty($data['starts_on']) ? now() : Carbon::createFromFormat('Y-m-d H:i', $data['starts_on'].' 00:00', 'Africa/Johannesburg');
        abort_if($start === null, 422);
        $approving = $settings->isSample($key);
        $settings->change($key, $data['value'], $start->utc(), $data['reason'] ?? null, $by);

        return back()->with('success', $start->isFuture() ? "{$definition->label} will change on {$start->format('j F Y')}." : $definition->label.($approving ? ' is approved and in use.' : ' is saved and in use.'));
    }
}
