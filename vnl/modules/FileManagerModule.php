<?php

class FileManagerModule
{
    static function IFExistsChangeFileName($Destination, $File)
    {
        if (empty($Destination) || empty($File)) return $File;

        $ext = explode('.', $File);

        if (count($ext) > 1) {
            $temp = array_keys($ext);
            $lastKey = end($temp);
            $extension = end($ext);
            unset($ext[$lastKey]);
            $fileName = implode('.', $ext);
            $fName = $fileName;
            $fileName = $fileName . '.' . $extension;
            $fileCounter = 0;
            while (file_exists($Destination . $fileName)) {
                $fileName = $fName . '-' . $fileCounter . '.' . $extension;
                $fileCounter++;
            }

            return $fileName;

        } else {
            return $File;
        }
    }

    /**
     * Web sunucusunun ÇALIŞTIRABİLECEĞİ ya da tarayıcının aynı kökende
     * BETİK olarak açacağı uzantılar. $Allows ne derse desin reddedilir
     * (3.5.2) — 'all' dahil. Adın HERHANGİ bir parçasında geçmesi yeter:
     * "fatura.php.jpg" yanlış yapılandırılmış Apache'de PHP olarak çalışır.
     */
    public const BLOCKED_EXTENSIONS = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phar', 'phps', 'pgif',
        'cgi', 'pl', 'py', 'asp', 'aspx', 'jsp', 'shtml', 'shtm',
        'htaccess', 'htpasswd', 'ini',
        'html', 'htm', 'xhtml', 'xht', 'svg', 'svgz',
    ];

    /**
     * Yalnız AÇIKÇA izin verilirse kabul edilen uzantılar (4.2.0).
     *
     * Tarayıcı bunları aynı kökende belge olarak açar: XHTML ad alanlı bir
     * .xml ya da bir .mht içindeki <script> çalışır (kalıcı XSS). Ama
     * BLOCKED_EXTENSIONS'a da giremezler — e-Fatura/e-Arşiv UBL dosyaları,
     * banka ekstreleri ve muhasebe aktarımları XML'dir. Bu yüzden:
     *
     *   UploadFile($d, $f)                 'all'  → reddedilir
     *   UploadFile($d, $f, 'pdf,xml')             → kabul
     *   $fileReq->move('dosya', $hedef)           → reddedilir
     *   $fileReq->move('dosya', $hedef, 0, 'xml') → kabul
     *
     * Kabul eden proje dosyayı ek olarak indirme (Content-Disposition:
     * attachment) ya da CSP sandbox ile sunmalıdır; şablonun .htaccess,
     * web.config ve nginx örneği yükleme dizinlerinde bunu yapar.
     */
    public const EXPLICIT_EXTENSIONS = ['xml', 'xsl', 'xslt', 'mht', 'mhtml'];

    /**
     * Yüklenen dosyanın ADI kabul edilebilir mi? Uzantısız, nokta ile
     * başlayan ve engelli bir uzantıyı herhangi bir parçasında taşıyan ad
     * reddedilir.
     *
     * 4.2.0: Son uzantı yalnız harf ve rakamdan oluşur (en fazla 16).
     * Windows'ta "x.php::$DATA" adı NTFS akışı olarak x.php'ye yazılıyordu;
     * son parça "php::$data" olduğu için engelli listesi onu tanımıyordu.
     * Sonda nokta ya da boşluk da (Windows onları siler: "x.php." → x.php)
     * aynı yoldan reddedilir.
     */
    public static function IsSafeUploadName(string $name): bool
    {
        $name = trim(str_replace('\\', '/', $name));
        $name = basename($name);

        if ($name === '' || $name[0] === '.' || !str_contains($name, '.') || str_contains($name, "\0")) {
            return false;
        }

        $parts = explode('.', strtolower($name));
        array_shift($parts);   // dosya adının kendisi

        foreach ($parts as $part) {
            if (in_array(trim($part), self::BLOCKED_EXTENSIONS, true)) {
                return false;
            }
        }

        return preg_match('/^[a-z0-9]{1,16}$/', (string)end($parts)) === 1;
    }

    /**
     * Uzantı izin listesinden geçiyor mu (4.2.0)? $allow: 'pdf,xml', dizi ya
     * da 'all'/null. EXPLICIT_EXTENSIONS'takiler yalnız listede adıyla
     * yazılmışsa geçer; 'all' onları kapsamaz.
     */
    public static function ExtensionAllowed(string $extension, $allow = 'all'): bool
    {
        $extension = strtolower(trim($extension));

        if (is_string($allow)) {
            $allow = trim($allow) === '' || strtolower(trim($allow)) === 'all' ? null : explode(',', $allow);
        }

        if ($allow === null) {
            return !in_array($extension, self::EXPLICIT_EXTENSIONS, true);
        }

        $list = array_map(static fn($e) => strtolower(trim((string)$e, " \t.")), (array)$allow);

        return in_array($extension, $list, true);
    }

    /**
     * $Allows = 'pdf,xls' ya da 'all'.
     *
     * 3.5.2: 'all' artık "her şey" değil: BLOCKED_EXTENSIONS ve uzantısız /
     * nokta ile başlayan adlar her durumda reddedilir. 3.5.1'e kadar 'all'
     * (varsayılan) .php ve .htaccess kabul ediyordu; files/ altında PHP
     * çalıştığı için bu uzaktan kod çalıştırma demekti. Yine de yalnız
     * gereken uzantıları açıkça yazın: UploadFile($d, $f, 'pdf,png,jpg').
     *
     * 4.2.0: 'all' EXPLICIT_EXTENSIONS'ı (xml, xsl, xslt, mht) kapsamaz;
     * onları kabul edecek çağrı listede adıyla yazar: 'pdf,xml'.
     * */
    static function UploadFile($Destination, $File, $Allows = 'all', $saveNewName = '')
    {
        if (!self::IsSafeUploadName((string)($File['name'] ?? ''))) {
            return '';
        }

        if (@$File['name']) {
            if (!file_exists($Destination)) {
                mkdir($Destination, 0755, true);
            }
            //echo 'p1';
            $FileName = @$File['name'];

            $FileName2 = pathinfo($FileName);
            $NewName = TextGeneralModule::SafeURL($FileName2['filename']);

            if (!empty($saveNewName)) {

                $NewName = TextGeneralModule::SafeURL($saveNewName);
                $NewName = mb_convert_encoding($NewName, "UTF-8");
                $NewName = TextGeneralModule::SafeURL($NewName);
            }
            //print_r($NewName);
            //$NewName= empty($NewName) ? 'belirsiz' :$NewName;

            $Extension = mb_strtolower($FileName2['extension'] ?? '');
            if ($NewName === '' || $NewName === null) {
                $NewName = 'dosya';
            }
            $NewFileName = $NewName . '.' . $Extension;

            if (!self::IsSafeUploadName($NewFileName) || !self::ExtensionAllowed($Extension, $Allows)) {
                //echo 'p2';
                //echo $tip;
                return '';
            }

//		$fileCounter = 0;
//		while (file_exists($Destination . $NewFileName)) {
//				$NewFileName = $NewName . '_' . $fileCounter . '.' . $Extension;
//				$fileCounter++;
//		}

            $NewFileName = self::IFExistsChangeFileName($Destination, $NewFileName);

            if (move_uploaded_file($File['tmp_name'], $Destination . $NewFileName)) {
                //echo 'p3';
//			echo $Destination . $NewFileName;

                return $NewFileName;
            } else {
                return '';
            }
        }

        return '';
    }

    static function DeleteFile($location)
    {
        if (@unlink($location)) {
            return true;
        }

        return false;
    }

    static function GetDiskSpaceText($disk_alani_mb)
    {

        // Eğer disk alanı 1 GB'den büyükse GB cinsine dönüştür
        if ($disk_alani_mb >= 1024) {
            $disk_alani_gb = $disk_alani_mb / 1024;
            return round($disk_alani_gb, 2) . ' GB';
        } else {
            return round($disk_alani_mb, 2) . ' MB';
        }
    }

}