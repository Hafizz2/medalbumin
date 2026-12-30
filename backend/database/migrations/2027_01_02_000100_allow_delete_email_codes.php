<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Email codes now also confirm account deletion on /delete-account (purpose "delete"). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_codes', function (Blueprint $table) {
            $table->string('purpose', 20)->change();
        });
    }

    public function down(): void
    {
        Schema::table('email_codes', function (Blueprint $table) {
            $table->enum('purpose', ['signup', 'reset'])->change();
        });
    }
};
