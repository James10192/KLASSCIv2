    <div id="rdr-resultats" aria-live="polite">
        <section class="rdr-carte">
            @if($reservations->total() === 0 && $elevesSansRdv->isNotEmpty())
                {{-- Personne n'a reserve, mais la saisie designe un eleve connu :
                     on le montre tout de suite, sans bloc vide au-dessus. --}}
                <div class="rdr-carte-tete">
                    <span><strong>Aucun rendez-vous</strong> pour « {{ $filtres['q'] }} »</span>
                </div>
                <div class="rdr-avis">
                    <i class="fas fa-user-clock"></i>
                    <span>{{ $elevesSansRdv->count() === 1 ? 'Cet élève est connu de l\'école, mais sa famille n\'a jamais réservé de créneau.' : 'Ces élèves sont connus de l\'école, mais leurs familles n\'ont jamais réservé de créneau.' }}</span>
                </div>
                @include('esbtp.rendez-vous.recherche._eleves_sans_rdv')
            @elseif($reservations->total() === 0)
                <div class="rdr-vide">
                    <i class="fas fa-magnifying-glass"></i>
                    @if($filtres['q'] !== '')
                        <h3>Aucun rendez-vous pour « {{ $filtres['q'] }} »</h3>
                        @if($eleveDesigne === true)
                            {{-- L'eleve existe et a deja reserve : ce sont les filtres qui le cachent. --}}
                            <p>Un élève répond à cette recherche et a déjà un rendez-vous, mais pas dans les filtres choisis. Remettez la période, le dossier et le statut sur « Tous ».</p>
                        @elseif($eleveDesigne === false)
                            <p>Aucun élève de l'école ne répond non plus à ce nom ou à ce numéro. Vérifiez l'orthographe, ou cherchez par téléphone ou par référence du dossier.</p>
                        @else
                            <p>Vérifiez l'orthographe, cherchez par téléphone ou par référence, ou élargissez les filtres à « Tous ». Une famille qui n'a jamais réservé n'apparaît pas ici.</p>
                        @endif
                    @else
                        <h3>Aucun rendez-vous pour ces filtres</h3>
                        <p>Changez la période ou le statut pour voir d'autres rendez-vous.</p>
                    @endif
                </div>
            @else
                <div class="rdr-carte-tete">
                    <span><strong>{{ number_format($reservations->total(), 0, ',', ' ') }}</strong> rendez-vous{{ $filtres['q'] !== '' ? ' pour « '.$filtres['q'].' »' : '' }}</span>
                </div>
                @if($approchant)
                    <div class="rdr-avis">
                        <i class="fas fa-circle-info"></i>
                        <span>Aucun nom ne correspond exactement : voici les orthographes voisines. Vérifiez la date de naissance ou le téléphone avant de confondre deux familles.</span>
                    </div>
                @endif
                <ul class="rdr-lignes" id="rdr-lignes">
                    @foreach($reservations as $resa)
                        @include('esbtp.rendez-vous.recherche._ligne')
                    @endforeach
                </ul>
                <x-liste-infinie :paginateur="$reservations" cible="#rdr-lignes" libelle="rendez-vous"
                                 :url="route('esbtp.rendez-vous.recherche')" />
                @if($elevesSansRdv->isNotEmpty())
                    <div class="rdr-sous-tete">
                        <i class="fas fa-user-clock"></i>
                        <span><strong>{{ $elevesSansRdv->count() === 1 ? 'Élève connu, sans rendez-vous' : 'Élèves connus, sans rendez-vous' }}</strong> — la famille n'a pas encore réservé.</span>
                    </div>
                    @include('esbtp.rendez-vous.recherche._eleves_sans_rdv')
                @endif
            @endif
        </section>
    </div>
