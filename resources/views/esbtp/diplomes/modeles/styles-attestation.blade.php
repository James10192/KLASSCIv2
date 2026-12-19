@php
    $styles = \App\Domain\Diplomes\StylesAttestation::class;
    $presets = collect(array_keys($styles::STYLES))->mapWithKeys(fn ($key) => [$key => $styles::appliquer($type, $key, [])]);
@endphp
<details open>
    <summary>Présentation de l’attestation</summary>
    <div class="dm-choice">Style
            <x-au-select name="config[style]" label="Style" :options="$styles::STYLES" :value="$config['style'] ?? 'classique'" :placeholder-is-first-option="false" />
        </div>
    <p class="dm-muted">Changer de style conserve vos réglages. Pour reprendre la mise en page et les champs proposés, appliquez le préréglage.</p>
    <button class="btn-acasi secondary" type="button" data-dm-apply data-dm-presets="{{ $presets->toJson() }}">Appliquer le préréglage</button>
    <div class="dm-choice">Position du CEV
            <x-au-select name="config[position_cev]" label="Position du CEV" :options="['gauche'=>'À gauche','droite'=>'À droite']" :value="$config['position_cev'] ?? 'gauche'" :placeholder-is-first-option="false" />
        </div>
    <div class="dm-two">
        @foreach($styles::TEXTES as $cle => [$nom, $max])
            <label>{{ $nom }}<input name="config[{{ $cle }}]" maxlength="{{ $max }}" value="{{ $config[$cle] ?? '' }}"></label>
        @endforeach
        @foreach(['couleur_reference' => 'Référence', 'couleur_cadre' => 'Cadre', 'accent_cadre' => 'Ornement'] as $cle => $nom)
            <label>{{ $nom }}<input type="color" name="config[{{ $cle }}]" value="{{ $config[$cle] ?? $styles::COULEURS[$cle] }}"></label>
        @endforeach
    </div>
    <p class="dm-muted">Pour la lettre et le certificat, utilisez {diplome} dans le titre et laissez l’introduction vide pour citer automatiquement la direction. Les mentions complémentaires servent d’avis. Le style classique exige un texte principal. Après réorganisation des blocs, vérifiez la continuité du texte dans l’aperçu.</p>
</details>
<details>
    <summary>Cadre et filigrane</summary>
    <p class="dm-muted">Le motif s’applique aux bordures doubles. Le marquage BROUILLON reste obligatoire sur les aperçus.</p>
    <div class="dm-two">
        <div class="dm-choice">Motif du cadre
            <x-au-select name="config[motif_cadre]" label="Motif du cadre" :options="['vague'=>'Ruban ondulé','uni'=>'Double filet uni']" :value="$config['motif_cadre'] ?? 'vague'" :placeholder-is-first-option="false" />
        </div>
        @foreach(\App\Domain\Diplomes\DecorAttestation::NOMBRES as $cle => [$nom, $min, $max, $defaut])
            <label>{{ $nom }}<input type="number" required name="config[{{ $cle }}]" min="{{ $min }}" max="{{ $max }}" value="{{ $config[$cle] ?? $defaut }}"></label>
        @endforeach
        <label>Texte du filigrane<input name="config[filigrane]" maxlength="120" placeholder="Vide pour désactiver" value="{{ $config['filigrane'] ?? '' }}"></label>
        <label>Couleur du filigrane<input type="color" name="config[couleur_filigrane]" value="{{ $config['couleur_filigrane'] ?? '#334155' }}"></label>
    </div>
</details>
