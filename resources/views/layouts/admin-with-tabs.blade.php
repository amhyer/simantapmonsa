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
            .main .card {
                border-radius: 12px;
                overflow: hidden;
                border: 1px solid #E4E7EC;
            }
            .main .card > .card-header {
                background: linear-gradient(90deg, #741212, #8B1A1A);
                color: #fff;
                border-bottom: none;
            }
            .main .card > .card-header h3,
            .main .card > .card-header h4,
            .main .card > .card-header i {
                color: #fff !important;
            }
            .main .card > .card-header .tag-mut {
                background: rgba(255, 255, 255, 0.2);
                color: #fff;
            }
            .admin-tab-button.active {
                background: #741212 !important;
                border-color: #741212 !important;
                color: #fff !important;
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
