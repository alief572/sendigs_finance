<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Pencatatan nilai persediaan saat barang stok masuk (tr_cost_book dan price_book).
 * Dipindahkan dari Incoming_stok tanpa mengubah perhitungan; dipakai Incoming Stok dan Incoming PO.
 * Stok fisik (warehouse_stock) tetap digerakkan pemanggil dengan move_warehouse_stok() setelah commit.
 */
class Stok_masuk
{
    private $db;
    private $user;

    public function __construct($db, $user)
    {
        $this->db = $db;
        $this->user = $user;
    }

    /** $nilai_beli = harga satuan bersih. Mengembalikan false bila penulisan gagal. */
    public function catat($id_barang, $id_gudang, $nm_gudang, $qty, $nilai_beli, $konversi, $kode_trans)
    {
        $db = $this->db;
        $ok = true;
        $id_costbook = generate_no_costbook();
        $stock_terakhir = 0;
        $get_stock_terakhir = $db->get_where('warehouse_stock', ['id_material' => $id_barang, 'id_gudang' => $id_gudang])->row();
        if (!empty($get_stock_terakhir)) {
            $stock_terakhir = $get_stock_terakhir->qty_stock;
        }
            $value_neraca = 0;
            $db->select('a.value_neraca');
            $db->from('tr_cost_book a');
            $db->where('a.id_material', $id_barang);
            $db->where('a.id_gudang_ke', $id_gudang);
            $db->order_by('a.created_on', 'desc');
            $get_value_neraca = $db->get()->row();
            if (!empty($get_value_neraca)) {
              $value_neraca = $get_value_neraca->value_neraca;
            }

            $nm_stock = '';
            $kode_stock = '';
            $get_stock = $db->select('a.id_stock as kode_stock, a.stock_name as nm_stock')
              ->from('accessories a')
              ->where('a.id', $id_barang)
              ->get()
              ->row();

            if (!empty($get_stock)) {
              $nm_stock = $get_stock->nm_stock;
              $kode_stock = $get_stock->kode_stock;
            }

            $nilai_costbook = (($value_neraca + ($nilai_beli * $qty)) / (($stock_terakhir / $konversi) + $qty));

            $insert_costbook = $db->insert('tr_cost_book', [
              'id' => $id_costbook,
              'id_material' => $id_barang,
              'nm_material' => $nm_stock,
              'kode_produk' => $kode_stock,
              'tipe_material' => 'stok',
              'id_gudang_ke' => $id_gudang,
              'nm_gudang_ke' => $nm_gudang,
              'tgl' => date('Y-m-d'),
              'no_transaksi' => $kode_trans,
              'jenis_transaksi' => 'In pembelian',
              'qty_transaksi' => $qty,
              'qty' => (($stock_terakhir / $konversi) + $qty),
              'nilai_beli' => $nilai_beli,
              'costbook' => $nilai_costbook,
              'value_transaksi' => ($nilai_beli * $qty),
              'value_neraca' => ($value_neraca + ($nilai_beli * $qty)),
              'created_by' => $this->user,
              'created_on' => date('Y-m-d H:i:s')
            ]);
            if (!$insert_costbook) {
              $ok = false;
            }

            $arr_warehouse_sub = [];
            $arr_warehouse_prod = [];
            $wgere = ['subgudang', 'stok', 'produksi'];

            $get_sub_prod_warehouse = $db->query("SELECT id, `desc` FROM warehouse WHERE `desc` IN ('subgudang', 'stok', 'produksi')")->result();
            foreach ($get_sub_prod_warehouse as $item_ware) {
              if ($item_ware->desc == 'subgudang' || $item_ware->desc == 'stok') {
                $arr_warehouse_sub[] = $item_ware->id;
              } else {
                $arr_warehouse_prod[] = $item_ware->id;
              }
            }

            $ttl_qty_sub = 0;
            $ttl_qty_prod = 0;
            $ttl_qty_pusat = 0;

            $get_ttl_qty_sub = $db->select_sum('qty_stock', 'ttl_qty_sub')->where('id_material', $id_barang)->where_in('id_gudang', $arr_warehouse_sub ?: array(''))->get('warehouse_stock')->row();
            if (!empty($get_ttl_qty_sub)) {
              $ttl_qty_sub = $get_ttl_qty_sub->ttl_qty_sub;
            }

            $get_ttl_qty_prod = $db->select_sum('qty_stock', 'ttl_qty_prod')->where('id_material', $id_barang)->where_in('id_gudang', $arr_warehouse_prod ?: array(''))->get('warehouse_stock')->row();
            if (!empty($get_ttl_qty_prod)) {
              $ttl_qty_prod = $get_ttl_qty_prod->ttl_qty_prod;
            }

            $get_ttl_qty_pusat = $db->select_sum('qty_stock', 'ttl_qty_pusat')->where('id_material', $id_barang)->where('id_gudang', '1')->get('warehouse_stock')->row();
            if (!empty($get_ttl_qty_pusat)) {
              $ttl_qty_pusat = $get_ttl_qty_pusat->ttl_qty_pusat;
            }

            $insert_price_book = $db->insert('price_book', [
              'id_material' => $id_barang,
              'pusat' => ($ttl_qty_pusat + $qty),
              'subgudang' => $ttl_qty_sub,
              'produksi' => $ttl_qty_prod,
              'price_book' => $nilai_costbook,
              'status' => 'Y',
              'kode_trans' => $kode_trans,
              'updated_by' => $this->user,
              'updated_date' => date('Y-m-d H:i:s')
            ]);
            if (!$insert_price_book) {
              $ok = false;
            }

            $get_stock_barang = $db->get_where('warehouse_stock', ['id_material' => $id_barang, 'id_gudang' => $id_gudang])->row();
            $stock_barang = 0;
            if (!empty($get_stock_barang)) {
              $stock_barang = ($get_stock_barang->qty_stock);
            }

        return $ok;
    }
}
