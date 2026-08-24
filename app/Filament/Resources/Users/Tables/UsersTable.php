<?php

namespace App\Filament\Resources\Users\Tables;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Support\Facades\Password;
use Rmsramos\Activitylog\Actions\ActivityLogTimelineTableAction;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('الاسم')
                    ->searchable(),
                TextColumn::make('email')
                    ->label('البريد الإلكتروني')
                    ->searchable(),
                TextColumn::make('roles.name')
                    ->label('الأدوار')
                    ->badge()
                    ->searchable(),
                TextColumn::make('status')
                    ->label('الحالة')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'inactive' => 'gray',
                        'suspended' => 'danger',
                        default => 'warning',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'active' => 'فعّال',
                        'inactive' => 'غير فعّال',
                        'suspended' => 'موقوف',
                        default => $state,
                    })
                    ->sortable(),
                TextColumn::make('last_login_at')
                    ->label('آخر دخول')
                    ->dateTime()
                    ->sortable()
                    ->placeholder('لم يسجّل الدخول بعد'),
                TextColumn::make('last_login_ip')
                    ->label('عنوان IP لآخر دخول')
                    ->placeholder('غير معروف')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('last_login_user_agent')
                    ->label('آخر جهاز')
                    ->limit(40)
                    ->placeholder('غير معروف')
                    ->tooltip(fn (?string $state): ?string => $state)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label('تاريخ الإنشاء')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label('تاريخ التحديث')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('الحالة')
                    ->options([
                        'active' => 'فعّال',
                        'inactive' => 'غير فعّال',
                        'suspended' => 'موقوف',
                    ]),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('sendPasswordResetLink')
                    ->label('إرسال رابط إعادة التعيين')
                    ->icon('heroicon-o-key')
                    ->requiresConfirmation()
                    ->action(function (User $record): void {
                        $status = Password::broker(Filament::getAuthPasswordBroker())
                            ->sendResetLink(
                                ['email' => $record->email],
                                function (User $user, string $token): void {
                                    $notification = app(ResetPasswordNotification::class, ['token' => $token]);
                                    $notification->url = Filament::getResetPasswordUrl($token, $user);

                                    NotificationFacade::sendNow($user, $notification);

                                    event(new PasswordResetLinkSent($user));
                                },
                            );

                        if ($status === Password::RESET_LINK_SENT) {
                            Notification::make()
                                ->title('تم إرسال رابط إعادة تعيين كلمة المرور')
                                ->success()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title('تعذّر إرسال رابط إعادة التعيين')
                            ->body(__($status))
                            ->danger()
                            ->send();
                    }),
                ActivityLogTimelineTableAction::make('النشاطات')
                    ->color('success'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
