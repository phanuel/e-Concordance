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
    }

    public function testPrivateNotesAndExportsRequireAuthentication(): void
    {
        foreach (['/notes', '/notes/export', '/notes/export/markdown'] as $uri) {
            $result = $this->get($uri);
            $result->assertRedirectTo(site_url('account/login'));
        }
    }
}
