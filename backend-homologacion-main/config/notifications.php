<?php

return [
    'demo_mail_recipients' => array_values(array_filter(array_map(fn (string $email): string => strtolower(trim($email)), explode(',', (string) env('NOTIFICATION_DEMO_MAIL_RECIPIENTS', ''))))),
    'workflow_mail_enabled' => (bool) env('WORKFLOW_MAIL_NOTIFICATIONS', true),
    'student_mail_enabled' => (bool) env('STUDENT_MAIL_NOTIFICATIONS', true),
];
