<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('token', 40)->unique();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size');
            $table->timestamps();
        });

        Schema::table('email_links', function (Blueprint $table) {
            $table->foreignId('document_id')->nullable()->after('email_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('email_links', function (Blueprint $table) {
            $table->dropConstrainedForeignId('document_id');
        });

        Schema::dropIfExists('documents');
    }
};
