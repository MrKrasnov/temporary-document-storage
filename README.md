# Temporary document storage

Temporary storage for PDF and DOCX files. The application, MySQL, RabbitMQ, and the cleanup scheduler run through Laravel Sail. Docker is required.

`vendor` and the built frontend are not in the repository. Install the PHP dependencies with Docker, then start Sail and build the assets:

```bash
docker run --rm \
    -u "$(id -u):$(id -g)" \
    -v "$(pwd):/var/www/html" \
    -w /var/www/html \
    composer:latest \
    composer install --ignore-platform-reqs

cp .env.example .env

./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate
./vendor/bin/sail npm install
./vendor/bin/sail npm run build
```

Application: http://localhost  
RabbitMQ management: http://localhost:15672 (user `sail`, password `password`)

`DOCUMENT_NOTIFICATION_EMAIL` is the address that receives a RabbitMQ notice when a file is deleted. When it is empty, the notice uses `MAIL_FROM_ADDRESS`.

`DOCUMENT_RETENTION_HOURS` sets how long each file is kept, in hours. `0.5` means 30 minutes. The scheduler container deletes expired files every minute. A deletion removes the stored file and the database row together, then publishes the RabbitMQ notice. If the broker rejects the notice, a later scheduler run publishes it.

Stop the stack: `./vendor/bin/sail down`
