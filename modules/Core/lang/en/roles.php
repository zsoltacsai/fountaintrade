<?php

declare(strict_types=1);

return [
    'names' => [
        'owner' => 'Owner',
        'manager' => 'Manager',
        'cashier' => 'Cashier',
        'accountant' => 'Accountant',
    ],
    'two_factor_required' => 'As an owner, you need to turn on two-factor authentication before you continue.',
    'errors' => [
        'not_a_member' => 'This user is not a member of this workspace.',
        'unknown_role' => 'This role does not exist in this workspace.',
        'role_not_assignable' => 'You can only give a role whose permissions you hold yourself.',
        'member_not_manageable' => 'You cannot manage a member who has more permissions than you.',
        'owner_requires_transfer' => 'The owner role can only be given through an ownership transfer.',
        'owner_only' => 'Only an owner can do this.',
        'last_owner' => 'The last owner cannot be removed or demoted. Transfer the ownership first.',
        'self_change' => 'You cannot transfer the ownership to yourself.',
        'already_owner' => 'This member is already an owner.',
        'reserved_name' => 'This name is reserved for a built-in role.',
        'name_taken' => 'A role with this name already exists.',
        'unknown_permission' => 'One of the permissions does not exist.',
        'role_in_use' => 'This role is still assigned to members. Give them another role first.',
    ],
];
