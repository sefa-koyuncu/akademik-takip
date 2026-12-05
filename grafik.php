<?php
// Dönemlere göre ANO ve AGNO çizgi grafiği (SVG). panel.php içinden çağrılır, $gecmis tanımlı olmalı.

$G = 720;            // genişlik
$Y = 260;            // yükseklik
$sol = 40;  $sag = 120;  $ust = 16;  $alt = 36;
$cizimG = $G - $sol - $sag;
$cizimY = $Y - $ust - $alt;
$n = count($gecmis);

$xKonum = function ($i) use ($n, $sol, $cizimG) {
    return $n === 1 ? $sol + $cizimG / 2 : $sol + $i * $cizimG / ($n - 1);
};
$yKonum = function ($v) use ($ust, $cizimY) {
    return $ust + (4 - $v) / 4 * $cizimY;
};

$noktalar = ['ano' => [], 'agno' => []];
foreach ($gecmis as $i => $g) {
    foreach (['ano', 'agno'] as $s) {
        $noktalar[$s][] = round($xKonum($i), 1) . ',' . round($yKonum($g[$s]), 1);
    }
}

// Doğrudan etiketler: son noktanın sağında; değerler çok yakınsa üst üste binmesin diye ayrılır
$son = $gecmis[$n - 1];
$etiketY = ['ano' => $yKonum($son['ano']), 'agno' => $yKonum($son['agno'])];
if (abs($etiketY['ano'] - $etiketY['agno']) < 16) {
    $orta = ($etiketY['ano'] + $etiketY['agno']) / 2;
    $anoUstte = $son['ano'] >= $son['agno'];
    $etiketY['ano']  = $orta + ($anoUstte ? -8 : 8);
    $etiketY['agno'] = $orta + ($anoUstte ? 8 : -8);
}
$sonX = $xKonum($n - 1);
$sutunG = $n === 1 ? $cizimG : $cizimG / ($n - 1);
?>
<div class="grafik" data-grafik>
    <div class="grafik-gosterge">
        <span><i class="cizgi-ornek seri-ano"></i>Dönem ortalaması (ANO)</span>
        <span><i class="cizgi-ornek seri-agno kesikli"></i>Genel ortalama (AGNO)</span>
    </div>
    <div class="grafik-alan">
        <svg viewBox="0 0 <?= $G ?> <?= $Y ?>" role="img"
             aria-label="Dönemlere göre dönem ortalaması ve genel ortalama grafiği">
            <?php for ($v = 0; $v <= 4; $v++): $y = $yKonum($v); ?>
                <line class="izgara-cizgi <?= $v === 0 ? 'taban' : '' ?>" x1="<?= $sol ?>" x2="<?= $sol + $cizimG ?>" y1="<?= $y ?>" y2="<?= $y ?>"/>
                <text class="eksen-yazi" x="<?= $sol - 10 ?>" y="<?= $y + 4 ?>" text-anchor="end"><?= $v ?>,0</text>
            <?php endfor; ?>
            <?php foreach ($gecmis as $i => $g): ?>
                <text class="eksen-yazi" x="<?= $xKonum($i) ?>" y="<?= $Y - 12 ?>" text-anchor="middle"><?= e($g['donem']) ?></text>
            <?php endforeach; ?>

            <line class="artiimleci" data-artiimleci x1="0" x2="0" y1="<?= $ust ?>" y2="<?= $ust + $cizimY ?>" hidden/>

            <polyline class="seri-cizgi seri-agno kesikli" points="<?= implode(' ', $noktalar['agno']) ?>"/>
            <polyline class="seri-cizgi seri-ano" points="<?= implode(' ', $noktalar['ano']) ?>"/>
            <?php foreach (['agno', 'ano'] as $s): foreach ($noktalar[$s] as $p): list($px, $py) = explode(',', $p); ?>
                <circle class="seri-nokta seri-<?= $s ?>" cx="<?= $px ?>" cy="<?= $py ?>" r="4"/>
            <?php endforeach; endforeach; ?>

            <text class="dogrudan-etiket" x="<?= $sonX + 12 ?>" y="<?= $etiketY['ano'] + 4 ?>">ANO <?= ortalamaGoster($son['ano']) ?></text>
            <text class="dogrudan-etiket" x="<?= $sonX + 12 ?>" y="<?= $etiketY['agno'] + 4 ?>">AGNO <?= ortalamaGoster($son['agno']) ?></text>

            <?php foreach ($gecmis as $i => $g): ?>
                <rect class="isabet" x="<?= max(0, $xKonum($i) - $sutunG / 2) ?>" y="0" width="<?= $sutunG ?>" height="<?= $Y ?>"
                      data-x="<?= $xKonum($i) ?>" data-donem="<?= e($g['donem']) ?>"
                      data-ano="<?= ortalamaGoster($g['ano']) ?>" data-agno="<?= ortalamaGoster($g['agno']) ?>"/>
            <?php endforeach; ?>
        </svg>
        <div class="grafik-ipucu" data-grafik-ipucu hidden></div>
    </div>
    <details class="grafik-tablo">
        <summary>Tablo olarak göster</summary>
        <table class="tablo tablo-kucuk">
            <thead><tr><th>Dönem</th><th>ANO</th><th>AGNO</th></tr></thead>
            <tbody>
            <?php foreach ($gecmis as $g): ?>
                <tr><td><?= e($g['donem']) ?></td><td><?= ortalamaGoster($g['ano']) ?></td><td><?= ortalamaGoster($g['agno']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </details>
</div>
