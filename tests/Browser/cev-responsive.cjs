// CHROME_BIN=/chemin/vers/chrome node tests/Browser/cev-responsive.cjs
// Rendu Blade local sur données fictives. Aucune émission, session ni requête HTTP.
const {execFileSync} = require('node:child_process');
const assert = require('node:assert/strict');
const puppeteer = require('puppeteer-core');

const documents = JSON.parse(execFileSync('php', ['-r', `
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
    $base = [
        'school' => 'Institut supérieur de démonstration',
        'subtitle' => 'Sciences et techniques',
        'logo' => 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/LOGO-KLASSCI-PNG.png'))),
        'primary' => '#0453cb', 'accent' => '#5e91de',
    ];
    $data = [
        'fictif' => true, 'type' => 'Attestation d’authenticité de diplôme',
        'etablissement' => $base['school'], 'statut' => 'valide', 'date' => '19/12/2026',
        'reference' => 'TEST-CEV-LMD-002', 'version' => 3,
    ];
    echo json_encode([
        view('diplomes.simulation', $base + $data)->render(),
        view('diplomes.emission.verification', $base + ['resultat' => $data])->render(),
    ], JSON_THROW_ON_ERROR);
`], {cwd: require('node:path').resolve(__dirname,'../..'), encoding: 'utf8', maxBuffer: 8 * 1024 * 1024}));

(async () => {
    const browser = await puppeteer.launch({executablePath: process.env.CHROME_BIN});
    try {
        const page = await browser.newPage();
        for (const html of documents) {
            await page.setContent(html);
            for (const width of [320, 390, 768, 1440]) {
                await page.setViewport({width, height: 844});
                for (const zoom of [100, 150, 200]) {
                    const metrics = await page.evaluate(percent => {
                        document.documentElement.style.fontSize = percent + '%';
                        const name = document.querySelector('header strong');
                        const header = document.querySelector('header');
                        const article = document.querySelector('article');
                        return {
                            width: document.documentElement.scrollWidth,
                            clipped: article.scrollWidth > article.clientWidth + 1,
                            nameRatio: name.offsetWidth / header.clientWidth,
                        };
                    }, zoom);
                    const context = JSON.stringify({width, zoom, metrics});
                    assert.equal(metrics.width, width, context);
                    assert(!metrics.clipped, context);
                    assert(metrics.nameRatio >= 0.55, context);
                }
            }
        }
    } finally {
        await browser.close();
    }
})();
