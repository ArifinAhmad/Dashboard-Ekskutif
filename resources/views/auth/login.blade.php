<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk | Dashboard {{ $hospitalProfile['name'] }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="login-body">
<div data-login-vue-root><main class="login-panel"><form method="POST" action="{{ route('login.store') }}" class="login-card">@csrf<h1>Masuk ke Dashboard</h1><p>Gunakan akun resmi {{ $hospitalProfile['name'] }}.</p>@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif<label>Email<input type="email" name="email" value="{{ old('email') }}" required autocomplete="username"></label><label>Password<input type="password" name="password" required autocomplete="current-password"></label><label class="remember-option"><input type="checkbox" name="remember" value="1" @checked(old('remember'))><span><strong>Ingat Saya</strong></span></label><button class="button primary" type="submit">Masuk</button></form></main></div>
@php
$loginInitialState = [
    'csrf' => csrf_token(),
    'loginUrl' => route('login.store'),
    'logoUrl' => $applicationLogoUrl,
    'hospital' => $hospitalProfile,
    'email' => old('email', ''),
    'remember' => (bool) old('remember', false),
    'errors' => $errors->all(),
];
@endphp
<script type="application/json" data-login-initial-state>@json($loginInitialState, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
</body>
</html>
