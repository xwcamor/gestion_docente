<?php

namespace Tests\Feature;

use App\Models\Cycle;
use App\Models\Institution;
use App\Models\InstitutionMembership;
use App\Models\Professor;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class InstitutionTenantScopeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('institutions', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->unique();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('legal_name')->nullable();
            $table->string('country_code', 2)->default('PE');
            $table->string('timezone')->default('America/Lima');
            $table->string('status')->default('active');
            $table->json('settings')->nullable();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('profesor');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_platform_admin')->default(false);
            $table->timestamps();
        });

        Schema::create('professors', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->string('institutional_id')->nullable();
            $table->string('full_name');
            $table->string('school')->nullable();
            $table->string('career')->nullable();
            $table->timestamps();
        });

        Schema::create('institution_professor_profiles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('professor_id');
            $table->string('institutional_id', 80)->nullable();
            $table->string('school')->nullable();
            $table->string('career')->nullable();
            $table->timestamps();
            $table->unique(['institution_id', 'professor_id']);
            $table->unique(['institution_id', 'institutional_id']);
        });

        Schema::create('institution_memberships', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('user_id');
            $table->string('role');
            $table->string('status');
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->timestamps();
            $table->unique(['institution_id', 'user_id']);
        });

        Schema::create('cycles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('professor_id')->nullable();
            $table->string('slug')->nullable();
            $table->string('academic_year')->nullable();
            $table->string('cycle_code')->nullable();
            $table->string('career')->nullable();
            $table->string('semester')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });

        $this->withoutVite();
    }

    public function test_cycle_queries_only_return_the_selected_institution_records(): void
    {
        $first = Institution::query()->create([
            'code' => 'TENANT_A',
            'slug' => 'tenant-a',
            'name' => 'Tenant A',
            'status' => 'active',
        ]);
        $second = Institution::query()->create([
            'code' => 'TENANT_B',
            'slug' => 'tenant-b',
            'name' => 'Tenant B',
            'status' => 'active',
        ]);

        $user = User::query()->create([
            'name' => 'Docente de prueba',
            'email' => 'docente@example.test',
            'password' => 'password',
            'role' => 'profesor',
            'is_active' => true,
        ]);

        foreach ([$first, $second] as $institution) {
            InstitutionMembership::query()->create([
                'institution_id' => $institution->id,
                'user_id' => $user->id,
                'role' => 'teacher',
                'status' => 'active',
            ]);
        }

        $firstCycleId = DB::table('cycles')->insertGetId([
            'institution_id' => $first->id,
            'academic_year' => '2026',
            'cycle_code' => '202610',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $secondCycleId = DB::table('cycles')->insertGetId([
            'institution_id' => $second->id,
            'academic_year' => '2026',
            'cycle_code' => '202620',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user);
        $this->app['session.store']->put('current_institution_id', $second->id);

        $visibleIds = Cycle::query()->orderBy('id')->pluck('id')->all();

        $this->assertSame([$secondCycleId], $visibleIds);
        $this->assertNotContains($firstCycleId, $visibleIds);

        $forgedCycle = Cycle::query()->create([
            'institution_id' => $first->id,
            'academic_year' => '2026',
            'cycle_code' => '202630',
        ]);

        $this->assertSame(
            (int) $second->id,
            (int) $forgedCycle->institution_id,
            'El tenant de creación debe provenir de la membresía activa, no del formulario.'
        );
    }

    public function test_one_professor_can_have_different_institutional_details_per_tenant(): void
    {
        $first = Institution::query()->create([
            'code' => 'TENANT_PROFILE_A',
            'slug' => 'tenant-profile-a',
            'name' => 'Tenant Profile A',
            'status' => 'active',
        ]);
        $second = Institution::query()->create([
            'code' => 'TENANT_PROFILE_B',
            'slug' => 'tenant-profile-b',
            'name' => 'Tenant Profile B',
            'status' => 'active',
        ]);

        $user = User::query()->create([
            'name' => 'Docente compartido',
            'email' => 'compartido@example.test',
            'password' => 'password',
            'role' => 'profesor',
            'is_active' => true,
        ]);

        foreach ([$first, $second] as $institution) {
            InstitutionMembership::query()->create([
                'institution_id' => $institution->id,
                'user_id' => $user->id,
                'role' => 'teacher',
                'status' => 'active',
            ]);
        }

        $professor = Professor::query()->create([
            'user_id' => $user->id,
            'full_name' => $user->name,
            'institutional_id' => 'LEGACY-ID',
            'school' => 'LEGACY SCHOOL',
            'career' => 'LEGACY CAREER',
        ]);

        DB::table('institution_professor_profiles')->insert([
            [
                'institution_id' => $first->id,
                'professor_id' => $professor->id,
                'institutional_id' => 'DOC-A',
                'school' => 'ESCUELA A',
                'career' => 'CARRERA A',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'institution_id' => $second->id,
                'professor_id' => $professor->id,
                'institutional_id' => 'DOC-B',
                'school' => 'ESCUELA B',
                'career' => 'CARRERA B',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->actingAs($user);
        $this->app['session.store']->put('current_institution_id', $first->id);

        $firstTenantProfessor = Professor::query()->findOrFail($professor->id);

        $this->assertSame('DOC-A', $firstTenantProfessor->institutional_id);
        $this->assertSame('ESCUELA A', $firstTenantProfessor->school);
        $this->assertSame('CARRERA A', $firstTenantProfessor->career);

        $this->app->forgetScopedInstances();
        $this->app['session.store']->put('current_institution_id', $second->id);

        $secondTenantProfessor = Professor::query()->findOrFail($professor->id);

        $this->assertSame('DOC-B', $secondTenantProfessor->institutional_id);
        $this->assertSame('ESCUELA B', $secondTenantProfessor->school);
        $this->assertSame('CARRERA B', $secondTenantProfessor->career);
    }

    public function test_user_with_multiple_memberships_must_select_one_before_querying_tenant_data(): void
    {
        $first = Institution::query()->create([
            'code' => 'TENANT_A',
            'slug' => 'tenant-a',
            'name' => 'Tenant A',
            'status' => 'active',
        ]);
        $second = Institution::query()->create([
            'code' => 'TENANT_B',
            'slug' => 'tenant-b',
            'name' => 'Tenant B',
            'status' => 'active',
        ]);

        $user = User::query()->create([
            'name' => 'Docente sin contexto',
            'email' => 'sin-contexto@example.test',
            'password' => 'password',
            'role' => 'profesor',
            'is_active' => true,
        ]);

        foreach ([$first, $second] as $institution) {
            InstitutionMembership::query()->create([
                'institution_id' => $institution->id,
                'user_id' => $user->id,
                'role' => 'teacher',
                'status' => 'active',
            ]);
        }

        $this->actingAs($user);

        $this->expectException(HttpException::class);
        Cycle::query()->count();
    }
}
