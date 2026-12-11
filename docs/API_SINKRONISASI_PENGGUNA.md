# API sinkronisasi pengguna kantor

Aplikasi kantor mengirim daftar pengguna aktif ke Ticketing. Ticketing memasangkan `IDUser` dari kantor ke `users.sso_id`. ID ini harus sama dengan yang dipakai API Login dan User Info.

## Endpoint

```http
POST /api/v1/office/users/sync
Authorization: Bearer <token-sinkronisasi>
Content-Type: application/json
Accept: application/json
```

Token ini khusus untuk integrasi antarserver. Administrator Ticketing menyimpan token di `OFFICE_USER_SYNC_TOKEN` dan membagikannya kepada tim aplikasi kantor melalui jalur privat. Gunakan nilai acak, misalnya dari `openssl rand -hex 32`. Endpoint baru aktif setelah token diisi. Untuk server produksi gunakan URL HTTPS.

## Request

Kirim hingga 100 pengguna per batch. Untuk daftar yang lebih besar, bagi menjadi beberapa request. Kirim hanya kolom di bawah dari User Info. Hilangkan `Password`, `IDEncrypt`, token login, dan kolom lain dari payload.

```json
{
  "users": [
    {
      "IDUser": 1201,
      "UserName": "nina",
      "NamaUser": "Nina Putri",
      "Email": "nina.putri@example.com",
      "Role": "staff",
      "divisi_id": 25,
      "divisi_name": "Divisi Operasional"
    },
    {
      "IDUser": 1202,
      "NamaUser": "Rudi Pratama",
      "Email": "rudi.pratama@example.com",
      "Role": "kabag",
      "divisi_id": "25",
      "divisi_name": "Divisi Operasional"
    }
  ]
}
```

| Field per pengguna | Aturan |
| --- | --- |
| `IDUser` | Wajib. ID kantor numerik positif, dapat dikirim sebagai angka atau string desimal tanpa nol di depan. Unik dalam batch. |
| `UserName` | Opsional. Dapat dikirim mengikuti format User Info. Login tetap memakai username di aplikasi kantor. |
| `NamaUser` | Wajib. Maksimal 191 karakter. |
| `Email` | Wajib. Email valid, maksimal 191 karakter. Satu email untuk satu akun. |
| `Role` | Wajib disertakan. Gunakan `staff`, `spv`, `kabag`, `kadiv`, `direksi`, `admin`, `kabag_it`, atau `kadiv_it`. Nilai `null` mempertahankan role Ticketing yang ada atau memakai role pemohon untuk pengguna baru. Role lain masuk sebagai role yang belum dipetakan. |
| `divisi_id` dan `divisi_name` | Wajib disertakan. Isi keduanya atau kirim `null` untuk keduanya. ID boleh angka atau string stabil, nama maksimal 100 karakter. Nilai `null` mengosongkan divisi pengguna. |

Gunakan nama yang sama untuk satu ID divisi. Kiriman memperbarui nama, email, role, dan divisi sesuai pemetaan SSO Ticketing. Akun yang baru dibuat masuk tanpa kata sandi lokal. Kiriman ini mempertahankan status aktif akun yang sudah ada. Pengguna yang tidak muncul dalam batch tetap tercatat seperti semula.

Pengguna hasil impor langsung tersedia bagi LOA sesuai role dan divisinya. Divisi baru tetap perlu pengaturan tahap LOA sebelum pengajuan tiket dapat mengikuti alurnya.
Role `kabag` dengan `divisi_id` yang cocok dengan `SSO_KABAG_IT_DIVISION_ID` (bawaan `13`) menjadi Kabag IT di Ticketing dan dapat meninjau tiket dari semua divisi.
Role `staff` dari divisi yang tercantum dalam `SSO_IT_TECHNICIAN_DIVISION_IDS` (bawaan `13`) menjadi Teknisi IT dan dapat mengambil tiket dari antrean Siap Dikerjakan.

Jika email sudah terpakai oleh akun dengan `sso_id` berbeda atau akun lokal yang belum dipasangkan, Ticketing melaporkan konflik. Administrator perlu memastikan identitasnya sebelum memasangkan ID kantor melalui pengaturan pengguna.

## Respons

HTTP 200

```json
{
  "status": "success",
  "received": 2,
  "created": 2,
  "updated": 0,
  "unchanged": 0
}
```

Kiriman ulang dengan data yang sama menambah jumlah `unchanged`. Jika ada satu entri yang gagal, perubahan untuk seluruh batch dibatalkan.

| HTTP | Arti |
| --- | --- |
| 401 | Token tidak dikirim atau tidak valid. |
| 403 | Request produksi tidak memakai HTTPS. |
| 409 | Konflik saat menyimpan, misalnya ada penulisan bersamaan. |
| 415 | Request harus memakai `Content-Type: application/json`. |
| 422 | Isi batch tidak valid. Objek `errors` menunjukkan kolom yang perlu diperbaiki, misalnya `users.1.Email` untuk pengguna kedua. |
| 429 | Batas 60 request per menit per IP tercapai. Ikuti header `Retry-After` sebelum mengirim ulang. |
| 503 | Token sinkronisasi belum dikonfigurasi di Ticketing. |

## Uji dari Postman atau cURL

Simpan contoh JSON ke `users.json`. Pakai domain Ticketing yang bisa dijangkau dari server kantor. URL `127.0.0.1:8001` dipakai saat menguji dari mesin yang menjalankan Ticketing lokal.

```bash
curl --request POST 'https://ticketing.example.com/api/v1/office/users/sync' \
  --header "Authorization: Bearer ${OFFICE_USER_SYNC_TOKEN}" \
  --header 'Content-Type: application/json' \
  --header 'Accept: application/json' \
  --data-binary @users.json
```
