@extends('layouts.app')
@section('title', 'Programación curricular')
@section('content')
<div class="page-head">
    <div>
        <p class="muted small">
            <a href="{{ route('groups.show', $assignment->group) }}">{{ $assignment->group->name }}</a>
            / {{ $assignment->course->name }}
        </p>
        <h1>Programación curricular</h1>
        <p class="subhead">Sube el PDF oficial. El sistema extrae los temas y prepara los dos planes de sesión automáticamente.</p>
    </div>
    <a class="btn btn-secondary" href="{{ route('groups.show', $assignment->group) }}"><x-icon name="arrow-left" /> Volver al grupo</a>
</div>

<ol class="curriculum-stepper" aria-label="Pasos de importación">
    <li class="is-active" aria-current="step"><span class="step-number">1</span><span><strong>PDF</strong><small>Subir documento</small></span></li>
    <li><span class="step-number">2</span><span><strong>Análisis IA</strong><small>Automático</small></span></li>
    <li><span class="step-number">3</span><span><strong>Revisar</strong><small>Confirmar malla</small></span></li>
</ol>

<section class="card curriculum-upload-card">
    <form method="POST" enctype="multipart/form-data" action="{{ route('curricula.extract', $assignment) }}" data-loading-form="1">
        @csrf
        <label for="curriculum_pdf">PDF de la malla curricular <span class="muted">*</span></label>
        <input
            class="field"
            id="curriculum_pdf"
            type="file"
            name="curriculum_pdf"
            accept=".pdf,application/pdf"
            required
            aria-describedby="curriculum-pdf-help"
        >
        @error('curriculum_pdf')
            <p class="field-error">{{ $message }}</p>
        @enderror
        <p class="help" id="curriculum-pdf-help">Selecciona el PDF oficial (máximo 20 MB). Se analizarán también tablas y páginas escaneadas si la IA está configurada.</p>
        <div class="form-actions">
            <button class="btn" type="submit"><x-icon name="file-up" /> Analizar y revisar</button>
        </div>
    </form>
</section>

@if($curriculum)
    @php
        $allSuggestions = $curriculum->weeks->flatMap(fn ($week) => $week->contentItems)
            ->where('source_kind', 'AI_SUGGESTION')
            ->values();
        $approvedSuggestions = $allSuggestions->where('approved', true)->count();
    @endphp
    <section class="card curriculum-review-card">
        <div class="curriculum-review-head">
            <div>
                <p class="eyebrow">Malla vinculada</p>
                <h2>{{ $curriculum->module_code ?: $assignment->course->code }} · {{ $curriculum->module_name ?: $assignment->course->name }}</h2>
                <p class="subhead">{{ $curriculum->source_filename ?: 'Documento curricular importado' }} · {{ $curriculum->weeks->count() }} semanas</p>
            </div>
            <span class="badge {{ $allSuggestions->count() && $approvedSuggestions === $allSuggestions->count() ? 'badge-green' : 'badge-orange' }}">
                {{ $approvedSuggestions }}/{{ $allSuggestions->count() }} sugerencias aprobadas
            </span>
        </div>

        @if($allSuggestions->isNotEmpty())
            <form method="POST" action="{{ route('curricula.approve', $curriculum) }}" data-loading-form="1">
                @csrf
                <p class="help">Revisa las propuestas de IA. Marca las actividades y recursos que quieras incorporar a los planes de sesión. El contenido oficial de la malla no se altera.</p>
                @foreach($curriculum->weeks as $week)
                    @php
                        $suggestions = $week->contentItems->where('source_kind', 'AI_SUGGESTION');
                    @endphp
                    @if($suggestions->isNotEmpty())
                        <details class="curriculum-review-week" @if($loop->first) open @endif>
                            <summary>
                                <strong>Semana {{ $week->week_number }}</strong>
                                @if($week->source_topic) · {{ $week->source_topic }} @endif
                                <span>{{ $suggestions->where('approved', true)->count() }}/{{ $suggestions->count() }} aprobadas</span>
                            </summary>
                            <div class="curriculum-review-items">
                                @foreach($suggestions as $item)
                                    @php
                                        $target = $item->metadata['target_modality'] ?? 'GENERAL';
                                        $component = $item->metadata['plan_component'] ?? $item->category;
                                        $resourceType = $item->metadata['resource_type'] ?? null;
                                        $componentLabel = $resourceType
                                            ? str_replace('_', ' ', $resourceType)
                                            : str_replace('_', ' ', $component);
                                    @endphp
                                    <label class="curriculum-review-item">
                                        <input type="hidden" name="reviewed_items[]" value="{{ $item->id }}">
                                        <input type="checkbox" name="approved_items[]" value="{{ $item->id }}" @checked($item->approved)>
                                        <span>
                                            <strong>{{ $target }} · {{ $componentLabel }}</strong>
                                            <small>{{ $item->content }}</small>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        </details>
                    @endif
                @endforeach
                <div class="form-actions">
                    <span class="help">Al guardar, el calendario de las modalidades asociadas se actualiza con las propuestas aprobadas.</span>
                    <button class="btn" type="submit"><x-icon name="check" /> Guardar aprobaciones</button>
                </div>
            </form>
        @else
            <div class="empty">Esta malla no contiene propuestas de IA pendientes de revisión.</div>
        @endif
    </section>
@endif

@endsection

@push('styles')
<style>
.curriculum-stepper{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin:0 0 16px;padding:0;list-style:none}
.curriculum-stepper li{display:flex;align-items:center;gap:9px;min-width:0;padding:10px 12px;border:1px solid var(--line);border-radius:9px;background:var(--surface)}
.curriculum-stepper .step-number{display:grid;place-items:center;flex:0 0 27px;width:27px;height:27px;border-radius:50%;background:var(--surface-soft);color:var(--muted);font-size:11px;font-weight:750}
.curriculum-stepper li>span:last-child{display:grid;gap:2px;min-width:0}
.curriculum-stepper strong{font-size:11px;color:var(--ink)}
.curriculum-stepper small{font-size:10px;color:var(--muted)}
.curriculum-stepper li.is-complete{border-color:var(--success);background:var(--success-bg)}
.curriculum-stepper li.is-complete .step-number{background:var(--success);color:#fff}
.curriculum-stepper li.is-active{border-color:var(--accent);background:var(--surface)}
.curriculum-stepper li.is-active .step-number{background:var(--accent);color:#fff}
.curriculum-upload-card{max-width:760px}
.curriculum-upload-card .field{margin-top:7px}
.curriculum-upload-card .form-actions{margin-top:18px}
@media(max-width:600px){
    .curriculum-stepper li{align-items:flex-start;padding:8px}
    .curriculum-stepper small{display:none}
    .curriculum-upload-card .form-actions,.curriculum-upload-card .form-actions .btn{width:100%}
}
.curriculum-review-card{margin-top:16px}
.curriculum-review-head{display:flex;justify-content:space-between;gap:16px;align-items:flex-start;margin-bottom:14px}
.curriculum-review-week{border:1px solid var(--line);border-radius:9px;margin:9px 0;overflow:hidden}
.curriculum-review-week>summary{display:flex;align-items:center;gap:8px;padding:11px 13px;background:var(--surface-soft);font-size:12px;font-weight:700;cursor:pointer}
.curriculum-review-week>summary span{margin-left:auto;color:var(--muted);font-weight:600;font-size:11px}
.curriculum-review-items{padding:8px 12px}
.curriculum-review-item{display:flex;align-items:flex-start;gap:10px;padding:10px 2px;border-bottom:1px solid var(--line)}
.curriculum-review-item:last-child{border-bottom:0}
.curriculum-review-item input{margin-top:2px;flex:0 0 auto}
.curriculum-review-item span{display:grid;gap:4px;min-width:0}
.curriculum-review-item strong{font-size:10px;color:var(--muted);text-transform:uppercase}
.curriculum-review-item small{font-size:12px;line-height:1.5;color:var(--ink)}
.curriculum-review-card .form-actions{align-items:center;margin-top:16px}
@media(max-width:600px){.curriculum-review-head{display:grid}.curriculum-review-card .form-actions{display:grid}.curriculum-review-card .form-actions .btn{width:100%}}
</style>
@endpush
