@props(['direction' => 'ne'])
<svg {{ $attributes->class('arrow-icon') }} viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="{{ $direction === 'se' ? 'M6 6l12 12M18 8v10H8' : 'M6 18 18 6M8 6h10v10' }}"/></svg>
