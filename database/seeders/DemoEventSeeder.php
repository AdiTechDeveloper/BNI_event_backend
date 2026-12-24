<?php

namespace Database\Seeders;

use App\Models\Checkpoint;
use App\Models\CheckpointScan;
use App\Models\Event;
use App\Models\EventFormField;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Creates one complete demo event for local testing.
 * Safe to run more than once: existing demo rows are updated, not duplicated.
 *
 * Run with: php artisan db:seed --class=DemoEventSeeder
 */
class DemoEventSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $event = $this->createEvent();
            $this->createFormFields($event);
            $checkpoints = $this->createCheckpoints($event);
            $registrations = $this->createRegistrations($event);
            $this->createScans($registrations, $checkpoints);
        });

        $this->command?->info('Demo event created: demo-tech-summit-2027');
        $this->command?->info('Attendee emails: attendee1@example.com, attendee2@example.com, attendee3@example.com');
    }

    private function createEvent(): Event
    {
        $event = Event::updateOrCreate(
            ['slug' => 'demo-tech-summit-2027'],
            [
                'name' => 'Demo Tech Summit 2027',
                'short_description' => 'A one day demo event for testing the app.',
                'description' => 'Talks, workshops and networking. This event is created by the demo seeder.',
                'start_at' => now()->addMonth()->setTime(9, 30),
                'end_at' => now()->addMonth()->setTime(18, 0),
                'venue_name' => 'City Convention Centre',
                'venue_address' => 'Hall 2, City Convention Centre, Ahmedabad',
                'map_url' => 'https://maps.google.com/?q=Ahmedabad',
                'is_published' => true,
                'registration_open' => true,
                'registration_deadline' => now()->addWeeks(3),
                'is_paid' => true,
                'fee_amount' => 499,
                'payment_upi_id' => 'demo@upi',
                'payment_instructions' => 'Pay the fee by UPI and upload the payment screenshot.',
                'certificate_released' => false,
            ]
        );

        // Give the super admin direct access as well (super admin can see every event anyway)
        $superAdmin = User::where('email', 'superadmin@example.com')->first();

        if ($superAdmin) {
            $event->admins()->syncWithoutDetaching([$superAdmin->id]);
        }

        return $event;
    }

    private function createFormFields(Event $event): void
    {
        $fields = [
            ['field_key' => 'name', 'label' => 'Full name', 'type' => 'text', 'is_required' => true, 'is_system' => true],
            ['field_key' => 'mobile', 'label' => 'Mobile number', 'type' => 'mobile', 'is_required' => true, 'is_system' => true],
            ['field_key' => 'email', 'label' => 'Email address', 'type' => 'email', 'is_required' => true, 'is_system' => true],
            ['field_key' => 'city', 'label' => 'City', 'type' => 'text', 'is_required' => false, 'is_system' => true],
            [
                'field_key' => 'photo',
                'label' => 'Photo',
                'type' => 'file',
                'is_required' => false,
                'is_system' => true,
                'settings' => ['accept' => 'image', 'max_kb' => 2048],
            ],
            [
                'field_key' => 't_shirt_size',
                'label' => 'T-shirt size',
                'type' => 'select',
                'is_required' => false,
                'is_system' => false,
                'options' => ['S', 'M', 'L', 'XL'],
            ],
        ];

        foreach ($fields as $index => $field) {
            EventFormField::updateOrCreate(
                ['event_id' => $event->id, 'field_key' => $field['field_key']],
                [
                    'label' => $field['label'],
                    'type' => $field['type'],
                    'options' => $field['options'] ?? null,
                    'settings' => $field['settings'] ?? null,
                    'is_required' => $field['is_required'],
                    'is_active' => true,
                    'is_system' => $field['is_system'],
                    'sort_order' => ($index + 1) * 10,
                ]
            );
        }
    }

    /**
     * @return array<string, Checkpoint>
     */
    private function createCheckpoints(Event $event): array
    {
        $names = ['Entry Gate', 'Food Area', 'Workshop Hall', 'Exit Gate'];
        $checkpoints = [];

        foreach ($names as $index => $name) {
            $checkpoints[$name] = Checkpoint::updateOrCreate(
                ['event_id' => $event->id, 'name' => $name],
                [
                    'description' => $name . ' checkpoint',
                    'sort_order' => ($index + 1) * 10,
                    'is_active' => true,
                ]
            );
        }

        return $checkpoints;
    }

    /**
     * @return array<string, Registration>
     */
    private function createRegistrations(Event $event): array
    {
        $people = [
            [
                'name' => 'Riya Shah',
                'mobile' => '9000000001',
                'email' => 'attendee1@example.com',
                'city' => 'Ahmedabad',
                'size' => 'M',
                'payment_status' => Registration::PAYMENT_VERIFIED,
            ],
            [
                'name' => 'Aman Patel',
                'mobile' => '9000000002',
                'email' => 'attendee2@example.com',
                'city' => 'Surat',
                'size' => 'L',
                'payment_status' => Registration::PAYMENT_PENDING,
            ],
            [
                'name' => 'Neha Joshi',
                'mobile' => '9000000003',
                'email' => 'attendee3@example.com',
                'city' => 'Vadodara',
                'size' => 'S',
                'payment_status' => Registration::PAYMENT_PENDING,
            ],
        ];

        $registrations = [];

        foreach ($people as $person) {
            $registrations[$person['email']] = Registration::updateOrCreate(
                ['event_id' => $event->id, 'email' => $person['email']],
                [
                    'name' => $person['name'],
                    'mobile' => $person['mobile'],
                    'city' => $person['city'],
                    'answers' => ['t_shirt_size' => $person['size']],
                    'payment_status' => $person['payment_status'],
                    'payment_amount' => $event->fee_amount,
                    'payment_verified_at' => $person['payment_status'] === Registration::PAYMENT_VERIFIED ? now() : null,
                ]
            );
        }

        return $registrations;
    }

    /**
     * attendee1 has passed two checkpoints, attendee2 one, attendee3 none.
     */
    private function createScans(array $registrations, array $checkpoints): void
    {
        $scannerId = User::where('email', 'superadmin@example.com')->value('id');

        $scans = [
            ['attendee1@example.com', 'Entry Gate', 120],
            ['attendee1@example.com', 'Food Area', 60],
            ['attendee2@example.com', 'Entry Gate', 90],
        ];

        foreach ($scans as [$email, $checkpointName, $minutesAgo]) {
            CheckpointScan::firstOrCreate(
                [
                    'registration_id' => $registrations[$email]->id,
                    'checkpoint_id' => $checkpoints[$checkpointName]->id,
                ],
                [
                    'scanned_by' => $scannerId,
                    'scanned_at' => now()->subMinutes($minutesAgo),
                ]
            );
        }
    }
}