@extends('layouts.app')

@section('title', 'Administrar instituciones')

@section('content')
<div class="page-head">
    <div>
        <p class="eyebrow">Administración de plataforma</p>
        <h1>Instituciones</h1>
        <p class="subhead">Registra instituciones y controla su acceso sin mezclar sus datos académicos.</p>
    </div>
</div>

<section class="card">
    <div class="card-head">
        <div>
            <h2>Instituciones registradas</h2>
            <p class="card-description">Cada institución mantiene sus propios ciclos, grupos, docentes y configuración.</p>
        </div>
        <span>{{ $institutions->total() }} instituciones</span>
    </div>

    <form method="GET" action="{{ route('platform.institutions.index') }}" class="filter-bar">
        <input class="field" type="search" name="q" value="{{ request('q') }}" placeholder="Buscar por nombre, código o razón social" aria-label="Buscar institución">
        <select class="field" name="status" aria-label="Estado">
            <option value="">Todos los estados</option>
            <option value="active" @selected(request('status') === 'active')>Activas</option>
            <option value="suspended" @selected(request('status') === 'suspended')>Suspendidas</option>
        </select>
        <button class="btn btn-secondary" type="submit">Filtrar</button>
        @if(request()->hasAny(['q', 'status']))
            <a class="btn btn-ghost" href="{{ route('platform.institutions.index') }}">Limpiar</a>
        @endif
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Institución</th>
                    <th>Código</th>
                    <th>Miembros activos</th>
                    <th>Estado</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($institutions as $institution)
                    <tr>
                        <td>
                            <strong>{{ $institution->name }}</strong>
                            <div class="muted">{{ $institution->legal_name ?: $institution->slug }}</div>
                        </td>
                        <td>{{ $institution->code }}</td>
                        <td>{{ $institution->active_memberships_count }} <span class="muted">/ {{ $institution->memberships_count }}</span></td>
                        <td>{{ $institution->status === 'active' ? 'Activa' : 'Suspendida' }}</td>
                        <td>
                            <a class="btn btn-secondary btn-sm" href="{{ route('platform.institutions.show', $institution) }}">Administrar</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty">No hay instituciones que coincidan con la búsqueda.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>{{ $institutions->links() }}</div>
</section>

<section class="card">
    <div class="card-head">
        <div>
            <h2>Registrar una institución</h2>
            <p class="card-description">Crea el espacio institucional. Después podrás vincular las cuentas que trabajarán en él.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('platform.institutions.store') }}">
        @csrf
        <div>
            <label for="code">Código interno</label>
            <input class="field" id="code" name="code" value="{{ old('code') }}" maxlength="40" placeholder="EJ. SENATI" required>
            @error('code')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="slug">Identificador web</label>
            <input class="field" id="slug" name="slug" value="{{ old('slug') }}" maxlength="120" placeholder="ej. senati" required>
            @error('slug')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="name">Nombre visible</label>
            <input class="field" id="name" name="name" value="{{ old('name') }}" maxlength="255" required>
            @error('name')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="legal_name">Razón social (opcional)</label>
            <input class="field" id="legal_name" name="legal_name" value="{{ old('legal_name') }}" maxlength="255">
            @error('legal_name')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="country_code">País (ISO)</label>
            <input class="field" id="country_code" name="country_code" value="{{ old('country_code', 'PE') }}" maxlength="2" required>
            @error('country_code')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="timezone">Zona horaria</label>
            <select class="field" id="timezone" name="timezone" required>
                @foreach(['America/Lima' => 'Lima (Perú)', 'America/Bogota' => 'Bogotá (Colombia)', 'America/Santiago' => 'Santiago (Chile)', 'America/Mexico_City' => 'Ciudad de México', 'America/Guayaquil' => 'Guayaquil (Ecuador)', 'UTC' => 'UTC'] as $timezone => $label)
                    <option value="{{ $timezone }}" @selected(old('timezone', 'America/Lima') === $timezone)>{{ $label }}</option>
                @endforeach
            </select>
            @error('timezone')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <p class="help">El código y el identificador web quedan estables al crear la institución para conservar sus relaciones.</p>
        <button class="btn" type="submit">Crear institución</button>
    </form>
</section>
@endsection
