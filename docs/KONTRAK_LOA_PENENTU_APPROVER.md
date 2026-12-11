# Kontrak lama: profil detail dikirim langsung saat login

**DOKUMEN INI DIGANTIKAN.** Respons login yang tersedia mengembalikan token untuk memanggil API User Info. Gunakan [spesifikasi tiga endpoint terbaru](SPESIFIKASI_API_LOGIN_DAN_PENENTU_APPROVER.md). Isi di bawah adalah riwayat rancangan dua endpoint.

**Status: rancangan untuk disepakati.** Persetujuan dan penolakan tiket dilakukan oleh pejabat di **Helpdesk NALA**. API LOA hanya menjawab siapa pejabat yang berwenang pada tahap tertentu. Helpdesk menyimpan keputusan, waktu, dan jejak audit. URL serta ID berikut adalah contoh.

## Endpoint yang dibutuhkan

| Arah | Endpoint | Fungsi |
| --- | --- | --- |
| Helpdesk → aplikasi kantor | `POST {SSO_LOGIN_URL}` | Validasi username/password; kembalikan `datas.id_user`, profil, status aktif, hak akses, dan token. |
| Helpdesk → LOA | `POST {LOA_API_URL}/approvers/resolve` | Cari approver untuk tahap `supervisor`, `kadiv_it_ops`, atau `direksi`. |

Tidak diperlukan endpoint untuk mengirim keputusan approval ke LOA, polling keputusan, atau webhook keputusan. Jika aplikasi kantor kelak membutuhkan salinan hasil approval, kontrak sinkronisasi terpisah harus disepakati.

## Request Login API

```http
POST {SSO_LOGIN_URL}
Content-Type: application/json
Accept: application/json
```

```json
{"username":"amanda","password":"<kata-sandi-pengguna>"}
```

Respons sukses perlu memuat `status: 200`, `datas.id_user` yang unik dan stabil, `datas.username`, `datas.name`, `datas.email`, `datas.role`, `datas.title`, kode/nama departemen dan divisi, `datas.active`, serta hak akses Helpdesk untuk teknisi, Kabag IT, dan admin. Sertakan `token` JWT yang dapat diverifikasi. Password tidak disimpan di Helpdesk. Akun nonaktif harus ditolak. `id_user` yang sama dipakai saat meminta approver ke LOA.

## Request penentuan approver atasan langsung

```http
POST {LOA_API_URL}/approvers/resolve
Content-Type: application/json
Accept: application/json
X-Api-Key: <api-key-khusus-Helpdesk>
```

```json
{
  "requester": {"id_user": 123},
  "ticket": {
    "id": 321,
    "number": "TICK-20261118-0001",
    "title": "Perbaikan akses aplikasi",
    "classification": null
  },
  "approval_level": "supervisor"
}
```

`classification` masih `null` karena Kabag IT menetapkan Minor/Major **setelah** persetujuan atasan. LOA memilih atasan berdasarkan `requester.id_user`, struktur organisasi, dan delegasi/cuti; role `spv` saja tidak cukup.

### Respons sukses — HTTP 200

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

`approver.id_user` adalah orang yang berhak mengambil keputusan di Helpdesk. Jika dialihkan karena cuti, kembalikan ID penerima delegasi pada `approver.id_user` dan ID pejabat asal pada `original_approver_id_user`. Helpdesk harus menemukan akun yang terhubung melalui `users.sso_id`, menyimpan approver yang berlaku, dan memeriksa izin pada saat tombol approve/reject ditekan. Aturan penyegaran approver jika delegasi berubah setelah resolusi perlu disepakati.

Jika approver tidak ditemukan, kembalikan HTTP `422` dengan `code: "APPROVER_NOT_FOUND"`, `approval_level`, dan `requester_id_user`. API key tidak sah memakai `401`/`403`; gangguan layanan memakai `5xx`. Helpdesk tidak boleh mengizinkan orang lain menyetujui tiket ketika resolusi gagal.

## Minor dan Major

| Tahap | Tindakan |
| --- | --- |
| Atasan | LOA menentukan atasan; atasan approve, reject, atau minta revisi **di Helpdesk**. |
| Kabag IT | Setelah atasan approve, Kabag IT menentukan `Minor` atau `Major` **di Helpdesk**. |
| Minor | Tiket masuk antrean/penugasan teknisi. Tidak perlu persetujuan Kadiv/Direksi. |
| Major | Helpdesk meminta LOA menentukan Kadiv, lalu Kadiv approve/reject **di Helpdesk**. Sesudah approve, Helpdesk meminta LOA menentukan Direksi; Direksi approve/reject **di Helpdesk**. |

Untuk Kadiv dan Direksi, panggil endpoint resolusi yang sama. Isi `ticket.classification: "Major"` serta `approval_level: "kadiv_it_ops"` atau `"direksi"`. Respons memakai bentuk yang sama dengan respons atasan, dengan `approver` sesuai tahap. Masing-masing keputusan dicatat di Helpdesk. Jika LOA memerlukan klasifikasi sebelum approval atasan, urutan alur perlu disepakati ulang; Helpdesk tidak dapat menebak Minor/Major.

## Kesenjangan dengan kode saat ini

Route approve/reject atasan, Kadiv, dan Direksi sudah ada di Helpdesk. Namun `LOA_DRIVER=api` saat ini **mengirim permintaan approval ke LOA dan membaca keputusan melalui polling/webhook**, sesuai rancangan lama. Sebelum memakai kontrak baru ini, kode perlu diubah untuk memanggil endpoint resolusi, menyimpan approver hasil resolusi (termasuk Kadiv/Direksi), memeriksa otorisasi server pada setiap keputusan, dan menonaktifkan alur polling keputusan eksternal. Login API saat ini juga masih menuntut akun yang telah dipasangkan ke `users.sso_id`; sinkronisasi profil otomatis belum selesai. **Jangan mengaktifkan mode API dengan asumsi kontrak baru sudah terimplementasi.**
