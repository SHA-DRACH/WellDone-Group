<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RegisteredDocument;
use App\Support\Permissions;
use App\Support\Qr;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Every document with its Doc ID. Lists entries only; it never serves files. */
class DocumentRegisterController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can(Permissions::DOCUMENT_REGISTER_VIEW), 403);

        return view('admin.document-register', [
            'documents' => RegisteredDocument::query()
                ->with(['registrar:id,name', 'verifier:id,name'])
                ->when($request->query('q'), fn ($q, $term) => $q->where(fn ($i) => $i
                    ->where('doc_id', 'like', '%'.$term.'%')->orWhere('title', 'like', '%'.$term.'%')))
                ->when($request->query('kind'), fn ($q, $kind) => $q->where('kind', $kind))
                ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
                ->latest('id')->paginate(25)->withQueryString(),
            'kinds' => RegisteredDocument::query()->distinct()->orderBy('kind')->pluck('kind'),
        ]);
    }

    /** The QR code as an image, for placing on a document made elsewhere. */
    public function qr(Request $request, RegisteredDocument $entry): Response
    {
        abort_unless($request->user()->can(Permissions::DOCUMENT_REGISTER_VIEW), 403);

        return response(Qr::png($entry->verify_url), 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'attachment; filename="'.$entry->doc_id.'-qr.png"',
        ]);
    }
}
