@props(['title' => null])
@php
    use App\Support\Asset;
    use App\Support\Branding;
@endphp
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $title ? $title.' - ' : '' }}{{ Branding::name() }}</title>
<link rel="preload" href="{{ asset('fonts/noto-kufi-arabic/NotoKufiArabic-arabic.woff2') }}" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ Asset::url(app()->getLocale() === 'ar' ? 'lib/bootstrap/dist/css/bootstrap.rtl.min.css' : 'lib/bootstrap/dist/css/bootstrap.min.css') }}">
<link rel="stylesheet" href="{{ Asset::url('css/site.css') }}">
<link rel="manifest" href="{{ route('manifest') }}">
<meta name="theme-color" content="#f5f4f0">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="{{ Branding::name() }}">
<link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">
