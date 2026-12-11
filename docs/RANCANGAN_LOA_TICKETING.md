# Pengaturan LOA ticketing

**Pengaturan LOA → Aturan per Divisi** membaca dan menyimpan baris di `loa_settings`. Pilih divisi, klik **Atur** pada tahap yang diinginkan, lalu simpan. `loa_levels` adalah referensi kode tahap. Pengaturan lama tersedia di `loa_assignments_legacy`. Perubahan dari halaman admin tercatat di `loa_configuration_audits`.

## 1. `loa_levels`

| Kolom | Keterangan |
| --- | --- |
| `id`, `code` | ID dan kode tetap untuk setiap tahap. |
| `allows_skip` | Bernilai benar untuk tahap SPV. |
| `is_active` | Status tahap secara global. |
| `created_at`, `updated_at` | Waktu pembuatan dan perubahan. |

## 2. `loa_settings`

| Kolom | Keterangan |
| --- | --- |
| `id` | ID pengaturan. |
| `division_name`, `department_id` | Nama divisi di tampilan dan ID divisi lokal. `departments.office_division_id` menghubungkan divisi lokal dengan User Info kantor. |
| `sequence`, `code`, `name`, `level_id` | Urutan, kode, nama tampilan, dan ID tahap. |
| `applies_to` | Cakupan tiket. `all` mencakup semua jenis dan `major` adalah cakupan bawaan Kadiv IT dan Direksi. |
| `requires_approval` | Bernilai salah untuk pengajuan karena dilakukan oleh pemohon. |
| `reviewer_mode` | `role` untuk mencari pejabat, `skip` untuk melewati SPV, `no_approval` untuk pengajuan, dan `unconfigured` untuk tahap yang belum diatur. |
| `approver_role` | Role Helpdesk yang berwenang pada tahap tersebut. Kosong pada tahap pengajuan, tahap yang dilewati, dan tahap yang belum diatur. |
| `valid_from`, `valid_to`, `is_active` | Masa berlaku dan status pengaturan. Tanggal akhir kosong berarti berlaku tanpa batas. Periode dua aturan aktif untuk divisi dan tahap yang sama tidak boleh bertumpang tindih. |
| `created_by`, `notes`, `created_at`, `updated_at` | Admin pembuat, catatan, serta waktu pembuatan dan perubahan. |

| Urutan | Tahap | Role Helpdesk | Lingkup pencarian |
| ---: | --- | --- | --- |
| 1 | Pengajuan Staff |  | Pemohon |
| 2 | SPV Divisi | `supervisor` | Divisi pemohon, opsional |
| 3 | Kabag Divisi | `kabag_divisi` | Divisi pemohon |
| 4 | Kadiv IT & Operasional | `kadiv_it` | Seluruh kantor, alur Major |
| 5 | Direksi | `direksi` | Seluruh kantor, alur Major |

Setelah Kabag Divisi menyetujui, Kabag IT dengan role `it_head` menetapkan klasifikasi. Tiket Minor menuju antrean IT. Tiket Major menjalani persetujuan Kadiv IT lalu Direksi. Keputusan dilakukan di Helpdesk.

SPV dan Kabag Divisi masing-masing memerlukan tepat satu akun aktif di divisi pemohon. Helpdesk mencatat akun hasil pencarian di `tickets.supervisor_id` saat tahap dimulai. Tiket yang sudah menunggu SPV atau Kabag mempertahankan peninjau yang tercatat. Untuk Kadiv dan Direksi, pejabat aktif yang memegang role terkait dapat menyetujui tahap yang sedang menunggu. Perubahan pemegang jabatan mengikuti role dan divisi akun yang sudah tersinkron ke Helpdesk.

### Melihat pengaturan Divisi Alternate di DBeaver

```sql
SELECT division_name, sequence, code, name, applies_to, requires_approval,
       reviewer_mode, approver_role, is_active, valid_from, valid_to
FROM loa_settings
WHERE division_name = 'Divisi Alternate'
ORDER BY sequence, is_active DESC, valid_from DESC;
```

## 3. `approval_delegations` — pejabat pengganti saat cuti

Tabel ini **sudah ada** di aplikasi; rancangan berikut adalah penyesuaian untuk LOA lokal dan API status cuti. Jangan membuat tabel delegasi kedua. Baris delegasi hanya menyimpan pasangan pejabat asal dan pengganti. Status cuti dan tanggal selesai cuti berasal dari API kantor.

| Kolom | Tipe MySQL | Aturan |
| --- | --- | --- |
| `id` | `BIGINT UNSIGNED` | Primary key. |
| `delegator_id` | `BIGINT UNSIGNED` | FK `users.id` pejabat asal pemegang role. |
| `delegate_id` | `BIGINT UNSIGNED` | FK `users.id` pejabat pengganti; wajib aktif dan tidak sama dengan pejabat asal. |
| `scope` | `VARCHAR(30)` | Kode level LOA: `supervisor`, `kabag_divisi`, `kadiv_it_ops`, `direksi`; `all` hanya bila satu pengganti boleh menangani semua tahap. |
| `is_active` | `BOOLEAN` | Mengaktifkan atau mematikan pasangan delegasi. **Bukan** penanda sedang cuti. |
| `created_by` | `BIGINT UNSIGNED` | FK `users.id` admin pengatur. |
| `reason` | `VARCHAR(500) NULL` | Catatan admin, misalnya "Pengganti tetap saat cuti". |
| `starts_at`, `ends_at` | `TIMESTAMP NULL` | Opsional untuk masa berlaku *mapping*, bukan tanggal cuti dari API. Jika tidak dibatasi, keduanya `NULL`. |
| `created_at`, `updated_at` | `TIMESTAMP` | Riwayat perubahan konfigurasi. |

Contoh pasangan yang dapat diatur sekali oleh admin:

| `delegator_id` | `delegate_id` | `scope` | `is_active` | Arti |
| ---: | ---: | --- | ---: | --- |
| 6 | 7 | `supervisor` | 1 | Saat SPV user 6 cuti, user 7 menangani approval SPV miliknya. |
| 8 | 9 | `kabag_divisi` | 1 | Saat Kabag user 8 cuti, user 9 menangani approval Kabag miliknya. |
| 10 | 11 | `kadiv_it_ops` | 1 | Saat Kadiv user 10 cuti, user 11 menangani approval Kadiv miliknya. |

Untuk satu pejabat dan satu `scope`, hanya boleh ada **satu mapping aktif yang berlaku**. Tolak periode mapping yang bertumpang tindih; jika `all` dipakai, tolak konflik dengan mapping spesifik pada pejabat yang sama. Simpan perubahan pejabat pengganti dalam audit admin. `notified_at` yang sudah ada dapat tetap dipakai untuk deduplikasi notifikasi; sebelum dipakai bersama periode cuti API yang baru, mekanisme reset-nya perlu disesuaikan.

Alur pemilihan approver: cari pejabat asal sesuai role di `loa_settings` atau peninjau yang sudah tercatat di tiket → cari mapping delegasi aktif → periksa status cuti pejabat asal melalui API menggunakan `users.sso_id` → jika `is_on_leave=true` dan mapping tersedia, pengganti menjadi pelaku approval efektif. Jika tidak cuti, pejabat asal tetap menangani tiket. Verifikasi ulang status cuti tepat sebelum keputusan approval disimpan. Bila API tidak dapat dihubungi atau statusnya tidak jelas, tahan keputusan delegasi dan tampilkan gangguan layanan; jangan menganggap pejabat sedang cuti atau sudah kembali secara otomatis.

Contoh respons minimum API cuti yang dibutuhkan:

```json
{
  "id_user": 6,
  "is_on_leave": true,
  "leave_until": "2026-11-25"
}
```

API tersebut tidak perlu mengirim `delegate_id`; penggantinya tetap dikelola dalam tabel lokal. Saat keputusan disimpan, catat `original_approver_id`, `actual_approver_id`, dan `approval_delegation_id` pada transaksi atau audit approval tiket agar jelas siapa yang seharusnya dan siapa yang benar-benar menyetujui. **Status: rancangan ini belum diimplementasikan**; layanan delegasi saat ini masih memilih delegasi berdasarkan `starts_at`/`ends_at` lokal dan belum memeriksa API cuti.
