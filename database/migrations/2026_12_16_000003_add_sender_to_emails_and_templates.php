<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional per-email (and per-template default) sender. Empty means the
 * sender from Mail settings is used.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['email_templates', 'emails'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->string('from_name', 100)->nullable()->after('subject');
                $table->string('from_email')->nullable()->after('from_name');
            });
        }
    }

    public function down(): void
    {
        foreach (['email_templates', 'emails'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn(['from_name', 'from_email']);
            });
        }
    }
};
