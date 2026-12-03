@extends('layouts.app')
@section('title', $code)
@section('content')
<div class="page-heading"><div><span class="eyebrow">INPUT MUTU</span><h1>{{ $title }}</h1><p>Halaman input khusus {{ $code }} telah dipisahkan dari modul mutu lainnya.</p></div><span class="status ok">{{ $code }}</span></div>
<section class="panel quality-placeholder"><div class="quality-placeholder-icon">{{ $code }}</div><h2>Modul {{ $code }}</h2><p>Struktur halaman sudah tersedia sebagai submenu terpisah. Kolom input akan ditambahkan setelah definisi data {{ $code }} ditetapkan.</p></section>
@endsection
