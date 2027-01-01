<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('owner:create', function () {
    $email = $this->ask('Email');
    $password = $this->secret('Password (12+ characters)');
    validator(compact('email', 'password'), ['email' => 'required|email|max:255|unique:users', 'password' => 'required|string|min:12|max:72'])->validate();
    User::create(['name' => 'Owner', 'email' => $email, 'password' => $password]);
    $this->info('Owner created');
});
