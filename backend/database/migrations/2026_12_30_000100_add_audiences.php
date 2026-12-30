<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Three audiences share one content tree:
 *  - resident    → departments (Internal Medicine, Surgery, …)
 *  - medical     → medical-student subjects + past papers (the original content)
 *  - highschool  → Grade 9–12 subjects (department = subject, `grade` set)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->string('audience', 20)->default('medical')->after('slug');
            $table->unsignedTinyInteger('grade')->nullable()->after('audience');
            $table->index(['audience', 'grade']);
        });

        Schema::table('papers', function (Blueprint $table) {
            $table->string('audience', 20)->default('medical')->after('category');
            $table->index('audience');
        });

        Schema::table('users', function (Blueprint $table) {
            // The category the student last opened from the hub (null until they pick one).
            $table->string('audience', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->dropIndex(['audience', 'grade']);
            $table->dropColumn(['audience', 'grade']);
        });
        Schema::table('papers', function (Blueprint $table) {
            $table->dropIndex(['audience']);
            $table->dropColumn('audience');
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('audience'));
    }
};
