<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'Dashboard') - {{ config('app.name', 'Admin') }}</title>

    <link rel="icon" type="image/svg+xml" href="{{ asset('admin/images/sawit.svg') }}">
    <link href="{{ asset('admin/css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('admin/css/metismenu.min.css') }}" rel="stylesheet">
    <link href="{{ asset('admin/css/icons.css') }}" rel="stylesheet">
    <link href="{{ asset('admin/css/style.css') }}" rel="stylesheet">
    <link href="{{ asset('admin/css/sawit.css') }}" rel="stylesheet">
    @stack('styles')
</head>
<body>
<div id="wrapper">
    <div class="topbar">
        <div class="topbar-left">
            <a href="{{ route('dashboard') }}" class="logo sawit-top-brand" aria-label="Identifikasi Sawit">
                <img src="{{ asset('admin/images/sawit.svg') }}" alt="" width="36" height="36">
                <span class="logo-light">Identifikasi Sawit</span>
            </a>
        </div>

        <nav class="navbar-custom">
            <ul class="navbar-right list-inline float-right mb-0">
                <li class="dropdown notification-list list-inline-item">
                    <a class="dropdown-toggle nav-link nav-user" data-toggle="dropdown" href="#" role="button">
                        {{ auth()->user()->name }} <small class="badge badge-light">{{ auth()->user()->role }}</small>
                    </a>
                    <div class="dropdown-menu dropdown-menu-right profile-dropdown">
                        <form action="{{ route('logout') }}" method="POST">
                            @csrf
                            <button class="dropdown-item text-danger" type="submit">
                                <i class="mdi mdi-power text-danger"></i> Keluar
                            </button>
                        </form>
                    </div>
                </li>
            </ul>

            <ul class="list-inline menu-left mb-0">
                <li class="float-left">
                    <button class="button-menu-mobile open-left waves-effect" type="button">
                        <i class="mdi mdi-menu"></i>
                    </button>
                </li>
            </ul>
        </nav>
    </div>

    <div class="left side-menu">
        <div class="slimscroll-menu" id="remove-scroll">
            <a href="{{ route('dashboard') }}" class="sawit-side-brand" aria-label="Identifikasi Sawit, beranda">
                <img src="{{ asset('admin/images/sawit.svg') }}" alt="" width="38" height="38">
                <span><strong>Identifikasi Sawit</strong><small>Kelapa sawit</small></span>
            </a>
            <div id="sidebar-menu">
                <ul class="metismenu" id="side-menu">
                    <li class="menu-title">Ruang kerja</li>
                    @foreach(['dashboard'=>['Dashboard','mdi-view-dashboard'], 'identifications.index'=>['Identifikasi & Riwayat','mdi-camera']] as $route => $menu)
                    <li><a href="{{ route($route) }}" class="waves-effect {{ request()->routeIs($route === 'dashboard' ? 'dashboard' : 'identifications.*') ? 'active' : '' }}"><i class="mdi {{ $menu[1] }}"></i><span>{{ $menu[0] }}</span></a></li>
                    @endforeach
                    @if(auth()->user()->role === 'admin')
                    <li class="menu-title">Administrasi</li>
                    @foreach(['petani.index'=>['Akun Petani','mdi-account-multiple','petani.*'], 'disorders.index'=>['Kategori Gangguan','mdi-format-list-bulleted','disorders.*'], 'dataset.index'=>['Dataset Citra','mdi-folder-image','dataset.*'], 'model.index'=>['Model & Evaluasi','mdi-chart-bar','model.*']] as $route => $menu)
                    <li><a href="{{ route($route) }}" class="waves-effect {{ request()->routeIs($menu[2]) ? 'active' : '' }}"><i class="mdi {{ $menu[1] }}"></i><span>{{ $menu[0] }}</span></a></li>
                    @endforeach
                    @endif
                </ul>
            </div>
            <div class="clearfix"></div>
        </div>
    </div>

    <div class="content-page">
        <div class="content">
            <div class="container-fluid">
                <div class="page-title-box">
                    <div class="row align-items-center">
                        <div class="col-sm-6">
                            <h4 class="page-title">@yield('title', 'Dashboard')</h4>
                            @hasSection('description')
                                <ol class="breadcrumb">
                                    <li class="breadcrumb-item active">@yield('description')</li>
                                </ol>
                            @endif
                        </div>
                        <div class="col-sm-6">
                            <div class="float-right d-none d-md-block">@yield('action')</div>
                        </div>
                    </div>
                </div>

                @yield('content')
            </div>
        </div>
    </div>
</div>

<script src="{{ asset('admin/js/jquery.min.js') }}"></script>
<script src="{{ asset('admin/js/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset('admin/js/metismenu.min.js') }}"></script>
<script src="{{ asset('admin/js/jquery.slimscroll.js') }}"></script>
<script src="{{ asset('admin/js/waves.min.js') }}"></script>
<script src="{{ asset('admin/js/app.js') }}"></script>
@stack('scripts')
</body>
</html>


