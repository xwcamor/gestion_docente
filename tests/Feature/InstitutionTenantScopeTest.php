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
            $table->string('institutional_id', 255)->nullable();
            $table->string('school')->nullable();
            $table->string('career')->nullable();
            $table->timestamps();
            $table->unique(['institution_id', 'professor_id']);
            $table->index(['institution_id', 'institutional_id']);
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

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('professor_id')->nullable();
            $table->string('module', 80);
            $table->string('event', 80);
            $table->string('auditable_type')->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->string('description', 500);
            $table->text('before_data')->nullable();
            $table->text('after_data')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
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

    public function test_profile_update_changes_only_current_tenant_academic_details(): void
    {
        $first = Institution::query()->create([
            'code' => 'PROFILE_UPDATE_A',
            'slug' => 'profile-update-a',
            'name' => 'Profile Update A',
            'status' => 'active',
        ]);
        $second = Institution::query()->create([
            'code' => 'PROFILE_UPDATE_B',
            'slug' => 'profile-update-b',
            'name' => 'Profile Update B',
            'status' => 'active',
        ]);

        $user = User::query()->create([
            'name' => 'Nombre Global',
            'email' => 'perfil-compartido@example.test',
            'password' => 'password',
            'role' => 'profesor',
            'is_active' => true,
        ]);

        $professor = $user->professor()->create([
            'full_name' => 'Nombre Global',
        ]);

        foreach ([$first, $second] as $institution) {
            InstitutionMembership::query()->create([
                'institution_id' => $institution->id,
                'user_id' => $user->id,
                'role' => 'teacher',
                'status' => 'active',
            ]);
        }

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

        $this->patch('/perfil', [
            'name' => 'Nombre Actualizado',
            'email' => 'perfil-compartido@example.test',
            'institutional_id' => 'DOC-A-NEW',
            'school' => 'NUEVA ESCUELA A',
            'career' => 'NUEVA CARRERA A',
        ])->assertRedirect('/perfil');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Nombre Actualizado',
            'email' => 'perfil-compartido@example.test',
        ]);

        $this->assertDatabaseHas('professors', [
            'id' => $professor->id,
            'full_name' => 'Nombre Actualizado',
        ]);

        $this->assertDatabaseHas('institution_professor_profiles', [
            'institution_id' => $first->id,
            'professor_id' => $professor->id,
            'institutional_id' => 'DOC-A-NEW',
            'school' => 'NUEVA ESCUELA A',
            'career' => 'NUEVA CARRERA A',
        ]);

        $this->assertDatabaseHas('institution_professor_profiles', [
            'institution_id' => $second->id,
            'professor_id' => $professor->id,
            'institutional_id' => 'DOC-B',
            'school' => 'ESCUELA B',
            'career' => 'CARRERA B',
        ]);
    }

    public function test_institution_branding_is_saved_only_for_the_selected_tenant(): void
    {
        $first = Institution::query()->create([
            'code' => 'BRANDING_A',
            'slug' => 'branding-a',
            'name' => 'Branding A',
            'status' => 'active',
        ]);
        $second = Institution::query()->create([
            'code' => 'BRANDING_B',
            'slug' => 'branding-b',
            'name' => 'Branding B',
            'status' => 'active',
        ]);

        $user = User::query()->create([
            'name' => 'Administrador',
            'email' => 'branding-admin@example.test',
            'password' => 'password',
            'role' => 'profesor',
            'is_active' => true,
        ]);
        $user->professor()->create(['full_name' => $user->name]);

        foreach ([$first, $second] as $institution) {
            InstitutionMembership::query()->create([
                'institution_id' => $institution->id,
                'user_id' => $user->id,
                'role' => 'admin',
                'status' => 'active',
            ]);
        }

        $this->actingAs($user);
        $this->app['session.store']->put('current_institution_id', $first->id);

        $this->patch('/administracion/institucion/identidad-visual', [
            'brand_name' => 'Portal A',
            'brand_short_name' => 'PA',
            'brand_subtitle' => 'Gestión académica A',
            'brand_primary_color' => '#1A5276',
            'brand_primary_hover' => '#154360',
        ])->assertRedirect();

        $updatedFirst = Institution::query()->findOrFail($first->id);
        $this->assertSame('Portal A', $updatedFirst->settings['branding']['name']);
        $this->assertSame('PA', $updatedFirst->settings['branding']['short_name']);
        $this->assertSame('#1A5276', $updatedFirst->settings['branding']['primary_color']);

        $untouchedSecond = Institution::query()->findOrFail($second->id);
        $this->assertArrayNotHasKey('branding', $untouchedSecond->settings ?? []);
    }

    public function test_platform_admin_can_create_a_tenant_account_with_a_separate_profile(): void
    {
        $origin = Institution::query()->create([
            'code' => 'PLATFORM_ORIGIN',
            'slug' => 'platform-origin',
            'name' => 'Platform Origin',
            'status' => 'active',
        ]);
        $target = Institution::query()->create([
            'code' => 'PLATFORM_TARGET',
            'slug' => 'platform-target',
            'name' => 'Platform Target',
            'status' => 'active',
        ]);

        $platformAdmin = User::query()->create([
            'name' => 'Platform Admin',
            'email' => 'platform-admin@example.test',
            'password' => 'password',
            'role' => 'profesor',
            'is_active' => true,
            'is_platform_admin' => true,
        ]);

        // The platform administrator has a home tenant different from the target.
        InstitutionMembership::query()->create([
            'institution_id' => $origin->id,
            'user_id' => $platformAdmin->id,
            'role' => 'teacher',
            'status' => 'active',
        ]);

        $this->actingAs($platformAdmin);

        $this->post("/plataforma/instituciones/{$target->id}/cuentas", [
            'new_full_name' => 'Docente Nuevo',
            'new_email' => 'docente-nuevo@example.test',
            'new_role' => 'admin',
            'new_password' => 'PasswordSeguro123',
            'new_password_confirmation' => 'PasswordSeguro123',
            'new_institutional_id' => 'DOC-900',
            'new_school' => 'Escuela Destino',
            'new_career' => 'Carrera Destino',
        ])->assertRedirect();

        $createdUser = User::query()->where('email', 'docente-nuevo@example.test')->firstOrFail();
        $this->assertSame('Docente Nuevo', $createdUser->name);

        $membership = InstitutionMembership::query()
            ->where('user_id', $createdUser->id)
            ->firstOrFail();

        $this->assertSame((int) $target->id, (int) $membership->institution_id);
        $this->assertSame('admin', $membership->role);
        $this->assertSame('active', $membership->status);

        $profile = DB::table('institution_professor_profiles')
            ->where('institution_id', $target->id)
            ->where('professor_id', $createdUser->professor->id)
            ->first();

        $this->assertNotNull($profile);
        $this->assertSame('DOC-900', $profile->institutional_id);
        $this->assertSame('ESCUELA DESTINO', $profile->school);
        $this->assertSame('CARRERA DESTINO', $profile->career);

        $this->assertDatabaseMissing('institution_professor_profiles', [
            'institution_id' => $origin->id,
            'professor_id' => $createdUser->professor->id,
        ]);
    }

    public function test_platform_admin_can_link_an_existing_account_and_initialize_its_tenant_profile(): void
    {
        $origin = Institution::query()->create([
            'code' => 'LINK_ORIGIN',
            'slug' => 'link-origin',
            'name' => 'Link Origin',
            'status' => 'active',
        ]);
        $target = Institution::query()->create([
            'code' => 'LINK_TARGET',
            'slug' => 'link-target',
            'name' => 'Link Target',
            'status' => 'active',
        ]);

        $platformAdmin = User::query()->create([
            'name' => 'Platform Admin',
            'email' => 'platform-link@example.test',
            'password' => 'password',
            'role' => 'profesor',
            'is_active' => true,
            'is_platform_admin' => true,
        ]);
        InstitutionMembership::query()->create([
            'institution_id' => $origin->id,
            'user_id' => $platformAdmin->id,
            'role' => 'teacher',
            'status' => 'active',
        ]);

        $existingUser = User::query()->create([
            'name' => 'Docente Existente',
            'email' => 'existente@example.test',
            'password' => 'password',
            'role' => 'profesor',
            'is_active' => true,
        ]);
        $existingUser->professor()->create(['full_name' => $existingUser->name]);

        $this->actingAs($platformAdmin);

        $this->post("/plataforma/instituciones/{$target->id}/membresias", [
            'email' => $existingUser->email,
            'role' => 'teacher',
        ])->assertRedirect();

        $this->assertDatabaseHas('institution_memberships', [
            'institution_id' => $target->id,
            'user_id' => $existingUser->id,
            'role' => 'teacher',
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('institution_professor_profiles', [
            'institution_id' => $target->id,
            'professor_id' => $existingUser->professor->id,
            'institutional_id' => null,
            'school' => null,
            'career' => null,
        ]);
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
