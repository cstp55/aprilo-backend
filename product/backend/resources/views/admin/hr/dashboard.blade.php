@extends('admin.layout')

@section('title', 'HR Operations Dashboard - Aprilo HR')

@section('content')
    <div
        id="aprilo-hr-app"
        data-api-base="{{ url('/admin/hr/api') }}"
        data-csrf="{{ csrf_token() }}"
        data-initial-tab="{{ $activeSection ?? request('tab', 'overview') }}"
        data-hr-base="{{ url('/admin/hr') }}"
    >
        <!-- Graceful SSR fallback & accessibility heading while Vue 3 mounts -->
        <div style="padding: 16px 0;">
            <h1 style="margin: 0; font-family: 'Outfit', sans-serif;">HR Operations Dashboard</h1>
            <p class="help">Loading interactive Vue 3 HR Operations workspace for {{ $organization->name }}...</p>
        </div>
    </div>

    @vite(['resources/js/hr/main.js'])
@endsection
