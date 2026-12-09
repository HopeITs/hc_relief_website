<?php

namespace App\Http\Controllers;

use App\Services\Signatures\PayoutSignatures;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** T18: serves a stored signature PNG; permissions and center scope are the service's. */
class PayoutSignatureController extends Controller
{
    public function __invoke(Request $request, string $locale, int $center, int $partner, int $family, PayoutSignatures $signatures): StreamedResponse
    {
        return $signatures->image($request->user(), $center, $partner, $family);
    }
}
