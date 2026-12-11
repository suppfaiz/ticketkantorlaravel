# Rekaman panggilan API eksternal

Setiap panggilan HTTP keluar dari Helpdesk ke Login API, User Info, SSO lama, dan LOA dicatat pada tabel `external_api_logs`. Perintah `sso:probe-login` juga dicatat. Satu baris mewakili **satu percobaan HTTP**, termasuk respons 4xx/5xx dan kegagalan koneksi.

| Kolom | Isi |
| --- | --- |
| `service`, `operation` | Sumber dan jenis panggilan, misalnya `office` + `login`, `office` + `user_info`, `loa` + `dispatch`. |
| `method`, `endpoint_path` | Method dan path URL; query string serta host tidak disimpan. |
| `http_status`, `outcome` | Status HTTP dan hasil `success`, `http_error`, atau `connection_error`. Status HTTP kosong saat koneksi gagal. |
| `external_user_id`, `ticket_id` | Penghubung ke pengguna API atau tiket jika sudah diketahui. |
| `request_id`, `duration_ms`, `created_at` | ID request dari server API, lama panggilan, dan waktu pencatatan. |
| `response_payload` | Respons JSON yang telah disaring. Untuk respons non-JSON, hanya format dan jumlah byte yang dicatat. |

Kata sandi, token, refresh token, API key, header Authorization, `access_control`, `IDEncrypt`, dan nomor telepon diganti dengan `[REDACTED]` sebelum disimpan. Body request **tidak disimpan**. Isi respons dibatasi panjang dan kedalaman agar log tidak tumbuh tanpa batas. Jika tabel audit tidak dapat ditulis, hasil login atau LOA tidak diubah; pesan peringatan tanpa data rahasia masuk ke log Laravel.

Contoh membaca 20 panggilan terbaru dengan SQL:

```sql
SELECT id, service, operation, method, endpoint_path, http_status,
       outcome, external_user_id, ticket_id, duration_ms, created_at
FROM external_api_logs
ORDER BY id DESC
LIMIT 20;
```

Jalankan migration Laravel sebelum uji di database baru: `php artisan migrate`. Untuk deploy tanpa terminal, ikuti prosedur migration pada [panduan cPanel](DEPLOYMENT_CPANEL.md). Batasi akses pembacaan tabel ini kepada administrator database karena respons yang disaring masih dapat memuat nama, email, atau catatan tiket.
