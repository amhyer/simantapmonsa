@extends('layouts.app')

@section('title', 'Pemberitahuan & Siaran Sekolah - SIMANTAP Super Admin')

@section('sidebar')
    @include('superadmin.partials.sidebar')
@endsection

@section('page_title', 'Pemberitahuan & Siaran ke Sekolah')
@section('page_subtitle', 'Kirim pengumuman platform, peringatan jatuh tempo, atau instruksi wajib tindak lanjut ke Admin Sekolah')

@section('content')
<style>
    :root {
        --navy: #4338CA;
        --navy-light: #6366F1;
        --navy-dark: #312E81;
    }
</style>

<div class="grid grid-2" style="align-items:start;margin-bottom:24px">
    {{-- Form Kirim Pemberitahuan --}}
    <div class="card">
        <div class="card-header" style="justify-content:space-between">
            <h3><i class="fas fa-bullhorn" style="margin-right:8px;color:#4338CA"></i>Kirim Pemberitahuan ke Admin Sekolah</h3>
            <span class="tag" style="background:#EEF2FF;color:#4338CA;font-weight:700">Otoritas Platform</span>
        </div>
        <div class="card-body">
            <div style="margin-bottom:14px;padding:10px 12px;border-radius:8px;background:#F8FAFC;border:1px solid #E2E8F0">
                <div style="font-size:11.5px;font-weight:700;color:#4338CA;margin-bottom:6px">
                    <i class="fas fa-wand-magic-sparkles"></i> Template Cepat 1-Klik:
                </div>
                <div style="display:flex;gap:6px;flex-wrap:wrap">
                    <button type="button" class="btn btn-xs btn-ghost" onclick="pakaiTemplateSiaran('maintenance')">Jadwal Maintenance</button>
                    <button type="button" class="btn btn-xs btn-ghost" onclick="pakaiTemplateSiaran('langganan')">Pengingat Jatuh Tempo</button>
                    <button type="button" class="btn btn-xs btn-ghost" onclick="pakaiTemplateSiaran('rapor')">Batas Pengisian Rapor</button>
                    <button type="button" class="btn btn-xs btn-ghost" onclick="pakaiTemplateSiaran('backup')">Imbauan Backup &amp; MFA</button>
                </div>
            </div>

            <form method="POST" action="{{ route('superadmin.notifications.store') }}">
                @csrf

                <div class="grid grid-2" style="gap:12px;margin-bottom:14px">
                    <div class="form-group">
                        <label for="fld-notif-target-mode" class="form-label">Sasaran Penerima <span style="color:var(--bad)">*</span></label>
                        <select id="fld-notif-target-mode" name="target_mode" class="form-control" onchange="toggleTargetTenant(this.value)">
                            <option value="broadcast" {{ old('target_mode', $preselectedTenantId ? 'single' : 'broadcast') === 'broadcast' ? 'selected' : '' }}>
                                Siaran ke Semua Sekolah ({{ $totalActiveTenants }} Aktif)
                            </option>
                            <option value="single" {{ old('target_mode', $preselectedTenantId ? 'single' : 'broadcast') === 'single' ? 'selected' : '' }}>
                                Khusus 1 Sekolah Tertentu
                            </option>
                        </select>
                    </div>

                    <div class="form-group" id="wrapTargetTenant" style="{{ old('target_mode', $preselectedTenantId ? 'single' : 'broadcast') === 'single' ? '' : 'display:none' }}">
                        <label for="fld-notif-tenant-id" class="form-label">Pilih Sekolah Tujuan <span style="color:var(--bad)">*</span></label>
                        <select id="fld-notif-tenant-id" name="tenant_id" class="form-control">
                            <option value="">-- Pilih Sekolah --</option>
                            @foreach($tenants as $t)
                                <option value="{{ $t->id }}" {{ (int) old('tenant_id', $preselectedTenantId) === (int) $t->id ? 'selected' : '' }}>
                                    {{ $t->nama_sekolah }} (NPSN: {{ $t->npsn }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid grid-2" style="gap:12px;margin-bottom:14px">
                    <div class="form-group">
                        <label for="fld-notif-tingkat" class="form-label">Tingkat Urgensi &amp; Aturan Perlakuan <span style="color:var(--bad)">*</span></label>
                        <select id="fld-notif-tingkat" name="tingkat" class="form-control" onchange="syncCriticalRule(this.value)">
                            <option value="info" {{ old('tingkat') === 'info' ? 'selected' : '' }}>1. Informasi Resmi (Biru — Dapat Ditutup)</option>
                            <option value="warning" {{ old('tingkat') === 'warning' ? 'selected' : '' }}>2. Peringatan Penting (Kuning — Menempel sampai Dibaca)</option>
                            <option value="critical" {{ old('tingkat') === 'critical' ? 'selected' : '' }}>3. Mendesak / Wajib Tindak Lanjut (Merah — Wajib Balas)</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="fld-notif-batas-waktu" class="form-label">Batas Waktu Tindak Lanjut (Opsional)</label>
                        <input id="fld-notif-batas-waktu" type="date" name="batas_waktu" class="form-control" value="{{ old('batas_waktu') }}">
                    </div>
                </div>

                <div class="form-group" style="margin-bottom:14px">
                    <label for="fld-notif-judul" class="form-label">Judul Pemberitahuan <span style="color:var(--bad)">*</span></label>
                    <input id="fld-notif-judul" type="text" name="judul" class="form-control" maxlength="180" required value="{{ old('judul') }}" placeholder="Contoh: Pemeliharaan Server Terjadwal / Pengingat Aktivasi MFA Admin Sekolah">
                </div>

                <div class="form-group" style="margin-bottom:14px">
                    <label for="fld-notif-pesan" class="form-label">Isi Pesan / Instruksi ke Admin Sekolah <span style="color:var(--bad)">*</span></label>
                    <textarea id="fld-notif-pesan" name="pesan" rows="4" class="form-control" maxlength="3000" required placeholder="Tuliskan detail pengumuman, alasan, dan langkah yang harus dilakukan Admin Sekolah...">{{ old('pesan') }}</textarea>
                </div>

                <div class="grid grid-2" style="gap:12px;margin-bottom:14px">
                    <div class="form-group">
                        <label for="fld-notif-tautan" class="form-label">Tautan Aksi Cepat Internal (Opsional)</label>
                        <input id="fld-notif-tautan" type="text" name="tautan_aksi" class="form-control" value="{{ old('tautan_aksi') }}" placeholder="Contoh: /akun/keamanan/mfa atau /admin/backup">
                        <small style="font-size:11px;color:var(--muted)">Path relatif internal agar Admin langsung menuju menu terkait.</small>
                    </div>
                    <div class="form-group">
                        <label for="fld-notif-label-aksi" class="form-label">Label Tombol Aksi (Opsional)</label>
                        <input id="fld-notif-label-aksi" type="text" name="label_aksi" class="form-control" maxlength="80" value="{{ old('label_aksi') }}" placeholder="Contoh: Aktifkan MFA Sekarang">
                    </div>
                </div>

                <label style="display:flex;align-items:center;gap:8px;font-size:13px;margin-bottom:16px;cursor:pointer">
                    <input type="checkbox" id="chkWajibTindakLanjut" name="wajib_tindak_lanjut" value="1" {{ old('wajib_tindak_lanjut') ? 'checked' : '' }}>
                    <span>Wajibkan Admin Sekolah menulis <b>konfirmasi / laporan tindak lanjut</b> (otomatis aktif untuk tingkat Mendesak).</span>
                </label>

                <button type="submit" class="btn btn-primary" style="background:#4338CA;border-color:#4338CA;width:100%;justify-content:center">
                    <i class="fas fa-paper-plane"></i> Kirim Pemberitahuan Sekarang
                </button>
            </form>
        </div>
    </div>

    {{-- Panduan Aturan Perlakuan --}}
    <div class="card">
        <div class="card-header">
            <h3><i class="fas fa-gavel" style="margin-right:8px;color:#4338CA"></i>Aturan Perlakuan &amp; Respons Sekolah</h3>
        </div>
        <div class="card-body" style="font-size:13px;line-height:1.6;color:#334155">
            <div style="padding:12px;border-radius:10px;background:#EFF6FF;border:1px solid #BFDBFE;margin-bottom:12px">
                <div style="font-weight:700;color:#1D4ED8"><i class="fas fa-info-circle"></i> 1. Informasi Resmi (Biru)</div>
                <div>Muncul di lonceng notifikasi dan banner dasbor Admin Sekolah. Akses berjalan normal dan Admin cukup klik <b>Tandai Sudah Dibaca</b>.</div>
            </div>
            <div style="padding:12px;border-radius:10px;background:#FFFBEB;border:1px solid #FDE68A;margin-bottom:12px">
                <div style="font-weight:700;color:#B45309"><i class="fas fa-exclamation-triangle"></i> 2. Peringatan Penting (Kuning)</div>
                <div>Banner kuning menempel di bagian atas Dasbor Admin setiap kali login hingga Admin melakukan konfirmasi baca (mis. kuota hampir penuh / jadwal <i>maintenance</i>).</div>
            </div>
            <div style="padding:12px;border-radius:10px;background:#FEF2F2;border:1px solid #FECACA;margin-bottom:12px">
                <div style="font-weight:700;color:var(--bad)"><i class="fas fa-radiation"></i> 3. Mendesak / Wajib Tindak Lanjut (Merah)</div>
                <div>Banner merah prioritas tinggi. Admin Sekolah <b>tidak dapat menutup banner tanpa mengirim laporan tindak lanjut</b> (yang langsung tercatat beserta jam &amp; nama admin di tabel riwayat di bawah).</div>
            </div>
            <div style="font-size:12px;color:var(--muted)">
                <i class="fas fa-shield-alt"></i> <b>Isolasi Privasi:</b> Seluruh pemberitahuan platform hanya muncul pada akun <b>Administrator Sekolah</b>, tidak pernah ditampilkan ke Siswa atau Orang Tua.
            </div>
        </div>
    </div>
</div>

{{-- Riwayat Pengiriman & Status Baca / Balasan Sekolah --}}
<div class="card">
    <div class="card-header" style="justify-content:space-between">
        <h3><i class="fas fa-history" style="margin-right:8px;color:#4338CA"></i>Riwayat Pemberitahuan &amp; Respons Admin Sekolah</h3>
        <span class="tag tag-mut">{{ $notifications->total() }} terkirim</span>
    </div>
    <div class="card-body tight">
        @if($notifications->count() > 0)
            <div class="table-wrapper">
                <table style="width:100%;border-collapse:collapse;font-size:13px">
                    <thead>
                        <tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC">
                            <th style="padding:11px 14px;text-align:left">Waktu &amp; Sasaran</th>
                            <th style="padding:11px 14px;text-align:left">Tingkat &amp; Pesan</th>
                            <th style="padding:11px 14px;text-align:left">Status Baca &amp; Tindak Lanjut Sekolah</th>
                            <th style="padding:11px 14px;text-align:right">Kontrol</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($notifications as $n)
                            <tr style="border-bottom:1px solid #E4E7EC;vertical-align:top">
                                <td style="padding:12px 14px;min-width:180px">
                                    <div style="font-weight:700;color:var(--text)">
                                        @if($n->tenant)
                                            <i class="fas fa-school" style="color:#4338CA"></i> {{ $n->tenant->nama_sekolah }}
                                        @else
                                            <span class="tag" style="background:#EEF2FF;color:#4338CA"><i class="fas fa-broadcast-tower"></i> Semua Sekolah</span>
                                        @endif
                                    </div>
                                    <div style="font-size:11.5px;color:var(--muted);margin-top:4px">
                                        {{ $n->created_at?->format('d M Y, H:i') }}
                                        @if($n->batas_waktu)
                                            <br><span style="color:#B45309;font-weight:600">Batas: {{ $n->batas_waktu->format('d M Y') }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td style="padding:12px 14px;max-width:420px">
                                    <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:4px">
                                        @if($n->tingkat === 'critical')
                                            <span class="tag tag-bad">Mendesak</span>
                                        @elseif($n->tingkat === 'warning')
                                            <span class="tag tag-warn">Peringatan</span>
                                        @else
                                            <span class="tag tag-primary">Informasi</span>
                                        @endif
                                        @if($n->wajib_tindak_lanjut)
                                            <span class="tag tag-gold" style="white-space:nowrap">Wajib Tindak Lanjut</span>
                                        @endif
                                        @if(!$n->aktif)
                                            <span class="tag tag-mut">Ditarik / Nonaktif</span>
                                        @endif
                                    </div>
                                    <div style="font-weight:700;color:var(--text)">{{ $n->judul }}</div>
                                    <div style="color:#475467;font-size:12.5px;margin-top:3px;white-space:pre-line">{{ Str::limit($n->pesan, 220) }}</div>
                                    @if($n->tautan_aksi)
                                        <div style="font-size:11.5px;color:#4338CA;margin-top:4px">
                                            <i class="fas fa-link"></i> Aksi: <code>{{ $n->tautan_aksi }}</code>
                                        </div>
                                    @endif
                                </td>
                                <td style="padding:12px 14px;min-width:250px">
                                    @if($n->receipts->isEmpty())
                                        <span class="tag tag-mut"><i class="fas fa-clock"></i> Belum Dibaca Sekolah</span>
                                    @else
                                        @foreach($n->receipts as $rc)
                                            <div style="padding:8px 10px;border-radius:8px;background:#F8FAFC;border:1px solid #E2E8F0;margin-bottom:6px">
                                                <div style="font-size:12px;font-weight:700;color:#027A48">
                                                    <i class="fas fa-check-double"></i>
                                                    {{ $rc->tenant?->nama_sekolah ?? 'Sekolah Utama' }}
                                                    — Dibaca {{ $rc->acknowledged_at?->format('d/m H:i') }}
                                                </div>
                                                @if($rc->reader)
                                                    <div style="font-size:11px;color:var(--muted)">Oleh: {{ $rc->reader->nama_lengkap }}</div>
                                                @endif
                                                @if($rc->tanggapan_sekolah)
                                                    <div style="margin-top:6px;padding-top:6px;border-top:1px dashed #CBD5E1;font-size:12px;color:#1E293B">
                                                        <b>Tindak Lanjut Sekolah:</b><br>{{ $rc->tanggapan_sekolah }}
                                                    </div>
                                                @endif
                                            </div>
                                        @endforeach
                                    @endif
                                </td>
                                <td style="padding:12px 14px;text-align:right;white-space:nowrap">
                                    <form method="POST" action="{{ route('superadmin.notifications.toggle', $n->uuid) }}" style="display:inline">
                                        @csrf
                                        <button type="submit" class="btn btn-xs btn-ghost" style="border:1px solid #E4E7EC">
                                            {{ $n->aktif ? 'Tarik' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('superadmin.notifications.destroy', $n->uuid) }}" style="display:inline" onsubmit="return confirm('Hapus pemberitahuan ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-xs btn-ghost" style="color:var(--bad)" aria-label="Hapus pemberitahuan">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div style="padding:12px 16px">{{ $notifications->links() }}</div>
        @else
            <div class="empty" style="padding:28px">
                <div class="icon">📢</div>
                <b>Belum ada pemberitahuan terkirim</b>
                <p>Gunakan formulir di atas untuk mengirim pengumuman atau instruksi ke Admin Sekolah.</p>
            </div>
        @endif
    </div>
</div>

{{-- Tiket Bantuan & Permohonan Masuk dari Admin Sekolah --}}
<div class="card" style="margin-top:24px">
    <div class="card-header" style="justify-content:space-between;flex-wrap:wrap;gap:10px">
        <h3><i class="fas fa-headset" style="margin-right:8px;color:#4338CA"></i>Tiket Bantuan &amp; Permohonan dari Admin Sekolah</h3>
        <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
            <button type="button" class="btn btn-xs btn-primary ticket-filter-btn" onclick="filterTiketSekolah('all', this)" style="background:#4338CA;border-color:#4338CA">Semua</button>
            <button type="button" class="btn btn-xs btn-ghost ticket-filter-btn" onclick="filterTiketSekolah('menunggu', this)">Menunggu</button>
            <button type="button" class="btn btn-xs btn-ghost ticket-filter-btn" onclick="filterTiketSekolah('diproses', this)">Diproses</button>
            <button type="button" class="btn btn-xs btn-ghost ticket-filter-btn" onclick="filterTiketSekolah('selesai', this)">Selesai</button>
            <span class="tag tag-mut">{{ isset($supportTickets) ? $supportTickets->count() : 0 }} tiket</span>
        </div>
    </div>
    <div class="card-body tight">
        @if(isset($supportTickets) && $supportTickets->isNotEmpty())
            <div class="table-wrapper">
                <table style="width:100%;border-collapse:collapse;font-size:13px">
                    <thead>
                        <tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC">
                            <th style="padding:11px 14px;text-align:left">Sekolah &amp; Pengirim</th>
                            <th style="padding:11px 14px;text-align:left">Kategori &amp; Isi Permohonan</th>
                            <th style="padding:11px 14px;text-align:left">Status &amp; Balasan Super Admin</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($supportTickets as $tk)
                            <tr class="ticket-row-item" data-ticket-status="{{ $tk->status }}" style="border-bottom:1px solid #E4E7EC;vertical-align:top">
                                <td style="padding:12px 14px;min-width:190px">
                                    <div style="font-weight:700;color:#4338CA">{{ $tk->tenant?->nama_sekolah ?? 'Sekolah Utama' }}</div>
                                    <div style="font-size:11.5px;color:var(--muted)">
                                        Oleh: {{ $tk->sender?->nama_lengkap ?? 'Admin' }}<br>
                                        {{ $tk->created_at?->format('d M Y, H:i') }}
                                    </div>
                                </td>
                                <td style="padding:12px 14px;max-width:420px">
                                    <span class="tag tag-primary" style="font-size:11px;margin-bottom:4px">{{ $tk->labelKategori() }}</span>
                                    <div style="font-weight:700;color:var(--text)">{{ $tk->subjek }}</div>
                                    <div style="font-size:12.5px;color:#475467;margin-top:3px;white-space:pre-line">{{ $tk->pesan }}</div>
                                </td>
                                <td style="padding:12px 14px;min-width:290px">
                                    <form method="POST" action="{{ route('superadmin.notifications.reply-ticket', $tk->uuid) }}" style="display:grid;gap:8px">
                                        @csrf
                                        <div style="display:flex;gap:8px;align-items:center">
                                            <select name="status" class="form-control form-control-sm" style="width:auto">
                                                <option value="menunggu" {{ $tk->status === 'menunggu' ? 'selected' : '' }}>Menunggu</option>
                                                <option value="diproses" {{ $tk->status === 'diproses' ? 'selected' : '' }}>Diproses</option>
                                                <option value="selesai" {{ $tk->status === 'selesai' ? 'selected' : '' }}>Selesai</option>
                                            </select>
                                            <button type="submit" class="btn btn-xs" style="background:#4338CA;border-color:#4338CA;color:#fff">
                                                <i class="fas fa-reply"></i> Kirim Balasan
                                            </button>
                                        </div>
                                        <textarea name="balasan_pusat" rows="2" class="form-control form-control-sm" required maxlength="2500" placeholder="Tulis jawaban / tindak lanjut ke Admin Sekolah...">{{ old('balasan_pusat', $tk->balasan_pusat) }}</textarea>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="empty" style="padding:24px">
                <p style="margin:0">Belum ada tiket permohonan bantuan dari sekolah.</p>
            </div>
        @endif
    </div>
</div>

<script>
function toggleTargetTenant(val) {
    document.getElementById('wrapTargetTenant').style.display = (val === 'single') ? 'block' : 'none';
}
function syncCriticalRule(val) {
    const chk = document.getElementById('chkWajibTindakLanjut');
    chk.checked = (val === 'critical');
}

function pakaiTemplateSiaran(jenis) {
    const templates = {
        maintenance: {
            tingkat: 'info',
            judul: 'Pemberitahuan Pemeliharaan Terjadwal Server SIMANTAP',
            pesan: 'Yth. Operator Sekolah,\n\nKami akan melakukan pemeliharaan rutin server untuk peningkatan performa. Selama jendela pemeliharaan (~30 menit), mohon tidak menjalankan sinkronisasi massal.\n\nTerima kasih atas kerja samanya.',
            tautan: '/admin/dashboard',
            label: 'Buka Dasbor'
        },
        langganan: {
            tingkat: 'warning',
            judul: 'Pengingat Perpanjangan Masa Aktif Layanan Sekolah',
            pesan: 'Yth. Operator & Kepala Sekolah,\n\nMasa aktif layanan SIMANTAP sekolah Anda akan segera jatuh tempo. Mohon melakukan konfirmasi perpanjangan melalui menu Tiket Bantuan agar akses layanan tetap berjalan lancar.',
            tautan: '/admin/pemberitahuan',
            label: 'Konfirmasi Perpanjangan'
        },
        rapor: {
            tingkat: 'warning',
            judul: 'Batas Akhir Pengisian Nilai & Pemeriksaan Tanggal Rapor',
            pesan: 'Yth. Operator Sekolah,\n\nMenjelang pembagian rapor semester ini, mohon pastikan seluruh Wali Kelas dan Guru Mapel telah melengkapi nilai e-Rapor serta periksa pengaturan Tanggal Rapor dan Nama/NIP Kepala Sekolah.',
            tautan: '/admin/penilaian/status',
            label: 'Cek Status Penilaian'
        },
        backup: {
            tingkat: 'critical',
            judul: 'Instruksi Wajib Backup Data Sekolah & Aktivasi Keamanan MFA',
            pesan: 'Yth. Operator Sekolah,\n\nDemi keamanan data akademik semester berjalan, mohon segera mengunduh cadangan data sekolah (.json / .xsp) dan mengaktifkan MFA pada akun Operator, lalu kirimkan konfirmasi tindak lanjut di bawah ini.',
            tautan: '/admin/backup',
            label: 'Buka Menu Backup'
        }
    };
    const tpl = templates[jenis];
    if (!tpl) return;
    document.getElementById('fld-notif-tingkat').value = tpl.tingkat;
    syncCriticalRule(tpl.tingkat);
    document.getElementById('fld-notif-judul').value = tpl.judul;
    document.getElementById('fld-notif-pesan').value = tpl.pesan;
    document.getElementById('fld-notif-tautan').value = tpl.tautan;
    document.getElementById('fld-notif-label-aksi').value = tpl.label;
}

function filterTiketSekolah(status, btn) {
    document.querySelectorAll('.ticket-filter-btn').forEach(b => {
        b.classList.add('btn-ghost');
        b.style.background = '';
        b.style.borderColor = '';
        b.style.color = '';
    });
    if (btn) {
        btn.classList.remove('btn-ghost');
        btn.style.background = '#4338CA';
        btn.style.borderColor = '#4338CA';
        btn.style.color = '#fff';
    }
    document.querySelectorAll('.ticket-row-item').forEach(tr => {
        tr.style.display = (status === 'all' || tr.dataset.ticketStatus === status) ? '' : 'none';
    });
}
</script>
@endsection
