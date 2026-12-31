<?php

declare(strict_types=1);

use Illuminate\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\MissingAttributeException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Mmoollllee\FilamentTenantAccess\Mail\TenantInvitationMail;
use Mmoollllee\FilamentTenantAccess\Models\TenantInvitation;
use Mmoollllee\FilamentTenantAccess\Support\PendingInvitation;
use Mmoollllee\FilamentTenantAccess\Support\TenantInvitations;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\CastingInvitation;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\Tenant;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\TestRole;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\User;

function tenant(string $name = 'Acme'): Tenant
{
    return Tenant::create(['name' => $name]);
}

it('generates a token and an expiry on create', function (): void {
    $invitation = tenant()->tenantInvitations()->create([
        'email' => 'neu@example.test',
        'role' => TestRole::Editor->value,
    ]);

    expect($invitation->token)->toHaveLength(64)
        ->and($invitation->expires_at)->not->toBeNull()
        ->and($invitation->isPending())->toBeTrue();
});

it('reads a past expiry as expired and no longer pending', function (): void {
    $invitation = tenant()->tenantInvitations()->create([
        'email' => 'alt@example.test',
        'expires_at' => Carbon::now()->subDay(),
    ]);

    expect($invitation->isExpired())->toBeTrue()
        ->and($invitation->isPending())->toBeFalse();
});

/** A null expiry means "never expires" for both the check and the scope. */
it('treats a null expiry as never expiring', function (): void {
    $invitation = tenant()->tenantInvitations()->create([
        'email' => 'ewig@example.test',
        'expires_at' => null,
    ]);

    $invitation->forceFill(['expires_at' => null])->save();

    expect($invitation->fresh()->isExpired())->toBeFalse()
        ->and(TenantInvitation::query()->pending()->count())->toBe(1);
});

it('attaches the invited user with the invited role on accept', function (): void {
    $tenant = tenant();
    $user = User::create(['email' => 'neu@example.test', 'name' => 'Neu']);

    $invitation = $tenant->tenantInvitations()->create([
        'email' => 'neu@example.test',
        'role' => TestRole::Viewer->value,
    ]);

    $invitation->accept($user);

    expect($invitation->fresh()->isAccepted())->toBeTrue()
        ->and($tenant->fresh()->memberRole($user))->toBe(TestRole::Viewer);
});

/**
 * The accept link stays in the recipient's inbox, so a second click has to be
 * a no-op — not a second pivot row, and not a role reset.
 */
it('is idempotent when accepted twice', function (): void {
    $tenant = tenant();
    $user = User::create(['email' => 'neu@example.test']);

    $invitation = $tenant->tenantInvitations()->create([
        'email' => 'neu@example.test',
        'role' => TestRole::Viewer->value,
    ]);

    $invitation->accept($user);
    $tenant->addUser($user, TestRole::Admin);
    $invitation->accept($user);

    expect($tenant->users()->count())->toBe(1)
        ->and($tenant->fresh()->memberRole($user))->toBe(TestRole::Admin);
});

it('falls back to the default role when the invited role no longer exists', function (): void {
    $tenant = tenant();
    $user = User::create(['email' => 'neu@example.test']);

    $invitation = $tenant->tenantInvitations()->create([
        'email' => 'neu@example.test',
        'role' => 'a-role-we-deleted',
    ]);

    $invitation->accept($user);

    expect($tenant->fresh()->memberRole($user))->toBe(TestRole::Editor);
});

/**
 * A role taken out of the enum leaves its value behind in open invitations. An application
 * whose model casts the role would get an exception for it instead of "no role".
 */
it('has no role where the stored one no longer exists, also when the model casts it', function (): void {
    config()->set('tenant-access.models.invitation', CastingInvitation::class);

    $invitation = tenant()->tenantInvitations()->create(['email' => 'neu@example.test', 'role' => TestRole::Editor]);
    expect($invitation->fresh()->role())->toBe(TestRole::Editor);

    $invitation->newQuery()->toBase()->update(['role' => 'gone']);
    expect($invitation->fresh()->role())->toBeNull();
});

it('has no role before one is given', function (): void {
    expect((new TenantInvitation)->role())->toBeNull()
        ->and(tenant()->tenantInvitations()->create(['email' => 'neu@example.test'])->role())->toBeNull();
});

/**
 * accept() hands out the default role where an invitation has none. One that was only loaded
 * without its role has one, and it may grant less.
 */
it('does not take an invitation loaded without its role for one without a role', function (string $model): void {
    $tenant = tenant();
    $user = User::create(['email' => 'neu@example.test']);
    $tenant->tenantInvitations()->create(['email' => 'neu@example.test', 'role' => TestRole::Viewer->value]);

    $invitation = $model::query()->select('id', 'tenant_id', 'email', 'accepted_at')->sole();

    expect(fn () => $invitation->accept($user))->toThrow(MissingAttributeException::class)
        ->and($tenant->fresh()->hasUser($user))->toBeFalse()
        ->and($invitation->fresh()->isAccepted())->toBeFalse();
})->with(['the package\'s model' => TenantInvitation::class, 'one that casts the role' => CastingInvitation::class]);

it('separates pending, expired and accepted in its scopes', function (): void {
    $tenant = tenant();

    $tenant->tenantInvitations()->create(['email' => 'pending@example.test']);
    $tenant->tenantInvitations()->create([
        'email' => 'expired@example.test',
        'expires_at' => Carbon::now()->subDay(),
    ]);
    $tenant->tenantInvitations()->create([
        'email' => 'accepted@example.test',
        'accepted_at' => Carbon::now(),
    ]);

    expect(TenantInvitation::query()->pending()->count())->toBe(1)
        ->and(TenantInvitation::query()->expired()->count())->toBe(1)
        // open() is "not accepted", expired included — that is what the access
        // table lists, so an expired invitation can still be resent.
        ->and(TenantInvitation::query()->open()->count())->toBe(2);
});

it('sends a mail and stores the invitation when inviting', function (): void {
    Mail::fake();

    $tenant = tenant();
    $inviter = User::create(['email' => 'chef@example.test', 'name' => 'Chef']);

    $invitation = app(TenantInvitations::class)
        ->invite($tenant, ' neu@example.test ', TestRole::Editor, $inviter);

    expect($invitation->email)->toBe('neu@example.test')
        ->and($invitation->getAttribute('invited_by_user_id'))->toBe($inviter->getKey());

    Mail::assertQueued(TenantInvitationMail::class);
});

/**
 * The (tenant, email) unique index means a re-invite has to reuse the row.
 * That is also the behaviour wanted: one line per person in the access list,
 * with a fresh token.
 */
it('refreshes the existing invitation instead of creating a second one', function (): void {
    Mail::fake();

    $tenant = tenant();
    $service = app(TenantInvitations::class);

    $first = $service->invite($tenant, 'neu@example.test', TestRole::Viewer);
    $second = $service->invite($tenant, 'neu@example.test', TestRole::Admin);

    expect($tenant->tenantInvitations()->count())->toBe(1)
        ->and($second->getKey())->toBe($first->getKey())
        ->and($second->token)->not->toBe($first->token)
        ->and($second->role())->toBe(TestRole::Admin);
});

it('reopens an accepted invitation on resend with a fresh token', function (): void {
    Mail::fake();

    $tenant = tenant();
    $invitation = $tenant->tenantInvitations()->create([
        'email' => 'neu@example.test',
        'accepted_at' => Carbon::now(),
    ]);
    $oldToken = $invitation->token;

    app(TenantInvitations::class)->resend($invitation);

    $invitation = $invitation->fresh();

    expect($invitation->token)->not->toBe($oldToken)
        ->and($invitation->isAccepted())->toBeFalse()
        ->and($invitation->isPending())->toBeTrue();

    Mail::assertQueued(TenantInvitationMail::class);
});

it('signs the accept link so it expires with the invitation', function (): void {
    $invitation = tenant()->tenantInvitations()->create(['email' => 'neu@example.test']);

    expect($invitation->acceptUrl())
        ->toContain($invitation->token)
        ->toContain('signature=')
        ->toContain('expires=');
});

it('accepts the invitation whose token the new account carried in', function (): void {
    $tenant = tenant();
    $invitation = $tenant->tenantInvitations()->create([
        'email' => 'neu@example.test',
        'role' => TestRole::Editor->value,
    ]);

    session()->put(TenantInvitation::SESSION_TOKEN_KEY, $invitation->token);
    $user = User::create(['email' => 'neu@example.test']);

    $accepted = PendingInvitation::acceptFor($user);

    expect($accepted?->getKey())->toBe($invitation->getKey())
        ->and($tenant->fresh()->memberRole($user))->toBe(TestRole::Editor)
        // Spent — a second registration in the same session must not reuse it.
        ->and(session()->has(TenantInvitation::SESSION_TOKEN_KEY))->toBeFalse();
});

/**
 * Open registration without e-mail verification: anybody can sign up under an
 * address that has an invitation waiting. Without the token from the mail that
 * must not be enough to walk into the tenant with the invited role.
 */
it('does not accept on an unverified address alone', function (): void {
    $tenant = tenant();
    $tenant->tenantInvitations()->create([
        'email' => 'chefin@example.test',
        'role' => TestRole::Admin->value,
    ]);

    $impostor = User::create(['email' => 'chefin@example.test']);

    expect(PendingInvitation::acceptFor($impostor))->toBeNull()
        ->and($tenant->fresh()->hasUser($impostor))->toBeFalse();
});

it('accepts on the address alone once the address is verified', function (): void {
    $tenant = tenant();
    $invitation = $tenant->tenantInvitations()->create([
        'email' => 'verifiziert@example.test',
        'role' => TestRole::Viewer->value,
    ]);

    $user = new class(['email' => 'verifiziert@example.test']) extends User implements Illuminate\Contracts\Auth\MustVerifyEmail
    {
        use MustVerifyEmail;

        public function hasVerifiedEmail(): bool
        {
            return true;
        }
    };
    $user->save();

    expect(PendingInvitation::acceptFor($user)?->getKey())->toBe($invitation->getKey())
        ->and($tenant->fresh()->memberRole($user))->toBe(TestRole::Viewer);
});

/**
 * The token alone must not let one account claim another's invitation — the
 * address named on the invitation is the authority.
 */
it('ignores a token that was issued to a different address', function (): void {
    $tenant = tenant();
    $invitation = $tenant->tenantInvitations()->create(['email' => 'eingeladen@example.test']);

    $someoneElse = User::create(['email' => 'fremd@example.test']);

    expect(PendingInvitation::find($invitation->token, $someoneElse))->toBeNull()
        ->and(PendingInvitation::acceptFor($someoneElse))->toBeNull()
        ->and($tenant->fresh()->users()->count())->toBe(0);
});

it('ignores an expired token', function (): void {
    $tenant = tenant();
    $invitation = $tenant->tenantInvitations()->create([
        'email' => 'neu@example.test',
        'expires_at' => Carbon::now()->subDay(),
    ]);

    $user = User::create(['email' => 'neu@example.test']);

    expect(PendingInvitation::find($invitation->token, $user))->toBeNull();
});

it('finds a pending invitation by token alone, for prefilling', function (): void {
    $invitation = tenant()->tenantInvitations()->create(['email' => 'neu@example.test']);

    expect(PendingInvitation::findByToken($invitation->token)?->email)->toBe('neu@example.test')
        ->and(PendingInvitation::findByToken('nonsense'))->toBeNull()
        ->and(PendingInvitation::findByToken(null))->toBeNull();
});

it('does not find an accepted invitation by token', function (): void {
    $invitation = tenant()->tenantInvitations()->create([
        'email' => 'neu@example.test',
        'accepted_at' => Carbon::now(),
    ]);

    expect(PendingInvitation::findByToken($invitation->token))->toBeNull();
});

/**
 * Installs without a queue worker would store the invitation and never deliver
 * it. With queueing off the mail goes out during the request.
 */
it('sends the mail right away when queueing is switched off', function (): void {
    Mail::fake();
    config()->set('tenant-access.invitations.queue', false);

    app(TenantInvitations::class)->invite(tenant(), 'neu@example.test', TestRole::Editor);

    Mail::assertSent(TenantInvitationMail::class, fn (TenantInvitationMail $mail): bool => $mail->hasTo('neu@example.test'));
    Mail::assertNothingQueued();
});

it('queues the mail by default', function (): void {
    Mail::fake();

    app(TenantInvitations::class)->invite(tenant(), 'neu@example.test', TestRole::Editor);

    Mail::assertQueued(TenantInvitationMail::class);
    Mail::assertNothingSent();
});

/**
 * If the row never makes it into the database — a model listener refused the
 * save — no mail may go out with a link to it, with or without a queue.
 */
it('sends nothing when storing the invitation is refused', function (bool $queue): void {
    Mail::fake();
    config()->set('tenant-access.invitations.queue', $queue);

    TenantInvitation::creating(fn (): bool => false);

    expect(fn () => app(TenantInvitations::class)->invite(tenant(), 'neu@example.test', TestRole::Editor))
        ->toThrow(RuntimeException::class, 'could not be stored');

    Mail::assertNothingSent();
    Mail::assertNothingQueued();
    expect(TenantInvitation::query()->count())->toBe(0);
})->with(['queued' => true, 'sent right away' => false]);
