<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Fills in a returning customer's details on the new parcel form. */
class CustomerLookupController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Customer::class);

        $phone = Phone::normalize($request->query('phone'));

        if (! Phone::isValid($phone)) {
            return response()->json(['customer' => null]);
        }

        $customer = Customer::where('phone', $phone)->withCount('parcels')->first();

        return response()->json(['customer' => $customer?->only([
            'name', 'phone', 'alt_phone', 'address', 'city', 'district', 'postal_code', 'parcels_count',
        ])]);
    }
}
