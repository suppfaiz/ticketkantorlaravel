# Use Case LOA Ticketing

Halaman **Admin → Pengaturan LOA** menyimpan tahap dan pejabat per divisi. Dalam mode LOA lokal, jalur **Lewati SPV** membaca assignment Kabag Divisi. Jalur atasan lainnya masih memakai `users.supervisor_id`.

## Aktor dan peran

| Aktor | Tindakan |
| --- | --- |
| Staf | Mengajukan tiket dan memperbaiki pengajuan jika diminta revisi. |
| SPV | Menyetujui tiket yang ditugaskan kepadanya dan bisa mengajukan tiket sendiri. |
| Kabag Divisi | Menyetujui permintaan dari divisinya sesuai penunjukan di master LOA. |
| Kabag IT | Meninjau kebutuhan IT dan menetapkan klasifikasi Minor atau Major. |
| Kadiv IT & Operasional | Menyetujui tiket Major jika ditetapkan sebagai approver. |
| Direksi | Memberikan persetujuan akhir LOA untuk tiket Major jika ditetapkan sebagai approver. |
| Admin Helpdesk | Menetapkan pejabat tiap divisi dan tahap, masa berlaku, serta jalur divisi tanpa SPV. |
| Teknisi IT | Menangani tiket yang sudah masuk antrean pengerjaan. |
| User Info API | Menyediakan identitas, role, dan divisi pengguna saat sinkronisasi profil. |

Helpdesk memakai `loa_levels` sebagai referensi kode tahap. Tabel `loa_settings` menyimpan urutan, cakupan, dan role peninjau untuk tiap divisi. Keputusan persetujuan dilakukan di Helpdesk.

## Alur utama

```mermaid
flowchart TD
    A["Staf atau SPV mengajukan tiket"] --> B{"Perlu tahap SPV?"}
    B -->|"Ya"| C["SPV yang ditetapkan menyetujui"]
    B -->|"Jalur langsung ke Kabag"| D["Kabag Divisi menyetujui"]
    C --> D
    D --> E{"Kabag IT menetapkan klasifikasi"}
    E -->|"Minor"| I["Antrean pengerjaan IT"]
    E -->|"Major"| F["Kadiv IT dan Operasional menyetujui"]
    F --> G["Direksi menyetujui"]
    G --> H["Rapat dan persetujuan notulen"]
    H --> I
```

Diagram mengasumsikan semua keputusan persetujuan berhasil. Kondisi revisi, penolakan, dan pengaturan yang belum lengkap dijelaskan di bawah.

## Skenario penggunaan

### UC-01 · Admin mengatur LOA divisi

1. Admin membuka **Pengaturan LOA** dan memilih divisi serta tahap.
2. Admin memilih pejabat yang aktif dan berwenang, lalu mengisi masa berlaku.
3. Helpdesk memeriksa apakah ada assignment aktif pada divisi dan tahap yang sama dengan tanggal yang bertumpang tindih. Jika ada, Helpdesk menolak penyimpanan dan menjelaskan penyebabnya.
4. Helpdesk menyimpan assignment serta mencatat siapa yang membuat perubahan dan kapan.

**Hasil:** aplikasi punya satu aturan yang berlaku untuk divisi, tahap, dan tanggal tersebut. Untuk divisi tanpa SPV, admin dapat memilih **Lewati SPV** pada assignment tahap SPV. Alur pengiriman tiket berdasarkan pilihan ini masih perlu dihubungkan ke master LOA.

### UC-02 · Staf mengajukan tiket

**Contoh:** Rina adalah Staf Keuangan. Budi ditetapkan sebagai SPV Keuangan dan Sari sebagai Kabag Keuangan.

1. Rina mengisi dan mengajukan tiket.
2. Helpdesk membaca divisi Rina dan memilih Budi dari assignment SPV yang berlaku. Aplikasi menyimpan Budi sebagai approver tiket dan mengirim notifikasi kepadanya.
3. Budi membuka tiket dan menyetujui pengajuan.
4. Helpdesk menetapkan Sari sebagai approver tahap Kabag Divisi dan mengirim notifikasi kepadanya.
5. Setelah Sari menyetujui, tiket menunggu klasifikasi oleh Kabag IT.

**Hasil:** tindakan masing-masing pejabat tercatat pada audit tiket. SPV atau Kabag dari divisi lain memerlukan penunjukan yang sah untuk memproses tiket tersebut.

### UC-03 · SPV mengajukan tiket atau divisi tidak memiliki SPV

| Kondisi | Langkah berikutnya |
| --- | --- |
| Budi mengajukan tiket dan Budi sendiri adalah SPV yang ditetapkan untuk tahap pertama | Tiket langsung meminta persetujuan Sari sebagai Kabag Keuangan. Budi tidak dapat menyetujui tiketnya sendiri. |
| Staf dari divisi tanpa SPV mengajukan tiket dan admin telah mengatur jalur langsung | Tiket menunggu persetujuan Kabag Divisi. |
| Tahap SPV diperlukan tetapi assignment kosong, kedaluwarsa, atau ganda | Pengajuan ditahan dengan pesan bahwa pengaturan LOA perlu diperbaiki. |
| Tiket harus masuk ke Kabag tetapi pejabat tersebut belum bisa ditentukan | Tiket tidak berpindah ke tahap berikutnya. Helpdesk menampilkan masalah konfigurasi agar dapat diperbaiki. |

### UC-04 · Kabag IT menetapkan tiket Minor

1. Kabag IT membuka tiket yang telah disetujui divisi pemohon.
2. Kabag IT memilih **Minor**.
3. Helpdesk mencatat klasifikasi dan memindahkan tiket ke antrean pengerjaan IT.

**Hasil:** teknisi bisa mengambil tiket sesuai alur pengerjaan.

### UC-05 · Kabag IT menetapkan tiket Major

1. Kabag IT memilih **Major** setelah persetujuan divisi pemohon.
2. Helpdesk menetapkan dan memberi tahu Kadiv IT & Operasional sesuai assignment yang berlaku.
3. Setelah Kadiv menyetujui, Helpdesk menetapkan dan memberi tahu Direksi.
4. Setelah Direksi menyetujui, tiket masuk ke proses rapat dan persetujuan notulen. Setelah notulen disetujui, tiket dapat masuk antrean pengerjaan IT.

**Hasil:** keputusan Kadiv dan Direksi tercatat, termasuk siapa yang memutuskan dan kapan.

### UC-06 · Approver meminta revisi atau menolak

| Keputusan | Hasil |
| --- | --- |
| Minta revisi, pada tahap yang mendukung revisi | Approver mengisi catatan. Pemohon menerima notifikasi dan dapat memperbaiki pengajuannya. |
| Tolak | Approver mengisi alasan. Pemohon menerima notifikasi dan tiket berhenti di tahap penolakan tersebut. |
| Pengguna tanpa kewenangan mencoba mengambil keputusan | Helpdesk menolak tindakan dan status tiket tetap. |

### UC-07 · Pejabat berubah saat tiket masih menunggu

1. Admin mengakhiri masa berlaku assignment lama dan memasukkan pejabat baru.
2. Ketika suatu tahap mulai berjalan, Helpdesk memilih pejabat dari assignment yang berlaku pada saat itu.
3. Jika sebuah tahap sudah menunggu persetujuan, Helpdesk mempertahankan approver yang tercatat untuk tahap tersebut. Bila perlu diganti, petugas berwenang mengalihkan tiket melalui tindakan yang tercatat di audit.

**Hasil:** perubahan master berlaku saat penetapan approver berikutnya. Persetujuan yang sudah tercatat tetap dapat ditelusuri.

## Kriteria penerimaan

- Tiket Staf dengan konfigurasi lengkap muncul di antrean SPV yang tepat.
- SPV dapat membuat tiket. Jika ia sendiri adalah approver SPV yang dipilih, tiket diarahkan ke Kabag Divisi.
- Kabag Divisi, Kadiv, dan Direksi tidak dapat membuat tiket sesuai aturan role.
- Divisi dengan jalur langsung melewati SPV. Divisi dengan assignment wajib yang kosong mendapat pesan konfigurasi.
- Tiket Minor langsung masuk antrean IT setelah klasifikasi. Tiket Major mengikuti persetujuan Kadiv dan Direksi serta proses rapat dan notulen.
- Perubahan assignment tercatat. Satu perubahan master tidak mengalihkan semua tiket yang sedang menunggu.

Struktur tabel dan rancangan delegasi cuti tersedia di [Rancangan LOA Ticketing](RANCANGAN_LOA_TICKETING.md).
