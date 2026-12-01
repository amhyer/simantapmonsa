@extends('layouts.app')

@section('title', 'Tagihan & Verifikasi Pembayaran Sekolah - SIMANTAP Super Admin')

@section('sidebar')
    @include('superadmin.partials.sidebar')
@endsection

@section('page_title', 'Tagihan & Verifikasi SPJ BOS')
@section('page_subtitle', 'Kelola invoice langganan sekolah, verifikasi bukti transfer, dan unduh kuitansi resmi SPJ BOS')

@section('header_actions')
    <a href="{{ route('superadmin.settings.index') }}#rekening" class="btn btn-sm btn-ghost" style="border:1px solid #C7D2FE;color:#4338CA">
        <i class="fas fa-university"></i> Atur Rekening Tujuan
    </a>
    <button type="button" class="btn btn-sm" style="background:#4338CA;color:#fff" onclick="document.getElementById('formBuatInvoice').open = true; document.getElementById('formBuatInvoice').scrollIntoView({behavior:'smooth'})">
        <i class="fas fa-plus"></i> Terbitkan Invoice Baru
    </button>
@endsection

@section('content')
<div class="grid grid-4" style="margin-bottom:20px">
    <div class="stat-card {{ $summary['waiting'] > 0 ? 'gold' : 'ok' }}">
        <i class="fas fa-hourglass-half stat-icon"></i>
        <div class="stat-label">Menunggu Verifikasi</div>
        <div class="stat-value">{{ number_format($summary['waiting']) }}</div>
        <div class="stat-change">bukti transfer perlu dicek</div>
    </div>
    <div class="stat-card {{ $summary['unpaid'] > 0 ? 'bad' : 'ok' }}">
        <i class="fas fa-file-invoice stat-icon"></i>
        <div class="stat-label">Tagihan Belum Dibayar</div>
        <div class="stat-value">{{ number_format($summary['unpaid']) }}</div>
        <div class="stat-change">menunggu pembayaran sekolah</div>
    </div>
    <div class="stat-card ok">
        <i class="fas fa-check-double stat-icon"></i>
        <div class="stat-label">Tagihan Lunas (SPJ)</div>
        <div class="stat-value">{{ number_format($summary['paid']) }}</div>
        <div class="stat-change">masa aktif otomatis diperpanjang</div>
    </div>
    <div class="stat-card" style="border-left:4px solid #4338CA">
        <i class="fas fa-coins stat-icon" style="color:#4338CA"></i>
        <div class="stat-label">Total Pembayaran Lunas</div>
        <div class="stat-value" style="font-size:19px;color:#4338CA">Rp {{ number_format($summary['total_revenue'], 0, ',', '.') }}</div>
        <div class="stat-change">Rek: {{ $billingInfo['bank_nama'] }}</div>
    </div>
</div>

<details id="formBuatInvoice" class="card" style="margin-bottom:20px" {{ request()->boolean('buat') || $errors->any() ? 'open' : '' }}>
    <summary class="card-header" style="cursor:pointer;list-style:none;justify-content:space-between">
        <h3 style="margin:0"><i class="fas fa-file-invoice-dollar" style="color:#4338CA;margin-right:8px"></i>Terbitkan Invoice Tagihan Resmi ke Sekolah</h3>
        <span class="tag" style="background:#EEF2FF;color:#4338CA">Klik untuk buka/tutup</span>
    </summary>
    <div class="card-body">
        <form method="POST" action="{{ route('superadmin.billing.store') }}">
            @csrf
            <div class="grid grid-3" style="gap:12px;margin-bottom:12px">
                <div class="form-group">
                    <label class="form-label" for="invTenantId">Sekolah Tujuan <span style="color:var(--bad)">*</span></label>
                    <select id="invTenantId" name="tenant_id" class="form-control" required>
                        <option value="">— Pilih Sekolah —</option>
                        @foreach($tenants as $t)
                            <option value="{{ $t->id }}" {{ (string) old('tenant_id', request('tenant_id')) === (string) $t->id ? 'selected' : '' }}>
                                {{ $t->nama_sekolah }} (NPSN: {{ $t->npsn }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="invPaket">Paket Layanan <span style="color:var(--bad)">*</span></label>
                    <select id="invPaket" name="paket" class="form-control" onchange="hitungSaranNominal()">
                        <option value="standar">Standar (Shared Cloud)</option>
                        <option value="pro">Pro (Custom Domain)</option>
                        <option value="enterprise">Enterprise (Dedicated)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="invDurasi">Durasi Perpanjangan <span style="color:var(--bad)">*</span></label>
                    <select id="invDurasi" name="durasi_bulan" class="form-control" onchange="hitungSaranNominal()">
                        <option value="6">6 Bulan (1 Semester)</option>
                        <option value="12" selected>12 Bulan (1 Tahun Anggaran BOS)</option>
                        <option value="1">1 Bulan</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-3" style="gap:12px;margin-bottom:12px">
                <div class="form-group">
                    <label class="form-label" for="invJudul">Judul / Uraian SPJ BOS <span style="color:var(--bad)">*</span></label>
                    <input id="invJudul" type="text" name="judul" class="form-control" value="{{ old('judul', 'Langganan & Pemeliharaan Sistem e-Rapor & Asesmen Sekolah (12 Bulan)') }}" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="invNominal">Nominal Tagihan (Rp) <span style="color:var(--bad)">*</span></label>
                    <input id="invNominal" type="number" name="nominal" class="form-control" value="{{ old('nominal', 1800000) }}" min="0" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="invJatuhTempo">Jatuh Tempo</label>
                    <input id="invJatuhTempo" type="date" name="tgl_jatuh_tempo" class="form-control" value="{{ old('tgl_jatuh_tempo', now()->addDays(14)->toDateString()) }}">
                </div>
            </div>

            <div class="grid grid-2" style="gap:12px;align-items:end">
                <div class="form-group" style="margin:0">
                    <label class="form-label" for="invCatatan">Catatan Tambahan (Opsional)</label>
                    <input id="invCatatan" type="text" name="catatan_superadmin" class="form-control" placeholder="Contoh: Termasuk dukungan migrasi data Dapodik & domain">
                </div>
                <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
                    <label style="display:flex;align-items:center;gap:6px;font-size:12.5px;cursor:pointer">
                        <input type="checkbox" name="kirim_notifikasi" value="1" checked>
                        <span>Kirim notifikasi otomatis ke Admin Sekolah</span>
                    </label>
                    <button type="submit" class="btn btn-sm" style="background:#4338CA;color:#fff;font-weight:700">
                        <i class="fas fa-paper-plane"></i> Terbitkan Invoice
                    </button>
                </div>
            </div>
        </form>
    </div>
</details>

<div class="card">
    <div class="card-header" style="justify-content:space-between;flex-wrap:wrap;gap:10px">
        <div style="display:flex;gap:6px;flex-wrap:wrap">
            @foreach(['' => 'Semua', 'waiting_verification' => 'Menunggu Verifikasi', 'unpaid' => 'Belum Dibayar', 'paid' => 'Lunas (SPJ)', 'cancelled' => 'Dibatalkan'] as $stKey => $stLabel)
                <a href="{{ route('superadmin.billing.index', array_filter(['status' => $stKey, 'q' => request('q')])) }}"
                   class="btn btn-xs {{ request('status', '') === $stKey ? 'btn-primary' : 'btn-ghost' }}"
                   style="{{ request('status', '') === $stKey ? 'background:#4338CA;border-color:#4338CA;color:#fff' : 'border:1px solid #E2E8F0' }}">
                    {{ $stLabel }}
                </a>
            @endforeach
        </div>
        <form method="GET" action="{{ route('superadmin.billing.index') }}" style="display:flex;gap:6px">
            @if(request('status'))
                <input type="hidden" name="status" value="{{ request('status') }}">
            @endif
            <input type="text" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Cari no invoice / sekolah..." style="width:210px" aria-label="Cari no invoice atau nama sekolah">
            <button type="submit" class="btn btn-xs btn-ghost" style="border:1px solid #CBD5E1" aria-label="Cari invoice"><i class="fas fa-search"></i></button>
        </form>
    </div>
    <div class="card-body tight">
        <div class="table-wrapper">
            <table class="table-compact" style="width:100%;font-size:12.5px">
                <thead>
                    <tr>
                        <th>No. Invoice &amp; Tanggal</th>
                        <th>Sekolah</th>
                        <th>Uraian &amp; Paket</th>
                        <th style="text-align:right">Nominal</th>
                        <th>Bukti Transfer</th>
                        <th>Status</th>
                        <th style="text-align:right">Aksi Verifikasi &amp; PDF</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($invoices as $inv)
                        <tr>
                            <td>
                                <div style="font-weight:700;font-family:monospace;color:#312E81">{{ $inv->nomor_invoice }}</div>
                                <div style="font-size:11px;color:var(--muted)">Terbit: {{ $inv->tgl_terbit?->format('d/m/Y') }}</div>
                            </td>
                            <td>
                                <div style="font-weight:700">{{ $inv->tenant?->nama_sekolah ?? '—' }}</div>
                                <div style="font-size:11px;color:var(--muted)">NPSN: {{ $inv->tenant?->npsn ?? '-' }}</div>
                            </td>
                            <td>
                                <div style="font-weight:600">{{ $inv->judul }}</div>
                                <span class="tag" style="font-size:10.5px;background:#EEF2FF;color:#4338CA">{{ strtoupper($inv->paket) }} • {{ $inv->durasi_bulan }} Bln</span>
                            </td>
                            <td style="text-align:right;font-weight:700">{{ $inv->nominalFormatted() }}</td>
                            <td>
                                @if($inv->bukti_bayar_path)
                                    <a href="{{ route('superadmin.billing.proof', $inv->uuid) }}" target="_blank" class="btn btn-xs btn-ghost" style="border:1px solid #A7F3D0;color:#065F46">
                                        <i class="fas fa-receipt"></i> Lihat Bukti
                                    </a>
                                    <div style="font-size:11px;color:var(--muted);margin-top:2px">{{ $inv->pengirim_nama }} ({{ $inv->metode_bayar }})</div>
                                @else
                                    <span style="color:var(--muted);font-size:11.5px">Belum diunggah</span>
                                @endif
                            </td>
                            <td>
                                @if($inv->status === 'paid')
                                    <span class="badge badge-success">Lunas</span>
                                @elseif($inv->status === 'waiting_verification')
                                    <span class="badge badge-warning">Menunggu Verifikasi</span>
                                @elseif($inv->status === 'cancelled')
                                    <span class="badge badge-secondary">Dibatalkan</span>
                                @else
                                    <span class="badge badge-danger">Belum Dibayar</span>
                                @endif
                            </td>
                            <td style="text-align:right">
                                <div style="display:inline-flex;gap:4px;flex-wrap:wrap;justify-content:flex-end">
                                    <a href="{{ route('superadmin.billing.pdf', $inv->uuid) }}" class="btn btn-xs btn-ghost" style="border:1px solid #CBD5E1" title="Unduh PDF SPJ BOS">
                                        <i class="fas fa-file-pdf" style="color:var(--bad)"></i> PDF
                                    </a>
                                    @if($inv->status !== 'paid' && $inv->status !== 'cancelled')
                                        <form method="POST" action="{{ route('superadmin.billing.verify', $inv->uuid) }}" style="margin:0;display:inline" onsubmit="return confirm('Setujui pelunasan {{ $inv->nomor_invoice }} dan otomatis perpanjang masa aktif sekolah +{{ $inv->durasi_bulan }} bulan?')">
                                            @csrf
                                            <input type="hidden" name="keputusan" value="approve">
                                            <button type="submit" class="btn btn-xs" style="background:#059669;color:#fff;font-weight:700">
                                                <i class="fas fa-check"></i> Lunas (+{{ $inv->durasi_bulan }}B)
                                            </button>
                                        </form>
                                    @endif
                                    @if($inv->status === 'waiting_verification')
                                        <form method="POST" action="{{ route('superadmin.billing.verify', $inv->uuid) }}" style="margin:0;display:inline" onsubmit="return confirm('Kembalikan bukti pembayaran ini agar diunggah ulang oleh sekolah?')">
                                            @csrf
                                            <input type="hidden" name="keputusan" value="reject">
                                            <button type="submit" class="btn btn-xs btn-warn">Tolak Bukti</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" style="text-align:center;padding:28px;color:var(--muted)">
                                Belum ada tagihan langganan sekolah yang tercatat.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($invoices->hasPages())
            <div style="padding:12px 16px">{{ $invoices->links() }}</div>
        @endif
    </div>
</div>

<script>
function hitungSaranNominal() {
    const paket = document.getElementById('invPaket').value;
    const durasi = parseInt(document.getElementById('invDurasi').value || '12', 10);
    const tarif = paket === 'enterprise' ? 600000 : (paket === 'pro' ? 300000 : 150000);
    document.getElementById('invNominal').value = tarif * durasi;
    document.getElementById('invJudul').value = `Langganan & Pemeliharaan Sistem e-Rapor & Asesmen Paket ${paket.toUpperCase()} (${durasi} Bulan)`;
}
</script>
@endsection
