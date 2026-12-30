<?php

namespace Tests\Feature\Comptabilite;

use Tests\TestCase;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPFraisCategory;
use App\Models\ESBTPFraisSubscription;
use App\Models\ESBTPInscription;
use App\Models\ESBTPPaiement;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;

class RenduFinancesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_rendus_financiers(): void
    {
        $this->assertSame('testing', app()->environment());
        $this->assertSame('klassci_testing', \DB::connection()->getDatabaseName());
        $this->assertGreaterThan(0, \DB::connection()->transactionLevel());
        $this->assertSame('127.0.0.1', config('database.connections.mysql.host'));
        $this->assertSame('true', getenv('GITHUB_ACTIONS'));
        $this->withoutExceptionHandling();
        $version = getenv('VERSION');
        $this->assertContains($version,['avant','apres']);
        $root = __DIR__.'/rendus-finances';
        if(!is_dir($root)) mkdir($root,0700,true);
        $this->travelTo(\Carbon\Carbon::parse('2026-12-29 12:00:00'));
        $this->app['url']->forceRootUrl('http://127.0.0.1:8419');
        ESBTPAnneeUniversitaire::query()->update(['is_current'=>false]);
        $annee=ESBTPAnneeUniversitaire::factory()->create([
            'is_current'=>true,'name'=>'2026-2027','start_date'=>'2026-09-01','end_date'=>'2027-08-31',
        ]);
        Role::findOrCreate('superAdmin','web');
        $acteur=User::factory()->create([
            'name'=>'Démonstration KLASSCI','username'=>'demonstration','email'=>'demo@example.invalid',
            'must_change_password'=>false,'password_changed_at'=>now(),
        ])->assignRole('superAdmin');
        $this->actingAs($acteur);
        $classe=ESBTPClasse::factory()->create([
            'name'=>'Classe de démonstration','code'=>'DEMO-FIN','annee_universitaire_id'=>$annee->id,
        ]);
        $classe->filiere->forceFill(['name'=>'Gestion'])->saveQuietly();
        $classe->niveauEtude->forceFill(['name'=>'Première année'])->saveQuietly();
        $categories=[];
        foreach(['Scolarité','Inscription'] as $index=>$libelle) {
            $categories[]=ESBTPFraisCategory::factory()->create([
                'is_mandatory'=>true,'name'=>$libelle,'default_amount'=>[180000,45000][$index],
            ]);
        }
        foreach([[180000,45000],[120000,70000],[205000,35000]] as $n=>$versements){
            $etudiant=ESBTPEtudiant::factory()->create([
                'matricule'=>'DEMO-0'.($n+1),'nom'=>'FICTIF','prenoms'=>['Alpha','Beta','Gamma'][$n],
                'lieu_naissance'=>'Démo','adresse'=>'Démo','telephone'=>'0000000000','email'=>'cas'.$n.'@example.invalid',
            ]);
            $inscription=ESBTPInscription::factory()->create([
                'classe_id'=>$classe->id,'etudiant_id'=>$etudiant->id,'annee_universitaire_id'=>$annee->id,
                'filiere_id'=>$classe->filiere_id,'niveau_id'=>$classe->niveau_etude_id,'date_inscription'=>'2026-09-02',
                'status'=>'active','comptabilite_activee'=>true,
            ]);
            foreach ($categories as $idx=>$cat){
                ESBTPFraisSubscription::factory()->create([
                    'inscription_id'=>$inscription->id,'frais_category_id'=>$cat->id,'amount'=>[180000,45000][$idx],
                    'is_active'=>true,'satisfied_in_kind'=>false,'created_by'=>$acteur->id,
                ]);
                ESBTPPaiement::factory()->pour($inscription)->surCategorie($cat->id)->montant($versements[$idx])->create();
            }
        }
        $routes=[
            'suivi-classes'=>['esbtp.comptabilite.suivi-classes.index',['annee'=>$annee->id,'classe'=>$classe->id]],
            'suivi-categories'=>['esbtp.paiements.suivi-categories',['annee_id'=>$annee->id]],
        ];
        foreach ($routes as $page=>[$nom,$params]){
            $r=$this->get(route($nom,$params))->assertOk();
            $html=$r->getContent();
            $this->assertStringContainsString('<html',$html);
            $clean=preg_replace('~<(script|style)\b[^>]*>.*?</\1>~is','',$html);
            $contenu=preg_replace('/\s+/u',' ',html_entity_decode(strip_tags($clean)));
            if($version==='apres'){
                $data=$r->original->getData();
                if($page==='suivi-classes'){
                    $s=$data['rapport']['totaux'];
                    $cles=['attendu'=>675000,'net_valide'=>655000,'regle'=>605000,'restant'=>70000,'reste_annuel'=>35000,'credit'=>15000,'a_ventiler'=>50000];
                    $labels=['Imputé aux frais','Reste annuel','Validé sur l’année','À ventiler, crédits compris','Crédits individuels','Classe de démonstration'];
                }else{
                    $s=$data['vueEnsemble'];
                    $cles=['montant_total_attendu'=>675000,'montant_total_recu'=>605000,'net_valide'=>655000,'reste_annuel'=>35000,'credit'=>15000,'a_ventiler'=>50000];
                    $labels=['Réglé par frais / attendu','Reste par frais : 70 000 FCFA','Net validé : 655 000 FCFA','Reste par inscription : 35 000 FCFA','À ventiler ou en crédit : 50 000 FCFA','dont 15 000 FCFA de crédit net.'];
                }
                foreach ($cles as $cle=>$montant) $this->assertEquals($montant,$s[$cle],$page.' '.$cle);
                foreach($labels as $label)$this->assertTrue(str_contains($contenu,$label),$page.' : '. $label);
                foreach([675000,605000,655000,35000,50000,15000] as $montant){
                    $this->assertTrue(str_contains($contenu,number_format($montant,0,',',' ')),$page.' : '.$montant);
                }
            }
            $html = str_replace(csrf_token(), 'DEMONSTRATION', $html);
            $html = preg_replace('~<script\b[^>]*>.*?</script>~is', '', $html);
            $html = preg_replace('~\b[\w.+-]+@[\w.-]+\.[a-zA-Z]{2,}\b~', '', $html);
            $html = str_replace(['https://127.0.0.1:8419','http://127.0.0.1:8419'], '', $html);
            $this->assertFalse(str_contains($html,'@example.invalid'));
            $this->assertGreaterThan(10000,file_put_contents("$root/$page-$version.html",$html));
            fwrite(STDERR,"$page-$version: ".strlen($html)." octets\n");
        }
        $this->assertGreaterThan(0,\DB::connection()->transactionLevel());
    }
}
