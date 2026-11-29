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
        <div class="workload-upload" id="workload-upload">
            <input class="workload-file-input" type="file" id="file" name="file" accept=".png,.jpg,.jpeg,.webp,.pdf,.xlsx,.xls" required aria-describedby="file-help file-error">
            <label class="workload-dropzone" id="workload-dropzone" for="file">
                <span class="workload-upload-icon"><x-icon name="upload" /></span>
                <strong>Arrastra aquí la distribución o selecciónala</strong>
                <span>Imagen PNG/JPG/WEBP, PDF o Excel · máximo 25 MB</span>
                <small>También puedes pegar una captura con Ctrl + V</small>
            </label>
            <div class="workload-selected" id="workload-selected" hidden aria-live="polite">
                <div class="workload-file-preview" id="workload-file-preview" aria-hidden="true"></div>
                <div class="workload-file-details">
                    <strong id="workload-file-name"></strong>
                    <span id="workload-file-meta"></span>
                </div>
                <button class="btn btn-secondary btn-sm" type="button" id="workload-file-clear">Quitar</button>
            </div>
            <p class="help" id="file-help">La IA leerá el periodo, grupos, cursos y horarios. No necesitas transcribir la tabla ni llenar una plantilla.</p>
            <p class="field-error" id="file-error" role="alert" hidden></p>
        </div>
        @error('file')<p class="field-error">{{ $message }}</p>@enderror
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
.workload-upload{position:relative;margin-top:4px}
.workload-file-input{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
.workload-dropzone{display:flex;min-height:184px;align-items:center;justify-content:center;flex-direction:column;gap:8px;padding:24px;border:1.5px dashed var(--line-strong,var(--line));border-radius:14px;background:var(--surface-soft,var(--surface));text-align:center;cursor:pointer;transition:border-color .15s ease,background .15s ease,transform .15s ease}
.workload-dropzone:hover,.workload-dropzone.is-dragging{border-color:var(--accent,var(--primary));background:var(--surface-hover,var(--surface));}
.workload-dropzone.is-dragging{transform:scale(1.005)}
.workload-file-input:focus-visible+.workload-dropzone{outline:3px solid color-mix(in srgb,var(--accent,var(--primary)) 30%,transparent);outline-offset:3px}
.workload-upload-icon{display:grid;place-items:center;width:42px;height:42px;border-radius:12px;background:var(--surface,var(--card));color:var(--accent,var(--primary));font-size:20px}
.workload-dropzone strong{color:var(--ink);font-size:13px}
.workload-dropzone>span:not(.workload-upload-icon){color:var(--muted);font-size:11px}
.workload-dropzone small{color:var(--accent,var(--primary));font-size:11px;font-weight:700}
.workload-selected{display:flex;align-items:center;gap:12px;padding:12px;border:1px solid var(--line);border-radius:12px;background:var(--surface-soft,var(--surface))}
.workload-file-preview{display:grid;place-items:center;flex:0 0 64px;width:64px;height:64px;overflow:hidden;border-radius:9px;background:var(--surface,var(--card));color:var(--accent,var(--primary));font-size:12px;font-weight:800}
.workload-file-preview img{display:block;width:100%;height:100%;object-fit:cover}
.workload-file-details{display:flex;flex:1;min-width:0;flex-direction:column;gap:4px}
.workload-file-details strong{overflow-wrap:anywhere;color:var(--ink);font-size:12px}
.workload-file-details span{color:var(--muted);font-size:10px}
#file-error{margin-top:8px}
@media(max-width:640px){
    .workload-dropzone{min-height:160px;padding:18px 12px}
    .workload-selected{align-items:flex-start;flex-wrap:wrap}
    .workload-file-details{padding-top:5px}
    .workload-selected>.btn{margin-left:76px}
}
@media(max-width:640px){
    .workload-template-head{align-items:flex-start;flex-direction:column}
    .workload-template-head>.btn{width:100%}
}
</style>
@endpush
@push('scripts')
<script>
(() => {
    const input = document.getElementById('file');
    const dropzone = document.getElementById('workload-dropzone');
    const selected = document.getElementById('workload-selected');
    const preview = document.getElementById('workload-file-preview');
    const filename = document.getElementById('workload-file-name');
    const metadata = document.getElementById('workload-file-meta');
    const clearButton = document.getElementById('workload-file-clear');
    const error = document.getElementById('file-error');

    if (!input || !dropzone || !selected || !preview || !filename || !metadata || !clearButton || !error) return;

    const allowedExtensions = ['png', 'jpg', 'jpeg', 'webp', 'pdf', 'xlsx', 'xls'];
    const maxBytes = 25 * 1024 * 1024;
    let previewUrl = null;

    const extensionOf = file => (file.name.split('.').pop() || '').toLowerCase();
    const formatSize = bytes => {
        if (bytes >= 1024 * 1024) return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
        return Math.max(1, Math.round(bytes / 1024)) + ' KB';
    };

    const showError = message => {
        error.textContent = message;
        error.hidden = false;
    };

    const releasePreview = () => {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = null;
        preview.replaceChildren();
    };

    const rejectFile = message => {
        input.value = '';
        releasePreview();
        selected.hidden = true;
        dropzone.hidden = false;
        showError(message);
    };

    const resetUpload = () => {
        input.value = '';
        releasePreview();
        selected.hidden = true;
        dropzone.hidden = false;
        error.hidden = true;
        error.textContent = '';
        dropzone.focus();
    };

    const assignFile = file => {
        if (!file) return;
        const extension = extensionOf(file);
        if (!allowedExtensions.includes(extension)) {
            rejectFile('Elige una imagen, PDF o archivo Excel compatible.');
            return;
        }
        if (file.size > maxBytes) {
            rejectFile('El archivo supera el límite de 25 MB.');
            return;
        }

        try {
            const transfer = new DataTransfer();
            transfer.items.add(file);
            input.files = transfer.files;
        } catch (_) {
            rejectFile('Tu navegador no permitió adjuntar esta captura. Usa el botón para seleccionar el archivo.');
            return;
        }

        error.hidden = true;
        error.textContent = '';
        releasePreview();
        filename.textContent = file.name || 'Captura pegada';
        metadata.textContent = extension.toUpperCase() + ' · ' + formatSize(file.size);

        if (file.type.startsWith('image/')) {
            previewUrl = URL.createObjectURL(file);
            const image = document.createElement('img');
            image.src = previewUrl;
            image.alt = 'Vista previa de la distribución';
            preview.append(image);
        } else {
            const fileBadge = document.createElement('span');
            fileBadge.textContent = extension === 'pdf' ? 'PDF' : 'EXCEL';
            preview.append(fileBadge);
        }

        dropzone.hidden = true;
        selected.hidden = false;
    };

    input.addEventListener('change', () => assignFile(input.files?.[0]));

    ['dragenter', 'dragover'].forEach(name => dropzone.addEventListener(name, event => {
        event.preventDefault();
        dropzone.classList.add('is-dragging');
    }));

    ['dragleave', 'dragend'].forEach(name => dropzone.addEventListener(name, () => {
        dropzone.classList.remove('is-dragging');
    }));

    dropzone.addEventListener('drop', event => {
        event.preventDefault();
        dropzone.classList.remove('is-dragging');
        assignFile(event.dataTransfer?.files?.[0]);
    });

    document.addEventListener('paste', event => {
        const target = event.target;
        if (target instanceof HTMLElement && target.matches('input:not(#file), textarea, [contenteditable="true"]')) return;

        const items = Array.from(event.clipboardData?.items || []);
        const imageItem = items.find(item => item.kind === 'file' && item.type.startsWith('image/'));
        const imageFile = imageItem?.getAsFile();
        if (!imageFile) return;

        event.preventDefault();
        const mimeExtension = {'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp'};
        const extension = mimeExtension[imageFile.type] || 'png';
        const safeName = imageFile.name || ('captura-distribucion.' + extension);
        assignFile(new File([imageFile], safeName, {type: imageFile.type, lastModified: Date.now()}));
    });

    clearButton.addEventListener('click', resetUpload);
})();
</script>
@endpush
@endsection