@extends('layouts.app')
@section('title', 'Log Aktivitas & Error')
@section('content')
<div data-admin-activity-logs-vue-root><div class="vue-mount-fallback"><strong>Memuat Log Aktivitas & Error...</strong></div></div>
<script type="application/json" data-admin-activity-logs-initial-state>@json($activityLogsInitialState, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
@endsection
