<?php

/**
 * MailModule uçtan uca (4.2.0: PHPMailer 7). Dış ağa çıkılmaz: dosya
 * tek oturumluk sahte bir SMTP sunucusu (php -r) açar; sunucu aldığı
 * komutları ve DATA gövdesini bir dosyaya yazar.
 */
final class MailModuleTest extends VnlTestCase
{
    private string $dir = '';

    /** @var resource|null */
    private $server = null;

    private array $env = [];

    public function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/vnl-mail-test-' . bin2hex(random_bytes(4));
        mkdir($this->dir);

        file_put_contents($this->dir . '/smtp.php', <<<'PHP'
<?php
[$_, $port, $log] = $argv;
$srv = stream_socket_server('tcp://127.0.0.1:' . $port, $errno, $errstr);
file_put_contents($log . '.ready', '1');
$c = stream_socket_accept($srv, 20);
if (!$c) exit(1);
$say = function ($line) use ($c) { fwrite($c, $line . "\r\n"); };
$say('220 test ESMTP');
$data = false; $body = '';
while (($line = fgets($c)) !== false) {
    if ($data) {
        if (rtrim($line, "\r\n") === '.') { $data = false; file_put_contents($log . '.data', $body); $say('250 OK'); continue; }
        $body .= $line;
        continue;
    }
    file_put_contents($log, $line, FILE_APPEND);
    $cmd = strtoupper(substr(trim($line), 0, 4));
    if ($cmd === 'EHLO') { $say('250-test'); $say('250 AUTH PLAIN'); }
    elseif ($cmd === 'AUTH') {
        /* "AUTH PLAIN <kimlik>" tek satır ya da "AUTH PLAIN" + 334 + kimlik. */
        if (count(preg_split('/\s+/', trim($line))) < 3) { $say('334 '); file_put_contents($log, fgets($c), FILE_APPEND); }
        $say('235 OK');
    }
    elseif ($cmd === 'DATA') { $data = true; $say('354 go'); }
    elseif ($cmd === 'QUIT') { $say('221 bye'); break; }
    else { $say('250 OK'); }
}
PHP);

        $probe = @stream_socket_server('tcp://127.0.0.1:0');
        if (!$probe) {
            $this->skip('boş port yok');
        }
        $port = (int)substr(strrchr((string)stream_socket_get_name($probe, false), ':'), 1);
        fclose($probe);

        $this->server = proc_open(
            [PHP_BINARY, $this->dir . '/smtp.php', (string)$port, $this->dir . '/log'],
            [0 => ['pipe', 'r'], 1 => ['file', $this->dir . '/out', 'w'], 2 => ['file', $this->dir . '/err', 'w']],
            $pipes
        );

        for ($i = 0; $i < 100 && !is_file($this->dir . '/log.ready'); $i++) {
            usleep(50000);
        }
        if (!is_file($this->dir . '/log.ready')) {
            $this->skip('sahte SMTP açılamadı');
        }

        foreach ([
            'MAIL_HOST' => '127.0.0.1', 'MAIL_PORT' => (string)$port, 'MAIL_ENCRYPTION' => 'none',
            'MAIL_USERNAME' => 'kullanici', 'MAIL_PASSWORD' => 'parola',
            'MAIL_FROM_ADDRESS' => 'gonderen@site.test', 'MAIL_FROM_NAME' => 'Site',
        ] as $k => $v) {
            $this->env[$k] = getenv($k);
            putenv($k . '=' . $v);
        }
    }

    public function tearDown(): void
    {
        foreach ($this->env as $k => $v) {
            putenv($v === false ? $k : $k . '=' . $v);
        }

        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }

        @array_map('unlink', glob($this->dir . '/*') ?: []);
        @rmdir($this->dir);
    }

    public function testSendsThroughSmtp(): void
    {
        $img = $this->dir . '/logo.png';
        file_put_contents($img, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));

        $old = ini_set('error_log', $this->dir . '/php.log');

        try {
            $ok = MailModule::SendMail(new MailObject(
                'alici@site.test',
                'Konu ğüş',
                '<p>Merhaba <img src="cid:logo"></p>',
                ['logo' => ['path' => $img, 'content_type' => 'image/png']],
                'Alıcı'
            ));
        } finally {
            ini_set('error_log', (string)$old);
        }

        $this->assertTrue($ok, 'gönderim başarısız: ' . @file_get_contents($this->dir . '/php.log')
            . ' | smtp: ' . @file_get_contents($this->dir . '/log') . @file_get_contents($this->dir . '/err'));

        $log  = (string)@file_get_contents($this->dir . '/log');
        $data = (string)@file_get_contents($this->dir . '/log.data');

        $this->assertContains('AUTH PLAIN', $log);
        $this->assertContains('MAIL FROM:<gonderen@site.test>', $log);
        $this->assertContains('RCPT TO:<alici@site.test>', $log);
        $this->assertContains('Content-ID: <logo>', $data);
        $this->assertContains('image/png', $data);
    }

    public function testInjectedContentTypeIsRejected(): void
    {
        /* GHSA-6p6c-7gc2-3mpg: ekin $type'ındaki satır sonu başlık enjeksiyonuydu. */
        $img = $this->dir . '/logo.png';
        file_put_contents($img, 'x');

        MailModule::SendMail(new MailObject(
            'alici@site.test', 'Konu', '<p>x</p>',
            ['logo' => ['path' => $img, 'content_type' => "image/png\r\nBcc: kurban@site.test"]]
        ));

        $this->assertNotContains("\nBcc: kurban@site.test", (string)@file_get_contents($this->dir . '/log.data'));
    }
}
