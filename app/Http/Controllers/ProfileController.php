<?php

namespace App\Http\Controllers;

use App\Models\InstitutionProfessorProfile;
use App\Support\CurrentInstitution;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    public function edit()
    {
        $user = auth()->user()->load('professor.institutionProfile');
        $institution = app(CurrentInstitution::class)->get();

        return view('profile.edit', compact('user', 'institution'));
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $professor = $user->professor;

        abort_unless($professor, 403, 'La cuenta no tiene un perfil docente asociado.');

        $institution = app(CurrentInstitution::class)->get();
        $institutionId = (int) $institution->getKey();
        $institutionProfile = $professor->institutionProfile;

        $request->merge([
            'name' => trim((string) $request->input('name')),
            'email' => mb_strtolower(trim((string) $request->input('email'))),
            'institutional_id' => filled($request->input('institutional_id'))
                ? trim((string) $request->input('institutional_id'))
                : null,
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'institutional_id' => [
                'nullable',
                'string',
                'max:80',
                Rule::unique('institution_professor_profiles', 'institutional_id')
                    ->where(fn ($query) => $query->where('institution_id', $institutionId))
                    ->ignore($institutionProfile?->id),
            ],
            'school' => ['nullable', 'string', 'max:255'],
            'career' => ['nullable', 'string', 'max:255'],
            'current_password' => ['nullable', 'required_with:password', 'current_password'],
            'password' => ['nullable', 'string', 'min:10', 'confirmed'],
        ], [
            'current_password.current_password' => 'La contraseña actual no coincide.',
            'institutional_id.unique' => 'Ese ID ya está asignado a otra persona de esta institución.',
        ]);

        DB::transaction(function () use ($user, $professor, $institutionId, $data): void {
            $user->name = $data['name'];
            $user->email = $data['email'];

            if (!empty($data['password'])) {
                $user->password = Hash::make($data['password']);
            }

            $user->save();

            // The account name is global identity. Institutional identifiers,
            // school and career belong exclusively to the selected tenant.
            $professor->update(['full_name' => $data['name']]);

            $professor->institutionProfile()->updateOrCreate([], [
                'institution_id' => $institutionId,
                'institutional_id' => $data['institutional_id'] ?? null,
                'school' => $data['school'] ?? null,
                'career' => $data['career'] ?? null,
            ]);
        });

        return redirect()
            ->route('profile.edit')
            ->with('success', 'Tu perfil personal y tu ficha docente de '.$institution->name.' se actualizaron correctamente.');
    }
}
