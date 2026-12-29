#!/usr/bin/env python3
"""Jadwalkan utas Threads lewat Repliz Public API.

  python3 threads/kirim.py threads/utas-YYYY-MM-DD.json            # uji saja
  python3 threads/kirim.py threads/utas-YYYY-MM-DD.json --kirim    # jadwalkan

Jalankan --kirim hanya setelah naskah disetujui pemilik.
Kunci tidak disimpan di repo: di sesi cloud disisipkan oleh proxy (network secret);
di tempat lain isi REPLIZ_ACCESS_KEY dan REPLIZ_SECRET_KEY.
"""
import base64, datetime, json, os, re, sys, urllib.request

API = "https://api.repliz.com/public"
UA = "jatimverse-utas/1.0"


def ambil(url, data=None):
    h = {"User-Agent": UA}
    if url.startswith(API):
        k, s = os.getenv("REPLIZ_ACCESS_KEY"), os.getenv("REPLIZ_SECRET_KEY")
        if k and s:
            h["Authorization"] = "Basic " + base64.b64encode(f"{k}:{s}".encode()).decode()
    if data is not None:
        h["Content-Type"] = "application/json"
        data = json.dumps(data).encode()
    with urllib.request.urlopen(urllib.request.Request(url, data, h), timeout=30) as r:
        return r.read().decode()


def foto(tautan):
    html = ambil(tautan)  # gagal (404) bila artikel belum tayang
    m = re.search(r'<meta[^>]+property="og:image"[^>]+content="([^"]+)"', html)
    if not m:
        sys.exit(f"Foto artikel tidak ditemukan: {tautan}")
    # Threads di Repliz hanya menerima JPEG/PNG; situs menyajikan salinan .jpg di samping .webp
    url = re.sub(r"\.webp$", ".jpg", m.group(1))
    with urllib.request.urlopen(urllib.request.Request(url, headers={"User-Agent": UA}), timeout=30) as r:
        if r.headers.get_content_type() not in ("image/jpeg", "image/png"):
            sys.exit(f"Foto bukan JPEG/PNG: {url}")
    return url


def main():
    berkas, kirim = sys.argv[1], "--kirim" in sys.argv
    utas = json.load(open(berkas, encoding="utf-8"))
    catatan = berkas.replace(".json", ".terkirim.json")
    sudah = json.load(open(catatan)) if os.path.exists(catatan) else {}
    akun = None
    if kirim:
        daftar = json.loads(ambil(f"{API}/account?page=1&limit=50"))
        cocok = [a for a in daftar.get("docs", []) if a.get("type") == "threads"]
        pilih = os.getenv("REPLIZ_ACCOUNT_ID")
        if pilih:
            cocok = [a for a in cocok if a.get("_id") == pilih]
        if len(cocok) != 1:
            sys.exit("Akun Threads tidak tunggal: " + json.dumps([[a.get("_id"), a.get("name")] for a in cocok]))
        akun = cocok[0]["_id"]
        print("Akun:", cocok[0].get("name"))
    for u in utas:
        kunci = str(u["wp_post_id"])
        if kunci in sudah:
            print(kunci, "sudah dijadwalkan, dilewati")
            continue
        if any(len(p) > 500 for p in u["post"]):
            sys.exit(f"{kunci}: ada post lebih dari 500 karakter")
        if datetime.datetime.fromisoformat(u["jadwal"]) <= datetime.datetime.now(datetime.timezone.utc):
            print(kunci, "jam jadwal sudah lewat, dilewati:", u["jadwal"])
            continue
        gambar = foto(u["tautan"])
        print(kunci, u["jadwal"], len(u["post"]), "post", gambar)
        if not kirim:
            continue
        hasil = json.loads(ambil(f"{API}/schedule", {
            "title": "", "description": u["post"][0], "topic": u["topik"], "type": "image",
            "medias": [{"type": "image", "url": gambar, "thumbnail": "", "alt": ""}],
            "replies": [{"type": "text", "description": p, "topic": "", "medias": [], "delay": 0}
                        for p in u["post"][1:]],
            "accountId": akun, "scheduleAt": u["jadwal"],
        }))
        sudah[kunci] = hasil
        json.dump(sudah, open(catatan, "w"), ensure_ascii=False, indent=1)


if __name__ == "__main__":
    main()
