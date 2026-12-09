@extends('layouts.admin-with-tabs')

@section('title', 'Identitas Sekolah - SIMANTAP')

@section('page_title', 'Identitas Sekolah')
@section('page_subtitle', 'Profil dan identitas resmi sekolah')

@section('content')
    @if($sekolahSettings && $sekolahSettings->npsn)
        <div class="note" style="display:flex;align-items:center;gap:8px;margin-bottom:16px">
            <i class="fas fa-link" aria-hidden="true" style="color:var(--navy)"></i>
            <span>Data ini bersumber dari <b>Dapodik Bridge</b> (NPSN: {{ $sekolahSettings->npsn }}). Anda dapat mengedit jika ada perubahan.</span>
        </div>
    @endif

    <div class="card">
        <div class="card-header">
            <h3>Informasi Sekolah</h3>
        </div>
        <div class="card-body">
            <form action="{{ route('admin.sekolah.update') }}" method="POST" id="sekolahForm">
                @csrf
                <div style="margin-bottom:16px">
                    <label class="form-label" for="nama_sekolah">Nama Sekolah *</label>
                    <input type="text" name="nama_sekolah" id="nama_sekolah" class="form-control" value="{{ old('nama_sekolah', $sekolahSettings->nama_sekolah ?? '') }}" required>
                </div>

                <div class="grid grid-2" style="margin-bottom:16px">
                    <div>
                        <label class="form-label" for="npsn">NPSN</label>
                        <div style="display:flex;gap:8px">
                            <input type="text" name="npsn" id="npsn" class="form-control" value="{{ old('npsn', $sekolahSettings->npsn ?? '') }}" maxlength="8" placeholder="8 digit angka" style="flex:1">
                            <button type="button" id="btnLookup" onclick="lookupNpsn()" class="btn btn-primary">
                                <i class="fas fa-search" aria-hidden="true"></i> Cari
                            </button>
                        </div>
                        <div id="lookupStatus" style="margin-top:6px;font-size:12px;display:none"></div>
                    </div>
                    <div>
                        <label class="form-label" for="jenis_sekolah">Jenis Sekolah</label>
                        <select name="jenis_sekolah" id="jenis_sekolah" class="form-control w-100">
                            <option value="">-- Pilih --</option>
                            <option value="Negeri" {{ ($sekolahSettings->jenis_sekolah ?? '') === 'Negeri' ? 'selected' : '' }}>Negeri</option>
                            <option value="Swasta" {{ ($sekolahSettings->jenis_sekolah ?? '') === 'Swasta' ? 'selected' : '' }}>Swasta</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-2" style="margin-bottom:16px">
                    <div>
                        <label class="form-label" for="jenjang">Jenjang</label>
                        <select name="jenjang" id="jenjang" class="form-control w-100">
                            <option value="">-- Pilih --</option>
                            @foreach(\App\Support\SchoolLevel::VALID_JENJANG as $j)
                                <option value="{{ $j }}" {{ ($sekolahSettings->jenjang ?? '') === $j ? 'selected' : '' }}>{{ $j }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="akreditasi">Akreditasi</label>
                        <select name="akreditasi" id="akreditasi" class="form-control w-100">
                            <option value="">-- Pilih --</option>
                            @foreach(['A', 'B', 'C', 'D'] as $ak)
                                <option value="{{ $ak }}" {{ ($sekolahSettings->akreditasi ?? '') === $ak ? 'selected' : '' }}>{{ $ak }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid grid-2" style="margin-bottom:16px">
                    <div>
                        <label class="form-label" for="kepala_sekolah">Kepala Sekolah</label>
                        <input type="text" name="kepala_sekolah" id="kepala_sekolah" class="form-control" value="{{ old('kepala_sekolah', $sekolahSettings->kepala_sekolah ?? '') }}">
                    </div>
                    <div>
                        <label class="form-label" for="website">Website</label>
                        <input type="url" name="website" id="website" class="form-control" value="{{ old('website', $sekolahSettings->website ?? '') }}" placeholder="https://">
                    </div>
                </div>

                <div style="margin-bottom:16px">
                    <label class="form-label" for="alamat">Alamat</label>
                    <textarea name="alamat" id="alamat" rows="2" class="form-control">{{ old('alamat', $sekolahSettings->alamat ?? '') }}</textarea>
                </div>

                <div class="grid grid-3" style="margin-bottom:16px">
                    <div>
                        <label class="form-label" for="kecamatan">Kecamatan</label>
                        <input type="text" name="kecamatan" id="kecamatan" class="form-control" value="{{ old('kecamatan', $sekolahSettings->kecamatan ?? '') }}">
                    </div>
                    <div>
                        <label class="form-label" for="kota">Kota/Kabupaten</label>
                        <input type="text" name="kota" id="kota" class="form-control" value="{{ old('kota', $sekolahSettings->kota ?? '') }}">
                    </div>
                    <div>
                        <label class="form-label" for="provinsi">Provinsi</label>
                        <input type="text" name="provinsi" id="provinsi" class="form-control" value="{{ old('provinsi', $sekolahSettings->provinsi ?? '') }}">
                    </div>
                </div>

                <div class="grid grid-3" style="margin-bottom:16px">
                    <div>
                        <label class="form-label" for="kode_pos">Kode Pos</label>
                        <input type="text" name="kode_pos" id="kode_pos" class="form-control" value="{{ old('kode_pos', $sekolahSettings->kode_pos ?? '') }}">
                    </div>
                    <div>
                        <label class="form-label" for="telepon">Telepon</label>
                        <input type="text" name="telepon" id="telepon" class="form-control" value="{{ old('telepon', $sekolahSettings->telepon ?? '') }}">
                    </div>
                    <div>
                        <label class="form-label" for="email">Email</label>
                        <input type="email" name="email" id="email" class="form-control" value="{{ old('email', $sekolahSettings->email ?? '') }}">
                    </div>
                </div>

                @php
                    $aiCfg = is_array($sekolahSettings?->pengaturan) ? $sekolahSettings->pengaturan : [];
                    $hasGeminiKey = !empty($aiCfg['gemini_api_key_encrypted']) || !empty($aiCfg['gemini_api_key']);
                @endphp
                <div style="margin:18px 0;padding:16px;background:var(--surface-subtle);border:1px solid var(--line);border-radius:10px">
                    <div style="font-weight:700;font-size:13px;color:var(--text);margin-bottom:10px">
                        <i class="fas fa-magic" aria-hidden="true" style="color:var(--navy);margin-right:6px"></i>Integrasi AI Pembelajaran Mendalam (Google Gemini)
                    </div>
                    <div class="grid grid-3" style="gap:12px">
                        <div>
                            <label for="fld-admin-sekolah-gemini-api-key" class="form-label">
                                Gemini API Key
                                @if($hasGeminiKey)<span class="tag tag-ok" style="font-size:10px;padding:1px 6px;margin-left:4px">Tersimpan</span>@endif
                            </label>
                            <input id="fld-admin-sekolah-gemini-api-key" type="password" name="gemini_api_key" class="form-control" autocomplete="new-password"
                                   placeholder="{{ $hasGeminiKey ? '•••••••• (kosongkan jika tidak diubah)' : 'AIzaSy...' }}">
                        </div>
                        <div>
                            <label for="fld-admin-sekolah-gemini-model" class="form-label">Model Gemini</label>
                            <input id="fld-admin-sekolah-gemini-model" type="text" name="gemini_model" class="form-control"
                                   value="{{ old('gemini_model', $aiCfg['gemini_model'] ?? 'gemini-2.5-flash') }}">
                        </div>
                        <div>
                            <label for="fld-admin-sekolah-gemini-daily-quota" class="form-label">Kuota Harian AI (req/hari)</label>
                            <input id="fld-admin-sekolah-gemini-daily-quota" type="number" name="gemini_daily_quota" class="form-control" min="1" max="5000"
                                   value="{{ old('gemini_daily_quota', $aiCfg['gemini_daily_quota'] ?? 60) }}">
                        </div>
                    </div>
                    <small class="text-muted" style="display:block;margin-top:8px">Jika dikosongkan, sistem otomatis memakai konfigurasi <code>GEMINI_API_KEY</code> di file <code>.env</code>.</small>
                </div>

                <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;padding-top:14px;border-top:1px solid var(--line)">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Simpan Identitas
                    </button>
                    <button type="button" class="btn btn-outline-secondary" onclick="resetFormFields()">
                        <i class="fas fa-eraser"></i> Bersihkan Input Form
                    </button>
                    @if($sekolahSettings)
                        <button type="button" class="btn btn-outline-danger" style="margin-left:auto" onclick="if(confirm('Yakin ingin mengosongkan identitas sekolah yang tersimpan di database?')) { document.getElementById('resetSekolahForm').submit(); }">
                            <i class="fas fa-trash-alt"></i> Hapus Identitas Tersimpan
                        </button>
                    @endif
                </div>
            </form>
            @if($sekolahSettings)
                <form id="resetSekolahForm" action="{{ route('admin.sekolah.reset') }}" method="POST" style="display:none">
                    @csrf
                </form>
            @endif
        </div>
    </div>

    <div style="margin-top:16px;padding:16px;background:#FBF4E4;border-left:3px solid #B8860B;border-radius:8px;font-size:13px">
        <b><i class="fas fa-info-circle"></i> Ambil Data Sekolah</b>
        <p style="margin:6px 0 0;color:#667085">Masukkan NPSN sekolah lalu klik <b>"Cari"</b> untuk mengambil data dari database lokal (hasil sinkronisasi Dapodik). Jika tidak ditemukan, akan dicoba dari API Dapodik.</p>
    </div>
@endsection

@push('scripts')
<script>
    function escHtml(t) { const d = document.createElement('div'); d.textContent = t ?? ''; return d.innerHTML; }
function escAttr(t) { return escHtml(t).replace(/"/g, '&quot;'); }
    async function lookupNpsn() {
        const npsn = document.getElementById('npsn').value.trim();
        const statusEl = document.getElementById('lookupStatus');
        const btn = document.getElementById('btnLookup');

        if (npsn.length < 3 || !/^\d+$/.test(npsn)) {
            statusEl.style.display = 'block';
            statusEl.style.color = 'var(--bad)';
            statusEl.textContent = 'NPSN harus minimal 3 digit angka.';
            return;
        }

        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Mencari...';
        statusEl.style.display = 'block';
        statusEl.style.color = '#667085';
        statusEl.textContent = 'Mencari di database lokal...';

        try {
            const resp = await fetch('{{ route("admin.sekolah.search") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ npsn: npsn })
            });

            if (!resp.ok) {
                throw new Error('Server merespons HTTP ' + resp.status);
            }

            const contentType = resp.headers.get('content-type') || '';
            if (!contentType.includes('application/json')) {
                const text = await resp.text();
                throw new Error('Respons bukan JSON (kemungkinan CSRF 419 atau halaman error). Status: ' + resp.status);
            }

            const data = await resp.json();

            if (data.success && data.data) {
                fillForm(data.data);
                statusEl.style.color = '#0f766e';
                statusEl.innerHTML = '<i class="fas fa-check-circle"></i> ' + escHtml(data.message) + ' Silakan periksa dan edit jika perlu.';
            } else {
                statusEl.style.color = 'var(--bad)';
                statusEl.innerHTML = '<i class="fas fa-times-circle"></i> ' + escHtml(data.message || 'Tidak ditemukan di database sekolah.') +
                    ' <button type="button" class="btn btn-sm" onclick="lookupFromApi(\'' + escAttr(String(npsn).replace(/[^0-9]/g, '')) + '\')" style="margin-left:8px;padding:2px 8px;font-size:11px;background:#1F3864;color:#fff;border-radius:4px;border:none;cursor:pointer"><i class="fas fa-cloud-download-alt"></i> Tarik dari Kemdikbud?</button>';
            }
        } catch (err) {
            statusEl.style.color = 'var(--bad)';
            statusEl.innerHTML = '<i class="fas fa-exclamation-triangle"></i> <b>Error:</b> ' + escHtml(err.message);
        } finally {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-search"></i> Cari';
        }
    }

    async function lookupFromApi(npsn) {
        const statusEl = document.getElementById('lookupStatus');
        statusEl.style.display = 'block';
        statusEl.style.color = '#667085';
        statusEl.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menghubungi API Referensi Kemdikbud...';

        try {
            const resp = await fetch('{{ url("/api/sekolah/lookup") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ npsn: npsn })
            });

            if (!resp.ok) {
                throw new Error('Server merespons HTTP ' + resp.status);
            }

            const data = await resp.json();

            if (data.success && data.data) {
                const d = data.data;
                fillForm({
                    nama_sekolah: d.nama_sekolah,
                    npsn: d.npsn || npsn,
                    jenis_sekolah: d.status,
                    jenjang: d.jenjang,
                    kepala_sekolah: d.kepala_sekolah,
                    alamat: d.alamat,
                    kecamatan: d.kecamatan,
                    kota: d.kabupaten,
                    provinsi: d.provinsi,
                    kode_pos: d.kodepos || d.kode_pos,
                    akreditasi: d.akreditasi,
                    email: d.email,
                    telepon: d.telepon,
                });
                statusEl.style.color = '#0f766e';
                statusEl.innerHTML = '<i class="fas fa-check-circle"></i> Data berhasil ditarik dari Referensi Kemdikbud. Silakan periksa dan klik "Simpan Identitas".';
            } else {
                statusEl.style.color = 'var(--bad)';
                statusEl.textContent = 'Data sekolah tidak ditemukan di Referensi Kemdikbud.';
            }
        } catch (err) {
            statusEl.style.color = 'var(--bad)';
            statusEl.innerHTML = '<i class="fas fa-exclamation-triangle"></i> <b>Gagal menarik dari API Kemdikbud:</b> ' + escHtml(err.message);
        }
    }

    function resetFormFields() {
        ['nama_sekolah', 'npsn', 'jenis_sekolah', 'jenjang', 'akreditasi', 'kepala_sekolah', 'alamat', 'kecamatan', 'kota', 'provinsi', 'kode_pos', 'telepon', 'email', 'website'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.value = '';
        });
        const statusEl = document.getElementById('lookupStatus');
        if (statusEl) {
            statusEl.style.display = 'none';
            statusEl.textContent = '';
        }
    }

    function fillForm(d) {
        document.getElementById('nama_sekolah').value = d.nama_sekolah || '';
        document.getElementById('npsn').value = d.npsn || '';
        document.getElementById('alamat').value = d.alamat || '';
        document.getElementById('kecamatan').value = d.kecamatan || '';
        document.getElementById('kota').value = d.kota || '';
        document.getElementById('provinsi').value = d.provinsi || '';
        document.getElementById('kode_pos').value = d.kode_pos || '';
        document.getElementById('telepon').value = d.telepon || '';
        document.getElementById('email').value = d.email || '';
        document.getElementById('website').value = d.website || '';
        document.getElementById('kepala_sekolah').value = d.kepala_sekolah || '';

        const jenisSel = document.getElementById('jenis_sekolah');
        if (jenisSel && d.jenis_sekolah) {
            const jenisVal = d.jenis_sekolah.toLowerCase();
            for (let opt of jenisSel.options) {
                opt.selected = (opt.value.toLowerCase() === jenisVal);
            }
        }

        const jenjangSel = document.getElementById('jenjang');
        if (jenjangSel && d.jenjang) {
            const jenjangVal = d.jenjang.toLowerCase();
            for (let opt of jenjangSel.options) {
                opt.selected = (opt.value.toLowerCase() === jenjangVal);
            }
        }

        const akredSel = document.getElementById('akreditasi');
        if (akredSel && d.akreditasi) {
            const akredVal = d.akreditasi;
            for (let opt of akredSel.options) {
                opt.selected = (opt.value === akredVal);
            }
        }
    }
</script>
@endpush

