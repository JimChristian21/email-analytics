<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attachments are sent as tracked download links; a download is recorded as
 * a click event that points at the attachment instead of an email_link.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_events', function (Blueprint $table) {
            $table->foreignId('email_attachment_id')->nullable()->after('email_link_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('email_events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('email_attachment_id');
        });
    }
};
