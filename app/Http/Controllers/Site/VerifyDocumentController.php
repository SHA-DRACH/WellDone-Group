<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\RegisteredDocument;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Public: is this document genuine? Reached from its QR code or Doc ID. */
class VerifyDocumentController extends Controller
{
    public function index(): View
    {
        seo()->set(['title' => 'Verify a document — '.setting('company.name')]);

        return view('site.verify', ['entry' => null, 'searched' => null]);
    }

    public function search(Request $request): View
    {
        $data = $request->validate(['doc_id' => ['required', 'string', 'max:30']], ['doc_id.required' => 'Enter the Document ID.']);
        $id = strtoupper(trim($data['doc_id']));

        return view('site.verify', [
            'entry' => RegisteredDocument::query()->where('doc_id', $id)->first(),
            'searched' => $id,
        ]);
    }

    public function show(string $token): View|RedirectResponse
    {
        return view('site.verify', [
            'entry' => RegisteredDocument::query()->where('token', $token)->first(),
            'searched' => 'this code',
        ]);
    }
}
