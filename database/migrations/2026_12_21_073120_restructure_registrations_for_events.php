<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Old test registrations have no event, so they cannot be kept.
        // Scan records go first because they point to registrations.
        if (Schema::hasTable('checkpoint_scans')) {
            DB::table('checkpoint_scans')->delete();
        }
        DB::table('registrations')->delete();

        Schema::table('registrations', function (Blueprint $table) {
            // Mobile and email are now unique per event, not for the whole system
            $table->dropUnique(['mobile']);
            $table->dropUnique(['email']);

            // These now live in the answers JSON column
            $table->dropColumn(['gender', 'organization', 'designation']);
        });

        Schema::table('registrations', function (Blueprint $table) {
            $table->foreignId('event_id')->after('id')->constrained()->cascadeOnDelete();

            // Answers of the custom form fields, keyed by field key
            $table->json('answers')->nullable()->after('photo_path');

            // Payment tracking (verified or not). It does not block the QR code.
            // Values: not_required, pending, verified, rejected
            $table->string('payment_status', 20)->default('not_required')->after('qr_sent_at');
            $table->decimal('payment_amount', 10, 2)->nullable()->after('payment_status');
            $table->string('payment_screenshot_path')->nullable()->after('payment_amount');
            $table->foreignId('payment_verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('payment_verified_at')->nullable();
            $table->string('payment_remark')->nullable();

            // The same person can register for different events, but only once per event
            $table->unique(['event_id', 'mobile']);
            $table->unique(['event_id', 'email']);

            // Speeds up the city-wise and payment filters in the admin panel
            $table->index(['event_id', 'city']);
            $table->index(['event_id', 'payment_status']);
        });
    }

    public function down(): void
    {
        Schema::table('registrations', function (Blueprint $table) {
            $table->dropForeign(['event_id']);
            $table->dropForeign(['payment_verified_by']);

            $table->dropUnique(['event_id', 'mobile']);
            $table->dropUnique(['event_id', 'email']);
            $table->dropIndex(['event_id', 'city']);
            $table->dropIndex(['event_id', 'payment_status']);

            $table->dropColumn([
                'event_id',
                'answers',
                'payment_status',
                'payment_amount',
                'payment_screenshot_path',
                'payment_verified_by',
                'payment_verified_at',
                'payment_remark',
            ]);
        });

        Schema::table('registrations', function (Blueprint $table) {
            $table->enum('gender', ['male', 'female', 'other'])->nullable();
            $table->string('organization')->nullable();
            $table->string('designation')->nullable();
        });
    }
};