<?php

namespace App\Filament\Resources\Families\Schemas;

use App\Filament\Resources\Families\FamilyResource;
use App\Models\Donor;
use App\Models\Family;
use App\Models\Partner;
use App\Models\PartnerDonor;
use App\Models\PartnerGroup;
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
                Section::make('بيانات التدقيق والحالة')
                    ->collapsible()
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        TextInput::make('code')
                            ->label('رمز العائلة')
                            ->required()
                            ->maxLength(5)
                            ->unique(ignoreRecord: true),
                        // Checking this stamps today's date + the current user, disabled.
                        Toggle::make('is_approved')
                            ->label('مدققة بالكامل')
                            ->inline(false)
                            ->live()
                            ->afterStateUpdated(function (bool $state, callable $set): void {
                                $set('approval_date', $state ? now()->toDateString() : null);
                                $set('approved_by', $state ? mb_substr((string) Auth::user()?->name, 0, 10) : null);
                            }),
                        Toggle::make('is_in_evaluation')
                            ->label('تظهر في التقييم')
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
                                    ->label('تاريخ تدقيق البيانات')
                                    ->native(false)
                                    ->displayFormat('Y-m-d')
                                    ->disabled()
                                    ->dehydrated(),
                                TextInput::make('approved_by')
                                    ->label('دُقّقت بواسطة')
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
                                    ->label('تاريخ التقييم')
                                    ->native(false)
                                    ->displayFormat('Y-m-d')
                                    ->disabled()
                                    ->dehydrated(),
                                TextInput::make('in_evaluation_by')
                                    ->label('التقييم بواسطة')
                                    ->maxLength(20)
                                    ->disabled()
                                    ->dehydrated(),
                            ]),
                    ]),

                // ---------- الشركاء ----------
                Section::make('الشركاء')
                    ->collapsible()
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('partnerAssignments')
                            ->relationship(modifyQueryUsing: fn (Builder $query): Builder => $query->with('partnerDonor'))
                            ->hiddenLabel()
                            ->addActionLabel('إضافة شريك')
                            ->columns(3)
                            // The grid stores الممول + الشريك separately, but the table keeps
                            // a single partner_donor pairing — map between the two on fill/save.
                            ->mutateRelationshipDataBeforeFillUsing(fn (array $data): array => self::fromAssignmentData($data))
                            ->mutateRelationshipDataBeforeCreateUsing(fn (array $data): array => self::toAssignmentData($data))
                            ->mutateRelationshipDataBeforeSaveUsing(fn (array $data): array => self::toAssignmentData($data))
                            ->schema([
                                Select::make('donor_id')
                                    ->label('الممول')
                                    ->options(fn (): array => Donor::query()->orderBy('name')->pluck('name', 'id')->all())
                                    ->searchable()
                                    ->required()
                                    // Add a new funder inline.
                                    ->createOptionForm([
                                        TextInput::make('name')
                                            ->label('الاسم (بالعربية)')
                                            ->required()
                                            ->maxLength(100),
                                        TextInput::make('name_en')
                                            ->label('الاسم (بالإنجليزية)')
                                            ->maxLength(100),
                                    ])
                                    ->createOptionUsing(fn (array $data): int => Donor::create($data)->getKey())
                                    ->createOptionModalHeading('إضافة ممول'),
                                Select::make('partner_id')
                                    ->label('الشريك')
                                    ->options(fn (): array => Partner::query()->orderBy('name')->pluck('name', 'id')->all())
                                    ->searchable()
                                    ->required()
                                    // Add a new partner inline (group required).
                                    ->createOptionForm([
                                        TextInput::make('name')
                                            ->label('الاسم (بالعربية)')
                                            ->required()
                                            ->maxLength(100),
                                        TextInput::make('name_en')
                                            ->label('الاسم (بالإنجليزية)')
                                            ->maxLength(100),
                                        Select::make('partner_group_id')
                                            ->label('المجموعة')
                                            ->options(fn (): array => PartnerGroup::query()->orderBy('name')->pluck('name', 'id')->all())
                                            ->searchable()
                                            ->required(),
                                    ])
                                    ->createOptionUsing(fn (array $data): int => Partner::create($data)->getKey())
                                    ->createOptionModalHeading('إضافة شريك'),
                                Select::make('is_active')
                                    ->label('الحالة')
                                    ->options([
                                        1 => 'فعّالة',
                                        0 => 'غير فعّالة',
                                    ])
                                    ->default(1)
                                    ->required(),
                            ]),
                    ]),

                // ---------- معلومات عامة ----------
                Section::make('معلومات عامة')
                    ->collapsible()
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        TextInput::make('family_number')
                            ->label('رقم دفتر العائلة')
                            ->maxLength(51),
                        Placeholder::make('members_count')
                            ->label('عدد أفراد العائلة')
                            ->content(fn (?Family $record): string => (string) ($record?->members_count ?? 0)),
                        Select::make('parish_id')
                            ->label('الطائفة')
                            ->relationship('parish', 'name')
                            ->searchable()
                            ->preload()
                            ->required()
                            // UX: add a new parish inline via the + button.
                            ->createOptionForm([
                                TextInput::make('name')
                                    ->label('الاسم (بالعربية)')
                                    ->required()
                                    ->maxLength(255),
                                TextInput::make('name_en')
                                    ->label('الاسم (بالإنجليزية)')
                                    ->maxLength(255),
                            ])
                            ->createOptionModalHeading('إضافة طائفة')
                            ->editOptionForm([
                                TextInput::make('name')
                                    ->label('الاسم (بالعربية)')
                                    ->required()
                                    ->maxLength(255),
                                TextInput::make('name_en')
                                    ->label('الاسم (بالإنجليزية)')
                                    ->maxLength(255),
                            ])
                            ->editOptionModalHeading('تعديل الطائفة'),
                        TextInput::make('landline')
                            ->label('هاتف')
                            ->tel()
                            ->maxLength(20),
                        TextInput::make('mobile')
                            ->label('موبايل')
                            ->tel()
                            ->maxLength(21),
                        Select::make('street_id')
                            ->label('المنطقة')
                            ->relationship('street', 'name')
                            ->searchable()
                            ->preload()
                            // UX: add a new region/street inline via the + button.
                            ->createOptionForm([
                                TextInput::make('name')
                                    ->label('الاسم (بالعربية)')
                                    ->required()
                                    ->maxLength(255),
                                TextInput::make('name_en')
                                    ->label('الاسم (بالإنجليزية)')
                                    ->maxLength(255),
                            ])
                            ->createOptionModalHeading('إضافة منطقة')
                            ->editOptionForm([
                                TextInput::make('name')
                                    ->label('الاسم (بالعربية)')
                                    ->required()
                                    ->maxLength(255),
                                TextInput::make('name_en')
                                    ->label('الاسم (بالإنجليزية)')
                                    ->maxLength(255),
                            ])
                            ->editOptionModalHeading('تعديل المنطقة'),
                        Textarea::make('address')
                            ->label('العنوان')
                            ->rows(2)
                            ->maxLength(122)
                            ->columnSpan(2),
                        Grid::make(1)
                            ->schema([
                                TextInput::make('building_number')
                                    ->label('رقم البناء')
                                    ->numeric(),
                                TextInput::make('floor')
                                    ->label('الطابق')
                                    ->numeric(),
                            ]),
                    ]),

                // ---------- تسكن مع عائلة أخرى ----------
                Section::make('تسكن مع عائلة أخرى')
                    ->collapsible()
                    ->columnSpanFull()
                    ->columns(1)
                    ->schema([
                        Radio::make('living_with_family')
                            ->label('تسكن مع عائلة أخرى')
                            ->boolean('نعم', 'لا')
                            ->default(false)
                            ->inline()
                            ->live(),
                        // Grid of registered families living together (each with notes + recipient).
                        Repeater::make('livingRelations')
                            ->relationship()
                            ->hiddenLabel()
                            ->addActionLabel('إضافة عائلة')
                            ->columns(3)
                            ->visible(fn (callable $get): bool => (bool) $get('living_with_family'))
                            ->extraItemActions([
                                Action::make('goToFamily')
                                    ->icon(Heroicon::Eye)
                                    ->color('gray')
                                    ->tooltip('الذهاب إلى العائلة')
                                    ->requiresConfirmation()
                                    ->modalHeading('الذهاب إلى العائلة؟')
                                    ->modalSubmitActionLabel('نعم')
                                    ->modalCancelActionLabel('لا')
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
                                    ->label('رمز العائلة')
                                    ->relationship('relatedFamily', 'code')
                                    ->searchable()
                                    ->preload()
                                    ->required()
                                    ->live(),
                                Placeholder::make('receiver')
                                    ->label('المستلم')
                                    ->content(fn (callable $get): string => Family::with('memberships.person')
                                        ->find($get('related_family_id'))?->receiver_name ?? '—'),
                                TextInput::make('note')
                                    ->label('ملاحظات')
                                    ->maxLength(255),
                            ]),
                        // Unregistered family — record as a free-text note.
                        Textarea::make('living_with_notes')
                            ->label('عائلة غير مسجّلة (ملاحظة)')
                            ->helperText('إن كانت العائلة غير مسجّلة في البرنامج، اكتب تفاصيلها هنا.')
                            ->rows(2)
                            ->visible(fn (callable $get): bool => (bool) $get('living_with_family')),
                    ]),

                // ---------- ملاحظات عامة ----------
                Section::make('ملاحظات عامة')
                    ->collapsible()
                    ->columnSpanFull()
                    ->columns(1)
                    ->schema([
                        Textarea::make('note')
                            ->label('ملاحظات العائلة')
                            ->rows(2),
                        Textarea::make('partner_note')
                            ->label('ملاحظات الشريك')
                            ->rows(2),
                        Textarea::make('evaluation_note')
                            ->label('ملاحظات التقييم')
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
