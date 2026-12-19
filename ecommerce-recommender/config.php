<?php
/**
 * ShopSense configuration.
 *
 * Every value can be set here OR through an environment variable (used by Docker
 * and cloud hosts). Defaults match a fresh XAMPP install, so for local use you
 * normally do not need to change anything.
 */
$env = function ($key, $default) {
    $v = getenv($key);
    return ($v === false || $v === '') ? $default : $v;
};

return [
    'app_name' => 'ShopSense',
    'currency' => '₹',
    'timezone' => $env('APP_TIMEZONE', 'Asia/Kolkata'),
    'debug'    => $env('APP_DEBUG', '1') === '1',   // set APP_DEBUG=0 in production

    // Convenience pages. Set to 0 in production once the site is installed.
    'allow_setup'  => $env('APP_ALLOW_SETUP', '1') === '1',
    'allow_status' => $env('APP_ALLOW_STATUS', '1') === '1',

    'db' => [
        'host' => $env('DB_HOST', '127.0.0.1'),
        'port' => $env('DB_PORT', '3306'),
        'name' => $env('DB_NAME', 'ecommerce_recommender'),
        'user' => $env('DB_USER', 'root'),   // XAMPP default
        'pass' => $env('DB_PASS', ''),       // XAMPP default is empty
    ],

    /**
     * AI search. Any OpenAI-compatible chat API works.
     *   provider = ollama : local, free, no key (default, needs Ollama running)
     *   provider = openai : hosted API with a key (OpenAI, Groq, OpenRouter, Together ...)
     *   provider = none   : AI off, the built-in keyword search is used
     * If the AI is off or unreachable the site keeps working with keyword search.
     */
    'ai' => [
        'provider'   => $env('AI_PROVIDER', 'ollama'),
        'base_url'   => $env('AI_BASE_URL', ''),   // blank = provider default
        'model'      => $env('AI_MODEL', ''),      // blank = provider default
        'api_key'    => $env('AI_API_KEY', ''),
        'timeout'    => (int) $env('AI_TIMEOUT', '45'),   // seconds (first Ollama call loads the model)
        'rate_limit' => (int) $env('AI_RATE_LIMIT', '30'), // AI searches per visitor per 10 minutes
    ],
];
