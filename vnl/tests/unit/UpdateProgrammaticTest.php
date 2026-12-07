<?php

/**
 * Programatik güncelleme (4.2.0): verifyArchive / prepare / installVerified.
 * Panelden kuran kodun da imzasız ya da imzası tutmayan arşivi açamaması,
 * --insecure karşılığının olmaması.
 */
final class UpdateProgrammaticTest extends VnlTestCase
{
    public function setUp(): void
    {
        require_once VNL_PATH . '/tools/tar.php';
        require_once VNL_PATH . '/tools/signature.php';

        if (!class_exists('VnlUpdate', false)) {
            require VNL_PATH . '/tools/update.php';
        }
    }

    public function testUnsignedArchiveIsRefused(): void
    {
        $this->assertThrows(fn() => (new VnlUpdate())->verifyArchive('arsiv', null), RuntimeException::class);
        $this->assertThrows(fn() => (new VnlUpdate())->verifyArchive('arsiv', ''), RuntimeException::class);
    }

    public function testForgedSignatureIsRefused(): void
    {
        if (!VnlSignature::available()) {
            $this->skip('sodium yok');
        }

        $other = VnlSignature::generate();
        $sig   = VnlSignature::sign('arsiv', $other['secret']);

        /* Kurulumun KEYS'inde olmayan anahtarın imzası: ya geçersiz imza
           (KEYS dolu) ya da doğrulanamıyor (KEYS boş) — ikisi de istisna. */
        $this->assertThrows(fn() => (new VnlUpdate())->verifyArchive('arsiv', $sig), RuntimeException::class);
    }

    public function testInstallVerifiedLeavesCoreUntouchedOnFailure(): void
    {
        $before = (string)file_get_contents(VNL_PATH . '/VERSION');

        $this->assertThrows(
            fn() => (new VnlUpdate())->installVerified('9.9.9', ['blob' => 'kurcalanmis', 'signature' => null, 'force' => true]),
            RuntimeException::class
        );

        $this->assertSame($before, (string)file_get_contents(VNL_PATH . '/VERSION'));
    }

    public function testPrepareCleansTempOnFailure(): void
    {
        $u      = new VnlUpdate();
        $before = glob(sys_get_temp_dir() . '/vnl-update-*') ?: [];

        try {
            $u->prepare('bozuk-arsiv', null, ['insecure' => true]);
            $this->fail('bozuk arşiv açılmamalıydı');
        } catch (VnlSignatureInvalid $e) {
            /* KEYS dolu: imzasız arşiv --insecure ile de geçmez. */
        } catch (RuntimeException $e) {
            /* KEYS boş: imza aşıldı, açma başarısız; geçici dizin silinmeli. */
        }

        $this->assertSame(count($before), count(glob(sys_get_temp_dir() . '/vnl-update-*') ?: []));
    }
}
