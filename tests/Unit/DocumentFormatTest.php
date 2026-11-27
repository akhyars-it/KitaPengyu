<?php

namespace Tests\Unit;

use App\Support\DocumentStorage;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class DocumentFormatTest extends TestCase
{
    #[TestWith(['proofs/a.pdf', 'pdf'])]
    #[TestWith(['receipts/a.PDF', 'pdf'])]
    #[TestWith(['proofs/a.jpg', 'image'])]
    #[TestWith(['proofs/a.jpeg', 'image'])]
    #[TestWith(['proofs/a.png', 'image'])]
    #[TestWith(['proofs/a.webp', 'image'])]
    #[TestWith(['proofs/a.heic', 'heic'])]
    #[TestWith(['proofs/a.HEIF', 'heic'])]
    #[TestWith(['proofs/a.bin', 'file'])]
    #[TestWith(['proofs/no-extension', 'file'])]
    public function test_the_format_comes_from_the_stored_extension(string $path, string $expected): void
    {
        $this->assertSame($expected, DocumentStorage::format($path));
    }

    public function test_a_missing_or_empty_path_has_no_format(): void
    {
        $this->assertNull(DocumentStorage::format(null));
        $this->assertNull(DocumentStorage::format(''));
    }

    public function test_the_frontend_accept_list_mirrors_the_server(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2).'/resources/js/lib/documents.ts');

        $this->assertStringContainsString("'".DocumentStorage::ACCEPT."'", (string) $source);
    }
}
