<?php

namespace App\Filament\Resources\Families\Schemas;

use App\Models\Donor;
use App\Models\Family;
use App\Models\Partner;
use App\Models\PartnerDonor;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class FamilyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Verification & status'))
                    ->collapsible()
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        TextInput::make('code')
                            ->label(__('Family code'))
                            ->required()
                            ->maxLength(5)
                            ->unique(ignoreRecord: true),
                        Toggle::make('is_approved')
                            ->label(__('Fully verified'))
                            ->inline(false)
                            ->live()
                            ->afterStateUpdated(function (bool $state, callable $set): void {
                                $set('approval_date', $state ? now()->toDateString() : null);
                                $set('approved_by', $state ? mb_substr((string) Auth::user()?->name, 0, 10) : null);
                            }),
                        Toggle::make('is_in_evaluation')
                            ->label(__('Shown in evaluation'))
                            ->inline(false)
                            ->live()
                            ->afterStateUpdated(function (bool $state, callable $set): void {
                                $set('evaluation_date', $state ? now()->toDateString() : null);
                                $set('in_evaluation_by', $state ? mb_substr((string) Auth::user()?->name, 0, 20) : null);
                            }),
                        Grid::make(2)
                            ->columnSpanFull()
                            ->visible(fn (callable $get): bool => (bool) $get('is_approved'))
                            ->schema([
                                DatePicker::make('approval_date')
                                    ->label(__('Data verification date'))
                                    ->native(false)
                                    ->displayFormat('Y-m-d')
                                    ->disabled()
                                    ->dehydrated(),
                                TextInput::make('approved_by')
                                    ->label(__('Verified by'))
                                    ->maxLength(10)
                                    ->disabled()
                                    ->dehydrated(),
                            ]),
                        Grid::make(2)
                            ->columnSpanFull()
                            ->visible(fn (callable $get): bool => (bool) $get('is_in_evaluation'))
                            ->schema([
                                DatePicker::make('evaluation_date')
                                    ->label(__('Evaluation date'))
                                    ->native(false)
                                    ->displayFormat('Y-m-d')
                                    ->disabled()
                                    ->dehydrated(),
                                TextInput::make('in_evaluation_by')
                                    ->label(__('Evaluated by'))
                                    ->maxLength(20)
                                    ->disabled()
                                    ->dehydrated(),
                            ]),
                    ]),
                Section::make(__('Partners'))
                    ->collapsible()
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('partnerAssignments')
                            ->relationship(modifyQueryUsing: fn (Builder $query): Builder => $query->with('partnerDonor'))
                            ->hiddenLabel()
                            ->addActionLabel(__('Add partner'))
                            ->columns(3)
                            ->mutateRelationshipDataBeforeFillUsing(fn (array $data): array => self::fromAssignmentData($data))
                            ->mutateRelationshipDataBeforeCreateUsing(fn (array $data): array => self::toAssignmentData($data))
                            ->mutateRelationshipDataBeforeSaveUsing(fn (array $data): array => self::toAssignmentData($data))
                            ->schema([
                                Select::make('donor_id')
                                    ->label(__('Funder'))
                                    ->options(fn (): array => Donor::query()->orderBy('name')->pluck('name', 'id')->all())
                                    ->searchable()
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(fn (callable $set): mixed => $set('partner_id', null)),
                                Select::make('partner_id')
                                    ->label(__('Partner'))
                                    ->options(function (callable $get): array {
                                        $donorId = $get('donor_id');

                                        if (blank($donorId)) {
                                            return [];
                                        }

                                        return Partner::query()
                                            ->whereHas('donors', fn (Builder $query): Builder => $query->whereKey($donorId))
                                            ->orderBy('name')
                                            ->pluck('name', 'id')
                                            ->all();
                                    })
                                    ->searchable()
                                    ->required()
                                    ->disabled(fn (callable $get): bool => blank($get('donor_id')))
                                    ->placeholder(__('Select the funder first')),
                                Select::make('is_active')
                                    ->label(__('Status'))
                                    ->options([
                                        1 => __('Active'),
                                        0 => __('Inactive'),
                                    ])
                                    ->default(1)
                                    ->required(),
                            ]),
                    ]),
                Section::make(__('General information'))
                    ->collapsible()
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        TextInput::make('family_number')
                            ->label(__('Family book number'))
                            ->maxLength(51),
                        TextEntry::make('members_count')
                            ->label(__('Number of family members'))
                            ->state(fn (?Family $record): string => (string) ($record?->members_count ?? 0)),
                        Select::make('parish_id')
                            ->label(__('Parish'))
                            ->relationship('parish', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),
                        TextInput::make('landline')
                            ->label(__('Landline'))
                            ->tel()
                            ->maxLength(10),
                        TextInput::make('mobile')
                            ->label(__('Mobile'))
                            ->tel()
                            ->maxLength(10),
                        Select::make('street_id')
                            ->label(__('Region'))
                            ->relationship('street', 'name')
                            ->searchable()
                            ->preload(),

                        TextInput::make('address')
                            ->label(__('Address'))
                            ->maxLength(250),
                        TextInput::make('building_number')
                            ->label(__('Building number'))
                            ->numeric()->columnSpan(1),
                        TextInput::make('floor')
                            ->label(__('Floor'))
                            ->numeric()->columnSpan(1),
                    ]),
                Section::make(__('Lives with another family'))
                    ->description(__('If the other family is registered in the program, add it from the families list (click Add family). Otherwise, write its details in the note field.'))
                    ->collapsible()
                    ->columnSpanFull()
                    ->columns(1)
                    ->schema([
                        Radio::make('living_with_family')
                            ->label(__('Lives with another family'))
                            ->boolean(__('Yes'), __('No'))
                            ->default(false)
                            ->inline()
                            ->live(),
                        Repeater::make('livingRelations')
                            ->relationship()
                            ->label(__('Families list'))
                            ->addActionLabel(__('Add family'))
                            ->defaultItems(0)
                            ->columns(3)
                            ->live()
                            ->visible(fn (callable $get): bool => (bool) $get('living_with_family'))
                            ->defaultItems(0)
                            ->extraItemActions([
                                Action::make('goToFamily')
                                    ->icon(Heroicon::Eye)
                                    ->color('gray')
                                    ->tooltip(__('Go to family'))
                                    ->modalHeading(__('Family details'))
                                    ->modalWidth('5xl')
                                    ->modalSubmitAction(false)
                                    ->modalCancelActionLabel(__('Close'))
                                    ->schema(function (array $arguments, Repeater $component): array {
                                        $state = $component->getRawItemState($arguments['item']);
                                        $relatedId = $state['related_family_id'] ?? null;
                                        $family = $relatedId
                                            ? Family::query()
                                                ->with([
                                                    'parish',
                                                    'street',
                                                    'memberships.person',
                                                    'partnerAssignments.partnerDonor.donor',
                                                    'partnerAssignments.partnerDonor.partner',
                                                ])
                                                ->find($relatedId)
                                            : null;

                                        return [
                                            Section::make(__('Verification & status'))
                                                ->columns(3)
                                                ->schema([
                                                    TextEntry::make('code')
                                                        ->label(__('Family code'))
                                                        ->state($family?->code ?? '-'),
                                                    TextEntry::make('is_approved')
                                                        ->label(__('Fully verified'))
                                                        ->state(self::yesNo($family?->is_approved)),
                                                    TextEntry::make('is_in_evaluation')
                                                        ->label(__('Shown in evaluation'))
                                                        ->state(self::yesNo($family?->is_in_evaluation)),
                                                    TextEntry::make('approval_date')
                                                        ->label(__('Data verification date'))
                                                        ->state($family?->approval_date?->format('Y-m-d') ?? '-'),
                                                    TextEntry::make('approved_by')
                                                        ->label(__('Verified by'))
                                                        ->state($family?->approved_by ?? '-'),
                                                    TextEntry::make('evaluation_date')
                                                        ->label(__('Evaluation date'))
                                                        ->state($family?->evaluation_date?->format('Y-m-d') ?? '-'),
                                                    TextEntry::make('in_evaluation_by')
                                                        ->label(__('Evaluated by'))
                                                        ->state($family?->in_evaluation_by ?? '-'),
                                                ]),
                                            Section::make(__('Partners'))
                                                ->schema([
                                                    TextEntry::make('partners')
                                                        ->hiddenLabel()
                                                        ->state(self::partnerAssignmentSummary($family))
                                                        ->listWithLineBreaks(),
                                                ]),
                                            Section::make(__('General information'))
                                                ->columns(3)
                                                ->schema([
                                                    TextEntry::make('family_number')
                                                        ->label(__('Family book number'))
                                                        ->state($family?->family_number ?? '-'),
                                                    TextEntry::make('members_count')
                                                        ->label(__('Number of family members'))
                                                        ->state((string) ($family?->members_count ?? 0)),
                                                    TextEntry::make('parish')
                                                        ->label(__('Parish'))
                                                        ->state($family?->parish?->name ?? '-'),
                                                    TextEntry::make('street')
                                                        ->label(__('Region'))
                                                        ->state($family?->street?->name ?? '-'),
                                                    TextEntry::make('landline')
                                                        ->label(__('Landline'))
                                                        ->state($family?->landline ?? '-'),
                                                    TextEntry::make('mobile')
                                                        ->label(__('Mobile'))
                                                        ->state($family?->mobile ?? '-'),
                                                    TextEntry::make('address')
                                                        ->label(__('Address'))
                                                        ->state($family?->address ?? '-'),
                                                    TextEntry::make('building_number')
                                                        ->label(__('Building number'))
                                                        ->state($family?->building_number ?? '-'),
                                                    TextEntry::make('floor')
                                                        ->label(__('Floor'))
                                                        ->state($family?->floor ?? '-'),
                                                ]),
                                        ];
                                    }),
                            ])
                            ->schema([
                                Select::make('related_family_id')
                                    ->label(__('Family code'))
                                    ->relationship('relatedFamily', 'code')
                                    ->searchable()
                                    ->preload()
                                    ->required()
                                    ->live(),
                                TextEntry::make('receiver')
                                    ->label(__('Recipient'))
                                    ->state(fn (callable $get): string => filled($get('related_family_id'))
                                        ? (Family::with('memberships.person')
                                            ->find($get('related_family_id'))?->receiver_name ?? '—')
                                        : '—'),
                                TextInput::make('living_with_notes')
                                    ->label(__('Notes'))
                                    ->maxLength(255),
                            ]),
                        Textarea::make('living_with_notes')
                            ->label(__('Note'))
                            ->helperText(__('If the family is not registered in the program, write its details here.'))
                            ->rows(2)
                            ->required(fn (callable $get): bool => (bool) $get('living_with_family') && ! self::hasLivingRelation($get('livingRelations')))
                            ->validationMessages([
                                'required' => __('Add one family or write a note.'),
                            ])
                            ->visible(fn (callable $get): bool => (bool) $get('living_with_family')),
                    ]),
                Section::make(__('General notes'))
                    ->collapsible()
                    ->columnSpanFull()
                    ->columns(1)
                    ->schema([
                        Textarea::make('note')
                            ->label(__('Family notes'))
                            ->rows(2),
                        Textarea::make('partner_note')
                            ->label(__('Partner notes'))
                            ->rows(2),
                        Textarea::make('evaluation_note')
                            ->label(__('Evaluation notes'))
                            ->rows(2)
                            ->maxLength(200),
                    ]),
            ])
            ->columns(1);
    }
    protected static function fromAssignmentData(array $data): array
    {
        $pairing = PartnerDonor::find($data['partner_donor_id'] ?? null);

        $data['donor_id'] = $pairing?->donor_id;
        $data['partner_id'] = $pairing?->partner_id;
        $data['is_active'] = (int) ($data['is_active'] ?? 1);

        return $data;
    }
    protected static function toAssignmentData(array $data): array
    {
        $donorId = $data['donor_id'] ?? null;
        $partnerId = $data['partner_id'] ?? null;

        unset($data['donor_id'], $data['partner_id']);

        if ($donorId && $partnerId) {
            $data['partner_donor_id'] = PartnerDonor::firstOrCreate([
                'partner_id' => $partnerId,
                'donor_id' => $donorId,
            ])->getKey();
        }

        return $data;
    }
    protected static function hasLivingRelation(mixed $relations): bool
    {
        if (! is_array($relations)) {
            return false;
        }

        foreach ($relations as $relation) {
            if (filled(data_get($relation, 'related_family_id'))) {
                return true;
            }
        }

        return false;
    }
    protected static function yesNo(?bool $state): string
    {
        return $state ? __('Yes') : __('No');
    }
    protected static function partnerAssignmentSummary(?Family $family): array
    {
        if (! $family || $family->partnerAssignments->isEmpty()) {
            return ['-'];
        }

        return $family->partnerAssignments
            ->map(function ($assignment): string {
                $partnerDonor = $assignment->partnerDonor;
                $name = trim(implode(' - ', array_filter([
                    $partnerDonor?->donor?->name,
                    $partnerDonor?->partner?->name,
                ])));
                $status = $assignment->is_active ? __('Active') : __('Inactive');

                return ($name !== '' ? $name : '-') . " ({$status})";
            })
            ->all();
    }
}
