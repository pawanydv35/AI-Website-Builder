<?php
return [
    'gemini_key'      => env('GEMINI_API_KEY'),
    'gemini_model'    => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
    // Optional: comma-separated backup models. Each model has its own free quota, so these are used when the main one is rate-limited.
    'fallback_models' => env('GEMINI_FALLBACK_MODELS', ''),
    // Pacing (per model). Set to a little under the limits shown in Google AI Studio.
    'tpm'             => env('GEMINI_TPM', 60000),
    'rpm'             => env('GEMINI_RPM', 6),
    'concurrency'     => env('GEMINI_CONCURRENCY', 1),
    // 'duckduckgo' (default): plain web search + cheap Gemini extraction. 'gemini': Google Search grounding (needs quota for it).
    'search_provider' => env('SEARCH_PROVIDER', 'duckduckgo'),
    'cache'           => env('GEMINI_CACHE', true),        // identical requests reuse the last answer for 6 hours
    'auto_search'     => env('GEMINI_AUTO_SEARCH', true),  // false = skip the automatic business search (the Web search panel still works)
];