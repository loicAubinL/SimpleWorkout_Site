@extends('layouts.app')

@section('title', __('interface.edit_title'))

@section('content')
<a href="{{ route('workout-splits.show', $split) }}" class="fil"><x-icon name="arrow-left" :size="16" /> {{ $split->name }}</a>
<div class="entete-page">
    <div>
        <h1>{{ __('interface.edit_title') }}</h1>
    </div>
</div>

<form method="post" action="{{ route('workout-splits.update', $split) }}" class="formulaire carte" enctype="multipart/form-data">
    @method('PATCH')
    @include('workout-splits._form')
</form>

{{-- Formulaire séparé (un <form> ne s'imbrique pas) : le bouton de _form le déclenche via form="supprimer-programme". --}}
@if ($split->program_path)
<form id="supprimer-programme" method="post"
    action="{{ route('workout-splits.program.destroy', $split) }}"
    data-confirm="{{ __('interface.confirm_remove_file') }}"
    onsubmit="return confirm(this.dataset.confirm)">
    @csrf
    @method('DELETE')
</form>
@endif
@endsection
