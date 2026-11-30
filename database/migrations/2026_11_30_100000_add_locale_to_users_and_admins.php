<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['users', 'admins'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                // Preferred API language (en, fr, pt, es, sw, el, ar). Null = English.
                $t->string('locale', 5)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['users', 'admins'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropColumn('locale');
            });
        }
    }
};
