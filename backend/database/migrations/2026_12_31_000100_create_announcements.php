<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Home-screen announcement cards (a horizontal carousel in the app and on the web app). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->json('title');
            $table->json('body')->nullable();
            $table->json('action_label')->nullable();
            $table->string('image_path')->nullable();
            // Screen in the app the card opens (see App\Models\Announcement::LINKS). Never a payment page.
            $table->string('link', 40)->nullable();
            // null = every category; otherwise resident | medical | highschool.
            $table->string('audience', 20)->nullable();
            $table->string('tone', 20)->default('navy');
            $table->boolean('is_active')->default(true);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['is_active', 'audience']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcements');
    }
};
