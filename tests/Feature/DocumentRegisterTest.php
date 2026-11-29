<?php

namespace Tests\Feature;

use App\Models\CompanyDocument;
use App\Models\Division;
use App\Models\DocumentReview;
use App\Models\Newsletter;
use App\Models\RegisteredDocument;
use App\Models\User;
use App\Notifications\CompanyDocumentSent;
use App\Support\Qr;
use App\Support\Roles;
use App\Support\SiteText;
use App\Support\Word\Letterhead;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class DocumentRegisterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        $this->seed(RolePermissionSeeder::class);
    }

    private function staff(string $role, ?Division $division = null): User
    {
        $user = User::factory()->create(['is_active' => true, 'division_id' => $division?->id]);
        $user->assignRole($role);

        return $user;
    }

    /** @return array<string, string> */
    private function unzip(string $bytes): array
    {
        $file = tempnam(sys_get_temp_dir(), 't');
        file_put_contents($file, $bytes);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($file));
        $parts = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $parts[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }

        $zip->close();
        unlink($file);

        return $parts;
    }

    private function assertWellFormed(array $parts): void
    {
        foreach ($parts as $name => $xml) {
            if (str_ends_with($name, '.xml') || str_ends_with($name, '.rels')) {
                $this->assertNotFalse(simplexml_load_string($xml), $name);
            }
        }
    }

    public function test_every_upload_gets_a_doc_id_and_approval_verifies_it(): void
    {
        $division = Division::factory()->create(['slug' => 'medical', 'is_active' => true]);
        $head = $this->staff(Roles::DIVISION_MANAGER, $division);
        $ceo = $this->staff(Roles::CEO);

        $this->actingAs($head)->post(route('admin.division.reviews.store', 'medical'), [
            'doc_title' => 'Secret contract', 'doc_category' => 'contract',
            'doc_file' => UploadedFile::fake()->createWithContent('c.docx', Letterhead::build('Contract', '<p>Terms</p>')),
        ])->assertSessionHasNoErrors();

        $entry = RegisteredDocument::query()->sole();
        $this->assertMatchesRegularExpression('/^WDG-\d{4}-\d{6}$/', $entry->doc_id);
        $this->assertSame('registered', $entry->status);
        $review = DocumentReview::query()->sole();
        $this->get(route('admin.reviews.verified-copy', $review))->assertNotFound();

        // Public: never the title of a private document.
        $this->get($entry->verify_url)->assertOk()->assertSee($entry->doc_id)->assertSee('not verified')->assertDontSee('Secret contract');

        $this->actingAs($ceo)->post(route('admin.reviews.decide', $review), ['decision' => 'approved']);
        $this->assertTrue($entry->fresh()->isVerified());
        $this->get(route('admin.reviews.verified-copy', $review))->assertOk();
        $copy = Storage::disk('local')->get('reviews/verified/'.$entry->doc_id.'.docx');
        $this->assertStringContainsString($entry->doc_id, $this->unzip($copy)['word/document.xml']);
        $this->get($entry->verify_url)->assertSee('Verified document')->assertSee(hash('sha256', $copy));

        $this->actingAs($ceo)->post(route('admin.reviews.decide', $review), ['decision' => 'rejected', 'review_comment' => 'No.']);
        $this->assertFalse($entry->fresh()->isVerified());
    }

    public function test_replacing_a_verified_file_needs_verifying_again(): void
    {
        Storage::disk('local')->put('a.pdf', 'one');
        $entry = RegisteredDocument::register('local', 'a.pdf', 'Download', 'A');
        $entry->markVerified(null);
        RegisteredDocument::register('local', 'a.pdf', 'Download', 'A');
        $this->assertTrue($entry->fresh()->isVerified());

        Storage::disk('local')->put('a.pdf', 'two');
        RegisteredDocument::register('local', 'a.pdf', 'Download', 'A');
        $this->assertFalse($entry->fresh()->isVerified());
    }

    public function test_the_public_check_finds_by_id_and_rejects_unknown(): void
    {
        Storage::disk('local')->put('a.pdf', 'one');
        $entry = RegisteredDocument::register('local', 'a.pdf', 'Employee document', 'Passport of Jane');

        $this->post(route('site.verify.search'), ['doc_id' => strtolower($entry->doc_id)])->assertOk()->assertSee('not verified')->assertDontSee('Jane');
        $this->post(route('site.verify.search'), ['doc_id' => 'WDG-2026-999999'])->assertSee('no document');
        $this->get('/verify/'.str_repeat('x', 40))->assertOk()->assertSee('no document');
    }

    public function test_the_word_file_has_letterhead_watermark_qr_and_safe_text(): void
    {
        $parts = $this->unzip(Letterhead::build('A & B <Ltd>', '<h2>Head</h2><p>Hi <strong>bold <em>both</em></strong><br>x & y</p><ul><li>one</li></ul>', "Jane\nMonrovia", 'WDG-2026-000001', 'https://example.com/verify/x', Qr::png('https://example.com')));

        $this->assertWellFormed($parts);
        $this->assertArrayHasKey('word/media/watermark.png', $parts);
        $this->assertArrayHasKey('word/media/qr.png', $parts);
        // A real PNG: Word shows an empty box for anything else.
        $this->assertStringStartsWith("\x89PNG", $parts['word/media/qr.png']);
        $this->assertGreaterThan(100, getimagesizefromstring($parts['word/media/qr.png'])[0]);
        $this->assertSame('https://example.com', (string) (new \chillerlan\QRCode\QRCode)->readFromBlob($parts['word/media/qr.png']));
        $this->assertStringContainsString('behindDoc="1"', $parts['word/header1.xml']);
        $this->assertStringContainsString('WDG-2026-000001', $parts['word/footer1.xml']);
        $this->assertStringContainsString('A &amp; B &lt;Ltd&gt;', $parts['word/document.xml']);
    }

    public function test_an_uploaded_word_file_is_stamped_and_a_bad_one_refused(): void
    {
        $parts = $this->unzip(Letterhead::stamp(Letterhead::build('T', '<p>B</p>'), 'WDG-2026-000009', 'https://example.com/v', Qr::png('x')));
        $this->assertWellFormed($parts);
        $this->assertArrayHasKey('word/media/wdg-qr.png', $parts);
        $xml = $parts['word/document.xml'];
        $this->assertLessThan(strrpos($xml, '<w:sectPr'), strpos($xml, 'WDG-2026-000009'));

        $this->expectException(\RuntimeException::class);
        Letterhead::stamp('not a zip', 'X', 'https://example.com', 'png');
    }

    public function test_a_company_document_is_drafted_issued_and_emailed(): void
    {
        $ceo = $this->staff(Roles::CEO);
        $this->actingAs($ceo)->post(route('admin.company-documents.store'), [
            'title' => 'Notice', 'body' => '<p>Hello</p><script>alert(1)</script>',
        ])->assertSessionHasNoErrors();

        $doc = CompanyDocument::query()->sole();
        $this->assertStringNotContainsString('script', $doc->body);
        foreach (['index', 'create', 'template'] as $page) {
            $this->get(route('admin.company-documents.'.$page))->assertOk();
        }
        $this->get(route('admin.company-documents.edit', $doc))->assertOk();
        $this->post(route('admin.company-documents.send', $doc), ['audience' => 'addresses', 'addresses' => 'a@b.com'])->assertForbidden();

        $this->post(route('admin.company-documents.issue', $doc))->assertSessionHas('success');
        $entry = RegisteredDocument::query()->sole();
        $this->assertTrue($entry->isVerified());
        $this->assertSame(hash('sha256', Storage::disk('local')->get($doc->fresh()->file_path)), $entry->sha256);
        foreach (['show', 'download', 'print'] as $page) {
            $this->get(route('admin.company-documents.'.$page, $doc))->assertOk();
        }
        $this->put(route('admin.company-documents.update', $doc), ['title' => 'Changed', 'body' => 'x'])->assertForbidden();

        Newsletter::query()->create(['email' => 'yes@example.com', 'confirmed_at' => now()]);
        Newsletter::query()->create(['email' => 'unconfirmed@example.com']);
        $this->post(route('admin.company-documents.send', $doc), ['audience' => 'subscribers'])->assertSessionHasErrors('confirm');
        $this->post(route('admin.company-documents.send', $doc), ['audience' => 'subscribers', 'confirm' => '1'])->assertSessionHas('success');
        Notification::assertSentOnDemandTimes(CompanyDocumentSent::class, 1);
        $this->post(route('admin.company-documents.send', $doc), ['audience' => 'addresses', 'addresses' => 'bad'])->assertSessionHasErrors('addresses');

        $mail = (new CompanyDocumentSent($doc->fresh(), '<b>x</b>', 'Jane', 'token'))->toMail(new \stdClass);
        $this->assertCount(1, $mail->rawAttachments);
        $this->assertStringNotContainsString('<b>x</b>', (string) $mail->render());
    }

    public function test_documents_are_closed_to_roles_without_them(): void
    {
        $officer = $this->staff(Roles::DIVISION_OFFICER, Division::factory()->create(['is_active' => true]));
        $this->actingAs($officer);
        $this->get(route('admin.company-documents.index'))->assertForbidden();
        $this->get(route('admin.document-register.index'))->assertForbidden();
        $this->get(route('admin.site-text.edit'))->assertForbidden();
    }

    public function test_the_register_and_its_qr_open(): void
    {
        Storage::disk('local')->put('a.pdf', 'one');
        $entry = RegisteredDocument::register('local', 'a.pdf', 'Download', 'A');
        $this->actingAs($this->staff(Roles::CEO));
        $this->get(route('admin.document-register.index'))->assertOk()->assertSee($entry->doc_id);
        $this->get(route('admin.document-register.qr', $entry))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->artisan('documents:register')->assertSuccessful();
    }

    public function test_website_text_is_changed_and_put_back(): void
    {
        $pages = SiteText::pages();
        $this->assertGreaterThan(200, array_sum(array_map('count', $pages)));
        $key = 'home.five-divisions-one-standard-of-delivery';
        $this->assertArrayHasKey($key, $pages['home']);
        $this->actingAs($this->staff(Roles::CONTENT_MANAGER));

        foreach (array_keys($pages) as $page) {
            $this->get(route('admin.site-text.edit', $page))->assertOk();
        }

        $this->put(route('admin.site-text.update', 'home'), ['text' => [md5($key) => 'Our <b>five</b> companies']]);
        $this->get(route('site.home'))->assertSee('Our &lt;b&gt;five&lt;/b&gt; companies', false);
        $this->put(route('admin.site-text.update', 'home'), ['text' => [md5($key) => '']]);
        $this->get(route('site.home'))->assertSee('Five divisions, one standard of delivery');
    }

    public function test_a_division_head_edits_their_page_but_not_its_address(): void
    {
        $mine = Division::factory()->create(['slug' => 'mine', 'is_active' => true]);
        $theirs = Division::factory()->create(['slug' => 'theirs', 'is_active' => true]);
        $this->actingAs($this->staff(Roles::DIVISION_MANAGER, $mine));

        $this->get(route('admin.divisions.edit', $mine))->assertOk();
        $this->get(route('admin.divisions.edit', $theirs))->assertForbidden();
        $this->put(route('admin.divisions.update', $mine), [
            'name' => 'Renamed', 'icon' => 'fa-solid fa-x', 'slug' => 'hacked', 'is_active' => '0', 'sort_order' => 99,
        ])->assertSessionHasNoErrors();

        $mine->refresh();
        $this->assertSame(['Renamed', 'mine', true], [$mine->name, $mine->slug, $mine->is_active]);
    }

    public function test_the_brochure_page_and_public_pages_open(): void
    {
        $this->seed(\Database\Seeders\SettingsSeeder::class);
        $this->get(route('site.brochure'))->assertOk()->assertSee('brochure/inside.pdf');

        foreach (['home', 'about', 'leadership', 'csr', 'certifications', 'faqs', 'privacy', 'terms', 'divisions.index', 'services.index', 'projects.index', 'gallery.index', 'blog.index', 'careers.index', 'quote.create', 'contact', 'downloads.index', 'verify'] as $page) {
            $this->get(route('site.'.$page))->assertOk();
        }
    }
}
