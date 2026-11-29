@extends('site.layouts.app')

@section('content')

    @include('site.partials.page-header', [
        'title' => site_text('terms.terms-of-use', 'Terms of Use'),
        'subtitle' => site_text('terms.the-terms-on-which-this-website-is-made-avail', 'The terms on which this website is made available.'),
        'breadcrumbs' => ['Terms of Use' => null],
    ])

    <section class="section">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-8">
                    <div class="alert alert-info small">
                        <i class="fa-solid fa-circle-info me-2"></i>
                        This is a starting template. Have it reviewed by your legal adviser before the site goes live.
                    </div>

                    <div class="prose">
                        <p class="text-muted"><em>Last updated {{ now()->format('F Y') }}</em></p>

                        <h2>{{ site_text('terms.acceptance', 'Acceptance') }}</h2>
                        <p>{{ site_text('terms.by-using-this-website-you-accept-these-terms', 'By using this website you accept these terms. If you do not accept them, please do not use the site.') }}</p>

                        <h2>{{ site_text('terms.information-on-this-site', 'Information on this site') }}</h2>
                        <p>{{ site_text('terms.we-take-care-to-keep-the-content-accurate-and', 'We take care to keep the content accurate and current, but the material here is provided for general information. It is not an offer, and it does not form part of any contract. Specifications, availability and pricing are confirmed only in a written quotation issued by us.') }}</p>

                        <h2>{{ site_text('terms.quotations-and-enquiries', 'Quotations and enquiries') }}</h2>
                        <p>{{ site_text('terms.submitting-a-quotation-request-does-not-creat', 'Submitting a quotation request does not create a contract. A contract arises only when we issue a written quotation and you accept it in writing, subject to our agreed terms of supply.') }}</p>

                        <h2>{{ site_text('terms.intellectual-property', 'Intellectual property') }}</h2>
                        <p>
                            The content, layout, graphics and marks on this site belong to
                            {{ setting('company.legal_name', setting('company.name')) }} or its licensors. You may view
                            and print pages for your own use. You may not reproduce, distribute or otherwise exploit them
                            commercially without our written permission.
                        </p>

                        <h2>{{ site_text('terms.acceptable-use', 'Acceptable use') }}</h2>
                        <p>{{ site_text('terms.you-agree-not-to-use-this-site-to', 'You agree not to use this site to:') }}</p>
                        <ul>
                            <li>{{ site_text('terms.submit-false-misleading-or-unlawful-informati', 'submit false, misleading or unlawful information;') }}</li>
                            <li>{{ site_text('terms.interfere-with-the-operation-or-security-of-t', 'interfere with the operation or security of the site;') }}</li>
                            <li>{{ site_text('terms.attempt-to-gain-unauthorised-access-to-any-pa', 'attempt to gain unauthorised access to any part of it; or') }}</li>
                            <li>{{ site_text('terms.upload-any-file-containing-malicious-code', 'upload any file containing malicious code.') }}</li>
                        </ul>

                        <h2>{{ site_text('terms.third-party-links', 'Third-party links') }}</h2>
                        <p>{{ site_text('terms.where-we-link-to-other-websites-we-do-so-for', 'Where we link to other websites we do so for convenience. We do not control them and we are not responsible for their content or practices.') }}</p>

                        <h2>{{ site_text('terms.availability', 'Availability') }}</h2>
                        <p>{{ site_text('terms.we-aim-to-keep-the-site-available-but-do-not', 'We aim to keep the site available but do not guarantee uninterrupted access. We may suspend, withdraw or change any part of it without notice.') }}</p>

                        <h2>{{ site_text('terms.governing-law', 'Governing law') }}</h2>
                        <p>{{ site_text('terms.these-terms-are-governed-by-the-laws-of-the-r', 'These terms are governed by the laws of the Republic of Liberia, and the courts of Liberia have exclusive jurisdiction.') }}</p>

                        <h2>{{ site_text('terms.contact', 'Contact') }}</h2>
                        <p>
                            Questions about these terms can be sent to
                            <a href="mailto:{{ setting('contact.email_general') }}">{{ setting('contact.email_general') }}</a>.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>

@endsection
