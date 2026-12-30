<?php

use App\Models\Announcement;
use Database\Seeders\SampleAnnouncementsSeeder;
use Illuminate\Database\Migrations\Migration;

/** Starter Home cards with images, only when there are no announcements yet. Edit them in Admin. */
return new class extends Migration
{
    public function up(): void
    {
        // Not in the test suite: tests expect an empty table.
        if (! app()->runningUnitTests() && ! Announcement::query()->exists()) {
            (new SampleAnnouncementsSeeder)->run();
        }
    }

    public function down(): void
    {
        // Leave them: admins may have edited the cards since.
    }
};
