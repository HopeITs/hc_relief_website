<?php

use App\Models\User;
use App\Policies\RolePolicy;
use App\Policies\UserPolicy;
use BezhanSalleh\FilamentShield\Traits\HasPanelShield;
use Filament\Models\Contracts\FilamentUser;
use Illuminate\Support\Facades\Gate;
use Mockery\MockInterface;
use Spatie\Permission\Models\Role;

/**
 * @return User&MockInterface
 */
function mockAuthUser(): User
{
    /** @var User $user */
    $user = Mockery::mock(User::class)->makePartial();

    return $user;
}

afterEach(function () {
    Mockery::close();
});

test('users without user or role permissions cannot manage those resources', function () {
    $user = mockAuthUser();
    $targetUser = new User;
    $role = new Role;

    $user->shouldReceive('can')
        ->with('ViewAny:User')
        ->andReturnFalse();

    $user->shouldReceive('can')
        ->with('Update:User')
        ->andReturnFalse();

    $user->shouldReceive('can')
        ->with('ViewAny:Role')
        ->andReturnFalse();

    $user->shouldReceive('can')
        ->with('Update:Role')
        ->andReturnFalse();

    expect(app(UserPolicy::class)->viewAny($user))->toBeFalse()
        ->and(app(UserPolicy::class)->update($user, $targetUser))->toBeFalse()
        ->and(app(RolePolicy::class)->viewAny($user))->toBeFalse()
        ->and(app(RolePolicy::class)->update($user, $role))->toBeFalse();
});

test('matching permissions allow managing users and roles', function () {
    $user = mockAuthUser();
    $targetUser = new User;
    $role = new Role;

    $user->shouldReceive('can')
        ->with('ViewAny:User')
        ->andReturnTrue();

    $user->shouldReceive('can')
        ->with('Update:User')
        ->andReturnTrue();

    $user->shouldReceive('can')
        ->with('ViewAny:Role')
        ->andReturnTrue();

    $user->shouldReceive('can')
        ->with('Update:Role')
        ->andReturnTrue();

    expect(app(UserPolicy::class)->viewAny($user))->toBeTrue()
        ->and(app(UserPolicy::class)->update($user, $targetUser))->toBeTrue()
        ->and(app(RolePolicy::class)->viewAny($user))->toBeTrue()
        ->and(app(RolePolicy::class)->update($user, $role))->toBeTrue();
});

test('last super admin user cannot be deleted', function () {
    $user = mockAuthUser();

    /** @var User&MockInterface $targetUser */
    $targetUser = Mockery::mock(User::class)->makePartial();

    $targetUser->shouldReceive('isLastSuperAdmin')
        ->once()
        ->andReturnTrue();

    $user->shouldNotReceive('can');

    expect(app(UserPolicy::class)->delete($user, $targetUser))->toBeFalse();
});

test('laravel can resolve user and role policies', function () {
    expect(Gate::getPolicyFor(User::class))->toBeInstanceOf(UserPolicy::class)
        ->and(Gate::getPolicyFor(Role::class))->toBeInstanceOf(RolePolicy::class);
});

test('users use shield panel access checks', function () {
    expect(new User)->toBeInstanceOf(FilamentUser::class)
        ->and(class_uses_recursive(User::class))->toContain(HasPanelShield::class);
});
