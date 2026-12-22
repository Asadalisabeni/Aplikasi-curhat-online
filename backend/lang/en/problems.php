<?php

return [
    'validation_failed' => 'The submitted data is invalid.',
    'unauthenticated' => 'Please sign in first.',
    'forbidden' => 'You do not have access to this resource.',
    'not_found' => 'Resource not found.',
    'too_many_requests' => 'Too many attempts. Please try again later.',
    'http_error' => 'The request could not be processed.',
    'internal_error' => 'Something went wrong on our side.',
    'invalid_credentials' => 'Incorrect email or password.',
    'account_inactive' => 'Your account is not active. Please contact support.',
    'invalid_refresh_token' => 'Your session has ended. Please sign in again.',
    'underage' => 'This service is only available to users aged :age or older in your country.',
    'country_unavailable' => 'The service is not yet available in this country.',
    'consent_required' => 'Required consent has not been given.',
    'otp_invalid' => 'The verification code is wrong or has expired.',
    'otp_cooldown' => 'Please wait before requesting a new code.',
    'idempotency_key_required' => 'An Idempotency-Key header (16–128 characters) is required.',
    'idempotency_key_reused' => 'This Idempotency-Key was already used for a different request.',
    'idempotency_in_progress' => 'A request with this key is still being processed.',
];
