<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * This migration is written so it can be run again safely.
     * Earlier runs failed halfway, so every change is checked before it is applied.
     */
    public function up(): void
    {
        // 1. Remove the old scans table first, so nothing points to checkpoints anymore.
        //    The first version of this table was created empty (only id and timestamps).
        Schema::dropIfExists('checkpoint_scans');

        // 2. Old test data has no event, so it cannot be kept.
        //    Staff assignments go first because they point to checkpoints.
        DB::table('checkpoint_user')->delete();
        DB::table('checkpoints')->delete();

        // 3. Add the event_id column if an earlier run did not add it
        if (! Schema::hasColumn('checkpoints', 'event_id')) {
            Schema::table('checkpoints', function (Blueprint $table) {
                $table->unsignedBigInteger('event_id')->after('id');
            });
        }

        // 4. Add the foreign key to events if it is missing
        $hasEventForeignKey = collect(Schema::getForeignKeys('checkpoints'))
            ->contains(fn (array $foreignKey) => $foreignKey['columns'] === ['event_id']);

        if (! $hasEventForeignKey) {
            Schema::table('checkpoints', function (Blueprint $table) {
                $table->foreign('event_id')->references('id')->on('events')->cascadeOnDelete();
            });
        }

        // 5. A checkpoint name now only has to be unique inside its event
        if (Schema::hasIndex('checkpoints', ['name'], 'unique')) {
            Schema::table('checkpoints', function (Blueprint $table) {
                $table->dropUnique(['name']);
            });
        }

        if (! Schema::hasIndex('checkpoints', ['event_id', 'name'], 'unique')) {
            Schema::table('checkpoints', function (Blueprint $table) {
                $table->unique(['event_id', 'name']);
            });
        }

        // 6. Create the scans table with its full structure.
        //    Scans are removed together with their checkpoint, so deleting a whole event works.
        //    The app itself still blocks deleting a single checkpoint that already has scans.
        Schema::create('checkpoint_scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registration_id')->constrained()->cascadeOnDelete();
            $table->foreignId('checkpoint_id')->constrained()->cascadeOnDelete();
            $table->foreignId('scanned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('scanned_at')->useCurrent();
            $table->timestamps();

            // One QR code can be scanned only once at each checkpoint.
            // This index keeps the rule safe even when two staff scan at the same moment.
            $table->unique(['registration_id', 'checkpoint_id']);
        });
    }

    public function down(): void
    {
        // Scans of event-wise checkpoints cannot be kept without events
        DB::table('checkpoint_scans')->delete();
        DB::table('checkpoint_user')->delete();
        DB::table('checkpoints')->delete();

        Schema::table('checkpoints', function (Blueprint $table) {
            $table->dropForeign(['event_id']);
            $table->dropUnique(['event_id', 'name']);
            $table->dropColumn('event_id');
            $table->unique('name');
        });
    }
};