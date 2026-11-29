<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('class_sessions', 'source_metadata')) {
            Schema::table('class_sessions', function (Blueprint $table): void {
                $table->json('source_metadata')->nullable()->after('system_note');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('class_sessions', 'source_metadata')) {
            Schema::table('class_sessions', function (Blueprint $table): void {
                $table->dropColumn('source_metadata');
            });
        }
    }
};
