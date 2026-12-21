@extends('layouts.app')

@php
    $activeTab = activeAdminTab();
@endphp

@if($activeTab === 'erapor')
    @push('styles')
        <style>
            :root {
                --navy: #741212;
                --navy-light: #8B1A1A;
                --navy-dark: #580D0D;
            }
            .admin-tab-button.active {
                background: #741212;
                border-color: #741212;
                color: #fff;
            }
            .admin-tab-button.active .tab-icon {
                color: #fff;
            }
        </style>
    @endpush
@endif

@section('sidebar')
    @include('admin.partials.sidebar', ['tab' => $activeTab])
@endsection

@section('after_topbar')
    @include('components.admin-tabs')
@endsection
