@props([
    'href',
    'label' => 'Volver',
])

<a href="{{ $href }}" {{ $attributes->class(['btn', 'btn-outline-secondary', 'sigecom-back-link']) }}>
    <i class="bi bi-arrow-left" aria-hidden="true"></i>
    <span>{{ $label }}</span>
</a>
