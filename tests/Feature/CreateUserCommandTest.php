<?php

use App\Models\User;

test('a user can be created from the command line', function () {
    $this->artisan('user:create', [
        '--name' => 'Owner',
        '--email' => 'Owner@Example.com',
        '--password' => 'secret-password',
    ])->assertSuccessful();

    $user = User::sole();

    expect($user->email)->toBe('owner@example.com')
        ->and($user->email_verified_at)->not->toBeNull();
});

test('invalid input is rejected', function () {
    $this->artisan('user:create', [
        '--name' => 'Owner',
        '--email' => 'not-an-email',
        '--password' => 'secret-password',
    ])->assertFailed();

    expect(User::count())->toBe(0);
});
