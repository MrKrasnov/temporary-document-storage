<?php

namespace Tests\Feature\Console\Commands;

use App\Models\Document;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DeleteExpiredDocumentsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_deletes_documents_older_than_the_configured_retention(): void
    {
        $this->travelTo('2026-12-08 15:30:00');
        Storage::fake(Document::STORAGE_DISK);
        Queue::fake();
        config([
            'documents.retention_hours' => 10,
            'documents.notification_email' => 'notify@example.com',
        ]);

        Storage::disk(Document::STORAGE_DISK)->put('documents/expired.pdf', 'pdf');
        Storage::disk(Document::STORAGE_DISK)->put('documents/fresh.pdf', 'pdf');

        $expired = Document::factory()->create([
            'original_name' => 'expired.pdf',
            'path' => 'documents/expired.pdf',
            'created_at' => '2026-12-08 05:30:00',
        ]);
        $fresh = Document::factory()->create([
            'original_name' => 'fresh.pdf',
            'path' => 'documents/fresh.pdf',
            'created_at' => '2026-12-08 05:31:00',
        ]);

        $this->artisan('documents:delete-expired')->assertSuccessful();

        $this->assertModelMissing($expired);
        $this->assertModelExists($fresh);
        Storage::disk(Document::STORAGE_DISK)->assertMissing('documents/expired.pdf');
        Storage::disk(Document::STORAGE_DISK)->assertExists('documents/fresh.pdf');

        $pushes = Queue::pushedRaw();

        $this->assertCount(1, $pushes);

        $message = json_decode($pushes->first()['payload'], true);

        $this->assertSame('notify@example.com', $message['to']);
        $this->assertSame('automatic', $message['reason']);
        $this->assertSame('The file "expired.pdf" stored at documents/expired.pdf was deleted automatically.', $message['text']);
        $this->assertSame('2026-12-08T15:30:00.000000Z', $message['deleted_at']);
    }

    public function test_deletes_documents_older_than_a_fractional_retention_period(): void
    {
        $this->travelTo('2026-12-08 15:30:00');
        Storage::fake(Document::STORAGE_DISK);
        Queue::fake();
        config([
            'documents.retention_hours' => 0.5,
            'documents.notification_email' => 'notify@example.com',
        ]);

        Storage::disk(Document::STORAGE_DISK)->put('documents/expired.pdf', 'pdf');
        Storage::disk(Document::STORAGE_DISK)->put('documents/fresh.pdf', 'pdf');

        $expired = Document::factory()->create([
            'original_name' => 'expired.pdf',
            'path' => 'documents/expired.pdf',
            'created_at' => '2026-12-08 15:00:00',
        ]);
        $fresh = Document::factory()->create([
            'original_name' => 'fresh.pdf',
            'path' => 'documents/fresh.pdf',
            'created_at' => '2026-12-08 15:01:00',
        ]);

        $this->artisan('documents:delete-expired')->assertSuccessful();

        $this->assertModelMissing($expired);
        $this->assertModelExists($fresh);
        Storage::disk(Document::STORAGE_DISK)->assertMissing('documents/expired.pdf');
        Storage::disk(Document::STORAGE_DISK)->assertExists('documents/fresh.pdf');
        $this->assertCount(1, Queue::pushedRaw());
    }

    public function test_leaves_documents_within_the_configured_retention(): void
    {
        $this->travelTo('2026-12-08 15:30:00');
        Storage::fake(Document::STORAGE_DISK);
        Queue::fake();
        config([
            'documents.retention_hours' => 10,
            'documents.notification_email' => 'notify@example.com',
        ]);

        Storage::disk(Document::STORAGE_DISK)->put('documents/fresh.pdf', 'pdf');

        $fresh = Document::factory()->create([
            'original_name' => 'fresh.pdf',
            'path' => 'documents/fresh.pdf',
            'created_at' => '2026-12-08 06:00:00',
        ]);

        $this->artisan('documents:delete-expired')->assertSuccessful();

        $this->assertModelExists($fresh);
        Storage::disk(Document::STORAGE_DISK)->assertExists('documents/fresh.pdf');
        $this->assertCount(0, Queue::pushedRaw());
    }

    public function test_schedules_expired_document_deletion_every_minute(): void
    {
        $this->artisan('schedule:list')->assertSuccessful();

        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'documents:delete-expired'));

        $this->assertNotNull($event);
        $this->assertSame('* * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertTrue($event->onOneServer);
    }
}
