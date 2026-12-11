<?php

namespace Tests\Unit\Photos;

use App\Services\Documents\StudentDocumentPhotoResolver;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class StudentDocumentPhotoResolverTest extends TestCase
{
    public function test_une_photo_historique_est_embarquee_sans_reseau_et_redimensionnee(): void
    {
        Storage::fake('public');
        $fichier = UploadedFile::fake()->image('test.jpg', 1200, 800);
        Storage::disk('public')->put('etudiants/photos/test.jpg', file_get_contents($fichier->getPathname()));

        $photo = app(StudentDocumentPhotoResolver::class)->photo('/storage/etudiants/photos/test.jpg');

        self::assertNotNull($photo);
        self::assertStringStartsWith('data:image/jpeg;base64,', $photo);
        $image = getimagesizefromstring(base64_decode(substr($photo, strlen('data:image/jpeg;base64,'))));
        self::assertSame(600, $image[0]);
        self::assertSame(400, $image[1]);
    }

    public function test_le_fichier_absent_ou_corrompu_ne_devient_pas_une_photo(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('photos/etudiants/faux.jpg', 'pas une image');
        $resolver = app(StudentDocumentPhotoResolver::class);
        self::assertNull($resolver->photo('faux.jpg'));
        self::assertNull($resolver->photo(null));
        self::assertNull($resolver->photo('../.env'));
        self::assertSame(
            'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/placeholders/student-avatar-fallback.png'))),
            $resolver->avatar()
        );
    }

    public function test_les_deux_documents_partagent_le_cartouche_et_ne_forcent_pas_une_ville(): void
    {
        foreach (['certificat', 'attestation-frequentation'] as $document) {
            $vue = file_get_contents(resource_path('views/esbtp/etudiants/'.$document.'.blade.php'));
            self::assertStringContainsString("esbtp.documents._student-identity-pdf", $vue);
            self::assertStringNotContainsString('Yamoussoukro', $vue);
        }
    }
}
