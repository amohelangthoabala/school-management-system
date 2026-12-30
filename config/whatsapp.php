<?php

/*
|--------------------------------------------------------------------------
| WhatsApp (Meta's WhatsApp Business Platform)
|--------------------------------------------------------------------------
|
| Every WhatsApp message Leseli would send waits in the outbox
| (notification_messages) until sending is switched on. To switch on:
|
|   1. In Meta, create each template below (category Utility, language
|      English), with exactly this text. `php artisan leseli:whatsapp
|      templates` prints them, ready to paste.
|   2. In .env: WHATSAPP_TOKEN, WHATSAPP_PHONE_NUMBER_ID, and
|      WHATSAPP_SEND=true.
|   3. `php artisan leseli:whatsapp send` sends everything waiting; from
|      then on the scheduler sends new messages every minute.
|
*/

return [

    'token' => env('WHATSAPP_TOKEN'),
    'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
    'api_version' => env('WHATSAPP_API_VERSION', 'v21.0'),

    // Off until the templates are approved: messages wait in the outbox.
    'send' => (bool) env('WHATSAPP_SEND', false),

    'language' => env('WHATSAPP_LANGUAGE', 'en'),

    /*
    | Each message Leseli sends: the Meta template's name and its text. The
    | {{1}}, {{2}}… are filled in, in order, from the message's details.
    */
    'templates' => [
        'application_received' => [
            'name' => 'leseli_application_received',
            'text' => 'Dumela {{1}}. {{2}} has your application for {{3}} (reference {{4}}). They will let you know what they decide. {{5}} Follow it on Leseli: {{6}}',
        ],
        'admitted' => [
            'name' => 'leseli_admitted',
            'text' => 'Dumela {{1}}. Good news: {{2}} is admitted to {{3}}. Sign in to Leseli with your phone number to see the class, reports and school news: {{4}}',
        ],
        'not_admitted' => [
            'name' => 'leseli_not_admitted',
            'text' => 'Dumela {{1}}. {{2}} could not offer {{3}} a place this time. You can see the school’s note on Leseli: {{4}}',
        ],
        'documents_needed' => [
            'name' => 'leseli_documents_needed',
            'text' => 'Dumela {{1}}. {{2}} needs these documents for {{3}}: {{4}}. Add a photo of each on Leseli, or bring them to the school: {{5}}',
        ],
        'check_details' => [
            'name' => 'leseli_check_details',
            'text' => 'Dumela {{1}}. {{2}} now uses Leseli for reports and school news. Please check {{3}}’s details and add what is missing (it takes a few minutes): {{4}} When you send them, Leseli gives you a password to sign in.',
        ],
        'sign_in' => [
            'name' => 'leseli_sign_in',
            'text' => 'Dumela {{1}}. Your Leseli sign-in for {{2}}: phone number {{3}}, password {{4}}. Keep this message. Sign in here: {{5}}',
        ],
        'announcement' => [
            'name' => 'leseli_announcement',
            'text' => 'News from {{1}}: {{2}}. Read it on Leseli: {{3}}',
        ],
    ],

];
