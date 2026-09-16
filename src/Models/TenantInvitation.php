<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Mmoollllee\FilamentTenantAccess\Contracts\TenantOwner;
use Mmoollllee\FilamentTenantAccess\Contracts\TenantRole;
use Mmoollllee\FilamentTenantAccess\TenantAccess;

/**
 * A pending offer of membership, addressed by e-mail.
 *
 * The token IS the credential — the accept link carries nothing else — so it
 * is generated server-side, unique, and paired with an expiry that also bounds
 * the signed URL ({@see acceptUrl()}). Accepting attaches the user with the
 * invited role and stamps `accepted_at`; the row survives afterwards as the
 * record of who let whom in.
 *
 * @property string $email
 * @property string $token
 * @property ?Carbon $expires_at
 * @property ?Carbon $accepted_at
 * @property-read (Model&TenantOwner)|null $tenant
 * @property-read Model|null $invitedBy
 */
class TenantInvitation extends Model
{
    /**
     * Session key carrying a pending token from the accept redirect into the
     * registration page. The query parameter alone would be lost the moment
     * that form fails validation and reposts.
     */
    public const SESSION_TOKEN_KEY = 'tenant_access_invitation_token';

    protected $fillable = [
        'tenant_id',
        'email',
        'role',
        'token',
        'expires_at',
        'accepted_at',
        'invited_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    public function getTable(): string
    {
        return $this->table ?? TenantAccess::invitationsTable();
    }

    protected static function booted(): void
    {
        static::creating(function (self $invitation): void {
            $invitation->token ??= static::generateToken();
            $invitation->expires_at ??= static::defaultExpiry();
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(TenantAccess::tenantModel());
    }

    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(TenantAccess::userModel(), 'invited_by_user_id');
    }

    /**
     * The invited role, resolved through the application's enum rather than a
     * cast: the enum class is configuration, so it is not known at compile time.
     */
    public function role(): ?TenantRole
    {
        return TenantAccess::role($this->getAttribute('role'));
    }

    public function isAccepted(): bool
    {
        return $this->accepted_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isPending(): bool
    {
        return ! $this->isAccepted() && ! $this->isExpired();
    }

    /**
     * Attach the user with the invited role and close the invitation.
     *
     * Idempotent — the accept link stays in the recipient's inbox, so a second
     * click has to be a no-op rather than a second pivot row.
     */
    public function accept(Model $user): void
    {
        if ($this->isAccepted()) {
            return;
        }

        $role = $this->role() ?? TenantAccess::defaultRole();

        // A tenant deleted since the mail went out leaves nothing to join; the
        // invitation is still closed, so the link cannot be retried forever.
        if ($role !== null && $this->tenant !== null) {
            $this->tenant->addUser($user, $role);
        }

        $this->forceFill(['accepted_at' => Carbon::now()])->save();
    }

    public function scopePending(Builder $query): Builder
    {
        return $query
            ->whereNull('accepted_at')
            ->where(fn (Builder $nested) => $nested
                ->whereNull('expires_at')
                ->orWhere('expires_at', '>', Carbon::now()));
    }

    /** Everything not yet accepted — including what has since expired. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('accepted_at');
    }

    public function scopeExpired(Builder $query): Builder
    {
        return $query
            ->whereNull('accepted_at')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', Carbon::now());
    }

    /**
     * Signed accept URL, expiring with the invitation itself — so a leaked
     * link is refused by the signature check before any model state is read.
     */
    public function acceptUrl(): string
    {
        return URL::signedRoute(
            'tenant-access.invitations.accept',
            ['token' => $this->token],
            $this->expires_at,
        );
    }

    public static function generateToken(): string
    {
        return Str::random(64);
    }

    public static function defaultExpiry(): Carbon
    {
        return Carbon::now()->addDays((int) config('tenant-access.invitations.expires_after_days', 14));
    }
}
