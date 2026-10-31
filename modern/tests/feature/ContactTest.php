<?php

namespace Tests\Feature;

use CodeIgniter\Email\Email;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Email as EmailConfig;
use Config\Services;

final class ContactTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    /** @return array<string, string> */
    private function submission(): array
    {
        return [
            'firstname' => 'Test', 'lastname' => 'Fictif', 'email' => 'visitor@example.test',
            'email2' => 'visitor@example.test', 'message' => 'Message fictif.', 'nickname' => '',
            csrf_token() => csrf_hash(),
        ];
    }

    private function configureEmail(): void
    {
        $config = config(EmailConfig::class);
        $config->protocol = 'smtp';
        $config->SMTPHost = 'smtp.example.test';
        $config->fromEmail = 'site@example.test';
        $config->fromName = 'e-Concordance';
        $config->recipients = 'recipient@example.test';
    }

    public function testGetShowsProtectedFormWithoutMailOrDatabase(): void
    {
        $result = $this->get('/index/contact');
        $result->assertStatus(200);
        $result->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $body = $result->response()->getBody();
        $this->assertStringContainsString(csrf_token(), $body);
        $this->assertStringContainsString('name="nickname"', $body);
        $this->assertStringNotContainsString('Votre message a été envoyé', $body);
    }

    public function testMissingCsrfTokenIsRejected(): void
    {
        $this->expectException(SecurityException::class);
        $this->post('/index/contact', ['message' => 'Fictif']);
    }

    public function testInvalidCsrfTokenIsRejected(): void
    {
        $input = $this->submission();
        $input[csrf_token()] = 'invalid';
        $this->expectException(SecurityException::class);
        $this->post('/index/contact', $input);
    }

    public function testSuccessfulDeliveryUsesFixedSenderAndVisitorReplyTo(): void
    {
        $this->configureEmail();
        $mock = $this->createMock(Email::class);
        $mock->expects($this->once())->method('clear')->with(true);
        $mock->expects($this->once())->method('setFrom')->with('site@example.test', 'e-Concordance');
        $mock->expects($this->once())->method('setTo')->with('recipient@example.test');
        $mock->expects($this->once())->method('setReplyTo')->with('visitor@example.test', 'Fictif Test');
        $mock->expects($this->once())->method('setMailType')->with('text');
        $mock->expects($this->once())->method('setMessage')->with('Message fictif.');
        $mock->expects($this->once())->method('send')->willReturn(true);
        Services::injectMock('email', $mock);
        $result = $this->post('/index/contact', $this->submission());
        $result->assertStatus(200);
        $result->assertSee('Votre message a été envoyé avec succès.');
        $this->assertStringNotContainsString('name="message"', $result->response()->getBody());
    }

    public function testDeliveryFailureIsNotReportedAsSuccess(): void
    {
        $this->configureEmail();
        $mock = $this->createMock(Email::class);
        $mock->expects($this->once())->method('send')->willReturn(false);
        Services::injectMock('email', $mock);
        $result = $this->post('/index/contact', $this->submission());
        $result->assertStatus(503);
        $result->assertSee('L’envoi a échoué.');
        $this->assertStringNotContainsString('Votre message a été envoyé avec succès', $result->response()->getBody());
        $this->assertStringContainsString('Message fictif.', $result->response()->getBody());
    }

    public function testMissingSmtpConfigurationDoesNotSend(): void
    {
        config(EmailConfig::class)->SMTPHost = '';
        $mock = $this->createMock(Email::class);
        $mock->expects($this->never())->method('send');
        Services::injectMock('email', $mock);
        $result = $this->post('/index/contact', $this->submission());
        $result->assertStatus(503);
        $result->assertSee('Le service de contact n’est pas encore configuré.');
    }

    public function testValidationAntispamAndHeaderInjectionDoNotSend(): void
    {
        $mock = $this->createMock(Email::class);
        $mock->expects($this->never())->method('send');
        Services::injectMock('email', $mock);
        foreach ([
            ['email' => 'invalid'], ['email2' => 'other@example.test'],
            ['message' => ''], ['message' => str_repeat('x', 10001)],
            ['firstname' => str_repeat('x', 101)], ['nickname' => 'robot'],
            ['firstname' => "Test\r\nBcc: test@example.test"], ['email' => ['invalid']],
        ] as $overrides) {
            $input = array_replace($this->submission(), $overrides);
            $result = $this->post('/index/contact', $input);
            $result->assertStatus(422);
            $this->assertStringContainsString('role="alert"', $result->response()->getBody());
        }
    }

    public function testValuesAreEscapedWhenRedisplayed(): void
    {
        $input = array_replace($this->submission(), ['message' => '</textarea><script>test</script>', 'email2' => 'invalid']);
        $body = $this->post('/index/contact', $input)->response()->getBody();
        $this->assertStringContainsString('&lt;/textarea&gt;&lt;script&gt;test&lt;/script&gt;', $body);
        $this->assertStringNotContainsString('<script>test</script>', $body);
    }
}
