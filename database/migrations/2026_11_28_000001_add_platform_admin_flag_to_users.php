<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'is_platform_admin')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->boolean('is_platform_admin')
                    ->default(false)
                    ->after('role');
                $table->index('is_platform_admin', 'users_platform_admin_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'is_platform_admin')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropIndex('users_platform_admin_idx');
                $table->dropColumn('is_platform_admin');
            });
        }
    }
};
