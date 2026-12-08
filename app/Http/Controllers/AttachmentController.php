<?php

namespace App\Http\Controllers;

use App\Services\Attachments\AttachmentStore;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** T05: serves private files only after AttachmentStore checks the account's capability in the owning center. */
class AttachmentController extends Controller
{
    public function show(Request $request, string $locale, int $attachment, AttachmentStore $store): StreamedResponse
    {
        return $store->download($request->user(), $attachment, $request->boolean('download'));
    }

    public function logo(Request $request, string $locale, string $owner, int $id, AttachmentStore $store): StreamedResponse
    {
        return $store->logo($request->user(), $owner, $id);
    }
}
