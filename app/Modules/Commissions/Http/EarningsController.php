<?php

namespace App\Modules\Commissions\Http;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Commissions\Earnings;
use App\Modules\Commissions\Models\Commission;
use App\Modules\Commissions\Models\Payee;
use App\Modules\Commissions\Models\PayoutItem;
use App\Modules\Commissions\Paying;
use App\Modules\Crm\Models\Person;
use App\Modules\Engagements\PortalMail;
use App\Modules\Identity\Role;
use App\Modules\Settings\Settings;
use App\Modules\Sharing\Sharers;
use App\Support\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** A person's own earnings, statements and bank details. */
class EarningsController
{
    /** South African banks with their universal branch codes are entered by the person, so nothing is guessed. */
    private const array TYPES = ['Current', 'Savings', 'Transmission'];

    public function __construct(private Sharers $sharers) {}

    public function show(Request $request, Earnings $earnings): Response
    {
        $u = $this->user($request);

        return Inertia::render('portal/earnings', [...$earnings->for($this->person($u)), 'types' => self::TYPES, 'twoStep' => $u->two_factor_confirmed_at !== null, 'agent' => $u->hasRole(Role::Agent)]);
    }

    public function payee(Request $request, Paying $paying): RedirectResponse
    {
        $u = $this->user($request);
        $p = $this->person($u);
        if ($u->two_factor_confirmed_at === null) {
            throw ValidationException::withMessages(['account' => 'Turn on two-step sign-in first. It protects your money.']);
        }
        $old = Payee::query()->where('person_id', $p->id)->first();
        abort_if($old === null && ! $paying->qualifies($p->id), 409);
        $request->merge(['account' => preg_replace('/\D/', '', (string) $request->input('account')), 'branch' => preg_replace('/\D/', '', (string) $request->input('branch'))]);
        $d = $request->validate(['password' => 'required|current_password', 'kind' => 'required|in:person,company', 'legal_name' => 'required|string|max:160', 'tax_number' => 'nullable|digits:10', 'vat_number' => 'nullable|digits:10', 'bank' => 'required|string|max:80', 'branch' => 'required|digits:6', 'account' => 'required|digits_between:6,16', 'account_type' => ['required', Rule::in(self::TYPES)], 'mine' => 'accepted'], ['password.current_password' => 'That is not your password.', 'branch.digits' => 'A branch code has 6 digits.', 'account.digits_between' => 'Check the account number.', 'tax_number.digits' => 'A tax number has 10 digits.', 'vat_number.digits' => 'A VAT number has 10 digits.', 'mine.accepted' => 'Tick this to confirm.']);
        Payee::query()->updateOrCreate(['person_id' => $p->id], [...collect($d)->except(['password', 'mine'])->all(), 'last4' => substr($d['account'], -4), 'account_key' => Payee::key($d['branch'], $d['account']), 'status' => 'new', 'withhold' => null, 'checked_by' => null, 'checked_at' => null, 'note' => null, ...($old && $old->account_key !== Payee::key($d['branch'], $d['account']) ? ['changed_at' => now()] : [])]);
        Audit::record('Commission', 'bank details', "{$p->name} ".($old ? 'changed' : 'gave').' their bank details', $p, money: true);
        rescue(fn () => Mail::to($u->email)->queue(new PortalMail($u->name, 'Your bank details were '.($old ? 'changed' : 'saved').'. If this was not you, write to us now', '/portal/earnings')));

        return back()->with('success', 'Saved. We check new details before we pay.');
    }

    public function ask(Request $request, Commission $commission): RedirectResponse
    {
        $p = $this->person($this->user($request));
        abort_if($commission->person_id !== $p->id, 404);
        $d = $request->validate(['body' => 'required|string|max:2000'], ['body.required' => 'Write your question first.']);
        $commission->notes()->create(['from_team' => false, 'name' => $p->name, 'body' => $d['body'], 'created_at' => now()]);

        return back()->with('success', 'Your question is with our finance team.');
    }

    public function statement(Request $request, PayoutItem $item): HttpResponse
    {
        abort_if($item->person_id !== $this->person($this->user($request))->id || $item->status !== 'paid', 404);

        return self::paper($item);
    }

    public static function paper(PayoutItem $i): HttpResponse
    {
        $i->load(['lines.lead', 'lines.referral', 'payout']);
        $s = app(Settings::class);
        $html = view('pdf.statement', ['i' => $i, 'legal' => $s->text('billing.legal_name') ?: $s->text('brand.name'), 'address' => $s->text('billing.address'), 'email' => $s->text('brand.email'), 'brand' => $s->text('brand.name')])->render();

        return response(app(Pdf::class)->make($html, $i->statement), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"{$i->statement}.pdf\"", 'Cache-Control' => 'private, no-store']);
    }

    private function person(User $u): Person
    {
        return Person::query()->findOrFail($this->sharers->link($u)->person_id);
    }

    private function user(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}
