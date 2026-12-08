<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Document;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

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
}
