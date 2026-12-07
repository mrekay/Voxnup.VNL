<?php

/**
 * FileRequest::move (4.0.0): güvensiz hedef adı, dosya hiç bakılmadan
 * reddedilir — uzantı listesini unutan çağıranın ikinci savunma hattı.
 */
final class FileRequestMoveTest extends VnlTestCase
{
    public function testUnsafeDestinationIsRefused(): void
    {
        /* Gerçek bir yükleme test sürecinde üretilemez (is_uploaded_file);
           korumanın çalıştığı günlüğe yazdığı satırdan anlaşılır. */
        $log = tempnam(sys_get_temp_dir(), 'vnllog');
        $old = ini_set('error_log', $log);
        $req = new FileRequest();

        try {
            foreach (['/tmp/x/kabuk.php', '/tmp/x/a.php.jpg', '/tmp/x/.htaccess', 'C:\up\b.phtml', '/tmp/x/uzantisiz'] as $dest) {
                $this->assertFalse($req->move('avatar', $dest), $dest);
            }
        } finally {
            ini_set('error_log', (string)$old);
        }

        $this->assertSame(5, substr_count((string)file_get_contents($log), 'Güvensiz hedef adı reddedildi'));
        @unlink($log);
    }

    /** 4.2.0: xml/xsl/mht yalnız $allow listesinde adıyla yazılınca geçer. */
    public function testExplicitExtensionsNeedAllowList(): void
    {
        $log = tempnam(sys_get_temp_dir(), 'vnllog');
        $old = ini_set('error_log', $log);
        $req = new FileRequest();

        try {
            foreach (['/tmp/x/fatura.xml', '/tmp/x/a.xsl', '/tmp/x/a.mht'] as $dest) {
                $this->assertFalse($req->move('dosya', $dest), $dest);
            }
            $this->assertFalse($req->move('dosya', '/tmp/x/fatura.xml', 0, 'pdf'), 'listede yok');
        } finally {
            ini_set('error_log', (string)$old);
        }

        $this->assertSame(4, substr_count((string)file_get_contents($log), 'Güvensiz hedef adı reddedildi'));
        @unlink($log);

        /* Listede adıyla yazılınca ad kapısından geçer; yükleme olmadığı
           için yine false döner ama günlüğe red düşmez. */
        $log = tempnam(sys_get_temp_dir(), 'vnllog');
        $old = ini_set('error_log', $log);

        try {
            $this->assertFalse($req->move('dosya', sys_get_temp_dir() . '/fatura.xml', 0, 'xml'));
        } finally {
            ini_set('error_log', (string)$old);
        }

        $this->assertSame(0, substr_count((string)file_get_contents($log), 'Güvensiz hedef adı reddedildi'));
        @unlink($log);
    }

    public function testSafeDestinationStillNeedsARealUpload(): void
    {
        /* Ad güvenli; ama yüklenmiş dosya yok → yine false (davranış aynı). */
        $this->assertFalse((new FileRequest())->move('avatar', sys_get_temp_dir() . '/resim.jpg'));
    }
}
