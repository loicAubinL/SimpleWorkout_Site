@csrf

<x-champ name="name" :label="__('interface.name')" :value="$split?->name" required maxlength="255"
    :placeholder="__('interface.split_name_placeholder')" />

<x-champ name="description" type="textarea" :label="__('interface.description')" :value="$split?->description"
    maxlength="1000" rows="3" :aide="__('interface.description_hint')" />

{{-- Fichier programme JSON : masqué à la création par le responsable ($sansFichier). --}}
@unless ($sansFichier ?? false)
@if ($split?->program_path)
<div class="fichier-actuel">
    <span class="aide">
        {{ __('interface.current_file') }}
        <a href="{{ Storage::disk('public')->url($split->program_path) }}" download>{{ __('interface.download') }}</a>.
        {{ __('interface.replace_hint') }}
    </span>
    <button type="submit" form="supprimer-programme" class="bouton bouton-danger bouton-petit bouton-icone"
        aria-label="{{ __('interface.remove_file') }}" title="{{ __('interface.remove_file') }}"><x-icon name="trash-2" :size="16" /></button>
</div>
@endif

<div class="champ">
    <label for="program">{{ __('interface.program_file') }}</label>
    {{-- Zone de dépôt : l'input transparent recouvre toute la zone (clic ou glisser-déposer natifs). --}}
    <div class="champ-fichier">
        <input type="file" id="program" name="program" accept=".json,application/json"
            aria-describedby="program-aide @error('program') program-erreur @enderror"
            @error('program') aria-invalid="true" @enderror>
        <div class="zone-depot">
            <x-icon name="plus" :size="20" />
            <span>{{ __('interface.drop_file') }}</span>
            <span class="nom-fichier" data-empty="{{ __('interface.no_file_chosen') }}">{{ __('interface.no_file_chosen') }}</span>
        </div>
    </div>
    <p id="program-aide" class="aide">{{ __('interface.file_help') }}</p>
    @error('program') aria-invalid="true" aria-describedby="program-erreur" @enderror>
        <label for="program" class="bouton bouton-secondaire bouton-petit bouton-fichier">{{ __('interface.choose_file') }}</label>
        <span class="nom-fichier" data-empty="{{ __('interface.no_file_chosen') }}">{{ __('interface.no_file_chosen') }}</span>
    </div>
    @error('program')
    <p id="program-erreur" class="message-erreur" role="alert">{{ $message }}</p>
    @enderror
</div>

@push('scripts')
<script src="{{ asset('js/fichier.js') }}" defer></script>
@endpush
@endunless

<label class="case-a-cocher">
    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $split?->is_active))>
    <span><strong>{{ __('interface.is_active') }}</strong><span>{{ __('interface.is_active_hint') }}</span></span>
</label>

<label class="case-a-cocher">
    <input type="checkbox" name="is_public" value="1" @checked(old('is_public', $split?->is_public))>
    <span><strong>{{ __('interface.is_public') }}</strong><span>{{ __('interface.is_public_hint') }}</span></span>
</label>

<div class="actions">
    <button type="submit" class="bouton"><x-icon name="save" :size="18" /> {{ __('interface.save') }}</button>
    <a href="{{ $split ? route('workout-splits.show', $split) : route('workout-splits.index') }}" class="bouton bouton-fantome">{{ __('interface.cancel') }}</a>
</div>
