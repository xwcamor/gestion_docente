# Plan de producto: Gestión Docente como herramienta rápida del tutor

**Estado:** alcance acordado; implementación incremental en main.
**Objetivo:** convertir los archivos que el tutor ya recibe o consulta en calendarios de clases y documentos Excel institucionales, evitando la digitación y el trabajo repetitivo.

## 1. Decisión de producto

Gestión Docente deja de priorizar funciones de un ERP académico. Su producto principal será un asistente de organización y generación documental para el tutor.

Flujo principal:

1. Importar fuentes: distribución de carga horaria (imagen, PDF o Excel), calendario Blackboard (.ics) y uno o varios PDF curriculares.
2. Reconocer y cruzar: cursos, grupos, códigos, NRC, modalidades, fechas, días, horas, repeticiones, horas asincrónicas y contenidos.
3. Resolver excepciones: revisar únicamente datos ambiguos, conflictos o asociaciones que no puedan confirmarse con las fuentes.
4. Construir el árbol: periodo → grupo → curso → modalidad TEC/TALL.
5. Calcular clases reales: generar una sesión por fecha efectiva de enseñanza síncrona. Ningún bloque asincrónico crea una sesión.
6. Generar documentos: planes de sesión y controles de avance TEC/TALL en los formatos Excel existentes.

No se exigirá crear prompts, copiar respuestas, pegar JSON, completar una plantilla intermedia de horarios ni registrar manualmente cada curso.

## 2. Fuentes de información y autoridad

| Fuente | Información que aporta | Uso |
|---|---|---|
| Distribución de carga horaria | Periodo, instructor, rango, grupos, cursos, días, tramos y bloques asincrónicos cuando estén visibles | Fuente institucional para contrastar la carga y distinguir clase de asincronía |
| Calendario Blackboard .ics | Eventos, inicio/fin, zona horaria, recurrencia, días, intervalo y fin de repetición | Fuente principal para construir fechas y horas efectivas |
| Captura de cursos de Blackboard | Nombre, código, NRC, sección/grupo y modalidad cuando aparezcan | Desambiguar y asociar eventos del calendario a cursos/modalidades |
| PDF curricular | Cuadro Programa, Hoja de Programación, HT, HO, T/P/V, temas, conocimientos y contenidos | Fuente oficial para la programación curricular |
| Plantillas Excel institucionales | Diseño, distribución de campos y presentación documental | Formato de salida; no inventar ni sustituir plantillas oficiales |

### Reglas de autoridad

- No asumir que el calendario ICS contiene horas asincrónicas. Estas se reconocen desde la distribución horaria u otra fuente explícita.
- No inferir que una hora libre es asincrónica. Solo etiquetar como asincrónico un bloque identificado como tal en la fuente.
- No convertir un bloque asincrónico, libre o no identificado en una clase.
- El ICS conserva la fecha, hora, zona horaria y recurrencia que realmente exporta Blackboard.
- La imagen de distribución sirve para validar y complementar la clasificación de los tramos; si difiere del ICS, mostrar el conflicto en lugar de escoger silenciosamente.
- Los datos curriculares oficiales deben conservar su texto, unidad, secuencia y referencia de página. Las propuestas didácticas generadas por IA deben distinguirse del contenido extraído.
- Si un código, NRC, grupo o modalidad no puede identificarse, el sistema no lo inventa: lo deja como excepción de revisión.

## 3. Experiencia de usuario prevista

### Pantalla A: preparar periodo

Una sola pantalla de importación con tres zonas:

1. Distribución de carga: acepta PNG, JPG, PDF o XLSX.
2. Calendario Blackboard: acepta el archivo .ics descargado desde Blackboard. La posibilidad de consultar un enlace de calendario se habilitará después de validar permisos, privacidad y vigencia.
3. Mallas curriculares: acepta varios PDF en una sola carga.

El tutor podrá subir los archivos en cualquier orden y completar el conjunto en una única operación. La interfaz mostrará nombre, tipo, estado de lectura y errores por archivo. Permitirá reemplazar un archivo sin reiniciar todo el proceso.

### Pantalla B: resultado del análisis

No mostrar JSON ni prompts. Mostrar una revisión visual compacta:

- Periodo e instructor detectados.
- Grupos encontrados.
- Cursos, códigos y NRC.
- Modalidad TEC/TALL por curso.
- Rango de fechas.
- Horarios síncronos y asincrónicos diferenciados.
- Recurrencias detectadas.
- PDF asociado a cada curso y semanas/temas extraídos.
- Alertas de duplicidad, solapamiento, NRC no localizado, curso no asociado o baja confianza.

Las asociaciones inequívocas se preparan automáticamente. Solo las excepciones requieren una selección simple en pantalla; no se obliga a escribir datos que ya existan en las fuentes.

### Pantalla C: árbol de organización

El árbol será la navegación central:

- Periodo
  - Grupo
    - Curso
      - TEC
      - TALL

Cada modalidad tendrá su propio rango de fechas, NRC, horario, calendario y documentos. Un mismo curso puede existir en más de un grupo y conservará calendarios independientes por grupo/modalidad.

Al seleccionar una modalidad se abre el área de trabajo con calendario, contenidos curriculares, documentos y estado de generación.

### Pantalla D: documentos

Dos resultados prioritarios por modalidad:

- TEC: Plan de sesión - Conocimientos tecnológicos; Control de avance - Formación tecnológica.
- TALL: Plan de sesión - Práctica de taller; Control de avance - Formación práctica.

La generación reutilizará las plantillas oficiales disponibles en system_files y la estructura de salida existente. El archivo final será descargable y se conservará en el historial. No se creará un control de evaluación ni otros módulos como parte del MVP.

## 4. Motor de calendario

### Datos que debe soportar

- Fecha y hora inicial/final.
- Zona horaria del evento.
- Frecuencia y repetición (semanal, intervalo de semanas).
- Días de la semana.
- Fecha límite o número de repeticiones.
- Excepciones de ocurrencia cuando el ICS las incluya.
- Evento único cuando no exista regla de repetición.
- Identificador de evento y resumen para rastrear el origen.

### Reglas de clase

- Solo eventos/clasificaciones síncronas pueden crear sesiones.
- Los bloques asincrónicos se guardan como referencia visual, pero no generan ClassSession.
- Cuando una jornada contiene dos tramos síncronos separados por asincronía, se genera una sola sesión de ese día, con la suma de minutos síncronos y nota de los tramos que la componen.
- Una ocurrencia única de ICS no debe convertirse accidentalmente en una clase semanal recurrente.
- Las fechas efectivas se calculan desde DTSTART/recurrencia del origen, no únicamente desde el lunes de la fecha inicial del curso.
- Si una repetición termina en una fecha anterior al último evento visible, se conserva la fecha efectiva final del calendario, no una fecha estimada.
- Por ahora no se descuentan feriados; queda expresamente fuera del MVP.
- Al reimportar un calendario, actualizar eventos del mismo UID/origen sin duplicar sesiones ni borrar contenido manual del tutor.
- Una ocurrencia eliminada o cancelada por Blackboard se marca como cancelada y permanece en el historial.
- Si dos fuentes discrepan, la importación debe dejar una alerta, no sobrescribir los datos confirmados.

## 5. Procesamiento de documentos con IA

### Flujo automático

1. Guardar los archivos de origen de forma privada.
2. Calcular hash de cada archivo para detectar cargas repetidas.
3. Leer texto y tablas con extracción tradicional cuando sea fiable.
4. Usar visión/modelo multimodal para capturas, tablas escaneadas y páginas que el extractor no pueda leer.
5. Enviar instrucciones y esquema de salida versionados desde Laravel.
6. Recibir datos estructurados en el servidor; no exponer ni pedir JSON al tutor.
7. Validar con reglas de dominio, referencias a página y consistencia de horas.
8. Presentar excepciones y guardar el resultado vinculado al archivo original.

La integración de IA llamará a la API desde el backend con una clave privada en .env. El modelo, versión de prompt, límite de salida y tiempo de espera serán configurables. Se utilizará OpenRouter Responses API y salidas JSON estructuradas, no un flujo externo de ChatGPT ni la API heredada de Assistants. El proveedor y el modelo se configuran desde OPENROUTER_* en .env; el valor inicial openrouter/free selecciona modelos gratuitos compatibles. Para PDF se usa Cloudflare AI como parser sin coste adicional; Mistral OCR queda desactivado porque tiene tarifa por página.

### Datos curriculares requeridos

- Cuadro Programa: códigos HT, títulos y operaciones HO.
- Hoja de Programación: semanas, tema, distribución de horas y secuencia.
- Horas T, P y V cuando estén presentes.
- Conocimientos tecnológicos y complementarios.
- Actividades virtuales, sin convertirlas en clase síncrona.
- Propuestas TEC y TALL separadas: objetivo, actividades, ejercicios y evidencias.
- Recursos separados: materiales, herramientas, máquinas, equipos, instrumentos y otros.
- Criterios transversales sustentados por la fuente o claramente marcados como propuesta.
- Referencias de página y nivel de confianza.

No completar con datos inventados los campos institucionales. No asumir máquinas, equipos, marcas, cantidades ni recursos disponibles que el PDF no respalde. Las propuestas didácticas deben identificarse como propuestas de IA.

## 6. Modelo de datos y reutilización del proyecto

Reutilizar las entidades existentes:

- Cycle: periodo.
- TeachingGroup: grupo del tutor.
- Course: identidad del curso.
- CourseAssignment: relación entre curso y grupo.
- CourseModality: TEC/TALL, cada una independiente.
- ModalitySchedule: bloques de horario.
- ClassSession: fecha efectiva de clase.
- Curriculum, CurriculumWeek y CurriculumContentItem: fuente y contenidos.
- GeneratedDocument: historial de Excel.

Agregar trazabilidad para lotes de importación, archivos originales, eventos ICS y reglas de repetición/ocurrencias. Cada registro generado debe poder remontarse al archivo y evento que lo produjo.

No duplicar cursos, grupos, NRC ni sesiones al importar dos veces los mismos archivos. La actualización de horarios debe conservar sesiones con contenido manual y marcar como obsoletos los Excel que ya no reflejen el calendario actualizado.

## 7. Plan de implementación por fases

### Fase 0 — Congelar el alcance y proteger lo existente
- [x] Definir el producto como herramienta rápida del tutor, no ERP académico.
- [x] Reutilizar árbol, modalidades, calendario y generación Excel existentes.
- [x] Separar bloques asincrónicos de los bloques síncronos.
- [ ] Retirar del flujo principal enlaces y formularios ajenos al MVP.
- [x] Dejar el prompt/JSON externo como contingencia y documentar el flujo IA interno.

### Fase 1 — Importación de calendario Blackboard
- [x] Implementar un analizador preliminar de .ics con eventos únicos y RRULE DAILY/WEEKLY.
- [x] Procesar DTSTART, DTEND/DURATION, TZID, BYDAY, INTERVAL, UNTIL, COUNT, EXDATE, RDATE, UID, SUMMARY, DESCRIPTION, LOCATION y STATUS.
- [ ] Añadir soporte completo a RECURRENCE-ID y sustituciones de ocurrencias individuales.
- [x] Resolver eventos por NRC/código/nombre y comprobar grupo, curso, modalidad, día y tramo exacto antes de convertirlos en clase.
- [x] Guardar en cada sesión la procedencia Blackboard, UID, número de evento, hora de ocurrencia, zona horaria y regla de repetición.
- [x] Eliminar duplicados en la expansión, ignorar eventos CANCELLED, señalar eventos no asociados y advertir cuando el tramo horario no coincide.
- [ ] Probar con un archivo .ics real exportado por el tutor.

### Fase 2 — Lectura visual de distribución de carga
- [x] Permitir imagen, PDF y Excel en la misma pantalla.
- [x] Añadir OCR local opcional para imágenes con escalado/contraste y usar su texto como apoyo de OpenRouter Vision; la importación no depende de Tesseract.
- [x] Permitir arrastrar la distribución o pegar una captura directamente desde el portapapeles, con vista previa y opción para quitarla antes del análisis.
- [x] Extraer encabezados, fechas, curso/grupo y grilla horaria mediante análisis visual y normalización al modelo de importación.
- [x] Admitir en el importador Excel un campo BLOQUE HORARIO=CLASE/ASINCRONICA; los archivos antiguos sin la columna siguen siendo CLASE.
- [x] Clasificar como ASYNC los tramos explícitamente rotulados como horas asincrónicas; nunca inferirlo desde un espacio libre.
- [ ] Comparar la grilla con eventos Blackboard.
- [ ] Señalar tramos ilegibles o incompatibles sin inventar horarios.
- [ ] Incorporar pruebas con las imágenes reales de la distribución.

### Fase 3 — Importación masiva curricular
- [x] Permitir hasta 30 PDF en una importación de periodo, con límite total de 100 MB.
- [x] Asociar automáticamente por código/nombre cuando la coincidencia sea única; mantener ambigüedades y duplicados sin importar.
- [x] Combinar extracción de texto del PDF y análisis multimodal del archivo original; validar el esquema antes de guardarlo.
- [x] Integrar análisis backend de varios PDF en una importación de periodo con Responses API y validación del esquema versionado.
- [x] Generar internamente el esquema JSON validado sin exigir que el tutor lo copie o lo pegue.
- [x] Dejar el flujo externo de prompt como alternativa si la API no está configurada o falla.
- [ ] Validar HT/HO, temas, semanas, horas y páginas de origen.

### Fase 4 — Construcción automática del árbol
- [x] Crear o reutilizar periodo, varios grupos, cursos y modalidades desde la distribución reconocida.
- [x] Asociar PDF al curso con coincidencia única y reutilizar la misma malla del curso en sus grupos; los duplicados de origen son idempotentes.
- [x] Conservar calendario por asignación/grupo/modalidad usando las entidades existentes.
- [x] Mostrar asociaciones únicas, ambigüedades y archivos no asociados en la vista previa, sin asignarlos por intuición.
- [ ] Registrar procedencia y estado de cada dato importado.

### Fase 5 — Calendario definitivo
- [ ] Distinguir eventos únicos y recurrencias reales.
- [x] Mantener DTSTART como ancla al expandir la recurrencia semanal.
- [x] Consolidar los tramos síncronos coincidentes del mismo día en una sola sesión diaria con minutos síncronos sumados.
- [x] Excluir la asincronía de horas lectivas, sesiones y generación de documentos de clase.
- [x] Reutilizar sesiones por fecha/modalidad, conservar contenido manual y cancelar fechas que ya no aparecen, guardando su historial.
- [x] No descontar feriados en este MVP.

### Fase 6 — Excel institucional
- [ ] Verificar campos y celdas de las plantillas oficiales de plan TEC/TALL.
- [ ] Verificar campos y celdas del control de avance TEC/TALL.
- [ ] Llenar datos de periodo, curso, NRC, docente, semana y fecha desde fuentes.
- [ ] Poblar contenidos y recursos por modalidad, respetando la fuente.
- [ ] Generar un documento por cada sesión/semana según el formato requerido.
- [ ] Añadir vista previa y regeneración de documentos obsoletos.

### Fase 7 — Interfaz de tutor
- [ ] Inicio con importación de fuentes en una sola pantalla.
- [ ] Estado de análisis con alertas accionables, sin formularios grandes.
- [ ] Árbol compacto periodo → grupo → curso → TEC/TALL.
- [ ] Calendario legible y filtros por curso/modalidad.
- [ ] Área de documentos con dos acciones principales: Plan de sesión y Control de avance.
- [ ] Diseño responsive y accesible.

### Fase 8 — Seguridad, calidad y puesta en marcha
- [x] Reutilizar login y alcance por institución ya implementados en el proyecto.
- [x] Guardar PDF, imagen y resultados temporales en almacenamiento local privado y validar extensión/MIME/tamaño en los endpoints de importación.
- [ ] Proteger endpoints de IA, limitar tamaño y frecuencia y no exponer claves.
- [ ] Registrar hash, usuario, fecha, modelo, versión de prompt y estado.
- [ ] Pruebas automatizadas de parsing ICS, imagen, PDF, deduplicación, solapamiento, zona horaria y generación Excel.
- [ ] Validación manual en Laragon + MySQL con la carga real del periodo.
- [ ] Respaldo antes de cada migración y no ejecutar migrate:fresh sobre datos reales.

## Estado de implementación al 29 de noviembre de 2026

La primera integración de importación está conectada a la vista principal: distribución (imagen/PDF/Excel), captura opcional de cursos Blackboard, calendario .ics y varios PDF curriculares. Los cursos y grupos se normalizan; los PDF se procesan en el backend. Las fechas Blackboard solo se convierten en sesiones cuando el evento se asocia de forma única y coincide exactamente con el bloque síncrono de la modalidad. La asincronía se excluye.

**El MVP aún no está terminado:** falta validar con el archivo .ics y la distribución reales del tutor en Laragon/MySQL, implementar RECURRENCE-ID y sustituciones de ocurrencias, ofrecer una pequeña pantalla para resolver asociaciones ambiguas, revisar celda por celda los cuatro Excel oficiales TEC/TALL y confirmar el resultado final con archivos reales. La procedencia de eventos Blackboard (UID, fecha/hora, zona y regla de repetición) ya se conserva en la sesión generada.

### Estado de validación automatizada

La última ejecución confirmada de GitHub Actions en main ejecutó 40 pruebas y 138 aserciones; la sintaxis PHP y PHPUnit finalizaron correctamente. Esto valida parsers, normalización, asociación, separación asincrónica y reglas unitarias. No sustituye la prueba de importación de los archivos reales del tutor en Laragon/MySQL.

## 8. Criterios de aceptación del producto

El MVP se considerará utilizable cuando:

1. Un tutor suba la distribución de carga, calendario ICS y PDFs sin completar plantillas intermedias.
2. El sistema identifique periodo, grupos, cursos, NRC y modalidades o indique exactamente qué asociación no pudo resolver.
3. El árbol aparezca organizado sin registrar los cursos dos veces.
4. El calendario reproduzca las fechas y horas efectivas de Blackboard.
5. Los bloques asincrónicos se vean diferenciados y nunca produzcan una ClassSession.
6. Dos tramos síncronos del mismo día, separados por asincronía, produzcan una sesión diaria con solo minutos síncronos.
7. Los PDF queden asociados al curso correcto y el contenido curricular conserve su trazabilidad.
8. Los cuatro documentos prioritarios (plan TEC, plan TALL, control TEC, control TALL) se generen con las plantillas oficiales y se puedan descargar.
9. Reimportar los mismos archivos no genere duplicados ni borre el contenido manual.
10. CI pase y el flujo completo se pruebe con los archivos reales del tutor en Laragon/MySQL.

## 9. Fuera de alcance del MVP

- Gestión de alumnos y matrículas.
- Calificaciones, rúbricas y evaluaciones.
- Charlas de cinco minutos.
- Feriados y calendarios institucionales de cinco años.
- LMS propio, conexión con credenciales privadas de Blackboard o automatización de inicio de sesión.
- Multiinstitución avanzado, branding, logos y módulos SaaS no necesarios para generar los dos documentos prioritarios.
- Edición manual de toda la malla o de cada sesión.

## 10. Dependencias y límites

- La integración automática con IA requiere una clave API propia configurada en el servidor y un presupuesto de API. Una suscripción de ChatGPT no sustituye esa clave.
- La lectura de capturas depende de la resolución y de que los datos no estén cortados. Los campos ilegibles pasan a excepciones.
- El calendario .ics debe exportarse desde Blackboard; no se solicitarán contraseñas del LMS ni se automatizará el acceso a una cuenta personal.
- Un .ics puede no identificar claramente el grupo o NRC. La asociación automática usará códigos/NRC detectados y solo pedirá revisar coincidencias ambiguas.
- Las plantillas presentes en system_files son la referencia de salida. Antes de afirmar que un Excel está completo se deben comparar los archivos resultantes con los originales, hoja por hoja y celda por celda.

---

**Orden de trabajo recomendado:** Fase 1 (ICS) → Fase 2 (imagen de distribución) → Fase 3 (PDF + IA integrada) → Fase 4/5 (árbol y calendario) → Fase 6 (Excel) → Fase 7/8 (cierre y validación).
