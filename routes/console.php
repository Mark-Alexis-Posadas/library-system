<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('library:access {email} {role : admin, staff, or none} {--create : Create a new account}', function () {
    $email = $this->argument('email');
    $role = $this->argument('role');
    $create = $this->option('create');
    $rules = [
        'email' => ['required', 'email', 'max:255'],
        'role' => [Rule::in($create ? User::MANAGEMENT_ROLES : [...User::MANAGEMENT_ROLES, 'none'])],
    ];
    $validator = Validator::make(compact('email', 'role'), $rules);
    if ($validator->fails()) {
        $this->error($validator->errors()->first());

        return 1;
    }

    $attributes = [];
    if ($create) {
        $attributes = ['name' => $this->ask('Name'), 'password' => $this->secret('Password')];
        $validator = Validator::make($attributes, ['name' => 'required|string|max:255', 'password' => 'required|string|min:8']);
        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return 1;
        }
    }

    return DB::transaction(function () use ($email, $role, $create, $attributes) {
        $user = User::where('email', $email)->lockForUpdate()->first();
        if ($create && $user) {
            $this->error('An account already exists for this email.');

            return 1;
        }
        if (! $create && ! $user) {
            $this->error('Unknown account. Use --create to provision a new operator.');

            return 1;
        }

        $user ??= new User(['email' => $email, ...$attributes]);
        $user->member_id = null;
        $user->role = $role === 'none' ? null : $role;
        if ($user->exists && $user->isDirty('role')) {
            $user->tokens()->delete();
        }
        $user->save();
        $this->info("Access for {$email}: {$role}.");

        return 0;
    });
})->purpose('Set management access for a verified operator');
