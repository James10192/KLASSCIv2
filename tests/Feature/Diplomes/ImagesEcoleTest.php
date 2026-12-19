<?php

namespace Tests\Feature\Diplomes;

use App\Domain\Diplomes\ImagesModele;
use App\Helpers\SettingsHelper;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class ImagesEcoleTest extends TestCase
{
    use DatabaseTransactions;

    public function test_import_prive_des_images_sans_repli_sur_un_logo_generique(): void
    {
        $public = Storage::fake('public');
        Storage::fake('local');
        $images = app(ImagesModele::class);
        $this->assertNull($images->importerEcole('logo'));
        $this->assertNull($images->importerEcole('cachet'));
        $config = [];
        foreach (['logo' => 'school_logo', 'signature' => 'pdf_signature_director'] as $cle => $reglage) {
            $nom = 'documents/'.$cle.'.png';
            $public->put($nom, UploadedFile::fake()->image($cle.'.png', 60, 30)->get());
            SettingsHelper::setOrCreate($reglage, 'storage/'.$nom, 'pdf', 'file');
            $config[$cle] = $images->importerEcole($cle);
            $this->assertNotNull($config[$cle]);
            $public->delete($nom);
        }
        $this->assertCount(2, $images->embarquer($config));
        config(['app.tenant_code' => 'autre-ecole']);
        $this->expectException(ValidationException::class);
        $images->embarquer($config);
    }

    public function test_refuse_un_contenu_illisible(): void
    {
        Storage::fake('public')->put('documents/invalide.png', 'invalide');
        SettingsHelper::setOrCreate('pdf_signature_director', 'documents/invalide.png', 'pdf', 'file');
        $this->expectException(ValidationException::class);
        app(ImagesModele::class)->importerEcole('signature');
    }
}
