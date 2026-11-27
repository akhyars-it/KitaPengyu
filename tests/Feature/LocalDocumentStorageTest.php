<?php

namespace Tests\Feature;

use App\Support\DocumentStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocalDocumentStorageTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        putenv('DOCUMENTS_STORAGE');
        unset($_ENV['DOCUMENTS_STORAGE'], $_SERVER['DOCUMENTS_STORAGE']);

        parent::tearDown();
    }

    public function test_documents_use_the_s3_bucket_unless_told_otherwise(): void
    {
        $this->setDocumentsStorage(null);

        $disk = $this->documentsDiskConfig();

        $this->assertSame('s3', $disk['driver']);
        $this->assertSame('private', $disk['visibility']);
    }

    public function test_local_development_keeps_documents_off_the_bucket(): void
    {
        $this->setDocumentsStorage('local');

        $disk = $this->documentsDiskConfig();

        $this->assertSame('local', $disk['driver']);
        $this->assertSame(storage_path('app/private/documents'), $disk['root']);
        $this->assertTrue($disk['serve']);
        $this->assertSame('private', $disk['visibility']);
        $this->assertArrayNotHasKey('bucket', $disk);
    }

    public function test_the_default_disk_is_the_private_documents_disk(): void
    {
        putenv('FILESYSTEM_DISK');
        unset($_ENV['FILESYSTEM_DISK'], $_SERVER['FILESYSTEM_DISK']);

        $config = require config_path('filesystems.php');

        $this->assertSame('documents', $config['default']);
        $this->assertArrayHasKey('documents', $config['disks']);
    }

    private function setDocumentsStorage(?string $value): void
    {
        if ($value === null) {
            putenv('DOCUMENTS_STORAGE');
            unset($_ENV['DOCUMENTS_STORAGE'], $_SERVER['DOCUMENTS_STORAGE']);

            return;
        }

        putenv("DOCUMENTS_STORAGE={$value}");
        $_ENV['DOCUMENTS_STORAGE'] = $_SERVER['DOCUMENTS_STORAGE'] = $value;
    }

    /**
     * @return array<string, mixed>
     */
    private function documentsDiskConfig(): array
    {
        $config = require config_path('filesystems.php');

        return $config['disks'][DocumentStorage::DISK];
    }
}
