<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $document->title }}</title>
    <style>
        @page { size: A4; margin: 16mm; }
        body { font: 12pt/1.5 Calibri, Arial, sans-serif; color: #111; max-width: 178mm; margin: 0 auto; padding: 8mm; }
        header { text-align: center; border-bottom: 2px solid #d4af37; padding-bottom: 8px; margin-bottom: 24px; }
        header img { height: 64px; }
        header strong { display: block; color: #0b3c91; font-size: 15pt; }
        header small { color: #555; }
        .mark { position: fixed; inset: 0; display: grid; place-items: center; z-index: -1; }
        .mark img { width: 120mm; opacity: .1; }
        h1 { color: #0b3c91; font-size: 17pt; }
        footer { margin-top: 36px; display: flex; gap: 14px; align-items: center; break-inside: avoid; }
        .bar { text-align: right; margin-bottom: 12px; }
        @media print { .bar { display: none; } body { padding: 0; -webkit-print-color-adjust: exact; print-color-adjust: exact; } }
    </style>
</head>
<body>
    <div class="bar"><button onclick="window.print()">Print</button></div>
    @if(\App\Support\Brand::hasLogo())<div class="mark"><img src="{{ brand('logo') }}" alt=""></div>@endif
    <header>
        @if(\App\Support\Brand::hasLogo())<img src="{{ brand('logo') }}" alt="">@endif
        <strong>{{ setting('company.name') }}</strong>
        <small>{{ collect([setting('contact.address_line1'), setting('contact.address_line2'), setting('contact.city'), setting('contact.country')])->filter()->implode(', ') }}<br>
            {{ collect([setting('contact.phone_primary'), setting('contact.email_general')])->filter()->implode(' · ') }}</small>
    </header>
    <p style="text-align:right">{{ ($document->issued_at ?? now())->format('j F Y') }}</p>
    @if($document->recipient)<p style="white-space:pre-line">{{ $document->recipient }}</p>@endif
    <h1>{{ $document->title }}</h1>
    {!! $document->body !!}
    @if($qr)
        <footer>
            <img src="{{ $qr }}" alt="QR code" width="96" height="96">
            <div><strong>Document ID: {{ $document->registeredDocument->doc_id }}</strong><br><small>Scan the code to check this document.</small></div>
        </footer>
    @else
        <p><strong>DRAFT: not issued.</strong></p>
    @endif
</body>
</html>
