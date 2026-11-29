@extends('layouts.app')
@section('title', 'Revisar carga laboral')
@section('content')
<div class="breadcrumbs"><a href="{{ route('cycles.index') }}">Cargas laborales</a><span>›</span><a href="{{ route('distribution.create') }}">Importar</a><span>›</span><span class="current">Revisar</span></div>
<div class="page-head">
    <div>
        <p class="eyebrow">Paso 1 · Revisar antes de guardar</p>
        <h1>Revisar carga laboral</h1>
        <p class="subhead">Revisa la información leída de tus archivos. Todavía no se ha guardado ningún dato.</p>
        <p class="load-preview-summary"><strong>{{ $data['academic_year'] }} · Ciclo {{ $data['cycle_code'] }}</strong><span>{{ $data['course_count'] }} cursos · {{ $data['modality_count'] }} modalidades · {{ $data['schedule_count'] }} bloques horarios · {{ \Carbon\Carbon::parse($data['start_date'])->format('d/m/Y') }} – {{ \Carbon\Carbon::parse($data['end_date'])->format('d/m/Y') }}</span></p>
    </div>
    <a class="btn btn-secondary" href="{{ route('distribution.create') }}"><x-icon name="file-text" /> Cambiar archivo</a>
</div>
@if(count($data['errors']))<div class="alert alert-error"><strong>Filas con errores:</strong><ul>@foreach($data['errors'] as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@if(count($data['warnings']))<div class="alert alert-warning"><strong>Datos que requieren revisión:</strong><ul>@foreach($data['warnings'] as $warning)<li>{{ $warning }}</li>@endforeach</ul></div>@endif
@if(!empty($data['curriculum_imports']))
<section class="card">
    <div class="card-head">
        <div>
            <h2>Mallas curriculares analizadas</h2>
            <p class="card-description">{{ count($data['curriculum_imports']) }} PDF recibidos. Las asociaciones únicas se importarán al confirmar el periodo.</p>
        </div>
        <span class="badge badge-blue">Análisis automático</span>
    </div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Archivo</th><th>Curso asociado</th><th>Estado</th></tr></thead>
            <tbody>
                @foreach($data['curriculum_imports'] as $curriculumFile)
                    <tr>
                        <td><strong>{{ $curriculumFile['filename'] }}</strong></td>
                        <td>
                            @if(!empty($curriculumFile['matched_course_code']))
                                {{ $curriculumFile['matched_course_name'] ?? '' }}
                                <div class="help">{{ $curriculumFile['matched_course_code'] }}</div>
                            @elseif(!empty($curriculumFile['match_candidates']))
                                {{ collect($curriculumFile['match_candidates'])->pluck('course_name')->unique()->implode(' · ') }}
                            @else
                                <span class="muted">Sin asociación segura</span>
                            @endif
                        </td>
                        <td>
                            @if(($curriculumFile['status'] ?? '') === 'matched')
                                <span class="badge badge-green">Lista para importar</span>
                            @elseif(($curriculumFile['status'] ?? '') === 'ambiguous')
                                <span class="badge badge-orange">Coincidencia ambigua</span>
                            @elseif(($curriculumFile['status'] ?? '') === 'needs_configuration')
                                <span class="badge badge-orange">Falta configurar IA</span>
                            @elseif(($curriculumFile['status'] ?? '') === 'duplicate')
                                <span class="badge">Archivo repetido</span>
                            @else
                                <span class="badge badge-orange">No importada</span>
                            @endif
                            @if(!empty($curriculumFile['message']))
                                <div class="help">{{ $curriculumFile['message'] }}</div>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="help">Las mallas ambiguas, duplicadas o no asociadas no se vinculan por intuición; no reemplazarán una malla existente. Puedes corregir el nombre del archivo o cargar la malla desde el curso correspondiente más adelante.</p>
</section>
@endif

@if(!empty($data['blackboard_calendar']))
<section class="card">
    <div class="card-head">
        <div>
            <h2>Eventos de Blackboard detectados</h2>
            <p class="card-description">{{ $data['blackboard_filename'] ?? 'Calendario ICS' }} · {{ count($data['blackboard_calendar']) }} eventos dentro del periodo.</p>
        </div>
        <span class="badge badge-blue">Contraste de calendario</span>
    </div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Fecha</th><th>Hora</th><th>Evento</th><th>Asociación detectada</th><th>Tipo</th></tr></thead>
            <tbody>
                @foreach(array_slice($data['blackboard_calendar'], 0, 60) as $event)
                    <tr>
                        <td>{{ \Carbon\Carbon::parse($event['date'])->format('d/m/Y') }}</td>
                        <td>{{ $event['all_day'] ? 'Todo el día' : ($event['start_time'].'–'.$event['end_time']) }}</td>
                        <td><strong>{{ $event['summary'] }}</strong>@if($event['location'])<div class="help">{{ $event['location'] }}</div>@endif</td>
                        <td>
                            @if($event['match_status'] === 'matched')
                                {{ $event['matched_group'] }} · {{ $event['matched_course'] }} · {{ $event['matched_modality'] }}
                                <div class="help">Coincidencia por {{ $event['match_reason'] }}</div>
                            @elseif($event['match_status'] === 'ambiguous')
                                <span class="badge badge-orange">Coincidencia ambigua</span>
                                <div class="help">{{ count($event['match_candidates'] ?? []) }} opciones posibles</div>
                            @else
                                <span class="muted">Sin coincidencia segura</span>
                            @endif
                        </td>
                        <td>
                            @if($event['is_async'])
                                <span class="badge badge-orange">ASINCRÓNICO</span>
                            @else
                                <span class="badge badge-green">Evento</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if(count($data['blackboard_calendar']) > 60)
        <p class="help">Se muestran los primeros 60 eventos. El análisis encontró {{ count($data['blackboard_calendar']) }} en total.</p>
    @endif
    <p class="help">Cuando adjuntas el ICS, las fechas efectivas se generan desde sus ocurrencias. Solo se crean sesiones para eventos asociados de forma única al mismo grupo, curso, modalidad y tramo síncrono. Si no hay coincidencia exacta, el calendario anterior se conserva y se muestra una advertencia. Los eventos asincrónicos nunca generan sesiones.</p>
</section>
@endif

<section class="card">
    <div class="card-head"><div><h2>Cursos, modalidades y horarios</h2><p class="card-description">Los cursos se leen desde Cursos y los bloques desde Horarios. Cada modalidad conserva su NRC y calendario independiente.</p></div></div>
    @php($weekdayLabels = [1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb', 7 => 'Dom'])
    <div class="table-wrap"><table><thead><tr><th>Grupo</th><th>Curso</th><th>Código</th><th>Modalidad</th><th>NRC</th><th>Bloque</th><th>Desde</th><th>Hasta</th><th>Horario semanal</th></tr></thead><tbody>
    @foreach($data['rows'] as $row)
        @foreach($row['modalities'] as $modality)
        <tr>
            <td>{{ $row['group_name'] ?? ($data['group_names'][0] ?? 'Grupo principal') }}</td>
            <td><strong>{{ $row['name'] }}</strong><div class="help">Fila {{ $row['source_row'] }}</div></td>
            <td class="mono">{{ $row['code'] }}</td>
            <td><span class="badge {{ $modality['type'] === 'TEC' ? 'badge-blue' : 'badge-green' }}">{{ $modality['type'] }}</span></td>
            <td>{{ $modality['nrc'] ?: 'Pendiente' }}</td>
            <td>{{ $modality['block_code'] ?: '—' }}</td>
            <td>{{ $modality['start_date'] ? \Carbon\Carbon::parse($modality['start_date'])->format('d/m/Y') : 'Pendiente' }}</td>
            <td>{{ $modality['end_date'] ? \Carbon\Carbon::parse($modality['end_date'])->format('d/m/Y') : 'Pendiente' }}</td>
            <td>
                @forelse(($modality['schedules'] ?? []) as $schedule)
                    <div class="preview-schedule-line">
                        <strong>{{ $weekdayLabels[$schedule['day_of_week']] ?? '—' }}</strong>
                        {{ $schedule['start_time'] }}–{{ $schedule['end_time'] }}
                        <span>@if(($schedule['block_type'] ?? 'CLASS') === 'ASYNC')
                            <span class="async-label">ASINCRÓNICA · NO GENERA CLASE</span>
                        @else
                            <span>{{ $schedule['instruction_type'] === 'LAB' ? 'TALL' : 'TEC' }}</span>
                        @endif</span>
                        @if(($schedule['repeat_interval_weeks'] ?? 1) > 1)<small>Cada {{ $schedule['repeat_interval_weeks'] }} semanas</small>@endif
                        @if($schedule['classroom'])<small>{{ $schedule['classroom'] }}</small>@endif
                    </div>
                @empty
                    <span class="muted">Sin horario</span>
                @endforelse
            </td>
        </tr>
        @endforeach
    @endforeach
    </tbody></table></div>
</section>
<section class="card">
    <h2>Confirmar importación</h2>
    <p class="card-description">El sistema creará o actualizará el ciclo y agrupará estos cursos en un grupo. Si vuelves a importar el mismo archivo al mismo grupo, no duplicará cursos ni modalidades.</p>
    <form method="POST" action="{{ route('distribution.confirm') }}">
        @csrf
        @if(!empty($data['group_names']))
            <div class="alert alert-info">Grupos detectados automáticamente: <strong>{{ implode(' · ', $data['group_names']) }}</strong>. Cada curso se guardará en el grupo identificado en la distribución.</div>
            <input type="hidden" name="group_name" value="{{ $data['group_names'][0] }}">
        @else
            <input type="hidden" name="group_name" value="Grupo principal">
            <div class="alert alert-info">No se encontró un nombre de grupo en el archivo. Se utilizará "Grupo principal" sin pedirte que lo escribas.</div>
        @endif
        <div><label>Ciclo que se creará o reutilizará</label><input class="field" value="{{ $data['academic_year'] }} · {{ $data['cycle_code'] }}" disabled></div>
        @if($data['schedule_count'] > 0)
            <div class="alert alert-info mt-16">Se importarán {{ $data['schedule_count'] }} bloques horarios. Solo las clases síncronas se contarán como horas de enseñanza y generarán sesiones; los bloques asincrónicos se conservarán sin crear sesiones.</div>
        @else
            <div class="alert alert-warning mt-16">No se detectaron bloques horarios confiables. Se importarán los cursos, pero no se crearán sesiones hasta tener horarios válidos.</div>
        @endif
        <div class="form-actions"><a class="btn btn-secondary" href="{{ route('distribution.create') }}"><x-icon name="arrow-left" /> Cancelar</a><button class="btn" type="submit" {{ count($data['rows']) === 0 || count($data['errors']) > 0 ? 'disabled' : '' }}><x-icon name="check" /> Confirmar e importar {{ count($data['rows']) }} cursos</button></div>
    </form>
</section>
@push('styles')
<style>
.load-preview-summary{display:flex;align-items:center;gap:9px;flex-wrap:wrap;margin:9px 0 0;color:var(--muted);font-size:11px}
.load-preview-summary strong{color:var(--ink)}
.load-preview-summary span{padding-left:9px;border-left:1px solid var(--line)}
.preview-schedule-line{display:flex;align-items:center;flex-wrap:wrap;gap:4px;font-size:10px;line-height:1.5}
.preview-schedule-line+.preview-schedule-line{margin-top:3px}
.preview-schedule-line strong{color:var(--ink)}
.preview-schedule-line span,.preview-schedule-line small{color:var(--muted)}
.preview-schedule-line small{font-size:9px}
.async-label{color:var(--warning);font-weight:750}
@media(max-width:650px){.load-preview-summary{align-items:flex-start;flex-direction:column;gap:3px}.load-preview-summary span{padding:0;border:0}}
</style>
@endpush
@endsection