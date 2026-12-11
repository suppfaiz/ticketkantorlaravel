# Kontrak lama: approval dilakukan di aplikasi LOA

**DOKUMEN INI DIGANTIKAN.** API LOA hanya menentukan approver; keputusan dilakukan di Helpdesk. Respons login memberi token untuk mengambil profil detail dari API User Info. Gunakan [spesifikasi tiga endpoint terbaru](SPESIFIKASI_API_LOGIN_DAN_PENENTU_APPROVER.md). Isi di bawah dipertahankan sebagai riwayat rancangan dan **jangan dipakai sebagai acuan implementasi**.

**Status: draf untuk disepakati dengan tim aplikasi kantor.** Dokumen ini menjelaskan format target agar pengguna login melalui API kantor dan persetujuan atasan/Kadiv/Direksi dilakukan di aplikasi LOA. Helpdesk membaca keputusan dengan polling; **webhook dan endpoint profil terpisah tidak diperlukan** jika respons login memuat seluruh profil di bawah. URL, ID, dan token di contoh hanya ilustrasi.

## Ringkasan alur

| No. | Arah | Method dan endpoint | Tujuan |
| --- | --- | --- | --- |
| 1 | Helpdesk → aplikasi kantor | `POST {SSO_LOGIN_URL}` | Verifikasi username/password; ambil ID, profil, dan tugas Helpdesk. |
| 2 | Helpdesk → LOA | `POST {LOA_API_URL}/approvals` | Minta LOA memilih approver berdasarkan ID pemohon dan tahap persetujuan. |
| 3 | Helpdesk → LOA | `GET {LOA_API_URL}/approvals/{reference_id}` | Baca keputusan berkala dan perbarui status tiket. |

Pengguna mengisi username/password di halaman Helpdesk. Password hanya dipakai untuk request login dan tidak disimpan di database Helpdesk. `id_user` dari respons login menjadi penghubung identitas yang sama pada seluruh endpoint. LOA menjadi sumber kebenaran untuk **siapa atasan langsung**, termasuk delegasi saat atasan cuti. Kabag IT tetap melakukan klasifikasi, penugasan teknisi, dan persetujuan notulensi di Helpdesk.

## 1. Login dan profil pengguna

### Request

```http
POST {SSO_LOGIN_URL}
Content-Type: application/json
Accept: application/json
```

```json
{
  "username": "amanda",
  "password": "<kata-sandi-yang-diketik-pengguna>"
}
```

### Respons berhasil — HTTP 200

Bentuk `status`, `message`, `datas`, `token`, dan `refresh` mengikuti contoh API yang sudah diberikan. **Field profil di dalam `datas` adalah tambahan yang diminta** agar tidak perlu endpoint profil keempat atau pengaturan akun satu per satu di Helpdesk.

```json
{
  "status": 200,
  "message": "Login successful",
  "datas": {
    "id_user": 123,
    "username": "amanda",
    "id_encrypt": "id-terenkripsi-contoh",
    "type_user": "c",
    "role": "staff",
    "cabang_id": 1,
    "internal": true,
    "is_pusat": 0,
    "access_control": "<base64-permissions>",
    "name": "Amanda E",
    "email": "amanda@kantor.co.id",
    "title": "Staff",
    "department_code": "AD",
    "department_name": "Alternate Distribution",
    "division_code": "OPERASIONAL",
    "division_name": "Divisi Operasional",
    "active": true,
    "capabilities": {
      "can_work_it_tickets": false,
      "can_classify_it_tickets": false,
      "can_manage_helpdesk": false
    }
  },
  "token": "<JWT-HS256-yang-valid>",
  "refresh": "<refresh-token-jika-memang-dikirim>"
}
```

| Field | Tipe | Ketentuan |
| --- | --- | --- |
| `status` | integer | `200` pada keberhasilan, sejalan dengan HTTP status. |
| `datas.id_user` | integer/string | **Wajib**, unik dan tetap untuk orang yang sama; tidak digunakan ulang untuk pegawai lain. |
| `datas.username` | string | **Wajib**, sama dengan username pada klaim JWT yang diverifikasi. |
| `datas.id_encrypt` | string | Ikuti API yang sudah ada; bila dikirim, sama dengan `registered_claims.sub` di JWT. |
| `datas.role` | string | Role umum aplikasi kantor, misalnya `staff`, `spv`, `kabag`, `kadiv`, `direksi` atau `admin` jika tetap ada. Role ini tidak menentukan atasan seorang pegawai. |
| `datas.name` | string | **Tambahan wajib** untuk nama yang ditampilkan pada tiket, audit, dan daftar pengguna. |
| `datas.email` | string | **Tambahan wajib**, unik; digunakan oleh tabel `users` dan notifikasi email Helpdesk saat ini. |
| `datas.title` | string | Jabatan untuk tampilan dan pemetaan tugas; jangan dijadikan satu-satunya dasar otorisasi. |
| `datas.department_code`, `datas.division_code` | string | **Tambahan wajib**; kode unit stabil. `cabang_id` tetap boleh ada tetapi tidak otomatis dianggap departemen. |
| `datas.department_name`, `datas.division_name` | string | Nama unit untuk tampilan. |
| `datas.active` | boolean | **Tambahan wajib**; `false` tidak boleh menghasilkan sesi Helpdesk. |
| `datas.capabilities.*` | boolean | **Tambahan wajib** untuk membedakan teknisi IT, Kabag IT, dan admin Helpdesk dari role umum. |
| `token` | string | **Wajib**; JWT HS256 dengan signature, issuer, waktu berlaku, dan identitas valid. |
| `refresh` | string/null | Opsional; Helpdesk saat ini tidak memakainya. |
| `type_user`, `cabang_id`, `internal`, `is_pusat`, `access_control` | sesuai API lama | Boleh tetap dikirim agar aplikasi asal tidak berubah; `access_control` tidak otomatis menjadi izin Helpdesk. |

Definisi capabilities: `can_work_it_tickets` mengizinkan pekerjaan teknisi, `can_classify_it_tickets` untuk Kabag IT, dan `can_manage_helpdesk` untuk pengelolaan sistem. Karena pengguna Helpdesk saat ini memiliki **satu role utama**, tim API dan Helpdesk harus menyepakati prioritas bila lebih dari satu nilai bernilai `true`; tanpa kesepakatan itu, kombinasi hak tidak boleh ditebak.

JWT contoh sebelumnya memakai algoritma **HS256** dengan data pengguna di `data` dan metadata di `registered_claims`. Tim API perlu memberikan secret verifikasi, issuer, masa berlaku token, dan prosedur rotasi melalui jalur privat. Helpdesk wajib memeriksa signature, `exp`, `iat`, issuer, kecocokan `datas.id_user` dengan `data.id_user`, dan kecocokan username. Token atau refresh token tidak boleh ditulis di log.

### Respons gagal

Kredensial salah — HTTP 401:

```json
{
  "status": 401,
  "code": "INVALID_CREDENTIALS",
  "message": "Username atau kata sandi tidak sesuai"
}
```

Akun nonaktif — HTTP 403:

```json
{
  "status": 403,
  "code": "ACCOUNT_INACTIVE",
  "message": "Akun telah dinonaktifkan"
}
```

Input tidak valid — HTTP 422:

```json
{
  "status": 422,
  "code": "VALIDATION_ERROR",
  "message": "Username dan kata sandi wajib diisi"
}
```

Terlalu banyak percobaan — HTTP 429:

```json
{
  "status": 429,
  "code": "RATE_LIMITED",
  "message": "Terlalu banyak percobaan login",
  "retry_after_seconds": 60
}
```

Gangguan layanan — HTTP 503:

```json
{
  "status": 503,
  "code": "SERVICE_UNAVAILABLE",
  "message": "Layanan login sementara tidak tersedia"
}
```

Pada kegagalan, jangan kirim `token`/`refresh`. Helpdesk tidak akan otomatis mengizinkan login lokal ketika API kantor gagal.

## 2. Buat approval LOA

Helpdesk memanggil endpoint ini setelah tiket diajukan untuk tahap `supervisor`, atau setelah tiket Major masuk tahap `kadiv_it_ops` dan `direksi`. **LOA harus memilih orangnya berdasarkan `requester.id_user` dan struktur organisasi**, bukan sekadar berdasarkan role `spv` yang bisa dimiliki banyak orang.

### Request

```http
POST {LOA_API_URL}/approvals
Content-Type: application/json
Accept: application/json
X-Api-Key: <api-key-khusus-Helpdesk>
Idempotency-Key: <64-karakter-hex-yang-stabil-untuk-satu-percobaan>
```

```json
{
  "ticket_id": 321,
  "ticket_number": "TICK-20261118-0001",
  "title": "Perbaikan akses aplikasi",
  "classification": null,
  "approval_level": "supervisor",
  "requester": {
    "id_user": 123
  }
}
```

`ticket_id` adalah ID lokal Helpdesk; `requester.id_user` adalah ID API login. `classification` boleh `null` saat tahap atasan dan bernilai `Major` pada tahap Kadiv/Direksi. Nilai `approval_level` persis `supervisor`, `kadiv_it_ops`, atau `direksi`. Untuk satu `Idempotency-Key` yang sama dan body yang sama, LOA harus mengembalikan approval serta `reference_id` yang sama. Bila body berbeda dengan key yang sama, balas `409`.

### Kapan Minor dan Major diketahui?

Pada alur aplikasi saat ini, **Kabag IT menetapkan klasifikasi setelah atasan langsung menyetujui**. Karena itu, request approval pertama untuk `supervisor` mengirim `classification: null`. LOA perlu menerima nilai tersebut pada tahap atasan. Setelah Kabag IT menentukan klasifikasi:

| Klasifikasi | Approval LOA berikutnya | Lanjutan di Helpdesk |
| --- | --- | --- |
| `Minor` | Tidak ada approval LOA tambahan | Tiket masuk pool/penugasan teknisi IT. |
| `Major` | `kadiv_it_ops`, lalu `direksi` secara berurutan | Setelah disetujui Direksi, lanjut rapat/notulensi dan pekerjaan IT. |

Contoh **request kedua** untuk tiket Major setelah Kabag IT menyetujui:

```json
{
  "ticket_id": 321,
  "ticket_number": "TICK-20261118-0001",
  "title": "Perbaikan akses aplikasi",
  "classification": "Major",
  "approval_level": "kadiv_it_ops",
  "requester": {
    "id_user": 123
  }
}
```

Setelah Kadiv menyetujui, Helpdesk mengirim body yang sama dengan `approval_level: "direksi"` dan `Idempotency-Key` baru untuk tahap Direksi. Masing-masing tahap menghasilkan `reference_id` sendiri. Jika aplikasi LOA mewajibkan nilai `Minor`/`Major` **sebelum** approval atasan, kedua tim perlu menyepakati perubahan urutan alur tiket terlebih dahulu; Helpdesk tidak boleh menebak klasifikasi.

### Respons berhasil — HTTP 201 atau 202

```json
{
  "reference_id": "LOA-2026-000123",
  "ticket_number": "TICK-20261118-0001",
  "approval_level": "supervisor",
  "decision": "waiting",
  "approver": {
    "id_user": 456,
    "username": "ratna",
    "name": "Ratna Yuliana",
    "role": "spv",
    "title": "Supervisor",
    "department_code": "AD"
  },
  "created_at": "2026-11-18T08:45:00+07:00"
}
```

`reference_id` harus unik dan stabil. `approver.id_user` adalah **atasan atau delegasi yang benar-benar menerima approval**; Helpdesk menampilkannya di tiket. Approval dan notifikasi ke orang tersebut berlangsung di aplikasi LOA. Jika approver berubah karena cuti, LOA memperbarui penerima di antreannya dan mengembalikan penerima yang berlaku saat status dibaca.

### Respons gagal

Atasan/pejabat tidak ditemukan — HTTP 422:

```json
{
  "code": "APPROVER_NOT_FOUND",
  "message": "Atasan atau pejabat yang berwenang belum ditemukan",
  "approval_level": "supervisor",
  "requester_id_user": 123
}
```

Kunci idempotensi dipakai untuk body berbeda — HTTP 409:

```json
{
  "code": "IDEMPOTENCY_CONFLICT",
  "message": "Kunci idempotensi sudah dipakai untuk permintaan yang berbeda"
}
```

API key salah atau tidak berwenang memakai `401`/`403`, rate limit memakai `429`, dan gangguan layanan memakai `5xx`. Jangan mengembalikan respons sukses tanpa `reference_id`; Helpdesk tidak akan dapat membaca statusnya. Jika pengiriman gagal, tiket tetap menunggu dan tidak disetujui otomatis.

## 3. Baca status approval LOA

Helpdesk menjalankan polling melalui Cron Jobs cPanel. Endpoint ini **GET tanpa request body**; nomor referensi dikirim dalam URL.

### Request

```http
GET {LOA_API_URL}/approvals/LOA-2026-000123
Accept: application/json
X-Api-Key: <api-key-khusus-Helpdesk>
```

### Respons masih menunggu — HTTP 200

```json
{
  "reference_id": "LOA-2026-000123",
  "approval_level": "supervisor",
  "decision": "waiting",
  "approver": {
    "id_user": 456,
    "name": "Ratna Yuliana"
  },
  "decided_by_id_user": null,
  "decided_at": null,
  "notes": null
}
```

### Respons disetujui — HTTP 200

```json
{
  "reference_id": "LOA-2026-000123",
  "approval_level": "supervisor",
  "decision": "approved",
  "approver": {
    "id_user": 456,
    "name": "Ratna Yuliana"
  },
  "decided_by_id_user": 456,
  "decided_at": "2026-11-18T09:00:00+07:00",
  "notes": "Disetujui"
}
```

### Respons ditolak — HTTP 200

```json
{
  "reference_id": "LOA-2026-000123",
  "approval_level": "supervisor",
  "decision": "rejected",
  "approver": {
    "id_user": 456,
    "name": "Ratna Yuliana"
  },
  "decided_by_id_user": 456,
  "decided_at": "2026-11-18T09:00:00+07:00",
  "notes": "Kebutuhan belum sesuai"
}
```

### Respons minta revisi — HTTP 200

```json
{
  "reference_id": "LOA-2026-000123",
  "approval_level": "supervisor",
  "decision": "revision",
  "approver": {
    "id_user": 456,
    "name": "Ratna Yuliana"
  },
  "decided_by_id_user": 456,
  "decided_at": "2026-11-18T09:00:00+07:00",
  "notes": "Lengkapi penjelasan kebutuhan dan lampiran"
}
```

Bentuk respons sama untuk `kadiv_it_ops` dan `direksi`, dengan `reference_id` dan approver yang sesuai. Pada kedua tahap itu, `revision` **belum didukung alur tiket Helpdesk**; sementara hanya `waiting`, `approved`, atau `rejected` yang boleh dikirim. `decided_at` menggunakan ISO 8601 dengan zona waktu dan bernilai `null` saat menunggu. `reference_id` serta `approval_level` harus cocok dengan approval yang dibuat; hasil yang tidak cocok ditolak oleh adapter.

### Respons gagal — referensi tidak ditemukan, HTTP 404

```json
{
  "code": "APPROVAL_NOT_FOUND",
  "message": "Nomor referensi LOA tidak ditemukan",
  "reference_id": "LOA-2026-000123"
}
```

API key salah/tidak berwenang memakai `401`/`403`, rate limit memakai `429`, dan gangguan memakai `503` dengan kode `SERVICE_UNAVAILABLE`. Saat status tidak dapat dibaca, Helpdesk tetap mempertahankan status menunggu dan mencoba lagi. Jangan mengembalikan keputusan `approved` sebagai fallback atas gangguan API.

## Alur status tiket setelah keputusan LOA

| Tahap | `approved` | `rejected` | `revision` |
| --- | --- | --- | --- |
| `supervisor` | Menunggu klasifikasi Kabag IT | Ditolak atasan | Kembali ke pemohon |
| `kadiv_it_ops` | Membuat approval Direksi | Ditolak Kadiv | Belum didukung |
| `direksi` | Menunggu rapat tiket Major | Ditolak Direksi | Belum didukung |

Saat pemohon mengajukan ulang tiket setelah revisi, Helpdesk membuat **percobaan approval baru** dengan kunci idempotensi baru. Pengulangan request pada percobaan yang sama mempertahankan kunci dan `reference_id` lama. Keputusan yang terlambat atau ganda tidak boleh memajukan tiket ke tahap yang salah.

## Keamanan dan operasional

- Semua endpoint memakai HTTPS pada production. API key LOA, secret verifikasi JWT HS256, serta URL sandbox/production diberikan melalui jalur privat dan disimpan di `.env` Helpdesk, bukan dalam Git.
- Token login harus memuat ID dan username yang cocok dengan objek `datas` setelah signature diverifikasi. Password, token, refresh token, dan API key tidak boleh masuk log aplikasi.
- LOA memberi akses hanya kepada client Helpdesk pada endpoint approval. Server cPanel harus bisa menjangkau API login dan LOA; webhook inbound tidak diperlukan untuk desain tiga endpoint ini.
- Polling dijalankan melalui `php artisan loa:poll` setiap sekitar dua menit memakai Cron Jobs cPanel. Lihat [panduan deployment](DEPLOYMENT_CPANEL.md). LOA harus mempertahankan hasil keputusan sehingga setiap polling memperoleh hasil yang sama.
- Kode HTTP 4xx dan 5xx harus sesuai kondisi sebenarnya. Field `code` stabil untuk aplikasi; `message` dapat dipakai untuk tampilan manusia. Perubahan nama, tipe, atau arti field perlu diuji bersama sebelum production.
- Akun yang dinonaktifkan di API kantor harus ditolak saat login. **Sesi Helpdesk yang sudah terbuka belum otomatis dicabut** ketika status di sistem kantor berubah; mekanisme sinkronisasi/pencabutan sesi masih perlu disepakati.

### Konfigurasi Helpdesk setelah kontrak final dan UAT lulus

Contoh `.env` berikut memakai **placeholder**, bukan secret asli:

```dotenv
SSO_DRIVER=office
SSO_LOGIN_URL=https://identitas.kantor.example/api/login
SSO_HS256_SECRET=<secret-dari-tim-api>
SSO_JWT_ISSUER=<issuer-yang-disepakati>

LOA_DRIVER=api
LOA_API_URL=https://loa.kantor.example/api
LOA_API_KEY=<api-key-khusus-helpdesk>
LOA_WEBHOOK_SECRET=
```

Sebelum mengganti `SSO_DRIVER` dari `local`, pasangkan lebih dulu **ID User API Kantor** (`datas.id_user`) pada akun admin Helpdesk dan beberapa akun uji melalui menu pengguna. Dengan kontrak profil lengkap dan sinkronisasi otomatis yang belum diimplementasikan, akun baru tanpa pasangan ID masih ditolak. Setelah `.env` diubah, jalankan `php artisan optimize:clear`; pasang Cron Jobs `loa:poll` setelah endpoint LOA lolos uji. `LOA_WEBHOOK_SECRET` boleh kosong pada desain polling ini; endpoint webhook akan menolak request selama secret kosong.

## Kondisi aplikasi Helpdesk saat ini

| Sudah disiapkan | Masih perlu setelah respons final tersedia |
| --- | --- |
| Mode `SSO_DRIVER=office` menerima username, memverifikasi JWT HS256, dan mencocokkan `datas.id_user` ke `users.sso_id`. | Sinkronisasi otomatis `name`, `email`, unit, status aktif, dan capabilities dari respons login lengkap. Saat ini akun harus dipasangkan dulu melalui menu admin. |
| Mode `LOA_DRIVER=api` mengirim `requester.id_user` dan tidak mensyaratkan atasan lokal. | UAT dengan endpoint LOA nyata; sesuaikan field yang berbeda dari kontrak ini. |
| Perintah `loa:poll` membaca status dan memajukan tiket dengan pengaman keputusan ganda. | Aktifkan Cron Jobs setelah URL, API key, dan koneksi jaringan diuji di staging. |
| Mode lokal tetap tersedia. | Tetapkan bagaimana capability ganda dipetakan karena `users.role` saat ini hanya satu nilai. |

**Jangan mengaktifkan kedua driver API untuk seluruh pegawai hanya berdasarkan dokumen ini.** Tim API perlu mengonfirmasi payload nyata dan menyediakan sandbox, secret verifikasi, serta akun uji. Tim Helpdesk perlu menyelesaikan sinkronisasi profil dan menjalankan uji alur sebelum production.

## Skenario uji penerimaan

1. Login valid membuat sesi untuk `id_user` yang benar; password salah, akun nonaktif, JWT salah signature/kedaluwarsa, dan API timeout tidak membuat sesi.
2. Perubahan username/email tidak memindahkan tiket ke orang lain; `id_user` tetap menjadi kunci yang sama.
3. Dua pemohon pada divisi berbeda dengan role `staff` diarahkan ke atasan yang benar; dua SPV dengan role sama tidak saling menerima approval.
4. Saat atasan cuti, LOA mengembalikan approver pengganti dan mengirim notifikasi ke orang tersebut.
5. Tiket Minor berhenti di Kabag IT sebelum pool teknisi; tiket Major melewati Kadiv, Direksi, rapat, dan pekerjaan IT.
6. Retry pembuatan approval mempertahankan satu `reference_id`; pengajuan ulang setelah revisi memakai approval baru.
7. Respons status dengan `reference_id` salah, keputusan ganda, atau keputusan untuk tahap lama tidak mengubah tiket secara keliru.
8. Bila API LOA gagal atau approver tidak ditemukan, tiket tetap menunggu dan kegagalan terlihat; tidak ada approval otomatis.
9. Teknisi dapat mengerjakan tiket tanpa memperoleh hak admin Helpdesk; admin Helpdesk tidak otomatis dianggap teknisi.

## Yang perlu dikirim tim API sebelum implementasi final

1. URL lengkap tiga endpoint untuk sandbox dan production, contoh request/response nyata yang **disamarkan**, serta dokumentasi HTTP status.
2. Secret/issuer/masa berlaku JWT HS256 dan prosedur rotasi melalui jalur privat; API key LOA yang terpisah.
3. Kepastian bahwa `id_user` yang sama digunakan oleh login dan LOA, termasuk aturan perubahan username, cabang, departemen, divisi, dan pegawai nonaktif.
4. Aturan pemilihan atasan, Kadiv, Direksi, delegasi/cuti, pemberitahuan approver, dan retry/idempotensi.
5. Akun uji untuk staf biasa, dua SPV berbeda, Kabag IT, teknisi IT, Kadiv IT & Ops, Direksi, admin Helpdesk, serta akun nonaktif.
