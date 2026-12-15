<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->string('share_token', 40)->nullable()->after('token');
        });

        DB::table('documents')->whereNull('share_token')->orderBy('id')->each(function (object $document): void {
            DB::table('documents')->where('id', $document->id)->update(['share_token' => Str::random(40)]);
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->string('share_token', 40)->nullable(false)->change();
            $table->unique('share_token');
        });

        Schema::create('document_share_opens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('opened_at');
            $table->index(['document_id', 'opened_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_share_opens');

        Schema::table('documents', function (Blueprint $table) {
            $table->dropUnique(['share_token']);
            $table->dropColumn('share_token');
        });
    }
};
