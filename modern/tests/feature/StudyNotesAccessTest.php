<?php

namespace Tests\Feature;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

final class StudyNotesAccessTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testAccountFormsAreAvailableWithoutDatabaseAccess(): void
    {
        $register = $this->get('/account/register');
        $register->assertStatus(200);
        $register->assertSee('Créer mon compte');
        $login = $this->get('/account/login');
        $login->assertStatus(200);
        $login->assertSee('Se connecter');
        $forgot = $this->get('/account/forgot');
        $forgot->assertStatus(200);
        $forgot->assertSee('Mot de passe oublié');
        $resend = $this->get('/account/resend-verification');
        $resend->assertStatus(200);
        $resend->assertSee('Renvoyer le lien de confirmation');
    }

    public function testPrivateNotesAndExportsRequireAuthentication(): void
    {
        foreach (['/notes', '/notes/trash', '/notes/export', '/notes/export/markdown'] as $uri) {
            $result = $this->get($uri);
            $result->assertRedirectTo(site_url('account/login'));
        }
        foreach (['/notes/import/confirm', '/notes/00000000-0000-4000-8000-000000000000/restore'] as $uri) {
            $result = $this->post($uri);
            $result->assertRedirectTo(site_url('account/login'));
        }
    }

    public function testRegistrationValidatesSubmissionsAndLimitsRepeatedAttempts(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $result = $this->post('/account/register', [
                csrf_token() => csrf_hash(), 'email' => 'adresse-invalide',
            ]);
            $result->assertStatus(422);
            $result->assertSee('Saisissez une adresse e-mail valide.');
        }

        $result = $this->post('/account/register', [
            csrf_token() => csrf_hash(), 'email' => 'adresse-invalide',
        ]);
        $result->assertStatus(429);
        $result->assertSee('Trop de tentatives.');
    }
}
