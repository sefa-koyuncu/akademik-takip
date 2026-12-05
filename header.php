<?php
// Ortak sayfa üst kısmı. Kullanımdan önce $sayfaBasligi tanımlanmalı.
$aktifSayfa = basename($_SERVER['SCRIPT_NAME']);
$menu = [
    'panel.php'    => 'Panel',
    'dersler.php'  => 'Dersler',
    'notlar.php'   => 'Notlar',
    'odevler.php'  => 'Ödevler',
    'sinavlar.php' => 'Sınavlar',
    'plan.php'     => 'Çalışma Planı',
];
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($sayfaBasligi) ?> | Akademik Takip</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
<?php if (!empty($_SESSION['kullanici_id'])): ?>
<header class="ust">
    <div class="ust-ic">
        <a href="panel.php" class="logo">Akademik Takip</a>
        <button class="menu-dugme" type="button" aria-label="Menüyü aç" data-menu-dugme>☰</button>
        <nav class="menu" data-menu>
            <?php foreach ($menu as $dosya => $ad): ?>
                <a href="<?= $dosya ?>" class="<?= $aktifSayfa === $dosya ? 'aktif' : '' ?>"><?= e($ad) ?></a>
            <?php endforeach; ?>
            <a href="cikis.php" class="cikis">Çıkış (<?= e($_SESSION['ad_soyad']) ?>)</a>
        </nav>
    </div>
</header>
<?php endif; ?>
<main class="icerik">
<?php if (!empty($_SESSION['mesaj'])): ?>
    <div class="uyari uyari-<?= e($_SESSION['mesaj']['tur']) ?>"><?= e($_SESSION['mesaj']['metin']) ?></div>
    <?php unset($_SESSION['mesaj']); ?>
<?php endif; ?>
