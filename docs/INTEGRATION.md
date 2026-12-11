# Rancangan Integrasi SSO dan LOA

> Untuk kontrak kerja terbaru dengan tim aplikasi kantor, gunakan [Handoff API Login dan LOA](HANDOFF_API_LOGIN_LOA.md). Dokumen ini menjelaskan adapter yang ada saat ini dan masih mengandung asumsi lama tentang atasan lokal dan respons SSO.

Deployment pertama ditargetkan memakai akun dan approval lokal. Dokumen ini adalah rancangan kontrak dari sisi Helpdesk, bukan dokumentasi final API aplikasi lain. Setelah tim pemilik API menyerahkan spesifikasi dan sandbox, cocokkan endpoint, header, payload, respons, dan keamanan dengan adapter sebelum mengubah driver.

Untuk diserahkan kepada tim pembuat API eksternal, gunakan [Handoff API Login dan LOA](HANDOFF_API_LOGIN_LOA.md).

## 1. Target arsitektur driver

```text
Authentication
├── local   akun dan password pada database Helpdesk
├── api     autentikasi melalui aplikasi eksternal
└── mock    development/testing saja

LOA
├── local   approval dilakukan pada dashboard Helpdesk
├── api     approval dikirim ke aplikasi eksternal
└── mock    development/testing saja
```

Pemilihan awal:

```env
SSO_DRIVER=local
LOA_DRIVER=local
```

Ketika API siap:

```env
SSO_DRIVER=api
SSO_API_URL=https://aplikasi-lain.example.internal/api/v1
SSO_CLIENT_ID=helpdesk
SSO_CLIENT_SECRET=change-me
SSO_JWT_PUBLIC_KEY="change-me"

LOA_DRIVER=api
LOA_API_URL=https://aplikasi-lain.example.internal/api/v1
LOA_API_KEY=change-me
LOA_WEBHOOK_SECRET=change-me
```

Sesudah mengubah konfigurasi:

```bash
php artisan config:clear
php artisan config:cache
```

## 2. Kondisi implementasi saat ini

Kode saat ini memiliki:

- `SsoServiceInterface`, `LocalSsoService`, `MockSsoService`, dan `EnterpriseSsoService`.
- `LoaServiceInterface`, `LocalLoaService`, `MockLoaService`, dan `EnterpriseLoaService`.
- Webhook `POST /api/v1/webhooks/loa-decision`.
- Pemilihan driver eksplisit dan larangan mock pada production.
- Verifikasi JWT RS256 beserta issuer, audience, expiry, dan not-before.

Pekerjaan yang menunggu kesiapan aplikasi eksternal:

- Finalisasi kontrak endpoint dan payload.
- Penetapan issuer, audience, serta mekanisme rotasi public key/JWKS.
- Penetapan source of truth role, departemen, dan supervisor.
- Sandbox, UAT integrasi, pilot user, dan prosedur rollback.

## 3. Kontrak SSO minimum

Helpdesk saat ini mengirim email dari formulir login sebagai `username` ke API eksternal. Endpoint ini **disediakan aplikasi identitas**, bukan endpoint publik Helpdesk. `SSO_CLIENT_SECRET` sudah ada di konfigurasi, tetapi adapter saat ini belum mengirimnya; mekanisme autentikasi client harus disepakati dan diimplementasikan sebelum integrasi aktif.

### Permintaan login

Isi `SSO_LOGIN_URL` dengan URL endpoint lengkap saat tersedia. Jika kosong, adapter memakai `{SSO_API_URL}/auth/login`. Body JSON yang dikirim selalu berisi `username` dan `password`; formulir Helpdesk saat ini masih meminta email sebagai nilai `username`. Driver tetap `local` sampai format respons API, pengenal pegawai, dan mekanisme verifikasi disepakati serta diuji.

Untuk mencoba endpoint API yang sudah ada tanpa mengubah login Helpdesk, isi `SSO_LOGIN_URL` pada `.env`, jalankan `php artisan optimize:clear`, lalu `php artisan sso:probe-login`. Perintah meminta username dan password secara interaktif, mengirim POST JSON, serta hanya menampilkan HTTP status dan ada/tidaknya `datas.id_user`, `datas.role`, dan `token`. Perintah tidak mencetak token, membuat sesi login, ataupun menyimpan pengguna. Biarkan `SSO_DRIVER=local` selama uji koneksi ini.

```http
POST {SSO_LOGIN_URL}
Content-Type: application/json
X-Client-Id: helpdesk
```

```json
{
  "username": "pegawai@kantor.co.id",
  "password": "secret"
}
```

### Respons minimum

```json
{
  "token": "signed-jwt",
  "user": {
    "sso_id": "EMP-00123",
    "name": "Nama Pegawai",
    "email": "pegawai@kantor.co.id",
    "department": "Keuangan",
    "role": "requester"
  }
}
```

Respons gagal perlu menyebut kode HTTP dan bentuk error yang konsisten; password dan token tidak boleh muncul dalam log. Sepakati juga batas waktu respons, kebijakan rate limit, masa berlaku token, dan apakah pengguna yang belum ada boleh dibuat otomatis di Helpdesk.

Sebelum production, sepakati:

- Claim JWT dan algorithm.
- Issuer dan audience.
- Public key/JWKS rotation.
- Sumber role, departemen, dan supervisor.
- Mekanisme menonaktifkan pegawai.
- Penanganan perubahan email dan duplikasi identitas.

Kunci pencocokan utama harus `sso_id`; email hanya fallback migrasi awal.

## 4. Verifikasi JWT

Driver API wajib memeriksa:

- Signature token.
- Daftar algorithm yang diizinkan.
- `iss`.
- `aud`.
- `exp` dan, bila ada, `nbf`/`iat`.
- Kesesuaian identitas token dengan respons user.

Decode payload tanpa memverifikasi signature tidak boleh dianggap autentikasi yang valid.

## 5. Kontrak LOA minimum

Endpoint `approvals` berikut **disediakan aplikasi LOA**. URL webhook pada bagian "Menerima keputusan" disediakan oleh Helpdesk. Nama endpoint dan field masih harus dikonfirmasi dengan pemilik aplikasi LOA.

### Mengirim approval

```http
POST {LOA_API_URL}/approvals
X-Api-Key: {LOA_API_KEY}
Idempotency-Key: {stable-key}
Content-Type: application/json
```

Payload yang dikirim adapter saat ini:

```json
{
  "ticket_id": 123,
  "ticket_number": "TICK-20261112-0001",
  "title": "Permintaan perubahan sistem",
  "classification": "Major",
  "approval_level": "kadiv_it_ops",
  "approver": {"role": "kadiv_it_ops"},
  "callback_url": "https://helpdesk.example.com/api/v1/webhooks/loa-decision"
}
```

`approval_level` saat ini memakai `supervisor`, `kadiv_it_ops`, atau `direksi`. Kunci idempotensi dikirim di header. Respons sukses harus berisi `reference_id` atau `loa_id` agar status dapat diperiksa. Identitas pemohon, ringkasan, dan bentuk data approver yang dibutuhkan aplikasi LOA perlu disepakati; field tersebut belum seluruhnya dikirim adapter saat ini.

### Memeriksa status

```http
GET {LOA_API_URL}/approvals/{external_reference_id}
X-Api-Key: {LOA_API_KEY}
```

Respons status perlu memuat `decision` (`waiting`, `approved`, `rejected`, atau `revision`) dan `notes` bila ada.

### Menerima keputusan

```http
POST /api/v1/webhooks/loa-decision
X-Signature-SHA256: {hmac}
Content-Type: application/json
```

Payload webhook saat ini harus memuat `idempotency_key`, `decision`, dan opsional `notes`. Middleware memeriksa HMAC-SHA256 atas **raw body JSON** dengan `LOA_WEBHOOK_SECRET`, ditulis sebagai string heksadesimal di header. Service juga menghitung ulang HMAC dari JSON yang sudah diparse; kedua pemeriksaan ini perlu disatukan sebelum mode API diaktifkan agar perbedaan format JSON tidak menolak webhook yang valid. Untuk kontrak final, sepakati pula event ID, format waktu, cara pengiriman ulang, serta respons bila keputusan sudah diproses.

## 6. Dokumen yang perlu diminta dari pemilik API

- Base URL sandbox dan production, daftar endpoint, metode HTTP, serta contoh request/response sukses dan gagal.
- Cara autentikasi antar aplikasi, distribusi secret/public key, rotasi kunci, dan izin akses jaringan dari server cPanel.
- Identitas pegawai yang stabil (`sso_id`), mapping role/departemen/atasan, serta aturan akun nonaktif dan perubahan data pegawai.
- Kode keputusan LOA, level approver, idempotensi, retry, timeout, webhook, dan kontak teknis untuk pengujian.
- OpenAPI/Swagger atau Postman Collection bila tersedia, berikut versi API dan kebijakan perubahan kontrak.

## 7. Kepemilikan data

| Data | Fase awal | Setelah integrasi |
|---|---|---|
| Password | Helpdesk lokal | Tidak disimpan; divalidasi SSO |
| Nama dan email | Helpdesk lokal | SSO/API |
| Divisi | Helpdesk lokal | `divisi_id` dan `divisi_name` dari User Info saat login; kedua nilai `null` mengosongkan divisi lokal |
| Role Helpdesk | Helpdesk lokal | `Role` dari User Info dipetakan ke role Helpdesk. `staff` → staff, `spv` → supervisor, `kabag` → kabag_divisi, `kabag_it` → it_head, `kadiv_it` → kadiv_it, `direksi` → direksi, dan `admin` → admin. Role `kabag` pada divisi yang cocok dengan `SSO_KABAG_IT_DIVISION_ID` (bawaan `13`) menjadi `it_head` dan meninjau tiket dari semua divisi. Staf pada ID divisi di `SSO_IT_TECHNICIAN_DIVISION_IDS` (bawaan `13`) menjadi Teknisi IT. Untuk divisi di luar daftar teknisi, `SSO_IT_DIVISION_IDS` dapat menetapkan role Admin dan kosong secara bawaan. Role API yang tidak dikenal menjadi `office_unmapped` tanpa izin membuat tiket. |
| Supervisor | Helpdesk lokal | API struktur organisasi bila tersedia |
| Status tiket | Helpdesk | Helpdesk |
| Keputusan LOA | Helpdesk lokal | Aplikasi LOA/API |
| Audit trail | Helpdesk | Helpdesk |

Divisi API disimpan dengan `office_division_id` yang stabil pada tabel `departments`. Nama divisi dapat berubah tanpa mengganti identitasnya. Profil disinkronkan saat login Office SSO atau melalui [API sinkronisasi pengguna kantor](API_SINKRONISASI_PENGGUNA.md). Atasan langsung (`users.supervisor_id`) dan tahap LOA dikelola di Ticketing.

Pada LOA lokal, pengaturan per divisi digunakan untuk SPV dan Kabag Divisi. Tahap Kabag IT, Kadiv IT & Operasional, dan Direksi memakai role aktif yang sama untuk semua divisi. Kabag IT meninjau semua tiket. Kadiv IT & Operasional dan Direksi meninjau tiket yang diklasifikasikan Major.

Jika User Info mengirim role `kadiv`, isi `SSO_KADIV_IT_DIVISION_ID` di `.env` Helpdesk dengan ID resmi divisi IT dan Operasional dari `divisi_id`. Helpdesk memberi role `kadiv_it` saat ID tersebut cocok. Jika seluruh akun `kadiv` dengan divisi kosong berwenang meninjau tiket Major, aktifkan `SSO_KADIV_IT_ALLOW_NULL_DIVISION=true`. Aturan ini berlaku saat `divisi_id` dan `divisi_name` keduanya `null`. Akun `kadiv` di luar kedua aturan ini mendapat role `kadiv_divisi`. Perubahan diterapkan saat akun login ulang.

## 8. Strategi perpindahan

1. Bekukan dan dokumentasikan kontrak API.
2. Siapkan sandbox aplikasi eksternal.
3. Implementasikan driver `api` di belakang interface.
4. Tambahkan test untuk success, timeout, invalid token, retry, dan duplicate webhook.
5. Isi `sso_id` pengguna lokal melalui mapping terkontrol.
6. Uji pada staging dengan data yang sudah dianonimkan.
7. Jalankan pilot pada beberapa akun.
8. Backup database.
9. Ubah driver melalui `.env`.
10. Cache ulang konfigurasi.
11. Pantau login, dispatch LOA, webhook, retry, dan audit log.
12. Siapkan rollback ke driver lokal.

## 9. Prinsip fail-safe

- Driver tidak dikenal harus menghasilkan error, bukan fallback ke mock.
- Mock harus ditolak pada production.
- Gangguan SSO tidak boleh membuat authentication bypass.
- Gangguan LOA tidak boleh menghasilkan approval otomatis.
- Request keluar harus memiliki timeout dan retry terbatas.
- Keputusan webhook harus idempotent.
- Secret tidak boleh ditulis ke log atau audit trail.
