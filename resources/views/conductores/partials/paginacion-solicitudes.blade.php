@if ($paginator->hasPages())
    <nav aria-label="{{ $etiquetaPaginacion ?? 'Páginas de solicitudes' }}">
        <ul class="pagination mb-0">
            @if ($paginator->onFirstPage())
                <li class="page-item disabled"><span class="page-link" aria-disabled="true">Anterior</span></li>
            @else
                <li class="page-item"><a class="page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev">Anterior</a></li>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <li class="page-item disabled"><span class="page-link">{{ $element }}</span></li>
                @else
                    @foreach ($element as $pagina => $url)
                        @if ($pagina === $paginator->currentPage())
                            <li class="page-item active"><span class="page-link" aria-current="page">{{ $pagina }}</span></li>
                        @else
                            <li class="page-item"><a class="page-link" href="{{ $url }}">{{ $pagina }}</a></li>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <li class="page-item"><a class="page-link" href="{{ $paginator->nextPageUrl() }}" rel="next">Siguiente</a></li>
            @else
                <li class="page-item disabled"><span class="page-link" aria-disabled="true">Siguiente</span></li>
            @endif
        </ul>
    </nav>
@endif
