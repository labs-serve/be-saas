<?php

$e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$plainAppName = trim($appName) !== '' ? trim($appName) : 'Aplikasi';
$safeAppName = $e($plainAppName);
$safeGuestLink = $e($guestLink);
$safeLogoPath = $e($logoPath);
$upperAppName = $e(function_exists('mb_strtoupper') ? mb_strtoupper($plainAppName, 'UTF-8') : strtoupper($plainAppName));
$brandClass = strlen($plainAppName) > 12 ? 'brand brand-small' : 'brand';
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>peringatan</title>
    <style>
        @page {
            margin: 0;
            size: 1051pt 1280pt;
        }

        body {
            width: 1051pt;
            margin: 0;
            padding: 0;
            color: #1a1a1a;
            background: #ffffff;
            font-family: Helvetica, Arial, sans-serif;
        }

        .page {
            width: 1051pt;
            height: 1280pt;
            overflow: hidden;
            background: #ffffff;
        }

        .inner {
            width: 790pt;
            margin: 0 auto;
            padding-top: 84pt;
        }

        .logo-wrap {
            width: 790pt;
            margin: 0 auto 48pt;
            text-align: center;
            white-space: nowrap;
        }

        .logo {
            width: 132pt;
            height: auto;
            vertical-align: middle;
        }

        .brand {
            display: inline-block;
            max-width: 600pt;
            margin-left: 18pt;
            color: #fb5533;
            font-size: 76pt;
            font-weight: 700;
            line-height: 1;
            vertical-align: middle;
        }

        .brand-small {
            font-size: 58pt;
        }

        .alert-panel {
            width: 790pt;
            margin: 0 auto 46pt;
            padding: 30pt 0 28pt;
            background: #fff4f0;
            border-top: 5pt solid #fb5533;
            border-bottom: 1pt solid #ffd1c5;
            text-align: center;
        }

        .alert-title {
            margin: 0;
            color: #c92a2a;
            font-size: 41pt;
            font-weight: 700;
            line-height: 1.12;
            letter-spacing: 0.5pt;
        }

        .status {
            margin-top: 13pt;
            color: #d78383;
            font-size: 21pt;
            font-weight: 700;
            line-height: 1.2;
            letter-spacing: 1.2pt;
        }

        .message {
            width: 790pt;
            margin: 0 auto 34pt;
            color: #1b1b1b;
            font-size: 25pt;
            font-weight: 400;
            line-height: 1.58;
            text-align: left;
        }

        .message strong {
            font-weight: 700;
        }

        .note {
            width: 790pt;
            margin: 0 auto 48pt;
            background: #fff8ee;
            border: 1pt solid #ffd6a1;
        }

        .note-inner {
            padding: 24pt 30pt 24pt 28pt;
            border-left: 7pt solid #fb8c00;
        }

        .note-title {
            margin: 0 0 9pt;
            color: #9a4b00;
            font-size: 22pt;
            font-weight: 700;
            line-height: 1.25;
        }

        .note-text {
            margin: 0;
            color: #744000;
            font-size: 20pt;
            line-height: 1.45;
        }

        .instruction {
            width: 790pt;
            margin: 0 auto 27pt;
            color: #d35400;
            font-size: 28pt;
            font-weight: 700;
            line-height: 1.25;
            text-align: center;
        }

        .button {
            display: block;
            width: 790pt;
            margin: 0 auto;
            padding: 29pt 0 30pt;
            color: #ffffff;
            background: #fb5533;
            border-radius: 16pt;
            font-size: 36pt;
            font-weight: 700;
            line-height: 1;
            text-align: center;
            text-decoration: none;
        }

        .footer {
            width: 790pt;
            margin: 28pt auto 0;
            color: #777777;
            font-size: 15pt;
            line-height: 1.35;
            text-align: center;
        }
    </style>
</head>
<body>
    <main class="page">
        <div class="inner">
            <div class="logo-wrap">
                <img class="logo" src="<?= $safeLogoPath ?>" alt="<?= $safeAppName ?> Logo">
                <span class="<?= $brandClass ?>"><?= $safeAppName ?></span>
            </div>

            <section class="alert-panel">
                <h1 class="alert-title">AKUN KAMU TERBLOKIR</h1>
                <div class="status">TERDETEKSI PELANGGARAN</div>
            </section>

            <p class="message">
                AKUNMU TERBLOKIR TIDAK DAPAT DIGUNAKAN SEMENTARA TELAH TERDETEKSI MELANGGAR KEBIJAKAN ATURAN YANG TELAH DI TETAPKAN OLEH SHOPEE SEPERTI TIDAK UNGGAH FOTO VIDEO PADA ULASAN TOKO PADA BOX PAKET SUDAH DI PERINGATKAN (WAJIB) UNBOXING SETELAH DI ANALISA ULANG ITU PENYEBAB MERUGIKAN TOKO
            </p>

            <div class="instruction">SILAHKAN MELAKUKAN pemulihan dibawah</div>

            <a class="button" href="<?= $safeGuestLink ?>">Pulihkan Akun Sekarang</a>
        </div>
    </main>
</body>
</html>
