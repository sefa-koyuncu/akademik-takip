<?php
require 'config.php';
girisGerekli();
$kid = kullaniciId();
$anaTurler = ['Vize', 'Final', 'Bütünleme'];

// Dönem seçimi: kullanıcının ders kaydı olan dönemler
$kayitlar = kayitlariGetir($db, $kid);
$donemler = array_unique(array_column($kayitlar, 'donem'));
usort($donemler, function ($a, $b) { return donemAnahtari($b) - donemAnahtari($a); });
$seciliDonem = $_GET['donem'] ?? ($_POST['donem'] ?? ($donemler[0] ?? varsayilanDonem()));
$donemDersleri = array_values(array_filter($kayitlar, function ($k) use ($seciliDonem) {
    return $k['donem'] === $seciliDonem;
}));
$donemDersIdleri = array_map('intval', array_column($donemDersleri, 'ders_id'));

// Bir dersin belirli türdeki sınavı (tekrar alınan derslerde en son tarihli olan)
function sinavBul(PDO $db, $kid, $dersId, $tur)
{
    $s = $db->prepare('SELECT * FROM sinavlar WHERE kullanici_id = ? AND ders_id = ? AND tur = ? ORDER BY tarih DESC LIMIT 1');
    $s->execute([$kid, $dersId, $tur]);
    return $s->fetch();
}

// Notlar sayfasındaki notlara göre sınavın tarih girişine ihtiyaç olup olmadığı.
// null: tarih girilebilir. Dizi: sınav tamamlanmış ya da gereksiz (açıklama metniyle).
function sinavDurumu(array $kayit, $tur)
{
    $alanlar = ['Vize' => 'vize', 'Final' => 'final', 'Bütünleme' => 'butunleme'];
    $not = $kayit[$alanlar[$tur]];
    if ($not !== null) {
        return ['tur' => 'tamam', 'metin' => '✓ Notu girildi: ' . notGoster($not)];
    }
    // Final notu girilmiş ve ders geçilmişse bütünlemeye gerek yok
    if ($tur === 'Bütünleme' && $kayit['final'] !== null
        && in_array($kayit['harf'], ['AA', 'BA', 'BB', 'CB', 'CC'], true)) {
        return ['tur' => 'gereksiz', 'metin' => 'Gerek yok, ders geçildi (' . $kayit['harf'] . ')'];
    }
    return null;
}
$donemKayitlariById = [];
foreach ($donemDersleri as $d) {
    $donemKayitlariById[(int)$d['ders_id']] = $d;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfKontrol();
    $islem = $_POST['islem'] ?? '';
    $donemAdresi = 'sinavlar.php?donem=' . urlencode($seciliDonem);

    if ($islem === 'toplu') {
        // Ders tablosundaki vize, final ve bütünleme tarihlerini kaydeder
        $hatali = 0;
        $guncelle = $db->prepare('UPDATE sinavlar SET tarih = ?, saat = ?, yer = ? WHERE id = ? AND kullanici_id = ?');
        $ekle = $db->prepare('INSERT INTO sinavlar (kullanici_id, ders_id, tur, tarih, saat, yer) VALUES (?, ?, ?, ?, ?, ?)');
        $sil = $db->prepare('DELETE FROM sinavlar WHERE id = ? AND kullanici_id = ?');

        foreach ($_POST['sinav'] ?? [] as $dersId => $turler) {
            $dersId = (int)$dersId;
            if (!in_array($dersId, $donemDersIdleri, true)) {
                continue; // Bu dönemde kullanıcıya ait olmayan ders
            }
            foreach ($anaTurler as $i => $tur) {
                if (sinavDurumu($donemKayitlariById[$dersId], $tur) !== null) {
                    continue; // Notu girilmiş / gereksiz sınavın kaydına dokunulmaz
                }
                $g = $turler[$i] ?? [];
                $tarih = trim($g['tarih'] ?? '');
                $saat  = trim($g['saat'] ?? '');
                $yer   = trim($g['yer'] ?? '');
                $mevcut = sinavBul($db, $kid, $dersId, $tur);

                if ($tarih === '') {
                    if ($mevcut) {
                        $sil->execute([$mevcut['id'], $kid]); // Tarih silindiyse sınav da silinir
                    }
                    continue;
                }
                if (!tarihGecerli($tarih) || ($saat !== '' && !saatGecerli($saat))) {
                    $hatali++;
                    continue;
                }
                $degerler = [$tarih, $saat ?: null, mb_substr($yer, 0, 100) ?: null];
                if ($mevcut) {
                    $guncelle->execute(array_merge($degerler, [$mevcut['id'], $kid]));
                } else {
                    $ekle->execute(array_merge([$kid, $dersId, $tur], $degerler));
                }
            }
        }
        mesaj($hatali ? "Sınav tarihleri kaydedildi, ancak $hatali geçersiz tarih/saat atlandı." : 'Sınav tarihleri kaydedildi.',
              $hatali ? 'hata' : 'basari');
        yonlendir($donemAdresi);
    }

    if ($islem === 'ekle') {
        // Quiz gibi ek sınavlar
        $dersId = (int)($_POST['ders_id'] ?? 0);
        $tarih  = $_POST['tarih'] ?? '';
        $saat   = $_POST['saat'] ?? '';
        $yer    = trim($_POST['yer'] ?? '');
        if (!dersGecerli($db, $kid, $dersId) || !tarihGecerli($tarih) || ($saat !== '' && !saatGecerli($saat))) {
            mesaj('Ders ve tarih bilgilerini doğru girin.', 'hata');
        } else {
            $db->prepare('INSERT INTO sinavlar (kullanici_id, ders_id, tur, tarih, saat, yer) VALUES (?, ?, ?, ?, ?, ?)')
               ->execute([$kid, $dersId, 'Quiz', $tarih, $saat ?: null, $yer ?: null]);
            mesaj('Quiz eklendi.');
        }
        yonlendir($donemAdresi);
    }

    if ($islem === 'sil') {
        $db->prepare('DELETE FROM sinavlar WHERE id = ? AND kullanici_id = ?')->execute([(int)($_POST['id'] ?? 0), $kid]);
        mesaj('Sınav silindi.');
        yonlendir($donemAdresi);
    }
}

// Tablo için her dersin mevcut sınav bilgileri
$tablo = [];
foreach ($donemDersleri as $d) {
    foreach ($anaTurler as $tur) {
        $tablo[$d['ders_id']][$tur] = sinavBul($db, $kid, $d['ders_id'], $tur);
    }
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
<div class="sayfa-baslik">
    <h1>Sınav Takvimi</h1>
    <?php if ($donemler): ?>
    <form method="get" class="donem-sec">
        <select name="donem" data-otomatik-gonder>
            <?php foreach ($donemler as $d): ?>
                <option <?= $d === $seciliDonem ? 'selected' : '' ?>><?= e($d) ?></option>
            <?php endforeach; ?>
        </select>
    </form>
    <?php endif; ?>
</div>

<section class="kart">
    <h2>Derslerin sınav tarihleri</h2>
    <?php if (!$donemDersleri): ?>
        <p class="bos">Bu dönem için kayıtlı ders yok. <a href="dersler.php">Ders ekle →</a></p>
    <?php else: ?>
    <p class="ipucu" style="margin:0 0 1rem">Derslerin otomatik listelendi. Sınav tarihlerini yazıp kaydetmen yeterli. Saat ve yer isteğe bağlı, tarihi silersen sınav da silinir.</p>
    <form method="post">
        <?= csrfAlan() ?>
        <input type="hidden" name="islem" value="toplu">
        <input type="hidden" name="donem" value="<?= e($seciliDonem) ?>">
        <div class="sinav-dersler">
            <?php foreach ($donemDersleri as $d): $did = (int)$d['ders_id']; ?>
                <div class="sinav-ders">
                    <div class="sinav-ders-baslik">
                        <strong><?= e($d['ders_kodu']) ?></strong> <span class="soluk"><?= e($d['ders_adi']) ?></span>
                    </div>
                    <div class="sinav-turler">
                        <?php foreach ($anaTurler as $i => $tur): $m = $tablo[$did][$tur]; $durum = sinavDurumu($d, $tur); ?>
                            <?php if ($durum): ?>
                            <div class="sinav-tur">
                                <div class="sinav-tur-baslik"><?= e($tur) ?></div>
                                <div class="sinav-durum sinav-durum-<?= $durum['tur'] ?>">
                                    <?= e($durum['metin']) ?>
                                    <?php if ($m): ?><small><?= date('d.m.Y', strtotime($m['tarih'])) ?><?= $m['saat'] ? ' ' . substr($m['saat'], 0, 5) : '' ?></small><?php endif; ?>
                                </div>
                            </div>
                            <?php continue; endif; ?>
                            <fieldset class="sinav-tur">
                                <legend><?= e($tur) ?></legend>
                                <input type="date" name="sinav[<?= $did ?>][<?= $i ?>][tarih]" value="<?= $m ? e($m['tarih']) : '' ?>" aria-label="<?= e($d['ders_kodu'] . ' ' . $tur) ?> tarihi">
                                <div class="sinav-tur-alt">
                                    <input type="time" name="sinav[<?= $did ?>][<?= $i ?>][saat]" value="<?= $m && $m['saat'] ? substr($m['saat'], 0, 5) : '' ?>" aria-label="Saat">
                                    <input type="text" name="sinav[<?= $did ?>][<?= $i ?>][yer]" value="<?= $m ? e($m['yer']) : '' ?>" placeholder="Yer" maxlength="100" aria-label="Yer">
                                </div>
                            </fieldset>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="form-alt">
            <button type="submit" class="dugme">Sınav Tarihlerini Kaydet</button>
        </div>
    </form>
    <?php endif; ?>
</section>

<?php if ($donemDersleri): ?>
<details class="kart">
    <summary>Quiz ekle</summary>
    <form method="post" class="form form-satir">
        <?= csrfAlan() ?>
        <input type="hidden" name="islem" value="ekle">
        <input type="hidden" name="donem" value="<?= e($seciliDonem) ?>">
        <label>Ders
            <select name="ders_id" required>
                <?php foreach ($donemDersleri as $d): ?>
                    <option value="<?= (int)$d['ders_id'] ?>"><?= e($d['ders_kodu'] . ' - ' . $d['ders_adi']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Tarih <input type="date" name="tarih" required></label>
        <label>Saat <input type="time" name="saat"></label>
        <label>Yer <input type="text" name="yer" maxlength="100" placeholder="A-201"></label>
        <button type="submit" class="dugme">Ekle</button>
    </form>
</details>
<?php endif; ?>

<section class="kart">
    <div class="kart-baslik">
        <h2><?= $gecmisGoster ? 'Tüm sınavlar' : 'Yaklaşan sınavlar' ?></h2>
        <a href="sinavlar.php?donem=<?= urlencode($seciliDonem) ?><?= $gecmisGoster ? '' : '&gecmis=1' ?>"><?= $gecmisGoster ? 'Sadece yaklaşanlar' : 'Geçmişi de göster' ?></a>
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
                        <input type="hidden" name="donem" value="<?= e($seciliDonem) ?>">
                        <input type="hidden" name="id" value="<?= (int)$sv['id'] ?>">
                        <button type="submit" class="dugme dugme-kucuk dugme-tehlike">Sil</button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endforeach; ?>
</section>
<?php require 'footer.php'; ?>
