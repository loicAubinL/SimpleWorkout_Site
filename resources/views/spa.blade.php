@extends('layouts.app')

@section('title', __('interface.public_workouts'))

@push('scripts')
@vite('resources/js/spa.js')
@endpush

@section('content')
<div id="app"></div>
@endsection