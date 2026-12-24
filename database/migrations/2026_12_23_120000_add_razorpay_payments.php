<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            // manual = UPI ID / QR image + screenshot, razorpay = automatic QR payment
            $table->string('payment_mode', 20)->default('manual')->after('payment_qr_path');

            // Razorpay keys of this event's organiser. Secrets are stored encrypted.
            $table->string('razorpay_key_id', 100)->nullable()->after('payment_mode');
            $table->text('razorpay_key_secret')->nullable()->after('razorpay_key_id');
            $table->text('razorpay_webhook_secret')->nullable()->after('razorpay_key_secret');
        });

        Schema::table('registrations', function (Blueprint $table) {
            // The fixed amount QR code made for this registration
            $table->string('razorpay_qr_id', 60)->nullable()->after('payment_remark');
            $table->string('razorpay_qr_image_url', 500)->nullable()->after('razorpay_qr_id');
            $table->dateTime('razorpay_qr_expires_at')->nullable()->after('razorpay_qr_image_url');

            // Set when Razorpay confirms the payment
            $table->string('razorpay_payment_id', 60)->nullable()->after('razorpay_qr_expires_at');

            $table->index('razorpay_qr_id');
            $table->unique('razorpay_payment_id');
        });
    }

    public function down(): void
    {
        Schema::table('registrations', function (Blueprint $table) {
            $table->dropIndex(['razorpay_qr_id']);
            $table->dropUnique(['razorpay_payment_id']);
            $table->dropColumn(['razorpay_qr_id', 'razorpay_qr_image_url', 'razorpay_qr_expires_at', 'razorpay_payment_id']);
        });

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['payment_mode', 'razorpay_key_id', 'razorpay_key_secret', 'razorpay_webhook_secret']);
        });
    }
};
