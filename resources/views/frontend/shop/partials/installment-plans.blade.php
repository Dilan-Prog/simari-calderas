{{--
    Meses para pagar con $method un $total: los marcados en Métodos de Pago
    salen sin intereses y con su monto; los demás de Mercado Pago, con
    intereses y sin monto (lo fija el banco de cada tarjeta y solo se conoce
    al pagar). $acceptsMsi = false: ninguno sale sin intereses. Usado en el
    checkout y en la ficha del producto.
--}}
@php($plans = $method->installmentPlans($acceptsMsi ?? true))
<div class="mp-msi-breakdown">
    @foreach ($plans as $months => $interestFree)
        @if ($interestFree)
            <div class="mp-msi-breakdown__item">
                <div class="mp-msi-breakdown__months">{{ $months }} pagos de</div>
                <div class="mp-msi-breakdown__amount">${{ number_format($total / $months, 2) }}</div>
                <div class="mp-msi-breakdown__label">sin intereses</div>
            </div>
        @else
            <div class="mp-msi-breakdown__item mp-msi-breakdown__item--interest">
                <div class="mp-msi-breakdown__months">Paga en</div>
                <div class="mp-msi-breakdown__amount">{{ $months }} meses</div>
                <div class="mp-msi-breakdown__label">con intereses</div>
            </div>
        @endif
    @endforeach
    @if (in_array(false, $plans, true))
        <div class="mp-msi-breakdown__note">Con intereses, el monto y los meses disponibles dependen de tu tarjeta; los ves en Mercado Pago antes de pagar.</div>
    @endif
</div>
