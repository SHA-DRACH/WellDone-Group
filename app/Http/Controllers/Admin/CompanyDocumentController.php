<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CompanyDocument;
use App\Models\Newsletter;
use App\Models\RegisteredDocument;
use App\Notifications\CompanyDocumentSent;
use App\Services\MediaUploader;
use App\Support\Permissions;
use App\Support\Qr;
use App\Support\Word\Letterhead;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Letters and notices on the company letterhead: written (or uploaded) here,
 * issued with a Doc ID and QR code, then printed or emailed.
 */
class CompanyDocumentController extends Controller
{
    private const DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    public function __construct(protected MediaUploader $uploader) {}

    public function index(): View
    {
        $this->allow(Permissions::COMPANY_DOCUMENTS_VIEW);

        return view('admin.company-documents.index', [
            'documents' => CompanyDocument::query()->with(['author:id,name', 'issuer:id,name', 'registeredDocument'])->latest()->paginate(20),
        ]);
    }

    public function create(): View
    {
        $this->allow(Permissions::COMPANY_DOCUMENTS_CREATE);

        return view('admin.company-documents.form', ['document' => new CompanyDocument]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->allow(Permissions::COMPANY_DOCUMENTS_CREATE);

        $document = CompanyDocument::query()->create($this->validated($request) + ['created_by' => $request->user()->id]);

        return redirect()->route('admin.company-documents.show', $document)->with('success', 'Draft saved. Check it, then issue it.');
    }

    public function show(CompanyDocument $document): View
    {
        $this->allow(Permissions::COMPANY_DOCUMENTS_VIEW);
        $document->load(['author:id,name', 'issuer:id,name', 'registeredDocument']);

        return view('admin.company-documents.show', [
            'document' => $document,
            'subscribers' => Newsletter::query()->subscribed()->count(),
        ]);
    }

    public function edit(CompanyDocument $document): View
    {
        $this->allow(Permissions::COMPANY_DOCUMENTS_CREATE);
        abort_if($document->isIssued(), 403, 'An issued document cannot be changed.');

        return view('admin.company-documents.form', ['document' => $document]);
    }

    public function update(Request $request, CompanyDocument $document): RedirectResponse
    {
        $this->allow(Permissions::COMPANY_DOCUMENTS_CREATE);
        abort_if($document->isIssued(), 403, 'An issued document cannot be changed.');

        $document->update($this->validated($request, $document));

        return redirect()->route('admin.company-documents.show', $document)->with('success', 'Draft saved.');
    }

    /** Gives the document its Doc ID and QR code, and fixes its contents. */
    public function issue(Request $request, CompanyDocument $document): RedirectResponse
    {
        $this->allow(Permissions::COMPANY_DOCUMENTS_ISSUE);
        abort_if($document->isIssued(), 409, 'This document has already been issued.');

        // The ID and link go inside the file, so the entry comes first.
        $path = 'company-documents/'.$document->id.'.docx';
        $entry = RegisteredDocument::register('local', $path, 'Company document', $document->title, $document);

        try {
            $bytes = $document->source_path
                ? Letterhead::stamp((string) Storage::disk('local')->get($document->source_path), $entry->doc_id, $entry->verify_url, Qr::png($entry->verify_url))
                : Letterhead::build($document->title, (string) $document->body, $document->recipient, $entry->doc_id, $entry->verify_url, Qr::png($entry->verify_url));
        } catch (RuntimeException $e) {
            $entry->delete();

            return back()->with('error', $e->getMessage());
        }

        Storage::disk('local')->put($path, $bytes);
        $document->update(['file_path' => $path, 'issued_by' => $request->user()->id, 'issued_at' => now()]);
        $entry->refresh()->markVerified($request->user());

        activity('company-document')->performedOn($document)->causedBy($request->user())->event('issued')
            ->log('Issued "'.$document->title.'" as '.$entry->doc_id);

        return back()->with('success', 'Issued as '.$entry->doc_id.'. You can now download, print or email it.');
    }

    public function download(CompanyDocument $document): StreamedResponse|Response
    {
        $this->allow(Permissions::COMPANY_DOCUMENTS_VIEW);

        if ($document->isIssued()) {
            return Storage::disk('local')->download($document->file_path, $document->file_name, ['Content-Type' => self::DOCX]);
        }

        if ($document->source_path) {
            return Storage::disk('local')->download($document->source_path, $document->file_name);
        }

        return $this->word(Letterhead::build($document->title, (string) $document->body, $document->recipient), 'draft-'.$document->file_name);
    }

    /** The blank letterhead, for writing in Word and uploading back here. */
    public function template(): Response
    {
        $this->allow(Permissions::COMPANY_DOCUMENTS_CREATE);

        return $this->word(Letterhead::build('', '<p>Type your document here, then upload it to the staff panel to issue it with a Document ID and QR code.</p>'), 'welldone-letterhead.docx');
    }

    public function print(CompanyDocument $document): View
    {
        $this->allow(Permissions::COMPANY_DOCUMENTS_VIEW);
        abort_if($document->source_path, 404, 'Download this document and print it from Word.');
        $document->load('registeredDocument');

        return view('admin.company-documents.print', [
            'document' => $document,
            'qr' => $document->isIssued() ? Qr::dataUri($document->registeredDocument->verify_url) : null,
        ]);
    }

    public function send(Request $request, CompanyDocument $document): RedirectResponse
    {
        $this->allow(Permissions::COMPANY_DOCUMENTS_SEND);
        abort_unless($document->isIssued(), 403, 'Issue the document before emailing it.');

        $data = $request->validate([
            'audience' => ['required', 'in:subscribers,addresses'],
            'addresses' => ['required_if:audience,addresses', 'nullable', 'string', 'max:5000'],
            'message' => ['nullable', 'string', 'max:2000'],
            'confirm' => ['required_if:audience,subscribers', 'accepted_if:audience,subscribers'],
        ], ['confirm.*' => 'Tick the box to confirm sending to every subscriber.']);

        if ($data['audience'] === 'subscribers') {
            $count = 0;

            Newsletter::query()->subscribed()->chunkById(200, function ($people) use ($document, $data, &$count): void {
                foreach ($people as $person) {
                    Notification::route('mail', $person->email)
                        ->notify(new CompanyDocumentSent($document, $data['message'] ?? null, $person->name, $person->token));
                    $count++;
                }
            });
        } else {
            $addresses = collect(preg_split('/[\s,;]+/', $data['addresses']))->filter()->unique()->values();

            if ($addresses->isEmpty() || $addresses->count() > 50 || $addresses->contains(fn ($a) => ! filter_var($a, FILTER_VALIDATE_EMAIL))) {
                throw ValidationException::withMessages(['addresses' => 'Enter up to 50 valid email addresses, separated by commas.']);
            }

            $addresses->each(fn (string $a) => Notification::route('mail', $a)->notify(new CompanyDocumentSent($document, $data['message'] ?? null)));
            $count = $addresses->count();
        }

        $document->increment('emails_sent', $count);

        activity('company-document')->performedOn($document)->causedBy($request->user())->event('emailed')
            ->log('Emailed "'.$document->title.'" to '.$count.' '.($data['audience'] === 'subscribers' ? 'subscriber(s)' : 'address(es)'));

        return back()->with('success', $count.' email(s) queued with the document attached.');
    }

    // ------------------------------------------------------------------

    protected function validated(Request $request, ?CompanyDocument $document = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'recipient' => ['nullable', 'string', 'max:500'],
            'body' => [$document?->source_path || $request->hasFile('source') ? 'nullable' : 'required', 'string', 'max:100000'],
            'source' => ['nullable', 'file', 'mimes:docx', 'max:15360'],
        ], ['body.required' => 'Write the document, or upload a finished Word file.']);

        if ($request->hasFile('source')) {
            $data['source_path'] = $this->uploader->privateFile($request->file('source'), 'company-documents/sources');
        }

        $data['body'] = filled($data['body'] ?? null) ? clean($data['body']) : null;
        unset($data['source']);

        return $data;
    }

    protected function word(string $bytes, string $name): Response
    {
        return response($bytes, 200, ['Content-Type' => self::DOCX, 'Content-Disposition' => 'attachment; filename="'.$name.'"']);
    }

    protected function allow(string $permission): void
    {
        abort_unless(auth()->user()->can($permission), 403);
    }
}
