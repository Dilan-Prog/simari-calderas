<div class="lgx-faq" data-faq>
    <div class="lgx-faq__f">
        <input class="pyf-in" type="text" name="faq_items[{{ $i }}][question]" maxlength="300" value="{{ $q['question'] ?? '' }}" placeholder="Pregunta" aria-label="Pregunta" autocomplete="off">
        <textarea class="pyf-in pyf-in--area" name="faq_items[{{ $i }}][answer]" rows="2" maxlength="5000" placeholder="Respuesta" aria-label="Respuesta">{{ $q['answer'] ?? '' }}</textarea>
    </div>
    <button type="button" class="lgx-ib lgx-ib--bad" data-faq-del aria-label="Quitar la pregunta">✕</button>
</div>
