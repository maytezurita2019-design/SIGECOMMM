@php
 $seccion=$seccion??'inicio';
 $titulos=['solicitar'=>'Solicitar vale','solicitudes'=>'Mis solicitudes','vales'=>'Mis vales','cargas'=>'Reportar carga','consumos'=>'Mis consumos','perfil'=>'Mi perfil'];
@endphp
<header class="driver-internal-heading"><div class="d-flex flex-column align-items-start gap-2"><x-navigation.back-link :href="route('conductor.inicio')" label="Volver a mi bandeja" /><h1>{{ $tituloConductor??($titulos[$seccion]??'Mi bandeja') }}</h1></div></header>
