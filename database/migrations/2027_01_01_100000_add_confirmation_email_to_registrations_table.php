<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When the confirmation email went out, or why it did not.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('registrations', function (Blueprint $table) {
            $table->timestamp('confirmation_email_sent_at')->nullable();
            $table->string('confirmation_email_error', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('registrations', function (Blueprint $table) {
            $table->dropColumn(['confirmation_email_sent_at', 'confirmation_email_error']);
        });
    }
};
