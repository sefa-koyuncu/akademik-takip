<?php
require 'config.php';
girisGerekli();
$kid = kullaniciId();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfKontrol();
    $islem = $_POST['islem'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($islem === 'ekle') {
        $baslik   = trim($_POST['baslik'] ?? '');
        $aciklama = trim($_POST['aciklama'] ?? '');
        $tarih    = $_POST['teslim_tarihi'] ?? '';
        $dersId   = (int)($_POST['ders_id'] ?? 0);
        $oncelik  = (int)($_POST['oncelik'] ?? 2);
        if ($dersId && !dersGecerli($db, $kid, $dersId)) {
            $dersId = 0;
        }
        if (!isset(ONCELIKLER[$oncelik])) {
            $oncelik = 2;
        }
        if ($baslik === '' || !tarihGecerli($tarih)) {
            mesaj('Başlık ve geçerli bir teslim tarihi girin.', 'hata');
        } else {
            $db->prepare('INSERT INTO odevler (kullanici_id, ders_id, baslik, aciklama, teslim_tarihi, oncelik) VALUES (?, ?, ?, ?, ?, ?)')
               ->execute([$kid, $dersId ?: null, $baslik, $aciklama ?: null, $tarih, $oncelik]);
            mesaj('Ödev eklendi.');
        }
    } elseif ($islem === 'durum') {
        $db->prepare('UPDATE odevler SET tamamlandi = 1 - tamamlandi WHERE id = ? AND kullanici_id = ?')->execute([$id, $kid]);
    } elseif ($islem === 'sil') {
        $db->prepare('DELETE FROM odevler WHERE id = ? AND kullanici_id = ?')->execute([$id, $kid]);
        mesaj('Ödev silindi.');
    }
    yonlendir('odevler.php');
}

$s = $db->prepare(
    'SELECT o.*, d.ders_kodu, DATEDIFF(o.teslim_tarihi, CURDATE()) AS kalan
     FROM odevler o LEFT JOIN dersler d ON d.id = o.ders_id
     WHERE o.kullanici_id = ?
     ORDER BY o.tamamlandi, o.teslim_tarihi, o.oncelik'
);
$s->execute([$kid]);
$odevler = $s->fetchAll();
$dersler = kullaniciDersleri($db, $kid);

$sayfaBasligi = 'Ödevler';
require 'header.php';
?>
<h1>Ödevler ve Görevler</h1>

<section class="kart">
    <h2>Yeni ödev / görev</h2>
    <form method="post" class="form form-satir">
        <?= csrfAlan() ?>
        <input type="hidden" name="islem" value="ekle">
        <label class="genis">Başlık
            <input type="text" name="baslik" required maxlength="150">
        </label>
        <label>Ders
            <select name="ders_id">
                <option value="0">Genel</option>
                <?php foreach ($dersler as $d): ?>
                    <option value="<?= (int)$d['id'] ?>"><?= e($d['ders_kodu']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Teslim tarihi
            <input type="date" name="teslim_tarihi" required value="<?= date('Y-m-d', strtotime('+7 days')) ?>">
        </label>
        <label>Öncelik
            <select name="oncelik">
                <?php foreach (ONCELIKLER as $deger => $ad): ?>
                    <option value="<?= $deger ?>" <?= $deger === 2 ? 'selected' : '' ?>><?= e($ad) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="tam">Açıklama
            <textarea name="aciklama" rows="2"></textarea>
        </label>
        <button type="submit" class="dugme">Ekle</button>
    </form>
</section>

<section class="kart">
    <div class="kart-baslik">
        <h2>Liste</h2>
        <label class="filtre"><input type="checkbox" data-tamamlananlari-gizle> Tamamlananları gizle</label>
    </div>
    <?php if (!$odevler): ?>
        <p class="bos">Henüz ödev eklenmedi.</p>
    <?php else: ?>
        <ul class="liste liste-genis">
            <?php foreach ($odevler as $o):
                $sinif = $o['tamamlandi'] ? 'tamam' : ($o['kalan'] < 0 ? 'gecikmis' : ($o['kalan'] <= 2 ? 'acil' : ''));
            ?>
                <li class="<?= $sinif ?>" data-gorev>
                    <form method="post">
                        <?= csrfAlan() ?>
                        <input type="hidden" name="islem" value="durum">
                        <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                        <button type="submit" class="onay-kutusu" title="Tamamlandı olarak işaretle"><?= $o['tamamlandi'] ? '✓' : '' ?></button>
                    </form>
                    <div class="gorev-metin">
                        <?= oncelikRozeti($o['oncelik']) ?>
                        <strong><?= e($o['baslik']) ?></strong>
                        <?php if ($o['ders_kodu']): ?><span class="soluk"><?= e($o['ders_kodu']) ?></span><?php endif; ?>
                        <?php if ($o['aciklama']): ?><div class="soluk"><?= nl2br(e($o['aciklama'])) ?></div><?php endif; ?>
                    </div>
                    <span class="rozet" title="<?= date('d.m.Y', strtotime($o['teslim_tarihi'])) ?>">
                        <?php if ($o['tamamlandi']): ?>
                            <?= date('d.m.Y', strtotime($o['teslim_tarihi'])) ?>
                        <?php elseif ($o['kalan'] < 0): ?>
                            <?= abs($o['kalan']) ?> gün gecikti
                        <?php elseif ($o['kalan'] == 0): ?>
                            Bugün
                        <?php else: ?>
                            <?= $o['kalan'] ?> gün kaldı
                        <?php endif; ?>
                    </span>
                    <form method="post" data-onay="Bu ödev silinsin mi?">
                        <?= csrfAlan() ?>
                        <input type="hidden" name="islem" value="sil">
                        <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                        <button type="submit" class="dugme dugme-kucuk dugme-tehlike">Sil</button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
<?php require 'footer.php'; ?>
