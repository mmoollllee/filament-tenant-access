<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Models
    |--------------------------------------------------------------------------
    |
    | The tenant and user models of the host application. The invitation model
    | may be swapped for a subclass when an application needs extra columns or
    | its own events on it.
    |
    */

    'models' => [
        'tenant' => \App\Models\Tenant::class,
        'user' => \App\Models\User::class,
        'invitation' => \Mmoollllee\FilamentTenantAccess\Models\TenantInvitation::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Roles
    |--------------------------------------------------------------------------
    |
    | A string-backed enum implementing Contracts\TenantRole. The application
    | owns the permission strings — the package only ever asks a role whether
    | it grants one. `default_role` is what a membership gets where nobody
    | chooses a role: the placeholder of the empty role select, stored like a
    | chosen one. Set to null, every dialog asks for a role.
    |
    */

    'role' => \Mmoollllee\FilamentTenantAccess\Enums\DefaultTenantRole::class,

    'default_role' => 'editor',

    /*
    |--------------------------------------------------------------------------
    | Ownership
    |--------------------------------------------------------------------------
    |
    | The tenant column holding its owner. The owner has every permission and
    | is listed first in the access table. Set to null for applications whose
    | tenants have members only.
    |
    */

    'owner_column' => 'user_id',

    /*
    |--------------------------------------------------------------------------
    | Membership attributes
    |--------------------------------------------------------------------------
    |
    | Columns a membership carries beside its role, present under the same
    | name on the pivot table and on the invitations table — a per-member
    | switch, for instance. An invitation stores them and hands them over on
    | acceptance. Register the form components and table columns for them
    | with TenantAccess::membershipFieldsUsing() / membershipColumnsUsing().
    |
    */

    'membership' => [
        'attributes' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | User search
    |--------------------------------------------------------------------------
    |
    | Columns the "add directly" picker searches, and the order results come
    | back in. They differ between applications — one stores `name`, another
    | `firstname` and `lastname` — and a column that does not exist is a SQL
    | error the moment someone types, so name them explicitly.
    |
    */

    'users' => [
        'search_columns' => ['name', 'email'],
        'order_by' => ['name'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Tables
    |--------------------------------------------------------------------------
    */

    'tables' => [
        'pivot' => 'tenant_user',
        'invitations' => 'tenant_invitations',
    ],

    /*
    |--------------------------------------------------------------------------
    | Invitations
    |--------------------------------------------------------------------------
    |
    | `expires_after_days` bounds both the model and the signature on the
    | accept link, so an expired invitation is refused before any model state
    | is read. Leave `from` empty to use the framework's `mail.from`.
    |
    */

    'invitations' => [
        'expires_after_days' => env('TENANT_INVITATIONS_EXPIRES_AFTER_DAYS', 14),

        'from' => [
            'address' => env('TENANT_INVITATIONS_FROM_ADDRESS'),
            'name' => env('TENANT_INVITATIONS_FROM_NAME'),
        ],

        /*
        | Where the accept endpoint lives, with a `{token}` segment. The route
        | name is fixed (`tenant-access.invitations.accept`) because the model
        | signs URLs against it — but the path can match links already sent by
        | an earlier implementation, which keeps them working.
        */
        'path' => 'tenant-invitations/{token}/accept',

        /*
        | Middleware around the accept endpoint. A `signed` variant is not
        | optional — the token is the credential, and the signature is what
        | bounds its life. Use `signed:relative` when links are built on a host
        | other than app.url. The throttle keeps tokens from being guessed; it
        | names a key of its own, or every unkeyed limit of a visitor would
        | count on one counter.
        */
        'middleware' => ['web', 'signed', 'throttle:30,1,tenant-access-accept'],

        /*
        | The mailable sent for an invitation. Swap it for a subclass of
        | TenantInvitationMail to brand the mail — override content().
        */
        'mailable' => \Mmoollllee\FilamentTenantAccess\Mail\TenantInvitationMail::class,

        /*
        | Queue the invitation mail. Set to false on installs without a queue
        | worker, or invitations are stored but never delivered.
        */
        'queue' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Panels
    |--------------------------------------------------------------------------
    |
    | The Filament panel that owns login and registration. A signed-out reader
    | who follows an accept link is sent to this panel, and returned to the
    | link afterwards.
    |
    */

    'panels' => [
        // null → the default panel.
        'auth' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Terminology
    |--------------------------------------------------------------------------
    |
    | What this application calls a tenant, in the nominative — "Team",
    | "Company", "Workspace". Only these two forms are needed: every package
    | string is phrased to avoid inflecting the noun. Left null, the shipped
    | translations name it. Publish the language files to change the wording
    | itself.
    |
    */

    'terms' => [
        'singular' => null,
        'plural' => null,
    ],

];
