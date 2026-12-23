<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Validator;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('admin:create', function () {
    $name = trim((string) $this->ask('Admin name'));
    $email = strtolower(trim((string) $this->ask('Admin email')));

    $validator = Validator::make(
        ['name' => $name, 'email' => $email],
        [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
        ]
    );

    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }

    $password = (string) $this->secret('Admin password');
    $confirmation = (string) $this->secret('Confirm admin password');

    if (strlen($password) < 8) {
        $this->error('The admin password must be at least 8 characters.');

        return 1;
    }

    if ($password !== $confirmation) {
        $this->error('The password confirmation does not match.');

        return 1;
    }

    $user = User::create([
        'name' => $name,
        'email' => $email,
        'password' => $password,
    ]);
    $user->forceFill(['role' => 'admin'])->save();

    $this->info('Admin account created.');

    return 0;
})->purpose('Create an administrator account');
