<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('emails', function (Blueprint $table) {
            $table->string('delivery_mode', 16)->default('individual')->after('html_body');
        });

        foreach (['contact_email', 'contact_group_email', 'email_recipients'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('role', 3)->default('to');
            });
        }
    }

    public function down(): void
    {
        foreach (['contact_email', 'contact_group_email', 'email_recipients'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('role');
            });
        }

        Schema::table('emails', function (Blueprint $table) {
            $table->dropColumn('delivery_mode');
        });
    }
};
