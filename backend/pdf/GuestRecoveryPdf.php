<?php

declare(strict_types=1);

use Dompdf\Dompdf;
use Dompdf\Options;

final class SaasGuestRecoveryPdf
{
    private const WIDTH = 1051;
    private const HEIGHT = 1280;
    private const APP_NAME = 'Shopee';

    public static function make(string $guestLink, string $projectRoot): string
    {
        $projectRoot = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $backendRoot = $projectRoot . '/backend';
        $tempDir = $backendRoot . '/storage/cache/dompdf';
        $templatePath = $backendRoot . '/pdf/templates/guest-recovery.php';

        self::ensureWritableDirectory($tempDir);

        $html = self::renderTemplate($templatePath, [
            'appName' => self::appName(),
            'guestLink' => $guestLink,
            'logoPath' => $backendRoot . '/pdf/templates/logo.png',
        ]);

        $options = new Options([
            'chroot' => $projectRoot,
            'defaultFont' => 'Helvetica',
            'fontCache' => $tempDir,
            'fontDir' => $tempDir,
            'isPhpEnabled' => false,
            'isRemoteEnabled' => false,
            'tempDir' => $tempDir,
            // Memaksa DPI ke 72 agar kalkulasi poin (pt) dari HTML sejajar 1:1 dengan canvas kertas
            'dpi' => 72, 
        ]);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        
        // Mengunci ukuran array canvas dokumen PDF secara presisi
        $dompdf->setPaper([0, 0, self::WIDTH, self::HEIGHT], 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    /**
     * @param array<string,string> $data
     */
    private static function renderTemplate(string $path, array $data): string
    {
        if (!is_file($path)) {
            throw new RuntimeException('Template PDF tidak ditemukan.');
        }

        extract($data, EXTR_SKIP);

        ob_start();
        require $path;

        return (string)ob_get_clean();
    }

    private static function appName(): string
    {
        return self::APP_NAME;
    }

    private static function ensureWritableDirectory(string $path): void
    {
        if (is_dir($path)) {
            if (!is_writable($path)) {
                throw new RuntimeException('Folder cache PDF tidak dapat ditulis.');
            }

            return;
        }

        if (!mkdir($path, 0775, true) && !is_dir($path)) {
            throw new RuntimeException('Folder cache PDF tidak dapat dibuat.');
        }
    }
}
