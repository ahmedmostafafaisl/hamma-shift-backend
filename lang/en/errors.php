<?php

declare(strict_types=1);

// ADR-005 shared error messages (English). Keys are the stable error codes.
return [
    'BAD_REQUEST' => 'The request could not be processed.',
    'VALIDATION_FAILED' => 'Some of the information provided is not valid.',
    'UNAUTHENTICATED' => 'Please sign in to continue.',
    'FORBIDDEN' => 'You do not have permission to do this.',
    'NOT_FOUND' => 'The requested resource was not found.',
    'METHOD_NOT_ALLOWED' => 'This action is not supported for this address.',
    'CONFLICT' => 'This request conflicts with the current state of the resource.',
    'PAYLOAD_TOO_LARGE' => 'The request is too large.',
    'UNSUPPORTED_MEDIA_TYPE' => 'This content type is not supported.',
    'RATE_LIMITED' => 'Too many requests. Please wait a moment and try again.',
    'IDEMPOTENCY_CONFLICT' => 'This request key was already used with different data.',
    'IDEMPOTENCY_IN_PROGRESS' => 'The same request is still being processed. Please retry shortly.',
    'SERVER_ERROR' => 'Something went wrong on our side. Please try again.',
    'SERVICE_UNAVAILABLE' => 'The service is temporarily unavailable. Please try again shortly.',
    // Field-level messages used by the shared kernel.
    'fields' => [
        'idempotency_key' => 'The :header header is required: 8 to 64 letters, digits, "-" or "_".',
    ],
];
