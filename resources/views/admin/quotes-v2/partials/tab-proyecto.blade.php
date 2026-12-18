{{-- Pestaña 7 · Proyecto: ligar a un proyecto existente (project_id) o ninguno. Crear proyecto nuevo no aplica (decisión). --}}
@php $proj = $q['project'] ?? null; @endphp
<section class="qd-panel" data-qd-panel="proyecto" id="qd-panel-proyecto" role="tabpanel" aria-labelledby="qd-tab-proyecto" @if ($activeTab !== 'proyecto') hidden @endif>
    <div class="qd-grid" style="grid-template-columns: minmax(0, 1fr) minmax(0, 1.2fr);">
        <section class="qd-card">
            <div class="qd-card__h"><span>Proyecto de la cotización</span></div>
            <div class="qd-card__b">
                <div class="qd-radios" role="radiogroup" aria-label="Proyecto" id="qdProjMode">
                    <label class="qd-rline"><input type="radio" name="_proj_mode" value="none" @checked(! $proj) @disabled($ro)>
                        <b>Sin proyecto</b><span>La cotización no se liga a un proyecto.</span></label>
                    <label class="qd-rline"><input type="radio" name="_proj_mode" value="link" @checked($proj) @disabled($ro)>
                        <b>Ligar a un proyecto existente</b><span>Se guarda en la cotización y aparece en el flujo del proyecto.</span></label>
                </div>
            </div>
        </section>
        <section class="qd-card">
            <div class="qd-card__h"><span>Proyecto</span></div>
            <div class="qd-card__b">
                <div class="qd-fw" id="fld-project_id" data-field="project_id" data-tab="proyecto">
                    <x-sap.f4-field class="qd-f" id="f4-project_id" name="project_id" label="Proyecto" entity="projects" :url="$f4('projects')"
                        :value="$proj['id'] ?? null" :display="$proj['label'] ?? null" :params="$custParams" :disabled="$ro || ! $proj"
                        placeholder="Elegir… (F4)" title="Seleccionar proyecto" clear-label="Limpiar proyecto" />
                </div>
                <span class="qd-note">El proyecto muestra esta cotización y los documentos que genere en su flujo. Los proyectos nuevos se crean en Planeación y producción › Proyectos.</span>
            </div>
        </section>
    </div>
</section>
