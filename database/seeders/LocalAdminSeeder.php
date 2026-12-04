<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class LocalAdminSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local') || ! env('DEMO_ADMIN_EMAIL') || ! env('DEMO_ADMIN_PASSWORD')) {
            return;
        }
        $user = User::firstOrNew(['email' => env('DEMO_ADMIN_EMAIL')]);
        if ($user->exists) {
            return;
        }
        $user->name = 'Admin Demo';
        $user->password = env('DEMO_ADMIN_PASSWORD');
        $user->role = 'admin';
        $user->save();
    }
}
