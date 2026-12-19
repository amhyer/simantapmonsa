@extends('layouts.admin-with-tabs')

@section('title', 'Logo dan TTD - SIMANTAP')

@section('page_title', 'Logo dan TTD')
@section('page_subtitle', 'Unggah logo pemda, logo sekolah, tanda tangan kepala sekolah, dan kop sekolah (maks 2MB per file)')

@section('content')
    @include('admin.partials.subtabs', [
        'label' => 'Pengaturan Rapor & Cetak',
        'items' => [
            ['route' => 'admin.referensi.tanggal-rapor', 'label' => 'Tanggal Rapor', 'icon' => 'fas fa-calendar-alt'],
            ['route' => 'admin.referensi.logo-ttd', 'label' => 'Logo & TTD', 'icon' => 'fas fa-stamp'],
            ['route' => 'admin.cetak.pengaturan-rapor', 'label' => 'Pengaturan Cetak Rapor', 'icon' => 'fas fa-sliders-h'],
            ['route' => 'admin.cetak.modifikasi-tampilan', 'label' => 'Modifikasi Tampilan Rapor', 'icon' => 'fas fa-palette'],
        ],
    ])
    @php
        $dokumen = [
            'logo_pemda' => 'Logo Pemda',
            'logo_sekolah' => 'Logo Sekolah',
            'ttd_kepsek' => 'Tanda Tangan Kepala Sekolah (PNG Transparan)',
            'stempel_sekolah' => 'Stempel Sekolah (PNG Transparan)',
            'kop_sekolah' => 'Kop Sekolah',
        ];
    @endphp

    <form action="{{ route('admin.referensi.logo-ttd.store') }}" method="POST" enctype="multipart/form-data">
        @csrf
        <div class="card" style="margin-bottom:16px">
            <div class="card-body" style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end">
                <div style="flex:1;min-width:240px">
                    <label for="fld-referensi-logo-ttd-nip-kepsek" style="font-size:12px;font-weight:600;display:block;margin-bottom:4px">NIP Kepala Sekolah (tampil di cetakan PDF)</label>
                    <input id="fld-referensi-logo-ttd-nip-kepsek" type="text" name="nip_kepsek" value="{{ old('nip_kepsek', $pengaturan['nip_kepsek'] ?? '') }}"
                           placeholder="Misal: 19750101 200003 1 001"
                           style="width:100%;padding:8px 12px;border:1px solid #E4E7EC;border-radius:8px;font-size:13px">
                </div>
                <div style="font-size:12px;color:#667085">
                    Kepala Sekolah: <strong>{{ $sekolah?->kepala_sekolah ?: 'Belum diisi di Profil Sekolah' }}</strong>
                </div>
            </div>
        </div>
        <div class="grid grid-2" style="margin-bottom:16px">
            @foreach($dokumen as $key => $label)
                <div class="card">
                    <div class="card-header">
                        <h3>{{ $label }}</h3>
                    </div>
                    <div class="card-body" style="text-align:center">
                        @php
                            $isPrivate = in_array($key, ['ttd_kepsek', 'stempel_sekolah'], true);
                            $previewSrc = null;
                            if (!empty($pengaturan[$key])) {
                                $previewSrc = $isPrivate
                                    ? app(\App\Services\PembelajaranMendalam\TandaTanganPdfService::class)->toDataUri($pengaturan[$key])
                                    : asset('storage/' . $pengaturan[$key]);
                            }
                        @endphp
                        @if($previewSrc)
                            <img src="{{ $previewSrc }}" alt="{{ $label }}" style="max-width:180px;max-height:140px;border:1px solid #E4E7EC;border-radius:8px;padding:8px;margin-bottom:10px;background:#fff">
                        @else
                            <div class="empty-state" style="padding:16px">
                                <div class="icon">🖼️</div>
                                <p style="font-size:12px">Belum ada file</p>
                            </div>
                        @endif
                        <input type="file" name="{{ $key }}" accept=".jpeg,.jpg,.png" style="width:100%;padding:8px 12px;border:1px solid #E4E7EC;border-radius:8px;font-size:13px">
                    </div>
                </div>
            @endforeach
        </div>

        <div class="card" style="margin-bottom:16px">
            <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
                <h3>Tanda Tangan Wali Kelas</h3>
                <span class="tag tag-mut">{{ ($waliKelasList ?? collect())->count() }} wali kelas aktif</span>
            </div>
            <div class="card-body tight">
                @if(($waliKelasList ?? collect())->isNotEmpty())
                    <div class="table-wrapper">
                        <table style="width:100%;border-collapse:collapse">
                            <thead>
                                <tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC">
                                    <th style="padding:10px 14px;text-align:center;width:50px">No</th>
                                    <th style="padding:10px 14px;text-align:left">Data Wali Kelas</th>
                                    <th style="padding:10px 14px;text-align:center">Tanda Tangan</th>
                                    <th style="padding:10px 14px;text-align:left">Ubah / Hapus TTD</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($waliKelasList as $idx => $wk)
                                    @php $ttdUri = $ttdWaliMap[(string) $wk->id] ?? null; @endphp
                                    <tr>
                                        <td style="padding:10px 14px;border-bottom:1px solid #E4E7EC;text-align:center">{{ $idx + 1 }}</td>
                                        <td style="padding:10px 14px;border-bottom:1px solid #E4E7EC">
                                            <b>{{ $wk->nama_lengkap }}</b>
                                            <div style="font-size:12px;color:#667085">Wali Kelas: {{ $kelasByGuru[$wk->id] ?? '-' }}</div>
                                        </td>
                                        <td style="padding:10px 14px;border-bottom:1px solid #E4E7EC;text-align:center">
                                            @if($ttdUri)
                                                <img src="{{ $ttdUri }}" alt="TTD {{ $wk->nama_lengkap }}" style="max-width:120px;max-height:56px;border:1px solid #E4E7EC;border-radius:6px;padding:4px;background:#fff">
                                            @else
                                                <span style="font-size:12px;color:#98A2B3">Belum ada TTD</span>
                                            @endif
                                        </td>
                                        <td style="padding:10px 14px;border-bottom:1px solid #E4E7EC">
                                            <input type="file" name="ttd_wali[{{ $wk->id }}]" accept=".jpeg,.jpg,.png" style="font-size:12px;margin-bottom:4px;display:block">
                                            @if($ttdUri)
                                                <label style="font-size:12px;color:var(--bad);display:inline-flex;align-items:center;gap:4px;cursor:pointer">
                                                    <input type="checkbox" name="hapus_ttd_wali[{{ $wk->id }}]" value="1"> Hapus TTD
                                                </label>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="empty-state" style="padding:20px">
                        <p style="font-size:13px;color:#667085">Belum ada guru yang ditugaskan sebagai Wali Kelas pada rombel semester aktif.</p>
                    </div>
                @endif
            </div>
        </div>

        <button type="submit" class="btn btn-sm">Simpan Semua</button>
        <span style="font-size:12px;color:#667085;margin-left:8px">File lama otomatis terhapus saat diganti.</span>
    </form>
@endsection

