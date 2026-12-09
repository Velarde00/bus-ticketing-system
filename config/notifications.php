<?php
/**
 * config/notifications.php
 * Central configuration for Email (SMTP) and SMS (Semaphore) delivery.
 * Fill in your credentials below to enable live email and SMS sending.
 */

return [
    'smtp' => [
        // Set 'enabled' => true once you fill in your SMTP credentials (e.g. Gmail App Password)
        'enabled'    => true,
        'host'       => 'smtp.gmail.com',
        'port'       => 587,          // 587 for STARTTLS, 465 for SSL
        'encryption' => 'tls',        // 'tls' or 'ssl'
        'username'   => 'bahjin777@gmail.com',           // e.g. 'your-email@gmail.com'
        'password'   => 'xhrq cpjo wssj szws',           // e.g. 16-char Gmail App Password
        'from_email' => 'noreply@busticket.ph',
        'from_name'  => 'BusTicket Express Admin',
    ],

    'sms' => [
        // Supported providers: 'vonage', 'twilio', or 'semaphore'
        'enabled'     => true,
        'provider'    => 'vonage',

        // Vonage / Nexmo (https://dashboard.nexmo.com)
        'vonage_api_key'    => '',    // Vonage API Key
        'vonage_api_secret' => '',    // Vonage API Secret
        'vonage_from'       => 'BusTicket',

        // Twilio (https://console.twilio.com)
        'account_sid' => '',          // Twilio Account SID (starts with AC...)
        'auth_token'  => '',          // Twilio Auth Token
        'from_number' => '',          // Your Twilio phone number (e.g. +1234567890)

        // Semaphore (https://semaphore.co)
        'api_key'     => '871714cc3c7fbdcf83dbbc06a27140d0',
        'sender_name' => 'BusTicket',
    ],
];
