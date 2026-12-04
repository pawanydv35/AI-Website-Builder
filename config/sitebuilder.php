<?php
return [
    'gemini_key'   => env('GEMINI_API_KEY'),
    'gemini_model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
    // Pacing. Set these to (a little under) your limits shown in Google AI Studio.
    'tpm'          => env('GEMINI_TPM', 60000),      // tokens per minute
    'rpm'          => env('GEMINI_RPM', 8),          // requests per minute
    'concurrency'  => env('GEMINI_CONCURRENCY', 2),  // calls in flight at once
];