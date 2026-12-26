@props(['title' => null, 'brand' => null, 'bodyClass' => ''])

@php
    // A teacher / institute site shows only its own name, logo and colours.
    $site = app(\App\Tenancy\CurrentTeacher::class)->get();
    $theme = \App\Support\Theme::for($site);
    $icon = $site ? ($site->logoUrl() ?? $site->photoUrl()) : asset('images/nexora-icon.png');
    if ($site && ! $icon) {
        // No logo: the site's initials on its colour.
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="14" fill="'.$theme->main.'"/>'
            .'<text x="32" y="42" font-family="Arial,sans-serif" font-size="26" font-weight="700" fill="#fff" text-anchor="middle">'.e($site->initials()).'</text></svg>';
        $icon = 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="{{ $site ? $theme->sidebar : '#7f1d1d' }}">
    @if ($site)
        <link rel="icon" href="{{ $icon }}">
        <link rel="apple-touch-icon" href="{{ $icon }}">
    @else
        <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
        <link rel="apple-touch-icon" href="{{ $icon }}">
    @endif
    <title>{{ $title ? $title.' · ' : '' }}{{ $brand ?? $site?->display_name ?? config('app.name') }}</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|noto-sans-sinhala:400,500,600,700|noto-sans-tamil:400,500,600,700&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if ($site)
        <style>:root { {{ $theme->css() }} }</style>
    @endif
</head>
<body {{ $attributes->merge(['class' => 'h-full '.$bodyClass]) }}>
    {{ $slot }}
</body>
</html>
