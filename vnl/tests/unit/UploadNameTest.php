<?php

/**
 * Yükleme adı denetimi (3.5.2): FileManagerModule::IsSafeUploadName.
 * Bu kural $Allows = 'all' dahil her yüklemede uygulanır.
 */
final class UploadNameTest extends VnlTestCase
{
    public function testOrdinaryFilesAreAccepted(): void
    {
        foreach (['rapor.pdf', 'foto.JPG', 'e-fatura.xml', 'tablo.v2.xlsx', 'arşiv.tar.gz'] as $name) {
            $this->assertTrue(FileManagerModule::IsSafeUploadName($name), $name);
        }
    }

    public function testExecutableAndScriptNamesAreRejected(): void
    {
        $bad = [
            'a.php', 'a.PHP', 'a.pHp7', 'a.php5', 'a.phtml', 'a.phar', 'a.pht',
            'fatura.php.jpg',          // çift uzantı
            'x.svg', 'x.html', 'x.htm', 'x.shtml', 'x.cgi',
            '.htaccess', '.user.ini', '.env',
            'uzantisiz', 'a.jpg.', '../../a.php', 'a\\b.php', "a.php\0.jpg",
            /* 4.2.0: Windows NTFS akışı ve sondaki nokta/boşluk */
            'x.php::$DATA', 'x.PHP::$data', 'x.jpg::$DATA', 'x.php .', 'x.jpg.',
        ];

        foreach ($bad as $name) {
            $this->assertFalse(FileManagerModule::IsSafeUploadName($name), json_encode($name));
        }
    }

    /** 4.2.0: xml/xsl/xslt/mht yalnız açıkça izin verilince geçer. */
    public function testExplicitExtensionsNeedTheirName(): void
    {
        foreach (['xml', 'XML', 'xsl', 'xslt', 'mht', 'mhtml'] as $ext) {
            $this->assertFalse(FileManagerModule::ExtensionAllowed($ext, 'all'), $ext . ' all');
            $this->assertFalse(FileManagerModule::ExtensionAllowed($ext, null), $ext . ' null');
            $this->assertFalse(FileManagerModule::ExtensionAllowed($ext, 'pdf,png'), $ext . ' pdf,png');
        }

        $this->assertTrue(FileManagerModule::ExtensionAllowed('xml', 'pdf, xml'));
        $this->assertTrue(FileManagerModule::ExtensionAllowed('XML', ['pdf', '.xml']));
        $this->assertTrue(FileManagerModule::ExtensionAllowed('pdf', 'all'));
        $this->assertTrue(FileManagerModule::ExtensionAllowed('pdf', 'PDF,png'));
        $this->assertFalse(FileManagerModule::ExtensionAllowed('jpg', 'pdf,png'));
    }
}
