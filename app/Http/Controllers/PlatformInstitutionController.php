<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Models\InstitutionMembership;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PlatformInstitutionController extends Controller
{
    public function index(Request $request)
    {
        $query = Institution::query()
            ->withCount('memberships')
            ->withCount([
                'memberships as active_memberships_count' => fn ($membership) => $membership->where('status', 'active'),
            ]);

        if ($request->filled('q')) {
            $term = trim($request->string('q')->toString());
            $query->where(fn ($builder) => $builder
                ->where('name', 'like', "%{$term}%")
                ->orWhere('code', 'like', "%{$term}%")
                ->orWhere('slug', 'like', "%{$term}%")
                ->orWhere('legal_name', 'like', "%{$term}%"));
        }

        if (in_array($request->input('status'), ['active', 'suspended'], true)) {
            $query->where('status', $request->input('status'));
        }

        $institutions = $query
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('platform.institutions.index', compact('institutions'));
    }

    public function store(Request $request)
    {
        $request->merge([
            'code' => mb_strtoupper(trim((string) $request->input('code'))),
            'slug' => mb_strtolower(trim((string) $request->input('slug'))),
            'country_code' => mb_strtoupper(trim((string) $request->input('country_code', 'PE'))),
        ]);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('institutions', 'code')],
            'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9-]+$/', Rule::unique('institutions', 'slug')],
            'name' => ['required', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'country_code' => ['required', 'string', 'size:2'],
            'timezone' => ['required', 'timezone'],
        ], [
            'code.regex' => 'Usa solo letras, números, guion o guion bajo en el código.',
            'slug.regex' => 'El identificador web solo puede contener minúsculas, números y guiones.',
        ]);

        $institution = Institution::create([
            ...$data,
            'status' => 'active',
            'settings' => [],
        ]);

        return redirect()
            ->route('platform.institutions.show', $institution)
            ->with('success', 'La institución fue creada. Ahora puedes vincular sus cuentas administradoras y docentes.');
    }

    public function show(Request $request, Institution $institution)
    {
        $query = $institution->memberships()->with('user.professor');

        if ($request->filled('q')) {
            $term = trim($request->string('q')->toString());
            $query->whereHas('user', fn ($user) => $user
                ->where('name', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%"));
        }

        if (in_array($request->input('status'), ['active', 'suspended'], true)) {
            $query->where('status', $request->input('status'));
        }

        $memberships = $query
            ->orderByRaw("CASE WHEN role IN ('owner', 'admin') THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        $activeAdministrators = $institution->memberships()
            ->whereIn('role', ['owner', 'admin'])
            ->where('status', 'active')
            ->where(fn ($membership) => $membership->whereNull('starts_on')->orWhereDate('starts_on', '<=', today()))
            ->where(fn ($membership) => $membership->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()))
            ->whereHas('user', fn ($user) => $user->where('is_active', true))
            ->count();

        return view('platform.institutions.show', compact(
            'institution',
            'memberships',
            'activeAdministrators'
        ));
    }

    public function update(Request $request, Institution $institution)
    {
        $request->merge([
            'country_code' => mb_strtoupper(trim((string) $request->input('country_code'))),
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'country_code' => ['required', 'string', 'size:2'],
            'timezone' => ['required', 'timezone'],
            'status' => ['required', Rule::in(['active', 'suspended'])],
        ]);

        if ($institution->status === 'active' && $data['status'] === 'suspended') {
            $otherActiveInstitutions = Institution::query()
                ->where('status', 'active')
                ->where('id', '<>', $institution->getKey())
                ->count();

            if ($otherActiveInstitutions === 0) {
                throw ValidationException::withMessages([
                    'status' => 'No puedes suspender la última institución activa de la plataforma.',
                ]);
            }
        }

        $institution->update($data);

        return back()->with(
            'success',
            $data['status'] === 'active'
                ? 'Los datos de la institución fueron guardados.'
                : 'La institución fue suspendida. Sus registros se conservaron.'
        );
    }

    public function storeMembership(Request $request, Institution $institution)
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            'email' => ['required', 'email', 'max:255', Rule::exists('users', 'email')],
            'role' => ['required', Rule::in(['admin', 'teacher'])],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
        ]);

        if ($institution->status !== 'active') {
            throw ValidationException::withMessages([
                'email' => 'Reactiva la institución antes de asignarle nuevas cuentas.',
            ]);
        }

        $user = User::query()
            ->with('professor')
            ->whereRaw('LOWER(email) = ?', [$data['email']])
            ->first();

        if (!$user || !$user->is_active) {
            throw ValidationException::withMessages([
                'email' => 'No se encontró una cuenta activa con ese correo.',
            ]);
        }

        if (!$user->professor) {
            throw ValidationException::withMessages([
                'email' => 'La cuenta todavía no tiene perfil docente. Crea primero su perfil desde Gestión de cuentas.',
            ]);
        }

        DB::transaction(function () use ($institution, $user, $data): void {
            $membership = InstitutionMembership::query()->firstOrNew([
                'institution_id' => $institution->id,
                'user_id' => $user->id,
            ]);

            $membership->fill([
                'role' => $data['role'],
                'status' => 'active',
                'starts_on' => $data['starts_on'] ?? null,
                'ends_on' => $data['ends_on'] ?? null,
            ]);
            $membership->save();

            // The platform admin may be operating from a different tenant.
            // Use the target institution explicitly; do not resolve the
            // platform admin's currently selected institution here.
            DB::table('institution_professor_profiles')->insertOrIgnore([
                'institution_id' => $institution->id,
                'professor_id' => $user->professor->id,
                'institutional_id' => null,
                'school' => null,
                'career' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return back()->with('success', "La cuenta {$user->email} quedó vinculada a {$institution->name}.");
    }

    public function storeAccount(Request $request, Institution $institution)
    {
        $request->merge([
            'new_full_name' => trim((string) $request->input('new_full_name')),
            'new_email' => mb_strtolower(trim((string) $request->input('new_email'))),
            'new_institutional_id' => filled($request->input('new_institutional_id'))
                ? mb_strtoupper(trim((string) $request->input('new_institutional_id')))
                : null,
        ]);

        if ($institution->status !== 'active') {
            throw ValidationException::withMessages([
                'new_email' => 'Reactiva la institución antes de crear nuevas cuentas.',
            ]);
        }

        $data = $request->validate([
            'new_full_name' => ['required', 'string', 'max:255'],
            'new_email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'new_role' => ['required', Rule::in(['admin', 'teacher'])],
            'new_password' => ['required', 'string', 'min:10', 'confirmed'],
            'new_institutional_id' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('institution_professor_profiles', 'institutional_id')
                    ->where(fn ($query) => $query->where('institution_id', $institution->id)),
            ],
            'new_school' => ['nullable', 'string', 'max:255'],
            'new_career' => ['nullable', 'string', 'max:255'],
        ], [
            'new_email.unique' => 'Ese correo ya tiene una cuenta. Usa la opción para vincular una cuenta existente.',
            'new_password.min' => 'La contraseña inicial debe tener al menos 10 caracteres.',
            'new_password.confirmed' => 'Las contraseñas no coinciden.',
            'new_institutional_id.unique' => 'Ese ID ya está asignado a otra persona de esta institución.',
        ]);

        $user = DB::transaction(function () use ($data, $institution): User {
            $user = User::create([
                'name' => $data['new_full_name'],
                'email' => $data['new_email'],
                'password' => Hash::make($data['new_password']),
                'role' => 'profesor',
                'is_active' => true,
            ]);

            $professor = $user->professor()->create([
                'full_name' => $data['new_full_name'],
            ]);

            $user->institutionMemberships()->create([
                'institution_id' => $institution->id,
                'role' => $data['new_role'],
                'status' => 'active',
            ]);

            // The platform administrator may be working in another tenant.
            // Persist the target tenant explicitly instead of using its context.
            DB::table('institution_professor_profiles')->insert([
                'institution_id' => $institution->id,
                'professor_id' => $professor->id,
                'institutional_id' => $data['new_institutional_id'] ?? null,
                'school' => filled($data['new_school'] ?? null) ? mb_strtoupper(trim($data['new_school'])) : null,
                'career' => filled($data['new_career'] ?? null) ? mb_strtoupper(trim($data['new_career'])) : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $user;
        });

        return back()->with(
            'success',
            "Se creó la cuenta {$user->email} y se asignó como ".($data['new_role'] === 'admin' ? 'administrador' : 'docente')." de {$institution->name}."
        );
    }

    public function updateMembership(Request $request, Institution $institution, InstitutionMembership $membership)
    {
        abort_unless((int) $membership->institution_id === (int) $institution->id, 404);

        $data = $request->validate([
            'role' => ['required', Rule::in(['admin', 'teacher'])],
            'status' => ['required', Rule::in(['active', 'suspended'])],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
        ]);

        $today = today()->toDateString();
        $memberUser = $membership->user;

        if ($data['status'] === 'active' && !$memberUser?->is_active) {
            throw ValidationException::withMessages([
                'status' => 'La cuenta global está desactivada. Reactívala antes de habilitar esta membresía.',
            ]);
        }

        $startsOn = $membership->starts_on?->toDateString();
        $endsOn = $membership->ends_on?->toDateString();

        $wasActiveAdministrator = in_array($membership->role, ['owner', 'admin'], true)
            && $membership->status === 'active'
            && (bool) $memberUser?->is_active
            && (!$startsOn || $startsOn <= $today)
            && (!$endsOn || $endsOn >= $today);

        $willRemainAdministrator = $data['role'] === 'admin'
            && $data['status'] === 'active'
            && (empty($data['starts_on']) || $data['starts_on'] <= $today)
            && (empty($data['ends_on']) || $data['ends_on'] >= $today);

        if ($wasActiveAdministrator && !$willRemainAdministrator) {
            $otherActiveAdministratorExists = $institution->memberships()
                ->where('id', '<>', $membership->getKey())
                ->whereIn('role', ['owner', 'admin'])
                ->where('status', 'active')
                ->where(fn ($query) => $query->whereNull('starts_on')->orWhereDate('starts_on', '<=', today()))
                ->where(fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()))
                ->whereHas('user', fn ($user) => $user->where('is_active', true))
                ->exists();

            if (!$otherActiveAdministratorExists) {
                throw ValidationException::withMessages([
                    'role' => 'No puedes retirar o suspender al último administrador activo de esta institución.',
                ]);
            }
        }

        if ($data['status'] === 'active' && $institution->status !== 'active') {
            throw ValidationException::withMessages([
                'status' => 'Reactiva la institución antes de habilitar a sus miembros.',
            ]);
        }

        $membership->update($data);

        return back()->with('success', 'La membresía fue actualizada. La cuenta global y sus datos académicos no se modificaron.');
    }
}
