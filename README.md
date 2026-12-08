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

Stop the stack: `./vendor/bin/sail down`
