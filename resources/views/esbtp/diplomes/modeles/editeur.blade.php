@php
    $types = \App\Domain\Diplomes\ModeleDiplome::TYPES;
    $blocs = \App\Domain\Diplomes\ConfigurationModele::blocs($type);
    $champs = \App\Domain\Diplomes\ConfigurationModele::champs($type);
    $polices = \App\Domain\Diplomes\ConfigurationModele::POLICES;
    $logoInstance = $logoEcole && \App\Helpers\SettingsHelper::resolveLogoPath()
        ? (\App\Helpers\SettingsHelper::resolveLogoBase64()['data_uri'] ?? null) : null;
    $ancienne = $source?->publie_le && !$source->actif;
@endphp
<nav class="dm-tabs" aria-label="Type de document">
    @foreach($types as $cle => $nom)
        <a data-dm-link aria-label="{{ $nom }}" href="{{ route('esbtp.diplomes.modeles.index', ['type' => $cle]) }}" @if($type === $cle) aria-current="page" @endif>
            <span class="dm-long"><i class="fas {{ ['diplome'=>'fa-graduation-cap','authenticite'=>'fa-shield-alt','pv'=>'fa-gavel'][$cle] ?? 'fa-file-alt' }}" aria-hidden="true"></i>{{ $nom }}</span>
            <span class="dm-short">{{ ['diplome'=>'Diplôme','authenticite'=>'Authenticité','pv'=>'PV de jury'][$cle] ?? $nom }}</span>
        </a>
    @endforeach
</nav>
<div class="dm-grid">
    <aside class="dm-side">
        <section class="main-card" id="dm-preview">
            <h2><i class="fas fa-file-pdf" aria-hidden="true"></i>Aperçu sur données fictives</h2>
            <div class="dm-muted"><span id="dm-paper">{{ $config['format'] === 'Letter' ? 'Lettre US' : $config['format'] }} · {{ $config['orientation'] === 'portrait' ? 'Portrait' : 'Paysage' }}</span> · {{ $source ? 'Version '.$source->version : 'Sans version' }}</div>
            @if($source)
                <div class="dm-actions">
                    <form id="dm-view" action="{{ route('esbtp.diplomes.modeles.apercu', $source) }}" method="post" target="_blank">
                        @csrf
                        <button class="btn-acasi secondary"><i class="fas fa-eye" aria-hidden="true"></i> Voir l’aperçu</button>
                        @if($type !== 'pv' && \App\Domain\Diplomes\SimulationCev::disponible())
                            @can('diplomes.view')
                                <button name="simulation" class="btn-acasi secondary"><i class="fas fa-qrcode" aria-hidden="true"></i> Simuler le CEV</button>
                                <a class="btn-acasi secondary" id="dm-simulation" target="_blank" rel="noopener" hidden><i class="fas fa-external-link-alt" aria-hidden="true"></i> Vérifier le CEV fictif (30 min)</a>
                            @endcan
                        @endif
                    </form>
                    @unless($source->publie_le)
                        <form id="dm-publish" action="{{ route('esbtp.diplomes.modeles.publier', $source) }}" method="post">
                            @csrf
                            <button class="btn-acasi primary" @disabled(!$source->apercu_le)>Publier la version {{ $source->version }}</button>
                        </form>
                    @endunless
                    <a class="btn-acasi secondary" id="dm-open" download="apercu-lmd.pdf" hidden><i class="fas fa-download" aria-hidden="true"></i> Télécharger le PDF</a>
                </div>
            @endif
            <div id="dm-confirm" class="dm-result" role="region" aria-label="Confirmer l’action" hidden>
                <strong id="dm-question"></strong>
                <div class="dm-actions">
                    <button type="button" id="dm-cancel" class="btn-acasi secondary">Annuler</button>
                    <button type="button" id="dm-accept" class="btn-acasi primary">Confirmer</button>
                </div>
            </div>
            <div id="dm-empty" class="dm-empty dm-muted">
                <div class="dm-sheet" aria-hidden="true" data-border="{{ $config['bordure'] }}" data-format="{{ $config['format'] }}" data-orientation="{{ $config['orientation'] }}">
                    <div class="dm-letterhead" data-position="{{ $config['position_logo'] ?? 'left' }}">
                        @if($logoInstance)
                            <img alt="" @if($source || isset($config['logo'])) hidden @endif>
                        @endif
                        <div>
                            <strong data-dm-text="etablissement">{{ $config['etablissement'] }}</strong>
                            <small data-dm-text="entete">{{ $config['entete'] ?? '' }}</small>
                        </div>
                    </div>
                    <b data-dm-text="titre">{{ $config['titre'] }}</b>
                    <div class="dm-body-text" data-dm-text="texte">{{ $config['texte'] ?? '' }}</div>
                    <span class="dm-lines"></span>
                    <span class="dm-signer" data-dm-text="fonction">{{ $config['fonction'] ?? '' }}</span>
                </div>
                <div><strong>Maquette indicative</strong>
                    <div id="dm-hint">{{ $source ? 'Affichez l’aperçu pour contrôler les textes et les marges.' : 'Enregistrez un brouillon pour vérifier le rendu du document.' }}</div>
                </div>
            </div>
            <section id="dm-frame" aria-label="Aperçu PDF du brouillon" hidden>
                <div class="dm-actions">
                    <button type="button" id="dm-prev" class="btn-acasi secondary">Précédente</button>
                    <span id="dm-page" aria-live="polite"></span>
                    <button type="button" id="dm-next" class="btn-acasi secondary">Suivante</button>
                    <button type="button" id="dm-expand" class="btn-acasi secondary"><i class="fas fa-expand" aria-hidden="true"></i> Plein écran</button>
                </div>
                <canvas role="img" aria-label="Brouillon PDF"></canvas>
            </section>
        </section>
    </aside>
    <section class="main-card">
        <h2><i class="fas fa-sliders-h" aria-hidden="true"></i>Réglages du modèle</h2>
        <div class="dm-muted">
            {{ $source ? 'Version '.$source->version : 'Nouveau modèle' }}
            · {{ $publication ? 'Version '.$publication.' en service' : 'Aucune publication' }}
        </div>
        @if($ancienne)
            <p class="dm-muted">Pour revenir à cette version, enregistrez une copie, vérifiez son aperçu puis publiez-la.</p>
        @endif
        <form id="dm-form" action="{{ route('esbtp.diplomes.modeles.store') }}" method="post" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="type" value="{{ $type }}">
            <input type="hidden" name="source_id" value="{{ $source?->id }}">
            <div class="dm-actions">
                <button class="btn-acasi primary" type="submit" value="voir"><i class="fas fa-file-pdf"></i> Enregistrer et prévisualiser</button>
                <button class="btn-acasi secondary" type="submit" value="sauver">{{ $ancienne ? 'Créer une copie' : 'Enregistrer le brouillon' }}</button>
            </div>
            @include('esbtp.diplomes.modeles.identite')
            <nav class="dm-jump" aria-label="Accès direct aux réglages">
                <button type="button" data-dm-jump="dm-copy">Textes</button>
                <button type="button" data-dm-jump="dm-sign">Signature</button>
                <button type="button" data-dm-jump="dm-format">Format</button>
                <button type="button" data-dm-jump="dm-history">Historique</button>
            </nav>
            @if($type !== 'pv')
                @include('esbtp.diplomes.modeles.styles-attestation')
            @endif
            <details open>
                <summary id="dm-copy">Établissement et textes</summary>
                <label>Établissement *<textarea rows="2" name="config[etablissement]" maxlength="140">{{ $config['etablissement'] }}</textarea></label>
                <label>Titre *<input name="config[titre]" value="{{ $config['titre'] }}" maxlength="100"></label>
                @foreach(['entete' => ['Sous-titre sous le nom de l’établissement', 200], 'texte' => [$type === 'pv' ? 'Texte principal *' : 'Introduction ou texte principal', 480], 'mentions' => ['Mentions complémentaires', 280], 'pied' => ['Pied de page', 230]] as $cle => [$nom,$max])
                    <label>{{ $nom }}<textarea name="config[{{ $cle }}]" rows="{{ $cle === 'texte' ? 3 : 2 }}" maxlength="{{ $max }}">{{ $config[$cle] ?? '' }}</textarea></label>
                @endforeach
                <p class="dm-muted">Texte brut uniquement. Les champs marqués * sont requis pour publier.</p>
            </details>
            <details open>
                <summary id="dm-sign">Signataires et images privées</summary>
                <div class="dm-two">
                    @foreach(['signataire' => 'Nom du signataire *','fonction' => 'Fonction *','cosignataire' => 'Second signataire','fonction_secondaire' => 'Seconde fonction'] as $cle => $nom)
                        <label>{{ $nom }}<input name="config[{{ $cle }}]" value="{{ $config[$cle] ?? '' }}" maxlength="95"></label>
                    @endforeach
                </div>
                <div class="dm-two">
                    <div class="dm-choice">Position du logo
                        <x-au-select name="config[position_logo]" label="Position du logo" :options="['left'=>'À gauche','center'=>'Au-dessus du nom','right'=>'À droite']" :value="$config['position_logo'] ?? 'left'" :placeholder-is-first-option="false" />
                    </div>
                    @foreach(\App\Domain\Diplomes\IdentiteModele::TAILLES as $cle => [$min, $max])
                        <label>{{ $cle === 'hauteur_logo' ? 'Hauteur maximale du logo' : 'Hauteur maximale de la signature' }} (px)
                            <input type="number" name="config[{{ $cle }}]" min="{{ $min }}" max="{{ $max }}" value="{{ $config[$cle] ?? $identite[$cle] }}">
                        </label>
                    @endforeach
                </div>
                @if($logoEcole)
                    <label><input type="checkbox" name="import_logo" value="1" @checked(!$source && !isset($config['logo']))> Importer le logo de l’établissement</label>
                @endif
                @if($signatureEcole)
                    <label><input type="checkbox" name="import_signature" value="1"> Importer la signature de direction pour les originaux</label>
                @endif
                <p class="dm-muted">Un fichier ajouté ci-dessous remplace celui des paramètres.</p>
                @foreach(\App\Domain\Diplomes\ImagesModele::CHAMPS as $cle => $nom)
                    <label>{{ $nom }} {{ isset($config[$cle]) ? '· image enregistrée' : '' }}
                        <input type="file" name="{{ $cle }}" accept="image/png,image/jpeg">
                    </label>
                    @isset($config[$cle])<label><input type="checkbox" name="retirer_{{ $cle }}" value="1"> Retirer cette image de la prochaine version</label>@endisset
                @endforeach
                <p class="dm-muted">PNG ou JPEG, 1,5 Mo et 1 800 × 1 800 pixels maximum. Le cachet et la signature sont réservés aux originaux.</p>
            </details>
            <details>
                <summary id="dm-format">Format et identité visuelle</summary>
                <div class="dm-two">
                    @foreach(['format'=>['Format', ['A4'=>'A4', 'Letter'=>'Lettre US']], 'orientation'=>['Orientation', ['portrait'=>'Portrait','landscape'=>'Paysage']], 'bordure'=>['Bordure', ['none'=>'Aucune','solid'=>'Simple','double'=>'Double']], 'police'=>['Police', array_combine($polices,$polices)]] as $cle => [$nom,$options])
                        <div class="dm-choice">{{ $nom }}
                            <x-au-select :name="'config['.$cle.']'" :label="$nom" :options="$options" :value="$config[$cle]" :placeholder-is-first-option="false" />
                        </div>
                    @endforeach
                    @foreach(['taille'=>['Corps (pt)',9,14], 'marge'=>['Marges (mm)',10,28], 'espacement'=>['Entre les blocs (mm)',2,10]] as $cle=>[$nom,$min,$max])
                        <label>{{ $nom }}<input type="number" name="config[{{ $cle }}]" required min="{{ $min }}" max="{{ $max }}" value="{{ $config[$cle] }}"></label>
                    @endforeach
                    <label>Couleur des titres<input type="color" name="config[couleur]" value="{{ $config['couleur'] }}"></label>
                    <label>Couleur du texte<input type="color" name="config[encre]" value="{{ $config['encre'] }}"></label>
                </div>
            </details>
            <details>
                <summary>Ordre des blocs et champs visibles</summary>
                <div class="dm-two">
                    @foreach($champs as $cle => $libelle)
                        <label><input name="config[champs][]" type="checkbox" value="{{ $cle }}" @checked(in_array($cle, $config['champs'], true))> {{ $libelle }}</label>
                    @endforeach
                </div>
                <div id="dm-order">
                    @foreach($config['blocs'] as $cle)
                        <div class="dm-order">
                            <input type="hidden" name="config[blocs][]" value="{{ $cle }}">
                            <span>{{ $blocs[$cle] }}</span>
                            <div>
                                <button type="button" data-dm-move="-1" aria-label="Monter {{ $blocs[$cle] }}" @disabled($loop->first)>↑</button>
                                <button type="button" data-dm-move="1" aria-label="Descendre {{ $blocs[$cle] }}" @disabled($loop->last)>↓</button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </details>
            @if($type !== 'pv')
                <details>
                    <summary>Numérotation des originaux</summary>
                    <label>Format de référence *<input name="config[numerotation]" maxlength="60" required value="{{ $config['numerotation'] }}"></label>
                    <p class="dm-muted">Conservez {TYPE}, {ANNEE} et {NUM}. Exemple avec le format standard : {{ $type === 'diplome' ? 'DIP' : 'AUT' }}-2026-000001.</p>
                </details>
            @else
                <input type="hidden" name="config[numerotation]" value="{{ $config['numerotation'] }}">
                <p class="dm-muted">Le PV conserve la référence de la session du jury.</p>
            @endif
        </form>
    </section>
    <section class="main-card dm-archive">
        <h2>Historique des versions</h2>
        <div id="dm-history" tabindex="-1">@include('esbtp.diplomes.modeles.historique')</div>
        @if($versions->hasMorePages())
            <a class="btn-acasi secondary" style="margin-top:12px" id="dm-more" href="{{ route('esbtp.diplomes.modeles.index', ['type'=>$type,'cursor'=>$versions->nextCursor()->encode()]) }}" data-url="{{ $versions->nextPageUrl() }}">Charger plus</a>
        @endif
    </section>
</div>
