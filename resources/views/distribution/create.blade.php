@extends('layouts.app')
@section('title', 'Importar carga laboral')
@section('content')
<div class="breadcrumbs"><a href="{{ route('cycles.index') }}">Cargas laborales</a><span>›</span><span class="current">Importar</span></div>
<div class="page-head"><div><p class="eyebrow">Paso 1 · Archivo maestro</p><h1>Preparar periodo</h1><p class="subhead">Sube la distribución que ya recibiste. El sistema leerá los grupos, cursos, días y horas sin transcribirlos.</p></div></div>
<section class="card">
    <div class="card-head workload-template-head">
        <div>
            <h2>Distribución de carga horaria</h2>
            <p class="card-description">Puedes subir la imagen/PDF original o el Excel compatible. No escribas cursos ni horarios.</p>
        </div>
        <a class="btn btn-secondary btn-sm" href="{{ route('distribution.template') }}"><x-icon name="download" /> Descargar plantilla Excel</a>
    </div>
    <form method="POST" action="{{ route('distribution.preview') }}" enctype="multipart/form-data">
        @csrf
        <label for="file">Imagen, PDF o Excel de la distribución</label>
        <input class="field" type="file" id="file" name="file" accept=".png,.jpg,.jpeg,.webp,.pdf,.xlsx,.xls" required>
        @error('file')<p class="field-error">{{ $message }}</p>@enderror
        <p class="help">La imagen/PDF se analiza automáticamente con IA. Para usar un Excel, la hoja Horarios admite BLOQUE HORARIO = CLASE o ASINCRONICA.</p>
        <div class="form-field mt-16">
            <label for="curriculum_pdfs">Mallas curriculares PDF <span class="muted">opcional · varias a la vez</span></label>
            <input class="field" type="file" id="curriculum_pdfs" name="curriculum_pdfs[]" accept=".pdf,application/pdf" multiple>
            @error('curriculum_pdfs')<p class="field-error">{{ $message }}</p>@enderror
            @error('curriculum_pdfs.*')<p class="field-error">{{ $message }}</p>@enderror
            <p class="help">Sube todas las mallas del periodo. Se analizarán, asociarán por código/nombre y se importarán solo cuando la coincidencia sea única.</p>
        </div>
        <div class="form-field mt-16">
            <label for="blackboard_screenshot">Captura de cursos de Blackboard <span class="muted">opcional</span></label>
            <input class="field" type="file" id="blackboard_screenshot" name="blackboard_screenshot" accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp">
            @error('blackboard_screenshot')<p class="field-error">{{ $message }}</p>@enderror
            <p class="help">Sirve para reconocer nombres, códigos, NRC y secciones cuando la distribución usa abreviaturas.</p>
        </div>
        <div class="form-field mt-16">
            <label for="blackboard_ics">Calendario de Blackboard (.ics) <span class="muted">opcional</span></label>
            <input class="field" type="file" id="blackboard_ics" name="blackboard_ics" accept=".ics,text/calendar,text/plain">
            @error('blackboard_ics')<p class="field-error">{{ $message }}</p>@enderror
            <p class="help">Exporta tu calendario desde Blackboard y adjúntalo para contrastar las fechas, horas y repeticiones con la distribución.</p>
        </div>
        <div class="alert alert-info mt-16"><strong>Regla:</strong> solo los tramos de clase síncrona generan sesiones y documentos. Las horas asincrónicas se conservan como referencia y nunca se cuentan como clases. Si subes imagen/PDF, configura OPENAI_API_KEY en el servidor para activar el análisis automático.</div>
        <div class="form-actions"><a class="btn btn-secondary" href="{{ route('cycles.index') }}"><x-icon name="arrow-left" /> Cancelar</a><button class="btn" type="submit"><x-icon name="file-up" /> Leer carga laboral</button></div>
    </form>
</section>
@push('styles')
<style>
@media(max-width:640px){
    .workload-template-head{align-items:flex-start;flex-direction:column}
    .workload-template-head>.btn{width:100%}
}
</style>
@endpush
@endsection