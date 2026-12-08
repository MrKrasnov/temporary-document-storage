# Temporary document storage

Temporary storage for PDF and DOCX files. The application, MySQL, and RabbitMQ run through Laravel Sail.

```bash
cp .env.example .env
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate
```

Application: http://localhost  
RabbitMQ management: http://localhost:15672 (user `sail`, password `password`)

`DOCUMENT_RETENTION_HOURS` sets how long each file is kept, in hours. `0.5` means 30 minutes. The scheduler container deletes expired files every minute and publishes the deletion notice to RabbitMQ. Restart that container after changing the value so the running process picks it up.

Stop the stack: `./vendor/bin/sail down`
