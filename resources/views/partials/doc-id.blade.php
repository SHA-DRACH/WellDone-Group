{{-- Expects $model, using HasDocumentId. --}}
@if($docId = $model->registeredDocument()->value('doc_id'))<span class="badge bg-light text-dark border font-monospace" title="Document ID"><i class="fa-solid fa-fingerprint me-1"></i>{{ $docId }}</span>@endif
