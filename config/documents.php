<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Deletion notice
    |--------------------------------------------------------------------------
    |
    | After a document is deleted, the application publishes this notice to
    | RabbitMQ. It does not deliver the message over SMTP.
    |
    */

    'notification_email' => env('DOCUMENT_NOTIFICATION_EMAIL', env('MAIL_FROM_ADDRESS')),

    'notification_queue' => env('DOCUMENT_NOTIFICATION_QUEUE', 'document-deleted'),

    'retention_hours' => (float) env('DOCUMENT_RETENTION_HOURS', 24),

];
