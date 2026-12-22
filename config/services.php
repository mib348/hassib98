<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'mailchimp' => [
        'MAILCHIMP_API_KEY' => env('MAILCHIMP_API_KEY'),
        'MAILCHIMP_SERVER_PREFIX' => env('MAILCHIMP_SERVER_PREFIX'),
        'MAILCHIMP_TRANSACTIONAL_API_KEY' => env('MAILCHIMP_TRANSACTIONAL_API_KEY'),
        'MAILCHIMP_CAMPAIGN_ID' => env('MAILCHIMP_CAMPAIGN_ID'),
    ],

    /*
    | Raspberry Pi fridge photos ("Image before" / "Image after" on the RPi
    | admin page). The fridges upload every photo to this private Amazon S3
    | bucket (run by the fridge developer). The page never stores photos:
    | each "View" click makes the server fetch that order's photo from S3 and
    | pass it on to the popup. All values come from .env, so the access key
    | is never in the code.
    */
    'rpi_photos' => [
        'key' => env('RPI_PHOTOS_AWS_ACCESS_KEY_ID'),
        'secret' => env('RPI_PHOTOS_AWS_SECRET_ACCESS_KEY'),
        'region' => env('RPI_PHOTOS_AWS_REGION'),
        'bucket' => env('RPI_PHOTOS_S3_BUCKET'),
    ],


];
