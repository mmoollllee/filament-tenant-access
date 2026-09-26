<?php

declare(strict_types=1);

/*
 * Every string is phrased so the tenant noun only ever appears in the
 * nominative (`:tenant` / `:tenants`, filled from `tenant-access.terms`).
 * That is what lets one wording serve "Team", "Firma" and "Verein" without
 * a German case table. `terms` is the noun used when the application sets
 * none.
 */

return [

    'terms' => [
        'singular' => 'Mandant',
        'plural' => 'Mandanten',
    ],

    'fields' => [
        'person' => 'Person',
        'email' => 'E-Mail-Adresse',
        'role' => 'Rolle',
        'status' => 'Status',
        'users' => 'Benutzer',
        'relationship' => 'Verhältnis',
    ],

    'roles' => [
        'owner' => 'Eigentümer',
        'member' => 'Mitglied',

        'admin' => [
            'label' => 'Administrator',
            'description' => 'Voller Zugriff inkl. Mitgliederverwaltung.',
        ],
        'editor' => [
            'label' => 'Editor',
            'description' => 'Darf Inhalte bearbeiten, aber keine Mitglieder verwalten.',
        ],
        'viewer' => [
            'label' => 'Betrachter',
            'description' => 'Nur Lesezugriff.',
        ],
    ],

    'status' => [
        'active' => 'Aktiv',
        'invited' => 'Eingeladen',
        'invited_until' => 'Eingeladen, gültig bis :date',
        'invitation_expired' => 'Einladung abgelaufen',
    ],

    'access' => [
        'heading' => 'Zugriffsrechte',
        'description' => 'Eigentümer, Mitglieder und offene Einladungen.',
        'description_without_owner' => 'Mitglieder und offene Einladungen.',
        'empty' => 'Es sind noch keine Zugriffsrechte vergeben.',

        'invite' => [
            'label' => 'Mitglied einladen',
            'heading' => 'Neues Mitglied einladen',
            'description' => 'Es geht eine E-Mail mit einem signierten Annahme-Link raus. Die Person vergibt ihr Passwort selbst und erhält nach dem Annehmen Zugriff.',
            'submit' => 'Einladung senden',
            'sent_title' => 'Einladung verschickt',
            'sent_body' => ':email wurde eingeladen.',
            'held_title' => 'Einladung angelegt',
            'held_body' => ':email bekommt die Einladung später per E-Mail.',
            'already_title' => 'Bereits Mitglied',
            'already_body' => ':email hat bereits Zugriff — es wurde nichts verschickt.',
        ],

        'assign' => [
            'label' => 'Direkt hinzufügen',
            'heading' => 'Bestehende Benutzer hinzufügen',
            'description' => 'Die gewählten Konten erhalten sofort Zugriff — ohne Einladungsmail.',
            'submit' => 'Hinzufügen',
            'done_one' => 'Mitglied hinzugefügt',
            'done_many' => ':count Mitglieder hinzugefügt',
        ],

        'change_role' => [
            'label' => 'Rolle ändern',
            'heading' => 'Rolle für :name',
            'field' => 'Neue Rolle',
            'done' => 'Rolle aktualisiert',
        ],

        'remove' => [
            'label' => 'Entfernen',
            'heading' => 'Mitglied entfernen?',
            'description' => ':name verliert den Zugriff. Das Benutzerkonto bleibt bestehen, und eine neue Einladung macht die Aktion rückgängig.',
            'done_title' => 'Mitglied entfernt',
            'done_body' => ':name hat keinen Zugriff mehr.',
        ],

        'resend' => [
            'label' => 'Einladung neu senden',
            'heading' => 'Einladung neu senden?',
            'description' => 'Es wird ein neuer Link mit frischer Laufzeit verschickt; der alte verfällt sofort.',
            'done' => 'Einladung erneut verschickt',
        ],

        'cancel' => [
            'label' => 'Einladung zurückziehen',
            'heading' => 'Einladung zurückziehen?',
            'description' => 'Der Link in der Mail an :email funktioniert danach nicht mehr.',
            'done' => 'Einladung zurückgezogen',
        ],
    ],

    'user_tenants' => [
        'heading' => ':tenants',
        'description' => 'Alle :tenants, in denen dieser Benutzer Mitglied oder Eigentümer ist.',
        'empty' => 'Keine Mitgliedschaften.',

        'assign' => [
            'label' => 'Zuweisen',
            'heading' => 'Benutzer zuweisen',
            'submit' => 'Zuweisen',
            'mode' => 'Modus',
            'mode_direct' => 'Direkt zuweisen (ohne Mail)',
            'mode_invite' => 'Einladung verschicken',
            'assigned_one' => 'Zugewiesen',
            'assigned_many' => ':count Zuweisungen angelegt',
            'invited_one' => 'Einladung verschickt',
            'invited_many' => ':count Einladungen verschickt',
            'held_note' => '(:count davon gehen erst später raus)',
        ],

        'remove' => [
            'description' => ':name verliert den Zugriff auf :tenant. Das Benutzerkonto und alle anderen Mitgliedschaften bleiben unberührt.',
            'done' => 'Zugriff entzogen',
        ],
    ],

    'accept' => [
        'not_found' => 'Einladung nicht gefunden.',
        'expired' => 'Diese Einladung ist abgelaufen. Bitte fordern Sie eine neue Einladung an.',
        'already_accepted' => 'Diese Einladung wurde bereits angenommen.',
        'wrong_account' => 'Diese Einladung wurde an :invited gesendet. Sie sind aktuell als :current angemeldet. Bitte melden Sie sich mit der eingeladenen E-Mail-Adresse an.',
        'please_sign_in' => 'Bitte melden Sie sich an, um die Einladung anzunehmen.',
        'welcome_title' => 'Willkommen!',
        'welcome_body' => 'Sie wurden zu :name hinzugefügt.',
    ],

    'mail' => [
        'subject' => 'Einladung zu :name',
        'greeting_by' => ':inviter hat Sie eingeladen, :name beizutreten.',
        'greeting' => 'Sie wurden eingeladen, :name beizutreten.',
        'role_line' => 'Ihre Rolle nach Annahme: :role — :description',
        'button' => 'Einladung annehmen',
        'expires' => 'Diese Einladung ist gültig bis :date.',
        'no_account' => 'Falls Sie noch keinen Account haben, werden Sie nach dem Klick zur Registrierung geführt und nach dem Login automatisch hinzugefügt.',
        'unexpected' => 'Wenn Sie diese E-Mail unerwartet erhalten haben, können Sie sie ignorieren — ohne Klick passiert nichts.',
        'regards' => 'Viele Grüße',
    ],

];
