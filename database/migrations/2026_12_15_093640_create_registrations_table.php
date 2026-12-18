<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registrations', function (Blueprint $table) {
            $table->id();

            // Personal details
            $table->string('name');
            $table->string('mobile', 15)->unique();
            $table->string('email')->unique();
            $table->enum('gender', ['male', 'female', 'other'])->nullable();
            $table->string('city')->nullable();
            $table->string('organization')->nullable();
            $table->string('designation')->nullable();

            // Uploaded photo (path inside the public disk)
            $table->string('photo_path')->nullable();

            // Random token stored inside the QR code
            $table->string('qr_token', 64)->unique();

            // Set when the QR code is sent on WhatsApp
            $table->timestamp('qr_sent_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registrations');
    }
};