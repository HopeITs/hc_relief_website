<?php

namespace Tests\Feature;

use App\Livewire\Attachments\Index as AttachmentsPage;
use App\Livewire\Attachments\Logo;
use App\Livewire\Attachments\Panel;
use App\Livewire\Complaints\Show as ComplaintPage;
use App\Livewire\Distributions\Setup\Index as DistributionsPage;
use App\Livewire\Lookups\Index;
use App\Livewire\Partners\Index as PartnersPage;
use App\Livewire\People\Profile;
use App\Livewire\Visits\Show;
use App\Services\Attachments\AttachmentStore;
use App\Services\Lookups\LookupCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** T12 + schema v5: attachments of every record kind, the per-section button and the central page. */
class AttachmentLinksTest extends TestCase
{
    use RefreshDatabase;

    public function test_program_editor_embeds_the_logo_and_the_list_shows_it(): void
    {
        Storage::fake(AttachmentStore::DISK);
        $center = $this->seedBase();
        $program = (int) DB::table('programs')->value('id');
        $this->actingAs($this->account('editor', 'administrator', $center));

        $page = Livewire::test(Index::class)->set('table', 'programs');
        $page->assertDontSeeLivewire('attachments.logo');
        $page->call('create')->assertDontSeeLivewire('attachments.logo');
        $page->call('cancel')->call('edit', $program)->assertSeeLivewire('attachments.logo');

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        Livewire::test(Logo::class, ['owner' => 'program', 'ownerId' => $program, 'centerId' => $center])
            ->set('upload', UploadedFile::fake()->createWithContent('logo.png', $png))->assertHasNoErrors();
        $path = (string) DB::table('programs')->where('id', $program)->value('logo_path');
        $this->assertStringStartsWith("logos/programs/{$program}/", $path);

        Livewire::test(Index::class)->set('table', 'programs')
            ->assertSee(AttachmentStore::logoUrl('program', $program, $path), false);
        Livewire::test(Index::class)->set('table', 'nationalities')->assertDontSee('/logos/program/', false);
    }

    public function test_program_logo_cannot_be_changed_without_lookups_manage(): void
    {
        Storage::fake(AttachmentStore::DISK);
        $center = $this->seedBase();
        $program = (int) DB::table('programs')->value('id');
        $this->actingAs($this->account('viewer', 'viewer', $center));

        Livewire::test(Logo::class, ['owner' => 'program', 'ownerId' => $program, 'centerId' => $center])
            ->assertDontSee('type="file"', false)
            ->call('remove')->assertForbidden();
        $this->get('/en/lookups')->assertForbidden();
    }

    private const PDF = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";

    public function test_person_and_visit_profiles_embed_the_drawer_and_refresh_the_file_count(): void
    {
        Storage::fake(AttachmentStore::DISK);
        $center = $this->seedBase();
        $records = $this->records($center);
        $actor = $this->account('editor', 'administrator', $center);
        $this->actingAs($actor);
        $person = Livewire::test(Profile::class, ['center' => $center, 'person' => $records['person']])
            ->assertSeeLivewire('attachments.panel');
        $visit = Livewire::test(Show::class, ['center' => $center, 'visit' => $records['visit']])
            ->assertSeeLivewire('attachments.panel');
        foreach (['person' => $person, 'visit' => $visit] as $owner => $page) {
            $panel = Livewire::test(Panel::class)->call('openFor', $owner, $records[$owner], $center)
                ->set('uploads', [$this->pdf($owner.'.pdf')])->call('save')->assertHasNoErrors();
            $page->dispatch('attachments-changed')->assertSee(__('attachments.button_count', ['count' => 1]));
        }
        $this->actingAs($this->account('viewer', 'viewer', $center));
        Livewire::test(Panel::class)->call('openFor', 'person', $records['person'], $center)
            ->assertSee('person.pdf')->assertDontSee('type="file"', false);
        $foreign = $this->records($this->secondCenter());
        Livewire::test(Panel::class)->call('openFor', 'person', $foreign['person'], $center)->assertNotFound();
    }

    private function pdf(string $name = 'scan.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, self::PDF);
    }

    public function test_distribution_and_complaint_buttons_refresh_after_upload_and_removal(): void
    {
        Storage::fake(AttachmentStore::DISK);
        $center = $this->seedBase();
        $records = $this->records($center);
        $this->actingAs($this->account('editor', 'administrator', $center));
        $pages = [
            'distribution' => Livewire::test(DistributionsPage::class),
            'complaint' => Livewire::test(ComplaintPage::class, ['center' => $center, 'complaint' => $records['complaint']]),
        ];

        foreach ($pages as $owner => $page) {
            $page->assertSeeLivewire('attachments.panel')->assertSee('attachments-open', false);
            $panel = Livewire::test(Panel::class)->dispatch('attachments-open', owner: $owner, id: $records[$owner], center: $center)
                ->set('uploads', [$this->pdf($owner.'.pdf')])->call('save')
                ->assertHasNoErrors()->assertDispatched('attachments-changed')->assertSee($owner.'.pdf');
            $page->dispatch('attachments-changed')->assertSee(__('attachments.button_count', ['count' => 1]));

            $file = (int) DB::table('attachments')->where('original_name', $owner.'.pdf')->value('id');
            $this->get('/en/attachments/'.$file.'?download=1')->assertOk();
            $panel->call('delete', $file)->assertDispatched('attachments-changed')->assertDontSee($owner.'.pdf');
            $page->dispatch('attachments-changed')->assertDontSee(__('attachments.button_count', ['count' => 1]));
        }
    }

    private function distributionPartner(int $center, int $distribution, int $partner, int $program): int
    {
        $link = DB::table('partner_programs')->where('center_id', $center)->where('partner_id', $partner)->where('program_id', $program)->value('id');
        $link ??= DB::table('partner_programs')->insertGetId([
            'center_id' => $center, 'partner_id' => $partner, 'program_id' => $program,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return (int) DB::table('distribution_partners')->insertGetId([
            'center_id' => $center, 'distribution_id' => $distribution, 'partner_program_id' => $link,
            'list_approved' => false, 'receipt_approved' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_distribution_partner_button_opens_only_shared_and_that_partners_files(): void
    {
        Storage::fake(AttachmentStore::DISK);
        $center = $this->seedBase();
        $records = $this->records($center);
        $other = $this->records($center, 'second');
        $first = $this->distributionPartner($center, $records['distribution'], $records['partner'], $records['program']);
        $second = $this->distributionPartner($center, $records['distribution'], $other['partner'], $records['program']);
        $unrelated = $this->distributionPartner($center, $other['distribution'], $other['partner'], $records['program']);
        $admin = $this->account('admin', 'administrator', $center);
        $this->actingAs($admin);
        app()->setLocale('en');
        $store = app(AttachmentStore::class);
        $store->store($admin, $center, 'distribution', $records['distribution'], $this->pdf('shared.pdf'));
        $store->store($admin, $center, 'distribution', $records['distribution'], $this->pdf('second-only.pdf'), [], $second);

        // The panel is mounted with the page; the buttons of an opened distribution talk to it.
        Livewire::test(DistributionsPage::class)->assertSeeLivewire('attachments.panel')->call('edit', $records['distribution'])
            ->assertSee('attachments-open', false);
        Livewire::test(Panel::class)->dispatch('attachments-open', owner: 'distribution', id: $records['distribution'], center: $center, partner: $first)
            ->assertSet('partnerId', $first)->assertSee('shared.pdf')->assertDontSee('second-only.pdf')
            ->assertViewHas('partners', fn ($partners) => $partners->get($first) === 'جهة '.$center)
            ->set('uploads', [$this->pdf('first-only.pdf')])->call('save')->assertHasNoErrors();
        $this->assertDatabaseHas('attachments', ['original_name' => 'first-only.pdf', 'distribution_id' => $records['distribution'], 'distribution_partner_id' => $first]);
        Livewire::test(Panel::class)->call('openFor', 'distribution', $records['distribution'], $center, $second)
            ->assertSee('shared.pdf')->assertSee('second-only.pdf')->assertDontSee('first-only.pdf');
        Livewire::test(Panel::class)->call('openFor', 'distribution', $records['distribution'], $center, $unrelated)->assertNotFound();
    }

    public function test_distribution_and_complaint_files_are_read_only_for_viewers_and_reject_other_centers(): void
    {
        Storage::fake(AttachmentStore::DISK);
        $center = $this->seedBase();
        $records = $this->records($center);
        $admin = $this->account('admin', 'administrator', $center);
        $store = app(AttachmentStore::class);
        $ids = [];
        foreach (['distribution', 'complaint'] as $owner) {
            $ids[$owner] = $store->store($admin, $center, $owner, $records[$owner], $this->pdf($owner.'.pdf'));
        }
        $this->actingAs($this->account('viewer', 'viewer', $center));
        Livewire::test(DistributionsPage::class)->assertSeeLivewire('attachments.panel');
        Livewire::test(ComplaintPage::class, ['center' => $center, 'complaint' => $records['complaint']])->assertSeeLivewire('attachments.panel');
        foreach ($ids as $owner => $file) {
            $this->get('/en/attachments/'.$file)->assertOk();
            Livewire::test(Panel::class)->call('openFor', $owner, $records[$owner], $center)
                ->assertSee($owner.'.pdf')->assertDontSee('type="file"', false)
                ->set('uploads', [$this->pdf('forged.pdf')])->call('save')->assertForbidden();
            Livewire::test(Panel::class)->call('openFor', $owner, $records[$owner], $center)->call('delete', $file)->assertForbidden();
        }
        $this->actingAs($this->account('outsider', 'administrator', $this->secondCenter()));
        foreach ($ids as $owner => $file) {
            $this->get('/en/attachments/'.$file)->assertNotFound();
            Livewire::test(Panel::class)->call('openFor', $owner, $records[$owner], $center)->assertForbidden();
        }
        $this->assertDatabaseMissing('attachments', ['original_name' => 'forged.pdf']);
        $this->assertSame(2, DB::table('attachments')->whereNull('deleted_at')->count());
    }

    /** One record of every owner kind in that center. @return array<string, int> */
    private function records(int $center, string $suffix = ''): array
    {
        $now = now();
        $family = (int) DB::table('families')->insertGetId(['center_id' => $center, 'code' => 'F'.((int) DB::table('families')->max('id') + 1), 'lives_with_other_family' => false, 'created_at' => $now, 'updated_at' => $now]);
        $program = (int) DB::table('programs')->value('id');

        return [
            'family' => $family,
            'person' => (int) DB::table('people')->insertGetId(['center_id' => $center, 'first_name' => 'سامي', 'last_name' => 'حداد', 'is_beneficiary' => true, 'created_at' => $now, 'updated_at' => $now]),
            'visit' => (int) DB::table('visits')->insertGetId(['center_id' => $center, 'family_id' => $family, 'visit_type_id' => (int) DB::table('visit_types')->value('id'), 'state' => 'done', 'visited_on' => '2026-11-01', 'created_at' => $now, 'updated_at' => $now]),
            'partner' => (int) DB::table('partners')->insertGetId(['center_id' => $center, 'name_ar' => 'جهة '.$center.$suffix, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]),
            'program' => $program,
            'distribution' => (int) DB::table('distributions')->insertGetId(['center_id' => $center, 'program_id' => $program, 'name' => 'توزيع '.$center.$suffix, 'kind' => 'cash', 'created_at' => $now, 'updated_at' => $now]),
            'complaint' => (int) DB::table('complaints')->insertGetId(['center_id' => $center, 'family_id' => $family, 'within_criteria' => 'not_studied', 'is_priority' => false, 'status' => 'new', 'received_on' => '2026-11-02', 'created_at' => $now, 'updated_at' => $now]),
        ];
    }

    private function refused(callable $call, array $codes = [403, 404]): void
    {
        try {
            $call();
            $this->fail('The call was not refused.');
        } catch (HttpException $e) {
            $this->assertContains($e->getStatusCode(), $codes);
        }
    }

    public function test_categories_are_seeded_and_editable_as_a_list(): void
    {
        $this->seedBase();
        $this->assertSame(13, DB::table('attachment_categories')->count());
        $this->assertSame(['distribution'], json_decode(DB::table('attachment_categories')->where('code', 'signed_list')->value('applies_to'), true));
        $store = app(AttachmentStore::class);
        $this->assertContains('signed_list', $store->categories('distribution')->pluck('code')->all());
        $this->assertNotContains('signed_list', $store->categories('family')->pluck('code')->all());
        $this->assertContains('other', $store->categories('complaint')->pluck('code')->all());
        $this->assertArrayHasKey('attachment_categories', app(LookupCatalog::class)->tables());
    }

    public function test_every_record_kind_keeps_its_own_files_and_permissions(): void
    {
        Storage::fake(AttachmentStore::DISK);
        $center = $this->seedBase();
        $records = $this->records($center);
        $store = app(AttachmentStore::class);
        $admin = $this->account('admin', 'administrator', $center);
        $other = $this->secondCenter();
        $foreign = $this->records($other);

        foreach ($records as $owner => $id) {
            $file = $store->store($admin, $center, $owner, $id, $this->pdf("{$owner}.pdf"), ['title' => "وثيقة {$owner}"]);
            $row = DB::table('attachments')->find($file);
            $this->assertSame($id, (int) $row->{AttachmentStore::OWNERS[$owner]['column']});
            $this->assertSame($owner, AttachmentStore::ownerOf($row));
            $this->assertStringStartsWith("attachments/{$center}/".AttachmentStore::OWNERS[$owner]['folder']."/{$id}/", $row->file_path);
            $this->assertSame(["{$owner}.pdf"], $store->list($admin, $center, $owner, $id)->pluck('original_name')->all());
            $this->assertSame([$id => 1], $store->counts($admin, $center, $owner, [$id]));
            if ($owner !== 'program') {
                $this->refused(fn () => $store->store($admin, $center, $owner, $foreign[$owner], $this->pdf()));
            }
        }
        $this->assertSame(7, DB::table('attachments')->count());
        $this->refused(fn () => $store->store($admin, $center, 'family', $records['family'], $this->pdf(), [], 1));
        $this->refused(fn () => $store->list($admin, $center, 'nothing', 1));

        // Monitoring may write visits and complaints, and only read the rest.
        $monitor = $this->account('monitor', 'monitoring', $center);
        $this->assertSame(['visit', 'complaint'], $store->manageableOwners($monitor, $center));
        $store->store($monitor, $center, 'visit', $records['visit'], $this->pdf('report.pdf'));
        $this->refused(fn () => $store->store($monitor, $center, 'family', $records['family'], $this->pdf()), [403]);
        $familyFile = (int) DB::table('attachments')->where('original_name', 'family.pdf')->value('id');
        $this->refused(fn () => $store->delete($monitor, $familyFile), [403]);
        $this->actingAs($monitor)->get("/en/attachments/{$familyFile}")->assertOk();

        // Program files are read by any account of that center, written with lookups.manage; outsiders get 404.
        $programFile = (int) DB::table('attachments')->where('original_name', 'program.pdf')->value('id');
        $this->actingAs($this->account('reader', 'viewer', $center))->get("/en/attachments/{$programFile}")->assertOk();
        $this->actingAs($this->account('outsider', 'administrator', $other))->get("/en/attachments/{$programFile}")->assertNotFound();
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'attachments.uploaded', 'subject_type' => 'attachments', 'outcome' => 'succeeded']);
    }

    public function test_details_are_validated_edited_and_audited(): void
    {
        Storage::fake(AttachmentStore::DISK);
        $center = $this->seedBase();
        $records = $this->records($center);
        $store = app(AttachmentStore::class);
        $admin = $this->account('admin', 'administrator', $center);
        $signed = (int) DB::table('attachment_categories')->where('code', 'signed_list')->value('id');
        $identity = (int) DB::table('attachment_categories')->where('code', 'identity')->value('id');

        foreach ([['category_id' => $signed], ['document_date' => now()->addDay()->toDateString()], ['document_date' => '2026-13-40'], ['title' => str_repeat('a', 151)]] as $bad) {
            try {
                $store->store($admin, $center, 'family', $records['family'], $this->pdf(), $bad);
                $this->fail('Accepted '.json_encode($bad));
            } catch (ValidationException) {
            }
        }
        $this->assertSame(0, DB::table('attachments')->count());
        $this->assertSame([], Storage::disk(AttachmentStore::DISK)->allFiles());

        $id = $store->store($admin, $center, 'family', $records['family'], $this->pdf('id.pdf'), ['category_id' => $identity, 'title' => '  هوية  ', 'note' => '', 'document_date' => '2026-10-01']);
        $this->assertDatabaseHas('attachments', ['id' => $id, 'category_id' => $identity, 'title' => 'هوية', 'note' => null, 'document_date' => '2026-10-01']);
        $store->update($admin, $id, ['category_id' => '', 'title' => 'بطاقة', 'note' => 'نسخة واضحة', 'document_date' => '']);
        $this->assertDatabaseHas('attachments', ['id' => $id, 'category_id' => null, 'title' => 'بطاقة', 'note' => 'نسخة واضحة', 'document_date' => null]);
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'attachments.updated', 'subject_id' => $id, 'outcome' => 'succeeded']);
        $this->refused(fn () => $store->update($this->account('reader', 'viewer', $center), $id, ['title' => 'x']), [403]);
    }

    public function test_section_button_counts_and_opens_the_panel(): void
    {
        Storage::fake(AttachmentStore::DISK);
        $center = $this->seedBase();
        $records = $this->records($center);
        $admin = $this->account('admin', 'administrator', $center);
        app(AttachmentStore::class)->store($admin, $center, 'partner', $records['partner'], $this->pdf('agreement.pdf'));
        $this->actingAs($admin);

        Livewire::test(PartnersPage::class)->assertSee(__('attachments.button_count', ['count' => 1]))
            ->assertSee('attachments-open', false)->assertSee('wire:name="attachments.panel"', false);
        Livewire::test(Index::class)->set('table', 'programs')->assertSee(__('attachments.button'))->assertSee('wire:name="attachments.panel"', false);

        $panel = Livewire::test(Panel::class)->call('openFor', 'partner', $records['partner'], $center)
            ->assertSee('agreement.pdf')->assertSee('جهة '.$center)
            ->set('form.title', 'اتفاقية 2026')->set('uploads', [$this->pdf('second.pdf')])->call('save')
            ->assertHasNoErrors()->assertDispatched('attachments-changed')->assertSee('اتفاقية 2026');
        $second = (int) DB::table('attachments')->where('original_name', 'second.pdf')->value('id');
        $panel->call('startEdit', $second)->set('edit.note', 'موقعة')->call('update')->assertHasNoErrors()->assertSee('موقعة');
        $panel->call('close')->assertSet('open', false)->assertDontSee('agreement.pdf');
    }

    public function test_central_page_lists_what_the_account_may_read_and_adds_through_the_picker(): void
    {
        Storage::fake(AttachmentStore::DISK);
        $center = $this->seedBase();
        $records = $this->records($center);
        $store = app(AttachmentStore::class);
        $admin = $this->account('admin', 'administrator', $center);
        $medical = (int) DB::table('attachment_categories')->where('code', 'medical')->value('id');
        $store->store($admin, $center, 'person', $records['person'], $this->pdf('medical.pdf'), ['category_id' => $medical, 'note' => 'تقرير القلب']);
        $store->store($admin, $center, 'distribution', $records['distribution'], $this->pdf('signed.pdf'));
        $foreignCenter = $this->secondCenter();
        $foreign = $this->records($foreignCenter);
        $store->store($this->account('far', 'administrator', $foreignCenter), $foreignCenter, 'family', $foreign['family'], $this->pdf('elsewhere.pdf'));

        $this->actingAs($admin)->get('/ar/attachments')->assertOk()->assertSee('كل المرفقات')->assertSee('medical.pdf')->assertSee('signed.pdf')->assertDontSee('elsewhere.pdf');
        $this->get('/en/attachments')->assertOk()->assertSee('All attachments');
        Livewire::test(AttachmentsPage::class)->set('owner', 'person')->assertSee('medical.pdf')->assertDontSee('signed.pdf')
            ->set('owner', '')->set('search', 'القلب')->assertSee('medical.pdf')->assertDontSee('signed.pdf')
            ->set('search', '')->set('category', (string) $medical)->assertDontSee('signed.pdf')
            ->set('owner', 'nothing')->assertSee(__('attachments.empty_filtered'))
            ->call('clearFilters')->assertSee('signed.pdf');

        // A viewer of people only sees nothing of distributions it cannot read? Viewers read everything; a center outsider is refused.
        Livewire::actingAs($this->account('outsider', 'administrator', $foreignCenter))->test(AttachmentsPage::class)
            ->assertSet('centerId', $foreignCenter)->assertSee('elsewhere.pdf')->assertDontSee('medical.pdf')
            ->set('centerId', $center)->assertForbidden();

        // Adding from the central page: choose the kind and the record, then upload.
        Livewire::actingAs($admin)->test(Panel::class)->call('pick', $center, 'family')->assertSet('picking', true)
            ->set('pickTerm', DB::table('families')->where('id', $records['family'])->value('code'))->assertSee('#'.$records['family'])
            ->call('choose', $records['family'])->assertSet('owner', 'family')->assertSet('ownerId', $records['family'])
            ->set('uploads', [$this->pdf('from-center.pdf')])->call('save')->assertHasNoErrors();
        $this->assertSame($records['family'], (int) DB::table('attachments')->where('original_name', 'from-center.pdf')->value('family_id'));
        Livewire::actingAs($admin)->test(Panel::class)->call('pick', $center, 'family')->call('choose', $foreign['family'])->assertNotFound();
        Livewire::actingAs($this->account('reader', 'viewer', $center))->test(Panel::class)->call('pick', $center)->assertForbidden();
    }

    public function test_upgrade_moves_v4_distribution_files_with_their_ids_and_drops_the_old_table(): void
    {
        $center = $this->seedBase();
        $records = $this->records($center);
        Schema::create('distribution_attachments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('center_id');
            $table->integer('legacy_id')->nullable();
            $table->unsignedBigInteger('distribution_id');
            $table->unsignedBigInteger('distribution_partner_id')->nullable();
            $table->string('file_path');
            $table->string('original_name');
            $table->string('mime_type', 100);
            $table->integer('size_bytes');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
        });
        DB::table('distribution_attachments')->insert([
            ['id' => 41, 'center_id' => $center, 'distribution_id' => $records['distribution'], 'file_path' => 'attachments/1/distributions/x/a.pdf', 'original_name' => 'a.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 10, 'created_at' => '2026-12-01 10:00:00', 'deleted_at' => null],
            ['id' => 42, 'center_id' => $center, 'distribution_id' => $records['distribution'], 'file_path' => 'attachments/1/distributions/x/b.pdf', 'original_name' => 'b.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 20, 'created_at' => '2026-12-02 10:00:00', 'deleted_at' => '2026-12-03 10:00:00'],
        ]);

        (require database_path('migrations/2026_12_08_100002_move_distribution_attachments_to_attachments.php'))->up();

        $this->assertFalse(Schema::hasTable('distribution_attachments'));
        $this->assertDatabaseHas('attachments', ['id' => 41, 'distribution_id' => $records['distribution'], 'file_path' => 'attachments/1/distributions/x/a.pdf', 'created_at' => '2026-12-01 10:00:00']);
        $this->assertDatabaseHas('attachments', ['id' => 42, 'original_name' => 'b.pdf', 'deleted_at' => '2026-12-03 10:00:00']);
        $this->assertCount(12, collect(Schema::getForeignKeys('attachments'))->filter(fn ($fk) => str_starts_with($fk['name'], 'attachments_')));
    }
}
