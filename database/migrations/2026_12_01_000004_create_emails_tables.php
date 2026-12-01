<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_template_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject');
            $table->longText('html_body');
            $table->string('status', 32)->default('draft');
            $table->boolean('is_marketing')->default(true);
            $table->boolean('track_opens')->default(true);
            $table->boolean('track_clicks')->default(true);
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('sent_at')->nullable()->index();
            $table->timestamps();

            $table->index(['status', 'scheduled_at']);
        });

        // Recipients chosen while composing; resolved into email_recipients at dispatch time.
        Schema::create('contact_email', function (Blueprint $table) {
            $table->foreignId('email_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->primary(['email_id', 'contact_id']);
        });

        Schema::create('contact_group_email', function (Blueprint $table) {
            $table->foreignId('email_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_group_id')->constrained()->cascadeOnDelete();
            $table->primary(['email_id', 'contact_group_id']);
        });

        Schema::create('email_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 127);
            $table->unsignedInteger('size');
            $table->timestamps();
        });

        Schema::create('email_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email');
            $table->string('name')->nullable();
            $table->string('token', 64)->unique();
            $table->string('status', 32)->default('pending');
            $table->string('rendered_subject')->nullable();
            $table->longText('rendered_html')->nullable();
            $table->string('provider_message_id')->nullable()->index();
            $table->text('error')->nullable();
            $table->unsignedInteger('opens_count')->default(0);
            $table->unsignedInteger('clicks_count')->default(0);
            $table->timestamp('sent_at')->nullable()->index();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('bounced_at')->nullable();
            $table->timestamp('failed_at')->nullable()->index();
            $table->timestamp('first_opened_at')->nullable();
            $table->timestamp('first_clicked_at')->nullable();
            $table->timestamps();

            $table->unique(['email_id', 'email']);
            $table->index(['email_id', 'status']);
        });

        Schema::create('email_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_id')->constrained()->cascadeOnDelete();
            $table->text('url');
            $table->char('url_hash', 64);
            $table->string('token', 40)->unique();
            $table->timestamps();

            $table->unique(['email_id', 'url_hash']);
        });

        Schema::create('email_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_recipient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('email_link_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 32);
            $table->string('provider', 32)->nullable();
            $table->string('provider_event_id', 191)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->nullable();

            $table->unique(['provider', 'provider_event_id']);
            $table->index(['type', 'occurred_at']);
            $table->index(['email_recipient_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_events');
        Schema::dropIfExists('email_links');
        Schema::dropIfExists('email_recipients');
        Schema::dropIfExists('email_attachments');
        Schema::dropIfExists('contact_group_email');
        Schema::dropIfExists('contact_email');
        Schema::dropIfExists('emails');
    }
};
