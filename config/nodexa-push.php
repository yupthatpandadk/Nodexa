<?php

return [
    // Self-hosted ntfy server for instant Android app notifications.
    // Set up with: sudo bash installers/ntfy.sh
    'url' => rtrim((string) env('NODEXA_PUSH_URL', ''), '/'),
    'token' => (string) env('NODEXA_PUSH_TOKEN', ''),
];
