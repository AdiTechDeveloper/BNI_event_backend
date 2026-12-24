<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checkpoint_scans', function (Blueprint $table) {
            $table->id();

            // Deleting a registration also removes its scan records
            $table->foreignId('registration_id')->constrained()->cascadeOnDelete();

            // A checkpoint with scan records cannot be deleted
            $table->foreignId('checkpoint_id')->constrained()->restrictOnDelete();

            // Keep the scan record even if the staff account is deleted later
            $table->foreignId('scanned_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamp('scanned_at')->useCurrent();
            $table->timestamps();

            // One QR code can pass each checkpoint only once.
            // This index is what makes the rule safe even for simultaneous scans.
            $table->unique(['registration_id', 'checkpoint_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('checkpoint_scans');
    }
};