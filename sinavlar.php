<?php
require 'config.php';
girisGerekli();
$kid = kullaniciId();
$turler = ['Vize', 'Final', 'Bütünleme', 'Quiz'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfKontrol();
    $islem = $_POST['islem'] ?? '';

    if ($islem === 'ekle') {
        $dersId = (int)($_POST['ders_id'] ?? 0);
        $tur    = $_POST['tur'] ?? '';
        $tarih  = $_POST['tarih'] ?? '';
        $saat   = $_POST['saat'] ?? '';
        $yer    = trim($_POST['yer'] ?? '');
        if (!dersGecerli($db, $kid, $dersId) || !in_array($tur, $turler, true) || !tarihGecerli($tarih)
            || ($saat !== '' && !saatGecerli($saat))) {
            mesaj('Ders, sınav türü ve tarih bilgilerini doğru girin.', 'hata');
        } else {
            $db->prepare('INSERT INTO sinavlar (kullanici_id, ders_id, tur, tarih, saat, yer) VALUES (?, ?, ?, ?, ?, ?)')
               ->execute([$kid, $dersId, $tur, $tarih, $saat ?: null, $yer ?: null]);
            mesaj('Sınav eklendi.');
        }
    } elseif ($islem === 'sil') {
        $db->prepare('DELETE FROM sinavlar WHERE id = ? AND kullanici_id = ?')->execute([(int)($_POST['id'] ?? 0), $kid]);
        mesaj('Sınav silindi.');
    }
    yonlendir('sinavlar.php');
}

$gecmisGoster = isset($_GET['gecmis']);
$s = $db->prepare(
    'SELECT s.*, d.ders_kodu, d.ders_adi, DATEDIFF(s.tarih, CURDATE()) AS kalan
     FROM sinavlar s JOIN dersler d ON d.id = s.ders_id
     WHERE s.kullanici_id = ?' . ($gecmisGoster ? '' : ' AND s.tarih >= CURDATE()') . '
     ORDER BY s.tarih, s.saat'
);
$s->execute([$kid]);
$sinavlar = $s->fetchAll();
$dersler = kullaniciDersleri($db, $kid);

// Sınavları aylara göre grupla
$aylar = ['', 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
$gruplar = [];
foreach ($sinavlar as $sv) {
    $t = strtotime($sv['tarih']);
    $gruplar[$aylar[(int)date('n', $t)] . ' ' . date('Y', $t)][] = $sv;
}

$sayfaBasligi = 'Sınav Takvimi';
require 'header.php';
?>
<h1>Sınav Takvimi</h1>

<section class="kart">
    <h2>Sınav ekle</h2>
    <?php if (!$dersler): ?>
        <p class="bos">Sınav eklemek için önce <a href="dersler.php">ders ekleyin</a>.</p>
    <?php else: ?>
    <form method="post" class="form form-satir">
        <?= csrfAlan() ?>
        <input type="hidden" name="islem" value="ekle">
        <label>Ders
            <select name="ders_id" required>
                <?php foreach ($dersler as $d): ?>
                    <option value="<?= (int)$d['id'] ?>"><?= e($d['ders_kodu'] . ' - ' . $d['ders_adi']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Tür
            <select name="tur">
                <?php foreach ($turler as $t): ?><option><?= e($t) ?></option><?php endforeach; ?>
            </select>
        </label>
        <label>Tarih <input type="date" name="tarih" required></label>
        <label>Saat <input type="time" name="saat"></label>
        <label>Yer <input type="text" name="yer" maxlength="100" placeholder="A-201"></label>
        <button type="submit" class="dugme">Ekle</button>
    </form>
    <?php endif; ?>
</section>

<section class="kart">
    <div class="kart-baslik">
        <h2><?= $gecmisGoster ? 'Tüm sınavlar' : 'Yaklaşan sınavlar' ?></h2>
        <a href="sinavlar.php<?= $gecmisGoster ? '' : '?gecmis=1' ?>"><?= $gecmisGoster ? 'Sadece yaklaşanlar' : 'Geçmişi de göster' ?></a>
    </div>
    <?php if (!$sinavlar): ?>
        <p class="bos">Gösterilecek sınav yok.</p>
    <?php endif; ?>
    <?php foreach ($gruplar as $ay => $liste): ?>
        <h3 class="ay-baslik"><?= e($ay) ?></h3>
        <ul class="liste liste-genis">
            <?php foreach ($liste as $sv): ?>
                <li class="<?= $sv['kalan'] < 0 ? 'tamam' : ($sv['kalan'] <= 3 ? 'acil' : '') ?>">
                    <div class="takvim-gun">
                        <span><?= date('d', strtotime($sv['tarih'])) ?></span>
                        <small><?= $sv['saat'] ? substr($sv['saat'], 0, 5) : '' ?></small>
                    </div>
                    <div class="gorev-metin">
                        <strong><?= e($sv['ders_kodu']) ?> · <?= e($sv['tur']) ?></strong>
                        <div class="soluk"><?= e($sv['ders_adi']) ?><?= $sv['yer'] ? ' · ' . e($sv['yer']) : '' ?></div>
                    </div>
                    <span class="rozet" data-geri-sayim="<?= e($sv['tarih'] . ' ' . ($sv['saat'] ?: '00:00')) ?>">
                        <?= $sv['kalan'] < 0 ? 'Geçti' : ($sv['kalan'] == 0 ? 'Bugün' : $sv['kalan'] . ' gün') ?>
                    </span>
                    <form method="post" data-onay="Bu sınav silinsin mi?">
                        <?= csrfAlan() ?>
                        <input type="hidden" name="islem" value="sil">
                        <input type="hidden" name="id" value="<?= (int)$sv['id'] ?>">
                        <button type="submit" class="dugme dugme-kucuk dugme-tehlike">Sil</button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endforeach; ?>
</section>
<?php require 'footer.php'; ?>
