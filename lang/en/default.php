<?php

declare(strict_types=1);

return [

    'terms' => [
        'singular' => 'Tenant',
        'plural' => 'Tenants',
    ],

    'fields' => [
        'person' => 'Person',
        'email' => 'E-mail address',
        'role' => 'Role',
        'status' => 'Status',
        'users' => 'Users',
        'relationship' => 'Relationship',
    ],

    'roles' => [
        'owner' => 'Owner',
        'member' => 'Member',

        'admin' => [
            'label' => 'Administrator',
            'description' => 'Full access, including member management.',
        ],
        'editor' => [
            'label' => 'Editor',
            'description' => 'May edit content, but not manage members.',
        ],
        'viewer' => [
            'label' => 'Viewer',
            'description' => 'Read-only access.',
        ],
    ],

    'status' => [
        'active' => 'Active',
        'invited' => 'Invited',
        'invited_until' => 'Invited, valid until :date',
        'invitation_expired' => 'Invitation expired',
    ],

    'access' => [
        'heading' => 'Access',
        'description' => 'Owner, members and open invitations.',
        'description_without_owner' => 'Members and open invitations.',
        'empty' => 'Nobody has access yet.',

        'invite' => [
            'label' => 'Invite member',
            'heading' => 'Invite a new member',
            'description' => 'An e-mail with a signed accept link goes out. The recipient sets their own password and gains access once they accept.',
            'submit' => 'Send invitation',
            'sent_title' => 'Invitation sent',
            'sent_body' => ':email has been invited.',
            'held_title' => 'Invitation created',
            'held_body' => ':email will receive the invitation by e-mail later.',
            'already_title' => 'Already a member',
            'already_body' => ':email already has access — nothing was sent.',
        ],

        'assign' => [
            'label' => 'Add directly',
            'heading' => 'Add existing users',
            'description' => 'The selected accounts gain access immediately — no invitation mail.',
            'submit' => 'Add',
            'done_one' => 'Member added',
            'done_many' => ':count members added',
        ],

        'change_role' => [
            'label' => 'Change role',
            'heading' => 'Role for :name',
            'field' => 'New role',
            'done' => 'Role updated',
        ],

        'remove' => [
            'label' => 'Remove',
            'heading' => 'Remove member?',
            'description' => ':name loses access. The account itself remains, and a new invitation undoes this.',
            'done_title' => 'Member removed',
            'done_body' => ':name no longer has access.',
        ],

        'resend' => [
            'label' => 'Resend invitation',
            'heading' => 'Resend invitation?',
            'description' => 'A new link with a fresh lifetime is sent; the old one stops working immediately.',
            'done' => 'Invitation sent again',
        ],

        'cancel' => [
            'label' => 'Withdraw invitation',
            'heading' => 'Withdraw invitation?',
            'description' => 'The link in the mail to :email will stop working.',
            'done' => 'Invitation withdrawn',
        ],
    ],

    'user_tenants' => [
        'heading' => ':tenants',
        'description' => 'Every one of the :tenants this user owns or belongs to.',
        'empty' => 'No memberships.',

        'assign' => [
            'label' => 'Assign',
            'heading' => 'Assign user',
            'submit' => 'Assign',
            'mode' => 'Mode',
            'mode_direct' => 'Assign directly (no mail)',
            'mode_invite' => 'Send an invitation',
            'assigned_one' => 'Assigned',
            'assigned_many' => ':count assignments created',
            'invited_one' => 'Invitation sent',
            'invited_many' => ':count invitations sent',
            'held_note' => '(:count of them go out later)',
        ],

        'remove' => [
            'description' => ':name loses access to :tenant. The account and every other membership stay untouched.',
            'done' => 'Access revoked',
        ],
    ],

    'accept' => [
        'not_found' => 'Invitation not found.',
        'expired' => 'This invitation has expired. Please ask for a new one.',
        'already_accepted' => 'This invitation has already been accepted.',
        'wrong_account' => 'This invitation was sent to :invited. You are signed in as :current. Please sign in with the invited address.',
        'please_sign_in' => 'Please sign in to accept the invitation.',
        'welcome_title' => 'Welcome!',
        'welcome_body' => 'You have been added to :name.',
    ],

    'mail' => [
        'subject' => 'Invitation to :name',
        'greeting_by' => ':inviter has invited you to join :name.',
        'greeting' => 'You have been invited to join :name.',
        'role_line' => 'Your role once you accept: :role — :description',
        'button' => 'Accept invitation',
        'expires' => 'This invitation is valid until :date.',
        'no_account' => 'If you do not have an account yet, the link takes you to registration and adds you automatically after you sign in.',
        'unexpected' => 'If you did not expect this e-mail you can ignore it — nothing happens without a click.',
        'regards' => 'Kind regards',
    ],

];
