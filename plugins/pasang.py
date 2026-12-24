#!/usr/bin/env python3
"""Pasang plugin Traktir Kopi ke WordPress. Dijalankan workflow pasang-plugin (manual).

Aksi:
  cek          uji koneksi FTPS dan WordPress; tidak menulis apa pun
  pasang       kirim berkas plugin lewat FTPS, aktifkan, lalu cek situs
  atur         unggah plugins/qris.(png|jpg|webp) dan simpan nama penerima + status
  nonaktifkan  matikan plugin (rollback)

Kredensial hanya dari environment (secret GitHub Actions) dan tidak pernah dicetak.
"""
import ftplib
import hashlib
import io
import os
import ssl
import sys
from pathlib import Path

import requests

SINI = Path(__file__).resolve().parent
NAMA = "jatimverse-traktir-kopi"
JALUR = f"/wp/v2/plugins/{NAMA}/{NAMA}"
OPSI = "jvtk_options"
TIPE = {"png": "image/png", "jpg": "image/jpeg", "jpeg": "image/jpeg", "webp": "image/webp"}


def env(nama):
    nilai = os.environ.get(nama, "").strip()
    if not nilai:
        sys.exit(f"Secret {nama} belum diisi.")
    return nilai


class WP:
    def __init__(self):
        self.base = env("WP_URL").rstrip("/")
        self.s = requests.Session()
        self.s.auth = (env("WP_USER"), env("WP_APP_PASSWORD"))
        self.s.headers["User-Agent"] = "Mozilla/5.0 (compatible; JatimverseBot/1.0)"

    def req(self, metode, jalur, boleh=(), **kw):
        r = self.s.request(metode, f"{self.base}/wp-json{jalur}", timeout=60, **kw)
        if r.ok or r.status_code in boleh:
            return r
        try:
            kode = r.json().get("code", "")
        except (ValueError, AttributeError):
            kode = "bukan JSON, kemungkinan WAF/keamanan menolak IP GitHub Actions"
        sys.exit(f"WordPress menolak {metode} {jalur}: HTTP {r.status_code} ({kode})")

    def plugin(self):
        """Daftar plugin. Hanya bisa dibaca Administrator, jadi sekaligus uji hak akses."""
        return {p["plugin"]: p["status"] for p in self.req("GET", "/wp/v2/plugins").json()}

    def ubah_status(self, status):
        self.req("POST", JALUR, json={"status": status})
        print(f"plugin: {status}")


class FTPS(ftplib.FTP_TLS):
    """FTP_TLS yang memakai ulang sesi TLS di kanal data; diwajibkan banyak hosting."""

    def ntransfercmd(self, cmd, rest=None):
        conn, ukuran = ftplib.FTP.ntransfercmd(self, cmd, rest)
        if self._prot_p:
            conn = self.context.wrap_socket(conn, server_hostname=self.host, session=self.sock.session)
        return conn, ukuran


def buka_ftp(plugin_wp):
    """Masuk ke FTPS dan pastikan foldernya memang folder plugin situs ini."""
    try:
        ftp = FTPS(context=ssl.create_default_context(), timeout=60)
        ftp.connect(env("FTP_HOST"), int(os.environ.get("FTP_PORT") or 21))
        ftp.login(env("FTP_USER"), env("FTP_PASSWORD"))
        ftp.prot_p()
        isi = {n.rsplit("/", 1)[-1] for n in ftp.nlst()}
    except ssl.SSLCertVerificationError:
        sys.exit("Sertifikat FTPS tidak cocok dengan FTP_HOST. Pakai nama server dari hosting, bukan IP.")
    except (ftplib.Error, OSError, EOFError) as e:
        sys.exit(f"FTPS gagal ({type(e).__name__}). Periksa FTP_HOST/USER/PASSWORD dan dukungan FTPS hosting.")
    dikenal = {p.split("/")[0] for p in plugin_wp if "/" in p and not p.startswith(NAMA + "/")}
    if not dikenal & isi:
        sys.exit("Folder FTP bukan wp-content/plugins situs ini. Tidak ada yang ditulis.")
    print("FTPS: tersambung ke folder plugin yang benar")
    return ftp


def kirim(ftp):
    akar = SINI / NAMA
    # Berkas PHP dikirim terakhir, setelah aset yang dipakainya ada.
    berkas = sorted((f for f in akar.rglob("*") if f.is_file()), key=lambda f: (f.suffix == ".php", str(f)))
    for d in [NAMA] + [f"{NAMA}/{d.relative_to(akar).as_posix()}" for d in sorted(akar.rglob("*")) if d.is_dir()]:
        try:
            ftp.mkd(d)
        except ftplib.error_perm:
            pass  # sudah ada; bila gagal karena izin, STOR di bawah yang melapor
    for f in berkas:
        tujuan = f"{NAMA}/{f.relative_to(akar).as_posix()}"
        # Kirim ke nama sementara lalu ganti nama, agar situs tidak membaca berkas setengah jadi.
        ftp.storbinary(f"STOR {tujuan}.baru", io.BytesIO(f.read_bytes()))
        ftp.rename(f"{tujuan}.baru", tujuan)
        print(f"terkirim: {tujuan}")


def situs_sehat(wp):
    """Beranda dan artikel terbaru harus tetap terbuka (dicek sebagai pengunjung)."""
    pos = wp.req("GET", "/wp/v2/posts", params={"per_page": 1, "_fields": "link"}).json()
    for url in [wp.base + "/"] + [p["link"] for p in pos]:
        try:
            r = requests.get(url, timeout=60, headers=dict(wp.s.headers))
        except requests.RequestException as e:
            print(f"cek {url}: {type(e).__name__}")
            return False
        print(f"cek {url}: HTTP {r.status_code}")
        if r.status_code >= 500 or "</html>" not in r.text.lower():
            return False
    return True


def pasang(wp):
    plugin = wp.plugin()
    ftp = buka_ftp(plugin)
    if not situs_sehat(wp):
        sys.exit("Situs sudah bermasalah sebelum pemasangan. Dibatalkan, tidak ada yang ditulis.")
    try:
        kirim(ftp)
        ftp.quit()
    except (ftplib.Error, OSError, EOFError) as e:
        sys.exit(f"Pengiriman FTPS terhenti: {type(e).__name__}. Jalankan ulang aksi pasang.")
    wp.ubah_status("active")
    if not situs_sehat(wp):
        wp.ubah_status("inactive")
        sys.exit("Situs bermasalah setelah aktivasi; plugin dinonaktifkan kembali.")
    print("SELESAI. Status tampil awal: uji coba (hanya admin).")


def atur(wp):
    if wp.plugin().get(f"{NAMA}/{NAMA}") != "active":
        sys.exit("Plugin belum aktif. Jalankan aksi pasang dulu.")
    opsi = wp.req("GET", "/wp/v2/settings").json().get(OPSI) or {}
    qris = next((f for f in sorted(SINI.glob("qris.*")) if f.suffix[1:].lower() in TIPE), None)
    if qris:
        data, akhiran = qris.read_bytes(), qris.suffix[1:].lower()
        slug = f"qris-redaksi-{hashlib.sha256(data).hexdigest()[:10]}"
        ada = wp.req("GET", "/wp/v2/media", params={"slug": slug, "_fields": "id"}).json()
        if ada:
            opsi["qris_id"] = ada[0]["id"]
        else:
            r = wp.req("POST", "/wp/v2/media", data=data, headers={
                "Content-Type": TIPE[akhiran],
                "Content-Disposition": f'attachment; filename="{slug}.{akhiran}"'})
            opsi["qris_id"] = r.json()["id"]
        print(f"QRIS: media {opsi['qris_id']}")
    if not opsi.get("qris_id"):
        sys.exit("Gambar QRIS belum ada. Simpan sebagai plugins/qris.png lalu ulangi.")
    if os.environ.get("PENERIMA", "").strip():
        opsi["penerima"] = os.environ["PENERIMA"].strip()
    opsi["mode"] = os.environ.get("STATUS") or "admin"
    simpan = wp.req("POST", "/wp/v2/settings", json={OPSI: opsi}).json().get(OPSI) or {}
    if any(simpan.get(k) != opsi[k] for k in ("mode", "qris_id")):
        sys.exit("Pengaturan tidak tersimpan seperti yang diminta.")
    print(f"tersimpan: status={simpan['mode']}, penerima={simpan['penerima']}")


def main():
    aksi = os.environ.get("AKSI", "cek")
    wp = WP()
    if aksi == "cek":
        plugin = wp.plugin()
        print(f"WordPress: akses Administrator OK; Traktir Kopi: {plugin.get(f'{NAMA}/{NAMA}', 'belum terpasang')}")
        if all(os.environ.get(k, "").strip() for k in ("FTP_HOST", "FTP_USER", "FTP_PASSWORD")):
            buka_ftp(plugin).quit()
        else:
            print("FTPS: secret FTP belum diisi; hanya dibutuhkan untuk aksi pasang.")
        print("SIAP. Tidak ada yang diubah.")
    elif aksi == "pasang":
        pasang(wp)
    elif aksi == "atur":
        atur(wp)
    elif aksi == "nonaktifkan":
        wp.ubah_status("inactive")
    else:
        sys.exit(f"Aksi tidak dikenal: {aksi}")


if __name__ == "__main__":
    main()
