<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Mail;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class IsolatedSmtpTransportTest extends TestCase
{
    public function test_smtp_handshake_accepts_only_a_synthetic_message_on_loopback(): void
    {
        $directory = sys_get_temp_dir().'/hoa-smtp-test-'.bin2hex(random_bytes(10));
        mkdir($directory, 0700);
        $catcher = new Process([PHP_BINARY, base_path('tests/Support/loopback-smtp-catcher.php'), $directory], base_path(), timeout: 30);
        $catcher->start();
        try {
            $deadline = microtime(true) + 15;
            while (! is_file($directory.'/port')) {
                if (! $catcher->isRunning() || microtime(true) > $deadline) {
                    $this->fail('Synthetic loopback SMTP catcher did not become ready.');
                }
                usleep(20000);
            }
            config(['mail.mailers.audit_catcher' => ['transport' => 'smtp', 'host' => '127.0.0.1',
                'port' => (int) file_get_contents($directory.'/port'), 'timeout' => 10, 'local_domain' => 'audit.example.test'],
                'mail.from' => ['address' => 'sender@audit.example.test', 'name' => 'Synthetic audit']]);
            $mailer = Mail::mailer('audit_catcher');
            $mailer->raw('Synthetic certificate pickup transport check. Not a real certificate or resident.',
                fn ($message) => $message->to('resident@audit.example.test')->subject('Synthetic pickup test'));
            $mailer->getSymfonyTransport()->stop();
            $catcher->wait();
            $this->assertTrue($catcher->isSuccessful(), $catcher->getErrorOutput());
            $result = json_decode($catcher->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            $this->assertTrue($result['accepted_by_catcher']);
            $this->assertGreaterThan(0, $result['message_bytes']);
            foreach (['EHLO', 'MAIL', 'RCPT', 'DATA', 'QUIT'] as $command) {
                $this->assertContains($command, $result['commands']);
            }
            $this->assertFalse($result['real_delivery']);
        } finally {
            if ($catcher->isRunning()) {
                $catcher->stop(1);
            }
        }
    }
}
