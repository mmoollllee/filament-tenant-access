@php
    use Mmoollllee\FilamentTenantAccess\TenantAccess;

    $inviterName = $invitedBy ? TenantAccess::userName($invitedBy) : null;
@endphp

@component('mail::message')
# {{ TenantAccess::trans('mail.subject', ['name' => $tenantName]) }}

@if ($inviterName)
{{ TenantAccess::trans('mail.greeting_by', ['inviter' => $inviterName, 'name' => $tenantName]) }}
@else
{{ TenantAccess::trans('mail.greeting', ['name' => $tenantName]) }}
@endif

@if ($role)
{{ TenantAccess::trans('mail.role_line', ['role' => $role->label(), 'description' => $role->description()]) }}
@endif

@component('mail::button', ['url' => $acceptUrl])
{{ TenantAccess::trans('mail.button') }}
@endcomponent

@if ($expiresAt)
{{ TenantAccess::trans('mail.expires', ['date' => $expiresAt->translatedFormat('d. F Y, H:i')]) }}
@endif

{{ TenantAccess::trans('mail.no_account') }}

{{ TenantAccess::trans('mail.unexpected') }}

{{ TenantAccess::trans('mail.regards') }}<br>
{{ config('app.name') }}
@endcomponent
