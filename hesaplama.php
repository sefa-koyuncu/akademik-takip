<?php
/*
 * Öğrenci Akademik Planlama ve Takip Sistemi
 * Web Programlama Dersi Dönem Projesi (2026-2027 Güz) · Proje No: 51
 * Geliştirici: Sefa Koyuncu · 24100011023
 */

// Not hesaplama kuralları
// Necmettin Erbakan Üniversitesi Ön Lisans ve Lisans Eğitim-Öğretim ve Sınav Yönetmeliği (Madde 12, 14, 15)

const AGIRLIK_VIZE  = 0.375;
const AGIRLIK_ODEV  = 0.125;
const AGIRLIK_FINAL = 0.50;

// Alt sınır, harf, katsayı (büyükten küçüğe)
const HARF_TABLOSU = [
    [90, 'AA', 4.00],
    [85, 'BA', 3.50],
    [75, 'BB', 3.00],
    [70, 'CB', 2.50],
    [60, 'CC', 2.00],
    [55, 'DC', 1.50],
    [50, 'DD', 1.00],
    [40, 'FD', 0.50],
    [0,  'FF', 0.00],
];

// DC notunun geçer sayılması için gereken en düşük dönem ortalaması
const DC_ANO_SINIRI = 2.50;

// Vize, ödev ve final/bütünleme notundan başarı notunu hesaplar.
// Bütünleme notu girilmişse finalin yerine geçer. Eksik not varsa null döner.
function basariNotu($vize, $odev, $final, $butunleme)
{
    $sinav = ($butunleme !== null) ? $butunleme : $final;
    if ($vize === null || $odev === null || $sinav === null) {
        return null;
    }
    return round($vize * AGIRLIK_VIZE + $odev * AGIRLIK_ODEV + $sinav * AGIRLIK_FINAL, 2);
}

// Başarı notunun harf karşılığını ve katsayısını döner
function harfNotu($puan)
{
    foreach (HARF_TABLOSU as $satir) {
        if ($puan >= $satir[0]) {
            return ['harf' => $satir[1], 'katsayi' => $satir[2]];
        }
    }
    return ['harf' => 'FF', 'katsayi' => 0.0];
}

// Ders durumunu belirler: DC, dönem ortalaması 2,50 ve üzerindeyse geçer sayılır
function dersDurumu($harf, $ano)
{
    if (in_array($harf, ['AA', 'BA', 'BB', 'CB', 'CC'], true)) {
        return 'Geçti';
    }
    if ($harf === 'DC') {
        if ($ano === null) {
            return 'Şartlı';
        }
        return ($ano >= DC_ANO_SINIRI) ? 'Geçti (DC)' : 'Kaldı (DC)';
    }
    return 'Kaldı';
}

// Her harf notu için finalden (veya bütünlemeden) alınması gereken en düşük notu hesaplar.
// Değer 100'ü aşıyorsa null (imkânsız), 0 veya altındaysa 0 döner.
function gerekenFinaller($vize, $odev)
{
    if ($vize === null || $odev === null) {
        return null;
    }
    $mevcut = $vize * AGIRLIK_VIZE + $odev * AGIRLIK_ODEV;
    $sonuc = [];
    foreach (HARF_TABLOSU as $satir) {
        if ($satir[0] < 55) {
            break; // DD ve altı başarısız notlar, hedef olarak gösterilmez
        }
        // Küçük kayan nokta hatalarına karşı 1e-9 düşülür
        $gereken = ceil(($satir[0] - $mevcut) / AGIRLIK_FINAL - 1e-9);
        $sonuc[$satir[1]] = ($gereken > 100) ? null : max(0, (int)$gereken);
    }
    return $sonuc;
}

// Ağırlıklı ortalama: Σ(AKTS × katsayı) / ΣAKTS, virgülden sonra iki haneye yuvarlanır.
// $dersler: her biri 'akts' ve 'katsayi' içeren dizi
function agirlikliOrtalama(array $dersler)
{
    $toplamAkts = 0;
    $toplamAgirlik = 0;
    foreach ($dersler as $d) {
        $toplamAkts += $d['akts'];
        $toplamAgirlik += $d['akts'] * $d['katsayi'];
    }
    if ($toplamAkts == 0) {
        return null;
    }
    return round($toplamAgirlik / $toplamAkts, 2);
}

// "2026-2027 Güz" gibi dönem adlarını sıralamak için sayısal anahtar üretir
function donemAnahtari($donem)
{
    $yil = (int)substr($donem, 0, 4);
    $sira = 0;
    if (mb_stripos($donem, 'Güz') !== false) {
        $sira = 1;
    } elseif (mb_stripos($donem, 'Bahar') !== false) {
        $sira = 2;
    } elseif (mb_stripos($donem, 'Yaz') !== false) {
        $sira = 3;
    }
    return $yil * 10 + $sira;
}

// Seçilebilecek dönem listesi (bir önceki yıldan itibaren)
function donemSecenekleri()
{
    $buYil = (int)date('Y');
    if ((int)date('n') < 9) {
        $buYil--; // Eylülden önce bir önceki akademik yıl devam ediyor
    }
    $liste = [];
    for ($y = $buYil + 1; $y >= $buYil - 5; $y--) {
        foreach (['Yaz', 'Bahar', 'Güz'] as $yariyil) {
            $liste[] = $y . '-' . ($y + 1) . ' ' . $yariyil;
        }
    }
    return $liste;
}

function varsayilanDonem()
{
    $ay = (int)date('n');
    $yil = (int)date('Y');
    if ($ay >= 9) {
        return $yil . '-' . ($yil + 1) . ' Güz';
    }
    if ($ay <= 1) {
        return ($yil - 1) . '-' . $yil . ' Güz';
    }
    if ($ay <= 6) {
        return ($yil - 1) . '-' . $yil . ' Bahar';
    }
    return ($yil - 1) . '-' . $yil . ' Yaz';
}

// Kullanıcının tüm ders kayıtlarını notlarıyla birlikte getirir ve hesaplanan alanları ekler
function kayitlariGetir(PDO $db, $kullaniciId)
{
    $sorgu = $db->prepare(
        'SELECT od.id AS kayit_id, od.donem, d.id AS ders_id, d.ders_kodu, d.ders_adi, d.akts,
                n.vize, n.odev, n.final, n.butunleme
         FROM ogrenci_dersler od
         JOIN dersler d ON d.id = od.ders_id
         LEFT JOIN notlar n ON n.ogrenci_ders_id = od.id
         WHERE od.kullanici_id = ?
         ORDER BY d.ders_kodu'
    );
    $sorgu->execute([$kullaniciId]);
    $kayitlar = [];
    foreach ($sorgu->fetchAll() as $k) {
        foreach (['vize', 'odev', 'final', 'butunleme'] as $alan) {
            $k[$alan] = ($k[$alan] === null) ? null : (float)$k[$alan];
        }
        $k['akts'] = (int)$k['akts'];
        $k['basari'] = basariNotu($k['vize'], $k['odev'], $k['final'], $k['butunleme']);
        $k['harf'] = null;
        $k['katsayi'] = null;
        if ($k['basari'] !== null) {
            $h = harfNotu($k['basari']);
            $k['harf'] = $h['harf'];
            $k['katsayi'] = $h['katsayi'];
        }
        $kayitlar[] = $k;
    }
    return $kayitlar;
}

// Bir dönemin ortalaması (ANO): yalnızca notu kesinleşmiş dersler dahil edilir
function donemOrtalamasi(array $kayitlar, $donem)
{
    $dersler = [];
    foreach ($kayitlar as $k) {
        if ($k['donem'] === $donem && $k['katsayi'] !== null) {
            $dersler[] = $k;
        }
    }
    return agirlikliOrtalama($dersler);
}

// AGNO: tekrar edilen derslerde en son dönemde alınan not dikkate alınır
function genelOrtalama(array $kayitlar)
{
    $sonNotlar = [];
    foreach ($kayitlar as $k) {
        if ($k['katsayi'] === null) {
            continue;
        }
        $id = $k['ders_id'];
        if (!isset($sonNotlar[$id]) || donemAnahtari($k['donem']) > donemAnahtari($sonNotlar[$id]['donem'])) {
            $sonNotlar[$id] = $k;
        }
    }
    return agirlikliOrtalama(array_values($sonNotlar));
}

// Grafik için her dönemin ANO'su ve o döneme kadarki AGNO (eskiden yeniye sıralı)
function donemGecmisi(array $kayitlar)
{
    $donemler = array_unique(array_column($kayitlar, 'donem'));
    usort($donemler, function ($a, $b) { return donemAnahtari($a) - donemAnahtari($b); });
    $gecmis = [];
    foreach ($donemler as $donem) {
        $ano = donemOrtalamasi($kayitlar, $donem);
        if ($ano === null) {
            continue; // Notu kesinleşmiş dersi olmayan dönem grafiğe girmez
        }
        $anahtar = donemAnahtari($donem);
        $oncekiler = array_filter($kayitlar, function ($k) use ($anahtar) {
            return donemAnahtari($k['donem']) <= $anahtar;
        });
        $gecmis[] = ['donem' => $donem, 'ano' => $ano, 'agno' => genelOrtalama($oncekiler)];
    }
    return $gecmis;
}

function notGoster($deger)
{
    if ($deger === null) {
        return '–';
    }
    return rtrim(rtrim(number_format($deger, 2, ',', ''), '0'), ',');
}

function ortalamaGoster($deger)
{
    return ($deger === null) ? '–' : number_format($deger, 2, ',', '');
}
