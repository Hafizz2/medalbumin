<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fingerprint of an imported question (stem + options), so re-running an import never duplicates it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->string('import_hash', 64)->nullable()->after('code');
            $table->index('import_hash');
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropIndex(['import_hash']);
            $table->dropColumn('import_hash');
        });
    }
};
