=== Jatimverse Traktir Kopi ===
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPL-2.0-or-later

Tombol "Traktir Kopi" di artikel untuk mendukung redaksi lewat QRIS.

== Pemasangan ==
1. Plugin > Tambah Baru > Unggah Plugin, pilih berkas ZIP, lalu aktifkan.
2. Buka Pengaturan > Traktir Kopi, pilih gambar QRIS, isi nama penerima, simpan.
3. Status awal "Uji coba": tombol hanya terlihat oleh admin yang masuk.
4. Buka sebuah artikel, pindai QRIS dari layar, dan pastikan nama penerima benar.
5. Ubah status menjadi "Publik", lalu kosongkan cache halaman bila ada.

== Rollback ==
Ubah status menjadi "Mati" atau nonaktifkan plugin. Artikel tidak pernah diubah.
Menghapus plugin juga menghapus pengaturannya; gambar QRIS tetap di Pustaka Media.

== Catatan ==
Pembayaran masuk langsung ke merchant QRIS. Plugin tidak mencatat transaksi dan
tidak mengumpulkan data pembaca.
Tombol di baris penulis bergantung pada kelas .art__meta milik tema jatimverse.
Bila kelas itu berubah, kotak di akhir artikel tetap berfungsi.

== Changelog ==
= 1.1.0 =
* Pengaturan bisa diatur admin lewat REST API untuk pemasangan otomatis.

= 1.0.0 =
* Rilis pertama.
