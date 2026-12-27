{{-- Registro de envíos (store_order_emails). $logs, $withOrder (columna Orden), $canResend. --}}
@php $st = ['sent' => ['Enviado', 'ok'], 'failed' => ['Falló', 'bad'], 'skipped' => ['Omitido', 'neu']]; @endphp
@if ($logs->isEmpty())
    <p class="pyf-empty">Todavía no sale ningún correo.</p>
@else
    <div class="pyf-tbl-wrap"><table class="pyf-tbl">
        <thead><tr><th>Fecha</th>@if ($withOrder)<th>Orden</th>@else<th>Evento</th>@endif<th>Para</th><th>Asunto</th><th>Estado</th><th>Mandó</th>@if ($canResend)<th></th>@endif</tr></thead>
        <tbody>
            @foreach ($logs as $l)
                <tr>
                    <td>{{ \App\Support\SapDate::dt($l->sent_at ?? $l->created_at) }}</td>
                    <td>@if ($withOrder)@if ($l->storeOrder)<a class="pyf-lnk pyf-mono" href="{{ route('admin.store-orders-v2.show', $l->store_order_id) }}?tab=correos">{{ $l->storeOrder->order_number }}</a>@else—@endif @else{{ $l->event === 'staff_new_order' ? 'Aviso interno de pedido nuevo' : $l->eventLabel() }}@endif</td>
                    <td>{{ $l->to_email ?: '—' }}</td>
                    <td>{{ $l->subject ?: '—' }}</td>
                    <td><span class="pv-pill pv-pill--{{ $st[$l->status][1] ?? 'neu' }}" title="{{ $l->error }}">{{ $st[$l->status][0] ?? $l->status }}</span>@if ($l->error) <span class="sto-err">{{ \Illuminate\Support\Str::limit($l->error, 60) }}</span>@endif</td>
                    <td>{{ \App\Support\LogisticsV2\Grid::userName($l->sentBy) ?: 'Automático' }}</td>
                    @if ($canResend)<td class="is-r"><button type="button" class="lgx-btn" data-lgx-post="{{ route('admin.order-emails-v2.resend', $l->id) }}" data-confirm-title="Reenviar correo" data-confirm="Se manda otra vez con el texto actual{{ $l->event === 'staff_new_order' ? ' al equipo.' : ' al correo del cliente.' }}" data-confirm-ok="Reenviar">Reenviar</button></td>@endif
                </tr>
            @endforeach
        </tbody>
    </table></div>
@endif
