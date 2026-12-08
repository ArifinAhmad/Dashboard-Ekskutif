<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') | Dashboard {{ $hospitalProfile['name'] }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@php
    $pageModule = request()->route('module');
    $pageSection = match (true) {
        request()->routeIs('admin.*') => 'administration',
        request()->routeIs('quality-indicators.*', 'innovations.*') => 'quality',
        in_array($pageModule, ['pelayanan']) => 'service',
        in_array($pageModule, ['farmasi', 'nonmedis', 'dapur']) => 'support',
        in_array($pageModule, ['kasir', 'keuangan']) => 'finance',
        $pageModule === 'mutu' => 'quality',
        default => 'dashboard',
    };
@endphp
<body data-session-lifetime="{{ config('session.lifetime') }}" data-login-url="{{ route('login') }}" data-page-section="{{ $pageSection }}">
<form method="POST" action="{{ route('logout') }}" data-session-logout hidden>@csrf</form>
<div id="vue-app-layout"></div>
@php
    $frontendShellPayload = array_merge($frontendShell, [
        'pageTitle' => trim($__env->yieldContent('title', 'Dashboard')),
        'csrfToken' => csrf_token(),
    ]);
@endphp
<script type="application/json" data-frontend-shell>@json($frontendShellPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
<div class="app-shell vue-shell-grid">
    <div id="vue-sidebar"></div>
    <main class="main-content min-w-0">
        <div id="vue-topbar"></div>
        <section class="page-content">@yield('content')</section>
    </main>
</div>
@if(session('status'))
<div class="success-toast" data-success-toast role="status" aria-live="polite" aria-atomic="true"><span class="success-toast-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m5 12 4 4L19 6"/></svg></span><span class="success-toast-copy"><strong>Berhasil</strong><small>{{ session('status') }}</small></span><button type="button" data-success-toast-close aria-label="Tutup notifikasi">×</button><span class="success-toast-progress" aria-hidden="true"></span></div>
@endif
<noscript><div class="alert warning m-4">JavaScript diperlukan untuk navigasi aplikasi.</div></noscript>
</body>
</html>
