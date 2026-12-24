<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The attendee's name, copied from their latest registration at login.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('attendees', 'name')) {
            Schema::table('attendees', function (Blueprint $table) {
                $table->string('name', 150)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('attendees', 'name')) {
            Schema::table('attendees', function (Blueprint $table) {
                $table->dropColumn('name');
            });
        }
    }
};
