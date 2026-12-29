<?php

namespace App\Livewire\Visits;

use App\Services\AccountAccess;
use App\Services\Attachments\AttachmentStore;
use App\Services\People\PersonService;
use App\Services\Visits\FamilySurvey;
use App\Services\Visits\FileVisits;
use App\Services\Visits\VisitService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/** "From the visit" inside a family or person file: opens on the last M&E visit and changes to any other visit without leaving the page. */
class FromVisit extends Component
{
    #[Locked]
    public int $centerId;

    #[Locked]
    public ?int $familyId = null;

    /** Set in a person's file: their own answers instead of the family's. */
    #[Locked]
    public ?int $personId = null;

    /** The chosen visit; empty is the visit the file opens on, so a saved address follows the newest one. */
    #[Url(as: 'visit', except: '')]
    public $visit = '';

    public function mount(int $centerId, ?int $familyId = null, ?int $personId = null): void
    {
        abort_if(($familyId === null) === ($personId === null), 422);
        $this->centerId = $centerId;
        $this->familyId = $familyId;
        $this->personId = $personId;
    }

    private function visits(): Collection
    {
        $service = app(FileVisits::class);

        return $this->personId === null ? $service->ofFamily(auth()->user(), $this->centerId, (int) $this->familyId) : $service->ofPerson(auth()->user(), $this->centerId, $this->personId);
    }

    public function show(int $id): void
    {
        abort_unless($this->visits()->contains('id', $id), 404);
        $this->visit = (string) $id;
    }

    /** A file was added to or removed from the visit: refresh the count on its button. */
    #[On('attachments-changed')]
    public function attachmentsChanged(): void {}

    public function render()
    {
        $actor = auth()->user();
        $visits = $this->visits();
        $latest = FileVisits::opensOn($visits);
        // An address with a visit of another file, or a deleted one, opens on the latest.
        $current = (is_scalar($this->visit) ? $visits->firstWhere('id', (int) $this->visit) : null) ?? $latest;
        if ($current === null || $current === $latest) {
            $this->visit = '';
        }
        $data = ['visits' => $visits, 'latest' => $latest, 'current' => $current];
        if ($current !== null) {
            $service = app(FileVisits::class);
            $access = app(AccountAccess::class);
            $place = $visits->search($current, true);
            $profile = app(VisitService::class)->profile($actor, $this->centerId, $current->id);
            $data += [
                'profile' => $profile,
                'older' => $visits[$place + 1] ?? null,
                'newer' => $place > 0 ? $visits[$place - 1] : null,
                'otherFamily' => $this->personId !== null && (int) $current->family_id !== app(PersonService::class)->currentFamilyId($this->centerId, $this->personId),
                'scheduled' => $visits->first(fn ($v) => $v->state === 'scheduled' && $v !== $current),
                'answers' => $this->personId === null ? $service->familyAnswers($actor, $this->centerId, $current->id) : $service->personAnswers($actor, $this->centerId, $current->id, $this->personId),
                'members' => $this->personId === null ? $service->memberLines($actor, $this->centerId, $current->id) : [],
                'canFill' => app(FamilySurvey::class)->editable($actor, $this->centerId, (object) $profile['visit']),
                'canPeople' => $access->check($actor, $this->centerId, 'people.view'),
                'attachmentCount' => app(AttachmentStore::class)->counts($actor, $this->centerId, 'visit', [$current->id])[$current->id] ?? 0,
            ];
        }

        return view('livewire.visits.from-visit', $data);
    }
}
