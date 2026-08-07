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
                    ->searchable(),
                TextColumn::make('email')
                    ->label('Email address')
                    ->searchable(),
                TextColumn::make('roles.name')
                    ->label('Roles')
                    ->badge()
                    ->searchable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'inactive' => 'gray',
                        'suspended' => 'danger',
                        default => 'warning',
                    })
                    ->formatStateUsing(fn (string $state): string => ucfirst($state))
                    ->sortable(),
                TextColumn::make('last_login_at')
                    ->dateTime()
                    ->sortable()
                    ->placeholder('Never'),
                TextColumn::make('last_login_ip')
                    ->label('Last login IP')
                    ->placeholder('Unknown')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('last_login_user_agent')
                    ->label('Last device')
                    ->limit(40)
                    ->placeholder('Unknown')
                    ->tooltip(fn (?string $state): ?string => $state)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'active' => 'Active',
                        'inactive' => 'Inactive',
                        'suspended' => 'Suspended',
                    ]),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('sendPasswordResetLink')
                    ->label('Send reset link')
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
                                ->title('Password reset link sent')
                                ->success()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title('Could not send reset link')
                            ->body(__($status))
                            ->danger()
                            ->send();
                    }),
                ActivityLogTimelineTableAction::make('Activities')
                    ->color('success'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
