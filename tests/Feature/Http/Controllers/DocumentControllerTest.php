<?php

namespace Tests\Feature\Http\Controllers;

use App\Actions\DeleteDocument;
use App\Models\Document;
use App\Models\DocumentDeletionNotice;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class DocumentControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_shows_a_message_when_no_files_have_been_uploaded(): void
    {
        config(['documents.retention_hours' => 24]);

        $response = $this->get(route('documents.index'));

        $response->assertOk();
        $response->assertSee('PDF and DOCX files are kept for 24 hours.');
        $response->assertSee('No files have been uploaded yet.');
        $response->assertDontSee('<table', false);
    }

    public function test_shows_the_configured_retention_period(): void
    {
        $this->travelTo('2026-12-08 15:30:00');
        config(['documents.retention_hours' => 10]);

        Document::factory()->create([
            'original_name' => 'notes.pdf',
            'path' => 'documents/notes.pdf',
            'created_at' => '2026-12-08 14:00:00',
        ]);

        $response = $this->get(route('documents.index'));

        $response->assertOk();
        $response->assertSee('PDF and DOCX files are kept for 10 hours.');
        $response->assertSeeInOrder([
            'documents/notes.pdf',
            '8 hours and 30 minutes',
        ]);

        config(['documents.retention_hours' => 1]);

        $this->get(route('documents.index'))
            ->assertOk()
            ->assertSee('PDF and DOCX files are kept for 1 hour.');

        config(['documents.retention_hours' => 0.5]);

        $this->get(route('documents.index'))
            ->assertOk()
            ->assertSee('PDF and DOCX files are kept for 0.5 hours.');
    }

    public function test_lists_uploaded_files_newest_first(): void
    {
        $this->travelTo('2026-12-08 15:30:00');
        config(['documents.retention_hours' => 24]);

        Document::factory()->create([
            'original_name' => 'older.pdf',
            'path' => 'documents/older.pdf',
            'size' => 1024,
            'created_at' => '2026-12-08 14:00:00',
        ]);

        Document::factory()->docx()->create([
            'original_name' => 'newer.docx',
            'path' => 'documents/newer.docx',
            'size' => 2048,
            'created_at' => '2026-12-08 15:30:00',
        ]);

        $response = $this->get(route('documents.index'));

        $response->assertOk();
        $response->assertSeeInOrder([
            'newer.docx',
            'documents/newer.docx',
            '1 day',
            '2 KB',
            '2026-12-08 15:30',
            'older.pdf',
            'documents/older.pdf',
            '22 hours and 30 minutes',
            '1 KB',
            '2026-12-08 14:00',
        ]);
        $response->assertSee('<code class="text-body">documents/newer.docx</code>', false);
        $response->assertSee('<code class="text-body">documents/older.pdf</code>', false);
        $response->assertDontSee('href="documents/', false);
        $response->assertDontSee('No files have been uploaded yet.');
    }

    public function test_shows_expired_when_a_file_has_no_storage_time_left(): void
    {
        $this->travelTo('2026-12-08 15:30:00');
        config(['documents.retention_hours' => 24]);

        Document::factory()->create([
            'original_name' => 'stale.pdf',
            'path' => 'documents/stale.pdf',
            'created_at' => '2026-12-07 15:30:00',
        ]);

        $response = $this->get(route('documents.index'));

        $response->assertOk();
        $response->assertSeeInOrder([
            'documents/stale.pdf',
            'Expired',
        ]);
    }

    public function test_escapes_file_names_in_the_list(): void
    {
        Document::factory()->create([
            'original_name' => "O'Reilly <script>alert('xss')</script>.pdf",
            'path' => 'documents/safe.pdf',
        ]);

        $content = $this->get(route('documents.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('&lt;script&gt;', $content);
        $this->assertStringNotContainsString("<script>alert('xss')</script>", $content);
    }

    public function test_paginates_the_file_list_with_bootstrap(): void
    {
        Document::factory()->count(16)->create();

        $response = $this->get(route('documents.index'));

        $response->assertOk();
        $response->assertSee('<ul class="pagination">', false);
    }

    public function test_shows_an_upload_button_on_the_file_list(): void
    {
        $response = $this->get(route('documents.index'));

        $response->assertOk();
        $response->assertSee('data-bs-target="#upload-document"', false);
        $response->assertSee('aria-label="Upload a file"', false);
        $response->assertSee('PDF or DOCX, up to 10 MB');
        $response->assertSee('action="'.route('documents.store').'"', false);
    }

    public function test_valid_pdf_stores_the_file_and_returns_201(): void
    {
        Storage::fake(Document::STORAGE_DISK);

        $contents = $this->pdfBytes();

        $response = $this->post(route('documents.store'), [
            'file' => $this->upload('contract.pdf', $contents),
        ], [
            'Accept' => 'application/json',
        ]);

        $document = Document::query()->first();

        $response->assertCreated();
        $response->assertJsonPath('data.original_name', 'contract.pdf');
        $response->assertJsonPath('data.mime_type', 'application/pdf');
        $response->assertJsonPath('data.size', strlen($contents));
        $response->assertJsonPath('data.path', $document->path);

        $this->assertNotNull($document);
        $this->assertSame('contract.pdf', $document->original_name);
        $this->assertSame(strlen($contents), $document->size);
        $this->assertMatchesRegularExpression('/\Adocuments\/[A-Za-z0-9]{40}\.pdf\z/', $document->path);
        $this->assertStringNotContainsString('contract', $document->path);
        Storage::disk(Document::STORAGE_DISK)->assertExists($document->path);

        $this->get(route('documents.index'))
            ->assertOk()
            ->assertSee('contract.pdf')
            ->assertSee($document->path);
    }

    public function test_valid_docx_stores_the_file_and_returns_201(): void
    {
        Storage::fake(Document::STORAGE_DISK);

        $response = $this->post(route('documents.store'), [
            'file' => $this->upload('notes.docx', $this->docxBytes()),
        ], [
            'Accept' => 'application/json',
        ]);

        $document = Document::query()->first();

        $response->assertCreated();
        $response->assertJsonPath('data.original_name', 'notes.docx');
        $response->assertJsonPath('data.mime_type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

        $this->assertNotNull($document);
        $this->assertMatchesRegularExpression('/\Adocuments\/[A-Za-z0-9]{40}\.docx\z/', $document->path);
        Storage::disk(Document::STORAGE_DISK)->assertExists($document->path);
    }

    public function test_stores_the_basename_when_the_uploaded_name_includes_a_path(): void
    {
        Storage::fake(Document::STORAGE_DISK);

        $this->post(route('documents.store'), [
            'file' => $this->upload('../../secret.pdf', $this->pdfBytes()),
        ], [
            'Accept' => 'application/json',
        ])->assertCreated();

        $this->assertDatabaseHas('documents', [
            'original_name' => 'secret.pdf',
        ]);
    }

    public function test_escapes_an_uploaded_file_name_on_the_list(): void
    {
        Storage::fake(Document::STORAGE_DISK);

        $name = "O'Reilly <script>.pdf";

        $this->post(route('documents.store'), [
            'file' => $this->upload($name, $this->pdfBytes()),
        ], [
            'Accept' => 'application/json',
        ])->assertCreated();

        $this->assertDatabaseHas('documents', [
            'original_name' => $name,
        ]);

        $content = $this->get(route('documents.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('&lt;script&gt;', $content);
        $this->assertStringNotContainsString('<script>', $content);
    }

    public function test_returns_422_when_no_file_is_provided(): void
    {
        Storage::fake(Document::STORAGE_DISK);

        $response = $this->post(route('documents.store'), [], [
            'Accept' => 'application/json',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors([
            'file' => 'A file is required.',
        ]);
        $this->assertDatabaseCount('documents', 0);
        $this->assertSame([], Storage::disk(Document::STORAGE_DISK)->allFiles());
    }

    public function test_returns_422_when_the_file_is_not_a_pdf_or_docx(): void
    {
        Storage::fake(Document::STORAGE_DISK);

        $response = $this->post(route('documents.store'), [
            'file' => $this->upload('report.pdf', 'this is plain text'),
        ], [
            'Accept' => 'application/json',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors([
            'file' => 'The file must be a PDF or DOCX.',
        ]);
        $this->assertDatabaseCount('documents', 0);
        $this->assertSame([], Storage::disk(Document::STORAGE_DISK)->allFiles());
    }

    public function test_returns_422_when_the_file_is_larger_than_10_megabytes(): void
    {
        Storage::fake(Document::STORAGE_DISK);

        $response = $this->post(route('documents.store'), [
            'file' => UploadedFile::fake()->createWithContent('large.pdf', $this->pdfBytes())->size(10241),
        ], [
            'Accept' => 'application/json',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors([
            'file' => 'The file must not be larger than 10 MB.',
        ]);
        $this->assertDatabaseCount('documents', 0);
        $this->assertSame([], Storage::disk(Document::STORAGE_DISK)->allFiles());
    }

    public function test_shows_a_delete_button_for_each_uploaded_file(): void
    {
        $document = Document::factory()->create([
            'original_name' => 'notes.pdf',
            'path' => 'documents/notes.pdf',
        ]);

        $response = $this->get(route('documents.index'));

        $response->assertOk();
        $response->assertSee('action="'.route('documents.destroy', $document).'"', false);
        $response->assertSee('name="_method" value="DELETE"', false);
        $response->assertSee('aria-label="Delete notes.pdf"', false);
        $response->assertSee('>-</button>', false);
    }

    public function test_deletes_the_file_and_publishes_a_notification(): void
    {
        $this->travelTo('2026-12-08 20:41:00');
        Storage::fake(Document::STORAGE_DISK);
        Queue::fake();
        config([
            'documents.notification_email' => 'notify@example.com',
            'documents.retention_hours' => 24,
        ]);

        Storage::disk(Document::STORAGE_DISK)->put('documents/notes.pdf', 'pdf');
        Storage::disk(Document::STORAGE_DISK)->put('documents/keep.docx', 'docx');

        $document = Document::factory()->create([
            'original_name' => 'notes.pdf',
            'path' => 'documents/notes.pdf',
        ]);
        $kept = Document::factory()->docx()->create([
            'original_name' => 'keep.docx',
            'path' => 'documents/keep.docx',
        ]);

        $response = $this->delete(route('documents.destroy', $document));

        $response->assertRedirect(route('documents.index'));
        $this->assertModelMissing($document);
        $this->assertModelExists($kept);
        Storage::disk(Document::STORAGE_DISK)->assertMissing('documents/notes.pdf');
        Storage::disk(Document::STORAGE_DISK)->assertExists('documents/keep.docx');

        $message = $this->publishedDeletion();

        $this->assertSame('notify@example.com', $message['to']);
        $this->assertSame('A document was deleted', $message['subject']);
        $this->assertSame('The file "notes.pdf" stored at documents/notes.pdf was deleted manually.', $message['text']);
        $this->assertSame($document->id, $message['document_id']);
        $this->assertSame('notes.pdf', $message['original_name']);
        $this->assertSame('documents/notes.pdf', $message['path']);
        $this->assertSame('manual', $message['reason']);
        $this->assertSame('2026-12-08T20:41:00.000000Z', $message['deleted_at']);

        $notice = DocumentDeletionNotice::query()->where('document_id', $document->id)->first();

        $this->assertNotNull($notice);
        $this->assertNotNull($notice->published_at);

        $this->artisan('documents:delete-expired')->assertSuccessful();
        $this->assertCount(1, Queue::pushedRaw());

        $this->get(route('documents.index'))
            ->assertOk()
            ->assertDontSee('notes.pdf')
            ->assertSee('keep.docx');
    }

    public function test_returns_404_when_deleting_a_missing_document(): void
    {
        Storage::fake(Document::STORAGE_DISK);
        Queue::fake();
        config(['documents.notification_email' => 'notify@example.com']);

        $kept = Document::factory()->create([
            'original_name' => 'keep.pdf',
            'path' => 'documents/keep.pdf',
        ]);
        Storage::disk(Document::STORAGE_DISK)->put($kept->path, 'pdf');

        $response = $this->delete(route('documents.destroy', ['document' => 999999]));

        $response->assertNotFound();
        $this->assertModelExists($kept);
        Storage::disk(Document::STORAGE_DISK)->assertExists($kept->path);
        $this->assertCount(0, Queue::pushedRaw());
        $this->assertDatabaseCount('document_deletion_notices', 0);
    }

    public function test_keeps_the_document_when_the_notification_address_is_missing(): void
    {
        Storage::fake(Document::STORAGE_DISK);
        Queue::fake();
        config(['documents.notification_email' => null]);

        $document = Document::factory()->create([
            'original_name' => 'notes.pdf',
            'path' => 'documents/notes.pdf',
        ]);
        Storage::disk(Document::STORAGE_DISK)->put($document->path, 'pdf');

        $response = $this->delete(route('documents.destroy', $document));

        $response->assertInternalServerError();
        $this->assertModelExists($document);
        Storage::disk(Document::STORAGE_DISK)->assertExists($document->path);
        $this->assertCount(0, Queue::pushedRaw());
        $this->assertDatabaseCount('document_deletion_notices', 0);
    }

    public function test_deletes_the_document_when_the_file_is_already_gone(): void
    {
        $this->travelTo('2026-12-08 20:41:00');
        Storage::fake(Document::STORAGE_DISK);
        Queue::fake();
        config(['documents.notification_email' => 'notify@example.com']);

        $document = Document::factory()->create([
            'original_name' => 'notes.pdf',
            'path' => 'documents/notes.pdf',
        ]);

        $response = $this->delete(route('documents.destroy', $document));

        $response->assertRedirect(route('documents.index'));
        $this->assertModelMissing($document);

        $message = $this->publishedDeletion();

        $this->assertSame('The file "notes.pdf" stored at documents/notes.pdf was deleted manually.', $message['text']);
        $this->assertSame('2026-12-08T20:41:00.000000Z', $message['deleted_at']);
        $this->assertNotNull(DocumentDeletionNotice::query()->where('document_id', $document->id)->first()?->published_at);
    }

    public function test_keeps_the_document_when_the_file_cannot_be_deleted(): void
    {
        Storage::fake(Document::STORAGE_DISK);
        Queue::fake();
        config(['documents.notification_email' => 'notify@example.com']);

        $document = Document::factory()->create([
            'original_name' => 'notes.pdf',
            'path' => 'documents/notes.pdf',
        ]);
        Storage::disk(Document::STORAGE_DISK)->put($document->path, 'pdf');

        $disk = Mockery::mock(Storage::disk(Document::STORAGE_DISK))->makePartial();
        $disk->shouldReceive('delete')->once()->andReturn(false);
        $disk->shouldReceive('exists')->andReturn(true);
        Storage::set(Document::STORAGE_DISK, $disk);

        $response = $this->delete(route('documents.destroy', $document));

        $response->assertInternalServerError();
        $this->assertModelExists($document);
        $this->assertCount(0, Queue::pushedRaw());
        $this->assertDatabaseCount('document_deletion_notices', 0);
    }

    public function test_keeps_an_unpublished_notice_when_the_broker_rejects_the_message(): void
    {
        $this->travelTo('2026-12-08 20:41:00');
        Storage::fake(Document::STORAGE_DISK);
        config(['documents.notification_email' => 'notify@example.com']);

        Storage::disk(Document::STORAGE_DISK)->put('documents/notes.pdf', 'pdf');

        $document = Document::factory()->create([
            'original_name' => 'notes.pdf',
            'path' => 'documents/notes.pdf',
        ]);

        $connection = Mockery::mock();
        $connection->shouldReceive('pushRaw')
            ->once()
            ->andThrow(new RuntimeException('The broker rejected the message.'));
        Queue::shouldReceive('connection')->once()->andReturn($connection);

        $response = $this->delete(route('documents.destroy', $document));

        $response->assertRedirect(route('documents.index'));
        $this->assertModelMissing($document);
        Storage::disk(Document::STORAGE_DISK)->assertMissing('documents/notes.pdf');

        $notice = DocumentDeletionNotice::query()->where('document_id', $document->id)->first();

        $this->assertNotNull($notice);
        $this->assertNull($notice->published_at);
        $this->assertSame('The file "notes.pdf" stored at documents/notes.pdf was deleted manually.', $notice->payload['text']);
        $this->assertSame('2026-12-08T20:41:00.000000Z', $notice->payload['deleted_at']);
    }

    public function test_does_not_publish_when_the_document_row_is_already_gone(): void
    {
        Storage::fake(Document::STORAGE_DISK);
        Queue::fake();
        config(['documents.notification_email' => 'notify@example.com']);

        Storage::disk(Document::STORAGE_DISK)->put('documents/notes.pdf', 'pdf');

        $document = Document::factory()->create([
            'original_name' => 'notes.pdf',
            'path' => 'documents/notes.pdf',
        ]);
        Document::query()->whereKey($document->getKey())->delete();

        $this->app->make(DeleteDocument::class)->handle($document, 'manual');

        Storage::disk(Document::STORAGE_DISK)->assertExists('documents/notes.pdf');
        $this->assertCount(0, Queue::pushedRaw());
        $this->assertDatabaseCount('document_deletion_notices', 0);
    }

    /**
     * @return array<string, mixed>
     */
    private function publishedDeletion(): array
    {
        $pushes = Queue::pushedRaw();

        $this->assertCount(1, $pushes);
        $this->assertSame('document-deleted', $pushes->first()['queue']);

        $message = json_decode($pushes->first()['payload'], true);

        $this->assertIsArray($message);

        return $message;
    }

    private function upload(string $name, string $contents): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'doc');

        if ($path === false) {
            $this->fail('The temporary upload could not be created.');
        }

        file_put_contents($path, $contents);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function pdfBytes(): string
    {
        return "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";
    }

    private function docxBytes(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'docx');

        if ($path === false) {
            $this->fail('The temporary document could not be created.');
        }

        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>
XML);
        $zip->addFromString('word/document.xml', <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Hello</w:t></w:r></w:p></w:body></w:document>
XML);
        $zip->close();

        $contents = file_get_contents($path);
        unlink($path);

        if ($contents === false) {
            $this->fail('The temporary document could not be read.');
        }

        return $contents;
    }
}
