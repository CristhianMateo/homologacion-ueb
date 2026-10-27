<?php

return [
    'workflow_mail_enabled' => (bool) env('WORKFLOW_MAIL_NOTIFICATIONS', true),
    'student_mail_enabled' => (bool) env('STUDENT_MAIL_NOTIFICATIONS', false),
];
