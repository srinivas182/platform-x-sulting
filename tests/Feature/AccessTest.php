<?php

use App\Models\User;
use App\Modules\Audit\AuditEntry;
use App\Modules\Identity\InvitationMail;
use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Role;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Page;
use PragmaRX\Google2FA\Google2FA;

function inviteLink(array $roles = ['sales']): string
{
    Mail::fake();
    test()->actingAs(staff())->post('/hq/people/invite', ['name' => 'Lindi M', 'email' => 'Lindi@Example.com', 'roles' => $roles])->assertSessionHasNoErrors();
    auth()->logout();
    $url = '';
    Mail::assertQueued(InvitationMail::class, function (InvitationMail $m) use (&$url): bool {
        $url = $m->url;

        return $m->hasTo('lindi@example.com');
    });

    return $url;
}

test('every HQ page names the permission it needs', function () {
    foreach (Route::getRoutes() as $route) {
        if (str_starts_with($route->uri(), 'hq')) {
            $guards = array_filter($route->gatherMiddleware(), fn ($m) => is_string($m) && str_starts_with($m, 'allow:'));
            expect($guards)->not->toBeEmpty("{$route->uri()} has no permission");
            expect($route->gatherMiddleware())->toContain('staff');
        }
    }
});

test('each role opens only its own pages', function (string $role, array $open) {
    $user = staff($role);
    foreach (['/hq', '/hq/people', '/hq/settings', '/hq/integrations', '/hq/history'] as $url) {
        $this->actingAs($user)->get($url)->assertStatus(in_array($url, $open, true) ? 200 : 403);
    }
})->with([
    ['admin', ['/hq', '/hq/people', '/hq/settings', '/hq/integrations', '/hq/history']],
    ['marketing', ['/hq']], ['sales', ['/hq']], ['consultant', ['/hq']],
    ['finance', ['/hq', '/hq/settings', '/hq/history']],
    ['partner', []], ['agent', []], ['affiliate', []], ['client', []],
]);

test('visitors are sent to sign in, and nobody can register', function () {
    $this->get('/hq')->assertRedirect('/login');
    $this->get('/register')->assertNotFound();
});

test('staff cannot open HQ before two-step sign-in is on', function () {
    $user = User::factory()->withoutTwoFactor()->create();
    $this->actingAs($user)->get('/hq')->assertRedirect('/two-step');
});

test('an invited person joins, turns on two-step and gets recovery codes', function () {
    $url = inviteLink();
    $this->get($url)->assertInertia(fn (Page $p) => $p->component('auth/accept-invitation')->where('invitation.email', 'lindi@example.com'));
    $this->post($url, ['name' => 'Lindi M', 'password' => 'four quiet blue doors', 'password_confirmation' => 'four quiet blue doors'])->assertRedirect('/two-step');
    $user = User::query()->where('email', 'lindi@example.com')->sole();
    expect($user->roles)->toBe(['sales']);

    $this->get('/two-step')->assertInertia(fn (Page $p) => $p->has('qr')->has('secret'));
    $this->post('/two-step', ['code' => '000000'])->assertSessionHasErrors('code');
    $code = app(Google2FA::class)->getCurrentOtp(decrypt($user->refresh()->two_factor_secret));
    $this->followingRedirects()->post('/two-step', ['code' => $code])->assertInertia(fn (Page $p) => $p->has('codes', 8));
    $this->get('/hq')->assertOk();
    auth()->logout();
    $this->get($url)->assertInertia(fn (Page $p) => $p->where('invitation', null));
});

test('an invitation link stops working when withdrawn, replaced or old', function () {
    $url = inviteLink();
    $i = Invitation::query()->sole();
    $this->actingAs(staff())->delete("/hq/invitations/{$i->id}")->assertSessionHas('success');
    auth()->logout();
    $this->post($url, ['name' => 'X', 'password' => 'four quiet blue doors', 'password_confirmation' => 'four quiet blue doors'])->assertRedirect($url);
    expect(User::query()->where('email', 'lindi@example.com')->exists())->toBeFalse();

    $second = inviteLink();
    $this->travel(8)->days();
    $this->get($second)->assertInertia(fn (Page $p) => $p->where('invitation', null));
});

test('portal roles cannot be given to staff accounts', function () {
    $this->actingAs(staff())->post('/hq/people/invite', ['name' => 'A', 'email' => 'a@b.co', 'roles' => ['client']])->assertSessionHasErrors('roles.0');
});

test('sign-in asks for the code, and a removed person cannot sign in', function () {
    $user = staff('sales');
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/two-factor-challenge');
    $this->assertGuest();
    $user->update(['suspended_at' => now()]);
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
});

test('removing access signs the person out on their next click', function () {
    $person = staff('sales');
    $this->actingAs(staff())->post("/hq/people/{$person->id}/suspend")->assertSessionHas('success');
    $this->actingAs($person->refresh())->get('/hq')->assertRedirect('/login');
    $this->assertGuest();
});

test('the last administrator cannot be removed or demoted', function () {
    $admin = staff();
    $this->actingAs($admin)->put("/hq/people/{$admin->id}", ['roles' => ['sales']])->assertSessionHasErrors('person');
    $this->actingAs($admin)->post("/hq/people/{$admin->id}/suspend")->assertSessionHasErrors('person');
    expect($admin->refresh()->hasRole(Role::Admin))->toBeTrue();
    staff();
    $this->actingAs($admin)->put("/hq/people/{$admin->id}", ['roles' => ['sales']])->assertSessionHasNoErrors();
    expect(AuditEntry::query()->where('area', 'People')->latest('id')->first()->changes['Roles'])->toEqual(['from' => ['admin'], 'to' => ['sales']]);
});
