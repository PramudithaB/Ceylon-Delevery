{{--
    Public homepage. Each section is its own partial in resources/views/public/home/:
    add or reorder sections here (e.g. Services, Announcements) without touching the others.
--}}
<x-public.layout>
    @include('public.home.hero')
    @include('public.home.tracking')
    @include('public.home.how-it-works')
    @include('public.home.why')
    @include('public.home.about')
    @include('public.home.contact')
</x-public.layout>
