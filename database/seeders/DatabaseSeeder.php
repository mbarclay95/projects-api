<?php

namespace Database\Seeders;

use App\Models\Users\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * @return void
     */
    public function run()
    {
        $this->call(RolesAndPermissionsSeeder::class);

        $user = new User([
            'name' => 'Michael Barclay',
            'username' => 'test',
            'password' => Hash::make('test'),
        ]);
        $user->save();
        $user->syncRoles(Role::all());
    }
}
