<?php

return [
    'not_payable' => 'This booking cannot be paid.',
    'unavailable' => 'Payments are unavailable right now. Please try again shortly.',
    'commission_unconfigured' => 'Payments cannot be processed for this country yet.',
    'not_refundable' => 'This payment cannot be refunded.',
    'refund_amount' => 'The refund must be between 1 and :max (minor units).',
    'invalid_transition' => 'This status cannot change from its current state.',
    'four_eyes' => 'This step must be done by a different person (four-eyes principle).',
    'payout_account_missing' => 'Add a payout account first.',
    'cooling_off' => 'A payout account can be used :hours hours after it was changed.',
    'below_minimum' => 'The amount is below the minimum withdrawal.',
    'withdrawal_limit' => 'You can request a withdrawal once every :days days.',
    'insufficient_balance' => 'Not enough available balance.',
    'duplicate_settlement' => 'A settlement with this reference was already recorded.',
    'bps_range' => 'Commission must be between 0 and 10,000 basis points.',
    'effective_future' => 'The effective date must be in the future.',
];
