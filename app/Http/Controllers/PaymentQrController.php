<?php

namespace App\Http\Controllers;

use App\Models\House;
use App\Support\DocumentStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves the current house's payment QR through an authenticated route so the
 * private documents disk never needs a permanent public URL.
 */
class PaymentQrController extends Controller
{
    public function __invoke(Request $request, DocumentStorage $documents): StreamedResponse
    {
        /** @var House $house */
        $house = $request->attributes->get('house');

        abort_if($house->payment_qr_path === null || $house->payment_qr_path === '', 404);

        $path = $house->payment_qr_path;
        $disk = Storage::disk(DocumentStorage::DISK);

        abort_unless($disk->exists($path), 404);

        $disposition = $request->boolean('download') ? 'attachment' : 'inline';
        $filename = 'payment-qr.'.$this->extension($path);

        return $disk->response($path, $filename, [
            'Cache-Control' => 'private, max-age=86400',
            'Content-Disposition' => $disposition.'; filename="'.$filename.'"',
        ]);
    }

    private function extension(string $path): string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true) ? $extension : 'png';
    }
}
