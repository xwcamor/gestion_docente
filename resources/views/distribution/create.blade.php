@extends('layouts.app')
@section('title', 'Importar carga laboral')
@section('content')
<div class="breadcrumbs"><a href="{{ route('cycles.index') }}">Cargas laborales</a><span>›</span><span class="current">Importar</span></div>
<div class="page-head"><div><p class="eyebrow">Paso 1 · Archivo maestro</p><h1>Importar carga laboral</h1><p class="subhead">Importa los cursos, rangos, bloques síncronos y horas asincrónicas que ya tienes registrados.</p></div></div>
<section class="card">
    <div class="card-head workload-template-head">
        <div>
            <h2>Archivo de distribución</h2>
            <p class="card-description">El Excel es una vía compatible de importación. No necesitas escribir las horas asincrónicas como clases.</p>
        </div>
        <a class="btn btn-secondary btn-sm" href="{{ route('distribution.template') }}"><x-icon name="download" /> Descargar plantilla Excel</a>
    </div>
    <form method="POST" action="{{ route('distribution.preview') }}" enctype="multipart/form-data">
        @csrf
        <label for="file">Archivo Excel (.xlsx o .xls)</label>
        <input class="field" type="file" id="file" name="file" accept=".xlsx,.xls" required>
        @error('file')<p class="field-error">{{ $message }}</p>@enderror
        <p class="help">La hoja Horarios acepta BLOQUE HORARIO = CLASE o ASINCRONICA. Si el campo está vacío, se conserva el comportamiento de archivos anteriores.</p>
        <div class="alert alert-info mt-16"><strong>Horarios:</strong> registra una fila por cada día y bloque en la hoja Horarios. El sistema los relacionará por CODIGO y modalidad (TEC/TALL), calculará las horas síncronas y generará sesiones solo para los bloques CLASE. Las horas ASINCRONICAS se conservan y no generan sesiones.</div>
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