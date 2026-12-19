@php
    $styles = \App\Domain\Diplomes\StylesAttestation::class;
@endphp
<details open>
    <summary>Présentation de l’attestation</summary>
    <label>Style
        <select name="config[style]">
            @foreach($styles::STYLES as $cle => $libelle)
                <option value="{{ $cle }}" data-dm-preset="{{ json_encode($styles::appliquer($type, $cle, [])) }}"
                        @selected(($config['style'] ?? 'classique') === $cle)>{{ $libelle }}</option>
            @endforeach
        </select>
    </label>
    <p class="dm-muted">Changer de style conserve vos réglages. Pour reprendre la mise en page et les champs proposés, appliquez le préréglage.</p>
    <button class="btn-acasi secondary" type="button" data-dm-apply>Appliquer le préréglage</button>
    <label>Position du CEV
        <select name="config[position_cev]">
            <option value="gauche">À gauche</option>
            <option value="droite" @selected(($config['position_cev'] ?? '') === 'droite')>À droite</option>
        </select>
    </label>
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
