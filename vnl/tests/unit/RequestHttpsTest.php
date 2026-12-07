<?php

/**
 * TLS tespiti (4.2.0: vnl_request_is_https). X-Forwarded-Proto, vekil
 * listesi doluysa yalnız listedeki vekilden gelince sayılır.
 */
final class RequestHttpsTest extends VnlTestCase
{
    private array $saved = [];

    public function setUp(): void
    {
        foreach (['HTTPS', 'SERVER_PORT', 'HTTP_X_FORWARDED_PROTO', 'REMOTE_ADDR'] as $k) {
            $this->saved[$k] = $_SERVER[$k] ?? null;
            unset($_SERVER[$k]);
        }
    }

    public function tearDown(): void
    {
        putenv('VNL_TRUSTED_PROXIES');

        foreach ($this->saved as $k => $v) {
            if ($v === null) {
                unset($_SERVER[$k]);
            } else {
                $_SERVER[$k] = $v;
            }
        }
    }

    public function testDirectTls(): void
    {
        $_SERVER['HTTPS'] = 'on';
        $this->assertTrue(vnl_request_is_https());

        $_SERVER['HTTPS'] = 'off';
        $this->assertFalse(vnl_request_is_https());

        $_SERVER['SERVER_PORT'] = '443';
        $this->assertTrue(vnl_request_is_https());
    }

    public function testForwardedProtoTrustedWithoutProxyList(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'HTTPS';

        $this->assertTrue(vnl_request_is_https(), 'liste boş: eski davranış');
    }

    public function testForwardedProtoNeedsTrustedProxyWhenListIsSet(): void
    {
        putenv('VNL_TRUSTED_PROXIES=10.0.0.0/8');
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';

        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        $this->assertFalse(vnl_request_is_https(), 'listede olmayan istemci');

        $_SERVER['REMOTE_ADDR'] = '10.1.2.3';
        $this->assertTrue(vnl_request_is_https(), 'listedeki vekil');
    }

    public function testOtherForwardedProtoIsPlain(): void
    {
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'http';
        $this->assertFalse(vnl_request_is_https());
    }
}
