<?php

namespace App\Modules\Api\Http;

use App\Modules\Api\AddLead;
use App\Modules\Api\Models\ApiKey;
use App\Modules\Api\Show;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Version 1 for other systems. docs/api/openapi.json describes it, and a test keeps the two the same. */
class ApiController
{
    public function about(Request $request): JsonResponse
    {
        $k = self::key($request);

        return response()->json(['data' => ['name' => $k->name, 'rights' => $k->rights, 'expires_on' => $k->expires_on->toDateString(), 'version' => 1]]);
    }

    public function leads(Request $request): JsonResponse
    {
        $d = $request->validate(['stage' => ['nullable', Rule::in(array_keys(Lead::STAGES))]]);
        $clients = in_array('clients.read', self::key($request)->rights, true);

        return $this->pages($request, Lead::query()->with(['person', 'service', 'owner'])->when($d['stage'] ?? null, fn (Builder $q, string $s) => $q->where('stage', $s)), fn (Lead $l): array => Show::lead($l, $clients));
    }

    public function lead(Request $request, string $reference): JsonResponse
    {
        return response()->json(['data' => Show::lead(Lead::query()->where('reference', $reference)->firstOrFail(), in_array('clients.read', self::key($request)->rights, true))]);
    }

    public function addLead(Request $request, AddLead $add): JsonResponse
    {
        $d = $request->validate([
            'name' => 'required|string|max:120', 'email' => 'required|email|max:190', 'phone' => 'nullable|string|max:40|regex:/^[0-9 +()\-]+$/', 'company' => 'nullable|string|max:160', 'message' => 'required|string|min:5|max:4000',
            'service' => 'nullable|string|exists:services,code', 'source' => 'nullable|string|max:60|regex:/^[\pL\pN _.\-]+$/u',
            'may_email_marketing' => 'boolean', 'permission_text' => 'nullable|required_if:may_email_marketing,true|string|min:10|max:300',
        ], ['permission_text.required_if' => 'Send the exact words the person agreed to.', 'phone.regex' => 'Use numbers only, for example 082 123 4567.']);
        $repeat = $request->header('Idempotency-Key');
        if ($repeat !== null && (strlen($repeat) < 8 || strlen($repeat) > 100)) {
            return WithKey::error(422, 'not_valid', 'Idempotency-Key must have 8 to 100 characters.');
        }
        [$lead, $new] = $add->take(self::key($request), $d, $repeat);
        if ($lead === null) {
            return WithKey::error(409, 'repeat_differs', 'This Idempotency-Key was used with other details.');
        }

        return response()->json(['data' => Show::lead($lead, in_array('clients.read', self::key($request)->rights, true))], $new ? 201 : 200);
    }

    public function people(Request $request): JsonResponse
    {
        return $this->pages($request, Person::query()->current(), Show::person(...));
    }

    public function companies(Request $request): JsonResponse
    {
        return $this->pages($request, Company::query()->current()->with('sector'), Show::company(...));
    }

    public function invoices(Request $request): JsonResponse
    {
        return $this->pages($request, Invoice::query()->with('lead')->whereNotNull('number'), Show::invoice(...));
    }

    public function invoice(string $number): JsonResponse
    {
        return response()->json(['data' => Show::invoice(Invoice::query()->where('number', $number)->firstOrFail())]);
    }

    public function description(): BinaryFileResponse
    {
        return response()->file(base_path('docs/api/openapi.json'), ['Content-Type' => 'application/json']);
    }

    /**
     * Oldest change first, so a system can keep up by asking again from where it stopped.
     *
     * @template T of Model
     *
     * @param  Builder<T>  $q
     * @param  Closure(T): array<string, mixed>  $show
     */
    private function pages(Request $request, Builder $q, Closure $show): JsonResponse
    {
        $d = $request->validate(['limit' => 'nullable|integer|min:1|max:100', 'changed_since' => 'nullable|date', 'cursor' => 'nullable|string|max:300']);
        $page = $q->when($d['changed_since'] ?? null, fn (Builder $w, string $t) => $w->where($w->getModel()->qualifyColumn('updated_at'), '>=', Carbon::parse($t)->utc()))
            ->orderBy('updated_at')->orderBy('id')->cursorPaginate((int) ($d['limit'] ?? 50), ['*'], 'cursor', $d['cursor'] ?? null);

        return response()->json(['data' => array_map($show, $page->items()), 'next_cursor' => $page->nextCursor()?->encode()]);
    }

    private static function key(Request $request): ApiKey
    {
        /** @var ApiKey */
        return $request->attributes->get('key');
    }
}
