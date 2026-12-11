# Spesifikasi API untuk Tim Aplikasi Kantor

**Proyek:** NALA IT Helpdesk

**Status:** rancangan integrasi untuk disepakati dan diuji bersama

**Tujuan:** pengguna login melalui API aplikasi kantor; API LOA menentukan siapa yang berhak menyetujui tiket. **Approve, reject, dan permintaan revisi dilakukan di NALA IT Helpdesk**, bukan di aplikasi LOA.

Dokumen ini ditujukan kepada tim aplikasi kantor yang menyiapkan API. Nama host, ID, dan token pada contoh hanya ilustrasi. Endpoint dan field di bawah merupakan **kontrak target**; kode Helpdesk saat ini masih perlu disesuaikan sebelum integrasi tersebut dapat diaktifkan.

## 1. Ringkasan kebutuhan

| No. | Method | Endpoint contoh | Dipanggil oleh | Tujuan |
| --- | --- | --- | --- | --- |
| 1 | `POST` | `{SSO_LOGIN_URL}` | Helpdesk | Memeriksa username/password dan mengembalikan identitas dasar serta access token. |
| 2 | `GET` | `{USER_INFO_URL}` | Helpdesk | Mengambil profil detail pengguna login dengan token dari endpoint 1. |
| 3 | `POST` | `{LOA_API_URL}/approvers/resolve` | Helpdesk | Menentukan orang yang berwenang untuk tahap atasan, Kadiv IT & Ops, atau Direksi. |

Alurnya **login → ambil profil detail dengan token pada header `Authorization` → buat sesi Helpdesk → minta approver saat tiket memasuki tahap approval**. Tidak dibutuhkan endpoint pengiriman keputusan approval, polling keputusan, maupun webhook keputusan. Keputusan dan auditnya disimpan oleh Helpdesk. Bila aplikasi kantor kelak membutuhkan salinan hasil keputusan, buat kontrak sinkronisasi terpisah.

### Prinsip identitas

- `datas.id_user` dari Login API harus unik, tidak berubah, dan tidak digunakan ulang untuk orang lain.
- ID yang sama dipakai pada `requester.id_user` dan `approver.id_user` di API LOA.
- Helpdesk menghubungkan ID tersebut ke `users.sso_id` pada database lokal. ID lokal `users.id` berbeda dan tidak dikirim sebagai identitas pegawai ke LOA.
- Semua orang yang akan menekan tombol approve di Helpdesk harus dapat login melalui Login API dan mempunyai `id_user` yang dapat dihubungkan ke akun Helpdesk.

## 2. Login API

### Request

```http
POST {SSO_LOGIN_URL}
Accept: application/json
Content-Type: application/json
```

```json
{
  "username": "amanda",
  "password": "<kata-sandi-yang-diketik-pengguna>"
}
```

Kata sandi hanya digunakan untuk request login. Helpdesk tidak menyimpan kata sandi API kantor. URL production wajib HTTPS.

### Respons sukses — HTTP 200

Struktur luar `status`, `message`, `datas`, `token`, dan `refresh` mengikuti respons Login API yang telah diberikan. **Profil detail tidak harus ada di respons ini**; Helpdesk mengambilnya melalui endpoint User Info setelah Login API berhasil.

```json
{
  "status": 200,
  "message": "Login successful",
  "datas": {
    "id_user": 123,
    "username": "amanda",
    "id_encrypt": "8e4cae013a7cccf5",
    "type_user": "c",
    "role": "staff",
    "cabang_id": 1,
    "internal": true,
    "is_pusat": 0,
    "access_control": "<base64-permissions-aplikasi-asal>"
  },
  "token": "<JWT-HS256-yang-valid>",
  "refresh": "<refresh-token-atau-null>"
}
```

| Field | Tipe | Ketentuan |
| --- | --- | --- |
| `status` | integer | `200` saat berhasil; cocok dengan HTTP 200. |
| `datas.id_user` | integer/string | Wajib; unik dan stabil. |
| `datas.username` | string | Wajib; sama dengan identitas pada token. |
| `datas.role` | string | Role umum kantor dari respons saat ini; bukan penentu tunggal hak Helpdesk. |
| `token` | string | Wajib; JWT HS256 yang tanda tangannya dapat diverifikasi. |
| `refresh` | string/null | Opsional; belum digunakan Helpdesk. |
| `id_encrypt`, `type_user`, `cabang_id`, `internal`, `is_pusat`, `access_control` | sesuai API lama | Boleh dipertahankan. `access_control` aplikasi asal tidak otomatis menjadi izin Helpdesk. |

Nama, email, unit kerja, status aktif, dan hak Helpdesk yang belum tersedia pada respons login harus dikembalikan oleh **User Info API** di bagian berikut. Jangan menyimpulkan teknisi IT hanya dari `role: "admin"`.

### Token JWT

Token contoh sebelumnya menggunakan JWT HS256 dengan `data.id_user`, `data.username`, dan `registered_claims`. Helpdesk perlu memeriksa tanda tangan, `registered_claims.iss`, `sub`, `iat`, `exp`, serta kecocokan ID dan username dengan `datas`. Jika `datas.id_encrypt` dikirim, nilainya harus cocok dengan `registered_claims.sub`. Tim API perlu memberikan **secret verifikasi, issuer, masa berlaku, dan prosedur rotasi secret melalui jalur privat**. Jangan menaruh secret atau token asli dalam dokumen/Git.

### Respons gagal

Kredensial salah — HTTP 401:

```json
{"status":401,"code":"INVALID_CREDENTIALS","message":"Username atau kata sandi tidak sesuai"}
```

Akun nonaktif — HTTP 403:

```json
{"status":403,"code":"ACCOUNT_INACTIVE","message":"Akun telah dinonaktifkan"}
```

Input tidak valid — HTTP 422:

```json
{"status":422,"code":"VALIDATION_ERROR","message":"Username dan kata sandi wajib diisi"}
```

Terlalu banyak percobaan — HTTP 429:

```json
{"status":429,"code":"RATE_LIMITED","message":"Terlalu banyak percobaan login","retry_after_seconds":60}
```

Layanan terganggu — HTTP 503:

```json
{"status":503,"code":"SERVICE_UNAVAILABLE","message":"Layanan login sementara tidak tersedia"}
```

Pada semua kegagalan, jangan kirim `token` atau `refresh`. Helpdesk tidak boleh menganggap gangguan API sebagai login berhasil.

## 3. User Info API: profil detail dari token login

Contoh URL endpoint development: `GET http://sso-dev.kantor.example:8000/api/v3/user/info/{id_user}/%22%22`. Akhiran `/""` adalah bagian dari rute API; dalam URL konfigurasi ditulis sebagai `%22%22`. Helpdesk memanggil endpoint dari server setelah login berhasil; browser tidak perlu memanggilnya langsung.

### Request — tanpa body

```http
GET {SSO_USER_INFO_URL}
Accept: application/json
Authorization: <header-user-info-development>
```

Jika lingkungan development memakai header tetap, isi `SSO_USER_INFO_AUTHORIZATION` dengan nilai yang diberikan tim API untuk User Info. Login API memakai header `SSO_LOGIN_AUTHORIZATION` sesuai kontraknya. Helpdesk mengisi `{id_user}` dari respons login dan memeriksa kecocokan `IDUser` serta `UserName` pada hasil User Info. Header tetap tidak memverifikasi token pengguna. Jika mode ini dipakai di production, tim API harus menyediakan secret HS256 untuk verifikasi JWT lokal dan kedua URL wajib HTTPS.

### Respons User Info yang tersedia saat ini — HTTP 200

```json
{
  "IDUser": 1,
  "UserName": "admin",
  "NamaUser": "Administrator Jamkrida Jateng",
  "NoTelp": "<nomor-telepon-contoh>",
  "Email": "admin@example.test",
  "CabangID": 1,
  "TypeUser": "credit",
  "IDEncrypt": "8e4cae013a7cccf5",
  "DeletedAt": null,
  "Internal": true,
  "Role": "admin",
  "IsPusat": 1,
  "Access": false
}
```

Helpdesk tahap pertama memakai `IDUser`, `UserName`, `IDEncrypt`, `NamaUser`, `Email`, dan `DeletedAt`. `IDUser` dan `UserName` harus cocok dengan respons login. `DeletedAt` yang tidak `null` menolak login. Respons asli juga memiliki `Password`; **Helpdesk mengabaikannya sepenuhnya**. Tim API sebaiknya menghapus field `Password` dari respons User Info. `Role` dan `Access` belum dipakai untuk hak Helpdesk; pengguna baru mendapat role lokal `requester`, sedangkan akun yang sudah terhubung mempertahankan role lokal.

### Field tambahan yang diusulkan untuk tahap berikutnya (belum tersedia)

```json
{
  "status": 200,
  "message": "User info retrieved",
  "datas": {
    "id_user": 123,
    "username": "amanda",
    "name": "Amanda E",
    "email": "amanda@kantor.co.id",
    "role": "staff",
    "title": "Staff",
    "department_code": "AD",
    "department_name": "Alternate Distribution",
    "division_code": "OPS",
    "division_name": "Operasional",
    "active": true,
    "capabilities": {
      "can_work_it_tickets": false,
      "can_classify_it_tickets": false,
      "can_manage_helpdesk": false
    }
  }
}
```

| Field `datas` | Tipe | Kebutuhan Helpdesk |
| --- | --- | --- |
| `id_user`, `username` | integer/string, string | Wajib dan harus **sama** dengan respons login serta identitas dalam JWT. Jika tidak cocok, login ditolak. |
| `name` | string | Wajib untuk identitas di tiket, daftar, dan audit. |
| `email` | string | Wajib, unik; dipakai skema `users` dan notifikasi email saat ini. |
| `role` | string | Role umum kantor; bukan satu-satunya dasar otorisasi Helpdesk. |
| `title` | string | Wajib untuk jabatan/tampilan. |
| `department_code`, `department_name` | string | Wajib; kode stabil dan nama unit. `cabang_id` tidak otomatis dianggap departemen. |
| `division_code`, `division_name` | string | Wajib; kode stabil dan nama divisi. |
| `active` | boolean | Wajib; `false` menolak sesi Helpdesk walaupun Login API tadi sukses. |
| `capabilities.can_work_it_tickets` | boolean | Wajib untuk hak teknisi IT. |
| `capabilities.can_classify_it_tickets` | boolean | Wajib untuk hak Kabag IT. |
| `capabilities.can_manage_helpdesk` | boolean | Wajib untuk hak admin Helpdesk. |

Contoh JSON dan tabel di atas adalah **usulan tahap berikutnya**, bukan respons User Info yang tersedia saat ini. Divisi, departemen, jabatan, dan capabilities ditunda pada uji login pertama. Jika kelak seseorang memiliki beberapa capability, tim API dan Helpdesk harus menyepakati pemetaan ke role internal Helpdesk yang saat ini hanya satu per akun. Helpdesk tidak boleh menebak hak dari `access_control` aplikasi lain.

### Respons gagal User Info

Token tidak valid atau kedaluwarsa — HTTP 401:

```json
{"status":401,"code":"INVALID_TOKEN","message":"Token tidak valid atau telah kedaluwarsa"}
```

Akun nonaktif — HTTP 403:

```json
{"status":403,"code":"ACCOUNT_INACTIVE","message":"Akun telah dinonaktifkan"}
```

Profil belum lengkap — HTTP 422:

```json
{"status":422,"code":"PROFILE_INCOMPLETE","message":"Data profil wajib belum lengkap"}
```

Gangguan layanan — HTTP 503:

```json
{"status":503,"code":"SERVICE_UNAVAILABLE","message":"Layanan profil sementara tidak tersedia"}
```

Jika User Info gagal atau `IDUser`/`UserName` tidak cocok dengan respons login, Helpdesk **tidak membuat sesi**. `refresh` dari Login API belum dipakai; jika token habis pada tahap ini, pengguna perlu login lagi sampai kontrak refresh disepakati. Access token tidak dicatat di log atau disimpan di database Helpdesk.

## 4. API LOA: menentukan approver

Endpoint ini hanya **membaca aturan organisasi dan delegasi** lalu mengembalikan orang yang berwenang. Memanggilnya tidak membuat approval di aplikasi LOA dan tidak mengubah status tiket. Satu endpoint digunakan untuk tiga tahap: `supervisor`, `kadiv_it_ops`, dan `direksi`.

### Request atasan langsung

```http
POST {LOA_API_URL}/approvers/resolve
Accept: application/json
Content-Type: application/json
X-Api-Key: <api-key-khusus-Helpdesk>
```

```json
{
  "requester": {
    "id_user": 123
  },
  "ticket": {
    "id": 321,
    "number": "TICK-20261118-0001",
    "title": "Perbaikan akses aplikasi",
    "classification": null
  },
  "approval_level": "supervisor"
}
```

`requester.id_user` adalah ID pegawai dari Login API, bukan ID lokal Helpdesk. `ticket.id` adalah ID lokal tiket dan `ticket.number` nomor yang terlihat pengguna. Pada tahap atasan, `classification` **harus boleh `null`**, karena Kabag IT baru menetapkan Minor/Major setelah atasan menyetujui.

### Respons atasan — HTTP 200

```json
{
  "approval_level": "supervisor",
  "requester_id_user": 123,
  "approver": {
    "id_user": 456,
    "username": "ratna",
    "name": "Ratna Yuliana",
    "role": "spv",
    "title": "Supervisor",
    "department_code": "AD",
    "active": true
  },
  "delegation": {
    "is_delegated": false,
    "original_approver_id_user": null
  },
  "resolved_at": "2026-11-18T08:45:00+07:00"
}
```

`approver.id_user` harus ID **orang yang berhak menekan tombol persetujuan di Helpdesk**. `approval_level` dan `requester_id_user` harus cocok dengan request. `resolved_at` memakai ISO 8601 beserta zona waktu. Jangan kembalikan approver nonaktif. LOA memilih approver berdasarkan hubungan organisasi pemohon; banyak orang dapat mempunyai role `spv` yang sama.

### Contoh ketika atasan cuti dan didelegasikan

Jika atasan asli `456` mendelegasikan tugasnya kepada pegawai `789`, respons harus menunjukkan penerima yang aktif:

```json
{
  "approval_level": "supervisor",
  "requester_id_user": 123,
  "approver": {
    "id_user": 789,
    "username": "budi",
    "name": "Budi Santoso",
    "role": "spv",
    "title": "Supervisor Pengganti",
    "department_code": "AD",
    "active": true
  },
  "delegation": {
    "is_delegated": true,
    "original_approver_id_user": 456
  },
  "resolved_at": "2026-11-18T08:45:00+07:00"
}
```

Helpdesk harus mencocokkan `approver.id_user` dengan pengguna lokal, menyimpan hasil resolusi, dan memeriksa kembali hak orang itu saat keputusan dikirim. Jika aturan delegasi berubah selama tiket menunggu, Helpdesk dan tim LOA perlu menyepakati kapan resolusi diperbarui; opsi aman adalah memeriksa ulang sebelum keputusan diambil. Saat API gagal, keputusan tidak boleh diberikan kepada pengguna lain sebagai pengganti otomatis.

### Request Kadiv untuk tiket Major

Setelah atasan approve **di Helpdesk** dan Kabag IT menetapkan `Major`, Helpdesk memanggil endpoint yang sama:

```json
{
  "requester": {"id_user": 123},
  "ticket": {
    "id": 321,
    "number": "TICK-20261118-0001",
    "title": "Perbaikan akses aplikasi",
    "classification": "Major"
  },
  "approval_level": "kadiv_it_ops"
}
```

Respons memakai bentuk yang sama dengan respons atasan, dengan `approval_level: "kadiv_it_ops"` dan `approver` berisi ID Kadiv yang berwenang. **Kadiv approve/reject di Helpdesk.**

### Request Direksi untuk tiket Major

Hanya setelah Kadiv menyetujui di Helpdesk, kirim body yang sama dengan `approval_level: "direksi"`. Respons memakai bentuk yang sama, berisi ID Direksi yang berwenang. **Direksi approve/reject di Helpdesk.** Untuk tiket `Minor`, endpoint Kadiv dan Direksi tidak dipanggil.

### Respons gagal API LOA

Pejabat tidak ditemukan — HTTP 422:

```json
{
  "code": "APPROVER_NOT_FOUND",
  "message": "Pejabat yang berwenang belum ditemukan",
  "approval_level": "supervisor",
  "requester_id_user": 123
}
```

Pemohon tidak ditemukan — HTTP 404:

```json
{"code":"REQUESTER_NOT_FOUND","message":"ID pemohon tidak ditemukan","requester_id_user":123}
```

Input tidak valid — HTTP 422:

```json
{"code":"VALIDATION_ERROR","message":"approval_level tidak valid"}
```

API key salah/tidak berwenang menggunakan `401`/`403`, batas permintaan `429`, dan gangguan layanan `503` dengan `code: "SERVICE_UNAVAILABLE"`. Respons gagal tidak boleh berisi approver cadangan yang tidak terverifikasi.

## 5. Alur keputusan dan data yang disimpan

| Tahap | Penentu approver | Tempat keputusan | Hasil berikutnya |
| --- | --- | --- | --- |
| Atasan langsung | API LOA berdasarkan `requester.id_user` | Helpdesk | Approve → Kabag IT; reject → tiket ditolak; revisi → kembali ke pemohon. |
| Kabag IT | Hak internal Helpdesk | Helpdesk | Tetapkan Minor/Major; Minor → antrean IT; Major → cari Kadiv. |
| Kadiv IT & Ops | API LOA | Helpdesk | Approve → cari Direksi; reject → tiket ditolak. |
| Direksi | API LOA | Helpdesk | Approve → rapat/notulensi; reject → tiket ditolak. |

Helpdesk menyimpan tiket, klasifikasi, identitas approver terpilih, status keputusan, aktor, waktu, alasan/catatan, dan audit. API LOA **tidak perlu menerima status keputusan** pada rancangan ini. Jika pihak LOA memerlukan laporan keputusan, itu adalah kebutuhan integrasi baru dan harus didefinisikan tersendiri.

## 6. Hal yang perlu diberikan tim aplikasi kantor

1. URL sandbox dan production untuk **ketiga endpoint**, konfirmasi header User Info (token mentah seperti curl atau `Bearer`), metode autentikasi API LOA, serta API key khusus Helpdesk melalui jalur privat.
2. Secret verifikasi JWT HS256, issuer, masa berlaku, dan prosedur rotasinya melalui jalur privat.
3. Konfirmasi bahwa `id_user`/`IDUser` sama dan stabil pada Login API, User Info API, serta API LOA. Rute User Info saat ini memakai akhiran `/""`.
4. Konfirmasi aturan pemilihan atasan, Kadiv, Direksi, dan delegasi/cuti; termasuk kasus satu pemohon memiliki lebih dari satu calon atasan.
5. Contoh akun uji: staf biasa, dua staf dengan atasan SPV berbeda, SPV asli, penerima delegasi, Kabag IT, teknisi IT, Kadiv, Direksi, admin, dan akun nonaktif.
6. Contoh respons untuk sukses, pejabat tidak ditemukan, delegasi aktif, kredensial salah, akun nonaktif, dan gangguan API.
7. Konfirmasi apakah satu orang dapat mempunyai beberapa hak Helpdesk sekaligus dan prioritas pemetaan role yang disepakati.

## 7. Kesiapan implementasi Helpdesk

**Dokumen ini mencakup implementasi login tahap pertama dan rancangan LOA berikutnya.** Mode `office` kini memanggil Login API dan User Info, mencocokkan identitas, lalu membuat/memperbarui akun lokal; pengguna baru mendapat role `requester`, sementara role akun yang sudah terhubung dipertahankan. Divisi dan hak belum disinkronkan. Jika secret HS256 tersedia, JWT juga diverifikasi lokal. Tanpa secret pada uji lokal, Helpdesk mempercayai respons Login API dari jaringan internal; header tetap User Info tidak memverifikasi token pengguna. Mode `LOA_DRIVER=api` masih memakai desain lama: mengirim permintaan approval keluar dan membaca keputusan dari API LOA. Jangan mengaktifkan mode API LOA berdasarkan kontrak baru sebelum perubahan kode dan pengujian alur selesai.
