<?php

return [
    'failed_jobs' => [
        'label' => 'No failed background jobs in the last :hours h',
        'message' => '{0} No failed background jobs in the last :hours h|{1} 1 failed background job in the last :hours h|[2,*] :count failed background jobs in the last :hours h',
    ],
    'mail' => [
        'label' => 'Emails are sent',
        'not_sent' => 'Emails are written to the log, not sent',
        'not_configured' => 'The mail configuration is invalid',
        'connection_failed' => 'The connection to the mail server failed',
    ],
    'check_failed_mail_subject' => 'Health check failed on :url',
];
