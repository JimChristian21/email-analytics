<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('emails', function (Blueprint $table) {
            // One token for the whole message of a shared email.
            $table->string('tracking_token', 64)->nullable()->unique()->after('delivery_mode');
        });

        // Opens and clicks of shared emails: for the email as a whole, not per recipient.
        Schema::create('shared_email_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_id')->constrained()->cascadeOnDelete();
            $table->foreignId('email_link_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 32);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->nullable();

            $table->index(['email_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shared_email_events');

        Schema::table('emails', function (Blueprint $table) {
            $table->dropUnique(['tracking_token']);
            $table->dropColumn('tracking_token');
        });
    }
};
