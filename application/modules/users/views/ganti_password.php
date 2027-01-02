<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">

<style>
  body { margin:0; background:#222d32; }
  .ganti { display:flex; align-items:center; justify-content:center; min-height:100vh; padding:24px 16px; font:14px/1.5 Poppins, "Segoe UI", sans-serif; color:#1e293b; }
  .ganti .kartu { width:100%; max-width:420px; padding:28px; border-radius:10px; background:#fff; }
  .ganti h1 { margin:0 0 6px; font:600 21px/1.3 Poppins, "Segoe UI", sans-serif; }
  .ganti .alasan { margin:0 0 20px; color:#475569; }
  .ganti .pesan { margin:0 0 16px; padding:10px 12px; border:1px solid #fecaca; border-radius:6px; background:#fef2f2; color:#b91c1c; }
  .ganti .pesan ul { margin:0; padding-left:18px; }
  .ganti label { display:block; margin:0 0 5px; font-weight:600; }
  .ganti .isian { margin-bottom:16px; }
  .ganti .isian input { width:100%; height:44px; padding:0 12px; border:1px solid #7c8a9c; border-radius:6px; background:#fff; color:#1e293b; }
  .ganti .isian input[aria-invalid=true] { border-color:#b91c1c; }
  .ganti .tampil { display:flex; align-items:center; gap:8px; min-height:32px; margin-bottom:14px; font-weight:400; cursor:pointer; }
  .ganti .tampil input { width:18px; height:18px; margin:0; }
  .ganti .aturan { margin:-6px 0 16px; padding:0; list-style:none; font-size:13px; color:#475569; }
  .ganti .aturan li { display:flex; justify-content:space-between; align-items:center; gap:12px; padding:3px 0; }
  .ganti .aturan .fa { width:18px; font-size:16px; text-align:center; }
  .ganti .aturan .ya { color:#166534; }
  .ganti .aturan .tidak { color:#b91c1c; }
  @media (prefers-reduced-motion:no-preference) {
    .ganti .aturan .ya .fa, .ganti .aturan .tidak .fa { animation:muncul .18s ease-out; }
    @keyframes muncul { from { transform:scale(.4); opacity:0; } }
  }
  .ganti .utama { width:100%; min-height:44px; border:0; border-radius:6px; background:#2e7aab; color:#fff; font-weight:600; }
  .ganti .utama:hover { background:#25658e; }
  .ganti .keluar { display:block; margin-top:8px; padding:12px; text-align:center; color:#25658e; text-decoration:underline; }
  .ganti :focus-visible { outline:2px solid #2e7aab; outline-offset:2px; }
  @media (max-width:560px) { .ganti .kartu { padding:22px 18px; } }
</style>

<div class="ganti">
  <div class="kartu">
    <h1>Ganti password Anda</h1>
    <p class="alasan">
      <?php if (empty($user->password_changed_at)) : ?>
        Aturan password sudah diperbarui. Buat password baru untuk melanjutkan. Password baru berlaku 3 bulan.
      <?php else : ?>
        Password Anda terakhir diganti <?= tgl_indo(substr($user->password_changed_at, 0, 10)) ?> dan sudah lewat 3 bulan. Buat password baru untuk melanjutkan.
      <?php endif; ?>
    </p>

    <?php if ($salah) : ?>
      <div class="pesan" role="alert">
        <ul>
          <?php foreach ($salah as $pesan) : ?>
            <li><?= html_escape($pesan) ?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <?= form_open('users/ganti_password') ?>
      <div class="isian">
        <label for="lama">Password lama</label>
        <input type="password" id="lama" name="lama" autocomplete="current-password" required <?= isset($salah['lama']) ? 'aria-invalid="true"' : '' ?>>
      </div>
      <div class="isian">
        <label for="baru">Password baru</label>
        <input type="password" id="baru" name="baru" autocomplete="new-password" aria-describedby="aturan" required <?= isset($salah['baru']) ? 'aria-invalid="true"' : '' ?>>
      </div>
      <ul class="aturan" id="aturan">
        <li><span>Minimal 8 karakter</span><i class="fa fa-circle-o" aria-hidden="true"></i><span class="sr-only"></span></li>
        <li><span>Huruf besar</span><i class="fa fa-circle-o" aria-hidden="true"></i><span class="sr-only"></span></li>
        <li><span>Huruf kecil</span><i class="fa fa-circle-o" aria-hidden="true"></i><span class="sr-only"></span></li>
        <li><span>Angka</span><i class="fa fa-circle-o" aria-hidden="true"></i><span class="sr-only"></span></li>
        <li><span>Simbol, misalnya ! @ # $</span><i class="fa fa-circle-o" aria-hidden="true"></i><span class="sr-only"></span></li>
      </ul>
      <div class="isian">
        <label for="ulang">Ulangi password baru</label>
        <input type="password" id="ulang" name="ulang" autocomplete="new-password" required <?= isset($salah['ulang']) ? 'aria-invalid="true"' : '' ?>>
      </div>
      <label class="tampil"><input type="checkbox" id="tampil"> Tampilkan password</label>
      <button type="submit" class="utama">Simpan password</button>
    <?= form_close() ?>
    <a class="keluar" href="<?= site_url('users/logout') ?>">Sign out</a>
  </div>
</div>

<script>
  // Hanya panduan saat mengetik, urutannya sama dengan daftar di atas. Penentunya MY_Form_validation::password_kuat().
  (function() {
    var cek = [/^[^]{8,}$/u, /[A-Z]/, /[a-z]/, /[0-9]/, /[^\p{L}\p{N}\s]/u];
    var baru = document.getElementById('baru');
    var tampil = document.getElementById('tampil');

    function tandai() {
      document.querySelectorAll('#aturan li').forEach(function(li, i) {
        // Isian kosong tetap netral, supaya form yang baru dibuka tidak langsung penuh tanda silang.
        var status = !baru.value ? '' : cek[i].test(baru.value) ? 'ya' : 'tidak';
        li.className = status;
        li.querySelector('.fa').className = 'fa ' + ({ ya: 'fa-check', tidak: 'fa-times' }[status] || 'fa-circle-o');
        li.lastElementChild.textContent = status === 'ya' ? 'Terpenuhi' : 'Belum';
      });
    }

    baru.addEventListener('input', tandai);
    tampil.addEventListener('change', function() {
      ['lama', 'baru', 'ulang'].forEach(function(id) {
        document.getElementById(id).type = tampil.checked ? 'text' : 'password';
      });
    });
    tandai();
  })();
</script>
