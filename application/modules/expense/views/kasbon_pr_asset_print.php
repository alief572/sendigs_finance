<?php
function formatDate($date)
{
    if (empty($date) || $date == '0000-00-00') return '-';
    return date('d-M-y', strtotime($date));
}
?>
<html>

<head>
    <title><?= $title ?></title>
    <link rel="stylesheet" href="<?= base_url('assets/AdminLTE/bootstrap/css/bootstrap.min.css') ?>">
    <style>
        body {
            font-family: sans-serif;
            font-size: 11px;
            padding: 15px;
            margin: 0;
        }

        .document-header {
            text-align: center;
            padding: 8px 0;
            border-top: 2px solid #333;
            border-bottom: 1px solid #333;
            margin-bottom: 10px;
        }

        .document-header h4 {
            margin: 0 0 3px 0;
            font-size: 13px;
            font-weight: bold;
        }

        .document-header p {
            margin: 0;
            font-size: 11px;
        }

        table.info-table {
            width: 100%;
            border-collapse: collapse;
        }

        table.info-table td {
            padding: 2px 5px;
            vertical-align: top;
            font-size: 11px;
        }

        table.detail-table {
            border-collapse: collapse;
            width: 100%;
            font-size: 11px;
        }

        table.detail-table th,
        table.detail-table td {
            border: 1px solid #333;
            padding: 4px 6px;
        }

        table.detail-table th {
            text-align: center;
            font-weight: bold;
            font-style: italic;
        }

        .section-title {
            font-weight: bold;
            margin: 10px 0 3px 0;
            font-size: 11px;
        }

        .signature-table td {
            text-align: center;
            padding: 5px 20px;
            vertical-align: top;
            font-size: 11px;
        }

        .bank-signature-wrapper {
            display: table;
            width: 100%;
            margin-top: 8px;
        }

        .bank-section {
            display: table-cell;
            vertical-align: top;
            width: 35%;
        }

        .signature-section {
            display: table-cell;
            vertical-align: top;
            width: 65%;
            text-align: center;
        }

        .attachment-separator {
            border-top: 3px solid #4CAF50;
            margin: 20px 0 15px 0;
        }

        .attachment-img {
            max-width: 100%;
            margin: 10px 0;
        }

        .kasbon-pdf-notice {
            margin: 10px 0;
            font-size: 11px;
            color: #666;
        }

        .kasbon-pdf-page {
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 10px 0;
        }

        .kasbon-pdf-page canvas {
            display: block;
            max-width: 100%;
        }

        #kasbon-print-status:empty {
            display: none;
        }

        @page {
            size: A4 portrait;
            margin: 10mm;
        }

        @media print {
            .pagebreak {
                page-break-before: always;
            }

            body {
                padding: 10px;
            }

            .no-print,
            .attachment-separator {
                display: none;
            }

            /* Setiap halaman PDF lampiran tercetak di halaman A4 sendiri. Margin negatif
               meniadakan padding body 10px agar lebar tetap 190mm. */
            .kasbon-pdf-page {
                break-before: page;
                page-break-before: always;
                break-inside: avoid;
                page-break-inside: avoid;
                width: 190mm;
                height: 276mm;
                margin: 0 -10px;
            }

            .attachment-img {
                break-before: page;
                page-break-before: always;
            }
        }
    </style>
</head>

<body>

    <!-- Document Header -->
    <div class="document-header">
        <h4>Pengajuan Kasbon</h4>
        <p><?= $pr_asset->no_pr ?? '' ?> - <?= $kasbon->no_doc ?></p>
    </div>

    <!-- Informasi Pengajuan -->
    <div class="section-title">Informasi Pengajuan</div>
    <table class="info-table">
        <tr>
            <td width="100">Department</td>
            <td width="5">:</td>
            <td width="150"><?= !empty($dept_name) ? $dept_name : '-' ?></td>
            <td width="40"></td>
            <td width="110">No PR</td>
            <td width="5">:</td>
            <td><?= !empty($pr_asset->no_pr) ? $pr_asset->no_pr : '-' ?></td>
        </tr>
        <tr>
            <td>Request By</td>
            <td>:</td>
            <td><?= !empty($request_by) ? $request_by : '-' ?></td>
            <td></td>
            <td>COA</td>
            <td>:</td>
            <td><?= !empty($pr_asset->no_coa) ? $pr_asset->no_coa . ' ' . $pr_asset->nm_coa : '-' ?></td>
        </tr>
        <tr>
            <td>Tanggal Kasbon</td>
            <td>:</td>
            <td><?= formatDate($kasbon->tgl_doc) ?></td>
            <td></td>
            <td>Approval Kasbon</td>
            <td>:</td>
            <td><?= formatDate($kasbon->approved_on ?? '') ?></td>
        </tr>
    </table>

    <!-- Detail Pengajuan -->
    <div class="section-title">Detail Pengajuan</div>
    <table class="detail-table">
        <thead>
            <tr>
                <th width="30">No</th>
                <th>Nama Asset</th>
                <th width="50">Qty</th>
                <th width="120">Budget (Harga)</th>
                <th width="120">Total</th>
                <th>Keterangan</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $qty = !empty($pr_asset->qty) ? $pr_asset->qty : 0;
            $budget = !empty($pr_asset->budget) ? $pr_asset->budget : 0;
            $total = $qty * $budget;
            ?>
            <tr>
                <td style="text-align: center;">1</td>
                <td><?= !empty($pr_asset->nama_asset) ? $pr_asset->nama_asset : '-' ?></td>
                <td style="text-align: center;"><?= $qty ?></td>
                <td style="text-align: right;"><?= 'Rp ' . number_format($budget, 0, ',', '.') ?></td>
                <td style="text-align: right;"><?= 'Rp ' . number_format($total, 0, ',', '.') ?></td>
                <td><?= !empty($pr_asset->keterangan) ? $pr_asset->keterangan : '' ?></td>
            </tr>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3" style="border: none; border-top: 1px solid #333;"></td>
                <td style="text-align: center; border-top: 1px solid #333; border-left: none; border-bottom: none; border-right: none;">Total</td>
                <td style="text-align: right; border: 1px solid #333;"><?= 'Rp ' . number_format($total, 0, ',', '.') ?></td>
                <td style="border: none; border-top: 1px solid #333;"></td>
            </tr>
        </tfoot>
    </table>

    <!-- Informasi Bank + Signature -->
    <div class="bank-signature-wrapper">
        <div class="bank-section">
            <div class="section-title">Informasi Bank</div>
            <table class="info-table">
                <tr>
                    <td width="90">Bank</td>
                    <td width="5">:</td>
                    <td><?= !empty($kasbon->bank_id) ? $kasbon->bank_id : '-' ?></td>
                </tr>
                <tr>
                    <td>No Rekening</td>
                    <td>:</td>
                    <td><?= !empty($kasbon->accnumber) ? $kasbon->accnumber : '-' ?></td>
                </tr>
                <tr>
                    <td>Nama Rekening</td>
                    <td>:</td>
                    <td><?= !empty($kasbon->accname) ? $kasbon->accname : '-' ?></td>
                </tr>
            </table>
        </div>
        <div class="signature-section">
            <?php $tgl_approval = formatDate($kasbon->approved_on ?? ''); ?>
            <div style="width: 100%; text-align: right;">
                <table class="signature-box" style="border-collapse: collapse; display: inline-table;">
                    <tr>
                        <td style="width: 150px; border: 1px solid #333; padding: 6px 10px; text-align: center; font-weight: bold; font-size: 11px;">Finance</td>
                        <td style="width: 150px; border: 1px solid #333; padding: 6px 10px; text-align: center; font-weight: bold; font-size: 11px;">Management</td>
                    </tr>
                    <tr>
                        <td style="border-left: 1px solid #333; border-right: 1px solid #333; height: 45px;"></td>
                        <td style="border-left: 1px solid #333; border-right: 1px solid #333; height: 45px;"></td>
                    </tr>
                    <tr>
                        <td style="border-left: 1px solid #333; border-right: 1px solid #333; border-bottom: 1px solid #333; padding: 4px 10px 8px; text-align: center; font-size: 11px;">
                            <u><strong>Fikri</strong></u><br><small style="font-size: 10px;"><?= $tgl_approval ?></small>
                        </td>
                        <td style="border-left: 1px solid #333; border-right: 1px solid #333; border-bottom: 1px solid #333; padding: 4px 10px 8px; text-align: center; font-size: 11px;">
                            <u><strong>Imanuel Iman</strong></u><br><small style="font-size: 10px;"><?= $tgl_approval ?></small>
                        </td>
                    </tr>
                </table>
            </div>
        </div>
    </div>

    <!-- Attachments -->
    <?php foreach ([$kasbon->doc_file ?? '', $kasbon->doc_file_2 ?? ''] as $doc_file) : ?>
        <?php if (empty($doc_file)) continue; ?>
        <?php $ext = strtolower(pathinfo($doc_file, PATHINFO_EXTENSION)); ?>
        <?php $doc_url = htmlspecialchars(base_url('assets/expense/' . $doc_file), ENT_QUOTES, 'UTF-8'); ?>
        <?php if ($ext == 'pdf') : ?>
            <div class="attachment-separator"></div>
            <div class="kasbon-pdf-attachment" data-pdf-url="<?= $doc_url ?>">
                <p class="kasbon-pdf-notice">Memproses lampiran PDF...</p>
            </div>
        <?php elseif (in_array($ext, ['jpg', 'jpeg', 'png', 'gif'])) : ?>
            <div class="attachment-separator"></div>
            <img src="<?= $doc_url ?>" class="attachment-img">
        <?php endif; ?>
    <?php endforeach; ?>

    <p id="kasbon-print-status" class="no-print" role="status"></p>

    <script src="<?= base_url('assets/js/pdfjs/pdf.min.js') ?>"></script>
    <script src="<?= base_url('assets/js/kasbon-print.js') ?>" data-worker-url="<?= base_url('assets/js/pdfjs/pdf.worker.min.js') ?>"></script>
</body>

</html>
<!-- Sync: 2026-09-22 Full re-push modul expense -->
