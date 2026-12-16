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
    'provider' => 'log',             // log (test only) | africastalking | twilio
    'at_username' => '', 'at_api_key' => '', 'at_sender' => '',
    'twilio_sid' => '', 'twilio_token' => '', 'twilio_from' => '',
  ],
  'email' => [
    'mode' => 'log',                 // log (test only) | mail (uses PHP mail())
    'from' => 'no-reply@example.com', 'from_name' => 'School Gate',
  ],
  'templates' => [
    'in'  => '{name} entered {school} at {time} on {date}.',
    'out' => '{name} left {school} at {time} on {date}.',
  ],
];
