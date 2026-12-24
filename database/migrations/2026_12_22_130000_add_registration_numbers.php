<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            // Short code at the start of every registration ID, for example "ABM" in ABM-0007
            $table->string('registration_prefix', 10)->nullable()->after('slug');

            // Last registration number given in this event. Increased in one SQL statement,
            // so two people registering at the same moment never get the same number.
            $table->unsignedInteger('registration_counter')->default(0)->after('registration_prefix');
        });

        Schema::table('registrations', function (Blueprint $table) {
            // Running number inside the event: 1, 2, 3 ...
            $table->unsignedInteger('serial')->nullable()->after('event_id');

            // What people see, for example ABM-0007
            $table->string('registration_no', 30)->nullable()->after('serial');

            $table->unique(['event_id', 'serial']);
            $table->index('registration_no');
        });

        // Give numbers to registrations that already exist, oldest first
        foreach (DB::table('events')->orderBy('id')->get(['id', 'name']) as $event) {
            $prefix = $this->prefixFromName($event->name);
            $serial = 0;

            $registrationIds = DB::table('registrations')
                ->where('event_id', $event->id)
                ->orderBy('id')
                ->pluck('id');

            foreach ($registrationIds as $registrationId) {
                $serial++;

                DB::table('registrations')->where('id', $registrationId)->update([
                    'serial' => $serial,
                    'registration_no' => sprintf('%s-%04d', $prefix, $serial),
                ]);
            }

            DB::table('events')->where('id', $event->id)->update([
                'registration_prefix' => $prefix,
                'registration_counter' => $serial,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('registrations', function (Blueprint $table) {
            $table->dropUnique(['event_id', 'serial']);
            $table->dropIndex(['registration_no']);
            $table->dropColumn(['serial', 'registration_no']);
        });

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['registration_prefix', 'registration_counter']);
        });
    }

    /**
     * Same rule as Event::makeRegistrationPrefix(), copied here so the migration
     * keeps working even if the model changes later.
     */
    private function prefixFromName(string $name): string
    {
        $words = preg_split('/\s+/', trim(preg_replace('/[^A-Za-z0-9 ]/', ' ', $name))) ?: [];
        $initials = '';

        foreach ($words as $word) {
            if ($word !== '') {
                $initials .= strtoupper($word[0]);
            }
        }

        if (strlen($initials) >= 2) {
            return substr($initials, 0, 4);
        }

        $letters = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $name));

        return $letters !== '' ? substr($letters, 0, 3) : 'EVT';
    }
};
