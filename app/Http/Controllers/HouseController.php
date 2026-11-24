<?php

namespace App\Http\Controllers;

use App\Http\Requests\House\JoinHouseRequest;
use App\Http\Requests\House\StoreHouseRequest;
use App\Http\Requests\House\UpdateHouseSettingsRequest;
use App\Models\House;
use App\Services\AuditLogger;
use App\Services\HouseCodeGenerator;
use App\Services\HouseMembershipService;
use App\Support\DocumentStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class HouseController extends Controller
{
    public function store(
        StoreHouseRequest $request,
        HouseMembershipService $memberships,
        DocumentStorage $documents,
    ): RedirectResponse {
        $attributes = $request->safe()->except(['payment_qr']);
        $house = $memberships->createHouse($request->user(), $attributes);

        if ($request->hasFile('payment_qr')) {
            $house->update([
                'payment_qr_path' => $documents->storePaymentQr($request->file('payment_qr')),
            ]);
        }

        return redirect()->route('dashboard');
    }

    public function join(JoinHouseRequest $request, HouseMembershipService $memberships): RedirectResponse
    {
        $request->ensureIsNotRateLimited();

        try {
            $memberships->join($request->user(), $request->string('house_code')->toString());
        } catch (ValidationException $exception) {
            RateLimiter::hit($request->throttleKey());
            throw $exception;
        }

        RateLimiter::clear($request->throttleKey());

        return redirect()->route('dashboard');
    }

    public function settings(Request $request, DocumentStorage $documents): Response
    {
        $house = $request->attributes->get('house');
        $this->authorize('update', $house);

        return Inertia::render('House/Settings', [
            'houseSettings' => [
                'name' => $house->name,
                'address' => $house->address,
                'description' => $house->description,
                'rental_due_date' => $house->rental_due_date,
                'number_of_rooms' => $house->number_of_rooms,
                'payment_instructions' => $house->payment_instructions,
                'payment_qr_url' => $documents->paymentQrUrl($house->payment_qr_path),
                'house_code' => $house->house_code,
                'house_code_enabled' => $house->house_code_enabled,
            ],
        ]);
    }

    public function update(UpdateHouseSettingsRequest $request, DocumentStorage $documents): RedirectResponse
    {
        /** @var House $house */
        $house = $request->attributes->get('house');
        $data = $request->safe()->except(['payment_qr', 'remove_payment_qr']);
        $replacedPath = null;

        if ($request->hasFile('payment_qr')) {
            $replacedPath = $house->payment_qr_path;
            $data['payment_qr_path'] = $documents->storePaymentQr($request->file('payment_qr'));
        } elseif ($request->boolean('remove_payment_qr')) {
            $replacedPath = $house->payment_qr_path;
            $data['payment_qr_path'] = null;
        }

        $house->update($data);
        $documents->delete($replacedPath);

        return back()->with('status', 'House settings saved.');
    }

    public function regenerateCode(Request $request, HouseCodeGenerator $codes, AuditLogger $audit): RedirectResponse
    {
        $house = $request->attributes->get('house');
        $this->authorize('update', $house);

        $house->update([
            'house_code' => $codes->unique(),
            'house_code_enabled' => true,
        ]);
        $audit->houseCodeRegenerated($house, $request->user());

        return back()->with('status', 'A new house code was generated.');
    }

    public function disableCode(Request $request, AuditLogger $audit): RedirectResponse
    {
        $house = $request->attributes->get('house');
        $this->authorize('update', $house);

        $house->update(['house_code_enabled' => false]);
        $audit->houseCodeDisabled($house, $request->user());

        return back()->with('status', 'The house code is now disabled.');
    }

    public function enableCode(Request $request): RedirectResponse
    {
        $house = $request->attributes->get('house');
        $this->authorize('update', $house);

        $house->update(['house_code_enabled' => true]);

        return back()->with('status', 'The house code is active again.');
    }

    public function leave(Request $request, HouseMembershipService $memberships): RedirectResponse
    {
        /** @var House $house */
        $house = $request->attributes->get('house');

        $memberships->leave($request->user(), $house);

        return redirect()->route('onboarding')->with('status', 'You have left the house.');
    }
}
