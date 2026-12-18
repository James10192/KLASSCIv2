<?php

namespace Tests\Feature\EmploiTemps;

use App\Http\Controllers\ESBTPEmploiTempsController;
use App\Models\ESBTPEmploiTemps;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class AnneeDuPlanningTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'edt_test', 'database.connections.edt_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        Schema::create('esbtp_annee_universitaires', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_active')->default(true);
            $table->date('start_date')->default('2026-09-01');
            $table->date('end_date')->default('2027-07-31');
            $table->boolean('is_current');
            $table->softDeletes();
        });
        Schema::create('esbtp_classes', function (Blueprint $table) {
            $table->id();
        });
        DB::table('esbtp_classes')->insert(['id' => 1]);
        Schema::create('esbtp_emploi_temps', function (Blueprint $table) {
            $table->string('titre')->nullable();
            $table->string('semestre')->nullable();
            $table->date('date_debut')->nullable();
            $table->date('date_fin')->nullable();
            $table->integer('created_by')->nullable();
            $table->id();
            $table->integer('classe_id');
            $table->integer('annee_universitaire_id');
            $table->boolean('is_current');
            $table->boolean('is_active');
            $table->timestamps();
            $table->softDeletes();
        });
        foreach ([1, 2] as $annee) {
            DB::table('esbtp_annee_universitaires')->insert(['id' => $annee, 'is_current' => $annee === 1]);
        }
        foreach ([[1, 1, true], [1, 2, true], [1, 2, false], [2, 2, false]] as [$classe, $annee, $actif]) {
            DB::table('esbtp_emploi_temps')->insert([
                'classe_id' => $classe, 'annee_universitaire_id' => $annee,
                'date_debut' => '2026-12-14', 'date_fin' => '2026-12-19',
                'is_active' => $actif, 'is_current' => $actif,
            ]);
        }
    }

    public function test_lecture_etudiante_et_classe_ignorent_le_planning_plus_recent_d_une_autre_annee(): void
    {
        Schema::create('esbtp_etudiants', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id');
            $table->softDeletes();
        });
        Schema::create('esbtp_inscriptions', function (Blueprint $table) {
            $table->id();
            $table->integer('etudiant_id');
            $table->integer('annee_universitaire_id');
            $table->integer('classe_id');
            $table->string('status');
            $table->softDeletes();
        });
        Schema::create('esbtp_seance_cours', function (Blueprint $table) {
            $table->id();
            $table->integer('emploi_temps_id');
            $table->boolean('is_active');
            $table->string('jour');
            $table->time('heure_debut');
            $table->softDeletes();
        });
        $user = new User;
        $user->id = 99;
        $this->actingAs($user);
        DB::table('esbtp_etudiants')->insert(['id' => 1, 'user_id' => 99]);
        DB::table('esbtp_inscriptions')->insert([
            'etudiant_id' => 1, 'annee_universitaire_id' => 1, 'classe_id' => 1, 'status' => 'active',
        ]);
        DB::table('esbtp_emploi_temps')->where('id', 2)->update(['created_at' => now()]);
        $controller = new ESBTPEmploiTempsController;
        $this->assertSame(1, $controller->studentTimetable()->getData()['emploiTemps']->id);
        $this->assertSame(1, $controller->getCurrentForClass(1)->getData()->id);

        DB::table('esbtp_emploi_temps')->where('id', 1)->update(['is_current' => false]);
        $this->assertSame(1, $controller->studentTimetable()->getData()['emploiTemps']->id);
        $this->assertSame(404, $controller->getCurrentForClass(1)->getStatusCode());

        DB::table('esbtp_emploi_temps')->where('id', 1)->update(['is_active' => false]);
        $this->assertNull($controller->studentTimetable()->getData()['emploiTemps']);
    }

    public function test_creation_dans_une_autre_annee_preserve_la_courante(): void
    {
        $request = Request::create('/', 'POST', [
            'titre' => 'Semaine', 'classe_id' => 1, 'annee_universitaire_id' => 2,
            'semestre' => 'Semestre 1', 'date_debut' => '2026-12-14', 'date_fin' => '2026-12-19',
            'is_active' => 'on',
        ]);
        (new ESBTPEmploiTempsController)->store($request);
        $this->assertSame([1, 5], ESBTPEmploiTemps::where('is_active', true)->orderBy('id')->pluck('id')->all());
        $this->assertSame(2, ESBTPEmploiTemps::findOrFail(5)->annee_universitaire_id);
    }

    public function test_creation_refuse_annee_inactive_supprimee_et_dates_hors_periode(): void
    {
        foreach ([
            ['is_active' => false], ['is_active' => true, 'end_date' => '2026-12-18'],
            ['end_date' => '2027-07-31', 'deleted_at' => now()],
        ] as $changement) {
            DB::table('esbtp_annee_universitaires')->where('id', 2)->update($changement);
            $request = Request::create('/', 'POST', [
                'titre' => 'Semaine', 'classe_id' => 1, 'annee_universitaire_id' => 2,
                'semestre' => 'Semestre 1', 'date_debut' => '2026-12-14', 'date_fin' => '2026-12-19',
            ]);
            try {
                (new ESBTPEmploiTempsController)->store($request);
                $this->fail('Création hors période acceptée');
            } catch (\Illuminate\Validation\ValidationException $e) {
                $this->assertSame(4, ESBTPEmploiTemps::count());
            }
        }
    }

    public function test_activation_individuelle_isole_classe_et_annee(): void
    {
        $this->assertTrue((bool) ESBTPEmploiTemps::setAsCurrent(3));
        $this->assertSame([1, 3], ESBTPEmploiTemps::where('is_current', true)->orderBy('id')->pluck('id')->all());
        $this->assertSame([1, 3], ESBTPEmploiTemps::where('is_active', true)->orderBy('id')->pluck('id')->all());
    }

    public function test_activation_groupee_ne_bascule_pas_annee_et_ignore_les_supprimes(): void
    {
        $user = \Mockery::mock(User::class)->makePartial();
        $user->shouldReceive('can')->with('timetables.edit')->andReturnTrue();
        $this->actingAs($user);
        DB::table('esbtp_emploi_temps')->insert([
            'classe_id' => 1, 'annee_universitaire_id' => 2, 'is_active' => false, 'is_current' => false, 'deleted_at' => now(),
        ]);
        DB::table('esbtp_emploi_temps')->insert([
            'classe_id' => 1, 'annee_universitaire_id' => 2, 'is_active' => true, 'is_current' => true,
            'date_debut' => '2030-01-01', 'date_fin' => '2030-01-07', 'created_at' => now(),
        ]);
        $request = Request::create('/', 'POST', ['annee_universitaire_id' => 2]);
        DB::enableQueryLog();
        (new ESBTPEmploiTempsController)->activateAll($request);
        $writes = collect(DB::getQueryLog())->filter(fn ($q) => str_starts_with(strtolower($q['query']), 'update'));
        $this->assertCount(2, $writes);
        $this->assertSame([1, 3, 4], ESBTPEmploiTemps::where('is_current', true)->orderBy('id')->pluck('id')->all());
        $this->assertSame(1, DB::table('esbtp_annee_universitaires')->where('is_current', true)->value('id'));
    }

    public function test_filtre_annee_accessible_sans_alpine_et_rattache_au_formulaire(): void
    {
        $html = \Illuminate\Support\Facades\Blade::render(<<<'BLADE'
            <x-au-select :native-fallback="true" id="annee_id" form="filterForm"
                name="annee_universitaire_id" :options="[1 => '2025-2026', 2 => '2026-2027']"
                :value="2" :placeholder-is-first-option="false" required />
            BLADE);
        $document = new \DOMDocument();
        @$document->loadHTML($html);
        $select = $document->getElementById('annee_id');
        $this->assertNotNull($select);
        $this->assertSame('filterForm', $select->getAttribute('form'));
        $this->assertFalse($select->hasAttribute('aria-hidden'));
        $this->assertFalse($select->hasAttribute('tabindex'));
        $this->assertSame('2', (new \DOMXPath($document))->evaluate('string(//option[@selected]/@value)'));
    }

    public function test_vues_de_l_annee_compilables(): void
    {
        foreach (['create', 'index', 'show', 'partials.cards', 'partials.table-rows', 'partials._quick-generate-script'] as $vue) {
            $path = view()->getFinder()->find('esbtp.emploi-temps.'.$vue);
            $this->assertNotEmpty(token_get_all(app('blade.compiler')->compileString(file_get_contents($path)), TOKEN_PARSE));
        }
    }
}
