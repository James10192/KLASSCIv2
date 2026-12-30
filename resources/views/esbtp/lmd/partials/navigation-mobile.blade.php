<style>
@media (max-width: 767.98px) {
    /* Jurys, départements et harmonisation : réserver à Nanan la dernière
       place dans la barre. Les filtres restent libres pendant le défilement.
       320 px : 304 - 8 - 60 - 4 × 2 = 228 px pour cinq cibles de 44 px. */
    body.has-m-shell:has([data-juy-registre], div.jhm.jhm-stack):has(.ast-launcher) {
        --m-lmd-nav: min(408px, 100vw - 16px);
    }
    body.has-m-shell:has([data-juy-registre], div.jhm.jhm-stack):has(.ast-launcher) .m-bottomnav {
        width: var(--m-lmd-nav);
        max-width: none;
        padding-right: 60px;
        justify-content: space-evenly;
    }
    body.has-m-shell:has([data-juy-registre], div.jhm.jhm-stack):has(.ast-launcher) .m-bottomnav :is(a, button) {
        min-width: 44px;
        padding-inline: 8px;
    }
    html body.has-m-shell:has([data-juy-registre], div.jhm.jhm-stack) .ast-launcher {
        bottom: calc(20px + var(--m-safe-b)) !important;
        right: calc((100% - var(--m-lmd-nav)) / 2 + 8px) !important;
        border-radius: 50% !important;
    }

    @media (max-width: 407.98px) {
        /* Chaque onglet conserve son aria-label et son état actif. */
        body.has-m-shell:has([data-juy-registre], div.jhm.jhm-stack):has(.ast-launcher) .m-bottomnav :is(a, button).on {
            font-size: 0;
        }
    }
}
</style>
