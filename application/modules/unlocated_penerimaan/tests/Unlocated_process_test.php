<?php
// docker exec sendigs_ss php /var/www/html/application/modules/unlocated_penerimaan/tests/Unlocated_process_test.php --isolated-local-db
require __DIR__ . '/unl_harness.php';
require dirname(__DIR__) . '/libraries/Unlocated_journal.php';
require dirname(__DIR__) . '/models/Unlocated_penerimaan_model.php';

$m = unl_fixture();
try {
    $ci = unl_ci();
    $erp = T_ERP;
    // U-A: transfer dipecah 15.000.000 Penerimaan Piutang + 500.000 Unlocated (STM).
    list($uaPiutang, $uaUnl) = unl_txn($m, 9001, 18, '2026-11-10', 15500000, 0, 'TRSF CR MADA WIKRI INV 189', array(array(1, 15000000), array(2, 500000)));
    list($ub) = unl_txn($m, 9002, 20, '2026-11-11', 30000000, 0, 'TRSF CR PT KERETA API INDONESIA', array(array(2, 30000000)));
    list($pend) = unl_txn($m, 9003, 18, '0000-00-00', 2000000, 0, 'SETORAN PEND', array(array(2, 2000000)));
    list($keluar) = unl_txn($m, 9004, 18, '2026-11-12', 0, 750000, 'BIAYA KELUAR', array(array(2, 750000)));
    list($unmapped) = unl_txn($m, 9005, 2, '2026-11-12', 100000, 0, 'REKENING PRIBADI', array(array(2, 100000)));
    list($ud) = unl_txn($m, 9006, 21, '2026-11-18', 2000000, 0, 'SETORAN TUNAI 1811', array(array(2, 2000000)));
    list($ue) = unl_txn($m, 9007, 20, '2026-12-19', 6000000, 0, 'TRF MASUK SURYA BANGUN FAJAR', array(array(2, 6000000)));
    $m->query("INSERT INTO `$erp`.tr_kwitansi_deposit (no_kwitansi,tanggal_kwitansi,id_customer,nm_customer,id_company,po_customer,nilai_kwitansi,status,created_by,created_date)
        VALUES ('KD/2026/11/0007','2026-11-01','C1','PT SURYA BANGUN FAJAR','4','-',6000000,'MENUNGGU_PEMBAYARAN','1',NOW())");
    $j = new Unlocated_journal($ci);

    echo "Preview (UNL-02)\n";
    $p = $j->preview($ub);
    check($p['error'] === null && count($p['lines']) === 2, 'preview tanpa error, 2 baris jurnal');
    check($p['company'] !== '' && $p['owner'] === '4', 'company dari pemilik rekening OCBC = VUCA (4)');
    check($p['lines'][0]['coa'] === '1101-02-03' && $p['lines'][0]['debit'] === 3000000000 && $p['lines'][0]['credit'] === 0, 'Dr Bank OCBC 30.000.000');
    check($p['lines'][1]['coa'] === T_COA && $p['lines'][1]['credit'] === 3000000000, 'Cr Penerimaan Belum Teridentifikasi 30.000.000');
    check($p['lines'][0]['date'] === '2026-11-11', 'tanggal jurnal = tanggal rekening koran');
    $p = $j->preview($uaUnl);
    check(count($p['splits']) === 2, 'rincian transaksi dipecah tampil (2 split)');

    echo "COA belum diisi: tetap bisa diproses, hanya peringatan\n";
    $ci->config->items['coa_penerimaan_belum_teridentifikasi'] = '';
    $p = $j->preview($ub);
    check($p['error'] === null && strpos((string)$p['warning'], 'belum diisi') !== false && count($p['lines']) === 2 && $p['lines'][1]['coa'] === '(belum diisi)', 'preview hanya memberi peringatan (Simpan tetap aktif); baris jurnal tampil dengan COA belum diisi');
    $ci->config->items['coa_penerimaan_belum_teridentifikasi'] = 'ABC';
    $p = $j->preview($ub);
    check(strpos((string)$p['error'], 'tidak valid') !== false && $p['warning'] === null, 'format COA salah tetap error, bukan peringatan');
    $ci->config->items['coa_penerimaan_belum_teridentifikasi'] = '9999-99-99';
    $r = $j->process(array('id' => $ub));
    check($r['status'] === 0 && strpos($r['msg'], 'tidak tersedia') !== false, 'Proses ditolak bila COA tidak ada di coa_master');
    $ci->config->items['coa_penerimaan_belum_teridentifikasi'] = T_COA;
    check((int)unl_one($m, "SELECT COUNT(*) n FROM `$erp`.tr_unlocated_penerimaan")['n'] === 0, 'penolakan tidak meninggalkan record');

    echo "Proses (UNL-03, UNL-06, UNL-11)\n";
    $GLOBALS['DENY'] = array('Unlocated Penerimaan.Manage');
    $r = $j->process(array('id' => $ub));
    check($r['status'] === 0 && strpos($r['msg'], 'izin') !== false, 'tanpa izin Manage ditolak');
    $GLOBALS['DENY'] = array();
    $r = $j->process(array('id' => $ub, 'keterangan' => 'Belum ada invoice'));
    check($r['status'] === 1 && $r['no_unlocated'] === 'UNL-261100001', 'U-B -> UNL-261100001');
    $rows = $m->query("SELECT * FROM `$erp`.tr_jurnal WHERE no_transaksi='UNL-261100001' ORDER BY id")->fetch_all(MYSQLI_ASSOC);
    check(count($rows) === 2 && $rows[0]['jenis_transaksi'] === 'Unlocated Penerimaan' && $rows[0]['sts'] === '0', 'jurnal staging 2 baris, belum posting');
    check($rows[0]['debit'] === '30000000.00' && $rows[1]['kredit'] === '30000000.00' && $rows[0]['id_company'] === '4', 'jurnal seimbang di buku VUCA');
    check(strpos($rows[0]['keterangan'], 'Penerimaan belum teridentifikasi - Belum ada invoice (masuk ') === 0 && strpos($rows[1]['keterangan'], 'Unlocated UNL-261100001 - Belum ada invoice, menunggu') === 0, 'keterangan baris mengikuti mockup (keterangan user + nomor UNL)');
    $rec = unl_one($m, "SELECT * FROM `$erp`.tr_unlocated_penerimaan WHERE no_unlocated='UNL-261100001'");
    check($rec && $rec['status'] === 'processed' && (int)$rec['id_alokasi_split'] === $ub && $rec['coa_unlocated'] === T_COA, 'record UNL tersimpan');
    check((int)unl_one($m, "SELECT COUNT(*) n FROM `$erp`.log_alokasi_history WHERE action='PROSES_UNLOCATED'")['n'] === 1, 'riwayat alokasi tercatat');
    $r = $j->process(array('id' => $ub));
    check($r['status'] === 0 && strpos($r['msg'], 'sudah diproses') !== false, 'proses ganda ditolak');
    $r = $j->process(array('id' => $uaUnl));
    check($r['status'] === 1 && $r['no_unlocated'] === 'UNL-261100002', 'U-A -> UNL-261100002 (nomor berurutan)');
    check(unl_one($m, "SELECT jenis_alokasi FROM `$erp`.tr_alokasi_split WHERE id=$uaPiutang")['jenis_alokasi'] === '1', 'split Penerimaan Piutang pada transaksi yang sama tidak berubah');
    $r = $j->process(array('id' => $ue));
    check($r['status'] === 1 && $r['no_unlocated'] === 'UNL-261200001', 'bulan transaksi lain mulai dari 00001');
    $r = $j->process(array('id' => $ud));
    check($r['status'] === 1 && unl_one($m, "SELECT id_company FROM `$erp`.tr_unlocated_penerimaan WHERE id_alokasi_split=$ud")['id_company'] === '3', 'rekening SUSTAIN dijurnal di buku SUSTAIN');

    echo "Penolakan data\n";
    check($j->process(array('id' => $pend))['msg'] === 'Tanggal transaksi bank masih PEND; Unlocated belum bisa diproses.', 'tanggal PEND ditolak');
    check(strpos($j->process(array('id' => $keluar))['msg'], 'uang masuk') !== false, 'uang keluar ditolak');
    check(strpos($j->process(array('id' => $unmapped))['msg'], 'belum memiliki company') !== false, 'rekening tanpa company ditolak');
    check(strpos($j->process(array('id' => $uaPiutang))['msg'], 'bukan Unlocated') !== false, 'split jenis lain ditolak');
    check(strpos($j->process(array('id' => 'abc'))['msg'], 'tidak valid') !== false, 'id tidak valid ditolak');

    echo "Rollback pilihan B (UNL-N3, UNL-N4)\n";
    $model = new Unlocated_penerimaan_model();
    list($rbPiutang, $rbUnl) = unl_txn($m, 9010, 18, '2026-11-19', 19500000, 0, 'HEINZ ABC LEBIH BAYAR', array(array(1, 18870000), array(2, 630000)));
    list($rbOnly) = unl_txn($m, 9011, 18, '2026-11-19', 100000, 0, 'SATU SPLIT', array(array(2, 100000)));
    $stsBefore = unl_one($m, "SELECT sts FROM `$erp`.tr_alokasi_detail WHERE id='9010'")['sts'];
    check($model->rollback_data(array($rbUnl)) === true, 'rollback split Unlocated berhasil');
    check(!unl_one($m, "SELECT id FROM `$erp`.tr_alokasi_split WHERE id=$rbUnl") && unl_one($m, "SELECT id FROM `$erp`.tr_alokasi_split WHERE id=$rbPiutang"), 'hanya split Unlocated dihapus, Penerimaan Piutang tetap');
    check(unl_one($m, "SELECT sts FROM `$erp`.tr_alokasi_detail WHERE id='9010'")['sts'] === $stsBefore && $stsBefore !== '0', 'status transaksi tidak kembali Open (Sebagian)');
    check($model->rollback_data(array($rbOnly)) === true && unl_one($m, "SELECT sts FROM `$erp`.tr_alokasi_detail WHERE id='9011'")['sts'] === '0', 'tanpa split tersisa transaksi kembali Open');
    check($model->rollback_data(array($ub)) === false && unl_one($m, "SELECT id FROM `$erp`.tr_alokasi_split WHERE id=$ub"), 'Unlocated yang sudah diproses tidak bisa di-rollback');
    check($model->rollback_data(array($uaPiutang)) === false && unl_one($m, "SELECT id FROM `$erp`.tr_alokasi_split WHERE id=$uaPiutang"), 'split bukan Unlocated tidak bisa di-rollback dari menu ini');

    echo "Alokasi: transaksi Sebagian dan nomor UNL (UNL-12, UNL-R6, UNL-R7)\n";
    require dirname(__DIR__, 2) . '/alokasi/models/Alokasi_model.php';
    $alokasi = new Alokasi_model();
    $partial = $alokasi->get_transaction_for_split('9010');
    check($partial && abs($partial['sisa'] - 630000) < 0.001, 'transaksi Sebagian bisa dialokasikan lagi, sisa 630.000');
    check($alokasi->get_transaction_for_split('9001') === false, 'transaksi yang sudah teralokasi penuh tidak bisa dialokasikan lagi');
    check($alokasi->save_split_alokasi('9010', array(array('jenis_alokasi' => 2, 'nominal' => 700000)), '1') === false, 'alokasi melebihi sisa ditolak');
    check($alokasi->save_split_alokasi('9010', array(array('jenis_alokasi' => 2, 'nominal' => 630000)), '1') === true, 'alokasi sisa 630.000 tersimpan');
    check((int)unl_one($m, "SELECT COUNT(*) n FROM `$erp`.tr_alokasi_split WHERE id_alokasi_detail='9010'")['n'] === 2 && $alokasi->get_transaction_for_split('9010') === false, 'transaksi kembali teralokasi penuh');
    $m->query("DELETE FROM `$erp`.tr_alokasi_split WHERE id_alokasi_detail='9010' AND jenis_alokasi=2");
    $ci->input->data = array('draw' => 1, 'start' => 0, 'length' => 50, 'search' => array('value' => ''));
    ob_start(); $alokasi->get_alokasi(); $list = json_decode(ob_get_clean(), true);
    $byKet = array_column($list['data'], 'status_alokasi', 'keterangan');
    check(strpos($byKet['HEINZ ABC LEBIH BAYAR'], 'Sebagian · sisa Rp 630,000.00') !== false, 'daftar Alokasi menandai transaksi Sebagian');
    check(strpos($byKet['TRSF CR PT KERETA API INDONESIA'], 'UNL-261100001') !== false && strpos($byKet['TRSF CR PT KERETA API INDONESIA'], 'unlocated_penerimaan?unl=UNL-261100001') !== false, 'Status Alokasi menampilkan nomor UNL yang bisa diklik');
    $ci->input->data['search'] = array('value' => 'UNL-261100001');
    ob_start(); $alokasi->get_alokasi(); $list = json_decode(ob_get_clean(), true);
    check($list['recordsTotal'] === 1 && $list['data'][0]['keterangan'] === 'TRSF CR PT KERETA API INDONESIA', 'cari nomor UNL di Alokasi menemukan rekening koran asalnya');

    echo "Pindahkan (UNL-07..10, UNL-N1, UNL-N2)\n";
    check(strpos($j->move(array('ids' => array(), 'tujuan' => 'invoice'))['msg'], 'minimal satu') !== false, 'tanpa pilihan ditolak');
    check(strpos($j->move(array('ids' => array($ub, $uaUnl), 'tujuan' => 'deposit', 'no_kwitansi' => 'KD/2026/11/0007'))['msg'], 'hanya bisa dipilih untuk 1 data') !== false, 'kwitansi untuk 2 data ditolak');
    check(strpos($j->move(array('ids' => array($pend), 'tujuan' => 'invoice'))['msg'], 'sudah diproses') !== false, 'Unlocated belum diproses tidak bisa dipindah');
    $r = $j->move(array('ids' => array($uaUnl), 'tujuan' => 'invoice'));
    check($r['status'] === 1 && unl_one($m, "SELECT jenis_alokasi FROM `$erp`.tr_alokasi_split WHERE id=$uaUnl")['jenis_alokasi'] === '1', 'pindah ke Invoice: jenis 2 -> 1');
    check(unl_one($m, "SELECT status FROM `$erp`.tr_unlocated_penerimaan WHERE id_alokasi_split=$uaUnl")['status'] === 'moved', 'record UNL berstatus moved');
    check(strpos($j->move(array('ids' => array($uaUnl), 'tujuan' => 'invoice'))['msg'], 'sudah diproses dan belum dipindahkan') !== false, 'pindah ganda ditolak');
    $r = $j->move(array('ids' => array($ue), 'tujuan' => 'deposit', 'no_kwitansi' => 'KD/2026/11/0007'));
    $split = unl_one($m, "SELECT jenis_alokasi, no_kwitansi FROM `$erp`.tr_alokasi_split WHERE id=$ue");
    check($r['status'] === 1 && $split['jenis_alokasi'] === '8' && $split['no_kwitansi'] === 'KD/2026/11/0007', 'pindah ke Kwitansi Deposit: jenis 8 + kwitansi');
    check(strpos($j->move(array('ids' => array($ud), 'tujuan' => 'deposit', 'no_kwitansi' => 'KD/XX'))['msg'], 'tidak ditemukan') !== false, 'kwitansi tidak terbuka ditolak');
    check(Unlocated_journal::source($ci->db, $uaUnl)['no_unlocated'] === 'UNL-261100002' && Unlocated_journal::source($ci->db, $uaPiutang) === null, 'source() menemukan UNL dari split');

    echo "Posting Jurnal All\n";
    $acc = $T_ACC['accounting_vuca'];
    $anchor = unl_one($m, "SELECT id FROM `$erp`.tr_jurnal WHERE no_transaksi='UNL-261100001' ORDER BY id LIMIT 1")['id'];
    $r = $j->post($anchor);
    check($r['status'] === 1 && $r['accounting_numbers'][0]['number'] === '101BM2600006', 'posting BUM 101BM2600006 di accounting VUCA');
    check(unl_one($m, "SELECT jml, no_reff FROM `$acc`.jarh WHERE nomor='101BM2600006'")['no_reff'] === 'UNL-261100001', 'header jarh tertulis');
    check((int)unl_one($m, "SELECT COUNT(*) n FROM `$acc`.jurnal WHERE nomor='101BM2600006'")['n'] === 2, 'detail jurnal accounting 2 baris');
    check(unl_one($m, "SELECT nobum FROM `$acc`.pastibisa_tb_cabang WHERE nocab='101'")['nobum'] === '6', 'counter nobum naik');
    check(unl_one($m, "SELECT COUNT(*) n FROM `$erp`.tr_jurnal WHERE no_transaksi='UNL-261100001' AND sts='1'")['n'] === '2', 'staging berstatus posting');
    check(strpos($j->post($anchor)['msg'], 'sudah diposting') !== false, 'posting ulang ditolak');
    $m->query("UPDATE `$erp`.tr_jurnal SET debit=1 WHERE no_transaksi='UNL-261100002' AND debit>0");
    $anchor2 = unl_one($m, "SELECT id FROM `$erp`.tr_jurnal WHERE no_transaksi='UNL-261100002' ORDER BY id LIMIT 1")['id'];
    $stm = $T_ACC['accounting_stm'];
    $r = $j->post($anchor2);
    check($r['status'] === 0 && strpos($r['msg'], 'berbeda dari record') !== false && (int)unl_one($m, "SELECT COUNT(*) n FROM `$stm`.jarh")['n'] === 0, 'jurnal yang diubah ditolak tanpa menulis accounting');

    echo "Daftar dan tab (UNL-01, UNL-04, UNL-R1..R4)\n";
    $ci->input->data = array('draw' => 1, 'start' => 0, 'length' => 50, 'tab' => 'belum');
    ob_start(); $model->get_unlocated_penerimaan(); $belum = json_decode(ob_get_clean(), true);
    check($belum['recordsTotal'] === 3, 'Belum Diproses berisi 3 Unlocated yang belum diproses (PEND, keluar, rekening pribadi)');
    check($belum['totals'] === array('masuk' => '2,100,000.00', 'keluar' => '750,000.00'), 'baris Total memisahkan uang masuk dan keluar');
    check(strpos($belum['data'][0]['nominal_alokasi'], 'dir-') !== false, 'Nominal Alokasi diberi label masuk / keluar');
    $ci->input->data['tab'] = 'sudah';
    ob_start(); $model->get_unlocated_penerimaan(); $sudah = json_decode(ob_get_clean(), true);
    check($sudah['recordsTotal'] === 2 && strpos($sudah['data'][0]['proses'], 'UNL-') !== false, 'Sudah Diproses berisi 2 UNL yang belum dipindah, dengan nomor UNL');
    check(strpos($sudah['data'][0]['status_alokasi'], 'Unlocated Penerimaan') !== false && strpos($belum['data'][0]['status_alokasi'], 'Unlocated Penerimaan') !== false, 'kolom Status Alokasi terisi di kedua tab');
    check(strpos(implode('|', array_column($sudah['data'], 'keterangan')), 'dipecah:') === false, 'transaksi tidak dipecah tanpa teks dipecah');
    $ci->input->data['search'] = array('value' => 'MADA WIKRI');
    $m->query("UPDATE `$erp`.tr_alokasi_split SET jenis_alokasi=2 WHERE id=$uaPiutang");
    $ci->input->data['tab'] = 'belum';
    ob_start(); $model->get_unlocated_penerimaan(); $pecah = json_decode(ob_get_clean(), true);
    check($pecah['recordsTotal'] === 1 && strpos($pecah['data'][0]['keterangan'], 'dipecah: Unlocated Penerimaan + ') !== false && $pecah['totals']['masuk'] === '15,000,000.00', 'transaksi dipecah menampilkan rincian jenis; Total mengikuti pencarian');
    $m->query("UPDATE `$erp`.tr_alokasi_split SET jenis_alokasi=1 WHERE id=$uaPiutang");
    $ci->input->data['search'] = array('value' => '');
    $counts = $model->tab_counts();
    check($counts === array('belum' => 3, 'sudah' => 2, 'daftar' => 4), 'jumlah tab sesuai');
    $ci->input->data = array('draw' => 1, 'start' => 0, 'length' => 50, 'search' => array('value' => ''));
    ob_start(); $model->get_daftar_unl(); $daftar = json_decode(ob_get_clean(), true);
    check($daftar['recordsTotal'] === 4, 'Daftar UNL memuat semua UNL termasuk yang sudah dipindah');
    $statuses = implode('|', array_column($daftar['data'], 'status'));
    check(strpos($statuses, 'Belum dipindahkan') !== false && strpos($statuses, 'Draft di Penerimaan Piutang') !== false, 'status Belum dipindahkan dan Draft di Penerimaan Piutang');
    foreach (array('UNL-2611' => 3, 'OCBC' => 2, '30000000' => 1) as $term => $expected) {
        $ci->input->data['search'] = array('value' => $term);
        ob_start(); $model->get_daftar_unl(); $res = json_decode(ob_get_clean(), true);
        check($res['recordsTotal'] === $expected, "cari '$term' -> $expected UNL");
    }
    $m->query("INSERT INTO `$erp`.tr_penerimaan_piutang (no_surat,id_alokasi,nm_customer,nominal_penerimaan_bank,created_by,created_date) VALUES ('00053/PU/XI/26',$uaUnl,'PT MADA WIKRI',500000,'1',NOW())");
    $ci->input->data['search'] = array('value' => '00053/PU');
    ob_start(); $model->get_daftar_unl(); $res = json_decode(ob_get_clean(), true);
    check($res['recordsTotal'] === 1 && strpos($res['data'][0]['status'], 'Sudah diterima') !== false && strpos($res['data'][0]['dipakai'], '00053/PU/XI/26') !== false, 'cari no penerimaan -> UNL Sudah diterima');
    $cards = array_column($model->belum_diterima(), 'total', 'nm_company');
    check(array_sum($cards) == 38000000, 'card Belum diterima = total UNL yang belum diterima (38.000.000)');
    check(count($model->jurnal('UNL-261100001', 'Unlocated Penerimaan')) === 2, 'Lihat jurnal mengembalikan baris jurnal UNL');

    echo "COA belum ditetapkan: input boleh, posting ditolak sampai COA diisi di config\n";
    $acc = $T_ACC['accounting_vuca'];
    list($ux) = unl_txn($m, 9020, 20, '2026-10-05', 1200000, 0, 'TRSF CR TANPA COA', array(array(2, 1200000)));
    $ci->config->items['coa_penerimaan_belum_teridentifikasi'] = '';
    $r = $j->process(array('id' => $ux));
    check($r['status'] === 1 && $r['no_unlocated'] === 'UNL-261000001', 'Proses tetap berhasil saat COA di config kosong');
    $rec = unl_one($m, "SELECT * FROM `$erp`.tr_unlocated_penerimaan WHERE no_unlocated='UNL-261000001'");
    $rows = $m->query("SELECT * FROM `$erp`.tr_jurnal WHERE no_transaksi='UNL-261000001' ORDER BY id")->fetch_all(MYSQLI_ASSOC);
    check($rec['coa_unlocated'] === '' && count($rows) === 2 && $rows[0]['coa'] === '1101-02-03' && $rows[1]['coa'] === '' && $rows[1]['kredit'] === '1200000.00' && $rows[1]['sts'] === '0', 'record dan jurnal staging tersimpan, COA kredit masih kosong');
    $anchorX = $rows[0]['id'];
    $jarhBefore = (int)unl_one($m, "SELECT COUNT(*) n FROM `$acc`.jarh")['n'];
    $r = $j->post($anchorX);
    check($r['status'] === 0 && strpos($r['msg'], 'belum diisi') !== false, 'posting ditolak dengan peringatan selama COA di config kosong');
    check((int)unl_one($m, "SELECT COUNT(*) n FROM `$acc`.jarh")['n'] === $jarhBefore && unl_one($m, "SELECT COUNT(*) n FROM `$erp`.tr_jurnal WHERE no_transaksi='UNL-261000001' AND sts='0'")['n'] === '2', 'penolakan tidak menulis accounting dan jurnal tetap belum diposting');
    check(unl_one($m, "SELECT coa_unlocated FROM `$erp`.tr_unlocated_penerimaan WHERE no_unlocated='UNL-261000001'")['coa_unlocated'] === '', 'penolakan tidak mengisi COA record');
    $threw = false;
    try { Unlocated_journal::resolve_coa($ci, $rec); } catch (RuntimeException $e) { $threw = strpos($e->getMessage(), 'belum diisi') !== false; }
    check($threw, 'resolve_coa (dipakai Penerimaan Piutang dari Unlocated) menolak bila record dan config sama-sama kosong');
    $ci->config->items['coa_penerimaan_belum_teridentifikasi'] = '9999-99-99';
    $r = $j->post($anchorX);
    check($r['status'] === 0 && strpos($r['msg'], 'tidak tersedia') !== false && unl_one($m, "SELECT coa_unlocated FROM `$erp`.tr_unlocated_penerimaan WHERE no_unlocated='UNL-261000001'")['coa_unlocated'] === '', 'COA di config yang tidak ada di coa_master ditolak, record tidak berubah');
    $ci->config->items['coa_penerimaan_belum_teridentifikasi'] = T_COA;
    check(Unlocated_journal::resolve_coa($ci, $rec) === T_COA, 'resolve_coa memakai COA config bila record kosong');
    check(Unlocated_journal::resolve_coa($ci, array('coa_unlocated' => '1111-11-11')) === '1111-11-11', 'resolve_coa mempertahankan COA yang sudah tersimpan di record');
    $r = $j->post($anchorX);
    check($r['status'] === 1 && count($r['accounting_numbers']) === 1, 'COA diisi di config -> posting langsung berhasil, tanpa mengubah data lain');
    $rec = unl_one($m, "SELECT * FROM `$erp`.tr_unlocated_penerimaan WHERE no_unlocated='UNL-261000001'");
    $rows = $m->query("SELECT * FROM `$erp`.tr_jurnal WHERE no_transaksi='UNL-261000001' ORDER BY id")->fetch_all(MYSQLI_ASSOC);
    check($rec['coa_unlocated'] === T_COA && $rows[1]['coa'] === T_COA && $rows[0]['sts'] === '1' && $rows[1]['sts'] === '1', 'COA terisi di record dan jurnal saat posting, status posting');
    check((int)unl_one($m, "SELECT COUNT(*) n FROM `$acc`.jurnal WHERE no_reff='UNL-261000001' AND no_perkiraan='" . T_COA . "' AND kredit=1200000")['n'] === 1, 'baris kredit accounting memakai COA dari config');
    $ci->config->items['coa_penerimaan_belum_teridentifikasi'] = '2222-22-22';
    check(strpos($j->post($anchorX)['msg'], 'sudah diposting') !== false && unl_one($m, "SELECT coa_unlocated FROM `$erp`.tr_unlocated_penerimaan WHERE no_unlocated='UNL-261000001'")['coa_unlocated'] === T_COA, 'mengganti COA di config sesudahnya tidak mengubah data yang sudah diposting');
    $ci->config->items['coa_penerimaan_belum_teridentifikasi'] = T_COA;

    echo "\nPASS $CHECKS checks\n";
} catch (Throwable $e) {
    echo "\n" . $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine() . "\n";
    $failed = true;
} finally {
    unl_drop($m);
}
exit(empty($failed) ? 0 : 1);
