<?php
// Edit these values for your school and server.
return [
  'db' => ['host'=>'127.0.0.1','name'=>'school_gate','user'=>'root','pass'=>'','charset'=>'utf8mb4'],
  'school_name' => 'Addis Bright Academy',
  'timezone' => 'Africa/Addis_Ababa',
  'debounce_seconds' => 10,          // ignore a repeat scan of the same student inside this time
  'device_key' => 'CHANGE_ME_TO_A_LONG_RANDOM_STRING', // for RFID/NFC readers that call api/scan.php
  'max_attempts' => 5,               // retries before a message is marked failed

  'sms' => [
    // log = test only (writes to storage/messages.log, sends nothing)
    // afromessage | africastalking | twilio = real SMS
    'provider' => 'log',
    // AfroMessage (Ethiopia): token from your dashboard; sender name must be approved by them
    'afromessage_token' => '', 'afromessage_sender' => '', 'afromessage_identifier' => '',
    // Africa's Talking
    'at_username' => '', 'at_api_key' => '', 'at_sender' => '',
    // Twilio
    'twilio_sid' => '', 'twilio_token' => '', 'twilio_from' => '',
  ],

  'email' => [
    // log = test only | smtp = real email through your mail server (recommended) | mail = PHP mail()
    'mode' => 'log',
    'from' => 'no-reply@example.com', 'from_name' => 'School Gate',
    // For mode = smtp. Gmail example: smtp.gmail.com, 587, tls, your address, an App Password
    'smtp_host' => 'smtp.gmail.com', 'smtp_port' => 587,
    'smtp_secure' => 'tls',          // tls (port 587) | ssl (port 465) | none
    'smtp_user' => '', 'smtp_pass' => '',
  ],

  'templates' => [
    'in'  => '{name} entered {school} at {time} on {date}.',
    'out' => '{name} left {school} at {time} on {date}.',
  ],
];
