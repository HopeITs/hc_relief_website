<?php

return [
    // T35: shown as a mail link inside the site and on the sign-in page; nothing is shown while it is empty or invalid.
    'support_email' => env('F2F_SUPPORT_EMAIL'),

    // The complaints number printed on the family cards (phone and WhatsApp).
    'card_phone' => env('F2F_CARD_PHONE', '+963 993 310 230'),

    // T36: bump when the guide (lang/*/guide.php) gains something staff should be told about once.
    'whats_new_version' => '2027-01',
];
