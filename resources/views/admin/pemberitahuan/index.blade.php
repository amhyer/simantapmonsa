@extends('layouts.admin-with-tabs')

@section('title', 'Pemberitahuan Pusat Platform - SIMANTAP')
@section('page_title', 'Pemberitahuan dari Super Admin')
@section('page_subtitle', 'Instruksi resmi, pengumuman pemeliharaan, dan tindak lanjut tata kelola sekolah')

@section('content')
    <div class="card" style="margin-bottom:20px;background:#F8FAFC;border:1px solid #E2E8F0">
        <div class="card-body" style="font-size:13px;color:#334155;display:flex;align-items:center;gap:12px;flex-wrap:wrap">
            <i class="fas fa-shield-halved" style="font-size:20px;color:var(--navy)"></i>
            <div style="flex:1;min-width:240px">
                <b>Aturan Tindak Lanjut Sekolah:</b> Pemberitahuan berlabel <span class="tag tag-primary">Informasi</span> cukup ditandai sudah dibaca. Pemberitahuan <span class="tag tag-warn">Peringatan</span> akan terus tampil di Dasbor hingga dikonfirmasi, sedangkan <span class="tag tag-bad">Mendesak / Wajib Tindak Lanjut</span> mewajibkan Anda mengisi laporan tindak lanjut ke Super Admin.
            </div>
        </div>
    </div>

    @if($errors->any())
        <div class="note note-warn" style="margin-bottom:16px">
            <i class="fas fa-exclamation-triangle"></i> {{ $errors->first() }}
        </div>
    @endif

    @forelse($notifications as $n)
        @php
            $receipt = $n->receipts->first();
            $sudahKonfirmasi = $receipt && $receipt->acknowledged_at && (!$n->wajib_tindak_lanjut || !empty($receipt->tanggapan_sekolah));
            $borderColor = match ($n->tingkat) {
                'critical' => 'var(--bad)',
                'warning' => '#F59E0B',
                default => '#3B82F6',
            };
            $bgHeader = match ($n->tingkat) {
                'critical' => '#FEF2F2',
                'warning' => '#FFFBEB',
                default => '#EFF6FF',
            };
        @endphp
        <div class="card" style="margin-bottom:16px;border-left:4px solid {{ $borderColor }}">
            <div class="card-header" style="background:{{ $bgHeader }};justify-content:space-between;flex-wrap:wrap;gap:8px">
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                    @if($n->tingkat === 'critical')
                        <span class="tag tag-bad"><i class="fas fa-radiation"></i> Mendesak</span>
                    @elseif($n->tingkat === 'warning')
                        <span class="tag tag-warn"><i class="fas fa-exclamation-triangle"></i> Peringatan</span>
                    @else
                        <span class="tag tag-primary"><i class="fas fa-info-circle"></i> Informasi</span>
                    @endif
                    <h3 style="margin:0;font-size:15px">{{ $n->judul }}</h3>
                </div>
                <div style="display:flex;align-items:center;gap:8px">
                    @if($sudahKonfirmasi)
                        <span class="tag tag-ok"><i class="fas fa-check-circle"></i> Sudah Dikonfirmasi</span>
                    @else
                        <span class="tag tag-warn"><i class="fas fa-bell"></i> Menunggu Konfirmasi</span>
                    @endif
                    <span style="font-size:12px;color:var(--muted)">{{ $n->created_at?->format('d M Y, H:i') }}</span>
                </div>
            </div>
            <div class="card-body">
                <div style="font-size:13.5px;color:var(--text);line-height:1.65;white-space:pre-line;margin-bottom:14px">{{ $n->pesan }}</div>

                <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;font-size:12px;color:var(--muted);margin-bottom:14px">
                    <span><i class="fas fa-user-shield"></i> Pengirim: <b>{{ $n->sender?->nama_lengkap ?? 'Super Administrator' }}</b></span>
                    <span>&bull; Sasaran: <b>{{ $n->tenant_id ? 'Khusus Sekolah Anda' : 'Siaran Seluruh Sekolah' }}</b></span>
                    @if($n->batas_waktu)
                        <span style="color:#B45309;font-weight:700">&bull; Batas Waktu: {{ $n->batas_waktu->format('d M Y') }}</span>
                    @endif
                </div>

                @if($n->tautan_aksi)
                    <div style="margin-bottom:16px">
                        <a href="{{ url($n->tautan_aksi) }}" class="btn btn-sm btn-primary">
                            <i class="fas fa-arrow-right"></i> {{ $n->label_aksi ?: 'Buka Menu Tindak Lanjut' }}
                        </a>
                    </div>
                @endif

                @if($receipt && $receipt->tanggapan_sekolah)
                    <div style="padding:12px 14px;border-radius:8px;background:#F0FDF4;border:1px solid #BBF7D0;margin-bottom:12px;font-size:13px">
                        <div style="font-weight:700;color:#166534;margin-bottom:4px">
                            <i class="fas fa-reply"></i> Laporan Tindak Lanjut Sekolah Anda ({{ $receipt->replied_at?->format('d M Y, H:i') }}):
                        </div>
                        <div style="color:#14532D;white-space:pre-line">{{ $receipt->tanggapan_sekolah }}</div>
                    </div>
                @endif

                @if(!$sudahKonfirmasi || $n->wajib_tindak_lanjut)
                    <form method="POST" action="{{ route('admin.pemberitahuan.acknowledge', $n->uuid) }}" style="padding-top:12px;border-top:1px solid #E4E7EC">
                        @csrf
                        @if($n->wajib_tindak_lanjut)
                            <div style="margin-bottom:10px">
                                <label for="fld-tanggapan-{{ $n->id }}" class="form-label" style="font-size:12.5px;font-weight:700">
                                    Laporan / Konfirmasi Tindak Lanjut Sekolah <span style="color:var(--bad)">*</span>
                                </label>
                                <textarea id="fld-tanggapan-{{ $n->id }}" name="tanggapan_sekolah" rows="2" class="form-control" required maxlength="1500" placeholder="Tuliskan tindakan yang sudah dilakukan sekolah (mis. MFA sudah diaktifkan / data sudah diperbaiki)...">{{ old('tanggapan_sekolah', $receipt?->tanggapan_sekolah) }}</textarea>
                            </div>
                            <button type="submit" class="btn btn-sm btn-primary">
                                <i class="fas fa-paper-plane"></i> {{ $sudahKonfirmasi ? 'Perbarui Laporan Tindak Lanjut' : 'Kirim Konfirmasi & Tindak Lanjut' }}
                            </button>
                        @else
                            <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
                                <input type="text" name="tanggapan_sekolah" class="form-control" style="flex:1;min-width:220px" maxlength="1500" placeholder="Catatan balasan opsional ke Super Admin...">
                                <button type="submit" class="btn btn-sm btn-primary">
                                    <i class="fas fa-check"></i> Tandai Sudah Dibaca &amp; Dipahami
                                </button>
                            </div>
                        @endif
                    </form>
                @endif
            </div>
        </div>
    @empty
        <div class="card">
            <div class="card-body">
                <div class="empty" style="padding:28px">
                    <div class="icon">🔔</div>
                    <b>Belum ada pemberitahuan dari Super Admin</b>
                    <p>Pengumuman resmi platform atau instruksi khusus untuk sekolah Anda akan muncul di sini.</p>
                </div>
            </div>
        </div>
    @endforelse

    <div style="margin-top:12px;margin-bottom:24px">{{ $notifications->links() }}</div>

    {{-- Komunikasi 2 Arah: Ajukan Bantuan / Permohonan ke Super Admin --}}
    <div class="grid grid-2" style="align-items:start">
        <div class="card">
            <div class="card-header" style="background:#ECFDF5;border-bottom:1px solid #A7F3D0">
                <h3 style="color:#065F46"><i class="fas fa-headset" style="margin-right:8px"></i>Ajukan Bantuan / Permohonan ke Super Admin</h3>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('admin.pemberitahuan.ticket.store') }}">
                    @csrf
                    <div class="form-group" style="margin-bottom:12px">
                        <label for="fld-ticket-kategori" class="form-label">Kategori Permohonan</label>
                        <select id="fld-ticket-kategori" name="kategori" class="form-control" style="width:100%">
                            <option value="kuota">Tambah Kuota Siswa / Storage</option>
                            <option value="langganan">Konfirmasi Perpanjangan Masa Aktif</option>
                            <option value="sinkronisasi">Kendala Sinkronisasi Dapodik / Restore .xsp</option>
                            <option value="keamanan">Bantuan Akun / Reset MFA</option>
                            <option value="umum">Pertanyaan &amp; Bantuan Umum</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom:12px">
                        <label for="fld-ticket-subjek" class="form-label">Subjek / Judul Singkat <span style="color:var(--bad)">*</span></label>
                        <input id="fld-ticket-subjek" type="text" name="subjek" class="form-control" required maxlength="180" placeholder="Contoh: Mohon penambahan kuota siswa menjadi 650 siswa">
                    </div>
                    <div class="form-group" style="margin-bottom:14px">
                        <label for="fld-ticket-pesan" class="form-label">Rincian Permohonan / Kendala <span style="color:var(--bad)">*</span></label>
                        <textarea id="fld-ticket-pesan" name="pesan" rows="3" class="form-control" required maxlength="2500" placeholder="Jelaskan detail kebutuhan atau kendala yang dialami sekolah Anda..."></textarea>
                    </div>
                    <button type="submit" class="btn btn-sm" style="background:#059669;border-color:#059669;color:#fff;width:100%;justify-content:center">
                        <i class="fas fa-paper-plane"></i> Kirim Permohonan ke Super Admin
                    </button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header" style="justify-content:space-between">
                <h3><i class="fas fa-inbox" style="margin-right:8px;color:#059669"></i>Riwayat Tiket Bantuan Sekolah Anda</h3>
                <span class="tag tag-mut">{{ isset($tickets) ? $tickets->count() : 0 }} tiket</span>
            </div>
            <div class="card-body" style="display:grid;gap:12px">
                @forelse($tickets ?? [] as $tk)
                    <div style="padding:12px 14px;border-radius:10px;border:1px solid #E2E8F0;background:#FFFFFF">
                        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:4px">
                            <span class="tag tag-primary" style="font-size:11px">{{ $tk->labelKategori() }}</span>
                            @if($tk->status === 'selesai')
                                <span class="tag tag-ok" style="font-size:11px"><i class="fas fa-check"></i> Selesai</span>
                            @elseif($tk->status === 'diproses')
                                <span class="tag tag-gold" style="font-size:11px"><i class="fas fa-spinner"></i> Diproses</span>
                            @else
                                <span class="tag tag-warn" style="font-size:11px"><i class="fas fa-clock"></i> Menunggu Respons</span>
                            @endif
                        </div>
                        <div style="font-weight:700;font-size:13.5px;color:#0F172A">{{ $tk->subjek }}</div>
                        <div style="font-size:12.5px;color:#475569;margin-top:3px;white-space:pre-line">{{ $tk->pesan }}</div>
                        <div style="font-size:11px;color:#94A3B8;margin-top:4px">Dikirim {{ $tk->created_at?->diffForHumans() }}</div>

                        @if($tk->balasan_pusat)
                            <div style="margin-top:10px;padding:10px 12px;border-radius:8px;background:#EFF6FF;border-left:3px solid #3B82F6;font-size:12.5px;color:#1E3A8A">
                                <div style="font-weight:700;margin-bottom:2px">
                                    <i class="fas fa-reply"></i> Jawaban Super Admin ({{ $tk->replied_at?->format('d M Y H:i') }}):
                                </div>
                                <div style="white-space:pre-line">{{ $tk->balasan_pusat }}</div>
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="empty" style="padding:20px">
                        <p style="margin:0;font-size:13px">Belum ada tiket permohonan yang diajukan sekolah Anda.</p>
                    </div>
                @endforelse
            </div>
        </div>
    </div>
@endsection
