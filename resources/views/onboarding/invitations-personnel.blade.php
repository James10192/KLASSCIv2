@if($invitations && $invitations->isNotEmpty())
    <h2 class="h5">Invitations en attente</h2>
    <ul class="list-unstyled">
        @foreach($invitations as $invitation)
            <li class="d-flex flex-wrap align-items-center justify-content-between gap-2 py-2 border-top">
                <div class="text-break">
                    <strong>{{ $invitation->name }}</strong> · {{ $fonctions[$invitation->fonction] }}
                    <div class="small">{{ ! $invitation->envoyee_le ? 'Envoi à reprendre' : (now()->gte($invitation->expire_le) ? 'Lien expiré' : 'En attente d’activation') }}</div>
                </div>
                <form action="{{ route('onboarding.personnel.renvoyer', $invitation->id) }}" method="post">
                    @csrf
                    <button type="submit" class="btn btn-outline-primary" aria-label="Renvoyer l’invitation à {{ $invitation->name }}">Renvoyer l’invitation</button>
                </form>
            </li>
        @endforeach
    </ul>
    @if($invitations->hasPages())
        <nav aria-label="Invitations">
            @if($invitations->previousPageUrl())<a href="{{ $invitations->previousPageUrl() }}">Précédentes</a>@endif
            @if($invitations->nextPageUrl())<a href="{{ $invitations->nextPageUrl() }}">Suivantes</a>@endif
        </nav>
    @endif
@endif
