<?php
/**
 * TEBAK KATA - Game Hangman sederhana berbasis PHP (session + JSON leaderboard)
 * Jalankan: php -S localhost:8000   lalu buka http://localhost:8000
 */
session_start();

const MAX_SALAH   = 6;
const BIAYA_HINT  = 15;
const FILE_SKOR   = __DIR__ . '/data/leaderboard.json';

$BANK_KATA = [
    'Hewan'    => ['KUCING', 'HARIMAU', 'GAJAH', 'JERAPAH', 'KANGURU', 'LUMBA LUMBA', 'BURUNG HANTU', 'KOMODO', 'ORANGUTAN', 'KUPU KUPU'],
    'Buah'     => ['SEMANGKA', 'DURIAN', 'RAMBUTAN', 'MANGGIS', 'ALPUKAT', 'NANAS', 'SALAK', 'MARKISA', 'BELIMBING', 'SIRSAK'],
    'Kota'     => ['SALATIGA', 'SEMARANG', 'JAKARTA', 'SURABAYA', 'YOGYAKARTA', 'BANDUNG', 'MAKASSAR', 'DENPASAR', 'MEDAN', 'JAYAPURA'],
    'Koding'   => ['PHP', 'JAVASCRIPT', 'DATABASE', 'VARIABEL', 'FUNGSI', 'ARRAY', 'SESSION', 'SERVER', 'FRAMEWORK', 'ALGORITMA'],
    'Makanan'  => ['RENDANG', 'NASI GORENG', 'SATE', 'BAKSO', 'GUDEG', 'PEMPEK', 'SOTO', 'MARTABAK', 'GADO GADO', 'RAWON'],
];

/* ---------- Helper ---------- */
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function bacaSkor(): array {
    if (!is_file(FILE_SKOR)) return [];
    $data = json_decode((string)file_get_contents(FILE_SKOR), true);
    return is_array($data) ? $data : [];
}

function simpanSkor(string $nama, int $skor, int $kata): void {
    if ($skor <= 0) return;
    if (!is_dir(dirname(FILE_SKOR))) mkdir(dirname(FILE_SKOR), 0777, true);
    $list   = bacaSkor();
    $list[] = ['nama' => $nama, 'skor' => $skor, 'kata' => $kata, 'tanggal' => date('d/m/Y H:i')];
    usort($list, fn($a, $b) => $b['skor'] <=> $a['skor']);
    file_put_contents(FILE_SKOR, json_encode(array_slice($list, 0, 10), JSON_PRETTY_PRINT), LOCK_EX);
}

function kataBaru(array $bank): void {
    $kategori = array_rand($bank);
    $kata     = $bank[$kategori][array_rand($bank[$kategori])];
    $_SESSION['kategori'] = $kategori;
    $_SESSION['kata']     = $kata;
    $_SESSION['tebakan']  = [];
    $_SESSION['salah']    = 0;
    $_SESSION['status']   = 'main'; // main | menang | kalah
}

function sudahTerbuka(): bool {
    foreach (str_split($_SESSION['kata']) as $h) {
        if ($h !== ' ' && !in_array($h, $_SESSION['tebakan'], true)) return false;
    }
    return true;
}

function flash(string $pesan, string $tipe = 'info'): void { $_SESSION['flash'] = [$pesan, $tipe]; }

/* ---------- Proses aksi (POST -> Redirect -> GET) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    switch ($aksi) {
        case 'mulai':
            $nama = trim($_POST['nama'] ?? '');
            $nama = mb_substr(preg_replace('/[^\p{L}\p{N} _-]/u', '', $nama), 0, 15);
            $_SESSION = ['nama' => $nama !== '' ? $nama : 'Pemain', 'skor' => 0, 'streak' => 0, 'jumlahKata' => 0];
            kataBaru($BANK_KATA);
            break;

        case 'tebak':
            if (($_SESSION['status'] ?? '') !== 'main') break;
            $huruf = strtoupper(substr($_POST['huruf'] ?? '', 0, 1));
            if (!preg_match('/^[A-Z]$/', $huruf) || in_array($huruf, $_SESSION['tebakan'], true)) break;

            $_SESSION['tebakan'][] = $huruf;
            $jumlah = substr_count($_SESSION['kata'], $huruf);

            if ($jumlah > 0) {
                $_SESSION['skor'] += 10 * $jumlah;
                if (sudahTerbuka()) {
                    $_SESSION['streak']++;
                    $_SESSION['jumlahKata']++;
                    $bonus = 50 + ($_SESSION['streak'] * 10) + ((MAX_SALAH - $_SESSION['salah']) * 5);
                    $_SESSION['skor']  += $bonus;
                    $_SESSION['status'] = 'menang';
                    flash("🎉 Mantap! Bonus +$bonus poin (streak x{$_SESSION['streak']})", 'sukses');
                }
            } else {
                $_SESSION['salah']++;
                if ($_SESSION['salah'] >= MAX_SALAH) {
                    $_SESSION['status'] = 'kalah';
                    simpanSkor($_SESSION['nama'], $_SESSION['skor'], $_SESSION['jumlahKata']);
                    flash("💀 Game over! Kata yang benar: {$_SESSION['kata']}", 'gagal');
                }
            }
            break;

        case 'hint':
            if (($_SESSION['status'] ?? '') !== 'main') break;
            if ($_SESSION['skor'] < BIAYA_HINT) { flash('Poin kamu belum cukup untuk hint 😅', 'gagal'); break; }
            $sisa = array_values(array_diff(array_unique(str_split(str_replace(' ', '', $_SESSION['kata']))), $_SESSION['tebakan']));
            if ($sisa) {
                $h = $sisa[array_rand($sisa)];
                $_SESSION['tebakan'][] = $h;
                $_SESSION['skor'] -= BIAYA_HINT;
                flash("💡 Hint: huruf \"$h\" dibuka (-" . BIAYA_HINT . " poin)");
                if (sudahTerbuka()) {
                    $_SESSION['streak']++;
                    $_SESSION['jumlahKata']++;
                    $_SESSION['skor'] += 50;
                    $_SESSION['status'] = 'menang';
                }
            }
            break;

        case 'lanjut':
            if (($_SESSION['status'] ?? '') === 'menang') kataBaru($BANK_KATA);
            break;

        case 'keluar':
            if (($_SESSION['status'] ?? '') === 'main' || ($_SESSION['status'] ?? '') === 'menang') {
                simpanSkor($_SESSION['nama'] ?? 'Pemain', $_SESSION['skor'] ?? 0, $_SESSION['jumlahKata'] ?? 0);
            }
            $_SESSION = [];
            break;
    }
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
}

$sedangMain = isset($_SESSION['kata']);
$flash      = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$leaderboard = bacaSkor();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tebak Kata - Game PHP</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="container">
    <header>
        <h1>🎯 TEBAK <span>KATA</span></h1>
        <p class="subtitle">Tebak hurufnya sebelum si stickman tergantung!</p>
    </header>

<?php if (!$sedangMain): ?>
    <!-- ================= LAYAR AWAL ================= -->
    <div class="grid">
        <section class="card">
            <h2>Mulai Bermain</h2>
            <form method="post" class="form-mulai">
                <input type="hidden" name="aksi" value="mulai">
                <input type="text" name="nama" placeholder="Nama kamu..." maxlength="15" autofocus required>
                <button type="submit" class="btn btn-utama">▶ MAIN</button>
            </form>
            <ul class="aturan">
                <li>✅ Huruf benar: <b>+10</b> poin per huruf</li>
                <li>🏆 Kata selesai: <b>+50</b> + bonus streak & nyawa sisa</li>
                <li>💡 Hint: buka 1 huruf, biaya <b><?= BIAYA_HINT ?></b> poin</li>
                <li>❌ Salah <?= MAX_SALAH ?>x = game over</li>
                <li>⌨️ Bisa pakai keyboard fisik juga!</li>
            </ul>
        </section>

        <section class="card">
            <h2>🏅 Papan Skor</h2>
            <?php if (!$leaderboard): ?>
                <p class="kosong">Belum ada skor. Jadilah yang pertama!</p>
            <?php else: ?>
                <table class="papan">
                    <tr><th>#</th><th>Nama</th><th>Skor</th><th>Kata</th></tr>
                    <?php foreach ($leaderboard as $i => $row): ?>
                        <tr>
                            <td><?= ['🥇','🥈','🥉'][$i] ?? $i + 1 ?></td>
                            <td><?= e($row['nama']) ?></td>
                            <td><b><?= (int)$row['skor'] ?></b></td>
                            <td><?= (int)$row['kata'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            <?php endif; ?>
        </section>
    </div>

<?php else:
    $kata    = $_SESSION['kata'];
    $tebakan = $_SESSION['tebakan'];
    $salah   = $_SESSION['salah'];
    $status  = $_SESSION['status'];
?>
    <!-- ================= LAYAR GAME ================= -->
    <div class="statusbar">
        <div>👤 <b><?= e($_SESSION['nama']) ?></b></div>
        <div>⭐ Skor: <b><?= $_SESSION['skor'] ?></b></div>
        <div>🔥 Streak: <b><?= $_SESSION['streak'] ?></b></div>
        <div>❤️ Nyawa: <b><?= str_repeat('♥', MAX_SALAH - $salah) . str_repeat('♡', $salah) ?></b></div>
    </div>

    <?php if ($flash): ?>
        <div class="flash <?= e($flash[1]) ?>"><?= e($flash[0]) ?></div>
    <?php endif; ?>

    <section class="card arena <?= $status ?>">
        <svg class="tiang" viewBox="0 0 200 220" aria-label="hangman">
            <line x1="20" y1="210" x2="180" y2="210" />
            <line x1="50" y1="210" x2="50" y2="15" />
            <line x1="50" y1="15" x2="130" y2="15" />
            <line x1="130" y1="15" x2="130" y2="40" />
            <?php if ($salah >= 1): ?><circle class="part" cx="130" cy="58" r="18" /><?php endif; ?>
            <?php if ($salah >= 2): ?><line class="part" x1="130" y1="76" x2="130" y2="135" /><?php endif; ?>
            <?php if ($salah >= 3): ?><line class="part" x1="130" y1="90" x2="105" y2="115" /><?php endif; ?>
            <?php if ($salah >= 4): ?><line class="part" x1="130" y1="90" x2="155" y2="115" /><?php endif; ?>
            <?php if ($salah >= 5): ?><line class="part" x1="130" y1="135" x2="108" y2="170" /><?php endif; ?>
            <?php if ($salah >= 6): ?><line class="part" x1="130" y1="135" x2="152" y2="170" /><?php endif; ?>
        </svg>

        <div class="main-area">
            <div class="kategori">Kategori: <b><?= e($_SESSION['kategori']) ?></b> · <?= strlen(str_replace(' ', '', $kata)) ?> huruf</div>

            <div class="kata">
                <?php foreach (str_split($kata) as $h): ?>
                    <?php if ($h === ' '): ?>
                        <span class="spasi"></span>
                    <?php else:
                        $buka = in_array($h, $tebakan, true) || $status === 'kalah';
                        $kelas = $buka ? (in_array($h, $tebakan, true) ? 'buka' : 'buka terlewat') : '';
                    ?>
                        <span class="huruf <?= $kelas ?>"><?= $buka ? $h : '' ?></span>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>

            <?php if ($status === 'main'): ?>
                <form method="post" class="keyboard" id="keyboard">
                    <input type="hidden" name="aksi" value="tebak">
                    <?php foreach (range('A', 'Z') as $h):
                        $dipakai = in_array($h, $tebakan, true);
                        $kelas = $dipakai ? (str_contains($kata, $h) ? 'benar' : 'salah') : '';
                    ?>
                        <button type="submit" name="huruf" value="<?= $h ?>" class="key <?= $kelas ?>" <?= $dipakai ? 'disabled' : '' ?>><?= $h ?></button>
                    <?php endforeach; ?>
                </form>
                <div class="aksi">
                    <form method="post"><input type="hidden" name="aksi" value="hint">
                        <button class="btn btn-hint" <?= $_SESSION['skor'] < BIAYA_HINT ? 'disabled' : '' ?>>💡 Hint (-<?= BIAYA_HINT ?>)</button>
                    </form>
                    <form method="post"><input type="hidden" name="aksi" value="keluar">
                        <button class="btn btn-keluar">🚪 Simpan & Keluar</button>
                    </form>
                </div>

            <?php elseif ($status === 'menang'): ?>
                <div class="hasil">
                    <h2>🎉 Benar!</h2>
                    <form method="post"><input type="hidden" name="aksi" value="lanjut">
                        <button class="btn btn-utama" autofocus>Kata Berikutnya ➜</button>
                    </form>
                    <form method="post"><input type="hidden" name="aksi" value="keluar">
                        <button class="btn btn-keluar">🚪 Simpan & Keluar</button>
                    </form>
                </div>

            <?php else: ?>
                <div class="hasil">
                    <h2>💀 Game Over</h2>
                    <p>Skor akhir: <b><?= $_SESSION['skor'] ?></b> · Kata ditebak: <b><?= $_SESSION['jumlahKata'] ?></b></p>
                    <form method="post"><input type="hidden" name="aksi" value="keluar">
                        <button class="btn btn-utama" autofocus>🏠 Kembali ke Menu</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

    <footer>Dibuat dengan ❤️ menggunakan PHP · QCoder UKSW</footer>
</div>

<script>
// Dukungan keyboard fisik: tekan huruf A-Z untuk menebak
document.addEventListener('keydown', function (ev) {
    if (ev.ctrlKey || ev.altKey || ev.metaKey || document.activeElement.tagName === 'INPUT') return;
    const huruf = ev.key.toUpperCase();
    if (!/^[A-Z]$/.test(huruf)) return;
    const btn = document.querySelector('#keyboard button[value="' + huruf + '"]:not([disabled])');
    if (btn) btn.click();
});
</script>
</body>
</html>
