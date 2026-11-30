
<?php

/*
|--------------------------------------------------------------------------
| FHIR Environment Selector
|--------------------------------------------------------------------------
|
| Supported environments:
|
| staging    : Static Bearer Token
| production : Dynamic Bearer Token
| legacy     : Existing FHIR configuration
|
*/

$environment = strtolower(
    trim((string) env('FHIR_ENVIRONMENT', 'legacy'))
);

if (!in_array($environment, [
    'staging',
    'production',
    'legacy',
], true)) {
    throw new \RuntimeException(
        'FHIR_ENVIRONMENT tidak valid.'
    );
}

/*
|--------------------------------------------------------------------------
| Environment Variable Resolver
|--------------------------------------------------------------------------
*/

$prefix = $environment === 'legacy'
    ? 'FHIR_'
    : 'FHIR_' . strtoupper($environment) . '_';

$resolve = static function (
    string $key,
    $default = null
) use ($prefix) {
    return env($prefix . $key, $default);
};

/*
|--------------------------------------------------------------------------
| FHIR Endpoint Configuration
|--------------------------------------------------------------------------
*/

$baseUrl = rtrim(
    trim((string) $resolve('API_URL', '')),
    '/'
);

$domainUrl = rtrim(
    trim((string) $resolve('DOMAIN_URL', $baseUrl)),
    '/'
);

$allowedHosts = array_values(
    array_unique(
        array_filter(
            array_map(
                static fn ($host) => strtolower(trim($host)),
                explode(
                    ',',
                    (string) $resolve('ALLOWED_HOSTS', '')
                )
            )
        )
    )
);

/*
|--------------------------------------------------------------------------
| Authentication Configuration
|--------------------------------------------------------------------------
*/

$authEnabled = filter_var(
    $resolve('AUTH_ENABLED', false),
    FILTER_VALIDATE_BOOLEAN
);

$authUrl = trim(
    (string) $resolve('AUTH_URL', '')
);

$authUsername = trim(
    (string) $resolve('AUTH_USERNAME', '')
);

$authEmail = trim(
    (string) $resolve('AUTH_EMAIL', '')
);

/*
|--------------------------------------------------------------------------
| Token Cache Isolation
|--------------------------------------------------------------------------
|
| Prevent cached tokens from different environments
| or authentication accounts from being mixed.
|
*/

$cacheIdentity = hash(
    'sha256',
    implode('|', [
        $environment,
        $baseUrl,
        $authUrl,
        $authUsername,
        $authEmail,
    ])
);

$defaultCacheKey = 'fhir:'
    . $environment
    . ':'
    . $cacheIdentity
    . ':access_token';

/*
|--------------------------------------------------------------------------
| FHIR Configuration
|--------------------------------------------------------------------------
*/

return [

    /*
    |--------------------------------------------------------------------------
    | Active Environment
    |--------------------------------------------------------------------------
    */

    'environment' => $environment,

    /*
    |--------------------------------------------------------------------------
    | FHIR Connection
    |--------------------------------------------------------------------------
    */

    'base_url' => $baseUrl,

    'domain_url' => $domainUrl,

    'token' => (string) $resolve('API_TOKEN', ''),

    'timeout' => (int) env(
        'FHIR_TIMEOUT',
        env('FHIR_API_TIMEOUT', 60)
    ),

    'allowed_hosts' => $allowedHosts,

    /*
    |--------------------------------------------------------------------------
    | FHIR Authentication
    |--------------------------------------------------------------------------
    */

    'auth' => [

        'enabled' => $authEnabled,

        'url' => $authUrl,

        'username' => $authUsername,

        'email' => $authEmail,

        'password' => (string) $resolve(
            'AUTH_PASSWORD',
            ''
        ),

        'timeout' => (int) env(
            'FHIR_AUTH_TIMEOUT',
            30
        ),

        'refresh_buffer' => (int) env(
            'FHIR_AUTH_REFRESH_BUFFER',
            300
        ),

        'cache_store' => env(
            'FHIR_AUTH_CACHE_STORE',
            'file'
        ),

        'cache_key' => $environment === 'legacy'
            ? env('FHIR_AUTH_CACHE_KEY', $defaultCacheKey)
            : $defaultCacheKey,

    ],

    /*
    |--------------------------------------------------------------------------
    | FHIR Pagination
    |--------------------------------------------------------------------------
    */

    'pagination' => [

        'mode' => strtolower(
            trim((string) $resolve(
                'PAGINATION_MODE',
                'native'
            ))
        ),

        'source_path' => $resolve(
            'PAGINATION_SOURCE_PATH',
            '/fhir'
        ),

    ],

    /*
    |--------------------------------------------------------------------------
    | Historical Import Page Size
    |--------------------------------------------------------------------------
    */

    'patient_page_size' => (int) env(
        'FHIR_PATIENT_PAGE_SIZE',
        100
    ),

    'encounter_page_size' => (int) env(
        'FHIR_ENCOUNTER_PAGE_SIZE',
        100
    ),

    'observation_page_size' => (int) env(
        'FHIR_OBSERVATION_PAGE_SIZE',
        100
    ),

    'condition_page_size' => (int) env(
        'FHIR_CONDITION_PAGE_SIZE',
        100
    ),

    'procedure_page_size' => (int) env(
        'FHIR_PROCEDURE_PAGE_SIZE',
        100
    ),

    'immunization_page_size' => (int) env(
        'FHIR_IMMUNIZATION_PAGE_SIZE',
        100
    ),

    /*
    |--------------------------------------------------------------------------
    | Incremental Import Page Size
    |--------------------------------------------------------------------------
    */

    'incremental_page_size' => (int) env(
        'FHIR_INCREMENTAL_PAGE_SIZE',
        100
    ),

];
