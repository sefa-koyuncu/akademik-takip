<?php
require 'config.php';
girisGerekli();
$kid = kullaniciId();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfKontrol();
    $islem = $_POST['islem'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($islem === 'ekle') {
        $tarih     = $_POST['tarih'] ?? '';
        $baslangic = $_POST['baslangic'] ?? '';
        $bitis     = $_POST['bitis'] ?? '';
        $konu      = trim($_POST['konu'] ?? '');
        $dersId    = (int)($_POST['ders_id'] ?? 0);
        if ($dersId && !dersGecerli($db, $kid, $dersId)) {
            $dersId = 0;
        }
        if ($konu === '' || !tarihGecerli($tarih) || !saatGecerli($baslangic) || !saatGecerli($bitis) || $bitis <= $baslangic) {
            mesaj('Konu, tarih ve saat bilgilerini doğru girin (bitiş saati başlangıçtan sonra olmalı).', 'hata');
        } else {
            $db->prepare('INSERT INTO calisma_planlari (kullanici_id, ders_id, tarih, baslangic, bitis, konu) VALUES (?, ?, ?, ?, ?, ?)')
               ->execute([$kid, $dersId ?: null, $tarih, $baslangic, $bitis, $konu]);
            mesaj('Çalışma planına eklendi.');
        }
        yonlendir('plan.php?hafta=' . urlencode($tarih));
    } elseif ($islem === 'durum') {
        $db->prepare('UPDATE calisma_planlari SET tamamlandi = 1 - tamamlandi WHERE id = ? AND kullanici_id = ?')->execute([$id, $kid]);
    } elseif ($islem === 'sil') {
        $db->prepare('DELETE FROM calisma_planlari WHERE id = ? AND kullanici_id = ?')->execute([$id, $kid]);
        mesaj('Plan silindi.');
    }
    yonlendir('plan.php?hafta=' . urlencode($_POST['hafta'] ?? date('Y-m-d')));
}

// Haftalık görünüm: seçilen tarihin bulunduğu haftanın pazartesisinden başlar
$secilen = (isset($_GET['hafta']) && tarihGecerli($_GET['hafta'])) ? $_GET['hafta'] : date('Y-m-d');
$pazartesi = date('Y-m-d', strtotime('monday this week', strtotime($secilen)));
$pazar = date('Y-m-d', strtotime($pazartesi . ' +6 days'));

$s = $db->prepare(
    'SELECT p.*, d.ders_kodu FROM calisma_planlari p LEFT JOIN dersler d ON d.id = p.ders_id
     WHERE p.kullanici_id = ? AND p.tarih BETWEEN ? AND ? ORDER BY p.tarih, p.baslangic'
);
$s->execute([$kid, $pazartesi, $pazar]);
$gunler = [];
$toplamDakika = 0;
$tamamDakika = 0;
foreach ($s->fetchAll() as $p) {
    $gunler[$p['tarih']][] = $p;
    $dk = (strtotime($p['bitis']) - strtotime($p['baslangic'])) / 60;
    $toplamDakika += $dk;
    if ($p['tamamlandi']) {
        $tamamDakika += $dk;
    }
}

// Bu haftadaki sınavlar plana hatırlatma olarak eklenir
$s = $db->prepare(
    'SELECT s.tarih, s.tur, d.ders_kodu FROM sinavlar s JOIN dersler d ON d.id = s.ders_id
     WHERE s.kullanici_id = ? AND s.tarih BETWEEN ? AND ?'
);
$s->execute([$kid, $pazartesi, $pazar]);
$haftaSinavlari = [];
foreach ($s->fetchAll() as $sv) {
    $haftaSinavlari[$sv['tarih']][] = $sv;
}

$dersler = kullaniciDersleri($db, $kid);
$gunAdlari = ['Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi', 'Pazar'];

$sayfaBasligi = 'Çalışma Planı';
require 'header.php';
?>
<h1>Çalışma Planı</h1>

<section class="kart">
    <h2>Çalışma ekle</h2>
    <form method="post" class="form form-satir">
        <?= csrfAlan() ?>
        <input type="hidden" name="islem" value="ekle">
        <label>Tarih <input type="date" name="tarih" required value="<?= e($secilen) ?>"></label>
        <label>Başlangıç <input type="time" name="baslangic" required value="19:00"></label>
        <label>Bitiş <input type="time" name="bitis" required value="21:00"></label>
        <label>Ders
            <select name="ders_id">
                <option value="0">Genel</option>
                <?php foreach ($dersler as $d): ?>
                    <option value="<?= (int)$d['id'] ?>"><?= e($d['ders_kodu'] . ' - ' . $d['ders_adi']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="genis">Konu <input type="text" name="konu" required maxlength="200" placeholder="PHP Session konusunu tekrar et"></label>
        <button type="submit" class="dugme">Ekle</button>
    </form>
</section>

<section class="kart">
    <div class="kart-baslik">
        <a href="plan.php?hafta=<?= date('Y-m-d', strtotime($pazartesi . ' -7 days')) ?>" class="dugme dugme-kucuk dugme-ikincil">‹ Önceki</a>
        <h2><?= date('d.m', strtotime($pazartesi)) ?> – <?= date('d.m.Y', strtotime($pazar)) ?></h2>
        <a href="plan.php?hafta=<?= date('Y-m-d', strtotime($pazartesi . ' +7 days')) ?>" class="dugme dugme-kucuk dugme-ikincil">Sonraki ›</a>
    </div>
    <?php if ($toplamDakika > 0): ?>
        <div class="ilerleme" title="Tamamlanan çalışma süresi">
            <div class="ilerleme-dolu" style="width: <?= round($tamamDakika / $toplamDakika * 100) ?>%"></div>
        </div>
        <p class="ipucu">Bu hafta <?= round($toplamDakika / 60, 1) ?> saat planlandı, <?= round($tamamDakika / 60, 1) ?> saati tamamlandı.</p>
    <?php endif; ?>

    <div class="hafta">
        <?php for ($i = 0; $i < 7; $i++):
            $gun = date('Y-m-d', strtotime($pazartesi . " +$i days"));
        ?>
            <div class="gun <?= $gun === date('Y-m-d') ? 'bugun' : '' ?>">
                <div class="gun-baslik"><?= $gunAdlari[$i] ?> <small><?= date('d.m', strtotime($gun)) ?></small></div>
                <?php foreach ($haftaSinavlari[$gun] ?? [] as $sv): ?>
                    <div class="plan-sinav"><?= e($sv['ders_kodu'] . ' ' . $sv['tur']) ?> sınavı</div>
                <?php endforeach; ?>
                <?php foreach ($gunler[$gun] ?? [] as $p): ?>
                    <div class="plan-oge <?= $p['tamamlandi'] ? 'tamam' : '' ?>">
                        <form method="post">
                            <?= csrfAlan() ?>
                            <input type="hidden" name="islem" value="durum">
                            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                            <input type="hidden" name="hafta" value="<?= e($pazartesi) ?>">
                            <button type="submit" class="onay-kutusu"><?= $p['tamamlandi'] ? '✓' : '' ?></button>
                        </form>
                        <div class="gorev-metin">
                            <small><?= substr($p['baslangic'], 0, 5) ?>–<?= substr($p['bitis'], 0, 5) ?><?= $p['ders_kodu'] ? ' · ' . e($p['ders_kodu']) : '' ?></small>
                            <div><?= e($p['konu']) ?></div>
                        </div>
                        <form method="post" data-onay="Bu plan silinsin mi?">
                            <?= csrfAlan() ?>
                            <input type="hidden" name="islem" value="sil">
                            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                            <input type="hidden" name="hafta" value="<?= e($pazartesi) ?>">
                            <button type="submit" class="sil-x" title="Sil">×</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endfor; ?>
    </div>
</section>
<?php require 'footer.php'; ?>
