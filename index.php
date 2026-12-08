<?php

date_default_timezone_set('Asia/Jakarta');

trait MencatatAktivitas {
    private array $riwayatAktivitas = [];

    public function catatAktivitas(string $aktivitas): void {
        $this->riwayatAktivitas[] = ['waktu' => date('d-m-Y H:i:s'), 'keterangan' => $aktivitas];
    }

    public function tampilkanRiwayatAktivitas(): void {
        if (!$this->riwayatAktivitas) {
            echo '<p>Belum ada aktivitas.</p>';
            return;
        }
        echo '<ul>';
        foreach ($this->riwayatAktivitas as $a) {
            echo '<li>[' . htmlspecialchars($a['waktu']) . '] ' . htmlspecialchars($a['keterangan']) . '</li>';
        }
        echo '</ul>';
    }

    // Dipakai agar riwayat tidak hilang saat halaman dimuat ulang (disimpan di session)
    public function ambilRiwayatAktivitas(): array { return $this->riwayatAktivitas; }
    public function muatRiwayatAktivitas(array $data): void { $this->riwayatAktivitas = $data; }
}

class Storage {
    const HEAD = "<?php exit; ?>\n";

    public static function baca($file) {
        if (!is_file($file)) return null;
        $raw = file_get_contents($file);
        if (strpos($raw, self::HEAD) === 0) $raw = substr($raw, strlen(self::HEAD));
        $d = json_decode($raw, true);
        return is_array($d) ? $d : null;
    }

    public static function tulis($file, $arr) {
        $json = json_encode($arr, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        return @file_put_contents($file, self::HEAD . $json, LOCK_EX) !== false;
    }
}

class Pemeriksaan {
    protected $tanggal, $tempat, $catatan, $pemilik;

    public function __construct($tanggal, $tempat, $catatan, $pemilik) {
        $this->tanggal = $tanggal;
        $this->tempat = $tempat;
        $this->catatan = $catatan;
        $this->pemilik = $pemilik;
    }

    public function getTanggal() { return $this->tanggal; }
    public function getTempat() { return $this->tempat; }
    public function getCatatan() { return $this->catatan; }
    public function getPemilik() { return $this->pemilik; }
}

class PemeriksaanMata extends Pemeriksaan {
    use MencatatAktivitas;

    private $minusKanan, $minusKiri, $silinderKanan, $silinderKiri;

    public function __construct($tanggal, $tempat, $catatan, $pemilik, $minusKanan, $minusKiri, $silinderKanan, $silinderKiri) {
        parent::__construct($tanggal, $tempat, $catatan, $pemilik);
        $this->minusKanan = $minusKanan;
        $this->minusKiri = $minusKiri;
        $this->silinderKanan = $silinderKanan;
        $this->silinderKiri = $silinderKiri;
    }

    public function getMinusKanan() { return $this->minusKanan; }
    public function getMinusKiri() { return $this->minusKiri; }
    public function getSilinderKanan() { return $this->silinderKanan; }
    public function getSilinderKiri() { return $this->silinderKiri; }

    public function tampilkanInformasi(): void {
        $this->catatAktivitas("Pemeriksaan {$this->tanggal} di {$this->tempat} ditampilkan");
    }

    public function toArray() {
        return [
            'tanggal' => $this->tanggal, 'tempat' => $this->tempat,
            'catatan' => $this->catatan, 'pemilik' => $this->pemilik,
            'minus_kanan' => $this->minusKanan, 'minus_kiri' => $this->minusKiri,
            'silinder_kanan' => $this->silinderKanan, 'silinder_kiri' => $this->silinderKiri,
        ];
    }
}

class RiwayatMata {
    use MencatatAktivitas;

    private $data = [];
    private $file;

    public function __construct($file = null) {
        $this->file = $file ?? __DIR__ . '/data.json.php';
        $this->muat();
    }

    private function muat() {
        $rows = Storage::baca($this->file) ?? [];
        foreach ($rows as $r) {
            $this->data[] = new PemeriksaanMata(
                $r['tanggal'], $r['tempat'], $r['catatan'], $r['pemilik'],
                $r['minus_kanan'], $r['minus_kiri'], $r['silinder_kanan'], $r['silinder_kiri']
            );
        }
    }

    private function simpan() {
        Storage::tulis($this->file, array_map(fn($d) => $d->toArray(), $this->data));
    }

    public function tambah($item) {
        $this->data[] = $item;
        $this->simpan();
        $this->catatAktivitas("Menambah pemeriksaan {$item->getTanggal()} di {$item->getTempat()}");
    }
    public function semuaData() { return $this->data; }
    public function ambil($id) { return $this->data[$id] ?? null; }
    public function jumlah() { return count($this->data); }

    public function update($id, $item) {
        if (isset($this->data[$id])) {
            $this->data[$id] = $item;
            $this->simpan();
            $this->catatAktivitas("Mengubah pemeriksaan {$item->getTanggal()} di {$item->getTempat()}");
        }
    }

    public function hapus($id) {
        if (!isset($this->data[$id])) return;
        $item = $this->data[$id];
        $this->catatAktivitas("Menghapus pemeriksaan {$item->getTanggal()} di {$item->getTempat()}");
        unset($this->data[$id]);
        $this->data = array_values($this->data);
        $this->simpan();
    }

    public function milikUser($username) {
        return array_filter($this->data, fn($d) => $d->getPemilik() === $username);
    }

    public static function formatMinus($nilai) {
        return number_format((float)$nilai, 2);
    }
}

class Auth {
    private $users = [];
    private $file;

    public function __construct($file = null) {
        $this->file = $file ?? __DIR__ . '/users.json.php';
        $this->users = Storage::baca($this->file) ?? [];

        if (!$this->users) {
            $this->users = [
                'admin' => ['hash' => password_hash('admin123', PASSWORD_DEFAULT), 'role' => 'admin', 'nama' => 'Administrator'],
                'sinta' => ['hash' => password_hash('user123',  PASSWORD_DEFAULT), 'role' => 'user',  'nama' => 'Sinta'],
            ];
            Storage::tulis($this->file, $this->users);
        }
    }

    public function register($nama, $username, $password, $konfirmasi) {
        $nama = trim($nama);
        $username = strtolower(trim($username));

        if ($nama === '' || mb_strlen($nama) > 40) return 'Nama wajib diisi (maksimal 40 karakter).';
        if (!preg_match('/^[a-z0-9._@-]{3,30}$/', $username)) return 'Username 3-30 karakter: huruf, angka, titik, underscore, @ atau minus.';
        if (strlen($password) < 6) return 'Password minimal 6 karakter.';
        if ($password !== $konfirmasi) return 'Konfirmasi password tidak sama.';
        if (isset($this->users[$username])) return 'Username sudah dipakai, coba yang lain.';

        $this->users[$username] = [
            'hash' => password_hash($password, PASSWORD_DEFAULT),
            'role' => 'user',
            'nama' => $nama,
        ];
        if (!Storage::tulis($this->file, $this->users)) {
            unset($this->users[$username]);
            return 'Gagal menyimpan akun. Pastikan folder project bisa ditulis (write permission).';
        }
        return null;
    }

    public function login($username, $password) {
        $username = strtolower(trim($username));
        if (!isset($this->users[$username])) return false;
        if (!password_verify($password, $this->users[$username]['hash'])) return false;

        session_regenerate_id(true);
        $_SESSION['auth'] = [
            'username' => $username,
            'role'     => $this->users[$username]['role'],
            'nama'     => $this->users[$username]['nama'],
        ];
        return true;
    }

    public function logout() {
        unset($_SESSION['auth'], $_SESSION['aktivitas']);
        session_regenerate_id(true);
    }

    public function check() { return isset($_SESSION['auth']); }
    public function user()  { return $_SESSION['auth'] ?? null; }

    public function jumlahUser() {
        return count(array_filter($this->users, fn($u) => $u['role'] === 'user'));
    }
}

class Authorization {
    private $izin = [
        'admin' => ['lihat_semua'],
        'user'  => ['tambah', 'edit_sendiri', 'hapus_sendiri'],
    ];

    private $role;
    private $username;

    public function __construct($role, $username) {
        $this->role = $role;
        $this->username = $username;
    }

    public function can($aksi) {
        return in_array($aksi, $this->izin[$this->role] ?? [], true);
    }

    public function isAdmin() { return $this->role === 'admin'; }

    public function bolehEdit($item) {
        return $this->can('edit_sendiri') && $item->getPemilik() === $this->username;
    }

    public function bolehHapus($item) {
        return $this->can('hapus_sendiri') && $item->getPemilik() === $this->username;
    }

    public function wajib($diizinkan) {
        if (!$diizinkan) {
            http_response_code(403);
            exit('403 - Kamu tidak punya akses untuk aksi ini. <a href="index.php">Kembali</a>');
        }
    }
}

session_start();
$auth = new Auth();

if (isset($_GET['aksi']) && $_GET['aksi'] === 'logout') {
    $auth->logout();
    header('Location: index.php');
    exit;
}

$tampilLogin = !$auth->check();
$modeDaftar = isset($_GET['halaman']) && $_GET['halaman'] === 'daftar';
$error = '';

if ($tampilLogin) {
    if (isset($_POST['login'])) {
        if ($auth->login($_POST['username'] ?? '', $_POST['password'] ?? '')) {
            header('Location: index.php');
            exit;
        }
        $error = 'Username atau password salah.';
    }

    if (isset($_POST['daftar'])) {
        $modeDaftar = true;
        $error = $auth->register($_POST['nama'] ?? '', $_POST['username'] ?? '', $_POST['password'] ?? '', $_POST['konfirmasi'] ?? '');
        if ($error === null) {
            $auth->login($_POST['username'], $_POST['password']);
            header('Location: index.php');
            exit;
        }
    }
}

if (!$tampilLogin) {
    $me = $auth->user();
    $akses = new Authorization($me['role'], $me['username']);
    $riwayat = new RiwayatMata();
    $riwayat->muatRiwayatAktivitas($_SESSION['aktivitas'] ?? []);

    if (isset($_POST['simpan']) || isset($_POST['update'])) {
        if (isset($_POST['update'])) {
            $id = (int)$_POST['id'];
            $lama = $riwayat->ambil($id);
            $akses->wajib($lama && $akses->bolehEdit($lama));
            $pemilik = $lama->getPemilik();
        } else {
            $akses->wajib($akses->can('tambah'));
            $pemilik = $me['username'];
        }

        $item = new PemeriksaanMata(
            $_POST['tanggal'], $_POST['tempat'], $_POST['catatan'] ?? '', $pemilik,
            $_POST['minus_kanan'], $_POST['minus_kiri'],
            $_POST['silinder_kanan'] ?? 0, $_POST['silinder_kiri'] ?? 0
        );

        isset($_POST['update']) ? $riwayat->update($id, $item) : $riwayat->tambah($item);
        $_SESSION['aktivitas'] = $riwayat->ambilRiwayatAktivitas();
        header('Location: index.php');
        exit;
    }

    if (isset($_POST['hapus'])) {
        $idHapus = (int)$_POST['hapus_id'];
        $target = $riwayat->ambil($idHapus);
        $akses->wajib($target && $akses->bolehHapus($target));
        $riwayat->hapus($idHapus);
        $_SESSION['aktivitas'] = $riwayat->ambilRiwayatAktivitas();
        header('Location: index.php');
        exit;
    }

    $data = $akses->can('lihat_semua') ? $riwayat->semuaData() : $riwayat->milikUser($me['username']);

    $idEdit = isset($_GET['edit']) ? (int)$_GET['edit'] : null;
    $itemEdit = null;
    if ($idEdit !== null) {
        $kandidat = $riwayat->ambil($idEdit);
        if ($kandidat && $akses->bolehEdit($kandidat)) $itemEdit = $kandidat;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $tampilLogin ? ($modeDaftar ? 'Daftar - MyEye' : 'Login - MyEye') : 'MyEye - Pemeriksaan Mata' ?></title>
<style>
* { box-sizing: border-box; }

:root {
    --primary: #a99ae5;
    --primary-dark: #8e7bd1;
    --soft: #ebe6ff;
    --danger: #eea5b8;
    --danger-dark: #e38ba4;
}

body {
    margin: 0;
    font-family: 'Segoe UI', Arial, sans-serif;
    background: #f8f7fc;
    color: #49445e;
}

/* Navbar */
.navbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 12px 24px;
    background: white;
    border-bottom: 1px solid #eeeaf6;
    position: sticky;
    top: 0;
    z-index: 10;
}
.brand { font-weight: 700; color: #7965c9; font-size: 18px; }
.nav-right { display: flex; align-items: center; gap: 14px; }
.user-info { font-weight: 600; color: #625879; }
.badge {
    font-size: 11px;
    padding: 3px 10px;
    border-radius: 20px;
    margin-left: 6px;
    text-transform: uppercase;
    letter-spacing: .5px;
}
.badge.admin { background: #ffd9e3; color: #b5476a; }
.badge.user { background: #d9e5ff; color: #4a6bb5; }
.logout {
    text-decoration: none;
    background: var(--danger);
    color: white;
    padding: 8px 14px;
    border-radius: 10px;
    font-weight: 600;
    font-size: 14px;
}
.logout:hover { background: var(--danger-dark); }

header {
    background: linear-gradient(135deg, #d9e5ff, #eadcff);
    color: #51466d;
    padding: 32px 20px;
    text-align: center;
}
header h1 { margin: 0 0 8px; font-size: 32px; }
header p { margin: 0; color: #6b6085; }

.container { max-width: 1120px; margin: 32px auto; padding: 20px; }

.stat {
    background: var(--soft);
    padding: 22px 25px;
    border-radius: 18px;
    margin-bottom: 24px;
    border: 1px solid #ddd4ff;
}
.stat p { margin: 0 0 8px; }
.stat h2 { margin: 0; color: #7965c9; }

.card {
    background: white;
    padding: 26px;
    border-radius: 20px;
    margin-bottom: 24px;
    box-shadow: 0 6px 24px rgba(105, 89, 145, .06);
    border: 1px solid #eeeaf6;
}
.card h2 { color: #655783; margin: 0 0 22px; }

.grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }

label { display: block; margin-bottom: 8px; font-weight: 600; color: #625879; }

input, textarea {
    width: 100%;
    padding: 12px;
    border: 1px solid #ded8ef;
    border-radius: 11px;
    margin-bottom: 16px;
    font-family: inherit;
    color: #51466d;
    background: #fdfcff;
}
input:focus, textarea:focus {
    outline: none;
    border-color: #b4a4e9;
    box-shadow: 0 0 0 3px #f0ebff;
}

button {
    background: var(--primary);
    color: white;
    padding: 10px 16px;
    border: none;
    border-radius: 10px;
    cursor: pointer;
    font-family: inherit;
    font-weight: 600;
}
button:hover { background: var(--primary-dark); }
button.full { width: 100%; padding: 12px; }
.hapus { background: var(--danger); }
.hapus:hover { background: var(--danger-dark); }

.kembali {
    background: #c9c3da;
    text-decoration: none;
    color: #51466d;
    padding: 10px 16px;
    border-radius: 10px;
    display: inline-block;
    margin-left: 5px;
    font-weight: 600;
}

/* Tabel */
.table-wrap { overflow-x: auto; border-radius: 12px; }
table { width: 100%; min-width: 950px; border-collapse: collapse; }
th, td {
    border-bottom: 1px solid #eeeaf5;
    padding: 14px 12px;
    text-align: left;
    vertical-align: middle;
    white-space: nowrap;
}
th { background: #f1edff; color: #655783; }
td.kolom-catatan {
    white-space: normal;
    min-width: 150px;
    max-width: 260px;
    overflow-wrap: anywhere;
}

.aksi { display: flex; align-items: center; gap: 8px; }
.aksi form { margin: 0; }
.aksi a { text-decoration: none; }

.catatan-bawah { color: #9791aa; font-size: 13px; text-align: center; padding-bottom: 10px; }

/* Halaman login / daftar */
.login-page {
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    background: linear-gradient(135deg, #d9e5ff, #eadcff);
    padding: 16px;
}
.login-box { width: 100%; max-width: 400px; text-align: center; margin: 0; }
.login-box h1 { margin: 0 0 6px; color: #655783; }
.login-box .sub { margin: 0 0 22px; color: #8a80a3; }
.login-box form { text-align: left; }
.alert {
    background: #ffe3ea;
    color: #b5476a;
    padding: 10px 14px;
    border-radius: 10px;
    margin-bottom: 16px;
    font-size: 14px;
}
.ganti { margin: 18px 0 0; font-size: 14px; }
.ganti a { color: #7965c9; font-weight: 600; text-decoration: none; }
.ganti a:hover { text-decoration: underline; }
.demo { margin: 10px 0 0; font-size: 12px; color: #9791aa; }

/* Dashboard admin */
.admin-hero {
    position: relative;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: linear-gradient(135deg, #f3e8ff, #ffe6f0 55%, #e3efff);
    border: 1px solid #eadcf8;
    border-radius: 24px;
    padding: 28px 32px;
    margin-bottom: 20px;
    box-shadow: 0 8px 28px rgba(150, 120, 200, .12);
}
.admin-hero::before, .admin-hero::after {
    content: '';
    position: absolute;
    border-radius: 50%;
    background: rgba(255, 255, 255, .55);
}
.admin-hero::before { width: 120px; height: 120px; right: 70px; top: -50px; }
.admin-hero::after  { width: 70px; height: 70px; left: 45%; bottom: -30px; }
.hero-text { position: relative; z-index: 1; }
.hero-text h2 { margin: 0 0 6px; font-size: 26px; color: #6a55a8; }
.hero-text p { margin: 0; color: #8a7aa8; }
.hero-deco {
    position: relative;
    z-index: 1;
    font-size: 56px;
    animation: goyang 3s ease-in-out infinite;
}
@keyframes goyang {
    0%, 100% { transform: rotate(-8deg) translateY(0); }
    50% { transform: rotate(8deg) translateY(-6px); }
}

.admin-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}
.admin-card {
    border-radius: 20px;
    padding: 20px 22px;
    border: 1px solid rgba(255, 255, 255, .8);
    box-shadow: 0 6px 20px rgba(120, 100, 160, .08);
    transition: transform .2s, box-shadow .2s;
}
.admin-card:hover { transform: translateY(-4px); box-shadow: 0 12px 26px rgba(120, 100, 160, .16); }
.admin-card .icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 44px;
    border-radius: 14px;
    background: rgba(255, 255, 255, .75);
    font-size: 22px;
    margin-bottom: 12px;
}
.admin-card p { margin: 0 0 4px; font-size: 14px; font-weight: 600; color: #6b6085; }
.admin-card h3 { margin: 0; font-size: 34px; color: #4f4470; }
.admin-card h3.kecil { font-size: 22px; padding: 6px 0 5px; }
.c-lavender { background: #ece5ff; }
.c-pink { background: #ffe6ee; }
.c-blue { background: #e2eeff; }
.c-mint { background: #dcf6ec; }

@media (max-width: 650px) {
    .admin-hero { padding: 22px; }
    .hero-text h2 { font-size: 22px; }
    .hero-deco { font-size: 42px; }
    .grid { grid-template-columns: 1fr; }
    .container { padding: 12px; }
    .card { padding: 20px; }
    .navbar { padding: 10px 14px; }
}
</style>
</head>

<?php if ($tampilLogin): ?>
<!-- ================= HALAMAN LOGIN / DAFTAR ================= -->
<body class="login-page">
<div class="login-box card">
    <h1>♡ MyEye ♡</h1>
    <p class="sub">Little diary of my eye health ✿</p>

    <?php if ($error): ?><div class="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <?php if ($modeDaftar): ?>
        <form method="POST" action="index.php?halaman=daftar">
            <label>Nama</label>
            <input type="text" name="nama" value="<?= htmlspecialchars($_POST['nama'] ?? '') ?>" required autofocus>
            <label>Username</label>
            <input type="text" name="username" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" required autocapitalize="off" autocomplete="username" spellcheck="false" placeholder="bebas, minimal 3 karakter">
            <label>Password</label>
            <input type="password" name="password" required autocomplete="new-password" placeholder="minimal 6 karakter">
            <label>Konfirmasi password</label>
            <input type="password" name="konfirmasi" required autocomplete="new-password">
            <button name="daftar" class="full">Daftar</button>
        </form>
        <p class="ganti">Sudah punya akun? <a href="index.php">Masuk</a></p>
    <?php else: ?>
        <form method="POST" action="index.php">
            <label>Username</label>
            <input type="text" name="username" required autofocus autocapitalize="off" autocomplete="username" spellcheck="false">
            <label>Password</label>
            <input type="password" name="password" required autocomplete="current-password">
            <button name="login" class="full">Masuk</button>
        </form>
        <p class="ganti">Belum punya akun? <a href="index.php?halaman=daftar">Daftar</a></p>
    <?php endif; ?>
</div>
</body>

<?php else: ?>
<!-- ================= HALAMAN UTAMA ================= -->
<body>
<nav class="navbar">
    <span class="brand">♡ MyEye</span>
    <div class="nav-right">
        <span class="user-info">
            <?= htmlspecialchars($me['nama']) ?>
            <span class="badge <?= htmlspecialchars($me['role']) ?>"><?= htmlspecialchars($me['role']) ?></span>
        </span>
        <a class="logout" href="index.php?aksi=logout">Logout</a>
    </div>
</nav>

<header>
    <h1>♡ MyEye ♡</h1>
    <p>Little diary of my eye health ✿</p>
</header>

<div class="container">
    <?php if ($akses->isAdmin()):
        $pemilikAktif = count(array_unique(array_map(fn($d) => $d->getPemilik(), $data)));
        $tglTerbaru = $data ? date('d M Y', strtotime(max(array_map(fn($d) => $d->getTanggal(), $data)))) : '-';
    ?>
    <div class="admin-hero">
        <div class="hero-text">
            <h2>Halo, Admin! ✿</h2>
            <p>Ini ringkasan diary mata semua pengguna MyEye ♡</p>
        </div>
        <span class="hero-deco">👓</span>
    </div>

    <div class="admin-grid">
        <div class="admin-card c-lavender">
            <span class="icon">👁️</span>
            <p>Total Catatan</p>
            <h3><?= count($data) ?></h3>
        </div>
        <div class="admin-card c-pink">
            <span class="icon">🌸</span>
            <p>Pengguna Terdaftar</p>
            <h3><?= $auth->jumlahUser() ?></h3>
        </div>
        <div class="admin-card c-blue">
            <span class="icon">🎀</span>
            <p>Pengguna Aktif</p>
            <h3><?= $pemilikAktif ?></h3>
        </div>
        <div class="admin-card c-mint">
            <span class="icon">📅</span>
            <p>Periksa Terbaru</p>
            <h3 class="kecil"><?= $tglTerbaru ?></h3>
        </div>
    </div>
    <?php else: ?>
    <div class="stat">
        <p>Total pemeriksaan kamu</p>
        <h2><?= count($data) ?> Catatan</h2>
    </div>
    <?php endif; ?>

<?php if ($akses->can('tambah')): ?>
    <div class="card">
        <h2><?= $itemEdit ? 'Edit Pemeriksaan' : 'Tambah Pemeriksaan' ?></h2>
        <form method="POST">
            <?php if ($itemEdit): ?>
                <input type="hidden" name="id" value="<?= $idEdit ?>">
            <?php endif; ?>

            <div class="grid">
                <div>
                    <label>Tanggal pemeriksaan</label>
                    <input type="date" name="tanggal" value="<?= $itemEdit ? htmlspecialchars($itemEdit->getTanggal()) : '' ?>" required>
                </div>
                <div>
                    <label>Tempat pemeriksaan</label>
                    <input type="text" name="tempat" value="<?= $itemEdit ? htmlspecialchars($itemEdit->getTempat()) : '' ?>" placeholder="Optik / Klinik" required>
                </div>
            </div>

            <div class="grid">
                <div>
                    <label>Minus mata kanan (OD)</label>
                    <input type="number" step="0.25" min="0" name="minus_kanan" value="<?= $itemEdit ? htmlspecialchars((string)$itemEdit->getMinusKanan()) : '' ?>" placeholder="1.00" required>
                </div>
                <div>
                    <label>Minus mata kiri (OS)</label>
                    <input type="number" step="0.25" min="0" name="minus_kiri" value="<?= $itemEdit ? htmlspecialchars((string)$itemEdit->getMinusKiri()) : '' ?>" placeholder="1.50" required>
                </div>
            </div>

            <div class="grid">
                <div>
                    <label>Silinder kanan (opsional)</label>
                    <input type="number" step="0.25" name="silinder_kanan" value="<?= $itemEdit ? htmlspecialchars((string)$itemEdit->getSilinderKanan()) : '' ?>" placeholder="0">
                </div>
                <div>
                    <label>Silinder kiri (opsional)</label>
                    <input type="number" step="0.25" name="silinder_kiri" value="<?= $itemEdit ? htmlspecialchars((string)$itemEdit->getSilinderKiri()) : '' ?>" placeholder="0">
                </div>
            </div>

            <label>Catatan</label>
            <textarea name="catatan" rows="3" placeholder="Catatan pemeriksaan"><?= $itemEdit ? htmlspecialchars($itemEdit->getCatatan()) : '' ?></textarea>

            <button name="<?= $itemEdit ? 'update' : 'simpan' ?>"><?= $itemEdit ? 'Simpan Perubahan' : 'Simpan Pemeriksaan' ?></button>
            <?php if ($itemEdit): ?>
                <a class="kembali" href="index.php">Batal</a>
            <?php endif; ?>
        </form>
    </div>
<?php endif; ?>

    <div class="card">
        <h2>Riwayat Pemeriksaan</h2>
        <?php if (!$data): ?>
            <p>Belum ada data pemeriksaan.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <?php if ($akses->isAdmin()): ?><th>Pemilik</th><?php endif; ?>
                            <th>Tempat</th><th>OD</th><th>OS</th>
                            <th>Silinder OD</th><th>Silinder OS</th><th>Catatan</th><?php if (!$akses->isAdmin()): ?><th>Aksi</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($data as $i => $item): $item->tampilkanInformasi(); ?>
                        <tr>
                            <td><?= htmlspecialchars($item->getTanggal()) ?></td>
                            <?php if ($akses->isAdmin()): ?><td><?= htmlspecialchars($item->getPemilik()) ?></td><?php endif; ?>
                            <td><?= htmlspecialchars($item->getTempat()) ?></td>
                            <td>-<?= RiwayatMata::formatMinus($item->getMinusKanan()) ?></td>
                            <td>-<?= RiwayatMata::formatMinus($item->getMinusKiri()) ?></td>
                            <td><?= RiwayatMata::formatMinus($item->getSilinderKanan()) ?></td>
                            <td><?= RiwayatMata::formatMinus($item->getSilinderKiri()) ?></td>
                            <td class="kolom-catatan"><?= htmlspecialchars($item->getCatatan()) ?></td>
                            <?php if (!$akses->isAdmin()): ?>
                            <td>
                                <div class="aksi">
                                    <?php if ($akses->bolehEdit($item)): ?>
                                        <a href="index.php?edit=<?= $i ?>"><button type="button">Edit</button></a>
                                    <?php endif; ?>
                                    <?php if ($akses->bolehHapus($item)): ?>
                                        <form method="POST" onsubmit="return confirm('Hapus catatan ini?')">
                                            <input type="hidden" name="hapus_id" value="<?= $i ?>">
                                            <button class="hapus" name="hapus">Hapus</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

<?php if (!$akses->isAdmin()): ?>
    <div class="card">
        <h2>Aktivitas Kamu</h2>
        <?php $riwayat->tampilkanRiwayatAktivitas(); ?>
    </div>
<?php endif; ?>

    <div class="card">
        <h2>Riwayat Aktivitas per Data</h2>
        <?php if (!$data): ?>
            <p>Belum ada aktivitas.</p>
        <?php endif; ?>
        <?php $no = 1; foreach ($data as $item): ?>
            <strong>Data <?= $no++ ?> (<?= htmlspecialchars($item->getPemilik()) ?>)</strong>
            <?php $item->tampilkanRiwayatAktivitas(); ?>
        <?php endforeach; ?>
    </div>

    <p class="catatan-bawah">Catatan pribadi pemeriksaan mata, bukan diagnosis medis.</p>
</div>
</body>
<?php endif; ?>
</html>