<?php

namespace Tests\Feature;

use App\Livewire\Attachments\Logo;
use App\Livewire\Attachments\Panel;
use App\Services\Attachments\AttachmentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AttachmentsTest extends TestCase
{
    use RefreshDatabase;

    private const PDF = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";

    private static function image(string $name): UploadedFile
    {
        $bytes = match (pathinfo($name, PATHINFO_EXTENSION)) {
            'png' => base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='),
            'jpg' => "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xFF\xD9",
            'webp' => "RIFF\x1A\x00\x00\x00WEBPVP8 \x0E\x00\x00\x00\x30\x01\x00\x9D\x01\x2A\x01\x00\x01\x00\x02\x00",
        };

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(AttachmentStore::DISK);
    }

    private function pdf(string $name = 'signed list.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, self::PDF);
    }

    private function distribution(int $center, string $name = 'Winter 2026'): array
    {
        $now = now();
        $program = (int) DB::table('programs')->value('id');
        $distribution = (int) DB::table('distributions')->insertGetId(['center_id' => $center, 'program_id' => $program, 'name' => $name, 'kind' => 'cash', 'created_at' => $now, 'updated_at' => $now]);
        $partner = (int) DB::table('partners')->insertGetId(['center_id' => $center, 'name_ar' => 'جهة '.$name, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $link = (int) DB::table('partner_programs')->insertGetId(['center_id' => $center, 'partner_id' => $partner, 'program_id' => $program, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $row = (int) DB::table('distribution_partners')->insertGetId(['center_id' => $center, 'distribution_id' => $distribution, 'partner_program_id' => $link, 'created_at' => $now, 'updated_at' => $now]);

        return [$distribution, $row, $partner];
    }

    public function test_upload_is_private_audited_and_served_only_to_viewers_of_that_center(): void
    {
        $center = $this->seedBase();
        $other = $this->secondCenter();
        [$distribution, $partnerRow] = $this->distribution($center);
        $clerk = $this->account('clerk', 'data_entry', $center);
        $id = app(AttachmentStore::class)->store($clerk, $center, 'distribution', $distribution, $this->pdf('../../evil\\name.pdf'), [], $partnerRow);

        $row = DB::table('attachments')->find($id);
        $this->assertSame('application/pdf', $row->mime_type);
        $this->assertSame('name.pdf', $row->original_name);
        $this->assertStringStartsWith("attachments/{$center}/distributions/{$distribution}/", $row->file_path);
        Storage::disk(AttachmentStore::DISK)->assertExists($row->file_path);
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'attachments.uploaded', 'subject_id' => $id, 'outcome' => 'succeeded']);

        $viewer = $this->account('reader', 'viewer', $center);
        $response = $this->actingAs($viewer)->get("/ar/attachments/{$id}");
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('inline', $response->headers->get('Content-Disposition'));
        $this->assertSame(self::PDF, $response->streamedContent());
        $this->assertStringContainsString('attachment', $this->get("/ar/attachments/{$id}?download=1")->headers->get('Content-Disposition'));

        $outsider = $this->account('outsider', 'administrator', $other);
        $this->actingAs($outsider)->get("/en/attachments/{$id}")->assertNotFound();
        $this->get('/en/attachments/999999')->assertNotFound();
        auth()->logout();
        $this->get("/en/attachments/{$id}")->assertRedirect();
    }

    public function test_writes_need_manage_rights_and_the_distribution_and_partner_must_match_the_center(): void
    {
        $center = $this->seedBase();
        $other = $this->secondCenter();
        [$distribution, $partnerRow] = $this->distribution($center);
        [$foreign, $foreignPartner] = $this->distribution($other, 'Elsewhere');
        $store = app(AttachmentStore::class);

        $viewer = $this->account('reader', 'viewer', $center);
        try {
            $store->store($viewer, $center, 'distribution', $distribution, $this->pdf());
            $this->fail('A viewer uploaded a file.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'attachments.uploaded', 'outcome' => 'denied', 'account_id' => $viewer->id]);

        $clerk = $this->account('clerk', 'data_entry', $center);
        foreach ([[$center, $foreign, null], [$center, $distribution, $foreignPartner], [$other, $foreign, null]] as [$c, $d, $p]) {
            try {
                $store->store($clerk, $c, 'distribution', $d, $this->pdf(), [], $p);
                $this->fail('A file was attached outside the clerk\'s center.');
            } catch (HttpException $e) {
                $this->assertContains($e->getStatusCode(), [403, 404]);
            }
        }
        $this->assertSame(0, DB::table('attachments')->count());
        $this->assertSame([], Storage::disk(AttachmentStore::DISK)->allFiles());
    }

    public function test_type_and_size_come_from_the_content_and_rejected_files_are_not_kept(): void
    {
        $center = $this->seedBase();
        [$distribution] = $this->distribution($center);
        $clerk = $this->account('clerk', 'data_entry', $center);
        $store = app(AttachmentStore::class);
        $bad = [
            UploadedFile::fake()->createWithContent('list.pdf', '<html><script>alert(1)</script></html>'),
            UploadedFile::fake()->createWithContent('page.html', '<html></html>'),
            UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
            UploadedFile::fake()->createWithContent('list.exe', self::PDF),
            UploadedFile::fake()->create('huge.pdf', AttachmentStore::DOCUMENT_MAX_KB + 1, 'application/pdf'),
        ];
        foreach ($bad as $file) {
            try {
                $store->store($clerk, $center, 'distribution', $distribution, $file);
                $this->fail('Accepted '.$file->getClientOriginalName());
            } catch (ValidationException) {
            }
        }
        $this->assertSame(0, DB::table('attachments')->count());
        $this->assertSame([], Storage::disk(AttachmentStore::DISK)->allFiles());

        $id = $store->store($clerk, $center, 'distribution', $distribution, self::image('scan.png'));
        $this->assertSame('image/png', DB::table('attachments')->where('id', $id)->value('mime_type'));
    }

    public function test_delete_soft_deletes_keeps_the_file_and_hides_it(): void
    {
        $center = $this->seedBase();
        [$distribution] = $this->distribution($center);
        $clerk = $this->account('clerk', 'data_entry', $center);
        $store = app(AttachmentStore::class);
        $id = $store->store($clerk, $center, 'distribution', $distribution, $this->pdf());
        $path = DB::table('attachments')->where('id', $id)->value('file_path');

        $viewer = $this->account('reader', 'viewer', $center);
        try {
            $store->delete($viewer, $id);
            $this->fail('A viewer deleted an attachment.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $store->delete($clerk, $id);
        $this->assertNotNull(DB::table('attachments')->where('id', $id)->value('deleted_at'));
        Storage::disk(AttachmentStore::DISK)->assertExists($path);
        $this->assertCount(0, $store->list($clerk, $center, 'distribution', $distribution));
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'attachments.deleted', 'subject_id' => $id, 'outcome' => 'succeeded']);
        $this->actingAs($clerk)->get("/en/attachments/{$id}")->assertNotFound();
    }

    public function test_legacy_file_paths_cannot_escape_the_private_disk_and_unknown_types_download_as_bytes(): void
    {
        $center = $this->seedBase();
        [$distribution] = $this->distribution($center);
        $clerk = $this->account('clerk', 'data_entry', $center);
        Storage::disk(AttachmentStore::DISK)->put('transfer/old/list.doc', 'legacy bytes');
        $base = ['center_id' => $center, 'distribution_id' => $distribution, 'original_name' => 'old.doc', 'mime_type' => 'text/html', 'size_bytes' => 12, 'created_at' => now(), 'updated_at' => now()];
        $legacy = DB::table('attachments')->insertGetId([...$base, 'legacy_id' => 1, 'file_path' => 'transfer/old/list.doc']);
        $escape = DB::table('attachments')->insertGetId([...$base, 'legacy_id' => 2, 'file_path' => 'transfer/../../../.env']);

        $response = $this->actingAs($clerk)->get("/ar/attachments/{$legacy}");
        $response->assertOk()->assertHeader('Content-Type', 'application/octet-stream');
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        $this->get("/ar/attachments/{$escape}")->assertNotFound();
    }

    public function test_panel_uploads_lists_and_deletes_with_partner_scope(): void
    {
        $center = $this->seedBase();
        [$distribution, $partnerRow] = $this->distribution($center);
        [$foreign] = $this->distribution($this->secondCenter(), 'Elsewhere');
        $clerk = $this->account('clerk', 'data_entry', $center);
        $wholeId = app(AttachmentStore::class)->store($clerk, $center, 'distribution', $distribution, $this->pdf('whole.pdf'));

        $component = Livewire::actingAs($clerk)->test(Panel::class)
            ->call('openFor', 'distribution', $distribution, $center, $partnerRow)
            ->set('uploads', [$this->pdf('partner list.pdf'), UploadedFile::fake()->createWithContent('bad.pdf', 'not a pdf')])
            ->call('save')
            ->assertHasErrors('uploads.1')
            ->assertSee('partner list.pdf')->assertSee('whole.pdf');
        $this->assertSame(2, DB::table('attachments')->count());
        $this->assertSame($partnerRow, (int) DB::table('attachments')->where('original_name', 'partner list.pdf')->value('distribution_partner_id'));
        $component->call('delete', $wholeId)->assertDontSee('whole.pdf');

        // A forged record id goes back through the service: another center's distribution is unknown here.
        // (Uploads to it are refused in test_writes_need_manage_rights_and_the_distribution_and_partner_must_match_the_center.)
        $partnerFile = (int) DB::table('attachments')->where('original_name', 'partner list.pdf')->value('id');
        $component->set('ownerId', $foreign)->assertStatus(404);
        $this->assertNull(DB::table('attachments')->where('id', $partnerFile)->value('deleted_at'));
    }

    public function test_panel_is_read_only_for_viewers_and_refused_to_outsiders(): void
    {
        $center = $this->seedBase();
        [$distribution] = $this->distribution($center);
        $viewer = $this->account('reader', 'viewer', $center);
        Livewire::actingAs($viewer)->test(Panel::class)->call('openFor', 'distribution', $distribution, $center)
            ->assertOk()->assertDontSee(__('attachments.upload'))->call('delete', 1)->assertStatus(404);

        $outsider = $this->account('outsider', 'administrator', $this->secondCenter());
        Livewire::actingAs($outsider)->test(Panel::class)->call('openFor', 'distribution', $distribution, $center)->assertForbidden();
    }

    public function test_partner_and_program_logos_are_private_replaced_and_removed_with_audit(): void
    {
        $center = $this->seedBase();
        $other = $this->secondCenter();
        [, , $partner] = $this->distribution($center);
        $program = (int) DB::table('programs')->value('id');
        $clerk = $this->account('clerk', 'data_entry', $center);
        $store = app(AttachmentStore::class);

        $first = $store->storeLogo($clerk, 'partner', $partner, $center, self::image('logo.png'));
        $second = $store->storeLogo($clerk, 'partner', $partner, $center, self::image('logo.jpg'));
        Storage::disk(AttachmentStore::DISK)->assertExists([$first, $second]);
        $this->assertSame($second, DB::table('partners')->where('id', $partner)->value('logo_path'));
        $this->assertSame(2, DB::table('account_audit_events')->where('event_type', 'attachments.logo_changed')->where('outcome', 'succeeded')->count());

        $viewer = $this->account('reader', 'viewer', $center);
        $this->actingAs($viewer)->get("/en/logos/partner/{$partner}")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($this->account('outsider', 'administrator', $other))->get("/en/logos/partner/{$partner}")->assertNotFound();
        $this->get('/en/logos/family/1')->assertNotFound();

        try {
            $store->storeLogo($clerk, 'partner', $partner, $other, self::image('x.png'));
            $this->fail('Logo written through a center the clerk does not hold.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->expectValidation(fn () => $store->storeLogo($clerk, 'program', $program, $center,
            UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')));

        $path = $store->storeLogo($clerk, 'program', $program, $center, self::image('program.webp'));
        $this->assertStringStartsWith("logos/programs/{$program}/", $path);
        $this->actingAs($viewer)->get("/ar/logos/program/{$program}")->assertOk();

        Livewire::actingAs($clerk)->test(Logo::class, ['owner' => 'partner', 'ownerId' => $partner, 'centerId' => $center])
            ->assertSee(__('attachments.replace_logo'))->call('remove')->assertSee(__('attachments.no_logo'));
        $this->assertNull(DB::table('partners')->where('id', $partner)->value('logo_path'));
        Storage::disk(AttachmentStore::DISK)->assertExists($second);
        Livewire::actingAs($viewer)->test(Logo::class, ['owner' => 'partner', 'ownerId' => $partner, 'centerId' => $center])
            ->assertDontSee(__('attachments.add_logo'));
    }

    private function expectValidation(callable $callback): void
    {
        try {
            $callback();
            $this->fail('Expected a validation error.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }
}
