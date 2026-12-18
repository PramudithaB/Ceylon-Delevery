@props(['title' => 'Ceylon AG | Parcel Delivery & Tracking', 'description' => 'Track your Ceylon AG parcel with your Order ID or Waybill ID and follow every step of its delivery.', 'robots' => null])
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }}</title>
    <meta name="description" content="{{ $description }}">
    @if($robots)<meta name="robots" content="{{ $robots }}">@endif
    <meta name="theme-color" content="#14532d">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:image" content="{{ asset('images/brand/ceylon-ag-logo-192.jpg') }}">
    <link rel="icon" type="image/jpeg" href="{{ asset('images/brand/ceylon-ag-logo-96.jpg') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/brand/ceylon-ag-logo-192.jpg') }}">
    @vite(['resources/css/app.css', 'resources/css/public.css', 'resources/js/app.js'])
</head>
<body class="public-body" id="top">
<a class="visually-hidden-focusable skip-link" href="#main">Skip to content</a>
<x-public.navbar />
<main id="main">
    {{ $slot }}
</main>
<x-public.footer />
</body>
</html>
