<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Pendaftaran Sekolah Baru - SIMANTAP_MONSA</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <style>
        :root {
            --navy: #1F3864;
            --navy-light: #2B4A80;
            --gold: #B8860B;
            --bad: #B42318;
            --bg: #F5F7FB;
            --border: #E4E7EC;
            --text-dark: #1D2939;
            --text-muted: #667085;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background: var(--bg);
            color: var(--text-dark);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 32px 16px;
        }
        .register-container {
            width: 100%;
            max-width: 680px;
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 4px 24px rgba(31,56,100,.10);
            padding: 40px 36px;
        }
        .header {
            text-align: center;
            margin-bottom: 28px;
        }
        .brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            font-size: 26px;
            font-weight: 800;
            color: var(--navy);
            text-decoration: none;
            margin-bottom: 6px;
        }
        .brand .dot {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: var(--gold);
        }
        .header p {
            font-size: 13.5px;
            color: var(--text-muted);
        }
        .section-title {
            font-size: 14px;
            font-weight: 700;
            color: var(--navy);
            border-bottom: 1.5px solid var(--border);
            padding-bottom: 8px;
            margin: 24px 0 16px 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }
        @media (max-width: 640px) {
            .form-grid { grid-template-columns: 1fr; }
            .register-container { padding: 28px 20px; }
        }
        .form-group {
            margin-bottom: 14px;
        }
        .form-group.col-span-2 {
            grid-column: span 2;
        }
        @media (max-width: 640px) {
            .form-group.col-span-2 { grid-column: span 1; }
        }
        .form-group label {
            display: block;
            font-size: 12.5px;
            font-weight: 600;
            color: #344054;
            margin-bottom: 6px;
        }
        .form-group label span.req {
            color: var(--bad);
        }
        .form-control {
            width: 100%;
            padding: 10px 14px;
            border: 1.5px solid var(--border);
            border-radius: 8px;
            font-size: 13.5px;
            outline: none;
            transition: .15s;
            font-family: inherit;
        }
        .form-control:focus {
            border-color: var(--navy);
            box-shadow: 0 0 0 3px rgba(31,56,100,.08);
        }
        .input-group {
            display: flex;
            align-items: center;
        }
        .input-group input {
            border-top-right-radius: 0;
            border-bottom-right-radius: 0;
            border-right: none;
        }
        .input-group .input-addon {
            background: #F2F4F7;
            border: 1.5px solid var(--border);
            border-left: none;
            border-top-right-radius: 8px;
            border-bottom-right-radius: 8px;
            padding: 10px 12px;
            font-size: 13px;
            color: var(--text-muted);
            font-weight: 600;
        }
        .hint {
            font-size: 11.5px;
            color: var(--text-muted);
            margin-top: 4px;
        }
        .btn-submit {
            width: 100%;
            padding: 14px;
            background: var(--navy);
            color: #fff;
            border: none;
            border-radius: 10px;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            transition: .15s;
            margin-top: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        .btn-submit:hover {
            background: var(--navy-light);
        }
        .alert-error {
            background: #FEE9E7;
            color: var(--bad);
            border-left: 4px solid var(--bad);
            padding: 12px 16px;
            border-radius: 8px;
            font-size: 13px;
            margin-bottom: 20px;
        }
        .alert-error ul {
            margin: 6px 0 0 16px;
        }
        .footer-note {
            text-align: center;
            margin-top: 20px;
            font-size: 13px;
            color: var(--text-muted);
        }
        .footer-note a {
            color: var(--navy);
            text-decoration: none;
            font-weight: 600;
        }
        .footer-note a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="register-container">
        <div class="header">
            <a href="{{ route('landing') }}" class="brand" style="display:inline-flex;align-items:center;gap:10px;text-decoration:none">
                <img src="{{ asset('images/logo-128.png') }}" alt="Logo" style="width:40px;height:40px;border-radius:10px;object-fit:cover;border:1.5px solid var(--gold)">
                <span>SIMANTAP_MONSA</span>
            </a>
            <p>Pendaftaran Akun Sekolah Baru</p>
        </div>

        <div style="background:#EEF4FF;border:1px solid #B2DDFF;color:#1849A9;padding:12px 16px;border-radius:10px;font-size:13px;line-height:1.55;margin-bottom:20px">
            <b>Khusus Pendaftaran Akun Sekolah:</b> Formulir ini hanya untuk mendaftarkan instansi sekolah oleh Operator / Kepala Sekolah. Pendaftaran mandiri untuk <b>Guru, Siswa, dan Orang Tua</b> ditiadakan — akun warga sekolah dibuat otomatis melalui sinkronisasi Dapodik atau menu Kelola Pengguna setelah akun sekolah aktif.
        </div>

        @if($errors->any())
            <div class="alert-error">
                <b>Mohon periksa kesalahan pengisian berikut:</b>
                <ul>
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('sekolah.register.store') }}" id="formDaftar">
            @csrf

            <!-- Bagian 1: Identitas Sekolah -->
            <div class="section-title">
                🏛️ 1. Identitas Sekolah
            </div>

            <div class="form-grid">
                <div class="form-group col-span-2">
                    <label for="npsn">NPSN (Nomor Pokok Sekolah Nasional) <span class="req">*</span></label>
                    <div style="display:flex;gap:8px">
                        <input type="text" id="npsn" name="npsn" class="form-control"
                               value="{{ old('npsn') }}" required maxlength="8" placeholder="Masukkan 8 digit NPSN (contoh: 40313912)"
                               style="font-size:15px;letter-spacing:1px;font-weight:600">
                        <button type="button" id="btnTarik" onclick="lookupKemendikdasmen()"
                                style="padding:10px 16px;background:var(--navy);color:#fff;border:none;border-radius:8px;font-size:13px;font-weight:600;cursor:pointer;white-space:nowrap;transition:.15s">
                            🔍 Tarik dari Kemendikdasmen
                        </button>
                    </div>
                    <div id="lookupStatus" style="margin-top:8px;font-size:12.5px;display:none;padding:8px 12px;border-radius:6px"></div>
                    <div class="hint">Ketik 8 digit NPSN lalu klik <b>Tarik dari Kemendikdasmen</b> agar data sekolah terisi otomatis.</div>
                </div>

                <div class="form-group col-span-2">
                    <label for="nama_sekolah">Nama Resmi Sekolah <span class="req">*</span></label>
                    <input type="text" id="nama_sekolah" name="nama_sekolah" class="form-control"
                           value="{{ old('nama_sekolah') }}" required placeholder="Contoh: SMP Negeri 2 Makassar"
                           onkeyup="autoSlugSubdomain(this.value)">
                </div>

                <div class="form-group">
                    <label for="kepala_sekolah">Nama Kepala Sekolah <span class="req">*</span></label>
                    <input type="text" id="kepala_sekolah" name="kepala_sekolah" class="form-control"
                           value="{{ old('kepala_sekolah') }}" required placeholder="Contoh: Hj. Rosmiati, S.Pd., M.Pd.">
                    <div class="hint">Nama Kepala Sekolah sesuai data resmi Kemendikdasmen (terisi otomatis bila terdaftar).</div>
                </div>

                <div class="form-group">
                    <label for="jabatan_kepala_sekolah">Jabatan Kepala Sekolah</label>
                    <select id="jabatan_kepala_sekolah" name="jabatan_kepala_sekolah" class="form-control">
                        <option value="Kepala Sekolah" {{ old('jabatan_kepala_sekolah', 'Kepala Sekolah') === 'Kepala Sekolah' ? 'selected' : '' }}>Kepala Sekolah (Definitif)</option>
                        <option value="Plt. Kepala Sekolah" {{ old('jabatan_kepala_sekolah') === 'Plt. Kepala Sekolah' ? 'selected' : '' }}>Plt. Kepala Sekolah</option>
                        <option value="Pjs. Kepala Sekolah" {{ old('jabatan_kepala_sekolah') === 'Pjs. Kepala Sekolah' ? 'selected' : '' }}>Pjs. Kepala Sekolah</option>
                    </select>
                    <div class="hint">Status jabatan pimpinan satuan pendidikan.</div>
                </div>

                <div class="form-group">
                    <label for="jenjang">Jenjang Pendidikan <span class="req">*</span></label>
                    <select id="jenjang" name="jenjang" class="form-control" required>
                        <option value="">-- Pilih Jenjang --</option>
                        <option value="SD" {{ old('jenjang') === 'SD' ? 'selected' : '' }}>SD (Sekolah Dasar)</option>
                        <option value="MI" {{ old('jenjang') === 'MI' ? 'selected' : '' }}>MI (Madrasah Ibtidaiyah)</option>
                        <option value="SMP" {{ old('jenjang') === 'SMP' ? 'selected' : '' }}>SMP (Sekolah Menengah Pertama)</option>
                        <option value="MTs" {{ old('jenjang') === 'MTs' ? 'selected' : '' }}>MTs (Madrasah Tsanawiyah)</option>
                        <option value="SMA" {{ old('jenjang') === 'SMA' ? 'selected' : '' }}>SMA (Sekolah Menengah Atas)</option>
                        <option value="MA" {{ old('jenjang') === 'MA' ? 'selected' : '' }}>MA (Madrasah Aliyah)</option>
                        <option value="SMK" {{ old('jenjang') === 'SMK' ? 'selected' : '' }}>SMK (Sekolah Menengah Kejuruan)</option>
                        <option value="SLB" {{ old('jenjang') === 'SLB' ? 'selected' : '' }}>SLB (Sekolah Luar Biasa)</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="kota">Kota / Kabupaten</label>
                    <input type="text" id="kota" name="kota" class="form-control"
                           value="{{ old('kota') }}" placeholder="Contoh: Kota Makassar">
                </div>

                <div class="form-group col-span-2">
                    <label for="alamat">Alamat Sekolah</label>
                    <input type="text" id="alamat" name="alamat" class="form-control"
                           value="{{ old('alamat') }}" placeholder="Contoh: Jl. Ahmad Yani No. 5">
                </div>

                <div class="form-group col-span-2">
                    <label for="subdomain">Subdomain / Kode Akses Sekolah <span class="req">*</span></label>
                    <div class="input-group">
                        <input type="text" id="subdomain" name="subdomain" class="form-control"
                               value="{{ old('subdomain') }}" required placeholder="smpn2mks" pattern="[a-z0-9\-]+"
                               style="text-transform:lowercase">
                        <span class="input-addon">.simantap.id</span>
                    </div>
                    <div class="hint">Alamat akses login sekolah Anda. Hanya huruf kecil, angka, dan tanda hubung (-).</div>
                </div>
            </div>

            <!-- Bagian 2: Akun Operator Sekolah (Administrator Sistem) -->
            <div class="section-title">
                👤 2. Akun Operator Sekolah (Administrator Sistem)
            </div>

            <div class="form-grid">
                <div class="form-group">
                    <label for="nama_lengkap">Nama Lengkap Operator Sekolah (OPS) <span class="req">*</span></label>
                    <input type="text" id="nama_lengkap" name="nama_lengkap" class="form-control"
                           value="{{ old('nama_lengkap') }}" required placeholder="Contoh: Muhammad Akbar, S.Kom">
                    <div class="hint">Operator sekolah bertindak sebagai Administrator utama yang mengelola sistem & Dapodik.</div>
                </div>

                <div class="form-group">
                    <label for="jabatan_operator">Jabatan Operator / Admin</label>
                    <input type="text" id="jabatan_operator" name="jabatan_operator" class="form-control"
                           value="{{ old('jabatan_operator', 'Operator Sekolah (OPS)') }}" placeholder="Contoh: Operator Sekolah (OPS)">
                    <div class="hint">Jabatan penanggung jawab operator Dapodik / sistem sekolah.</div>
                </div>

                <div class="form-group">
                    <label for="nama_pengguna">Nama Pengguna Operator (Username Login) <span class="req">*</span></label>
                    <input type="text" id="nama_pengguna" name="nama_pengguna" class="form-control"
                           value="{{ old('nama_pengguna') }}" required placeholder="Contoh: operator_smpn2">
                </div>

                <div class="form-group">
                    <label for="email">Email Resmi Operator / Sekolah <span class="req">*</span></label>
                    <input type="email" id="email" name="email" class="form-control"
                           value="{{ old('email') }}" required placeholder="operator@sekolah.sch.id">
                </div>

                <div class="form-group col-span-2">
                    <label for="telepon">Nomor WhatsApp / HP</label>
                    <input type="text" id="telepon" name="telepon" class="form-control"
                           value="{{ old('telepon') }}" placeholder="08xxxxxxxxxx">
                </div>

                <div class="form-group">
                    <label for="kata_sandi">Kata Sandi <span class="req">*</span></label>
                    <input type="password" id="kata_sandi" name="kata_sandi" class="form-control"
                           required minlength="8" placeholder="Minimal 8 karakter">
                </div>

                <div class="form-group">
                    <label for="kata_sandi_confirmation">Konfirmasi Kata Sandi <span class="req">*</span></label>
                    <input type="password" id="kata_sandi_confirmation" name="kata_sandi_confirmation" class="form-control"
                           required minlength="8" placeholder="Ulangi kata sandi">
                </div>
            </div>

            <button type="submit" class="btn-submit">
                ✓ Daftarkan Sekolah Sekarang
            </button>
        </form>

        <div class="footer-note">
            Sudah memiliki akun sekolah? <a href="{{ route('login') }}">Masuk ke Sistem</a>
        </div>
    </div>

    <script>
        function escHtml(t) { const d = document.createElement('div'); d.textContent = t ?? ''; return d.innerHTML; }
        async function lookupKemendikdasmen() {
            const npsnInput = document.getElementById('npsn');
            const npsn = npsnInput.value.trim();
            const btn = document.getElementById('btnTarik');
            const statusEl = document.getElementById('lookupStatus');

            if (npsn.length !== 8 || !/^\d+$/.test(npsn)) {
                statusEl.style.display = 'block';
                statusEl.style.background = '#FEE9E7';
                statusEl.style.color = 'var(--bad)';
                statusEl.style.border = '1px solid #FDA29B';
                statusEl.innerHTML = '⚠️ Masukkan 8 digit angka NPSN yang valid terlebih dahulu.';
                npsnInput.focus();
                return;
            }

            btn.disabled = true;
            btn.innerHTML = '⏳ Menghubungi Kemendikdasmen...';
            statusEl.style.display = 'block';
            statusEl.style.background = '#EEF4FF';
            statusEl.style.color = '#175CD3';
            statusEl.style.border = '1px solid #B2DDFF';
            statusEl.innerHTML = 'Sedang mencari data sekolah di pangkalan data Kemendikdasmen RI...';

            try {
                const resp = await fetch('{{ url("/api/sekolah/lookup") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ npsn: npsn })
                });

                const res = await resp.json();

                if (resp.ok && res.success && res.data) {
                    const data = res.data;
                    
                    if (data.nama_sekolah) {
                        document.getElementById('nama_sekolah').value = data.nama_sekolah;
                        autoSlugSubdomain(data.nama_sekolah);
                    }
                    if (data.kepala_sekolah) {
                        document.getElementById('kepala_sekolah').value = data.kepala_sekolah;
                    }
                    if (data.jabatan_kepala_sekolah) {
                        const jabKepsekEl = document.getElementById('jabatan_kepala_sekolah');
                        if (jabKepsekEl) {
                            for (let opt of jabKepsekEl.options) {
                                if (opt.value.toLowerCase() === data.jabatan_kepala_sekolah.toLowerCase()) {
                                    jabKepsekEl.value = opt.value;
                                    break;
                                }
                            }
                        }
                    }
                    if (data.jabatan_operator) {
                        const jabOpsEl = document.getElementById('jabatan_operator');
                        if (jabOpsEl) {
                            jabOpsEl.value = data.jabatan_operator;
                        }
                    }
                    if (data.operator) {
                        const namaLengkapEl = document.getElementById('nama_lengkap');
                        namaLengkapEl.value = data.operator;

                        // Otomatis sarankan username operator jika belum diubah manual
                        const usernameEl = document.getElementById('nama_pengguna');
                        if (!usernameEl.value || usernameEl.dataset.auto) {
                            let slugUser = data.operator.toLowerCase()
                                .replace(/[^a-z0-9]/g, '')
                                .substring(0, 20);
                            if (slugUser.length < 3) {
                                slugUser = 'operator_' + (data.npsn || 'sekolah');
                            }
                            usernameEl.value = slugUser;
                            usernameEl.dataset.auto = 'true';
                        }
                    } else {
                        const usernameEl = document.getElementById('nama_pengguna');
                        if (!usernameEl.value || usernameEl.dataset.auto) {
                            usernameEl.value = 'ops_' + (data.npsn || npsn);
                            usernameEl.dataset.auto = 'true';
                        }
                    }
                    if (data.email) {
                        const emailEl = document.getElementById('email');
                        if (!emailEl.value) {
                            emailEl.value = data.email;
                        }
                    }
                    if (data.telepon) {
                        const telpEl = document.getElementById('telepon');
                        if (!telpEl.value) {
                            telpEl.value = data.telepon;
                        }
                    }
                    if (data.jenjang) {
                        const jenjangSelect = document.getElementById('jenjang');
                        for (let opt of jenjangSelect.options) {
                            if (opt.value.toUpperCase() === data.jenjang.toUpperCase()) {
                                jenjangSelect.value = opt.value;
                                break;
                            }
                        }
                    }
                    if (data.kabupaten) {
                        document.getElementById('kota').value = data.kabupaten;
                    }
                    if (data.alamat) {
                        let fullAlamat = data.alamat;
                        if (data.kelurahan && !fullAlamat.toLowerCase().includes(data.kelurahan.toLowerCase())) {
                            fullAlamat += ', Kel. ' + data.kelurahan;
                        }
                        if (data.kecamatan && !fullAlamat.toLowerCase().includes(data.kecamatan.toLowerCase())) {
                            fullAlamat += ', ' + (/^kec\./i.test(data.kecamatan) ? '' : 'Kec. ') + data.kecamatan;
                        }
                        if (data.kodepos) {
                            fullAlamat += ' ' + data.kodepos;
                        }
                        document.getElementById('alamat').value = fullAlamat;
                    }

                    statusEl.style.background = '#ECFDF3';
                    statusEl.style.color = '#027A48';
                    statusEl.style.border = '1px solid #A6F4C5';

                    let rincian = [];
                    if (data.nama_sekolah) rincian.push('<b>Sekolah:</b> ' + escHtml(data.nama_sekolah));
                    if (data.kepala_sekolah) {
                        const jab = data.jabatan_kepala_sekolah ? ' (' + escHtml(data.jabatan_kepala_sekolah) + ')' : '';
                        rincian.push('<b>Kepala Sekolah:</b> ' + escHtml(data.kepala_sekolah) + jab);
                    }
                    if (data.operator) {
                        const jabOp = data.jabatan_operator ? ' (' + escHtml(data.jabatan_operator) + ')' : '';
                        rincian.push('<b>OPS:</b> ' + escHtml(data.operator) + jabOp);
                    } else if (data.jabatan_operator) {
                        rincian.push('<b>Jabatan Admin:</b> ' + escHtml(data.jabatan_operator));
                    }

                    statusEl.innerHTML = '✓ <b>Data Resmi Kemendikdasmen RI Berhasil Ditarik:</b><br>' +
                                         rincian.join(' &nbsp;•&nbsp; ') +
                                         '<br><span style="font-size:11.5px;color:#05603A">Identitas sekolah, kepala sekolah, dan operator otomatis terisi pada formulir.</span>';
                } else {
                    statusEl.style.background = '#FFFAEB';
                    statusEl.style.color = '#B54708';
                    statusEl.style.border = '1px solid #FEDF89';
                    statusEl.innerHTML = 'ℹ️ NPSN tidak ditemukan secara otomatis di database online. Anda tetap dapat melanjutkan dengan mengisi formulir secara manual di bawah ini.';
                }
            } catch (err) {
                statusEl.style.background = '#FFFAEB';
                statusEl.style.color = '#B54708';
                statusEl.style.border = '1px solid #FEDF89';
                statusEl.innerHTML = 'ℹ️ Koneksi ke server referensi sedang sibuk. Anda tetap dapat mengisi identitas sekolah secara manual.';
            } finally {
                btn.disabled = false;
                btn.innerHTML = '🔍 Tarik dari Kemendikdasmen';
            }
        }

        // Jalankan pencarian otomatis saat pengguna selesai mengetik 8 digit
        document.getElementById('npsn').addEventListener('input', function() {
            if (this.value.trim().length === 8 && /^\d+$/.test(this.value.trim())) {
                lookupKemendikdasmen();
            }
        });

        function autoSlugSubdomain(nama) {
            const subdomainInput = document.getElementById('subdomain');
            if (!subdomainInput.dataset.manual) {
                let slug = nama.toLowerCase()
                    .replace(/[^a-z0-9\s-]/g, '')
                    .replace(/\s+/g, '-')
                    .replace(/-+/g, '-')
                    .substring(0, 20)
                    .replace(/^-+|-+$/g, '');
                subdomainInput.value = slug;
            }
        }

        document.getElementById('subdomain').addEventListener('input', function() {
            this.dataset.manual = 'true';
        });

        document.getElementById('nama_pengguna').addEventListener('input', function() {
            delete this.dataset.auto;
        });
    </script>
</body>
</html>
