<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            // Optional event logo, shown above the event name
            $table->string('logo_path')->nullable()->after('brochure_path');

            // Optional UPI QR image uploaded by the admin, shown in the registration form
            $table->string('payment_qr_path')->nullable()->after('payment_upi_id');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['logo_path', 'payment_qr_path']);
        });
    }
};
