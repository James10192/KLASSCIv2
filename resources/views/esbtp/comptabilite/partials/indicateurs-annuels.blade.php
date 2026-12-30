{{-- Lecture du périmètre filtré --}}
<div class="af-kpis">
    <a class="af-kpi" :href="d.liensRapprochement.classes">
        <span class="af-kpi-l">Frais souscrits</span>
        <span class="af-kpi-v af-num"><b x-text="fmt(d.totalDue)"></b><small>FCFA</small></span>
        <span class="af-kpi-r" x-text="d.countDue + ' inscription' + (d.countDue > 1 ? 's' : '') + ' avec des frais'"></span>
    </a>
    <a class="af-kpi" :href="droits.voir ? liens.valides : null">
        <span class="af-kpi-l">Caisse nette de la période</span>
        <span class="af-kpi-v af-num"><b x-text="fmt(d.totalPaid)"></b><small>FCFA</small></span>
        <span class="af-meter"><i :style="'width:' + (taux() || 0) + '%'"></i></span>
        <span class="af-kpi-r" x-text="fmt(d.totalApplied) + ' FCFA imputés aux frais'"></span>
    </a>
    <a class="af-kpi" :href="d.liensRapprochement.classes">
        <span class="af-kpi-l">Reste à payer de l’année</span>
        <span class="af-kpi-v af-num"><b x-text="fmt(d.totalRemaining)"></b><small>FCFA</small></span>
        <span class="af-kpi-r" x-text="'Dont ' + fmt(d.totalOverdueYear) + ' FCFA échus'"></span>
    </a>
    <a class="af-kpi" :href="d.liensRapprochement.relances">
        <span class="af-kpi-l">Échu et reports antérieurs</span>
        <span class="af-kpi-v af-num"><b x-text="fmt(d.totalOverdue)"></b><small>FCFA</small></span>
        <span class="af-kpi-r" x-text="d.countOverdueActive + ' dossier' + (d.countOverdueActive > 1 ? 's' : '') + ' en retard'"></span>
    </a>
</div>

<div class="af-kpis">
    <div class="af-kpi">
        <span class="af-kpi-l">Versements nets de l’année</span>
        <span class="af-kpi-v af-num"><b x-text="fmt(d.totalStudentPaid)"></b><small>FCFA</small></span>
        <span class="af-kpi-r">Validés, hors règlements d’arriérés</span>
    </div>
    <a class="af-kpi" :href="d.liensRapprochement.classes">
        <span class="af-kpi-l">À ventiler, crédits inclus</span>
        <span class="af-kpi-v af-num"><b x-text="fmt(d.totalUnallocated)"></b><small>FCFA</small></span>
        <span class="af-kpi-r" x-text="'Crédits nets : ' + fmt(d.totalCredit) + ' FCFA'"></span>
    </a>
    <div class="af-kpi">
        <span class="af-kpi-l">Échu de l’année</span>
        <span class="af-kpi-v af-num"><b x-text="fmt(d.totalOverdueYear)"></b><small>FCFA</small></span>
        <span class="af-kpi-r">Reste sur les tranches échues</span>
    </div>
    <div class="af-kpi">
        <span class="af-kpi-l">Arriérés reportés</span>
        <span class="af-kpi-v af-num"><b x-text="fmt(d.totalArrears)"></b><small>FCFA</small></span>
        <span class="af-kpi-r">Solde antérieur des inscriptions actives</span>
    </div>
</div>
