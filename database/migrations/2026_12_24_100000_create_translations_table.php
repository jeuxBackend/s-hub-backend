<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('translations', function (Blueprint $table) {
            $table->id();
            $table->string('translatable_type');
            $table->unsignedBigInteger('translatable_id');
            $table->string('field', 64);
            $table->string('locale', 8);
            $table->longText('value');
            $table->string('source_locale', 8)->nullable();
            // md5 of the original text this row was made from. A row whose
            // hash no longer matches the original is ignored (stale).
            $table->string('source_hash', 32);
            $table->timestamps();

            $table->unique(['translatable_type', 'translatable_id', 'field', 'locale'], 'translations_unique');
            $table->index(['translatable_type', 'translatable_id'], 'translations_owner');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('translations');
    }
};
