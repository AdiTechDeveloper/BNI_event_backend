<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - Each event gets its own look (colours, fonts, a second logo in the header).
 * - A WhatsApp thank-you message after registration, which the admin can turn off or reword.
 * - Email becomes optional, so attendees can also log in with their mobile number (WhatsApp OTP).
 *
 * Every step checks first, so running this again after a failed run is safe.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Event branding and WhatsApp settings
        Schema::table('events', function (Blueprint $table) {
            if (! Schema::hasColumn('events', 'theme')) {
                $table->json('theme')->nullable();
            }
            if (! Schema::hasColumn('events', 'partner_logo_path')) {
                $table->string('partner_logo_path')->nullable();
            }
            if (! Schema::hasColumn('events', 'whatsapp_welcome_enabled')) {
                $table->boolean('whatsapp_welcome_enabled')->default(true);
            }
            if (! Schema::hasColumn('events', 'whatsapp_welcome_message')) {
                $table->text('whatsapp_welcome_message')->nullable();
            }
        });

        // Email is optional on the registration form now
        Schema::table('registrations', function (Blueprint $table) {
            $table->string('email', 191)->nullable()->change();

            if (! Schema::hasColumn('registrations', 'whatsapp_welcome_sent_at')) {
                $table->dateTime('whatsapp_welcome_sent_at')->nullable();
            }
            if (! Schema::hasColumn('registrations', 'whatsapp_welcome_error')) {
                $table->string('whatsapp_welcome_error', 255)->nullable();
            }
        });

        // An attendee account is found by email or by mobile number
        Schema::table('attendees', function (Blueprint $table) {
            $table->string('email', 191)->nullable()->change();

            if (! Schema::hasColumn('attendees', 'mobile')) {
                $table->string('mobile', 15)->nullable()->unique();
            }
        });

        // One-time login codes sent by email or WhatsApp
        if (! Schema::hasTable('attendee_otps')) {
            Schema::create('attendee_otps', function (Blueprint $table) {
                $table->id();
                $table->string('channel', 10); // email or whatsapp
                $table->string('destination', 191); // the email or the 10 digit mobile number
                $table->string('code_hash');
                $table->unsignedTinyInteger('attempts')->default(0);
                // dateTime, not timestamp: MariaDB can auto-update the first timestamp column
                $table->dateTime('expires_at');
                $table->dateTime('sent_at');
                $table->timestamps();

                $table->index(['channel', 'destination']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendee_otps');

        Schema::table('attendees', function (Blueprint $table) {
            if (Schema::hasColumn('attendees', 'mobile')) {
                $table->dropUnique(['mobile']);
                $table->dropColumn('mobile');
            }
        });

        Schema::table('registrations', function (Blueprint $table) {
            $table->dropColumn(['whatsapp_welcome_sent_at', 'whatsapp_welcome_error']);
        });

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['theme', 'partner_logo_path', 'whatsapp_welcome_enabled', 'whatsapp_welcome_message']);
        });
    }
};
