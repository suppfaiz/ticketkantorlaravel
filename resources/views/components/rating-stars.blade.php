@props(['rating'])

@php
    $score = max(0, min(5, (float) $rating));
    $spokenScore = rtrim(rtrim(number_format($score, 1, ',', ''), '0'), ',');
@endphp

<span {{ $attributes->class(['relative inline-block shrink-0 whitespace-nowrap leading-none tracking-wide text-slate-300']) }}
    role="img" aria-label="{{ $spokenScore }} dari 5 bintang">
    <span aria-hidden="true">★★★★★</span>
    <span aria-hidden="true" class="absolute inset-y-0 left-0 overflow-hidden whitespace-nowrap text-amber-500"
        style="width: {{ $score * 20 }}%">★★★★★</span>
</span>
