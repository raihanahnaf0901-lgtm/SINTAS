# Admin aplikasi SINTAS

Dokumen ini merangkum tugas admin aplikasi dan prompt untuk membangun dashboard. Admin aplikasi bertugas membantu operasional SINTAS di seluruh sekolah. Admin sekolah adalah guru yang mengelola keanggotaan guru dan memantau kelas di sekolahnya.

## Kondisi proyek saat ini

- SINTAS memakai Laravel, React, dan Inertia. Data pengguna, sekolah, kelas, tugas, ujian, penilaian, dan notifikasi disimpan melalui backend Laravel.
- Role dan halaman `admin_sekolah` sudah tersedia. Role, dashboard, dan API khusus admin aplikasi masih perlu dibuat.
- Pendaftaran sekolah saat ini langsung aktif tanpa langganan. Kode lama untuk sinkronisasi pembayaran masih ada.
- Pendaftaran akun dan pemulihan password memakai kode OTP melalui email. Aplikasi mencatat penerimaan pesan oleh layanan pengirim dan beberapa penyebab kegagalan. Penerimaan oleh layanan pengirim belum memastikan email masuk ke inbox.
- Laravel Sanctum dan Spatie Permission sudah terpasang. Integrasi autentikasi panel terpisah dan izin admin aplikasi masih perlu disiapkan.

## Tugas admin aplikasi

### Beranda

- Melihat ringkasan jumlah sekolah, akun guru, akun siswa, dan kelas.
- Melihat jumlah akun yang masih menunggu verifikasi serta ringkasan masalah pengiriman OTP yang tersedia.

### Data sekolah

- Melihat dan mencari sekolah berdasarkan nama atau NPSN.
- Melihat status, alamat, dan guru yang menjadi admin sekolah.
- Membantu menangani laporan sekolah duplikat atau data sekolah yang perlu diperbaiki.

### Akun pengguna

- Mencari akun guru dan siswa serta melihat status akun dan verifikasi email.
- Membantu menangani masalah akun berdasarkan laporan pengguna.
- Menonaktifkan atau mengaktifkan kembali akun jika diperlukan, disertai alasan dan catatan tindakan.

### Pengiriman OTP

- Memeriksa waktu permintaan, tujuan OTP seperti pendaftaran atau reset password, dan status yang tersedia.
- Melihat penyebab kegagalan yang tercatat, misalnya gangguan koneksi atau penolakan akun pengirim.
- Membantu pengguna memeriksa alamat email dan status pengiriman tanpa melihat isi OTP atau password.

### Aktivitas aplikasi

- Melihat ringkasan jumlah kelas, tugas, dan ujian untuk membantu pemantauan penggunaan dan penanganan gangguan.
- Menggunakan data agregat dan hanya membuka detail yang diperlukan untuk menangani masalah.

### Catatan tindakan admin

- Mencatat pelaku, waktu, jenis tindakan, objek yang diubah, dan alasan saat admin melakukan perubahan penting.
- Menyediakan pencarian catatan untuk menelusuri perubahan akun dan sekolah.

### Akses admin aplikasi

- Pemilik atau penanggung jawab SINTAS mengelola pemberian dan pencabutan akses admin aplikasi.
- Setiap admin menggunakan akun sendiri. Perubahan hak akses dan tindakan sensitif dicatat.

## Batas wewenang

- Admin sekolah tetap menyetujui guru dan memantau kelas di sekolahnya.
- Guru yang memiliki izin kelas tetap mengelola tugas, ujian, dan nilai siswa.
- Panel admin aplikasi tidak menampilkan password atau isi kode OTP. Akses ke nilai dan berkas siswa dibatasi sesuai kebutuhan penanganan masalah.
- Laravel memeriksa identitas dan izin pada setiap permintaan API, termasuk ketika panel berada di proyek terpisah.

## Prompt untuk membuat dashboard admin

Salin teks berikut untuk meminta pengembangan panel.

```text
Saya memiliki aplikasi SINTAS untuk membantu guru mengelola kelas, tugas, ujian, dan penilaian siswa. Backend aplikasi menggunakan Laravel, dengan frontend React dan Inertia. Buat dashboard admin aplikasi sebagai proyek Next.js terpisah bernama sintas-admin, yang terhubung ke backend Laravel SINTAS melalui API.

Sebelum membuat fitur, pelajari kode SINTAS yang sudah ada, terutama routes, model, controller, autentikasi, role Spatie, data sekolah, dan layanan OTP. Gunakan logika yang sudah sesuai dan buat API admin aplikasi yang memang diperlukan. Pertahankan perubahan kode dan data yang sudah ada.

Admin aplikasi mengelola operasional SINTAS lintas sekolah. Role admin aplikasi terpisah dari admin_sekolah yang sudah ada. Guru yang mendaftarkan sekolah tetap menjadi admin sekolah tersebut.

Bangun dashboard dengan menu berikut.

1. Beranda yang menampilkan ringkasan jumlah sekolah, guru, siswa, kelas, akun menunggu verifikasi, dan status OTP yang memang tersedia.
2. Data sekolah yang menampilkan nama sekolah, NPSN, status, alamat, dan admin sekolah, dengan pencarian dan tampilan detail. Siapkan penanganan laporan data sekolah bermasalah.
3. Akun pengguna yang menampilkan daftar guru dan siswa, pencarian, status akun, dan status verifikasi email. Sediakan tindakan menonaktifkan atau mengaktifkan kembali akun dengan alasan dan catatan tindakan.
4. Pemantauan OTP yang menampilkan waktu, tujuan pengiriman, status yang tersedia, dan alasan kegagalan. Jelaskan pada tampilan bahwa pesan yang diterima layanan email belum tentu sudah masuk ke inbox. Jangan tampilkan kode OTP atau password.
5. Aktivitas aplikasi yang menampilkan ringkasan jumlah kelas, tugas, dan ujian berdasarkan data nyata.
6. Catatan tindakan admin yang menampilkan pelaku, waktu, tindakan, objek, dan alasan perubahan.
7. Pengelolaan akses admin aplikasi untuk pemilik atau penanggung jawab SINTAS, dengan pencatatan perubahan hak akses.

Gunakan autentikasi sesi yang terintegrasi dengan Laravel. Periksa role dan izin di backend pada setiap endpoint admin. Gunakan Spatie Permission yang sudah terpasang bila sesuai. Batasi data yang dikirim oleh API sesuai kebutuhan menu. Hindari akses langsung Next.js ke database dan jangan letakkan kredensial database atau rahasia di kode frontend.

Koneksi lokal dapat menggunakan Next.js di localhost:3000 dan Laravel di localhost:8000. Konfigurasikan autentikasi, cookie, CORS, dan CSRF sesuai kebutuhan integrasi. Sediakan cara aman untuk menyiapkan akun admin awal tanpa menuliskan password tetap di kode.

Gunakan identitas visual SINTAS yang sudah tersedia. Buat tampilan yang rapi dan responsif untuk desktop dan ponsel. Sediakan keadaan memuat, kosong, gagal, dan berhasil pada menu yang membutuhkannya. Gunakan data nyata dari API dan tampilkan informasi secara jelas ketika data belum tersedia.

Utamakan implementasi beranda, data sekolah, akun pengguna, dan pemantauan OTP. Selesaikan menu lainnya sesuai daftar di atas. Pertahankan hak admin sekolah dan guru pada kelas masing-masing. Catat keterbatasan layanan email dan fitur yang belum bisa diverifikasi.

Jalankan pengujian untuk autentikasi, izin admin, penolakan akses pengguna biasa, endpoint yang dibuat, serta alur utama dashboard. Jelaskan cara menjalankan kedua proyek secara lokal dan laporkan hasil pengujian.
```
