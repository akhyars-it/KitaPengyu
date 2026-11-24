<?php

namespace Tests\Feature;

use App\Support\DocumentStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Boots the app with DOCUMENTS_STORAGE=local, as local development does,
 * so Laravel registers the route that serves the private documents disk.
 */
class LocalDocumentServingTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        putenv('DOCUMENTS_STORAGE=local');
        $_ENV['DOCUMENTS_STORAGE'] = $_SERVER['DOCUMENTS_STORAGE'] = 'local';

        parent::setUp();

        // TestCase fakes the documents disk; swap the real local disk back in,
        // pointed at a throwaway folder.
        $this->root = storage_path('framework/testing/local-documents');
        $disk = (require config_path('filesystems.php'))['disks'][DocumentStorage::DISK];
        config(['filesystems.disks.'.DocumentStorage::DISK => [...$disk, 'root' => $this->root]]);
        Storage::forgetDisk(DocumentStorage::DISK);
    }

    protected function tearDown(): void
    {
        Storage::disk(DocumentStorage::DISK)->deleteDirectory('receipts');
        putenv('DOCUMENTS_STORAGE');
        unset($_ENV['DOCUMENTS_STORAGE'], $_SERVER['DOCUMENTS_STORAGE']);

        parent::tearDown();
    }

    public function test_a_local_document_is_served_only_through_its_signed_url(): void
    {
        Storage::disk(DocumentStorage::DISK)->put('receipts/r.pdf', 'pdf-bytes');

        $signed = app(DocumentStorage::class)->temporaryUrl('receipts/r.pdf');

        $this->assertStringContainsString('/local-documents/receipts/r.pdf', $signed);
        $this->get($signed)->assertOk()->assertStreamedContent('pdf-bytes');

        $this->get('/local-documents/receipts/r.pdf')->assertForbidden();
        $this->get(str_replace('r.pdf', 'other.pdf', $signed))->assertForbidden();
    }
}
