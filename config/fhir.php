<?php

return [

    /*
    |--------------------------------------------------------------------------
    | FHIR API Configuration
    |--------------------------------------------------------------------------
    */

    'base_url' => env(
        'FHIR_API_URL',
        'http://fhir.sisfomedika.co.id/fhir'
    ),

    'domain_url' => env('FHIR_DOMAIN_URL'),

    'token' => env('FHIR_API_TOKEN'),

    'timeout' => (int) env('FHIR_API_TIMEOUT', 60),

    /*
    |--------------------------------------------------------------------------
    | FHIR Dynamic Authentication
    |--------------------------------------------------------------------------
    */

    'auth' => [

        'enabled' => env('FHIR_AUTH_ENABLED', false),

        'url' => env('FHIR_AUTH_URL'),

        'username' => env('FHIR_AUTH_USERNAME'),

        'email' => env('FHIR_AUTH_EMAIL'),

        'password' => env('FHIR_AUTH_PASSWORD'),

        'timeout' => (int) env('FHIR_AUTH_TIMEOUT', 30),

        'refresh_buffer' => (int) env(
            'FHIR_AUTH_REFRESH_BUFFER',
            300
        ),

        'cache_store' => env(
            'FHIR_AUTH_CACHE_STORE',
            'database'
        ),

        'cache_key' => env(
            'FHIR_AUTH_CACHE_KEY',
            'fhir_api_access_token'
        ),

    ],

    /*
    |--------------------------------------------------------------------------
    | FHIR Resource Page Size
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

];
