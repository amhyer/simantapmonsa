@extends('layouts.admin-with-tabs')

@section('title', 'Tagihan, Langganan & Dokumen SPJ BOS - SIMANTAP')
@section('page_title', 'Tagihan & Langganan Sekolah')
@section('page_subtitle', 'Unduh Invoice & Kuitansi resmi untuk pertanggungjawaban SPJ Dana BOS serta konfirmasi pembayaran')

@section('content')
@if(!$tenant)
    <div class="card">
        <div class="card-body">
            <p style="margin:0;color:var(--muted)">Mode instalasi sekolah tunggal aktif — tidak terdapat tagihan langganan multi-sekolah.</p>
        </div>
    </div>
@else
    @php
        $sisaHari = $tenant->sisaHariLangganan();
    @endphp
    <div class="grid grid-3" style="margin-bottom:20px">
        <div class="stat-card" style="border-left:4px solid #059669">
            <i class="fas fa-cubes stat-icon" style="color:#059669"></i>
            <div class="stat-label">Paket Sekolah Aktif</div>
            <div class="stat-value" style="font-size:20px;color:#059669;text-transform:uppercase">{{ $tenant->paket ?? 'STANDAR' }}</div>
            <div class="stat-change">{{ $tenant->labelPaket() }}</div>
        </div>
        <div class="stat-card {{ $sisaHari === null ? 'ok' : ($sisaHari < 0 ? 'bad' : ($sisaHari <= 30 ? 'gold' : 'ok')) }}">
            <i class="fas fa-calendar-check stat-icon"></i>
            <div class="stat-label">Sisa Masa Aktif</div>
            <div class="stat-value" style="font-size:20px">
                @if($sisaHari === null)
                    TANPA BATAS
                @elseif($sisaHari < 0)
                    KEDALUWARSA
                @else
                    {{ $sisaHari }} HARI
                @endif
            </div>
            <div class="stat-change">Jatuh tempo: {{ $tenant->tgl_kedaluwarsa ? $tenant->tgl_kedaluwarsa->format('d/m/Y') : 'Unlimited' }}</div>
        </div>
        <div class="stat-card" style="border-left:4px solid #0284C7">
            <i class="fas fa-university stat-icon" style="color:#0284C7"></i>
            <div class="stat-label">Rekening Resmi Pembayaran</div>
            <div style="font-weight:700;font-size:14px;margin-top:4px">{{ $billingInfo['bank_nama'] }} • {{ $billingInfo['bank_rekening'] }}</div>
            <div class="stat-change">a.n. {{ $billingInfo['bank_atas_nama'] }}</div>
        </div>
    </div>

    <div class="card" style="margin-bottom:20px">
        <div class="card-header" style="justify-content:space-between">
            <h3 style="margin:0"><i class="fas fa-file-signature" style="color:#059669;margin-right:8px"></i>Buat Dokumen Invoice Perpanjangan (Pengajuan SPJ BOS)</h3>
            <span class="tag" style="background:#ECFDF5;color:#065F46">Otomatis Terbit PDF</span>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('admin.tagihan.request') }}">
                @csrf
                <div class="grid grid-4" style="gap:12px;align-items:end">
                    <div class="form-group" style="margin:0">
                        <label class="form-label" for="reqPaket">Pilih Paket</label>
                        <select id="reqPaket" name="paket" class="form-control">
                            <option value="standar" {{ ($tenant->paket ?? 'standar') === 'standar' ? 'selected' : '' }}>Standar (Rp 150.000/bln)</option>
                            <option value="pro" {{ ($tenant->paket ?? '') === 'pro' ? 'selected' : '' }}>Pro Custom Domain (Rp 300.000/bln)</option>
                            <option value="enterprise" {{ ($tenant->paket ?? '') === 'enterprise' ? 'selected' : '' }}>Enterprise (Rp 600.000/bln)</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label" for="reqDurasi">Durasi Perpanjangan</label>
                        <select id="reqDurasi" name="durasi_bulan" class="form-control">
                            <option value="6">6 Bulan (1 Semester)</option>
                            <option value="12" selected>12 Bulan (1 Tahun Anggaran)</option>
                            <option value="1">1 Bulan</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label" for="reqCatatan">Catatan Bendahara BOS (Opsional)</label>
                        <input id="reqCatatan" type="text" name="catatan_sekolah" class="form-control" placeholder="Contoh: Anggaran BOS Tahap 2">
                    </div>
                    <div>
                        <button type="submit" class="btn btn-sm" style="background:#059669;color:#fff;font-weight:700;width:100%;justify-content:center">
                            <i class="fas fa-plus-circle"></i> Terbitkan Invoice Resmi
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 style="margin:0"><i class="fas fa-receipt" style="color:#059669;margin-right:8px"></i>Daftar Tagihan &amp; Kuitansi SPJ Sekolah</h3>
        </div>
        <div class="card-body tight">
            <div class="table-wrapper">
                <table class="table-compact" style="width:100%;font-size:13px">
                    <thead>
                        <tr>
                            <th>Nomor Invoice</th>
                            <th>Uraian &amp; Durasi</th>
                            <th style="text-align:right">Nominal</th>
                            <th>Status</th>
                            <th>Konfirmasi / Unggah Bukti Bayar</th>
                            <th style="text-align:right">Dokumen SPJ BOS</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($invoices as $inv)
                            <tr>
                                <td>
                                    <div style="font-weight:700;font-family:monospace">{{ $inv->nomor_invoice }}</div>
                                    <div style="font-size:11px;color:var(--muted)">Terbit: {{ $inv->tgl_terbit?->format('d/m/Y') }}</div>
                                </td>
                                <td>
                                    <div style="font-weight:600">{{ $inv->judul }}</div>
                                    @if($inv->catatan_superadmin)
                                        <div style="font-size:11.5px;color:#065F46;margin-top:2px"><i class="fas fa-info-circle"></i> {{ $inv->catatan_superadmin }}</div>
                                    @endif
                                </td>
                                <td style="text-align:right;font-weight:700">{{ $inv->nominalFormatted() }}</td>
                                <td>
                                    @if($inv->status === 'paid')
                                        <span class="badge badge-success">Lunas (Siap SPJ)</span>
                                    @elseif($inv->status === 'waiting_verification')
                                        <span class="badge badge-warning">Menunggu Verifikasi</span>
                                    @elseif($inv->status === 'cancelled')
                                        <span class="badge badge-secondary">Dibatalkan</span>
                                    @else
                                        <span class="badge badge-danger">Belum Dibayar</span>
                                    @endif
                                </td>
                                <td>
                                    @if($inv->status === 'paid')
                                        <span style="font-size:12px;color:#059669;font-weight:600"><i class="fas fa-check-circle"></i> Diverifikasi {{ $inv->tgl_bayar?->format('d/m/Y') }}</span>
                                    @elseif($inv->status !== 'cancelled')
                                        <details style="font-size:12px">
                                            <summary style="cursor:pointer;color:#059669;font-weight:700">
                                                <i class="fas fa-upload"></i> {{ $inv->bukti_bayar_path ? 'Perbarui Bukti Transfer' : 'Unggah Bukti Transfer' }}
                                            </summary>
                                            <form method="POST" action="{{ route('admin.tagihan.upload-proof', $inv->uuid) }}" enctype="multipart/form-data" style="margin-top:8px;padding:10px;background:#F8FAFC;border:1px solid #E2E8F0;border-radius:8px;min-width:250px">
                                                @csrf
                                                <div style="margin-bottom:6px">
                                                    <input type="text" name="metode_bayar" class="form-control form-control-sm" value="Transfer Bank BOS" placeholder="Metode Bayar" required>
                                                </div>
                                                <div style="margin-bottom:6px">
                                                    <input type="text" name="pengirim_nama" class="form-control form-control-sm" placeholder="Nama Rekening Pengirim / Bendahara" required>
                                                </div>
                                                <div style="margin-bottom:8px">
                                                    <input type="file" name="bukti_bayar" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.pdf" required>
                                                </div>
                                                <button type="submit" class="btn btn-xs" style="background:#059669;color:#fff;font-weight:700;width:100%;justify-content:center">
                                                    Kirim Bukti Pembayaran
                                                </button>
                                            </form>
                                        </details>
                                    @endif
                                </td>
                                <td style="text-align:right">
                                    <div style="display:inline-flex;gap:6px">
                                        <a href="{{ route('admin.tagihan.pdf', $inv->uuid) }}" class="btn btn-xs" style="background:#059669;color:#fff;font-weight:600">
                                            <i class="fas fa-download"></i> {{ $inv->status === 'paid' ? 'Kuitansi PDF' : 'Invoice PDF' }}
                                        </a>
                                        <a href="{{ route('admin.tagihan.pdf', ['invoice' => $inv->uuid, 'print' => 1]) }}" target="_blank" class="btn btn-xs btn-ghost" style="border:1px solid #CBD5E1">
                                            <i class="fas fa-print"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" style="text-align:center;padding:26px;color:var(--muted)">
                                    Belum ada dokumen tagihan untuk sekolah Anda. Gunakan formulir di atas jika memerlukan Invoice resmi untuk pengajuan SPJ BOS.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endif
@endsection
