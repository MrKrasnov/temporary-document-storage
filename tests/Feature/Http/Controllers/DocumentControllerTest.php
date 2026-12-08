<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Document;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class DocumentControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_shows_a_message_when_no_files_have_been_uploaded(): void
    {
        $response = $this->get(route('documents.index'));

        $response->assertOk();
        $response->assertSee('No files have been uploaded yet.');
        $response->assertDontSee('<table', false);
    }

    public function test_lists_uploaded_files_newest_first(): void
    {
        $this->travelTo('2026-12-08 15:30:00');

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
            '2 KB',
            '2026-12-08 15:30',
            'older.pdf',
            'documents/older.pdf',
            '1 KB',
            '2026-12-08 14:00',
        ]);
        $response->assertSee('<code class="text-body">documents/newer.docx</code>', false);
        $response->assertSee('<code class="text-body">documents/older.pdf</code>', false);
        $response->assertDontSee('href="documents/', false);
        $response->assertDontSee('No files have been uploaded yet.');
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
