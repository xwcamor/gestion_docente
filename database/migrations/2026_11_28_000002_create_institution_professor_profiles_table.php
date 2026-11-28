<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institution_professor_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')
                ->constrained('institutions')
                ->cascadeOnDelete();
            $table->foreignId('professor_id')
                ->constrained('professors')
                ->cascadeOnDelete();
            $table->string('institutional_id', 255)->nullable();
            $table->string('school', 255)->nullable();
            $table->string('career', 255)->nullable();
            $table->timestamps();

            $table->unique(
                ['institution_id', 'professor_id'],
                'inst_prof_profiles_tenant_prof_uq'
            );
            $table->index(
                ['institution_id', 'institutional_id'],
                'inst_prof_profiles_tenant_id_idx'
            );
            $table->index(
                ['institution_id', 'school'],
                'inst_prof_profiles_tenant_school_idx'
            );
            $table->index(
                ['institution_id', 'career'],
                'inst_prof_profiles_tenant_career_idx'
            );
        });

        // Preserve each existing institutional profile in the tenant where
        // that account already has a membership. The global professors row
        // remains as the stable owner/identity anchor for historic foreign keys.
        // The legacy professors table belongs to the original single-tenant
        // installation. Copy those values only into that original active tenant;
        // do not replicate them into any other institution memberships.
        $legacyInstitutionId = DB::table('institutions')
            ->where('status', 'active')
            ->orderBy('id')
            ->value('id');

        if ($legacyInstitutionId !== null) {
            DB::table('institution_professor_profiles')->insertUsing(
                [
                    'institution_id',
                    'professor_id',
                    'institutional_id',
                    'school',
                    'career',
                    'created_at',
                    'updated_at',
                ],
                DB::table('institution_memberships as memberships')
                    ->join('professors as professors', 'professors.user_id', '=', 'memberships.user_id')
                    ->where('memberships.institution_id', $legacyInstitutionId)
                    ->selectRaw(
                        'memberships.institution_id,
                        professors.id,
                        professors.institutional_id,
                        professors.school,
                        professors.career,
                        CURRENT_TIMESTAMP,
                        CURRENT_TIMESTAMP'
                    )
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('institution_professor_profiles');
    }
};
