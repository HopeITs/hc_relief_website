<?php

namespace App\Filament\Resources\Families\Schemas;

use App\Filament\Resources\Families\FamilyResource;
use App\Models\Donor;
use App\Models\Family;
use App\Models\Partner;
use App\Models\PartnerDonor;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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
                // ---------- بيانات التدقيق والحالة ----------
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
                        // Checking this stamps today's date + the current user, disabled.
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
                        // تاريخ التدقيق + دُقّقت بواسطة — auto-filled, disabled, on one line.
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
                        // تاريخ التقييم + التقييم بواسطة — auto-filled, disabled, on one line.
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

                // ---------- الشركاء ----------
                Section::make(__('Partners'))
                    ->collapsible()
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('partnerAssignments')
                            ->relationship(modifyQueryUsing: fn (Builder $query): Builder => $query->with('partnerDonor'))
                            ->hiddenLabel()
                            ->addActionLabel(__('Add partner'))
                            ->columns(3)
                            // The grid stores الممول + الشريك separately, but the table keeps
                            // a single partner_donor pairing — map between the two on fill/save.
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
                                    // Changing the funder resets the partner (its options depend on it).
                                    ->afterStateUpdated(fn (callable $set): mixed => $set('partner_id', null)),
                                Select::make('partner_id')
                                    ->label(__('Partner'))
                                    // Only partners linked to the chosen funder (via partner_donors).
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

                // ---------- معلومات عامة ----------
                Section::make(__('General information'))
                    ->collapsible()
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        TextInput::make('family_number')
                            ->label(__('Family book number'))
                            ->maxLength(51),
                        Placeholder::make('members_count')
                            ->label(__('Number of family members'))
                            ->content(fn (?Family $record): string => (string) ($record?->members_count ?? 0)),
                        Select::make('parish_id')
                            ->label(__('Parish'))
                            ->relationship('parish', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),
                        TextInput::make('landline')
                            ->label(__('Landline'))
                            ->tel()
                            ->maxLength(20),
                        TextInput::make('mobile')
                            ->label(__('Mobile'))
                            ->tel()
                            ->maxLength(21),
                        Select::make('street_id')
                            ->label(__('Region'))
                            ->relationship('street', 'name')
                            ->searchable()
                            ->preload(),

                        TextInput::make('address')
                            ->label(__('Address'))
                            ->maxLength(122),
                        TextInput::make('building_number')
                            ->label(__('Building number'))
                            ->numeric()->columnSpan(1),
                        TextInput::make('floor')
                            ->label(__('Floor'))
                            ->numeric()->columnSpan(1),
                    ]),

                // ---------- تسكن مع عائلة أخرى ----------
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
                        // Grid of registered families living together (each with notes + recipient).
                        Repeater::make('livingRelations')
                            ->relationship()
                            ->label(__('Families list'))
                            ->addActionLabel(__('Add family'))
                            ->defaultItems(0)
                            ->columns(3)
                            ->visible(fn (callable $get): bool => (bool) $get('living_with_family'))
                            ->defaultItems(0)
                            ->extraItemActions([
                                Action::make('goToFamily')
                                    ->icon(Heroicon::Eye)
                                    ->color('gray')
                                    ->tooltip(__('Go to family'))
                                    ->requiresConfirmation()
                                    ->modalHeading(__('Go to the family?'))
                                    ->modalSubmitActionLabel(__('Yes'))
                                    ->modalCancelActionLabel(__('No'))
                                    ->action(function (array $arguments, Repeater $component, $livewire): void {
                                        $state = $component->getRawItemState($arguments['item']);
                                        $relatedId = $state['related_family_id'] ?? null;

                                        if ($relatedId) {
                                            $livewire->redirect(
                                                FamilyResource::getUrl('edit', ['record' => $relatedId]),
                                            );
                                        }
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
                                Placeholder::make('receiver')
                                    ->label(__('Recipient'))
                                    // Auto-updates when a family code is picked (select is ->live()).
                                    ->content(fn (callable $get): string => filled($get('related_family_id'))
                                        ? (Family::with('memberships.person')
                                            ->find($get('related_family_id'))?->receiver_name ?? '—')
                                        : '—'),
                                TextInput::make('living_with_notes')
                                    ->label(__('Notes'))
                                    ->maxLength(255),
                            ]),
                        // Single note field — used whether the other family is registered or not.
                        Textarea::make('living_with_notes')
                            ->label(__('Note'))
                            ->helperText(__('If the family is not registered in the program, write its details here.'))
                            ->rows(2)
                            ->visible(fn (callable $get): bool => (bool) $get('living_with_family')),
                    ]),

                // ---------- ملاحظات عامة ----------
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

    /**
     * Fill: expand a stored partner_donor pairing into separate الممول/الشريك selects.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected static function fromAssignmentData(array $data): array
    {
        $pairing = PartnerDonor::find($data['partner_donor_id'] ?? null);

        $data['donor_id'] = $pairing?->donor_id;
        $data['partner_id'] = $pairing?->partner_id;
        // Normalize boolean to int so it matches the الحالة select options (1/0).
        $data['is_active'] = (int) ($data['is_active'] ?? 1);

        return $data;
    }

    /**
     * Save: collapse the separate الممول/الشريك selects back into a partner_donor pairing
     * (reusing an existing pairing when one already matches).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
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
}
