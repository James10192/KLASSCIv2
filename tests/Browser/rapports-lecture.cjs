// CHROME_BIN=/chemin/vers/chrome node tests/Browser/rapports-lecture.cjs
// Tables Blade locales avec une matière longue, sans connexion ni données réelles.
const {execFileSync} = require('node:child_process');
const assert = require('node:assert/strict');
const puppeteer = require('puppeteer-core');

const fragments = JSON.parse(execFileSync('php', ['-r', String.raw`
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $row = [
        'classe' => 'BTS 1 · Urbanisme et aménagement du territoire',
        'matiere' => 'Conception et dimensionnement des structures en béton armé',
        'inscriptions' => 10, 'enseignants' => 1, 'planning' => true,
        'evaluations' => 2, 'vides' => 1, 'partielles' => 0,
        'notes' => 10, 'absences' => 0, 'moyenne' => 12.5,
    ];
    $report = [
        'annee' => '2026-2027', 'periode_label' => 'Semestre 1',
        'detail' => [$row], 'matieres' => [$row], 'classes' => 1,
        'inscrits_valides' => 10, 'actifs' => 10, 'edt_manquants' => 0,
        'non_finalises' => 0, 'etudiants_distincts' => 10, 'avec_solde' => false,
        'evaluations' => 2, 'notes_manquantes' => 1,
        'stats' => $row + ['hors_bareme' => 0, 'tranches' => [0, 0, 10, 0]],
    ];
    $html = [];
    foreach (['annuel', 'rentree', 'trimestre'] as $kind) {
        $part = $kind === 'trimestre' ? 'suivi-semestre' : 'bilan-classes';
        $html[$kind] = view('esbtp.rapports.'.$part, compact('report', 'kind'))->render();
    }
    echo json_encode(['styles'=>view('esbtp.rapports.styles-pilotage')->render(), 'html'=>$html], JSON_THROW_ON_ERROR);
`], {cwd: require('node:path').resolve(__dirname, '../..'), encoding: 'utf8'}));

(async () => {
    const browser = await puppeteer.launch({executablePath: process.env.CHROME_BIN});
    try {
        const page = await browser.newPage();
        for (const [kind, html] of Object.entries(fragments.html)) {
            await page.setContent('<style>*{box-sizing:border-box}' + fragments.styles + '</style><main id="rapport-pedagogique">' + html + '</main>');
            for (const [width, media, constrained] of [[320,'screen'], [390,'screen'], [768,'screen'], [1440,'screen',true], [1440,'screen'], [390,'print']]) {
                await page.setViewport({width, height: 844});
                await page.emulateMediaType(media);
                await page.$eval('main', (el, narrow) => el.style.maxWidth = narrow ? '640px' : '', !!constrained);
                const compact = media === 'screen' && (width <= 768 || constrained);
                const tables = await page.$$eval('.rp-matrix', nodes => nodes.map(table => {
                    const row = table.tBodies[0].rows[0];
                    const labels = [...row.cells].slice(1).map(cell => cell.dataset.label);
                    const headings = [...table.tHead.rows[0].cells].slice(1).map(cell => cell.textContent.trim());
                    return {labels, headings, layout: getComputedStyle(row).display,
                        overflow: table.scrollWidth - table.parentElement.clientWidth,
                        cellOverflow: [...row.cells].some(cell => cell.scrollWidth > cell.clientWidth + 1)};
                }));
                assert.equal(tables.length, kind === 'trimestre' ? 2 : 1);
                for (const table of tables) {
                    const info = JSON.stringify({kind, width, media, table});
                    assert.deepEqual(table.labels, table.headings, info);
                    assert.equal(table.layout, compact ? 'grid' : 'table-row', info);
                    if (compact) assert(table.overflow <= 1 && !table.cellOverflow, info);
                }
            }
        }
    } finally {
        await browser.close();
    }
})();
