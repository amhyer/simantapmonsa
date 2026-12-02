# SIMANTAP — Multi-Agent Design Review & Decision Log

Dokumen ini mencatat hasil **Multi-Agent Brainstorming (Structured Design Review)** sebagai rujukan bersama tim dan agen pengembangan.

**Status Rilis (Arbiter):** **LULUS BERSYARAT** untuk pilot terbatas (1–3 sekolah single-school), **BELUM** untuk rilis publik luas hingga seluruh blocker operasional Minggu 1 selesai.

---

## 1. Decision Log Inti (Arsitektur)

| ID | Keputusan | Alternatif Ditolak | Alasan | Status |
|---|---|---|---|---|
| **D-01** | Login memakai `nama_pengguna`, bukan email | Email login | Siswa/ortu tidak selalu punya email; selaras NIS/NRK Dapodik | Aktif |
| **D-02** | Pendaftaran publik `/register` ditutup, akun dibuat admin | Self-register | Cegah akun liar di sistem nilai/e-Rapor | Aktif |
| **D-03** | Audit nilai memakai hash chain (`nilai_erapor_audit_logs`) | Tabel log biasa / trigger DB | Deteksi manipulasi langsung DB; tetap wajib backup offsite | Aktif |
| **D-04** | Integrasi Dapodik via `dapodik-bridge/` Python EXE lokal (port 5774) | API Dapodik cloud | Dapodik desktop hanya terjangkau via LAN sekolah; wajib HTTPS + SHA256 | Aktif |
| **D-05** | Modul CBT opsional di balik kill-switch (`SIMANTAP_CBT_ENABLED=false`) | CBT selalu aktif | Tahan hingga Redis async buffer + load test k6 lulus | Aktif |
| **D-06** | Tanpa CDN eksternal (aset dibundel lokal via Vite) | CDN + SRI | Andal di internet sekolah & mempermudah CSP | Aktif |
| **D-07** | Multi-tenant via `tenant_id` + `EnsureSchoolContext` | Satu DB per sekolah | Mendukung mode single-school & SaaS dalam satu codebase | Aktif |
| **D-08** | Foto siswa dipindah dari disk `public` ke `local` (privat) | Tetap di `public/storage` | Perlindungan privasi anak (UU PDP); wajib cutover prod | Cutover Prod |
| **D-09** | Migrasi `setting()` ke tabel `tenant_settings` (DB-first + fallback JSON) | Tetap file JSON per-tenant | Wajib sebelum mengaktifkan `SIMANTAP_MULTI_TENANT=true` | **Selesai** (Topik A) |
| **D-10** | Cetak kartu massal via `POST` + `GenerateKartuMassalPdfJob` + progres/batal | `GET` sinkron `set_time_limit(180)` | Hilangkan efek samping di `GET`; `printed_at` hanya ditulis setelah PDF jadi | **Selesai** (Topik D) |

---

## 2. Daftar Temuan & Putusan Arbiter

| Kode | Temuan | Severity | Putusan Arbiter | Status |
|---|---|---|---|---|
| **S-1** | Kredensial Dapodik/bridge pernah masuk riwayat Git | Kritikal | Wajib rotasi manual + `akun:audit-password-bawaan` + `gitleaks` sebelum publik | Operasional |
| **S-2** | Single-school mode rapuh jika ada sisa `tenants > 0` atau `tenant_id NOT NULL` | Kritikal | Wajib verifikasi DB pre-launch & guard `/superadmin/tenants` | Operasional / Kode |
| **S-3** | Foto siswa publik sebelum cutover selesai | Kritikal | Wajib jalankan `siswa:migrasi-foto-private` + blokir Nginx `/storage/foto-siswa/` | Operasional |
| **S-4** | CBT belum teruji beban (Redis + k6) | Tinggi | Tetap `SIMANTAP_CBT_ENABLED=false` hingga k6 lolos | Ditunda (Fase 2) |
| **S-5** | CSP masih longgar (inline script/handler/style) | Tinggi | Bertahap: Report-Only → Nonce → Enforce (0 pelanggaran 7 hari) | Terjadwal (Topik C) |
| **S-6** | `GET` cetak kartu massal berefek samping & timeout 180s | Tinggi | Pindah ke `POST` + Queue PDF + `printed_at` pasca-PDF selesai | **Selesai** |
| **S-7** | `Hash::make()` di dalam `DB::transaction` pada reset massal | Sedang | Pindah ke luar transaksi | **Selesai** |

---

## 3. Urutan Eksekusi Gabungan (Topik A–D)

1. **[SELESAI] Topik D — Cetak Kartu Massal (`POST` + Queue + PDF DomPDF + Progres + Batal)**
2. **[SELESAI] Topik A — `setting()` Per-Tenant ke DB (`tenant_settings` + `settings:migrasi-ke-db` + dual-read fallback JSON)** *(jalur aman untuk `SIMANTAP_MULTI_TENANT=true`)*
3. **Topik B (Tahap 1) — Ekstraksi `CbtQuestionService`** *(koordinasi dengan area Kiro)*
4. **[SELESAI] Topik C (Tahap 1) — CSP Report-Only (`/csp-report`, `SIMANTAP_CSP_REPORT_ONLY=true`) terverifikasi + `javascript:` di `errors/layout.blade.php` dihapus + uji TTL nyata `svgQr`**
5. **Topik B (Tahap 2) — Impor Soal Massal Excel via Queue + Pratinjau** *(koordinasi Kiro; CBT tetap `false` sampai Redis + k6)*
6. **Topik C (Tahap 2) — CSP Nonce → Enforce** *(setelah 7 hari 0 pelanggaran di Report-Only)*

---

## 4. Guardrails Teknis Wajib (Constraint Guardian)

- **PHP 8.4** wajib (`C:\Users\USER\.config\herd\bin\php84\php.exe` di Windows lokal).
- **PostgreSQL 16 (prod) / SQLite (test)**: hindari SQL PG-only (`ilike`, `to_char`) pada jalur yang kena test.
- **Dilarang cache Eloquent Model**: simpan hanya array/skalar di `Cache`.
- **Tabel Blade**: wajib bungkus dengan `.table-wrapper`.
- **Tanpa CDN eksternal** dan **tanpa efek samping mutasi di route `GET`**.
