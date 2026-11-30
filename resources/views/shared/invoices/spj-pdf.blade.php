<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $invoice->status === 'paid' ? 'Kuitansi Pembayaran SPJ BOS' : 'Invoice Tagihan Layanan' }} - {{ $invoice->nomor_invoice }}</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 12px; color: #1E293B; margin: 0; padding: 24px; line-height: 1.5; }
        .header { border-bottom: 3px solid #312E81; padding-bottom: 14px; margin-bottom: 20px; width: 100%; }
        .title-doc { font-size: 20px; font-weight: bold; color: #312E81; text-transform: uppercase; letter-spacing: 0.5px; }
        .badge-paid { display: inline-block; padding: 4px 12px; border: 2px solid #059669; color: #059669; font-weight: bold; font-size: 13px; border-radius: 4px; text-transform: uppercase; }
        .badge-unpaid { display: inline-block; padding: 4px 12px; border: 2px solid #D97706; color: #B45309; font-weight: bold; font-size: 13px; border-radius: 4px; text-transform: uppercase; }
        table.meta { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
        table.meta td { vertical-align: top; padding: 4px 0; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 12px; margin-bottom: 18px; }
        table.items th { background: #EEF2FF; color: #1E1B4B; text-align: left; padding: 9px 10px; border: 1px solid #CBD5E1; font-size: 11.5px; }
        table.items td { padding: 10px; border: 1px solid #CBD5E1; }
        .box-bank { background: #F8FAFC; border: 1px solid #CBD5E1; border-radius: 6px; padding: 12px 14px; margin-bottom: 22px; }
        .sign-table { width: 100%; margin-top: 32px; text-align: center; }
        .no-print { margin-bottom: 16px; padding: 10px 14px; background: #EEF2FF; border: 1px solid #C7D2FE; border-radius: 6px; }
        @media print { .no-print { display: none !important; } body { padding: 0; } }
    </style>
</head>
<body>
    @if(!empty($printMode))
        <div class="no-print">
            <button onclick="window.print()" style="padding:6px 14px;background:#4338CA;color:#fff;border:none;border-radius:4px;cursor:pointer;font-weight:bold">Cetak Dokumen Ini (Ctrl+P)</button>
        </div>
    @endif

    <table class="header">
        <tr>
            <td style="width:65%">
                <div style="font-size:16px;font-weight:bold;color:#1E1B4B">{{ $billingInfo['instansi_pengelola'] ?? 'Pengelola Platform SIMANTAP' }}</div>
                <div style="font-size:11px;color:#475569">
                    Layanan Cloud Akademik, e-Rapor, Asesmen &amp; Manajemen Sekolah Terpadu<br>
                    NPWP Pengelola: {{ $billingInfo['npwp_pengelola'] ?? '-' }} &bull; Kontak Resmi: {{ $billingInfo['kontak_wa'] ?? '-' }}
                </div>
            </td>
            <td style="width:35%;text-align:right">
                <div class="title-doc">{{ $invoice->status === 'paid' ? 'KUITANSI & INVOICE' : 'INVOICE TAGIHAN' }}</div>
                <div style="font-size:11px;color:#475569;margin-bottom:6px">Dokumen Pertanggungjawaban (SPJ BOS)</div>
                @if($invoice->status === 'paid')
                    <span class="badge-paid">LUNAS TERVERIFIKASI</span>
                @else
                    <span class="badge-unpaid">{{ strtoupper($invoice->labelStatus()) }}</span>
                @endif
            </td>
        </tr>
    </table>

    <table class="meta">
        <tr>
            <td style="width:55%">
                <div style="font-size:11px;color:#64748B;text-transform:uppercase;font-weight:bold">Ditujukan Kepada Satuan Pendidikan:</div>
                <div style="font-size:14px;font-weight:bold;margin-top:2px">{{ $tenant?->nama_sekolah ?? ($sekolah?->nama_sekolah ?? 'Satuan Pendidikan') }}</div>
                <div>NPSN: <b>{{ $tenant?->npsn ?? ($sekolah?->npsn ?? '-') }}</b></div>
                @if($tenant?->wilayah)
                    <div>Wilayah: {{ $tenant->wilayah }}</div>
                @endif
                <div>Subdomain Layanan: {{ $tenant?->subdomain }}.simantap.sch.id</div>
            </td>
            <td style="width:45%">
                <table style="width:100%;font-size:11.5px">
                    <tr>
                        <td style="color:#64748B">Nomor Dokumen</td>
                        <td style="text-align:right;font-weight:bold">{{ $invoice->nomor_invoice }}</td>
                    </tr>
                    <tr>
                        <td style="color:#64748B">Tanggal Terbit</td>
                        <td style="text-align:right">{{ $invoice->tgl_terbit?->format('d/m/Y') ?? '-' }}</td>
                    </tr>
                    <tr>
                        <td style="color:#64748B">Jatuh Tempo</td>
                        <td style="text-align:right">{{ $invoice->tgl_jatuh_tempo?->format('d/m/Y') ?? '-' }}</td>
                    </tr>
                    @if($invoice->tgl_bayar)
                    <tr>
                        <td style="color:#64748B">Tanggal Pembayaran</td>
                        <td style="text-align:right;font-weight:bold;color:#059669">{{ $invoice->tgl_bayar->format('d/m/Y H:i') }}</td>
                    </tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th style="width:6%">No</th>
                <th style="width:52%">Uraian Pekerjaan / Layanan Langganan Aplikasi Sekolah</th>
                <th style="width:18%">Paket &amp; Durasi</th>
                <th style="width:24%;text-align:right">Jumlah (IDR)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>1</td>
                <td>
                    <b>{{ $invoice->judul }}</b><br>
                    <span style="font-size:11px;color:#475569">
                        Pemeliharaan server cloud, lisensi pemakaian sistem informasi manajemen rapor &amp; asesmen satuan pendidikan, serta pencadangan data terisolasi.
                    </span>
                </td>
                <td>Paket {{ strtoupper($invoice->paket) }}<br>({{ $invoice->durasi_bulan }} Bulan)</td>
                <td style="text-align:right;font-weight:bold">{{ $invoice->nominalFormatted() }}</td>
            </tr>
            <tr style="background:#F8FAFC">
                <td colspan="3" style="text-align:right;font-weight:bold;font-size:13px">TOTAL TAGIHAN / PEMBAYARAN</td>
                <td style="text-align:right;font-weight:bold;font-size:14px;color:#312E81">{{ $invoice->nominalFormatted() }}</td>
            </tr>
        </tbody>
    </table>

    <div class="box-bank">
        @if($invoice->status === 'paid')
            <b>Keterangan Pelunasan Resmi:</b><br>
            Telah diterima pembayaran secara sah melalui <b>{{ $invoice->metode_bayar ?: 'Transfer Bank' }}</b>
            @if($invoice->pengirim_nama) atas nama pengirim <b>{{ $invoice->pengirim_nama }}</b> @endif
            pada tanggal <b>{{ $invoice->tgl_bayar?->format('d/m/Y') ?? now()->format('d/m/Y') }}</b>.
            @if($invoice->catatan_superadmin)
                <br>Catatan Verifikasi: {{ $invoice->catatan_superadmin }}
            @endif
        @else
            <b>Rekening Tujuan Pembayaran Resmi:</b><br>
            Bank: <b>{{ $billingInfo['bank_nama'] ?? '-' }}</b> &bull;
            Nomor Rekening: <b>{{ $billingInfo['bank_rekening'] ?? '-' }}</b> &bull;
            Atas Nama: <b>{{ $billingInfo['bank_atas_nama'] ?? '-' }}</b><br>
            <span style="font-size:11px;color:#475569">Mohon cantumkan nomor invoice (<b>{{ $invoice->nomor_invoice }}</b>) pada berita transfer lalu unggah bukti bayar di menu Tagihan &amp; Langganan Admin Sekolah.</span>
        @endif
    </div>

    <table class="sign-table">
        <tr>
            <td style="width:50%">
                <div>Pihak Satuan Pendidikan / Bendahara BOS</div>
                <div style="height:64px"></div>
                <div style="font-weight:bold;text-decoration:underline">{{ $sekolah?->kepala_sekolah ?: 'Kepala Sekolah / Bendahara BOS' }}</div>
                <div style="font-size:11px;color:#64748B">{{ $tenant?->nama_sekolah ?? '' }}</div>
            </td>
            <td style="width:50%">
                <div>{{ $invoice->tgl_terbit?->format('d/m/Y') }}, Penyedia Layanan</div>
                <div style="height:64px;color:#059669;font-weight:bold;padding-top:18px">
                    @if($invoice->status === 'paid')
                        [TERVERIFIKASI DIGITAL - LUNAS]
                    @endif
                </div>
                <div style="font-weight:bold;text-decoration:underline">{{ $billingInfo['bank_atas_nama'] ?? 'Pengelola Platform SIMANTAP' }}</div>
                <div style="font-size:11px;color:#64748B">{{ $billingInfo['instansi_pengelola'] ?? '' }}</div>
            </td>
        </tr>
    </table>
</body>
</html>
