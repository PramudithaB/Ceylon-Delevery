@props(['eyebrow' => null, 'title', 'center' => true, 'light' => false, 'id' => null])
<div {{ $attributes->class(['section-heading mb-4 mb-lg-5', 'text-center mx-auto' => $center]) }}>
    @if($eyebrow)<span @class(['section-eyebrow', 'section-eyebrow-light' => $light])>{{ $eyebrow }}</span>@endif
    <h2 @if($id) id="{{ $id }}" @endif @class(['pub-section-title', 'text-white' => $light])>{{ $title }}</h2>
    @if($slot->isNotEmpty())<p @class(['section-lead', 'text-white-50' => $light])>{{ $slot }}</p>@endif
</div>
