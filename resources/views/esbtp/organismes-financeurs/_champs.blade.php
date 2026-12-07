@php($o = $organisme ?? null)
<div class="row g-3">
    @if(!$o)
        <div class="col-md-6"><label class="form-label" for="of-code">Code stable</label><input id="of-code" class="form-control" name="code" value="{{ old('code') }}" required maxlength="80" pattern="[a-z0-9]+([_-][a-z0-9]+)*"><small class="text-muted">Proposé d’après le nom. Non modifiable ensuite.</small></div>
    @else
        <div class="col-md-6"><span class="form-label d-block">Code stable</span><strong>{{ $o->code }}</strong></div>
    @endif
    @foreach(['nom'=>'Nom','categorie'=>'Catégorie','email'=>'E-mail','telephone'=>'Téléphone','adresse'=>'Adresse','responsable'=>'Responsable'] as $champ => $label)
        <div class="col-md-6"><label class="form-label" for="of-{{ $o?->id ?? 'new' }}-{{ $champ }}">{{ $label }}</label><input id="of-{{ $o?->id ?? 'new' }}-{{ $champ }}" class="form-control" name="{{ $champ }}" type="{{ $champ === 'email' ? 'email' : 'text' }}" value="{{ $o ? $o->{$champ} : old($champ) }}" maxlength="{{ $champ === 'nom' ? 180 : ($champ === 'categorie' ? 120 : 255) }}" @required($champ === 'nom')></div>
    @endforeach
    <div class="col-12"><label class="form-label" for="of-{{ $o?->id ?? 'new' }}-observations">Observations</label><textarea id="of-{{ $o?->id ?? 'new' }}-observations" class="form-control" name="observations" rows="2" maxlength="10000">{{ $o ? $o->observations : old('observations') }}</textarea></div>
</div>
