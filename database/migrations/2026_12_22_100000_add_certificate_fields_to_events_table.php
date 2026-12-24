<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            // Background image of the certificate, stored on the public disk
            $table->string('certificate_template_path')->nullable()->after('certificate_released');

            // Name position and style: x, y, font_size, color, align, max_width, font, require_scan
            $table->json('certificate_settings')->nullable()->after('certificate_template_path');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['certificate_template_path', 'certificate_settings']);
        });
    }
};