@if (filled(request('observaciones')))
    <p style="white-space:pre-wrap"><strong>Observaciones</strong><br>{{ request('observaciones') }}</p>
@endif
