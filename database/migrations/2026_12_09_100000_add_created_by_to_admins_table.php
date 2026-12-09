<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admins', function (Blueprint $table) {
            // The sub-admin (scope owner) who created this manager. Lets a sub-admin see and
            // manage the managers they create, even before those managers own any school.
            $table->foreignId('created_by')->nullable()->after('parent_id')
                ->constrained('admins')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('admins', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
        });
    }
};
