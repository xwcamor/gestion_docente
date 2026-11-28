@extends('layouts.app')

@section('title', 'Administrar ' . $institution->name)

@section('content')
<div class="breadcrumbs">
    <a href="{{ route('platform.institutions.index') }}">Instituciones</a>
    <span aria-hidden="true">/</span>
    <span class="current">{{ $institution->name }}</span>
</div>

<div class="page-head">
    <div>
        <p class="eyebrow">Administración de plataforma · {{ $institution->code }}</p>
        <h1>{{ $institution->name }}</h1>
        <p class="subhead">Configura su identidad y controla las cuentas que pueden acceder a este espacio.</p>
    </div>
</div>

<section class="card">
    <div class="card-head">
        <div>
            <h2>Datos institucionales</h2>
            <p class="card-description">El código y el identificador permanecen estables para preservar las relaciones existentes.</p>
        </div>
        <span>{{ $institution->status === 'active' ? 'Activa' : 'Suspendida' }}</span>
    </div>

    <form method="POST" action="{{ route('platform.institutions.update', $institution) }}">
        @csrf
        @method('PATCH')
        <p><strong>Código:</strong> {{ $institution->code }} <span class="muted">·</span> <strong>Identificador:</strong> {{ $institution->slug }}</p>
        <div>
            <label for="institution_name">Nombre visible</label>
            <input class="field" id="institution_name" name="name" value="{{ old('name', $institution->name) }}" required maxlength="255">
            @error('name')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="legal_name">Razón social</label>
            <input class="field" id="legal_name" name="legal_name" value="{{ old('legal_name', $institution->legal_name) }}" maxlength="255">
            @error('legal_name')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="country_code">País (ISO)</label>
            <input class="field" id="country_code" name="country_code" value="{{ old('country_code', $institution->country_code) }}" maxlength="2" required>
            @error('country_code')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="timezone">Zona horaria</label>
            <select class="field" id="timezone" name="timezone" required>
                @foreach(['America/Lima' => 'Lima (Perú)', 'America/Bogota' => 'Bogotá (Colombia)', 'America/Santiago' => 'Santiago (Chile)', 'America/Mexico_City' => 'Ciudad de México', 'America/Guayaquil' => 'Guayaquil (Ecuador)', 'UTC' => 'UTC'] as $timezone => $label)
                    <option value="{{ $timezone }}" @selected(old('timezone', $institution->timezone) === $timezone)>{{ $label }}</option>
                @endforeach
            </select>
            @error('timezone')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="institution_status">Estado de acceso</label>
            <select class="field" id="institution_status" name="status" required>
                <option value="active" @selected(old('status', $institution->status) === 'active')>Activa</option>
                <option value="suspended" @selected(old('status', $institution->status) === 'suspended')>Suspendida</option>
            </select>
            @error('status')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <p class="help">Suspender no elimina datos. Los usuarios de una institución suspendida no podrán entrar a sus módulos.</p>
        <button class="btn" type="submit">Guardar institución</button>
    </form>
</section>

<section class="card">
    <div class="card-head">
        <div>
            <h2>Vincular una cuenta existente</h2>
            <p class="card-description">La cuenta debe estar activa y tener un perfil docente. No se altera su correo ni su información académica.</p>
        </div>
    </div>
    <form method="POST" action="{{ route('platform.institutions.memberships.store', $institution) }}">
        @csrf
        <div>
            <label for="member_email">Correo de la cuenta</label>
            <input class="field" type="email" id="member_email" name="email" value="{{ old('email') }}" placeholder="docente@institucion.edu" required>
            @error('email')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="member_role">Rol en esta institución</label>
            <select class="field" id="member_role" name="role" required>
                <option value="teacher" @selected(old('role', 'teacher') === 'teacher')>Docente</option>
                <option value="admin" @selected(old('role') === 'admin')>Administrador institucional</option>
            </select>
            @error('role')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="member_starts_on">Acceso desde (opcional)</label>
            <input class="field" type="date" id="member_starts_on" name="starts_on" value="{{ old('starts_on') }}">
            @error('starts_on')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="member_ends_on">Acceso hasta (opcional)</label>
            <input class="field" type="date" id="member_ends_on" name="ends_on" value="{{ old('ends_on') }}">
            @error('ends_on')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <button class="btn" type="submit" @disabled($institution->status !== 'active')>Vincular cuenta</button>
    </form>
</section>

<section class="card">
    <div class="card-head">
        <div>
            <h2>Crear cuenta nueva</h2>
            <p class="card-description">Registra un docente o el primer administrador directamente en esta institución.</p>
        </div>
    </div>
    <form method="POST" action="{{ route('platform.institutions.accounts.store', $institution) }}" data-loading-form="1">
        @csrf
        <div>
            <label for="new_full_name">Nombre completo</label>
            <input class="field" id="new_full_name" name="new_full_name" value="{{ old('new_full_name') }}" maxlength="255" required>
            @error('new_full_name')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="new_email">Correo de acceso</label>
            <input class="field" type="email" id="new_email" name="new_email" value="{{ old('new_email') }}" maxlength="255" required>
            @error('new_email')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="new_role">Rol en esta institución</label>
            <select class="field" id="new_role" name="new_role" required>
                <option value="teacher" @selected(old('new_role', 'teacher') === 'teacher')>Docente</option>
                <option value="admin" @selected(old('new_role') === 'admin')>Administrador institucional</option>
            </select>
            @error('new_role')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="new_institutional_id">ID institucional (opcional)</label>
            <input class="field" id="new_institutional_id" name="new_institutional_id" value="{{ old('new_institutional_id') }}" maxlength="255">
            @error('new_institutional_id')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="new_school">Escuela (opcional)</label>
            <input class="field" id="new_school" name="new_school" value="{{ old('new_school') }}" maxlength="255">
            @error('new_school')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="new_career">Carrera (opcional)</label>
            <input class="field" id="new_career" name="new_career" value="{{ old('new_career') }}" maxlength="255">
            @error('new_career')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="new_password">Contraseña inicial</label>
            <input class="field" type="password" id="new_password" name="new_password" minlength="10" autocomplete="new-password" required>
            @error('new_password')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="new_password_confirmation">Confirmar contraseña</label>
            <input class="field" type="password" id="new_password_confirmation" name="new_password_confirmation" minlength="10" autocomplete="new-password" required>
        </div>
        <p class="help">Entrega la contraseña inicial al usuario por un canal seguro. El sistema no envía invitaciones por correo en esta versión.</p>
        <button class="btn" type="submit" @disabled($institution->status !== 'active')>Crear cuenta en esta institución</button>
    </form>
</section>

<section class="card">
    <div class="card-head">
        <div>
            <h2>Cuentas vinculadas</h2>
            <p class="card-description">{{ $activeAdministrators }} administradores institucionales activos. Debe mantenerse al menos uno.</p>
        </div>
        <span>{{ $memberships->total() }} membresías</span>
    </div>

    <form method="GET" action="{{ route('platform.institutions.show', $institution) }}" class="filter-bar">
        <input class="field" type="search" name="q" value="{{ request('q') }}" placeholder="Buscar nombre o correo" aria-label="Buscar cuenta">
        <select class="field" name="status" aria-label="Estado de membresía">
            <option value="">Todos los accesos</option>
            <option value="active" @selected(request('status') === 'active')>Activos</option>
            <option value="suspended" @selected(request('status') === 'suspended')>Suspendidos</option>
        </select>
        <button class="btn btn-secondary" type="submit">Filtrar</button>
        @if(request()->hasAny(['q', 'status']))
            <a class="btn btn-ghost" href="{{ route('platform.institutions.show', $institution) }}">Limpiar</a>
        @endif
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Cuenta</th>
                    <th>Rol</th>
                    <th>Estado</th>
                    <th>Vigencia</th>
                    <th>Acción</th>
                </tr>
            </thead>
            <tbody>
                @forelse($memberships as $membership)
                    <tr>
                        <td>
                            <strong>{{ $membership->user?->name ?? 'Cuenta no disponible' }}</strong>
                            <div class="muted">{{ $membership->user?->email ?? '—' }}</div>
                        </td>
                        <td colspan="4">
                            <form method="POST" action="{{ route('platform.institutions.memberships.update', [$institution, $membership]) }}">
                                @csrf
                                @method('PATCH')
                                <div>
                                    <label for="role_{{ $membership->id }}">Rol</label>
                                    <select class="field" id="role_{{ $membership->id }}" name="role">
                                        <option value="teacher" @selected(in_array($membership->role, ['teacher', 'profesor'], true))>Docente</option>
                                        <option value="admin" @selected(in_array($membership->role, ['admin', 'owner'], true))>Administrador institucional</option>
                                    </select>
                                </div>
                                <div>
                                    <label for="status_{{ $membership->id }}">Acceso</label>
                                    <select class="field" id="status_{{ $membership->id }}" name="status">
                                        <option value="active" @selected($membership->status === 'active')>Activo</option>
                                        <option value="suspended" @selected($membership->status !== 'active')>Suspendido</option>
                                    </select>
                                </div>
                                <div>
                                    <label for="starts_{{ $membership->id }}">Desde</label>
                                    <input class="field" type="date" id="starts_{{ $membership->id }}" name="starts_on" value="{{ $membership->starts_on?->format('Y-m-d') }}">
                                </div>
                                <div>
                                    <label for="ends_{{ $membership->id }}">Hasta</label>
                                    <input class="field" type="date" id="ends_{{ $membership->id }}" name="ends_on" value="{{ $membership->ends_on?->format('Y-m-d') }}">
                                </div>
                                <button class="btn btn-secondary btn-sm" type="submit">Guardar acceso</button>
                                @error('role')<p class="field-error">{{ $message }}</p>@enderror
                                @error('status')<p class="field-error">{{ $message }}</p>@enderror
                                @error('starts_on')<p class="field-error">{{ $message }}</p>@enderror
                                @error('ends_on')<p class="field-error">{{ $message }}</p>@enderror
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty">Todavía no hay cuentas vinculadas a esta institución.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>{{ $memberships->links() }}</div>
</section>
@endsection
