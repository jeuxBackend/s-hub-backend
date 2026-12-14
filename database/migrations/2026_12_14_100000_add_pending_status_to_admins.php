<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Managers created by a sub-sub-admin wait for the country admin's approval.
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE admins MODIFY status ENUM('active','inactive','pending') NOT NULL DEFAULT 'active'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::table('admins')->where('status', 'pending')->update(['status' => 'inactive']);
            DB::statement("ALTER TABLE admins MODIFY status ENUM('active','inactive') NOT NULL DEFAULT 'active'");
        }
    }
};
