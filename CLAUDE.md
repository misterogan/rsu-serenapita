# Aturan Kerja (WAJIB, berlaku di setiap prompt)

## Hemat token
- JANGAN scan/eksplorasi seluruh project. Baca HANYA file yang disebut di prompt atau yang benar-benar dibutuhkan untuk tugas.
- Jangan pernah membaca: `vendor/`, `node_modules/`, `storage/`, `bootstrap/cache/`, `public/build/`, `.git/`, file log, file `.lock`, atau file hasil build.
- Sebelum membaca file yang tidak disebut di prompt, sebutkan dulu nama filenya dan alasannya dalam 1 kalimat.
- Untuk file besar, baca bagian yang relevan saja (pakai grep/offset), bukan seluruh file.
- Jangan membaca ulang file yang sudah dibaca di sesi ini kecuali sudah berubah.
- Jangan menjalankan perintah yang outputnya panjang (`ls -R`, `tree`, `composer show`, `find /`) tanpa filter.

## Gaya jawaban
- Jawab singkat dan langsung, dalam Bahasa Indonesia.
- Jangan mengulang isi file yang baru dibuat/diedit; cukup sebutkan nama file dan perubahan intinya.
- Tidak perlu ringkasan panjang di akhir. Maksimal 3-5 poin.
- Kalau ada yang ambigu, tanya dulu (1 pertanyaan) daripada menebak lalu membaca banyak file.

## Project
- Stack: Laravel + MySQL.
- Docker: service `app` (php-fpm), `nginx`, `mysql`. Host database di `.env` = `mysql`, bukan `localhost`.
