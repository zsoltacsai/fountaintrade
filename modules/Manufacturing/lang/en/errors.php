<?php

declare(strict_types=1);

return [
    'unknown_product' => 'A product in the list does not exist in the catalogue.',
    'inactive_product' => 'An archived product cannot be used.',
    'invalid_quantity' => 'The quantity must be a positive number with at most three decimals.',
    'amount_too_large' => 'The quantity is too large.',
    'invalid_line' => 'A line is invalid: check the quantities, the loss and the substitutes.',
    'duplicate_component' => 'A component can appear only once in a bill of materials.',
    'self_component' => 'A product cannot be a component of itself.',
    'empty_bom' => 'Add at least one component.',
    'bom_not_editable' => 'Only a draft bill of materials can be changed or deleted. Create a new version instead.',
    'bom_cycle' => 'The components would make the product contain itself, directly or through other products.',
    'bom_too_deep' => 'The bills of materials are nested too deeply (at most 10 levels).',
    'draft_exists' => 'This product already has a draft version. Finish or delete it first.',
    'invalid_validity' => 'The validity dates are invalid.',
    'validity_overlap' => 'The start date must be later than the start of the version that is already active.',
    'invalid_transition' => 'This action is not possible in the current state.',
    'feature_disabled' => 'This part of manufacturing is not available for this workspace.',
    'substitute_unit_mismatch' => 'The substitute :substitute has a different unit than :component. Units are not converted, so use a substitute with the same unit.',
    'bom_graph_too_large' => 'The active bills of materials are too large to check for cycles (at most 50000 component links).',
    'invalid_due_date' => 'The due date is invalid.',
    'no_active_bom' => 'This product has no active bill of materials for today.',
    'unknown_location' => 'The location does not exist.',
    'inactive_location' => 'The location is not active.',
    'order_not_editable' => 'Only a planned order can be changed.',
    'invalid_order_transition' => 'This action is not possible in the current state of the order.',
    'close_reason_required' => 'Give a reason.',
    'generic' => 'The request could not be completed.',
];
