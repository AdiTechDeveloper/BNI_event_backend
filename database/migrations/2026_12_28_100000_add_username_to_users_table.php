<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Staff, admins and the super admin sign in with a username instead of an email.
 * Email stays on the account but becomes optional.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 30)->nullable()->unique()->after('name');
        });

        // Existing accounts get a username from the part of the email before @,
        // for example info@theaditech.com becomes "info". A number is added if it is taken.
        $taken = [];

        DB::table('users')->orderBy('id')->get(['id', 'email', 'name'])->each(function ($user) use (&$taken) {
            $base = Str::of(Str::before((string) $user->email, '@') ?: $user->name)
                ->lower()
                ->replaceMatches('/[^a-z0-9._-]/', '')
                ->limit(25, '')
                ->toString() ?: 'user';

            if (strlen($base) < 3) {
                $base = str_pad($base, 3, '0');
            }

            $username = $base;
            $number = 1;
            while (in_array($username, $taken, true)) {
                $username = $base . $number++;
            }
            $taken[] = $username;

            DB::table('users')->where('id', $user->id)->update(['username' => $username]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
        });
    }
};
