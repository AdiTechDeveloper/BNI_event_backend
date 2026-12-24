<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per attendee email. Registrations are matched to it by email,
        // so one login shows every event the person registered for.
        Schema::create('attendees', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->dateTime('last_login_at')->nullable();
            $table->timestamps();
        });

        // One-time login codes. Only a hash of the code is stored.
        // dateTime is used instead of timestamp so MariaDB never auto-updates the expiry.
        Schema::create('attendee_login_codes', function (Blueprint $table) {
            $table->id();
            $table->string('email')->index();
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('expires_at');
            $table->dateTime('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendee_login_codes');
        Schema::dropIfExists('attendees');
    }
};