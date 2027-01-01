{{-- Le montant annulable reste disponible pour le crédit. Seule la sortie de caisse est plafonnée. --}}
<p role="status" class="small my-2" x-cloak x-show="{{ $choix }} === 'refund'"
   data-url="{{ route('esbtp.paiements.avoir.plafond', $paiement) }}"
   x-init="$watch('{{ $choix }}', async nature => {
       if (nature !== 'refund') return;
       plafondSortie = 0;
       $el.textContent = 'Vérification du solde…';
       try {
           const rep = await fetch($el.dataset.url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
           if (!rep.ok) throw new Error();
           const { maximum } = await rep.json();
           if (!Number.isFinite(maximum)) throw new Error();
           plafondSortie = maximum;
           if ({{ $choix }} === 'refund' && {{ $champMontant }} > maximum) {{ $champMontant }} = maximum || '';
           $el.textContent = 'Maximum remboursable après frais et reliquats : ' + maximum.toLocaleString('fr-FR') + ' FCFA.';
       } catch {
           $el.textContent = 'Solde indisponible. Fermez et rouvrez la fenêtre pour réessayer.';
       }
   })"></p>
