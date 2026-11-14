<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * note_versions — версии заметок (TZ_AI.md 2.7).
 * Append-only: только created_at. Хранит историю геометрии/текста заметки.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('note_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('note_id')->constrained('notes')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('geometry');
            $table->text('body')->nullable();
            $table->string('ip_addr', 45)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['note_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('note_versions');
    }
};
