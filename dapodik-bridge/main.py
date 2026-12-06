"""
SIMANTAP Dapodik Bridge v4.0
Desktop app: hubungkan Dapodik lokal (localhost:5774) ke server SIMANTAP (internet/hosting).
"""

import json
import os
import sys
import threading
import time
from datetime import datetime
from pathlib import Path

import requests
import PySimpleGUI as sg

APP_NAME = "SIMANTAP_MONSA Dapodik Bridge"
APP_VERSION = "4.0.0"
CONFIG_FILE = "config.json"

DEFAULT_CONFIG = {
    "server_url": "http://localhost:8000",
    "api_key": "",
    "dapodik_host": "localhost",
    "dapodik_port": 5774,
    "dapodik_protocol": "http",
    "dapodik_token": "",
    "npsn": "",
    "school_name": "Konektor Sinkronisasi Dapodik & e-Rapor Multi-Sekolah",
    "semester_id": "20261",
    "tahun_ajaran": "2026/2027",
    "nama_semester": "ganjil",
    "last_sync": None,
}


# Rahasia boleh datang dari environment variable sehingga tidak perlu
# disimpan di config.json (berkas itu ikut ter-commit ke repositori).
ENV_OVERRIDES = {
    "SIMANTAP_SERVER_URL": "server_url",
    "SIMANTAP_API_KEY": "api_key",
    "SIMANTAP_SEMESTER_ID": "semester_id",
    "SIMANTAP_TAHUN_AJARAN": "tahun_ajaran",
    "SIMANTAP_NPSN": "npsn",
    "DAPODIK_HOST": "dapodik_host",
    "DAPODIK_PORT": "dapodik_port",
    "DAPODIK_PROTOCOL": "dapodik_protocol",
    "DAPODIK_TOKEN": "dapodik_token",
}


def get_user_config_path() -> Path:
    """Simpan konfigurasi di folder profil pengguna (%APPDATA%/SIMANTAP_Bridge) agar bebas PermissionError di Windows."""
    appdata = os.environ.get("APPDATA")
    base = Path(appdata) if appdata else (Path.home() / ".config")
    return base / "SIMANTAP_Bridge" / CONFIG_FILE


def load_config():
    cfg = DEFAULT_CONFIG.copy()
    user_path = get_user_config_path()
    legacy_path = Path(CONFIG_FILE)

    for candidate in (legacy_path, user_path):
        if candidate.exists():
            try:
                with open(candidate, "r", encoding="utf-8") as f:
                    saved = json.load(f)
                    if isinstance(saved, dict):
                        cfg.update(saved)
            except Exception:
                pass

    for env_name, key in ENV_OVERRIDES.items():
        value = os.environ.get(env_name)
        if value:
            cfg[key] = int(value) if key == "dapodik_port" else value

    return cfg


def save_config(cfg):
    target = get_user_config_path()
    try:
        target.parent.mkdir(parents=True, exist_ok=True)
        with open(target, "w", encoding="utf-8") as f:
            json.dump(cfg, f, indent=2, ensure_ascii=False)
        try:
            os.chmod(target, 0o600)
        except Exception:
            pass
    except OSError:
        # Fallback ke direktori kerja lokal bila %APPDATA% tidak dapat ditulis
        try:
            with open(CONFIG_FILE, "w", encoding="utf-8") as f:
                json.dump(cfg, f, indent=2, ensure_ascii=False)
        except OSError:
            pass


# ─── DAPODIK WEB SERVICE ────────────────────────────────────────

def dapodik_base(protocol, host, port):
    url = f"{protocol}://{host}"
    if (protocol == "https" and port != 443) or (protocol == "http" and port != 80):
        url += f":{port}"
    return url + "/WebService"


def dapodik_request(protocol, host, port, token, npsn, endpoint, params=None):
    """Request ke Dapodik WebService. Return (success, data_or_error)."""
    base = dapodik_base(protocol, host, port)
    url = f"{base}/{endpoint}"
    all_params = {"npsn": npsn}
    if params:
        all_params.update(params)

    for attempt in range(1, 4):
        try:
            resp = requests.get(
                url,
                headers={
                    "Authorization": f"Bearer {token}",
                    "Accept": "application/json",
                },
                params=all_params,
                timeout=30,
            )
            if resp.status_code == 200:
                try:
                    data = resp.json()
                    return True, data
                except Exception:
                    if attempt < 3:
                        time.sleep(0.5 * attempt)
                        continue
                    return False, f"Response bukan JSON dari {endpoint}"
            elif resp.status_code >= 500:
                if attempt < 3:
                    time.sleep(0.5 * attempt)
                    continue
                return False, f"Server error HTTP {resp.status_code}"
            else:
                body = resp.text[:200]
                return False, f"HTTP {resp.status_code}: {body}"
        except requests.exceptions.ConnectionError:
            if attempt < 3:
                time.sleep(1)
                continue
            return False, f"Gagal koneksi ke {url}"
        except requests.exceptions.Timeout:
            if attempt < 3:
                continue
            return False, f"Timeout koneksi ke {endpoint}"
        except Exception as e:
            return False, str(e)

    return False, "Semua attempt gagal"


def dapodik_fetch_all(protocol, host, port, token, npsn):
    """Ambil semua data yang tersedia dari Dapodik (sekolah, ptk, rombel, peserta didik, mapel, pembelajaran)."""
    results = {}
    endpoints = [
        "getSekolah",
        "getGtk",
        "getRombonganBelajar",
        "getPesertaDidik",
        "getMataPelajaran",
        "getPembelajaran",
    ]

    for endpoint in endpoints:
        ok, data = dapodik_request(protocol, host, port, token, npsn, endpoint)
        if ok:
            rows = data.get("rows", data.get("data", []))
            if isinstance(rows, dict):
                rows = [rows]
            results[endpoint] = rows
        else:
            # Jika getPembelajaran gagal/tidak didukung, coba fallback ke getJadwal
            if endpoint == "getPembelajaran":
                ok2, data2 = dapodik_request(protocol, host, port, token, npsn, "getJadwal")
                if ok2:
                    rows2 = data2.get("rows", data2.get("data", []))
                    if isinstance(rows2, dict):
                        rows2 = [rows2]
                    results["getPembelajaran"] = rows2
                    continue
            results[endpoint] = {"error": data}

    return results


# ─── SIMANTAP SERVER ─────────────────────────────────────────────

def is_local_url(url: str) -> bool:
    """Cek apakah hostname URL benar-benar loopback lokal (localhost / 127.0.0.1 / ::1)."""
    from urllib.parse import urlparse

    parsed = urlparse((url or "").strip())
    host = (parsed.hostname or "").lower()
    return host in ("localhost", "127.0.0.1", "::1")


def validate_server_security(url: str) -> tuple:
    """Wajibkan protokol HTTPS jika server berada di internet/cloud hosting."""
    cleaned = (url or "").strip().rstrip("/")
    if not cleaned:
        return False, "URL server SIMANTAP tidak boleh kosong."
    if not is_local_url(cleaned) and not cleaned.startswith("https://"):
        return False, "Demi keamanan data pribadi siswa (UU PDP) dan API key, koneksi ke server internet wajib menggunakan protokol aman HTTPS (https://...)."
    return True, ""


def simantap_test(url):
    ok, err = validate_server_security(url)
    if not ok:
        return False, err

    try:
        resp = requests.post(f"{url.rstrip('/')}/api/dapodik/ping", timeout=10)
        if resp.status_code == 200:
            return True, resp.json().get("message", "OK")
        return False, f"HTTP {resp.status_code}"
    except requests.exceptions.ConnectionError:
        return False, "Tidak dapat terhubung ke server SIMANTAP"
    except Exception as e:
        return False, str(e)


def simantap_sync_module(url, api_key, modul, data, semester_id, tahun_ajaran, nama_semester, batch_size=250):
    ok, err = validate_server_security(url)
    if not ok:
        return {"success": False, "message": err}

    items = data if isinstance(data, list) else []
    batches = [items[i : i + batch_size] for i in range(0, len(items), batch_size)] if items else [[]]

    agg = {"berhasil": 0, "diperbarui": 0, "dilewati": 0, "gagal": 0}
    last_message = "Sinkronisasi selesai."

    for batch in batches:
        batch_ok = False
        last_err = "Tidak dapat terhubung ke server SIMANTAP"

        for attempt in range(1, 4):
            try:
                resp = requests.post(
                    f"{url.rstrip('/')}/api/dapodik/sync/{modul}",
                    headers={"X-API-Key": api_key, "Content-Type": "application/json", "Accept": "application/json"},
                    json={
                        "semester_id": semester_id,
                        "tahun_ajaran": tahun_ajaran,
                        "nama_semester": nama_semester,
                        "data": batch,
                    },
                    timeout=180,
                )
                if resp.status_code >= 500 and attempt < 3:
                    time.sleep(1.0 * attempt)
                    continue

                try:
                    payload = resp.json()
                except ValueError:
                    if attempt < 3:
                        time.sleep(1.0 * attempt)
                        continue
                    return {
                        "success": False,
                        "message": f"Server SIMANTAP mengembalikan respons non-JSON (HTTP {resp.status_code}).",
                    }

                if not isinstance(payload, dict) or not payload.get("success", False):
                    return payload if isinstance(payload, dict) else {"success": False, "message": f"HTTP {resp.status_code}"}

                res_data = payload.get("data") if isinstance(payload.get("data"), dict) else payload
                for key in ("berhasil", "diperbarui", "dilewati", "gagal"):
                    agg[key] += int(res_data.get(key, 0) or 0)
                if payload.get("message"):
                    last_message = payload["message"]
                batch_ok = True
                break
            except (requests.exceptions.ConnectionError, requests.exceptions.Timeout) as e:
                last_err = "Tidak dapat terhubung ke server SIMANTAP" if isinstance(e, requests.exceptions.ConnectionError) else f"Timeout saat mengirim batch {modul}"
                if attempt < 3:
                    time.sleep(1.0 * attempt)
                    continue
            except Exception as e:
                return {"success": False, "message": str(e)}

        if not batch_ok:
            return {"success": False, "message": last_err}

    return {
        "success": True,
        "message": last_message,
        "data": agg,
        **agg,
    }


def dapodik_post(protocol, host, port, token, npsn, endpoint, payload):
    """Kirim data ke Dapodik WebService (POST). Return (success, result)."""
    base = dapodik_base(protocol, host, port)
    url = f"{base}/{endpoint}"
    params = {"npsn": npsn}
    headers = {
        "Authorization": f"Bearer {token}",
        "Content-Type": "application/json",
        "Accept": "application/json",
    }
    for attempt in range(1, 4):
        try:
            resp = requests.post(url, headers=headers, params=params, json=payload, timeout=60)
            if resp.status_code == 200:
                try:
                    return True, resp.json()
                except Exception:
                    return True, resp.text
            elif resp.status_code >= 500:
                if attempt < 3:
                    time.sleep(1)
                    continue
                return False, f"Server error HTTP {resp.status_code}"
            else:
                return False, f"HTTP {resp.status_code}: {resp.text[:200]}"
        except requests.exceptions.ConnectionError:
            if attempt < 3:
                time.sleep(1)
                continue
            return False, f"Gagal koneksi ke {url}"
        except Exception as e:
            return False, str(e)

    return False, "Koneksi gagal"


def simantap_fetch_export(url, api_key, modul, semester_id):
    """Ambil data dari server SIMANTAP untuk dikirim ke Dapodik."""
    ok, err = validate_server_security(url)
    if not ok:
        return {"success": False, "message": err}

    try:
        resp = requests.get(
            f"{url.rstrip('/')}/api/dapodik/sync/export/{modul}",
            headers={"X-API-Key": api_key, "Accept": "application/json"},
            params={"semester_id": semester_id},
            timeout=120,
        )
        if resp.status_code == 200:
            return resp.json()
        return {"success": False, "message": f"HTTP {resp.status_code}: {resp.text[:200]}"}
    except Exception as e:
        return {"success": False, "message": str(e)}


# ─── GUI ─────────────────────────────────────────────────────────

def create_gui():
    cfg = load_config()

    sg.theme("DarkBlue13")
    sg.set_options(font=("Segoe UI", 10))

    tab_dapodik = [
        [sg.Text("Host Dapodik:", size=(14, 1)),
         sg.Input(cfg["dapodik_host"], key="-DHOST-", size=(20, 1)),
         sg.Text("Port:"),
         sg.Input(str(cfg["dapodik_port"]), key="-DPORT-", size=(6, 1)),
         sg.Combo(["http", "https"], default_value=cfg["dapodik_protocol"], key="-DPROTO-", size=(6, 1))],
        [sg.Text("Token Dapodik:", size=(14, 1)),
         sg.Input(cfg["dapodik_token"], key="-DTOKEN-", size=(40, 1), password_char="*")],
        [sg.Text("NPSN:", size=(14, 1)),
         sg.Input(cfg["npsn"], key="-NPSN-", size=(12, 1))],
    ]

    tab_server = [
        [sg.Text("URL Server:", size=(14, 1)),
         sg.Input(cfg["server_url"], key="-SERVER-", size=(40, 1))],
        [sg.Text("API Key:", size=(14, 1)),
         sg.Input(cfg["api_key"], key="-APIKEY-", size=(40, 1), password_char="*")],
    ]

    tab_semester = [
        [sg.Text("Semester ID:", size=(14, 1)),
         sg.Input(cfg["semester_id"], key="-SEMID-", size=(8, 1)),
         sg.Text("Tahun Ajaran:"),
         sg.Input(cfg["tahun_ajaran"], key="-TA-", size=(12, 1)),
         sg.Text("Semester:"),
         sg.Combo(["ganjil", "genap"], default_value=cfg["nama_semester"], key="-NSEM-", size=(10, 1))],
    ]

    base_dir = getattr(sys, '_MEIPASS', Path(__file__).resolve().parent)
    icon_file = os.path.join(base_dir, "icon.ico")
    logo_file = os.path.join(base_dir, "logo_gui.png")

    subtitle_text = cfg.get("school_name") or "Konektor Sinkronisasi Dapodik & e-Rapor Multi-Sekolah"
    header_row = []
    if os.path.exists(logo_file):
        header_row.append(sg.Image(logo_file))
    header_row.extend([
        sg.Column([
            [sg.Text(APP_NAME, font=("Segoe UI", 15, "bold"), text_color="white")],
            [sg.Text(subtitle_text, key="-SCHOOL_SUBTITLE-", font=("Segoe UI", 8), text_color="#D4A017")],
        ]),
        sg.Text(f"v{APP_VERSION}", font=("Segoe UI", 9), text_color="gray", justification="right", expand_x=True)
    ])

    layout = [
        header_row,
        [sg.HorizontalSeparator()],
        [sg.TabGroup([
            [sg.Tab("Dapodik Lokal", tab_dapodik)],
            [sg.Tab("Server SIMANTAP", tab_server)],
            [sg.Tab("Semester", tab_semester)],
        ], key="-TABS-")],
        [sg.HorizontalSeparator()],
        [
            sg.Button("Test Dapodik", size=(13, 1), button_color=("white", "#1F3864")),
            sg.Button("Test SIMANTAP", size=(13, 1), button_color=("white", "#1F3864")),
            sg.Button("Tarik & Sinkron", size=(15, 1), button_color=("white", "#059669"), tooltip="Tarik data Dapodik ke SIMANTAP"),
            sg.Button("Kirim ke Dapodik", size=(16, 1), button_color=("white", "#2563EB"), tooltip="Kirim Nilai Rapor & Kehadiran dari SIMANTAP ke Dapodik"),
        ],
        [
            sg.Button("Simpan Config", size=(12, 1)),
            sg.Button("Keluar", size=(8, 1)),
        ],
        [sg.HorizontalSeparator()],
        [sg.Text("Log Aktivitas:", font=("Segoe UI", 10, "bold"))],
        [sg.Multiline(size=(70, 20), key="-LOG-", autoscroll=True, disabled=True, font=("Consolas", 9))],
        [sg.ProgressBar(100, orientation="h", size=(50, 20), key="-PROGRESS-", bar_color=("#1F3864", "#E4E7EC"))],
        [sg.StatusBar("Siap", key="-STATUS-", size=(70, 1))],
    ]

    window = sg.Window(
        APP_NAME,
        layout,
        finalize=True,
        resizable=True,
        icon=icon_file if os.path.exists(icon_file) else None
    )

    def log(msg):
        ts = datetime.now().strftime("%H:%M:%S")
        window["-LOG-"].print(f"[{ts}] {msg}")
        window["-STATUS-"].update(msg)
        window.refresh()

    current_school_name = cfg.get("school_name") or "Konektor Sinkronisasi Dapodik & e-Rapor Multi-Sekolah"
    sync_busy = False
    action_buttons = ("Test Dapodik", "Test SIMANTAP", "Tarik & Sinkron", "Kirim ke Dapodik")

    def set_buttons_state(disabled: bool):
        for btn_key in action_buttons:
            if btn_key in window.AllKeysDict:
                window[btn_key].update(disabled=disabled)
        window.refresh()

    def get_cfg():
        return {
            "server_url": values["-SERVER-"].rstrip("/"),
            "api_key": values["-APIKEY-"],
            "dapodik_host": values["-DHOST-"],
            "dapodik_port": int(values["-DPORT-"]),
            "dapodik_protocol": values["-DPROTO-"],
            "dapodik_token": values["-DTOKEN-"],
            "npsn": values["-NPSN-"],
            "school_name": current_school_name,
            "semester_id": values["-SEMID-"].strip(),
            "tahun_ajaran": values["-TA-"].strip(),
            "nama_semester": values["-NSEM-"],
        }

    while True:
        event, values = window.read()

        if event in (sg.WIN_CLOSED, "Keluar"):
            break

        if event == "Simpan Config":
            save_config(get_cfg())
            log("Konfigurasi tersimpan.")

        if event == "Test Dapodik":
            if sync_busy:
                continue
            c = get_cfg()
            log(f"Test koneksi Dapodik: {c['dapodik_protocol']}://{c['dapodik_host']}:{c['dapodik_port']}...")
            window.refresh()
            ok, data = dapodik_request(
                c["dapodik_protocol"], c["dapodik_host"], c["dapodik_port"],
                c["dapodik_token"], c["npsn"], "getSekolah"
            )
            if ok:
                rows = data.get("rows", data.get("data", []))
                if isinstance(rows, dict):
                    rows = [rows]
                nama = rows[0].get("nama", rows[0].get("nama_sekolah", "?")) if rows else "?"
                if nama and nama != "?":
                    current_school_name = f"{nama} (NPSN: {c['npsn']})" if c.get("npsn") else nama
                    window["-SCHOOL_SUBTITLE-"].update(current_school_name)
                log(f"BERHASIL: {nama}")
            else:
                log(f"GAGAL: {data}")

        if event == "Test SIMANTAP":
            if sync_busy:
                continue
            c = get_cfg()
            log(f"Test koneksi SIMANTAP: {c['server_url']}...")
            window.refresh()
            ok, msg = simantap_test(c["server_url"])
            log(f"{'BERHASIL' if ok else 'GAGAL'}: {msg}")

        if event == "Tarik & Sinkron":
            if sync_busy:
                log("Sinkronisasi sedang berjalan, harap tunggu hingga selesai.")
                continue
            c = get_cfg()

            if not c["dapodik_token"]:
                log("ERROR: Token Dapodik wajib diisi.")
                continue
            if not c["api_key"]:
                log("ERROR: API Key SIMANTAP wajib diisi.")
                continue
            if not c["npsn"]:
                log("ERROR: NPSN wajib diisi.")
                continue

            sync_busy = True
            set_buttons_state(True)

            def do_sync():
                try:
                    log_sync = "Mengambil data dari Dapodik..."
                    window.write_event_value("-PROGRESS-", (10, log_sync))

                    raw = dapodik_fetch_all(
                        c["dapodik_protocol"], c["dapodik_host"], c["dapodik_port"],
                        c["dapodik_token"], c["npsn"]
                    )

                    sekolah_rows = raw.get("getSekolah", [])
                    if isinstance(sekolah_rows, list) and sekolah_rows:
                        nama_sek = sekolah_rows[0].get("nama") or sekolah_rows[0].get("nama_sekolah")
                        if nama_sek:
                            window.write_event_value("-SCHOOL_NAME-", f"{nama_sek} (NPSN: {c['npsn']})")

                    endpoints_order = [
                        "getSekolah",
                        "getGtk",
                        "getRombonganBelajar",
                        "getPesertaDidik",
                        "getMataPelajaran",
                        "getPembelajaran",
                    ]

                    for ep in endpoints_order:
                        d = raw.get(ep, {})
                        if isinstance(d, dict) and "error" in d:
                            log_sync = f"GAGAL {ep}: {d['error']}"
                            window.write_event_value("-SYNC_LOG-", log_sync)
                        else:
                            log_sync = f"{ep}: {len(d)} data"
                            window.write_event_value("-SYNC_LOG-", log_sync)

                    modules_map = {
                        "getSekolah": "sekolah",
                        "getGtk": "ptk",
                        "getRombonganBelajar": "rombongan-belajar",
                        "getPesertaDidik": "peserta-didik",
                        "getMataPelajaran": "mata-pelajaran",
                        "getPembelajaran": "pembelajaran",
                    }

                    total_steps = len(modules_map)
                    step = 0

                    for ep, modul in modules_map.items():
                        step += 1
                        data = raw.get(ep, [])
                        if isinstance(data, dict) and "error" in data:
                            log_sync = f"Lewati {modul} (error fetch)"
                            window.write_event_value("-SYNC_LOG-", log_sync)
                            continue

                        if not data:
                            log_sync = f"Lewati {modul} (kosong)"
                            window.write_event_value("-SYNC_LOG-", log_sync)
                            continue

                        log_sync = f"Kirim {modul} ({len(data)} data) ke SIMANTAP..."
                        window.write_event_value("-SYNC_LOG-", log_sync)
                        pct = 30 + int(60 * step / total_steps)
                        window.write_event_value("-PROGRESS-", (pct, log_sync))

                        result = simantap_sync_module(
                            c["server_url"], c["api_key"], modul, data,
                            c["semester_id"], c["tahun_ajaran"], c["nama_semester"]
                        )

                        if result.get("success"):
                            b = result.get("berhasil", 0)
                            d = result.get("diperbarui", 0)
                            g = result.get("gagal", 0)
                            log_sync = f"  {modul}: {b} baru, {d} update, {g} gagal"
                        else:
                            log_sync = f"  {modul}: GAGAL - {result.get('message', '?')}"
                        window.write_event_value("-SYNC_LOG-", log_sync)

                    window.write_event_value("-PROGRESS-", (100, "Selesai!"))
                    window.write_event_value("-SYNC_DONE-", True)

                except Exception as e:
                    window.write_event_value("-SYNC_LOG-", f"ERROR: {e}")
                    window.write_event_value("-SYNC_DONE-", False)

            threading.Thread(target=do_sync, daemon=True).start()

        if event == "Kirim ke Dapodik":
            if sync_busy:
                log("Sinkronisasi sedang berjalan, harap tunggu hingga selesai.")
                continue
            c = get_cfg()

            if not c["dapodik_token"]:
                log("ERROR: Token Dapodik wajib diisi.")
                continue
            if not c["api_key"]:
                log("ERROR: API Key SIMANTAP wajib diisi.")
                continue
            if not c["npsn"]:
                log("ERROR: NPSN wajib diisi.")
                continue

            sync_busy = True
            set_buttons_state(True)

            def do_push_to_dapodik():
                try:
                    log_sync = "Memulai pengiriman data dari SIMANTAP ke Dapodik..."
                    window.write_event_value("-PROGRESS-", (5, log_sync))
                    window.write_event_value("-SYNC_LOG-", log_sync)

                    # 1. Kirim Nilai Rapor
                    log_sync = "Mengambil Nilai Rapor dari server SIMANTAP..."
                    window.write_event_value("-SYNC_LOG-", log_sync)
                    res_nilai = simantap_fetch_export(c["server_url"], c["api_key"], "nilai-rapor", c["semester_id"])

                    if res_nilai.get("success"):
                        items = res_nilai.get("data", [])
                        total = len(items)
                        log_sync = f"Ditemukan {total} data Nilai Rapor untuk dikirim ke Dapodik."
                        window.write_event_value("-SYNC_LOG-", log_sync)
                        sukses_cnt = 0
                        gagal_cnt = 0

                        for idx, item in enumerate(items):
                            ok, resp_dapodik = dapodik_post(
                                c["dapodik_protocol"], c["dapodik_host"], c["dapodik_port"],
                                c["dapodik_token"], c["npsn"], "saveNilaiRapor", item
                            )
                            if ok:
                                sukses_cnt += 1
                            else:
                                gagal_cnt += 1
                            if (idx + 1) % 10 == 0 or idx + 1 == total:
                                pct = 10 + int(40 * (idx + 1) / max(total, 1))
                                window.write_event_value("-PROGRESS-", (pct, f"Kirim Nilai: {idx+1}/{total}"))

                        log_sync = f"Hasil Kirim Nilai Rapor: {sukses_cnt} berhasil, {gagal_cnt} gagal."
                        window.write_event_value("-SYNC_LOG-", log_sync)
                    else:
                        window.write_event_value("-SYNC_LOG-", f"Gagal ambil nilai rapor: {res_nilai.get('message', '?')}")

                    # 2. Kirim Kehadiran
                    log_sync = "Mengambil Kehadiran dari server SIMANTAP..."
                    window.write_event_value("-SYNC_LOG-", log_sync)
                    res_hadir = simantap_fetch_export(c["server_url"], c["api_key"], "kehadiran", c["semester_id"])

                    if res_hadir.get("success"):
                        items = res_hadir.get("data", [])
                        total = len(items)
                        log_sync = f"Ditemukan {total} data Kehadiran untuk dikirim ke Dapodik."
                        window.write_event_value("-SYNC_LOG-", log_sync)
                        sukses_cnt = 0
                        gagal_cnt = 0

                        for idx, item in enumerate(items):
                            ok, resp_dapodik = dapodik_post(
                                c["dapodik_protocol"], c["dapodik_host"], c["dapodik_port"],
                                c["dapodik_token"], c["npsn"], "saveKehadiran", item
                            )
                            if ok:
                                sukses_cnt += 1
                            else:
                                gagal_cnt += 1
                            if (idx + 1) % 10 == 0 or idx + 1 == total:
                                pct = 50 + int(45 * (idx + 1) / max(total, 1))
                                window.write_event_value("-PROGRESS-", (pct, f"Kirim Kehadiran: {idx+1}/{total}"))

                        log_sync = f"Hasil Kirim Kehadiran: {sukses_cnt} berhasil, {gagal_cnt} gagal."
                        window.write_event_value("-SYNC_LOG-", log_sync)
                    else:
                        window.write_event_value("-SYNC_LOG-", f"Gagal ambil kehadiran: {res_hadir.get('message', '?')}")

                    window.write_event_value("-PROGRESS-", (100, "Pengiriman data ke Dapodik selesai!"))
                    window.write_event_value("-SYNC_DONE-", True)

                except Exception as e:
                    window.write_event_value("-SYNC_LOG-", f"ERROR Kirim ke Dapodik: {e}")
                    window.write_event_value("-SYNC_DONE-", False)

            threading.Thread(target=do_push_to_dapodik, daemon=True).start()

        if event == "-SCHOOL_NAME-":
            current_school_name = values[event]
            window["-SCHOOL_SUBTITLE-"].update(current_school_name)

        if event == "-SYNC_LOG-":
            log(values[event])

        if event == "-PROGRESS-":
            pct, msg = values[event]
            window["-PROGRESS-"].update(pct)
            window["-STATUS-"].update(msg)

        if event == "-SYNC_DONE-":
            sync_busy = False
            set_buttons_state(False)
            ok = values[event]
            if ok:
                log("Sinkronisasi selesai!")
                cfg_update = get_cfg()
                cfg_update["last_sync"] = datetime.now().isoformat()
                save_config(cfg_update)
            else:
                log("Sinkronisasi gagal.")
            window["-PROGRESS-"].update(0)

    window.close()


def main() -> None:
    create_gui()


if __name__ == "__main__":
    main()
